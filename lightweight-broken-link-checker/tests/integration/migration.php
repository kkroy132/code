<?php
/**
 * Migration from a genuine 1.1.1 schema, on real MySQL.
 */

require_once dirname( __DIR__ ) . '/bootstrap-integration.php';

$_SERVER['HTTP_HOST']      = 'localhost:8765';
$_SERVER['REQUEST_URI']    = '/wp-admin/';
$_SERVER['REQUEST_METHOD'] = 'GET';

require LWBLC_TEST_WP_ROOT . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user( 1 );

use LWBLC\Database;
use LWBLC\Installer;
use LWBLC\Migrations;
use LWBLC\Scanner;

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

/** Recreates the exact 1.1.1 table, optionally without its unique index. */
function build_111_table( $table, $with_unique = true ) {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
	$unique = $with_unique ? 'UNIQUE KEY link_source (link_url(180),source_post_id),' : '';
	$wpdb->query(
		"CREATE TABLE `{$table}` (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			link_url varchar(2048) NOT NULL,
			link_text varchar(255) NOT NULL DEFAULT '',
			source_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source_post_title varchar(255) NOT NULL DEFAULT '',
			post_modified_date datetime DEFAULT NULL,
			last_checked_at datetime DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			http_code smallint(5) unsigned NOT NULL DEFAULT 0,
			fail_count tinyint(3) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			{$unique}
			KEY status_checked (status,last_checked_at),
			KEY status_modified (status,post_modified_date),
			KEY source_post_id (source_post_id),
			KEY post_modified_date (post_modified_date)
		) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci"
	);
	update_option( 'lwblc_db_version', '1.1.0' );
	delete_option( 'lwblc_upgrade_lock' );
	Database::flush_cache();
}

/** Inserts a 1.1.1 style row (no hash column yet). */
function insert_legacy( $table, $url, $post_id, $status = 'ok', $code = 200 ) {
	global $wpdb;
	$now = gmdate( 'Y-m-d H:i:s' );
	return $wpdb->query(
		$wpdb->prepare(
			"INSERT INTO `{$table}` (link_url, link_text, source_post_id, source_post_title, post_modified_date, last_checked_at, status, http_code, fail_count, created_at, updated_at)
			VALUES (%s, %s, %d, %s, %s, %s, %s, %d, %d, %s, %s)",
			$url, 'text', $post_id, 'Title', $now, $now, $status, $code, 0, $now, $now
		)
	);
}

/* --- The 1.1.1 bug is real --------------------------------------------- */

build_111_table( $table );

$prefix = 'https://example.com/' . str_repeat( 'a', 170 ) . '/';
$url_a  = $prefix . 'one';
$url_b  = $prefix . 'two';

ok( strlen( $url_a ) > 180, 'test URLs are longer than the old index prefix' );
ok( substr( $url_a, 0, 180 ) === substr( $url_b, 0, 180 ), 'the two URLs share their first 180 characters' );

insert_legacy( $table, $url_a, 100 );
$second = insert_legacy( $table, $url_b, 100 );

ok( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE source_post_id = 100" ), 'the 1.1.1 index really did drop the second URL' );

/* --- Migration keeps data and swaps the index --------------------------- */

insert_legacy( $table, 'https://example.com/short-a', 101, 'broken', 404 );
insert_legacy( $table, 'https://example.com/short-b', 101, 'pending', 0 );
insert_legacy( $table, 'https://example.com/unicode/' . rawurlencode( 'বাংলা' ), 102 );

$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
ok( 4 === $before, 'four legacy rows in place' );

$statuses_before = $wpdb->get_results( "SELECT link_url, status, http_code FROM `{$table}` ORDER BY id", ARRAY_A );

Installer::maybe_upgrade();

ok( '1.2.0' === get_option( 'lwblc_db_version' ), 'schema version advanced to 1.2.0' );
ok( $before === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ), 'no rows lost during migration' );

$statuses_after = $wpdb->get_results( "SELECT link_url, status, http_code FROM `{$table}` ORDER BY id", ARRAY_A );
ok( $statuses_before === $statuses_after, 'statuses and codes preserved exactly' );

$indexes = Migrations::index_columns( $table );
ok( isset( $indexes['link_source'] ), 'the unique index still exists' );
ok( array( 'source_post_id', 'link_hash' ) === $indexes['link_source'], 'it is now on source_post_id + link_hash' );
ok( ! Migrations::column_is_nullable( $table, 'link_hash' ), 'link_hash is NOT NULL once populated' );
ok( Migrations::column_exists( $table, 'status_reason' ), 'status_reason column added' );

/* --- Hashes are correct -------------------------------------------------- */

$rows = $wpdb->get_results( "SELECT link_url, link_hash FROM `{$table}`", ARRAY_A );
$hash_mismatch = 0;
foreach ( $rows as $row ) {
	if ( $row['link_hash'] !== Database::hash_url( $row['link_url'] ) ) {
		++$hash_mismatch;
	}
}
ok( 0 === $hash_mismatch, 'every backfilled hash matches the PHP hash' );
ok( 32 === strlen( $rows[0]['link_hash'] ), 'hash is stored as 32 raw bytes' );

/* --- Repeat runs are safe ------------------------------------------------ */

$snapshot = $wpdb->get_results( "SELECT id, link_url, link_hash, status FROM `{$table}` ORDER BY id", ARRAY_A );
Installer::maybe_upgrade();
Installer::maybe_upgrade();
Migrations::run( '1.1.0' );
ok( $snapshot === $wpdb->get_results( "SELECT id, link_url, link_hash, status FROM `{$table}` ORDER BY id", ARRAY_A ), 'running the migration again changes nothing' );
ok( array( 'source_post_id', 'link_hash' ) === Migrations::index_columns( $table )['link_source'], 'the index is not duplicated by a repeat run' );

