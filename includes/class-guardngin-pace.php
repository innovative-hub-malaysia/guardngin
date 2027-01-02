<?php
/**
 * How fast does this website answer? lane slow.
 *
 * A page that a cache has saved opens at once, and the same page without the cache can need many seconds. GuardNgin tests its
 * changes past the cache. So it remembers what such a page usually needs here, and gives every question of a test that time twice.
 *
 * lane gentle: each question takes a place from the visitors. So after each one the website rests for as long as its answer took, also
 * between two requests, and there are never two at once.
 *
 * No answer in that time says nothing about a change: everything goes back, and the next night tries it. See GuardNgin_Fixes::close().
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Pace
 */
class GuardNgin_Pace {

	/** Option: seconds of the last answers, the newest at the end. */
	const OPTION = 'guardngin_pace';

	/**
	 * lane gentle. Option: until = the website rests until this time, long = seconds of this rest, cut = the last question got no answer, so
	 * its page can still be at work on the server; first = seconds of the first pages of this round, last = of the last two.
	 */
	const REST = 'guardngin_rest';

	/** So many are remembered. */
	const KEEP = 9;

	/** Transient: name => time. What the request before this one has asked, see know(). */
	const KNOWN = 'guardngin_known';

	/** Seconds for one question, at least and at most. A request of GuardNgin lives 26 seconds, and WordPress needs some of them first. */
	const LEAST = 12;
	const MOST  = 20;

	/** With less than the usual time no page is asked, see is_late(), and with less than this when that is not known. */
	const FEW = 3;

	/** From so many seconds on a website is slow. */
	const SLOW = 5;

	/** So long is a rest at most while a person waits in front of the screen. */
	const PERSON = 3;

	/** And when the pages are not slow, it is only this part of the answer then: such a page takes a place for a short time. */
	const SHARE = 0.25;

	/** So long a request sleeps at most. A plan of a hosting has 2 or 3 places for PHP, and one that sleeps is taken from the visitors. */
	const HOLD = 3;

	/** When two pages in a row need so many times as long as the first ones of a round, the round stops for a while. */
	const SLOWER = 2;

	/** 1.7.0: so long the website rests at most after an update. All pages of its test together can be some minutes. */
	const AFTER = 30;

	/**
	 * Was there a question without an answer, or no time left for one? GuardNgin_Fixes::apply() begins with "no".
	 *
	 * @var bool
	 */
	public static $silent = false;

	/**
	 * What stands in REST. Null = not read in this request.
	 *
	 * @var array|null
	 */
	private static $rest = null;

	/** Seconds that this request has rested. @var float */
	private static $slept = 0.0;

	/**
	 * Seconds of the last answer, without the rest before it.
	 *
	 * @var float
	 */
	public static $took = 0;

	/**
	 * Seconds of the rest that there was no time for before a question. They come after its answer.
	 *
	 * @var float
	 */
	private static $owed = 0;

	/**
	 * Does the next question come at once? 1 = only this one, true = all until the end of together().
	 *
	 * @var int|bool
	 */
	private static $free = false;

