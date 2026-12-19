<?php
/**
 * Top 7 Trending (0.2.52): data helpers, one tap votes, site wide badges, Instagram post setting.
 *
 * Data: the Trending page (slug trending-happy-hours-las-vegas) keeps the weekly ranking result in page meta hhv_trending:
 *   {"updated":"Y-m-d","week":"start:end","items":[{"id","note","deal"}] (the 7),"almost":[{"id","deal"}] (#8 to #10),"new":[ids]}
 * "updated" is the list's key: votes belong to the list that was on the page when they were cast.
 *
 * Votes (table {prefix}hhv_votes): list, listing_id, voter (salted hash of the hhv_vid cookie), iphash (salted hash of the
 * IP + list, never the raw IP), created, credit (only if the visitor types a name). One vote per cookie per list, at most
 * HHV_VOTE_PER_IP votes per connection per list (shared wifi, phone carriers). Honeypot field "website" for bots.
 * REST: GET/POST /wp-json/hhv/v1/vote, POST /wp-json/hhv/v1/vote/credit. Responses are never cached (no-store headers
 * for browsers and Cloudflare).
 *
 * The week (model of Dec 15 2026, ~/hhv/TRENDING-HOW.md), Las Vegas time. ONE winner a week (since 0.2.55): the listing
 * with the most votes is "Best Las Vegas Happy Hour of the week, voted by you" (Andrew picks the other newsletter spots).
 *   Tuesday evening   the new 7 is saved (trending-rank.php save=): voting opens right away and runs to the Monday after,
 *                     11:59 pm (meta "closes", default = first Monday after "updated").
 *   closed            after that Monday until the next 7 is saved: "Voting is closed. The Best Happy Hour of the week is
 *                     revealed in Wednesday's newsletter."
 *   winner            trending-top3.php saves the list's winner (page meta hhv_trending_top3, a history list kept forever
 *                     for the Best page: {list, revealed, final_total, final, top3:[{id, votes, pct, credit, deal}]};
 *                     the key keeps its old name, only top3[0] counts). Shown from the "revealed" Wednesday until a newer
 *                     7 is saved after it (next Tuesday evening): "Last week's Best Happy Hour" at the top of the
 *                     Trending page, "Best Happy Hour this week" badges on its cards and listing page, "Voted in by [name]".
 *   Best page         /best-las-vegas-happy-hours/ (blocks/trending-best): every revealed winner, newest first.
 * Option hhv_vote_test_state = open | closed | results forces the vote phase (results = open + the latest winners shown
 * whatever the dates). Staging tests only, never on live.
 *
 * Special edition (0.2.61, Best of 2026): hhv_trending may carry "special": {"key":"best-2026","year":2026,"title",
 *   "intro","disclosure"} and its own "closes" (Dec 30). The Trending page, homepage strip, badges, vote box, share image
 *   and closed message then use the special wording ("Best Happy Hour of 2026"); the weekly "Can't be bought" line is
 *   hidden; "disclosure" shows as small print while a paid Featured listing is in the 7. Its winner is NOT a weekly winner:
 *   trending-top3.php year=2026 saves it in page meta hhv_best_year (newest first, kept forever):
 *   [{year, list, revealed, until, id, votes, site, instagram, pct, credit, deal}]. From "revealed" (Dec 31) it heads the
 *   Best page ("Best Las Vegas Happy Hour of 2026") and its cards and listing page carry a "Best of 2026" badge through
 *   "until" (Dec 31 of the next year).
 */

const HHV_TREND_SLUG     = 'trending-happy-hours-las-vegas';
const HHV_VOTES_DB       = '1';
const HHV_VOTE_PER_IP    = 3;
const HHV_INSTAGRAM      = 'happyhourvegas'; // Same account as the header Instagram link.

/** The Trending page (cached per request). */
function hhv_trending_page() {
	static $page = false;
	if ( false === $page ) {
		$page = get_page_by_path( HHV_TREND_SLUG ) ?: null;
	}
	return $page;
}

