<?php
/**
 * lane loader. Loader files in wp-content that a cache plugin from wordpress.org writes: advanced-cache.php, object-cache.php and db.php.
 *
 * These plugins copy a file of their own folder, byte for byte. So the file is known when it is the same as that one, and a new version of the
 * plugin needs no new sum here. A name or a comment in it proves nothing, and one other letter makes it a file that nobody knows.
 *
 * Whoever can change wp-content can change the folder of the plugin too. So when the check of the plugins has the list of wordpress.org for
 * this version, the file must be in that list as well.
 *
 * WP Rocket, WP-Optimize, Breeze, Cache Enabler, the SQLite plugin and the memcached file of Speed Optimizer put the file together from parts,
 * so there is nothing to compare: see WRITTEN. WP Fastest Cache and Autoptimize have none.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Loader
 */
class GuardNgin_Loader {

	/** Option: folder of a plugin => version, files = name => sums of wordpress.org, only the files of FROM. */
	const OPTION = 'guardngin_loader';

	/** File in wp-content => plugin => its own copy of it. */
	const FROM = array(
		'advanced-cache.php' => array(
			'wp-super-cache/wp-cache.php'                => 'advanced-cache.php',
			'w3-total-cache/w3-total-cache.php'          => 'wp-content/advanced-cache.php',
			'hummingbird-performance/wp-hummingbird.php' => 'core/advanced-cache.php',
			'sg-cachepress/sg-cachepress.php'            => 'templates/advanced-cache.tpl',
		),
		'object-cache.php'   => array(
			'w3-total-cache/w3-total-cache.php'   => 'wp-content/object-cache.php',
			'litespeed-cache/litespeed-cache.php' => 'lib/object-cache.php',
			'redis-cache/redis-cache.php'         => 'includes/object-cache.php',
		),
		'db.php'             => array(
			'w3-total-cache/w3-total-cache.php' => 'wp-content/db.php',
			'query-monitor/query-monitor.php'   => 'wp-content/db.php',
		),
	);

	const NAMES = array(
		'wp-super-cache/wp-cache.php'                => 'WP Super Cache',
		'w3-total-cache/w3-total-cache.php'          => 'W3 Total Cache',
		'hummingbird-performance/wp-hummingbird.php' => 'Hummingbird',
		'sg-cachepress/sg-cachepress.php'            => 'Speed Optimizer',
		'litespeed-cache/litespeed-cache.php'        => 'LiteSpeed Cache',
		'redis-cache/redis-cache.php'                => 'Redis Object Cache',
		'query-monitor/query-monitor.php'            => 'Query Monitor',
	);

	/** Put together by the plugin itself: plugin => file, a word in it, name. It counts while the plugin is on and is_bad() finds nothing. */
	const WRITTEN = array(
		'wp-rocket/wp-rocket.php'              => array( 'advanced-cache.php', 'WP[ _-]?Rocket', 'WP Rocket' ),
		'wp-optimize/wp-optimize.php'          => array( 'advanced-cache.php', 'WP-Optimize advanced-cache\\.php', 'WP Optimize' ),
		'breeze/breeze.php'                    => array( 'advanced-cache.php', 'BREEZE_ADVANCED_CACHE', 'Breeze' ),
		'cache-enabler/cache-enabler.php'      => array( 'advanced-cache.php', 'Cache[ _]Enabler', 'Cache Enabler' ),
		'sg-cachepress/sg-cachepress.php'      => array( 'object-cache.php', 'Memcache', 'Speed Optimizer' ),
		'sqlite-database-integration/load.php' => array( 'db.php', 'SQLite', 'SQLite' ),
	);

