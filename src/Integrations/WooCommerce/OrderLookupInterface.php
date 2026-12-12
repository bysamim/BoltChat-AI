<?php
/**
 * Contract for a future order-status integration. Not implemented in v1.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Integrations\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * An implementation MUST verify, server-side, that the order belongs to the
 * logged-in customer before returning anything, and MUST return only the fields below.
 */
interface OrderLookupInterface {

	/**
	 * Look up an order for the current user.
	 *
	 * @param int $user_id  Logged-in WordPress user id (never trust a value from the visitor).
	 * @param int $order_id Order number the visitor typed.
	 * @return array{status: string, date_created: string, tracking_url?: string}|null Null when not found or not owned.
	 */
	public function lookup( int $user_id, int $order_id ): ?array;
}
