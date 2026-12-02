<?php
/**
 * Shared helpers for the intake / image agent (docs/AUTOMATION-INTAKE.md).
 * Runs on the owner's PC for now (A2) through the system proxy; later on a
 * small server outside Iran. Secrets come only from the project .env.
 */

declare( strict_types=1 );

const AGENT_ROOT = __DIR__;

// Cover prompt (FR-3.17, docs/AUTOMATION-INTAKE.md). Owner pastes it into Gemini for now.
const COVER_PROMPT = <<<'TXT'
You are given reference photos of ONE wooden product (several angles; ignore shop backgrounds, people, price tags, logos and text overlays).
Recreate this exact product as a clean e-commerce cover photo.
Keep the product's shape, proportions, colours, wood grain and every construction detail exactly as in the references; do not add, remove or redesign anything. If the product is a set, show the whole set as in the references.
Straight-on front view at eye level (slightly above for bowls and trays so the inside is visible). Product centred, filling about 80% of the frame.
Plain seamless background in solid #F6F7F6. Soft, even studio lighting from the front and slightly above, one soft natural shadow under the product.
Square 1:1. No text, logos, watermarks, props or hands.
TXT;

function agent_env(): array {
	static $env = null;
	if ( null !== $env ) {
		return $env;
	}
	$env  = array();
	$file = dirname( __DIR__ ) . '/.env';
	foreach ( file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
		if ( '' === trim( $line ) || '#' === $line[0] || ! str_contains( $line, '=' ) ) {
			continue;
		}
		[ $k, $v ]        = explode( '=', $line, 2 );
		$env[ trim( $k ) ] = trim( trim( $v ), "\"'" );
	}
	return $env;
}

function agent_need( string $key ): string {
	$v = agent_env()[ $key ] ?? '';
	if ( '' === $v ) {
		fwrite( STDERR, "Missing $key in .env\n" );
		exit( 1 );
	}
	return $v;
}

/** HTTP request through the system proxy (HTTPS_PROXY), JSON or raw. */
function agent_http( string $method, string $url, ?string $body = null, array $headers = array(), int $timeout = 180, ?array $multipart = null ): array {
	$ch = curl_init( $url );
	curl_setopt_array(
		$ch,
		array(
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => $timeout,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_FOLLOWLOCATION => true,
		)
	);
	// Trust the Windows certificate store (the local proxy/antivirus chain lives there);
	// verification stays on.
	if ( defined( 'CURLSSLOPT_NATIVE_CA' ) ) {
		curl_setopt( $ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA );
	}
	// Scheduled tasks don't inherit the shell's proxy, so .env AGENT_PROXY wins.
	$proxy = ( agent_env()['AGENT_PROXY'] ?? '' ) ?: ( getenv( 'HTTPS_PROXY' ) ?: getenv( 'https_proxy' ) );
	if ( $proxy && ! preg_match( '#^https?://(localhost|127\.0\.0\.1)#', $url ) ) {
		curl_setopt( $ch, CURLOPT_PROXY, $proxy );
	}
	if ( null !== $multipart ) {
		curl_setopt( $ch, CURLOPT_POSTFIELDS, $multipart );
	} elseif ( null !== $body ) {
		curl_setopt( $ch, CURLOPT_POSTFIELDS, $body );
	}
	$res  = curl_exec( $ch );
	$code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	$err  = curl_error( $ch );
	curl_close( $ch );
	return array( 'code' => $code, 'body' => false === $res ? '' : $res, 'error' => $err );
}

// ---- Telegram ----------------------------------------------------------------

function tg_api( string $method, array $params = array() ): array {
	$token = agent_need( 'TELEGRAM_BOT_TOKEN' );
	$r     = agent_http( 'POST', "https://api.telegram.org/bot$token/$method", json_encode( $params ), array( 'Content-Type: application/json' ), 60 );
	$j     = json_decode( $r['body'], true );
	if ( empty( $j['ok'] ) ) {
		throw new RuntimeException( "Telegram $method failed: " . ( $j['description'] ?? $r['error'] ) );
	}
	return $j['result'];
}

