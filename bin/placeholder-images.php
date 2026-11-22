<?php
/**
 * Generate brand-coloured placeholder images (flat illustrations) for the
 * storefront design (M2). They are temporary: the owner replaces them with
 * real photos later. No text is drawn, so nothing needs RTL shaping.
 *
 * Usage: php bin/placeholder-images.php <out-dir>
 */

$out = rtrim( $argv[1] ?? 'placeholders', '/\\' );
if ( ! is_dir( $out ) ) {
	mkdir( $out, 0777, true );
}

// Brand palette (docs/brand/colour-scales.json).
const P = array(
	'p100' => '#FBF5F3', 'p200' => '#F5ECE8', 'p300' => '#EFE2DB', 'p400' => '#E5D1C8', 'p500' => '#D4BBAE',
	'p600' => '#B2907F', 'p700' => '#5C3A28', 'p800' => '#4E2D1B', 'p900' => '#3E2212', 'p1000' => '#1E0D05',
	's200' => '#EBF0ED', 's300' => '#DFE7E2', 's500' => '#B7C5BC', 's600' => '#8A9E92', 's700' => '#354A3E', 's800' => '#283D31',
	't200' => '#FEEAE2', 't300' => '#FDDDD0', 't600' => '#D37F5F', 't700' => '#A84B24',
	'g100' => '#F6F7F6', 'g200' => '#EEEFED', 'g300' => '#E4E5E2', 'g800' => '#73766E',
	'sg300' => '#E1E6DF', 'sg600' => '#909D8A', 'sg700' => '#6B7964',
);

function rgb( $hex ) {
	$h = ltrim( P[ $hex ] ?? $hex, '#' );
	return array( hexdec( substr( $h, 0, 2 ) ), hexdec( substr( $h, 2, 2 ) ), hexdec( substr( $h, 4, 2 ) ) );
}
function mix( $a, $b, $t ) {
	return array( $a[0] + ( $b[0] - $a[0] ) * $t, $a[1] + ( $b[1] - $a[1] ) * $t, $a[2] + ( $b[2] - $a[2] ) * $t );
}
function clamp01( $v ) {
	return $v < 0 ? 0.0 : ( $v > 1 ? 1.0 : $v );
}
function smooth( $a, $b, $x ) {
	$t = clamp01( ( $x - $a ) / ( $b - $a ) );
	return $t * $t * ( 3 - 2 * $t );
}

// ---- Signed distance functions (negative = inside) ----
function sd_box( $x, $y, $cx, $cy, $hw, $hh, $r = 0 ) {
	$qx = abs( $x - $cx ) - $hw + $r;
	$qy = abs( $y - $cy ) - $hh + $r;
	return sqrt( max( $qx, 0 ) ** 2 + max( $qy, 0 ) ** 2 ) + min( max( $qx, $qy ), 0 ) - $r;
}
function sd_ellipse( $x, $y, $cx, $cy, $rx, $ry ) {
	$k = sqrt( ( ( $x - $cx ) / $rx ) ** 2 + ( ( $y - $cy ) / $ry ) ** 2 );
	return ( $k - 1 ) * min( $rx, $ry );
}
function sd_arch( $x, $y, $cx, $cy, $hw, $hh ) {
	// Rectangle whose top is a half circle of radius hw; (cx,cy) = centre of the whole shape.
	$top = $cy - $hh + $hw;
	$rect = sd_box( $x, $y, $cx, ( $top + $cy + $hh ) / 2, $hw, ( $cy + $hh - $top ) / 2 );
	$circ = sqrt( ( $x - $cx ) ** 2 + ( $y - $top ) ** 2 ) - $hw;
	return $y < $top ? $circ : min( $rect, $circ );
}

