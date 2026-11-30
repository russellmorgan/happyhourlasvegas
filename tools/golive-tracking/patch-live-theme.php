<?php
/**
 * Tracking go-live: adds the stats tags to LIVE's own theme files (live runs 0.2.11, so staging's newer files can't be
 * copied over). Exact text replacements, each must match exactly once. Plain PHP (no WordPress):
 *   php patch-live-theme.php <theme dir>            dry run: says if every edit fits, changes nothing
 *   php patch-live-theme.php <theme dir> write      makes the edits (run.sh backs the theme up first)
 * Ends with "PATCH OK" or "PATCH FAILED".
 */
$dir   = rtrim( $argv[1] ?? '', '/' );
$write = 'write' === ( $argv[2] ?? '' );
$edits = array(
	'inc/venue.php' => array(
		array( '\'<a class="hhv-card%s%s" href="%s">%s%s<span class="hhv-card__title">%s</span>%s%s</a>\',', '\'<a class="hhv-card%s%s" href="%s" data-hhv-card="%d">%s%s<span class="hhv-card__title">%s</span>%s%s</a>\', // data-hhv-card: listing stats (inc/tracking.php)' ),
		array( "\t\tesc_url( \$v['url'] ),\n\t\thhv_img(", "\t\tesc_url( \$v['url'] ),\n\t\t(int) \$v['id'],\n\t\thhv_img(" ),
	),
	'blocks/venue-hero/render.php' => array(
		array( "\$link     = fn( \$url, \$text, \$ext = false ) => sprintf( '<a href=\"%s\"%s>%s</a>', esc_url( \$url ), \$ext ? ' target=\"_blank\" rel=\"noopener\"' : '', esc_html( \$text ) );", "\$link     = fn( \$url, \$text, \$ext = false, \$type = '' ) => sprintf( '<a href=\"%s\"%s%s>%s</a>', esc_url( \$url ), \$ext ? ' target=\"_blank\" rel=\"noopener\"' : '', \$type ? ' data-hhv-link=\"' . esc_attr( \$type ) . '\"' : '', esc_html( \$text ) );" ),
		array( "hhv_phone_label( \$v['phone'] ) ) : '',", "hhv_phone_label( \$v['phone'] ), false, 'phone' ) : ''," ),
		array( "\$link( \$v['website'], hhv_url_host( \$v['website'] ), true ) : '',", "\$link( \$v['website'], hhv_url_host( \$v['website'] ), true, 'website' ) : ''," ),
		array( "\$link( hhv_maps_url( \$v ), \$v['street'], true ) : '',", "\$link( hhv_maps_url( \$v ), \$v['street'], true, 'directions' ) : ''," ),
		array( "<section <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-vhero' ) ); ?>>", "<section <?php echo get_block_wrapper_attributes( array( 'class' => 'hhv-vhero' ) ); ?> data-hhv-listing=\"<?php echo (int) \$v['id']; ?>\">" ),
	),
);
$ok = true;
foreach ( $edits as $file => $list ) {
	$path = "$dir/$file";
	$src  = @file_get_contents( $path );
	if ( false === $src ) { echo "MISSING $file\n"; $ok = false; continue; }
	foreach ( $list as $i => $e ) {
		$n = substr_count( $src, $e[0] );
		$done = substr_count( $src, $e[1] );
		if ( 1 === $n ) { $src = str_replace( $e[0], $e[1], $src ); echo "fits  $file edit " . ( $i + 1 ) . "\n"; }
		elseif ( 0 === $n && $done ) { echo "done  $file edit " . ( $i + 1 ) . " (already there)\n"; }
		else { echo "NO    $file edit " . ( $i + 1 ) . " (found $n times)\n"; $ok = false; }
	}
	if ( $ok && $write ) { file_put_contents( $path, $src ); }
}
echo $ok ? ( $write ? "PATCH OK (written)\n" : "PATCH OK (dry run, nothing changed)\n" ) : "PATCH FAILED\n";
