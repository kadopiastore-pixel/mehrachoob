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

	public function test_short_line_from_attributes(): void {
		$this->assertSame(
			'چوب روس · ارتفاع ۱۸۰ سانتی‌متر',
			ListingRules::short_line(
				array(
					'ارتفاع'  => '180 سانتی‌متر',
					'جنس چوب' => 'روس',
				)
			)
		);
		$this->assertSame(
			'چوب گردو · ۴۰ × ۲۷ سانتی‌متر',
			ListingRules::short_line(
				array(
					'ابعاد (سانتی‌متر)' => 'طول 39.5 / عرض 26.5 / ارتفاع 2.5',
					'جنس'               => 'چوب گردو',
				)
			)
		);
		$this->assertSame(
			'چوب گردو · قطر ۲۵ سانتی‌متر',
			ListingRules::short_line(
				array(
					'ابعاد (سانتی‌متر)' => 'قطر 25 / ارتفاع 26',
					'جنس'               => 'چوب گردو',
				)
			)
		);
		$this->assertSame(
			'چوب گردو · قطر ۱۰ سانتی‌متر',
			ListingRules::short_line(
				array(
					'ابعاد (سانتی‌متر)' => 'قطر10 ارتفاع 13',
					'جنس'               => 'چوب گردو',
				)
			)
		);
		$this->assertSame(
			'چوب راش',
			ListingRules::short_line(
				array(
					'جنس چوب' => 'راش',
					'سبک'     => 'گنبدی',
				)
			)
		);
		$this->assertSame(
			'ترکیب چوب و آهن · ارتفاع ۱۸۰ سانتی‌متر',
			ListingRules::short_line(
				array(
					'ارتفاع' => '180 سانتی‌متر',
					'جنس'    => 'بدنه آهنی',
				)
			)
		);
		$this->assertSame( 'ترکیب چوب و آهن', ListingRules::short_line( array( 'جنس' => 'بنده آهنی' ) ) );
		$this->assertSame( 'ترکیب چوب و شیشه', ListingRules::short_line( array( 'جنس' => 'شیشه‌ای' ) ) );
		$this->assertSame( 'ترکیب چوب و فلز', ListingRules::short_line( array( 'جنس' => 'فلزی' ) ) );
		$this->assertSame( '', ListingRules::short_line( array( 'سبک' => 'دفرمه' ) ) );
		$this->assertSame( '', ListingRules::short_line( array() ) );
	}

	public function test_height_range_parsing(): void {
		$this->assertNull( ListingRules::height_range( array() ) );
		$this->assertSame(
			array( 150, 200 ),
			ListingRules::height_range(
				array(
					'ws_hmin' => '150',
					'ws_hmax' => '۲۰۰',
				)
			)
		);
		$this->assertSame(
			array( 50, 180 ),
			ListingRules::height_range(
				array(
					'ws_hmin' => '180',
					'ws_hmax' => '50',
				)
			)
		);
		$this->assertSame(
			array( null, 50 ),
			ListingRules::height_range(
				array(
					'ws_hmax' => '50',
					'ws_hmin' => '',
				)
			)
		);
		$this->assertNull(
			ListingRules::height_range(
				array(
					'ws_hmin' => '-5',
					'ws_hmax' => 'abc',
				)
			)
		);
		$this->assertNull(
			ListingRules::height_range(
				array(
					'ws_hmin' => '0',
					'ws_hmax' => '5000',
				)
			)
		);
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
