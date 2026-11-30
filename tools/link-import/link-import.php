<?php
/**
 * Listing link importer (Instagram + reservations), reusable. WP-CLI, by stdin:
 *   HHV_CSV=/path/file.csv HHV_FIELD=instagram|reservations wp eval-file - < link-import.php            DRY RUN (default)
 *   ... HHV_APPLY=1                         fills EMPTY fields only (back up the database first)
 *   ... HHV_APPLY=1 HHV_OVERWRITE=12,345    also replaces the current link on these listing IDs ("all" = every differing row)
 * CSV: a header row; columns found by name (case-insensitive):
 *   listing: "listing" | "listing url" | "url" | "id" | "listing id" | "venue website"  (an ID, a /places/<name>/ address or
 *            an old /happy-hour/<old-name>/ address)
 *   name:    "name" | "venue name" | "listing name"  (used when the listing column doesn't match)
 *   link:    "link" | "url to import" | "instagram" | "venue instagram" | "reservation link" | "reservations" | "reservations link"
 *   platform (reservations only, optional): "platform"  (OpenTable, Toast, Resy, SevenRooms, Tock, Yelp, Other)
 * Writes GeoDirectory fields `instagram` / `reservations_link`; the platform goes to postmeta `hhv_reservations_platform`
 * (button label "Reserve on OpenTable"). Report: fill (empty field), differs (current vs new), same, bad link, unmatched,
 * no link in the row. Also saved as TSV next to the CSV: <csv>.<field>-report.tsv. Ends with "SUMMARY ...".
 * Skipped, never written: Happy Hour Vegas's own Instagram (HHV_SKIP_HANDLES, default "happyhourvegas"; the sheet uses
 * it as a stand-in), and listings that aren't published (reported as "not published").
 * Never changes edit dates, grid order or Cloudflare (purge after applying).
 */
global $wpdb;
$csv   = (string) getenv( 'HHV_CSV' );
$field = getenv( 'HHV_FIELD' ) === 'reservations' ? 'reservations' : ( getenv( 'HHV_FIELD' ) === 'instagram' ? 'instagram' : '' );
$apply = '1' === getenv( 'HHV_APPLY' );
$over  = (string) getenv( 'HHV_OVERWRITE' );
$over_ids = 'all' === $over ? 'all' : array_filter( array_map( 'absint', explode( ',', $over ) ) );
$skip_handles = array_filter( array_map( 'strtolower', array_map( 'trim', explode( ',', false === getenv( 'HHV_SKIP_HANDLES' ) ? 'happyhourvegas' : (string) getenv( 'HHV_SKIP_HANDLES' ) ) ) ) );
if ( ! $field || ! is_readable( $csv ) ) { echo "SKIP set HHV_FIELD (instagram|reservations) and a readable HHV_CSV\nSUMMARY nothing done\n"; return; }
$col_name = 'instagram' === $field ? 'instagram' : 'reservations_link';

/* ---------- helpers ---------- */
$norm_ig = function ( $u ) {
	$u = trim( (string) $u );
	if ( '' === $u ) { return ''; }
	if ( '@' === $u[0] ) { $u = 'https://www.instagram.com/' . substr( $u, 1 ) . '/'; }
	if ( ! preg_match( '#^https?://#i', $u ) && preg_match( '#^[a-z0-9._]{1,30}$#i', $u ) ) { $u = 'https://www.instagram.com/' . $u . '/'; }
	$p = wp_parse_url( $u );
	if ( empty( $p['host'] ) || ! preg_match( '#(^|\.)(instagram\.com|instagr\.am)$#i', $p['host'] ) ) { return false; }
	$path = trim( (string) ( $p['path'] ?? '' ), '/' );
	if ( '' === $path || preg_match( '#^(p|reel|reels|explore|stories|tv)(/|$)#i', $path ) ) { return false; } // need a profile
	$handle = strtolower( explode( '/', $path )[0] );
	return preg_match( '#^[a-z0-9._]{1,30}$#', $handle ) ? 'https://www.instagram.com/' . $handle . '/' : false;
};
$platforms = array( 'opentable' => 'OpenTable', 'toast' => 'Toast', 'resy' => 'Resy', 'sevenrooms' => 'SevenRooms', 'tock' => 'Tock', 'yelp' => 'Yelp', 'other' => 'Other' );
$platform_of = function ( $u ) {
	$h = strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) );
	foreach ( array( 'opentable.com' => 'OpenTable', 'toasttab.com' => 'Toast', 'resy.com' => 'Resy', 'sevenrooms.com' => 'SevenRooms', 'exploretock.com' => 'Tock', 'tock.com' => 'Tock', 'yelp.com' => 'Yelp' ) as $d => $name ) {
		if ( $h === $d || substr( $h, -strlen( '.' . $d ) ) === '.' . $d ) { return $name; }
	}
	return 'Other';
};
$norm_res = function ( $u ) {
	$u = trim( (string) $u );
	return preg_match( '#^https://[^\s/]+\.[a-z]{2,}(/\S*)?$#i', $u ) ? esc_url_raw( $u ) : false;
};
$same = function ( $a, $b ) use ( $field, $norm_ig ) {
	if ( 'instagram' === $field ) { return $norm_ig( $a ) && $norm_ig( $a ) === $norm_ig( $b ); }
	return rtrim( strtolower( trim( $a ) ), '/' ) === rtrim( strtolower( trim( $b ) ), '/' );
};
$norm_name = fn( $s ) => trim( preg_replace( '/\s+/', ' ', preg_replace( '/[^a-z0-9 ]+/', ' ', strtolower( remove_accents( html_entity_decode( (string) $s, ENT_QUOTES ) ) ) ) ) );

