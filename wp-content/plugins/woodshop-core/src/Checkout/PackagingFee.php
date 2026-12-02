<?php
/**
 * Separate packaging fee for mirrors (owner, 1405/09/10): 250,000 toman for
 * EACH floor (and other) mirror and 150,000 toman for each tabletop mirror
 * (owner, same day), added as one cart fee, so it is in the totals, the
 * order, the emails and the invoice. Mirrors travel by freight (باربری).
 *
 * Options: ws_packaging_fee (integer toman per unit, 0 = off) and
 * ws_packaging_fee_cats (product_cat slugs; sub-categories count too).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Checkout;

final class PackagingFee {

	public const OPTION_AMOUNT = 'ws_packaging_fee';
	public const OPTION_CATS   = 'ws_packaging_fee_cats';
	public const DEFAULT_FEE   = 250000;
	public const DEFAULT_CATS  = array( 'wooden-mirrors' );

	/** Category slug => smaller per-unit fee (owner 1405/09/10). */
	public const SMALL_FEES = array( 'tabletop-mirrors' => 150000 );

	public static function register(): void {
		add_action( 'woocommerce_cart_calculate_fees', array( self::class, 'add_fee' ) );
	}

	/**
	 * Per-unit fee from the stored option: a whole toman amount, else the default.
	 *
	 * @param mixed $value Stored option value.
	 */
	public static function per_unit( $value ): int {
		if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
			return max( 0, (int) $value );
		}
		return self::DEFAULT_FEE;
	}

	/**
	 * Total fee: per unit × number of units. Integers only (docs/DEV-RULES.md).
	 *
	 * @param int $per_unit Toman per unit.
	 * @param int $units    Units in the cart.
	 */
	public static function total( int $per_unit, int $units ): int {
		return max( 0, $per_unit ) * max( 0, $units );
	}

	/**
	 * Does a product with these category slugs (incl. ancestors) carry the fee?
	 *
	 * @param string[] $product_cats Slugs of the product's categories and their parents.
	 * @param string[] $fee_cats     Slugs that carry the fee.
	 */
	public static function applies( array $product_cats, array $fee_cats ): bool {
		return (bool) array_intersect( $product_cats, $fee_cats );
	}

	/**
	 * Per-unit fee for one product: the smallest matching SMALL_FEES entry,
	 * else the standard fee.
	 *
	 * @param string[] $product_cats Slugs incl. ancestors.
	 * @param int      $standard     Standard per-unit fee.
	 */
	public static function rate( array $product_cats, int $standard ): int {
		$small = array_intersect_key( self::SMALL_FEES, array_flip( $product_cats ) );
		return $small ? min( $small ) : $standard;
	}

	/**
	 * Fee line on the cart.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public static function add_fee( $cart ): void {
		if ( ! $cart instanceof \WC_Cart || ( is_admin() && ! wp_doing_ajax() ) ) {
			return;
		}
		$per_unit = self::per_unit( get_option( self::OPTION_AMOUNT, self::DEFAULT_FEE ) );
		$fee_cats = array_filter( array_map( 'strval', (array) get_option( self::OPTION_CATS, self::DEFAULT_CATS ) ) );
		if ( 0 === $per_unit || ! $fee_cats ) {
			return;
		}
		$amount = 0;
		foreach ( $cart->get_cart() as $item ) {
			$product_id = (int) ( $item['product_id'] ?? 0 );
			$cats       = $product_id ? self::category_slugs( $product_id ) : array();
			if ( $cats && self::applies( $cats, $fee_cats ) ) {
				$amount += self::total( self::rate( $cats, $per_unit ), (int) ( $item['quantity'] ?? 0 ) );
			}
		}
		if ( $amount > 0 ) {
			$cart->add_fee( __( 'هزینه‌ی بسته‌بندی جداگانه‌ی آینه', 'woodshop-core' ), $amount, false );
		}
	}

	/**
	 * Category slugs of a product, with every ancestor category.
	 *
	 * @param int $product_id Parent product id.
	 * @return string[]
	 */
	private static function category_slugs( int $product_id ): array {
		$slugs = array();
		foreach ( wc_get_product_term_ids( $product_id, 'product_cat' ) as $term_id ) {
			foreach ( array_merge( array( $term_id ), get_ancestors( $term_id, 'product_cat', 'taxonomy' ) ) as $id ) {
				$term = get_term( (int) $id, 'product_cat' );
				if ( $term instanceof \WP_Term ) {
					$slugs[] = $term->slug;
				}
			}
		}
		return array_values( array_unique( $slugs ) );
	}
}
