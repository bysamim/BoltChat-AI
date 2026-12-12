<?php
/**
 * 0.1.2: index WooCommerce products by default.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Database\Migrations;

use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * 0.1.0 and 0.1.1 left "product" out of the default post types, so shops had no prices in the knowledge base.
 */
final class M003_Products implements MigrationInterface { // phpcs:ignore PEAR.NamingConventions.ValidClassName.Invalid

	/**
	 * {@inheritDoc}
	 */
	public function version(): int {
		return 3;
	}

	/**
	 * {@inheritDoc}
	 */
	public function up(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$knowledge = Options::get( 'boltchat_knowledge_settings' );
		$types     = (array) ( $knowledge['post_types'] ?? array() );
		if ( ! in_array( 'product', $types, true ) ) {
			$types[]                 = 'product';
			$knowledge['post_types'] = array_values( $types );
			Options::update( 'boltchat_knowledge_settings', $knowledge );
		}
		$state                 = Options::get( 'boltchat_state' );
		$state['recrawl_needed'] = true;
		Options::update( 'boltchat_state', $state );
	}
}
