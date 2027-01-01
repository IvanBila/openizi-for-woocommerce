<?php
/**
 * Test configuration. The database named here is erased on every run.
 */

define( 'ABSPATH', rtrim( getenv( 'WP_CORE_DIR' ), '/' ) . '/' );
define( 'DB_NAME', getenv( 'WP_TESTS_DB_NAME' ) ? getenv( 'WP_TESTS_DB_NAME' ) : 'wptest' );
define( 'DB_USER', getenv( 'WP_TESTS_DB_USER' ) ? getenv( 'WP_TESTS_DB_USER' ) : 'wp' );
define( 'DB_PASSWORD', getenv( 'WP_TESTS_DB_PASSWORD' ) ? getenv( 'WP_TESTS_DB_PASSWORD' ) : 'wp' );
define( 'DB_HOST', getenv( 'WP_TESTS_DB_HOST' ) ? getenv( 'WP_TESTS_DB_HOST' ) : '127.0.0.1' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

$table_prefix = getenv( 'WP_TESTS_TABLE_PREFIX' ) ? getenv( 'WP_TESTS_TABLE_PREFIX' ) : 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride

define( 'WP_TESTS_DOMAIN', 'shop.test' );
define( 'WP_TESTS_EMAIL', 'admin@shop.test' );
define( 'WP_TESTS_TITLE', 'Shop' );
define( 'WP_PHP_BINARY', getenv( 'WP_PHP_BINARY' ) ? getenv( 'WP_PHP_BINARY' ) : PHP_BINARY );
define( 'WP_DEBUG', true );
