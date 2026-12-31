<?php
/**
 * Files that PHP and OpenSSL left in the folders of WordPress: which ones go, and all that must be refused.
 *
 * @package GuardNgin
 */

if ( ! class_exists( 'ZipArchive' ) ) {
	return;
}
foreach ( array(
	'wp_login_url'       => 'return "https://www.example.com/wp-login.php";',
	'get_posts'          => 'return array();',
	'get_bloginfo'       => 'return "7.0";',
	'get_locale'         => 'return "en_US";',
	'path_is_absolute'   => 'return "" !== (string) $a && "/" === $a[0];',
	'get_core_checksums' => 'return array( "wp-admin/index.php" => md5( "<?php // Official." ) );',
) as $name => $code ) {
	if ( ! function_exists( $name ) ) {
		eval( "function $name( \$a = null, \$b = null ) { $code }" );
	}
}

/** Lines of a log, the last one so many days old. */
function a_log( $days = 30, $more = '' ) {
	return '[' . gmdate( 'd-M-Y H:i:s', time() - (int) ( ( $days + 100 ) * 86400 ) ) . " UTC] PHP Warning:  Old in /home/x/public_html/wp-admin/a.php on line 1\nStack trace:\n#0 {main}\n[" . gmdate( 'd-M-Y H:i:s', time() - (int) ( $days * 86400 ) ) . " UTC] PHP Fatal error:  Uncaught Error: Call to undefined function shop_a() in /home/x/public_html/wp-content/plugins/shop/shop.php:7\n$more";
}

/** Write a file of the website. */
function lay( $name, $text, $days = 30 ) {
	$path = ABSPATH . $name;
	is_dir( dirname( $path ) ) || mkdir( dirname( $path ), 0777, true );
	file_put_contents( $path, $text );
	touch( $path, time() - (int) ( $days * 86400 ) );
	clearstatcache();
}

/**
 * A complete backup of UpdraftPlus.
 *
 * @param array|null $core Entries of the part with WordPress itself: name => content. null = this part is not there.
 * @param int        $days Age.
 * @param int        $zips Into how many zip files.
 */
function backed_up( $core, $days = 3, $zips = 1 ) {
	$dir = WP_CONTENT_DIR . '/updraft';
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	$time = time() - $days * 86400;
	$set  = array( 'db' => 'b-db.gz', 'plugins' => array( 'b-plugins.zip' ), 'themes' => array( 'b-themes.zip' ), 'uploads' => array( 'b-uploads.zip' ), 'others' => array( 'b-others.zip' ) );
	foreach ( $set as $name ) {
		file_put_contents( $dir . '/' . current( (array) $name ), 'x' );
	}
	if ( null !== $core ) {
		$n = 0;
		foreach ( array_chunk( $core + array( 'index.php' => '<?php' ), max( 1, (int) ceil( ( count( $core ) + 1 ) / $zips ) ), true ) as $files ) {
			$file = "b$days-wpcore" . ( $n ? $n + 1 : '' ) . '.zip';
			$zip  = new ZipArchive();
			$zip->open( "$dir/$file", ZipArchive::CREATE | ZipArchive::OVERWRITE );
			foreach ( $files as $name => $text ) {
				$zip->addFromString( $name, $text );
			}
			$zip->close();
			$set['wpcore'][ $n ]                             = $file;
			$set[ 'wpcore' . ( $n ? $n : '' ) . '-size' ] = filesize( "$dir/$file" );
			++$n;
		}
	}
	clearstatcache();
	$GLOBALS['options']['updraft_backup_history'][ $time ] = $set;
}

/** Everything away that these tests made. */
function sweep() {
	foreach ( array( 'wp-admin/.rnd', 'wp-admin/error_log', 'wp-admin/includes/error_log', 'wp-includes/widgets/error_log', 'wp-admin/error_log.php', 'wp-admin/odd.php', 'elsewhere.log', 'error_log' ) as $name ) {
		( is_file( ABSPATH . $name ) || is_link( ABSPATH . $name ) ) && unlink( ABSPATH . $name );
	}
	foreach ( (array) glob( WP_CONTENT_DIR . '/updraft/b*' ) as $f ) {
		unlink( $f );
	}
	clearstatcache();
	$GLOBALS['options'] = array();
	$GLOBALS['answers'] = array();
	$GLOBALS['took']    = 0;
}

/** Look: name => state and reason. */
function state( $name ) {
	$r = GuardNgin_Leftovers::look( $name );
	return trim( $r['is'] . ' ' . $r['why'] );
}

