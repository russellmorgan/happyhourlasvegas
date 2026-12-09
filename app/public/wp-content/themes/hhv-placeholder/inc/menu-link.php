<?php
/**
 * "Happy hour menu link" (GeoDirectory field hh_menu_link, 2026-12-09): editors fill it on the wp-admin listing edit
 * screen for batch menu updates (~/hhv/MENU-FROM-LINK.md). Hidden from every front end GeoDirectory form (add listing,
 * edit listing, claim) so venues never see it. Never on the public page (the field has no "show in" places).
 * A front end save without the field leaves the stored link as it is (GeoDirectory only saves fields it receives).
 */
add_filter( 'geodir_add_listing_custom_field_is_hidden', function ( $hidden, $field ) {
	return 'hh_menu_link' === ( $field['name'] ?? '' ) && ( ! is_admin() || wp_doing_ajax() ) ? true : $hidden;
}, 10, 2 );
