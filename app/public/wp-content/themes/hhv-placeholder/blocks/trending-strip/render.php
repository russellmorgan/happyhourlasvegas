<?php
/**
 * Homepage strip (0.2.52, 0.2.53): "Trending this week" = Top 7 numbers 1 to 3 + subhead + button to the Top 7 page.
 * Results phase (Tuesday until the new 7 on Thursday, inc/trending.php): "This week's Top 3" = the 3 vote winners.
 */
$data    = hhv_trending_data();
$results = 'results' === hhv_trending_phase() && $data['top3'];
$items   = $results ? $data['top3'] : array_slice( $data['items'], 0, 3 );
if ( ! $items ) {
	return;
}
$deals  = array_column( $data['items'], 'deal', 'id' );
$button = $results ? 'See the Top 3' : 'See all 7 and vote';
$url    = hhv_trending_url() . ( $results ? '#top-3' : '' );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-band hhv-home-picks hhv-trend-strip' ) ); ?>>
	<div class="hhv-wrap">
		<div class="hhv-trend-strip__head">
			<div>
				<h2 class="hhv-display hhv-h2"><?php echo $results ? "This week's Top 3" : 'Trending this week'; ?></h2>
				<p class="hhv-trend-strip__sub">7 happy hours. 7 days. 7 signals. Your vote decides the Top 3.</p>
			</div>
			<a class="hhv-btn hhv-btn--outline hhv-trend-strip__btn" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $button ); ?></a>
		</div>
		<div class="hhv-cards hhv-home-picks__cards">
			<?php
			foreach ( $items as $n => $i ) {
				$deal = (string) ( $deals[ $i['id'] ] ?? '' );
				$args = array( 'size' => 'lg', 'deal_text' => $deal, 'deal' => '' === $deal );
				$args += $results ? array( 'trend' => 'top3' ) : array( 'rank' => $n + 1 );
				echo hhv_venue_card( $i['id'], $args ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			?>
		</div>
		<a class="hhv-btn hhv-btn--outline hhv-trend-strip__btn hhv-trend-strip__btn--end" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $button ); ?></a>
	</div>
</section>
