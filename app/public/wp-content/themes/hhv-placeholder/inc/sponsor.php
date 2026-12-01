<?php
/**
 * Cash register v1: a paid GeoDirectory Pricing Manager package drives our Placements box (inc/fields.php, inc/home.php).
 *
 * - Paid (new, claim, upgrade or renewal): tick "Paid placement" + "Listing pages: Featured card", set "Sponsor from"
 *   (today with "Go live today", else the first paid day) and "Sponsor until" (end of the paid month, inc/featured.php).
 *   Homepage and landing page picks stay manual. New purchases email the editor. Renewals extend Sponsor until a month.
 *   GD's package end date (expire_date) always = Sponsor until (purchase, renewal, cancel). Renewal invoices show
 *   "Featured Happy Hour: [start] to [end]" at $500. GetPaid's "subscription activated" email is off (settings).
 * - While the subscription keeps renewing (`hhv_sponsor_renews` = 1), placements get 3 grace days after Sponsor until
 *   for a late or retried card payment (inc/home.php hhv_placement_active); cancels and refunds clear it.
 * - Refund, or a paid invoice cancelled: placements end today (Sponsor until = yesterday, Featured card off) and the listing
 *   drops to the Free package. GeoDirectory would make it a draft; we keep it published.
 * - Subscription cancelled: Pricing Manager keeps the package until the end of the paid period. Sponsor until = that day.
 * - Package expired / downgraded to Free: placements end (same as refund).
 * "Paid placement" stays ticked when a sponsorship ends: with "Sponsor until" in the past, ALL its placements stay off
 * (unticking it would turn hand-set picks into never-ending editorial picks).
 * Every event goes in the listing's private log `hhv_sponsor_log` (newest last). Never changes the grid order or edit date.
 * Recipients: option `hhv_sales_email` (comma list), default the Andrew Morgan login's email.
 */

/** True when a Pricing Manager package costs money (only paid packages drive Placements). */
function hhv_sponsor_package_is_paid( $package_id ) {
	$package = function_exists( 'geodir_pricing_get_package' ) ? geodir_pricing_get_package( (int) $package_id ) : null;
	return $package && ! GeoDir_Pricing_Package::is_free( $package );
}

/** The listing's GD expire date as Ymd ('' = never), read straight from the table (GD's cache can be a step behind). */
function hhv_sponsor_expire_ymd( $post_id ) {
	global $wpdb;
	$table = geodir_db_cpt_table( get_post_type( $post_id ) ?: 'gd_place' );
	$d     = (string) $wpdb->get_var( $wpdb->prepare( "SELECT expire_date FROM {$table} WHERE post_id = %d", $post_id ) );
	return ( '' === $d || 0 === strpos( $d, '0000' ) || ( function_exists( 'geodir_pricing_date_never_expire' ) && geodir_pricing_date_never_expire( $d ) ) ) ? '' : gmdate( 'Ymd', strtotime( $d ) );
}

/**
 * End of the paid month (Ymd) for a subscription: the day before its next charge (GetPaid "expiration"). '' if not
 * running, unless $any (a cancelled subscription is still paid up to its last charge date). Used instead of GD's
 * expire_date: GD counts months as 30 days, the subscription uses calendar months.
 */
function hhv_sponsor_subscription_until( $subscription, $any = false ) {
	if ( ! $subscription || ! method_exists( $subscription, 'get_expiration' ) || ( ! $any && ! $subscription->has_status( 'active trialling pending failing' ) ) ) {
		return '';
	}
	$d = substr( (string) $subscription->get_expiration(), 0, 10 ); // Site-time 'Y-m-d H:i:s' = the next charge day.
	return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && '0000-00-00' !== $d ? hhv_featured_day_before( str_replace( '-', '', $d ) ) : '';
}

