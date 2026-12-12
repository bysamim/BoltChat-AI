<?php
/**
 * WordPress posts, pages and public custom post types as knowledge.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Integrations\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Decides which posts may be indexed and builds a fallback text version.
 */
class PostSourceProvider {

	/**
	 * Post types that may be offered for indexing.
	 *
	 * @return array<string, string> name => label.
	 */
	public static function available_post_types(): array {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			$types[ $type->name ] = (string) $type->labels->name;
		}
		return $types;
	}

	/**
	 * Whether a post may be indexed: published, public type, no password,
	 * not noindex in SEO plugins, not members-only (YITH Membership), not a private
	 * WooCommerce page. Filterable with boltchat_is_post_indexable.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function is_indexable( \WP_Post $post ): bool {
		$ok = 'publish' === $post->post_status
			&& '' === $post->post_password
			&& is_post_type_viewable( $post->post_type )
			&& 'attachment' !== $post->post_type
			&& ! self::is_restricted( $post )
			&& ! self::is_noindex( $post )
			&& ! in_array( (int) $post->ID, self::private_page_ids(), true );

		/**
		 * Filter whether a post may be added to the knowledge base.
		 *
		 * @param bool     $ok   Decision.
		 * @param \WP_Post $post Post.
		 */
		return (bool) apply_filters( 'boltchat_is_post_indexable', $ok, $post );
	}

	/**
	 * Members-only content (YITH Membership and common membership plugins).
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function is_restricted( \WP_Post $post ): bool {
		$meta_keys = array(
			'_yith_wcmbs_restrict_access_plan', // YITH Membership: plans required.
			'_yith_wcmbs_restrict_access',
			'_members_access_role',             // Members plugin.
			'_mepr_rules',                      // MemberPress.
			'_pmpro_memberships',               // Paid Memberships Pro (legacy meta).
		);
		foreach ( $meta_keys as $key ) {
			$value = get_post_meta( $post->ID, $key, true );
			if ( ! empty( $value ) && 'no' !== $value && array( '' ) !== $value ) {
				return true;
			}
		}
		if ( function_exists( 'pmpro_has_membership_access' ) ) {
			$access = pmpro_has_membership_access( $post->ID, 0, true );
			if ( is_array( $access ) && ! empty( $access[1] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Noindex flags from Yoast SEO and Rank Math.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function is_noindex( \WP_Post $post ): bool {
		if ( '1' === (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}
		$rank = get_post_meta( $post->ID, 'rank_math_robots', true );
		return is_array( $rank ) && in_array( 'noindex', $rank, true );
	}

	/**
	 * Cart, checkout and account pages are never indexed.
	 *
	 * @return int[]
	 */
	public static function private_page_ids(): array {
		$ids = array();
		foreach ( array( 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ) as $option ) {
			$id = (int) get_option( $option, 0 );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Eligible post ids for the given types, in batches.
	 *
	 * @param string[] $post_types Types.
	 * @param int      $offset     Offset.
	 * @param int      $limit      Limit.
	 * @return int[]
	 */
	public static function query_ids( array $post_types, int $offset, int $limit ): array {
		$post_types = array_values( array_intersect( $post_types, array_keys( self::available_post_types() ) ) );
		if ( ! $post_types ) {
			return array();
		}
		$query = new \WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				'has_password'           => false,
				'fields'                 => 'ids',
				'posts_per_page'         => $limit,
				'offset'                 => $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'suppress_filters'       => true,
			)
		);
		return array_map( 'intval', $query->posts );
	}

	/**
	 * Count eligible posts (approximate: before per-post checks).
	 *
	 * @param string[] $post_types Types.
	 */
	public static function count( array $post_types ): int {
		$total = 0;
		foreach ( $post_types as $type ) {
			$counts = wp_count_posts( $type );
			$total += isset( $counts->publish ) ? (int) $counts->publish : 0;
		}
		return $total;
	}

	/**
	 * Fallback HTML when the page cannot be fetched over HTTP.
	 *
	 * @param \WP_Post $post Post.
	 */
	/**
	 * Plain-text title: get_the_title() returns HTML entities such as &#8211; for dashes.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function title( \WP_Post $post ): string {
		return html_entity_decode( wp_strip_all_tags( (string) get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	public static function fallback_html( \WP_Post $post ): string {
		$content = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$extra   = (string) apply_filters( 'boltchat_post_extra_html', '', $post );
		return '<html><head><title>' . esc_html( self::title( $post ) ) . '</title></head><body><main><h1>' . esc_html( self::title( $post ) ) . '</h1>' . $extra . $content . '</main></body></html>';
	}
}
