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
	 * The check.
	 *
	 * @return array
	 */
	public static function run() {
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
			$out[] = $t::item( 'errors-debug-log', 'ask', 'wp-content/debug.log exists: ' . $t::mb( filesize( WP_CONTENT_DIR . '/debug.log' ) ), 'Visitors may be able to open it. Read it, then delete it, and turn WP_DEBUG_LOG off.' );
		}
		return array_merge( $out, self::timer() );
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
				$r['text'] = substr( str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $l[3] ) ), 0, 220 );
			}
		}
		return $r;
	}

	/**
	 * Many plugins connect their timed job only on some pages. So a job is lost only when no code has its name.
	 *
	 * @param array $hooks Names.
	 * @return array Names that are in no plugin and no theme. Empty when not everything could be read.
	 */
	private static function nowhere( $hooks ) {
		foreach ( array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, get_theme_root(), ABSPATH . WPINC ) as $dir ) {
			$all = GuardNgin_Tools::walk(
				$dir,
				static function ( $f ) use ( &$hooks ) {
					if ( $hooks && $f->isFile() && 'php' === strtolower( $f->getExtension() ) ) {
						$code  = (string) file_get_contents( $f->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
						$hooks = array_filter(
							$hooks,
							static function ( $h ) use ( $code ) {
								return false === strpos( $code, $h );
							}
						);
					}
				},
				8
			);
			if ( ! $all && is_dir( $dir ) ) {
				return array();
			}
		}
		return array_values( $hooks );
	}

	/**
	 * Does the timer of WordPress work? Backups, updates and scheduled posts need it.
	 *
	 * @return array
	 */
	private static function timer() {
		$t    = 'GuardNgin_Tools';
		$late = array();
		$lost = array();
		$old  = 0;
		foreach ( (array) _get_cron_array() as $time => $hooks ) {
			foreach ( (array) $hooks as $hook => $x ) {
				if ( $time < time() - HOUR_IN_SECONDS ) {
					$late[] = $hook;
					$old    = max( $old, time() - $time );
				}
				if ( ! has_action( $hook ) ) {
					$lost[ $hook ] = 1;
				}
			}
		}
		$off = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$out = array( $t::item( 'errors-timer', $old > DAY_IN_SECONDS ? 'ask' : 'ok', $old > DAY_IN_SECONDS ? 'The timer of WordPress is late: ' . round( $old / DAY_IN_SECONDS ) . ' days' : 'The timer of WordPress works', $late ? 'Waiting: ' . $t::join( array_unique( $late ), 5 ) . '.' . ( $off ? ' DISABLE_WP_CRON is on, so the server must start it.' : '' ) : '' ) );
		$lost = $lost ? self::nowhere( array_keys( $lost ) ) : array();
		if ( $lost ) {
			$out[] = $t::item( 'errors-timer-lost', 'info', 'Timed jobs without a plugin: ' . count( $lost ), $t::join( $lost, 6 ) . '. Usually left by a plugin that is gone. An unknown name can also be a hack.' );
		}
		return $out;
	}
}