/** Listings bought through a subscription's parent invoice. */
function hhv_sponsor_subscription_posts( $subscription ) {
	global $wpdb;
	if ( ! $subscription || ! defined( 'GEODIR_PRICING_POST_PACKAGES_TABLE' ) || ! $subscription->get_parent_invoice_id() ) {
		return array();
	}
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT post_id FROM ' . GEODIR_PRICING_POST_PACKAGES_TABLE . ' WHERE invoice_id = %d', (int) $subscription->get_parent_invoice_id() ) ) );
}

/** Writes a Placements value the way ACF does (value + field-key reference), without touching the edit date. */
function hhv_sponsor_set( $post_id, $name, $value ) {
	update_post_meta( $post_id, $name, $value );
	update_post_meta( $post_id, '_' . $name, 'field_' . $name );
}

/** Appends to the private sponsorship log. */
function hhv_sponsor_log( $post_id, $event, $data = array() ) {
	$log   = (array) get_post_meta( $post_id, 'hhv_sponsor_log', true );
	$log[] = array_merge( array( 'when' => current_time( 'mysql' ), 'event' => $event ), $data );
	update_post_meta( $post_id, 'hhv_sponsor_log', array_slice( array_values( array_filter( $log ) ), -50 ) );
}

/** Ends a listing's placements today: Sponsor until = yesterday, Featured card off. Paid stays ticked (see top). */
function hhv_sponsor_end( $post_id, $why ) {
	if ( ! get_post_meta( $post_id, 'hhv_paid', true ) ) {
		return; // Not a paid placement (an editorial pick, or never sponsored): nothing to end.
	}
	$until     = (string) get_post_meta( $post_id, 'hhv_sponsor_until', true );
	$yesterday = wp_date( 'Ymd', time() - DAY_IN_SECONDS );
	if ( '' === $until || $until > $yesterday ) {
		hhv_sponsor_set( $post_id, 'hhv_sponsor_until', $yesterday );
	}
	hhv_sponsor_set( $post_id, 'hhv_sponsor', 0 );
	delete_post_meta( $post_id, 'hhv_sponsor_renews' ); // No grace days once it has ended.
	hhv_sponsor_log( $post_id, 'ended', array( 'why' => $why, 'until_was' => $until ) );
	hhv_sponsor_email( $post_id, 'ended', array( 'why' => $why ) );
}

