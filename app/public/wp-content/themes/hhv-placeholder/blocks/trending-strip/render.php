<?php
/** Homepage strip (0.2.52): "Trending this week", Top 7 numbers 1 to 3 (inc/trending.php), button to the Top 7 page. */
$items = array_slice( hhv_trending_data()['items'], 0, 3 );
if ( ! $items ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-band hhv-home-picks hhv-trend-strip' ) ); ?>>
	<div class="hhv-wrap">
		<div class="hhv-trend-strip__head">
			<h2 class="hhv-display hhv-h2">Trending this week</h2>
			<a class="hhv-btn hhv-btn--outline hhv-trend-strip__btn" href="<?php echo esc_url( hhv_trending_url() ); ?>">See all 7 and vote</a>
		</div>
		<div class="hhv-cards hhv-home-picks__cards">
			<?php
			foreach ( $items as $n => $i ) {
				echo hhv_venue_card( $i['id'], array( 'size' => 'lg', 'deal_text' => (string) ( $i['deal'] ?? '' ), 'deal' => empty( $i['deal'] ), 'rank' => $n + 1 ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			?>
		</div>
		<a class="hhv-btn hhv-btn--outline hhv-trend-strip__btn hhv-trend-strip__btn--end" href="<?php echo esc_url( hhv_trending_url() ); ?>">See all 7 and vote</a>
	</div>
</section>
