<?php
/**
 * One-shot, idempotent storefront setup for M2 (docs/DESIGN.md):
 * placeholder media, top-level product categories, static pages, the homepage
 * (Flatsome UX Builder shortcodes), footer block, main menu and theme mods.
 *
 * Run with WP-CLI:   wp eval-file bin/design-setup.php <images-dir>
 * Or on a host without SSH: copy it next to wp-load.php under a random name,
 * put the images in wp-content/uploads/mw-src/, open it in the browser while
 * logged in as an administrator, then DELETE the copy.
 *
 * Copy is temporary text for the owner to replace (docs/DEV-RULES.md: no text or photos
 * from other stores). No prices or numbers are created here.
 */

// ---- Bootstrap -------------------------------------------------------------
if ( ! defined( 'ABSPATH' ) ) {
	require __DIR__ . '/wp-load.php';
	if ( ! current_user_can( 'manage_options' ) ) {
		status_header( 403 );
		exit( 'Forbidden' );
	}
	header( 'Content-Type: application/json; charset=utf-8' );
	$mw_src = WP_CONTENT_DIR . '/uploads/mw-src';
} else {
	$mw_src = isset( $args[0] ) ? $args[0] : WP_CONTENT_DIR . '/uploads/mw-src';
}

require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/nav-menu.php';

$log = array();

// Backup of the theme mods this script overwrites (step 8), so a value the
// owner changed in the Customizer can be put back by hand.
$mw_backup = wp_upload_dir()['basedir'] . '/mw-theme-mods-backup-' . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 12, false ) . '.json';
file_put_contents( $mw_backup, wp_json_encode( get_theme_mods(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
$log[] = 'theme mods backup: ' . basename( $mw_backup );

// ---- 1. Placeholder media --------------------------------------------------
function mw_media( $name, $src, &$log ) {
	$found = get_posts(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'inherit',
			'meta_key'    => '_mw_placeholder',
			'meta_value'  => $name,
			'fields'      => 'ids',
			'numberposts' => 1,
		)
	);
	if ( $found ) {
		return (int) $found[0];
	}
	$path = $src . '/' . $name;
	if ( ! is_readable( $path ) ) {
		$log[] = "missing image $name";
		return 0;
	}
	$upload = wp_upload_bits( 'mw-' . $name, null, file_get_contents( $path ) );
	if ( ! empty( $upload['error'] ) ) {
		$log[] = "upload error $name: " . $upload['error'];
		return 0;
	}
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => 'تصویر موقت — ' . preg_replace( '/\.jpg$/', '', $name ),
			'post_status'    => 'inherit',
		),
		$upload['file']
	);
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	update_post_meta( $id, '_mw_placeholder', $name );
	$alt = class_exists( \Woodshop\Core\Seo\HomeSeo::class ) ? \Woodshop\Core\Seo\HomeSeo::placeholder_alt( $name ) : null;
	update_post_meta( $id, '_wp_attachment_image_alt', $alt ?? '' );
	return (int) $id;
}

// Real photo shipped in the child theme (assets/img), imported once.
function mw_theme_photo( $file, $alt, &$log ) {
	$found = get_posts(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'inherit',
			'meta_key'    => '_mw_theme_photo',
			'meta_value'  => $file,
			'fields'      => 'ids',
			'numberposts' => 1,
		)
	);
	if ( $found ) {
		return (int) $found[0];
	}
	$path = get_stylesheet_directory() . '/assets/img/' . $file;
	if ( ! is_readable( $path ) ) {
		$log[] = "missing theme photo $file";
		return 0;
	}
	$upload = wp_upload_bits( 'mw-' . $file, null, file_get_contents( $path ) );
	if ( ! empty( $upload['error'] ) ) {
		$log[] = "upload error $file: " . $upload['error'];
		return 0;
	}
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => $alt,
			'post_status'    => 'inherit',
		),
		$upload['file']
	);
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	update_post_meta( $id, '_mw_theme_photo', $file );
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	return (int) $id;
}

// Homepage photos kept in docs/brand/web (owner, 1405/09/07), imported once.
function mw_doc_photo( $rel, $alt, &$log ) {
	$found = get_posts(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'inherit',
			'meta_key'    => '_mw_doc_photo',
			'meta_value'  => $rel,
			'fields'      => 'ids',
			'numberposts' => 1,
		)
	);
	if ( $found ) {
		return (int) $found[0];
	}
	$path = dirname( __DIR__ ) . '/docs/brand/web/' . $rel;
	if ( ! is_readable( $path ) ) {
		$log[] = "missing doc photo $rel";
		return 0;
	}
	$upload = wp_upload_bits( basename( $rel ), null, file_get_contents( $path ) );
	if ( ! empty( $upload['error'] ) ) {
		$log[] = "upload error $rel: " . $upload['error'];
		return 0;
	}
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => $alt,
			'post_status'    => 'inherit',
		),
		$upload['file']
	);
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	update_post_meta( $id, '_mw_doc_photo', $rel );
	return (int) $id;
}