/** The points: id => status, title and detail. */
function left_points( $keep = false ) {
	$job = new GuardNgin_Job();
	for ( $n = 0; $n < 500; $n++ ) {
		$out = GuardNgin_Check_Housekeeping::known_files( $job );
		if ( null !== $out ) {
			$GLOBALS['pieces'] = $n + 1;
			$keep && update_option( 'guardngin_results', array( 'housekeeping' => array( 'time' => time(), 'seconds' => 1, 'items' => $out ) ) );
			$list = array();
			foreach ( $out as $i ) {
				$list[ $i['id'] ] = $i['status'] . ' ' . $i['title'] . ' | ' . $i['detail'];
			}
			return $list;
		}
	}
	return array( 'never ends' );
}

/** Do the fix to its end. */
function sweep_up() {
	$n = 0;
	do {
		$at                     = $GLOBALS['slept'];
		$r                      = GuardNgin_Fixes::apply( 'known-files', 'automatic' );
		$GLOBALS['requests'][ $n ] = $GLOBALS['slept'] - $at;
	} while ( ! empty( $r['half'] ) && ++$n < 40 );
	return $r;
}

/** One group with a website that answers. $answers = path => codes, one after the other, the last one stays. */
function leftover_group( $name, $run ) {
	group( $name, static function () use ( $run ) {
		$GLOBALS['requests'] = array();
		sweep();
		foreach ( array( 'wp-admin/includes', 'wp-includes/widgets' ) as $dir ) {
			is_dir( ABSPATH . $dir ) || mkdir( ABSPATH . $dir, 0777, true );
		}
		$load = is_file( ABSPATH . 'wp-load.php' );
		$load || file_put_contents( ABSPATH . 'wp-load.php', '<?php' );
		house( array( 'plugins/hello/hello.php' => '<?php // Nothing.' ), array() );
		$GLOBALS['server'] = static function ( $url ) {
			$GLOBALS['slept'] += $GLOBALS['took'];
			$path = parse_url( $url, PHP_URL_PATH );
			$all  = isset( $GLOBALS['answers'][ $path ] ) ? $GLOBALS['answers'][ $path ] : array( 200 );
			$code = $all[0];
			if ( count( $all ) > 1 ) {
				array_shift( $GLOBALS['answers'][ $path ] );
			}
			return array( 'code' => $code, 'headers' => array(), 'body' => '<html><head><title>Example</title></head></html>' );
		};
		try {
			$run();
		} finally {
			$GLOBALS['server'] = null;
			sweep();
			$load || unlink( ABSPATH . 'wp-load.php' );
		}
	} );
}

