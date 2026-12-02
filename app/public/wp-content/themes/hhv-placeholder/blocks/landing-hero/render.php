<?php
/**
 * Landing hero, the same for every type (since 0.2.39): eyebrow, title, intro (page excerpt / term description, if any),
 * "[N] happy hours · Updated [date]", optional sub-area chips (locations with sub-areas or siblings), and the featured
 * venue photo card on the right (hidden on phones).
 */
$l = hhv_landing_context( $block );
if ( ! $l ) {
	return;
}
$eyebrow = array( 'location' => 'Location', 'vibe' => 'Vibe', 'menu' => 'Menu', 'search' => 'Search' )[ $l['type'] ] ?? '';
$stats   = hhv_landing_stats( $l );

// Chips (locations only): children of the landing's area, or (for a leaf like a casino) its siblings, or (for a group page) its areas.
$chips      = array();
$chip_title = '';
if ( 'location' === $l['type'] && 'search' !== $l['mode'] ) {
	$terms = array_filter( array_map( fn( $id ) => get_term( $id, 'gd_placecategory' ), $l['areas'] ), fn( $t ) => $t instanceof WP_Term );
	if ( 1 === count( $terms ) ) {
		$term = reset( $terms );
		$kids = get_terms( array( 'taxonomy' => 'gd_placecategory', 'parent' => $term->term_id, 'hide_empty' => true ) );
		if ( $kids ) {
			$chip_title = 'Neighborhoods in ' . $term->name;
			$chips      = $kids;
		} elseif ( $term->parent ) {
			$parent     = get_term( $term->parent, 'gd_placecategory' );
			$chip_title = 'More in ' . $parent->name;
			$chips      = array_merge( array( $parent ), get_terms( array( 'taxonomy' => 'gd_placecategory', 'parent' => $parent->term_id, 'hide_empty' => true ) ) );
		}
	} elseif ( $terms ) {
		$chip_title = 'Included';
		$chips      = $terms;
	}
}
$current = 1 === count( $l['areas'] ) ? $l['areas'][0] : 0;

$featured = 'search' === $l['mode'] ? 0 : hhv_landing_featured( $l, hhv_landing_picks( $l ) );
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
				<p class="hhv-lhero__intro"><?php echo esc_html( $l['intro'] ); ?></p>
			<?php endif; ?>
			<?php if ( $chips ) : ?>
				<nav class="hhv-lhero__hoods" aria-label="<?php echo esc_attr( $chip_title ); ?>">
					<p class="hhv-eyebrow"><?php echo esc_html( $chip_title ); ?></p>
					<ul class="hhv-chips hhv-chips--outline">
						<?php
						foreach ( $chips as $t ) {
							echo hhv_chip( $t->name, hhv_area_url( $t ), $t->term_id === $current ); // phpcs:ignore WordPress.Security.EscapeOutput
						}
						?>
					</ul>
				</nav>
			<?php endif; ?>
		</div>
		<?php if ( $v ) : ?>
			<?php $tag = hhv_paid_label( $v['id'] ); // Gold "Featured" tag only for a running paid placement. ?>
			<a class="hhv-lhero__feature<?php echo $tag ? ' hhv-card--tagged' : ''; ?>" href="<?php echo esc_url( $v['url'] ); ?>">
				<?php echo hhv_img( $v['image'], '', $tag ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<span class="hhv-lhero__feature-text">
					<span class="hhv-eyebrow"><?php echo esc_html( $v['hood']->name ?? $v['area']->name ?? '' ); ?></span>
					<span class="hhv-lhero__feature-name"><?php echo esc_html( $v['name'] ); ?></span>
				</span>
			</a>
		<?php endif; ?>
	</div>
</section>
