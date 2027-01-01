<?php
/**
 * Tests: GuardNgin gives pages for visitors 256 MB of memory by itself, and goes back when that does not work.
 *
 * The pretend website reads the real files, as WordPress and PHP do it. That a real PHP follows them is proven by hand, see
 * QA-CHECKLIST.md, and for the file in mu-plugins also here, in a PHP of its own.
 *
 * @package GuardNgin
 */

raise_base(); // The parts that come first need it too.
if ( ! function_exists( 'cache_site' ) ) {
	require __DIR__ . '/test-cacherule.php';
}
if ( ! function_exists( 'memory_line' ) ) {
	require __DIR__ . '/test-memory.php';
}
if ( ! function_exists( 'wp_login_url' ) ) {
	function wp_login_url() {
		return 'https://www.example.com/wp-login.php';
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts() {
		return array();
	}
}
if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( $dir ) {
		return is_dir( $dir ) || mkdir( $dir, 0755, true );
	}
}

const RAISE_OK   = 'Pages for visitors have 256 MB of memory now. Before it was 128 MB.';
const RAISE_AIOS = "; Begin AIOWPSEC Firewall\nauto_prepend_file = '/home/x/aios-bootstrap.php'\n; End AIOWPSEC Firewall\n";
const RAISE_HOST = "; cPanel-generated php ini directives, do not edit\n[PHP]\ndisplay_errors = Off\nmemory_limit = 128M\npost_max_size = 64M\n";

/** What every website has. With it this part runs alone too. */
function raise_base() {
	$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads';
	if ( ! is_file( ABSPATH . 'wp-admin/includes/update.php' ) ) {
		is_dir( ABSPATH . 'wp-admin/includes' ) || mkdir( ABSPATH . 'wp-admin/includes', 0755, true );
		file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
	}
}

/** The settings file in the public folder. */
function raise_ini() {
	return ABSPATH . '.user.ini';
}

/** Is a change of GuardNgin there? */
function raise_there() {
	clearstatcache();
	return is_file( GuardNgin_Memory::file() ) || ( is_file( raise_ini() ) && false !== strpos( file_get_contents( raise_ini() ), 'GuardNgin' ) );
}

/** What a page for visitors has now. */
function raise_has() {
	$s = $GLOBALS['raise'];
	clearstatcache();
	if ( is_file( GuardNgin_Memory::file() ) && $s['can'] && ! $s['deaf'] && GuardNgin_Memory::TEXT === file_get_contents( GuardNgin_Memory::file() ) ) {
		return $s['gets'];
	}
	$set = is_file( raise_ini() ) ? (array) @parse_ini_string( file_get_contents( raise_ini() ), false, INI_SCANNER_NORMAL ) : array();
	return $s['ini'] && ! $s['deaf'] && isset( $set['memory_limit'] ) ? $set['memory_limit'] : $s['has'];
}

/**
 * A website.
 *
 * @param array  $set  has = memory of a page, null = it does not say it. gets = memory with the file. can = a file of WordPress may change it.
 *                     locked = nobody may. ini = name of the settings file and seconds. deaf = it follows nothing. dead = no answer about the
 *                     memory. slow = seconds for one question. bad = page that has an error with the change, code = which one. old = page
 *                     that had an error before. half = page that stops in the middle with the change.
 * @param string $text Text of .user.ini, empty = there is none.
 * @param string $log  Error log.
 */
function raise_site( $set = array(), $text = '', $log = '' ) {
	cache_site();
	wipe( WPMU_PLUGIN_DIR );
	raise_base();
	foreach ( array( '', '.user.ini', 'error_log' ) as $name ) {
		$name && is_file( ABSPATH . $name ) && unlink( ABSPATH . $name );
	}
	'' === $text || file_put_contents( raise_ini(), $text );
	'' === $log || file_put_contents( ABSPATH . 'error_log', $log );
	$GLOBALS['cron']      = array();
	$GLOBALS['main_site'] = true;
	$GLOBALS['raise']     = $set + array( 'has' => '128M', 'gets' => '256M', 'can' => true, 'locked' => false, 'ini' => array(), 'deaf' => false, 'dead' => false, 'slow' => 0, 'bad' => '', 'code' => 500, 'old' => '', 'half' => '', 'asked' => 0, 'pages' => array() );
	$good                 = array( 'version' => '8.3.1', 'post_max_size' => '128M', 'upload_max_filesize' => '128M', 'max_execution_time' => '300', 'max_input_time' => '300', 'max_input_vars' => '5000', 'display_errors' => '0', 'log_errors' => '1', 'zlib.output_compression' => '', 'modules' => array( 'imagick', 'opcache', 'igbinary', 'sodium' ), 'opcache' => '1', 'prepend' => '', 'off' => array() );
	$GLOBALS['ajax']      = static function () use ( $good ) {
		$s = &$GLOBALS['raise'];
		++$s['asked'];
		$GLOBALS['slept'] += $s['slow'];
		return $s['dead'] ? new WP_Error( 'x', 'no answer' ) : array( 'code' => 200, 'headers' => array(), 'body' => json_encode( array( 'memory_limit' => raise_has(), 'memory' => array( 'locked' => $s['locked'], 'can' => $s['can'] && ! $s['locked'], 'ini' => $s['ini'] ) ) + $good ) );
	};
	$GLOBALS['server']    = static function ( $url ) {
		$s                 = &$GLOBALS['raise'];
		$path              = (string) parse_url( $url, PHP_URL_PATH );
		$s['pages'][]      = $path;
		$GLOBALS['slept'] += $s['slow'];
		$code              = ( $s['old'] === $path ) ? 500 : ( raise_there() && $s['bad'] === $path ? $s['code'] : 200 );
		return $code ? array( 'code' => $code, 'headers' => array(), 'body' => 200 === $code && ! ( raise_there() && $s['half'] === $path ) ? '<html><body>x</body></html>' : '<html><body>x' ) : new WP_Error( 'x', 'no answer' );
	};
	raise_request();
	raise_look( 'php' );
}

/** A new request. */
function raise_request() {
	request();
	GuardNgin_Check_Php::$told = null;
	GuardNgin_Job::clock( null );
}

/** The check, and what it says: status, is it urgent?, title, details. */
function raise_look( $part = 'php:memory' ) {
	GuardNgin_Job::clear( $part );
	GuardNgin_Job::clock();
	for ( $n = 0; $n < 9 && ! GuardNgin_Runner::slice( $part ); $n++ ) {
		rested(); // lane gentle: the next request, when the answer before took long.
	}
	GuardNgin_Job::clock( null );
	return raise_point();
}

/** The point as a person sees it. */
function raise_point() {
	$is = array_column( GuardNgin_Runner::results()['php']['items'], null, 'id' );
	return isset( $is['php-memory'] ) ? array( $is['php-memory']['status'], ! empty( $is['php-memory']['now'] ), $is['php-memory']['title'], $is['php-memory']['detail'] ) : array();
}

/** The timer comes, when it was planned. */
function raise_timer() {
	$S = 'GuardNgin_Schedule';
	if ( ! isset( $GLOBALS['cron'][ $S::MEMORY ] ) ) {
		return false;
	}
	unset( $GLOBALS['cron'][ $S::MEMORY ] );
	raise_request();
	$S::more_memory();
	return true;
}

/** Some time later the timer goes on with an open line. */
function raise_later() {
	$S = 'GuardNgin_Schedule';
	if ( ! get_option( $S::FIX_OPEN ) ) {
		return false;
	}
	unset( $GLOBALS['cron'][ $S::FIX_OPEN ] );
	raise_request();
	$S::finish_fix();
	return true;
}

/** The newest line of the log, and the lines of History. */
function raise_line() {
	$log = GuardNgin_Fixes::log();
	return $log ? end( $log ) : array();
}
function raise_news( $id = 'more-memory' ) {
	return array_values( array_filter( GuardNgin_Events::all( 0, 0 ), static function ( $e ) use ( $id ) {
		return $id === $e['id'];
	} ) );
}

/** Time goes on for what GuardNgin remembers of a fix that did not work. */
function raise_wait( $seconds ) {
	foreach ( array( 'time', 'until', 'first' ) as $name ) {
		$GLOBALS['options'][ GuardNgin_Fixes::OFF ][ GuardNgin_Memory::FIX ][ $name ] -= $seconds;
	}
}

/** The same for its lines too, and the tries of the last hour are forgotten. */
function raise_night( $hours ) {
	raise_wait( $hours * HOUR_IN_SECONDS );
	$log = GuardNgin_Fixes::log();
	foreach ( $log as $n => $l ) {
		$log[ $n ]['time'] -= $hours * HOUR_IN_SECONDS;
	}
	update_option( GuardNgin_Fixes::LOG, $log );
	delete_transient( GuardNgin_Memory::TRIES );
}

/**
 * PHP is killed at the so-manieth question after the change. The files stay as they are, and the database as it was at this moment.
 *
 * @param callable $do  Work.
 * @param int      $at  Which question.
 * @param bool     $any Do the questions before the change count too?
 */
function raise_killed( $do, $at = 1, $any = false ) {
	$left  = $at;
	$state = null;
	$files = array();
	$were  = array( $GLOBALS['ajax'], $GLOBALS['server'] );
	foreach ( array( 'ajax', 'server' ) as $n => $name ) {
		$GLOBALS[ $name ] = static function ( ...$args ) use ( $were, $n, $any, &$left, &$state ) {
			if ( null === $state && ( $any || raise_there() ) && 0 === --$left ) {
				$state = array( $GLOBALS['options'], $GLOBALS['cron'] );
			}
			if ( null !== $state ) {
				throw new Error( 'killed' );
			}
			return $were[ $n ]( ...$args );
		};
	}
	try {
		$do();
	} catch ( Error $e ) {
		$GLOBALS['killed'] = $e->getMessage();
	}
	list( $GLOBALS['ajax'], $GLOBALS['server'] ) = $were;
	same( 'killed: PHP was really killed', true, null !== $state );
	list( $GLOBALS['options'], $GLOBALS['cron'] ) = $state;
	unset( $GLOBALS['options']['_transient_' . GuardNgin_Check_Php::TOKEN], $files );
	raise_request();
}