// ---- Fills ----
function wood( $base, $dark, $seed = 1.0, $scale = 1.0, $vertical = true ) {
	$b = rgb( $base );
	$d = rgb( $dark );
	return static function ( $x, $y ) use ( $b, $d, $seed, $scale, $vertical ) {
		$u = ( $vertical ? $x : $y ) / $scale;
		$v = ( $vertical ? $y : $x ) / $scale;
		$warp = 9 * sin( $v * 0.005 + $seed ) + 4 * sin( $v * 0.017 + $seed * 3.1 ) + 2 * sin( $u * 0.04 + $v * 0.01 );
		$g = sin( ( $u + $warp ) * 0.23 + $seed ) * 0.5 + 0.5;
		$g = $g ** 4;
		$fine = sin( ( $u + $warp * 0.6 ) * 1.3 + $v * 0.002 ) * 0.5 + 0.5;
		$t = clamp01( 0.38 * $g + 0.1 * $fine + 0.08 * ( sin( $u * 0.031 + $seed * 2 ) * 0.5 + 0.5 ) );
		return mix( $b, $d, $t );
	};
}
function solid( $c ) {
	$k = rgb( $c );
	return static fn() => $k;
}
function vgrad( $top, $bottom, $y0, $y1 ) {
	$a = rgb( $top );
	$b = rgb( $bottom );
	return static fn( $x, $y ) => mix( $a, $b, clamp01( ( $y - $y0 ) / ( $y1 - $y0 ) ) );
}
function glass( $light, $dark, $cx, $cy, $r ) {
	$a = rgb( $light );
	$b = rgb( $dark );
	return static function ( $x, $y ) use ( $a, $b, $cx, $cy, $r ) {
		$t = clamp01( ( ( $x - $cx ) * 0.6 + ( $y - $cy ) ) / ( 2 * $r ) + 0.5 );
		$streak = smooth( 0.08, 0.0, abs( ( $x - $cx ) - ( $y - $cy ) * 0.7 + $r * 0.35 ) / $r ) * 0.35;
		return mix( mix( $a, $b, $t ), array( 255, 255, 255 ), $streak );
	};
}

/**
 * Render a scene: $bg is a fill, $layers is a list of [sdf, fill, alpha, soft].
 * soft > 1 gives a blurred edge (used for shadows).
 */
function render( $w, $h, $bg, $layers, $file, $vignette = 0.0 ) {
	$im = imagecreatetruecolor( $w, $h );
	for ( $y = 0; $y < $h; $y++ ) {
		for ( $x = 0; $x < $w; $x++ ) {
			$c = $bg( $x, $y );
			foreach ( $layers as $l ) {
				$soft = $l[3] ?? 1.0;
				$d = $l[0]( $x, $y );
				if ( $d > $soft ) {
					continue;
				}
				$a = $soft > 1 ? smooth( $soft, -$soft, $d ) : clamp01( 0.5 - $d );
				$a *= $l[2] ?? 1.0;
				if ( $a <= 0 ) {
					continue;
				}
				$c = mix( $c, $l[1]( $x, $y ), $a );
			}
			if ( $vignette > 0 ) {
				$dx = ( $x / $w - 0.5 ) * 2;
				$dy = ( $y / $h - 0.5 ) * 2;
				$c = mix( $c, array( 0, 0, 0 ), $vignette * clamp01( ( $dx * $dx + $dy * $dy ) / 2 ) );
			}
			imagesetpixel( $im, $x, $y, ( (int) $c[0] << 16 ) | ( (int) $c[1] << 8 ) | (int) $c[2] );
		}
	}
	imagejpeg( $im, $file, 84 );
	imagedestroy( $im );
	echo basename( $file ), "\n";
}

