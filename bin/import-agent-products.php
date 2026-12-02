<?php
/**
 * Import the products the intake agent prepared (agent/products/{SKU}/info.json)
 * as WooCommerce products. Everything is created as a DRAFT: publishing stays the
 * owner's decision (docs/AUTOMATION-INTAKE.md), exactly like the REST uploader
 * in agent/wc.php — same SKUs, categories and attributes, but images come from the
 * local folders instead of Telegram.
 *
 * Run against the local stack:
 *   bash bin/local.sh wp eval-file bin/import-agent-products.php [dry] [publish|draft] [SKU ...]
 *
 * Idempotent: a product is matched by its SKU, so a re-run only updates it.
 * `publish` / `draft` apply that status to every product the run touches, so one
 * command flips all imported products each way. Without either flag a new product
 * stays a draft and an existing product keeps whatever status it has.
 *
 * @package Woodshop
 */

// No declare(strict_types=1) here: WP-CLI runs this file through eval().

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run through WP-CLI: bash bin/local.sh wp eval-file bin/import-agent-products.php\n" );
	exit( 1 );
}

require_once dirname( __DIR__ ) . '/agent/catalog.php';

$mw_args = isset( $args ) ? (array) $args : array();
$mw_dry  = (bool) array_intersect( array( 'dry', '--dry' ), $mw_args ); // WP-CLI eval-file takes no own flags.
$mw_want_publish = (bool) array_intersect( array( 'publish', '--publish' ), $mw_args );
$mw_want_draft   = (bool) array_intersect( array( 'draft', '--draft' ), $mw_args );

if ( $mw_want_publish && $mw_want_draft ) {
	fwrite( STDERR, "Pick one: publish or draft (not both).\n" );
	exit( 1 );
}

$mw_status = $mw_want_publish ? 'publish' : ( $mw_want_draft ? 'draft' : null );
$mw_only   = array_values( array_diff( $mw_args, array( 'dry', '--dry', 'publish', '--publish', 'draft', '--draft' ) ) );

require_once ABSPATH . 'wp-admin/includes/image.php';

/** Category term id for a slug, creating it (and its parent) when missing. */
function mw_import_cat( string $slug, int $parent = 0 ): int {
	$term = get_term_by( 'slug', $slug, 'product_cat' );
	if ( $term ) {
		return (int) $term->term_id;
	}
	$created = wp_insert_term( CATEGORY_NAMES[ $slug ] ?? $slug, 'product_cat', array( 'slug' => $slug, 'parent' => $parent ) );
	return is_wp_error( $created ) ? 0 : (int) $created['term_id'];
}

/** Copy a local image into the media library (keeps the source file untouched). */
function mw_import_image( string $path, int $parent, string $alt ): int {
	$bits = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( false === $bits ) {
		return 0;
	}
	$upload = wp_upload_bits( sanitize_file_name( basename( $path ) ), null, $bits );
	if ( ! empty( $upload['error'] ) ) {
		return 0;
	}
	$type = wp_check_filetype( $upload['file'] );
	$att  = wp_insert_attachment(
		array(
			'post_mime_type' => $type['type'] ? $type['type'] : 'image/jpeg',
			'post_title'     => $alt,
			'post_status'    => 'inherit',
		),
		$upload['file'],
		$parent
	);
	if ( is_wp_error( $att ) || ! $att ) {
		return 0;
	}
	wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $upload['file'] ) );
	update_post_meta( $att, '_wp_attachment_image_alt', $alt );
	return (int) $att;
}

/**
 * Cover first (agent/owner output), then the reference photos as the gallery.
 * Returns the gallery attachment ids (the cover is set as the thumbnail).
 */
function mw_import_images( array $info, string $dir, int $product_id ): array {
	$sku    = $info['sku'];
	$covers = array_merge(
		(array) ( glob( "$dir/$sku-cover-final.webp" ) ?: array() ),
		(array) ( glob( "$dir/$sku-cover.{png,jpg,jpeg,webp}", GLOB_BRACE ) ?: array() ),
		(array) ( glob( "$dir/*.webp" ) ?: array() ),
		(array) ( glob( "$dir/*.png" ) ?: array() )
	);
	$files  = array_values( array_unique( array_merge( array_slice( $covers, 0, 1 ), array_slice( (array) glob( "$dir/$sku-source-*.jpg" ), 0, 4 ) ) ) );

	$ids = array();
	foreach ( $files as $file ) {
		$id = mw_import_image( $file, $product_id, $info['name'] );
		if ( $id ) {
			$ids[] = $id;
		}
	}
	if ( $ids ) {
		set_post_thumbnail( $product_id, $ids[0] );
	}
	return array_slice( $ids, 1 );
}

