<?php
try {
// Read-only Stripe look-up through GetPaid's own client (no keys printed).
$g = getpaid()->gateways['stripe'] ?? null;
if ( ! $g ) { echo "no stripe gateway\n"; return; }
$inv    = wpinv_get_invoice( 9021 );
$stripe = $g->get_stripe( $inv );
$pi  = $stripe->paymentIntents->retrieve( 'pi_3UhuuMP97KTDk80I1QwwIeZF' );
$ch  = $stripe->charges->retrieve( 'ch_3UhuuMP97KTDk80I1v2MIkTo' );
echo "payment intent: {$pi->status}, livemode " . json_encode( $pi->livemode ) . "\n";
echo "first charge: amount {$ch->amount} refunded " . json_encode( $ch->refunded ) . " amount_refunded {$ch->amount_refunded}\n";
$sub = $stripe->subscriptions->retrieve( 'sub_1Uhuz9P97KTDk80IaEos5H9m' );
echo "subscription: {$sub->status}, canceled_at " . ( $sub->canceled_at ? gmdate( 'Y-m-d H:i', $sub->canceled_at ) . ' UTC' : '-' ) . ", trial_end " . ( $sub->trial_end ? gmdate( 'Y-m-d H:i', $sub->trial_end ) : '-' ) . "\n";
$in = $stripe->invoices->retrieve( 'in_1Uhuz9P97KTDk80IPXRVAH3o' );
echo "stripe invoice in_...: status {$in->status} total {$in->total}\n";
foreach ( $stripe->events->all( array( 'limit' => 15, 'created' => array( 'gte' => time() - 7200 ) ) )->data as $e ) {
	echo gmdate( 'H:i:s', $e->created ) . " UTC  {$e->type}  pending_webhooks {$e->pending_webhooks}\n";
}
foreach ( $stripe->webhookEndpoints->all( array( 'limit' => 10 ) )->data as $w ) {
	echo "endpoint: {$w->url} status {$w->status} events " . count( $w->enabled_events ) . ' (' . implode( ',', array_slice( $w->enabled_events, 0, 20 ) ) . ")\n";
}

} catch ( Exception $e ) { echo 'Stripe error: ' . $e->getMessage() . "\n"; }
