<?php
/**
 * Homepage strip (0.2.52, 0.2.54): "Trending this week" = Top 7 numbers 1 to 3 + subhead + button to the Top 7 page.
 * While last week's Top 3 are on show (Wednesday reveal to the next Tuesday evening, inc/trending.php) one line names them.
 */
$data  = hhv_trending_data();
$items = array_slice( $data['items'], 0, 3 );
if ( ! $items ) {
	return;
}
$wins = hhv_trending_winners();
$url  = hhv_trending_url();
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-band hhv-home-picks hhv-trend-strip' ) ); ?>>
	<div class="hhv-wrap">
		<div class="hhv-trend-strip__head">
			<div>
				<h2 class="hhv-display hhv-h2">Trending this week</h2>
				<p class="hhv-trend-strip__sub">7 happy hours. 7 days. 7 signals. Your vote decides the Top 3.</p>
			</div>
			<a class="hhv-btn hhv-btn--outline hhv-trend-strip__btn" href="<?php echo esc_url( $url ); ?>">See all 7 and vote</a>
		</div>
		<?php if ( $wins ) : ?>
			<p class="hhv-trend-strip__wins"><strong>Last week's Top 3:</strong>
				<?php echo implode( ', ', array_map( fn( $w ) => esc_html( hhv_venue_name( get_the_title( $w['id'] ) ) ), $wins['top3'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>.
				<a href="<?php echo esc_url( $url . '#top-3' ); ?>">See the Top 3</a></p>
		<?php endif; ?>
		<div class="hhv-cards hhv-home-picks__cards">
			<?php
			foreach ( $items as $n => $i ) {
				$deal = (string) ( $i['deal'] ?? '' );
				echo hhv_venue_card( $i['id'], array( 'size' => 'lg', 'deal_text' => $deal, 'deal' => '' === $deal, 'rank' => $n + 1 ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			?>
		</div>
		<a class="hhv-btn hhv-btn--outline hhv-trend-strip__btn hhv-trend-strip__btn--end" href="<?php echo esc_url( $url ); ?>">See all 7 and vote</a>
	</div>
</section>
