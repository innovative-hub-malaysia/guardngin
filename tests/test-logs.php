<?php
/**
 * Logs of the whole website: error_log in the public folder and wp-content/debug.log. They go after 30 quiet days, and until then no
 * visitor can open them. The small server is the one of the part headers.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'headers', 'leftovers' ) as $gn_file ) {
	require_once $gn_file;
}

const LOGS = "# BEGIN GuardNgin logs\n<FilesMatch \"^(error_log|debug\\.log)$\">\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n</FilesMatch>\n# END GuardNgin logs\n";

/** A website with these logs, and the small server that follows .htaccess. */
function logs_site( $name, $run, $db = 'Left_Db' ) {
	leftover_group( "logs: $name", static function () use ( $run, $db ) {
		$GLOBALS['wpdb'] = new $db();
		$old = $GLOBALS['server'];
		root( ROOT );
		$GLOBALS['uploads'] = ABSPATH . 'wp-content/uploads-logs';
		is_dir( $GLOBALS['uploads'] ) || mkdir( $GLOBALS['uploads'], 0777, true );
		$GLOBALS['W']         = array( 'how' => 'ok', 'php' => '', 'seen' => array(), 'asked' => array(), 'first' => ROOT . "\n" );
		$GLOBALS['main_site'] = true;
		$GLOBALS['pages']     = array( 7 );
		$GLOBALS['server']    = 'website';
		$_SERVER['SERVER_SOFTWARE'] = 'Apache';
		try {
			$run();
		} finally {
			$GLOBALS['server'] = $old;
			unset( $GLOBALS['pages'] );
			wipe( $GLOBALS['uploads'] );
			array_map( 'unlink', (array) glob( ABSPATH . '.htaccess*' ) );
			is_file( ABSPATH . '.htaccess' ) && unlink( ABSPATH . '.htaccess' );
		}
	} );
}

/** What a visitor gets. */
function log_code( $name ) {
	return website( 'https://www.example.com/' . $name, array() )['code'];
}

group( 'logs: every other byte stays', static function () {
	foreach ( array( '', ROOT, 'x', "x\r\ny\r\n", "\n\n", rtrim( ROOT ) ) as $n => $text ) {
		$new = GuardNgin_Logs::with( $text, true );
		same( "there and back, $n", array( $text, true, $new, false ), array( GuardNgin_Logs::with( $new, false ), GuardNgin_Logs::has( $new ), GuardNgin_Logs::with( $new, true ), GuardNgin_Logs::has( $text ) ) );
	}
	same( 'the lines', LOGS . ROOT, GuardNgin_Logs::with( ROOT, true ) );
	$by_hand = str_replace( 'debug', 'my', LOGS ) . ROOT;
	same( 'lines that somebody changed are not ours', array( false, $by_hand ), array( GuardNgin_Logs::has( $by_hand ), GuardNgin_Logs::with( $by_hand, false ) ) );
	same( 'only these two names', array( 1, 1, 0, 0, 0 ), array_map( static function ( $f ) {
		return preg_match( '~^(error_log|debug\.log)$~', $f );
	}, array( 'error_log', 'debug.log', 'my-debug.log', 'error_log.php', 'debug-log' ) ) );
} );

