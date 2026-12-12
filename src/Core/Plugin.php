<?php
/**
 * Plugin bootstrap.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Core;

use StackBolt\BoltChat\Access\RateLimiter;
use StackBolt\BoltChat\Admin\Menu;
use StackBolt\BoltChat\AI\AIService;
use StackBolt\BoltChat\AI\KeyStore;
use StackBolt\BoltChat\AI\ProviderRegistry;
use StackBolt\BoltChat\Analytics\StatsService;
use StackBolt\BoltChat\Chat\ChatOrchestrator;
use StackBolt\BoltChat\Chat\ConversationService;
use StackBolt\BoltChat\Chat\SessionService;
use StackBolt\BoltChat\Database\Migrator;
use StackBolt\BoltChat\Frontend\WidgetLoader;
use StackBolt\BoltChat\Health\SiteHealth;
use StackBolt\BoltChat\Integrations\WooCommerce\ProductSourceProvider;
use StackBolt\BoltChat\Jobs\JobQueue;
use StackBolt\BoltChat\Jobs\JobRunner;
use StackBolt\BoltChat\Knowledge\Indexer;
use StackBolt\BoltChat\Knowledge\SourceRepository;
use StackBolt\BoltChat\Knowledge\SourceService;
use StackBolt\BoltChat\Settings\Options;
use StackBolt\BoltChat\Privacy\Privacy;
use StackBolt\BoltChat\REST\AdminController;
use StackBolt\BoltChat\REST\PublicController;
use StackBolt\BoltChat\REST\Routes;

defined( 'ABSPATH' ) || exit;

/**
 * Wires services and hooks.
 */
