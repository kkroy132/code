<?php
/**
 * End to end test for the 1.1.0 features on a real WordPress install.
 */

require_once dirname( __DIR__ ) . '/bootstrap-integration.php';

$_SERVER['HTTP_HOST']      = 'localhost:8765';
$_SERVER['REQUEST_URI']    = '/wp-admin/';
$_SERVER['REQUEST_METHOD'] = 'GET';

require LWBLC_TEST_WP_ROOT . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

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
use LWBLC\Installer;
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

$srv   = LWBLC_TEST_SERVER;
$table = Database::table();

/* --- Upgrade path from 1.0.0 ------------------------------------------- */

// Simulate a 1.0.0 install: drop the new index and roll the version back.
$wpdb->query( "ALTER TABLE {$table} DROP INDEX status_modified" );
update_option( 'lwblc_db_version', '1.0.0' );
Database::flush_cache();

$has_index = (int) $wpdb->get_var( "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$table}' AND INDEX_NAME = 'status_modified'" );
ok( 0 === $has_index, 'starting from a 1.0.0 schema' );

Installer::maybe_upgrade();

$has_index = (int) $wpdb->get_var( "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$table}' AND INDEX_NAME = 'status_modified'" );
ok( $has_index >= 1, 'upgrade adds the status_modified index automatically' );
ok( '1.2.0' === get_option( 'lwblc_db_version' ), 'db version recorded after upgrade' );

$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
Installer::maybe_upgrade();
ok( $rows === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), 'upgrade keeps existing data' );

$index_count = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$table}'" );
ok( 6 === $index_count, 'six indexes after the upgrade, no duplicates (got ' . $index_count . ')' );

/* --- The tiered query really uses the indexes -------------------------- */

$plans = array();
foreach ( array( 'pending', 'ok' ) as $status ) {
	$plan = $wpdb->get_row( $wpdb->prepare( "EXPLAIN SELECT id FROM {$table} WHERE status IN (%s) ORDER BY post_modified_date ASC, id ASC LIMIT 15", $status ), ARRAY_A );
	$plans[ $status ] = $plan;
}
$plan_broken = $wpdb->get_row( "EXPLAIN SELECT id FROM {$table} WHERE status IN ('broken','redirect') AND ( last_checked_at IS NULL OR last_checked_at < '2020-01-01 00:00:00' ) ORDER BY last_checked_at ASC, id ASC LIMIT 15", ARRAY_A );

ok( ! empty( $plans['pending']['key'] ), 'tier 1 query uses an index (' . ( $plans['pending']['key'] ?? 'none' ) . ')' );
ok( ! empty( $plan_broken['key'] ), 'tier 3 query uses an index (' . ( $plan_broken['key'] ?? 'none' ) . ')' );

/* --- Auto rescan on save ----------------------------------------------- */

$wpdb->query( "DELETE FROM {$table}" );
$wpdb->query( "DELETE FROM {$wpdb->prefix}actionscheduler_actions" );

$post_id = wp_insert_post(
	array(
		'post_title'   => 'Auto scanned post',
		'post_status'  => 'publish',
		'post_type'    => 'post',
		'post_content' => '<a href="' . $srv . '/ok">alive</a> <a href="' . $srv . '/missing">dead</a>',
	)
);

$queued = (int) $wpdb->get_var(
	$wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE hook = %s AND status = %s",
		Scheduler::HOOK_SCAN_POST,
		'pending'
	)
);
ok( 1 === $queued, 'publishing a post queues a single post scan' );
ok( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), 'nothing is written during the save request itself' );

// Saving again must not pile up jobs.
wp_update_post( array( 'ID' => $post_id, 'post_title' => 'Auto scanned post, edited' ) );
wp_update_post( array( 'ID' => $post_id, 'post_title' => 'Auto scanned post, edited twice' ) );
$queued = (int) $wpdb->get_var(
	$wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE hook = %s AND status = %s",
		Scheduler::HOOK_SCAN_POST,
		'pending'
	)
);
ok( 1 === $queued, 'repeated saves collapse into one queued job (got ' . $queued . ')' );

ActionScheduler::runner()->run();

$stored = $wpdb->get_col( $wpdb->prepare( "SELECT link_url FROM {$table} WHERE source_post_id = %d", $post_id ) );
ok( 2 === count( $stored ), 'the queued job stored both links (got ' . count( $stored ) . ')' );
ok( in_array( $srv . '/ok', $stored, true ), 'first link stored' );

