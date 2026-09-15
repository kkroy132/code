<?php
/**
 * Phase 4 smoke test: list table data, filters, row actions, escaping, summary box.
 */

require dirname( __DIR__ ) . '/bootstrap.php';
require_once dirname( __DIR__, 2 ) . '/lightweight-broken-link-checker.php';

use LWBLC\Admin\Admin;
use LWBLC\Admin\Links_List_Table;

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

$GLOBALS['wp_options']['date_format'] = 'Y-m-d';
$GLOBALS['wp_options']['time_format'] = 'H:i';

$rows = array(
	array(
		'id'                 => 1,
		'link_url'           => 'https://dead.example.com/gone',
		'link_text'          => 'Dead link',
		'source_post_id'     => 42,
		'source_post_title'  => 'A post about links',
		'post_modified_date' => '2026-02-01 10:00:00',
		'last_checked_at'    => gmdate( 'Y-m-d H:i:s', time() - 3600 ),
		'status'             => 'broken',
		'http_code'          => 404,
		'fail_count'         => 3,
		'created_at'         => '2026-01-01 00:00:00',
		'updated_at'         => '2026-02-01 00:00:00',
	),
	array(
		'id'                 => 2,
		'link_url'           => 'https://new.example.com/"><script>alert(1)</script>',
		'link_text'          => '<script>alert("x")</script>',
		'source_post_id'     => 43,
		'source_post_title'  => 'Post <b>two</b>',
		'post_modified_date' => null,
		'last_checked_at'    => null,
		'status'             => 'pending',
		'http_code'          => 0,
		'fail_count'         => 0,
		'created_at'         => '2026-01-01 00:00:00',
		'updated_at'         => '2026-01-01 00:00:00',
	),
);

/** Prepares the table with a given query string. */
function prepare_table( array $get, array $rows ) {
	global $wpdb;
	$_GET              = $get;
	$_REQUEST          = $get;
	$wpdb->queries     = array();
	$wpdb->var_results = array( 'wp_blc_links', count( $rows ) ); // table_exists(), COUNT(*)
	$wpdb->results     = array( $rows );
	$table             = new Links_List_Table();
	$table->prepare_items();
	return $table;
}

/* --- Data loading ------------------------------------------------------ */

$table = prepare_table( array( 'page' => 'lwblc-links' ), $rows );
ok( 2 === count( $table->items ), 'rows loaded into the table' );
ok( 2 === $table->get_pagination_arg( 'total_items' ), 'pagination total set' );

$sql = end( $wpdb->queries );
ok( strpos( $sql, 'SELECT * FROM wp_blc_links' ) === 0, 'rows read from the links table' );
ok( strpos( $sql, 'LIMIT 20 OFFSET 0' ) !== false, 'default paging applied' );
ok( strpos( $sql, 'ORDER BY id DESC' ) !== false, 'default ordering by id' );

/* --- Filters ----------------------------------------------------------- */

$table = prepare_table(
	array(
		'page'   => 'lwblc-links',
		'status' => 'broken',
	),
	array( $rows[0] )
);
$sql = end( $wpdb->queries );
ok( strpos( $sql, "status IN ('broken')" ) !== false, 'broken filter applied to the query' );

$table = prepare_table(
	array(
		'page'   => 'lwblc-links',
		'status' => 'redirect',
	),
	array()
);
ok( strpos( end( $wpdb->queries ), "status IN ('redirect')" ) !== false, 'redirect filter applied' );

$table = prepare_table(
	array(
		'page'   => 'lwblc-links',
		'status' => 'pending',
	),
	array( $rows[1] )
);
ok( strpos( end( $wpdb->queries ), "status IN ('pending')" ) !== false, 'pending filter applied' );

$table = prepare_table(
	array(
		'page'   => 'lwblc-links',
		'status' => "broken' OR 1=1 --",
	),
	$rows
);
ok( strpos( end( $wpdb->queries ), 'OR 1=1' ) === false, 'injected status value rejected' );

/* --- Sorting and search whitelisting ----------------------------------- */

$table = prepare_table(
	array(
		'page'    => 'lwblc-links',
		'orderby' => 'last_checked_at',
		'order'   => 'asc',
	),
	$rows
);
ok( strpos( end( $wpdb->queries ), 'ORDER BY last_checked_at ASC' ) !== false, 'valid sort column honoured' );

$table = prepare_table(
	array(
		'page'    => 'lwblc-links',
		'orderby' => 'id; DROP TABLE wp_posts',
		'order'   => 'DESC; DROP TABLE wp_posts',
	),
	$rows
);
$sql = end( $wpdb->queries );
ok( strpos( $sql, 'DROP TABLE' ) === false, 'injected sort column and direction rejected' );
ok( strpos( $sql, 'ORDER BY id DESC' ) !== false, 'invalid sort falls back to id DESC' );

$table = prepare_table(
	array(
		'page' => 'lwblc-links',
		's'    => "100%_test' OR 1=1",
	),
	$rows
);
$sql = end( $wpdb->queries );
ok( strpos( $sql, 'link_url LIKE' ) !== false, 'search builds a LIKE clause' );
ok( strpos( $sql, 'OR 1=1' ) === false || strpos( $sql, "\\' OR 1=1" ) !== false, 'search term escaped' );
ok( strpos( $sql, '100\\\\%\\\\_test' ) !== false, 'LIKE wildcards in the search term escaped' );

