<?php
/**
 * Tests: no PHP file opens in the folders of a cache, and everything else in them opens as before.
 *
 * The pretend server reads the real .htaccess files as Apache does it. That Apache really does it is proven by hand, see
 * QA-CHECKLIST.md: these tests are about what GuardNgin does with the answers.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'house' ) as $gn_file ) {
	require_once $gn_file;
}
foreach ( array(
	'content_url'              => 'return "https://www.example.com/wp-content/" . ltrim( $a, "/" );',
	'includes_url'             => 'return "https://www.example.com/wp-includes/" . ltrim( $a, "/" );',
	'set_url_scheme'           => 'return $a;',
	'get_template_directory'   => 'return WP_CONTENT_DIR . "/themes/parent";',
	'get_stylesheet_directory' => 'return WP_CONTENT_DIR . "/themes/child";',
) as $cache_name => $cache_code ) {
	if ( ! function_exists( $cache_name ) ) {
		eval( "function $cache_name( \$a = '', \$b = null ) { $cache_code }" );
	}
}
GuardNgin_Cache_Rule::$logs = array();
// The checks load it.
is_file( ABSPATH . 'wp-admin/includes/update.php' ) || file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );

const CACHE_FILES = array(
	'cache/wp-rocket/www.example.com/index.html'                => '<html>Home</html>',
	'cache/wp-rocket/www.example.com/index.php/post/index.html' => '<html>Post</html>',
	'cache/min/1/a.css'                                         => 'body{color:red}',
	'cache/min/1/a.js'                                          => 'var a = 1;',
);

/**
 * A web server that reads the real files.
 *
 * @param string $kind good, deaf (does not follow .htaccess), dies (an error with FilesMatch in .htaccess), slow (follows
 *                     a file that is some questions old), down, wall (refuses this server), shut (refuses PHP by itself),
 *                     breaks (with the rule in the real folder CSS is sent as text), late (dies only in the real folder),
 *                     nophp (sends the text of PHP files), half (refuses x.php by itself, but not x.php/a), all (with the
 *                     rule it refuses every file), gone (404 for the whole folder), clears (somebody clears the cache in
 *                     the middle of the test), odd (PHP files give an error, all others open), busy (with the rule in the
 *                     real folder the server has no time: 503).
 *
 * $GLOBALS['cache_page'] = array( php, saved ): a page cache that saves the front page at the first visit. Headers of the
 * page from PHP, and of the saved one. $GLOBALS['cache_with'] = array( address => answer ) as long as the rule is there.
 */
function cache_server( $kind ) {
	$GLOBALS['cache_seen'] = array();
	$GLOBALS['server']     = static function ( $url ) use ( $kind ) {
		$say  = static function ( $code, $body = '', $type = 'text/html' ) {
			return array( 'code' => $code, 'headers' => array( 'Content-Type' => $type ), 'body' => $body );
		};
		$path = rawurldecode( ltrim( strtok( substr( $url, strlen( 'https://www.example.com' ) ), '?' ), '/' ) );
		if ( 'down' === $kind ) {
			return new WP_Error( 'x', 'no answer' );
		}
		if ( 'wall' === $kind ) {
			return $say( 403, 'no robots' );
		}
		$with = isset( $GLOBALS['cache_with'][ $path ] ) && false !== strpos( (string) cache_htaccess(), 'BEGIN GuardNgin' ) ? $GLOBALS['cache_with'][ $path ] : null;
		if ( $with ) {
			return is_array( $with ) ? array( 'code' => $with[0], 'headers' => $with[2], 'body' => $with[1] ) : new WP_Error( 'x', 'too late' );
		}
		if ( '' === $path && isset( $GLOBALS['cache_page'] ) ) {
			$file                      = WP_CONTENT_DIR . '/cache/wp-rocket/www.example.com/index.html';
			$from                      = is_file( $file ) ? 1 : 0;
			$GLOBALS['cache_visits'][] = $from ? 'saved' : 'php';
			$from || cache_put( 'cache/wp-rocket/www.example.com/index.html', '<html>Home</html>' );
			return array( 'code' => 200, 'headers' => $GLOBALS['cache_page'][ $from ], 'body' => '<html>Home</html>' );
		}
		if ( '' === $path ) {
			if ( 'clears' === $kind && cache_htaccess() ) {
				unlink( WP_CONTENT_DIR . '/cache/.htaccess' );
			}
			return $say( isset( $GLOBALS['cache_home_code'] ) ? $GLOBALS['cache_home_code'] : 200, isset( $GLOBALS['cache_home'] ) ? $GLOBALS['cache_home'] : '<html>Home</html>' );
		}
		if ( 'gone' === $kind && 0 === strpos( $path, 'wp-content/' ) ) {
			return $say( 404, 'not here' );
		}
		if ( 0 === strpos( $path, 'wp-includes/' ) ) {
			return $say( 200, 'a{}', 'text/css' );
		}
		// The file, and what comes after it as in x.php/a.
		$file = ABSPATH;
		$dirs = array();
		foreach ( explode( '/', $path ) as $part ) {
			$file .= ( ABSPATH === $file ? '' : '/' ) . $part;
			if ( is_file( $file ) ) {
				break;
			}
			$dirs[] = $file;
		}
		$name = basename( $file );
		$no   = ( 'shut' === $kind && preg_match( '~\.php$~', $name ) ) || ( 'half' === $kind && preg_match( '~\.php$~', $path ) );
		foreach ( $dirs as $dir ) {
			$text = is_file( "$dir/.htaccess" ) ? file_get_contents( "$dir/.htaccess" ) : '';
			if ( 'slow' === $kind && $text ) {
				$n = &$GLOBALS['cache_seen'][ md5( $dir . $text ) ];
				if ( ++$n < 4 ) {
					continue;
				}
			}
			$real = false === strpos( $dir, 'guardngin-test-' );
			if ( 'busy' === $kind && $real && false !== strpos( $text, '<FilesMatch' ) ) {
				return $say( 503, 'Service Unavailable' );
			}
			if ( 'odd' === $kind && false !== strpos( $text, '<FilesMatch' ) && '.php' === substr( $name, -4 ) ) {
				return $say( 500, 'Internal Server Error' );
			}
			if ( ( 'dies' === $kind || ( 'late' === $kind && $real ) ) && false !== strpos( $text, '<FilesMatch' ) ) {
				return $say( 500, 'Internal Server Error' );
			}
			if ( 'deaf' === $kind ) {
				continue;
			}
			// The last word has the deepest folder.
			preg_match_all( '~<Files(Match)? "?([^">]+)"?>(.*?)</Files~s', $text, $m, PREG_SET_ORDER );
			foreach ( $m as $r ) {
				if ( $r[1] ? preg_match( '~' . $r[2] . '~', $name ) : fnmatch( $r[2], $name ) ) {
					$no = false !== strpos( $r[3], 'denied' );
				}
				$no = $no || 'all' === $kind;
			}
			if ( 'breaks' === $kind && $real && false !== strpos( $text, '<FilesMatch' ) && '.css' === substr( $name, -4 ) ) {
				return $say( 200, file_get_contents( $file ), 'text/plain' );
			}
		}
		if ( $no ) {
			return $say( 403, 'Forbidden' );
		}
		if ( ! is_file( $file ) ) {
			return $say( 404, 'not here' );
		}
		if ( preg_match( '~\.php$~', $name ) && 'nophp' !== $kind ) {
			ob_start();
			include $file;
			return $say( 200, ob_get_clean() );
		}
		$types = array( 'css' => 'text/css', 'js' => 'text/javascript', 'html' => 'text/html' );
		$end   = pathinfo( $name, PATHINFO_EXTENSION );
		return $say( 200, file_get_contents( $file ), isset( $types[ $end ] ) ? $types[ $end ] : 'text/plain' );
	};
}

/** The PHP file of our own test. */
function cache_own_test() {
	return "<?php\n// Test of GuardNgin, for some seconds. It says one word.\necho strrev( 'abcdefghij0123456789' );\n";
}

/** One more file in wp-content. */
function cache_put( $file, $text ) {
	$file = WP_CONTENT_DIR . '/' . $file;
	is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0777, true );
	file_put_contents( $file, $text );
}

/** A website with these files in wp-content, and nothing remembered. */
function cache_site( $files = array(), $kind = 'good' ) {
	foreach ( GuardNgin_Cache_Rule::FOLDERS as $dir ) {
		is_link( WP_CONTENT_DIR . '/' . $dir ) ? unlink( WP_CONTENT_DIR . '/' . $dir ) : wipe( WP_CONTENT_DIR . '/' . $dir );
	}
	house( $files + CACHE_FILES + array( 'plugins/hello/hello.php' => '<?php // Hello.' ), array() );
	$GLOBALS['options'] = array( 'active_plugins' => array( 'hello/hello.php' ) );
	unset( $GLOBALS['cache_home'], $GLOBALS['cache_home_code'], $GLOBALS['cache_page'], $GLOBALS['cache_with'] );
	$GLOBALS['cache_visits'] = array();
	cache_server( $kind );
}

/** The points of the check, in as many requests as it wants. */
function cache_points() {
	$job = new GuardNgin_Job();
	for ( $n = 0; $n < 300; $n++ ) {
		$out = GuardNgin_Check_Files::cache_rule( $job );
		// Between two requests everything goes through the database.
		$job->data = unserialize( serialize( $job->data ) );
		if ( null !== $out ) {
			$GLOBALS['cache_pieces'] = $n + 1;
			return array_column( $out, null, 'id' );
		}
	}
	return array( 'files-cache-rule' => array( 'status' => 'never ends', 'fix' => '', 'detail' => '', 'title' => '' ) );
}

/** The point about the rule: status and fix. */
function cache_point() {
	$i = cache_points();
	return isset( $i['files-cache-rule'] ) ? array( $i['files-cache-rule']['status'], $i['files-cache-rule']['fix'] ) : array();
}

/** The .htaccess of the cache folder. */
function cache_htaccess( $dir = 'cache' ) {
	clearstatcache();
	return is_file( WP_CONTENT_DIR . "/$dir/.htaccess" ) ? file_get_contents( WP_CONTENT_DIR . "/$dir/.htaccess" ) : null;
}

/** Everything that a test may leave behind: test folders, files beside .htaccess, an open mark. */
function cache_left() {
	$out = array();
	foreach ( GuardNgin_Cache_Rule::FOLDERS as $dir ) {
		foreach ( is_dir( WP_CONTENT_DIR . "/$dir" ) ? scandir( WP_CONTENT_DIR . "/$dir" ) : array() as $f ) {
			if ( preg_match( '~^guardngin-test-|^\.htaccess.+~', $f ) ) {
				$out[] = "$dir/$f";
			}
		}
	}
	return get_option( GuardNgin_Cache_Rule::OPEN ) ? array_merge( $out, array( 'open' ) ) : $out;
}

/** What a visitor gets for a file in wp-content. */
function cache_get( $path ) {
	$r = GuardNgin_Tools::get( 'https://www.example.com/wp-content/' . $path );
	return array( $r['code'], $r['body'] );
}

/** Run the fix as the timer does. */
function cache_night() {
	return GuardNgin_Fixes::apply( 'cache-no-php', 'automatic' );
}

/** The same when WordPress alone needed so many seconds, and in the next request again. */
function cache_late( $seconds, $by = 'automatic' ) {
	GuardNgin_Job::$from = GuardNgin_Rules::now() - $seconds;
	$first               = GuardNgin_Fixes::apply( 'cache-no-php', $by );
	GuardNgin_Job::$from = GuardNgin_Rules::now() - $seconds;
	$then                = empty( $first['fresh'] ) ? $first : GuardNgin_Fixes::apply( 'cache-no-php', $by );
	GuardNgin_Job::$from = null;
	return $then;
}

/** What the first request after an update does. */
function cache_update() {
	$is                    = $GLOBALS['stub_admin'];
	$GLOBALS['stub_admin'] = true;
	GuardNgin_Schedule::upgrade();
	$GLOBALS['stub_admin'] = $is;
	same( 'update: it ran', GUARDNGIN_VERSION, get_option( GuardNgin_Schedule::VERSION ) );
}

const CACHE_PART = "# BEGIN GuardNgin\n# A cache needs no PHP files: none may open here\n<FilesMatch \"\\.(?i:php[0-9]?|phtml|phar)$\">\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n</FilesMatch>\n# END GuardNgin\n";

