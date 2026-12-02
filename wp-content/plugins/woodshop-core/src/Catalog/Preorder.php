<?php
/**
 * Pre-order (owner, 1405/09/10): a product the supplier does not have now is
 * sold as a pre-order instead of «ناموجود». In WooCommerce that is the stock
 * status `onbackorder`; this class only changes the wording and carries the
 * preparation time (option ws_preorder_lead_weeks, default 3 weeks) to the
 * product page, the cart and the order.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Catalog;

use Woodshop\Core\Support\Digits;

final class Preorder {

	public const OPTION        = 'ws_preorder_lead_weeks';
	public const DEFAULT_WEEKS = 3;

	/** In-stock items ship in 3 to 5 working days (owner 1405/09/10). */
	public const SHIP_DAYS = array( 3, 5 );

	public static function register(): void {
		add_filter( 'woocommerce_get_availability_text', array( self::class, 'availability_text' ), 20, 2 );
		add_filter( 'woocommerce_product_single_add_to_cart_text', array( self::class, 'button_text' ), 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( self::class, 'button_text' ), 20, 2 );
		add_filter( 'woocommerce_get_item_data', array( self::class, 'cart_item_data' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( self::class, 'order_line_item' ), 20, 3 );
	}

	/**
	 * Weeks of preparation, 1..52; anything else falls back to the default.
	 *
	 * @param mixed $value Stored option value.
	 */
	public static function weeks( $value ): int {
		$n = is_numeric( $value ) ? (int) $value : 0;
		return ( $n >= 1 && $n <= 52 ) ? $n : self::DEFAULT_WEEKS;
	}

	/**
	 * «۳ هفته‌ی کاری» — Persian digits for the UI.
	 *
	 * @param int $weeks Weeks.
	 */
	public static function weeks_label( int $weeks ): string {
		return Digits::persian( (string) $weeks ) . ' هفته‌ی کاری';
	}

	/**
	 * Is this product (or variation) sold as a pre-order?
	 *
	 * @param mixed $product Product.
	 */
	public static function is_preorder( $product ): bool {
		return $product instanceof \WC_Product && 'onbackorder' === $product->get_stock_status();
	}

	/**
	 * «ارسال ۳ تا ۵ روز کاری» for in-stock items.
	 */
	public static function ship_label(): string {
		/* translators: 1: min days, 2: max days */
		return sprintf( __( 'ارسال %1$s تا %2$s روز کاری', 'woodshop-core' ), Digits::persian( (string) self::SHIP_DAYS[0] ), Digits::persian( (string) self::SHIP_DAYS[1] ) );
	}

	/**
	 * Is this product (or variation) in stock (ships from the supplier now)?
	 *
	 * @param mixed $product Product.
	 */
	public static function is_ready( $product ): bool {
		return $product instanceof \WC_Product && 'instock' === $product->get_stock_status();
	}

	private static function lead(): string {
		return self::weeks_label( self::weeks( get_option( self::OPTION, self::DEFAULT_WEEKS ) ) );
	}

	/**
	 * Product page availability line.
	 *
	 * @param string      $text    WooCommerce text.
	 * @param \WC_Product $product Product.
	 */
	public static function availability_text( $text, $product ) {
		if ( self::is_ready( $product ) ) {
			/* translators: %s: «ارسال ۳ تا ۵ روز کاری» */
			return sprintf( __( 'موجود · %s', 'woodshop-core' ), self::ship_label() );
		}
		if ( ! self::is_preorder( $product ) ) {
			return $text;
		}
		/* translators: %s: preparation time, e.g. «۳ هفته‌ی کاری» */
		return sprintf( __( 'پیش‌سفارش · زمان آماده‌سازی %s', 'woodshop-core' ), self::lead() );
	}

	/**
	 * «پیش‌سفارش» on the add-to-cart buttons.
	 *
	 * @param string      $text    Button text.
	 * @param \WC_Product $product Product.
	 */
	public static function button_text( $text, $product = null ) {
		return self::is_preorder( $product ) && $product->is_purchasable() ? __( 'پیش‌سفارش', 'woodshop-core' ) : $text;
	}

	/**
	 * Preparation time under the item in the cart and checkout.
	 *
	 * @param array $data Item data rows.
	 * @param array $item Cart item.
	 */
	public static function cart_item_data( $data, $item ) {
		if ( is_array( $item ) && self::is_ready( $item['data'] ?? null ) ) {
			$data   = (array) $data;
			$data[] = array(
				'key'   => __( 'زمان ارسال', 'woodshop-core' ),
				'value' => self::ship_label(),
			);
		}
		if ( is_array( $item ) && self::is_preorder( $item['data'] ?? null ) ) {
			$data   = (array) $data;
			$data[] = array(
				'key'   => __( 'پیش‌سفارش', 'woodshop-core' ),
				'value' => sprintf(
					/* translators: %s: preparation time */
					__( 'آماده‌سازی %s', 'woodshop-core' ),
					self::lead()
				),
			);
		}
		return $data;
	}

	/**
	 * Same note on the order item, so the order email and admin show it.
	 *
	 * @param \WC_Order_Item_Product $line   Order line.
	 * @param string                 $key    Cart item key.
	 * @param array                  $values Cart item.
	 */
	public static function order_line_item( $line, $key, $values ): void {
		if ( $line instanceof \WC_Order_Item_Product && is_array( $values ) && self::is_ready( $values['data'] ?? null ) ) {
			$line->add_meta_data( __( 'زمان ارسال', 'woodshop-core' ), self::ship_label(), true );
		}
		if ( $line instanceof \WC_Order_Item_Product && is_array( $values ) && self::is_preorder( $values['data'] ?? null ) ) {
			$line->add_meta_data( __( 'پیش‌سفارش', 'woodshop-core' ), sprintf( /* translators: %s: preparation time */ __( 'آماده‌سازی %s', 'woodshop-core' ), self::lead() ), true );
		}
	}
}