/** Email to the editor. $type: new | ended | cancelled. */
function hhv_sponsor_email( $post_id, $type, $info = array() ) {
	$to = hhv_editor_emails(); // inc/admin-emails.php
	if ( ! $to ) {
		return;
	}
	$name  = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES );
	$until = (string) get_post_meta( $post_id, 'hhv_sponsor_until', true );
	$fmt   = function ( $ymd ) { // Ymd is a calendar day: format it as is (no time zone shift).
		$d = $ymd ? DateTime::createFromFormat( '!Ymd', $ymd ) : false;
		return $d ? $d->format( 'F j, Y' ) : 'no end date';
	};
	$owner = get_userdata( (int) get_post_field( 'post_author', $post_id ) );
	$lines = array(
		'Listing: ' . $name,
		'Page: ' . get_permalink( $post_id ),
		'Edit: ' . admin_url( 'post.php?post=' . $post_id . '&action=edit' ),
		'Venue account: ' . ( $owner ? $owner->display_name . ' (' . $owner->user_email . ')' : 'unknown' ),
	);
	if ( 'new' === $type ) {
		$subject = 'New sponsor: ' . $name;
		$from    = (string) get_post_meta( $post_id, 'hhv_sponsor_from', true );
		$lines[] = 'Package: ' . ( $info['package'] ?? '' ) . ( ! empty( $info['upgrade'] ) ? ' (upgrade from Free)' : '' );
		$lines[] = 'Paid: ' . ( $info['amount'] ?? '' ) . ( ! empty( $info['invoice'] ) ? ' (invoice ' . $info['invoice'] . ')' : '' );
		$lines[] = 'First paid month: ' . $fmt( $info['start'] ?? '' ) . ' to ' . $fmt( $until );
		$lines[] = 'Go live today: ' . ( ! empty( $info['go_live'] ) ? 'yes, placements on from ' . $fmt( $from ) . ' (bonus days until the paid month starts)' : 'no, placements start ' . $fmt( $from ) );
		$lines[] = 'Next charge: $500 on ' . $fmt( $info['next'] ?? '' ) . ', then monthly until cancelled.';
		$needs   = function_exists( 'hhv_featured_missing_content' ) ? hhv_featured_missing_content( $post_id ) : array();
		if ( $needs ) {
			$lines[] = 'Needs before ' . $fmt( $info['start'] ?? $from ) . ': ' . hhv_featured_join( $needs ) . ' (the venue sees a to-do on their account page).';
		}
		$lines[] = '';
		$lines[] = 'Switched on automatically: Paid placement, Featured card (Next round), Sponsor from + until.';
		$lines[] = 'To do: pick their 3 target pages (Homepage / Landing pages in the Placements box; max 3 paid per page), book the content studio visit, then purge Cloudflare.';
	} elseif ( 'cancelled' === $type ) {
		$subject = 'Sponsor cancelled: ' . $name;
		$lines[] = 'Their subscription was cancelled. Placements keep running until the end of the paid period: ' . $fmt( $until ) . '.';
		$lines[] = 'Then the listing drops to the Free package (it stays published).';
	} else {
		$subject = 'Sponsorship ended: ' . $name;
		$lines[] = 'Reason: ' . ( $info['why'] ?? '' );
		$lines[] = 'Placements switched off (Sponsor until set to yesterday, Featured card off). The listing stays published on the Free package.';
		$lines[] = 'To do: purge Cloudflare. Their homepage / landing page picks are off too; untick them when convenient.';
	}
	wp_mail( $to, '[Happy Hour Vegas] ' . $subject, implode( "\n", $lines ) );
	hhv_sponsor_log( $post_id, 'email_' . $type, array( 'to' => count( $to ) . ' recipient(s)', 'subject' => $subject ) );
}

/**
 * GD's package end date (expire_date) = Sponsor until, so the dashboard shows one end date. Pricing Manager adds 30 days
 * per renewal on its own (a month too far after a renewal). Recurring packages are never expired by GD while the
 * subscription runs; after a cancel (_gdpm_cancel_at_period_end) GD drops the listing to Free the day after this date.
 */
function hhv_sponsor_sync_expire( $post_id ) {
	$until = (string) get_post_meta( $post_id, 'hhv_sponsor_until', true );
	$d     = preg_match( '/^\d{8}$/', $until ) ? DateTime::createFromFormat( '!Ymd', $until ) : false;
	if ( $d && $d->format( 'Y-m-d' ) !== (string) geodir_get_post_meta( $post_id, 'expire_date', true ) ) {
		geodir_save_post_meta( $post_id, 'expire_date', $d->format( 'Y-m-d' ) );
	}
}

/** Featured listing on a renewal invoice's line item ($item: GetPaid line item), 0 if it isn't one. */
function hhv_renewal_item_listing( $item, $invoice ) {
	if ( ! $invoice instanceof WPInv_Invoice || ! $invoice->is_renewal() || ! is_object( $item ) || ! method_exists( $item, 'get_id' ) ) {
		return 0;
	}
	$wpi = new WPInv_Item( $item->get_id() );
	if ( 'package' !== $wpi->get_type() || ! hhv_package_is_featured_model( (int) $wpi->get_custom_id() ) ) {
		return 0;
	}
	$meta = method_exists( $item, 'get_item_meta' ) ? (array) $item->get_item_meta( 'edit' ) : array();
	if ( ! empty( $meta['post_id'] ) ) {
		return (int) $meta['post_id'];
	}
	$sub   = function_exists( 'getpaid_get_invoice_subscription' ) ? getpaid_get_invoice_subscription( $invoice ) : null;
	$posts = $sub ? hhv_sponsor_subscription_posts( $sub ) : array();
	return $posts ? (int) $posts[0] : 0;
}

