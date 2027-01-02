<?php
/**
 * Tests of the frame for standard settings: compare, set in steps, go back, go on after a kill, Undo, changes of somebody else.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard.php';

if ( ! function_exists( 'wp_login_url' ) ) {
	function wp_login_url() {
		return 'https://example.test/wp-login.php';
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts() {
		return array();
	}
}

/** PHP is killed here. Not an Exception and not an Error that somebody catches: std_request() sees it. */
class Std_Killed extends Exception {}

/** A small plugin with one option, as a model for other profiles. */
class Std_Toy extends GuardNgin_Standard_Profile {
	/** Not active, or why it cannot be used. */
	public static $off = '';
	/** Seconds until the server follows. */
	public static $wait = 0;
	/** Do this at: before, write, written, after. */
	public static $at = array();
	/** What happened, in order. */
	public static $did = array();
	/** Settings that cannot be read. */
	public static $dark = array();
	/** Answers of test(), one after the other. */
	public static $test = array();
	/** Settings that the plugin does not keep. */
	public static $loses = array();
	/** Nobody has ever set it up. */
	public static $fresh = false;
	/** The part of the checks that shows its points. */
	public static $part = '';

	public static function name() {
		return 'Toy';
	}
	public static function ready() {
		return self::$off;
	}
	public static function settings() {
		$no = static function ( $is ) {
			$list = array_filter( explode( "\n", (string) $is ) );
			return implode( "\n", in_array( 'cache', $list, true ) ? $list : array_merge( $list, array( 'cache' ) ) );
		};
		return array(
			'lock'  => array( 'want' => 1, 'words' => 'lock the login', 'why' => 'Fewer guesses.', 'kind' => 'safe', 'step' => 'login' ),
			'tries' => array( 'want' => 5, 'words' => 'wrong passwords before that', 'why' => 'Enough for a person.', 'kind' => 'new', 'step' => 'login', 'good' => static function ( $is ) {
				return $is >= 3 && $is <= 5;
			} ),
			'rules' => array( 'want' => 1, 'words' => 'firewall rules', 'why' => 'They stop attacks.', 'kind' => 'safe' ),
			'skip'  => array( 'to' => $no, 'words' => 'folders to skip', 'why' => 'They change all the time.', 'kind' => 'new' ),
			'look'  => array( 'want' => 1, 'words' => 'later pictures', 'why' => 'Faster.', 'kind' => 'click', 'more' => 'pictures' ),
			'more'  => array( 'want' => '', 'words' => 'extra log', 'why' => 'Not needed.', 'kind' => 'show' ),
		);
	}
	public static function fresh() {
		return self::$fresh;
	}
	public static function buttons() {
		return array( 'pictures' => array( 'title' => 'Load pictures later with Toy', 'why' => 'A slider can stay empty. Look at the home page after it.' ) );
	}
	private static function at( $place, $names ) {
		self::$did[] = $place . ' ' . implode( ' ', $names );
		if ( isset( self::$at[ $place ] ) ) {
			call_user_func( self::$at[ $place ], $names );
		}
	}
	public static function read( $names ) {
		$all = get_option( 'toy', array() );
		$out = array();
		foreach ( $names as $n ) {
			$out[ $n ] = in_array( $n, self::$dark, true ) ? null : ( isset( $all[ $n ] ) ? $all[ $n ] : '' );
		}
		return $out;
	}
	public static function before( $names, $new ) {
		self::at( 'before', $names );
		return in_array( 'bad line', $new, true ) ? 'The server does not know this line.' : '';
	}
	public static function write( $values ) {
		self::at( 'write', array_keys( $values ) );
		update_option( 'toy', array_diff_key( $values, array_flip( self::$loses ) ) + get_option( 'toy', array() ) );
		self::at( 'written', array_keys( $values ) );
	}
	public static function after( $names ) {
		self::at( 'after', $names );
	}
	public static function wait( $names ) {
		return self::$wait;
	}
	public static function part() {
		return self::$part;
	}
	public static function test( $names, $new ) {
		self::$did[] = 'test ' . implode( ' ', $names );
		return self::$test ? array_shift( self::$test ) : true;
	}
}

/**
 * A website with the toy.
 *
 * @param array $toy   Its settings.
 * @param bool  $agree GuardNgin has installed it.
 */
function std_site( $toy = array(), $agree = false ) {
	$GLOBALS['wpdb']          = new Fake_Db();
	$GLOBALS['cron']          = array();
	$GLOBALS['asked']         = array();
	$GLOBALS['http']          = array();
	$GLOBALS['cache']         = null;
	$GLOBALS['main_site']     = true;
	$GLOBALS['refuse']        = null;
	$GLOBALS['options']       = array( 'toy' => $toy, 'timezone_string' => 'UTC', 'active_plugins' => array() );
	GuardNgin_Standard::$more = array( 'toy' => 'Std_Toy' );
	Std_Toy::$off             = '';
	Std_Toy::$wait            = 0;
	Std_Toy::$at              = array();
	Std_Toy::$did             = array();
	Std_Toy::$dark            = array();
	Std_Toy::$test            = array();
	Std_Toy::$loses           = array();
	Std_Toy::$fresh           = false;
	Std_Toy::$part            = '';
	// broken = function: is the website broken with the settings of now? slow = seconds for each page. dead = no answer.
	$GLOBALS['broken']        = null;
	$GLOBALS['slow']          = 0;
	$GLOBALS['dead']          = false;
	$GLOBALS['server']        = static function ( $url ) {
		$GLOBALS['slept'] += $GLOBALS['slow'];
		if ( $GLOBALS['dead'] ) {
			return new WP_Error( 'x', 'cURL error 28: timed out' );
		}
		$bad = $GLOBALS['broken'] && call_user_func( $GLOBALS['broken'], get_option( 'toy' ), $url );
		return array( 'code' => $bad ? 500 : 200, 'headers' => array(), 'body' => $bad ? '' : '<html><title>Shop</title><form></form></html>' );
	};
	std_new();
	$agree && GuardNgin_Standard::agree( 'toy' );
}

