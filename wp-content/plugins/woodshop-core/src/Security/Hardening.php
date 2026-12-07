<?php
/**
 * Site hardening that must ship with the plugin (the mu-plugin of the same
 * name is not on the host):
 *
 * - /wp-json/wp/v2/users and ?author=N no longer list user logins to
 *   visitors or customers (the admin login was public).
 * - Failed logins are throttled per IP.
 * - Browser security headers on every page WordPress serves.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Security;

final class Hardening {

	public const LOGIN_MAX_ATTEMPTS = 5;
	public const LOGIN_WINDOW       = 15 * 60;

	/** Sent with every WordPress response. */
	public const HEADERS = array(
		'X-Content-Type-Options'    => 'nosniff',
		'X-Frame-Options'           => 'SAMEORIGIN',
		'Referrer-Policy'           => 'strict-origin-when-cross-origin',
		'Permissions-Policy'        => 'camera=(), microphone=(), geolocation=(), payment=(self)',
		'Strict-Transport-Security' => 'max-age=31536000',
	);

	public static function register(): void {
		// The local mu-plugin does the same; never hook twice.
		if ( function_exists( 'mw_login_ip' ) ) {
			add_action( 'send_headers', array( self::class, 'headers' ) );
			return;
		}
		add_filter( 'rest_endpoints', array( self::class, 'hide_users' ) );
		add_action( 'template_redirect', array( self::class, 'author_scan' ), 1 );
		add_filter( 'authenticate', array( self::class, 'lockout' ), 99, 2 );
		add_action( 'wp_login_failed', array( self::class, 'count_failure' ) );
		add_action( 'wp_login', array( self::class, 'clear_failures' ) );
		add_action( 'send_headers', array( self::class, 'headers' ) );
	}

	/**
	 * Route is one of the user listing endpoints.
	 *
	 * @param string $route REST route.
	 */
	public static function is_users_route( string $route ): bool {
		return 1 === preg_match( '#^/wp/v2/users(/\(\?P<id>\[\\\\d\]\+\))?$#', $route );
	}

	/**
	 * Only people who write content (editors, shop staff) may list users.
	 *
	 * @param array $endpoints Registered endpoints.
	 */
	public static function hide_users( $endpoints ) {
		if ( current_user_can( 'edit_posts' ) || ! is_array( $endpoints ) ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( self::is_users_route( (string) $route ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	/** ?author=N leaks the login slug through the redirect; the shop has no author pages. */
	public static function author_scan(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- redirect only.
		if ( is_admin() || current_user_can( 'edit_posts' ) || ( ! isset( $_GET['author'] ) && ! is_author() ) ) {
			return;
		}
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}

	/** REMOTE_ADDR only: proxy headers are set by the client. */
	private static function key(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return 'ws_lf_' . md5( $ip );
	}

	/**
	 * Locked when the window's failures are used up.
	 *
	 * @param int $attempts Failures in the window.
	 */
	public static function locked( int $attempts ): bool {
		return $attempts >= self::LOGIN_MAX_ATTEMPTS;
	}

	/**
	 * Priority 99: core's password check would overwrite an earlier error.
	 *
	 * @param mixed  $user     User or error so far.
	 * @param string $username Login.
	 * @return mixed
	 */
	public static function lockout( $user, $username ) {
		if ( '' === (string) $username || ! self::locked( (int) get_transient( self::key() ) ) ) {
			return $user;
		}
		return new \WP_Error( 'ws_login_locked', __( 'تعداد تلاش‌های ناموفق ورود زیاد است. لطفاً ۱۵ دقیقه بعد دوباره تلاش کنید.', 'woodshop-core' ) );
	}

	public static function count_failure(): void {
		set_transient( self::key(), (int) get_transient( self::key() ) + 1, self::LOGIN_WINDOW );
	}

	public static function clear_failures(): void {
		delete_transient( self::key() );
	}

	public static function headers(): void {
		if ( headers_sent() ) {
			return;
		}
		foreach ( self::HEADERS as $name => $value ) {
			if ( 'Strict-Transport-Security' === $name && ! is_ssl() ) {
				continue;
			}
			header( $name . ': ' . $value );
		}
	}
}
