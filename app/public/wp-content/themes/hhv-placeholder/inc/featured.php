<?php
/**
 * Featured Happy Hour, model of 2026-11-30 (Andrew): $500 per month, month to month, cancel any time.
 * - Billing days: the 1st and the 15th, always the NEXT one (Las Vegas time = the site time zone):
 *   buy on the 1st or 15th -> the paid month starts today; 2nd to 14th -> the 15th; 16th to end of month -> the next 1st.
 * - The card is charged $500 on the purchase day (a one-time GetPaid fee "First paid month: [start] to [end]"); the package
 *   item has a free trial so GetPaid charges nothing else today. Stripe's trial_end is set per purchase to the day after
 *   the paid month (getpaid_stripe_subscription_data), so Stripe charges $500 on that billing day every month after.
 *   GetPaid copies the date back from Stripe (GetPaid_Stripe_Subscription::activate_subscription).
 * - "Go live today": placements start right away (bonus days until the paid month starts) when the listing is ready:
 *   3+ happy hour menu items, happy hour times, and an open Featured spot (max 3 paid) on at least one of its own pages.
 * - Sponsor until = end of the paid month; renewals extend it a month (inc/sponsor.php).
 * - Upgrade checkout for venues who already claimed for free: /claim-your-listing/?upgrade=ID.
 * Dates are computed once per invoice at payment time and kept on the invoice (`_hhv_featured_dates`).
 */

/** Max paid Featured listings per landing page (location, vibe or menu). */
const HHV_FEATURED_SPOTS = 3;

/** The Featured package ID (inc/advertise.php looks it up by name). */
function hhv_featured_package_id() {
	return function_exists( 'hhv_advertise_featured_package' ) ? hhv_advertise_featured_package() : 0;
}

/** True when a Pricing Manager package is billed the Featured way (it has the one-time first-month charge). */
function hhv_package_is_featured_model( $package_id ) {
	return $package_id && function_exists( 'geodir_pricing_get_meta' ) && (float) geodir_pricing_get_meta( (int) $package_id, 'hhv_first_payment', true ) > 0;
}

/**
 * Billing dates for a purchase at $ts (default now), in Las Vegas time:
 * start / end = the first paid month (Ymd), next = the next charge (timestamp, 00:05 Las Vegas on the billing day),
 * today (Ymd), bonus = true when the paid month starts after today.
 */
function hhv_featured_dates( $ts = null ) {
	$tz    = wp_timezone();
	$now   = ( new DateTimeImmutable( '@' . ( $ts ?? time() ) ) )->setTimezone( $tz );
	$day   = (int) $now->format( 'j' );
	$today = $now->setTime( 0, 0 );
	if ( 1 === $day || 15 === $day ) {
		$start = $today;
	} elseif ( $day < 15 ) {
		$start = $today->setDate( (int) $now->format( 'Y' ), (int) $now->format( 'n' ), 15 );
	} else {
		$start = $today->setDate( (int) $now->format( 'Y' ), (int) $now->format( 'n' ), 1 )->modify( '+1 month' );
	}
	$next = $start->modify( '+1 month' ); // 1st -> 1st, 15th -> 15th (no month has fewer than 15 days)
	return array(
		'start' => $start->format( 'Ymd' ),
		'end'   => $next->modify( '-1 day' )->format( 'Ymd' ),
		'next'  => $next->setTime( 0, 5 )->getTimestamp(),
		'today' => $today->format( 'Ymd' ),
		'bonus' => $start > $today,
	);
}

/** "December 1" style label for a Ymd day (no time zone shift). */
function hhv_featured_day( $ymd, $year = false ) {
	$d = DateTime::createFromFormat( '!Ymd', (string) $ymd );
	return $d ? $d->format( $year ? 'F j, Y' : 'F j' ) : '';
}

/** The day before a Ymd day. */
function hhv_featured_day_before( $ymd ) {
	$d = DateTime::createFromFormat( '!Ymd', (string) $ymd );
	return $d ? $d->modify( '-1 day' )->format( 'Ymd' ) : '';
}

/** The Featured package on an invoice, 0 if none. */
function hhv_invoice_featured_package( $invoice ) {
	if ( ! $invoice instanceof WPInv_Invoice ) {
		return 0;
	}
	foreach ( $invoice->get_items() as $item ) {
		$wpi = new WPInv_Item( $item->get_id() );
		$pid = 'package' === $wpi->get_type() ? (int) $wpi->get_custom_id() : 0;
		if ( hhv_package_is_featured_model( $pid ) ) {
			return $pid;
		}
	}
	return 0;
}

