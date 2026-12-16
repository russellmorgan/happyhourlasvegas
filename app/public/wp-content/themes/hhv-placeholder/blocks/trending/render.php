<?php
/**
 * Top 7 Trending page (templates/page-trending-happy-hours-las-vegas.html). Data: hhv_trending_data() (inc/trending.php),
 * from the weekly ranking script (~/hhv/TRENDING-HOW.md). Order: hero, Last week's Best Happy Hour (from the Wednesday
 * reveal), the 7 (No. 1 wide feature card, 2 to 7 grid, a "My Fave" vote button on each), this week's Instagram post
 * (page setting), How it works, newsletter, Past weeks, Top Shelf (latest posts).
 * Voting + share image: assets/js/trending.js (the page HTML is cached; the vote state loads by fetch).
 */
$page   = get_post( $block->context['postId'] ?? get_queried_object_id() );
$data   = hhv_trending_data();
$items  = $data['items'];
$date   = $data['updated'] ? wp_date( 'F j, Y', strtotime( $data['updated'] . ' 12:00' ) ) : '';
$past   = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'tag' => 'top-7-trending', 'numberposts' => 12 ) );
$handle = HHV_INSTAGRAM;
$ig     = 'https://www.instagram.com/' . $handle . '/';
$post   = $page ? hhv_trending_ig_url( get_post_meta( $page->ID, 'hhv_trending_ig', true ) ) : '';
$phase  = hhv_trending_phase();
$win    = hhv_trending_winner();
$best   = hhv_trending_best_url();

