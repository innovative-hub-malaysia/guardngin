<?php
/**
 * An old wp-content/php.ini that opens what the hosting company has closed goes by itself.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'logs' ) as $gn_file ) {
	require_once $gn_file;
}

const OLD_INI = "safe_mode = Off\ndisable_functions = NONE\nsafe_mode_gid = OFF\nopen_basedir = OFF\nexec = ON\nshell_exec = ON\n";

/** Results of a website without any sign. $more = items of the module "files". */
function old_ini_looked( $more = array(), $time = null ) {
	$all = array();
	foreach ( array( 'hacked', 'security', 'files' ) as $id ) {
		$all[ $id ] = array( 'time' => null === $time ? time() : $time, 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( $id . '-fine', 'ok', 'Fine' ) ) );
	}
	$all['files']['items'] = array_merge( $all['files']['items'], $more );
	update_option( 'guardngin_results', $all );
}

/** The point: id => status, title and detail. */
function old_ini_point() {
	clearstatcache();
	return left_words( GuardNgin_Check_Security::opened() );
}

/** A website with this file. */
function old_ini_site( $name, $run, $text = OLD_INI ) {
	logs_site( $name, static function () use ( $run, $text ) {
		GuardNgin_Runner::load( 'security' );
		$file = ABSPATH . 'wp-content/php.ini';
		lay( 'wp-content/php.ini', $text, 1700 );
		chmod( $file, 0640 );
		old_ini_looked();
		try {
			$run( $file );
		} finally {
			( is_file( $file ) || is_link( $file ) ) && unlink( $file );
		}
	} );
}

const OLD_INI_SIGN = array( 'security-php-opened' );

group( 'old ini: every line must be known', static function () {
	$i = 'GuardNgin_Old_Ini';
	foreach ( array(
		'the real one'          => array( true, OLD_INI ),
		'upper and lower case'  => array( true, "SAFE_MODE=off\r\n  Disable_Functions  =  None  \r\nEXEC = on\r\n" ),
		'only that one line'    => array( true, 'disable_functions = NONE' ),
		'empty lines, remarks'  => array( true, "; made by hand\n\n# x\ndisable_functions = NONE\n" ),
		'without that line'     => array( false, "exec = ON\nsafe_mode = Off\n" ),
		'one line of others'    => array( false, OLD_INI . "memory_limit = 256M\n" ),
		'a file for every page' => array( false, OLD_INI . "auto_prepend_file = /tmp/x.php\n" ),
		'a part'                => array( false, "[PHP]\n" . OLD_INI ),
		'it closes something'   => array( false, str_replace( 'NONE', 'exec', OLD_INI ) ),
		'a value that closes'   => array( false, str_replace( 'shell_exec = ON', 'shell_exec = Off', OLD_INI ) ),
		'a remark behind it'    => array( false, "disable_functions = NONE ; exec\n" ),
		'PHP in a remark'       => array( false, OLD_INI . "; <?php eval( 1 );\n" ),
		'bytes that are none'   => array( false, OLD_INI . "; \x00\n" ),
		'nothing'               => array( false, '' ),
		'too long'              => array( false, OLD_INI . str_repeat( "; x\n", 600 ) ),
	) as $name => $one ) {
		same( $name, $one[0], $i::fits( $one[1] ) );
	}
} );

old_ini_site( 'old ini: it goes, and comes back', static function ( $file ) {
	$time = filemtime( $file );
	$say  = old_ini_point();
	same( 'the point', array( array( 'security-php-old' ), 0 ), array( array_keys( $say ), strpos( $say['security-php-old'], 'fix An old settings file of PHP opens closed functions | wp-content/php.ini (' ) ) );
	$r = whole( 'old-php-ini' );
	same( 'gone', array( true, false, 1 ), array( $r['ok'], file_exists( $file ), substr_count( $r['message'], 'The website answers as before.' ) ) );
	$say = old_ini_point();
	same( 'a notice with both days, and no sign', array( array( 'security-php-gone' ), 1, 1, 1 ), array( array_keys( $say ), substr_count( $say['security-php-gone'], 'On ' . wp_date( 'Y-m-d' ) . ' GuardNgin deleted wp-content/php.ini, from ' . wp_date( 'Y-m-d', $time ) ), substr_count( $say['security-php-gone'], 'often comes from an old break-in. GuardNgin found no other sign of one.' ), preg_match( '~^info ~', $say['security-php-gone'] ) ) );
	$log = GuardNgin_Fixes::log();
	$r   = GuardNgin_Fixes::undo( end( $log )['key'] );
	clearstatcache();
	same( 'Undo, byte for byte', array( true, OLD_INI, 0640, $time ), array( $r['ok'], file_get_contents( $file ), fileperms( $file ) & 0777, filemtime( $file ) ) );
	same( 'after Undo it is a sign as before, and stays', array( OLD_INI_SIGN, 'undone' ), array( array_keys( old_ini_point() ), GuardNgin_Fixes::off( 'old-php-ini' )['why'] ) );
} );

