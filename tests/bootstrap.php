<?php
/**
 * Starts a real WordPress for the tests, with Chairside active.
 * Run `composer test-env` once first.
 */

$root = dirname( __DIR__ );

if ( ! file_exists( $root . '/vendor/autoload.php' ) ) {
	echo "Run `composer install` first.\n";
	exit( 1 );
}
$content = getenv( 'WP_TESTS_CONTENT_DIR' ) ? getenv( 'WP_TESTS_CONTENT_DIR' ) : __DIR__ . '/.content';
if ( ! is_dir( $content . '/plugins' ) ) {
	echo "Run `composer test-env` first.\n";
	exit( 1 );
}

// Start every run from an empty SQLite database.
if ( 'mysql' !== getenv( 'WP_TESTS_DB' ) && file_exists( $content . '/database/tests.sqlite' ) ) {
	unlink( $content . '/database/tests.sqlite' );
}

require $root . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php' );

$tests_dir = $root . '/vendor/wp-phpunit/wp-phpunit';
require $tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $root ) {
		require $root . '/chairside.php';
	}
);

require $tests_dir . '/includes/bootstrap.php';
require __DIR__ . '/support/helpers.php';
