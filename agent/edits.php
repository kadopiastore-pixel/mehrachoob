<?php
/**
 * Admins' fix requests in the inbox group, applied at once (bot.php is always
 * polling, so this runs within seconds of the message):
 *   - a reply under any message of a product (the supplier post or its album
 *     photos, the cover card, the bot's «what should change?» question or an
 *     earlier edit confirmation), e.g. «قیمت اینو بکن ۲.۵ میلیون»;
 *   - or any message that names a SKU, e.g. «SRV-MAN-005-N ابعاد طول ۴۵ عرض ۲۵».
 * Only human admins (creator/administrator) of the group may edit.
 *
 * A Gemini text model only works out WHICH field the admin means and copies the
 * admin's own words for the value. Prices are never produced by the model: the
 * model must quote the price words from the admin's message, the quote is checked
 * against the message, and parse_admin_price() turns it into integer toman
 * deterministically (docs/DEV-RULES.md: LLM output never sets a number on its own).
 *
 * After the edit: info.json is updated (with a log in "edits"), the product on the
 * site is updated if it was already uploaded, the card is rebuilt with the new
 * data and both buttons, and the bot replies with before → after.
 */

declare( strict_types=1 );

const SKU_PATTERN = '/\b([A-Z]{3}-[A-Z]{3}-\d{3}(?:-[A-Z]{1,4})?)\b/i';

/**
 * Admin price words → integer toman, or 0 when there is no price.
 *   «۲.۵ میلیون» / «2/5 م» → 2,500,000 · «۵ میلیون و ۹۰۰ هزار» → 5,900,000
 *   «850 هزار» → 850,000 · «2,450,000» → 2,450,000
 *   a bare number under 100,000 is thousand toman, as in the supplier posts: «2450» → 2,450,000.
 */
function parse_admin_price( string $text ): int {
	$s = fa_digits( $text );
	$s = strtr( $s, array( '٫' => '.', '٬' => ',', '،' => ',' ) );
	$s = preg_replace( '/(\d)\s*\/\s*(\d)/u', '$1.$2', $s ); // «۲/۵» is a decimal in Persian.
	// Small numbers in words before a unit: «دو و نیم میلیون» → «2.5 میلیون», «نیم میلیون» → «0.5 میلیون».
	$words = array( 'یک' => 1, 'دو' => 2, 'سه' => 3, 'چهار' => 4, 'پنج' => 5, 'شش' => 6, 'شیش' => 6, 'هفت' => 7, 'هشت' => 8, 'نه' => 9, 'ده' => 10 );
	$unit  = '(?=\s*(?:و\s*نیم\s*)?(?:میلیون|ملیون|هزار))';
	$s     = preg_replace_callback( '/(?<![\p{L}])(' . implode( '|', array_keys( $words ) ) . ')' . $unit . '/u', static fn( $m ) => (string) $words[ $m[1] ], $s );
	$s     = preg_replace( '/(\d+)\s*و\s*نیم\s*(میلیون|ملیون|هزار)/u', '$1.5 $2', $s );
	$s     = preg_replace( '/(?<![\p{L}\d.])نیم\s*(میلیون|ملیون|هزار)/u', '0.5 $1', $s );
	$total = 0;
	$found = false;
	// Each "<number> <unit>" chunk adds up: «۵ میلیون و ۹۰۰ هزار».
	if ( preg_match_all( '/(\d[\d.,]*)\s*(میلیون|ملیون|م(?![\p{L}])|هزار|k)/iu', $s, $mm, PREG_SET_ORDER ) ) {
		foreach ( $mm as $m ) {
			$unit   = preg_match( '/^(هزار|k)$/iu', $m[2] ) ? 1000 : 1000000;
			$total += decimal_times( $m[1], $unit );
			$found  = true;
		}
		// A bare number after a million chunk is thousand toman: «۵ میلیون و ۹۰۰».
		if ( preg_match( '/(?:میلیون|ملیون)\s*و\s*(\d{1,3})(?![\d.,]|\s*(?:هزار|k))/iu', $s, $tail ) ) {
			$total += (int) $tail[1] * 1000;
		}
		return $found ? $total : 0;
	}
	if ( ! preg_match( '/\d[\d.,]*/', $s, $m ) ) {
		return 0;
	}
	$n = (int) preg_replace( '/\D/', '', $m[0] );
	return $n < 100000 ? $n * 1000 : $n;
}

/**
 * «2.5» × unit in integers (no floats). With «میلیون» one dot/comma is always a
 * decimal point («۱.۴۷۵ میلیون» = 1,475,000); with «هزار» only 1–2 digits after it are.
 */
