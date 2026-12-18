<?php
/**
 * Category (landing) page speed, 0.2.59 (Dec 17 2026; desktop LCP 2.7 to 3.7 s in Search Console). Landing pages only.
 * 1. The first grid photos load right away (no loading="lazy"): on wide screens a first-row card photo is often the
 *    biggest thing on screen (LCP), and lazy loading made the browser wait before even asking for it.
 * 2. Nothing from another website blocks the first paint: the Font Awesome icon stylesheet (use.fontawesome.com, used
 *    only by a few small GeoDirectory icons) loads without blocking (media="print" swapped to "all" once loaded).
 * 3. Plugin scripts that nothing on the first screen needs (select2, the AyeCode bootstrap bundle, UsersWP) move from
 *    the <head> to the end of the page, after the content. jQuery itself stays in the <head> (inline scripts use it).
 */

/** How many card photos at the top of a landing page load eagerly (hero picks + first grid row on a wide screen). */
const HHV_EAGER_CARD_PHOTOS = 6;

/** True while card photos should still load eagerly; counts each call. */
function hhv_img_eager() {
	static $left = null;
	if ( null === $left ) {
		$left = hhv_is_landing_page() ? HHV_EAGER_CARD_PHOTOS : 0;
	}
	return $left > 0 ? (bool) $left-- : false;
}

add_filter( 'style_loader_tag', function ( $tag, $handle ) {
	if ( 'font-awesome' !== $handle || ! hhv_is_landing_page() || false === strpos( $tag, "media='all'" ) ) {
		return $tag;
	}
	return str_replace( "media='all'", "media='print' onload=\"this.media='all'\"", $tag ) . '<noscript>' . $tag . '</noscript>';
}, 10, 2 );

add_action( 'wp_enqueue_scripts', function () {
	if ( ! hhv_is_landing_page() ) {
		return;
	}
	$s = wp_scripts();
	foreach ( array( 'select2', 'bootstrap-js-bundle', 'userswp' ) as $h ) {
		if ( isset( $s->registered[ $h ] ) ) {
			$s->add_data( $h, 'group', 1 ); // footer
		}
	}
}, 999 );
