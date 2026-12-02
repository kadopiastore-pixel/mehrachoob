<?php
/**
 * Persian digits in page HTML.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Support\Digits;

final class DigitsHtmlTest extends TestCase {

	public function test_text_converted_markup_and_raw_kept(): void {
		$in  = '<p class="c2" data-x="12">قیمت 1,250,000 &#8204;</p><script>var a=12;</script><code>AB12</code><span class="x ws-latin">0912</span><style>.a{width:10px}</style>';
		$out = Digits::persian_html( $in );
		$this->assertSame( '<p class="c2" data-x="12">قیمت ۱٬۲۵۰٬۰۰۰ &#8204;</p><script>var a=12;</script><code>AB12</code><span class="x ws-latin">0912</span><style>.a{width:10px}</style>', $out );
	}

	public function test_codes_with_letters_stay_latin(): void {
		$this->assertSame( '<b>کد FIRSTWOOD15 و SKU MIR-MHC-001، ۱۵٪ و -۲۲۹٬۵۰۰</b>', Digits::persian_html( '<b>کد FIRSTWOOD15 و SKU MIR-MHC-001، 15٪ و -229,500</b>' ) );
	}
}
