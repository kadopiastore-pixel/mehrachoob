<?php
/**
 * P1 catalog setup on the live store (FR-1.4, FR-1.6, FR-1.2, FR-3.3):
 *
 *  1. Global attributes from docs/CATEGORIES.md (pa_wood_type, pa_style, …).
 *  2. Category codes (`ws_cat_code` term meta) for the 8 main categories.
 *  3. Mirrors: the local «جنس» attribute becomes `pa_wood_type`; `pa_style`
 *     and `pa_grade` are read from the product name; the «ارتفاع» value is
 *     copied to the product height when the height is empty.
 *  4. SKUs `MIR-{SUP}-{NNN}` for mirrors without a SKU — only when &sup=XXX
 *     (3-letter supplier code, N8) is given.
 *  5. Privacy page from privacy-policy.txt next to this file (or the repo's
 *     content/pages/), published and set as the WordPress privacy page.
 *  6. With &widgets=1: shop sidebar filters (price, wood, style, grade,
 *     active filters), added only once.
 *
 * Dry run by default: prints what would change. Add &apply=1 to write.
 *
 * Web use (no SSH on the host): upload next to wp-load.php under a random
 * name together with privacy-policy.txt, open it while logged in as an
 * administrator (?apply=1&sup=MHR&widgets=1), then DELETE both files.
 * WP-CLI: wp eval-file bin/p1-catalog-setup.php apply=1 sup=MHR widgets=1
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

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- admin-only one-off script.
$mw_opts = $_GET;
if ( defined( 'WP_CLI' ) && WP_CLI && ! empty( $args ) ) {
	foreach ( (array) $args as $a ) {
		$kv                   = explode( '=', (string) $a, 2 );
		$mw_opts[ $kv[0] ] = $kv[1] ?? '1';
	}
}
$apply   = ! empty( $mw_opts['apply'] );
$sup     = isset( $mw_opts['sup'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $mw_opts['sup'] ) ) : '';
$widgets = ! empty( $mw_opts['widgets'] );
$report  = array(
	'mode'       => $apply ? 'apply' : 'dry-run',
	'attributes' => array(),
	'cat_codes'  => array(),
	'products'   => array(),
	'privacy'    => '',
	'widgets'    => '',
	'warnings'   => array(),
);
if ( '' !== $sup && 3 !== strlen( $sup ) ) {
	$report['warnings'][] = 'sup must be 3 letters; SKUs skipped.';
	$sup                  = '';
}

// ---- 1. Attributes ----------------------------------------------------------
$attributes = array(
	'wood_type'       => 'جنس چوب',
	'wood_thickness'  => 'قطر چوب',
	'color'           => 'رنگ',
	'size'            => 'سایز و ابعاد',
	'mirror_material' => 'جنس آینه',
	'style'           => 'سبک',
	'grade'           => 'سطح کیفیت',
	'maker'           => 'سازنده',
);
foreach ( $attributes as $slug => $label ) {
	$id = wc_attribute_taxonomy_id_by_name( $slug );
	if ( $id ) {
		$report['attributes'][ $slug ] = 'exists';
		continue;
	}
	$report['attributes'][ $slug ] = $apply ? 'created' : 'would create';
	if ( $apply ) {
		$r = wc_create_attribute(
			array(
				'name'         => $label,
				'slug'         => $slug,
				'type'         => 'select',
				'order_by'     => 'menu_order',
				'has_archives' => false,
			)
		);
		if ( is_wp_error( $r ) ) {
			$report['attributes'][ $slug ] = 'error: ' . $r->get_error_message();
			continue;
		}
		register_taxonomy( 'pa_' . $slug, array( 'product' ), array( 'hierarchical' => false ) );
	}
}

/**
 * Term id in an attribute taxonomy, created on apply.
 */
function mw_term( string $tax, string $name, bool $apply ): int {
	$t = get_term_by( 'name', $name, $tax );
	if ( $t ) {
		return (int) $t->term_id;
	}
	if ( ! $apply || ! taxonomy_exists( $tax ) ) {
		return 0;
	}
	$r = wp_insert_term( $name, $tax );
	return is_wp_error( $r ) ? 0 : (int) $r['term_id'];
}

