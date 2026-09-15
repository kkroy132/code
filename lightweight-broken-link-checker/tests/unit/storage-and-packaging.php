<?php
/**
 * Phase 5 smoke test: review-pass fixes, packaging, readme.
 */

require dirname( __DIR__ ) . '/bootstrap.php';

$plugin_dir = dirname( __DIR__, 2 ) . '/';
require_once $plugin_dir . 'lightweight-broken-link-checker.php';

use LWBLC\Database;
use LWBLC\Installer;
use LWBLC\Scanner;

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

/* --- Stale link pruning ------------------------------------------------ */

$wpdb->queries = array();
Scanner::prune_post_links( 12, array( 'https://a.example.com/x', 'https://b.example.com/y' ) );
$sql = end( $wpdb->queries );

ok( strpos( $sql, 'DELETE wp_blc_links' ) === 0 || strpos( $sql, 'DELETE FROM wp_blc_links' ) === 0, 'prune deletes from the links table' );
ok( strpos( $sql, 'source_post_id = 12' ) !== false, 'prune is scoped to one post' );
$kept = "link_hash NOT IN (X'" . bin2hex( Database::hash_url( 'https://a.example.com/x' ) ) . "', X'" . bin2hex( Database::hash_url( 'https://b.example.com/y' ) ) . "')";
ok( strpos( $sql, $kept ) !== false, 'prune keeps the URLs still present, matched by hash' );

$wpdb->queries = array();
Scanner::prune_post_links( 12, array() );
$sql = end( $wpdb->queries );
ok( strpos( $sql, 'NOT IN' ) === false, 'a post without links drops all of its rows' );
ok( strpos( $sql, 'source_post_id = 12' ) !== false, 'full prune still scoped to the post' );

$wpdb->queries = array();
ok( 0 === Scanner::prune_post_links( 0, array() ), 'prune ignores an invalid post id' );
ok( empty( $wpdb->queries ), 'no query is run for an invalid post id' );

// Injection attempt through a URL must be quoted, not interpolated.
$wpdb->queries = array();
Scanner::prune_post_links( 5, array( "https://x.example.com/'); DROP TABLE wp_posts; --" ) );
$sql = end( $wpdb->queries );
ok( strpos( $sql, 'DROP TABLE' ) === false || strpos( $sql, "\\'); DROP TABLE" ) !== false, 'URL values are escaped in the prune query' );

ok( isset( $GLOBALS['wp_hooks']['deleted_post'] ), 'deleted posts are cleaned up' );

// A scan batch prunes each post it walks.
$wpdb->queries     = array();
$wpdb->results     = array(
	array(
		array(
			'ID'                => 7,
			'post_title'        => 'Post',
			'post_content'      => '<a href="https://kept.example.com/a">a</a>',
			'post_modified_gmt' => '2026-03-01 00:00:00',
		),
	),
);
$wpdb->var_results = array( null );
$GLOBALS['wp_options'][ Scanner::STATE_OPTION ] = array(
	'running' => true,
	'total'   => 1,
);

Scanner::run_batch( 0 );
$prunes = array_filter(
	$wpdb->queries,
	function ( $query ) {
		return strpos( $query, 'DELETE' ) === 0;
	}
);
ok( 1 === count( $prunes ), 'each scanned post is pruned once' );
ok( strpos( implode( '', $prunes ), bin2hex( Database::hash_url( 'https://kept.example.com/a' ) ) ) !== false, 'the link still in the content is kept, matched by hash' );

/* --- Request level caching --------------------------------------------- */

Database::flush_cache();
$wpdb->queries     = array();
$wpdb->var_results = array( 'wp_blc_links' );
$wpdb->results     = array( array( array( 'status' => 'ok', 'total' => 5 ) ) );

$first  = Database::status_counts();
$second = Database::status_counts();
$third  = Database::status_counts();

ok( 5 === $first['ok'], 'status counts read' );
ok( $first === $second && $second === $third, 'repeat calls return the same data' );
ok( 2 === count( $wpdb->queries ), 'counts and table check query the database once (got ' . count( $wpdb->queries ) . ')' );

$wpdb->queries = array();
Database::table_exists();
Database::table_exists();
ok( empty( $wpdb->queries ), 'table_exists is cached for the request' );

Database::flush_cache();
$wpdb->var_results = array( 'wp_blc_links' );
$wpdb->results     = array( array() );
$wpdb->queries     = array();
Database::status_counts();
ok( ! empty( $wpdb->queries ), 'flush_cache forces a fresh read' );

/* --- Cheap upgrade check ----------------------------------------------- */

update_option( 'lwblc_db_version', LWBLC_DB_VERSION );
$wpdb->queries = array();
Installer::maybe_upgrade();
ok( empty( $wpdb->queries ), 'maybe_upgrade runs no query when the version matches' );

update_option( 'lwblc_db_version', '0.9.0' );
$GLOBALS['wp_dbdelta'] = array();
Installer::maybe_upgrade();
ok( ! empty( $GLOBALS['wp_dbdelta'] ), 'maybe_upgrade runs dbDelta on a version bump' );
ok( get_option( 'lwblc_db_version' ) === LWBLC_DB_VERSION, 'version option updated after upgrade' );

/* --- Table name collision guard ---------------------------------------- */

