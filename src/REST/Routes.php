<?php
/**
 * REST route registration.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\REST;

defined( 'ABSPATH' ) || exit;

/**
 * Registers /wp-json/boltchat/v1/*.
 */
final class Routes {

	public const NAMESPACE = 'boltchat/v1';

	/**
	 * Constructor.
	 *
	 * @param PublicController $public_controller Public routes.
	 * @param AdminController  $admin_controller  Admin routes.
	 */
	public function __construct(
		private PublicController $public_controller,
		private AdminController $admin_controller
	) {}

	/**
	 * Register all routes.
	 */
	public function register(): void {
		$this->public_controller->register();
		$this->admin_controller->register();
	}

	/**
	 * Keep page caches away from BoltChat responses.
	 *
	 * @param \WP_HTTP_Response $result  Result.
	 * @param \WP_REST_Server   $server  Server.
	 * @param \WP_REST_Request  $request Request.
	 * @return \WP_HTTP_Response
	 */
	public static function no_cache_headers( $result, $server, $request ) {
		if ( $result instanceof \WP_HTTP_Response && 0 === strpos( (string) $request->get_route(), '/' . self::NAMESPACE . '/' ) ) {
			$headers = $result->get_headers();
			if ( ! isset( $headers['Cache-Control'] ) ) {
				$result->header( 'Cache-Control', 'no-store' );
			}
			// LiteSpeed Cache: never cache these responses.
			$result->header( 'X-LiteSpeed-Cache-Control', isset( $headers['Cache-Control'] ) && false !== strpos( $headers['Cache-Control'], 'public' ) ? 'public,max-age=300' : 'no-cache' );
		}
		return $result;
	}
}
