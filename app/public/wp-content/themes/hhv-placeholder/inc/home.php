<?php
/**
 * Homepage (templates/front-page.html): blocks hhv/home-picks, hhv/browse, then the blog cards ([hhv_blog_posts], inc/blog.php). Data: tools/home-setup.php.
 * hhv/home-video and hhv/home-newsletter-link are no longer on the homepage (kept for reuse; see notes/foodie-friday-video.md).
 */

/** The front page's ID (the block's post context, else the page set in Settings > Reading). */
function hhv_home_id( $block = null ) {
	return (int) ( $block->context['postId'] ?? 0 ) ?: (int) get_option( 'page_on_front' );
}

/** True when a listing is a paid placement that is still running ("Paid placement" ticked, "Sponsor until" not past). */
function hhv_is_paid( $id ) {
	return get_post_meta( $id, 'hhv_paid', true ) && hhv_placement_active( $id );
}

/** Paid listings: on from "Sponsor from" through "Sponsor until" (+3 grace days while renewing). Editorial picks never expire. */
function hhv_placement_active( $id ) {
	if ( hhv_is_paused( $id ) ) {
		return false; // "No Happy Hour" listings never show in placements.
	}
	if ( ! get_post_meta( $id, 'hhv_paid', true ) ) {
		return true;
	}
	$today = wp_date( 'Ymd' );
	$from  = (string) get_post_meta( $id, 'hhv_sponsor_from', true ); // Paid placements start on this day (inc/featured.php).
	if ( '' !== $from && $from > $today ) {
		return false;
	}
	$until = (string) get_post_meta( $id, 'hhv_sponsor_until', true ); // ACF date picker saves Ymd.
	if ( '' === $until || $until >= $today ) {
		return true;
	}
	// 3 grace days for a late or retried renewal while the subscription keeps renewing (cleared on cancel / refund / end).
	$grace = DateTime::createFromFormat( '!Ymd', $until );
	return get_post_meta( $id, 'hhv_sponsor_renews', true ) && $grace && $grace->modify( '+3 days' )->format( 'Ymd' ) >= $today;
}

/** Gold "Featured" tag text for a card in a placement spot: only for running paid placements. */
function hhv_paid_label( $id ) {
	return hhv_is_paid( $id ) ? 'Featured' : '';
}

/**
 * "Our recommendations": ticked "Homepage: Our Recommendations" listings (still running), by order number (1 first),
 * then the ones without a number, most recently edited first. $limit -1 = all of them.
 */
function hhv_home_picks( $limit = 3 ) {
	$ids = array_values( array_filter( get_posts( hhv_grid_order( array(
		'post_type'      => 'gd_place',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'meta_key'       => 'hhv_featured',
		'meta_value'     => '1',
		'fields'         => 'ids',
	) ) ), 'hhv_placement_active' ) ); // Grid order (inc/grid-order.php), not the edit date.
	$rank = array();
	foreach ( $ids as $i => $id ) {
		$n          = (int) get_post_meta( $id, 'hhv_home_order', true );
		$rank[ $id ] = array( $n > 0 ? 0 : 1, $n > 0 ? $n : 0, $i ); // numbered first, by number; then edit order.
	}
	usort( $ids, fn( $a, $b ) => $rank[ $a ] <=> $rank[ $b ] );
	return $limit < 0 ? $ids : array_slice( $ids, 0, $limit );
}

/** Image URL for a landing's big tile: its tile/featured image, else the photo of its featured or first venue. */
function hhv_landing_image_url( $l ) {
	if ( $l['image'] && ( $url = wp_get_attachment_image_url( $l['image'], 'large' ) ) ) {
		return $url;
	}
	$venue = hhv_landing_featured( $l + array( 'mode' => 'page' ) );
	$v     = $venue ? hhv_venue( $venue ) : null;
	return $v['image'] ?? '';
}

/**
 * Landings for a "Browse by ..." section: array of array( landing, count ) in menu order. Hides tiles with no venues and
 * tiles that count the whole site (no real filter). Locations are only the main areas (top-level gd_placecategory terms).
 */
function hhv_browse_items( $type ) {
	$site = (int) wp_count_posts( 'gd_place' )->publish;
	$out  = array();
	foreach ( hhv_main_landings( $type ) as $l ) {
		if ( 'location' === $type ) {
			$top = array_filter( $l['areas'], fn( $id ) => ( $t = get_term( $id, 'gd_placecategory' ) ) instanceof WP_Term && ! $t->parent );
			if ( ! $l['areas'] || count( $top ) !== count( $l['areas'] ) ) {
				continue;
			}
		}
		$n = hhv_landing_count( $l );
		if ( $n && $n < $site ) {
			$out[] = array( $l, $n );
		}
	}
	return $out;
}
