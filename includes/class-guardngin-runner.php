<?php
/**
 * Runs the checks one module at a time, keeps the results and the last 12 rounds, and sends the alert.
 *
 * With GUARDNGIN_READONLY the checks run, but nothing is saved, fixed, submitted or sent.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Runner
 */
class GuardNgin_Runner {

	const RESULTS = 'guardngin_results';
	const ROUND   = 'guardngin_round';
	const HISTORY = 'guardngin_history';
	const ALERTED = 'guardngin_alerted';
	const ROUNDS  = 12;

	/**
	 * The modules, in the order of a maintenance round. Name => title.
	 *
	 * @return array
	 */
	public static function modules() {
		return array(
			'backup'       => 'Backup',
			'php'          => 'PHP',
			'cache'        => 'Cache',
			'updates'      => 'Updates and plugins',
			'security'     => 'Security',
			'hacked'       => 'Signs of a hack',
			'files'        => 'Files',
			'speed'        => 'Speed',
			'pictures'     => 'Pictures',
			'settings'     => 'WordPress settings',
			'housekeeping' => 'Housekeeping',
			'email'        => 'Email records',
			'forms'        => 'Forms and WhatsApp',
			'content'      => 'Content',
			'errors'       => 'Errors',
			'maillog'      => 'Email log',
		);
	}

	/**
	 * May this run write anything?
	 *
	 * @return bool
	 */
	public static function readonly() {
		return defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY;
	}

	/**
	 * Load the class of one module.
	 *
	 * @param string $id Module.
	 * @return string Class name.
	 */
	public static function load( $id ) {
		$class = 'GuardNgin_Check_' . ucfirst( $id );
		if ( ! class_exists( $class, false ) ) {
			require_once GUARDNGIN_DIR . 'includes/checks/' . $id . '.php';
		}
		return $class;
	}

	/**
	 * Run one module from start to end, in as many pieces as it needs. For the command line.
	 *
	 * @param string $id Module.
	 * @return array time, seconds, items.
	 */
	public static function run( $id ) {
		$first = true;
		do {
			$lock = self::readonly() ? 'none' : self::wait();
			if ( ! $lock ) {
				return array( 'time' => time(), 'seconds' => 0, 'items' => array( self::broken( $id, 'Another check is running. Try again in two minutes.' ) ) );
			}
			if ( $first ) {
				GuardNgin_Job::clear( $id );
			}
			$first = false;
			GuardNgin_Job::clock();
			$done = self::slice( $id );
			GuardNgin_Job::clock( null );
			$result = $done ? GuardNgin_Tools::place( self::$last ) : array();
			if ( ! self::readonly() ) {
				GuardNgin_Lock::give( $lock );
			}
		} while ( ! $done );
		return $result;
	}

	/**
	 * Wait for the lock, up to two minutes. Not for requests of a browser or the timer.
	 *
	 * @return string
	 */
	public static function wait() {
		for ( $i = 0; $i < 120; $i++ ) {
			$lock = GuardNgin_Lock::take();
			if ( $lock ) {
				return $lock;
			}
			sleep( 1 );
		}
		return '';
	}

	/**
	 * Result of the last finished module.
	 *
	 * @var array
	 */
	private static $last = array();

