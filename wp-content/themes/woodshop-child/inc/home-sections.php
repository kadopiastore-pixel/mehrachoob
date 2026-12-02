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
	if ( str_starts_with( $target, '/' ) || str_starts_with( $target, 'http' ) || str_starts_with( $target, '#' ) ) {
		return $target;
	}
	// A number is a category ID (UX Builder category pickers save IDs).
	$link = ctype_digit( $target ) ? get_term_link( (int) $target, 'product_cat' ) : get_term_link( sanitize_title( $target ), 'product_cat' );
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
		array( 'badge', __( 'ضمانت اصالت', 'woodshop-child' ), __( 'تضمین جنس چوب و کیفیت', 'woodshop-child' ) ),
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

/* ---- Space pages (after Tikamoon's «Nos univers», owner 1405/09/09) ---------------- */

/**
 * The rooms of the house and the categories that belong to each. One place
 * for the space pages, the space index and the «all products of a space»
 * listing (?space=key on the shop page, inc/plp.php).
 *
 * img: attachment ID of the room photo; pos: focal point for the wide crop.
 *
 * @return array<string, array{name: string, img: int, pos: string, cats: string[]}>
 */
function mw_space_map(): array {
	return array(
		'entryway'    => array(
			'name' => __( 'ورودی', 'woodshop-child' ),
			'img'  => 362,
			'pos'  => '50% 32%',
			'cats' => array( 'floor-mirrors', 'wall-mirrors', 'tabletop-mirrors', 'console-mirror-sets', 'key-holders', 'wall-shelves', 'fuse-box-covers' ),
		),
		'living-room' => array(
			'name' => __( 'نشیمن', 'woodshop-child' ),
			'img'  => 361,
			'pos'  => '50% 62%',
			'cats' => array( 'coffee-tables', 'side-tables', 'tv-stands', 'coffee-bars', 'clocks', 'lamps', 'candle-holders', 'incense-holders', 'planters', 'wall-art', 'photo-frames', 'figurines', 'gift-boxes', 'wooden-buckets', 'ashtrays', 'puzzles' ),
		),
		'kitchen'     => array(
			'name' => __( 'آشپزخانه', 'woodshop-child' ),
			'img'  => 359,
			'pos'  => '50% 36%',
			'cats' => array( 'cutting-boards', 'utensils', 'spice-salt', 'kitchen-tools', 'organizers', 'espresso-accessories', 'cups-mug-stands', 'teapot-warmers', 'tea-boxes' ),
		),
		'dining'      => array(
			'name' => __( 'سفره و پذیرایی', 'woodshop-child' ),
			'img'  => 360,
			'pos'  => '50% 55%',
			'cats' => array( 'dining-tables', 'serving-sets', 'trays', 'bowls', 'appetizer-dishes', 'candy-nut-dishes', 'cake-stands', 'serving-risers', 'sugar-bowls', 'serving-boxes', 'tissue-boxes', 'coasters' ),
		),
	);
}

/**
 * URL of a space page (child pages of /spaces/).
 *
 * @param string $key Space key.
 */
function mw_space_url( string $key ): string {
	return home_url( '/spaces/' . $key . '/' );
}

/**
 * Short label for a category card, so every card fits one line on phones
 * (owner 1405/09/09). The category itself keeps its full name.
 *
 * @param string $slug Category slug.
 * @param string $name Full category name.
 */
function mw_space_short_name( string $slug, string $name ): string {
	$short = array(
		'fuse-box-covers'      => __( 'کاور فیوز', 'woodshop-child' ),
		'wall-shelves'         => __( 'شلف دیواری', 'woodshop-child' ),
		'clocks'               => __( 'ساعت', 'woodshop-child' ),
		'lamps'                => __( 'آباژور', 'woodshop-child' ),
		'candle-holders'       => __( 'شمعدان', 'woodshop-child' ),
		'planters'             => __( 'گلدان', 'woodshop-child' ),
		'wall-art'             => __( 'تابلو', 'woodshop-child' ),
		'figurines'            => __( 'مجسمه', 'woodshop-child' ),
		'gift-boxes'           => __( 'جعبه هدیه', 'woodshop-child' ),
		'cutting-boards'       => __( 'تخته برش', 'woodshop-child' ),
		'utensils'             => __( 'قاشق و کفگیر', 'woodshop-child' ),
		'spice-salt'           => __( 'ادویه‌دان', 'woodshop-child' ),
		'kitchen-tools'        => __( 'وردنه و هاون', 'woodshop-child' ),
		'organizers'           => __( 'جاقاشقی', 'woodshop-child' ),
		'cutlery-boxes'        => __( 'جعبه قاشق', 'woodshop-child' ),
		'wood-care'            => __( 'روغن چوب', 'woodshop-child' ),
		'espresso-accessories' => __( 'لوازم اسپرسو', 'woodshop-child' ),
		'cups-mug-stands'      => __( 'فنجان و ماگ', 'woodshop-child' ),
		'tea-boxes'            => __( 'جعبه چای', 'woodshop-child' ),
		'appetizer-dishes'     => __( 'اردوخوری', 'woodshop-child' ),
		'candy-nut-dishes'     => __( 'آجیل‌خوری', 'woodshop-child' ),
		'cake-stands'          => __( 'شیرینی‌خوری', 'woodshop-child' ),
		'bowls'                => __( 'کاسه', 'woodshop-child' ),
		'trays'                => __( 'سینی', 'woodshop-child' ),
		'console-mirror-sets'  => __( 'آینه و کنسول', 'woodshop-child' ),
	);
	return $short[ $slug ] ?? $name;
}

