<?php
/**
 * Look again at what is open, about once an hour, and when somebody opens the page.
 *
 * The round comes once a night. What is repaired in the morning would stay on the page until then, and a person would think that
 * nobody has done anything. So the steps that have found something look once more, and only they. A point that is solved goes
 * away by itself, with a line in History.
 *
 * It is no watch: only open points are looked at, and calm ones that wait for something, such as a backup. Nothing new is searched
 * for. A space that gets full at noon is found by the round of the night, and from then on the space is looked at every hour.
 *
 * The steps in STEPS are cheap: they read the database, some files, or a page of this website. They repair nothing, send nothing
 * and ask no other server. A step that reads all files or all pages looks again only when one of the things that it has found
 * is not as it was: a file is gone, or a page was edited. A round that is busy comes first. When nothing is open, there is no
 * timer.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Again
 */
class GuardNgin_Again {

	const HOOK = 'guardngin_again';

	/** Option: part => time of the last look here. A step can keep a point with its old time, and must not be asked every minute then. */
	const OPTION = 'guardngin_again';

	/** An answer is old enough for the timer after this time, and for somebody who opens the page. */
	const EVERY = 55 * MINUTE_IN_SECONDS;
	const FRESH = 10 * MINUTE_IN_SECONDS;

	/** So many files and so many pages of one point are remembered. */
	const SEEN = 30;

	/** The steps that are cheap enough. Module => steps, "run" = a module without steps. */
	const STEPS = array(
		'backup'       => array( 'run' ),
		'php'          => array( 'run', /* lane memory */ 'memory' ),
		'cache'        => array( 'plugin', /* fix-160-wait */ 'others' ),
		'updates'      => array( 'compare', 'holes' ),
		'security'     => array( 'users', 'settings', 'loaders', 'aios', 'firewall', 'config_copy', 'website', 'home_page', 'response', 'includes', 'logins' ),
		'files'        => array( 'plugin_folders', 'open_files' ),
		'speed'        => array( 'rocket', 'divi', 'animation', 'home' ),
		'pictures'     => array( 'progress' ),
		'settings'     => array( 'run' ),
		'housekeeping' => array( 'home' ),
		'forms'        => array( 'cf7', 'divi', 'others' ),
		'content'      => array( 'links', 'not_found', 'robots', 'sitemap', 'tests', /* lane redirect */ 'redirects', /* lane lost */ 'images', /* lane copyright-year */ 'year' ),
		'errors'       => array( 'logs', 'timer', /* lane lost */ 'sent_forms' ),
		'maillog'      => array( 'run' ),
		'vault'        => array( 'here', 'unsent', /* lane 155 */ 'mailbox' ),
	);

	/** This is such a look, and not a round: a step can look only at what it has found. @var bool */
	public static $now = false;

