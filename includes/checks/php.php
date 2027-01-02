<?php
/**
 * Module: PHP version, values and modules
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-guardngin-site.php';

// In the request that updates GuardNgin the list of classes is still the one of the version before.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-rights.php';
require_once dirname( __DIR__ ) . '/class-guardngin-sight.php';
require_once dirname( __DIR__ ) . '/class-guardngin-memory.php'; // lane memory
require_once dirname( __DIR__ ) . '/class-guardngin-values.php'; // lane values
require_once dirname( __DIR__ ) . '/class-guardngin-phpwas.php'; // lane 155

/**
 * Class GuardNgin_Check_Php
 */
class GuardNgin_Check_Php {

	const TOKEN = 'guardngin_php_token';

	/** Transient, only on the command line: what the website gave run(), for memory(). That one can be in the next request. See has(). */
	const TOLD = 'guardngin_php_memory';

	/** What a page for visitors has since GuardNgin_Memory has changed something. This request itself has what it got at its start. @var string|null */
	public static $told = null;

	/** So much memory a website needs. */
	const MEMORY = '256M';

	/**
	 * Steps in order. lane memory: the second one.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'run', 'memory' );
	}

	/**
	 * Version, values and modules.
	 *
	 * @return array
	 */
	public static function run() {
		$security = GuardNgin_Runner::load( 'security' );
		$list     = $security::prepends();
		foreach ( array_keys( $list ) as $path ) {
			if ( ! GuardNgin_Sight::can( ...( path_is_absolute( $path ) ? array( 'is_link', 'is_executable' ) : array( 'stream_resolve_include_path', 'ini_get' ) ) ) ) {
				unset( $list[ $path ] ); // Nobody can look for it, and the runner says so.
			}
		}
		$files = self::judge_prepends( $list, array( $security, 'there' ) );
		$v     = self::web_values();
		if ( ! $v ) {
			return array_merge( $files, array( GuardNgin_Tools::item( 'php-values', 'info', 'PHP of the website could not be read', 'The command line can use another PHP version than the website. Open the GuardNgin dashboard and check there.' ) + array( 'unknown' => 'try' ) ) );
		}
		foreach ( isset( $v['off'] ) ? (array) $v['off'] : array() as $name ) {
			GuardNgin_Sight::miss( 'files', $name . '()' ); // Switched off in the PHP of the website. This one can have it.
		}
		$v['firewall'] = $v['prepend'] ? $security::firewall_of( $v['prepend'] ) : $v['prepend'];
		'cli' === PHP_SAPI && set_transient( self::TOLD, self::said( $v ), HOUR_IN_SECONDS ); // lane memory
		$v['since'] = GuardNgin_Phpwas::look( $v ); // lane 155
		return array_merge( $files, self::judge( $v ) );
	}

	/**
	 * The memory of PHP, a point of its own: when it is full, a page stops half-way. Every night, and only from the log and from a value that
	 * is there already. The website gets a request for it only on the command line, see has().
	 *
	 * Too low: GuardNgin_Memory raises it, at once and in a request of its own.
	 *
	 * @return array One item, or none.
	 */
	public static function memory() {
		$was    = GuardNgin_Runner::results();
		$was    = array_column( isset( $was['php']['items'] ) ? $was['php']['items'] : array(), null, 'id' );
		$was    = isset( $was['php-memory'] ) ? $was['php-memory'] : array();
		$errors = GuardNgin_Runner::load( 'errors' );
		if ( ! method_exists( $errors, 'full' ) ) {
			return array_filter( array( $was ) ); // In the request of an update this class can still be the one of the version before.
		}
		list( $has, $locked ) = self::has( $was );
		if ( null === $has ) {
			GuardNgin_Sight::miss( 'files', 'ini_get' . '()' ); // Only its name. The test for calls of PHP would take it for one.
		}
		$need = GuardNgin_Tools::bytes( self::MEMORY );
		// In the request of an update the timer for it is not there yet.
		$help = class_exists( 'GuardNgin_Schedule', false ) && defined( 'GuardNgin_Schedule::MEMORY' ) ? GuardNgin_Memory::help( $locked ) : '';
		$out  = self::room( false === $has ? null : $has, $errors::full( $need ) + ( 'in' === $help ? array( 'over' => $errors::full( $need, true ) ) : array() ), isset( $was['fine'] ) ? (int) $was['fine'] : 0, $help );
		if ( 'fix' === $help && $out && 'fix' === $out[0]['status'] ) {
			GuardNgin_Memory::plan();
		}
		return $out;
	}

