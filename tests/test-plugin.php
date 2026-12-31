<?php
/**
 * Tests of settings, form test, fixes, rounds and alerts.
 *
 * @package GuardNgin
 */

$t = 'GuardNgin_Tools';

// Form test: only a complete field counts, at any depth.
same( 'test exact', true, GuardNgin_Formtest::has_word( array( 'your-name' => ' IHTEST ' ) ) );
same( 'test small letters', true, GuardNgin_Formtest::has_word( array( 'your-name' => 'ihtest' ) ) );
same( 'test deep', true, GuardNgin_Formtest::has_word( array( 'a' => array( 'b' => array( 'value' => 'IHTEST' ) ) ) ) );
same( 'test in a sentence', false, GuardNgin_Formtest::has_word( array( 'm' => 'about IHTEST please' ) ) );
same( 'test nothing', false, GuardNgin_Formtest::has_word( array() ) );
request( array( 'x' => 'IHTEST' ), array( 'x' => 'IHTEST' ) );
same( 'test without address is held', true, GuardNgin_Formtest::hold( null, array( 'subject' => 'x' ) ) );
GuardNgin_Settings::save( array( 'test_email' => 'test@example.net' ) );
same( 'test with address is sent', null, GuardNgin_Formtest::hold( null, array( 'to' => 'test@example.net', 'subject' => 'x' ) ) );
same( 'test receiver', 'test@example.net', GuardNgin_Formtest::redirect( array( 'to' => array( 'client@example.com' ), 'subject' => 'x' ) )['to'] );
request( array( 'x' => 'Anna' ), array( 'x' => 'Anna' ) );
same( 'visitor stays', array( 'to' => 'client@example.com', 'subject' => 'x' ), GuardNgin_Formtest::redirect( array( 'to' => 'client@example.com', 'subject' => 'x' ) ) );
request();

// Email log has no addresses.
GuardNgin_Maillog::add( 'failed', array( 'to' => 'Anna <anna@example.com>', 'subject' => 'Hello from anna@example.com' ), 'Could not reach <bob@example.com>' );
same( 'mail log hides addresses', false, strpos( json_encode( GuardNgin_Maillog::all() ), 'anna' ) );
for ( $i = 0; $i < 210; $i++ ) {
	GuardNgin_Maillog::add( 'sent', array( 'to' => "m$i@example.com" ) );
}
same( 'mail log is short', 200, count( GuardNgin_Maillog::all() ) );

// Settings.
$s = GuardNgin_Settings::save( array( 'schedule' => 'hourly', 'alert_email' => 'nonsense', 'auto_fix' => array( 'default-role' => 1, 'format-disk' => 1 ), 'approved_admins' => array( ' anna ', 'anna', '', 'b<b>o</b>b' ), 'ignored' => array( 'x-y', '<script>' ) ) );
same( 'settings: no schedule any more', false, isset( $s['schedule'] ) );
same( 'settings bad email', '', $s['alert_email'] );
same( 'settings keep others', 'test@example.net', $s['test_email'] );
same( 'settings only known fixes', array( 'expired-transients' => 0, 'rocket-bloat' => 0, 'default-role' => 1, 'empty-temp-files' => 0, 'webp-rule' => 0 ), $s['auto_fix'] );
update_option( GuardNgin_Settings::OPTION, array( 'auto_fix' => array( 'expired-transients' => 0, 'rocket-bloat' => 1, 'default-role' => 0, 'empty-temp-files' => 0 ) ) );
same( 'settings of an older version: the new fix is on, the others stay', array( 0, 1, 0, 0, 1 ), array_values( GuardNgin_Settings::get( 'auto_fix' ) ) );
same( 'settings saved again without touching the fixes', array( 0, 1, 0, 0, 1 ), array_values( GuardNgin_Settings::save( array( 'schedule' => 'weekly' ) )['auto_fix'] ) );
same( 'settings admins', array( 'anna', 'bob' ), $s['approved_admins'] );
same( 'settings ignored', array( 'x-y', 'script' ), $s['ignored'] );

