<?php
/**
 * Best Las Vegas Happy Hours page (/best-las-vegas-happy-hours/, templates/page-best-las-vegas-happy-hours.html, 0.2.55).
 * Every weekly winner of the 7-7-7 vote, newest first (hhv_trending_winner_history(), inc/trending.php): a winner is
 * added by itself on its reveal Wednesday once trending-top3.php has saved it. Order: hero (page title + excerpt), the
 * "Vote for this week's 7-7-7" button, the winners, ItemList schema. Before the first winner (0.2.57): "This week's
 * contenders" = this week's 7 as small cards linked to their listings + the vote button; the winners list replaces it.
 */
$page = get_post( $block->context['postId'] ?? get_queried_object_id() );
$hist = hhv_trending_winner_history();
$years = hhv_trending_year_winners(); // Best of YEAR winners (0.2.61), shown above the weekly winners
$sp    = hhv_trending_special();
$cta   = $sp ? ( hhv_vote_open() ? 'Vote for the Best of ' . (int) $sp['year'] : 'See the ' . (int) $sp['year'] . ' finalists' ) : 'Vote for this week\'s 7-7-7';
$data = hhv_trending_data();
$vote = hhv_trending_url();
$next = $data['closes'] ? wp_date( 'l, F j', strtotime( $data['closes'] . ' 12:00 +2 days' ) ) : '';
$week = fn( $w ) => $w['list'] ? wp_date( 'F j, Y', strtotime( $w['list'] . ' 12:00' ) ) : '';
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-best' ) ); ?>>
	<section class="hhv-lhero hhv-lhero--trending">
		<div class="hhv-wrap hhv-lhero__grid">
			<div class="hhv-lhero__text">
				<p class="hhv-lhero__eyebrow">Voted weekly by you</p>
				<h1 class="hhv-display hhv-hero hhv-lhero__title"><?php echo esc_html( get_the_title( $page ) ); ?></h1>
				<?php if ( has_excerpt( $page ) ) : ?><p class="hhv-lhero__intro"><?php echo esc_html( get_the_excerpt( $page ) ); ?></p><?php endif; ?>
				<p class="hhv-best__cta"><a class="hhv-btn" href="<?php echo esc_url( $vote ); ?>"><?php echo esc_html( $cta ); ?></a></p>
			</div>
		</div>
	</section>

	<?php if ( $years ) : ?>
	<section class="hhv-band hhv-best__list hhv-best__years">
		<div class="hhv-wrap">
			<?php foreach ( $years as $w ) : ?>
				<?php $name = hhv_venue_name( get_the_title( $w['id'] ) ); ?>
				<article class="hhv-best__item hhv-best__item--latest hhv-best__item--year" id="best-of-<?php echo (int) $w['year']; ?>">
					<h2 class="hhv-best__head"><span class="hhv-best__week">Best Las Vegas Happy Hour of <?php echo (int) $w['year']; ?>:</span>
						<a href="<?php echo esc_url( get_permalink( $w['id'] ) ); ?>"><?php echo esc_html( $name ); ?></a>. Voted by you.</h2>
					<div class="hhv-cards hhv-best__card">
						<?php echo hhv_venue_card( $w['id'], array( 'size' => 'lg', 'deal_text' => $w['deal'], 'deal' => '' === $w['deal'], 'note' => esc_html( hhv_trending_voted_in( $w ) ), 'trend' => 'winner' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					</div>
					<p class="hhv-best__link"><a href="<?php echo esc_url( get_permalink( $w['id'] ) ); ?>">See the <?php echo esc_html( $name ); ?> happy hour</a></p>
				</article>
			<?php endforeach; ?>
		</div>
	</section>
	<?php endif; ?>

	<section class="hhv-band hhv-best__list">
		<div class="hhv-wrap">
			<?php if ( $years && $hist ) : ?><h2 class="hhv-display hhv-h2 hhv-best__weekly">Weekly winners</h2><?php endif; ?>
			<?php if ( ! $hist ) : ?>
				<h2 class="hhv-display hhv-h2">This week's contenders</h2>
				<p class="hhv-best__empty">The first Best Las Vegas Happy Hour is crowned <?php echo esc_html( $next ?: 'soon' ); ?>. Tap "My Fave" on your favorite to vote.</p>
				<?php if ( $data['items'] ) : ?>
					<div class="hhv-cards hhv-best__contenders">
						<?php
						foreach ( $data['items'] as $i ) {
							echo hhv_venue_card( $i['id'], array( 'deal_text' => (string) ( $i['deal'] ?? '' ), 'deal' => empty( $i['deal'] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput
						}
						?>
					</div>
				<?php endif; ?>
				<p class="hhv-best__cta hhv-best__cta--end"><a class="hhv-btn" href="<?php echo esc_url( $vote ); ?>"><?php echo esc_html( $cta ); ?></a></p>
			<?php endif; ?>
			<?php foreach ( $hist as $n => $w ) : ?>
				<?php $name = hhv_venue_name( get_the_title( $w['id'] ) ); ?>
				<article class="hhv-best__item<?php echo 0 === $n ? ' hhv-best__item--latest' : ''; ?>">
					<h2 class="hhv-best__head"><span class="hhv-best__week">Best Las Vegas Happy Hour, week of <?php echo esc_html( $week( $w ) ); ?>:</span>
						<a href="<?php echo esc_url( get_permalink( $w['id'] ) ); ?>"><?php echo esc_html( $name ); ?></a>. Voted by you.</h2>
					<div class="hhv-cards hhv-best__card">
						<?php echo hhv_venue_card( $w['id'], array( 'size' => 'lg', 'deal_text' => $w['deal'], 'deal' => '' === $w['deal'], 'note' => esc_html( hhv_trending_voted_in( $w ) ), 'trend' => 0 === $n ? 'winner' : false ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					</div>
					<p class="hhv-best__link"><a href="<?php echo esc_url( get_permalink( $w['id'] ) ); ?>">See the <?php echo esc_html( $name ); ?> happy hour</a></p>
				</article>
			<?php endforeach; ?>
			<?php if ( $hist ) : ?>
				<p class="hhv-best__cta hhv-best__cta--end"><a class="hhv-btn hhv-btn--outline" href="<?php echo esc_url( $vote ); ?>"><?php echo esc_html( $cta ); ?></a></p>
			<?php endif; ?>
		</div>
	</section>
	<?php
	if ( $hist || $years ) {
		$all  = array_merge( $years, $hist );
		$list = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'ItemList',
			'name'            => wp_strip_all_tags( get_the_title( $page ) ),
			'itemListOrder'   => 'https://schema.org/ItemListOrderDescending',
			'itemListElement' => array_map( fn( $n, $w ) => array( '@type' => 'ListItem', 'position' => $n + 1, 'url' => get_permalink( $w['id'] ), 'name' => hhv_venue_name( get_the_title( $w['id'] ) ) ), array_keys( $all ), $all ),
		);
		echo '<script type="application/ld+json">' . wp_json_encode( $list, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	?>
</div>