$names = array( 'hero-desktop', 'hero-mobile', 'band-wood', 'now-1', 'now-2', 'now-3', 'story' );
$cats  = array(
	'wooden-mirrors'     => array( 'آینه چوبی', 'آینه‌های دیواری و ایستاده با قاب چوب طبیعی.' ),
	'wooden-serveware'   => array( 'ظروف پذیرایی', 'سینی، تخته سرو و کاسه‌های چوبی برای پذیرایی.' ),
	'wooden-kitchenware' => array( 'آشپزخانه چوبی', 'تخته برش، قاشق و ابزار چوبی آشپزخانه.' ),
	'coffee-tea'         => array( 'قهوه و چای', 'لوازم چوبی قهوه و چای.' ),
	'wooden-decor'       => array( 'دکوراسیون چوبی', 'اکسسوری و دکور چوبی برای خانه.' ),
	'wooden-boxes'       => array( 'جعبه چوبی', 'جعبه‌های نگهداری و هدیه.' ),
	'wooden-furniture'   => array( 'میز و مبلمان', 'میز، چهارپایه و مبلمان چوبی.' ),
	'wooden-toys'        => array( 'اسباب‌بازی چوبی', 'اسباب‌بازی‌های چوبی و ایمن برای کودکان.' ),
);
foreach ( array_keys( $cats ) as $slug ) {
	$names[] = 'cat-' . $slug;
}
for ( $i = 1; $i <= 8; $i++ ) {
	$names[] = "product-$i";
	$names[] = "product-$i-b";
}
$img = array();
foreach ( $names as $n ) {
	$img[ $n ] = mw_media( "$n.jpg", $mw_src, $log );
}

// ---- 2. Top-level product categories (docs/CATEGORIES.md) ------------------
$cat_ids = array();
$order   = 0;
foreach ( $cats as $slug => $c ) {
	$term = get_term_by( 'slug', $slug, 'product_cat' );
	if ( ! $term ) {
		$r = wp_insert_term( $c[0], 'product_cat', array( 'slug' => $slug, 'description' => $c[1] ) );
		if ( is_wp_error( $r ) ) {
			$log[] = "category $slug: " . $r->get_error_message();
			continue;
		}
		$tid = (int) $r['term_id'];
	} else {
		$tid = (int) $term->term_id;
	}
	if ( ! get_term_meta( $tid, 'thumbnail_id', true ) && $img[ 'cat-' . $slug ] ) {
		update_term_meta( $tid, 'thumbnail_id', $img[ 'cat-' . $slug ] );
	}
	update_term_meta( $tid, 'order', $order++ );
	$cat_ids[ $slug ] = $tid;
}

// Sub-categories (docs/CATEGORIES.md, PRD §P1: the full tree is built now; only
// mirrors have products). The mega menu shows them as cards; a sub-category
// without its own image uses the parent's (woodshop-child functions.php).
$subcats = array(
	'wooden-mirrors'     => array(
		'floor-mirrors'       => 'آینه قدی',
		'wall-mirrors'        => 'آینه دیواری',
		'tabletop-mirrors'    => 'آینه رومیزی',
		'console-mirror-sets' => 'ست کنسول و آینه',
	),
	'wooden-serveware'   => array(
		'appetizer-dishes' => 'اردوخوری',
		'candy-nut-dishes' => 'شکلات‌خوری و آجیل‌خوری',
		'cake-stands'      => 'شیرینی‌خوری و رولت‌خوری',
		'fruit-bowls'      => 'میوه‌خوری',
		'bowls'            => 'کاسه و پیاله',
		'plates'           => 'بشقاب و پیش‌دستی',
		'trays'            => 'سینی',
		'sugar-bowls'      => 'قندان',
		'serving-sets'     => 'ست پذیرایی',
		'serving-risers'   => 'رایزر و استند پذیرایی',
	),
	'wooden-kitchenware' => array(
		'cutting-boards'   => 'تخته گوشت و تخته سرو',
		'utensils'         => 'قاشق، کفگیر و انبر',
		'spice-salt'       => 'ادویه‌دان و نمکدان',
		'wooden-colanders' => 'آبکش چوبی',
		'kitchen-tools'    => 'وردنه، گوشت‌کوب و هاون',
		'measuring-scoops' => 'سرتاس و پیمانه',
		'organizers'       => 'نظم‌دهنده و جاقاشقی',
		'wood-care'        => 'واکس و روغن چوب',
	),
	'coffee-tea'         => array(
		'coffee-bars'          => 'کافی‌بار',
		'espresso-accessories' => 'لوازم اسپرسو',
		'cups-mug-stands'      => 'فنجان، کوکسا و ماگ‌استند',
		'coasters'             => 'زیرلیوانی',
		'teapot-warmers'       => 'جاوارمر و قوری',
		'tea-boxes'            => 'جعبه چای و تی‌بگ',
	),
	'wooden-decor'       => array(
		'clocks'          => 'ساعت دیواری و رومیزی',
		'lamps'           => 'آباژور و روشنایی',
		'candle-holders'  => 'شمعدان',
		'incense-holders' => 'جاعودی',
		'planters'        => 'گلدان و زیرگلدانی',
		'wall-art'        => 'تابلو و آویز',
		'wall-shelves'    => 'شلف دیواری',
		'key-holders'     => 'جاکلیدی',
		'figurines'       => 'مجسمه و ماکت',
		'photo-frames'    => 'قاب و هولدر عکس',
		'ashtrays'        => 'زیرسیگاری',
	),
	'wooden-boxes'       => array(
		'serving-boxes'   => 'جعبه پذیرایی',
		'tissue-boxes'    => 'جعبه دستمال کاغذی',
		'gift-boxes'      => 'جعبه هدیه و جواهر',
		'cutlery-boxes'   => 'جعبه قاشق و چنگال',
		'wooden-buckets'  => 'سطل چوبی',
		'fuse-box-covers' => 'جعبه فیوز و کنتور',
	),
	'wooden-furniture'   => array(
		'coffee-tables'         => 'میز جلومبلی',
		'side-tables'           => 'میز عسلی',
		'tv-stands'             => 'میز تلویزیون',
		'dining-tables'         => 'میز ناهارخوری',
		'folding-tables-chairs' => 'میز و صندلی تاشو',
	),
	'wooden-toys'        => array(
		'puzzles' => 'پازل',
	),
);
// Removed by the owner (1405/08/28): not in mano-store.com or the first brief.
foreach ( array( 'consoles', 'educational-toys' ) as $gone ) {
	$t = get_term_by( 'slug', $gone, 'product_cat' );
	if ( $t && 0 === (int) $t->count ) {
		wp_delete_term( (int) $t->term_id, 'product_cat' );
	}
}
$subcat_ids = array();
foreach ( $subcats as $parent_slug => $children ) {
	if ( empty( $cat_ids[ $parent_slug ] ) ) {
		continue;
	}
	$sub_order = 0;
	foreach ( $children as $slug => $name ) {
		$term = get_term_by( 'slug', $slug, 'product_cat' );
		if ( $term ) {
			$tid = (int) $term->term_id;
		} else {
			$r = wp_insert_term( $name, 'product_cat', array( 'slug' => $slug, 'parent' => $cat_ids[ $parent_slug ] ) );
			if ( is_wp_error( $r ) ) {
				$log[] = "sub-category $slug: " . $r->get_error_message();
				continue;
			}
			$tid = (int) $r['term_id'];
		}
		update_term_meta( $tid, 'order', $sub_order++ );
		$subcat_ids[ $parent_slug ][ $slug ] = $tid;
	}
}