	/** What is in a loader file whose name alone proves nothing: word => plugin, its name. The first one counts. */
	const WORDS = array(
		'WP[ _-]?Rocket'                            => array( 'wp-rocket/wp-rocket.php', 'WP Rocket' ),
		'LiteSpeed'                                 => array( 'litespeed-cache/litespeed-cache.php', 'LiteSpeed' ),
		'W3TC|W3 Total Cache'                       => array( 'w3-total-cache/w3-total-cache.php', 'W3 Total Cache' ),
		'WP[ _-]?Super[ _-]?Cache|WPCACHEHOME'      => array( 'wp-super-cache/wp-cache.php', 'WP Super Cache' ),
		'Hummingbird|WPHB_'                         => array( 'hummingbird-performance/wp-hummingbird.php', 'Hummingbird' ),
		'SiteGround|SG_?Optimizer|SG_?CachePress'   => array( 'sg-cachepress/sg-cachepress.php', 'Speed Optimizer' ),
		'WP-Optimize'                               => array( 'wp-optimize/wp-optimize.php', 'WP Optimize' ),
		'BREEZE_'                                   => array( 'breeze/breeze.php', 'Breeze' ),
		'Cache[ _]Enabler'                          => array( 'cache-enabler/cache-enabler.php', 'Cache Enabler' ),
		'Redis'                                     => array( 'redis-cache/redis-cache.php', 'Redis' ),
		'Memcache'                                  => array( '', 'Memcache' ),
		'Query[ _-]?Monitor'                        => array( 'query-monitor/query-monitor.php', 'Query Monitor' ),
		'SQLite'                                    => array( 'sqlite-database-integration/load.php', 'SQLite' ),
	);

	/** Names of functions that run what they get. */
	const CALLS = 'assert|create_function|system|exec|shell_exec|passthru|popen|proc_open|pcntl_exec|call_user_func(?:_array)?';

	/** What a visitor sends. The name of the website is in HTTP_HOST, and some loaders ask for it. */
	const SENT = '(?:\$_(?:POST|GET|REQUEST|COOKIE|FILES)\b|\$_SERVER\s*\[\s*["\']HTTP_(?!HOST\b)|php://input|\bgetallheaders\b)';

	/** More that a visitor decides. For a function that gets a value, and the value comes from another line. */
	const READS = self::SENT . '|\$_SERVER\s*\[\s*(?:\$|["\'](?:QUERY_STRING|REQUEST_URI|PATH_INFO|PHP_AUTH_))|\b(?:filter_input(?:_array)?|apache_request_headers)\s*\(';

	/** A larger file is never read, and nobody knows it. The largest real one has 120 KB. */
	const MAX = 2 * MB_IN_BYTES;

	/**
	 * Is this file too large for a loader file?
	 *
	 * @param string $file Path.
	 * @return bool
	 */
	public static function is_big( $file ) {
		return GuardNgin_Sight::ask( 'filesize', $file ) > self::MAX;
	}

	/**
	 * What is known about a loader file that is not the copy of its plugin?
	 *
	 * @param string $name File in wp-content.
	 * @param string $text All of it.
	 * @return array Name of the plugin or what it is, and is it fine? A name that is not fine is something to look at and no sign of a break-in.
	 *               No name = a sign: nobody knows it, or there is bad code in it.
	 */
	public static function judge( $name, $text ) {
		if ( self::is_guard( $name, $text ) ) {
			return array( 'GuardNgin', true );
		}
		if ( self::is_empty( $text ) ) {
			return array( 'empty', true ); // So WP Rocket and WP-Optimize leave it when somebody switches them off.
		}
		// The same as the copy of the plugin, and wordpress.org has another one: nobody did that by mistake.
		if ( self::is_bad( $text ) || false === self::whose( $name ) ) {
			return array( '', false );
		}
		foreach ( self::WRITTEN as $plugin => $one ) {
			if ( $one[0] === $name && preg_match( '~' . $one[1] . '~i', $text ) && GuardNgin_Tools::active( $plugin ) ) {
				if ( 'wp-rocket/wp-rocket.php' === $plugin && false === GuardNgin_Watch::knows_rocket( $text ) ) {
					continue; // WP Rocket says what it writes, and it did not write this.
				}
				return array( $one[2], true );
			}
		}
		foreach ( self::WORDS as $word => $one ) {
			if ( ! preg_match( '~' . $word . '~i', $text ) ) {
				continue;
			}
			if ( $one[0] && GuardNgin_Sight::gone( WP_PLUGIN_DIR . '/' . dirname( $one[0] ) . '/' ) ) {
				return array( $one[1] . ', but that plugin is gone', false );
			}
			return array( $one[1] . ( $one[0] && ! GuardNgin_Tools::active( $one[0] ) ? ', but that plugin is off' : ', but GuardNgin cannot match it' ), false );
		}
		return array( '', false );
	}

