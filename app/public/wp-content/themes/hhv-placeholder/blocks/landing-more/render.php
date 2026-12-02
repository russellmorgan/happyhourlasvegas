<?php
/**
 * "Next round" on landing pages (0.2.42): same component and look as on listing pages (hhv/venue-more): 2 cards +
 * the Featured card slot ("Featured" = paid, else "Our pick"), then a link. Picks: hhv_landing_more() in inc/landing.php.
 */
$l = hhv_landing_context( $block );
if ( ! $l ) {
	return;
}
$more = hhv_landing_more( $l );
if ( ! $more['cards'] && ! $more['featured'] ) {
	return;
}
$card = fn( $id, $label = '' ) => hhv_venue_card( $id, array( 'size' => 'lg', 'take' => true, 'deal' => true, 'label' => $label ) );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-band hhv-home-picks hhv-vmore' ) ); ?>>
	<div class="hhv-wrap">
		<h2 class="hhv-display hhv-h2 hhv-vmore__title">Next round</h2>
		<div class="hhv-cards hhv-home-picks__cards">
			<?php
			foreach ( $more['cards'] as $id ) {
				echo $card( $id, hhv_paid_label( $id ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			if ( $more['featured'] ) {
				echo $card( $more['featured'], hhv_paid_label( $more['featured'] ) ?: 'Our pick' ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			?>
		</div>
		<?php if ( $more['link'] ) : ?>
			<p class="hhv-vmore__all"><a class="hhv-label" href="<?php echo esc_url( $more['link'][0] ); ?>"><?php echo esc_html( $more['link'][1] ); ?></a></p>
		<?php endif; ?>
	</div>
</section>