// ---- 3. Static pages --------------------------------------------------------
/**
 * True when a page/block still holds exactly what this script last wrote.
 * `_mw_hash` is the md5 of the generated content. Posts from older runs have
 * no hash: they count as untouched only if no revision was saved after the
 * script wrote them (the owner's edits in WP admin or UX Builder add one).
 */
function mw_is_untouched( WP_Post $post ): bool {
	if ( ! get_post_meta( $post->ID, '_mw_generated', true ) ) {
		return false;
	}
	$hash = get_post_meta( $post->ID, '_mw_hash', true );
	if ( $hash ) {
		return md5( $post->post_content ) === $hash;
	}
	return count( wp_get_post_revisions( $post->ID, array( 'fields' => 'ids' ) ) ) <= 1;
}

function mw_mark_generated( int $id ): void {
	update_post_meta( $id, '_mw_generated', 1 );
	update_post_meta( $id, '_mw_hash', md5( (string) get_post_field( 'post_content', $id, 'raw' ) ) );
}

function mw_page( $slug, $title, $content, $template = '' ) {
	$page = get_page_by_path( $slug );
	$data = array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_name'    => $slug,
		'post_title'   => $title,
		'post_content' => $content,
	);
	if ( $page ) {
		$data['ID'] = $page->ID;
		// Never overwrite a page the owner has already edited.
		if ( ! mw_is_untouched( $page ) ) {
			return (int) $page->ID;
		}
		$id = wp_update_post( wp_slash( $data ) );
	} else {
		$id = wp_insert_post( wp_slash( $data ) );
	}
	mw_mark_generated( $id );
	if ( $template ) {
		update_post_meta( $id, '_wp_page_template', $template );
	}
	return (int) $id;
}

$soon = '<p>متن این صفحه به‌زودی تکمیل می‌شود.</p>';
$pages = array(
	'about-us'        => mw_page( 'about-us', 'درباره ما', "<p>مهرآچوب کارگاهی کوچک است که محصولات چوبی را با دست و از چوب طبیعی می‌سازد.</p>\n$soon" ),
	'contact-us'      => mw_page( 'contact-us', 'تماس با ما', "<p>آدرس: تهران، بازار شوش</p>\n$soon" ),
	'faq'             => mw_page( 'faq', 'سوالات متداول', $soon ),
	'shipping'        => mw_page( 'shipping', 'شیوه ارسال', $soon ),
	'returns'         => mw_page( 'returns', 'شرایط بازگرداندن کالا', $soon ),
	'terms'           => mw_page( 'terms', 'قوانین و مقررات', $soon ),
	'wholesale'       => mw_page(
		'wholesale',
		'فروش عمده و همکاری',
		"<p>مهرآچوب محصولات چوبی خود را به فروشگاه‌ها، معماران، طراحان داخلی و پروژه‌ها به‌صورت عمده عرضه می‌کند.</p>\n<ul><li>قیمت ویژه‌ی همکار</li><li>ساخت سفارشی در ابعاد و رنگ دلخواه</li><li>ارسال بار به سراسر کشور</li></ul>\n<p>برای دریافت کاتالوگ و قیمت همکاری با ما تماس بگیرید. (شماره‌ی تماس و فرم درخواست به‌زودی اضافه می‌شود.)</p>"
	),
);

