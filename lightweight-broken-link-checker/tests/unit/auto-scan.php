<?php
/**
 * Phase 6 smoke test: auto rescan on save, monthly recheck of settled links.
 */

require dirname( __DIR__ ) . '/bootstrap.php';
require_once dirname( __DIR__, 2 ) . '/lightweight-broken-link-checker.php';

use LWBLC\Checker;
use LWBLC\Database;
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

global $wpdb;

/** Registers a post in the stub store and returns it. */
function make_post( $id, $args = array() ) {
	$post = new WP_Post(
		array_merge(
			array(
				'ID'                => $id,
				'post_title'        => 'Post ' . $id,
				'post_content'      => '<a href="https://a.example.com/x">x</a>',
				'post_status'       => 'publish',
				'post_type'         => 'post',
				'post_modified_gmt' => '2026-04-01 10:00:00',
			),
			$args
		)
	);

	$GLOBALS['wp_posts_store'][ $id ] = $post;

	return $post;
}

/* --- Hooks ------------------------------------------------------------- */

ok( isset( $GLOBALS['wp_hooks']['wp_after_insert_post'] ), 'saving a post is hooked' );
ok( isset( $GLOBALS['wp_hooks'][ Scheduler::HOOK_SCAN_POST ] ), 'single post scan hook has a listener' );
ok( 'lwblc_scan_post' === Scheduler::HOOK_SCAN_POST, 'single post hook is namespaced' );

/* --- Queueing ---------------------------------------------------------- */

$GLOBALS['as_actions'] = array();
$post                  = make_post( 21 );
Scanner::queue_post_scan( 21, $post, true, null );

ok( 1 === count( $GLOBALS['as_actions'] ), 'saving a published post queues one job' );
ok( Scheduler::HOOK_SCAN_POST === $GLOBALS['as_actions'][0]['hook'], 'the job is a single post scan' );
ok( array( 21 ) === $GLOBALS['as_actions'][0]['args'], 'the job carries the post id' );
ok( 'single' === $GLOBALS['as_actions'][0]['type'], 'queued through Action Scheduler, not run inline' );
ok( 'lwblc' === $GLOBALS['as_actions'][0]['group'], 'job runs in the plugin group' );

// Nothing is scanned during the save request itself.
$wpdb->queries = array();
Scanner::queue_post_scan( 21, $post, true, null );
ok( empty( $wpdb->queries ), 'queueing does no database work in the save request' );

// Revisions and autosaves are ignored.
$GLOBALS['as_actions']    = array();
$GLOBALS['wp_revisions']  = array( 22 => true );
$GLOBALS['wp_autosaves']  = array( 23 => true );
Scanner::queue_post_scan( 22, make_post( 22 ), true, null );
Scanner::queue_post_scan( 23, make_post( 23 ), true, null );
ok( empty( $GLOBALS['as_actions'] ), 'revisions and autosaves are skipped' );

// Post types outside the scan list are ignored.
$GLOBALS['as_actions'] = array();
Scanner::queue_post_scan( 24, make_post( 24, array( 'post_type' => 'nav_menu_item' ) ), true, null );
ok( empty( $GLOBALS['as_actions'] ), 'unscanned post types are skipped' );

// Drafts are not queued, and a previously published post has its links dropped.
$GLOBALS['as_actions'] = array();
$wpdb->queries         = array();
Scanner::queue_post_scan( 25, make_post( 25, array( 'post_status' => 'draft' ) ), true, null );
ok( empty( $GLOBALS['as_actions'] ), 'a draft is not queued for scanning' );
ok( empty( $wpdb->queries ), 'a post that was never published costs no query' );

$was_published = new WP_Post( array( 'ID' => 26, 'post_status' => 'publish', 'post_type' => 'post' ) );
$wpdb->queries = array();
Scanner::queue_post_scan( 26, make_post( 26, array( 'post_status' => 'draft' ) ), true, $was_published );
$sql = end( $wpdb->queries );
ok( strpos( $sql, 'DELETE' ) === 0 && strpos( $sql, 'source_post_id = 26' ) !== false, 'unpublishing removes the post links' );

$trashed       = make_post( 27, array( 'post_status' => 'trash' ) );
$wpdb->queries = array();
Scanner::queue_post_scan( 27, $trashed, true, $was_published );
ok( strpos( end( $wpdb->queries ), 'source_post_id = 27' ) !== false, 'trashing removes the post links' );

// The filter can switch the whole behaviour off.
$GLOBALS['as_actions'] = array();
add_filter( 'lwblc_auto_scan_on_save', '__return_false' );
Scanner::queue_post_scan( 21, $post, true, null );
ok( empty( $GLOBALS['as_actions'] ), 'lwblc_auto_scan_on_save can disable auto scanning' );
$GLOBALS['wp_hooks']['lwblc_auto_scan_on_save'] = array();

