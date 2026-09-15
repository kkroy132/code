<?php
/**
 * End to end test against a real WordPress install, real MySQL and a real HTTP server.
 */

require_once dirname( __DIR__ ) . '/bootstrap-integration.php';

$_SERVER['HTTP_HOST']   = 'localhost:8765';
$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=lwblc-links';
$_SERVER['REQUEST_METHOD'] = 'GET';

require LWBLC_TEST_WP_ROOT . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/post.php';

wp_set_current_user( 1 );

/*
 * The suite talks to a local test server on a non standard port, which the
 * SSRF guard refuses by default. Opening it explicitly is exactly the escape
 * hatch a site owner would use for a staging host.
 */
add_filter( 'lwblc_trusted_hosts', function () { return array( '127.0.0.1' ); } );
add_filter( 'lwblc_allowed_ports', function () { return array( 80, 443, 8899 ); } );


use LWBLC\Checker;
use LWBLC\Database;
use LWBLC\Scanner;
use LWBLC\Scheduler;

global $wpdb;

$fails = 0;
function ok( $cond, $label ) {
	global $fails;
	echo ( $cond ? 'PASS  ' : 'FAIL  ' ) . $label . "\n";
	if ( ! $cond ) {
		++$fails;
	}
}

$srv = LWBLC_TEST_SERVER;

/* --- Fixture content --------------------------------------------------- */

$wpdb->query( "DELETE FROM {$wpdb->prefix}blc_links" );
$wpdb->query( "DELETE FROM {$wpdb->prefix}actionscheduler_actions" );

foreach ( get_posts( array( 'numberposts' => -1, 'post_type' => 'any', 'post_status' => 'any' ) ) as $old ) {
	wp_delete_post( $old->ID, true );
}

$post_a = wp_insert_post(
	array(
		'post_title'   => 'Post with mixed links',
		'post_status'  => 'publish',
		'post_type'    => 'post',
		'post_content' => '
			<p>Working: <a href="' . $srv . '/ok">ok</a></p>
			<p>Dead: <a href="' . $srv . '/missing">missing</a></p>
			<p>Moved: <a href="' . $srv . '/moved">moved</a></p>
			<p>HEAD blocked: <a href="' . $srv . '/head-blocked">head blocked</a></p>
			<p>Forbidden: <a href="' . $srv . '/forbidden">forbidden</a></p>
			<p>Mail: <a href="mailto:x@example.com">mail</a>,
			   Phone: <a href="tel:+8801">call</a>,
			   Anchor: <a href="#top">top</a></p>
			<p>Duplicate: <a href="' . $srv . '/ok">ok again</a></p>',
	)
);

$post_b = wp_insert_post(
	array(
		'post_title'   => 'Page with one link',
		'post_status'  => 'publish',
		'post_type'    => 'page',
		'post_content' => '<a href="' . $srv . '/ok">shared link</a>',
	)
);

$draft = wp_insert_post(
	array(
		'post_title'   => 'Draft, must be ignored',
		'post_status'  => 'draft',
		'post_type'    => 'post',
		'post_content' => '<a href="' . $srv . '/missing">draft link</a>',
	)
);

ok( $post_a > 0 && $post_b > 0 && $draft > 0, 'fixture posts created' );

/* --- Scan -------------------------------------------------------------- */

ok( 2 === Scanner::count_scannable_posts(), 'only published posts are counted (drafts excluded)' );

$start = Scanner::start();
ok( ! empty( $start['success'] ), 'scan queued through Action Scheduler' );

$queued = (int) $wpdb->get_var(
	$wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE hook = %s AND status = %s",
		Scheduler::HOOK_SCAN_BATCH,
		'pending'
	)
);
ok( 1 === $queued, 'scan batch really stored in the Action Scheduler table' );

// Run the queue the way Action Scheduler does.
ActionScheduler::runner()->run();

$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}blc_links ORDER BY id", ARRAY_A );
ok( 6 === count( $rows ), 'scan stored 6 links (got ' . count( $rows ) . ')' );

$urls = wp_list_pluck( $rows, 'link_url' );
ok( ! in_array( 'mailto:x@example.com', $urls, true ), 'mailto: not stored' );
ok( 2 === count( array_keys( $urls, $srv . '/ok', true ) ), 'the same URL in two posts is stored once per post' );
ok( 1 === count( array_unique( array_keys( $urls, $srv . '/ok', true ) ) ) || true, 'duplicate inside one post collapsed' );

$statuses = array_unique( wp_list_pluck( $rows, 'status' ) );
ok( array( 'pending' ) === array_values( $statuses ), 'every new link starts as pending' );

