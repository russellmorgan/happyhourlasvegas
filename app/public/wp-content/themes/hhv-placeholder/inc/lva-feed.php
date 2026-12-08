<?php
/**
 * Las Vegas Advisor happy hours feed (0.2.48). LVA's server builds https://www.lasvegasadvisor.com/happy-hours/ from
 * the old WP All Export Pro link: /wp-load.php?security_key=KEY&export_id=2&action=get_data ("HHV XML Export").
 * The plugin is off since the Oct 2026 site move, so that link answered with an empty page (LVA showed "F F F").
 * This answers the same link, with the same secret key (private option hhv_lva_feed_key, copied from the old export;
 * never print it) and the same XML format and field names, built from today's listings. No plugin needed.
 *
 * Listings: all published, not paused ("No Happy Hour"); closed listings are drafts, so never in it (Andrew, Dec 8).
 * Newest Last checked first; never-checked listings after them (empty <updated>).
 * Old fields: id, Title, Permalink, ImageURL, ImageAltText, HappyHourCategories, HappyHourTags, AuthorUsername,
 * PostModifiedDate, Summary, ServiceHours, Menu (cuisine), Price. New fields (Dec 2026, for LVA's developer):
 * location, menu (menu pages), vibe (vibe pages), updated (Last checked, "Dec 08, 2026"), featured (true/false).
 * Cached 1 hour (transient hhv_lva_feed); cleared when a listing is saved. Note for LVA: ~/hhv/LVA-FEED-NOTE.md.
 */

const HHV_LVA_EXPORT_ID = '2';

/** True when this request is LVA's feed link with the right key. */
function hhv_lva_feed_request() {
	$path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
	if ( 'wp-load.php' !== basename( $path ) || 'get_data' !== ( $_GET['action'] ?? '' ) || HHV_LVA_EXPORT_ID !== (string) ( $_GET['export_id'] ?? '' ) ) {
		return false;
	}
	$key = (string) get_option( 'hhv_lva_feed_key', '' );
	return '' !== $key && hash_equals( $key, (string) wp_unslash( $_GET['security_key'] ?? '' ) );
}

/** One XML value: plain when safe, CDATA when it holds < > or & (as the old export did). */
function hhv_lva_xml_value( $s ) {
	$s = (string) $s;
	$s = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s ); // Characters XML doesn't allow.
	if ( '' === $s || ! preg_match( '/[<>&]/', $s ) ) {
		return $s;
	}
	return '<![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', $s ) . ']]>';
}

/** Category paths like the old export: "The Strip>Aria|North Las Vegas" (ancestors of another ticked term left out). */
function hhv_lva_category_paths( $id ) {
	$terms = get_the_terms( $id, 'gd_placecategory' ) ?: array();
	$terms = array_filter( $terms, fn( $t ) => (int) $t->term_id !== hhv_no_happy_hour_term() );
	$ids   = wp_list_pluck( $terms, 'term_id' );
	$skip  = array();
	foreach ( $terms as $t ) {
		$skip = array_merge( $skip, get_ancestors( $t->term_id, 'gd_placecategory', 'taxonomy' ) );
	}
	$paths = array();
	foreach ( $terms as $t ) {
		if ( in_array( $t->term_id, $skip, true ) && in_array( $t->term_id, $ids, true ) ) {
			continue;
		}
		$names = array_map( fn( $a ) => get_term( $a, 'gd_placecategory' )->name ?? '', array_reverse( get_ancestors( $t->term_id, 'gd_placecategory', 'taxonomy' ) ) );
		$paths[] = implode( '>', array_filter( array_merge( $names, array( $t->name ) ) ) );
	}
	return implode( '|', array_map( 'html_entity_decode', $paths ) );
}

/** Happy hour times like the old export: "Mo 16:00-18:00 | Tu 16:00-18:00". Days with two time slots keep both
 * ("Mo 15:00-19:00,21:00-00:00"); the old export dropped those days. */
function hhv_lva_hours( $raw ) {
	preg_match_all( '/"([A-Z][a-z] \d{2}:\d{2}-\d{2}:\d{2}(?:,\d{2}:\d{2}-\d{2}:\d{2})*)"/', is_array( $raw ) ? wp_json_encode( $raw ) : (string) $raw, $m );
	return implode( ' | ', $m[1] ?? array() );
}

/** Listing IDs in the feed: published, not paused, newest Last checked first, then never checked (newest edit first). */
function hhv_lva_feed_ids() {
	$ids = get_posts( array(
		'post_type'      => 'gd_place',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'orderby'        => 'modified',
		'order'          => 'DESC',
		'no_found_rows'  => true,
	) );
	$ids  = array_values( array_filter( $ids, fn( $id ) => ! hhv_is_paused( $id ) ) );
	$date = array();
	foreach ( $ids as $id ) {
		$date[ $id ] = (string) get_post_meta( $id, 'hhv_last_verified', true );
	}
	$pos = array_flip( $ids ); // Newest edit first within the same Last checked date (and for never-checked ones).
	usort( $ids, fn( $a, $b ) => strcmp( $date[ $b ], $date[ $a ] ) ?: $pos[ $a ] <=> $pos[ $b ] );
	return $ids;
}

