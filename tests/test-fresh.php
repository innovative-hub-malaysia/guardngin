<?php
/**
 * Tests: what a fix says is what it has seen itself, in the same call.
 *
 * Every fix runs on a website where nothing was checked before, and once more where GuardNgin remembers that everything
 * is in order, but it is not so any more. In both cases the thing is not in order. So afterwards it is, or the answer is
 * no. "Already in order" may never come out of a list that is empty because nobody has looked.
 *
 * A new fix needs a line here, or the first test fails.
 *
 * @package GuardNgin
 */

foreach ( array( 'keys_site' => 'keys', 'picture' => 'pictures', 'webp_rules' => 'rules', 'isam' => 'tidy', 'cache_site' => 'cacherule', 'rights_site' => 'rights', 'tokens' => 'headers', 'web' => 'https', 'leftover_group' => 'leftovers', 'calm_db' => 'calm', 'output_site' => 'output', 'proofs_site' => 'proofs', /* lane zoom */ 'zoom_site' => 'zoom', /* lane memory */ 'raise_site' => 'raise', /* lane names */ 'names_site' => 'names', /* lane copyright-year */ 'year_site' => 'year' ) as $fresh_name => $fresh_file ) {
	if ( ! function_exists( $fresh_name ) ) {
		require_once __DIR__ . "/test-$fresh_file.php"; // lane zoom: once, also when run.php asks for it after this.
	}
}

/** Sentences that say: there is nothing to do. */
const FRESH_DONE = '~\balready\b|\bnothing to\b|\bno (?:folder|file|table|cache)\b.*\bto (?:close|delete|change)\b|^There (?:is|are) no\b~i';

/** Run it in a folder of its own: the files of other tests stay as they are. */
function fresh_aside( $do ) {
	$dir = rtrim( ABSPATH, '/' );
	rename( $dir, "$dir-aside" );
	try {
		$do();
	} finally {
		rights_free( $dir );
		wipe( $dir );
		rename( "$dir-aside", $dir );
		unset( $GLOBALS['ajax'], $GLOBALS['questions'] );
		$GLOBALS['main_site'] = null;
	}
}

/**
 * Run one fix, and look at its answer.
 *
 * @param string   $id   Fix.
 * @param string   $what Which website.
 * @param callable $is   Is the thing in order now?
 */
function fresh_try( $id, $what, $is ) {
	$GLOBALS['fresh'][ $id ] = true;
	same( "fresh $id, $what: something is to do", false, $is() );
	$r = GuardNgin_Fixes::apply( $id, 'anna' );
	if ( $is() ) {
		same( "fresh $id, $what: done, and it says so", array( true, 0, $r['message'] ), array( $r['ok'], preg_match( FRESH_DONE, $r['message'] ), $r['message'] ) );
	} else {
		same( "fresh $id, $what: not done, and it does not say that all is well", array( false, 0, $r['message'] ), array( $r['ok'], preg_match( FRESH_DONE, $r['message'] ), $r['message'] ) );
	}
	return $r;
}

$GLOBALS['fresh'] = array();

group( 'fresh: options', static function () {
	foreach ( array(
		'default-role'     => array( array( 'default_role' => 'administrator' ), array( 'default_role' => 'subscriber' ) ),
		'search-on'        => array( array( 'blog_public' => '0' ), array( 'blog_public' => '1' ) ),
		'registration-off' => array( array( 'users_can_register' => '1' ), array( 'users_can_register' => '0' ) ),
		'comments-off'     => array( array( 'default_comment_status' => 'open', 'default_ping_status' => 'open', 'default_pingback_flag' => '1' ), array( 'default_comment_status' => 'closed', 'default_ping_status' => 'closed', 'default_pingback_flag' => '0' ) ),
	) as $id => list( $bad, $good ) ) {
		$GLOBALS['options'] = $bad;
		fresh_try( $id, 'never checked', static function () use ( $good ) {
			return $good === array_intersect_key( $GLOBALS['options'], $good ) || array() === array_diff_assoc( $good, $GLOBALS['options'] );
		} );
	}
} );

group( 'fresh: temporary data', static function () {
	$GLOBALS['wpdb']          = new House_Db();
	$GLOBALS['wpdb']->expired = 30;
	$r = fresh_try( 'expired-transients', 'never checked', static function () {
		return 0 === $GLOBALS['wpdb']->expired;
	} );
	same( 'fresh expired-transients: how many', 1, preg_match( '~\b30\b~', $r['message'] ) );
	$GLOBALS['wpdb'] = new Fake_Db();
} );

group( 'fresh: the page cache', static function () {
	// Without WP Rocket the answer is no. In the run of all tests its functions are there, from tests/rocket.php.
	foreach ( array( 'rocket-bloat', 'cache-keys' ) as $id ) {
		$GLOBALS['steps'] = array();
		fresh_try( $id, 'never checked', static function () {
			return in_array( 'pages', (array) $GLOBALS['steps'], true );
		} );
	}
} );

