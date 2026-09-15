<?php
/**
 * Minimal WordPress shim so the plugin can be smoke tested without a real WP install.
 * Only what the plugin touches is implemented.
 */

define( 'ABSPATH', '/tmp/fake-wp/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'OBJECT', 'OBJECT' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );

$GLOBALS['wp_hooks']    = array();
$GLOBALS['wp_options']  = array();
$GLOBALS['wp_scheduled'] = array();
$GLOBALS['wp_die_msg']  = null;

function plugin_dir_path( $file ) { return rtrim( dirname( $file ), '/' ) . '/'; }
function plugin_dir_url( $file ) { return 'http://example.test/wp-content/plugins/' . basename( dirname( $file ) ) . '/'; }
function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }
function register_activation_hook( $file, $cb ) { $GLOBALS['wp_hooks']['activate'][] = $cb; }
function register_deactivation_hook( $file, $cb ) { $GLOBALS['wp_hooks']['deactivate'][] = $cb; }
function add_action( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['wp_hooks'][ $hook ][] = $cb; return true; }
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['wp_hooks'][ $hook ][] = $cb; return true; }
function remove_action( $hook, $cb, $prio = 10 ) { return true; }
function has_action( $hook, $cb = false ) { return ! empty( $GLOBALS['wp_hooks'][ $hook ] ); }
function do_action( $hook, ...$args ) {
	foreach ( $GLOBALS['wp_hooks'][ $hook ] ?? array() as $cb ) {
		call_user_func_array( $cb, $args );
	}
}
function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['wp_hooks'][ $hook ] ?? array() as $cb ) {
		$value = call_user_func_array( $cb, array_merge( array( $value ), $args ) );
	}
	return $value;
}
function did_action( $hook ) { return 0; }
function doing_action( $hook ) { return false; }

function is_admin() { return true; }
function wp_doing_ajax() { return false; }
function is_multisite() { return false; }
function current_user_can( $cap ) { return true; }
function get_current_user_id() { return 1; }
function wp_die( $msg = '' ) { $GLOBALS['wp_die_msg'] = $msg; throw new RuntimeException( 'wp_die: ' . $msg ); }

function get_option( $name, $default = false ) { return $GLOBALS['wp_options'][ $name ] ?? $default; }
function update_option( $name, $value, $autoload = null ) { $GLOBALS['wp_options'][ $name ] = $value; return true; }
function delete_option( $name ) { unset( $GLOBALS['wp_options'][ $name ] ); return true; }
function get_user_option( $name, $user = 0 ) { return $GLOBALS['wp_options'][ 'user_' . $name ] ?? false; }

function __( $text, $domain = '' ) { return $text; }
function _e( $text, $domain = '' ) { echo $text; }
function esc_html__( $text, $domain = '' ) { return htmlspecialchars( $text, ENT_QUOTES ); }
function esc_html_e( $text, $domain = '' ) { echo htmlspecialchars( $text, ENT_QUOTES ); }
function esc_attr__( $text, $domain = '' ) { return htmlspecialchars( $text, ENT_QUOTES ); }
function _n( $single, $plural, $number, $domain = '' ) { return 1 === $number ? $single : $plural; }
function _x( $text, $context, $domain = '' ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_url( $url ) {
	// Mirrors the character whitelist and entity encoding of WP's esc_url().
	$url = (string) $url;
	$url = preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\\x80-\\xff]|i', '', $url );
	$url = str_replace( array( '"', "'" ), array( '&quot;', '&#039;' ), $url );
	return str_replace( '&amp;', '&', $url ) === $url ? str_replace( '&', '&amp;', $url ) : $url;
}
function esc_url_raw( $url ) { return $url; }
function esc_js( $text ) { return $text; }
function esc_textarea( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function wp_kses_post( $text ) { return $text; }
function sanitize_text_field( $text ) { return trim( strip_tags( (string) $text ) ); }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function wp_unslash( $value ) { return is_string( $value ) ? stripslashes( $value ) : $value; }
function absint( $v ) { return abs( (int) $v ); }
function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) $text ) ); }

