<?php
/**
 * Venue accounts (cash register v1, step 2a): "Claim this listing" button, the claim page ([hhv_claim] on the page with
 * slug `claim-your-listing`), sign-up / login routing, the "Your listings" panel on the account page, and the HHV look
 * for UsersWP + GetPaid pages (assets/css/venue.css, scoped to body.hhv-venue).
 *
 * Claim flow: listing page button -> /claim-your-listing/?listing=ID (&package=ID to preselect, e.g. Featured)
 *   -> logged out: create a venue account or log in, then come straight back here
 *   -> form (name, phone, role, note, plan) -> Free: claim waits for the editor's approval (GD Claims list)
 *                                           -> Featured Happy Hour: GetPaid checkout, approved on payment (inc/sponsor.php)
 * Venues (anyone who can't edit others' posts) never see wp-admin: login and wp-admin go to the account page.
 */

/** Page IDs of the venue pages: UsersWP (login, sign-up, account, password) + GetPaid (checkout, invoices...) + claim page. */
function hhv_venue_page_ids() {
	static $ids = null;
	if ( null === $ids ) {
		$ids = array();
		if ( function_exists( 'uwp_get_option' ) ) {
			foreach ( array( 'login_page', 'register_page', 'account_page', 'forgot_page', 'reset_page', 'change_page' ) as $k ) {
				$ids[] = (int) uwp_get_option( $k );
			}
		}
		if ( function_exists( 'wpinv_get_option' ) ) {
			foreach ( array( 'checkout_page', 'invoice_history_page', 'success_page', 'failure_page', 'invoice_subscription_page' ) as $k ) {
				$ids[] = (int) wpinv_get_option( $k );
			}
		}
		$ids[] = hhv_claim_page_id();
		$ids   = array_values( array_filter( array_unique( $ids ) ) );
	}
	return $ids;
}

function hhv_is_venue_page( $id = 0 ) {
	$id = $id ?: ( is_singular( 'page' ) ? get_queried_object_id() : 0 );
	return $id && in_array( (int) $id, hhv_venue_page_ids(), true );
}

/** The claim page (slug claim-your-listing). */
function hhv_claim_page_id() {
	static $id = null;
	if ( null === $id ) {
		$p  = get_page_by_path( 'claim-your-listing' );
		$id = $p && 'publish' === $p->post_status ? (int) $p->ID : 0;
	}
	return $id;
}

function hhv_claim_url( $listing = 0, $package = 0 ) {
	$id = hhv_claim_page_id();
	if ( ! $id ) {
		return '';
	}
	return add_query_arg( array_filter( array( 'listing' => (int) $listing, 'package' => (int) $package ) ), get_permalink( $id ) );
}

function hhv_account_url() {
	$id = function_exists( 'uwp_get_option' ) ? (int) uwp_get_option( 'account_page' ) : 0;
	return $id ? get_permalink( $id ) : home_url( '/' );
}

/** UsersWP login / sign-up page URL that comes back to $back afterwards. */
function hhv_uwp_url( $which, $back = '' ) {
	$id  = function_exists( 'uwp_get_option' ) ? (int) uwp_get_option( 'login' === $which ? 'login_page' : 'register_page' ) : 0;
	$url = $id ? get_permalink( $id ) : wp_login_url();
	return $back ? add_query_arg( 'redirect_to', rawurlencode( $back ), $url ) : $url;
}

/** True when this listing can still be claimed (claims on, published, not claimed yet). */
function hhv_listing_claimable( $id ) {
	return class_exists( 'GeoDir_Claim_Post' ) && hhv_claim_page_id() && 'publish' === get_post_status( $id )
		&& GeoDir_Claim_Post::post_claim_allowed( $id ) && ! GeoDir_Claim_Post::is_claimed( $id ) && ! hhv_is_paused( $id );
}

/** Quiet "Own this spot? Claim your listing" line below the hours + map (blocks/venue-claim). Owner: "Get featured". */
function hhv_claim_cta_html( $id ) {
	if ( function_exists( 'hhv_featured_can_upgrade' ) && hhv_featured_can_upgrade( $id ) ) { // The owner, logged in (never cached).
		return sprintf(
			'<p class="hhv-claim-line">This is your listing. <a href="%s">Get featured</a> to put it at the top of the most relevant location, menu and vibe pages.</p>',
			esc_url( hhv_featured_upgrade_url( $id ) )
		);
	}
	if ( ! hhv_listing_claimable( $id ) || get_post_meta( $id, 'hhv_paid', true ) ) {
		return ''; // Paid placements are already our clients: no claim prompt on their page.
	}
	return sprintf(
		'<p class="hhv-claim-line">Own this spot? <a href="%s">Claim your listing</a></p>',
		esc_url( hhv_claim_url( $id ) )
	);
}

/* ---------- Claim page ---------- */

/** Packages a venue can pick when claiming this listing (Free + Featured Happy Hour), as id => package. */
function hhv_claim_packages( $listing ) {
	$ids = class_exists( 'GeoDir_Claim_Form' ) ? array_filter( array_map( 'absint', explode( ',', (string) GeoDir_Claim_Form::get_claim_packages( $listing ) ) ) ) : array();
	$out = array();
	foreach ( $ids as $pid ) {
		$p = geodir_pricing_get_package( $pid );
		if ( $p && ! empty( $p->status ) ) {
			$out[ $pid ] = $p;
		}
	}
	return $out;
}