/** A new request: what the frame remembers of the last one is gone. */
function std_new() {
	foreach ( array( 'start', 'slow' ) as $name ) {
		$p = new ReflectionProperty( 'GuardNgin_Standard', $name );
		PHP_VERSION_ID < 80100 && $p->setAccessible( true );
		$p->setValue( null, 0 );
	}
	$p = new ReflectionProperty( 'GuardNgin_Fixes', 'line' );
	PHP_VERSION_ID < 80100 && $p->setAccessible( true );
	$p->setValue( null, null );
}

/** The next request of the timer. @return bool Was there one? */
function std_timer() {
	if ( empty( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] ) ) {
		return false;
	}
	$in = $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] - time();
	unset( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] );
	$GLOBALS['slept'] += max( 0, $in );
	std_new();
	GuardNgin_Standard_Timer::go_on();
	return true;
}

/** All requests until nothing is planned. @return int How many. */
function std_all() {
	$n = 0;
	while ( $n < 50 && std_timer() ) {
		$n++;
	}
	return $n;
}

/** Points of the toy: id => status. */
function std_points() {
	$out = array();
	foreach ( GuardNgin_Standard::points( 'toy' ) as $i ) {
		$out[ substr( $i['id'], 9 ) ] = $i['status'];
	}
	return $out;
}

/** One point. */
function std_point( $id ) {
	foreach ( GuardNgin_Standard::points( 'toy' ) as $i ) {
		if ( 'standard-' . $id === $i['id'] ) {
			return $i;
		}
	}
	return array( 'title' => '', 'detail' => '', 'fix' => '', 'status' => '' );
}

/** Last line of History. */
function std_line() {
	$log = GuardNgin_Fixes::log();
	return end( $log );
}

/** PHP is killed at a place of the profile, once. */
function std_kill_at( $place ) {
	Std_Toy::$at[ $place ] = static function () use ( $place ) {
		unset( Std_Toy::$at[ $place ] );
		// The database keeps what is written; nothing after it runs.
		$GLOBALS['kept']      = $GLOBALS['options'];
		$GLOBALS['kept_cron'] = $GLOBALS['cron'];
		throw new Std_Killed( 'killed' );
	};
}

/**
 * A click in a request that is killed: the frame may not catch it, so everything that it writes after that is taken back.
 *
 * @param callable $do Work.
 */
function std_killed( $do ) {
	$GLOBALS['kept'] = null;
	try {
		$do();
	} catch ( Std_Killed $e ) {
		unset( $e );
	}
	same( 'the kill happened', true, is_array( $GLOBALS['kept'] ) );
	$GLOBALS['options'] = $GLOBALS['kept'];
	$GLOBALS['cron']    = $GLOBALS['kept_cron'];
	std_new();
}

$std_good = array( 'lock' => '1', 'tries' => '4', 'rules' => '1', 'skip' => "a\ncache", 'look' => '1', 'more' => '' );

group( 'standard: compare', static function () use ( $std_good ) {
	std_site( $std_good );
	same( 'all good', array( 'toy' => 'ok' ), std_points() );
	same( 'all good: how many', 'Toy is set as in the standard: 6 settings', std_point( 'toy' )['title'] );
	std_site( array( 'lock' => '', 'tries' => '20' ) + $std_good );
	same( 'somebody else has set it: the safe one by itself, the other one is a list for the team', array( 'toy' => 'fix', 'toy-list' => 'ask' ), std_points() );
	$i = std_point( 'toy-list' );
	same( 'both buttons', array( 'standard-toy', array( 'standard-toy-keep' ), 'team' ), array( $i['fix'], $i['fixes'], $i['who'] ) );
	same( 'the difference in words', true, 0 === strpos( std_point( 'toy' )['detail'], 'Lock the login. It sets them in small steps' ) && false !== strpos( $i['detail'], 'Wrong passwords before that: now "20", the standard is "5".' ) );
	Std_Toy::$fresh = true;
	same( 'nobody has ever set it up: all by itself', array( 'toy' => 'fix' ), std_points() );
	Std_Toy::$fresh = false;
	same( 'also after the first step of it', array( 'toy' => 'fix' ), std_points() );
	std_site( array( 'lock' => '', 'look' => '', 'more' => '1' ) + $std_good, true );
	same( 'GuardNgin installed it: by itself, and the rest', array( 'toy' => 'fix', 'toy-pictures' => 'ask', 'toy-other' => 'info' ), std_points() );
	same( 'the reason is beside the button', array( 'standard-toy-pictures', 'A slider can stay empty. Look at the home page after it.' ), array( std_point( 'toy-pictures' )['fix'], std_point( 'toy-pictures' )['confirm'] ) );
	std_site( $std_good );
	Std_Toy::$dark = array( 'lock' );
	same( 'not readable is not "in order"', array( 'toy-dark' => 'info' ), std_points() );
	Std_Toy::$off = 'Toy is not active.';
	same( 'not active: not looked at', array( 'try', 'Toy is not active.' ), array( std_point( 'toy' )['unknown'], std_point( 'toy' )['detail'] ) );
	same( 'on and off in all their forms', array( true, true, true, false ), array( GuardNgin_Standard::same( true, '1' ), GuardNgin_Standard::same( 0, '' ), GuardNgin_Standard::same( array( 1, false ), array( '1', '0' ) ), GuardNgin_Standard::same( '', 'a' ) ) );
} );

