<?php
/**
 * Settings sanitisation. Every admin-saved value passes through here.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Settings;

use StackBolt\BoltChat\AI\Providers\Gemini\GeminiProvider;

defined( 'ABSPATH' ) || exit;

/**
 * One method per option group. Unknown keys are dropped; values are clamped.
 */
final class Sanitizer {

	/**
	 * Widget settings (boltchat_settings).
	 *
	 * @param array<string, mixed> $in      Input.
	 * @param array<string, mixed> $current Current value.
	 * @return array<string, mixed>
	 */
	public static function widget( array $in, array $current ): array {
		$out = $current;
		if ( array_key_exists( 'enabled', $in ) ) {
			$out['enabled'] = (bool) $in['enabled'];
		}
		if ( isset( $in['visibility'] ) ) {
			$out['visibility'] = in_array( $in['visibility'], array( 'admins', 'everyone' ), true ) ? $in['visibility'] : 'admins';
		}
		if ( isset( $in['display'] ) && is_array( $in['display'] ) ) {
			$d = $in['display'];
			if ( isset( $d['mode'] ) ) {
				$out['display']['mode'] = in_array( $d['mode'], array( 'all', 'include', 'exclude' ), true ) ? $d['mode'] : 'all';
			}
			if ( isset( $d['paths'] ) ) {
				$out['display']['paths'] = self::lines( $d['paths'], 50, 200 );
			}
			if ( array_key_exists( 'hide_logged_in', $d ) ) {
				$out['display']['hide_logged_in'] = (bool) $d['hide_logged_in'];
			}
		}
		if ( isset( $in['appearance'] ) && is_array( $in['appearance'] ) ) {
			$a   = $in['appearance'];
			$cur = $out['appearance'];
			$map = array(
				'name'    => static fn( $v ) => mb_substr( sanitize_text_field( (string) $v ), 0, 40 ),
				'welcome' => static fn( $v ) => mb_substr( sanitize_textarea_field( (string) $v ), 0, 300 ),
				'intro'   => static fn( $v ) => mb_substr( sanitize_textarea_field( (string) $v ), 0, 300 ),
			);
			foreach ( $map as $key => $fn ) {
				if ( isset( $a[ $key ] ) ) {
					$cur[ $key ] = $fn( $a[ $key ] );
				}
			}
			if ( '' === $cur['name'] ) {
				$cur['name'] = 'Bolt';
			}
			if ( isset( $a['avatar_id'] ) ) {
				$id               = absint( $a['avatar_id'] );
				$cur['avatar_id'] = ( $id && wp_attachment_is_image( $id ) ) ? $id : 0;
			}
			foreach ( array( 'primary', 'accent', 'ink' ) as $color ) {
				if ( isset( $a[ $color ] ) ) {
					$hex           = sanitize_hex_color( (string) $a[ $color ] );
					$cur[ $color ] = $hex ? $hex : $cur[ $color ];
				}
			}
			$enums = array(
				'position'      => array( 'right', 'left' ),
				'size'          => array( 'small', 'medium', 'large' ),
				'launcher_icon' => array( 'sparkle', 'bolt', 'chat', 'question' ),
				'header'        => array( 'solid', 'light' ),
			);
			foreach ( $enums as $key => $allowed ) {
				if ( isset( $a[ $key ] ) ) {
					$cur[ $key ] = in_array( $a[ $key ], $allowed, true ) ? $a[ $key ] : $allowed[0];
				}
			}
			if ( isset( $a['radius'] ) ) {
				$cur['radius'] = max( 0, min( 28, (int) $a['radius'] ) );
			}
			if ( isset( $a['suggested'] ) ) {
				$cur['suggested'] = self::lines( $a['suggested'], 6, 120 );
			}
			if ( array_key_exists( 'powered_by', $a ) ) {
				$cur['powered_by'] = (bool) $a['powered_by'];
			}
			$out['appearance'] = $cur;
		}
		return $out;
	}