/** This week's ranking result, with unpublished / paused listings dropped. */
function hhv_trending_data() {
	static $data = null;
	if ( null !== $data ) {
		return $data;
	}
	$page = hhv_trending_page();
	$raw  = $page ? json_decode( (string) get_post_meta( $page->ID, 'hhv_trending', true ), true ) : null;
	$ok   = fn( $i ) => ! empty( $i['id'] ) && 'gd_place' === get_post_type( $i['id'] ) && 'publish' === get_post_status( $i['id'] ) && ! hhv_is_paused( $i['id'] );
	$data = array(
		'updated' => (string) ( $raw['updated'] ?? '' ),
		'week'    => (string) ( $raw['week'] ?? '' ),
		'items'   => array_values( array_filter( (array) ( $raw['items'] ?? array() ), $ok ) ),
		'almost'  => array_values( array_filter( (array) ( $raw['almost'] ?? array() ), $ok ) ),
		'new'     => array_values( array_filter( (array) ( $raw['new'] ?? array() ), fn( $id ) => $ok( array( 'id' => $id ) ) ) ),
		'closes'  => (string) ( $raw['closes'] ?? '' ),
		'special' => is_array( $raw['special'] ?? null ) && ! empty( $raw['special']['year'] ) ? $raw['special'] : null,
	);
	if ( ! $data['closes'] && $data['updated'] ) { // the first Monday after the list went live
		$data['closes'] = wp_date( 'Y-m-d', strtotime( 'next monday', strtotime( $data['updated'] . ' 12:00' ) ) );
	}
	return $data;
}

/** Rank (1 to 7) of a listing on this week's list, else 0. */
function hhv_trending_rank( $id ) {
	foreach ( hhv_trending_data()['items'] as $n => $i ) {
		if ( (int) $i['id'] === (int) $id ) {
			return $n + 1;
		}
	}
	return 0;
}

function hhv_trending_url() {
	$page = hhv_trending_page();
	return $page ? get_permalink( $page ) : home_url( '/' . HHV_TREND_SLUG . '/' );
}

/** Vote phase of the 7 on the page: open | closed (see the top of this file). */
function hhv_trending_phase() {
	static $phase = null;
	if ( null !== $phase ) {
		return $phase;
	}
	$test = (string) get_option( 'hhv_vote_test_state' );
	if ( in_array( $test, array( 'open', 'closed', 'results' ), true ) ) {
		return $phase = 'closed' === $test ? 'closed' : 'open';
	}
	$d     = hhv_trending_data();
	$today = wp_date( 'Y-m-d' );
	return $phase = $d['items'] && $d['updated'] <= $today && $today <= $d['closes'] ? 'open' : 'closed';
}

/** The special edition on the page (Best of YEAR), or null. */
function hhv_trending_special() {
	return hhv_trending_data()['special'];
}

/** "of the week" or "of 2026": what the vote crowns (wording on the page, box, share image). */
function hhv_trending_prize() {
	$sp = hhv_trending_special();
	return $sp ? 'Best Happy Hour of ' . (int) $sp['year'] : 'Best Happy Hour of the week';
}

/** Message once voting has closed. */
function hhv_trending_closed_msg() {
	$sp = hhv_trending_special();
	if ( ! $sp ) {
		return 'Voting is closed. The Best Happy Hour of the week is revealed in Wednesday\'s newsletter.';
	}
	return hhv_trending_year_winner( (int) $sp['year'] )
		? 'Voting is closed. Meet the Best Las Vegas Happy Hour of ' . (int) $sp['year'] . '.'
		: 'Voting is closed. The Best Las Vegas Happy Hour of ' . (int) $sp['year'] . ' is revealed on New Year\'s Eve.';
}

