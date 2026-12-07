<?php
/**
 * Basic SEO head output while no SEO plugin is installed (FR-1.9, until Rank
 * Math in P3): homepage title, meta description, Open Graph / Twitter tags and
 * homepage JSON-LD. Turns itself off as soon as an SEO plugin is active.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Seo;

use WP_Post;
use WP_Term;

final class Head {

	public static function register(): void {
		add_filter( 'pre_get_document_title', array( self::class, 'document_title' ), 20 );
		add_action( 'wp_head', array( self::class, 'print_tags' ), 5 );

		// Sitemap: no UX Builder blocks, no cart/checkout/account pages.
		add_filter(
			'wp_sitemaps_post_types',
			static function ( $types ) {
				unset( $types['blocks'] );
				return $types;
			}
		);
		add_filter( 'wp_sitemaps_add_provider', static fn( $provider, $name ) => 'users' === $name ? false : $provider, 10, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'sitemap_exclude' ), 10, 2 );

		// No version banners in public HTML.
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'woocommerce_generator_tag', '__return_empty_string' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core WooCommerce hook.
	}

	public static function seo_plugin_active(): bool {
		return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' );
	}

	/**
	 * Keyword-bearing title on the front page only.
	 *
	 * @param string $title Title from earlier filters ('' = let WordPress build it).
	 */
	public static function document_title( $title ): string {
		if ( self::seo_plugin_active() || ! is_front_page() ) {
			return (string) $title;
		}
		return HomeSeo::title( (string) get_bloginfo( 'name', 'display' ) );
	}

	/**
	 * Keep shop system pages out of the sitemap.
	 *
	 * @param array<string, mixed> $args      Query args.
	 * @param string               $post_type Post type.
	 * @return array<string, mixed>
	 */
	public static function sitemap_exclude( $args, $post_type ): array {
		$args = (array) $args;
		if ( 'page' === $post_type && function_exists( 'wc_get_page_id' ) ) {
			$ids                  = array_filter( array( wc_get_page_id( 'cart' ), wc_get_page_id( 'checkout' ), wc_get_page_id( 'myaccount' ) ), static fn( $id ) => $id > 0 );
			$args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? array() ), $ids );
		}
		return $args;
	}

	/**
	 * Product description: name, short facts, price and delivery time.
	 *
	 * @param \WC_Product $product Product.
	 */
	private static function product_description( $product ): string {
		$facts = wp_strip_all_tags( (string) $product->get_short_description() );
		$facts = trim( (string) preg_replace( '/\s+/u', ' ', $facts ) );
		$parts = array( 'خرید ' . $product->get_name() . ' از مهرآچوب' . ( '' !== $facts ? '؛ ' . $facts : '' ) );
		$price = (int) $product->get_price();
		if ( $price > 0 ) {
			$parts[] = 'قیمت ' . number_format( $price ) . ' تومان';
		}
		$parts[] = 'onbackorder' === $product->get_stock_status()
			? 'پیش‌سفارش، آماده‌سازی ۳ هفته‌ی کاری'
			: 'ارسال ۳ تا ۵ روز کاری به سراسر ایران';
		return \Woodshop\Core\Support\Digits::persian( implode( '. ', $parts ) . '.' );
	}

	public static function description(): string {
		if ( is_front_page() ) {
			return HomeSeo::description( (string) get_option( 'ws_seo_home_description', '' ) );
		}
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return HomeSeo::SHOP_DESCRIPTION;
		}

		$text = '';
		if ( is_singular( 'product' ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product ) {
				return mb_substr( self::product_description( $product ), 0, HomeSeo::MAX_DESCRIPTION );
			}
		}
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$text = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$text = (string) term_description();
			$term = get_queried_object();
			if ( '' === trim( wp_strip_all_tags( $text ) ) && $term instanceof WP_Term ) {
				$text = \Woodshop\Core\Support\Digits::persian( sprintf( 'خرید %1$s از مهرآچوب؛ %2$d مدل چوبی با عکس واقعی، قیمت و زمان ارسال. ارسال به سراسر ایران.', $term->name, (int) $term->count ) );
			}
		}

		$text = wp_strip_all_tags( strip_shortcodes( $text ) );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

		return mb_substr( $text, 0, HomeSeo::MAX_DESCRIPTION );
	}

	private static function image(): string {
		$image = is_singular() || is_front_page() ? get_the_post_thumbnail_url( get_queried_object_id(), 'large' ) : '';
		if ( ! $image ) {
			$logo_id = (int) get_theme_mod( 'custom_logo' );
			$image   = $logo_id ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';
		}
		if ( ! $image ) {
			$image = get_site_icon_url( 512 );
		}
		return (string) $image;
	}

	public static function tags(): string {
		$description = self::description();
		$title       = wp_get_document_title();
		$url         = home_url( '/' );
		$type        = 'website';

		if ( is_singular() && ! is_front_page() ) {
			$permalink = get_permalink();
			$url       = $permalink ? (string) $permalink : $url;
			if ( is_singular( 'product' ) ) {
				$type = 'product';
			} elseif ( is_singular( 'post' ) ) {
				$type = 'article';
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				$link = get_term_link( $term );
				$url  = is_wp_error( $link ) ? $url : $link;
			}
		}

		$image = self::image();

		// Canonical for the shop and product archives (WordPress prints it only on single posts and front page).
		$canonical = '';
		if ( function_exists( 'is_shop' ) && is_shop() && function_exists( 'wc_get_page_id' ) ) {
			$canonical = (string) get_permalink( wc_get_page_id( 'shop' ) );
		} elseif ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) {
			$link      = get_term_link( get_queried_object() );
			$canonical = is_wp_error( $link ) ? '' : (string) $link;
		}

		$out = "\n";
		if ( '' !== $canonical ) {
			$out .= sprintf( '<link rel="canonical" href="%s">' . "\n", esc_url( $canonical ) );
		}
		if ( '' !== $description ) {
			$out .= sprintf( '<meta name="description" content="%s">' . "\n", esc_attr( $description ) );
			$out .= sprintf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $description ) );
		}
		$out .= sprintf( '<meta property="og:site_name" content="%s">' . "\n", esc_attr( get_bloginfo( 'name', 'display' ) ) );
		$out .= sprintf( '<meta property="og:locale" content="%s">' . "\n", esc_attr( get_locale() ) );
		$out .= sprintf( '<meta property="og:type" content="%s">' . "\n", esc_attr( $type ) );
		$out .= sprintf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $title ) );
		$out .= sprintf( '<meta property="og:url" content="%s">' . "\n", esc_url( $url ) );
		if ( '' !== $image ) {
			$out .= sprintf( '<meta property="og:image" content="%s">' . "\n", esc_url( $image ) );
		}
		$out .= sprintf( '<meta name="twitter:card" content="%s">' . "\n", '' !== $image ? 'summary_large_image' : 'summary' );

		if ( is_front_page() ) {
			$logo_id = (int) get_theme_mod( 'custom_logo' );
			$same_as = get_option( 'ws_seo_same_as', array() );
			$graph   = HomeSeo::graph(
				array(
					'url'         => home_url( '/' ),
					'name'        => (string) get_bloginfo( 'name', 'display' ),
					'title'       => $title,
					'description' => $description,
					'logo'        => $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'full' ) : (string) get_site_icon_url( 512 ),
					'same_as'     => is_array( $same_as ) ? $same_as : array(),
					'telephone'   => (string) get_option( 'ws_seo_telephone', '' ),
				)
			);
			$out    .= '<script type="application/ld+json">' . HomeSeo::json( $graph ) . "</script>\n";
		}

		return $out;
	}

	public static function print_tags(): void {
		if ( self::seo_plugin_active() ) {
			return;
		}
		echo self::tags(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while building; JSON-LD uses JSON_HEX_TAG.
	}
}