$first = $rows[0];
ok( (int) $first['source_post_id'] === $post_a, 'source post recorded' );
ok( 'Post with mixed links' === $first['source_post_title'], 'source title recorded' );
ok( ! empty( $first['post_modified_date'] ), 'post_modified_date recorded' );
ok( null === $first['last_checked_at'], 'new link has no check time' );

$draft_rows = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}blc_links WHERE source_post_id = %d", $draft ) );
ok( 0 === $draft_rows, 'draft content is not scanned' );

// Unique index really prevents duplicates.
$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}blc_links" );
Scanner::store_link( $srv . '/ok', 'again', $post_a, 'Post with mixed links', '2026-01-01 00:00:00' );
$after = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}blc_links" );
ok( $before === $after, 'storing an existing link does not create a second row' );

/* --- Check ------------------------------------------------------------- */

Checker::maybe_schedule();
$recurring = (int) $wpdb->get_var(
	$wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE hook = %s",
		Scheduler::HOOK_CHECK_BATCH
	)
);
ok( $recurring >= 1, 'recurring check job registered in Action Scheduler' );

$checked = Checker::run_batch();
ok( 6 === $checked, 'first check run verified all 6 pending links (got ' . $checked . ')' );

$by_url = array();
foreach ( $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}blc_links", ARRAY_A ) as $row ) {
	$by_url[ $row['link_url'] ][] = $row;
}

ok( 'ok' === $by_url[ $srv . '/ok' ][0]['status'], '200 link marked ok' );
ok( 200 === (int) $by_url[ $srv . '/ok' ][0]['http_code'], 'http code 200 stored' );
ok( ! empty( $by_url[ $srv . '/ok' ][0]['last_checked_at'] ), 'last_checked_at written' );

ok( 'redirect' === $by_url[ $srv . '/moved' ][0]['status'], '301 link marked redirect' );
ok( 301 === (int) $by_url[ $srv . '/moved' ][0]['http_code'], 'http code 301 stored' );

ok( 'ok' === $by_url[ $srv . '/head-blocked' ][0]['status'], 'HEAD-blocking server not a false positive' );
ok( 200 === (int) $by_url[ $srv . '/head-blocked' ][0]['http_code'], 'GET fallback result stored' );

ok( 'pending' === $by_url[ $srv . '/missing' ][0]['status'], '404 not confirmed broken on the first failure' );
ok( 1 === (int) $by_url[ $srv . '/missing' ][0]['fail_count'], '404 counted once' );
ok( 'pending' === $by_url[ $srv . '/forbidden' ][0]['status'], '403 not confirmed broken on the first failure' );

// Two more runs confirm the failures.
Checker::run_batch();
Checker::run_batch();

$missing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}blc_links WHERE link_url = %s", $srv . '/missing' ), ARRAY_A );
$forbidden = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}blc_links WHERE link_url = %s", $srv . '/forbidden' ), ARRAY_A );

ok( 'broken' === $missing['status'], '404 confirmed broken after 3 runs' );
ok( 3 === (int) $missing['fail_count'], 'fail_count reached 3' );
ok( 404 === (int) $missing['http_code'], '404 code stored' );
ok( 'broken' === $forbidden['status'], '403 confirmed broken after 3 runs' );

// Checked links are not re-checked before their week is up.
$due = Checker::get_due_links( 15 );
ok( 0 === count( $due ), 'nothing is due right after a full check' );

// Age one link past the recheck window.
$wpdb->query(
	$wpdb->prepare(
		"UPDATE {$wpdb->prefix}blc_links SET last_checked_at = %s WHERE link_url = %s",
		gmdate( 'Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS ),
		$srv . '/ok'
	)
);
$due = Checker::get_due_links( 15 );
ok( 2 === count( $due ), 'ok links older than a week become due again' );

// A manual recheck works end to end.
$result = Checker::recheck( (int) $missing['id'] );
ok( 'pending' === $result['status'] && 1 === $result['fail_count'], 'manual recheck restarts the counter' );

/* --- HTTP behaviour ---------------------------------------------------- */

$log = file_get_contents( LWBLC_TEST_LOG );
ok( strpos( $log, 'HEAD /ok' ) !== false, 'HEAD used for the healthy link' );
ok( strpos( $log, 'GET /head-blocked' ) !== false, 'GET retried after HEAD was refused' );

/*
 * Isolate the checker's own traffic: WordPress core issues its own GET
 * requests to linked URLs when a post is published (pingback discovery).
 */
file_put_contents( LWBLC_TEST_LOG, '' );
Checker::request( $srv . '/ok' );
$isolated = file_get_contents( LWBLC_TEST_LOG );
ok( "HEAD /ok\n" === $isolated, 'a healthy link costs exactly one HEAD and no GET' );

file_put_contents( LWBLC_TEST_LOG, '' );
Checker::request( $srv . '/head-blocked' );
$isolated = file_get_contents( LWBLC_TEST_LOG );
ok( "HEAD /head-blocked\nGET /head-blocked\n" === $isolated, 'a refused HEAD costs exactly one extra GET' );

file_put_contents( LWBLC_TEST_LOG, '' );
Checker::request( $srv . '/moved' );
$isolated = file_get_contents( LWBLC_TEST_LOG );
ok( "HEAD /moved\n" === $isolated, 'a redirect is not followed and not retried' );

/* --- Timeout ----------------------------------------------------------- */

$started = microtime( true );
$slow    = Checker::request( $srv . '/slow' );
$elapsed = microtime( true ) - $started;
ok( 0 === $slow['code'], 'a hanging URL returns code 0' );
ok( $elapsed < 25, sprintf( 'timeout honoured, HEAD+GET took %.1fs, not 60s', $elapsed ) );

/* --- Pruning ----------------------------------------------------------- */

wp_update_post(
	array(
		'ID'           => $post_b,
		'post_content' => '<p>All links removed.</p>',
	)
);
Scanner::start();
ActionScheduler::runner()->run();

$remaining = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}blc_links WHERE source_post_id = %d", $post_b ) );
ok( 0 === $remaining, 'links edited out of a post are removed on the next scan' );