group( 'cache rule: the normal case', static function () {
	cache_site( array( 'et-cache/12/et-core.css' => 'a{}', 'cache/x.php' => '<?php echo "it runs";' ) );
	same( 'cache: before, PHP runs there', array( 200, 'it runs' ), cache_get( 'cache/x.php' ) );
	unlink( WP_CONTENT_DIR . '/cache/x.php' );
	same( 'cache: a point that repairs itself', array( 'fix', 'cache-no-php' ), cache_point() );
	same( 'cache: the check leaves nothing', array( array(), null ), array( cache_left(), cache_htaccess() ) );
	$r = cache_night();
	same( 'cache: done', array( true, CACHE_PART, CACHE_PART ), array( $r['ok'], cache_htaccess(), cache_htaccess( 'et-cache' ) ) );
	same( 'cache: names both folders', 1, preg_match( '~wp-content/cache, wp-content/et-cache~', $r['message'] ) );
	same( 'cache: nothing is left', array(), cache_left() );
	same( 'cache: ok now', array( 'ok', '' ), cache_point() );
	file_put_contents( WP_CONTENT_DIR . '/cache/x.php', '<?php echo "it runs";' );
	file_put_contents( WP_CONTENT_DIR . '/cache/min/1/Y.PHP', '<?php echo "it runs";' );
	same( 'cache: PHP is refused', array( 403, 403, 403 ), array( cache_get( 'cache/x.php' )[0], cache_get( 'cache/x.php/a' )[0], cache_get( 'cache/min/1/Y.PHP' )[0] ) );
	same( 'cache: a page below a folder index.php opens', array( 200, '<html>Post</html>' ), cache_get( 'cache/wp-rocket/www.example.com/index.php/post/index.html' ) );
	same( 'cache: CSS opens', array( 200, 'body{color:red}' ), cache_get( 'cache/min/1/a.css' ) );
	$line = GuardNgin_Fixes::log()[0];
	same( 'cache: Undo', array( true, null, null ), array( GuardNgin_Fixes::undo( $line['key'] )['ok'], cache_htaccess(), cache_htaccess( 'et-cache' ) ) );
	same( 'cache: PHP opens again', array( 200, 'it runs' ), cache_get( 'cache/x.php' ) );
	unlink( WP_CONTENT_DIR . '/cache/x.php' );
	unlink( WP_CONTENT_DIR . '/cache/min/1/Y.PHP' );
	$i = GuardNgin_Fixes::judge( cache_points()['files-cache-rule'] );
	same( 'cache: after Undo a person decides', array( 'ask', 1 ), array( $i['status'], preg_match( '~took this fix back~', $i['detail'] ) ) );
} );

group( 'cache rule: which folders', static function () {
	cache_site();
	wipe( WP_CONTENT_DIR . '/cache' );
	same( 'folders: none, no point', array(), cache_points() );
	mkdir( WP_CONTENT_DIR . '/elsewhere' );
	file_put_contents( WP_CONTENT_DIR . '/elsewhere/a.css', 'a{}' );
	symlink( WP_CONTENT_DIR . '/elsewhere', WP_CONTENT_DIR . '/cache' );
	same( 'folders: a link is not followed', array(), cache_points() );
	unlink( WP_CONTENT_DIR . '/cache' );
	wipe( WP_CONTENT_DIR . '/elsewhere' );
	cache_site();
	$GLOBALS['stub_multisite'] = true;
	$GLOBALS['main_site']      = false;
	same( 'folders: another site of a network does nothing', array(), cache_points() );
	$GLOBALS['main_site'] = true;
	same( 'folders: the main site does', array( 'fix', 'cache-no-php' ), cache_point() );
	unset( $GLOBALS['main_site'] );
} );

group( 'cache rule: lines of somebody else', static function () {
	foreach ( array(
		'lines'        => "Options -Indexes\n",
		'windows'      => "Options -Indexes\r\nHeader set X-A b\r\n",
		'no end'       => "# BEGIN supercache\nOptions -Indexes\n# END supercache",
		'windows, no'  => "A\r\nB",
		'empty lines'  => "\n\n  Options -Indexes\n\n\n",
		'only a space' => ' ',
		'an old Mac'   => "A\rB\r",
		'windows, and one more sign' => "A\r\nB\r",
	) as $n => $text ) {
		cache_site( array( 'cache/.htaccess' => $text ) );
		cache_point();
		same( "foreign $n: written", true, cache_night()['ok'] );
		$now = cache_htaccess();
		same( "foreign $n: the lines stay in front", array( 0, 1, false ), array( strpos( $now, $text ), substr_count( $now, '# BEGIN GuardNgin' ), "\r\n" === substr( $text, -2 ) && preg_match( '~(?<!\r)\n~', $now ) > 0 ) );
		same( "foreign $n: known as ours", true, GuardNgin_Cache_Rule::is_there( 'cache' ) );
		GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
		same( "foreign $n: every byte is back", $text, cache_htaccess() );
	}
	// Another program wrote the line end in front of our part.
	$part = str_replace( "\n", "\r\n", rtrim( CACHE_PART, "\n" ) );
	same( 'foreign: another line end in front', array( "A\n", "A\r", "A\r\nB" ), array( GuardNgin_Cache_Rule::with( "A\n" . $part, false ), GuardNgin_Cache_Rule::with( "A\r\n" . rtrim( CACHE_PART, "\n" ), false ), GuardNgin_Cache_Rule::with( "A\r\nB\r\n" . $part, false ) ) );
	// Somebody adds lines after ours.
	cache_site();
	cache_point();
	cache_night();
	file_put_contents( WP_CONTENT_DIR . '/cache/.htaccess', "Header set X-A b\n", FILE_APPEND );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'foreign after: they stay', "Header set X-A b\n", cache_htaccess() );
	// What GuardNgin does not write in.
	foreach ( array(
		'half'       => array( "# BEGIN GuardNgin\nOptions -Indexes\n", 'markers of GuardNgin' ),
		'mixed'      => array( str_replace( '</FilesMatch>', "</FilesMatch>\nOptions -Indexes", str_replace( 'denied', 'granted', str_replace( 'FilesMatch "', 'FilesMatch "x', CACHE_PART ) ) ), 'markers of GuardNgin' ),
		'litespeed'  => array( "# LSCACHE_STATIC_PROTECT_V3\nOptions -Indexes\n", 'LiteSpeed Cache' ),
	) as $n => list( $text, $say ) ) {
		cache_site( array( 'cache/.htaccess' => $text ) );
		$i = cache_points()['files-cache-rule'];
		same( "blocked $n: a person must ask the hosting", array( 'ask', '', 1, 1 ), array( $i['status'], $i['fix'], preg_match( '~' . $say . '~', $i['detail'] ), preg_match( '~Ask the hosting company~', $i['detail'] ) ) );
		same( "blocked $n: not written", array( false, $text, array() ), array( GuardNgin_Fixes::apply( 'cache-no-php', 'anna' )['ok'], cache_htaccess(), cache_left() ) );
	}
	cache_site();
	file_put_contents( WP_CONTENT_DIR . '/rules', 'Options -Indexes' );
	symlink( WP_CONTENT_DIR . '/rules', WP_CONTENT_DIR . '/cache/.htaccess' );
	same( 'blocked link', array( 'ask', '' ), cache_point() );
	same( 'blocked link: not written', array( false, 'Options -Indexes', true ), array( GuardNgin_Fixes::apply( 'cache-no-php', 'anna' )['ok'], cache_htaccess(), is_link( WP_CONTENT_DIR . '/cache/.htaccess' ) ) );
	unlink( WP_CONTENT_DIR . '/rules' );
} );

group( 'cache rule: other servers', static function () {
	$was = "Options -Indexes\n";
	foreach ( array( 'deaf' => 'does not follow', 'dies' => 'other files of the folder do not open', 'late' => 'other files of the folder do not open', 'breaks' => 'as before' ) as $kind => $say ) {
		cache_site( array( 'cache/.htaccess' => $was ), $kind );
		same( "server $kind: a point", array( 'fix', 'cache-no-php' ), cache_point() );
		$r    = cache_night();
		same( "server $kind: did not work, nothing is left", array( false, 1, $was, array() ), array( $r['ok'], preg_match( "~$say~", $r['message'] ), cache_htaccess(), cache_left() ) );
		$i = cache_points()['files-cache-rule'];
		same( "server $kind: now the hosting company", array( 'ask', '', 'hosting' ), array( $i['status'], $i['fix'], placed_cache( $i ) ) );
		same( "server $kind: the site is as before", array( 200, 'body{color:red}' ), cache_get( 'cache/min/1/a.css' ) );
	}
	// Two folders on such a server: one test is enough, and one sentence.
	foreach ( array( 'dies', 'deaf' ) as $kind ) {
		cache_site( array( 'et-cache/a.css' => 'b{}' ), $kind );
		cache_point();
		$inner             = $GLOBALS['server'];
		$asked             = array();
		$GLOBALS['server'] = static function ( $url ) use ( $inner, &$asked ) {
			$asked[ strpos( $url, 'et-cache/' ) ? 'second' : 'first' ] = true;
			return $inner( $url );
		};
		$say = cache_night()['message'];
		same( "server $kind: the second folder is not asked", array( 'first' ), array_keys( $asked ) );
	}
	$i = cache_points()['files-cache-rule'];
	same( 'server deaf: two folders, tested once, said once', array( 1, 1, 'ask', 1, 1 ), array( substr_count( $say, 'does not follow' ), preg_match( '~^Not possible: [^:]*\.htaccess\.$~', $say ), $i['status'], substr_count( $i['detail'], 'does not follow' ), preg_match( '~run in wp-content/cache, wp-content/et-cache,~', $i['detail'] ) ) );
	cache_site( array( 'et-cache/a.css' => 'b{}' ), 'dies' );
	cache_point();
	$say = cache_night()['message'];
	same( 'server dies: two folders, said once, and nobody is asked again', array( 1, 'ask', array() ), array( preg_match( '~^Not possible: [^:]*open any more\.$~', $say ), cache_point()[0], GuardNgin_Cache_Rule::known()['dark'] ) );
	same( 'server dies: both are known', array( 'cache', 'et-cache' ), array_keys( GuardNgin_Cache_Rule::known()['no'] ) );
	// With an error in the first test folder the real folder is never touched.
	foreach ( array( 'dies', 'all' ) as $kind ) {
		cache_site( array(), $kind );
		cache_point();
		$GLOBALS['cache_wrote'] = false;
		$inner                  = $GLOBALS['server'];
		$GLOBALS['server']      = static function ( $url ) use ( $inner ) {
			$GLOBALS['cache_wrote'] = $GLOBALS['cache_wrote'] || null !== cache_htaccess();
			return $inner( $url );
		};
		cache_night();
		same( "server $kind: the real folder never had the rule", false, $GLOBALS['cache_wrote'] );
	}

	cache_site( array(), 'slow' );
	cache_point();
	same( 'server slow: waits for it', array( true, CACHE_PART, array() ), array( cache_night()['ok'], cache_htaccess(), cache_left() ) );

	// The server stops PHP after 30 seconds, and this request has used some of them.
	foreach ( array( array( 0, array( 1, 0 ) ), array( 21.95, array( 0, 1 ) ), array( 25, array( 0, 1 ) ) ) as list( $seconds, $want ) ) {
		cache_site( array(), 'deaf' );
		cache_point();
		$r = cache_late( $seconds );
		same( "time: a server that does not follow, after $seconds seconds of the request", array( $want, array(), null ), array( array( count( GuardNgin_Cache_Rule::known()['no'] ), preg_match( '~gave no clear answer~', $r['message'] ) ), cache_left(), cache_htaccess() ) );
	}
	cache_site( array(), 'good' );
	cache_point();
	same( 'time: a good server needs no more than that', array( true, CACHE_PART ), array( cache_late( 21 )['ok'], cache_htaccess() ) );
	cache_site( array( 'et-cache/a.css' => 'b{}' ), 'good' );
	cache_point();
	$r = cache_late( 9 );
	same( 'time: no other folder begins late', array( true, 1, CACHE_PART, null ), array( $r['ok'], preg_match( '~Folders for the next time: 1\.~', $r['message'] ), cache_htaccess(), cache_htaccess( 'et-cache' ) ) );
	$r = cache_night();
	same( 'time: and the next request does it', array( true, CACHE_PART ), array( $r['ok'], cache_htaccess( 'et-cache' ) ) );

	cache_site( array(), 'nophp' );
	same( 'server nophp: the text of PHP files is open', array( 'fix', 'cache-no-php' ), cache_point() );

	cache_site( array(), 'shut' );
	same( 'server shut: nothing to do', array( 'ok', '' ), cache_point() );
	$r = GuardNgin_Fixes::apply( 'cache-no-php', 'anna' );
	same( 'server shut: nothing is written', array( true, null, 1 ), array( $r['ok'], cache_htaccess(), preg_match( '~already~', $r['message'] ) ) );

	cache_site( array(), 'half' );
	same( 'server half: x.php/a opens, so it is not refused', array( 'fix', 'cache-no-php' ), cache_point() );
	same( 'server half: the rule', array( true, CACHE_PART ), array( cache_night()['ok'], cache_htaccess() ) );

	cache_site( array(), 'all' );
	cache_point();
	same( 'server all: other files must open, so no rule', array( false, null, array() ), array( cache_night()['ok'], cache_htaccess(), cache_left() ) );

	cache_site( array(), 'gone' );
	same( 'server gone: 404 for everything says nothing', array( 'info', '' ), cache_point() );

	cache_site( array(), 'clears' );
	cache_point();
	$r = cache_night();
	same( 'server clears: the rule is not there, so it is not done', array( false, 1, null, array() ), array( $r['ok'], preg_match( '~no clear answer~', $r['message'] ), cache_htaccess(), cache_left() ) );
	cache_server( 'good' );
	same( 'server clears: the next time', array( true, CACHE_PART ), array( cache_night()['ok'], cache_htaccess() ) );

	// The time is over after the first folder.
	cache_site( array( 'et-cache/a.css' => 'b{}' ) );
	cache_point();
	GuardNgin_Cache_Rule::$start = 0.0;
	$r                           = cache_night();
	GuardNgin_Cache_Rule::$start = 8.0;
	same( 'time: one folder now, the other the next time', array( true, 1, CACHE_PART, null, array( 'fix', 'cache-no-php' ) ), array( $r['ok'], preg_match( '~Folders for the next time: 1\.~', $r['message'] ), cache_htaccess(), cache_htaccess( 'et-cache' ), cache_point() ) );

	foreach ( array( 'down', 'wall' ) as $kind ) {
		cache_site( array(), $kind );
		same( "server $kind: it is not known", array( 'info', '' ), cache_point() );
		// It was open yesterday, and today the website does not answer.
		cache_server( 'good' );
		cache_site();
		cache_point();
		cache_server( $kind );
		$r = cache_night();
		same( "server $kind: nothing is changed", array( false, null, array(), 1 ), array( $r['ok'], cache_htaccess(), cache_left(), preg_match( '~no clear answer~', $r['message'] ) ) );
	}
	$e = count( get_option( GuardNgin_Events::OPTION, array() ) );
	cache_night();
	same( 'server wall: the second time without a line in History', $e, count( get_option( GuardNgin_Events::OPTION, array() ) ) );

	cache_site();
	cache_point();
	$GLOBALS['cache_home_code'] = 503;
	same( 'server: a website that is ill is left alone', array( false, null, array() ), array( cache_night()['ok'], cache_htaccess(), cache_left() ) );
} );

