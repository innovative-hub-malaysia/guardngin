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
		$sum   = array( 'day' => 0, 'week' => 0, 'memory' => 0, 'last' => 0, 'text' => '', 'other' => 0, 'times' => array() );
		$read  = 0;
		foreach ( $files as $f ) {
			if ( ! @is_readable( $f ) || ! is_file( $f ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				continue;
			}
			++$read;
			$r = self::read( $t::tail( $f, 3 * MB_IN_BYTES ), time() );
			foreach ( array( 'day', 'week', 'memory', 'other' ) as $k ) {
				$sum[ $k ] += $r[ $k ];
			}
			$sum['times'] = array_merge( $sum['times'], $r['times'] );
			if ( $r['last'] > $sum['last'] ) {
				$sum['last'] = $r['last'];
				$sum['text'] = $r['text'];
			}
		}
		$other = $sum['other'] ? ' Errors of maintenance work on the server or of other programs, not counted: ' . $sum['other'] . '. No visitor saw them.' : '';
		if ( ! $read ) {
			$out[] = $t::item( 'errors-php', 'info', 'No PHP error log found', 'Either there was no error, or the hosting keeps the log in another place.' );
		} elseif ( $sum['week'] ) {
			$out[] = $t::item( 'errors-php', $sum['day'] ? 'ask' : 'info', 'Serious PHP errors: ' . $sum['day'] . ' in 24 hours, ' . $sum['week'] . ' in 7 days', ( $sum['memory'] ? $sum['memory'] . ' because the memory was full. ' : '' ) . 'Last one on the website ' . wp_date( 'Y-m-d H:i', $sum['last'] ) . ': ' . $sum['text'] . ( self::during_update( $sum['times'] ) ? ' All of them are from the time of an update, and none came after it.' : '' ) . $other );
		} else {
			$out[] = $t::item( 'errors-php', 'ok', 'No serious PHP errors in 7 days', trim( ( $sum['last'] ? 'Last one on the website ' . wp_date( 'Y-m-d H:i', $sum['last'] ) . '.' : '' ) . $other ) );
		}
		if ( is_file( WP_CONTENT_DIR . '/debug.log' ) ) {
			$out[] = $t::item( 'errors-debug-log', 'ask', 'wp-content/debug.log exists: ' . $t::mb( filesize( WP_CONTENT_DIR . '/debug.log' ) ), 'Visitors may be able to open it. Ask the hosting company for a copy, then to delete it, and to set WP_DEBUG_LOG to false in wp-config.php.' );
		}
		return $out;
	}

	/**
	 * Are all these errors from the minutes of an update that went through WordPress? Then the website was half old and half
	 * new for a moment.
	 *
	 * @param array $times Times of the errors.
	 * @return bool
	 */
	private static function during_update( $times ) {
		$spans = array();
		foreach ( $times ? GuardNgin_Events::all( min( $times ), 0 ) : array() as $e ) {
			// Of an update from outside only the day is known, and one that broke off is noted much later.
			if ( 'update' === $e['type'] && ! empty( $e['data']['time'] ) && ( ! isset( $e['data']['how'] ) || 'outside' !== $e['data']['how'] ) ) {
				$spans[] = array( $e['data']['time'] - MINUTE_IN_SECONDS, min( $e['time'], $e['data']['time'] + 15 * MINUTE_IN_SECONDS ) + 2 * MINUTE_IN_SECONDS );
			}
		}
		foreach ( $times as $time ) {
			$in = false;
			foreach ( $spans as $s ) {
				$in = $in || ( $time >= $s[0] && $time <= $s[1] );
			}
			if ( ! $in ) {
				return false;
			}
		}
		return (bool) $spans;
	}

	/**
	 * Count the fatal errors in a log. Those of commands on the server, and of other programs, count apart.
	 *
	 * @param string $log Text.
	 * @param int    $now Time.
	 * @return array day, week, memory, last, text, times (of the week), other (in the week, not of the website).
	 */
	public static function read( $log, $now ) {
		$r     = array( 'day' => 0, 'week' => 0, 'memory' => 0, 'last' => 0, 'text' => '', 'other' => 0, 'times' => array() );
		$roots = self::roots();
		preg_match_all( '~^\[(\d{2}-\w{3}-\d{4} \d{2}:\d{2}:\d{2})(?: ([\w/+:-]+))?\] PHP (?:Fatal|Parse|Recoverable fatal) error:\s+(.*)$~m', $log, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		foreach ( $m as $l ) {
			$at   = $l[0][1];
			$l    = array_column( $l, 0 );
			$time = strtotime( $l[1] . ' ' . ( $l[2] ? $l[2] : 'UTC' ) );
			if ( ! $time ) {
				continue;
			}
			// The lines below belong to it, until the next one with a time.
			$end = preg_match( '~\n\[\d{2}-\w{3}-\d{4} ~', $log, $next, PREG_OFFSET_CAPTURE, $at ) ? $next[0][1] : strlen( $log );
			if ( ! self::is_ours( substr( $log, $at, min( $end - $at, 100000 ) ), $roots ) ) {
				$r['other'] += $time > $now - WEEK_IN_SECONDS ? 1 : 0;
				continue;
			}
			if ( $time > $now - WEEK_IN_SECONDS ) {
				++$r['week'];
				$r['times'][] = $time;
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
	 * The folders of this website, as they are named and where they really are. PHP names the real place of a linked folder.
	 *
	 * @return array
	 */
	private static function roots() {
		$all = array( ABSPATH, WP_CONTENT_DIR, WP_PLUGIN_DIR, WPMU_PLUGIN_DIR );
		if ( get_option( 'home' ) !== get_option( 'siteurl' ) ) {
			$all[] = dirname( ABSPATH ); // WordPress in a folder of its own, the first index.php is above it.
		}
		foreach ( array( ABSPATH, WP_CONTENT_DIR, WP_CONTENT_DIR . '/themes', WP_PLUGIN_DIR, WPMU_PLUGIN_DIR ) as $dir ) {
			$all = array_merge( $all, array_filter( (array) glob( untrailingslashit( $dir ) . '/*' ), 'is_link' ) );
		}
		$out = array();
		foreach ( $all as $dir ) {
			foreach ( array( $dir, @realpath( $dir ) ) as $one ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- open_basedir.
				$one = $one ? untrailingslashit( wp_normalize_path( $one ) ) : '';
				if ( '' !== $one ) {
					$out[ $one ] = $one . '/';
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * Does this error come from the website? Not from a command on the server, and not from a program somewhere else on it.
	 * In doubt it does.
	 *
	 * @param string $entry Error with the lines below it.
	 * @param array  $roots See roots().
	 * @return bool
	 */
	private static function is_ours( $entry, $roots ) {
		$entry = str_replace( '\\', '/', $entry ); // Not wp_normalize_path(): that breaks phar://.
		foreach ( $roots as $root ) {
			$entry = str_replace( 'phar://' . $root, $root, $entry ); // A packed library of a plugin.
		}
		if ( preg_match( '~phar://|wp-cli|\bin (Command line|Standard input) code\b~i', $entry ) ) {
			return false;
		}
		// "in <file>:12", "in <file> on line 12", and for code that a file runs: "in <file>(39) : eval()'d code:1".
		$place = '((?:/|[a-z]:/)[^\n]+?)(?:\(\d+\) : eval\(\)\'d code)*(?::\d+| on line \d+)[ \r]*$~mi';
		if ( ! preg_match( '~^\s+thrown in ' . $place, $entry, $m ) && ! preg_match( '~^\[[^\n]* in ' . $place, $entry, $m ) ) {
			return true;
		}
		$is = static function ( $file ) use ( $roots ) {
			foreach ( $roots as $root ) {
				if ( 0 === strpos( $file, $root ) ) {
					return true;
				}
			}
			return false;
		};
		if ( $is( $m[1] ) ) {
			return true;
		}
		$real = @realpath( $m[1] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- open_basedir.
		// A file that is not there: the server may see the website under another path.
		return $real ? $is( wp_normalize_path( $real ) ) : 1 === preg_match( '~/wp-(content|includes|admin)/~', $m[1] );
	}

	/**
	 * Error text without personal data: what is left says which code stopped, not on whose data.
	 *
	 * @param string $text Text of PHP.
	 * @return string
	 */
	public static function mask( $text ) {
		// Not wp_normalize_path() for the text: that makes https:/ of https://, and the address would stay.
		$text  = str_replace( wp_normalize_path( ABSPATH ), '', str_replace( '\\', '/', $text ) );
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