/* ---------- listing lookups ---------- */
$listings = $wpdb->get_results( "SELECT p.ID, p.post_name, p.post_title, p.post_status, d.{$col_name} AS cur FROM {$wpdb->posts} p JOIN {$wpdb->prefix}geodir_gd_place_detail d ON d.post_id = p.ID WHERE p.post_type = 'gd_place' AND p.post_status IN ('publish','draft','pending')", OBJECT_K );
$by_slug = $by_name = array();
foreach ( $listings as $l ) {
	$by_slug[ $l->post_name ] = (int) $l->ID;
	$by_name[ $norm_name( $l->post_title ) ][] = (int) $l->ID;
}
$old = array(); // old /happy-hour/<old-name>/ addresses (October 2026 backup list)
$old_file = getenv( 'HOME' ) . '/backups/old-posts.tsv';
if ( is_readable( $old_file ) ) {
	foreach ( file( $old_file, FILE_IGNORE_NEW_LINES ) as $line ) {
		$c = explode( "\t", $line );
		if ( isset( $c[3] ) && isset( $listings[ (int) $c[0] ] ) ) { $old[ $c[3] ] = (int) $c[0]; }
	}
}
$match = function ( $ref, $name ) use ( $listings, $by_slug, $by_name, $old, $norm_name ) {
	$ref = trim( (string) $ref );
	if ( ctype_digit( $ref ) && isset( $listings[ (int) $ref ] ) ) { return array( (int) $ref, 'id' ); }
	if ( $ref ) {
		$path = trim( (string) wp_parse_url( $ref, PHP_URL_PATH ), '/' );
		$parts = explode( '/', $path );
		$slug = end( $parts );
		if ( in_array( 'places', $parts, true ) && isset( $by_slug[ $slug ] ) ) { return array( $by_slug[ $slug ], 'address' ); }
		if ( in_array( 'happy-hour', $parts, true ) && isset( $old[ $slug ] ) ) { return array( $old[ $slug ], 'old address' ); }
		if ( isset( $by_slug[ $slug ] ) ) { return array( $by_slug[ $slug ], 'address' ); }
	}
	$n = $norm_name( $name );
	if ( $n && isset( $by_name[ $n ] ) && 1 === count( $by_name[ $n ] ) ) { return array( $by_name[ $n ][0], 'name' ); }
	if ( $n && isset( $by_name[ $n ] ) ) { return array( 0, 'name matches ' . count( $by_name[ $n ] ) . ' listings' ); }
	return array( 0, '' );
};

/* ---------- read the CSV ---------- */
$fh   = fopen( $csv, 'r' );
$head = array_map( fn( $h ) => strtolower( trim( preg_replace( '/^\xEF\xBB\xBF/', '', $h ) ) ), (array) fgetcsv( $fh ) );
$find = function ( $names ) use ( $head ) { foreach ( $names as $n ) { $i = array_search( $n, $head, true ); if ( false !== $i ) { return $i; } } return -1; };
$ci_ref  = $find( array( 'listing', 'listing url', 'url', 'id', 'listing id', 'venue website' ) );
$ci_name = $find( array( 'name', 'venue name', 'listing name' ) );
$ci_link = 'instagram' === $field ? $find( array( 'link', 'url to import', 'instagram', 'venue instagram', 'instagram link' ) ) : $find( array( 'link', 'url to import', 'reservation link', 'reservations', 'reservations link', 'reservation url' ) );
$ci_plat = $find( array( 'platform' ) );
if ( $ci_link < 0 || ( $ci_ref < 0 && $ci_name < 0 ) ) { echo 'SKIP columns not found in: ' . implode( ' | ', $head ) . "\nSUMMARY nothing done\n"; return; }

