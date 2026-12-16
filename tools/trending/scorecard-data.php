<?php
/**
 * READ ONLY. Numbers for the weekly 7-7-7 scorecard (scorecard.py runs this over ssh on live).
 * wp eval-file - list=YYYY-MM-DD ids=1,2,.. [prev=YYYY-MM-DD previds=1,2,..] < scorecard-data.php
 * Week = the list's Tuesday to the Monday after (7 days, Las Vegas dates). Counts only: no IPs, no names.
 */
global $wpdb;
$A = array(); foreach ( $args ?? array() as $a ) { $p = explode( '=', $a, 2 ); $A[ $p[0] ] = $p[1] ?? ''; }
$ids  = array_filter( array_map( 'intval', explode( ',', (string) ( $A['ids'] ?? '' ) ) ) );
$pids = array_filter( array_map( 'intval', explode( ',', (string) ( $A['previds'] ?? '' ) ) ) );
$win  = fn( $d ) => array( $d, wp_date( 'Y-m-d', strtotime( $d . ' 12:00 +6 days' ) ) );
$S = $wpdb->prefix . 'hhv_stats'; $V = $wpdb->prefix . 'hhv_votes'; $P = $wpdb->prefix . 'hhv_page_stats';
$has_p = (bool) $wpdb->get_var( "SHOW TABLES LIKE '$P'" );

$week = function ( $list, $ids ) use ( $wpdb, $S, $V, $P, $has_p, $win ) {
	if ( ! $list ) return null;
	list( $a, $b ) = $win( $list );
	$o = array( 'list' => $list, 'from' => $a, 'to' => $b, 'visits' => null, 'strip_clicks' => null, 'tracking_since' => null );
	if ( $has_p ) {
		$o['tracking_since'] = $wpdb->get_var( "SELECT MIN(day) FROM $P" );
		$o['visits'] = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT page, source, SUM(n) n FROM $P WHERE metric = 'view' AND day BETWEEN %s AND %s GROUP BY page, source", $a, $b ) ) as $r ) $o['visits'][ $r->page ][ $r->source ] = (int) $r->n;
		$o['strip_clicks'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(n) FROM $P WHERE metric = 'strip_click' AND day BETWEEN %s AND %s", $a, $b ) );
	}
	$o['site_votes'] = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT listing_id, COUNT(*) n FROM $V WHERE list = %s GROUP BY listing_id", $list ) ) as $r ) $o['site_votes'][ (int) $r->listing_id ] = (int) $r->n;
	$o['site_voters'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT voter) FROM $V WHERE list = %s", $list ) );
	$o['credits']     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $V WHERE list = %s AND credit <> ''", $list ) );
	$o['events'] = array_fill_keys( array( 'share_tap', 'share', 'download', 'copy_link', 'follow' ), 0 );
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT metric, SUM(n) n FROM $S WHERE day BETWEEN %s AND %s AND metric IN ('share_tap','share','download','copy_link','follow') GROUP BY metric", $a, $b ) ) as $r ) $o['events'][ $r->metric ] = (int) $r->n;
	$o['venues'] = array();
	foreach ( $ids as $n => $id ) {
		$m = array_fill_keys( array( 'click_website', 'click_instagram', 'click_reservations', 'click_phone', 'click_directions', 'page_view' ), 0 );
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT metric, SUM(n) n FROM $S WHERE listing_id = %d AND day BETWEEN %s AND %s GROUP BY metric", $id, $a, $b ) ) as $r ) if ( isset( $m[ $r->metric ] ) ) $m[ $r->metric ] = (int) $r->n;
		$o['venues'][] = array( 'rank' => $n + 1, 'id' => $id, 'name' => hhv_venue_name( html_entity_decode( get_the_title( $id ), ENT_QUOTES ) ), 'url' => get_permalink( $id ) ) + $m;
	}
	return $o;
};
$post = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'tag' => 'top-7-trending', 'numberposts' => 1, 'date_query' => array( array( 'after' => $A['list'] . ' 00:00', 'before' => $win( $A['list'] )[1] . ' 23:59', 'inclusive' => true ) ) ) );
$best = get_page_by_path( 'best-las-vegas-happy-hours' );
echo 'SCORECARD ' . wp_json_encode( array(
	'today' => wp_date( 'Y-m-d' ),
	'urls'  => array( 'trending' => hhv_trending_url(), 'best' => $best && 'publish' === $best->post_status ? get_permalink( $best ) : '', 'post' => $post ? get_permalink( $post[0] ) : '' ),
	'this'  => $week( $A['list'], $ids ),
	'last'  => $week( $A['prev'] ?? '', $pids ),
) ) . "\n";
