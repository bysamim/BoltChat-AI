<?php
/**
 * Aggregations for the dashboard, analytics and usage screens.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Analytics;

use StackBolt\BoltChat\Database\Schema;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Read-only queries over created_at indexes; results cached 10 minutes.
 */
final class StatsService {

	/**
	 * Date bounds (UTC) from Y-m-d strings.
	 *
	 * @param string $from From.
	 * @param string $to   To.
	 * @return array{0: string, 1: string}
	 */
	public static function bounds( string $from, string $to ): array {
		$valid = static fn( $d ) => (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d );
		$to    = $valid( $to ) ? $to : gmdate( 'Y-m-d' );
		$from  = $valid( $from ) ? $from : gmdate( 'Y-m-d', strtotime( $to . ' -29 days' ) );
		if ( $from > $to ) {
			list( $from, $to ) = array( $to, $from );
		}
		return array( $from . ' 00:00:00', $to . ' 23:59:59' );
	}

	/**
	 * Dashboard tiles.
	 *
	 * @param int $days 7, 30 or 90.
	 * @return array<string, mixed>
	 */
	public function dashboard( int $days ): array {
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;
		return $this->cached(
			'dash_' . $days,
			function () use ( $days ) {
				global $wpdb;
				list( $from, $to ) = self::bounds( gmdate( 'Y-m-d', strtotime( '-' . ( $days - 1 ) . ' days' ) ), gmdate( 'Y-m-d' ) );
				$c                 = Schema::table( 'conversations' );
				$m                 = Schema::table( 'messages' );
				$f                 = Schema::table( 'feedback' );
				$u                 = Schema::table( 'usage' );
				$s                 = Schema::table( 'sources' );

				$conversations = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$c}` WHERE created_at BETWEEN %s AND %s", $from, $to ) );
				$msg           = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(role='user') AS user_msgs, SUM(role='assistant') AS ai, SUM(role='assistant' AND answered=0) AS unanswered FROM `{$m}` WHERE created_at BETWEEN %s AND %s", $from, $to ), ARRAY_A );
				$fb            = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(rating=1) AS up, SUM(rating=-1) AS down FROM `{$f}` WHERE created_at BETWEEN %s AND %s", $from, $to ), ARRAY_A );
				$usage         = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(input_tokens) AS input, SUM(output_tokens + thinking_tokens) AS output, SUM(cost_estimate) AS cost, SUM(status='error') AS errors FROM `{$u}` WHERE created_at BETWEEN %s AND %s", $from, $to ), ARRAY_A );
				$src           = $wpdb->get_row( "SELECT SUM(status='indexed') AS indexed, SUM(status IN ('pending','indexing')) AS pending, SUM(status='failed') AS failed FROM `{$s}`", ARRAY_A );
				$recent        = $wpdb->get_results( $wpdb->prepare( "SELECT u.content, u.created_at, conv.id AS conversation_id FROM `{$m}` a INNER JOIN `{$m}` u ON u.id = (SELECT MAX(u2.id) FROM `{$m}` u2 WHERE u2.conversation_id = a.conversation_id AND u2.id < a.id AND u2.role = 'user') INNER JOIN `{$c}` conv ON conv.id = a.conversation_id WHERE a.role = 'assistant' AND a.answered = 0 AND a.created_at BETWEEN %s AND %s ORDER BY a.id DESC LIMIT 8", $from, $to ), ARRAY_A );

				return array(
					'range'              => $days . 'd',
					'conversations'      => $conversations,
					'messages'           => (int) ( $msg['user_msgs'] ?? 0 ),
					'ai_responses'       => (int) ( $msg['ai'] ?? 0 ),
					'unanswered'         => (int) ( $msg['unanswered'] ?? 0 ),
					'feedback'           => array(
						'up'   => (int) ( $fb['up'] ?? 0 ),
						'down' => (int) ( $fb['down'] ?? 0 ),
					),
					'sources'            => array(
						'indexed' => (int) ( $src['indexed'] ?? 0 ),
						'pending' => (int) ( $src['pending'] ?? 0 ),
						'failed'  => (int) ( $src['failed'] ?? 0 ),
					),
					'tokens'             => array(
						'input'  => (int) ( $usage['input'] ?? 0 ),
						'output' => (int) ( $usage['output'] ?? 0 ),
					),
					'provider_errors'    => (int) ( $usage['errors'] ?? 0 ),
					'estimated_cost_usd' => round( (float) ( $usage['cost'] ?? 0 ), 4 ),
					'recent_unanswered'  => array_map(
						static fn( $r ) => array(
							'text'            => mb_substr( (string) $r['content'], 0, 200 ),
							'conversation_id' => (int) $r['conversation_id'],
							'created_at'      => (string) $r['created_at'],
						),
						$recent ?: array()
					),
				);
			}
		);
	}

	/**
	 * Analytics time series and top lists.
	 *
	 * @param string $from From (Y-m-d).
	 * @param string $to   To (Y-m-d).
	 * @return array<string, mixed>
	 */
	public function analytics( string $from, string $to ): array {
		list( $f, $t ) = self::bounds( $from, $to );
		return $this->cached(
			'an_' . md5( $f . $t ),
			function () use ( $f, $t ) {
				global $wpdb;
				$c  = Schema::table( 'conversations' );
				$m  = Schema::table( 'messages' );
				$fb = Schema::table( 'feedback' );
				$s  = Schema::table( 'sources' );

				$daily = array();
				for ( $d = strtotime( substr( $f, 0, 10 ) . ' UTC' ); $d <= strtotime( substr( $t, 0, 10 ) . ' UTC' ); $d += DAY_IN_SECONDS ) {
					$daily[ gmdate( 'Y-m-d', $d ) ] = array(
						'date'          => gmdate( 'Y-m-d', $d ),
						'conversations' => 0,
						'messages'      => 0,
						'unanswered'    => 0,
					);
				}
				foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT DATE(created_at) AS d, COUNT(*) AS n FROM `{$c}` WHERE created_at BETWEEN %s AND %s GROUP BY DATE(created_at)", $f, $t ), ARRAY_A ) ?: array() as $r ) {
					if ( isset( $daily[ $r['d'] ] ) ) {
						$daily[ $r['d'] ]['conversations'] = (int) $r['n'];
					}
				}
				foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT DATE(created_at) AS d, SUM(role='user') AS n, SUM(role='assistant' AND answered=0) AS un FROM `{$m}` WHERE created_at BETWEEN %s AND %s GROUP BY DATE(created_at)", $f, $t ), ARRAY_A ) ?: array() as $r ) {
					if ( isset( $daily[ $r['d'] ] ) ) {
						$daily[ $r['d'] ]['messages']   = (int) $r['n'];
						$daily[ $r['d'] ]['unanswered'] = (int) $r['un'];
					}
				}

				// Top questions: normalised user message text (first message of a conversation weighs most).
				$questions = array();
				foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT content FROM `{$m}` WHERE role = 'user' AND created_at BETWEEN %s AND %s ORDER BY id DESC LIMIT 5000", $f, $t ), ARRAY_A ) ?: array() as $r ) {
					$key = self::normalise_question( (string) $r['content'] );
					if ( '' === $key ) {
						continue;
					}
					if ( ! isset( $questions[ $key ] ) ) {
						$questions[ $key ] = array(
							'text'  => mb_substr( trim( (string) $r['content'] ), 0, 160 ),
							'count' => 0,
						);
					}
					++$questions[ $key ]['count'];
				}
				uasort( $questions, static fn( $a, $b ) => $b['count'] <=> $a['count'] );

				$unanswered = $wpdb->get_results( $wpdb->prepare( "SELECT u.content AS text, a.created_at, a.conversation_id FROM `{$m}` a INNER JOIN `{$m}` u ON u.id = (SELECT MAX(u2.id) FROM `{$m}` u2 WHERE u2.conversation_id = a.conversation_id AND u2.id < a.id AND u2.role = 'user') WHERE a.role = 'assistant' AND a.answered = 0 AND a.created_at BETWEEN %s AND %s ORDER BY a.id DESC LIMIT 50", $f, $t ), ARRAY_A );

				$sources = array();
				foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT citations FROM `{$m}` WHERE role = 'assistant' AND citations IS NOT NULL AND citations <> '[]' AND created_at BETWEEN %s AND %s LIMIT 10000", $f, $t ), ARRAY_A ) ?: array() as $r ) {
					foreach ( (array) json_decode( (string) $r['citations'], true ) as $cit ) {
						$sid = (int) ( $cit['source_id'] ?? 0 );
						if ( $sid ) {
							$sources[ $sid ] = array(
								'source_id' => $sid,
								'title'     => (string) ( $cit['title'] ?? '' ),
								'url'       => $cit['url'] ?? null,
								'hits'      => ( $sources[ $sid ]['hits'] ?? 0 ) + 1,
							);
						}
					}
				}
				uasort( $sources, static fn( $a, $b ) => $b['hits'] <=> $a['hits'] );

				$feedback = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(rating=1) AS up, SUM(rating=-1) AS down FROM `{$fb}` WHERE created_at BETWEEN %s AND %s", $f, $t ), ARRAY_A );
				unset( $s );

				return array(
					'from'          => substr( $f, 0, 10 ),
					'to'            => substr( $t, 0, 10 ),
					'daily'         => array_values( $daily ),
					'top_questions' => array_slice( array_values( $questions ), 0, 15 ),
					'top_sources'   => array_slice( array_values( $sources ), 0, 10 ),
					'unanswered'    => array_map(
						static fn( $r ) => array(
							'text'            => mb_substr( (string) $r['text'], 0, 200 ),
							'created_at'      => (string) $r['created_at'],
							'conversation_id' => (int) $r['conversation_id'],
						),
						$unanswered ?: array()
					),
					'feedback'      => array(
						'up'   => (int) ( $feedback['up'] ?? 0 ),
						'down' => (int) ( $feedback['down'] ?? 0 ),
					),
				);
			}
		);
	}

	/**
	 * Usage grouped by model or day.
	 *
	 * @param string $from  From.
	 * @param string $to    To.
	 * @param string $group model|day.
	 * @return array<string, mixed>
	 */
	public function usage( string $from, string $to, string $group = 'model' ): array {
		global $wpdb;
		list( $f, $t ) = self::bounds( $from, $to );
		$u             = Schema::table( 'usage' );
		$by            = 'day' === $group ? 'DATE(created_at)' : 'model';
		$rows          = $wpdb->get_results( $wpdb->prepare( "SELECT {$by} AS k, provider, COUNT(*) AS calls, SUM(status='error') AS errors, SUM(input_tokens) AS input_tokens, SUM(output_tokens) AS output_tokens, SUM(thinking_tokens) AS thinking_tokens, SUM(cost_estimate) AS cost, AVG(latency_ms) AS latency FROM `{$u}` WHERE created_at BETWEEN %s AND %s GROUP BY {$by}, provider ORDER BY k DESC", $f, $t ), ARRAY_A );
		$pricing       = Options::get( 'boltchat_pricing' );
		return array(
			'rows'          => array_map(
				static fn( $r ) => array(
					( 'day' === $group ? 'date' : 'model' ) => (string) $r['k'],
					'provider'           => (string) $r['provider'],
					'calls'              => (int) $r['calls'],
					'errors'             => (int) $r['errors'],
					'input_tokens'       => (int) $r['input_tokens'],
					'output_tokens'      => (int) $r['output_tokens'],
					'thinking_tokens'    => (int) $r['thinking_tokens'],
					'estimated_cost_usd' => round( (float) $r['cost'], 4 ),
					'avg_latency_ms'     => (int) round( (float) $r['latency'] ),
				),
				$rows ?: array()
			),
			'pricing_as_of' => (string) ( $pricing['as_of'] ?? '' ),
			'disclaimer'    => __( 'Estimate only. Your provider invoice is authoritative.', 'boltchat-ai' ),
		);
	}

	/**
	 * Admin conversation list.
	 *
	 * @param array<string, mixed> $filters search, status, rating, unanswered, from, to.
	 * @param int                  $page    Page.
	 * @param int                  $per     Per page.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public function conversations( array $filters, int $page, int $per ): array {
		global $wpdb;
		$c      = Schema::table( 'conversations' );
		$m      = Schema::table( 'messages' );
		$fb     = Schema::table( 'feedback' );
		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], array( 'open', 'closed', 'flagged' ), true ) ) {
			$where[]  = 'c.status = %s';
			$params[] = $filters['status'];
		}
		if ( ! empty( $filters['unanswered'] ) ) {
			$where[] = 'c.unanswered_count > 0';
		}
		if ( ! empty( $filters['from'] ) || ! empty( $filters['to'] ) ) {
			list( $f, $t ) = self::bounds( (string) ( $filters['from'] ?? '' ), (string) ( $filters['to'] ?? '' ) );
			$where[]       = 'c.updated_at BETWEEN %s AND %s';
			array_push( $params, $f, $t );
		}
		if ( isset( $filters['rating'] ) && in_array( (int) $filters['rating'], array( 1, -1 ), true ) ) {
			$where[]  = "EXISTS (SELECT 1 FROM `{$fb}` fx WHERE fx.conversation_id = c.id AND fx.rating = %d)";
			$params[] = (int) $filters['rating'];
		}
		if ( ! empty( $filters['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $filters['search'] ) . '%';
			$where[]  = "(c.title LIKE %s OR EXISTS (SELECT 1 FROM `{$m}` mx WHERE mx.conversation_id = c.id AND mx.content LIKE %s))";
			$params[] = $like;
			$params[] = $like;
		}
		$w     = implode( ' AND ', $where );
		$sql   = "SELECT COUNT(*) FROM `{$c}` c WHERE {$w}";
		$total = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_var( $sql ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.id, c.public_id, c.title, c.status, c.message_count, c.unanswered_count, c.user_id, c.session_id, c.page_url, c.created_at, c.updated_at,
					(SELECT SUM(rating=1) FROM `{$fb}` f1 WHERE f1.conversation_id = c.id) AS up,
					(SELECT SUM(rating=-1) FROM `{$fb}` f2 WHERE f2.conversation_id = c.id) AS down
				FROM `{$c}` c WHERE {$w} ORDER BY c.updated_at DESC LIMIT %d OFFSET %d",
				array_merge( $params, array( $per, max( 0, ( $page - 1 ) * $per ) ) )
			),
			ARRAY_A
		);
		$out = array();
		foreach ( $rows ?: array() as $r ) {
			$user  = $r['user_id'] ? get_userdata( (int) $r['user_id'] ) : null;
			$out[] = array(
				'id'            => (int) $r['id'],
				'public_id'     => (string) $r['public_id'],
				'title'         => (string) $r['title'],
				'visitor'       => $user ? array(
					'type'  => 'user',
					'label' => $user->display_name,
				) : array(
					'type'  => 'guest',
					'label' => 'Guest #' . (int) $r['session_id'],
				),
				'message_count' => (int) $r['message_count'],
				'unanswered'    => (int) $r['unanswered_count'],
				'status'        => (string) $r['status'],
				'page_url'      => (string) $r['page_url'],
				'feedback'      => array(
					'up'   => (int) $r['up'],
					'down' => (int) $r['down'],
				),
				'created_at'    => (string) $r['created_at'],
				'updated_at'    => (string) $r['updated_at'],
			);
		}
		return array(
			'rows'  => $out,
			'total' => $total,
		);
	}

	/**
	 * Normalise a question for grouping.
	 *
	 * @param string $text Text.
	 */
	public static function normalise_question( string $text ): string {
		$text = mb_strtolower( trim( $text ) );
		$text = (string) preg_replace( '/[^\p{L}\p{N}\s]+/u', ' ', $text );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		return trim( mb_substr( $text, 0, 120 ) );
	}

	/**
	 * Clear cached stats.
	 */
	public static function flush(): void {
		update_option( 'boltchat_stats_gen', time(), false );
	}

	/**
	 * Transient cache wrapper.
	 *
	 * @param string   $key Key.
	 * @param callable $fn  Producer.
	 * @return array<string, mixed>
	 */
	private function cached( string $key, callable $fn ): array {
		$gen   = (int) get_option( 'boltchat_stats_gen', 0 );
		$tkey  = 'boltchat_' . md5( $key . '|' . $gen );
		$value = get_transient( $tkey );
		if ( is_array( $value ) ) {
			return $value;
		}
		$value = (array) $fn();
		set_transient( $tkey, $value, 10 * MINUTE_IN_SECONDS );
		return $value;
	}
}
