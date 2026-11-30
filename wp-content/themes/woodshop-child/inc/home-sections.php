<?php
/**
 * Homepage sections after "دنیای مهرآچوب" (owner, 1405/09/07): bright, sharp
 * lifestyle photos on white, cream only behind two sections. All three
 * shortcodes take attachment IDs and category slugs, so an admin can swap
 * photos and links in UX Builder without code.
 *
 *   [mw_split img="12" media="6" ratio="4/5" arch="1" reverse="0"
 *             eyebrow="" title="" link="/shop/" link_text=""]text[/mw_split]
 *       Photo beside text on the 12-column grid. "arch" puts the photo in the
 *       brand book's mirror arch (one or two per page).
 *   [mw_tiles title="" lead="" items="ID|label|cat-slug;ID|label|cat-slug;…"]
 *       Four equal studio tiles, two by two (khayawoodware.com collections):
 *       the photo zooms a little and the name underlines on hover.
 *   [mw_trust]
 *       Four short promises with line icons, placed just above the footer.
 *   [mw_spaces title="" lead="" items="ID|label|cat-slug|line;…"]
 *       A list of spaces; hovering one shows its photo (nkuku "Shop by room").
 *   [mw_band img="12" eyebrow="" title="" link="" link_text=""]text[/mw_band]
 *       Full-width photo with text on its start side, between two sections.
 *   [mw_chips cats="slug,slug"]
 *       Category names as small links, for use inside [mw_split].
 *
 * @package woodshop-child
 */

defined( 'ABSPATH' ) || exit;

/**
 * Link for a product category slug, or a plain URL as given.
 *
 * @param string $target Category slug or URL.
 * @return string
 */
function mw_home_link( string $target ): string {
	$target = trim( $target );
	if ( '' === $target ) {
		return '';
	}
	if ( str_starts_with( $target, '/' ) || str_starts_with( $target, 'http' ) ) {
		return $target;
	}
	$link = get_term_link( sanitize_title( $target ), 'product_cat' );
	return is_wp_error( $link ) ? '' : $link;
}

/**
 * Rows whose link is an empty product category are left out (only
 * categories with products are shown, owner 1405/09/06).
 *
 * @param array<int, array<int, string>> $rows Rows; index 2 is the link target.
 * @return array<int, array<int, string>>
 */
function mw_home_rows_with_products( array $rows ): array {
	if ( ! MW_HOME_HIDE_EMPTY ) {
		return $rows;
	}
	return array_values(
		array_filter(
			$rows,
			static function ( $row ) {
				$target = trim( (string) ( $row[2] ?? '' ) );
				if ( '' === $target || str_starts_with( $target, 'http' ) || ( str_starts_with( $target, '/' ) && ! str_contains( $target, '/product-category/' ) ) ) {
					return true;
				}
				$slug = str_contains( $target, '/product-category/' ) ? basename( untrailingslashit( $target ) ) : $target;
				return mw_cat_has_products( sanitize_title( rawurldecode( $slug ) ) );
			}
		)
	);
}

/**
 * Parse "a|b|c;a|b|c" into rows of trimmed fields.
 *
 * @param string $items Raw attribute.
 * @return array<int, array<int, string>>
 */
function mw_home_items( string $items ): array {
	$rows = array();
	foreach ( explode( ';', $items ) as $row ) {
		$row = trim( $row );
		if ( '' !== $row ) {
			$rows[] = array_map( 'trim', explode( '|', $row ) );
		}
	}
	return $rows;
}

/**
 * Section heading with the brand sign (three diamonds) under it.
 *
 * @param string $title Title.
 * @param string $lead  Optional line under the title.
 * @return string
 */
function mw_home_head( string $title, string $lead = '' ): string {
	if ( '' === $title ) {
		return '';
	}
	return sprintf(
		'<header class="mw-head"><h2 class="mw-head__title">%1$s</h2>%2$s</header>',
		esc_html( $title ),
		'' !== $lead ? '<p class="mw-head__lead">' . esc_html( $lead ) . '</p>' : ''
	);
}

/**
 * [mw_split]: photo beside text.
 *
 * @param array|string $atts    Attributes.
 * @param string|null  $content Text (may hold other shortcodes).
 * @return string
 */