logs_site( 'which ones, and when', static function () {
	foreach ( GuardNgin_Leftovers::WHOLE as $name ) {
		lay( $name, a_log( 31 ), 31 );
		same( "$name goes", array( 'good', array( $name ) ), array( state( $name ), GuardNgin_Leftovers::find() ) );
		lay( $name, a_log( 29 ), 29 );
		same( "$name stays 30 days", 0, strpos( state( $name ), 'new last line' ) );
		lay( $name, a_log( 0.1 ), 0 );
		same( "$name of today: nobody has to do anything here, Errors says it", array( 'house-files-open', 'house-files-wait' ), array_keys( left_points() ) );
		lay( $name, a_log( 31 ) . '<?php eval( 1 );', 31 );
		same( "$name with code is a sign", 0, strpos( state( $name ), 'odd ' ) );
		lay( $name, "hello\n", 31 );
		same( "$name that is no log of PHP stays", 0, strpos( state( $name ), 'unsure ' ) );
		unlink( ABSPATH . $name );
	}
	// WP_DEBUG_LOG is on: PHP writes there, and after 30 days without a line the file goes all the same.
	$ini = ini_get( 'error_log' );
	$log = 'wp-content/debug.log';
	ini_set( 'error_log', ABSPATH . $log );
	lay( $log, a_log( 31 ), 31 );
	same( 'the log in use, quiet', 'good', state( $log ) );
	lay( $log, a_log( 2 ), 2 );
	same( 'the log in use, not quiet', 0, strpos( state( $log ), 'new ' ) );
	ini_set( 'error_log', (string) $ini );
	// A link leads out of the folder.
	unlink( ABSPATH . $log );
	lay( 'elsewhere.log', a_log( 31 ), 31 );
	symlink( ABSPATH . 'elsewhere.log', ABSPATH . $log );
	same( 'a link is never one', 0, strpos( state( $log ), 'odd is a link' ) );
	unlink( ABSPATH . $log );
	// Too large for a copy: no backup has it, so nobody is asked for one.
	lay( $log, a_log( 31, str_repeat( a_log( 40 ), 20000 ) ), 31 );
	backed_up( array( 'index.php' => 'x' ) );
	$say = left_points();
	same( 'too large: it stays, and is closed', array( array( 'house-files-open', 'house-files-wait' ), 1 ), array( array_keys( $say ), preg_match( '~debug\.log \(larger than GuardNgin can copy\)~', $say['house-files-wait'] ) ) );
} );

logs_site( 'Errors does not say it twice', static function () {
	lay( 'wp-content/debug.log', a_log( 31 ), 31 );
	same( 'one point', false, isset( left_errors()['errors-debug-log'] ) );
	$place = WP_CONTENT_DIR . '/debug.log';
	unlink( $place );
	same( 'nobody takes care of a file that is not there', false, GuardNgin_Leftovers::has_debug_log() );
} );

logs_site( 'they go, and come back', static function () {
	foreach ( array( 'error_log', 'wp-content/debug.log' ) as $name ) {
		lay( $name, a_log( 31 ), 31 );
		chmod( ABSPATH . $name, 0640 );
		$time = filemtime( ABSPATH . $name );
		same( "$name: the point", array( 'house-files' ), array_keys( left_points( true ) ) );
		$r = sweep_up();
		same( "$name: gone", array( true, false, 1 ), array( $r['ok'], file_exists( ABSPATH . $name ), preg_match( '~^Deleted 1: ~', $r['message'] ) ) );
		$log = GuardNgin_Fixes::log();
		$r   = GuardNgin_Fixes::undo( end( $log )['key'] );
		clearstatcache();
		same( "$name: Undo, byte for byte", array( true, a_log( 31 ), 0640, $time ), array( $r['ok'], (string) @file_get_contents( ABSPATH . $name ), is_file( ABSPATH . $name ) ? fileperms( ABSPATH . $name ) & 0777 : 0, is_file( ABSPATH . $name ) ? filemtime( ABSPATH . $name ) : 0 ) );
		$GLOBALS['options'] = array();
		is_file( ABSPATH . $name ) && unlink( ABSPATH . $name );
	}
	// Written between the check and the night.
	$name = 'wp-content/debug.log';
	lay( $name, a_log( 31 ), 31 );
	left_points( true );
	file_put_contents( ABSPATH . $name, "one more\n", FILE_APPEND );
	clearstatcache();
	$r = sweep_up();
	same( 'somebody wrote into it: it stays', array( false, true, false ), array( $r['ok'], is_file( ABSPATH . $name ), get_option( 'guardngin_copies' ) ) );
	// Written while it is copied.
	$GLOBALS['options'] = array();
	lay( $name, a_log( 31 ), 31 );
	left_points( true );
	$sum  = hash_file( 'sha256', ABSPATH . $name );
	$was  = array( 'size' => filesize( ABSPATH . $name ), 'sum' => $sum, 'time' => 1, 'mode' => 0644 );
	file_put_contents( ABSPATH . $name, 'more', FILE_APPEND );
	clearstatcache();
	same( 'the copy of a file that grows is no copy', '', GuardNgin_Copies::save( $name, $was ) );
	$was['sum']  = hash_file( 'sha256', ABSPATH . $name );
	$was['size'] = filesize( ABSPATH . $name );
	same( 'control: of a quiet one it is', 16, strlen( GuardNgin_Copies::save( $name, $was ) ) );
} );

