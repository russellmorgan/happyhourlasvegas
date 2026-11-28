<?php
/**
 * Venue about: post content (collapses behind "Read more" on mobile) and, beside it, the menu card (structured items,
 * free text, or a "Menu coming soon" card when the listing has no menu yet) with the video under it (inc/video.php,
 * only when the listing's Video box has a URL). The map sits under the hours (blocks/venue-when).
 */
$v = hhv_block_venue( $block );
if ( ! $v ) {
	echo hhv_block_placeholder( 'Venue about, menu and video' );
	return;
}
$content = hhv_venue_content( $v['id'] );
$groups  = hhv_menu_groups( $v );
$menu    = $groups ? '' : ( $v['menu_text'] ? hhv_menu_text_html( $v['menu_text'] ) : '' );
$video   = hhv_video( $v['id'] );
$text_id = wp_unique_id( 'hhv-about-' );
$tag     = $content ? hhv_desc_label( $v['id'] ) : ''; // New format: lead paragraph + label (inc/detail.php).
$lead    = '';
if ( $tag ) {
	list( $lead, $content ) = hhv_split_lead( $content );
	$lead = $lead ? preg_replace( '#^<p#', '<p class="hhv-vabout__lead"', $lead ) : '';
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-vabout' ) ); ?>>
	<div class="hhv-wrap hhv-vabout__grid<?php echo $content || $lead ? '' : ' is-aside-only'; ?>">
		<?php if ( $content || $lead ) : ?>
			<div class="hhv-vabout__main">
				<h2 class="hhv-display hhv-h2 hhv-vabout__title">About this happy hour</h2>
				<?php echo $lead; // the_content output. ?>
				<?php if ( $content ) : ?>
				<div class="hhv-vabout__text" id="<?php echo esc_attr( $text_id ); ?>" data-hhv-more><?php echo $content; // the_content output. ?></div>
				<button type="button" class="hhv-vabout__more hhv-label" aria-controls="<?php echo esc_attr( $text_id ); ?>" aria-expanded="false" hidden>Read more</button>
				<?php endif; ?>
				<?php if ( $tag ) : ?><p class="hhv-vabout__label"><?php echo esc_html( $tag ); ?></p><?php endif; ?>
			</div>
		<?php endif; ?>
		<div class="hhv-vabout__aside">
			<?php if ( $groups || $menu ) : ?>
				<div class="hhv-menu">
					<?php if ( $groups ) : ?>
						<?php foreach ( $groups as $label => $items ) : ?>
							<h3 class="hhv-menu__head"><?php echo esc_html( $label ); ?></h3>
							<ul class="hhv-menu__list">
								<?php foreach ( $items as $it ) { echo hhv_menu_row( $it['name'], $it['price'] ); } ?>
							</ul>
						<?php endforeach; ?>
					<?php else : ?>
						<?php echo $menu; // Escaped in hhv_menu_text_html(). ?>
					<?php endif; ?>
				</div>
			<?php else : // No menu yet: a placeholder for people only (no schema); it goes away once a menu is added. ?>
				<div class="hhv-menu hhv-menu--soon">
					<p class="hhv-menu__soon">Menu coming soon. We only post prices we've checked.</p>
					<p class="hhv-menu__note"><a href="<?php echo esc_url( home_url( '/contact-happy-hour-vegas/' ) ); ?>">Own this spot? Send us your menu.</a></p>
				</div>
			<?php endif; ?>
			<?php echo hhv_menu_note_html( $v['id'] ); // Optional "Menu note" (inc/facts.php), escaped there. ?>
			<?php echo $video ? hhv_video_figure( $video, true, 'hhv-vabout__video' ) : ''; // Escaped in hhv_video_figure(). ?>
		</div>
	</div>
</section>
