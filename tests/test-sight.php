<?php
/**
 * "Could not look" is never a good answer: no server, a folder or file that PHP may not read, a database that refuses.
 *
 * @package GuardNgin
 */

if ( ! function_exists( 'get_plugins' ) ) {
	function get_plugins() {
		return $GLOBALS['plugins'];
	}
}

/** A module with one step, for the runner. */
class GuardNgin_Check_Sighttest {
	public static $do;
	public static function look( $job ) {
		return call_user_func( self::$do, $job );
	}
}

/**
 * Do something as a step does it, and give what it missed.
 *
 * @param callable $do Work.
 * @return array Kind => names.
 */
function sight_missed( $do ) {
	GuardNgin_Sight::start();
	try {
		$do();
	} finally {
		$out = GuardNgin_Sight::stop();
	}
	return array_map( 'array_keys', $out );
}

/**
 * One step of the runner with this work.
 *
 * @param callable           $do  Gives items, or null.
 * @param GuardNgin_Job|null $job Its place.
 * @return array|null Items as "id status unknown".
 */
function sight_step( $do, $job = null ) {
	GuardNgin_Check_Sighttest::$do = $do;
	$out                           = GuardNgin_Runner::step( 'sighttest', 'look', $job ? $job : new GuardNgin_Job() );
	return null === $out ? null : array_map(
		static function ( $i ) {
			return $i['id'] . ' ' . $i['status'] . ( isset( $i['unknown'] ) ? ' ' . $i['unknown'] : '' );
		},
		$out
	);
}

$sight_root = function_exists( 'posix_geteuid' ) && 0 === posix_geteuid();
if ( $sight_root ) {
	echo "This is root, who may read everything: the tests with closed folders are left out.\n";
}

group( 'sight: folders and files', static function () use ( $sight_root ) {
	$d = WP_CONTENT_DIR . '/sight';
	mkdir( "$d/shut/deep", 0777, true );
	mkdir( "$d/open" );
	foreach ( array( 'a.php', 'open/b.php', 'shut/c.php', 'shut/deep/d.php' ) as $f ) {
		file_put_contents( "$d/$f", '<?php // ' . $f );
	}
	file_put_contents( "$d/no.php", "<?php\n/* Plugin Name: No */" );
	$all = static function () use ( $d ) {
		$seen = array();
		$at   = '';
		$miss = sight_missed( static function () use ( $d, &$seen, &$at ) {
			GuardNgin_Tools::walk( $d, static function ( $f ) use ( &$seen, $d ) {
				$seen[] = substr( $f->getPathname(), strlen( $d ) + 1 );
			}, $at );
		} );
		return array( implode( ' ', $seen ), $miss );
	};
	same( 'everything can be read', array( 'a.php no.php open open/b.php shut shut/c.php shut/deep shut/deep/d.php', array() ), $all() );
	same( 'what is not there is not missed', array( array(), array(), '', false, true, false, array() ), sight_values( $d . '/none' ) );
	if ( $sight_root ) {
		wipe( $d );
		return;
	}
	chmod( "$d/no.php", 0 );
	chmod( "$d/shut", 0 );
	same( 'a folder inside that is closed is no empty folder', array( 'a.php no.php open open/b.php shut', array( 'files' => array( 'wp-content/sight/shut' ) ) ), $all() );
	chmod( "$d/shut", 0444 );
	same( 'a folder whose names can be read, but nothing in it', array( 'a.php no.php open open/b.php shut shut/c.php shut/deep', array( 'files' => array( 'wp-content/sight/shut' ) ) ), $all() );
	chmod( "$d/shut", 0 );
	$ask = static function ( $do, $path ) use ( $d ) {
		$is   = null;
		$miss = sight_missed( static function () use ( $do, $path, $d, &$is ) {
			$is = call_user_func( array( 'GuardNgin_Sight', $do ), "$d/$path" );
		} );
		return array( $is, isset( $miss['files'] ) ? implode( ' ', $miss['files'] ) : '' );
	};
	$shut = 'wp-content/sight/shut';
	$no   = 'wp-content/sight/no.php';
	same( 'names of a closed folder', array( array(), $shut ), $ask( 'names', 'shut' ) );
	same( 'glob into a closed folder', array( array(), $shut ), $ask( 'glob', 'shut/*.php' ) );
	same( 'glob with a closed folder among others', array( array( "$d/open/b.php" ), $shut ), $ask( 'glob', '*/*.php' ) );
	same( 'text of a closed file', array( '', $no ), $ask( 'text', 'no.php' ) );
	same( 'text of a file in a closed folder', array( '', $shut ), $ask( 'text', 'shut/c.php' ) );
	same( 'sum: a closed file, in a closed folder, deeper in it', array( null, null, null ), array( $ask( 'sum', 'no.php' )[0], $ask( 'sum', 'shut/c.php' )[0], $ask( 'sum', 'shut/deep/d.php' )[0] ) );
	same( 'sum: there, and not there', array( md5_file( "$d/a.php" ), false ), array( $ask( 'sum', 'a.php' )[0], $ask( 'sum', 'none.php' )[0] ) );
	same( 'gone: sure, and in a closed folder nobody knows', array( true, false, false ), array( $ask( 'gone', 'none.php' )[0], $ask( 'gone', 'shut/c.php' )[0], $ask( 'gone', 'a.php' )[0] ) );
	same( 'dark: closed, inside a closed folder, not there, open', array( true, true, false, false ), array( $ask( 'dark', 'no.php' )[0], $ask( 'dark', 'shut/c.php' )[0], $ask( 'dark', 'none.php' )[0], $ask( 'dark', 'a.php' )[0] ) );
	same( 'is there a file in a closed folder: no, and it is said', array( false, $shut ), $ask( 'is_file', 'shut/c.php' ) );
	same( 'the end of a closed log', array( 'files' => array( $no ) ), sight_missed( static function () use ( $d ) {
		GuardNgin_Tools::tail( "$d/no.php" );
	} ) );
	same( 'lines at the start of a closed file', array( 'name' => '' ), GuardNgin_Sight::data( "$d/no.php", array( 'name' => 'Plugin Name' ) ) );
	$code = static function ( $path ) use ( $d ) {
		$is = null;
		return array( sight_missed( static function () use ( $path, $d, &$is ) {
			$is = GuardNgin_Cache_Rule::has_address( "$d/$path" );
		} ), $is );
	};
	same( 'the code of a plugin: closed, in a closed folder, not there', array( array( array( 'files' => array( $no ) ), false ), array( array( 'files' => array( $shut ) ), false ), array( array(), false ) ), array( $code( 'no.php' ), $code( 'shut/c.php' ), $code( 'none.php' ) ) );
	chmod( "$d/shut", 0755 );
	wipe( $d );
} );

/** Passes everything on to the real folder, and counts the questions. */
class Sight_Disk {
	public static $n = array();
	public $context;
	private $h;
	private static function real( $path, $what ) {
		$path                        = substr( $path, strlen( 'sightdisk://' ) );
		self::$n[ basename( $path ) ][] = $what;
		return $path;
	}
	public function url_stat( $path, $flags ) {
		$path = self::real( $path, 'stat' );
		return $flags & STREAM_URL_STAT_LINK ? @lstat( $path ) : @stat( $path );
	}
	public function dir_opendir( $path, $options ) {
		$this->h = @opendir( self::real( $path, 'names' ) );
		return (bool) $this->h;
	}
	public function dir_readdir() {
		return readdir( $this->h );
	}
	public function dir_closedir() {
		closedir( $this->h );
		return true;
	}
	public function dir_rewinddir() {
		rewinddir( $this->h );
		return true;
	}
	public function stream_open( $path, $mode, $options, &$opened ) {
		$this->h = @fopen( self::real( $path, 'open' ), $mode );
		return (bool) $this->h;
	}
	public function stream_read( $n ) {
		return fread( $this->h, $n );
	}
	public function stream_eof() {
		return feof( $this->h );
	}
	public function stream_stat() {
		return fstat( $this->h );
	}
}

