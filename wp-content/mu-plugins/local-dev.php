<?php
/**
 * Plugin Name: Local dev helpers (Mehra Wood)
 * Description: Only active when WP_ENVIRONMENT_TYPE is "local". Docker: mail goes to Mailpit. Portable stack: mail is written to wp-content/mail.log.
 */

if ( ! function_exists( 'wp_get_environment_type' ) || 'local' !== wp_get_environment_type() ) {
	return;
}

if ( defined( 'WS_LOCAL_SMTP_HOST' ) ) {
	add_action(
		'phpmailer_init',
		static function ( $phpmailer ) {
			$phpmailer->isSMTP();
			$phpmailer->Host     = WS_LOCAL_SMTP_HOST;
			$phpmailer->Port     = 1025;
			$phpmailer->SMTPAuth = false;
		}
	);
	return;
}

// No mail server: log the message instead of trying to send it.
add_filter(
	'pre_wp_mail',
	static function ( $short_circuit, array $atts ) {
		$line = sprintf(
			"[%s] to=%s subject=%s\n%s\n---\n",
			gmdate( 'c' ),
			is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : $atts['to'],
			$atts['subject'],
			$atts['message']
		);
		file_put_contents( WP_CONTENT_DIR . '/mail.log', $line, FILE_APPEND );
		return true;
	},
	10,
	2
);