// ---- 2. Category codes (docs/CATEGORIES.md) ------------------------------------
$codes = array(
	'wooden-mirrors'     => 'MIR',
	'wooden-serveware'   => 'SRV',
	'wooden-kitchenware' => 'KIT',
	'coffee-tea'         => 'COF',
	'wooden-decor'       => 'DEC',
	'wooden-boxes'       => 'BOX',
	'wooden-furniture'   => 'FUR',
	'wooden-toys'        => 'TOY',
);
foreach ( $codes as $slug => $code ) {
	$term = get_term_by( 'slug', $slug, 'product_cat' );
	if ( ! $term ) {
		$report['cat_codes'][ $slug ] = 'category missing';
		continue;
	}
	$old                          = (string) get_term_meta( $term->term_id, 'ws_cat_code', true );
	$report['cat_codes'][ $slug ] = $old === $code ? 'ok' : ( $apply ? "set $code" : "would set $code" );
	if ( $apply && $old !== $code ) {
		update_term_meta( $term->term_id, 'ws_cat_code', $code );
	}
}

// ---- 3 + 4. Mirrors ---------------------------------------------------------------
$styles = array(
	'دفرمه موج‌دار' => array( 'موج‌دار', 'موج دار', 'موجدار' ),
	'دفرمه'         => array( 'دفرمه' ),
	'گنبدی'         => array( 'گنبدی' ),
	'پنجره‌ای'      => array( 'پنجره' ),
	'مستطیل'        => array( 'مستطیل' ),
);
$ids = wc_get_products(
	array(
		'category' => array( 'wooden-mirrors' ),
		'status'   => array( 'publish', 'draft', 'pending', 'private' ),
		'limit'    => -1,
		'orderby'  => 'ID',
		'order'    => 'ASC',
		'return'   => 'ids',
	)
);

// Next free model number for MIR-{SUP}-NNN.
$next = 1;
if ( '' !== $sup ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$used = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value LIKE %s", 'MIR-' . $sup . '-%' ) );
	foreach ( $used as $u ) {
		if ( preg_match( '/^MIR-' . $sup . '-(\d{3})/', (string) $u, $m ) ) {
			$next = max( $next, (int) $m[1] + 1 );
		}
	}
}

foreach ( $ids as $pid ) {
	$product = wc_get_product( $pid );
	if ( ! $product ) {
		continue;
	}
	$name    = $product->get_name();
	$changes = array();
	$attrs   = $product->get_attributes();

	// Wood type from the local «جنس» attribute.
	foreach ( $attrs as $key => $attr ) {
		if ( $attr->is_taxonomy() || 'جنس' !== $attr->get_name() ) {
			continue;
		}
		$value = trim( (string) ( $attr->get_options()[0] ?? '' ) );
		$wood  = trim( preg_replace( '/^چوب\s*/u', '', $value ) );
		if ( '' === $wood || str_contains( $value, 'آهن' ) ) {
			$report['warnings'][] = "#$pid «{$name}»: جنس «{$value}» is not a wood; left as is.";
			continue;
		}
		$changes['pa_wood_type'] = $wood;
		unset( $attrs[ $key ] );
	}

	// Style and grade from the name.
	foreach ( $styles as $style => $needles ) {
		foreach ( $needles as $needle ) {
			if ( str_contains( $name, $needle ) ) {
				$changes['pa_style'] = $style;
				break 2;
			}
		}
	}
	if ( str_contains( $name, 'اقتصادی' ) ) {
		$changes['pa_grade'] = 'اقتصادی';
	}

	foreach ( array( 'pa_wood_type', 'pa_style', 'pa_grade' ) as $tax ) {
		if ( ! isset( $changes[ $tax ] ) ) {
			continue;
		}
		$tid = mw_term( $tax, $changes[ $tax ], $apply );
		if ( $apply && $tid ) {
			$a = new WC_Product_Attribute();
			$a->set_id( wc_attribute_taxonomy_id_by_name( $tax ) );
			$a->set_name( $tax );
			$a->set_options( array( $tid ) );
			$a->set_visible( true );
			$a->set_variation( false );
			$a->set_position( count( $attrs ) );
			$attrs[ $tax ] = $a;
		}
	}

	// Height from «ارتفاع».
	if ( (float) $product->get_height() <= 0 ) {
		$h = str_replace( array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ), array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ), (string) $product->get_attribute( 'ارتفاع' ) );
		if ( preg_match( '/(\d+)/', $h, $m ) ) {
			$changes['height_cm'] = $m[1];
			if ( $apply ) {
				$product->set_height( $m[1] );
			}
		}
	}

	// SKU.
	if ( '' === $product->get_sku() && '' !== $sup ) {
		$sku            = sprintf( 'MIR-%s-%03d', $sup, $next++ );
		$changes['sku'] = $sku;
		if ( $apply ) {
			try {
				$product->set_sku( $sku );
			} catch ( WC_Data_Exception $e ) {
				$report['warnings'][] = "#$pid: " . $e->getMessage();
			}
		}
	} elseif ( '' === $product->get_sku() ) {
		$changes['sku'] = '(needs &sup=XXX)';
	}

	if ( $apply && $changes ) {
		$product->set_attributes( $attrs );
		$product->save();
	}
	$report['products'][] = array(
		'id'      => $pid,
		'name'    => $name,
		'status'  => $product->get_status(),
		'changes' => $changes,
	);
}

