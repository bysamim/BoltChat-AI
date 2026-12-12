<?php
/**
 * SSRF-safe HTTP fetcher for the knowledge crawler.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Fetches only allowlisted URLs, follows redirects manually and pins DNS.
 */
final class SafeHttpClient {

	public const USER_AGENT    = 'BoltChatBot/1.0 (+https://stackbolt.net/boltchat)';
	public const MAX_REDIRECTS = 3;

	/**
	 * Policy.
	 *
	 * @var UrlPolicy
	 */
	private UrlPolicy $policy;

	/**
	 * Pinned host => ip for the request in flight.
	 *
	 * @var array{host: string, ip: string, port: int}|null
	 */
	private ?array $pin = null;

	/**
	 * Constructor.
	 *
	 * @param UrlPolicy $policy URL policy.
	 */
	public function __construct( UrlPolicy $policy ) {
		$this->policy = $policy;
	}

	/**
	 * Policy in use.
	 */
	public function policy(): UrlPolicy {
		return $this->policy;
	}

	/**
	 * GET a URL.
	 *
	 * @param string $url       URL.
	 * @param int    $max_bytes Body cap.
	 * @param int    $timeout   Seconds.
	 * @return array{ok: bool, code: string, status: int, body: string, url: string, content_type: string, message: string}
	 */
	public function get( string $url, int $max_bytes = 2097152, int $timeout = 15 ): array {
		$current = $url;
		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			$check = $this->policy->check( $current );
			if ( ! $check['ok'] ) {
				return self::result( false, $check['code'], 0, '', $current, '', 'URL not allowed: ' . $check['code'] );
			}

			$own       = $check['host'] === $this->policy->own_host();
			$this->pin = null;
			if ( ! $own && ! empty( $check['ips'] ) ) {
				$parts     = wp_parse_url( $current );
				$port      = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === strtolower( (string) ( $parts['scheme'] ?? '' ) ) ? 443 : 80 );
				$this->pin = array(
					'host' => $check['host'],
					'ip'   => $check['ips'][0],
					'port' => $port,
				);
			}

			add_action( 'http_api_curl', array( $this, 'pin_curl' ), 10, 1 );
			$response = wp_remote_get(
				$current,
				array(
					'timeout'             => $timeout,
					'redirection'         => 0,
					'user-agent'          => self::USER_AGENT,
					'limit_response_size' => $max_bytes,
					'reject_unsafe_urls'  => ! $own,
					// Local sites often use self-signed certificates; core's loopback requests use the same filter.
					'sslverify'           => $own ? (bool) apply_filters( 'https_local_ssl_verify', false ) : true, // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
					'headers'             => array( 'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,text/plain;q=0.8,*/*;q=0.5' ),
				)
			);
			remove_action( 'http_api_curl', array( $this, 'pin_curl' ), 10 );
			$this->pin = null;

			if ( is_wp_error( $response ) ) {
				$msg  = $response->get_error_message();
				$code = false !== stripos( $msg, 'timed out' ) ? 'timeout' : 'fetch_failed';
				return self::result( false, $code, 0, '', $current, '', Redactor::text( $msg ) );
			}

			$status = (int) wp_remote_retrieve_response_code( $response );
			if ( $status >= 300 && $status < 400 ) {
				$location = (string) wp_remote_retrieve_header( $response, 'location' );
				if ( '' === $location ) {
					return self::result( false, 'fetch_failed', $status, '', $current, '', 'Redirect without location.' );
				}
				$current = \WP_Http::make_absolute_url( $location, $current );
				continue;
			}

			$body = (string) wp_remote_retrieve_body( $response );
			$type = (string) wp_remote_retrieve_header( $response, 'content-type' );
			if ( 404 === $status || 410 === $status ) {
				return self::result( false, 'http_404', $status, '', $current, $type, 'Page not found.' );
			}
			if ( $status >= 500 ) {
				return self::result( false, 'http_5xx', $status, '', $current, $type, 'Server error.' );
			}
			if ( $status >= 400 ) {
				return self::result( false, 'fetch_failed', $status, '', $current, $type, 'HTTP ' . $status );
			}
			if ( strlen( $body ) >= $max_bytes ) {
				return self::result( false, 'too_large', $status, '', $current, $type, 'Response exceeded the size limit.' );
			}
			return self::result( true, 'ok', $status, $body, $current, $type, '' );
		}
		return self::result( false, 'too_many_redirects', 0, '', $current, '', 'Too many redirects.' );
	}

	/**
	 * Pin cURL to the validated IP to defeat DNS rebinding.
	 *
	 * @param mixed $handle cURL handle.
	 */
	public function pin_curl( $handle ): void {
		if ( null === $this->pin || ! defined( 'CURLOPT_RESOLVE' ) ) {
			return;
		}
		$ip = $this->pin['ip'];
		if ( false !== strpos( $ip, ':' ) ) {
			$ip = '[' . $ip . ']';
		}
		curl_setopt( $handle, CURLOPT_RESOLVE, array( $this->pin['host'] . ':' . $this->pin['port'] . ':' . $ip ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
	}

	/**
	 * Build a result array.
	 *
	 * @param bool   $ok      Success.
	 * @param string $code    Code.
	 * @param int    $status  HTTP status.
	 * @param string $body    Body.
	 * @param string $url     Final URL.
	 * @param string $type    Content type.
	 * @param string $message Message.
	 * @return array{ok: bool, code: string, status: int, body: string, url: string, content_type: string, message: string}
	 */
	private static function result( bool $ok, string $code, int $status, string $body, string $url, string $type, string $message ): array {
		return array(
			'ok'           => $ok,
			'code'         => $code,
			'status'       => $status,
			'body'         => $body,
			'url'          => $url,
			'content_type' => $type,
			'message'      => $message,
		);
	}
}