// ---- 4. Homepage (DESIGN §4, 10 sections) ------------------------------------
$cat_link = static fn( $slug ) => '/product-category/' . $slug . '/';

$cat_cols = '';
foreach ( $cats as $slug => $c ) {
	$soon_tag  = 'wooden-mirrors' === $slug ? '' : '<span class="mw-soon">به‌زودی</span>';
	$cat_cols .= sprintf(
		'[col span="3" span__sm="6" class="mw-cat"][ux_image id="%d" image_size="large" link="%s"]<p class="mw-cat-name"><a href="%s">%s</a>%s</p>[/col]',
		$img[ 'cat-' . $slug ],
		$cat_link( $slug ),
		$cat_link( $slug ),
		$c[0],
		$soon_tag
	);
}

// Line icons from the child theme (Lucide, ISC: woodshop-child/assets/icons/LICENSE).
$icon = static function ( $name ) {
	$file = get_theme_root() . '/woodshop-child/assets/icons/' . $name . '.svg';
	$svg  = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
	$svg  = trim( preg_replace( array( '/<!--.*?-->/s', '/\s+/' ), array( '', ' ' ), $svg ) );
	$svg  = str_replace( array( 'width="24"', 'height="24"', '<svg ' ), array( 'width="40"', 'height="40"', '<svg aria-hidden="true" ' ), $svg );
	return $svg;
};
$benefits = array(
	array( $icon( 'trees' ), 'چوب طبیعی', 'چوب انتخاب‌شده و خشک‌شده، بدون روکش پلاستیکی' ),
	array( $icon( 'shopping-bag' ), 'عمده و تکی', 'از خرید یک قطعه تا سفارش عمده‌ی فروشگاه‌ها' ),
	array( $icon( 'shield-check' ), 'ضمانت اصالت', 'ضمانت جنس چوب و کیفیت ساخت' ),
	array( $icon( 'truck' ), 'ارسال امن', 'بسته‌بندی محکم و ارسال به سراسر کشور' ),
);
$benefit_cols = '';
foreach ( $benefits as $b ) {
	$benefit_cols .= sprintf( '[col span="3" span__sm="6" align="center"]<div class="mw-benefit">%s<h4>%s</h4><p>%s</p></div>[/col]', $b[0], $b[1], $b[2] );
}

$tags = array(
	array( 'آینه گرد چوبی', $cat_link( 'wooden-mirrors' ) ),
	array( 'آینه قدی', $cat_link( 'wooden-mirrors' ) ),
	array( 'آینه کنسول', $cat_link( 'wooden-mirrors' ) ),
	array( 'تخته سرو', $cat_link( 'wooden-serveware' ) ),
	array( 'سینی چوبی', $cat_link( 'wooden-serveware' ) ),
	array( 'تخته برش', $cat_link( 'wooden-kitchenware' ) ),
	array( 'کافی بار', $cat_link( 'coffee-tea' ) ),
	array( 'جعبه هدیه چوبی', $cat_link( 'wooden-boxes' ) ),
	array( 'اسباب‌بازی چوبی', $cat_link( 'wooden-toys' ) ),
);
$tag_html = '<ul class="mw-tags">';
foreach ( $tags as $t ) {
	$tag_html .= sprintf( '<li><a href="%s">%s</a></li>', $t[1], $t[0] );
}
$tag_html .= '</ul>';

$now = array(
	array( 'now-1', 'آینه‌های گرد', 'برای ورودی و راهرو', $cat_link( 'wooden-mirrors' ) ),
	array( 'now-2', 'ظروف پذیرایی', 'به‌زودی', $cat_link( 'wooden-serveware' ) ),
	array( 'now-3', 'کالکشن جدید', 'قاب‌های تیره و مینیمال', $cat_link( 'wooden-mirrors' ) ),
);
$now_cols = '';
foreach ( $now as $n ) {
	$now_cols .= sprintf(
		'[col span="4" span__sm="12" class="mw-now"][ux_banner height="520px" height__sm="420px" bg="%d" bg_size="large" bg_pos="50%% 65%%" link="%s" hover="zoom"][/ux_banner]<h3 class="mw-now-title"><a href="%s">%s</a></h3><p class="mw-now-sub">%s</p>[/col]',
		$img[ $n[0] ],
		$n[3],
		$n[3],
		$n[1],
		$n[2]
	);
}

$home_img = array();
foreach ( array( 'mirror-feature', 'serve-table', 'studio-bowls', 'studio-trays', 'studio-boards', 'studio-utensils', 'coffee-wide', 'space-kitchen', 'space-dining', 'space-living', 'space-entry', 'wholesale', 'footer' ) as $mw_n ) {
	$home_img[ $mw_n ] = mw_doc_photo( 'home/mehrachoob-home-' . $mw_n . '.jpg', '', $log );
}

