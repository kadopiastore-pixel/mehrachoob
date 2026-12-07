<?php
/**
 * Pure rules for the branded customer invoice (owner 1405/09/12): amounts
 * in whole toman, the document title, and who may open an order's invoice.
 * No WordPress calls, unit-tested.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Orders;

use Woodshop\Core\Support\Digits;

final class InvoiceRules {

	/** Order statuses that mean the order is paid: the document is an invoice, not a proforma. */
	public const PAID = array( 'processing', 'completed', 'shipped' );

	/**
	 * A WooCommerce amount ("510000", "510000.00", 510000) as whole toman.
	 * Rounds half up on the decimal part, without float arithmetic.
	 *
	 * @param string|int|float $amount Amount as WooCommerce returns it.
	 */
	public static function toman( $amount ): int {
		$s = trim( Digits::latin( (string) $amount ) );
		if ( ! preg_match( '/^(-?)(\d*)(?:\.(\d*))?$/', $s, $m ) ) {
			return 0;
		}
		$int  = (int) ( '' === $m[2] ? '0' : $m[2] );
		$frac = $m[3] ?? '';
		if ( '' !== $frac && (int) $frac[0] >= 5 ) {
			++$int;
		}
		return '-' === $m[1] ? -$int : $int;
	}

	/**
	 * Whole toman with thousands separators, Latin digits (the caller turns
	 * digits Persian for display).
	 *
	 * @param int $toman Amount.
	 */
	public static function format( int $toman ): string {
		return number_format( $toman );
	}

	/**
	 * Document title for an order status.
	 *
	 * @param string $status Order status without the wc- prefix.
	 */
	public static function title( string $status ): string {
		return in_array( $status, self::PAID, true ) ? 'فاکتور فروش' : 'پیش‌فاکتور';
	}

	/**
	 * Whether the visitor may open the invoice: staff, the customer who owns
	 * the order, or anyone holding the order key from the thank-you link.
	 *
	 * @param bool   $is_staff   Visitor can manage orders.
	 * @param int    $visitor_id Logged-in user ID, 0 for guests.
	 * @param int    $owner_id   Order customer ID, 0 for guest orders.
	 * @param string $given_key  Key from the URL, '' when absent.
	 * @param string $order_key  The order's key.
	 */
	public static function can_view( bool $is_staff, int $visitor_id, int $owner_id, string $given_key, string $order_key ): bool {
		if ( $is_staff ) {
			return true;
		}
		if ( $visitor_id > 0 && $owner_id > 0 && $visitor_id === $owner_id ) {
			return true;
		}
		return '' !== $order_key && '' !== $given_key && hash_equals( $order_key, $given_key );
	}
}
