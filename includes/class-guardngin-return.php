<?php
/**
 * A standard plugin that somebody deleted or switched off comes back by itself: a client can do that by mistake, and then nobody makes
 * backups, nobody keeps the enquiries, or the login page is open. This is the small part that runs in every request: remember it. The work
 * is in GuardNgin_Return_Work, in a timer, never in the request of the person.
 *
 * Deleted: within an hour. Only switched off: after a day, because people do that for a minute to look for a fault. The second time within
 * 12 months it is a question, and a person can also say "leave it off". Also when it did not come back within 7 days, whatever the reason was:
 * by then the website has got used to it.
 *
 * The folder of All-In-One Security can go without wp-admin: that is how people get in again who have locked themselves out. They have a day.
 *
 * WP Rocket is a little different: GuardNgin cannot install it, so a deleted one is a point for the team. One that is only switched off comes
 * back like the others.
 *
 * Not when GuardNgin itself switched it off, and not in a network of websites.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';
require_once __DIR__ . '/class-guardngin-events.php';
require_once __DIR__ . '/class-guardngin-vault-link.php';

/**
 * Class GuardNgin_Return
 */
class GuardNgin_Return {

	/** Option, and the name of the timer. Id of the plugin => see state(). */
	const OPTION = 'guardngin_return';

	/** The plugins: id => a name that is known to PHP while the plugin runs. */
	const PLUGINS = array(
		'aios'    => 'AIO_WP_SECURITY_VERSION',
		'updraft' => 'UPDRAFTPLUS_DIR',
		'vault'   => GuardNgin_Vault_Link::VERSION,
		'rocket'  => 'WP_ROCKET_VERSION',
	);

	/** Main files. The one of Form Vault can be in another folder. */
	const FILES = array(
		'all-in-one-wp-security-and-firewall/wp-security.php' => 'aios',
		'updraftplus/updraftplus.php'                         => 'updraft',
		'wp-rocket/wp-rocket.php'                             => 'rocket',
	);

	/** Seconds until a deleted plugin comes back, and one that is only switched off. */
	const SOON  = 10 * MINUTE_IN_SECONDS;
	const LATER = DAY_IN_SECONDS;

	/** Away for longer than this: then it does not come back by itself any more. */
	const OLD = 7 * DAY_IN_SECONDS;

	/** Removed again within this time: then it is no mistake. So each plugin comes back by itself once in a year at most. */
	const TWICE = 365 * DAY_IN_SECONDS;

	/** When PHP is killed in the work, the timer comes again after this time. Longer than GuardNgin_Standard_Timer::BROKEN. */
	const AGAIN = 15 * MINUTE_IN_SECONDS;

	/** The login address of All-In-One Security, as it stands in its settings. Without it people do not find the login page. */
	const LOGIN = array( 'aiowps_enable_rename_login_page', 'aiowps_login_page_slug', 'aiowps_enable_rename_login_redirect', 'aiowps_rename_login_redirect_slug' );

	/** Lists of WP Rocket: what it leaves alone. Without them a page can look broken, and nobody but a person can see that. */
	const LISTS = array( 'cache_reject_uri', 'cache_reject_cookies', 'cache_reject_ua', 'cache_query_strings', 'cache_purge_pages', 'exclude_css', 'exclude_js', 'exclude_inline_js', 'exclude_defer_js', 'exclude_lazyload', 'delay_js_exclusions', 'delay_js_exclusions_selected', 'delay_js_exclusions_selected_exclusions', 'remove_unused_css_safelist', 'preload_excluded_uri' );