/* --- Views ------------------------------------------------------------- */

$_GET              = array(
	'page'   => 'lwblc-links',
	'status' => 'broken',
);
$wpdb->var_results = array( 'wp_blc_links' );
$wpdb->results     = array(
	array(
		array(
			'status' => 'broken',
			'total'  => 3,
		),
		array(
			'status' => 'ok',
			'total'  => 9,
		),
	),
);

$table = new Links_List_Table();
ob_start();
$table->views();
$views = ob_get_clean();

ok( strpos( $views, '>All <span class="count">(12)</span>' ) !== false, 'All view shows the total' );
ok( strpos( $views, '>Broken <span class="count">(3)</span>' ) !== false, 'Broken view shows its count' );
ok( strpos( $views, 'Redirect <span class="count">(0)</span>' ) !== false, 'Redirect view present' );
ok( strpos( $views, 'Pending <span class="count">(0)</span>' ) !== false, 'Pending view present' );
ok( strpos( $views, 'status=broken' ) !== false, 'views link to the filtered screen' );
ok( strpos( $views, 'class="current" aria-current="page"' ) !== false, 'active filter marked as current' );

/* --- Row rendering ----------------------------------------------------- */

$table = prepare_table( array( 'page' => 'lwblc-links' ), $rows );
ob_start();
$table->display();
$html = ob_get_clean();

ok( strpos( $html, 'lwblc-badge lwblc-badge-broken' ) !== false, 'broken status badge rendered' );
ok( strpos( $html, 'lwblc-badge lwblc-badge-pending' ) !== false, 'pending status badge rendered' );
ok( strpos( $html, '>404<' ) !== false, 'HTTP code shown' );
ok( strpos( $html, 'n/a' ) !== false, 'missing HTTP code shown as n/a' );
ok( strpos( $html, 'Never' ) !== false, 'never checked link labelled' );
ok( strpos( $html, '60 mins ago' ) !== false, 'last checked shown as relative time' );
ok( strpos( $html, 'class="lwblc-recheck" data-link-id="1"' ) !== false, 'Recheck now action present' );
ok( substr_count( $html, 'Recheck now' ) === 2, 'every row has a recheck action' );
ok( strpos( $html, 'Edit source post' ) !== false, 'Edit source post action present' );
ok( strpos( $html, 'post.php?post=42&amp;action=edit' ) !== false || strpos( $html, 'post.php?post=42&action=edit' ) !== false, 'source post edit link points at the post' );
ok( strpos( $html, 'A post about links' ) !== false, 'source post title shown' );
ok( strpos( $html, 'Modified 2026-02-01' ) !== false, 'source modified date shown' );
ok( strpos( $html, 'rel="noopener noreferrer nofollow"' ) !== false, 'outbound link is rel-protected' );

/* --- Escaping ---------------------------------------------------------- */

ok( strpos( $html, '<script>alert(1)</script>' ) === false, 'URL is escaped, no raw script tag' );
ok( strpos( $html, '<script>alert("x")</script>' ) === false, 'anchor text is escaped' );
ok( strpos( $html, 'Post <b>two</b>' ) === false, 'source title is escaped' );
ok( strpos( $html, '&lt;script&gt;' ) !== false, 'escaped markup present instead' );

/* --- Summary box ------------------------------------------------------- */

$counts_rows = array(
	array(
		'status' => 'broken',
		'total'  => 3,
	),
	array(
		'status' => 'redirect',
		'total'  => 2,
	),
);

/*
 * render_page() order: prepare_items() (table_exists, COUNT, rows),
 * progress_payload() (table_exists, counts), views() (table_exists, counts).
 */
$_GET              = array( 'page' => 'lwblc-links' );
$wpdb->var_results = array( 'wp_blc_links', 2, 'wp_blc_links', 'wp_blc_links' );
$wpdb->results     = array( $rows, $counts_rows, $counts_rows );

ob_start();
Admin::render_page();
$page = ob_get_clean();

ok( strpos( $page, 'lwblc-count-broken' ) !== false, 'summary shows broken count' );
ok( strpos( $page, 'lwblc-count-redirect' ) !== false, 'summary shows redirect count' );
ok( strpos( $page, 'lwblc-count-pending' ) !== false, 'summary shows pending count' );
ok( strpos( $page, 'lwblc-next-check' ) !== false, 'summary shows next scheduled check' );
ok( strpos( $page, 'lwblc-progress-bar' ) !== false, 'summary shows scan progress' );
ok( strpos( $page, 'id="lwblc-scan-button"' ) !== false, 'scan button rendered' );
ok( strpos( $page, 'subsubsub' ) !== false, 'filter views rendered on the page' );
ok( strpos( $page, '[list-table]' ) !== false, 'list table rendered on the page' );

echo $fails ? "\n{$fails} FAILURE(S)\n" : "\nAll Phase 4 checks passed\n";
exit( $fails ? 1 : 0 );
