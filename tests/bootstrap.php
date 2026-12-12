<?php
/**
 * PHPUnit bootstrap for the Masar integration tests.
 *
 * Uses the WordPress test library. Point WP_TESTS_DIR (or WP_PHPUNIT__DIR when
 * the wp-phpunit/wp-phpunit Composer package is used) at it.
 *
 * @package Masar
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions -- CLI test bootstrap.

$masar_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $masar_tests_dir ) {
	$masar_tests_dir = getenv( 'WP_PHPUNIT__DIR' );
}
if ( ! $masar_tests_dir ) {
	$masar_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $masar_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "Could not find the WordPress test library in {$masar_tests_dir}. Set WP_TESTS_DIR.\n" );
	exit( 1 );
}

$masar_polyfills = getenv( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' );
if ( $masar_polyfills && ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $masar_polyfills );
}

require_once $masar_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/masar-client-portal.php';
	}
);

require $masar_tests_dir . '/includes/bootstrap.php';

// Create the tables, role and options once, outside any test transaction.
Masar\Installer::install();

require __DIR__ . '/class-masar-test-case.php';
