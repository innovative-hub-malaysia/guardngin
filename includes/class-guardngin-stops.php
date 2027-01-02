<?php
/**
 * What kills the round again and again is left out for some time, and everything else goes on.
 *
 * A round works in many short requests. When PHP stops in one of them, the next one begins at the same place, and PHP stops there again:
 * a round stood still for two nights like that, and nothing of GuardNgin happened. So the round writes down where it is before it begins
 * there. A note that is still there in the next request says that PHP stopped in it. Three times at the same place, and the place is left
 * out for a day. When it happens again after that, for a week, and our team gets a calm point.
 *
 * Nothing is left out for ever: after its day a place has three tries again, and another version of GuardNgin begins with no count.
 *
 * The steps of a check have a count of their own, see GuardNgin_Job::$tries.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-errors-known.php';

/**
 * Class GuardNgin_Stops
 */
class GuardNgin_Stops {

	/** Option: version, at = where a request is now, said = why it stopped there, all = place => see died(). */
	const OPTION = 'guardngin_stops';

	/** Point for our team, and name of the lines in History. */
	const ID = 'errors-stopped';

	/** So many stops in a row at one place. */
	const MOST = 3;

	/** A round does not begin at the same minute each night, so "a day" ends some hours earlier. */
	const EARLY = 4 * HOUR_IN_SECONDS;

	/** Never out for a week: without the end of a round nobody hears of a new problem, and without the start of the repairs none of them comes. */
	const SHORT = array( 'end', 'repairs' );

	/** A place that nobody has come to for so long is forgotten. */
	const OLD = 30 * DAY_IN_SECONDS;

	/**
	 * Places that are no repair and no check, as a person reads them. A repair is "fix:" and its name, a check "check:" and its part.
	 */
	const PLACES = array(
		'memory'  => 'The look at the memory before the check',
		'goes'    => 'The look for plugins that are not needed any more',
		'repairs' => 'The start of the repairs',
		'pages'   => 'Emptying the page cache after the repairs',
		'back'    => 'Taking back a repair that stood still',
		'end'     => 'The end of the check',
	);

	/** Is this request at work for a round? Then places are written down. @var bool */
	private static $on = false;

	/** Where it is. @var string */
	private static $at = '';

	/** Did it end with an error that could be caught? @var bool */
	public static $broke = false;

	/** Room in the memory that is given back when PHP stops because it is full. @var string|null */
	private static $room = null;

	/**
	 * The notes, without what an older version or a tool has left.
	 *
	 * @param bool $fresh From the database itself: another request can have written it.
	 * @return array See OPTION.
	 */
	private static function state( $fresh = false ) {
		$is = $fresh ? GuardNgin_Lock::fresh( self::OPTION, array() ) : get_option( self::OPTION, array() );
		$is = is_array( $is ) && isset( $is['version'] ) && GUARDNGIN_VERSION === $is['version'] ? $is : array();
		$is = array_intersect_key( $is, array( 'at' => 1, 'said' => 1, 'all' => 1 ) ) + array( 'at' => '', 'said' => '', 'all' => array() );
		$all = array();
		foreach ( is_array( $is['all'] ) ? $is['all'] : array() as $place => $e ) {
			if ( is_array( $e ) ) {
				$all[ $place ] = array_intersect_key( $e, self::blank() ) + self::blank();
			}
		}
		return array( 'version' => GUARDNGIN_VERSION, 'at' => (string) $is['at'], 'said' => (string) $is['said'], 'all' => $all );
	}

	/**
	 * Nothing is known of a place.
	 *
	 * @return array n = stops in a row, times = how often it was left out, until, time = of the last stop, sum = all stops, error, sign = place in
	 *               the check.
	 */
	private static function blank() {
		return array( 'n' => 0, 'times' => 0, 'until' => 0, 'time' => 0, 'sum' => 0, 'error' => '', 'sign' => '' );
	}

	/**
	 * Keep them.
	 *
	 * @param array $s See state().
	 */
	private static function save( $s ) {
		if ( ! GuardNgin_Site::readonly() ) {
			$s['at'] || $s['all'] ? update_option( self::OPTION, $s, false ) : delete_option( self::OPTION );
		}
	}

