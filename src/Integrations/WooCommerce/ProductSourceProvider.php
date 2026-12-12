<?php
/**
 * WooCommerce products as public knowledge.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Integrations\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Adds publicly shown product facts (price, short description, SKU, categories)
 * to the indexed text. Never reads stock levels, orders or customers.
 */
final class ProductSourceProvider {

	/**
	 * Whether WooCommerce is active.
	 */
	public static function active(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * Hook into fallback HTML generation.
	 */
	public static function register(): void {
		add_filter( 'boltchat_post_extra_html', array( self::class, 'extra_html' ), 10, 2 );
	}

	/**
	 * Public product facts as HTML.
	 *
	 * @param string   $html Existing.
	 * @param \WP_Post $post Post.
	 */
	public static function extra_html( string $html, \WP_Post $post ): string {
		if ( 'product' !== $post->post_type || ! self::active() ) {
			return $html;
		}
		$product = wc_get_product( $post->ID );
		if ( ! $product || ! $product->is_visible() ) {
			return $html;
		}
		$rows = array();
		$rows[] = '<tr><th>Product</th><td>' . esc_html( $product->get_name() ) . '</td></tr>';
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
		$money    = static function ( $amount ) use ( $currency ): string {
			return html_entity_decode( wp_strip_all_tags( (string) wc_price( (float) $amount ) ) ) . ( '' !== $currency ? ' (' . $currency . ')' : '' );
		};
		$price = html_entity_decode( wp_strip_all_tags( (string) $product->get_price_html() ) );
		if ( '' !== trim( $price ) ) {
			$rows[] = '<tr><th>Price</th><td>' . esc_html( $price ) . ( '' !== $currency ? ' (' . esc_html( $currency ) . ')' : '' ) . '</td></tr>';
		} elseif ( '' !== (string) $product->get_price() ) {
			$rows[] = '<tr><th>Price</th><td>' . esc_html( (float) $product->get_price() > 0 ? $money( $product->get_price() ) : 'Free' ) . '</td></tr>';
		}
		if ( $product->is_on_sale() && '' !== (string) $product->get_regular_price() && '' !== (string) $product->get_sale_price() ) {
			$rows[] = '<tr><th>Regular price</th><td>' . esc_html( $money( $product->get_regular_price() ) ) . '</td></tr>';
			$rows[] = '<tr><th>Sale price</th><td>' . esc_html( $money( $product->get_sale_price() ) ) . '</td></tr>';
		}
		$rows[] = '<tr><th>Availability</th><td>' . esc_html( $product->is_in_stock() ? 'In stock' : 'Out of stock' ) . '</td></tr>';
		$rows[] = '<tr><th>Product page</th><td>' . esc_html( (string) get_permalink( $post ) ) . '</td></tr>';
		if ( $product->get_sku() ) {
			$rows[] = '<tr><th>SKU</th><td>' . esc_html( $product->get_sku() ) . '</td></tr>';
		}
		$cats = wp_strip_all_tags( (string) wc_get_product_category_list( $post->ID, ', ' ) );
		if ( '' !== $cats ) {
			$rows[] = '<tr><th>Categories</th><td>' . esc_html( $cats ) . '</td></tr>';
		}
		$short = (string) $product->get_short_description();
		return $html . '<table>' . implode( '', $rows ) . '</table>' . ( '' !== $short ? '<div>' . wp_kses_post( $short ) . '</div>' : '' );
	}
}
