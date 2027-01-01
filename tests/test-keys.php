<?php
/**
 * Tests of the login keys: All-In-One Security adds its own part to them, and that does not go together with a page cache.
 *
 * Before test-watch.php, which writes keys in the "wp-config.php" of the tests.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/rocket.php';

/** The two classes of All-In-One Security 5.5.1, only the used parts, with its names and its order. */
class Aios_Config {
	public $configs;
	public function load_config() {
		$this->configs = get_option( 'aio_wp_security_configs' );
		$this->configs = is_array( $this->configs ) ? $this->configs : array();
	}
	public function get_value( $key ) {
		return isset( $this->configs[ $key ] ) ? $this->configs[ $key ] : '';
	}
	public function set_value( $key, $value, $save = false ) {
		$this->configs[ $key ] = $value;
		return $save ? update_option( 'aio_wp_security_configs', $this->configs ) : true;
	}
}
class Aios {
	public $configs;
	public function __construct() {
		$this->configs = new Aios_Config();
		$this->configs->load_config();
		if ( '1' == $this->configs->get_value( 'aiowps_enable_salt_postfix' ) ) {
			add_filter( 'salt', array( $this, 'salt' ), 10, 2 );
		}
	}
	public function salt( $salt, $scheme ) {
		$all = $this->configs->get_value( 'aiowps_salt_postfixes' );
		return $salt . ( isset( $all[ $scheme ] ) ? $all[ $scheme ] : '' );
	}
}

/** The end of a request, with its answer. */
class Answered extends Exception {
	public $data;
	public function __construct( $data, $say = 'answered' ) {
		$this->data = $data;
		parent::__construct( $say );
	}
}
function wp_send_json( $data ) {
	throw new Answered( $data );
}
function wp_die( $text = '', $title = '', $args = array() ) {
	throw new Answered( null, isset( $args['response'] ) ? 'died ' . $args['response'] . ' ' . $text : 'answered' );
}

const KEYS_CONFIG = 'aio_wp_security_configs';
const KEYS_NAME   = 'aiowps_enable_salt_postfix';
const KEYS_TIMER  = 'aios_change_auth_keys_and_salt';

/** It is so many o'clock at the website now. */
function keys_clock( $hour ) {
	$ahead           = ( $hour + 24 - (int) gmdate( 'G' ) ) % 24;
	$GLOBALS['zone'] = sprintf( '%+03d:00', $ahead > 12 ? $ahead - 24 : $ahead );
}

/** A new request: every plugin starts again with the settings of now. */
function keys_request() {
	request();
	$GLOBALS['aio_wp_security'] = in_array( GuardNgin_Watch::SECURITY, get_option( 'active_plugins', array() ), true ) ? new Aios() : null;
	GuardNgin_Schedule::init();
	do_action( 'init' );
}

/**
 * Do something in another request, while the one of now goes on with its own hooks.
 *
 * @param callable $do Work.
 * @return mixed What it gives, or what it answered.
 */
function keys_elsewhere( $do ) {
	$keep = array( $_POST, $GLOBALS['hooks'], $GLOBALS['aio_wp_security'], $GLOBALS['memory'], $GLOBALS['wp_actions'] );
	try {
		keys_request();
		$out = $do();
	} catch ( Answered $e ) {
		$out = $e->data;
	}
	list( $_POST, $GLOBALS['hooks'], $GLOBALS['aio_wp_security'], $GLOBALS['memory'], $GLOBALS['wp_actions'] ) = $keep;
	return $out;
}

/**
 * A website with All-In-One Security and WP Rocket.
 *
 * @param array $more    Other options.
 * @param array $plugins Active plugins.
 */
function keys_site( $more = array(), $plugins = null ) {
	$GLOBALS['wpdb']      = new Fake_Db();
	$GLOBALS['main_site'] = true;
	$GLOBALS['cron']      = array( KEYS_TIMER => time() + DAY_IN_SECONDS );
	$GLOBALS['steps']     = array();
	$GLOBALS['asked']     = array();
	$GLOBALS['salt']      = '';
	$GLOBALS['http']      = array();
	$GLOBALS['wp_filter'] = &$GLOBALS['hooks'];
	keys_clock( 2 );
	is_dir( WP_CONTENT_DIR ) || mkdir( WP_CONTENT_DIR, 0755, true );
	file_put_contents( WP_CONTENT_DIR . '/advanced-cache.php', "<?php // WP Rocket.\n" );
	$GLOBALS['options']   = $more + array(
		// As on most websites: hours, and no name of a city. keys_clock() says which hours.
		'timezone_string' => '',
		'gmt_offset'     => 8,
		'active_plugins' => null === $plugins ? array( GuardNgin_Watch::SECURITY, 'wp-rocket/wp-rocket.php' ) : $plugins,
		KEYS_CONFIG      => array(
			'aiowps_disable_file_editing' => '1',
			KEYS_NAME                     => '1',
			'aiowps_salt_postfixes'       => array( 'auth' => 'aaa', 'secure_auth' => 'bbb', 'logged_in' => 'ccc', 'nonce' => 'ddd' ),
		),
		GuardNgin_Schedule::VERSION => GUARDNGIN_VERSION,
	);
	// The website answers in a request of its own. home = what the home page says while the setting is on, and off.
	$GLOBALS['home_says'] = array( 1 => 200, 0 => 200 );
	$GLOBALS['ajax_dead'] = false;
	$GLOBALS['ajax']      = static function ( $url, $args ) {
		$GLOBALS['asked'][] = $url;
		if ( $GLOBALS['ajax_dead'] && ( true === $GLOBALS['ajax_dead'] || $GLOBALS['ajax_dead'] === (int) keys_on() ) ) {
			return new WP_Error( 'x', 'timeout' );
		}
		$data = keys_elsewhere( static function () use ( $args ) {
			$_POST = $args['body'];
			GuardNgin_Check_Php::answer();
		} );
		return array( 'code' => null === $data ? 403 : 200, 'headers' => array(), 'body' => null === $data ? '' : json_encode( $data ) );
	};
	$GLOBALS['server']    = static function () {
		// This visitor's page is saved, with the form key of this moment.
		$GLOBALS['saved'][] = keys_on() ? 'old key' : 'new key';
		return array( 'code' => $GLOBALS['home_says'][ (int) keys_on() ], 'headers' => array(), 'body' => 'x' );
	};
	keys_request();
	$GLOBALS['steps'] = array();
}
function keys_on() {
	return ! empty( $GLOBALS['options'][ KEYS_CONFIG ][ KEYS_NAME ] );
}
/** The point as it is shown, or null. */
function keys_point() {
	foreach ( GuardNgin_Check_Security::aios() as $i ) {
		if ( 'security-aios-keys' === $i['id'] ) {
			return GuardNgin_Fixes::judge( $i );
		}
	}
	return null;
}
/** A round of the timer after the checks: the fixes, the points of All-In-One Security again, the end. */
function keys_night() {
	$R = 'GuardNgin_Runner';
	update_option( $R::RESULTS, array( 'security' => array( 'time' => time(), 'seconds' => 1, 'items' => array_map( static function ( $i ) {
		return $i + array( 'step' => 'aios', 'time' => time() );
	}, GuardNgin_Check_Security::aios() ) ) ) );
	update_option( $R::ROUND, array( 'started' => time(), 'kind' => 'daily', 'used' => 0, 'todo' => array(), 'stage' => 'check', 'again' => array(), 'left' => array() ) );
	for ( $n = 0; $n < 9; $n++ ) {
		if ( $R::work() ) {
			return array_column( $R::results()['security']['items'], 'status', 'id' );
		}
		keys_request();
	}
	return 'the round does not end';
}

