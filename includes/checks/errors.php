<?php
/**
 * Module: PHP errors and the timer of WordPress
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-guardngin-leftovers.php'; // lane log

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
	 * PHP error logs. An error counts only while it still happens: see GuardNgin_Over.
	 *
	 * @param GuardNgin_Job|null $job Place.
	 * @return array|null
	 */
	public static function logs( $job = null ) {
		$t     = 'GuardNgin_Tools';
		$job   = $job ? $job : new GuardNgin_Job();
		$out   = array();
		list( $files, $dark, $away ) = self::files();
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
		if ( $dark && ! $sum['groups'] ) {
			$out[] = $t::item( 'errors-php', 'info', 'The PHP error log could not be looked for', 'The hosting company has switched off ini_get, the function of PHP that says where it is. Ask them to switch it on.' . $other ) + array( 'unknown' => 'try' );
		} elseif ( ! $sum['groups'] && ( ! $sum['read'] || $away ) ) {
			$out[] = $t::item( 'errors-php', 'info', 'No PHP error log found', 'Either there was no error, or the hosting keeps the log in another place.' . $other ) + array( 'unknown' => 'never' );
		} elseif ( $sum['groups'] ) {
			// Would we see it when the error comes back? The command line can have other settings than the website.
			$blind = $dark || $away ? 'Newer errors can be in a log that GuardNgin cannot read.' : '';
			$blind = ! $blind && 'cli' !== PHP_SAPI && ! filter_var( GuardNgin_Sight::ask( 'ini_get', 'log_errors' ), FILTER_VALIDATE_BOOLEAN ) ? 'PHP does not write errors down now, so nobody sees whether they come back.' : $blind;
			$out   = GuardNgin_Over::items( $sum, $pages, $blind, $other, GuardNgin_Again::seen_at( 'errors', 'logs' ) );
		} else {
			$out[] = $t::item( 'errors-php', 'ok', 'No serious PHP errors in 7 days', trim( ( $sum['last'] ? 'Last one on the website ' . wp_date( 'Y-m-d H:i', $sum['last'] ) . '.' : '' ) . $other ) );
		}
		// lane log: GuardNgin closes it for visitors and deletes it when it is quiet, see GuardNgin_Leftovers.
		if ( GuardNgin_Sight::is_file( WP_CONTENT_DIR . '/debug.log' ) && ! GuardNgin_Leftovers::has_debug_log() ) {
			$out[] = $t::item( 'errors-debug-log', 'ask', 'wp-content/debug.log exists: ' . $t::mb( GuardNgin_Sight::ask( 'filesize', WP_CONTENT_DIR . '/debug.log' ) ), 'Visitors may be able to open it. Ask the hosting company for a copy, then to delete it, and to set WP_DEBUG_LOG to false in wp-config.php.' );
		}
		return $out;
	}

	/**
	 * Where the logs are.
	 *
	 * @return array Paths, dark = nobody can ask PHP where its log is, away = it is where no website may read.
	 */
	public static function files() {
		$files = array( ABSPATH . 'error_log', ABSPATH . 'wp-admin/error_log', WP_CONTENT_DIR . '/debug.log' );
		$main  = GuardNgin_Sight::ask( 'ini_get', 'error_log' );
		$dark  = null === $main;
		$main  = (string) $main;
		$away  = false;
		if ( path_is_absolute( $main ) && ! in_array( $main, $files, true ) ) {
			// Often a folder of the hosting company, that no website may read. That does not change, so it is no reason to try again.
			$away = 0 !== strpos( wp_normalize_path( $main ), wp_normalize_path( ABSPATH ) ) && GuardNgin_Sight::aside(
				static function () use ( $main ) {
					return GuardNgin_Sight::dark( $main );
				}
			);
			$files = array_merge( $files, $away ? array() : array( $main ) );
		}
		return array( $files, $dark, $away );
	}

	/**
	 * Requests of the last 7 days that stopped because their memory was full, and that had less than a website needs. PHP writes the size
	 * down: that is what this request really had, whoever has set it. For GuardNgin_Check_Php::room(). A log that cannot be read is no
	 * good news: the runner says that this step could not look.
	 *
	 * @param int  $need Bytes.
	 * @param bool $over Only those that had so much, or more, and stopped all the same.
	 * @return array n = how many, last = time of the last one, size = what that one had, in bytes.
	 */
	public static function full( $need, $over = false ) {
		$out   = array( 'n' => 0, 'last' => 0, 'size' => 0 );
		$files = GuardNgin_Sight::aside( array( __CLASS__, 'files' ) )[0]; // logs() says when nobody can ask PHP for the place.
		foreach ( $files as $f ) {
			$list = GuardNgin_Sight::is_file( $f ) && GuardNgin_Sight::readable( $f ) ? self::read( GuardNgin_Tools::tail( $f, 3 * MB_IN_BYTES ), time() )['list'] : array();
			foreach ( $list as $e ) {
				if ( $e['time'] > time() - WEEK_IN_SECONDS && preg_match( '~^Allowed memory size of (\d+) bytes exhausted~', $e['text'], $m ) && ( (int) $m[1] >= $need ) === $over ) {
					$out = array( 'n' => $out['n'] + 1 ) + ( $e['time'] >= $out['last'] ? array( 'last' => $e['time'], 'size' => (int) $m[1] ) : $out );
				}
			}
		}
		return $out;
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
			$r = self::read( GuardNgin_Tools::tail( $f, 3 * MB_IN_BYTES ), time() );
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

	/**
	 * lane slow. PHP writes this when something ends the request ("exit") at the moment in which a class is loaded: an error without a
	 * name. No code has failed. PHP 8.0 to 8.5.
	 */
	const LEFT = '~^During class fetch: Uncaught\s+in ~';

	/** So many of them in a day are requests that ended early. More are a page that ends there every time, and its visitors see an error. */
	const FEW = 5;

	/**
	 * Are there only so few of these entries that they do not count?
	 *
	 * @param array $m   Entries, see read().
	 * @param int   $now Time.
	 * @return bool
	 */
	private static function is_left( $m, $now ) {
		$n = 0;
		foreach ( $m as $l ) {
			$n += preg_match( self::LEFT, $l[3][0] ) && strtotime( $l[1][0] . ' ' . ( $l[2][0] ? $l[2][0] : 'UTC' ) ) > $now - DAY_IN_SECONDS ? 1 : 0;
		}
		return $n <= self::FEW;
	}

	/**
	 * Count the fatal errors in a log. Those that look like commands on the server, or like other programs, count apart.
	 *
	 * @param string $log Text.
	 * @param int    $now Time.
	 * @return array day, week, memory, last, text, times (of the week), list (of 90 days, for an error that comes once a week or
	 *               more seldom), other (in the week, not of the website).
	 */
	public static function read( $log, $now ) {
		$r     = array( 'day' => 0, 'week' => 0, 'memory' => 0, 'last' => 0, 'text' => '', 'other' => 0, 'times' => array(), 'list' => array() );
		$roots = self::roots();
		preg_match_all( '~^\[(\d{2}-\w{3}-\d{4} \d{2}:\d{2}:\d{2})(?: ([\w/+:-]+))?\] PHP (?:Fatal|Parse|Recoverable fatal) error:\s+(.*)$~m', $log, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		$left = self::is_left( $m, $now ); // lane slow
		foreach ( $m as $l ) {
			$at   = $l[0][1];
			$l    = array_column( $l, 0 );
			$time = strtotime( $l[1] . ' ' . ( $l[2] ? $l[2] : 'UTC' ) );
			if ( ! $time || ( $left && preg_match( self::LEFT, $l[3] ) ) ) {
				continue;
			}
			// The lines below belong to it, until the next one with a time.
			$end = preg_match( '~\n\[\d{2}-\w{3}-\d{4} ~', $log, $next, PREG_OFFSET_CAPTURE, $at ) ? $next[0][1] : strlen( $log );
			$entry = substr( $log, $at, min( $end - $at, 100000 ) );
			if ( ! self::is_ours( $entry, $roots ) ) {
				$r['other'] += $time > $now - WEEK_IN_SECONDS ? 1 : 0;
				continue;
			}
			if ( $time > $now - GuardNgin_Over::KEEP ) {
				$r['list'][] = array( 'time' => $time, 'text' => substr( self::mask( $l[3] ), 0, 220 ) ) + GuardNgin_Over::place( $entry );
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
	 * The messages of any kind in a log. In a log in the folders of WordPress a command on the server can be the only one that writes.
	 *
	 * @param string $log   Text.
	 * @param int    $since Time.
	 * @return array n = messages since then, text = the last one that is of the website, empty when there is none, php = the
	 *               last one of these that PHP itself wrote, time = its time, from = time of the first one in the text.
	 */
	public static function messages( $log, $since ) {
		$r     = array( 'n' => 0, 'text' => '', 'php' => '', 'time' => 0, 'from' => 0 );
		$roots = self::roots();
		foreach ( preg_split( '~^(?=\[\d{2}-\w{3}-\d{4} )~m', $log ) as $one ) {
			$time = preg_match( '~^\[(\d{2}-\w{3}-\d{4} \d{2}:\d{2}:\d{2})(?: ([\w/+:-]+))?\] (.*)~', $one, $m ) ? (int) strtotime( $m[1] . ' ' . ( $m[2] ? $m[2] : 'UTC' ) ) : 0;
			if ( ! $time ) {
				continue;
			}
			$r['from'] = $r['from'] ? $r['from'] : $time;
			if ( $time > $since ) {
				++$r['n'];
				if ( self::is_ours( rtrim( $one ), $roots ) ) {
					$r['text'] = $m[3];
					if ( preg_match( '~^PHP [A-Z][\w ]*:\s+\S~', $m[3] ) ) {
						$r['php']  = $m[3];
						$r['time'] = $time;
					}
				}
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
		foreach ( (array) GuardNgin_Sight::ask( 'get_included_files' ) as $file ) {
			// Libraries that the website keeps outside its own folder, often one folder higher.
			if ( 0 !== strpos( $file, 'phar://' ) && preg_match( '~[/\\\\]composer[/\\\\]autoload_real\.php$~', $file ) ) {
				$dir = dirname( $file, 2 );
				// This check can run through WP-CLI, and that has libraries of its own. Only when the website is in the same project they are shared.
				$cli = GuardNgin_Sight::aside(
					static function () use ( $dir ) {
						return GuardNgin_Sight::is_dir( $dir . '/wp-cli/wp-cli' ); // PHP has loaded a file from there, so it can look.
					}
				);
				if ( ! $cli || 0 === strpos( wp_normalize_path( ABSPATH ), trailingslashit( wp_normalize_path( dirname( $dir ) ) ) ) ) {
					$all[] = $dir;
				}
			}
		}
		foreach ( array( ABSPATH, WP_CONTENT_DIR, WP_CONTENT_DIR . '/themes', WP_PLUGIN_DIR, WPMU_PLUGIN_DIR ) as $dir ) {
			foreach ( GuardNgin_Sight::glob( untrailingslashit( $dir ) . '/*' ) as $path ) {
				GuardNgin_Sight::ask( 'is_link', $path ) ? $all[] = $path : null;
			}
		}
		$out = array();
		foreach ( $all as $dir ) {
			foreach ( array( $dir, GuardNgin_Sight::ask( 'realpath', $dir ) ) as $one ) {
				$one = $one ? untrailingslashit( wp_normalize_path( $one ) ) : '';
				if ( '' !== $one ) {
					$out[ $one ] = $one . '/';
				}
			}
		}
		// WordPress looks for wp-config.php one folder higher when there is none in its own.
		foreach ( GuardNgin_Sight::is_file( ABSPATH . 'wp-config.php' ) ? array() : array( dirname( ABSPATH ), GuardNgin_Sight::ask( 'realpath', dirname( ABSPATH ) ) ) as $dir ) {
			$dir ? $out[] = untrailingslashit( wp_normalize_path( $dir ) ) . '/wp-config.php' : null;
		}
		return array_values( $out );
	}

	/**
	 * Does this error come from the website? Not from a command on the server, and not from a program somewhere else on it.
	 * In doubt it does.
	 *
	 * Only places count: the file that stopped, and the files that called it. Never a word in the message or in a name: a
	 * plugin can have the folder wp-client-reports, and bring a part of WP-CLI along.
	 *
	 * @param string $entry Error with the lines below it.
	 * @param array  $roots See roots().
	 * @return bool
	 */
	private static function is_ours( $entry, $roots ) {
		$entry = str_replace( '\\', '/', $entry ); // Not wp_normalize_path(): that breaks phar://.
		// A file, also a packed one. "a.php(39) : eval()'d code" is code that a.php runs.
		$file = '(?:((?:phar://|/|[a-z]:/)[^\n]+?)(?:\(\d+\) : eval\(\)\'d code)*|(?:Command line|Standard input) code)';
		preg_match_all( '~^#\d+ ' . $file . '\(\d+\): ~mi', $entry, $calls );
		$end = '(?::\d+| on line \d+)[ \r]*$~mi';
		$place = null;
		if ( preg_match( '~^\s+thrown in ' . $file . $end, $entry, $m ) || preg_match( '~^\[[^\n]* in ' . $file . $end, $entry, $m ) ) {
			$place = isset( $m[1] ) ? $m[1] : ''; // Empty = code that was typed.
		}
		if ( self::is_command( null === $place ? $calls[1] : array_merge( array( $place ), $calls[1] ) ) ) {
			return false;
		}
		if ( null === $place || self::is_inside( $place, $roots ) ) {
			return true;
		}
		foreach ( $calls[1] as $call ) {
			if ( self::is_inside( $call, $roots ) ) {
				return true; // A library somewhere else on the server, but a file of the website has called it.
			}
		}
		// A file that is not there: the server may see the website under another path.
		return 0 !== strpos( $place, 'phar://' ) && ! GuardNgin_Sight::ask( 'realpath', $place ) && 1 === preg_match( '~/wp-(?:content|includes|admin)/|/(?:wp-[a-z-]+|xmlrpc)\.php$~', $place );
	}

	/**
	 * Was this a command on the server? Only clear marks count: code that somebody typed, or a file of WP-CLI, packed or
	 * not, anywhere in the list. The start can be missing: older PHP cuts the text off, and the hosting company can have a
	 * file of its own that starts WP-CLI.
	 *
	 * A timed job of the website is no command, also when the server starts it with WP-CLI: the same error would come there
	 * without it.
	 *
	 * @param array $files The file that stopped, and those that called it. The last one is the start. Empty = typed code.
	 * @return bool
	 */
	private static function is_command( $files ) {
		$has = static function ( $file ) use ( $files ) {
			return (bool) preg_grep( '~/' . $file . '\.php$~', $files );
		};
		if ( $has( 'ActionScheduler_WPCLI_QueueRunner' ) || ( $has( 'cron-command/src/Cron_Event_Command' ) && $has( 'wp-includes/class-wp-hook' ) ) ) {
			return false;
		}
		$plugins = '~/(?:wp-content|' . preg_quote( basename( WP_CONTENT_DIR ), '~' ) . ')/~';
		foreach ( $files as $file ) {
			if ( '' === $file ) {
				return true;
			}
			// The packed file can have any name, such as "wp". What a plugin brings along belongs to that plugin.
			if ( preg_match( '~^phar://(?:.*/)?(?:wp-cli[^/]*\.phar|vendor/wp-cli)/|/wp-cli/(?:php|[a-z0-9-]+-command/src)/~i', $file ) && ! preg_match( $plugins, $file ) ) {
				return true;
			}
		}
		return $files && 1 === preg_match( '~/wp-cli/php/(?:boot-fs|boot-phar|wp-cli)\.php$~', end( $files ) );
	}

	/**
	 * Is this a file of the website?
	 *
	 * @param string $file  Path.
	 * @param array  $roots See roots().
	 * @return bool
	 */
	private static function is_inside( $file, $roots ) {
		$file = (string) preg_replace( '~^phar://(?=/|[a-z]:/)~i', '', $file ); // A packed library of a plugin.
		$in   = static function ( $file ) use ( $roots ) {
			foreach ( $roots as $root ) {
				if ( 0 === strpos( $file, $root ) ) {
					return true;
				}
			}
			return false;
		};
		if ( $in( $file ) ) {
			return true;
		}
		$real = GuardNgin_Sight::ask( 'realpath', $file );
		return $real && $in( wp_normalize_path( $real ) );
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
