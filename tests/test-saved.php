<?php
/**
 * Tests: what GuardNgin does around an update of WP Rocket. Its own work happens while the website is closed and empties nothing, and after
 * it the saved pages are made new one by one. Lane 157.
 *
 * WP Rocket is a stand-in with its names, written after reading version 3.24.5. What only the real one can show is not proven here.
 * This is the last part of all tests, because these names stay for the rest of the run.
 *
 * @package GuardNgin
 */

$GLOBALS['people'] = array(); // Accounts of another part: its pages would be opened with a login, and nothing here has that.
defined( 'WP_ROCKET_VERSION' ) || define( 'WP_ROCKET_VERSION', '3.24.5' );
defined( 'WP_ROCKET_CONFIG_PATH' ) || define( 'WP_ROCKET_CONFIG_PATH', WP_CONTENT_DIR . '/wp-rocket-config/' );
defined( 'WP_ROCKET_CACHE_ROOT_PATH' ) || define( 'WP_ROCKET_CACHE_ROOT_PATH', WP_CONTENT_DIR . '/cache/' );
defined( 'WP_ROCKET_CACHE_PATH' ) || define( 'WP_ROCKET_CACHE_PATH', WP_CONTENT_DIR . '/cache/wp-rocket/' );
if ( ! function_exists( 'get_home_path' ) ) {
	function get_home_path() {
		return ABSPATH;
	}
}
if ( ! function_exists( 'user_trailingslashit' ) ) {
	function user_trailingslashit( $p ) {
		return trailingslashit( $p );
	}
}
is_file( ABSPATH . 'wp-admin/includes/file.php' ) || file_put_contents( ABSPATH . 'wp-admin/includes/file.php', '<?php' );
if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( $dir ) {
		return is_dir( $dir ) || mkdir( $dir, 0777, true );
	}
}

/** As the real one: it empties the saved pages unless the filter says no, makes its styles new, and writes its files outside of its folder. */
function rocket_upgrader() {
	if ( apply_filters( 'rocket_clean_domain_urls', array( home_url( '/' ) ) ) ) {
		GuardNgin_Pack::clear( WP_ROCKET_CACHE_PATH . 'www.example.com' );
	}
	GuardNgin_Pack::clear( WP_ROCKET_CACHE_ROOT_PATH . 'min/1' );
	saved_put( WP_ROCKET_CACHE_ROOT_PATH . 'min/1/new.css', 'new' );
	foreach ( saved_outside() as $file ) {
		file_put_contents( $file, 'new' );
	}
	if ( ! empty( $GLOBALS['saved_error'] ) ) {
		throw new Error( 'the table is not there' );
	}
	update_option( 'wp_rocket_settings', array( 'version' => WP_ROCKET_VERSION ) + (array) get_option( 'wp_rocket_settings', array() ) );
}

/** Files of WP Rocket outside of its folder. */
function saved_outside() {
	return array( WP_CONTENT_DIR . '/advanced-cache.php', ABSPATH . '.htaccess', WP_ROCKET_CONFIG_PATH . 'www.example.com.php' );
}

/**
 * Write a file, with its folder.
 *
 * @param string $file File.
 * @param string $text Content.
 * @param int    $time When.
 */
function saved_put( $file, $text, $time = 0 ) {
	is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0777, true );
	file_put_contents( $file, $text );
	$time && touch( $file, $time );
	clearstatcache();
}

/** Content of a file. Null = it is not there. */
function saved_get( $file ) {
	clearstatcache();
	return is_file( $file ) ? file_get_contents( $file ) : null;
}

/** Everything as it was before the update. Gives back the open update. */
function saved_site() {
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/cache' );
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
	$GLOBALS['saved_error'] = false;
	$GLOBALS['hooks']       = array();
	$GLOBALS['cron']        = array();
	$GLOBALS['wpdb']        = new Fake_Db();
	$GLOBALS['options']     = array( 'wp_rocket_settings' => array( 'version' => '3.23.5.1', 'cache_mobile' => 1 ) );
	$old = WP_CONTENT_DIR . '/guardngin/update/abcdefghijkl/old';
	mkdir( $old, 0777, true );
	foreach ( saved_outside() as $file ) {
		saved_put( $file, 'old' );
	}
	saved_put( WP_ROCKET_CACHE_ROOT_PATH . 'min/1/old.css', 'old' );
	saved_put( WP_ROCKET_CACHE_PATH . 'www.example.com/index-https.html', 'old', time() - HOUR_IN_SECONDS );
	return array( 'id' => 'abcdefghijkl', 'kind' => 'plugin', 'name' => GuardNgin_Update_Rocket::FILE, 'active' => true, 'from' => '3.23.5.1', 'to' => WP_ROCKET_VERSION, 'old' => $old );
}