	/**
	 * lane deletions-safe: is this our own guard, letter for letter? It lies in wp-content during an update, and while a plugin or theme is
	 * being deleted. That can be some minutes, and a round can come in between.
	 *
	 * @param string $name Its name in wp-content.
	 * @param string $text All of it.
	 * @return bool
	 */
	public static function is_guard( $name, $text ) {
		return 'fatal-error-handler.php' === $name && '' !== $text && GuardNgin_Sight::ask( 'file_get_contents', __DIR__ . '/guard.php' ) === $text;
	}

	/**
	 * Is there nothing in this file, or only comments?
	 *
	 * @param string $text All of it.
	 * @return bool
	 */
	private static function is_empty( $text ) {
		return 1 === preg_match( '~\A\s*+(?:<\?php(?:\s++|(?://|#(?!\[))[^\n\r?]*+|/\*.*?\*/)*+)?+\z~s', $text );
	}

	/**
	 * Does this loader file do what a break-in does? It runs code that was hidden or that a visitor sends, or it loads a file from another
	 * server. No cache plugin does one of these. What the look at the database knows counts here too, see GuardNgin_Check_Hacked::RUNS.
	 *
	 * @param string $text All of it.
	 * @return bool Yes also when PHP gave up.
	 */
	public static function is_bad( $text ) {
		GuardNgin_Runner::load( 'hacked' ); // For RUNS: a website loads a check only when it runs.
		$code = $text;
		$bare = $text;
		if ( GuardNgin_Sight::can( 'token_get_all' ) ) {
			// Without the comments, and $bare also without what is in the texts.
			$code = '';
			$bare = '';
			foreach ( token_get_all( $text ) as $one ) {
				$kind = is_array( $one ) ? $one[0] : 0;
				$word = is_array( $one ) ? $one[1] : $one;
				if ( in_array( $kind, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
					$word = ' ';
				}
				$code .= $word;
				$bare .= in_array( $kind, array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) ? '""' : $word;
			}
		} elseif ( preg_match( '~\A<\?php\s(?!.*<\?(?!php\s|=))~s', $text ) ) {
			// Without the tokenizer of PHP: texts, comments and what is outside PHP, from the start to the end. When it is not clear where
			// one of them ends (<? alone, or a strange <<<), everything counts.
			// join 1517: below PHP 8 a #[ begins a comment like every other #.
			$find = '~([\'"])(?:(?!\1)[^\\\\]|\\\\.)*+\1|<<<[ \t]*+(["\']?)(\w+)\2(?:\r\n|\n|\r)(?:.*?[\n\r])??[ \t]*\3(?![\w\x80-\xff])|(\?>).*?(?:<\?(?:php|=)|\z)|(?://|#' . ( PHP_VERSION_ID < 80000 ? '' : '(?!\[)' ) . ')(?:(?!\?>)[^\n\r])*+|/\*.*?\*/~s';
			$code = preg_replace_callback( $find, static function ( $m ) {
				return isset( $m[1] ) ? $m[0] : ' ';
			}, $text );
			$bare = preg_replace_callback( $find, static function ( $m ) {
				return isset( $m[1] ) ? '""' : ' ';
			}, $text );
			$code = false === strpos( (string) $bare, '<<<' ) ? $code : $text;
			$bare = false === strpos( (string) $bare, '<<<' ) ? $bare : $text;
		}
		// A method such as $redis->eval() is none of them, also with a space in it.
		$code = null === $code ? null : preg_replace( '~\s*(->|::)\s*~', '$1', $code );
		$bare = null === $bare ? null : preg_replace( '~\s*(->|::)\s*~', '$1', $bare );
		if ( null === $code || null === $bare ) {
			return true;
		}
		foreach ( array(
			array( GuardNgin_Check_Hacked::RUNS, $code ),
			array( '~(?<![>:$\w])(?<!function )ev[a]l\s*\(|`~i', $bare ),
			array( '~(?<![>:$\w])(?:' . self::CALLS . ')\s*\([^;{}]*' . self::SENT . '~i', $code ),
			// $a( $_POST[1] ), $a["b"]( $_POST[1] ).
			array( '~\$\w+(?:\[[^\]]*\])?\s*\([^;{})]*' . self::SENT . '~i', $code ),
			array( '~\b(?:include|require)(?:_once)?\b[^;{}]*(?:' . self::SENT . '|["\'](?:(?:https?|ftps?|php|phar|zip|expect|glob|ssh2[.\w]*|compress\.\w+)://|data:))~i', $code ),
		) as $one ) {
			if ( 0 !== preg_match( $one[0], $one[1] ) ) {
				return true;
			}
		}
		// $c = $_COOKIE["k"]; system( $c ); and the same with $f( $c ). call_user_func( array( $this->redis, "x" ), $a ) is none of them.
		$runs = '~(?<![>:$\w])(?<!function )(?<!new )(?:(?:' . self::CALLS . ')|\$\w+(?:\[[^\]]*\])*)\s*\((?!\s*(?:array\s*\(|\[)\s*\$this\b)[^;{}]*\{?\$~i';
		return 0 !== preg_match( '~' . self::READS . '~i', $code ) && 0 !== preg_match( $runs, $code );
	}

	/**
	 * Which plugin has written this file, as it is now?
	 *
	 * @param string $name File in wp-content.
	 * @return string|false The plugin, such as "wp-super-cache/wp-cache.php". Empty = nobody knows. False = it is the copy in the folder of the
	 *                      plugin, but wordpress.org has another one: somebody has changed both.
	 */
	public static function whose( $name ) {
		$is = null;
		foreach ( isset( self::FROM[ $name ] ) ? self::FROM[ $name ] : array() as $plugin => $copy ) {
			if ( ! GuardNgin_Tools::active( $plugin ) ) {
				continue;
			}
			$is = null === $is ? GuardNgin_Sight::sum( WP_CONTENT_DIR . '/' . $name ) : $is;
			if ( ! is_string( $is ) ) {
				return '';
			}
			if ( GuardNgin_Sight::sum( WP_PLUGIN_DIR . '/' . dirname( $plugin ) . '/' . $copy ) === $is ) {
				return self::is_official( $plugin, $copy, $is ) ? $plugin : false;
			}
		}
		return '';
	}

	/**
	 * Does wordpress.org have this file so? Without its list for this version nobody knows, and then the file counts.
	 *
	 * @param string $plugin Plugin.
	 * @param string $copy   File in its folder.
	 * @param string $sum    Sum of the file.
	 * @return bool
	 */
	private static function is_official( $plugin, $copy, $sum ) {
		$all  = get_option( self::OPTION );
		$list = isset( $all[ dirname( $plugin ) ] ) ? $all[ dirname( $plugin ) ] : null;
		if ( ! isset( $list['version'], $list['files'] ) || GuardNgin_Sight::data( WP_PLUGIN_DIR . '/' . $plugin, array( 'is' => 'Version' ) )['is'] !== $list['version'] ) {
			return true;
		}
		return in_array( $sum, isset( $list['files'][ $copy ] ) ? $list['files'][ $copy ] : array(), true );
	}

	/**
	 * The check of the plugins has the list of wordpress.org: keep what is needed here.
	 *
	 * @param string $slug    Folder of the plugin.
	 * @param string $version Its version.
	 * @param array  $files   Name => md5 (one or more).
	 */
	public static function learn( $slug, $version, $files ) {
		$keep = array();
		foreach ( self::FROM as $plugins ) {
			foreach ( $plugins as $plugin => $copy ) {
				if ( dirname( $plugin ) === $slug ) {
					$keep[ $copy ] = isset( $files[ $copy ]['md5'] ) ? array_values( (array) $files[ $copy ]['md5'] ) : array();
				}
			}
		}
		if ( ! $keep || GuardNgin_Site::readonly() ) {
			return;
		}
		$all          = get_option( self::OPTION );
		$all          = is_array( $all ) ? $all : array();
		$all[ $slug ] = array( 'version' => $version, 'files' => $keep );
		update_option( self::OPTION, $all, false );
	}
}
