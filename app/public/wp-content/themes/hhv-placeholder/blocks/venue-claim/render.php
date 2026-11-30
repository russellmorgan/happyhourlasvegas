<?php
/**
 * Quiet claim line between "When" (hours + map) and "Next round" (templates/single-gd_place.html).
 * Unclaimed: "Own this spot? Claim your listing". The owner, logged in (never cached): "This is your listing. Get featured ...".
 * A "Needs a call" listing skips the claim line: its notice in the hero already links to the claim page.
 * Prints nothing when there's nothing to say (claimed, paused, paid client).
 */
$v = hhv_block_venue( $block );
if ( ! $v || ! function_exists( 'hhv_claim_cta_html' ) ) {
	return;
}
$owner = function_exists( 'hhv_featured_can_upgrade' ) && hhv_featured_can_upgrade( $v['id'] );
if ( ! $owner && 'needs_call' === get_post_meta( $v['id'], 'hhv_fact_status', true ) ) {
	return;
}
$html = hhv_claim_cta_html( $v['id'] );
if ( '' === $html ) {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-band hhv-band--deep hhv-vclaim' ) ); ?>>
	<div class="hhv-wrap"><?php echo $html; // Escaped in hhv_claim_cta_html(). ?></div>
</div>
