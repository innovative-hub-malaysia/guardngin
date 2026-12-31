<?php
/**
 * The timer: a short round every night and the complete one once a week, in small parts. There is no setting for it.
 *
 * Every website has its own minute and weekday, so the websites of one server do not run together.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Schedule
 */
class GuardNgin_Schedule {

	const HOOK = 'guardngin_round';
	const PART = 'guardngin_round_part';

	/** Option: when a round of each kind ended by itself, kind => time. "again" = the next one is a complete one, "look" = first
	 * test the older rule for WebP copies. */
	const LAST = 'guardngin_last';

	/** Option: version that has put its timers and settings in order. */
	const VERSION = 'guardngin_version';

	/** The night: from this hour on, for so many minutes, in the time zone of the website. */
	const HOUR    = 1;
	const MINUTES = 240;

	/** Option: "time|tries" while the page cache is being cleared together with its CSS files. */
	const CLEARING = 'guardngin_clearing';

	/** Option while the rule for PHP files stands in a cache folder and is not proven yet, see GuardNgin_Cache_Rule. */
	const CACHE_OPEN = 'guardngin_cache_open';

	/** Option: sum of the login keys that the saved pages were made with. Also the name of the timer that clears them. */
	const KEYS = 'guardngin_keys';

	/** Option: time of a change that is not tested yet, see GuardNgin_Fixes::note(). Also the name of the timer that tests it. */
	const FIX_OPEN = 'guardngin_fix_open';

	/** A fix comes to its end in this time. After it, PHP was killed. */
	const FIX_TIME = 90;

	/** Option and timer of GuardNgin_Used_Css. */
	const CSS = 'guardngin_used_css';

	/** Seconds: the next check comes "in some minutes". */
	const SOON = 20 * MINUTE_IN_SECONDS;

