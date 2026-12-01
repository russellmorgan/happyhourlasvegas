<?php
/**
 * LIVE cash register settings (prepared 2026-11-29, NOT run). Run by run.sh step 6, by stdin, as user 2 (Andrew Morgan):
 *   cd ~/public_html && wp --user=2 eval-file - < ~/tmp/golive-cashreg/golive-cashreg-config.php
 *   HHV_CHECK_ONLY=1 ... = only the "before" checks, changes nothing (safe any time).
 * Mirrors what was built and tested on staging (WHERE-WE-LEFT-OFF.md "#30" + "Cash register v1"). Location Manager stays OFF.
 * 1. Checks every "before" value; any surprise = SKIP lines + "VERIFY FAILED" and NOTHING is changed.
 * 2. Makes the changes. 3. Re-reads every new value: "VERIFY OK" or "VERIFY FAILED" (run.sh then rolls back).
 * Lesson from staging: GeoDir_Pricing_Package::update_package() blanks every field not passed, so always pass full data.
 */
if ( false !== strpos( home_url(), '/staging' ) ) { echo "SKIP this is staging, not live\nVERIFY FAILED\n"; return; }
require_once ABSPATH . 'wp-admin/includes/plugin.php';
global $wpdb, $geodir_pricing_manager;
$check_only = '1' === getenv( 'HHV_CHECK_ONLY' );
$home       = home_url( '/' );
$problems   = array();
$expect     = function ( $ok, $what ) use ( &$problems ) { if ( ! $ok ) { $problems[] = $what; echo "SKIP $what\n"; } };
$red        = $wpdb->prefix . 'rank_math_redirections';
$red_to     = fn( $id ) => (string) $wpdb->get_var( $wpdb->prepare( "SELECT url_to FROM $red WHERE id = %d", $id ) );
$red_src    = fn( $from ) => serialize( array( array( 'ignore' => '', 'pattern' => $from, 'comparison' => 'exact' ) ) );
$page_by    = fn( $slug ) => get_page_by_path( $slug, OBJECT, 'page' );
// Advertiser Terms page (Andrew 2026-12-01): content = staging page "advertiser-terms", exported by run.sh before this runs.
$TERMS_FILE = getenv( 'HOME' ) . '/tmp/golive-cashreg/advertiser-terms-page.html';
$terms_html = is_readable( $TERMS_FILE ) ? trim( (string) file_get_contents( $TERMS_FILE ) ) : '';
$ADV_TITLE  = 'Advertise Your Happy Hour on Happy Hour Vegas';
$ADV_DESC   = "Every week, thousands of locals and visitors open Happy Hour Vegas to decide where they're drinking tonight. Put your happy hour at the top of their list.";
$titles     = array(
	'login_page'    => array( 'Venue login', 'Manage your listing, claims and invoices.' ),
	'register_page' => array( 'Create your venue account', 'Free and quick. Then claim your listing.' ),
	'account_page'  => array( 'Your venue account', 'Your listings, claims, invoices and subscription.' ),
);
$gp_titles  = array( 'checkout_page' => array( 'Checkout', 'Secure payment. Your receipt comes by email.' ), 'invoice_history_page' => array( 'Your invoices', '' ), 'invoice_subscription_page' => array( 'Your subscription', '' ) );