// ---- Reusable objects (return layer lists) ----
function shadow( $sdf, $alpha = 0.28, $soft = 40 ) {
	return array( $sdf, solid( 'p1000' ), $alpha, $soft );
}
function round_mirror( $cx, $cy, $r, $frame, $woodBase = 'p700', $woodDark = 'p900', $glassA = 's300', $glassB = 's600', $seed = 1 ) {
	return array(
		shadow( static fn( $x, $y ) => sqrt( ( $x - $cx - $r * 0.06 ) ** 2 + ( $y - $cy - $r * 0.1 ) ** 2 ) - $r, 0.35, $r * 0.12 ),
		array( static fn( $x, $y ) => sqrt( ( $x - $cx ) ** 2 + ( $y - $cy ) ** 2 ) - $r, wood( $woodBase, $woodDark, $seed, $r / 260 ) ),
		array( static fn( $x, $y ) => sqrt( ( $x - $cx ) ** 2 + ( $y - $cy ) ** 2 ) - ( $r - $frame ), glass( $glassA, $glassB, $cx, $cy, $r - $frame ) ),
		array( static fn( $x, $y ) => abs( sqrt( ( $x - $cx ) ** 2 + ( $y - $cy ) ** 2 ) - ( $r - $frame ) ) - 1.2, solid( 'p1000' ), 0.35 ),
	);
}
function arch_mirror( $cx, $cy, $hw, $hh, $frame, $woodBase = 'p600', $woodDark = 'p800', $glassA = 's200', $glassB = 's500', $seed = 2 ) {
	return array(
		shadow( static fn( $x, $y ) => sd_arch( $x - $hw * 0.08, $y - $hw * 0.12, $cx, $cy, $hw, $hh ), 0.32, $hw * 0.14 ),
		array( static fn( $x, $y ) => sd_arch( $x, $y, $cx, $cy, $hw, $hh ), wood( $woodBase, $woodDark, $seed, $hw / 220 ) ),
		array( static fn( $x, $y ) => sd_arch( $x, $y, $cx, $cy, $hw - $frame, $hh - $frame ), glass( $glassA, $glassB, $cx, $cy, $hw ) ),
	);
}
function rect_mirror( $cx, $cy, $hw, $hh, $frame, $r = 0, $woodBase = 'p700', $woodDark = 'p1000', $seed = 3 ) {
	return array(
		shadow( static fn( $x, $y ) => sd_box( $x - $hw * 0.06, $y - $hw * 0.1, $cx, $cy, $hw, $hh, $r ), 0.3, $hw * 0.12 ),
		array( static fn( $x, $y ) => sd_box( $x, $y, $cx, $cy, $hw, $hh, $r ), wood( $woodBase, $woodDark, $seed, $hw / 200 ) ),
		array( static fn( $x, $y ) => sd_box( $x, $y, $cx, $cy, $hw - $frame, $hh - $frame, max( 0, $r - $frame ) ), glass( 'g200', 's500', $cx, $cy, $hw ) ),
	);
}
function oval_mirror( $cx, $cy, $rx, $ry, $frame, $seed = 4 ) {
	return array(
		shadow( static fn( $x, $y ) => sd_ellipse( $x - $rx * 0.08, $y - $rx * 0.12, $cx, $cy, $rx, $ry ), 0.3, $rx * 0.14 ),
		array( static fn( $x, $y ) => sd_ellipse( $x, $y, $cx, $cy, $rx, $ry ), wood( 'p500', 'p700', $seed, $rx / 200 ) ),
		array( static fn( $x, $y ) => sd_ellipse( $x, $y, $cx, $cy, $rx - $frame, $ry - $frame ), glass( 's200', 's600', $cx, $cy, $rx ) ),
	);
}
function console_table( $w, $topY, $thick, $woodBase = 'p700', $woodDark = 'p900' ) {
	return array(
		array( static fn( $x, $y ) => sd_box( $x, $y, $w / 2, $topY + $thick / 2, $w * 0.6, $thick / 2 ), wood( $woodBase, $woodDark, 5, 1.6, false ) ),
		array( static fn( $x, $y ) => sd_box( $x, $y, $w / 2, $topY + $thick + 4, $w * 0.6, 4 ), solid( 'p1000' ), 0.35, 6 ),
	);
}
function vase( $cx, $baseY, $s, $color = 'sg700', $dark = 's800' ) {
	return array(
		shadow( static fn( $x, $y ) => sd_ellipse( $x, $y, $cx, $baseY, 70 * $s, 12 * $s ), 0.35, 14 * $s ),
		array( static fn( $x, $y ) => min( sd_ellipse( $x, $y, $cx, $baseY - 75 * $s, 62 * $s, 78 * $s ), sd_box( $x, $y, $cx, $baseY - 165 * $s, 20 * $s, 40 * $s, 8 * $s ) ), vgrad( $color, $dark, $baseY - 200 * $s, $baseY ) ),
	);
}
function bowl( $cx, $baseY, $s, $seed = 6 ) {
	return array(
		shadow( static fn( $x, $y ) => sd_ellipse( $x, $y, $cx, $baseY, 120 * $s, 14 * $s ), 0.3, 16 * $s ),
		array( static fn( $x, $y ) => $y < $baseY - 60 * $s ? 99 : sd_ellipse( $x, $y, $cx, $baseY - 60 * $s, 120 * $s, 60 * $s ), wood( 'p600', 'p800', $seed, 0.7, false ) ),
		array( static fn( $x, $y ) => sd_ellipse( $x, $y, $cx, $baseY - 60 * $s, 120 * $s, 16 * $s ), wood( 'p500', 'p700', $seed + 1, 0.6, false ) ),
		array( static fn( $x, $y ) => sd_ellipse( $x, $y, $cx, $baseY - 58 * $s, 106 * $s, 11 * $s ), solid( 'p800' ), 0.55 ),
	);
}
function wall( $w, $h, $a, $b ) {
	return vgrad( $a, $b, 0, $h );
}