/**
 * Saved pages from the version before, and a server that saves a page when somebody opens it.
 *
 * @param array $pages Files below the folder of the website.
 */
function saved_pages( $pages ) {
	saved_site();
	GuardNgin_Pack::clear( WP_ROCKET_CACHE_PATH . 'www.example.com' );
	foreach ( $pages as $file ) {
		saved_put( WP_ROCKET_CACHE_PATH . 'www.example.com/' . $file, 'old', time() - HOUR_IN_SECONDS );
	}
	$GLOBALS['saved_asked'] = array();
	$GLOBALS['saved_down']  = array(); // Paths that end with an error.
	$GLOBALS['server']      = static function ( $url, $args ) {
		$path  = (string) parse_url( $url, PHP_URL_PATH );
		$phone = false !== strpos( $args['user-agent'], 'iPhone' );
		if ( strpos( $url, 'guardngin_look=' ) ) {
			$path = 'look'; // Past the saved copies.
		} else {
			$GLOBALS['saved_asked'][] = $path . ( $phone ? ' phone' : '' );
		}
		if ( in_array( $path, $GLOBALS['saved_down'], true ) ) {
			return array( 'code' => 500, 'headers' => array(), 'body' => '' );
		}
		'look' === $path || saved_put( WP_ROCKET_CACHE_PATH . 'www.example.com' . rtrim( rawurldecode( $path ), '/' ) . '/index' . ( $phone ? '-mobile' : '' ) . '-https.html', 'new' );
		return array( 'code' => 200, 'headers' => array(), 'body' => '<html><body>x</body></html>' );
	};
}

/** The saved page with this name. */
function saved_page( $file ) {
	return saved_get( WP_ROCKET_CACHE_PATH . 'www.example.com/' . $file );
}

$saved_before = array( $GLOBALS['wpdb'], isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null );