// "Press Check again" does not help on a website where every request is late: GuardNgin itself takes as many requests as it needs.
group( 'cache rule: a request of its own', static function () {
	$J     = 'GuardNgin_Job';
	$late  = static function ( $seconds = 9, $by = 'automatic', $soft = null ) use ( $J ) {
		$J::$from = GuardNgin_Rules::now() - $seconds;
		$J::clock( $soft );
		$r = GuardNgin_Fixes::apply( 'cache-no-php', $by );
		$J::clock( null );
		$J::$from = null;
		return $r;
	};
	$quiet = static function () {
		return array( count( GuardNgin_Fixes::log() ), count( GuardNgin_Events::all() ), GuardNgin_Fixes::off( 'cache-no-php' ), cache_htaccess(), cache_left() );
	};
	foreach ( array( 'known' => true, 'nobody has looked at it' => false ) as $what => $known ) {
		cache_site();
		$known && cache_point();
		$GLOBALS['asked'] = array();
		$r                = $late();
		same( "own, $what: the first request is too old, so it does nothing and says nothing", array( false, true, array( 0, 0, null, null, array() ), array() ), array( $r['ok'], ! empty( $r['fresh'] ), $quiet(), $GLOBALS['asked'] ) );
		for ( $n = 2; $n < 9 && ! empty( $r['fresh'] ); $n++ ) {
			$r = $late();
		}
		same( "own, $what: the last one does it, although it is as old", array( true, $known ? 3 : 4, CACHE_PART, 1 ), array( $r['ok'], $n, cache_htaccess(), count( GuardNgin_Fixes::log() ) ) );
		same( "own, $what: nothing is left of the way there", false, isset( get_option( GuardNgin_Cache_Rule::STATE )['work'] ) );
	}

	// The look itself needs more than one request. It goes on where it was.
	cache_site();
	$r    = $late( 1, 'anna', 0 );
	$at   = get_option( GuardNgin_Cache_Rule::STATE )['work']['data'];
	$late( 1, 'anna', 0 );
	$then = get_option( GuardNgin_Cache_Rule::STATE )['work']['data'];
	same( 'own, a long look: it goes on where it was', array( true, true, true ), array( ! empty( $r['fresh'] ), isset( $at['todo'] ), $at !== $then ) );
	same( 'own, a long look: and it ends', array( true, CACHE_PART ), array( $late( 1, 'anna', 10 )['ok'], cache_htaccess() ) );

	// What nobody has read yet is said first, also when an earlier request has found it.
	cache_site( array( 'cache/own/tool.php' => '<?php echo date( "Y" );' ) );
	$r = $late( 9, 'anna' );
	for ( $n = 0; $n < 9 && ! empty( $r['fresh'] ); $n++ ) {
		$r = $late( 9, 'anna' );
	}
	same( 'own, something to read: it is said, and nothing is changed', array( false, 1, null ), array( $r['ok'], preg_match( '~^Read this first: ~', $r['message'] ), cache_htaccess() ) );
	$r = $late( 1, 'anna' );
	same( 'own, something to read: the second click does it', array( true, CACHE_PART ), array( $r['ok'], cache_htaccess() ) );

	// It cannot go on for ever.
	cache_site();
	for ( $n = 0; $n < 99; $n++ ) {
		$r = $late( 1, 'automatic', 0 );
		if ( empty( $r['fresh'] ) ) {
			break;
		}
	}
	same( 'own, no end: it stops, and comes again after some days', array( true, false, 1, null, true ), array( $n < 50, $r['ok'], preg_match( '~takes too long~', $r['message'] ), cache_htaccess(), GuardNgin_Fixes::off( 'cache-no-php' )['until'] > time() + DAY_IN_SECONDS ) );
	cache_site();
	cache_point();
	$GLOBALS['refuse'] = GuardNgin_Cache_Rule::STATE;
	$r                 = $late();
	unset( $GLOBALS['refuse'] );
	same( 'own, the database keeps nothing: no request without an end', array( false, true ), array( $r['ok'], empty( $r['fresh'] ) ) );

	// The timer: the round waits, and the next part of it begins with the rule.
	$R = 'GuardNgin_Runner';
	cache_site();
	$GLOBALS['options'][ $R::RESULTS ] = array( 'files' => array( 'time' => time(), 'items' => array_values( cache_points() ) ) );
	$GLOBALS['options'][ $R::ROUND ]   = array( 'started' => time(), 'kind' => 'weekly', 'used' => 0, 'todo' => array(), 'stage' => 'check', 'again' => array(), 'left' => array() );
	$part = static function ( $seconds ) use ( $J, $R ) {
		$J::$from = GuardNgin_Rules::now() - $seconds;
		$J::clock();
		$done = $R::work();
		$J::clock( null );
		$J::$from = null;
		$round    = get_option( $R::ROUND );
		return array( $done, $round ? $round['stage'] : '', cache_htaccess(), count( GuardNgin_Fixes::log() ) );
	};
	same( 'own, the timer: this part ends without it', array( false, 'check', null, 0 ), $part( 9 ) );
	same( 'own, the timer: the next one does it', array( CACHE_PART, 1 ), array_slice( $part( 1 ), 2 ) );
	unset( $GLOBALS['options'][ $R::RESULTS ], $GLOBALS['options'][ $R::ROUND ], $GLOBALS['options'][ $R::HISTORY ] );
	// The page of a person asks once more, as for a change in several steps.
	$code = file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-admin.php' );
	same( 'own, a click: the page asks again', array( 1, 1 ), array( preg_match( "~'more' => .half \|\| .fresh~", $code ), preg_match( '~whole\( what, data, ! r\.data\.fresh \)~', file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' ) ) ) );
} );

group( 'cache rule: the front page comes from PHP or from the page cache', static function () {
	$home  = 'cache/wp-rocket/www.example.com/index.html';
	$empty = static function () use ( $home ) {
		cache_site();
		unlink( WP_CONTENT_DIR . '/' . $home );
		cache_point();
	};
	$php   = 'text/html; charset=UTF-8';
	$gzip  = array( 'Content-Encoding' => 'gzip' );
	foreach ( array(
		'the same'                     => array( $php, $php, array(), array() ),
		'no charset for a saved page'  => array( $php, 'text/html', array(), array() ),
		'charset in other letters'     => array( $php, 'text/html;charset=utf-8', array(), array() ),
		'charset only for a saved one' => array( 'text/html', $php, array(), array() ),
		'gzip for a saved page'        => array( $php, 'text/html', array(), $gzip ),
		'gzip only from PHP'           => array( $php, $php, $gzip, array() ),
		'both with gzip'               => array( $php, 'text/html', $gzip, $gzip ),
	) as $what => $h ) {
		foreach ( array( 'empty', 'full', 'cleared' ) as $cache ) {
			$empty();
			$GLOBALS['cache_page'] = array( array( 'Content-Type' => $h[0] ) + $h[2], array( 'Content-Type' => $h[1] ) + $h[3] );
			'full' === $cache && cache_put( $home, '<html>Home</html>' );
			if ( 'cleared' === $cache ) {
				// Somebody saves a post at this moment: the page before the rule is the saved one, and after it PHP makes it.
				$inner             = $GLOBALS['server'];
				$GLOBALS['server'] = static function ( $url ) use ( $inner, $home ) {
					if ( cache_htaccess() && is_file( WP_CONTENT_DIR . '/' . $home ) && array( 'php', 'saved' ) === $GLOBALS['cache_visits'] ) {
						unlink( WP_CONTENT_DIR . '/' . $home );
					}
					return $inner( $url );
				};
			}
			$r = cache_night();
			same( "page cache, $cache, $what", array( true, CACHE_PART, array( 'empty' => array( 'php', 'saved', 'saved' ), 'full' => array( 'saved', 'saved', 'saved' ), 'cleared' => array( 'php', 'saved', 'php' ) )[ $cache ] ), array( $r['ok'], cache_htaccess(), $GLOBALS['cache_visits'] ) );
		}
	}
	// The first visit is no part of the comparison: only the saved page is what most visitors get.
	$empty();
	$GLOBALS['cache_page'] = array( array( 'Content-Type' => 'application/xhtml+xml' ), array( 'Content-Type' => 'text/html' ) );
	same( 'page cache: the saved page is compared with the saved page', true, cache_night()['ok'] );

	// What the comparison is for: with the rule this answer is not as good as before.
	$html = array( 'Content-Type' => 'text/html' );
	$css  = array( 'Content-Type' => 'text/css' );
	$a    = 'wp-content/cache/min/1/a.css';
	foreach ( array(
		'page closed'             => array( '', array( 403, 'Forbidden', $html ) ),
		'page gone'               => array( '', array( 404, 'not here', $html ) ),
		'page with an error'      => array( '', array( 500, 'Internal Server Error', $html ) ),
		'page empty'              => array( '', array( 200, " \n", $html ) ),
		'page packed, no header'  => array( '', array( 200, "\x1f\x8b\x08abc", $html ) ),
		'page as text'            => array( '', array( 200, '<html>Home</html>', array( 'Content-Type' => 'text/plain; charset=UTF-8' ) ) ),
		'page as a download'      => array( '', array( 200, '<html>Home</html>', array( 'Content-Type' => 'application/x-gzip' ) + $gzip ) ),
		'page without any type'   => array( '', array( 200, '<html>Home</html>', array() ) ),
		'file closed'             => array( $a, array( 403, 'Forbidden', $html ) ),
		'file empty'              => array( $a, array( 200, '', $css ) ),
		'file broken'             => array( $a, array( 200, 'body{', $css ) ),
		'file packed, no header'  => array( $a, array( 200, "\x1f\x8b\x08abc", $css ) ),
		'file as something else'  => array( $a, array( 200, 'body{color:red}', $html ) ),
	) as $what => $with ) {
		cache_site();
		cache_point();
		$GLOBALS['cache_page'] = array( array( 'Content-Type' => $php ), $html );
		$GLOBALS['cache_with'] = array( $with[0] => $with[1] );
		$r                     = cache_night();
		same( "worse: $what", array( false, 1, null, array() ), array( $r['ok'], preg_match( '~as before, so it was taken out again~', $r['message'] ), cache_htaccess(), cache_left() ) );
	}
	cache_site();
	cache_point();
	$GLOBALS['cache_with'] = array( $a => array( 200, 'body{color:red}', $css + $gzip ) );
	same( 'not worse: the server packs a file from now on, with the header for it', true, cache_night()['ok'] );
	// The cache makes a file new while the rule is tested, and one file has never opened.
	cache_site();
	cache_point();
	$inner             = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url ) use ( $inner ) {
		cache_htaccess() && cache_put( 'cache/min/1/a.css', 'body{color:blue}' );
		return strpos( $url, 'a.js' ) ? array( 'code' => 503, 'headers' => array(), 'body' => 'busy' ) : $inner( $url );
	};
	same( 'not worse: a file that is new, and one that did not open before either', array( true, 'body{color:blue}' ), array( cache_night()['ok'], file_get_contents( WP_CONTENT_DIR . '/cache/min/1/a.css' ) ) );
	// No time is no answer about the rule.
	foreach ( array( 'too late' => true, 'busy' => array( 503, 'busy', $html ), 'too many questions' => array( 429, 'busy', $html ) ) as $what => $with ) {
		foreach ( array( '', $a ) as $url ) {
			cache_site();
			cache_point();
			$GLOBALS['cache_with'] = array( $url => $with );
			$r                     = cache_night();
			same( "unclear: $what, " . basename( $url ), array( false, 1, null, array(), array() ), array( $r['ok'], preg_match( '~no clear answer~', $r['message'] ), cache_htaccess(), cache_left(), GuardNgin_Cache_Rule::known()['no'] ) );
		}
	}
	// A file that never answers says nothing, but the front page is still compared.
	cache_site();
	cache_point();
	$inner                 = $GLOBALS['server'];
	$GLOBALS['server']     = static function ( $url ) use ( $inner ) {
		return strpos( $url, 'a.css' ) ? new WP_Error( 'x', 'too late' ) : $inner( $url );
	};
	$GLOBALS['cache_with'] = array( '' => array( 403, 'Forbidden', $html ) );
	same( 'worse: page closed, beside a file that never answers', array( false, null ), array( cache_night()['ok'], cache_htaccess() ) );
} );

group( 'cache rule: a refusal is no life sentence', static function () {
	$S    = GuardNgin_Cache_Rule::STATE;
	$left = static function () use ( $S ) {
		return (int) round( ( $GLOBALS['options'][ $S ]['cache']['until'] - time() ) / DAY_IN_SECONDS );
	};
	$week = static function () use ( $S ) {
		$GLOBALS['options'][ $S ]['cache']['until']                    -= 7 * DAY_IN_SECONDS;
		$GLOBALS['options'][ GuardNgin_Fixes::OFF ]['cache-no-php']['until'] -= 7 * DAY_IN_SECONDS;
	};
	foreach ( array( 'deaf', 'dies', 'late', 'breaks' ) as $kind ) {
		cache_site( array(), $kind );
		cache_point();
		cache_night();
		same( "refused, $kind: the first time for some days", array( 6, 'ask' ), array( $left(), cache_point()[0] ) );
		$week();
		same( "refused, $kind: tried again by itself", array( 'fix', false, 90 ), array( GuardNgin_Fixes::judge( cache_points()['files-cache-rule'] )['status'], cache_night()['ok'], $left() ) );
	}
	cache_site( array(), 'deaf' );
	cache_point();
	cache_night();
	$week();
	cache_server( 'good' );
	same( 'refused, and the server was only late: closed a week later', array( true, CACHE_PART ), array( cache_night()['ok'], cache_htaccess() ) );
	unlink( WP_CONTENT_DIR . '/cache/.htaccess' );
	cache_point();
	cache_server( 'deaf' );
	cache_night();
	same( 'refused after it worked: again only some days', 6, $left() );
	cache_site( array(), 'deaf' );
	cache_point();
	cache_night();
	$week();
	cache_server( 'breaks' );
	cache_night();
	same( 'refused for another reason: again only some days', 6, $left() );
	// PHP files give an error, and everything else opens: this says nothing.
	cache_site( array(), 'odd' );
	cache_point();
	$r = cache_night();
	same( 'odd: no clear answer', array( false, 1, null, array() ), array( $r['ok'], preg_match( '~no clear answer~', $r['message'] ), cache_htaccess(), GuardNgin_Cache_Rule::known()['no'] ) );
	cache_site( array(), 'busy' );
	cache_point();
	$r = cache_night();
	same( 'busy: no clear answer', array( false, 1, null, array() ), array( $r['ok'], preg_match( '~no clear answer~', $r['message'] ), cache_htaccess(), GuardNgin_Cache_Rule::known()['no'] ) );

	// What 1.3.6 and 1.3.7 have refused is asked again after the update, once.
	$old = static function () use ( $S ) {
		cache_site();
		cache_point();
		$why = 'With the rule the website did not give out the files in wp-content/cache as before, so it was taken out again.';
		$GLOBALS['options'][ $S ]['cache']      = array( 'why' => $why, 'until' => time() + 80 * DAY_IN_SECONDS, 'own' => false ) + $GLOBALS['options'][ $S ]['cache'];
		$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array(
			'cache-no-php' => array( 'why' => 'failed', 'time' => time() - 9, 'message' => 'Not possible: ' . $why, 'until' => time() + 5 * DAY_IN_SECONDS ),
			'innodb'       => array( 'why' => 'failed', 'time' => time() - 9, 'message' => 'x', 'until' => time() + 5 * DAY_IN_SECONDS ),
		);
	};
	$old();
	same( 'update: refused before it', array( 'ask', '' ), cache_point() );
	foreach ( array( '1.3.6', '1.3.7' ) as $was ) {
		$old();
		$GLOBALS['options'][ GuardNgin_Schedule::VERSION ] = $was;
		cache_update();
		same( "update from $was: the next night tries again", array( 'fix', true, CACHE_PART ), array( GuardNgin_Fixes::judge( cache_points()['files-cache-rule'] )['status'], cache_night()['ok'], cache_htaccess() ) );
		same( "update from $was: only this fix", array( 'innodb' ), array_keys( $GLOBALS['options'][ GuardNgin_Fixes::OFF ] ) );
	}
	$old();
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ]['cache-no-php'] = array( 'why' => 'undone', 'time' => time() - 9, 'message' => '', 'until' => 0 );
	$GLOBALS['options'][ GuardNgin_Schedule::VERSION ]          = '1.3.7';
	cache_update();
	same( 'update: what a person took back stays so', 'ask', GuardNgin_Fixes::judge( cache_points()['files-cache-rule'] )['status'] );
	$old();
	$GLOBALS['options'][ GuardNgin_Schedule::VERSION ] = '1.3.8';
	cache_update();
	same( 'update from 1.3.8: a refusal of 1.3.8 stays', array( 'ask', '' ), cache_point() );
} );

group( 'cache rule: somebody needs PHP there', static function () {
	// Autoptimize without static files.
	cache_site( array( 'plugins/autoptimize/autoptimize.php' => '<?php' ) );
	$GLOBALS['options']['active_plugins'][] = 'autoptimize/autoptimize.php';
	$i = cache_points()['files-cache-rule'];
	same( 'needs: Autoptimize, a person decides', array( 'ask', 'cache-no-php', 1, 1 ), array( $i['status'], $i['fix'], preg_match( '~Autoptimize~', $i['confirm'] ), preg_match( '~Autoptimize~', $i['detail'] ) ) );
	same( 'needs: never by itself', array( false, null ), array( cache_night()['ok'], cache_htaccess() ) );
	same( 'needs: with the button it is done', array( true, CACHE_PART ), array( GuardNgin_Fixes::apply( 'cache-no-php', 'anna' )['ok'], cache_htaccess() ) );
	cache_site( array( 'plugins/autoptimize/autoptimize.php' => '<?php' ) );
	$GLOBALS['options']['active_plugins'][]          = 'autoptimize/autoptimize.php';
	$GLOBALS['options']['autoptimize_cache_nogzip'] = 'on';
	same( 'needs: Autoptimize with static files does not', array( 'fix', 'cache-no-php' ), cache_point() );

	foreach ( array(
		"content_url( '/cache/thumb/show.php' )"                 => true,
		"WP_CONTENT_URL . '/cache/x/' . \$hash . '.php'"          => true,
		"'https://www.example.com/wp-content/cache/a/b.php?x=1'" => true,
		"\"/wp-content/et-cache/css.php\""                       => true,
		"WP_CONTENT_DIR . '/cache/config.php'"                   => false,
		"content_url( '/cache/min/a.css' )"                      => false,
		"plugins_url( 'cache/show.php' )"                        => false,
		"content_url( '/cache/' ) . \$x; include 'a.php'"         => false,
	) as $code => $want ) {
		cache_site( array( 'plugins/hello/inc/a.php' => "<?php\n\$u = $code;\n" ) );
		same( "address $code", $want ? 'ask' : 'fix', cache_point()[0] );
	}
	cache_site( array( 'plugins/hello/a.php' => "<?php\n// Was content_url( '/cache/thumb/show.php' ) before.\n" ) );
	same( 'address in a comment', 'fix', cache_point()[0] );
	cache_site( array( 'plugins/asleep/a.php' => "<?php\n\$u = content_url( '/cache/thumb/show.php' );\n" ) );
	same( 'address in a plugin that is off', 'fix', cache_point()[0] );
	// A new version of a plugin has such an address.
	cache_site();
	cache_point();
	$again = static function () {
		$GLOBALS['options'][ GuardNgin_Cache_Rule::STATE ]['cache']['time'] -= 7 * DAY_IN_SECONDS;
		return cache_point()[0];
	};
	$file  = WP_CONTENT_DIR . '/plugins/hello/hello.php';
	file_put_contents( WP_CONTENT_DIR . '/plugins/hello/b.js', 'var u = "https://www.example.com/wp-content/cache/thumb/show.php";' );
	same( 'address in a new version: the same version is not read again', 'fix', $again() );
	touch( $file, filemtime( $file ) + 60 );
	same( 'address in a new version', 'ask', $again() );
	// Every plugin has a sum of its own: one update reads one plugin again.
	$url  = "\$u = content_url( '/cache/thumb/show.php' );";
	$read = static function ( $do ) use ( $again, $url ) {
		$do();
		// Which ones are read? For that, all of them get such an address in a deeper folder, where no sum looks.
		$keep = $GLOBALS['options'];
		$dirs = array( 'plugins/hello', 'plugins/two', 'plugins/three', 'themes/child' );
		foreach ( $dirs as $dir ) {
			mkdir( WP_CONTENT_DIR . "/$dir/a" );
			file_put_contents( WP_CONTENT_DIR . "/$dir/a/deep.php", "<?php
$url" );
		}
		$again();
		$in = array();
		foreach ( $GLOBALS['options'][ GuardNgin_Cache_Rule::STATE ]['code']['of'] as $key => $of ) {
			if ( strpos( $of[1], '(deep.php)' ) ) {
				$in[] = basename( $key );
			}
		}
		sort( $in );
		$GLOBALS['options'] = $keep;
		foreach ( $dirs as $dir ) {
			wipe( WP_CONTENT_DIR . "/$dir/a" );
		}
		return array( $again(), $in );
	};
	$more = array( 'plugins/hello/hello.php' => '<?php', 'plugins/two/two.php' => '<?php', 'plugins/two/in/deep.php' => '<?php', 'plugins/three/three.php' => '<?php', 'themes/child/functions.php' => '<?php' );
	cache_site( $more );
	$GLOBALS['options']['active_plugins'] = array( 'hello/hello.php', 'two/two.php', 'three/three.php' );
	cache_point();
	$put  = static function ( $name, $text ) {
		file_put_contents( WP_CONTENT_DIR . '/' . $name, "<?php\n" . $text );
		touch( WP_CONTENT_DIR . '/' . $name, time() + ++$GLOBALS['stub_later'] );
		clearstatcache();
	};
	$GLOBALS['stub_later'] = 60;
	same( 'code: nothing is new, nothing is read', array( 'fix', array() ), $read( static function () {} ) );
	same( 'code: an update of one plugin reads only this one', array( 'fix', array( 'two' ) ), $read( static function () use ( $put ) {
		$put( 'plugins/two/two.php', '// 2.0' );
	} ) );
	same( 'code: a changed file of another one is found', array( 'ask', array( 'hello' ) ), $read( static function () use ( $put, $url ) {
		$put( 'plugins/hello/hello.php', $url );
	} ) );
	same( 'code: a second one', array( 'ask', array( 'three' ) ), $read( static function () use ( $put, $url ) {
		$put( 'plugins/three/more.php', $url );
	} ) );
	same( 'code: the first one is off, and the second one still counts, without reading it again', array( 'ask', array() ), $read( static function () {
		$GLOBALS['options']['active_plugins'] = array( 'two/two.php', 'three/three.php' );
	} ) );
	same( 'code: which one', 1, preg_match( '~^three uses the address of a PHP file in a cache folder \(more\.php\)\.$~', GuardNgin_Cache_Rule::known()['doubt'][0] ) );
	same( 'code: a new file without such an address in its place', array( 'fix', array( 'three' ) ), $read( static function () {
		rename( WP_CONTENT_DIR . '/plugins/three/more.php', WP_CONTENT_DIR . '/plugins/three/less.php' );
		file_put_contents( WP_CONTENT_DIR . '/plugins/three/less.php', '<?php' );
	} ) );
	same( 'code: on again, read again', array( 'ask', array( 'hello' ) ), $read( static function () {
		$GLOBALS['options']['active_plugins'][] = 'hello/hello.php';
	} ) );
	same( 'code: the state of a version before has one sum for all', array( 'ask', array( 'child', 'hello', 'three', 'two' ) ), $read( static function () {
		$GLOBALS['options'][ GuardNgin_Cache_Rule::STATE ]['code'] = array( 'sum' => 'x', 'hit' => 'Old.' );
	} ) );
	same( 'code: and that one is gone', array( 'hit', 'of' ), array_keys( array_reverse( $GLOBALS['options'][ GuardNgin_Cache_Rule::STATE ]['code'] ) ) );
	// The update of GuardNgin came in the middle of a check.
	foreach ( array( 'in the middle of the code' => array( WP_CONTENT_DIR . '/plugins/two' ), 'after the code' => array() ) as $when => $left ) {
		cache_site( $more );
		$GLOBALS['options']['active_plugins'] = array( 'hello/hello.php', 'two/two.php' );
		$put( 'plugins/hello/hello.php', $url );
		$job       = new GuardNgin_Job();
		$job->data = array( 'todo' => array( 'cache' ), 'gone' => array(), 'at' => $left ? 'in' : '', 'read' => false, 'php' => array(), 'tpl' => array(), 'but' => array(), 'code' => $left, 'sum' => 'x', 'hit' => '' );
		for ( $n = 0; $n < 9 && ! GuardNgin_Cache_Rule::look( $job ); $n++ ) {
			continue;
		}
		same( "code: a job of the version before, $when", array( true, $left ? 1 : 0 ), array( $n < 9, count( GuardNgin_Cache_Rule::known()['doubt'] ) ) );
	}
	// A file that PHP may not read: its plugin is read again the next time, the ones before it are not.
	cache_site( $more );
	$GLOBALS['options']['active_plugins'] = array( 'hello/hello.php', 'two/two.php', 'three/three.php' );
	chmod( WP_CONTENT_DIR . '/plugins/two/in/deep.php', 0 );
	$job = new GuardNgin_Job();
	for ( $n = 0; $n < 9 && null === GuardNgin_Runner::step( 'files', 'cache_rule', $job ); $n++ ) {
		continue;
	}
	$of = array_column( $GLOBALS['options'][ GuardNgin_Cache_Rule::STATE ]['code']['of'], 0 );
	same( 'code: not readable is not known', array( true, 32, 0 ), array( $n < 9, strlen( $of[0] ), strlen( $of[1] ) ) );
	chmod( WP_CONTENT_DIR . '/plugins/two/in/deep.php', 0644 );
	cache_site( array( 'themes/child/functions.php' => "<?php\n\$u = content_url( '/cache/thumb/show.php' );\n" ) );
	same( 'address in the theme', 'ask', cache_point()[0] );
	cache_site( array( 'mu-plugins/x.php' => "<?php\n\$u = content_url( '/cache/thumb/show.php' );\n" ) );
	same( 'address in a must-use plugin', 'ask', cache_point()[0] );

	cache_site();
	$GLOBALS['cache_home'] = '<html><script src="https://www.example.com/wp-content/cache/js/all.php?a=1"></script></html>';
	same( 'the front page has such an address', 'ask', cache_point()[0] );
	$GLOBALS['cache_home'] = '<html><link href="https://www.example.com/wp-content/cache/min/1/a.css"></html>';
	cache_site();
	same( 'the front page has only CSS', 'fix', cache_point()[0] );

	// A .htaccess in a folder of the cache is stronger than the rule above it.
	foreach ( array(
		'Files'       => array( "<Files *.php>\nRequire all granted\n</Files>\n", 'ask' ),
		'old Apache'  => array( "<IfModule x.c>\n  <Files \"*.php\">\n    Order allow,deny\n    Allow from all\n  </Files>\n</IfModule>\n", 'ask' ),
		'everything'  => array( "<FilesMatch \".*\">\nRequire all granted\n</FilesMatch>\n", 'ask' ),
		'one name'    => array( "<Files index.php>\nRequire all granted\n</Files>\n", 'ask' ),
		'with ~'      => array( "<Files ~ \"\\.ph\">\nRequire all granted\n</Files>\n", 'ask' ),
		'a handler'   => array( "AddHandler application/x-httpd-php .css\n", 'ask' ),
		'a type'      => array( "<FilesMatch \"\\.jpg$\">\nSetHandler application/x-httpd-php\n</FilesMatch>\n", 'ask' ),
		'refused'     => array( "<Files *.php>\nRequire all denied\n</Files>\n<Files *.css>\nRequire all granted\n</Files>\n", 'fix' ),
		'only CSS'    => array( "<FilesMatch \"\\.(css|js)$\">\nRequire all granted\n</FilesMatch>\n", 'fix' ),
		'no Files'    => array( "Require all granted\n", 'fix' ),
		'broken'      => array( "<FilesMatch \"(\">\nRequire all granted\n</FilesMatch>\n", 'fix' ),
		'a comment'   => array( "# AddHandler application/x-httpd-php .css\n# <Files *.php>\n# Require all granted\n# </Files>\n", 'fix' ),
	) as $what => list( $text, $is ) ) {
		cache_site( array( 'cache/js/.htaccess' => $text ) );
		same( "a deeper file, $what", $is, cache_point()[0] );
	}
	// The rule is in, and such a file comes later: that is not "all is refused".
	cache_site();
	cache_point();
	cache_night();
	mkdir( WP_CONTENT_DIR . '/cache/js/deep', 0755, true );
	file_put_contents( WP_CONTENT_DIR . '/cache/js/deep/.htaccess', "<Files *.php>\nRequire all granted\n</Files>\n" );
	$GLOBALS['options'][ GuardNgin_Cache_Rule::STATE ]['cache']['time'] -= 7 * DAY_IN_SECONDS;
	$i = cache_points()['files-cache-rule'];
	same( 'a deeper file comes later', array( 'info', 1, 1 ), array( $i['status'], preg_match( '~not in every folder~', $i['title'] ), preg_match( '~wp-content/cache/js/deep~', $i['detail'] ) ) );
} );

group( 'cache rule: PHP files that are there', static function () {
	$fine = array(
		'boost'     => "<?php die();\n/*\n * Configuration data. Do not edit.\n",
		'w3tc'      => '<?php exit; ?>{"a":1}',
		'wpo'       => "<?php\nif (!defined('ABSPATH')) die('No direct access allowed');\n\n\$GLOBALS['wpo_cache_config'] = 1;\n",
		'guard or'  => "<?php\n// A file.\ndefined( 'ABSPATH' ) || exit;\nfunction a() {}\n",
		'guard {'   => "<?php\n/** A. */\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n",
		'empty'     => '',
		'text "'    => "<?php\nif ( ! defined( \"WPINC\" ) ) { die( \"No.\" ); }\necho 1;",
		'end'       => "<?php exit() ?>x",
		'return'    => "<?php\n# A.\ndefined( 'ABSPATH' ) or return;\necho 1;",
		'own name'  => "<?php\nif ( ! defined( 'WP_ROCKET_X' ) ) exit;\necho 1;",
		'halt'      => '<?php __halt_compiler();a',
		'number'    => "<?php exit( 0 );\necho 1;", // join 1517
		'number -'  => "<?php defined( 'ABSPATH' ) || die( -1 );\necho 1;",
	);
	foreach ( $fine as $n => $text ) {
		cache_site( array( 'cache/a/x.php' => $text ) );
		$i = cache_points();
		same( "there $n: no question", array( array( 'files-cache-rule' ), 'fix' ), array( array_keys( $i ), $i['files-cache-rule']['status'] ) );
	}
	foreach ( array(
		'hack'     => '<?php eval( $_POST["a"] );',
		'hidden'   => "<?php\n// die();\nsystem( \$_GET['a'] );",
		'late die' => "<?php\nsystem( \$_GET['a'] ); die();",
		'in exit'  => '<?php exit(eval($_POST[1]));',
		'in die'   => '<?php defined( "ABSPATH" ) or die( system( $_GET["a"] ) );',
		'in a text' => '<?php die( "{$a->b( 1 )}" );',
		'text and more' => '<?php die( "a" . system( "id" ) );',
		'number and more' => '<?php die( 1 . system( "id" ) );',
		'return'   => '<?php defined( "ABSPATH" ) || return system( "id" );',
		'always'   => '<?php defined( "PHP_VERSION" ) || exit; system( $_GET["a"] );',
		'always 2' => '<?php if ( ! defined( "true" ) ) { exit; } system( $_GET["a"] );',
		'comment'  => "<?php // ?><?php system( \$_GET['a'] );\nexit;",
		'comment 2' => "<?php // a\rsystem( \$_GET['a'] );\nexit;",
		'attribute' => "<?php #[A] fn() => 1; system( \$_GET['a'] );\nexit;",
		'no guard' => "<?php\nif ( defined( 'ABSPATH' ) ) { exit; }\nsystem( \$_GET['a'] );",
	) as $n => $text ) {
		cache_site( array( 'cache/a/x.php' => $text, 'cache/index.php' => '<?php // Silence is golden.' ) );
		$i = cache_points();
		same( "there $n: a person looks", array( 'ask', 1, 'ask', 1 ), array( $i['files-cache-php']['status'], preg_match( '~wp-content/cache/a/x\.php\. ~', $i['files-cache-php']['detail'] ), $i['files-cache-rule']['status'], preg_match( '~nobody knows~', $i['files-cache-rule']['confirm'] ) ) );
		same( "there $n: no name in the title", false, strpos( $i['files-cache-php']['title'], 'x.php' ) );
		same( "there $n: not by itself", array( false, null ), array( cache_night()['ok'], cache_htaccess() ) );
	}
	// Compiled templates, as Smarty 4.6.5, Smarty 5.9.5, Blade 13.50, Twig 1.44 and Twig 3.11 have written them here, only shorter
	// and with other folders. Nobody can prove that a file is one: such a file is a calm point of its own, never "nothing".
	$sum    = str_repeat( '0123456789abcdef', 2 );
	$smarty = array(
		"cache/smarty/{$sum}01234567_0.file.page.tpl.php"  => "<?php\n/* Smarty version 4.6.5, created on 2026-12-31 18:19:13\n  from '/home/user/theme/page.tpl' */\n\n/* @var Smarty_Internal_Template \$_smarty_tpl */\nif (\$_smarty_tpl->_decodeProperties(\$_smarty_tpl, array (\n  'version' => '4.6.5',\n),false)) {\nfunction content_6b (Smarty_Internal_Template \$_smarty_tpl) {\n?>\n<p><?php echo htmlspecialchars((string)\$_smarty_tpl->tpl_vars['name']->value, ENT_QUOTES, 'UTF-8', true);?>\n</p><?php\n}\n}\n",
		"cache/smarty/{$sum}01234567_0.file_page.tpl.php"  => "<?php\n/* Smarty version 5.9.5, created on 2026-12-31 18:19:13\n  from 'file:page.tpl' */\n\n/* @var \\Smarty\\Template \$_smarty_tpl */\nif (\$_smarty_tpl->getCompiled()->isFresh(\$_smarty_tpl, array (\n  'version' => '5.9.5',\n))) {\nfunction content_6b (\\Smarty\\Template \$_smarty_tpl) {\n?>\n<p><?php echo htmlspecialchars((string)\$_smarty_tpl->getValue('name'), ENT_QUOTES, 'UTF-8', true);?>\n</p><?php\n}\n}\n",
	);
	$from   = WP_CONTENT_DIR . '/themes/child/views/page.blade.php';
	$blade  = "<?php \$__env->startSection('body'); ?>\n<p><?php echo e(\$name); ?></p> <?php if(\$a): ?> yes <?php endif; ?>\n<?php \$__env->stopSection(); ?>\n\n<?php echo \$__env->make('base', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH $from ENDPATH**/ ?>";
	$short  = "cache/acorn/framework/views/$sum.php";
	$say    = static function ( $files ) {
		cache_site( $files + array( 'themes/child/views/page.blade.php' => '<p>{{ $name }}</p>' ) );
		return array_values( array_map(
			static function ( $one ) {
				return $one['status'] . ' ' . $one['title'];
			},
			array_diff_key( cache_points(), array( 'files-cache-rule' => 1 ) )
		) );
	};
	$twig   = array(
		'cache/timber/ab/abc1.php' => "<?php\n\nuse Twig\\Environment;\nuse Twig\\Template;\n\n/* page.twig */\nclass __TwigTemplate_ab12 extends \\Twig\\Template\n{\n    protected function doDisplay(array \$context, array \$blocks = [])\n    {\n        // line 3\n        echo \"<script>const a = `x`; system('x')</script>\";\n        echo twig_escape_filter(\$this->env, call_user_func_array(\$this->env->getFunction('fn')->getCallable(), [\"wp_head\"]), \"html\", null, true);\n        echo twig_join_filter(twig_array_map(\$this->env, (\$context[\"posts\"] ?? null), function (\$p) use (\$context, \$macros) { return 1; }), \", \");\n    }\n}\n",
		'cache/timber/cd/abc2.php' => "<?php\n\nuse Twig\\Environment;\n\n/* a.twig */\nclass __TwigTemplate_ab13 extends Template\n{\n    protected function doDisplay(array \$context, array \$blocks = []): iterable\n    {\n        yield \$this->env->getRuntime('Twig\\Runtime\\EscaperRuntime')->escape(\$this->env->getFilter('mine')->getCallable()((\$context[\"a\"] ?? null)), \"html\", null, true);\n        yield implode('', iterator_to_array((function () use (&\$context) { yield 1; })(), false));\n    }\n}\n",
	);
	$calm   = static function ( $n ) {
		return array( "info Template files in the folder for saved pages: $n" );
	};
	same( 'template: Smarty, Twig and Blade are a calm point', $calm( 6 ), $say( $smarty + $twig + array( $short => $blade, "cache/acorn/framework/views/{$sum}01234567.php" => "$blade\n" ) ) );
	$i = cache_points()['files-cache-templates']['detail'];
	same( 'template: it says that nobody can prove it, and which folders', array( 1, 1, 1, 1, 0 ), array( preg_match( '~GuardNgin cannot prove it~', $i ), preg_match( '~wp-content/cache/smarty\b~', $i ), preg_match( '~wp-content/cache/timber\b~', $i ), preg_match( '~wp-content/cache/acorn\b~', $i ), preg_match( '~\.php~', $i ) ) );
	same( 'template: and the rule comes by itself', array( true, CACHE_PART ), array( cache_night()['ok'], cache_htaccess() ) );
	$shell = 'PHP files in the cache folders that nobody knows: 1';
	foreach ( array(
		'the first lines of Smarty'  => array( array_keys( $smarty )[1], static function ( $code ) use ( $smarty ) {
			return array_values( $smarty )[1] . "<?php $code ?>";
		} ),
		'the class of Twig'          => array( 'cache/timber/ab/x.php', static function ( $code ) use ( $twig ) {
			return array_values( $twig )[1] . "$code\n";
		} ),
		'the last line of Blade'     => array( $short, static function ( $code ) use ( $blade ) {
			return "<?php $code ?>$blade";
		} ),
	) as $as => list( $file, $make ) ) {
		foreach ( array(
			'a value as a function'   => '$a = "sys" . "tem"; $a( 1 );',
			'a value from a list'     => '$a[0]( 1 );',
			'a value in brackets'     => '( $a )( 1 );',
			'a text as a function'    => "'x'( 1 );",
			'a new thing by a value'  => 'new $a( 1 );',
			'eval'                    => 'eval( 1 );',
			'a file by a value'       => 'include $a;',
			'base64'                  => 'echo base64_decode( 1 );',
			'a request'               => '$a = $_REQUEST;',
			'a request, other way'    => 'echo filter_input( 1, "a" );',
			'array_map with a name'   => "array_map( 'x', \$a );",
			'usort with a name'       => 'usort( $a, "x" );',
			'a command'               => 'echo `id`;',
			'a new file'              => "file_put_contents( 'x', 1 );",
		) as $what => $code ) {
			same( "template: $as and $what, a person looks", array( "ask $shell" ), $say( array( $file => $make( $code ) ) + array( 'themes/child/views/page.blade.php' => '' ) ) );
		}
		$i = $say( array( $file => $make( 'echo strtoupper( "eval( 1 )" );' ) ) );
		same( "template: $as and nothing special is no proof, but calm", $calm( 1 ), $i );
	}
	$name = array_keys( $smarty )[1];
	$text = $smarty[ $name ];
	foreach ( array(
		'Blade under another name'       => array( 'cache/acorn/x.php' => $blade ),
		'Blade, its file does not exist' => array( $short => str_replace( 'page.blade', 'gone.blade', $blade ) ),
		'Blade, made from another file'  => array( $short => str_replace( $from, WP_CONTENT_DIR . '/themes/child/style.css', $blade ), 'themes/child/style.css' => 'a{}' ),
		'Blade, something after the end' => array( $short => $blade . '<?php echo 1;' ),
		'Blade with a way in'            => array( $short => str_replace( '<p>', "<p><?php eval( base64_decode( 'eA==' ) ); ?>", $blade ) ),
		'Blade that reads a request'     => array( $short => str_replace( '<p>', '<p><?php $f = $_REQUEST["f"]; $f( 1 ); ?>', $blade ) ),
		'only the name of Blade'         => array( $short => '<?php echo 1;' ),
		'Smarty under another name'      => array( 'cache/smarty/x.php' => $text ),
		'Smarty with a way in'           => array( $name => str_replace( '<p>', '<p><?php system( "id" ); ?>', $text ) ),
		'Smarty with a hidden way in'    => array( $name => str_replace( '<p>', '<p><?php echo `id`; ?>', $text ) ),
		'only the name of Smarty'        => array( $name => '<?php echo 1;' ),
		'Smarty, its sign further down'  => array( $name => "<?php echo 1; ?>\n" . $text ),
		'very long'                      => array( $name => $text . str_repeat( ' ', 300 * KB_IN_BYTES ) ),
	) as $what => $files ) {
		same( "template: $what, a person looks", array( "ask $shell" ), $say( $files ) );
	}

	// The files are gone. The next look says so, and not the one in six days.
	$hack = array( 'cache/a/x.php' => '<?php eval( $_POST["a"] );', 'cache/a/y.php' => '<?php eval( $_POST["b"] );' );
	$now  = static function () {
		return array_diff( array_keys( cache_points() ), array( 'files-cache-rule' ) );
	};
	same( 'gone: at first there are two', array( "ask PHP files in the cache folders that nobody knows: 2", $calm( 2 )[0] ), $say( $hack + $twig ) );
	unlink( WP_CONTENT_DIR . '/cache/a/x.php' );
	same( 'gone: one of them', 'PHP files in the cache folders that nobody knows: 1', cache_points()['files-cache-php']['title'] );
	unlink( WP_CONTENT_DIR . '/cache/a/y.php' );
	same( 'gone: both, the templates are still there', array( 'files-cache-templates' ), $now() );
	array_map( 'unlink', array_merge( glob( WP_CONTENT_DIR . '/cache/timber/ab/*' ), glob( WP_CONTENT_DIR . '/cache/timber/cd/*' ) ) );
	same( 'gone: the templates too', array(), $now() );
	cache_site( array( 'cache/js/.htaccess' => "<Files *.php>\nRequire all granted\n</Files>\n" ) );
	same( 'gone: a deeper .htaccess is a question', 'ask', cache_point()[0] );
	unlink( WP_CONTENT_DIR . '/cache/js/.htaccess' );
	same( 'gone: and none any more', 'fix', cache_point()[0] );
	$asked = count( $GLOBALS['asked'] );
	cache_points();
	same( 'gone: nothing is gone, so nobody looks again', $asked, count( $GLOBALS['asked'] ) );
} );

group( 'cache rule: a fix before any check', static function () {
	// A second PHP that has not loaded the checks, as "wp guardngin fix cache-no-php" and the round at night.
	$child = sys_get_temp_dir() . '/guardngin-cachefirst-' . getmypid() . '.php';
	file_put_contents(
		$child,
		'<?php define( "ABSPATH", sys_get_temp_dir() . "/" ); define( "GUARDNGIN_DIR", ' . var_export( GUARDNGIN_DIR, true ) . ' );
		foreach ( array( "job", "runner", "cache-rule" ) as $f ) { require GUARDNGIN_DIR . "includes/class-guardngin-$f.php"; }
		$job       = new GuardNgin_Job();
		$job->data = array( "todo" => array(), "gone" => array() );
		GuardNgin_Cache_Rule::look( $job );
		$file = sys_get_temp_dir() . "/guardngin-cachefirst-" . getmypid() . "/index.php";
		mkdir( dirname( $file ) );
		file_put_contents( $file, "<?php // Silence is golden." );
		echo "FIRST:", GuardNgin_Cache_Rule::harmless( $file ) ? "harmless" : "not known";
		unlink( $file );
		rmdir( dirname( $file ) );'
	);
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $child ) . ' 2>&1' );
	unlink( $child );
	same( 'a fix before any check: it knows the empty index.php', 'FIRST:harmless', $out );
} );

