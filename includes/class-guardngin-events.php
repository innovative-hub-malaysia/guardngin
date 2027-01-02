<?php
/**
 * What happened on this website: new problem, problem gone, fix done, update, new administrator. No emails.
 *
 * One list for the History tab, WP-CLI and the later portal. Loaded on every request, because an event can happen
 * anywhere, such as at a login. The list itself is only read when somebody needs it.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Events
 */
class GuardNgin_Events {

	const OPTION = 'guardngin_events';

	/** How many of each kind of news, and for how long. Counted apart: a flood of logins cannot push out a hack. */
	const MAX  = array( 'urgent' => 200, 'todo' => 200, 'info' => 300 );
	const DAYS = 90;

	/** lane activity: what was repaired or changed stays longer than what a check said. */
	const MAX_CHANGES  = array( 'urgent' => 200, 'todo' => 200, 'info' => 500 );
	const DAYS_CHANGES = 365;

	/** The changes together, in bytes: the database reads and writes all events as one piece. The oldest changes go, never a point. */
	const BYTES = 819200;

	/** Longest title, and largest data of one event in bytes. */
	const TITLE = 200;
	const DATA  = 2048;

	/** Check ids that cannot wait: signs of a hack, or the website does not work. Another number in the title is news too. */
	const URGENT = array(
		'security-hidden-admin',
		'security-admins',
		'security-home-page',
		'files-uploads-php',
		'files-core-changed',
		'house-files-false',
		'security-odd-content',
		'hacked-google',
		'hacked-spam',
		'hacked-changed',
		'maillog-login',
		'vault-unsent',
		'vault-past',
		// lane quiet: visitors get an error page now, see GuardNgin_Over.
		'errors-php-now',
		// Events of GuardNgin_Watch. watch-confirm is not one of them: that is only something to do.
		'watch-admin-new',
		'watch-admin-double',
		'watch-security-off',
		'watch-address',
		'watch-approved',
		'watch-picture',
		// lane redirect: a redirect to another website that nobody confirmed.
		'redirect-other',
	);

	const TYPES = array( 'problem', 'solved', 'fix', 'update', 'user', 'plugin', 'file', 'login', 'guard' );

	/**
	 * Reasons of the pieces of own work that run now, the inner one last. Private, and only in this request: nothing from
	 * outside can switch it on.
	 *
	 * @var array
	 */
	private static $own = array();

	/**
	 * Do a piece of GuardNgin's own work: a fix, an undo, a form test, its update. What changes meanwhile is no alarm.
	 *
	 * @param callable $do  Work.
	 * @param string   $why Reason, for the event.
	 * @return mixed What the work gives back. An error of it goes on to the caller.
	 */
	public static function own( callable $do, string $why ) {
		$before = self::$own;
		// "exit" in the work skips "finally", and then the end of the request would still count as own work.
		add_action( 'shutdown', array( __CLASS__, 'own_ends' ), PHP_INT_MIN );
		self::$own[] = $why;
		try {
			return $do();
		} finally {
			self::$own = $before;
		}
	}

	/** Nothing is own work any more. */
	public static function own_ends() {
		self::$own = array();
	}

	/**
	 * Is GuardNgin itself at work at this moment?
	 *
	 * @return bool
	 */
	public static function is_own(): bool {
		return (bool) self::$own;
	}

	/**
	 * Why is it at work?
	 *
	 * @return string Empty when it is not.
	 */
	public static function own_reason(): string {
		return self::$own ? (string) end( self::$own ) : '';
	}