/** Every file, folder and link below, with the kind that the walk was told: 10 file, 4 folder, 12 link. */
function sight_walk( $dir, $clock = null ) {
	$out = array();
	$at  = '';
	do {
		GuardNgin_Job::clock( $clock );
		$done = GuardNgin_Tools::walk( $dir, static function ( $f, $s ) use ( &$out, $dir ) {
			$out[] = substr( $f->getPathname(), strlen( $dir ) + 1 ) . ' ' . ( $s ? decoct( $s['mode'] >> 12 ) : '?' );
		}, $at );
	} while ( ! $done && count( $out ) < 100 );
	GuardNgin_Job::clock( null );
	return $out;
}

group( 'sight: a slow disk is asked only once about a file that is in order', static function () {
	$d = WP_CONTENT_DIR . '/sight';
	mkdir( "$d/sub/deep", 0777, true );
	foreach ( array( 'a1.php', 'a2.jpg', 'sub/b1.php', 'sub/b2.jpg', 'sub/deep/c1.php' ) as $f ) {
		file_put_contents( "$d/$f", '<?php // ' . $f );
	}
	symlink( "$d/sub", "$d/to-folder" );
	symlink( "$d/a1.php", "$d/to-file" );
	symlink( "$d/none", "$d/to-nothing" );
	$all = array( 'a1.php 10', 'a2.jpg 10', 'sub 4', 'sub/b1.php 10', 'sub/b2.jpg 10', 'sub/deep 4', 'sub/deep/c1.php 10', 'to-file 12', 'to-folder 12', 'to-nothing 12' );
	same( 'disk: each one once, with its kind, and no link is followed', $all, sight_walk( $d ) );
	same( 'disk: the same in many requests', $all, sight_walk( $d, 0 ) );
	stream_wrapper_register( 'sightdisk', 'Sight_Disk' );
	$ask = static function ( $do ) {
		clearstatcache();
		Sight_Disk::$n = array();
		$do();
		return array_map( 'count', Sight_Disk::$n );
	};
	$n = $ask( static function () use ( $d ) {
		sight_walk( "sightdisk://$d" );
	} );
	same( 'disk: a walk asks once for each file and link', array( 'a1.php' => 1, 'a2.jpg' => 1, 'b1.php' => 1, 'b2.jpg' => 1, 'c1.php' => 1, 'to-file' => 1, 'to-folder' => 1, 'to-nothing' => 1 ), array_diff_key( $n, array( 'sight' => 1, 'sub' => 1, 'deep' => 1 ) ) );
	same( 'disk: and twice for a folder in it: what it is, and its names', array( 2, 2 ), array( $n['sub'], $n['deep'] ) );
	foreach ( array( 'sum' => 'GuardNgin_Sight::sum', 'text' => 'GuardNgin_Sight::text', 'code of a plugin' => 'GuardNgin_Cache_Rule::has_address' ) as $name => $do ) {
		same( "disk: $name, one question and then it is opened", array( 'stat', 'open' ), $ask( static function () use ( $do, $d ) {
			call_user_func( $do, "sightdisk://$d/a1.php" );
		} ) ? array_values( array_unique( Sight_Disk::$n['a1.php'] ) ) : array() );
		same( "disk: $name, how many", true, count( Sight_Disk::$n['a1.php'] ) <= 3 );
	}
	stream_wrapper_unregister( 'sightdisk' );
	// PHP forgets the path of a file that was read, not those of its folders.
	clearstatcache( true );
	GuardNgin_Sight::sum( "$d/sub/deep/c1.php" );
	GuardNgin_Sight::text( "$d/sub/deep/c1.php" );
	$kept = array_keys( realpath_cache_get() );
	same( 'disk: the memory of PHP for paths does not get full of files', array( array(), true ), array( array_values( preg_grep( '~c1\.php$~', $kept ) ), ! ini_get( 'realpath_cache_size' ) || (bool) preg_grep( '~/sight/sub/deep$~', $kept ) ) );
	array_map( 'unlink', array( "$d/to-folder", "$d/to-file", "$d/to-nothing" ) );
	wipe( $d );
} );

/**
 * What the readers say about a path.
 *
 * @param string $p Path.
 * @return array
 */
function sight_values( $p ) {
	$v    = array();
	$miss = sight_missed( static function () use ( $p, &$v ) {
		$v = array( GuardNgin_Sight::names( $p ), GuardNgin_Sight::glob( "$p/*" ), GuardNgin_Sight::text( $p ), GuardNgin_Sight::sum( $p ), GuardNgin_Sight::gone( $p ), GuardNgin_Sight::dark( $p ) );
	} );
	return array_merge( $v, array( $miss ) );
}

group( 'sight: servers', static function () {
	$ask = static function ( ...$answers ) {
		return sight_missed( static function () use ( $answers ) {
			foreach ( $answers as $one ) {
				list( $url, $code )  = $one;
				$GLOBALS['http'][ $url ] = $code ? array( $code, '' ) : 'cURL error 28';
				GuardNgin_Tools::get( $url );
			}
		} );
	};
	$other = 'https://api.example.org/list/';
	same( 'an answer', array(), $ask( array( $other, 200 ) ) );
	same( 'not found is an answer', array(), $ask( array( $other, 404 ) ) );
	same( 'no answer', array( 'net' => array( 'api.example.org/list' ) ), $ask( array( $other, 0 ) ) );
	same( 'a refusal and an error are no answer', array( 1, 1, 1 ), array( count( $ask( array( $other, 403 ) ) ), count( $ask( array( $other, 429 ) ) ), count( $ask( array( $other, 503 ) ) ) ) );
	same( 'this website: every code is an answer, the check judges it', array( array(), array(), 1 ), array( $ask( array( home_url( '/x' ), 403 ) ), $ask( array( home_url( '/x' ), 500 ) ), count( $ask( array( home_url( '/x' ), 0 ) ) ) ) );
	same( 'the second try got it', array(), $ask( array( $other, 0 ), array( $other, 200 ) ) );
	$other_plugin = static function () {
		return new WP_Error( 'blocked', 'WP_HTTP_BLOCK_EXTERNAL' );
	};
	add_filter( 'pre_http_request', $other_plugin );
	same( 'another plugin refused the request', array( 'net' => array( 'api.example.org/list' ) ), $ask( array( $other, 200 ) ) );
	$was                  = GuardNgin_Sight::$dns;
	GuardNgin_Sight::$dns = static function ( $name ) {
		return 'none.test' === $name ? array() : false;
	};
	$r = array();
	same( 'DNS: no record is an answer, a failure is none', array( 'net' => array( 'DNS of down.test' ) ), sight_missed( static function () use ( &$r ) {
		$r = array( GuardNgin_Sight::dns( 'none.test', 'TXT', 'txt' ), GuardNgin_Sight::dns( 'down.test', 'TXT', 'txt' ) );
	} ) );
	same( 'and what they give', array( array(), false ), $r );
	GuardNgin_Sight::$dns = $was;
} );

group( 'sight: database', static function () {
	$say = static function ( ...$errors ) {
		return sight_missed( static function () use ( $errors ) {
			foreach ( $errors as $e ) {
				$GLOBALS['EZSQL_ERROR'][] = array( 'query' => $e[0], 'error_str' => $e[1] );
			}
		} );
	};
	$GLOBALS['wpdb'] = new Sight_Db();
	$dark            = array( 'db' => array( 'the database' ) );
	same( 'nothing refused', array(), $say() );
	same( 'a question that was refused', $dark, $say( array( 'SELECT ID FROM wp_posts', 'MySQL server has gone away' ) ) );
	same( 'a table of WordPress that is broken', $dark, $say( array( ' SHOW TABLES', "Table 'shop.wp_posts' doesn't exist" ) ) );
	same( 'a table that a plugin lost is no gap', array(), $say( array( 'SELECT * FROM wp_old_plugin', "Table 'shop.wp_old_plugin' doesn't exist" ) ) );
	same( 'a write that failed is no answer that is missing', array(), $say( array( 'UPDATE wp_options SET x', 'Lost connection' ) ) );
	same( 'errors from before the step do not count', array(), $say() );
	same( 'the check knows it itself', array(), sight_missed( static function () {
		$is = GuardNgin_Sight::aside( static function () {
			$GLOBALS['EZSQL_ERROR'][] = array( 'query' => 'SELECT 1', 'error_str' => 'x' );
			GuardNgin_Sight::miss( 'net', 'x' );
			return 5;
		} );
		same( 'and gets its answer', 5, $is );
	} ) );
	unset( $GLOBALS['EZSQL_ERROR'] );
} );

