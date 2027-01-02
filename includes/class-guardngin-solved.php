<?php
/**
 * When is a point solved, and did GuardNgin do it?
 *
 * Not solved yet: GuardNgin has changed something for it, and the test of that is not over. Not solved at all: the change was taken back, and
 * the point is only information now. Such a point waits in the line of the round (held), so that the next round still knows it.
 *
 * Who: each repair writes down for which points it was. What no repair of GuardNgin did was done by somebody else, or it went by itself.
 * Nobody knows more than that, so no name is said.
 *
 * It only reads.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-clock.php';

/**
 * Class GuardNgin_Solved
 */
class GuardNgin_Solved {

	/** A repair of GuardNgin solved it. Also an id for other programs. */
	const OWN = 'guardngin';

	/** Everything else. Also an id for other programs. */
	const OTHER = 'other';

	/** PHP keeps the values of .user.ini for some minutes, also after the file is as before. So good news right after that is none. */
	const SLOW = array( 'raise-values', 'more-memory' );

	/** So long a point waits for a check that looks at it again after a good repair. */
	const DAYS = 7;

	/** Buttons with which a person decides or answers something. They repair nothing. */
	const SAID = '~^(?:goes-keep-|known-admin$|managewp-keep$|email-spam$|email-nothing$)~';

	/** Points with the names of several plugins or themes. GuardNgin deletes one after the other, and each has a point of its own then. */
	const LISTS = array( 'updates-inactive' => 'plugin', 'updates-not-needed' => 'plugin', 'updates-extra-themes' => 'theme' );

	/**
	 * For which points is this fix? As the last check has written them down.
	 *
	 * @param string $fix Fix.
	 * @return array Ids.
	 */
	public static function points( $fix ) {
		$out  = array();
		$slug = GuardNgin_Clean_List::slug( $fix );
		$unit = '' !== $slug && GuardNgin_Goes::here( $slug ) ? GuardNgin_Goes::unit( $slug ) : null;
		if ( $unit ) {
			$out = array_fill_keys( array_keys( self::LISTS, $unit['kind'], true ), true );
		}
		foreach ( GuardNgin_Results::whole( get_option( GuardNgin_Results::RESULTS, array() ) ) as $r ) {
			foreach ( isset( $r['items'] ) ? $r['items'] : array() as $i ) {
				if ( $fix === $i['fix'] || ( $unit && isset( $i['fixes'] ) && in_array( GuardNgin_Goes::FIX . $slug, (array) $i['fixes'], true ) ) ) {
					$out[ $i['id'] ] = true;
				}
			}
		}
		return array_map( 'strval', array_keys( $out ) );
	}

	/**
	 * How far is a repair?
	 *
	 * @param array $line Line of the log.
	 * @return string tests = not over, good, back = it did not work or was taken back, empty = it did nothing.
	 */
	private static function state( $line ) {
		$fix = $line['fix'];
		if ( $line['undone'] ) {
			return 'back';
		}
		if ( isset( $line['open'] ) || GuardNgin_Steps::going( false ) === $fix || ( GuardNgin_Backup_New::FIX === $fix && GuardNgin_Backup_New::runs() ) ) {
			return 'tests';
		}
		if ( empty( $line['half'] ) && '' !== GuardNgin_Fixes::unfinished( $line ) ) {
			return 'tests'; // A clean-up, or the import of old enquiries: a timer goes on with it.
		}
		if ( ! empty( $line['none'] ) || preg_match( self::SAID, $fix ) || GuardNgin_Clean_Moved::MEANT === $fix ) {
			return '';
		}
		return $line['ok'] ? 'good' : 'back';
	}

	/**
	 * The newest repair for a point.
	 *
	 * @param string $id Point.
	 * @return array Line of the log, empty = none.
	 */
	private static function newest( $id ) {
		foreach ( array_reverse( GuardNgin_Fix_Log::log() ) as $line ) {
			if ( isset( $line['points'] ) && in_array( $id, $line['points'], true ) && '' !== self::state( $line ) ) {
				return $line;
			}
		}
		return array();
	}

	/**
	 * When did this line come to its end?
	 *
	 * @param array $line Line of the log.
	 * @return int
	 */
	private static function over( $line ) {
		return (int) ( isset( $line['over'] ) ? $line['over'] : $line['time'] );
	}

