<?php
/**
 * Admin screens (list, editor, settings) and their AJAX / download handlers.
 * Everything requires the capability from SCB_Plugin::cap() (administrators by default).
 */

defined( 'ABSPATH' ) || exit;

class SCB_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );

		foreach ( array( 'preview', 'save', 'import', 'photo' ) as $a ) {
			add_action( 'wp_ajax_scb_' . $a, array( __CLASS__, 'ajax_' . $a ) );
		}
		foreach ( array( 'export', 'delete', 'duplicate', 'togglepaid' ) as $a ) {
			add_action( 'admin_post_scb_' . $a, array( __CLASS__, 'post_' . $a ) );
		}
	}

	/* ---------- menu & assets ---------- */

	public static function menu() {
		$cap = SCB_Plugin::cap();
		add_menu_page( 'CV Builder', 'CV Builder', $cap, 'scb', array( __CLASS__, 'page_list' ), 'dashicons-id-alt', 58 );
		add_submenu_page( 'scb', 'All CVs', 'All CVs', $cap, 'scb', array( __CLASS__, 'page_list' ) );
		add_submenu_page( 'scb', 'New CV', 'New CV', $cap, 'scb-edit', array( __CLASS__, 'page_edit' ) );
		add_submenu_page( 'scb', 'Settings', 'Settings', $cap, 'scb-settings', array( __CLASS__, 'page_settings' ) );
	}

	private static function is_our_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return in_array( $page, array( 'scb', 'scb-edit', 'scb-settings' ), true ) ? $page : '';
	}

	public static function assets() {
		$page = self::is_our_screen();
		if ( '' === $page ) {
			return;
		}
		wp_enqueue_style( 'scb-admin', SCB_URL . 'admin/css/admin.css', array(), SCB_VERSION );
		if ( 'scb-edit' !== $page ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'scb-editor', SCB_URL . 'admin/js/editor.js', array( 'wp-color-picker' ), SCB_VERSION, true );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$cv = $id ? SCB_Storage::get( $id ) : null;
		if ( $id && ! $cv ) {
			$id = 0;
		}
		$templates = array();
		foreach ( SCB_Renderer::templates() as $slug => $def ) {
			$templates[ $slug ] = $def['label'];
		}
		$config = array(
			'ajax'      => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( 'scb' ),
			'id'        => $id,
			'data'      => $cv ? $cv['data'] : SCB_Data::defaults(),
			'price'     => $cv ? $cv['price'] : (float) get_option( 'scb_default_price', 0 ),
			'paid'      => $cv ? $cv['paid'] : false,
			'notes'     => $cv ? $cv['notes'] : '',
			'templates' => $templates,
			'currency'  => (string) get_option( 'scb_currency', '৳' ),
			'hasKey'    => '' !== SCB_AI_Import::api_key(),
			'maxImages' => SCB_AI_Import::MAX_IMAGES,
			'photoUrl'  => '',
			'listUrl'   => admin_url( 'admin.php?page=scb' ),
			'editUrl'   => admin_url( 'admin.php?page=scb-edit' ),
			'settings'  => admin_url( 'admin.php?page=scb-settings' ),
			'exports'   => $id ? self::export_urls( $id ) : null,
		);
		if ( $cv && '' !== $cv['data']['personal']['photo'] ) {
			$config['photoUrl'] = SCB_Photo::data_uri( $cv['data']['personal']['photo'], 'square', 200 );
		}
		wp_add_inline_script( 'scb-editor', 'window.SCB = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	public static function notices() {
		if ( '' === self::is_our_screen() || SCB_Plugin::vendor_ok() ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>Shop CV Builder:</strong> the PDF/DOCX libraries are missing. Install the plugin from the release <code>.zip</code> (it contains the <code>vendor</code> folder), or run <code>composer install --no-dev</code> in the plugin folder. The editor works, but exports will not.</p></div>';
	}

	/* ---------- settings ---------- */

	public static function register_settings() {
		register_setting(
			'scb_settings',
			'scb_openrouter_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => function ( $v ) {
					$v = trim( (string) $v );
					return '' === $v ? (string) get_option( 'scb_openrouter_key', '' ) : sanitize_text_field( $v );
				},
				'default'           => '',
			)
		);
		register_setting( 'scb_settings', 'scb_openrouter_model', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field', 'default' => '' ) );
		register_setting( 'scb_settings', 'scb_currency', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field', 'default' => '৳' ) );
		register_setting(
			'scb_settings',
			'scb_default_price',
			array(
				'type'              => 'number',
				'sanitize_callback' => function ( $v ) {
					return max( 0, round( (float) $v, 2 ) );
				},
				'default'           => 0,
			)
		);
		register_setting( 'scb_settings', 'scb_openrouter_fallback_model', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field', 'default' => '' ) );
		register_setting(
			'scb_settings',
			'scb_local_text',
			array(
				'type'              => 'integer',
				'sanitize_callback' => function ( $v ) {
					return empty( $v ) ? 0 : 1;
				},
				'default'           => 1,
			)
		);
		register_setting( 'scb_settings', 'scb_retention_days', array( 'type' => 'integer', 'sanitize_callback' => 'absint', 'default' => 0 ) );
	}

	/* ---------- pages ---------- */

	public static function page_list() {
		self::require_cap();
		include SCB_DIR . 'admin/views/list.php';
	}

	public static function page_edit() {
		self::require_cap();
		include SCB_DIR . 'admin/views/editor.php';
	}

	public static function page_settings() {
		self::require_cap();
		include SCB_DIR . 'admin/views/settings.php';
	}

	private static function require_cap() {
		if ( ! current_user_can( SCB_Plugin::cap() ) ) {
			wp_die( esc_html( 'You do not have permission to open this page.' ), 403 );
		}
	}

	/* ---------- URL helpers (used by views) ---------- */

	public static function export_urls( $id ) {
		$base = admin_url( 'admin-post.php' );
		$n    = wp_create_nonce( 'scb_export_' . $id );
		return array(
			'pdf'     => add_query_arg( array( 'action' => 'scb_export', 'id' => $id, 'format' => 'pdf', '_wpnonce' => $n ), $base ),
			'pdfview' => add_query_arg( array( 'action' => 'scb_export', 'id' => $id, 'format' => 'pdf', 'inline' => 1, '_wpnonce' => $n ), $base ),
			'docx'    => add_query_arg( array( 'action' => 'scb_export', 'id' => $id, 'format' => 'docx', '_wpnonce' => $n ), $base ),
		);
	}

	public static function action_url( $action, $id ) {
		return wp_nonce_url( add_query_arg( array( 'action' => 'scb_' . $action, 'id' => $id ), admin_url( 'admin-post.php' ) ), 'scb_' . $action . '_' . $id );
	}

	/* ---------- AJAX ---------- */

	private static function guard() {
		if ( ! current_user_can( SCB_Plugin::cap() ) ) {
			wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 );
		}
		check_ajax_referer( 'scb', 'nonce' );
	}

	private static function posted_data() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw = isset( $_POST['data'] ) ? json_decode( wp_unslash( $_POST['data'] ), true ) : array();
		return SCB_Data::sanitize( $raw );
	}

	public static function ajax_preview() {
		self::guard();
		$data  = self::posted_data();
		wp_send_json_success(
			array(
				'html' => SCB_Renderer::render(
					$data,
					array(
						'preview'  => true,
						'font_url' => SCB_URL . 'fonts/',
					)
				),
			)
		);
	}

	public static function ajax_save() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$price = isset( $_POST['price'] ) ? (float) wp_unslash( $_POST['price'] ) : 0;
		$paid  = ! empty( $_POST['paid'] ) && '0' !== $_POST['paid'] && 'false' !== $_POST['paid'];
		$notes = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';
		// phpcs:enable
		$saved = SCB_Storage::save( $id, self::posted_data(), $price, $paid, $notes );
		if ( is_wp_error( $saved ) ) {
			wp_send_json_error( array( 'message' => $saved->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'id'      => $saved,
				'exports' => self::export_urls( $saved ),
				'editUrl' => admin_url( 'admin.php?page=scb-edit&id=' . $saved ),
				'time'    => wp_date( 'g:i a' ),
			)
		);
	}

	public static function ajax_photo() {
		self::guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_FILES['photo'] ) || ! isset( $_FILES['photo']['tmp_name'], $_FILES['photo']['error'] ) || UPLOAD_ERR_OK !== (int) $_FILES['photo']['error'] ) {
			wp_send_json_error( array( 'message' => 'The photo did not upload. It may be larger than the server allows.' ) );
		}
		$tmp = (string) $_FILES['photo']['tmp_name']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! is_uploaded_file( $tmp ) ) {
			wp_send_json_error( array( 'message' => 'Invalid upload.' ) );
		}
		$name = SCB_Photo::store( $tmp );
		if ( is_wp_error( $name ) ) {
			wp_send_json_error( array( 'message' => $name->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'photo' => $name,
				'thumb' => SCB_Photo::data_uri( $name, 'square', 200 ),
			)
		);
	}

	/** Uploaded files of one field, as array( array( path, name ), … ). Accepts one file or many. */
	private static function uploads( $field ) {
		$out = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_FILES[ $field ] ) || ! isset( $_FILES[ $field ]['tmp_name'], $_FILES[ $field ]['error'] ) ) {
			return $out;
		}
		$f    = $_FILES[ $field ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$tmps = (array) $f['tmp_name'];
		$errs = (array) $f['error'];
		$name = isset( $f['name'] ) ? (array) $f['name'] : array();
		foreach ( $tmps as $i => $tmp ) {
			if ( UPLOAD_ERR_OK !== (int) $errs[ $i ] || ! is_uploaded_file( $tmp ) ) {
				return array( 'error' => 'A file did not upload. It may be larger than the server allows.' );
			}
			$out[] = array(
				'path' => $tmp,
				'name' => isset( $name[ $i ] ) ? sanitize_file_name( (string) $name[ $i ] ) : '',
			);
		}
		return $out;
	}

	public static function ajax_import() {
		self::guard();
		$files = self::uploads( 'cv_files' );
		if ( isset( $files['error'] ) ) {
			wp_send_json_error( array( 'message' => $files['error'] ) );
		}
		if ( ! $files ) {
			wp_send_json_error( array( 'message' => 'No file was received.' ) );
		}
		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		@set_time_limit( 300 );
		$r = SCB_AI_Import::import( $files );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ) );
		}
		$data = $r['data'];
		unset( $data['design'] ); // The editor keeps its own design choices.
		wp_send_json_success(
			array(
				'data'        => $data,
				'uncertain'   => $r['uncertain'],
				'photo'       => $r['photo'],
				'thumb'       => '' !== $r['photo'] ? SCB_Photo::data_uri( $r['photo'], 'square', 200 ) : '',
				'source_text' => $r['source_text'],
				'meta'        => $r['meta'],
			)
		);
	}

	/* ---------- admin-post handlers ---------- */

	private static function post_guard( $action ) {
		if ( ! current_user_can( SCB_Plugin::cap() ) ) {
			wp_die( esc_html( 'You do not have permission to do this.' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
		check_admin_referer( 'scb_' . $action . '_' . $id );
		return $id;
	}

	public static function post_export() {
		$id = self::post_guard( 'export' );
		$cv = SCB_Storage::get( $id );
		if ( ! $cv ) {
			wp_die( esc_html( 'CV not found.' ), 404 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$format = isset( $_GET['format'] ) && 'docx' === $_GET['format'] ? 'docx' : 'pdf';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$inline = ! empty( $_GET['inline'] );
		$name   = SCB_Export::filename( $cv['data'], $format );

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		if ( 'pdf' === $format ) {
			$bytes = SCB_Export::pdf( $cv['data'] );
			if ( is_wp_error( $bytes ) ) {
				wp_die( esc_html( $bytes->get_error_message() ), 'Export failed', array( 'back_link' => true ) );
			}
			nocache_headers();
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . $name . '"' );
			header( 'Content-Length: ' . strlen( $bytes ) );
			echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		}

		$file = SCB_Export::docx( $cv['data'] );
		if ( is_wp_error( $file ) ) {
			wp_die( esc_html( $file->get_error_message() ), 'Export failed', array( 'back_link' => true ) );
		}
		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . filesize( $file ) );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		wp_delete_file( $file );
		exit;
	}

	public static function post_delete() {
		$id = self::post_guard( 'delete' );
		SCB_Storage::delete( $id );
		wp_safe_redirect( add_query_arg( 'scb_msg', 'deleted', admin_url( 'admin.php?page=scb' ) ) );
		exit;
	}

	public static function post_duplicate() {
		$id  = self::post_guard( 'duplicate' );
		$new = SCB_Storage::duplicate( $id );
		wp_safe_redirect( $new ? admin_url( 'admin.php?page=scb-edit&id=' . $new ) : admin_url( 'admin.php?page=scb' ) );
		exit;
	}

	public static function post_togglepaid() {
		$id = self::post_guard( 'togglepaid' );
		if ( SCB_Storage::get( $id ) ) {
			SCB_Storage::set_paid( $id, ! get_post_meta( $id, '_scb_paid', true ) );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=scb' ) );
		exit;
	}
}
