<?php
/**
 * Instagram field cleanup (Andrew 2026-11-30). WP-CLI by stdin, staging or live:
 *   wp eval-file - < instagram-cleanup.php                 REPORT only (default)
 *   HHV_APPLY=1 wp eval-file - < instagram-cleanup.php     clears the fields in groups 1 + 2 (back up the database first)
 *   HHV_MISSING_CSV=/path.csv ...                          also writes published listings with no Instagram (after cleanup):
 *                                                          name, area, URL (live address)
 * Groups (GeoDirectory field `instagram`, every listing):
 *   1 OUR OWN ACCOUNT  @happyhourvegas                         -> cleared (no button)
 *   2 NOT A PROFILE    post / reel / location / story / other  -> cleared
 *   3 CASINO / RESORT  a property's account, not the venue's   -> listed for Andrew, NOT changed
 *   4 SHARED           the same handle on 2+ listings          -> listed for Andrew, NOT changed (chains are often fine)
 * Ends with "SUMMARY ..." and, when applying, "VERIFY OK" / "VERIFY FAILED". Never touches edit dates or grid order.
 */
global $wpdb;
$apply = '1' === getenv( 'HHV_APPLY' );
$own   = array( 'happyhourvegas' );
// Casino / resort / property accounts (Las Vegas). A listing at that property should have the venue's own account.
$casino = array( 'mgmgrand', 'bellagio', 'arialv', 'ariavegas', 'aria', 'caesarspalace', 'venetianvegas', 'venetianlasvegas', 'palazzovegas',
	'wynnlasvegas', 'encorelv', 'cosmopolitan_lv', 'cosmopolitanlv', 'parislv', 'parislasvegas', 'flamingovegas', 'harrahsvegas', 'thelinqhotel', 'linqhotel',
	'linqpromenade', 'planethollywoodlv', 'nynyvegas', 'excaliburvegas', 'excalibur', 'luxorlv', 'mandalaybay', 'treasureisland', 'tilasvegas',
	'horseshoelv', 'ballyslasvegas', 'riolasvegas', 'palmsvegas', 'thepalms', 'virginhotelslv', 'mresortlv', 'southpointlv', 'southpointcasino',
	'orleanscasino', 'goldcoastcasino', 'suncoastcasino', 'samstownlv', 'aliantecasinohotel', 'aliantelv', 'cannerycasino', 'eastsidecannery',
	'redrockcasino', 'redrockresort', 'greenvalleyranch', 'gvrcasino', 'sunsetstation', 'boulderstation', 'palacestation', 'santafestation',
	'texasstation', 'stationcasinos', 'durangoresort', 'stratvegas', 'thestrat', 'saharavegas', 'resortsworldlv', 'fontainebleaulv', 'circalasvegas',
	'goldennugget', 'goldennuggetlv', 'goldengatecasino', 'thedlasvegas', 'downtowngrand', 'elcortez', 'elcortezlv', 'theplazahotel', 'plazalasvegas',
	'fremontstreetexp', 'fourqueens', 'binionslv', 'mainstreetstation', 'californiahotel', 'silvertoncasino', 'westgatelv', 'tropicanalv', 'ellisislandlv',
	'mgmresortsintl', 'caesarsentertainment', 'boydgaming', 'sahara', 'saharalasvegas', 'downtowngrandlv', 'sllsvegas', 'oyovegas', 'hardrocklv', 'hardrockvegas',
	'boulderstationlv', 'sunsetstationlv', 'palacestationlv', 'redrockcasinolv', '4queenshotelandcasino', 'mstreetcasino', 'tuscanycasino', 'mresortspacasino' );
$not_casino = array( 'dicks_lastresort' ); // venue's own handle that only looks like a resort
$is_casino = fn( $h ) => ! in_array( $h, $not_casino, true ) && ( in_array( $h, $casino, true ) || preg_match( '/(casino|resort)/', $h ) );
$parse = function ( $url ) {
	$url = trim( (string) $url );
	$p   = wp_parse_url( $url );
	if ( empty( $p['host'] ) || ! preg_match( '#(^|\.)(instagram\.com|instagr\.am)$#i', $p['host'] ) ) {
		return array( '', 'not an Instagram address' );
	}
	$path = trim( (string) ( $p['path'] ?? '' ), '/' );
	if ( '' === $path ) {
		return array( '', 'Instagram home page' );
	}
	if ( preg_match( '#^(p|reel|reels|tv|stories|explore|accounts|direct)(/|$)#i', $path, $m ) ) {
		return array( '', 'a ' . strtolower( $m[1] ) . ' link, not a profile' );
	}
	$parts = explode( '/', $path );
	if ( count( $parts ) > 1 || ! preg_match( '#^[A-Za-z0-9._]{1,30}$#', $parts[0] ) ) {
		return array( '', 'not a profile address' );
	}
	return array( strtolower( $parts[0] ), '' );
};