group( 'fresh: empty files', static function () {
	$file = ABSPATH . 'temp-write-test-1';
	$gone = static function () use ( $file ) {
		clearstatcache();
		return ! file_exists( $file );
	};
	touch( $file, time() - 3 * DAY_IN_SECONDS );
	$GLOBALS['options'] = array();
	$r                  = fresh_try( 'empty-temp-files', 'no backup', $gone );
	same( 'fresh empty-temp-files: without a backup nothing is deleted', array( false, 1 ), array( $gone(), preg_match( '~^No complete backup~', $r['message'] ) ) );
	$GLOBALS['options'] = array( 'updraft_backup_history' => array( time() - DAY_IN_SECONDS => array_fill_keys( array( 'db', 'plugins', 'themes', 'uploads', 'others' ), 'x.zip' ) + array( 'service' => 'dropbox' ) ) );
	fresh_try( 'empty-temp-files', 'never checked', $gone );
	// And when there is none, nobody "may own them".
	$r = GuardNgin_Fixes::apply( 'empty-temp-files', 'anna' );
	same( 'fresh empty-temp-files: none, and nobody is blamed', array( false, 0 ), array( $r['ok'], preg_match( '~hosting company|own~', $r['message'] ) ) );
	is_file( $file ) && unlink( $file );
} );

group( 'fresh: folders with files of visitors', static function () {
	$dir  = WP_CONTENT_DIR . '/uploads/advanced-cf7-upload';
	$open = static function () use ( $dir ) {
		return 403 === $GLOBALS['server']( 'https://www.example.com/wp-content/uploads/advanced-cf7-upload/a.pdf' )['code'];
	};
	$GLOBALS['options'] = array();
	sent( array( 'advanced-cf7-upload/a.pdf' ) );
	tidy_server( 'follows' );
	fresh_try( 'visitor-files', 'never checked', $open );
	// The old server closed the folder by itself, the new one does not.
	$GLOBALS['options'] = array();
	sent( array( 'advanced-cf7-upload/a.pdf' ) );
	tidy_server( 'closed' );
	GuardNgin_Tidy::close();
	same( 'fresh visitor-files: it is remembered as closed', true, GuardNgin_Tidy::is_closed( 'advanced-cf7-upload' ) );
	tidy_server( 'follows' );
	fresh_try( 'visitor-files', 'remembered', $open );
	// Still closed: then it can say so, because it has asked.
	$GLOBALS['looked'] = 0;
	$r = GuardNgin_Fixes::apply( 'visitor-files', 'anna' );
	same( 'fresh visitor-files: still closed, asked now', array( true, true, null ), array( $r['ok'], $GLOBALS['looked'] > 0, isset( $r['new'] ) ? $r['new'] : null ) );
	wipe( WP_CONTENT_DIR . '/uploads' );
	unset( $GLOBALS['server'] );
	$GLOBALS['wpdb'] = new Fake_Db();
} );

group( 'fresh: old downloads', static function () {
	$home = ABSPATH . 'home-fresh';
	$real = getenv( 'HOME' );
	// Never the real home folder: this one has no such files, and the public folder of the test is not in it.
	mkdir( $home, 0777, true );
	putenv( "HOME=$home" );
	same( 'fresh old-downloads: the test does not know the real home folder', '', GuardNgin_Tidy::home() );
	$r                                   = GuardNgin_Fixes::apply( 'old-downloads', 'anna' );
	$GLOBALS['fresh']['old-downloads'] = true;
	same( 'fresh old-downloads: nothing there, and nobody else is blamed', array( false, 0 ), array( $r['ok'], preg_match( '~Another user~', $r['message'] ) ) );
	putenv( false === $real ? 'HOME' : "HOME=$real" );
	wipe( $home );
} );

group( 'fresh: tables', static function () {
	$GLOBALS['wpdb']       = new Tidy_Db();
	$GLOBALS['wpdb']->type = array( 'wp_old' => 'MyISAM' );
	fresh_try( 'innodb', 'never checked', static function () {
		return 'InnoDB' === $GLOBALS['wpdb']->type['wp_old'];
	} );
	$GLOBALS['wpdb'] = new Fake_Db();
} );

group( 'fresh: reSmush.it', static function () {
	$GLOBALS['options'] = array( 'active_plugins' => array( 'resmushit-image-optimizer/resmushit.php' ) );
	fresh_try( 'resmushit-off', 'never checked', static function () {
		return ! in_array( 'resmushit-image-optimizer/resmushit.php', get_option( 'active_plugins' ), true );
	} );
} );