$jobs = array();

// 1. Hero — dark, warm living space with a round mirror over a console (text sits on the right in RTL).
$jobs['hero-desktop.jpg'] = static function ( $f ) {
	$w = 1920; $h = 900;
	$light = rgb( 'p600' );
	$bg = static function ( $x, $y ) use ( $w, $h, $light ) {
		$base = mix( rgb( 'p800' ), rgb( 'p1000' ), $y / $h );
		$spot = clamp01( 1 - sqrt( ( ( $x - 560 ) / 900 ) ** 2 + ( ( $y - 260 ) / 620 ) ** 2 ) );
		return mix( $base, $light, 0.55 * $spot * $spot );
	};
	$layers = array_merge(
		array( array( static fn( $x, $y ) => $y > 690 ? -1 : 1, wood( 'p800', 'p1000', 9, 2.2, false ) ) ),
		round_mirror( 560, 360, 250, 34, 'p600', 'p900', 'p400', 'p700', 1 ),
		console_table( 1120, 640, 42, 'p600', 'p900' ),
		vase( 850, 640, 1.0, 'sg600', 's800' ),
		bowl( 330, 640, 0.9 )
	);
	render( $w, $h, $bg, $layers, $f, 0.35 );
};
$jobs['hero-mobile.jpg'] = static function ( $f ) {
	$w = 900; $h = 1200;
	$bg = static function ( $x, $y ) use ( $w, $h ) {
		$base = mix( rgb( 'p800' ), rgb( 'p1000' ), $y / $h );
		$spot = clamp01( 1 - sqrt( ( ( $x - 450 ) / 700 ) ** 2 + ( ( $y - 380 ) / 700 ) ** 2 ) );
		return mix( $base, rgb( 'p600' ), 0.5 * $spot * $spot );
	};
	$layers = array_merge(
		array( array( static fn( $x, $y ) => $y > 980 ? -1 : 1, wood( 'p800', 'p1000', 9, 2.0, false ) ) ),
		round_mirror( 450, 520, 260, 34, 'p600', 'p900', 'p400', 'p700', 1 ),
		console_table( 900, 930, 40, 'p600', 'p900' ),
		vase( 690, 930, 0.85, 'sg600', 's800' )
	);
	render( $w, $h, $bg, $layers, $f, 0.35 );
};

