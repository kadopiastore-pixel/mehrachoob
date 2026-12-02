<?php
/**
 * Catalog rules for the intake agent (docs/AUTOMATION-INTAKE.md, PRD FR-3.3).
 * Everything here is deterministic: parsing, category mapping, SKU and price.
 * Uncertain results are flagged for the owner, never guessed silently.
 */

declare( strict_types=1 );

const AGENT_DATA     = __DIR__ . '/data';
const AGENT_PRODUCTS = __DIR__ . '/products';
// Products already uploaded to the site move here: the owner has nothing left to do with their files.
const AGENT_DONE = AGENT_PRODUCTS . '/Done';

// Supplier codes (OPEN-QUESTIONS N8). Matched against the forward origin title.
const SUPPLIERS = array(
	'MAN' => array( 'مانو' ),
);

/**
 * Keyword → [CAT code, category slug, subcategory slug]. First match wins,
 * so specific phrases come before generic ones (e.g. «جا قاشقی» before «قاشق»).
 */
const CATEGORY_RULES = array(
	array( 'آینه', 'MIR', 'wooden-mirrors', '' ),
	array( 'جا ?قاشق', 'KIT', 'wooden-kitchenware', 'organizers' ),
	array( 'قندان', 'SRV', 'wooden-serveware', 'sugar-bowls' ),
	array( 'اردو', 'SRV', 'wooden-serveware', 'appetizer-dishes' ),
	array( 'شکلات|آجیل', 'SRV', 'wooden-serveware', 'candy-nut-dishes' ),
	array( 'شیرینی|رولت', 'SRV', 'wooden-serveware', 'cake-stands' ),
	array( 'میوه', 'SRV', 'wooden-serveware', 'fruit-bowls' ),
	array( 'سینی', 'SRV', 'wooden-serveware', 'trays' ),
	array( 'رایزر|استند پذیرایی', 'SRV', 'wooden-serveware', 'serving-risers' ),
	array( 'ست پذیرایی', 'SRV', 'wooden-serveware', 'serving-sets' ),
	array( 'کاسه|پیاله', 'SRV', 'wooden-serveware', 'bowls' ),
	array( 'بشقاب|پیش ?دستی', 'SRV', 'wooden-serveware', 'plates' ),
	array( 'تخته', 'KIT', 'wooden-kitchenware', 'cutting-boards' ),
	array( 'ادویه|نمک|بانکه', 'KIT', 'wooden-kitchenware', 'spice-salt' ),
	array( 'قاشق|کفگیر|ملاقه|انبر', 'KIT', 'wooden-kitchenware', 'utensils' ),
	array( 'وردنه|گوشت ?کوب|هاون', 'KIT', 'wooden-kitchenware', 'kitchen-tools' ),
	array( 'زیر ?لیوان', 'COF', 'coffee-tea', 'coasters' ),
	array( 'کافی ?بار', 'COF', 'coffee-tea', 'coffee-bars' ),
	array( 'فنجان|کوکسا|ماگ', 'COF', 'coffee-tea', 'cups-mug-stands' ),
	array( 'تی ?بگ|جعبه چای', 'COF', 'coffee-tea', 'tea-boxes' ),
	array( 'شمعدان', 'DEC', 'wooden-decor', 'candle-holders' ),
	array( 'جا ?عودی', 'DEC', 'wooden-decor', 'incense-holders' ),
	array( 'جا ?کلیدی', 'DEC', 'wooden-decor', 'key-holders' ),
	array( 'ساعت', 'DEC', 'wooden-decor', 'clocks' ),
	array( 'آباژور', 'DEC', 'wooden-decor', 'lamps' ),
	array( 'گلدان', 'DEC', 'wooden-decor', 'planters' ),
	array( 'شلف', 'DEC', 'wooden-decor', 'wall-shelves' ),
	array( 'مجسمه|ماکت', 'DEC', 'wooden-decor', 'figurines' ),
	array( 'جعبه', 'BOX', 'wooden-boxes', '' ),
	array( 'میز|صندلی|کنسول', 'FUR', 'wooden-furniture', '' ),
	array( 'پازل|اسباب ?بازی', 'TOY', 'wooden-toys', '' ),
);

/** Persian/Arabic digits to Latin. */
function fa_digits( string $s ): string {
	return strtr( $s, array_combine( preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ), array_merge( range( 0, 9 ), range( 0, 9 ) ) ) );
}

