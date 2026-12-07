<?php
/**
 * Roles and custom capabilities (PRD §3 RBAC).
 *
 * The role map is pure data so it can be unit-tested without WordPress (AC-0.1).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Roles;

final class Capabilities {

	/** Custom capabilities (PRD §3). */
	public const CUSTOM = array(
		'ws_manage_pricing',
		'ws_view_cost',
		'ws_manage_suppliers',
		'ws_manage_inventory',
		'ws_manage_leads',
		'ws_manage_quotes',
		'ws_override_tier',
		'ws_view_reports',
		'ws_manage_agents',
		'ws_review_agent_output',
		'ws_import_export',
	);

	/** What the product intake agent may do (see role_map). */
	public const CATALOG_AGENT_CAPS = array(
		'read',
		'upload_files',
		'read_product',
		'edit_products',
		'edit_others_products',
		'edit_published_products',
		'publish_products',
		'manage_product_terms',
		'edit_product_terms',
		'assign_product_terms',
	);

	/** Capabilities that reveal purchase cost or margin. Never granted to sales/warehouse/partner. */
	public const COST_CAPS = array( 'ws_view_cost', 'ws_manage_pricing' );

	/**
	 * Role slug => [display name, capabilities].
	 *
	 * @return array<string, array{name: string, caps: string[]}>
	 */
	public static function role_map(): array {
		return array(
			'ws_sales'         => array(
				'name' => 'مدیر فروش',
				'caps' => array(
					'read',
					'view_admin_dashboard',
					// WooCommerce orders (quotes are orders).
					'read_shop_order',
					'edit_shop_orders',
					'edit_others_shop_orders',
					'edit_published_shop_orders',
					'publish_shop_orders',
					'list_users',
					'ws_manage_leads',
					'ws_manage_quotes',
					'ws_override_tier',
					'ws_view_reports',
				),
			),
			'ws_warehouse'     => array(
				'name' => 'انبار',
				'caps' => array(
					'read',
					'view_admin_dashboard',
					// Needed to edit stock on products; cost fields are gated by ws_view_cost.
					'read_product',
					'edit_products',
					'edit_others_products',
					'edit_published_products',
					'ws_manage_inventory',
					'ws_import_export',
				),
			),
			'ws_partner'       => array(
				'name' => 'همکار',
				'caps' => array( 'read' ),
			),
			// The product intake agent's API user (agent/wc.php): products, their
			// photos and categories only. No orders, customers, coupons, users or
			// settings, so a leaked application password cannot touch an order.
			'ws_catalog_agent' => array(
				'name' => 'ایجنت محصولات',
				'caps' => self::CATALOG_AGENT_CAPS,
			),
		);
	}

	/** Create/sync roles and give administrators every custom capability. Idempotent. */
	public static function install(): void {
		foreach ( self::role_map() as $slug => $def ) {
			$role = get_role( $slug );
			if ( null === $role ) {
				add_role( $slug, $def['name'], array_fill_keys( $def['caps'], true ) );
				continue;
			}
			foreach ( $def['caps'] as $cap ) {
				if ( ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}
		}

		$admin = get_role( 'administrator' );
		if ( null !== $admin ) {
			foreach ( self::CUSTOM as $cap ) {
				$admin->add_cap( $cap );
			}
		}
	}

	/** Remove roles and custom caps. Called only from uninstall.php, never on deactivation. */
	public static function uninstall(): void {
		foreach ( array_keys( self::role_map() ) as $slug ) {
			remove_role( $slug );
		}
		$admin = get_role( 'administrator' );
		if ( null !== $admin ) {
			foreach ( self::CUSTOM as $cap ) {
				$admin->remove_cap( $cap );
			}
		}
	}
}
