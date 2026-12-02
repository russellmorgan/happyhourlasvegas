<?php
/**
 * Grid order (#29 step B): listings on the homepage picks, landing/area grids and "Our picks" sort by their own
 * date, `hhv_grid_date` (postmeta, 'Y-m-d H:i:s' site time), instead of the WordPress edit date.
 *
 * Why: approving a proposed change, a venue claiming or paying, owner edits and our bulk scripts all change the edit
 * date. Those must not push a listing to the top of the grids.
 *
 * The grid date moves only when:
 * - a listing is published for the first time (or has no grid date yet), and
 * - an editor clicks Update on the listing's edit screen in the dashboard (same as the old "most recently edited first").
 * Seeded once from each listing's edit date (tools: wp eval 'hhv_grid_date_seed();'), so the order didn't change.
 */

const HHV_GRID_META = 'hhv_grid_date';

/**
 * Adds the grid order to get_posts()/WP_Query args. Listings without a grid date still show (they sort last).
 * A plain meta_key/meta_value filter in $args is moved into the meta_query so both apply.
 */
function hhv_grid_order( $args ) {
	$mq = isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array();
	if ( isset( $args['meta_key'] ) ) {
		$mq[] = array( 'key' => $args['meta_key'], 'value' => $args['meta_value'] ?? '' );
		unset( $args['meta_key'], $args['meta_value'] );
	}
	$mq[] = array(
		'relation' => 'OR',
		'hhv_grid' => array( 'key' => HHV_GRID_META, 'compare' => 'EXISTS', 'type' => 'DATETIME' ),
		array( 'key' => HHV_GRID_META, 'compare' => 'NOT EXISTS' ),
	);
	if ( count( $mq ) > 1 && ! isset( $mq['relation'] ) ) {
		$mq['relation'] = 'AND';
	}
	$args['meta_query'] = $mq;
	// Ties (bulk updates give many listings the same second) used to come back in a random order per page; the
	// lowest ID first makes the order fixed (it matched today's order on the most pages, checked 2026-11-29).
	$args['orderby']    = array( 'hhv_grid' => 'DESC', 'ID' => 'ASC' );
	unset( $args['order'] );
	return $args;
}

/** Sets a listing's grid date (default: now). Never touches the edit date. */
function hhv_grid_date_set( $id, $when = '' ) {
	update_post_meta( $id, HHV_GRID_META, $when ?: current_time( 'mysql' ) );
}

/** One-time seed: every listing without a grid date gets its current edit date. Returns how many were set. */
function hhv_grid_date_seed() {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT p.ID, p.post_modified FROM {$wpdb->posts} p
		 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
		 WHERE p.post_type = 'gd_place' AND p.post_status NOT IN ('auto-draft','inherit','trash') AND m.meta_id IS NULL",
		HHV_GRID_META
	) );
	foreach ( $rows as $r ) {
		add_post_meta( (int) $r->ID, HHV_GRID_META, $r->post_modified, true );
	}
	return count( $rows );
}

/** First publish (any route: dashboard, front end, scripts): a listing with no grid date gets one. */
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'gd_place' === $post->post_type && 'publish' === $new && ! metadata_exists( 'post', $post->ID, HHV_GRID_META ) ) {
		hhv_grid_date_set( $post->ID );
	}
}, 10, 3 );

/** An editor clicking Update on the dashboard edit screen moves the listing up, like before. Nothing else does. */
add_action( 'save_post_gd_place', function ( $id, $post ) {
	if ( wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || 'publish' !== $post->post_status ) {
		return;
	}
	if ( ! is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || defined( 'REST_REQUEST' ) ) {
		return;
	}
	if ( 'editpost' !== ( $_POST['action'] ?? '' ) || (int) ( $_POST['post_ID'] ?? 0 ) !== (int) $id || ! current_user_can( 'edit_others_posts' ) ) {
		return; // Only the classic edit screen's own Update button, by an editor or admin.
	}
	hhv_grid_date_set( $id );
}, 10, 2 );

/**
 * GeoDirectory data requests (wp-json, 0.2.43): GeoDirectory reads a listing query's sort setting as text and crashed
 * (strtolower on an array) on our list-style grid order, so /wp-json/wp/v2/pages/8810 + 8811 (browse tiles) gave a
 * server error. Hand GeoDirectory text instead ('' = no GeoDirectory sort), and put our own ORDER BY back afterwards,
 * so the order and counts stay exactly the same. Runs first (priority 1), before GeoDirectory's add-ons read it.
 */
function hhv_geodir_rest_orderby_store( $q, $set = null ) {
	static $keep = array();
	$k = spl_object_id( $q );
	if ( null !== $set ) {
		$keep[ $k ] = $set;
	}
	return $keep[ $k ] ?? null;
}
add_filter( 'geodir_rest_posts_order_sort_by_key', function ( $sort_by, $orderby, $post_type, $wp_query ) {
	if ( is_array( $sort_by ) && is_object( $wp_query ) ) {
		hhv_geodir_rest_orderby_store( $wp_query, (string) $orderby );
		return '';
	}
	return $sort_by;
}, 1, 4 );
add_filter( 'geodir_posts_order_by_sort', function ( $orderby, $sort_by, $table, $wp_query ) {
	$keep = is_object( $wp_query ) ? hhv_geodir_rest_orderby_store( $wp_query ) : null;
	return null !== $keep ? $keep : $orderby;
}, 99, 4 );