/** Send a photo file to a chat, optionally as a reply with inline buttons. Returns the sent message id. */
function tg_send_photo( int $chat_id, string $path, string $caption, ?int $reply_to = null, ?array $keyboard = null ): int {
	$token = agent_need( 'TELEGRAM_BOT_TOKEN' );
	$post  = array(
		'chat_id' => (string) $chat_id,
		'caption' => mb_substr( $caption, 0, 1024 ),
		'photo'   => new CURLFile( $path ),
	);
	if ( $reply_to ) {
		$post['reply_parameters'] = json_encode( array( 'message_id' => $reply_to, 'allow_sending_without_reply' => true ) );
	}
	if ( $keyboard ) {
		$post['reply_markup'] = json_encode( array( 'inline_keyboard' => $keyboard ), JSON_UNESCAPED_UNICODE );
	}
	$r = agent_http( 'POST', "https://api.telegram.org/bot$token/sendPhoto", null, array(), 120, $post );
	$j = json_decode( $r['body'], true );
	if ( empty( $j['ok'] ) ) {
		throw new RuntimeException( 'Telegram sendPhoto failed: ' . ( $j['description'] ?? $r['error'] ) );
	}
	return (int) $j['result']['message_id'];
}

/** Text reply in a chat. Returns the sent message id. */
function tg_reply( int $chat_id, string $text, ?int $reply_to = null ): int {
	$p = array( 'chat_id' => $chat_id, 'text' => mb_substr( $text, 0, 4000 ) );
	if ( $reply_to ) {
		$p['reply_parameters'] = array( 'message_id' => $reply_to, 'allow_sending_without_reply' => true );
	}
	return (int) tg_api( 'sendMessage', $p )['message_id'];
}

/** Download the largest size of a Telegram photo; returns the local path. */
function tg_download_photo( array $sizes, string $dest_dir ): string {
	usort( $sizes, static fn( $a, $b ) => ( $b['file_size'] ?? 0 ) <=> ( $a['file_size'] ?? 0 ) );
	$file  = tg_api( 'getFile', array( 'file_id' => $sizes[0]['file_id'] ) );
	$token = agent_need( 'TELEGRAM_BOT_TOKEN' );
	$r     = agent_http( 'GET', "https://api.telegram.org/file/bot$token/" . $file['file_path'] );
	if ( 200 !== $r['code'] ) {
		throw new RuntimeException( 'Photo download failed: HTTP ' . $r['code'] );
	}
	@mkdir( $dest_dir, 0777, true );
	$path = $dest_dir . '/' . $sizes[0]['file_unique_id'] . '.jpg';
	file_put_contents( $path, $r['body'] );
	return $path;
}

// ---- Gemini text -------------------------------------------------------------

// Free text/vision model for cover QA and for reading admins' edit requests.
const AGENT_TEXT_MODEL = 'gemini-3.5-flash';

/** One prompt (plus optional image parts) → decoded JSON answer. */
function gemini_json( string $prompt, array $image_parts = array() ): array {
	$parts   = $image_parts;
	$parts[] = array( 'text' => $prompt );
	$r       = agent_http(
		'POST',
		'https://generativelanguage.googleapis.com/v1beta/models/' . AGENT_TEXT_MODEL . ':generateContent',
		json_encode(
			array(
				'contents'         => array( array( 'role' => 'user', 'parts' => $parts ) ),
				'generationConfig' => array( 'responseMimeType' => 'application/json', 'temperature' => 0 ),
			),
			JSON_UNESCAPED_UNICODE
		),
		array( 'Content-Type: application/json', 'x-goog-api-key: ' . agent_need( 'GEMINI_API_KEY' ) ),
		180
	);
	$j = json_decode( $r['body'], true );
	if ( 200 !== $r['code'] ) {
		throw new RuntimeException( 'Gemini HTTP ' . $r['code'] . ' ' . strtok( (string) ( $j['error']['message'] ?? $r['error'] ), "\n" ) );
	}
	$out = json_decode( (string) ( $j['candidates'][0]['content']['parts'][0]['text'] ?? '' ), true );
	if ( ! is_array( $out ) ) {
		throw new RuntimeException( 'Gemini answer was not valid JSON' );
	}
	return $out;
}

// ---- Gemini image --------------------------------------------------------------

/**
 * Ask a Gemini image model for one image, using the given photos as references.
 * Returns ['png' => binary, 'usage' => usageMetadata, 'text' => any text part].
 */