// Card + its vote row. Data for the share image rides on the button.
$card = function ( $i, $n, $size ) {
	$v    = hhv_venue( $i['id'] );
	$deal = (string) ( $i['deal'] ?? '' ) ?: (string) $v['deal'];
	$note = empty( $i['note'] ) ? '' : '<span aria-hidden="true">&#9650;</span> ' . esc_html( $i['note'] );
	$img  = $v['image'] ? set_url_scheme( $v['image'], 'https' ) : '';
	return '<span class="hhv-trend__rank" aria-hidden="true">' . (int) $n . '</span>'
		. hhv_venue_card( $i['id'], array( 'size' => $size, 'deal_text' => (string) ( $i['deal'] ?? '' ), 'deal' => empty( $i['deal'] ), 'note' => $note, 'trend' => 'winner' ) )
		. sprintf(
			'<div class="hhv-vote" data-hhv-vote="%1$d" hidden><button type="button" class="hhv-vote__btn" data-id="%1$d" data-rank="%2$d" data-name="%3$s" data-place="%4$s" data-deal="%5$s" data-img="%6$s">' . hhv_martini_icon() . '<span class="hhv-vote__label">My Fave</span></button><p class="hhv-vote__result" aria-live="polite"></p><span class="hhv-vote__bar" aria-hidden="true"><span></span></span></div>',
			(int) $i['id'], (int) $n, esc_attr( $v['name'] ), esc_attr( (string) hhv_venue_place( $v ) ), esc_attr( $deal ), esc_url( $img )
		);
};
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-trend' ) ); ?> data-hhv-trend data-phase="<?php echo esc_attr( $phase ); ?>" data-rest="<?php echo esc_url( rest_url( 'hhv/v1/vote' ) ); ?>" data-list="<?php echo esc_attr( $data['updated'] ); ?>" data-handle="<?php echo esc_attr( $handle ); ?>" data-page="<?php echo esc_url( $page ? get_permalink( $page ) : home_url( '/' ) ); ?>" data-logo="<?php echo esc_url( get_theme_file_uri( 'assets/hhv-logo.svg' ) ); ?>">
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

	<?php if ( $win ) : ?>
	<section class="hhv-band hhv-trend__winners" id="best">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2">Last week's Best Happy Hour</h2>
			<p class="hhv-trend__week">Best Las Vegas Happy Hour of the week, voted by you.</p>
			<div class="hhv-cards hhv-trend__winnercards">
				<?php echo hhv_venue_card( $win['id'], array( 'size' => 'lg', 'deal_text' => $win['deal'], 'deal' => '' === $win['deal'], 'note' => esc_html( hhv_trending_voted_in( $win ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</div>
		</div>
	</section>
	<?php endif; ?>

	<?php if ( $items ) : ?>
	<section class="hhv-band hhv-trend__top" id="top-7">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2">This Week's Top <?php echo count( $items ); ?></h2>
			<p class="hhv-trend__votenote" data-hhv-vote-note<?php echo 'closed' === $phase ? '' : ' hidden'; ?>><?php echo 'closed' === $phase ? 'Voting is closed. The Best Happy Hour of the week is revealed in Wednesday\'s newsletter.' : ''; ?></p>
			<p class="hhv-trend__igvote" data-hhv-igvote<?php echo 'closed' === $phase ? ' hidden' : ''; ?>>Or vote on Instagram: comment your fave's number on our <a href="<?php echo esc_url( $post ?: $ig ); ?>" target="_blank" rel="noopener">@<?php echo esc_html( $handle ); ?> 7-7-7 post</a>.</p>
			<p class="hhv-votebox__hp" aria-hidden="true"><label>Leave empty <input type="text" name="website" tabindex="-1" autocomplete="off" data-hhv-hp></label></p>
			<div class="hhv-trend__first"><?php echo $card( $items[0], 1, 'lg' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
			<?php if ( count( $items ) > 1 ) : ?>
				<ol class="hhv-trend__list" start="2">
					<?php foreach ( array_slice( $items, 1 ) as $n => $i ) : ?>
						<li class="hhv-trend__item"><?php echo $card( $i, $n + 2, 'lg' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
			<?php if ( $data['new'] ) : ?>
				<p class="hhv-trend__new"><strong>New this week:</strong>
					<?php echo implode( ', ', array_map( fn( $id ) => '<a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( hhv_venue_name( get_the_title( $id ) ) ) . '</a>', $data['new'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</p>
			<?php endif; ?>
		</div>
	</section>
	<?php endif; ?>

	<?php if ( $post ) : ?>
	<section class="hhv-band hhv-trend__ig">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2">Vote on Instagram</h2>
			<p>Comment your fave's number (1 to 7) on this week's post. Instagram votes count too.</p>
			<div class="hhv-trend__igpost">
				<blockquote class="instagram-media" data-instgrm-permalink="<?php echo esc_url( $post ); ?>?utm_source=ig_embed" data-instgrm-version="14"><a href="<?php echo esc_url( $post ); ?>" target="_blank" rel="noopener">View this post on Instagram</a></blockquote>
				<script async src="https://www.instagram.com/embed.js"></script>
			</div>
			<a class="hhv-btn" href="<?php echo esc_url( $post ); ?>" target="_blank" rel="noopener" data-hhv-follow>Vote on Instagram</a>
		</div>
	</section>
	<?php endif; ?>

	<section class="hhv-band hhv-trend__how" id="how-it-works">
		<div class="hhv-wrap">
			<h2 class="hhv-display hhv-h2">How it works</h2>
			<p>Every week, we bring you the top 7 trending Las Vegas happy hours over the last 7 days. Tap "My Fave" to vote for your favorite. Votes on our site and comments on our Instagram post both count. The happy hour with the most votes is crowned <?php echo $best ? '<a href="' . esc_url( $best ) . '">Best Las Vegas Happy Hour</a>' : 'Best Las Vegas Happy Hour'; // phpcs:ignore WordPress.Security.EscapeOutput ?> of the week.</p>
			<p><strong>Can't be bought:</strong> paid Featured venues never make the list.</p>
			<p><strong>Don't miss next week's 7-7-7:</strong> <a href="<?php echo esc_url( $ig ); ?>" target="_blank" rel="noopener" data-hhv-follow>follow @<?php echo esc_html( $handle ); ?></a> or <a href="#newsletter">join the newsletter</a>.</p>
		</div>
	</section>

	<section class="hhv-band hhv-band--cream hhv-trend__news" id="newsletter">
		<div class="hhv-wrap">
			<?php echo render_block( array( 'blockName' => 'hhv/newsletter', 'attrs' => array( 'title' => 'Get the best new happy hours in your inbox every week.' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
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
				<p>The first weekly list came out December 15. Each week's Top 7 will be listed here.</p>
			<?php endif; ?>
		</div>
	</section>

	<?php echo do_shortcode( '[hhv_blog_posts show_on="" count="3" title="Top Shelf" tagline="Happy hour news, events and local finds."]' ); // Latest posts, same section as the homepage. phpcs:ignore WordPress.Security.EscapeOutput ?>

	<?php if ( $items ) : ?>
	<dialog class="hhv-votebox" data-hhv-votebox aria-labelledby="hhv-votebox-title" closedby="any">
		<button type="button" class="hhv-votebox__x" data-hhv-close aria-label="Close">&times;</button>
		<p class="hhv-votebox__eyebrow">Your Fave</p>
		<h2 class="hhv-display hhv-votebox__title" id="hhv-votebox-title"></h2>
		<p class="hhv-votebox__result" data-hhv-box-result></p>
		<img class="hhv-votebox__preview" data-hhv-preview alt="Your share image" hidden>
		<p class="hhv-votebox__lead">Share to your Story and help your favorite win Best Happy Hour of the week.</p>
		<button type="button" class="hhv-btn hhv-btn--outline hhv-votebox__share" data-hhv-story>Share to your Story</button>
		<div class="hhv-votebox__alt" data-hhv-alt hidden>
			<a class="hhv-btn hhv-btn--outline" data-hhv-download download="my-777-fave.png" href="#">Download image</a>
			<button type="button" class="hhv-btn hhv-btn--outline" data-hhv-copy>Copy link</button>
		</div>
		<p class="hhv-votebox__status" data-hhv-status aria-live="polite"></p>
		<a class="hhv-btn hhv-votebox__follow" href="<?php echo esc_url( $ig ); ?>" target="_blank" rel="noopener" data-hhv-follow>Follow @<?php echo esc_html( $handle ); ?> for next week's 7-7-7</a>
		<button type="button" class="hhv-votebox__inbox" data-hhv-inbox aria-expanded="false">Or get it in your inbox</button>
		<div class="hhv-votebox__news" data-hhv-news hidden>
			<?php echo render_block( array( 'blockName' => 'hhv/newsletter', 'attrs' => array( 'title' => '', 'note' => 'No Spam. No Junk. No Pressure.' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</div>
		<form class="hhv-votebox__credit" data-hhv-credit>
			<label for="hhv-credit">Credit me if my favorite wins Best Happy Hour:</label>
			<div class="hhv-votebox__creditrow">
				<input class="hhv-input" id="hhv-credit" name="credit" type="text" maxlength="60" placeholder="Name or @handle (optional)" autocomplete="nickname">
				<button type="submit" class="hhv-btn hhv-btn--outline">Save</button>
			</div>
			<p class="hhv-votebox__hp" aria-hidden="true"><label>Leave empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
		</form>
	</dialog>
	<?php endif; ?>
</div>