/** One line per plan, e.g. "$500 per month" / "Free". */
function hhv_package_price_line( $p ) {
	if ( GeoDir_Pricing_Package::is_free( $p ) ) {
		return 'Free';
	}
	$first = (float) geodir_pricing_get_meta( $p->id, 'hhv_first_payment', true );
	$money = fn( $n ) => '$' . number_format( (float) $n, fmod( (float) $n, 1 ) ? 2 : 0 );
	if ( $first > 0 && abs( $first - (float) $p->amount ) < 0.01 && ! empty( $p->recurring ) ) {
		return $money( $p->amount ) . ' per month'; // Featured model (inc/featured.php); "cancel any time" is in the closing line.
	}
	$unit  = array( 'D' => 'day', 'W' => 'week', 'M' => 'month', 'Y' => 'year' )[ $p->time_unit ] ?? 'month';
	$every = (int) $p->time_interval > 1 ? (int) $p->time_interval . ' ' . $unit . 's' : $unit;
	if ( $first > 0 && ! empty( $p->trial ) && (int) $p->trial_interval > 0 ) {
		$tunit = array( 'D' => 'day', 'W' => 'week', 'M' => 'month', 'Y' => 'year' )[ $p->trial_unit ] ?? 'month';
		return sprintf( '%s for the first %d %ss, then %s a %s', $money( $first ), (int) $p->trial_interval, $tunit, $money( $p->amount ), $every );
	}
	return $money( $p->amount ) . ( ! empty( $p->recurring ) ? ' a ' . $every : '' );
}

/** What each plan includes (shown under the plan name). */
function hhv_package_perks( $p ) {
	return GeoDir_Pricing_Package::is_free( $p )
		? 'Your listing, verified by you. Send us new times, menus and photos. We review every change before it goes live.'
		: 'Be the headliner. We come to your happy hour to capture the experience and publish it at the top of the most relevant location, menu and vibe pages for maximum visibility. Plus, we amplify your story across our newsletter and publisher network to reach thousands of guests planning their next happy hour.';
}

/** Advertiser Terms page link (Andrew 2026-12-01): checkout, Featured plan cards, Advertise FAQ, footer. */
function hhv_advertiser_terms_url() {
	return home_url( '/advertiser-terms/' );
}
function hhv_advertiser_terms_link( $text = 'Advertiser Terms' ) {
	return '<a href="' . esc_url( hhv_advertiser_terms_url() ) . '">' . esc_html( $text ) . '</a>';
}
/** Checkout: "By buying, you agree to our Advertiser Terms" right under the pay button. */
add_action( 'getpaid_after_payment_form_pay_button', function () {
	echo '<p class="hhv-checkout-terms">By buying, you agree to our ' . hhv_advertiser_terms_link() . '.</p>'; // Escaped in the helper.
} );

/** Closing line under a paid plan card ('' for Free). */
function hhv_package_closing( $p ) {
	return GeoDir_Pricing_Package::is_free( $p ) ? '' : 'Month to month, cancel any time. Buy today, go live today.';
}

/** Published listings whose NAME contains every word typed (not addresses or descriptions), best matches first. */
function hhv_claim_search( $q ) {
	global $wpdb;
	$words = array_slice( array_filter( preg_split( '/\s+/', strtolower( trim( $q ) ) ), fn( $w ) => strlen( $w ) > 1 ), 0, 6 );
	if ( ! $words ) {
		return array();
	}
	$where = implode( ' AND ', array_fill( 0, count( $words ), 'post_title LIKE %s' ) );
	$args  = array_map( fn( $w ) => '%' . $wpdb->esc_like( $w ) . '%', $words );
	$ids   = $wpdb->get_col( $wpdb->prepare(
		"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'gd_place' AND post_status = 'publish' AND ( ( {$where} ) OR REPLACE( REPLACE( REPLACE( REPLACE( REPLACE( post_title, ' ', '' ), '\\'', '' ), '’', '' ), '&#8217;', '' ), '&#039;', '' ) LIKE %s ) ORDER BY ( post_title LIKE %s ) DESC, post_title ASC LIMIT 12",
		array_merge( $args, array( '%' . $wpdb->esc_like( preg_replace( "/[\\s'’]+/u", '', strtolower( trim( $q ) ) ) ) . '%', $wpdb->esc_like( strtolower( trim( $q ) ) ) . '%' ) ) // "topgolf" also finds "Top Golf".
	) );
	return array_map( 'get_post', $ids );
}