old_ini_site( 'old ini: it is there again', static function ( $file ) {
	whole( 'old-php-ini' );
	same( 'control: it went', false, file_exists( $file ) );
	lay( 'wp-content/php.ini', OLD_INI, 0 );
	same( 'somebody writes it now: a sign', OLD_INI_SIGN, array_keys( old_ini_point() ) );
	unlink( $file );
	$was         = get_option( GuardNgin_Old_Ini::OPTION );
	$was['time'] = time() - 31 * DAY_IN_SECONDS;
	update_option( GuardNgin_Old_Ini::OPTION, $was );
	same( 'the notice ends with the copy', array(), old_ini_point() );
} );

old_ini_site( 'old ini: when it stays', static function ( $file ) {
	$sign = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1', 'x' );
	same( 'control: that is a sign', true, GuardNgin_Runner::is_sign( $sign ) );
	same( 'control: it would go', array( 'security-php-old' ), array_keys( old_ini_point() ) );
	old_ini_looked( array( $sign ) );
	same( 'another open sign', OLD_INI_SIGN, array_keys( old_ini_point() ) );
	$r = whole( 'old-php-ini' );
	same( 'and the night looks again too', array( false, true ), array( $r['ok'], is_file( $file ) ) );
	$GLOBALS['options'] = array();
	same( 'nobody has looked for other signs', OLD_INI_SIGN, array_keys( old_ini_point() ) );
	old_ini_looked( array(), time() - 10 * DAY_IN_SECONDS );
	same( 'not for ten days', OLD_INI_SIGN, array_keys( old_ini_point() ) );
	old_ini_looked();
	lay( 'wp-content/plugins/x/php.ini', OLD_INI, 1700 );
	same( 'a second one in another folder', OLD_INI_SIGN, array_keys( old_ini_point() ) );
	rename( ABSPATH . 'wp-content/plugins/x/php.ini', ABSPATH . 'wp-content/plugins/x/.user.ini' );
	unlink( $file );
	same( 'only in another folder', OLD_INI_SIGN, array_keys( old_ini_point() ) );
	wipe( ABSPATH . 'wp-content/plugins/x' );
	// Its own old sign does not stop it.
	lay( 'wp-content/php.ini', OLD_INI, 1700 );
	old_ini_looked( array( GuardNgin_Tools::item( 'security-php-opened', 'ask', 'Settings files of PHP that open closed functions: 1', 'x' ) ) );
	same( 'the sign that it takes away does not stop it', array( 'security-php-old' ), array_keys( old_ini_point() ) );
	// Young: somebody can be here now.
	lay( 'wp-content/php.ini', OLD_INI, 89 );
	same( 'a young file', OLD_INI_SIGN, array_keys( old_ini_point() ) );
	$r = whole( 'old-php-ini' );
	same( 'is not deleted either', array( false, true ), array( $r['ok'], is_file( $file ) ) );
	$GLOBALS['options'] = array();
	old_ini_looked();
	lay( 'wp-content/php.ini', OLD_INI, 91 );
	same( 'control: an old one goes', array( 'security-php-old' ), array_keys( old_ini_point() ) );
	// A link, and a file with a second name.
	rename( $file, ABSPATH . 'elsewhere.ini' );
	symlink( ABSPATH . 'elsewhere.ini', $file );
	same( 'a link', OLD_INI_SIGN, array_keys( old_ini_point() ) );
	$r = whole( 'old-php-ini' );
	same( 'a link is never deleted', array( false, true, OLD_INI ), array( $r['ok'], is_link( $file ), file_get_contents( ABSPATH . 'elsewhere.ini' ) ) );
	unlink( $file );
	link( ABSPATH . 'elsewhere.ini', $file );
	$GLOBALS['options'] = array();
	old_ini_looked();
	same( 'a second name', OLD_INI_SIGN, array_keys( old_ini_point() ) );
	unlink( ABSPATH . 'elsewhere.ini' );
	same( 'control: with one name it goes', array( 'security-php-old' ), array_keys( old_ini_point() ) );
} );

