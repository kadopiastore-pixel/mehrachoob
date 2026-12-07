<?php
/**
 * Homepage SEO values and structured data (FR-1.9). Pure: no WordPress calls,
 * so it is unit-tested. Only public, retail-safe data goes in here; no prices.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Seo;

final class HomeSeo {

	/** Keyword part of the homepage <title>, after the brand name. */
	public const TITLE_TAIL = 'خرید آینه و محصولات دکوراتیو چوبی، تکی و پخش عمده';

	/** Default meta description (≤ 160 characters). Overridable with option ws_seo_home_description. */
	public const DESCRIPTION = 'مهرآچوب، پخش عمده و تکی آینه چوبی، ظروف چوبی و محصولات دکوراتیو چوبی از بازار شوش تهران؛ خرید آنلاین برای مصرف‌کننده و همکار، با ارسال به سراسر ایران.';

	/** The homepage's only <h1> (owner, 1405/09/05: mirrors + wooden decor, not "handmade"). */
	public const H1 = 'آینه و محصولات دکوراتیو چوبی';

	public const MAX_DESCRIPTION = 160;

	/** Meta description for the shop (all products) page. */
	public const SHOP_DESCRIPTION = 'همه‌ی محصولات مهرآچوب: آینه‌ی قدی و دیواری، ظروف پذیرایی، دکوراسیون و جعبه‌های چوبی. خرید تکی و عمده، با ارسال به سراسر ایران.';

	/**
	 * Alt text for the storefront placeholder images (meta _mw_placeholder).
	 * Hero and band images are background art behind a heading: empty alt.
	 */
	public const PLACEHOLDER_ALTS = array(
		'hero-desktop.jpg'           => '',
		'hero-mobile.jpg'            => '',
		'band-wood.jpg'              => '',
		'now-1.jpg'                  => 'آینه گرد با قاب چوبی',
		'now-2.jpg'                  => 'ظروف پذیرایی چوبی',
		'now-3.jpg'                  => 'آینه چوبی با قاب تیره و مینیمال',
		'story.jpg'                  => 'محصولات چوبی مهرآچوب',
		'cat-wooden-mirrors.jpg'     => 'آینه چوبی',
		'cat-wooden-serveware.jpg'   => 'ظروف پذیرایی چوبی',
		'cat-wooden-kitchenware.jpg' => 'لوازم آشپزخانه چوبی',
		'cat-coffee-tea.jpg'         => 'لوازم چوبی قهوه و چای',
		'cat-wooden-decor.jpg'       => 'دکوراسیون چوبی',
		'cat-wooden-boxes.jpg'       => 'جعبه چوبی',
		'cat-wooden-furniture.jpg'   => 'میز و مبلمان چوبی',
		'cat-wooden-toys.jpg'        => 'اسباب‌بازی چوبی',
	);

	/**
	 * Alt for a placeholder image; null when the name is unknown (leave it alone).
	 *
	 * @param string $name Placeholder file name (meta _mw_placeholder).
	 */
	public static function placeholder_alt( string $name ): ?string {
		return self::PLACEHOLDER_ALTS[ $name ] ?? null;
	}

	public static function title( string $site_name ): string {
		$site_name = trim( $site_name );
		return '' === $site_name ? self::TITLE_TAIL : $site_name . ' | ' . self::TITLE_TAIL;
	}

	public static function description( string $override = '' ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $override ) );
		if ( '' === $text ) {
			$text = self::DESCRIPTION;
		}
		return mb_substr( $text, 0, self::MAX_DESCRIPTION );
	}

	/**
	 * Schema.org graph for the front page: the store, the website (with product
	 * search) and the page itself.
	 *
	 * @param array{url:string,name:string,title:string,description:string,logo?:string,same_as?:list<string>,telephone?:string} $site Site facts.
	 * @return array<string,mixed>
	 */
	public static function graph( array $site ): array {
		$url = rtrim( $site['url'], '/' ) . '/';
		$org = $url . '#organization';
		$web = $url . '#website';

		$store = array(
			'@type'       => 'OnlineStore',
			'@id'         => $org,
			'name'        => $site['name'],
			'url'         => $url,
			'description' => $site['description'],
			'address'     => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => 'بازار شوش',
				'addressLocality' => 'تهران',
				'addressRegion'   => 'تهران',
				'addressCountry'  => 'IR',
			),
			'areaServed'  => array(
				'@type' => 'Country',
				'name'  => 'IR',
			),
		);
		if ( ! empty( $site['logo'] ) ) {
			$store['logo']  = $site['logo'];
			$store['image'] = $site['logo'];
		}
		$same_as = array_values( array_filter( $site['same_as'] ?? array(), static fn( $u ) => is_string( $u ) && str_starts_with( $u, 'https://' ) ) );
		if ( $same_as ) {
			$store['sameAs'] = $same_as;
		}
		if ( ! empty( $site['telephone'] ) ) {
			$store['telephone'] = $site['telephone'];
		}

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => array(
				$store,
				array(
					'@type'           => 'WebSite',
					'@id'             => $web,
					'url'             => $url,
					'name'            => $site['name'],
					'inLanguage'      => 'fa-IR',
					'publisher'       => array( '@id' => $org ),
					'potentialAction' => array(
						'@type'       => 'SearchAction',
						'target'      => array(
							'@type'       => 'EntryPoint',
							'urlTemplate' => $url . '?s={search_term_string}&post_type=product',
						),
						'query-input' => 'required name=search_term_string',
					),
				),
				array(
					'@type'       => 'WebPage',
					'@id'         => $url . '#webpage',
					'url'         => $url,
					'name'        => $site['title'],
					'description' => $site['description'],
					'inLanguage'  => 'fa-IR',
					'isPartOf'    => array( '@id' => $web ),
					'about'       => array( '@id' => $org ),
				),
			),
		);
	}

	/**
	 * JSON for a <script type="application/ld+json"> block. `<` is escaped, so
	 * no value can close the script tag.
	 *
	 * @param array<string,mixed> $graph Graph from graph().
	 */
	public static function json( array $graph ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- pure class, no WordPress.
		return (string) json_encode( $graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
	}
}
