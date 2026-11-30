<?php
/**
 * Homepage SEO values and schema (FR-1.9).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Seo\HomeSeo;

final class HomeSeoTest extends TestCase {

	private function site(): array {
		return array(
			'url'         => 'https://mehrachoob.com',
			'name'        => 'مهرآچوب',
			'title'       => HomeSeo::title( 'مهرآچوب' ),
			'description' => HomeSeo::description(),
			'logo'        => 'https://mehrachoob.com/logo.png',
			'same_as'     => array( 'https://instagram.com/x', 'javascript:alert(1)', '' ),
			'telephone'   => '',
		);
	}

	public function test_title_has_brand_and_keyword(): void {
		$this->assertSame( 'مهرآچوب | خرید آینه و محصولات دکوراتیو چوبی، تکی و پخش عمده', HomeSeo::title( ' مهرآچوب ' ) );
		$this->assertSame( HomeSeo::TITLE_TAIL, HomeSeo::title( '' ) );
		$this->assertLessThanOrEqual( 60, mb_strlen( HomeSeo::title( 'مهرآچوب' ) ) );
	}

	public function test_description_length_and_override(): void {
		$this->assertGreaterThanOrEqual( 120, mb_strlen( HomeSeo::DESCRIPTION ) );
		$this->assertLessThanOrEqual( HomeSeo::MAX_DESCRIPTION, mb_strlen( HomeSeo::DESCRIPTION ) );
		$this->assertSame( HomeSeo::DESCRIPTION, HomeSeo::description( "  \n " ) );
		$this->assertSame( 'متن تازه', HomeSeo::description( "  متن \n تازه " ) );
		$this->assertSame( 160, mb_strlen( HomeSeo::description( str_repeat( 'چ', 300 ) ) ) );
	}

	public function test_graph_links_store_site_and_page(): void {
		$graph = HomeSeo::graph( $this->site() )['@graph'];
		$this->assertSame( array( 'OnlineStore', 'WebSite', 'WebPage' ), array_column( $graph, '@type' ) );

		[ $store, $site, $page ] = $graph;
		$this->assertSame( 'https://mehrachoob.com/#organization', $store['@id'] );
		$this->assertSame( 'https://mehrachoob.com/', $store['url'] );
		$this->assertSame( 'IR', $store['address']['addressCountry'] );
		$this->assertSame( array( 'https://instagram.com/x' ), $store['sameAs'] );
		$this->assertArrayNotHasKey( 'telephone', $store );
		$this->assertSame( $store['@id'], $site['publisher']['@id'] );
		$this->assertSame( $site['@id'], $page['isPartOf']['@id'] );
		$this->assertStringContainsString( '{search_term_string}', $site['potentialAction']['target']['urlTemplate'] );
	}

	public function test_graph_has_no_prices(): void {
		$json = HomeSeo::json( HomeSeo::graph( $this->site() ) );
		$this->assertDoesNotMatchRegularExpression( '/price|offers|price_t\d/i', $json );
	}

	public function test_json_cannot_close_script_tag(): void {
		$site                = $this->site();
		$site['description'] = '</script><script>alert(1)</script>';
		$json                = HomeSeo::json( HomeSeo::graph( $site ) );
		$this->assertStringNotContainsString( '<', $json );
		$this->assertStringContainsString( 'مهرآچوب', $json ); // Unicode kept readable.
		$this->assertIsArray( json_decode( $json, true ) );
	}

	public function test_no_handmade_claim_and_h1_keywords(): void {
		// Owner, 1405/09/05: the products are generally not handmade.
		foreach ( array( HomeSeo::TITLE_TAIL, HomeSeo::DESCRIPTION, HomeSeo::H1, ...array_values( HomeSeo::PLACEHOLDER_ALTS ) ) as $text ) {
			$this->assertStringNotContainsString( 'دست', $text );
			$this->assertStringNotContainsString( 'کارگاه', $text );
		}
		$this->assertStringContainsString( 'آینه', HomeSeo::H1 );
		$this->assertStringContainsString( 'محصولات دکوراتیو چوبی', HomeSeo::H1 );
	}

	public function test_placeholder_alts(): void {
		$this->assertSame( 'آینه چوبی', HomeSeo::placeholder_alt( 'cat-wooden-mirrors.jpg' ) );
		$this->assertSame( '', HomeSeo::placeholder_alt( 'hero-desktop.jpg' ) );
		$this->assertNull( HomeSeo::placeholder_alt( 'product-1.jpg' ) );
		$this->assertNotContains( 'تصویر موقت', HomeSeo::PLACEHOLDER_ALTS );
	}
}
