<?php
/**
 * Sponsored Listings (0.2.62, plan: ~/hhv/sponsored/SPONSORED-LISTINGS-PLAN.md). Code name "hhv_ad" on purpose: the theme
 * already calls paid Featured venues "sponsor" (inc/sponsor.php, hhv_sponsor_*); the two never mix.
 *
 * Post type hhv_ad ("Sponsored" in wp-admin, pages at /sponsored/<name>/). A separate post type, not a venue: so sponsors
 * are never in venue grids, counts, maps, search, the Trending ranking, the Best page, the LVA feed or GeoDirectory's
 * pages, without exclusions anywhere else. Kept out of site search, both sitemaps (Rank Math + WordPress), and noindex.
 *
 * Fields (ACF, below): sponsor page content + the admin box "Sponsored placement": package (ron = Run of Network $500,
 * bundle = Bundle $1,000), start and end dates (Las Vegas dates, both included), target pages (empty = Run of Network),
 * paused.
 *
 * Spots ("slots"): grid = one card in the listing grid of a category (landing) page, after the 3rd venue card;
 * next = 1 of the 3 "Next round" cards on non Featured, non paused venue pages (the 2nd: Featured keeps its place);
 * post = Top Shelf posts (not the weekly 7-7-7 post), before "More from Top Shelf"; home = homepage, Bundle only.
 * Priority for a spot: targeted sponsors whose pages match win (tier 1); Run of Network (tier 2) fills in. Up to 3 each
 * (by start date). The page carries all of them and assets/js/track.js shows one per visit, taking turns (Cloudflare caches
 * the page). Cards carry their dates, so the browser also hides a campaign outside its dates; campaigns starting within
 * 31 days are already in the page and switch on by themselves (a Cloudflare purge is still needed after adding, pausing
 * or ending one early). Never on: Trending, voting, the Best page, Featured or paused venue pages, Advertise/checkout.
 *
 * Counting (table {prefix}hhv_stats, listing_id = the sponsor's post ID): ad_view_<slot>, ad_click_<slot>, ad_page_view,
 * ad_button (main button), ad_link (other outside links on the sponsor page). Monthly report: ~/hhv/sponsored/sponsor-report.py.
 */

const HHV_AD_TYPE    = 'hhv_ad';
const HHV_AD_SLOTS   = array( 'grid', 'next', 'post', 'home' );
const HHV_AD_PER     = 3;   // sponsors per spot, taking turns
const HHV_AD_AHEAD   = 31;  // days: campaigns starting this soon are already in cached pages
const HHV_AD_METRICS = array( 'ad_view_grid', 'ad_view_next', 'ad_view_post', 'ad_view_home', 'ad_click_grid', 'ad_click_next', 'ad_click_post', 'ad_click_home', 'ad_page_view', 'ad_button', 'ad_link' );

/* ---------- Post type ---------- */

add_action( 'init', function () {
	register_post_type( HHV_AD_TYPE, array(
		'labels'              => array(
			'name'          => 'Sponsored',
			'singular_name' => 'Sponsored listing',
			'add_new_item'  => 'Add sponsored listing',
			'edit_item'     => 'Edit sponsored listing',
			'all_items'     => 'All sponsored listings',
			'menu_name'     => 'Sponsored',
		),
		'public'              => true,
		'exclude_from_search' => true,
		'show_in_rest'        => false, // classic edit screen: the fields are all in ACF boxes
		'show_in_nav_menus'   => false,
		'has_archive'         => false,
		'menu_position'       => 25,
		'menu_icon'           => 'dashicons-megaphone',
		'supports'            => array( 'title', 'revisions' ),
		'rewrite'             => array( 'slug' => 'sponsored', 'with_front' => false ),
	) );
	if ( '1' !== get_option( 'hhv_ad_rewrite' ) && is_admin() ) { // once, so /sponsored/<name>/ works
		flush_rewrite_rules( false );
		update_option( 'hhv_ad_rewrite', '1', false );
	}
} );

