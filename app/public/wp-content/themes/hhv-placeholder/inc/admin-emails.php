<?php
/**
 * Editor inbox for plugin "admin" emails. WordPress's own admin email belongs to the developer, so GeoDirectory
 * (incl. Claim Listings: new claim requests), UsersWP (new venue accounts) and GetPaid (admin copies of invoices)
 * send their admin emails to the editor instead. Customer emails (to the venue) are not changed.
 * Address: option `hhv_sales_email` (comma list), else the "Andrew Morgan" login's email. Also used by inc/sponsor.php.
 */

/** Editor email address(es) as an array. */
function hhv_editor_emails() {
	$to = array_filter( array_map( 'trim', explode( ',', (string) get_option( 'hhv_sales_email', '' ) ) ), 'is_email' );
	if ( ! $to && ( $u = get_user_by( 'login', 'Andrew Morgan' ) ) && is_email( $u->user_email ) ) {
		$to = array( $u->user_email );
	}
	return array_values( $to );
}

/** Same, as one comma list for plugins that expect a string ('' = leave the plugin's default). */
function hhv_editor_email_list() {
	return implode( ',', hhv_editor_emails() );
}

add_filter( 'geodir_admin_email', function ( $email ) { // GeoDirectory + Claim Listings admin emails.
	return hhv_editor_email_list() ?: $email;
} );

add_filter( 'uwp_send_email_to', function ( $to, $email_name = '', $vars = array(), $is_admin = false ) { // UsersWP: admin copies only.
	return $is_admin ? ( hhv_editor_email_list() ?: $to ) : $to;
}, 10, 4 );

add_filter( 'wpinv_admin_email', function ( $email ) { // GetPaid admin copies (BCC) + admin notices.
	return hhv_editor_email_list() ?: $email;
} );