/* --- Running the single post scan -------------------------------------- */

$post = make_post(
	30,
	array(
		'post_content' => '<a href="https://one.example.com/a">a</a> <a href="https://two.example.com/b">b</a> <a href="mailto:x@y.z">mail</a>',
	)
);

$wpdb->queries     = array();
$wpdb->var_results = array( null, null ); // Neither link exists yet.
$found             = Scanner::scan_post( 30 );

ok( 2 === $found, 'both checkable links stored, mailto skipped' );

$inserts = array_filter(
	$wpdb->queries,
	function ( $query ) {
		return strpos( $query, 'INSERT' ) === 0;
	}
);
ok( 2 === count( $inserts ), 'two rows inserted' );
ok( strpos( implode( '', $inserts ), '"status":"pending"' ) !== false, 'new links start as pending' );

$deletes = array_filter(
	$wpdb->queries,
	function ( $query ) {
		return strpos( $query, 'DELETE' ) === 0;
	}
);
ok( 1 === count( $deletes ), 'the post is pruned once' );
ok( strpos( implode( '', $deletes ), bin2hex( Database::hash_url( 'https://one.example.com/a' ) ) ) !== false, 'links still in the content are kept, matched by hash' );

// Removing the links from the content clears the rows.
make_post( 30, array( 'post_content' => '<p>No links.</p>' ) );
$wpdb->queries = array();
Scanner::scan_post( 30 );
$sql = end( $wpdb->queries );
ok( strpos( $sql, 'DELETE' ) === 0 && strpos( $sql, 'NOT IN' ) === false, 'emptying the content drops every row for the post' );

// A post that vanished or got unpublished between queue and run.
$wpdb->queries = array();
ok( 0 === Scanner::scan_post( 999 ), 'scanning a missing post is a no-op' );
ok( empty( $wpdb->queries ), 'a missing post costs no query' );

make_post( 31, array( 'post_status' => 'draft' ) );
$wpdb->queries = array();
Scanner::scan_post( 31 );
ok( strpos( end( $wpdb->queries ), 'source_post_id = 31' ) !== false, 'a post unpublished before the job ran has its links dropped' );

/* --- Settled links come back ------------------------------------------- */

ok( 2592000 === Checker::RECHECK_SETTLED_AFTER, 'settled links are revisited after 30 days' );

$broken = array(
	'id'         => 40,
	'link_url'   => 'https://fixed.example.com/page',
	'status'     => 'broken',
	'fail_count' => 3,
	'http_code'  => 404,
);

$GLOBALS['http_queue'] = array( 200 );
$wpdb->queries         = array();
$result                = Checker::check_link( $broken );

ok( Database::STATUS_OK === $result['status'], 'a broken link that answers again becomes ok' );
ok( 0 === $result['fail_count'], 'recovery clears the failure counter' );
ok( strpos( end( $wpdb->queries ), '"fail_count":0' ) !== false, 'the cleared counter is written' );

// The counter must not overflow the tinyint column.
$GLOBALS['http_queue'] = array( 404, 404 );
$wpdb->queries         = array();
Checker::check_link( array_merge( $broken, array( 'fail_count' => 255 ) ) );
ok( strpos( end( $wpdb->queries ), '"fail_count":255' ) !== false, 'fail_count is capped at the column maximum' );

/* --- Schema ------------------------------------------------------------ */

$schema = Database::schema();
ok( strpos( $schema, 'KEY status_modified (status,post_modified_date)' ) !== false, 'index added for the tier ordering' );
ok( strpos( $schema, 'KEY status_checked (status,last_checked_at)' ) !== false, 'existing index kept' );
ok( '1.2.0' === LWBLC_DB_VERSION, 'db version bumped so the migration runs on update' );
ok( '1.2.0' === LWBLC_VERSION, 'plugin version bumped' );

$readme = file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' );
ok( strpos( $readme, 'Stable tag: 1.2.0' ) !== false, 'readme stable tag matches' );
ok( strpos( $readme, '= 1.2.0 =' ) !== false, 'changelog entry added' );

$uninstall = file_get_contents( dirname( __DIR__, 2 ) . '/uninstall.php' );
ok( substr_count( $uninstall, "null, 'lwblc' )" ) === 4, 'uninstall cancels all four hooks with the right group' );

echo $fails ? "\n{$fails} FAILURE(S)\n" : "\nAll Phase 6 checks passed\n";
exit( $fails ? 1 : 0 );