	/**
	 * AI settings (boltchat_ai_settings), excluding the key.
	 *
	 * @param array<string, mixed> $in      Input.
	 * @param array<string, mixed> $current Current.
	 * @param string[]             $providers Registered provider ids.
	 * @return array<string, mixed>
	 */
	public static function ai( array $in, array $current, array $providers ): array {
		$out = $current;
		if ( isset( $in['provider'] ) && in_array( $in['provider'], $providers, true ) ) {
			$out['provider'] = $in['provider'];
		}
		if ( isset( $in['model'] ) ) {
			$model = GeminiProvider::sanitize_model( (string) $in['model'] );
			if ( '' !== $model ) {
				$out['model'] = $model;
			}
		}
		if ( isset( $in['temperature'] ) ) {
			$out['temperature'] = round( max( 0.0, min( 2.0, (float) $in['temperature'] ) ), 2 );
		}
		if ( isset( $in['max_output_tokens'] ) ) {
			$out['max_output_tokens'] = max( 64, min( 8192, (int) $in['max_output_tokens'] ) );
		}
		if ( isset( $in['timeout'] ) ) {
			$out['timeout'] = max( 5, min( 60, (int) $in['timeout'] ) );
		}
		if ( isset( $in['history_turns'] ) ) {
			$out['history_turns'] = max( 0, min( 20, (int) $in['history_turns'] ) );
		}
		if ( isset( $in['thinking_level'] ) ) {
			$out['thinking_level'] = in_array( $in['thinking_level'], array( '', 'minimal', 'low', 'medium', 'high' ), true ) ? $in['thinking_level'] : 'low';
		}
		if ( isset( $in['instructions'] ) ) {
			$out['instructions'] = mb_substr( sanitize_textarea_field( (string) $in['instructions'] ), 0, 4000 );
		}
		if ( isset( $in['contact_fallback'] ) ) {
			$out['contact_fallback'] = mb_substr( sanitize_textarea_field( (string) $in['contact_fallback'] ), 0, 300 );
		}
		return $out;
	}