leftover_group( 'leftovers: what a file is', static function () {
	$log = 'wp-admin/error_log';
	same( 'kind', array( 'log', 'log', 'log', 'random', '', '', '', '', '', '', '', '' ), array_map( array( 'GuardNgin_Leftovers', 'kind' ), array( $log, 'wp-includes/error_log', 'wp-includes/widgets/error_log', 'wp-admin/.rnd', 'error_log', 'wp-admin/error_log.php', 'wp-admin/my_error_log', 'wp-includes/.rnd', 'wp-content/error_log', "wp-admin/error_log\n", 'wp-admin/error_log/x', 'wp-admin/.rnd2' ) ) );
	lay( $log, a_log() );
	$r = GuardNgin_Leftovers::look( $log );
	same( 'good log', array( 'good', strlen( a_log() ), hash( 'sha256', file_get_contents( ABSPATH . $log ) ) ), array( $r['is'], $r['size'], $r['sum'] ) );
	$rnd = str_repeat( "\x01\xfe", 512 );
	lay( 'wp-admin/.rnd', $rnd );
	same( 'good random', 'good', state( 'wp-admin/.rnd' ) );
	foreach ( array( 1023, 1025, 5120, 0 ) as $size ) {
		lay( 'wp-admin/.rnd', str_repeat( 'x', $size ) );
		same( "random of $size", 'odd has not the size of a file of OpenSSL', state( 'wp-admin/.rnd' ) );
	}
	lay( 'wp-admin/.rnd', substr( '<?php eval( $a );' . $rnd, 0, 1024 ) );
	same( 'random with code', 'odd has PHP code in it', state( 'wp-admin/.rnd' ) );

	foreach ( array( '<?php echo 1;', '<?= 1', "<? echo 1;", '<?PHP x', '<script language="php">' ) as $code ) {
		lay( $log, a_log( 30, $code ) );
		same( "log with $code", 'odd has PHP code in it', state( $log ) );
	}
	// Across the border of two pieces.
	$long = a_log( 130 ) . '[';
	lay( $log, $long . str_repeat( 'x', MB_IN_BYTES - strlen( $long ) - 3 ) . '<?php' . "\n" . a_log() );
	same( 'log with code between two pieces', 'odd has PHP code in it', state( $log ) );
	lay( $log, a_log( 130 ) . str_repeat( "#1 a long line\n", 90000 ) . a_log() );
	same( 'long log', 'good', state( $log ) );
	lay( $log, "hello\n" . a_log() );
	same( 'another first line', 'odd does not begin like a log of PHP', state( $log ) );
	lay( $log, '' );
	same( 'empty', 'odd does not begin like a log of PHP', state( $log ) );
	lay( $log, a_log( 130 ) . str_repeat( 'x', 70000 ) );
	same( 'other lines at the end', 'odd its last lines are not those of a log of PHP', state( $log ) );
	lay( $log, a_log( 0.01 ), 30 );
	same( 'a line of today, although the file looks old', 0, strpos( state( $log ), 'grows last line ' ) );
	lay( $log, a_log( 30 ), 0.5 );
	same( 'written today, although its lines are old', 0, strpos( state( $log ), 'grows last line ' ) );
	lay( $log, a_log( 3 ), 3 );
	same( 'three days', 0, strpos( state( $log ), 'new last line ' ) );
	lay( $log, a_log( 8 ), 8 );
	same( 'eight days', 'good', state( $log ) );
	lay( $log, str_replace( ' UTC]', ' Asia/Kuala_Lumpur]', a_log( 9 ) ), 9 );
	same( 'another time zone', 'good', state( $log ) );

	unlink( ABSPATH . $log );
	lay( 'elsewhere.log', a_log() );
	symlink( ABSPATH . 'elsewhere.log', ABSPATH . $log );
	same( 'a link', 'odd a link, or not a file', state( $log ) );
	unlink( ABSPATH . $log );
	symlink( ABSPATH . 'nowhere', ABSPATH . $log );
	same( 'a link to nothing', array( 'odd a link, or not a file', array( $log ) ), array( state( $log ), array_values( array_diff( GuardNgin_Leftovers::find(), array( 'wp-admin/.rnd' ) ) ) ) );
	unlink( ABSPATH . $log );
	link( ABSPATH . 'elsewhere.log', ABSPATH . $log );
	clearstatcache();
	same( 'a second name', 'odd has a second name', state( $log ) );
	unlink( ABSPATH . $log );
	same( 'gone', 'odd not there any more', state( $log ) );
	same( 'a folder behind a link', 'odd a link, or not a file', call_user_func( static function () {
		lay( 'elsewhere/error_log', a_log() );
		symlink( ABSPATH . 'elsewhere', ABSPATH . 'wp-admin/linked' );
		$r = state( 'wp-admin/linked/error_log' );
		$f = in_array( 'wp-admin/linked/error_log', GuardNgin_Leftovers::find(), true );
		unlink( ABSPATH . 'wp-admin/linked' );
		wipe( ABSPATH . 'elsewhere' );
		return $f ? 'found' : $r;
	} ) );
	lay( $log, a_log() );
	$ini = ini_get( 'error_log' );
	ini_set( 'error_log', ABSPATH . $log );
	same( 'the log in use', 0, strpos( state( $log ), 'used ' ) );
	ini_set( 'error_log', (string) $ini );
	same( 'the big log in the public folder is not one of them', array(), call_user_func( static function () {
		lay( 'error_log', a_log() );
		return array_values( array_diff( GuardNgin_Leftovers::find(), array( 'wp-admin/error_log', 'wp-admin/.rnd' ) ) );
	} ) );
} );

