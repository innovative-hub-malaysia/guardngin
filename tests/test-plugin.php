<?php
/**
 * Tests of settings, form test, fixes and rounds.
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
$s = GuardNgin_Settings::save( array( 'schedule' => 'hourly', 'alert_email' => 'team@example.net', 'auto_fix' => array( 'default-role' => 0 ), 'approved_admins' => array( ' anna ', 'anna', '', 'b<b>o</b>b' ), 'ignored' => array( 'x-y', '<script>' ) ) );
same( 'settings: only these are stored', array( 'test_email', 'approved_admins', 'ignored', 'reasons' ), array_keys( $s ) );
same( 'settings keep others', 'test@example.net', $s['test_email'] );
same( 'settings bad email', '', GuardNgin_Settings::save( array( 'test_email' => 'nonsense' ) )['test_email'] );
GuardNgin_Settings::save( array( 'test_email' => 'test@example.net' ) );
same( 'settings admins', array( 'anna', 'bob' ), $s['approved_admins'] );
same( 'settings ignored', array( 'x-y', 'script' ), $s['ignored'] );

// Round: a module that stopped PHP is reported once, not tried for ever.
$GLOBALS['options'][ GuardNgin_Runner::ROUND ] = array( 'started' => time(), 'todo' => array( 'php' ), 'stage' => 'again', 'again' => array() );
$GLOBALS['options'][ GuardNgin_Job::OPTION ]   = array( 'php' => array( 'step' => 0, 'tries' => 2, 'started' => time() ) );
same( 'round goes on', true, GuardNgin_Runner::work() );
same( 'round reports it', 'php-not-finished-0', GuardNgin_Runner::results()['php']['items'][0]['id'] );

// History.
GuardNgin_Settings::save( array( 'ignored' => array() ) );
$GLOBALS['options'][ GuardNgin_Runner::HISTORY ] = array( array( 'time' => 1, 'problems' => array( 'gone-1' => 'gone' ) ) );
GuardNgin_Runner::finish();
$h = GuardNgin_Runner::history();
same( 'history', array( array( 'php-not-finished-0' ), array( 'gone' ) ), array( end( $h )['new'], end( $h )['solved'] ) );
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

// join 160: the class of the updates is not there when a person presses a button or a timer goes on. Whoever names it has to load it first.
$found = array();
foreach ( array_merge( glob( GUARDNGIN_DIR . 'includes/*.php' ), glob( GUARDNGIN_DIR . 'includes/checks/*.php' ), glob( GUARDNGIN_DIR . 'admin/*.php' ) ) as $file ) {
	$code = (string) file_get_contents( $file );
	if ( 0 !== strpos( basename( $file ), 'class-guardngin-update' ) && preg_match( '~^(?!\s*(?:\*|//)).*GuardNgin_Update::~m', $code ) && ! preg_match( '~(?:GuardNgin_Way_Home|self)::load\(\)|class_exists\( \'GuardNgin_Update\', false \)~', $code ) ) {
		$found[] = basename( $file );
	}
}
same( 'nobody asks the updates without loading them', array(), $found );
