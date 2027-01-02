<?php
/**
 * The timer: a short round every night and the complete one once a week, in small parts. There is no setting for it.
 *
 * Every website has its own minute and weekday, so the websites of one server do not run together.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-clock.php';

/**
 * Class GuardNgin_Schedule
 */
class GuardNgin_Schedule {

	const HOOK = GuardNgin_Clock::HOOK; // The old name.
	const PART = GuardNgin_Clock::PART; // The old name.

	/**
	 * Option: day and calls = how often the website called itself on this day; usual = seconds of its usual answer, took =
	 * of its last one, good = when that was as usual; since = another website of this server works since then, and a check waits for it;
	 * bad = when its last answer was not good, code = that answer: 0 = none, 200 to 499 = it came, but slower than usual;
	 * seen = when this version first saw a round that an older one began;
	 * until = the slow chain sleeps until then, asked = when it called, missed = so many of its calls started nothing, see slowly().
	 */
	const CHAIN = 'guardngin_chain';

	/** Calls on one day at most. A whole night has time for about 3,500. */
	const CALLS = 4000;

	const BREATH = GuardNgin_Clock::BREATH; // The old name.

	/** lane quiet-wait: a round that waits for a change looks again after so many seconds, or later. */
	const LOOK = 30;

	/**
	 * lane quiet-wait: seconds between two steps of the slow chain, see slowly(): at least, at least on a slow website, and at most. No request
	 * sleeps longer than GAP: many servers end a request after 30 seconds.
	 */
	const GAP      = 15;
	const GAP_SLOW = 30;
	const GAP_MOST = 60;

	/** lane quiet-wait: a request that sleeps for the slow chain is not older than this at its end, together with the work that it has done before. */
	const GAP_AGE = 25;

	/** lane quiet-wait: a round waits so long for a change, and then goes on without it. It stands here because the command line asks halted() without the checks. */
	const HELD = 30 * MINUTE_IN_SECONDS;

	/** The website is slower than usual: go on after this time. */
	const REST = 10 * MINUTE_IN_SECONDS;

	/** lane slow: but the first rests of a check are shorter. A repair keeps the server busy for some seconds, not for ten minutes. */
	const RESTS = array( MINUTE_IN_SECONDS, 2 * MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS );

	/** A round that began so long ago and is not over did not come to its end. */
	const HALTED = 3 * HOUR_IN_SECONDS;

	/**
	 * Nothing went on in a round for so long: it stands still. Two pauses of REST, so a slow website alone is no reason. The time in which
	 * it waits for another website on purpose does not count, see WAIT.
	 */
	const STILL = 20 * MINUTE_IN_SECONDS;

	/** So long a check waits for another website on the same server, see may(). */
	const WAIT = HOUR_IN_SECONDS;

	/**
	 * Only for tests: takes the place of sleep().
	 *
	 * @var callable|null
	 */
	public static $nap = null;

	const LAST = GuardNgin_Clock::LAST; // The old name.

	/** Option: version that has put its timers and settings in order. */
	const VERSION = 'guardngin_version';

	const HOUR = GuardNgin_Clock::HOUR; // The old name.
	const MINUTES = GuardNgin_Clock::MINUTES; // The old name.

	const CLEARING = GuardNgin_Clock::CLEARING; // The old name.

	/** Option while the rule for PHP files stands in a cache folder and is not proven yet, see GuardNgin_Cache_Rule. */
	const CACHE_OPEN = 'guardngin_cache_open';

	/** Option: sum of the login keys that the saved pages were made with. Also the name of the timer that clears them. */
	const KEYS = 'guardngin_keys';

	const FIX_OPEN = GuardNgin_Clock::FIX_OPEN; // The old name.

	/** A fix comes to its end in this time. After it, PHP was killed. */
	const FIX_TIME = 90;

	/** Option and timer of GuardNgin_Used_Css. */
	const CSS = 'guardngin_used_css';

	/** Timer: pages for visitors can have too little memory, see GuardNgin_Memory. lane memory */
	const MEMORY = 'guardngin_memory';

	/** Seconds: the next check comes "in some minutes". */
	const SOON = 20 * MINUTE_IN_SECONDS;