// Noindex (Rank Math + WordPress), out of both sitemaps.
add_filter( 'rank_math/frontend/robots', function ( $robots ) {
	if ( is_singular( HHV_AD_TYPE ) ) {
		$robots['index'] = 'noindex';
	}
	return $robots;
} );
add_filter( 'wp_robots', function ( $robots ) {
	if ( is_singular( HHV_AD_TYPE ) ) {
		$robots['noindex'] = true;
	}
	return $robots;
} );
add_filter( 'rank_math/sitemap/exclude_post_type', fn( $exclude, $type ) => HHV_AD_TYPE === $type ? true : $exclude, 10, 2 );
add_filter( 'wp_sitemaps_post_types', function ( $types ) {
	unset( $types[ HHV_AD_TYPE ] );
	return $types;
} );

/* ---------- Fields ---------- */

add_action( 'acf/include_fields', function () {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}
	$f = fn( $name, $label, $type, $extra = array() ) => array_merge( array( 'key' => 'field_' . $name, 'name' => $name, 'label' => $label, 'type' => $type ), $extra );
	$img = fn( $name, $label, $help = '' ) => $f( $name, $label, 'image', array( 'return_format' => 'id', 'preview_size' => 'medium', 'library' => 'all', 'instructions' => $help ) );
	$loc = array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => HHV_AD_TYPE ) ) );

	$content = array(
		$f( 'hhv_ad_name', 'Sponsor name', 'text', array( 'required' => 1, 'maxlength' => 60, 'instructions' => 'As the public sees it, e.g. "Sample Brand". Shown in "Paid ad from [name]".' ) ),
		$img( 'hhv_ad_logo', 'Logo', 'Square or wide logo, PNG with a clear background is best.' ),
		$f( 'hhv_ad_headline', 'Headline', 'text', array( 'required' => 1, 'maxlength' => 60, 'instructions' => 'Card title and page title, up to about 45 characters (e.g. "Sample Brand Happy Hour Week").' ) ),
		$f( 'hhv_ad_offer', 'Offer line', 'text', array( 'maxlength' => 90, 'instructions' => 'Shown on the card and the page, up to about 80 characters (e.g. "2 for 1 Sample Spritz at partner bars, Mon to Fri 3 to 6 pm"). HHV style: no dashes, times as "3 to 6 pm".' ) ),
		$f( 'hhv_ad_desc', 'Short description', 'textarea', array( 'rows' => 4, 'maxlength' => 600, 'instructions' => 'A few sentences for the sponsor page.' ) ),
		$img( 'hhv_ad_hero', 'Hero photo', 'Card and page photo. At least 1200 px wide, landscape. No real venue logos the sponsor does not own.' ),
		$f( 'hhv_ad_code', 'Promo code (optional)', 'text', array( 'maxlength' => 40 ) ),
		$f( 'hhv_ad_button_text', 'Main button text', 'text', array( 'maxlength' => 30, 'placeholder' => 'Visit Sample Brand' ) ),
		$f( 'hhv_ad_button_url', 'Main button link', 'url', array( 'instructions' => 'The sponsor\'s own site. Opens in a new tab, marked as a paid link.' ) ),
		$f( 'hhv_ad_video', 'Video link (optional)', 'url', array( 'instructions' => 'A YouTube or Vimeo link.' ) ),
	);
	for ( $i = 1; $i <= 6; $i++ ) {
		$content[] = $img( 'hhv_ad_gallery_' . $i, 'Gallery photo ' . $i . ' (optional)' );
	}
	foreach ( array( 'instagram' => 'Instagram link', 'facebook' => 'Facebook link', 'tiktok' => 'TikTok link', 'youtube' => 'YouTube channel link', 'x' => 'X (Twitter) link' ) as $k => $label ) {
		$content[] = $f( 'hhv_ad_' . $k, $label . ' (optional)', 'url' );
	}
	$content[] = $f( 'hhv_ad_fine_print', 'Fine print', 'textarea', array( 'rows' => 4, 'instructions' => 'Required lines the sponsor supplies: 21+, responsible gaming and problem gambling help line, Nevada cannabis rules, offer terms. Check they are here before publishing.' ) );

	acf_add_local_field_group( array( 'key' => 'group_hhv_ad_content', 'title' => 'Sponsor page and card', 'location' => $loc, 'menu_order' => 0, 'fields' => $content ) );

	acf_add_local_field_group( array(
		'key'        => 'group_hhv_ad_place',
		'title'      => 'Sponsored placement (admin only)',
		'position'   => 'side',
		'location'   => $loc,
		'menu_order' => 0,
		'fields'     => array(
			$f( 'hhv_ad_package', 'Package', 'select', array( 'choices' => array( 'ron' => 'Website campaign: Run of Network ($500 a month)', 'bundle' => 'Bundle ($1,000 a month): website + homepage + newsletter + partner' ), 'default_value' => 'ron', 'required' => 1 ) ),
			$f( 'hhv_ad_start', 'Starts', 'date_picker', array( 'display_format' => 'M j, Y', 'return_format' => 'Ymd', 'first_day' => 0, 'required' => 1, 'instructions' => 'First day (Las Vegas time).' ) ),
			$f( 'hhv_ad_end', 'Ends', 'date_picker', array( 'display_format' => 'M j, Y', 'return_format' => 'Ymd', 'first_day' => 0, 'required' => 1, 'instructions' => 'Last day. Month to month: move it on each renewal.' ) ),
			$f( 'hhv_ad_targets', 'Target pages (optional)', 'post_object', array( 'post_type' => array( 'page' ), 'multiple' => 1, 'return_format' => 'id', 'allow_null' => 1, 'ui' => 1, 'instructions' => 'Empty = Run of Network (everywhere with a free spot). Chosen = only these area, vibe and menu pages and the venue pages they list.' ) ),
			$f( 'hhv_ad_paused', 'Paused', 'true_false', array( 'ui' => 1, 'instructions' => 'Stops the campaign without deleting it. Purge Cloudflare after changing.' ) ),
		),
	) );
} );

