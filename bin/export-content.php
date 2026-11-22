<?php
/**
 * Export UX Builder content of pages and Flatsome UX Blocks to content/ (PRD §2.4).
 * pages  -> content/pages/<slug>.txt
 * blocks -> content/blocks/<slug>.txt
 */

$map = array(
	'page'   => '/project/content/pages',
	'blocks' => '/project/content/blocks', // Flatsome UX Blocks post type.
);

$total = 0;
foreach ( $map as $type => $dir ) {
	if ( ! post_type_exists( $type ) ) {
		WP_CLI::warning( "Post type '$type' not registered (is Flatsome active?) — skipped." );
		continue;
	}
	wp_mkdir_p( $dir );
	$posts = get_posts(
		array(
			'post_type'   => $type,
			'post_status' => array( 'publish', 'draft', 'private' ),
			'numberposts' => -1,
		)
	);
	foreach ( $posts as $post ) {
		file_put_contents( "$dir/{$post->post_name}.txt", $post->post_content );
		++$total;
	}
}

WP_CLI::success( "Exported $total items." );