	/**
	 * How did the pages of this request answer? See felt().
	 *
	 * @var string|null
	 */
	private static $felt = null;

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
		// What the server itself says, such as "refused", comes at once, and says nothing about a page. Without an answer only one thing is
		// known: it takes longer than that.
		$is = $r['slow'] ? $seconds > self::usual() : 200 === $r['code'] && false !== stripos( $r['body'], '</html>' );
		if ( ! $is || GuardNgin_Site::readonly() ) {
			return;
		}
		update_option( self::OPTION, array_slice( array_merge( self::all(), array( round( $seconds, 1 ) ) ), -self::KEEP ), false );
		$r['slow'] || self::compare( round( $seconds, 2 ) );
	}

	/**
	 * lane gentle: is this page of a round slower than its first ones?
	 *
	 * @param float $seconds Seconds of its answer.
	 */
	private static function compare( $seconds ) {
		self::$felt = self::$felt ? self::$felt : '';
		if ( ! GuardNgin_Runner::$timed ) {
			return;
		}
		$is = self::kept();
		if ( count( $is['first'] ) < 3 ) {
			$is['first'][] = $seconds;
		} else {
			$is['last'] = array_slice( array_merge( $is['last'], array( $seconds ) ), -2 );
			$all        = $is['first'];
			sort( $all );
			// Two of them: one page can be a heavy one.
			if ( 2 === count( $is['last'] ) && min( $is['last'] ) > max( 1, self::SLOWER * $all[ (int) floor( count( $all ) / 2 ) ] ) ) {
				self::$felt  = 'site';
				$is['first'] = array_slice( array_merge( $is['first'], $is['last'] ), -7 ); // A website that stays so is no slower than usual after some time.
				$is['last']  = array();
			}
		}
		self::keep( $is );
	}

	/**
	 * lane gentle: how did the pages answer that this request has asked? Then nobody has to ask one more.
	 *
	 * @return string|null site = slower than before in this round, or one gave no answer. Empty = as before. Null = no page was asked.
	 */
	public static function felt() {
		return self::$felt;
	}

	/** lane gentle: a new round begins. */
	public static function begin() {
		self::keep( array( 'first' => array(), 'last' => array() ) + self::kept() );
	}

	/**
	 * What stands in REST.
	 *
	 * @return array
	 */
	private static function kept() {
		if ( null === self::$rest ) {
			$is         = GuardNgin_Lock::fresh( self::REST );
			$is         = ( is_array( $is ) ? $is : array() ) + array( 'until' => 0, 'long' => 0, 'cut' => false, 'first' => array(), 'last' => array() );
			self::$rest = is_numeric( $is['until'] ) && is_numeric( $is['long'] ) && is_array( $is['first'] ) && is_array( $is['last'] ) ? $is : array( 'until' => 0, 'long' => 0, 'cut' => false, 'first' => array(), 'last' => array() );
		}
		return self::$rest;
	}

	/**
	 * Keep it, also for the next request.
	 *
	 * @param array $is New values.
	 */
	private static function keep( $is ) {
		self::$rest = $is;
		GuardNgin_Site::readonly() || update_option( self::REST, $is, false );
	}

	/**
	 * lane gentle: the website has answered a question, or it did not in the time that it had. Now it rests for as long.
	 *
	 * @param float $seconds So long it took.
	 * @param bool  $cut     No answer in time. WordPress goes on with that page all the same, so this rest is never shorter.
	 */
	public static function answered( $seconds, $cut ) {
		self::$took = max( 0, $seconds );
		$person     = ! $cut && wp_doing_ajax();
		$long       = self::$owed + self::$took * ( $person && max( self::usual(), self::$took ) <= self::SLOW ? self::SHARE : 1 );
		$long       = $person ? min( self::PERSON, $long ) : $long;
		self::$owed = 0;
		$is         = array( 'until' => GuardNgin_Htaccess::now() + $long, 'long' => $long, 'cut' => (bool) $cut ) + self::kept();
		self::$felt = $cut ? 'site' : self::$felt;
		if ( $long < 1 ) {
			self::$rest = $is; // Over before the next request begins.
			return;
		}
		self::keep( $is );
	}

	/**
	 * lane gentle: so long a question can wait now. What the rest before it has used it does not have any more.
	 *
	 * @param float $want   Seconds.
	 * @param float $rested Seconds of that rest.
	 * @return float
	 */
	public static function capped( $want, $rested ) {
		return $rested < 0.5 ? $want : max( 1, min( GuardNgin_Htaccess::cap( GuardNgin_Job::cap( $want ) ), GuardNgin_Job::left() ) );
	}

	/**
	 * lane gentle: a question that is not one of GuardNgin_Tools::get(), such as a form that is sent.
	 *
	 * @param callable $do   Gets the seconds that it may wait, asks, and gives the answer of WordPress.
	 * @param float    $want Seconds that it may wait.
	 * @return array|WP_Error
	 */
	public static function ask( $do, $want ) {
		$came = GuardNgin_Htaccess::now();
		if ( ! self::rest( $want ) ) {
			return new WP_Error( 'guardngin', 'no time left' );
		}
		$from = GuardNgin_Htaccess::now();
		$r    = $do( self::capped( $want, $from - $came ) );
		self::answered( GuardNgin_Htaccess::now() - $from, is_wp_error( $r ) && self::is_cut( $r->get_error_message() ) );
		return $r;
	}

	/**
	 * Does this error say that the time was over?
	 *
	 * @param string $text Error of WordPress.
	 * @return bool
	 */
	public static function is_cut( $text ) {
		return (bool) preg_match( '~cURL error 28\b|timed? ?out~i', $text );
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
	 * So long a question of a test waits for its answer, when this request has the time. lane gentle: as long as it can, when nobody knows how
	 * long a page takes, or when they take long. It is asked only once, and one that is cut off was work for nobody.
	 *
	 * @return float Seconds.
	 */
	public static function patience() {
		$all = self::all();
		return ! $all || self::is_slow() ? self::MOST : min( self::MOST, max( self::need(), 1.5 * max( $all ) ) );
	}

	/**
	 * lane gentle: the limit of a question for which nobody has given one. 12 seconds, and on a slow website as long as this request has the
	 * time. One that is cut off after 12 was work for nobody there, and the whole round rests for a minute or more after it.
	 *
	 * @return float Seconds.
	 */
	public static function usual_limit() {
		return self::is_slow() ? max( self::LEAST, min( self::patience(), GuardNgin_Job::left() - 2 ) ) : self::LEAST;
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
	 * So long the website still rests. lane gentle
	 *
	 * @return float Seconds, 0 = it can be asked.
	 */
	public static function wait() {
		$is   = self::kept();
		$wait = $is['until'] - GuardNgin_Htaccess::now();
		return $wait > 0 && $wait <= $is['long'] + 1 ? $wait : 0; // More than that: somebody has changed the clock of the server.
	}

	/**
	 * Is the rest too long to sleep through it? Then this request ends, and a later one goes on. The command line takes no place from visitors.
	 *
	 * @return bool
	 */
	public static function is_long() {
		return self::wait() > self::HOLD && GuardNgin_Job::left() < PHP_INT_MAX;
	}

	/**
	 * Take this rest before a question, but never from the time that the question itself needs, and never longer than HOLD. What is missing
	 * comes after it.
	 *
	 * @param float $want Seconds that the question may wait.
	 * @param bool  $own  join 1517: it has its own time, see GuardNgin_Tools::get(). Then all of the rest comes after it.
	 * @return bool False = the page before can still be at work, and this request has no time to wait for it. Then nothing is asked.
	 */
	public static function rest( $want = self::MOST, $own = false ) {
		$wait       = self::wait();
		self::$owed = $wait;
		if ( self::$free ) {
			self::$free = true === self::$free;
			return true;
		}
		if ( $own || $wait <= 0 ) {
			return true;
		}
		$has = GuardNgin_Htaccess::cap( GuardNgin_Job::cap( GuardNgin_Job::left() ) ) - min( $want, self::need() );
		$has = self::is_long() ? min( $has, self::HOLD ) : $has;
		if ( $wait > $has && self::kept()['cut'] ) {
			self::$silent = true;
			return false;
		}
		$wait = max( 0, min( $wait, $has ) );
		$wait > 0 && GuardNgin_Rules::pause( $wait );
		self::$slept += $wait;
		self::$owed  -= $wait;
		return true;
	}

	/**
	 * lane gentle: microtime() without the rests of this request. For whoever measures how long a page or a check takes.
	 *
	 * @return float
	 */
	public static function clock() {
		return microtime( true ) - self::$slept;
	}

	/**
	 * lane gentle: a change comes now. Its first question must not wait, so the rest is taken before it, as far as this request has the time.
	 */
	public static function ready() {
		self::rest();
		self::$free = self::$free ? self::$free : 1;
	}

	/**
	 * lane gentle: a change and its proof that must be in one request. Nobody may wait in the middle of it: its rests come together, after it.
	 *
	 * @param callable $do Work.
	 * @return mixed What it gives back.
	 */
	public static function together( $do ) {
		$was        = self::$free;
		self::$free = true;
		try {
			return $do();
		} finally {
			self::$free = $was;
		}
	}

	/**
	 * join 1517: an update has closed the website, or it is open again. Nobody rests while it is closed: there are no visitors who need the
	 * place, and each second of it counts. All of the rests come after it.
	 *
	 * @param bool $is Is it closed now?
	 */
	public static function closed( $is ) {
		self::$free = (bool) $is;
		if ( ! $is && self::wait() > self::AFTER ) {
			self::keep( array( 'until' => GuardNgin_Htaccess::now() + self::AFTER, 'long' => self::AFTER ) + self::kept() );
		}
	}

	/**
	 * lane gentle: a new request begins with the rest that the one before has left. Before its clock starts, or its first step has no time.
	 *
	 * @return bool False = the rest is a long one. This request does nothing and holds no place: the page of a person asks again in 3 seconds,
	 *              and the timer calls the next request.
	 */
	public static function settle() {
		self::$felt = null;
		self::$free = false;
		self::$owed = 0;
		self::$rest = GuardNgin_Site::readonly() ? self::$rest : null; // The command line makes many of them in one process.
		if ( self::is_long() ) {
			return false;
		}
		self::wait() > 0 && GuardNgin_Rules::pause( self::wait() );
		return true;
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
}
