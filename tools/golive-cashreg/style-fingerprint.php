<?php
/**
 * Style fingerprint (go-live check, Andrew 2026-11-30): the look of cards and fonts must not change when the theme goes live.
 * Run: wp eval-file - < style-fingerprint.php > out.txt   (on live before the theme copy, and again after; files must be identical)
 * For 5 pages (home, Strip, a listing, a vibe page, the blog) it loads every stylesheet + inline style the page uses and keeps:
 *   - every rule whose selector styles listing/blog cards (.hhv-card*, .hhv-cards*), except rules limited to venue pages
 *     (.hhv-venue) or the Advertise page (.hhv-adv), which are new on purpose;
 *   - the brand variables on :root (colors --hhv-*, --text-*, --rule-*, fonts --font-*) and the body/html color, background, font rules;
 *   - every @font-face (family, weight, style, file name).
 * Output is sorted and site-neutral (the site's own address is replaced by {HOME}), so staging and live can be compared too.
 */
$home  = untrailingslashit( home_url() );
$pages = array( '/', '/las-vegas-strip-happy-hours/', '/places/bar-boheme-happy-hour/', '/reverse-happy-hours-las-vegas/', '/blog/' );
// HHV_STYLE_SET=venue (Andrew 2026-12-01): the venue pages instead (login, sign-up, forgot, claim, checkout, invoices,
// subscriptions, Advertise). Keeps every venue/Advertise/GetPaid/UsersWP rule, so live can be compared with approved staging.
$venue = 'venue' === getenv( 'HHV_STYLE_SET' );
if ( $venue ) {
	$pages = array( '/login/', '/venue-signup/', '/forgot/', '/claim-your-listing/', '/gp-checkout/', '/gp-invoices/', '/gp-subscriptions/', '/advertise/' );
}
$get   = function ( $url ) {
	for ( $try = 1; $try <= 3; $try++ ) { // Busy shared server: an empty answer is retried (2026-12-01: home.css once came back empty).
		$r = wp_remote_get( add_query_arg( 'hhvstyle', wp_rand( 1, 1000000000 ), $url ), array( 'timeout' => 30, 'redirection' => 3 ) );
		$b = is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ? '' : (string) wp_remote_retrieve_body( $r );
		if ( '' !== $b ) { return $b; }
		sleep( 2 );
	}
	return '';
};
$keep = array(); $bad = 0;
foreach ( $pages as $p ) {
	$html = $get( $home . $p );
	if ( '' === $html ) { echo "ERROR could not load $p\n"; $bad++; continue; }
	$css = '';
	if ( preg_match_all( '/<style[^>]*>(.*?)<\/style>/s', $html, $m ) ) $css .= implode( "\n", $m[1] );
	if ( preg_match_all( "/<link[^>]+rel=['\"]stylesheet['\"][^>]*href=['\"]([^'\"]+)/", $html, $m ) ) {
		foreach ( $m[1] as $u ) { $c = $get( html_entity_decode( $u ) ); if ( '' === $c ) { echo "ERROR could not load " . str_replace( $home, '{HOME}', $u ) . "\n"; $bad++; } $css .= "\n" . $c; }
	}
	$css = str_replace( $home, '{HOME}', preg_replace( '/\/\*.*?\*\//s', '', $css ) );
	preg_match_all( '/@font-face\s*\{([^{}]*)\}/', $css, $ff );
	foreach ( $ff[1] as $b ) {
		$fam = preg_match( '/font-family:\s*([^;]+)/', $b, $x ) ? trim( $x[1], " '\"" ) : '?';
		$w   = preg_match( '/font-weight:\s*([^;]+)/', $b, $x ) ? trim( $x[1] ) : '';
		$s   = preg_match( '/font-style:\s*([^;]+)/', $b, $x ) ? trim( $x[1] ) : '';
		$f   = preg_match( '/url\(([^)]+)\)/', $b, $x ) ? basename( strtok( trim( $x[1], " '\"" ), '?' ) ) : '';
		$keep[ "FONT $fam $w $s $f" ] = 1;
	}
	$css = preg_replace( '/@font-face\s*\{[^{}]*\}/', '', $css );
	preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $rm, PREG_SET_ORDER );
	foreach ( $rm as $r ) {
		$sels = array_filter( array_map( 'trim', explode( ',', preg_replace( '/\s+/', ' ', $r[1] ) ) ) );
		$body = trim( preg_replace( '/\s+/', ' ', $r[2] ) );
		foreach ( $sels as $s ) {
			$s = preg_replace( '/^@media[^{]*$/', '', $s );
			if ( $venue ) {
				if ( '' !== $s && preg_match( '/hhv-venue|hhv-adv|hhv-claim|hhv-plan|hhv-checkout|getpaid|wpinv|uwp|\.bsui/', $s ) ) { $keep[ "VENUE $s { $body }" ] = 1; }
				continue;
			}
			if ( '' === $s || preg_match( '/^(:where\(\.hhv-venue|\.hhv-venue|body\.hhv-venue|\.hhv-adv)/', $s ) ) continue;
			if ( preg_match( '/\.hhv-cards?\b|\.hhv-card[_-]/', $s ) ) { $keep[ "CARD $s { $body }" ] = 1; continue; }
			if ( in_array( $s, array( ':root', 'body', 'html' ), true ) ) {
				foreach ( array_map( 'trim', explode( ';', $body ) ) as $d ) {
					if ( preg_match( '/^(--(hhv|text|rule|font)[a-z0-9-]*|color|background(-color)?|font(-family|-size|-weight)?)\s*:/', $d ) ) $keep[ "BASE $s { $d }" ] = 1;
				}
			}
		}
	}
}
ksort( $keep );
echo implode( "\n", array_keys( $keep ) ) . "\n";
echo $bad ? "STYLE FINGERPRINT INCOMPLETE ($bad errors)\n" : 'STYLE FINGERPRINT ' . count( $keep ) . " lines\n";