site( 'fresh', static function () {
	$bare = static function ( $W = array(), $text = ROOT ) {
		$GLOBALS['options'] = array();
		$GLOBALS['W']       = $W + array( 'how' => 'ok', 'php' => 'PHP/8.1.2', 'seen' => array(), 'asked' => array(), 'first' => ROOT . "\n" );
		root( $text );
	};
	$php  = static function () {
		return array() === shown( 'x-powered-by' );
	};
	$hsts = static function () {
		return array() !== shown( 'strict-transport-security' );
	};
	$bare();
	fresh_try( 'hide-php', 'never checked', $php );
	root( ROOT );
	fresh_try( 'hide-php', 'remembered', $php );
	$bare();
	fresh_try( 'hsts', 'never checked', $hsts );
	root( ROOT );
	fresh_try( 'hsts', 'remembered', $hsts );
	// Its line is there, and another place sends HSTS too.
	$bare( array( 'own' => 'max-age=100' ), GuardNgin_Headers::with( ROOT, array( 'php' => false, 'hsts' => 86400 ) ) );
	fresh_try( 'hsts-end', 'never checked', static function () {
		return null === GuardNgin_Headers::here( root() )['hsts'];
	} );
	$bare();
	same( 'fresh hsts-end: no line, so it is not "too early"', array( false, 0 ), array( GuardNgin_Fixes::apply( 'hsts-end', 'anna' )['ok'], preg_match( '~too early~', GuardNgin_Fixes::apply( 'hsts-end', 'anna' )['message'] ) ) );
	$bare();
	$in = static function () {
		return 403 === code( 'version.php' );
	};
	fresh_try( 'close-includes', 'never checked', $in );
	closed();
	unlink( ABSPATH . 'wp-includes/.htaccess' );
	fresh_try( 'close-includes', 'remembered', $in );
	// lane log: a log in the public folder.
	$bare();
	lay( 'error_log', a_log( 2 ), 2 );
	$shut = static function () {
		return 403 === website( 'https://www.example.com/error_log', array() )['code'];
	};
	fresh_try( 'close-logs', 'never checked', $shut );
	root( ROOT );
	fresh_try( 'close-logs', 'remembered', $shut );
	unlink( ABSPATH . 'error_log' );
	// Logins.
	$bare();
	$GLOBALS['wpdb']             = new Login_Db();
	$GLOBALS['wpdb']->tokens     = array( 5 => tokens( array( 'old' => 30 ) ) );
	$GLOBALS['user_can']         = array( 5 );
	$ended = static function () {
		return array() === unserialize( $GLOBALS['wpdb']->tokens[5] );
	};
	$GLOBALS['wpdb']->broken = 'people';
	fresh_try( 'end-old-logins', 'the database does not answer', $ended );
	$GLOBALS['wpdb']->broken = '';
	fresh_try( 'end-old-logins', 'never checked', $ended );
} );

webp_rules( 'fresh', static function () {
	$has = static function ( $rule ) {
		return static function () use ( $rule ) {
			return in_array( $rule, GuardNgin_Rules::here(), true );
		};
	};
	foreach ( array( 'uploads-no-php' => 'php', 'webp-rule' => 'webp' ) as $id => $rule ) {
		fresh_try( $id, 'never checked', $has( $rule ) );
		unlink( $GLOBALS['uploads'] . '/.htaccess' );
		fresh_try( $id, 'remembered', $has( $rule ) );
	}
	$GLOBALS['options'] = array();
	fresh_try( 'webp-out', 'never checked', static function () use ( $has ) {
		return ! $has( 'webp' )();
	} );
} );

group( 'fresh: the cache folders', static function () {
	$closed = static function ( $dir = 'cache' ) {
		file_put_contents( WP_CONTENT_DIR . "/$dir/z.php", '<?php echo "it runs";' );
		$code = $GLOBALS['server']( "https://www.example.com/wp-content/$dir/z.php" )['code'];
		unlink( WP_CONTENT_DIR . "/$dir/z.php" );
		return 403 === $code;
	};
	cache_site();
	fresh_try( 'cache-no-php', 'never checked', $closed );
	same( 'fresh cache-no-php: nothing is left behind', array(), cache_left() );
	// Closed by the old server, not by the new one.
	cache_site( array(), 'shut' );
	cache_point();
	cache_server( 'good' );
	fresh_try( 'cache-no-php', 'remembered', $closed );
	// Somebody took the file away.
	unlink( WP_CONTENT_DIR . '/cache/.htaccess' );
	fresh_try( 'cache-no-php', 'taken away', $closed );
	// A folder that came after the last look, beside one that is in order.
	mkdir( WP_CONTENT_DIR . '/et-cache' );
	fresh_try( 'cache-no-php', 'a new folder', static function () use ( $closed ) {
		return $closed( 'et-cache' );
	} );
	// In order, and it has asked: only then it may say so.
	$GLOBALS['asked'] = array();
	$r = GuardNgin_Fixes::apply( 'cache-no-php', 'anna' );
	same( 'fresh cache-no-php: "already" is true, for each folder', array( true, 1, 2 ), array( $r['ok'], preg_match( '~already~', $r['message'] ), count( array_unique( array_map( static function ( $url ) {
		return strtok( substr( $url, strlen( 'https://www.example.com/wp-content/' ) ), '/' );
	}, preg_grep( '~/x\.php\?~', $GLOBALS['asked'] ) ) ) ) ) );
	// The night has something to do in one folder: it does not ask about the others too.
	unlink( WP_CONTENT_DIR . '/cache/.htaccess' );
	cache_points();
	$GLOBALS['asked'] = array();
	same( 'fresh cache-no-php: by itself only what is open', array( true, array(), true ), array( GuardNgin_Fixes::apply( 'cache-no-php', 'automatic' )['ok'], preg_grep( '~/et-cache/~', $GLOBALS['asked'] ), $closed() ) );
	// Open again since the last look, and nobody may write there. A link would be replaced, and lines of others lost.
	foreach ( array( 'a link' => '', 'LiteSpeed Cache' => "# LSCACHE_STATIC_PROTECT\n" ) as $what => $text ) {
		cache_site( array(), 'shut' );
		cache_point();
		cache_server( 'good' );
		$file = WP_CONTENT_DIR . '/cache/.htaccess';
		$text ? file_put_contents( $file, $text ) : symlink( ABSPATH . 'other.txt', $file );
		fresh_try( 'cache-no-php', $what, $closed );
		same( "fresh cache-no-php, $what: it stays as it is", array( '' === $text, (string) $text ), array( is_link( $file ), is_file( $file ) ? file_get_contents( $file ) : '' ) );
		unlink( $file );
	}
	// The new server does not follow such a rule: the same words as after a check, and no button that cannot work.
	cache_site( array(), 'shut' );
	cache_point();
	cache_server( 'deaf' );
	fresh_try( 'cache-no-php', 'a deaf server', $closed );
	same( 'fresh cache-no-php, a deaf server: a question for a person', array( 'ask', '' ), array( cache_points()['files-cache-rule']['status'], cache_points()['files-cache-rule']['fix'] ) );
	cache_site();
	cache_point();
	// No answer is no "already".
	cache_server( 'down' );
	$r = GuardNgin_Fixes::apply( 'cache-no-php', 'anna' );
	same( 'fresh cache-no-php: the website does not answer', array( false, 0 ), array( $r['ok'], preg_match( '~already~', $r['message'] ) ) );
	// Nothing to close at all.
	cache_site();
	wipe( WP_CONTENT_DIR . '/cache' );
	$r = GuardNgin_Fixes::apply( 'cache-no-php', 'anna' );
	same( 'fresh cache-no-php: no such folder', array( true, 'There is no cache folder on this website. Nothing was changed.' ), array( $r['ok'], $r['message'] ) );
	// The look finds something that a person has to read first. The next click is the yes.
	cache_site( array( 'cache/odd.php' => '<?php eval( $_POST["x"] );' ) );
	$r = GuardNgin_Fixes::apply( 'cache-no-php', 'anna' );
	same( 'fresh cache-no-php: first the question', array( false, 1, null ), array( $r['ok'], preg_match( '~odd\.php~', $r['message'] ), cache_htaccess() ) );
	same( 'fresh cache-no-php: then it is done', array( true, CACHE_PART ), array( GuardNgin_Fixes::apply( 'cache-no-php', 'anna' )['ok'], cache_htaccess() ) );
	// The time of a click is not enough for the look.
	cache_site();
	GuardNgin_Job::clock( 0 );
	$r = GuardNgin_Fixes::apply( 'cache-no-php', 'anna' );
	GuardNgin_Job::clock( null );
	same( 'fresh cache-no-php: no time to look', array( false, 0, null ), array( $r['ok'], preg_match( FRESH_DONE, $r['message'] ), cache_htaccess() ) );
	cache_site();
	wipe( WP_CONTENT_DIR . '/cache' );
	unset( $GLOBALS['server'] );
} );

