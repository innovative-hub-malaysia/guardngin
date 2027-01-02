<?php
/**
 * "Make the rest now": a person does not want to wait for the nights. The same work as at night, in the same small parts one after
 * the other, by day too. It is the chain of the night with another reason to go on, see GuardNgin_Pictures::night().
 *
 * All its limits stay: space on the server, a pause while the website is slow, one website and one request at a time. And it waits
 * for a backup, an update and the nightly check. Only how many copies there are in one run is not limited to what fits into a night:
 * what is written on the disk in one day is the limit.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-clock.php';

/**
 * Class GuardNgin_Pictures_Now
 */
class GuardNgin_Pictures_Now {

	/** Option: on = when a person started it, 0 = not on. end, why = when and why it ended. Apart from the state of the work: a "Stop" must not get lost when a part saves that. */
	const OPTION = 'guardngin_pictures_now';

	/** It is never on for longer: after so long the work begins another night too. */
	const MOST = 20 * HOUR_IN_SECONDS;

	/** Why the work stopped, as the end of a sentence. "space" and "folder" are points for a person, with words of their own. */
	const WHY = array(
		'site'   => 'the website was slower than usual',
		'down'   => 'the website did not answer',
		'slow'   => 'the server was slower than usual',
		'disk'   => 'the server is too slow to make sure that enough space stays free',
		'killed' => 'the server stopped PHP while it looked for free space',
	);

	/**
	 * What is saved, as it is in the database now.
	 *
	 * @return array on, end, why.
	 */
	private static function get() {
		$is = GuardNgin_Lock::fresh( self::OPTION, array() );
		return ( is_array( $is ) ? $is : array() ) + array( 'on' => 0, 'end' => 0, 'why' => '' );
	}

	/**
	 * Does a person want it now?
	 *
	 * @return bool
	 */
	public static function is_on() {
		$on = self::get()['on'];
		return $on > time() - self::MOST && $on <= time();
	}

	/**
	 * Was it on in the last day? Then the last check knows less than the database.
	 *
	 * @return bool
	 */
	public static function was_on() {
		return self::get()['end'] > time() - DAY_IN_SECONDS;
	}

	/**
	 * May a person start it? Not where the timed jobs run in the request of a visitor, and not when enough was written for one day.
	 *
	 * @return bool
	 */
	public static function may() {
		return ! ( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ) && ! GuardNgin_Old_Pictures::had_enough() && GuardNgin_Old_Pictures::may();
	}

	/** Start it. The caller has the lock, and knows that may() says yes. */
	public static function start() {
		GuardNgin_Old_Pictures::by_hand();
		update_option( self::OPTION, array( 'on' => time() ), false );
		GuardNgin_Clock::at( GuardNgin_Pictures::NIGHT, time() );
	}

	/** A person stops it, also at night: it goes on after the next round. The part that works at this moment ends after some seconds. */
	public static function stop() {
		self::over( 'hand' );
		GuardNgin_Clock::at( GuardNgin_Pictures::NIGHT, 0 );
	}

	/**
	 * It is over.
	 *
	 * @param string $why Why: hand, off = the copies cannot be used here now, or "stop" of the work. Empty = all is done.
	 */
	public static function over( $why ) {
		update_option( self::OPTION, array( 'on' => 0, 'end' => time(), 'why' => $why ), false );
	}

	/** Start the next part when it is due and nobody has started it: the page that shows the work asks for that. */
	public static function push() {
		$next = wp_next_scheduled( GuardNgin_Pictures::NIGHT );
		if ( ! $next ) {
			GuardNgin_Clock::at( GuardNgin_Pictures::NIGHT, time() );
		}
		if ( ! $next || $next <= time() ) {
			spawn_cron();
		}
	}

	/**
	 * Does something work on this website that a person would not want to wait for pictures?
	 *
	 * @return string backup, update, check, or empty.
	 */
	public static function busy() {
		foreach ( (array) _get_cron_array() as $time => $hooks ) {
			// UpdraftPlus plans its next step before it begins one, and takes that back when the backup is done.
			if ( isset( $hooks['updraft_backup_resume'] ) && abs( $time - time() ) < HOUR_IN_SECONDS ) {
				return 'backup';
			}
		}
		foreach ( array( 'core_updater.lock', 'auto_updater.lock' ) as $name ) {
			if ( (int) GuardNgin_Lock::fresh( $name, 0 ) > time() - 15 * MINUTE_IN_SECONDS ) {
				return 'update';
			}
		}
		// WordPress itself does not look at this file any more after 10 minutes.
		$file = ABSPATH . '.maintenance';
		if ( GuardNgin_Sight::is_file( $file ) && filemtime( $file ) > time() - 10 * MINUTE_IN_SECONDS ) {
			return 'update';
		}
		return GuardNgin_Schedule::is_round() ? 'check' : '';
	}

	/**
	 * What it does at this moment, for the page.
	 *
	 * @return string One or two sentences.
	 */
	public static function say() {
		$busy = self::busy();
		if ( $busy ) {
			return 'Waits until the ' . $busy . ' is done.';
		}
		$next = (int) wp_next_scheduled( GuardNgin_Pictures::NIGHT );
		// A part plans the next one for in 3 minutes before it begins, for the case that PHP is stopped in it.
		if ( GuardNgin_Schedule::is_waiting() || max( $next, GuardNgin_Old_Pictures::state()['again'] ) > time() + 4 * MINUTE_IN_SECONDS ) {
			return 'Waits a little, so that the website stays fast.';
		}
		return 'GuardNgin makes the rest now. You can close this page.';
	}

	/**
	 * Why it ended before everything was done.
	 *
	 * @return string A sentence, or empty: nothing to say, or not in the last day.
	 */
	public static function why() {
		$why = self::was_on() ? self::get()['why'] : '';
		if ( 'limit' === $why ) {
			return 'That is enough for one day. The rest comes by itself at night.';
		}
		if ( 'off' === $why ) {
			return 'Stopped, because browsers do not get small copies here at the moment.';
		}
		return isset( self::WHY[ $why ] ) ? 'Stopped, because ' . self::WHY[ $why ] . '. It goes on by itself at night.' : '';
	}
}