/* ---------- 1. Before checks ---------- */
echo "1. before checks\n";
foreach ( array( 'invoicing/invoicing.php', 'getpaid-stripe-payments/getpaid-stripe-payments.php', 'userswp/userswp.php', 'geodir_payment_manager/geodir_payment_manager.php', 'geodir_claim_listing/geodir_claim_listing.php' ) as $pl ) {
	$expect( $check_only || is_plugin_active( $pl ), "plugin not active: $pl" );
}
$expect( ! is_plugin_active( 'geodir_location_manager/geodir_location_manager.php' ), 'Location Manager is active (must stay off live)' );
$expect( '0' === (string) get_option( 'users_can_register' ), 'users_can_register is not 0: ' . get_option( 'users_can_register' ) );
$expect( 'subscriber' === get_option( 'default_role' ), 'default_role is not subscriber: ' . get_option( 'default_role' ) );
$expect( $home . 'happy-hour-advertise/' === $red_to( 5 ), 'redirect #5 (/account/) points to ' . $red_to( 5 ) );
$expect( $home . 'happy-hour-marketing/' === $red_to( 20 ), 'redirect #20 (/happy-hour-advertise/) points to ' . $red_to( 20 ) );
foreach ( array( 'happy-hour-marketing/', 'advertise-with-happy-hour-vegas/' ) as $from ) {
	$expect( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $red WHERE sources = %s", $red_src( $from ) ) ), "a redirect for /$from already exists" );
}
$expect( strlen( $terms_html ) > 500 && false !== strpos( $terms_html, '<!-- wp:' ), "Advertiser Terms content file missing or empty: $TERMS_FILE" );
foreach ( array( 'claim-your-listing', 'advertise', 'venue-signup', 'venue-account', 'advertiser-terms' ) as $slug ) {
	$expect( ! $page_by( $slug ), "a page /$slug/ already exists" );
}
$expect( 'publish' === get_post_status( 2395 ) && 'happy-hour-marketing' === get_post_field( 'post_name', 2395 ), 'page 2395 is not the published /happy-hour-marketing/ page' );
$expect( 'publish' === get_post_status( 6825 ) && 'advertise-with-happy-hour-vegas' === get_post_field( 'post_name', 6825 ), 'page 6825 is not the published /advertise-with-happy-hour-vegas/ page' );
$sm = get_option( 'rank-math-options-sitemap' );
$expect( '8807' === (string) ( $sm['exclude_posts'] ?? '' ), 'sitemap exclude_posts is not "8807": ' . ( $sm['exclude_posts'] ?? '' ) );
$expect( (bool) get_user_by( 'login', 'Andrew Morgan' ), 'no "Andrew Morgan" login (editor inbox)' );
if ( ! $check_only ) {
	$expect( function_exists( 'hhv_editor_emails' ) && function_exists( 'hhv_claim_url' ) && function_exists( 'hhv_grid_order' ) && function_exists( 'hhv_featured_dates' ), 'theme 0.2.36+ functions missing (theme not uploaded?)' );
	$expect( function_exists( 'hhv_advertiser_terms_link' ), 'theme 0.2.36+ (Advertiser Terms links) missing' );
	$expect( function_exists( 'geodir_pricing_default_package_id' ) && (int) geodir_pricing_default_package_id( 'gd_place' ) > 0, 'Pricing Manager has no default (Free) package' );
	$expect( defined( 'GEODIR_PRICING_PACKAGES_TABLE' ) && ! $wpdb->get_var( 'SELECT id FROM ' . GEODIR_PRICING_PACKAGES_TABLE . " WHERE name = 'Featured Happy Hour'" ), 'a Featured Happy Hour package already exists' );
	$expect( function_exists( 'uwp_get_option' ) && (int) uwp_get_option( 'register_page' ) > 0 && (int) uwp_get_option( 'account_page' ) > 0, 'UsersWP pages not set up' );
	$expect( function_exists( 'wpinv_get_option' ) && (int) wpinv_get_option( 'checkout_page' ) > 0, 'GetPaid checkout page not set up' );
}
if ( $problems || $check_only ) {
	echo $problems ? 'SUMMARY ' . count( $problems ) . " before-check problem(s), nothing changed\nVERIFY FAILED\n" : "SUMMARY before checks OK (check only, nothing changed)\nVERIFY OK\n";
	return;
}

/* ---------- 2. Changes ---------- */
echo "2. changes\n";
// UsersWP: remove duplicate sign-up rows (old live leftovers + a fresh install = each field twice = empty form), log in on sign-up.
$ex   = $wpdb->prefix . 'uwp_form_extras';
$dups = $wpdb->get_col( "SELECT e.id FROM $ex e JOIN $ex k ON k.form_type = e.form_type AND k.form_id = e.form_id AND k.site_htmlvar_name = e.site_htmlvar_name AND k.id < e.id WHERE e.form_type = 'register'" );
foreach ( $dups as $id ) { $wpdb->delete( $ex, array( 'id' => (int) $id ) ); }
echo '   UsersWP duplicate sign-up rows removed: ' . count( $dups ) . "\n";
$s = get_option( 'uwp_settings' );
$s['uwp_registration_action'] = 'auto_approve_login';
foreach ( (array) ( $s['multiple_registration_forms'] ?? array() ) as $k => $f ) { $s['multiple_registration_forms'][ $k ]['reg_action'] = 'auto_approve_login'; }
update_option( 'uwp_settings', $s );
foreach ( $titles as $opt => $t ) {
	$pid = (int) uwp_get_option( $opt );
	$arr = array( 'ID' => $pid, 'post_title' => $t[0], 'post_excerpt' => $t[1] );
	if ( 'register_page' === $opt ) { $arr['post_name'] = 'venue-signup'; }
	if ( 'account_page' === $opt ) { $arr['post_name'] = 'venue-account'; } // Redirect #5 keeps /account/ for the advertise page.
	wp_update_post( $arr );
}
foreach ( array( 'profile_page', 'users_page', 'user_list_item_page' ) as $opt ) { // Public member list + profiles: off (privacy).
	if ( $pid = (int) uwp_get_option( $opt ) ) { wp_update_post( array( 'ID' => $pid, 'post_status' => 'draft' ) ); }
}
// GetPaid: USD, admin copies to the editor, NO Test Gateway on live, page titles. Stripe live keys: Andrew connects after the run.
wpinv_update_option( 'currency', 'USD' );
wpinv_update_option( 'admin_email', get_user_by( 'login', 'Andrew Morgan' )->user_email );
wpinv_update_option( 'manual_active', 0 );
wpinv_update_option( 'manual_admins_only', 1 );
// Emails (0.2.35, Andrew 2026-11-30): no "Your subscription has been activated" (sent twice on a first renewal; venue +
// admin copy); renewal payments get the normal "invoice paid" receipt instead (GetPaid's default sends nothing on renewals).
wpinv_update_option( 'email_subscription_active_active', 0 );
wpinv_update_option( 'email_subscription_active_admin_bcc', 0 );
wpinv_update_option( 'email_completed_invoice_renewal_active', 1 );
foreach ( $gp_titles as $opt => $t ) {
	if ( $pid = (int) wpinv_get_option( $opt ) ) { wp_update_post( array( 'ID' => $pid, 'post_title' => $t[0], 'post_excerpt' => $t[1] ) ); }
}
// GeoDirectory: "Is claimed?" field (admin only), GetPaid as the Pricing Manager cart.
if ( ! geodir_get_field_infoby( 'htmlvar_name', 'claimed', 'gd_place' ) ) {
	$pre = apply_filters( 'geodir_custom_fields_predefined', array(), 'gd_place' );
	if ( empty( $pre['claimed'] ) && function_exists( 'geodir_claim_predefined_custom_fields' ) ) { // The filter is admin-only (wp-cli = front end).
		$pre = geodir_claim_predefined_custom_fields( array(), 'gd_place' );
	}
	$f   = $pre['claimed']['defaults'];
	$f['post_type'] = 'gd_place'; $f['field_type'] = 'checkbox'; $f['field_type_key'] = 'claimed'; $f['for_admin_use'] = true;
	$r = GeoDir_Settings_Cpt_Cf::save_custom_field( $f );
	echo '   "Is claimed?" field: ' . ( is_wp_error( $r ) ? 'ERROR ' . $r->get_error_message() : 'created ' . ( is_scalar( $r ) ? $r : 'ok' ) ) . "\n";
}
geodir_update_option( 'pm_cart', 'invoicing' );
// Packages: Featured Happy Hour (model of 2026-11-30): $500/month, month to month. $500 charged at purchase as a one-time fee
// (hhv_first_payment) for the first paid month; the item's free trial is a placeholder: the theme sets Stripe's first renewal
// to the next 1st or 15th per purchase (inc/featured.php). Free = claim plans.
$free = (int) geodir_pricing_default_package_id( 'gd_place' );
$fid  = GeoDir_Pricing_Package::insert_package( array(
	'post_type' => 'gd_place', 'name' => 'Featured Happy Hour', 'title' => 'Featured Happy Hour',
	'description' => '$500 per month. Month to month, cancel any time. Billed on the 1st or the 15th.',
	'amount' => '500', 'time_interval' => 1, 'time_unit' => 'M', 'recurring' => 1, 'recurring_limit' => 0,
	'trial' => 1, 'trial_amount' => '0', 'trial_interval' => 1, 'trial_unit' => 'M',
	'downgrade_pkg' => $free, 'is_default' => 0, 'display_order' => 2, 'post_status' => 'publish', 'status' => 1, 'exclude_field' => array( 'claimed' ),
), true );
if ( is_wp_error( $fid ) ) { echo 'SKIP package: ' . $fid->get_error_message() . "\nVERIFY FAILED\n"; return; }
foreach ( array( 'image_limit' => 0, 'category_limit' => 0, 'tag_limit' => 0, 'desc_limit' => 0, 'use_desc_limit' => 0, 'max_posts' => 0,
	'disable_editor' => 0, 'disable_reviews' => 0, 'is_private' => 0, 'hhv_first_payment' => 500, 'trial_limit' => 0 ) as $k => $v ) {
	GeoDir_Pricing_Package::update_meta( $fid, $k, $v );
}
GeoDir_Pricing_Package::update_meta( $free, 'claim_packages', $free . ',' . $fid );
$geodir_pricing_manager->cart->sync_item_to_package( $free );
$geodir_pricing_manager->cart->sync_item_to_package( $fid );
// Pages.
$claim = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_author' => 2, 'post_name' => 'claim-your-listing', 'post_title' => 'Claim your listing',
	'post_excerpt' => 'Keep your happy hour up to date for free, or get it featured.', 'post_content' => '<!-- wp:shortcode -->[hhv_claim]<!-- /wp:shortcode -->' ) );