leftover_group( 'leftovers: the backup', static function () {
	$log  = 'wp-admin/error_log';
	$text = a_log();
	lay( $log, $text );
	$one = static function () {
		$all = left_points();
		return key( $all ) . ' ' . current( $all );
	};
	same( 'no backup', 1, preg_match( '~^house-files-backup ask .*: 1 \| wp-admin/error_log\. There is no complete backup yet~', $one() ) );
	backed_up( null );
	same( 'backup without WordPress', 1, preg_match( '~^house-files-backup ask .*has no files of WordPress itself~', $one() ) );
	sweep();
	lay( $log, $text );
	backed_up( array( 'wp-admin/index.php' => 'x' ) );
	same( 'not in the backup', 1, preg_match( '~^house-files-backup ask .*does not hold the same file~', $one() ) );
	backed_up( array( $log => $text . 'x' ) );
	same( 'another size', 1, preg_match( '~^house-files-backup ask .*does not hold the same file~', $one() ) );
	backed_up( array( $log => strrev( $text ) ) );
	same( 'same size, other bytes', 1, preg_match( '~^house-files-backup ask .*does not hold the same file~', $one() ) );
	lay( $log, $text, 10 );
	backed_up( array( $log => strrev( $text ) ), 12 );
	unset( $GLOBALS['options']['updraft_backup_history'][ max( array_keys( $GLOBALS['options']['updraft_backup_history'] ) ) ] );
	same( 'changed after the backup', 1, preg_match( '~^house-files-wait info .*error_log \(waits for the next complete backup\)~', $one() ) );
	backed_up( array( 'a' => 'b', 'c' => 'd', $log => $text ), 3, 3 );
	same( 'in the second of several zip files', 1, preg_match( '~^house-files fix Files that PHP or OpenSSL left behind: 1 \| wp-admin/error_log\. ~', $one() ) );
	same( 'kept for the fix', array( $log => hash( 'sha256', $text ) ), get_option( 'guardngin_leftovers' )['files'] );
	// A newer complete backup counts, also when it is worse.
	backed_up( null, 1 );
	same( 'only the newest counts', 0, strpos( $one(), 'house-files-backup' ) );
	same( 'nothing kept any more', false, get_option( 'guardngin_leftovers' ) );
	sweep();
	lay( $log, $text );
	backed_up( array( $log => $text ) );
	unlink( glob( WP_CONTENT_DIR . '/updraft/*wpcore.zip' )[0] );
	foreach ( $GLOBALS['options']['updraft_backup_history'] as &$set ) {
		$set['service'] = array( 'googledrive' );
	}
	unset( $set );
	same( 'only in the remote storage', 1, preg_match( '~^house-files-backup ask .*not whole on the server any more~', $one() ) );
	sweep();
	lay( $log, $text );
	backed_up( array( $log => $text ) );
	$zip = glob( WP_CONTENT_DIR . '/updraft/*wpcore.zip' )[0];
	file_put_contents( $zip, 'x', FILE_APPEND );
	clearstatcache();
	same( 'not the size that UpdraftPlus wrote down', 1, preg_match( '~^house-files-backup ask .*not whole on the server~', $one() ) );
	backed_up( array( $log => $text ) );
	file_put_contents( $zip, str_repeat( 'x', filesize( $zip ) ) );
	same( 'broken zip', 0, strpos( $one(), 'house-files-backup' ) );
} );

leftover_group( 'leftovers: who names .rnd', static function () {
	$rnd = str_repeat( "\x01\xfe", 512 );
	lay( 'wp-admin/.rnd', $rnd );
	backed_up( array( 'wp-admin/.rnd' => $rnd ) );
	same( 'nobody', array( 'house-files' ), array_keys( left_points() ) );
	house( array( 'plugins/crypt/a.php' => '<?php $f = getenv( "HOME" ) . "/.rnd";' ), array() );
	$say = left_points();
	same( 'a plugin', array( array( 'house-files-wait' ), 1 ), array( array_keys( $say ), preg_match( '~\.rnd \(a PHP file here names it\)~', $say['house-files-wait'] ) ) );
	house( array( 'plugins/crypt/a.php' => '<?php $a = "x.rnd2"; $brnd = 1;' ), array() );
	same( 'another word', array( 'house-files' ), array_keys( left_points() ) );
	lay( 'wp-admin/odd.php', "<?php // '.rnd'" );
	same( 'WordPress itself', array( 'house-files-wait' ), array_keys( left_points() ) );
	unlink( ABSPATH . 'wp-admin/odd.php' );
	mkdir( ABSPATH . 'elsewhere' );
	symlink( ABSPATH . 'elsewhere', WP_PLUGIN_DIR . '/linked' );
	$say = left_points();
	same( 'not all was read', array( array( 'house-files-wait' ), 1 ), array( array_keys( $say ), preg_match( '~\.rnd \(not all PHP files could be read~', $say['house-files-wait'] ) ) );
	unlink( WP_PLUGIN_DIR . '/linked' );
	rmdir( ABSPATH . 'elsewhere' );
	lay( 'wp-admin/error_log', a_log() );
	lay( 'wp-admin/includes/error_log', a_log( 0.01 ), 0 );
	GuardNgin_Job::clock( 0 );
	$first = GuardNgin_Check_Housekeeping::known_files( new GuardNgin_Job() );
	$say   = left_points();
	GuardNgin_Job::clock( null );
	same( 'in pieces', array( null, true, array( 'house-files', 'house-files-log', 'house-files-backup' ) ), array( $first, $GLOBALS['pieces'] > 3, array_keys( $say ) ) );
	same( 'a log that grows says its last error, without the path', 1, preg_match( '~^ask PHP writes errors into the folders of WordPress: 1 \| wp-admin/includes/error_log\. The last one: Uncaught Error: Call to undefined function shop_a\(\) in wp-content/plugins/shop/shop\.php:7\. Update ~', $say['house-files-log'] ) );
} );

