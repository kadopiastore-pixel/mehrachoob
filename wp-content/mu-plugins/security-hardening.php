<?php
/**
 * Plugin Name: Security hardening (Mehra Wood)
 * Description: Hides the REST users endpoints from anonymous visitors and throttles failed logins. An mu-plugin, so it cannot be switched off from wp-admin.
 *
 * @package woodshop
 */

defined( 'ABSPATH' ) || exit;

const MW_LOGIN_MAX_ATTEMPTS = 5;
const MW_LOGIN_WINDOW       = 15 * MINUTE_IN_SECONDS;

/**
 * Stop anonymous user enumeration through /wp-json/wp/v2/users.
 */
add_filter(
	'rest_endpoints',
	static function ( $endpoints ) {
		if ( is_user_logged_in() ) {
			return $endpoints;
		}
		unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
		return $endpoints;
	}
);

/**
 * Author archives reached through ?author=N leak the admin login slug; the
 * shop has no public author pages, so send those scans to the homepage.
 */
add_action(
	'template_redirect',
	static function () {
		if ( is_admin() || is_user_logged_in() || ! isset( $_GET['author'] ) ) {
			return;
		}
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}
);

/**
 * Client IP for throttling. REMOTE_ADDR only: proxy headers are client-controlled.
 */
function mw_login_ip(): string {
	return isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
}

/**
 * Refuse authentication once the window's failures are used up. Priority 99:
 * core's username/password handlers overwrite an earlier WP_Error, so the
 * lockout has to replace their result at the end of the chain.
 */
add_filter(
	'authenticate',
	static function ( $user, $username ) {
		if ( '' === (string) $username ) {
			return $user;
		}

		$attempts = (int) get_transient( 'mw_lf_' . md5( mw_login_ip() ) );
		if ( $attempts >= MW_LOGIN_MAX_ATTEMPTS ) {
			return new WP_Error(
				'mw_login_locked',
				__( 'تعداد تلاش‌های ناموفق ورود زیاد است. لطفاً ۱۵ دقیقه بعد دوباره تلاش کنید.', 'woodshop-child' )
			);
		}

		return $user;
	},
	99,
	2
);

add_action(
	'wp_login_failed',
	static function () {
		$key      = 'mw_lf_' . md5( mw_login_ip() );
		$attempts = (int) get_transient( $key ) + 1;
		set_transient( $key, $attempts, MW_LOGIN_WINDOW );
	}
);

add_action(
	'wp_login',
	static function () {
		delete_transient( 'mw_lf_' . md5( mw_login_ip() ) );
	}
);
