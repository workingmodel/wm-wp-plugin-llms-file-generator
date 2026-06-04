<?php
/**
 * PHPUnit bootstrap for WM LLM File Generator.
 *
 * Requires wp-env (or WP_TESTS_DIR pointing to a WP test suite).
 *
 * Usage with wp-env:
 *   npx wp-env start
 *   composer test
 */

$_tests_dir = getenv( 'WP_TESTS_DIR' ) ?: rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	echo "ERROR: WP test suite not found at {$_tests_dir}.\n";
	echo "Run: npx wp-env start  (or set WP_TESTS_DIR manually)\n";
	exit( 1 );
}

require_once $_tests_dir . '/includes/functions.php';

function _manually_load_plugin(): void {
	require dirname( __DIR__ ) . '/wm-llms-file-generator.php';
}
tests_add_filter( 'muplugins_loaded', '_manually_load_plugin' );

require $_tests_dir . '/includes/bootstrap.php';