	/** The page cache is cleared for new keys so many times a day at most: a plugin could give other keys every time. */
	const KEYS_A_DAY = 3;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'start' ) );
		add_action( self::PART, array( __CLASS__, 'part' ) );
		add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'upgrade' ) ), 1 );
		add_action( 'init', array( __CLASS__, 'finish_clearing' ), PHP_INT_MAX );
		add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'finish_cache_rule' ) ), PHP_INT_MAX );
		add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'look_at_keys' ) ), PHP_INT_MAX );
		add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'look_at_fix' ) ), PHP_INT_MAX );
		add_filter( 'upgrader_source_selection', GuardNgin_Quiet::hook( array( __CLASS__, 'new_version' ) ), 5 );
		add_action( self::KEYS, array( __CLASS__, 'new_keys' ) );
		add_action( self::FIX_OPEN, array( __CLASS__, 'finish_fix' ) );
		add_action( self::CSS, array( __CLASS__, 'used_css' ) );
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
		if ( ! wp_next_scheduled( self::HOOK ) && ! get_option( 'guardngin_results' ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::HOOK );
		}
		self::set();
	}

	/**
	 * Switched off: no timer stays behind.
	 *
	 * @param bool $network Switched off for the whole network.
	 */
	public static function deactivate( $network = false ) {
		self::each_site(
			$network,
			static function () {
				$timers = static function () {
					wp_clear_scheduled_hook( self::HOOK );
					wp_clear_scheduled_hook( self::PART );
					wp_clear_scheduled_hook( self::KEYS );
					wp_clear_scheduled_hook( self::FIX_OPEN );
					wp_clear_scheduled_hook( self::CSS );
					wp_clear_scheduled_hook( GuardNgin_Pictures::HOOK );
					wp_clear_scheduled_hook( GuardNgin_Pictures::NIGHT );
					wp_clear_scheduled_hook( GuardNgin_Updates::RESULT );
					wp_clear_scheduled_hook( GuardNgin_Vault::TIMER );
					wp_clear_scheduled_hook( 'puc_cron_check_updates-guardngin' ); // Of the update checker.
				};
				$timers();
				// Nobody looks after these any more.
				guardngin_load_checks();
				GuardNgin_Steps::cancel( 'GuardNgin was switched off in the middle of the test.' );
				$lock = GuardNgin_Lock::take();
				if ( $lock ) {
					GuardNgin_Fixes::finish_open();
					GuardNgin_Lock::give( $lock );
				}
				// Else another request is in the middle of it. Its note stays, for the case that it does not come to an end.
				GuardNgin_Old_Pictures::release();
				GuardNgin_Rules::back();
				GuardNgin_Cache_Rule::finish( true );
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
		if ( empty( $all[ self::CLEARING ] ) ) {
			return;
		}
		list( $since, $tries ) = array_map( 'intval', explode( '|', $all[ self::CLEARING ] . '|0' ) );
		if ( $since > time() - 30 ) {
			return;
		}
		if ( $tries < 5 && function_exists( 'rocket_clean_domain' ) ) {
			// Not all visitors of this moment do it. When PHP stops again, the mark is still there for the next one.
			$marked = GuardNgin_Quiet::run(
				static function () use ( $tries ) {
					return update_option( self::CLEARING, time() . '|' . ( $tries + 1 ), true );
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
				delete_option( self::CLEARING );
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
			foreach ( GuardNgin_Fixes::log() as $l ) {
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
		if ( ! empty( $all[ self::FIX_OPEN ] ) && (int) $all[ self::FIX_OPEN ] <= time() - self::FIX_TIME && ! wp_next_scheduled( self::FIX_OPEN ) ) {
			wp_schedule_single_event( time(), self::FIX_OPEN );
		}
	}

	/**
	 * Test the change of such a fix.
	 */
	public static function finish_fix() {
		guardngin_load_checks();
		// Not in the middle of a change that needs several requests either: both test the website.
		$lock = GuardNgin_Steps::going() ? '' : GuardNgin_Lock::take();
		if ( ! $lock ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::FIX_OPEN );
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
	 * After an update, and when the timer is gone for another reason. Never in the request of a visitor.
	 */
	public static function upgrade() {
		if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		$all = wp_load_alloptions();
		if ( ! isset( $all[ self::VERSION ] ) || GUARDNGIN_VERSION !== $all[ self::VERSION ] ) {
			// A round that is half done counts steps of the old version. A complete one follows.
			foreach ( array( 'guardngin_round', 'guardngin_jobs', 'guardngin_alerted' ) as $name ) {
				delete_option( $name );
			}
			wp_clear_scheduled_hook( self::PART );
			self::finish_change();
			GuardNgin_Settings::upgrade();
			GuardNgin_Updates::upgraded();
			GuardNgin_Watch::sign_again();
			$was = isset( $all[ self::VERSION ] ) ? $all[ self::VERSION ] : '0';
			self::forget_leftovers();
			if ( version_compare( $was, '1.3.8', '<' ) ) {
				guardngin_load_checks();
				GuardNgin_Cache_Rule::forget_refusals();
			}
			$again = version_compare( $was, '1.3.1', '<' ) && GuardNgin_Rules::forget_server();
			$look  = ! $again && version_compare( $was, '1.3.1', '<' ) && GuardNgin_Rules::is_behind();
			// The kept results are from the checks of the old version, and one of them can ask a person for something that this one does by
			// itself. So a complete round comes in some minutes, and until its end the dashboard does not say "All fine".
			( $again || get_option( 'guardngin_results' ) ) && self::mark( 'again' );
			$look && self::mark( 'look' );
			update_option( self::VERSION, GUARDNGIN_VERSION, true );
			// After the mark: when PHP stops here, it does not stop in every request.
			if ( ! GuardNgin_Watch::first_look() || self::last( 'again' ) || $look ) {
				// Not all websites of a server at the same moment. A change that people notice waits for the night: GuardNgin_Fixes::next().
				wp_clear_scheduled_hook( self::HOOK );
				wp_schedule_single_event( time() + ( 5 + self::share( 'update', 6 ) ) * MINUTE_IN_SECONDS, self::HOOK );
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
		foreach ( array( 'housekeeping' => array( 'house-old-tables', 'house-client-tables', 'house-leftovers' ), 'content' => array( 'content-pictures' ), 'security' => array( 'security-aios-on' ) ) as $module => $ids ) {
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
		if ( wp_get_schedule( self::HOOK ) ) {
			// Until 1.1 the timer repeated itself every week or month.
			wp_clear_scheduled_hook( self::HOOK );
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			// Not repeated by WordPress: "every 24 hours" leaves the night when the clocks change.
			wp_schedule_single_event( self::next(), self::HOOK );
		}
	}

	/**
	 * A fixed number for this website, from its address.
	 *
	 * @param string $what Which number.
	 * @param int    $max  From 0 up to one less than this.
	 * @return int
	 */
	public static function share( $what, $max ) {
		$address = untrailingslashit( preg_replace( '~^https?://(www\.)?~', '', strtolower( home_url() ) ) );
		return hexdec( substr( md5( $what . '|' . $address ), 0, 7 ) ) % $max;
	}

	/**
	 * Time of the round in the night of a day.
	 *
	 * @param DateTimeImmutable $day Any time on that day, in the time zone of here().
	 * @return DateTimeImmutable
	 */
	private static function night( $day ) {
		$minute = self::share( 'minute', self::MINUTES );
		return $day->setTime( self::HOUR + intdiv( $minute, 60 ), $minute % 60 );
	}

	/**
	 * Is it night at the website? Until an hour after the last minute at which a round can start. Slow work stops then.
	 *
	 * @param int|null $now Time.
	 * @return bool
	 */
	public static function is_night( $now = null ) {
		$hour = (int) ( new DateTimeImmutable( '@' . ( null === $now ? time() : $now ) ) )->setTimezone( self::here() )->format( 'G' );
		return $hour >= self::HOUR && $hour <= self::HOUR + intdiv( self::MINUTES, 60 );
	}

	/**
	 * Is it night for the people of this website? For a change that they notice. Stricter than is_night(): when nobody knows
	 * the time zone, the night of WordPress is the one of London, and that can be the middle of the day here.
	 *
	 * @param int|null $now Time.
	 * @return bool False also when nobody knows it.
	 */
	public static function is_quiet( $now = null ) {
		return self::zone() && self::is_night( $now );
	}

	/**
	 * The time zone for the round, for slow work and for days of the week.
	 *
	 * @return DateTimeZone The one of WordPress when nobody knows a better one.
	 */
	private static function here() {
		$zone = self::zone();
		return $zone ? $zone : wp_timezone();
	}

	/**
	 * The time zone of WordPress when somebody has set it: a city, or a number of hours. Else the one of the server, when
	 * that is not UTC: PHP says it, or the database. Often PHP says UTC on a server that has another one.
	 *
	 * @return DateTimeZone|null Null = nobody knows it.
	 */
	private static function zone() {
		global $wpdb;
		if ( get_option( 'timezone_string' ) || (float) get_option( 'gmt_offset' ) ) {
			return wp_timezone();
		}
		$name = (string) GuardNgin_Sight::ask( 'ini_get', 'date.timezone' );
		if ( $name && ! preg_match( '~^(Etc/)?(UTC|UCT|GMT([+-]?0)?|Greenwich|Universal|Zulu)$~i', $name ) ) {
			try {
				return new DateTimeZone( $name );
			} catch ( Exception $e ) {
				$name = '';
			}
		}
		$minutes = (int) $wpdb->get_var( 'SELECT TIMESTAMPDIFF( MINUTE, UTC_TIMESTAMP(), NOW() )' );
		return $minutes && abs( $minutes ) <= 14 * 60 ? new DateTimeZone( sprintf( '%s%02d:%02d', $minutes < 0 ? '-' : '+', intdiv( abs( $minutes ), 60 ), abs( $minutes ) % 60 ) ) : null;
	}

	/**
	 * The next night.
	 *
	 * @param int|null $now Time.
	 * @return int
	 */
	public static function next( $now = null ) {
		$now = null === $now ? time() : $now;
		$day = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( self::here() );
		$at  = self::night( $day )->getTimestamp();
		return $at > $now ? $at : self::night( $day->setTime( 12, 0 )->modify( '+1 day' ) )->getTimestamp();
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
		$last = self::last( 'again' ) ? 0 : self::last( 'weekly' );
		$day  = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( self::here() )->setTime( 12, 0 );
		for ( $n = 0; $n < 8; $n++ ) {
			$at = self::night( $day )->getTimestamp();
			if ( $at <= $now && self::share( 'weekday', 7 ) === (int) $day->format( 'w' ) ) {
				return $last < $at ? 'weekly' : 'daily';
			}
			$day = $day->modify( '-1 day' );
		}
		return 'weekly';
	}

	/**
	 * When did a round of this kind end?
	 *
	 * @param string $kind daily or weekly.
	 * @return int 0 = never.
	 */
	public static function last( $kind ) {
		$all = get_option( self::LAST, array() );
		return isset( $all[ $kind ] ) ? (int) $all[ $kind ] : 0;
	}

	/**
	 * A round ended by itself.
	 *
	 * @param string $kind daily or weekly.
	 */
	public static function ended( $kind ) {
		$all          = get_option( self::LAST, array() );
		$all          = is_array( $all ) ? $all : array();
		$all[ $kind ] = time();
		if ( 'weekly' === $kind ) {
			unset( $all['again'] );
		}
		update_option( self::LAST, $all, false );
	}

	/**
	 * When is the next check, in a word that ends a sentence?
	 *
	 * @return string now, in some minutes, tonight, today, tomorrow, on Friday, on 3 Jan, or "with the next check" when none is planned.
	 */
	public static function day() {
		$next = wp_next_scheduled( self::HOOK );
		if ( ! $next ) {
			return 'with the next check';
		}
		if ( $next <= time() + MINUTE_IN_SECONDS ) {
			return 'now';
		}
		if ( $next <= time() + self::SOON ) {
			return 'in some minutes';
		}
		$hour = (int) wp_date( 'G', $next );
		if ( $next >= time() + DAY_IN_SECONDS ) {
			return 'on ' . wp_date( $next < time() + 6 * DAY_IN_SECONDS ? 'l' : 'j M', $next );
		}
		return $hour < 6 || $hour > 17 ? 'tonight' : ( wp_date( 'Y-m-d', $next ) === wp_date( 'Y-m-d' ) ? 'today' : 'tomorrow' );
	}

	/**
	 * As long as a part has no result of this version: when does the complete check come? After an update of GuardNgin, and while the timer
	 * does the first one. When a complete one ended without that part, nothing is to come: then the check did not run, and the page says it.
	 *
	 * @param array $results Module => result.
	 * @return string One sentence, empty when nothing is to come.
	 */
	public static function to_come( $results ) {
		$again = self::last( 'again' );
		$on    = GuardNgin_Runner::is_on();
		if ( ( ! $again && ! $on ) || ! GuardNgin_Runner::missing( $results ) ) {
			return '';
		}
		return ( $again ? 'GuardNgin was updated. ' : '' ) . 'The complete check ' . ( $on ? 'is still going on.' : 'comes ' . self::day() . '.' );
	}

	/**
	 * The rhythm in words, for the dashboard.
	 *
	 * @return string
	 */
	public static function words() {
		$text = 'GuardNgin checks by itself every night, and everything once a week. ';
		$next = wp_next_scheduled( self::HOOK );
		if ( ! $next ) {
			return $text . 'The next check is not planned. Load this page again.';
		}
		if ( $next <= time() + MINUTE_IN_SECONDS ) {
			return $text . 'The next check starts now.';
		}
		if ( $next <= time() + self::SOON ) {
			return $text . 'The next check starts in some minutes.';
		}
		return $text . 'Next check: ' . self::day() . ' at ' . wp_date( 'H:i', $next ) . '.';
	}

	/**
	 * Note something for the next round.
	 *
	 * @param string $what again or look.
	 * @param int    $is   0 = forget it.
	 */
	private static function mark( $what, $is = 1 ) {
		$all = get_option( self::LAST, array() );
		update_option( self::LAST, array_filter( array( $what => $is ) + ( is_array( $all ) ? $all : array() ) ), false );
	}

	/**
	 * After the update to 1.3.1: does the older rule for WebP copies pass the test? The caller has the lock.
	 *
	 * @return bool Is a round needed now?
	 */
	private static function looked() {
		// Forgotten first: when PHP stops in the test, the next night goes on as always.
		self::mark( 'look', 0 );
		if ( GuardNgin_Rules::older_fails() ) {
			self::mark( 'again' );
			wp_clear_scheduled_hook( self::HOOK );
			wp_schedule_single_event( time() + 10, self::HOOK );
			return false;
		}
		// All is well. This timer can also be the one of a night that was missed.
		return max( self::last( 'daily' ), self::last( 'weekly' ) ) < time() - 20 * HOUR_IN_SECONDS;
	}

	/**
	 * Start a round.
	 */
	public static function start() {
		guardngin_load_checks();
		// First the next night: whatever happens now, the timer goes on.
		self::set();
		$lock = GuardNgin_Lock::take();
		if ( $lock ) {
			if ( self::last( 'look' ) && ! self::looked() ) {
				GuardNgin_Lock::give( $lock );
				return;
			}
			GuardNgin_Runner::begin( self::kind() );
			self::go( $lock );
			return;
		}
		// Somebody is checking by hand. Try again soon.
		wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::HOOK );
	}

	/**
	 * Go on with the round, one short piece per request.
	 */
	public static function part() {
		guardngin_load_checks();
		$lock = GuardNgin_Lock::take();
		if ( $lock ) {
			self::go( $lock );
		} elseif ( ! wp_next_scheduled( self::PART ) ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::PART );
		}
	}

	/**
	 * A change goes on in the next request. The page of a person asks for it, but it can be closed: then the timer does it.
	 */
	public static function go_on() {
		if ( ! wp_next_scheduled( self::PART ) ) {
			wp_schedule_single_event( time() + 30, self::PART );
		}
	}

	/**
	 * Start the timer of WordPress for the next step, at the end of the request of this one: only then it is free again.
	 */
	public static function call() {
		wp_remote_post( site_url( 'wp-cron.php' ), array( 'timeout' => 2, 'blocking' => false, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- a filter of WordPress.
	}

	/**
	 * Work with the lock.
	 *
	 * @param string $lock Lock.
	 */
	private static function go( $lock ) {
		GuardNgin_Job::clock();
		// Planned before the work starts: when PHP is stopped half-way, the round still goes on.
		wp_clear_scheduled_hook( self::PART );
		wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::PART );
		$done = GuardNgin_Runner::work();
		wp_clear_scheduled_hook( self::PART );
		if ( ! $done && GuardNgin_Steps::going() ) {
			// A change waits for its test, also when nobody opens the website now.
			wp_schedule_single_event( time(), self::PART );
			add_action( 'shutdown', array( __CLASS__, 'call' ) );
		} elseif ( ! $done ) {
			wp_schedule_single_event( time() + 10, self::PART );
		} elseif ( ! wp_next_scheduled( GuardNgin_Pictures::NIGHT ) ) {
			// The checks come first, then the old pictures have the rest of the night.
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, GuardNgin_Pictures::NIGHT );
		}
		GuardNgin_Job::clock( null );
		GuardNgin_Lock::give( $lock );
	}
}