/** Billing dates kept on an invoice: set once, when Stripe is set up or the invoice is paid (whichever comes first). */
function hhv_featured_invoice_dates( $invoice, $store = false ) {
	$id    = $invoice instanceof WPInv_Invoice ? $invoice->get_id() : 0;
	$saved = $id ? get_post_meta( $id, '_hhv_featured_dates', true ) : '';
	if ( is_array( $saved ) && ! empty( $saved['start'] ) ) {
		return $saved;
	}
	$dates = hhv_featured_dates();
	if ( $id && ( $store || $invoice->is_paid() ) ) {
		update_post_meta( $id, '_hhv_featured_dates', $dates );
	}
	return $dates;
}

/* ---------- Stripe: renew on the billing day ---------- */

add_filter( 'getpaid_stripe_subscription_data', function ( $data, $invoice ) {
	if ( ! hhv_invoice_featured_package( $invoice ) ) {
		return $data;
	}
	$dates = hhv_featured_invoice_dates( $invoice, true ); // This is the payment moment: keep these dates.
	if ( empty( $dates['next'] ) || $dates['next'] <= time() + HOUR_IN_SECONDS ) {
		return $data;
	}
	$data['trial_end'] = (int) $dates['next']; // First renewal = the billing day after the first paid month.
	unset( $data['billing_cycle_anchor'], $data['proration_behavior'] );
	$invoice->add_note( 'Stripe renews on ' . wp_date( 'F j, Y g:i a', $dates['next'] ) . ' Las Vegas time, then monthly (Happy Hour Vegas theme).', false, false, true );
	return $data;
}, 20, 2 );

/* ---------- "Go live today": is the listing ready? ---------- */

/** Landing pages (location, vibe, menu) that list this listing. */
function hhv_listing_landing_pages( $listing ) {
	$pages = array();
	foreach ( array( 'location', 'vibe', 'menu' ) as $type ) {
		foreach ( hhv_landings( $type ) as $l ) {
			$l['mode'] = 'page';
			if ( ! hhv_landing_is_empty( $l ) && in_array( (int) $listing, array_map( 'intval', hhv_landing_venue_ids( $l ) ), true ) ) {
				$pages[] = (int) $l['id'];
			}
		}
	}
	return $pages;
}

/** Running paid Featured listings assigned to a landing page ("Landing pages" pick + Paid). */
function hhv_page_featured_count( $page_id ) {
	$ids = get_posts( array(
		'post_type'      => 'gd_place',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'meta_query'     => array( array( 'key' => 'hhv_picks', 'value' => '"' . (int) $page_id . '"', 'compare' => 'LIKE' ) ),
	) );
	return count( array_filter( $ids, 'hhv_is_paid' ) );
}

/** What the listing itself still needs for a good Featured run: 3+ menu items, happy hour times (empty array = ready). */
function hhv_featured_missing_content( $listing ) {
	$missing = array();
	$items   = 0;
	for ( $i = 1; $i <= 10; $i++ ) {
		if ( '' !== trim( (string) geodir_get_post_meta( $listing, 'name_' . $i, true ) ) ) {
			$items++;
		}
	}
	if ( $items < 3 ) {
		$missing[] = 'at least 3 happy hour menu items';
	}
	$hours = geodir_get_post_meta( $listing, 'business_hours', true );
	if ( '' === trim( (string) $hours ) || '[]' === trim( (string) $hours ) ) {
		$missing[] = 'happy hour times';
	}
	return $missing;
}

/** What a listing still needs before it can go live today: its content + an open Featured spot (empty array = ready). */
function hhv_featured_missing( $listing ) {
	$missing = hhv_featured_missing_content( $listing );
	$open    = false;
	foreach ( hhv_listing_landing_pages( $listing ) as $page ) {
		if ( hhv_page_featured_count( $page ) < HHV_FEATURED_SPOTS ) {
			$open = true;
			break;
		}
	}
	if ( ! $open ) {
		$missing[] = 'an open Featured spot on one of its pages';
	}
	return $missing;
}

/** "a, b and c". */
function hhv_featured_join( $list ) {
	return count( $list ) > 1 ? implode( ', ', array_slice( $list, 0, -1 ) ) . ' and ' . end( $list ) : (string) reset( $list );
}

/** The "Go live today" checkbox (or the not-ready message) for the claim / upgrade form. '' when the paid month starts today. */
function hhv_go_live_today_html( $listing ) {
	$dates = hhv_featured_dates();
	if ( ! $dates['bonus'] ) {
		return '';
	}
	$start   = hhv_featured_day( $dates['start'] );
	$missing = hhv_featured_missing( $listing );
	if ( $missing ) {
		return '<p class="hhv-golive hhv-golive--wait">' . esc_html( 'Almost there. To go live today, your listing needs ' . hhv_featured_join( $missing ) . '. Your campaign will still start on ' . $start . '.' ) . '</p>';
	}
	return '<label class="hhv-golive"><input type="checkbox" name="hhv_go_live_today" value="1"> ' . esc_html( 'Go live today. Bonus days until your first paid month starts on ' . $start . '.' ) . '</label>';
}

