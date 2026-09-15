<?php
/**
 * Phase 3 smoke test: priority query, HEAD/GET fallback, soft failures, throttling.
 */

require dirname( __DIR__ ) . '/bootstrap.php';
require_once dirname( __DIR__, 2 ) . '/lightweight-broken-link-checker.php';

use LWBLC\Checker;
use LWBLC\Database;
use LWBLC\Scheduler;

LWBLC\Plugin::instance()->boot();

$fails = 0;
function ok( $cond, $label ) {
	global $fails;
	echo ( $cond ? 'PASS  ' : 'FAIL  ' ) . $label . "\n";
	if ( ! $cond ) {
		$fails++;
	}
}

global $wpdb;

/** Runs one check and returns [status, http_code, fail_count, http log]. */
function run_check( array $queue, array $link ) {
	global $wpdb;
	$GLOBALS['http_queue'] = $queue;
	$GLOBALS['http_log']   = array();
	$wpdb->queries         = array();
	return Checker::check_link( $link );
}

$link = array(
	'id'         => 9,
	'link_url'   => 'https://example.com/page',
	'status'     => 'pending',
	'fail_count' => 0,
	'http_code'  => 0,
);

/* --- Scheduling -------------------------------------------------------- */

$GLOBALS['as_actions'] = array();
Checker::maybe_schedule();
ok( 1 === count( $GLOBALS['as_actions'] ), 'recurring check scheduled' );
ok( 'recurring' === $GLOBALS['as_actions'][0]['type'], 'uses as_schedule_recurring_action' );
ok( 300 === $GLOBALS['as_actions'][0]['interval'], 'runs every 5 minutes' );
ok( Scheduler::HOOK_CHECK_BATCH === $GLOBALS['as_actions'][0]['hook'], 'uses the check hook' );

Checker::maybe_schedule();
ok( 1 === count( $GLOBALS['as_actions'] ), 'scheduling twice does not duplicate the job' );
ok( 15 === Checker::batch_size(), 'batch size is 15 links' );

/* --- Priority query ---------------------------------------------------- */

Database::flush_cache();
$wpdb->queries     = array();
$wpdb->var_results = array( 'wp_blc_links' ); // table_exists()
$wpdb->results     = array( array(), array(), array() );
Checker::get_due_links( 15 );

$tier_sql = array_values(
	array_filter(
		$wpdb->queries,
		function ( $query ) {
			return strpos( $query, 'SELECT id, link_url' ) === 0;
		}
	)
);

ok( 3 === count( $tier_sql ), 'the queue is built from three priority tiers (got ' . count( $tier_sql ) . ')' );

// Tier 1: never checked.
ok( strpos( $tier_sql[0], "status = 'pending'" ) !== false, 'tier 1 takes pending links' );
ok( strpos( $tier_sql[0], 'last_checked_at' ) === false, 'tier 1 has no age condition' );
ok( strpos( $tier_sql[0], 'ORDER BY post_modified_date ASC, id ASC' ) !== false, 'tier 1 checks the oldest content first' );
ok( strpos( $tier_sql[0], 'LIMIT 15' ) !== false, 'tier 1 may fill the whole batch' );

// Tier 2: working links older than a week.
ok( strpos( $tier_sql[1], "status = 'ok'" ) !== false, 'tier 2 takes ok links' );
ok( strpos( $tier_sql[1], 'last_checked_at IS NULL OR last_checked_at <' ) !== false, 'tier 2 filters by last check' );
ok( strpos( $tier_sql[1], 'ORDER BY post_modified_date ASC, id ASC' ) !== false, 'tier 2 checks the oldest content first' );

$cutoff_ok = preg_match( "/last_checked_at < '([0-9: \\-]+)'/", $tier_sql[1], $m )
	&& abs( ( time() - 604800 ) - strtotime( $m[1] . ' UTC' ) ) < 5;
ok( $cutoff_ok, 'tier 2 cutoff is 7 days' );

// Tier 3: settled broken/redirect links.
ok( strpos( $tier_sql[2], "status IN ( 'broken', 'redirect', 'skipped' )" ) !== false, 'tier 3 revisits broken, redirecting and skipped links' );
ok( strpos( $tier_sql[2], 'ORDER BY last_checked_at ASC, id ASC' ) !== false, 'tier 3 takes the longest untouched first' );