logs_site( 'nobody can open them', static function () {
	$name = 'wp-content/debug.log';
	lay( $name, a_log( 2 ), 2 );
	lay( 'error_log', a_log( 2 ), 2 );
	same( 'open at first', array( 200, 200 ), array( log_code( $name ), log_code( 'error_log' ) ) );
	$say = left_points();
	same( 'the point has the fix', 0, strpos( $say['house-files-open'], 'fix Visitors can read a log of PHP errors: 2' ) );
	$r = whole( 'close-logs' );
	same( 'closed, and the pages are as before', array( true, LOGS . ROOT, 403, 403, 200, 200 ), array( $r['ok'], root(), log_code( $name ), log_code( 'error_log' ), log_code( 'page/' ), log_code( 'wp-includes/version.php' ) ?: 200 ) );
	same( 'no point any more', array( 'house-files-wait' ), array_keys( left_points() ) );
	$log = GuardNgin_Fixes::log();
	$r   = GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'Undo', array( true, ROOT, 200 ), array( $r['ok'], root(), log_code( $name ) ) );
	same( 'and it does not come back by itself', 'undone', GuardNgin_Fixes::off( 'close-logs' )['why'] );
	// GuardNgin is switched off.
	root( LOGS . ROOT . "# mine\n" );
	same( 'switched off: only the own lines go', array( true, ROOT . "# mine\n" ), array( GuardNgin_Logs::leave(), root() ) );
}, 'Fake_Db' );

logs_site( 'a server that does not want the rule', static function () {
	$name = 'wp-content/debug.log';
	foreach ( array( 'off' => 'late', 'refuse' => 'refused' ) as $how => $what ) {
		$GLOBALS['options']  = array();
		$GLOBALS['W']['how'] = $how;
		lay( $name, a_log( 2 ), 2 );
		$r = whole( 'close-logs' );
		same( "$what: nothing is changed", array( false, ROOT ), array( $r['ok'], root() ) );
	}
	same( 'refused: then the hosting company is asked, with the reason', 1, preg_match( '~^ask Visitors can read a log .*This server does not allow the rule.*Ask the hosting company to refuse~', left_points()['house-files-open'] ) );
	$GLOBALS['options']  = array();
	$GLOBALS['W']['how'] = 'ok';
	$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.2';
	same( 'Nginx: the hosting company', 1, preg_match( '~^ask Visitors can read a log .*Nginx.*Ask the hosting company to refuse~', left_points()['house-files-open'] ) );
	$_SERVER['SERVER_SOFTWARE'] = 'Apache';
	// A page breaks with the rule.
	$GLOBALS['options']          = array();
	$GLOBALS['W']['how']         = 'broken';
	$r = whole( 'close-logs' );
	same( 'a page breaks: back at once', array( false, ROOT, 1 ), array( $r['ok'], root(), preg_match( '~a page did not open any more~', $r['message'] ) ) );
	$GLOBALS['W']['how'] = 'ok';
	$GLOBALS['options']  = array();
	same( 'control: without that it works', array( true, LOGS . ROOT ), array( whole( 'close-logs' )['ok'], root() ) );
}, 'Fake_Db' );

