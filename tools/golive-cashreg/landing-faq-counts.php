<?php
/** Landing FAQ counts -> [hhv_count] (live hero count), Mexican FAQ: Alebrijes out. HHV_APPLY=1 to write. Staging only. */
if ( false === strpos( home_url(), '/staging' ) && '1' !== getenv( 'HHV_LIVE_OK' ) ) { echo "NOT STAGING: stopped\n"; return; }
global $wpdb;
$apply = '1' === getenv( 'HHV_APPLY' );
$S = fn( $noun = 'happy hour' ) => "[hhv_count noun='$noun']";
$one = array( 'One verified happy hour' => $S() );
$map = array(
	7636 => array( 'Four verified happy hours' => $S() ),
	3682 => array( 'the 19 verified listings' => 'the ' . $S( 'listing' ) ),
	4621 => array( 'Twenty-nine happy hours' => $S() ),
	3287 => array( '83 verified happy hours' => $S() ),
	6631 => array( '45 verified Mexican happy hours' => $S( 'Mexican happy hour' ), 'La Mona Rosa, Mucho Loco, and Alebrijes are' => 'La Mona Rosa and Mucho Loco are', ' Alebrijes in Neonopolis is a Downtown favorite.' => '' ),
	6539 => array( 'Three verified happy hours' => $S() ),
	3240 => $one,
	3264 => array( 'Ten verified happy hours' => $S() ),
	3157 => array( 'has one verified happy hour' => 'has ' . $S(), 'with only one happy hour?' => 'with only ' . $S() . '?' ),
	3253 => array( 'Three verified happy hours' => $S() ),
	3254 => array( 'Two verified happy hours' => $S(), 'The two happy hours are' => 'The ' . $S() . ' are' ),
	3250 => array( 'Nine verified happy hours' => $S(), 'has nine happy hour options' => 'has ' . $S( 'happy hour option' ) ),
	3225 => array( 'Two verified happy hours including' => $S() . ' including', 'has verified 2 happy hours' => 'has ' . $S(), 'Two verified options is a start' => $S( 'option' ) . ' is a start' ),
	3217 => array( 'has verified 4 happy hours' => 'has ' . $S() ),
	3285 => $one,
	3222 => array( 'has verified 8 happy hours' => 'has ' . $S(), 'Eight verified happy hours makes' => $S() . ' makes', 'Eight happy hours that have' => $S() . ' that have' ),
	4361 => array( 'Eight verified happy hours are active' => $S() . ' are active' ),
	4340 => array( 'Three verified happy hours' => $S() ),
	4339 => array( 'Three verified happy hours' => $S(), 'the three options work' => 'the ' . $S( 'option' ) . ' work', 'the three Village Square options' => 'the ' . $S( 'Village Square option' ), 'the three Village Square happy hours' => 'the ' . $S( 'Village Square happy hour' ) ),
	4338 => array( 'Five verified happy hours' => $S(), 'Five options make it' => $S( 'option' ) . ' make it' ),
	4336 => array( 'Three verified happy hours' => $S(), 'For the three options it has' => 'For the ' . $S( 'option' ) . ' it has' ),
	4335 => array( 'Three verified happy hours' => $S(), 'the three remaining options' => 'the ' . $S( 'remaining option' ), 'the three happy hours cover' => 'the ' . $S() . ' cover' ),
	3286 => array( 'Twenty verified happy hours' => $S() ),
	3284 => array( 'Two verified happy hours' => $S() ),
	3282 => array( 'Three verified happy hours' => $S(), 'Three distinct happy hours' => $S( 'distinct happy hour' ) ),
	3280 => $one,
	3279 => array( 'Three verified happy hours' => $S(), 'The three options cover' => 'The ' . $S( 'option' ) . ' cover' ),
	3278 => array( 'Three verified happy hours' => $S(), 'The three happy hour options' => 'The ' . $S( 'happy hour option' ) ),
	3274 => array( 'One verified happy hour' => $S(), 'limited to one spot right now' => 'limited to ' . $S( 'spot' ) . ' right now' ),
	3273 => array( 'Three verified happy hours' => $S(), 'Three options on property' => $S( 'option' ) . ' on property' ),
	3272 => $one,
	3269 => array( 'One verified happy hour' => $S(), 'one option on property' => $S( 'option' ) . ' on property' ),
	3268 => $one,
	3267 => $one,
	3255 => array( 'Four verified happy hours' => $S() ),
	3252 => array( 'Two solid happy hours anchor' => $S( 'solid happy hour' ) . ' anchor', 'Two verified happy hours' => $S(), 'two solid happy hours, and easy' => $S( 'solid happy hour' ) . ', and easy' ),
	3251 => array( 'Six verified happy hours' => $S() ),
	3249 => array( 'Seven verified options' => $S( 'option' ), 'Seven verified happy hours' => $S() ),
	3248 => array( 'Thirty-three verified happy hours' => $S() ),
	3247 => array( 'One verified happy hour' => $S(), 'only have one happy hour right now' => 'only have ' . $S() . ' right now' ),
	3246 => $one,
	3245 => $one,
	3244 => array( 'Two verified happy hours' => $S(), 'Two happy hours isn' => $S() . ' isn' ),
	3243 => array( 'Two verified happy hours' => $S() ),
	3242 => $one,
	3239 => array( 'Nine verified happy hours' => $S() ),
	3238 => array( 'Sixteen verified happy hours' => $S() ),
	3237 => array( 'Fifteen verified happy hours' => $S(), 'Fifteen options puts' => $S( 'option' ) . ' puts' ),
	3234 => array( 'has verified 9 happy hours' => 'has ' . $S(), 'Nine verified happy hours' => $S() ),
	3232 => array( 'has verified 3 happy hours' => 'has ' . $S() ),
	3231 => array( 'has verified 4 happy hours' => 'has ' . $S(), 'Four solid options' => $S( 'solid option' ), 'Four verified happy hours' => $S() ),
	3230 => array( 'has one verified happy hour' => 'has ' . $S() ),
	3229 => array( 'has verified 1 happy hour' => 'has ' . $S() ),
	3228 => array( 'has verified 8 happy hours' => 'has ' . $S(), 'Eight verified happy hours on one' => $S() . ' on one', 'want eight happy hour options' => 'want ' . $S( 'happy hour option' ) ),
	3224 => array( 'has verified 7 happy hours' => 'has ' . $S(), 'Seven verified happy hours across' => $S() . ' across' ),
	3221 => array( 'tracks 30 verified happy hours' => 'tracks ' . $S(), '30 happy hours across 8 properties' => $S() . ' across 8 properties' ),
	3220 => array( 'has verified 7 happy hours' => 'has ' . $S(), 'Seven verified happy hours makes' => $S() . ' makes' ),
	3219 => array( 'has verified 4 happy hours' => 'has ' . $S() ),
	3214 => array( 'has verified 5 happy hours' => 'has ' . $S() ),
	3211 => array( 'tracks 33 verified happy hours' => 'tracks ' . $S() ),
	3210 => array( 'tracks 3 verified happy hours' => 'tracks ' . $S() ),
	3209 => array( 'tracks 5 verified happy hours' => 'tracks ' . $S() ),
);
$total = 0; $problems = 0;
foreach ( $map as $id => $pairs ) {
	$c   = get_post_field( 'post_content', $id );
	$pos = strpos( $c, '<!-- wp:group {"className":"hhv-faq"' );
	if ( false === $pos ) { echo "$id: NO FAQ GROUP\n"; $problems++; continue; }
	$head = substr( $c, 0, $pos ); $tail = substr( $c, $pos );
	$sp   = strpos( $tail, '<script type="application/ld+json">' );
	$vis  = false === $sp ? $tail : substr( $tail, 0, $sp ); $code = false === $sp ? '' : substr( $tail, $sp );
	$line = array();
	foreach ( $pairs as $old => $new ) {
		$v = substr_count( $vis, $old ); $j = substr_count( $code, $old );
		$line[] = "«{$old}» visible $v, code $j";
		if ( ! $v ) { $problems++; $line[] = '   ^ NOT IN VISIBLE FAQ'; }
		$vis = str_replace( $old, $new, $vis ); $code = str_replace( $old, $new, $code );
		$total += $v + $j;
	}
	if ( 6631 === $id ) { // Mexican: drop Alebrijes from the hidden ItemList too.
		if ( preg_match( '#(<script type="application/ld\+json">)(.*?)(</script>)#s', $code, $m ) ) {
			$d = json_decode( $m[2], true );
			foreach ( $d['@graph'] as &$node ) {
				if ( 'ItemList' === ( $node['@type'] ?? '' ) ) {
					$before = count( $node['itemListElement'] );
					$node['itemListElement'] = array_values( array_filter( $node['itemListElement'], fn( $e ) => false === stripos( wp_json_encode( $e ), 'alebrije' ) ) );
					foreach ( $node['itemListElement'] as $k => &$e ) { $e['position'] = $k + 1; } unset( $e );
					$node['numberOfItems'] = count( $node['itemListElement'] );
					$line[] = "ItemList: $before -> " . $node['numberOfItems'] . ' items';
				}
			}
			unset( $node );
			$code = str_replace( $m[2], "\n" . wp_json_encode( $d, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n", $code );
		}
		$line[] = 'Alebrijes left: ' . substr_count( strtolower( $vis . $code ), 'alebrije' );
	}
	// FAQ code must still be valid JSON.
	if ( $code && preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', $code, $m ) && null === json_decode( $m[1] ) ) { $line[] = 'JSON BROKEN'; $problems++; }
	echo "$id " . get_post_field( 'post_name', $id ) . "\n  " . implode( "\n  ", $line ) . "\n";
	if ( $apply ) {
		$wpdb->update( $wpdb->posts, array( 'post_content' => $head . $vis . $code ), array( 'ID' => $id ) );
		clean_post_cache( $id );
	}
}
echo "phrases replaced: $total, problems: $problems, " . ( $apply ? 'WRITTEN' : 'DRY RUN' ) . "\n";