$settled_ok = preg_match( "/last_checked_at < '([0-9: \\-]+)'/", $tier_sql[2], $m3 )
	&& abs( ( time() - 2592000 ) - strtotime( $m3[1] . ' UTC' ) ) < 5;
ok( $settled_ok, 'tier 3 cutoff is 30 days' );

// No ORDER BY expression that would defeat the indexes.
foreach ( $tier_sql as $i => $sql ) {
	ok( stripos( $sql, 'CASE WHEN' ) === false, 'tier ' . ( $i + 1 ) . ' orders by a plain column, keeping the index usable' );
}

// A filled batch must not query the lower tiers at all.
Database::flush_cache();
$wpdb->queries     = array();
$wpdb->var_results = array( 'wp_blc_links' );
$wpdb->results     = array( array_fill( 0, 15, array( 'id' => 1, 'link_url' => 'https://e.example.com/a', 'fail_count' => 0 ) ) );

$due = Checker::get_due_links( 15 );
$tier_sql = array_filter(
	$wpdb->queries,
	function ( $query ) {
		return strpos( $query, 'SELECT id, link_url' ) === 0;
	}
);
ok( 15 === count( $due ), 'a full tier 1 fills the batch' );
ok( 1 === count( $tier_sql ), 'lower tiers are not queried once the batch is full' );

// A partly filled tier tops up from the next one.
Database::flush_cache();
$wpdb->queries     = array();
$wpdb->var_results = array( 'wp_blc_links' );
$wpdb->results     = array(
	array( array( 'id' => 1, 'link_url' => 'https://e.example.com/a', 'fail_count' => 0 ) ),
	array( array( 'id' => 2, 'link_url' => 'https://e.example.com/b', 'fail_count' => 0 ) ),
	array( array( 'id' => 3, 'link_url' => 'https://e.example.com/c', 'fail_count' => 0 ) ),
);

$due      = Checker::get_due_links( 15 );
$tier_sql = array_values(
	array_filter(
		$wpdb->queries,
		function ( $query ) {
			return strpos( $query, 'SELECT id, link_url' ) === 0;
		}
	)
);
ok( 3 === count( $due ), 'tiers are combined until the batch is full' );
ok( strpos( $tier_sql[1], 'LIMIT 14' ) !== false, 'each tier only asks for the remaining slots' );
ok( strpos( $tier_sql[2], 'LIMIT 13' ) !== false, 'the last tier asks for what is still left' );

/* --- Status decisions -------------------------------------------------- */

$result = run_check( array( 200 ), $link );
ok( Database::STATUS_OK === $result['status'], '200 marks the link ok' );
ok( 0 === $result['fail_count'], 'success resets fail_count' );
ok( 1 === count( $GLOBALS['http_log'] ), 'a successful HEAD needs no GET' );
ok( 'HEAD' === $GLOBALS['http_log'][0]['method'], 'HEAD is tried first' );
ok( 10 === $GLOBALS['http_log'][0]['args']['timeout'], 'timeout is 10 seconds' );
$update = end( $wpdb->queries );
ok( strpos( $update, '"last_checked_at"' ) !== false, 'last_checked_at written' );
ok( strpos( $update, '"http_code":200' ) !== false, 'http code stored' );

$result = run_check( array( 301 ), $link );
ok( Database::STATUS_REDIRECT === $result['status'], '301 marks the link as redirect' );
ok( 1 === count( $GLOBALS['http_log'] ), 'redirects are not retried with GET' );

// HEAD blocked by the server, GET proves the page is fine.
$result = run_check( array( 405, 200 ), $link );
ok( Database::STATUS_OK === $result['status'], 'HEAD 405 + GET 200 is not a false positive' );
ok( 2 === count( $GLOBALS['http_log'] ), 'GET double check performed' );
ok( 'GET' === $GLOBALS['http_log'][1]['method'], 'second request is a GET' );
ok( 200 === $result['http_code'], 'GET result wins' );

// Genuine 404 confirmed by GET.
$result = run_check( array( 404, 404 ), $link );
ok( Database::STATUS_PENDING === $result['status'], 'first 404 does not confirm broken' );
ok( 1 === $result['fail_count'], 'first 404 increments fail_count' );

$result = run_check( array( 404, 404 ), array_merge( $link, array( 'fail_count' => 1 ) ) );
ok( Database::STATUS_PENDING === $result['status'], 'second 404 still not broken' );
ok( 2 === $result['fail_count'], 'second 404 increments fail_count' );