// Editing a link out of the content removes it on the next save.
wp_update_post(
	array(
		'ID'           => $post_id,
		'post_content' => '<a href="' . $srv . '/ok">alive</a>',
	)
);
ActionScheduler::runner()->run();

$stored = $wpdb->get_col( $wpdb->prepare( "SELECT link_url FROM {$table} WHERE source_post_id = %d", $post_id ) );
ok( array( $srv . '/ok' ) === $stored, 'a link edited out of the post disappears on save' );

// Adding one back picks it up again.
wp_update_post(
	array(
		'ID'           => $post_id,
		'post_content' => '<a href="' . $srv . '/ok">alive</a> <a href="' . $srv . '/moved">moved</a>',
	)
);
ActionScheduler::runner()->run();
ok( 2 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE source_post_id = %d", $post_id ) ), 'a newly added link is picked up on save' );

// Trashing clears the links without a scan.
wp_trash_post( $post_id );
ok( 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE source_post_id = %d", $post_id ) ), 'trashing a post clears its links' );

// Restoring brings them back.
wp_untrash_post( $post_id );
wp_update_post( array( 'ID' => $post_id, 'post_status' => 'publish' ) );
ActionScheduler::runner()->run();
ok( 2 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE source_post_id = %d", $post_id ) ), 'restoring a post brings its links back' );

// Drafts never enter the table.
$draft_id = wp_insert_post(
	array(
		'post_title'   => 'A draft',
		'post_status'  => 'draft',
		'post_type'    => 'post',
		'post_content' => '<a href="' . $srv . '/missing">draft link</a>',
	)
);
ActionScheduler::runner()->run();
ok( 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE source_post_id = %d", $draft_id ) ), 'a draft is never scanned' );

/* --- Settled links are revisited --------------------------------------- */

Checker::run_batch();
Checker::run_batch();
Checker::run_batch();

$statuses = $wpdb->get_results( "SELECT link_url, status, last_checked_at FROM {$table}", ARRAY_A );
ok( ! empty( $statuses ), 'links were checked' );

// Force one link into a settled broken state, checked long ago.
$wpdb->query(
	$wpdb->prepare(
		"UPDATE {$table} SET status = %s, fail_count = %d, http_code = %d, last_checked_at = %s WHERE link_url = %s",
		'broken',
		3,
		404,
		gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ),
		$srv . '/ok'
	)
);
// And a second one settled only yesterday.
$wpdb->query(
	$wpdb->prepare(
		"UPDATE {$table} SET status = %s, fail_count = %d, last_checked_at = %s WHERE link_url = %s",
		'broken',
		3,
		gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
		$srv . '/moved'
	)
);

$due  = Checker::get_due_links( 15 );
$urls = wp_list_pluck( $due, 'link_url' );

ok( in_array( $srv . '/ok', $urls, true ), 'a broken link settled 40 days ago is due again' );
ok( ! in_array( $srv . '/moved', $urls, true ), 'a broken link settled yesterday is not due yet' );

// Running the batch heals the link that works again.
Checker::run_batch();
$healed = $wpdb->get_row( $wpdb->prepare( "SELECT status, fail_count, http_code FROM {$table} WHERE link_url = %s", $srv . '/ok' ), ARRAY_A );

ok( 'ok' === $healed['status'], 'a fixed link returns to ok without any manual action' );
ok( 0 === (int) $healed['fail_count'], 'its failure counter is cleared' );
ok( 200 === (int) $healed['http_code'], 'its http code is refreshed' );

// Pending links still outrank settled ones.
$wpdb->query(
	$wpdb->prepare(
		"UPDATE {$table} SET status = %s, last_checked_at = NULL WHERE link_url = %s",
		'pending',
		$srv . '/ok'
	)
);
$wpdb->query(
	$wpdb->prepare(
		"UPDATE {$table} SET status = %s, fail_count = %d, last_checked_at = %s WHERE link_url = %s",
		'broken',
		3,
		gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS ),
		$srv . '/moved'
	)
);

$due = Checker::get_due_links( 15 );
ok( $srv . '/ok' === $due[0]['link_url'], 'never checked links still come first' );
ok( count( $due ) >= 2, 'settled links follow in the same batch' );

echo $fails ? "\n{$fails} FAILURE(S)\n" : "\nAll 1.1.0 end-to-end checks passed\n";
exit( $fails ? 1 : 0 );
