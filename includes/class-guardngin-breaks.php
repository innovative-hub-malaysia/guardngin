<?php
/**
 * Does the website break off by itself? lane 155.
 *
 * A website with too little memory answers some visits with an error, and others not. Then a test of a repair says nothing: the
 * error was there before. Without this class such a repair counted as "did not work" for 90 days.
 *
 * So a repair that tests the website, or that empties its page cache, waits while the website breaks off. It is asked two times
 * before the first of these repairs in a round, four times when its log has a full memory in the last day, and never for each
 * repair again. When a repair fails and the website answered with an error in its test, the change is out already, and the website is asked once
 * more, without it. Still an error: the repair was not the reason.
 *
 * What gives the website more memory comes first, and then all that waited.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-clock.php';
require_once __DIR__ . '/class-guardngin-errors-known.php';

/**
 * Class GuardNgin_Breaks
 */
class GuardNgin_Breaks {

	/**
	 * Option: seen = when the website broke off the last time, code = with which error, fine = when it answered every time, over = when the
	 * reason went away, low = had it too little memory then?, held = fix => array( since, tries, last try, last time that it had to
	 * wait ), doubt = fix => time of a try that nobody has looked at once more, night = fix => time, see upgrade().
	 */
	const OPTION = 'guardngin_breaks';

	/** What gives a page more memory. It never waits, and the others wait for it. */
	const FIRST = array( 'more-memory' );

	/**
	 * These do not test the website and leave the page cache alone. Every other automatic fix waits. A new one waits until somebody
	 * writes it here.
	 */
	const FREE = array( 'expired-transients', 'default-role', 'empty-temp-files', 'old-downloads', 'innodb', 'end-old-logins', 'comments-off', 'config-rights', 'file-rights', 'cache-keys', 'hsts-end', /* lane sender */ 'sender-own', /* lane 156: two settings of UpdraftPlus */ 'weekly-backup', /* lane maintenance */ 'update-page' );

	/** Ask the home page so often. An error in one of three visits is missed by two questions in 4 of 9 rounds, by four in 2 of 10. */
	const ASKS = 2;
	const MORE = 4;

	/** Did this request ask the website? Then there can be too little time left for a fix. @var bool */
	public static $asked = false;

	/** Seconds that one question can take. With less than this left, no other one follows. */
	const ROOM = 12;

	/** Seconds: so long an answer counts for the next fix, a good one and a bad one. */
	const GOOD = 10 * MINUTE_IN_SECONDS;
	const BAD  = 30 * MINUTE_IN_SECONDS;

	/** So often a fix is tried, one time in a night, when the website breaks off in its test. After that somebody has to look. */
	const TRIES = 3;

	/** So the messages of a fix begin or end when the website broke off in its test, or GuardNgin itself. Also those of older versions. */
	const SAID = '~answers 5\d\d|with an error|did not open|not as good as before|no (?:clear )?answer|did not answer|could not be tested|^PHP stopped|stopped every time|broke off|was interrupted~';

	// ---------------------------------------------------------------- Before a fix.

	/**
	 * Which fix is next?
	 *
	 * @param array $ids   Fixes, in the order of their points.
	 * @param bool  $first Is a fix of FIRST in the middle of its test? It can go on in some minutes.
	 * @return string Empty = none of them now.
	 */
	public static function choose( $ids, $first = false ) {
		self::settle();
		$wait = array();
		$out  = '';
		foreach ( self::order( $ids ) as $id ) {
			if ( ! self::is_held( $id ) ) {
				$out = $id;
				break;
			}
			if ( $first || self::is_early( $id ) || self::is_on() ) {
				$wait[] = $id;
				continue;
			}
			$out = $id;
			break;
		}
		self::wait( $wait );
		return $out;
	}

	/**
	 * What gives the website more memory comes first, and what has to empty the page cache itself comes last: then that is the one time
	 * for the whole round. The others keep their order.
	 *
	 * @param array $ids Fixes.
	 * @return array
	 */
	public static function order( $ids ) {
		$last = array_intersect( GuardNgin_Once::LAST, $ids );
		return array_values( array_unique( array_merge( array_intersect( self::FIRST, $ids ), array_diff( $ids, $last ), $last ) ) );
	}

	/**
	 * Does this fix wait while the website breaks off?
	 *
	 * @param string $id Fix.
	 * @return bool
	 */
	public static function is_held( $id ) {
		return ! in_array( $id, array_merge( self::FIRST, self::FREE ), true );
	}

	/**
	 * Did the website break off in the last test of this fix, not long ago? Two good answers can be luck.
	 *
	 * @param string $id Fix.
	 * @return bool
	 */
	private static function is_early( $id ) {
		$w = self::one( self::state( 'held' ), $id );
		return $w[1] && $w[2] > time() - 20 * HOUR_IN_SECONDS;
	}

