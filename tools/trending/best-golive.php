<?php
/**
 * Best page go-live (approved by Andrew Dec 15 night; LIVE run Tue Dec 22 evening, after trending-top3.php save and with
 * the new 7). Same script on staging and live: wp eval-file - [write] < best-golive.php   (read only without "write")
 * 1. Best page /best-las-vegas-happy-hours/: create if missing, publish, intro (excerpt), Rank Math title + description.
 * 2. Rank Math redirect "best-las-vegas-happy-hours" -> homepage (live #427): inactive (it would hide the page).
 * 3. New Rank Math 301: best-happy-hour-las-vegas -> the Best page (catches that search wording; it was a 404).
 * 4. Hot Spots page 3290 intro: "our favorites" instead of "best", pointing to the Best page (theme 0.2.56 links it).
 * Afterwards: wp rankmath sitemap generate; purge Cloudflare.
 */
global $wpdb;
$W   = in_array( 'write', $args ?? array(), true );
$say = function ( $t ) use ( $W ) { echo ( $W ? 'DONE ' : 'WOULD ' ) . $t . "\n"; };
$R   = $wpdb->prefix . 'rank_math_redirections';

// 1. Best page
$b    = get_page_by_path( 'best-las-vegas-happy-hours' );
$data = array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Best Las Vegas Happy Hours', 'post_name' => 'best-las-vegas-happy-hours', 'post_author' => 2,
	'post_excerpt' => 'Every week, you vote on the 7 trending Las Vegas happy hours. The one with the most votes is crowned Best Las Vegas Happy Hour of the week. Here is every winner, newest first.' );
$say( 'Best page: ' . ( $b ? "update {$b->ID} ({$b->post_status})" : 'create' ) . ', publish, intro, SEO title + description' );
if ( $W ) {
	if ( $b ) { $data['ID'] = $b->ID; }
	$id = $b ? wp_update_post( wp_slash( $data ) ) : wp_insert_post( wp_slash( $data + array( 'post_content' => '' ) ) );
	update_post_meta( $id, 'rank_math_title', 'Best Las Vegas Happy Hours, Voted Weekly by Locals' );
	update_post_meta( $id, 'rank_math_description', 'Every week Las Vegas votes on the 7 trending happy hours. Meet each winner, the Best Las Vegas Happy Hour of the week, with the deal and times.' );
	echo "  Best page $id " . get_permalink( $id ) . "\n";
}
$best_url = home_url( '/best-las-vegas-happy-hours/' );

// 2. Old redirect on the Best page address
foreach ( $wpdb->get_results( "SELECT id, status, url_to, sources FROM $R" ) as $r ) {
	foreach ( (array) maybe_unserialize( $r->sources ) as $src ) {
		if ( 'best-las-vegas-happy-hours' === trim( (string) ( $src['pattern'] ?? '' ), '/' ) ) {
			$say( "redirect #{$r->id} ({$r->status}) best-las-vegas-happy-hours -> {$r->url_to}: inactive" );
			if ( $W ) $wpdb->update( $R, array( 'status' => 'inactive' ), array( 'id' => $r->id ) );
		}
	}
}

// 3. New 301
$have = false;
foreach ( $wpdb->get_results( "SELECT id, status, url_to, sources FROM $R" ) as $r ) foreach ( (array) maybe_unserialize( $r->sources ) as $src ) if ( 'best-happy-hour-las-vegas' === trim( (string) ( $src['pattern'] ?? '' ), '/' ) ) { $have = true; echo "  exists: #{$r->id} ({$r->status}) -> {$r->url_to}\n"; }
if ( ! $have ) {
	$say( "new 301 best-happy-hour-las-vegas -> $best_url" );
	if ( $W ) {
		$red = \RankMath\Redirections\Redirection::from( array( 'url_to' => $best_url, 'header_code' => 301, 'status' => 'active', 'sources' => array( array( 'pattern' => 'best-happy-hour-las-vegas', 'comparison' => 'exact', 'ignore' => '' ) ) ) );
		echo '  saved redirect #' . $red->save() . "\n";
	}
}

// 4. Hot Spots intro
$old = 'Happy Hour Hot Spots is a curation of our favorite Las Vegas Happy Hours. We Update this category with new and what we think are the best happy hours in Las Vegas.';
$new = 'Happy Hour Hot Spots is our list of favorite Las Vegas happy hours, updated often with new spots we love. For the happy hours you voted the best each week, see Best Las Vegas Happy Hours.';
$hs  = get_post( 3290 );
if ( $hs && $old === $hs->post_excerpt ) { $say( 'Hot Spots 3290 intro reworded' ); if ( $W ) { $wpdb->update( $wpdb->posts, array( 'post_excerpt' => $new ), array( 'ID' => 3290 ) ); clean_post_cache( 3290 ); } }
else echo '  Hot Spots intro is not the old text (' . ( $hs && $new === $hs->post_excerpt ? 'already new' : 'changed by someone: left alone' ) . ")\n";
