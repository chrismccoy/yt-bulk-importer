<?php
/**
 * PHPUnit bootstrap.
 */

$ytbi_root  = dirname( __DIR__ );
$tests_dir  = $ytbi_root . '/vendor/wp-phpunit/wp-phpunit';

if ( ! defined( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
	define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php' );
}
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $ytbi_root . '/vendor/yoast/phpunit-polyfills' );

require_once $tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	function () use ( $ytbi_root ) {
		require $ytbi_root . '/yt-bulk-importer.php';
	}
);

require $tests_dir . '/includes/bootstrap.php';
require_once __DIR__ . '/class-ytbi-testcase.php';