function decimal_times( string $num, int $unit ): int {
	$max = $unit >= 1000000 ? 6 : 2;
	if ( preg_match( '/^(\d+)[.,](\d{1,' . $max . '})$/', $num, $m ) ) {
		$frac = (int) str_pad( $m[2], 6, '0' );
		return (int) $m[1] * $unit + intdiv( $frac * $unit, 1000000 );
	}
	return (int) preg_replace( '/\D/', '', $num ) * $unit;
}

/** The product a message is about: a SKU it names, or the product of the message it replies to. */
function edit_target( array $m ): ?string {
	$text = (string) ( $m['text'] ?? $m['caption'] ?? '' );
	if ( preg_match( SKU_PATTERN, $text, $s ) ) {
		$sku = strtoupper( $s[1] );
		if ( product_dir( $sku ) ) {
			return $sku;
		}
		$base = preg_replace( '/-[A-Z]{1,4}$/', '', $sku ); // A variation SKU → its product.
		foreach ( array( $base, "$base-N" ) as $try ) {
			if ( product_dir( $try ) ) {
				return $try;
			}
		}
	}
	$reply = (int) ( $m['reply_to_message']['message_id'] ?? 0 );
	return $reply ? product_by_message( $reply ) : null;
}

/** Find the product that owns a group message id. */
function product_by_message( int $id ): ?string {
	foreach ( product_info_files() as $f ) {
		$i  = json_decode( (string) file_get_contents( $f ), true );
		$t  = $i['telegram'] ?? array();
		$ids = array_merge(
			array( (int) ( $t['message_id'] ?? 0 ), (int) ( $t['card']['message_id'] ?? 0 ), (int) ( $t['card']['photo_id'] ?? 0 ) ),
			array_map( 'intval', $t['msgs'] ?? array() ),
			array_map( 'intval', $t['album'] ?? array() )
		);
		if ( in_array( $id, $ids, true ) ) {
			return $i['sku'];
		}
	}
	// Another photo of the supplier album: find its album in the raw updates.
	$group = null;
	$raw   = glob( AGENT_DATA . '/raw/*.json' );
	foreach ( $raw as $f ) {
		$u = json_decode( (string) file_get_contents( $f ), true );
		$x = $u['message'] ?? $u['channel_post'] ?? array();
		if ( (int) ( $x['message_id'] ?? 0 ) === $id ) {
			$group = $x['media_group_id'] ?? null;
			break;
		}
	}
	if ( ! $group ) {
		return null;
	}
	foreach ( $raw as $f ) {
		$u = json_decode( (string) file_get_contents( $f ), true );
		$x = $u['message'] ?? $u['channel_post'] ?? array();
		if ( ( $x['media_group_id'] ?? null ) === $group && ( $x['caption'] ?? '' ) !== '' ) {
			return product_by_message( (int) $x['message_id'] );
		}
	}
	return null;
}

/**
 * Handle one group message if it is an edit request. Returns true when it was
 * one (handled or refused), so tg_collect() does not queue it as a new post.
 */