/**
 * Price text → integer toman. Dots are thousands separators; a value under
 * 100,000 means the post wrote thousand toman (e.g. «2.745 ت» = 2,745,000).
 * Returns [toman, flag|null].
 */
function parse_price( string $text ): array {
	$digits = preg_replace( '/[^0-9]/', '', fa_digits( $text ) );
	if ( '' === $digits ) {
		return array( 0, 'قیمت پیدا نشد' );
	}
	$n = (int) $digits;
	if ( $n < 100000 ) {
		return array( $n * 1000, null ); // Standard format of this channel.
	}
	return array( $n, null );
}

/**
 * Retail rule (owner, 1405/09/09; was × 1.5 from 1405/08/27): every price from the
 * Mano source + 30 % → cost × 1.3, rounded UP to 100,000 toman. Integers only.
 * Base (owner, 1405/09/10): the price on mano-store.com (price_base()); the
 * wholesale price from the Telegram post only when the site does not have it.
 */
function retail_price( int $cost ): int {
	if ( $cost <= 0 ) {
		return 0;
	}
	return intdiv( $cost * 13 + 10 * 100000 - 1, 10 * 100000 ) * 100000;
}

/**
 * Regular price (integer toman) of a supplier code on mano-store.com, via its
 * public Store API (product SKU = Mano's code). 0 when not listed or unreachable.
 */
function mano_site_price( string $code ): int {
	if ( '' === $code ) {
		return 0;
	}
	try {
		$r = agent_http( 'GET', 'https://mano-store.com/wp-json/wc/store/v1/products?sku=' . rawurlencode( $code ), null, array(), 60 );
	} catch ( Throwable $e ) {
		return 0;
	}
	foreach ( (array) json_decode( (string) ( $r['body'] ?? '' ), true ) as $p ) {
		if ( (string) ( $p['sku'] ?? '' ) === $code && isset( $p['prices']['regular_price'] ) ) {
			return intdiv( (int) $p['prices']['regular_price'], 10 ** (int) $p['prices']['currency_minor_unit'] );
		}
	}
	return 0;
}

/**
 * Price base for retail_price(): [toman, 'mano-site'|'wholesale'].
 * Mano products use the mano-store.com price; otherwise the post's wholesale price.
 */
function price_base( string $supplier, string $code, int $wholesale ): array {
	$site = 'MAN' === $supplier ? mano_site_price( $code ) : 0;
	return $site > 0 ? array( $site, 'mano-site' ) : array( $wholesale, 'wholesale' );
}

/** Map a product name to [CAT, category slug, subcategory slug] or null. */
function classify( string $name ): ?array {
	foreach ( CATEGORY_RULES as [ $pattern, $cat, $slug, $sub ] ) {
		if ( preg_match( '/' . $pattern . '/u', $name ) ) {
			return array( $cat, $slug, $sub );
		}
	}
	return null;
}

function supplier_code( string $origin ): ?string {
	foreach ( SUPPLIERS as $code => $needles ) {
		foreach ( $needles as $n ) {
			if ( str_contains( $origin, $n ) ) {
				return $code;
			}
		}
	}
	return null;
}

/**
 * Our own short, clean product name from the supplier's title. Material, brand,
 * hashtags and emoji go (they are specs or noise: wood is in «جنس», sizes in
 * «ابعاد»); spelling and half-spaces are fixed. Deterministic, so the same post
 * always gives the same name; an admin can still rename it in Telegram.
 *   «ست کاسه پایه‌دار چوب گردو» → «ست کاسه پایه‌دار» · «جا قاشقی استوانه گردو» → «جاقاشقی استوانه»
 *   «شکلات خوری بزرگ» → «شکلات‌خوری بزرگ» · «جاعودی آدم برفی الاف» → «جاعودی آدم برفی»
 */