/** Every revealed Best of YEAR winner, newest first: [{year, list, revealed, until, id, votes, pct, credit, deal}]. */
function hhv_trending_year_winners() {
	static $h = null;
	if ( null !== $h ) {
		return $h;
	}
	$h    = array();
	$page = hhv_trending_page();
	$all  = $page ? json_decode( (string) get_post_meta( $page->ID, 'hhv_best_year', true ), true ) : null;
	$test = 'results' === get_option( 'hhv_vote_test_state' );
	$today = wp_date( 'Y-m-d' );
	foreach ( is_array( $all ) ? $all : array() as $e ) {
		$rev = (string) ( $e['revealed'] ?? '' );
		if ( empty( $e['id'] ) || empty( $e['year'] ) || ! ( $test || ( $rev && $rev <= $today ) ) || 'publish' !== get_post_status( $e['id'] ) || hhv_is_paused( $e['id'] ) ) {
			continue;
		}
		$h[] = array( 'year' => (int) $e['year'], 'list' => (string) ( $e['list'] ?? '' ), 'revealed' => $rev, 'until' => (string) ( $e['until'] ?? ( (int) $e['year'] + 1 ) . '-12-31' ), 'id' => (int) $e['id'], 'votes' => (int) ( $e['votes'] ?? 0 ), 'pct' => (int) ( $e['pct'] ?? 0 ), 'credit' => trim( (string) ( $e['credit'] ?? '' ) ), 'deal' => (string) ( $e['deal'] ?? '' ) );
	}
	usort( $h, fn( $a, $b ) => $b['year'] <=> $a['year'] );
	return $h;
}

/** The revealed winner of one year, or null. */
function hhv_trending_year_winner( $year ) {
	foreach ( hhv_trending_year_winners() as $w ) {
		if ( (int) $year === $w['year'] ) {
			return $w;
		}
	}
	return null;
}

/** Year of the "Best of YEAR" badge a listing carries today (revealed to until), else 0. */
function hhv_trending_best_of_year( $id ) {
	$today = wp_date( 'Y-m-d' );
	foreach ( hhv_trending_year_winners() as $w ) {
		if ( (int) $id === $w['id'] && ( 'results' === get_option( 'hhv_vote_test_state' ) || $today <= $w['until'] ) ) {
			return $w['year'];
		}
	}
	return 0;
}

/** Every revealed winner, newest first: [{list, revealed, week, id, votes, pct, credit, deal}] (the Best page). */
function hhv_trending_winner_history() {
	static $h = null;
	if ( null !== $h ) {
		return $h;
	}
	$h    = array();
	$page = hhv_trending_page();
	$all  = $page ? json_decode( (string) get_post_meta( $page->ID, 'hhv_trending_top3', true ), true ) : null;
	if ( ! is_array( $all ) ) {
		return $h;
	}
	$force = 'results' === get_option( 'hhv_vote_test_state' );
	$today = wp_date( 'Y-m-d' );
	foreach ( $all as $e ) {
		$w   = $e['top3'][0] ?? null;
		$rev = (string) ( $e['revealed'] ?? '' );
		if ( ! $w || empty( $w['id'] ) || ! ( $force || ( $rev && $rev <= $today ) ) ) {
			continue;
		}
		if ( 'publish' !== get_post_status( $w['id'] ) || hhv_is_paused( $w['id'] ) ) {
			continue;
		}
		$h[] = array( 'list' => (string) ( $e['list'] ?? '' ), 'revealed' => $rev, 'id' => (int) $w['id'], 'votes' => (int) ( $w['votes'] ?? 0 ), 'pct' => (int) ( $w['pct'] ?? 0 ), 'credit' => trim( (string) ( $w['credit'] ?? '' ) ), 'deal' => (string) ( $w['deal'] ?? '' ) );
	}
	usort( $h, fn( $a, $b ) => strcmp( $b['revealed'], $a['revealed'] ) ?: strcmp( $b['list'], $a['list'] ) );
	return $h;
}

/** Last week's winner on show, or null: from its reveal day until a newer 7 is saved after it. */
function hhv_trending_winner() {
	static $w = false;
	if ( false !== $w ) {
		return $w;
	}
	$w    = null;
	$hist = hhv_trending_winner_history();
	$list = hhv_trending_data()['updated'];
	if ( $hist && ( 'results' === get_option( 'hhv_vote_test_state' ) || $list <= $hist[0]['revealed'] ) ) {
		$w = $hist[0];
	}
	return $w;
}

