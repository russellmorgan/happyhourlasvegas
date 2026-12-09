<?php
/**
 * Top 7 Trending page (templates/page-trending-happy-hours-las-vegas.html). Data: page meta hhv_trending =
 * {"updated":"Y-m-d","week":"start:end","items":[{"id":..,"note":"Rising: ..."}],"new":[ids]} from the weekly script.
 * {"items":[{"id":..,"note":"Rising: ..","deal":"hand written deal line"}]}. Hero = landing hero look (no photo); No. 1 is a
 * wide feature card, No. 2 to 7 a grid. Deal lines come from the ranking result, so page, post and social CSV match.
 */
$page = get_post( $block->context['postId'] ?? get_queried_object_id() );
$data = $page ? json_decode( (string) get_post_meta( $page->ID, 'hhv_trending', true ), true ) : null;
$items = array_values( array_filter( (array) ( $data['items'] ?? array() ), fn( $i ) => ! empty( $i['id'] ) && 'gd_place' === get_post_type( $i['id'] ) && 'publish' === get_post_status( $i['id'] ) && ! hhv_is_paused( $i['id'] ) ) );
$date  = ! empty( $data['updated'] ) ? wp_date( 'F j, Y', strtotime( $data['updated'] . ' 12:00' ) ) : '';
$week  = explode( ':', (string) ( $data['week'] ?? '' ) );
$range = 2 === count( $week ) ? wp_date( 'M j', strtotime( $week[0] . ' 12:00' ) ) . ' to ' . wp_date( 'M j', strtotime( $week[1] . ' 12:00' ) ) : '';
$past  = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'tag' => 'top-7-trending', 'numberposts' => 12 ) );
$ig    = 'https://www.instagram.com/happyhourvegas/';
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-trend' ) ); ?>>
	<section class="hhv-lhero hhv-lhero--trending">
		<div class="hhv-wrap hhv-lhero__grid">
			<div class="hhv-lhero__text">
				<p class="hhv-lhero__eyebrow">Trending this week</p>
				<h1 class="hhv-display hhv-hero hhv-lhero__title"><?php echo esc_html( get_the_title( $page ) ); ?></h1>
				<?php if ( $items ) : ?>
					<p class="hhv-lhero__meta">
						<span class="hhv-lhero__count"><?php echo esc_html( sprintf( _n( '%s trending happy hour', '%s trending happy hours', count( $items ) ), number_format_i18n( count( $items ) ) ) ); ?></span>
						<?php if ( $date ) : ?><span class="hhv-lhero__dot" aria-hidden="true">&middot;</span><span>Updated <?php echo esc_html( $date ); ?></span><?php endif; ?>
					</p>
				<?php endif; ?>
				<?php if ( has_excerpt( $page ) ) : ?><p class="hhv-lhero__intro"><?php echo esc_html( get_the_excerpt( $page ) ); ?></p><?php endif; ?>
			</div>
		</div>
	</section>

	<?php if ( $items ) : ?>
	<section class="hhv-band hhv-trend__top" id="top-7">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2">This week's top <?php echo count( $items ); ?></h2>
			<?php if ( $range ) : ?><p class="hhv-trend__week">Ranked by the biggest jump in visits, searches and clicks, <?php echo esc_html( $range ); ?> vs the week before.</p><?php endif; ?>
			<?php
			$card = function ( $i, $n, $size ) {
				$note = empty( $i['note'] ) ? '' : '<span aria-hidden="true">&#9650;</span> ' . esc_html( $i['note'] );
				return '<span class="hhv-trend__rank" aria-hidden="true">' . (int) $n . '</span>' . hhv_venue_card( $i['id'], array( 'size' => $size, 'deal_text' => (string) ( $i['deal'] ?? '' ), 'deal' => empty( $i['deal'] ), 'note' => $note ) );
			};
			?>
			<div class="hhv-trend__first"><?php echo $card( $items[0], 1, 'lg' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
			<?php if ( count( $items ) > 1 ) : ?>
				<ol class="hhv-trend__list" start="2">
					<?php foreach ( array_slice( $items, 1 ) as $n => $i ) : ?>
						<li class="hhv-trend__item"><?php echo $card( $i, $n + 2, 'lg' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
			<?php
			$new = array_filter( (array) ( $data['new'] ?? array() ), fn( $id ) => 'gd_place' === get_post_type( $id ) && 'publish' === get_post_status( $id ) );
			if ( $new ) :
				?>
				<p class="hhv-trend__new"><strong>New this week:</strong>
					<?php echo implode( ', ', array_map( fn( $id ) => '<a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( hhv_venue_name( get_the_title( $id ) ) ) . '</a>', $new ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</p>
			<?php endif; ?>
		</div>
	</section>
	<?php endif; ?>

	<section class="hhv-band hhv-trend__vote">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2">Vote for your favorite</h2>
			<p>Which spot deserves No. 1 next week? Tell us on Instagram.</p>
			<a class="hhv-btn" href="<?php echo esc_url( $ig ); ?>" target="_blank" rel="noopener">Vote for your favorite on Instagram</a>
		</div>
	</section>

	<section class="hhv-band hhv-band--cream hhv-trend__news">
		<div class="hhv-wrap">
			<?php echo render_block( array( 'blockName' => 'hhv/newsletter', 'attrs' => array( 'title' => 'Get the Top 7 in your inbox every week, plus the best new happy hours in Las Vegas.' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</div>
	</section>

	<section class="hhv-band hhv-trend__past">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2">Past weeks</h2>
			<?php if ( $past ) : ?>
				<ul class="hhv-trend__pastlist">
					<?php foreach ( $past as $p ) : ?>
						<li><a href="<?php echo esc_url( get_permalink( $p ) ); ?>"><?php echo esc_html( get_the_title( $p ) ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p>The first weekly list comes out December 17. Each week's Top 7 will be listed here.</p>
			<?php endif; ?>
		</div>
	</section>
</div>
