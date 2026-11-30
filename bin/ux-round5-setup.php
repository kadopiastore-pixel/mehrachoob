<?php
/**
 * UX round 5 (owner, 1405/09/08) on the live store:
 *
 *  1. Category names rewritten for clarity (UX writing). Slugs and URLs stay.
 *     Menu items that still show an old name follow, and so do the footer links.
 *  2. Mobile header after Tikamoon: logo on the start side, bell + account +
 *     cart + menu on the end side, a full-width search bar in a second row.
 *  3. Hero button: «مشاهده‌ی محصولات», scrolls down to the categories.
 *
 * Dry run by default; &apply=1 writes. Prints before/after for every change.
 * Web use: upload next to wp-load.php under a random name, open as admin, delete.
 *
 * @package woodshop
 */

if ( ! defined( 'ABSPATH' ) ) {
	require __DIR__ . '/wp-load.php';
	if ( ! current_user_can( 'manage_options' ) ) {
		status_header( 403 );
		exit( 'Forbidden' );
	}
	header( 'Content-Type: application/json; charset=utf-8' );
}
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin-only one-off script.
$apply  = ! empty( $_GET['apply'] ) || ( defined( 'WP_CLI' ) && in_array( 'apply=1', (array) ( $args ?? array() ), true ) );
$report = array(
	'mode'       => $apply ? 'apply' : 'dry-run',
	'categories' => array(),
	'menu'       => array(),
	'footer'     => '',
	'theme_mods' => array(),
	'hero'       => '',
);

// ---- 1. Category names ----------------------------------------------------------
$names = array(
	// Main categories.
	'wooden-kitchenware'   => 'لوازم آشپزخانه',
	'wooden-decor'         => 'اکسسوری دکوراتیو',
	'wooden-boxes'         => 'باکس چوبی',
	// Mirrors.
	'console-mirror-sets'  => 'آینه و کنسول',
	// Serving: no name used twice (شکلات‌خوری, شیرینی‌خوری were in two places).
	'appetizer-dishes'     => 'اردوخوری و پیش‌دستی',
	'cake-stands'          => 'شیرینی‌خوری و کیک‌خوری',
	'serving-risers'       => 'استند سرو',
	// Kitchen.
	'cutting-boards'       => 'تخته برش و سرو',
	'organizers'           => 'جاقاشقی و نظم‌دهنده',
	'wood-care'            => 'روغن و نگهداری چوب',
	// Coffee and tea.
	'cups-mug-stands'      => 'فنجان، لیوان و ماگ‌استند',
	'teapot-warmers'       => 'قوری و وارمر',
	'espresso-accessories' => 'لوازم اسپرسو و دم‌آوری',
	// Decor.
	'candle-holders'       => 'شمعدان و جاشمعی',
	'lamps'                => 'آباژور و چراغ',
	'photo-frames'         => 'قاب عکس',
	'wall-art'             => 'تابلو و دیوارکوب',
	'wall-shelves'         => 'شلف و طاقچه دیواری',
	'figurines'            => 'مجسمه و دکوری رومیزی',
	// Boxes.
	'serving-boxes'        => 'باکس پذیرایی',
	'tissue-boxes'         => 'جادستمالی',
	'fuse-box-covers'      => 'کاور فیوز و کنتور',
);
$renamed = array(); // old name => new name.
foreach ( $names as $slug => $new ) {
	$term = get_term_by( 'slug', $slug, 'product_cat' );
	if ( ! $term ) {
		$report['categories'][ $slug ] = 'missing';
		continue;
	}
	if ( $term->name === $new ) {
		$report['categories'][ $slug ] = 'ok: ' . $new;
		continue;
	}
	$renamed[ $term->name ]        = $new;
	$report['categories'][ $slug ] = $term->name . ' → ' . $new;
	if ( $apply ) {
		wp_update_term( $term->term_id, 'product_cat', array( 'name' => $new ) );
	}
}

// Menu items with a custom title equal to an old name.
foreach ( wp_get_nav_menus() as $menu ) {
	foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
		if ( 'product_cat' !== $item->object ) {
			continue;
		}
		$own = (string) get_post_field( 'post_title', $item->ID, 'raw' );
		if ( '' !== $own && isset( $renamed[ $own ] ) ) {
			$report['menu'][] = $menu->name . ': ' . $own . ' → ' . $renamed[ $own ];
			if ( $apply ) {
				wp_update_post(
					array(
						'ID'         => $item->ID,
						'post_title' => $renamed[ $own ],
					)
				);
			}
		}
	}
}

// Footer block links.
$footer = get_page_by_path( 'mw-footer', OBJECT, 'blocks' );
if ( $footer ) {
	$content = $footer->post_content;
	$changed = 0;
	foreach ( $renamed as $old => $new ) {
		$content = str_replace( '>' . $old . '</a>', '>' . $new . '</a>', $content, $n );
		$changed += $n;
	}
	$report['footer'] = $changed . ' link(s)';
	if ( $apply && $changed ) {
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $footer->ID,
					'post_content' => $content,
				)
			)
		);
	}
}

// ---- 2. Mobile header ----------------------------------------------------------
$mods = array(
	'logo_position_mobile'          => 'left', // Start side: the right in RTL.
	'header_mobile_elements_left'   => array( 'menu-icon' ),
	'header_mobile_elements_right'  => array( 'html-4', 'account', 'cart' ), // html-4 = the bell (nav_position_text_top).
	'header_mobile_elements_bottom' => array( 'search-form' ),
	'header_height_mobile'          => 60,
);
foreach ( $mods as $key => $value ) {
	$old                        = get_theme_mod( $key );
	$report['theme_mods'][ $key ] = wp_json_encode( $old, JSON_UNESCAPED_UNICODE ) . ' → ' . wp_json_encode( $value, JSON_UNESCAPED_UNICODE );
	if ( $apply ) {
		set_theme_mod( $key, $value );
	}
}

// ---- 3. Hero button ------------------------------------------------------------------
$home = get_post( (int) get_option( 'page_on_front' ) );
if ( $home ) {
	$content = $home->post_content;
	$new     = preg_replace_callback(
		'/\[button\b[^\]]*mw-hero-btn[^\]]*\]/u',
		static function ( $m ) {
			$s = preg_replace( '/text="[^"]*"/u', 'text="مشاهده‌ی محصولات"', $m[0] );
			return preg_replace( '/link="[^"]*"/u', 'link="#mw-categories"', $s );
		},
		$content,
		1,
		$count
	);
	if ( ! $count ) {
		$report['hero'] = 'hero button shortcode not found';
	} elseif ( $new === $content ) {
		$report['hero'] = 'already done';
	} else {
		preg_match( '/\[button\b[^\]]*mw-hero-btn[^\]]*\]/u', $content, $before );
		preg_match( '/\[button\b[^\]]*mw-hero-btn[^\]]*\]/u', $new, $after );
		$report['hero'] = ( $before[0] ?? '' ) . ' → ' . ( $after[0] ?? '' );
		if ( $apply ) {
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $home->ID,
						'post_content' => $new,
					)
				)
			);
		}
	}
}

if ( $apply ) {
	delete_transient( 'wc_term_counts' );
	wp_cache_flush();
}
echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
