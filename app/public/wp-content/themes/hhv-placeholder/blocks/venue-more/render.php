<?php
/**
 * "Next round": two nearby happy hours + one tagged card ("Featured" = paid, else "Our pick"), same large cards as the homepage, then a link to all happy hours in that place.
 * Picked when the page is built (hhv_venue_more() in inc/detail.php), so it works on cached pages. No schema.
 */
$v = hhv_block_venue( $block );
if ( ! $v ) {
	echo hhv_block_placeholder( 'Next round: nearby happy hours' );
	return;
}
$more = hhv_venue_more( $v );
if ( ! $more['cards'] && ! $more['featured'] ) {
	return;
}
$phrase = $more['place'] ? hhv_place_phrase( $more['place'] ) : null;
$url    = $more['place'] ? hhv_area_url( $more['place'] ) : '';
$url    = is_wp_error( $url ) ? '' : $url;
$card   = fn( $id, $label = '' ) => hhv_venue_card( $id, array( 'size' => 'lg', 'take' => true, 'deal' => true, 'label' => $label ) );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-band hhv-home-picks hhv-vmore' ) ); ?>>
	<div class="hhv-wrap">
		<h2 class="hhv-display hhv-h2 hhv-vmore__title">Next round</h2>
		<div class="hhv-cards hhv-home-picks__cards">
			<?php
			foreach ( $more['cards'] as $n => $id ) {
				$html = $card( $id, hhv_paid_label( $id ) ); // Paid listings are tagged wherever they appear.
				if ( 1 === $n ) { // Sponsored Listings (0.2.62, inc/ads.php): 1 of 3, never first; this card is the fallback.
					$html = hhv_ad_slot( 'next', hhv_ads_live() ? hhv_landings_for_venue( $v['id'] ) : array(), $html, array( 'size' => 'lg' ) );
				}
				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			if ( $more['featured'] ) {
				echo $card( $more['featured'], hhv_paid_label( $more['featured'] ) ?: 'Our pick' ); // A paid listing is never "Our pick". phpcs:ignore WordPress.Security.EscapeOutput
			}
			?>
		</div>
		<?php if ( $url && $phrase && $more['count'] > 1 ) : ?>
			<p class="hhv-vmore__all"><a class="hhv-label" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( sprintf( 'See all %d happy hours %s %s', $more['count'], $phrase[0], $phrase[1] ) ); ?></a></p>
		<?php endif; ?>
	</div>
</section>
