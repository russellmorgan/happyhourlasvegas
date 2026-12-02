<?php
/**
 * 404 page button row "Find your next happy hour": the main areas (by their landing pages, so the links follow any
 * address change), all happy hours (/places/) and the homepage.
 */
$want  = array( 'The Strip', 'Downtown LV', 'Summerlin', 'Henderson', 'Off-Strip' );
$names = array( 'Downtown LV' => 'Downtown' );
$found = array();
foreach ( hhv_main_landings( 'location' ) as $m ) {
	if ( in_array( $m['label'], $want, true ) ) {
		$found[ $m['label'] ] = $m['url'];
	}
}
?>
<nav <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-notfound' ) ); ?> aria-labelledby="hhv-notfound-title">
	<h2 class="hhv-display hhv-h2" id="hhv-notfound-title">Find your next happy hour</h2>
	<ul class="hhv-chips hhv-chips--outline hhv-notfound__links">
		<?php
		foreach ( $want as $label ) {
			if ( isset( $found[ $label ] ) ) {
				echo hhv_chip( $names[ $label ] ?? $label, $found[ $label ] ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
		}
		echo hhv_chip( 'All happy hours', home_url( '/places/' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		?>
	</ul>
	<p class="hhv-notfound__home"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Or start at the homepage &rsaquo;</a></p>
</nav>
