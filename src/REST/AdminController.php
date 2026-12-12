<?php
/**
 * Admin REST routes (cookie auth + wp_rest nonce + BoltChat capability).
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\REST;

use StackBolt\BoltChat\AI\AIService;
use StackBolt\BoltChat\AI\Providers\Gemini\GeminiProvider;
use StackBolt\BoltChat\AI\ProviderException;
use StackBolt\BoltChat\Analytics\StatsService;
use StackBolt\BoltChat\Chat\ChatException;
use StackBolt\BoltChat\Chat\ChatOrchestrator;
use StackBolt\BoltChat\Chat\ConversationService;
use StackBolt\BoltChat\Core\Logger;
use StackBolt\BoltChat\Core\SystemStatus;
use StackBolt\BoltChat\Database\Schema;
use StackBolt\BoltChat\Frontend\WidgetConfig;
use StackBolt\BoltChat\Integrations\WordPress\PostSourceProvider;
use StackBolt\BoltChat\Jobs\JobQueue;
use StackBolt\BoltChat\Jobs\JobRunner;
use StackBolt\BoltChat\Knowledge\Extractors\FileExtractor;
use StackBolt\BoltChat\Knowledge\PrivateStorage;
use StackBolt\BoltChat\Knowledge\SourceService;
use StackBolt\BoltChat\Security\Capabilities;
use StackBolt\BoltChat\Settings\Options;
use StackBolt\BoltChat\Settings\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Every route has an explicit capability check in permission_callback.
 */
final class AdminController {

	/**
	 * Constructor.
	 *
	 * @param AIService           $ai            AI.
	 * @param SourceService       $sources       Sources.
	 * @param JobQueue            $jobs          Jobs.
	 * @param JobRunner           $runner        Runner.
	 * @param StatsService        $stats         Stats.
	 * @param ConversationService $conversations Conversations.
	 * @param ChatOrchestrator    $chat          Chat.
	 * @param Logger              $logger        Logger.
	 */
	public function __construct(
		private AIService $ai,
		private SourceService $sources,
		private JobQueue $jobs,
		private JobRunner $runner,
		private StatsService $stats,
		private ConversationService $conversations,
		private ChatOrchestrator $chat,
		private Logger $logger
	) {}

	/**
	 * Permission: manage.
	 */
	public static function can_manage(): bool {
		return current_user_can( Capabilities::MANAGE );
	}

	/**
	 * Permission: view conversations.
	 */
	public static function can_view(): bool {
		return current_user_can( Capabilities::VIEW ) || current_user_can( Capabilities::MANAGE );
	}