group( 'cache rule: a fix that must look first, with little memory', static function () {
	cache_site();
	$was = ini_get( 'memory_limit' );
	ini_set( 'memory_limit', '96M' );
	$asked               = 0;
	GuardNgin_Job::$use = static function () use ( &$asked ) {
		return ( 60 + 10 * $asked++ ) * MB_IN_BYTES;
	};
	GuardNgin_Job::clock( 60 );
	$r = GuardNgin_Fixes::apply( 'cache-no-php', 'automatic' );
	same( 'little memory: only the time ends the look before the fix', array( true, 0 ), array( $r['ok'], $asked ) );
	GuardNgin_Job::more();
	same( 'little memory: after it the memory counts again', 1, $asked );
	// It has no time: its place is kept, and the memory counts again too.
	cache_site();
	GuardNgin_Job::clock( 0.0 );
	$r = GuardNgin_Fixes::apply( 'cache-no-php', 'automatic' );
	GuardNgin_Job::clock( 60 );
	GuardNgin_Job::more();
	same( 'little memory: also when the time was up', array( false, 2 ), array( $r['ok'], $asked ) );
	GuardNgin_Job::clock( null );
	GuardNgin_Job::$use = null;
	ini_set( 'memory_limit', $was );
} );

group( 'cache rule: the log of the server', static function () {
	// Where the logs are is proven on the real website of QA-CHECKLIST.md.
	GuardNgin_Cache_Rule::$logs = array( ABSPATH . 'access.log' );
	$log                        = static function ( $lines ) {
		file_put_contents( ABSPATH . 'access.log', implode( "\n", $lines ) . "\n" );
	};
	$line                       = static function ( $path, $code ) {
		return '192.0.2.1 - - [31/Dec/2026:01:00:00 +0000] "GET ' . $path . ' HTTP/1.1" ' . $code . ' 100 "-" "x"';
	};
	foreach ( array(
		'opened'          => array( '/wp-content/cache/js/all.php?a=1', 200, 'ask' ),
		'not found'       => array( '/wp-content/cache/js/all.php', 404, 'fix' ),
		'another folder'  => array( '/wp-content/plugins/x/cache/all.php', 200, 'fix' ),
		'an empty index'  => array( '/wp-content/cache/index.php', 200, 'fix' ),
		'our own test'    => array( '/wp-content/cache/guardngin-test-abcdefghij12/x.php', 200, 'fix' ),
		'our made-up name' => array( '/wp-content/cache/guardngin-test-abcdefghij12.php', 200, 'fix' ),
		'only our name'   => array( '/wp-content/cache/guardngin-test-abcdefghij12/shell.php', 200, 'ask' ),
		'a short name'    => array( '/wp-content/cache/guardngin-test-abc/x.php', 200, 'ask' ),
		'a page'          => array( '/index.php/post/', 200, 'fix' ),
	) as $n => list( $path, $code, $want ) ) {
		cache_site();
		$log( array( $line( '/', 200 ), $line( $path, $code ) ) );
		same( "log $n", $want, cache_point()[0] );
	}
	// lane cache-own: the file is still there, and what is in it says whose it is.
	foreach ( array( 'ours' => array( cache_own_test(), 'fix' ), 'of somebody else' => array( '<?php eval( $_POST[1] );', 'ask' ) ) as $n => list( $text, $want ) ) {
		cache_site( array( 'cache/guardngin-test-abcdefghij12/x.php' => $text ) );
		$log( array( $line( '/wp-content/cache/guardngin-test-abcdefghij12/x.php', 200 ) ) );
		same( "log: the file is there, $n", $want, cache_point()[0] );
	}
	GuardNgin_Cache_Rule::$logs = array();
	unlink( ABSPATH . 'access.log' );
} );