/** Handles the claim form POST before any output, so a paid plan can go straight to checkout. */
add_action( 'template_redirect', function () {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['hhv_claim'] ) || ! hhv_claim_page_id() || ! is_page( hhv_claim_page_id() ) ) {
		return;
	}
	$listing = absint( $_POST['listing'] ?? 0 );
	$back    = hhv_claim_url( $listing, absint( $_POST['gd_claim_user_package'] ?? 0 ) );
	$fail    = function ( $msg ) use ( $back ) {
		set_transient( 'hhv_claim_msg_' . get_current_user_id(), $msg, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( $back . '#claim' );
		exit;
	};
	if ( ! is_user_logged_in() || ! wp_verify_nonce( $_POST['_hhv_claim_nonce'] ?? '', 'hhv_claim_' . $listing ) ) {
		$fail( 'Your session timed out. Please try again.' );
	}
	if ( ! hhv_listing_claimable( $listing ) ) {
		$fail( 'This listing has already been claimed. If it is yours, let us know through the contact page.' );
	}
	$req = array(
		'post_id'                => $listing,
		'gd_claim_user_fullname' => sanitize_text_field( wp_unslash( $_POST['fullname'] ?? '' ) ),
		'gd_claim_user_number'   => sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ),
		'gd_claim_user_position' => sanitize_text_field( wp_unslash( $_POST['position'] ?? '' ) ),
		'gd_claim_user_comments' => sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ) ?: 'Claimed from the Happy Hour Vegas claim page.',
		'gd_claim_user_package'  => absint( $_POST['gd_claim_user_package'] ?? 0 ),
	);
	foreach ( array( 'gd_claim_user_fullname' => 'your name', 'gd_claim_user_number' => 'a phone number', 'gd_claim_user_position' => 'your role' ) as $k => $label ) {
		if ( '' === $req[ $k ] ) {
			$fail( 'Please add ' . $label . '.' );
		}
	}
	$GLOBALS['hhv_go_live_today'] = function_exists( 'hhv_go_live_today_requested' ) && hhv_package_is_featured_model( $req['gd_claim_user_package'] ) && hhv_go_live_today_requested( $listing );
	$claim_id = GeoDir_Claim_Form::handle_claim_submit( $req );
	if ( is_wp_error( $claim_id ) || ! $claim_id ) {
		$fail( is_wp_error( $claim_id ) ? wp_strip_all_tags( $claim_id->get_error_message() ) : 'Something went wrong. Please try again.' );
	}
	delete_transient( 'geodir_claim_stats' );
	$claim   = GeoDir_Claim_Post::get_item( $claim_id );
	$payment = ! empty( $claim->payment_id ) && class_exists( 'GeoDir_Pricing_Post_Package' ) ? GeoDir_Pricing_Post_Package::get_item( (int) $claim->payment_id ) : null;
	$invoice = $payment && ! empty( $payment->invoice_id ) ? wpinv_get_invoice( (int) $payment->invoice_id ) : null;
	if ( $invoice && $invoice->exists() && $invoice->needs_payment() ) {
		if ( ! empty( $GLOBALS['hhv_go_live_today'] ) ) {
			hhv_featured_mark_go_live( $invoice->get_id() );
		}
		wp_safe_redirect( $invoice->get_checkout_payment_url() );
		exit;
	}
	wp_safe_redirect( add_query_arg( 'sent', 1, hhv_claim_url( $listing ) ) . '#claim' );
	exit;
} );