function admin_url( $path = '' ) { return 'http://example.test/wp-admin/' . ltrim( $path, '/' ); }
function get_edit_post_link( $id, $context = 'display' ) { return 'http://example.test/wp-admin/post.php?post=' . (int) $id . '&action=edit'; }
function get_permalink( $id ) { return 'http://example.test/?p=' . (int) $id; }
function add_query_arg( ...$args ) {
	$url = array_pop( $args );
	$params = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$sep = strpos( $url, '?' ) === false ? '?' : '&';
	return $url . $sep . http_build_query( $params );
}
function remove_query_arg( $keys, $url ) { return $url; }
function wp_create_nonce( $action ) { return 'nonce-' . md5( (string) $action ); }
function wp_verify_nonce( $nonce, $action ) { return $nonce === 'nonce-' . md5( (string) $action ) ? 1 : false; }
function check_ajax_referer( $action, $name = false, $die = true ) { return 1; }
function wp_nonce_url( $url, $action, $name = '_wpnonce' ) { return add_query_arg( array( $name => wp_create_nonce( $action ) ), $url ); }
function wp_nonce_field( $action, $name = '_wpnonce', $referer = true, $echo = true ) { $f = '<input type="hidden" name="' . $name . '" value="' . wp_create_nonce( $action ) . '" />'; if ( $echo ) { echo $f; } return $f; }
function wp_send_json_success( $data = null ) { echo json_encode( array( 'success' => true, 'data' => $data ) ); }
function wp_send_json_error( $data = null ) { echo json_encode( array( 'success' => false, 'data' => $data ) ); }
function wp_safe_redirect( $url, $status = 302 ) { $GLOBALS['wp_redirect'] = $url; return true; }
function wp_enqueue_style( ...$a ) {}
function wp_enqueue_script( ...$a ) {}
function wp_localize_script( $handle, $name, $data ) { $GLOBALS['wp_localized'][ $name ] = $data; }
function add_menu_page( $t, $m, $c, $s, $cb = '', $i = '', $p = null ) { $GLOBALS['wp_menu'][] = $s; return 'toplevel_page_' . $s; }
function add_submenu_page( $p, $t, $m, $c, $s, $cb = '' ) { return $p . '_page_' . $s; }
function add_screen_option( $option, $args = array() ) { $GLOBALS['wp_screen_options'][ $option ] = $args; }
function get_current_screen() { return null; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
function human_time_diff( $from, $to = 0 ) { return floor( abs( ( $to ? $to : time() ) - $from ) / 60 ) . ' mins'; }
function date_i18n( $format, $timestamp = false ) { return gmdate( $format, $timestamp ? $timestamp : time() ); }
function wp_date( $format, $timestamp = null ) { return gmdate( $format, $timestamp ?? time() ); }
function get_date_from_gmt( $string, $format = 'Y-m-d H:i:s' ) { return gmdate( $format, strtotime( $string . ' UTC' ) ); }
function current_time( $type = 'mysql', $gmt = 0 ) { return 'mysql' === $type ? gmdate( 'Y-m-d H:i:s' ) : time(); }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function get_bloginfo( $what = '' ) { return 'Test Site'; }
function home_url( $path = '' ) { return 'http://example.test' . $path; }
function site_url( $path = '' ) { return 'http://example.test' . $path; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function untrailingslashit( $s ) { return rtrim( $s, '/\\' ); }
function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, $flags ); }
function get_post_types( $args = array(), $output = 'names' ) { return array( 'post' => 'post', 'page' => 'page' ); }
function get_post_stati( $args = array() ) { return array( 'publish' => 'publish' ); }
function wp_list_pluck( $list, $field ) { return array_map( function ( $i ) use ( $field ) { return is_array( $i ) ? $i[ $field ] : $i->$field; }, $list ); }
function dbDelta( $sql ) { $GLOBALS['wp_dbdelta'][] = $sql; return array(); }
function selected( $a, $b = true, $echo = true ) { $r = ( (string) $a === (string) $b ) ? ' selected="selected"' : ''; if ( $echo ) { echo $r; } return $r; }
function checked( $a, $b = true, $echo = true ) { $r = ( (string) $a === (string) $b ) ? ' checked="checked"' : ''; if ( $echo ) { echo $r; } return $r; }
function submit_button( ...$a ) { echo '<button type="submit">Submit</button>'; }
function disabled( $a, $b = true, $echo = true ) { $r = ( (string) $a === (string) $b ) ? ' disabled="disabled"' : ''; if ( $echo ) { echo $r; } return $r; }
function paginate_links( $args = array() ) { return ''; }
function get_admin_page_title() { return 'Broken Links'; }
function screen_icon() {}
function convert_to_screen( $s ) { return null; }
function add_settings_error( ...$a ) {}
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? (int) ( $r['response']['code'] ?? 0 ) : 0; }
function wp_remote_retrieve_header( $r, $h ) { return is_array( $r ) ? ( $r['headers'][ $h ] ?? '' ) : ''; }

