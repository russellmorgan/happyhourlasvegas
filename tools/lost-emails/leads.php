<?php
// Read-only: full text of bounced FORM messages (people writing in). Output TSV: file, date, site, subject, text (first 700 chars).
$want = '/New message from|Ninja Forms Submission|New contact form|Popup subscriber|New User Registration|Account has been updated/i';
$dec  = fn( $s ) => @iconv_mime_decode( $s, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8' ) ?: $s;
foreach ( array_merge( glob( getenv( 'HOME' ) . '/mail/new/*' ), glob( getenv( 'HOME' ) . '/mail/cur/*' ) ) as $f ) {
	$raw = file_get_contents( $f );
	$pos = strpos( $raw, '------ This is a copy' );
	if ( false === $pos ) { $pos = stripos( $raw, 'Content-Type: message/rfc822' ); }
	if ( false === $pos ) { $pos = stripos( $raw, 'Content-Type: text/rfc822-headers' ); }
	if ( false === $pos ) { continue; }
	$orig = substr( $raw, $pos );
	$orig = substr( $orig, strpos( $orig, "\n\n" ) + 2 );
	$split = strpos( $orig, "\n\n" );
	$h = substr( $orig, 0, $split ); $body = substr( $orig, $split + 2 );
	$get = fn( $n ) => preg_match( '/^' . $n . ':[ \t]*(.*(?:\n[ \t].*)*)/mi', $h, $m ) ? trim( preg_replace( '/\n[ \t]+/', ' ', $m[1] ) ) : '';
	$subj = $dec( $get( 'Subject' ) );
	if ( ! preg_match( $want, $subj ) ) { continue; }
	// MIME: take the text/plain part if any, else the html part; decode.
	if ( preg_match( '/boundary="?([^";\n]+)"?/i', $h, $b ) ) {
		$parts = explode( '--' . $b[1], $body ); $pick = '';
		foreach ( $parts as $p ) { if ( stripos( $p, 'text/plain' ) !== false ) { $pick = $p; break; } if ( ! $pick && stripos( $p, 'text/html' ) !== false ) { $pick = $p; } }
		$ph = substr( $pick, 0, (int) strpos( $pick, "\n\n" ) ); $body = substr( $pick, (int) strpos( $pick, "\n\n" ) + 2 ); $enc = $ph;
	} else { $enc = $h; }
	if ( preg_match( '/Content-Transfer-Encoding:\s*quoted-printable/i', $enc ) ) { $body = quoted_printable_decode( $body ); }
	if ( preg_match( '/Content-Transfer-Encoding:\s*base64/i', $enc ) ) { $body = base64_decode( preg_replace( '/\s+/', '', $body ) ); }
	$text = trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( preg_replace( '/<(br|\/p|\/tr|\/div)[^>]*>/i', ' | ', $body ) ) ) ) );
	$site = preg_match( '/i1gmedia/i', $get( 'From' ) . $get( 'To' ) . $get( 'X-PHP-Script' ) ) ? 'i1gmedia.com' : 'happyhourvegas.com';
	echo implode( "\t", array( basename( $f ), date( 'Y-m-d H:i', strtotime( $get( 'Date' ) ) ), $site, str_replace( "\t", ' ', $subj ), str_replace( "\t", ' ', substr( $text, 0, 700 ) ) ) ) . "\n";
}