/** Is the listing last week's winner on show? */
function hhv_trending_is_winner( $id ) {
	$w = hhv_trending_winner();
	return $w && (int) $w['id'] === (int) $id;
}

/** "Voted in by NAME" when the winner's voter opted in, else ''. */
function hhv_trending_voted_in( $w ) {
	return $w && '' !== $w['credit'] ? 'Voted in by ' . $w['credit'] : '';
}

/** The Best page, when it is published (the How it works link appears then). */
function hhv_trending_best_url() {
	$p = get_page_by_path( 'best-las-vegas-happy-hours' );
	return $p && 'publish' === $p->post_status ? get_permalink( $p ) : '';
}

/**
 * "Trending #3 this week" badge, or "Best Happy Hour this week" for last week's winner on show (dark, gold outline:
 * solid gold means paid). $winner_only: only the winner badge (cards on the Trending page, which show the rank number).
 */
function hhv_trending_badge( $id, $tag = 'span', $winner_only = false ) {
	$year = hhv_trending_best_of_year( $id ); // "Best of 2026" (0.2.61) outranks the weekly badges
	$n    = hhv_trending_rank( $id );
	$win  = $year || hhv_trending_is_winner( $id );
	if ( ( ! $n && ! $win ) || ( $winner_only && ! $win ) ) {
		return '';
	}
	$sp   = hhv_trending_special();
	$text = $year ? 'Best of ' . $year : ( $win ? 'Best Happy Hour this week' : ( $sp ? 'Best of ' . (int) $sp['year'] . ' finalist' : 'Trending #' . $n . ' this week' ) );
	$href = $year ? ( hhv_trending_best_url() ?: hhv_trending_url() ) . '#best-of-' . $year : hhv_trending_url() . ( $win ? '#best' : '' );
	return 'a' === $tag
		? '<a class="hhv-trendtag' . ( $win ? ' hhv-trendtag--best' : '' ) . '" href="' . esc_url( $href ) . '">' . esc_html( $text ) . '</a>'
		: '<span class="hhv-trendtag' . ( $win ? ' hhv-trendtag--best' : '' ) . '">' . esc_html( $text ) . '</span>';
}

/* ---------- Weekly post: Show On "Everywhere" (Top Shelf sections), like the other Top Shelf posts ---------- */

add_action( 'set_object_terms', function ( $id, $terms, $tt_ids, $taxonomy ) {
	if ( 'post_tag' !== $taxonomy || 'post' !== get_post_type( $id ) || ! has_tag( 'top-7-trending', $id ) || ! taxonomy_exists( HHV_SHOW_ON ) ) {
		return;
	}
	if ( ! has_term( 'everywhere', HHV_SHOW_ON, $id ) && term_exists( 'everywhere', HHV_SHOW_ON ) ) {
		wp_set_object_terms( $id, 'everywhere', HHV_SHOW_ON, true );
	}
}, 10, 4 );

/* ---------- Votes ---------- */

function hhv_votes_table() {
	return $GLOBALS['wpdb']->prefix . 'hhv_votes';
}