/** [hhv_claim]: find your listing, sign up / log in, then the claim form. */
add_shortcode( 'hhv_claim', function () {
	if ( ! class_exists( 'GeoDir_Claim_Post' ) ) {
		return '';
	}
	$listing = absint( $_GET['listing'] ?? 0 );
	$package = absint( $_GET['package'] ?? 0 );
	ob_start();
	echo '<div class="hhv-claim" id="claim">';
	$upgrade = absint( $_GET['upgrade'] ?? 0 );
	if ( $upgrade && function_exists( 'hhv_featured_can_upgrade' ) ) { // Upgrade checkout for a listing the venue already owns (inc/featured.php).
		printf( '<p class="hhv-claim__for"><span class="hhv-label">Featuring</span> <a href="%s">%s</a></p>', esc_url( get_permalink( $upgrade ) ), esc_html( get_the_title( $upgrade ) ) );
		if ( ! is_user_logged_in() ) {
			$here = add_query_arg( 'upgrade', $upgrade, hhv_claim_url() ) . '#claim';
			printf( '<div class="hhv-card"><p>Please log in to your venue account first.</p><p class="hhv-claim__actions"><a class="hhv-btn" href="%s">Log in</a></p></div>', esc_url( hhv_uwp_url( 'login', $here ) ) );
		} elseif ( hhv_featured_can_upgrade( $upgrade ) ) {
			echo hhv_featured_upgrade_form( $upgrade ); // Escaped there.
		} else {
			echo '<div class="hhv-card"><p>This listing is already Featured, or it isn\'t on your account. <a href="' . esc_url( hhv_account_url() ) . '">Go to your account</a>.</p></div>';
		}
		echo '</div>';
		return ob_get_clean();
	}

	if ( ! $listing || 'gd_place' !== get_post_type( $listing ) || 'publish' !== get_post_status( $listing ) ) {
		// Step 1: find the listing.
		$q = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) );
		?>
		<div class="hhv-card">
			<h2 class="hhv-display hhv-h2">Find your listing</h2>
			<form class="hhv-claim__search" method="get" action="#claim">
				<?php if ( $package ) : ?><input type="hidden" name="package" value="<?php echo (int) $package; ?>"><?php endif; ?>
				<label class="screen-reader-text" for="hhv-claim-q">Venue name</label>
				<input class="hhv-input" id="hhv-claim-q" type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="Your venue's name" required>
				<button class="hhv-btn hhv-btn--teal" type="submit">Search</button>
			</form>
			<?php
			if ( '' !== $q ) {
				$found = hhv_claim_search( $q );
				if ( $found ) {
					echo '<ul class="hhv-claim__results">';
					foreach ( $found as $f ) {
						$v = hhv_venue( $f->ID );
						printf( '<li><span><strong>%s</strong>%s</span>%s</li>', esc_html( get_the_title( $f ) ), $v && ! empty( $v['street'] ) ? '<small>' . esc_html( $v['street'] ) . '</small>' : '',
							hhv_listing_claimable( $f->ID ) ? '<a class="hhv-btn" href="' . esc_url( hhv_claim_url( $f->ID, $package ) ) . '#claim">Claim</a>' : '<em class="hhv-label">Already claimed</em>' );
					}
					echo '</ul>';
				}
				echo '<p class="hhv-claim__help">' . ( $found ? 'Not in the list?' : 'No listing found with that name.' ) . ' <a href="' . esc_url( home_url( '/contact-happy-hour-vegas/' ) ) . '">Tell us about your venue</a> and we\'ll add it.</p>';
			}
			?>
		</div>
		<?php
	} else {
		$title = get_the_title( $listing );
		printf( '<p class="hhv-claim__for"><span class="hhv-label">Claiming</span> <a href="%s">%s</a></p>', esc_url( get_permalink( $listing ) ), esc_html( $title ) );

		if ( ! empty( $_GET['sent'] ) ) {
			echo '<div class="hhv-card hhv-card--ok"><h2 class="hhv-display hhv-h2">Thanks! Your claim is in.</h2><p>We check every claim by hand, usually within two business days, and email you when it\'s approved. Then you can send us updates for your listing from your account.</p><p><a class="hhv-btn hhv-btn--teal" href="' . esc_url( hhv_account_url() ) . '">Go to your account</a></p></div>';
		} elseif ( ! hhv_listing_claimable( $listing ) ) {
			echo '<div class="hhv-card"><p>This listing has already been claimed. If it\'s yours, <a href="' . esc_url( home_url( '/contact-happy-hour-vegas/' ) ) . '">let us know</a>.</p></div>';
		} elseif ( ! is_user_logged_in() ) {
			$here = hhv_claim_url( $listing, $package ) . '#claim';
			echo '<div class="hhv-card"><h2 class="hhv-display hhv-h2">First, your venue account</h2><p>It\'s free and takes a minute. You\'ll come straight back here to finish your claim.</p>';
			printf( '<p class="hhv-claim__actions"><a class="hhv-btn" href="%s">Create a venue account</a> <a class="hhv-btn hhv-btn--teal" href="%s">I have an account: log in</a></p></div>', esc_url( hhv_uwp_url( 'register', $here ) ), esc_url( hhv_uwp_url( 'login', $here ) ) );
		} elseif ( GeoDir_Claim_Post::is_claim_pending( $listing ) ) {
			echo '<div class="hhv-card"><p>' . wp_kses_post( GeoDir_Claim_Post::get_pending_message( $listing ) ) . '</p><p><a class="hhv-btn hhv-btn--teal" href="' . esc_url( hhv_account_url() ) . '">Go to your account</a></p></div>';
		} else {
			$user = wp_get_current_user();
			$msg  = get_transient( 'hhv_claim_msg_' . $user->ID );
			delete_transient( 'hhv_claim_msg_' . $user->ID );
			$plans = hhv_claim_packages( $listing );
			$pick  = isset( $plans[ $package ] ) ? $package : (int) key( $plans );
			?>
			<form class="hhv-card hhv-claim__form" method="post" action="<?php echo esc_url( hhv_claim_url( $listing ) ); ?>">
				<h2 class="hhv-display hhv-h2">Your claim</h2>
				<?php if ( $msg ) : ?><p class="hhv-claim__error" role="alert"><?php echo esc_html( $msg ); ?></p><?php endif; ?>
				<input type="hidden" name="hhv_claim" value="1">
				<input type="hidden" name="listing" value="<?php echo (int) $listing; ?>">
				<?php wp_nonce_field( 'hhv_claim_' . $listing, '_hhv_claim_nonce' ); ?>
				<p><label for="hhv-claim-name">Your name</label><input class="hhv-input" id="hhv-claim-name" name="fullname" required value="<?php echo esc_attr( trim( $user->first_name . ' ' . $user->last_name ) ?: $user->display_name ); ?>" autocomplete="name"></p>
				<p><label for="hhv-claim-phone">Phone (so we can verify the claim; never shown on the site)</label><input class="hhv-input" id="hhv-claim-phone" name="phone" type="tel" required autocomplete="tel"></p>
				<p><label for="hhv-claim-role">Your role</label>
					<select class="hhv-input" id="hhv-claim-role" name="position" required>
						<?php foreach ( array( '' => 'Choose one', 'Owner' => 'Owner', 'General manager' => 'General manager', 'Bar or restaurant manager' => 'Bar or restaurant manager', 'Marketing' => 'Marketing', 'Other' => 'Other' ) as $val => $label ) : ?>
							<option value="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></p>
				<p><label for="hhv-claim-note">Anything we should know? (optional)</label><textarea class="hhv-input" id="hhv-claim-note" name="note" rows="3"></textarea></p>
				<?php if ( $plans ) : ?>
					<fieldset class="hhv-claim__plans"><legend class="hhv-label">Choose your plan</legend>
						<?php foreach ( $plans as $pid => $p ) : ?>
							<label class="hhv-plan<?php echo GeoDir_Pricing_Package::is_free( $p ) ? '' : ' hhv-plan--featured'; ?>">
								<input type="radio" name="gd_claim_user_package" value="<?php echo (int) $pid; ?>" <?php checked( $pid, $pick ); ?>>
								<span class="hhv-plan__name hhv-display"><?php echo esc_html( GeoDir_Pricing_Package::is_free( $p ) ? 'Claim your listing' : $p->name ); ?></span>
								<span class="hhv-plan__price hhv-label"><?php echo esc_html( hhv_package_price_line( $p ) ); ?></span>
								<span class="hhv-plan__perks"><?php echo esc_html( hhv_package_perks( $p ) ); ?></span>
								<?php if ( hhv_package_closing( $p ) ) : ?><span class="hhv-plan__close"><?php echo esc_html( hhv_package_closing( $p ) ); ?></span><span class="hhv-plan__terms">See our <?php echo hhv_advertiser_terms_link(); // Escaped in the helper. ?>.</span><?php endif; ?>
							</label>
						<?php endforeach; ?>
					</fieldset>
				<?php endif; ?>
				<?php echo function_exists( 'hhv_go_live_today_html' ) ? hhv_go_live_today_html( $listing ) : ''; // Escaped there; only used with Featured. ?>
				<p class="hhv-claim__actions"><button class="hhv-btn" type="submit">Send my claim</button></p>
				<p class="hhv-claim__help">Free claims are checked by hand. Featured Happy Hour goes to checkout next; your claim is approved as soon as it's paid. Not you? <a href="<?php echo esc_url( wp_logout_url( hhv_claim_url( $listing ) ) ); ?>">Log out</a>.</p>
			</form>
			<?php
		}
	}
	echo '</div>';
	return ob_get_clean();
} );

