<?php
/**
 * Sponsored card spot for the homepage (slot "home": Bundle sponsors only, after Top Shelf) and Top Shelf posts (slot
 * "post": Run of Network, before "More from Top Shelf"; never on the weekly 7-7-7 post). Rules: inc/ads.php.
 */
$slot = in_array( $attributes['slot'] ?? '', array( 'home', 'post' ), true ) ? $attributes['slot'] : 'post';
if ( 'post' === $slot && ( ! is_singular( 'post' ) || has_tag( 'top-7-trending', get_queried_object_id() ) ) ) {
	return;
}
if ( 'home' === $slot && ! is_front_page() ) {
	return;
}
$html = hhv_ad_slot( $slot, array(), '', array( 'size' => 'lg' ) );
if ( ! $html ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-band hhv-adband hhv-adband--' . $slot ) ); ?>>
	<div class="hhv-wrap">
		<p class="hhv-adband__head hhv-label">From our sponsor</p>
		<div class="hhv-cards hhv-adband__cards"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
	</div>
</section>