leftover_group( 'leftovers: they go', static function () {
	$log  = 'wp-admin/error_log';
	$deep = 'wp-includes/widgets/error_log';
	$rnd  = str_repeat( "\x01\xfe", 512 );
	$all  = array( $log => a_log(), $deep => a_log( 40 ), 'wp-admin/.rnd' => $rnd );
	$make = static function () use ( $all ) {
		sweep();
		foreach ( $all as $name => $text ) {
			lay( $name, $text );
		}
		lay( 'wp-admin/includes/error_log', a_log( 30, '<?php' ) );
		lay( 'wp-admin/error_log.php', '<?php' );
		lay( 'error_log', a_log() );
		backed_up( $all + array( 'wp-admin/includes/error_log' => a_log( 30, '<?php' ), 'wp-admin/error_log.php' => '<?php', 'error_log' => a_log() ) );
		left_points( true );
	};
	$there = static function () use ( $all ) {
		clearstatcache();
		return array_values( array_filter( array_keys( $all ), static function ( $n ) {
			return is_file( ABSPATH . $n );
		} ) );
	};
	$make();
	same( 'the round does it', array( 'housekeeping' ), GuardNgin_Fixes::next() );
	$log_line = GuardNgin_Fixes::log()[0];
	same( 'they are gone, the others stay', array( array(), true, true, true ), array( $there(), is_file( ABSPATH . 'wp-admin/includes/error_log' ), is_file( ABSPATH . 'wp-admin/error_log.php' ), is_file( ABSPATH . 'error_log' ) ) );
	same( 'History', array( true, 1, 1 ), array( $log_line['ok'], preg_match( '~^Deleted 3: .*wp-admin/error_log \(log of PHP errors, [\d,]+ bytes, of \d{4}-\d\d-\d\d, in the backup b3-wpcore\.zip\)~', $log_line['message'] ), preg_match( '~\.rnd \(random data of OpenSSL, 1,024 bytes, .* The website answers as before\.$~', $log_line['message'] ) ) );
	$events = array_filter( get_option( 'guardngin_events' ), static function ( $e ) {
		return 'A leftover file was deleted' === $e['title'];
	} );
	same( 'one event for each file, none of them is an alarm', array( 3, array( 'info' ) ), array( count( $events ), array_values( array_unique( array_column( $events, 'status' ) ) ) ) );
	same( 'nothing left for the next check', array(), left_points() );

	foreach ( array( 3, 5, 8 ) as $slow ) {
		$make();
		$GLOBALS['took'] = $slow;
		$GLOBALS['requests'] = array();
		$r = sweep_up();
		same( "slow, $slow s", array( true, array(), true ), array( $r['ok'], $there(), max( $GLOBALS['requests'] ) <= 18.5 ) );
	}
	$make();
	$GLOBALS['took'] = 10;
	$r = sweep_up();
	same( 'too slow', array( false, 3, 1 ), array( $r['ok'], count( $there() ), preg_match( '~only up to 8 seconds~', $r['message'] ) ) );

	$make();
	$GLOBALS['answers'] = array( '/' => array( 503 ) );
	$r = sweep_up();
	same( 'the website does not answer before', array( false, 3, 1 ), array( $r['ok'], count( $there() ), preg_match( '~nothing was deleted~', $r['message'] ) ) );
	foreach ( array( '/', '/wp-login.php' ) as $path ) {
		$make();
		$GLOBALS['answers'] = array( $path => array( 200, 500 ) );
		$r = sweep_up();
		same( "$path is broken afterwards", array( false, array_keys( $all ), 1, true ), array( $r['ok'], $there(), preg_match( '~does not answer as before\. GuardNgin put 3 of 3 files back~', $r['message'] ), array_map( static function ( $n ) {
			return file_get_contents( ABSPATH . $n );
		}, array_keys( $all ) ) === array_values( $all ) && filemtime( ABSPATH . $log ) < time() - 29 * 86400 ) );
	}

	// What happens between the check and the deletion.
	$make();
	lay( $log, a_log( 0.001 ), 0 );
	unlink( ABSPATH . $deep );
	$r = sweep_up();
	same( 'a new line since the check', array( true, array( $log ), 1 ), array( $r['ok'], $there(), preg_match( '~Not deleted: wp-admin/error_log \(last line [^)]+\), wp-includes/widgets/error_log \(not there any more\)\.~', $r['message'] ) ) );
	$make();
	lay( $log, a_log( 31 ) );
	backed_up( array( $log => a_log( 31 ) ) + $all );
	$r = sweep_up();
	same( 'another content since the check', array( array( $log ), 1 ), array( $there(), preg_match( '~error_log \(changed since the check\)~', $r['message'] ) ) );
	$make();
	backed_up( null, 1 );
	$r = sweep_up();
	same( 'a new backup without them', array( false, 3, 1 ), array( $r['ok'], count( $there() ), preg_match( '~^Nothing was deleted\. Not deleted: .*not in the newest complete backup~', $r['message'] ) ) );
	$make();
	$GLOBALS['options']['guardngin_leftovers']['time'] -= 3 * 86400;
	$r = sweep_up();
	same( 'an old check', array( false, 3 ), array( $r['ok'], count( $there() ) ) );
	$make();
	$GLOBALS['options']['guardngin_leftovers']['files'] = array( 'wp-admin/error_log.php' => hash( 'sha256', '<?php' ), 'error_log' => hash( 'sha256', a_log() ), '../x' => 'x' );
	$r = sweep_up();
	same( 'other names are never deleted', array( false, true, true ), array( $r['ok'], is_file( ABSPATH . 'wp-admin/error_log.php' ), is_file( ABSPATH . 'error_log' ) ) );
	if ( function_exists( 'posix_geteuid' ) && posix_geteuid() ) {
		$make();
		chmod( ABSPATH . 'wp-admin', 0555 );
		$r = sweep_up();
		chmod( ABSPATH . 'wp-admin', 0755 );
		same( 'the server does not allow it', array( array( $log, 'wp-admin/.rnd' ), 1 ), array( $there(), preg_match( '~error_log \(the server did not allow it\)~', $r['message'] ) ) );
	}
	// The timer never comes back.
	$make();
	$GLOBALS['took'] = 8;
	GuardNgin_Fixes::apply( 'known-files', 'automatic' );
	same( 'the text when the timer does not go on', 1, preg_match( '~did not come in time\. History shows each file~', GuardNgin_Fixes::off( 'known-files' )['message'] ) );
} );

