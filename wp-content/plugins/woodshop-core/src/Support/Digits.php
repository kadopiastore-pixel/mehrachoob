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

	/** Elements whose content keeps Latin digits (code, data, inputs). */
	private const RAW = 'script|style|textarea|pre|code|svg|kbd|samp|noscript|template';

	/**
	 * Persian digits in the visible text of a whole HTML page. Leaves tags,
	 * attributes, entities and RAW elements alone, plus anything inside an
	 * element with class `ws-latin`.
	 *
	 * @param string $html Page HTML.
	 */
	public static function persian_html( string $html ): string {
		$re  = '#(<(' . self::RAW . ')\b[^>]*>.*?</\2\s*>)|(<([a-z0-9]+)\b[^>]*\bclass="[^"]*\bws-latin\b[^"]*"[^>]*>.*?</\4\s*>)|(<[^>]*>|&\#?[a-zA-Z0-9]+;)|([^<&]+)|([<&])#is';
		$out = preg_replace_callback(
			$re,
			static fn( array $m ): string => isset( $m[6] ) && '' !== $m[6] ? self::persian_text( $m[6] ) : $m[0],
			$html
		);
		return null === $out ? $html : $out;
	}

	/**
	 * Persian digits in plain text, except inside codes that mix Latin
	 * letters and digits (coupon FIRSTWOOD10, SKU MIR-MHC-001, tracking
	 * codes), which stay Latin so they can be typed and copied as shown.
	 *
	 * @param string $text Text without tags.
	 */
	public static function persian_text( string $text ): string {
		$out = preg_replace_callback(
			'/[A-Za-z0-9_\-]*[0-9][A-Za-z0-9_\-]*/',
			static fn( array $m ): string => preg_match( '/[A-Za-z]/', $m[0] ) ? $m[0] : str_replace( self::LATIN, self::PERSIAN, $m[0] ),
			$text
		);
		$out = null === $out ? str_replace( self::LATIN, self::PERSIAN, $text ) : $out;
		return (string) preg_replace( '/(?<=[۰-۹]),(?=[۰-۹]{3})/u', '٬', $out );
	}
}