delete_option( Database::TABLE_OPTION );
Database::flush_cache();
$wpdb->var_results = array( '', '' ); // No existing wp_blc_links table.
ok( 'blc_links' === Database::resolve_table_name(), 'clean install uses {prefix}blc_links' );
ok( 'wp_blc_links' === Database::table(), 'resolved table name applied' );

// A foreign blc_links table (the legacy Broken Link Checker) must not be touched.
delete_option( Database::TABLE_OPTION );
Database::flush_cache();
$wpdb->var_results = array( 'wp_blc_links', 'link_id' ); // Table exists, foreign schema.
ok( 'lwblc_links' === Database::resolve_table_name(), 'foreign blc_links table forces the fallback name' );
ok( 'wp_lwblc_links' === Database::table(), 'fallback table name used everywhere' );

// Our own table is recognised and reused.
delete_option( Database::TABLE_OPTION );
Database::flush_cache();
$wpdb->var_results = array( 'wp_blc_links', 'source_post_id' );
ok( 'blc_links' === Database::resolve_table_name(), 'an existing LWBLC table is reused' );

// The decision is sticky, with no further schema queries.
Database::flush_cache();
$wpdb->queries = array();
ok( 'blc_links' === Database::resolve_table_name(), 'stored choice is kept' );
ok( empty( $wpdb->queries ), 'no schema queries once the name is stored' );

$schema = Database::schema();
ok( strpos( $schema, 'CREATE TABLE wp_blc_links' ) === 0, 'schema targets the resolved table' );

/* --- Packaging --------------------------------------------------------- */

$dir = dirname( __DIR__, 2 ) . '/';

ok( is_readable( $dir . 'readme.txt' ), 'readme.txt exists' );
$readme = file_get_contents( $dir . 'readme.txt' );

foreach ( array( 'Contributors:', 'Tags:', 'Requires at least:', 'Tested up to:', 'Requires PHP:', 'Stable tag:', 'License:', 'License URI:' ) as $header ) {
	ok( strpos( $readme, $header ) !== false, "readme header {$header} present" );
}
foreach ( array( '== Description ==', '== Installation ==', '== Frequently Asked Questions ==', '== Changelog ==', '== Upgrade Notice ==' ) as $section ) {
	ok( strpos( $readme, $section ) !== false, "readme section {$section} present" );
}

$short_description = trim( explode( "\n", trim( substr( $readme, strpos( $readme, "\n\n" ) ) ) )[0] );
ok( strlen( $short_description ) <= 150, 'short description within 150 characters (' . strlen( $short_description ) . ')' );

$main   = file_get_contents( $dir . 'lightweight-broken-link-checker.php' );
$stable = preg_match( '/Stable tag: ([0-9.]+)/', $readme, $m ) ? $m[1] : '';
$header = preg_match( '/Version:\s+([0-9.]+)/', $main, $m2 ) ? $m2[1] : '';
ok( '' !== $stable && $stable === $header, "readme stable tag matches the plugin version ({$stable} / {$header})" );

foreach ( array( 'Plugin Name:', 'Description:', 'Version:', 'License:', 'License URI:', 'Text Domain:', 'Requires at least:', 'Requires PHP:' ) as $header_line ) {
	ok( strpos( $main, $header_line ) !== false, "plugin header {$header_line} present" );
}

ok( is_readable( $dir . 'vendor/action-scheduler/action-scheduler.php' ), 'Action Scheduler is bundled' );
ok( is_readable( $dir . 'vendor/action-scheduler/functions.php' ), 'Action Scheduler API file bundled' );
ok( is_readable( $dir . 'vendor/action-scheduler/license.txt' ), 'Action Scheduler licence kept' );
ok( ! is_dir( $dir . 'vendor/action-scheduler/tests' ), 'Action Scheduler tests excluded from the package' );
ok( function_exists( 'action_scheduler_register_3_dot_9_dot_3' ), 'bundled Action Scheduler loads from the bootstrap' );
ok( is_readable( $dir . 'uninstall.php' ), 'uninstall.php present' );
ok( is_readable( $dir . 'phpcs.xml' ), 'coding standard ruleset present' );
ok( is_readable( $dir . 'languages/lightweight-broken-link-checker.pot' ), 'translation template shipped' );
ok( strpos( file_get_contents( $dir . 'lightweight-broken-link-checker.php' ), 'example.com' ) === false, 'no placeholder domains in the plugin header' );

// Text domain used consistently.
$php_files = array();
$iterator  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir . 'src' ) );
foreach ( $iterator as $file ) {
	if ( 'php' === $file->getExtension() ) {
		$php_files[] = $file->getPathname();
	}
}
$bad_domain = 0;
foreach ( $php_files as $file ) {
	$code = file_get_contents( $file );
	if ( preg_match_all( "/__\(\s*'[^']*'\s*,\s*'([a-z0-9-]+)'\s*\)/", $code, $matches ) ) {
		foreach ( $matches[1] as $domain ) {
			if ( 'lightweight-broken-link-checker' !== $domain ) {
				$bad_domain++;
			}
		}
	}
}
ok( 0 === $bad_domain, 'every translation call uses the plugin slug as text domain' );

echo $fails ? "\n{$fails} FAILURE(S)\n" : "\nAll Phase 5 checks passed\n";
exit( $fails ? 1 : 0 );
