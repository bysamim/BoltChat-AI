<?php
/**
 * Unit test bootstrap: minimal WordPress shims for pure classes.
 */
define( 'ABSPATH', __DIR__ . '/' );
require_once __DIR__ . '/phpstan-bootstrap.php';
define( 'LOGGED_IN_KEY', 'unit-test-key' );
define( 'LOGGED_IN_SALT', 'unit-test-salt' );

require_once __DIR__ . '/../src/Core/Autoloader.php';
\StackBolt\BoltChat\Core\Autoloader::register( 'StackBolt\\BoltChat\\', __DIR__ . '/../src/' );

if ( ! function_exists( '__' ) ) {
	function __( $t, $d = null ) { return $t; }
	function esc_html__( $t, $d = null ) { return $t; }
	function _x( $t, $c, $d = null ) { return $t; }
	function _n( $s, $p, $n, $d = null ) { return 1 === $n ? $s : $p; }
	function wp_salt( $scheme = 'auth' ) { return 'salt-' . $scheme; }
	function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
	function apply_filters( $hook, $value, ...$args ) { return $value; }
	function do_action( ...$args ) {}
	function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
	function esc_attr( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
	function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
	function esc_url_raw( $v ) { return (string) $v; }
	function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
	function sanitize_textarea_field( $v ) { return trim( strip_tags( (string) $v ) ); }
	function sanitize_hex_color( $c ) { return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $c ) ? $c : null; }
	function absint( $v ) { return abs( (int) $v ); }
	function is_wp_error( $v ) { return $v instanceof WP_Error; }
	function wp_remote_retrieve_response_code( $r ) { return $r['response']['code'] ?? 0; }
	function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
	function get_option( $name, $default = false ) { return $GLOBALS['bc_test_options'][ $name ] ?? $default; }
	function home_url( $p = '' ) { return 'https://example.test' . $p; }
	function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); }
	function wp_unslash( $v ) { return $v; }
	class WP_Error {
		public function __construct( public $code = '', public $message = '', public $data = '' ) {}
		public function get_error_message() { return $this->message; }
		public function get_error_code() { return $this->code; }
	}
}

// Link extraction (WP_Http) is covered by tests/Integration on a real WordPress install.