function mw_split_shortcode( $atts, $content = null ): string {
	$atts = shortcode_atts(
		array(
			'img'       => 0,
			'media'     => 6,
			'ratio'     => '4/5',
			'arch'      => '0',
			'reverse'   => '0',
			'eyebrow'   => '',
			'title'     => '',
			'link'      => '',
			'link_text' => '',
			'alt'       => '',
		),
		$atts,
		'mw_split'
	);

	$media = max( 5, min( 7, (int) $atts['media'] ) );
	$ratio = preg_match( '#^\d+\s*/\s*\d+$#', (string) $atts['ratio'] ) ? $atts['ratio'] : '4/5';
	$img   = wp_get_attachment_image(
		(int) $atts['img'],
		'large',
		false,
		array(
			'class'   => 'mw-split__img',
			'loading' => 'lazy',
			'sizes'   => '(max-width: 849px) 92vw, ' . ( $media * 8 ) . 'vw',
			'alt'     => (string) $atts['alt'],
		)
	);

	$classes  = 'container mw-split mw-split--m' . $media;
	$classes .= '1' === (string) $atts['arch'] ? ' mw-split--arch' : '';
	$classes .= '1' === (string) $atts['reverse'] ? ' mw-split--rev' : '';

	if ( ! mw_home_rows_with_products( array( array( '', '', (string) $atts['link'] ) ) ) ) {
		return '<span class="mw-empty-section" hidden></span>'; // Its category has no products yet.
	}
	$link = mw_home_link( (string) $atts['link'] );
	$btn  = $link && $atts['link_text'] ? sprintf( '<a class="mw-btn" href="%1$s">%2$s</a>', esc_url( $link ), esc_html( $atts['link_text'] ) ) : '';

	return sprintf(
		'<div class="%1$s"><figure class="mw-split__media" style="--mw-ratio:%2$s">%3$s</figure><div class="mw-split__body">%4$s%5$s<div class="mw-split__text">%6$s</div>%7$s</div></div>',
		esc_attr( $classes ),
		esc_attr( $ratio ),
		$img,
		$atts['eyebrow'] ? '<span class="mw-split__eyebrow">' . esc_html( $atts['eyebrow'] ) . '</span>' : '',
		$atts['title'] ? '<h2 class="mw-split__title">' . esc_html( $atts['title'] ) . '</h2>' : '',
		wpautop( do_shortcode( shortcode_unautop( (string) $content ) ) ),
		$btn
	);
}
add_shortcode( 'mw_split', 'mw_split_shortcode' );

/**
 * [mw_band]: a full-width photo with a short text over its start side; works
 * as a divider between two light sections (owner, 1405/09/07: coffee corner).
 *
 *   [mw_band img="12" eyebrow="" title="" link="cat-slug" link_text="" tone="light"]text[/mw_band]
 *   tone="light": dark text straight on a bright, empty part of the photo.
 *   The text may hold [mw_chips] for sub-category links.
 *
 * @param array|string $atts    Attributes.
 * @param string|null  $content Text.
 * @return string
 */
function mw_band_shortcode( $atts, $content = null ): string {
	$atts = shortcode_atts(
		array(
			'img'       => 0,
			'eyebrow'   => '',
			'title'     => '',
			'link'      => '',
			'link_text' => '',
			'alt'       => '',
			'tone'      => 'dark',
		),
		$atts,
		'mw_band'
	);
	$img  = wp_get_attachment_image(
		(int) $atts['img'],
		'full',
		false,
		array(
			'class'   => 'mw-band__img',
			'loading' => 'lazy',
			'sizes'   => '100vw',
			'alt'     => (string) $atts['alt'],
		)
	);
	if ( ! mw_home_rows_with_products( array( array( '', '', (string) $atts['link'] ) ) ) ) {
		return '<span class="mw-empty-section" hidden></span>'; // Its category has no products yet.
	}
	$link = mw_home_link( (string) $atts['link'] );
	$btn  = $link && $atts['link_text'] ? sprintf( '<a class="mw-btn mw-btn--light" href="%1$s">%2$s</a>', esc_url( $link ), esc_html( $atts['link_text'] ) ) : '';

	return sprintf(
		'<div class="mw-band%6$s">%1$s<div class="container mw-band__inner"><div class="mw-band__body">%2$s%3$s%4$s%5$s</div></div></div>',
		$img,
		$atts['eyebrow'] ? '<span class="mw-band__eyebrow">' . esc_html( $atts['eyebrow'] ) . '</span>' : '',
		$atts['title'] ? '<h2 class="mw-band__title">' . esc_html( $atts['title'] ) . '</h2>' : '',
		trim( (string) $content ) ? '<div class="mw-band__text">' . wpautop( do_shortcode( shortcode_unautop( (string) $content ) ) ) . '</div>' : '',
		$btn,
		'light' === $atts['tone'] ? ' mw-band--light' : ''
	);
}
add_shortcode( 'mw_band', 'mw_band_shortcode' );