/**
 * Thin line icon for a category card (24px grid, stroke only).
 *
 * @param string $slug Category slug.
 */
function mw_space_icon( string $slug ): string {
	$icons = array(
		'floor-mirrors'        => '<path d="M8 20V8a4 4 0 0 1 8 0v12z"/><path d="M8 20l-2 2M16 20l2 2"/>',
		'wall-mirrors'         => '<path d="M6.5 21V9a5.5 5.5 0 0 1 11 0v12z"/><path d="M10 9a2 2 0 0 1 2-2"/>',
		'console-mirror-sets'  => '<path d="M9 11V6a3 3 0 0 1 6 0v5z"/><path d="M3 14h18M5 14v7M19 14v7"/>',
		'tabletop-mirrors'     => '<path d="M8.5 16V8.5a3.5 3.5 0 0 1 7 0V16z"/><path d="M6 19.5h12M9.5 16l-1 3.5M14.5 16l1 3.5"/>',
		'key-holders'          => '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M7 9v3M12 9v3M17 9v3"/><circle cx="12" cy="15" r="2"/><path d="M12 17v4M12 19h2"/>',
		'wall-shelves'         => '<path d="M3 10h18M3 17h18M6 10v2M18 10v2M6 17v2M18 17v2"/><path d="M7 10V6h3v4M15 17v-4h3v4"/>',
		'fuse-box-covers'      => '<rect x="5" y="3" width="14" height="18" rx="1.5"/><path d="M9 8h6M9 12h6M12 16v2"/>',
		'coffee-tables'        => '<path d="M2 10h20v2H2z"/><path d="M5 12v7M19 12v7"/>',
		'side-tables'          => '<ellipse cx="12" cy="7" rx="7" ry="2"/><path d="M12 9v10M8 21h8"/>',
		'tv-stands'            => '<rect x="5" y="2" width="14" height="9" rx="1"/><path d="M3 14h18v6H3zM12 14v6M5 20v2M19 20v2"/>',
		'coffee-bars'          => '<path d="M4 10h16v11H4zM4 15h16M12 10v11"/><path d="M7 6h3v4H7zM14 7h2v3h-2z"/>',
		'clocks'               => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
		'lamps'                => '<path d="M8 3h8l3 8H5z"/><path d="M12 11v8M8 21h8"/>',
		'candle-holders'       => '<path d="M10 10h4v7h-4z"/><path d="M12 3c1.2 1.3 1.2 2.6 0 3.6-1.2-1-1.2-2.3 0-3.6zM12 7v3"/><path d="M6 17h12l-2 4H8z"/>',
		'incense-holders'      => '<path d="M3 18h18l-2 3H5z"/><path d="M8 18 17 6"/><path d="M17 6c-1.2-1.5.8-2.5 0-4"/>',
		'planters'             => '<path d="M6 12h12l-1.5 9h-9z"/><path d="M12 12V7"/><path d="M12 9c-1.5-2.5-4.5-3-6-2 1 2 3.5 3 6 2zM12 7c1.5-2.5 4.5-3 6-2-1 2-3.5 3-6 2z"/>',
		'wall-art'             => '<rect x="4" y="6" width="16" height="13" rx="1"/><path d="M4 16l5-4 4 3 3-2 4 3M9 6l3-3 3 3"/>',
		'photo-frames'         => '<rect x="5" y="3" width="14" height="17" rx="1"/><rect x="8" y="6" width="8" height="9"/><path d="M8 20l-1.5 2M16 20l1.5 2"/>',
		'figurines'            => '<circle cx="12" cy="5.5" r="2.5"/><path d="M9 20l1-10h4l1 10M7 20h10"/>',
		'gift-boxes'           => '<rect x="4" y="9" width="16" height="12" rx="1"/><path d="M3 9h18M12 9v12"/><path d="M12 9c-1.5-3.5-5.5-4-5-1.5.3 1.2 2.5 1.5 5 1.5zM12 9c1.5-3.5 5.5-4 5-1.5-.3 1.2-2.5 1.5-5 1.5z"/>',
		'wooden-buckets'       => '<path d="M5 9h14l-1.5 12h-11z"/><path d="M5.6 13.5h12.8"/><path d="M5 9c0-3.5 3-6 7-6s7 2.5 7 6"/>',
		'ashtrays'             => '<ellipse cx="12" cy="13" rx="8.5" ry="3"/><path d="M3.5 13v2.5c0 1.7 3.8 3 8.5 3s8.5-1.3 8.5-3V13"/><path d="M14 12.5l6-4"/>',
		'puzzles'              => '<path d="M5 5h4.5a2.5 2.5 0 0 1 5 0H19v4.5a2.5 2.5 0 0 1 0 5V19h-4.5a2.5 2.5 0 0 0-5 0H5v-4.5a2.5 2.5 0 0 0 0-5z"/>',
		'cutting-boards'       => '<rect x="5" y="8" width="14" height="13" rx="3"/><path d="M10 8V4h4v4"/>',
		'utensils'             => '<path d="M8 3c1.7 0 2.8 1.8 2.8 3.8S9.7 10 8 10 5.2 8.8 5.2 6.8 6.3 3 8 3zM8 10v11"/><path d="M15 3h4v6.5h-4zM17 9.5V21"/>',
		'spice-salt'           => '<path d="M8 9h8v11a1 1 0 0 1-1 1H9a1 1 0 0 1-1-1z"/><path d="M9 4h6v5H9z"/><path d="M11 6.5h.01M13 6.5h.01"/>',
		'kitchen-tools'        => '<rect x="6" y="9.5" width="12" height="5" rx="2" transform="rotate(-45 12 12)"/><path d="M4 20l3-3M17 7l3-3"/>',
		'organizers'           => '<path d="M6 11h12l-1 10H7z"/><path d="M9 11V4M12 11V3M15 11V5"/>',
		'cutlery-boxes'        => '<rect x="3" y="7" width="18" height="12" rx="1"/><path d="M9 7v12M15 7v12"/>',
		'wood-care'            => '<path d="M10 3h4v3l2 3v11a1 1 0 0 1-1 1H9a1 1 0 0 1-1-1V9l2-3z"/><path d="M8 13h8"/>',
		'espresso-accessories' => '<circle cx="9" cy="11" r="5"/><path d="M14 11h8M7 16v3M11 16v3"/>',
		'cups-mug-stands'      => '<path d="M5 7h11v9a4 4 0 0 1-4 4H9a4 4 0 0 1-4-4z"/><path d="M16 10h2a2 2 0 0 1 0 4h-2"/>',
		'teapot-warmers'       => '<path d="M6 11h11v4a5 5 0 0 1-5 5h-1a5 5 0 0 1-5-5z"/><path d="M17 12.5l4-3M6 13H4.5a2 2 0 0 0 0 4H7"/><path d="M9 11a3 3 0 0 1 5 0M11.5 6.5V8"/>',
		'tea-boxes'            => '<rect x="4" y="8" width="16" height="12" rx="1"/><path d="M4 12h16M10 3v5M10 3h3.5l-1 2"/>',
		'dining-tables'        => '<path d="M3 9l2-3h14l2 3zM6 9v11M18 9v11"/>',
		'serving-sets'         => '<path d="M2 19h20"/><path d="M5 11h5v4a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2zM14 11h5v4a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2z"/>',
		'trays'                => '<rect x="2" y="9" width="20" height="7" rx="2"/><path d="M5 12.5h3M16 12.5h3"/>',
		'bowls'                => '<path d="M3 10h18a9 9 0 0 1-18 0z"/><path d="M8 21h8"/>',
		'appetizer-dishes'     => '<circle cx="12" cy="12" r="8.5"/><path d="M12 3.5V12l7 4.5M12 12l-7 4.5"/>',
		'candy-nut-dishes'     => '<path d="M4 9h16c0 4-3.6 7-8 7s-8-3-8-7z"/><path d="M12 16v3M9 21h6"/>',
		'cake-stands'          => '<path d="M3 13h18M6 13c0-4 2.7-6 6-6s6 2 6 6M12 7V5M12 13v6M8 21h8"/>',
		'serving-risers'       => '<path d="M6 8h12M3 15h18M12 5v14M8 21h8"/>',
		'sugar-bowls'          => '<path d="M5 10h14v5a5 5 0 0 1-5 5h-4a5 5 0 0 1-5-5z"/><path d="M8 10a4 4 0 0 1 8 0M12 6V4"/>',
		'serving-boxes'        => '<rect x="3" y="9" width="18" height="11" rx="1"/><path d="M3 13h18M12 13v7M5 9l2-3h10l2 3"/>',
		'tissue-boxes'         => '<rect x="3" y="10" width="18" height="10" rx="1"/><path d="M9 10c0-3 2-5 3-6 1 1 3 3 3 6"/>',
		'coasters'             => '<ellipse cx="12" cy="16" rx="9" ry="3.5"/><path d="M8 15V6h8v9"/>',
	);
	$paths = $icons[ $slug ] ?? '<path d="M12 3l6 9-6 9-6-9z"/>';
	return '<svg class="mw-room__icon" viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>';
}