	/**
	 * What the website said about its memory.
	 *
	 * @param array $v Answer, see ask().
	 * @return array Value, null = the hosting company has switched off the function that says it. And has that company locked it?
	 */
	private static function said( $v ) {
		return array( isset( $v['memory_limit'] ) ? (string) $v['memory_limit'] : null, ! empty( $v['memory']['locked'] ) );
	}

	/**
	 * How much memory does a page for visitors have? The command line has settings of its own, so there it is what the website said: in the
	 * step before this one, or at the last look. Was that too low, the website is asked again: somebody can have raised it since, and the step
	 * before this one comes only once a week. The same when GuardNgin had raised it, and its change is gone.
	 *
	 * @param array $was  The point as it was at the last look.
	 * @param bool  $line Is this the command line?
	 * @return array Value, null = the hosting company has switched off the function that says it, false = nobody has asked yet. And has that
	 *               company locked it?
	 */
	private static function has( $was, $line = 'cli' === PHP_SAPI ) {
		if ( null !== self::$told ) {
			return array( self::$told, ! empty( $was['locked'] ) );
		}
		if ( ! $line ) {
			return array( defined( 'GUARDNGIN_MEMORY' ) ? GUARDNGIN_MEMORY : false, GuardNgin_Memory::is_locked() );
		}
		$told = get_transient( self::TOLD );
		if ( is_array( $told ) && isset( $told[1] ) ) {
			delete_transient( self::TOLD );
			return $told;
		}
		$last = array( isset( $was['has'] ) ? (string) $was['has'] : false, ! empty( $was['locked'] ) );
		$gone = ! empty( $was['own'] ) && ! GuardNgin_Memory::is_in();
		$v    = $last[0] && ( $gone || GuardNgin_Tools::bytes( $last[0] ) < GuardNgin_Tools::bytes( self::MEMORY ) ) ? self::web_values() : array();
		return $v ? self::said( $v ) : $last;
	}