	/**
	 * Knowledge settings.
	 *
	 * @param array<string, mixed> $in      Input.
	 * @param array<string, mixed> $current Current.
	 * @return array<string, mixed>
	 */
	public static function knowledge( array $in, array $current ): array {
		$out  = $current;
		$ints = array(
			'chunk_tokens'  => array( 200, 1200 ),
			'chunk_overlap' => array( 0, 300 ),
			'max_urls'      => array( 10, 5000 ),
		);
		foreach ( $ints as $key => $range ) {
			if ( isset( $in[ $key ] ) ) {
				$out[ $key ] = max( $range[0], min( $range[1], (int) $in[ $key ] ) );
			}
		}
		if ( isset( $in['extra_hosts'] ) ) {
			$hosts = array();
			foreach ( self::lines( $in['extra_hosts'], 20, 253 ) as $host ) {
				$host = strtolower( (string) preg_replace( '#^https?://#i', '', $host ) );
				$host = trim( (string) strtok( $host, '/' ) );
				if ( preg_match( '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host ) ) {
					$hosts[] = $host;
				}
			}
			$out['extra_hosts'] = array_values( array_unique( $hosts ) );
		}
		if ( isset( $in['exclusions'] ) ) {
			$out['exclusions'] = array_map( static fn( $p ) => str_replace( array( ' ', '"', "'" ), '', $p ), self::lines( $in['exclusions'], 200, 200 ) );
		}
		if ( isset( $in['post_types'] ) ) {
			$allowed           = array_keys( get_post_types( array( 'public' => true ) ) );
			$out['post_types'] = array_values( array_intersect( array_map( 'sanitize_key', (array) $in['post_types'] ), $allowed ) );
		}
		if ( isset( $in['schedule'] ) ) {
			$out['schedule'] = in_array( $in['schedule'], array( 'off', 'daily', 'weekly' ), true ) ? $in['schedule'] : 'daily';
		}
		if ( isset( $in['selectors'] ) ) {
			$out['selectors'] = array_values( array_filter( self::lines( $in['selectors'], 50, 80 ), static fn( $s ) => (bool) preg_match( '/^([.#][A-Za-z0-9_-]+|[a-z][a-z0-9]*)$/i', $s ) ) );
		}
		if ( isset( $in['synonyms'] ) ) {
			$out['synonyms'] = array_values( array_filter( self::lines( $in['synonyms'], 100, 300 ), static fn( $s ) => false !== strpos( $s, ':' ) ) );
		}
		if ( array_key_exists( 'respect_robots', $in ) ) {
			$out['respect_robots'] = (bool) $in['respect_robots'];
		}
		return $out;
	}

	/**
	 * Limits.
	 *
	 * @param array<string, mixed> $in      Input.
	 * @param array<string, mixed> $current Current.
	 * @return array<string, mixed>
	 */
	public static function limits( array $in, array $current ): array {
		$out  = $current;
		$ints = array(
			'session_messages_10min' => 1000,
			'session_messages_day'   => 10000,
			'global_messages_minute' => 10000,
			'daily_token_budget'     => 1000000000,
			'max_message_length'     => 4000,
			'sessions_per_hour_ip'   => 10000,
		);
		foreach ( $ints as $key => $max ) {
			if ( isset( $in[ $key ] ) ) {
				$out[ $key ] = max( 0, min( $max, (int) $in[ $key ] ) );
			}
		}
		if ( $out['max_message_length'] < 50 ) {
			$out['max_message_length'] = 50;
		}
		if ( isset( $in['trusted_proxy_header'] ) ) {
			$allowed                     = array( '', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' );
			$out['trusted_proxy_header'] = in_array( $in['trusted_proxy_header'], $allowed, true ) ? $in['trusted_proxy_header'] : '';
		}
		return $out;
	}

	/**
	 * Advanced settings.
	 *
	 * @param array<string, mixed> $in      Input.
	 * @param array<string, mixed> $current Current.
	 * @return array<string, mixed>
	 */
	public static function advanced( array $in, array $current ): array {
		$out = $current;
		if ( isset( $in['log_level'] ) ) {
			$out['log_level'] = in_array( $in['log_level'], array( 'debug', 'info', 'warning', 'error' ), true ) ? $in['log_level'] : 'warning';
		}
		if ( isset( $in['retention_days'] ) ) {
			$days                  = (int) $in['retention_days'];
			$out['retention_days'] = 0 === $days ? 0 : max( 7, min( 730, $days ) );
		}
		foreach ( array( 'hash_ip', 'delete_data_on_uninstall' ) as $key ) {
			if ( array_key_exists( $key, $in ) ) {
				$out[ $key ] = (bool) $in[ $key ];
			}
		}
		return $out;
	}

	/**
	 * Pricing table.
	 *
	 * @param array<string, mixed> $in Input.
	 * @return array<string, mixed>
	 */
	public static function pricing( array $in ): array {
		$models = array();
		foreach ( (array) ( $in['models'] ?? array() ) as $key => $price ) {
			$key = (string) $key;
			if ( ! preg_match( '#^[a-z0-9_-]+/[A-Za-z0-9._-]+$#', $key ) || ! is_array( $price ) ) {
				continue;
			}
			$models[ $key ] = array(
				'input'  => max( 0, round( (float) ( $price['input'] ?? 0 ), 4 ) ),
				'output' => max( 0, round( (float) ( $price['output'] ?? 0 ), 4 ) ),
			);
		}
		$as_of = (string) ( $in['as_of'] ?? gmdate( 'Y-m-d' ) );
		return array(
			'as_of'  => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $as_of ) ? $as_of : gmdate( 'Y-m-d' ),
			'models' => $models,
		);
	}

	/**
	 * Lines from a string or array, trimmed, de-duplicated, capped.
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Max items.
	 * @param int   $len   Max length each.
	 * @return string[]
	 */
	public static function lines( $value, int $max, int $len ): array {
		$items = is_array( $value ) ? $value : preg_split( '/\r?\n/', (string) $value );
		$out   = array();
		foreach ( (array) $items as $item ) {
			$item = mb_substr( trim( sanitize_text_field( (string) $item ) ), 0, $len );
			if ( '' !== $item ) {
				$out[] = $item;
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, $max );
	}
}
