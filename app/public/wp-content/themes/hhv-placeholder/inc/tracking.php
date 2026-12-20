<?php
/**
 * Listing stats (approved 2026-11-30): daily counts per listing, collected by assets/js/track.js and sent in one small
 * batch per page view (navigator.sendBeacon) to POST /wp-json/hhv/v1/t. Works with Cloudflare APO: the page itself
 * stays cached, the batch is a POST (never cached). No cookies, no personal data, no IP stored.
 *
 * Metrics (table {prefix}hhv_stats: day, listing_id, metric, n; day in Las Vegas time):
 *   card_view     a listing card was at least half on screen (homepage, area/vibe/menu grids, picks, Next round)
 *   card_click    a listing card was clicked
 *   page_view     the listing page was opened
 *   click_website | click_instagram | click_reservations | click_phone | click_directions | click_other
 *                 outside links on the listing page (type from data-hhv-link, else from the address)
 *   vote          a Top 7 vote for the listing (inc/trending.php)
 *   share | download | copy_link | follow   Top 7 page, after voting: share image shared / downloaded, link copied,
 *                 "Follow @happyhourvegas" clicked (listing = the visitor's pick)
 *   share_listing the Share button on the listing page was used (shared, not just tapped)
 *   share_tap     "Share to your Story" tapped on the Top 7 page (share = the share sheet completed) (0.2.58)
 *   ad_*          Sponsored Listings (0.2.62): listing_id = the sponsor's post ID (type hhv_ad), see inc/ads.php
 * Page visits (0.2.58, table {prefix}hhv_page_stats: day, page, source, metric, n) for the weekly 7-7-7 scorecard:
 *   page   trending | best | post (a weekly post tagged top-7-trending) | home (homepage strip clicks only)
 *          | l<ID> = a category (landing) page, e.g. l1234 (0.2.60, for Sponsored Listings ad space numbers)
 *   source google | instagram | newsletter | strip (came from the homepage strip) | other  (utm_source first, then the
 *          referrer; no cookies: the strip flag lives in sessionStorage for one hop)
 *   metric view | strip_click
 * Not counted: logged-in editors/admins, obvious bots, more than 120 batches per visitor per 10 minutes.
 * Google Analytics 4 (gtag on live, via the WPCode header) gets the outside-link clicks + listing views as events from
 * track.js; card views stay in this table only (one GA event per card would flood GA).
 * "Stats" box on the listing edit screen: last 7 / 30 days.
 */

const HHV_STATS_DB_VERSION = '1';
const HHV_STATS_METRICS    = array( 'card_view', 'card_click', 'page_view', 'click_website', 'click_instagram', 'click_reservations', 'click_phone', 'click_directions', 'click_other', 'vote', 'share', 'download', 'copy_link', 'follow', 'share_listing', 'share_tap' );
const HHV_STATS_EVENTS     = array( 'share', 'download', 'copy_link', 'follow', 'share_listing', 'share_tap' ); // Top 7 Trending page (assets/js/trending.js); 'vote' is counted by the vote endpoint (inc/trending.php).

function hhv_stats_table() {
	return $GLOBALS['wpdb']->prefix . 'hhv_stats';
}

