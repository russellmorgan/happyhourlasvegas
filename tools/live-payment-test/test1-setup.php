<?php
/** LIVE $1 payment test setup (Andrew 2026-12-01). Creates: package "TEST $1 (TEST)", draft listing "(TEST, delete me)", invoice for user 2. */
if ( false !== strpos( home_url(), '/staging' ) ) { echo "this is staging\n"; return; }
global $wpdb, $geodir_pricing_manager;
$cart = $geodir_pricing_manager->cart;
if ( 'GeoDir_Pricing_Cart_GetPaid' !== get_class( $cart ) ) { echo "cart is " . get_class( $cart ) . "\n"; return; }
if ( $wpdb->get_var( 'SELECT id FROM ' . GEODIR_PRICING_PACKAGES_TABLE . " WHERE name LIKE 'TEST $1%'" ) ) { echo "test package already exists\n"; return; }
$free = (int) geodir_pricing_default_package_id( 'gd_place' );
$pid  = GeoDir_Pricing_Package::insert_package( array(
	'post_type' => 'gd_place', 'name' => 'TEST $1 (TEST)', 'title' => 'TEST $1',
	'description' => 'TEST only. $1 per month. Month to month, cancel any time. Billed on the 1st or the 15th.',
	'amount' => '1', 'time_interval' => 1, 'time_unit' => 'M', 'recurring' => 1, 'recurring_limit' => 0,
	'trial' => 1, 'trial_amount' => '0', 'trial_interval' => 1, 'trial_unit' => 'M',
	'downgrade_pkg' => $free, 'is_default' => 0, 'display_order' => 99, 'post_status' => 'publish', 'status' => 1, 'exclude_field' => array( 'claimed' ),
), true );
if ( is_wp_error( $pid ) ) { echo 'package error: ' . $pid->get_error_message() . "\n"; return; }
foreach ( array( 'image_limit' => 0, 'category_limit' => 0, 'tag_limit' => 0, 'desc_limit' => 0, 'use_desc_limit' => 0, 'max_posts' => 0,
	'disable_editor' => 0, 'disable_reviews' => 0, 'is_private' => 0, 'hhv_first_payment' => 1, 'trial_limit' => 0 ) as $k => $v ) {
	GeoDir_Pricing_Package::update_meta( $pid, $k, $v );
}
$cart->sync_item_to_package( $pid );
$item = $cart->get_package_item( $pid );
// Draft test listing (never published: mu-plugin hhv-test-listing-hidden.php keeps it draft when paid).
$cat = (int) get_term_by( 'slug', 'off-the-strip', 'gd_placecategory' )->term_id;
$lid = wp_insert_post( array( 'post_type' => 'gd_place', 'post_status' => 'draft', 'post_author' => 2, 'post_name' => 'hhv-payment-test-closed',
	'post_title' => 'HHV Payment Test (TEST, delete me)', 'post_content' => 'TEST listing for the live $1 payment test. Never published.',
	'post_category' => array( $cat ), 'default_category' => $cat, 'street' => '3600 S Las Vegas Blvd', 'city' => 'Las Vegas', 'region' => 'Nevada',
	'country' => 'United States', 'zip' => '89109', 'latitude' => '36.1126', 'longitude' => '-115.1767', 'package_id' => $free ), true );
if ( is_wp_error( $lid ) ) { echo 'listing error: ' . $lid->get_error_message() . "\n"; return; }
update_option( 'hhv_test_hidden_listing', (int) $lid, false );
$row = $wpdb->get_row( $wpdb->prepare( "SELECT post_id, package_id, post_status FROM {$wpdb->prefix}geodir_gd_place_detail WHERE post_id = %d", $lid ) );
// Invoice exactly as the upgrade checkout makes it (inc/featured.php), customer = user 2 (Andrew Morgan).
wp_set_current_user( 2 );
$invoice = $cart->save_listing_invoice( $lid, $pid, 2, $item, 'TEST $1: ' . get_the_title( $lid ) );
if ( is_wp_error( $invoice ) || ! $invoice->exists() ) { echo "invoice error\n"; return; }
$invoice->add_note( 'LIVE $1 payment test (Andrew 2026-12-01). Delete after the test.', false, false, true );
GeoDir_Pricing_Post_Package::save( array( 'post_id' => $lid, 'package_id' => $pid, 'product_id' => $item->get_id(), 'invoice_id' => $invoice->get_id(),
	'task' => 'upgrade', 'cart' => 'invoicing', 'status' => $invoice->get_status(),
	'meta' => maybe_serialize( array( 'task' => 'upgrade', 'user_id' => 2 ) ), 'date' => current_time( 'mysql' ) ) );
$invoice = wpinv_get_invoice( $invoice->get_id() );
echo "package $pid (item {$item->get_id()}, featured model: " . ( hhv_package_is_featured_model( $pid ) ? 'yes' : 'NO' ) . ", Free claim plans: " . geodir_pricing_get_meta( $free, 'claim_packages', true ) . ")\n";
echo "listing $lid status " . get_post_status( $lid ) . ", detail row: " . ( $row ? "yes (package {$row->package_id}, {$row->post_status})" : 'NO' ) . "\n";
echo "invoice {$invoice->get_id()} {$invoice->get_number()} total " . $invoice->get_total() . ", recurring " . $invoice->get_recurring_total() . ", status {$invoice->get_status()}, lines:\n";
foreach ( $invoice->get_items() as $it ) { echo "  item: " . $it->get_name() . ' ' . $it->get_price() . "\n"; }
foreach ( $invoice->get_fees() as $n => $f ) { echo "  fee: $n " . ( $f['initial_fee'] ?? '' ) . "\n"; }
echo "pay link: " . $invoice->get_checkout_payment_url() . "\n";
