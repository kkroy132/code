<?php
/**
 * Shared setup for the integration suites.
 *
 * These run against a real WordPress install and a small local HTTP server,
 * so they need to be told where both live. Override with environment
 * variables when your setup differs from the defaults.
 *
 * @package LWBLC
 */

define( 'LWBLC_TEST_WP_ROOT', rtrim( getenv( 'LWBLC_WP_ROOT' ) ? getenv( 'LWBLC_WP_ROOT' ) : '/tmp/wpcore', '/' ) );
define( 'LWBLC_TEST_SERVER', rtrim( getenv( 'LWBLC_TEST_SERVER' ) ? getenv( 'LWBLC_TEST_SERVER' ) : 'http://127.0.0.1:8899', '/' ) );
define( 'LWBLC_TEST_LOG', getenv( 'LWBLC_TEST_LOG' ) ? getenv( 'LWBLC_TEST_LOG' ) : sys_get_temp_dir() . '/lwblc-access.log' );

if ( ! is_readable( LWBLC_TEST_WP_ROOT . '/wp-load.php' ) ) {
	fwrite( STDERR, "No WordPress install at " . LWBLC_TEST_WP_ROOT . ". Set LWBLC_WP_ROOT.\n" );
	exit( 1 );
}

$lwblc_probe = @file_get_contents( LWBLC_TEST_SERVER . '/ok' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A missing server is reported below.

if ( false === $lwblc_probe ) {
	fwrite( STDERR, "No test server at " . LWBLC_TEST_SERVER . ". Start it with:\n  php -S 127.0.0.1:8899 " . dirname( __FILE__ ) . "/server/router.php\n" );
	exit( 1 );
}
