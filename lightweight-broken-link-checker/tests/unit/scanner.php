<?php
/**
 * Phase 2 smoke test: link extraction, storage rules, batch chaining, AJAX payload.
 */

require dirname( __DIR__ ) . '/bootstrap.php';
require_once dirname( __DIR__, 2 ) . '/lightweight-broken-link-checker.php';

use LWBLC\Ajax;
use LWBLC\Scanner;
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

/* --- URL normalisation ------------------------------------------------- */

ok( '' === Scanner::normalize_url( 'mailto:hi@example.com' ), 'mailto: skipped' );
ok( '' === Scanner::normalize_url( 'tel:+880123456' ), 'tel: skipped' );
ok( '' === Scanner::normalize_url( '#section-2' ), 'in-page anchor skipped' );
ok( '' === Scanner::normalize_url( '' ), 'empty href skipped' );
ok( '' === Scanner::normalize_url( 'javascript:void(0)' ), 'javascript: skipped' );
ok( '' === Scanner::normalize_url( 'ftp://files.example.com/a.zip' ), 'non-http scheme skipped' );
ok( 'https://example.com/page' === Scanner::normalize_url( 'https://example.com/page#top' ), 'fragment stripped' );
ok( 'http://cdn.example.com/x.png' === Scanner::normalize_url( '//cdn.example.com/x.png' ), 'protocol relative takes the scheme of the document' );
ok( 'http://example.test/about' === Scanner::normalize_url( '/about' ), 'root relative resolved against home_url' );
ok( 'http://example.test/about.html' === Scanner::normalize_url( 'about.html' ), 'document relative href resolved' );
ok( '' === Scanner::normalize_url( 'https://example.com/' . str_repeat( 'a', 2100 ) ), 'over-long URL skipped' );

/* --- Extraction -------------------------------------------------------- */

$content = '
	<p>Intro <a href="https://good.example.com/a">good</a> and
	<a href="mailto:hi@example.com">mail</a>,
	<a href="#jump">jump</a>,
	<a href="tel:12345">call</a>,
	<a href="/local-page">local</a>,
	<a href="https://good.example.com/a">duplicate</a>,
	<a href="https://uni.example.com/বাংলা">unicode <strong>text</strong></a>,
	<a>no href</a></p>';

$links = Scanner::extract_links( $content );
$urls  = wp_list_pluck( $links, 'url' );

ok( count( $links ) === 3, 'extracted exactly the 3 checkable links (got ' . count( $links ) . ')' );
ok( in_array( 'https://good.example.com/a', $urls, true ), 'absolute link kept' );
ok( in_array( 'http://example.test/local-page', $urls, true ), 'relative link resolved' );
ok( 1 === count( array_keys( $urls, 'https://good.example.com/a', true ) ), 'duplicate URL collapsed' );
ok( 'unicode text' === $links[2]['text'], 'anchor text flattened from nested markup' );
ok( array() === Scanner::extract_links( '<p>No links here</p>' ), 'content without links returns empty' );
ok( array() === Scanner::extract_links( '' ), 'empty content returns empty' );

// Malformed HTML must not throw.
$broken = Scanner::extract_links( '<p><a href="https://x.example.com">unclosed<div></p>' );
ok( 1 === count( $broken ), 'malformed HTML still parsed' );

/* --- store_link -------------------------------------------------------- */

global $wpdb;

$wpdb->queries     = array();
$wpdb->var_results = array( null ); // No existing row.
$inserted          = Scanner::store_link( 'https://a.example.com/x', 'Anchor', 12, 'Post title', '2026-01-02 03:04:05' );

ok( true === $inserted, 'new link inserted' );
$insert_sql = end( $wpdb->queries );
ok( strpos( $insert_sql, 'INSERT wp_blc_links' ) === 0, 'insert targets the links table' );
ok( strpos( $insert_sql, '"status":"pending"' ) !== false, 'new link starts as pending' );
ok( strpos( $insert_sql, '"post_modified_date":"2026-01-02 03:04:05"' ) !== false, 'post_modified_date stored' );

$wpdb->queries     = array();
$wpdb->var_results = array( 7 ); // Existing row id.
$again             = Scanner::store_link( 'https://a.example.com/x', 'New anchor', 12, 'New title', '2026-05-06 07:08:09' );

ok( false === $again, 'existing link is not re-inserted' );
$update_sql = end( $wpdb->queries );
ok( strpos( $update_sql, 'UPDATE wp_blc_links' ) === 0, 'existing link updated' );
ok( strpos( $update_sql, '"post_modified_date":"2026-05-06 07:08:09"' ) !== false, 'post_modified_date refreshed' );
ok( strpos( $update_sql, 'status' ) === false, 'update never touches status' );
ok( strpos( $update_sql, 'fail_count' ) === false, 'update never touches fail_count' );
ok( strpos( $update_sql, 'last_checked_at' ) === false, 'update never touches last_checked_at' );

