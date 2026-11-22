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

/** Text reply in a chat. */
function tg_reply( int $chat_id, string $text, ?int $reply_to = null ): void {
	$p = array( 'chat_id' => $chat_id, 'text' => mb_substr( $text, 0, 4000 ) );
	if ( $reply_to ) {
		$p['reply_parameters'] = array( 'message_id' => $reply_to, 'allow_sending_without_reply' => true );
	}
	tg_api( 'sendMessage', $p );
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
function cover_finalize( string $png, string $out_webp, string $bg_hex = '#F6F7F6', int $size = 1600 ): void {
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
	imagewebp( $dst, $out_webp, 86 );
}