logs_site( 'killed during the change', static function () {
	lay( 'wp-content/debug.log', a_log( 2 ), 2 );
	foreach ( array( 'alone' => '', 'somebody wrote behind it' => "# mine\n" ) as $what => $more ) {
		$new = LOGS . ROOT;
		root( $new . $more );
		$GLOBALS['options']['guardngin_htaccess_open'] = array( 'time' => (int) GuardNgin_Htaccess::now() - 120, 'key' => 'x', 'file' => GuardNgin_Headers::file(), 'was' => base64_encode( ROOT ), 'sum' => md5( $new ), 'set' => array( GuardNgin_Headers::here( ROOT ), GuardNgin_Headers::here( $new ), false, true ) );
		GuardNgin_Htaccess::finish();
		same( "the next request takes it back: $what", array( ROOT . $more, false ), array( root(), get_option( 'guardngin_htaccess_open' ) ) );
	}
}, 'Fake_Db' );

logs_site( 'the rule goes when there is no log any more', static function () {
	$name = 'wp-content/debug.log';
	$old  = ini_get( 'error_log' );
	ini_set( 'error_log', '/var/log/php.log' );
	lay( $name, a_log( 2 ), 2 );
	left_points();
	whole( 'close-logs' );
	left_points( true );
	same( 'a log is there', array( false, LOGS . ROOT ), array( get_option( GuardNgin_Logs::NONE ), root() ) );
	unlink( ABSPATH . $name );
	left_points( true );
	same( 'none any more: the days begin', true, abs( get_option( GuardNgin_Logs::NONE ) - time() ) < 5 );
	GuardNgin_Logs::rest();
	same( 'not before 30 days', LOGS . ROOT, root() );
	update_option( GuardNgin_Logs::NONE, time() - 29 * DAY_IN_SECONDS );
	GuardNgin_Logs::rest();
	same( 'not after 29', LOGS . ROOT, root() );
	$past = time() - 31 * DAY_IN_SECONDS;
	update_option( GuardNgin_Logs::NONE, $past );
	left_points( true );
	same( 'the next look does not begin again', $past, (int) get_option( GuardNgin_Logs::NONE ) );
	ini_set( 'error_log', 'error_log' );
	GuardNgin_Logs::rest();
	same( 'PHP is told to write one: the rule stays', LOGS . ROOT, root() );
	ini_set( 'error_log', '/var/log/php.log' );
	lay( $name, a_log( 2 ), 2 );
	left_points( true );
	GuardNgin_Logs::rest();
	same( 'a log is there again: the days are over', array( false, LOGS . ROOT ), array( get_option( GuardNgin_Logs::NONE ), root() ) );
	unlink( ABSPATH . $name );
	update_option( GuardNgin_Logs::NONE, $past );
	GuardNgin_Logs::rest();
	same( 'after 30 days: every other byte stays', array( ROOT, false ), array( root(), get_option( GuardNgin_Logs::NONE ) ) );
	left_points( true );
	same( 'without the rule there is nothing to count', false, get_option( GuardNgin_Logs::NONE ) );
	ini_set( 'error_log', (string) $old );
} );

logs_site( 'a log of another owner', static function () {
	$name = 'wp-content/debug.log';
	lay( $name, a_log( 31 ), 31 );
	$load = file_get_contents( ABSPATH . 'wp-load.php' );
	if ( function_exists( 'posix_geteuid' ) && ! posix_geteuid() ) {
		chown( ABSPATH . $name, 1 );
	} else {
		unlink( ABSPATH . 'wp-load.php' );
		symlink( '/etc/hosts', ABSPATH . 'wp-load.php' );
	}
	root( LOGS . ROOT );
	$say = left_points();
	unlink( ABSPATH . 'wp-load.php' );
	file_put_contents( ABSPATH . 'wp-load.php', $load );
	same( 'one calm notice, and it is closed', array( array( 'house-files-owner' ), 0, 1 ), array( array_keys( $say ), strpos( $say['house-files-owner'], 'info Logs of PHP errors that GuardNgin may not delete: 1' ), substr_count( $say['house-files-owner'], 'Visitors cannot open it. There is nothing to do.' ) ) );
	same( 'control: of WordPress it goes', array( 'house-files' ), array_keys( left_points() ) );
} );
