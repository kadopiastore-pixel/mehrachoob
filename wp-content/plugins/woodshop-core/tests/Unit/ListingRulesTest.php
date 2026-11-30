<?php
/**
 * PLP height and stock filters (FR-1.6).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Catalog\ListingRules;
use Woodshop\Core\Seo\RobotsRules;

final class ListingRulesTest extends TestCase {

	public function test_height_range_parsing(): void {
		$this->assertNull( ListingRules::height_range( array() ) );
		$this->assertSame( array( 150, 200 ), ListingRules::height_range( array( 'ws_hmin' => '150', 'ws_hmax' => '۲۰۰' ) ) );
		$this->assertSame( array( 50, 180 ), ListingRules::height_range( array( 'ws_hmin' => '180', 'ws_hmax' => '50' ) ) );
		$this->assertSame( array( null, 50 ), ListingRules::height_range( array( 'ws_hmax' => '50', 'ws_hmin' => '' ) ) );
		$this->assertNull( ListingRules::height_range( array( 'ws_hmin' => '-5', 'ws_hmax' => 'abc' ) ) );
		$this->assertNull( ListingRules::height_range( array( 'ws_hmin' => '0', 'ws_hmax' => '5000' ) ) );
		$this->assertNull( ListingRules::height_range( array( 'ws_hmin' => array( '1' ) ) ) );
	}

	public function test_height_meta_query(): void {
		$this->assertNull( ListingRules::height_meta_query( null ) );
		$this->assertSame( 'BETWEEN', ListingRules::height_meta_query( array( 10, 20 ) )['compare'] );
		$this->assertSame( array( 10, 20 ), ListingRules::height_meta_query( array( 10, 20 ) )['value'] );
		$this->assertSame( '>=', ListingRules::height_meta_query( array( 150, null ) )['compare'] );
		$this->assertSame( '<=', ListingRules::height_meta_query( array( null, 50 ) )['compare'] );
		$this->assertSame( '_height', ListingRules::height_meta_query( array( null, 50 ) )['key'] );
	}

	public function test_stock_and_noindex(): void {
		$this->assertTrue( ListingRules::only_in_stock( array( 'ws_stock' => '1' ) ) );
		$this->assertFalse( ListingRules::only_in_stock( array( 'ws_stock' => 'yes' ) ) );
		$this->assertTrue( RobotsRules::is_filtered( array( 'ws_hmin' => '100' ) ) );
		$this->assertTrue( RobotsRules::is_filtered( array( 'ws_stock' => '1' ) ) );
	}
}