// ---- 5. Privacy page ------------------------------------------------------------
$file = '';
foreach ( array( __DIR__ . '/privacy-policy.txt', dirname( __DIR__ ) . '/content/pages/privacy-policy.txt' ) as $f ) {
	if ( is_readable( $f ) ) {
		$file = $f;
		break;
	}
}
if ( '' === $file ) {
	$report['privacy'] = 'privacy-policy.txt not found; skipped.';
} else {
	$page = get_page_by_path( 'privacy-policy', OBJECT, 'page' );
	$data = array(
		'post_title'   => 'حریم خصوصی',
		'post_name'    => 'privacy-policy',
		'post_content' => (string) file_get_contents( $file ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		'post_status'  => 'publish',
		'post_type'    => 'page',
	);
	if ( $apply ) {
		if ( $page ) {
			$data['ID'] = $page->ID;
			$pid        = wp_update_post( wp_slash( $data ), true );
		} else {
			$pid = wp_insert_post( wp_slash( $data ), true );
		}
		if ( is_wp_error( $pid ) ) {
			$report['privacy'] = 'error: ' . $pid->get_error_message();
		} else {
			update_option( 'wp_page_for_privacy_policy', (int) $pid );
			$report['privacy'] = 'published #' . $pid . ' and set as privacy page';
		}
	} else {
		$report['privacy'] = $page ? 'would update page #' . $page->ID . ' (' . $page->post_status . ') and publish' : 'would create and publish';
	}
}

// ---- 6. Shop sidebar filters -------------------------------------------------------
if ( $widgets ) {
	$sidebars = get_option( 'sidebars_widgets', array() );
	$sidebar  = 'shop-sidebar';
	$current  = isset( $sidebars[ $sidebar ] ) ? (array) $sidebars[ $sidebar ] : array();
	$has_nav  = (bool) array_filter( $current, static fn( $w ) => str_starts_with( (string) $w, 'woocommerce_layered_nav' ) || str_starts_with( (string) $w, 'woocommerce_price_filter' ) );
	if ( $has_nav ) {
		$report['widgets'] = 'filters already in shop-sidebar; skipped';
	} elseif ( ! $apply ) {
		$report['widgets'] = 'would add: active filters, price, wood type, style, grade';
	} else {
		$add = array(
			'woocommerce_layered_nav_filters' => array( array( 'title' => 'فیلترهای فعال' ) ),
			'woocommerce_price_filter'        => array( array( 'title' => 'قیمت' ) ),
			'woocommerce_layered_nav'         => array(
				array( 'title' => 'جنس چوب', 'attribute' => 'wood_type', 'display_type' => 'list', 'query_type' => 'or' ),
				array( 'title' => 'سبک', 'attribute' => 'style', 'display_type' => 'list', 'query_type' => 'or' ),
				array( 'title' => 'سطح کیفیت', 'attribute' => 'grade', 'display_type' => 'list', 'query_type' => 'or' ),
			),
		);
		foreach ( $add as $base => $instances ) {
			$opt = get_option( 'widget_' . $base, array() );
			$opt = is_array( $opt ) ? $opt : array();
			foreach ( $instances as $inst ) {
				$n         = max( array_merge( array( 1 ), array_filter( array_keys( $opt ), 'is_int' ) ) ) + 1;
				$opt[ $n ] = $inst;
				$current[] = $base . '-' . $n;
			}
			$opt['_multiwidget'] = 1;
			update_option( 'widget_' . $base, $opt );
		}
		$sidebars[ $sidebar ] = $current;
		update_option( 'sidebars_widgets', $sidebars );
		$report['widgets'] = 'added 5 filter widgets to shop-sidebar';
	}
}

if ( $apply ) {
	wc_delete_product_transients();
	delete_transient( 'wc_attribute_taxonomies' );
}

echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
