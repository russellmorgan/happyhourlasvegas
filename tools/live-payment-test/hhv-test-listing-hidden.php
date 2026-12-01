<?php
/**
 * TEMPORARY (LIVE $1 payment test, 2026-12-01): a paid package normally publishes its listing; keep the test listing
 * (option hhv_test_hidden_listing) in draft. Delete this file and the option after the test.
 */
add_filter( 'geodir_pricing_complete_package_update_post_data', function ( $data, $post_id ) {
	if ( (int) $post_id && (int) $post_id === (int) get_option( 'hhv_test_hidden_listing' ) ) {
		unset( $data['post_status'] );
	}
	return $data;
}, 99, 2 );