/** Creates / updates the table once per version (runs in the dashboard and in WP-CLI). */
function hhv_stats_install() {
	if ( HHV_STATS_DB_VERSION === get_option( 'hhv_stats_db' ) ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( 'CREATE TABLE ' . hhv_stats_table() . " (
		day date NOT NULL,
		listing_id bigint(20) unsigned NOT NULL,
		metric varchar(24) NOT NULL,
		n int(10) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (day,listing_id,metric),
		KEY listing_day (listing_id,day)
	) {$wpdb->get_charset_collate()};" );
	update_option( 'hhv_stats_db', HHV_STATS_DB_VERSION, false );
}
add_action( 'admin_init', 'hhv_stats_install' );

/** Adds counts: $counts = array( listing_id => array( metric => n ) ). Unknown / unpublished listings are skipped. */
function hhv_stats_add( $counts ) {
	global $wpdb;
	$ids = array_filter( array_map( 'absint', array_keys( $counts ) ) );
	if ( ! $ids ) {
		return 0;
	}
	$valid = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'gd_place' AND post_status = 'publish' AND ID IN (" . implode( ',', $ids ) . ')' ) );
	$day   = wp_date( 'Y-m-d' );
	$rows  = array();
	foreach ( $counts as $id => $metrics ) {
		if ( ! in_array( (int) $id, $valid, true ) ) {
			continue;
		}
		foreach ( (array) $metrics as $metric => $n ) {
			if ( in_array( $metric, HHV_STATS_METRICS, true ) && (int) $n > 0 ) {
				$rows[] = $wpdb->prepare( '(%s,%d,%s,%d)', $day, $id, $metric, min( (int) $n, 50 ) );
			}
		}
	}
	if ( $rows ) {
		$wpdb->query( 'INSERT INTO ' . hhv_stats_table() . ' (day,listing_id,metric,n) VALUES ' . implode( ',', $rows ) . ' ON DUPLICATE KEY UPDATE n = n + VALUES(n)' );
	}
	return count( $rows );
}

/** The beacon endpoint. Body (JSON): {"p": listing page id or 0, "c": [card ids seen], "k": [card ids clicked], "o": [[id, type], ...], "e": [[id, event], ...]}. */
add_action( 'rest_api_init', function () {
	register_rest_route( 'hhv/v1', '/t', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $req ) {
			$skip = new WP_REST_Response( null, 204 );
			$ua   = (string) $req->get_header( 'user_agent' );
			if ( '' === $ua || preg_match( '/bot|crawl|spider|slurp|preview|headless|lighthouse|monitor|curl|wget|python|httpclient|facebookexternalhit/i', $ua ) ) {
				return $skip;
			}
			if ( is_user_logged_in() && current_user_can( 'edit_others_posts' ) ) {
				return $skip; // Editors checking pages don't count.
			}
			$who  = substr( hash( 'sha256', ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '' ) . wp_salt( 'nonce' ) . wp_date( 'Ymd' ) ), 0, 16 );
			$hits = (int) get_transient( 'hhv_t_' . $who );
			if ( $hits >= 120 ) {
				return $skip;
			}
			set_transient( 'hhv_t_' . $who, $hits + 1, 10 * MINUTE_IN_SECONDS );
			$b = json_decode( (string) $req->get_body(), true );
			if ( ! is_array( $b ) ) {
				return $skip;
			}
			$counts = array();
			$add    = function ( $id, $metric ) use ( &$counts ) {
				$id = absint( $id );
				if ( $id ) {
					$counts[ $id ][ $metric ] = ( $counts[ $id ][ $metric ] ?? 0 ) + 1;
				}
			};
			if ( ! empty( $b['p'] ) ) {
				$add( $b['p'], 'page_view' );
			}
			foreach ( array_slice( array_unique( array_map( 'absint', (array) ( $b['c'] ?? array() ) ) ), 0, 80 ) as $id ) {
				$add( $id, 'card_view' );
			}
			foreach ( array_slice( array_map( 'absint', (array) ( $b['k'] ?? array() ) ), 0, 10 ) as $id ) {
				$add( $id, 'card_click' );
			}
			foreach ( array_slice( (array) ( $b['o'] ?? array() ), 0, 20 ) as $o ) {
				$type = is_array( $o ) ? sanitize_key( (string) ( $o[1] ?? '' ) ) : '';
				if ( in_array( 'click_' . $type, HHV_STATS_METRICS, true ) ) {
					$add( $o[0] ?? 0, 'click_' . $type );
				}
			}
			foreach ( array_slice( (array) ( $b['e'] ?? array() ), 0, 10 ) as $e ) {
				$type = is_array( $e ) ? sanitize_key( (string) ( $e[1] ?? '' ) ) : '';
				if ( in_array( $type, HHV_STATS_EVENTS, true ) ) {
					$add( $e[0] ?? 0, $type );
				}
			}
			hhv_stats_add( $counts );
			if ( isset( $b['v'] ) && is_array( $b['v'] ) ) { // page visit + where it came from
				hhv_page_stats_add( (string) ( $b['v'][0] ?? '' ), (string) ( $b['v'][1] ?? '' ), 'view' );
			}
			if ( function_exists( 'hhv_ad_stats_from_batch' ) ) { // Sponsored Listings (0.2.62, inc/ads.php)
				hhv_ad_stats_from_batch( $b['a'] ?? null );
			}
			for ( $i = 0; $i < min( 5, absint( $b['s'] ?? 0 ) ); $i++ ) { // homepage strip clicks
				hhv_page_stats_add( 'home', 'strip', 'strip_click' );
			}
			return $skip;
		},
	) );
} );