old_ini_site( 'old ini: one line of somebody else', static function ( $file ) {
	same( 'only reported, as today', OLD_INI_SIGN, array_keys( old_ini_point() ) );
	$r = whole( 'old-php-ini' );
	same( 'and never deleted', array( false, OLD_INI . "memory_limit = 256M\n" ), array( $r['ok'], file_get_contents( $file ) ) );
}, OLD_INI . "memory_limit = 256M\n" );

old_ini_site( 'old ini: changed after the check', static function ( $file ) {
	same( 'control: it would go', array( 'security-php-old' ), array_keys( old_ini_point() ) );
	file_put_contents( $file, "auto_prepend_file = x\n", FILE_APPEND );
	clearstatcache();
	same( 'it stays', array( false, true ), array( whole( 'old-php-ini' )['ok'], is_file( $file ) ) );
} );

old_ini_site( 'old ini: what the notice says about other signs', static function () {
	old_ini_looked( array( GuardNgin_Tools::item( 'files-x', 'info', 'GuardNgin could not look' ) + array( 'unknown' => 'try' ) ) );
	same( 'it goes all the same', true, whole( 'old-php-ini' )['ok'] );
	same( 'not everything was seen: no word about other signs', 0, substr_count( old_ini_point()['security-php-gone'], 'no other sign' ) );
} );

old_ini_site( 'old ini: the website is worse without it', static function ( $file ) {
	$server            = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url ) use ( $file ) {
		clearstatcache();
		return file_exists( $file ) ? website( $url, array() ) : array( 'code' => 500, 'headers' => array(), 'body' => '' );
	};
	$r                 = whole( 'old-php-ini' );
	$GLOBALS['server'] = $server;
	clearstatcache();
	same( 'back at once', array( false, OLD_INI, 1, false ), array( $r['ok'], (string) @file_get_contents( $file ), substr_count( $r['message'], 'does not answer as before' ), get_option( GuardNgin_Old_Ini::OPTION ) ) );
	same( 'and it is a sign as before', OLD_INI_SIGN, array_keys( old_ini_point() ) );
} );

old_ini_site( 'old ini: PHP is killed after the file went', static function ( $file ) {
	$kill = static function () use ( $file ) {
		$keep = null;
		add_filter( 'pre_update_option_guardngin_steps', $stop = static function ( $v ) use ( $file, &$keep ) {
			clearstatcache();
			if ( ! is_file( $file ) ) {
				throw new RuntimeException( 'killed' );
			}
			$keep = $v;
			return $v;
		} );
		try {
			GuardNgin_Old_Ini::delete();
		} catch ( Throwable $e ) {
			unset( $e );
		}
		remove_filter( 'pre_update_option_guardngin_steps', $stop );
		$GLOBALS['options']['guardngin_steps'] = $keep; // A killed PHP does not tidy up.
		clearstatcache();
	};
	$kill();
	same( 'gone, with a note', array( false, array( GuardNgin_Old_Ini::NAME ) ), array( is_file( $file ), array_keys( $GLOBALS['options']['guardngin_leftovers_open']['files'] ) ) );
	$GLOBALS['slept'] += GuardNgin_Htaccess::WAIT + GuardNgin_Steps::GAP;
	GuardNgin_Rules::finish();
	clearstatcache();
	same( 'the next visitor puts it back', array( OLD_INI, false ), array( (string) @file_get_contents( $file ), get_option( GuardNgin_Leftovers::OPEN ) ) );
	delete_option( 'guardngin_steps' );
	$kill();
	$r = GuardNgin_Old_Ini::delete();
	same( 'or the night goes on, with the copy, Undo and the notice', array( true, array( GuardNgin_Old_Ini::NAME ), array( 'security-php-gone' ) ), array( $r['ok'], array_keys( $r['old']['files'] ), array_keys( old_ini_point() ) ) );
} );