/**
 * PHP is killed in the middle of the test, at the so-manieth question after the change. Nothing of this request runs any
 * more: the database stays as it is at this moment.
 *
 * @param callable $do Work.
 * @param callable $is Was the change made?
 * @param int      $at Which question.
 */
function keys_killed( $do, $is, $at = 1 ) {
	$left  = $at;
	$state = null;
	$were  = array( $GLOBALS['ajax'], $GLOBALS['server'] );
	foreach ( array( 'ajax', 'server' ) as $n => $name ) {
		$GLOBALS[ $name ] = static function ( ...$args ) use ( $were, $n, $is, &$left, &$state ) {
			if ( null === $state && $is() && 0 === --$left ) {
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
	if ( null === $state ) {
		same( 'killed: PHP was really killed', true, false );
		return;
	}
	list( $GLOBALS['options'], $GLOBALS['cron'] ) = $state;
	unset( $GLOBALS['options']['_transient_' . GuardNgin_Check_Php::TOKEN] );
	keys_request();
}

/**
 * Some time later: a visitor opens a page, then the timer runs what was planned.
 *
 * @param int $seconds So much later.
 * @return bool Was something planned?
 */
function keys_later( $seconds = 120 ) {
	$S = 'GuardNgin_Schedule';
	if ( isset( $GLOBALS['options'][ $S::FIX_OPEN ] ) ) {
		$GLOBALS['options'][ $S::FIX_OPEN ] -= $seconds;
	}
	keys_request();
	if ( ! isset( $GLOBALS['cron'][ $S::FIX_OPEN ] ) ) {
		return false;
	}
	unset( $GLOBALS['cron'][ $S::FIX_OPEN ] );
	do_action( $S::FIX_OPEN );
	return true;
}

group( 'keys: a page cache that does not work is no reason', static function () {
	keys_site();
	same( 'no cache: WP_CACHE is not there', array( null, false ), array( keys_point(), GuardNgin_Fixes::apply( 'aios-keys', 'automatic' )['ok'] ) );
	define( 'WP_CACHE', true );
	keys_site();
	same( 'no cache: now it is', 'fix', keys_point()['status'] );
	foreach ( array( 'gone' => null, 'of another plugin' => '<?php // Another cache.' ) as $what => $text ) {
		keys_site();
		null === $text ? unlink( WP_CONTENT_DIR . '/advanced-cache.php' ) : file_put_contents( WP_CONTENT_DIR . '/advanced-cache.php', $text );
		same( "no cache: its file is $what", array( null, false, true, array() ), array( keys_point(), GuardNgin_Fixes::apply( 'aios-keys', 'automatic' )['ok'], keys_on(), $GLOBALS['steps'] ) );
	}
} );

group( 'keys: PHP is killed after the change', static function () {
	$S   = 'GuardNgin_Schedule';
	$do  = static function () {
		GuardNgin_Fixes::apply( 'aios-keys', 'automatic' );
	};
	$off = static function () {
		return ! keys_on();
	};
	$events = static function () {
		return count( array_filter( GuardNgin_Events::all(), static function ( $e ) {
			return 'aios-keys' === $e['id'];
		} ) );
	};
	foreach ( array( 1, 2 ) as $at ) {
		keys_site();
		$was = array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] );
		keys_killed( $do, $off, $at );
		$line = GuardNgin_Fixes::log()[0];
		same( "killed $at: the setting is off, and the line knows the old value", array( false, false, array( 'next' => $was[1] ), array( 'on' => false ), 1 ), array( keys_on(), $line['ok'], $line['old'], $line['new'], preg_match( '~tests it again~', $line['message'] ) ) );
		same( "killed $at: a visitor a moment later does nothing", array( false, 0 ), array( keys_later( 5 ), $events() ) );
		$i = keys_point();
		same( "killed $at: no point that something is wrong, or to press", null, $i );
		$i = GuardNgin_Fixes::judge( GuardNgin_Tools::item( 'security-aios-keys', 'fix', 'x', 'As it was.', 'aios-keys' ), time() );
		same( "killed $at: an older point says that the test is not finished", array( 'info', '', 'GuardNgin is still testing this. As it was.' ), array( $i['status'], $i['fix'], $i['detail'] ) );
		// Another process works.
		$GLOBALS['wpdb']->rows[ GuardNgin_Lock::NAME ] = ( time() + 60 ) . '|other';
		$asked = count( $GLOBALS['asked'] );
		same( "killed $at: not at the same time as something else", array( true, 0, 0, true ), array( keys_later(), GuardNgin_Fixes::log()[0]['open'], count( $GLOBALS['asked'] ) - $asked, isset( $GLOBALS['cron'][ $S::FIX_OPEN ] ) && $GLOBALS['cron'][ $S::FIX_OPEN ] > time() + 60 ) );
		unset( $GLOBALS['wpdb']->rows[ GuardNgin_Lock::NAME ], $GLOBALS['cron'][ $S::FIX_OPEN ] );
		$GLOBALS['steps'] = array();
		same( "killed $at: later the timer does the test", true, keys_later() );
		$line = GuardNgin_Fixes::log()[0];
		same( "killed $at: done, with Undo", array( 1, true, false, false, 1 ), array( count( GuardNgin_Fixes::log() ), $line['ok'], isset( $line['open'] ), keys_on(), $events() ) );
		same( "killed $at: it says what happened", 1, preg_match( '~^PHP stopped during this fix, so GuardNgin tested it again later\. .*log in once more~', $line['message'] ) );
		same( "killed $at: the page cache is cleared, and no timer for new keys", array( 'pages', false ), array( end( $GLOBALS['steps'] ), isset( $GLOBALS['cron'][ KEYS_TIMER ] ) ) );
		same( "killed $at: nothing waits any more", array( false, false ), array( get_option( $S::FIX_OPEN ), keys_later() ) );
		same( "killed $at: Undo", array( true, $was ), array( GuardNgin_Fixes::undo( $line['key'] )['ok'], array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] ) ) );
	}
	// The website does not like the change.
	foreach ( array( 'the home page is broken' => 500, 'no answer' => null ) as $what => $code ) {
		keys_site();
		$was = array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] );
		keys_killed( $do, $off );
		$GLOBALS['home_says'][0] = $code;
		if ( ! $code ) {
			$GLOBALS['ajax_dead'] = 0;
		}
		$GLOBALS['ajax_dead'] = $code ? false : 0;
		$inner                = $GLOBALS['ajax'];
		$GLOBALS['ajax']      = static function ( $url, $args ) use ( $inner, $code ) {
			return $code || keys_on() ? $inner( $url, $args ) : new WP_Error( 'x', 'timeout' );
		};
		keys_later();
		$line = GuardNgin_Fixes::log()[0];
		same( "killed, $what: put back, and it says so", array( false, 1, $was, false ), array( $line['ok'], preg_match( '~on again, as before~', $line['message'] ), array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] ), isset( $line['open'] ) ) );
		same( "killed, $what: a person reads it, and without an answer the next night tries it first", array( $code ? 'ask' : 'fix', 1 ), array( keys_point()['status'], preg_match( '~did not work: PHP stopped during~', keys_point()['detail'] ) ) );
	}
	// Somebody switched it on again before the test came.
	keys_site();
	$was = array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] );
	keys_killed( $do, $off );
	list( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] ) = $was;
	$asked = count( $GLOBALS['asked'] );
	keys_later();
	$line = GuardNgin_Fixes::log()[0];
	same( 'killed, and somebody switched it on: nothing to test, nothing is changed', array( false, 1, $was, $asked ), array( $line['ok'], preg_match( '~The setting is on, as before\.$~', $line['message'] ), array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] ), count( $GLOBALS['asked'] ) ) );
	// Killed again and again in the later test.
	keys_site();
	$was = array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] );
	keys_killed( $do, $off );
	for ( $n = 0; $n < 3; $n++ ) {
		keys_killed( static function () use ( $S ) {
			$GLOBALS['options'][ $S::FIX_OPEN ] -= 120;
			keys_request();
			unset( $GLOBALS['cron'][ $S::FIX_OPEN ] );
			do_action( $S::FIX_OPEN );
		}, $off );
		// The lock of the one that was killed ends after some time.
		unset( $GLOBALS['wpdb']->rows[ GuardNgin_Lock::NAME ] );
	}
	keys_later();
	same( 'killed for ever: put back without a test', array( false, $was, false ), array( GuardNgin_Fixes::log()[0]['ok'], array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] ), get_option( $S::FIX_OPEN ) ) );
	// An error of another plugin in the test, but PHP lives.
	keys_site();
	$inner           = $GLOBALS['ajax'];
	$once            = 0;
	$GLOBALS['ajax'] = static function ( $url, $args ) use ( $inner, &$once ) {
		if ( ! keys_on() && ! $once++ ) {
			throw new Error( 'another plugin' );
		}
		return $inner( $url, $args );
	};
	$r = GuardNgin_Fixes::apply( 'aios-keys', 'automatic' );
	same( 'an error in the test: tested once more at once', array( true, true, false ), array( $r['ok'], GuardNgin_Fixes::log()[0]['ok'], get_option( $S::FIX_OPEN ) ) );
	// The same error every time: then the setting comes back too.
	keys_site();
	$was             = array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] );
	$inner           = $GLOBALS['ajax'];
	$GLOBALS['ajax'] = static function ( $url, $args ) use ( $inner ) {
		if ( ! keys_on() ) {
			throw new Error( 'another plugin' );
		}
		return $inner( $url, $args );
	};
	$do();
	$tries = array( GuardNgin_Fixes::log()[0]['open'] );
	for ( $n = 0; $n < 6 && keys_later(); $n++ ) {
		$tries[] = isset( GuardNgin_Fixes::log()[0]['open'] ) ? GuardNgin_Fixes::log()[0]['open'] : 'closed';
	}
	same( 'an error in every test: three times, then it is on again', array( array( 1, 2, 3, 'closed' ), false, $was ), array( $tries, GuardNgin_Fixes::log()[0]['ok'], array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] ) ) );
	// Another plugin stops with an error when it hears of the change. The value is saved by then.
	keys_site();
	$was = array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] );
	add_action( 'update_option_' . KEYS_CONFIG, static function () {
		throw new Error( 'another plugin' );
	} );
	$do();
	same( 'an error after the setting was saved: done all the same', array( true, false ), array( GuardNgin_Fixes::log()[0]['ok'], keys_on() ) );
	same( 'an error after the setting was saved: Undo too', array( true, $was ), array( GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] )['ok'], array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] ) ) );
	// Also putting it back stops every time: not for ever.
	keys_site();
	keys_killed( $do, $off );
	$GLOBALS['options'][ GuardNgin_Fixes::LOG ][0] = array( 'fix' => 'innodb', 'old' => array(), 'new' => array( 'tables' => array( 'wp_a' ) ) ) + GuardNgin_Fixes::log()[0];
	$GLOBALS['wpdb']                               = new class() extends Fake_Db {
		public $base_prefix = 'wp_';
		public function get_results( $q = null ) {
			throw new Error( 'the database is gone' );
		}
	};
	for ( $n = 0; $n < 20 && keys_later(); $n++ ) {
		$tries = isset( GuardNgin_Fixes::log()[0]['open'] ) ? $n + 1 : $tries;
	}
	$GLOBALS['wpdb'] = new Fake_Db();
	$line            = GuardNgin_Fixes::log()[0];
	same( 'an error every time, also when it is put back: it ends, and says it', array( 7, 6, false, false, 1, false ), array( $n, $tries, $line['ok'], isset( $line['open'] ), preg_match( '~could not put the old value back\. Look at the type of these tables in the database: wp_a\. And open the website once\.$~', $line['message'] ), get_option( $S::FIX_OPEN ) ) );
	// The sentence says for every fix what a person has to look at.
	foreach ( array(
		'aios-keys'     => array( array( 'next' => 0 ), array( 'on' => false ), 'the setting of All-In-One Security: WP Security > User Security > Salt' ),
		'visitor-files' => array( array(), array( 'folders' => array( 'wpforms', 'elementor' ) ), 'the file .htaccess in these folders: uploads/wpforms, uploads/elementor' ),
		'innodb'        => array( array(), array( 'tables' => array( 'wp_a', 'wp_b' ) ), 'the type of these tables in the database: wp_a, wp_b' ),
		'config-rights' => array( array(), array( 'files' => 1 ), 'the rights of the file wp-config.php' ),
		'file-rights'   => array( array(), array( 'files' => 3 ), 'the rights of the files and folders of WordPress' ),
		'copies-close'  => array( array(), array( 'folders' => array( 'aiowps_backups' ) ), 'the file .htaccess in these folders of wp-content: aiowps_backups, uploads/aios' ),
		'rocket-cdn-off' => array( array( 'cdn' => 1 ), array( 'cdn' => 0 ), 'the CDN in WP Rocket: Settings > WP Rocket > CDN' ),
		'gallery-defer' => array( array( 'pages' => array( 4 => null ) ), array( 'pages' => array( 4 ), 'see' => array( 4 ) ), 'the box "Load JavaScript deferred" in the editor of the pages with a gallery' ),
		'https-files'   => array( array( 'guardngin_out_https' => false ), array( 'guardngin_out_https' => '1' ), 'a page with images' ),
		'still-start'   => array( array( 'guardngin_out_still' => false ), array( 'guardngin_out_still' => '7' ), 'the first part of the home page' ),
		'videos-later'  => array( array( 'guardngin_out_videos' => false ), array( 'guardngin_out_videos' => '1' ), 'a page with a video' ),
		// lane zoom.
		'access-help'   => array( array( 'guardngin_out_access' => false ), array( 'guardngin_out_access' => '1' ), 'the home page on a phone' ),
		'robot-off'     => array( array( 'guardngin_out_robot' => false ), array( 'guardngin_out_robot' => '1' ), 'a page with a form' ),
		// lane memory
		// lane values
		'raise-values'  => array( array(), array( 'was' => array( 'max_input_vars' => '1000' ), 'keys' => array( 'max_input_vars' ), 'here' => array( 'can' => array(), 'server' => array(), 'ini' => array( '.user.ini', 300 ) ), 'block' => '', 'time' => 1, 'pages' => array(), 'shaky' => false ), 'the lines of GuardNgin in the file .user.ini' ),
		'more-memory'   => array( array(), array( 'way' => 'file', 'was' => '128M' ), 'the file guardngin-memory.php in wp-content/mu-plugins, and the lines of GuardNgin in the file .user.ini' ),
		// lane maintenance
		'update-page'   => array( array( 'page' => 'none' ), array( 'page' => 1 ), 'the file maintenance.php in wp-content' ),
		// lane names
		'editor-off'    => array( array(), array( 'editor' => 1 ), 'Plugins > Plugin File Editor: is it there?' ),
		'public-name'   => array( array(), array( 'people' => array( 1 => 'x' ) ), 'the names under Users' ),
		// lane copyright-year
		'copyright-year' => array( array(), array( 'copy' => 'x', 'year' => 2027 ), 'the copyright line at the end of the home page' ),
	) as $id => list( $old, $new, $say ) ) {
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array( array( 'key' => 'k', 'time' => time(), 'fix' => $id, 'by' => 'automatic', 'ok' => false, 'message' => 'x', 'old' => $old, 'new' => $new, 'undone' => 0, 'open' => 2 * GuardNgin_Fixes::TRIES ) );
		GuardNgin_Fixes::finish_open();
		$line = GuardNgin_Fixes::log()[0];
		same( "six stops, $id: it names the place", array( false, 1 ), array( isset( $line['open'] ), preg_match( '~ Look at ' . preg_quote( $say, '~' ) . '\. And open~', $line['message'] ) ) );
	}
	same( 'six stops: every fix that can stay open has its sentence', array_keys( GuardNgin_Fixes::FINISH ), array_keys( GuardNgin_Fixes::LOOK ) );
	// The page History: a line that is still open is no failure.
	$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array();
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-ui.php';
	foreach ( array( 'open' => array( array( 'open' => 1 ), 0 ), 'closed' => array( array(), 1 ), 'done' => array( array( 'ok' => true ), 0 ) ) as $what => list( $more, $want ) ) {
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array( $more + array( 'key' => 'k', 'time' => time(), 'fix' => 'innodb', 'by' => 'automatic', 'ok' => false, 'message' => 'The message of it.', 'old' => null, 'new' => null, 'undone' => 0 ) );
		ob_start();
		require GUARDNGIN_DIR . 'admin/tab-history.php';
		$html = ob_get_clean();
		same( "History, a line that is $what", array( 1, $want ), array( substr_count( $html, 'The message of it' ), substr_count( $html, 'gn-new">Did not work<' ) ) );
	}
	// Before the change nothing is open.
	keys_site();
	$GLOBALS['refuse'] = GuardNgin_Fixes::LOG;
	$r                 = GuardNgin_Fixes::apply( 'aios-keys', 'automatic' );
	unset( $GLOBALS['refuse'] );
	same( 'the old value cannot be written down: nothing is changed', array( false, true ), array( $r['ok'], keys_on() ) );
	// The next try, by a person, finishes the first one.
	keys_site();
	keys_killed( $do, $off );
	$r = GuardNgin_Fixes::apply( 'aios-keys' );
	same( 'a click finishes the open one', array( true, 1, true ), array( $r['ok'], count( GuardNgin_Fixes::log() ), GuardNgin_Fixes::log()[0]['ok'] ) );
	// Switched off in the middle.
	keys_site();
	keys_killed( $do, $off );
	$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads';
	// Visitors come while it is tested, and their requests plan what they see: other keys, and an old open line.
	$inner           = $GLOBALS['ajax'];
	$visits          = 0;
	$early           = null;
	$GLOBALS['cron'] = array( $S::HOOK => 5, $S::PART => 5, 'puc_cron_check_updates-guardngin' => 5 ) + $GLOBALS['cron'];
	$GLOBALS['ajax'] = static function ( $url, $args ) use ( $inner, &$visits, &$early, $S ) {
		$early = $visits++ ? $early : preg_grep( '~guardngin~', array_keys( $GLOBALS['cron'] ) );
		// The request that switches GuardNgin off has the list from its beginning in both places where WordPress keeps it.
		$GLOBALS['cron_seen'] = array( 'alloptions' => array(), 'cron' => array() );
		foreach ( array( $S::FIX_OPEN, $S::KEYS, $S::PART, $S::HOOK, 'puc_cron_check_updates-guardngin' ) as $h ) {
			$GLOBALS['cron'][ $h ] = time();
		}
		return $inner( $url, $args );
	};
	$S::deactivate();
	same( 'GuardNgin is switched off: no timer starts something while it is tested, and none stays', array( array(), array() ), array( $early, preg_grep( '~guardngin~', array_keys( $GLOBALS['cron'] ) ) ) );
	unset( $GLOBALS['cron_seen'] );
	same( 'GuardNgin is switched off: first the test', array( true, false, false ), array( GuardNgin_Fixes::log()[0]['ok'], isset( $GLOBALS['cron'][ $S::FIX_OPEN ] ), isset( $GLOBALS['wpdb']->rows[ GuardNgin_Lock::NAME ] ) ) );
	GuardNgin_Quiet::over( false );
	// Another request is in the middle of this test at the same moment.
	keys_site();
	keys_killed( $do, $off );
	$GLOBALS['wpdb']->rows[ GuardNgin_Lock::NAME ] = ( time() + 60 ) . '|other';
	$was   = array( $GLOBALS['options'][ KEYS_CONFIG ], GuardNgin_Fixes::log()[0] );
	$asked = count( $GLOBALS['asked'] );
	$S::deactivate();
	GuardNgin_Quiet::over( false );
	same( 'switched off while it is tested: nothing is touched, the note stays', array( $was, $asked, true, false ), array( array( $GLOBALS['options'][ KEYS_CONFIG ], GuardNgin_Fixes::log()[0] ), count( $GLOBALS['asked'] ), (bool) get_option( $S::FIX_OPEN ), isset( $GLOBALS['cron'][ $S::FIX_OPEN ] ) ) );
	unset( $GLOBALS['wpdb']->rows[ GuardNgin_Lock::NAME ] );
	same( 'switched on again: then it ends', array( true, true, false ), array( keys_later(), GuardNgin_Fixes::log()[0]['ok'], get_option( $S::FIX_OPEN ) ) );
} );