group( 'saved: WP Rocket does its own work while the website is closed', static function () {
	$outside = static function () {
		return array_map( 'saved_get', saved_outside() );
	};
	$css     = static function () {
		return array( saved_get( WP_ROCKET_CACHE_ROOT_PATH . 'min/1/old.css' ), saved_get( WP_ROCKET_CACHE_ROOT_PATH . 'min/1/new.css' ), is_dir( WP_ROCKET_CACHE_ROOT_PATH . 'min/1.guardngin' ) );
	};
	$version = static function () {
		return get_option( 'wp_rocket_settings' )['version'];
	};
	// The stand-in can empty the saved pages: without GuardNgin they are gone.
	saved_site();
	rocket_upgrader();
	same( 'without care: all saved pages are gone at once', null, saved_page( 'index-https.html' ) );

	$open = saved_site();
	same( 'work: done', array( 'done', WP_ROCKET_VERSION ), array( GuardNgin_Update_Rocket::inside( $open ), $version() ) );
	same( 'work: the saved pages are there, with the styles that they load', array( 'old', array( 'old', null, false ) ), array( saved_page( 'index-https.html' ), $css() ) );
	same( 'work: its files outside are new', array( 'new', 'new', 'new' ), $outside() );
	same( 'work: a second time there is nothing to do', 'none', GuardNgin_Update_Rocket::inside( $open ) );
	same( 'way back: its files outside are as before', array( true, array( 'old', 'old', 'old' ) ), array( GuardNgin_Update_Rocket::back( $open ), $outside() ) );
	same( 'way back: once more changes nothing', array( true, array( 'old', 'old', 'old' ) ), array( GuardNgin_Update_Rocket::back( $open ), $outside() ) );
	same( 'way back: nothing of GuardNgin stays', array(), glob( WP_CONTENT_DIR . '/*' . GuardNgin_Update_Rocket::KEPT ) );

	// It ends with an error.
	$open = saved_site();
	$GLOBALS['saved_error'] = true;
	try {
		GuardNgin_Update_Rocket::inside( $open );
		$why = '';
	} catch ( Throwable $e ) {
		$why = $e->getMessage();
	}
	same( 'error: it is said, and the styles are back', array( 'the table is not there', array( 'old', null, false ), 'old' ), array( $why, $css(), saved_page( 'index-https.html' ) ) );
	same( 'error: the way back', array( true, array( 'old', 'old', 'old' ), '3.23.5.1' ), array( GuardNgin_Update_Rocket::back( $open ), $outside(), $version() ) );

	// PHP is killed while the styles are out of the way, and WP Rocket has made some new ones.
	$open = saved_site();
	GuardNgin_Update_Rocket::inside( $open );
	rename( WP_ROCKET_CACHE_ROOT_PATH . 'min/1', WP_ROCKET_CACHE_ROOT_PATH . 'min/1.guardngin' );
	saved_put( WP_ROCKET_CACHE_ROOT_PATH . 'min/1/new.css', 'new' );
	same( 'killed: the way back brings all of it', array( true, array( 'old', null, false ), array( 'old', 'old', 'old' ) ), array( GuardNgin_Update_Rocket::back( $open ), $css(), $outside() ) );

	// Not its turn.
	$open = saved_site();
	same( 'another version is loaded: later', array( 'later', 'old' ), array( GuardNgin_Update_Rocket::inside( array( 'to' => '3.25' ) + $open ), $outside()[0] ) );
	same( 'way back: of another plugin', true, GuardNgin_Update_Rocket::back( array( 'name' => 'x/x.php' ) + $open ) );
	$GLOBALS['stub_multisite'] = true;
	$net                       = GuardNgin_Update_Rocket::is( $open );
	$GLOBALS['stub_multisite'] = false;
	same( 'is it WP Rocket, and is it on?', array( true, false, false, false ), array( GuardNgin_Update_Rocket::is( $open ), GuardNgin_Update_Rocket::is( array( 'active' => false ) + $open ), GuardNgin_Update_Rocket::is( array( 'kind' => 'step' ) + $open ), $net ) );

	// In the request that updates.
	$ask = static function () {
		return apply_filters( 'rocket_clean_domain_urls', array( 'x' ) );
	};
	$GLOBALS['hooks'] = array();
	GuardNgin_Update_Rocket::hold();
	$got = array( $ask() );
	GuardNgin_Update_Rocket::free();
	$got[] = $ask();
	same( 'hold: nobody empties the pages, and after it everybody can', array( array(), array( 'x' ) ), $got );
} );