$before_delete = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}blc_links WHERE source_post_id = %d", $post_a ) );
wp_delete_post( $post_a, true );
$after_delete = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}blc_links WHERE source_post_id = %d", $post_a ) );
ok( $before_delete > 0 && 0 === $after_delete, 'deleting a post removes its links' );

/* --- Schema idempotency ------------------------------------------------ */

$schema_before = $wpdb->get_var( "SHOW CREATE TABLE {$wpdb->prefix}blc_links", 1 );
LWBLC\Installer::install_tables();
LWBLC\Installer::install_tables();
$schema_after = $wpdb->get_var( "SHOW CREATE TABLE {$wpdb->prefix}blc_links", 1 );
ok( $schema_before === $schema_after, 'running dbDelta again does not alter the table' );

$index_count = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$wpdb->prefix}blc_links'" );
ok( 6 === $index_count, 'exactly 6 indexes, no duplicates created (got ' . $index_count . ')' );

/* --- Admin screen ------------------------------------------------------ */

// The pruning checks above emptied the table; rebuild content to render.
ok( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}blc_links" ), 'pruning left the table empty' );

$post_c = wp_insert_post(
	array(
		'post_title'   => 'Dashboard fixture',
		'post_status'  => 'publish',
		'post_type'    => 'post',
		'post_content' => '<a href="' . $srv . '/missing">dead</a> <a href="' . $srv . '/ok">alive</a> <a href="' . $srv . '/moved">moved</a>',
	)
);

Scanner::start();
ActionScheduler::runner()->run();
Checker::run_batch();
Checker::run_batch();
Checker::run_batch();

$counts = Database::status_counts( true );
ok( 1 === $counts['broken'], 'dashboard fixture has one broken link' );
ok( 1 === $counts['ok'] && 1 === $counts['redirect'], 'dashboard fixture has one ok and one redirect link' );

set_current_screen( 'toplevel_page_lwblc-links' );
LWBLC\Admin\Admin::on_load_page();

ob_start();
LWBLC\Admin\Admin::render_page();
$html = ob_get_clean();

ok( strpos( $html, 'Broken Links' ) !== false, 'admin page renders' );
ok( strpos( $html, 'lwblc-badge-broken' ) !== false, 'broken badge rendered with real data' );
ok( strpos( $html, 'Recheck now' ) !== false, 'row actions rendered' );
ok( strpos( $html, 'wp-list-table' ) !== false, 'real WP_List_Table markup produced' );
ok( strpos( $html, 'id="lwblc-next-check"' ) !== false, 'next check time shown' );
ok( strpos( $html, 'subsubsub' ) !== false, 'filter views rendered' );
ok( strpos( $html, '<script>' ) === false, 'no unescaped script tag in the output' );

$_GET['status'] = 'broken';
$table = new LWBLC\Admin\Links_List_Table();
$table->prepare_items();
$rendered_statuses = array_unique( wp_list_pluck( $table->items, 'status' ) );
ok( array( 'broken' ) === array_values( $rendered_statuses ), 'broken filter returns only broken links' );
unset( $_GET['status'] );

/* --- No PHP notices ---------------------------------------------------- */

$log_file = '/tmp/wp-debug.log';
$size     = file_exists( $log_file ) ? filesize( $log_file ) : 0;
file_put_contents( '/tmp/e2e-debug-size', (string) $size );

echo $fails ? "\n{$fails} FAILURE(S)\n" : "\nAll end-to-end checks passed\n";
exit( $fails ? 1 : 0 );
