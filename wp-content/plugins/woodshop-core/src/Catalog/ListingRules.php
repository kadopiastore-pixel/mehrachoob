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
	 * The short line for a product card and its short description (owner
	 * 1405/09/09, after Tikamoon): wood · size, from the product attributes,
	 * e.g. «چوب روس · ارتفاع ۱۸۰ سانتی‌متر». '' when neither is known.
	 *
	 * @param array<string, string> $attrs Attribute label => first value, as typed.
	 */
	public static function short_line( array $attrs ): string {
		$wood = '';
		$size = '';
		foreach ( $attrs as $label => $value ) {
			$label = trim( (string) $label );
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			if ( '' === $wood && 'جنس چوب' === $label ) {
				$wood = str_starts_with( $value, 'چوب' ) ? $value : 'چوب ' . $value;
			} elseif ( '' === $wood && 'جنس' === $label ) {
				$wood = self::material( $value );
			} elseif ( '' === $size && 'ارتفاع' === $label ) {
				$size = 'ارتفاع ' . ( str_contains( $value, 'سانتی' ) ? $value : $value . ' سانتی‌متر' );
			} elseif ( '' === $size && str_starts_with( $label, 'ابعاد' ) ) {
				$size = self::size( $value );
			}
		}
		$line = implode( ' · ', array_filter( array( $wood, $size ) ) );
		return Digits::persian( (string) preg_replace( '/(\d)\.(\d)/', '$1٫$2', Digits::latin( $line ) ) );
	}

	/**
	 * «طول 39.5 / عرض 26.5 / ارتفاع 2.5» → «39.5 × 26.5 سانتی‌متر»; the
	 * diameter, else the height, when there is no length and width.
	 *
	 * @param string $raw Size as typed.
	 */
	private static function size( string $raw ): string {
		$raw = Digits::latin( $raw );
		// Whole centimetres are enough on a card (owner 1405/09/09): 39.5 → 40.
		$num = static function ( string $key ) use ( $raw ): string {
			return 1 === preg_match( '/' . $key . '\s*([\d.]+)/u', $raw, $m ) ? (string) (int) round( (float) $m[1] ) : '';
		};
		$l   = $num( 'طول' );
		$w   = $num( 'عرض' );
		$d   = $num( 'قطر' );
		$h   = $num( 'ارتفاع' );
		if ( '' !== $l && '' !== $w ) {
			return $l . ' × ' . $w . ' سانتی‌متر';
		}
		if ( '' !== $d ) {
			return 'قطر ' . $d . ' سانتی‌متر';
		}
		return '' !== $h ? 'ارتفاع ' . $h . ' سانتی‌متر' : '';
	}

	/**
	 * The material, with wood first (owner 1405/09/09): «چوب گردو» stays;
	 * anything else is told as a mix with wood, «بدنه آهنی» → «ترکیب چوب و آهن».
	 *
	 * @param string $value Material as typed.
	 */
	private static function material( string $value ): string {
		if ( str_contains( $value, 'چوب' ) ) {
			return $value;
		}
		// «بدنه» (frame), also as the common typo «بنده».
		$base = trim( (string) preg_replace( '/^(بدنه|بنده)\s+/u', '', $value ) );
		if ( str_ends_with( $base, 'ه‌ای' ) || str_ends_with( $base, 'ه ای' ) ) {
			$base = mb_substr( $base, 0, -3 );
		} elseif ( mb_strlen( $base ) > 3 && str_ends_with( $base, 'ی' ) ) {
			$base = mb_substr( $base, 0, -1 );
		}
		return '' === $base ? '' : 'ترکیب چوب و ' . trim( $base );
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
