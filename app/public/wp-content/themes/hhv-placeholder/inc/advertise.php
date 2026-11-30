<?php
/**
 * Advertise page helpers (blocks/advertise): the Featured Happy Hour package ID for "Get featured", and the short
 * "Let's talk" / "Book a round" contact form (a <dialog>, assets/js/advertise.js) that emails the editor inbox.
 *
 * The page is cached by Cloudflare, so the form uses no WordPress nonce (it would go stale). Instead: a signed time
 * stamp (form must be at least 3 seconds and at most 30 days old), a hidden "leave this empty" field, and at most
 * 5 messages per hour per visitor. Every message is also kept in the private option `hhv_talk_log` (last 50), so
 * nothing is lost if an email fails.
 */

/** ID of the "Featured Happy Hour" package (Pricing Manager), 0 if missing. */
function hhv_advertise_featured_package() {
	global $wpdb;
	static $id = null;
	if ( null === $id ) {
		$id = defined( 'GEODIR_PRICING_PACKAGES_TABLE' ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . GEODIR_PRICING_PACKAGES_TABLE . ' WHERE name = %s AND status = 1 ORDER BY id LIMIT 1', 'Featured Happy Hour' ) ) : 0;
	}
	return $id;
}

/** Signed time stamp for the form. */
function hhv_talk_stamp( $t = null ) {
	$t = $t ?? time();
	return $t . '.' . substr( hash_hmac( 'sha256', 'hhv_talk|' . $t, wp_salt( 'nonce' ) ), 0, 20 );
}

/** The contact dialog (rendered once, at the end of the advertise page). */
function hhv_advertise_talk_dialog() {
	ob_start();
	?>
	<dialog class="hhv-adv__dialog" id="hhv-talk" aria-labelledby="hhv-talk-title" closedby="any">
		<form class="hhv-card hhv-adv__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<button class="hhv-adv__close" type="button" data-hhv-talk-close aria-label="Close">&times;</button>
			<h2 class="hhv-display hhv-h2" id="hhv-talk-title">Let's talk</h2>
			<p class="hhv-adv__form-topic" data-hhv-talk-topic-label></p>
			<input type="hidden" name="action" value="hhv_talk">
			<input type="hidden" name="topic" value="" data-hhv-talk-topic>
			<input type="hidden" name="stamp" value="<?php echo esc_attr( hhv_talk_stamp() ); ?>">
			<p class="hhv-adv__hp" aria-hidden="true"><label>Leave this empty <input name="website" tabindex="-1" autocomplete="off"></label></p>
			<p><label for="hhv-talk-name">Name</label><input class="hhv-input" id="hhv-talk-name" name="name" required autocomplete="name"></p>
			<p><label for="hhv-talk-biz">Business</label><input class="hhv-input" id="hhv-talk-biz" name="business" required autocomplete="organization"></p>
			<p><label for="hhv-talk-email">Email</label><input class="hhv-input" id="hhv-talk-email" name="email" type="email" required autocomplete="email"></p>
			<p><label for="hhv-talk-phone">Phone</label><input class="hhv-input" id="hhv-talk-phone" name="phone" type="tel" autocomplete="tel"></p>
			<p><label for="hhv-talk-msg">Message</label><textarea class="hhv-input" id="hhv-talk-msg" name="message" rows="4" required></textarea></p>
			<p><button class="hhv-btn hhv-btn--teal" type="submit">Send</button></p>
		</form>
	</dialog>
	<?php
	return ob_get_clean();
}

/** Form handler (logged in or not). Always ends with a redirect back to the advertise page. */
function hhv_talk_submit() {
	$back = wp_get_referer() && false !== strpos( wp_get_referer(), '/advertise' ) ? strtok( wp_get_referer(), '?#' ) : home_url( '/advertise/' );
	$done = fn( $state ) => wp_safe_redirect( add_query_arg( 'talk', $state, $back ) . '#talk-sent' ) || true;

	$f = array();
	foreach ( array( 'name', 'business', 'email', 'phone', 'topic' ) as $k ) {
		$f[ $k ] = sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) );
	}
	$f['message'] = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
	$f['topic']   = in_array( $f['topic'], array( 'The Group Tab', 'Buy the Round' ), true ) ? $f['topic'] : 'Advertising';

	// Spam checks: honeypot, signed and plausible time stamp, rate limit.
	list( $t, $sig ) = array_pad( explode( '.', (string) ( $_POST['stamp'] ?? '' ), 2 ), 2, '' );
	$age  = time() - (int) $t;
	$spam = '' !== trim( (string) ( $_POST['website'] ?? '' ) ) || ! hash_equals( hhv_talk_stamp( (int) $t ), (int) $t . '.' . $sig ) || $age < 3 || $age > 30 * DAY_IN_SECONDS;
	$ip   = substr( hash( 'sha256', ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '' ) . wp_salt() ), 0, 16 );
	$hits = (int) get_transient( 'hhv_talk_' . $ip );
	if ( $spam || $hits >= 5 ) {
		$done( 'sent' ); // Don't tell bots they were caught.
		exit;
	}
	if ( '' === $f['name'] || '' === $f['business'] || ! is_email( $f['email'] ) || '' === trim( $f['message'] ) ) {
		$done( 'error' );
		exit;
	}
	set_transient( 'hhv_talk_' . $ip, $hits + 1, HOUR_IN_SECONDS );

	$log   = (array) get_option( 'hhv_talk_log', array() );
	$log[] = $f + array( 'when' => current_time( 'mysql' ) );
	update_option( 'hhv_talk_log', array_slice( $log, -50 ), false );

	$to = function_exists( 'hhv_editor_emails' ) ? hhv_editor_emails() : array();
	if ( $to ) {
		$body = implode( "\n", array(
			'New message from the Advertise page (' . $f['topic'] . ')',
			'',
			'Name: ' . $f['name'],
			'Business: ' . $f['business'],
			'Email: ' . $f['email'],
			'Phone: ' . ( $f['phone'] ?: 'not given' ),
			'',
			$f['message'],
			'',
			'Reply to this email to answer them directly.',
		) );
		$headers = array( 'Reply-To: ' . str_replace( array( "\r", "\n", '<', '>', ',' ), '', $f['name'] ) . ' <' . $f['email'] . '>' );
		wp_mail( $to, '[Happy Hour Vegas] ' . $f['topic'] . ': ' . $f['business'], $body, $headers );
	}
	$done( 'sent' );
	exit;
}
add_action( 'admin_post_nopriv_hhv_talk', 'hhv_talk_submit' );
add_action( 'admin_post_hhv_talk', 'hhv_talk_submit' );