	/**
	 * A request begins to work for a round. The caller has the lock, so no other one is at work: a note that is still there is from one that
	 * was stopped.
	 */
	public static function begin() {
		if ( self::$on || GuardNgin_Site::readonly() ) {
			return;
		}
		self::$broke = false;
		self::$at    = '';
		$s           = self::state( true );
		if ( '' !== $s['at'] ) {
			self::died( $s['at'], $s['said'] );
		}
		if ( null === self::$room ) {
			register_shutdown_function( array( __CLASS__, 'stopped' ) );
		}
		self::$room = str_repeat( 'x', 256 * KB_IN_BYTES );
		self::$on   = true;
	}

	/** This request came to its end, or to a place where it can rest. */
	public static function end() {
		if ( self::$on ) {
			self::at( '' );
			self::$on = false;
		}
	}

	/**
	 * The round is here now, so the place before is over and was good.
	 *
	 * @param string $place Place. Empty = nowhere.
	 */
	public static function at( $place ) {
		if ( ! self::$on || $place === self::$at ) {
			return;
		}
		$s = self::state( true );
		unset( $s['all'][ self::$at ] );
		self::$at  = $place;
		$s['at']   = $place;
		$s['said'] = '';
		self::save( $s );
	}

	/**
	 * A person did this repair, and it worked.
	 *
	 * @param string $place Place.
	 */
	public static function good( $place ) {
		if ( isset( self::state()['all'][ $place ] ) ) {
			$s = self::state( true );
			unset( $s['all'][ $place ] );
			self::save( $s );
		}
	}

	/**
	 * A person starts this repair, so it has its tries again. A change over several requests needs the start of the repairs for that too.
	 *
	 * @param string $place Place.
	 */
	public static function again( $place ) {
		if ( self::out( $place ) || self::out( 'repairs' ) ) {
			$s = self::state( true );
			foreach ( array( $place, 'repairs' ) as $name ) {
				if ( isset( $s['all'][ $name ] ) ) {
					$s['all'][ $name ]['until'] = 0;
				}
			}
			self::save( $s );
		}
	}

	/**
	 * The work of a round ended with an error that nobody has caught before.
	 *
	 * @param Throwable $e Error.
	 */
	public static function caught( $e ) {
		if ( ! self::$on ) {
			return;
		}
		$place       = self::$at;
		self::$on    = false;
		self::$at    = '';
		self::$broke = true;
		self::died( $place, self::words( 'Uncaught ' . get_class( $e ) . ': ' . $e->getMessage(), $e->getFile(), $e->getLine() ) );
	}

	/** PHP ends. In the middle of a place only an error does that: then it is kept for the next request. */
	public static function stopped() {
		self::$room = '';
		$e          = self::$on && '' !== self::$at && function_exists( 'error_get_last' ) ? error_get_last() : null;
		if ( ! $e || ! in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
			return;
		}
		$s = self::state( true );
		if ( $s['at'] === self::$at ) {
			$s['said'] = self::words( $e['message'], $e['file'], $e['line'] );
			self::save( $s );
		}
	}