function hhv_votes_install() {
	if ( HHV_VOTES_DB === get_option( 'hhv_votes_db' ) ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( 'CREATE TABLE ' . hhv_votes_table() . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		list date NOT NULL,
		listing_id bigint(20) unsigned NOT NULL,
		voter char(64) NOT NULL,
		iphash char(64) NOT NULL,
		created datetime NOT NULL,
		credit varchar(60) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		UNIQUE KEY list_voter (list,voter),
		KEY list_ip (list,iphash),
		KEY list_listing (list,listing_id)
	) {$wpdb->get_charset_collate()};" );
	update_option( 'hhv_votes_db', HHV_VOTES_DB, false );
}
add_action( 'admin_init', 'hhv_votes_install' );

/** Voting is open from the Tuesday evening save to Monday 11:59 pm, Las Vegas time. */
function hhv_vote_open() {
	return 'open' === hhv_trending_phase();
}

/** The visitor's cookie id (made on the first vote). */
function hhv_vote_cookie( $create = false ) {
	$vid = isset( $_COOKIE['hhv_vid'] ) && preg_match( '/^[a-f0-9]{32}$/', $_COOKIE['hhv_vid'] ) ? $_COOKIE['hhv_vid'] : '';
	if ( ! $vid && $create ) {
		$vid = bin2hex( random_bytes( 16 ) );
		setcookie( 'hhv_vid', $vid, array( 'expires' => time() + YEAR_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
		$_COOKIE['hhv_vid'] = $vid;
	}
	return $vid;
}

function hhv_vote_hash( $value ) {
	return hash( 'sha256', $value . wp_salt( 'auth' ) );
}

/** Counts per listing for a list + the visitor's own vote. */
function hhv_vote_state( $list ) {
	global $wpdb;
	$t      = hhv_votes_table();
	$counts = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT listing_id, COUNT(*) n FROM $t WHERE list = %s GROUP BY listing_id", $list ) ) as $r ) {
		$counts[ (int) $r->listing_id ] = (int) $r->n;
	}
	$vid  = hhv_vote_cookie();
	$pick = $vid ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT listing_id FROM $t WHERE list = %s AND voter = %s", $list, hhv_vote_hash( $vid ) ) ) : 0;
	return array( 'open' => hhv_vote_open(), 'phase' => hhv_trending_phase(), 'list' => $list, 'pick' => $pick, 'counts' => (object) $counts, 'total' => array_sum( $counts ) );
}

/** JSON that neither browsers nor Cloudflare keep. */
function hhv_vote_response( $data, $status = 200 ) {
	$r = new WP_REST_Response( $data, $status );
	$r->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private, max-age=0' );
	$r->header( 'CDN-Cache-Control', 'no-store' );
	$r->header( 'Cloudflare-CDN-Cache-Control', 'no-store' );
	$r->header( 'Pragma', 'no-cache' );
	return $r;
}

add_action( 'rest_api_init', function () {
	$list_now = fn() => hhv_trending_data()['updated'];
	$is_bot   = fn( WP_REST_Request $req ) => '' === (string) $req->get_header( 'user_agent' ) || preg_match( '/bot|crawl|spider|slurp|preview|headless|lighthouse|monitor|curl|wget|python|httpclient|facebookexternalhit/i', (string) $req->get_header( 'user_agent' ) );

	register_rest_route( 'hhv/v1', '/vote', array(
		array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => fn() => hhv_vote_response( hhv_vote_state( $list_now() ) ),
		),
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => function ( WP_REST_Request $req ) use ( $list_now, $is_bot ) {
				global $wpdb;
				$list    = $list_now();
				$listing = absint( $req->get_param( 'listing' ) );
				$ids     = array_map( fn( $i ) => (int) $i['id'], hhv_trending_data()['items'] );
				if ( ! $list || ! in_array( $listing, $ids, true ) || (string) $req->get_param( 'list' ) !== $list ) {
					return hhv_vote_response( array( 'code' => 'stale', 'message' => 'This list has changed. Reload the page to see the new 7-7-7.' ) + hhv_vote_state( $list ), 409 );
				}
				if ( ! hhv_vote_open() ) {
					return hhv_vote_response( array( 'code' => 'closed', 'message' => hhv_trending_closed_msg() ) + hhv_vote_state( $list ), 403 );
				}
				if ( '' !== trim( (string) $req->get_param( 'website' ) ) || $is_bot( $req ) ) {
					return hhv_vote_response( hhv_vote_state( $list ) ); // Bots: looks fine, nothing saved.
				}
				$t     = hhv_votes_table();
				$voter = hhv_vote_hash( hhv_vote_cookie( true ) );
				$ip    = hash( 'sha256', ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '' ) . wp_salt( 'nonce' ) . $list );
				if ( $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM $t WHERE list = %s AND voter = %s", $list, $voter ) ) ) {
					return hhv_vote_response( array( 'code' => 'already' ) + hhv_vote_state( $list ) );
				}
				if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE list = %s AND iphash = %s", $list, $ip ) ) >= HHV_VOTE_PER_IP ) {
					return hhv_vote_response( array( 'code' => 'limit', 'message' => hhv_trending_special() ? 'Looks like this connection already voted. Thanks!' : 'Looks like this connection already voted this week. Thanks!' ) + hhv_vote_state( $list ), 429 );
				}
				$wpdb->insert( $t, array( 'list' => $list, 'listing_id' => $listing, 'voter' => $voter, 'iphash' => $ip, 'created' => current_time( 'mysql', true ) ) );
				if ( $wpdb->insert_id ) {
					hhv_stats_add( array( $listing => array( 'vote' => 1 ) ) ); // Signal 7 in the weekly ranking.
				}
				return hhv_vote_response( array( 'code' => 'ok' ) + hhv_vote_state( $list ) );
			},
		),
	) );

	register_rest_route( 'hhv/v1', '/vote/credit', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $req ) use ( $list_now ) {
			global $wpdb;
			$vid    = hhv_vote_cookie();
			$credit = mb_substr( trim( sanitize_text_field( (string) $req->get_param( 'credit' ) ) ), 0, 60 );
			if ( ! $vid || '' !== trim( (string) $req->get_param( 'website' ) ) ) {
				return hhv_vote_response( array( 'code' => 'none' ), 400 );
			}
			$n = $wpdb->update( hhv_votes_table(), array( 'credit' => $credit ), array( 'list' => $list_now(), 'voter' => hhv_vote_hash( $vid ) ) );
			return hhv_vote_response( array( 'code' => false === $n ? 'error' : 'ok' ) );
		},
	) );
} );