// The target picker only offers category (landing) pages, like Featured's "Landing pages: Our picks".
add_filter( 'acf/fields/post_object/query/key=field_hhv_ad_targets', function ( $args ) {
	$args['meta_query'] = array( array( 'key' => 'landing_type', 'compare' => 'EXISTS' ) );
	return $args;
} );

/* ---------- Data ---------- */

/** Las Vegas date as Y-m-d, $days from today. */
function hhv_ad_day( $days = 0 ) {
	return wp_date( 'Y-m-d', time() + $days * DAY_IN_SECONDS );
}

/** ACF date (Ymd) as Y-m-d, or ''. */
function hhv_ad_date( $raw ) {
	return preg_match( '/^(\d{4})-?(\d{2})-?(\d{2})$/', (string) $raw, $m ) ? "$m[1]-$m[2]-$m[3]" : '';
}

/** A sponsor's data, or null. */
function hhv_ad( $post ) {
	$post = get_post( $post );
	if ( ! $post || HHV_AD_TYPE !== $post->post_type ) {
		return null;
	}
	$m       = fn( $k ) => trim( (string) get_post_meta( $post->ID, $k, true ) );
	$img     = fn( $id, $size = 'large' ) => $id ? (string) wp_get_attachment_image_url( (int) $id, $size ) : '';
	$gallery = array();
	for ( $i = 1; $i <= 6; $i++ ) {
		if ( $m( 'hhv_ad_gallery_' . $i ) ) {
			$gallery[] = (int) $m( 'hhv_ad_gallery_' . $i );
		}
	}
	$social = array();
	foreach ( array( 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'x' => 'X' ) as $k => $label ) {
		if ( $m( 'hhv_ad_' . $k ) ) {
			$social[ $label ] = $m( 'hhv_ad_' . $k );
		}
	}
	$name = $m( 'hhv_ad_name' ) ?: get_the_title( $post );
	return array(
		'id'       => $post->ID,
		'status'   => $post->post_status,
		'url'      => get_permalink( $post ),
		'name'     => $name,
		'headline' => $m( 'hhv_ad_headline' ) ?: $name,
		'offer'    => $m( 'hhv_ad_offer' ),
		'desc'     => $m( 'hhv_ad_desc' ),
		'code'     => $m( 'hhv_ad_code' ),
		'logo'     => $img( $m( 'hhv_ad_logo' ), 'medium' ),
		'hero'     => $img( $m( 'hhv_ad_hero' ) ),
		'hero_id'  => (int) $m( 'hhv_ad_hero' ),
		'gallery'  => $gallery,
		'video'    => $m( 'hhv_ad_video' ),
		'btn_text' => $m( 'hhv_ad_button_text' ) ?: 'Visit ' . $name,
		'btn_url'  => $m( 'hhv_ad_button_url' ),
		'social'   => $social,
		'fine'     => $m( 'hhv_ad_fine_print' ),
		'package'  => 'bundle' === $m( 'hhv_ad_package' ) ? 'bundle' : 'ron',
		'start'    => hhv_ad_date( $m( 'hhv_ad_start' ) ),
		'end'      => hhv_ad_date( $m( 'hhv_ad_end' ) ),
		'targets'  => array_values( array_filter( array_map( 'intval', (array) get_post_meta( $post->ID, 'hhv_ad_targets', true ) ) ) ),
		'paused'   => (bool) get_post_meta( $post->ID, 'hhv_ad_paused', true ),
	);
}