/**
 * The month a renewal pays for (Ymd start + end): the day after the listing's paid-through day, for one calendar month.
 * Worked out once, when the invoice is first shown or emailed (GetPaid emails the receipt before our renewal hooks run,
 * so Sponsor until is still the old month's end), then kept on the invoice (_hhv_renewal_period).
 */
function hhv_renewal_period( $invoice, $listing ) {
	$saved = get_post_meta( $invoice->get_id(), '_hhv_renewal_period', true );
	if ( is_array( $saved ) && ! empty( $saved['start'] ) ) {
		return $saved;
	}
	$until = (string) get_post_meta( $listing, 'hhv_sponsor_until', true );
	$start = preg_match( '/^\d{8}$/', $until ) ? DateTime::createFromFormat( '!Ymd', $until )->modify( '+1 day' ) : new DateTime( wp_date( 'Y-m-d' ) );
	$end   = ( clone $start )->modify( '+1 month' )->modify( '-1 day' ); // Jan 1 -> Jan 31, Jan 15 -> Feb 14.
	$p     = array( 'start' => $start->format( 'Ymd' ), 'end' => $end->format( 'Ymd' ) );
	if ( $invoice->get_id() ) {
		update_post_meta( $invoice->get_id(), '_hhv_renewal_period', $p );
	}
	return $p;
}

/** Renewal invoice line (invoice page, receipt email): "Featured Happy Hour: January 1 to January 31", no "(r)". */
add_filter( 'getpaid_invoice_line_item_name', function ( $name, $item, $invoice ) {
	$listing = hhv_renewal_item_listing( $item, $invoice );
	if ( ! $listing ) {
		return $name;
	}
	$GLOBALS['hhv_no_item_suffix'] = (int) $item->get_id(); // GetPaid adds " (r)" right after this filter.
	if ( false !== strpos( $name, ': ' ) ) {
		return $name; // The month was written into the line when the invoice was made (hhv_sponsor_clean_renewal_fees).
	}
	$p = hhv_renewal_period( $invoice, $listing ); // Older renewal invoices.
	return $name . ': ' . hhv_featured_day( $p['start'] ) . ' to ' . hhv_featured_day( $p['end'] );
}, 20, 3 );
add_filter( 'wpinv_get_item_suffix', function ( $suffix, $item ) {
	$id = is_object( $item ) && method_exists( $item, 'get_id' ) ? (int) $item->get_id() : (int) $item;
	if ( ! empty( $GLOBALS['hhv_no_item_suffix'] ) && $GLOBALS['hhv_no_item_suffix'] === $id ) {
		unset( $GLOBALS['hhv_no_item_suffix'] );
		return '';
	}
	return $suffix;
}, 20, 2 );

/**
 * Monthly invoices copy the first invoice: drop one-time fees (no recurring amount) so they don't show "$0.00", and
 * store the Featured line at its $500 (the first invoice's line is $0 because the first month is a one-time fee + trial).
 */
