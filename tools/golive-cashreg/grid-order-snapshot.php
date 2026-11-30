<?php
// Run by run.sh (live, read-only): wp eval-file - < grid-order-snapshot.php > snapshot.tsv
// Read-only: prints the listing order of every grid / pick list, one line per list: "<name>\t<ids comma list>".
$lists = array();
$lists['home_picks_all'] = hhv_home_picks( -1 );
$ctx = array();
foreach ( array( 'location', 'vibe', 'menu' ) as $t ) {
	foreach ( hhv_landings( $t ) as $l ) { $l['mode'] = 'page'; $ctx[ 'page:' . $l['id'] ] = $l; }
}
foreach ( array( 'gd_placecategory', 'gd_place_tags' ) as $tax ) {
	foreach ( get_terms( array( 'taxonomy' => $tax, 'hide_empty' => true ) ) as $t ) {
		$ctx[ "term:$tax:{$t->term_id}" ] = array( 'id' => 0, 'mode' => 'term', 'type' => 'location', 'featured' => 0,
			'areas' => 'gd_placecategory' === $tax ? array( $t->term_id ) : array(), 'tags' => 'gd_place_tags' === $tax ? array( $t->term_id ) : array() );
	}
}
$ctx['all'] = array( 'id' => 0, 'mode' => 'all', 'type' => 'location', 'featured' => 0, 'areas' => array(), 'tags' => array() );
foreach ( $ctx as $k => $l ) {
	if ( hhv_landing_is_empty( $l ) ) continue;
	$lists[ "$k:full" ] = get_posts( hhv_landing_query_args( $l, array( 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true ) ) );
	foreach ( array( 1, 2 ) as $pg ) {
		$q = new WP_Query( hhv_landing_query_args( $l, array( 'posts_per_page' => 12, 'paged' => $pg, 'fields' => 'ids' ) ) );
		$lists[ "$k:page$pg" ] = $q->posts;
	}
	if ( 'page' === $l['mode'] ) {
		$lists[ "$k:picks" ]    = hhv_landing_picks( $l );
		$lists[ "$k:featured" ] = array( hhv_landing_featured( $l ) );
	}
}
foreach ( $lists as $k => $ids ) echo $k, "\t", implode( ',', array_map( 'intval', $ids ) ), "\n";