$rows = array(); $seen = array(); $n = 1;
while ( ( $r = fgetcsv( $fh ) ) !== false ) {
	$n++;
	if ( ! array_filter( $r, 'strlen' ) ) { continue; }
	$ref  = $ci_ref >= 0 ? ( $r[ $ci_ref ] ?? '' ) : '';
	$name = $ci_name >= 0 ? ( $r[ $ci_name ] ?? '' ) : '';
	$raw  = trim( (string) ( $r[ $ci_link ] ?? '' ) );
	list( $id, $how ) = $match( $ref, $name );
	$row  = array( 'line' => $n, 'name' => $name ?: $ref, 'id' => $id, 'how' => $how, 'raw' => $raw, 'new' => '', 'cur' => '', 'plat' => '', 'state' => '' );
	if ( '' === $raw ) { $row['state'] = 'no link'; }
	elseif ( ! $id ) { $row['state'] = 'unmatched' . ( $how ? " ($how)" : '' ); }
	else {
		$new = 'instagram' === $field ? $norm_ig( $raw ) : $norm_res( $raw );
		$row['cur'] = trim( (string) $listings[ $id ]->cur );
		if ( false === $new ) { $row['state'] = 'bad link'; }
		elseif ( 'instagram' === $field && in_array( trim( (string) wp_parse_url( $new, PHP_URL_PATH ), '/' ), $skip_handles, true ) ) { $row['state'] = 'our own account'; }
		elseif ( 'publish' !== $listings[ $id ]->post_status ) { $row['state'] = 'not published'; $row['new'] = $new; }
		else {
			$row['new'] = $new;
			if ( 'reservations' === $field ) {
				$given = strtolower( preg_replace( '/[^a-z]/i', '', (string) ( $ci_plat >= 0 ? ( $r[ $ci_plat ] ?? '' ) : '' ) ) );
				$row['plat'] = $platforms[ $given ] ?? $platform_of( $new );
			}
			if ( isset( $seen[ $id ] ) ) { $row['state'] = 'duplicate (listing already in row ' . $seen[ $id ] . ')'; }
			elseif ( '' === $row['cur'] ) { $row['state'] = 'fill'; }
			elseif ( $same( $row['cur'], $new ) ) { $row['state'] = 'same'; }
			else { $row['state'] = 'differs'; }
			$seen[ $id ] = $n;
		}
	}
	$rows[] = $row;
}
fclose( $fh );

/* ---------- apply ---------- */
$done = 0;
if ( $apply ) {
	foreach ( $rows as &$row ) {
		$ok = 'fill' === $row['state'] || ( 'differs' === $row['state'] && ( 'all' === $over_ids || in_array( $row['id'], (array) $over_ids, true ) ) );
		if ( ! $ok ) { continue; }
		geodir_save_post_meta( $row['id'], $col_name, $row['new'] );
		if ( 'reservations' === $field ) { update_post_meta( $row['id'], 'hhv_reservations_platform', $row['plat'] ); }
		$check = (string) $wpdb->get_var( $wpdb->prepare( "SELECT {$col_name} FROM {$wpdb->prefix}geodir_gd_place_detail WHERE post_id = %d", $row['id'] ) );
		$row['state'] .= $check === $row['new'] ? ' -> APPLIED' : ' -> FAILED';
		$done += $check === $row['new'] ? 1 : 0;
	}
	unset( $row );
}

/* ---------- report ---------- */
$count = array();
$tsv   = "line\tstate\tlisting_id\tmatched_by\tname\tcurrent\tnew\tplatform\n";
foreach ( $rows as $row ) {
	$key = preg_replace( '/ \(.*$| -> .*$/', '', $row['state'] );
	$count[ $key ] = ( $count[ $key ] ?? 0 ) + 1;
	$tsv .= implode( "\t", array( $row['line'], $row['state'], $row['id'], $row['how'], $row['name'], $row['cur'], $row['new'] ?: $row['raw'], $row['plat'] ) ) . "\n";
}
$out = preg_replace( '/\.csv$/i', '', $csv ) . ".{$field}-report.tsv";
@file_put_contents( $out, $tsv );
ksort( $count );
foreach ( $rows as $row ) {
	if ( 0 === strpos( $row['state'], 'differs' ) || 0 === strpos( $row['state'], 'unmatched' ) || 0 === strpos( $row['state'], 'bad' ) || 0 === strpos( $row['state'], 'duplicate' ) ) {
		printf( "%-10s line %d %s%s\n", strtoupper( strtok( $row['state'], ' ' ) ), $row['line'], $row['name'], $row['id'] ? " (#{$row['id']})" : '' );
		if ( 0 === strpos( $row['state'], 'differs' ) ) { printf( "           now: %s\n           new: %s\n", $row['cur'], $row['new'] ); }
		elseif ( $row['raw'] && 0 !== strpos( $row['state'], 'unmatched' ) ) { printf( "           link: %s\n", $row['raw'] ); }
		elseif ( 0 === strpos( $row['state'], 'unmatched' ) ) { printf( "           %s\n", trim( $row['state'] . ' ' . $row['raw'] ) ); }
	}
}
echo 'SUMMARY ' . ( $apply ? "APPLIED $done | " : 'DRY RUN | ' ) . implode( ' | ', array_map( fn( $k, $v ) => "$k $v", array_keys( $count ), $count ) ) . " | report $out\n";
