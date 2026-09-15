<?php
/**
 * SSRF protection suite.
 */

require dirname( __DIR__ ) . '/bootstrap.php';

// This suite must see the guard's real verdicts, so nothing is trusted here.
$GLOBALS['lwblc_trusted_hosts'] = array();

require_once dirname( __DIR__, 2 ) . '/lightweight-broken-link-checker.php';

use LWBLC\Checker;
use LWBLC\Database;
use LWBLC\Url_Guard;

LWBLC\Plugin::instance()->boot();

$fails = 0;
function ok( $cond, $label ) {
	global $fails;
	echo ( $cond ? 'PASS  ' : 'FAIL  ' ) . $label . "\n";
	if ( ! $cond ) {
		$fails++;
	}
}

/** Asserts a URL is refused, optionally with a specific error code. */
function blocked( $url, $label, $expected_code = '' ) {
	$result = Url_Guard::validate( $url );
	$is_error = is_wp_error( $result );
	if ( $is_error && '' !== $expected_code ) {
		$is_error = $result->get_error_code() === $expected_code;
	}
	ok( $is_error, $label . ' (' . $url . ')' );
}

/** Asserts a URL is accepted. */
function allowed( $url, $label ) {
	$result = Url_Guard::validate( $url );
	ok( ! is_wp_error( $result ), $label . ' (' . $url . ( is_wp_error( $result ) ? ' -> ' . $result->get_error_code() : '' ) . ')' );
}

/* --- Schemes ----------------------------------------------------------- */

blocked( 'ftp://files.example.org/a.zip', 'ftp refused', 'lwblc_unsupported_scheme' );
blocked( 'file:///etc/passwd', 'file:// refused', 'lwblc_unsupported_scheme' );
blocked( 'gopher://example.org/', 'gopher refused', 'lwblc_unsupported_scheme' );
blocked( 'dict://127.0.0.1:11211/', 'dict refused', 'lwblc_unsupported_scheme' );
blocked( 'javascript:alert(1)', 'javascript refused' );
blocked( 'redis://127.0.0.1:6379/', 'redis refused', 'lwblc_unsupported_scheme' );

/* --- Credentials and ports --------------------------------------------- */

blocked( 'http://user:pass@93.184.216.34/', 'credentials refused', 'lwblc_blocked_host' );
blocked( 'http://93.184.216.34:22/', 'ssh port refused', 'lwblc_blocked_port' );
blocked( 'http://93.184.216.34:3306/', 'mysql port refused', 'lwblc_blocked_port' );
blocked( 'http://93.184.216.34:6379/', 'redis port refused', 'lwblc_blocked_port' );
allowed( 'http://93.184.216.34/', 'plain http on port 80 allowed' );
allowed( 'https://93.184.216.34/', 'https on port 443 allowed' );
allowed( 'https://93.184.216.34:443/x', 'explicit 443 allowed' );

/* --- Loopback and localhost -------------------------------------------- */

blocked( 'http://localhost/', 'localhost refused', 'lwblc_blocked_host' );
blocked( 'http://LOCALHOST/wp-admin/', 'localhost is case insensitive', 'lwblc_blocked_host' );
blocked( 'http://localhost./', 'trailing dot does not evade', 'lwblc_blocked_host' );
blocked( 'http://127.0.0.1/', 'IPv4 loopback refused', 'lwblc_blocked_ip' );
blocked( 'http://127.1.2.3/', 'whole 127/8 refused', 'lwblc_blocked_ip' );
blocked( 'http://[::1]/', 'IPv6 loopback refused', 'lwblc_blocked_ip' );
blocked( 'http://[0:0:0:0:0:0:0:1]/', 'expanded IPv6 loopback refused', 'lwblc_blocked_ip' );

/* --- Private and reserved IPv4 ----------------------------------------- */

