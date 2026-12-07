<?php
/**
 * Google Tag Manager container (FR-1.11). Standard GTM snippet: the async
 * loader high in the document head and the noscript iframe right after the body tag. The
 * loader never blocks rendering, so the site and checkout work when Google is
 * unreachable from Iran (FR-1.11 resilience).
 *
 * Container ID: option ws_gtm_id, else DEFAULT_ID. Set the option to "off"
 * to remove the container.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Integrations;

final class Gtm {

	public const DEFAULT_ID = 'GTM-TWQCD3R5';

	private static bool $body_printed = false;

	public static function register(): void {
		add_action( 'wp_head', array( self::class, 'print_head' ), 1 );
		add_action( 'wp_body_open', array( self::class, 'print_body' ), 1 );
		// Fallback for themes that never call wp_body_open (Flatsome): noscript at the end of the body.
		add_action( 'wp_footer', array( self::class, 'print_footer_fallback' ), 1 );
	}

	/**
	 * Valid container ID, or null.
	 *
	 * @param string $id Raw ID (option value).
	 */
	public static function normalize( string $id ): ?string {
		$id = strtoupper( trim( $id ) );
		return 1 === preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $id ) ? $id : null;
	}

	public static function container_id(): ?string {
		$option = (string) get_option( 'ws_gtm_id', '' );
		if ( 'off' === strtolower( trim( $option ) ) ) {
			return null;
		}
		return self::normalize( '' !== trim( $option ) ? $option : self::DEFAULT_ID );
	}

	/**
	 * Head snippet. Pure, so it is unit-tested.
	 *
	 * @param string $id Container ID that passed normalize().
	 */
	public static function head_snippet( string $id ): string {
		return "<!-- Google Tag Manager -->\n"
			. '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}'
			. "(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});"
			. "var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';"
			. "j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);"
			. "})(window,document,'script','dataLayer','" . $id . "');</script>\n"
			. "<!-- End Google Tag Manager -->\n";
	}

	/**
	 * Body <noscript> fallback. Pure, so it is unit-tested.
	 *
	 * @param string $id Container ID that passed normalize().
	 */
	public static function body_snippet( string $id ): string {
		return '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . $id
			. '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
	}

	private static function active(): ?string {
		if ( is_admin() || is_customize_preview() ) {
			return null;
		}
		return self::container_id();
	}

	public static function print_head(): void {
		$id = self::active();
		if ( $id ) {
			echo self::head_snippet( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ID matches ^GTM-[A-Z0-9]+$.
		}
	}

	public static function print_body(): void {
		self::$body_printed = true;
		$id                 = self::active();
		if ( $id ) {
			echo self::body_snippet( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ID matches ^GTM-[A-Z0-9]+$.
		}
	}

	/**
	 * Prints the noscript fallback in wp_footer, only when wp_body_open did not run.
	 */
	public static function print_footer_fallback(): void {
		if ( self::$body_printed ) {
			return;
		}
		self::print_body();
	}
}
