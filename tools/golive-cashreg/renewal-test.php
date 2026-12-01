<?php
/**
 * STAGING renewal test (Stripe TEST mode only). Must run after 00:00 UTC on the day after the subscription started
 * (GetPaid counts a charge on the start day as the first payment). Runs ONCE per subscription (refuses a second time).
 *   check:  wp eval-file - < renewal-test.php                  (read only: shows the "before" values)
 *   run:    HHV_RENEW=1 wp eval-file - < renewal-test.php      (ends Stripe's trial now on $SUB, waits for the webhook)
 * Expect (theme 0.2.35+): one GetPaid renewal invoice $500 whose line reads "Featured Happy Hour: [start] to [end]" at
 * $500 (no fee line, no "(r)"), a receipt email to the venue, NO "subscription activated" email, NO "New sponsor" email,
 * expire_date = Sponsor until, grid date unchanged. Never prints keys.
 * Note: ending the trial early makes Stripe charge a month ahead of schedule and re-anchor to today, so Sponsor until
 * may stay where it is (it never moves backwards); a real renewal on the billing day moves it a month.
 */
$SUB = 8; $LISTING = 9004; $MAIL = '/home/happyho7/tmp/addon-test/mail.log';
if ( false === strpos( home_url(), '/staging' ) ) { echo "STOP: not staging\n"; return; }
$sub = new WPInv_Subscription( $SUB );
if ( ! $sub->exists() ) { echo "STOP: no subscription $SUB\n"; return; }
$parent = $sub->get_parent_invoice();
if ( ! $parent || 'test' !== $parent->get_mode() ) { echo "STOP: parent invoice is not TEST mode\n"; return; }
if ( ! in_array( $LISTING, array_map( 'intval', hhv_sponsor_subscription_posts( $sub ) ), true ) ) { echo "STOP: listing $LISTING is not on subscription $SUB\n"; return; }
$done = (array) get_option( 'hhv_renewal_test_done', array() );
if ( in_array( $SUB, $done, true ) || $sub->get_child_payments( false ) ) { echo "STOP: subscription $SUB was already renewed (test runs once per subscription)\n"; return; }
$start_day = gmdate( 'Ymd', strtotime( $sub->get_date_created() ) );
if ( gmdate( 'Ymd' ) === $start_day ) { echo "STOP: still the subscription's start day in UTC (" . gmdate( 'H:i' ) . " UTC); wait until 00:00 UTC\n"; return; }
$snap = function () use ( $SUB, $LISTING, $MAIL ) {
	wp_cache_flush(); $s = new WPInv_Subscription( $SUB );
	$kids = $s->get_child_payments( false );
	$last = $kids ? end( $kids ) : 0;
	return array( 'status' => $s->get_status(), 'next_charge' => $s->get_expiration(), 'times_billed' => $s->get_times_billed(), 'renewal_invoices' => count( $kids ),
		'last_child' => $last ? (int) ( is_object( $last ) ? $last->ID : $last ) : 0, 'sponsor_from' => get_post_meta( $LISTING, 'hhv_sponsor_from', true ), 'sponsor_until' => get_post_meta( $LISTING, 'hhv_sponsor_until', true ),
		'paid' => get_post_meta( $LISTING, 'hhv_paid', true ), 'featured_card' => get_post_meta( $LISTING, 'hhv_sponsor', true ), 'package' => geodir_get_post_meta( $LISTING, 'package_id', true ), 'expire_date' => geodir_get_post_meta( $LISTING, 'expire_date', true ),
		'post_status' => get_post_status( $LISTING ), 'grid_date' => get_post_meta( $LISTING, 'hhv_grid_date', true ), 'mail_lines' => file_exists( $MAIL ) ? count( file( $MAIL ) ) : 0 );
};
$before = $snap();
echo "BEFORE " . wp_json_encode( $before ) . "\n";
if ( ! getenv( 'HHV_RENEW' ) ) { echo "check only (set HHV_RENEW=1 to run)\n"; return; }
$gw = getpaid()->gateways['stripe'] ?? null;
if ( ! $gw ) { echo "STOP: Stripe gateway not loaded\n"; return; }
$done[] = $SUB; update_option( 'hhv_renewal_test_done', $done, false ); // Mark first: never charge the same subscription twice.
try {
	$stripe = $gw->get_stripe( $parent );
	$r = $stripe->subscriptions->update( $sub->get_profile_id(), array( 'trial_end' => 'now', 'proration_behavior' => 'none' ) );
	echo "Stripe: trial ended now, subscription status " . $r->status . "\n";
} catch ( Exception $e ) { echo "STOP: Stripe error: " . $e->getMessage() . "\n"; return; }
$after = $before;
for ( $i = 0; $i < 45; $i++ ) { sleep( 2 ); $after = $snap(); if ( $after['renewal_invoices'] > $before['renewal_invoices'] ) break; }
sleep( 8 ); $after = $snap(); // Let the webhook finish (renewal hooks run after the invoice is saved).
echo "AFTER  " . wp_json_encode( $after ) . "\n";
$ok = true; $say = function ( $good, $what ) use ( &$ok ) { $ok = $ok && $good; echo ( $good ? 'OK   ' : 'FAIL ' ) . $what . "\n"; };
$say( $after['renewal_invoices'] === $before['renewal_invoices'] + 1, 'one new renewal invoice' );
if ( $after['last_child'] ) {
	$inv = wpinv_get_invoice( $after['last_child'] );
	$lines = array(); $line_ok = false;
	foreach ( $inv->get_items() as $it ) {
		$shown = getpaid_get_invoice_line_item_name( $it, $inv, 'invoice' );
		$lines[] = $shown . ' | price ' . $it->get_price() . ' | subtotal ' . $it->get_sub_total() . ' | renewal subtotal ' . $it->get_recurring_sub_total();
		$line_ok = $line_ok || ( preg_match( '/^Featured Happy Hour: [A-Z][a-z]+ \d+ to [A-Z][a-z]+ \d+$/', $shown ) && 500.0 === (float) $it->get_sub_total() && 500.0 === (float) $it->get_recurring_sub_total() );
	}
	echo "     renewal invoice " . $inv->get_number() . " (ID " . $inv->get_id() . "): status " . $inv->get_status() . ", total " . $inv->get_total() . "\n     lines: " . implode( '; ', $lines ) . "\n";
	$say( 500.0 === (float) $inv->get_total() && $inv->is_paid(), 'renewal invoice paid, $500' );
	$say( ! $inv->get_fees(), 'no one-time fee line on the renewal' );
	$say( $line_ok, 'line reads "Featured Happy Hour: [start] to [end]" at $500' );
}
$say( $after['times_billed'] === $before['times_billed'] + 1, 'times billed +1' );
echo "     next charge " . $before['next_charge'] . ' -> ' . $after['next_charge'] . "; Sponsor until " . $before['sponsor_until'] . ' -> ' . $after['sponsor_until'] . "\n";
$want = $after['sponsor_until'] ? DateTime::createFromFormat( '!Ymd', $after['sponsor_until'] )->format( 'Y-m-d' ) : '-';
$say( $want === $after['expire_date'], 'expire_date = Sponsor until (' . $after['expire_date'] . ' / ' . $after['sponsor_until'] . ')' );
$say( $after['sponsor_from'] === $before['sponsor_from'] && $after['paid'] === $before['paid'] && $after['package'] === $before['package'] && 'publish' === $after['post_status'], 'Sponsor from, Paid, package unchanged; still published' );
$say( $after['grid_date'] === $before['grid_date'], 'grid date unchanged' );
$new_mail = file_exists( $MAIL ) ? array_slice( file( $MAIL ), $before['mail_lines'] ) : array();
$heads = array_values( array_filter( array_map( 'trim', $new_mail ), function ( $l ) { return (bool) preg_match( '/^\d\d:\d\d:\d\d\t/', $l ); } ) );
echo "     emails since the renewal:\n       " . ( $heads ? implode( "\n       ", $heads ) : 'none' ) . "\n";
$say( ! preg_grep( '/activated/i', $heads ), 'no "subscription activated" email' );
$say( ! preg_grep( '/New sponsor/', $heads ), 'no "New sponsor" email' );
$say( 1 === count( preg_grep( '/^\S+\t[^\t]*example\.com\t/', $heads ) ), 'exactly one email to the venue (the receipt)' );
echo $ok ? "RENEWAL TEST PASSED\n" : "RENEWAL TEST: SEE FAILS ABOVE\n";
