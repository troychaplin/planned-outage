<?php
/**
 * PHPUnit bootstrap for Planned Outage.
 *
 * Run inside wp-env: npm run test:php
 *
 * @package Planned_Outage
 */

$pobt_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $pobt_tests_dir ) {
	$pobt_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $pobt_tests_dir . '/includes/functions.php' ) ) {
	echo "Could not find the WordPress test library in {$pobt_tests_dir}. Run the tests with: npm run test:php" . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' );

// Activate a block theme before WordPress boots so block-template support
// is registered during theme setup.
$GLOBALS['wp_tests_options'] = array(
	'template'   => 'twentytwentyfive',
	'stylesheet' => 'twentytwentyfive',
);

require_once $pobt_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__, 2 ) . '/planned-outage.php';
	}
);

require $pobt_tests_dir . '/includes/bootstrap.php';