$home = implode(
	"\n",
	array(
		// 1. Hero
		// Hero modelled on tikamoon.co.uk (checked 1405/08/27): full-screen
		// autoplay slider under a transparent header, black overlay that is
		// 52% at the top and gone by 40% of the height, white centred text and
		// one button near the bottom. Our slides are images with slow Ken Burns
		// motion; add video_mp4="..." to a banner when a video exists.
		// Owner, 1405/09/05: one photo (wooden bowls, assets/img/hero-bowls.jpg)
		// instead of the slider; dark edges that fade to the centre (style.css).
		sprintf(
			'[ux_banner height="760px" bg="%d" bg_size="original" bg_pos="50%% 62%%" bg_overlay="rgba(0,0,0,0.05)" class="mw-hero"][text_box width="60" width__sm="90" position_x="50" position_y="85" text_align="center" animate="fadeInUp"]<p class="mw-hero-kicker">مهرآچوب · پخش عمده و تکی</p><h1>آینه و محصولات دکوراتیو چوبی</h1>[button text="مشاهده محصولات" link="/shop/" class="mw-light" size="larger"][/text_box][/ux_banner]',
			mw_theme_photo( 'hero-bowls.jpg', 'کاسه‌های چوبی روی میز آشپزخانه', $log )
		),
		// Owner, 1405/09/07 (round 2): one warm page colour, sections 80px,
		// one bold forest-green band, promises moved down above the footer,
		// no workshop section (there is no own workshop).
		// 2. Categories: one row of lifestyle cards (inc/worlds.php).
		'[section class="mw-section mw-home mw-worlds-section"][mw_worlds][/section]',
		// 3. Mirrors: arched photo, short text, then the best-selling mirrors.
		sprintf(
			'[section class="mw-section mw-home mw-rule"][mw_split img="%d" media="5" arch="1" eyebrow="آینه‌های مهرآچوب" title="قابی از چوب، برای نور خانه" link="wooden-mirrors" link_text="دیدن همه‌ی آینه‌ها"]آینه‌های قدی و دیواری با قاب چوب طبیعی، در فرم‌های آرک، گرد و دفرمه؛ برای ورودی، اتاق خواب و نشیمن.[/mw_split]<div class="container mw-subhead"><h3>محبوب‌ترین آینه‌ها</h3><a href="%s">همه‌ی آینه‌ها</a></div>[ux_products type="slider" slider_nav_style="simple" columns="4" columns__md="3" columns__sm="2" cat="%s" products="8" orderby="sales" show_cat="0" show_quick_view="0" equalize_box="true" image_height="100%%"][/section]',
			$home_img['mirror-feature'],
			$cat_link( 'wooden-mirrors' ),
			$cat_ids['wooden-mirrors'] ?? ''
		),
		// 4. Coffee corner as a full-width photo between mirrors and serving (owner, 1405/09/07, round 3).
		sprintf(
			'[section class="mw-section mw-bleed"][mw_band img="%d" tone="light" eyebrow="گوشه‌ی قهوه" title="صبح‌ها از اینجا شروع می‌شود" link="coffee-tea" link_text="خرید لوازم قهوه و چای" alt="گوشه‌ی قهوه با کافی‌بار چوبی"]کافی‌بار، لوازم اسپرسو، فنجان و جعبه‌ی چای؛ هر چه برای یک گوشه‌ی دنج قهوه لازم دارید، از چوب.[mw_chips cats="coffee-bars,espresso-accessories,cups-mug-stands,tea-boxes,teapot-warmers"][/mw_band][/section]',
			$home_img['coffee-wide']
		),
		// 5. Serving: four studio tiles, two by two (khayawoodware.com collections).
		sprintf(
			'[section class="mw-section mw-home"][mw_tiles title="ظروف سرو و پذیرایی" lead="کاسه، سینی، تخته و قاشق سرو؛ از چوب طبیعی، برای هر روز و مهمانی" items="%d|کاسه و میوه‌خوری|bowls;%d|سینی و بشقاب|trays;%d|تخته سرو|cutting-boards;%d|قاشق و ابزار سرو|utensils"][/section]',
			$home_img['studio-bowls'],
			$home_img['studio-trays'],
			$home_img['studio-boards'],
			$home_img['studio-utensils']
		),
		// 5b. Special offers: a promo photo tile and three product cards; hidden until four
		// products are on sale, editors see a marked preview (inc/home-sections.php).
		sprintf(
			'[section class="mw-section mw-home mw-offers-band"][mw_offers img="%d" title="پیشنهادهای ویژه" eyebrow="تخفیف" lead="منتخبی از محصولات چوبی با قیمت ویژه" link="/shop/" min="4" limit="3" preview="1"][/section]',
			$home_img['serve-table']
		),
		// 6. Shop by space (nkuku): hovering a space shows its photo.
		sprintf(
			'[section class="mw-section mw-home"][mw_spaces title="هر گوشه‌ی خانه را با چوب گرم کنید" lead="از آشپزخانه و میز ناهار تا نشیمن و ورودی؛ فضا را انتخاب کنید و قطعه‌های چوبی مناسبش را ببینید." items="%d|آشپزخانه|wooden-kitchenware|تخته، قاشق و ابزار چوبی برای آشپزی هر روز;%d|ناهارخوری|wooden-serveware|ظرف‌های سرو و پذیرایی برای سفره;%d|نشیمن|wooden-decor|دکور، میز و جزئیاتی که خانه را گرم می‌کند;%d|ورودی|wooden-mirrors|آینه و جزئیاتی برای اولین نگاه به خانه"][/section]',
			$home_img['space-kitchen'],
			$home_img['space-dining'],
			$home_img['space-living'],
			$home_img['space-entry']
		),
		// 7. The one bold band: wholesale on forest green (marketing only: no wholesale prices, PRD P6 gate stays off).
		sprintf(
			'[section class="mw-section mw-home mw-dark"][mw_split img="%d" media="6" ratio="5/4" reverse="1" eyebrow="فروش عمده و همکاری" title="برای فروشگاه‌ها، معماران و طراحان داخلی" link="/wholesale/" link_text="درخواست همکاری"]آینه‌ها و محصولات چوبی مهرآچوب را برای فروشگاه یا پروژه‌ی خود به‌صورت عمده سفارش دهید.<ul class="mw-checks"><li>قیمت ویژه‌ی همکار</li><li>سفارش در ابعاد و رنگ دلخواه</li><li>ارسال بار به سراسر کشور</li></ul>[/mw_split][/section]',
			$home_img['wholesale']
		),
		// 8. Popular searches
		'[section class="mw-section mw-home mw-searches"]<div class="container"><header class="mw-head"><h2 class="mw-head__title">بیشتر جستجو می‌شود</h2></header>' . $tag_html . '</div>[/section]',
		// 9. Promises, just above the footer (inc/home-sections.php).
		'[section class="mw-section mw-trust"][mw_trust][/section]',
	)
);
// 10. Footer is the "mw-footer" block below.