/* HTTP API doubles: queue responses in $GLOBALS['http_queue'] (int code or WP_Error). */
$GLOBALS['http_queue'] = array();
$GLOBALS['http_log']   = array();
function lwblc_test_http( $method, $url, $args ) {
	$GLOBALS['http_log'][] = array(
		'method' => $method,
		'url'    => $url,
		'time'   => microtime( true ),
		'args'   => $args,
	);
	$next = array_shift( $GLOBALS['http_queue'] );
	if ( $next instanceof WP_Error ) {
		return $next;
	}
	if ( null === $next ) {
		$next = 200;
	}
	return array(
		'response' => array( 'code' => (int) $next ),
		'headers'  => array(),
		'body'     => '',
	);
}
function wp_remote_head( $url, $args = array() ) { return lwblc_test_http( 'HEAD', $url, $args ); }
function wp_remote_get( $url, $args = array() ) { return lwblc_test_http( 'GET', $url, $args ); }

class WP_Error {
	public $errors = array();
	public function __construct( $code = '', $message = '' ) { if ( $code ) { $this->errors[ $code ] = array( $message ); } }
	public function get_error_message() { $first = reset( $this->errors ); return $first ? $first[0] : ''; }
	public function get_error_code() { $keys = array_keys( $this->errors ); return $keys ? $keys[0] : ''; }
}

/** Very small WP_List_Table stand-in. */
class WP_List_Table {
	public $items = array();
	public $_args = array();
	public $_column_headers = array();
	protected $_pagination_args = array();
	public function __construct( $args = array() ) { $this->_args = $args; }
	public function get_columns() { return array(); }
	protected function get_sortable_columns() { return array(); }
	protected function get_bulk_actions() { return array(); }
	public function set_pagination_args( $args ) { $this->_pagination_args = $args; }
	public function get_pagenum() { return max( 1, (int) ( $_REQUEST['paged'] ?? 1 ) ); }
	public function display() {
		echo '[list-table]<table>';
		foreach ( $this->items as $item ) {
			echo '<tr>';
			foreach ( array_keys( $this->get_columns() ) as $col ) {
				$method = 'column_' . $col;
				echo '<td>' . ( method_exists( $this, $method ) ? $this->$method( $item ) : $this->column_default( $item, $col ) ) . '</td>';
			}
			echo '</tr>';
		}
		if ( ! $this->has_items() ) {
			echo '<tr><td>';
			$this->no_items();
			echo '</td></tr>';
		}
		echo '</table>';
	}
	public function views() {
		echo '<ul class="subsubsub">';
		foreach ( $this->get_views() as $key => $view ) {
			echo '<li class="' . $key . '">' . $view . '</li>';
		}
		echo '</ul>';
	}
	public function search_box( $text, $id ) { echo '[search]'; }
	public function row_actions( $actions, $always = false ) { return implode( ' | ', $actions ); }
	public function column_default( $item, $column ) { return ''; }
	public function get_column_info() { return $this->_column_headers; }
	public function has_items() { return ! empty( $this->items ); }
	public function no_items() {}
	public function single_row( $item ) {}
	protected function get_default_primary_column_name() { return ''; }
	public function get_pagination_arg( $key ) { return $this->_pagination_args[ $key ] ?? 0; }
}