function hhv_sponsor_clean_renewal_fees( $invoice, $save = true ) {
	if ( ! $invoice instanceof WPInv_Invoice || ! $invoice->is_renewal() ) {
		return false;
	}
	$total   = $invoice->get_total();
	$fees    = $invoice->get_fees();
	$changed = false;
	foreach ( $fees as $key => $fee ) {
		if ( 0 == wpinv_sanitize_amount( $fee['recurring_fee'] ?? 0 ) ) {
			unset( $fees[ $key ] );
			$changed = true;
		}
	}
	if ( $changed ) {
		$invoice->set_fees( $fees );
	}
	foreach ( $invoice->get_items() as $item ) {
		$listing = hhv_renewal_item_listing( $item, $invoice );
		$meta    = (array) $item->get_item_meta( 'edit' );
		if ( $listing ) { // Renewals copy the first invoice's line text; use the package's current wording (receipt email).
			$now = ( new WPInv_Item( $item->get_id() ) )->get_description( 'edit' );
			if ( '' !== (string) $now && $now !== $item->get_description( 'edit' ) ) {
				$item->set_custom_description( $now );
				$changed = true;
			}
		}
		if ( $listing && empty( $meta['hhv_renewal_line'] ) ) {
			$meta['hhv_renewal_line'] = 1; // Marks the line as a paid month (see wpinv_item_has_free_trial below).
			$item->set_item_meta( $meta );
			$p = hhv_renewal_period( $invoice, $listing );
			$item->set_name( preg_replace( '/:.*$/', '', $item->get_raw_name() ) . ': ' . hhv_featured_day( $p['start'] ) . ' to ' . hhv_featured_day( $p['end'] ) );
			$changed = true;
		}
	}
	if ( $changed ) {
		$invoice->set_total( $total ); // The amount charged stays exactly what the gateway charged.
		if ( $save ) {
			$invoice->save();
		}
	}
	return $changed;
}
// Before the renewal invoice is first saved: GetPaid emails the receipt during that save, so the email shows the clean
// lines. (Found in the 2026-11-30 test: cleaning only afterwards left "First paid month ... Fee $0.00" in the email.)
add_filter( 'getpaid_subscription_add_payment_invoice', function ( $invoice ) {
	hhv_sponsor_clean_renewal_fees( $invoice, false );
	return $invoice;
}, 5 );
add_action( 'getpaid_after_create_subscription_renewal_invoice', 'hhv_sponsor_clean_renewal_fees', 5 ); // Backup (other paths).

/**
 * GetPaid rebuilds every invoice line from the product, and the Featured product has a "trial" (the first month is paid
 * as a one-time fee), so a renewal line would count as a $0 trial in the admin invoice screens. Marked renewal lines
 * are a normal $500 month.
 */
add_filter( 'wpinv_item_has_free_trial', function ( $has, $item_id, $item = null ) {
	if ( $has && $item instanceof GetPaid_Form_Item ) {
		$meta = (array) $item->get_item_meta( 'edit' );
		if ( ! empty( $meta['hhv_renewal_line'] ) ) {
			return false;
		}
	}
	return $has;
}, 20, 3 );