function handle_edit_message( array $m ): bool {
	if ( isset( $m['forward_origin'] ) || ! empty( $m['photo'] ) || ! empty( $m['document'] ) ) {
		return false; // Forwarded supplier posts and new photos are intake, not edits.
	}
	$text = trim( (string) ( $m['text'] ?? '' ) );
	$sku  = '' === $text ? null : edit_target( $m );
	if ( ! $sku ) {
		return false;
	}
	$chat = (int) $m['chat']['id'];
	$mid  = (int) $m['message_id'];
	if ( ! tg_is_admin( $m['from'] ?? array() ) ) {
		tg_reply( $chat, 'فقط مدیران گروه می‌توانند مشخصات محصول را اصلاح کنند.', $mid );
		return true;
	}
	$who  = tg_user_name( $m['from'] );
	$dir  = (string) product_dir( $sku );
	$info = json_decode( (string) file_get_contents( "$dir/info.json" ), true );

	[ $info, $changes, $problems ] = apply_edit( $info, edit_plan( $info, $text ), $text );

	if ( ! $changes ) {
		$msg = "🤔 {$info['sku']}: چیزی برای اصلاح پیدا نکردم.";
		$msg .= $problems ? "\n• " . implode( "\n• ", $problems ) : '';
		$msg .= "\nقابل اصلاح: نام، قیمت (کل یا هر سایز)، ابعاد، جنس، دسته. مثال: «قیمت ۲.۵ میلیون».";
		product_link_message( $info, tg_reply( $chat, $msg, $mid ) );
		product_save( $dir, $info );
		return true;
	}

	$info['edits']   = $info['edits'] ?? array();
	$info['edits'][] = array( 'at' => date( 'c' ), 'by' => array( 'id' => $m['from']['id'], 'name' => $who ), 'text' => $text, 'changes' => $changes );
	if ( 'needs_edit' === $info['status'] ) {
		$info['status'] = 'awaiting_approval';
	}

	$site = '';
	if ( ! empty( $info['wc_id'] ) && wc_ready() ) {
		try {
			wc_update_product( $info );
			$site = "\n🌐 در سایت هم به‌روز شد.";
		} catch ( Throwable $e ) {
			$site = "\n⚠️ به‌روزرسانی سایت ناموفق بود؛ با دکمه‌ی انتشار دوباره امتحان می‌شود.";
			$info['wc_dirty'] = true;
			echo date( 'H:i:s' ) . " {$info['sku']}: site update failed: " . $e->getMessage() . "\n";
		}
	} elseif ( 'waiting_cover' === $info['status'] || 'cover_rejected' === $info['status'] ) {
		$site = "\n🕚 کارت محصول بعد از کنترل کیفیت کاور، ساعت ۲۳ با همین مشخصات می‌آید.";
	}
	product_save( $dir, $info );
	try {
		refresh_card( $info );
	} catch ( Throwable $e ) {
		echo date( 'H:i:s' ) . " {$info['sku']}: card refresh failed: " . $e->getMessage() . "\n"; // e.g. «message is not modified».
	}

	$lines = array_map( static fn( $c ) => "• {$c['label']}: {$c['from']} ← {$c['to']}", $changes );
	$msg   = "✏️ اصلاح شد — {$info['sku']} (توسط $who)\n" . implode( "\n", $lines );
	$msg  .= $problems ? "\n⚠️ " . implode( "\n⚠️ ", $problems ) : '';
	$msg  .= $site;
	if ( in_array( $info['status'], array( 'awaiting_approval' ), true ) ) {
		$msg .= "\n✅ برای انتشار، دکمه‌ی «تأیید است، انتشار یابد» زیر کارت را بزنید.";
	}
	product_link_message( $info, tg_reply( $chat, $msg, $mid ) );
	product_save( $dir, $info );
	echo date( 'H:i:s' ) . " {$info['sku']}: edited by $who: " . implode( ' ; ', array_column( $changes, 'label' ) ) . "\n";
	return true;
}

/** Ask the text model which fields the admin wants changed. Values are copied from the message. */
function edit_plan( array $info, string $text ): array {
	$product = array(
		'sku'         => $info['sku'],
		'name'        => $info['name'],
		'category'    => $info['category'],
		'subcategory' => $info['subcategory'],
		'dimensions'  => $info['dimensions'],
		'wood'        => $info['wood'],
		'short'       => short_description( $info ),
		'price'       => $info['retail'],
		'sizes'       => array_map( static fn( $v ) => array( 'size' => $v['size'], 'sku' => $v['sku'], 'label' => $v['label'], 'price' => $v['retail'] ), $info['variants'] ),
	);
	$cats   = array();
	foreach ( CATEGORY_NAMES as $slug => $fa ) {
		$cats[] = "$slug = $fa";
	}
	$json   = json_encode( $product, JSON_UNESCAPED_UNICODE );
	$list   = implode( "\n", $cats );
	$prompt = <<<TXT
A store admin wrote a Persian message to change ONE wooden product in our shop. Work out what to change.
Current product (prices are integer toman):
$json

Category slugs (top categories and subcategories):
$list

Admin message:
"""$text"""

Fields you may change: name, price, dimensions, wood (material), short (the short description line under the product name), category.
Rules:
- Never invent or calculate a value. For name, dimensions, wood and short copy the new value from the message (fix only spacing).
- For price, do NOT write a number. Put in "price_text" the exact words of the message that give the new price (e.g. "۲.۵ میلیون" or "2450000 تومان"). If the price is for one size only, set "size" to that size code from "sizes" (S, M, L…); otherwise leave "size" empty.
- If the message asks for a relative change ("10% more", "۲۰۰ تومان گرانتر") or anything else you cannot copy as a final value, do not change it; explain in "problems" (Persian).
- For category give the slug from the list above (prefer a subcategory slug).
Answer as JSON only:
{"changes":[{"field":"name|price|dimensions|wood|short|category","value":"...","price_text":"...","size":""}],"problems":["short Persian note", ...]}
TXT;
	return gemini_json( $prompt );
}

/**
 * Apply the plan deterministically. Returns [info, changes for the reply, problems].
 * Prices come only from parse_admin_price() of words that really are in the admin's message.
 */
