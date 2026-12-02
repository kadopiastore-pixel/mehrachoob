<?php
/**
 * Plugin Name:       Woodshop Core (Mehra Wood)
 * Description:       All custom business logic for mehrachoob.com: catalog, pricing, inventory, intake agent, wholesale (PRD §2.3).
 * Version:           0.1.0
 * Author:            Mo0one Tavakol
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Requires Plugins:  woocommerce
 * Text Domain:       woodshop-core
 * Domain Path:       /languages
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

define( 'WS_CORE_VERSION', '0.1.0' );
define( 'WS_CORE_FILE', __FILE__ );
define( 'WS_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'WS_CORE_URL', plugin_dir_url( __FILE__ ) );

// Composer autoloader when installed; small PSR-4 fallback so the plugin runs without `composer install`.
if ( is_readable( WS_CORE_DIR . 'vendor/autoload.php' ) ) {
	require WS_CORE_DIR . 'vendor/autoload.php';
} else {
	spl_autoload_register(
		static function ( string $class_name ): void {
			$prefix = 'Woodshop\\Core\\';
			if ( ! str_starts_with( $class_name, $prefix ) ) {
				return;
			}
			$file = WS_CORE_DIR . 'src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require $file;
			}
		}
	);
}

// M1: tables, roles, feature flags. Does not need WooCommerce loaded.
register_activation_hook( __FILE__, array( \Woodshop\Core\Install\Installer::class, 'activate' ) );

// HPOS compatibility (PRD §2.1).
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WS_CORE_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		\Woodshop\Core\Plugin::instance()->boot();
	}
);
