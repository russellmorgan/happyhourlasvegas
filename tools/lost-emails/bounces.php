<?php
// Read-only: summarise bounce messages in ~/mail/new and ~/mail/cur. Output TSV: file, bounce date, reason, original date, subject, from (masked), to (masked), script.
$mask = function ( $s ) { return preg_replace_callback( '/([A-Za-z0-9._%+-]+)@([A-Za-z0-9.-]+)/', fn( $m ) => substr( $m[1], 0, 1 ) . '***@' . $m[2], $s ); };
$dec  = function ( $s ) { return function_exists( 'iconv_mime_decode' ) ? ( @iconv_mime_decode( $s, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8' ) ?: $s ) : $s; };
$files = array_merge( glob( getenv( 'HOME' ) . '/mail/new/*' ), glob( getenv( 'HOME' ) . '/mail/cur/*' ) );
foreach ( $files as $f ) {
	$raw = file_get_contents( $f );
	$hdr = function ( $block, $name ) { return preg_match( '/^' . $name . ':[ \t]*(.*(?:\r?\n[ \t].*)*)/mi', $block, $m ) ? trim( preg_replace( '/\r?\n[ \t]+/', ' ', $m[1] ) ) : ''; };
	$top  = substr( $raw, 0, strpos( $raw, "\n\n" ) ?: 2000 );
	$pos  = strpos( $raw, '------ This is a copy' );
	if ( false === $pos ) { $pos = stripos( $raw, 'Content-Type: message/rfc822' ); }
	if ( false === $pos ) { $pos = stripos( $raw, 'Content-Type: text/rfc822-headers' ); }
	$orig = false === $pos ? '' : substr( $raw, $pos, 20000 );
	$orig = preg_replace( '/^.*?\n\n/s', '', $orig, 1 ); // skip the separator / part headers
	$reason = preg_match( '/following address\(es\) failed:\s*\n\s*(\S+)\s*\n\s*(.+)/', $raw, $m ) ? $m[2] : ( preg_match( '/^Subject: (.*)$/mi', $top, $m ) ? $m[1] : '' );
	$fail   = preg_match( '/following address\(es\) failed:\s*\n\s*(\S+)/', $raw, $m ) ? $m[1] : '';
	echo implode( "\t", array_map( fn( $v ) => str_replace( array( "\t", "\n", "\r" ), ' ', $v ), array(
		basename( $f ), $hdr( $top, 'Date' ), $hdr( $top, 'Subject' ), trim( $reason ), $mask( $fail ),
		$hdr( $orig, 'Date' ), $dec( $hdr( $orig, 'Subject' ) ), $mask( $hdr( $orig, 'From' ) ), $mask( $hdr( $orig, 'To' ) ),
		$hdr( $orig, 'X-PHP-Script' ) . ' ' . $hdr( $orig, 'X-PHP-Originating-Script' ), $hdr( $orig, 'X-Mailer' ),
	) ) ) . "\n";
}