group( 'standard: set', static function () use ( $std_good ) {
	std_site( array( 'lock' => '', 'tries' => '20', 'rules' => '', 'skip' => 'a', 'other' => 'x' ) + $std_good );
	$r = GuardNgin_Fixes::apply( 'standard-toy', 'Ana' );
	same( 'done', array( true, 'Toy: 4 settings are as in the standard now, and the website works as before.' ), array( $r['ok'], $r['message'] ) );
	same( 'the values', array( 1, 5, 1, "a\ncache", 'x' ), array( get_option( 'toy' )['lock'], get_option( 'toy' )['tries'], get_option( 'toy' )['rules'], get_option( 'toy' )['skip'], get_option( 'toy' )['other'] ) );
	same( 'three steps, each one with its own test', array( 'before lock tries', 'write lock tries', 'written lock tries', 'after lock tries', 'test lock tries', 'before rules', 'write rules', 'written rules', 'after rules', 'test rules', 'before skip', 'write skip', 'written skip', 'after skip', 'test skip' ), Std_Toy::$did );
	same( 'nothing is open', array( false, false, array() ), array( GuardNgin_Standard::busy(), get_option( GuardNgin_Standard_Timer::OPEN ), $GLOBALS['cron'] ) );
	$l = std_line();
	same( 'History has old and new', array( array( 'lock' => '', 'tries' => '20', 'rules' => '', 'skip' => 'a' ), array( 'lock' => 1, 'tries' => 5, 'rules' => 1, 'skip' => "a\ncache" ) ), array( $l['old'], $l['new'] ) );
	same( 'the values of before are kept once', array( 'lock' => '', 'tries' => '20', 'rules' => '', 'skip' => 'a' ), GuardNgin_Standard::state( 'toy' )['first'] );
	same( 'all good after it', array( 'toy' => 'ok' ), std_points() );
	same( 'a person has agreed', true, GuardNgin_Standard::state( 'toy' )['agreed'] > 0 );
	$r = GuardNgin_Fixes::undo( $l['key'] );
	same( 'Undo', array( true, array( '', '20', '', 'a', 'x' ) ), array( $r['ok'], array( get_option( 'toy' )['lock'], get_option( 'toy' )['tries'], get_option( 'toy' )['rules'], get_option( 'toy' )['skip'], get_option( 'toy' )['other'] ) ) );
	same( 'and it stays like that', array( 'toy-other' => 'info' ), std_points() );
	same( 'the line is taken back', true, std_line()['undone'] > 0 );

	std_site( array( 'lock' => '' ) + $std_good, true );
	$r = GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'by itself', array( true, 1 ), array( $r['ok'], get_option( 'toy' )['lock'] ) );
	update_option( 'toy', array( 'lock' => 'other' ) + get_option( 'toy' ) );
	$r = GuardNgin_Fixes::undo( std_line()['key'] );
	same( 'no Undo over a change of somebody else', array( false, 'other' ), array( $r['ok'], get_option( 'toy' )['lock'] ) );

	std_site( array( 'look' => '', 'lock' => '' ) + $std_good );
	$r = GuardNgin_Fixes::apply( 'standard-toy-pictures', 'Ana' );
	std_site( array( 'look' => '' ) + $std_good );
	$r = GuardNgin_Fixes::apply( 'standard-toy', 'Ana' );
	same( 'nothing to do here, and something is not as in the standard: it does not say that all is good', array( false, 0 ), array( $r['ok'], preg_match( '~already~', $r['message'] ) ) );
	std_site( array( 'look' => '', 'lock' => '' ) + $std_good );
	$r = GuardNgin_Fixes::apply( 'standard-toy-pictures', 'Ana' );
	same( 'a button of its own sets only that', array( true, 1, '', 0 ), array( $r['ok'], get_option( 'toy' )['look'], get_option( 'toy' )['lock'], GuardNgin_Standard::state( 'toy' )['agreed'] ) );
} );