	/** What is not true any more when a plugin is back. */
	const FREE = array( 'gone' => 0, 'how' => '', 'due' => 0, 'by' => 0, 'asked' => 0, 'leave' => 0, 'work' => 0, 'fails' => 0, 'failed' => 0, 'shown' => 0 );

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( is_multisite() ) {
			return;
		}
		add_action( 'deactivated_plugin', GuardNgin_Quiet::hook( array( __CLASS__, 'off' ) ) );
		add_action( 'deleted_plugin', GuardNgin_Quiet::hook( array( __CLASS__, 'deleted' ) ), 10, 2 );
		add_action( 'activated_plugin', GuardNgin_Quiet::hook( array( __CLASS__, 'on' ) ) );
		add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'look' ) ), PHP_INT_MAX );
		add_action( self::OPTION, array( __CLASS__, 'timer' ) );
	}

	/**
	 * Which of the plugins is this?
	 *
	 * @param string $file Folder/file.php.
	 * @return string Empty = none of them.
	 */
	public static function id( $file ) {
		if ( isset( self::FILES[ $file ] ) ) {
			return self::FILES[ $file ];
		}
		return in_array( basename( (string) $file ), GuardNgin_Vault_Link::MAIN, true ) ? 'vault' : '';
	}

	/**
	 * What is known about one plugin.
	 *
	 * @param string $id Id.
	 * @return array on = when GuardNgin saw it at work, not older than a week while GuardNgin runs. paid = it is the paid version, null = nobody
	 *               knows. gone = since when it is away, 0 = it is not. how = off or deleted. due = when GuardNgin brings it back by itself,
	 *               0 = it does not. by = number of the user who did it, 0 = not known. times = when GuardNgin brought it back. asked = why it
	 *               is a question: 1 = the second time, 2 = a person took the installation back. leave = since when a person wants it off. work =
	 *               when GuardNgin began to bring it back. fails = tries that did not work, failed = no more by itself. shown = the page says
	 *               it. login = see LOGIN. lists = see LISTS. was = the home page before they came back, and which of them. todo = what comes
	 *               after it is on again, tries = of the first one. back = when it came back. note = what the line on the page says about that:
	 *               login, hand. far = places where the backups went, and do not go any more.
	 */
	public static function state( $id ) {
		require_once __DIR__ . '/class-guardngin-lock.php'; // Only when there is something to say: nearly never in the request of a visitor.
		$all = GuardNgin_Lock::fresh( self::OPTION, array() );
		$one = is_array( $all ) && isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] : array();
		return $one + self::FREE + array( 'on' => 0, 'paid' => null, 'times' => array(), 'login' => array(), 'lists' => array(), 'was' => array(), 'todo' => array(), 'tries' => 0, 'back' => 0, 'note' => '', 'far' => array() );
	}

	/**
	 * Keep it.
	 *
	 * @param string $id  Id.
	 * @param array  $new Parts that are new.
	 */
	public static function save( $id, $new ) {
		if ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) {
			return;
		}
		$was        = self::state( $id );
		$all        = get_option( self::OPTION, array() );
		$all        = is_array( $all ) ? $all : array();
		$all[ $id ] = array_merge( $was, $new );
		$all[ $id ] === $was || update_option( self::OPTION, $all, false );
	}

	/**
	 * Is it away, or is GuardNgin still setting it up after it came back? Until then its settings say nothing about a person.
	 *
	 * @param string $id Id.
	 * @return bool
	 */
	public static function open( $id ) {
		$s = self::state( 'firewall' === $id ? 'aios' : $id );
		return $s['gone'] || $s['todo'];
	}

	/**
	 * Is it away, and can it still come back? Then nobody cleans up what it has left.
	 *
	 * @param string $id Id.
	 * @return bool
	 */
	public static function holds( $id ) {
		$s = self::state( $id );
		return $s['gone'] && ! $s['leave'];
	}

	/**
	 * Somebody switched a plugin off.
	 *
	 * @param string $file Folder/file.php.
	 */
	public static function off( $file ) {
		$id = self::id( $file );
		if ( $id && ! GuardNgin_Events::is_own() ) {
			if ( 'updraft' === $id ) {
				self::paid();
			}
			self::note( $id, 'off', get_current_user_id() );
		}
	}

	/**
	 * Somebody deleted a plugin. WordPress deletes only one that is off. When it was off already and GuardNgin knows nothing about it, it did
	 * not work with this website, or a person decided it long ago.
	 *
	 * @param string $file Folder/file.php.
	 * @param bool   $done It worked.
	 */
	public static function deleted( $file, $done = true ) {
		$id = self::id( $file );
		if ( $id && $done && ! GuardNgin_Events::is_own() && self::state( $id )['gone'] ) {
			self::note( $id, 'deleted', get_current_user_id() );
		}
	}

	/**
	 * A person switched it on again.
	 *
	 * @param string $file Folder/file.php.
	 */
	public static function on( $file ) {
		$id = self::id( $file );
		if ( $id && ! GuardNgin_Events::is_own() ) {
			self::came( $id );
		}
	}

	/**
	 * It is there again, and GuardNgin did not do it. Then nothing is left to do. Only one that was deleted and that GuardNgin cannot install
	 * itself is set up as it was.
	 *
	 * @param string $id Id.
	 */
	public static function came( $id ) {
		$s = self::state( $id );
		if ( $s['gone'] && ! $s['leave'] && 'deleted' === $s['how'] && ( 'rocket' === $id || $s['paid'] ) ) {
			self::save( $id, array( 'work' => time() ) );
			self::soon();
			return;
		}
		self::save( $id, array( 'on' => time(), 'todo' => array(), 'login' => array(), 'lists' => array(), 'was' => array() ) + self::FREE );
	}

	/**
	 * Is the paid version of UpdraftPlus there? WordPress deletes the files before it says so.
	 */
	public static function paid() {
		$dir = WP_PLUGIN_DIR . '/updraftplus/udaddons';
		GuardNgin_Sight::aside( // When nobody can look, what was known before stays.
			static function () use ( $dir ) {
				$is = GuardNgin_Sight::there( $dir, $sure );
				if ( $is || $sure ) {
					self::save( 'updraft', array( 'paid' => $is ? 1 : 0 ) );
				}
			}
		);
	}

	/**
	 * Files that somebody deleted past WordPress: the plugin is in the list of WordPress, and its file is not there. Nearly always one
	 * question to PHP for each plugin, and nothing more.
	 */
	public static function look() {
		$on = null;
		foreach ( self::PLUGINS as $id => $sign ) {
			if ( defined( $sign ) ) {
				continue;
			}
			$on = null === $on ? (array) get_option( 'active_plugins', array() ) : $on;
			foreach ( array_filter( $on, 'is_string' ) as $file ) {
				if ( self::id( $file ) === $id && GuardNgin_Sight::gone( WP_PLUGIN_DIR . '/' . $file ) ) {
					self::note( $id, 'deleted', 0 ); // In the middle of an update, too. The timer looks again.
				}
			}
		}
	}

	/**
	 * It is away: remember it, and plan the timer.
	 *
	 * @param string $id  Id.
	 * @param string $how off or deleted.
	 * @param int    $by  Number of the user, 0 = not known.
	 */
	public static function note( $id, $how, $by ) {
		$s   = self::state( $id );
		$new = array( 'how' => $how, 'on' => 0, 'shown' => 0 );
		if ( $s['gone'] && $s['how'] === $how && ! $s['work'] ) {
			return;
		}
		if ( $s['leave'] ) {
			self::save( $id, $new );
			return;
		}
		$often = $s['asked'];
		if ( $s['work'] > time() - self::SOON ) {
			$often = 1; // GuardNgin is bringing it back in this moment, and somebody takes it away again.
		} elseif ( ! $s['gone'] ) {
			foreach ( $s['times'] as $time ) {
				$often = $time > time() - self::TWICE ? 1 : $often;
			}
		}
		if ( ! $s['gone'] ) {
			// A check sees it once a week at least. Longer ago: GuardNgin itself was away, and nobody knows on which day this plugin went.
			$since = ! $by && $s['on'] && $s['on'] < time() - 2 * self::OLD ? $s['on'] : time();
			$new  += array( 'gone' => $since, 'fails' => 0, 'failed' => 0, 'back' => 0, 'note' => '', 'todo' => array(), 'tries' => 0, 'was' => array() );
			if ( ! $s['todo'] ) {
				// Else the ones from before did not come back yet.
				$new['login'] = self::login( $id );
				$new['lists'] = 'rocket' === $id ? self::lists() : array();
			}
		}
		$from        = $s['gone'] ? $s['gone'] : $new['gone'];
		$soon        = 'deleted' === $how && ( $by || 'aios' !== $id ); // Without wp-admin: see the top of this file.
		$new['work'] = 0;
		$new['by']   = $by ? $by : $s['by'];
		$never       = $often || ( $s['gone'] && $s['failed'] );
		$new['due']  = $never ? 0 : ( $soon ? time() + self::SOON : $from + self::LATER );
		self::save( $id, array( 'asked' => $often ) + $new );
		self::soon();
	}

	/**
	 * The login address that All-In-One Security has made, so that it can come back with the same one.
	 *
	 * @param string $id Id.
	 * @return array See LOGIN. Empty = the login page is at the address of WordPress.
	 */
	private static function login( $id ) {
		$all = 'aios' === $id ? get_option( 'aio_wp_security_configs' ) : null;
		$out = array();
		foreach ( is_array( $all ) ? self::LOGIN : array() as $name ) {
			if ( isset( $all[ $name ] ) && is_scalar( $all[ $name ] ) ) {
				$out[ $name ] = (string) $all[ $name ];
			}
		}
		return empty( $out[ self::LOGIN[0] ] ) || empty( $out[ self::LOGIN[1] ] ) ? array() : $out;
	}

	/**
	 * The lists of WP Rocket. Nothing that looks like a key or an address of a person.
	 *
	 * @return array Name => entries.
	 */
	private static function lists() {
		$all = get_option( 'wp_rocket_settings' );
		$out = array();
		foreach ( is_array( $all ) ? array_intersect_key( $all, array_flip( self::LISTS ) ) : array() as $name => $list ) {
			$list = array_filter(
				array_slice( (array) $list, 0, 100 ),
				static function ( $one ) {
					return is_string( $one ) && '' !== $one && strlen( $one ) <= 200 && ! preg_match( '~@|(?=[a-z]*\d)[a-z\d]{24}|(?:key|token|secret|pass(?:word)?)=~i', $one );
				}
			);
			if ( $list ) {
				$out[ $name ] = array_values( $list );
			}
		}
		return $out;
	}

	/**
	 * Let the timer come soon, or leave it when it comes earlier.
	 */
	public static function soon() {
		$next = wp_next_scheduled( self::OPTION );
		if ( ! $next || $next > time() + self::SOON ) {
			self::plan( self::SOON );
		}
	}

	/**
	 * Plan the timer.
	 *
	 * @param int $in Seconds. 0 = there is nothing to do.
	 */
	public static function plan( $in ) {
		wp_clear_scheduled_hook( self::OPTION );
		if ( $in ) {
			wp_schedule_single_event( time() + $in, self::OPTION );
		}
	}

	/**
	 * The timer.
	 */
	public static function timer() {
		if ( is_multisite() || ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) ) {
			return;
		}
		self::plan( self::AGAIN ); // First of all: WordPress has taken the timer out already, and PHP can be killed at any moment.
		guardngin_load_checks();
		if ( ! GuardNgin_Schedule::may( self::OPTION ) ) {
			return;
		}
		GuardNgin_Schedule::follow();
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			self::plan( 2 * MINUTE_IN_SECONDS );
			return;
		}
		if ( ! GuardNgin_Pace::settle() ) { // join 160: the website still rests from the last question.
			GuardNgin_Lock::give( $lock );
			self::plan( (int) ceil( GuardNgin_Pace::wait() ) );
			return;
		}
		try {
			GuardNgin_Return_Work::go_on();
			self::plan( GuardNgin_Return_Work::next() );
		} finally {
			GuardNgin_Lock::give( $lock );
		}
	}
}
