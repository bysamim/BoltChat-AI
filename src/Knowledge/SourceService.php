<?php
/**
 * Knowledge source management and crawl jobs.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge;

use StackBolt\BoltChat\Integrations\WordPress\PostSourceProvider;
use StackBolt\BoltChat\Jobs\JobQueue;
use StackBolt\BoltChat\Knowledge\Crawl\SitemapParser;

defined( 'ABSPATH' ) || exit;

/**
 * Adds, removes and re-indexes sources; runs crawl/sync job slices.
 */
final class SourceService {

	/**
	 * Constructor.
	 *
	 * @param SourceRepository $sources Repository.
	 * @param JobQueue         $jobs    Queue.
	 * @param Indexer          $indexer Indexer.
	 */
	public function __construct(
		private SourceRepository $sources,
		private JobQueue $jobs,
		private Indexer $indexer
	) {}

	/**
	 * Repository.
	 */
	public function repository(): SourceRepository {
		return $this->sources;
	}

	/**
	 * Add a manual FAQ, text or policy entry.
	 *
	 * @param string $type  faq|text|policy.
	 * @param string $title Title or question.
	 * @param string $body  Answer or text.
	 * @return array{id: int, status: string, job_id: int}
	 */
	public function add_manual( string $type, string $title, string $body ): array {
		$id = $this->sources->insert(
			array(
				'type'     => $type,
				'title'    => $title,
				'body'     => $body,
				'priority' => 'faq' === $type ? 2 : ( 'policy' === $type ? 1 : 0 ),
			)
		);
		return array(
			'id'     => $id,
			'status' => 'pending',
			'job_id' => $id ? $this->queue_index( $id ) : 0,
		);
	}

	/**
	 * Update a manual entry and re-index it.
	 *
	 * @param int    $id    Source id.
	 * @param string $title Title.
	 * @param string $body  Body.
	 */
	public function update_manual( int $id, string $title, string $body ): int {
		$this->sources->update(
			$id,
			array(
				'title'  => $title,
				'body'   => $body,
				'status' => 'pending',
			)
		);
		return $this->queue_index( $id, true );
	}