$rows = $wpdb->get_results( "SELECT p.ID, p.post_title, p.post_status, d.instagram FROM {$wpdb->posts} p JOIN {$wpdb->prefix}geodir_gd_place_detail d ON d.post_id = p.ID
	WHERE p.post_type = 'gd_place' AND COALESCE( d.instagram, '' ) <> '' ORDER BY p.post_title" );
$groups = array( 1 => array(), 2 => array(), 3 => array(), 4 => array() );
$handles = array();
foreach ( $rows as $r ) {
	list( $h, $why ) = $parse( $r->instagram );
	if ( '' === $h ) { $groups[2][] = array( $r, $why ); continue; }
	if ( in_array( $h, $own, true ) ) { $groups[1][] = array( $r, '@' . $h ); continue; }
	if ( $is_casino( $h ) ) { $groups[3][] = array( $r, '@' . $h ); }
	$handles[ $h ][] = $r;
}
foreach ( $handles as $h => $list ) {
	if ( count( $list ) > 1 && ! $is_casino( $h ) ) {
		foreach ( $list as $r ) { $groups[4][] = array( $r, '@' . $h . ' (on ' . count( $list ) . ' listings)' ); }
	}
}
$names = array( 1 => 'OUR OWN ACCOUNT (cleared)', 2 => 'NOT A PROFILE (cleared)', 3 => 'CASINO / RESORT ACCOUNT (for Andrew, not changed)', 4 => 'SHARED BY SEVERAL LISTINGS (for Andrew, not changed)' );
foreach ( $groups as $g => $list ) {
	echo "== {$names[$g]}: " . count( $list ) . "\n";
	foreach ( $list as $x ) {
		list( $r, $note ) = $x;
		printf( "  #%d %s%s | %s | %s\n", $r->ID, html_entity_decode( $r->post_title, ENT_QUOTES ), 'publish' === $r->post_status ? '' : ' [' . $r->post_status . ']', $note, $r->instagram );
	}
}

$problems = 0;
if ( $apply ) {
	foreach ( array_merge( $groups[1], $groups[2] ) as $x ) {
		$r = $x[0];
		$now = (string) $wpdb->get_var( $wpdb->prepare( "SELECT instagram FROM {$wpdb->prefix}geodir_gd_place_detail WHERE post_id = %d", $r->ID ) );
		if ( $now !== (string) $r->instagram ) { echo "SKIP #{$r->ID} changed since the report\n"; $problems++; continue; }
		geodir_save_post_meta( $r->ID, 'instagram', '' );
		if ( '' !== (string) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(instagram,'') FROM {$wpdb->prefix}geodir_gd_place_detail WHERE post_id = %d", $r->ID ) ) ) { echo "FAILED #{$r->ID}\n"; $problems++; }
	}
}

// Published listings with no Instagram (after any clearing): count + optional CSV for the editor.
$missing = $wpdb->get_results( "SELECT p.ID, p.post_title, p.post_name FROM {$wpdb->posts} p JOIN {$wpdb->prefix}geodir_gd_place_detail d ON d.post_id = p.ID
	WHERE p.post_type = 'gd_place' AND p.post_status = 'publish' AND COALESCE( d.instagram, '' ) = '' AND p.post_title NOT LIKE '%(TEST, delete me)%' ORDER BY p.post_title" );
if ( $file = getenv( 'HHV_MISSING_CSV' ) ) {
	$fh = fopen( $file, 'w' );
	fputcsv( $fh, array( 'Listing', 'Area', 'URL', 'Instagram (to fill)' ) );
	foreach ( $missing as $m ) {
		$v = function_exists( 'hhv_venue' ) ? hhv_venue( $m->ID ) : null;
		$area = $v ? ( $v['hood']->name ?? $v['area']->name ?? '' ) : '';
		fputcsv( $fh, array( html_entity_decode( $m->post_title, ENT_QUOTES ), html_entity_decode( (string) $area, ENT_QUOTES ), 'https://happyhourvegas.com/places/' . $m->post_name . '/', '' ) );
	}
	fclose( $fh );
}
printf( "SUMMARY %s | own account %d | not a profile %d | casino/resort %d | shared %d | published listings with no Instagram %d%s\n",
	$apply ? 'APPLIED' : 'REPORT ONLY', count( $groups[1] ), count( $groups[2] ), count( $groups[3] ), count( $groups[4] ), count( $missing ), getenv( 'HHV_MISSING_CSV' ) ? ' | list ' . getenv( 'HHV_MISSING_CSV' ) : '' );
if ( $apply ) {
	echo $problems ? "VERIFY FAILED\n" : "VERIFY OK\n";
}