// Alerts: only what is new, again after it was solved, and again when the email failed.
GuardNgin_Settings::save( array( 'alert_email' => 'alert@example.net', 'ignored' => array( 'c-1' ) ) );
$p = static function ( ...$ids ) use ( $t ) {
	$items = array();
	foreach ( $ids as $id ) {
		$items[] = $t::item( $id, 'ask', "title $id" );
	}
	return GuardNgin_Runner::problems( array( 'php' => array( 'items' => $items ) ) );
};
$send = static function ( $problems ) {
	$GLOBALS['mails'] = array();
	GuardNgin_Runner::alert( $problems );
	return $GLOBALS['mails'] ? preg_match_all( '~title (\S+)~', $GLOBALS['mails'][0]['body'], $m ) ? implode( ',', $m[1] ) : '?' : '';
};
same( 'alert first', 'a-1,b-1', $send( $p( 'a-1', 'b-1', 'c-1' ) ) );
same( 'alert not twice', '', $send( $p( 'a-1', 'b-1' ) ) );
same( 'alert only new', 'd-1', $send( $p( 'a-1', 'b-1', 'd-1' ) ) );
same( 'alert solved', '', $send( $p( 'b-1' ) ) );
same( 'alert back again', 'a-1', $send( $p( 'a-1', 'b-1' ) ) );
$GLOBALS['mail_ok'] = false;
$send( $p( 'a-1', 'b-1', 'e-1' ) );
$GLOBALS['mail_ok'] = true;
same( 'alert again when the email failed', 'e-1', $send( $p( 'a-1', 'b-1', 'e-1' ) ) );
GuardNgin_Settings::save( array( 'alert_email' => '' ) );
same( 'alert off', '', $send( $p( 'z-1' ) ) );

// Round: a module that stopped PHP is reported once, not tried for ever.
$GLOBALS['options'][ GuardNgin_Runner::ROUND ] = array( 'started' => time(), 'todo' => array( 'php' ), 'stage' => 'again', 'again' => array() );
$GLOBALS['options'][ GuardNgin_Job::OPTION ]   = array( 'php' => array( 'step' => 0, 'tries' => 2, 'started' => time() ) );
same( 'round goes on', true, GuardNgin_Runner::work() );
same( 'round reports it', 'php-not-finished', GuardNgin_Runner::results()['php']['items'][0]['id'] );

// History.
GuardNgin_Settings::save( array( 'auto_fix' => array(), 'ignored' => array() ) );
$GLOBALS['options'][ GuardNgin_Runner::HISTORY ] = array( array( 'time' => 1, 'problems' => array( 'gone-1' => 'gone' ) ) );
GuardNgin_Runner::finish();
$h = GuardNgin_Runner::history();
same( 'history', array( array( 'php-not-finished' ), array( 'gone' ) ), array( end( $h )['new'], end( $h )['solved'] ) );
for ( $i = 0; $i < 35; $i++ ) {
	GuardNgin_Runner::finish();
}
same( 'history is short', 30, count( GuardNgin_Runner::history() ) );

// Fix and undo.
$GLOBALS['options']['users_can_register'] = '1';
same( 'fix', true, GuardNgin_Fixes::apply( 'registration-off' )['ok'] );
same( 'fix value', '0', get_option( 'users_can_register' ) );
$key = GuardNgin_Fixes::log()[0]['key'];
same( 'undo', true, GuardNgin_Fixes::undo( $key )['ok'] );
same( 'undo value', '1', get_option( 'users_can_register' ) );
same( 'undo once', false, GuardNgin_Fixes::undo( $key )['ok'] );
GuardNgin_Fixes::apply( 'registration-off' );
$log = GuardNgin_Fixes::log();
$GLOBALS['options']['users_can_register'] = '1';
same( 'undo refuses when changed since', false, GuardNgin_Fixes::undo( end( $log )['key'] )['ok'] );
same( 'unknown fix', false, GuardNgin_Fixes::apply( 'all' )['ok'] );
