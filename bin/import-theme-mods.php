<?php
/**
 * Restore Flatsome / child theme mods from config/theme-mods.json (PRD §2.4).
 * Run: docker compose --profile cli run --rm wpcli wp eval-file /project/bin/import-theme-mods.php
 */

$file = '/project/config/theme-mods.json';
if ( ! is_readable( $file ) ) {
	WP_CLI::error( "Not found: $file" );
}

$mods = json_decode( (string) file_get_contents( $file ), true );
if ( ! is_array( $mods ) ) {
	WP_CLI::error( 'theme-mods.json is not valid JSON.' );
}

// IDs that differ between environments; set these by hand.
$skip = array( 'nav_menu_locations', 'custom_css_post_id', 'sidebars_widgets', 'custom_logo' );

$count = 0;
foreach ( $mods as $key => $value ) {
	if ( in_array( $key, $skip, true ) ) {
		continue;
	}
	set_theme_mod( $key, $value );
	++$count;
}

WP_CLI::success( "Imported $count theme mods into " . get_stylesheet() . '.' );