$mw_report = array();
foreach ( (array) glob( AGENT_PRODUCTS . '/*/info.json' ) as $mw_file ) {
	$mw_dir  = dirname( $mw_file );
	$mw_info = json_decode( (string) file_get_contents( $mw_file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( ! is_array( $mw_info ) || empty( $mw_info['sku'] ) ) {
		continue;
	}
	$mw_sku = (string) $mw_info['sku'];
	if ( $mw_only && ! in_array( $mw_sku, $mw_only, true ) ) {
		continue;
	}

	$mw_existing = wc_get_product_id_by_sku( $mw_sku );
	$mw_product  = $mw_existing ? wc_get_product( $mw_existing ) : null;
	$mw_created  = ! $mw_product;
	if ( $mw_created ) {
		$mw_product = ! empty( $mw_info['variants'] ) ? new WC_Product_Variable() : new WC_Product_Simple();
	}

	$mw_parent_cat = mw_import_cat( (string) $mw_info['category'] );
	$mw_cat_ids    = array_filter(
		array(
			$mw_parent_cat,
			$mw_info['subcategory'] ? mw_import_cat( (string) $mw_info['subcategory'], $mw_parent_cat ) : 0,
		)
	);

	$mw_attrs = array();
	foreach ( array( 'ابعاد (سانتی‌متر)' => 'dimensions', 'جنس' => 'wood' ) as $mw_label => $mw_key ) {
		if ( empty( $mw_info[ $mw_key ] ) ) {
			continue;
		}
		$a = new WC_Product_Attribute();
		$a->set_name( $mw_label );
		$a->set_options( array( (string) $mw_info[ $mw_key ] ) );
		$a->set_visible( true );
		$mw_attrs[] = $a;
	}
	if ( ! empty( $mw_info['variants'] ) ) {
		$a = new WC_Product_Attribute();
		$a->set_name( 'سایز' );
		$a->set_options( array_column( $mw_info['variants'], 'label' ) );
		$a->set_visible( true );
		$a->set_variation( true );
		$mw_attrs[] = $a;
	}

	$mw_product->set_name( (string) $mw_info['name'] );
	// Explicit flag wins; otherwise drafts on create, and an existing product keeps
	// the status the owner gave it (never silently unpublish).
	$mw_target_status = $mw_status ? $mw_status : ( $mw_created ? 'draft' : null );
	if ( $mw_target_status ) {
		$mw_product->set_status( $mw_target_status );
	}
	$mw_product->set_sku( $mw_sku );
	// English slug (FR-1.9); never let WordPress build one from the Persian name.
	$mw_slug = \Woodshop\Core\Catalog\ProductSlugs::for_product( $mw_sku, (string) ( $mw_info['subcategory'] ?: $mw_info['category'] ) );
	if ( $mw_slug && ( $mw_created || ! \Woodshop\Core\Catalog\ProductSlugs::is_valid( urldecode( $mw_product->get_slug() ) ) ) ) {
		$mw_product->set_slug( $mw_slug );
	}
	$mw_product->set_category_ids( array_values( $mw_cat_ids ) );
	$mw_product->set_attributes( $mw_attrs );
	if ( $mw_created && empty( $mw_info['variants'] ) ) {
		$mw_product->set_regular_price( (string) (int) $mw_info['retail'] );
	}

	if ( $mw_dry ) {
		$mw_report[] = sprintf(
			'[dry] %s | %s | %s | status %s | %s | %d image(s)',
			$mw_sku,
			$mw_info['name'],
			$mw_created ? 'create' : 'update #' . $mw_existing,
			$mw_target_status ? $mw_target_status : 'unchanged',
			$mw_info['retail'] ? number_format( (int) $mw_info['retail'] ) . ' T' : 'no price',
			count( (array) glob( "$mw_dir/*.{webp,png,jpg,jpeg}", GLOB_BRACE ) )
		);
		continue;
	}

	$mw_id = $mw_product->save();
	update_post_meta( $mw_id, '_ws_supplier_codes', implode( ',', (array) $mw_info['supplier_codes'] ) );
	update_post_meta( $mw_id, '_mw_agent_sku', $mw_sku );

	// Sizes → one variation each, same SKUs as the agent (/ -S / -M / -L).
	$mw_variations = 0;
	foreach ( (array) ( $mw_info['variants'] ?? array() ) as $mw_v ) {
		$mw_var_id = wc_get_product_id_by_sku( (string) $mw_v['sku'] );
		$mw_var    = $mw_var_id ? wc_get_product( $mw_var_id ) : new WC_Product_Variation();
		$mw_var->set_parent_id( $mw_id );
		$mw_var->set_sku( (string) $mw_v['sku'] );
		$mw_var->set_regular_price( (string) (int) $mw_v['retail'] );
		$mw_var->set_attributes( array( 'سایز' => (string) $mw_v['label'] ) );
		$mw_var->save();
		++$mw_variations;
	}
	if ( $mw_variations ) {
		WC_Product_Variable::sync( $mw_id );
	}

	if ( ! get_post_thumbnail_id( $mw_id ) ) { // Owner replacements are never overwritten.
		$mw_gallery = mw_import_images( $mw_info, $mw_dir, $mw_id );
		if ( $mw_gallery ) {
			$mw_product = wc_get_product( $mw_id );
			$mw_product->set_gallery_image_ids( $mw_gallery );
			$mw_product->save();
		}
	}

	$mw_report[] = sprintf(
		'%s | %s | %s | %s #%d | %d variation(s) | price %s',
		$mw_sku,
		$mw_info['name'],
		$mw_created ? 'created' : 'updated',
		$mw_target_status ? $mw_target_status : get_post_status( $mw_id ),
		$mw_id,
		$mw_variations,
		$mw_info['retail'] ? number_format( (int) $mw_info['retail'] ) : '—'
	);
}

echo ( $mw_dry ? "[DRY RUN]\n" : '' ) . implode( "\n", $mw_report ) . "\n";
echo count( $mw_report ) . " product(s) processed.\n";