group( 'cache rule: lane cache-own, a folder with the name of our test', static function () {
	$own   = cache_own_test();
	$point = static function ( $files ) {
		cache_site( $files );
		$all = cache_points();
		return isset( $all['files-cache-php'] ) ? array( $all['files-cache-php']['title'], $all['files-cache-rule']['status'] ) : array( '', $all['files-cache-rule']['status'] );
	};
	$no    = array( '', 'fix' );
	$yes   = array( 'PHP files in the cache folders that nobody knows: 1', 'ask' );
	$in    = 'cache/guardngin-test-abcdefghij12/';
	same( 'ours, left by a killed request: nothing', $no, $point( array( $in . 'x.php' => $own, $in . 'w.txt' => 'x', $in . '.htaccess' => GuardNgin_Cache_Rule::with( null, true ) ) ) );
	same( 'ours, killed before the text was in it', $no, $point( array( $in . 'x.php' => '' ) ) );
	foreach ( array(
		'other code'        => array( $in . 'x.php', '<?php eval( $_POST[1] );' ),
		'more behind it'    => array( $in . 'x.php', $own . 'eval( $_POST[1] );' ),
		'one word changed'  => array( $in . 'x.php', str_replace( 'strrev', 'system', $own ) ),
		'another file'      => array( $in . 'shell.php', '<?php eval( $_POST[1] );' ),
		'deeper'            => array( $in . 'a/x.php', '<?php eval( $_POST[1] );' ),
		'only a file'       => array( 'cache/guardngin-test-abcdefghij12.php', '<?php eval( $_POST[1] );' ),
		'the name is short' => array( 'cache/guardngin-test-a/x.php', '<?php eval( $_POST[1] );' ),
	) as $n => list( $file, $text ) ) {
		same( "$n: a person looks", $yes, $point( array( $file => $text ) ) );
	}
	same( 'a .htaccess in it that lets PHP open counts', 'ask', $point( array( $in . '.htaccess' => "<Files x.php>\nRequire all granted\n</Files>\n" ) )[1] );

	// The files that a test really makes.
	cache_site();
	$inner             = $GLOBALS['server'];
	$seen              = array();
	$GLOBALS['server'] = static function ( $url ) use ( $inner, &$seen ) {
		foreach ( glob( WP_CONTENT_DIR . '/cache/guardngin-test-*/x.php' ) as $file ) {
			$seen[] = GuardNgin_Below::is_program( $file );
		}
		return $inner( $url );
	};
	cache_point();
	same( 'the real test makes files that are known as ours', array( true ), array_values( array_unique( $seen ) ) );

	// What the next run clears away.
	foreach ( array( 'shell.php' => '<?php eval( $_POST[1] );', '.htaccess' => "<Files x.php>\nRequire all granted\n</Files>\n" ) as $file => $text ) {
		cache_site( array( $in . 'x.php' => $own, $in . $file => $text ) );
		touch( WP_CONTENT_DIR . '/cache/guardngin-test-abcdefghij12', time() - 7200 );
		cache_point();
		same( "with $file of somebody else beside ours: all of it stays", array( true, true ), array( is_file( WP_CONTENT_DIR . "/{$in}x.php" ), is_file( WP_CONTENT_DIR . "/$in$file" ) ) );
	}
	cache_site( array( $in . 'x.php' => '<?php eval( $_POST[1] );', $in . 'w.txt' => 'x', 'cache/guardngin-test-zyxwvutsrq98/x.php' => $own ) );
	foreach ( array( 'abcdefghij12', 'zyxwvutsrq98' ) as $n ) {
		touch( WP_CONTENT_DIR . "/cache/guardngin-test-$n", time() - 7200 );
	}
	cache_point();
	same( 'ours goes, the one of somebody else stays as it is', array( array( 'cache/guardngin-test-abcdefghij12' ), true, true ), array( cache_left(), is_file( WP_CONTENT_DIR . "/{$in}x.php" ), is_file( WP_CONTENT_DIR . "/{$in}w.txt" ) ) );
} );

