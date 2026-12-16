<?php
/** Top 7 Trending go live, Dec 15 2026 (LIVE). Run: wp eval-file - --user=2 < golive-2026-12-15.php
 * Reads ~/hhv-trending/meta-2026-12-15.json and post-2026-12-15.html. Each step checks before it changes anything. */
if ( false !== strpos( home_url(), '/staging' ) ) { echo "this is staging, stop\n"; return; }
global $wpdb; $H = getenv( 'HOME' ) . '/hhv-trending/';
// 1. votes table
hhv_votes_install(); echo "1 votes table: ", $wpdb->get_var( "SHOW TABLES LIKE '" . hhv_votes_table() . "'" ) ? 'ok' : 'MISSING', "\n";
// 2. Trending page
$page = get_page_by_path( HHV_TREND_SLUG );
if ( ! $page ) {
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_author' => 2, 'post_title' => 'Top 7 Trending Happy Hours This Week',
		'post_name' => HHV_TREND_SLUG, 'post_excerpt' => 'The 7 Las Vegas happy hours rising fastest over the last 7 days, ranked by 7 signals. Lucky sevens, every week.', 'post_content' => '' ), true );
	if ( is_wp_error( $id ) ) { echo "2 page FAILED\n"; return; }
	$page = get_post( $id );
}
update_post_meta( $page->ID, 'rank_math_title', 'Top 7 Trending Happy Hours in Las Vegas This Week' );
update_post_meta( $page->ID, 'rank_math_description', 'The 7 Las Vegas happy hours with the biggest jump in interest this week, ranked from real visits and searches. Deals, times and links, updated weekly.' );
update_post_meta( $page->ID, 'hhv_trending', wp_slash( file_get_contents( $H . 'meta-2026-12-15.json' ) ) );
echo "2 Trending page {$page->ID}: ", get_permalink( $page ), "\n";
// 3. header menu link before Top Shelf
$nav = get_post( 8763 ); $c = $nav->post_content;
if ( false === strpos( $c, '"label":"Trending"' ) ) {
	$top = '<!-- wp:navigation-link {"label":"Top Shelf"';
	if ( 1 !== substr_count( $c, $top ) ) { echo "3 menu: Top Shelf not found once, skipped\n"; }
	else { $c = str_replace( $top, '<!-- wp:navigation-link {"label":"Trending","type":"page","id":' . $page->ID . ',"url":"/' . HHV_TREND_SLUG . '/","kind":"post-type"} /-->' . "\n" . $top, $c );
		$wpdb->update( $wpdb->posts, array( 'post_content' => $c ), array( 'ID' => 8763 ) ); clean_post_cache( 8763 ); echo "3 menu link added\n"; }
} else echo "3 menu link already there\n";
// 4. privacy page 2399
$c = get_post( 2399 )->post_content; $n = 0;
if ( false === strpos( $c, 'Top 7 Trending' ) ) {
	$L = explode( "\n", $c );
	if ( '<!-- /wp:list -->' === trim( $L[20] ?? '' ) && false !== stripos( implode( "\n", array_slice( $L, 0, 20 ) ), 'What information do we collect' ) ) {
		array_splice( $L, 21, 0, array( '<!-- wp:paragraph -->', '<p>If you vote in our Top 7 Trending and choose to type a name or Instagram handle for Fans&#039; Pick credit, we save it only to credit you if your pick wins. Votes are otherwise anonymous.</p>', '<!-- /wp:paragraph -->' ) );
		$c = implode( "\n", $L ); $n++;
	} else echo "4 privacy: list end not where expected, line skipped\n";
}
if ( false !== strpos( $c, '[email address]' ) ) { $c = str_replace( '[email address]', '<a href="mailto:happy@happyhourvegas.com">happy@happyhourvegas.com</a>', $c ); $n++; }
if ( $n ) { $wpdb->update( $wpdb->posts, array( 'post_content' => $c ), array( 'ID' => 2399 ) ); clean_post_cache( 2399 ); }
echo "4 privacy changes: $n\n";
// 5. Parlour Bar Wednesday 04:00 -> 16:00
$T = $wpdb->prefix . 'geodir_gd_place_detail'; $bh = $wpdb->get_var( "SELECT business_hours FROM $T WHERE post_id=580" );
if ( false !== strpos( $bh, '"We 04:00-18:00"' ) ) { $wpdb->update( $T, array( 'business_hours' => str_replace( '"We 04:00-18:00"', '"We 16:00-18:00"', $bh ) ), array( 'post_id' => 580 ) ); clean_post_cache( 580 ); echo "5 Parlour Wednesday fixed\n"; }
else echo "5 Parlour: no 04:00 value, left alone\n";
// 6. weekly post
$title = 'Top 7 Trending Happy Hours: Dec 15, 2026';
$post = get_page_by_title( $title, OBJECT, 'post' );
if ( ! $post ) {
	$tag = term_exists( 'top-7-trending', 'post_tag' ) ?: wp_insert_term( 'Top 7 Trending', 'post_tag', array( 'slug' => 'top-7-trending' ) );
	$pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_author' => 2, 'post_title' => $title, 'post_name' => 'top-7-trending-happy-hours-dec-15-2026',
		'post_content' => file_get_contents( $H . 'post-2026-12-15.html' ),
		'post_excerpt' => 'This week\'s 7 fastest rising Las Vegas happy hours, from $1 wings at Bottled Blonde to half off wine in Summerlin. Vote for your favorite through Monday.' ), true );
	if ( is_wp_error( $pid ) ) { echo "6 post FAILED\n"; return; }
	wp_set_post_terms( $pid, array( (int) ( is_array( $tag ) ? $tag['term_id'] : $tag ) ), 'post_tag' );
	update_post_meta( $pid, 'rank_math_title', 'Top 7 Trending Happy Hours in Las Vegas: Dec 15, 2026' );
	update_post_meta( $pid, 'rank_math_description', 'The 7 Las Vegas happy hours with the biggest jump in interest this week: Bottled Blonde, Hussong\'s, The Parlour Bar and more, with deals and times.' );
	$att = (int) $wpdb->get_var( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_wp_attached_file' AND meta_value='2024/12/Hussong3s.webp' LIMIT 1" );
	if ( $att ) set_post_thumbnail( $pid, $att );
	$post = get_post( $pid );
	echo "6 post {$pid} published: ", get_permalink( $pid ), " | photo ", $att ?: 'none (no attachment)', "\n";
} else echo "6 post already there: {$post->ID}\n";
