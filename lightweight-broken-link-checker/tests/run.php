<?php
/**
 * Test runner.
 *
 * Runs the unit suites by default, which need nothing but PHP. Pass
 * `integration` to also run the suites that require a WordPress install, a
 * database and the fixture server.
 *
 * Usage:
 *   php tests/run.php
 *   php tests/run.php integration
 *   php tests/run.php all
 *
 * @package LWBLC
 */

$which = isset( $argv[1] ) ? $argv[1] : 'unit';
$groups = array();

if ( in_array( $which, array( 'unit', 'all' ), true ) ) {
	$groups['unit'] = glob( __DIR__ . '/unit/*.php' );
}

if ( in_array( $which, array( 'integration', 'all' ), true ) ) {
	$groups['integration'] = glob( __DIR__ . '/integration/*.php' );
}

if ( empty( $groups ) ) {
	fwrite( STDERR, "Unknown group '{$which}'. Use unit, integration or all.\n" );
	exit( 1 );
}

$total_passed = 0;
$total_failed = 0;
$failed_files = array();

foreach ( $groups as $group => $files ) {
	echo "\n=== {$group} ===\n";

	sort( $files );

	foreach ( $files as $file ) {
		$name = basename( $file, '.php' );

		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $output, $status );

		$text   = implode( "\n", $output );
		$passed = substr_count( $text, "\nPASS  " ) + ( 0 === strpos( $text, 'PASS  ' ) ? 1 : 0 );
		$failed = substr_count( $text, "\nFAIL  " ) + ( 0 === strpos( $text, 'FAIL  ' ) ? 1 : 0 );

		$total_passed += $passed;
		$total_failed += $failed;

		if ( 0 === $status && 0 === $failed ) {
			printf( "  %-28s %3d passed\n", $name, $passed );
		} else {
			$failed_files[] = $group . '/' . $name;
			printf( "  %-28s %3d passed, %d FAILED\n", $name, $passed, $failed );

			foreach ( $output as $line ) {
				if ( 0 === strpos( $line, 'FAIL  ' ) || false !== stripos( $line, 'fatal error' ) ) {
					echo '      ' . $line . "\n";
				}
			}

			if ( 0 !== $status && 0 === $failed ) {
				echo '      exited with status ' . $status . "\n";
				echo '      ' . implode( "\n      ", array_slice( $output, -5 ) ) . "\n";
			}
		}

		$output = array();
	}
}

echo "\n";
echo $total_failed || $failed_files
	? sprintf( "%d passed, %d failed in: %s\n", $total_passed, $total_failed, implode( ', ', $failed_files ) )
	: sprintf( "%d assertions passed.\n", $total_passed );

exit( $failed_files ? 1 : 0 );