// Transparent header over the hero, like the reference.
$pages['home'] = mw_page( 'home', 'خانه', $home, '' ); // Solid header (owner, 1405/08/28).

// ---- 5. Footer block ---------------------------------------------------------
// Its own bright daylight photo (walnut sideboard, round mirror) under the hero's warm
// brown, light enough to see the photo; never burnt or near-black (owner, 1405/09/07).
$footer = '[section class="mw-footer mw-footer--dark" bg="' . $home_img['footer'] . '" bg_size="original" bg_pos="50% 50%" bg_color="#2a1a0e" bg_overlay="rgba(34, 20, 10, 0.6)" padding="96px" padding__sm="56px"][row][col span="4" span__sm="12"]<span class="mw-footer__mark" role="img" aria-label="مهرآچوب" style="--mw-wordmark:url(' . get_stylesheet_directory_uri() . '/assets/img/wordmark-fa.png)"></span><p class="mw-muted">پخش عمده و تکی آینه، ظروف و محصولات دکوراتیو چوبی.</p><p class="mw-muted">تهران، بازار شوش</p><p><strong>عضویت پیامکی</strong><br><span class="mw-muted">به‌زودی: خبر محصولات جدید و تخفیف‌ها را پیامکی بگیرید.</span></p>[/col][col span="2" span__sm="6"]<h3>فروشگاه</h3><ul class="mw-links">';
foreach ( array_slice( $cats, 0, 5, true ) as $slug => $c ) {
	$footer .= sprintf( '<li><a href="%s">%s</a></li>', $cat_link( $slug ), $c[0] );
}
$footer .= '</ul>[/col][col span="2" span__sm="6"]<h3>راهنمای خرید</h3><ul class="mw-links"><li><a href="/shipping/">شیوه ارسال</a></li><li><a href="/returns/">شرایط بازگرداندن</a></li><li><a href="/faq/">سوالات متداول</a></li><li><a href="/terms/">قوانین و مقررات</a></li></ul>[/col][col span="2" span__sm="6"]<h3>مهرآچوب</h3><ul class="mw-links"><li><a href="/about-us/">درباره ما</a></li><li><a href="/wholesale/">فروش عمده و همکاری</a></li><li><a href="/contact-us/">تماس با ما</a></li><li><a href="/my-account/">حساب کاربری</a></li></ul>[/col][col span="2" span__sm="6"]<h3>نماد اعتماد</h3><div class="mw-enamad">جای نماد اینماد</div>[/col][/row][/section]';

$block = get_page_by_path( 'mw-footer', OBJECT, 'blocks' );
$bdata = array(
	'post_type'    => 'blocks',
	'post_status'  => 'publish',
	'post_name'    => 'mw-footer',
	'post_title'   => 'فوتر مهرآچوب',
	'post_content' => $footer,
);
$block_free = ! $block || mw_is_untouched( $block );
if ( $block ) {
	$bdata['ID'] = $block->ID;
	$block_id    = $block_free ? wp_update_post( wp_slash( $bdata ) ) : $block->ID;
} else {
	$block_id = wp_insert_post( wp_slash( $bdata ) );
}
if ( $block_free ) {
	mw_mark_generated( (int) $block_id );
}

// ---- 6. Main menu ------------------------------------------------------------
// Structure modelled on walnutaddicted.com (checked 1405/08/27): one item per
// category whose sub-categories open as a full-width row of image cards
// (Flatsome "Full width" design, styled in woodshop-child), then «فروش عمده».
// Owner (1405/08/28): no «همه محصولات», «پشتیبانی» or «درباره ما» in the menu;
// those pages are linked from the footer block (step 5). Earlier runs added
// them, so they are removed here.
// Idempotent: existing items are found and kept (owner titles are not changed);
// only their position and dropdown design are set.
$menu_name = 'منوی اصلی';
$menu      = wp_get_nav_menu_object( $menu_name );
$menu_id   = $menu ? (int) $menu->term_id : (int) wp_create_nav_menu( $menu_name );

