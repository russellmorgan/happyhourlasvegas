<?php
// Hide only the VAT Number field on GetPaid's default checkout form (Andrew 2026-12-01). Everything else unchanged.
$f   = wpinv_get_default_payment_form();
$els = get_post_meta( $f, 'wpinv_form_elements', true );
$before = md5( serialize( $els ) );
$hit = 0;
foreach ( $els as $i => $e ) {
	if ( 'address' !== $e['type'] ) { continue; }
	foreach ( $e['fields'] as $j => $x ) {
		if ( 'wpinv_vat_number' === $x['name'] ) { $els[ $i ]['fields'][ $j ]['visible'] = false; $hit++; }
	}
}
if ( 1 !== $hit ) { echo "VAT field found $hit times, nothing changed\n"; return; }
update_post_meta( $f, 'wpinv_form_elements', $els );
$after = get_post_meta( $f, 'wpinv_form_elements', true );
$visible = array();
foreach ( $after as $e ) { if ( 'address' === $e['type'] ) { foreach ( $e['fields'] as $x ) { if ( ! empty( $x['visible'] ) ) { $visible[] = str_replace( 'wpinv_', '', $x['name'] ); } } } }
echo "form $f: visible address fields now: " . implode( ', ', $visible ) . "\n";
echo ( in_array( 'vat_number', $visible, true ) ? 'VERIFY FAILED' : 'VERIFY OK' ) . " (elements " . count( $after ) . ")\n";