function clean_name( string $name ): string {
	$woods = 'گردو|راش|روس|رابر|بلوط|ملچ|افرا|نارون|توسکا|زبان ?گنجشک|صنوبر|کاج|چنار|گلابی|آلبالو|زیتون|بامبو|ترمو';
	$n     = fa_digits( $name );
	$n     = preg_replace( '/#\S+/u', '', $n );                                   // Hashtags.
	$n     = preg_replace( '/[\p{So}\p{Sk}\x{FE0F}©*]+/u', ' ', $n );            // Emoji.
	$n     = preg_replace( '/\s*(از\s+)?چوب\s+(' . $woods . ')(\s+و\s+\S+)?/u', ' ', $n ); // «چوب گردو», «چوب روس و شیشه».
	$n     = preg_replace( '/\s+(' . $woods . '|ام ?دی ?اف|الاف|MDF)\s*$/iu', '', $n ); // A trailing material word.
	$n     = preg_replace( '/\s*برند\s+\S+/u', ' ', $n );                          // «برند دماوند».
	$n     = str_replace( 'آیینه', 'آینه', $n );
	$fix   = array(
		'/\bجا ?قاشقی/u'                                     => 'جاقاشقی',
		'/\bجا ?کلیدی/u'                                     => 'جاکلیدی',
		'/\bجا ?عودی/u'                                      => 'جاعودی',
		'/\bزیر ?لیوانی/u'                                   => 'زیرلیوانی',
		'/(\S)\s+(خوری|دان|دار|ای|تایی)(?=\s|$)/u'          => "$1\u{200C}$2", // «شکلات خوری» → «شکلات‌خوری», «شیشه ای» → «شیشه‌ای».
	);
	$n = preg_replace( array_keys( $fix ), array_values( $fix ), $n );
	$n = preg_replace( '/\s+/u', ' ', $n );
	return preg_replace( '/^[\s\-–—\/|،,]+|[\s\-–—\/|،,]+$/u', '', $n ); // trim() is byte-wise: it would cut Persian letters.
}

/** SKU of another product that already has this name, or null. */
function name_taken( string $name, string $base_sku ): ?string {
	foreach ( product_info_files() as $f ) {
		$i = json_decode( (string) file_get_contents( $f ), true );
		if ( ( $i['base_sku'] ?? '' ) !== $base_sku && $i['name'] === $name ) {
			return $i['sku'];
		}
	}
	return null;
}

/**
 * Parse a supplier caption like:
 *   🔹سینی دفرمه / ©کد: 17132 / 🔸 ابعاد: طول 39.5 / عرض 26.5 / ارتفاع 2.5 / 🌳 چوب گردو / 💰قیمت عمده: 1.475 ت
 * Variants: lines "- قطر 30: 2.745.000 ت / ©کد: 126114".
 */
function parse_caption( string $caption ): array {
	$c     = fa_digits( str_replace( "\r", '', $caption ) );
	$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $c ) ) ) );
	$clean = static fn( $s ) => trim( preg_replace( '/^[\p{So}\p{Sk}\x{FE0F}\s©,،*]+/u', '', $s ) );
	$first = $lines ? $clean( $lines[0] ) : '';

	$p = array(
		'name'        => clean_name( $first ),
		'source_name' => $first,
		'codes'      => array(),
		'dimensions' => '',
		'wood'       => '',
		'cost'       => 0,
		'variants'   => array(),
		'flags'      => array(),
	);

	foreach ( $lines as $i => $line ) {
		$l = $clean( $line );
		if ( preg_match( '/^-\s*(.+?)\s*:\s*([0-9.,\s]+)\s*(?:ت|تومان).*?کد\s*:?\s*([0-9]+)/u', $l, $m ) ) {
			[ $cost ]        = parse_price( $m[2] );
			$p['variants'][] = array( 'label' => trim( $m[1] ), 'cost' => $cost, 'code' => $m[3] );
			$p['codes'][]    = $m[3];
			continue;
		}
		if ( preg_match( '/کد\s*:?\s*([0-9]+)/u', $l, $m ) && 0 !== $i ) {
			$p['codes'][] = $m[1];
		} elseif ( preg_match( '/^ابعاد/u', $l ) ) {
			$p['dimensions'] = trim( preg_replace( '/^ابعاد\s*(حدودی)?\s*:?\s*/u', '', $l ) );
		} elseif ( '' === $p['dimensions'] && 0 !== $i && preg_match( '/^(قطر|ارتفاع|طول|عرض)[^:]*?[0-9]/u', $l ) ) {
			$p['dimensions'] = trim( preg_replace( '/\s+/u', ' ', str_replace( 'آیینه', 'آینه', $l ) ) ); // «قطر آیینه 80», no «ابعاد:» label.
		} elseif ( preg_match( '/^چوب/u', $l ) ) {
			$p['wood'] = trim( preg_replace( '/\s+/u', ' ', str_replace( ':', ' ', $l ) ) ); // «چوب : روس» → «چوب روس».
		} elseif ( preg_match( '/^قیمت[^:]*:\s*(.+)$/u', $l, $m ) && '' !== trim( $m[1] ) ) {
			[ $p['cost'], $flag ] = parse_price( $m[1] );
			if ( $flag ) {
				$p['flags'][] = $flag;
			}
		}
	}
	$p['codes'] = array_values( array_unique( $p['codes'] ) );
	if ( ! $p['codes'] ) {
		$p['flags'][] = 'کد تأمین‌کننده پیدا نشد';
	}
	if ( ! $p['cost'] && ! $p['variants'] ) {
		$p['flags'][] = 'قیمت پیدا نشد';
	}
	if ( ! $p['dimensions'] ) {
		$p['flags'][] = 'ابعاد ندارد';
	}
	return $p;
}