$result = run_check( array( 404, 404 ), array_merge( $link, array( 'fail_count' => 2 ) ) );
ok( Database::STATUS_BROKEN === $result['status'], 'third consecutive failure confirms broken' );
ok( 3 === $result['fail_count'], 'fail_count reaches the threshold' );

// 403 / 429 are soft failures.
$result = run_check( array( 403, 403 ), $link );
ok( Database::STATUS_PENDING === $result['status'], '403 is not instantly broken' );
ok( 1 === $result['fail_count'], '403 increments fail_count' );
ok( Checker::is_soft_failure( 429 ), '429 counts as a soft failure' );

$result = run_check( array( 429, 429 ), array_merge( $link, array( 'fail_count' => 2 ) ) );
ok( Database::STATUS_BROKEN === $result['status'], 'three 429s in a row confirm broken' );

// A 403 that later answers 200 recovers.
$result = run_check( array( 403, 200 ), array_merge( $link, array( 'fail_count' => 2 ) ) );
ok( Database::STATUS_OK === $result['status'], 'recovered link goes back to ok' );
ok( 0 === $result['fail_count'], 'recovery clears fail_count' );

// Transport failures (timeout / DNS).
$result = run_check( array( new WP_Error( 'http_request_failed', 'timeout' ), new WP_Error( 'http_request_failed', 'timeout' ) ), $link );
ok( Database::STATUS_PENDING === $result['status'], 'timeout counts as a soft failure' );
ok( 0 === $result['http_code'], 'unreachable link stores http code 0' );
ok( 2 === count( $GLOBALS['http_log'] ), 'timeout is double checked with GET' );

$result = run_check( array( new WP_Error( 'http_request_failed', 'timeout' ), new WP_Error( 'http_request_failed', 'timeout' ) ), array_merge( $link, array( 'fail_count' => 2 ) ) );
ok( Database::STATUS_BROKEN === $result['status'], 'third timeout confirms broken' );

/* --- Same-host throttling ---------------------------------------------- */

$rows = array(
	array(
		'id'         => 1,
		'link_url'   => 'https://same.example.com/a',
		'fail_count' => 0,
	),
	array(
		'id'         => 2,
		'link_url'   => 'https://same.example.com/b',
		'fail_count' => 0,
	),
);

$wpdb->var_results     = array( 'wp_blc_links' );
$wpdb->results         = array( $rows );
$GLOBALS['http_queue'] = array( 200, 200 );
$GLOBALS['http_log']   = array();

$started = microtime( true );
$checked = Checker::run_batch();
$elapsed = microtime( true ) - $started;

ok( 2 === $checked, 'batch checked both links' );
ok( $elapsed >= 0.3, sprintf( 'same host requests are spaced out (%.2fs)', $elapsed ) );

$rows[1]['link_url']   = 'https://other.example.com/b';
$wpdb->var_results     = array( 'wp_blc_links' );
$wpdb->results         = array( $rows );
$GLOBALS['http_queue'] = array( 200, 200 );

$started = microtime( true );
Checker::run_batch();
$elapsed = microtime( true ) - $started;

ok( $elapsed < 0.3, sprintf( 'different hosts are not delayed (%.2fs)', $elapsed ) );

/* --- Manual recheck ---------------------------------------------------- */

$wpdb->results         = array( array( array_merge( $link, array( 'fail_count' => 2 ) ) ) );
$GLOBALS['http_queue'] = array( 404, 404 );
$result                = Checker::recheck( 9 );
ok( Database::STATUS_PENDING === $result['status'], 'manual recheck restarts the failure counter' );
ok( 1 === $result['fail_count'], 'manual recheck counts as the first failure' );

$wpdb->results = array( array() );
ok( null === Checker::recheck( 999 ), 'recheck of a missing link returns null' );

/* --- Hooks ------------------------------------------------------------- */

ok( isset( $GLOBALS['wp_hooks'][ Scheduler::HOOK_CHECK_BATCH ] ), 'check batch hook has a listener' );
ok( isset( $GLOBALS['wp_hooks']['wp_ajax_lwblc_recheck_link'] ), 'recheck AJAX endpoint registered' );
ok( isset( $GLOBALS['wp_hooks']['admin_init'] ), 'scheduling verified on admin_init only' );

echo $fails ? "\n{$fails} FAILURE(S)\n" : "\nAll Phase 3 checks passed\n";
exit( $fails ? 1 : 0 );
