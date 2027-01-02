<?php
/**
 * The small part of the standard settings that runs in every request: go on with work that is not finished, and remember
 * when somebody changed the settings of a plugin. Everything else is in GuardNgin_Standard.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Standard_Timer
 */
class GuardNgin_Standard_Timer {

	/**
	 * Option with the work that is not finished, loaded with every page. Also the name of the timer that goes on with it.
	 * Without a work it can be a note to check one plugin again: look = its id, at.
	 */
	const OPEN = 'guardngin_standard_open';

	/** Option: when somebody changed a setting past GuardNgin. Option of the plugin => times. */
	const TIMES = 'guardngin_standard_times';

	/** Option, loaded with every page: a plugin that GuardNgin switches on at the moment. file, name, time. */
	const TRIAL = 'guardngin_standard_trial';

	/** Seconds until that counts as broken off. The look at the pages takes less. */
	const BROKEN = 180;

	/** So long after somebody saved settings GuardNgin looks at them. This person may still be at it. */
	const LATER = HOUR_IN_SECONDS;

	/** Seconds without a sign of life. After that PHP was killed. */
	const DEAD = 90;

	/** The standard plugins that GuardNgin installs from wordpress.org. */
	const PLUGINS = array( 'all-in-one-wp-security-and-firewall/wp-security.php', 'updraftplus/updraftplus.php' );

	/** Switches of All-In-One Security that GuardNgin sets only while nobody can write a comment. */
	const CLOSED = array( 'enable_spambot_detecting', 'fw_forbid_proxy_comments' );

	/** @var bool Is the look for open comments planned in this request? An import can save many posts. */
	public static $told = false;

	/** Options with the settings of the plugins that have a standard. */
	const WATCH = array(
		'aio_wp_security_configs',
		'updraft_interval',
		'updraft_interval_database',
		'updraft_retain',
		'updraft_retain_db',
		'updraft_delete_local',
		'updraft_service',
		'updraft_split_every',
		'updraft_include_plugins',
		'updraft_include_themes',
		'updraft_include_uploads',
		'updraft_include_others',
		'wp_rocket_settings',
	);

	/** Option, and the name of the timer: addresses of Google Fonts that a page needed and that are not here yet. See GuardNgin_Rocket_Fonts::want(). */
	const FONTS = 'guardngin_rocket_fonts';

	/** Only while GuardNgin fetches these files itself: a function that says whether this address may be asked now. @var callable|null */
	public static $fonts = null;