group( 'raise: the file in mu-plugins, in a PHP of its own', static function () {
	if ( ! function_exists( 'shell_exec' ) ) {
		return;
	}
	$file = sys_get_temp_dir() . '/guardngin-raise-' . getmypid() . '.php';
	file_put_contents( $file, '<?php define( "ABSPATH", "/" ); eval( "?>" . ' . var_export( GuardNgin_Memory::TEXT, true ) . ' ); echo "HAS:", ini_get( "memory_limit" );' );
	$run = static function ( $has, $more = '' ) use ( $file ) {
		return trim( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 -d error_reporting=-1 -d ' . escapeshellarg( "memory_limit=$has" ) . " $more " . escapeshellarg( $file ) . ' 2>&1' ) );
	};
	foreach ( array( '64M' => '256M', '128M' => '256M', '131072K' => '256M', '134217728' => '256M', '0.1G' => '', '256M' => '256M', '268435456' => '268435456', '512M' => '512M', '524288K' => '524288K', '1G' => '1G', '-1' => '-1' ) as $has => $want ) {
		'' === $want || same( "the file: $has", "HAS:$want", $run( $has ) );
	}
	same( 'the file: ini_set is switched off', 'HAS:128M', $run( '128M', '-d disable_functions=ini_set' ) );
	if ( PHP_VERSION_ID >= 80500 ) {
		same( 'the file: the server allows less, and nobody gets a warning', 1, preg_match( '~^HAS:(?:128M|200M|209715200)$~', $run( '128M', '-d max_memory_limit=200M' ) ) );
	}
	unlink( $file );
	same( 'the file: no name of a plugin, so WordPress shows its own', 0, preg_match( '~Plugin Name|Author|Version:~', GuardNgin_Memory::TEXT ) );
} );

group( 'raise: every check that it asks is loaded before', static function () {
	// All tests together have every class, and a request of the timer does not.
	$bad = array();
	foreach ( explode( ' function ', file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-memory.php' ) ) as $one ) {
		if ( preg_match( '~^(\w+)~', $one, $m ) && preg_match_all( '~GuardNgin_Check_(\w+)::~', preg_replace( '~/\*.*?\*/~s', '', $one ), $all ) ) {
			foreach ( array_unique( $all[1] ) as $check ) {
				strpos( $one, "GuardNgin_Runner::load( '" . strtolower( $check ) . "' )" ) || $bad[] = $m[1] . ': ' . $check;
			}
		}
	}
	same( 'loaded: each check', array(), $bad );
} );

group( 'raise: the first way', static function () {
	$S = 'GuardNgin_Schedule';
	$F = 'GuardNgin_Fixes';
	$M = 'GuardNgin_Memory';
	raise_site();
	$is = raise_point();
	same( 'first: too low, and nobody has to do anything', array( 'fix', false, 'PHP memory is too low: 128 MB', true ), array( $is[0], $is[1], $is[2], false !== strpos( $is[3], 'GuardNgin raises it by itself and tests the website.' ) ) );
	same( 'first: it comes at once, in a request of its own', true, isset( $GLOBALS['cron'][ $S::MEMORY ] ) && $GLOBALS['cron'][ $S::MEMORY ] <= time() );
	$GLOBALS['raise']['pages'] = array();
	raise_timer();
	same( 'first: the file is there, word for word, and every page has it', array( $M::TEXT, '256M' ), array( file_get_contents( $M::file() ), raise_has() ) );
	same( 'first: nothing else was made', array( '.', '..', $M::NAME ), scandir( WPMU_PLUGIN_DIR ) );
	same( 'first: the pages before and after, as a visitor gets them', array( true, 2, 2 ), array( count( $GLOBALS['raise']['pages'] ) <= 6, count( array_keys( $GLOBALS['raise']['pages'], '/', true ) ), count( array_keys( $GLOBALS['raise']['pages'], '/wp-login.php', true ) ) ) );
	$line = raise_line();
	same( 'first: the line, and what Undo needs', array( true, 'automatic', RAISE_OK, array( 'way' => 'file', 'was' => '128M' ), false, false ), array( $line['ok'], $line['by'], $line['message'], $line['new'], isset( $line['open'] ), isset( $line['waits'] ) ) );
	same( 'first: one line in History', array( 1, 'info', RAISE_OK ), array( count( raise_news() ), raise_news()[0]['status'], isset( raise_news()[0]['data']['message'] ) ? raise_news()[0]['data']['message'] : raise_news()[0]['message'] ) );
	same( 'first: nothing stays open', array( false, null, array() ), array( get_option( $S::FIX_OPEN ), $F::off( $M::FIX ), array_intersect_key( $GLOBALS['cron'], array( $S::FIX_OPEN => 1, $S::MEMORY => 1 ) ) ) );
	same( 'first: the point knows it at once, before the next check', array( 'ok', false, 'PHP memory', 'Now it has 256 MB.' ), raise_point() );
	same( 'first: and the next check says the same', array( 'ok', array() ), array( raise_look()[0], array_intersect_key( $GLOBALS['cron'], array( $S::MEMORY => 1 ) ) ) );
	$asked = $GLOBALS['raise']['asked'];
	$GLOBALS['cron'][ $S::MEMORY ] = time();
	raise_timer();
	same( 'first: the timer once more asks nothing and changes nothing', array( $asked, 1 ), array( $GLOBALS['raise']['asked'], count( $F::log() ) ) );
	same( 'first: a second click says so', array( false, true ), array( $F::apply( $M::FIX, 'anna' )['ok'], $M::is_in() ) );

	// Undo.
	raise_site();
	raise_timer();
	$r = $F::undo( raise_line()['key'] );
	same( 'undo: the file goes, and the folder is empty', array( true, array( '.', '..' ), '128M' ), array( $r['ok'], scandir( WPMU_PLUGIN_DIR ), raise_has() ) );
	$is = raise_point();
	same( 'undo: the point is there at once, and a person decides', array( 'ask', 1, 1 ), array( $is[0], preg_match( '~^Somebody took this fix back on .*, so GuardNgin does not do it again by itself\.~', $is[3] ), preg_match( '~ Ask the hosting company to raise memory_limit to 256M, for the PHP version the website uses\.~', $is[3] ) ) );
	$is = raise_look();
	same( 'undo: GuardNgin does not plan it again', array( 'ask', false ), array( $is[0], isset( $GLOBALS['cron'][ $S::MEMORY ] ) ) );
	$GLOBALS['cron'][ $S::MEMORY ] = time();
	raise_timer();
	same( 'undo: also not when the timer comes', false, raise_there() );
	set_transient( $M::TRIES, 1, HOUR_IN_SECONDS );
	$GLOBALS['cron'][ $S::MEMORY ] = time();
	raise_timer();
	same( 'undo: also not when a try before it is still counted', false, raise_there() );
	delete_transient( $M::TRIES );
	same( 'undo: a person can press the button', array( true, true, null ), array( $F::apply( $M::FIX, 'anna' )['ok'], raise_there(), $F::off( $M::FIX ) ) );

	// Somebody deletes the file.
	raise_site();
	raise_timer();
	unlink( $M::file() );
	raise_request();
	same( 'deleted by somebody: it is done again', array( 'fix', true ), array( raise_look()[0], raise_timer() && raise_there() ) );
	same( 'deleted by somebody: without one more line in History, and the first line keeps its Undo', array( 1, true ), array( count( raise_news() ), $F::undo( $F::log()[0]['key'] )['ok'] && ! raise_there() ) );
} );

group( 'raise: it was full already', static function () {
	raise_site( array(), '', memory_line( 900 ) );
	$is = raise_point();
	same( 'full: GuardNgin is about to do it, so nobody is called', array( 'fix', false, 'PHP memory was full, and it is too low: 128 MB' ), array_slice( $is, 0, 3 ) );
	raise_timer();
	same( 'full: raised: a quiet line', array( 'info', false, 'PHP memory was full at 128 MB, and there is more now' ), array_slice( raise_point(), 0, 3 ) );
	// It did not work: now somebody is needed.
	raise_site( array( 'deaf' => true ), '', memory_line( 900 ) );
	raise_timer();
	$is = raise_point();
	same( 'full: it did not work: somebody is needed now', array( 'ask', true, 1, 1 ), array( $is[0], $is[1], preg_match( '~It did not work: A page for visitors still has 128 MB with it\. Everything is as before\.~', $is[3] ), preg_match( '~Ask the hosting company to raise memory_limit to 256M~', $is[3] ) ) );
	same( 'full: not even the next check calls it done', array( 'ask', true ), array_slice( raise_look(), 0, 2 ) );
	// The website died in every request before, also in the one of GuardNgin.
	raise_site( array( 'dead' => true ), '', memory_line( 900 ) );
	$real            = $GLOBALS['ajax'];
	$GLOBALS['ajax'] = static function ( ...$args ) use ( $real ) {
		$GLOBALS['raise']['dead'] = ! raise_there();
		return $real( ...$args );
	};
	$GLOBALS['cron'][ GuardNgin_Schedule::MEMORY ] = time();
	$GLOBALS['raise']['old']                       = '/';
	raise_timer();
	same( 'full: the log says what it had, and a page that was broken before is no reason to go back', array( true, RAISE_OK ), array( raise_there(), raise_line()['message'] ) );
} );

group( 'raise: it does not work', static function () {
	$F  = 'GuardNgin_Fixes';
	$S  = 'GuardNgin_Schedule';
	$id = GuardNgin_Memory::FIX;
	$go = static function ( $set, $text = '' ) use ( $F, $id ) {
		raise_site( $set, $text );
		$GLOBALS['cron'][ GuardNgin_Schedule::MEMORY ] = time();
		raise_timer();
		$off  = $F::off( $id );
		$days = $off ? ( $off['until'] ? (int) round( ( $off['until'] - time() ) / HOUR_IN_SECONDS ) : 0 ) : null;
		$line = raise_line();
		return array( raise_there(), $line ? $line['ok'] : null, $line ? $line['message'] : '', $days );
	};
	$back = ' Everything is as before.';
	same( 'no: the server does not follow: again after 6 days', array( false, false, 'A page for visitors still has 128 MB with it.' . $back, 144 ), $go( array( 'deaf' => true ) ) );
	same( 'no: a page has an error: never again by itself', array( false, false, 'This page had an error with it: https://www.example.com/.' . $back, 0 ), $go( array( 'bad' => '/' ) ) );
	same( 'no: the login has an error', array( false, false, 'This page had an error with it: https://www.example.com/wp-login.php.' . $back, 0 ), $go( array( 'bad' => '/wp-login.php' ) ) );
	same( 'no: a page stops in the middle', array( false, false, 'This page had an error with it: https://www.example.com/.' . $back, 0 ), $go( array( 'half' => '/' ) ) );
	same( 'no: no clear answer: the next night', array( false, false, 'The website gave no clear answer.' . $back, 6 ), $go( array( 'bad' => '/', 'code' => 0 ) ) );
	same( 'no: nothing stays open', array( false, 1 ), array( get_option( $S::FIX_OPEN ), count( raise_news() ) ) );
	same( 'no: nobody is called in the first week', array( 'fix', 1 ), array( raise_point()[0], preg_match( '~ It tries again every night\. ~', raise_point()[3] ) ) );
	// And soon once more, because that was no answer.
	same( 'no: again in 10 minutes', true, abs( $GLOBALS['cron'][ $S::MEMORY ] - time() - 600 ) < 5 );
	raise_timer();
	same( 'no: and once more, with one line in History', array( true, 1 ), array( isset( $GLOBALS['cron'][ $S::MEMORY ] ), count( raise_news() ) ) );
	raise_timer();
	same( 'no: after three times only the next night', false, isset( $GLOBALS['cron'][ $S::MEMORY ] ) );
	$n = count( $F::log() );
	$GLOBALS['cron'][ $S::MEMORY ] = time();
	raise_timer();
	same( 'no: not in between', $n, count( $F::log() ) );
	$GLOBALS['raise']['bad'] = '';
	raise_wait( 7 * HOUR_IN_SECONDS );
	raise_look();
	same( 'no: then it comes again, and works', array( true, true, null ), array( raise_timer(), raise_there(), $F::off( $id ) ) );

	// Nothing is tried where it cannot work.
	same( 'never: the hosting company has locked it', array( false, null, '', null ), $go( array( 'locked' => true ) ) );
	$is = raise_look( 'php' );
	same( 'never: the point says so', array( 'ask', 1, 1 ), array( $is[0], preg_match( '~The hosting company has locked this value, so GuardNgin cannot raise it\. Ask the hosting company to raise memory_limit to 256M~', $is[3] ), preg_match( '~needs 256 MB~', $is[3] ) ) );
	same( 'never: also in the night, from what it knew', array( 'ask', false ), array( raise_look()[0], isset( $GLOBALS['cron'][ $S::MEMORY ] ) ) );
	$r = $F::apply( $id, 'anna' );
	same( 'never: a person who tries it reads why', array( false, 'The hosting company has locked this value, so no website can change it itself.' . $back, false ), array( $r['ok'], $r['message'], raise_there() ) );
	same( 'never: enough', array( false, null, '', null ), $go( array( 'has' => '256M' ) ) );
	same( 'never: no limit', array( false, null, '', null ), $go( array( 'has' => '-1' ) ) );
	same( 'never: nobody knows the value', array( false, false, 'The website did not say how much memory a page has, so nothing was changed.', 6 ), $go( array( 'dead' => true ) ) );
	same( 'never: PHP does not let a website change it, and reads no file', array( false, false, 'PHP does not let a website change this value here.' . $back, 0 ), $go( array( 'can' => false ) ) );
	raise_site();
	$GLOBALS['stub_db_fails'] = null;
	raise_request();

	// More, but not all of it: an upper limit of the server.
	same( 'some: the server gives only a part of it, and that stays', array( true, true, 'Pages for visitors have 200 MB of memory now. Before it was 128 MB. The server does not give them more.', null ), $go( array( 'gets' => '200M' ) ) );
	$is = raise_look( 'php' );
	same( 'some: then the hosting company is asked', array( 'ask', 1, false ), array( $is[0], preg_match( '~GuardNgin has raised it, and the server does not give a page more\. Ask the hosting company~', $is[3] ), isset( $GLOBALS['cron'][ $S::MEMORY ] ) ) );
} );

group( 'raise: the website never answers its own requests', static function () {
	$F    = 'GuardNgin_Fixes';
	$S    = 'GuardNgin_Schedule';
	$id   = GuardNgin_Memory::FIX;
	$says = 'The website did not say how much memory a page has with it. Everything is as before.';
	// One night: so often it was written and taken away, and after how many hours it is tried again.
	$night = static function () use ( $F, $S, $id ) {
		$was = count( $F::log() );
		GuardNgin_Memory::plan(); // As the point does it.
		for ( $n = 0; $n < 9 && raise_timer(); $n++ );
		$off = $F::off( $id );
		return array( count( $F::log() ) - $was, $off ? (int) round( ( $off['until'] - time() ) / HOUR_IN_SECONDS ) : 0, raise_line()['message'], raise_there() );
	};
	raise_site( array( 'dead' => true ) );
	$here                   = GuardNgin_Memory::$here;
	GuardNgin_Memory::$here = '128M'; // The request of the timer knows what it has.
	same( 'the first night: three times', array( 3, 6, $says, false ), $night() );
	raise_night( 24 );
	same( 'the second night, the same answer: once, and then after a week', array( 1, 168, $says, false ), $night() );
	foreach ( array( 24, 24, 24, 24, 24 ) as $hours ) {
		raise_night( $hours );
		same( 'the nights after it: nothing is written', 0, $night()[0] );
	}
	raise_night( 50 );
	same( 'after the week: once', array( 1, 168, $says, false ), $night() );
	same( 'all that is one line in History', 1, count( raise_news() ) );
	raise_night( 170 );
	$GLOBALS['raise']['dead'] = false;
	$night();
	same( 'and when the website answers, it works', array( true, RAISE_OK ), array( raise_there(), raise_line()['message'] ) );
	// Another answer in the second night is no reason to wait.
	raise_site( array( 'dead' => true ) );
	$night();
	raise_night( 24 );
	$GLOBALS['raise'] = array( 'dead' => false, 'bad' => '/', 'code' => 0 ) + $GLOBALS['raise'];
	same( 'another answer: three times, and again in the next night', array( 3, 6, 'The website gave no clear answer. Everything is as before.', false ), $night() );
	GuardNgin_Memory::$here = $here;
} );

group( 'raise: a file with this name that is not ours', static function () {
	$file = GuardNgin_Memory::file();
	foreach ( array( '<?php // Somebody else.', GuardNgin_Memory::TEXT . "\n// more", '' ) as $text ) {
		raise_site();
		mkdir( WPMU_PLUGIN_DIR );
		file_put_contents( $file, $text );
		raise_timer();
		same( 'foreign: it stays, with ' . strlen( $text ) . ' bytes', array( $text, false, 1 ), array( file_get_contents( $file ), raise_line()['ok'], preg_match( '~^In the folder mu-plugins is a file with the name guardngin-memory\.php, and it is not the one of GuardNgin\.~', raise_line()['message'] ) ) );
		same( 'foreign: also when GuardNgin leaves', array( array(), $text ), array( GuardNgin_Memory::out(), file_get_contents( $file ) ) );
	}
	// It comes right after the change.
	raise_site();
	raise_timer();
	file_put_contents( $file, GuardNgin_Memory::TEXT . '// more' );
	same( 'foreign: Undo does not delete what somebody has changed', array( true, true ), array( GuardNgin_Fixes::undo( raise_line()['key'] )['ok'], is_file( $file ) ) );
} );

group( 'raise: the second way', static function () {
	$S   = 'GuardNgin_Schedule';
	$F   = 'GuardNgin_Fixes';
	$M   = 'GuardNgin_Memory';
	$ini = array( '.user.ini', 300 );
	$old = static function ( $seconds ) {
		$log                             = get_option( GuardNgin_Fixes::LOG );
		$log[ count( $log ) - 1 ]['new']['time'] -= $seconds;
		update_option( GuardNgin_Fixes::LOG, $log );
	};
	foreach ( array(
		'there is no file'             => '',
		'of All-In-One Security'       => RAISE_AIOS,
		'of the hosting company'       => RAISE_HOST,
		'of both'                      => RAISE_AIOS . RAISE_HOST,
		'without an end of its line'   => 'memory_limit = 128M',
		'Windows'                      => "memory_limit = 128M\r\n",
	) as $what => $text ) {
		raise_site( array( 'can' => false, 'ini' => $ini ), $text );
		raise_timer();
		$is = (string) file_get_contents( raise_ini() );
		same( "second, $what: its lines at the end, and the rest stays", array( true, $text, false ), array( $M::LINES === substr( $is, -strlen( $M::LINES ) ), substr( $is, 0, strlen( $text ) ), is_dir( WPMU_PLUGIN_DIR ) ) );
		$line = raise_line();
		same( "second, $what: the server follows later, so it waits", array( 0, true, true, 0 ), array( $line['open'], $line['waits'], abs( $GLOBALS['cron'][ $S::FIX_OPEN ] - time() - 360 ) < 5, count( raise_news() ) ) );
		$is = raise_look();
		same( "second, $what: the point says that it is at work", array( false, 1, false ), array( $is[1], preg_match( '~^(?:GuardNgin is still testing this\. |Now it has 256 MB\.)~', $is[3] ), isset( $GLOBALS['cron'][ $S::MEMORY ] ) ) );
		raise_later();
		same( "second, $what: too early: it waits on", array( 0, true ), array( raise_line()['open'], isset( $GLOBALS['cron'][ $S::FIX_OPEN ] ) ) );
		$old( 400 );
		raise_later();
		$line = raise_line();
		same( "second, $what: tested, and nobody says that PHP was stopped", array( true, RAISE_OK, false, array( 'way' => 'ini', 'was' => '128M' ), 1, false ), array( $line['ok'], $line['message'], isset( $line['waits'] ), $line['new'], count( raise_news() ), get_option( $S::FIX_OPEN ) ) );
		same( "second, $what: fine", 'ok', raise_point()[0] );
		same( "second, $what: Undo gives back exactly the file from before", array( true, '' === $text ? false : $text, false ), array( $F::undo( raise_line()['key'] )['ok'], is_file( raise_ini() ) ? file_get_contents( raise_ini() ) : false, get_option( $M::COPY ) ) );
	}
	// Somebody writes into the file in the meantime.
	raise_site( array( 'can' => false, 'ini' => $ini ), RAISE_AIOS );
	raise_timer();
	file_put_contents( raise_ini(), file_get_contents( raise_ini() ) . "max_input_vars = 5000\n" );
	$old( 400 );
	raise_later();
	$F::undo( raise_line()['key'] );
	same( 'second: what somebody wrote in the meantime stays', RAISE_AIOS . "max_input_vars = 5000\n", file_get_contents( raise_ini() ) );
	// It changed nothing.
	raise_site( array( 'can' => false, 'ini' => $ini, 'deaf' => true ), RAISE_AIOS );
	raise_timer();
	$old( 400 );
	raise_later();
	same( 'second: it changed nothing: as before', array( RAISE_AIOS, false, 1 ), array( file_get_contents( raise_ini() ), raise_line()['ok'], preg_match( '~^A page for visitors still has 128 MB with it\.~', raise_line()['message'] ) ) );
	raise_site( array( 'can' => false, 'ini' => $ini, 'deaf' => true ) );
	raise_timer();
	$old( 400 );
	raise_later();
	same( 'second: a file that GuardNgin has made goes', false, is_file( raise_ini() ) );
	// Where its lines would not count, or nobody can say what they do.
	foreach ( array(
		'a part for one folder' => "[PATH=/home/x/shop]\nmemory_limit = 128M\n",
		'a mistake'             => "display_errors = (\n",
		'an open quote'         => "error_log = \"x\n",
		'very large'            => str_repeat( "; x\n", 6000 ),
	) as $what => $text ) {
		raise_site( array( 'can' => false, 'ini' => $ini ), $text );
		raise_timer();
		same( "second, $what: nothing is changed", array( $text, false, 'PHP does not let a website change this value here. Everything is as before.' ), array( file_get_contents( raise_ini() ), raise_line()['ok'], raise_line()['message'] ) );
	}
	// The first way is not possible, because WordPress may not write there.
	if ( ! function_exists( 'posix_geteuid' ) || posix_geteuid() ) {
		raise_site( array( 'ini' => $ini ) );
		mkdir( WPMU_PLUGIN_DIR );
		chmod( WPMU_PLUGIN_DIR, 0555 );
		raise_timer();
		chmod( WPMU_PLUGIN_DIR, 0755 );
		same( 'second: the folder is closed', array( 'ini', $M::LINES ), array( raise_line()['new']['way'], file_get_contents( raise_ini() ) ) );
		raise_site();
		mkdir( WPMU_PLUGIN_DIR );
		chmod( WPMU_PLUGIN_DIR, 0555 );
		raise_timer();
		chmod( WPMU_PLUGIN_DIR, 0755 );
		same( 'second: and this PHP reads no settings file', array( false, 'WordPress may not write into the folder mu-plugins. Everything is as before.' ), array( raise_line()['ok'], raise_line()['message'] ) );
	}
	// The name of the file is a setting of the server.
	raise_site( array( 'can' => false, 'ini' => array( 'php.user', 300 ) ) );
	raise_timer();
	same( 'second: the file has another name here', array( $M::LINES, true ), array( file_get_contents( ABSPATH . 'php.user' ), $M::is_in() ) );
	$M::out();
	same( 'second: and it goes too', false, is_file( ABSPATH . 'php.user' ) );
} );

group( 'raise: PHP is killed between two steps', static function () {
	$S   = 'GuardNgin_Schedule';
	$F   = 'GuardNgin_Fixes';
	$M   = 'GuardNgin_Memory';
	$go  = static function () {
		raise_timer();
	};
	$end = static function ( $most = 12 ) use ( $S ) {
		for ( $n = 0; $n < $most && raise_later(); $n++ );
		return $n;
	};
	for ( $at = 1; $at <= 3; $at++ ) {
		raise_site();
		raise_killed( $go, $at );
		same( "killed at question $at: the file is there, and the line is open", array( true, 0, true ), array( raise_there(), raise_line()['open'], (bool) get_option( $S::FIX_OPEN ) ) );
		same( "killed at question $at: nobody is called", false, raise_look()[1] );
		$end();
		$line = raise_line();
		same( "killed at question $at: tested later, and it says so", array( true, $F::KILLED . RAISE_OK, false, true, null ), array( $line['ok'], $line['message'], isset( $line['open'] ), raise_there(), $F::off( $M::FIX ) ) );
		same( "killed at question $at: and Undo works", array( true, false ), array( $F::undo( $line['key'] )['ok'], raise_there() ) );
	}
	// After the note, and before the file.
	foreach ( array( 'no folder yet', 'with an empty folder', 'with half a file beside it' ) as $n => $what ) {
		raise_site();
		raise_killed( $go );
		unlink( $M::file() );
		0 === $n && rmdir( WPMU_PLUGIN_DIR );
		2 === $n && file_put_contents( $M::file() . '.x.gn-tmp', '<?php' );
		$end();
		same( "killed before the file, $what: it goes on", array( true, $M::TEXT ), array( raise_line()['ok'], file_get_contents( $M::file() ) ) );
		same( "killed before the file, $what: nothing in the folder can stop a page", array( $M::NAME ), array_values( preg_grep( '~\.php$~', scandir( WPMU_PLUGIN_DIR ) ) ) );
	}
	// On the way back: the change is out, and the line is still open.
	raise_site( array( 'bad' => '/' ) );
	raise_killed( $go, 2 );
	$M::out();
	$end();
	same( 'killed on the way back: as before in the end', array( false, false ), array( raise_line()['ok'], raise_there() ) );
	// Every time.
	raise_site();
	raise_killed( $go );
	$real              = $GLOBALS['ajax'];
	$GLOBALS['ajax']   = static function () {
		throw new Error( 'killed' );
	};
	$n                 = $end();
	$GLOBALS['ajax']   = $real;
	same( 'killed every time: it is taken back, and that is the end', array( true, false, false, 1, false ), array( $n <= 2 * $F::TRIES + 1, raise_line()['ok'], raise_there(), preg_match( '~The test stopped every time\. Everything is as before\.$~', raise_line()['message'] ), get_option( $S::FIX_OPEN ) ) );
	// The second way.
	foreach ( array( 'after its lines' => true, 'before them' => false ) as $what => $there ) {
		raise_site( array( 'can' => false, 'ini' => array( '.user.ini', 300 ) ), RAISE_AIOS );
		raise_timer();
		$log = get_option( $F::LOG );
		unset( $log[0]['waits'] );
		$log[0]['new']['time'] -= 400;
		update_option( $F::LOG, $log );
		$there || file_put_contents( raise_ini(), RAISE_AIOS );
		$end();
		same( "second way, killed $what", array( $there, $there, RAISE_AIOS . ( $there ? $M::LINES : '' ) ), array( raise_line()['ok'], raise_there(), file_get_contents( raise_ini() ) ) );
	}
} );

/**
 * From now on some requests of the website break off.
 *
 * @param callable $when Gets the number of the request, and is the memory raised? Breaks it off?
 */
function raise_shaky( $when ) {
	$n = 0;
	foreach ( array( 'ajax', 'server' ) as $name ) {
		$real             = $GLOBALS[ $name ];
		$GLOBALS[ $name ] = static function ( ...$args ) use ( $real, $when, &$n ) {
			$r = $real( ...$args );
			return $when( ++$n, '128M' !== raise_has() ) ? array( 'code' => 500, 'headers' => array(), 'body' => 'There has been a critical error on this website.' ) : $r;
		};
	}
}

group( 'raise: a website that breaks off in some requests and not in others', static function () {
	$S   = 'GuardNgin_Schedule';
	$F   = 'GuardNgin_Fixes';
	$M   = 'GuardNgin_Memory';
	$ok  = array( true, RAISE_OK, true, null );
	$is  = static function () use ( $F, $M ) {
		return array( raise_line()['ok'], raise_line()['message'], raise_there(), $F::off( $M::FIX ) );
	};
	for ( $at = 0; $at < 3; $at++ ) {
		raise_site();
		raise_shaky( static function ( $n, $more ) use ( $at ) {
			return ! $more && $at === $n % 3;
		} );
		raise_timer();
		same( "every third, from $at: raised with the first try", $ok, $is() );
		raise_site();
		raise_shaky( static function ( $n ) use ( $at ) {
			return $at === $n % 3;
		} );
		raise_timer();
		same( "every third, from $at, also with more memory: raised with the first try", $ok, $is() );
	}
	// By chance, one of three.
	$bad = array();
	for ( $seed = 1; $seed <= 40; $seed++ ) {
		raise_site();
		mt_srand( $seed );
		raise_shaky( static function ( $n, $more ) {
			return ! $more && mt_rand( 1, 3 ) === 1;
		} );
		raise_timer();
		$is() === $ok || $bad[] = $seed;
	}
	mt_srand();
	same( 'by chance: raised with the first try, 40 times out of 40', array(), $bad );
	// One page needs more than it has every time, and the others do not.
	raise_site();
	raise_shaky( static function ( $n, $more ) {
		return ! $more && '/' === end( $GLOBALS['raise']['pages'] );
	} );
	raise_timer();
	same( 'always broken before, and good with more memory: raised with the first try', $ok, $is() );
	// A page that is broken with and without it, and the others are not.
	raise_site( array( 'old' => '/' ) );
	raise_timer();
	same( 'always broken: no reason to go back', $ok, $is() );
	// A page that was good once by luck, and breaks off every time after it.
	$luck = static function () {
		raise_shaky( static function ( $n, $more ) {
			$n = count( array_keys( $GLOBALS['raise']['pages'], '/', true ) );
			return '/' === end( $GLOBALS['raise']['pages'] ) && ( $more ? $n > 2 : 2 !== $n );
		} );
	};
	raise_site();
	$GLOBALS['raise']['pages'] = array( '' );
	$luck();
	raise_timer();
	same( 'luck: an error that was there before is not called worse', array( false, 'The website gave no clear answer. Everything is as before.', false ), array_slice( $is(), 0, 3 ) );
	same( 'luck: so it is tried again soon', array( true, 'failed', true ), array( isset( $GLOBALS['cron'][ $S::MEMORY ] ), $F::off( $M::FIX )['why'], $F::off( $M::FIX )['until'] > time() ) );
	raise_site( array( 'bad' => '/' ), '', memory_line( 900 ) );
	raise_timer();
	same( 'the log says that pages broke off before: not called worse either', array( false, 1, true ), array( raise_there(), preg_match( '~^The website gave no clear answer~', raise_line()['message'] ), $F::off( $M::FIX )['until'] > time() ) );
	// GuardNgin itself breaks off, before anything is changed.
	foreach ( array( 1 => 'when it asks', 2 => 'in the work', 3 => 'when it looks at a page' ) as $at => $what ) {
		raise_site();
		raise_killed( static function () {
			raise_timer();
		}, $at, true );
		same( "GuardNgin breaks off $what: it comes again in 10 minutes", array( false, true ), array( raise_there(), isset( $GLOBALS['cron'][ $S::MEMORY ] ) && abs( $GLOBALS['cron'][ $S::MEMORY ] - time() - 600 ) < 5 ) );
		raise_timer();
		same( "GuardNgin breaks off $what: and then it works", array_merge( $ok, array( false ) ), array_merge( $is(), array( isset( $GLOBALS['cron'][ $S::MEMORY ] ) ) ) );
	}
	raise_site();
	for ( $n = 0; $n < 9 && isset( $GLOBALS['cron'][ $S::MEMORY ] ); $n++ ) {
		raise_killed( static function () {
			raise_timer();
		}, 3, true );
	}
	same( 'GuardNgin breaks off every time: not for ever', $M::MOST, $n );
} );

group( 'raise: with more memory, what the website broke off is tried again', static function () {
	$S    = 'GuardNgin_Schedule';
	$F    = 'GuardNgin_Fixes';
	$line = static function ( $fix, $message, $more = array() ) {
		return $more + array( 'key' => 'k-' . $fix, 'fix' => $fix, 'time' => time() - 60, 'by' => 'automatic', 'ok' => false, 'message' => $message, 'old' => null, 'new' => null, 'undone' => false );
	};
	$off  = static function ( $why, $message ) {
		return array( 'why' => $why, 'time' => time() - 60, 'message' => $message, 'until' => 'undone' === $why ? 0 : time() + 6 * DAY_IN_SECONDS );
	};
	$no   = 'The website gave no clear answer to its own server, so nothing was changed. GuardNgin tries again later.';
	$shut = 'The page did not open for a visitor: it answers 500. Nothing was changed.';
	$rule = 'It could not be tested on the website. uploads/.htaccess is as before.';
	$old  = 'The server still gives the files out with the rule.';
	$make = static function ( $round = false ) use ( $F, $line, $off, $no, $shut, $rule, $old ) {
		raise_site();
		$GLOBALS['options'][ $F::OFF ] = array( 'hide-php' => $off( 'failed', $no ), 'privacy-page' => $off( 'failed', $shut ), 'copies-close' => $off( 'failed', $old ), 'registration-off' => $off( 'undone', '' ), 'default-role' => $off( 'undone', 'PHP stopped during this fix.' ) );
		$GLOBALS['options'][ $F::LOG ] = array( $line( 'hide-php', $no, array( 'unsure' => true ) ), $line( 'privacy-page', $shut ), $line( 'uploads-no-php', $rule, array( 'unsure' => true ) ), $line( 'copies-close', $old ), $line( 'known-files', $no, array( 'by' => 'anna' ) ) );
		$all                           = GuardNgin_Runner::results();
		$all['settings']               = array( 'time' => time(), 'items' => array( GuardNgin_Tools::item( 'settings-privacy', 'fix', 'x', 'y', 'privacy-page' ), GuardNgin_Tools::item( 'settings-role', 'fix', 'x', 'y', 'default-role' ) ) );
		$all['files']                  = array( 'time' => time(), 'items' => array( GuardNgin_Tools::item( 'files-uploads-rule', 'fix', 'x', 'y', 'uploads-no-php' ), GuardNgin_Tools::item( 'security-copies', 'fix', 'x', 'y', 'copies-close' ) ) );
		update_option( 'guardngin_results', $all );
		delete_option( GuardNgin_Runner::ROUND );
		if ( $round ) {
			update_option( GuardNgin_Runner::ROUND, array( 'started' => time(), 'kind' => 'weekly', 'todo' => array(), 'stage' => 'check', 'again' => array() ) );
			$GLOBALS['cron'][ GuardNgin_Schedule::PART ] = time() + 2 * MINUTE_IN_SECONDS;
		}
	};
	// Every message of a fix that says so, as it stands in the code.
	$all = '';
	foreach ( array( 'headers', 'includes', 'https', 'privacy', 'rules', 'tidy', 'login-keys', 'fixes', 'rights', 'output-fix' ) as $name ) {
		$all .= file_get_contents( GUARDNGIN_DIR . "includes/class-guardngin-$name.php" );
	}
	foreach ( array(
		'The website gave no clear answer to its own server, so nothing was changed.',
		'The website gave no clear answer to its own server, so everything is as before.',
		'The website answered with an error after the change.',
		'With the rule the files of the pages did not open any more',
		'The website was not as good as before with the rule.',
		'The page did not open for a visitor: it ',
		'It could not be tested on the website.',
		'PHP stopped during this fix.',
		'It stopped with an error: ',
		'The test was interrupted. ',
		'The test broke off every time.',
	) as $one ) {
		same( "again: known, and still in the code: $one", array( true, 1 ), array( false !== strpos( $all, $one ), preg_match( GuardNgin_Breaks::SAID, $one ) ) );
	}
	foreach ( array( 'This server does not follow the rule. The hosting company must set it.', 'WordPress may not write the file .htaccess. Nothing was changed.', 'The server does not follow these lines in the file .htaccess of the website. The old file is back.', 'GuardNgin found 2 pages that can be it, so it did not choose. Nothing was changed.' ) as $one ) {
		same( "again: another reason: $one", array( true, 0 ), array( false !== strpos( $all, strstr( $one, ' 2 ', true ) ? strstr( $one, ' 2 ', true ) : $one ), preg_match( GuardNgin_Breaks::SAID, $one ) ) );
	}
	$tried = static function () use ( $F ) {
		for ( $n = 0; $n < 9 && null !== $F::next(); $n++ );
		return array_column( array_slice( $F::log(), 5 ), 'fix' );
	};
	$make( true );
	$all = get_option( 'guardngin_results' );
	update_option( 'guardngin_results', array_diff_key( $all, array( 'php' => 1 ) ) );
	same( 'again: without more memory nothing is tried twice in a round', array(), $tried() );
	update_option( 'guardngin_results', $all );
	same( 'again: the round itself raises it too, and then the others', array( 'more-memory', 'privacy-page', 'uploads-no-php' ), $tried() );
	$make( true );
	raise_timer();
	same( 'again: what a person took back stays so, and what failed for another reason', array( 'copies-close', 'registration-off', 'default-role' ), array_keys( get_option( $F::OFF ) ) );
	same( 'again: in the same round, each of them once', array( 'more-memory', 'privacy-page', 'uploads-no-php' ), $tried() );
	same( 'again: the round goes on, so no other one is planned', false, isset( $GLOBALS['cron'][ $S::HOOK ] ) );
	// The round rests, because the website broke off. It can be at any place then, and the repairs come in it all the same.
	foreach ( array( 'check', 'again' ) as $stage ) {
		$make( true );
		update_option( GuardNgin_Runner::ROUND, array( 'stage' => $stage ) + get_option( GuardNgin_Runner::ROUND ) );
		$GLOBALS['cron'] = array( $S::MEMORY => time(), $S::PART => time() + $S::REST );
		raise_timer();
		same( "rest, $stage: the round goes on now, and no other one is planned", array( array( $S::PART ), true ), array( array_keys( $GLOBALS['cron'] ), $GLOBALS['cron'][ $S::PART ] <= time() ) );
		for ( $n = 0; $n < 20 && get_option( GuardNgin_Runner::ROUND ); $n++ ) {
			raise_request();
			GuardNgin_Runner::work();
		}
		same( "rest, $stage: in this round, each of them once", array( array( 'more-memory', 'privacy-page', 'uploads-no-php' ), false ), array( array_values( array_intersect( array_column( array_slice( $F::log(), 5 ), 'fix' ), array( 'more-memory', 'privacy-page', 'uploads-no-php' ) ) ), get_option( GuardNgin_Runner::ROUND ) ) );
	}
	// A round that nobody goes on with: the website broke off in it, or a person started it and closed the page.
	foreach ( array( 'weekly' => array(), 'daily' => array(), '' => array( $S::PART => time() + 30 ) ) as $kind => $cron ) {
		$make( true );
		update_option( GuardNgin_Runner::ROUND, array( 'kind' => $kind, 'stage' => 'again' ) + get_option( GuardNgin_Runner::ROUND ) );
		$GLOBALS['cron'] = $cron + array( $S::MEMORY => time(), $S::HOOK => time() + 9 * HOUR_IN_SECONDS );
		raise_timer();
		same( "no timer, '$kind': a round comes in a minute, not in the next night", array( true, true ), array( abs( $GLOBALS['cron'][ $S::HOOK ] - time() - 60 ) < 5, (bool) $S::last( 'again' ) ) );
	}
	// No round is going on.
	$make();
	raise_timer();
	same( 'again: without a round one comes in a minute', array( true, true ), array( isset( $GLOBALS['cron'][ $S::HOOK ] ) && abs( $GLOBALS['cron'][ $S::HOOK ] - time() - 60 ) < 5, (bool) $S::last( 'again' ) ) );
	$GLOBALS['cron'] = array( $S::HOOK => time() + 300 );
	$S::round_soon();
	same( 'again: one that is planned for the next minutes is enough', true, $GLOBALS['cron'][ $S::HOOK ] > time() + 200 );
	$GLOBALS['cron'] = array();
	$log             = $F::log();
	$F::more_room();
	same( 'again: only once', array( array(), $log ), array( $GLOBALS['cron'], $F::log() ) );
	// It did not work, or nothing had broken off.
	$make();
	$GLOBALS['raise']['deaf'] = true;
	raise_timer();
	same( 'again: not when the memory stays as it was', array( 6, false ), array( count( get_option( $F::OFF ) ), isset( $GLOBALS['cron'][ $S::HOOK ] ) ) );
	raise_site();
	raise_timer();
	same( 'again: nothing had broken off, so no round comes', array( true, false ), array( raise_there(), isset( $GLOBALS['cron'][ $S::HOOK ] ) ) );
} );

group( 'raise: before every check of a round, and a rest is over then', static function () {
	$S    = 'GuardNgin_Schedule';
	$M    = 'GuardNgin_Memory';
	$F    = 'GuardNgin_Fixes';
	$web  = static function ( $has, $set = array() ) use ( $M ) {
		raise_site( $set );
		delete_transient( $M::TRIES );
		$GLOBALS['cron'] = array();
		$M::$here        = $has;
		update_option( GuardNgin_Runner::ROUND, array( 'started' => time(), 'kind' => 'weekly', 'todo' => array( 'backup', 'php' ), 'stage' => 'check', 'again' => array() ) );
	};
	$part = static function () use ( $S ) {
		raise_request();
		$S::part();
		$round = get_option( GuardNgin_Runner::ROUND );
		return array( raise_there(), is_array( $round ) ? count( $round['todo'] ) : 0, isset( $GLOBALS['cron'][ $S::PART ] ) && $GLOBALS['cron'][ $S::PART ] <= time() + $S::BREATH );
	};
	// So much has this PHP: the change is tried in it too.
	$limit = ini_get( 'memory_limit' );
	ini_set( 'memory_limit', '200M' );
	$web( '128M' );
	same( 'first: the first part raises it and checks nothing, and the next one comes at once', array( true, 2, true ), $part() );
	same( 'first: one line in History, and no timer is left', array( 1, false, false ), array( count( raise_news() ), isset( $GLOBALS['cron'][ $S::MEMORY ] ), get_transient( $M::TRIES ) ) );
	$M::$here = '256M';
	same( 'first: then the round goes on', true, $part()[1] < 2 );
	// Every page breaks off, and the first question too: what this request has is known without one.
	$web( '128M' );
	raise_shaky( static function ( $n, $more ) {
		return ! $more;
	} );
	$GLOBALS['asked'] = array();
	same( 'first: also when every request breaks off without it', array( true, 2, true ), $part() );
	// An address of its own, and two that no cache saves: the login, and the door that every plugin has in wp-admin.
	same( 'first: what is asked is never a saved page', array( array(), true, true ), array( preg_grep( '~[?&]guardngin=\d~', $GLOBALS['asked'], PREG_GREP_INVERT ), (bool) preg_grep( '~/wp-login\.php\?~', $GLOBALS['asked'] ), $GLOBALS['raise']['asked'] > 0 ) );
	// When it is not for this request, or not possible.
	foreach ( array( 'enough' => '256M', 'no limit' => '-1', 'the command line' => null ) as $what => $has ) {
		$web( $has );
		same( "first, $what: the round goes on as always", array( false, true ), array( raise_there(), $part()[1] < 2 ) );
	}
	$web( '128M' );
	update_option( $F::OFF, array( $M::FIX => array( 'why' => 'failed', 'time' => time(), 'message' => 'x', 'until' => time() + 600 ) ) );
	same( 'first: it did not work some minutes ago: the round goes on', array( false, true ), array( $part()[0], get_option( GuardNgin_Runner::ROUND ) ? count( get_option( GuardNgin_Runner::ROUND )['todo'] ) < 2 : true ) );
	$web( '128M' );
	set_transient( $M::TRIES, $M::MOST, HOUR_IN_SECONDS );
	same( 'first: PHP stopped in it three times: the round goes on', array( false, true ), array( raise_there(), $part()[1] < 2 ) );
	$web( '128M' );
	$GLOBALS['stub_multisite'] = array( 1, 2 );
	$GLOBALS['main_site']      = false;
	same( 'first: another website of a network: the round goes on', array( false, true ), array( raise_there(), $part()[1] < 2 ) );
	$GLOBALS['stub_multisite'] = false;
	$GLOBALS['main_site']      = true;
	// PHP stops in it: the next part tries it again, and not for ever.
	$web( '128M' );
	raise_killed( $part, 1, true );
	unset( $GLOBALS['wpdb']->rows[ GuardNgin_Lock::NAME ] ); // At the end of a request PHP gives it back, also after an error.
	$again = $part();
	same( 'first, PHP stops: the next part does it', array( true, 2, true ), $again );
	$web( '128M' );
	raise_killed( $part, 1, true );
	same( 'first, PHP stops: counted, and the next part comes', array( 1, true, false ), array( (int) get_transient( $M::TRIES ), isset( $GLOBALS['cron'][ $S::PART ] ), raise_there() ) );
	// Not in the middle of something else, and not at the end of a request.
	$no = static function ( $do ) use ( $web, $M, $S ) {
		$web( '128M' );
		raise_request();
		$do();
		$GLOBALS['cron'][ $S::MEMORY ] = time() + 300;
		$is = array( $M::before_round(), raise_there(), isset( $GLOBALS['cron'][ $S::MEMORY ] ) );
		GuardNgin_Job::$from = null;
		delete_option( GuardNgin_Steps::OPTION );
		return $is;
	};
	same( 'first: the same, and nothing is in the way', array( true, true, false ), $no( 'time' ) );
	same( 'first: too late in this request, and the timer stays', array( false, false, true ), $no( static function () {
		GuardNgin_Job::$from = GuardNgin_Rules::now() - 20;
	} ) );
	same( 'first: another change is being tested, and the timer stays', array( false, false, true ), $no( static function () {
		update_option( GuardNgin_Steps::OPTION, array( 'fix' => 'hide-php', 'sum' => 'x', 'last' => GuardNgin_Htaccess::now(), 'steps' => array(), 'open' => false ) );
	} ) );
	same( 'first: this change waits for its own test, and the timer stays', array( false, false, true ), $no( static function () {
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array( array( 'key' => 'k', 'fix' => 'more-memory', 'time' => time(), 'by' => 'automatic', 'ok' => false, 'message' => 'x', 'old' => array(), 'new' => array(), 'undone' => false, 'open' => 1 ) );
	} ) );
	// The timer does not wait for other websites, and when it has the place on the server, the round goes on behind it.
	$web( null );
	$GLOBALS['cron'] = array( $S::MEMORY => time() );
	GuardNgin_Lock::leave_pool();
	raise_timer();
	same( 'rested: the timer takes the place on the server', array( true, true ), array( raise_there(), GuardNgin_Lock::pooled() ) );
	GuardNgin_Lock::leave_pool();
	// What the website said before is over: the error, and the rest because of it.
	$web( null );
	update_option( $S::CHAIN, array( 'usual' => 0.4, 'bad' => time() - 5, 'code' => 500 ) );
	$GLOBALS['cron'] = array( $S::PART => time() + $S::REST, $S::MEMORY => time(), $S::HOOK => time() + 9 * HOUR_IN_SECONDS );
	raise_timer();
	same( 'rested: the next part comes now, and not in ten minutes', array( true, true, true ), array( raise_there(), $GLOBALS['cron'][ $S::PART ] <= time(), $GLOBALS['cron'][ $S::HOOK ] > time() + 8 * HOUR_IN_SECONDS ) );
	same( 'rested: the error of before is forgotten, and what is usual is not', array( 0, 0, 0.4 ), array_values( array_intersect_key( get_option( $S::CHAIN ), array( 'bad' => 1, 'code' => 1, 'usual' => 1 ) ) ) );
	$web( null, array( 'deaf' => true ) );
	$GLOBALS['cron'] = array( $S::PART => time() + $S::REST, $S::MEMORY => time() );
	raise_timer();
	same( 'rested: not when it did not work', true, $GLOBALS['cron'][ $S::PART ] > time() + $S::REST - 5 );
	// A check sees it while the next try is planned for later.
	$web( null );
	$GLOBALS['cron'] = array( $S::MEMORY => time() + 500 );
	raise_look();
	same( 'seen by a check: the next try comes now', true, $GLOBALS['cron'][ $S::MEMORY ] <= time() );
	$M::$here = null;
	ini_set( 'memory_limit', $limit );
	delete_option( GuardNgin_Runner::ROUND );
	delete_option( $S::CHAIN );
} );

group( 'raise: a slow website', static function () {
	$S = 'GuardNgin_Schedule';
	$M = 'GuardNgin_Memory';
	// A request of the timer has 26 seconds, and every question takes 9.
	$web = static function ( $do ) {
		GuardNgin_Job::$from = GuardNgin_Rules::now();
		try {
			return $do();
		} finally {
			GuardNgin_Job::$from = null;
		}
	};
	raise_site( array( 'slow' => 9 ) );
	raise_request();
	$web( static function () use ( $M ) {
		return GuardNgin_Fixes::apply( $M::FIX, 'automatic' );
	} );
	same( 'slow: the change is there, and the test goes on in a new request', array( true, 0, true, 0 ), array( raise_there(), raise_line()['open'], ! empty( raise_line()['waits'] ), count( raise_news() ) ) );
	for ( $n = 0; $n < 20 && get_option( $S::FIX_OPEN ); $n++ ) {
		raise_request();
		$web( array( $S, 'finish_fix' ) );
	}
	same( 'slow: some requests later it is done', array( true, RAISE_OK, true, 1 ), array( raise_line()['ok'], raise_line()['message'], $n <= $M::ROUNDS, count( raise_news() ) ) );
	// It never comes to an end.
	raise_site();
	$new = array( 'way' => 'file', 'was' => '128M', 'pages' => array( 'https://www.example.com/' => array( 200, true ) ), 'shaky' => false, 'time' => time(), 'ini' => array(), 'round' => $M::ROUNDS, 'has' => '256M' );
	mkdir( WPMU_PLUGIN_DIR );
	file_put_contents( $M::file(), $M::TEXT );
	$GLOBALS['raise']['slow'] = 9;
	$r = $web( static function () use ( $M, $new ) {
		$GLOBALS['slept'] += 20;
		$is                = new ReflectionMethod( $M, 'tested' );
		PHP_VERSION_ID < 80100 && $is->setAccessible( true );
		return GuardNgin_Htaccess::timed( static function () use ( $is, $new ) {
			return $is->invoke( null, $new, true );
		}, 5 );
	} );
	same( 'slow: not for ever', array( false, 'The website was too slow for the test. Everything is as before.', false ), array( $r['ok'], $r['message'], raise_there() ) );
} );

group( 'raise: when it comes', static function () {
	$S    = 'GuardNgin_Schedule';
	$M    = 'GuardNgin_Memory';
	$code = file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-schedule.php' );
	// The very first website for this has too little for a whole check, so it comes before everything else.
	$up = substr( $code, strpos( $code, 'public static function upgrade()' ) );
	same( 'early: the first thing after an update', true, strpos( $up, 'self::look_at_memory()' ) < strpos( $up, "'guardngin_round', 'guardngin_jobs', 'guardngin_alerted'" ) );
	raise_site();
	$GLOBALS['cron'] = array();
	$GLOBALS['options'][ $S::VERSION ] = '1.5.3';
	$GLOBALS['stub_admin'] = true;
	$S::upgrade();
	$GLOBALS['stub_admin'] = false;
	same( 'early: planned for now', true, isset( $GLOBALS['cron'][ $S::MEMORY ] ) && $GLOBALS['cron'][ $S::MEMORY ] <= time() );
	raise_timer();
	same( 'early: and done before the first round', true, raise_there() );
	// Another change is being tested, or another request has the lock: later.
	raise_site();
	$GLOBALS['wpdb']->rows[ GuardNgin_Lock::NAME ] = ( time() + 60 ) . '|other';
	raise_timer();
	unset( $GLOBALS['wpdb']->rows[ GuardNgin_Lock::NAME ] );
	same( 'busy: two minutes later', array( false, true ), array( raise_there(), isset( $GLOBALS['cron'][ $S::MEMORY ] ) && $GLOBALS['cron'][ $S::MEMORY ] > time() + 60 ) );
	// Only the main website of a network, and only once.
	raise_site();
	$GLOBALS['stub_multisite'] = array( 1, 2 );
	$GLOBALS['main_site']      = false;
	raise_timer();
	same( 'network: another website does nothing', array( false, array() ), array( raise_there(), GuardNgin_Fixes::log() ) );
	$is = raise_look( 'php' );
	same( 'network: it says who does it', array( 'ask', 1, false ), array( $is[0], preg_match( '~GuardNgin raises it from the main website of this network, for all websites in it\.~', $is[3] ), isset( $GLOBALS['cron'][ $S::MEMORY ] ) ) );
	same( 'network: also the button', array( false, false ), array( GuardNgin_Fixes::apply( $M::FIX, 'anna' )['ok'], raise_there() ) );
	$GLOBALS['main_site'] = true;
	delete_option( GuardNgin_Fixes::OFF ); // In a real network each website has its own.
	raise_look( 'php' );
	raise_timer();
	same( 'network: the main website does it', true, raise_there() );
	$GLOBALS['main_site'] = false;
	same( 'network: then it is fine for the others', 'ok', raise_look( 'php' )[0] );
	$GLOBALS['stub_multisite'] = false;
	$GLOBALS['main_site']      = true;
} );

group( 'raise: a run that may write nothing', static function () {
	$is = static function ( $only ) {
		$child = sys_get_temp_dir() . '/guardngin-readonly-' . getmypid() . '.php';
		file_put_contents(
			$child,
			'<?php define( "GUARDNGIN_READONLY", ' . ( $only ? 'true' : 'false' ) . ' ); $argv = array( "run.php", "where" ); register_shutdown_function( static function () {
				$n = array();
				foreach ( array( "plan", "timer" ) as $do ) {
					$GLOBALS["cron"] = $GLOBALS["options"] = array();
					$GLOBALS["ajax"] = static function () use ( &$asked ) {
						++$asked;
						return new WP_Error( "x", "no answer" );
					};
					$asked           = 0;
					call_user_func( array( "GuardNgin_Memory", $do ) );
					$n[] = count( $GLOBALS["cron"] ) . "-" . count( $GLOBALS["options"] ) . "-" . $asked;
				}
				echo "KEPT:", implode( ",", $n );
			} ); require ' . var_export( __DIR__ . '/run.php', true ) . ';'
		);
		$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $child ) . ' 2>&1' );
		unlink( $child );
		return substr( $out, (int) strrpos( $out, 'KEPT:' ) );
	};
	same( 'nothing is planned, asked or written', 'KEPT:0-0-0,0-0-0', $is( true ) );
	same( 'the same in a usual run does something', 1, preg_match( '~^KEPT:1-0-0,1-[1-9]-[1-9]$~', $is( false ) ) );
} );

