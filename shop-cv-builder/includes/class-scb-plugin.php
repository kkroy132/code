<?php
/**
 * Bootstrap: hooks, private storage directories, daily cleanup.
 */

defined( 'ABSPATH' ) || exit;

class SCB_Plugin {

	const CRON_HOOK = 'scb_daily_cleanup';

	public static function init() {
		SCB_Storage::register_post_type();
		add_action( self::CRON_HOOK, array( __CLASS__, 'daily_cleanup' ) );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
		if ( is_admin() ) {
			SCB_Admin::init();
		}
	}

	public static function activate() {
		self::private_dir( 'photos' );
		self::private_dir( 'tmp' );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/** Capability required for everything in this plugin (only the shop owner / admins). */
	public static function cap() {
		return apply_filters( 'scb_capability', 'manage_options' );
	}

	/** PHP libraries (mPDF, PhpWord) are installed in vendor/. */
	public static function vendor_ok() {
		return file_exists( SCB_DIR . 'vendor/autoload.php' );
	}

	/**
	 * A folder inside uploads that is closed to direct web access.
	 * Customers' photos and temporary files live here.
	 */
	public static function private_dir( $sub = '' ) {
		$up   = wp_upload_dir( null, false );
		$base = trailingslashit( $up['basedir'] ) . 'shop-cv-builder';
		$dir  = $sub ? $base . '/' . trim( $sub, '/' ) : $base;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		foreach ( array_unique( array( $base, $dir ) ) as $d ) {
			if ( ! is_dir( $d ) ) {
				continue;
			}
			if ( ! file_exists( $d . '/.htaccess' ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				@file_put_contents( $d . '/.htaccess', "Require all denied\nDeny from all\n" );
			}
			if ( ! file_exists( $d . '/index.php' ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				@file_put_contents( $d . '/index.php', "<?php\n// Silence is golden.\n" );
			}
		}
		return $dir;
	}

	/** Delete old CVs (if a retention period is set), stale temp files and orphan photos. */
	public static function daily_cleanup() {
		$days = (int) get_option( 'scb_retention_days', 0 );
		if ( $days > 0 ) {
			$ids = get_posts(
				array(
					'post_type'      => SCB_Storage::POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 200,
					'fields'         => 'ids',
					'date_query'     => array(
						array(
							'column' => 'post_modified_gmt',
							'before' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
						),
					),
				)
			);
			foreach ( $ids as $id ) {
				SCB_Storage::delete( $id );
			}
		}
		SCB_Storage::purge_orphan_photos();
		foreach ( (array) glob( self::private_dir( 'tmp' ) . '/*' ) as $f ) {
			if ( is_file( $f ) && 'index.php' !== basename( $f ) && filemtime( $f ) < time() - DAY_IN_SECONDS ) {
				wp_delete_file( $f );
			}
		}
	}
}
