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

	public static function description(): string {
		if ( is_front_page() ) {
			return HomeSeo::description( (string) get_option( 'ws_seo_home_description', '' ) );
		}

		$text = '';
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$text = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$text = (string) term_description();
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

		$out = "\n";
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