	/** The page cache is cleared for new keys so many times a day at most: a plugin could give other keys every time. */
	const KEYS_A_DAY = 3;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( GuardNgin_Clock::HOOK, array( __CLASS__, 'start' ) );
		add_action( GuardNgin_Clock::PART, array( __CLASS__, 'part' ) );
		add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'upgrade' ) ), 1 );
		add_action( 'init', array( __CLASS__, 'finish_clearing' ), PHP_INT_MAX );
		add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'finish_cache_rule' ) ), PHP_INT_MAX );
		add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'look_at_keys' ) ), PHP_INT_MAX );
		add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'look_at_fix' ) ), PHP_INT_MAX );
		add_filter( 'upgrader_source_selection', GuardNgin_Quiet::hook( array( __CLASS__, 'new_version' ) ), 5 );
		add_action( self::KEYS, array( __CLASS__, 'new_keys' ) );
		add_action( GuardNgin_Clock::FIX_OPEN, array( __CLASS__, 'finish_fix' ) );
		add_action( self::CSS, array( __CLASS__, 'used_css' ) );
		add_action( self::MEMORY, array( __CLASS__, 'more_memory' ) ); // lane memory
		add_action( 'updraftplus_prune_retained_backups_finished', GuardNgin_Quiet::hook( array( __CLASS__, 'backup_made' ) ) ); // lane 156
		// After WordPress has made the tables of the new site.
		add_action( 'wp_initialize_site', array( __CLASS__, 'new_site' ), 900 );
	}

	/**
	 * Switched on: first round after five minutes.
	 *
	 * @param bool $network Switched on for the whole network.
	 */
	public static function activate( $network = false ) {
		GuardNgin_Quiet::over( false );
		self::each_site( $network, array( __CLASS__, 'first' ) );
	}

	/**
	 * Plan the first round. Known results are not made again at once.
	 */
	public static function first() {
		if ( ! wp_next_scheduled( GuardNgin_Clock::HOOK ) && ! get_option( 'guardngin_results' ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, GuardNgin_Clock::HOOK );
		}
		GuardNgin_Bar::plan(); // lane 153: what was saved before it was switched off can be old.
		self::set();
		self::look_at_memory(); // lane memory: switched off, GuardNgin had taken its change away.
	}

	/**
	 * Switched off: no timer stays behind.
	 *
	 * @param bool $network Switched off for the whole network.
	 */
	public static function deactivate( $network = false ) {
		require_once __DIR__ . '/class-guardngin-maintenance.php'; // lane 170: a plain request has it only while the page is on.
		self::each_site(
			$network,
			static function () {
				$timers = static function () {
					wp_clear_scheduled_hook( GuardNgin_Clock::HOOK );
					wp_clear_scheduled_hook( GuardNgin_Clock::PART );
					wp_clear_scheduled_hook( self::KEYS );
					wp_clear_scheduled_hook( GuardNgin_Clock::FIX_OPEN );
					wp_clear_scheduled_hook( self::CSS );
					wp_clear_scheduled_hook( self::MEMORY ); // lane memory
					wp_clear_scheduled_hook( GuardNgin_Pictures::HOOK );
					wp_clear_scheduled_hook( GuardNgin_Pictures::NIGHT );
					wp_clear_scheduled_hook( GuardNgin_Updates::RESULT );
					wp_clear_scheduled_hook( GuardNgin_Vault::TIMER );
					wp_clear_scheduled_hook( GuardNgin_Portal::HOOK ); // lane connect
					wp_clear_scheduled_hook( GuardNgin_Clean_Timer::HOOK ); // lane clean.
					wp_clear_scheduled_hook( 'puc_cron_check_updates-guardngin' ); // Of the update checker.
					// lane quiet
					wp_clear_scheduled_hook( GuardNgin_Again::HOOK );
					// lane standard.
					wp_clear_scheduled_hook( GuardNgin_Standard_Timer::OPEN );
					wp_clear_scheduled_hook( 'guardngin_cache_swap' ); // lane cache. Its class is not loaded yet.
					wp_clear_scheduled_hook( 'guardngin_security_swap' ); // lane security-switch. Its class is not loaded yet.
					// lane back.
					wp_clear_scheduled_hook( GuardNgin_Return::OPTION );
					wp_clear_scheduled_hook( GuardNgin_Standard_Timer::FONTS );
					// lane redirect.
					wp_clear_scheduled_hook( GuardNgin_Redirects::MOVE );
					wp_clear_scheduled_hook( GuardNgin_New_Address::HOOK ); // lane missing
					wp_clear_scheduled_hook( GuardNgin_Output::GONE ); // lane zoom
					wp_clear_scheduled_hook( GuardNgin_Output::DUE ); // lane 155
					wp_clear_scheduled_hook( GuardNgin_Bar::COMMENTS ); // lane 153
					wp_clear_scheduled_hook( 'guardngin_update_night' ); // lane 157
					wp_clear_scheduled_hook( 'guardngin_update_pages' ); // lane 157
					wp_clear_scheduled_hook( GuardNgin_Calm::OLD ); // lane 170
					wp_clear_scheduled_hook( GuardNgin_Maintenance::HOOK ); // lane 170
					wp_clear_scheduled_hook( GuardNgin_Maintenance::HOOK, array( 'end' ) ); // lane 170
					delete_option( GuardNgin_Maintenance::SWITCH ); // lane 170: nobody is there any more who ends it.
				};
				$timers();
				// Nobody looks after these any more.
				guardngin_load_checks();
				GuardNgin_Redirect_Move::release(); // lane redirect: before finish_open(), which closes its line.
				$lock = GuardNgin_Lock::take();
				$lock && GuardNgin_Steps::let_go(); // lane slow
				GuardNgin_Steps::cancel( 'GuardNgin was switched off in the middle of the test.' );
				if ( $lock ) {
					GuardNgin_Fixes::finish_open();
					// lane standard.
					GuardNgin_Standard::leave();
					GuardNgin_Lock::give( $lock );
				}
				// Else another request is in the middle of it. Its note stays, for the case that it does not come to an end.
				GuardNgin_Clean::leave(); // lane clean: it takes the lock itself.
				GuardNgin_Backup_New::release(); // lane 156: the new backup does not start, and its marks on the older ones go.
				GuardNgin_Old_Pictures::release();
				delete_option( GuardNgin_Pictures_Now::OPTION );
				GuardNgin_Rules::back();
				GuardNgin_Below::mend(); // lane look156
				GuardNgin_Cache_Rule::finish( true );
				GuardNgin_Cache_Swap::release(); // lane cache
				GuardNgin_Security_Swap::release(); // lane security-switch
				self::leave();
				// All this takes some seconds, and it asks the website. GuardNgin still worked in those requests, and in the ones
				// of visitors, so timers can be there again. This request still has the list of timers from its beginning.
				wp_cache_delete( 'alloptions', 'options' );
				wp_cache_delete( 'cron', 'options' );
				$timers();
			}
		);
		// The last line in History. After this the same process can delete GuardNgin.
		GuardNgin_Quiet::run(
			static function () {
				GuardNgin_Watch::plugin_off( GUARDNGIN_BASENAME );
			}
		);
		GuardNgin_Quiet::over( true );
	}

	/**
	 * A change of a .htaccess or of the addresses that is not proven goes back at once, because the version changes: an older one does not know
	 * how to do that.
	 */
	private static function finish_change() {
		if ( false !== get_option( 'guardngin_steps' ) ) {
			guardngin_load_checks();
			GuardNgin_Steps::cancel( 'GuardNgin was updated in the middle of the test.' );
		}
		if ( false !== get_option( 'guardngin_htaccess_open' ) ) {
			guardngin_load_checks();
			GuardNgin_Htaccess::back();
		}
	}

	/**
	 * Another version of GuardNgin takes the place of this one, also an older one from a zip file.
	 *
	 * @param mixed $source Folder of the new files.
	 * @return mixed Not changed.
	 */
	public static function new_version( $source ) {
		if ( is_string( $source ) && basename( untrailingslashit( $source ) ) === dirname( GUARDNGIN_BASENAME ) ) {
			self::finish_change();
		}
		return $source;
	}

	/**
	 * Take the lines in the public folder and the file in wp-includes away.
	 */
	private static function leave() {
		if ( GuardNgin_Https::has_rule() ) {
			if ( GuardNgin_Https::leave() ) {
				GuardNgin_Events::add( 'guard', 'https', 'info', 'The rule for https ended together with GuardNgin', array( 'what' => 'http does not lead to https any more. The addresses of the website still start with https.' ) );
			} else {
				GuardNgin_Events::add( 'guard', 'left-https', 'todo', 'The rule of GuardNgin for https is still in a file', array( 'what' => 'WordPress could not take it out of the file ' . GuardNgin_Headers::file() . '. It leads http to https, and that is right as long as https works. When it must go, ask the hosting company to take out everything from "# BEGIN GuardNgin https" to "# END GuardNgin https".' ) );
			}
		}
		// lane log
		if ( ! GuardNgin_Logs::leave() ) {
			GuardNgin_Events::add( 'guard', 'left-logs', 'todo', 'The rule of GuardNgin for logs is still in a file', array( 'what' => 'WordPress could not take it out of the file ' . GuardNgin_Headers::file() . '. It only stops visitors from opening a log of PHP errors, so it does no harm. When it must go, ask the hosting company to take out everything from "# BEGIN GuardNgin logs" to "# END GuardNgin logs".' ) );
		}
		$r = GuardNgin_Headers::leave();
		if ( $r['left'] ) {
			GuardNgin_Events::add( 'guard', 'left', 'todo', 'Lines of GuardNgin are still in a file', array( 'what' => 'WordPress could not change the file ' . $r['left'] . '. Ask the hosting company to take everything out from "# BEGIN GuardNgin headers" to "# END GuardNgin headers", but not what somebody else wrote in between. When one of these two lines is missing, take out only the other one and the lines with X-Powered-By and with max-age. No page breaks because of these lines.' . ( $r['age'] ? ' One of them is HSTS, so browsers go on to open this website only with https.' : '' ) ) );
		} elseif ( $r['age'] ) {
			GuardNgin_Events::add( 'guard', 'hsts', 'info', 'HSTS ended together with GuardNgin', array( 'what' => 'Browsers can remember it until ' . wp_date( 'Y-m-d', time() + $r['age'] ) . '. Keep https working.' ) );
		}
		if ( $r['others'] ) {
			GuardNgin_Events::add( 'guard', 'others', 'info', 'Somebody else wrote lines between the lines of GuardNgin', array( 'what' => 'They stay in the file .htaccess of the public folder. Only the lines of GuardNgin ' . ( $r['left'] ? 'should go.' : 'are out.' ) ) );
		}
		if ( ! ( is_multisite() && ! is_main_site() ) && GuardNgin_Includes::is_ours() && ! GuardNgin_Includes::open()['ok'] ) {
			GuardNgin_Events::add( 'guard', 'left-includes', 'todo', 'A file of GuardNgin is still there', array( 'what' => 'WordPress could not delete the file ' . GuardNgin_Includes::file() . '. It only closes PHP files that nobody needs to open. Ask the hosting company to delete it.' ) );
		}
		// lane memory
		$left = is_multisite() && ! is_main_site() ? array() : GuardNgin_Memory::out();
		if ( $left ) {
			GuardNgin_Events::add( 'guard', 'left-memory', 'todo', 'GuardNgin still gives pages more memory', array( 'what' => 'WordPress could not change this: ' . implode( ', ', $left ) . '. Ask the hosting company to delete the file ' . GuardNgin_Memory::NAME . ', and to take out the lines from "; BEGIN GuardNgin memory" to "; END GuardNgin memory" in the other one. No page breaks because of it.' ) );
		}
		// lane values
		$left = is_multisite() && ! is_main_site() ? array() : GuardNgin_Values::out();
		if ( $left ) {
			// The values are still in the file, so visitors must not read it: the rule stays too.
			$left = array_merge( $left, GuardNgin_Ini_Rule::has( GuardNgin_Htaccess::read( GuardNgin_Headers::file() ) ) ? array( GuardNgin_Headers::file() ) : array() );
		} elseif ( ! GuardNgin_Ini_Rule::leave() ) {
			$left = array( GuardNgin_Headers::file() );
		}
		if ( $left ) {
			GuardNgin_Events::add( 'guard', 'left-values', 'todo', 'Lines of GuardNgin with PHP values are still in a file', array( 'what' => 'WordPress could not change this: ' . implode( ', ', $left ) . '. Ask the hosting company to take out the lines from "; BEGIN GuardNgin values" to "; END GuardNgin values", and from "# BEGIN GuardNgin settings files" to "# END GuardNgin settings files". No page breaks because of them.' ) );
		}
	}

	/**
	 * Do something on this site, or on every site of a network.
	 *
	 * @param bool     $network All sites.
	 * @param callable $do      Work.
	 */
	private static function each_site( $network, $do ) {
		if ( ! $network || ! is_multisite() ) {
			$do();
			return;
		}
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $id ) {
			switch_to_blog( $id );
			$do();
			restore_current_blog();
		}
	}

	/**
	 * A new site in the network gets its timer too, when GuardNgin is active for the whole network.
	 *
	 * @param WP_Site $site New site.
	 */
	public static function new_site( $site ) {
		if ( isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ GUARDNGIN_BASENAME ] ) ) {
			switch_to_blog( $site->blog_id );
			self::first();
			restore_current_blog();
		}
	}

	/**
	 * PHP stopped while the rule in a cache folder was tested: take the rule out again.
	 *
	 * Runs in every request, so it asks only the options that WordPress has loaded anyway.
	 */
	public static function finish_cache_rule() {
		$all  = wp_load_alloptions();
		$open = empty( $all[ self::CACHE_OPEN ] ) ? null : maybe_unserialize( $all[ self::CACHE_OPEN ] );
		if ( is_array( $open ) && $open['time'] < time() - 90 ) {
			guardngin_load_checks();
			GuardNgin_Cache_Rule::finish();
		}
	}

	/**
	 * PHP stopped while the CSS files were deleted: clear the saved pages now, because they link files that are gone.
	 *
	 * Runs in every request, so it asks only the options that WordPress has loaded anyway. The fix itself needs less
	 * than half a minute, and is not disturbed in that time. When the mark cannot be written nothing is cleared: else every
	 * visitor would do it.
	 */
	public static function finish_clearing() {
		$all = wp_load_alloptions();
		if ( empty( $all[ GuardNgin_Clock::CLEARING ] ) ) {
			return;
		}
		list( $since, $tries ) = array_map( 'intval', explode( '|', $all[ GuardNgin_Clock::CLEARING ] . '|0' ) );
		if ( $since > time() - 30 ) {
			return;
		}
		if ( $tries < 5 && function_exists( 'rocket_clean_domain' ) ) {
			// Not all visitors of this moment do it. When PHP stops again, the mark is still there for the next one.
			$marked = GuardNgin_Quiet::run(
				static function () use ( $tries ) {
					return update_option( GuardNgin_Clock::CLEARING, time() . '|' . ( $tries + 1 ), true );
				}
			);
			if ( ! $marked ) {
				return;
			}
			require_once __DIR__ . '/class-guardngin-fixes.php';
			try {
				// Something else can have cleared them in this request already, before the files were gone.
				GuardNgin_Fixes::rocket_pages();
			} catch ( Throwable $e ) {
				GuardNgin_Quiet::log( $e->getMessage(), $e->getFile(), $e->getLine() );
				return;
			}
		}
		GuardNgin_Quiet::run(
			static function () {
				delete_option( GuardNgin_Clock::CLEARING );
			}
		);
	}

	/**
	 * Sum of the keys that forms and logins use, also with what a security plugin adds to them. It says nothing about them.
	 *
	 * @return string
	 */
	private static function keys() {
		return substr( hash( 'sha256', 'guardngin|' . wp_salt( 'nonce' ) . '|' . wp_salt( 'auth' ) ), 0, 16 );
	}

	/**
	 * Did the keys change? New ones in wp-config.php, or All-In-One Security. Every saved page then has an old form key, and
	 * its form does not work. Asks only what WordPress has loaded anyway; the timer does the work.
	 */
	public static function look_at_keys() {
		if ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) {
			return;
		}
		$all = wp_load_alloptions();
		if ( empty( $all[ self::KEYS ] ) ) {
			update_option( self::KEYS, self::keys(), true );
		} elseif ( self::keys() !== $all[ self::KEYS ] && ! wp_next_scheduled( self::KEYS ) ) {
			wp_schedule_single_event( time(), self::KEYS );
		}
	}

	/**
	 * The page cache was cleared for the keys of now: new_keys() has nothing to do.
	 */
	public static function keys_known() {
		update_option( self::KEYS, self::keys(), true );
		// Planned by a visitor between the change and now.
		wp_clear_scheduled_hook( self::KEYS );
	}

	/**
	 * The keys are new: clear the page cache once.
	 */
	public static function new_keys() {
		guardngin_load_checks();
		$now = self::keys();
		if ( GuardNgin_Lock::fresh( self::KEYS ) === $now ) {
			return;
		}
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::KEYS );
			return;
		}
		try {
			$cache = GuardNgin_Tools::page_cache();
			$done  = array();
			foreach ( GuardNgin_Fix_Log::log() as $l ) {
				if ( 'cache-keys' === $l['fix'] && $l['time'] > time() - DAY_IN_SECONDS ) {
					$done[] = $l['time'];
				}
			}
			if ( count( $done ) >= self::KEYS_A_DAY ) {
				wp_schedule_single_event( min( $done ) + DAY_IN_SECONDS + MINUTE_IN_SECONDS, self::KEYS );
				return;
			}
			if ( 'WP Rocket' === $cache ) {
				// "open" is the sum of no keys: when PHP stops now, the next request plans this job again. Only when that can
				// be saved, because then the log can be too, and it counts how often this was tried.
				if ( 'open' !== GuardNgin_Lock::fresh( self::KEYS ) && ! update_option( self::KEYS, 'open', true ) ) {
					return;
				}
				if ( GuardNgin_Fixes::apply( 'cache-keys', 'automatic', 'cache' )['ok'] ) {
					update_option( self::KEYS, $now, true );
				} else {
					wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, self::KEYS );
				}
				return;
			}
			if ( ! update_option( self::KEYS, $now, true ) || ! $cache ) {
				return;
			}
			if ( ! in_array( 'cache-keys', array_column( GuardNgin_Events::all( time() - DAY_IN_SECONDS, 0 ), 'id' ), true ) ) {
				GuardNgin_Events::add( 'guard', 'cache-keys', 'todo', 'The login keys of WordPress changed: clear the page cache', array( 'what' => 'The saved pages have old form keys, so their forms do not work. Clear the cache in ' . $cache ) );
			}
		} finally {
			GuardNgin_Lock::give( $lock );
		}
	}

	/**
	 * Was PHP killed in a fix after its change and before the end of its test? Asks only what WordPress has loaded anyway;
	 * the timer does the work.
	 */
	public static function look_at_fix() {
		if ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) {
			return;
		}
		$all = wp_load_alloptions();
		if ( ! empty( $all[ GuardNgin_Clock::FIX_OPEN ] ) && (int) $all[ GuardNgin_Clock::FIX_OPEN ] <= time() - self::FIX_TIME && ! wp_next_scheduled( GuardNgin_Clock::FIX_OPEN ) ) {
			wp_schedule_single_event( time(), GuardNgin_Clock::FIX_OPEN );
		}
	}

	/**
	 * Test the change of such a fix.
	 */
	public static function finish_fix() {
		guardngin_load_checks();
		$lock = GuardNgin_Lock::take();
		$lock && GuardNgin_Steps::let_go(); // lane slow
		// Not in the middle of a change that needs several requests either: both test the website.
		if ( $lock && self::is_changing() ) {
			GuardNgin_Lock::give( $lock );
			$lock = '';
		}
		if ( ! $lock ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, GuardNgin_Clock::FIX_OPEN );
			return;
		}
		try {
			GuardNgin_Fixes::finish_open();
		} finally {
			GuardNgin_Lock::give( $lock );
		}
	}

	/**
	 * Pages that wait too long for the reduced CSS of WP Rocket.
	 */
	public static function used_css() {
		guardngin_load_checks();
		GuardNgin_Used_Css::run();
	}

	/**
	 * lane memory: give pages for visitors more.
	 */
	public static function more_memory() {
		guardngin_load_checks();
		// A test of a change does not wait for other websites, see may(). When none of them is at work, a round goes on at once after it.
		GuardNgin_Lock::pool();
		self::follow();
		GuardNgin_Memory::timer();
	}

	/**
	 * lane memory: when this request began with too little, so does every page. That is repaired before anything else: a website with too little
	 * can stop in any request. In a request of the timer it runs in the same one, and before the other work that is waiting, because WordPress
	 * goes by the time. The command line has settings of its own, so there the timer finds it out.
	 */
	private static function look_at_memory() {
		$is = defined( 'GUARDNGIN_MEMORY' ) ? (int) wp_convert_hr_to_bytes( (string) GUARDNGIN_MEMORY ) : 0;
		if ( ( 'cli' === PHP_SAPI || ( $is > 0 && $is < 256 * MB_IN_BYTES ) ) && ( ! is_multisite() || is_main_site() ) ) {
			GuardNgin_Clock::at( self::MEMORY, time() - 10 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * After an update, and when the timer is gone for another reason. Never in the request of a visitor.
	 */
	public static function upgrade() {
		if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		$all = wp_load_alloptions();
		if ( ! isset( $all[ self::VERSION ] ) || GUARDNGIN_VERSION !== $all[ self::VERSION ] ) {
			self::look_at_memory(); // lane memory: first, because PHP can stop in what follows.
			// A round that is half done counts steps of the old version. A complete one follows.
			foreach ( array( 'guardngin_round', 'guardngin_jobs', 'guardngin_alerted' ) as $name ) {
				delete_option( $name );
			}
			wp_clear_scheduled_hook( GuardNgin_Clock::PART );
			self::finish_change();
			GuardNgin_Settings::upgrade();
			GuardNgin_Updates::upgraded();
			GuardNgin_Watch::sign_again();
			$was = isset( $all[ self::VERSION ] ) ? $all[ self::VERSION ] : '0';
			self::forget_leftovers();
			// lane 157: known holes are closed by itself, and this is when that came to the website, see GuardNgin_Update_Holes. Written once.
			get_option( 'guardngin_update_holes' ) || update_option( 'guardngin_update_holes', array( 'start' => time() ), true );
			if ( version_compare( $was, '1.3.8', '<' ) ) {
				guardngin_load_checks();
				GuardNgin_Cache_Rule::forget_refusals();
			}
			if ( version_compare( $was, '1.5.5', '<' ) ) {
				// lane 155: until then a repair was off for 90 days when the website broke off by itself in its test.
				guardngin_load_checks();
				GuardNgin_Breaks::upgrade();
				GuardNgin_Redirects::load() && GuardNgin_Redirect_List::seal_again();
				// It is read in every request. While it does not exist, that is a question to the database each time.
				null === get_option( GuardNgin_Vault::OPTION, null ) && update_option( GuardNgin_Vault::OPTION, array(), true );
			}
			// lane slow: a repair that got no answer in its test waited for some days, as if it did not work. Once, and the lines above do it too.
			if ( false === get_option( 'guardngin_pace' ) ) {
				guardngin_load_checks();
				version_compare( $was, '1.5.5', '<' ) || GuardNgin_Breaks::upgrade();
				update_option( GuardNgin_Pace::OPTION, array(), false );
			}
			// lane sender: 1.5.9 had a point about it. Without this its button would stay until the next check.
			if ( GuardNgin_Sender::asleep() ) {
				$kept = get_option( 'guardngin_results' );
				if ( is_array( $kept ) && isset( $kept['vault']['items'] ) && is_array( $kept['vault']['items'] ) ) {
					$kept['vault']['items'] = array_values( wp_list_filter( $kept['vault']['items'], array( 'id' => 'email-sender' ), 'NOT' ) );
					update_option( 'guardngin_results', $kept, false );
				}
			}
			$again = version_compare( $was, '1.3.1', '<' ) && GuardNgin_Rules::forget_server();
			$look  = ! $again && version_compare( $was, '1.3.1', '<' ) && GuardNgin_Rules::is_behind();
			// The kept results are from the checks of the old version, and one of them can ask a person for something that this one does by
			// itself. So a complete round comes in some minutes, and until its end the dashboard does not say "All fine".
			( $again || get_option( 'guardngin_results' ) ) && self::mark( 'again' );
			$look && self::mark( 'look' );
			update_option( self::VERSION, GUARDNGIN_VERSION, true );
			GuardNgin_Bar::plan(); // lane 153
			// lane divi-order: the saved pages have the old order of the scripts. Once, in some minutes, or at the end of the round that comes now.
			if ( version_compare( $was, '1.6.0.2', '<' ) && GuardNgin_Divi_Order::is_divi() && ! wp_next_scheduled( GuardNgin_Output::DUE ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS + GuardNgin_Clock::share( 'update', 2 * MINUTE_IN_SECONDS ), GuardNgin_Output::DUE );
			}
			// After the mark: when PHP stops here, it does not stop in every request.
			if ( ! GuardNgin_Watch::first_look() || GuardNgin_Clock::last( 'again' ) || $look ) {
				// Not all websites of a server at the same moment. A change that people notice waits for the night: GuardNgin_Fixes::next().
				self::soon( time() + MINUTE_IN_SECONDS + GuardNgin_Clock::share( 'update', 2 * MINUTE_IN_SECONDS ) );
			}
		}
		self::set();
	}

	/**
	 * Until 1.2 a table or folder was "of a plugin that is gone" after a look at one list, and that was wrong for those
	 * that several plugins or the paid version use. The kept point would stay up to a week and ask somebody to delete them.
	 * The same for pictures in posts that nobody can open, and for the advice to let All-In-One Security change the keys.
	 */
	public static function forget_leftovers() {
		$all = get_option( 'guardngin_results' );
		foreach ( array( 'housekeeping' => array( 'house-old-tables', 'house-client-tables', 'house-leftovers' ), 'content' => array( 'content-pictures', 'content-parts' ), 'security' => array( 'security-aios-on' ) ) as $module => $ids ) {
			if ( empty( $all[ $module ]['items'] ) ) {
				continue;
			}
			$items = array();
			foreach ( $all[ $module ]['items'] as $i ) {
				if ( ! in_array( $i['id'], $ids, true ) ) {
					$items[] = $i;
				}
			}
			$all[ $module ]['items'] = $items;
			update_option( 'guardngin_results', $all, false );
		}
	}

	/**
	 * Plan the next night, when it is not planned yet.
	 */
	public static function set() {
		if ( wp_get_schedule( GuardNgin_Clock::HOOK ) ) {
			// Until 1.1 the timer repeated itself every week or month.
			wp_clear_scheduled_hook( GuardNgin_Clock::HOOK );
		}
		if ( ! wp_next_scheduled( GuardNgin_Clock::HOOK ) ) {
			// Not repeated by WordPress: "every 24 hours" leaves the night when the clocks change.
			wp_schedule_single_event( GuardNgin_Clock::next(), GuardNgin_Clock::HOOK );
		}
		self::lost();
	}

	/** The old name of GuardNgin_Clock::share(). */
	public static function share( $what, $max ) {
		return GuardNgin_Clock::share( $what, $max );
	}

	/** The old name of GuardNgin_Clock::is_night(). */
	public static function is_night( $now = null ) {
		return GuardNgin_Clock::is_night( $now );
	}

	/** The old name of GuardNgin_Clock::is_quiet(). */
	public static function is_quiet( $now = null ) {
		return GuardNgin_Clock::is_quiet( $now );
	}

	/** The old name of GuardNgin_Clock::here(). */
	public static function here() {
		return GuardNgin_Clock::here();
	}

	/** The old name of GuardNgin_Clock::next(). */
	public static function next( $now = null ) {
		return GuardNgin_Clock::next( $now );
	}

	/**
	 * Which round is it at this time? The complete one takes the place of the short one in its night. When it was
	 * missed, because nobody opened the website, the next night does it.
	 *
	 * @param int|null $now Time.
	 * @return string daily or weekly.
	 */
	public static function kind( $now = null ) {
		$now  = null === $now ? time() : $now;
		$last = GuardNgin_Clock::last( 'again' ) ? 0 : GuardNgin_Clock::last( 'weekly' );
		$day  = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( GuardNgin_Clock::here() )->setTime( 12, 0 );
		for ( $n = 0; $n < 8; $n++ ) {
			$at = GuardNgin_Clock::night( $day )->getTimestamp();
			if ( $at <= $now && GuardNgin_Clock::share( 'weekday', 7 ) === (int) $day->format( 'w' ) ) {
				return $last < $at ? 'weekly' : 'daily';
			}
			$day = $day->modify( '-1 day' );
		}
		return 'weekly';
	}

	/** The old name of GuardNgin_Clock::last(). */
	public static function last( $kind ) {
		return GuardNgin_Clock::last( $kind );
	}

	/**
	 * A round ended by itself.
	 *
	 * @param string $kind daily or weekly.
	 */
	public static function ended( $kind ) {
		$all          = get_option( GuardNgin_Clock::LAST, array() );
		$all          = is_array( $all ) ? $all : array();
		$all[ $kind ] = time();
		unset( $all['soon'] );
		if ( 'weekly' === $kind ) {
			unset( $all['again'] );
		}
		if ( isset( $all['early'] ) ) {
			// join 1517: that round has run, so a late one by day is not taken for another. Only when it still comes, the mark stays.
			GuardNgin_Clock::read_timers();
			$next = wp_next_scheduled( GuardNgin_Clock::HOOK );
			if ( ! $next || $next > max( (int) $all['early'], time() ) + self::SOON ) {
				unset( $all['early'] );
			}
		}
		update_option( GuardNgin_Clock::LAST, $all, false );
	}

	/**
	 * When is the next check, in a word that ends a sentence? It goes by the days of the website: what comes after midnight is "tonight"
	 * during the day before, and "tomorrow" for somebody who looks in the small hours, after the check of this night.
	 *
	 * @param int|null $now Time.
	 * @return string now, in some minutes, tonight, today, tomorrow, on Friday, on 3 Jan, or "with the next check" when none is planned.
	 */
	public static function day( $now = null ) {
		$now  = null === $now ? time() : $now;
		$next = wp_next_scheduled( GuardNgin_Clock::HOOK );
		if ( ! $next ) {
			return 'with the next check';
		}
		if ( $next <= $now + MINUTE_IN_SECONDS ) {
			return 'now';
		}
		if ( $next <= $now + self::SOON ) {
			return 'in some minutes';
		}
		$hour = (int) wp_date( 'G', $next );
		// Dates, not hours: a day can have 23 or 25 of them.
		$days = (int) round( ( strtotime( wp_date( 'Y-m-d', $next ) . ' UTC' ) - strtotime( wp_date( 'Y-m-d', $now ) . ' UTC' ) ) / DAY_IN_SECONDS );
		if ( $days > 1 ) {
			return 'on ' . wp_date( $days < 7 ? 'l' : 'j M', $next );
		}
		if ( $days ) {
			return $hour < 6 && (int) wp_date( 'G', $now ) >= 6 ? 'tonight' : 'tomorrow';
		}
		return $hour < 6 || $hour > 17 ? 'tonight' : 'today';
	}

	/**
	 * As long as a part has no result of this version: when does the complete check come? After an update of GuardNgin, and while the timer
	 * does the first one. When a complete one ended without that part, nothing is to come: then the check did not run, and the page says it.
	 *
	 * @param array $results Module => result.
	 * @return string One sentence, empty when nothing is to come.
	 */
	public static function to_come( $results ) {
		$again = GuardNgin_Clock::last( 'again' );
		$on    = GuardNgin_Runner::is_on();
		if ( ( ! $again && ! $on ) || ! GuardNgin_Runner::missing( $results ) ) {
			return '';
		}
		if ( ! $on && self::is_late() ) { // lane at-once
			return 'GuardNgin was updated. The complete check is late: the timer of this website does not run.';
		}
		return ( $again ? 'GuardNgin was updated. ' : '' ) . 'The complete check ' . ( $on ? ( self::halted() ? 'is not finished yet.' : 'is still going on.' ) : 'comes ' . self::day() . '.' );
	}

	/** lane at-once: a planned check that did not begin for so long will not begin by itself. */
	const LATE = 2 * DAY_IN_SECONDS;

	/** What late() says at the top of the page. */
	const DEAF = 'The next check is late: the timer of this website does not run.';

	/**
	 * lane at-once: does the timer of this website not run? The point errors-timer cannot say it: it is itself a part of the round that does not
	 * come. So the person who looks at the page asks.
	 *
	 * On a website that nobody visited for some days the first visitor wakes the timer, and that can be this request. So it gets some minutes
	 * first, unless the website has switched that off.
	 *
	 * @param int|null $now Time.
	 * @return bool
	 */
	public static function is_late( $now = null ) {
		$now  = null === $now ? time() : $now;
		$next = (int) wp_next_scheduled( GuardNgin_Clock::HOOK );
		if ( ! $next || $next > $now - self::LATE || GuardNgin_Runner::place() || ( self::round() && wp_next_scheduled( GuardNgin_Clock::PART ) > $now - HOUR_IN_SECONDS ) ) {
			return false;
		}
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			return true;
		}
		$seen = GuardNgin_Clock::last( 'late' );
		if ( $seen > $next ) {
			return $seen < $now - 5 * MINUTE_IN_SECONDS;
		}
		defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ? null : self::mark( 'late', $now );
		return false;
	}

	/**
	 * lane at-once: the point about it, for the dashboard. None when a person has checked the website in the meantime: then errors-timer says it.
	 *
	 * @param int|null $now Time.
	 * @return array|null Item.
	 */
	public static function late( $now = null ) {
		$now = null === $now ? time() : $now;
		if ( ! self::is_late( $now ) ) {
			return null;
		}
		$last = max( array_merge( array( 0, GuardNgin_Clock::last( 'daily' ), GuardNgin_Clock::last( 'weekly' ) ), array_map( 'intval', array_column( GuardNgin_Runner::history(), 'time' ) ) ) );
		$last = $last ? $last : (int) wp_next_scheduled( GuardNgin_Clock::HOOK ); // There was none yet: since the first one was planned.
		if ( $last > $now - self::LATE ) {
			return null;
		}
		$off = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		return array( 'now' => true, 'who' => 'you', 'team' => ( $off ? 'DISABLE_WP_CRON is on, so the server must start the timer. ' : '' ) . 'Ask the hosting company for a cron job that opens wp-cron.php of this website every 15 minutes.' ) + GuardNgin_Tools::item( 'errors-timer-late', 'ask', 'GuardNgin has not checked this website since ' . wp_date( 'j F Y', $last ), 'The timer of this website does not run, so nothing is checked, repaired or updated.' );
	}

	/**
	 * When the next check is, for the dashboard. And that the last one stayed half done.
	 *
	 * @param int|null $now Time.
	 * @return string
	 */
	public static function words( $now = null ) {
		$now  = null === $now ? time() : $now;
		$text = self::halted();
		$next = wp_next_scheduled( GuardNgin_Clock::HOOK );
		if ( ! $next ) {
			return $text . 'The next check is not planned. Load this page again.';
		}
		if ( self::is_late( $now ) ) {
			return $text . self::DEAF;
		}
		if ( $next <= $now + MINUTE_IN_SECONDS ) {
			return $text . 'The next check starts now.';
		}
		if ( $next <= $now + self::SOON ) {
			return $text . 'The next check starts in some minutes.';
		}
		return $text . 'Next check: ' . self::day( $now ) . ' at ' . wp_date( 'H:i', $next ) . '.';
	}

	/**
	 * Note something for the next round.
	 *
	 * @param string $what again or look.
	 * @param int    $is   0 = forget it.
	 */
	private static function mark( $what, $is = 1 ) {
		$all = get_option( GuardNgin_Clock::LAST, array() );
		update_option( GuardNgin_Clock::LAST, array_filter( array( $what => $is ) + ( is_array( $all ) ? $all : array() ) ), false );
	}

	/**
	 * lane memory: the website broke off, so a round rests. Now it has more memory: the rest is over, and nobody speaks about the error of before.
	 */
	public static function rested() {
		self::keep( array( 'bad' => 0, 'code' => 0 ) );
		// lane slow: what the full memory stopped before is over. A round that is busy looks at the errors once more.
		$round = GuardNgin_Runner::$timed ? null : self::round();
		if ( $round && ! in_array( 'errors', $round['again'], true ) ) {
			update_option( GuardNgin_Results::ROUND, array( 'again' => array_values( array_unique( array_merge( $round['again'], array( 'errors:logs' ) ) ) ) ) + $round, false );
		}
		GuardNgin_Clock::read_timers();
		// In a request of the round itself this timer is only for the case that PHP stops.
		if ( ! GuardNgin_Runner::$timed && wp_next_scheduled( GuardNgin_Clock::PART ) > time() ) {
			GuardNgin_Clock::at( GuardNgin_Clock::PART, time() );
		}
	}

	/**
	 * lane memory: the automatic repairs come now, not in the next night. A round that goes on does them, also when its repairs were over
	 * already, and after every rest. Otherwise a round comes in a minute, when none is planned for the next minutes. A round that a person
	 * started, or one without a timer, does not get to them by itself.
	 */
	public static function round_soon() {
		GuardNgin_Lock::fresh( GuardNgin_Results::ROUND );
		GuardNgin_Clock::read_timers();
		$round = self::round();
		if ( $round && 'check' !== $round['stage'] ) {
			update_option( GuardNgin_Results::ROUND, array( 'stage' => 'check' ) + $round, false );
		}
		$next = wp_next_scheduled( GuardNgin_Clock::HOOK );
		if ( ! ( $round && wp_next_scheduled( GuardNgin_Clock::PART ) ) && ( ! $next || $next > time() + self::SOON ) ) {
			self::mark( 'again' );
			self::soon( time() + MINUTE_IN_SECONDS );
		}
	}

	/**
	 * lane 156: UpdraftPlus is at the end of a backup. When a plugin or theme waits for it, the next check comes soon and not at night. Not at
	 * once: UpdraftPlus still writes its last notes, and a round that works at this moment comes to its end first.
	 */
	public static function backup_made() {
		$goes = get_option( 'guardngin_goes' );
		if ( empty( $goes['wait'] ) ) {
			return;
		}
		guardngin_load_checks();
		if ( GuardNgin_Site::readonly() ) {
			return;
		}
		GuardNgin_Clock::read_timers();
		self::early( wp_next_scheduled( GuardNgin_Clock::PART ) ? 30 : 5 );
	}

	/**
	 * lane 156: the next check comes in some minutes, when none comes sooner.
	 *
	 * @param int $minutes Minutes.
	 */
	public static function early( $minutes ) {
		GuardNgin_Clock::read_timers();
		$at   = time() + $minutes * MINUTE_IN_SECONDS;
		$next = wp_next_scheduled( GuardNgin_Clock::HOOK );
		if ( ! $next || $next > $at ) {
			self::mark( 'early', $at );
			self::soon( $at );
		}
	}

	/**
	 * A round by day, in some minutes. With a note of its time: another plugin can write the whole list of timers as it was before this, such as
	 * at the end of the request that updated GuardNgin. Then the round would be gone until the night, see lost().
	 *
	 * @param int $at Time.
	 */
	private static function soon( $at ) {
		self::mark( 'soon', $at );
		GuardNgin_Clock::at( GuardNgin_Clock::HOOK, $at );
	}

	/**
	 * Was a round planned for these minutes, and its timer is gone? Then it comes again. Asked in the timed jobs only, not for a visitor.
	 */
	private static function lost() {
		if ( ! wp_doing_cron() || wp_next_scheduled( GuardNgin_Clock::HOOK ) <= time() + self::SOON ) {
			return;
		}
		$soon = GuardNgin_Clock::last( 'soon' );
		if ( $soon && $soon <= time() + self::SOON ) {
			GuardNgin_Clock::at( GuardNgin_Clock::HOOK, max( $soon, time() + MINUTE_IN_SECONDS ) );
		}
	}

	/**
	 * Did this round begin by day because of an update of GuardNgin or a new backup? What people notice waits for the night then. A round that
	 * is by day because nobody opened the website at night does everything.
	 *
	 * @return bool
	 */
	public static function is_extra() {
		return ( GuardNgin_Clock::last( 'again' ) || GuardNgin_Clock::last( 'early' ) > time() - 12 * HOUR_IN_SECONDS ) && ! GuardNgin_Clock::is_night();
	}

	/**
	 * After the update to 1.3.1: does the older rule for WebP copies pass the test? The caller has the lock.
	 *
	 * @return bool Is a round needed now?
	 */
	private static function looked() {
		// Forgotten first: when PHP stops in the test, the next night goes on as always.
		self::mark( 'look', 0 );
		if ( ! GuardNgin_Rules::stuck() && GuardNgin_Rules::older_fails() ) {
			self::mark( 'again' );
			wp_clear_scheduled_hook( GuardNgin_Clock::HOOK );
			wp_schedule_single_event( time() + 10, GuardNgin_Clock::HOOK );
			return false;
		}
		// All is well. This timer can also be the one of a night that was missed.
		return max( GuardNgin_Clock::last( 'daily' ), GuardNgin_Clock::last( 'weekly' ) ) < time() - 20 * HOUR_IN_SECONDS;
	}

	/**
	 * Start a round.
	 */
	public static function start() {
		guardngin_load_checks();
		if ( ! self::may( GuardNgin_Clock::HOOK ) ) {
			return;
		}
		self::follow();
		GuardNgin_Clock::last( 'soon' ) && self::mark( 'soon', 0 );
		// First the next night: whatever happens now, the timer goes on.
		self::set();
		$lock = GuardNgin_Lock::take();
		if ( $lock ) {
			GuardNgin_Pictures::mend();
			GuardNgin_New_Address::look(); // lane missing
			if ( GuardNgin_Clock::last( 'look' ) && ! self::looked() ) {
				GuardNgin_Lock::give( $lock );
				return;
			}
			GuardNgin_Runner::begin( self::kind() );
			self::go( $lock );
			return;
		}
		// Somebody is checking by hand. Try again soon.
		wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, GuardNgin_Clock::HOOK );
	}

	/**
	 * Go on with the round, one short piece per request.
	 */
	public static function part() {
		guardngin_load_checks();
		if ( ! self::may( GuardNgin_Clock::PART ) ) {
			return;
		}
		self::follow();
		$chain = self::chain();
		if ( self::is_resting( $chain ) ) {
			GuardNgin_Clock::at( GuardNgin_Clock::PART, $chain['until'] ); // lane quiet-wait: this request only sleeps for the next part of the gap.
			return;
		}
		$lock = GuardNgin_Lock::take();
		if ( $lock ) {
			self::go( $lock );
		} elseif ( ! wp_next_scheduled( GuardNgin_Clock::PART ) ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, GuardNgin_Clock::PART );
		}
	}

	/**
	 * A change goes on in the next request. The page of a person asks for it, but it can be closed: then the timer does it.
	 */
	public static function go_on() {
		if ( ! wp_next_scheduled( GuardNgin_Clock::PART ) ) {
			wp_schedule_single_event( time() + 30, GuardNgin_Clock::PART );
		}
	}

	/**
	 * May this website work now? On one server only one website of the same user works at a time: often all of them share a
	 * few places for PHP, and visitors need those. The others come some minutes later, and wait for nothing meanwhile.
	 *
	 * After an hour a check goes on all the same, one part for each visitor as before 1.4.1: the old pictures of another
	 * website can need the whole night. The old pictures do that after a day, and our team can read it in History. The test of
	 * a change never waits, because it would be taken back, or stand there without its test.
	 *
	 * @param string $hook Timer that called.
	 * @return bool False = it is planned again.
	 */
	public static function may( $hook ) {
		$free  = false !== GuardNgin_Lock::pool();
		$chain = self::chain();
		if ( $free || self::is_changing() ) {
			$free && $chain['since'] && self::keep( array( 'since' => 0 ) );
			return true;
		}
		$old = GuardNgin_Pictures::NIGHT === $hook;
		if ( GuardNgin_Lock::is_mine() ) {
			// WordPress started this for a visitor, while the request before breathes or still works. The part stays due, and
			// one of the two calls the next request: the other one, or this one when the other one is gone at the end.
			GuardNgin_Clock::at( $hook, time() + GuardNgin_Clock::BREATH );
			if ( GuardNgin_Clock::HOOK === $hook || GuardNgin_Clock::PART === $hook || self::is_busy_time() ) {
				self::follow();
			}
			return false;
		}
		if ( ! $chain['since'] ) {
			self::keep( array( 'since' => time() ) );
		} elseif ( $chain['since'] < time() - ( $old ? DAY_IN_SECONDS : self::WAIT ) ) {
			$old && self::alone( $chain['alone'] );
			return true;
		}
		GuardNgin_Clock::at( $hook, time() + wp_rand( 2 * MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS ) );
		return false;
	}

	/**
	 * Is a change in the middle that needs several requests? Also the settings of a plugin and the change of the cache plugin,
	 * which have timers of their own.
	 *
	 * @return bool
	 */
	private static function is_changing() {
		return '' !== GuardNgin_Steps::going() || '' !== GuardNgin_Standard::at_work();
	}

	/**
	 * The old pictures go on without the lock in this night. One line for our team in each night.
	 *
	 * @param int $last When that was written last.
	 */
	private static function alone( $last ) {
		if ( $last < time() - 12 * HOUR_IN_SECONDS && self::keep( array( 'alone' => time() ) ) ) {
			GuardNgin_Events::add( 'guard', 'old-pictures', 'info', 'The old pictures did not wait any longer for another website', array( 'what' => 'For more than a day something else on this server was always at work, normally another website of the same hosting account. So tonight the old images of this website go on beside it, a little with each visitor. Does this line come every night? Then look at the other websites of this account.' ) );
		}
	}

	/**
	 * This request does a part of the work, and the next part must come, also when nobody opens the website: with a page
	 * cache the visitors get saved pages, and WordPress does not run for them. So the website calls itself at the end of
	 * this request. Never in a request that a visitor waits for: with ALTERNATE_WP_CRON the timed jobs run in one.
	 *
	 * @return bool Will it do that?
	 */
	public static function follow() {
		static $call = null;
		if ( ! self::can_follow() ) {
			return false;
		}
		self::heard(); // lane quiet-wait: now, because PHP can be killed in the work.
		$call = $call ? $call : GuardNgin_Quiet::hook( array( __CLASS__, 'call' ) );
		remove_action( 'shutdown', $call, PHP_INT_MAX );
		add_action( 'shutdown', $call, PHP_INT_MAX );
		return true;
	}

	/**
	 * lane clean-progress: the same for a deletion that has more to do. It never waits for another website: then its visitors start the
	 * pieces, as before.
	 *
	 * @return bool True = the next piece comes after this request. Plan its timer for a time within BREATH.
	 */
	public static function chain_on() {
		if ( ! self::can_follow() || ! GuardNgin_Lock::pool() ) {
			return false;
		}
		self::follow();
		return true;
	}

	/**
	 * Is this a request that may call the next one?
	 *
	 * @return bool
	 */
	private static function can_follow() {
		return ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) && ! ( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ) && ! ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY );
	}

	/**
	 * How long may one part of the pictures be? Short when the next one comes at once, so that half of the time stays free.
	 *
	 * @return int Seconds. A file that has begun is always finished.
	 */
	public static function seconds() {
		return self::can_follow() && self::is_busy_time() && GuardNgin_Lock::pooled() ? GuardNgin_Clock::BREATH : GuardNgin_Pictures::SECONDS;
	}

	/**
	 * Parts that are due now or after a breath: of the round, of the old pictures, of new uploads, of the settings of plugins, of the
	 * change of the cache plugin and of the security plugin, of the move of the redirects, of a standard plugin that comes back, and of the fonts.
	 *
	 * @param float $more lane gentle: seconds that the website still rests. A part that waits for that is due too.
	 * @return array Timers.
	 */
	private static function due( $more = 0 ) {
		GuardNgin_Clock::read_timers();
		$out = array();
		foreach ( array( GuardNgin_Clock::HOOK, GuardNgin_Clock::PART, /* lane 156 */ GuardNgin_Redirects::MOVE, /* lane clean-progress */ GuardNgin_Clean_Timer::HOOK, GuardNgin_Pictures::NIGHT, GuardNgin_Pictures::HOOK, GuardNgin_Standard_Timer::OPEN, GuardNgin_Cache_Swap::HOOK, GuardNgin_Security_Swap::HOOK, /* lane back */ GuardNgin_Return::OPTION, GuardNgin_Standard_Timer::FONTS ) as $hook ) {
			$next = wp_next_scheduled( $hook );
			if ( $next && $next <= time() + GuardNgin_Clock::BREATH + $more ) {
				$out[] = $hook;
			}
		}
		return $out;
	}

	/**
	 * The last thing that this request does: start the timer of WordPress for the next part, when that is due. Only here
	 * the timer is free again.
	 *
	 * Nobody waits here for a part that comes later. Then it stands in the list of WordPress, and the next visitor or
	 * the next call of wp-cron.php starts it. Every waiting request would take a place from visitors, on a small server the
	 * only one. Only while a round waits for a change one request does that, see slowly().
	 */
	public static function call() {
		$start = microtime( true );
		$on    = '' !== GuardNgin_Steps::going();
		// This one takes some minutes. So it breathes, but it does not rest: the website would stand there half changed.
		$long  = ! $on && self::is_changing();
		// may() found another request of this website at work. Is that one gone now?
		GuardNgin_Lock::is_mine() && GuardNgin_Lock::pool();
		$slow  = ! $on && self::is_slowly(); // lane quiet-wait
		$due   = $on || $long || GuardNgin_Lock::pooled() ? self::due( $slow ? 0 : GuardNgin_Pace::wait() ) : array();
		if ( $slow && ! $due ) {
			GuardNgin_Lock::leave_pool();
			self::slowly();
			return;
		}
		if ( ! $due || self::timer_is_busy() || ! self::one_more() ) {
			GuardNgin_Lock::leave_pool();
			return;
		}
		if ( ! $on ) {
			// lane gentle: when this request has asked pages, it knows how the website feels. One more question would be one too many.
			$feels = GuardNgin_Pace::felt();
			if ( $long || ( null === $feels && GuardNgin_Pace::is_long() ) ) {
				$feels = ''; // It is in the middle of a change, or it has only looked whether the rest is over.
			} elseif ( null === $feels ) {
				$feels = self::feels( true );
			} else {
				self::keep( $feels ? array( 'bad' => time(), 'code' => 200 ) : array( 'rests' => 0 ) );
			}
			if ( $feels ) {
				$n    = self::chain()['rests']; // lane slow
				$rest = isset( self::RESTS[ $n ] ) ? self::RESTS[ $n ] : self::REST;
				self::keep( array( 'rests' => $n + 1 ) );
				// When it never answered, it cannot call itself at all: the visitors start the parts, as always.
				foreach ( 'site' === $feels || self::chain()['usual'] ? $due : array() as $hook ) {
					GuardNgin_Clock::at( $hook, time() + ( in_array( $hook, array( GuardNgin_Clock::HOOK, GuardNgin_Clock::PART, /* lane clean-progress */ GuardNgin_Clean_Timer::HOOK ), true ) ? $rest : self::REST ) );
				}
				GuardNgin_Lock::leave_pool();
				return;
			}
			$slow && GuardNgin_Lock::end_turn(); // lane quiet-wait: this one goes on at once, and the one that sleeps leaves in this breath.
			self::nap( GuardNgin_Clock::BREATH - ( microtime( true ) - $start ), true );
			$due = self::due( GuardNgin_Pace::wait() );
		} else {
			self::nap( GuardNgin_Pace::is_slow() ? GuardNgin_Clock::BREATH : 0, true ); // lane slow: the questions of a test follow each other, and visitors need a place in between.
		}
		if ( ! $due || self::timer_is_busy() ) {
			GuardNgin_Lock::leave_pool();
			return;
		}
		self::post( $due );
	}

	/**
	 * Call wp-cron.php for these timers. It does not wait for the answer.
	 *
	 * @param array $due   Timers.
	 * @param int   $asked lane quiet-wait: see heard().
	 */
	private static function post( $due, $asked = 0 ) {
		foreach ( $due as $hook ) {
			wp_next_scheduled( $hook ) > time() && GuardNgin_Clock::at( $hook, time() );
		}
		// Until the next request has it, no other website gets in between.
		GuardNgin_Lock::leave_pool( 20 );
		wp_remote_post( site_url( $asked ? 'wp-cron.php?guardngin=' . $asked : 'wp-cron.php' ), array( 'timeout' => 1, 'blocking' => false, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- a filter of WordPress.
	}

	/**
	 * lane quiet-wait: the slow chain. A round waits for a change, and the next step of that change comes only in some seconds or minutes. At night
	 * nobody visits most websites, and many servers have no timer of their own. Then the change would stand still in the middle until the
	 * morning. A call at a later time needs a PHP that sleeps until then: WordPress has no other clock. That takes one place from the visitors, so
	 * it is done only here: while a change is at work, one request at a time, at most until HELD, and with long gaps, because each call
	 * loads all of WordPress. On a slow website the gaps are longer: there PHP has the fewest places. No request sleeps longer than GAP, because
	 * many servers end a request after 30 seconds, and then nobody would call. In a longer gap one request after the other sleeps for a part of it.
	 *
	 * When the calls start nothing, the website cannot call itself. Then nobody sleeps for it, and the visitors start the steps.
	 */
	private static function slowly() {
		$chain = self::chain();
		$ago   = time() - $chain['asked'];
		if ( $chain['asked'] && $ago >= 0 && $ago < DAY_IN_SECONDS ) {
			// Nobody has answered this call yet, see heard(). One can go wrong, because PHP was killed in it. After two it is tried again in a day.
			if ( $ago < 10 || $chain['missed'] ) {
				return;
			}
			self::keep( array( 'missed' => 1, 'asked' => 0 ) );
		}
		$now   = time();
		$weak  = GuardNgin_Pace::is_slow();
		$until = $chain['until'];
		if ( ! self::is_resting( $chain ) ) {
			$hook  = self::change();
			$next  = wp_next_scheduled( $hook );
			$until = $now + max( $weak ? self::GAP_SLOW : self::GAP, min( self::GAP_MOST, $next ? $next - $now : 0 ) );
			$until = max( $now + 1, min( $until, self::last_look() ) );
		}
		$age   = max( 0, $now - ( empty( $_SERVER['REQUEST_TIME'] ) ? $now : (int) $_SERVER['REQUEST_TIME'] ) );
		$sleep = min( $until - $now, self::GAP, max( 1, self::GAP_AGE - $age ) ); // A step can have needed 20 seconds.
		$turn  = GuardNgin_Lock::turn( $sleep );
		if ( ! $turn ) {
			return; // Another request sleeps, and that one calls.
		}
		if ( $until !== $chain['until'] ) {
			self::keep( array( 'until' => $until ) );
			$weak && $next && $next < $until && GuardNgin_Clock::at( $hook, $until ); // The calls in between do not start it.
		}
		self::timer_is_busy(); // Takes away the mark of this request, when a job died in it.
		for ( $left = $sleep; $left > 0; $left -= GuardNgin_Clock::BREATH ) {
			self::nap( min( GuardNgin_Clock::BREATH, $left ) );
			if ( ! GuardNgin_Lock::has_turn( $turn ) ) {
				return; // Another request has gone on with the change.
			}
		}
		GuardNgin_Lock::end_turn();
		// This request has slept: everything that it knew is old.
		if ( GuardNgin_Plugin_List::gone() || ! self::is_held() || self::timer_is_busy() || ! self::one_more() ) {
			return;
		}
		$due   = self::due();
		$asked = time();
		self::keep( array( 'asked' => $asked ) );
		self::post( $due ? $due : array( GuardNgin_Clock::PART ), $asked );
	}

	/** lane quiet-wait: was this request started by a call of slowly()? Then the website can call itself. */
	private static function heard() {
		$asked = isset( $_GET['guardngin'] ) && is_string( $_GET['guardngin'] ) ? (int) $_GET['guardngin'] : 0; // phpcs:ignore WordPress.Security -- only compared with a time.
		$asked && self::chain()['asked'] === $asked && self::keep( array( 'asked' => 0, 'missed' => 0 ) );
	}

	/**
	 * lane quiet-wait: is this moment in a gap of the slow chain? Then the request that was called only sleeps for the next part of it.
	 *
	 * @param array $chain See chain().
	 * @return bool
	 */
	private static function is_resting( $chain ) {
		return $chain['until'] > time() && $chain['until'] <= time() + self::GAP_MOST && self::is_slowly();
	}

	/** The old name of GuardNgin_Clock::at(). */
	public static function at( $hook, $time ) {
		GuardNgin_Clock::at( $hook, $time );
	}

	/** The old name of GuardNgin_Clock::read_timers(). */
	public static function read_timers() {
		GuardNgin_Clock::read_timers();
	}

	/**
	 * How does the website answer at this moment? Not the home page: a page cache can answer for that, whatever stands
	 * behind the question mark. This address loads all of WordPress, does nothing, and no cache keeps it.
	 *
	 * @param bool       $again Ask in any case. Otherwise a good answer counts for some seconds.
	 * @param float|null $left  Seconds that the caller still has. The question and one redirect end in them.
	 * @return string site = slower than usual, down = no good answer, time = the caller had too little time to wait for it, or empty.
	 */
	public static function feels( $again = false, $left = null ) {
		$chain = self::chain();
		$usual = (float) $chain['usual'];
		if ( ! $again && $chain['good'] > time() - 15 && $chain['good'] <= time() ) {
			return '';
		}
		if ( ! GuardNgin_Pace::rest() ) { // lane gentle: before the clock of this question starts.
			return 'time';
		}
		$start = microtime( true );
		// With doing_wp_cron WordPress does not start the timed jobs in this request. Not long: this request takes a place too.
		// lane slow: but as long as a page needs here while nobody knows the usual time. With 5 seconds a website that needs 7 never had one,
		// and a round went on only when somebody came.
		$wait  = $usual ? min( 15, max( 5, 3 * $usual ) ) : GuardNgin_Pace::need();
		$full  = $wait;
		$wait  = null === $left ? $wait : min( $wait, max( 1, $left / 2 ) );
		$r     = GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), admin_url( 'admin-ajax.php?doing_wp_cron=1' ) ), array( 'timeout' => $wait, 'redirection' => 1 ) );
		$used  = microtime( true ) - $start;
		if ( ! $r['code'] && $r['slow'] && $wait < $full ) {
			return 'time'; // Cut off before a page has had its usual time. That says nothing about the website, so nothing is written down.
		}
		if ( ! $r['code'] || $r['code'] >= 500 ) {
			self::keep( array( 'bad' => time(), 'code' => $r['code'] ) );
			return 'down';
		}
		$slow = $usual && $used > 1 && $used > 3 * $usual;
		// A server that stays slower is the usual one after some time.
		self::keep( array( 'usual' => max( 0.001, round( $usual ? 0.8 * $usual + 0.2 * $used : $used, 4 ) ), 'took' => round( $used, 4 ), 'good' => $slow ? 0 : time() ) + ( $slow ? array( 'bad' => time(), 'code' => $r['code'] ) : array( 'rests' => 0 ) ) );
		return $slow ? 'site' : '';
	}

	/**
	 * Seconds of the last answer to feels().
	 *
	 * @return float 0 = there was none yet.
	 */
	public static function took() {
		return (float) self::chain()['took'];
	}

	/**
	 * What is known about the calls.
	 *
	 * @return array
	 */
	private static function chain() {
		$chain = GuardNgin_Lock::fresh( self::CHAIN );
		return ( is_array( $chain ) ? $chain : array() ) + array( 'day' => '', 'calls' => 0, 'usual' => 0, 'took' => 0, 'good' => 0, 'since' => 0, 'alone' => 0, 'bad' => 0, 'code' => 0, 'seen' => 0, 'rests' => 0, 'until' => 0, 'asked' => 0, 'missed' => 0 );
	}

	/**
	 * Note something about them.
	 *
	 * @param array $new New values.
	 * @return bool False = it cannot be saved.
	 */
	private static function keep( $new ) {
		$old = self::chain();
		$new = $new + $old;
		return $new === $old || update_option( self::CHAIN, $new, false );
	}

	/**
	 * Count this call.
	 *
	 * @return bool False = enough for today, or it cannot be saved: then nothing would end it.
	 */
	private static function one_more() {
		$day   = gmdate( 'Y-m-d' );
		$chain = self::chain();
		$calls = $chain['day'] === $day ? $chain['calls'] : 0;
		return $calls < self::CALLS && self::keep( array( 'day' => $day, 'calls' => $calls + 1 ) );
	}

	/**
	 * Does another request run timed jobs now? Then WordPress does not begin a second one. The mark of this request itself
	 * stays only when a job died in it.
	 *
	 * @return bool
	 */
	private static function timer_is_busy() {
		$mark = wp_using_ext_object_cache() ? wp_cache_get( 'doing_cron', 'transient', true ) : GuardNgin_Lock::fresh( '_transient_doing_cron' );
		if ( $mark && isset( $GLOBALS['doing_wp_cron'] ) && (string) $GLOBALS['doing_wp_cron'] === (string) $mark ) {
			delete_transient( 'doing_cron' );
			return false;
		}
		$age = microtime( true ) - (float) $mark;
		return $age > -5 && $age < ( defined( 'WP_CRON_LOCK_TIMEOUT' ) ? WP_CRON_LOCK_TIMEOUT : MINUTE_IN_SECONDS );
	}

	/**
	 * A short breath, so that a visitor who waits gets a place first.
	 *
	 * @param float $seconds Seconds.
	 * @param bool  $rest    lane gentle: or until the website has rested from the last question, but no longer than GuardNgin_Pace::HOLD.
	 */
	private static function nap( $seconds, $rest = false ) {
		$seconds = max( min( GuardNgin_Clock::BREATH, $seconds ), $rest ? min( GuardNgin_Pace::wait(), GuardNgin_Pace::HOLD, GuardNgin_Job::left() - 1 ) : 0 );
		if ( $seconds <= 0 ) {
			return;
		}
		if ( self::$nap ) {
			call_user_func( self::$nap, $seconds );
		} elseif ( function_exists( 'usleep' ) ) {
			usleep( (int) ( $seconds * 1000000 ) );
		}
	}

	/**
	 * The round that is not over yet, without those that a person started.
	 *
	 * @return array|null
	 */
	private static function round() {
		$round = get_option( 'guardngin_round' );
		return is_array( $round ) && ! empty( $round['started'] ) && ( ! isset( $round['kind'] ) || $round['kind'] ) ? $round : null;
	}

	/**
	 * join holes: is a round of the timer at work? Its timer alone says nothing: a repair of a person's check uses it too, see go_on().
	 *
	 * @param int $seconds 1.5.19: only one that began in this time. 0 = any.
	 * @return bool
	 */
	public static function is_at_work( $seconds = 0 ) {
		GuardNgin_Lock::fresh( GuardNgin_Results::ROUND );
		GuardNgin_Clock::read_timers();
		$round = self::round();
		return $round && wp_next_scheduled( GuardNgin_Clock::PART ) && ( ! $seconds || $round['started'] > time() - $seconds );
	}

	/**
	 * Did the last round stay half done, or does this one stand still? Every part of a round notes its end. A request that died cannot call
	 * the next one, and then the round waits for a visitor whose page is not saved yet.
	 *
	 * @return string Sentences, or empty.
	 */
	public static function halted() {
		$round = self::round();
		if ( ! $round ) {
			return '';
		}
		class_exists( 'GuardNgin_Lock', false ) || require_once __DIR__ . '/class-guardngin-lock.php'; // The command line asks without the checks.
		$chain = self::chain();
		$on    = max( isset( $round['on'] ) ? (int) $round['on'] : 0, $chain['seen'] );
		if ( $on < $round['started'] ) {
			// An older version began it, and that one did not note when a part ended. So the time begins now.
			defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ? null : self::keep( array( 'seen' => time() ) );
			return '';
		}
		// A wait that is allowed is no standing still. What comes after it is. In the middle of a wait a part for a change can have come, see may().
		$held = isset( $round['waits'] ) ? (int) $round['waits'] + self::HELD : 0; // lane quiet-wait: so long it may wait for a change.
		if ( max( $on, $held, $chain['since'] + self::WAIT ) > time() - self::STILL ) {
			return '';
		}
		if ( $round['started'] < time() - self::HALTED ) {
			return 'The check of ' . wp_date( 'j M, H:i', $round['started'] ) . ' did not finish. ' . self::why( $on, $chain ) . 'The next one does what was left. ';
		}
		return 'The check has not gone on since ' . wp_date( 'j M, H:i', $on ) . '. ' . self::why( $on, $chain );
	}

	/**
	 * Why does the round stand still?
	 *
	 * @param int   $on    When its last part ended. What was seen before that is not the reason.
	 * @param array $chain See chain().
	 * @return string A sentence, or empty: nobody knows it.
	 */
	private static function why( $on, $chain ) {
		if ( $chain['since'] + self::WAIT > $on && $chain['since'] >= $chain['bad'] ) {
			return 'Another website on the same server was at work then. ';
		}
		if ( $chain['bad'] < $on ) {
			return '';
		}
		if ( ! $chain['code'] ) {
			return 'The website gave GuardNgin no answer then. ';
		}
		return $chain['code'] < 500 ? 'The website was slower than usual then. ' : 'The website answered GuardNgin with an error then (' . (int) $chain['code'] . '). ';
	}

	/**
	 * Is the timer in the middle of a round?
	 *
	 * @return bool
	 */
	public static function is_round() {
		$round = self::round();
		return $round && $round['started'] >= time() - self::HALTED;
	}

	/**
	 * Does this website wait for another one on the same server? See may().
	 *
	 * @return bool
	 */
	public static function is_waiting() {
		return (bool) self::chain()['since'];
	}

	/**
	 * May one part call the next one at once? At night, and when a person wants the pictures now.
	 *
	 * @return bool
	 */
	private static function is_busy_time() {
		return GuardNgin_Clock::is_night() || ( class_exists( 'GuardNgin_Pictures_Now', false ) && GuardNgin_Pictures_Now::is_on() );
	}

	/**
	 * lane quiet-wait: does the round wait for a change that has a timer of its own?
	 *
	 * @return bool
	 */
	private static function is_held() {
		$round = GuardNgin_Lock::fresh( GuardNgin_Results::ROUND );
		return is_array( $round ) && isset( $round['waits'] );
	}

	/**
	 * lane quiet-wait: when does a round look again that waits for a change? When the next step of that change is planned, and not sooner than
	 * LOOK. Each look is a request of its own, and with one every two seconds a slow server had no PHP left for visitors. The timer of WordPress
	 * starts it, or slowly(), and the end of the change does, see wake(). When that timer is gone, or PHP was killed in the change, this one
	 * still comes.
	 *
	 * @return int Unix time.
	 */
	private static function look_at() {
		$next = wp_next_scheduled( self::change() );
		return max( time() + self::LOOK, min( $next ? $next : time() + 2 * MINUTE_IN_SECONDS, self::last_look() ) );
	}

	/**
	 * lane quiet-wait: the timer of the change that is at work.
	 *
	 * @return string
	 */
	private static function change() {
		GuardNgin_Clock::read_timers();
		return GuardNgin_Standard::busy() ? GuardNgin_Standard_Timer::OPEN : ( GuardNgin_Security_Swap::holds() ? GuardNgin_Security_Swap::HOOK : GuardNgin_Cache_Swap::HOOK );
	}

	/**
	 * lane quiet-wait: from when on does the round wait no more?
	 *
	 * @return int Unix time.
	 */
	private static function last_look() {
		$round = GuardNgin_Lock::fresh( GuardNgin_Results::ROUND );
		return ( isset( $round['waits'] ) ? (int) $round['waits'] : time() ) + self::HELD + 1;
	}

	/**
	 * lane quiet-wait: does the round wait at this moment, and may it wait longer?
	 *
	 * @return bool
	 */
	private static function is_slowly() {
		return self::is_held() && self::last_look() > time() && '' !== GuardNgin_Standard::at_work();
	}

	/**
	 * lane quiet-wait: a timed job of a change runs. When a round waits for it, the next step or the round comes after this request, also when
	 * nobody opens the website: the change goes on with call(), and after its last step the round comes at once. Called at the start of these
	 * jobs, because some of them leave early, and after each step, without the lock.
	 */
	public static function wake() {
		if ( ! self::is_held() ) {
			return;
		}
		'' === GuardNgin_Standard::at_work() && GuardNgin_Clock::at( GuardNgin_Clock::PART, time() );
		self::follow();
	}

	/**
	 * Work with the lock.
	 *
	 * @param string $lock Lock.
	 */
	private static function go( $lock ) {
		if ( ! GuardNgin_Pace::settle() ) { // lane gentle: before the clock starts. This is when the next part may begin, see call().
			GuardNgin_Clock::at( GuardNgin_Clock::PART, time() + (int) ceil( GuardNgin_Pace::wait() ) );
			GuardNgin_Lock::give( $lock );
			return;
		}
		GuardNgin_Job::clock();
		// Planned before the work starts: when PHP is stopped half-way, the round still goes on.
		GuardNgin_Clock::at( GuardNgin_Clock::PART, time() + 2 * MINUTE_IN_SECONDS );
		// lane memory: with too little of it the round breaks off again and again, so that comes before every check.
		// lane round-dies: when PHP stops there again and again, the round goes on without it.
		$room = static function () {
			return GuardNgin_Memory::before_round();
		};
		$done = GuardNgin_Stops::guard( 'memory', $room, false ) ? false : GuardNgin_Runner::work();
		GuardNgin_Stops::end();
		if ( GuardNgin_Stops::$broke ) {
			// An error ended the work. The next part comes at the time that was planned above, as after a request that was stopped.
			GuardNgin_Job::clock( null );
			GuardNgin_Lock::give( $lock );
			return;
		}
		GuardNgin_Clock::at( GuardNgin_Clock::PART, 0 );
		if ( ! $done && GuardNgin_Steps::going() ) {
			// A change waits for its test.
			wp_schedule_single_event( time(), GuardNgin_Clock::PART );
		} elseif ( ! $done && GuardNgin_Runner::$waits ) {
			GuardNgin_Clock::at( GuardNgin_Clock::PART, self::look_at() ); // lane quiet-wait
		} elseif ( ! $done ) {
			wp_schedule_single_event( time() + GuardNgin_Clock::BREATH, GuardNgin_Clock::PART );
		} elseif ( ! wp_next_scheduled( GuardNgin_Pictures::NIGHT ) ) {
			// The checks come first, then the old pictures have the rest of the night.
			wp_schedule_single_event( time() + GuardNgin_Clock::BREATH, GuardNgin_Pictures::NIGHT );
		}
		GuardNgin_Job::clock( null );
		GuardNgin_Lock::give( $lock );
	}
}
