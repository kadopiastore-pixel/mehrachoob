<?php
/**
 * WooCommerce REST for the agent: products are created as DRAFTS with the
 * deterministic retail price; only a human admin's approval in the Telegram
 * group publishes them (bot.php). Cost / wholesale prices are never sent.
 */

declare( strict_types=1 );

// Pure class shared with woodshop-core (English product slugs).
require_once dirname( __DIR__ ) . '/wp-content/plugins/woodshop-core/src/Catalog/ProductSlugs.php';

function wc_ready(): bool {
	$env = agent_env();
	return '' !== ( $env['WC_API_USER'] ?? '' ) && '' !== ( $env['WC_API_APP_PASSWORD'] ?? '' );
}

function wc_site(): string {
	return rtrim( agent_env()['WC_SITE_URL'] ?? 'https://mehrachoob.com', '/' );
}

function wc_request( string $method, string $path, $body = null, array $headers = array(), ?array $multipart = null ): array {
	$env  = agent_env();
	$auth = 'Authorization: Basic ' . base64_encode( $env['WC_API_USER'] . ':' . str_replace( ' ', '', $env['WC_API_APP_PASSWORD'] ) );
	$r    = agent_http( $method, wc_site() . $path, is_array( $body ) ? json_encode( $body, JSON_UNESCAPED_UNICODE ) : $body, array_merge( array( $auth ), $headers ), 180, $multipart );
	$j    = json_decode( $r['body'], true );
	if ( $r['code'] >= 300 || 0 === $r['code'] ) {
		throw new RuntimeException( "$method $path HTTP {$r['code']}: " . ( $j['message'] ?? ( $r['error'] ?: substr( $r['body'], 0, 200 ) ) ) );
	}
	return is_array( $j ) ? $j : array();
}

function wc_media( string $path, string $alt ): int {
	$name = basename( $path );
	$mime = str_ends_with( $name, '.webp' ) ? 'image/webp' : 'image/jpeg';
	$m    = wc_request(
		'POST',
		'/wp-json/wp/v2/media',
		(string) file_get_contents( $path ),
		array( "Content-Type: $mime", 'Content-Disposition: attachment; filename="' . $name . '"' )
	);
	wc_request( 'POST', '/wp-json/wp/v2/media/' . $m['id'], array( 'alt_text' => $alt ), array( 'Content-Type: application/json' ) );
	return (int) $m['id'];
}

function wc_category_id( string $slug, string $parent_slug = '' ): int {
	$found = wc_request( 'GET', '/wp-json/wc/v3/products/categories?slug=' . rawurlencode( $slug ) );
	if ( $found ) {
		return (int) $found[0]['id'];
	}
	$parent = $parent_slug ? wc_category_id( $parent_slug ) : 0;
	$new    = wc_request( 'POST', '/wp-json/wc/v3/products/categories', array( 'name' => CATEGORY_NAMES[ $slug ] ?? $slug, 'slug' => $slug, 'parent' => $parent ), array( 'Content-Type: application/json' ) );
	return (int) $new['id'];
}

