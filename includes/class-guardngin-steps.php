<?php
/**
 * A change that needs more than one request, because the website is slow and its test has many questions.
 *
 * The work is written as if it had all the time. Each question and each change in it is a step, and what a step gave is
 * kept. When the time of a request is over, the work stops there. The next request does the same work from the start: the
 * steps that are known give their result at once, and it goes on with the first one that is not.
 *
 * So nothing outside a step may change what the work does next: no time, no random word, no file.
 *
 * A change that is in place already waits for its next step only some minutes. Then the old content comes back:
 * GuardNgin_Htaccess::finish(), GuardNgin_Https::finish() and GuardNgin_Leftovers::finish().
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/** The time of this request is over. */
class GuardNgin_Later extends Exception {}

/**
 * Class GuardNgin_Steps
 */
class GuardNgin_Steps {

	/**
	 * Option: fix, sum = what it belongs to, last = time of the last step, busy = a request works on it, gap = longest time
	 * between two requests, runs = requests, open = key of the change that is in place, slow = seconds of the two slowest answers,
	 * steps = name => array( result ).
	 */
	const OPTION = 'guardngin_steps';

	/** Seconds that a change in place waits for its next step, and that a work waits which only looked until now. */
	const GAP = 300;
	const OLD = 1800;

	/** Longest time between two requests with which a change may begin: the next steps must come in time. */
	const SELDOM = 120;

	/** Requests for one work. */
	const MOST = 80;

	/** Seconds: a website is too slow when two answers need so many. One alone is a busy moment. The texts say 8. */
	const SLOWEST = 9;

	/** The work of this request. Empty = none. @var array */
	private static $work = array();

	/** Where the work is: names of the parts around it, and the number of the last step there. @var array */
	private static $at = array( '', 0 );

	/** Did this request do a step already that takes time? @var bool */
	private static $did = false;

	/**
	 * Do a work, or go on with it. The caller has the lock of GuardNgin and the limit of GuardNgin_Htaccess::timed().
	 *
	 * @param string   $fix Fix.
	 * @param callable $do  Work.
	 * @return array What it gives back. With half: it goes on in the next request.
	 */
	public static function run( $fix, $do ) {
		$sum  = md5( GUARDNGIN_VERSION . '|' . preg_replace( '~\bhttps?:~i', '', get_option( 'home' ) . '|' . get_option( 'siteurl' ) ) );
		$now  = GuardNgin_Htaccess::now();
		$work = self::kept();
		if ( $work && ( $work['fix'] !== $fix || $work['sum'] !== $sum || $work['runs'] >= self::MOST ) ) {
			self::cancel();
			if ( $work['fix'] === $fix && $work['runs'] >= self::MOST ) {
				return array( 'ok' => false, 'message' => 'The test of the website did not come to an end, so everything is as before.', 'later' => 6 );
			}
			$work = null;
		}
		$work         = $work ? $work : array( 'fix' => $fix, 'sum' => $sum, 'last' => $now, 'gap' => 0, 'runs' => 0, 'open' => '', 'slow' => array( 0, 0 ), 'steps' => array() );
		$work['gap']  = max( $work['gap'], $now - $work['last'] );
		$work['busy'] = true;
		++$work['runs'];
		self::$work = $work;
		self::$at   = array( '', 0 );
		self::$did  = false;
		self::save();
		$half = false;
		try {
			$r = $do();
		} catch ( GuardNgin_Later $e ) {
			$half = GuardNgin_Htaccess::hold() && GuardNgin_Https::hold();
			$r    = $half
				? array( 'ok' => false, 'half' => true, 'message' => 'GuardNgin tests the website step by step, because it is slow. This goes on by itself.' )
				: array( 'ok' => false, 'message' => 'Another program changed the same file at the same time. Its change stays, and GuardNgin tries again later.', 'later' => 6 );
		} finally {
			if ( $half ) {
				self::$work['busy'] = false;
				self::save();
			} else {
				delete_option( self::OPTION );
			}
			self::$work = array();
		}
		return $r;
	}

	/**
	 * Is a work running in this request?
	 *
	 * @return bool
	 */
	public static function is_on() {
		return (bool) self::$work;
	}

	/**
	 * One step. Outside a work it is simply done.
	 *
	 * @param string   $name Name, for a person who reads the option.
	 * @param callable $do   Gives a small result that can be saved.
	 * @param float    $need Seconds that it can take. 0 = none. The first one of a request always runs.
	 * @return mixed Its result, from now or from an earlier request.
	 * @throws GuardNgin_Later The time of this request is not enough.
	 */
	public static function step( $name, $do, $need = 0 ) {
		if ( ! self::$work ) {
			return $do();
		}
		$key = self::$at[0] . ++self::$at[1] . ' ' . $name;
		if ( ! isset( self::$work['steps'][ $key ] ) ) {
			// lane slow: PHP has used some of its time before this work, too.
			if ( $need && self::$did && min( GuardNgin_Htaccess::left(), GuardNgin_Job::left() ) < $need ) {
				throw new GuardNgin_Later();
			}
			self::$did                   = self::$did || $need > 0;
			$value                       = $do();
			self::$work['steps'][ $key ] = array( $value );
			self::save();
		}
		return self::$work['steps'][ $key ][0];
	}