/** True when the form asked to go live today and the listing is (still) ready. */
function hhv_go_live_today_requested( $listing ) {
	return ! empty( $_POST['hhv_go_live_today'] ) && hhv_featured_dates()['bonus'] && ! hhv_featured_missing( $listing );
}

/* ---------- Checkout lines ---------- */

/**
 * New Featured invoices: "First paid month: [start] to [end]" ($500, charged today) and, with "Go live today",
 * "Bonus days: [today] to [day before start]" ($0). Set the global hhv_go_live_today before the invoice is created.
 */
add_filter( 'geodir_pricing_save_listing_invoice', function ( $invoice ) {
	$pid = hhv_invoice_featured_package( $invoice );
	if ( ! $pid || $invoice->get_fees() ) {
		return $invoice;
	}
	$d = hhv_featured_dates();
	$invoice->add_fee( array(
		'name'          => 'First paid month: ' . hhv_featured_day( $d['start'] ) . ' to ' . hhv_featured_day( $d['end'] ),
		'initial_fee'   => (float) geodir_pricing_get_meta( $pid, 'hhv_first_payment', true ),
		'recurring_fee' => 0,
	) );
	if ( ! empty( $GLOBALS['hhv_go_live_today'] ) && $d['bonus'] ) {
		$last = hhv_featured_day_before( $d['start'] );
		$invoice->add_fee( array(
			'name'          => $last === $d['today'] ? 'Bonus day: ' . hhv_featured_day( $d['today'] ) : 'Bonus days: ' . hhv_featured_day( $d['today'] ) . ' to ' . hhv_featured_day( $last ),
			'initial_fee'   => 0,
			'recurring_fee' => 0,
		) );
	}
	return $invoice;
}, 10 );

/** Remember "Go live today" on the invoice (read when it is paid). */
function hhv_featured_mark_go_live( $invoice_id ) {
	if ( $invoice_id ) {
		update_post_meta( (int) $invoice_id, '_hhv_go_live_today', 1 );
	}
}

/* ---------- Upgrade checkout (claimed listings on Free) ---------- */

/** True when the current user owns this published listing and it is not on a paid package yet. */
function hhv_featured_can_upgrade( $listing ) {
	$listing = (int) $listing;
	return $listing && is_user_logged_in() && 'gd_place' === get_post_type( $listing ) && 'publish' === get_post_status( $listing )
		&& (int) get_post_field( 'post_author', $listing ) === get_current_user_id() && hhv_featured_package_id()
		&& ! hhv_sponsor_package_is_paid( (int) geodir_get_post_meta( $listing, 'package_id', true ) );
}

function hhv_featured_upgrade_url( $listing ) {
	return function_exists( 'hhv_claim_url' ) && hhv_claim_url() ? add_query_arg( 'upgrade', (int) $listing, hhv_claim_url() ) . '#claim' : '';
}

/** An unpaid Featured invoice already waiting for this listing, if any. */
function hhv_featured_pending_invoice( $listing ) {
	global $wpdb;
	if ( ! defined( 'GEODIR_PRICING_POST_PACKAGES_TABLE' ) ) {
		return null;
	}
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT invoice_id FROM ' . GEODIR_PRICING_POST_PACKAGES_TABLE . ' WHERE post_id = %d AND package_id = %d ORDER BY id DESC', $listing, hhv_featured_package_id() ) ) as $iid ) {
		$inv = wpinv_get_invoice( (int) $iid );
		if ( $inv && $inv->exists() && $inv->needs_payment() ) {
			return $inv;
		}
	}
	return null;
}

