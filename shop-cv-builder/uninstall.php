<?php
/**
 * Runs when the plugin is deleted from the Plugins screen: removes the settings,
 * all saved CVs and the private photo folder.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'scb_openrouter_key', 'scb_openrouter_model', 'scb_currency', 'scb_default_price', 'scb_retention_days', 'scb_openrouter_fallback_model', 'scb_local_text', 'scb_ai_log', 'scb_ai_months' ) as $option ) {
	delete_option( $option );
}

$ids = get_posts(
	array(
		'post_type'      => 'scb_cv',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'no_found_rows'  => true,
	)
);
foreach ( $ids as $id ) {
	wp_delete_post( $id, true );
}

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_scb\_ai\_%' OR option_name LIKE '\_transient\_timeout\_scb\_ai\_%'" );

wp_clear_scheduled_hook( 'scb_daily_cleanup' );

$up   = wp_upload_dir( null, false );
$base = trailingslashit( $up['basedir'] ) . 'shop-cv-builder';
if ( is_dir( $base ) ) {
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) {
		$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	rmdir( $base ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}
