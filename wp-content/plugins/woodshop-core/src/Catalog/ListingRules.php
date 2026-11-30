<?php
/**
 * Pure rules for listing filters that WooCommerce does not have (FR-1.6):
 * a height range in cm and «only in stock». Unit-tested.
 *
 * Query keys: ws_hmin, ws_hmax (cm, Latin or Persian digits), ws_stock=1.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Catalog;

use Woodshop\Core\Support\Digits;

final class ListingRules {

	public const KEY_HMIN  = 'ws_hmin';
	public const KEY_HMAX  = 'ws_hmax';
	public const KEY_STOCK = 'ws_stock';

	/** Largest height accepted, in cm. */
	public const MAX_CM = 1000;

	/**
	 * Height range from the request: [min, max] in whole cm, null for an
	 * open end; null when neither end is set. Swapped when min > max.
	 *
	 * @param array<string, mixed> $query Request query vars.
	 * @return array{0: ?int, 1: ?int}|null
	 */
	public static function height_range( array $query ): ?array {
		$min = self::cm( $query[ self::KEY_HMIN ] ?? null );
		$max = self::cm( $query[ self::KEY_HMAX ] ?? null );
		if ( null === $min && null === $max ) {
			return null;
		}
		if ( null !== $min && null !== $max && $min > $max ) {
			return array( $max, $min );
		}
		return array( $min, $max );
	}

	/**
	 * Meta query clause for the height range, or null.
	 *
	 * @param array{0: ?int, 1: ?int}|null $range Range.
	 * @return array<string, mixed>|null
	 */
	public static function height_meta_query( ?array $range ): ?array {
		if ( null === $range ) {
			return null;
		}
		[ $min, $max ] = $range;
		if ( null !== $min && null !== $max ) {
			return array(
				'key'     => '_height',
				'value'   => array( $min, $max ),
				'compare' => 'BETWEEN',
				'type'    => 'DECIMAL(10,2)',
			);
		}
		return array(
			'key'     => '_height',
			'value'   => null !== $min ? $min : $max,
			'compare' => null !== $min ? '>=' : '<=',
			'type'    => 'DECIMAL(10,2)',
		);
	}

	/**
	 * Only in-stock products?
	 *
	 * @param array<string, mixed> $query Request query vars.
	 */
	public static function only_in_stock( array $query ): bool {
		return isset( $query[ self::KEY_STOCK ] ) && '1' === (string) $query[ self::KEY_STOCK ];
	}

	/**
	 * A whole number of cm in 1..MAX_CM, or null.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function cm( $value ): ?int {
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$digits = Digits::latin( trim( (string) $value ) );
		if ( 1 !== preg_match( '/^\d{1,4}$/', $digits ) ) {
			return null;
		}
		$cm = (int) $digits;
		return $cm >= 1 && $cm <= self::MAX_CM ? $cm : null;
	}
}
