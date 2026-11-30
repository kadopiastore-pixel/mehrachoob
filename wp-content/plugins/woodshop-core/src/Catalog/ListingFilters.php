<?php
/**
 * Height-range and in-stock filters on product listings (FR-1.6), next to
 * WooCommerce's own price and attribute filters. The PLP filter bar in the
 * child theme only builds the links; the query lives here.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Catalog;

use WP_Query;

final class ListingFilters {

	public static function register(): void {
		add_action( 'woocommerce_product_query', array( self::class, 'apply' ) );
	}

	/**
	 * Add our clauses to the main product query.
	 *
	 * @param WP_Query $query Main shop query.
	 */
	public static function apply( $query ): void {
		if ( ! $query instanceof WP_Query ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only listing filters.
		$request = is_array( $_GET ) ? wp_unslash( $_GET ) : array();

		$meta = (array) $query->get( 'meta_query' );

		$height = ListingRules::height_meta_query( ListingRules::height_range( $request ) );
		if ( null !== $height ) {
			$meta[] = $height;
		}
		if ( ListingRules::only_in_stock( $request ) ) {
			$meta[] = array(
				'key'   => '_stock_status',
				'value' => 'instock',
			);
		}
		if ( count( $meta ) !== count( (array) $query->get( 'meta_query' ) ) ) {
			$query->set( 'meta_query', $meta );
		}
	}
}