group( 'raise: switched off, and deleted', static function () {
	$S = 'GuardNgin_Schedule';
	$M = 'GuardNgin_Memory';
	raise_site();
	raise_timer();
	$GLOBALS['cron'][ $S::MEMORY ] = time();
	$S::deactivate();
	GuardNgin_Quiet::over( false );
	same( 'off: the file goes, and the timer too', array( false, false ), array( raise_there(), isset( $GLOBALS['cron'][ $S::MEMORY ] ) ) );
	same( 'off: nothing to say about it', 0, count( raise_news( 'left-memory' ) ) );
	$S::activate();
	same( 'on again: it comes back at once', true, isset( $GLOBALS['cron'][ $S::MEMORY ] ) );
	raise_timer();
	same( 'on again: it is there', true, raise_there() );
	if ( ! function_exists( 'posix_geteuid' ) || posix_geteuid() ) {
		chmod( WPMU_PLUGIN_DIR, 0555 );
		$S::deactivate();
		GuardNgin_Quiet::over( false );
		chmod( WPMU_PLUGIN_DIR, 0755 );
		same( 'off: when it cannot go, somebody reads where it is', array( true, 1, 'todo' ), array( raise_there(), count( raise_news( 'left-memory' ) ), raise_news( 'left-memory' )[0]['status'] ) );
	}
	// uninstall.php, without the classes of GuardNgin.
	$child = sys_get_temp_dir() . '/guardngin-raise-gone-' . getmypid() . '.php';
	file_put_contents(
		$child,
		'<?php $argv = array( "run.php", "where" ); register_shutdown_function( static function () {
			$GLOBALS["options"] = array( "guardngin_memory_copy" => array( "file" => ABSPATH . ".user.ini", "text" => "a = 1\n" ), "_transient_guardngin_memory_tries" => 1, "blogname" => "stays" );
			$GLOBALS["cron"]["guardngin_memory"] = 1;
			is_dir( WPMU_PLUGIN_DIR ) || mkdir( WPMU_PLUGIN_DIR, 0777, true );
			file_put_contents( WPMU_PLUGIN_DIR . "/guardngin-memory.php", GuardNgin_Memory::TEXT );
			file_put_contents( ABSPATH . ".user.ini", "a = 1\n" . GuardNgin_Memory::LINES );
			define( "WP_UNINSTALL_PLUGIN", "x" );
			require GUARDNGIN_DIR . "uninstall.php";
			echo "LEFT:", implode( ",", array_keys( $GLOBALS["options"] ) ), isset( $GLOBALS["cron"]["guardngin_memory"] ) ? " timer" : "", is_file( WPMU_PLUGIN_DIR . "/guardngin-memory.php" ) ? " file" : "", " ", json_encode( file_get_contents( ABSPATH . ".user.ini" ) );
		} ); require ' . var_export( __DIR__ . '/run.php', true ) . ';'
	);
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $child ) . ' 2>&1' );
	unlink( $child );
	same( 'deleted: nothing of it is left', 'LEFT:blogname "a = 1\n"', substr( $out, (int) strrpos( $out, 'LEFT:' ) ) );
	// Then only its own files are loaded: the list in the class has to be enough.
	$code = 'define( "ABSPATH", "/" ); define( "WP_CONTENT_DIR", "/x" ); define( "WPMU_PLUGIN_DIR", "/x/mu-plugins" ); foreach ( array( "MINUTE" => 60, "HOUR" => 3600, "DAY" => 86400, "WEEK" => 604800 ) as $k => $v ) { define( $k . "_IN_SECONDS", $v ); } define( "MB_IN_BYTES", 1048576 ); function get_option( $n, $d = false ) { return $d; } function delete_option() {} function wp_normalize_path( $p ) { return $p; } function trailingslashit( $p ) { return rtrim( $p, "/" ) . "/"; } function wp_parse_url( $u, $p = -1 ) { return parse_url( $u, $p ); } require ' . var_export( GUARDNGIN_DIR . 'includes/class-guardngin-memory.php', true ) . '; echo "OUT:", json_encode( GuardNgin_Memory::out() );';
	same( 'deleted: the class alone is enough for it', 'OUT:[]', trim( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 -d error_reporting=-1 -r ' . escapeshellarg( $code ) . ' 2>&1' ) ) );
} );

