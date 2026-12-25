<?php
/**
 * PHPUnit bootstrap. Runs inside wp-env's tests-cli container, which sets
 * WP_TESTS_DIR to the WordPress core test library.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

$wp_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( false === $wp_tests_dir ) {
	$wp_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $wp_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "The WordPress test library was not found. Run the suite with `npm run test:php`.\n" );
	exit( 1 );
}

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' );

require_once $wp_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		// QuickPostr first, when the environment maps it in, so the tests of
		// the composer integration run against the real extension API.
		// Without it those tests are skipped.
		$quickpostr = WP_PLUGIN_DIR . '/quickpostr/quickpostr.php';
		if ( file_exists( $quickpostr ) ) {
			require $quickpostr;
		}

		require dirname( __DIR__, 2 ) . '/watchlogr.php';
	}
);

require $wp_tests_dir . '/includes/bootstrap.php';
require __DIR__ . '/TestCase.php';