/**
 * [mw_tiles]: four editorial tiles.
 *
 * @param array|string $atts Attributes.
 * @return string
 */
function mw_tiles_shortcode( $atts ): string {
	$atts  = shortcode_atts(
		array(
			'title' => '',
			'lead'  => '',
			'items' => '',
		),
		$atts,
		'mw_tiles'
	);
	$tiles = '';
	$rows  = array_slice( mw_home_rows_with_products( mw_home_items( (string) $atts['items'] ) ), 0, 4 );
	if ( ! $rows ) {
		return '<span class="mw-empty-section" hidden></span>';
	}
	foreach ( $rows as $i => $row ) {
		$link   = mw_home_link( $row[2] ?? '' );
		$img    = wp_get_attachment_image(
			(int) $row[0],
			'large',
			false,
			array(
				'class'   => 'mw-tile__img',
				'loading' => 'lazy',
				'sizes'   => '(max-width: 849px) 92vw, 46vw',
				'alt'     => '',
			)
		);
		$tiles .= sprintf(
			'<a class="mw-tile mw-tile--%1$d" href="%2$s"><span class="mw-tile__media">%3$s</span><span class="mw-tile__name"><span>%4$s</span></span></a>',
			$i + 1,
			esc_url( $link ? $link : '#' ),
			$img,
			esc_html( $row[1] ?? '' )
		);
	}
	return '<div class="container mw-tiles-wrap">' . mw_home_head( (string) $atts['title'], (string) $atts['lead'] ) . '<div class="mw-tiles">' . $tiles . '</div></div>';
}
add_shortcode( 'mw_tiles', 'mw_tiles_shortcode' );

/**
 * [mw_spaces]: list of spaces beside one large photo.
 *
 * @param array|string $atts Attributes.
 * @return string
 */
function mw_spaces_shortcode( $atts ): string {
	$atts   = shortcode_atts(
		array(
			'title' => '',
			'lead'  => '',
			'items' => '',
		),
		$atts,
		'mw_spaces'
	);
	$links  = '';
	$photos = '';
	$rows   = mw_home_rows_with_products( mw_home_items( (string) $atts['items'] ) );
	if ( count( $rows ) < 2 ) {
		return '<span class="mw-empty-section" hidden></span>';
	}
	foreach ( $rows as $i => $row ) {
		$id   = (int) $row[0];
		$link = mw_home_link( $row[2] ?? '' );
		$args = array(
			'loading' => 'lazy',
			'alt'     => '',
		);

		$photos .= wp_get_attachment_image(
			$id,
			'large',
			false,
			$args + array(
				'class'  => 'mw-spaces__img' . ( 0 === $i ? ' is-on' : '' ),
				'sizes'  => '(max-width: 849px) 94vw, 62vw',
				'data-i' => $i,
			)
		);
		$links  .= sprintf(
			'<li><a class="mw-space%1$s" href="%2$s" data-i="%3$d">%4$s<span class="mw-space__name">%5$s</span><span class="mw-space__line">%6$s</span></a></li>',
			0 === $i ? ' is-on' : '',
			esc_url( $link ? $link : '#' ),
			$i,
			wp_get_attachment_image(
				$id,
				'medium_large',
				false,
				$args + array(
					'class' => 'mw-space__img',
					'sizes' => '72vw',
				)
			),
			esc_html( $row[1] ?? '' ),
			esc_html( $row[3] ?? '' )
		);
	}
	add_action( 'wp_footer', 'mw_spaces_script', 30 );
	return '<div class="container mw-spaces-wrap">' . mw_home_head( (string) $atts['title'], (string) $atts['lead'] ) . '<div class="mw-spaces"><ul class="mw-spaces__list">' . $links . '</ul><div class="mw-spaces__media" aria-hidden="true">' . $photos . '</div></div></div>';
}
add_shortcode( 'mw_spaces', 'mw_spaces_shortcode' );

