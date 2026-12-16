<?php
/**
 * Landing hero, the same for every type (since 0.2.39): eyebrow, title, intro (page excerpt / term description, if any),
 * "[N] happy hours · Updated [date]", and the featured venue photo card on the right (hidden on phones). Location sub-area
 * buttons moved under the Featured row in 0.2.41 (hhv/venue-grid, hhv_landing_area_links()).
 */
$l = hhv_landing_context( $block );
if ( ! $l ) {
	return;
}
$eyebrow = array( 'location' => 'Location', 'vibe' => 'Vibe', 'menu' => 'Menu', 'search' => 'Search' )[ $l['type'] ] ?? '';
$stats   = hhv_landing_stats( $l );


$featured = hhv_landing_hero_venue( $l );
$v        = $featured ? hhv_venue( $featured ) : null;
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-lhero hhv-lhero--' . esc_attr( $l['type'] ) . ( $v ? ' has-featured' : '' ) ) ); ?>>
	<div class="hhv-wrap hhv-lhero__grid">
		<div class="hhv-lhero__text">
			<p class="hhv-lhero__eyebrow"><?php echo esc_html( $eyebrow ); ?></p>
			<h1 class="hhv-display hhv-hero hhv-lhero__title"><?php echo esc_html( $l['heading'] ); ?></h1>
			<?php if ( $stats['count'] ) : ?>
				<p class="hhv-lhero__meta">
					<span class="hhv-lhero__count"><?php echo esc_html( sprintf( _n( '%s happy hour', '%s happy hours', $stats['count'] ), number_format_i18n( $stats['count'] ) ) ); ?></span>
					<?php if ( $stats['updated'] ) : ?>
						<span class="hhv-lhero__dot" aria-hidden="true">&middot;</span>
						<span>Updated <?php echo esc_html( $stats['updated'] ); ?></span>
					<?php endif; ?>
				</p>
			<?php endif; ?>
			<?php if ( $l['intro'] ) : ?>
				<p class="hhv-lhero__intro"><?php echo hhv_link_best_page( esc_html( $l['intro'] ) ); // escaped above; links "Best Las Vegas Happy Hours" (0.2.56) ?></p>
			<?php endif; ?>
		</div>
		<?php if ( $v ) : ?>
			<?php $tag = hhv_paid_label( $v['id'] ); // Gold "Featured" tag only for a running paid placement. ?>
			<a class="hhv-lhero__feature<?php echo $tag ? ' hhv-card--tagged' : ''; ?>" href="<?php echo esc_url( $v['url'] ); ?>">
				<?php echo hhv_hero_picture( $v['image'], hhv_hero_alt( $v ), $tag ); // Not lazy, srcset + WebP, no phone download. phpcs:ignore WordPress.Security.EscapeOutput ?>
				<span class="hhv-lhero__feature-text">
					<span class="hhv-eyebrow"><?php echo esc_html( $v['hood']->name ?? $v['area']->name ?? '' ); ?></span>
					<span class="hhv-lhero__feature-name"><?php echo esc_html( $v['name'] ); ?></span>
				</span>
			</a>
		<?php endif; ?>
	</div>
</section>