function gemini_image( string $model, string $prompt, array $image_paths ): array {
	$parts = array();
	foreach ( $image_paths as $p ) {
		$parts[] = array(
			'inline_data' => array(
				'mime_type' => 'image/jpeg',
				'data'      => base64_encode( (string) file_get_contents( $p ) ),
			),
		);
	}
	$parts[] = array( 'text' => $prompt );
	$body    = array(
		'contents'         => array( array( 'role' => 'user', 'parts' => $parts ) ),
		'generationConfig' => array(
			'responseModalities' => array( 'IMAGE', 'TEXT' ),
			'imageConfig'        => array( 'aspectRatio' => '1:1' ),
		),
	);
	$r = agent_http(
		'POST',
		"https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent",
		json_encode( $body ),
		array( 'Content-Type: application/json', 'x-goog-api-key: ' . agent_need( 'GEMINI_API_KEY' ) ),
		300
	);
	$j = json_decode( $r['body'], true );
	if ( 200 !== $r['code'] ) {
		throw new RuntimeException( "Gemini $model HTTP {$r['code']}: " . ( $j['error']['message'] ?? $r['error'] ?: substr( $r['body'], 0, 300 ) ) );
	}
	$png  = null;
	$text = '';
	foreach ( $j['candidates'][0]['content']['parts'] ?? array() as $part ) {
		$data = $part['inlineData']['data'] ?? $part['inline_data']['data'] ?? null;
		if ( $data ) {
			$png = base64_decode( $data );
		} elseif ( isset( $part['text'] ) ) {
			$text .= $part['text'];
		}
	}
	if ( ! $png ) {
		throw new RuntimeException( "Gemini $model returned no image. " . $text . ' ' . ( $j['candidates'][0]['finishReason'] ?? '' ) );
	}
	return array( 'png' => $png, 'usage' => $j['usageMetadata'] ?? array(), 'text' => $text );
}

/**
 * Normalise to the cover spec (FR-1.12 / FR-3.17): square 1600×1600 WebP on
 * the brand background, product kept as generated (no extra cropping beyond
 * fitting the square).
 */
function cover_finalize( string $png, string $out_webp, string $bg_hex = '#F6F7F6', int $size = 1600, bool $watermark = true ): void {
	$src = imagecreatefromstring( $png );
	$w   = imagesx( $src );
	$h   = imagesy( $src );
	$dst = imagecreatetruecolor( $size, $size );
	[ $r, $g, $b ] = sscanf( $bg_hex, '#%02x%02x%02x' );
	imagefill( $dst, 0, 0, imagecolorallocate( $dst, $r, $g, $b ) );
	$scale = min( $size / $w, $size / $h );
	$nw    = (int) round( $w * $scale );
	$nh    = (int) round( $h * $scale );
	imagecopyresampled( $dst, $src, (int) ( ( $size - $nw ) / 2 ), (int) ( ( $size - $nh ) / 2 ), 0, 0, $nw, $nh, $w, $h );
	if ( $watermark ) {
		cover_watermark( $dst );
	}
	imagewebp( $dst, $out_webp, 86 );
}

/** Info band for Telegram only (tagline + Instagram + logo), rendered from assets/telegram-band.html. */
const AGENT_TELEGRAM_BAND = __DIR__ . '/assets/telegram-band.png';

/**
 * Telegram copy of a cover: the owner's cover squared WITHOUT the corner logo (the
 * band already carries it), with the info band added BELOW it (the product is not
 * covered), saved as JPEG. The site keeps the cover with only the small corner logo:
 * marketplaces reject text on the main photo. Returns $out_jpg, or $fallback when
 * the band file is missing.
 */
function cover_share( string $cover, string $out_jpg, string $fallback ): string {
	if ( ! is_file( AGENT_TELEGRAM_BAND ) ) {
		return $fallback;
	}
	$plain = $out_jpg . '.tmp.webp';
	cover_finalize( (string) file_get_contents( $cover ), $plain, '#F6F7F6', 1600, false );
	$img = imagecreatefromwebp( $plain );
	unlink( $plain );
	$band = imagecreatefrompng( AGENT_TELEGRAM_BAND );
	$w    = imagesx( $img );
	$bh   = (int) round( imagesy( $band ) * $w / imagesx( $band ) );
	$dst  = imagecreatetruecolor( $w, imagesy( $img ) + $bh );
	imagecopy( $dst, $img, 0, 0, 0, 0, $w, imagesy( $img ) );
	imagecopyresampled( $dst, $band, 0, imagesy( $img ), 0, 0, $w, $bh, imagesx( $band ), imagesy( $band ) );
	imagejpeg( $dst, $out_jpg, 88 );
	return $out_jpg;
}