/** Create the product as a draft. Returns the WooCommerce product id. */
function wc_upload_product( array $info, string $cover_webp, array $sources ): int {
	$images = array( array( 'id' => wc_media( $cover_webp, $info['name'] ) ) );
	foreach ( $sources as $s ) {
		$images[] = array( 'id' => wc_media( $s, $info['name'] ) );
	}
	$cats  = wc_categories( $info );
	$attrs = wc_attributes( $info );
	$product = array(
		'name'       => $info['name'],
		'status'     => 'draft', // Published only after an admin approves in Telegram.
		'sku'        => $info['sku'],
		'slug'       => (string) \Woodshop\Core\Catalog\ProductSlugs::for_product( $info['sku'], (string) ( $info['subcategory'] ?: $info['category'] ) ), // English slug (FR-1.9).
		'short_description' => short_description( $info ), // Required (owner 1405/09/09).
		'categories' => $cats,
		'images'     => $images,
		'meta_data'  => array( array( 'key' => '_ws_supplier_codes', 'value' => implode( ',', $info['supplier_codes'] ) ) ),
	);
	if ( $info['variants'] ) {
		$product['type']       = 'variable';
		$product['attributes'] = $attrs;
		$p                     = wc_request( 'POST', '/wp-json/wc/v3/products', $product, array( 'Content-Type: application/json' ) );
		foreach ( $info['variants'] as $v ) {
			wc_request(
				'POST',
				"/wp-json/wc/v3/products/{$p['id']}/variations",
				array(
					'sku'           => $v['sku'],
					'regular_price' => (string) $v['retail'],
					'attributes'    => array( array( 'name' => 'سایز', 'option' => $v['label'] ) ),
				),
				array( 'Content-Type: application/json' )
			);
		}
	} else {
		$product['type']          = 'simple';
		$product['regular_price'] = (string) $info['retail'];
		$product['attributes']    = $attrs;
		$p                        = wc_request( 'POST', '/wp-json/wc/v3/products', $product, array( 'Content-Type: application/json' ) );
	}
	return (int) $p['id'];
}

/** Draft → published. Returns the public product URL. */
function wc_publish( int $id ): string {
	$p = wc_request( 'PUT', "/wp-json/wc/v3/products/$id", array( 'status' => 'publish' ), array( 'Content-Type: application/json' ) );
	return (string) ( $p['permalink'] ?? wc_site() . "/?p=$id" );
}

function wc_categories( array $info ): array {
	$cats = array( array( 'id' => wc_category_id( $info['category'] ) ) );
	if ( $info['subcategory'] ) {
		$cats[] = array( 'id' => wc_category_id( $info['subcategory'], $info['category'] ) );
	}
	return $cats;
}

/** Visible product attributes (and the size attribute for variations). */
function wc_attributes( array $info ): array {
	$attrs = array();
	if ( $info['dimensions'] ) {
		$attrs[] = array( 'name' => 'ابعاد (سانتی‌متر)', 'options' => array( $info['dimensions'] ), 'visible' => true );
	}
	if ( $info['wood'] ) {
		$attrs[] = array( 'name' => 'جنس', 'options' => array( $info['wood'] ), 'visible' => true );
	}
	if ( $info['variants'] ) {
		$attrs[] = array( 'name' => 'سایز', 'options' => array_column( $info['variants'], 'label' ), 'visible' => true, 'variation' => true );
	}
	return $attrs;
}

/** Push an admin's edit (name, price, specs, category) to an already uploaded product. */
function wc_update_product( array $info ): void {
	$id      = (int) $info['wc_id'];
	$product = array(
		'name'       => $info['name'],
		'short_description' => short_description( $info ),
		'categories' => wc_categories( $info ),
		'attributes' => wc_attributes( $info ),
	);
	if ( ! $info['variants'] ) {
		$product['regular_price'] = (string) $info['retail'];
	}
	wc_request( 'PUT', "/wp-json/wc/v3/products/$id", $product, array( 'Content-Type: application/json' ) );
	if ( $info['variants'] ) {
		$by_sku = array_column( $info['variants'], null, 'sku' );
		foreach ( wc_request( 'GET', "/wp-json/wc/v3/products/$id/variations?per_page=100" ) as $v ) {
			if ( isset( $by_sku[ $v['sku'] ] ) ) {
				wc_request(
					'PUT',
					"/wp-json/wc/v3/products/$id/variations/{$v['id']}",
					array( 'regular_price' => (string) $by_sku[ $v['sku'] ]['retail'], 'attributes' => array( array( 'name' => 'سایز', 'option' => $by_sku[ $v['sku'] ]['label'] ) ) ),
					array( 'Content-Type: application/json' )
				);
			}
		}
	}
}
