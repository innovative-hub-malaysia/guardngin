<?php
/**
 * What the log of PHP says: where it is, which errors are in it, whose they are, and their text without personal data. The check "errors" makes points of it.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Errors_Known
 */
class GuardNgin_Errors_Known {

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
}