group( 'keys: after the change', static function () {
	// Another request plans the timer once more.
	keys_site();
	GuardNgin_Fixes::apply( 'aios-keys', 'automatic' );
	$GLOBALS['cron'][ KEYS_TIMER ] = time() + 100;
	keys_request();
	GuardNgin_Runner::begin( 'daily' );
	same( 'after: the next round takes the timer out once more', false, isset( $GLOBALS['cron'][ KEYS_TIMER ] ) );
	keys_site();
	$GLOBALS['options'][ KEYS_CONFIG ][ KEYS_NAME ] = '';
	GuardNgin_Runner::begin( 'daily' );
	same( 'after: not when GuardNgin did not switch it off', true, isset( $GLOBALS['cron'][ KEYS_TIMER ] ) );
	keys_site();
	GuardNgin_Fixes::apply( 'aios-keys', 'automatic' );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	GuardNgin_Runner::begin( 'daily' );
	same( 'after: nor after Undo', true, isset( $GLOBALS['cron'][ KEYS_TIMER ] ) );
	keys_site();
	$GLOBALS['options'][ KEYS_CONFIG ][ KEYS_NAME ] = '';
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ]     = array( 'aios-keys' => array( 'why' => 'failed', 'time' => time() - 9, 'message' => 'x', 'until' => 0 ) );
	GuardNgin_Runner::begin( 'daily' );
	same( 'after: nor when a person switched it off later', true, isset( $GLOBALS['cron'][ KEYS_TIMER ] ) );
	// The result is older than the fix.
	keys_site();
	$R = 'GuardNgin_Runner';
	update_option( $R::RESULTS, array( 'security' => array( 'time' => time() - 60, 'seconds' => 1, 'items' => GuardNgin_Check_Security::aios() ) ) );
	GuardNgin_Fixes::apply( 'aios-keys', 'automatic' );
	$i = array_column( $R::results()['security']['items'], null, 'id' )['security-aios-keys'];
	same( 'after: before the next check nobody has changed it back', array( 'info', 0, 1 ), array( $i['status'], preg_match( '~changed it back~', $i['detail'] ), preg_match( '~^GuardNgin did this on .* The next check looks at it again\.~', $i['detail'] ) ) );
} );

