<?php
/**
 * Featured row on a landing: up to 3 large cards from hhv_landing_featured_slots() (inc/landing.php).
 * Paid spots first with the gold "Featured" tag, editorial picks fill the rest with "Our pick".
 * Heading: "Our picks: X" when every spot is editorial, "Top spots: X" when a paid spot is in the row.
 */
$l     = hhv_landing_context( $block );
$slots = $l ? hhv_landing_featured_slots( $l ) : array();
if ( ! $slots ) {
	return;
}
$has_paid = in_array( 'paid', wp_list_pluck( $slots, 'kind' ), true );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-band hhv-home-picks hhv-lpicks' ) ); ?>>
	<div class="hhv-wrap">
		<h2 class="hhv-display hhv-h2"><?php echo esc_html( sprintf( '%s: %s', $has_paid ? 'Top spots' : $attributes['title'], $l['label'] ) ); ?></h2>
		<div class="hhv-cards hhv-home-picks__cards">
			<?php
			foreach ( $slots as $s ) {
				$label = 'paid' === $s['kind'] ? hhv_paid_label( $s['id'] ) : 'Our pick'; // A paid listing is never "Our pick".
				$card  = hhv_venue_card( $s['id'], array( 'size' => 'lg', 'take' => true, 'deal' => true, 'label' => $label ) );
				echo 'pick' === $s['kind'] ? preg_replace( '/\bhhv-card--tagged\b/', 'hhv-card--tagged hhv-card--pick', $card, 1 ) : $card; // phpcs:ignore WordPress.Security.EscapeOutput -- "Our pick" = dark tag, gold stays paid only.
			}
			?>
		</div>
	</div>
</section>
