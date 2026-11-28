<?php
/**
 * Fact checking for listings: ONE status field (hhv_fact_status) that the review queue will use later, plus a short
 * "Menu note" shown under the menu card (blocks/venue-about). Both live in the "Fact check" box on the listing edit
 * screen. The Places list in the dashboard gets a Fact status column, a filter, and Disputed / Needs a call first.
 */

/** Status choices. Add later ones here (keys stay lowercase): 'claude_updated' => 'Claude updated',
 * 'looks_closed' => 'Looks closed', 'paused' => 'Paused', 'closed' => 'Closed'. */
const HHV_FACT_STATUSES = array(
	'checked'    => 'Checked',
	'disputed'   => 'Disputed',
	'needs_call' => 'Needs a call',
);

/** Statuses that sort to the top of the Places list. */
const HHV_FACT_URGENT = array( 'disputed', 'needs_call' );

add_action( 'acf/include_fields', function () {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}
	acf_add_local_field_group( array(
		'key'        => 'group_hhv_facts',
		'title'      => 'Fact check',
		'position'   => 'side',
		'menu_order' => 2,
		'location'   => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'gd_place' ) ) ),
		'fields'     => array(
			array(
				'key'           => 'field_hhv_fact_status',
				'name'          => 'hhv_fact_status',
				'label'         => 'Fact status',
				'type'          => 'select',
				'choices'       => array( '' => 'Not set' ) + HHV_FACT_STATUSES,
				'default_value' => '',
				'allow_null'    => 0,
				'instructions'  => 'Checked: prices and times match an official source. Disputed: two official sources disagree (we show the newer one). Needs a call: no official source settles it.',
			),
			array(
				'key'          => 'field_hhv_menu_note',
				'name'         => 'hhv_menu_note',
				'label'        => 'Menu note',
				'type'         => 'textarea',
				'rows'         => 2,
				'maxlength'    => 200,
				'instructions' => 'Optional. Small text under the menu card, e.g. "Another official source lists $7 margaritas. Call ahead to confirm." Not part of the schema.',
			),
		),
	) );
} );

/** Small note under the menu card, or ''. */
function hhv_menu_note_html( $id ) {
	$note = trim( (string) get_post_meta( $id, 'hhv_menu_note', true ) );
	return '' === $note ? '' : '<p class="hhv-menu-note">' . esc_html( $note ) . '</p>';
}

// ---------- Dashboard: Places list ----------

add_filter( 'manage_gd_place_posts_columns', function ( $cols ) {
	$out = array();
	foreach ( $cols as $k => $label ) {
		$out[ $k ] = $label;
		if ( 'title' === $k ) {
			$out['hhv_fact_status'] = 'Fact status';
		}
	}
	return $out + array( 'hhv_fact_status' => 'Fact status' );
} );

add_action( 'manage_gd_place_posts_custom_column', function ( $col, $id ) {
	if ( 'hhv_fact_status' !== $col ) {
		return;
	}
	$s = (string) get_post_meta( $id, 'hhv_fact_status', true );
	if ( ! isset( HHV_FACT_STATUSES[ $s ] ) ) {
		echo '<span style="color:#8c8f94">Not set</span>';
		return;
	}
	$color = in_array( $s, HHV_FACT_URGENT, true ) ? '#C0392B' : '#7A8C3E';
	printf( '<strong style="color:%s">%s</strong>', esc_attr( $color ), esc_html( HHV_FACT_STATUSES[ $s ] ) );
}, 10, 2 );

add_filter( 'manage_edit-gd_place_sortable_columns', fn( $cols ) => $cols + array( 'hhv_fact_status' => 'hhv_fact_status' ) );

add_action( 'restrict_manage_posts', function ( $post_type ) {
	if ( 'gd_place' !== $post_type ) {
		return;
	}
	$current = sanitize_key( wp_unslash( $_GET['hhv_fact'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	echo '<select name="hhv_fact"><option value="">All fact statuses</option>';
	foreach ( HHV_FACT_STATUSES + array( 'none' => 'Not set' ) as $k => $label ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $current, $k, false ), esc_html( $label ) );
	}
	echo '</select>';
} );

// Mark the main Places list query; the SQL below only touches queries marked this way.
add_action( 'pre_get_posts', function ( $q ) {
	global $pagenow;
	if ( is_admin() && $q->is_main_query() && 'edit.php' === $pagenow && 'gd_place' === $q->get( 'post_type' ) ) {
		$q->set( 'hhv_fact_admin', 1 );
		$q->set( 'hhv_fact', sanitize_key( wp_unslash( $_GET['hhv_fact'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	}
} );

/** Filter by status and put Disputed / Needs a call first (then the list's normal order, or by status when that column is clicked). */
add_filter( 'posts_clauses', function ( $cl, $q ) {
	if ( ! $q->get( 'hhv_fact_admin' ) ) {
		return $cl;
	}
	global $wpdb;
	$cl['join'] .= " LEFT JOIN {$wpdb->postmeta} hhvfs ON hhvfs.post_id = {$wpdb->posts}.ID AND hhvfs.meta_key = 'hhv_fact_status'";
	$f = (string) $q->get( 'hhv_fact' );
	if ( 'none' === $f ) {
		$cl['where'] .= " AND ( hhvfs.meta_value IS NULL OR hhvfs.meta_value = '' )";
	} elseif ( isset( HHV_FACT_STATUSES[ $f ] ) ) {
		$cl['where'] .= $wpdb->prepare( ' AND hhvfs.meta_value = %s', $f );
	}
	$ob = $q->get( 'orderby' );
	if ( ! $ob || 'hhv_fact_status' === $ob || ( is_array( $ob ) && ! $ob ) ) {
		$urgent = "CASE WHEN hhvfs.meta_value IN ('" . implode( "','", HHV_FACT_URGENT ) . "') THEN 0 ELSE 1 END";
		$by     = 'hhv_fact_status' === $ob ? 'hhvfs.meta_value ' . ( 'DESC' === strtoupper( (string) $q->get( 'order' ) ) ? 'DESC' : 'ASC' ) . ', ' : '';
		$cl['orderby'] = $urgent . ', ' . $by . ( 'hhv_fact_status' === $ob || ! $cl['orderby'] ? "{$wpdb->posts}.post_date DESC" : $cl['orderby'] );
	}
	return $cl;
}, 20, 2 );