foreach ( array(
	'10.0.0.1'        => 'private 10/8',
	'172.16.5.4'      => 'private 172.16/12',
	'172.31.255.254'  => 'top of 172.16/12',
	'192.168.1.1'     => 'private 192.168/16',
	'169.254.169.254' => 'link local metadata address',
	'100.64.0.1'      => 'carrier grade NAT',
	'0.0.0.0'         => 'unspecified',
	'224.0.0.1'       => 'multicast',
	'240.0.0.1'       => 'reserved',
	'255.255.255.255' => 'broadcast',
	'192.0.2.5'       => 'documentation range',
	'198.18.0.1'      => 'benchmarking range',
) as $ip => $label ) {
	blocked( 'http://' . $ip . '/', $label . ' refused', 'lwblc_blocked_ip' );
}

// Just outside the private ranges, so the rules are not over-broad.
allowed( 'http://172.32.0.1/', 'address just above 172.16/12 allowed' );
allowed( 'http://11.0.0.1/', 'address just above 10/8 allowed' );
allowed( 'http://192.169.0.1/', 'address just above 192.168/16 allowed' );

/* --- Private and reserved IPv6 ----------------------------------------- */

foreach ( array(
	'fe80::1'              => 'link local',
	'fc00::1'              => 'unique local',
	'fd12:3456:789a::1'    => 'unique local under fd00::/8',
	'ff02::1'              => 'multicast',
	'::'                   => 'unspecified',
	'2001:db8::1'          => 'documentation range',
	'::ffff:127.0.0.1'     => 'IPv4 mapped loopback',
	'::ffff:192.168.0.1'   => 'IPv4 mapped private address',
	'64:ff9b::7f00:1'      => 'NAT64 wrapped loopback',
	'2002:7f00:0001::'     => '6to4 wrapped loopback',
	'2002:c0a8:0001::'     => '6to4 wrapped private address',
) as $ip => $label ) {
	blocked( 'http://[' . $ip . ']/', $label . ' refused', 'lwblc_blocked_ip' );
}

allowed( 'http://[2606:2800:220:1:248:1893:25c8:1946]/', 'public IPv6 address allowed' );

/* --- Internal host names ------------------------------------------------ */

foreach ( array( 'intranet', 'db', 'router.local', 'files.internal', 'host.lan', 'app.corp', 'box.home.arpa', 'thing.localhost' ) as $host ) {
	blocked( 'http://' . $host . '/', 'internal host name refused', 'lwblc_blocked_host' );
}

/* --- Obfuscated addresses ---------------------------------------------- */

blocked( 'http://2130706433/', 'decimal encoded loopback refused' );
blocked( 'http://0x7f000001/', 'hex encoded loopback refused' );
blocked( 'http://017700000001/', 'octal encoded loopback refused' );

/* --- Malformed --------------------------------------------------------- */

blocked( '', 'empty URL refused', 'lwblc_invalid_url' );
blocked( 'http://', 'schemeless host refused', 'lwblc_invalid_url' );
blocked( 'https://example.com/' . str_repeat( 'a', 2100 ), 'over-long URL refused', 'lwblc_invalid_url' );

/* --- CIDR helper -------------------------------------------------------- */

ok( Url_Guard::in_range( '10.1.2.3', '10.0.0.0/8' ), 'in_range matches inside a v4 range' );
ok( ! Url_Guard::in_range( '11.1.2.3', '10.0.0.0/8' ), 'in_range rejects outside a v4 range' );
ok( Url_Guard::in_range( 'fe80::abcd', 'fe80::/10' ), 'in_range matches inside a v6 range' );
ok( ! Url_Guard::in_range( '2606:2800::1', 'fe80::/10' ), 'in_range rejects outside a v6 range' );
ok( Url_Guard::in_range( '172.31.255.255', '172.16.0.0/12' ), 'in_range handles a 12 bit mask' );
ok( ! Url_Guard::in_range( '172.32.0.0', '172.16.0.0/12' ), 'in_range stops at the end of a 12 bit mask' );

/* --- Trusted host escape hatch ------------------------------------------ */

