<?php
/**
 * Sponsor page (/sponsored/<name>/, templates/single-hhv_ad.html): "Sponsored" label + "Paid ad from [name]", logo,
 * headline, offer and promo code, main button, hero photo, description, video, gallery (up to 6), social links, fine
 * print. Every outside link: rel="sponsored noopener", new tab. Noindex (inc/ads.php). Counted by assets/js/track.js:
 * page view (data-hhv-ad-page), main button (data-hhv-ad-button), other outside links (data-hhv-ad-link).
 */
$a = hhv_ad( $block->context['postId'] ?? get_the_ID() );
if ( ! $a ) {
	return;
}
// Full page unless the campaign ended or is paused: a campaign starting soon is already in cached pages and its card
// switches on by itself, so its page must not be cached as "ended" before the start day.
$on     = 'publish' === $a['status'] && ! $a['paused'] && $a['start'] && $a['end'] && hhv_ad_day() <= $a['end'];
$editor = current_user_can( 'edit_post', $a['id'] );
$out    = fn( $url, $text, $class, $data ) => sprintf( '<a class="%s" href="%s" target="_blank" rel="sponsored noopener" %s>%s</a>', esc_attr( $class ), esc_url( $url ), $data, $text );
$video  = $a['video'] ? hhv_ad_video_embed( $a['video'] ) : '';
?>
<article <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-adpage' ) ); ?><?php echo $on ? ' data-hhv-ad-page="' . (int) $a['id'] . '"' : ''; ?>>
	<header class="hhv-band hhv-adpage__head">
		<div class="hhv-wrap hhv-adpage__grid">
			<div class="hhv-adpage__text">
				<p class="hhv-adpage__label"><span class="hhv-ad__pill hhv-ad__pill--static">Sponsored</span> <span>Paid ad from <?php echo esc_html( $a['name'] ); ?>.</span></p>
				<?php if ( ! $on ) : ?>
					<p class="hhv-adpage__ended"><?php echo $editor ? esc_html( 'Preview for editors: ' . hhv_ad_status_text( $a ) . '. Visitors see "This sponsored campaign has ended."' ) : 'This sponsored campaign has ended.'; ?></p>
				<?php endif; ?>
				<?php if ( $on || $editor ) : ?>
					<?php if ( $a['logo'] ) : ?><img class="hhv-adpage__logo" src="<?php echo esc_url( $a['logo'] ); ?>" alt="<?php echo esc_attr( $a['name'] ); ?>"><?php endif; ?>
					<h1 class="hhv-display hhv-hero hhv-adpage__title"><?php echo esc_html( $a['headline'] ); ?></h1>
					<?php if ( $a['offer'] ) : ?><p class="hhv-adpage__offer"><?php echo esc_html( $a['offer'] ); ?></p><?php endif; ?>
					<?php if ( $a['code'] ) : ?><p class="hhv-adpage__code">Promo code: <strong><?php echo esc_html( $a['code'] ); ?></strong></p><?php endif; ?>
					<?php if ( $a['btn_url'] ) : ?><p class="hhv-adpage__cta"><?php echo $out( $a['btn_url'], esc_html( $a['btn_text'] ), 'hhv-btn', 'data-hhv-ad-button="' . (int) $a['id'] . '"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p><?php endif; ?>
				<?php else : ?>
					<p><a class="hhv-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>">Find a happy hour</a></p>
				<?php endif; ?>
			</div>
			<?php if ( ( $on || $editor ) && $a['hero'] ) : ?>
				<div class="hhv-adpage__hero"><?php echo wp_get_attachment_image( $a['hero_id'], 'large', false, array( 'alt' => '', 'fetchpriority' => 'high' ) ); ?></div>
			<?php endif; ?>
		</div>
	</header>
	<?php if ( $on || $editor ) : ?>
	<div class="hhv-band hhv-adpage__body">
		<div class="hhv-wrap hhv-adpage__wrap">
			<?php if ( $a['desc'] ) : ?><div class="hhv-adpage__desc"><p><?php echo nl2br( esc_html( $a['desc'] ) ); ?></p></div><?php endif; ?>
			<?php if ( $video ) : ?>
				<div class="hhv-adpage__video"><iframe src="<?php echo esc_url( $video ); ?>" title="<?php echo esc_attr( $a['name'] . ' video' ); ?>" loading="lazy" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe></div>
			<?php endif; ?>
			<?php if ( $a['gallery'] ) : ?>
				<div class="hhv-adpage__gallery">
					<?php foreach ( $a['gallery'] as $img ) : ?>
						<?php echo wp_get_attachment_image( $img, 'medium_large', false, array( 'loading' => 'lazy', 'alt' => '' ) ); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php if ( $a['social'] ) : ?>
				<p class="hhv-adpage__social">
					<?php foreach ( $a['social'] as $label => $url ) : ?>
						<?php echo $out( $url, esc_html( $label ), 'hhv-label', 'data-hhv-ad-link="' . (int) $a['id'] . '"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>
			<?php if ( $a['fine'] ) : ?><div class="hhv-adpage__fine"><p><?php echo nl2br( esc_html( $a['fine'] ) ); ?></p></div><?php endif; ?>
			<p class="hhv-adpage__disclose">Paid ad from <?php echo esc_html( $a['name'] ); ?>. Happy Hour Vegas chooses its happy hours, Top 7 and Best winners on its own; sponsors can't buy them.</p>
		</div>
	</div>
	<?php endif; ?>
</article>
