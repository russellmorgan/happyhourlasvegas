<?php
$inv  = wpinv_get_invoice( 9021 );
echo "invoice {$inv->get_number()} status {$inv->get_status()} total {$inv->get_total()} mode {$inv->get_mode()} paid {$inv->get_date_completed()}\n";
$subs = getpaid_get_subscriptions( array( 'parent_payment_id' => 9021 ) );
foreach ( (array) $subs as $sub ) {
	echo "subscription {$sub->get_id()} status {$sub->get_status()} amount {$sub->get_recurring_amount()} next {$sub->get_next_renewal_date()} expiration {$sub->get_expiration()} times billed {$sub->get_times_billed()} remote " . ( $sub->get_profile_id() ? '(set)' : '(empty)' ) . "\n";
}
if ( ! $subs ) { echo "NO subscription found\n"; }
$l = (int) get_option( 'hhv_test_hidden_listing' );
echo "listing $l: status " . get_post_status( $l ) . ', package ' . geodir_get_post_meta( $l, 'package_id', true ) . ', expire ' . geodir_get_post_meta( $l, 'expire_date', true ) . ', author ' . get_post_field( 'post_author', $l ) . "\n";
foreach ( array( 'hhv_paid', 'hhv_sponsor', 'hhv_sponsor_from', 'hhv_sponsor_until', 'hhv_sponsor_renews', 'hhv_grid_date' ) as $k ) {
	echo "  $k = " . json_encode( get_post_meta( $l, $k, true ) ) . "\n";
}
echo '  sponsor log: ' . json_encode( get_post_meta( $l, 'hhv_sponsor_log', true ) ) . "\n";
echo "invoice notes:\n";
foreach ( array_reverse( (array) wpinv_get_invoice_notes( 9021 ) ) as $n ) { echo '  ' . $n->comment_date . ' ' . wp_strip_all_tags( $n->comment_content ) . "\n"; }
