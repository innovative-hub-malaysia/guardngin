<?php
/**
 * Tests of what the lanes of 1.7.0 do to each other: the maintenance page of a person, the short closing during an update, and the
 * button "I think this website was hacked". None of them opens or closes the website for another one.
 *
 * What needs a real WordPress (an update while the page is on, kills, the button in the middle of an update) was tried by hand, see
 * QA-CHECKLIST.md.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/guard.php';
foreach ( GN_Share::brings( 'holes' ) as $gn_file ) { // Its stubs, as in test-update.php.
	require_once $gn_file;
}
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
defined( 'ARRAY_N' ) || define( 'ARRAY_N', 'ARRAY_N' );
defined( 'GUARDNGIN_FILE' ) || define( 'GUARDNGIN_FILE', dirname( __DIR__ ) . '/guardngin.php' );

if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( $dir ) {
		return is_dir( $dir ) || mkdir( $dir, 0777, true );
	}
}
if ( ! function_exists( 'sanitize_file_name' ) ) {
	function sanitize_file_name( $name ) {
		return preg_replace( '~[^A-Za-z0-9._-]+~', '-', $name );
	}
}

if ( ! function_exists( 'wp_cache_flush' ) ) {
	function wp_cache_flush() {
		return true;
	}
}

/**
 * The maintenance page, on for ten minutes or off.
 *
 * @param bool $on On?
 */
function together_page( $on ) {
	$GLOBALS['hooks'] = array();
	$GLOBALS['cron']  = array();
	delete_option( 'guardngin_maintenance' );
	if ( $on ) {
		update_option( 'guardngin_maintenance', array( 'from' => time() - 60, 'until' => time() + 600 ) );
		GuardNgin_Maintenance::init();
	}
}

group( 'together: the maintenance page is on, and a plugin changes its data', static function () {
	$_GET = array();
	together_page( true );
	// What a request of WordPress to itself has, such as the one that Elementor starts its work with.
	$heads = GuardNgin_Maintenance::pass( array( 'headers' => array() ), 'https://www.example.com/wp-admin/admin-ajax.php?action=elementor_updater' )['headers'];
	same( 'it has a word to get through', 1, count( $heads ) );
	foreach ( $heads as $name => $word ) {
		$_SERVER[ 'HTTP_' . strtoupper( str_replace( '-', '_', $name ) ) ] = $word;
	}
	GuardNgin_Way_Home::init();
	same( 'it is no look of GuardNgin: Elementor may work', false, (bool) apply_filters( 'pre_site_transient_elementor_1_elementor_updater_process_lock', false ) );
	same( 'and WooCommerce too', true, apply_filters( 'action_scheduler_allow_async_request_runner', true ) );
	same( 'it gets through', true, GuardNgin_Maintenance::may_pass() );
	foreach ( $heads as $name => $word ) {
		unset( $_SERVER[ 'HTTP_' . strtoupper( str_replace( '-', '_', $name ) ) ] );
	}
	together_page( false );
} );

group( 'together: somebody switches the page on or off while an update is prepared', static function () {
	$GLOBALS['server'] = static function ( $url, $args ) {
		$GLOBALS['together'] = $args['headers'];
		return array( 'code' => 200, 'headers' => array(), 'body' => '<html></html>' );
	};
	$sees = static function () {
		GuardNgin_Update_Pages::look( 'home', 'https://www.example.com/' );
		$_SERVER['HTTP_X_GUARDNGIN_PASS'] = isset( $GLOBALS['together']['X-GuardNgin-Pass'] ) ? $GLOBALS['together']['X-GuardNgin-Pass'] : '';
		$may = GuardNgin_Maintenance::may_pass();
		unset( $_SERVER['HTTP_X_GUARDNGIN_PASS'] );
		return array( $may, isset( $GLOBALS['together']['X-GuardNgin-Look'] ) ? $GLOBALS['together']['X-GuardNgin-Look'] : '' );
	};
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$GLOBALS['stub_user']      = array( 'id' => 0, 'caps' => array() );
	together_page( false );
	GuardNgin_Update_Pages::look( 'home', 'https://www.example.com/' );
	same( 'off: no word is sent', false, isset( $GLOBALS['together']['X-GuardNgin-Pass'] ) );
	// Another request does it: this one has no filter for its own requests.
	update_option( 'guardngin_maintenance', array( 'from' => time(), 'until' => time() + 3600 ) );
	same( 'switched on after this request began: the test sees the website, and is still a look', array( true, '1' ), $sees() );
	together_page( true );
	update_option( 'guardngin_maintenance', array( 'from' => time(), 'until' => time() + 7200 ) );
	same( 'another end after this request began: the same', array( true, '1' ), $sees() );
	GuardNgin_Update_Parts::about( '/x' );
	$GLOBALS['server'] = static function ( $url, $args ) {
		$css                                    = false !== strpos( $url, '.css' );
		$GLOBALS['together'][ $css ? 'c' : 'p' ] = isset( $args['headers']['X-GuardNgin-Pass'] );
		return array( 'code' => 200, 'headers' => array(), 'body' => $css ? 'a{}' : '<html><link rel="stylesheet" href="https://www.example.com/wp-content/uploads/a.css"></html>' );
	};
	$GLOBALS['together'] = array();
	GuardNgin_Update_Pages::look( 'home', 'https://www.example.com/' );
	same( 'its styles are asked for in the same way: a server can make them with PHP', array( 'p' => true, 'c' => true ), $GLOBALS['together'] );
	$GLOBALS['server'] = null;
	together_page( false );
} );