/** Recording $wpdb double. */
class WPDB_Stub {
	public $prefix = 'wp_';
	public $posts = 'wp_posts';
	public $insert_id = 0;
	public $last_error = '';
	public $queries = array();
	public $results = array();
	public $suppressed = false;
	public $showing = true;   // queued return values keyed by call type.
	public $var_results = array();
	public $col_results = array();

	public function prepare( $query, ...$args ) {
		if ( isset( $args[0] ) && is_array( $args[0] ) && 1 === count( $args ) ) {
			$args = $args[0];
		}
		$query = str_replace( array( "'%s'", '"%s"' ), '%s', $query );
		$query = preg_replace( '/%(?![sdfF%])/', '%%', $query );
		$out = '';
		$i   = 0;
		$len = strlen( $query );
		while ( $i < $len ) {
			$c = $query[ $i ];
			if ( '%' === $c && $i + 1 < $len ) {
				$t = $query[ $i + 1 ];
				if ( '%' === $t ) { $out .= '%'; $i += 2; continue; }
				if ( in_array( $t, array( 's', 'd', 'f', 'F' ), true ) ) {
					$v = array_shift( $args );
					if ( 's' === $t ) {
						// Binary values are rendered as MySQL hex literals, like the real driver does.
						$out .= ( is_string( $v ) && ! mb_check_encoding( $v, 'UTF-8' ) )
							? "X'" . bin2hex( $v ) . "'"
							: "'" . addslashes( (string) $v ) . "'";
					}
					elseif ( 'd' === $t ) { $out .= (string) (int) $v; }
					else { $out .= (string) (float) $v; }
					$i += 2;
					continue;
				}
			}
			$out .= $c;
			$i++;
		}
		if ( ! empty( $args ) ) {
			throw new RuntimeException( 'prepare(): unused args in query: ' . $query );
		}
		return $out;
	}
	public function esc_like( $t ) { return addcslashes( (string) $t, '_%\\' ); }
	public function suppress_errors( $suppress = true ) { $was = $this->suppressed; $this->suppressed = $suppress; return $was; }
	public function hide_errors() { $was = $this->showing; $this->showing = false; return $was; }
	public function show_errors() { $this->showing = true; return true; }
	/** json_encode() refuses raw binary, so record values in a readable, lossless way. */
	private function readable( $data ) {
		$out = array();
		foreach ( (array) $data as $k => $v ) {
			$out[ $k ] = ( is_string( $v ) && ! mb_check_encoding( $v, 'UTF-8' ) ) ? 'hex:' . bin2hex( $v ) : $v;
		}
		return json_encode( $out );
	}
	public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
	public function query( $sql ) { $this->queries[] = $sql; $this->assert_safe( $sql ); return 1; }
	public function get_var( $sql ) { $this->queries[] = $sql; $this->assert_safe( $sql ); return array_shift( $this->var_results ); }
	public function get_col( $sql ) { $this->queries[] = $sql; $this->assert_safe( $sql ); return array_shift( $this->col_results ) ?: array(); }
	public function get_results( $sql, $output = OBJECT ) { $this->queries[] = $sql; $this->assert_safe( $sql ); return array_shift( $this->results ) ?: array(); }
	public function get_row( $sql, $output = OBJECT ) { $this->queries[] = $sql; $this->assert_safe( $sql ); $r = array_shift( $this->results ); return $r ? ( is_array( $r ) ? reset( $r ) : $r ) : null; }
	public function insert( $table, $data, $format = null ) { $this->queries[] = 'INSERT ' . $table . ' ' . $this->readable( $data ); $this->insert_id = 1; return 1; }
	public function update( $table, $data, $where, $f = null, $wf = null ) { $this->queries[] = 'UPDATE ' . $table . ' ' . $this->readable( $data ) . ' WHERE ' . $this->readable( $where ); return 1; }
	public function delete( $table, $where, $f = null ) { $this->queries[] = 'DELETE ' . $table . ' ' . json_encode( $where ); return 1; }
	/** Flags obviously unprepared interpolation of variables. */
	private function assert_safe( $sql ) {
		if ( preg_match( '/%[sdf]/', $sql ) ) {
			throw new RuntimeException( 'Unprepared placeholder reached the database: ' . $sql );
		}
	}
}

