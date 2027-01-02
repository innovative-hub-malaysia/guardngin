<?php
/**
 * No PHP file opens in the folders of a cache, such as wp-content/cache. A cache holds saved pages, CSS and pictures.
 *
 * The rule is first tried in an own test folder. Only when it works there, it goes in the .htaccess of the cache folder:
 * the server sends visitors saved pages from there, so an error of the server would be seen by everybody.
 *
 * It looks at the file name only, not at folders and not at other rules: a saved page of /index.php/news/ has a folder
 * index.php in its path, and the rewrite rules above keep working. See README, "Rule in the cache folders".
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Cache_Rule
 */
class GuardNgin_Cache_Rule {

	/** Option: folder => runs, time, own = our rule is in, why, until. And "code" => sum of the plugins that were read, and what was found. */
	const STATE = 'guardngin_cache_rule';

	/** Option while the rule stands in a real folder and is not proven yet: folder and time. */
	const OPEN = GuardNgin_Schedule::CACHE_OPEN;

	/** Folders in wp-content that belong to a cache: WP Rocket and most others, Divi, LiteSpeed Cache, Jetpack Boost, Hummingbird. */
	const FOLDERS = array( 'cache', 'et-cache', 'litespeed', 'boost-cache', 'wphb-cache' );

	const LINES = array(
		'# A cache needs no PHP files: none may open here',
		'<FilesMatch "\.(?i:php[0-9]?|phtml|phar)$">',
		'<IfModule mod_authz_core.c>',
		'Require all denied',
		'</IfModule>',
		'<IfModule !mod_authz_core.c>',
		'Order allow,deny',
		'Deny from all',
		'</IfModule>',
		'</FilesMatch>',
	);

	/** Our part of the file, with its line end. */
	const PART = '~^[ \t]*# BEGIN GuardNgin\b.*?^[ \t]*# END GuardNgin\b[^\r\n]*(\r?\n|\z)~ms';

	/** Reasons that are true for every folder of the same server. */
	const DEAF = 'The server does not follow a rule in .htaccess.';
	const DIES = 'With this rule in .htaccess the other files of the folder do not open any more.';

	/** Start of the name of a test folder. It is there for some seconds. */
	const PROBE = 'guardngin-test-';

	/** So many seconds a server may need until it follows a new file, and one folder may take. */
	const WAIT  = 12;
	const LIMIT = 25;

	/** Seconds that this request must still have before another folder begins, and that the questions after a wait need. */
	const LEAST = 18;

	/** Beside the folders in the option: a work that needs several requests, see work(). After so many it stops. */
	const WORK = 'work';
	const RUNS = 30;
	const ROOM  = 4;

	/** Seconds after which another request takes a rule out that is not proven. */
	const LOST = 90;

	/**
	 * The website is asked again after so many days. A rule that did not work is tried again then too: the server can have
	 * been late or ill at this moment. When it does not work for the same reason, the next try is after so many as AGAIN.
	 */
	const DAYS  = 6;
	const AGAIN = 90;

	/**
	 * lane loader. The files in the folders are looked at each time, because a strange one can come on any day: that asks the website nothing.
	 * When a person starts it, always. The timer lets them rest for so many times as long as the last look took, and when that was more than
	 * SLOW seconds, it does it only together with the questions, after DAYS.
	 */
	const REST = 20;
	const SLOW = 30;

	/** Read at most so much of the end of a log, and so many logs. */
	const LOG  = 2 * MB_IN_BYTES;
	const LOGS = 6;

	/**
	 * lane cache-php. PHP files that a cache plugin from wordpress.org writes into its cache, and that do something: sha256 of the
	 * whole file with "%" in the few places that differ from website to website, see PLACES. One other byte = a file that nobody knows.
	 */
	const OWN = array(
		// Autoptimize with "Save aggregated script/css as static files?" off: the file that packs the CSS or JavaScript beside it.
		'6b53b2cbc94d9e67d9e925eea34401026dd40abb01c42e78cbe71b71a0e9ed08' => 'Autoptimize', // 2.4.0 and later.
		'e8b9e431d8cdaacf2e1c28bf5a35eb448d2ebcfd9153bb4b7dc0f61306213d44' => 'Autoptimize', // 2.3.
		'8ddfe5da26eff41c1068f759c1b9038082d2a5f8d5aa2a86050726671a5059b9' => 'Autoptimize', // 2.3, delayed.
		'e03eb19340811a990a009b485583c31f5ccdef724f07d049ad37511ac4c22d1e' => 'Autoptimize', // 2.2.
		'f20a7c1b92eb0b3e96da71dbbfe32131db45bbf64b49d635d586789e391d2d52' => 'Autoptimize', // 2.2, delayed.
		'198f19728ae1245d192f6daac3c39d709b8df8ba4abc935511164912409fbcde' => 'Autoptimize', // 1.6.2 to 2.1.2.
		'd189635ebf97531f820f4ac80e062fdad0f93578a0d663dd9eff100f73525ffa' => 'Autoptimize', // 1.6.2 to 2.1.2, delayed.
		// WP Super Cache with its debug log on: the page that shows the log, view_<32 letters>.php.
		'de7c33ec4cd940add7bd4a1ef384c5308edfea421bfe5505af3db85dbce701b3' => 'WP Super Cache', // 2.0.1 and later.
		'f4e1691dceb349f1dc25ecd50fde8b573ebaaef755d913b247c7d4eebb9512bf' => 'WP Super Cache', // 1.12 to 2.0.0.
		'05523e4a43d7e388b39c2e5ddbf6f928676e913204be9e5d6633e87f3ae54c7c' => 'WP Super Cache', // 1.6.9 to 1.11.
		'6e352f99914ce7f8c2236e570ca0c83d0cb876bffbc1268a61095c5496690f91' => 'WP Super Cache', // 1.5.9 to 1.6.8.
	);

	/** The folder of such a plugin. Without it nobody needs the file, and somebody else can have left it there. */
	const OWN_HOME = array( 'Autoptimize' => 'autoptimize', 'WP Super Cache' => 'wp-super-cache' );

	/** What may differ in such a file. Only letters that cannot end a text or begin code. */
	const PLACES = array(
		'~(?<=header\(\'Content-type: )(?:text/css|text/javascript|text/plain)(?=; charset=utf-8\'\);)~',
		'~(?<=" \] != ")[0-9a-f]{32}(?=")~',
		'~(?<=\$debug_log = file\( "\./)[0-9a-f]{32}(?=\.php" \);)~',
		'~(?<=remove any directories such as )[\w./ -]+(?=\.</p>\n)~',
		'~(?<=\$path_to_site = ")[\w./ -]+(?=";\n)~',
	);

	/** After so many seconds no other folder is started. Only the tests change it. @var float */
	public static $start = 8.0;

	/** Logs of the web server. Null = look for them. Only the tests change it. @var array|null */
	public static $logs = null;

	/** Test folders of now. They go when PHP stops. @var array */
	private static $tests = array();

	/** Folder with a rule that is not proven yet. @var string */
	private static $open = '';

	/** What a read-only run knows: it may not save. @var array */
	private static $memory = array();

	// ---------------------------------------------------------------- What is known.

	/**
	 * Cache folders that exist here. In a network the main site takes care of them.
	 *
	 * @return array Names in wp-content.
	 */
	public static function folders() {
		if ( is_multisite() && ! is_main_site() ) {
			return array();
		}
		return array_values(
			array_filter(
				self::FOLDERS,
				static function ( $name ) {
					return GuardNgin_Sight::is_dir( self::path( $name ) ) && false === GuardNgin_Sight::ask( 'is_link', self::path( $name ) );
				}
			)
		);
	}

	/**
	 * Path of a cache folder.
	 *
	 * @param string $name Name in wp-content.
	 * @return string
	 */
	private static function path( $name ) {
		return WP_CONTENT_DIR . '/' . $name;
	}

	/**
	 * Full paths of the files that are named in known().
	 *
	 * @param array $names wp-content/folder/file.
	 * @return array
	 */
	public static function paths( $names ) {
		return array_map(
			static function ( $name ) {
				return self::path( substr( $name, strlen( 'wp-content/' ) ) );
			},
			$names
		);
	}

	/**
	 * Name of the folders for a person.
	 *
	 * @param array $names Names.
	 * @return string
	 */
	public static function names( $names ) {
		return $names ? 'wp-content/' . implode( ', wp-content/', $names ) : '';
	}