/**
 * One space page: wide room photo with the title, the category cards of
 * that room (empty ones too, marked «به‌زودی»), the «all products» card and
 * the intro text (the shortcode content).
 *
 *   [mw_space key="entryway"]intro[/mw_space]
 *
 * @param array       $atts    Attributes.
 * @param string|null $content Intro text.
 */
function mw_space_shortcode( $atts, $content = null ): string {
	$atts  = shortcode_atts( array( 'key' => '' ), $atts, 'mw_space' );
	$map   = mw_space_map();
	$key   = (string) $atts['key'];
	$space = $map[ $key ] ?? null;
	if ( ! $space ) {
		return '';
	}

	$img   = wp_get_attachment_image(
		$space['img'],
		'full',
		false,
		array(
			'class'         => 'mw-room__img',
			'sizes'         => '100vw',
			'alt'           => '',
			'loading'       => 'eager',
			'fetchpriority' => 'high',
			'style'         => 'object-position:' . $space['pos'],
		)
	);
	$crumb = sprintf(
		'<nav class="mw-room__crumbs" aria-label="%1$s"><a href="%2$s">%3$s</a><span aria-hidden="true"> › </span><a href="%4$s">%5$s</a><span aria-hidden="true"> › </span><span>%6$s</span></nav>',
		esc_attr__( 'مسیر صفحه', 'woodshop-child' ),
		esc_url( home_url( '/' ) ),
		esc_html__( 'خانه', 'woodshop-child' ),
		esc_url( home_url( '/spaces/' ) ),
		esc_html__( 'فضاها', 'woodshop-child' ),
		esc_html( $space['name'] )
	);

	$cards = '';
	$shown = 0;
	foreach ( $space['cats'] as $slug ) {
		$term = get_term_by( 'slug', $slug, 'product_cat' );
		if ( ! $term instanceof WP_Term ) {
			continue;
		}
		++$shown;
		$cards .= sprintf(
			'<li><a class="mw-room__cat" href="%1$s" title="%2$s"><span class="mw-room__name">%3$s</span>%4$s</a></li>',
			esc_url( get_term_link( $term ) ),
			esc_attr( $term->name ),
			esc_html( mw_space_short_name( $slug, $term->name ) ),
			mw_space_icon( $slug )
		);
	}
	// «All products» scrolls down to the grid on this page (owner 1405/09/09).
	$all   = sprintf(
		'<li class="mw-room__all-li"><a class="mw-room__all" href="#mw-room-products"><span class="mw-room__all-mark" aria-hidden="true"></span><span>%1$s</span><strong>%2$s</strong></a></li>',
		esc_html__( 'همه‌ی محصولات', 'woodshop-child' ),
		esc_html( $space['name'] )
	);
	$rows  = (int) ceil( $shown / 4 );
	$intro = trim( (string) $content );

	return sprintf(
		'<div class="mw-room"><header class="mw-room__hero">%1$s<div class="mw-room__over">%2$s<h1 class="mw-room__title">%3$s</h1></div></header><div class="mw-room__body"><ul class="mw-room__cats" style="--mw-rows:%4$d">%5$s%6$s</ul></div>%7$s%8$s</div>',
		$img,
		$crumb,
		esc_html( $space['name'] ),
		$rows,
		$cards,
		$all,
		mw_space_products( $space ),
		'' !== $intro ? '<div class="mw-room__intro">' . wp_kses_post( wpautop( $intro ) ) . '</div>' : ''
	);
}

