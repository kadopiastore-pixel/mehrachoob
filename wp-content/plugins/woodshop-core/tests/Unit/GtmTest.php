<?php
/**
 * Google Tag Manager snippet (FR-1.11).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Integrations\Gtm;

final class GtmTest extends TestCase {

	public function test_normalize(): void {
		$this->assertSame( 'GTM-TWQCD3R5', Gtm::normalize( ' gtm-twqcd3r5 ' ) );
		$this->assertNull( Gtm::normalize( '' ) );
		$this->assertNull( Gtm::normalize( 'G-ABCDEF123' ) ); // GA4 ID, not a container.
		$this->assertNull( Gtm::normalize( "GTM-AB');alert(1);//" ) );
		$this->assertSame( Gtm::DEFAULT_ID, Gtm::normalize( Gtm::DEFAULT_ID ) );
	}

	public function test_head_snippet_is_async_and_has_the_id(): void {
		$html = Gtm::head_snippet( 'GTM-TWQCD3R5' );
		$this->assertStringContainsString( "'dataLayer','GTM-TWQCD3R5'", $html );
		$this->assertStringContainsString( 'j.async=true', $html );
		$this->assertStringContainsString( 'https://www.googletagmanager.com/gtm.js?id=', $html );
		$this->assertStringNotContainsString( 'src="https://www.googletagmanager.com', $html, 'no render-blocking script tag' );
	}

	public function test_body_snippet(): void {
		$html = Gtm::body_snippet( 'GTM-TWQCD3R5' );
		$this->assertStringStartsWith( '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-TWQCD3R5"', $html );
	}
}