// 2. Category cards (4:5 portrait), one object per category.
$cat = static function ( $f, $bgA, $bgB, $layersFn ) {
	$w = 800; $h = 1000;
	render( $w, $h, wall( $w, $h, $bgA, $bgB ), $layersFn( $w, $h ), $f, 0.08 );
};
$jobs['cat-wooden-mirrors.jpg'] = static fn( $f ) => $cat( $f, 'p200', 'p300', static fn( $w, $h ) => arch_mirror( 400, 500, 200, 340, 30 ) );
$jobs['cat-wooden-serveware.jpg'] = static fn( $f ) => $cat( $f, 's200', 's300', static fn( $w, $h ) => array_merge(
	array( shadow( static fn( $x, $y ) => sd_ellipse( $x, $y, 400, 640, 300, 70 ), 0.3, 30 ) ),
	array( array( static fn( $x, $y ) => sd_ellipse( $x, $y, 400, 610, 290, 80 ), wood( 'p600', 'p800', 7, 1.2, false ) ) ),
	array( array( static fn( $x, $y ) => sd_ellipse( $x, $y, 400, 596, 290, 72 ), wood( 'p500', 'p700', 8, 1.2, false ) ) ),
	bowl( 330, 600, 0.9, 11 ),
	array( array( static fn( $x, $y ) => sd_ellipse( $x, $y, 520, 560, 46, 46 ), solid( 't600' ) ), array( static fn( $x, $y ) => sd_ellipse( $x, $y, 575, 575, 38, 38 ), solid( 't700' ) ) )
) );
$jobs['cat-wooden-kitchenware.jpg'] = static fn( $f ) => $cat( $f, 'g100', 'g300', static fn( $w, $h ) => array_merge(
	array( shadow( static fn( $x, $y ) => sd_box( $x - 20, $y - 26, 380, 520, 190, 300, 40 ), 0.3, 30 ) ),
	array( array( static fn( $x, $y ) => max( sd_box( $x, $y, 380, 520, 190, 300, 40 ), -( sqrt( ( $x - 380 ) ** 2 + ( $y - 280 ) ** 2 ) - 24 ) ), wood( 'p500', 'p700', 12, 1.1 ) ) ),
	array( shadow( static fn( $x, $y ) => min( sd_ellipse( $x - 14, $y - 20, 590, 360, 52, 70 ), sd_box( $x - 14, $y - 20, 590, 620, 12, 210, 10 ) ), 0.3, 18 ) ),
	array( array( static fn( $x, $y ) => min( sd_ellipse( $x, $y, 590, 360, 52, 70 ), sd_box( $x, $y, 590, 620, 12, 210, 10 ) ), wood( 'p700', 'p900', 13, 0.6 ) ) )
) );
$jobs['cat-coffee-tea.jpg'] = static fn( $f ) => $cat( $f, 't200', 't300', static fn( $w, $h ) => array_merge(
	array( shadow( static fn( $x, $y ) => sd_ellipse( $x, $y, 400, 690, 240, 50 ), 0.3, 26 ) ),
	array( array( static fn( $x, $y ) => sd_ellipse( $x, $y, 400, 670, 230, 54 ), wood( 'p700', 'p900', 14, 1.0, false ) ) ),
	array( array( static fn( $x, $y ) => abs( sqrt( ( $x - 545 ) ** 2 + ( $y - 520 ) ** 2 ) - 52 ) - 16, solid( 'p100' ) ) ),
	array( array( static fn( $x, $y ) => sd_box( $x, $y, 400, 530, 140, 120, 30 ), vgrad( 'p100', 'p400', 410, 650 ) ) ),
	array( array( static fn( $x, $y ) => sd_ellipse( $x, $y, 400, 418, 140, 26 ), solid( 'p800' ) ) )
) );
$jobs['cat-wooden-decor.jpg'] = static fn( $f ) => $cat( $f, 'sg300', 's300', static fn( $w, $h ) => array_merge(
	vase( 330, 760, 1.6, 'p200', 'p500' ),
	array( shadow( static fn( $x, $y ) => sd_ellipse( $x, $y, 560, 760, 90, 16 ), 0.3, 16 ) ),
	array( array( static fn( $x, $y ) => sqrt( ( $x - 560 ) ** 2 + ( $y - 680 ) ** 2 ) - 82, wood( 'p600', 'p900', 15, 0.5 ) ) )
) );
$jobs['cat-wooden-boxes.jpg'] = static fn( $f ) => $cat( $f, 'p100', 'p300', static fn( $w, $h ) => array_merge(
	array( shadow( static fn( $x, $y ) => sd_box( $x - 20, $y - 30, 400, 560, 250, 160, 8 ), 0.32, 34 ) ),
	array( array( static fn( $x, $y ) => sd_box( $x, $y, 400, 560, 250, 160, 8 ), wood( 'p600', 'p800', 16, 1.0, false ) ) ),
	array( array( static fn( $x, $y ) => sd_box( $x, $y, 400, 440, 258, 40, 8 ), wood( 'p700', 'p900', 17, 1.0, false ) ) ),
	array( array( static fn( $x, $y ) => sd_box( $x, $y, 400, 520, 40, 14, 6 ), solid( 'p1000' ), 0.7 ) )
) );
$jobs['cat-wooden-furniture.jpg'] = static fn( $f ) => $cat( $f, 'g200', 'g300', static fn( $w, $h ) => array_merge(
	array( shadow( static fn( $x, $y ) => sd_ellipse( $x, $y, 400, 820, 260, 34 ), 0.3, 30 ) ),
	array( array( static fn( $x, $y ) => min( sd_box( $x, $y, 250, 640, 18, 190, 6 ), sd_box( $x, $y, 550, 640, 18, 190, 6 ), sd_box( $x, $y, 400, 660, 16, 170, 6 ) ), wood( 'p800', 'p1000', 18, 0.6 ) ) ),
	array( array( static fn( $x, $y ) => sd_ellipse( $x, $y, 400, 462, 230, 56 ), wood( 'p600', 'p800', 19, 1.0, false ) ) ),
	array( array( static fn( $x, $y ) => sd_ellipse( $x, $y, 400, 448, 230, 50 ), wood( 'p500', 'p700', 20, 1.0, false ) ) )
) );
$jobs['cat-wooden-toys.jpg'] = static fn( $f ) => $cat( $f, 's200', 'sg300', static fn( $w, $h ) => array_merge(
	array( shadow( static fn( $x, $y ) => sd_box( $x, $y - 20, 400, 760, 240, 30, 10 ), 0.3, 28 ) ),
	array( array( static fn( $x, $y ) => sd_box( $x, $y, 300, 680, 100, 80, 10 ), wood( 'p500', 'p700', 21, 0.6 ) ) ),
	array( array( static fn( $x, $y ) => sd_box( $x, $y, 500, 680, 100, 80, 10 ), solid( 't600' ) ) ),
	array( array( static fn( $x, $y ) => sd_box( $x, $y, 400, 520, 100, 80, 10 ), solid( 's700' ) ) ),
	array( array( static fn( $x, $y ) => sqrt( ( $x - 400 ) ** 2 + ( $y - 370 ) ** 2 ) - 72, wood( 'p600', 'p800', 22, 0.5 ) ) )
) );