group( 'fresh: All-In-One Security', static function () {
	keys_site();
	keys_request();
	fresh_try( 'aios-keys', 'never checked', static function () {
		return ! keys_on();
	} );
	unset( $GLOBALS['ajax'], $GLOBALS['home_says'] );
	$GLOBALS['aio_wp_security'] = null;
	$GLOBALS['main_site']       = null;
} );

fresh_aside( static function () {
	group( 'fresh: rights', static function () {
		$is = static function ( $path, $mode ) {
			return static function () use ( $path, $mode ) {
				return array( $mode ) === rights_of( $path );
			};
		};
		rights_site( array( 'index.php' => 0666 ) );
		fresh_try( 'file-rights', 'never checked', $is( 'index.php', '644' ) );
		chmod( ABSPATH . 'index.php', 0666 );
		fresh_try( 'file-rights', 'done before', $is( 'index.php', '644' ) );
		rights_site();
		rights_point();
		chmod( ABSPATH . 'wp-load.php', 0666 );
		fresh_try( 'file-rights', 'remembered', $is( 'wp-load.php', '644' ) );
		$r = GuardNgin_Fixes::apply( 'file-rights', 'anna' );
		same( 'fresh file-rights: now it is true', array( true, 1 ), array( $r['ok'], preg_match( '~already~', $r['message'] ) ) );
		// More than one click can do: the second one works without a new check.
		rights_site();
		rights_many( 520 );
		$r = GuardNgin_Fixes::apply( 'file-rights', 'anna' );
		same( 'fresh file-rights: many, the first click', array( true, 20, 1 ), array( $r['ok'], rights_count( 0664 ), preg_match( '~\b20\b~', $r['message'] ) ) );
		$r = GuardNgin_Fixes::apply( 'file-rights', 'anna' );
		same( 'fresh file-rights: many, the second click', array( true, 0, 0 ), array( $r['ok'], rights_count( 0664 ), preg_match( '~already~', $r['message'] ) ) );
		// By itself: too many for one night, so a person decides. That is no "already" either.
		rights_site();
		rights_many( 501 );
		$r = GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
		same( 'fresh file-rights: many, by itself', array( false, 501, 0 ), array( $r['ok'], rights_count( 0664 ), preg_match( FRESH_DONE, $r['message'] ) ) );
		// Somebody did a part of it by hand: the rest is done, and the number that is said is right.
		rights_site();
		rights_many( 30 );
		rights_point();
		for ( $i = 1; $i <= 10; $i++ ) {
			chmod( ABSPATH . sprintf( 'wp-content/uploads/2026/f%04d.jpg', $i ), 0644 );
		}
		$r = GuardNgin_Fixes::apply( 'file-rights', 'anna' );
		same( 'fresh file-rights: a part was done by hand', array( true, 0, 1, 0 ), array( $r['ok'], rights_count( 0664 ), preg_match( '~: 20, such as~', $r['message'] ), preg_match( '~next time~', $r['message'] ) ) );
		// No time for it.
		rights_site( array( 'index.php' => 0666 ) );
		GuardNgin_Job::clock( 0 );
		$r = GuardNgin_Fixes::apply( 'file-rights', 'anna' );
		GuardNgin_Job::clock( null );
		same( 'fresh file-rights: no time to look', array( false, 0, array( '666' ) ), array( $r['ok'], preg_match( FRESH_DONE, $r['message'] ), rights_of( 'index.php' ) ) );
		rights_site( array( 'wp-config.php' => 0644 ) );
		fresh_try( 'config-rights', 'never checked', $is( 'wp-config.php', '640' ) );
		chmod( ABSPATH . 'wp-config.php', 0644 );
		fresh_try( 'config-rights', 'done before', $is( 'wp-config.php', '640' ) );
		// A link: GuardNgin leaves it alone, so it cannot say that all is well.
		rename( ABSPATH . 'wp-config.php', ABSPATH . 'real.php' );
		chmod( ABSPATH . 'real.php', 0666 );
		symlink( ABSPATH . 'real.php', ABSPATH . 'wp-config.php' );
		fresh_try( 'config-rights', 'a link', $is( 'real.php', '640' ) );
	} );
} );