/**
 * Every product of the room, in the shop grid (square cards, 24 a page),
 * or a short note while the room has none.
 *
 * @param array $space Space from mw_space_map().
 */
function mw_space_products( array $space ): string {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return '';
	}
	$total = (int) ( wc_get_products(
		array(
			'status'     => 'publish',
			'visibility' => 'catalog',
			'category'   => $space['cats'],
			'limit'      => 1,
			'paginate'   => true,
			'return'     => 'ids',
		)
	)->total ?? 0 );
	$head  = sprintf(
		'<header class="mw-room__grid-head"><h2>%1$s</h2>%2$s</header>',
		/* translators: %s: room name */
		esc_html( sprintf( __( 'همه‌ی محصولات %s', 'woodshop-child' ), $space['name'] ) ),
		$total ? '<span>' . esc_html(
			/* translators: %s: number of products, in Persian digits */
			sprintf( __( '%s محصول', 'woodshop-child' ), mw_fa_digits( (string) $total ) )
		) . '</span>' : ''
	);
	if ( ! $total ) {
		$grid = '<p class="mw-room__empty">' . esc_html__( 'فعلاً محصولی در این فضا نیست؛ به‌زودی اضافه می‌شود.', 'woodshop-child' ) . '</p>';
	} else {
		$GLOBALS['mw_mix_force'] = true; // The mixed grid of the listings (inc/plp.php).
		$grid                    = do_shortcode(
			sprintf(
				'[products category="%s" cat_operator="IN" limit="16" columns="4" paginate="true" orderby="popularity"]',
				esc_attr( implode( ',', $space['cats'] ) )
			)
		);
		$GLOBALS['mw_mix_force'] = false;
	}
	return '<section class="mw-room__grid" id="mw-room-products">' . $head . $grid . '</section>';
}
add_shortcode( 'mw_space', 'mw_space_shortcode' );

/**
 * Longer text at the foot of a space page, folded after a few lines.
 *
 *   [mw_space_text title=""]text[/mw_space_text]
 *
 * @param array       $atts    Attributes.
 * @param string|null $content Text.
 */
function mw_space_text_shortcode( $atts, $content = null ): string {
	$atts = shortcode_atts( array( 'title' => '' ), $atts, 'mw_space_text' );
	$id   = 'mw-st-' . wp_unique_id();
	return sprintf(
		'<section class="mw-room__seo"><h2>%1$s</h2><div class="mw-room__seo-text" id="%2$s">%3$s</div><button type="button" class="mw-room__more" aria-expanded="false" aria-controls="%2$s" data-more="%4$s" data-less="%5$s">%4$s</button></section>',
		esc_html( $atts['title'] ),
		esc_attr( $id ),
		wp_kses_post( wpautop( trim( (string) $content ) ) ),
		esc_attr__( 'بیشتر بخوانید', 'woodshop-child' ),
		esc_attr__( 'بستن', 'woodshop-child' )
	);
}
add_shortcode( 'mw_space_text', 'mw_space_text_shortcode' );

/** Fold toggle for [mw_space_text]. */
function mw_space_text_script(): void {
	if ( ! is_page() ) {
		return;
	}
	?>
<script>
document.addEventListener('click', function (e) {
	var b = e.target.closest('.mw-room__more');
	if (!b) { return; }
	var t = document.getElementById(b.getAttribute('aria-controls'));
	var open = t.classList.toggle('is-open');
	b.setAttribute('aria-expanded', open ? 'true' : 'false');
	b.textContent = open ? b.dataset.less : b.dataset.more;
});
</script>
	<?php
}
add_action( 'wp_footer', 'mw_space_text_script' );

