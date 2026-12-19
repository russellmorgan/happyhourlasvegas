<?php
/**
 * Homepage strip (0.2.52, 0.2.55): "Trending this week" = Top 7 numbers 1 to 3 + subhead + button to the Top 7 page.
 * While last week's Best Happy Hour is on show (Wednesday reveal to the next Tuesday evening, inc/trending.php) one line
 * names it.
 */
$data  = hhv_trending_data();
$items = array_slice( $data['items'], 0, 3 );
if ( ! $items ) {
	return;
}
$win  = hhv_trending_winner();
$url  = hhv_trending_url();
$sp   = hhv_trending_special(); // Best of YEAR special edition (0.2.61)
$ywin = $sp ? hhv_trending_year_winner( (int) $sp['year'] ) : null;
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-band hhv-home-picks hhv-trend-strip' ) ); ?>>
	<div class="hhv-wrap">
		<div class="hhv-trend-strip__head">
			<div>
				<?php if ( $sp ) : ?>
				<h2 class="hhv-display hhv-h2"><?php echo esc_html( (string) $sp['title'] ); ?></h2>
				<p class="hhv-trend-strip__sub">Our top 7 happy hours of <?php echo (int) $sp['year']; ?>. Your vote crowns the best.</p>
				<?php else : ?>
				<h2 class="hhv-display hhv-h2">Trending this week</h2>
				<p class="hhv-trend-strip__sub">Trending happy hours this week. Your vote crowns the best.</p>
				<?php endif; ?>
			</div>
			<a class="hhv-btn hhv-btn--outline hhv-trend-strip__btn" href="<?php echo esc_url( $url ); ?>"><?php echo $ywin ? 'See all 7' : 'See all 7 and vote'; ?></a>
		</div>
		<?php if ( $ywin ) : ?>
			<p class="hhv-trend-strip__wins"><strong>Best Las Vegas Happy Hour of <?php echo (int) $sp['year']; ?>:</strong>
				<?php echo esc_html( hhv_venue_name( get_the_title( $ywin['id'] ) ) ); ?>.
				<a href="<?php echo esc_url( $url . '#best-of-' . (int) $sp['year'] ); ?>">See the winner</a></p>
		<?php elseif ( $win ) : ?>
			<p class="hhv-trend-strip__wins"><strong>Last week's Best Happy Hour:</strong>
				<?php echo esc_html( hhv_venue_name( get_the_title( $win['id'] ) ) ); ?>.
				<a href="<?php echo esc_url( $url . '#best' ); ?>">See the winner</a></p>
		<?php endif; ?>
		<div class="hhv-cards hhv-home-picks__cards">
			<?php
			foreach ( $items as $n => $i ) {
				$deal = (string) ( $i['deal'] ?? '' );
				echo hhv_venue_card( $i['id'], array( 'size' => 'lg', 'deal_text' => $deal, 'deal' => '' === $deal, 'rank' => $n + 1 ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			?>
		</div>
		<a class="hhv-btn hhv-btn--outline hhv-trend-strip__btn hhv-trend-strip__btn--end" href="<?php echo esc_url( $url ); ?>"><?php echo $ywin ? 'See all 7' : 'See all 7 and vote'; ?></a>
	</div>
</section>