web( 'fresh: the lists of WP Rocket', static function () {
	rocket_site( true );
	fresh_try( 'rocket-lists', 'never checked', static function () {
		return 0 === rocket_ready();
	} );
	$r = GuardNgin_Fixes::apply( 'rocket-lists', 'anna' );
	same( 'fresh rocket-lists: now there are none', array( true, 1 ), array( $r['ok'], preg_match( '~has no old addresses with http in its tables. Nothing was changed~', $r['message'] ) ) );
} );

web( 'fresh', static function () {
	$file = static function () {
		return walk( 'http://www.example.com/?p=7&a=1' ) === array( 'https://www.example.com/?p=7&a=1', 200 );
	};
	$is   = static function () {
		return 'https://www.example.com' === get_option( 'home' );
	};
	fresh();
	fresh_try( 'https-address', 'never checked', $is );
	update_option( 'home', 'http://www.example.com' );
	update_option( 'siteurl', 'http://www.example.com' );
	fresh();
	fresh_try( 'https-address', 'remembered', $is );
	half_way();
	fresh_try( 'force-https', 'never checked', $file );
	file_put_contents( ABSPATH . '.htaccess', PLAIN_WP );
	fresh();
	fresh_try( 'force-https', 'remembered', $file );
	$picture = static function () {
		return $GLOBALS['uploads'] && 0 === strpos( (string) in_uploads( 'http' )[2], 'https://' );
	};
	with_uploads( array( 'php' ) );
	$GLOBALS['options'] = array_diff_key( $GLOBALS['options'], array( 'guardngin_results' => 1 ) );
	fresh_try( 'uploads-https', 'never checked', $picture );
	no_uploads();
} );

leftover_group( 'fresh: files that PHP left', static function () {
	$gone = static function () {
		clearstatcache();
		return ! is_file( ABSPATH . 'wp-admin/error_log' );
	};
	lay( 'wp-admin/error_log', a_log() );
	fresh_try( 'known-files', 'never checked', $gone );
	left_points( true );
	fresh_try( 'known-files', 'checked', $gone );
	lay( 'wp-admin/error_log', a_log() );
	fresh_try( 'known-files', 'remembered', $gone );
	// lane log
	$file = ABSPATH . 'wp-content/php.ini';
	$gone = static function () use ( $file ) {
		clearstatcache();
		return ! is_file( $file );
	};
	lay( 'wp-content/php.ini', "disable_functions = NONE\n", 100 );
	fresh_try( 'old-php-ini', 'never checked', $gone );
	lay( 'wp-content/php.ini', "disable_functions = NONE\n", 100 );
	fresh_try( 'old-php-ini', 'remembered', $gone );
} );

group( 'fresh: copies of All-In-One Security', static function () {
	$file = WP_CONTENT_DIR . '/aiowps_backups/.htaccess';
	$shut = static function () use ( $file ) {
		clearstatcache();
		return is_file( $file );
	};
	foreach ( array( 'the server follows' => true, 'the server does not follow' => false ) as $what => $follows ) {
		calm_copies( CALM_COPY );
		$GLOBALS['server'] = static function ( $url ) use ( $file, $follows ) {
			$in = false !== strpos( $url, '/aiowps_backups/' );
			$is = is_file( ABSPATH . rawurldecode( ltrim( strtok( substr( $url, strlen( 'https://www.example.com' ) ), '?' ), '/' ) ) );
			return array( 'code' => $in && $follows && is_file( $file ) ? 403 : ( $is || ! $in ? 200 : 404 ), 'headers' => array(), 'body' => 'x' );
		};
		fresh_try( 'copies-close', $what, $shut );
	}
	calm_copies( array() );
} );