/** The /spaces/ page: the four rooms as photo tiles. */
function mw_space_index_shortcode(): string {
	$out = '';
	foreach ( mw_space_map() as $key => $space ) {
		$out .= sprintf(
			'<li><a class="mw-rooms__item" href="%1$s">%2$s<span class="mw-rooms__name">%3$s</span></a></li>',
			esc_url( mw_space_url( $key ) ),
			wp_get_attachment_image(
				$space['img'],
				'large',
				false,
				array(
					'class'   => 'mw-rooms__img',
					'sizes'   => '(max-width: 849px) 92vw, 46vw',
					'alt'     => '',
					'loading' => 'lazy',
				)
			),
			esc_html( $space['name'] )
		);
	}
	return sprintf(
		'<div class="mw-rooms"><h1 class="mw-rooms__title">%1$s</h1><ul class="mw-rooms__list">%2$s</ul></div>',
		esc_html__( 'فضاهای خانه', 'woodshop-child' ),
		$out
	);
}
add_shortcode( 'mw_space_index', 'mw_space_index_shortcode' );


/*
---- UX Builder elements (owner 1405/09/10) --------------------------------
 * Every homepage and space section is a Flatsome UX Builder element with
 * Persian fields: image pickers, category pickers and text boxes; body text
 * stays as Text elements inside the section. The design stays in the theme; only the content is
 * editable. Category pickers save term IDs and lists of tiles are fixed
 * slots (item1_img, item1_name, ...); the filters below turn both back into
 * the slugs and "a|b|c;..." rows the shortcodes read, so old content with
 * slugs and items="..." keeps working.
 */

/** Tile and space slots per element: tag => [slot count, fields in row order]. */
/**
 * [mw_searches]: «بیشتر جستجو می‌شود», a row of search pills (owner
 * 1405/09/11: editable in UX Builder).
 *
 *   [mw_searches title="" items="name|link;…"]
 *
 * @param array|string $atts Attributes.
 */
function mw_searches_shortcode( $atts ): string {
	$atts = shortcode_atts(
		array(
			'title' => __( 'بیشتر جستجو می‌شود', 'woodshop-child' ),
			'items' => '',
		),
		$atts,
		'mw_searches'
	);
	$list = '';
	foreach ( array_filter( array_map( 'trim', explode( ';', (string) $atts['items'] ) ) ) as $row ) {
		$parts = array_map( 'trim', explode( '|', $row ) );
		$link  = mw_home_link( $parts[1] ?? '' );
		if ( '' === ( $parts[0] ?? '' ) || '' === $link ) {
			continue;
		}
		$list .= sprintf( '<li><a href="%1$s">%2$s</a></li>', esc_url( $link ), esc_html( $parts[0] ) );
	}
	if ( '' === $list ) {
		return '';
	}
	return sprintf(
		'<div class="container"><header class="mw-head"><h2 class="mw-head__title">%1$s</h2></header><ul class="mw-tags">%2$s</ul></div>',
		esc_html( $atts['title'] ),
		$list
	);
}
add_shortcode( 'mw_searches', 'mw_searches_shortcode' );

const MW_UX_SLOTS = array(
	'mw_tiles'     => array( 4, array( 'img', 'name', 'link' ) ),
	'mw_spaces'    => array( 6, array( 'img', 'name', 'link', 'line' ) ),
	'mw_occasions' => array( 4, array( 'img', 'name', 'line', 'link' ) ),
	'mw_searches'  => array( 12, array( 'name', 'link' ) ),
	'mw_reels'     => array( 4, array( 'video', 'poster', 'product' ) ),
);

/**
 * Comma list of product category IDs or slugs => comma list of slugs.
 *
 * @param string $value Raw value.
 * @return string
 */
function mw_ux_cat_slugs( string $value ): string {
	$out = array();
	foreach ( array_filter( array_map( 'trim', explode( ',', $value ) ) ) as $part ) {
		if ( ctype_digit( $part ) ) {
			$term = get_term( (int) $part, 'product_cat' );
			$part = $term instanceof WP_Term ? $term->slug : '';
		}
		if ( '' !== $part ) {
			$out[] = $part;
		}
	}
	return implode( ',', $out );
}

/**
 * Normalise attributes of our elements: IDs from category pickers become
 * slugs, slots become items="...".
 *
 * @param array<string, mixed> $out       Final attributes.
 * @param array<string, mixed> $pairs     Defaults.
 * @param array<string, mixed> $atts      Attributes as written.
 * @param string               $shortcode Tag.
 * @return array<string, mixed>
 */