	/**
	 * Is a repair of this point not tested to the end?
	 *
	 * @param string $id Point.
	 * @return bool
	 */
	public static function tests( $id ) {
		$going = GuardNgin_Steps::going( false ); // This is asked for each point of a page, so it costs one question to the database at most.
		if ( '' === $going && ! get_option( GuardNgin_Clock::FIX_OPEN ) ) {
			return false;
		}
		foreach ( GuardNgin_Fix_Log::log() as $line ) {
			if ( isset( $line['points'] ) && ! $line['undone'] && in_array( $id, $line['points'], true ) && ( isset( $line['open'] ) || $going === $line['fix'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Which of these points are no problem now, and not solved either?
	 *
	 * @param array $gone Id => title: no problem any more.
	 * @param array $held The ones that waited already, id => title.
	 * @return array Id => title.
	 */
	public static function held( $gone, $held = array() ) {
		$items = array();
		foreach ( $gone ? GuardNgin_Results::results() : array() as $r ) {
			$items += array_column( $r['items'], null, 'id' );
		}
		$goes = array(); // What GuardNgin still has to delete.
		foreach ( $items as $id => $i ) {
			if ( 0 === strpos( $id, GuardNgin_Goes::ID ) && 'ok' !== $i['status'] && ! in_array( $id, array( GuardNgin_Goes::ID . 'backup', GuardNgin_Goes::ID . 'weekly' ), true ) ) {
				$rest   = substr( $id, strlen( GuardNgin_Goes::ID ) );
				// join 1517: one that stays has a point with its own name, such as "theme-old-look". It says nothing about the other kind.
				$goes[] = 'themes' === $rest || 0 === strpos( $rest, 'theme-' ) ? 'theme' : ( in_array( $rest, GuardNgin_Goes::GROUPS, true ) || 0 === strpos( $rest, 'plugin-' ) ? 'plugin' : '' );
			}
		}
		$out = array();
		foreach ( $gone as $id => $title ) {
			$kind = isset( self::LISTS[ $id ] ) ? self::LISTS[ $id ] : '';
			if ( ( $kind && array_intersect( $goes, array( $kind, '' ) ) ) || self::waits( (string) $id, $title, isset( $items[ $id ] ) ? $items[ $id ] : array(), isset( $held[ $id ] ) ) ) {
				$out[ $id ] = $title;
			}
		}
		return $out;
	}

	/**
	 * Is it too early to say that this point is solved, or is it wrong?
	 *
	 * @param string $id    Point.
	 * @param string $title Its title as a problem.
	 * @param array  $item  How it is now, empty = no check says it any more.
	 * @param bool   $held  Did it wait already?
	 * @return bool
	 */
	public static function waits( $id, $title, $item, $held = false ) {
		if ( 0 === strpos( $id, 'updates-' ) && (int) GuardNgin_Lock::fresh( 'auto_updater.lock', 0 ) > time() - HOUR_IN_SECONDS ) {
			return true; // WordPress updates something now. It opens the website after that, and takes the new version back when it has an error.
		}
		GuardNgin_Steps::going(); // Fresh once, and state() reads that.
		$line = self::newest( $id );
		$is   = $line ? self::state( $line ) : '';
		if ( 'tests' === $is ) {
			return true;
		}
		if ( $item && in_array( $item['status'], array( 'info', 'tip' ), true ) ) {
			if ( 'good' === $is ) {
				// The same words: the next check looks at it again. After some days it just stays as information, and nobody waits for it.
				return $title === $item['title'] && self::over( $line ) > max( self::since( $id ), time() - self::DAYS * DAY_IN_SECONDS );
			}
			// Without its line only one that was taken back still waits. It has other words now, so it would be called solved.
			return 'back' === $is || ( $held && $title !== $item['title'] );
		}
		return 'back' === $is && in_array( $line['fix'], self::SLOW, true ) && self::over( $line ) > time() - HOUR_IN_SECONDS;
	}

	/**
	 * When was this point a problem for the last time? A repair before that did not help.
	 *
	 * @param string $id Point.
	 * @return int 0 = nobody knows.
	 */
	private static function since( $id ) {
		$time = 0;
		foreach ( GuardNgin_Runner::history() as $r ) {
			// late: the repair was there, and no check has looked at the point after it.
			if ( isset( $r['problems'][ $id ] ) && ! in_array( $id, isset( $r['late'] ) ? $r['late'] : array(), true ) ) {
				$time = (int) $r['time'];
			}
		}
		foreach ( GuardNgin_Events::all( $time, 0 ) as $e ) {
			if ( 'problem' === $e['type'] && $id === $e['id'] ) {
				return max( $time, (int) $e['time'] );
			}
		}
		return $time;
	}

	/**
	 * Problems of now that are repaired already, as far as GuardNgin knows: their check had no time after that.
	 *
	 * @param array $problems Id => item.
	 * @return array Ids.
	 */
	public static function late( $problems ) {
		$out = array();
		foreach ( $problems as $id => $i ) {
			$line = self::newest( (string) $id );
			if ( $line && ! empty( $i['time'] ) && $i['time'] < self::over( $line ) && 'good' === self::state( $line ) ) {
				$out[] = (string) $id;
			}
		}
		return $out;
	}

	/**
	 * Who solved this point?
	 *
	 * @param string $id Point.
	 * @return string OWN, OTHER, or empty = nobody can say it.
	 */
	public static function by( $id ) {
		$since = self::since( $id );
		$maybe = false;
		foreach ( isset( self::LISTS[ $id ] ) ? GuardNgin_Events::all( $since, 0 ) : array() as $e ) {
			if ( 'watch-plugin-deleted' === $e['id'] && empty( $e['data']['own'] ) ) {
				return self::OTHER; // At least one of them was deleted by somebody else.
			}
		}
		foreach ( GuardNgin_Fix_Log::log() as $line ) {
			if ( self::over( $line ) <= $since || 'good' !== self::state( $line ) ) {
				continue;
			}
			if ( isset( $line['points'] ) && in_array( $id, $line['points'], true ) ) {
				return self::OWN;
			}
			// A line of an older version does not say for which points it was. And with more memory some errors do not come back.
			$maybe = $maybe || ! isset( $line['points'] ) || ( 0 === strpos( $id, 'errors-' ) && in_array( $line['fix'], GuardNgin_Breaks::FIRST, true ) );
		}
		foreach ( 'updates-itself' === $id ? GuardNgin_Events::all( $since, 0 ) : array() as $e ) {
			if ( 'update' === $e['type'] && 'plugin:' . GUARDNGIN_BASENAME === $e['id'] && ! empty( $e['data']['ok'] ) && isset( $e['data']['how'] ) && in_array( $e['data']['how'], array( 'auto', 'guardngin' ), true ) ) {
				return self::OWN; // WordPress does it for GuardNgin, with its timer.
			}
		}
		if ( self::updated( $id, $since ) ) {
			return self::OWN; // join 1517
		}
		return $maybe ? '' : self::OTHER;
	}

	/**
	 * join 1517: did GuardNgin install the update that this point was about? An update with a way back has no line in the log of the repairs,
	 * it has an event of its own. In a list of updates it has to be all of them. A known hole is also gone when GuardNgin deleted the plugin.
	 *
	 * @param string $id    Point: a known hole, or a list of updates.
	 * @param int    $since From when.
	 * @return bool
	 */
	private static function updated( $id, $since ) {
		$kind = array( 'updates-plugins' => 'plugin', 'updates-themes' => 'theme' );
		$hole = 0 === strpos( $id, 'updates-hole-' );
		if ( ! $hole && ! isset( $kind[ $id ] ) ) {
			return false;
		}
		$own = $hole && self::deleted( $id, $since );
		foreach ( GuardNgin_Events::all( $since, 0 ) as $e ) {
			$data = isset( $e['data'] ) ? (array) $e['data'] : array();
			$is   = explode( ':', $e['id'], 2 );
			if ( 'update' !== $e['type'] || empty( $data['ok'] ) || ! isset( $is[1] ) || ! in_array( $is[0], array( 'plugin', 'theme' ), true ) || ( isset( $data['from'], $data['to'] ) && version_compare( $data['to'], $data['from'], '<' ) ) ) {
				continue;
			}
			$slug = 'theme' === $is[0] || '.' === dirname( $is[1] ) ? basename( $is[1], '.php' ) : dirname( $is[1] );
			if ( $hole ? ! self::hole_in( $id, $is[0], $slug ) : $kind[ $id ] !== $is[0] ) {
				continue;
			}
			if ( ! isset( $data['how'] ) || 'guardngin' !== $data['how'] ) {
				return false;
			}
			$own = true;
		}
		return $own;
	}

	/**
	 * join 1517: is this the point of a known hole in this plugin or theme? After the name comes the version: "old" is not "old-slider".
	 *
	 * @param string $id   Point.
	 * @param string $kind plugin or theme.
	 * @param string $slug Its folder.
	 * @return bool
	 */
	private static function hole_in( $id, $kind, $slug ) {
		return 1 === preg_match( '~^updates-hole-' . preg_quote( sanitize_key( str_replace( '.', '-', $kind . '-' . $slug ) ), '~' ) . '-(?:\d|no-fix)~', $id );
	}

	/**
	 * join 1517: did GuardNgin delete the plugin or theme with this hole? The job of the deletion knows its folders.
	 *
	 * @param string $id    Point of a known hole.
	 * @param int    $since From when.
	 * @return bool
	 */
	private static function deleted( $id, $since ) {
		$jobs = get_option( GuardNgin_Clean::JOBS );
		foreach ( GuardNgin_Fix_Log::log() as $line ) {
			$key = isset( $line['new']['job'] ) ? (string) $line['new']['job'] : '';
			if ( '' === $key || empty( $jobs[ $key ] ) || ! empty( $jobs[ $key ]['moved'] ) || self::over( $line ) <= $since || 'good' !== self::state( $line ) ) {
				continue;
			}
			$job  = $jobs[ $key ];
			$kind = isset( $job['whole']['kind'] ) ? $job['whole']['kind'] : 'plugin';
			$dirs = isset( $job['whole']['dirs'] ) ? $job['whole']['dirs'] : ( empty( $job['worker'] ) ? array() : array_map( 'dirname', $job['plugins'] ) );
			foreach ( $dirs as $dir ) {
				if ( self::hole_in( $id, $kind, basename( $dir, '.php' ) ) ) { // A plugin of one file has no folder.
					return true;
				}
			}
		}
		return false;
	}
}