group( 'raise: the other checks know the file', static function () {
	$M = 'GuardNgin_Memory';
	$C = 'GuardNgin_Check_Security';
	GuardNgin_Runner::load( 'security' );
	raise_site();
	$look = static function () use ( $C ) {
		$out = array_column( $C::loaders(), null, 'id' );
		return array( $out['security-mu-plugins']['status'], isset( $out['security-mu-plugins']['sum'] ) ? $out['security-mu-plugins']['sum'] : '', $out['security-mu-plugins']['detail'] );
	};
	mkdir( WPMU_PLUGIN_DIR );
	$sums = new ReflectionMethod( 'GuardNgin_Watch', 'sums' );
	PHP_VERSION_ID < 80100 && $sums->setAccessible( true );
	file_put_contents( WPMU_PLUGIN_DIR . '/other.php', '<?php // Of somebody.' );
	$was = $look();
	file_put_contents( $M::file(), $M::TEXT );
	$now = $look();
	same( 'known: a point that somebody has ignored stays the same', array( 'ask', $was[1] ), array( $now[0], $now[1] ) );
	same( 'known: and it is not in the list', 0, preg_match( '~guardngin~', $now[2] ) );
	unlink( WPMU_PLUGIN_DIR . '/other.php' );
	same( 'known: alone it is fine', array( 'ok', 'guardngin-memory.php (GuardNgin)' ), array( $look()[0], $look()[2] ) );
	same( 'known: for the watch too', array( $M::NAME => 'known' ), $sums->invoke( null, array( $M::NAME => 1 ), WPMU_PLUGIN_DIR ) );
	file_put_contents( $M::file(), $M::TEXT . ' ' );
	same( 'known: one letter more, and it is a file like every other', array( 'ask', 1, false ), array( $look()[0], preg_match( '~guardngin-memory\.php~', $look()[2] ), 'known' === $sums->invoke( null, array( $M::NAME => 1 ), WPMU_PLUGIN_DIR )[ $M::NAME ] ) );
	file_put_contents( WPMU_PLUGIN_DIR . '/other.php', $M::TEXT );
	file_put_contents( WP_CONTENT_DIR . '/' . $M::NAME, $M::TEXT );
	same( 'known: the same text in another file is not ours', array( false, false ), array( $M::is_ours( WPMU_PLUGIN_DIR . '/other.php' ), $M::is_ours( WP_CONTENT_DIR . '/' . $M::NAME ) ) );
	unlink( WP_CONTENT_DIR . '/' . $M::NAME );
	wipe( WPMU_PLUGIN_DIR );
} );

