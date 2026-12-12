<?php
/**
 * Fetches, cleans, chunks and stores one source.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge;

use StackBolt\BoltChat\Core\Logger;
use StackBolt\BoltChat\Integrations\WordPress\PostSourceProvider;
use StackBolt\BoltChat\Knowledge\Crawl\Robots;
use StackBolt\BoltChat\Knowledge\Extractors\FileExtractor;
use StackBolt\BoltChat\Security\SafeHttpClient;

defined( 'ABSPATH' ) || exit;

/**
 * The indexing pipeline: extract → clean → normalise → hash → chunk → store.
 */
final class Indexer {

	/**
	 * Time of the last own-host fetch (politeness: 1 request per second).
	 *
	 * @var float
	 */
	private static float $last_fetch = 0.0;

	/**
	 * Cached robots rules for this request.
	 *
	 * @var Robots|null|false
	 */
	private static $robots = false;

	/**
	 * Constructor.
	 *
	 * @param SourceRepository $sources Repository.
	 * @param Logger           $logger  Logger.
	 * @param SafeHttpClient|null $client HTTP client.
	 */
	public function __construct(
		private SourceRepository $sources,
		private Logger $logger,
		private ?SafeHttpClient $client = null
	) {}

	/**
	 * Index one source.
	 *
	 * @param int  $source_id Source id.
	 * @param bool $force     Re-chunk even when unchanged.
	 * @return string Final status.
	 */
	public function index( int $source_id, bool $force = false ): string {
		$source = $this->sources->find( $source_id );
		if ( ! $source ) {
			return 'missing';
		}
		if ( 'excluded' === $source['status'] ) {
			return 'excluded';
		}
		$this->sources->update( $source_id, array( 'status' => 'indexing' ) );

		$doc = $this->extract( $source );
		if ( ! $doc['ok'] ) {
			$status = in_array( $doc['code'], array( 'noindex', 'not_indexable', 'blocked_by_robots' ), true ) ? 'excluded' : 'failed';
			if ( 'excluded' === $status ) {
				$this->sources->delete_chunks( $source_id );
			}
			$this->sources->update(
				$source_id,
				array(
					'status'        => $status,
					'error_code'    => $doc['code'],
					'error_message' => $doc['message'],
					'chunk_count'   => 'excluded' === $status ? 0 : (int) $source['chunk_count'],
				)
			);
			if ( 'failed' === $status ) {
				$this->logger->warning( 'crawler', $doc['code'], 'Indexing failed for source #' . $source_id . ': ' . $doc['message'] );
			}
			return $status;
		}

		$title = '' !== $doc['title'] ? $doc['title'] : (string) $source['title'];
		$text  = Normalizer::normalize( $doc['text'] );
		$hash  = hash( 'sha256', $text );
		if ( ! $force && $hash === $source['content_hash'] && (int) $source['chunk_count'] > 0 ) {
			$this->sources->update(
				$source_id,
				array(
					'status'          => 'indexed',
					'error_code'      => null,
					'error_message'   => null,
					'last_indexed_at' => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			return 'indexed';
		}

		$settings = KnowledgeSettings::get();
		$chunker  = new Chunker( (int) $settings['chunk_tokens'], (int) $settings['chunk_overlap'] );
		$chunks   = $chunker->chunk( $title, $text );
		$stored   = $this->sources->replace_chunks( $source_id, $title, $chunks );

		$this->sources->update(
			$source_id,
			array(
				'status'          => 'indexed',
				'title'           => $title,
				'content_hash'    => $hash,
				'chunk_count'     => $stored,
				'error_code'      => null,
				'error_message'   => null,
				'last_indexed_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		do_action( 'boltchat_source_indexed', $source_id, $stored );
		return 'indexed';
	}

	/**
	 * Get clean text for a source.
	 *
	 * @param array<string, mixed> $source Source row.
	 * @return array{ok: bool, title: string, text: string, code: string, message: string}
	 */
	private function extract( array $source ): array {
		$type  = (string) $source['type'];
		$title = (string) $source['title'];
		switch ( $type ) {
			case 'faq':
				$body = Normalizer::normalize( wp_strip_all_tags( (string) $source['body'] ) );
				return self::doc( $title, "# {$title}\n\n" . $body );
			case 'text':
			case 'policy':
				$body = Normalizer::normalize( wp_strip_all_tags( (string) $source['body'] ) );
				return self::doc( $title, $body );
			case 'file_txt':
			case 'file_pdf':
				$path = PrivateStorage::path( (string) $source['file_path'] );
				if ( null === $path ) {
					return self::err( 'not_found', 'Stored file is missing.' );
				}
				$res = FileExtractor::extract( $path, $type );
				return $res['ok'] ? self::doc( $title, $res['text'] ) : self::err( $res['code'], $res['message'] );
			case 'wp_post':
				$post = get_post( (int) $source['object_id'] );
				if ( ! $post instanceof \WP_Post ) {
					return self::err( 'http_404', 'The post no longer exists.' );
				}
				if ( ! PostSourceProvider::is_indexable( $post ) ) {
					return self::err( 'not_indexable', 'Not public (draft, password, members-only, noindex or private page).' );
				}
				$url  = (string) get_permalink( $post );
				$html = '';
				if ( (bool) apply_filters( 'boltchat_fetch_rendered_posts', true, $post ) ) {
					$res = $this->fetch( $url );
					if ( $res['ok'] && false !== stripos( $res['content_type'], 'html' ) ) {
						$html = $res['body'];
					} elseif ( in_array( $res['code'], array( 'blocked_by_robots' ), true ) ) {
						return self::err( $res['code'], $res['message'] );
					}
				}
				$facts = '';
				if ( '' === $html ) {
					$html = PostSourceProvider::fallback_html( $post );
				} else {
					// Facts such as WooCommerce price and SKU are cleaned on their own and put first,
					// so no theme layout or content-area guess can drop them.
					$extra = (string) apply_filters( 'boltchat_post_extra_html', '', $post );
					if ( '' !== $extra ) {
						$facts = HtmlCleaner::clean( '<html><body><main>' . $extra . '</main></body></html>' )['text'];
					}
				}
				$clean = HtmlCleaner::clean( $html, (array) KnowledgeSettings::get()['selectors'] );
				if ( $clean['noindex'] ) {
					return self::err( 'noindex', 'The page asks search engines not to index it.' );
				}
				$this->sources->update(
					(int) $source['id'],
					array(
						'url'                => $url,
						'url_hash'           => SourceRepository::url_hash( $url ),
						'source_modified_at' => $post->post_modified_gmt,
					)
				);
				return self::doc( PostSourceProvider::title( $post ) ?: $clean['title'], '' !== $facts ? $facts . "\n\n" . $clean['text'] : $clean['text'] );
			case 'url':
				$res = $this->fetch( (string) $source['url'] );
				if ( ! $res['ok'] ) {
					return self::err( $res['code'], $res['message'] );
				}
				if ( false === stripos( $res['content_type'], 'html' ) && false === stripos( $res['content_type'], 'text/plain' ) ) {
					return self::err( 'not_html', 'Not an HTML page.' );
				}
				if ( false !== stripos( $res['content_type'], 'text/plain' ) ) {
					return self::doc( $title, $res['body'] );
				}
				$clean = HtmlCleaner::clean( $res['body'], (array) KnowledgeSettings::get()['selectors'] );
				if ( $clean['noindex'] ) {
					return self::err( 'noindex', 'The page asks search engines not to index it.' );
				}
				$page_title = (string) preg_replace( '/\s+[|\-–—]\s+[^|\-–—]+$/u', '', $clean['title'] );
				return self::doc( '' !== $page_title ? $page_title : $title, $clean['text'] );
		}
		return self::err( 'not_supported', 'Unknown source type.' );
	}

	/**
	 * Polite, robots-aware fetch.
	 *
	 * @param string $url URL.
	 * @return array{ok: bool, code: string, status: int, body: string, url: string, content_type: string, message: string}
	 */
	public function fetch( string $url ): array {
		$client = $this->client ?? KnowledgeSettings::client();
		$robots = $this->robots( $client );
		$parts  = wp_parse_url( $url );
		$path   = ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		if ( $robots && ! $robots->allowed( $path ) ) {
			return array(
				'ok'           => false,
				'code'         => 'blocked_by_robots',
				'status'       => 0,
				'body'         => '',
				'url'          => $url,
				'content_type' => '',
				'message'      => 'robots.txt disallows this URL.',
			);
		}
		$wait = 1.0 - ( microtime( true ) - self::$last_fetch );
		if ( $wait > 0 ) {
			usleep( (int) ( $wait * 1000000 ) );
		}
		self::$last_fetch = microtime( true );
		return $client->get( $url );
	}

	/**
	 * robots.txt rules for the own host (cached 24 h).
	 *
	 * @param SafeHttpClient $client Client.
	 */
	private function robots( SafeHttpClient $client ): ?Robots {
		if ( ! (bool) ( KnowledgeSettings::get()['respect_robots'] ?? true ) ) {
			return null;
		}
		if ( false !== self::$robots ) {
			return self::$robots;
		}
		$body = get_transient( 'boltchat_robots' );
		if ( false === $body ) {
			$res  = $client->get( home_url( '/robots.txt' ), 512000, 10 );
			$body = $res['ok'] ? $res['body'] : '';
			set_transient( 'boltchat_robots', $body, DAY_IN_SECONDS );
		}
		self::$robots = '' !== (string) $body ? new Robots( (string) $body ) : null;
		return self::$robots;
	}

	/**
	 * Success doc.
	 *
	 * @param string $title Title.
	 * @param string $text  Text.
	 * @return array{ok: bool, title: string, text: string, code: string, message: string}
	 */
	private static function doc( string $title, string $text ): array {
		if ( '' === trim( $text ) ) {
			return self::err( 'empty_content', 'No readable text was found.' );
		}
		return array(
			'ok'      => true,
			'title'   => $title,
			'text'    => $text,
			'code'    => 'ok',
			'message' => '',
		);
	}

	/**
	 * Error doc.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @return array{ok: bool, title: string, text: string, code: string, message: string}
	 */
	private static function err( string $code, string $message ): array {
		return array(
			'ok'      => false,
			'title'   => '',
			'text'    => '',
			'code'    => $code,
			'message' => $message,
		);
	}
}
