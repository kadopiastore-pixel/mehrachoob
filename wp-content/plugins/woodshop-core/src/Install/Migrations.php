<?php
/**
 * Versioned schema install/upgrade via dbDelta (PRD §2.3, M1).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Install;

final class Migrations {

	/** Bump whenever Schema::tables() changes. */
	public const DB_VERSION = '1.0.0';

	public const OPTION = 'ws_db_version';

	/** Run on activation, and on admin_init when the stored version is behind. */
	public static function maybe_migrate(): void {
		if ( get_option( self::OPTION ) === self::DB_VERSION ) {
			return;
		}
		self::migrate();
	}

	public static function migrate(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		foreach ( Schema::tables() as $name => $body ) {
			$table = $wpdb->prefix . $name;
			dbDelta( "CREATE TABLE {$table} ({$body}\n) {$charset};" );
		}

		update_option( self::OPTION, self::DB_VERSION, false );
	}

	/**
	 * Names of tables that should exist but don't (for the status page and tests).
	 *
	 * @return string[]
	 */
	public static function missing_tables(): array {
		global $wpdb;
		$missing = array();
		foreach ( array_keys( Schema::tables() ) as $name ) {
			$table = $wpdb->prefix . $name;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
				$missing[] = $table;
			}
		}
		return $missing;
	}
}
