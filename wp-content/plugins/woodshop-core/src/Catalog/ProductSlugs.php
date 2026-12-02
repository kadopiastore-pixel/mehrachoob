<?php
/**
 * English product slugs (FR-1.9: `/product/<slug>/`, English slugs).
 * Pattern: {product type}-{model or shape}[-{size}], no SKU or supplier code.
 * Pure (no WordPress), so the agent's REST uploader can use it too.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Catalog;

final class ProductSlugs {

	/**
	 * SKU => slug, set by hand (owner, 1405/09/10). New products get an entry
	 * here before they are published.
	 */
	public const BY_SKU = array(
		// Mirrors: known in the market as Levin 1 and Levin 2.
		'MIR-MHC-015'   => 'floor-mirror-levin-1',
		'MIR-MHC-019'   => 'floor-mirror-levin-2',
		// Agent imports (were Persian slugs).
		'COF-MAN-001-N' => 'coaster-racket-round',
		'DEC-MAN-001-N' => 'key-holder-owl',
		'DEC-MAN-002-N' => 'candle-holder-set-3-small',
		'DEC-MAN-003-N' => 'incense-holder-snowman',
		'DEC-MAN-004-N' => 'incense-holder-little-prince',
		'KIT-MAN-001-N' => 'spoon-holder-cylinder',
		'KIT-MAN-002-N' => 'coffee-canister',
		'SRV-MAN-001'   => 'bowl-set-footed-walnut',
		'SRV-MAN-002-N' => 'chocolate-dish-large',
		'SRV-MAN-003-N' => 'appetizer-tray-leaf-5-compartment',
		'SRV-MAN-004-N' => 'roll-cake-dish',
		'SRV-MAN-005-N' => 'serving-tray-rectangle-large',
		'SRV-MAN-006-N' => 'serving-tray-deforme',
		'SRV-MAN-007-N' => 'sugar-bowl',
		'SRV-MAN-008-N' => 'riser-round-glass',
		'SRV-MAN-009-N' => 'sugar-bowl-2',
		'SRV-MAN-010-N' => 'bowl-autumn-leaf',
	);

	/**
	 * Slug for a product: the hand-set one, else `{category slug}-{model number}`
	 * so a new import never gets a Persian slug. Null when neither is usable.
	 *
	 * @param string $sku      Product SKU, e.g. SRV-MAN-006-N.
	 * @param string $category English (sub)category slug, e.g. serving-trays.
	 */
	public static function for_product( string $sku, string $category = '' ): ?string {
		$sku = strtoupper( trim( $sku ) );
		if ( isset( self::BY_SKU[ $sku ] ) ) {
			return self::BY_SKU[ $sku ];
		}
		$category = strtolower( trim( $category ) );
		if ( ! self::is_valid( $category ) || ! preg_match( '/-(\d{3})(?:-[A-Z])?$/', $sku, $m ) ) {
			return null;
		}
		return $category . '-' . $m[1];
	}

	/**
	 * Lowercase ASCII words joined by single hyphens.
	 *
	 * @param string $slug Slug to check.
	 */
	public static function is_valid( string $slug ): bool {
		return 1 === preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug );
	}
}
