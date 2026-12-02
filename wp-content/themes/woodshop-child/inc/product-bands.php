<?php
/**
 * Product bands (owner, 1405/09/08, after a reference design): a rounded band
 * with a side panel (title, short line, button, arrows; for offers a
 * countdown and a large «٪») and a sideways row of product cards (photo,
 * name, category, price, small add-to-cart button).
 * Used by [mw_bestsellers] and by [mw_offers] (inc/home-sections.php).
 *
 *   [mw_bestsellers title="" lead="" cat="wooden-mirrors" link="wooden-mirrors" link_text="" limit="8"]
 *
 * The countdown only appears when the products on sale have a real sale end
 * date in WooCommerce (no fake, resetting timer).
 *
 * @package woodshop-child
 */

defined( 'ABSPATH' ) || exit;

/**
 * Deepest category name of a product, without a trailing «چوبی».
 *
 * @param WC_Product $product Product.
 */
function mw_pcard_category( WC_Product $product ): string {
	$terms = get_the_terms( $product->get_id(), 'product_cat' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return '';
	}
	$pick  = null;
	$depth = -1;
	foreach ( $terms as $term ) {
		$d = count( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
		if ( $d > $depth ) {
			$pick  = $term;
			$depth = $d;
		}
	}
	return $pick ? trim( (string) preg_replace( '/\s*چوبی$/u', '', $pick->name ) ) : '';
}

/**
 * One product card.
 *
 * @param WC_Product $product    Product.
 * @param string     $price_html Price HTML (sale prices already inside).
 * @param int        $pct        Discount percent for the badge (0 = none).
 */
function mw_pcard( WC_Product $product, string $price_html, int $pct = 0 ): string {
	$link  = $product->get_permalink();
	$name  = $product->get_name();
	$badge = $pct > 0 ? '<span class="mw-pcard__badge">' . esc_html( mw_fa_digits( (string) $pct ) ) . '٪</span>' : '';
	if ( ! $product->is_in_stock() ) {
		$badge = '<span class="mw-pcard__badge mw-pcard__badge--oos">' . esc_html__( 'ناموجود', 'woodshop-child' ) . '</span>';
	} elseif ( 'onbackorder' === $product->get_stock_status() ) {
		$badge = '<span class="mw-pcard__badge mw-pcard__badge--pre">' . esc_html__( 'پیش‌سفارش', 'woodshop-child' ) . '</span>';
	}

	$add = '';
	if ( $product->is_type( 'simple' ) && $product->is_purchasable() && $product->is_in_stock() ) {
		$add = sprintf(
			'<a href="%1$s" data-quantity="1" data-product_id="%2$d" data-product_sku="%3$s" class="mw-pcard__add add_to_cart_button ajax_add_to_cart" rel="nofollow" aria-label="%4$s"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg><span>%5$s</span></a>',
			esc_url( $product->add_to_cart_url() ),
			$product->get_id(),
			esc_attr( $product->get_sku() ),
			/* translators: %s: product name */
			esc_attr( sprintf( __( 'افزودن «%s» به سبد', 'woodshop-child' ), $name ) ),
			esc_html__( 'افزودن', 'woodshop-child' )
		);
	} else {
		$add = sprintf( '<a href="%1$s" class="mw-pcard__add mw-pcard__add--view" aria-label="%2$s"><span>%3$s</span></a>', esc_url( $link ), esc_attr( $name ), esc_html__( 'دیدن', 'woodshop-child' ) );
	}

	return sprintf(
		'<li class="mw-pcard"><a class="mw-pcard__media" href="%1$s" tabindex="-1" aria-hidden="true">%2$s%3$s</a><div class="mw-pcard__body"><a class="mw-pcard__name" href="%1$s">%4$s</a><span class="mw-pcard__cat">%5$s</span><div class="mw-pcard__foot"><span class="mw-pcard__price">%6$s</span>%7$s</div></div></li>',
		esc_url( $link ),
		$product->get_image(
			'woocommerce_single',
			array(
				'class'   => 'mw-pcard__img',
				'alt'     => '',
				'loading' => 'lazy',
				'sizes'   => '(max-width: 849px) 58vw, 240px',
			)
		),
		$badge,
		esc_html( $name ),
		esc_html( mw_pcard_category( $product ) ),
		wp_kses_post( $price_html ),
		$add
	);
}

/**
 * The band around the cards.
 *
 * @param string $tone  'warm' or 'light'.
 * @param string $panel Panel HTML (escaped).
 * @param string $cards Card <li>s (escaped).
 * @param string $note  Optional note above the band (escaped).
 */
function mw_pband( string $tone, string $panel, string $cards, string $note = '' ): string {
	$chev = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="%s"/></svg>';
	$nav  = sprintf(
		'<div class="mw-pband__nav"><button type="button" class="mw-pband__btn" data-dir="prev" aria-label="%1$s">%3$s</button><button type="button" class="mw-pband__btn" data-dir="next" aria-label="%2$s">%4$s</button></div>',
		esc_attr__( 'قبلی', 'woodshop-child' ),
		esc_attr__( 'بعدی', 'woodshop-child' ),
		sprintf( $chev, 'm9 18 6-6-6-6' ),
		sprintf( $chev, 'm15 18-6-6 6-6' )
	);
	return sprintf(
		'<div class="container">%1$s<div class="mw-pband mw-pband--%2$s" data-mw-pband><div class="mw-pband__panel">%3$s%4$s</div><div class="mw-pband__rail"><ul class="mw-pband__track">%5$s</ul></div></div></div>',
		$note,
		esc_attr( $tone ),
		$panel,
		$nav,
		$cards
	);
}

/**
 * Countdown to a real sale end, or ''.
 *
 * @param int $until Unix time.
 */
function mw_pband_timer( int $until ): string {
	if ( $until <= time() ) {
		return '';
	}
	return sprintf(
		'<div class="mw-pband__timer" data-until="%1$d" aria-label="%2$s"><span data-u="d">۰</span><i>:</i><span data-u="h">۰۰</span><i>:</i><span data-u="m">۰۰</span><i>:</i><span data-u="s">۰۰</span></div><div class="mw-pband__timer-labels" aria-hidden="true"><span>%3$s</span><span>%4$s</span><span>%5$s</span><span>%6$s</span></div>',
		$until,
		esc_attr__( 'زمان باقی‌مانده تا پایان تخفیف', 'woodshop-child' ),
		esc_html__( 'روز', 'woodshop-child' ),
		esc_html__( 'ساعت', 'woodshop-child' ),
		esc_html__( 'دقیقه', 'woodshop-child' ),
		esc_html__( 'ثانیه', 'woodshop-child' )
	);
}

/**
 * [mw_bestsellers]: the best-selling products of a category in a warm band.
 *
 * @param array|string $atts Attributes.
 */
function mw_bestsellers_shortcode( $atts ): string {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return '';
	}
	$atts = shortcode_atts(
		array(
			'title'     => __( 'آینه‌های منتخب', 'woodshop-child' ),
			'lead'      => __( 'چند آینه‌ی منتخب که پیشنهاد می‌کنیم از آن‌ها شروع کنید', 'woodshop-child' ),
			'cat'       => 'wooden-mirrors',
			'link'      => 'wooden-mirrors',
			'link_text' => __( 'همه‌ی آینه‌ها', 'woodshop-child' ),
			'limit'     => 8,
			'tone'      => 'plain',
			'ids'       => '', // Product IDs shown first, in this order (e.g. the ones with clean photos).
		),
		$atts,
		'mw_bestsellers'
	);
	$args = array(
		'status'     => 'publish',
		'visibility' => 'catalog',
		'limit'      => max( 2, min( 12, (int) $atts['limit'] ) ),
		'orderby'    => array(
			'meta_value_num' => 'DESC',
			'date'           => 'DESC',
		),
		'meta_key'   => 'total_sales', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small catalogue, front page only.
	);
	if ( '' !== $atts['cat'] ) {
		$args['category'] = array( sanitize_title( $atts['cat'] ) );
	}
	$pinned = array_values( array_filter( array_map( 'absint', explode( ',', (string) $atts['ids'] ) ) ) );
	if ( $pinned ) {
		$args['exclude'] = $pinned;
	}
	$products = wc_get_products( $args );
	// In-stock products first.
	usort( $products, static fn( $a, $b ) => (int) $b->is_in_stock() <=> (int) $a->is_in_stock() );
	// Pinned products lead, in the given order, when published and in stock.
	$lead = array();
	foreach ( $pinned as $id ) {
		$p = wc_get_product( $id );
		if ( $p && 'publish' === $p->get_status() && $p->is_in_stock() ) {
			$lead[] = $p;
		}
	}
	$products = array_slice( array_merge( $lead, $products ), 0, max( 2, min( 12, (int) $atts['limit'] ) ) );
	if ( ! $products ) {
		return '';
	}

	$cards = '';
	foreach ( $products as $product ) {
		$cards .= mw_pcard( $product, $product->get_price_html() );
	}
	$link = mw_home_link( (string) $atts['link'] );
	if ( 'plain' === $atts['tone'] ) {
		// On the page background under the mirrors intro: a heading row like before.
		$panel = sprintf(
			'<div class="mw-pband__head"><h3 class="mw-pband__title">%1$s</h3>%2$s</div>%3$s',
			esc_html( $atts['title'] ),
			'' !== $atts['lead'] ? sprintf( '<p class="mw-pband__lead">%s</p>', esc_html( $atts['lead'] ) ) : '',
			$link ? sprintf( '<a class="mw-pband__link" href="%1$s">%2$s</a>', esc_url( $link ), esc_html( $atts['link_text'] ) ) : ''
		);
		return mw_pband( 'plain', $panel, $cards );
	}
	$panel = sprintf(
		'<h2 class="mw-pband__title">%1$s</h2><p class="mw-pband__lead">%2$s</p>%3$s',
		esc_html( $atts['title'] ),
		esc_html( $atts['lead'] ),
		$link ? sprintf( '<a class="mw-pband__cta" href="%1$s">%2$s<span aria-hidden="true">←</span></a>', esc_url( $link ), esc_html( $atts['link_text'] ) ) : ''
	);
	return mw_pband( 'warm', $panel, $cards );
}
add_shortcode( 'mw_bestsellers', 'mw_bestsellers_shortcode' );

