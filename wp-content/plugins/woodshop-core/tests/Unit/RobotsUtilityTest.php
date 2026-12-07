<?php
/**
 * Noindex for search, cart, checkout and account pages (FR-1.9).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Seo\HomeSeo;
use Woodshop\Core\Seo\RobotsRules;

final class RobotsUtilityTest extends TestCase {

	public function test_search_and_utility_pages_are_noindex(): void {
		$this->assertTrue( RobotsRules::utility_noindex( true, false ) );
		$this->assertTrue( RobotsRules::utility_noindex( false, true ) );
		$this->assertFalse( RobotsRules::utility_noindex( false, false ) );
	}

	public function test_shop_description_fits_snippet(): void {
		$this->assertLessThanOrEqual( HomeSeo::MAX_DESCRIPTION, mb_strlen( HomeSeo::SHOP_DESCRIPTION ) );
		$this->assertStringNotContainsString( 'دست', HomeSeo::SHOP_DESCRIPTION );
	}
}