group( 'keys: what is night here', static function () {
	$S    = 'GuardNgin_Schedule';
	$zone = static function ( $name, $offset, $php, $db ) {
		keys_site();
		$GLOBALS['options']['timezone_string'] = $name;
		$GLOBALS['options']['gmt_offset']      = $offset;
		$GLOBALS['zone']                       = $name ? $name : sprintf( '%+03d:00', $offset );
		ini_set( 'date.timezone', $php );
		$GLOBALS['wpdb']->minutes = $db;
	};
	// It is 18:30 UTC, so 02:30 in Kuala Lumpur.
	$at  = gmmktime( 18, 30, 0, 12, 30, 2026 );
	$day = gmmktime( 2, 30, 0, 12, 30, 2026 );
	$had = ini_get( 'date.timezone' );
	foreach ( array(
		'a city'                                        => array( 'Asia/Kuala_Lumpur', 8, 'UTC', 0, true, false ),
		'only hours, as on most websites'               => array( '', 8, 'UTC', 0, true, false ),
		'hours as text'                                 => array( '', '8', 'UTC', 0, true, false ),
		'half hours'                                    => array( '', 5.5, 'UTC', 0, false, false ),
		'UTC by choice'                                 => array( 'UTC', 0, 'UTC', 480, false, true ),
		'nobody set it, PHP knows'                      => array( '', 0, 'Asia/Kuala_Lumpur', 0, true, false ),
		'nobody set it, only the server knows'          => array( '', 0, 'UTC', 480, true, false ),
		'nobody set it, and the server is on UTC'       => array( '', 0, 'UTC', 0, false, false ),
		'nobody set it, and the database says nothing'  => array( '', 0, 'Etc/UTC', null, false, false ),
	) as $what => list( $name, $offset, $php, $db, $night, $utc ) ) {
		$zone( $name, $offset, $php, $db );
		same( "night: $what", array( $night, $utc ), array( $S::is_quiet( $at ), $S::is_quiet( $day ) ) );
	}
	// The round goes by the same time. Round and old pictures work at some night anyway, also when nobody knows the right one.
	$local = static function ( $offset ) use ( $S, $at ) {
		$next = $S::next( $at + 12 * HOUR_IN_SECONDS );
		return array( (int) gmdate( 'G', $next + $offset * HOUR_IN_SECONDS ) >= 1 && (int) gmdate( 'G', $next + $offset * HOUR_IN_SECONDS ) < 6, $S::is_night( $next ), $S::is_quiet( $next ) );
	};
	$zone( 'Asia/Kuala_Lumpur', 8, 'UTC', 0 );
	$when = $S::next( $at );
	foreach ( array( 'only hours, as on most websites' => array( '', 8, 'UTC', 0 ), 'only hours, and the server has others' => array( '', 8, 'Europe/Berlin', 60 ), 'nobody set it, only the server knows' => array( '', 0, 'UTC', 480 ), 'nobody set it, PHP knows' => array( '', 0, 'Asia/Kuala_Lumpur', 0 ) ) as $what => $c ) {
		$zone( ...$c );
		same( "round: $what", array( $when, array( true, true, true ) ), array( $S::next( $at ), $local( 8 ) ) );
	}
	$zone( '', 0, 'UTC', 0 );
	same( 'round: nobody knows it, then the night of WordPress as before', array( true, true, false ), $local( 0 ) );
	$week = static function () use ( $S, $when ) {
		$out = '';
		for ( $n = 0; $n < 7; $n++ ) {
			$out .= $S::kind( $when + $n * DAY_IN_SECONDS )[0];
		}
		return $out;
	};
	update_option( $S::LAST, array( 'weekly' => $when - DAY_IN_SECONDS ) );
	$zone( '', 8, 'UTC', 0 );
	update_option( $S::LAST, array( 'weekly' => $when - DAY_IN_SECONDS ) );
	$one = $week();
	$zone( '', 0, 'UTC', 480 );
	update_option( $S::LAST, array( 'weekly' => $when - DAY_IN_SECONDS ) );
	same( 'round: the complete one on the same day', array( 1, $one ), array( preg_match( '~w~', $one ), $week() ) );
	$zone( '', 0, 'UTC', 480 );
	same( 'night: the round comes at night there, so it is done by itself', 'fix', keys_point()['status'] );
	// Nobody knows it: a person decides.
	$zone( '', 0, 'UTC', 0 );
	$i = keys_point();
	same( 'night: nobody knows it, so there is a button', array( 'ask', 'aios-keys', 1 ), array( $i['status'], $i['fix'], preg_match( '~Settings > General~', $i['detail'] ) ) );
	keys_night();
	same( 'night: and nothing by itself', array( true, array() ), array( keys_on(), GuardNgin_Fixes::log() ) );
	$zone( '', 0, 'UTC', 0 );
	same( 'night: the button works', array( true, false ), array( GuardNgin_Fixes::apply( 'aios-keys' )['ok'], keys_on() ) );
	// A point of the version before, which did not know this: the time of WordPress says night, and nobody has set it.
	$zone( '', 0, 'UTC', 0 );
	$fix = static function () {
		keys_clock( 2 );
		update_option( GuardNgin_Runner::RESULTS, array( 'security' => array( 'time' => time(), 'items' => array( GuardNgin_Tools::item( 'security-aios-keys', 'fix', 'x', 'x', 'aios-keys' ) ) ) ) );
		GuardNgin_Runner::$timed = true;
		GuardNgin_Fixes::next();
		GuardNgin_Runner::$timed = false;
		return keys_on();
	};
	same( 'night: an older point does not help', array( true, true ), array( $fix(), GuardNgin_Schedule::is_night() ) );
	$GLOBALS['options']['gmt_offset'] = 8;
	same( 'night: with hours it does', false, $fix() );
	$zone( '', 8, 'UTC', 0 );
	same( 'night: only hours, GuardNgin does it', 'fix', keys_point()['status'] );
	ini_set( 'date.timezone', $had );
} );