/** Running today: published, not paused, start <= today <= end. */
function hhv_ad_running( $a, $day = null ) {
	$day = $day ?: hhv_ad_day();
	return $a && 'publish' === $a['status'] && ! $a['paused'] && $a['start'] && $a['end'] && $a['start'] <= $day && $day <= $a['end'];
}

/** Published, not paused sponsors that run today or start within HHV_AD_AHEAD days (cached once per request). */
function hhv_ads_live() {
	static $ads = null;
	if ( null !== $ads ) {
		return $ads;
	}
	$ads   = array();
	$today = hhv_ad_day();
	$soon  = hhv_ad_day( HHV_AD_AHEAD );
	foreach ( get_posts( array( 'post_type' => HHV_AD_TYPE, 'post_status' => 'publish', 'posts_per_page' => 50, 'no_found_rows' => true ) ) as $p ) {
		$a = hhv_ad( $p );
		if ( $a && ! $a['paused'] && $a['start'] && $a['end'] && $a['end'] >= $today && $a['start'] <= $soon && $a['end'] >= $a['start'] ) {
			$ads[] = $a;
		}
	}
	usort( $ads, fn( $x, $y ) => strcmp( $x['start'], $y['start'] ) ?: $x['id'] <=> $y['id'] ); // first come, first served
	return $ads;
}

/**
 * Sponsors for a spot: targeted ones matching $pages win; else Run of Network. Homepage: Bundle sponsors only.
 * $pages = category (landing) page IDs this spot belongs to.
 */
function hhv_ads_for( $slot, $pages = array() ) {
	if ( ! in_array( $slot, HHV_AD_SLOTS, true ) ) {
		return array();
	}
	$ads = hhv_ads_live();
	if ( 'home' === $slot ) {
		return array_map( fn( $a ) => $a + array( 'tier' => 2 ), array_slice( array_values( array_filter( $ads, fn( $a ) => 'bundle' === $a['package'] ) ), 0, HHV_AD_PER ) );
	}
	$pages    = array_map( 'intval', (array) $pages );
	$targeted = $pages ? array_filter( $ads, fn( $a ) => $a['targets'] && array_intersect( $a['targets'], $pages ) ) : array();
	$network  = array_filter( $ads, fn( $a ) => ! $a['targets'] );
	// Both groups go in the page (tier 1 = targeted, 2 = Run of Network); the browser shows tier 1 whenever one of them
	// runs that day, so Run of Network only fills in while no targeted campaign runs here.
	$tier = fn( $list, $t ) => array_map( fn( $a ) => $a + array( 'tier' => $t ), array_slice( array_values( $list ), 0, HHV_AD_PER ) );
	return array_merge( $tier( $targeted, 1 ), $tier( $network, 2 ) );
}

