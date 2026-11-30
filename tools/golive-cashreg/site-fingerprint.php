<?php
/**
 * Content fingerprint of one site (read-only), for the "staging vs live" check right before a go-live (run.sh step 1):
 *   cd ~/public_html && wp eval-file - < site-fingerprint.php > live.tsv        (same in ~/public_html/staging > staging.tsv)
 *   php site-compare.php staging.tsv live.tsv
 * One line per field: kind \t id \t field \t md5 \t edited \t title.
 * Covers listings (gd_place: post fields, every GeoDirectory column, all postmeta except bookkeeping) and pages + posts
 * (post fields, Rank Math title/description/robots). Leaves out: cash register pages (they are created/renamed by the
 * go-live), GetPaid/UsersWP pages, test data ("(TEST, delete me)"), and bookkeeping meta (edit locks, grid date, logs).
 */
global $wpdb;
$skip_slugs = array( 'claim-your-listing', 'advertise', 'venue-signup', 'venue-account', 'account', 'login', 'forgot', 'reset', 'change', 'register', 'profile', 'users', 'user-list-item' );
$skip_meta  = '/^(_edit_lock|_edit_last|_wp_old_slug|_wp_old_date|hhv_grid_date|hhv_sponsor_log|hhv_change_requests|_gdpm_|_hhv_pre_|rank_math_seo_score|rank_math_internal_|rank_math_analytic|rank_math_og_content_image|rank_math_contentai_|_encloseme|_pingme|ewww_)/';
// Each site's own address is swapped for {HOME} first: a staging copy rewrites every link to /staging/.
$home  = untrailingslashit( home_url() );
$homes = array( $home, str_replace( '/', '\\/', $home ), rawurlencode( $home ), str_replace( 'https://', 'http://', $home ) );
$row = function ( $kind, $id, $field, $value, $edited, $title ) use ( $homes ) {
	$v = is_scalar( $value ) || null === $value ? (string) $value : maybe_serialize( $value );
	$v = str_replace( $homes, '{HOME}', $v );
	echo $kind, "\t", $id, "\t", $field, "\t", md5( $v ), "\t", $edited, "\t", str_replace( array( "\t", "\n" ), ' ', $title ), "\n";
};
$posts = $wpdb->get_results( "SELECT ID, post_type, post_status, post_name, post_title, post_content, post_excerpt, post_modified, post_parent FROM {$wpdb->posts}
	WHERE post_type IN ('gd_place','page','post') AND post_status IN ('publish','draft','pending','private','future','gd-closed')
	AND post_title NOT LIKE '%(TEST, delete me)%' AND post_name NOT LIKE 'gp-%' ORDER BY ID" );
$cols = 'gd_place' === 'gd_place' ? $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}geodir_gd_place_detail" ) : array();
foreach ( $posts as $p ) {
	if ( 'page' === $p->post_type && in_array( $p->post_name, $skip_slugs, true ) ) {
		continue;
	}
	$kind = 'gd_place' === $p->post_type ? 'listing' : $p->post_type;
	foreach ( array( 'post_status', 'post_name', 'post_title', 'post_content', 'post_excerpt', 'post_parent' ) as $f ) {
		$row( $kind, $p->ID, $f, $p->$f, $p->post_modified, $p->post_title );
	}
	if ( 'listing' === $kind ) {
		$d = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}geodir_gd_place_detail WHERE post_id = %d", $p->ID ), ARRAY_A );
		foreach ( (array) $d as $c => $v ) {
			if ( ! in_array( $c, array( 'post_id', 'post_title', 'post_status', 'post_date', 'post_modified' ), true ) ) {
				$row( $kind, $p->ID, 'gd:' . $c, $v, $p->post_modified, $p->post_title );
			}
		}
	}
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_key, meta_id", $p->ID ) ) as $m ) {
		if ( ! preg_match( $skip_meta, $m->meta_key ) && ( 'listing' === $kind || 0 === strpos( $m->meta_key, 'rank_math_' ) || 0 === strpos( $m->meta_key, 'landing_' ) || 0 === strpos( $m->meta_key, 'hhv_' ) ) ) {
			$row( $kind, $p->ID, 'meta:' . $m->meta_key, $m->meta_value, $p->post_modified, $p->post_title );
		}
	}
}