leftover_group( 'leftovers: the point of the files of WordPress', static function () {
	lay( 'wp-admin/index.php', '<?php // Official.' );
	lay( 'wp-admin/error_log', a_log() );
	lay( 'wp-admin/includes/error_log', a_log( 30, '<?php' ) );
	lay( 'wp-includes/widgets/error_log', a_log( 0.01 ), 0 );
	lay( 'wp-admin/.rnd', str_repeat( 'x', 5120 ) );
	lay( 'wp-admin/odd.php', '<?php' );
	$had = is_file( ABSPATH . 'wp-admin/includes/update.php' );
	$had || lay( 'wp-admin/includes/update.php', '<?php' );
	$job = new GuardNgin_Job();
	do {
		$out = GuardNgin_Check_Files::core( $job );
	} while ( null === $out );
	$say = '';
	foreach ( $out as $i ) {
		$say .= 'files-core-extra' === $i['id'] ? $i['detail'] : '';
	}
	same( 'odd ones stay there, with the reason', array( 1, 1, 1, 0, 0 ), array( substr_count( $say, 'wp-admin/includes/error_log (has PHP code in it)' ), substr_count( $say, 'wp-admin/.rnd (has not the size of a file of OpenSSL)' ), substr_count( $say, 'wp-admin/odd.php' ), substr_count( $say, 'wp-admin/error_log' ), substr_count( $say, 'widgets/error_log' ) ) );
	unlink( ABSPATH . 'wp-admin/index.php' );
	$had || unlink( ABSPATH . 'wp-admin/includes/update.php' );
} );