group( 'fresh: settings of WP Rocket', static function () {
	$off = static function () {
		return ! get_option( 'wp_rocket_settings' )['cdn'];
	};
	foreach ( array( 'nobody has an account' => array(), 'somebody has one' => array( 'rocketcdn_user_token' => 'x' ) ) as $what => $more ) {
		calm_rocket( CALM_CDN, 200, $more );
		fresh_try( 'rocket-cdn-off', $what, $off );
	}
	$GLOBALS['template'] = 'Divi';
	calm_rocket( array( 'defer_all_js' => 1 ) );
	$GLOBALS['postmeta'] = array();
	$set                 = static function () {
		return '1' === get_post_meta( 4, '_rocket_exclude_defer_all_js', true );
	};
	$GLOBALS['server'] = static function () use ( $set ) {
		return array( 'code' => 200, 'headers' => array(), 'body' => $set() ? '<script src="a.js">' : '<script src="a.js" data-rocket-defer defer>' );
	};
	calm_db(
		array(
			"post_type = 'et_pb_layout'" => array(),
			'SELECT DISTINCT p.ID'       => static function () use ( $set ) {
				return $set() ? array() : array( '4' );
			},
		),
		static function () use ( $set ) {
			fresh_try( 'gallery-defer', 'never checked', $set );
		}
	);
	$GLOBALS['active']   = array();
	$GLOBALS['template'] = '';
} );

// lane clean. This database takes no copy, so nothing may go and the answer is no: tests/clean-trial.php does the whole way with a real one.
group( 'fresh: what removed plugins left behind', static function () {
	$GLOBALS['wpdb'] = new Fake_Db();
	$names           = array( 'smush' => 'wp-smush-x', 'defender' => 'wp_defender_x', 'sucuri' => 'sucuriscan_x', 'yoast' => 'wpseo_tracking_only', 'task-manager' => 'updraft_task_manager_plugins', 'old-cf7' => 'vsz_cf7_x', 'old-divi' => 'lwp_cfdb_x', 'rank-math' => 'rank_math_version', 'yarpp' => 'yarpp', 'redirection' => 'redirection_options', 'super-cache' => 'supercache_x', /* lane 156 */ 'wp-file-manager' => 'fm_key' );
	foreach ( GuardNgin_Clean_List::all() + GuardNgin_Clean_Moved::all() as $slug => $p ) {
		$name = isset( $names[ $slug ] ) ? $names[ $slug ] : '';
		foreach ( $name ? array() : $p['signs'] as $sign ) {
			foreach ( array( $sign . 'x', $sign . '_x', $sign . '-x' ) as $try ) {
				$name = '' === $name && GuardNgin_Clean_List::fits( $p['options'], $try ) ? $try : $name;
			}
		}
		same( "fresh clean-$slug: the setting is one of this plugin", true, GuardNgin_Clean_List::fits( $p['options'], $name ) );
		foreach ( array( 'never checked' => array(), 'nothing was left before' => array( 'housekeeping' => array( 'time' => time(), 'items' => array( GuardNgin_Tools::item( 'house-gone-' . $slug, 'ok', 'x' ) ) ) ) ) as $what => $results ) {
			$GLOBALS['options'] = array( $name => 'x', 'active_plugins' => array(), 'guardngin_results' => $results );
			fresh_try( GuardNgin_Clean_List::FIX . $slug, $what, static function () use ( $name ) {
				return ! isset( $GLOBALS['options'][ $name ] );
			} );
		}
	}
	$GLOBALS['options'] = array( 'active_plugins' => array( 'worker/init.php' ) );
	fresh_try( 'managewp-keep', 'never asked', static function () {
		return (bool) get_option( GuardNgin_Clean::KEEP );
	} );
	// That one needs a reason, so there is no button that does it alone.
	fresh_try( GuardNgin_Clean_Moved::MEANT, 'without a reason', static function () {
		return (bool) get_option( 'guardngin_clean_meant' );
	} );
} );

// Its functions are there from now on, so this comes last. All enquiries are invented.
$fresh_keep = array( $GLOBALS['wpdb'], WPCF7_ContactForm::$all );
require_once __DIR__ . '/vault-stubs.php';

group( 'fresh: Form Vault', static function () {
	$on = static function () {
		return in_array( 'form-vault/form-vault.php', (array) get_option( 'active_plugins', array() ), true );
	};
	foreach ( array( 'never checked' => array(), 'it was on before' => array( 'seen' => 1 ) ) as $what => $was ) {
		vault_site();
		vault_ours();
		$was && GuardNgin_Vault::keep( $was );
		fresh_try( 'vault-install', $what, $on );
	}
	$all = static function () {
		return $GLOBALS['fv']['import']['moved'] === $GLOBALS['fv']['import']['found'];
	};
	foreach ( array( 'never checked' => array( 'found' => 4 ), 'an import was done before' => array( 'found' => 4, 'moved' => 3, 'done' => true ) ) as $what => $import ) {
		vault_site();
		vault_files( 'form-vault', true );
		vault_request();
		$GLOBALS['fv']['import'] = $import + $GLOBALS['fv']['import'];
		fresh_try( 'vault-import', $what, $all );
	}
	// Not even Form Vault is there.
	vault_site();
	$GLOBALS['fv']['import']['found'] = 4;
	fresh_try( 'vault-import', 'without Form Vault', $all );
} );

