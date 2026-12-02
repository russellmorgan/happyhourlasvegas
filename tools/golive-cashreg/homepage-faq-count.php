<?php
/** Homepage (142) FAQ: 473+ -> [hhv_count scope='site' noun=''] (5x), remove stray "s Valley. Updated weekly." (1x). HHV_APPLY=1 writes. */
if ( false === strpos( home_url(), '/staging' ) && '1' !== getenv( 'HHV_LIVE_OK' ) ) { echo "NOT STAGING: stopped\n"; return; }
global $wpdb;
$c   = get_post_field( 'post_content', 142 );
$a   = substr_count( $c, '473+' );
$b   = substr_count( $c, 'New listings are added weekly.s Valley. Updated weekly.' );
echo "473+: $a (expect 5), stray text: $b (expect 1)\n";
if ( 5 !== $a || 1 !== $b ) { echo "UNEXPECTED: stopped\n"; return; }
$n = str_replace( '473+', "[hhv_count scope='site' noun='']", $c );
$n = str_replace( 'New listings are added weekly.s Valley. Updated weekly.', 'New listings are added weekly.', $n );
preg_match_all( '#<script type="application/ld\+json">(.*?)</script>#s', $n, $m );
foreach ( $m[1] as $j ) { if ( null === json_decode( $j ) ) { echo "JSON BROKEN: stopped\n"; return; } }
echo count( $m[1] ) . " FAQ code blocks valid\n";
if ( '1' === getenv( 'HHV_APPLY' ) ) { $wpdb->update( $wpdb->posts, array( 'post_content' => $n ), array( 'ID' => 142 ) ); clean_post_cache( 142 ); echo "WRITTEN\n"; } else { echo "DRY RUN OK\n"; }
