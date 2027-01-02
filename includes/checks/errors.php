<?php
/**
 * Module: PHP errors and the timer of WordPress
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-guardngin-errors-known.php';
require_once dirname( __DIR__ ) . '/class-guardngin-leftovers.php'; // lane log

/**
 * Class GuardNgin_Check_Errors
 */
class GuardNgin_Check_Errors {

	/** How PHP runs here. The command line can have other settings than the website. @var string */
	public static $sapi = PHP_SAPI;

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'logs', 'timer', 'lost_jobs' );
	}

	/**
	 * PHP error logs. An error counts only while it still happens: see GuardNgin_Over.
	 *
	 * @param GuardNgin_Job|null $job Place.
	 * @return array|null
	 */
	public static function logs( $job = null ) {
		$t     = 'GuardNgin_Tools';
		$job   = $job ? $job : new GuardNgin_Job();
		$out   = array();
		list( $files, $dark, $away ) = GuardNgin_Errors_Known::files();
		$sum   = self::all( $files );
		$pages = array();
		if ( $sum['groups'] ) {
			// The kinds of page only from the errors of this week.
			$week  = array_filter( $sum['list'], static function ( $e ) {
				return $e['time'] > time() - WEEK_IN_SECONDS;
			} );
			$pages = GuardNgin_Over::pages( array_merge( $week, $sum['groups'] ), $job );
			if ( null === $pages ) {
				return null;
			}
			// Once more: an error can have come back while we looked at the pages.
			$sum = self::all( $files );
		}
		$other = $sum['other'] ? ' Other errors, not counted: ' . $sum['other'] . '. They look like maintenance work on the server.' : '';
		// Would we see a new one?
		$deaf = 'cli' !== self::$sapi && ! filter_var( GuardNgin_Sight::ask( 'ini_get', 'log_errors' ), FILTER_VALIDATE_BOOLEAN );
		if ( $dark && ! $sum['groups'] ) {
			$out[] = $t::item( 'errors-php', 'info', 'The PHP error log could not be looked for', 'The hosting company has switched off ini_get, the function of PHP that says where it is. Ask them to switch it on.' . $other ) + array( 'unknown' => 'try' );
		} elseif ( ! $sum['groups'] && ( ! $sum['read'] || $away ) ) {
			$out[] = $t::item( 'errors-php', 'info', 'No PHP error log found', 'Either there was no error, or the hosting keeps the log in another place.' . $other ) + array( 'unknown' => 'never' );
		} elseif ( $sum['groups'] ) {
			// Would we see it when the error comes back?
			$blind = $dark || $away ? 'Newer errors can be in a log that GuardNgin cannot read.' : '';
			$blind = ! $blind && $deaf ? 'PHP does not write errors down now, so nobody sees whether they come back.' : $blind;
			$out   = GuardNgin_Over::items( $sum, $pages, $blind, $other, GuardNgin_Again::seen_at( 'errors', 'logs' ) );
		} elseif ( $deaf ) {
			$out[] = $t::item( 'errors-php', 'info', 'It is not known whether there are PHP errors', 'PHP does not write errors down now.' . $other ) + array( 'unknown' => 'never' );
		} else {
			$out[] = $t::item( 'errors-php', 'ok', 'No serious PHP errors in 7 days', trim( ( $sum['last'] ? 'Last one on the website ' . wp_date( 'Y-m-d H:i', $sum['last'] ) . '.' : '' ) . $other ) );
		}
		// lane log: GuardNgin closes it for visitors and deletes it when it is quiet, see GuardNgin_Leftovers.
		if ( GuardNgin_Sight::is_file( WP_CONTENT_DIR . '/debug.log' ) && ! GuardNgin_Leftovers::has_debug_log() ) {
			$out[] = $t::item( 'errors-debug-log', 'ask', 'wp-content/debug.log exists: ' . $t::mb( GuardNgin_Sight::ask( 'filesize', WP_CONTENT_DIR . '/debug.log' ) ), 'Visitors may be able to open it. Ask the hosting company for a copy, then to delete it, and to set WP_DEBUG_LOG to false in wp-config.php.' );
		}
		return $out;
	}

	/** The old name of GuardNgin_Errors_Known::files(). */
	public static function files() {
		return GuardNgin_Errors_Known::files();
	}

	/** The old name of GuardNgin_Errors_Known::full(). */
	public static function full( $need, $over = false ) {
		return GuardNgin_Errors_Known::full( $need, $over );
	}

	/**
	 * What all logs say together.
	 *
	 * @param array $files Paths.
	 * @return array As read(), and read = how many logs could be read, groups = the errors that somebody must hear of.
	 */
	private static function all( $files ) {
		clearstatcache();
		$sum = array( 'day' => 0, 'week' => 0, 'last' => 0, 'other' => 0, 'list' => array(), 'read' => 0 );
		foreach ( $files as $f ) {
			if ( ! GuardNgin_Sight::is_file( $f ) || ! GuardNgin_Sight::readable( $f ) ) {
				continue;
			}
			$r = GuardNgin_Errors_Known::read( GuardNgin_Tools::tail( $f, 3 * MB_IN_BYTES ), time() );
			foreach ( array( 'day', 'week', 'other' ) as $k ) {
				$sum[ $k ] += $r[ $k ];
			}
			$sum['list'] = array_merge( $sum['list'], $r['list'] );
			$sum['last'] = max( $sum['last'], $r['last'] );
			++$sum['read'];
		}
		$all = GuardNgin_Over::groups( $sum['list'] );
		GuardNgin_Over::remember( $all );
		$sum['groups'] = GuardNgin_Over::recent( $all );
		return $sum;
	}

	const LEFT = GuardNgin_Errors_Known::LEFT; // The old name.

	const FEW = GuardNgin_Errors_Known::FEW; // The old name.

	/** The old name of GuardNgin_Errors_Known::read(). */
	public static function read( $log, $now ) {
		return GuardNgin_Errors_Known::read( $log, $now );
	}

	/** The old name of GuardNgin_Errors_Known::messages(). */
	public static function messages( $log, $since ) {
		return GuardNgin_Errors_Known::messages( $log, $since );
	}

	/** The old name of GuardNgin_Errors_Known::mask(). */
	public static function mask( $text ) {
		return GuardNgin_Errors_Known::mask( $text );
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
		$jobs = _get_cron_array();
		if ( ! $jobs ) {
			// WordPress always has some.
			return array( $t::item( 'errors-timer', 'info', 'The list of timed jobs could not be read', 'WordPress always has some, so an empty list is no answer. GuardNgin tries again.' ) + array( 'unknown' => 'try' ), ...GuardNgin_Stops::points() );
		}
		foreach ( $jobs as $time => $hooks ) {
			if ( $time < time() - HOUR_IN_SECONDS ) {
				$late = array_merge( $late, array_keys( (array) $hooks ) );
				$old  = max( $old, time() - $time );
			}
		}
		$off = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		return array( $t::item( 'errors-timer', $old > DAY_IN_SECONDS ? 'ask' : 'ok', $old > DAY_IN_SECONDS ? 'The timer of WordPress is late: ' . round( $old / DAY_IN_SECONDS ) . ' days' : 'The timer of WordPress works', $late ? 'Waiting: ' . $t::join( array_unique( $late ), 5 ) . '.' . ( $off ? ' DISABLE_WP_CRON is on, so the server must start it.' : '' ) . ( $old > DAY_IN_SECONDS ? ' Ask the hosting company for a cron job that opens wp-cron.php of this website every 15 minutes.' : '' ) : '' ), ...GuardNgin_Stops::points() ); // lane round-dies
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
						$code = GuardNgin_Sight::text( $f->getPathname() );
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
