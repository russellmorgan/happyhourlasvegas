<?php
/**
 * Best page go-live (approved by Andrew Dec 15 night; LIVE run Tue Dec 22 evening, after trending-top3.php save and with
 * the new 7). Same script on staging and live: wp eval-file - [write] < best-golive.php   (read only without "write")
 * 1. Best page /best-las-vegas-happy-hours/: create if missing, publish, intro (excerpt), Rank Math title + description.
 * 2. Rank Math redirect "best-las-vegas-happy-hours" -> homepage (live #427): inactive (it would hide the page).
 * 3. New Rank Math 301: best-happy-hour-las-vegas -> the Best page (catches that search wording; it was a 404).
 * 4. Retire Hot Spots /las-vegas-happy-hour-hot-spots/ (Andrew, Dec 15 night; replaces the intro reword): draft (content
 *    kept), 301 from its address (with and without slash) to the Best page, older redirects into it re-pointed, removed
 *    from menus, internal links in published content pointed to the Best page. Draft pages leave the sitemap.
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

// 4. Retire Hot Spots (Andrew, Dec 15 night): draft (content kept), 301 to the Best page, out of menus and links.
$hs = get_page_by_path( 'las-vegas-happy-hour-hot-spots' );
if ( ! $hs ) { echo "  Hot Spots page not found\n"; return; }
$say( "Hot Spots {$hs->ID} ({$hs->post_status}) -> draft, content kept" );
if ( $W && 'draft' !== $hs->post_status ) { $wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $hs->ID ) ); clean_post_cache( $hs->ID ); }

$have = false;
foreach ( $wpdb->get_results( "SELECT id, status, url_to, sources FROM $R" ) as $r ) foreach ( (array) maybe_unserialize( $r->sources ) as $src ) if ( 'las-vegas-happy-hour-hot-spots' === trim( (string) ( $src['pattern'] ?? '' ), '/' ) ) { $have = true; echo "  exists: #{$r->id} ({$r->status}) -> {$r->url_to}\n"; }
if ( ! $have ) {
	$say( "new 301 las-vegas-happy-hour-hot-spots (with and without slash) -> $best_url" );
	if ( $W ) {
		$red = \RankMath\Redirections\Redirection::from( array( 'url_to' => $best_url, 'header_code' => 301, 'status' => 'active', 'sources' => array(
			array( 'pattern' => 'las-vegas-happy-hour-hot-spots', 'comparison' => 'exact', 'ignore' => '' ),
			array( 'pattern' => 'las-vegas-happy-hour-hot-spots/', 'comparison' => 'exact', 'ignore' => '' ) ) ) );
		echo '  saved redirect #' . $red->save() . "\n";
	}
}
// Older redirects that send people to Hot Spots: point them at the Best page (no chains).
foreach ( $wpdb->get_results( "SELECT id, url_to FROM $R WHERE url_to LIKE '%las-vegas-happy-hour-hot-spots%'" ) as $r ) {
	$say( "redirect #{$r->id} target {$r->url_to} -> $best_url" );
	if ( $W ) $wpdb->update( $R, array( 'url_to' => $best_url ), array( 'id' => $r->id ) );
}

// Menus: the navigation-link block for the page (header menu 8763, any other navigation post).
foreach ( get_posts( array( 'post_type' => 'wp_navigation', 'post_status' => 'any', 'numberposts' => -1 ) ) as $nav ) {
	$c = preg_replace( '#\s*<!-- wp:navigation-link \{[^}]*"id":' . $hs->ID . '\b[^}]*\} /-->#', '', $nav->post_content, -1, $n );
	if ( $n ) { $say( "menu {$nav->ID}: removed $n Hot Spots item(s)" ); if ( $W ) { $wpdb->update( $wpdb->posts, array( 'post_content' => $c ), array( 'ID' => $nav->ID ) ); clean_post_cache( $nav->ID ); } }
}
foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_menu_item_object_id' AND meta_value = %s", $hs->ID ) ) as $item ) {
	$say( "classic menu item $item removed" );
	if ( $W ) wp_delete_post( $item, true );
}

// Internal links in published content (old Elementor backups in postmeta are left alone: never shown).
$from = array( home_url( '/las-vegas-happy-hour-hot-spots/' ), home_url( '/las-vegas-happy-hour-hot-spots' ), '"/las-vegas-happy-hour-hot-spots/"' );
$to   = array( $best_url, $best_url, '"' . wp_make_link_relative( $best_url ) . '"' );
foreach ( $wpdb->get_results( "SELECT ID, post_type, post_name, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type NOT IN ('wp_navigation','revision') AND post_content LIKE '%las-vegas-happy-hour-hot-spots%'" ) as $p ) {
	$c = str_replace( $from, $to, $p->post_content, $n );
	$say( "links in {$p->post_type} {$p->ID} {$p->post_name}: $n -> Best page" . ( false !== strpos( $c, 'las-vegas-happy-hour-hot-spots' ) ? ' (SOME LEFT: check by hand)' : '' ) );
	if ( $W && $n ) { $wpdb->update( $wpdb->posts, array( 'post_content' => $c ), array( 'ID' => $p->ID ) ); clean_post_cache( $p->ID ); }
}

// Cached "Next round" sections (transients hhv_lmore_*) may still hold a link to the retired page: drop them (they rebuild).
foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_hhv\_lmore%' AND option_value LIKE '%las-vegas-happy-hour-hot-spots%'" ) as $o ) {
	$say( 'cache ' . $o . ' cleared' );
	if ( $W ) delete_transient( substr( $o, strlen( '_transient_' ) ) );
}