/* ---------- Page setting: this week's Instagram carousel post ---------- */

add_action( 'add_meta_boxes_page', function ( $post ) {
	if ( HHV_TREND_SLUG !== $post->post_name ) {
		return;
	}
	add_meta_box( 'hhv-trending-ig', 'Top 7: Instagram post', function ( $post ) {
		wp_nonce_field( 'hhv_trending_ig', 'hhv_trending_ig_nonce' );
		printf(
			'<p><label for="hhv_trending_ig">This week\'s carousel post URL</label><input type="url" class="widefat" id="hhv_trending_ig" name="hhv_trending_ig" value="%s" placeholder="https://www.instagram.com/p/..."></p><p class="description">Filled: the page shows the post with a "Vote on Instagram" button. Empty: hidden.</p>',
			esc_attr( get_post_meta( $post->ID, 'hhv_trending_ig', true ) )
		);
	}, 'page', 'side' );
} );

add_action( 'save_post_page', function ( $id ) {
	if ( ! isset( $_POST['hhv_trending_ig_nonce'] ) || ! wp_verify_nonce( $_POST['hhv_trending_ig_nonce'], 'hhv_trending_ig' ) || ! current_user_can( 'edit_page', $id ) ) {
		return;
	}
	$url = hhv_trending_ig_url( wp_unslash( $_POST['hhv_trending_ig'] ?? '' ) );
	$url ? update_post_meta( $id, 'hhv_trending_ig', $url ) : delete_post_meta( $id, 'hhv_trending_ig' );
} );

/** A clean Instagram post / reel address, or ''. */
function hhv_trending_ig_url( $url ) {
	return preg_match( '#^https?://(www\.)?instagram\.com/(p|reel)/([A-Za-z0-9_-]+)#', trim( (string) $url ), $m ) ? 'https://www.instagram.com/' . $m[2] . '/' . $m[3] . '/' : '';
}

/** Small martini glass in HHV's line style (the vote button; the heart belongs to Save). */
function hhv_martini_icon( $class = 'hhv-vote__icon' ) {
	return '<svg class="' . esc_attr( $class ) . '" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 4h17L12 13.5z"/><path d="M12 13.5V20"/><path d="M7.5 20h9"/><circle cx="14.6" cy="7.4" r="1.4"/><path d="M15.6 6.4 18.4 2.6"/></svg>';
}