	/**
	 * Does the website break off now? What was seen some minutes ago still counts.
	 *
	 * @return bool
	 */
	private static function is_on() {
		if ( self::is_lately() ) {
			return true;
		}
		if ( self::state( 'fine' ) > time() - self::GOOD ) {
			return false;
		}
		$code = self::ask( self::is_full( time() - DAY_IN_SECONDS ) ? self::MORE : self::ASKS );
		self::keep( $code ? array( 'seen' => time(), 'code' => $code ) : array( 'fine' => time() ) );
		return (bool) $code;
	}

	/**
	 * Did the website break off in the last half hour? This asks nobody.
	 *
	 * @return bool
	 */
	public static function is_lately() {
		return self::state( 'seen' ) > time() - self::BAD;
	}

	/**
	 * GuardNgin got this answer. Did the website itself break off, and not something in front of it, such as a firewall? Only when
	 * something else says so too: another page gave an error in this request, the home page did it in the last half hour, or the
	 * memory was full in this minute.
	 *
	 * @param int    $code Answer.
	 * @param string $url  Address that gave it.
	 * @return bool
	 */
	public static function is_itself( $code, $url ) {
		if ( $code < 500 ) {
			return false;
		}
		$others = array_diff_key( GuardNgin_Tools::$errors, array( (string) wp_parse_url( $url, PHP_URL_PATH ) => true ) );
		return $others || self::is_lately() || self::is_full( time() - 2 * MINUTE_IN_SECONDS );
	}

	/**
	 * Ask the home page as a visitor whose page is not saved.
	 *
	 * @param int $n So often at most.
	 * @return int The first error of the server, 0 = none. No answer at all is none: then the fix itself says what it needs.
	 */
	private static function ask( $n ) {
		self::$asked = true;
		for ( $i = 0; $i < $n && ( ! $i || GuardNgin_Job::left() >= self::ROOM ); $i++ ) {
			$code = GuardNgin_Htaccess::ask( home_url( '/' ), 1 )['code'];
			if ( $code >= 500 || ! $code ) {
				return $code;
			}
		}
		return 0;
	}

	/**
	 * Was the memory of a request full since then? Only what was written after the reason went away.
	 *
	 * @param int $since Time.
	 * @return bool
	 */
	private static function is_full( $since ) {
		return GuardNgin_Errors_Known::full( PHP_INT_MAX )['last'] > max( $since, self::state( 'over' ) );
	}

	// ---------------------------------------------------------------- After a fix.

	/**
	 * A fix is at its end, or at the end of its time in this request. Did the website answer with an error in it? Then choose() looks once
	 * more, in a request of its own.
	 *
	 * @param string    $id Fix.
	 * @param bool|null $ok Did it work? Null = it goes on.
	 */
	public static function after( $id, $ok ) {
		$doubt = self::state( 'doubt' );
		$waits = self::state( 'held' );
		if ( ! $ok && GuardNgin_Tools::$broke && self::is_held( $id ) && ! empty( GuardNgin_Fixes::all()[ $id ]['auto'] ) ) {
			$doubt[ $id ] = time();
		} elseif ( $ok ) {
			unset( $doubt[ $id ] );
		}
		if ( null !== $ok && ! isset( $doubt[ $id ] ) ) {
			unset( $waits[ $id ] );
		}
		$night = self::state( 'night' );
		unset( $night[ $id ] );
		self::keep( array( 'doubt' => $doubt, 'held' => $waits, 'night' => $night ) );
	}

	/**
	 * The fixes in whose test the website gave an error: does it do that without the change too? It is out already. And those in which PHP
	 * stopped, when the memory was full at that time.
	 */
	private static function settle() {
		$doubt = self::state( 'doubt' );
		$died  = array_filter( GuardNgin_Fixes::died(), array( __CLASS__, 'is_held' ), ARRAY_FILTER_USE_KEY );
		if ( $died && self::is_full( min( $died ) ) ) {
			$doubt += $died;
		}
		if ( ! $doubt ) {
			return;
		}
		// Some seconds more: the clock of the log and the one of PHP.
		$full = self::is_full( min( $doubt ) - 30 );
		$code = $full ? 500 : self::ask( self::MORE );
		$new  = array( 'doubt' => array() );
		if ( $code ) {
			$new  += array( 'seen' => time(), 'code' => $code );
			$waits = self::state( 'held' );
			foreach ( array_keys( $doubt ) as $id ) {
				if ( GuardNgin_Fixes::excuse( $id ) ) {
					$was          = self::one( $waits, $id );
					$waits[ $id ] = array( $was[0], $was[1] + 1, time(), time() );
				} else {
					unset( $waits[ $id ] ); // It failed, or it was tried often enough.
				}
			}
			$new += array( 'held' => $waits, 'low' => self::is_low() );
		}
		self::keep( $new );
	}

	// ---------------------------------------------------------------- What waits.

	/**
	 * These wait.
	 *
	 * @param array $ids Fixes.
	 */
	private static function wait( $ids ) {
		$waits = self::state( 'held' );
		foreach ( $ids as $id ) {
			$waits[ $id ] = array( 3 => time() ) + self::one( $waits, $id );
			ksort( $waits[ $id ] );
		}
		$ids && self::keep( array( 'held' => $waits, 'low' => self::is_low() ) );
	}

