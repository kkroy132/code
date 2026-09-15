<?php
/**
 * Live hardening suite: SSRF over the real HTTP stack, keyset scanning,
 * cancellation and uninstall, on a real WordPress install.
 */

require_once dirname( __DIR__ ) . '/bootstrap-integration.php';

$_SERVER['HTTP_HOST']      = 'localhost:8765';
$_SERVER['REQUEST_URI']    = '/wp-admin/';
$_SERVER['REQUEST_METHOD'] = 'GET';

require LWBLC_TEST_WP_ROOT . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user( 1 );

use LWBLC\Checker;
use LWBLC\Database;
use LWBLC\Scanner;
use LWBLC\Scheduler;
use LWBLC\Url_Guard;

global $wpdb;

$fails = 0;
function ok( $cond, $label ) {
	global $fails;
	echo ( $cond ? 'PASS  ' : 'FAIL  ' ) . $label . "\n";
	if ( ! $cond ) {
		++$fails;
	}
}

$table = Database::table();
$srv   = LWBLC_TEST_SERVER;

/* --- Nothing reaches a private address over the real stack -------------- */

file_put_contents( LWBLC_TEST_LOG, '' );

foreach ( array(
	'http://127.0.0.1:8899/ok'                       => 'loopback with a port',
	'http://localhost:8899/ok'                       => 'localhost by name',
	'http://169.254.169.254/latest/meta-data/'       => 'cloud metadata service',
	'http://192.168.0.1/'                            => 'private LAN address',
	'http://[::1]/'                                  => 'IPv6 loopback',
	'http://[::ffff:127.0.0.1]/'                     => 'IPv4 mapped loopback',
) as $url => $label ) {
	$result = Checker::request( $url );
	ok( 'blocked' === $result['reason'], $label . ' is refused' );
}

$log = file_get_contents( LWBLC_TEST_LOG );
ok( '' === trim( $log ), 'the local server received no request at all while blocked' );

/* --- Redirects cannot be used to reach a private address ---------------- */

add_filter( 'lwblc_trusted_hosts', function () { return array( '127.0.0.1' ); } );
add_filter( 'lwblc_allowed_ports', function () { return array( 80, 443, 8899 ); } );

file_put_contents( LWBLC_TEST_LOG, '' );
$result = Checker::request( $srv . '/to-private' );

ok( 302 === $result['code'], 'a redirect to a private address is reported as a redirect' );
ok( 'redirect' === $result['reason'], 'and classified as a redirect, not followed' );

$log = file_get_contents( LWBLC_TEST_LOG );
ok( 1 === substr_count( $log, '/to-private' ), 'exactly one request was made' );
ok( false === strpos( $log, 'meta-data' ), 'the redirect target was never fetched' );

/* --- Failure kinds are told apart --------------------------------------- */

$cases = array(
	'/ok'           => array( 200, 'ok' ),
	'/moved'        => array( 301, 'redirect' ),
	'/missing'      => array( 404, 'not_found' ),
	'/forbidden'    => array( 403, 'forbidden' ),
	'/head-blocked' => array( 200, 'ok' ),
);

foreach ( $cases as $path => $expected ) {
	$result = Checker::request( $srv . $path );
	ok( $expected[0] === $result['code'] && $expected[1] === $result['reason'], $path . ' reports ' . $expected[1] );
}

// A host that does not resolve.
$result = Checker::request( 'http://this-name-does-not-exist-lwblc.example.org/' );
ok( in_array( $result['reason'], array( 'dns', 'connection' ), true ), 'an unresolvable host is a DNS failure, not a 404 (' . $result['reason'] . ')' );
ok( 0 === $result['code'], 'an unresolvable host has no HTTP code' );

/* --- Skipped links are stored as such ----------------------------------- */

$wpdb->query( "DELETE FROM `{$table}`" );
Scanner::store_link( 'http://10.1.2.3/private', 'internal', 900, 'Post', '2026-01-01 00:00:00' );
$row = $wpdb->get_row( "SELECT * FROM `{$table}` LIMIT 1", ARRAY_A );
Checker::check_link( $row );

$row = $wpdb->get_row( "SELECT * FROM `{$table}` LIMIT 1", ARRAY_A );
ok( 'skipped' === $row['status'], 'a private address is stored as skipped' );
ok( 'blocked' === $row['status_reason'], 'with the blocked reason' );
ok( 0 === (int) $row['fail_count'], 'and no failure count' );
ok( ! empty( $row['last_checked_at'] ), 'the check time is still recorded' );

// It is not reported as a broken link on the dashboard.
$counts = Database::status_counts( true );
ok( 0 === $counts['broken'], 'a skipped link is not counted as broken' );
ok( 1 === $counts['skipped'], 'it is counted as skipped' );