$mw_menu_pos = 0;
/**
 * Find or create one menu item and put it at the next position.
 *
 * @param int    $menu_id Menu term id.
 * @param int    $parent  Parent menu item id (0 = top level).
 * @param string $type    'taxonomy', 'post_type' or 'custom'.
 * @param string $object  'product_cat', 'page' or 'custom'.
 * @param int    $oid     Term or post id (0 for custom links).
 * @param string $title   Title for a new item ('' = the term or page name).
 * @param string $url     URL for custom links.
 * @param int    $pos     Position counter (passed by reference).
 * @return int Menu item id.
 */
function mw_menu_item( $menu_id, $parent, $type, $object, $oid, $title, $url, &$pos ) {
	foreach ( wp_get_nav_menu_items( $menu_id, array( 'post_status' => 'any' ) ) ?: array() as $item ) {
		$same = 'custom' === $type
			? ( 'custom' === $item->type && $item->title === $title )
			: ( $item->object === $object && (int) $item->object_id === $oid );
		if ( $same && (int) $item->menu_item_parent === $parent ) {
			wp_update_post( array( 'ID' => $item->ID, 'menu_order' => ++$pos ) );
			return (int) $item->ID;
		}
	}
	$args = array(
		'menu-item-type'      => $type,
		'menu-item-object'    => $object,
		'menu-item-object-id' => $oid,
		'menu-item-parent-id' => $parent,
		'menu-item-position'  => ++$pos,
		'menu-item-status'    => 'publish',
	);
	if ( '' !== $title ) {
		$args['menu-item-title'] = $title;
	}
	if ( 'custom' === $type ) {
		$args['menu-item-url'] = $url;
	}
	$id = wp_update_nav_menu_item( $menu_id, 0, $args );
	return is_wp_error( $id ) ? 0 : (int) $id;
}

// Items the owner removed from the menu (1405/08/28).
$shop_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
$removed = array( $shop_id, $pages['about-us'] );
foreach ( wp_get_nav_menu_items( $menu_id, array( 'post_status' => 'any' ) ) ?: array() as $item ) {
	$is_support = 'custom' === $item->type && 'پشتیبانی' === $item->title;
	$is_page    = 'page' === $item->object && in_array( (int) $item->object_id, $removed, true ) && 0 === (int) $item->menu_item_parent;
	if ( $is_support || $is_page ) {
		foreach ( wp_get_nav_menu_items( $menu_id, array( 'post_status' => 'any' ) ) ?: array() as $child ) {
			if ( (int) $child->menu_item_parent === (int) $item->ID ) {
				wp_delete_post( $child->ID, true );
			}
		}
		wp_delete_post( $item->ID, true );
	}
}

// Short menu labels (owner, 1405/08/28: one line per item, like Walnut). The
// category names stay long for category pages and SEO; only the menu item
// title is short. A title the owner already typed in the menu is kept.
$mw_short = array(
	'wooden-mirrors'        => 'آینه',
	'wooden-serveware'      => 'پذیرایی',
	'wooden-kitchenware'    => 'آشپزخانه',
	'coffee-tea'            => 'قهوه و چای',
	'wooden-decor'          => 'دکوراسیون',
	'wooden-boxes'          => 'جعبه',
	'wooden-furniture'      => 'میز و مبلمان',
	'wooden-toys'           => 'اسباب‌بازی',
	'candy-nut-dishes'      => 'شکلات و آجیل‌خوری',
	'cake-stands'           => 'شیرینی‌خوری',
	'serving-risers'        => 'رایزر و استند',
	'cutting-boards'        => 'تخته گوشت و سرو',
	'utensils'              => 'قاشق و کفگیر',
	'kitchen-tools'         => 'وردنه و گوشت‌کوب',
	'organizers'            => 'نظم‌دهنده',
	'wood-care'             => 'واکس چوب',
	'cups-mug-stands'       => 'فنجان و ماگ',
	'teapot-warmers'        => 'جاوارمر',
	'tea-boxes'             => 'جعبه چای',
	'clocks'                => 'ساعت',
	'lamps'                 => 'آباژور',
	'planters'              => 'گلدان',
	'figurines'             => 'مجسمه',
	'photo-frames'          => 'قاب عکس',
	'tissue-boxes'          => 'جعبه دستمال',
	'gift-boxes'            => 'جعبه هدیه',
	'cutlery-boxes'         => 'جعبه قاشق',
	'fuse-box-covers'       => 'جعبه فیوز',
	'folding-tables-chairs' => 'میز تاشو',
);
$mw_label = static function ( int $item_id, int $term_id ) use ( $mw_short ): void {
	$term = get_term( $term_id, 'product_cat' );
	if ( ! $item_id || ! $term instanceof WP_Term || empty( $mw_short[ $term->slug ] ) || '' !== get_post_field( 'post_title', $item_id ) ) {
		return;
	}
	wp_update_post( array( 'ID' => $item_id, 'post_title' => $mw_short[ $term->slug ] ) );
};

