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

		// An empty short description is filled from wood and size on save
		// (panel and REST, incl. imports); a written one is never touched.
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'fill_short_description' ) );
		add_filter( 'woocommerce_rest_pre_insert_product_object', array( self::class, 'fill_short_description_rest' ) );
	}

	/**
	 * Fill an empty short description with ListingRules::short_line().
	 *
	 * @param \WC_Product $product Product being saved.
	 */
	public static function fill_short_description( $product ): void {
		if ( ! $product instanceof \WC_Product || '' !== trim( wp_strip_all_tags( (string) $product->get_short_description() ) ) ) {
			return;
		}
		$attrs = array();
		foreach ( $product->get_attributes() as $attr ) {
			if ( ! $attr instanceof \WC_Product_Attribute ) {
				continue;
			}
			$label = wc_attribute_label( $attr->get_name(), $product );
			$vals  = $attr->is_taxonomy() ? wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'names' ) ) : $attr->get_options();
			if ( ! isset( $attrs[ $label ] ) ) {
				$attrs[ $label ] = (string) ( $vals[0] ?? '' );
			}
		}
		$line = ListingRules::short_line( $attrs );
		if ( '' !== $line ) {
			$product->set_short_description( $line );
		}
	}

	/**
	 * REST variant (filter): same as fill_short_description().
	 *
	 * @param \WC_Product $product Product about to be saved.
	 * @return \WC_Product
	 */
	public static function fill_short_description_rest( $product ) {
		self::fill_short_description( $product );
		return $product;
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
