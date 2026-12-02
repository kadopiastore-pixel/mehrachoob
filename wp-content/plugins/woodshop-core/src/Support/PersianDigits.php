<?php
/**
 * Persian digits in the shop front (owner 1405/09/10, docs/DEV-RULES.md: Persian
 * digits in UI, Latin digits in data). One output filter on front-end HTML
 * pages and on the cart fragments refreshed by AJAX. Admin, REST, feeds,
 * emails and JSON are untouched.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Support;

final class PersianDigits {

	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'start' ), 9999 );
		add_filter( 'woocommerce_add_to_cart_fragments', array( self::class, 'fragments' ), 9999 );
		add_filter( 'woocommerce_update_order_review_fragments', array( self::class, 'fragments' ), 9999 );
		add_filter( 'woocommerce_available_variation', array( self::class, 'variation' ), 9999 );
	}

	public static function start(): void {
		if ( is_admin() || wp_doing_ajax() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_robots() || is_trackback() ) {
			return;
		}
		if ( isset( $_GET['sitemap'] ) || str_contains( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), 'sitemap' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- path check only.
			return;
		}
		ob_start( array( self::class, 'filter' ) );
	}

	/**
	 * Output buffer callback: only HTML documents.
	 *
	 * @param string $html Buffer.
	 */
	public static function filter( $html ): string {
		$html = (string) $html;
		if ( '' === $html || ! preg_match( '/<html|<body/i', substr( $html, 0, 2000 ) ) ) {
			return $html;
		}
		foreach ( headers_list() as $h ) {
			if ( 0 === stripos( $h, 'content-type:' ) && false === stripos( $h, 'html' ) ) {
				return $html;
			}
		}
		$head_end = stripos( $html, '</head>' );
		if ( false === $head_end ) {
			return Digits::persian_html( $html );
		}
		// <head> keeps Latin digits except <title>.
		$head = preg_replace_callback( '#<title>(.*?)</title>#is', static fn( $m ) => '<title>' . Digits::persian( $m[1] ) . '</title>', substr( $html, 0, $head_end ) );
		return $head . Digits::persian_html( substr( $html, $head_end ) );
	}

	/**
	 * Mini-cart and counters refreshed by AJAX.
	 *
	 * @param array<string, string> $fragments Selector => HTML.
	 * @return array<string, string>
	 */
	public static function fragments( $fragments ): array {
		$out = array();
		foreach ( (array) $fragments as $key => $html ) {
			$out[ $key ] = is_string( $html ) ? Digits::persian_html( $html ) : $html;
		}
		return $out;
	}

	/**
	 * Variation price and stock HTML (sent as JSON, put in the page by JS).
	 *
	 * @param array<string, mixed> $data Variation data.
	 * @return array<string, mixed>
	 */
	public static function variation( $data ): array {
		$data = (array) $data;
		foreach ( array( 'price_html', 'availability_html' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) && ! is_admin() ) {
				$data[ $key ] = Digits::persian_html( $data[ $key ] );
			}
		}
		return $data;
	}
}