$GLOBALS['wpdb'] = new WPDB_Stub();

// Fake wp-admin includes so `require_once ABSPATH . '...'` calls resolve.
@mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
foreach ( array( 'upgrade.php', 'class-wp-list-table.php', 'template.php', 'plugin.php' ) as $stub_file ) {
	if ( ! file_exists( ABSPATH . 'wp-admin/includes/' . $stub_file ) ) {
		file_put_contents( ABSPATH . 'wp-admin/includes/' . $stub_file, "<?php\n" );
	}
}

/*
 * Action Scheduler API stubs. The real library only defines these once WordPress
 * fires `plugins_loaded`, which this harness does not run.
 */
$GLOBALS['as_actions'] = array();
function as_schedule_single_action( $timestamp, $hook, $args = array(), $group = '', $unique = false, $priority = 10 ) {
	$GLOBALS['as_actions'][] = compact( 'timestamp', 'hook', 'args', 'group' ) + array( 'type' => 'single' );
	return count( $GLOBALS['as_actions'] );
}
function as_schedule_recurring_action( $timestamp, $interval, $hook, $args = array(), $group = '', $unique = false, $priority = 10 ) {
	$GLOBALS['as_actions'][] = compact( 'timestamp', 'interval', 'hook', 'args', 'group' ) + array( 'type' => 'recurring' );
	return count( $GLOBALS['as_actions'] );
}
function as_has_scheduled_action( $hook, $args = null, $group = '' ) {
	foreach ( $GLOBALS['as_actions'] as $action ) {
		if ( $action['hook'] === $hook ) {
			return true;
		}
	}
	return false;
}
function as_next_scheduled_action( $hook, $args = null, $group = '' ) {
	foreach ( $GLOBALS['as_actions'] as $action ) {
		if ( $action['hook'] === $hook ) {
			return $action['timestamp'];
		}
	}
	return false;
}
function as_unschedule_all_actions( $hook, $args = null, $group = '' ) {
	$GLOBALS['as_actions'] = array_values(
		array_filter(
			$GLOBALS['as_actions'],
			function ( $action ) use ( $hook ) {
				return $action['hook'] !== $hook;
			}
		)
	);
}
function as_unschedule_action( $hook, $args = null, $group = '' ) { as_unschedule_all_actions( $hook, $args, $group ); }

/* Post object + helpers for the auto-scan tests. */
class WP_Post {
	public $ID = 0;
	public $post_title = '';
	public $post_content = '';
	public $post_status = 'publish';
	public $post_type = 'post';
	public $post_modified_gmt = '2026-01-01 00:00:00';
	public function __construct( $data = array() ) {
		foreach ( $data as $k => $v ) {
			$this->$k = $v;
		}
	}
}
$GLOBALS['wp_posts_store'] = array();
function get_post( $id = null ) { return $GLOBALS['wp_posts_store'][ (int) $id ] ?? null; }
function wp_is_post_revision( $id ) { return ! empty( $GLOBALS['wp_revisions'][ (int) $id ] ); }
function wp_is_post_autosave( $id ) { return ! empty( $GLOBALS['wp_autosaves'][ (int) $id ] ); }
function __return_false() { return false; }
function __return_true() { return true; }
function __return_empty_array() { return array(); }