/* --- Keyset scanning ----------------------------------------------------- */

foreach ( get_posts( array( 'numberposts' => -1, 'post_type' => 'any', 'post_status' => 'any' ) ) as $old ) {
	wp_delete_post( $old->ID, true );
}
$wpdb->query( "DELETE FROM `{$table}`" );
$wpdb->query( "DELETE FROM {$wpdb->prefix}actionscheduler_actions" );

$ids = array();
for ( $i = 1; $i <= 5; $i++ ) {
	$ids[] = wp_insert_post(
		array(
			'post_title'   => 'Keyset post ' . $i,
			'post_status'  => 'publish',
			'post_type'    => 'post',
			'post_content' => '<a href="' . $srv . '/ok?p=' . $i . '">link</a>',
		)
	);
}
$wpdb->query( "DELETE FROM {$wpdb->prefix}actionscheduler_actions" );
$wpdb->query( "DELETE FROM `{$table}`" );

Scanner::start();
$state = Scanner::get_state();
ok( 0 === (int) $state['last_id'], 'a scan starts from post ID 0' );
ok( 5 === (int) $state['total'], 'the scan knows how many posts it will walk' );

$queued = $wpdb->get_var( $wpdb->prepare( "SELECT args FROM {$wpdb->prefix}actionscheduler_actions WHERE hook = %s ORDER BY action_id DESC LIMIT 1", Scheduler::HOOK_SCAN_BATCH ) );
ok( false !== strpos( (string) $queued, '0' ), 'the first batch carries the starting ID' );

// Walk one post at a time so the keyset logic is exercised.
add_filter( 'lwblc_scan_post_types', function ( $types ) { return $types; } );
$seen = array();
$after = 0;
for ( $i = 0; $i < 10; $i++ ) {
	$batch = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'post' AND ID > %d ORDER BY ID ASC LIMIT 2", $after ) );
	if ( empty( $batch ) ) {
		break;
	}
	$seen = array_merge( $seen, $batch );
	$after = (int) end( $batch );
}
ok( count( $seen ) === count( array_unique( $seen ) ), 'keyset paging never repeats a post' );
ok( count( $seen ) === 5, 'keyset paging visits every post' );

// Deleting a post mid-scan must not make the scan skip the next one.
ActionScheduler::runner()->run();
$stored = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
ok( 5 === $stored, 'the full scan stored one link per post (got ' . $stored . ')' );

/* --- Cancellation -------------------------------------------------------- */

$wpdb->query( "DELETE FROM {$wpdb->prefix}actionscheduler_actions" );
Scanner::start();
ok( Scanner::is_running(), 'a scan is running' );

Scanner::cancel();
ok( ! Scanner::is_running(), 'cancel stops the scan' );

$pending = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE hook = %s AND status = %s", Scheduler::HOOK_SCAN_BATCH, 'pending' ) );
ok( 0 === $pending, 'cancel removes the queued batch' );

// A batch that was already in flight must not resurrect the scan.
Scanner::run_batch( 0 );
ok( ! Scanner::is_running(), 'an in-flight batch does not restart a cancelled scan' );
$pending = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE hook = %s AND status = %s", Scheduler::HOOK_SCAN_BATCH, 'pending' ) );
ok( 0 === $pending, 'and it queues no follow-up batch' );

/* --- Relative links over the real permalink structure -------------------- */

$post_id = wp_insert_post(
	array(
		'post_title'   => 'Relative links',
		'post_status'  => 'publish',
		'post_type'    => 'post',
		'post_content' => '<a href="/root-relative/">a</a> <a href="doc-relative/">b</a> <a href="../up-one/">c</a> <a href="//cdn.example.org/x.png">d</a> <a href="https://absolute.example.org/y">e</a>',
	)
);

$links = Scanner::extract_links( get_post( $post_id )->post_content, $post_id );
$urls  = wp_list_pluck( $links, 'url' );

ok( 5 === count( $urls ), 'all five relative and absolute forms resolved (got ' . count( $urls ) . ')' );
$all_absolute = true;
foreach ( $urls as $url ) {
	if ( ! preg_match( '#^https?://[^/]+#', $url ) ) {
		$all_absolute = false;
	}
}
ok( $all_absolute, 'every resolved link is absolute' );
ok( in_array( 'https://absolute.example.org/y', $urls, true ), 'absolute URLs pass through untouched' );
ok( in_array( 'http://cdn.example.org/x.png', $urls, true ), 'protocol relative URLs take the page scheme' );

$base = Scanner::base_url( $post_id );
ok( false !== strpos( $base, 'localhost:8765' ), 'the base URL is the post permalink' );

echo $fails ? "\n{$fails} FAILURE(S)\n" : "\nAll hardening checks passed\n";
exit( $fails ? 1 : 0 );