/**
 * Size codes (owner, 1405/08/27): N = normal / single size; sized variants
 * get S, M, L by their first number (smallest first). Two sizes → S + L,
 * three → S + M + L; more than three get XL, XXL and a flag for the owner.
 *
 * @param array $labels Variant labels such as «قطر 30».
 * @return array<int,string> Size code per label index.
 */
function size_codes( array $labels ): array {
	$num = static fn( string $l ): float => preg_match( '/([0-9]+(?:\.[0-9]+)?)/', $l, $m ) ? (float) $m[1] : 0.0;
	$idx = array_keys( $labels );
	usort( $idx, static fn( $a, $b ) => $num( $labels[ $a ] ) <=> $num( $labels[ $b ] ) );
	$seq = match ( count( $labels ) ) {
		0       => array(),
		1       => array( 'N' ),
		2       => array( 'S', 'L' ),
		3       => array( 'S', 'M', 'L' ),
		default => array_slice( array( 'S', 'M', 'L', 'XL', 'XXL', 'XXXL' ), 0, count( $labels ) ),
	};
	$out = array();
	foreach ( $idx as $rank => $i ) {
		$out[ $i ] = $seq[ $rank ] ?? 'V' . ( $rank + 1 );
	}
	ksort( $out );
	return $out;
}

/**
 * Product SKU on the site: simple products {BASE}-N; a product with sizes
 * keeps {BASE} and each size is a variation {BASE}-S / -M / -L.
 */
function product_sku( string $base, bool $has_sizes ): string {
	return $has_sizes ? $base : "$base-N";
}

/** Persian names for category slugs (docs/CATEGORIES.md). */
const CATEGORY_NAMES = array(
	'wooden-mirrors' => 'آینه چوبی', 'wooden-serveware' => 'ظروف پذیرایی چوبی', 'wooden-kitchenware' => 'آشپزخانه چوبی',
	'coffee-tea' => 'قهوه و چای', 'wooden-decor' => 'دکوراسیون چوبی', 'wooden-boxes' => 'جعبه چوبی',
	'wooden-furniture' => 'میز و مبلمان چوبی', 'wooden-toys' => 'اسباب‌بازی چوبی',
	'appetizer-dishes' => 'اردوخوری', 'candy-nut-dishes' => 'شکلات‌خوری و آجیل‌خوری', 'cake-stands' => 'شیرینی‌خوری و رولت‌خوری',
	'fruit-bowls' => 'میوه‌خوری', 'bowls' => 'کاسه و پیاله', 'plates' => 'بشقاب و پیش‌دستی', 'trays' => 'سینی',
	'sugar-bowls' => 'قندان', 'serving-sets' => 'ست پذیرایی', 'serving-risers' => 'رایزر و استند پذیرایی',
	'cutting-boards' => 'تخته گوشت و تخته سرو', 'utensils' => 'قاشق، کفگیر و انبر', 'spice-salt' => 'ادویه‌دان و نمکدان',
	'kitchen-tools' => 'وردنه، گوشت‌کوب و هاون', 'organizers' => 'نظم‌دهنده و جاقاشقی',
	'coffee-bars' => 'کافی‌بار', 'cups-mug-stands' => 'فنجان، کوکسا و ماگ‌استند', 'tea-boxes' => 'جعبه چای و تی‌بگ', 'coasters' => 'زیرلیوانی',
	'clocks' => 'ساعت دیواری و رومیزی', 'lamps' => 'آباژور و روشنایی', 'candle-holders' => 'شمعدان', 'incense-holders' => 'جاعودی',
	'planters' => 'گلدان و زیرگلدانی', 'wall-shelves' => 'شلف دیواری', 'key-holders' => 'جاکلیدی', 'figurines' => 'مجسمه و ماکت',
);

