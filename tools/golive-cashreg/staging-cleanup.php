<?php
/**
 * STAGING ONLY: find (and with HHV_DELETE=1, delete) all cash-register TEST data, before anything is copied to live.
 *   ssh greengeeks 'cd ~/public_html/staging && wp eval-file - < ~/tmp/golive-cashreg/staging-cleanup.php'              (dry run)
 *   ssh greengeeks 'cd ~/public_html/staging && HHV_DELETE=1 wp eval-file - < ~/tmp/golive-cashreg/staging-cleanup.php' (delete)
 * Back up the staging database first (run.sh step 0 does). Test data is found by its markers, not fixed IDs, so data from
 * later tests (Stripe test mode) is found too:
 *   users      subscriber accounts with an @example.com email or a login starting "hhvtestvenue"
 *   listings   gd_place titles containing "(TEST, delete me)"
 *   packages   Pricing Manager packages whose name contains "(TEST)", or blank + switched off (the $99 test package
 *              lost its name when it was switched off, 2026-11-29), + their GetPaid item
 *   billing    every GetPaid invoice, subscription and customer row of those users / listings / packages
 *              (running subscriptions are cancelled in Stripe first, only while Stripe is in TEST/sandbox mode)
 *   claims     GeoDirectory claims + listing packages of those users / listings
 *   logs       Advertise messages (hhv_talk_log) and change requests (hhv_change_log) marked TEST or from @example.com
 * Ends with "CLEAN" when nothing is left (the go-live runner checks for it).
 */
if ( false === strpos( home_url(), '/staging' ) ) { echo "NOT STAGING: stopped\n"; return; }
global $wpdb;
$delete = '1' === getenv( 'HHV_DELETE' );
$p      = $wpdb->prefix;
$in     = fn( $ids ) => $ids ? implode( ',', array_map( 'intval', $ids ) ) : '0';