/** Hover or focus on a space shows its photo. */
function mw_spaces_script(): void {
	?>
	<script>
	document.querySelectorAll('.mw-spaces').forEach(function (box) {
		var links = box.querySelectorAll('.mw-space');
		var imgs = box.querySelectorAll('.mw-spaces__img');
		function show(i) {
			links.forEach(function (a) { a.classList.toggle('is-on', a.dataset.i === i); });
			imgs.forEach(function (im) { im.classList.toggle('is-on', im.dataset.i === i); });
		}
		links.forEach(function (a) {
			a.addEventListener('mouseenter', function () { show(a.dataset.i); });
			a.addEventListener('focus', function () { show(a.dataset.i); });
		});
	});
	</script>
	<?php
}

/**
 * [mw_chips]: category names as small links.
 *
 * @param array|string $atts Attributes.
 * @return string
 */
function mw_chips_shortcode( $atts ): string {
	$atts  = shortcode_atts( array( 'cats' => '' ), $atts, 'mw_chips' );
	$slugs = array_filter( array_map( 'sanitize_title', explode( ',', (string) $atts['cats'] ) ) );
	if ( ! $slugs ) {
		return '';
	}
	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'slug'       => $slugs,
			'hide_empty' => false,
			'orderby'    => 'slug__in',
		)
	);
	if ( is_wp_error( $terms ) ) {
		return '';
	}
	$terms = mw_cats_with_products( $terms );
	if ( ! $terms ) {
		return '';
	}
	$out = '';
	foreach ( $terms as $term ) {
		$out .= sprintf( '<li><a href="%1$s">%2$s</a></li>', esc_url( get_term_link( $term ) ), esc_html( $term->name ) );
	}
	return '<ul class="mw-chips">' . $out . '</ul>';
}
add_shortcode( 'mw_chips', 'mw_chips_shortcode' );

/**
 * [mw_trust]: four short promises (owner, 1405/09/07: moved down from under
 * the hero, no workshop claims). Lucide line icons, stroke 1.5.
 *
 * @return string
 */
function mw_trust_shortcode(): string {
	$icons = array(
		'leaf'  => '<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/>',
		'store' => '<path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M15 22v-4a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2v4"/><path d="M2 7h20"/><path d="M22 7v3a2 2 0 0 1-2 2a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 16 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 12 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 8 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 4 12a2 2 0 0 1-2-2V7"/>',
		'badge' => '<path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z"/><path d="m9 12 2 2 4-4"/>',
		'truck' => '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62L18.3 9.38a1 1 0 0 0-.78-.38H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>',
	);
	$items = array(
		array( 'leaf', __( 'چوب طبیعی', 'woodshop-child' ), __( 'بدون روکش پلاستیکی و فیبر', 'woodshop-child' ) ),
		array( 'store', __( 'خرید تکی و عمده', 'woodshop-child' ), __( 'از یک قطعه تا سفارش فروشگاه‌ها', 'woodshop-child' ) ),
		array( 'badge', __( 'ضمانت اصالت', 'woodshop-child' ), __( 'جنس چوب و کیفیت، تضمین‌شده', 'woodshop-child' ) ),
		array( 'truck', __( 'ارسال به سراسر کشور', 'woodshop-child' ), __( 'بسته‌بندی محکم تا دم در', 'woodshop-child' ) ),
	);
	$out   = '';
	foreach ( $items as $item ) {
		$out .= sprintf(
			'<li class="mw-trust__item"><span class="mw-trust__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%1$s</svg></span><span class="mw-trust__text"><strong>%2$s</strong><span>%3$s</span></span></li>',
			$icons[ $item[0] ],
			esc_html( $item[1] ),
			esc_html( $item[2] )
		);
	}
	return '<ul class="container mw-trust__list">' . $out . '</ul>';
}
add_shortcode( 'mw_trust', 'mw_trust_shortcode' );

