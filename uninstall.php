<?php
declare(strict_types=1);
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'wm_llm_settings' );
delete_option( 'wm_llm_last_generated' );
delete_option( 'wm_llm_access_warning_llms_txt' );
delete_option( 'wm_llm_access_warning_llms_full_txt' );
wp_clear_scheduled_hook( 'wm_llm_cron_regenerate' );

$llms_file      = ABSPATH . 'llms.txt';
$llms_full_file = ABSPATH . 'llms-full.txt';

if ( file_exists( $llms_file ) ) {
	unlink( $llms_file );
}

if ( file_exists( $llms_full_file ) ) {
	unlink( $llms_full_file );
}

// Remove the .htaccess charset block if we added it.
$htaccess = ABSPATH . '.htaccess';
$marker   = 'WM LLM File Generator';
if ( file_exists( $htaccess ) && is_writable( $htaccess ) ) {
	$content = file_get_contents( $htaccess ); // phpcs:ignore
	$content = preg_replace(
		"/\n?# BEGIN {$marker}.*?# END {$marker}\n?/s",
		'',
		$content
	);
	file_put_contents( $htaccess, $content ); // phpcs:ignore
}
