<?php
/**
 * Read only. Website numbers for the monthly sponsor report (sponsor-report.py sends this file over ssh, on stdin):
 *   wp eval-file - month=2027-01 [sponsor=ID]
 * Prints one line "SPONSORREPORT {json}": per sponsor running in that month: name, package, dates, targets, and the
 * month's + last month's counts (inc/ads.php metrics). Writes nothing.
 */
$A = array();
foreach ( $args ?? array() as $a ) { // wp eval-file passes "k=v" words as $args
	$p = explode( '=', $a, 2 );
	$A[ $p[0] ] = $p[1] ?? '';
}
if ( ! function_exists( 'hhv_ad' ) ) {
	echo "SPONSORREPORT {\"error\":\"Sponsored Listings (theme 0.2.62+) is not on this site.\"}\n";
	return;
}
$month = preg_match( '/^\d{4}-\d{2}$/', $A['month'] ?? '' ) ? $A['month'] : wp_date( 'Y-m', strtotime( 'first day of last month' ) );
$from  = $month . '-01';
$to    = gmdate( 'Y-m-t', strtotime( $from ) );
$pfrom = gmdate( 'Y-m-01', strtotime( $from . ' -1 month' ) );
$pto   = gmdate( 'Y-m-t', strtotime( $pfrom ) );
$today = hhv_ad_day();
$only  = absint( $A['sponsor'] ?? 0 );
$out   = array( 'month' => $month, 'from' => $from, 'to' => $to, 'prev_from' => $pfrom, 'prev_to' => $pto, 'today' => $today, 'sponsors' => array() );
foreach ( get_posts( array( 'post_type' => HHV_AD_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => 200, 'no_found_rows' => true ) ) as $p ) {
	$a = hhv_ad( $p );
	if ( ! $a || ( $only && $only !== $a['id'] ) ) {
		continue;
	}
	if ( ! $only && ( ! $a['start'] || ! $a['end'] || $a['end'] < $from || $a['start'] > $to ) ) {
		continue; // not running that month
	}
	$out['sponsors'][] = array(
		'id'      => $a['id'],
		'slug'    => $p->post_name,
		'name'    => $a['name'],
		'headline'=> $a['headline'],
		'package' => $a['package'],
		'start'   => $a['start'],
		'end'     => $a['end'],
		'paused'  => $a['paused'],
		'targets' => array_map( fn( $t ) => get_the_title( $t ), $a['targets'] ),
		'this'    => hhv_ad_totals( $a['id'], $from, min( $to, $today ) ),
		'last'    => hhv_ad_totals( $a['id'], $pfrom, $pto ),
	);
}
echo 'SPONSORREPORT ' . wp_json_encode( $out ) . "\n";
