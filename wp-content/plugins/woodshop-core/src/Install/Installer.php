<?php
/**
 * Activation / upgrade entry point (M1).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Install;

use Woodshop\Core\Plugin;
use Woodshop\Core\Roles\Capabilities;

final class Installer {

	public static function activate(): void {
		Migrations::migrate();
		Capabilities::install();

		// Feature flags (PRD §7): created once, off by default, never autoloaded-overwritten.
		foreach ( Plugin::FLAGS as $name => $default ) {
			add_option( $name, (int) $default );
		}
	}

	/** Keeps schema and roles current after a plugin update without re-activation. */
	public static function maybe_upgrade(): void {
		if ( get_option( Migrations::OPTION ) !== Migrations::DB_VERSION ) {
			self::activate();
		}
	}
}