/** The lines that History shows. */
function cache_shown() {
	return array_values( array_filter( GuardNgin_Fixes::log(), static function ( $l ) {
		return empty( $l['again'] );
	} ) );
}

/** The end of a round: it knows the last line of the log. */
function cache_round() {
	$log = GuardNgin_Fixes::log();
	$GLOBALS['options'][ GuardNgin_Runner::HISTORY ][] = array( 'time' => time(), 'problems' => array(), 'new' => array(), 'solved' => array(), 'log' => $log ? end( $log )['key'] : '' );
}

group( 'cache rule: one try in a night, also when it only puts something back', static function () {
	cache_site();
	$R = 'GuardNgin_Runner';
	for ( $night = 1; $night < 6; $night++ ) {
		is_file( WP_CONTENT_DIR . '/cache/.htaccess' ) && unlink( WP_CONTENT_DIR . '/cache/.htaccess' );
		$GLOBALS['options'][ $R::RESULTS ] = array( 'files' => array( 'time' => time(), 'items' => array_values( cache_points() ) ) );
		$GLOBALS['asked']                  = array();
		$first = GuardNgin_Fixes::next();
		same( "night $night: done", array( true, CACHE_PART, true ), array( null !== $first, cache_htaccess(), array() !== $GLOBALS['asked'] ) );
		// The point has the old text until the end of the round.
		$GLOBALS['asked'] = array();
		same( "night $night: not once more", array( null, array() ), array( GuardNgin_Fixes::next(), $GLOBALS['asked'] ) );
		same( "night $night: one line in History, and the log does not grow", array( 1, true ), array( count( cache_shown() ), count( GuardNgin_Fixes::log() ) <= 3 ) );
		same( "night $night: only what this night has done counts as tried", 1, count( GuardNgin_Fixes::since() ) );
		cache_round();
		same( "night $night: the next one begins at zero", array(), GuardNgin_Fixes::since() );
	}
	same( 'nights: Undo is still there', array( true, null ), array( GuardNgin_Fixes::undo( cache_shown()[0]['key'] )['ok'], cache_htaccess() ) );
	unset( $GLOBALS['options'][ $R::RESULTS ], $GLOBALS['options'][ $R::HISTORY ] );
} );