$users = array_map( 'intval', $wpdb->get_col( "SELECT u.ID FROM {$wpdb->users} u WHERE ( u.user_email LIKE '%@example.com' OR u.user_login LIKE 'hhvtestvenue%' )" ) );
$users = array_values( array_filter( $users, fn( $u ) => ! user_can( $u, 'edit_others_posts' ) ) ); // never an editor/admin
$posts = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'gd_place' AND post_title LIKE '%(TEST, delete me)%'" ) );
$packs = defined( 'GEODIR_PRICING_PACKAGES_TABLE' ) ? array_map( 'intval', $wpdb->get_col( 'SELECT id FROM ' . GEODIR_PRICING_PACKAGES_TABLE . " WHERE name LIKE '%(TEST)%' OR ( name = '' AND status = 0 AND is_default = 0 )" ) ) : array();
$items = $packs ? array_map( 'intval', $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wpinv_custom_id' WHERE p.post_type = 'wpi_item' AND m.meta_value IN (" . $in( $packs ) . ')' ) ) : array();
foreach ( $packs as $pk ) { // Items are also linked from the package side.
	$i = (int) geodir_pricing_get_meta( $pk, 'invoicing_product_id', true );
	if ( $i ) { $items[] = $i; }
}
$items    = array_values( array_unique( $items ) );
$invoices = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('wpi_invoice','wpi_quote') AND ( post_author IN (" . $in( $users ) . ") OR ID IN ( SELECT invoice_id FROM {$p}geodir_post_packages WHERE post_id IN (" . $in( $posts ) . ') ) )' ) );
$invoices = array_values( array_unique( array_merge( $invoices, array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'wpi_invoice' AND post_parent IN (" . $in( $invoices ) . ')' ) ) ) ) ); // renewals
$subs     = array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$p}wpinv_subscriptions WHERE customer_id IN (" . $in( $users ) . ') OR parent_payment_id IN (' . $in( $invoices ) . ')' ) );
$claims   = array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$p}geodir_claim WHERE user_id IN (" . $in( $users ) . ') OR post_id IN (' . $in( $posts ) . ')' ) );
$ppacks   = array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$p}geodir_post_packages WHERE post_id IN (" . $in( $posts ) . ') OR invoice_id IN (' . $in( $invoices ) . ')' ) );
$custs    = array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$p}getpaid_customers WHERE user_id IN (" . $in( $users ) . ')' ) );
$is_test  = fn( $e ) => false !== stripos( implode( ' ', array_map( 'strval', (array) $e ) ), 'TEST' ) || false !== stripos( (string) ( $e['email'] ?? '' ), '@example.com' ) || in_array( (int) ( $e['listing'] ?? 0 ), $posts, true ) || in_array( (int) ( $e['user'] ?? 0 ), $users, true );
$talk     = array_filter( (array) get_option( 'hhv_talk_log', array() ), $is_test );
$change   = array_filter( (array) get_option( 'hhv_change_log', array() ), $is_test );

$found = array( 'users' => $users, 'listings' => $posts, 'packages' => $packs, 'getpaid items' => $items, 'invoices' => $invoices, 'subscriptions' => $subs,
	'claims' => $claims, 'listing packages' => $ppacks, 'getpaid customers' => $custs, 'advertise messages' => array_keys( $talk ), 'change requests' => array_keys( $change ) );
foreach ( $found as $k => $ids ) {
	printf( "%-20s %2d  %s\n", $k, count( $ids ), implode( ',', array_slice( $ids, 0, 20 ) ) );
}
foreach ( $users as $u ) { $d = get_userdata( $u ); echo "  user $u: {$d->user_login} {$d->user_email}\n"; }
foreach ( $posts as $id ) { echo "  listing $id: " . get_the_title( $id ) . "\n"; }

if ( ! $delete ) {
	echo array_sum( array_map( 'count', $found ) ) ? "DRY RUN: nothing deleted (run with HHV_DELETE=1)\n" : "CLEAN\n";
	return;
}

// Delete, children first. Running test subscriptions are cancelled in Stripe first (TEST mode only), or Stripe would keep
// billing the test card every month after WordPress forgets them.
$gw = function_exists( 'getpaid' ) && isset( getpaid()->gateways['stripe'] ) ? getpaid()->gateways['stripe'] : null;
foreach ( $subs as $id ) {
	$sub = new WPInv_Subscription( $id );
	if ( $gw && wpinv_get_option( 'stripe_sandbox' ) && $sub->exists() && 0 === strpos( (string) $sub->get_profile_id(), 'sub_' ) && $sub->has_status( 'active trialling pending' ) ) {
		try {
			$gw->get_stripe()->subscriptions->cancel( $sub->get_profile_id() );
			echo "  cancelled test subscription #$id in Stripe (test mode)\n";
		} catch ( Exception $e ) {
			echo "  Stripe cancel for #$id: " . $e->getMessage() . "\n";
		}
	}
	$wpdb->delete( "{$p}wpinv_subscriptions", array( 'id' => $id ) );
}
foreach ( $invoices as $id ) {
	$wpdb->delete( "{$p}getpaid_invoice_items", array( 'post_id' => $id ) );
	$wpdb->delete( "{$p}getpaid_invoices", array( 'post_id' => $id ) );
	wp_delete_post( $id, true );
}
foreach ( $claims as $id ) { $wpdb->delete( "{$p}geodir_claim", array( 'id' => $id ) ); }
foreach ( $ppacks as $id ) { $wpdb->delete( "{$p}geodir_post_packages", array( 'id' => $id ) ); }
foreach ( $posts as $id ) {
	wp_delete_post( $id, true );
	$wpdb->delete( "{$p}geodir_gd_place_detail", array( 'post_id' => $id ) ); // GeoDirectory leaves this row behind.
}
foreach ( $items as $id ) { wp_delete_post( $id, true ); }
foreach ( $packs as $id ) {
	$wpdb->delete( GEODIR_PRICING_PACKAGES_TABLE, array( 'id' => $id ) );
	$wpdb->delete( "{$p}geodir_pricemeta", array( 'package_id' => $id ) );
}
foreach ( $custs as $id ) {
	$wpdb->delete( "{$p}getpaid_customer_meta", array( 'customer_id' => $id ) );
	$wpdb->delete( "{$p}getpaid_customers", array( 'id' => $id ) );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( $users as $u ) { wp_delete_user( $u ); }
update_option( 'hhv_talk_log', array_values( array_diff_key( (array) get_option( 'hhv_talk_log', array() ), $talk ) ), false );
update_option( 'hhv_change_log', array_values( array_diff_key( (array) get_option( 'hhv_change_log', array() ), $change ) ), false );
delete_transient( 'geodir_claim_stats' );
echo "DELETED. Run again without HHV_DELETE to confirm CLEAN.\n";
