<?php
/**
 * Top 7 Trending Happy Hours: weekly ranking (process: ~/hhv/TRENDING-HOW.md).
 * wp eval-file - this=YYYY-MM-DD:YYYY-MM-DD last=YYYY-MM-DD:YYYY-MM-DD gsc=/path/gsc.csv [exclude=1,2,3] [backups=5] [deals=/path/deals.csv] [save=PAGE_ID] [practice] < trending-rank.php
 * The 7 signals (Andrew, Dec 15, step 4 model): 1 page views, 2 card clicks around the site (card views fold in at a low
 * weight), 3 Google searches (Search Console clicks), 4 website clicks, 5 Instagram clicks, 6 reservation, phone and
 * directions clicks, 7 shares (listing page Share button "share_listing" + Trending page "Share to your Story" "share",
 * "download", "copy_link"). Votes are NOT a ranking signal: they crown the week's ONE winner, Best Las Vegas Happy Hour of
 * the week (trending-top3.php, Tuesday).
 * exclude= : last week's 7 + the winners of the last 3 weeks (winners.csv), plus the listings Andrew chose for the newsletter.
 * Card note (saved with save=; Andrew, Dec 15 night): last week had at least 10 page views -> "Trending: 3X more views"
 * (page views a day this week / last week, whole number from 2X, one decimal below); fewer than 10 last week ->
 * "Trending: new this week". Rare case, 10+ last week but views not up: "Trending: 2X more interest" (combined score).
 * deals.csv: listing_id,deal (the hand written deal line in house style; the same line goes on the page, the post and the
 * social CSV). Picks without one get the automatic line and the flag "needs a hand written deal line".
 * Read only unless save=PAGE_ID: then the result goes into that page's meta hhv_trending (the Trending page reads it).
 * gsc.csv (from trending_gsc.py): first line "#days,THIS_DAYS,LAST_DAYS", then slug,clicks_this,clicks_last.
 */