	/**
	 * What to say about the memory. Only what is known:
	 *
	 * The value is the one that a request has when GuardNgin is loaded. It comes from the server, from wp-config.php, and from the plugins
	 * that are loaded before GuardNgin. Too low is too low for every page.
	 *
	 * The log says how much a request had that stopped, and not which request it was. When the value is high enough, and a newer line has
	 * less, only some requests have less: a command on the server with settings of its own, or a page where something changes the memory.
	 * Nobody can see here which one it is, so that is no emergency. A line from before the value was high enough is over.
	 *
	 * When nobody can ask for the value, only the line itself is known. It counts for a day: nobody would see that the memory is higher now. So
	 * it is something to do, and no emergency.
	 *
	 * As long as GuardNgin is about to raise it, nobody has to do anything. When that did not work, it is as if GuardNgin could not do it. In a
	 * network the main website says when it is urgent.
	 *
	 * @param string|null $has  Value, null = not known. So are an empty one and 0.
	 * @param array       $full See GuardNgin_Check_Errors::full(). over = the same for requests that had enough, and it was full all the same.
	 * @param int         $fine Since when the value is high enough, 0 = it was not at the last look.
	 * @param string      $help What GuardNgin can do, see GuardNgin_Memory::help(). Empty = nothing.
	 * @return array One item, or none. For the next look: has, locked, own = GuardNgin has raised it, and fine = since when.
	 */
	public static function room( $has, $full, $fine = 0, $help = '' ) {
		$t    = 'GuardNgin_Tools';
		$need = $t::bytes( self::MEMORY );
		$is   = null === $has ? 0 : $t::bytes( $has );
		$mb   = static function ( $bytes ) {
			return max( 1, (int) round( $bytes / MB_IN_BYTES ) ) . ' MB';
		};
		$last  = $full['n'] ? wp_date( 'Y-m-d H:i', $full['last'] ) : '';
		$often = $full['n'] . ( 1 === $full['n'] ? ' time' : ' times' ) . ', last on ' . $last . '.';
		$ask   = 'Ask the hosting company to raise memory_limit to ' . self::MEMORY;
		$where = ', for the PHP version the website uses. Many hosting panels have a page for this.';
		if ( $is <= 0 ) {
			return $full['n'] && $full['last'] > time() - DAY_IN_SECONDS ? array( $t::item( 'php-memory', 'ask', 'PHP stopped because its memory was full at ' . $mb( $full['size'] ), 'In the last 7 days that happened ' . $often . ' GuardNgin cannot see how much memory a page has now. When it does not happen again, this point goes away after a day. ' . $ask . $where ) + GuardNgin_Ignored::exact( array( $mb( $full['size'] ) ) ) ) : array();
		}
		$keep = array( 'has' => (string) $has ) + ( 'locked' === $help ? array( 'locked' => true ) : array() ) + ( 'in' === $help ? array( 'own' => true ) : array() );
		if ( $is < $need ) {
			$page  = 'A page for visitors has ' . $mb( $is ) . ', and the website needs ' . $mb( $need ) . '. ' . ( $full['n'] ? 'In the last 7 days the memory was full ' . $often . ' A page or a job stops half-way then' : 'A page that needs more stops half-way' ) . ', and a visitor gets an error page. ';
			$own   = in_array( $help, array( 'fix', 'off' ), true );
			$why   = array(
				'locked' => 'The hosting company has locked this value, so GuardNgin cannot raise it. ',
				'in'     => 'GuardNgin has raised it, and the server does not give a page more. ',
				'main'   => 'GuardNgin raises it from the main website of this network, for all websites in it. Did that not help? ',
			);
			$keep += ( $full['n'] && ! in_array( $help, array( 'fix', 'main' ), true ) ? array( 'now' => true ) : array() ) + GuardNgin_Ignored::exact( array( $mb( $is ) ) );
			// GuardNgin_Fixes::PROMISES knows the sentence of GuardNgin.
			return array( $t::item( 'php-memory', $own ? 'fix' : 'ask', ( $full['n'] ? 'PHP memory was full, and it is too low: ' : 'PHP memory is too low: ' ) . $mb( $is ), $page . ( $own ? 'GuardNgin raises it by itself and tests the website.' : ( isset( $why[ $help ] ) ? $why[ $help ] : '' ) . $ask . $where ), $own ? GuardNgin_Memory::FIX : '' ) + $keep );
		}
		$keep += array( 'fine' => $fine ? $fine : time() );
		$now   = PHP_INT_MAX === $is ? 'There is no limit now.' : 'Now it has ' . $mb( $is ) . '.';
		// PHP reads a changed .user.ini again after 5 minutes.
		$after = $fine ? $fine + 10 * MINUTE_IN_SECONDS : PHP_INT_MAX;
		if ( ! empty( $full['over']['n'] ) && $full['over']['last'] > $after && $full['last'] <= $after ) {
			$n = $full['over']['n'];
			return array( $t::item( 'php-memory', 'ask', 'Some requests need more than ' . $mb( $full['over']['size'] ) . ' of PHP memory', 'GuardNgin has raised the memory, and some requests stopped all the same because it was full. In the last 7 days that happened ' . $n . ( 1 === $n ? ' time' : ' times' ) . ', last on ' . wp_date( 'Y-m-d H:i', $full['over']['last'] ) . '. GuardNgin does not go higher by itself: a page that needs so much has a fault most of the time. The error log names the file where it stopped. Ask a developer to look at it. This point goes away 7 days after the last time.' ) + $keep + GuardNgin_Ignored::exact( array( $mb( $full['over']['size'] ) ) ) );
		}
		if ( ! $full['n'] ) {
			return array( $t::item( 'php-memory', 'ok', 'PHP memory', $now ) + $keep );
		}
		if ( $full['last'] > $after ) {
			return array( $t::item( 'php-memory', 'ask', 'Some requests had too little PHP memory: ' . $mb( $full['size'] ), 'They stopped because their memory was full. In the last 7 days that happened ' . $often . ' GuardNgin itself ' . ( PHP_INT_MAX === $is ? 'has no limit' : 'has ' . $mb( $is ) ) . ', and it cannot see which requests have less: it can be a page, or a command on the server with settings of its own. ' . $ask . ' for both. This point goes away 7 days after the last time.' ) + $keep + GuardNgin_Ignored::exact( array( $mb( $full['size'] ) ) ) );
		}
		return array( $t::item( 'php-memory', 'info', 'PHP memory was full at ' . $mb( $full['size'] ) . ', and there is more now', 'That was last on ' . $last . '. ' . $now . ' GuardNgin looks again, and this line goes away 7 days after the last time.' ) + $keep );
	}

