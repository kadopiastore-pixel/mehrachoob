<?php
/**
 * Pure rules for the `shipped` order status (FR-1.7): carriers and tracking
 * code clean-up. No WordPress calls, unit-tested.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Orders;

use Woodshop\Core\Support\Digits;

final class TrackingRules {

	/** Order status slug (without the wc- prefix). */
	public const STATUS = 'shipped';

	/** Carrier key => Persian label (FR-1.8). */
	public const CARRIERS = array(
		'post'    => 'پست',
		'tipax'   => 'تیپاکس',
		'courier' => 'پیک',
		'other'   => 'سایر',
	);

	/** Carriers whose shipments always carry a tracking code. */
	public const NEEDS_CODE = array( 'post', 'tipax' );

	/**
	 * Tracking code typed by staff: Latin digits, upper case, only A–Z, 0–9
	 * and dashes, 4–40 characters. Returns '' when nothing usable is left.
	 *
	 * @param string $value Raw input.
	 */
	public static function clean_code( string $value ): string {
		$code = strtoupper( Digits::latin( trim( $value ) ) );
		$code = preg_replace( '/[^A-Z0-9\-]+/', '', $code ) ?? '';
		$code = trim( $code, '-' );
		if ( strlen( $code ) < 4 ) {
			return '';
		}
		return substr( $code, 0, 40 );
	}

	public static function carrier( string $value ): string {
		$key = strtolower( trim( $value ) );
		return isset( self::CARRIERS[ $key ] ) ? $key : 'post';
	}

	/**
	 * Can the order be marked shipped with these values? Returns null when
	 * fine, otherwise 'missing_code'.
	 *
	 * @param string $carrier Carrier key.
	 * @param string $code    Cleaned tracking code.
	 */
	public static function validate( string $carrier, string $code ): ?string {
		if ( in_array( $carrier, self::NEEDS_CODE, true ) && '' === $code ) {
			return 'missing_code';
		}
		return null;
	}

	/** Customer-facing steps of an order, in order. */
	public const STEPS = array( 'ثبت سفارش', 'تأیید پرداخت', 'آماده‌سازی', 'ارسال شد', 'تحویل' );

	/**
	 * Index of the reached step (0-based) for a WooCommerce status without
	 * the wc- prefix; -1 for cancelled, refunded or failed orders.
	 *
	 * @param string $status Order status.
	 */
	public static function step( string $status ): int {
		$map = array(
			'pending'    => 0,
			'on-hold'    => 0,
			'processing' => 2,
			self::STATUS => 3,
			'completed'  => 4,
		);
		return $map[ $status ] ?? -1;
	}

	/**
	 * Order number typed by a customer: Persian/Arabic digits to Latin, the
	 * leading # and spaces removed. '' when it is not a number.
	 *
	 * @param string $value Raw input.
	 */
	public static function clean_order_no( string $value ): string {
		$value = ltrim( trim( Digits::latin( $value ) ), '#' );
		return 1 === preg_match( '/^\d{1,10}$/', $value ) ? $value : '';
	}
}
