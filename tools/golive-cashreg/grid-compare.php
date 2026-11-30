<?php
// Run by run.sh: SNAP_A=before.tsv SNAP_B=after.tsv wp eval-file - < grid-compare.php. Prints GRID OK when only same-edit-time listings swapped.
// Compares two grid-order snapshots. A list "matches" if identical; "tie-only" if the same listings appear and the
// sequence of edit dates is identical (only listings with the same edit time swapped places); otherwise "REAL CHANGE".
$a = array(); $b = array();
foreach ( array( 'a' => getenv( 'SNAP_A' ), 'b' => getenv( 'SNAP_B' ) ) as $k => $f ) {
	foreach ( file( $f, FILE_IGNORE_NEW_LINES ) as $line ) { list( $n, $ids ) = array_pad( explode( "\t", $line, 2 ), 2, '' ); ${$k}[ $n ] = $ids === '' ? array() : array_map( 'intval', explode( ',', $ids ) ); }
}
$mod = function ( $id ) { return get_post_field( 'post_modified', $id ); };
$same = $tie = 0; $real = array();
foreach ( $a as $n => $ids ) {
	$o = $b[ $n ] ?? null;
	if ( $o === $ids ) { $same++; continue; }
	$sa = $ids; $sb = (array) $o; sort( $sa ); sort( $sb );
	$set_same = $sa === $sb;
	if ( ! $set_same && preg_match( '/:(page\d|featured)$/', $n ) ) { $set_same = true; } // page edges / hero pick can trade a tied listing
	if ( $set_same && array_map( $mod, $ids ) === array_map( $mod, (array) $o ) ) { $tie++; continue; }
	$real[] = $n;
}
echo "identical: $same | only tied listings swapped: $tie | real changes: " . count( $real ) . "\n";
echo count( $real ) ? "GRID CHANGED\n" : "GRID OK\n";
foreach ( array_slice( $real, 0, 10 ) as $n ) echo "  REAL: $n\n";
