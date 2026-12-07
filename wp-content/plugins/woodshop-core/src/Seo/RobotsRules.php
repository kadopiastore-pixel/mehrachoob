<?php
/**
 * Pure robots rules (AC-1.9, FR-1.6): empty categories and filtered or
 * sorted listing URLs are noindex,follow. Unit-tested.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Seo;

final class RobotsRules {

	/** Query keys that only filter or reorder a product listing. */
	private const FILTER_KEYS = array( 'min_price', 'max_price', 'rating_filter', 'orderby', 'stock_status', 'product_tag', 'shop_view', 'per_row', 'products-per-page', 'ws_hmin', 'ws_hmax', 'ws_stock' );

	/** Key prefixes WooCommerce layered navigation uses. */
	private const FILTER_PREFIXES = array( 'filter_', 'query_type_' );

	/**
	 * Is this a filtered or reordered listing (FR-1.6: noindex,follow)?
	 *
	 * @param array<string, mixed> $query Request query vars ($_GET).
	 */
	public static function is_filtered( array $query ): bool {
		foreach ( array_keys( $query ) as $key ) {
			$key = (string) $key;
			if ( in_array( $key, self::FILTER_KEYS, true ) ) {
				return true;
			}
			foreach ( self::FILTER_PREFIXES as $prefix ) {
				if ( str_starts_with( $key, $prefix ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Pages with no search value: internal search results, cart, checkout and
	 * the customer account. They are noindex (they stay followable).
	 *
	 * @param bool $search   Search results page.
	 * @param bool $utility  Cart, checkout or account page.
	 */
	public static function utility_noindex( bool $search, bool $utility ): bool {
		return $search || $utility;
	}

	/**
	 * Should a product listing be noindex?
	 *
	 * @param bool                 $is_category       Product category archive.
	 * @param int                  $published_products Published products in it, children included.
	 * @param array<string, mixed> $query             Request query vars.
	 */
	public static function listing_noindex( bool $is_category, int $published_products, array $query ): bool {
		if ( $is_category && $published_products < 1 ) {
			return true;
		}
		return self::is_filtered( $query );
	}
}