/* SQL identifier/value helpers used by the plugin's queries. */
function esc_sql( $data ) {
	if ( is_array( $data ) ) {
		return array_map( 'esc_sql', $data );
	}
	return addslashes( (string) $data );
}
function sanitize_sql_orderby( $orderby ) {
	// Mirrors WP: allows "col", "col ASC/DESC", comma separated lists, or RAND().
	if ( preg_match( '/^\s*(([a-z0-9_]+|`[a-z0-9_]+`)(\s+(ASC|DESC))?\s*(,\s*|$))+$/i', (string) $orderby )
		|| preg_match( '/^\s*RAND\(\s*\)\s*$/i', (string) $orderby ) ) {
		return $orderby;
	}
	return false;
}

/* Additions for the 1.2.0 hardening pass. */
function wp_cache_delete( $key, $group = '' ) { return true; }
function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	if ( array_key_exists( $name, $GLOBALS['wp_options'] ) ) {
		return false;
	}
	$GLOBALS['wp_options'][ $name ] = $value;
	return true;
}

class WP_Http {
	/** Mirrors WP core's relative reference resolver closely enough to test with. */
	public static function make_absolute_url( $maybe_relative_url, $url ) {
		if ( '' === trim( (string) $url ) ) {
			return $maybe_relative_url;
		}
		$parsed = parse_url( $maybe_relative_url );
		if ( ! $parsed ) {
			return $url;
		}
		if ( isset( $parsed['scheme'] ) ) {
			return $maybe_relative_url;
		}
		$base = parse_url( $url );
		if ( ! isset( $base['host'] ) ) {
			return $maybe_relative_url;
		}
		if ( ! isset( $base['path'] ) ) {
			$base['path'] = '/';
		}
		if ( 0 === strpos( $maybe_relative_url, '//' ) ) {
			return $base['scheme'] . ':' . $maybe_relative_url;
		}
		if ( isset( $maybe_relative_url[0] ) && '/' === $maybe_relative_url[0] ) {
			$path = $maybe_relative_url;
		} else {
			$path = dirname( $base['path'] );
			$path = rtrim( $path, '/' ) . '/' . ltrim( $maybe_relative_url, '/' );
		}
		// Collapse . and .. segments.
		$segments = array();
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '.' === $segment || '' === $segment ) {
				continue;
			}
			if ( '..' === $segment ) {
				array_pop( $segments );
				continue;
			}
			$segments[] = $segment;
		}
		$absolute = '/' . implode( '/', $segments );
		if ( '/' !== substr( $path, -1 ) && '/' === substr( $absolute, -1 ) ) {
			$absolute = rtrim( $absolute, '/' );
		}
		if ( '/' === substr( $path, -1 ) && '/' !== substr( $absolute, -1 ) ) {
			$absolute .= '/';
		}
		$port = isset( $base['port'] ) ? ':' . $base['port'] : '';
		return $base['scheme'] . '://' . $base['host'] . $port . $absolute;
	}
}

/*
 * The suites use the reserved example domains, which do not resolve. Trust them
 * so link checking under test does not depend on live DNS. The SSRF suite
 * clears this list before it runs.
 */
$GLOBALS['lwblc_trusted_hosts'] = array( '.example.com', '.example.test', 'example.com', 'example.test' );
add_filter(
	'lwblc_trusted_hosts',
	function ( $hosts ) {
		return array_merge( (array) $hosts, (array) $GLOBALS['lwblc_trusted_hosts'] );
	}
);