/**
 * Top-level categories of a product.
 *
 * @param WC_Product $product Product.
 * @return array<string, string> slug => name.
 */
function mw_top_cats( WC_Product $product ): array {
	$out   = array();
	$terms = get_the_terms( $product->get_id(), 'product_cat' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return $out;
	}
	foreach ( $terms as $term ) {
		$anc = get_ancestors( $term->term_id, 'product_cat', 'taxonomy' );
		$top = $anc ? get_term( (int) end( $anc ), 'product_cat' ) : $term;
		if ( $top instanceof WP_Term && 'uncategorized' !== $top->slug ) {
			$out[ $top->slug ] = $top->name;
		}
	}
	return $out;
}

/**
 * [mw_newin]: the newest products (owner, round 12; layout after Tikamoon
 * «Our worlds»): a warm band with a centred title, category pills («همه» +
 * the categories of the newest products) and a row of cards. A product shows
 * up here as soon as it is published.
 *
 *   [mw_newin title="" lead="" limit="24"]
 *
 * @param array|string $atts Attributes.
 */
function mw_newin_shortcode( $atts ): string {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return '';
	}
	$atts     = shortcode_atts(
		array(
			'title' => __( 'تازه‌های مهرآچوب', 'woodshop-child' ),
			'lead'  => __( 'جدیدترین محصولات هر دسته', 'woodshop-child' ),
			'limit' => 24,
		),
		$atts,
		'mw_newin'
	);
	$products = wc_get_products(
		array(
			'status'     => 'publish',
			'visibility' => 'catalog',
			'limit'      => 120,
			// Last changed first (owner 1405/09/11): products that just got new photos count as new.
			'orderby'    => 'modified',
			'order'      => 'DESC',
		)
	);
	// At most 6 per top category, so every category keeps its tab (owner 1405/09/11).
	$limit = max( 4, min( 40, (int) $atts['limit'] ) );
	$per   = array();
	$keep  = array();
	foreach ( $products as $product ) {
		$first = (string) array_key_first( mw_top_cats( $product ) );
		$per[ $first ] = ( $per[ $first ] ?? 0 ) + 1;
		if ( $per[ $first ] <= 6 ) {
			$keep[] = $product;
		}
		if ( count( $keep ) >= $limit ) {
			break;
		}
	}
	$products = $keep;
	if ( ! $products ) {
		return '';
	}

	$tabs  = array();
	$cards = '';
	foreach ( $products as $product ) {
		$cats = mw_top_cats( $product );
		foreach ( $cats as $slug => $name ) {
			if ( ! isset( $tabs[ $slug ] ) ) {
				$tabs[ $slug ] = trim( (string) preg_replace( '/\s*چوبی$/u', '', $name ) );
			}
		}
		$card   = mw_pcard( $product, $product->get_price_html() );
		$cards .= (string) preg_replace( '/^<li class="mw-pcard"/', '<li class="mw-pcard" data-cats="' . esc_attr( implode( ' ', array_keys( $cats ) ) ) . '"', $card, 1 );
	}

	$pills = '';
	if ( count( $tabs ) > 1 ) {
		$pills = sprintf( '<button type="button" class="mw-newin__tab is-on" data-cat="" aria-pressed="true">%s</button>', esc_html__( 'همه', 'woodshop-child' ) );
		foreach ( $tabs as $slug => $name ) {
			$pills .= sprintf( '<button type="button" class="mw-newin__tab" data-cat="%1$s" aria-pressed="false">%2$s</button>', esc_attr( $slug ), esc_html( $name ) );
		}
		$pills = '<div class="mw-newin__tabs" role="group" aria-label="' . esc_attr__( 'دسته‌ها', 'woodshop-child' ) . '">' . $pills . '</div>';
	}

	$chev = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="%s"/></svg>';
	return sprintf(
		'<div class="container"><div class="mw-newin" data-mw-pband data-mw-newin><header class="mw-newin__head"><h2 class="mw-newin__title">%1$s</h2>%2$s</header>%3$s<div class="mw-newin__body"><button type="button" class="mw-pband__btn mw-newin__arrow" data-dir="prev" aria-label="%4$s">%5$s</button><div class="mw-pband__rail"><ul class="mw-pband__track">%6$s</ul></div><button type="button" class="mw-pband__btn mw-newin__arrow" data-dir="next" aria-label="%7$s">%8$s</button></div><a class="mw-newin__cta" href="%9$s">%10$s<span aria-hidden="true">←</span></a></div></div>',
		esc_html( $atts['title'] ),
		'' !== $atts['lead'] ? '<p class="mw-newin__lead">' . esc_html( $atts['lead'] ) . '</p>' : '',
		$pills,
		esc_attr__( 'قبلی', 'woodshop-child' ),
		sprintf( $chev, 'm9 18 6-6-6-6' ),
		$cards,
		esc_attr__( 'بعدی', 'woodshop-child' ),
		sprintf( $chev, 'm15 18-6-6 6-6' ),
		esc_url( home_url( '/shop/?orderby=date' ) ),
		esc_html__( 'همه‌ی محصولات تازه', 'woodshop-child' )
	);
}
add_shortcode( 'mw_newin', 'mw_newin_shortcode' );