	/**
	 * Everything that is remembered.
	 *
	 * @return array
	 */
	private static function state() {
		$all = GuardNgin_Site::readonly() ? self::$memory : get_option( self::STATE );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Remember something about a folder.
	 *
	 * @param string     $name Folder, or "code".
	 * @param array|null $what New values, they are added to the ones of before. Null = forget it.
	 */
	private static function note( $name, $what ) {
		$all          = self::state();
		$all[ $name ] = null === $what ? null : $what + ( isset( $all[ $name ] ) ? $all[ $name ] : array() );
		$all          = array_filter( $all );
		if ( GuardNgin_Site::readonly() ) {
			self::$memory = $all;
		} else {
			update_option( self::STATE, $all, false );
		}
	}

	/**
	 * Until 1.3.7 a front page that came from PHP before the rule and from the page cache after it was "not as before", and
	 * a server that was late or ill once counted for 90 days. So everything that was refused then is tried once more.
	 */
	public static function forget_refusals() {
		foreach ( self::state() as $name => $s ) {
			empty( $s['why'] ) || self::note( $name, array( 'why' => null, 'until' => 0 ) );
		}
		GuardNgin_Fixes::try_again( 'cache-no-php' );
	}

	/**
	 * What the last look has found.
	 *
	 * @return array open = PHP files open in these folders, shut, dark = could not be tested, no = folder => why no rule can be
	 *               written there, doubt = reasons for a question, php = PHP files that nobody knows, tpl = folder => the first file in
	 *               it that looks like a template, and how many there are, but = folders in them with a .htaccess that lets PHP open.
	 */
	public static function known() {
		$out = array( 'open' => array(), 'shut' => array(), 'dark' => array(), 'no' => array(), 'doubt' => array(), 'php' => array(), 'tpl' => array(), 'rest' => array(), 'but' => array() );
		$all = self::state();
		foreach ( self::folders() as $name ) {
			$s     = isset( $all[ $name ] ) ? $all[ $name ] : array();
			$is    = isset( $s['runs'] ) ? $s['runs'] : null;
			$out[ null === $is ? 'dark' : ( $is ? 'open' : 'shut' ) ][] = $name;
			foreach ( array( 'doubt', 'php', 'tpl', 'rest', 'but' ) as $what ) {
				$out[ $what ] = array_merge( $out[ $what ], isset( $s[ $what ] ) ? $s[ $what ] : array() );
			}
			if ( $is ) {
				$no = self::blocked( $name );
				$no = $no ? $no : ( isset( $s['why'] ) && $s['until'] > time() ? $s['why'] : '' );
				if ( $no ) {
					$out['no'][ $name ] = $no;
				}
			}
		}
		if ( ! empty( $all['code']['hit'] ) ) {
			$out['doubt'][] = $all['code']['hit'];
		}
		if ( $out['but'] ) {
			$out['doubt'][] = 'In ' . GuardNgin_Tools::join( $out['but'], 3 ) . ' a .htaccess lets PHP files open.';
		}
		$out['doubt'] = array_values( array_unique( $out['doubt'] ) );
		return $out;
	}

	// ---------------------------------------------------------------- The file.

	/**
	 * The .htaccess of a cache folder.
	 *
	 * @param string $name Folder.
	 * @return string
	 */
	private static function file( $name ) {
		return self::path( $name ) . '/.htaccess';
	}

	/**
	 * Its content.
	 *
	 * @param string $name Folder.
	 * @return string|null Null when there is none.
	 */
	private static function read( $name ) {
		clearstatcache( true, self::file( $name ) );
		return GuardNgin_Sight::is_file( self::file( $name ) ) ? GuardNgin_Sight::text( self::file( $name ) ) : null;
	}

	/**
	 * Is the rule in the file?
	 *
	 * @param string $name Folder.
	 * @return bool
	 */
	public static function is_there( $name ) {
		return 1 === preg_match( self::PART, (string) self::read( $name ), $m ) && array_values( array_filter( array_map( 'trim', explode( "\n", $m[0] ) ) ) ) === array_merge( array( '# BEGIN GuardNgin' ), self::LINES, array( '# END GuardNgin' ) );
	}

	/**
	 * The content with or without our part. Every other byte stays, also CRLF and a last line without an end.
	 *
	 * @param string|null $text Content.
	 * @param bool        $on   With our part.
	 * @return string|null Null when nothing is left.
	 */
	public static function with( $text, $on ) {
		$text = (string) $text;
		$old  = preg_match( self::PART, $text, $m, PREG_OFFSET_CAPTURE );
		$eol  = false !== strpos( $old ? $m[0][0] : $text, "\r\n" ) ? "\r\n" : "\n";
		$part = implode( $eol, array_merge( array( '# BEGIN GuardNgin' ), self::LINES, array( '# END GuardNgin' ) ) );
		if ( $old ) {
			$head = substr( $text, 0, $m[0][1] );
			$tail = substr( $text, $m[0][1] + strlen( $m[0][0] ) );
			// Our part is the end of the file and has no line end: then the line end before it came with it.
			$text = $on ? $head . $part . $m[1][0] . $tail : ( '' === $m[1][0] && substr( $head, -strlen( $eol ) ) === $eol ? (string) substr( $head, 0, -strlen( $eol ) ) : $head ) . $tail;
		} elseif ( $on ) {
			$text .= '' === $text || "\n" === substr( $text, -1 ) ? $part . $eol : $eol . $part;
		}
		return '' === $text ? null : $text;
	}

	/**
	 * Why can no rule be written in this folder?
	 *
	 * @param string $name Folder.
	 * @return string Empty when it is possible.
	 */
	private static function blocked( $name ) {
		$file = self::file( $name );
		$text = self::read( $name );
		$say  = self::names( array( $name ) ) . '/.htaccess ';
		if ( GuardNgin_Sight::ask( 'is_link', $file ) ) {
			return $say . 'is a link to another file.';
		}
		if ( false !== strpos( (string) $text, 'LSCACHE_STATIC_PROTECT' ) ) {
			return $say . 'belongs to LiteSpeed Cache, which takes out every other line.';
		}
		// With only one of the two markers nobody knows where our part ends. And lines of somebody else can stand in it.
		if ( preg_match( '~# (BEGIN|END) GuardNgin\b~', (string) self::with( $text, false ) ) || ( preg_match( self::PART, (string) $text ) && ! self::is_there( $name ) ) ) {
			return $say . 'has lines of somebody else between the markers of GuardNgin.';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions
		return function_exists( 'file_get_contents' ) && function_exists( 'is_link' ) && is_writable( self::path( $name ) ) && ( null === $text || ( is_readable( $file ) && is_writable( $file ) ) ) ? '' : 'WordPress may not write ' . trim( $say ) . '.';
	}

	/**
	 * Take the rule out.
	 *
	 * @param string $name Folder.
	 * @return bool Is it out?
	 */
	private static function strip( $name ) {
		$file = self::file( $name );
		$text = self::read( $name );
		$new  = self::with( $text, false );
		if ( null === $text || GuardNgin_Sight::ask( 'is_link', $file ) || $new === $text || GuardNgin_Htaccess::put( $file, $new, $text ) ) {
			return true;
		}
		// The cache plugin can have cleared the folder at this moment, or written the file again without the rule.
		$text = GuardNgin_Htaccess::read( $file );
		return null === $text || '' === $text || ( $text && self::with( $text, false ) === $text );
	}

	/**
	 * Is a rule being tried now? Not from memory: another process can have started or finished it.
	 *
	 * @return bool
	 */
	private static function is_open() {
		$open = GuardNgin_Lock::fresh( self::OPEN );
		return is_array( $open ) && '' !== $open['name'];
	}

	/**
	 * Write down that there are test folders now. When PHP is killed, another request takes them away: finish().
	 */
	private static function mark() {
		// Some seconds more, so that they are old enough for sweep() when the mark is.
		self::is_open() || update_option( self::OPEN, array( 'name' => '', 'time' => time() + 5 ), true );
	}

	/**
	 * PHP was killed before the rule was proven: take it out again.
	 *
	 * @param bool $now Do not wait.
	 */
	public static function finish( $now = false ) {
		$open = GuardNgin_Lock::fresh( self::OPEN );
		if ( ! is_array( $open ) || ( ! $now && $open['time'] > time() - self::LOST ) ) {
			return;
		}
		array_map( array( __CLASS__, 'sweep' ), self::folders() );
		if ( ! in_array( $open['name'], self::FOLDERS, true ) || self::strip( $open['name'] ) ) {
			delete_option( self::OPEN );
		} else {
			update_option( self::OPEN, array( 'time' => time() + HOUR_IN_SECONDS ) + $open, true );
		}
	}

	// ---------------------------------------------------------------- Questions to the website.

	/**
	 * Take the test folders away, also those of a test that was killed, and a rule that is not proven.
	 */
	public static function clear() {
		foreach ( self::$tests as $dir ) {
			self::drop( $dir );
		}
		if ( self::$tests && ! self::$open && ! self::is_open() ) {
			delete_option( self::OPEN );
		}
		self::$tests = array();
		if ( self::$open ) {
			self::strip( self::$open ) && delete_option( self::OPEN );
			self::$open = '';
		}
	}

	/**
	 * Delete what a test left that was killed: its folders, and a file beside the .htaccess.
	 *
	 * @param string $name Cache folder.
	 */
	private static function sweep( $name ) {
		$before = static function ( $old, $time ) {
			$made = GuardNgin_Sight::ask( 'filemtime', $old );
			return $made && $made < $time;
		};
		foreach ( GuardNgin_Sight::glob( self::path( $name ) . '/' . self::PROBE . '*', true ) as $old ) {
			if ( ! in_array( $old, self::$tests, true ) && $before( $old, time() - self::LOST ) && ! self::has_foreign( $old ) ) {
				self::drop( $old );
			}
		}
		foreach ( GuardNgin_Sight::glob( self::file( $name ) . '.*.gn-tmp' ) as $old ) {
			if ( $before( $old, time() - HOUR_IN_SECONDS ) ) {
				wp_delete_file( $old );
			}
		}
	}

	/**
	 * lane cache-own. Is something in this folder that our tests do not make? Then it stays as it is, whatever its name is: it can be a proof.
	 *
	 * @param string $dir Folder with the name of a test.
	 * @return bool
	 */
	private static function has_foreign( $dir ) {
		foreach ( array_diff( (array) GuardNgin_Sight::ask( 'scandir', $dir ), array( '.', '..', 'w.txt' ) ) as $file ) {
			// The lines in .htaccess can be from another version of ours. Ours never let PHP open.
			if ( 'x.php' === $file ? ! self::is_ours( "$dir/$file" ) : '.htaccess' !== $file || self::lets_in( GuardNgin_Sight::text( "$dir/$file", 100000 ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Delete one test folder. Only files that a test makes.
	 *
	 * @param string $dir Path.
	 */
	private static function drop( $dir ) {
		foreach ( array( 'x.php', 'w.txt', '.htaccess' ) as $file ) {
			is_file( "$dir/$file" ) && wp_delete_file( "$dir/$file" );
		}
		is_dir( $dir ) && @rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
	}

	/**
	 * Make a test folder: a PHP file that says one word, a text file, and the rule when it is asked for.
	 *
	 * @param string $name Cache folder.
	 * @param bool   $rule With the rule in it.
	 * @return array|null Path from wp-content and the word. Null when it cannot be written.
	 */
	private static function make( $name, $rule ) {
		static $ready = false;
		if ( ! $ready ) {
			$ready = true;
			register_shutdown_function( array( __CLASS__, 'clear' ) );
		}
		self::sweep( $name );
		$path          = $name . '/' . self::PROBE . strtolower( wp_generate_password( 12, false ) );
		$dir           = WP_CONTENT_DIR . '/' . $path;
		$word          = strtolower( wp_generate_password( 20, false ) );
		self::$tests[] = $dir;
		self::mark();
		// lane cache-own: GuardNgin_Below::program() knows the same text, and a part of the tests compares them.
		$files         = array( 'w.txt' => $word, 'x.php' => "<?php\n// Test of GuardNgin, for some seconds. It says one word.\necho strrev( '$word' );\n" ) + ( $rule ? array( '.htaccess' => self::with( null, true ) ) : array() );
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- the result counts.
		if ( ! @mkdir( $dir ) ) {
			return null;
		}
		@chmod( $dir, 0755 );
		foreach ( $files as $file => $text ) {
			if ( strlen( $text ) !== @file_put_contents( "$dir/$file", $text ) ) {
				return null;
			}
			@chmod( "$dir/$file", 0644 );
		}
		// phpcs:enable
		return array( $path, $word );
	}

	/**
	 * Address of a file in wp-content, as visitors use it.
	 *
	 * @param string $path Path from wp-content.
	 * @return string
	 */
	private static function url( $path ) {
		// On the command line and in a timer content_url() can say http: then the answer is only a redirect.
		return set_url_scheme( content_url( implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) ) ), (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) );
	}

	/**
	 * Ask the website once.
	 *
	 * @param string $url  Address.
	 * @param bool   $page As visitors ask it. Else no cache in front may answer.
	 * @return array See GuardNgin_Tools::get().
	 */
	private static function ask( $url, $page = false ) {
		// lane slow: the front page can need much longer than a file, also as visitors ask it: nobody knows if it is saved.
		$time = home_url( '/' ) === $url ? GuardNgin_Pace::patience() : 5;
		return GuardNgin_Tools::get( $page ? $url : add_query_arg( 'guardngin', wp_rand(), $url ), array( 'timeout' => $time, 'redirection' => 1 ) );
	}

	/**
	 * Does the PHP file of a test folder open?
	 *
	 * @param array $test See make().
	 * @return bool|null False = refused, also as x.php/a. True = it runs, or the server shows its text. Null = it cannot be said.
	 */
	private static function opens( $test ) {
		list( $path, $word ) = $test;
		foreach ( array( '/x.php', '/x.php/a' ) as $file ) {
			$r = self::ask( self::url( $path . $file ) );
			if ( false !== strpos( $r['body'], strrev( $word ) ) || false !== strpos( $r['body'], $word ) ) {
				return true;
			}
			// "Not found" is a way to say no: the file is there. The text file beside it shows that the website answers.
			if ( ! in_array( $r['code'], array( 401, 403, 404, 410 ), true ) ) {
				return null;
			}
			$no = $r['code'];
		}
		if ( self::says( $test ) ) {
			return false;
		}
		// The whole folder is closed? Then a file of WordPress itself still opens. If not, the website refuses this server.
		return in_array( $no, array( 401, 403 ), true ) && 200 === self::ask( set_url_scheme( includes_url( 'css/buttons.min.css' ), (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) ) )['code'] ? false : null;
	}

	/**
	 * Does the text file of a test folder open?
	 *
	 * @param array $test See make().
	 * @return bool
	 */
	private static function says( $test ) {
		$r = self::ask( self::url( $test[0] . '/w.txt' ) );
		return 200 === $r['code'] && $test[1] === trim( $r['body'] );
	}

	/**
	 * Does this answer only mean that the website has no time, or cannot be reached? Then a test says nothing about the rule.
	 * Another error, such as 500, comes from the rule.
	 *
	 * @param int $code Code.
	 * @return bool
	 */
	private static function is_ill( $code ) {
		return in_array( $code, array( 0, 429, 502, 503, 504 ), true );
	}

	/**
	 * Why does the rule not work in this test folder?
	 *
	 * @param array     $test See make().
	 * @param bool|null $is   See until().
	 * @return string|null Empty = it works: no PHP file opens, and the text file does. Null = no clear answer.
	 */
	private static function fails( $test, $is ) {
		if ( true === $is ) {
			return self::DEAF;
		}
		if ( self::says( $test ) ) {
			return false === $is ? '' : null;
		}
		return self::is_ill( self::ask( self::url( $test[0] . '/w.txt' ) )['code'] ) ? null : self::DIES;
	}

	/**
	 * Do PHP files open in this cache folder?
	 *
	 * @param string $name Folder.
	 * @return bool|null Null when it cannot be said.
	 */
	private static function runs( $name ) {
		if ( GuardNgin_Site::readonly() ) {
			// Nothing may be written. With a rule the server refuses a name that does not exist too.
			$code = self::ask( self::url( $name . '/' . self::PROBE . strtolower( wp_generate_password( 12, false ) ) . '.php' ) )['code'];
			return $code && $code < 500 ? 403 !== $code : null;
		}
		try {
			$test = self::make( $name, false );
			return $test ? self::opens( $test ) : null;
		} finally {
			self::clear();
		}
	}

	/**
	 * What visitors get from this folder and on the front page.
	 *
	 * The front page comes from PHP at the first visit, and from the page cache after it. So it is opened once before the
	 * first look, and what may differ all the same does not count: the charset, and whether the page is packed on its way.
	 * wp_remote_get() has unpacked the content already.
	 *
	 * @param array|null $before Answer of before: ask the same again. Files that are gone since do not count.
	 * @param string     $name   Folder.
	 * @return array Address => code, type, kind of content, and for files: sum of the file, sum of the answer.
	 */
	private static function visit( $name, $before = null ) {
		if ( null === $before ) {
			self::ask( home_url( '/' ), true );
		}
		$list = array();
		foreach ( null === $before ? self::samples( $name ) : array_keys( $before ) as $path ) {
			if ( '' !== $path && is_file( WP_CONTENT_DIR . '/' . $path ) ) {
				$list[ $path ] = GuardNgin_Sight::ask( 'md5_file', WP_CONTENT_DIR . '/' . $path );
			}
		}
		$out  = array();
		$type = static function ( $r ) {
			$v = isset( $r['headers']['content-type'] ) ? $r['headers']['content-type'] : '';
			return trim( strtok( strtolower( is_array( $v ) ? (string) end( $v ) : (string) $v ), ';' ) );
		};
		// Still packed here means that the header for it is missing: a visitor sees only signs.
		$kind = static function ( $r ) {
			return '' === trim( $r['body'] ) ? 'empty' : ( 0 === strpos( $r['body'], "\x1f\x8b" ) ? 'packed' : 'text' );
		};
		foreach ( $list as $path => $sum ) {
			$r            = self::ask( self::url( $path ) );
			$out[ $path ] = array( $r['code'], $type( $r ), $kind( $r ), $sum, md5( $r['body'] ) );
		}
		// Without a number at the end: only then a saved page comes, straight from the cache folder.
		$r       = self::ask( home_url( '/' ), true );
		$out[''] = array( $r['code'], $type( $r ), $kind( $r ) );
		return $out;
	}

	/**
	 * Some real files of this folder, one of each kind, for the test.
	 *
	 * @param string $name Folder.
	 * @return array Paths from wp-content.
	 */
	private static function samples( $name ) {
		$out  = array();
		$left = 3000;
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( self::path( $name ), FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD ) as $f ) {
			if ( --$left < 0 || count( $out ) >= 4 ) {
				break;
			}
			if ( preg_match( '~\.(css|js|html|html_gzip|gz|woff2|json|svg|png|jpe?g|webp)$~i', $f->getFilename(), $m ) && ! isset( $out[ $m[1] ] ) && $f->isFile() && ! $f->isLink() && $f->getSize() && $f->getSize() < MB_IN_BYTES ) {
				$out[ $m[1] ] = $name . substr( wp_normalize_path( $f->getPathname() ), strlen( wp_normalize_path( self::path( $name ) ) ) );
			}
		}
		return array_values( $out );
	}

	/**
	 * Are the answers with the rule as good as before? A page or file that was made new in between is not worse.
	 *
	 * @param array $was See visit().
	 * @param array $now See visit().
	 * @return bool|null Null = no answer.
	 */
	private static function same( $was, $now ) {
		foreach ( $now as $path => $a ) {
			$b = $was[ $path ];
			if ( ! $a[0] && ! $b[0] ) {
				continue;
			}
			if ( self::is_ill( $a[0] ) && $a[0] !== $b[0] ) {
				return null;
			}
			if ( array_slice( $a, 0, 3 ) !== array_slice( $b, 0, 3 ) || ( isset( $a[4] ) && $a[3] === $b[3] && $a[4] !== $b[4] ) ) {
				return false;
			}
		}
		return true;
	}

	// ---------------------------------------------------------------- The fix.

	/**
	 * Fix: write the rule in all cache folders where PHP files open.
	 *
	 * What the last look has found is only a start: a folder can be new, or on another server since then. So "refuses them
	 * already" is only said when every folder was asked in this call.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array ok, message, old, new. quiet = only put back what somebody had cleared away with the cache.
	 */
	public static function close( $auto = false ) {
		if ( class_exists( 'GuardNgin_Lock', false ) && ! method_exists( 'GuardNgin_Lock', 'alone' ) ) {
			return self::close_alone( $auto ); // In the request that updates GuardNgin itself the lock of the version before is loaded.
		}
		return GuardNgin_Lock::alone(
			static function () use ( $auto ) {
				return self::close_alone( $auto );
			},
			GuardNgin_Lock::busy()
		);
	}

	/** See close(). The caller has the lock of GuardNgin_Lock::alone(). */
	private static function close_alone( $auto ) {
		self::finish();
		if ( self::is_open() ) {
			return array( 'ok' => false, 'later' => true, 'message' => 'An earlier test of this rule is not finished yet. Nothing was changed.' );
		}
		$all = self::folders();
		if ( ! $all ) {
			return array( 'ok' => true, 'message' => ( is_multisite() && ! is_main_site() ? 'The main site of this network takes care of the cache folders.' : 'There is no cache folder on this website.' ) . ' Nothing was changed.' );
		}
		$work = self::work();
		$todo = self::unseen( $all );
		if ( ! $work['runs'] && GuardNgin_Job::left() < self::LEAST ) {
			return self::fresh( $work );
		}
		if ( $todo ) {
			$work['new'] = array_values( array_unique( array_merge( $work['new'], $todo ) ) );
			if ( ! self::look_first( $work ) || GuardNgin_Job::left() < self::LEAST ) {
				return self::fresh( $work );
			}
		}
		self::note( self::WORK, null );
		$new   = $work['new'];
		$known = self::known();
		$state = self::state();
		$done  = array();
		$no    = array();
		$wait  = array();
		$rest  = 0;
		$quiet = $auto;
		$yes   = 'PHP files are refused now in %s. Tested on the website: saved pages and files of the cache open as before.';
		$end   = GuardNgin_Rules::now() + self::$start;
		if ( $auto && ( $known['doubt'] || $known['php'] ) ) {
			return array( 'ok' => false, 'later' => true, 'message' => 'A person must look at the PHP files in the cache folders first. Nothing was changed.' );
		}
		if ( $new && ( $known['doubt'] || $known['php'] ) ) {
			// Nobody has read this yet. The next time it is known, as after a check.
			return array( 'ok' => false, 'later' => true, 'message' => 'Read this first: ' . implode( ' ', array_merge( $known['doubt'], $known['php'] ? array( 'There are PHP files that nobody knows: ' . GuardNgin_Tools::join( $known['php'], 5 ) . '.' ) : array() ) ) . ' When a plugin needs PHP files there, parts of the pages can miss their look. Nothing was changed. To refuse them all the same, start this once more.' );
		}
		foreach ( array_merge( $known['open'], array_diff( $all, $known['open'] ) ) as $name ) {
			if ( ! in_array( $name, $known['open'], true ) ) {
				// Closed, as far as anybody remembers. By itself this is only asked when there was nothing else to do.
				if ( $auto && ( $done || $no || $wait || $rest ) ) {
					break;
				}
				if ( GuardNgin_Rules::now() >= $end ) {
					++$rest;
					continue;
				}
				$is = in_array( $name, $new, true ) ? ( in_array( $name, $known['shut'], true ) ? false : null ) : self::runs( $name );
				if ( null === $is ) {
					$wait[] = $name;
					continue;
				}
				self::note( $name, array( 'runs' => $is ) );
				if ( ! $is ) {
					continue;
				}
				$why = self::blocked( $name );
				if ( $why ) {
					$no[] = $why;
					continue;
				}
			}
			if ( isset( $known['no'][ $name ] ) && ( $auto || self::blocked( $name ) ) ) {
				$no[] = $known['no'][ $name ];
				continue;
			}
			if ( ( $done || $wait || $no ) && ( GuardNgin_Rules::now() >= $end || GuardNgin_Job::left() < self::LEAST ) ) {
				++$rest;
				continue;
			}
			try {
				GuardNgin_Pace::rest(); // lane gentle
				$why = GuardNgin_Pace::together(
					static function () use ( $name ) {
						return self::close_one( $name );
					}
				);
			} finally {
				self::clear();
			}
			if ( true === $why ) {
				self::note( $name, array( 'runs' => false, 'time' => time() ) );
			} elseif ( '' === $why ) {
				$done[] = $name;
				$quiet  = $quiet && ! empty( $state[ $name ]['own'] );
				self::note( $name, array( 'runs' => false, 'time' => time(), 'own' => true, 'why' => null, 'until' => 0 ) );
				// PHP can be killed in the next folder. The rule in this one is proven and stays, so it needs its Undo now.
				GuardNgin_Fixes::so_far( sprintf( $yes, self::names( $done ) ) . ' PHP stopped before the other folders.', array( 'folders' => $done ) );
			} elseif ( null === $why ) {
				$wait[] = $name;
				// lane slow: with too little time for one more page this was no answer of the website.
				GuardNgin_Pace::$silent = GuardNgin_Pace::$silent || GuardNgin_Job::left() < GuardNgin_Pace::need();
			} else {
				$no[] = $why;
				// The other folders need no test of up to WAIT seconds each: they get the same answer.
				$every = in_array( $why, array( self::DEAF, self::DIES ), true );
				foreach ( $every ? array_diff( array_merge( $known['open'], array( $name ) ), $done ) : array( $name ) as $one ) {
					$same = isset( $state[ $one ]['why'] ) && $state[ $one ]['why'] === $why;
					self::note( $one, array( 'why' => $why, 'until' => time() + ( $same ? self::AGAIN : self::DAYS ) * DAY_IN_SECONDS, 'own' => false ) );
				}
				if ( $every ) {
					break;
				}
			}
		}
		$say = array_filter(
			array(
				$done ? sprintf( $yes, self::names( $done ) ) : '',
				$no ? 'Not possible: ' . implode( ' ', array_unique( $no ) ) : '',
				$wait ? 'The website gave no clear answer for ' . self::names( $wait ) . '. Nothing was changed there.' : '',
				$rest ? 'Folders for the next time: ' . $rest . '.' : '',
			)
		);
		$out = array( 'ok' => (bool) $done || ! ( $no || $wait || $rest ), 'message' => $say ? implode( ' ', $say ) : 'This website refuses PHP files in the cache folders already, tested just now. Nothing was changed.' );
		if ( $done ) {
			$out += array( 'old' => array(), 'new' => array( 'folders' => $done ) ) + ( $quiet ? array( 'quiet' => true ) : array() );
		}
		return $out + ( $out['ok'] ? array() : array( 'later' => true ) ) + ( ! $out['ok'] && $wait && ! $no ? array( 'unsure' => true ) : array() );
	}

	/**
	 * Folders that nobody has looked at yet. Before a check nothing is known about them, also not what needs PHP files there.
	 *
	 * @param array $all Folders.
	 * @return array
	 */
	private static function unseen( $all ) {
		$state = self::state();
		return array_filter(
			$all,
			static function ( $name ) use ( $state ) {
				return ! isset( $state[ $name ]['time'] );
			}
		);
	}

	/**
	 * Look at them, as far as this request comes.
	 *
	 * @param array $work See work(). data = where to go on.
	 * @return bool Was that all?
	 */
	private static function look_first( &$work ) {
		$job       = new GuardNgin_Job();
		$job->data = $work['data'];
		GuardNgin_Job::watch( false ); // Only the time ends it: with little memory it would stop after every piece.
		do {
			$all = self::look( $job );
		} while ( ! $all && GuardNgin_Job::more( GuardNgin_Job::HARD - 12 ) );
		GuardNgin_Job::watch( true );
		$work['data'] = $all ? array() : $job->data;
		return $all;
	}

	/**
	 * One click, or one night, can need more than one request: for the look, and for the rule itself, which gets one from its beginning.
	 * On a slow website WordPress alone needs half of the time that PHP may live.
	 *
	 * @return array runs = requests until now, time = of the last one, data = place of the look, new = folders that it has looked at. What
	 *               was found there has nobody read yet.
	 */
	private static function work() {
		$state = self::state();
		$none  = array( 'runs' => 0, 'time' => 0, 'data' => array(), 'new' => array() );
		$work  = ( isset( $state[ self::WORK ] ) ? $state[ self::WORK ] : array() ) + $none;
		// Somebody has closed the page in the middle of it.
		return $work['time'] > time() - 15 * MINUTE_IN_SECONDS ? $work : array( 'new' => $work['new'] ) + $none;
	}

	/**
	 * Nothing was changed. Whoever has started this starts it once more in another request.
	 *
	 * @param array $work See work().
	 * @return array ok, message, fresh. Without fresh: it stops here.
	 */
	private static function fresh( $work ) {
		$work['time'] = time();
		if ( ++$work['runs'] <= self::RUNS ) {
			self::note( self::WORK, $work );
			if ( self::work()['runs'] === $work['runs'] ) {
				return GuardNgin_Pace::once_more();
			}
		}
		self::note( self::WORK, null );
		return array( 'ok' => false, 'later' => true, 'message' => 'GuardNgin must look at the cache folders first, and that takes too long on this website. Nothing was changed.' );
	}

	/**
	 * Close one folder. The caller clears up.
	 *
	 * @param string $name Folder.
	 * @return string|bool|null Empty = the rule is in and works, true = closed already, text = why not, null = no clear answer.
	 */
	private static function close_one( $name ) {
		$last = GuardNgin_Rules::now() + GuardNgin_Job::left() - self::ROOM;
		$end  = min( $last, GuardNgin_Rules::now() + self::LIMIT );
		$test = self::make( $name, false );
		$is   = $test ? self::opens( $test ) : null;
		if ( ! $is ) {
			return false === $is ? true : null;
		}
		// First in a folder where nobody is.
		$try = self::make( $name, true );
		if ( ! $try ) {
			return null;
		}
		$is = self::until( $try, $end );
		if ( true === $is && GuardNgin_Rules::now() >= $last ) {
			return null; // The time of this request is over. That says nothing about the server.
		}
		$why = self::fails( $try, $is );
		if ( '' !== $why ) {
			return $why;
		}
		$was = self::visit( $name );
		if ( 200 !== $was[''][0] ) {
			return null;
		}
		if ( GuardNgin_Rules::now() >= $end ) {
			return null;
		}
		update_option( self::OPEN, array( 'name' => $name, 'time' => time() ), true );
		self::$open = $name;
		$text       = self::read( $name );
		if ( ! GuardNgin_Htaccess::put( self::file( $name ), self::with( $text, true ), $text ) ) {
			return 'WordPress may not write ' . self::names( array( $name ) ) . '/.htaccess.';
		}
		// PHP can have a last second. The other folder has shown that the server follows the rule, so this is only the wait.
		$is = self::until( $test, min( $last, max( $end, GuardNgin_Rules::now() + self::$start ) ) );
		if ( true === $is && GuardNgin_Rules::now() >= $last ) {
			return null;
		}
		$why = self::fails( $test, $is );
		if ( '' !== $why ) {
			return $why;
		}
		$as = self::same( $was, self::visit( $name, $was ) );
		if ( ! $as ) {
			return null === $as ? null : 'With the rule the website did not give out the files in ' . self::names( array( $name ) ) . ' as before, so it was taken out again.';
		}
		if ( ! self::is_there( $name ) ) {
			return null; // The cache was cleared at this moment.
		}
		self::$open = '';
		delete_option( self::OPEN );
		return '';
	}

	/**
	 * Ask until the PHP file is refused, but not longer than a slow server needs to follow a new file.
	 *
	 * @param array $test See make().
	 * @param float $end  Stop at this time.
	 * @return bool|null See opens(). An error of the server ends it at once.
	 */
	private static function until( $test, $end ) {
		$end = min( $end, GuardNgin_Rules::now() + self::WAIT );
		while ( true ) {
			$is = self::opens( $test );
			if ( true !== $is || GuardNgin_Rules::now() >= $end ) {
				return $is;
			}
			GuardNgin_Rules::pause( 1 );
		}
	}

	/**
	 * Undo: take the rule out.
	 *
	 * @param array $names Folders.
	 * @return array ok, message.
	 */
	public static function open( $names ) {
		if ( class_exists( 'GuardNgin_Lock', false ) && ! method_exists( 'GuardNgin_Lock', 'alone' ) ) {
			return self::open_alone( $names ); // In the request that updates GuardNgin itself the lock of the version before is loaded.
		}
		return GuardNgin_Lock::alone(
			static function () use ( $names ) {
				return self::open_alone( $names );
			},
			GuardNgin_Lock::busy_undo()
		);
	}

	/** See open(). The caller has the lock of GuardNgin_Lock::alone(). */
	private static function open_alone( $names ) {
		$left = array();
		foreach ( array_intersect( self::FOLDERS, (array) $names ) as $name ) {
			if ( self::strip( $name ) ) {
				self::note( $name, null );
			} else {
				$left[] = $name;
			}
		}
		return $left
			? array( 'ok' => false, 'message' => 'WordPress may not write the .htaccess in ' . self::names( $left ) . '. The rule is still there.' )
			: array( 'ok' => true, 'message' => 'The rule is out. PHP files in the cache folders open again.' );
	}

	// ---------------------------------------------------------------- The look before it.

	/**
	 * Look at the cache folders: does PHP open there, and does anything need that? Goes on in the next request.
	 *
	 * The website is asked again after some days. In between only the files are looked at, and whether the rule is there: "Clear cache" can
	 * take it away.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return bool False = go on in the next request.
	 */
	public static function look( $job ) {
		GuardNgin_Runner::load( 'files' ); // For harmless(). A fix from the command line comes here before any check.
		if ( ! isset( $job->data['todo'] ) ) {
			if ( ! GuardNgin_Site::readonly() ) {
				array_map( array( __CLASS__, 'sweep' ), self::folders() );
			}
			$state     = self::state();
			$job->data = array( 'todo' => array(), 'gone' => array(), 'at' => '', 'read' => false, 'php' => array(), 'tpl' => array(), 'rest' => array(), 'but' => array(), 'made' => array(), 'code' => null, 'walk' => array(), 'took' => 0 );
			foreach ( self::folders() as $name ) {
				$s = isset( $state[ $name ] ) ? $state[ $name ] : array();
				if ( ! isset( $s['time'] ) || $s['time'] < time() - self::DAYS * DAY_IN_SECONDS || ! isset( $s['runs'], $s['opened'] ) || self::is_past( $s ) ) {
					$job->data['todo'][] = $name;
					continue;
				}
				if ( ! empty( $s['own'] ) && ! self::is_there( $name ) ) {
					$job->data['gone'][] = $name;
				}
				if ( self::is_due( $s ) ) {
					$job->data['walk'][] = $name; // lane loader
				}
			}
		}
		$job->data += array( 'rest' => array(), 'made' => array(), 'walk' => array(), 'took' => 0 ); // A job of the version before.
		// Which plugins and themes work here? Their code is read again when one is new or has another version.
		if ( $job->data['todo'] && ! self::read_code( $job ) ) {
			return false;
		}
		while ( $job->data['todo'] ) {
			$name              = $job->data['todo'][0];
			$job->data['read'] = $job->data['read'] || self::read_timed( $name, $job );
			// A test asks the website some times: not at the end of this request.
			if ( ! $job->data['read'] || ! GuardNgin_Job::more( GuardNgin_Job::HARD - 12 ) ) {
				return false;
			}
			$new = array( 'runs' => self::runs( $name ), 'opened' => self::opened( $name ) ) + ( self::is_there( $name ) ? array( 'own' => true ) : array() );
			// A look that missed something does not count for the next days.
			self::note( $name, array( 'time' => GuardNgin_Sight::has( 'files' ) ? 0 : time() ) + $new + self::found( $new['opened'], $job ) );
			$job->data = array_merge( $job->data, self::FRESH );
			array_shift( $job->data['todo'] );
		}
		while ( $job->data['walk'] ) {
			$name = $job->data['walk'][0];
			if ( ! self::read_timed( $name, $job ) ) {
				return false;
			}
			$s = ( isset( self::state()[ $name ] ) ? self::state()[ $name ] : array() ) + array( 'opened' => array() );
			self::note( $name, ( GuardNgin_Sight::has( 'files' ) ? array( 'time' => 0 ) : array() ) + self::found( $s['opened'], $job ) );
			$job->data = array_merge( $job->data, self::FRESH );
			array_shift( $job->data['walk'] );
			if ( ! GuardNgin_Job::more() ) {
				return false;
			}
		}
		while ( $job->data['gone'] ) {
			if ( ! GuardNgin_Job::more( GuardNgin_Job::HARD - 12 ) ) {
				return false;
			}
			$name = array_shift( $job->data['gone'] );
			$is   = self::runs( $name );
			null === $is || self::note( $name, array( 'runs' => $is ) );
		}
		return true;
	}

	/** lane loader: a job before it begins with the next folder. */
	const FRESH = array( 'at' => '', 'read' => false, 'php' => array(), 'tpl' => array(), 'rest' => array(), 'but' => array(), 'made' => array(), 'took' => 0 );

	/**
	 * lane loader: is it time to look at the files of this folder again?
	 *
	 * @param array $s What is remembered about it.
	 * @return bool
	 */
	private static function is_due( $s ) {
		if ( ! wp_doing_cron() ) {
			return true;
		}
		$took = isset( $s['took'] ) ? $s['took'] : 0;
		$ago  = time() - ( isset( $s['walked'] ) ? $s['walked'] : 0 );
		return $took <= self::SLOW && ( $ago < 0 || $ago >= self::REST * $took );
	}

	/**
	 * read_folder(), and how long it takes.
	 *
	 * @param string        $name Folder.
	 * @param GuardNgin_Job $job  Place.
	 * @return bool False = go on in the next request.
	 */
	private static function read_timed( $name, $job ) {
		$from               = microtime( true );
		$done               = self::read_folder( $name, $job );
		$job->data['took'] += microtime( true ) - $from;
		return $done;
	}

	/**
	 * What a look at the files has found, for the state.
	 *
	 * @param array         $opened From opened().
	 * @param GuardNgin_Job $job    Place.
	 * @return array
	 */
	private static function found( $opened, $job ) {
		return array( 'doubt' => array_merge( $opened, self::made( $job->data['made'] ) ), 'walked' => time(), 'took' => round( $job->data['took'], 1 ) ) + array_intersect_key( $job->data, array( 'php' => 1, 'tpl' => 1, 'rest' => 1, 'but' => 1 ) );
	}

	/**
	 * Is something gone that the last look has found? Then the whole folder is looked at again: a point about it must not stay
	 * for days, and more than the first ones were never noted.
	 *
	 * @param array $s What is remembered about a folder.
	 * @return bool
	 */
	private static function is_past( $s ) {
		// lane cache-php: this version can know a file that the one before did not.
		foreach ( isset( $s['php'] ) ? $s['php'] : array() as $path ) {
			$file = WP_CONTENT_DIR . substr( $path, 10 );
			if ( self::is_own( $file ) || self::is_data( $file ) ) {
				return true;
			}
		}
		$all = array_merge( isset( $s['php'] ) ? $s['php'] : array(), isset( $s['tpl'] ) ? array_column( $s['tpl'], 0 ) : array() );
		foreach ( isset( $s['but'] ) ? $s['but'] : array() as $dir ) {
			$all[] = $dir . '/.htaccess';
		}
		clearstatcache();
		foreach ( $all as $path ) {
			if ( ! file_exists( WP_CONTENT_DIR . substr( $path, 10 ) ) ) { // Without "wp-content".
				return true;
			}
		}
		return false;
	}

	/**
	 * PHP files that are in the folder now, and .htaccess files in it that let PHP open.
	 *
	 * @param string        $name Folder.
	 * @param GuardNgin_Job $job  Place.
	 * @return bool False = go on in the next request.
	 */
	private static function read_folder( $name, $job ) {
		return GuardNgin_Tools::walk(
			self::path( $name ),
			static function ( $f ) use ( $name, $job ) {
				$file = $f->getFilename();
				$path = wp_normalize_path( $f->getPathname() );
				$php  = preg_match( '~\.(php[0-9]?|phtml|phar)$~i', $file );
				// Nearly all are saved pages: their names are enough.
				if ( ( ! $php && '.htaccess' !== $file ) || ! $f->isFile() || ( $php && self::tested( $name, $path ) ) ) {
					return;
				}
				if ( '.htaccess' === $file ) {
					$text = GuardNgin_Sight::text( $path, 100000 );
					if ( count( $job->data['but'] ) < 50 && self::lets_in( $text ) ) {
						$job->data['but'][] = 'wp-content/' . $name . substr( dirname( $path ), strlen( wp_normalize_path( self::path( $name ) ) ) );
					}
				} elseif ( ! self::harmless( $path ) ) {
					// lane cache-php
					$own = self::is_own( $path );
					if ( $own ) {
						$job->data['made'][ $own ] = 1;
						return;
					}
					$in = 'wp-content/' . $name . substr( $path, strlen( wp_normalize_path( self::path( $name ) ) ) );
					if ( ! self::is_template( $path ) ) {
						if ( count( $job->data['php'] ) < 50 ) {
							$job->data['php'][] = $in;
						} else {
							// Of all others one sum, see GuardNgin_Ignored::exact().
							$job->data['rest'] = array( md5( implode( $job->data['rest'] ) . $in . GuardNgin_Ignored::content( $path ) ) );
						}
						return;
					}
					// Twig makes hundreds of folders. The first one in the cache says whose they are.
					$dir = implode( '/', array_slice( explode( '/', $in ), 0, min( 3, substr_count( $in, '/' ) ) ) );
					if ( isset( $job->data['tpl'][ $dir ] ) ) {
						$job->data['tpl'][ $dir ][1]++;
					} elseif ( count( $job->data['tpl'] ) < 50 ) {
						$job->data['tpl'][ $dir ] = array( $in, 1 );
					}
				}
			},
			$job->data['at']
		);
	}

	/**
	 * lane cache-own. Has this file the content of our tests? In the request that updates GuardNgin the other class can be the old one.
	 *
	 * @param string $path File.
	 * @return bool
	 */
	private static function is_ours( $path ) {
		return class_exists( 'GuardNgin_Below', false ) && is_callable( array( 'GuardNgin_Below', 'is_program' ) ) && GuardNgin_Below::is_program( $path );
	}

	/**
	 * lane cache-own. Is this the PHP file of our own test in a cache folder, from now or from a request that was killed? The name of the folder
	 * proves nothing, the whole content does. See GuardNgin_Below::is_own().
	 *
	 * @param string $name Cache folder.
	 * @param string $path File.
	 * @return bool
	 */
	private static function tested( $name, $path ) {
		return 1 === preg_match( '~\A' . preg_quote( wp_normalize_path( self::path( $name ) ), '~' ) . '/' . self::PROBE . '[a-z0-9]{12}/x\.php\z~', wp_normalize_path( $path ) ) && self::is_ours( $path );
	}

	/**
	 * Does a .htaccess let PHP files open, although one above it refuses them? Only lines for files are stronger than ours.
	 *
	 * @param string $text Its content.
	 * @return bool
	 */
	private static function lets_in( $text ) {
		$text = (string) preg_replace( '~^\s*#.*$~m', '', $text );
		if ( preg_match( '~^\s*(AddHandler|SetHandler|AddType|ForceType)\b.*php~mi', $text ) ) {
			return true;
		}
		preg_match_all( '~<Files(Match)?\s+(\~\s*)?(["\']?)([^>]*?)\3\s*>(.*?)</Files~is', $text, $m, PREG_SET_ORDER );
		foreach ( $m as $one ) {
			if ( ! preg_match( '~\bgranted\b|\bAllow\s+from\s+all\b~i', $one[5] ) ) {
				continue;
			}
			foreach ( array( 'x.php', 'index.php', 'x.phtml', 'x.phar' ) as $file ) {
				if ( $one[1] || $one[2] ? @preg_match( '~' . str_replace( '~', '\~', $one[4] ) . '~', $file ) : GuardNgin_Sight::ask( 'fnmatch', $one[4], $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- somebody else wrote it.
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * A PHP file that visitors never need: it stops before it does anything, or only gives values to another file.
	 *
	 * @param string $path File.
	 * @return bool
	 */
	public static function harmless( $path ) {
		if ( ! GuardNgin_Sight::readable( $path ) || 0 === GuardNgin_Sight::ask( 'filesize', $path ) || GuardNgin_Check_Files::silent( $path ) || self::is_data( $path ) ) {
			return true;
		}
		$code = GuardNgin_Sight::text( $path, 2000 );
		// lane loader: W3 Total Cache writes the time of the end in front, as four bytes. They can be everything, but never the begin of code.
		$code = (string) preg_replace( '~\A(?!.{0,2}<\?).{4}(?=<\?php exit; \?>)~s', '', $code );
		// A comment ends at the end of PHP too, and #[ is none.
		$code = ltrim( (string) preg_replace( '~\A<\?php\s+(?:\s++|(?://|#(?!\[))(?:(?!\?>)[^\n\r])*+[\n\r]|/\*.*?\*/)*+~s', '<?php ', $code ) );
		// die( system( 1 ) ) and die( "$a" ) do something first.
		$stop = '(?:die|exit)(?:\s*\(\s*(?:\'[^\'\\\\]*\'|"[^"\\\\$]*"|-?\d+)?\s*\))?\s*(?:;|\?>)';
		if ( ! preg_match( '~\A<\?php (?:' . $stop . '|__halt_compiler\s*\(\s*\)|(?:if\s*\(\s*!\s*)?defined\s*\(\s*[\'"]([A-Z][A-Z_]*)[\'"]\s*\)\s*(?:\)\s*\{?|\|\||or)\s*(?:' . $stop . '|return\s*;))~i', $code, $m ) ) {
			return false;
		}
		// What PHP itself defines is always there, and then the file goes on.
		if ( empty( $m[1] ) || in_array( $m[1], array( 'ABSPATH', 'WPINC' ), true ) ) {
			return true;
		}
		$all = GuardNgin_Sight::ask( 'get_defined_constants', true );
		return is_array( $all ) && ! isset( array_change_key_case( array_merge( array(), ...array_values( array_diff_key( $all, array( 'user' => 1 ) ) ) ), CASE_UPPER )[ strtoupper( $m[1] ) ] );
	}

	/**
	 * lane cache-php. Is this, byte for byte, a file that a cache plugin from wordpress.org writes? Its name and its folder say nothing,
	 * and the plugin has to be on this website: else everybody could leave a page for the log with a password of their own.
	 *
	 * Such a file is known, but visitors can need it: so it is not harmless(), and the rule is a question then.
	 *
	 * @param string $path File.
	 * @return string Name of the plugin, empty = no.
	 */
	private static function is_own( $path ) {
		if ( ! GuardNgin_Sight::readable( $path ) || GuardNgin_Sight::ask( 'filesize', $path ) > 10 * KB_IN_BYTES ) {
			return '';
		}
		$sum = hash( 'sha256', (string) preg_replace( self::PLACES, '%', GuardNgin_Sight::text( $path ) ) );
		$who = isset( self::OWN[ $sum ] ) ? self::OWN[ $sum ] : '';
		return $who && GuardNgin_Sight::is_dir( WP_PLUGIN_DIR . '/' . self::OWN_HOME[ $who ] ) ? $who : '';
	}

	/**
	 * lane cache-php. A list that a cache plugin keeps in a file with the ending .php, without any PHP in it: the settings of
	 * Hummingbird, and which address belongs to which website of a network in W3 Total Cache. The whole file has to be that list.
	 *
	 * @param string $path File.
	 * @return bool
	 */
	private static function is_data( $path ) {
		$name = basename( $path );
		if ( ! preg_match( '~^(?:wphb-cache(?:\.backup)?|blogs)\.php$~', $name ) || ! GuardNgin_Sight::readable( $path ) || GuardNgin_Sight::ask( 'filesize', $path ) > MB_IN_BYTES ) {
			return false;
		}
		$text = GuardNgin_Sight::text( $path );
		$all  = false === strpos( $text, '<?' ) ? json_decode( $text, true ) : null;
		if ( ! $all || ! is_array( $all ) ) {
			return false;
		}
		if ( 'blogs.php' !== $name ) {
			return isset( $all['page_types'], $all['settings'] ) && is_array( $all['page_types'] ) && is_array( $all['settings'] );
		}
		foreach ( $all as $address => $site ) {
			if ( ! is_string( $site ) || ! preg_match( '~^[mc]\d+\z~', $site ) || ! preg_match( '~^[a-zA-Z0-9+.%\~!:()/_-]+\z~', $address ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * lane cache-php. Why a person decides about the rule when a cache plugin has made PHP files there.
	 *
	 * @param array $who Name of the plugin => 1.
	 * @return array Reasons for a question.
	 */
	private static function made( $who ) {
		return $who ? array( 'There are PHP files that ' . implode( ' and ', array_keys( $who ) ) . ( 1 === count( $who ) ? ' has' : ' have' ) . ' made. Saved pages can need them.' ) : array();
	}

	/**
	 * Does this look like a compiled template of Smarty, Twig (Timber) or Blade (themes made with Sage)? Only other code includes those.
	 *
	 * That is no proof: everybody can copy their first and last lines, and no list of words knows every way in. So such a file is
	 * never harmless, and it is a point of its own. With something in it that a page has no need for it is a file that nobody knows.
	 *
	 * @param string $path File.
	 * @return bool
	 */
	private static function is_template( $path ) {
		if ( GuardNgin_Sight::ask( 'filesize', $path ) > 300 * KB_IN_BYTES ) {
			return false; // Reading code in pieces needs up to a hundred times its size.
		}
		$name = basename( $path );
		$code = GuardNgin_Sight::text( $path );
		if ( preg_match( '~^[0-9a-f]{40}_\d+\.\w+[._].+\.php$~', $name ) ) {
			$is = preg_match( '~\A<\?php\s+/\* Smarty version \d[^\n]*, created on [^\n]+\s+from \'[^\n]+\' \*/\s+/\* @var \\\\?Smarty~', $code );
		} elseif ( preg_match( '~^class __TwigTemplate_\w+ extends ~m', $code ) ) {
			$is = true;
		} else {
			$is = preg_match( '~^[0-9a-f]{32,40}\.php$~', $name ) && preg_match( '~<\?php /\*\*PATH (\S[^\n]*\.blade\.php) ENDPATH\*\*/ \?>\s*\z~', $code, $m ) && @is_file( $m[1] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		return $is && ! self::does_more( $code );
	}

	/**
	 * Is there something in this code that a template has no need for: a command, a request, a file, a function whose name is a
	 * value? Only code counts, not the text of the page that is in it.
	 *
	 * @param string $code Content of a PHP file.
	 * @return bool True also when this server cannot tell code from text.
	 */
	private static function does_more( $code ) {
		if ( ! function_exists( 'token_get_all' ) ) {
			return true;
		}
		$text = '';
		foreach ( token_get_all( $code ) as $t ) {
			$is = is_array( $t ) ? $t[0] : 0;
			if ( T_CONSTANT_ENCAPSED_STRING === $is ) {
				// The name of a function, the path of a file of PHP, or a text.
				$text .= preg_match( '~^.[\w\\\\]+.$~', $t[1] ) ? '"n"' : ( preg_match( '~^.[^:]+\.php.$~', $t[1] ) ? '"p"' : '""' );
			} elseif ( in_array( $is, array( T_WHITESPACE, T_INLINE_HTML, T_COMMENT, T_DOC_COMMENT, T_ENCAPSED_AND_WHITESPACE ), true ) ) {
				$text .= ' ';
			} else {
				$text .= $is ? $t[1] : $t;
			}
		}
		$text = (string) preg_replace(
			array(
				'~\s*(->|::|[()\[\],;])\s*~',
				// So Twig and Smarty call a function that the theme has given to them.
				'~\$this->env->get(?:Function|Filter|Test)\("n"\)->getCallable\(\)(?=[(,])~',
				'~\$_smarty_tpl->(?:(?:smarty->)?registered_plugins\[(?:"n"|Smarty::\w+)\]\["n"\]\[0\]|getSmarty\(\)->getModifierCallback\("n"\))(?=[(,])~',
				'~\bcall_user_func_array\(own,~',
				// The file with a function of Smarty.
				'~\b(?:include|require)(?:_once)?\s*\(?"p"~',
			),
			array( '$1', 'own', 'own', 'own(', '' ),
			$text
		);
		$bad  = 'eval|assert|include|include_once|require|require_once|call_user_func\w*|func_get_args?|create_function|forward_static_call\w*|register_\w+'
			. '|base64_\w+|hex2bin|gz\w+|str_rot13|unserialize|(?:shell_)?exec|system|passthru|popen|proc_open|pcntl_\w+|dl|putenv|ini_set|mail|filter_input\w*|getallheaders|apache_\w+|getenv|parse_str'
			. '|curl_\w+|p?fsockopen|stream_\w+|socket_\w+|f(?:open|write|puts)|file|file_\w+|readfile|move_uploaded_file|copy|rename|unlink|mkdir|ch(?:mod|own)|symlink|wp_(?:insert|update|create|delete|set|remote|safe_remote)_\w+|update_\w+|add_(?:action|filter|option)';
		return 1 === preg_match( '~`|\$_(?:GET|POST|REQUEST|COOKIE|FILES|SERVER|ENV)\b|\$[${]|(?<![\w>:$])(?<!function )(?:' . $bad . ')\b(?=\s*[("$])~i', $text )
			// $a( 1 ), $a[0]( 1 ), ( $a )( 1 ), "a"( 1 ), new $a( 1 ).
			|| 1 === preg_match( '~(?:\$\w+|[\]}"]|(?<!\})\))\(~', $text )
			|| 1 === preg_match( '~\b(?:array_(?:map|filter|walk\w*|reduce|u\w+|\w+_u\w+)|u[ak]?sort|preg_replace_callback\w*|iterator_apply|ob_start|set_\w+_handler)\([^;]*"n"~i', $text )
			|| 1 === preg_match( '~\b(?:Reflection\w+|Spl(?:Temp)?FileObject|FFI)\b~i', $text );
	}

	/**
	 * Has the front page an address of a PHP file in this folder, or did somebody open one, as far as the log can be read?
	 *
	 * @param string $name Folder.
	 * @return array Reasons for a question.
	 */
	private static function opened( $name ) {
		$out  = array();
		$path = '/' . preg_quote( $name, '~' ) . '/[^\s"\'<>?]*\.(?:php[0-9]?|phtml|phar)\b';
		$dir  = preg_quote( basename( WP_CONTENT_DIR ), '~' );
		$body = self::ask( home_url( '/' ) )['body'];
		if ( preg_match( '~' . $dir . $path . '~i', $body ) ) {
			$out[] = 'The front page has the address of a PHP file in ' . self::names( array( $name ) ) . '.';
		}
		foreach ( self::logs() as $log ) {
			if ( preg_match_all( '~"[A-Z]+ [^"\s]*' . $dir . '(' . $path . ')[^"\s]* HTTP/[\d.]+" 200 ~i', GuardNgin_Tools::tail( $log, self::LOG ), $m ) ) {
				// Robots open the empty index.php of every folder.
				$seen = array_filter(
					array_unique( $m[1] ),
					static function ( $file ) use ( $name ) {
						$at   = rawurldecode( $file );
						$file = WP_CONTENT_DIR . $at;
						// lane cache-own: our own tests are in the log too. Their files are gone by now, or they are ours to the last letter.
						if ( preg_match( '~\A/' . preg_quote( $name, '~' ) . '/' . self::PROBE . '[a-z0-9]{12}(?:/x)?\.php\z~', $at ) && ( false === GuardNgin_Sight::ask( 'file_exists', $file ) || self::tested( $name, $file ) ) ) {
							return false;
						}
						return GuardNgin_Sight::is_file( $file ) ? ! self::harmless( $file ) : 'index.php' !== basename( $file );
					}
				);
				if ( $seen ) {
					$out[] = 'The log of the server says that somebody opened PHP files there: ' . GuardNgin_Tools::join( array_map( 'basename', $seen ), 3 ) . '.';
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Logs of the web server that the hosting puts beside the website. Most often there are none, or PHP may not read them.
	 *
	 * @return array Paths, newest first.
	 */
	private static function logs() {
		if ( null !== self::$logs ) {
			return self::$logs;
		}
		$out = array();
		foreach ( array_unique( array_filter( array( GuardNgin_Tidy::home(), dirname( ABSPATH ) ) ) ) as $dir ) {
			foreach ( array( '/access-logs/*', '/logs/*access*', '/logs/*/*access*' ) as $where ) {
				// They are not of the website, and PHP may not look there on most servers. So that is no gap in the check.
				$out += GuardNgin_Sight::aside(
					static function () use ( $dir, $where ) {
						$here = array();
						foreach ( GuardNgin_Sight::glob( untrailingslashit( $dir ) . $where ) as $file ) {
							if ( ! preg_match( '~\.(gz|bz2|zip)$~', $file ) && GuardNgin_Sight::is_file( $file ) && GuardNgin_Sight::readable( $file ) ) {
								$here[ $file ] = (int) GuardNgin_Sight::ask( 'filemtime', $file );
							}
						}
						return $here;
					}
				);
			}
		}
		arsort( $out );
		return array_slice( array_keys( $out ), 0, self::LOGS );
	}

	/**
	 * Folders and files with the code that works on this website.
	 *
	 * @return array Path => name.
	 */
	private static function code() {
		$out = array();
		foreach ( array_unique( array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() ) ) as $file ) {
			$dir                                 = false === strpos( $file, '/' ) ? $file : strtok( $file, '/' );
			$out[ WP_PLUGIN_DIR . '/' . $dir ] = $dir;
		}
		unset( $out[ WP_PLUGIN_DIR . '/' . dirname( GUARDNGIN_BASENAME ) ] );
		$out[ WPMU_PLUGIN_DIR ]                  = 'mu-plugins';
		$out[ get_template_directory() ]   = 'the theme';
		$out[ get_stylesheet_directory() ] = 'the theme';
		return array_filter( $out, array( 'GuardNgin_Sight', 'there' ), ARRAY_FILTER_USE_KEY );
	}

	/**
	 * Does a plugin or the theme use the address of a PHP file in a cache folder?
	 *
	 * All code of a website can be tens of thousands of files. So every plugin has a sum of its own, and only what is new or has changed is
	 * read again.
	 *
	 * @param GuardNgin_Job $job Place. code = folders to read, of = folder => its sum, and what was found in it.
	 * @return bool False = go on in the next request.
	 */
	private static function read_code( $job ) {
		if ( array() === $job->data['code'] ) {
			return true;
		}
		$all = self::code();
		if ( ! isset( $job->data['of'] ) ) { // Also in a job of the version before.
			$known     = self::state();
			$known     = isset( $known['code']['of'] ) ? $known['code']['of'] : array();
			$job->data = array( 'code' => array(), 'of' => array(), 'at' => '' ) + $job->data;
			foreach ( array_keys( $all ) as $dir ) {
				$sum = self::sum( $dir );
				$key = GuardNgin_Tools::short( $dir );
				if ( isset( $known[ $key ] ) && $sum === $known[ $key ][0] ) {
					$job->data['of'][ $key ] = $known[ $key ];
				} else {
					$job->data['of'][ $key ] = array( $sum, '' );
					$job->data['code'][]     = $dir;
				}
			}
		}
		$read = (bool) $job->data['code'];
		while ( $job->data['code'] ) {
			$dir  = $job->data['code'][0];
			$key  = GuardNgin_Tools::short( $dir );
			$name = isset( $all[ $dir ] ) ? $all[ $dir ] : '';
			$each = static function ( $f ) use ( $job, $key, $name ) {
				if ( ! $job->data['of'][ $key ][1] && self::has_address( $f->getPathname() ) ) {
					$job->data['of'][ $key ][1] = $name . ' uses the address of a PHP file in a cache folder (' . $f->getFilename() . ').';
				}
			};
			if ( is_file( $dir ) ) {
				$each( new SplFileInfo( $dir ) );
			} elseif ( ! GuardNgin_Tools::walk( $dir, $each, $job->data['at'] ) ) {
				return false;
			}
			if ( GuardNgin_Sight::has( 'files' ) ) {
				$job->data['of'][ $key ][0] = ''; // Code that could not be read is not known: then it is read again the next time.
			}
			$job->data['at'] = '';
			array_shift( $job->data['code'] );
		}
		$hit = array_filter( array_column( $job->data['of'], 1 ) );
		if ( ! $hit && GuardNgin_Tools::active( 'autoptimize/autoptimize.php' ) && ! get_option( 'autoptimize_cache_nogzip' ) ) {
			// Its names are made of parts, so the search does not find them.
			$hit = array( 'Autoptimize sends its CSS and JavaScript through PHP files. The setting "Save aggregated script/css as static files" changes that.' );
		}
		self::note( 'code', null );
		self::note( 'code', array( 'of' => $job->data['of'], 'hit' => $hit ? reset( $hit ) : '' ) );
		return ! $read || GuardNgin_Job::more();
	}

	/**
	 * A sum that changes with the version of a plugin or theme, and with a change of a file at its top.
	 *
	 * @param string $dir Folder, or a plugin that is one file.
	 * @return string
	 */
	private static function sum( $dir ) {
		$sum = $dir;
		// A new version has a new main file, whatever its name is.
		foreach ( GuardNgin_Sight::is_dir( $dir ) ? array_merge( GuardNgin_Sight::glob( $dir . '/*.php' ), GuardNgin_Sight::glob( $dir . '/*.css' ) ) : array( $dir ) as $file ) {
			$sum .= basename( $file ) . GuardNgin_Sight::ask( 'filemtime', $file ) . ',';
		}
		return md5( $sum . GUARDNGIN_VERSION );
	}

	/**
	 * Does this file of a plugin have such an address? Paths on the server do not count: including a file still works.
	 *
	 * @param string $path File.
	 * @return bool
	 */
	public static function has_address( $path ) {
		if ( ! preg_match( '~\.(php\d?|phtml|inc|js)$~i', $path ) || ! GuardNgin_Sight::is_file( $path ) || GuardNgin_Sight::ask( 'filesize', $path ) > 3 * MB_IN_BYTES ) {
			return false;
		}
		$text = GuardNgin_Sight::text( $path ); // Says it when PHP may not read it.
		$dirs = '/(?:' . implode( '|', array_map( 'preg_quote', self::FOLDERS ) ) . ')/';
		if ( ! preg_match( '~' . $dirs . '~', $text ) ) {
			return false;
		}
		$file = '[^\s"\'<>;*)]*\.(?:php\d?|phtml|phar)\b';
		foreach ( explode( "\n", $text ) as $line ) {
			if ( preg_match( '~' . $dirs . '~', $line ) && ! preg_match( '~^\s*(\*|//|#|/\*)~', $line ) && preg_match( '~(?:content_url|WP_CONTENT_URL|site_url|home_url|siteurl)\b.{0,120}?' . $dirs . '(?:' . $file . '|[^\s"\'<>;*)]*["\']\s*\..{0,80}?\.(?:php\d?|phtml|phar)[\'"])|(?:https?:[^\s"\'<>]*|["\'(])/wp-content' . $dirs . $file . '~', $line ) ) {
				return true;
			}
		}
		return false;
	}
}