$GLOBALS['lwblc_trusted_hosts'] = array( 'staging.example.net' );
allowed( 'http://staging.example.net/', 'an explicitly trusted host is allowed' );
blocked( 'http://other.example.net/', 'trust does not leak to other hosts' );

$GLOBALS['lwblc_trusted_hosts'] = array( '.internal.example.net' );
allowed( 'http://a.internal.example.net/', 'a trusted suffix covers subdomains' );
blocked( 'http://a.notinternal.example.net/', 'a trusted suffix does not match a different domain' );
$GLOBALS['lwblc_trusted_hosts'] = array();

/* --- The checker refuses to send --------------------------------------- */

$GLOBALS['http_queue'] = array( 200 );
$GLOBALS['http_log']   = array();
$result                = Checker::request( 'http://169.254.169.254/latest/meta-data/' );

ok( 'blocked' === $result['reason'], 'metadata address reports the blocked reason' );
ok( 0 === $result['code'], 'blocked request has no HTTP code' );
ok( empty( $GLOBALS['http_log'] ), 'no request is sent for a blocked address' );

$GLOBALS['http_queue'] = array( 200 );
$GLOBALS['http_log']   = array();
$result                = Checker::request( 'ftp://example.org/x' );
ok( 'unsupported_scheme' === $result['reason'], 'unsupported scheme reported' );
ok( empty( $GLOBALS['http_log'] ), 'no request is sent for an unsupported scheme' );

/* --- A blocked link is skipped, not marked broken ---------------------- */

global $wpdb;

$link = array(
	'id'         => 5,
	'link_url'   => 'http://192.168.1.1/admin',
	'status'     => 'pending',
	'fail_count' => 2,
	'http_code'  => 0,
);

$wpdb->queries         = array();
$GLOBALS['http_queue'] = array( 200 );
$outcome               = Checker::check_link( $link );

ok( Database::STATUS_SKIPPED === $outcome['status'], 'a blocked link is skipped, not broken' );
ok( 0 === $outcome['fail_count'], 'a blocked link does not advance the failure counter' );
ok( 'blocked' === $outcome['reason'], 'the reason is recorded' );
$update = end( $wpdb->queries );
ok( strpos( $update, '"status":"skipped"' ) !== false, 'skipped status written to the row' );
ok( strpos( $update, '"status_reason":"blocked"' ) !== false, 'reason written to the row' );

/* --- Redirects are never followed --------------------------------------- */

$GLOBALS['lwblc_trusted_hosts'] = array( '.example.com' );
$GLOBALS['http_queue']          = array( 301 );
$GLOBALS['http_log']            = array();
$result                         = Checker::request( 'https://good.example.com/moved' );

ok( 301 === $result['code'], 'a redirect is reported as a redirect' );
ok( 'redirect' === $result['reason'], 'redirect reason recorded' );
ok( 1 === count( $GLOBALS['http_log'] ), 'a redirect costs exactly one request' );
ok( 0 === $GLOBALS['http_log'][0]['args']['redirection'], 'the HTTP client is told not to follow redirects' );
ok( ! empty( $GLOBALS['http_log'][0]['args']['lwblc'] ), 'our requests are marked for the transport hook' );

// A filter must not be able to switch redirect following back on.
add_filter(
	'lwblc_request_args',
	function ( $args ) {
		$args['redirection'] = 10;
		return $args;
	}
);
$GLOBALS['http_queue'] = array( 301 );
$GLOBALS['http_log']   = array();
Checker::request( 'https://good.example.com/moved' );
ok( 0 === $GLOBALS['http_log'][0]['args']['redirection'], 'a filter cannot re-enable redirect following' );
$GLOBALS['wp_hooks']['lwblc_request_args'] = array();

ok( has_action( 'http_api_curl' ), 'the transport hardening hook is registered' );

echo $fails ? "\n{$fails} FAILURE(S)\n" : "\nAll SSRF checks passed\n";
exit( $fails ? 1 : 0 );
