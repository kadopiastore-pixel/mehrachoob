<?php
/**
 * Robots meta for listings (AC-1.9, FR-1.6) and sitemap clean-up.
 *
 * - A product category with no published product (children included) is
 *   noindex,follow; it becomes indexable by itself once a product is
 *   published in it. The WordPress sitemap already leaves empty terms out.
 * - Filtered or reordered listing URLs are noindex,follow.
 * - The users sitemap is removed (it lists admin user names).
 *
 * Rank Math (P3) takes over robots when active; these rules then stand down.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Seo;

use WP_Term;

final class Robots {

	public static function register(): void {
		add_filter( 'wp_robots', array( self::class, 'robots' ), 20 );
		add_filter( 'wp_sitemaps_add_provider', array( self::class, 'sitemap_providers' ), 10, 2 );
	}

	/**
	 * The wp_robots directives.
	 *
	 * @param array<string, bool|string> $robots Directives.
	 * @return array<string, bool|string>
	 */
	public static function robots( array $robots ): array {
		if ( Head::seo_plugin_active() ) {
			return $robots;
		}
		// Search results, cart, checkout and account: no value in Google (noindex,follow).
		$utility = function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() );
		if ( RobotsRules::utility_noindex( is_search(), $utility ) ) {
			unset( $robots['index'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
			return $robots;
		}
		if ( ! function_exists( 'is_product_taxonomy' ) ) {
			return $robots;
		}
		if ( ! is_shop() && ! is_product_taxonomy() ) {
			return $robots;
		}
		$is_category = is_product_category();
		$count       = 1;
		if ( $is_category ) {
			$term  = get_queried_object();
			$count = $term instanceof WP_Term ? self::published_count( $term ) : 0;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of which query keys are present.
		$query = is_array( $_GET ) ? $_GET : array();
		if ( RobotsRules::listing_noindex( $is_category, $count, $query ) ) {
			unset( $robots['index'], $robots['max-image-preview'] );
			$robots['noindex'] = true;
			if ( empty( $robots['nofollow'] ) ) {
				$robots['follow'] = true;
			}
		}
		return $robots;
	}

	/**
	 * Published, catalog-visible products in a category or its children (0 or 1 is enough).
	 *
	 * @param WP_Term $term Category.
	 */
	public static function published_count( WP_Term $term ): int {
		$ids = wc_get_products(
			array(
				'status'     => 'publish',
				'visibility' => 'catalog',
				'category'   => array( $term->slug ),
				'limit'      => 1,
				'return'     => 'ids',
			)
		);
		return is_array( $ids ) ? count( $ids ) : 0;
	}

	/**
	 * Drop the users sitemap.
	 *
	 * @param mixed  $provider Provider instance.
	 * @param string $name     Provider name.
	 * @return mixed
	 */
	public static function sitemap_providers( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}
}