group( 'keys: what GuardNgin signed stays its own', static function () {
	$W    = 'GuardNgin_Watch';
	$look = static function () use ( $W ) {
		return keys_elsewhere( static function () use ( $W ) {
			$W::compare( array( 'plugins' => array( 'a' => 1 ) ), time() );
			return $W::alarm();
		} );
	};
	same( 'signed: this website has no keys in wp-config.php', '', $W::keys() );
	keys_site();
	same( 'signed: the first picture', false, $look() );
	$GLOBALS['options'][ KEYS_CONFIG ]['aiowps_salt_postfixes']['auth'] = 'other';
	same( 'signed: the week after, with new keys of All-In-One Security', false, $look() );
	$GLOBALS['options'][ KEYS_CONFIG ][ KEYS_NAME ] = '';
	same( 'signed: a person switched it off in All-In-One Security', false, $look() );
	$GLOBALS['options'][ KEYS_CONFIG ][ KEYS_NAME ] = '1';
	same( 'signed: and on again', false, $look() );
	$GLOBALS['options'][ $W::OPTION ]['parts']['plugins'] = array( 'a' => 1, 'evil' => 1 );
	same( 'signed: a changed picture is still an alarm', true, $look() );
	// Signed by an older version, with the part of All-In-One Security in it.
	keys_site();
	$look();
	$old = static function ( $name ) {
		$data = get_option( $name );
		unset( $data['sig'] );
		$data['sig'] = hash_hmac( 'sha256', $name . '|1|' . serialize( $data ), wp_salt() );
		update_option( $name, $data );
	};
	$old( $W::OPTION );
	null === get_option( $W::NOTES, null ) || $old( $W::NOTES );
	same( 'signed: by an older version', false, $W::alarm() );
	$GLOBALS['stub_admin']                      = true;
	$GLOBALS['options'][ GuardNgin_Schedule::VERSION ] = '1.3.2';
	keys_request();
	$GLOBALS['options'][ KEYS_CONFIG ][ KEYS_NAME ] = '';
	same( 'signed: the update signs it again, so it holds without that part', false, $look() );
	// The fix does it too: something can have been signed the old way since the update.
	keys_site();
	$look();
	$old( $W::OPTION );
	same( 'signed: the fix works', true, GuardNgin_Fixes::apply( 'aios-keys', 'automatic' )['ok'] );
	same( 'signed: the fix signs it again before the change', false, $look() );
	// Somebody has changed it past WordPress. GuardNgin never signs that, not with an update and not with the fix.
	foreach ( array( 'update', 'fix' ) as $what ) {
		foreach ( array( false, true ) as $older ) {
			keys_site();
			$look();
			$older && $old( $W::OPTION );
			$GLOBALS['options'][ $W::OPTION ]['parts']['plugins'] = array( 'a' => 1, 'evil' => 1 );
			$sig = $GLOBALS['options'][ $W::OPTION ]['sig'];
			if ( 'update' === $what ) {
				$GLOBALS['options'][ GuardNgin_Schedule::VERSION ] = '1.3.2';
				keys_request();
				same( "signed, $what: it ran", GUARDNGIN_VERSION, get_option( GuardNgin_Schedule::VERSION ) );
			} else {
				same( "signed, $what: it ran", true, GuardNgin_Fixes::apply( 'aios-keys', 'automatic' )['ok'] );
			}
			same( "signed, $what: a changed picture is not signed", array( $sig, true ), array( $GLOBALS['options'][ $W::OPTION ]['sig'], $look() ) );
		}
	}
} );

