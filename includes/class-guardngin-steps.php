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
 * GuardNgin_Htaccess::finish(), GuardNgin_Https::finish() and GuardNgin_Leftovers::finish(). A setting with its old value in the line of
 * the log (change(), lane slow) is tested once more then, and goes back when that is not good: GuardNgin_Fixes::finish_open().
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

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

	/** lane slow: the change is a setting, and its old value stands in its line of the log. See GuardNgin_Fixes::note(). */
	const NOTE = 'log';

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
			// join 1517: a long rest puts off a question only while nothing is changed. With a change in place its test goes on at once, and
			// all of the rests come after it.
			$open = '' !== self::$work['open'];
			if ( $need && self::$did && ( ( ! $open && GuardNgin_Pace::is_long() ) || min( GuardNgin_Htaccess::left(), GuardNgin_Job::left() ) < $need ) ) {
				throw new GuardNgin_Later();
			}
			self::$did                   = self::$did || $need > 0;
			$value                       = $open && $need ? GuardNgin_Pace::together( $do ) : $do();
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
	 * lane slow: change a setting, as a step. Its old value is written down before it, and the first question of the test still fits in
	 * this request: a website that is broken now is good again some seconds later.
	 *
	 * @param array    $old For Undo.
	 * @param array    $new For Undo.
	 * @param callable $do  The change. It can come twice, when PHP was killed in it.
	 * @return string Empty = it is made. seldom = see is_seldom(), note = the old value could not be written down. Then nothing was changed.
	 */
	public static function change( $old, $new, $do ) {
		return self::step(
			'change',
			static function () use ( $old, $new, $do ) {
				if ( self::is_seldom() ) {
					return 'seldom';
				}
				GuardNgin_Pace::ready(); // lane gentle: before the change, so that its first question comes at once.
				if ( ! GuardNgin_Fixes::note( $old, $new ) ) {
					return 'note';
				}
				self::open( self::NOTE );
				$do();
				return '';
			},
			GuardNgin_Pace::need() + 3 + GuardNgin_Pace::wait()
		);
	}

	/**
	 * lane slow: ask for a page as a step. One without an answer is not asked again in this round, because its page can still be at work.
	 *
	 * @param string   $url  Address.
	 * @param callable $say  Gets the answer, gives what is needed from it. The page itself is not kept.
	 * @param array    $args Settings of the request. A timeout of its own is for a file that the server sends itself.
	 * @return array code, slow, answer = the same in words, say.
	 */
	public static function ask( $url, $say = null, $args = array() ) {
		return self::step(
			'ask',
			static function () use ( $url, $say, $args ) {
				$r = GuardNgin_Tools::get( $url, $args + array( 'timeout' => GuardNgin_Pace::patience() ) );
				return array( 'code' => $r['code'], 'slow' => $r['slow'], 'answer' => GuardNgin_Tools::answer( $r ), 'say' => $say ? $say( $r ) : null );
			},
			( isset( $args['timeout'] ) ? $args['timeout'] : GuardNgin_Pace::need() ) + 1 + self::rest()
		);
	}

	/**
	 * join 1517: so many seconds the next question of this work waits for its turn. 0 while a change is in place, see step().
	 *
	 * @return float
	 */
	public static function rest() {
		return self::$work && '' !== self::$work['open'] ? 0 : GuardNgin_Pace::wait();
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
	 * @param bool $fresh lane solved: false = what this request has read already is enough, such as for each point of a page.
	 * @return string Empty when there is none.
	 */
	public static function going( $fresh = true ) {
		$work = self::kept( $fresh );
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
	 * lane slow: PHP was killed in a request of a work that has changed a setting. Then it does not go on, because its next step can kill PHP
	 * again, and the change would stay without a proof. It is an open line as any other now: GuardNgin_Fixes::finish_open() tests it and
	 * puts it back after some tries.
	 *
	 * One that waited for too long does not count any more, see kept(). It goes too, or it stays in the database for ever.
	 *
	 * The caller has the lock of GuardNgin, so no request is at work in it. One that was not killed says so at its end.
	 */
	public static function let_go() {
		$work = self::$work ? null : self::kept();
		if ( $work ? self::NOTE === $work['open'] && $work['busy'] : ! self::$work && GuardNgin_Lock::fresh( self::OPTION ) ) {
			delete_option( self::OPTION );
		}
	}

	/**
	 * End the work, and put its change back when there is one.
	 *
	 * @param string $why One sentence for History, when GuardNgin knows it.
	 */
	public static function cancel( $why = '' ) {
		$work = self::kept();
		if ( $work && $why && self::NOTE === $work['open'] && $work['busy'] && $work['last'] > GuardNgin_Htaccess::now() - GuardNgin_Htaccess::WAIT ) {
			return; // lane slow: another request is in the middle of it. It comes to an end, or the line stays open for later.
		}
		delete_option( self::OPTION );
		if ( $work && $work['open'] ) {
			GuardNgin_Htaccess::drop( $work['open'] );
			GuardNgin_Https::drop( $work['open'] );
			class_exists( 'GuardNgin_Leftovers', false ) && GuardNgin_Leftovers::NOTE === $work['open'] && GuardNgin_Leftovers::cancel();
			self::NOTE === $work['open'] && GuardNgin_Fixes::take_back( $work['fix'] ); // lane slow
		}
		$work && $why && GuardNgin_Fixes::broke_off( $work['fix'], $why );
	}

	/**
	 * The work from the database itself. One that waits for too long does not count.
	 *
	 * @param bool $fresh See going().
	 * @return array|null
	 */
	private static function kept( $fresh = true ) {
		if ( self::$work ) {
			return self::$work;
		}
		$work = $fresh ? GuardNgin_Lock::fresh( self::OPTION ) : get_option( self::OPTION );
		return is_array( $work ) && isset( $work['fix'], $work['sum'], $work['last'], $work['steps'] ) && $work['last'] > GuardNgin_Htaccess::now() - ( $work['open'] ? self::GAP : self::OLD ) ? $work : null;
	}

	/** Keep it. */
	private static function save() {
		self::$work['last'] = GuardNgin_Htaccess::now();
		GuardNgin_Site::readonly() || update_option( self::OPTION, self::$work, false );
	}
}
