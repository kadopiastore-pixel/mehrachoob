<?php
/**
 * Import content/pages/*.txt and content/blocks/*.txt back into WordPress (PRD §2.4).
 * Matches by slug; creates a draft if the post does not exist yet.
 */

$map = array(
	'page'   => '/project/content/pages',
	'blocks' => '/project/content/blocks',
);

$created = 0;
$updated = 0;
foreach ( $map as $type => $dir ) {
	if ( ! is_dir( $dir ) ) {
		continue;
	}
	if ( ! post_type_exists( $type ) ) {
		WP_CLI::warning( "Post type '$type' not registered — skipped $dir." );
		continue;
	}
	foreach ( glob( "$dir/*.txt" ) as $file ) {
		$slug    = basename( $file, '.txt' );
		$content = (string) file_get_contents( $file );
		$found   = get_posts(
			array(
				'post_type'   => $type,
				'name'        => $slug,
				'post_status' => 'any',
				'numberposts' => 1,
			)
		);
		if ( $found ) {
			wp_update_post( array( 'ID' => $found[0]->ID, 'post_content' => $content ) );
			++$updated;
		} else {
			wp_insert_post(
				array(
					'post_type'    => $type,
					'post_name'    => $slug,
					'post_title'   => $slug,
					'post_content' => $content,
					'post_status'  => 'draft',
				)
			);
			++$created;
		}
	}
}

WP_CLI::success( "Content import: $updated updated, $created created (as draft)." );
