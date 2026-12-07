<?php
/**
 * Store-credit wallet rules (owner 1405/09/16). Pure and unit-tested; money
 * is integer toman (docs/DEV-RULES.md).
 *
 *  - Cash payments (card-to-card, bank gateway) earn 3 % cashback right after
 *    the payment is confirmed, on what was paid for the products (after
 *    coupons, without shipping, fees or the part paid from the wallet).
 *  - Every credit (cashback, wheel prize, refund) is a lot that expires
 *    90 days after it is given.
 *  - Spending takes the lots that expire first; a wallet can pay up to the
 *    whole order.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Loyalty;

final class WalletRules {

	public const CASHBACK_PERCENT = 3;
	public const EXPIRY_DAYS      = 90;

	/**
	 * Cashback for a paid order.
	 *
	 * @param int $items_total Products total after coupons (toman).
	 * @param int $wallet_used Part of the order paid from the wallet.
	 */
	public static function cashback( int $items_total, int $wallet_used ): int {
		$base = max( 0, $items_total - max( 0, $wallet_used ) );
		return intdiv( $base * self::CASHBACK_PERCENT, 100 );
	}

	/**
	 * Expiry time of a credit given at $now.
	 *
	 * @param int $now Unix time.
	 */
	public static function expires_at( int $now ): int {
		return $now + self::EXPIRY_DAYS * 86400;
	}

	/**
	 * Balance: the remaining amount of every lot that has not expired.
	 *
	 * @param array<int, array{id:int, remaining:int, expires:int}> $lots Credit lots.
	 * @param int                                                   $now  Unix time.
	 */
	public static function balance( array $lots, int $now ): int {
		$sum = 0;
		foreach ( $lots as $lot ) {
			if ( (int) $lot['expires'] > $now ) {
				$sum += max( 0, (int) $lot['remaining'] );
			}
		}
		return $sum;
	}

	/**
	 * How much to take from each lot to spend $amount, soonest expiry first.
	 * Expired lots are never used.
	 *
	 * @param array<int, array{id:int, remaining:int, expires:int}> $lots   Credit lots.
	 * @param int                                                   $amount Amount to spend.
	 * @param int                                                   $now    Unix time.
	 * @return array{take: array<int, int>, short: int} Lot id => amount, and what could not be covered.
	 */
	public static function allocate( array $lots, int $amount, int $now ): array {
		$live = array_values(
			array_filter( $lots, static fn( $l ) => (int) $l['expires'] > $now && (int) $l['remaining'] > 0 )
		);
		usort( $live, static fn( $a, $b ) => array( (int) $a['expires'], (int) $a['id'] ) <=> array( (int) $b['expires'], (int) $b['id'] ) );
		$left = max( 0, $amount );
		$take = array();
		foreach ( $live as $lot ) {
			if ( 0 === $left ) {
				break;
			}
			$t                        = min( $left, (int) $lot['remaining'] );
			$take[ (int) $lot['id'] ] = $t;
			$left                    -= $t;
		}
		return array(
			'take'  => $take,
			'short' => $left,
		);
	}

	/**
	 * Wallet amount to use on an order: all of it, up to the order total.
	 *
	 * @param int $balance     Wallet balance.
	 * @param int $order_total Total before the wallet.
	 */
	public static function use_amount( int $balance, int $order_total ): int {
		return max( 0, min( $balance, $order_total ) );
	}

	/**
	 * The wallet part of an order is covered only when all of it was taken.
	 *
	 * @param int $wanted Wallet amount on the order (toman).
	 * @param int $taken  Amount actually taken from the lots.
	 */
	public static function fully_paid( int $wanted, int $taken ): bool {
		return $wanted <= 0 || $taken >= $wanted;
	}
}
