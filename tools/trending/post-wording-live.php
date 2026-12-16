<?php
// Weekly post 9102: swap the changed lines (old -> new wording, Dec 15 night). Each old line must appear exactly once.
global $wpdb;
$pairs = json_decode( file_get_contents( getenv( 'HOME' ) . '/hhv-trending/post-2026-12-15-wording.json' ), true );
$c = get_post( 9102 )->post_content;
foreach ( $pairs as $p ) { $n = substr_count( $c, $p[0] ); if ( 1 !== $n ) { echo "STOP: line found $n times: " . substr( $p[0], 0, 80 ) . "\n"; return; } $c = str_replace( $p[0], $p[1], $c ); }
$wpdb->update( $wpdb->posts, array( 'post_content' => $c, 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', 1 ) ), array( 'ID' => 9102 ) );
clean_post_cache( 9102 );
echo 'post 9102 updated: ' . count( $pairs ) . " lines\n";