group( 'together: the updates of the night wait for the end of the page', static function () {
	$quiet                          = $GLOBALS['options'];
	$GLOBALS['options']             = array( 'timezone_string' => 'UTC', GuardNgin_Update_Plan::OPTION => array( 'auto' => 1, 'since' => time(), 'backed' => time() ) );
	$GLOBALS['wpdb']->rows          = array();
	$job                            = array( 'kind' => 'plugin', 'name' => 'x/x.php', 'title' => 'X', 'step' => 'look', 'begun' => time(), 'by' => 'night', 'path' => '/x', 'from' => '1', 'to' => '2', 'id' => 'abcdefghijkl', 'deaths' => 0 );
	$night                          = GuardNgin_Schedule::is_quiet();
	for ( $h = -11; ! $night && $h <= 12; $h++ ) {
		// Somewhere it is night now.
		$GLOBALS['options']['timezone_string'] = '';
		$GLOBALS['options']['gmt_offset']      = $h;
		$GLOBALS['zone']                       = sprintf( '%s%02d:00', $h < 0 ? '-' : '+', abs( $h ) );
		$night                                 = GuardNgin_Schedule::is_quiet();
	}
	same( 'it is night', true, $night );
	update_option( GuardNgin_Update::JOB, $job );
	update_option( 'guardngin_maintenance', array( 'from' => time(), 'until' => time() + 3600 ) );
	$GLOBALS['cron'] = array();
	GuardNgin_Update_Night::run();
	same( 'the page is on: nothing is done', $job, get_option( GuardNgin_Update::JOB ) );
	same( 'the point can say why', 'the maintenance page was on', get_option( GuardNgin_Update_Calm::WAIT )['why'] );
	same( 'it looks again in five minutes', 5, (int) round( ( ( isset( $GLOBALS['cron']['guardngin_update_night'] ) ? $GLOBALS['cron']['guardngin_update_night'] : 0 ) - time() ) / 60 ) );
	same( 'the lock is free again', array(), $GLOBALS['wpdb']->rows );
	delete_option( 'guardngin_maintenance' );
	GuardNgin_Update_Night::run();
	same( 'the page is off: it goes on', false, $job === get_option( GuardNgin_Update::JOB ) );
	$GLOBALS['options'] = $quiet;
	$GLOBALS['cron']    = array();
	unset( $GLOBALS['zone'] );
} );

group( 'together: nobody else works while an update is open', static function () {
	$db                    = $GLOBALS['wpdb'];
	$db->rows              = array();
	$dir                   = GuardNgin_Window::folder();
	$other                 = fopen( $dir . '/lock', 'r+' );
	GuardNgin_Guard::release( 'lock' );
	flock( $other, LOCK_EX );
	same( 'open in another request: no lock, also when the one of the update has ended', array( '', array() ), array( GuardNgin_Lock::take(), $db->rows ) );
	$db->rows['guardngin_lock'] = ( time() - 1 ) . '|update';
	same( 'and with the old row still there', '', GuardNgin_Lock::take() );
	flock( $other, LOCK_UN );
	$lock = GuardNgin_Lock::take();
	same( 'closed: the lock is free', true, '' !== $lock );
	same( 'a look at it holds nothing', true, flock( $other, LOCK_EX | LOCK_NB ) );
	flock( $other, LOCK_UN );
	GuardNgin_Lock::give( $lock );
	GuardNgin_Guard::hold( 'lock' );
	$lock = GuardNgin_Lock::take();
	same( 'this request has brought the old version back itself: it can go on', true, '' !== $lock );
	same( 'the own lock is no other one', false, GuardNgin_Lock::other() );
	GuardNgin_Lock::give( $lock );
	GuardNgin_Guard::release( 'lock' );
	same( 'no lock at all is no other one', false, GuardNgin_Lock::other() );

	// The update has prepared for so long that its lock has ended, and the button "hacked" works now.
	$db->rows['guardngin_lock'] = ( time() + 60 ) . '|hacked';
	same( 'somebody else works', true, GuardNgin_Lock::other() );
	same( 'so the update does not open now', 'GuardNgin does something else at this moment', GuardNgin_Window::open( array( 'by' => 'command' ) ) );
	same( 'and holds nothing', true, flock( $other, LOCK_EX | LOCK_NB ) );
	fclose( $other );
	$db->rows = array();
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
} );