function apply_edit( array $info, array $plan, string $text ): array {
	$changes  = array();
	$problems = array_values( array_filter( array_map( 'strval', (array) ( $plan['problems'] ?? array() ) ) ) );
	$norm     = static fn( string $s ): string => preg_replace( '/\s+/u', '', fa_digits( $s ) );
	$parents  = array();
	foreach ( CATEGORY_RULES as [ , , $slug, $sub ] ) {
		if ( $sub ) {
			$parents[ $sub ] = $slug;
		}
	}

	foreach ( (array) ( $plan['changes'] ?? array() ) as $c ) {
		$field = (string) ( $c['field'] ?? '' );
		$value = trim( (string) ( $c['value'] ?? '' ) );
		switch ( $field ) {
			case 'short':
				if ( '' === $value || $value === short_description( $info ) ) {
					break;
				}
				$changes[]                 = array( 'field' => 'short', 'label' => 'توضیح کوتاه', 'from' => short_description( $info ) ?: '—', 'to' => $value );
				$info['short_description'] = $value;
				break;

			case 'name':
			case 'dimensions':
			case 'wood':
				if ( '' === $value || $value === $info[ $field ] ) {
					break;
				}
				$labels    = array( 'name' => 'نام', 'dimensions' => 'ابعاد', 'wood' => 'جنس' );
				$changes[] = array( 'field' => $field, 'label' => $labels[ $field ], 'from' => $info[ $field ] ?: '—', 'to' => $value );
				$info[ $field ] = $value;
				if ( 'dimensions' === $field ) {
					$info['flags'] = array_values( array_diff( $info['flags'] ?? array(), array( 'ابعاد ندارد' ) ) );
				}
				break;

			case 'price':
				$quote = trim( (string) ( $c['price_text'] ?? '' ) );
				if ( '' === $quote || ! str_contains( $norm( $text ), $norm( $quote ) ) ) {
					$problems[] = 'قیمت را دقیق در پیام پیدا نکردم؛ لطفاً عدد قیمت را بنویسید (مثلاً «قیمت ۲.۵ میلیون»).';
					break;
				}
				$price = parse_admin_price( $quote );
				if ( $price < 10000 ) {
					$problems[] = "«{$quote}» قیمت معتبری نیست.";
					break;
				}
				$size = strtoupper( trim( (string) ( $c['size'] ?? '' ) ) );
				if ( $info['variants'] ) {
					$hit = false;
					foreach ( $info['variants'] as &$v ) {
						if ( $size && $size !== $v['size'] && $size !== strtoupper( $v['sku'] ) ) {
							continue;
						}
						$hit = true;
						if ( $v['retail'] !== $price ) {
							$changes[]      = array( 'field' => 'price', 'label' => "قیمت سایز {$v['size']}", 'from' => $v['retail'] ? toman( $v['retail'] ) : '—', 'to' => toman( $price ), 'old' => $v['retail'], 'new' => $price );
							$v['retail']    = $price;
							$v['retail_by'] = 'admin';
						}
					}
					unset( $v );
					if ( ! $hit ) {
						$problems[] = "سایز «{$size}» در این محصول نیست.";
					}
				} elseif ( $info['retail'] !== $price ) {
					$changes[]           = array( 'field' => 'price', 'label' => 'قیمت', 'from' => $info['retail'] ? toman( $info['retail'] ) : '—', 'to' => toman( $price ), 'old' => $info['retail'], 'new' => $price );
					$info['retail']      = $price;
					$info['retail_by']   = 'admin';
				}
				$info['flags'] = array_values( array_diff( $info['flags'] ?? array(), array( 'قیمت پیدا نشد' ) ) );
				break;

			case 'category':
				if ( ! isset( CATEGORY_NAMES[ $value ] ) ) {
					if ( '' !== $value ) {
						$problems[] = "دسته‌ی «{$value}» در درخت دسته‌ها نیست.";
					}
					break;
				}
				[ $cat, $sub ] = isset( $parents[ $value ] ) ? array( $parents[ $value ], $value ) : array( $value, '' );
				if ( $cat === $info['category'] && $sub === $info['subcategory'] ) {
					break;
				}
				$changes[]           = array( 'field' => 'category', 'label' => 'دسته', 'from' => category_label( $info['category'], $info['subcategory'] ), 'to' => category_label( $cat, $sub ) );
				$info['category']    = $cat;
				$info['subcategory'] = $sub;
				break;
		}
	}

	// A big jump is still applied (the admin wrote it), but flagged for a second look.
	foreach ( $changes as $c ) {
		if ( 'price' === $c['field'] && $c['old'] > 0 && abs( $c['new'] - $c['old'] ) * 10 > $c['old'] * 3 ) {
			$problems[] = "{$c['label']} بیش از ۳۰٪ تغییر کرد؛ لطفاً یک بار دیگر چک کنید.";
		}
	}
	return array( $info, $changes, $problems );
}