group( 'cache rule: the cache is cleared', static function () {
	cache_site();
	cache_point();
	cache_night();
	$events = static function () {
		return count( get_option( GuardNgin_Events::OPTION, array() ) );
	};
	$n = $events();
	same( 'cleared: one line in History', 1, $n );
	$GLOBALS['asked'] = array();
	same( 'cleared: nothing happened, the website is not asked', array( 'ok', array() ), array( cache_point()[0], $GLOBALS['asked'] ) );
	for ( $day = 1; $day < 4; $day++ ) {
		unlink( WP_CONTENT_DIR . '/cache/.htaccess' );
		same( "cleared $day: seen", array( 'fix', 'cache-no-php' ), cache_point() );
		same( "cleared $day: back", array( true, CACHE_PART ), array( cache_night()['ok'], cache_htaccess() ) );
	}
	same( 'cleared: no new line in History', $n, $events() );
	$log = GuardNgin_Fixes::log();
	same( 'cleared: History shows the first line only, and one hidden one says when it was the last time', array( 1, array( true, false ), 2 ), array( count( cache_shown() ), array_column( $log, 'ok' ) === array( true, true ) ? array( true, isset( $log[1]['old'] ) ) : $log, count( $log ) ) );
	same( 'cleared: Undo of the first line takes it out', array( true, null ), array( GuardNgin_Fixes::undo( $log[0]['key'] )['ok'], cache_htaccess() ) );
	same( 'cleared: and it stays out', 'ask', GuardNgin_Fixes::judge( cache_points()['files-cache-rule'] )['status'] );
	// The whole folder is gone, and new.
	cache_site();
	cache_point();
	cache_night();
	wipe( WP_CONTENT_DIR . '/cache' );
	same( 'cleared: no folder, no point', array(), cache_points() );
	mkdir( WP_CONTENT_DIR . '/cache' );
	same( 'cleared: a new folder', array( array( 'fix', 'cache-no-php' ), true, CACHE_PART ), array( cache_point(), cache_night()['ok'], cache_htaccess() ) );
	// A second folder comes later: that is news.
	mkdir( WP_CONTENT_DIR . '/et-cache' );
	$n = $events();
	same( 'cleared: Divi comes later', array( array( 'fix', 'cache-no-php' ), true, $n + 1 ), array( cache_point(), cache_night()['ok'], $events() ) );
	// After some days everything is looked at again.
	$GLOBALS['options'][ GuardNgin_Cache_Rule::STATE ]['cache']['time'] -= 7 * DAY_IN_SECONDS;
	cache_server( 'deaf' );
	same( 'cleared: a new server does not follow it any more', 'fix', cache_point()[0] );

	// GuardNgin was deleted and installed again, or a copy of the database came back: the rule in the file says it.
	cache_site();
	cache_point();
	cache_night();
	$GLOBALS['options'] = array_diff_key( $GLOBALS['options'], array( GuardNgin_Cache_Rule::STATE => 1, GuardNgin_Fixes::LOG => 1, GuardNgin_Events::OPTION => 1 ) );
	same( 'state lost: still closed, and nothing to do', array( 'ok', 1 ), array( cache_point()[0], preg_match( '~^This website refuses PHP files .* already~', cache_night()['message'] ) ) );
	$n = $events();
	unlink( WP_CONTENT_DIR . '/cache/.htaccess' );
	same( 'state lost, then cleared: seen, and back again', array( 'fix', true, CACHE_PART ), array( cache_point()[0], cache_night()['ok'], cache_htaccess() ) );
	same( 'state lost, then cleared: one line, so that somebody can take it back', array( $n + 1, true ), array( $events(), GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[1]['key'] )['ok'] ) );
	cache_site();
	cache_point();
	cache_night();
	// Other fixes pushed the line with the Undo out of the log.
	$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array();
	for ( $day = 1; $day < 4; $day++ ) {
		unlink( WP_CONTENT_DIR . '/cache/.htaccess' );
		cache_point();
		cache_night();
	}
	same( 'cleared, and no Undo is left: one new line, and then quiet again', array( 2, 1, true ), array( $events(), count( cache_shown() ), GuardNgin_Fixes::undo( cache_shown()[0]['key'] )['ok'] ) );
} );

// Every answer costs time on the clock of the tests. Whatever the server does then: the rule is there and noted, or everything is as before.
group( 'cache rule: a slow server', static function () {
	$long = 0;
	$in   = array();
	foreach ( array( 'good', 'slow', 'deaf', 'late', 'breaks', 'busy', 'clears' ) as $kind ) {
		$bad = array();
		foreach ( array( '0.2' => array( 0.2 ), '1' => array( 1 ), '2' => array( 2 ), '3' => array( 3 ), '4.9' => array( 4.9 ), 'no answer in time' => array( 6 ), 'now and then' => array( 0.2, 0.2, 0.2, 0.2, 4.9, 0.2, 6 ) ) as $name => $times ) {
			cache_site();
			cache_point();
			cache_server( $kind );
			$n                 = 0;
			$since             = null;
			$inner             = $GLOBALS['server'];
			$GLOBALS['server'] = static function ( $url, $args = array() ) use ( $inner, $times, &$n, &$since, &$long ) {
				$most  = isset( $args['timeout'] ) ? $args['timeout'] : 5;
				$takes = $times[ $n++ % count( $times ) ];
				$open  = get_option( GuardNgin_Cache_Rule::OPEN );
				if ( is_array( $open ) && 'cache' === $open['name'] ) {
					$since = null === $since ? $GLOBALS['slept'] : $since;
					$long  = max( $long, $GLOBALS['slept'] + min( $takes, $most ) - $since );
				}
				$out               = $takes > $most ? new WP_Error( 'x', 'cURL error 28: Operation timed out' ) : $inner( $url, $args );
				$GLOBALS['slept'] += min( $takes, $most );
				return $out;
			};
			$ok                = cache_night()['ok'];
			$GLOBALS['server'] = $inner;
			$state             = get_option( GuardNgin_Cache_Rule::STATE );
			$is                = array( $ok, CACHE_PART === cache_htaccess(), ! empty( $state['cache']['own'] ), null === cache_htaccess(), cache_left() );
			if ( array( $ok, $ok, $ok, ! $ok, array() ) !== $is ) {
				$bad[ $name ] = $is;
			}
			$ok && $in[] = "$kind $name";
		}
		same( "slow server, $kind: the rule works and is noted, or all is as before", array(), $bad );
	}
	// When one question gets no answer, nobody knows enough: then it is tried another night.
	same( 'slow server: up to 2 seconds for each answer it gets the rule', array( 'good 0.2', 'good 1', 'good 2', 'slow 0.2', 'slow 1' ), $in );
	// Another request takes a rule out that is not proven after LOST seconds. It must not come in the middle of a test.
	same( 'slow server: a rule is proven, or out again, long before that', true, $long > 10 && $long < GuardNgin_Cache_Rule::LOST / 2 );
} );

