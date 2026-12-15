<?php
/**
 * Top 7 Trending, Tuesday: pick this week's Top 3 from the votes (process: ~/hhv/TRENDING-HOW.md).
 * wp eval-file - [igvotes=/path/ig-votes.csv] [nocredit=ID,ID] [save] < trending-top3.php
 *   igvotes.csv: listing_id,votes (Instagram comment votes counted by hand until Meta is connected)
 *   nocredit=  : winners whose credit name the editor turned down (the next earliest opt in is used instead; skip several
 *                by repeating the ID: nocredit=4977,4977)
 * Votes = site votes (table wp_hhv_votes, this list) + Instagram votes. Ties: the higher trending score wins (the order
 * of the 7 on the page). Credit: the earliest voter for that winner who typed a name.
 * Read only unless "save": then page meta hhv_trending gets top3 [{id, votes, credit}], final {id: votes}, final_total,
 * revealed (date), which switches the page, the badges and the homepage strip to the results phase. Purge Cloudflare after.
 * Prints TOP3 {...} for newsletter_top3.py (the BigMailer block).
 */
global $wpdb;
$A = array();
foreach ( $args ?? array() as $a ) { $p = explode( '=', $a, 2 ); $A[ $p[0] ] = $p[1] ?? true; }
$page = get_page_by_path( HHV_TREND_SLUG );
$meta = $page ? json_decode( (string) get_post_meta( $page->ID, 'hhv_trending', true ), true ) : null;
if ( ! $meta || empty( $meta['items'] ) || empty( $meta['updated'] ) ) { echo "No list on the Trending page.\n"; return; }
$list = $meta['updated'];
$T    = hhv_votes_table();

$ig = array();
if ( ! empty( $A['igvotes'] ) ) foreach ( file( $A['igvotes'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) { $c = str_getcsv( $line ); if ( is_numeric( $c[0] ) ) $ig[ (int) $c[0] ] = (int) ( $c[1] ?? 0 ); }
$site = array();
foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT listing_id, COUNT(*) n FROM $T WHERE list = %s GROUP BY listing_id", $list ) ) as $r ) $site[ (int) $r->listing_id ] = (int) $r->n;
$skip = array_count_values( array_filter( array_map( 'intval', explode( ',', (string) ( $A['nocredit'] ?? '' ) ) ) ) );

$rows = array();
foreach ( array_values( $meta['items'] ) as $pos => $i ) {
	$id = (int) $i['id'];
	$rows[] = array( 'id' => $id, 'trend_rank' => $pos + 1, 'site' => $site[ $id ] ?? 0, 'instagram' => $ig[ $id ] ?? 0, 'votes' => ( $site[ $id ] ?? 0 ) + ( $ig[ $id ] ?? 0 ), 'deal' => (string) ( $i['deal'] ?? '' ) );
}
$total = array_sum( array_column( $rows, 'votes' ) );
usort( $rows, fn( $a, $b ) => array( $b['votes'], $a['trend_rank'] ) <=> array( $a['votes'], $b['trend_rank'] ) );
$top = array_slice( $rows, 0, 3 );
foreach ( $top as $n => &$w ) {
	$v = hhv_venue( $w['id'] );
	$credits = $wpdb->get_col( $wpdb->prepare( "SELECT credit FROM $T WHERE list = %s AND listing_id = %d AND credit <> '' ORDER BY created, id LIMIT 10", $list, $w['id'] ) );
	$w['credit']   = (string) ( $credits[ $skip[ $w['id'] ] ?? 0 ] ?? '' );
	$w['rank']     = $n + 1;
	$w['name']     = $v['name'];
	$w['area']     = (string) hhv_venue_place( $v );
	$w['deal']     = $w['deal'] ?: (string) $v['deal'];
	$w['photo']    = $v['image'] ? set_url_scheme( $v['image'], 'https' ) : '';
	$w['url']      = get_permalink( $w['id'] );
	$w['pct']      = $total ? (int) round( 100 * $w['votes'] / $total ) : 0;
}
unset( $w );
$out = array( 'list' => $list, 'week' => $meta['week'] ?? '', 'total_votes' => $total, 'site_votes' => array_sum( $site ), 'instagram_votes' => array_sum( $ig ),
	'trending_url' => get_permalink( $page ), 'instagram' => 'https://www.instagram.com/' . HHV_INSTAGRAM . '/', 'handle' => HHV_INSTAGRAM, 'top3' => $top, 'all' => $rows );
echo 'TOP3 ' . wp_json_encode( $out ) . "\n";
foreach ( $top as $w ) echo "  {$w['rank']}. {$w['name']}: {$w['votes']} votes ({$w['site']} site + {$w['instagram']} Instagram, {$w['pct']}%)" . ( $w['credit'] ? " | credit: {$w['credit']}" : '' ) . "\n";
if ( empty( $A['save'] ) ) { echo "READ ONLY. Add save to switch the page to the results.\n"; return; }
$meta['top3']        = array_map( fn( $w ) => array( 'id' => $w['id'], 'votes' => $w['votes'], 'credit' => $w['credit'] ), $top );
$meta['final']       = (object) array_column( $rows, 'votes', 'id' );
$meta['final_total'] = $total;
$meta['revealed']    = wp_date( 'Y-m-d' );
update_post_meta( $page->ID, 'hhv_trending', wp_slash( wp_json_encode( $meta ) ) );
echo "SAVED Top 3 on page {$page->ID}. Purge Cloudflare (Purge Everything) so the page, badges and homepage update.\n";