	/**
	 * Several steps with one result. When it is known, the steps in it are not looked at any more.
	 *
	 * @param string   $name Name.
	 * @param callable $do   Gives a small result that can be saved.
	 * @return mixed
	 */
	public static function part( $name, $do ) {
		if ( ! self::$work ) {
			return $do();
		}
		$key = self::$at[0] . ++self::$at[1] . ' ' . $name;
		if ( ! isset( self::$work['steps'][ $key ] ) ) {
			$at       = self::$at;
			self::$at = array( $key . ' > ', 0 );
			try {
				$value = $do();
			} finally {
				self::$at = $at;
			}
			foreach ( array_keys( self::$work['steps'] ) as $one ) {
				if ( 0 === strpos( $one, $key . ' > ' ) ) {
					unset( self::$work['steps'][ $one ] );
				}
			}
			self::$work['steps'][ $key ] = array( $value );
			self::save();
		}
		return self::$work['steps'][ $key ][0];
	}

	/**
	 * A change comes now. Written before it: whoever looks at its note must know that the work goes on.
	 *
	 * @param string $key Key of the note.
	 */
	public static function open( $key ) {
		if ( self::$work ) {
			self::$work['open'] = $key;
			self::save();
		}
	}

	/**
	 * An answer of a page came, after so many seconds.
	 *
	 * @param float $seconds Seconds.
	 */
	public static function took( $seconds ) {
		if ( self::$work ) {
			self::$work['slow'][] = $seconds;
			rsort( self::$work['slow'] );
			self::$work['slow'] = array_slice( self::$work['slow'], 0, 2 );
		}
	}

	/**
	 * Is the website too slow for a test?
	 *
	 * @return string Reason, empty when it is not.
	 */
	public static function too_slow() {
		// lane slow: when a page usually needs less here, two busy moments are not the website.
		$usual = GuardNgin_Pace::usual();
		return self::$work && self::$work['slow'][1] >= self::SLOWEST && ( ! $usual || $usual >= self::SLOWEST ) ? 'A page needs ' . (int) round( self::$work['slow'][1] ) . ' seconds or more without a cache. GuardNgin does this only up to 8 seconds, because the website is tested after the change. Look in "Speed" first.' : '';
	}

	/**
	 * Do the requests of this work come so seldom that a change would not be proven in time?
	 *
	 * @return bool
	 */
	public static function is_seldom() {
		return self::$work && self::$work['gap'] > self::SELDOM;
	}

	/**
	 * The fix that must go on.
	 *
	 * @return string Empty when there is none.
	 */
	public static function going() {
		$work = self::kept();
		return $work ? $work['fix'] : '';
	}

	/**
	 * Is somebody still working on this change? Between two requests it may take some minutes. In a request it does not:
	 * then PHP was killed.
	 *
	 * @param string $key Key of its note.
	 * @return bool
	 */
	public static function holds( $key ) {
		$work = self::kept();
		return $work && $key === $work['open'] && $work['last'] > GuardNgin_Htaccess::now() - ( $work['busy'] ? GuardNgin_Htaccess::WAIT : self::GAP );
	}

	/**
	 * End the work, and put its change back when there is one.
	 *
	 * @param string $why One sentence for History, when GuardNgin knows it.
	 */
	public static function cancel( $why = '' ) {
		$work = self::kept();
		delete_option( self::OPTION );
		if ( $work && $work['open'] ) {
			GuardNgin_Htaccess::drop( $work['open'] );
			GuardNgin_Https::drop( $work['open'] );
			class_exists( 'GuardNgin_Leftovers' ) && GuardNgin_Leftovers::NOTE === $work['open'] && GuardNgin_Leftovers::cancel();
		}
		$work && $why && GuardNgin_Fixes::broke_off( $work['fix'], $why );
	}

	/**
	 * The work from the database itself. One that waits for too long does not count.
	 *
	 * @return array|null
	 */
	private static function kept() {
		if ( self::$work ) {
			return self::$work;
		}
		$work = GuardNgin_Lock::fresh( self::OPTION );
		return is_array( $work ) && isset( $work['fix'], $work['sum'], $work['last'], $work['steps'] ) && $work['last'] > GuardNgin_Htaccess::now() - ( $work['open'] ? self::GAP : self::OLD ) ? $work : null;
	}

	/** Keep it. */
	private static function save() {
		self::$work['last'] = GuardNgin_Htaccess::now();
		GuardNgin_Runner::readonly() || update_option( self::OPTION, self::$work, false );
	}
}