/** Package paid (new, claim, upgrade or renewal). Pricing Manager has already set package_id + expire_date. */
add_action( 'geodir_pricing_complete_package_post_updated', function ( $post_id, $package_id, $post_package_id = 0, $revision_id = 0, $item = null ) {
	$post_id = (int) $post_id;
	if ( $revision_id && ( $parent = wp_is_post_revision( $post_id ) ) ) {
		$post_id = (int) $parent;
	}
	if ( 'gd_place' !== get_post_type( $post_id ) || ! hhv_sponsor_package_is_paid( $package_id ) ) {
		return;
	}
	$task    = is_object( $item ) && ! empty( $item->task ) ? (string) $item->task : 'new';
	$renewal = 'renew' === $task;
	$package = geodir_pricing_get_package( (int) $package_id );
	$invoice = is_object( $item ) && ! empty( $item->invoice_id ) && function_exists( 'wpinv_get_invoice' ) ? wpinv_get_invoice( (int) $item->invoice_id ) : null;
	$sub     = $invoice && function_exists( 'getpaid_get_invoice_subscription' ) ? getpaid_get_invoice_subscription( $invoice ) : null;
	$was     = array( 'paid' => get_post_meta( $post_id, 'hhv_paid', true ), 'until' => get_post_meta( $post_id, 'hhv_sponsor_until', true ), 'from' => get_post_meta( $post_id, 'hhv_sponsor_from', true ) );
	$dates   = null;
	$go_live = false;
	if ( ! $renewal && $invoice && hhv_package_is_featured_model( $package_id ) ) {
		// New / claim / upgrade on the Featured model: first paid month from the invoice's billing dates (inc/featured.php).
		$dates   = hhv_featured_invoice_dates( $invoice, true );
		$go_live = (bool) get_post_meta( $invoice->get_id(), '_hhv_go_live_today', true );
		$until   = $dates['end'];
		$from    = $go_live || ! $dates['bonus'] ? $dates['today'] : $dates['start'];
		hhv_sponsor_set( $post_id, 'hhv_sponsor_from', $from );
	} else {
		// Renewal (or another paid package): paid through the day before the next charge (renewed hook below moves it again).
		$until = hhv_sponsor_subscription_until( $sub ) ?: hhv_sponsor_expire_ymd( $post_id );
		if ( $until && $until < (string) get_post_meta( $post_id, 'hhv_sponsor_until', true ) ) {
			$until = (string) get_post_meta( $post_id, 'hhv_sponsor_until', true ); // Never move it backwards.
		}
	}

	hhv_sponsor_set( $post_id, 'hhv_paid', 1 );
	hhv_sponsor_set( $post_id, 'hhv_sponsor', 1 );
	hhv_sponsor_set( $post_id, 'hhv_sponsor_until', $until );
	hhv_sponsor_sync_expire( $post_id ); // Package end date = Sponsor until (Pricing just added its own 30 days).
	update_post_meta( $post_id, 'hhv_sponsor_renews', $sub ? 1 : 0 ); // Grace days only while a subscription renews.
	hhv_sponsor_log( $post_id, $renewal ? 'renewed' : 'paid', array(
		'task' => $task, 'package' => (int) $package_id, 'invoice' => $invoice ? $invoice->get_id() : 0, 'until' => $until,
		'from' => get_post_meta( $post_id, 'hhv_sponsor_from', true ), 'go_live' => $go_live, 'was' => $was,
	) );
	if ( ! $renewal ) {
		hhv_sponsor_email( $post_id, 'new', array(
			'package' => $package ? $package->name : '#' . $package_id,
			'amount'  => $invoice ? html_entity_decode( wp_strip_all_tags( wpinv_price( $invoice->get_total(), $invoice->get_currency() ) ), ENT_QUOTES ) : '',
			'invoice' => $invoice ? $invoice->get_number() : '',
			'start'   => $dates['start'] ?? '',
			'next'    => $dates ? DateTime::createFromFormat( '!Ymd', $dates['end'] )->modify( '+1 day' )->format( 'Ymd' ) : '',
			'go_live' => $go_live,
			'upgrade' => 'upgrade' === $task,
		) );
	}
}, 20, 5 );

/** Moves a listing to the Free package with no end date (stays published). */
function hhv_sponsor_to_free( $post_id ) {
	$free = (int) geodir_pricing_default_package_id( get_post_type( $post_id ) );
	if ( $free && $free !== (int) geodir_get_post_meta( $post_id, 'package_id', true ) ) {
		geodir_save_post_meta( $post_id, 'package_id', $free );
		geodir_save_post_meta( $post_id, 'expire_date', '' );
		hhv_sponsor_log( $post_id, 'to_free_package', array( 'package' => $free ) );
	}
}

/** Refund / cancelled paid invoice: keep the listing published (GeoDirectory would make it a draft), end placements, Free package. */
foreach ( array( 'refunded' => 'refunded', 'cancel' => 'invoice cancelled' ) as $hhv_key => $hhv_why ) {
	add_filter( "geodir_pricing_{$hhv_key}_package_update_post_data", function ( $data, $post_id ) use ( $hhv_why ) {
		if ( 'gd_place' === get_post_type( $post_id ) ) {
			if ( 'publish' === get_post_status( $post_id ) ) {
				unset( $data['post_status'] ); // Only published listings are protected (an unpublished new listing can stay unpublished).
			}
			$GLOBALS['hhv_sponsor_keep'][ (int) $post_id ] = $hhv_why; // Placements end + Free package for every listing (0.2.37: drafts too).
		}
		return $data;
	}, 10, 2 );
	add_action( "geodir_pricing_{$hhv_key}_package_post_updated", function ( $post_id ) {
		$why = $GLOBALS['hhv_sponsor_keep'][ (int) $post_id ] ?? '';
		if ( $why ) {
			unset( $GLOBALS['hhv_sponsor_keep'][ (int) $post_id ] );
			hhv_sponsor_to_free( (int) $post_id );
			hhv_sponsor_end( (int) $post_id, $why );
		}
	}, 20 );
}

