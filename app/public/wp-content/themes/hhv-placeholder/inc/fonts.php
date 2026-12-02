<?php
/**
 * Desktop layout shift fix (0.2.43, staging): preload the 5 web font files used in the first screen (titles, labels,
 * body, eyebrow) so they're ready at first paint. Before, they arrived one by one after the page was drawn in the
 * fallback fonts (Arial Narrow/Arial/Georgia); each swap re-wrapped the hero title and intro and pushed everything below
 * it up or down (about 80px on MGM Grand / Mexican). Same fonts, same look; only the loading order changes.
 * Bebas Neue (titles, 9 KB) also uses font-display: block in theme.json: titles wait for it (briefly, it's preloaded)
 * instead of drawing in Arial Narrow first and re-wrapping.
 */
add_action( 'wp_head', function () {
	$dir = get_stylesheet_directory_uri() . '/assets/fonts/';
	foreach ( array( 'bebas-neue-400', 'barlow-400', 'barlow-condensed-500', 'barlow-condensed-600', 'libre-caslon-text-400' ) as $f ) {
		printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( $dir . $f . '.woff2' ) );
	}
}, 1 );