/* ---------- Accounts: where venues land, no wp-admin ---------- */

/** True for venue accounts (not editors / admins). */
function hhv_is_venue_user( $user = null ) {
	$user = $user ?: wp_get_current_user();
	return $user && $user->exists() && ! user_can( $user, 'edit_others_posts' );
}

/** Keep a local "come back here" address, else the account page. */
function hhv_venue_redirect( $to ) {
	$to = (string) $to;
	if ( '' !== $to && wp_validate_redirect( $to, '' ) && false === strpos( $to, '/wp-admin' ) && false === strpos( $to, 'wp-login.php' ) ) {
		return $to;
	}
	return hhv_account_url();
}

add_filter( 'login_redirect', function ( $to, $requested, $user ) { // wp-login.php
	return $user instanceof WP_User && hhv_is_venue_user( $user ) ? hhv_venue_redirect( $requested ) : $to;
}, 20, 3 );
add_filter( 'uwp_login_redirect_to', function ( $to ) { // UsersWP login form: only a local "come back" address, else the account page.
	return hhv_venue_redirect( isset( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : '' );
}, 20 );
add_filter( 'uwp_register_redirect_to', function ( $to ) { // UsersWP sign-up form (venues are logged in right away).
	return hhv_venue_redirect( isset( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : '' );
}, 20 );

add_action( 'admin_init', function () { // Venues never see wp-admin (AJAX, admin-post and cron still work).
	if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ! is_user_logged_in() || ! hhv_is_venue_user() ) {
		return;
	}
	if ( 'admin-post.php' === ( $GLOBALS['pagenow'] ?? '' ) ) {
		return;
	}
	wp_safe_redirect( hhv_account_url() );
	exit;
}, 1 ); // Before UsersWP's own wp-admin rule (it sends venues to the homepage).
add_filter( 'show_admin_bar', function ( $show ) {
	return is_user_logged_in() && hhv_is_venue_user() ? false : $show;
} );

/* ---------- Account page: "Your listings" ---------- */

/** "Your listings" panel for the account page: listings the venue owns + claims waiting for review. */
function hhv_venue_account_panel() {
	global $wpdb;
	$user = wp_get_current_user();
	$own  = get_posts( array( 'post_type' => 'gd_place', 'post_status' => array( 'publish', 'pending', 'draft' ), 'author' => $user->ID, 'posts_per_page' => 50, 'orderby' => 'title', 'order' => 'ASC' ) );
	$pending = class_exists( 'GeoDir_Claim_Post' ) ? $wpdb->get_results( $wpdb->prepare( "SELECT post_id, package_id, payment_id, claim_date FROM {$wpdb->prefix}geodir_claim WHERE user_id = %d AND status = 0 ORDER BY id DESC", $user->ID ) ) : array();
	$inv_id  = function_exists( 'wpinv_get_option' ) ? (int) wpinv_get_option( 'invoice_history_page' ) : 0;
	$sub_id  = function_exists( 'wpinv_get_option' ) ? (int) wpinv_get_option( 'invoice_subscription_page' ) : 0;
	ob_start();
	?>
	<section class="hhv-card hhv-venue-panel">
		<h2 class="hhv-display hhv-h2">Your listings</h2>
		<?php if ( $own ) : ?>
			<ul class="hhv-venue-panel__list">
				<?php foreach ( $own as $p ) : ?>
					<?php
					$pkg   = (int) geodir_get_post_meta( $p->ID, 'package_id', true );
					$pack  = $pkg ? geodir_pricing_get_package( $pkg ) : null;
					$paid  = function_exists( 'hhv_is_paid' ) && hhv_is_paid( $p->ID );
					$until = (string) get_post_meta( $p->ID, 'hhv_sponsor_until', true );
					$d     = $until ? DateTime::createFromFormat( '!Ymd', $until ) : false;
					?>
					<li>
						<span><a href="<?php echo esc_url( get_permalink( $p ) ); ?>"><strong><?php echo esc_html( get_the_title( $p ) ); ?></strong></a>
							<?php
							$on_paid = $pack && ! GeoDir_Pricing_Package::is_free( $pack );
							$from    = (string) get_post_meta( $p->ID, 'hhv_sponsor_from', true );
							$soon    = $on_paid && $from > wp_date( 'Ymd' ) && ( $f = DateTime::createFromFormat( '!Ymd', $from ) ) ? $f->format( 'F j' ) : '';
							$label   = $paid ? 'Featured Happy Hour' . ( $d ? ', paid through ' . $d->format( 'F j, Y' ) : '' ) : ( $soon ? $pack->name . ', starts ' . $soon : ( $on_paid ? $pack->name : 'Free listing' ) );
							?>
							<small class="hhv-label"><?php echo esc_html( $label ); ?></small></span>
						<?php echo function_exists( 'hhv_featured_todo_html' ) ? hhv_featured_todo_html( $p->ID ) : ''; // Escaped there. ?>
						<?php if ( ! $paid && ! $on_paid && 'publish' === $p->post_status ) : ?><a class="hhv-btn" href="<?php echo esc_url( function_exists( 'hhv_featured_can_upgrade' ) && hhv_featured_can_upgrade( $p->ID ) ? hhv_featured_upgrade_url( $p->ID ) : home_url( '/advertise/' ) ); ?>">Get featured</a><?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php echo hhv_change_request_form( $own ); // Escaped there. ?>
		<?php endif; ?>
		<?php if ( $pending ) : ?>
			<h3 class="hhv-label">Waiting for review</h3>
			<ul class="hhv-venue-panel__list">
				<?php foreach ( $pending as $c ) : ?>
					<?php
					$pp  = ! empty( $c->payment_id ) && class_exists( 'GeoDir_Pricing_Post_Package' ) ? GeoDir_Pricing_Post_Package::get_item( (int) $c->payment_id ) : null;
					$inv = $pp && ! empty( $pp->invoice_id ) ? wpinv_get_invoice( (int) $pp->invoice_id ) : null;
					$due = $inv && $inv->exists() && $inv->needs_payment();
					?>
					<li><span><strong><?php echo esc_html( get_the_title( $c->post_id ) ); ?></strong><small class="hhv-label"><?php echo esc_html( $due ? 'Claim waiting for payment' : 'Claim sent ' . mysql2date( 'F j, Y', $c->claim_date ) . ', we\'re checking it' ); ?></small></span>
						<?php if ( $due ) : ?><a class="hhv-btn" href="<?php echo esc_url( $inv->get_checkout_payment_url() ); ?>">Pay now</a><?php endif; ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ( ! $own && ! $pending ) : ?>
			<p>You haven't claimed a listing yet.</p>
		<?php endif; ?>
		<p class="hhv-claim__actions">
			<a class="hhv-btn hhv-btn--teal" href="<?php echo esc_url( hhv_claim_url() ); ?>">Claim <?php echo $own || $pending ? 'another' : 'your'; ?> listing</a>
			<?php if ( $inv_id ) : ?><a class="hhv-btn hhv-btn--line" href="<?php echo esc_url( get_permalink( $inv_id ) ); ?>">Invoices</a><?php endif; ?>
			<?php if ( $sub_id ) : ?><a class="hhv-btn hhv-btn--line" href="<?php echo esc_url( get_permalink( $sub_id ) ); ?>">Subscription</a><?php endif; ?>
		</p>
	</section>
	<?php
	return ob_get_clean();
}

add_filter( 'the_content', function ( $content ) {
	if ( ! is_main_query() || ! in_the_loop() || ! is_user_logged_in() || ! function_exists( 'uwp_get_option' ) || ! is_page( (int) uwp_get_option( 'account_page' ) ) ) {
		return $content;
	}
	if ( ! empty( $_GET['type'] ) && 'account' !== $_GET['type'] ) {
		return $content; // UsersWP sub-tabs (change password, privacy...) show on their own.
	}
	return hhv_venue_account_panel() . '<h2 class="hhv-display hhv-h2 hhv-venue-panel__title">Account details</h2>' . $content;
}, 5 );

/* ---------- Look ---------- */

add_filter( 'body_class', function ( $classes ) {
	if ( hhv_is_venue_page() ) {
		$classes[] = 'hhv-venue';
	}
	return $classes;
} );

/* ---------- Venues can't edit listings themselves: "Request a change" instead ---------- */

/**
 * GeoDirectory front-end actions that change a listing. Venue accounts are refused, so nothing a venue does can save
 * straight to a live listing (also when the add/edit listing page is published one day). Editors are not affected.
 */
function hhv_venue_blocked_gd_actions() {
	return array( 'save_post', 'auto_save_post', 'post_attachment_upload', 'delete_revision', 'user_delete_post', 'post_author_action' );
}
function hhv_venue_block_gd_action( $action ) {
	if ( is_user_logged_in() && hhv_is_venue_user() && in_array( $action, hhv_venue_blocked_gd_actions(), true ) ) {
		wp_send_json_error( array( 'message' => 'Listing changes go through "Request a change" in your venue account. We check every change before it goes live.' ), 403 );
	}
}
add_action( 'admin_init', function () { // admin-ajax.php?action=geodir_save_post etc. (runs before the plugins' handlers).
	if ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && 0 === strpos( (string) $_REQUEST['action'], 'geodir_' ) ) {
		hhv_venue_block_gd_action( substr( sanitize_key( $_REQUEST['action'] ), 7 ) );
	}
}, 0 );
add_action( 'init', function () { // GeoDirectory's own front-end endpoint (?gd-ajax=save_post).
	if ( ! empty( $_GET['gd-ajax'] ) ) {
		hhv_venue_block_gd_action( sanitize_key( wp_unslash( $_GET['gd-ajax'] ) ) );
	}
}, 0 );
add_filter( 'geodir_validate_ajax_save_post_data', function ( $valid ) { // Belt and braces, inside GeoDirectory's own save.
	return is_user_logged_in() && hhv_is_venue_user() ? new WP_Error( 'hhv_venue_no_edit', 'Listing changes go through "Request a change" in your venue account.' ) : $valid;
}, 1 );

