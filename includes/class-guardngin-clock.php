<?php
/**
 * The clock of GuardNgin: when is it night here, when is the next round, and plan a timer. GuardNgin_Schedule says what happens then.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Clock
 */
class GuardNgin_Clock {

	const HOOK = 'guardngin_round';
	const PART = 'guardngin_round_part';

	/**
	 * Seconds between two parts, together with the look at the website. GuardNgin never waits longer than this in a request,
	 * because visitors need its place. The only exception is slowly(). A part of the old pictures is not longer either, so half of the time is free.
	 */
	const BREATH = 2;

	/** Option: when a round of each kind ended by itself, kind => time. "again" = the next one is a complete one, "look" = first
	 * test the older rule for WebP copies, "soon" = when a round by day was planned that did not begin yet. */
	const LAST = 'guardngin_last';

	/** The night: from this hour on, for so many minutes, in the time zone of the website. */
	const HOUR    = 1;
	const MINUTES = 240;

	/** Option: "time|tries" while the page cache is being cleared together with its CSS files. */
	const CLEARING = 'guardngin_clearing';

	/** Option: time of a change that is not tested yet, see GuardNgin_Fixes::note(). Also the name of the timer that tests it. */
	const FIX_OPEN = 'guardngin_fix_open';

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
	public static function night( $day ) {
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
	public static function here() { // lane 157: public, for the days without updates.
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
	 * Plan a timer for another time.
	 *
	 * @param string $hook Timer.
	 * @param int    $time Unix time, 0 = take it away.
	 */
	public static function at( $hook, $time ) {
		self::read_timers();
		wp_clear_scheduled_hook( $hook );
		$time && wp_schedule_single_event( $time, $hook );
	}

	/**
	 * Read the list of timers again. WordPress keeps all of them in one option, and writes the whole list as this request
	 * knows it. After some seconds of work that would throw away what others have planned meanwhile.
	 */
	public static function read_timers() {
		class_exists( 'GuardNgin_Lock', false ) || require_once __DIR__ . '/class-guardngin-lock.php';
		GuardNgin_Lock::fresh( 'cron' );
	}
}