/** Safety net: a published listing never gets hidden by an expired package; it drops to Free instead. */
add_filter( 'geodir_pricing_skip_post_expire', function ( $skip, $gd_post ) {
	if ( $skip || empty( $gd_post->ID ) || 'publish' !== get_post_status( $gd_post->ID ) ) {
		return $skip;
	}
	$free = geodir_pricing_get_package( (int) geodir_pricing_default_package_id( get_post_type( $gd_post->ID ) ) );
	if ( $free && (int) $free->id !== (int) $gd_post->package_id ) {
		geodir_pricing_post_downgrade( $gd_post, $free ); // Fires geodir_pricing_post_downgraded -> placements end (below).
		return true;
	}
	return $skip;
}, 10, 2 );

/**
 * Dropping to Free never publishes a listing (found in the live $1 test 2026-12-01: GeoDirectory's downgrade publishes any
 * listing that isn't published, so a draft or a paused/closed listing would reappear). Only "expired" listings come back.
 */
add_filter( 'geodir_pricing_downgrade_post_data', function ( $data, $gd_post ) {
	$status = is_object( $gd_post ) && ! empty( $gd_post->ID ) ? get_post_status( $gd_post->ID ) : '';
	if ( isset( $data['post_status'] ) && $status && 'gd-expired' !== $status ) {
		unset( $data['post_status'] );
	}
	return $data;
}, 20, 2 );

/** Renewal paid: GetPaid has now moved the next charge date forward, so Sponsor until follows it. */
add_action( 'getpaid_subscription_renewed', function ( $subscription ) {
	$until = hhv_sponsor_subscription_until( $subscription );
	foreach ( $until ? hhv_sponsor_subscription_posts( $subscription ) : array() as $post_id ) {
		$was = (string) get_post_meta( $post_id, 'hhv_sponsor_until', true );
		if ( get_post_meta( $post_id, 'hhv_paid', true ) && $until > $was ) {
			hhv_sponsor_set( $post_id, 'hhv_sponsor_until', $until );
			hhv_sponsor_set( $post_id, 'hhv_sponsor', 1 );
			update_post_meta( $post_id, 'hhv_sponsor_renews', 1 );
			hhv_sponsor_log( $post_id, 'renewed_until', array( 'until' => $until, 'was' => $was, 'subscription' => $subscription->get_id() ) );
		}
		if ( get_post_meta( $post_id, 'hhv_paid', true ) ) {
			hhv_sponsor_sync_expire( $post_id ); // Package end date = Sponsor until after every renewal.
		}
	}
}, 20 );

/** Subscription cancelled: runs to the end of the paid period (Pricing Manager already set expire_date to that day). */
add_action( 'getpaid_subscription_cancelled', function ( $subscription ) {
	if ( ! function_exists( 'geodir_pricing_get_meta' ) || ! $subscription || ! $subscription->get_parent_invoice_id() ) {
		return;
	}
	foreach ( hhv_sponsor_subscription_posts( $subscription ) as $post_id ) {
		if ( ! get_post_meta( $post_id, 'hhv_paid', true ) || ! get_post_meta( $post_id, '_gdpm_cancel_at_period_end', true ) ) {
			continue;
		}
		$until = hhv_sponsor_subscription_until( $subscription, true ) ?: hhv_sponsor_expire_ymd( $post_id ); // End of the paid month.
		if ( $until ) {
			hhv_sponsor_set( $post_id, 'hhv_sponsor_until', $until );
			hhv_sponsor_sync_expire( $post_id ); // Pricing set the next charge day: drop to Free right after Sponsor until instead.
		}
		delete_post_meta( $post_id, 'hhv_sponsor_renews' ); // Cancelled: no grace days after the paid month.
		hhv_sponsor_log( $post_id, 'subscription_cancelled', array( 'until' => $until ) );
		hhv_sponsor_email( $post_id, 'cancelled' );
	}
}, 20 );