	/**
	 * A file that PHP must load before every page, but that is not there: PHP then stops every page. This happens after
	 * a move to another server.
	 *
	 * @param array    $list  Path => settings file with the line.
	 * @param callable $there Is the file there? Null = PHP may not look.
	 * @return array
	 */
	public static function judge_prepends( $list, $there ) {
		$t    = 'GuardNgin_Tools';
		$gone = array();
		$dark = array();
		foreach ( $list as $path => $in ) {
			$is = $there( $path );
			if ( false === $is ) {
				$gone[] = basename( $path ) . ' in ' . $in;
			} elseif ( null === $is ) {
				$dark[] = basename( $path ) . ' in ' . $in;
			}
		}
		if ( ! $gone && ! $dark ) {
			return array();
		}
		return array( $t::item( 'php-prepend-missing', 'ask', $gone ? 'PHP must load a file that does not exist' : 'PHP must load a file that GuardNgin may not look for', $t::join( array_merge( $gone, $dark ) ) . ' (auto_prepend_file). ' . ( $gone ? 'When the server follows this line, the whole website stops. ' : '' ) . 'Usually the old folder of a firewall, from before a move to another server. Ask the hosting company to check the path in this line, and to correct it or take the line out.' ) );
	}

	/**
	 * Compare the values with the standard. About a value that nobody could ask for (null) it says nothing: the runner does.
	 *
	 * @param array $v Values from values().
	 * @return array
	 */
	public static function judge( $v ) {
		$out = array();
		$t   = 'GuardNgin_Tools';
		$ver = $v['version'];
		if ( version_compare( $ver, '8.3', '<' ) ) {
			$out[] = $t::item( 'php-version', 'ask', 'PHP ' . $ver . ' is too old', 'Make a backup, then ask the hosting company to change this website to PHP 8.3 or 8.4. Ask them to keep the PHP values and modules the same, because each version has its own.' );
		} elseif ( version_compare( $ver, '8.5', '>=' ) ) {
			$out[] = $t::item( 'php-version', 'info', 'PHP ' . $ver . ' is newer than the recommended version', 'Recommended is 8.3 or 8.4. When a plugin does not work with it, ask the hosting company to change the version.' );
		} else {
			$out[] = $t::item( 'php-version', 'ok', 'PHP ' . $ver );
		}
		$out[] = GuardNgin_Values::point( $v ); // lane values

		$on = static function ( $x ) {
			return in_array( strtolower( trim( (string) $x ) ), array( '1', 'on', 'yes', 'true', 'stdout' ), true );
		};
		$out[] = null === $v['display_errors'] ? null : $t::item( 'php-display-errors', $on( $v['display_errors'] ) ? 'ask' : 'ok', $on( $v['display_errors'] ) ? 'PHP errors are shown to visitors' : 'PHP errors are hidden from visitors', $on( $v['display_errors'] ) ? 'Ask the hosting company to set display_errors to Off.' : '' );
		$out[] = null === $v['log_errors'] ? null : $t::item( 'php-log-errors', $on( $v['log_errors'] ) ? 'ok' : 'ask', $on( $v['log_errors'] ) ? 'PHP errors are written to a log' : 'PHP errors are not written to a log', $on( $v['log_errors'] ) ? '' : 'Ask the hosting company to set log_errors to On, or problems stay invisible.' );
		if ( $on( $v['zlib.output_compression'] ) ) {
			$out[] = $t::item( 'php-zlib', 'info', 'PHP compresses the pages itself', 'Ask the hosting company whether the web server compresses them already. If it does, they can turn zlib.output_compression off.' );
		}
		// Whether opcache is on is a value too.
		$dark    = null === $v['modules'] || ( array_key_exists( 'opcache', $v ) && null === $v['opcache'] );
		$missing = null === $v['modules'] ? array() : array_diff( array( 'imagick', 'opcache', 'igbinary', 'sodium' ), $v['modules'], $dark ? array( 'opcache' ) : array() );
		$out[]   = $dark && ! $missing ? null : $t::item( 'php-modules', $missing ? 'ask' : 'ok', $missing ? 'PHP modules missing: ' . implode( ', ', $missing ) : 'PHP modules', $missing ? 'Ask the hosting company to turn them on. Many hosting panels have a page for this.' : 'imagick, opcache, igbinary and sodium are on.' );
		if ( in_array( 'xdebug', (array) $v['modules'], true ) ) {
			$out[] = $t::item( 'php-xdebug', 'ask', 'xdebug is on', 'This is a tool for developers. It makes a live website slow. Ask the hosting company to turn it off.' );
		}
		$out = array_values( array_filter( $out ) );
		if ( ! empty( $v['since'] ) ) {
			// lane 155: what a change of the version took away stands where a person looks for it.
			$is = array_column( $out, 'status', 'id' );
			$at = isset( $is['php-values'] ) && 'ok' !== $is['php-values'] ? 'php-values' : ( isset( $is['php-modules'] ) && 'ask' === $is['php-modules'] ? 'php-modules' : 'php-version' );
			$n  = array_search( $at, array_column( $out, 'id' ), true );

			$out[ $n ]['detail'] = trim( $out[ $n ]['detail'] . ' ' . $v['since'] );
		}
		if ( null === $v['prepend'] || ( array_key_exists( 'firewall', $v ) && null === $v['firewall'] ) ) {
			return $out; // Whether there is such a file, or whose it is, nobody knows.
		}
		if ( ! empty( $v['firewall'] ) ) {
			$out[] = $t::item( 'php-prepend', 'ok', 'The firewall of ' . $v['firewall'] . ' is loaded before every page' );
		} elseif ( $v['prepend'] && 'none' !== strtolower( $v['prepend'] ) ) {
			// Without a folder in the setting PHP looks for the file in several places.
			$file  = GuardNgin_Sight::ask( 'stream_resolve_include_path', $v['prepend'] );
			$out[] = $t::item( 'php-prepend', 'ask', 'A file is loaded before every page', basename( $v['prepend'] ) . ' (auto_prepend_file). Usually a firewall, but a hacker can use this too. Ask the hosting company what is in this file, and who made it.' ) + GuardNgin_Ignored::exact( array( $v['prepend'] ), array( $file ? $file : $v['prepend'] ) );
		}
		return $out;
	}