group( 'keys: only the one who asks gets the answer', static function () {
	keys_site();
	$P      = 'GuardNgin_Check_Php';
	$answer = static function ( $post, $token ) use ( $P ) {
		return keys_elsewhere( static function () use ( $post, $token, $P ) {
			unset( $GLOBALS['options'][ '_transient_' . $P::TOKEN ] );
			null === $token || set_transient( $P::TOKEN, $token, 60 );
			$_POST = $post;
			$P::answer();
		} );
	};
	$key = str_repeat( 'k', 40 );
	$sum = hash( 'sha256', $key );
	foreach ( array(
		'nobody has asked'        => array( array( 'key' => $key ), null ),
		'nobody, and an empty key' => array( array( 'key' => '' ), '' ),
		'no key'                  => array( array(), $sum ),
		'an empty key'            => array( array( 'key' => '' ), hash( 'sha256', '' ) ),
		'a wrong key'             => array( array( 'key' => 'x' . $key ), $sum ),
		'the sum of the key'      => array( array( 'key' => $sum ), $sum ),
	) as $what => list( $post, $token ) ) {
		same( "answer: $what", null, $answer( $post, $token ) );
	}
	$is = $answer( array( 'key' => $key ), $sum );
	same( 'answer: the right key', array( PHP_VERSION, true ), array( $is['version'], $is['login_keys'] ) );
	same( 'answer: as which user PHP runs', getmyuid(), $is['rights']['uid'] );
	// The real way, both ends: the key works while ask() waits, and not afterwards.
	$seen            = array();
	$inner           = $GLOBALS['ajax'];
	$GLOBALS['ajax'] = static function ( $url, $args ) use ( $inner, &$seen ) {
		$seen[] = $args['body']['key'];
		$first  = $inner( $url, $args );
		$twice  = $inner( $url, $args )['code']; // lane 155: somebody else with the same key, while ask() still waits.
		same( 'answer: the key works once', array( 200, 403 ), array( $first['code'], $twice ) );
		return $first;
	};
	same( 'answer: ask() gets it', PHP_VERSION, $P::ask()['version'] );
	same( 'answer: the key is over then', array( 1, null ), array( count( $seen ), keys_elsewhere( static function () use ( $seen, $P ) {
		$_POST = array( 'key' => $seen[0] );
		$P::answer();
	} ) ) );
} );