	/**
	 * What is known of a fix that waits. Its point was gone for some days: it begins anew.
	 *
	 * @param array  $waits See OPTION.
	 * @param string $id    Fix.
	 * @return array since, tries, last try, last time.
	 */
	private static function one( $waits, $id ) {
		return isset( $waits[ $id ] ) && $waits[ $id ][3] > time() - 10 * DAY_IN_SECONDS ? $waits[ $id ] : array( time(), 0, 0, time() );
	}

	/**
	 * Does this fix wait, and not for longer than a week? After that somebody has to look.
	 *
	 * @param string $id Fix.
	 * @return bool
	 */
	public static function waits( $id ) {
		$w = self::state( 'held' );
		return isset( $w[ $id ] ) && $w[ $id ][0] > time() - WEEK_IN_SECONDS;
	}

	/**
	 * Why, as a part of a sentence.
	 *
	 * @return string
	 */
	public static function why() {
		return self::state( 'low' ) ? 'the website has too little memory' : 'the website breaks off by itself now and then';
	}

	/**
	 * For a point whose fix waits.
	 *
	 * @param string $id Fix.
	 * @return string
	 */
	public static function say( $id ) {
		if ( self::is_for_night( $id ) ) {
			return 'GuardNgin waits with this until the next night, because it did not work the last time, and visitors can get an error for a moment while it is tested. It does this by itself.';
		}
		return 'GuardNgin waits with this, because ' . self::why() . ( self::state( 'code' ) ? ' (error ' . self::state( 'code' ) . ')' : '' ) . '. It does this by itself as soon as the website answers every time.';
	}

	/**
	 * Has the website too little memory, as the point about it says?
	 *
	 * @return bool
	 */
	private static function is_low() {
		$all = GuardNgin_Results::results();
		foreach ( isset( $all['php'] ) ? $all['php']['items'] : array() as $i ) {
			if ( 'php-memory' === $i['id'] ) {
				return in_array( $i['status'], array( 'fix', 'ask' ), true ) || ! empty( $i['goes'] );
			}
		}
		return false;
	}

	/**
	 * Somebody gave the website more memory: the point about it is gone. Then nothing waits for that any more.
	 */
	public static function look() {
		if ( self::state( 'low' ) && ! self::is_low() ) {
			self::over();
		}
	}

	/**
	 * The reason is gone: all that waited, and all that failed because the website broke off, is tried in this round.
	 *
	 * @param bool $soon Perhaps there is no round now: then one comes in a minute.
	 */
	public static function over( $soon = false ) {
		if ( GuardNgin_Site::readonly() ) {
			return;
		}
		$waits = self::state( 'held' );
		update_option( self::OPTION, array( 'over' => time() ), false );
		$freed = GuardNgin_Fixes::free();
		$soon && ( $waits || $freed ) && GuardNgin_Schedule::round_soon();
	}

	/**
	 * After the update to 1.5.5. Until then a repair that failed while the website broke off was off for 90 days. All of these are tried
	 * again. But an error can also say that the server does not take the change, and then visitors get that error once more in the test. So by
	 * day only when something else says that the website broke off by itself: a full memory in the log, or the point about the memory. The
	 * rest waits for the night.
	 */
	public static function upgrade() {
		$sure = self::is_low() || self::is_full( 0 );
		$ids  = GuardNgin_Fixes::free();
		$ids && ! $sure && self::keep( array( 'night' => array_fill_keys( $ids, time() ) ) );
	}

	/**
	 * Does this fix wait for the night? After a week without a round at night it is tried by day.
	 *
	 * @param string $id Fix.
	 * @return bool
	 */
	public static function is_for_night( $id ) {
		$all = self::state( 'night' );
		return isset( $all[ $id ] ) && $all[ $id ] > time() - WEEK_IN_SECONDS && ! GuardNgin_Clock::is_night();
	}

	// ---------------------------------------------------------------- The option.

	/**
	 * One value.
	 *
	 * @param string $key See OPTION.
	 * @return int|array
	 */
	private static function state( $key ) {
		$all = get_option( self::OPTION );
		$is  = is_array( $all ) && isset( $all[ $key ] ) ? $all[ $key ] : 0;
		if ( ! in_array( $key, array( 'held', 'doubt', 'night' ), true ) ) {
			return (int) $is;
		}
		return is_array( $is ) ? array_filter( $is, 'held' === $key ? static function ( $w ) {
			return is_array( $w ) && 4 === count( array_filter( $w, 'is_int' ) );
		} : 'is_int' ) : array();
	}

	/**
	 * Save some values.
	 *
	 * @param array $new Key => value.
	 */
	private static function keep( $new ) {
		$was = get_option( self::OPTION );
		$was = is_array( $was ) ? $was : array();
		$all = array_filter( $new + $was );
		if ( $all != $was && ! GuardNgin_Site::readonly() ) { // phpcs:ignore Universal.Operators.StrictComparisons -- the order does not count.
			update_option( self::OPTION, $all, false );
		}
	}
}
