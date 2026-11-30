<?php
/**
 * «راهنمای ابعاد» tab for mirrors (FR-1.5): a drawing with the product's own
 * height and width, a dimension table, and short tips for choosing a size.
 * Only for products in the wooden-mirrors category tree. Display only.
 *
 * Height comes from the product dimensions, or else from the «ارتفاع»
 * attribute (e.g. "180 سانتی‌متر").
 *
 * @package woodshop-child
 */

defined( 'ABSPATH' ) || exit;

/**
 * Is the product a mirror (wooden-mirrors or one of its children)?
 *
 * @param WC_Product $product Product.
 */
function mw_size_guide_is_mirror( WC_Product $product ): bool {
	$root = get_term_by( 'slug', 'wooden-mirrors', 'product_cat' );
	if ( ! $root ) {
		return false;
	}
	foreach ( $product->get_category_ids() as $id ) {
		if ( (int) $id === (int) $root->term_id || term_is_ancestor_of( (int) $root->term_id, (int) $id, 'product_cat' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Dimensions in cm: height, width, depth (0 = unknown) and weight in kg.
 *
 * @param WC_Product $product Product.
 * @return array{h: float, w: float, d: float, kg: float}
 */
function mw_size_guide_dims( WC_Product $product ): array {
	$h = (float) $product->get_height();
	if ( $h <= 0 ) {
		$attr = (string) $product->get_attribute( 'ارتفاع' );
		if ( preg_match( '/(\d+(?:[.,]\d+)?)/', str_replace( array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ), array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ), $attr ), $m ) ) {
			$h = (float) str_replace( ',', '.', $m[1] );
		}
	}
	return array(
		'h'  => $h,
		'w'  => (float) $product->get_width(),
		'd'  => (float) $product->get_length(),
		'kg' => (float) $product->get_weight(),
	);
}

add_filter(
	'woocommerce_product_tabs',
	static function ( $tabs ) {
		global $product;
		if ( ! $product instanceof WC_Product || ! mw_size_guide_is_mirror( $product ) ) {
			return $tabs;
		}
		$tabs['mw_size_guide'] = array(
			'title'    => __( 'راهنمای ابعاد', 'woodshop-child' ),
			'priority' => 25,
			'callback' => 'mw_size_guide_render',
		);
		return $tabs;
	},
	20
);

/**
 * Tab body.
 */
function mw_size_guide_render(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	$d   = mw_size_guide_dims( $product );
	$num = static function ( float $v, string $unit ): string {
		$text = rtrim( rtrim( number_format( $v, 1, '.', '' ), '0' ), '.' );
		return mw_fa_digits( $text ) . ' ' . $unit;
	};
	$is_floor = $d['h'] >= 120;

	// Drawing: a tall or a small arched frame with the known measures.
	$h_label = $d['h'] > 0 ? $num( $d['h'], 'سانتی‌متر' ) : __( 'ارتفاع', 'woodshop-child' );
	$w_label = $d['w'] > 0 ? $num( $d['w'], 'سانتی‌متر' ) : __( 'عرض', 'woodshop-child' );
	$frame_h = $is_floor ? 200 : 120;
	$frame_w = $is_floor ? 80 : 90;
	$x       = 110;
	$known   = array();
	if ( $d['h'] > 0 ) {
		$known[] = __( 'ارتفاع', 'woodshop-child' ) . ' ' . $h_label;
	}
	if ( $d['w'] > 0 ) {
		$known[] = __( 'عرض', 'woodshop-child' ) . ' ' . $w_label;
	}
	$aria = __( 'نقشه‌ی ابعاد آینه', 'woodshop-child' ) . ( $known ? ': ' . implode( '، ', $known ) : '' );
	$y       = 20 + ( 200 - $frame_h );
	?>
	<div class="mw-size-guide" dir="rtl">
		<svg class="mw-size-guide__svg" viewBox="0 0 300 264" role="img" aria-label="<?php echo esc_attr( $aria ); ?>">
			<path d="M<?php echo (int) $x; ?> <?php echo (int) ( $y + $frame_h ); ?> V<?php echo (int) ( $y + $frame_w / 2 ); ?> A<?php echo (int) ( $frame_w / 2 ); ?> <?php echo (int) ( $frame_w / 2 ); ?> 0 0 1 <?php echo (int) ( $x + $frame_w ); ?> <?php echo (int) ( $y + $frame_w / 2 ); ?> V<?php echo (int) ( $y + $frame_h ); ?> Z" fill="none" stroke="currentColor" stroke-width="6"/>
			<line x1="<?php echo (int) ( $x + $frame_w + 22 ); ?>" y1="<?php echo (int) $y; ?>" x2="<?php echo (int) ( $x + $frame_w + 22 ); ?>" y2="<?php echo (int) ( $y + $frame_h ); ?>" stroke="currentColor" stroke-width="1.5" marker-start="url(#mw-sg-a)" marker-end="url(#mw-sg-a)"/>
			<line x1="<?php echo (int) $x; ?>" y1="<?php echo (int) ( $y + $frame_h + 16 ); ?>" x2="<?php echo (int) ( $x + $frame_w ); ?>" y2="<?php echo (int) ( $y + $frame_h + 16 ); ?>" stroke="currentColor" stroke-width="1.5" marker-start="url(#mw-sg-a)" marker-end="url(#mw-sg-a)"/>
			<text x="<?php echo (int) ( $x + $frame_w + 30 ); ?>" y="<?php echo (int) ( $y + $frame_h / 2 ); ?>" font-size="12" fill="currentColor" text-anchor="start" direction="rtl"><?php echo esc_html( $h_label ); ?></text>
			<text x="<?php echo (int) ( $x + $frame_w / 2 ); ?>" y="<?php echo (int) ( $y + $frame_h + 34 ); ?>" font-size="12" fill="currentColor" text-anchor="middle" direction="rtl"><?php echo esc_html( $w_label ); ?></text>
			<defs><marker id="mw-sg-a" viewBox="0 0 10 10" refX="5" refY="5" markerWidth="5" markerHeight="5" orient="auto-start-reverse"><path d="M0 0 L10 5 L0 10 z" fill="currentColor"/></marker></defs>
		</svg>

		<table class="mw-size-guide__table shop_attributes">
			<tbody>
			<?php
			$rows = array(
				__( 'ارتفاع', 'woodshop-child' ) => $d['h'] > 0 ? $num( $d['h'], 'سانتی‌متر' ) : '',
				__( 'عرض', 'woodshop-child' )   => $d['w'] > 0 ? $num( $d['w'], 'سانتی‌متر' ) : '',
				__( 'عمق', 'woodshop-child' )   => $d['d'] > 0 ? $num( $d['d'], 'سانتی‌متر' ) : '',
				__( 'وزن', 'woodshop-child' )   => $d['kg'] > 0 ? $num( $d['kg'], 'کیلوگرم' ) : '',
			);
			foreach ( $rows as $label => $value ) {
				if ( '' !== $value ) {
					printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html( $label ), esc_html( $value ) );
				}
			}
			?>
			</tbody>
		</table>

		<ul class="mw-size-guide__tips">
			<?php if ( $is_floor ) : ?>
				<li><?php esc_html_e( 'برای دیدن قد کامل، ارتفاع آینه باید دست‌کم نصف قد شما باشد؛ آینه‌ی ۱۸۰ سانتی‌متری برای بیشتر افراد کافی است.', 'woodshop-child' ); ?></li>
				<li><?php esc_html_e( 'آینه‌ی قدی را می‌توانید به دیوار تکیه دهید یا با پیچ روی دیوار نصب کنید؛ پیش از خرید، ارتفاع زیر سقف و جای قرنیز را اندازه بگیرید.', 'woodshop-child' ); ?></li>
				<li><?php esc_html_e( 'کنار در ورودی یا روبه‌روی پنجره، آینه‌ی بزرگ نور اتاق را بیشتر و فضا را بازتر نشان می‌دهد.', 'woodshop-child' ); ?></li>
			<?php else : ?>
				<li><?php esc_html_e( 'آینه‌ی رومیزی را برای میز آرایش، کنسول یا کنار تخت انتخاب کنید؛ عمق و عرض سطح را پیش از خرید اندازه بگیرید.', 'woodshop-child' ); ?></li>
			<?php endif; ?>
			<li><?php esc_html_e( 'ابعاد ممکن است تا حدود یک سانتی‌متر با عدد جدول فرق داشته باشد.', 'woodshop-child' ); ?></li>
		</ul>
	</div>
	<?php
}