group( 'keys: the point', static function () {
	keys_site();
	$i = keys_point();
	same( 'point: GuardNgin does it', array( 'fix', 'aios-keys' ), array( $i['status'], $i['fix'] ) );
	same( 'point: every week', 1, preg_match( '~every week~', $i['detail'] ) );
	unset( $GLOBALS['cron'][ KEYS_TIMER ] );
	$i = keys_point();
	same( 'point: without its timer it does not say that it happens every week', 0, preg_match( '~new (login )?keys every week~', $i['title'] . $i['detail'] ) );
	same( 'point: everybody has to log in again', 1, preg_match( '~[Ee]verybody who is logged in has to log in once more~', $i['detail'] ) );
	keys_site( array(), array( GuardNgin_Watch::SECURITY, 'litespeed-cache/litespeed-cache.php' ) );
	same( 'point: another page cache is for a person, with the button', array( 'ask', 'aios-keys' ), array( keys_point()['status'], keys_point()['fix'] ) );
	keys_site( array(), array( GuardNgin_Watch::SECURITY, 'wp-rocket/wp-rocket.php', 'sg-cachepress/sg-cachepress.php' ) );
	same( 'point: a second page cache too', 'ask', keys_point()['status'] );
	keys_site( array(), array( GuardNgin_Watch::SECURITY ) );
	unlink( WP_CONTENT_DIR . '/advanced-cache.php' );
	same( 'point: no page cache, no point', null, keys_point() );
	keys_site();
	$GLOBALS['main_site'] = false;
	same( 'point: not on the other sites of a network', null, keys_point() );
	$GLOBALS['main_site'] = true;
} );

group( 'keys: switched off in the night', static function () {
	$S = 'GuardNgin_Schedule';
	keys_site();
	GuardNgin_Watch::compare( array( 'plugins' => array( 'a' => 1 ) ), time() );
	$was  = $GLOBALS['options'][ KEYS_CONFIG ];
	$ids  = keys_night();
	$line = GuardNgin_Fixes::log()[0];
	same( 'night: the round goes on to its end, and the point is gone', array( true, false ), array( is_array( $ids ), isset( $ids['security-aios-keys'] ) ) );
	same( 'night: by itself, once', array( 1, 'aios-keys', 'automatic', true ), array( count( GuardNgin_Fixes::log() ), $line['fix'], $line['by'], $line['ok'] ) );
	same( 'night: only this one setting', array_replace( $was, array( KEYS_NAME => '' ) ), $GLOBALS['options'][ KEYS_CONFIG ] );
	same( 'night: no timer for new keys', false, isset( $GLOBALS['cron'][ KEYS_TIMER ] ) );
	same( 'night: the page cache, before and after the test', array( 'pages', 'pages' ), $GLOBALS['steps'] );
	same( 'night: a page that was saved between both is gone too', array(), $GLOBALS['saved'] );
	same( 'night: tested in new requests, before and after', 4 + 2 /* lane 155: does the website break off by itself? */, count( $GLOBALS['asked'] ) );
	same( 'night: History says what it means', 1, preg_match( '~page cache was cleared.*[Ee]verybody who was logged in has to log in once more~', $line['message'] ) );
	keys_request();
	same( 'night: the next request sees no change of the keys', array( false, false ), array( isset( $GLOBALS['cron'][ $S::KEYS ] ), GuardNgin_Watch::alarm() ) );
	same( 'night: only one event, and it is calm', array( array( 'aios-keys', 'info' ) ), array_values( array_filter( array_map( static function ( $e ) {
		return array( $e['id'], $e['status'] );
	}, GuardNgin_Events::all() ), static function ( $e ) {
		return in_array( $e[0], array( 'aios-keys', 'cache-keys', 'security-aios-keys' ), true ) || 'urgent' === $e[1];
	} ) ) );
	same( 'night: the key of the test is gone', false, get_option( '_transient_' . GuardNgin_Check_Php::TOKEN ) );

	// Somebody wants it: no fight.
	$GLOBALS['options'][ KEYS_CONFIG ][ KEYS_NAME ] = '1';
	keys_request();
	keys_night();
	$i = keys_point();
	same( 'again: a person switched it on, and it stays on', array( true, 1 ), array( keys_on(), count( GuardNgin_Fixes::log() ) ) );
	same( 'again: the point has the button and says why', array( 'ask', 'aios-keys', 1 ), array( $i['status'], $i['fix'], preg_match( '~^GuardNgin did this on .* somebody changed it back~', $i['detail'] ) ) );
	same( 'again: a click still does it', array( true, false ), array( GuardNgin_Fixes::apply( 'aios-keys' )['ok'], keys_on() ) );
} );

group( 'keys: not by itself', static function () {
	$quiet = static function ( $what ) {
		keys_night();
		same( "not by itself: $what", array( true, array(), array() ), array( keys_on(), GuardNgin_Fixes::log(), $GLOBALS['steps'] ) );
	};
	keys_site();
	keys_clock( 14 );
	$quiet( 'by day' );
	keys_site();
	GuardNgin_Settings::save( array( 'ignored' => array( 'security-aios-keys' ) ) );
	$quiet( 'ignored' );
	keys_site();
	update_option( GuardNgin_Runner::RESULTS, array( 'security' => array( 'time' => time(), 'seconds' => 1, 'items' => array( keys_point() + array( 'step' => 'aios', 'time' => time() ) ) ) ) );
	same( 'not by itself: a person who checks at night', array( null, null, true ), array( GuardNgin_Fixes::next(), GuardNgin_Fixes::next( 'security' ), keys_on() ) );
	keys_site( array(), array( GuardNgin_Watch::SECURITY, 'litespeed-cache/litespeed-cache.php' ) );
	$quiet( 'a page cache that GuardNgin cannot clear' );
	same( 'not by itself: not even when it is asked to', array( false, true ), array( GuardNgin_Fixes::apply( 'aios-keys', 'automatic' )['ok'], keys_on() ) );
	$r = GuardNgin_Fixes::apply( 'aios-keys' );
	same( 'a click with another page cache says what is left to do', array( true, false, 1 ), array( $r['ok'], keys_on(), preg_match( '~Clear it now in LiteSpeed Cache~', $r['message'] ) ) );
	keys_request();
	same( 'and the change of the keys is seen, so nobody forgets it', true, isset( $GLOBALS['cron'][ GuardNgin_Schedule::KEYS ] ) );
	keys_site( array(), array( 'wp-rocket/wp-rocket.php' ) );
	$r = GuardNgin_Fixes::apply( 'aios-keys', 'automatic' );
	same( 'without All-In-One Security nothing is changed', array( true, array() ), array( keys_on(), $GLOBALS['steps'] ) );
} );