group( 'standard: the website breaks', static function () use ( $std_good ) {
	$new = array( 'lock' => '', 'rules' => '', 'skip' => 'a' ) + $std_good;
	std_site( $new, true );
	$GLOBALS['broken'] = static function ( $toy ) {
		return ! empty( $toy['rules'] );
	};
	$r = GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'the others are set, this one is back', array( true, 1, '', "a\ncache" ), array( $r['ok'], get_option( 'toy' )['lock'], get_option( 'toy' )['rules'], get_option( 'toy' )['skip'] ) );
	same( 'and it says so', 'Toy: 2 settings are as in the standard now, and the website works as before. Not set: firewall rules. The website was not as before. The old values are back.', $r['message'] );
	same( 'not tried again', array( 'toy-refused' => 'info' ), std_points() );
	same( 'the old value is not in the Undo', array( 'lock', 'skip' ), array_keys( std_line()['old'] ) );

	std_site( $new, true );
	$GLOBALS['broken'] = static function ( $toy, $url ) {
		static $n = 0;
		return ! empty( $toy['rules'] ) && 1 === ++$n;
	};
	GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'wrong only once is not wrong', 1, get_option( 'toy' )['rules'] );

	std_site( array( 'rules' => '' ) + $std_good, true );
	Std_Toy::$test = array( 'An attack got through.', 'An attack got through.' );
	$r             = GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'its own test', array( false, '', true ), array( $r['ok'], get_option( 'toy' )['rules'], false !== strpos( $r['message'], 'An attack got through. The old values are back.' ) ) );

	std_site( array( 'rules' => '' ) + $std_good, true );
	$GLOBALS['broken'] = static function ( $toy ) {
		static $was = false;
		$was = $was || ! empty( $toy['rules'] );
		return $was;
	};
	$r = GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'still broken with the old values: a person hears it', array( false, true, '' ), array( $r['ok'], false !== strpos( $r['message'], 'Look at the website now.' ), get_option( 'toy' )['rules'] ) );
	same( 'the setting is not blamed', array(), GuardNgin_Standard::state( 'toy' )['refused'] );

	std_site( array( 'rules' => '' ) + $std_good, true );
	$GLOBALS['dead'] = true;
	$r               = GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'no answer before: nothing is changed', array( false, array(), '' ), array( $r['ok'], Std_Toy::$did, get_option( 'toy' )['rules'] ) );
	same( 'and it is tried again', true, GuardNgin_Fixes::off( 'standard-toy' )['until'] > time() );

	std_site( array( 'rules' => '' ) + $std_good, true );
	Std_Toy::$at['written'] = static function () {
		$GLOBALS['dead'] = true;
	};
	GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	std_all();
	same( 'no answer after it: back, but not blamed', array( '', array() ), array( get_option( 'toy' )['rules'], GuardNgin_Standard::state( 'toy' )['refused'] ) );

	std_site( array( 'lock' => '', 'rules' => '' ) + $std_good, true );
	Std_Toy::$at['written'] = static function ( $names ) {
		$GLOBALS['dead'] = in_array( 'rules', $names, true );
	};
	GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	std_all();
	$l = GuardNgin_Fixes::log()[0];
	same( 'stopped after the first step: that one stays and has its Undo', array( 1, '', true, array( 'lock' => 1 ) ), array( get_option( 'toy' )['lock'], get_option( 'toy' )['rules'], $l['ok'], $l['new'] ) );
	same( 'silence is not called broken', array( false, false, 1 ), array( strpos( $l['message'], 'Tell the team' ), strpos( $l['message'], 'still not as before' ), substr_count( $l['message'], 'no answer' ) ) );
	$GLOBALS['dead'] = false;
	Std_Toy::$at     = array();
	$r               = GuardNgin_Fixes::undo( $l['key'] );
	same( 'the Undo works', array( true, '' ), array( $r['ok'], get_option( 'toy' )['lock'] ) );

	std_site( array( 'rules' => '' ) + $std_good, true );
	Std_Toy::$at['written'] = static function () {
		$GLOBALS['dead'] = true;
	};
	$tries = array();
	for ( $i = 0; $i < 3; $i++ ) {
		$GLOBALS['dead'] = false;
		GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
		std_all();
		$tries[] = GuardNgin_Standard::state( 'toy' )['later']['tries'];
	}
	$GLOBALS['dead'] = false;
	Std_Toy::$at     = array();
	same( 'the tries are counted, and then a person reads it', array( array( 1, 2, 3 ), 'ask' ), array( $tries, std_points()['toy'] ) );

	std_site( array( 'rules' => '' ) + $std_good, true );
	Std_Toy::$loses = array( 'rules' );
	$r              = GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'the plugin does not keep it', array( false, true ), array( $r['ok'], false !== strpos( $r['message'], 'The plugin did not keep the new value.' ) ) );
	Std_Toy::$loses = array();

	std_site( array( 'rules' => '' ) + $std_good, true );
	Std_Toy::$at['after'] = static function () {
		unset( Std_Toy::$at['after'] );
		throw new Error( 'No such function' );
	};
	$r = GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'an error of the plugin', array( false, '' ), array( $r['ok'], get_option( 'toy' )['rules'] ) );
} );

