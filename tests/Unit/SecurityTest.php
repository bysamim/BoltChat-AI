<?php
namespace StackBolt\BoltChat\Tests\Unit;

use PHPUnit\Framework\TestCase;
use StackBolt\BoltChat\Security\Crypto;
use StackBolt\BoltChat\Security\Redactor;
use StackBolt\BoltChat\Security\TokenHasher;
use StackBolt\BoltChat\Security\Ulid;
use StackBolt\BoltChat\Security\UrlPolicy;

final class SecurityTest extends TestCase {

	protected function tearDown(): void {
		Redactor::reset();
	}

	public function test_redactor_masks_keys_headers_and_query_strings(): void {
		$key = 'AIza' . str_repeat( 'x', 35 );
		$out = Redactor::text( "key $key header x-goog-api-key: abc123 url https://g.test/v1?key=secret&x=1 Authorization: Bearer tok sk-ant-abcdefghijklmnopqrstu" );
		$this->assertStringNotContainsString( $key, $out );
		$this->assertStringNotContainsString( 'abc123', $out );
		$this->assertStringNotContainsString( 'secret', $out );
		$this->assertStringNotContainsString( 'Bearer tok', $out );
		$this->assertStringNotContainsString( 'sk-ant-abc', $out );
		$this->assertStringContainsString( 'x=1', $out );
	}

	public function test_redactor_masks_registered_secrets_and_sensitive_array_keys(): void {
		Redactor::register_secret( 'my-literal-secret-value' );
		$out = Redactor::value( array( 'msg' => 'see my-literal-secret-value', 'api_key' => 'zzz', 'nested' => array( 'token' => 'abc' ), 'count' => 3 ) );
		$this->assertSame( 'see ' . Redactor::MASK, $out['msg'] );
		$this->assertSame( Redactor::MASK, $out['api_key'] );
		$this->assertSame( Redactor::MASK, $out['nested']['token'] );
		$this->assertSame( 3, $out['count'] );
	}

	public function test_crypto_round_trip_and_tamper_detection(): void {
		$c   = new Crypto();
		$enc = $c->encrypt( 'AIza-secret' );
		$this->assertStringStartsWith( 'bc1:', $enc );
		$this->assertStringNotContainsString( 'AIza-secret', $enc );
		$this->assertSame( 'AIza-secret', $c->decrypt( $enc ) );
		$this->assertNotSame( $enc, $c->encrypt( 'AIza-secret' ), 'Nonce must be random.' );

		$raw = base64_decode( substr( $enc, 4 ) );
		$raw[ strlen( $raw ) - 1 ] = chr( ord( $raw[ strlen( $raw ) - 1 ] ) ^ 1 );
		$this->assertNull( $c->decrypt( 'bc1:' . base64_encode( $raw ) ) );
		$this->assertNull( $c->decrypt( 'plain' ) );
		$this->assertNull( $c->decrypt( 'bc1:!!!' ) );
		$this->assertNull( ( new Crypto( str_repeat( 'k', 32 ) ) )->decrypt( $enc ), 'Different key must fail.' );
	}

	public function test_tokens_and_hashes(): void {
		$t = TokenHasher::generate();
		$this->assertTrue( TokenHasher::is_well_formed( $t ) );
		$this->assertFalse( TokenHasher::is_well_formed( 'short' ) );
		$this->assertFalse( TokenHasher::is_well_formed( str_repeat( '$', 43 ) ) );
		$this->assertNotSame( $t, TokenHasher::generate() );
		$this->assertSame( TokenHasher::hash( $t ), TokenHasher::hash( $t ) );
		$this->assertSame( 64, strlen( TokenHasher::hash( $t ) ) );
		$this->assertNotSame( TokenHasher::ip_hash( '1.2.3.4' ), TokenHasher::ip_hash( '1.2.3.5' ) );
	}

	public function test_ulid(): void {
		$a = Ulid::generate();
		$this->assertTrue( Ulid::is_valid( $a ) );
		$this->assertSame( 26, strlen( $a ) );
		$this->assertFalse( Ulid::is_valid( 'not-a-ulid' ) );
		$this->assertFalse( Ulid::is_valid( strtolower( $a ) . 'x' ) );
		$this->assertNotSame( $a, Ulid::generate() );
	}

	public static function ip_provider(): array {
		return array(
			array( '8.8.8.8', true ),
			array( '1.1.1.1', true ),
			array( '127.0.0.1', false ),
			array( '10.1.2.3', false ),
			array( '172.16.0.1', false ),
			array( '192.168.1.1', false ),
			array( '169.254.169.254', false ),
			array( '100.64.0.1', false ),
			array( '0.0.0.0', false ),
			array( '::1', false ),
			array( 'fd00::1', false ),
			array( 'fe80::1', false ),
			array( '::ffff:127.0.0.1', false ),
			array( '2606:4700:4700::1111', true ),
			array( 'garbage', false ),
		);
	}

	/**
	 * @dataProvider ip_provider
	 */
	public function test_public_ip_matrix( string $ip, bool $public ): void {
		$this->assertSame( $public, UrlPolicy::is_public_ip( $ip ), $ip );
	}

	public function test_url_policy(): void {
		$resolver = static function ( string $host ): array {
			return array( 'docs.example.com' => array( '93.184.216.34' ), 'evil.example.com' => array( '10.0.0.5' ) )[ $host ] ?? array();
		};
		$p = new UrlPolicy( 'mysite.local', array( 'docs.example.com', 'evil.example.com', 'nodns.example.com' ), array( '/cart*', '*?add-to-cart=*' ), $resolver );
		$this->assertTrue( $p->check( 'http://mysite.local/about' )['ok'], 'Own host allowed even on loopback.' );
		$this->assertTrue( $p->check( 'http://mysite.local:10003/about' )['ok'], 'Own host may use LocalWP port.' );
		$this->assertSame( array( '93.184.216.34' ), $p->check( 'https://docs.example.com/x' )['ips'] );
		$this->assertSame( 'host_not_allowed', $p->check( 'https://evil.example.com/' )['code'] );
		$this->assertSame( 'dns_failed', $p->check( 'https://nodns.example.com/' )['code'] );
		$this->assertSame( 'host_not_allowed', $p->check( 'https://other.com/' )['code'] );
		$this->assertSame( 'host_not_allowed', $p->check( 'https://docs.example.com:8080/' )['code'] );
		$this->assertSame( 'invalid_url', $p->check( 'ftp://mysite.local/' )['code'] );
		$this->assertSame( 'invalid_url', $p->check( 'http://user:pw@mysite.local/' )['code'] );
		$this->assertSame( 'invalid_url', $p->check( 'not a url' )['code'] );
		$this->assertSame( 'excluded', $p->check( 'http://mysite.local/cart/' )['code'] );
		$this->assertSame( 'excluded', $p->check( 'http://mysite.local/shop?add-to-cart=12' )['code'] );
	}
}
