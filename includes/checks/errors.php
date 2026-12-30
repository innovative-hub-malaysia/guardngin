<?php
/**
 * Module: PHP errors and the timer of WordPress
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Errors
 */
class GuardNgin_Check_Errors {

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'logs', 'timer', 'lost_jobs' );
	}

	/**
	 * PHP error logs.
	 *
	 * @return array
	 */
	public static function logs() {
		$t     = 'GuardNgin_Tools';
		$out   = array();
		$files = array_unique( array_filter( array( ABSPATH . 'error_log', ABSPATH . 'wp-admin/error_log', WP_CONTENT_DIR . '/debug.log', path_is_absolute( (string) ini_get( 'error_log' ) ) ? ini_get( 'error_log' ) : '' ) ) );
		$sum   = array( 'day' => 0, 'week' => 0, 'memory' => 0, 'last' => 0, 'text' => '' );
		$read  = 0;
		foreach ( $files as $f ) {
			if ( ! @is_readable( $f ) || ! is_file( $f ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				continue;
			}
			++$read;
			$r = self::read( $t::tail( $f, 3 * MB_IN_BYTES ), time() );
			foreach ( array( 'day', 'week', 'memory' ) as $k ) {
				$sum[ $k ] += $r[ $k ];
			}
			if ( $r['last'] > $sum['last'] ) {
				$sum['last'] = $r['last'];
				$sum['text'] = $r['text'];
			}
		}
		if ( ! $read ) {
			$out[] = $t::item( 'errors-php', 'info', 'No PHP error log found', 'Either there was no error, or the hosting keeps the log in another place.' );
		} elseif ( $sum['week'] ) {
			$out[] = $t::item( 'errors-php', $sum['day'] ? 'ask' : 'info', 'Serious PHP errors: ' . $sum['day'] . ' in 24 hours, ' . $sum['week'] . ' in 7 days', ( $sum['memory'] ? $sum['memory'] . ' because the memory was full. ' : '' ) . 'Last one ' . wp_date( 'Y-m-d H:i', $sum['last'] ) . ': ' . $sum['text'] );
		} else {
			$out[] = $t::item( 'errors-php', 'ok', 'No serious PHP errors in 7 days', $sum['last'] ? 'Last one ' . wp_date( 'Y-m-d H:i', $sum['last'] ) . '.' : '' );
		}
		if ( is_file( WP_CONTENT_DIR . '/debug.log' ) ) {
			$out[] = $t::item( 'errors-debug-log', 'ask', 'wp-content/debug.log exists: ' . $t::mb( filesize( WP_CONTENT_DIR . '/debug.log' ) ), 'Visitors may be able to open it. Ask the hosting company for a copy, then to delete it, and to set WP_DEBUG_LOG to false in wp-config.php.' );
		}
		return $out;
	}

	/**
	 * Count the fatal errors in a log.
	 *
	 * @param string $log Text.
	 * @param int    $now Time.
	 * @return array day, week, memory, last, text.
	 */
	public static function read( $log, $now ) {
		$r = array( 'day' => 0, 'week' => 0, 'memory' => 0, 'last' => 0, 'text' => '' );
		preg_match_all( '~^\[(\d{2}-\w{3}-\d{4} \d{2}:\d{2}:\d{2})(?: ([\w/+:-]+))?\] PHP (?:Fatal|Parse|Recoverable fatal) error:\s+(.*)$~m', $log, $m, PREG_SET_ORDER );
		foreach ( $m as $l ) {
			$time = strtotime( $l[1] . ' ' . ( $l[2] ? $l[2] : 'UTC' ) );
			if ( ! $time ) {
				continue;
			}
			if ( $time > $now - WEEK_IN_SECONDS ) {
				++$r['week'];
				$r['day']    += $time > $now - DAY_IN_SECONDS ? 1 : 0;
				$r['memory'] += false !== strpos( $l[3], 'Allowed memory size' ) ? 1 : 0;
			}
			if ( $time >= $r['last'] ) {
				$r['last'] = $time;
				$r['text'] = substr( self::mask( $l[3] ), 0, 220 );
			}
		}
		return $r;
	}

	/**
	 * Error text without personal data: what is left says which code stopped, not on whose data.
	 *
	 * @param string $text Text of PHP.
	 * @return string
	 */
	public static function mask( $text ) {
		$text  = str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $text ) );
		$rules = array(
			// A whole path says how the server is set up, and a file in uploads can have the name of a person.
			'~(?<![\w.:/])(?:[a-z]:)?/(?:[^\s:"\'()<>]+/)?wp-content/~i' => 'wp-content/',
			'~wp-content/uploads/[^\s:"\'()<>]+~i'                 => 'wp-content/uploads/(file)',
			'~(?<![\w.:/])(?:[a-z]:)?/(?:[^/\s:"\'()<>]+/)+([^/\s:"\'()<>]+)~i' => '.../$1',
			'~(https?://[^/\s"\'?#]+)[^\s"\')]*~i'                => '$1/(address)',
			'~[^\s<>@"\'(]+(?:@|%40)[a-z0-9-]+(?:\.[a-z0-9-]+)+~i' => '(email)',
			'~(?<![\w.])\d{1,3}(?:\.\d{1,3}){3}(?![\w.])~'         => '(ip)',
			'~(?<![\w:])(?:[0-9a-f]{1,4}:){3,7}:?[0-9a-f:]{0,20}~i' => '(ip)',
		);
		$text  = (string) preg_replace( array_keys( $rules ), array_values( $rules ), $text );
		// The errors of PHP itself have fixed words. An exception of a plugin can say anything, so only its place stays.
		$text = (string) preg_replace( '~^(Uncaught (?!(?:Error|TypeError|ArgumentCountError|ArithmeticError|DivisionByZeroError|ValueError|UnhandledMatchError|ParseError):)[\w/]+): .*?(?: (in \S+:\d+))?$~s', '$1 $2', $text );
		// A value in quotes stays only when it is the name of something in the code.
		$text = (string) preg_replace_callback(
			'~(\b(?:class|interface|trait|enum|function|method|constant|property|extension|variable|type|opening|open|required|include)\s+)?(["\'])(.*?)\2~i',
			static function ( $m ) {
				return ( $m[1] && preg_match( '~^[\w/$.:()-]{1,120}$~', $m[3] ) ) || preg_match( '~^(?:wp-content|wp-includes|wp-admin|\.\.\.)/[\w/.-]+$~', $m[3] ) ? $m[0] : $m[1] . $m[2] . '...' . $m[2];
			},
			$text
		);
		// Phone, order and card numbers. The sizes in the message about memory stay.
		return 0 === strpos( $text, 'Allowed memory size' ) ? $text : (string) preg_replace( '~\+?\d[\d -]{4,}\d~', '(number)', $text );
	}

	/**
	 * Does the timer of WordPress work? Backups, updates and scheduled posts need it.
	 *
	 * @return array
	 */
	public static function timer() {
		$t    = 'GuardNgin_Tools';
		$late = array();
		$old  = 0;
		foreach ( (array) _get_cron_array() as $time => $hooks ) {
			if ( $time < time() - HOUR_IN_SECONDS ) {
				$late = array_merge( $late, array_keys( (array) $hooks ) );
				$old  = max( $old, time() - $time );
			}
		}
		$off = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		return array( $t::item( 'errors-timer', $old > DAY_IN_SECONDS ? 'ask' : 'ok', $old > DAY_IN_SECONDS ? 'The timer of WordPress is late: ' . round( $old / DAY_IN_SECONDS ) . ' days' : 'The timer of WordPress works', $late ? 'Waiting: ' . $t::join( array_unique( $late ), 5 ) . '.' . ( $off ? ' DISABLE_WP_CRON is on, so the server must start it.' : '' ) . ( $old > DAY_IN_SECONDS ? ' Ask the hosting company for a cron job that opens wp-cron.php of this website every 15 minutes.' : '' ) : '' ) );
	}

	/**
	 * Timed jobs of plugins that are gone. Many plugins connect their job only on some pages, so a job is
	 * lost only when no code has its name.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function lost_jobs( $job ) {
		$t = 'GuardNgin_Tools';
		if ( ! isset( $job->data['hooks'] ) ) {
			$job->data = array( 'hooks' => array(), 'dir' => 0, 'at' => '' );
			foreach ( (array) _get_cron_array() as $hooks ) {
				foreach ( array_keys( (array) $hooks ) as $hook ) {
					if ( ! has_action( $hook ) ) {
						$job->data['hooks'][ $hook ] = $hook;
					}
				}
			}
		}
		$dirs = array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, get_theme_root(), ABSPATH . WPINC );
		while ( $job->data['hooks'] && isset( $dirs[ $job->data['dir'] ] ) ) {
			$all = $t::walk(
				$dirs[ $job->data['dir'] ],
				static function ( $f ) use ( $job ) {
					if ( $job->data['hooks'] && 'php' === strtolower( $f->getExtension() ) && $f->isFile() ) {
						$code = (string) file_get_contents( $f->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
						foreach ( $job->data['hooks'] as $hook ) {
							if ( false !== strpos( $code, (string) $hook ) ) {
								unset( $job->data['hooks'][ $hook ] );
							}
						}
					}
				},
				$job->data['at']
			);
			if ( ! $all ) {
				return null;
			}
			++$job->data['dir'];
			$job->data['at'] = '';
		}
		$lost = $job->data['hooks'];
		return $lost ? array( $t::item( 'errors-timer-lost', 'info', 'Timed jobs without a plugin: ' . count( $lost ), $t::join( $lost, 6 ) . '. Usually left by a plugin that is gone. An unknown name can also be a hack. The plugin WP Crontrol can show and delete them.' ) ) : array();
	}
}