group( 'saved: the pages are made new one by one', static function () {
	$r    = 'GuardNgin_Update_Rocket';
	$next = static function () use ( $r ) {
		return isset( $GLOBALS['cron'][ $r::HOOK ] ) ? (int) round( ( $GLOBALS['cron'][ $r::HOOK ] - time() ) / 30 ) * 30 : null;
	};
	$from = time() - 10 * MINUTE_IN_SECONDS;
	saved_pages( array( 'index-https.html', 'index-https.html_gzip', 'about/index-https.html', 'about/team/index-https.html', 'zoo/index-https.html', 'zoo/index-mobile-https.html', '#search/index-https.html' ) );
	saved_put( WP_ROCKET_CACHE_PATH . 'www.example.com/fresh/index-https.html', 'fresh' );
	$r::begin( $from );
	same( 'pages: planned', 60, $next() );
	same( 'pages: wp-admin says it', array( 'info', 'team', true ), array( $r::points()[0]['status'], $r::points()[0]['who'], (bool) strpos( $r::points()[0]['detail'], 'Done so far: 0.' ) ) );
	$r::run();
	same( 'pages: the home page first, then the short addresses, a phone only where it has its own copy', array( '/', '/about/', '/zoo/', '/zoo/ phone', '/about/team/' ), $GLOBALS['saved_asked'] );
	same( 'pages: all are new', array( 'new', 'new', 'new', 'new', 'new' ), array( saved_page( 'index-https.html' ), saved_page( 'about/index-https.html' ), saved_page( 'about/team/index-https.html' ), saved_page( 'zoo/index-https.html' ), saved_page( 'zoo/index-mobile-https.html' ) ) );
	same( 'pages: the packed copy of before is not served any more', null, saved_page( 'index-https.html_gzip' ) );
	same( 'pages: others stay', array( 'old', 'fresh' ), array( saved_page( '#search/index-https.html' ), saved_page( 'fresh/index-https.html' ) ) );
	same( 'pages: it is over, and nothing stays behind', array( null, null, array() ), array( $r::now(), $next(), $r::points() ) );

	// The website breaks off.
	saved_pages( array( 'index-https.html', 'about/index-https.html', 'zoo/index-https.html' ) );
	$GLOBALS['saved_down'] = array( '/about/' );
	$r::begin( $from );
	$r::run();
	same( 'breaks off: the copy of before is back, and the next one is not tried', array( 'new', 'old', 'old', array( '/', '/about/' ) ), array( saved_page( 'index-https.html' ), saved_page( 'about/index-https.html' ), saved_page( 'zoo/index-https.html' ), $GLOBALS['saved_asked'] ) );
	same( 'breaks off: later', array( 600, 1, 1 ), array( $next(), $r::now()['done'], $r::now()['bad'] ) );
	$GLOBALS['saved_down'] = array();
	$r::run();
	same( 'breaks off: then it goes on', array( 'new', 'new', null ), array( saved_page( 'about/index-https.html' ), saved_page( 'zoo/index-https.html' ), $r::now() ) );

	saved_pages( array( 'index-https.html' ) );
	$GLOBALS['saved_down'] = array( 'look' );
	$r::begin( $from );
	$r::run();
	same( 'the home page does not open: no page is touched', array( array(), 'old', 600 ), array( $GLOBALS['saved_asked'], saved_page( 'index-https.html' ), $next() ) );
	for ( $n = 1; $n < $r::TRIES; $n++ ) {
		$r::run();
	}
	same( 'the home page does not open: after some tries it is over, and the copies of before are there', array( null, null, 'old' ), array( $r::now(), $next(), saved_page( 'index-https.html' ) ) );

	// PHP was killed while a page was made new.
	$k = $r::KEPT;
	saved_pages( array( "index-https.html$k", "about/index-https.html$k" ) );
	saved_put( WP_ROCKET_CACHE_PATH . 'www.example.com/about/index-https.html', 'made meanwhile' );
	same( 'killed: the copy is back, or a new one is there already', array( array( 'https://www.example.com/' ), 'old', null, 'made meanwhile', null ), array( array_column( $r::old( $from, 9 ), 'url' ), saved_page( 'index-https.html' ), saved_page( "index-https.html$k" ), saved_page( 'about/index-https.html' ), saved_page( "about/index-https.html$k" ) ) );

	// An address with other letters.
	saved_pages( array( 'über-uns/index-https.html' ) );
	same( 'an address with other letters', 'https://www.example.com/%C3%BCber-uns/', $r::old( $from, 1 )[0]['url'] );

	// Not at the same time as an update, and not for ever.
	saved_pages( array( 'index-https.html' ) );
	$r::begin( $from );
	update_option( GuardNgin_Update::JOB, array( 'kind' => 'plugin', 'name' => 'x/x.php', 'step' => 'pages', 'begun' => time() ) );
	$r::run();
	same( 'an update is prepared: not now', array( array(), 120 ), array( $GLOBALS['saved_asked'], $next() ) );
	delete_option( GuardNgin_Update::JOB );
	$lock = GuardNgin_Lock::take();
	$r::run();
	same( 'GuardNgin is at work: not now', array( array(), 120 ), array( $GLOBALS['saved_asked'], $next() ) );
	GuardNgin_Lock::give( $lock );
	$GLOBALS['options'][ $r::OPTION ]['until'] = time() - 1;
	$r::run();
	same( 'after some days it is over', array( array(), null, null ), array( $GLOBALS['saved_asked'], $r::now(), $next() ) );

	// After an update, and after an Undo.
	$line = array( 'kind' => 'plugin', 'name' => $r::FILE, 'active' => true, 'title' => 'WP Rocket', 'from' => '3.23.5.1', 'to' => '3.24.5', 'start' => time() - 60, 'end' => time() - 30, 'by' => 'night', 'hole' => true, 'result' => 'updated', 'why' => '', 'killed' => false, 'undo' => false, 'data' => '' );
	GuardNgin_Update::ended( 'bbbbbbbbbbbb', $line );
	same( 'after an update it begins', $line['end'], $r::now()['from'] );
	delete_option( $r::OPTION );
	GuardNgin_Update::ended( 'cccccccccccc', array( 'result' => 'back', 'why' => 'x' ) + $line );
	same( 'not after one that was taken back: the pages are from this version', null, $r::now() );
} );