/* --- The original bug is fixed ------------------------------------------ */

ok( Scanner::store_link( $url_a, 'a', 200, 'Post', '2026-01-01 00:00:00' ), 'first long URL stored' );
ok( Scanner::store_link( $url_b, 'b', 200, 'Post', '2026-01-01 00:00:00' ), 'second long URL stored too' );
ok( 2 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE source_post_id = 200" ), 'both 180-character-prefix twins are now tracked' );

// The same URL twice is still a single row.
ok( ! Scanner::store_link( $url_a, 'a again', 200, 'Post', '2026-02-02 00:00:00' ), 'storing the same URL again updates instead of inserting' );
ok( 2 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE source_post_id = 200" ), 'no duplicate row created' );

// And the database itself refuses a duplicate, not just the PHP check.
$duplicate = $wpdb->query(
	$wpdb->prepare(
		"INSERT INTO `{$table}` (link_url, link_hash, source_post_id, created_at, updated_at) VALUES (%s, %s, %d, %s, %s)",
		$url_a,
		Database::hash_url( $url_a ),
		200,
		gmdate( 'Y-m-d H:i:s' ),
		gmdate( 'Y-m-d H:i:s' )
	)
);
ok( false === $duplicate, 'the unique index rejects a duplicate insert at the database level' );

/* --- Duplicates present before the index ------------------------------- */

build_111_table( $table, false );
insert_legacy( $table, 'https://example.com/dup', 300, 'broken', 404 );
insert_legacy( $table, 'https://example.com/dup', 300, 'ok', 200 );
insert_legacy( $table, 'https://example.com/dup', 300, 'pending', 0 );
insert_legacy( $table, 'https://example.com/kept', 300 );
ok( 4 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ), 'a table with duplicates was built' );

Installer::maybe_upgrade();

ok( '1.2.0' === get_option( 'lwblc_db_version' ), 'migration completed despite duplicates' );
ok( 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE link_url = %s", 'https://example.com/dup' ) ), 'duplicates collapsed to one row' );
ok( 'broken' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM `{$table}` WHERE link_url = %s", 'https://example.com/dup' ) ), 'the oldest row is the one kept' );
ok( 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE link_url = %s", 'https://example.com/kept' ) ), 'unrelated rows untouched' );
ok( array( 'source_post_id', 'link_hash' ) === Migrations::index_columns( $table )['link_source'], 'the unique index was created after deduplication' );

/* --- An interrupted migration resumes ----------------------------------- */

build_111_table( $table );
for ( $i = 1; $i <= 25; $i++ ) {
	insert_legacy( $table, 'https://example.com/resume/' . $i, 400 + $i );
}

// Simulate a crash after the column was added but before the backfill finished.
$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN link_hash binary(32) NULL AFTER link_url" );
$wpdb->query( "UPDATE `{$table}` SET link_hash = UNHEX(SHA2(link_url, 256)) WHERE id <= 10" );
ok( 15 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE link_hash IS NULL" ), 'a half finished backfill was staged' );

delete_option( 'lwblc_upgrade_lock' );
Installer::maybe_upgrade();

ok( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE link_hash IS NULL" ), 'the interrupted backfill completed' );
ok( 25 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ), 'no rows lost by the resumed migration' );
ok( '1.2.0' === get_option( 'lwblc_db_version' ), 'version advanced after resuming' );

/* --- A concurrent request does not migrate at the same time ------------- */

update_option( 'lwblc_db_version', '1.1.0' );
add_option( 'lwblc_upgrade_lock', time(), '', 'no' );
Installer::maybe_upgrade();
ok( '1.1.0' === get_option( 'lwblc_db_version' ), 'a held lock stops a second migration' );

delete_option( 'lwblc_upgrade_lock' );
update_option( 'lwblc_db_version', '1.1.0' );
add_option( 'lwblc_upgrade_lock', time() - 3600, '', 'no' );
Installer::maybe_upgrade();
ok( '1.2.0' === get_option( 'lwblc_db_version' ), 'an abandoned lock is taken over' );

/* --- Fresh install ------------------------------------------------------ */

$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
delete_option( 'lwblc_db_version' );
delete_option( 'lwblc_upgrade_lock' );
Database::flush_cache();

Installer::maybe_upgrade();

ok( Database::table_exists(), 'a fresh install creates the table' );
ok( '1.2.0' === get_option( 'lwblc_db_version' ), 'fresh install records the current version' );
$indexes = Migrations::index_columns( $table );
ok( array( 'source_post_id', 'link_hash' ) === $indexes['link_source'], 'fresh install gets the hash index directly' );
ok( 6 === count( $indexes ), 'fresh install has six indexes (got ' . count( $indexes ) . ')' );
ok( ! Migrations::column_is_nullable( $table, 'link_hash' ), 'fresh install has a NOT NULL hash column' );

$create = $wpdb->get_var( "SHOW CREATE TABLE `{$table}`", 1 );
ok( false !== strpos( $create, 'binary(32)' ), 'hash column is binary(32)' );
ok( false === strpos( $create, 'link_url(180)' ), 'no prefix index remains anywhere' );

echo $fails ? "\n{$fails} FAILURE(S)\n" : "\nAll migration checks passed\n";
exit( $fails ? 1 : 0 );