/** Upgrade form POST: create the Featured invoice (Pricing Manager's own way) and go to checkout. */
add_action( 'template_redirect', function () {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['hhv_upgrade'] ) || ! function_exists( 'hhv_claim_page_id' ) || ! is_page( hhv_claim_page_id() ) ) {
		return;
	}
	$listing = absint( $_POST['listing'] ?? 0 );
	if ( ! wp_verify_nonce( $_POST['_hhv_upgrade_nonce'] ?? '', 'hhv_upgrade_' . $listing ) || ! hhv_featured_can_upgrade( $listing ) ) {
		wp_safe_redirect( hhv_account_url() );
		exit;
	}
	if ( $pending = hhv_featured_pending_invoice( $listing ) ) {
		if ( hhv_go_live_today_requested( $listing ) ) {
			hhv_featured_mark_go_live( $pending->get_id() );
		}
		wp_safe_redirect( $pending->get_checkout_payment_url() );
		exit;
	}
	global $geodir_pricing_manager;
	$cart = $geodir_pricing_manager->cart ?? null;
	$pkg  = hhv_featured_package_id();
	$item = $cart && method_exists( $cart, 'get_package_item' ) ? $cart->get_package_item( $pkg ) : null;
	if ( ! $item ) {
		wp_safe_redirect( hhv_account_url() );
		exit;
	}
	$GLOBALS['hhv_go_live_today'] = hhv_go_live_today_requested( $listing );
	$invoice = $cart->save_listing_invoice( $listing, $pkg, get_current_user_id(), $item, 'Featured Happy Hour: ' . html_entity_decode( get_the_title( $listing ), ENT_QUOTES ) );
	if ( is_wp_error( $invoice ) || ! $invoice->exists() ) {
		wp_safe_redirect( hhv_account_url() );
		exit;
	}
	$invoice->add_note( 'Upgrade to Featured Happy Hour for: ' . get_the_title( $listing ), false, false, true );
	GeoDir_Pricing_Post_Package::save( array(
		'post_id'    => $listing,
		'package_id' => $pkg,
		'product_id' => $item->get_id(),
		'invoice_id' => $invoice->get_id(),
		'task'       => 'upgrade',
		'cart'       => 'invoicing',
		'status'     => $invoice->get_status(),
		'meta'       => maybe_serialize( array( 'task' => 'upgrade', 'user_id' => get_current_user_id() ) ),
		'date'       => current_time( 'mysql' ),
	) );
	if ( $GLOBALS['hhv_go_live_today'] ) {
		hhv_featured_mark_go_live( $invoice->get_id() );
	}
	wp_safe_redirect( $invoice->get_checkout_payment_url() );
	exit;
}, 9 );

/** The upgrade form (claim page with ?upgrade=ID). */
function hhv_featured_upgrade_form( $listing ) {
	$pkg = geodir_pricing_get_package( hhv_featured_package_id() );
	ob_start();
	?>
	<form class="hhv-card hhv-claim__form" method="post" action="<?php echo esc_url( hhv_claim_url() ); ?>">
		<h2 class="hhv-display hhv-h2">Get featured</h2>
		<input type="hidden" name="hhv_upgrade" value="1">
		<input type="hidden" name="listing" value="<?php echo (int) $listing; ?>">
		<?php wp_nonce_field( 'hhv_upgrade_' . $listing, '_hhv_upgrade_nonce' ); ?>
		<div class="hhv-plan hhv-plan--featured" style="cursor:default">
			<span class="hhv-plan__name hhv-display"><?php echo esc_html( $pkg ? $pkg->name : 'Featured Happy Hour' ); ?></span>
			<span class="hhv-plan__price hhv-label"><?php echo esc_html( $pkg ? hhv_package_price_line( $pkg ) : '' ); ?></span>
			<span class="hhv-plan__perks"><?php echo esc_html( $pkg ? hhv_package_perks( $pkg ) : '' ); ?></span>
			<span class="hhv-plan__close"><?php echo esc_html( $pkg ? hhv_package_closing( $pkg ) : '' ); ?></span>
			<span class="hhv-plan__terms">See our <?php echo hhv_advertiser_terms_link(); // Escaped in the helper. ?>.</span>
		</div>
		<?php echo hhv_go_live_today_html( $listing ); // Escaped there. ?>
		<p class="hhv-claim__actions"><button class="hhv-btn" type="submit">Continue to checkout</button></p>
	</form>
	<?php
	return ob_get_clean();
}

/* ---------- Venue-facing labels ---------- */

add_filter( 'getpaid_get_subscription_statuses', function ( $statuses ) {
	$statuses['trialling'] = 'Active'; // The first paid month (+ bonus days) runs as a Stripe trial; for venues it is simply active.
	return $statuses;
} );

/**
 * Account page to-do for a paid listing that isn't ready yet (inc/venue-accounts.php). Checked on every page load, so it
 * disappears by itself once the menu items and times are in. '' when ready or not a running / upcoming paid listing.
 */
function hhv_featured_todo_html( $listing ) {
	if ( ! get_post_meta( $listing, 'hhv_paid', true ) ) {
		return '';
	}
	$until = (string) get_post_meta( $listing, 'hhv_sponsor_until', true );
	if ( '' !== $until && $until < wp_date( 'Ymd' ) ) {
		return ''; // Ended.
	}
	$missing = hhv_featured_missing_content( $listing );
	if ( ! $missing ) {
		return '';
	}
	$from = (string) get_post_meta( $listing, 'hhv_sponsor_from', true );
	return '<p class="hhv-featured-todo">' . esc_html( 'Get the most from Featured: add ' . hhv_featured_join( $missing ) . ( $from ? ' before ' . hhv_featured_day( $from ) : '' ) . '. Need help? Reply to your receipt and we\'ll set it up for you.' ) . '</p>';
}