/** Brand mark stamped on every cover; restrained so the product stays the subject. */
const AGENT_WATERMARK = __DIR__ . '/../docs/brand/web/mehrachoob-logo-header.png';
/** Light version, used when the corner is dark (room photos with a dark floor). */
const AGENT_WATERMARK_LIGHT = __DIR__ . '/assets/mehrachoob-logo-header-light.png';

/**
 * Small, faded logo in the bottom-left corner (the product is centred and fills
 * 60–90 %, so the corner is background). Width = $width_pct of the cover,
 * $opacity 0–1. 'center' puts it bottom-centre instead. On a dark corner the
 * light logo is used (a bit stronger), so the mark never disappears.
 */
function cover_watermark( GdImage $dst, float $width_pct = 0.17, float $opacity = 0.35, string $place = 'corner' ): void {
	if ( ! is_file( AGENT_WATERMARK ) ) {
		return;
	}
	$size   = imagesx( $dst );
	$margin = (int) round( $size * 0.045 );
	$lw     = (int) round( $size * $width_pct );
	$box_h  = (int) round( $lw * 0.4 );
	$x      = 'center' === $place ? (int) ( ( $size - $lw ) / 2 ) : $margin;
	// Bottom first; on a two-tone spot (wall + dark floor line) move up to the
	// first plain one (step 4 % of the side, up to 28 %), else the plainest.
	$best = null;
	for ( $up = 0; $up <= 0.28; $up += 0.04 ) {
		$y0       = $size - $margin - $box_h - (int) round( $size * $up );
		[ $m, $sd ] = luma_stats( $dst, $x, $y0, $lw, $box_h );
		if ( null === $best || $sd < $best[2] ) {
			$best = array( $y0, $m, $sd );
		}
		if ( $sd < 22 ) {
			$best = array( $y0, $m, $sd );
			break;
		}
	}
	$dark    = $best[1] < 110;
	$logo    = imagecreatefrompng( $dark && is_file( AGENT_WATERMARK_LIGHT ) ? AGENT_WATERMARK_LIGHT : AGENT_WATERMARK );
	$opacity = $dark ? min( 1.0, $opacity * 1.6 ) : $opacity;
	$lh      = (int) round( imagesy( $logo ) * $lw / imagesx( $logo ) );
	$bottom  = $best[0] + $box_h; // Logo bottom edge.
	$mark = imagecreatetruecolor( $lw, $lh );
	imagealphablending( $mark, false );
	imagesavealpha( $mark, true );
	imagefill( $mark, 0, 0, imagecolorallocatealpha( $mark, 0, 0, 0, 127 ) );
	imagecopyresampled( $mark, $logo, 0, 0, 0, 0, $lw, $lh, imagesx( $logo ), imagesy( $logo ) );
	// Fade: scale each pixel's opacity (GD alpha: 0 opaque … 127 transparent).
	for ( $y = 0; $y < $lh; $y++ ) {
		for ( $x = 0; $x < $lw; $x++ ) {
			$c = imagecolorat( $mark, $x, $y );
			$a = 127 - (int) round( ( 127 - ( ( $c >> 24 ) & 0x7F ) ) * $opacity );
			imagesetpixel( $mark, $x, $y, ( $a << 24 ) | ( $c & 0xFFFFFF ) );
		}
	}
	imagealphablending( $dst, true );
	imagecopy( $dst, $mark, $x, $bottom - $lh, 0, 0, $lw, $lh );
}

/** [mean, standard deviation] of luminance (0–255) in a rectangle, coarse grid. */
function luma_stats( GdImage $im, int $x0, int $y0, int $w, int $h ): array {
	$v = array();
	for ( $y = max( 0, $y0 ); $y < min( imagesy( $im ), $y0 + $h ); $y += 4 ) {
		for ( $x = max( 0, $x0 ); $x < min( imagesx( $im ), $x0 + $w ); $x += 4 ) {
			$c   = imagecolorat( $im, $x, $y );
			$v[] = 0.299 * ( ( $c >> 16 ) & 255 ) + 0.587 * ( ( $c >> 8 ) & 255 ) + 0.114 * ( $c & 255 );
		}
	}
	if ( ! $v ) {
		return array( 255.0, 0.0 );
	}
	$m = array_sum( $v ) / count( $v );
	return array( $m, sqrt( array_sum( array_map( static fn( $x ) => ( $x - $m ) ** 2, $v ) ) / count( $v ) ) );
}