group( 'keys: it did not work', static function () {
	$try = static function ( $what, $want, $later, $status = 'ask' ) {
		$was  = array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] );
		$key  = wp_hash( 'x' );
		$r    = GuardNgin_Fixes::apply( 'aios-keys', 'automatic' );
		$off  = GuardNgin_Fixes::off( 'aios-keys' );
		same( "failed: $what", array( false, 1, $was, $key, $later ), array( $r['ok'], preg_match( $want, $r['message'] ), array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] ), wp_hash( 'x' ), $off['until'] > 0 ) );
		keys_request();
		same( "failed: $what, a person reads it", $status, keys_point()['status'] );
	};
	keys_site();
	$GLOBALS['home_says'][1] = 503;
	$try( 'the home page was broken before', '~nothing was changed~', true );
	same( 'failed: then nothing was cleared', array(), $GLOBALS['steps'] );
	keys_site();
	$GLOBALS['ajax_dead'] = true;
	$try( 'the website does not answer itself', '~nothing was changed~', true, 'fix' ); // lane slow: the next night tries it again.
	keys_site();
	$GLOBALS['home_says'][0] = 500;
	$try( 'the home page is broken after it', '~home page answers 500.*on again~', false );
	same( 'failed: pages of the time in between are cleared too', 'pages', end( $GLOBALS['steps'] ) );
	keys_site();
	$GLOBALS['ajax'] = ( static function ( $before ) {
		return static function ( $url, $args ) use ( $before ) {
			return keys_on() ? $before( $url, $args ) : new WP_Error( 'x', 'timeout' );
		};
	} )( $GLOBALS['ajax'] );
	$try( 'no answer after it', '~on again~', true, 'fix' );
	keys_site();
	$GLOBALS['refuse'] = KEYS_CONFIG;
	$try( 'the setting cannot be saved', '~did not keep~', false );
	unset( $GLOBALS['refuse'] );
	// PHP stops at the first clearing: the timer clears the pages.
	keys_site();
	$GLOBALS['stop_at'] = 1;
	$r                  = GuardNgin_Fixes::apply( 'aios-keys', 'automatic' );
	$GLOBALS['stop_at'] = 0;
	same( 'failed: one stop of the page cache is no reason to go back', array( true, false ), array( $r['ok'], keys_on() ) );
} );

group( 'keys: Undo', static function () {
	keys_site();
	$was = array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] );
	keys_night();
	keys_request();
	$GLOBALS['steps'] = array();
	$r                = GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'undo: as before, with its timer', array( true, $was ), array( $r['ok'], array( $GLOBALS['options'][ KEYS_CONFIG ], $GLOBALS['cron'][ KEYS_TIMER ] ) ) );
	same( 'undo: weekly', 'weekly', wp_get_schedule( KEYS_TIMER ) );
	same( 'undo: the page cache is cleared again', array( 'pages' ), $GLOBALS['steps'] );
	same( 'undo: says who has to log in', 1, preg_match( '~log in once more~', $r['message'] ) );
	keys_request();
	same( 'undo: the next request sees no change of the keys', false, isset( $GLOBALS['cron'][ GuardNgin_Schedule::KEYS ] ) );
	keys_night();
	$i = keys_point();
	same( 'undo: it does not come back by itself', array( true, 1, 'ask', 1 ), array( keys_on(), count( GuardNgin_Fixes::log() ), $i['status'], preg_match( '~^Somebody took this fix back~', $i['detail'] ) ) );
	// The timer was not there before.
	keys_site();
	unset( $GLOBALS['cron'][ KEYS_TIMER ] );
	keys_night();
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'undo: no timer that was not there', array( true, false ), array( keys_on(), isset( $GLOBALS['cron'][ KEYS_TIMER ] ) ) );
	// Weeks later.
	keys_site();
	$soon                          = time() + 100;
	$GLOBALS['cron'][ KEYS_TIMER ] = $soon;
	keys_night();
	$GLOBALS['options']['guardngin_fix_log'][0]['old']['next'] -= 3 * WEEK_IN_SECONDS;
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'undo: the timer is not in the past', $soon, $GLOBALS['cron'][ KEYS_TIMER ] );
	// Switched on again by hand, or the plugin is gone.
	keys_site();
	keys_night();
	$key = GuardNgin_Fixes::log()[0]['key'];
	$GLOBALS['options'][ KEYS_CONFIG ][ KEYS_NAME ] = '1';
	$GLOBALS['steps'] = array();
	same( 'undo: it is on already', array( false, array() ), array( GuardNgin_Fixes::undo( $key )['ok'], $GLOBALS['steps'] ) );
	$GLOBALS['options'][ KEYS_CONFIG ][ KEYS_NAME ] = '';
	$GLOBALS['options']['active_plugins']           = array( 'wp-rocket/wp-rocket.php' );
	same( 'undo: All-In-One Security is gone', array( false, false ), array( GuardNgin_Fixes::undo( $key )['ok'], keys_on() ) );
} );

group( 'keys: All-In-One Security is there, but not as we know it', static function () {
	keys_site();
	$GLOBALS['aio_wp_security'] = null;
	$r                          = GuardNgin_Login_Keys::off();
	same( 'its object is not there: only this one key of the option', array( true, '', '1' ), array( $r['ok'], $GLOBALS['options'][ KEYS_CONFIG ][ KEYS_NAME ], $GLOBALS['options'][ KEYS_CONFIG ]['aiowps_disable_file_editing'] ) );
	// Another request has saved a setting since this one started.
	keys_site();
	$GLOBALS['options'][ KEYS_CONFIG ]['aiowps_new'] = '1';
	GuardNgin_Login_Keys::off();
	same( 'a setting that was saved in the meantime stays', '1', isset( $GLOBALS['options'][ KEYS_CONFIG ]['aiowps_new'] ) ? $GLOBALS['options'][ KEYS_CONFIG ]['aiowps_new'] : 'lost' );
	$GLOBALS['zone']   = 'UTC';
	$GLOBALS['server'] = null;
	unset( $GLOBALS['wp_filter'], $GLOBALS['aio_wp_security'], $GLOBALS['ajax'] );
} );
