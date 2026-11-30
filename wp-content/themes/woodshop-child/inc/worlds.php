<?php
/**
 * Homepage "دنیای مهرآچوب" section: the top-level categories as lifestyle
 * cards in one row that scrolls sideways; five fill the container and the
 * next one peeks in (reference: tikamoon.co.uk "Our worlds"). Photos are the
 * categories' own thumbnails.
 * The brand name in the title is the logo wordmark, not typed text.
 *
 * Usage in UX Builder (inside a [section]):
 *   [mw_worlds]
 *   [mw_worlds cats="wooden-mirrors,wooden-serveware"]
 *
 * @package woodshop-child
 */

defined( 'ABSPATH' ) || exit;

/** Default order (owner, 1405/09/07): mirrors first; toys left out (menu only). */
const MW_WORLDS_DEFAULT = 'wooden-mirrors,wooden-serveware,coffee-tea,wooden-kitchenware,wooden-decor,wooden-furniture,wooden-boxes';

/**
 * Card label: the category name without the trailing "چوبی" (owner, 1405/09/07).
 *
 * @param string $name Category name.
 * @return string
 */
function mw_worlds_label( string $name ): string {
	return trim( preg_replace( '/\s*چوبی$/u', '', $name ) );
}

/**
 * Render the section.
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function mw_worlds_shortcode( $atts ): string {
	$atts  = shortcode_atts( array( 'cats' => MW_WORLDS_DEFAULT ), $atts, 'mw_worlds' );
	$slugs = array_filter( array_map( 'sanitize_title', explode( ',', $atts['cats'] ) ) );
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
	if ( count( $terms ) < 2 ) {
		// One lonely card looks broken; hide the whole section until there are two.
		return '<span class="mw-empty-section" hidden></span>';
	}

	$cards = '';
	foreach ( $terms as $term ) {
		$link = get_term_link( $term );
		if ( is_wp_error( $link ) ) {
			continue;
		}
		$label    = mw_worlds_label( $term->name );
		$thumb_id = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
		$img      = $thumb_id ? wp_get_attachment_image(
			$thumb_id,
			'large',
			false,
			array(
				'class'   => 'mw-world__img',
				'loading' => 'lazy',
				'sizes'   => '(max-width: 549px) 34vw, (max-width: 849px) 42vw, 300px',
				'alt'     => '',
			)
		) : '';

		$cards .= sprintf(
			'<a class="mw-world" href="%1$s">%2$s<span class="mw-world__name">%3$s</span></a>',
			esc_url( $link ),
			$img,
			esc_html( $label )
		);
	}

	// Last card: the whole shop. On phones it spans two columns, so 7 categories
	// plus this card fill a 3×3 grid (owner, 1405/09/08).
	$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' );
	$cards .= sprintf(
		'<a class="mw-world mw-world--all" href="%1$s"><span class="mw-world__name">%2$s<span class="mw-world__arrow" aria-hidden="true">←</span></span></a>',
		esc_url( $shop ),
		esc_html__( 'همه‌ی محصولات', 'woodshop-child' )
	);

	$wordmark = get_stylesheet_directory_uri() . '/assets/img/wordmark-fa.png';
	$chevron  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="%s"/></svg>';

	add_action( 'wp_footer', 'mw_worlds_script', 30 );

	return sprintf(
		'<div class="container mw-worlds" id="mw-categories"><h2 class="mw-worlds__title">%1$s <span class="mw-wordmark" role="img" translate="no" aria-label="%2$s" style="--mw-wordmark:url(%3$s)"></span></h2><div class="mw-worlds__rail"><button type="button" class="mw-worlds__nav mw-worlds__nav--prev" aria-label="%5$s" hidden>%7$s</button><div class="mw-worlds__track">%4$s</div><button type="button" class="mw-worlds__nav mw-worlds__nav--next" aria-label="%6$s" hidden>%8$s</button></div></div>',
		esc_html__( 'دنیای', 'woodshop-child' ),
		esc_attr__( 'مهرآچوب', 'woodshop-child' ),
		esc_url( $wordmark ),
		$cards,
		esc_attr__( 'دسته‌های قبلی', 'woodshop-child' ),
		esc_attr__( 'دسته‌های بعدی', 'woodshop-child' ),
		sprintf( $chevron, 'm15 18-6-6 6-6' ),
		sprintf( $chevron, 'm9 18 6-6-6-6' )
	);
}

/**
 * Arrow buttons: scroll one card, hide the arrow that has nowhere to go.
 * Works in RTL (scrollLeft runs from 0 to negative there).
 */
function mw_worlds_script(): void {
	?>
	<script>
	document.querySelectorAll('.mw-worlds__rail').forEach(function (rail) {
		var track = rail.querySelector('.mw-worlds__track');
		var prev = rail.querySelector('.mw-worlds__nav--prev');
		var next = rail.querySelector('.mw-worlds__nav--next');
		var dir = getComputedStyle(track).direction === 'rtl' ? -1 : 1;
		function step() {
			var card = track.querySelector('.mw-world');
			return card ? card.getBoundingClientRect().width + parseFloat(getComputedStyle(track).columnGap || 0) : 300;
		}
		function update() {
			var pos = Math.abs(track.scrollLeft);
			var max = track.scrollWidth - track.clientWidth;
			prev.hidden = pos < 4;
			next.hidden = pos > max - 4;
		}
		prev.addEventListener('click', function () { track.scrollBy({ left: -dir * step() }); });
		next.addEventListener('click', function () { track.scrollBy({ left: dir * step() }); });
		track.addEventListener('scroll', update, { passive: true });
		window.addEventListener('resize', update);
		update();
	});
	</script>
	<?php
}
add_shortcode( 'mw_worlds', 'mw_worlds_shortcode' );