group( 'standard: slow website and a late server', static function () use ( $std_good ) {
	$new = array( 'lock' => '', 'tries' => '20', 'rules' => '', 'skip' => 'a' ) + $std_good;
	std_site( $new, true );
	$GLOBALS['slow'] = 3;
	$from            = $GLOBALS['slept'];
	$r               = GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( '3 seconds for a page: not finished in one request', array( false, true, true ), array( $r['ok'], $r['half'], $GLOBALS['slept'] - $from < 25 ) );
	same( 'the check says that it runs', array( 'toy' => 'info' ), std_points() );
	same( 'History too', 'Not finished yet. It goes on by itself in some minutes.', GuardNgin_Fixes::unfinished( std_line() ) );
	$r = GuardNgin_Fixes::apply( 'standard-toy-keep', 'Ana' );
	same( 'nobody comes between', false, $r['ok'] );
	same( 'more requests', true, std_all() >= 2 );
	$log = GuardNgin_Fixes::log();
	same( 'its own line has the end', array( true, false, array( 'lock', 'tries', 'rules', 'skip' ) ), array( $log[0]['ok'], isset( $log[0]['half'] ), array_keys( $log[0]['new'] ) ) );
	same( 'all is set', array( 'toy' => 'ok' ), std_points() );
	same( 'and it may run again', null, GuardNgin_Fixes::off( 'standard-toy' ) );
	$r = GuardNgin_Fixes::undo( $log[0]['key'] );
	same( 'Undo needs more than one request too', false, $r['ok'] );
	std_all();
	$log = GuardNgin_Fixes::log();
	same( 'then it is taken back', array( true, '', '20' ), array( $log[0]['undone'] > 0, get_option( 'toy' )['rules'], get_option( 'toy' )['tries'] ) );

	std_site( array( 'rules' => '' ) + $std_good, true );
	Std_Toy::$wait           = 12;
	$GLOBALS['std_seen']     = array( '', 0 ); // What the server uses, and since when it knows the other value.
	$GLOBALS['broken']       = static function ( $toy ) {
		$is = (string) $toy['rules'];
		if ( $is === $GLOBALS['std_seen'][0] ) {
			$GLOBALS['std_seen'][1] = 0;
		} elseif ( ! $GLOBALS['std_seen'][1] ) {
			$GLOBALS['std_seen'][1] = $GLOBALS['slept'];
		} elseif ( $GLOBALS['slept'] > $GLOBALS['std_seen'][1] + 8 ) {
			$GLOBALS['std_seen'] = array( $is, 0 );
		}
		return '' !== $GLOBALS['std_seen'][0];
	};
	GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	std_all();
	$l = std_line();
	same( 'the server follows 8 seconds late, also on the way back: nobody is called for that', array( false, '', 0 ), array( $l['ok'], get_option( 'toy' )['rules'], preg_match( '~Tell the team|still not as before~', $l['message'] ) ) );

	std_site( array( 'rules' => '' ) + $std_good, true );
	Std_Toy::$wait = 310;
	$changed       = $GLOBALS['slept'];
	// The server follows after 5 minutes, and then the website is broken.
	$GLOBALS['broken'] = static function ( $toy ) use ( $changed ) {
		return ! empty( $toy['rules'] ) && $GLOBALS['slept'] > $changed + 300;
	};
	$from = $GLOBALS['slept'];
	GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'nobody waits in front of a page for something that needs 5 minutes', true, $GLOBALS['slept'] - $from < 3 );
	$in = $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] - time();
	same( "it looks every minute (in $in s): the server can follow earlier", true, $in <= 60 );
	same( 'good at once proves nothing', array( 1, true ), array( get_option( 'toy' )['rules'], GuardNgin_Standard::busy( 'toy' ) ) );
	same( 'the check says how long', true, false !== strpos( std_point( 'toy' )['detail'], 'The server needs up to' ) );
	std_all();
	same( 'broken after 5 minutes: back', array( '', array( 'rules' ), false ), array( get_option( 'toy' )['rules'], array_keys( GuardNgin_Standard::state( 'toy' )['refused'] ), GuardNgin_Standard::busy() ) );
} );

/** With a setting that must be off. */
class Std_Toy_Off extends Std_Toy {
	public static function settings() {
		return array( 'drop' => array( 'want' => '', 'words' => 'delete its tables together with the plugin', 'why' => 'Somebody needs them.', 'kind' => 'safe' ) ) + parent::settings();
	}
}
/** A toy that keeps every value as it is: another one than the old and the new one is from a person. */
class Std_Toy_Plain extends Std_Toy {
	public static function theirs( $is, $open ) {
		return array_keys( array_filter( array_intersect_key( $is, $open['new'] ), static function ( $value, $name ) use ( $open ) {
			return ! in_array( (string) $value, array( (string) $open['old'][ $name ], (string) $open['new'][ $name ] ), true );
		}, ARRAY_FILTER_USE_BOTH ) );
	}
}