	/** What WP Rocket puts into the head of this page, with the addresses of Google. @var array */
	private static $head = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		$all = wp_load_alloptions();
		if ( ! empty( $all[ self::TRIAL ] ) ) {
			self::broken_off( maybe_unserialize( $all[ self::TRIAL ] ) );
		}
		add_action( 'deactivated_plugin', GuardNgin_Quiet::hook( array( __CLASS__, 'off' ) ) );
		add_action( self::OPEN, array( __CLASS__, 'go_on' ) );
		add_action( 'aios_rename_login_load', GuardNgin_Quiet::hook( array( __CLASS__, 'login' ) ), 1 );
		add_action( 'login_init', GuardNgin_Quiet::hook( array( __CLASS__, 'login' ) ), 1 );
		add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'look' ) ), PHP_INT_MAX );
		add_action( 'admin_init', GuardNgin_Quiet::hook( array( __CLASS__, 'person' ) ) );
		// lane back.
		add_filter( 'pre_http_request', GuardNgin_Quiet::hook( array( __CLASS__, 'fonts' ) ), 10, 3 );
		add_filter( 'rocket_head_items', GuardNgin_Quiet::hook( array( __CLASS__, 'head' ) ), 999 );
		add_filter( 'rocket_head_items', GuardNgin_Quiet::hook( array( __CLASS__, 'head_again' ) ), 1001 );
		add_action( self::FONTS, array( __CLASS__, 'fetch_fonts' ) );
		foreach ( self::WATCH as $name ) {
			add_action( 'update_option_' . $name, GuardNgin_Quiet::hook( array( __CLASS__, 'changed' ) ), 10, 3 );
		}
		// lane score.
		foreach ( array( 'update_option_default_comment_status', 'update_option_woocommerce_enable_reviews', 'update_option_active_plugins' ) as $hook ) {
			add_action( $hook, GuardNgin_Quiet::hook( array( __CLASS__, 'comments' ) ), 10, 0 );
		}
		add_action( 'save_post', GuardNgin_Quiet::hook( array( __CLASS__, 'post' ) ), 10, 2 );
	}

	/**
	 * Somebody may have opened comments, and GuardNgin has set a switch that refuses some of them or marks them as Spam: look at once, not in the
	 * night. What was opened in another way is seen in the night.
	 */
	public static function comments() {
		if ( self::$told || ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) ) {
			return;
		}
		$all = get_option( 'guardngin_standard' ); // That class is not loaded in every request.
		if ( array_intersect_key( $all['aios']['own'] ?? array(), array_flip( self::CLOSED ) ) ) {
			self::$told = true;
			self::soon( 'aios' );
		}
	}

	/**
	 * A post, a page or a product is saved.
	 *
	 * @param int   $id   Its id.
	 * @param mixed $post The post.
	 */
	public static function post( $id, $post = null ) {
		if ( isset( $post->comment_status ) && 'open' === $post->comment_status ) {
			self::comments();
		}
	}

	/**
	 * PHP died between "the plugin is on" and the look at the pages, so nobody knows whether the website works with it. This runs while
	 * the plugins load, so it also works when the new one stops every page later.
	 *
	 * @param mixed $trial See TRIAL.
	 */
	private static function broken_off( $trial ) {
		if ( ! is_array( $trial ) || ! isset( $trial['file'], $trial['name'], $trial['time'] ) ) {
			delete_option( self::TRIAL );
			return;
		}
		if ( $trial['time'] > time() - self::BROKEN || ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) ) {
			return;
		}
		require_once __DIR__ . '/class-guardngin-plugin-list.php';
		$on = GuardNgin_Plugin_List::has( $trial['file'] );
		// Another request can write its old list over it.
		$on && GuardNgin_Watch::turns( $trial['file'], false ); // join 160: no hook says it.
		for ( $n = 0, $is = $on; $is && $n < 3; $n++ ) {
			GuardNgin_Plugin_List::change(
				static function () use ( $trial ) {
					update_option( 'active_plugins', array_values( array_diff( (array) get_option( 'active_plugins', array() ), array( $trial['file'] ) ) ) );
				},
				true
			);
			$is = GuardNgin_Plugin_List::has( $trial['file'] );
		}
		if ( false !== $is ) {
			return; // Still on, or nobody knows: the next request does it.
		}
		delete_option( self::TRIAL );
		$on && GuardNgin_Events::add( 'plugin', 'standard', 'todo', $trial['name'] . ' was switched off again: its installation stopped half-way' );
	}

	/**
	 * Somebody switched a plugin off. A standard plugin does not come back by itself then.
	 *
	 * @param string $file Folder/file.php.
	 */
	public static function off( $file ) {
		if ( in_array( $file, self::PLUGINS, true ) ) {
			self::changed( 0, 1, $file );
		}
	}

	/**
	 * All-In-One Security or WPS Hide Login shows the login page at its own address: no page cache may save it, or nobody can log in with
	 * the saved one. WP Rocket and most others ask for this constant. WP Rocket knows the address of WPS Hide Login only when that plugin
	 * was switched on in the usual way, and after an Undo of the move it was not.
	 */
	public static function login() {
		defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
	}

	/**
	 * Somebody who works on the website is in wp-admin: does this person come through a proxy? See GuardNgin_Standard_Proxy.
	 */
	public static function person() {
		if ( ! wp_doing_ajax() && current_user_can( 'edit_posts' ) ) {
			require_once __DIR__ . '/class-guardngin-standard-proxy.php';
			GuardNgin_Standard_Proxy::person( $_SERVER, current_user_can( 'manage_options' ) );
		}
	}

	/**
	 * WP Rocket fetches the files of Google Fonts inside the request that makes a page. On a real website that were 116 files, and the visitor
	 * waited 101 seconds. So WP Rocket asks nobody outside here. Are all files of this address on the website already? Then it gets the answer
	 * that Google gave to GuardNgin. Else the page keeps the address of Google, as without this setting, and the timer fetches the files.
	 *
	 * @param mixed  $answer False = nobody has answered yet.
	 * @param array  $args   Not used.
	 * @param string $url    Address.
	 * @return mixed
	 */
	public static function fonts( $answer, $args = array(), $url = '' ) {
		if ( false !== $answer || ! is_string( $url ) || ! preg_match( '~^https?://fonts\.(?:googleapis|gstatic)\.com/~i', $url ) ) {
			return $answer;
		}
		$no = new WP_Error( 'guardngin_fonts', 'Not now: a page waits for it.' );
		if ( self::$fonts ) {
			return call_user_func( self::$fonts, $url ) ? $answer : $no;
		}
		if ( ! self::by_rocket() ) {
			return $answer;
		}
		$css = GuardNgin_Quiet::load( 'rocket-fonts' ) ? GuardNgin_Rocket_Fonts::ask( $url ) : '';
		return '' === $css ? $no : array( 'headers' => array(), 'body' => $css, 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	}

	/**
	 * WP Rocket puts some addresses of Google Fonts into the head itself, and there it does not go back to Google when it gets no answer: the
	 * address is empty then, and the page has no fonts. So they are remembered before, see head_again().
	 *
	 * @param mixed $items Parts of the head.
	 * @return mixed
	 */
	public static function head( $items ) {
		self::$head = is_array( $items ) ? $items : array();
		return $items;
	}

	/**
	 * Put the address of Google back where WP Rocket has none of its own.
	 *
	 * @param mixed $items Parts of the head.
	 * @return mixed
	 */
	public static function head_again( $items ) {
		$was        = self::$head;
		self::$head = array();
		if ( ! is_array( $items ) ) {
			return $items;
		}
		$new = array_keys( array_diff_key( $items, $was ) ); // With the CSS inside the page a new part comes for each one that goes, in the same order.
		foreach ( $was as $key => $one ) {
			if ( ! isset( $one['href'] ) || ! is_string( $one['href'] ) || ! preg_match( '~^(?:https?:)?//fonts\.googleapis\.com/~i', $one['href'] ) ) {
				continue;
			}
			$at = isset( $items[ $key ] ) ? $key : (string) array_shift( $new );
			if ( empty( $items[ $at ] ) || ( $at === $key && empty( $items[ $at ]['href'] ) ) ) {
				if ( $at !== $key ) {
					unset( $items[ $at ] );
				}
				$items[ $key ] = $one;
			}
		}
		return $items;
	}

	/**
	 * The timer for the files that a page needed.
	 */
	public static function fetch_fonts() {
		if ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) {
			return;
		}
		$plan = static function ( $in ) {
			wp_clear_scheduled_hook( self::FONTS );
			$in && wp_schedule_single_event( time() + $in, self::FONTS );
		};
		$plan( 15 * MINUTE_IN_SECONDS ); // First of all: PHP can be killed at any moment.
		guardngin_load_checks();
		if ( ! GuardNgin_Schedule::may( self::FONTS ) ) {
			return;
		}
		GuardNgin_Schedule::follow();
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			$plan( 2 * MINUTE_IN_SECONDS );
			return;
		}
		if ( ! GuardNgin_Pace::settle() ) { // join 160
			GuardNgin_Lock::give( $lock );
			$plan( (int) ceil( GuardNgin_Pace::wait() ) );
			return;
		}
		try {
			require_once __DIR__ . '/class-guardngin-rocket-fonts.php';
			$plan( GuardNgin_Rocket_Fonts::go_on() );
		} finally {
			GuardNgin_Lock::give( $lock );
		}
	}

	/**
	 * Is it WP Rocket that asks? Another plugin can have its own reason to fetch such a file.
	 *
	 * @return bool
	 */
	private static function by_rocket() {
		foreach ( ( new Exception() )->getTrace() as $one ) { // No hosting company can switch this off.
			if ( isset( $one['class'] ) && 0 === strpos( $one['class'], 'WP_Rocket\\Engine\\Media\\Fonts\\' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Look at the settings of a plugin at once. A work that is not finished looks at its end anyway.
	 *
	 * @param string $id Its id.
	 * @param int    $in In so many seconds. join 160
	 */
	public static function soon( $id, $in = 0 ) {
		$open = get_option( self::OPEN );
		if ( ! $open || isset( $open['look'] ) ) {
			update_option( self::OPEN, array( 'look' => $id, 'at' => time() + $in ), true );
			wp_clear_scheduled_hook( self::OPEN );
			wp_schedule_single_event( time() + $in, self::OPEN );
		}
	}

	/**
	 * Is there work without a sign of life? Asks only what WordPress has loaded anyway; the timer does the work.
	 */
	public static function look() {
		if ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) {
			return;
		}
		$all  = wp_load_alloptions();
		$open = empty( $all[ self::OPEN ] ) ? null : maybe_unserialize( $all[ self::OPEN ] );
		if ( is_array( $open ) && $open['at'] < time() - self::DEAD && ! wp_next_scheduled( self::OPEN ) ) {
			wp_schedule_single_event( time(), self::OPEN );
		}
	}

	/**
	 * Go on with it.
	 */
	public static function go_on() {
		guardngin_load_checks();
		// Only a look waits for another website of this server, never work that has begun.
		if ( ! GuardNgin_Schedule::may( self::OPEN ) ) {
			return;
		}
		GuardNgin_Schedule::follow();
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::OPEN );
			return;
		}
		if ( ! GuardNgin_Pace::settle() ) { // join 160: the website still rests from the last question.
			GuardNgin_Lock::give( $lock );
			GuardNgin_Schedule::at( self::OPEN, time() + (int) ceil( GuardNgin_Pace::wait() ) );
			return;
		}
		try {
			GuardNgin_Standard::go_on();
		} finally {
			GuardNgin_Lock::give( $lock );
			GuardNgin_Schedule::wake(); // lane quiet-wait
		}
	}

	/**
	 * Somebody saved settings of such a plugin. Only the time is kept; the check finds out what is different.
	 *
	 * @param mixed  $old  Old value.
	 * @param mixed  $new  New value.
	 * @param string $name Option.
	 */
	public static function changed( $old, $new, $name ) {
		if ( GuardNgin_Events::is_own() || $old === $new ) {
			return;
		}
		$all          = get_option( self::TIMES, array() );
		$all          = is_array( $all ) ? $all : array();
		$all[ $name ] = time();
		update_option( self::TIMES, $all, false );
		if ( ! get_option( self::OPEN ) ) {
			$id = 'wp_rocket_settings' === $name ? 'rocket' : ( 0 === strpos( $name, 'updraft' ) ? 'updraft' : 'aios' );
			update_option( self::OPEN, array( 'look' => $id, 'at' => time() ), true );
			wp_clear_scheduled_hook( self::OPEN );
			wp_schedule_single_event( time() + self::LATER, self::OPEN );
		}
	}
}
