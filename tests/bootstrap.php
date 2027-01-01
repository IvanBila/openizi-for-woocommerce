<?php
/**
 * Loads WordPress, WooCommerce and the plugin.
 */

if ( ! getenv( 'WP_CORE_DIR' ) ) {
	echo "Set WP_CORE_DIR to a WordPress folder with WooCommerce in wp-content/plugins.\n";
	exit( 1 );
}

$root = dirname( __DIR__ );

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $root . '/vendor/yoast/phpunit-polyfills' );

require_once $root . '/vendor/autoload.php';

$wp_phpunit = $root . '/vendor/wp-phpunit/wp-phpunit';
require_once $wp_phpunit . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $root ) {
		require_once WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';
		require_once $root . '/openizi-for-woocommerce.php';
	}
);
tests_add_filter(
	'setup_theme',
	static function () {
		WC_Install::install();
		OpenIzi_Store::install();
	}
);

require_once $wp_phpunit . '/includes/bootstrap.php';

// The test library lists this folder, which a new WordPress does not have.
wp_mkdir_p( wp_upload_dir()['basedir'] );

require_once __DIR__ . '/class-fake-bank.php';
require_once __DIR__ . '/class-openizi-testcase.php';