final class Plugin {

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Container.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Boot on plugins_loaded.
	 */
	public static function boot(): void {
		if ( null !== self::$instance ) {
			return;
		}
		$problems = Requirements::problems();
		if ( $problems ) {
			add_action(
				'admin_notices',
				static function () use ( $problems ) {
					echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'BoltChat AI is paused:', 'boltchat-ai' ) . '</strong></p><ul style="list-style:disc;padding-left:20px">';
					foreach ( $problems as $problem ) {
						echo '<li>' . esc_html( $problem ) . '</li>';
					}
					echo '</ul></div>';
				}
			);
			return;
		}
		$vendor = BOLTCHAT_DIR . 'vendor-prefixed/';
		if ( is_dir( $vendor ) ) {
			Autoloader::register( 'StackBolt\\BoltChat\\Vendor\\', $vendor );
		}
		self::$instance = new self();
		self::$instance->init();
	}

	/**
	 * Instance.
	 */
	public static function instance(): ?Plugin {
		return self::$instance;
	}

	/**
	 * Container.
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Shortcut to a service.
	 *
	 * @param string $id Service id.
	 * @return mixed
	 */
	public static function service( string $id ) {
		return self::$instance ? self::$instance->container->get( $id ) : null;
	}

	/**
	 * Build the container.
	 */
	private function __construct() {
		$c = new Container();
		$c->set( Logger::class, static fn() => new Logger() );
		$c->set( ProviderRegistry::class, static fn() => new ProviderRegistry() );
		$c->set( KeyStore::class, static fn() => new KeyStore() );
		$c->set( AIService::class, static fn( Container $c ) => new AIService( $c->get( ProviderRegistry::class ), $c->get( KeyStore::class ), $c->get( Logger::class ) ) );
		$c->set( SourceRepository::class, static fn() => new SourceRepository() );
		$c->set( JobQueue::class, static fn() => new JobQueue() );
		$c->set( Indexer::class, static fn( Container $c ) => new Indexer( $c->get( SourceRepository::class ), $c->get( Logger::class ) ) );
		$c->set( SourceService::class, static fn( Container $c ) => new SourceService( $c->get( SourceRepository::class ), $c->get( JobQueue::class ), $c->get( Indexer::class ) ) );
		$c->set( JobRunner::class, static fn( Container $c ) => new JobRunner( $c->get( JobQueue::class ), $c->get( SourceService::class ), $c->get( Logger::class ) ) );
		$c->set( SessionService::class, static fn() => new SessionService() );
		$c->set( ConversationService::class, static fn() => new ConversationService() );
		$c->set( RateLimiter::class, static fn() => new RateLimiter() );
		$c->set( StatsService::class, static fn() => new StatsService() );
		$c->set(
			ChatOrchestrator::class,
			static fn( Container $c ) => new ChatOrchestrator(
				$c->get( ConversationService::class ),
				$c->get( SessionService::class ),
				$c->get( AIService::class ),
				$c->get( RateLimiter::class ),
				$c->get( SourceRepository::class ),
				$c->get( Logger::class )
			)
		);
		$c->set( PublicController::class, static fn( Container $c ) => new PublicController( $c->get( SessionService::class ), $c->get( ConversationService::class ), $c->get( ChatOrchestrator::class ), $c->get( Logger::class ) ) );
		$c->set(
			AdminController::class,
			static fn( Container $c ) => new AdminController(
				$c->get( AIService::class ),
				$c->get( SourceService::class ),
				$c->get( JobQueue::class ),
				$c->get( JobRunner::class ),
				$c->get( StatsService::class ),
				$c->get( ConversationService::class ),
				$c->get( ChatOrchestrator::class ),
				$c->get( Logger::class )
			)
		);
		$c->set( Routes::class, static fn( Container $c ) => new Routes( $c->get( PublicController::class ), $c->get( AdminController::class ) ) );
		$this->container = $c;
	}

	/**
	 * Register hooks.
	 */
	private function init(): void {
		add_action( 'init', array( $this, 'load_textdomain' ) );

		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			Migrator::migrate();
		}

		add_filter( 'cron_schedules', array( Cron::class, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected
		add_action( Cron::RUN_JOBS, array( $this, 'run_jobs' ) );
		add_action( Cron::DAILY, array( $this, 'daily' ) );
		add_action( Cron::SYNC, array( $this, 'sync' ) );
		// Self-heal: re-create missing events (e.g. after a cron plugin wiped them).
		add_action( 'admin_init', array( Cron::class, 'schedule' ) );
		add_action( 'admin_init', array( $this, 'maybe_first_crawl' ) );
		add_action( Cron::RUN_JOBS, array( $this, 'maybe_first_crawl' ), 5 );

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_post_dispatch', array( Routes::class, 'no_cache_headers' ), 10, 3 );

		WidgetLoader::register();
		Privacy::register();
		SiteHealth::register();
		ProductSourceProvider::register();

		if ( is_admin() ) {
			Menu::register();
			add_filter( 'plugin_action_links_' . plugin_basename( BOLTCHAT_FILE ), array( $this, 'action_links' ) );
		}

		add_action( 'save_post', array( $this, 'on_save_post' ), 20, 2 );
		add_action( 'before_delete_post', array( $this, 'on_delete_post' ) );
		add_action( 'trashed_post', array( $this, 'on_delete_post' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'boltchat', CliCommand::class );
		}

		/**
		 * Fires when BoltChat AI has loaded. Add-ons hook in here.
		 *
		 * @param Plugin $plugin Plugin.
		 */
		do_action( 'boltchat_loaded', $this );
	}

	/**
	 * Load translations.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'boltchat-ai', false, dirname( plugin_basename( BOLTCHAT_FILE ) ) . '/languages' );
	}

	/**
	 * REST routes.
	 */
	public function register_routes(): void {
		$this->container->get( Routes::class )->register();
	}

	/**
	 * Cron: drain jobs.
	 */
	public function run_jobs(): void {
		$this->container->get( JobRunner::class )->run( 20 );
	}

	/**
	 * Cron: daily housekeeping.
	 */
	public function daily(): void {
		$this->container->get( JobQueue::class )->push( 'cleanup', array(), 'cleanup:' . gmdate( 'Y-m-d' ) );
	}

	/**
	 * Cron: knowledge sync.
	 */
	public function sync(): void {
		$this->container->get( JobQueue::class )->push( 'sync', array(), 'sync:' . gmdate( 'Y-m-d-H' ) );
	}

	/**
	 * Queue a full crawl of the selected post types once, when nothing has ever been indexed.
	 * Without this the bot has no content until an admin presses "Index my site".
	 */
	public function maybe_first_crawl(): void {
		$state = Options::get( 'boltchat_state' );
		if ( ! empty( $state['recrawl_needed'] ) ) {
			// Settings or an upgrade added content types: crawl again (unchanged posts are skipped cheaply).
			if ( $this->container->get( SourceService::class )->start_crawl( array( 'mode' => 'posts' ) ) ) {
				$state['recrawl_needed'] = false;
				Options::update( 'boltchat_state', $state );
			}
			return;
		}
		if ( ! empty( $state['first_crawl_queued'] ) ) {
			return;
		}
		$counts = $this->container->get( SourceRepository::class )->counts();
		if ( array_sum( $counts ) === 0 ) {
			$this->container->get( SourceService::class )->start_crawl( array( 'mode' => 'posts' ) );
		}
		$state['first_crawl_queued'] = true;
		Options::update( 'boltchat_state', $state );
	}

	/**
	 * Re-index a post that is already a source when it changes.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post.
	 */
	public function on_save_post( int $post_id, \WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$repo   = $this->container->get( SourceRepository::class );
		$source = $repo->find_by_post( $post_id );
		if ( ! $source ) {
			// New content: learn it straight away when its post type is selected for the knowledge base.
			$types = (array) ( \StackBolt\BoltChat\Knowledge\KnowledgeSettings::get()['post_types'] ?? array() );
			if ( 'publish' === $post->post_status && in_array( $post->post_type, $types, true ) ) {
				$this->container->get( SourceService::class )->add_post( $post_id );
			}
			return;
		}
		if ( 'excluded' === $source['status'] && 'excluded_by_admin' === (string) $source['error_code'] ) {
			return;
		}
		// Queue even if it is no longer public: the indexer will exclude it and drop its chunks.
		$this->container->get( SourceService::class )->queue_index( (int) $source['id'] );
	}

	/**
	 * Remove a deleted/trashed post's source.
	 *
	 * @param int $post_id Post id.
	 */
	public function on_delete_post( int $post_id ): void {
		$repo   = $this->container->get( SourceRepository::class );
		$source = $repo->find_by_post( $post_id );
		if ( $source ) {
			$repo->delete( (int) $source['id'] );
		}
	}

	/**
	 * Plugins screen links.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=boltchat' ) ) . '">' . esc_html__( 'Dashboard', 'boltchat-ai' ) . '</a>' );
		return $links;
	}
}