// 3. Wide brand band: close-up of planks.
$jobs['band-wood.jpg'] = static function ( $f ) {
	$w = 1920; $h = 700;
	$tones = array( array( 'p600', 'p800' ), array( 'p700', 'p900' ), array( 'p500', 'p700' ), array( 'p800', 'p1000' ), array( 'p600', 'p900' ) );
	$fills = array();
	foreach ( $tones as $i => $t ) {
		$fills[] = wood( $t[0], $t[1], 30 + $i * 1.7, 1.4, false );
	}
	$bg = static function ( $x, $y ) use ( $fills, $h ) {
		$plank = (int) floor( $y / 140 );
		$c = $fills[ $plank % count( $fills ) ]( $x + $plank * 377, $y );
		$edge = fmod( $y, 140 );
		if ( $edge < 3 || $edge > 137 ) {
			$c = mix( $c, rgb( 'p1000' ), 0.7 );
		}
		return $c;
	};
	render( $w, $h, $bg, array(), $f, 0.45 );
};

// 4. "Right now" banners (3, portrait).
$jobs['now-1.jpg'] = static function ( $f ) {
	$w = 900; $h = 1100;
	render( $w, $h, wall( $w, $h, 's300', 's500' ), array_merge( array( array( static fn( $x, $y ) => $y > 900 ? -1 : 1, wood( 'p500', 'p700', 40, 1.6, false ) ) ), round_mirror( 450, 470, 280, 30, 'p500', 'p800', 'p100', 's500', 41 ) ), $f, 0.15 );
};
$jobs['now-2.jpg'] = static function ( $f ) {
	$w = 900; $h = 1100;
	render( $w, $h, wall( $w, $h, 't200', 't300' ), array_merge( array( array( static fn( $x, $y ) => $y > 820 ? -1 : 1, wood( 'p700', 'p900', 42, 1.6, false ) ) ), bowl( 450, 820, 2.1, 43 ) ), $f, 0.12 );
};
$jobs['now-3.jpg'] = static function ( $f ) {
	$w = 900; $h = 1100;
	render( $w, $h, wall( $w, $h, 'p900', 'p1000' ), array_merge( rect_mirror( 450, 520, 230, 360, 40, 18, 'p500', 'p800', 44 ) ), $f, 0.3 );
};