if ( ! function_exists( 'wp_login_url' ) ) {
	function wp_login_url() {
		return home_url( '/wp-login.php' );
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts() {
		return array();
	}
}
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
defined( 'ARRAY_N' ) || define( 'ARRAY_N', 'ARRAY_N' );
if ( ! function_exists( 'wp_cache_flush' ) ) {
	function wp_cache_flush() {
		return true;
	}
}
if ( ! function_exists( 'get_users' ) ) {
	function get_users() {
		return array();
	}
}

/** The lock of WordPress for its own updates, in the real class that an Undo needs. */
if ( ! class_exists( 'WP_Upgrader', false ) ) {
	class WP_Upgrader {
		public static function create_lock() {
			return true;
		}
		public static function release_lock() {
			return true;
		}
	}
}

/**
 * A person puts the version before of WP Rocket back. Everything is real but the web server and the database: the packed version, the window,
 * the guard, the folders.
 *
 * @param string $how What the older version does with its own work: done, late or error.
 * @return array ok, the version in its settings, the version of its files, a saved page, the style that it loads, are the saved pages planned?
 */
function saved_undo( $how ) {
	saved_site();
	$GLOBALS['wpdb'] = new class() extends Fake_Db {
		public $base_prefix = 'wp_';
		public $kept        = array();
		public function prepare( $q, ...$a ) {
			return $q;
		}
		public function query( $q ) {
			$q = is_array( $q ) ? $q[0] : $q;
			if ( 0 === strpos( $q, 'INSERT INTO `wp_gnup_0`' ) ) {
				$this->kept = $GLOBALS['options']['wp_rocket_settings'];
			} elseif ( 0 === strpos( $q, 'INSERT INTO `wp_options`' ) ) {
				$GLOBALS['options']['wp_rocket_settings'] = $this->kept;
			}
			return 1;
		}
		public function get_results( $q = null ) {
			return array();
		}
		public function get_col( $q = null ) {
			return array();
		}
		public function get_row( $q = null ) {
			return array( 'x', 'CREATE TABLE `x` ( a )' );
		}
	};
	$file  = GuardNgin_Update_Rocket::FILE;
	$write = static function ( $version ) use ( $file ) {
		saved_put( WP_PLUGIN_DIR . '/' . $file, "<?php\n/*\nPlugin Name: WP Rocket\nVersion: $version\n*/\n" );
	};
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/wp-rocket' );
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
	$write( WP_ROCKET_VERSION );
	$pack = GuardNgin_Update::folder() . '/' . str_repeat( 'a', 32 ) . '-wp-rocket-' . WP_ROCKET_VERSION;
	$sum  = GuardNgin_Pack::sum( WP_PLUGIN_DIR . '/wp-rocket' );
	GuardNgin_Pack::make( WP_PLUGIN_DIR . '/wp-rocket', $pack, 0 );
	$write( '3.25.0' );
	$GLOBALS['plugins'][ $file ]                = array( 'Name' => 'WP Rocket', 'Version' => '3.25.0', 'UpdateURI' => '', 'PluginURI' => '' );
	$GLOBALS['options']['active_plugins']       = array( $file );
	$GLOBALS['options']['wp_rocket_settings']['version'] = '3.25.0';
	$GLOBALS['options'][ GuardNgin_Window::LOG ] = array( 'eeeeeeeeeeee' => array( 'kind' => 'plugin', 'name' => $file, 'title' => 'WP Rocket', 'from' => WP_ROCKET_VERSION, 'to' => '3.25.0', 'start' => time() - 900, 'end' => time() - 800, 'by' => 'night', 'result' => 'updated', 'why' => '', 'killed' => false, 'pack' => basename( $pack ), 'sum' => $sum, 'mode' => 0755, 'copies' => false, 'hole' => true, 'undo' => false, 'active' => true, 'data' => '', 'slow' => '' ) );
	$GLOBALS['server'] = static function ( $url, $args ) use ( $how ) {
		$open = GuardNgin_Guard::read( 'open' );
		$step = isset( $args['headers']['X-GuardNgin-Step'] ) ? $args['headers']['X-GuardNgin-Step'] : '';
		$json = static function ( $x ) {
			return array( 'code' => 200, 'headers' => array(), 'body' => json_encode( $x ) );
		};
		if ( 'prove' === $step ) {
			return $json( array( 'guardngin' => $open['id'] ) );
		}
		if ( strpos( $url, 'guardngin_step=' ) ) {
			$GLOBALS['saved_error'] = 'error' === $how;
			$GLOBALS['saved_held']  = apply_filters( 'rocket_clean_domain_urls', array( 'x' ) ); // In the request of the person, before the other one holds them too.
			try {
				$did = 'late' === $how ? 'later' : GuardNgin_Update_Rocket::inside( $open );
				return $json( array( 'guardngin' => $open['id'], 'how' => $did, 'why' => '' ) );
			} catch ( Throwable $e ) {
				return $json( array( 'guardngin' => $open['id'], 'how' => 'error', 'why' => $e->getMessage() ) );
			}
		}
		// The next page in wp-admin, in a request where GuardNgin holds nothing: WP Rocket sees another version than the last time.
		$is = get_file_data( WP_PLUGIN_DIR . '/' . GuardNgin_Update_Rocket::FILE, array( 'v' => 'Version' ) )['v'];
		if ( WP_ROCKET_VERSION === $is && get_option( 'wp_rocket_settings' )['version'] !== $is ) {
			$hooks            = $GLOBALS['hooks'];
			$GLOBALS['hooks'] = array();
			rocket_upgrader();
			$GLOBALS['hooks'] = $hooks;
		}
		return array( 'code' => 200, 'headers' => array(), 'body' => '<html><body><p>' . str_repeat( 'Some words on this page. ', 40 ) . '</p></body></html>' );
	};
	$r    = GuardNgin_Update_Points::press( 'undo|eeeeeeeeeeee' );
	$GLOBALS['saved_said'] = $r['message'];
	return array( $r['ok'], get_option( 'wp_rocket_settings' )['version'], get_file_data( WP_PLUGIN_DIR . '/' . $file, array( 'v' => 'Version' ) )['v'], saved_page( 'index-https.html' ), saved_get( WP_ROCKET_CACHE_ROOT_PATH . 'min/1/old.css' ), null !== GuardNgin_Update_Rocket::now() );
}

group( 'saved: an older WP Rocket does not empty all pages either', static function () {
	is_file( ABSPATH . 'wp-admin/includes/class-wp-upgrader.php' ) || saved_put( ABSPATH . 'wp-admin/includes/class-wp-upgrader.php', '<?php' );
	same( 'undo: the version before is there, the saved pages too, and they are made new one by one', array( true, WP_ROCKET_VERSION, WP_ROCKET_VERSION, 'old', 'old', true ), saved_undo( 'done' ) );
	same( 'undo: also in the request of the person nobody empties them meanwhile', array(), $GLOBALS['saved_held'] );
	same( 'undo: everybody can empty the pages after it', array( 'x' ), apply_filters( 'rocket_clean_domain_urls', array( 'x' ) ) );
	foreach ( array( 'late' => 'it was not ready in time', 'error' => 'the table is not there' ) as $how => $why ) {
		same( "undo: $how, so the new version stays, and nothing is lost", array( false, '3.25.0', '3.25.0', 'old', 'old', false ), saved_undo( $how ) );
		same( "undo: $how, and a person reads it", 'WP Rocket stays at version 3.25.0: its own work did not end well: ' . $why . '.', $GLOBALS['saved_said'] );
	}
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/wp-rocket' );
} );

GuardNgin_Pack::clear( WP_CONTENT_DIR . '/cache' );
GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
array_map( 'unlink', array_filter( saved_outside(), 'is_file' ) );
@rmdir( WP_ROCKET_CONFIG_PATH );
list( $GLOBALS['wpdb'], $GLOBALS['server'] ) = $saved_before;
$GLOBALS['cron']    = array();
$GLOBALS['options'] = array();
