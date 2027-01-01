<?php
/**
 * The saved pages go once for all repairs of a round, at its end. lane 155.
 *
 * Each repair that changes what visitors get emptied the page cache by itself. So one round could empty it four times, and every
 * time the website had to make all its pages again. Now such a repair only leaves a mark, which is a timer. At the end of the round
 * the cache is emptied one time. When nobody comes to the end of the round, the timer does it.
 *
 * Not for everything. At once go the saved pages that name files which are being deleted, pages with old login keys in their forms,
 * the move to https, which tests the saved pages too, and what a person starts.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Once
 */
class GuardNgin_Once {

	/** The mark and the timer. The same name as GuardNgin_Output::DUE: in the request that updates GuardNgin that class is still the old one. */
	const TIMER = 'guardngin_pages_due';

	/** Is an automatic fix of a round running? @var bool */
	public static $round = false;

	/** Seconds after the last repair: then nobody goes on with the round any more. */
	const WAIT = 20 * MINUTE_IN_SECONDS;

	/** Option: since when does a website that breaks off keep its old pages? */
	const SINCE = 'guardngin_pages_since';

	/** So long it waits for a website that breaks off: three times, each time a day. Then the repairs count more. */
	const MOST = 3 * DAY_IN_SECONDS;

	/** Seconds that it can take to delete all saved pages. With less than this left the next request does it. */
	const ROOM = 10;

	/** These empty the page cache themselves, and cannot wait with it. At the end of the round they do it for all others too. */
	const LAST = array( 'rocket-cdn-off', /* lane rocket-own */ 'rocket-combine', 'rocket-sizes', 'rocket-lists', 'rocket-bloat' );

	/**
	 * Can the saved pages wait for the end of the round? Then they are marked now.
	 *
	 * @return bool False = they have to go at once.
	 */
	public static function later() {
		return self::$round && self::plan( self::WAIT );
	}

	/**
	 * A new timer in place of the old one.
	 *
	 * @param int $seconds From now.
	 * @return bool
	 */
	private static function plan( $seconds ) {
		wp_clear_scheduled_hook( self::TIMER );
		return false !== wp_schedule_single_event( time() + $seconds, self::TIMER );
	}

	/**
	 * The round has no fix left.
	 *
	 * @return bool False = there is too little time in this request. The next one begins with it. Only once: on a very slow website no
	 *              request has more.
	 */
	public static function end() {
		$at = wp_next_scheduled( self::TIMER );
		if ( ! $at ) {
			return true;
		}
		if ( GuardNgin_Job::left() < self::ROOM && $at > time() + MINUTE_IN_SECONDS && self::plan( MINUTE_IN_SECONDS ) ) {
			return false;
		}
		self::now();
		return true;
	}

	/** The timer, when the round did not come to its end. */
	public static function late() {
		guardngin_load_checks();
		self::now();
	}

	/**
	 * Empty the cache. Not while the website breaks off by itself: a saved page opens every time, and a new one perhaps not. The
	 * saved ones only show a repair a little later. But not for ever: a website that breaks off every day would never show it.
	 */
	private static function now() {
		if ( GuardNgin_Breaks::is_lately() ) {
			$since = (int) get_option( self::SINCE );
			if ( ! $since || $since > time() - self::MOST ) {
				$since || update_option( self::SINCE, time(), false );
				self::plan( DAY_IN_SECONDS );
				return;
			}
		}
		self::$round = false;
		GuardNgin_Output::fresh();
		self::done();
	}

	/** The saved pages are gone, also when somebody else emptied the cache. */
	public static function done() {
		wp_clear_scheduled_hook( self::TIMER );
		get_option( self::SINCE ) && delete_option( self::SINCE );
	}

	/**
	 * Will the saved pages go at the end of this round?
	 *
	 * @return bool False also when GuardNgin does not know the page cache of this website.
	 */
	public static function is_coming() {
		if ( ! self::$round || ! wp_next_scheduled( self::TIMER ) ) {
			return false;
		}
		return function_exists( 'rocket_clean_domain' ) || has_action( 'litespeed_purge_all' ) || array_filter( GuardNgin_Output::CACHES, 'function_exists' );
	}
}