/** End of the paid period: dropped to Free (or expired, if a package has no "downgrade to"). */
add_action( 'geodir_pricing_post_downgraded', function ( $gd_post, $downgrade_to ) {
	$id = (int) ( is_object( $gd_post ) ? $gd_post->ID : $gd_post );
	if ( $id && ! hhv_sponsor_package_is_paid( is_object( $downgrade_to ) ? $downgrade_to->id : $downgrade_to ) ) {
		hhv_sponsor_end( $id, 'paid period ended (dropped to ' . ( is_object( $downgrade_to ) ? $downgrade_to->name : 'Free' ) . ')' );
	}
}, 20, 2 );
add_action( 'geodir_pricing_post_expired', function ( $gd_post ) {
	$id = (int) ( is_object( $gd_post ) ? $gd_post->ID : $gd_post );
	if ( $id ) {
		hhv_sponsor_end( $id, 'package expired' );
	}
}, 20 );

/**
 * Cancelled during the first paid month: Featured Happy Hour's first paid month (+ any bonus days) runs as a GetPaid
 * "trial" (paid with a one-time charge, inc/featured.php), and Pricing Manager ends a package at once when a trialling subscription is cancelled (it assumes an unpaid
 * free trial). Found in the Stripe test 2026-11-29. For a trial whose first invoice was actually paid, Pricing Manager is
 * told it was a normal active cancel instead, so the package and placements run to the end of the paid period.
 */
function hhv_subscription_trial_was_paid( $subscription ) {
	$parent = $subscription && method_exists( $subscription, 'get_parent_invoice' ) ? $subscription->get_parent_invoice() : null;
	return $parent && $parent->exists() && $parent->is_paid() && (float) $parent->get_total() > 0;
}
add_action( 'init', function () {
	global $geodir_pricing_manager;
	$cart = $geodir_pricing_manager->cart ?? null;
	if ( ! $cart instanceof GeoDir_Pricing_Cart_GetPaid || ! remove_action( 'getpaid_subscription_cancelled', array( $cart, 'handle_subscription_cancelled' ), 10 ) ) {
		return;
	}
	add_action( 'getpaid_subscription_cancelled', function ( $subscription, $transition = array() ) use ( $cart ) {
		if ( 'trialling' === ( $transition['from'] ?? '' ) && hhv_subscription_trial_was_paid( $subscription ) ) {
			$transition['from'] = 'active'; // Paid for: run to the end of the paid month, like any cancel.
			if ( $subscription->get_parent_invoice() ) {
				$subscription->get_parent_invoice()->add_note( 'Cancelled during the first paid month: the listing keeps its package until ' . $subscription->get_expiration() . ' (Happy Hour Vegas theme).', false, false, true );
			}
		}
		$cart->handle_subscription_cancelled( $subscription, $transition );
	}, 10, 2 );
}, 20 );

/**
 * GetPaid Stripe add-on bug (found 2026-11-29): when Stripe's webhook reports the first payment, the add-on starts the
 * subscription and then calls wpinv_send_to_success_page(), the browser's "go to your receipt" step. In a webhook call
 * that answers Stripe with a 302 redirect, which Stripe counts as a failed delivery (it retries, emails about failures and
 * can switch the webhook off). The work is already done at that point, so in webhook calls only the redirect is cancelled
 * and Stripe gets a plain 200. Browser checkouts are not affected.
 */
add_filter( 'wp_redirect', function ( $location ) {
	return isset( $_GET['wpi-listener'] ) && 'IPN' === $_GET['wpi-listener'] && 'stripe' === ( $_GET['wpi-gateway'] ?? '' ) ? false : $location;
}, 99 );
