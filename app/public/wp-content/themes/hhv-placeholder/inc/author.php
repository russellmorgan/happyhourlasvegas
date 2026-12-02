<?php
/**
 * Post authors (0.2.44, staging): a real photo instead of the default avatar, and the author box under blog posts
 * (block hhv/author-box, templates/single.html). Replaces UsersWP's author box (UsersWP setting "author box" off).
 * The author link is WordPress's own author page (/author/<name>/): UsersWP's setting "Disable author link" is on, so
 * UsersWP no longer swaps it for its unpublished Profile page (that gave /?page_id=9011/andrew-morgan/).
 *
 * Photo: user meta hhv_avatar_id = a media library image ID (set with: wp user meta update <user> hhv_avatar_id <ID>).
 * Used everywhere WordPress asks for that person's avatar, including the Person schema Rank Math prints.
 */
add_filter( 'get_avatar_data', function ( $args, $id_or_email ) {
	$user = $id_or_email instanceof WP_User ? $id_or_email : ( is_numeric( $id_or_email ) ? get_userdata( (int) $id_or_email ) : ( is_string( $id_or_email ) && is_email( $id_or_email ) ? get_user_by( 'email', $id_or_email ) : null ) );
	if ( $id_or_email instanceof WP_Post ) {
		$user = get_userdata( (int) $id_or_email->post_author );
	} elseif ( $id_or_email instanceof WP_Comment && $id_or_email->user_id ) {
		$user = get_userdata( (int) $id_or_email->user_id );
	}
	$att = $user ? (int) get_user_meta( $user->ID, 'hhv_avatar_id', true ) : 0;
	$url = $att ? wp_get_attachment_image_url( $att, 'medium' ) : '';
	if ( $url ) {
		$args['url']          = $url;
		$args['found_avatar'] = true;
	}
	return $args;
}, 99, 2 );