group( 'together: after "I think this website was hacked" the old versions stay', static function () {
	$dir  = GuardNgin_Update::folder();
	$old  = $dir . '/abcdefghijkl-x-1.0-0.tar.gz';
	$new  = $dir . '/abcdefghijkl-new.zip';
	$make = static function () use ( $old, $new ) {
		file_put_contents( $old, 'x' );
		file_put_contents( $new, 'x' );
		GuardNgin_Update::old();
		return array( is_file( $old ), is_file( $new ) );
	};
	$was                = $GLOBALS['options'];
	$GLOBALS['options'] = array();
	same( 'normally: gone when nobody needs it', array( false, false ), $make() );
	update_option( GuardNgin_Calm::APPS, time() - 20 * DAY_IN_SECONDS );
	same( 'reported 20 days ago: the version of then can be evidence, a download is not', array( true, false ), $make() );
	update_option( GuardNgin_Calm::APPS, time() - 31 * DAY_IN_SECONDS );
	same( 'after 30 days as before', array( false, false ), $make() );
	$GLOBALS['options'] = $was;
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
} );

// join 1.7.0: found on the pictures of the new screens.
group( 'together: a visitor sees the page with the logo while GuardNgin updates', static function () {
	$dir = sys_get_temp_dir() . '/gn-door-' . getmypid();
	is_dir( $dir ) || mkdir( $dir );
	$see = static function ( $page, $how = 'GET' ) use ( $dir ) {
		null === $page ? @unlink( "$dir/maintenance.php" ) : file_put_contents( "$dir/maintenance.php", $page );
		$php = 'define("ABSPATH","/x/");define("WP_CONTENT_DIR",' . var_export( $dir, true ) . ');$_SERVER["REQUEST_METHOD"]="' . $how . '";include ' . var_export( GUARDNGIN_DIR . 'includes/guard.php', true ) . ';$m=new ReflectionMethod("GuardNgin_Guard","close_door");PHP_VERSION_ID<80100&&$m->setAccessible(true);$m->invoke(null);echo "STILL HERE";';
		return (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 -d error_reporting=-1 -r ' . escapeshellarg( $php ) . ' 2>&1' );
	};
	$ours   = GuardNgin_Maintenance::HEAD . "<!doctype html>\n<html><body>LOGO</body>\n</html>\n";
	$simple = static function ( $html ) {
		return array( 1 === substr_count( $html, '<h1>Back in a minute</h1><p>This website gets an update. The page opens by itself' ), strpos( $html, 'LOGO' ), strpos( $html, 'STILL HERE' ), strpos( $html, 'rror' ) );
	};
	$is = array( true, false, false, false );
	same( 'the page that GuardNgin has written, and nothing else', "<!doctype html>\n<html><body>LOGO</body>\n</html>\n", ltrim( $see( $ours ) ) );
	same( 'no such file: the simple page', $is, $simple( $see( null ) ) );
	same( 'the page of somebody else can need WordPress: the simple page', $is, $simple( $see( "<?php get_header(); ?>LOGO</html>" ) ) );
	same( 'it ends in the middle: the simple page', $is, $simple( $see( str_replace( '</html>', '', $ours ) ) ) );
	same( 'PHP cannot read it: the simple page', $is, $simple( $see( $ours . '<?php if (' ) ) );
	same( 'PHP stops in it: the simple page', $is, $simple( $see( $ours . '<?php no_such_function();' ) ) );
	$sent = $see( $ours, 'POST' );
	same( 'somebody has sent a form: the page says that it did not arrive', array( false, true ), array( strpos( $sent, 'LOGO' ), (bool) strpos( $sent, 'What you sent did not arrive.' ) ) );
	@unlink( "$dir/maintenance.php" );
	rmdir( $dir );
	same( 'the questions of the dashboard name that page', array( 0, 4 ), array( substr_count( file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-update-points.php' ), 'Back in a minute' ), substr_count( file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-update-points.php' ), 'Visitors see your page for updates ' ) ) );
} );

