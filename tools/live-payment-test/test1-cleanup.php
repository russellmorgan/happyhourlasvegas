<?php
// LIVE: delete the $1 payment test records (Andrew 2026-12-01). Fixed IDs, each checked by its TEST name first.
global $wpdb;
$ok = fn( $c, $w ) => print( ( $c ? 'OK   ' : 'FAIL ' ) . $w . "\n" );
$L = 9020; $I = 9021; $ITEM = 9019; $PKG = 3; $SUB = 1;
if ( false === strpos( get_the_title( $L ), '(TEST, delete me)' ) || 'INV-09021' !== wpinv_get_invoice( $I )->get_number()
	|| 'TEST $1 (TEST)' !== $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . GEODIR_PRICING_PACKAGES_TABLE . ' WHERE id = %d', $PKG ) ) ) {
	echo "STOP: IDs don't match the test records\n"; return;
}
$sub = new WPInv_Subscription( $SUB );
if ( $sub->exists() && (int) $sub->get_parent_invoice_id() === $I ) { $sub->delete( true ); }
$ok( ! ( new WPInv_Subscription( $SUB ) )->exists(), "subscription $SUB deleted" );
$inv = wpinv_get_invoice( $I ); $inv->delete( true );
$ok( ! get_post( $I ) && ! $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}getpaid_invoice_items WHERE post_id = $I" ) && ! $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}getpaid_invoices WHERE post_id = $I" ), "invoice $I + its lines deleted" );
$wpdb->delete( GEODIR_PRICING_POST_PACKAGES_TABLE, array( 'post_id' => $L ) );
wp_delete_post( $L, true );
$ok( ! get_post( $L ) && ! $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}geodir_gd_place_detail WHERE post_id = $L" ) && ! $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = $L" ), "listing $L deleted (detail row + meta)" );
$wpdb->delete( GEODIR_PRICING_PACKAGES_TABLE, array( 'id' => $PKG ) );
$wpdb->delete( GEODIR_PRICING_PACKAGE_META_TABLE, array( 'package_id' => $PKG ) );
wp_delete_post( $ITEM, true );
$ok( ! $wpdb->get_var( 'SELECT COUNT(*) FROM ' . GEODIR_PRICING_PACKAGES_TABLE . " WHERE id = $PKG" ) && ! get_post( $ITEM ), "package $PKG + GetPaid item $ITEM deleted" );
delete_option( 'hhv_test_hidden_listing' );
$ok( false === get_option( 'hhv_test_hidden_listing' ), 'option hhv_test_hidden_listing deleted' );
$ok( '1,2' === (string) geodir_pricing_get_meta( 1, 'claim_packages', true ), 'Free claim plans still 1,2 (Featured unchanged)' );
$ok( 0 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . GEODIR_PRICING_POST_PACKAGES_TABLE ), 'no listing/package rows left' );
echo 'packages now: ' . implode( ', ', $wpdb->get_col( 'SELECT CONCAT(id, " ", name) FROM ' . GEODIR_PRICING_PACKAGES_TABLE ) ) . "\n";