	/**
	 * Add or refresh a post.
	 *
	 * @param int $post_id Post id.
	 * @return int Source id (0 when not indexable).
	 */
	public function add_post( int $post_id ): int {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || ! PostSourceProvider::is_indexable( $post ) ) {
			return 0;
		}
		$existing = $this->sources->find_by_post( $post_id );
		if ( $existing ) {
			if ( 'excluded' === $existing['status'] ) {
				if ( 'excluded_by_admin' === (string) $existing['error_code'] ) {
					return (int) $existing['id'];
				}
				// Excluded automatically (was private, members-only or noindex) and public again now.
				$this->queue_index( (int) $existing['id'], true );
				return (int) $existing['id'];
			}
			// Skip unchanged posts (cheap check before any fetch).
			if ( 'indexed' === $existing['status'] && (string) $existing['source_modified_at'] === (string) $post->post_modified_gmt ) {
				return (int) $existing['id'];
			}
			$this->queue_index( (int) $existing['id'] );
			return (int) $existing['id'];
		}
		$url = (string) get_permalink( $post );
		// A crawled URL for the same page becomes the post source.
		$by_url = $this->sources->find_by_url( $url );
		if ( $by_url ) {
			$this->sources->update(
				(int) $by_url['id'],
				array(
					'type'      => 'wp_post',
					'object_id' => $post_id,
				)
			);
			$this->queue_index( (int) $by_url['id'] );
			return (int) $by_url['id'];
		}
		$id = $this->sources->insert(
			array(
				'type'      => 'wp_post',
				'title'     => PostSourceProvider::title( $post ),
				'url'       => $url,
				'object_id' => $post_id,
			)
		);
		if ( $id ) {
			$this->queue_index( $id );
		}
		return $id;
	}

	/**
	 * Add a URL on an allowed host. Own-site URLs that map to a post become post sources.
	 *
	 * @param string $url URL.
	 * @return array{id: int, code: string}
	 */
	public function add_url( string $url ): array {
		$url   = esc_url_raw( trim( $url ) );
		$check = KnowledgeSettings::policy()->check( $url );
		if ( ! $check['ok'] ) {
			return array(
				'id'   => 0,
				'code' => $check['code'],
			);
		}
		if ( $check['host'] === KnowledgeSettings::own_host() ) {
			$post_id = url_to_postid( $url );
			if ( $post_id ) {
				$id = $this->add_post( $post_id );
				return array(
					'id'   => $id,
					'code' => $id ? 'ok' : 'not_indexable',
				);
			}
		}
		$existing = $this->sources->find_by_url( $url );
		if ( $existing ) {
			if ( 'excluded' !== $existing['status'] ) {
				$this->queue_index( (int) $existing['id'] );
			}
			return array(
				'id'   => (int) $existing['id'],
				'code' => 'ok',
			);
		}
		$id = $this->sources->insert(
			array(
				'type'  => 'url',
				'title' => $url,
				'url'   => SourceRepository::normalise_url( $url ),
			)
		);
		if ( $id ) {
			$this->queue_index( $id );
		}
		return array(
			'id'   => $id,
			'code' => $id ? 'ok' : 'insert_failed',
		);
	}

	/**
	 * Register an uploaded file.
	 *
	 * @param string $type     file_txt|file_pdf.
	 * @param string $title    Title.
	 * @param string $relative Stored file name.
	 * @return array{id: int, status: string, job_id: int}
	 */
	public function add_file( string $type, string $title, string $relative ): array {
		$id = $this->sources->insert(
			array(
				'type'      => $type,
				'title'     => $title,
				'file_path' => $relative,
			)
		);
		return array(
			'id'     => $id,
			'status' => 'pending',
			'job_id' => $id ? $this->queue_index( $id ) : 0,
		);
	}

	/**
	 * Delete a source, its chunks and any stored file.
	 *
	 * @param int $id Id.
	 * @return int Chunks removed.
	 */
	public function delete( int $id ): int {
		$source = $this->sources->find( $id );
		if ( ! $source ) {
			return 0;
		}
		if ( ! empty( $source['file_path'] ) ) {
			PrivateStorage::delete( (string) $source['file_path'] );
		}
		return $this->sources->delete( $id );
	}

	/**
	 * Exclude a source (keeps the row so re-crawls skip it).
	 *
	 * @param int $id Id.
	 */
	public function exclude( int $id ): void {
		$this->sources->delete_chunks( $id );
		$this->sources->update(
			$id,
			array(
				'status'      => 'excluded',
				'chunk_count' => 0,
				'error_code'  => 'excluded_by_admin',
			)
		);
	}

	/**
	 * Queue a re-index (un-excludes).
	 *
	 * @param int  $id    Id.
	 * @param bool $force Re-chunk even when unchanged.
	 */
	public function queue_index( int $id, bool $force = false ): int {
		$source = $this->sources->find( $id );
		if ( $source && 'excluded' === $source['status'] && $force ) {
			$this->sources->update(
				$id,
				array(
					'status'     => 'pending',
					'error_code' => null,
				)
			);
		}
		return $this->jobs->push(
			'index_source',
			array(
				'source_id' => $id,
				'force'     => $force,
			),
			'source:' . $id
		);
	}

	/**
	 * Start a crawl.
	 *
	 * @param array<string, mixed> $args mode (posts|sitemap|homepage), post_types, sitemap_url.
	 * @return int Job id, 0 when one is already running.
	 */
	public function start_crawl( array $args ): int {
		if ( $this->jobs->has_active( 'crawl' ) ) {
			return 0;
		}
		$mode = in_array( $args['mode'] ?? '', array( 'posts', 'sitemap', 'homepage' ), true ) ? (string) $args['mode'] : 'posts';
		$payload = array(
			'mode'       => $mode,
			'post_types' => array_values( array_map( 'sanitize_key', (array) ( $args['post_types'] ?? KnowledgeSettings::get()['post_types'] ) ) ),
			'stage'      => 'discover',
			'offset'     => 0,
			'queue'      => array(),
			'sitemaps'   => array(),
			'added'      => 0,
		);
		if ( 'sitemap' === $mode ) {
			$sitemap               = esc_url_raw( (string) ( $args['sitemap_url'] ?? '' ) );
			$payload['sitemaps'][] = array( '' !== $sitemap ? $sitemap : home_url( '/wp-sitemap.xml' ), 0 );
		}
		return $this->jobs->push( 'crawl', $payload, 'crawl' );
	}

	/**
	 * Run one slice of a crawl job.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @param float                $until   Deadline (microtime).
	 * @return array{done: bool, payload: array<string, mixed>, progress: array{0: int, 1: int}}
	 */
	public function crawl_slice( array $payload, float $until ): array {
		$max  = (int) KnowledgeSettings::get()['max_urls'];
		$mode = (string) $payload['mode'];

		if ( 'posts' === $mode ) {
			$types = (array) $payload['post_types'];
			$total = PostSourceProvider::count( $types );
			while ( microtime( true ) < $until ) {
				$ids = PostSourceProvider::query_ids( $types, (int) $payload['offset'], 50 );
				if ( ! $ids ) {
					return array(
						'done'     => true,
						'payload'  => $payload,
						'progress' => array( $total, $total ),
					);
				}
				foreach ( $ids as $post_id ) {
					if ( $this->add_post( $post_id ) ) {
						++$payload['added'];
					}
				}
				$payload['offset'] = (int) $payload['offset'] + count( $ids );
				if ( (int) $payload['added'] >= $max ) {
					return array(
						'done'     => true,
						'payload'  => $payload,
						'progress' => array( $total, $total ),
					);
				}
			}
			return array(
				'done'     => false,
				'payload'  => $payload,
				'progress' => array( min( (int) $payload['offset'], $total ), $total ),
			);
		}

		$client = KnowledgeSettings::client();
		if ( 'sitemap' === $mode ) {
			while ( $payload['sitemaps'] && microtime( true ) < $until ) {
				list( $sitemap_url, $depth ) = array_shift( $payload['sitemaps'] );
				$res                         = $client->get( (string) $sitemap_url, SitemapParser::MAX_BYTES, 15 );
				if ( ! $res['ok'] ) {
					continue;
				}
				$parsed = SitemapParser::parse( $res['body'] );
				if ( 'index' === $parsed['type'] && (int) $depth < 2 ) {
					foreach ( $parsed['urls'] as $child ) {
						// Skip sitemaps for users/authors/taxonomies by default.
						if ( preg_match( '#(user|author)#i', $child ) ) {
							continue;
						}
						$payload['sitemaps'][] = array( $child, (int) $depth + 1 );
					}
				} elseif ( 'urlset' === $parsed['type'] ) {
					$payload['queue'] = array_values( array_unique( array_merge( $payload['queue'], $parsed['urls'] ) ) );
				}
			}
		} elseif ( 'homepage' === $mode && 'discover' === $payload['stage'] ) {
			$res = $client->get( home_url( '/' ) );
			if ( $res['ok'] ) {
				$payload['queue'] = SitemapParser::links( $res['body'], home_url( '/' ), KnowledgeSettings::own_host() );
				array_unshift( $payload['queue'], home_url( '/' ) );
			}
			$payload['stage'] = 'add';
		}

		if ( $payload['sitemaps'] ) {
			return array(
				'done'     => false,
				'payload'  => $payload,
				'progress' => array( 0, 0 ),
			);
		}
		$payload['stage'] = 'add';
		$total            = min( $max, count( $payload['queue'] ) + (int) $payload['offset'] );
		while ( $payload['queue'] && microtime( true ) < $until && (int) $payload['offset'] < $max ) {
			$url = (string) array_shift( $payload['queue'] );
			$this->add_url( $url );
			$payload['offset'] = (int) $payload['offset'] + 1;
		}
		$done = ! $payload['queue'] || (int) $payload['offset'] >= $max;
		return array(
			'done'     => $done,
			'payload'  => $payload,
			'progress' => array( (int) $payload['offset'], max( $total, (int) $payload['offset'] ) ),
		);
	}

	/**
	 * Scheduled sync: re-queue changed posts and stale URL sources.
	 */
	public function sync(): void {
		// Discover posts that were published since the last run (and refresh changed ones).
		$this->start_crawl( array( 'mode' => 'posts' ) );
		global $wpdb;
		$table = \StackBolt\BoltChat\Database\Schema::table( 'sources' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT id, type, object_id FROM `{$table}` WHERE status IN ('indexed','failed') ORDER BY last_indexed_at ASC LIMIT 1000", ARRAY_A );
		foreach ( $rows ?: array() as $row ) {
			if ( 'wp_post' === $row['type'] ) {
				$this->add_post( (int) $row['object_id'] );
			} elseif ( 'url' === $row['type'] ) {
				$this->queue_index( (int) $row['id'] );
			}
		}
	}

	/**
	 * Index one source now (job handler).
	 *
	 * @param int  $id    Source id.
	 * @param bool $force Force.
	 */
	public function index_now( int $id, bool $force = false ): string {
		return $this->indexer->index( $id, $force );
	}
}