/** Sums per metric for a listing over the last $days days (today included). */
function hhv_stats_totals( $listing, $days ) {
	global $wpdb;
	$from = wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
	$out  = array_fill_keys( HHV_STATS_METRICS, 0 );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT metric, SUM(n) n FROM ' . hhv_stats_table() . ' WHERE listing_id = %d AND day >= %s GROUP BY metric', $listing, $from ) ) as $r ) {
		$out[ $r->metric ] = (int) $r->n;
	}
	return $out;
}

/** "Stats" box on the listing edit screen. */
add_action( 'add_meta_boxes_gd_place', function () {
	add_meta_box( 'hhv-stats', 'Stats (views and clicks)', function ( $post ) {
		if ( HHV_STATS_DB_VERSION !== get_option( 'hhv_stats_db' ) ) {
			echo '<p>Stats table not set up yet.</p>';
			return;
		}
		$labels = array( 'card_view' => 'Card views', 'card_click' => 'Card clicks', 'page_view' => 'Listing page views', 'click_website' => 'Website clicks', 'click_instagram' => 'Instagram clicks', 'click_reservations' => 'Reservation clicks', 'click_phone' => 'Phone taps', 'click_directions' => 'Directions clicks', 'click_other' => 'Other link clicks', 'vote' => 'Top 7 votes', 'share' => 'Top 7 shares', 'download' => 'Top 7 image downloads', 'copy_link' => 'Top 7 link copies', 'follow' => 'Top 7 follow clicks', 'share_listing' => 'Listing page shares', 'share_tap' => 'Top 7 share taps' );
		$w = hhv_stats_totals( $post->ID, 7 );
		$m = hhv_stats_totals( $post->ID, 30 );
		echo '<table class="widefat striped" style="border:0"><thead><tr><th></th><th>7 days</th><th>30 days</th></tr></thead><tbody>';
		foreach ( $labels as $k => $label ) {
			printf( '<tr><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( $label ), number_format_i18n( $w[ $k ] ), number_format_i18n( $m[ $k ] ) );
		}
		echo '</tbody></table><p class="description">Counted since tracking started. Editors and bots are not counted.</p>';
	}, 'gd_place', 'side', 'low' );
} );

/**
 * Type of an outside link by its address: instagram | reservations | directions | phone | '' (unknown).
 * The booking site list matches assets/js/track.js (RESERVE).
 */
function hhv_stats_link_type( $url ) {
	$u = strtolower( trim( (string) $url ) );
	if ( 0 === strpos( $u, 'tel:' ) ) {
		return 'phone';
	}
	if ( preg_match( '#^https?://([a-z0-9-]+\.)?(instagram\.com|instagr\.am)(/|$)#', $u ) ) {
		return 'instagram';
	}
	if ( preg_match( '#^https?://([a-z0-9-]+\.)*(opentable\.com|resy\.com|sevenrooms\.com|exploretock\.com|tock\.com|toasttab\.com|tablein\.com|bookatable\.com|wisely\.io|yelp\.com/reservations)#', $u ) ) {
		return 'reservations';
	}
	if ( preg_match( '#^https?://(www\.)?(google\.[a-z.]+/maps|maps\.google\.|goo\.gl/maps|maps\.app\.goo\.gl|maps\.apple\.com)#', $u ) ) {
		return 'directions';
	}
	return '';
}

/** Labels Instagram / booking / map / phone links inside a listing's own text with data-hhv-link (counted by type). */
function hhv_stats_label_links( $html ) {
	if ( false === stripos( $html, '<a ' ) ) {
		return $html;
	}
	return preg_replace_callback( '#<a\s([^>]*?)href=(["\'])([^"\']+)\2([^>]*)>#i', function ( $m ) {
		if ( false !== stripos( $m[0], 'data-hhv-link' ) || ! ( $type = hhv_stats_link_type( html_entity_decode( $m[3] ) ) ) ) {
			return $m[0];
		}
		return '<a ' . $m[1] . 'href=' . $m[2] . $m[3] . $m[2] . $m[4] . ' data-hhv-link="' . esc_attr( $type ) . '">';
	}, $html );
}
add_filter( 'the_content', function ( $content ) {
	return is_singular( 'gd_place' ) && in_the_loop() ? hhv_stats_label_links( $content ) : $content;
}, 20 );
add_filter( 'render_block', function ( $html, $block ) { // Listing blocks print the description and menu text themselves.
	return is_singular( 'gd_place' ) && 0 === strpos( (string) ( $block['blockName'] ?? '' ), 'hhv/venue-' ) ? hhv_stats_label_links( $html ) : $html;
}, 20, 2 );

/** Tells track.js where to send (the script itself is enqueued with every theme script, assets/js/*). */
add_action( 'wp_enqueue_scripts', function () {
	wp_add_inline_script( 'hhv-track', 'window.hhvTrack = ' . wp_json_encode( array( 'url' => esc_url_raw( rest_url( 'hhv/v1/t' ) ), 'page' => hhv_page_stats_key() ) ) . ';', 'before' );
}, 20 );

/* ---------- Page visits for the weekly 7-7-7 scorecard (0.2.58) ---------- */

const HHV_PAGE_STATS_DB      = '1';
const HHV_PAGE_STATS_PAGES   = array( 'trending', 'best', 'post', 'home' );
const HHV_PAGE_STATS_SOURCES = array( 'google', 'instagram', 'newsletter', 'strip', 'other' );

function hhv_page_stats_table() {
	return $GLOBALS['wpdb']->prefix . 'hhv_page_stats';
}

function hhv_page_stats_install() {
	if ( HHV_PAGE_STATS_DB === get_option( 'hhv_page_stats_db' ) ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( 'CREATE TABLE ' . hhv_page_stats_table() . " (
		day date NOT NULL,
		page varchar(16) NOT NULL,
		source varchar(16) NOT NULL,
		metric varchar(16) NOT NULL,
		n int(10) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (day,page,source,metric)
	) {$wpdb->get_charset_collate()};" );
	update_option( 'hhv_page_stats_db', HHV_PAGE_STATS_DB, false );
}
add_action( 'admin_init', 'hhv_page_stats_install' );

function hhv_page_stats_add( $page, $source, $metric ) {
	global $wpdb;
	if ( ! ( in_array( $page, HHV_PAGE_STATS_PAGES, true ) || hhv_page_stats_is_landing_key( $page ) ) || ! in_array( $source, HHV_PAGE_STATS_SOURCES, true ) || ! in_array( $metric, array( 'view', 'strip_click' ), true ) || HHV_PAGE_STATS_DB !== get_option( 'hhv_page_stats_db' ) ) {
		return;
	}
	$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . hhv_page_stats_table() . ' (day,page,source,metric,n) VALUES (%s,%s,%s,%s,1) ON DUPLICATE KEY UPDATE n = n + 1', wp_date( 'Y-m-d' ), $page, $source, $metric ) );
}

/** True for "l<ID>" when ID is a published category (landing) page. */
function hhv_page_stats_is_landing_key( $page ) {
	if ( ! preg_match( '/^l([0-9]{1,10})$/', (string) $page, $m ) ) {
		return false;
	}
	$p = get_post( (int) $m[1] );
	return $p && 'page' === $p->post_type && 'publish' === $p->post_status && 'page-landing' === get_page_template_slug( $p );
}

/** Which scorecard page this is (printed into the cached page for track.js), or ''. */
function hhv_page_stats_key() {
	if ( is_page( HHV_TREND_SLUG ) ) {
		return 'trending';
	}
	if ( is_page( 'best-las-vegas-happy-hours' ) ) {
		return 'best';
	}
	if ( is_singular( 'post' ) && has_tag( 'top-7-trending', get_queried_object_id() ) ) {
		return 'post';
	}
	if ( hhv_is_landing_page() ) {
		return 'l' . get_queried_object_id(); // category page views per page (0.2.60)
	}
	return '';
}