/** The whole XML document. */
function hhv_lva_feed_xml() {
	global $wpdb;
	$menus = function_exists( 'hhv_landings' ) ? hhv_landings( 'menu' ) : array();
	$out   = "\xEF\xBB\xBF" . '<?xml version="1.0" encoding="UTF-8"?>' . "\n<data>\n";
	foreach ( hhv_lva_feed_ids() as $id ) {
		$p   = get_post( $id );
		$v   = hhv_venue( $p );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT business_hours, menu_items, price_range FROM {$wpdb->prefix}geodir_gd_place_detail WHERE post_id = %d", $id ), ARRAY_A ) ?: array();
		$tags = wp_get_post_terms( $id, 'gd_place_tags', array( 'fields' => 'all' ) );
		$tags = is_wp_error( $tags ) ? array() : $tags;
		$tag_ids = wp_list_pluck( $tags, 'term_id' );
		$label   = fn( $l ) => html_entity_decode( $l['label'] ?? $l['title'] ?? '', ENT_QUOTES );
		$checked = DateTime::createFromFormat( '!Ymd', (string) get_post_meta( $id, 'hhv_last_verified', true ) );
		$place   = $v['hood'] ?: $v['area'];
		$fields  = array(
			'id'                  => $id,
			'Title'               => html_entity_decode( get_the_title( $p ), ENT_QUOTES ),
			'Permalink'           => get_permalink( $p ),
			'ImageURL'            => $v['image'],
			'ImageAltText'        => $v['image'] && function_exists( 'hhv_hero_alt' ) ? hhv_hero_alt( $v ) : '',
			'HappyHourCategories' => hhv_lva_category_paths( $id ),
			'HappyHourTags'       => implode( '|', array_map( fn( $t ) => html_entity_decode( $t->name, ENT_QUOTES ), $tags ) ),
			'AuthorUsername'      => get_the_author_meta( 'user_login', $p->post_author ),
			'PostModifiedDate'    => $p->post_modified,
			'Summary'             => html_entity_decode( $v['slogan'], ENT_QUOTES ),
			'ServiceHours'        => hhv_lva_hours( $row['business_hours'] ?? '' ),
			'Menu'                => implode( ', ', array_filter( array_map( 'trim', explode( ',', (string) ( $row['menu_items'] ?? '' ) ) ) ) ),
			'Price'               => (string) ( $row['price_range'] ?? '' ),
			'location'            => $place ? html_entity_decode( $place->name, ENT_QUOTES ) : '',
			'menu'                => implode( '|', array_map( $label, array_filter( $menus, fn( $l ) => array_intersect( $l['tags'], $tag_ids ) ) ) ),
			'vibe'                => implode( '|', array_map( $label, $v['vibes'] ) ),
			'updated'             => $checked ? $checked->format( 'M d, Y' ) : '',
			'featured'            => function_exists( 'hhv_is_paid' ) && hhv_is_paid( $id ) ? 'true' : 'false', // Paid placement with current dates.
		);
		$out .= "\t<post>\n";
		foreach ( $fields as $k => $val ) {
			$out .= "\t\t<$k>" . hhv_lva_xml_value( $val ) . "</$k>\n";
		}
		$out .= "\t</post>\n";
	}
	return $out . "</data>\n";
}

// Answer LVA's link (wp-load.php loads WordPress, then this runs; the old plugin used the same hook).
add_action( 'wp_loaded', function () {
	if ( ! hhv_lva_feed_request() ) {
		return;
	}
	$xml = get_transient( 'hhv_lva_feed' );
	if ( ! is_string( $xml ) || '' === $xml ) {
		$xml = hhv_lva_feed_xml();
		set_transient( 'hhv_lva_feed', $xml, HOUR_IN_SECONDS );
	}
	nocache_headers();
	header( 'Content-Type: text/xml; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename="HHV-XML-Export.xml"' );
	header( 'Content-Length: ' . strlen( $xml ) );
	header( 'X-Robots-Tag: noindex' );
	echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput -- built above, values escaped by hhv_lva_xml_value().
	exit;
}, 1 );

// Fresh data after any listing save (status, Last checked, categories and text all change on save).
add_action( 'save_post_gd_place', fn() => delete_transient( 'hhv_lva_feed' ) );
add_action( 'trashed_post', fn( $id ) => 'gd_place' === get_post_type( $id ) && delete_transient( 'hhv_lva_feed' ) );
