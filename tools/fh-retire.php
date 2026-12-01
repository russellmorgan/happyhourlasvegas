<?php
/**
 * Retire /newsletter-sponsors/ (-> /advertise/) and /featured-happy-hours-las-vegas/ (-> homepage). Andrew 2026-12-01.
 * Before checks (nothing changes on a surprise), page copies to ~/backups, draft, Rank Math 301s, redirect #27 retargeted
 * to the homepage (was the 2024 page: no chains), VERIFY.
 */
global $wpdb;
$home = home_url( '/' ); $adv = home_url( '/advertise/' ); $red = $wpdb->prefix . 'rank_math_redirections';
$src  = fn( $from ) => serialize( array( array( 'ignore' => '', 'pattern' => $from, 'comparison' => 'exact' ) ) );
$pages = array( 7825 => array( 'newsletter-sponsors', $adv ), 2396 => array( 'featured-happy-hours-las-vegas', $home ) );
$bad = array();
foreach ( $pages as $id => $p ) {
	if ( 'publish' !== get_post_status( $id ) || $p[0] !== get_post_field( 'post_name', $id ) ) { $bad[] = "page $id is not the published /{$p[0]}/"; }
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $red WHERE sources = %s", $src( $p[0] . '/' ) ) ) ) { $bad[] = "a redirect for /{$p[0]}/ already exists"; }
}
if ( home_url( '/featured-happy-hours-las-vegas/' ) !== $wpdb->get_var( "SELECT url_to FROM $red WHERE id = 27" ) ) { $bad[] = 'redirect #27 does not point to the 2024 page'; }
if ( $bad ) { echo 'SKIP ' . implode( "\nSKIP ", $bad ) . "\nVERIFY FAILED (nothing changed)\n"; return; }
// Copies of both pages (all fields + meta).
$file = getenv( 'HOME' ) . '/backups/' . ( false !== strpos( $home, '/staging' ) ? 'staging' : 'LIVE' ) . '-retired-pages-7825-2396-' . gmdate( 'Ymd-His' ) . '.json';
$copy = array();
foreach ( array_keys( $pages ) as $id ) { $copy[ $id ] = array( 'post' => get_post( $id, ARRAY_A ), 'meta' => get_post_meta( $id ) ); }
file_put_contents( $file, wp_json_encode( $copy, JSON_PRETTY_PRINT ) );
echo "copy: $file (" . filesize( $file ) . " bytes)\n";
foreach ( $pages as $id => $p ) {
	wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
	$wpdb->insert( $red, array( 'sources' => $src( $p[0] . '/' ), 'url_to' => $p[1], 'header_code' => 301, 'hits' => 0, 'status' => 'active', 'created' => current_time( 'mysql' ), 'updated' => current_time( 'mysql' ) ) );
	echo "page $id /{$p[0]}/ -> draft, new redirect #{$wpdb->insert_id} -> {$p[1]}\n";
}
$wpdb->update( $red, array( 'url_to' => $home, 'updated' => current_time( 'mysql' ) ), array( 'id' => 27 ) );
$wpdb->delete( $red . '_cache', array( 'redirection_id' => 27 ) );
echo "redirect #27 /happy-hour-editors/ -> $home\n";
// Verify.
$bad = array();
foreach ( $pages as $id => $p ) {
	if ( 'draft' !== get_post_status( $id ) ) { $bad[] = "page $id not draft"; }
	if ( $p[1] !== $wpdb->get_var( $wpdb->prepare( "SELECT url_to FROM $red WHERE sources = %s AND status = 'active' AND header_code = 301", $src( $p[0] . '/' ) ) ) ) { $bad[] = "redirect /{$p[0]}/"; }
}
if ( $home !== $wpdb->get_var( "SELECT url_to FROM $red WHERE id = 27" ) ) { $bad[] = 'redirect #27'; }
echo $bad ? 'VERIFY FAILED: ' . implode( ', ', $bad ) . "\n" : "VERIFY OK\n";