function category_label( string $slug, string $sub = '' ): string {
	$p = CATEGORY_NAMES[ $slug ] ?? $slug;
	return $sub ? $p . ' › ' . ( CATEGORY_NAMES[ $sub ] ?? $sub ) : $p;
}

/** Latin digits → Persian digits for UI text. */
function to_fa( string $s ): string {
	return strtr( $s, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) );
}

function toman( int $n ): string {
	return to_fa( number_format( $n ) ) . ' تومان';
}

/**
 * Short description (owner, 1405/09/09): REQUIRED for every product the agent
 * uploads. It is the grey line under the name on product cards and beside the
 * price on the product page. An admin's own text (edit «توضیح کوتاه: …» in
 * Telegram) wins; otherwise «wood · size», the same rule as woodshop-core's
 * ListingRules::short_line(): «چوب گردو · ۴۰ × ۲۷ سانتی‌متر», whole cm.
 * '' only when there is neither wood nor size — then publishing is blocked.
 */
function short_description( array $info ): string {
	$own = trim( (string) ( $info['short_description'] ?? '' ) );
	if ( '' !== $own ) {
		return $own;
	}
	$wood = trim( (string) $info['wood'] );
	if ( '' !== $wood && ! str_contains( $wood, 'چوب' ) ) {
		$base = trim( (string) preg_replace( '/^بدنه\s+/u', '', $wood ) );
		$base = preg_replace( '/(ه[\x{200C} ]ای|(?<=..)ی)$/u', '', $base );
		$wood = 'ترکیب چوب و ' . trim( (string) $base );
	}
	$raw  = fa_digits( (string) $info['dimensions'] );
	$num  = static fn( string $k ): string => preg_match( '/' . $k . '\s*:?\s*([0-9.]+)/u', $raw, $m ) ? (string) (int) round( (float) $m[1] ) : '';
	[ $l, $w, $d, $h ] = array( $num( 'طول' ), $num( 'عرض' ), $num( 'قطر' ), $num( 'ارتفاع' ) );
	$size = '' !== $l && '' !== $w ? "$l × $w سانتی‌متر" : ( '' !== $d ? "قطر $d سانتی‌متر" : ( '' !== $h ? "ارتفاع $h سانتی‌متر" : '' ) );
	if ( '' === $size && $info['variants'] ) {
		$size = 'در ' . count( $info['variants'] ) . ' سایز';
	}
	return to_fa( implode( ' · ', array_filter( array( $wood, $size ) ) ) );
}

/** info.json of every product, open ones first, then the Done ones. */
function product_info_files(): array {
	return array_merge( glob( AGENT_PRODUCTS . '/*/info.json' ) ?: array(), glob( AGENT_DONE . '/*/info.json' ) ?: array() );
}

/**
 * Move a product uploaded to the site into products/Done/{SKU}. Returns the new
 * folder (or the old one when it is already there or the move failed).
 */
function product_done( string $dir ): string {
	if ( dirname( $dir ) === AGENT_DONE ) {
		return $dir;
	}
	@mkdir( AGENT_DONE, 0777, true );
	$to = AGENT_DONE . '/' . basename( $dir );
	if ( is_dir( $to ) || ! @rename( $dir, $to ) ) {
		echo date( 'H:i:s' ) . ' could not move ' . basename( $dir ) . " to Done (folder open in Explorer?)
";
		return $dir;
	}
	return $to;
}