/**
 * [mw_offers]: products on sale (owner, 1405/09/07, redesign): one tall promo
 * photo tile with the title and the link, then three product cards on the
 * page colour; a small ink badge with the discount.
 * Hidden until at least "min" products are on sale. Until then preview="1"
 * fills it for everyone (pre-launch demo) with in-stock products and an
 * example discount, and preview="admin" does so for editors only. Turn it
 * to "admin" or "0" before launch.
 *
 *   [mw_offers img="12" title="" eyebrow="" lead="" link="/shop/" min="4" limit="3" preview="1"]
 *
 * @param array|string $atts Attributes.
 * @return string
 */
function mw_offers_shortcode( $atts ): string {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return '';
	}
	$atts = shortcode_atts(
		array(
			'title'   => __( 'پیشنهادهای ویژه', 'woodshop-child' ),
			'eyebrow' => __( 'تخفیف‌ها', 'woodshop-child' ),
			'lead'    => __( 'منتخبی از محصولات چوبی با قیمت ویژه', 'woodshop-child' ),
			'img'     => 0,
			'link'    => '/shop/',
			'min'     => 4,
			'limit'   => 8,
			'preview' => '0',
			'tone'    => 'bold',
		),
		$atts,
		'mw_offers'
	);

	$limit   = max( 1, min( 8, (int) $atts['limit'] ) );
	$on_sale = wc_get_product_ids_on_sale();
	$preview = false;
	if ( count( $on_sale ) < (int) $atts['min'] ) {
		// preview="1": everyone (pre-launch demo, owner 1405/09/09); "admin": editors only.
		$mode = (string) $atts['preview'];
		if ( '1' !== $mode && ! ( 'admin' === $mode && current_user_can( 'edit_pages' ) ) ) {
			return '';
		}
		$preview = true;
	}

	$args = array(
		'status'  => 'publish',
		'limit'   => $limit,
		'orderby' => 'date',
		'order'   => 'DESC',
	);
	if ( $preview ) {
		$args['stock_status'] = 'instock';
	} else {
		$args['include'] = $on_sale;
	}
	$products = wc_get_products( $args );
	if ( ! $products ) {
		return '';
	}

	$cards = '';
	$ends  = array();
	foreach ( $products as $product ) {
		$regular = (int) $product->get_regular_price();
		if ( $preview ) {
			// Example only, never saved: 15% off, in whole toman.
			$pct   = 15;
			$price = $regular ? '<del>' . wc_price( $regular ) . '</del> <ins>' . wc_price( intdiv( $regular * 85, 100 ) ) . '</ins>' : $product->get_price_html();
		} else {
			$sale  = (int) $product->get_sale_price();
			$pct   = $regular > 0 && $sale > 0 ? (int) round( ( $regular - $sale ) * 100 / $regular ) : 0;
			$price = $product->get_price_html();
			$to    = $product->get_date_on_sale_to();
			if ( $to ) {
				$ends[] = $to->getTimestamp();
			}
		}
		$cards .= mw_pcard( $product, $price, $pct );
	}

	// Countdown only to a real sale end (in the preview: an example, 3 days).
	$until = $preview ? time() + 3 * DAY_IN_SECONDS : ( $ends ? min( $ends ) : 0 );
	$link  = mw_home_link( (string) $atts['link'] );
	$panel = sprintf(
		'<h2 class="mw-pband__title">%1$s</h2><p class="mw-pband__lead">%2$s</p>%3$s<span class="mw-pband__pct" aria-hidden="true">٪</span>%4$s',
		esc_html( $atts['title'] ),
		esc_html( $atts['lead'] ),
		mw_pband_timer( $until ),
		$link ? sprintf( '<a class="mw-pband__cta" href="%1$s">%2$s<span aria-hidden="true">←</span></a>', esc_url( $link ), esc_html__( 'همه‌ی تخفیف‌ها', 'woodshop-child' ) ) : ''
	);
	return mw_pband( 'bold' === $atts['tone'] ? 'bold' : 'light', $panel, $cards, '' );
}
add_shortcode( 'mw_offers', 'mw_offers_shortcode' );