function mw_ux_atts( $out, $pairs, $atts, $shortcode ) {
	if ( ! is_string( $shortcode ) || ! str_starts_with( $shortcode, 'mw_' ) ) {
		return $out;
	}
	foreach ( array( 'cat', 'cats', 'link' ) as $key ) {
		if ( isset( $out[ $key ] ) && is_string( $out[ $key ] ) && preg_match( '/^[\d,\s]+$/', $out[ $key ] ) ) {
			$out[ $key ] = mw_ux_cat_slugs( $out[ $key ] );
		}
	}
	if ( isset( MW_UX_SLOTS[ $shortcode ] ) && is_array( $atts ) ) {
		list( $count, $fields ) = MW_UX_SLOTS[ $shortcode ];
		$rows                   = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$row = array();
			foreach ( $fields as $field ) {
				$value = trim( str_replace( array( '|', ';' ), ' ', (string) ( $atts[ "item{$i}_{$field}" ] ?? '' ) ) );
				if ( 'link' === $field && ctype_digit( $value ) ) {
					$value = mw_ux_cat_slugs( $value );
				}
				$row[] = $value;
			}
			if ( '' !== $row[0] && '' !== $row[1] ) {
				$rows[] = implode( '|', $row );
			}
		}
		if ( $rows ) {
			$out['items'] = implode( ';', $rows );
		}
	}
	return $out;
}
foreach ( array( 'mw_offers', 'mw_worlds', 'mw_split', 'mw_bestsellers', 'mw_band', 'mw_chips', 'mw_tiles', 'mw_newin', 'mw_spaces', 'mw_occasions', 'mw_reels', 'mw_collections', 'mw_searches' ) as $mw_ux_tag ) {
	add_filter( "shortcode_atts_{$mw_ux_tag}", 'mw_ux_atts', 10, 4 );
}
unset( $mw_ux_tag );

/**
 * [mw_band chips="..."]: sub-category chips under the band text, as a field
 * (before, a [mw_chips] inside the text).
 *
 * @param string|false         $html Section HTML.
 * @param string               $tag  Tag.
 * @param array<string, mixed> $attr Attributes.
 * @return string|false
 */
function mw_ux_band_chips( $html, $tag, $attr ) {
	if ( 'mw_band' !== $tag || empty( $attr['chips'] ) || ! is_string( $html ) ) {
		return $html;
	}
	$chips = mw_chips_shortcode( array( 'cats' => mw_ux_cat_slugs( (string) $attr['chips'] ) ) );
	$pos   = strpos( $html, '<a class="mw-btn' );
	if ( false === $pos ) {
		$pos = strrpos( $html, '</div></div></div>' );
	}
	return false === $pos ? $html : substr_replace( $html, $chips, $pos, 0 );
}
add_filter( 'do_shortcode_tag', 'mw_ux_band_chips', 10, 3 );

/**
 * One-line text field.
 *
 * @param string $heading Label.
 * @param string $default Default.
 * @return array<string, mixed>
 */
function mw_ux_text( string $heading, string $default = '' ): array {
	return array(
		'type'    => 'textfield',
		'heading' => $heading,
		'default' => $default,
	);
}

/**
 * Multi-line text field.
 *
 * @param string $heading Label.
 * @param string $default Default.
 * @return array<string, mixed>
 */
function mw_ux_area( string $heading, string $default = '' ): array {
	return array(
		'type'    => 'textarea',
		'heading' => $heading,
		'default' => $default,
	);
}

/**
 * Image picker (saves the attachment ID).
 *
 * @param string $heading Label.
 * @return array<string, mixed>
 */
function mw_ux_image( string $heading = 'عکس' ): array {
	return array(
		'type'    => 'image',
		'heading' => $heading,
		'default' => '',
	);
}

/**
 * Product category picker (saves term IDs; old slugs still work).
 *
 * @param string $heading  Label.
 * @param bool   $multiple Several categories.
 * @return array<string, mixed>
 */
function mw_ux_cats( string $heading, bool $multiple = true ): array {
	return array(
		'type'    => 'select',
		'heading' => $heading,
		'default' => '',
		'config'  => array(
			'multiple'    => $multiple,
			'placeholder' => 'انتخاب دسته…',
			'termSelect'  => array(
				'post_type'  => 'product',
				'taxonomies' => 'product_cat',
			),
		),
	);
}

/**
 * Drop-down.
 *
 * @param string                $heading Label.
 * @param array<string, string> $options Value => label.
 * @param string                $default Default.
 * @return array<string, mixed>
 */
function mw_ux_select( string $heading, array $options, string $default ): array {
	return array(
		'type'    => 'select',
		'heading' => $heading,
		'default' => $default,
		'options' => $options,
	);
}

/**
 * Number slider.
 *
 * @param string $heading Label.
 * @param int    $min     Minimum.
 * @param int    $max     Maximum.
 * @param int    $default Default.
 * @return array<string, mixed>
 */
function mw_ux_number( string $heading, int $min, int $max, int $default ): array {
	return array(
		'type'    => 'slider',
		'heading' => $heading,
		'default' => $default,
		'min'     => $min,
		'max'     => $max,
		'step'    => 1,
	);
}

/**
 * Link field: a category slug, a page address (/wholesale/) or a full URL.
 *
 * @param string $heading Label.
 * @return array<string, mixed>
 */
function mw_ux_link( string $heading = 'لینک دکمه' ): array {
	return array(
		'type'        => 'textfield',
		'heading'     => $heading,
		'description' => 'نامک دسته (مثل wooden-mirrors) یا نشانی صفحه (مثل /shop/)',
		'default'     => '',
	);
}

/**
 * Group of fields shown as one block in the side panel.
 *
 * @param string               $heading Label.
 * @param array<string, mixed> $options Fields.
 * @return array<string, mixed>
 */
function mw_ux_group( string $heading, array $options ): array {
	return array(
		'type'    => 'group',
		'heading' => $heading,
		'options' => $options,
	);
}

/**
 * Slot groups for a list element (see MW_UX_SLOTS).
 *
 * @param string $tag   Tag.
 * @param string $label Label of one item.
 * @return array<string, mixed>
 */