$adv   = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_author' => 2, 'post_name' => 'advertise', 'post_title' => 'Advertise',
	'post_excerpt' => 'Fill the bar before the dinner rush.', 'post_content' => '<!-- wp:paragraph --><p>This page is built by the theme (blocks/advertise). Edit the copy in the theme, not here.</p><!-- /wp:paragraph -->' ) );
$terms = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_author' => 2, 'post_name' => 'advertiser-terms', 'post_title' => 'Advertiser Terms',
	'post_content' => wp_slash( $terms_html ) ) ); // wp_insert_post unslashes.
update_post_meta( $adv, 'rank_math_title', $ADV_TITLE );
update_post_meta( $adv, 'rank_math_description', $ADV_DESC );
// Rank Math: every old advertise address -> /advertise/ in one hop; old pages out of the sitemap.
$to = get_permalink( $adv );
foreach ( array( 5, 20 ) as $rid ) {
	$wpdb->update( $red, array( 'url_to' => $to, 'updated' => current_time( 'mysql' ) ), array( 'id' => $rid ) );
	$wpdb->delete( $red . '_cache', array( 'redirection_id' => $rid ) );
}
foreach ( array( 'happy-hour-marketing/', 'advertise-with-happy-hour-vegas/' ) as $from ) {
	$wpdb->insert( $red, array( 'sources' => $red_src( $from ), 'url_to' => $to, 'header_code' => 301, 'hits' => 0, 'status' => 'active', 'created' => current_time( 'mysql' ), 'updated' => current_time( 'mysql' ) ) );
}
$sm['exclude_posts'] = '8807,2395,6825';
update_option( 'rank-math-options-sitemap', $sm );
// GetPaid invoices (public post type wpi_invoice): never indexed, never in the sitemap (theme 0.2.21+ also forces this).
$rt = get_option( 'rank-math-options-titles' );
$rt['pt_wpi_invoice_custom_robots'] = 'on';
$rt['pt_wpi_invoice_robots']        = array( 'noindex', 'nofollow' );
update_option( 'rank-math-options-titles', $rt );
$sm = get_option( 'rank-math-options-sitemap' );
$sm['pt_wpi_invoice_sitemap'] = 'off';
update_option( 'rank-math-options-sitemap', $sm );
// Venue sign-ups on.
update_option( 'users_can_register', 1 );