/** Pages where no sponsored card ever shows (on top of the slot rules). */
function hhv_ads_blocked_page() {
	if ( is_page( array( 'trending-happy-hours-las-vegas', 'best-las-vegas-happy-hours', 'advertise', 'claim-your-listing', 'advertiser-terms', 'venue-signup', 'venue-account', 'gp-checkout' ) ) ) {
		return true;
	}
	if ( is_singular( 'gd_place' ) ) {
		$id = get_queried_object_id();
		return hhv_is_paid( $id ) || hhv_is_paused( $id );
	}
	return false;
}

/* ---------- Card + spot markup ---------- */

/** The sponsored card: same size as a venue card, cream "Sponsored" pill, dashed frame. Links to the sponsor page. */
function hhv_ad_card( $a, $slot, $args = array() ) {
	$photo = $a['hero'] ?: $a['logo'];
	return sprintf(
		'<a class="hhv-card hhv-card--ad%1$s" href="%2$s" data-hhv-ad="%3$d" data-hhv-slot="%4$s" data-start="%5$s" data-end="%6$s" data-tier="%12$d"%7$s>'
		. '<span class="hhv-img">%8$s<span class="hhv-ad__pill">Sponsored</span></span>'
		. '<span class="hhv-eyebrow">Sponsored &middot; %9$s</span><span class="hhv-card__title">%10$s</span>%11$s'
		. '<span class="hhv-card__note hhv-ad__note">Paid ad from %9$s.</span></a>',
		! empty( $args['size'] ) ? ' hhv-card--' . esc_attr( $args['size'] ) : '',
		esc_url( $a['url'] ),
		(int) $a['id'],
		esc_attr( $slot ),
		esc_attr( $a['start'] ),
		esc_attr( $a['end'] ),
		! empty( $args['hidden'] ) ? ' hidden' : '',
		$photo ? sprintf( '<img src="%s" alt="" loading="lazy" decoding="async">', esc_url( $photo ) ) : '<span class="hhv-ad__noimg">' . esc_html( $a['name'] ) . '</span>',
		esc_html( $a['name'] ),
		esc_html( $a['headline'] ),
		$a['offer'] ? '<span class="hhv-deal">' . esc_html( $a['offer'] ) . '</span>' : '',
		(int) ( $a['tier'] ?? 2 )
	);
}

/**
 * One spot: all its sponsors (up to 3; the browser shows one per visit) plus an optional fallback card (HTML) shown when
 * none runs today. Without JavaScript the first sponsor running today shows. '' when there is nothing to show.
 */
function hhv_ad_slot( $slot, $pages = array(), $fallback = '', $args = array() ) {
	if ( hhv_ads_blocked_page() ) {
		return $fallback;
	}
	$ads = hhv_ads_for( $slot, $pages );
	if ( ! $ads ) {
		return $fallback;
	}
	$running = array_values( array_filter( $ads, 'hhv_ad_running' ) );
	$first   = $running ? $running[0]['id'] . '-' . $running[0]['tier'] : '';
	$shown   = (bool) $first;
	$html    = '';
	foreach ( $ads as $a ) {
		$on = $first === $a['id'] . '-' . $a['tier'];
		$html .= hhv_ad_card( $a, $slot, $args + array( 'hidden' => ! $on ) );
	}
	if ( $fallback ) {
		$html .= str_replace( '<a class="hhv-card', '<a data-hhv-fallback' . ( $shown ? ' hidden' : '' ) . ' class="hhv-card', $fallback );
	}
	return '<div class="hhv-adslot" data-hhv-adslot="' . esc_attr( $slot ) . '">' . $html . '</div>';
}