global $wpdb;
$A = array();
foreach ( $args ?? array() as $a ) { $p = explode( '=', $a, 2 ); $A[ $p[0] ] = $p[1] ?? true; }
list( $t0, $t1 ) = explode( ':', $A['this'] );
list( $l0, $l1 ) = explode( ':', $A['last'] );
$exclude = array_filter( array_map( 'intval', explode( ',', (string) ( $A['exclude'] ?? '' ) ) ) );
$deals = array();
if ( ! empty( $A['deals'] ) ) foreach ( file( $A['deals'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) { $c = str_getcsv( $line ); if ( is_numeric( $c[0] ) && '' !== trim( $c[1] ?? '' ) ) $deals[ (int) $c[0] ] = trim( $c[1] ); }

/* Weights (Andrew, Dec 9): Google + outbound clicks highest, page views + card clicks next, card views lowest. */
const W = array( 'google' => 5, 'click_website' => 5, 'click_instagram' => 5, 'click_reservations' => 5, 'click_phone' => 5, 'click_directions' => 5,
	'share_listing' => 5, 'share' => 5, 'download' => 5, 'copy_link' => 5, 'page_view' => 1, 'card_click' => 1, 'card_view' => 0.05 );
const FLOOR = 2.0;   // added to both weeks (interest a day), so tiny numbers can't win
const MIN   = 3.0;   // interest a day needed this week to qualify
const NEW_DAYS = 14; // published within 14 days of the week's end = "New this week", not ranked
const PER_SPOT = 2;  // max listings from the same casino or sub-area
const AREAS = 3;     // the 7 must cover at least 3 different areas

$S = $wpdb->prefix . 'hhv_stats';
$stat_days = function ( $a, $b ) use ( $wpdb, $S ) { return max( 1, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT day) FROM $S WHERE day BETWEEN %s AND %s", $a, $b ) ) ); };
$sum = function ( $a, $b ) use ( $wpdb, $S ) { $o = array(); foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT listing_id id, metric, SUM(n) n FROM $S WHERE day BETWEEN %s AND %s GROUP BY listing_id, metric", $a, $b ) ) as $r ) $o[ (int) $r->id ][ $r->metric ] = (int) $r->n; return $o; };
$cur = $sum( $t0, $t1 ); $prev = $sum( $l0, $l1 ); $dc = $stat_days( $t0, $t1 ); $dl = $stat_days( $l0, $l1 );

$g = array(); $gdc = 7; $gdl = 7;
foreach ( file( $A['gsc'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $i => $line ) {
	$c = str_getcsv( $line );
	if ( 0 === $i && '#days' === $c[0] ) { $gdc = max( 1, (int) $c[1] ); $gdl = max( 1, (int) $c[2] ); continue; }
	if ( 'slug' === $c[0] ) continue;
	$g[ $c[0] ] = array( (int) $c[1], (int) $c[2] );
}
$score = function ( $m, $days, $gc, $gdays ) { $s = 0; foreach ( W as $k => $w ) if ( 'google' !== $k ) $s += $w * ( $m[ $k ] ?? 0 ); return $s / $days + W['google'] * $gc / $gdays; };

$DT = $wpdb->prefix . 'geodir_gd_place_detail';
$rows = $wpdb->get_results( "SELECT p.ID, p.post_title, p.post_name, p.post_date, p.post_modified, d.package_id, d.instagram, d.business_hours, d.hh_menu_link FROM {$wpdb->posts} p JOIN $DT d ON d.post_id=p.ID WHERE p.post_type='gd_place' AND p.post_status='publish'" );
$end = strtotime( $t1 . ' 23:59:59' );
$all = array(); $new = array(); $out = array();
foreach ( $rows as $r ) {
	$id = (int) $r->ID;
	$gs = $g[ $r->post_name ] ?? array( 0, 0 );
	$tw = $score( $cur[ $id ] ?? array(), $dc, $gs[0], $gdc );
	$lw = $score( $prev[ $id ] ?? array(), $dl, $gs[1], $gdl );
	$base = $tw;
	$why = hhv_is_paused( $id ) ? 'paused' : ( ( '1' === (string) get_post_meta( $id, 'hhv_paid', true ) || 2 === (int) $r->package_id ) ? 'paid' : ( in_array( $id, $exclude, true ) ? 'recent pick' : '' ) );
	$spot = $area = null;
	foreach ( wp_get_post_terms( $id, 'gd_placecategory' ) as $t ) { if ( (int) $t->term_id === hhv_no_happy_hour_term() ) continue; if ( $t->parent ) $spot = $spot ?: $t; else $area = $area ?: $t; }
	if ( $spot && ! $area ) $area = get_term( $spot->parent, 'gd_placecategory' );
	$x = array( 'id' => $id, 'name' => hhv_venue_name( html_entity_decode( $r->post_title, ENT_QUOTES ) ), 'url' => get_permalink( $id ),
		'spot' => $spot ? html_entity_decode( $spot->name ) : '', 'area' => $area ? html_entity_decode( $area->name ) : '',
		'this' => round( $tw, 2 ), 'last' => round( $lw, 2 ), 'growth' => round( ( $tw + FLOOR ) / ( $lw + FLOOR ), 2 ),
		'raw_this' => ( $cur[ $id ] ?? array() ) + array( 'google' => $gs[0] ), 'raw_last' => ( $prev[ $id ] ?? array() ) + array( 'google' => $gs[1] ), 'why' => $why );
	if ( $why ) { if ( $base >= MIN ) $out[] = $x; continue; }
	if ( strtotime( $r->post_date ) > $end - NEW_DAYS * DAY_IN_SECONDS ) { $x['published'] = substr( $r->post_date, 0, 10 ); if ( $base >= MIN ) $new[] = $x; continue; }
	if ( $base >= MIN ) $all[] = $x;
}
usort( $all, fn( $a, $b ) => $b['growth'] <=> $a['growth'] );
usort( $new, fn( $a, $b ) => $b['this'] <=> $a['this'] );

/* Variety: max PER_SPOT per casino/sub-area, then make sure the 7 cover AREAS different areas. */
$key = fn( $x ) => $x['spot'] ?: $x['area'];
$pick = array(); $cnt = array();
foreach ( $all as $x ) { if ( count( $pick ) >= 7 ) break; if ( ( $cnt[ $key( $x ) ] ?? 0 ) >= PER_SPOT ) continue; $pick[] = $x; $cnt[ $key( $x ) ] = ( $cnt[ $key( $x ) ] ?? 0 ) + 1; }
$swaps = array();
while ( count( array_unique( array_column( $pick, 'area' ) ) ) < AREAS ) {
	$have = array_count_values( array_column( $pick, 'area' ) );
	$in = null; foreach ( $all as $x ) if ( ! isset( $have[ $x['area'] ] ) ) { $in = $x; break; }
	if ( ! $in ) break;
	for ( $i = count( $pick ) - 1; $i >= 0; $i-- ) if ( $have[ $pick[ $i ]['area'] ] > 1 ) { $swaps[] = $pick[ $i ]['name'] . ' -> ' . $in['name'] . ' (' . $in['area'] . ')'; array_splice( $pick, $i, 1 ); break; }
	$pick[] = $in;
	usort( $pick, fn( $a, $b ) => $b['growth'] <=> $a['growth'] );
}
$ids = array_column( $pick, 'id' );
$back = array(); foreach ( $all as $x ) { if ( count( $back ) >= (int) ( $A['backups'] ?? 5 ) ) break; if ( ! in_array( $x['id'], $ids, true ) ) $back[] = $x; }

/* Details for the picks, backups and new listings: deal, hours, flags, Instagram, best photo. */
$detail = function ( &$x ) use ( $wpdb, $DT, $deals ) {
	$v = hhv_venue( $x['id'] ); $d = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $DT WHERE post_id=%d", $x['id'] ), ARRAY_A );
	$x['deal'] = $v['deal']; $x['hours'] = hhv_hours_summary( $v ); $x['take'] = $v['take'];
	$x['fact'] = get_post_meta( $x['id'], 'hhv_fact_status', true ) ?: 'not set'; $x['last_checked'] = get_post_meta( $x['id'], 'hhv_last_verified', true );
	$x['menu_link'] = trim( (string) $d['hh_menu_link'] ) ? 'yes' : 'no';
	$ig = trim( (string) $d['instagram'] ); $x['instagram'] = preg_match( '#instagram\.com/([A-Za-z0-9._]+)#', $ig, $m ) ? '@' . $m[1] : ( $ig ?: '' );
	$best = array( '', 0 );
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT file FROM {$wpdb->prefix}geodir_attachments WHERE post_id=%d AND type='post_images' AND is_approved=1 ORDER BY menu_order", $x['id'] ) ) as $f ) {
		$p = WP_CONTENT_DIR . '/uploads' . $f; if ( file_exists( $p ) && ( $s = @getimagesize( $p ) ) && $s[0] > $best[1] ) $best = array( content_url( 'uploads' . $f ), $s[0] );
	}
	$x['photo'] = $best[0]; $x['photo_w'] = $best[1];
	$flags = array();
	if ( 'not set' === $x['fact'] ) $flags[] = 'no fact status';
	if ( strtotime( get_post_field( 'post_modified', $x['id'] ) ) < strtotime( '-12 months' ) ) $flags[] = 'not edited since ' . get_the_modified_date( 'M Y', $x['id'] );
	$np = 0; $n = 0; for ( $i = 1; $i <= 10; $i++ ) if ( '' !== trim( (string) $d["name_$i"] ) ) { $n++; if ( '' === trim( (string) $d["price_$i"] ) ) $np++; }
	if ( ! $n ) $flags[] = 'no menu items'; elseif ( $np ) $flags[] = "$np of $n menu items have no price";
	if ( ! trim( (string) $d['business_hours'] ) ) $flags[] = 'no times';
	if ( $x['photo_w'] < 800 ) $flags[] = 'PHOTO: best photo only ' . $x['photo_w'] . ' px wide, editor replaces it before go live (page card, share image, social)';
	if ( preg_match_all( '/"(Mo|Tu|We|Th|Fr|Sa|Su) (\d\d):(\d\d)-(\d\d):(\d\d)/', (string) $d['business_hours'], $hm, PREG_SET_ORDER ) ) foreach ( $hm as $h ) {
		$s = $h[2] * 60 + $h[3]; $e = $h[4] * 60 + $h[5];
		if ( ( $s >= 360 && $s < 600 ) || ( $e <= $s && $e > 240 ) ) $flags[] = "odd time {$h[1]} {$h[2]}:{$h[3]} to {$h[4]}:{$h[5]}";
	}
	$x['deal_line'] = $deals[ $x['id'] ] ?? str_replace( ' · ', ', ', (string) $x['deal'] );
	if ( ! isset( $deals[ $x['id'] ] ) ) $flags[] = 'needs a hand written deal line';
	$x['flags'] = $flags;
};
foreach ( $pick as &$x ) $detail( $x ); unset( $x );
foreach ( $back as &$x ) $detail( $x ); unset( $x );
foreach ( $new as &$x ) $detail( $x ); unset( $x );
$new = array_slice( $new, 0, 3 );

$res = array( 'week' => "$t0:$t1", 'last' => "$l0:$l1", 'days' => array( 'stats_this' => $dc, 'stats_last' => $dl, 'google_this' => $gdc, 'google_last' => $gdl ),
	'qualified' => count( $all ), 'top7' => $pick, 'backups' => $back, 'new' => $new, 'swaps' => $swaps, 'left_out' => $out );
echo 'RESULT ' . wp_json_encode( $res ) . "\n";

if ( ! empty( $A['save'] ) ) {
	$page = (int) $A['save'];
	$mult = fn( $m ) => ( $m >= 1.95 ? (string) round( $m ) : rtrim( rtrim( number_format( $m, 1 ), '0' ), '.' ) ) . 'X';
	$growth_note = function ( $x ) use ( $dc, $dl, $mult ) {
		$a = ( $x['raw_this']['page_view'] ?? 0 ) / $dc; $b = ( $x['raw_last']['page_view'] ?? 0 ) / $dl;
		if ( ( $x['raw_last']['page_view'] ?? 0 ) < 10 ) return 'Trending: new this week';
		return $a / $b >= 1.15 ? 'Trending: ' . $mult( $a / $b ) . ' more views' : 'Trending: ' . $mult( $x['growth'] ) . ' more interest';
	};
	$meta = array( 'updated' => wp_date( 'Y-m-d' ), 'week' => "$t0:$t1", 'practice' => ! empty( $A['practice'] ),
		'items' => array_map( fn( $x ) => array( 'id' => $x['id'], 'note' => $growth_note( $x ), 'deal' => $x['deal_line'] ), $pick ),
		'new' => array_column( $new, 'id' ) );
	update_post_meta( $page, 'hhv_trending', wp_slash( wp_json_encode( $meta ) ) );
	echo "SAVED page $page meta hhv_trending: " . count( $meta['items'] ) . " items\n";
}
