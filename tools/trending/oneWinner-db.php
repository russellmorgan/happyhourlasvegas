<?php
/**
 * 7-7-7 one-winner update (Dec 15 2026 night), database part. Same script for staging and live:
 *   wp eval-file - [best] [write] < oneWinner-db.php      read only without "write"
 * - Trending page: excerpt = tagline; card notes "Trending: NX more views" (page views a day, Dec 8 to 14 vs Dec 1 to 7);
 *   drops the unused "almost" list.
 * - Privacy page: the credit sentence.
 * - Weekly post(s) tagged top-7-trending: Show On "Everywhere" (Top Shelf sections, like the other Top Shelf posts).
 * - best: creates/updates the Best page /best-las-vegas-happy-hours/ (staging only for now).
 */
global $wpdb;
$A = array(); foreach ( $args ?? array() as $a ) { $p = explode( '=', $a, 2 ); $A[ $p[0] ] = $p[1] ?? true; }
$W = ! empty( $A['write'] );
$say = function ( $t ) use ( $W ) { echo ( $W ? 'DONE ' : 'WOULD ' ) . $t . "\n"; };

$tagline = '7-7-7 Trending Happy Hours This Week: 7 happy hours, 7 days, 7 ways.';
$notes = array( 8536 => '3X', 4381 => '4X', 580 => '14X', 998 => '6X', 985 => '3X', 2505 => '3X', 4170 => '6X' );
$page = get_page_by_path( 'trending-happy-hours-las-vegas' );
echo "Trending page {$page->ID}: excerpt now: {$page->post_excerpt}\n";
$say( "excerpt -> $tagline" );
if ( $W ) $wpdb->update( $wpdb->posts, array( 'post_excerpt' => $tagline ), array( 'ID' => $page->ID ) );
$meta = json_decode( (string) get_post_meta( $page->ID, 'hhv_trending', true ), true );
foreach ( $meta['items'] as &$i ) {
	if ( isset( $notes[ (int) $i['id'] ] ) ) { $say( "note {$i['id']}: {$i['note']} -> Trending: {$notes[(int) $i['id']]} more views" ); $i['note'] = 'Trending: ' . $notes[ (int) $i['id'] ] . ' more views'; }
	else echo "NO NOTE for {$i['id']}\n";
}
unset( $i, $meta['almost'] );
if ( $W ) update_post_meta( $page->ID, 'hhv_trending', wp_slash( wp_json_encode( $meta ) ) );

$pr = get_page_by_path( 'happy-hour-privacy' );
$old = 'If you vote in our Top 7 Trending and choose to type a name or Instagram handle for Fans&#039; Pick credit, we save it only to credit you if your pick wins.';
$new = 'If you vote in our 7-7-7 Trending and choose to type a name or Instagram handle for Best Happy Hour credit, we save it only to credit you if your favorite wins.';
if ( 1 === substr_count( $pr->post_content, $old ) ) { $say( "privacy {$pr->ID}: credit sentence" ); if ( $W ) $wpdb->update( $wpdb->posts, array( 'post_content' => str_replace( $old, $new, $pr->post_content ) ), array( 'ID' => $pr->ID ) ); }
else echo 'privacy: old sentence found ' . substr_count( $pr->post_content, $old ) . " times (new found " . substr_count( $pr->post_content, $new ) . ")\n";
clean_post_cache( $page->ID ); clean_post_cache( $pr->ID );

foreach ( get_posts( array( 'post_type' => 'post', 'post_status' => 'any', 'tag' => 'top-7-trending', 'numberposts' => -1 ) ) as $q ) {
	if ( 'publish' !== $q->post_status ) continue;
	$has = has_term( 'everywhere', 'hhv_show_on', $q->ID );
	$say( "post {$q->ID} {$q->post_title}: Show On Everywhere" . ( $has ? ' (already)' : '' ) );
	if ( $W && ! $has ) wp_set_object_terms( $q->ID, 'everywhere', 'hhv_show_on', true );
}

if ( ! empty( $A['best'] ) ) {
	$b = get_page_by_path( 'best-las-vegas-happy-hours' );
	$data = array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Best Las Vegas Happy Hours', 'post_name' => 'best-las-vegas-happy-hours', 'post_author' => 2,
		'post_excerpt' => 'Every week, you vote on the 7 trending Las Vegas happy hours. The one with the most votes is crowned Best Las Vegas Happy Hour of the week. Here is every winner, newest first.',
		'post_content' => '' );
	if ( $b ) $data['ID'] = $b->ID;
	$say( 'Best page ' . ( $b ? "update {$b->ID}" : 'create' ) );
	if ( $W ) {
		$id = $b ? wp_update_post( $data ) : wp_insert_post( $data );
		update_post_meta( $id, 'rank_math_title', 'Best Las Vegas Happy Hours, Voted Weekly by Locals' );
		update_post_meta( $id, 'rank_math_description', 'Every week Las Vegas votes on the 7 trending happy hours. Meet each winner, the Best Las Vegas Happy Hour of the week, with the deal and times.' );
		echo "Best page id $id " . get_permalink( $id ) . "\n";
	}
}
