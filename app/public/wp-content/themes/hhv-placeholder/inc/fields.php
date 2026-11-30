<?php
/**
 * ACF field groups (ACF free: no repeaters/options pages). Values are plain postmeta, read by inc/venue.php.
 */

add_action( 'acf/include_fields', function () {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	acf_add_local_field_group( array(
		'key'        => 'group_hhv_placements',
		'title'      => 'Placements',
		'position'   => 'side',
		'menu_order' => 0,
		'location'   => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'gd_place' ) ) ),
		'fields'     => array(
			array(
				'key'          => 'field_hhv_featured',
				'name'         => 'hhv_featured',
				'label'        => 'Homepage: Our Recommendations',
				'type'         => 'true_false',
				'ui'           => 1,
				'instructions' => 'Shows in the three "Our recommendations" cards on the homepage, by order number.',
			),
			array(
				'key'               => 'field_hhv_home_order',
				'name'              => 'hhv_home_order',
				'label'             => 'Order number',
				'type'              => 'number',
				'min'               => 1,
				'step'              => 1,
				'instructions'      => '1 shows first. Listings without a number come after the numbered ones, most recently edited first.',
				'conditional_logic' => array( array( array( 'field' => 'field_hhv_featured', 'operator' => '==', 'value' => '1' ) ) ),
			),
			array(
				'key'           => 'field_hhv_picks',
				'name'          => 'hhv_picks',
				'label'         => 'Landing pages: Our picks',
				'type'          => 'post_object',
				'post_type'     => array( 'page' ),
				'multiple'      => 1,
				'return_format' => 'id',
				'allow_null'    => 1,
				'ui'            => 1,
				'instructions'  => 'Shows in the "Our picks" cards on each chosen area, vibe or menu page (up to three per page, most recently updated first).',
			),
			array(
				'key'          => 'field_hhv_sponsor',
				'name'         => 'hhv_sponsor',
				'label'        => 'Listing pages: Featured card',
				'type'         => 'true_false',
				'ui'           => 1,
				'instructions' => 'Shows in the third card of "Next round" at the bottom of other listing pages (paid: nearest one wins; unpaid: rotates with the homepage picks as "Our pick").',
			),
			array(
				'key'          => 'field_hhv_paid',
				'name'         => 'hhv_paid',
				'label'        => 'Paid placement',
				'type'         => 'true_false',
				'ui'           => 1,
				'instructions' => 'Ticked: this listing paid for its placements and its cards get the gold "Featured" tag. Not ticked: editorial pick, no tag, never expires.',
			),
			array(
				'key'               => 'field_hhv_sponsor_from',
				'name'              => 'hhv_sponsor_from',
				'label'             => 'Sponsor from',
				'type'              => 'date_picker',
				'display_format'    => 'F j, Y',
				'return_format'     => 'Ymd',
				'first_day'         => 0,
				'instructions'      => 'Dashboard only. Placements start on this day (set by a purchase: today with "Go live today", else the first paid day). Empty = right away.',
				'conditional_logic' => array( array( array( 'field' => 'field_hhv_paid', 'operator' => '==', 'value' => '1' ) ) ),
			),
			array(
				'key'               => 'field_hhv_sponsor_until',
				'name'              => 'hhv_sponsor_until',
				'label'             => 'Sponsor until',
				'type'              => 'date_picker',
				'display_format'    => 'F j, Y',
				'return_format'     => 'Ymd',
				'first_day'         => 0,
				'instructions'      => 'Dashboard only. After this day ALL placements above switch off by themselves. Empty = no end date. Purge Cloudflare when it ends.',
				'conditional_logic' => array( array( array( 'field' => 'field_hhv_paid', 'operator' => '==', 'value' => '1' ) ) ),
			),
			array(
				'key'               => 'field_hhv_featured_reservations',
				'name'              => 'hhv_featured_reservations',
				'label'             => 'Featured reservation link (tracking)',
				'type'              => 'url',
				'instructions'      => 'Optional. While this paid placement runs, the listing\'s Reservations button uses this link (e.g. with tracking added). When the sponsorship ends, the button goes back to the regular reservations link by itself.',
				'conditional_logic' => array( array( array( 'field' => 'field_hhv_paid', 'operator' => '==', 'value' => '1' ) ) ),
			),
		),
	) );

	acf_add_local_field_group( array(
		'key'        => 'group_hhv_venue',
		'title'      => 'Happy Hour Vegas: card copy',
		'position'   => 'side',
		'menu_order' => 1,
		'location'   => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'gd_place' ) ) ),
		'fields'     => array(
			array(
				'key'          => 'field_hhv_deal_summary',
				'name'         => 'deal_summary',
				'label'        => 'Deal line',
				'type'         => 'text',
				'instructions' => 'Short deal line shown on cards, e.g. "$6 beers · $9 cocktails · ½ off apps". Leave blank to build it from the happy hour menu prices.',
			),
			array(
				'key'          => 'field_hhv_editor_take',
				'name'         => 'editor_take',
				'label'        => 'Card line',
				'type'         => 'textarea',
				'rows'         => 2,
				'maxlength'    => 170,
				'instructions' => 'The first sentence of the description, 22 words or fewer. Shown on cards (homepage picks, landing picks, Next round). Empty = the tagline.',
			),
			array(
				'key'           => 'field_hhv_desc_label',
				'name'          => 'hhv_desc_label',
				'label'         => 'Description label',
				'type'          => 'select',
				'choices'       => array(
					''         => 'None (older description)',
					'research' => 'From our research. We haven\'t sipped here yet.',
					'guest'    => 'From our research and guest reviews. We haven\'t sipped here yet.',
					'visited'  => 'We went. Here\'s the scoop.',
				),
				'default_value' => '',
				'allow_null'    => 0,
				'instructions'  => 'Pick a label for descriptions in the new format: the first paragraph shows as the lead and the label shows underneath. "Guest reviews" only when 3 or more sources mention the guest theme. "We went" only when Andrew or an HHV editor has visited in person.',
			),
		),
	) );

	acf_add_local_field_group( array(
		'key'      => 'group_hhv_landing',
		'title'    => 'Landing settings',
		'position' => 'side',
		'location' => array( array( array( 'param' => 'page_template', 'operator' => '==', 'value' => 'page-landing' ) ) ),
		'fields'   => array(
			array(
				'key'     => 'field_hhv_landing_type',
				'name'    => 'landing_type',
				'label'   => 'Landing type',
				'type'    => 'select',
				'choices' => array( 'location' => 'Location (area)', 'vibe' => 'Vibe', 'menu' => 'Menu (cuisine)' ),
				'instructions' => 'Decides which homepage section and header menu this page appears in.',
			),
			array(
				'key'   => 'field_hhv_landing_label',
				'name'  => 'landing_label',
				'label' => 'Short label',
				'type'  => 'text',
				'instructions' => 'Tile/chip text, e.g. "Summerlin". Defaults to the title without "Happy Hours".',
			),
			array(
				'key'        => 'field_hhv_landing_areas',
				'name'       => 'landing_areas',
				'label'      => 'Areas',
				'type'       => 'taxonomy',
				'taxonomy'   => 'gd_placecategory',
				'field_type' => 'multi_select',
				'return_format' => 'id',
				'add_term'   => 0,
				'save_terms' => 0,
				'load_terms' => 0,
				'instructions' => 'Venues in any of these areas (sub-areas included).',
			),
			array(
				'key'        => 'field_hhv_landing_tags',
				'name'       => 'landing_tags',
				'label'      => 'Tags',
				'type'       => 'taxonomy',
				'taxonomy'   => 'gd_place_tags',
				'field_type' => 'multi_select',
				'return_format' => 'id',
				'add_term'   => 0,
				'save_terms' => 0,
				'load_terms' => 0,
				'instructions' => 'Venues with any of these tags. Combined with Areas when both are set.',
			),
			array(
				'key'           => 'field_hhv_landing_featured',
				'name'          => 'landing_featured',
				'label'         => 'Featured venue',
				'type'          => 'post_object',
				'post_type'     => array( 'gd_place' ),
				'return_format' => 'id',
				'allow_null'    => 1,
				'ui'            => 1,
			),
			array(
				'key'           => 'field_hhv_landing_image',
				'name'          => 'landing_image',
				'label'         => 'Tile image',
				'type'          => 'image',
				'return_format' => 'id',
				'instructions'  => 'Used on the large homepage tile. Defaults to the featured image.',
			),
		),
	) );

	acf_add_local_field_group( array(
		'key'      => 'group_hhv_home',
		'title'    => 'Homepage',
		'location' => array( array( array( 'param' => 'page_type', 'operator' => '==', 'value' => 'front_page' ) ) ),
		'fields'   => array(
			array(
				'key'           => 'field_hhv_home_video',
				'name'          => 'home_video',
				'label'         => 'Featured YouTube video URL',
				'type'          => 'url',
			),
			array(
				'key'           => 'field_hhv_home_newsletter',
				'name'          => 'home_newsletter',
				'label'         => 'Latest newsletter URL',
				'type'          => 'url',
				'instructions'  => 'Update weekly. Links the "Read the latest happy hour newsletter" text next to the signup form.',
			),
		),
	) );
} );

// "Featured on landing pages" only offers landing pages.
add_filter( 'acf/fields/post_object/query/key=field_hhv_picks', function ( $args ) {
	$args['meta_query'] = array( array( 'key' => 'landing_type', 'compare' => 'EXISTS' ) );
	return $args;
} );