group( 'raise: what the point says', static function () {
	$P    = 'GuardNgin_Check_Php';
	$now  = time();
	$none = array( 'n' => 0, 'last' => 0, 'size' => 0 );
	$full = array( 'n' => 3, 'last' => $now - 600, 'size' => 128 * MB_IN_BYTES );
	$is   = static function ( $has, $full, $help, $fine = 0 ) use ( $P ) {
		$i = $P::room( $has, $full, $fine, $help );
		return $i ? array( $i[0]['status'], ! empty( $i[0]['now'] ), $i[0]['fix'] ) : array();
	};
	same( 'room: what GuardNgin can do', array( array( 'fix', false, 'more-memory' ), array( 'fix', false, 'more-memory' ), array( 'ask', false, '' ), array( 'ask', false, '' ), array( 'ask', false, '' ), array( 'ask', false, '' ) ), array( $is( '128M', $none, 'fix' ), $is( '128M', $none, 'off' ), $is( '128M', $none, 'locked' ), $is( '128M', $none, 'in' ), $is( '128M', $none, 'main' ), $is( '128M', $none, '' ) ) );
	same( 'room: and when it was full', array( array( 'fix', false, 'more-memory' ), array( 'fix', true, 'more-memory' ), array( 'ask', true, '' ), array( 'ask', true, '' ), array( 'ask', false, '' ), array( 'ask', true, '' ) ), array( $is( '128M', $full, 'fix' ), $is( '128M', $full, 'off' ), $is( '128M', $full, 'locked' ), $is( '128M', $full, 'in' ), $is( '128M', $full, 'main' ), $is( '128M', $full, '' ) ) );
	same( 'room: enough is enough, whatever GuardNgin can do', array( 'ok', 'ok', 'ok' ), array( $is( '256M', $none, 'fix' )[0], $is( '512M', $none, 'locked' )[0], $is( '-1', $none, 'in' )[0] ) );
	// Raised, and some requests need even more.
	$over = array( 'over' => array( 'n' => 2, 'last' => $now - 60, 'size' => 256 * MB_IN_BYTES ) );
	$i    = $P::room( '256M', $none + $over, $now - DAY_IN_SECONDS, 'in' )[0];
	same( 'over: said, and GuardNgin does not go higher', array( 'ask', 'Some requests need more than 256 MB of PHP memory', false, true, '256M' ), array( $i['status'], $i['title'], ! empty( $i['now'] ), false !== strpos( $i['detail'], 'GuardNgin does not go higher by itself' ), $i['has'] ) );
	same( 'over: a request from before it was raised does not count', 'ok', $P::room( '256M', $none + array( 'over' => array( 'last' => $now - 2 * DAY_IN_SECONDS ) + $over['over'] ), $now - DAY_IN_SECONDS, 'in' )[0]['status'] );
	same( 'over: with less in the same days, that one is said first', 'Some requests had too little PHP memory: 128 MB', $P::room( '256M', $full + $over, $now - DAY_IN_SECONDS, 'in' )[0]['title'] );
	same( 'over: one more error is the same point', $i['sum'], $P::room( '256M', $none + array( 'over' => array( 'n' => 9, 'last' => $now ) + $over['over'] ), $now - DAY_IN_SECONDS, 'in' )[0]['sum'] );
	$log = static function ( $text, $over ) {
		file_put_contents( ABSPATH . 'error_log', $text );
		$is = GuardNgin_Check_Errors::full( 256 * MB_IN_BYTES, $over );
		unlink( ABSPATH . 'error_log' );
		return array( $is['n'], $is['size'] / MB_IN_BYTES );
	};
	GuardNgin_Runner::load( 'errors' );
	cache_site();
	same( 'over: the log tells them apart', array( array( 1, 128 ), array( 2, 256 ) ), array( $log( memory_line( 300 ) . memory_line( 200, 256 ) . memory_line( 100, 256 ), false ), $log( memory_line( 300 ) . memory_line( 200, 256 ) . memory_line( 100, 256 ), true ) ) );
	// Nobody is promised something that GuardNgin does not do any more.
	same( 'words: the promise goes when it did not work', true, isset( GuardNgin_Fixes::PROMISES['GuardNgin raises it by itself and tests the website.'] ) && false !== strpos( $P::room( '128M', $none, 0, 'off' )[0]['detail'], 'GuardNgin raises it by itself and tests the website.' ) );
} );

group( 'raise: the command line asks again as long as it is too low', static function () {
	raise_site( array( 'locked' => true ) );
	$asked = $GLOBALS['raise']['asked'];
	raise_look();
	same( 'again: too low: one question', $asked + 1, $GLOBALS['raise']['asked'] );
	$GLOBALS['raise']['has'] = '256M';
	same( 'again: somebody has raised it since: fine in the same night', 'ok', raise_look()[0] );
	$asked = $GLOBALS['raise']['asked'];
	raise_look();
	same( 'again: enough: no question', $asked, $GLOBALS['raise']['asked'] );
	raise_site( array( 'locked' => true ) );
	$GLOBALS['raise']['dead'] = true;
	same( 'again: no answer: the last value stays', array( 'ask', 'PHP memory is too low: 128 MB' ), array_values( array_intersect_key( raise_look(), array( 0 => 1, 2 => 1 ) ) ) );
	unset( $GLOBALS['ajax'], $GLOBALS['server'], $GLOBALS['raise'] );
	wipe( WPMU_PLUGIN_DIR );
	$GLOBALS['cron']           = array();
	$GLOBALS['main_site']      = null;
	GuardNgin_Check_Php::$told = null;
} );