	/**
	 * First line of an error, without data of a person, and without folders of the server: only a file of GuardNgin has its path.
	 *
	 * @param string $text Message of PHP.
	 * @param string $file File.
	 * @param int    $line Line.
	 * @return string
	 */
	private static function words( $text, $file, $line ) {
		$own  = wp_normalize_path( GUARDNGIN_DIR );
		$file = wp_normalize_path( $file );
		$text = trim( strtok( (string) $text, "\r\n" ) );
		// A class without a name has its file behind it, and PHP writes the file behind the message too.
		$text = (string) preg_replace( '~@anonymous\x00?[^\s:]*~', '', $text );
		$text = (string) preg_replace( '~ in (?:[a-z]:)?[\\\\/].*:\d+$~i', '', $text );
		// A name that somebody else gave to a class can have a path in it, and a message any text.
		$text = class_exists( 'GuardNgin_Errors_Known', false ) ? GuardNgin_Errors_Known::mask( $text ) : 'PHP stopped with an error';
		$text = (string) preg_replace( '~(?:wp-content|wp-includes|wp-admin|\.\.\.)/(?:[^\s:"\'()<>]+/)?([^/\s:"\'()<>]+)~i', '$1', $text );
		$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 200 ) : substr( $text, 0, 200 );
		return rtrim( $text, '. ' ) . ', in ' . ( 0 === strpos( $file, $own ) ? substr( $file, strlen( $own ) ) : basename( $file ) ) . ', line ' . (int) $line;
	}

	/**
	 * PHP stopped here.
	 *
	 * @param string $place Place.
	 * @param string $error Why, in words. Empty = nobody knows it.
	 */
	private static function died( $place, $error ) {
		$s         = self::state( true );
		$s['at']   = '';
		$s['said'] = '';
		foreach ( $s['all'] as $name => $e ) {
			if ( max( $e['time'], $e['until'] ) < time() - self::OLD ) {
				unset( $s['all'][ $name ] );
			}
		}
		if ( '' === $place ) {
			self::save( $s );
			return;
		}
		$e    = isset( $s['all'][ $place ] ) ? $s['all'][ $place ] : self::blank();
		$sign = '';
		if ( 0 === strpos( $place, 'check:' ) ) {
			// A step that stops has its own count, and then the next step comes. Only when nothing moves, the part itself is the reason.
			$job  = GuardNgin_Job::load( substr( $place, 6 ) );
			$sign = $job->step . '-' . $job->tries . '-' . $job->slices;
		}
		$e['n']     = $sign === $e['sign'] ? $e['n'] + 1 : 1;
		$e['sign']  = $sign;
		$e['time']  = time();
		$e['sum']  += 1;
		$e['error'] = '' === $error ? $e['error'] : $error;
		$out        = $e['n'] >= self::MOST;
		$week       = $e['times'] > 0 && ! in_array( $place, self::SHORT, true ); // It was left out for a day before.
		if ( $out ) {
			$e['n']     = 0;
			$e['times'] += 1;
			$e['until'] = time() + ( $week ? WEEK_IN_SECONDS : DAY_IN_SECONDS ) - self::EARLY;
		}
		$s['all'][ $place ] = $e;
		self::save( $s );
		if ( ! $out ) {
			return;
		}
		GuardNgin_Events::add( 'guard', self::ID, 'info', 'PHP stopped ' . self::MOST . ' times at the same place of the check, so GuardNgin leaves it out for a ' . ( $week ? 'week' : 'day' ) . '. Everything else goes on.', array( 'what' => self::line( $place, $e ) ) );
		foreach ( self::points() as $i ) {
			GuardNgin_Results::replace( 'errors', $i + array( 'step' => 'timer' ), true ); // The check of this part came before the repairs.
		}
	}

	/**
	 * Is this place left out now?
	 *
	 * @param string $place Place.
	 * @return int Until when. 0 = no, also with a day that GuardNgin never writes: nobody can switch a check off in the database.
	 */
	public static function out( $place ) {
		$all   = self::state()['all'];
		$until = isset( $all[ $place ] ) ? $all[ $place ]['until'] : 0;
		return $until > time() && $until <= time() + WEEK_IN_SECONDS ? $until : 0;
	}

	/**
	 * Do a work before the round, when it is not left out. The caller says end() after that.
	 *
	 * @param string   $place Place.
	 * @param callable $do    Work.
	 * @param mixed    $else  What counts when it is left out, or when it ended with an error.
	 * @return mixed
	 */
	public static function guard( $place, $do, $else ) {
		self::begin();
		if ( self::out( $place ) ) {
			return $else;
		}
		self::at( $place );
		try {
			return call_user_func( $do );
		} catch ( Throwable $e ) {
			self::caught( $e );
			return $else;
		}
	}

	// ---------------------------------------------------------------- What a person reads.

	/**
	 * Why does a repair not come now, although GuardNgin does it by itself?
	 *
	 * @param string $fix Fix.
	 * @return string A sentence. Empty = it comes.
	 */
	public static function why( $fix ) {
		$until = self::out( 'fix:' . $fix );
		return $until ? 'PHP stopped again and again in this repair, so GuardNgin leaves it out until ' . wp_date( 'j F Y', $until ) . ' and then tries it again. Everything else goes on.' : self::rests();
	}

	/**
	 * Do all repairs rest, because the round does not come to them or does not go on?
	 *
	 * @return string A sentence. Empty = no.
	 */
	public static function rests() {
		$until = self::out( 'repairs' );
		if ( $until ) {
			return 'PHP stopped again and again when GuardNgin began its repairs, so they wait until ' . wp_date( 'j F Y', $until ) . '. The checks go on.';
		}
		$round = get_option( GuardNgin_Results::ROUND );
		$began = is_array( $round ) && ! empty( $round['started'] ) ? (int) $round['started'] : 0;
		if ( $began > time() - GuardNgin_Schedule::HALTED ) {
			return ''; // It has just begun.
		}
		// A new round can take the place of one that stands still. So the last one that came to its end counts.
		$last = 0;
		foreach ( GuardNgin_Runner::history() as $h ) {
			$last = ! empty( $h['kind'] ) && isset( $h['time'] ) ? max( $last, (int) $h['time'] ) : $last;
		}
		$last = $last ? $last : $began;
		return $last && $last < time() - DAY_IN_SECONDS - GuardNgin_Schedule::HALTED ? 'The check of the night has not come to its end since ' . wp_date( 'j F Y', $last ) . ', so this waits.' : '';
	}

	/**
	 * Does a change with a timer of its own stand still?
	 *
	 * @param array $i Point with at_work: true, or the time when the change began.
	 * @return bool
	 */
	public static function is_still( $i ) {
		return ! empty( $i['at_work'] ) && true !== $i['at_work'] && (int) $i['at_work'] < time() - DAY_IN_SECONDS;
	}

	/**
	 * Point for our team: what was left out more than once.
	 *
	 * @return array No item, or one.
	 */
	public static function points() {
		$list = array();
		foreach ( self::state()['all'] as $place => $e ) {
			if ( $e['times'] > 1 ) {
				$list[] = self::line( $place, $e );
			}
		}
		// It goes when the place was good, or after an update.
		return $list ? array( GuardNgin_Tools::item( 'errors-stopped', 'info', 'PHP stops again and again in the work of GuardNgin: ' . count( $list ), implode( ' ', $list ) . ' Everything else goes on. An update of GuardNgin tries it again at once.' ) + array( 'who' => 'team', 'waits' => true ) ) : array();
	}

	/**
	 * One place in words.
	 *
	 * @param string $place Place.
	 * @param array  $e     See blank().
	 * @return string
	 */
	private static function line( $place, $e ) {
		if ( 0 === strpos( $place, 'fix:' ) ) {
			$id   = substr( $place, 4 );
			$all  = GuardNgin_Fixes::all();
			$name = 'The repair "' . ( isset( $all[ $id ]['title'] ) ? $all[ $id ]['title'] : $id ) . '"';
		} elseif ( 0 === strpos( $place, 'check:' ) ) {
			$id   = explode( ':', substr( $place, 6 ) )[0];
			$all  = GuardNgin_Results::modules();
			$name = 'The check "' . ( isset( $all[ $id ] ) ? $all[ $id ] : $id ) . '"';
		} else {
			$name = isset( self::PLACES[ $place ] ) ? self::PLACES[ $place ] : 'A part of the check';
		}
		return $name . ': PHP stopped ' . $e['sum'] . ' times, last on ' . wp_date( 'j F Y, H:i', $e['time'] ) . '. ' . ( '' === $e['error'] ? 'PHP did not say why: often the time or the memory of the server was over.' : 'The error: ' . $e['error'] . '.' ) . ( $e['until'] > time() ? ' Next try: ' . wp_date( 'j F Y', $e['until'] ) . '.' : '' );
	}
}