	/**
	 * Values as they are set for this PHP.
	 *
	 * Some code changes a value while it runs, so the configured value is taken, not the running one.
	 *
	 * memory_limit is the one from the moment when GuardNgin was loaded. After that WordPress raises it to 256M, but only for the timer
	 * (wp-cron.php) and for wp-admin, so these two would never see what visitors have. The text in .user.ini does not count for it: where
	 * the hosting company does not let a website change the memory, 256M can stand there, and nobody has it.
	 *
	 * @param string $sapi How PHP runs here. As a module of Apache it never reads .user.ini, and then its text says nothing.
	 * @return array Value => text. Null = nobody can ask for it, because the hosting company has switched off a function of PHP. Which
	 *               ones: off.
	 */
	public static function values( $sapi = PHP_SAPI ) {
		require_once __DIR__ . '/security.php';
		$own = true === GuardNgin_Check_Security::reads( '.user.ini', $sapi ) && GuardNgin_Sight::readable( ABSPATH . '.user.ini' ) ? GuardNgin_Sight::ask( 'parse_ini_file', ABSPATH . '.user.ini', false, INI_SCANNER_RAW ) : array();
		$own = is_array( $own ) ? $own : array();
		$get = static function ( $k ) {
			$is = GuardNgin_Sight::ask( 'ini_get', $k );
			return null === $is ? null : (string) $is;
		};
		$ini = GuardNgin_Sight::ask( 'ini_get_all' );
		$out = array( 'version' => PHP_VERSION );
		foreach ( array( 'memory_limit', 'post_max_size', 'upload_max_filesize', 'max_input_time', 'max_input_vars', 'max_execution_time', 'display_errors', 'log_errors', 'zlib.output_compression' ) as $k ) {
			if ( 'memory_limit' === $k && defined( 'GUARDNGIN_MEMORY' ) && null !== GUARDNGIN_MEMORY ) {
				$out[ $k ] = GUARDNGIN_MEMORY;
			} elseif ( isset( GuardNgin_Values::NEED[ $k ] ) && 'max_execution_time' !== $k ) {
				$out[ $k ] = $get( $k ); // lane values: no code can change these, so this is what a page really has. The text in .user.ini can be without effect.
			} elseif ( 'max_execution_time' === $k && defined( 'GUARDNGIN_TIME' ) && null !== GUARDNGIN_TIME ) {
				$out[ $k ] = GUARDNGIN_TIME; // lane values
			} elseif ( isset( $own[ $k ] ) ) {
				$out[ $k ] = $own[ $k ];
			} elseif ( in_array( $k, array( 'max_execution_time', 'display_errors', 'log_errors' ), true ) && ( null === $ini || isset( $ini[ $k ] ) ) ) {
				$out[ $k ] = null === $ini ? null : (string) $ini[ $k ]['global_value'];
			} else {
				$out[ $k ] = $get( $k );
			}
		}
		$mods           = GuardNgin_Sight::ask( 'get_loaded_extensions' );
		$mods           = null === $mods ? null : array_map( 'strtolower', $mods );
		$out['modules'] = null === $mods ? null : array_values( array_intersect( array( 'imagick', 'igbinary', 'sodium', 'xdebug' ), $mods ) );
		$out['opcache'] = null === $mods ? null : ( in_array( 'zend opcache', $mods, true ) ? $get( 'opcache.enable' ) : '' );
		if ( $out['opcache'] ) {
			$out['modules'][] = 'opcache';
		}
		$out['prepend'] = $get( 'auto_prepend_file' );
		$out['every']   = $get( 'user_ini.cache_ttl' ); // lane security-switch: so many seconds can a process still have the old file.
		$out['off']     = array();
		foreach ( array( 'ini_get', 'ini_get_all', 'get_loaded_extensions' ) as $name ) {
			function_exists( $name ) ? null : $out['off'][] = $name;
		}
		return $out;
	}