// 5. Brand story: stacked boards with end grain.
$jobs['story.jpg'] = static function ( $f ) {
	$w = 1000; $h = 1200;
	$layers = array();
	for ( $i = 0; $i < 6; $i++ ) {
		$cy = 330 + $i * 110;
		$len = 300 + ( $i % 3 ) * 60;
		$layers[] = shadow( static fn( $x, $y ) => sd_box( $x, $y - 14, 500, $cy, $len, 46, 6 ), 0.3, 18 );
		$layers[] = array( static fn( $x, $y ) => sd_box( $x, $y, 500, $cy, $len, 46, 6 ), wood( $i % 2 ? 'p600' : 'p700', $i % 2 ? 'p800' : 'p900', 50 + $i, 1.2, false ) );
	}
	render( $w, $h, wall( $w, $h, 'p300', 'p500' ), $layers, $f, 0.2 );
};

// 6. Products: 8 mirrors, main (light) + hover (on a wall).
$shapes = array(
	static fn( $s ) => round_mirror( 500, 500 * $s, 330, 40, 'p700', 'p900', 's200', 's600', 61 ),
	static fn( $s ) => arch_mirror( 500, 500 * $s, 230, 380, 34, 'p600', 'p800', 's200', 's500', 62 ),
	static fn( $s ) => rect_mirror( 500, 500 * $s, 260, 360, 44, 0, 'p800', 'p1000', 63 ),
	static fn( $s ) => oval_mirror( 500, 500 * $s, 260, 380, 36, 64 ),
	static fn( $s ) => round_mirror( 500, 500 * $s, 330, 70, 'p500', 'p700', 'g200', 's500', 65 ),
	static fn( $s ) => rect_mirror( 500, 500 * $s, 300, 300, 50, 60, 'p600', 'p900', 66 ),
	static fn( $s ) => arch_mirror( 500, 500 * $s, 200, 400, 44, 'p800', 'p1000', 'g200', 's600', 67 ),
	static fn( $s ) => oval_mirror( 500, 500 * $s, 340, 250, 40, 68 ),
);
foreach ( $shapes as $i => $shape ) {
	$n = $i + 1;
	$jobs[ "product-$n.jpg" ] = static fn( $f ) => render( 1000, 1000, solid( 'g100' ), $shape( 1 ), $f );
	$jobs[ "product-$n-b.jpg" ] = static fn( $f ) => render( 1000, 1000, wall( 1000, 1000, 'p200', 'p400' ), array_merge( array( array( static fn( $x, $y ) => $y > 900 ? -1 : 1, wood( 'p600', 'p800', 70 + $n, 1.4, false ) ) ), $shape( 0.93 ) ), $f, 0.1 );
}

$only = $argv[2] ?? null;
foreach ( $jobs as $name => $job ) {
	if ( $only && strpos( $name, $only ) === false ) {
		continue;
	}
	$job( "$out/$name" );
}