function mw_ux_slot_groups( string $tag, string $label ): array {
	$labels                 = array(
		'img'     => 'عکس',
		'name'    => 'عنوان',
		'link'    => 'لینک (نامک دسته یا نشانی)',
		'line'    => 'متن کوتاه زیر عنوان',
		'video'   => 'شناسه‌ی ویدئو در کتابخانه‌ی رسانه',
		'poster'  => 'عکس روی ویدئو (قبل از پخش)',
		'product' => 'شناسه‌ی محصول',
	);
	list( $count, $fields ) = MW_UX_SLOTS[ $tag ];
	$groups                 = array();
	for ( $i = 1; $i <= $count; $i++ ) {
		$options = array();
		foreach ( $fields as $field ) {
			$options[ "item{$i}_{$field}" ] = in_array( $field, array( 'img', 'poster' ), true ) ? mw_ux_image( $labels[ $field ] ) : mw_ux_text( $labels[ $field ] );
		}
		$groups[ "group_item{$i}" ] = mw_ux_group( $label . ' ' . $i, $options );
	}
	return $groups;
}

/**
 * Element definitions: tag => name and fields.
 *
 * @return array<string, array{name: string, options: array<string, mixed>, body?: bool}>
 */
function mw_ux_elements(): array {
	$yes_no = array(
		'0' => 'خیر',
		'1' => 'بله',
	);
	return array(
		'mw_offers'      => array(
			'name'    => 'پیشنهاد ویژه (تخفیف‌ها)',
			'options' => array(
				'img'     => mw_ux_image( 'عکس کنار پیشنهادها' ),
				'eyebrow' => mw_ux_text( 'متن کوچک بالای تیتر', 'تخفیف‌ها' ),
				'title'   => mw_ux_text( 'تیتر', 'پیشنهادهای ویژه' ),
				'lead'    => mw_ux_area( 'متن زیر تیتر' ),
				'link'    => mw_ux_link( 'لینک «همه‌ی پیشنهادها»' ),
				'limit'   => mw_ux_number( 'حداکثر تعداد محصول', 1, 8, 8 ),
				'min'     => mw_ux_number( 'حداقل محصول تخفیف‌دار برای نمایش', 1, 12, 4 ),
				'preview' => mw_ux_select(
					'وقتی تخفیف کافی نیست',
					array(
						'0'     => 'پنهان شود',
						'1'     => 'نمونه به همه نشان داده شود',
						'admin' => 'نمونه فقط به مدیر نشان داده شود',
					),
					'0'
				),
				'tone'    => mw_ux_select(
					'رنگ',
					array(
						'bold'  => 'تیره',
						'light' => 'روشن',
					),
					'bold'
				),
			),
		),
		'mw_worlds'      => array(
			'name'    => 'دسته‌های اصلی (دایره‌ها)',
			'options' => array(
				'cats' => mw_ux_cats( 'دسته‌ها (به ترتیب)' ),
			),
		),
		'mw_split'       => array(
			'body'    => true,
			'name'    => 'عکس و متن کنار هم',
			'options' => array(
				'img'          => mw_ux_image(),
				'alt'          => mw_ux_text( 'توضیح عکس برای گوگل (alt)' ),
				'eyebrow'      => mw_ux_text( 'متن کوچک بالای تیتر' ),
				'title'        => mw_ux_text( 'تیتر' ),
				'link'         => mw_ux_link(),
				'link_text'    => mw_ux_text( 'متن دکمه' ),
				'group_layout' => mw_ux_group(
					'چیدمان',
					array(
						'media'   => mw_ux_select(
							'پهنای عکس',
							array(
								'5' => 'کم',
								'6' => 'نصف',
								'7' => 'زیاد',
							),
							'6'
						),
						'ratio'   => mw_ux_select(
							'نسبت عکس',
							array(
								'4/5' => 'عمودی ۴ به ۵',
								'3/4' => 'عمودی ۳ به ۴',
								'1/1' => 'مربع',
								'3/2' => 'افقی ۳ به ۲',
							),
							'4/5'
						),
						'arch'    => mw_ux_select( 'قاب طاقی (آرک)', $yes_no, '0' ),
						'reverse' => mw_ux_select( 'عکس سمت چپ', $yes_no, '0' ),
					)
				),
			),
		),
		'mw_bestsellers' => array(
			'name'    => 'پرفروش‌های یک دسته',
			'options' => array(
				'title'     => mw_ux_text( 'تیتر', 'آینه‌های منتخب' ),
				'lead'      => mw_ux_area( 'متن زیر تیتر' ),
				'cat'       => mw_ux_cats( 'دسته', false ),
				'limit'     => mw_ux_number( 'تعداد محصول', 2, 12, 8 ),
				'ids'       => mw_ux_text( 'محصولات اول (شناسه‌ها با ویرگول)', '' ),
				'link'      => mw_ux_link(),
				'link_text' => mw_ux_text( 'متن دکمه', 'همه‌ی آینه‌ها' ),
			),
		),
		'mw_band'        => array(
			'body'    => true,
			'name'    => 'عکس تمام‌عرض با متن',
			'options' => array(
				'img'       => mw_ux_image(),
				'alt'       => mw_ux_text( 'توضیح عکس برای گوگل (alt)' ),
				'tone'      => mw_ux_select(
					'رنگ متن',
					array(
						'dark'  => 'سفید روی عکس تیره',
						'light' => 'تیره روی عکس روشن',
					),
					'dark'
				),
				'eyebrow'   => mw_ux_text( 'متن کوچک بالای تیتر' ),
				'title'     => mw_ux_text( 'تیتر' ),
				'chips'     => mw_ux_cats( 'زیردسته‌ها (دکمه‌های کوچک)' ),
				'link'      => mw_ux_link(),
				'link_text' => mw_ux_text( 'متن دکمه' ),
			),
		),
		'mw_chips'       => array(
			'name'    => 'دکمه‌های زیردسته',
			'options' => array(
				'cats' => mw_ux_cats( 'دسته‌ها' ),
			),
		),
		'mw_tiles'       => array(
			'name'    => 'چهار کاشی تصویری',
			'options' => array(
				'title' => mw_ux_text( 'تیتر' ),
				'lead'  => mw_ux_area( 'متن زیر تیتر' ),
			) + mw_ux_slot_groups( 'mw_tiles', 'کاشی' ),
		),
		'mw_newin'       => array(
			'name'    => 'تازه‌ها',
			'options' => array(
				'title' => mw_ux_text( 'تیتر', 'تازه‌های مهرآچوب' ),
				'lead'  => mw_ux_area( 'متن زیر تیتر' ),
				'limit' => mw_ux_number( 'تعداد محصول', 4, 40, 24 ),
			),
		),
		'mw_spaces'      => array(
			'name'    => 'فضاهای خانه (فهرست و عکس)',
			'options' => array(
				'title' => mw_ux_text( 'تیتر' ),
				'lead'  => mw_ux_area( 'متن زیر تیتر' ),
			) + mw_ux_slot_groups( 'mw_spaces', 'فضا' ),
		),
		'mw_occasions'   => array(
			'name'    => 'کالکشن‌ها',
			'options' => array(
				'title' => mw_ux_text( 'تیتر', 'کالکشن‌های مهرآچوب' ),
				'lead'  => mw_ux_area( 'متن زیر تیتر' ),
			) + mw_ux_slot_groups( 'mw_occasions', 'کالکشن' ),
		),
		'mw_reels'       => array(
			'name'    => 'ویدیوهای کوتاه',
			'options' => array_merge(
				array(
					'eyebrow' => mw_ux_text( 'متن کوچک بالای تیتر', 'از نزدیک' ),
					'title'   => mw_ux_text( 'تیتر', 'همان‌طور که به دستتان می‌رسد' ),
					'lead'    => mw_ux_area( 'متن زیر تیتر', 'از نزدیک ببینید، بعد سفارش دهید.' ),
					'link'    => mw_ux_link(),
					'ref'     => mw_ux_select(
						'کدام ویدئوها',
						array(
							'1' => 'ویدئوهای والنات (لینک به سایت والنات)',
							'0' => 'ویدئوهای خودمان (چهار ویدئوی زیر)',
						),
						'1'
					),
				),
				mw_ux_slot_groups( 'mw_reels', 'ویدئو' )
			),
		),
		'mw_searches'    => array(
			'name'    => 'بیشتر جستجو می‌شود',
			'options' => array_merge(
				array( 'title' => mw_ux_text( 'تیتر', 'بیشتر جستجو می‌شود' ) ),
				mw_ux_slot_groups( 'mw_searches', 'برچسب' )
			),
		),
		'mw_collections' => array(
			'name'    => 'خرید بر اساس دسته',
			'options' => array(
				'title' => mw_ux_text( 'تیتر', 'خرید بر اساس دسته' ),
				'cats'  => mw_ux_cats( 'دسته‌ها' ),
			),
		),
		'mw_trust'       => array(
			'name'    => 'نوار اعتماد (چهار مزیت)',
			'options' => array(),
		),
		'mw_space'       => array(
			'name'    => 'بالای صفحه‌ی فضا',
			'options' => array(
				'key' => mw_ux_select( 'فضا', wp_list_pluck( mw_space_map(), 'name' ), 'entryway' ),
			),
		),
		'mw_space_text'  => array(
			'body'    => true,
			'name'    => 'متن سئو تاشو',
			'options' => array(
				'title' => mw_ux_text( 'تیتر' ),
			),
		),
		'mw_space_index' => array(
			'name'    => 'فهرست فضاها',
			'options' => array(),
		),
	);
}

/** Register the elements (Flatsome runs this hook only for UX Builder). */
function mw_ux_register(): void {
	if ( ! function_exists( 'add_ux_builder_shortcode' ) ) {
		return;
	}
	foreach ( mw_ux_elements() as $tag => $element ) {
		if ( ! shortcode_exists( $tag ) ) {
			continue;
		}
		$args = array(
			'name'      => $element['name'],
			'category'  => 'مهرآچوب',
			'priority'  => 1,
			'wrap'      => false,
			'info'      => '{{ title }}',
			'thumbnail' => function_exists( 'flatsome_ux_builder_thumbnail' ) ? flatsome_ux_builder_thumbnail( isset( $element['options']['img'] ) ? 'ux_banner' : 'text' ) : '',
			'options'   => $element['options'],
		);
		if ( ! empty( $element['body'] ) ) {
			// Body text between the tags: UX Builder shows it as Text elements inside (as in Flatsome's own containers).
			$args['type'] = 'container';
		}
		add_ux_builder_shortcode( $tag, $args );
	}
}
add_action( 'ux_builder_setup', 'mw_ux_register' );