/** YouTube / Vimeo link -> privacy friendly embed address, or ''. */
function hhv_ad_video_embed( $url ) {
	if ( preg_match( '#(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $url, $m ) ) {
		return 'https://www.youtube-nocookie.com/embed/' . $m[1];
	}
	if ( preg_match( '#vimeo\.com/(?:video/)?(\d+)#', $url, $m ) ) {
		return 'https://player.vimeo.com/video/' . $m[1] . '?dnt=1';
	}
	return '';
}

/* ---------- Counting ---------- */

/** Adds sponsor counts: array( sponsor_id => array( metric => n ) ). Only published sponsors and known metrics. */
function hhv_ad_stats_add( $counts ) {
	global $wpdb;
	$ids = array_filter( array_map( 'absint', array_keys( $counts ) ) );
	if ( ! $ids || ! function_exists( 'hhv_stats_table' ) ) {
		return 0;
	}
	$valid = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND ID IN (" . implode( ',', $ids ) . ')', HHV_AD_TYPE ) ) );
	$day   = wp_date( 'Y-m-d' );
	$rows  = array();
	foreach ( $counts as $id => $metrics ) {
		if ( ! in_array( (int) $id, $valid, true ) ) {
			continue;
		}
		foreach ( (array) $metrics as $metric => $n ) {
			if ( in_array( $metric, HHV_AD_METRICS, true ) && (int) $n > 0 ) {
				$rows[] = $wpdb->prepare( '(%s,%d,%s,%d)', $day, $id, $metric, min( (int) $n, 20 ) );
			}
		}
	}
	if ( $rows ) {
		$wpdb->query( 'INSERT INTO ' . hhv_stats_table() . ' (day,listing_id,metric,n) VALUES ' . implode( ',', $rows ) . ' ON DUPLICATE KEY UPDATE n = n + VALUES(n)' );
	}
	return count( $rows );
}

/** From the track.js batch: a = {v: [[id, slot]], c: [[id, slot]], p: page id, b: [ids] (main button), l: [ids] (other links)}. */
function hhv_ad_stats_from_batch( $a ) {
	if ( ! is_array( $a ) ) {
		return;
	}
	$counts = array();
	$add    = function ( $id, $metric ) use ( &$counts ) {
		$id = absint( $id );
		if ( $id && in_array( $metric, HHV_AD_METRICS, true ) ) {
			$counts[ $id ][ $metric ] = ( $counts[ $id ][ $metric ] ?? 0 ) + 1;
		}
	};
	foreach ( array( 'v' => 'ad_view_', 'c' => 'ad_click_' ) as $k => $prefix ) {
		foreach ( array_slice( (array) ( $a[ $k ] ?? array() ), 0, 10 ) as $x ) {
			if ( is_array( $x ) ) {
				$add( $x[0] ?? 0, $prefix . sanitize_key( (string) ( $x[1] ?? '' ) ) );
			}
		}
	}
	if ( ! empty( $a['p'] ) ) {
		$add( $a['p'], 'ad_page_view' );
	}
	foreach ( array( 'b' => 'ad_button', 'l' => 'ad_link' ) as $k => $metric ) {
		foreach ( array_slice( (array) ( $a[ $k ] ?? array() ), 0, 5 ) as $id ) {
			$add( $id, $metric );
		}
	}
	hhv_ad_stats_add( $counts );
}

/** Sums per metric for a sponsor between two Las Vegas dates (Y-m-d, both included). */
function hhv_ad_totals( $id, $from, $to ) {
	global $wpdb;
	$out = array_fill_keys( HHV_AD_METRICS, 0 );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT metric, SUM(n) n FROM ' . hhv_stats_table() . ' WHERE listing_id = %d AND day BETWEEN %s AND %s GROUP BY metric', $id, $from, $to ) ) as $r ) {
		if ( isset( $out[ $r->metric ] ) ) {
			$out[ $r->metric ] = (int) $r->n;
		}
	}
	return $out;
}

/* ---------- wp-admin: list columns, status, stats box ---------- */

/** Plain-English status for the list and the edit screen. */
function hhv_ad_status_text( $a ) {
	$today = hhv_ad_day();
	if ( 'publish' !== $a['status'] ) {
		return 'Not published';
	}
	if ( $a['paused'] ) {
		return 'Paused';
	}
	if ( ! $a['start'] || ! $a['end'] ) {
		return 'Dates missing';
	}
	if ( $today < $a['start'] ) {
		return 'Starts ' . wp_date( 'M j', strtotime( $a['start'] . ' 12:00' ) );
	}
	return $today > $a['end'] ? 'Ended ' . wp_date( 'M j', strtotime( $a['end'] . ' 12:00' ) ) : 'Running to ' . wp_date( 'M j', strtotime( $a['end'] . ' 12:00' ) );
}

add_filter( 'manage_' . HHV_AD_TYPE . '_posts_columns', function ( $cols ) {
	return array_slice( $cols, 0, 2, true ) + array( 'hhv_ad_package' => 'Package', 'hhv_ad_status' => 'Status', 'hhv_ad_where' => 'Where' ) + array_slice( $cols, 2, null, true );
} );
add_action( 'manage_' . HHV_AD_TYPE . '_posts_custom_column', function ( $col, $id ) {
	$a = hhv_ad( $id );
	if ( 'hhv_ad_package' === $col ) {
		echo 'bundle' === $a['package'] ? 'Bundle ($1,000)' : 'Website ($500)';
	} elseif ( 'hhv_ad_status' === $col ) {
		echo esc_html( hhv_ad_status_text( $a ) );
	} elseif ( 'hhv_ad_where' === $col ) {
		echo $a['targets'] ? esc_html( implode( ', ', array_map( 'get_the_title', $a['targets'] ) ) ) : 'Run of Network' . ( 'bundle' === $a['package'] ? ' + homepage' : '' );
	}
}, 10, 2 );

add_action( 'add_meta_boxes_' . HHV_AD_TYPE, function () {
	add_meta_box( 'hhv-ad-stats', 'Stats (views and clicks)', function ( $post ) {
		$a = hhv_ad( $post );
		echo '<p><strong>' . esc_html( hhv_ad_status_text( $a ) ) . '</strong></p>';
		if ( ! function_exists( 'hhv_stats_table' ) || HHV_STATS_DB_VERSION !== get_option( 'hhv_stats_db' ) ) {
			echo '<p>Stats table not set up yet.</p>';
			return;
		}
		$w   = hhv_ad_totals( $post->ID, hhv_ad_day( -6 ), hhv_ad_day() );
		$m   = hhv_ad_totals( $post->ID, hhv_ad_day( -29 ), hhv_ad_day() );
		$sum = fn( $t, $p ) => array_sum( array_map( fn( $s ) => $t[ $p . $s ], HHV_AD_SLOTS ) );
		$rows = array( 'Card views' => array( $sum( $w, 'ad_view_' ), $sum( $m, 'ad_view_' ) ), 'Card clicks' => array( $sum( $w, 'ad_click_' ), $sum( $m, 'ad_click_' ) ), 'Sponsor page views' => array( $w['ad_page_view'], $m['ad_page_view'] ), 'Main button clicks' => array( $w['ad_button'], $m['ad_button'] ), 'Other link clicks' => array( $w['ad_link'], $m['ad_link'] ) );
		echo '<table class="widefat striped" style="border:0"><thead><tr><th></th><th>7 days</th><th>30 days</th></tr></thead><tbody>';
		foreach ( $rows as $label => $v ) {
			printf( '<tr><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( $label ), number_format_i18n( $v[0] ), number_format_i18n( $v[1] ) );
		}
		echo '</tbody></table><p class="description">Editors and bots are not counted. Monthly report: sponsor-report.py.</p>';
	}, HHV_AD_TYPE, 'side', 'low' );
} );

// Cloudflare: saving a sponsor refreshes its own page (the plugin does that); cards elsewhere need Purge Everything
// (see ~/hhv/sponsored/HOW-TO-ADD-A-SPONSOR.md).