/** Knows its own tables. */
class Sight_Db extends Fake_Db {
	public function tables() {
		return array( 'posts' => 'wp_posts', 'options' => 'wp_options' );
	}
}

group( 'sight: the runner says it, whatever title the step has', static function () {
	$t    = 'GuardNgin_Tools';
	$good = array( $t::item( 'a', 'ok', 'All is well' ), $t::item( 'b', 'info', 'Nothing here' ), $t::item( 'c', 'ask', 'Found one' ), $t::item( 'd', 'info', 'Nobody can look' ) + array( 'unknown' => 'never' ) );
	$say  = static function ( $items, ...$miss ) {
		return static function () use ( $items, $miss ) {
			foreach ( $miss as $one ) {
				GuardNgin_Sight::miss( 'net', $one );
			}
			return $items;
		};
	};
	same( 'everything was read', array( 'a ok', 'b info', 'c ask', 'd info never' ), sight_step( $say( $good ) ) );
	same( 'something was not: what sounds good goes, what was found stays', array( 'c ask', 'd info never', 'sighttest-not-seen-look info try' ), sight_step( $say( $good, 'x.test' ) ) );
	same( 'also when the step says nothing at all', array( 'sighttest-not-seen-look info try' ), sight_step( $say( array(), 'x.test' ) ) );
	$own = array( $t::item( 'a', 'ok', 'This part is well' ), $t::item( 'e', 'info', 'That part could not be read' ) + array( 'unknown' => 'try' ) );
	same( 'a step that says it itself knows better', array( 'a ok', 'e info try' ), sight_step( $say( $own, 'x.test' ) ) );
	$job = new GuardNgin_Job();
	$stop = static function ( $e, $host = '' ) {
		return static function () use ( $e, $host ) {
			$host && GuardNgin_Sight::miss( 'net', $host );
			throw $e;
		};
	};
	same( 'a step that stops because it got no answer', array( 'sighttest-not-seen-look info try' ), sight_step( $stop( new RuntimeException( 'No answer.' ), 'x.test' ) ) );
	foreach ( array( 'it stops, and nothing was missing' => array( new RuntimeException( 'x' ), '' ), 'a mistake in the code is told, whatever was missing' => array( new TypeError( 'x' ), 'x.test' ) ) as $name => $how ) {
		$is = '';
		try {
			sight_step( $stop( $how[0], $how[1] ) );
		} catch ( Throwable $e ) {
			$is = get_class( $e );
		}
		same( $name, get_class( $how[0] ), $is );
	}
	same( 'it goes on in the next request', null, sight_step( $say( null, 'x.test' ), $job ) );
	same( 'and still knows what was missing in the first', array( 'sighttest-not-seen-look info try' ), sight_step( $say( $good[0] ? array( $good[0] ) : array() ), $job ) );
	$item = GuardNgin_Sight::item( 'files', 'uploads_rule', array( 'net' => array( 'a.test/x/1.json' => 1, 'a.test/x/2.json' => 1, 'b.test' => 1, 'c.test' => 1, 'd.test' => 1 ), 'db' => array( 'the database' => 1 ) ) );
	same( 'name and title', array( 'files-not-seen-uploads-rule', 'Could not be read: a.test, b.test, c.test and 2 more', 'try' ), array( $item['id'], $item['title'], $item['unknown'] ) );
	same( 'nothing is noted outside of a step', array(), sight_missed( static function () {} ) );
} );