	/**
	 * Work on one module until it is done or the time of this request is up. The caller has the lock.
	 *
	 * @param string $id Module.
	 * @return bool True when the module is done and its result is kept.
	 */
	public static function slice( $id ) {
		$start = microtime( true );
		$job   = GuardNgin_Job::load( $id );
		$class = self::load( $id );
		$steps = method_exists( $class, 'steps' ) ? call_user_func( array( $class, 'steps' ) ) : array( 'run' );
		$used  = $job->seconds;
		add_filter( 'http_request_args', array( 'GuardNgin_Job', 'http' ), PHP_INT_MAX, 2 );
		while ( isset( $steps[ $job->step ] ) ) {
			$name = $id . '-not-finished' . ( count( $steps ) > 1 ? '-' . $job->step : '' );
			$out  = null;
			if ( $job->tries >= GuardNgin_Job::TRIES || $job->slices >= GuardNgin_Job::SLICES ) {
				// PHP died here again and again, or it never ends: report it and go on with the next step.
				$long = $job->slices >= GuardNgin_Job::SLICES;
				$out  = array( GuardNgin_Tools::item( $name, 'ask', 'A part of this check did not finish', $long ? 'It takes too long on this site.' : 'PHP stopped during this check, usually because of the memory limit. Ask the hosting company to raise memory_limit to 256M, and to send you the last lines of the PHP error log.' ) + ( $long ? array() : array( 'where' => 'hosting' ) ) );
			} else {
				++$job->tries;
				$job->save( $id );
				try {
					$out = call_user_func( array( $class, $steps[ $job->step ] ), $job );
				} catch ( Throwable $e ) {
					$out = array( GuardNgin_Tools::item( $name, 'ask', 'A part of this check did not finish', $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')' ) );
				}
			}
			$job->tries   = 0;
			$job->seconds = $used + microtime( true ) - $start;
			if ( null === $out ) {
				++$job->slices;
				break;
			}
			$job->items  = array_merge( $job->items, array_values( array_filter( (array) $out ) ) );
			$job->data   = array();
			$job->slices = 0;
			++$job->step;
			if ( ! GuardNgin_Job::more() ) {
				break;
			}
		}
		remove_filter( 'http_request_args', array( 'GuardNgin_Job', 'http' ), PHP_INT_MAX );
		if ( isset( $steps[ $job->step ] ) ) {
			$job->save( $id );
			return false;
		}
		self::$last = array( 'time' => time(), 'seconds' => round( $job->seconds, 1 ), 'items' => $job->items );
		self::keep( $id, self::$last );
		GuardNgin_Job::clear( $id );
		return true;
	}

	/**
	 * Save the result of a module.
	 *
	 * @param string $id     Module.
	 * @param array  $result Result.
	 */
	private static function keep( $id, $result ) {
		if ( self::readonly() ) {
			return;
		}
		$all        = GuardNgin_Lock::fresh( self::RESULTS, array() );
		$all        = is_array( $all ) ? $all : array();
		$all[ $id ] = $result;
		update_option( self::RESULTS, $all, false );
	}

	/**
	 * Put one new item in the kept result of a module.
	 *
	 * @param string $id   Module.
	 * @param array  $item Item.
	 * @param bool   $add  Add it when it is not there yet.
	 */
	public static function replace( $id, $item, $add = false ) {
		$all = GuardNgin_Lock::fresh( self::RESULTS, array() );
		if ( ! isset( $all[ $id ]['items'] ) || self::readonly() ) {
			return;
		}
		foreach ( $all[ $id ]['items'] as $n => $i ) {
			if ( $i['id'] === $item['id'] ) {
				$all[ $id ]['items'][ $n ] = $item;
				$add                       = false;
			}
		}
		if ( $add ) {
			$all[ $id ]['items'][] = $item;
		}
		update_option( self::RESULTS, $all, false );
	}

	/**
	 * A module that could not finish must be seen, never skipped in silence.
	 *
	 * @param string $id  Module.
	 * @param string $why Reason.
	 * @return array
	 */
	private static function broken( $id, $why ) {
		return GuardNgin_Tools::item( $id . '-not-finished', 'ask', 'This check did not finish', $why );
	}

	/**
	 * Last results of all modules.
	 *
	 * @return array
	 */
	public static function results() {
		$all = get_option( self::RESULTS, array() );
		return is_array( $all ) ? array_map( array( 'GuardNgin_Tools', 'place' ), array_intersect_key( $all, self::modules() ) ) : array();
	}