group( 'standard: a person saves a setting while GuardNgin is at it', static function () use ( $std_good ) {
	$save = static function () {
		$GLOBALS['options']['toy']['tries'] = '12';
	};
	$off  = static function () {
		return array( get_option( 'guardngin_fix_off', array() ), substr_count( wp_json_encode( GuardNgin_Events::all() ), 'This did not work' ), substr_count( wp_json_encode( GuardNgin_Events::all() ), 'Tell the team' ) );
	};
	foreach ( array( 'written' => 'right after it was written', 'after' => 'after it was read again' ) as $place => $when ) {
		// Only this one is to be set.
		std_site( array( 'tries' => '9' ) + $std_good, true );
		GuardNgin_Standard::$more = array( 'toy' => 'Std_Toy_Plain' );
		Std_Toy::$at[ $place ]    = $save;
		$r                        = GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
		same( "a person, $when", array( true, 'GuardNgin has changed nothing in Toy. Somebody has changed this in Toy at the same time, and it stays like that: wrong passwords before that.', '12' ), array( $r['ok'], $r['message'], get_option( 'toy' )['tries'] ) );
		same( "a person, $when: no failure, and nothing stops the next try", array( array(), 0, 0 ), $off() );
		$s = GuardNgin_Standard::state( 'toy' );
		same( "a person, $when: nothing is refused, and nothing is tried again", array( array(), array() ), array( $s['refused'], $s['later'] ) );
		Std_Toy::$at = array();
		same( "a person, $when: the next check says it", array( '12', 1 ), array( std_points() ? GuardNgin_Standard::state( 'toy' )['kept']['tries'] : '', substr_count( wp_json_encode( GuardNgin_Events::all() ), 'Somebody changed settings of Toy: 1' ) ) );
		// Another one of the same step is set.
		std_site( array( 'lock' => '', 'tries' => '9' ) + $std_good, true );
		GuardNgin_Standard::$more = array( 'toy' => 'Std_Toy_Plain' );
		Std_Toy::$at[ $place ]    = $save;
		$r                        = GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
		same( "a person, $when: the other one is set, with its Undo", array( true, 'Toy: 1 setting is as in the standard now, and the website works as before. Somebody has changed this in Toy at the same time, and it stays like that: wrong passwords before that.', array( 'lock' => '' ), '1', '12' ), array( $r['ok'], $r['message'], std_line()['old'], (string) get_option( 'toy' )['lock'], get_option( 'toy' )['tries'] ) );
		same( "a person, $when: the other one is set, no failure", array( array(), 0, 0 ), $off() );
	}
	// PHP is killed after it: the next request knows it still.
	std_site( array( 'lock' => '', 'tries' => '9' ) + $std_good, true );
	GuardNgin_Standard::$more = array( 'toy' => 'Std_Toy_Plain' );
	std_kill_at( 'after' );
	$kill                    = Std_Toy::$at['after'];
	Std_Toy::$at['written']  = $save;
	std_killed( static function () {
		GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	} );
	unset( Std_Toy::$at['written'], $kill );
	$GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] = time();
	std_all();
	same( 'a person, and then PHP is killed', array( '1', '12', true, array( array(), 0, 0 ) ), array( (string) get_option( 'toy' )['lock'], get_option( 'toy' )['tries'], std_line()['ok'], $off() ) );
	// A plugin that cannot say it: as before.
	std_site( array( 'tries' => '9' ) + $std_good, true );
	Std_Toy::$at['written'] = $save;
	$r                      = GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'a plugin that does not say whose value it is: a failure, as before', array( false, 1 ), array( $r['ok'], substr_count( $r['message'], 'The plugin did not keep the new value.' ) ) );
} );

group( 'standard: a setting that must be off', static function () use ( $std_good ) {
	std_site( array( 'drop' => '1', 'rules' => '' ) + $std_good );
	GuardNgin_Standard::$more = array( 'toy' => 'Std_Toy_Off' );
	same( 'the list does not sound as if GuardNgin switches it on', 0, strpos( std_point( 'toy' )['detail'], 'Delete its tables together with the plugin (off), firewall rules. ' ) );
	$GLOBALS['broken'] = static function ( $toy ) {
		return '' === $toy['drop'];
	};
	same( 'also not when it could not be set', true, false !== strpos( GuardNgin_Fixes::apply( 'standard-toy', 'automatic' )['message'], 'Not set: delete its tables together with the plugin (off). ' ) );
} );

group( 'standard: the page after a long work', static function () use ( $std_good ) {
	foreach ( array( 'aios', 'login', 'firewall', 'updraft' ) as $id ) {
		$class              = GuardNgin_Standard::profile( $id );
		list( $m, $steps ) = GuardNgin_Runner::split( $class::part() );
		same( "$id: its part of the checks is there", array(), array_diff( (array) $steps, GuardNgin_Runner::steps( $m ) ) );
	}
	$stale = array( 'time' => time() - DAY_IN_SECONDS, 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( 'stale', 'fix', 'Settings that GuardNgin sets: 1', '', 'standard-toy' ) ) );
	$ids   = static function () {
		return array_column( get_option( GuardNgin_Runner::RESULTS )['backup']['items'], 'id' );
	};
	std_site( array( 'rules' => '' ) + $std_good, true );
	Std_Toy::$part                                    = 'backup';
	Std_Toy::$wait                                    = 310;
	Std_Toy::$test                                    = array( 'wait', 'wait' );
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'backup' => $stale );
	GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'the point says that GuardNgin is at it, without a button', array( 'info', '' ), array( GuardNgin_Runner::results()['backup']['items'][0]['status'], GuardNgin_Runner::results()['backup']['items'][0]['fix'] ) );
	while ( GuardNgin_Standard::busy() && std_timer() ) {
		continue;
	}
	same( 'done', array( 1, true ), array( get_option( 'toy' )['rules'], std_line()['ok'] ) );
	same( 'a request of its own looks at this part again', array( true, false ), array( std_timer(), in_array( 'stale', $ids(), true ) ) );
	same( 'and only one', array( 0, false ), array( std_all(), get_option( GuardNgin_Standard_Timer::OPEN ) ) );

	// Somebody saves the settings of a plugin: looked at an hour later, not only in the next weekly round.
	std_site( array( 'rules' => '' ) + $std_good, true );
	$cron = static function () {
		return isset( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] ) ? (int) round( ( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] - time() ) / 60 ) : null;
	};
	GuardNgin_Standard_Timer::changed( 'weekly', 'manual', 'updraft_interval' );
	same( 'somebody saves: in an hour', array( 'updraft', 60, false ), array( get_option( GuardNgin_Standard_Timer::OPEN )['look'], $cron(), GuardNgin_Standard::busy() ) );
	$GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] -= 600; // Ten minutes later.
	GuardNgin_Standard_Timer::changed( 'manual', 'daily', 'updraft_interval' );
	GuardNgin_Standard_Timer::look();
	same( 'saves again: not later and not twice', 50, $cron() );
	Std_Toy::$wait = 310;
	Std_Toy::$test = array( 'wait', 'wait' );
	GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'a work comes first, and its timer too', array( true, true ), array( GuardNgin_Standard::busy( 'toy' ), $cron() < 2 ) );
	GuardNgin_Standard_Timer::changed( 'daily', 'manual', 'updraft_interval' );
	same( 'nothing disturbs a work', array( true, true ), array( GuardNgin_Standard::busy( 'toy' ), $cron() < 2 ) );
	std_all();
	std_site( $std_good, true );
	GuardNgin_Standard_Timer::off( 'all-in-one-wp-security-and-firewall/wp-security.php' );
	same( 'somebody switches it off: the same', array( 'aios', 60 ), array( get_option( GuardNgin_Standard_Timer::OPEN )['look'], $cron() ) );
	std_site( array( 'rules' => '' ) + $std_good, true );
	GuardNgin_Standard_Timer::changed( 1, 2, 'updraft_retain' );
	std_kill_at( 'write' );
	std_killed( static function () {
		GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	} );
	same( 'a killed work does not wait for that hour', null, $cron() );

	// PHP is killed in it: the next request does not try for ever.
	std_site( $std_good, true );
	$GLOBALS['options'][ GuardNgin_Standard_Timer::OPEN ] = array( 'look' => 'toy', 'at' => time() - 100 );
	same( 'it is no work', false, GuardNgin_Standard::busy() );
	GuardNgin_Standard_Timer::look();
	same( 'the next visitor starts it', true, isset( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] ) );
	Std_Toy::$part = 'backup';
	std_all();
	same( 'a part that was never checked stays like that', array( false, false ), array( get_option( GuardNgin_Runner::RESULTS ), get_option( GuardNgin_Standard_Timer::OPEN ) ) );
} );

