<?php
/**
 * English product slugs (FR-1.9).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Catalog\ProductSlugs;

final class ProductSlugsTest extends TestCase {

	public function test_hand_set_slugs_are_valid_and_unique(): void {
		foreach ( ProductSlugs::BY_SKU as $sku => $slug ) {
			$this->assertTrue( ProductSlugs::is_valid( $slug ), $sku );
			$this->assertStringNotContainsStringIgnoringCase( strtolower( $sku ), $slug, 'no SKU in slug' );
		}
		$this->assertSame( count( ProductSlugs::BY_SKU ), count( array_unique( ProductSlugs::BY_SKU ) ) );
	}

	public function test_lookup_and_fallback(): void {
		$this->assertSame( 'serving-tray-deforme', ProductSlugs::for_product( ' srv-man-006-n ' ) );
		$this->assertSame( 'floor-mirror-levin-1', ProductSlugs::for_product( 'MIR-MHC-015' ) );
		$this->assertSame( 'serving-trays-011', ProductSlugs::for_product( 'SRV-MAN-011-N', 'serving-trays' ) );
		$this->assertSame( 'coasters-004', ProductSlugs::for_product( 'COF-MAN-004', 'coasters' ) );
		$this->assertNull( ProductSlugs::for_product( 'SRV-MAN-011-N', 'سینی' ) );
		$this->assertNull( ProductSlugs::for_product( 'X', 'serving-trays' ) );
	}

	public function test_is_valid(): void {
		$this->assertTrue( ProductSlugs::is_valid( 'candle-holder-set-3-small' ) );
		$this->assertFalse( ProductSlugs::is_valid( 'سینی-دفرمه' ) );
		$this->assertFalse( ProductSlugs::is_valid( 'Tray--x' ) );
		$this->assertFalse( ProductSlugs::is_valid( '' ) );
	}
}
