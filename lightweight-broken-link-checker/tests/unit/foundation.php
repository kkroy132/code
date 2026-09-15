<?php
/**
 * Phase 1 smoke test: bootstrap, autoloading, schema, admin page render.
 */

require dirname( __DIR__ ) . '/bootstrap.php';

$plugin_dir = dirname( __DIR__, 2 ) . '/';

// Action Scheduler is loaded by the bootstrap; stub the API it exposes so the
// test does not depend on a live WP environment.
require_once $plugin_dir . 'lightweight-broken-link-checker.php';

$fails = 0;
function ok( $cond, $label ) {
	global $fails;
	if ( $cond ) {
		echo "PASS  {$label}\n";
	} else {
		echo "FAIL  {$label}\n";
		$fails++;
	}
}

ok( defined( 'LWBLC_VERSION' ), 'constants defined' );
ok( class_exists( 'LWBLC\\Plugin' ), 'autoloader resolves LWBLC\\Plugin' );
ok( class_exists( 'LWBLC\\Database' ), 'autoloader resolves LWBLC\\Database' );
ok( class_exists( 'LWBLC\\Admin\\Admin' ), 'autoloader resolves nested namespace' );
ok( function_exists( 'lwblc_fs' ), 'freemius placeholder present' );
ok( null === lwblc_fs(), 'freemius returns null without SDK' );
ok( function_exists( 'action_scheduler_register_3_dot_9_dot_3' ), 'bundled Action Scheduler entry file loaded' );
ok( isset( $GLOBALS['wp_hooks']['plugins_loaded'] ), 'Action Scheduler registered its plugins_loaded hooks' );
ok( LWBLC\Scheduler::is_available(), 'Scheduler detects the Action Scheduler API' );

// Schema.
$schema = LWBLC\Database::schema();
ok( strpos( $schema, 'CREATE TABLE wp_blc_links' ) === 0, 'table name is {prefix}blc_links' );
foreach ( array( 'id', 'link_url', 'link_text', 'source_post_id', 'source_post_title', 'post_modified_date', 'last_checked_at', 'status', 'http_code', 'fail_count', 'created_at', 'updated_at' ) as $col ) {
	ok( preg_match( '/\b' . preg_quote( $col, '/' ) . '\b/', $schema ) === 1, "column {$col} in schema" );
}
ok( strpos( $schema, 'UNIQUE KEY link_source (source_post_id,link_hash)' ) !== false, 'unique index on source_post_id + link_hash' );
ok( strpos( $schema, 'link_hash binary(32) NOT NULL' ) !== false, 'hash column present' );
ok( strpos( $schema, 'link_url(' ) === false, 'no prefix index on the URL any more' );

// Activation path.
LWBLC\Installer::activate();
ok( ! empty( $GLOBALS['wp_dbdelta'] ), 'activation ran dbDelta' );
ok( get_option( 'lwblc_db_version' ) === LWBLC_DB_VERSION, 'db version option stored' );

// Boot + admin menu.
LWBLC\Plugin::instance()->boot();
do_action( 'admin_menu' );
ok( in_array( 'lwblc-links', $GLOBALS['wp_menu'] ?? array(), true ), 'admin menu page registered' );

// Status helpers.
ok( LWBLC\Database::sanitize_status( 'BROKEN' ) === 'broken', 'status sanitising normalises case' );
ok( LWBLC\Database::sanitize_status( 'nope' ) === 'pending', 'unknown status falls back to pending' );

// Page render.
LWBLC\Admin\Admin::on_load_page();
ob_start();
LWBLC\Admin\Admin::render_page();
$html = ob_get_clean();
ok( strpos( $html, 'Broken Links' ) !== false, 'page renders heading' );
ok( strpos( $html, '[list-table]' ) !== false, 'list table displayed' );

// Table structure.
$table = LWBLC\Admin\Admin::get_list_table();
$cols  = $table->get_columns();
ok( isset( $cols['link_url'], $cols['source'], $cols['status'], $cols['http_code'], $cols['last_checked'] ), 'list table columns defined' );

echo $fails ? "\n{$fails} FAILURE(S)\n" : "\nAll Phase 1 checks passed\n";
exit( $fails ? 1 : 0 );