function product_save( string $dir, array $info ): void {
	file_put_contents( "$dir/info.json", json_encode( $info, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
}

/** Ready-to-paste Gemini prompt for the owner (manual cover step). */
function write_prompt( string $dir, array $info ): void {
	$sku   = $info['sku'];
	$extra = '';
	if ( $info['variants'] ) {
		$extra = "\nIMPORTANT: this product is sold as SINGLE pieces in different sizes; the photos may show several sizes stacked or nested. Show exactly ONE piece, standing on its own, not stacked and not combined into a tiered stand.";
	} elseif ( preg_match( '/^ست|ست /u', $info['name'] ) ) {
		$extra = "\nThis product is a SET; show every piece of the set side by side, exactly as many pieces as in the references.";
	}
	file_put_contents(
		"$dir/PROMPT.txt",
		"1) Attach all {$sku}-source-*.jpg photos in Gemini (image model).\n2) Paste the prompt below.\n3) Save the result in THIS folder as: {$sku}-cover.png\n\n---\n"
		. COVER_PROMPT . $extra . "\n"
	);
}

/** Telegram link to a message in a private supergroup. */
function tg_link( int $chat_id, int $message_id ): string {
	return 'https://t.me/c/' . substr( (string) $chat_id, 4 ) . '/' . $message_id;
}

/**
 * The product card posted under the original post once a cover was checked:
 * verdict, then the extracted data exactly as it will appear on the site.
 */
function product_card( array $info, string $header, array $notes = array() ): string {
	$lines   = array( $header, '' );
	$lines[] = '📦 نام: ' . $info['name'];
	$lines[] = '🔖 SKU: ' . $info['sku'];
	$lines[] = '🗂 دسته: ' . category_label( $info['category'], $info['subcategory'] );
	if ( $info['variants'] ) {
		$lines[] = '💰 قیمت تکی:';
		foreach ( $info['variants'] as $v ) {
			$lines[] = "   • {$v['size']} ({$v['label']}): " . ( $v['retail'] ? toman( $v['retail'] ) : '—' ) . " — {$v['sku']}";
		}
	} else {
		$lines[] = '💰 قیمت تکی: ' . ( $info['retail'] ? toman( $info['retail'] ) : '—' );
	}
	$specs = array();
	if ( $info['dimensions'] ) {
		$specs[] = 'ابعاد (سانتی‌متر): ' . to_fa( $info['dimensions'] );
	}
	if ( $info['wood'] ) {
		$specs[] = 'جنس: ' . $info['wood'];
	}
	$specs[] = 'سایز: ' . ( $info['variants'] ? implode( '، ', array_map( static fn( $v ) => $v['size'] . ' = ' . to_fa( $v['label'] ), $info['variants'] ) ) : 'N (تک‌سایز)' );
	$short   = short_description( $info );
	$lines[] = '📝 توضیح کوتاه: ' . ( '' !== $short ? $short : '— (خالی؛ تا پر نشود منتشر نمی‌شود)' );
	$lines[] = '📐 مشخصات در سایت:';
	foreach ( $specs as $s ) {
		$lines[] = '   • ' . $s;
	}
	$all = array_values( array_unique( array_merge( $info['flags'] ?? array(), $notes ) ) );
	if ( $all ) {
		$lines[] = '⚠️ کسری‌ها و نکات:';
		foreach ( $all as $f ) {
			$lines[] = '   • ' . $f;
		}
	}
	return implode( "\n", $lines );
}

// ---- Registry: supplier code → SKU, so the same product never gets two SKUs ----

function registry_load(): array {
	$f = AGENT_DATA . '/registry.json';
	return is_file( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : array( 'next' => array(), 'items' => array(), 'seen' => array() );
}

function registry_save( array $r ): void {
	@mkdir( AGENT_DATA, 0777, true );
	file_put_contents( AGENT_DATA . '/registry.json', json_encode( $r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
}

/** Registry key for a post without a supplier code: its name without spaces, ZWNJ or emoji. */
function name_key( string $name ): string {
	return 'name:' . preg_replace( '/[\s\x{200C}\x{200F}\p{So}\p{P}]+/u', '', mb_strtolower( fa_digits( $name ) ) );
}

/** Base SKU {CAT}-{SUP}-{MODEL}, reused when any supplier code (or name key) was seen before. */
function assign_sku( array &$reg, string $cat, string $sup, array $codes ): array {
	foreach ( $codes as $code ) {
		$key = "$sup:$code";
		if ( isset( $reg['items'][ $key ] ) ) {
			return array( $reg['items'][ $key ], false );
		}
	}
	$prefix                  = "$cat-$sup";
	$n                       = ( $reg['next'][ $prefix ] ?? 0 ) + 1;
	$reg['next'][ $prefix ] = $n;
	$sku                     = sprintf( '%s-%03d', $prefix, $n );
	foreach ( $codes as $code ) {
		$reg['items'][ "$sup:$code" ] = $sku;
	}
	return array( $sku, true );
}