foreach ( $cat_ids as $slug => $tid ) {
	$top = mw_menu_item( $menu_id, 0, 'taxonomy', 'product_cat', $tid, '', '', $mw_menu_pos );
	if ( ! $top ) {
		continue;
	}
	update_post_meta( $top, '_menu_item_design', 'full-width' );
	$mw_label( $top, $tid );
	foreach ( $subcat_ids[ $slug ] ?? array() as $sub_tid ) {
		$mw_label( mw_menu_item( $menu_id, $top, 'taxonomy', 'product_cat', $sub_tid, '', '', $mw_menu_pos ), $sub_tid );
	}
}
mw_menu_item( $menu_id, 0, 'post_type', 'page', $pages['wholesale'], 'فروش عمده', '', $mw_menu_pos );

$locations                   = get_theme_mod( 'nav_menu_locations', array() );
$locations['primary']        = $menu_id;
$locations['primary_mobile'] = $menu_id;
set_theme_mod( 'nav_menu_locations', $locations );

// ---- 7. Reading settings, sample content -------------------------------------
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $pages['home'] );
foreach ( array( 'hello-world' => 'post', 'sample-page' => 'page' ) as $slug => $type ) {
	$p = get_page_by_path( $slug, OBJECT, $type );
	if ( $p && 'publish' === $p->post_status ) {
		wp_trash_post( $p->ID ); // Trash, not delete: recoverable.
	}
}

// ---- 8. Flatsome theme mods (header, colours, shop, footer) ------------------
$mods = array(
	// Colours (docs/brand/colour-scales.json).
	'color_primary'               => '#1E0D05',
	'color_secondary'             => '#354A3E',
	'color_alert'                 => '#A84B24',
	'color_success'               => '#2F7D4F',
	'color_texts'                 => '#1E0D05',
	'type_headings_color'         => '#1E0D05',
	'button_radius'               => '0px',
	'site_width'                  => '1320',
	// Fonts: Estedad is self-hosted by the child theme; stop Google Fonts.
	'disable_fonts'               => 1,
	// Header (owner, 1405/09/05: reference tikamoon.co.uk, RTL). Black top bar
	// with one line; logo, wide search bar, store link + account + cart in the
	// main row; menu centred in a second row. Transparent over the homepage hero,
	// white on hover and when sticky (woodshop-child style.css). The logos are
	// media library images (docs/brand/web/): set site_logo, site_logo_dark and
	// site_logo_sticky to their attachment IDs, not URLs.
	'topbar_show'                 => 1,
	'topbar_bg'                   => '#1E0D05',
	'topbar_color'                => 'dark',
	'header_top_height'           => 32,
	'topbar_elements_left'        => array(),
	'topbar_elements_center'      => array( 'html' ),
	'topbar_elements_right'       => array(),
	'topbar_left'                 => 'مبلمان و لوازم چوب طبیعی · ارسال به سراسر ایران',
	'top_right_text'              => '<a class="mw-loc" href="/contact-us/"><span class="mw-pin" aria-hidden="true"></span>فروشگاه ما</a>',
	'header_height'               => 92,
	'logo_position'               => 'left', // Start side: the right in RTL.
	'logo_width'                  => 160,
	'header_bg'                   => '#FFFFFF',
	'header_color'                => 'light',
	'header_divider'              => 0,
	'header_elements_left'        => array( 'search-form' ),
	'header_elements_right'       => array( 'html-3', 'divider', 'account', 'cart' ),
	'header_search_style'         => 'lightbox',
	'header_search_categories'    => 0,
	'search_placeholder'          => 'جستجو در محصولات چوبی…',
	'account_icon_style'          => 'plain',
	'header_account_title'        => 0,
	'cart_icon'                   => 'bag', // Line bag icon (woodshop-child icons.css).
	'cart_icon_style'             => 'plain',
	'header_cart_style'           => 'off-canvas',
	'header_cart_title'           => 1,
	'header_cart_total'           => 0,
	'nav_style'                   => '',
	'nav_uppercase'               => 0,
	'nav_size'                    => 'default',
	'nav_spacing'                 => 'medium',
	// Second row: the menu, centred.
	'header_elements_bottom_left' => array(),
	'header_elements_bottom_center' => array( 'nav' ),
	'header_elements_bottom_right' => array(),
	// Mobile.
	'header_height_mobile'        => 64,
	'header_mobile_elements_left' => array( 'menu-icon' ),
	'header_mobile_elements_right' => array( 'search', 'cart' ),
	'header_mobile_elements_top'  => array( 'html' ),
	// Shop.
	'product_hover'               => 'fade_in_back',
	'product_box_category'        => 0,
	'product_box_rating'          => 0,
	'grid_style'                  => 'grid1',
	'bubble_style'                => 'style2',
	'category_shadow'             => 0,
	// Footer.
	'footer_block'                => $block_id,
	'footer_bottom_text'          => 'تمامی حقوق برای مهرآچوب محفوظ است.',
	'footer_left_text'            => 'تمامی حقوق برای مهرآچوب محفوظ است.',
	'footer_right_text'           => '',
	'footer_bottom_color'         => '#1E0D05',
	'payment_icons'               => array(),
	'cookie_notice'               => 0,
);
foreach ( $mods as $k => $v ) {
	set_theme_mod( $k, $v );
}

$result = array(
	'images'     => $img,
	'categories' => $cat_ids,
	'pages'      => $pages,
	'footer'     => $block_id,
	'menu'       => $menu_id,
	'stylesheet' => get_stylesheet(),
	'log'        => $log,
);
echo wp_json_encode( $result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
