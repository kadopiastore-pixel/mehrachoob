<?php
/**
 * Module registry (PRD §2.3). Modules are added milestone by milestone.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core;

final class Plugin {

	private static ?Plugin $instance = null;

	private bool $booted = false;

	/**
	 * Feature flags (PRD §7). All off by default; turned on per phase.
	 */
	public const FLAGS = array(
		'ws_b2b_enabled'    => false, // P6.
		'ws_intake_enabled' => false, // P2.
		'ws_agents_enabled' => false, // P2+.
	);

	public static function instance(): Plugin {
		return self::$instance ??= new self();
	}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		load_plugin_textdomain( 'woodshop-core', false, dirname( plugin_basename( WS_CORE_FILE ) ) . '/languages' );

		// Schema/roles stay current after a code update, without re-activation.
		add_action( 'admin_init', array( Install\Installer::class, 'maybe_upgrade' ) );

		// M3: card-to-card payment with receipt upload (P1 payment, N23).
		Payments\CardTransfer::register();

		// M2+: register feature modules here (Catalog, Pricing, Inventory, Intake, …),
		// each guarded by its feature flag where the PRD says so.
	}

	public static function flag( string $name ): bool {
		$default = self::FLAGS[ $name ] ?? false;
		return (bool) get_option( $name, $default );
	}
}