/** Zoom icon on the reel product cards, like Walnut Addicted's: the card opens the product (owner 1405/09/11). */
function mw_reel_bag_icon(): string {
	return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" focusable="false"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m20 20-4.6-4.6M10.5 7.8v5.4M7.8 10.5h5.4"/></svg>';
}

/**
 * Walnut Addicted cards for [mw_reels] (owner, round 12e; 1405/09/10: we
 * resell these pieces): 480p copies of their videos hosted here for speed,
 * each card linking to the piece on walnutaddicted.com. ref="0" switches
 * back to the site's own reels.
 */
function mw_reels_ref_cards(): string {
	$shop = 'https://walnutaddicted.com/products/';
	// Video, poster and thumbnail attachments: the 480p copies saved to this
	// site for speed (owner 1405/09/10, we resell these pieces).
	$items = array(
		array( 537, 538, 539, 'wobbling-guy-wooden-car-diffuser', 'Wobbling Guy Wooden Car Diffuser', '$30.95' ),
		array( 540, 541, 542, 'minimalist-walnut-phone-stand', 'Standly Minimalist Walnut Phone Stand', '$14.95' ),
		array( 543, 544, 545, 'aurelo-premium-solid-wood-headphone-stand', 'Aurelo Solid Wood Headphone Stand', '$114.95' ),
		array( 546, 547, 548, 'handcrafted-cat-shaped-black-walnut-photo-frame-for-kids-pets', 'Kitty Walnut Photo Frame', '$59.95' ),
	);
	$cards = '';
	foreach ( $items as $item ) {
		$video = wp_get_attachment_url( $item[0] );
		if ( ! $video ) {
			continue;
		}
		$poster = wp_get_attachment_image_url( $item[1], 'medium_large' );
		$thumb  = wp_get_attachment_image_url( $item[2], 'thumbnail' );
		$link   = $shop . $item[3];
		$cards .= sprintf(
			'<li class="mw-reel mw-reel--ref"><a class="mw-reel__media" href="%1$s" target="_blank" rel="noopener noreferrer nofollow" tabindex="-1" aria-hidden="true"><video class="mw-reel__video" muted loop playsinline preload="none"%2$s><source src="%3$s" type="video/mp4"></video></a><a class="mw-reel__prod" href="%1$s" target="_blank" rel="noopener noreferrer nofollow"><span class="mw-reel__thumb mw-reel__thumb--bg" style="background-image:url(%4$s)" aria-hidden="true"></span><span class="mw-reel__info"><span class="mw-reel__name" dir="ltr">%5$s</span><span class="mw-reel__price"><bdi dir="ltr" class="ws-latin">%6$s</bdi> · %7$s</span></span><span class="mw-reel__go" aria-hidden="true">%8$s</span></a></li>',
			esc_url( $link ),
			$poster ? ' poster="' . esc_url( $poster ) . '"' : '',
			esc_url( $video ),
			esc_url( (string) $thumb ),
			esc_html( $item[4] ),
			esc_html( $item[5] ),
			esc_html__( 'Walnut Addicted', 'woodshop-child' ),
			mw_reel_bag_icon()
		);
	}
	return $cards;
}

