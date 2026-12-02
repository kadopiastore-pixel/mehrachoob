<?php
/**
 * Pure checkout rules (FR-1.7): Iranian mobile and postcode normalisation.
 * No WordPress calls, unit-tested.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Checkout;

use Woodshop\Core\Support\Digits;

final class CheckoutRules {

	/**
	 * Discount codes that only work on a customer's first order (owner
	 * 1405/09/09: FIRSTWOOD15; 1405/09/11: FIRSTWOOD10, 10%, not on sale items). Lower case, as WooCommerce stores codes.
	 */
	public const FIRST_ORDER_COUPONS = array( 'firstwood10', 'firstwood15' );

	/**
	 * May this coupon be used, given how many orders the customer already has?
	 * Codes outside FIRST_ORDER_COUPONS are not this rule's business (true).
	 *
	 * @param string $code            Coupon code, any case.
	 * @param int    $previous_orders Paid or in-progress orders already placed.
	 */
	public static function coupon_allowed( string $code, int $previous_orders ): bool {
		if ( ! in_array( strtolower( trim( $code ) ), self::FIRST_ORDER_COUPONS, true ) ) {
			return true;
		}
		return $previous_orders < 1;
	}

	/**
	 * Any common way of typing an Iranian mobile number → "09xxxxxxxxx",
	 * or null when it is not a mobile number.
	 * Accepts Persian/Arabic digits, spaces, dashes, brackets and the
	 * +98 / 0098 / 98 prefixes.
	 *
	 * @param string $value Raw input.
	 */
	public static function normalize_mobile( string $value ): ?string {
		$digits = preg_replace( '/[\s\-\(\)\.]+/u', '', Digits::latin( trim( $value ) ) ) ?? '';
		if ( str_starts_with( $digits, '+' ) ) {
			$digits = substr( $digits, 1 );
		}
		if ( 1 !== preg_match( '/^\d+$/', $digits ) ) {
			return null;
		}
		if ( str_starts_with( $digits, '0098' ) ) {
			$digits = substr( $digits, 4 );
		} elseif ( str_starts_with( $digits, '98' ) && 12 === strlen( $digits ) ) {
			$digits = substr( $digits, 2 );
		} elseif ( str_starts_with( $digits, '0' ) ) {
			$digits = substr( $digits, 1 );
		}
		return 1 === preg_match( '/^9\d{9}$/', $digits ) ? '0' . $digits : null;
	}

	/**
	 * Iranian postcode: 10 digits, Latin, without dashes; null when invalid.
	 *
	 * @param string $value Raw input.
	 */
	public static function normalize_postcode( string $value ): ?string {
		$digits = preg_replace( '/[\s\-]+/u', '', Digits::latin( trim( $value ) ) ) ?? '';
		return 1 === preg_match( '/^\d{10}$/', $digits ) ? $digits : null;
	}

	/**
	 * Mask a mobile number for logs and admin lists: 0912***4567.
	 *
	 * @param string $mobile Normalised mobile.
	 */
	public static function mask_mobile( string $mobile ): string {
		if ( strlen( $mobile ) < 8 ) {
			return '***';
		}
		return substr( $mobile, 0, 4 ) . '***' . substr( $mobile, -4 );
	}
}