	/**
	 * Values of the PHP that serves the website. From the command line this asks the website itself, with a key that works once.
	 *
	 * @return array Empty when it could not be read.
	 */
	private static function web_values() {
		if ( 'cli' !== PHP_SAPI ) {
			return self::values() + array( 'values' => GuardNgin_Values::here() ); // lane values
		}
		return GuardNgin_Site::readonly() ? array() : self::ask();
	}

	/** lane slow: the code of the last answer to ask(). 0 = none in that time. @var int */
	public static $code = 0;

	/**
	 * Ask the website in a new request.
	 *
	 * @param int $seconds Wait so long. lane slow: an answer of 20 seconds was seen.
	 * @return array Values, login_keys = does All-In-One Security add something to the login keys?, rights = as which user
	 *               does PHP run, see GuardNgin_Rights::me(), and memory, see GuardNgin_Memory::here(). Empty = no answer.
	 */
	public static function ask( $seconds = GuardNgin_Pace::MOST ) {
		self::$code = 0;
		if ( GuardNgin_Pace::is_late( $seconds ) ) {
			GuardNgin_Pace::$silent = true; // lane slow
			return array();
		}
		$key = wp_generate_password( 40, false );
		// Not wp_hash(): the login keys can be other ones in the new request.
		set_transient( self::TOKEN, hash( 'sha256', $key ), MINUTE_IN_SECONDS );
		$r = GuardNgin_Pace::ask(
			static function ( $seconds ) use ( $key ) {
				return wp_remote_post( admin_url( 'admin-ajax.php' ), array( 'timeout' => $seconds, 'redirection' => 0, 'body' => array( 'action' => 'guardngin_php', 'key' => $key ) ) );
			},
			$seconds
		);
		delete_transient( self::TOKEN );
		self::$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		GuardNgin_Pace::$silent = GuardNgin_Pace::$silent || ! self::$code;
		$v = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
		// lane standard: names of headers of a proxy. None proves nothing: the server can reach itself past the proxy.
		! empty( $v['proxy'] ) && GuardNgin_Standard_Proxy::keep( $v['proxy'] );
		return is_array( $v ) && isset( $v['version'] ) && array_key_exists( 'modules', $v ) ? $v : array();
	}

	/**
	 * The answer for ask().
	 */
	public static function answer() {
		$want = get_transient( self::TOKEN );
		$key  = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- one-time key instead.
		if ( ! $want || ! $key || ! hash_equals( (string) $want, hash( 'sha256', $key ) ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		// The key works once (lane 155). ask() deletes it when it has the answer. Deleted here, it would not notice that, and could not ask again.
		set_transient( self::TOKEN, 'used', MINUTE_IN_SECONDS );
		wp_send_json( self::values() + array( 'login_keys' => GuardNgin_Login_Keys::works(), 'rights' => GuardNgin_Rights::me(), /* lane standard */ 'proxy' => GuardNgin_Standard_Proxy::read( $_SERVER, false ), 'memory' => GuardNgin_Memory::here() /* lane memory */, 'values' => GuardNgin_Values::here() /* lane values */ ) );
	}
}