group( 'fresh: a person has told the client', static function () {
	foreach ( array(
		'vault-told'        => array( GuardNgin_Vault::UNSENT, '2|1|2', 'vault-unsent' ),
		'vault-partly-told' => array( GuardNgin_Vault::PARTLY, array( 'n' => 2, 'first' => 1, 'last' => 2 ), 'vault-partly' ),
		'vault-past-told'   => array( GuardNgin_Vault_Work::PAST, array( 'n' => 2, 'marked' => array(), 'first' => time() - DAY_IN_SECONDS, 'last' => time() - 100, 'log' => 1, 'told' => 0 ), 'vault-past' ),
	) as $id => list( $option, $value, $point ) ) {
		vault_site();
		vault_files( 'form-vault', true );
		$gone = static function () use ( $point ) {
			$p = vault_points( 'unsent', 'past' );
			return ! isset( $p[ $point ] ) || 'ask' !== $p[ $point ]['status'];
		};
		foreach ( array( 'never told', 'told before' ) as $what ) {
			update_option( $option, $value );
			fresh_try( $id, $what, $gone );
		}
	}
} );

group( 'fresh: did the test email arrive?', static function () {
	foreach ( array( 'email-inbox' => 'inbox', 'email-spam' => 'spam', 'email-nothing' => 'nothing' ) as $id => $said ) {
		$is = static function () use ( $said ) {
			return $said === GuardNgin_Way::state()['said'];
		};
		vault_site();
		fresh_try( $id, 'no email was sent', $is );
		update_option( GuardNgin_Maillog::OPTION, array( array( 'time' => time(), 'result' => 'sent', 'to' => '', 'subject' => 'x' ) ) );
		GuardNgin_Way::state();
		update_option( GuardNgin_Way::OPTION, array( 'since' => time() - 60 ) + (array) get_option( GuardNgin_Way::OPTION ) );
		fresh_try( $id, 'an email was sent', $is );
		same( "fresh $id: then the answer counts", true, $is() );
	}
} );
// lane quiet
group( 'fresh: the finished page', static function () {
	$fill  = str_repeat( '<p>text</p>', 50 );
	$pages = array( '/' => '<html><img src="http://www.example.com/a.jpg"><i class="x et_animated"></i><i class="y et_animated"></i><video src="/v.mp4"></video>' . $fill . '</html>' );
	foreach ( array( 'https-files' => 'https', 'still-start' => 'still', 'videos-later' => 'videos' ) as $id => $what ) {
		$is = static function () use ( $what ) {
			$html = GuardNgin_Tools::get( 'https://www.example.com/?guardngin-look=x' )['body'];
			return 'still' === $what ? 1 === substr_count( $html, 'et_animated' ) : ( 'https' === $what ? ! GuardNgin_Output::plain( $html )['own'] : ! GuardNgin_Output::waiting( $html ) );
		};
		foreach ( array( 'never checked' => '', 'remembered as done, but the page still shows it' => '7' ) as $name => $value ) {
			$GLOBALS['options'] = array( 'show_on_front' => 'page', 'page_on_front' => '7' ) + ( $value ? array( GuardNgin_Output::SWITCHES[ $what ] => 'still' === $what ? '7' : '1' ) : array() );
			output_site( $pages, $value ? 'same' : '' );
			fresh_try( $id, $name, $is );
		}
	}
	$GLOBALS['server'] = null;
} );

// lane zoom.
group( 'fresh: larger letters, names, and the spam check that no form uses', static function () {
	$keep  = $GLOBALS['wpdb'];
	$main  = str_repeat( '<p>text</p>', 500 );
	$pages = array(
		'/' => '<html><head><meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no"></head><body><div id="main-content">' . $main . '</div></body></html>',
		'7' => '<html><body><main>' . $main . '</main><form class="et_pb_contact_form"></form>' . ZOOM_ROBOT . '</body></html>',
	);
	$shown = static function ( $url ) {
		return GuardNgin_Tools::get( $url . ( strpos( $url, '?' ) ? '&' : '?' ) . 'guardngin-look=x' )['body'];
	};
	foreach ( array( 'access-help' => 'access', 'robot-off' => 'robot' ) as $id => $what ) {
		$is = static function () use ( $what, $shown ) {
			return ! GuardNgin_Output_Fix::left( $what, $shown( 'access' === $what ? home_url( '/' ) : get_permalink( 7 ) ) );
		};
		foreach ( array( 'never checked' => '', 'remembered as done, but the page still shows it' => '1' ) as $name => $value ) {
			$GLOBALS['wpdb']        = new Zoom_Db();
			$GLOBALS['wpdb']->texts = array( 7 => array( '[et_pb_contact_form]', 'page', 'publish' ) );
			$GLOBALS['options']     = $value ? array( GuardNgin_Output::SWITCHES[ $what ] => '1' ) : array();
			zoom_site( $pages, $value ? 'same' : '' );
			fresh_try( $id, $name, $is );
		}
	}
	$GLOBALS['server'] = null;
	$GLOBALS['wpdb']   = $keep;
} );

group( 'fresh: the privacy page', static function () {
	foreach ( array( 'none is chosen' => '', 'a deleted page is chosen' => '99' ) as $name => $value ) {
		$GLOBALS['options'] = $value ? array( 'wp_page_for_privacy_policy' => $value ) : array();
		proofs_site( 'About us', 'Privacy Policy' );
		fresh_try( 'privacy-page', $name, static function () {
			return '41' === (string) get_option( 'wp_page_for_privacy_policy' );
		} );
	}
	$GLOBALS['wpdb'] = new Fake_Db();
} );
group( 'fresh: standard settings, the backup and the cache plugin', static function () {
	// Their own parts test them on a website that has the plugins, never checked before. Here nothing of it is there: nobody may read that it is done.
	$GLOBALS['options'] = array( 'active_plugins' => array() );
	foreach ( array_keys( GuardNgin_Fixes::all() ) as $id ) {
		if ( preg_match( '~^(?:standard-(?!.*-(?:install|leave)$)|backup-new$)~', $id ) ) {
			fresh_try( $id, 'the plugin is not there', static function () {
				return false;
			} );
		} elseif ( preg_match( '~^(?:standard-.*-(?:install|leave)$|vault-leave$|cache-swap|security-swap|rocket-looked$)~', $id ) ) {
			$GLOBALS['fresh'][ $id ] = true; // It fetches a file (test-standard-install.php), asks the website itself (test-swap.php, test-security-swap.php), or only notes what a person has decided.
		}
	}
} );