	/** Hooks. */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'timer' ) );
	}

	/**
	 * The parts that have found something and can look again.
	 *
	 * @param int $age Only when the answer is older than this, in seconds.
	 * @return array "module:step" => time of the answer, the oldest first.
	 */
	public static function open( $age = 0 ) {
		guardngin_load_checks();
		$done = get_option( self::OPTION, array() );
		$out  = array();
		$all  = GuardNgin_Runner::results();
		foreach ( GuardNgin_Runner::problems( $all ) + GuardNgin_Runner::waiting( $all ) as $i ) {
			$id   = $i['module'];
			$step = isset( $i['step'] ) ? $i['step'] : 'run';
			if ( ! in_array( $step, GuardNgin_Runner::steps( $id ), true ) || ! ( self::is_cheap( $id, $step ) || self::changed( $i ) ) ) {
				continue;
			}
			if ( isset( $i['unknown'] ) && 'never' === $i['unknown'] ) {
				continue; // No look can answer this one.
			}
			$part = $id . ':' . $step;
			$time = max( isset( $i['time'] ) ? (int) $i['time'] : 0, isset( $done[ $part ] ) ? (int) $done[ $part ] : 0 );
			// A time in the future is from a clock that was wrong.
			if ( $time <= time() - $age || $time > time() + HOUR_IN_SECONDS ) {
				$out[ $part ] = isset( $out[ $part ] ) ? min( $out[ $part ], $time ) : $time;
			}
		}
		// join holes: GuardNgin updated something, or took it back, after this answer. Then a hole that is closed would stand there until the
		// next night. It is no problem but a notice, so the list above does not have it.
		$seen = array_column( wp_list_filter( isset( $all['updates'] ) ? $all['updates']['items'] : array(), array( 'step' => 'holes' ) ), 'time' );
		$ends = get_option( 'guardngin_update_log' ); // GuardNgin_Window::LOG. That class is not loaded here.
		$ends = is_array( $ends ) ? array_column( $ends, 'end' ) : array();
		if ( $seen && $ends ) {
			$seen = max( (int) min( $seen ), isset( $done['updates:holes'] ) ? (int) $done['updates:holes'] : 0 );
			if ( max( $ends ) >= $seen && max( $ends ) <= time() ) {
				$out['updates:holes'] = $seen;
			}
		}
		asort( $out );
		return $out;
	}

	/**
	 * Is this one of the cheap steps?
	 *
	 * @param string $id   Module.
	 * @param string $step Step.
	 * @return bool
	 */
	public static function is_cheap( $id, $step ) {
		return isset( self::STEPS[ $id ] ) && in_array( $step, self::STEPS[ $id ], true );
	}

	/**
	 * When did this part look the last time, in a round or here?
	 *
	 * @param string $id   Module.
	 * @param string $step Step.
	 * @return int 0 = never.
	 */
	public static function seen_at( $id, $step ) {
		guardngin_load_checks();
		$all  = GuardNgin_Lock::fresh( GuardNgin_Runner::RESULTS, array() );
		$done = GuardNgin_Lock::fresh( self::OPTION, array() );
		$time = max( isset( $all[ $id ]['time'] ) ? (int) $all[ $id ]['time'] : 0, isset( $done[ "$id:$step" ] ) ? (int) $done[ "$id:$step" ] : 0 );
		return $time > time() ? 0 : $time;
	}

	/**
	 * For a point of a step that is too much for every hour: what it has found, and how that is now.
	 *
	 * @param array $files Files or folders, from the folder of WordPress.
	 * @param array $posts Numbers of pages.
	 * @return array Name => sign.
	 */
	public static function seen( $files, $posts = array() ) {
		$out = array();
		foreach ( array_merge( array_slice( $files, 0, self::SEEN ), array_map( static function ( $id ) {
			return 'post:' . (int) $id;
		}, array_slice( $posts, 0, self::SEEN ) ) ) as $name ) {
			$out[ (string) $name ] = self::sign( (string) $name );
		}
		return $out;
	}

	/**
	 * A sign that is another one after a change. Empty = not there.
	 *
	 * @param string $name See seen().
	 * @return string
	 */
	private static function sign( $name ) {
		if ( 0 === strpos( $name, 'post:' ) ) {
			$post = get_post( (int) substr( $name, 5 ) );
			return $post ? $post->post_status . ' ' . $post->post_modified_gmt : '';
		}
		$file = ABSPATH . $name;
		return GuardNgin_Sight::is_file( $file ) || GuardNgin_Sight::is_dir( $file ) ? (string) GuardNgin_Sight::ask( 'filemtime', $file ) : '';
	}

	/**
	 * Is one of the things of this point not as it was?
	 *
	 * @param array $i Point.
	 * @return bool
	 */
	private static function changed( $i ) {
		return isset( $i['seen'] ) && GuardNgin_Sight::aside(
			static function () use ( $i ) {
				foreach ( $i['seen'] as $name => $sign ) {
					if ( self::sign( (string) $name ) !== $sign ) {
						return true;
					}
				}
				return false;
			}
		);
	}

	/**
	 * Plan the next look, or none when nothing is open.
	 *
	 * @param bool $more The last one has not finished.
	 */
	public static function plan( $more = false ) {
		$need = $more || self::open();
		$next = wp_next_scheduled( self::HOOK );
		if ( $need && $next && ! $more && $next <= time() + HOUR_IN_SECONDS ) {
			return;
		}
		$next && wp_clear_scheduled_hook( self::HOOK );
		$need && wp_schedule_single_event( time() + ( $more ? MINUTE_IN_SECONDS : HOUR_IN_SECONDS ), self::HOOK );
	}

	/** The timer. */
	public static function timer() {
		guardngin_load_checks();
		// First the next one: whatever happens now, the timer goes on.
		self::plan();
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			return; // Somebody is checking by hand.
		}
		GuardNgin_Pictures::mend(); // lane pictures-late
		GuardNgin_New_Address::look(); // lane missing
		$more = false;
		if ( ! is_array( GuardNgin_Lock::fresh( GuardNgin_Runner::ROUND ) ) ) {
			GuardNgin_Job::clock();
			$more = self::look( self::EVERY );
			GuardNgin_Job::clock( null );
		}
		GuardNgin_Lock::give( $lock );
		GuardNgin_Schedule::read_timers(); // lane pictures-late: others have planned something meanwhile.
		self::plan( $more );
	}

	/**
	 * Look again, until the time of this request is up. The caller has the lock.
	 *
	 * @param int $age See open().
	 * @return bool Is there more to do?
	 */
	public static function look( $age ) {
		guardngin_load_checks();
		$todo = array_keys( self::open( $age ) );
		if ( ! $todo || GuardNgin_Runner::readonly() ) {
			return false;
		}
		self::$now = true;
		try {
			return GuardNgin_Runner::between(
				static function () use ( $todo ) {
					return self::each( $todo );
				}
			);
		} finally {
			self::$now = false;
		}
	}

	/**
	 * Run these parts.
	 *
	 * @param array $todo Parts.
	 * @return bool Is there more to do?
	 */
	private static function each( $todo ) {
		guardngin_load_checks();
		foreach ( $todo as $n => $part ) {
			if ( ( $n && ! GuardNgin_Job::more() ) || ! GuardNgin_Runner::slice( $part ) ) {
				return true;
			}
			$done          = get_option( self::OPTION, array() );
			$done          = array_filter( is_array( $done ) ? $done : array(), static function ( $time ) {
				return $time > time() - DAY_IN_SECONDS;
			} );
			$done[ $part ] = time();
			update_option( self::OPTION, $done, false );
		}
		return false;
	}

	/**
	 * What the page shows of the open points, to see whether something has changed.
	 *
	 * @return string
	 */
	public static function mark() {
		guardngin_load_checks();
		$all = GuardNgin_Runner::results();
		return md5( serialize( wp_list_pluck( GuardNgin_Runner::problems( $all ) + GuardNgin_Runner::waiting( $all ), 'title' ) ) );
	}
}