	/**
	 * Register routes.
	 */
	public function register(): void {
		$ns     = Routes::NAMESPACE;
		$manage = array( self::class, 'can_manage' );
		$view   = array( self::class, 'can_view' );
		$page   = array(
			'page'     => array(
				'type'    => 'integer',
				'default' => 1,
				'minimum' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'default' => 20,
				'minimum' => 1,
				'maximum' => 100,
			),
		);
		$id_arg = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 1,
			),
		);

		$routes = array(
			array( '/admin/dashboard', 'GET', 'dashboard', $view, array( 'range' => array( 'type' => 'integer', 'default' => 30, 'enum' => array( 7, 30, 90 ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( '/admin/settings', 'GET', 'get_settings', $manage, array() ),
			array( '/admin/settings', 'POST', 'save_settings', $manage, array() ),
			array( '/admin/provider/test', 'POST', 'test_provider', $manage, array( 'model' => array( 'type' => 'string', 'default' => '' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( '/admin/provider/models', 'GET', 'models', $manage, array() ),
			array( '/admin/sources', 'GET', 'list_sources', $manage, array_merge( $page, array( 'status' => array( 'type' => 'string', 'default' => '' ), 'type' => array( 'type' => 'string', 'default' => '' ), 'search' => array( 'type' => 'string', 'default' => '' ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( '/admin/sources', 'POST', 'add_source', $manage, array() ),
			array( '/admin/sources/upload', 'POST', 'upload', $manage, array() ),
			array( '/admin/sources/(?P<id>\d+)', 'GET', 'get_source', $manage, $id_arg ),
			array( '/admin/sources/(?P<id>\d+)', 'PUT', 'update_source', $manage, $id_arg ),
			array( '/admin/sources/(?P<id>\d+)', 'DELETE', 'delete_source', $manage, $id_arg ),
			array( '/admin/sources/(?P<id>\d+)/reindex', 'POST', 'reindex_source', $manage, $id_arg ),
			array( '/admin/sources/(?P<id>\d+)/exclude', 'POST', 'exclude_source', $manage, $id_arg ),
			array( '/admin/sources/bulk', 'POST', 'bulk_sources', $manage, array() ),
			array( '/admin/post-types', 'GET', 'post_types', $manage, array() ),
			array( '/admin/crawl', 'POST', 'crawl', $manage, array() ),
			array( '/admin/jobs', 'GET', 'list_jobs', $manage, array( 'status' => array( 'type' => 'string', 'default' => '' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( '/admin/jobs/run', 'POST', 'run_jobs', $manage, array() ),
			array( '/admin/jobs/cancel', 'POST', 'cancel_jobs', $manage, array() ),
			array( '/admin/conversations', 'GET', 'list_conversations', $view, array_merge( $page, array( 'search' => array( 'type' => 'string', 'default' => '' ), 'status' => array( 'type' => 'string', 'default' => '' ), 'rating' => array( 'type' => 'integer', 'default' => 0 ), 'unanswered' => array( 'type' => 'boolean', 'default' => false ), 'from' => array( 'type' => 'string', 'default' => '' ), 'to' => array( 'type' => 'string', 'default' => '' ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( '/admin/conversations/(?P<id>\d+)', 'GET', 'get_conversation', $view, $id_arg ),
			array( '/admin/conversations/(?P<id>\d+)', 'DELETE', 'delete_conversation', $manage, $id_arg ),
			array( '/admin/conversations/bulk-delete', 'POST', 'bulk_delete_conversations', $manage, array() ),
			array( '/admin/analytics', 'GET', 'analytics', $view, array( 'from' => array( 'type' => 'string', 'default' => '' ), 'to' => array( 'type' => 'string', 'default' => '' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( '/admin/usage', 'GET', 'usage', $manage, array( 'from' => array( 'type' => 'string', 'default' => '' ), 'to' => array( 'type' => 'string', 'default' => '' ), 'group' => array( 'type' => 'string', 'default' => 'model', 'enum' => array( 'model', 'day' ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( '/admin/chat/preview', 'POST', 'preview', $manage, array() ),
			array( '/admin/status', 'GET', 'status', $manage, array() ),
			array( '/admin/logs', 'GET', 'logs', $manage, array( 'level' => array( 'type' => 'string', 'default' => '' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( '/admin/setup', 'POST', 'setup', $manage, array() ),
		);
		foreach ( $routes as $r ) {
			register_rest_route(
				$ns,
				$r[0],
				array(
					'methods'             => $r[1],
					'callback'            => array( $this, $r[2] ),
					'permission_callback' => $r[3],
					'args'                => $r[4],
				)
			);
		}
	}

	/**
	 * GET /admin/dashboard.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function dashboard( \WP_REST_Request $request ): \WP_REST_Response {
		$data             = $this->stats->dashboard( (int) $request['range'] );
		$data['provider'] = $this->provider_status();
		$data['setup']    = $this->setup_state();
		$data['jobs']     = $this->jobs->stats();
		return new \WP_REST_Response( $data );
	}

	/**
	 * GET /admin/settings.
	 */
	public function get_settings(): \WP_REST_Response {
		return new \WP_REST_Response( $this->settings_payload() );
	}

	/**
	 * POST /admin/settings. Sections: ai, widget, knowledge, limits, advanced, pricing.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_settings( \WP_REST_Request $request ) {
		$body = (array) $request->get_json_params();
		if ( isset( $body['ai'] ) && is_array( $body['ai'] ) ) {
			$ai       = $body['ai'];
			$provider = $this->ai->provider();
			if ( ! empty( $ai['remove_api_key'] ) ) {
				$this->ai->keys()->remove( $provider );
			} elseif ( isset( $ai['api_key'] ) && is_string( $ai['api_key'] ) && '' !== trim( $ai['api_key'] ) ) {
				$key = trim( $ai['api_key'] );
				if ( strlen( $key ) > 200 || ! preg_match( '/^[\x21-\x7E]+$/', $key ) ) {
					return ErrorResponder::error( 'invalid_request', __( 'That does not look like an API key.', 'boltchat-ai' ) );
				}
				$this->ai->keys()->save( $provider, $key );
			}
			Options::update( 'boltchat_ai_settings', Sanitizer::ai( $ai, Options::get( 'boltchat_ai_settings' ), array_keys( $this->ai->registry()->all() ) ) );
		}
		if ( isset( $body['widget'] ) && is_array( $body['widget'] ) ) {
			Options::update( 'boltchat_settings', Sanitizer::widget( $body['widget'], Options::get( 'boltchat_settings' ) ) );
		}
		if ( isset( $body['knowledge'] ) && is_array( $body['knowledge'] ) ) {
			$old_types = (array) Options::get( 'boltchat_knowledge_settings' )['post_types'];
			Options::update( 'boltchat_knowledge_settings', Sanitizer::knowledge( $body['knowledge'], Options::get( 'boltchat_knowledge_settings' ) ) );
			\StackBolt\BoltChat\Core\Cron::reschedule_sync();
			if ( array_diff( (array) Options::get( 'boltchat_knowledge_settings' )['post_types'], $old_types ) ) {
				// A content type was switched on: learn it now instead of waiting for the daily sync.
				$state                   = Options::get( 'boltchat_state' );
				$state['recrawl_needed'] = 0 === $this->sources->start_crawl( array( 'mode' => 'posts' ) );
				Options::update( 'boltchat_state', $state );
			}
		}
		if ( isset( $body['limits'] ) && is_array( $body['limits'] ) ) {
			Options::update( 'boltchat_limits', Sanitizer::limits( $body['limits'], Options::get( 'boltchat_limits' ) ) );
		}
		if ( isset( $body['advanced'] ) && is_array( $body['advanced'] ) ) {
			Options::update( 'boltchat_advanced_settings', Sanitizer::advanced( $body['advanced'], Options::get( 'boltchat_advanced_settings' ) ) );
		}
		if ( isset( $body['pricing'] ) && is_array( $body['pricing'] ) ) {
			Options::update( 'boltchat_pricing', Sanitizer::pricing( $body['pricing'] ) );
		}
		WidgetConfig::rebuild();
		return new \WP_REST_Response( $this->settings_payload() );
	}

	/**
	 * POST /admin/provider/test.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function test_provider( \WP_REST_Request $request ) {
		if ( $this->throttled( 'test', 10 ) ) {
			return ErrorResponder::error( 'rate_limit_exceeded', __( 'Too many tests. Wait a minute.', 'boltchat-ai' ), array( 'retry_after' => 60 ) );
		}
		$model  = GeminiProvider::sanitize_model( (string) $request['model'] );
		$config = $this->ai->config( '' !== $model ? $model : null );
		$result = $this->ai->provider()->test_connection( $config );
		$state  = Options::get( 'boltchat_state' );

		$state['provider_status'] = array(
			'status'     => $result['ok'] ? 'connected' : 'error',
			'code'       => $result['code'] ?? '',
			'checked_at' => gmdate( 'c' ),
			'model'      => $config->model,
		);
		Options::update( 'boltchat_state', $state );
		if ( ! $result['ok'] ) {
			$this->logger->warning( 'provider', (string) ( $result['code'] ?? 'test_failed' ), 'Test Connection failed.', array( 'model' => $config->model ) );
		}
		return new \WP_REST_Response( $result );
	}

	/**
	 * GET /admin/provider/models.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function models() {
		$cached = get_transient( 'boltchat_models' );
		if ( is_array( $cached ) ) {
			return new \WP_REST_Response( array( 'models' => $cached ) );
		}
		try {
			$models = array_map( static fn( $m ) => $m->to_array(), $this->ai->provider()->list_models( $this->ai->config() ) );
		} catch ( ProviderException $e ) {
			return new \WP_REST_Response(
				array(
					'models'  => array(),
					'code'    => $e->error_code(),
					'message' => GeminiProvider::friendly( $e ),
				)
			);
		}
		set_transient( 'boltchat_models', $models, HOUR_IN_SECONDS );
		return new \WP_REST_Response( array( 'models' => $models ) );
	}

	/**
	 * GET /admin/sources.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function list_sources( \WP_REST_Request $request ): \WP_REST_Response {
		$per    = (int) $request['per_page'];
		$result = $this->sources->repository()->list(
			array(
				'status' => (string) $request['status'],
				'type'   => (string) $request['type'],
				'search' => (string) $request['search'],
			),
			(int) $request['page'],
			$per
		);
		$response = new \WP_REST_Response(
			array(
				'rows'   => $result['rows'],
				'counts' => $this->sources->repository()->counts(),
			)
		);
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $result['total'] / $per ) ) );
		return $response;
	}

	/**
	 * GET /admin/sources/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_source( \WP_REST_Request $request ) {
		$source = $this->sources->repository()->find( (int) $request['id'] );
		if ( ! $source ) {
			return ErrorResponder::error( 'not_found', __( 'Source not found.', 'boltchat-ai' ) );
		}
		unset( $source['file_path'] );
		return new \WP_REST_Response( $source );
	}

	/**
	 * POST /admin/sources: {type: faq|text|policy|url|post, title, body, url, post_ids}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_source( \WP_REST_Request $request ) {
		$type = sanitize_key( (string) $request['type'] );
		if ( in_array( $type, array( 'faq', 'text', 'policy' ), true ) ) {
			$title = mb_substr( sanitize_text_field( (string) $request['title'] ), 0, 255 );
			$body  = sanitize_textarea_field( (string) $request['body'] );
			if ( '' === $title || '' === trim( $body ) ) {
				return ErrorResponder::error( 'invalid_request', __( 'Title and text are both required.', 'boltchat-ai' ) );
			}
			if ( mb_strlen( $body ) > 100000 ) {
				return ErrorResponder::error( 'invalid_request', __( 'Text is too long (100,000 characters max).', 'boltchat-ai' ) );
			}
			return new \WP_REST_Response( $this->sources->add_manual( $type, $title, $body ), 201 );
		}
		if ( 'url' === $type ) {
			$added = array();
			$bad   = array();
			foreach ( Sanitizer::lines( (string) $request['url'], 200, 2048 ) as $url ) {
				$res = $this->sources->add_url( $url );
				if ( $res['id'] ) {
					$added[] = $res['id'];
				} else {
					$bad[] = array(
						'url'  => $url,
						'code' => $res['code'],
					);
				}
			}
			return new \WP_REST_Response(
				array(
					'added'    => $added,
					'rejected' => $bad,
				),
				$added ? 201 : 400
			);
		}
		if ( 'post' === $type ) {
			$added = array();
			foreach ( array_slice( array_map( 'absint', (array) $request['post_ids'] ), 0, 500 ) as $post_id ) {
				$id = $this->sources->add_post( $post_id );
				if ( $id ) {
					$added[] = $id;
				}
			}
			return new \WP_REST_Response( array( 'added' => $added ), 201 );
		}
		return ErrorResponder::error( 'invalid_request', __( 'Unknown source type.', 'boltchat-ai' ) );
	}

	/**
	 * PUT /admin/sources/{id} (manual entries only).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_source( \WP_REST_Request $request ) {
		$source = $this->sources->repository()->find( (int) $request['id'] );
		if ( ! $source ) {
			return ErrorResponder::error( 'not_found', __( 'Source not found.', 'boltchat-ai' ) );
		}
		if ( ! in_array( $source['type'], array( 'faq', 'text', 'policy' ), true ) ) {
			return ErrorResponder::error( 'invalid_request', __( 'Only FAQ, text and policy entries can be edited.', 'boltchat-ai' ) );
		}
		$title = mb_substr( sanitize_text_field( (string) $request['title'] ), 0, 255 );
		$body  = sanitize_textarea_field( (string) $request['body'] );
		if ( '' === $title || '' === trim( $body ) ) {
			return ErrorResponder::error( 'invalid_request', __( 'Title and text are both required.', 'boltchat-ai' ) );
		}
		$job = $this->sources->update_manual( (int) $source['id'], $title, $body );
		return new \WP_REST_Response(
			array(
				'id'     => (int) $source['id'],
				'job_id' => $job,
			)
		);
	}

	/**
	 * DELETE /admin/sources/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function delete_source( \WP_REST_Request $request ): \WP_REST_Response {
		$removed = $this->sources->delete( (int) $request['id'] );
		return new \WP_REST_Response(
			array(
				'deleted'        => true,
				'chunks_removed' => $removed,
			)
		);
	}

	/**
	 * POST /admin/sources/{id}/reindex.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function reindex_source( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response( array( 'job_id' => $this->sources->queue_index( (int) $request['id'], true ) ), 202 );
	}

	/**
	 * POST /admin/sources/{id}/exclude.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function exclude_source( \WP_REST_Request $request ): \WP_REST_Response {
		$this->sources->exclude( (int) $request['id'] );
		return new \WP_REST_Response( array( 'excluded' => true ) );
	}

	/**
	 * POST /admin/sources/bulk {action: reindex|exclude|delete, ids: []}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function bulk_sources( \WP_REST_Request $request ) {
		$action = (string) $request['action'];
		$ids    = array_slice( array_filter( array_map( 'absint', (array) $request['ids'] ) ), 0, 500 );
		if ( ! in_array( $action, array( 'reindex', 'exclude', 'delete', 'reindex_failed' ), true ) ) {
			return ErrorResponder::error( 'invalid_request', __( 'Unknown action.', 'boltchat-ai' ) );
		}
		if ( 'reindex_failed' === $action ) {
			$failed = $this->sources->repository()->list( array( 'status' => 'failed' ), 1, 500 );
			$ids    = array_map( static fn( $r ) => (int) $r['id'], $failed['rows'] );
			$action = 'reindex';
		}
		foreach ( $ids as $id ) {
			if ( 'reindex' === $action ) {
				$this->sources->queue_index( $id, true );
			} elseif ( 'exclude' === $action ) {
				$this->sources->exclude( $id );
			} else {
				$this->sources->delete( $id );
			}
		}
		return new \WP_REST_Response( array( 'done' => count( $ids ) ) );
	}

	/**
	 * GET /admin/post-types.
	 */
	public function post_types(): \WP_REST_Response {
		$out = array();
		foreach ( PostSourceProvider::available_post_types() as $name => $label ) {
			$out[] = array(
				'name'  => $name,
				'label' => $label,
				'count' => PostSourceProvider::count( array( $name ) ),
			);
		}
		return new \WP_REST_Response( $out );
	}

	/**
	 * POST /admin/sources/upload (multipart: file, title).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upload( \WP_REST_Request $request ) {
		if ( $this->throttled( 'upload', 20, HOUR_IN_SECONDS ) ) {
			return ErrorResponder::error( 'rate_limit_exceeded', __( 'Too many uploads this hour.', 'boltchat-ai' ) );
		}
		$files = $request->get_file_params();
		$file  = $files['file'] ?? null;
		if ( ! is_array( $file ) || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) ) {
			return ErrorResponder::error( 'upload_invalid', __( 'No file was received.', 'boltchat-ai' ) );
		}
		$check = self::validate_upload( (string) $file['tmp_name'], (string) $file['name'], (int) $file['size'] );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$stored = PrivateStorage::store( (string) $file['tmp_name'], $check );
		if ( null === $stored ) {
			return ErrorResponder::error( 'upload_invalid', __( 'The file could not be stored.', 'boltchat-ai' ) );
		}
		$title = sanitize_text_field( (string) $request['title'] );
		if ( '' === $title ) {
			$title = sanitize_text_field( pathinfo( (string) $file['name'], PATHINFO_FILENAME ) );
		}
		return new \WP_REST_Response( $this->sources->add_file( 'pdf' === $check ? 'file_pdf' : 'file_txt', $title, $stored ), 201 );
	}

	/**
	 * Validate an upload. Returns the extension or an error.
	 *
	 * @param string $tmp  Temp path.
	 * @param string $name Original name.
	 * @param int    $size Size.
	 * @return string|\WP_Error
	 */
	public static function validate_upload( string $tmp, string $name, int $size ) {
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'txt', 'pdf' ), true ) ) {
			return ErrorResponder::error( 'upload_invalid', __( 'Only .txt and .pdf files are supported.', 'boltchat-ai' ) );
		}
		if ( $size <= 0 || $size > FileExtractor::MAX_BYTES || filesize( $tmp ) > FileExtractor::MAX_BYTES ) {
			return ErrorResponder::error( 'upload_invalid', __( 'Files must be under 10 MB.', 'boltchat-ai' ) );
		}
		if ( 'pdf' === $ext && ! FileExtractor::pdf_supported() ) {
			return ErrorResponder::error( 'upload_invalid', __( 'PDF support is not available in this build.', 'boltchat-ai' ) );
		}
		$mime = '';
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			$mime  = $finfo ? (string) finfo_file( $finfo, $tmp ) : '';
		}
		$head = (string) file_get_contents( $tmp, false, null, 0, 1024 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( 'pdf' === $ext ) {
			if ( 'application/pdf' !== $mime || 0 !== strpos( $head, '%PDF-' ) ) {
				return ErrorResponder::error( 'upload_invalid', __( 'That file is not a valid PDF.', 'boltchat-ai' ) );
			}
		} else {
			if ( '' !== $mime && 0 !== strpos( $mime, 'text/' ) ) {
				return ErrorResponder::error( 'upload_invalid', __( 'That file is not plain text.', 'boltchat-ai' ) );
			}
			if ( false !== strpos( $head, "\0" ) ) {
				return ErrorResponder::error( 'upload_invalid', __( 'That file is not plain text.', 'boltchat-ai' ) );
			}
		}
		return $ext;
	}

	/**
	 * POST /admin/crawl {mode, post_types, sitemap_url}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function crawl( \WP_REST_Request $request ) {
		$job = $this->sources->start_crawl(
			array(
				'mode'        => (string) $request['mode'],
				'post_types'  => $request['post_types'] ? (array) $request['post_types'] : null,
				'sitemap_url' => (string) $request['sitemap_url'],
			)
		);
		if ( ! $job ) {
			return ErrorResponder::error( 'indexing_in_progress', __( 'A crawl is already running.', 'boltchat-ai' ) );
		}
		return new \WP_REST_Response( array( 'job_id' => $job ), 202 );
	}

	/**
	 * GET /admin/jobs.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function list_jobs( \WP_REST_Request $request ): \WP_REST_Response {
		$status = in_array( $request['status'], array( 'queued', 'running', 'done', 'failed', 'cancelled' ), true ) ? (string) $request['status'] : '';
		return new \WP_REST_Response(
			array(
				'jobs'  => $this->jobs->recent( $status, 30 ),
				'stats' => $this->jobs->stats(),
			)
		);
	}

	/**
	 * POST /admin/jobs/run: drain the queue for a few seconds (admin "Run now").
	 */
	public function run_jobs(): \WP_REST_Response {
		$processed = $this->runner->run( 8 );
		return new \WP_REST_Response(
			array(
				'processed' => $processed,
				'stats'     => $this->jobs->stats(),
			)
		);
	}

	/**
	 * POST /admin/jobs/cancel {type}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function cancel_jobs( \WP_REST_Request $request ): \WP_REST_Response {
		$type = in_array( $request['type'], JobQueue::TYPES, true ) ? (string) $request['type'] : 'crawl';
		return new \WP_REST_Response( array( 'cancelled' => $this->jobs->cancel_type( $type ) ) );
	}

	/**
	 * GET /admin/conversations.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function list_conversations( \WP_REST_Request $request ): \WP_REST_Response {
		$per    = (int) $request['per_page'];
		$result = $this->stats->conversations(
			array(
				'search'     => (string) $request['search'],
				'status'     => (string) $request['status'],
				'rating'     => (int) $request['rating'],
				'unanswered' => (bool) $request['unanswered'],
				'from'       => (string) $request['from'],
				'to'         => (string) $request['to'],
			),
			(int) $request['page'],
			$per
		);
		$response = new \WP_REST_Response( $result['rows'] );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $result['total'] / $per ) ) );
		return $response;
	}

	/**
	 * GET /admin/conversations/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_conversation( \WP_REST_Request $request ) {
		global $wpdb;
		$conversation = $this->conversations->find( (int) $request['id'] );
		if ( ! $conversation ) {
			return ErrorResponder::error( 'not_found', __( 'Conversation not found.', 'boltchat-ai' ) );
		}
		$messages = array();
		foreach ( $this->conversations->all_messages( (int) $conversation['id'] ) as $m ) {
			$messages[] = array(
				'id'         => (int) $m['id'],
				'role'       => (string) $m['role'],
				'content'    => (string) $m['content'],
				'answered'   => null === $m['answered'] ? null : (bool) $m['answered'],
				'error_code' => $m['error_code'],
				'citations'  => json_decode( (string) $m['citations'], true ) ?: array(),
				'rating'     => null === $m['rating'] ? null : (int) $m['rating'],
				'comment'    => (string) $m['feedback_comment'],
				'created_at' => (string) $m['created_at'],
			);
		}
		$u     = Schema::table( 'usage' );
		$usage = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(input_tokens) AS input_tokens, SUM(output_tokens + thinking_tokens) AS output_tokens, SUM(cost_estimate) AS cost FROM `{$u}` WHERE conversation_id = %d", (int) $conversation['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$user  = $conversation['user_id'] ? get_userdata( (int) $conversation['user_id'] ) : null;
		return new \WP_REST_Response(
			array(
				'id'         => (int) $conversation['id'],
				'public_id'  => (string) $conversation['public_id'],
				'title'      => (string) $conversation['title'],
				'status'     => (string) $conversation['status'],
				'page_url'   => (string) $conversation['page_url'],
				'visitor'    => $user ? $user->display_name : 'Guest #' . (int) $conversation['session_id'],
				'created_at' => (string) $conversation['created_at'],
				'updated_at' => (string) $conversation['updated_at'],
				'messages'   => $messages,
				'usage'      => array(
					'input_tokens'       => (int) ( $usage['input_tokens'] ?? 0 ),
					'output_tokens'      => (int) ( $usage['output_tokens'] ?? 0 ),
					'estimated_cost_usd' => round( (float) ( $usage['cost'] ?? 0 ), 4 ),
				),
			)
		);
	}

	/**
	 * DELETE /admin/conversations/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function delete_conversation( \WP_REST_Request $request ): \WP_REST_Response {
		$this->conversations->delete( array( (int) $request['id'] ) );
		StatsService::flush();
		return new \WP_REST_Response( array( 'deleted' => true ) );
	}

	/**
	 * POST /admin/conversations/bulk-delete {ids}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function bulk_delete_conversations( \WP_REST_Request $request ): \WP_REST_Response {
		$ids = array_slice( array_filter( array_map( 'absint', (array) $request['ids'] ) ), 0, 500 );
		$n   = $this->conversations->delete( $ids );
		StatsService::flush();
		return new \WP_REST_Response( array( 'deleted' => $n ) );
	}

	/**
	 * GET /admin/analytics.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function analytics( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response( $this->stats->analytics( (string) $request['from'], (string) $request['to'] ) );
	}

	/**
	 * GET /admin/usage.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function usage( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response( $this->stats->usage( (string) $request['from'], (string) $request['to'], (string) $request['group'] ) );
	}

	/**
	 * POST /admin/chat/preview {message, history}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function preview( \WP_REST_Request $request ) {
		try {
			$history = array();
			foreach ( (array) $request['history'] as $turn ) {
				if ( is_array( $turn ) ) {
					$history[] = array(
						'role' => (string) ( $turn['role'] ?? 'user' ),
						'text' => (string) ( $turn['text'] ?? '' ),
					);
				}
			}
			return new \WP_REST_Response( $this->chat->preview( $history, mb_substr( sanitize_textarea_field( (string) $request['message'] ), 0, 4000 ) ) );
		} catch ( ChatException $e ) {
			return ErrorResponder::error( $e->error_code(), $e->getMessage(), $e->data() );
		}
	}

	/**
	 * GET /admin/status.
	 */
	public function status(): \WP_REST_Response {
		return new \WP_REST_Response( SystemStatus::report() );
	}

	/**
	 * GET /admin/logs.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function logs( \WP_REST_Request $request ): \WP_REST_Response {
		global $wpdb;
		$t     = Schema::table( 'logs' );
		$level = (string) $request['level'];
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( isset( Logger::LEVELS[ $level ] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, level, channel, code, message, created_at FROM `{$t}` WHERE level = %s ORDER BY id DESC LIMIT 100", $level ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( "SELECT id, level, channel, code, message, created_at FROM `{$t}` ORDER BY id DESC LIMIT 100", ARRAY_A );
		}
		// phpcs:enable
		return new \WP_REST_Response( $rows ?: array() );
	}

	/**
	 * POST /admin/setup {step, complete}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function setup( \WP_REST_Request $request ): \WP_REST_Response {
		$state = Options::get( 'boltchat_state' );
		if ( null !== $request['complete'] ) {
			$state['setup_complete'] = (bool) $request['complete'];
		}
		if ( null !== $request['step'] ) {
			$state['setup_step'] = max( 1, min( 7, (int) $request['step'] ) );
		}
		Options::update( 'boltchat_state', $state );
		return new \WP_REST_Response( $this->setup_state() );
	}

	/**
	 * Settings response (no secrets).
	 *
	 * @return array<string, mixed>
	 */
	private function settings_payload(): array {
		$provider = $this->ai->provider();
		$ai       = Options::get( 'boltchat_ai_settings' );
		return array(
			'ai'        => array_merge( $ai, $this->ai->keys()->status( $provider ), array( 'key_constant' => $provider->key_constant() ) ),
			'providers' => array_map(
				static fn( $p ) => array(
					'id'    => $p->id(),
					'label' => $p->label(),
				),
				array_values( $this->ai->registry()->all() )
			),
			'widget'    => Options::get( 'boltchat_settings' ),
			'knowledge' => Options::get( 'boltchat_knowledge_settings' ),
			'limits'    => Options::get( 'boltchat_limits' ),
			'advanced'  => Options::get( 'boltchat_advanced_settings' ),
			'pricing'   => Options::get( 'boltchat_pricing' ),
			'pdf'       => FileExtractor::pdf_supported(),
		);
	}

	/**
	 * Provider status for the dashboard.
	 *
	 * @return array<string, mixed>
	 */
	private function provider_status(): array {
		$state  = Options::get( 'boltchat_state' );
		$key    = $this->ai->keys()->status( $this->ai->provider() );
		$status = (array) ( $state['provider_status'] ?? array() );
		if ( ! $key['api_key_set'] ) {
			$status['status'] = $key['needs_reentry'] ? 'key_needs_reentry' : 'not_configured';
		}
		return array_merge(
			array(
				'status'     => 'untested',
				'checked_at' => null,
			),
			$status,
			array( 'model' => (string) Options::get( 'boltchat_ai_settings' )['model'] )
		);
	}

	/**
	 * Setup checklist.
	 *
	 * @return array<string, mixed>
	 */
	private function setup_state(): array {
		$state    = Options::get( 'boltchat_state' );
		$key      = $this->ai->keys()->status( $this->ai->provider() );
		$counts   = $this->sources->repository()->counts();
		$settings = Options::get( 'boltchat_settings' );
		return array(
			'complete' => (bool) $state['setup_complete'],
			'step'     => (int) ( $state['setup_step'] ?? 1 ),
			'checks'   => array(
				'key'       => $key['api_key_set'],
				'tested'    => 'connected' === ( $state['provider_status']['status'] ?? '' ),
				'knowledge' => $counts['indexed'] > 0,
				'enabled'   => (bool) $settings['enabled'],
				'public'    => 'everyone' === $settings['visibility'],
			),
		);
	}

	/**
	 * Simple per-user throttle.
	 *
	 * @param string $what   Action.
	 * @param int    $max    Max per window.
	 * @param int    $window Seconds.
	 */
	private function throttled( string $what, int $max, int $window = MINUTE_IN_SECONDS ): bool {
		$key   = 'boltchat_thr_' . $what . '_' . get_current_user_id();
		$count = (int) get_transient( $key );
		if ( $count >= $max ) {
			return true;
		}
		set_transient( $key, $count + 1, $window );
		return false;
	}
}