group( 'standard: PHP is killed', static function () use ( $std_good ) {
	$new = array( 'lock' => '', 'rules' => '', 'skip' => 'a' ) + $std_good;
	foreach ( array( 'before', 'write', 'written', 'after' ) as $place ) {
		foreach ( array( false, true ) as $breaks ) {
			std_site( $new, true );
			std_kill_at( $place );
			std_killed( static function () {
				GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
			} );
			$GLOBALS['broken'] = $breaks ? static function ( $toy ) {
				return ! empty( $toy['lock'] );
			} : null;
			GuardNgin_Standard_Timer::look();
			same( "$place: not at once, somebody can be at work", array(), $GLOBALS['cron'] );
			$open       = get_option( GuardNgin_Standard_Timer::OPEN );
			$open['at'] = time() - 100;
			update_option( GuardNgin_Standard_Timer::OPEN, $open );
			GuardNgin_Standard_Timer::look();
			same( "$place: the next visitor starts the timer", true, isset( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] ) );
			std_all();
			same( "$place: finished" . ( $breaks ? ', and the bad one is back' : '' ), array( $breaks ? '' : 1, 1, "a\ncache", false ), array( get_option( 'toy' )['lock'], get_option( 'toy' )['rules'], get_option( 'toy' )['skip'], GuardNgin_Standard::busy() ) );
			$log = GuardNgin_Fixes::log();
			same( "$place: one line, with Undo", array( 1, true, $breaks ? array( 'rules', 'skip' ) : array( 'lock', 'rules', 'skip' ) ), array( count( $log ), $log[0]['ok'], array_keys( $log[0]['old'] ) ) );
		}
	}
	// Every test of the new value kills PHP.
	std_site( array( 'rules' => '' ) + $std_good, true );
	for ( $i = 0; $i < 9; $i++ ) {
		Std_Toy::$at['written'] = static function () {
			if ( ! empty( get_option( 'toy' )['rules'] ) ) {
				$GLOBALS['kept'] = $GLOBALS['options'];
				throw new Std_Killed( 'killed' );
			}
		};
		try {
			$GLOBALS['kept'] = null;
			$i ? std_new() || GuardNgin_Standard_Timer::go_on() : GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
		} catch ( Std_Killed $e ) {
			unset( $e );
		}
		if ( ! $GLOBALS['kept'] ) {
			break;
		}
		$GLOBALS['options'] = $GLOBALS['kept'];
	}
	same( 'killed three times: the old value comes back', array( true, '', array( 'rules' ), false ), array( $i <= 4, get_option( 'toy' )['rules'], array_keys( GuardNgin_Standard::state( 'toy' )['refused'] ), GuardNgin_Standard::busy() ) );

	std_site( array( 'rules' => '' ) + $std_good, true );
	$GLOBALS['refuse'] = GuardNgin_Standard_Timer::OPEN;
	$r                 = GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'no note, no change', array( false, array(), '' ), array( $r['ok'], Std_Toy::$did, get_option( 'toy' )['rules'] ) );
	$GLOBALS['refuse'] = null;

	std_site( $new, true );
	$GLOBALS['slow'] = 3;
	GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	Std_Toy::$off = 'Toy is not active.';
	std_all();
	same( 'switched off in the middle: it ends and says so', array( false, false, true ), array( GuardNgin_Standard::busy(), std_line()['ok'] && ! get_option( 'toy' )['lock'], false !== strpos( std_line()['message'], 'Toy is not active.' ) ) );

	std_site( $new, true );
	std_kill_at( 'after' );
	std_killed( static function () {
		GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	} );
	same( 'the step is written, but nobody has tested it', 1, get_option( 'toy' )['lock'] );
	GuardNgin_Standard::leave();
	same( 'GuardNgin is switched off then: the old value is back', array( '', false, 'Nothing was changed in Toy. GuardNgin was switched off before the end.' ), array( get_option( 'toy' )['lock'], GuardNgin_Standard::busy(), std_line()['message'] ) );
} );

