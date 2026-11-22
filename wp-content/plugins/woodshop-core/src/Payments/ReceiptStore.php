<?php
/**
 * Private storage for payment receipts. Receipts show bank and card details,
 * so they never go to the media library or a public URL: files live in
 * uploads/ws-private/receipts/ behind a deny-all .htaccess, under a random
 * name, and are only streamed to staff through an authenticated admin-post
 * endpoint (CardTransfer::serve_receipt).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Payments;

final class ReceiptStore {

	private const DIR = 'ws-private/receipts';

	/** Absolute path of the private receipts folder, created and locked on first use. */
	public static function base_dir(): string {
		$dir = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . self::DIR;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$root = dirname( $dir );
		if ( ! file_exists( $root . '/.htaccess' ) ) {
			// Apache 2.4 and 2.2 syntax; LiteSpeed reads the same file.
			file_put_contents( $root . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		foreach ( array( $root, $dir ) as $d ) {
			if ( ! file_exists( $d . '/index.php' ) ) {
				file_put_contents( $d . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		return $dir;
	}

	/**
	 * Move an uploaded file into private storage.
	 *
	 * @param string $tmp_path Temporary upload path (is_uploaded_file() checked by the caller).
	 * @param string $ext      Lower-case extension already validated by ReceiptRules.
	 * @return string|null Relative file name to keep in order meta, or null on failure.
	 */
	public static function save( string $tmp_path, string $ext ): ?string {
		$sub = gmdate( 'Y/m' );
		$dir = self::base_dir() . '/' . $sub;
		if ( ! wp_mkdir_p( $dir ) ) {
			return null;
		}
		$name = wp_generate_password( 32, false ) . '.' . $ext;
		// phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- the file comes from is_uploaded_file(); wp_handle_upload() would put it in a public folder.
		if ( ! move_uploaded_file( $tmp_path, $dir . '/' . $name ) ) {
			return null;
		}
		chmod( $dir . '/' . $name, 0640 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		return $sub . '/' . $name;
	}

	/**
	 * Absolute path for a stored relative name, or null if it is not a valid stored file.
	 *
	 * @param string $relative Value of the order's receipt meta.
	 */
	public static function path( string $relative ): ?string {
		if ( 1 !== preg_match( '#^\d{4}/\d{2}/[A-Za-z0-9]{32}\.(jpg|jpeg|png|webp|pdf)$#', $relative ) ) {
			return null;
		}
		$path = self::base_dir() . '/' . $relative;
		return is_readable( $path ) ? $path : null;
	}
}