	/**
	 * Items of a list that still need something, without the ignored ones.
	 *
	 * @param array $results Module => result.
	 * @return array Item id => item, with the module added.
	 */
	public static function problems( $results ) {
		$ignored = (array) GuardNgin_Settings::get( 'ignored' );
		$out     = array();
		foreach ( $results as $module => $r ) {
			foreach ( (array) ( isset( $r['items'] ) ? $r['items'] : array() ) as $i ) {
				if ( in_array( $i['status'], array( 'fix', 'ask' ), true ) && ! in_array( $i['id'], $ignored, true ) ) {
					$out[ $i['id'] ] = array_merge( $i, array( 'module' => $module ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Recommendations for the client: they would change how a page looks or what it says, so they are never a problem and never a fix.
	 *
	 * @param array $results Module => result.
	 * @return array Item id => item.
	 */
	public static function tips( $results ) {
		$ignored = (array) GuardNgin_Settings::get( 'ignored' );
		$out     = array();
		foreach ( $results as $id => $r ) {
			foreach ( (array) ( isset( $r['items'] ) ? $r['items'] : array() ) as $i ) {
				if ( 'tip' === $i['status'] && ! in_array( $i['id'], $ignored, true ) ) {
					$out[ $i['id'] ] = $i + array( 'module' => $id );
				}
			}
		}
		return $out;
	}

	/**
	 * True during the round of the timer. Only then a form test may run by itself.
	 *
	 * @var bool
	 */
	public static $timed = false;

	/**
	 * Start a round. A round that is already busy (younger than 3 days) goes on.
	 */
	public static function begin() {
		$round = GuardNgin_Lock::fresh( self::ROUND );
		if ( is_array( $round ) && $round['started'] > time() - 3 * DAY_IN_SECONDS ) {
			return;
		}
		update_option(
			self::ROUND,
			array(
				'started' => time(),
				'todo'    => array_keys( self::modules() ),
				'stage'   => 'check',
				'again'   => array(),
			),
			false
		);
	}

	/**
	 * Go on with the round until the time of this request is up. The caller has the lock.
	 *
	 * First all modules, then the automatic fixes one by one, then the fixed modules again, then the end.
	 *
	 * @return bool True when there is nothing left to do.
	 */
	public static function work() {
		$round = GuardNgin_Lock::fresh( self::ROUND );
		if ( ! is_array( $round ) ) {
			return true;
		}
		self::$timed = true;
		do {
			if ( $round['todo'] ) {
				if ( ! self::slice( $round['todo'][0] ) ) {
					break;
				}
				array_shift( $round['todo'] );
			} elseif ( 'check' === $round['stage'] ) {
				$modules = GuardNgin_Fixes::next();
				if ( null === $modules ) {
					$round['todo']  = array_values( array_unique( $round['again'] ) );
					$round['stage'] = 'again';
				} else {
					$round['again'] = array_merge( $round['again'], $modules );
				}
			} else {
				// First forget the round, so that it can never end twice.
				delete_option( self::ROUND );
				self::$timed = false;
				self::finish( true );
				return true;
			}
			update_option( self::ROUND, $round, false );
		} while ( GuardNgin_Job::more() );
		self::$timed = false;
		return false;
	}

	/**
	 * End of a round: history and the alert.
	 *
	 * @param bool $alert Send an email about new problems.
	 * @return array Problems left.
	 */
	public static function finish( $alert = false ) {
		if ( self::readonly() ) {
			return array();
		}
		$problems = self::problems( self::results() );
		$counts   = array( 'ok' => 0, 'info' => 0, 'tip' => 0, 'fix' => 0, 'ask' => 0 );
		foreach ( self::results() as $r ) {
			foreach ( $r['items'] as $i ) {
				if ( isset( $counts[ $i['status'] ] ) ) {
					++$counts[ $i['status'] ];
				}
			}
		}
		$fixes     = GuardNgin_Fixes::since();
		$history   = self::history();
		$before    = $history ? (array) end( $history )['problems'] : array();
		$log       = GuardNgin_Fixes::log();
		$history[] = array(
			'time'     => time(),
			'counts'   => $counts,
			'fixed'    => count( wp_list_filter( $fixes, array( 'ok' => true ) ) ),
			'log'      => $log ? end( $log )['key'] : '',
			'problems' => wp_list_pluck( $problems, 'title' ),
			'new'      => array_keys( array_diff_key( $problems, $before ) ),
			'solved'   => array_values( array_diff_key( $before, $problems ) ),
		);
		update_option( self::HISTORY, array_slice( $history, -self::ROUNDS ), false );
		if ( $alert ) {
			self::alert( $problems, $fixes );
		}
		return $problems;
	}

	/**
	 * Rounds, oldest first.
	 *
	 * @return array
	 */
	public static function history() {
		$h = get_option( self::HISTORY, array() );
		return is_array( $h ) ? $h : array();
	}

	/**
	 * One email with the problems that were not in an earlier alert, and the fixes since the last round.
	 *
	 * Titles only: details can hold user names, paths or personal data, and email is not a safe place for that.
	 * Nothing new = no email. A clean-up alone (temporary data) is not news, a changed setting or a failed fix is.
	 *
	 * @param array $problems Item id => item.
	 * @param array $fixes    Lines of the fix log.
	 * @return bool Sent or not.
	 */
	public static function alert( $problems, $fixes = array() ) {
		$to = GuardNgin_Settings::get( 'alert_email' );
		if ( ! $to ) {
			return false;
		}
		$known = (array) get_option( self::ALERTED, array() );
		$new   = array_diff_key( $problems, array_flip( $known ) );
		$all   = GuardNgin_Fixes::all();
		$news  = array_filter(
			$fixes,
			static function ( $l ) use ( $all ) {
				// A server without the rule for WebP copies is no news: the pictures work as before.
				return $l['ok'] ? ! empty( $all[ $l['fix'] ]['undo'] ) : 'webp-rule' !== $l['fix'];
			}
		);
		$sent = false;
		if ( $new || $news ) {
			$titles = self::modules();
			$text   = 'Website: ' . home_url( '/' ) . "\n";
			$lines  = array( 0 => '', 1 => '' );
			foreach ( $new as $i ) {
				$lines[ empty( $i['where'] ) ? 0 : 1 ] .= '- ' . $titles[ $i['module'] ] . ': ' . $i['title'] . "\n";
			}
			$text .= $lines[0] ? "\nNew since the last alert:\n" . $lines[0] : '';
			if ( $fixes ) {
				$text .= "\nFixes:\n";
				foreach ( $fixes as $l ) {
					$text .= '- ' . ( isset( $all[ $l['fix'] ] ) ? $all[ $l['fix'] ]['title'] : $l['fix'] ) . ( $l['ok'] ? '. ' . $l['message'] : '. This did not work.' ) . "\n";
				}
			}
			$text .= $lines[1] ? "\nAlso new, but not possible inside WordPress. These need the hosting company or the domain:\n" . $lines[1] : '';
			$host = wp_parse_url( home_url(), PHP_URL_HOST );
			$what = array_filter( array( $new ? count( $new ) . ' new' : '', $fixes ? count( $fixes ) . ' fixed' : '' ) );

			GuardNgin_Maillog::$own = true;
			$sent                   = wp_mail( $to, '[GuardNgin] ' . implode( ', ', $what ) . ' on ' . $host, wp_strip_all_tags( $text ) . "\n\nDetails: " . admin_url( 'admin.php?page=guardngin' ) );
			GuardNgin_Maillog::$own = false;
			if ( ! $sent ) {
				return false;
			}
		}
		// Solved problems leave the list, so that they are reported again when they come back.
		update_option( self::ALERTED, array_keys( $problems ), false );
		return $sent;
	}
}