/** "Request a change" form for the account page: pick one of your published listings, say what changed, send. */
function hhv_change_request_form( $own ) {
	$own = array_filter( (array) $own, fn( $p ) => 'publish' === $p->post_status );
	if ( ! $own ) {
		return '';
	}
	$state = isset( $_GET['change'] ) ? sanitize_key( $_GET['change'] ) : '';
	ob_start();
	?>
	<div class="hhv-change" id="request-a-change">
		<h3 class="hhv-label">Request a change</h3>
		<?php if ( 'sent' === $state ) : ?>
			<p class="hhv-change__ok" role="status"><strong>Thanks! We got your update.</strong> We check every change before it goes live, usually within two business days.</p>
		<?php elseif ( 'error' === $state ) : ?>
			<p class="hhv-claim__error" role="alert">Please pick a listing and tell us what changed.</p>
		<?php elseif ( 'limit' === $state ) : ?>
			<p class="hhv-claim__error" role="alert">That's a lot of updates for one day. Please send the rest tomorrow, or use our contact page.</p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( hhv_account_url() ); ?>">
			<input type="hidden" name="hhv_change" value="1">
			<?php wp_nonce_field( 'hhv_change', '_hhv_change_nonce' ); ?>
			<?php if ( 1 === count( $own ) ) : $one = reset( $own ); ?>
				<input type="hidden" name="listing" value="<?php echo (int) $one->ID; ?>">
			<?php else : ?>
				<p><label for="hhv-change-listing">Listing</label>
					<select class="hhv-input" id="hhv-change-listing" name="listing" required>
						<option value="">Choose a listing</option>
						<?php foreach ( $own as $p ) : ?><option value="<?php echo (int) $p->ID; ?>"><?php echo esc_html( get_the_title( $p ) ); ?></option><?php endforeach; ?>
					</select></p>
			<?php endif; ?>
			<p><label for="hhv-change-what">What changed?</label>
				<textarea class="hhv-input" id="hhv-change-what" name="what" rows="4" required placeholder="New days and times, menu prices, a new phone number, a link to new photos..."></textarea></p>
			<p><button class="hhv-btn hhv-btn--teal" type="submit">Send</button></p>
		</form>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Saves a change request on the listing (private meta `hhv_change_requests`) + the site log, and emails the editor.
 * Posted to the account page itself (not wp-admin/admin-post.php: GeoDirectory sends subscribers away from wp-admin).
 */
add_action( 'template_redirect', function () {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['hhv_change'] ) || ! is_user_logged_in() ) {
		return;
	}
	$back = hhv_account_url();
	$done = function ( $state ) use ( $back ) {
		wp_safe_redirect( add_query_arg( 'change', $state, $back ) . '#request-a-change' );
		exit;
	};
	if ( ! wp_verify_nonce( $_POST['_hhv_change_nonce'] ?? '', 'hhv_change' ) ) {
		$done( 'error' );
	}
	$user    = wp_get_current_user();
	$listing = absint( $_POST['listing'] ?? 0 );
	$what    = trim( sanitize_textarea_field( wp_unslash( $_POST['what'] ?? '' ) ) );
	if ( ! $listing || 'gd_place' !== get_post_type( $listing ) || (int) get_post_field( 'post_author', $listing ) !== (int) $user->ID || '' === $what ) {
		$done( 'error' );
	}
	$key  = 'hhv_change_n_' . $user->ID;
	$hits = (int) get_transient( $key );
	if ( $hits >= 10 ) {
		$done( 'limit' );
	}
	set_transient( $key, $hits + 1, DAY_IN_SECONDS );

	$entry = array( 'when' => current_time( 'mysql' ), 'user' => $user->ID, 'what' => mb_substr( $what, 0, 4000 ), 'status' => 'new' );
	$list  = (array) get_post_meta( $listing, 'hhv_change_requests', true );
	$list[] = $entry;
	update_post_meta( $listing, 'hhv_change_requests', array_slice( array_values( array_filter( $list ) ), -30 ) );
	$log   = (array) get_option( 'hhv_change_log', array() );
	$log[] = $entry + array( 'listing' => $listing );
	update_option( 'hhv_change_log', array_slice( $log, -100 ), false );

	$to = function_exists( 'hhv_editor_emails' ) ? hhv_editor_emails() : array();
	if ( $to ) {
		$name = html_entity_decode( get_the_title( $listing ), ENT_QUOTES );
		wp_mail( $to, '[Happy Hour Vegas] Change request: ' . $name, implode( "\n", array(
			'Listing: ' . $name,
			'Page: ' . get_permalink( $listing ),
			'Edit: ' . admin_url( 'post.php?post=' . $listing . '&action=edit' ) . ' (see "Change requests" box)',
			'From: ' . $user->display_name . ' (' . $user->user_email . ')',
			'',
			'What changed:',
			$what,
			'',
			'Reply to this email to answer them directly. Nothing changes on the listing until you edit it.',
		) ), array( 'Reply-To: ' . str_replace( array( "\r", "\n", '<', '>', ',' ), '', $user->display_name ) . ' <' . $user->user_email . '>' ) );
	}
	$done( 'sent' );
} );

