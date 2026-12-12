<?php
/**
 * Decides which URLs the crawler may fetch.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Host allowlist, private-address blocking and path exclusions.
 */
final class UrlPolicy {

	/**
	 * Allowed hosts (lower case). The first is the site's own host.
	 *
	 * @var string[]
	 */
	private array $hosts;

	/**
	 * Exclusion patterns (* wildcard), matched against path + query.
	 *
	 * @var string[]
	 */
	private array $exclusions;

	/**
	 * DNS resolver, injectable for tests.
	 *
	 * @var callable(string): string[]
	 */
	private $resolver;

	/**
	 * Constructor.
	 *
	 * @param string                         $own_host   Site host.
	 * @param string[]                       $extra      Extra admin-approved hosts.
	 * @param string[]                       $exclusions Path patterns.
	 * @param callable(string): string[]|null $resolver  Returns IPs for a host.
	 */
	public function __construct( string $own_host, array $extra = array(), array $exclusions = array(), ?callable $resolver = null ) {
		$this->hosts      = array_values( array_unique( array_filter( array_map( 'strtolower', array_merge( array( $own_host ), $extra ) ) ) ) );
		$this->exclusions = $exclusions;
		$this->resolver   = $resolver ?? array( self::class, 'resolve' );
	}

	/**
	 * Own host.
	 */
	public function own_host(): string {
		return $this->hosts[0] ?? '';
	}

	/**
	 * Validate a URL for fetching.
	 *
	 * @param string $url URL.
	 * @return array{ok: bool, code: string, host: string, ips: string[]}
	 */
	public function check( string $url ): array {
		$fail  = static function ( string $code ): array {
			return array(
				'ok'   => false,
				'code' => $code,
				'host' => '',
				'ips'  => array(),
			);
		};
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return $fail( 'invalid_url' );
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return $fail( 'invalid_url' );
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return $fail( 'invalid_url' );
		}
		$host = strtolower( rtrim( $parts['host'], '.' ) );
		if ( isset( $parts['port'] ) && ! in_array( (int) $parts['port'], array( 80, 443 ), true ) && $host !== $this->own_host() ) {
			return $fail( 'host_not_allowed' );
		}
		if ( ! in_array( $host, $this->hosts, true ) ) {
			return $fail( 'host_not_allowed' );
		}
		if ( $this->is_excluded( $url ) ) {
			return $fail( 'excluded' );
		}

		// The site's own host may be a loopback or private address (LocalWP, Docker, intranet).
		if ( $host === $this->own_host() ) {
			return array(
				'ok'   => true,
				'code' => 'ok',
				'host' => $host,
				'ips'  => array(),
			);
		}

		$ips = ( $this->resolver )( $host );
		if ( empty( $ips ) ) {
			return $fail( 'dns_failed' );
		}
		foreach ( $ips as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return $fail( 'host_not_allowed' );
			}
		}
		return array(
			'ok'   => true,
			'code' => 'ok',
			'host' => $host,
			'ips'  => $ips,
		);
	}

	/**
	 * Whether a URL's path/query matches an exclusion pattern.
	 *
	 * @param string $url URL.
	 */
	public function is_excluded( string $url ): bool {
		$parts = wp_parse_url( $url );
		$path  = ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		foreach ( $this->exclusions as $pattern ) {
			$pattern = trim( (string) $pattern );
			if ( '' === $pattern ) {
				continue;
			}
			$regex = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#i';
			if ( preg_match( $regex, $path ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an IP is publicly routable.
	 *
	 * @param string $ip IPv4 or IPv6.
	 */
	public static function is_public_ip( string $ip ): bool {
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		// Unwrap IPv4-mapped IPv6 (::ffff:10.0.0.1).
		if ( preg_match( '/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m ) ) {
			$ip = $m[1];
		}
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$long    = ip2long( $ip );
			$blocked = array(
				array( '0.0.0.0', 8 ),
				array( '10.0.0.0', 8 ),
				array( '100.64.0.0', 10 ),
				array( '127.0.0.0', 8 ),
				array( '169.254.0.0', 16 ),
				array( '172.16.0.0', 12 ),
				array( '192.0.0.0', 24 ),
				array( '192.168.0.0', 16 ),
				array( '198.18.0.0', 15 ),
				array( '224.0.0.0', 4 ),
				array( '240.0.0.0', 4 ),
			);
			foreach ( $blocked as $range ) {
				$mask = -1 << ( 32 - $range[1] );
				if ( ( $long & $mask ) === ( ip2long( $range[0] ) & $mask ) ) {
					return false;
				}
			}
			return true;
		}
		$bin = inet_pton( $ip );
		if ( false === $bin ) {
			return false;
		}
		$first = ord( $bin[0] );
		if ( 0xfc === ( $first & 0xfe ) ) { // fc00::/7 unique local.
			return false;
		}
		if ( 0xfe === $first && 0x80 === ( ord( $bin[1] ) & 0xc0 ) ) { // fe80::/10 link local.
			return false;
		}
		if ( 0xff === $first ) { // Multicast.
			return false;
		}
		return '::1' !== $ip && '::' !== $ip;
	}

	/**
	 * Resolve a host to all its A and AAAA records.
	 *
	 * @param string $host Host name or IP literal.
	 * @return string[]
	 */
	public static function resolve( string $host ): array {
		$host = trim( $host, '[]' );
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}
		$ips     = array();
		$records = @dns_get_record( $host, DNS_A | DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_array( $records ) ) {
			foreach ( $records as $record ) {
				if ( ! empty( $record['ip'] ) ) {
					$ips[] = $record['ip'];
				} elseif ( ! empty( $record['ipv6'] ) ) {
					$ips[] = $record['ipv6'];
				}
			}
		}
		if ( empty( $ips ) ) {
			$v4 = gethostbynamel( $host );
			if ( is_array( $v4 ) ) {
				$ips = $v4;
			}
		}
		return array_values( array_unique( $ips ) );
	}
}
