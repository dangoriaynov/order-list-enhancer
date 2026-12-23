<?php
// Standalone test for ORDELIST_Phone; test-normalize-js.cjs runs the same cases on the script's copy.
define( 'ABSPATH', true );
require __DIR__ . '/../../includes/class-ordelist-phone.php';

$fails = 0;
foreach ( json_decode( file_get_contents( __DIR__ . '/normalize-cases.json' ), true ) as $case => list( $raw, $cc, $want ) ) {
	$got = ORDELIST_Phone::normalize( $raw, $cc );
	echo ( $got === $want ? 'ok   - ' : 'FAIL - ' ) . "$case: '$raw' -> '$got'\n";
	$fails += (int) ( $got !== $want );
}
echo $fails ? "\n$fails FAILED\n" : "\nALL PASS\n";
exit( $fails ? 1 : 0 );
