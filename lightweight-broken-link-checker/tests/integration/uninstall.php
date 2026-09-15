<?php
/**
 * Uninstall cleanup, on a real install.
 */
require_once dirname( __DIR__ ) . '/bootstrap-integration.php';

$_SERVER['HTTP_HOST'] = 'localhost:8765';
$_SERVER['REQUEST_URI'] = '/wp-admin/';
require LWBLC_TEST_WP_ROOT . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user( 1 );

use LWBLC\Database;
use LWBLC\Installer;
use LWBLC\Scanner;
use LWBLC\Scheduler;

global $wpdb;
$fails = 0;
function ok( $cond, $label ) {
	global $fails;
	echo ( $cond ? 'PASS  ' : 'FAIL  ' ) . $label . "\n";
	if ( ! $cond ) { ++$fails; }
}

// Put the plugin into a fully populated state first.
delete_option( 'lwblc_upgrade_lock' );
Installer::maybe_upgrade();
Database::flush_cache();
$table = Database::table();
Scanner::store_link( 'https://example.com/x', 'x', 1, 'Post', '2026-01-01 00:00:00' );
Scanner::start();
\LWBLC\Checker::maybe_schedule();
update_option( 'lwblc_scan_state', Scanner::get_state(), false );

ok( Database::table_exists(), 'table present before uninstall' );
ok( false !== get_option( 'lwblc_db_version' ), 'version option present before uninstall' );
$queued_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE status = 'pending'" );
ok( $queued_before > 0, 'actions queued before uninstall (' . $queued_before . ')' );

// WordPress runs uninstall.php in a fresh request with this constant defined.
define( 'WP_UNINSTALL_PLUGIN', 'lightweight-broken-link-checker/lightweight-broken-link-checker.php' );
require dirname( __DIR__, 2 ) . '/uninstall.php';

Database::flush_cache();
$still_there = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
ok( $still_there !== $table, 'the links table is dropped' );

foreach ( array( 'lwblc_db_version', 'lwblc_scan_state', 'lwblc_table_name', 'lwblc_upgrade_lock' ) as $option ) {
	ok( false === get_option( $option ), "option {$option} removed" );
}

$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE `group_id` IN ( SELECT group_id FROM {$wpdb->prefix}actionscheduler_groups WHERE slug = %s ) AND status = 'pending'", 'lwblc' ) );
ok( 0 === $left, 'no queued actions of this plugin remain (' . $left . ')' );

$meta = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s", 'lwblc_links_per_page' ) );
ok( 0 === $meta, 'the per user screen option is removed' );

echo $fails ? "\n{$fails} FAILURE(S)\n" : "\nAll uninstall checks passed\n";
exit( $fails ? 1 : 0 );