/* --- Batch processing -------------------------------------------------- */

$GLOBALS['as_actions'] = array();
$wpdb->queries         = array();
$wpdb->var_results     = array( 120 ); // count_scannable_posts()

$start = Scanner::start();
ok( ! empty( $start['success'] ), 'scan starts' );
ok( Scanner::is_running(), 'state marked as running' );

$state = Scanner::get_state();
ok( 120 === $state['total'], 'total post count recorded' );
ok( 1 === count( $GLOBALS['as_actions'] ), 'first batch scheduled' );
ok( Scheduler::HOOK_SCAN_BATCH === $GLOBALS['as_actions'][0]['hook'], 'batch uses the scan hook' );
ok( 'single' === $GLOBALS['as_actions'][0]['type'], 'batch is a single action, not wp-cron' );
ok( array( 0 ) === $GLOBALS['as_actions'][0]['args'], 'first batch starts at offset 0' );
ok( 'lwblc' === $GLOBALS['as_actions'][0]['group'], 'actions run in the lwblc group' );

// A full batch of 50 posts must chain the next batch.
$posts = array();
for ( $i = 1; $i <= 50; $i++ ) {
	$posts[] = array(
		'ID'                => $i,
		'post_title'        => 'Post ' . $i,
		'post_content'      => '<a href="https://example.com/p' . $i . '">x</a>',
		'post_modified_gmt' => '2026-03-01 00:00:00',
	);
}

$GLOBALS['as_actions'] = array();
$wpdb->results         = array( $posts );
$wpdb->var_results     = array_fill( 0, 50, null );

Scanner::run_batch( 0 );

$state = Scanner::get_state();
ok( 50 === $state['scanned'], 'batch counted 50 posts' );
ok( 50 === $state['links_found'], 'batch stored 50 new links' );
ok( 1 === count( $GLOBALS['as_actions'] ), 'next batch chained' );
ok( array( 50 ) === $GLOBALS['as_actions'][0]['args'], 'next batch continues at offset 50' );
ok( Scanner::is_running(), 'scan still running mid-way' );

// A short batch ends the scan.
$GLOBALS['as_actions'] = array();
$wpdb->results         = array( array( $posts[0] ) );
$wpdb->var_results     = array( null );

Scanner::run_batch( 50 );

ok( ! Scanner::is_running(), 'short batch finishes the scan' );
ok( 0 === count( $GLOBALS['as_actions'] ), 'no further batch scheduled after finishing' );
ok( '' !== Scanner::get_state()['finished_at'], 'finish time recorded' );

// An empty batch finishes without errors too.
$wpdb->results = array( array() );
$state         = Scanner::get_state();
Scanner::run_batch( 100 );
ok( ! Scanner::is_running(), 'run_batch on a stopped scan is a no-op' );

/* --- AJAX payload ------------------------------------------------------ */

$wpdb->var_results = array( 'wp_blc_links' );
$wpdb->results     = array(
	array(
		array(
			'status' => 'broken',
			'total'  => 4,
		),
		array(
			'status' => 'pending',
			'total'  => 6,
		),
	),
);

$payload = Ajax::progress_payload();
ok( isset( $payload['percent'], $payload['scanned'], $payload['total'], $payload['counts'] ), 'progress payload shape' );
ok( 100 === $payload['percent'], 'finished scan reports 100%' );
ok( 4 === $payload['counts']['broken'] && 6 === $payload['counts']['pending'], 'status counts included' );
ok( 0 === $payload['counts']['ok'], 'missing statuses default to zero' );
ok( 10 === $payload['total_links'], 'total link count summed' );
ok( is_string( $payload['next_check'] ), 'next check label present' );

// Endpoints registered.
foreach ( array( 'wp_ajax_lwblc_start_scan', 'wp_ajax_lwblc_cancel_scan', 'wp_ajax_lwblc_scan_progress' ) as $hook ) {
	ok( isset( $GLOBALS['wp_hooks'][ $hook ] ), "AJAX endpoint {$hook} registered" );
}
ok( isset( $GLOBALS['wp_hooks'][ Scheduler::HOOK_SCAN_BATCH ] ), 'scan batch hook has a listener' );

echo $fails ? "\n{$fails} FAILURE(S)\n" : "\nAll Phase 2 checks passed\n";
exit( $fails ? 1 : 0 );