group( 'sight: only "not found" means that a plugin is not on wordpress.org', static function () {
	$ask = static function ( $code, $body = '' ) {
		$GLOBALS['server'] = static function () use ( $code, $body ) {
			return $code ? array( 'code' => $code, 'headers' => array(), 'body' => $body ) : new WP_Error( 'x', 'cURL error 28' );
		};
		$job               = new GuardNgin_Job();
		$job->data         = array( 'todo' => array( 'sightone/sightone.php' ) );
		$out               = array();
		foreach ( GuardNgin_Runner::step( 'files', 'plugins', $job ) as $i ) {
			$out[] = $i['id'] . ' ' . ( isset( $i['unknown'] ) ? $i['unknown'] : $i['status'] );
		}
		return implode( ', ', $out );
	};
	mkdir( WP_PLUGIN_DIR . '/sightone', 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/sightone/sightone.php', "<?php\n/* Plugin Name: One\n * Version: 1.0 */" );
	$GLOBALS['plugins_now'] = isset( $GLOBALS['plugins'] ) ? $GLOBALS['plugins'] : null;
	$GLOBALS['plugins']     = array( 'sightone/sightone.php' => array( 'Name' => 'One', 'Version' => '1.0' ) );
	$gap                    = 'files-not-seen-plugins try';
	same( 'not found', 'files-plugins never, files-plugins-unknown never', $ask( 404 ) );
	same( 'no answer, refused, broken, a page that is no list', array( $gap, $gap, $gap, $gap ), array( $ask( 0 ), $ask( 403 ), $ask( 503 ), $ask( 200, '<html>Please wait</html>' ) ) );
	same( 'the official file', 'files-plugins ok', $ask( 200, json_encode( array( 'files' => array( 'sightone.php' => array( 'md5' => md5_file( WP_PLUGIN_DIR . '/sightone/sightone.php' ) ) ) ) ) ) );
	$GLOBALS['plugins'] = $GLOBALS['plugins_now'];
	$GLOBALS['server']  = null;
	wipe( WP_PLUGIN_DIR . '/sightone' );
} );

group( 'sight: the page of WP Toolkit is known', static function () {
	$mark = "<?php\n/* do not modify this file */\n\$template = WP_CONTENT_DIR . '/maintenance/template.phtml';\nrequire \$template;";
	same( 'its own mark', array( true, true, false, false ), array( GuardNgin_Maintenance::is_toolkit( $mark ), GuardNgin_Maintenance::is_toolkit( '<?php // WP Toolkit' ), GuardNgin_Maintenance::is_toolkit( '<?php echo "Back soon";' ), GuardNgin_Maintenance::is_toolkit( '' ) ) );
} );

group( 'sight: mu-plugins that cannot be read', static function () use ( $sight_root ) {
	if ( $sight_root ) {
		return;
	}
	$is = static function () {
		clearstatcache( true );
		return array_column( GuardNgin_Runner::step( 'security', 'loaders', new GuardNgin_Job() ), 'status', 'id' );
	};
	$d    = WPMU_PLUGIN_DIR;
	$have = is_dir( $d );
	$have || mkdir( $d );
	file_put_contents( "$d/sight.php", '<?php // x' );
	same( 'a file of nobody', 'ask', $is()['security-mu-plugins'] );
	$gap = array( 'security-not-seen-loaders' => 'info' );
	chmod( "$d/sight.php", 0 );
	same( 'a closed file', $gap, $is() );
	chmod( $d, 0 );
	same( 'a closed folder', $gap, $is() );
	chmod( $d, 0111 );
	same( 'a folder without names', $gap, $is() );
	chmod( $d, 0755 );
	unlink( "$d/sight.php" );
	$have || rmdir( $d );
} );

/**
 * Every function of PHP that a file calls by itself: with its name, as a callback in a text, or as a class of PHP with "new". Not the
 * ones that the same function of our code has asked GuardNgin_Sight::can() for.
 *
 * @param string $file Path.
 * @return array "function of PHP" => places, each one "part.function of our code".
 */
function sight_calls( $file ) {
	$part  = preg_replace( '~^class-guardngin-|\.php$~', '', basename( $file ) );
	$takes = array( 'array_map', 'array_filter', 'array_walk', 'array_reduce', 'usort', 'uasort', 'uksort', 'call_user_func', 'call_user_func_array', 'preg_replace_callback', 'register_shutdown_function' );
	// Also when this PHP comes without them.
	$is_php = static function ( $name ) {
		return function_exists( $name ) ? ( new ReflectionFunction( $name ) )->isInternal() || __DIR__ . '/clock/clock.php' === ( new ReflectionFunction( $name ) )->getFileName() : (bool) preg_match( '~^(?:apcu|curl|exif|finfo|ftp|iconv|image|mb|mysqli|opcache|openssl|pcntl|posix|sem|shm|socket|sodium|ssh2|xdebug|zip|zlib)_|^gz~', $name );
	};
	$all   = array_values( array_filter( token_get_all( file_get_contents( $file ) ), static function ( $t ) {
		return ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
	} ) );
	$text  = static function ( $n ) use ( $all ) {
		return isset( $all[ $n ] ) ? ( is_array( $all[ $n ] ) ? $all[ $n ][1] : $all[ $n ] ) : '';
	};
	$in    = '';
	$calls = array(); // Names of the calls that are open here.
	$found = array();
	$asked = array();
	foreach ( $all as $n => $t ) {
		$word = ltrim( $text( $n ), '\\' );
		$kind = is_array( $t ) ? $t[0] : 0;
		if ( '(' === $t ) {
			$calls[] = strtolower( ltrim( $text( $n - 1 ), '\\' ) );
		} elseif ( ')' === $t ) {
			array_pop( $calls );
		} elseif ( T_FUNCTION === $kind && '(' !== $text( $n + 1 ) ) {
			$in = $part . '.' . $text( $n + 1 );
		} elseif ( T_CONSTANT_ENCAPSED_STRING === $kind && in_array( $text( $n - 1 ), array( '(', ',' ), true ) && in_array( $text( $n + 1 ), array( ')', ',' ), true ) ) {
			$name = strtolower( trim( $word, '\'"' ) );
			if ( 'can' === end( $calls ) ) {
				$asked[ $in ][ $name ] = 1;
			} elseif ( in_array( end( $calls ), $takes, true ) && function_exists( $name ) && $is_php( $name ) ) {
				$found[ $name ][] = $in;
			}
		} elseif ( $kind && preg_match( '~^\w+$~', $word ) && ! in_array( $text( $n - 1 ), array( '->', '?->', '::', 'function' ), true ) ) {
			if ( 'new' === strtolower( $text( $n - 1 ) ) ) {
				class_exists( $word ) && ( new ReflectionClass( $word ) )->isInternal() ? $found[ 'new ' . $word ][] = $in : null;
			} elseif ( '(' === $text( $n + 1 ) && ! in_array( $kind, array( T_ARRAY, T_LIST, T_ISSET, T_EMPTY, T_UNSET, T_IF, T_WHILE, T_FOR, T_FOREACH, T_ELSEIF, T_SWITCH, T_CATCH, T_RETURN, T_EXIT ), true ) && $is_php( strtolower( $word ) ) ) {
				$found[ strtolower( $word ) ][] = $in;
			}
		}
	}
	foreach ( $found as $name => $places ) {
		$found[ $name ] = array_values( array_unique( array_filter( $places, static function ( $in ) use ( $asked, $name ) {
			return ! isset( $asked[ $in ][ $name ] );
		} ) ) );
	}
	return array_filter( $found );
}

/**
 * The functions of PHP that a check, the tools and the watch may call by themselves, and why they need no question. Everything else
 * goes through GuardNgin_Sight::ask(), or stands behind can() in the same function. A name with a place is allowed only there.
 *
 * @return array Reason => names.
 */
function sight_direct() {
	return array(
		'It works only with the text, the number or the list that it gets, and looks at nothing outside. WordPress itself does not start without such functions' => 'abs array_change_key_case array_chunk array_column array_count_values array_diff array_diff_assoc array_diff_key array_fill array_fill_keys array_filter array_flip array_intersect array_intersect_key array_key_exists array_keys array_map array_merge array_pop array_replace array_unshift array_reverse array_shift array_slice array_splice array_sum array_udiff array_uintersect array_unique array_values arsort asort basename chr compact count ctype_digit current decoct dirname end explode filter_var floor hash hash_equals hash_hmac hexdec html_entity_decode implode in_array intdiv intval ip2long is_array is_int is_numeric is_object is_scalar is_string json_decode key krsort ksort lcfirst ltrim max md5 min pathinfo preg_grep preg_last_error preg_match preg_match_all preg_quote preg_replace preg_replace_callback preg_split rawurldecode rawurlencode reset round rsort rtrim serialize sha1 shuffle sort sprintf str_ireplace str_replace str_split strcmp stripos stripslashes strlen strpos strrchr strripos strrpos strtok strtolower strtoupper strtotime strval substr substr_count trim ucfirst unserialize usort version_compare',
		'The clock'                                                                 => 'gmdate microtime time',
		'call() asks whether PHP has it, and does not wait without it'              => 'schedule.nap:usleep',
		// lane quiet
		'PHP only forgets what it knew about files: the next question reads again'  => 'clearstatcache',
		'Only text. WordPress brings mb_substr along when PHP has none'             => 'mb_substr urldecode substr_replace array_search array_combine preg_filter',
		'It works only with the list or the number that it gets'                    => 'uasort ceil',
		'Without it the page goes out as it came'                                 => 'output.start:ob_start output.page:headers_list',
		'It asks about the code and the constants of this request, not about the server' => 'class_exists constant defined function_exists is_callable method_exists',
		'It calls what it gets, and that is looked at by itself'                    => 'call_user_func',
		'WordPress does not start without them, and the watch looks also when no step is running' => 'watch.sums:is_file watch.sums:is_dir watch.sums:is_readable watch.plugin:is_file quiet.load:is_file quiet.is_ours:realpath updates.signed:is_file updates.blocked:file_exists record.renamed:is_file record.version:is_file record.name:is_file',
		'It catches errors, so that a visitor does not see them. WordPress sets error_reporting() itself, and nobody switches the others off' => 'quiet.run:set_error_handler quiet.run:restore_error_handler quiet.run:error_reporting quiet.run:get_class quiet.is_ours:debug_backtrace',
		'signed() asks for it, and nobody else calls it'                            => 'updates.message:hash_file',
		'WordPress brings it when PHP does not have it'                             => 'updates.verified:sodium_crypto_sign_verify_detached record.event:mb_substr',
		'PHP forgets what it knew about a file'                                     => 'record.version:clearstatcache',
		'A name for the number of a user. Without it the number stands there'       => 'files.owners:posix_getpwuid',
		'A folder that cannot be opened stops it, and that is caught. It works also where scandir() and glob() are switched off' => 'vault-install.seek:new DirectoryIterator|vault-install.sweep:new DirectoryIterator|vault-install.whose:new RecursiveDirectoryIterator|vault-install.whose:new RecursiveIteratorIterator',
		'Each function is asked for before the download begins, and the answer names it' => 'vault-install.download:filesize vault-install.message:hash_file',
		'Without it WordPress unpacks the zip itself'                               => 'install.listed:new ZipArchive',
		'WordPress itself installs nothing without them'                            => 'install.update:ob_start install.update:ob_end_clean',
		'Right before WordPress reads the same file'                                => 'vault.installer:is_file vault-work.undo:is_file vault-work.start:is_file',
		'Only when it is there. Otherwise the names decide'                         => 'vault-link.inside:realpath',
		'A list or an error in the memory of this request'                          => 'vault-past.zone:new DateTime|vault-past.texts:new RecursiveIteratorIterator|vault-past.texts:new RecursiveArrayIterator|vault-past.answered:new RuntimeException|vault-link.counts:new RuntimeException|formtest.only_us:new RuntimeException|clock.is_night:new DateTimeImmutable|clock.next:new DateTimeImmutable|schedule.kind:new DateTimeImmutable|clock.zone:new DateTimeZone',
		'It writes. Without it there is no proof, as in a folder that is closed'    => 'watch.write_proof:file_put_contents',
		// lane sender
		'The same function asks for it with function_exists() before'               => 'sender.host:gethostname sender.hindered:ini_get forms.without_filters:token_get_all',
		// lane connect
		'A key cannot be made without them. connect() catches that, and does not come to save() then' => 'portal.connect:sodium_crypto_sign_keypair portal.connect:sodium_crypto_sign_secretkey portal.connect:sodium_crypto_sign_publickey portal.connect:base64_encode portal.save:base64_encode',
		'WordPress does not start without it, and whoever wants a report catches an error' => 'portal.save:json_encode portal.json:json_encode|portal.json:new RuntimeException',
		'Only in the answer to a question of GuardNgin Portal, never for a visitor'  => 'portal.alive:define portal.alive:ob_get_level portal.alive:ob_end_clean portal.alive:header',
		'On the login page of All-In-One Security, a constant that page caches read'  => 'standard-timer.login:define',
		'Who asks in this request, no question to the server' => 'standard-timer.by_rocket:new Exception', // lane back.
		'Code of this request: where a function is written'                         => 'new ReflectionClass|new ReflectionFunction|new ReflectionMethod',
		'Only a path. Whoever gives it has asked before whether PHP may look there' => 'housekeeping.unnamed:new SplFileInfo|tools.walk:new SplFileInfo|forms.timer_and_mail:new SplFileInfo',
		// lane names
		'GuardNgin_Quiet catches it, and then the editor is as without GuardNgin'   => 'editor.asked:headers_sent editor.asked:header',
		'Memory for the end of a request in which a visitor sends a form, only text' => 'sent-form.init:str_repeat', // lane lost
		// lane redirect
		'GuardNgin_Quiet catches it. Then the page comes as it does without GuardNgin' => 'redirects.init:define redirects.send:define redirects.say_page:headers_sent redirects.say_page:header',
		'Right before PHP reads the same file. The names are in this function'      => 'redirects.load:is_file redirects.is_guard:is_file redirects.load:ucwords',
		// lane 157
		'WordPress does not start without them, and this runs while it starts'      => 'way-home.init:is_dir way-home.half:is_file',
		'Only the own update of GuardNgin waits here, and begin() has asked before' => 'way-home.before:sleep',
		'Only text. The line before asks whether PHP has it'                       => 'redirects.small:mb_convert_case',
		'What it cannot open stops it, and then the careful answer counts'          => 'forms.timer_and_mail:new RecursiveIteratorIterator|forms.timer_and_mail:new RecursiveDirectoryIterator',
		// lane cache
		'All of them are asked for before the first file is opened'                 => 'backup-look.zip:fopen backup-look.zip:filesize backup-look.each_name:fopen backup-look.each_name:filesize backup-look.each_name:fclose backup-look.read:fseek backup-look.read:fread backup-look.fits:inflate_init backup-look.fits:inflate_add backup-look.database:gzopen backup-look.database:gzread backup-look.database:gzeof backup-look.database:gzclose',
		'Only with a text that it has already'                                      => 'backup-look.end_of_zip:unpack backup-look.each_name:unpack backup-look.names_in_zip:unpack backup-look.large:unpack backup-look.files_in_zip:unpack backup-look.fits:hash_init backup-look.fits:hash_update backup-look.fits:hash_final',
		// end of lane cache
		// lane backup
		'The line before asks for it, see $can'                                     => 'backup-space.command:proc_open backup-space.command:proc_close backup-space.command:proc_terminate backup-space.command:stream_select backup-space.command:stream_set_blocking backup-space.command:fread backup-space.command:exec backup-space.command:shell_exec',
		'Only with a program that runs already. WordPress does not start without them' => 'backup-space.command:is_resource backup-space.command:feof backup-space.command:fclose',
		'Only text, or a number for a person'                                       => 'backup-space.cpanel:strstr backup-space.mb:number_format backup-old.sorted:gmmktime backup-old.sorted:checkdate',
		'What it cannot open stops it, and then nobody knows how large the files are' => 'backup-space.files:new RecursiveCallbackFilterIterator|backup-space.files:new RecursiveDirectoryIterator|backup-space.files:new RecursiveIteratorIterator',
		'GuardNgin_Backup_Old::why_not() asks for it before the first file'         => 'backup-old.delete:unlink',
		// end of lane backup
	);
}

group( 'sight: every function of PHP that is called without a question has a reason', static function () {
	// The finder itself, so that an empty list means something.
	file_put_contents( ABSPATH . 'calls.php', '<?php class A { function b( $x ) { $y = ini_get( "a" ) . \\phpversion(); array_map( \'is_writable\', $x ); new SplFileInfo( $x ); $this->glob( $x ); B::stat( $x ); ksort( $x ); S::can( \'filesize\' ); return filesize( $x ) . "fopen(" /* fopen( */; } function c() { return filesize( opcache_get_status( 1 ) ) . strtr( \'ini_get\', 1 ); } }' );
	same( 'finds what is called, and nothing else', array( 'ini_get' => array( 'calls.b' ), 'phpversion' => array( 'calls.b' ), 'array_map' => array( 'calls.b' ), 'is_writable' => array( 'calls.b' ), 'new SplFileInfo' => array( 'calls.b' ), 'ksort' => array( 'calls.b' ), 'filesize' => array( 'calls.c' ), 'opcache_get_status' => array( 'calls.c' ), 'strtr' => array( 'calls.c' ) ), sight_calls( ABSPATH . 'calls.php' ) );
	unlink( ABSPATH . 'calls.php' );
	$may = array();
	foreach ( sight_direct() as $names ) {
		$may = array_merge( $may, preg_split( '~\||(?<!new) ~', $names ) );
	}
	$bad  = array();
	$used = array();
	// Every file that guardngin.php loads for each visitor: there a function that is switched off stops the page of a visitor. The list comes from
	// guardngin.php itself, so a new file is never forgotten. sight has a test of its own: it asks PHP only at one place. pictures and rules do
	// their work for the timer and after a click. What they do when somebody uploads or deletes a picture runs in GuardNgin_Quiet, which catches it.
	preg_match_all( "~^require_once GUARDNGIN_DIR \. 'includes/class-guardngin-([\w-]+)\.php'~m", file_get_contents( GUARDNGIN_DIR . 'guardngin.php' ), $m );
	same( 'the files of every request are found', array( true, true, true ), array( in_array( 'quiet', $m[1], true ), in_array( 'watch', $m[1], true ), count( $m[1] ) > 12 ) );
	foreach ( array_merge( glob( GUARDNGIN_DIR . 'includes/checks/*.php' ), array_map( static function ( $name ) {
		return GUARDNGIN_DIR . "includes/class-guardngin-$name.php";
	}, array_unique( array_merge( array_diff( $m[1], array( 'sight', 'pictures', 'rules' ) ), array( 'tools', /* lane cache */ 'backup-look', /* lane backup */ 'backup-space', 'backup-old', /* refactor */ 'install', 'vault-install', 'vault-past', 'vault-work', 'way', 'over', 'privacy', 'output-fix', 'named', 'divitest', 'places' ) ) ) ) ) as $file ) {
		foreach ( sight_calls( $file ) as $name => $places ) {
			foreach ( $places as $in ) {
				$fits   = array_intersect( array( $name, "$in:$name" ), $may );
				$used   = array_merge( $used, $fits );
				$fits ? null : $bad[] = "$in calls $name()";
			}
		}
	}
	same( 'a call that nobody has thought about', array(), $bad );
	same( 'stands in the list, but nobody calls it', array(), array_values( array_diff( $may, $used ) ) );
	same( 'one reason for each', count( $may ), count( array_unique( $may ) ) );
} );

group( 'sight: the checks read files only with this class', static function () {
	$never = 'glob|scandir|opendir|readdir|file|fopen|readfile|file_get_contents|get_file_data|md5_file|sha1_file|hash_file|get_plugins|wp_get_themes|dns_get_record|checkdnsrr|fileowner|fileperms|filemtime|parse_ini_file|base64_decode|fnmatch|readlink|is_link|is_executable|ini_get|ini_get_all|get_loaded_extensions|get_included_files|stream_resolve_include_path';
	$found = static function ( $file, $names ) {
		$out = array();
		foreach ( file( $file ) as $n => $line ) {
			if ( preg_match( '~(?<![\w:>$])(?:' . $names . ')\(~', preg_replace( array( '~^\s*(?:\*|//).*~', /* lane 155: a text is no call */ "~'(?:[^'\\\\]|\\\\.)*'~" ), array( '', "''" ), $line ) ) && ! preg_match( '~function \w+\(~', $line ) ) {
				$out[] = basename( $file ) . ':' . ( $n + 1 );
			}
		}
		return $out;
	};
	$bad   = array();
	foreach ( glob( GUARDNGIN_DIR . 'includes/checks/*.php' ) as $file ) {
		$bad = array_merge( $bad, $found( $file, $never . '|is_readable|is_file|is_dir|file_exists|realpath' ) );
	}
	same( 'a check that reads by itself says nothing when it cannot', array(), $bad );
	// Without the last five WordPress does not start. The one fopen is behind can(). The watch reads a name for a line in History.
	same( 'what the checks use to look at the website', array( 1, 1 ), array( count( $found( GUARDNGIN_DIR . 'includes/class-guardngin-tools.php', $never ) ), count( $found( GUARDNGIN_DIR . 'includes/class-guardngin-watch.php', $never ) ) ) );
	// The points of these classes look at files too. What a fix does with a file it has written itself is behind is_able().
	$more = array();
	foreach ( array( 'login-keys', 'steps', 'htaccess', 'headers', 'https', 'includes', 'logins', 'cache-rule', 'rights', 'copies', 'leftovers' ) as $name ) {
		$more[ $name ] = count( $found( GUARDNGIN_DIR . "includes/class-guardngin-$name.php", $never . '|stat|lstat|filesize|filegroup' ) );
	}
	// The text of a .htaccess between two steps needs base64_decode(), and is_able() asks for that too. The leftover files and their copies
	// stand behind can() at the start of their check.
	same( 'the points that a class of its own makes', array( 'htaccess' => 4, 'headers' => 1, 'https' => 1, 'copies' => 4, 'leftovers' => 16 ), array_filter( $more ) );
	same( 'the class itself asks PHP only at one place: these three are of WordPress', 3, count( $found( GUARDNGIN_DIR . 'includes/class-guardngin-sight.php', $never . '|is_readable|is_file|is_dir|file_exists|realpath' ) ) );
} );

group( 'sight: a function that is switched off', static function () {
	$r    = array();
	$miss = sight_missed( static function () use ( &$r ) {
		$r = array( GuardNgin_Sight::ask( 'gn_no_such_function', 'x' ), GuardNgin_Sight::can( 'strlen', 'gn_other_function' ), GuardNgin_Sight::can( 'strlen' ), GuardNgin_Sight::ask( 'strlen', 'abc' ), GuardNgin_Sight::ask( 'file_get_contents', ABSPATH . 'none' ) );
	} );
	same( 'null and "no", and it is said', array( array( null, false, true, 3, false ), array( 'files' => array( 'gn_no_such_function()', 'gn_other_function()' ) ) ), array( $r, $miss ) );
	$i = GuardNgin_Sight::item( 'files', 'uploads', array( 'files' => array( 'scandir()' => 1, 'wp-content/uploads' => 1 ) ) );
	same( 'the point names it, and whom to ask', array( 'Could not be read: scandir(), wp-content/uploads', true, true ), array( $i['title'], false !== strpos( $i['detail'], 'Ask them to switch it on: scandir().' ), false !== strpos( $i['detail'], 'whether PHP may read this' ) ) );
	$i = GuardNgin_Sight::item( 'files', 'uploads', array( 'files' => array( 'scandir()' => 1 ) ) );
	same( 'and nothing about rights when that is all', false, strpos( $i['detail'], 'whether PHP may read this' ) );
	$was                  = GuardNgin_Sight::$dns;
	GuardNgin_Sight::$dns = 'gn_no_dns';
	$r                    = null;
	$miss                 = sight_missed( static function () use ( &$r ) {
		$r = GuardNgin_Sight::dns( 'shop.test', 'TXT', 'txt' );
	} );
	GuardNgin_Sight::$dns = $was;
	same( 'DNS too', array( false, array( 'files' => array( 'gn_no_dns()' ) ) ), array( $r, $miss ) );
} );

/**
 * The steps that may say "fine", or nothing, although this source is dark, each with the reason why they do not need it. Only here a
 * good answer in the dark is allowed. All others must say that they could not look.
 *
 * @return array Sweep => reason => steps.
 */
function sight_allowed() {
	$options = 'It reads only options of WordPress. They are loaded at the start of every request, without them WordPress does not start';
	return array(
		'net'   => array(
			// lane lost
			'It looks only at what the other steps have found, and these say what they could not look at' => 'content.images',
			'It reads only one option of this website'                                    => 'errors.sent_forms',
			'Form Vault is not on this website, so there is nothing to compare with'      => 'housekeeping.moved',
			'WooCommerce is not on this website. With it: test-sells.php'               => 'settings.sells', // lane sells
			'It says nothing about the website, it only turns on what GuardNgin repairs in a finished page' => 'content.help', // lane zoom
			'It is asleep in this version and looks at nothing'                            => 'vault.sender', // lane sender
			'WP Rocket is not on this website, so there is nothing to look at. With it see test-rocket-own.php' => 'speed.combine speed.phones', // lane rocket-own
			'It reads only files and folders of this website'                           => 'housekeeping.removed housekeeping.managewp backup.run php.memory cache.plugin cache.rocket cache.divi security.loaders security.config_copy security.copies security.firewall hacked.uploads files.uploads files.plugin_folders files.open_files files.owners housekeeping.leftovers_left housekeeping.old_copies housekeeping.visitor_files housekeeping.temp_files housekeeping.home errors.logs errors.lost_jobs vault.here',
			'It reads only settings and tables of this website'                         => 'security.settings security.aios security.users security.logins security.old_addresses security.hidden security.suspect hacked.picture hacked.changed hacked.database hacked.timers speed.rocket speed.unused_css speed.divi speed.animation speed.autoload pictures.plugins pictures.progress pictures.problems housekeeping.database housekeeping.gone_tables forms.cf7 forms.divi forms.others content.no_pictures content.not_found content.tests content.videos errors.timer maillog.run vault.past vault.unsent vault.mailbox vault.old updates.record cache.rocket_cdn cache.rocket_real cache.gallery content.idle',
			// lane cache
			'It reads only the files of the backup, on this server'                     => /* lane backup: whole */ 'backup.whole backup.opens',
			'It reads the list of plugins, and what GuardNgin noted'                    => 'cache.others',
			// end of lane cache
			'It asks the website only about a file that is missing'                     => 'content.pictures content.in_pages content.in_parts',
			'It asks the website who PHP is only when somebody may change a file'       => 'files.rights',
			'It says what wordpress.org said last. The steps ask_core, ask_plugins and ask_themes say that there is no new answer' => 'updates.compare',
			'updates.holes says for which plugins there is no answer'                   => 'updates.ask_org updates.ask_list',
			'It reads only folders and settings. The website is asked when something is deleted' => 'updates.goes', // lane 156
			'It says "The home page gives no answer", that is the finding'              => 'security.home_page',
		),
		'files' => array(
			// lane lost
			'It looks only at what the other steps have found, and these say what they could not look at' => 'content.images',
			'It reads the texts from the database, and the home page as a visitor does' => 'content.year', // lane copyright-year
			'It reads only one option of this website'                                    => 'errors.sent_forms',
			'Form Vault is not on this website, so there is nothing to compare with'      => 'housekeeping.moved',
			'WooCommerce is not on this website. With it: test-sells.php'               => 'settings.sells', // lane sells
			'It says nothing about the website, it only turns on what GuardNgin repairs in a finished page' => 'content.help', // lane zoom
			'It is asleep in this version and looks at nothing'                            => 'vault.sender', // lane sender
			'WP Rocket is not on this website, so there is nothing to look at. With it see test-rocket-own.php' => 'speed.combine speed.phones', // lane rocket-own
			'It asks the website or another server, as a visitor does'                  => 'security.home_page hacked.google hacked.sitemap speed.home speed.own_questions email.run forms.whatsapp content.links content.robots content.sitemap vault.way updates.ask_core updates.ask_themes updates.ask_org law.look',
			'It reads the list of plugins. A folder that is closed is a reason in its text' => 'cache.others', // lane cache
			'updates.compare and updates.holes say that the folders of the plugins could not be read' => 'updates.ask_plugins updates.ask_list',
			'It reads only settings and tables. Of wp-config.php it needs only the rights, and everybody may see those' => 'security.settings security.users security.logins security.old_addresses security.hidden security.suspect hacked.database hacked.timers speed.rocket speed.unused_css speed.divi speed.animation speed.autoload settings.run pictures.plugins pictures.progress pictures.problems housekeeping.database forms.cf7 forms.divi forms.others content.not_found content.tests content.videos errors.timer maillog.run vault.past vault.unsent vault.mailbox vault.old updates.record cache.rocket_cdn cache.gallery content.idle',
			'The home folder of the account is not part of the website. Many servers close it' => 'housekeeping.home',
		),
		'inner' => array(
			// lane lost
			'It looks only at what the other steps have found, and these say what they could not look at' => 'content.images',
			'It reads the texts from the database, and the home page as a visitor does' => 'content.year', // lane copyright-year
			'It reads only one option of this website'                                    => 'errors.sent_forms',
			'Form Vault is not on this website, so there is nothing to compare with'      => 'housekeeping.moved',
			'WooCommerce is not on this website. With it: test-sells.php'               => 'settings.sells', // lane sells
			'It says nothing about the website, it only turns on what GuardNgin repairs in a finished page' => 'content.help', // lane zoom
			'It is asleep in this version and looks at nothing'                            => 'vault.sender', // lane sender
			'WP Rocket is not on this website, so there is nothing to look at. With it see test-rocket-own.php' => 'speed.combine speed.phones', // lane rocket-own
			'It reads code only when a removed plugin left something, and then its point says which file could not be read' => 'housekeeping.removed',
			'As in the sweep of all files'                                              => 'security.home_page hacked.google hacked.sitemap files.uploads_rule speed.home speed.own_questions email.run forms.whatsapp content.links content.robots content.sitemap vault.way updates.ask_core updates.ask_themes updates.ask_org law.look updates.ask_plugins updates.ask_list security.settings security.users security.logins security.old_addresses security.hidden security.suspect hacked.database hacked.timers speed.rocket speed.unused_css speed.divi speed.animation speed.autoload settings.run pictures.plugins pictures.progress pictures.problems housekeeping.database forms.cf7 forms.divi forms.others content.not_found content.tests content.videos errors.timer maillog.run vault.past vault.unsent vault.mailbox vault.old updates.record housekeeping.home cache.rocket_cdn cache.gallery content.idle',
			'It needs only the names in folders that are open, and the size of files there' => 'housekeeping.managewp backup.run security.config_copy security.copies files.open_files housekeeping.leftovers_left housekeeping.visitor_files housekeeping.temp_files housekeeping.gone_tables vault.here',
			'It needs only the list of plugins'                                         => 'cache.others', // lane cache
			'A loader file that PHP may not read any more is a change, and it says so'  => 'hacked.changed',
			'It reads one file in wp-content, and that folder is open'                 => 'updates.update_page', // lane maintenance
		),
		'db'    => array(
			// lane lost
			'It looks only at what the other steps have found, and these say what they could not look at' => 'content.images',
			'It reads only one option of this website'                                    => 'errors.sent_forms',
			'Form Vault is not on this website, so there is nothing to compare with'      => 'housekeeping.moved',
			'WooCommerce is not on this website. With it: test-sells.php'               => 'settings.sells', // lane sells
			'It says nothing about the website, it only turns on what GuardNgin repairs in a finished page' => 'content.help', // lane zoom
			'It is asleep in this version and looks at nothing'                            => 'vault.sender', // lane sender
			'WP Rocket is not on this website, so there is nothing to look at. With it see test-rocket-own.php' => 'speed.combine speed.phones', // lane rocket-own
			'It reads only files and folders, and the names of the plugins'             => 'housekeeping.managewp cache.plugin cache.rocket security.loaders security.config_copy security.copies security.firewall files.core files.plugins files.plugin_folders files.uploads files.open_files files.owners housekeeping.leftovers_left housekeeping.old_copies housekeeping.visitor_files housekeeping.temp_files housekeeping.known_files housekeeping.home errors.logs errors.lost_jobs',
			// lane cache
			'It reads the files of the backup, and an option'                           => /* lane backup: whole */ 'backup.whole backup.opens',
			'It reads only options, and WordPress has them before a check begins'       => 'cache.others',
			// end of lane cache
			'It reads files, and asks the website. What it remembers is an option'      => 'php.memory files.cache_rule files.rights security.includes',
			'It asks the website or another server, as a visitor does'                  => 'security.home_page speed.home speed.own_questions pictures.uploads email.run forms.whatsapp content.robots content.sitemap updates.ask_core updates.ask_plugins updates.ask_themes updates.ask_org updates.ask_list law.look',
			$options                                                                    => 'backup.run updates.compare updates.holes updates.record security.settings security.aios security.hidden hacked.timers speed.rocket speed.unused_css speed.divi speed.animation pictures.plugins errors.timer maillog.run vault.way cache.rocket_cdn cache.rocket_real cache.gallery',
			'Form Vault is not on this website, so nothing is asked'                    => 'vault.unsent vault.old',
			'It reads one file, and options'                                            => 'updates.update_page', // lane maintenance
		),
	);
}

/**
 * The website of test-sweep.php in one kind of dark.
 *
 * @param string $dark light, net, files, inner, db or planted.
 * @param string $off  Functions that PHP does not have there, with a comma.
 * @return array steps => items, closed, failed.
 */
function sight_sweep( $dark, $off = '' ) {
	putenv( 'GN_SWEEP=' . $dark );
	// PHP loads a file before every page there. Nobody knows whose it is.
	$file = tempnam( sys_get_temp_dir(), 'gn-before-' );
	$load = 'planted' === $dark ? ' -d ' . escapeshellarg( 'auto_prepend_file=' . $file ) : '';
	$out  = (string) shell_exec( escapeshellarg( PHP_BINARY ) . $load . ' -d ' . escapeshellarg( 'disable_functions=' . $off ) . ' ' . escapeshellarg( __DIR__ . '/run.php' ) . ' sweep 2>&1' );
	putenv( 'GN_SWEEP' );
	unlink( $file );
	$dark = $off ? 'without ' . $off : $dark;
	$at   = strrpos( $out, 'SWEEP:' );
	$json = false === $at ? null : json_decode( strtok( substr( $out, $at + 6 ), "\n" ), true );
	same( $dark . ': the sweep came to its end', true, is_array( $json ) );
	// What WordPress says itself in PHP 7.4 when it reads the first lines of a plugin.
	$say = preg_replace( '~^PHP: \w+\(\) has been disabled for security reasons in stubs\.php:\d+\n~m', '', substr( $out, 0, (int) $at ) );
	same( $dark . ': and PHP had nothing to say', '', trim( $say ) );
	return is_array( $json ) ? $json : array( 'steps' => array(), 'closed' => false );
}

group( 'sight: the sweep', static function () use ( $sight_root ) {
	$all = array();
	foreach ( array_keys( GuardNgin_Runner::modules() ) as $id ) {
		foreach ( GuardNgin_Runner::steps( $id ) as $step ) {
			$all[] = "$id.$step";
		}
	}
	$light = sight_sweep( 'light' )['steps'];
	same( 'every step of every module', array( GN_N, $all ), array( count( GuardNgin_Runner::modules() ), array_keys( $light ) ) );
	$good = static function ( $items ) {
		return array_column(
			array_filter(
				$items,
				static function ( $i ) {
					return 'ok' === $i[1] && '' === $i[3];
				}
			),
			0
		);
	};
	// A step that has nothing good to say in the light proves nothing in the dark. These say something only when they find it.
	// lane 156: updates.goes is not one of them: Redirection is at work here, and GuardNgin takes its redirects over.
	$quiet = /* lane backup */ 'backup.whole ' . 'php.run php.memory cache.others cache.rocket_real cache.gallery updates.ask_core updates.ask_plugins updates.ask_themes updates.ask_org updates.ask_list updates.record updates.update_page security.users security.firewall security.config_copy security.website security.hidden security.copies security.suspect hacked.picture hacked.uploads files.plugin_folders speed.unused_css speed.divi speed.animation speed.combine speed.phones speed.own_questions pictures.plugins pictures.problems settings.sells housekeeping.old_copies housekeeping.visitor_files housekeeping.temp_files housekeeping.known_files housekeeping.home housekeeping.gone_tables housekeeping.removed housekeeping.moved housekeeping.managewp forms.cf7 forms.divi forms.others content.redirects content.videos content.in_parts content.idle content.help content.images content.year errors.lost_jobs errors.sent_forms maillog.run vault.here vault.past vault.unsent vault.mailbox vault.old vault.way vault.sender law.look'; // lane sender, lane law
	// lane cache: with GuardNgin_Standard this step asks a WP Rocket that runs, and here is none. So it says itself that it could not look.
	$frame = class_exists( 'GuardNgin_Standard' ) && null !== GuardNgin_Standard::profile( 'rocket' );
	$quiet = $frame ? str_replace( ' speed.unused_css', ' speed.rocket speed.unused_css', $quiet ) : $quiet;
	same( 'in the light all others are fine', $quiet, implode( ' ', array_keys( array_filter( $light, static function ( $items ) use ( $good ) {
		return ! $good( $items );
	} ) ) ) );
	// Good answers next to a part that could not be read: settings that need no server.
	$parts = array(
		'net'   => 'security.https:security-https-address pictures.uploads:pictures-webp settings.run:settings-address,settings-admin-email,settings-timezone,settings-permalinks,settings-comments,settings-open-comments',
		'files' => '',
		'inner' => '',
		'db'    => '',
	);
	// Bad answers that are true only in the dark.
	$bad = array(
		'net'   => 'security-home-page',
		'files' => '',
		'inner' => 'hacked-changed',
		'db'    => '',
	);
	foreach ( sight_allowed() as $dark => $reasons ) {
		if ( $sight_root && in_array( $dark, array( 'files', 'inner' ), true ) ) {
			continue;
		}
		$is = sight_sweep( $dark );
		same( $dark . ': really dark', in_array( $dark, array( 'files', 'inner' ), true ), $is['closed'] );
		$may  = array();
		$here = array();
		$with = array();
		$new  = array();
		foreach ( $reasons as $steps ) {
			$may = array_merge( $may, explode( ' ', $steps ) );
		}
		$may = $frame ? array_diff( $may, array( 'speed.rocket' ) ) : $may; // lane cache
		foreach ( $is['steps'] as $step => $items ) {
			$gap = in_array( 'try', array_column( $items, 3 ), true );
			if ( ! $gap ) {
				$here[] = $step;
			} elseif ( $good( $items ) ) {
				$with[] = $step . ':' . implode( ',', $good( $items ) );
			}
			$was = array();
			foreach ( $light[ $step ] as $i ) {
				$was[] = $i[0] . $i[1];
			}
			foreach ( $items as $i ) {
				if ( ! in_array( $i[1], array( 'ok', 'info' ), true ) && 'try' !== $i[3] && ! in_array( $i[0] . $i[1], $was, true ) ) {
					$new[] = $i[0];
				}
			}
		}
		same( $dark . ': says neither that it could not look, nor stands in the list with a reason', array(), array_values( array_diff( $here, $may ) ) );
		same( $dark . ': stands in the list, but does say it', array(), array_values( array_diff( $may, $here ) ) );
		same( $dark . ': a step has one reason', count( $may ), count( array_unique( $may ) ) );
		same( $dark . ': good answers beside a gap', $parts[ $dark ], implode( ' ', $with ) );
		same( $dark . ': hacked.changed never says that nothing was changed when that is not known', array( 'net' => array( 'No changes made outside WordPress' ), 'files' => array( 'Could not be read: all that is compared with the last check' ), 'inner' => array( 'Changes made outside WordPress: 1' ), 'db' => array( 'Could not be read: all that is compared with the last check' ) )[ $dark ], array_column( $is['steps']['hacked.changed'], 2 ) );
		same( $dark . ': and when it is light again nothing is new', array( 'inner' === $dark ? 'Changes made outside WordPress: 1' : 'No changes made outside WordPress' ), $is['after'] );
		same( $dark . ': findings that exist only in the dark', $bad[ $dark ], implode( ' ', $new ) );
	}
} );

group( 'sight: a server without a function of PHP', static function () {
	// PHP 7.4 gives a warning and null then, PHP 8 stops with an error. Neither may look like "there is nothing".
	$known = tempnam( sys_get_temp_dir(), 'gn-known-' );
	unlink( $known );
	putenv( 'GN_KNOWN=' . $known );
	$bad = static function ( $items ) {
		$out = array();
		foreach ( $items as $i ) {
			if ( ! in_array( $i[1], array( 'ok', 'info' ), true ) && '' === $i[3] ) {
				$out[] = $i[0];
			}
		}
		return $out;
	};
	$light = sight_sweep( 'planted' )['steps'];
	$all   = array_map( $bad, $light );
	$want = 'hacked-changed security-odd-options files-core-changed files-core-extra files-plugins files-plugin-folders files-uploads-php files-cache-php files-rights files-open-copies content-no-picture house-files-false house-files-open';
	same( 'with all functions everything is found', $want, implode( ' ', array_merge( $all['hacked.changed'], $all['hacked.database'], $all['files.core'], $all['files.plugins'], $all['files.plugin_folders'], $all['files.uploads'], $all['files.cache_rule'], $all['files.rights'], $all['files.open_files'], $all['content.no_pictures'], $all['housekeeping.known_files'] ) ) );
	same( 'and the loader files', array( 'security-mu-plugins', 'security-dropins' ), $all['security.loaders'] );
	// Not here: is_file, is_dir, file_exists, is_readable and realpath, because without them WordPress itself does not start. readdir:
	// without it WordPress never comes to the end of its own list of plugins in PHP 7.4.
	$gaps = array();
	foreach ( array( 'scandir,md5_file', 'scandir', 'md5_file', 'opendir', 'file_get_contents', 'fopen', 'fseek', 'stream_get_contents', 'filesize', 'filemtime', 'fileowner', 'fileperms', 'lstat', 'stat', 'is_link', 'is_executable', 'fnmatch', 'base64_decode', 'parse_ini_file', 'readlink', 'hash_file', 'glob', 'dns_get_record', 'ini_get', 'ini_get_all', 'get_loaded_extensions', 'stream_resolve_include_path', 'get_included_files', 'token_get_all', 'hex2bin', 'gzinflate', 'openssl_x509_parse' ) as $off ) {
		$is          = sight_sweep( 'planted', $off )['steps'];
		$gaps[ $off ] = 0;
		$lost        = array();
		$new         = array();
		foreach ( $is as $step => $items ) {
			$gap = false;
			foreach ( $items as $i ) {
				$gap           = $gap || ( 'try' === $i[3] && ! in_array( $i, $light[ $step ], true ) );
				$gaps[ $off ] += false !== strpos( $i[2], '()' ) ? 1 : 0;
				if ( 'stopped' === $i[1] ) {
					$new[] = $step . ' ' . $i[2];
				}
			}
			foreach ( $gap ? array() : array_diff( $all[ $step ], $bad( $items ) ) as $id ) {
				$lost[] = $id;
			}
			$new = array_merge( $new, array_diff( $bad( $items ), $all[ $step ], array( 'stopped' ) ) );
		}
		same( 'without ' . $off . ': nothing that was found looks fine now', array(), $lost );
		same( 'without ' . $off . ': nothing stops, and nothing is found that is not there', array(), $new );
	}
	unlink( $known );
	putenv( 'GN_KNOWN' );
	$none = array_keys( array_filter( $gaps, static function ( $n ) {
		return ! $n;
	} ) );
	// parse_ini_file: only where PHP reads .user.ini, and the PHP of this test does not.
	same( 'these are not used in a check, or it says so in its own words', array( 'parse_ini_file', 'readlink', 'hash_file', 'glob', 'dns_get_record', 'openssl_x509_parse' ), $none );
	// Without errors in the other files it is not "no log" when PHP may not say where the log is.
	same( 'without ini_get: the log could not be looked for', array( array( array( 'errors-php', 'info', 'The PHP error log could not be looked for', 'try' ) ), array( array( 'errors-php', 'ok', 'No serious PHP errors in 7 days', '' ) ) ), array( sight_sweep( 'light', 'ini_get' )['steps']['errors.logs'], sight_sweep( 'light', 'readlink' )['steps']['errors.logs'] ) );
} );
