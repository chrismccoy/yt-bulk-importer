<?php
/**
 * WordPress test-suite config: the SQLite sandbox from bin/sandbox.sh, with its own database file.
 */

$ytbi_wp_dir = getenv( 'YTBI_WP_DIR' ) ? getenv( 'YTBI_WP_DIR' ) : dirname( __DIR__, 2 ) . '/ytbi-sandbox';
define( 'ABSPATH', rtrim( $ytbi_wp_dir, '/' ) . '/' );

define( 'DB_ENGINE', 'sqlite' );
define( 'DB_DIR', ABSPATH . 'wp-content/database/' );
define( 'DB_FILE', '.ht.tests.sqlite' );

define( 'DB_NAME', 'tests' );
define( 'DB_USER', '' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

$table_prefix = 'wptests_';

define( 'WP_TESTS_DOMAIN', 'localhost' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
define( 'WP_DEBUG', true );