group( 'standard: somebody changes a setting', static function () use ( $std_good ) {
	std_site( $std_good, true );
	std_points();
	update_option( 'toy', array( 'lock' => '', 'tries' => '99' ) + $std_good );
	GuardNgin_Standard_Timer::changed( array(), array( 'lock' => '' ), 'toy' );
	same( 'the safe one goes back, the other one stays, and a notice says it', array( 'toy' => 'fix', 'toy-changed' => 'info' ), std_points() );
	$i = std_point( 'toy-changed' );
	same( 'old, new and the time', array( true, true ), array( false !== strpos( $i['detail'], 'Lock the login: before on, then off, changed ' ) && false !== strpos( $i['detail'], 'GuardNgin sets it back by itself, once.' ), false !== strpos( $i['detail'], 'Wrong passwords before that: before "4", then "99", changed ' ) && false !== strpos( $i['detail'], 'It stays like that. The button' ) ) );
	same( 'a button to set it back, for the team', array( 'standard-toy-back', 'team' ), array( $i['fix'], $i['who'] ) );
	same( 'History has it once', 1, count( array_filter( get_option( 'guardngin_events' ), static function ( $e ) {
		return in_array( 'standard-toy-changed', $e, true );
	} ) ) );
	GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'back by itself', array( 1, '99' ), array( get_option( 'toy' )['lock'], get_option( 'toy' )['tries'] ) );
	same( 'the notice says that', array( 'info', true ), array( std_points()['toy-changed'], false !== strpos( std_point( 'toy-changed' )['detail'], 'GuardNgin has set it back.' ) ) );
	update_option( 'toy', array( 'lock' => '' ) + get_option( 'toy' ) );
	same( 'the second time it stays', array( 'toy-changed' => 'info' ), std_points() );
	GuardNgin_Fixes::apply( 'standard-toy', 'automatic' );
	same( 'nothing by itself any more', '', get_option( 'toy' )['lock'] );
	$state = get_option( GuardNgin_Standard::OPTION );
	foreach ( $state['toy']['moved'] as $n => $m ) {
		$state['toy']['moved'][ $n ]['to'] = time() - 8 * DAY_IN_SECONDS;
	}
	$keep = $GLOBALS['options'];
	update_option( GuardNgin_Standard::OPTION, $state );
	same( 'after 7 days it is no news', array( 'toy-other' => 'info' ), std_points() );
	$GLOBALS['options'] = $keep;
	GuardNgin_Fixes::apply( 'standard-toy-back', 'Ana' );
	same( 'the button sets both back', array( 1, 5, array( 'toy' => 'ok' ) ), array( get_option( 'toy' )['lock'], get_option( 'toy' )['tries'], std_points() ) );

	std_site( $std_good, true );
	std_points();
	update_option( 'toy', array( 'tries' => '3' ) + $std_good );
	same( 'another good value is no news', array( 'toy' => 'ok' ), std_points() );

	std_site( array( 'lock' => '', 'tries' => '20' ) + $std_good );
	$r = GuardNgin_Fixes::apply( 'standard-toy-keep', 'Ana' );
	same( 'Leave it as it is: only the list', array( true, array( 'toy' => 'fix', 'toy-other' => 'info' ) ), array( $r['ok'], std_points() ) );
	GuardNgin_Fixes::undo( std_line()['key'] );
	same( 'Undo asks again', true, isset( std_points()['toy-list'] ) );
} );

GuardNgin_Standard::$more = array();
$GLOBALS['server']        = null;

group( 'standard: its timer keeps the timers of others', static function () { // lane at-once
	$S    = 'GuardNgin_Standard_Timer';
	$lock = $GLOBALS['wpdb']->rows;
	foreach ( array(
		'soon'    => static function () use ( $S ) {
			$S::soon( 'rocket' );
		},
		'changed' => static function () use ( $S ) {
			$S::changed( 1, 2, 'wp_rocket_settings' );
		},
		'go_on'   => static function () use ( $S ) {
			$GLOBALS['wpdb']->rows['guardngin_lock'] = ( time() + 60 ) . '|other';
			$S::go_on();
		},
	) as $what => $do ) {
		delete_option( $S::OPEN );
		// This request has read the list, and then the backup has planned its next step.
		$GLOBALS['cron_seen'] = array( 'cron' => array() );
		$GLOBALS['cron']      = array( 'updraft_backup_resume' => 5 );
		$do();
		unset( $GLOBALS['cron_seen'] );
		same( "$what: the backup goes on, and the timer is planned", array( 5, true ), array( isset( $GLOBALS['cron']['updraft_backup_resume'] ) ? $GLOBALS['cron']['updraft_backup_resume'] : 0, isset( $GLOBALS['cron'][ $S::OPEN ] ) ) );
	}
	$GLOBALS['wpdb']->rows = $lock;
	$GLOBALS['cron']       = array();
	delete_option( $S::OPEN );
} );