group( 'cache rule: PHP stops half-way', static function () {
	$was = "Options -Indexes\n";
	cache_site( array( 'cache/.htaccess' => $was ) );
	cache_point();
	$inner             = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url ) use ( $inner ) {
		if ( cache_htaccess() !== "Options -Indexes\n" ) {
			throw new RuntimeException( 'killed' );
		}
		return $inner( $url );
	};
	same( 'stops: an error takes it out at once', array( false, $was, array() ), array( cache_night()['ok'], cache_htaccess(), cache_left() ) );
	// Killed without a last word: the file and the mark stay.
	cache_server( 'good' );
	$with = $was . CACHE_PART;
	foreach ( array( 10 => $with, 100 => $was ) as $age => $want ) {
		file_put_contents( WP_CONTENT_DIR . '/cache/.htaccess', $with );
		$GLOBALS['options'][ GuardNgin_Cache_Rule::OPEN ] = array( 'name' => 'cache', 'time' => time() - $age );
		GuardNgin_Schedule::finish_cache_rule();
		same( "stops: $age seconds later", array( $want, $want === $with ), array( cache_htaccess(), (bool) get_option( GuardNgin_Cache_Rule::OPEN ) ) );
	}
	file_put_contents( WP_CONTENT_DIR . '/cache/.htaccess', $with );
	$GLOBALS['options'][ GuardNgin_Cache_Rule::OPEN ] = array( 'name' => 'cache', 'time' => time() - 100 );
	GuardNgin_Cache_Rule::look( new GuardNgin_Job() );
	same( 'stops: the check alone takes nothing out', array( $with, true ), array( cache_htaccess(), (bool) get_option( GuardNgin_Cache_Rule::OPEN ) ) );
	GuardNgin_Runner::step( 'files', 'cache_rule', new GuardNgin_Job() );
	same( 'stops: the upkeep before the check does', array( $was, array() ), array( cache_htaccess(), cache_left() ) );
	// The cache plugin works with the file at this moment: the mark stays, and the next request takes the rule out.
	file_put_contents( WP_CONTENT_DIR . '/cache/.htaccess', $with );
	$GLOBALS['options'][ GuardNgin_Cache_Rule::OPEN ] = array( 'name' => 'cache', 'time' => time() - 100 );
	$h                                                = fopen( WP_CONTENT_DIR . '/cache/.htaccess', 'rb' );
	flock( $h, LOCK_EX );
	GuardNgin_Cache_Rule::finish();
	same( 'stops: locked, the mark stays', array( $with, true ), array( cache_htaccess(), get_option( GuardNgin_Cache_Rule::OPEN )['time'] > time() ) );
	same( 'stops: locked, Undo says it', array( false, 1 ), array( GuardNgin_Cache_Rule::open( array( 'cache' ) )['ok'], substr_count( GuardNgin_Cache_Rule::open( array( 'cache' ) )['message'], 'The rule is still there' ) ) );
	flock( $h, LOCK_UN );
	fclose( $h );
	GuardNgin_Cache_Rule::finish( true );
	same( 'stops: then it goes', array( $was, array() ), array( cache_htaccess(), cache_left() ) );
	// Only our rule was in the file: then the file goes.
	file_put_contents( WP_CONTENT_DIR . '/cache/.htaccess', CACHE_PART );
	same( 'stops: a file with nothing else goes', array( true, null ), array( GuardNgin_Cache_Rule::open( array( 'cache' ) )['ok'], cache_htaccess() ) );
	file_put_contents( WP_CONTENT_DIR . '/cache/.htaccess', $with );
	$GLOBALS['options'][ GuardNgin_Cache_Rule::OPEN ] = array( 'name' => 'cache', 'time' => time() );
	same( 'stops: another test is running, no second one', array( false, $with ), array( cache_night()['ok'], cache_htaccess() ) );
	GuardNgin_Cache_Rule::finish( true );
	same( 'stops: switched off in the middle', array( $was, array() ), array( cache_htaccess(), cache_left() ) );
	$GLOBALS['options'][ GuardNgin_Cache_Rule::OPEN ] = array( 'name' => '../uploads', 'time' => 1 );
	GuardNgin_Schedule::finish_cache_rule();
	same( 'stops: an odd name only goes', false, get_option( GuardNgin_Cache_Rule::OPEN ) );
	// The same from the beginning, with everything that is there at the moment of the kill.
	cache_site( array( 'cache/.htaccess' => $was ) );
	cache_point();
	$inner             = $GLOBALS['server'];
	$at                = null;
	$GLOBALS['server'] = static function ( $url ) use ( $inner, &$at ) {
		if ( ! $at && 'cache' === ( get_option( GuardNgin_Cache_Rule::OPEN ) + array( 'name' => '' ) )['name'] && substr_count( cache_htaccess(), 'GuardNgin' ) ) {
			$at = $GLOBALS['options'];
		}
		return $inner( $url );
	};
	cache_night();
	$GLOBALS['options'] = $at;
	mkdir( WP_CONTENT_DIR . '/cache/guardngin-test-left' );
	file_put_contents( WP_CONTENT_DIR . '/cache/guardngin-test-left/x.php', cache_own_test() );
	touch( WP_CONTENT_DIR . '/cache/guardngin-test-left', time() - 200 );
	$GLOBALS['options'][ GuardNgin_Cache_Rule::OPEN ]['time'] -= 100;
	GuardNgin_Schedule::finish_cache_rule();
	same( 'killed: the file is as before, and the test folder is gone', array( $was, array() ), array( cache_htaccess(), cache_left() ) );
	$i = GuardNgin_Fixes::judge( cache_points()['files-cache-rule'] );
	same( 'killed: a button, and why', array( 'ask', 'cache-no-php', 1 ), array( $i['status'], $i['fix'], preg_match( '~PHP stopped during this fix~', $i['detail'] ) ) );
	same( 'killed: not for ever', true, $GLOBALS['options'][ GuardNgin_Fixes::OFF ]['cache-no-php']['until'] > time() );
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ]['cache-no-php']['until'] -= 7 * DAY_IN_SECONDS;
	same( 'killed: after a week it is tried again by itself', array( 'fix', true, $was . CACHE_PART ), array( GuardNgin_Fixes::judge( cache_points()['files-cache-rule'] )['status'], cache_night()['ok'], cache_htaccess() ) );
	// Killed in the first test, before the real folder has the rule: two test folders, and nothing else.
	foreach ( array( 1 => 'in the look', 3 => 'in the fix' ) as $n => $what ) {
		cache_site();
		1 === $n || cache_point();
		$inner             = $GLOBALS['server'];
		$at                = null;
		$GLOBALS['server'] = static function ( $url ) use ( $inner, &$at, &$n ) {
			if ( strpos( $url, 'guardngin-test-' ) && 0 === --$n ) {
				$at = array( $GLOBALS['options'], array() );
				foreach ( cache_left() as $dir ) {
					if ( 'open' !== $dir ) {
						$at[1][ $dir ] = array_map( 'file_get_contents', array_filter( glob( WP_CONTENT_DIR . "/$dir/{,.}*", GLOB_BRACE ), 'is_file' ) );
					}
				}
			}
			return $inner( $url );
		};
		1 === $n ? cache_point() : cache_night();
		same( "killed $what: nothing stays when it is not killed", array(), cache_left() );
		same( "killed $what: there were test folders at this moment", true, count( $at[1] ) > 0 );
		foreach ( array( 60 => count( $at[1] ) + 1, 100 => 0 ) as $age => $want ) {
			$GLOBALS['options'] = $at[0];
			foreach ( array_keys( $at[1] ) as $dir ) {
				is_dir( WP_CONTENT_DIR . "/$dir" ) || mkdir( WP_CONTENT_DIR . "/$dir" );
				file_put_contents( WP_CONTENT_DIR . "/$dir/x.php", cache_own_test() );
				touch( WP_CONTENT_DIR . "/$dir", time() - $age );
			}
			$GLOBALS['options'][ GuardNgin_Cache_Rule::OPEN ]['time'] -= $age;
			GuardNgin_Schedule::finish_cache_rule();
			same( "killed $what: $age seconds later", $want, count( cache_left() ) );
			same( "killed $what: $age seconds later, this does not stop the fix", 0, preg_match( '~not finished~', GuardNgin_Cache_Rule::close()['message'] ) );
			GuardNgin_Cache_Rule::open( array( 'cache' ) );
		}
	}
	// The second test folder is some seconds younger than the mark of the first.
	cache_site();
	$inner             = $GLOBALS['server'];
	$at                = 0;
	$GLOBALS['server'] = static function ( $url ) use ( $inner, &$at ) {
		$at = $at ? $at : $GLOBALS['options'][ GuardNgin_Cache_Rule::OPEN ]['time'] - time();
		return $inner( $url );
	};
	cache_point();
	$GLOBALS['options'][ GuardNgin_Cache_Rule::OPEN ] = array( 'name' => '', 'time' => time() - 91 );
	cache_put( 'cache/guardngin-test-second/x.php', cache_own_test() );
	touch( WP_CONTENT_DIR . '/cache/guardngin-test-second', time() - 91 - $at + 3 );
	GuardNgin_Schedule::finish_cache_rule();
	same( 'killed: a folder that is 3 seconds younger than the mark goes with it', array(), cache_left() );
	// Another request writes the rule while the look tests a folder: its mark stays.
	cache_site();
	$inner             = $GLOBALS['server'];
	$n                 = 0;
	$GLOBALS['server'] = static function ( $url ) use ( $inner, &$n ) {
		if ( 0 === $n++ ) {
			$GLOBALS['options'][ GuardNgin_Cache_Rule::OPEN ] = array( 'name' => 'cache', 'time' => time() );
		}
		return $inner( $url );
	};
	cache_point();
	same( 'stops: the mark of another request stays', array( true, 'cache' ), array( $n > 0, ( get_option( GuardNgin_Cache_Rule::OPEN ) ? get_option( GuardNgin_Cache_Rule::OPEN ) : array( 'name' => 'gone' ) )['name'] ) );
	// Killed in the second folder: the rule of the first one is proven, so it stays, and it has an Undo.
	cache_site( array( 'et-cache/a.css' => 'b{}' ) );
	cache_point();
	$inner             = $GLOBALS['server'];
	$at                = null;
	$GLOBALS['server'] = static function ( $url ) use ( $inner, &$at ) {
		$at = $at || ! cache_htaccess() || ! strpos( $url, 'et-cache/' ) ? $at : $GLOBALS['options'];
		return $inner( $url );
	};
	same( 'killed in the second folder: both, when it is not killed', array( true, array( 'cache', 'et-cache' ), 1 ), array( cache_night()['ok'], GuardNgin_Fixes::log()[0]['new']['folders'], count( GuardNgin_Fixes::log() ) ) );
	$GLOBALS['options'] = $at;
	unlink( WP_CONTENT_DIR . '/et-cache/.htaccess' );
	$l = GuardNgin_Fixes::log()[0];
	same( 'killed in the second folder: the line says what is done', array( true, array( 'cache' ), 1, 1 ), array( $l['ok'], $l['new']['folders'], preg_match( '~^PHP files are refused now in wp-content/cache\. ~', $l['message'] ), preg_match( '~PHP stopped before the other folders~', $l['message'] ) ) );
	same( 'killed in the second folder: Undo', array( true, null ), array( GuardNgin_Fixes::undo( $l['key'] )['ok'], cache_htaccess() ) );
	// An old test folder goes, one of another request stays.
	cache_site();
	cache_point();
	foreach ( array( 'old' => 7200, 'new' => 5 ) as $n => $age ) {
		file_put_contents( WP_CONTENT_DIR . "/cache/.htaccess.$n.gn-tmp", 'x' );
		touch( WP_CONTENT_DIR . "/cache/.htaccess.$n.gn-tmp", time() - $age );
		mkdir( WP_CONTENT_DIR . "/cache/guardngin-test-$n" );
		file_put_contents( WP_CONTENT_DIR . "/cache/guardngin-test-$n/x.php", cache_own_test() );
		touch( WP_CONTENT_DIR . "/cache/guardngin-test-$n", time() - $age );
	}
	cache_point();
	same( 'stops: old test folders go, also when the website is not asked', array( 'cache/.htaccess.new.gn-tmp', 'cache/guardngin-test-new' ), cache_left() );
} );

group( 'cache rule: small pieces, and a run that may not write', static function () {
	$many = array();
	for ( $n = 0; $n < 40; $n++ ) {
		$many[ "plugins/hello/inc/$n.php" ] = '<?php // ' . $n;
		$many[ "cache/a/$n.html" ]          = 'x';
	}
	$many['plugins/hello/inc/zz.php'] = "<?php\n\$u = content_url( '/cache/thumb/show.php' );\n";
	$many['cache/a/zz.php']           = '<?php eval( 1 );';
	cache_site( $many );
	GuardNgin_Job::clock( 0 );
	$job = new GuardNgin_Job();
	for ( $n = 0; $n < 500; $n++ ) {
		GuardNgin_Job::clock( 2 === $n % 3 ? 60 : 0 ); // Every third request has time.
		$out       = GuardNgin_Check_Files::cache_rule( $job );
		$job->data = unserialize( serialize( $job->data ) );
		if ( null !== $out ) {
			break;
		}
	}
	GuardNgin_Job::clock( null );
	$out = array_column( (array) $out, null, 'id' );
	same( 'pieces: both are found', array( true, 1, 1 ), array( $n > 1, count( $out ) - 1, preg_match( '~hello uses~', $out['files-cache-rule']['confirm'] ) ) );
} );

group( 'cache rule: what PHP may not read', static function () {
	cache_site( array( 'cache/closed/x.php' => '<?php eval( 1 );' ) );
	$dir  = WP_CONTENT_DIR . '/cache/closed';
	$look = static function () {
		GuardNgin_Sight::start();
		$out = cache_points();
		return array( isset( $out['files-cache-php'] ), array_keys( GuardNgin_Sight::stop()['files'] ?? array() ), 0 < get_option( GuardNgin_Cache_Rule::STATE )['cache']['time'] );
	};
	chmod( $dir, 0 );
	$first = $look();
	chmod( $dir, 0755 );
	same( 'closed: it says so, and does not count as a look', array( false, array( 'wp-content/cache/closed' ), false ), $first );
	same( 'closed: so it looks again the next time, not after some days', array( true, array(), true ), $look() );
	same( 'closed: after a full look it waits', true, 0 < get_option( GuardNgin_Cache_Rule::STATE )['cache']['time'] );
} );

/** Where a person must go for this point. */
function placed_cache( $i ) {
	$i = GuardNgin_Tools::place( array( 'items' => array( $i ) ) )['items'][0];
	return isset( $i['where'] ) ? $i['where'] : '';
}