group( 'together: the dashboard knows the page of the guard', static function () {
	$say   = 'This website gets an update.';
	$guard = file_get_contents( GUARDNGIN_DIR . 'includes/guard.php' ); // One text for a page, one for a form that was sent.
	same( 'a button that is pressed meanwhile is pressed again, see ask() in admin.js', array( 2, 1 ), array( substr_count( $guard, "'" . $say . ' ' ), substr_count( file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' ), $say ) ) );
	same( 'the maintenance page of a person is not that page', false, strpos( file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-maintenance.php' ), $say ) );
} );

/**
 * An open update: the new version is in its place, the old one is in the folder of the window.
 *
 * @param array $more What is different.
 * @return array State.
 */
function together_open( $more = array() ) {
	$up = GuardNgin_Guard::folder();
	$id = 'abcdefghijkl';
	$at = WP_PLUGIN_DIR . '/up-slow';
	GuardNgin_Guard::release( 'lock' );
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
	GuardNgin_Pack::clear( $at );
	mkdir( "$up/$id/old", 0777, true );
	mkdir( $at, 0777, true );
	file_put_contents( "$up/$id/old/up-slow.php", 'old' );
	file_put_contents( "$at/up-slow.php", 'new' );
	$open = $more + array( 'id' => $id, 'token' => hash( 'sha256', 'key' ), 'path' => $at, 'old' => "$up/$id/old", 'bad' => "$up/$id/bad", 'main' => "$at/up-slow.php", 'until' => time() + 200, 'time' => time(), 'data' => null, 'kind' => 'plugin', 'name' => 'up-slow/up-slow.php', 'title' => 'Slow', 'from' => '1.0', 'to' => '1.1', 'by' => 'night', 'active' => true, 'core' => false );
	file_put_contents( GuardNgin_Guard::file( 'open' ), GuardNgin_Guard::HEAD . json_encode( $open ) );
	return $open;
}

/**
 * Test an open update on a website that answers as it is told, and take it back.
 *
 * @param array $say  Version (new, old) => what its pages answer: good, late or error. A list: one after the other.
 * @param array $more For together_open().
 * @return array why, asked (which version, and was the website still closed?), line (of the log), files (after the test).
 */
function together_judge( $say, $more = array() ) {
	$db                          = $GLOBALS['wpdb'];
	$GLOBALS['wpdb']             = new Fake_Db();
	$GLOBALS['options']          = array_intersect_key( $GLOBALS['options'], array( 'guardngin_own_address' => 1 ) ) + array( 'active_plugins' => array( 'guardngin/guardngin.php', 'up-slow/up-slow.php', 'all-in-one-wp-security-and-firewall/wp-security.php' ) );
	$GLOBALS['together_asked']   = array();
	$open                        = together_open( $more );
	$GLOBALS['server']           = static function () {
		return array( 'code' => 200, 'headers' => array(), 'body' => '<html><body>Hello</body></html>' );
	};
	$was                         = array( 'time' => 0.2 ) + GuardNgin_Update_Pages::look( 'login', 'https://www.example.com/wp-login.php' );
	$GLOBALS['server']           = static function () use ( &$say ) {
		$is                          = (string) @file_get_contents( WP_PLUGIN_DIR . '/up-slow/up-slow.php' );
		$GLOBALS['together_asked'][] = $is . ( GuardNgin_Guard::read( 'open' ) ? '' : ' and open for everybody' );
		$now                         = is_array( $say[ $is ] ) ? array_shift( $say[ $is ] ) : $say[ $is ];
		if ( 'late' === $now ) {
			return new WP_Error( 'x', 'cURL error 28: Operation timed out after 10001 milliseconds' );
		}
		return array( 'code' => 'error' === $now ? 500 : 200, 'headers' => array( 'x-guardngin-loaded' => 'yes' ), 'body' => '<html><body>Hello</body></html>' );
	};
	$why   = GuardNgin_Window::judge( array( 'login' => $was ), array( 'login' => 'https://www.example.com/wp-login.php' ) );
	$files = file_get_contents( WP_PLUGIN_DIR . '/up-slow/up-slow.php' );
	$asked = $GLOBALS['together_asked'];
	'' === $why ? GuardNgin_Window::keep() : GuardNgin_Window::back( $why );
	$log               = GuardNgin_Window::log();
	$GLOBALS['server'] = null;
	$GLOBALS['wpdb']   = $db;
	return array( 'why' => $why, 'asked' => $asked, 'line' => $log ? end( $log ) : null, 'files' => $files, 'end' => file_get_contents( WP_PLUGIN_DIR . '/up-slow/up-slow.php' ), 'open' => $open );
}

/**
 * Is the version refused, now and later?
 *
 * @param array $days How many days ago it was tried.
 * @return array
 */
function together_bad( $days = array( 0, 6, 8, 80 ) ) {
	$out = array();
	$key = 'plugin:up-slow/up-slow.php';
	foreach ( $days as $n ) {
		$all = get_option( GuardNgin_Update::BAD );
		if ( ! isset( $all[ $key ] ) ) {
			$out[] = null;
			continue;
		}
		$all[ $key ]['time'] = time() - $n * DAY_IN_SECONDS;
		update_option( GuardNgin_Update::BAD, $all );
		$out[] = null !== GuardNgin_Update::is_bad( 'plugin', 'up-slow/up-slow.php', '1.1' );
	}
	return $out;
}

group( 'together: the new version needs too long, so the old one gets the same test while the website is still closed', static function () {
	$r = together_judge( array( 'new' => 'late', 'old' => 'late' ) );
	same( 'both are slow: that is the reason', 'the website was slow, not the new version', $r['why'] );
	same( 'both were asked twice, and nobody else could come in', array( 'new', 'new', 'old', 'old' ), $r['asked'] );
	same( 'the old version is back', array( 'old', 'old', 'back' ), array( $r['files'], $r['end'], $r['line']['result'] ) );
	same( 'not this week, but after 7 days, and never for ever', array( true, true, false, false ), together_bad() );
	same( 'what a person reads', array( false, 'Slow has version 1.0 again. Version 1.1 could not be tested to the end: the website was slow, not the new version. It can be tried again after 7 days.' ), array_values( GuardNgin_Update::told( $r['line'] ) ) );

	$r = together_judge( array( 'new' => 'late', 'old' => 'good' ) );
	same( 'the old one is quick: it was the new version', array( 'the login page needs too long', array( 'new', 'new', 'old' ), 'old' ), array( $r['why'], $r['asked'], $r['end'] ) );
	same( 'so it is never tried again', array( true, true, true, true ), together_bad() );
	same( 'what a person reads then', 'Slow is back on 1.0. The new version 1.1 did not work here: the login page needs too long.', GuardNgin_Update::told( $r['line'] )['message'] );

	$r = together_judge( array( 'new' => 'late', 'old' => array( 'late', 'good' ) ) );
	same( 'the old one is quick at the second time, as the new one could have been: it was the new version', array( 'the login page needs too long', array( true, true, true, true ) ), array( $r['why'], together_bad() ) );

	$r = together_judge( array( 'new' => 'late', 'old' => 'error' ) );
	same( 'the old one does not work either: nobody knows, so not for ever', array( 'the login page needs too long, and the version before did not work at this moment either', array( true, true, false, false ) ), array( $r['why'], together_bad() ) );

	$r = together_judge( array( 'new' => 'late', 'old' => 'late' ), array( 'until' => time() + GuardNgin_Window::REST + 9 ) );
	same( 'no time to try the old one: the same', array( 'the login page needs too long, and there was no time to try the version before', array( 'new', 'new' ), array( true, true, false, false ) ), array( $r['why'], $r['asked'], together_bad() ) );
	$r = together_judge( array( 'new' => 'good', 'old' => 'good' ), array( 'until' => time() + GuardNgin_Window::REST + 1 ) );
	same( 'no time for the tests of the new one: the same', array( 'the tests needed too long', array(), array( true, true, false, false ) ), array( $r['why'], $r['asked'], together_bad() ) );

	$r = together_judge( array( 'new' => 'error', 'old' => 'late' ) );
	same( 'an error is an error: the old one is not asked', array( 'the login page ends with a PHP error', array( 'new', 'new' ), array( true, true, true, true ) ), array( $r['why'], $r['asked'], together_bad() ) );
	$r = together_judge( array( 'new' => array( 'late', 'good' ), 'old' => 'late' ) );
	same( 'slow once, then quick: it stays, as before', array( '', array( 'new', 'new' ), 'new', array( null ) ), array( $r['why'], $r['asked'], $r['end'], together_bad( array( 0 ) ) ) );

	$r = together_judge( array( 'new' => 'late', 'old' => 'late' ), array( 'undo' => true ) );
	same( 'a person puts the version before back', 'the website was slow, not the version before', $r['why'] );
} );

group( 'together: the old version is tested with its own data, and a kill in this test is no harm', static function () {
	$GLOBALS['together_sql'] = array();
	$db                      = $GLOBALS['wpdb'];
	$GLOBALS['wpdb']         = new class() extends Fake_Db {
		public $options     = 'wp_options';
		public $prefix      = 'wp_';
		public $base_prefix = 'wp_';
		public function esc_like( $x ) {
			return $x;
		}
		public function query( $sql ) {
			if ( is_string( $sql ) && 0 === strpos( $sql, 'DELETE FROM `wp_options`' ) ) {
				$GLOBALS['together_sql'][] = (string) file_get_contents( WP_PLUGIN_DIR . '/up-slow/up-slow.php' ) . ( GuardNgin_Guard::read( 'open' ) ? ' closed' : ' at the end' );
			}
			return 1;
		}
		public function prepare( $sql, ...$args ) {
			return $sql;
		}
		public function get_row( $sql = '' ) {
			return array( 'x', 'CREATE TABLE `x` ( a )' );
		}
		public function get_col( $sql = '' ) {
			return array();
		}
		public function get_results( $sql = '' ) {
			return array();
		}
	};
	$data = array( 'data' => array( 'options' => 'wp_options', 'copies' => array( 'wp_options' => 'wp_gnup_0' ), 'before' => array() ), 'tables' => array() );
	$open = together_open( $data );
	$GLOBALS['options'] = array( 'active_plugins' => array( 'up-slow/up-slow.php' ) );
	$before = new ReflectionMethod( 'GuardNgin_Window', 'as_before' );
	PHP_VERSION_ID < 80100 && $before->setAccessible( true );
	same( 'the folder and the data are the old ones', true, $before->invoke( null, $open ) );
	same( 'the data came back while the website was closed', array( 'old closed' ), $GLOBALS['together_sql'] );
	same( 'a second time changes nothing more', array( true, 'old' ), array( $before->invoke( null, $open ), file_get_contents( WP_PLUGIN_DIR . '/up-slow/up-slow.php' ) ) );

	// PHP is killed here: the next requests end it, as after every kill.
	$heal = static function () {
		GuardNgin_Window::heal();
		touch( GuardNgin_Guard::folder() . '/fresh' ); // The first request to the website: PHP reads the old files again.
		GuardNgin_Window::heal();
	};
	$heal();
	$log = GuardNgin_Window::log();
	same( 'killed in this test: the old version is there, and the website is open', array( 'old', null, null, null ), array( file_get_contents( WP_PLUGIN_DIR . '/up-slow/up-slow.php' ), GuardNgin_Guard::read( 'open' ), GuardNgin_Guard::read( 'back' ), GuardNgin_Guard::read( 'undone' ) ) );
	same( 'it is written down', array( 'back', true ), array( end( $log )['result'], end( $log )['killed'] ) );
	same( 'and it is tried once more', array( false ), together_bad( array( 0 ) ) );

	// Between the two moves of the folders.
	together_open( $data );
	rename( WP_PLUGIN_DIR . '/up-slow', GuardNgin_Guard::folder() . '/abcdefghijkl/bad1' );
	$heal();
	same( 'killed between the two folders: the old version is there', 'old', file_get_contents( WP_PLUGIN_DIR . '/up-slow/up-slow.php' ) );
	$GLOBALS['wpdb'] = $db;
	GuardNgin_Guard::release( 'lock' );
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/up-slow' );
} );

group( 'together: a night in which the website was slow', static function () {
	$x    = array( 'own' => false, 'alone' => false, 'unfit' => '', 'source' => 'home', 'refused' => '', 'paid' => false, 'bad' => 'the website was slow, not the new version', 'slow' => time() + 5 * DAY_IN_SECONDS, 'tried' => false, 'folder' => 'x', 'title' => 'X', 'from' => '1.0', 'to' => '1.1', 'hole' => false, 'since' => time() - 10 * DAY_IN_SECONDS );
	$site = array( 'on' => true, 'network' => false, 'blocked' => '', 'shop' => false, 'day' => '', 'made' => 0, 'stop' => false, 'slow' => false, 'now' => time() );
	$d    = GuardNgin_Update_Plan::decide( $x, $site );
	same( 'it waits for its day, and is not on the list "not here"', array( 'wait', 'the website was too slow to test it. GuardNgin tries again after 7 days', $x['slow'] ), array_values( $d ) );
	same( 'also when it closes a hole', 'wait', GuardNgin_Update_Plan::decide( array( 'hole' => true ) + $x, $site )['how'] );
	same( 'the switch is off, or a shop: a person has the button', array( 'click', 'click' ), array( GuardNgin_Update_Plan::decide( $x, array( 'on' => false ) + $site )['how'], GuardNgin_Update_Plan::decide( $x, array( 'shop' => true ) + $site )['how'] ) );
	$other = array( 'bad' => '', 'slow' => 0 ) + $x;
	same( 'nothing else is begun in the same night, also no hole: each try closes the website', array( 'auto', 'wait', 'wait' ), array( GuardNgin_Update_Plan::decide( $other, $site )['how'], GuardNgin_Update_Plan::decide( $other, array( 'slow' => true ) + $site )['how'], GuardNgin_Update_Plan::decide( array( 'hole' => true ) + $other, array( 'slow' => true ) + $site )['how'] ) );

	$line = static function ( $days, $name, $more = array() ) {
		$at = time() - (int) ( $days * DAY_IN_SECONDS );
		return $more + array( 'kind' => 'plugin', 'name' => "$name/$name.php", 'title' => ucfirst( $name ), 'from' => '1.0', 'to' => '1.1', 'start' => $at, 'end' => $at + 60, 'by' => 'night', 'result' => 'back', 'why' => 'the website was slow, not the new version', 'killed' => false, 'slow' => 'website', 'undo' => false, 'hole' => false, 'pack' => '', 'data' => '', 'active' => true );
	};
	$is   = static function ( $lines ) {
		$GLOBALS['options'][ GuardNgin_Window::LOG ] = array_combine( array_map( static function ( $n ) {
			return "id$n";
		}, array_keys( $lines ) ), $lines );
		GuardNgin_Update_Points::forget();
		$all = array_column( GuardNgin_Update_Points::more(), null, 'id' );
		return isset( $all['updates-slow'] ) ? $all['updates-slow'] : null;
	};
	$GLOBALS['options'] = array( 'active_plugins' => array() );
	same( 'tonight', array( true, false ), array( $is( array( $line( 0.1, 'one' ) ) ) || GuardNgin_Update_Plan::site()['slow'], $is( array( $line( 3, 'one' ) ) ) || GuardNgin_Update_Plan::site()['slow'] ) );
	same( 'one night is no point', null, $is( array( $line( 8, 'one' ) ) ) );
	same( 'two updates in one night are one night', null, $is( array( $line( 8.1, 'one' ), $line( 8, 'two' ) ) ) );
	$i = $is( array( $line( 8, 'one' ), $line( 1, 'one' ) ) );
	same( 'two nights: a point for the team, no alarm', array( 'info', 'team', 'The website was too slow for updates on 2 days' ), array( $i['status'], $i['who'], $i['title'] ) );
	same( 'it says which ones and when', true, false !== strpos( $i['detail'], 'One 1.0 > 1.1 (' . wp_date( 'Y-m-d', time() - 8 * DAY_IN_SECONDS ) . ')' ) );
	same( 'two plugins in two nights: it is the website, so the same', 'The website was too slow for updates on 2 days', $is( array( $line( 8, 'one' ), $line( 1, 'two' ) ) )['title'] );
	same( 'it went well later: over', null, $is( array( $line( 9, 'one' ), $line( 2, 'one' ), $line( 1, 'one', array( 'result' => 'updated', 'slow' => '' ) ) ) ) );
	same( 'too long ago', null, $is( array( $line( 40, 'one' ), $line( 1, 'one' ) ) ) );
	same( 'a line of before has no such word', null, $is( array( array_diff_key( $line( 8, 'one' ), array( 'slow' => 1 ) ), $line( 1, 'one' ) ) ) );

	$GLOBALS['options'] = array( GuardNgin_Update::BAD => array( 'plugin:guardngin/guardngin.php' => array( 'version' => '1.7.1', 'time' => time(), 'why' => 'x', 'tries' => 1, 'killed' => false, 'slow' => true ) ) );
	$again              = static function () {
		return GuardNgin_Way_Home::not_again( true, (object) array( 'plugin' => 'guardngin/guardngin.php', 'new_version' => '1.7.1' ) );
	};
	$one = $again();
	$GLOBALS['options'][ GuardNgin_Update::BAD ]['plugin:guardngin/guardngin.php']['time'] -= 8 * DAY_IN_SECONDS;
	same( 'WordPress does not try our own update every twelve hours either, and does after 7 days', array( false, true ), array( $one, $again() ) );
	// PHP was killed in it, again and again: each time closes the website.
	$kill = static function ( $tries, $days ) use ( $again ) {
		$GLOBALS['options'][ GuardNgin_Update::BAD ] = array( 'plugin:guardngin/guardngin.php' => array( 'version' => '1.7.1', 'time' => time() - $days * DAY_IN_SECONDS, 'why' => 'x', 'tries' => $tries, 'killed' => true, 'slow' => false ) );
		return $again();
	};
	same( 'our own update was killed: two times at once, after the third time in a week, and so on', array( true, true, false, false, true, false ), array( $kill( 1, 0 ), $kill( 2, 0 ), $kill( 3, 0 ), $kill( 3, 6 ), $kill( 3, 8 ), $kill( 4, 0 ) ) );
} );

group( 'together: All-In-One Security asks an outside service on every own request', static function () {
	$O    = 'GuardNgin_Own_Address';
	$aios = 'all-in-one-wp-security-and-firewall/wp-security.php';
	// The website itself: a request with the key arrives, from this address.
	$site = static function ( $from, $late = false ) use ( $O ) {
		$GLOBALS['server'] = static function ( $url, $args ) use ( $from, $late, $O ) {
			$GLOBALS['together_asked'][] = $url;
			$heads                       = isset( $args['headers'][ $O::HEAD ] ) ? $args['headers'][ $O::HEAD ] : '';
			$keep                        = $_SERVER;
			$_SERVER                     = array( 'REMOTE_ADDR' => $from, 'HTTP_X_GUARDNGIN_OWN' => $heads );
			null === $from || $O::heard();
			$_SERVER = $keep;
			return $late ? new WP_Error( 'x', 'cURL error 28: Operation timed out' ) : array( 'code' => 200, 'headers' => array(), 'body' => '' );
		};
	};
	$new = static function ( $from, $late = false, $on = true ) use ( $O, $aios, $site ) {
		$GLOBALS['options']        = array( 'active_plugins' => $on ? array( $aios ) : array() );
		$GLOBALS['together_asked'] = array();
		$site( $from, $late );
		return $O::own_questions();
	};
	$i = $new( '127.0.0.1' );
	same( 'it arrives as 127.0.0.1: a point for the team, no alarm', array( 1, 'speed-own-questions', 'info', 'team', 'All-In-One Security asks an outside service on every own request of this server' ), array( count( $i ), $i[0]['id'], $i[0]['status'], $i[0]['who'], $i[0]['title'] ) );
	same( 'it says what that costs, the line, and that a person writes it', array( true, true, true ), array( 0 === strpos( $i[0]['detail'], 'That can make the website up to 8 seconds slower.' ), false !== strpos( $i[0]['detail'], "define( 'AIOS_DISABLE_EXTERNAL_IP_ADDR', true );" ), false !== strpos( $i[0]['detail'], 'GuardNgin does not write it by itself.' ) ) );
	same( 'one question, to a page on which the plugin does not ask', array( 1, 1 ), array( count( $GLOBALS['together_asked'] ), preg_match( '~/wp-cron\.php(\?|$)~', $GLOBALS['together_asked'][0] ) ) );
	same( 'no address is kept', false, strpos( json_encode( $GLOBALS['options'] ), '127.0.0.1' ) );
	same( 'also as ::1', 1, count( $new( '::1' ) ) );
	same( 'a public address: nothing', array(), $new( '203.0.113.7' ) );
	same( 'another one inside the server: the plugin does not ask then', array(), $new( '10.0.0.5' ) );
	same( 'the plugin is not on: nothing, and nobody is asked', array( array(), array() ), array( $new( '127.0.0.1', false, false ), $GLOBALS['together_asked'] ) );
	$i = $new( null );
	same( 'the website does not say it: that is said, never "fine"', array( 1, 'info', 'team', 'never', 'Not known from which address the own requests of this server come' ), array( count( $i ), $i[0]['status'], $i[0]['who'], $i[0]['unknown'], $i[0]['title'] ) );
	same( 'and then slow is slow', false, $O::slows() );
	same( 'the answer came too late, but the website has written it down', 1, count( $new( '127.0.0.1', true ) ) );

	// Somebody else sends the header.
	$new( '203.0.113.7' );
	$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
	foreach ( array( 'no key' => '', 'a made-up key' => str_repeat( 'x', 40 ) ) as $name => $key ) {
		$_SERVER['HTTP_X_GUARDNGIN_OWN'] = $key;
		same( "from outside with $name: nothing is written", array( false, false ), array( $O::heard(), $O::slows( false ) ) );
	}
	$GLOBALS['together_key'] = '';
	$GLOBALS['server']       = static function ( $url, $args ) use ( $O ) {
		$GLOBALS['together_key'] = $args['headers'][ $O::HEAD ];
		return array( 'code' => 200, 'headers' => array(), 'body' => '' );
	};
	$GLOBALS['options']      = array( 'active_plugins' => array( $aios ) );
	$O::own_questions();
	$_SERVER['HTTP_X_GUARDNGIN_OWN'] = $GLOBALS['together_key'];
	same( 'the right key works once', array( true, false ), array( $O::heard(), $O::heard() ) );
	unset( $_SERVER['HTTP_X_GUARDNGIN_OWN'], $_SERVER['REMOTE_ADDR'] );

	// What the own rounds call slow.
	$t     = 'GuardNgin_Tools';
	$items = array(
		$t::item( 'content-slow', 'ask', 'Pages that give no answer within 12 seconds: 2', 'a, b. These are slow, not broken.' ),
		$t::item( 'speed-answer', 'ask', 'The home page answers in 9.1 seconds', 'Asked by the server itself.' ),
		$t::item( 'security-home-page', 'ask', 'The home page gives no answer within 12 seconds', 'Asked by the server itself.' ),
		$t::item( 'content-sitemap', 'ask', 'Addresses in the sitemap that do not open: 1', 'https://www.example.com/a.xml (no answer). Search engines get them from the sitemap.' ),
	);
	$bad   = array(
		$t::item( 'security-home-page', 'ask', 'The home page answers 500', 'Asked by the server itself.' ),
		$t::item( 'content-sitemap', 'ask', 'Addresses in the sitemap that do not open: 2', 'https://www.example.com/a.xml (no answer), https://www.example.com/b/ (404). Search engines get them from the sitemap.' ),
		$t::item( 'content-links', 'ask', 'Broken pages or links: 1', 'x (404)' ),
		$t::item( 'speed-answer', 'ok', 'The home page answers in 0.4 seconds' ),
	);
	$new( '127.0.0.1' );
	$calm = $O::calm( $items );
	same( 'slow: no fault of the website, and still to be seen by the team', array( array( 'info', 'info', 'info', 'info' ), array( 'team', 'team', 'team', 'team' ) ), array( array_column( $calm, 'status' ), array_column( $calm, 'who' ) ) );
	same( 'slow: each one says why nobody knows it', 4, count( array_filter( $calm, static function ( $i ) {
		return false !== strpos( $i['detail'], 'It is not known whether visitors wait too: All-In-One Security asks an outside service on every own request of this server.' );
	} ) ) );
	same( 'slow: the titles', array( 'Pages that were slow for the server itself: 2', 'The home page was slow for the server itself: 9.1 seconds', 'Not known whether the home page opens, it was too slow for the server itself', 'Not known whether the addresses in the sitemap open, they were too slow for the server itself' ), array_column( $calm, 'title' ) );
	same( 'nobody knows whether the home page and the sitemap open: that is said, never "fine"', array( null, null, 'try', 'try' ), array_map( static function ( $i ) {
		return isset( $i['unknown'] ) ? $i['unknown'] : null;
	}, $calm ) );
	same( 'everything else stays as it is', $bad, $O::calm( $bad ) );
	$new( '203.0.113.7' );
	same( 'a server that sees its public address: slow is slow', $items, $O::calm( $items ) );
	$new( '127.0.0.1', false, false );
	same( 'without the plugin too', $items, $O::calm( $items ) );

	// An update: the new version is slow twice, the old one by chance not.
	$new( '127.0.0.1' );
	$r = together_judge( array( 'new' => 'late', 'old' => 'good' ) );
	same( 'an update on such a server: slow is no proof against the new version', array( 'the login page needs too long, and All-In-One Security makes every own request of this server slower', array( true, true, false, false ) ), array( $r['why'], together_bad() ) );
	$GLOBALS['server'] = null;

	// The last one: a constant cannot go away again.
	define( 'AIOS_DISABLE_EXTERNAL_IP_ADDR', true );
	same( 'the line is there: nothing, and nobody is asked', array( array(), array(), $items ), array( $new( '127.0.0.1' ), $GLOBALS['together_asked'], $O::calm( $items ) ) );
	$GLOBALS['server'] = null;
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/up-slow' );
} );
