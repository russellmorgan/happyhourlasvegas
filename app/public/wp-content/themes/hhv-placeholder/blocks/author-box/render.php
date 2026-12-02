<?php
/**
 * Author box under a blog post: photo, "Written by", name linking to the author page, and the bio from the
 * WordPress profile (Users > Profile > Biographical Info; nothing shown when it's empty). Same link as the byline
 * and the Person schema (get_author_posts_url).
 */
$post_id = (int) ( $block->context['postId'] ?? get_the_ID() );
if ( ! $post_id || 'post' !== get_post_type( $post_id ) ) {
	return;
}
$uid  = (int) get_post_field( 'post_author', $post_id );
$name = get_the_author_meta( 'display_name', $uid );
if ( ! $name ) {
	return;
}
$url = get_author_posts_url( $uid );
$bio = trim( wp_strip_all_tags( get_the_author_meta( 'description', $uid ) ) );
$img = get_avatar_url( $uid, array( 'size' => 160 ) );
?>
<aside <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-author' ) ); ?> aria-label="About the author">
	<a class="hhv-author__photo" href="<?php echo esc_url( $url ); ?>" tabindex="-1" aria-hidden="true">
		<img src="<?php echo esc_url( $img ); ?>" alt="" width="80" height="80" loading="lazy" decoding="async">
	</a>
	<div class="hhv-author__text">
		<p class="hhv-eyebrow hhv-author__eyebrow">Written by</p>
		<p class="hhv-author__name"><a href="<?php echo esc_url( $url ); ?>" rel="author"><?php echo esc_html( $name ); ?></a></p>
		<?php if ( $bio ) : ?>
			<p class="hhv-author__bio"><?php echo esc_html( $bio ); ?></p>
		<?php endif; ?>
	</div>
</aside>