// lane names
group( 'fresh: the editor for files, and the public name', static function () {
	$keep = $GLOBALS['wpdb'];
	editor_site();
	fresh_try( 'editor-off', 'never checked', static function () {
		return 'guardngin' === GuardNgin_Editor::state();
	} );
	names_site( array( 1 => array( 'kim88', 'kim88' ) ) );
	fresh_try( 'public-name', 'never checked', static function () {
		return 'kim88' !== $GLOBALS['wpdb']->people[1]->display_name;
	} );
	$GLOBALS['wpdb'] = $keep;
	unset( $GLOBALS['names_meta'] );
	$GLOBALS['server'] = null;
} );

// lane copyright-year
group( 'fresh: the year in the copyright line', static function () {
	year_site( static function ( $db ) {
		fresh_try( 'copyright-year', 'never checked', static function () use ( $db ) {
			return false !== strpos( $db->rows[11]['post_content'], 'Copyright 2027' );
		} );
	} );
} );

// lane maintenance
group( 'fresh: the page for updates', static function () {
	$file                  = GuardNgin_Maintenance::file();
	$GLOBALS['main_site']  = true;
	$GLOBALS['uploads']    = WP_CONTENT_DIR . '/uploads';
	is_file( $file ) && unlink( $file );
	fresh_try( 'update-page', 'never checked', static function () use ( $file ) {
		clearstatcache();
		return is_file( $file );
	} );
	is_file( $file ) && unlink( $file );
	$GLOBALS['main_site'] = null;
} );

// lane memory.
group( 'fresh: memory', static function () {
	$is = static function () {
		return '256M' === raise_has();
	};
	foreach ( array( 'the website follows' => array(), 'it does not' => array( 'deaf' => true ), 'it is locked' => array( 'locked' => true, 'can' => false ) ) as $name => $set ) {
		raise_site( $set );
		$GLOBALS['options'] = array();
		fresh_try( 'more-memory', "$name, never checked", $is );
		raise_site( array( 'has' => '256M' ) + $set );
		$GLOBALS['raise']['has'] = '128M';
		raise_request();
		fresh_try( 'more-memory', "$name, remembered as enough", $is );
	}
	wipe( WPMU_PLUGIN_DIR );
	$GLOBALS['main_site'] = null;
	unset( $GLOBALS['ajax'], $GLOBALS['raise'] );
} );
$GLOBALS['server'] = null;
$GLOBALS['cron']   = array();
unset( $GLOBALS['zone'], $GLOBALS['template'] );
list( $GLOBALS['wpdb'], WPCF7_ContactForm::$all ) = $fresh_keep;

// lane sells
group( 'fresh: can people buy here', static function () {
	foreach ( array( 'sells-yes' => 'shop', 'sells-no' => 'catalog' ) as $id => $want ) {
		foreach ( array( 'never checked' => array( 'woocommerce/woocommerce.php' ), 'no WooCommerce' => array() ) as $name => $on ) {
			$GLOBALS['options'] = array( 'active_plugins' => $on );
			fresh_try( $id, $name, static function () use ( $want ) {
				return GuardNgin_Sells::kind() === $want;
			} );
		}
	}
} );

same( 'fresh: every fix was here', array(), array_keys( array_diff_key( GuardNgin_Fixes::all(), $GLOBALS['fresh'], array( 'known-admin' => 1, /* lane backup: in test-backup-space.php */ 'backup-old-files' => 1 ) + /* lane 155: in test-mailbox.php and test-redirect.php */ array( 'mailbox-space' => 1, 'redirect-okay' => 1 ) + /* lane lost: in test-lost.php */ array( 'image-use' => 1 ) + /* lane log: in test-logs.php */ array( 'close-logs' => 1 ) + /* lane values: in its own test */ array( 'raise-values' => 1 ) + /* lane sender: in test-sender.php */ array( 'sender-own' => 1 ) + /* lane rocket-own: in its own test */ array( 'rocket-combine' => 1, 'rocket-sizes' => 1, 'rocket-phones' => 1 ) + /* lane redirect: in its own test */ array( 'redirect-found' => 1, 'redirect-tidy' => 1, 'redirect-move' => 1 ) + /* lane 170: in test-calm.php, and no check says anything about it */ array( 'suspect' => 1 ) + /* lane 156: in test-goes.php */ array( 'weekly-backup' => 1, 'backup-new' => 1, 'goes-keep-plugins' => 1, 'goes-keep-managers' => 1, 'goes-keep-unneeded' => 1, 'goes-keep-themes' => 1, /* lane security-switch */ 'goes-keep-security' => 1, /* lane cache-only: in test-cache-only.php */ 'goes-keep-caches' => 1 ) ) ) );
