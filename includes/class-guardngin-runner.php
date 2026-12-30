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
			'files'        => 'Files',
			'speed'        => 'Speed',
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
		require_once GUARDNGIN_DIR . 'includes/checks/' . $id . '.php';
		return 'GuardNgin_Check_' . ucfirst( $id );
	}

	/**
	 * Run one module and keep the result.
	 *
	 * @param string $id Module.
	 * @return array time, seconds, items.
	 */
	public static function run( $id ) {
		$start = microtime( true );
		try {
			$items = call_user_func( array( self::load( $id ), 'run' ) );
		} catch ( Throwable $e ) {
			$items = array( self::broken( $id, $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')' ) );
		}
		$result = array(
			'time'    => time(),
			'seconds' => round( microtime( true ) - $start, 1 ),
			'items'   => array_values( array_filter( (array) $items ) ),
		);
		self::keep( $id, $result );
		return $result;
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
		$all        = self::results();
		$all[ $id ] = $result;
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
		return is_array( $all ) ? array_intersect_key( $all, self::modules() ) : array();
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
	 * Start a round. A round that is already busy (younger than 2 hours) goes on.
	 */
	public static function begin() {
		$round = get_option( self::ROUND );
		if ( is_array( $round ) && $round['started'] > time() - 2 * HOUR_IN_SECONDS && $round['todo'] ) {
			return;
		}
		update_option(
			self::ROUND,
			array(
				'started' => time(),
				'todo'    => array_keys( self::modules() ),
				'busy'    => '',
			),
			false
		);
	}

	/**
	 * Do checks until the time is up.
	 *
	 * @param int $seconds Time.
	 * @return bool True when all modules are done.
	 */
	public static function work( $seconds ) {
		$end   = microtime( true ) + $seconds;
		$round = get_option( self::ROUND );
		if ( ! is_array( $round ) ) {
			return true;
		}
		// PHP was stopped during this module last time: report it, do not try for ever.
		if ( $round['busy'] ) {
			self::keep(
				$round['busy'],
				array(
					'time'    => time(),
					'seconds' => 0,
					'items'   => array( self::broken( $round['busy'], 'PHP stopped during this check, usually because of the time or memory limit. Run it alone from the dashboard.' ) ),
				)
			);
			$round['todo'] = array_values( array_diff( $round['todo'], array( $round['busy'] ) ) );
			$round['busy'] = '';
		}
		while ( $round['todo'] && microtime( true ) < $end ) {
			$round['busy'] = $round['todo'][0];
			update_option( self::ROUND, $round, false );
			self::run( $round['busy'] );
			array_shift( $round['todo'] );
			$round['busy'] = '';
			update_option( self::ROUND, $round, false );
		}
		return ! $round['todo'];
	}

	/**
	 * End of a round: automatic fixes, history, and the alert.
	 *
	 * @param bool $alert Send an email about new problems.
	 * @return array Problems left.
	 */
	public static function finish( $alert = false ) {
		if ( self::readonly() ) {
			return array();
		}
		delete_option( self::ROUND );
		$fixed = GuardNgin_Fixes::automatic( self::problems( self::results() ) );
		foreach ( array_unique( $fixed ) as $module ) {
			self::run( $module );
		}
		$problems = self::problems( self::results() );
		$counts   = array( 'ok' => 0, 'info' => 0, 'fix' => 0, 'ask' => 0 );
		foreach ( self::results() as $r ) {
			foreach ( $r['items'] as $i ) {
				if ( isset( $counts[ $i['status'] ] ) ) {
					++$counts[ $i['status'] ];
				}
			}
		}
		$history   = self::history();
		$before    = $history ? (array) end( $history )['problems'] : array();
		$history[] = array(
			'time'     => time(),
			'counts'   => $counts,
			'fixed'    => count( $fixed ),
			'problems' => wp_list_pluck( $problems, 'title' ),
			'new'      => array_keys( array_diff_key( $problems, $before ) ),
			'solved'   => array_values( array_diff_key( $before, $problems ) ),
		);
		update_option( self::HISTORY, array_slice( $history, -self::ROUNDS ), false );
		if ( $alert ) {
			self::alert( $problems );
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
	 * One email with the problems that were not in an earlier alert. Nothing new = no email.
	 *
	 * @param array $problems Item id => item.
	 * @return bool Sent or not.
	 */
	public static function alert( $problems ) {
		$to = GuardNgin_Settings::get( 'alert_email' );
		if ( ! $to ) {
			return false;
		}
		$known = (array) get_option( self::ALERTED, array() );
		$new   = array_diff_key( $problems, array_flip( $known ) );
		$sent  = false;
		if ( $new ) {
			$titles = self::modules();
			$lines  = array();
			foreach ( $new as $i ) {
				$lines[] = '- ' . $titles[ $i['module'] ] . ': ' . $i['title'] . ( $i['detail'] ? "\n  " . $i['detail'] : '' );
			}
			$host = wp_parse_url( home_url(), PHP_URL_HOST );
			$sent = wp_mail(
				$to,
				'[GuardNgin] ' . count( $new ) . ' new on ' . $host,
				'New since the last alert on ' . home_url( '/' ) . "\n\n" . wp_strip_all_tags( implode( "\n", $lines ) ) . "\n\nAll results: " . admin_url( 'admin.php?page=guardngin' )
			);
			if ( ! $sent ) {
				return false;
			}
		}
		// Solved problems leave the list, so that they are reported again when they come back.
		update_option( self::ALERTED, array_keys( $problems ), false );
		return $sent;
	}
}
