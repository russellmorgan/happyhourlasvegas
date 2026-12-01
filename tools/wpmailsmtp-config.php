<?php
// WP Mail SMTP settings (Andrew 2026-12-01). HHV_MAILER=gmail|mail. Never touches client_id / client_secret / tokens.
$mailer = getenv( 'HHV_MAILER' ) ?: 'gmail';
$o = (array) get_option( 'wp_mail_smtp', array() );
$o['mail'] = array_merge( (array) ( $o['mail'] ?? array() ), array(
	'mailer' => $mailer, 'from_email' => 'happy@happyhourvegas.com', 'from_name' => 'Happy Hour Vegas',
	'from_email_force' => true, 'from_name_force' => true,
) );
update_option( 'wp_mail_smtp', $o );
$opt = new WPMailSMTP\Options();
$ok = $mailer === $opt->get( 'mail', 'mailer' ) && 'happy@happyhourvegas.com' === $opt->get( 'mail', 'from_email' ) && 'Happy Hour Vegas' === $opt->get( 'mail', 'from_name' )
	&& $opt->get( 'mail', 'from_email_force' ) && $opt->get( 'mail', 'from_name_force' );
echo "mailer {$opt->get( 'mail', 'mailer' )} | from {$opt->get( 'mail', 'from_name' )} <{$opt->get( 'mail', 'from_email' )}> | force email " . json_encode( (bool) $opt->get( 'mail', 'from_email_force' ) ) . ' name ' . json_encode( (bool) $opt->get( 'mail', 'from_name_force' ) )
	. ' | Google client id ' . ( $opt->get( 'gmail', 'client_id' ) ? '(set)' : '(empty)' ) . "\n" . ( $ok ? 'VERIFY OK' : 'VERIFY FAILED' ) . "\n";
echo 'redirect URI shown in settings: ' . WPMailSMTP\Providers\Gmail\Auth::get_oauth_redirect_url() . "\n";