/* ---------- 3. Verify ---------- */
echo "3. verify\n";
wp_cache_flush();
$GLOBALS['geodir_field_infoby'] = array(); // GeoDirectory's own lookup memory (kept "no claimed field" from the before checks).
$problems = array();
$s = get_option( 'uwp_settings' );
$expect( 'auto_approve_login' === ( $s['multiple_registration_forms'][0]['reg_action'] ?? '' ), 'UsersWP sign-up action' );
$expect( 5 === count( get_register_form_fields( 1 ) ), 'UsersWP sign-up fields: ' . count( get_register_form_fields( 1 ) ) . ' (want 5)' );
$expect( 'venue-signup' === get_post_field( 'post_name', (int) uwp_get_option( 'register_page' ) ), 'sign-up page address' );
$expect( 'venue-account' === get_post_field( 'post_name', (int) uwp_get_option( 'account_page' ) ), 'account page address' );
foreach ( $titles as $opt => $t ) { $expect( $t[0] === get_the_title( (int) uwp_get_option( $opt ) ), "title of $opt" ); }
foreach ( array( 'profile_page', 'users_page', 'user_list_item_page' ) as $opt ) { $pid = (int) uwp_get_option( $opt ); $expect( ! $pid || 'draft' === get_post_status( $pid ), "$opt is not draft" ); }
$expect( 'USD' === wpinv_get_currency(), 'GetPaid currency' );
$expect( wpinv_get_admin_email() === get_user_by( 'login', 'Andrew Morgan' )->user_email, 'GetPaid admin email' );
$expect( 0 === (int) wpinv_get_option( 'manual_active', 1 ), 'Test Gateway still active on live' );
$expect( ! ( new GetPaid_Notification_Email( 'subscription_active' ) )->is_active(), '"subscription activated" email still on' );
$expect( 1 === (int) wpinv_get_option( 'email_completed_invoice_renewal_active', 0 ) && ( new GetPaid_Notification_Email( 'completed_invoice' ) )->is_active(), 'renewal receipts not on' );
$expect( function_exists( 'hhv_sponsor_sync_expire' ) && function_exists( 'hhv_renewal_period' ), 'renewal fixes (theme 0.2.35+): expire_date = Sponsor until, renewal invoice line' );
$expect( (bool) geodir_get_field_infoby( 'htmlvar_name', 'claimed', 'gd_place' ), '"Is claimed?" field missing' );
$expect( 'invoicing' === geodir_get_option( 'pm_cart' ), 'Pricing Manager cart' );
$p = geodir_pricing_get_package( (int) $fid );
$expect( $p && 'Featured Happy Hour' === $p->name && 500 == $p->amount && 1 == $p->recurring && 1 == $p->trial_interval && 'M' === $p->trial_unit && (int) $p->downgrade_pkg === $free && 1 == $p->status, 'Featured Happy Hour package values' );
$expect( 500 == geodir_pricing_get_meta( $fid, 'hhv_first_payment', true ) && '0' === (string) geodir_pricing_get_meta( $fid, 'image_limit', true ) && '0' === (string) geodir_pricing_get_meta( $fid, 'trial_limit', true ), 'Featured package metas' );
$expect( ! geodir_pricing_is_featured( $fid ), 'GeoDirectory "featured" would switch on' );
$expect( "$free,$fid" === (string) geodir_pricing_get_meta( $free, 'claim_packages', true ), 'Free claim plans' );
$item = new WPInv_Item( (int) geodir_pricing_get_meta( $fid, 'invoicing_product_id', true ) );
$expect( $item->exists() && 500 == $item->get_price() && $item->is_recurring() && $item->has_free_trial() && 1 == $item->get_trial_interval(), 'GetPaid Featured item' );
$expect( '$500 per month' === hhv_package_price_line( $p ), 'claim page plan line' );
$expect( function_exists( 'hhv_featured_dates' ) && has_filter( 'getpaid_stripe_subscription_data' ), 'theme sets Stripe renewal day (inc/featured.php)' );
$expect( 'Active' === getpaid_get_subscription_status_label( 'trialling' ), 'subscription status label' );
$expect( function_exists( 'hhv_reservation_link' ) && function_exists( 'hhv_instagram_link' ) && acf_get_field( 'field_hhv_featured_reservations' ), 'listing buttons + Featured reservation link field (theme 0.2.30+)' );
$expect( hhv_advertise_featured_package() === (int) $fid, 'Advertise "Get featured" package lookup' );
$expect( (int) $claim === hhv_claim_page_id(), 'claim page' );
$expect( $terms && 'advertiser-terms' === get_post_field( 'post_name', $terms ) && 'publish' === get_post_status( $terms ) && $terms_html === trim( get_post_field( 'post_content', $terms ) ), 'Advertiser Terms page' );
$expect( function_exists( 'hhv_advertiser_terms_link' ) && has_action( 'getpaid_after_payment_form_pay_button' ), 'Advertiser Terms links (theme 0.2.36+)' );
$expect( 'advertise' === get_post_field( 'post_name', $adv ) && $ADV_TITLE === get_post_meta( $adv, 'rank_math_title', true ), 'advertise page' );
foreach ( array( 5, 20 ) as $rid ) { $expect( $to === $red_to( $rid ), "redirect #$rid" ); }
foreach ( array( 'happy-hour-marketing/', 'advertise-with-happy-hour-vegas/' ) as $from ) { $expect( $to === (string) $wpdb->get_var( $wpdb->prepare( "SELECT url_to FROM $red WHERE sources = %s AND status = 'active'", $red_src( $from ) ) ), "redirect /$from" ); }
$expect( '8807,2395,6825' === get_option( 'rank-math-options-sitemap' )['exclude_posts'], 'sitemap exclude' );
$expect( '1' === (string) get_option( 'users_can_register' ), 'users_can_register' );
$expect( array( 'noindex', 'nofollow' ) === ( get_option( 'rank-math-options-titles' )['pt_wpi_invoice_robots'] ?? null ) && 'off' === ( get_option( 'rank-math-options-sitemap' )['pt_wpi_invoice_sitemap'] ?? '' ), 'invoices noindex + out of sitemap' );
$expect( true === apply_filters( 'rank_math/sitemap/exclude_post_type', false, 'wpi_invoice' ), 'theme invoice sitemap guard' );
echo "   Featured package $fid, item {$item->get_id()}, claim page $claim, advertise page $adv, terms page $terms\n";
echo $problems ? 'SUMMARY ' . count( $problems ) . " problem(s)\nVERIFY FAILED\n" : "SUMMARY all settings verified\nVERIFY OK\n";
