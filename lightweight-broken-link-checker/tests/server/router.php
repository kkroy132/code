<?php
/**
 * Fixture HTTP server for the integration suites.
 *
 * Answers a fixed set of paths with the responses a link checker has to tell
 * apart, and records every request so a suite can assert on the traffic.
 *
 * Run with: php -S 127.0.0.1:8899 tests/server/router.php
 *
 * @package LWBLC
 */

$path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$method = $_SERVER['REQUEST_METHOD'];
$log = getenv( 'LWBLC_TEST_LOG' ) ? getenv( 'LWBLC_TEST_LOG' ) : sys_get_temp_dir() . '/lwblc-access.log';
file_put_contents( $log, "{$method} {$path}\n", FILE_APPEND );

switch ( $path ) {
	case '/ok':
		http_response_code( 200 ); echo 'fine'; break;
	case '/missing':
		http_response_code( 404 ); echo 'nope'; break;
	case '/moved':
		header( 'Location: /ok' ); http_response_code( 301 ); break;
	case '/head-blocked':
		// Classic false positive: HEAD refused, GET fine.
		if ( 'HEAD' === $method ) { http_response_code( 405 ); } else { http_response_code( 200 ); echo 'fine'; }
		break;
	case '/to-private':
		header( 'Location: http://169.254.169.254/latest/meta-data/' ); http_response_code( 302 ); break;
	case '/forbidden':
		http_response_code( 403 ); break;
	case '/slow':
		sleep( 30 ); http_response_code( 200 ); break;
	default:
		http_response_code( 200 ); echo 'root';
}
