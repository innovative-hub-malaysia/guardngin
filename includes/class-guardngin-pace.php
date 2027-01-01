<?php
/**
 * How fast does this website answer? lane slow.
 *
 * A page that a cache has saved opens at once, and the same page without the cache can need many seconds. GuardNgin tests its
 * changes past the cache. So it remembers what such a page usually needs here, gives every question of a test that time twice,
 * and leaves a short rest between two of them, because each one takes a place from the visitors.
 *
 * No answer in that time says nothing about a change: everything goes back, the same round tries it once more in a new request, and
 * then the next night does. See GuardNgin_Fixes::apply() and close().
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Pace
 */
class GuardNgin_Pace {

	/** Option: seconds of the last answers, the newest at the end. */
	const OPTION = 'guardngin_pace';

	/** Transient: fix => time of its first try without an answer. */
	const TWICE = 'guardngin_twice';

	/** So many are remembered. */
	const KEEP = 9;

	/** Transient: name => time. What the request before this one has asked, see know(). */
	const KNOWN = 'guardngin_known';

	/** Seconds for one question, at least and at most. A request of GuardNgin lives 26 seconds, and WordPress needs some of them first. */
	const LEAST = 12;
	const MOST  = 20;

	/** With less than the usual time no page is asked, see is_late(), and with less than this when that is not known. */
	const FEW = 3;

	/** From so many seconds on a website is slow, and then so many lie between two questions. */
	const SLOW = 5;
	const REST = 3;

	/**
	 * Was there a question without an answer, or no time left for one? GuardNgin_Fixes::apply() begins with "no".
	 *
	 * @var bool
	 */
	public static $silent = false;

	/**
	 * When did the last page answer in this request?
	 *
	 * @var float
	 */
	private static $last = 0.0;

	/**
	 * Is this a question for a page past every cache? Not for a file, also not for a PHP file.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function is_page( $url ) {
		return preg_match( '~guardngin|gnlook~', (string) wp_parse_url( $url, PHP_URL_QUERY ) ) && ! preg_match( '~(?<!/index)\.\w{1,11}(?:/|$)~i', (string) wp_parse_url( $url, PHP_URL_PATH ) );
	}

	/**
	 * A page has answered, or it did not in the time that it had.
	 *
	 * @param float $seconds So long it took.
	 * @param array $r       Answer, see GuardNgin_Tools::get().
	 */
	public static function saw( $seconds, $r ) {
		self::$last = GuardNgin_Htaccess::now();
		// What the server itself says, such as "refused", comes at once, and says nothing about a page. Without an answer only one thing is
		// known: it takes longer than that.
		$is = $r['slow'] ? $seconds > self::usual() : 200 === $r['code'] && false !== stripos( $r['body'], '</html>' );
		if ( ! $is || GuardNgin_Runner::readonly() ) {
			return;
		}
		update_option( self::OPTION, array_slice( array_merge( self::all(), array( round( $seconds, 1 ) ) ), -self::KEEP ), false );
	}

	/**
	 * What is remembered.
	 *
	 * @return array
	 */
	private static function all() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? array_values( array_filter( $all, 'is_numeric' ) ) : array();
	}

	/**
	 * What a page that is not saved usually needs here: the one in the middle, so that a single busy moment does not count.
	 *
	 * @return float Seconds, 0 = not known yet.
	 */
	public static function usual() {
		$all = self::all();
		sort( $all );
		return $all ? (float) $all[ (int) floor( count( $all ) / 2 ) ] : 0.0;
	}

	/**
	 * The time that must be left before a question of a test begins. With less the test goes on in a new request.
	 *
	 * @return float Seconds.
	 */
	public static function need() {
		return min( self::MOST, max( self::LEAST, 2 * self::usual() ) );
	}

	/**
	 * So long a question of a test waits for its answer, when this request has the time. More than need(), when a page took long a short
	 * while ago: also one that gave no answer. So the next try has more time than the last one.
	 *
	 * @return float Seconds.
	 */
	public static function patience() {
		$all = self::all();
		return min( self::MOST, max( self::need(), $all ? 1.5 * max( $all ) : 0 ) );
	}

	/**
	 * Is there too little time for this question? One that is cut off after a second says nothing, and the website makes the whole page for
	 * nobody.
	 *
	 * @param float $want Seconds that the question may wait. This request can have less.
	 * @return bool Then it is not asked at all.
	 */
	public static function is_late( $want ) {
		$has = min( GuardNgin_Job::cap( $want ), GuardNgin_Job::left() );
		return $has < ( self::usual() ? min( self::LEAST, max( 2, self::usual() ) ) : self::FEW );
	}

	/**
	 * Does this website answer slowly?
	 *
	 * @return bool
	 */
	public static function is_slow() {
		return self::usual() > self::SLOW;
	}

	/**
	 * The rest before the next page of this request.
	 *
	 * @return float Seconds. 0 = the website is fast enough, or this is the first page.
	 */
	public static function wait() {
		return self::is_slow() ? max( 0, self::REST - max( 0, GuardNgin_Htaccess::now() - self::$last ) ) : 0;
	}

	/** Take this rest, but never from the time that the question itself needs. */
	public static function rest() {
		$wait = self::wait();
		$wait = $wait > 0 ? min( $wait, GuardNgin_Htaccess::cap( GuardNgin_Job::cap( GuardNgin_Job::left() ) ) - self::need() ) : 0;
		$wait > 0 && GuardNgin_Rules::pause( $wait );
	}

	/**
	 * What stands before a change was asked, and its test needs more time than this request has. Keep it for the next one, for some minutes.
	 *
	 * @param string $what Name.
	 * @return bool Is it kept? Without that the same question comes for ever.
	 */
	public static function know( $what ) {
		set_transient( self::KNOWN, array( $what => time() ) + (array) get_transient( self::KNOWN ), 5 * MINUTE_IN_SECONDS );
		return isset( get_transient( self::KNOWN )[ $what ] );
	}

	/**
	 * Did the request before this one ask it? Counts one time.
	 *
	 * @param string $what Name.
	 * @return bool
	 */
	public static function known( $what ) {
		$all = (array) get_transient( self::KNOWN );
		$is  = isset( $all[ $what ] ) && $all[ $what ] > time() - 5 * MINUTE_IN_SECONDS;
		if ( isset( $all[ $what ] ) ) {
			unset( $all[ $what ] );
			set_transient( self::KNOWN, array_filter( $all ), 5 * MINUTE_IN_SECONDS );
		}
		return $is;
	}

	/**
	 * Nothing was changed. Whoever has started this starts it once more in another request.
	 *
	 * @return array ok, message, fresh.
	 */
	public static function once_more() {
		return array( 'ok' => false, 'fresh' => true, 'message' => 'This website is slow, so GuardNgin does this in several steps. Keep this page open.' );
	}

	/**
	 * A repair got no answer, and everything is back. May the same round try it once more, in a new request? One busy moment is no reason
	 * to wait for a day.
	 *
	 * @param string $id Fix.
	 * @return bool Only the first time in an hour.
	 */
	public static function twice( $id ) {
		$all = (array) get_transient( self::TWICE );
		if ( ! empty( $all[ $id ] ) ) {
			unset( $all[ $id ] );
			set_transient( self::TWICE, $all, HOUR_IN_SECONDS );
			return false;
		}
		$all[ $id ] = time();
		set_transient( self::TWICE, array_filter( $all ), HOUR_IN_SECONDS );
		return isset( get_transient( self::TWICE )[ $id ] ); // Without the note it would be tried for ever.
	}
}