/** "Change requests" box on the listing edit screen (newest first). */
add_action( 'add_meta_boxes_gd_place', function ( $post ) {
	if ( ! get_post_meta( $post->ID, 'hhv_change_requests', true ) ) {
		return;
	}
	add_meta_box( 'hhv-change-requests', 'Change requests from the venue', function ( $post ) {
		foreach ( array_reverse( (array) get_post_meta( $post->ID, 'hhv_change_requests', true ) ) as $r ) {
			$u = get_userdata( (int) ( $r['user'] ?? 0 ) );
			printf( '<p style="margin:0 0 4px"><strong>%s</strong> by %s</p><p style="white-space:pre-wrap;margin:0 0 12px;padding-bottom:10px;border-bottom:1px solid #ddd">%s</p>',
				esc_html( mysql2date( 'M j, Y g:i a', $r['when'] ?? '' ) ), esc_html( $u ? $u->display_name . ' (' . $u->user_email . ')' : 'unknown' ), esc_html( $r['what'] ?? '' ) );
		}
		echo '<p class="description">Requests never change the listing by themselves. Make the edits you approve, then Update.</p>';
	}, 'gd_place', 'normal', 'high' );
} );

/* ---------- Venue pages: plain titles, kept out of Google ---------- */

add_filter( 'rank_math/frontend/title', function ( $title ) {
	return hhv_is_venue_page() ? wp_strip_all_tags( get_the_title( get_queried_object_id() ) ) . ' | Happy Hour Vegas' : $title;
}, 20 );
add_filter( 'rank_math/frontend/robots', function ( $robots ) {
	if ( hhv_is_venue_page() ) {
		$robots['index'] = 'noindex';
	}
	return $robots;
}, 20 );

/**
 * Venue pages are never cached (they hold per-visitor forms, security tokens and account details): no-cache headers,
 * plus "cf-edge-cache: no-cache", which the Cloudflare WordPress plugin / APO reads. The Cloudflare Cache Rules for the
 * same addresses (WHERE-WE-LEFT-OFF.md, cash register go-live) are a second layer.
 */
add_action( 'template_redirect', function () {
	if ( hhv_is_venue_page() && ! headers_sent() ) {
		nocache_headers();
		header( 'cf-edge-cache: no-cache' );
	}
}, 0 );

/* GetPaid invoices are public pages (wpi_invoice) but must never be indexed or listed in the sitemap. */
add_filter( 'rank_math/frontend/robots', function ( $robots ) {
	if ( is_singular( array( 'wpi_invoice', 'wpi_quote' ) ) ) {
		$robots['index']  = 'noindex';
		$robots['follow'] = 'nofollow';
	}
	return $robots;
}, 20 );
add_filter( 'rank_math/sitemap/exclude_post_type', function ( $exclude, $type ) {
	return in_array( $type, array( 'wpi_invoice', 'wpi_quote', 'wpi_item', 'wpi_payment_form' ), true ) ? true : $exclude;
}, 10, 2 );
