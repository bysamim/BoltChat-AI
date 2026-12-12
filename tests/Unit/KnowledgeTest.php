<?php
namespace StackBolt\BoltChat\Tests\Unit;

use PHPUnit\Framework\TestCase;
use StackBolt\BoltChat\Knowledge\Chunker;
use StackBolt\BoltChat\Knowledge\HtmlCleaner;
use StackBolt\BoltChat\Knowledge\Normalizer;
use StackBolt\BoltChat\Knowledge\Crawl\Robots;
use StackBolt\BoltChat\Knowledge\Crawl\SitemapParser;

final class KnowledgeTest extends TestCase {

	public function test_normalizer(): void {
		$this->assertSame( "Hello world\n\nNext", Normalizer::normalize( "  Hello\t\u{00A0}world  \r\n\r\n\r\n\r\nNext  " ) );
		$this->assertSame( 3, Normalizer::tokens( str_repeat( 'a', 12 ) ) );
	}

	public function test_html_cleaner_drops_chrome_and_keeps_structure(): void {
		$html = '<html><head><title>Pricing | Site</title><meta name="robots" content="index"><script>evil()</script><style>.x{}</style></head><body>'
			. '<header id="header">Menu Home About</header><nav>Nav links</nav>'
			. '<main><h1>Pricing</h1><p>Our plan costs <strong>$9</strong>.</p><h2>FAQ</h2><ul><li>Cancel anytime</li><li>No setup fee</li></ul>'
			. '<table><tr><th>Plan</th><th>Price</th></tr><tr><td>Pro</td><td>$19</td></tr></table>'
			. '<div class="cookie-banner">Accept cookies</div><form><input name="q"></form></main>'
			. '<footer>Copyright</footer></body></html>';
		$r = HtmlCleaner::clean( $html, array( '.cookie-banner' ) );
		$this->assertFalse( $r['noindex'] );
		$this->assertStringContainsString( 'Pricing', $r['title'] );
		$this->assertStringContainsString( '# Pricing', $r['text'] );
		$this->assertStringContainsString( '## FAQ', $r['text'] );
		$this->assertStringContainsString( '- Cancel anytime', $r['text'] );
		$this->assertStringContainsString( 'Pro | $19', $r['text'] );
		$this->assertStringContainsString( 'Our plan costs $9.', $r['text'] );
		foreach ( array( 'evil()', 'Nav links', 'Menu Home', 'Accept cookies', 'Copyright' ) as $gone ) {
			$this->assertStringNotContainsString( $gone, $r['text'], $gone );
		}
	}

	public function test_html_cleaner_detects_noindex(): void {
		$this->assertTrue( HtmlCleaner::clean( '<html><head><meta name="robots" content="noindex, follow"></head><body><p>x</p></body></html>' )['noindex'] );
	}

	public function test_selector_to_xpath(): void {
		$this->assertNotNull( HtmlCleaner::selector_to_xpath( '#main' ) );
		$this->assertNotNull( HtmlCleaner::selector_to_xpath( '.a' ) );
		$this->assertNotNull( HtmlCleaner::selector_to_xpath( 'nav' ) );
		$this->assertNull( HtmlCleaner::selector_to_xpath( 'div > a[href]' ) );
	}

	public function test_chunker_splits_by_heading_and_size_with_prefix(): void {
		$para = trim( str_repeat( 'Lorem ipsum dolor sit amet consectetur. ', 30 ) );
		$text = "# Shipping\n\n" . implode( "\n\n", array_fill( 0, 8, $para ) ) . "\n\n# Returns\n\nReturns are free within 30 days.";
		$chunks = ( new Chunker( 600, 80 ) )->chunk( 'Help', $text );
		$this->assertGreaterThan( 2, count( $chunks ) );
		$this->assertSame( 'Shipping', $chunks[0]['heading'] );
		$this->assertStringStartsWith( 'Help > Shipping', $chunks[0]['content'] );
		$last = end( $chunks );
		$this->assertSame( 'Returns', $last['heading'] );
		$this->assertStringContainsString( '30 days', $last['content'] );
		foreach ( $chunks as $c ) {
			$this->assertLessThanOrEqual( 800, $c['tokens'] );
		}
	}

	public function test_robots(): void {
		$r = new Robots( "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\nDisallow: /private\n\nUser-agent: Googlebot\nDisallow: /" );
		$this->assertTrue( $r->allowed( '/about' ) );
		$this->assertFalse( $r->allowed( '/wp-admin/options.php' ) );
		$this->assertTrue( $r->allowed( '/wp-admin/admin-ajax.php' ) );
		$this->assertFalse( $r->allowed( '/private/page' ) );
		$this->assertFalse( ( new Robots( "User-agent: BoltChatBot\nDisallow: /" ) )->allowed( '/x' ) );
		$this->assertTrue( ( new Robots( '' ) )->allowed( '/x' ) );
	}

	public function test_sitemap_parser(): void {
		$set = SitemapParser::parse( '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://a.test/x</loc></url><url><loc> https://a.test/y </loc></url></urlset>' );
		$this->assertSame( 'urlset', $set['type'] );
		$this->assertSame( array( 'https://a.test/x', 'https://a.test/y' ), $set['urls'] );
		$idx = SitemapParser::parse( '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>https://a.test/post-sitemap.xml</loc></sitemap></sitemapindex>' );
		$this->assertSame( 'index', $idx['type'] );
	}

	public function test_sitemap_parser_refuses_xxe(): void {
		$xxe = '<?xml version="1.0"?><!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><urlset><url><loc>&x;</loc></url></urlset>';
		$this->assertSame( 'invalid', SitemapParser::parse( $xxe )['type'] );
		$this->assertSame( 'invalid', SitemapParser::parse( 'not xml' )['type'] );
	}

	public function test_links_stay_on_host(): void {
		if ( ! class_exists( 'WP_Http' ) ) {
			$this->markTestSkipped( 'Needs WordPress core (set WP_CORE_DIR).' );
		}
		$links = SitemapParser::links( '<a href="/a">A</a><a href="https://site.test/b#frag">B</a><a href="https://other.test/c">C</a><a href="mailto:x@y">M</a>', 'https://site.test/', 'site.test' );
		$this->assertContains( 'https://site.test/a', $links );
		$this->assertContains( 'https://site.test/b', $links );
		$this->assertNotContains( 'https://other.test/c', $links );
		$this->assertCount( 2, $links );
	}
}
