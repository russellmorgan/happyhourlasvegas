<?php
/**
 * Compare two site fingerprints (site-fingerprint.php): php site-compare.php staging.tsv live.tsv
 * Prints every listing/page/post field that differs, grouped per item, with both edit dates, then
 * "SITES MATCH" or "SITES DIFFER: N field(s) on M item(s)". Fields that exist on only one site because the
 * cash register adds them (GeoDirectory columns package_id, expire_date, claimed) are ignored.
 */
$ignore_fields = array( 'gd:package_id', 'gd:expire_date', 'gd:claimed' );
$load = function ( $file ) {
	$out = array();
	foreach ( file( $file, FILE_IGNORE_NEW_LINES ) as $line ) {
		$c = explode( "\t", $line );
		if ( count( $c ) < 6 ) { continue; }
		$out[ $c[0] . ' ' . $c[1] ][ $c[2] ] = array( $c[3], $c[4], $c[5] );
	}
	return $out;
};
$a = $load( $argv[1] ); // staging
$b = $load( $argv[2] ); // live
$fields = 0; $items = array();
foreach ( array_unique( array_merge( array_keys( $a ), array_keys( $b ) ) ) as $item ) {
	$fa = $a[ $item ] ?? array(); $fb = $b[ $item ] ?? array();
	if ( ! $fa || ! $fb ) {
		$t = ( $fa ? reset( $fa ) : reset( $fb ) )[2];
		$items[ $item ] = sprintf( '%s "%s": only on %s', $item, $t, $fa ? 'STAGING' : 'LIVE' );
		$fields++;
		continue;
	}
	$diff = array();
	foreach ( array_unique( array_merge( array_keys( $fa ), array_keys( $fb ) ) ) as $f ) {
		if ( in_array( $f, $ignore_fields, true ) ) { continue; }
		if ( ! isset( $fa[ $f ] ) || ! isset( $fb[ $f ] ) || $fa[ $f ][0] !== $fb[ $f ][0] ) {
			$diff[] = $f . ( ! isset( $fa[ $f ] ) ? ' (only live)' : ( ! isset( $fb[ $f ] ) ? ' (only staging)' : '' ) );
		}
	}
	if ( $diff ) {
		$s = reset( $fa ); $l = reset( $fb );
		$newer = $s[1] > $l[1] ? 'staging newer' : ( $s[1] < $l[1] ? 'live newer' : 'same edit date' );
		$items[ $item ] = sprintf( '%s "%s" (%s; staging %s, live %s): %s', $item, $s[2], $newer, $s[1], $l[1], implode( ', ', $diff ) );
		$fields += count( $diff );
	}
}
foreach ( $items as $line ) { echo '  ', $line, "\n"; }
echo $items ? 'SITES DIFFER: ' . $fields . ' field(s) on ' . count( $items ) . " item(s)\n" : "SITES MATCH\n";