	/**
	 * Write one event down.
	 *
	 * @param string $type   One of TYPES.
	 * @param string $id     What it is about: id of the check, name of the fix, plugin, user.
	 * @param string $status urgent, todo or info.
	 * @param string $title  Short plain sentence. Never a name, an email address or a path: those belong in $data.
	 * @param array  $data   More about it. Too much is left out.
	 */
	public static function add( string $type, string $id, string $status, string $title, array $data = array() ) {
		if ( ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) || GuardNgin_Quiet::over() ) {
			return;
		}
		GuardNgin_Quiet::run(
			static function () use ( $type, $id, $status, $title, $data ) {
				self::write( $type, $id, $status, $title, $data );
			}
		);
	}

	/**
	 * See add().
	 *
	 * @param string $type   One of TYPES.
	 * @param string $id     What it is about.
	 * @param string $status urgent, todo or info.
	 * @param string $title  Short plain sentence.
	 * @param array  $data   More about it.
	 */
	private static function write( $type, $id, $status, $title, $data ) {
		$size   = strlen( (string) wp_json_encode( $data ) );
		// Found by a check: whoever is logged in at that moment did not do it.
		$found  = in_array( $type, array( 'problem', 'solved' ), true ) || ( isset( $data['found'] ) && 'check' === $data['found'] );
		$list   = self::fresh();
		$list[] = array(
			'time'   => time(),
			'type'   => in_array( $type, self::TYPES, true ) ? $type : 'guard',
			'id'     => substr( $id, 0, 100 ),
			'status' => isset( self::MAX[ $status ] ) ? $status : 'info',
			'title'  => self::cut( wp_strip_all_tags( $title ) ),
			'user'   => $found ? '' : self::who(),
			'data'   => $size > self::DATA ? array( 'too_long' => $size ) : $data,
		);
		update_option( self::OPTION, self::keep( $list ), false );
	}

	/**
	 * Events, newest first.
	 *
	 * @param int $since Only from this time on.
	 * @param int $limit How many at most. 0 = all of them.
	 * @return array Each with time, type, id, status, title, user, data.
	 */
	public static function all( int $since = 0, int $limit = 200 ) {
		$list = get_option( self::OPTION, array() );
		$out  = array();
		foreach ( array_reverse( is_array( $list ) ? $list : array() ) as $one ) {
			if ( $one['time'] >= max( $since, self::from( $one ) ) && ( $limit <= 0 || count( $out ) < $limit ) ) {
				$out[] = $one;
			}
		}
		return $out;
	}

	/**
	 * Is this line there already? For work that is done again after PHP was killed.
	 *
	 * @param string $type  One of TYPES.
	 * @param string $id    What it is about.
	 * @param string $title Sentence, as for add().
	 * @param int    $since Only from this time on.
	 * @return bool
	 */
	public static function has( string $type, string $id, string $title, int $since ) {
		$title = self::cut( wp_strip_all_tags( $title ) );
		foreach ( self::fresh() as $one ) {
			if ( $one['time'] >= $since && $type === $one['type'] && $id === $one['id'] && $title === $one['title'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One or two words for a person.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	public static function words( $event ) {
		$words = array( 'problem' => 'New', 'solved' => 'Solved', 'fix' => 'Fix', 'update' => 'Update', 'user' => 'User', 'plugin' => 'Plugin', 'file' => 'File', 'login' => 'Login', 'guard' => 'GuardNgin' );
		return ( 'urgent' === $event['status'] ? 'Urgent. ' : '' ) . $words[ $event['type'] ];
	}

	/**
	 * The names and values of an event, for a person who reads History. The title has none of them.
	 *
	 * @param array $event Event.
	 * @return string Not escaped. Empty when the title says all.
	 */
	public static function more( $event ) {
		$d   = is_array( $event['data'] ) ? $event['data'] : array();
		$d  += isset( $d['old'], $d['new'] ) ? array( 'from' => $d['old'], 'to' => $d['new'] ) : array(); // An address that was changed in the editor.
		$get = static function ( $key ) use ( $d ) {
			return isset( $d[ $key ] ) && is_scalar( $d[ $key ] ) ? (string) $d[ $key ] : '';
		};
		if ( 'update' === $event['type'] ) {
			// The versions are in the title.
			return $get( 'why' );
		}
		if ( 'fix' === $event['type'] ) {
			return $get( 'message' );
		}
		$out = array( $get( 'login' ), '' !== $get( 'name' ) ? $get( 'name' ) : $get( 'plugin' ), '' !== $get( 'from' ) . $get( 'to' ) ? $get( 'from' ) . ' > ' . $get( 'to' ) : '' );
		if ( isset( $event['id'] ) && 'ignored-gone' === $event['id'] && preg_match( '~^[a-z0-9-]+$~D', $get( 'what' ) ) ) {
			return ''; // lane 156: until 1.5.10 the name of the point was here, and nobody outside knows it.
		}
		$out[] = isset( $d['what'] ) ? ( is_array( $d['what'] ) ? implode( ', ', array_filter( $d['what'], 'is_scalar' ) ) : $get( 'what' ) ) : '';
		return implode( ', ', array_filter( $out, 'strlen' ) );
	}

	/**
	 * Drop what is too old, and the oldest of a status that has too many.
	 *
	 * @param array $list Events, oldest first.
	 * @return array
	 */
	private static function keep( $list ) {
		$n    = array();
		$out  = array();
		$size = 0;
		foreach ( array_reverse( $list ) as $one ) {
			$max = self::is_point( $one ) ? self::MAX : self::MAX_CHANGES;
			$key = ( self::is_point( $one ) ? 'point ' : 'change ' ) . $one['status'];
			$n  += array( $key => 0 );
			if ( $one['time'] >= self::from( $one ) && ++$n[ $key ] <= $max[ $one['status'] ] ) {
				$size += self::is_point( $one ) ? 0 : strlen( serialize( $one ) ) + 10; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- as the database has it.
				if ( self::is_point( $one ) || $size <= self::BYTES ) {
					$out[] = $one;
				}
			}
		}
		return array_reverse( $out );
	}

	/**
	 * lane activity: does this event say what a check found, or what is solved?
	 *
	 * @param array $one Event.
	 * @return bool
	 */
	private static function is_point( $one ) {
		return in_array( $one['type'], array( 'problem', 'solved' ), true );
	}

	/**
	 * lane activity: an event like this one is kept from this time on.
	 *
	 * @param array $one Event.
	 * @return int
	 */
	private static function from( $one ) {
		return time() - ( self::is_point( $one ) ? self::DAYS : self::DAYS_CHANGES ) * DAY_IN_SECONDS;
	}

	/**
	 * The list as it is in the database now: another request may have added something.
	 *
	 * @return array
	 */
	private static function fresh() {
		$list = GuardNgin_Quiet::load( 'lock' ) ? GuardNgin_Lock::fresh( self::OPTION, array() ) : get_option( self::OPTION, array() );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Login name of the person who does this. Empty for the timer, a visitor, and before WordPress knows it.
	 *
	 * @return string
	 */
	private static function who() {
		return function_exists( 'wp_get_current_user' ) && is_user_logged_in() ? (string) wp_get_current_user()->user_login : '';
	}

	/**
	 * Cut a long title, never in the middle of a letter. History compares with it (lane 156). An email address or a whole path that is still in it goes out.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function cut( $text ) {
		$text = (string) preg_replace( array( '~[^\s<>"\'()]+@[a-z0-9.-]+\.[a-z]{2,}~i', '~(?<![\w.:/])(?:[a-z]:)?(?:[\\\\/][\w.-]+){2,}[\\\\/]?~i' ), array( '(email)', '(path)' ), $text );
		return strlen( $text ) > self::TITLE ? (string) preg_replace( '~[\xC0-\xFF]?[\x80-\xBF]*$~', '', substr( $text, 0, self::TITLE ) ) . '...' : $text;
	}
}
