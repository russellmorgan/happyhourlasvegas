<?php
/**
 * Top 7 Trending, Tuesday: crown this week's ONE winner from the votes, "Best Las Vegas Happy Hour of the week, voted by
 * you" (model of Dec 15 2026 night; process: ~/hhv/TRENDING-HOW.md). Andrew chooses the other newsletter spots himself.
 * wp eval-file - [igvotes=/path/ig-votes.csv] [nocredit=ID,ID] [revealed=YYYY-MM-DD] [save] < trending-top3.php
 *   igvotes.csv: NUMBER,votes where NUMBER is the venue's number on the list (1 to 7, what people comment) or its
 *                listing ID. Instagram comment votes = one per Instagram account (Andrew counts them, by hand or ManyChat,
 *                Monday night or Tuesday). They are added to the site "My Fave" votes for each venue.
 *   nocredit=  : winners whose credit name the editor turned down (the next earliest opt in is used instead; skip several
 *                by repeating the ID: nocredit=4977,4977)
 * Votes = site votes (table wp_hhv_votes, this list) + Instagram votes. Ties: the higher trending score wins (the order
 * of the 7 on the page). Credit: the earliest voter for that winner who typed a name.
 * Run it on Tuesday, BEFORE the new 7 is saved (it judges the list on the page).
 * Read only unless "save": then the winner is added to page meta hhv_trending_top3 (old key name; history kept forever,
 * newest first: the Best page lists every winner) with revealed = the Wednesday after voting closed (or revealed=). From
 * that day the Trending page shows "Last week's Best Happy Hour", the winner gets "Best Happy Hour this week" badges until
 * a newer 7 is saved after it, and the Best page adds it at the top. Purge Cloudflare on the reveal day.
 * Prints TOP3 {...} (winner + top3 = [winner]) for newsletter_top3.py (the BigMailer block).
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
$byrank = array_map( fn( $i ) => (int) $i['id'], array_values( $meta['items'] ) );
if ( ! empty( $A['igvotes'] ) ) foreach ( file( $A['igvotes'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
	$c = str_getcsv( $line ); if ( ! is_numeric( $c[0] ) ) continue;
	$k = (int) $c[0]; $id = ( $k >= 1 && $k <= count( $byrank ) ) ? $byrank[ $k - 1 ] : $k; // 1 to 7 = the venue's number
	if ( ! in_array( $id, $byrank, true ) ) { echo "IGNORED Instagram line (not on this list): $line\n"; continue; }
	$ig[ $id ] = ( $ig[ $id ] ?? 0 ) + (int) ( $c[1] ?? 0 );
}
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
$top = array_slice( $rows, 0, 1 ); // one winner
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
	'trending_url' => get_permalink( $page ), 'instagram' => 'https://www.instagram.com/' . HHV_INSTAGRAM . '/', 'handle' => HHV_INSTAGRAM, 'winner' => $top[0] ?? null, 'top3' => $top, 'all' => $rows );
echo 'TOP3 ' . wp_json_encode( $out ) . "\n";
foreach ( $top as $w ) echo "  WINNER: {$w['name']}: {$w['votes']} votes ({$w['site']} site + {$w['instagram']} Instagram, {$w['pct']}%)" . ( $w['credit'] ? " | credit: {$w['credit']}" : '' ) . "\n";
foreach ( $rows as $n => $r ) echo '  ' . ( $n + 1 ) . '. ' . hhv_venue_name( get_the_title( $r['id'] ) ) . ": {$r['votes']} votes = {$r['site']} site + {$r['instagram']} Instagram (trending #{$r['trend_rank']})\n";
if ( empty( $A['igvotes'] ) ) echo "NOTE: no Instagram comment counts given (igvotes=). Ask Andrew for them before saving.\n";
if ( ! $total ) { echo "No votes yet: nothing to crown.\n"; return; }
if ( empty( $A['save'] ) ) { echo "READ ONLY. Add save to switch the page to the results.\n"; return; }
$closes   = (string) ( $meta['closes'] ?? '' ) ?: wp_date( 'Y-m-d', strtotime( 'next monday', strtotime( $list . ' 12:00' ) ) );
$revealed = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $A['revealed'] ?? '' ) ) ? $A['revealed'] : wp_date( 'Y-m-d', strtotime( $closes . ' 12:00 +2 days' ) );
$hist = json_decode( (string) get_post_meta( $page->ID, 'hhv_trending_top3', true ), true );
$hist = array_values( array_filter( is_array( $hist ) ? $hist : array(), fn( $e ) => ( $e['list'] ?? '' ) !== $list ) );
array_unshift( $hist, array( 'list' => $list, 'revealed' => $revealed, 'final_total' => $total, 'final' => (object) array_column( $rows, 'votes', 'id' ), 'final_site' => (object) array_column( $rows, 'site', 'id' ), 'final_instagram' => (object) array_column( $rows, 'instagram', 'id' ),
	'top3' => array_map( fn( $w ) => array( 'id' => $w['id'], 'votes' => $w['votes'], 'site' => $w['site'], 'instagram' => $w['instagram'], 'pct' => $w['pct'], 'credit' => $w['credit'], 'deal' => $w['deal'] ), $top ) ) );
update_post_meta( $page->ID, 'hhv_trending_top3', wp_slash( wp_json_encode( $hist ) ) );
echo "SAVED the winner of the $list list on page {$page->ID}, shown from $revealed. Purge Cloudflare (Purge Everything) that morning.\n";
