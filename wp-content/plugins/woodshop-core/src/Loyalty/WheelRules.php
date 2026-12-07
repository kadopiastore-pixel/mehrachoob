<?php
/**
 * Lucky wheel rules (owner 1405/09/16): one spin for every order paid
 * through an installment gateway. The prizes and their chances are the
 * owner's, written in the settings, one per line:
 *
 *   عنوان | نوع | مقدار | وزن
 *
 * Types: wallet (toman credit), percent (one-time discount code, %),
 * freeship (one-time free-shipping code), gift (a physical gift sent with
 * the next order; value unused), none (پوچ). Weight = relative chance.
 * Pure and unit-tested; the random number comes from the caller.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Loyalty;

use Woodshop\Core\Support\Digits;

final class WheelRules {

	public const TYPES = array( 'wallet', 'percent', 'freeship', 'gift', 'none' );

	/**
	 * Parse the settings text. Bad lines are skipped and reported.
	 *
	 * @param string $text Settings text.
	 * @return array{prizes: list<array{label:string, type:string, value:int, weight:int}>, errors: list<int>}
	 */
	public static function parse( string $text ): array {
		$prizes = array();
		$errors = array();
		$lines  = preg_split( '/\R/u', $text );
		foreach ( false === $lines ? array() : $lines as $n => $line ) {
			$line = trim( $line );
			if ( '' === $line || str_starts_with( $line, '#' ) ) {
				continue;
			}
			$parts = array_map( 'trim', explode( '|', Digits::latin( $line ) ) );
			$label = trim( explode( '|', $line )[0] );
			$type  = strtolower( $parts[1] ?? '' );
			$value = ctype_digit( $parts[2] ?? '' ) ? (int) $parts[2] : -1;
			$wt    = ctype_digit( $parts[3] ?? '' ) ? (int) $parts[3] : 0;
			$ok    = '' !== $label && in_array( $type, self::TYPES, true ) && $wt > 0 && $value >= 0
				&& ( 'wallet' !== $type || $value > 0 )
				&& ( 'percent' !== $type || ( $value >= 1 && $value <= 100 ) );
			if ( ! $ok ) {
				$errors[] = $n + 1;
				continue;
			}
			$prizes[] = array(
				'label'  => $label,
				'type'   => $type,
				'value'  => $value,
				'weight' => $wt,
			);
		}
		return array(
			'prizes' => $prizes,
			'errors' => $errors,
		);
	}

	/**
	 * Sum of all weights.
	 *
	 * @param array $prizes Parsed prizes.
	 */
	public static function total_weight( array $prizes ): int {
		return (int) array_sum( array_column( $prizes, 'weight' ) );
	}

	/**
	 * Prize index for a random number 0 ≤ $roll < total weight.
	 *
	 * @param array $prizes Parsed prizes.
	 * @param int   $roll   Random number.
	 */
	public static function pick( array $prizes, int $roll ): int {
		$acc = 0;
		foreach ( array_values( $prizes ) as $i => $p ) {
			$acc += (int) $p['weight'];
			if ( $roll < $acc ) {
				return $i;
			}
		}
		return max( 0, count( $prizes ) - 1 );
	}
}
