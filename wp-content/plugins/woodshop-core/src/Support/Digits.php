<?php
/**
 * Digit conversion (docs/DEV-RULES.md: Persian digits in UI, Latin digits in data).
 * Pure functions, unit-tested.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Support;

final class Digits {

	private const PERSIAN = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
	private const ARABIC  = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
	private const LATIN   = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );

	/**
	 * Persian and Arabic-Indic digits to Latin.
	 *
	 * @param string $value Text.
	 */
	public static function latin( string $value ): string {
		return str_replace( self::ARABIC, self::LATIN, str_replace( self::PERSIAN, self::LATIN, $value ) );
	}

	/**
	 * Latin digits to Persian, for display. Digits inside HTML tags and
	 * entities (attributes, &#8204;) are left alone so markup stays valid.
	 *
	 * @param string $value Text or HTML.
	 */
	public static function persian( string $value ): string {
		if ( ! str_contains( $value, '<' ) && ! str_contains( $value, '&' ) ) {
			return str_replace( self::LATIN, self::PERSIAN, $value );
		}
		$parts = preg_split( '/(<[^>]*>|&#?[a-zA-Z0-9]+;)/', $value, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return $value;
		}
		foreach ( $parts as $i => $part ) {
			if ( '' !== $part && '<' !== $part[0] && '&' !== $part[0] ) {
				$parts[ $i ] = str_replace( self::LATIN, self::PERSIAN, $part );
			}
		}
		return implode( '', $parts );
	}
}