/**
 * [mw_reels]: «جزئیات کوچک» (owner, round 12; after a reference): four short
 * looping videos, each with its product underneath. No section background.
 * The sample videos are from Pexels (free licence).
 *
 *   [mw_reels eyebrow="" title="" items="video_id:poster_id:product_id;…"]
 *
 * @param array|string $atts Attributes.
 */
function mw_reels_shortcode( $atts ): string {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return '';
	}
	$atts  = shortcode_atts(
		array(
			'eyebrow' => __( 'از نزدیک', 'woodshop-child' ),
			'title'   => __( 'همان‌طور که به دستتان می‌رسد', 'woodshop-child' ),
			'lead'    => __( 'از نزدیک ببینید، بعد سفارش دهید.', 'woodshop-child' ),
			'items'   => '474:475:433;476:477:450;478:479:395;480:481:423',
			'link'    => '/shop/',
			'ref'     => '1',
		),
		$atts,
		'mw_reels'
	);
	// ref="1": everyone (pre-launch demo, owner 1405/09/09); "admin": shop managers only.
	$ref   = '1' === (string) $atts['ref'] || ( 'admin' === (string) $atts['ref'] && current_user_can( 'manage_woocommerce' ) );
	$cards = $ref ? mw_reels_ref_cards() : '';
	foreach ( $ref ? array() : array_filter( array_map( 'trim', explode( ';', (string) $atts['items'] ) ) ) as $item ) {
		$parts   = array_map( 'intval', preg_split( '/[:|]/', $item ) );
		$video   = wp_get_attachment_url( $parts[0] ?? 0 );
		$poster  = wp_get_attachment_image_url( $parts[1] ?? 0, 'medium_large' );
		$product = wc_get_product( $parts[2] ?? 0 );
		if ( ! $video || ! $product || 'publish' !== $product->get_status() ) {
			continue;
		}
		$link   = $product->get_permalink();
		$cards .= sprintf(
			'<li class="mw-reel"><a class="mw-reel__media" href="%1$s" tabindex="-1" aria-hidden="true"><video class="mw-reel__video" muted loop playsinline preload="none"%2$s><source src="%3$s" type="video/mp4"></video></a><a class="mw-reel__prod" href="%1$s">%4$s<span class="mw-reel__info"><span class="mw-reel__name">%5$s</span><span class="mw-reel__price">%6$s</span></span><span class="mw-reel__go" aria-hidden="true">%7$s</span></a></li>',
			esc_url( $link ),
			$poster ? ' poster="' . esc_url( $poster ) . '"' : '',
			esc_url( $video ),
			$product->get_image(
				'thumbnail',
				array(
					'class'   => 'mw-reel__thumb',
					'alt'     => '',
					'loading' => 'lazy',
				)
			),
			esc_html( $product->get_name() ),
			wp_kses_post( $product->get_price_html() ),
			mw_reel_bag_icon()
		);
	}
	if ( '' === $cards ) {
		return '';
	}
	$link = mw_home_link( (string) $atts['link'] );
	return sprintf(
		'<div class="container mw-reels-wrap"><header class="mw-reels__head"><span class="mw-reels__eyebrow">%1$s</span><h2 class="mw-reels__title">%2$s</h2>%5$s</header><div class="mw-reels__rail"><ul class="mw-reels">%3$s</ul></div>%4$s</div>',
		esc_html( $atts['eyebrow'] ),
		esc_html( $atts['title'] ),
		$cards,
		$link ? sprintf( '<div class="mw-reels__more"><a class="mw-reels__cta" href="%1$s">%2$s</a></div>', esc_url( $link ), esc_html__( 'دیدن همه‌ی محصولات', 'woodshop-child' ) ) : '',
		'' !== $atts['lead'] ? sprintf( '<p class="mw-reels__lead">%s</p>', esc_html( $atts['lead'] ) ) : ''
	);
}
add_shortcode( 'mw_reels', 'mw_reels_shortcode' );
