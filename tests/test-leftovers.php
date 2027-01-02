<?php
/**
 * Files that PHP and OpenSSL left in the folders of WordPress: which ones go, and all that must be refused.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'house' ) as $gn_file ) {
	require_once $gn_file;
}

if ( ! class_exists( 'ZipArchive' ) ) {
	return;
}
foreach ( array(
	'wp_login_url'       => 'return "https://www.example.com/wp-login.php";',
	'get_posts'          => 'return array();',
	'get_bloginfo'       => 'return "7.0";',
	'get_locale'         => 'return "en_US";',
	'path_is_absolute'   => 'return "" !== (string) $a && "/" === $a[0];',
	'get_core_checksums' => 'return isset( $GLOBALS["sums"] ) ? $GLOBALS["sums"] : array( "wp-admin/index.php" => md5( "<?php // Official." ) );', // Other parts have a list of their own.
) as $name => $code ) {
	if ( ! function_exists( $name ) ) {
		eval( "function $name( \$a = null, \$b = null ) { $code }" );
	}
}

/** The database says how large a question can be. */
class Left_Db extends House_Db {
	public $packet = '16777216';
	public function get_var( $q ) {
		return 'SELECT @@max_allowed_packet' === $q ? $this->packet : parent::get_var( $q );
	}
}

/** A cache of WordPress that calls somebody when an entry is forgotten: something happens in the middle of the work. */
class Left_Cache extends ArrayObject {
	public $on = array();
	#[\ReturnTypeWillChange]
	public function offsetUnset( $k ) {
		if ( isset( $this->on[ $k ] ) ) {
			$do = $this->on[ $k ];
			unset( $this->on[ $k ] );
			$do();
		}
		$this->offsetExists( $k ) && parent::offsetUnset( $k );
	}
}

/** A log that GuardNgin does not know, so it stays. */
const DECOY = 'wp-content/plugins/hello/error_log';

/** Lines of a log, the last one so many days old. The same text each time, also when a second has passed. */
function a_log( $days = 30, $more = '' ) {
	static $now = 0;
	$now = $now ? $now : time();
	return '[' . gmdate( 'd-M-Y H:i:s', $now - (int) ( ( $days + 100 ) * 86400 ) ) . " UTC] PHP Warning:  Old in /home/x/public_html/wp-admin/a.php on line 1\nStack trace:\n#0 {main}\n[" . gmdate( 'd-M-Y H:i:s', $now - (int) ( $days * 86400 ) ) . " UTC] PHP Fatal error:  Uncaught Error: Call to undefined function shop_a() in /home/x/public_html/wp-content/plugins/shop/shop.php:7\n$more";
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
	foreach ( array( 'wp-admin/.rnd', 'wp-admin/error_log', 'wp-admin/includes/error_log', 'wp-includes/widgets/error_log', 'wp-admin/error_log.php', 'wp-admin/odd.php', 'elsewhere.log', 'error_log', 'wp-content/debug.log', 'wp-content/error_log', DECOY ) as $name ) {
		( is_file( ABSPATH . $name ) || is_link( ABSPATH . $name ) ) && unlink( ABSPATH . $name );
	}
	foreach ( (array) glob( WP_CONTENT_DIR . '/updraft/b*' ) as $f ) {
		unlink( $f );
	}
	clearstatcache();
	$GLOBALS['options'] = array();
	$GLOBALS['answers'] = array();
	$GLOBALS['bodies']  = array();
	$GLOBALS['took']    = 0;
}

/** Look: name => state and reason. */
function state( $name ) {
	$r = GuardNgin_Leftovers::look( $name );
	return trim( $r['is'] . ' ' . $r['why'] );
}

/** Items as id => status, title and detail. */
function left_words( $items ) {
	$list = array();
	foreach ( $items as $i ) {
		$list[ $i['id'] ] = $i['status'] . ' ' . $i['title'] . ' | ' . $i['detail'];
	}
	return $list;
}

/** What the check of the errors says about this log alone, without the days that it remembers from the log before. */
function left_errors() {
	unset( $GLOBALS['options'][ GuardNgin_Over::OPTION ] );
	return left_words( GuardNgin_Check_Errors::logs() );
}

/** The points: id => status, title and detail. */
function left_points( $keep = false ) {
	$job = new GuardNgin_Job();
	for ( $n = 0; $n < 500; $n++ ) {
		$out = GuardNgin_Check_Housekeeping::known_files( $job );
		if ( null !== $out ) {
			$GLOBALS['pieces'] = $n + 1;
			$keep && update_option( 'guardngin_results', array( 'housekeeping' => array( 'time' => time(), 'seconds' => 1, 'items' => $out ) ) );
			return left_words( $out );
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
		$db                  = $GLOBALS['wpdb'];
		sweep();
		foreach ( array( 'wp-admin/includes', 'wp-includes/widgets' ) as $dir ) {
			is_dir( ABSPATH . $dir ) || mkdir( ABSPATH . $dir, 0777, true );
		}
		$load = is_file( ABSPATH . 'wp-load.php' );
		$load || file_put_contents( ABSPATH . 'wp-load.php', '<?php' );
		house( array( 'plugins/hello/hello.php' => '<?php // Nothing.' ), array() );
		$GLOBALS['wpdb']   = new Left_Db();
		$GLOBALS['server'] = static function ( $url ) {
			$GLOBALS['slept'] += $GLOBALS['took'];
			$path = parse_url( $url, PHP_URL_PATH );
			$all  = isset( $GLOBALS['answers'][ $path ] ) ? $GLOBALS['answers'][ $path ] : array( 200 );
			$code = $all[0];
			if ( count( $all ) > 1 ) {
				array_shift( $GLOBALS['answers'][ $path ] );
			}
			if ( isset( $GLOBALS['bodies'][ $path ] ) ) {
				return array( 'code' => $code, 'headers' => array(), 'body' => $GLOBALS['bodies'][ $path ] );
			}
			return array( 'code' => $code, 'headers' => array(), 'body' => '<html><head><title>Example</title></head></html>' );
		};
		try {
			$run();
		} finally {
			$GLOBALS['wpdb'] = $db;
			$GLOBALS['server'] = null;
			sweep();
			$load || unlink( ABSPATH . 'wp-load.php' );
		}
	} );
}

leftover_group( 'leftovers: what a file is', static function () {
	$log = 'wp-admin/error_log';
	same( 'kind', array( 'log', 'log', 'log', 'random', 'log', '', '', '', 'log', '', '', '', 'log', '', '' ), array_map( array( 'GuardNgin_Leftovers', 'kind' ), array( $log, 'wp-includes/error_log', 'wp-includes/widgets/error_log', 'wp-admin/.rnd', 'error_log', 'wp-admin/error_log.php', 'wp-admin/my_error_log', 'wp-includes/.rnd', 'wp-content/error_log', "wp-admin/error_log\n", 'wp-admin/error_log/x', 'wp-admin/.rnd2', 'wp-content/debug.log', 'debug.log', 'wp-content/plugins/hello/error_log' ) ) );
	lay( $log, a_log() );
	$r = GuardNgin_Leftovers::look( $log );
	same( 'good log', array( 'good', strlen( a_log() ), hash( 'sha256', file_get_contents( ABSPATH . $log ) ) ), array( $r['is'], $r['size'], $r['sum'] ) );
	$rnd = str_repeat( "\x01\xfe", 512 );
	lay( 'wp-admin/.rnd', $rnd );
	same( 'good random', 'good', state( 'wp-admin/.rnd' ) );
	foreach ( array( 1023, 1025, 5120, 0 ) as $size ) {
		lay( 'wp-admin/.rnd', str_repeat( 'x', $size ) );
		same( "random of $size", 'unsure has not the size of a file of OpenSSL', state( 'wp-admin/.rnd' ) );
	}
	lay( 'wp-admin/.rnd', substr( '<?php eval( $a );' . $rnd, 0, 1024 ) );
	same( 'random with code', 'odd has PHP code in it', state( 'wp-admin/.rnd' ) );

	foreach ( array( '<?php echo 1;', '<?= 1', "<? echo 1;", '<?PHP x', '<script language="php">', '<?eval($_REQUEST[1]);?>', '<?$a();', '<?/**/x();', '<?XML(1);', '<?xml;x();', '<?xml /**/;x();', '<?' ) as $code ) {
		lay( $log, a_log( 30, $code ) );
		same( "log with $code", 'odd has PHP code in it', state( $log ) );
	}
	// XML in a message of a plugin: PHP never runs it, and it is no reason to be alarmed.
	lay( $log, a_log( 30, '<?xml version="1.0"?><a/>' ) );
	same( 'log with XML', 'unsure has XML or a script in it', state( $log ) );
	lay( $log, a_log( 130 ) . "<script src=x\n" . a_log() );
	same( 'log with a script, and the word PHP in a later line', 'unsure has XML or a script in it', state( $log ) );
	lay( $log, a_log( 30, "<?xml version=\"1.0\"?><a/>\n<?x();" ) );
	same( 'log with XML and code', 'odd has PHP code in it', state( $log ) );
	lay( 'wp-admin/.rnd', substr( "\x01<?eval(\$_GET[1]);" . $rnd, 0, 1024 ) );
	same( 'random with short code', 'odd has PHP code in it', state( 'wp-admin/.rnd' ) );
	lay( 'wp-admin/.rnd', substr( "\x01<?" . $rnd, 0, 1024 ) );
	same( 'random with two unlucky characters', 'unsure has the characters <? in it', state( 'wp-admin/.rnd' ) );
	// PHP gives up a search: not known, and nobody says that there is code.
	lay( $log, a_log( 130 ) . '<script ' . str_repeat( 'p ', 5000 ) . ">\n" . a_log() );
	same( 'searched', 'good', state( $log ) );
	$ask = static function () {
		// In a PHP of its own: this one has the patterns ready already, and does not look at these settings any more.
		$code = 'define( "ABSPATH", ' . var_export( ABSPATH, true ) . ' ); foreach ( array( "KB" => 1024, "MB" => 1048576, "DAY" => 86400 ) as $k => $v ) { define( $k . ( "DAY" === $k ? "_IN_SECONDS" : "_IN_BYTES" ), $v ); } require ' . var_export( GUARDNGIN_DIR . 'includes/class-guardngin-leftovers.php', true ) . '; echo implode( " ", array_slice( GuardNgin_Leftovers::look( "wp-admin/error_log" ), 0, 2 ) );';
		return shell_exec( escapeshellarg( PHP_BINARY ) . ' -n -d pcre.jit=0 -d pcre.backtrack_limit=5000 -r ' . escapeshellarg( $code ) . ' 2>&1' );
	};
	$say = $ask();
	lay( $log, a_log( 130 ) . '<script ' . str_repeat( 'p ', 5000 ) . ">\n\x00" . a_log() );
	same( 'not searched to its end', array( 'unsure PHP could not search all of it', 'odd has bytes in it that are no text' ), array( $say, $ask() ) );

	// Another owner. A test can make one only as root, or with a wp-load.php that is of root.
	lay( $log, a_log() );
	$load = file_get_contents( ABSPATH . 'wp-load.php' );
	if ( function_exists( 'posix_geteuid' ) && ! posix_geteuid() ) {
		chown( ABSPATH . $log, 1 );
	} else {
		unlink( ABSPATH . 'wp-load.php' );
		symlink( '/etc/hosts', ABSPATH . 'wp-load.php' );
	}
	same( 'another owner', 'odd has another owner than WordPress', state( $log ) );
	unlink( ABSPATH . 'wp-load.php' );
	file_put_contents( ABSPATH . 'wp-load.php', $load );
	unlink( ABSPATH . $log );
	// Across the border of two pieces.
	$long = a_log( 130 ) . '[';
	$fill = static function ( $n ) {
		return substr( str_repeat( 'some words ', (int) ceil( $n / 11 ) ), 0, $n );
	};
	lay( $log, $long . $fill( MB_IN_BYTES - strlen( $long ) - 3 ) . '<?php' . "\n" . a_log() );
	same( 'log with code between two pieces', 'odd has PHP code in it', state( $log ) );
	lay( $log, a_log( 130 ) . str_repeat( "#1 a long line\n", 90000 ) . a_log() );
	same( 'long log', 'good', state( $log ) );
	lay( $log, "hello\n" . a_log() );
	same( 'another first line', 'unsure does not begin like a log of PHP', state( $log ) );
	lay( $log, '' );
	same( 'empty', 'unsure does not begin like a log of PHP', state( $log ) );
	lay( $log, a_log( 130 ) . $fill( 70000 ) );
	same( 'other lines at the end', 'unsure its last lines are not those of a log of PHP', state( $log ) );
	lay( $log, a_log( 0.01 ), 30 );
	same( 'a line of today, although the file looks old', 0, strpos( state( $log ), 'grows last line ' ) );
	lay( $log, a_log( 30 ), 0.5 );
	same( 'written today, although its lines are old', 0, strpos( state( $log ), 'grows last line ' ) );
	lay( $log, a_log( 3 ), 3 );
	same( 'three days', 0, strpos( state( $log ), 'new last line ' ) );
	lay( $log, a_log( 29 ), 29 );
	same( '29 days', 0, strpos( state( $log ), 'new last line ' ) );
	lay( $log, a_log( 31 ), 31 );
	same( '31 days', 'good', state( $log ) );
	lay( $log, str_replace( ' UTC]', ' Asia/Kuala_Lumpur]', a_log( 32 ) ), 32 );
	same( 'another time zone', 'good', state( $log ) );

	unlink( ABSPATH . $log );
	lay( 'elsewhere.log', a_log() );
	symlink( ABSPATH . 'elsewhere.log', ABSPATH . $log );
	same( 'a link', 'odd is a link, or not a file', state( $log ) );
	unlink( ABSPATH . $log );
	symlink( ABSPATH . 'nowhere', ABSPATH . $log );
	same( 'a link to nothing', array( 'odd is a link, or not a file', array( $log ) ), array( state( $log ), array_values( array_diff( GuardNgin_Leftovers::find(), array( 'wp-admin/.rnd' ) ) ) ) );
	unlink( ABSPATH . $log );
	link( ABSPATH . 'elsewhere.log', ABSPATH . $log );
	clearstatcache();
	same( 'a second name', 'odd has a second name', state( $log ) );
	unlink( ABSPATH . $log );
	same( 'gone', 'none not there any more', state( $log ) );
	same( 'a folder behind a link', 'odd is a link, or not a file', call_user_func( static function () {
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
	$code = 'define( "ABSPATH", ' . var_export( ABSPATH, true ) . ' ); foreach ( array( "KB" => 1024, "MB" => 1048576, "DAY" => 86400 ) as $k => $v ) { define( $k . ( "DAY" === $k ? "_IN_SECONDS" : "_IN_BYTES" ), $v ); } require ' . var_export( GUARDNGIN_DIR . 'includes/class-guardngin-leftovers.php', true ) . '; echo implode( " ", array_slice( GuardNgin_Leftovers::look( "wp-admin/error_log" ), 0, 2 ) );';
	same( 'PHP does not say where its log is', 'used PHP of this server does not say where its log is', shell_exec( escapeshellarg( PHP_BINARY ) . ' -n -d disable_functions=ini_get -r ' . escapeshellarg( $code ) . ' 2>&1' ) );
	same( 'a log of a plugin in its own folder is not one of them', array(), call_user_func( static function () {
		lay( DECOY, a_log() );
		return array_values( array_diff( GuardNgin_Leftovers::find(), array( 'wp-admin/error_log', 'wp-admin/.rnd' ) ) );
	} ) );
} );

leftover_group( 'leftovers: the backup, for a file that cannot have a copy', static function () {
	$GLOBALS['wpdb']->packet = '65536';
	$log  = 'wp-admin/error_log';
	$text = a_log();
	lay( $log, $text );
	$one = static function () {
		$all = left_points();
		return key( $all ) . ' ' . current( $all );
	};
	same( 'no backup', 1, preg_match( '~^house-files-backup ask .*: 1 \| wp-admin/error_log\. GuardNgin cannot keep a copy .* complete backup\. There is none yet~', $one() ) );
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
	lay( $log, $text, 31 );
	backed_up( array( $log => strrev( $text ) ), 33 );
	ksort( $GLOBALS['options']['updraft_backup_history'] );
	$GLOBALS['options']['updraft_backup_history'] = array_slice( $GLOBALS['options']['updraft_backup_history'], 0, 1, true ); // Only the oldest. The ones before can have one second or two.
	same( 'changed after the backup', 1, preg_match( '~^house-files-wait info .*error_log \(waits for the next complete backup\)~', $one() ) );
	// The night after another backup looks again, and no other night: this step reads many files.
	left_points( true );
	$night = static function () {
		$all = GuardNgin_Runner::results();
		foreach ( $all['housekeeping']['items'] as $n => $i ) {
			$all['housekeeping']['items'][ $n ]['step'] = 'known_files';
		}
		update_option( 'guardngin_results', $all );
		return in_array( 'housekeeping:known_files', GuardNgin_Runner::parts( 'daily' ), true );
	};
	same( 'the same backup: no look in the night', false, $night() );
	backed_up( array( 'a' => 'b', 'c' => 'd', $log => $text ), 3, 3 );
	same( 'another backup: the night looks', true, $night() );
	delete_option( 'guardngin_results' );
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
	same( 'in pieces', array( null, true, array( 'house-files', 'house-files-log' ) ), array( $first, $GLOBALS['pieces'] > 3, array_keys( $say ) ) );
	same( 'a log that grows says its last error, without the path', 1, preg_match( '~^ask PHP writes errors into the folders of WordPress: 1 \| wp-admin/includes/error_log\. The last one: Uncaught Error: Call to undefined function shop_a\(\) in wp-content/plugins/shop/shop\.php:7 \(\d{4}-\d\d-\d\d\)\. Update ~', $say['house-files-log'] ) );
} );

leftover_group( 'leftovers: a command on the server is no error of the website', static function () {
	$log     = 'wp-admin/error_log';
	$command = static function ( $minutes ) {
		return '[' . gmdate( 'd-M-Y H:i:s', time() - $minutes * 60 ) . " UTC] PHP Fatal error:  Uncaught Error: x in phar:///usr/local/bin/wp-cli.phar/vendor/wp-cli/wp-cli/php/a.php:3\nStack trace:\n#0 {main}\n  thrown in phar:///usr/local/bin/wp-cli.phar/vendor/wp-cli/wp-cli/php/a.php on line 3\n";
	};
	lay( $log, a_log() . $command( 60 ), 0 );
	$say = left_points();
	same( 'command: calm, and the log stays its 30 days', array( array( 'house-files-wait' ), 1 ), array( array_keys( $say ), preg_match( '~^info .*wp-admin/error_log \(its last line is younger than 30 days\)~', $say['house-files-wait'] ) ) );
	same( 'command: Errors says the same', 1, preg_match( '~^ok No serious PHP errors in 7 days \| .*not counted: 1\.~', left_errors()['errors-php'] ) );
	// The website too, before it.
	lay( $log, a_log( 0.1 ) . $command( 60 ), 0 );
	$say = left_points();
	same( 'command: with an error of the website, and that one is named', array( array( 'house-files-log' ), 1, 0 ), array( array_keys( $say ), preg_match( '~The last one: Uncaught Error: Call to undefined function shop_a~', $say['house-files-log'] ), preg_match( '~wp-cli~', $say['house-files-log'] ) ) );
	same( 'command: Errors counts one', 1, preg_match( '~^ask The website stopped 1 time, last on .* and GuardNgin looks if it comes back~', left_errors()['errors-php'] ) );
	// A small error, and a line of a plugin: nobody has typed them.
	foreach ( array( 'PHP Warning:  Undefined variable $x in ' . ABSPATH . 'wp-content/plugins/shop/shop.php on line 3', 'The shop has a problem' ) as $n => $text ) {
		lay( $log, a_log() . '[' . gmdate( 'd-M-Y H:i:s', time() - 7200 ) . " UTC] $text\n" . $command( 60 ), 0 );
		same( "command: another message of today, $n", array( 'house-files-log' ), array_keys( left_points() ) );
	}
	// So many commands that the end of the file does not go back a day: not known.
	lay( $log, a_log() . '[' . gmdate( 'd-M-Y H:i:s', time() - 7200 ) . " UTC] PHP Warning:  x in " . ABSPATH . "a.php on line 3\n" . str_repeat( $command( 60 ), 300 ), 0 );
	same( 'command: too many to be sure', array( 'house-files-log' ), array_keys( left_points() ) );
	// The day a log can go, Errors has nothing in it to count any more.
	lay( $log, a_log( 7.01 ), 7.01 );
	same( 'errors: after 7 quiet days nothing is counted, and the log stays', array( array( 'house-files-wait' ), 1 ), array( array_keys( left_points() ), preg_match( '~^ok No serious PHP errors in 7 days~', left_errors()['errors-php'] ) ) );
	lay( $log, a_log( 6.99 ), 6.99 );
	same( 'errors: one more hour, and both still have it', array( array( 'house-files-wait' ), 1 ), array( array_keys( left_points() ), preg_match( '~^info The website stopped 1 time, last on .* and that is over~', left_errors()['errors-php'] ) ) );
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
		lay( DECOY, a_log() );
		backed_up( $all + array( 'wp-admin/includes/error_log' => a_log( 30, '<?php' ), 'wp-admin/error_log.php' => '<?php', DECOY => a_log() ) );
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
	same( 'they are gone, the others stay', array( array(), true, true, true ), array( $there(), is_file( ABSPATH . 'wp-admin/includes/error_log' ), is_file( ABSPATH . 'wp-admin/error_log.php' ), is_file( ABSPATH . DECOY ) ) );
	same( 'History', array( true, 1, 1 ), array( $log_line['ok'], preg_match( '~^Deleted 3: .*wp-admin/error_log \(log of PHP errors, [\d,]+ bytes, of \d{4}-\d\d-\d\d, copy in the database\)~', $log_line['message'] ), preg_match( '~\.rnd \(random data of OpenSSL, 1,024 bytes, .* The website answers as before\.$~', $log_line['message'] ) ) );
	$events = array_filter( get_option( 'guardngin_events' ), static function ( $e ) {
		return 'A leftover file was deleted' === $e['title'];
	} );
	same( 'one event for each file, none of them is an alarm', array( 3, array( 'info' ) ), array( count( $events ), array_values( array_unique( array_column( $events, 'status' ) ) ) ) );
	same( 'only the odd one is left for the next check', array( 'house-files-false' ), array_keys( left_points() ) );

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
	$GLOBALS['wpdb']->packet = '65536';
	$r = sweep_up();
	same( 'no copy is possible: from the backup, without Undo', array( true, array(), 1, false ), array( $r['ok'], $there(), preg_match( '~, in the backup b3-wpcore\.zip\)~', $r['message'] ), isset( GuardNgin_Fixes::log()[0]['old'] ) ) );
	$make();
	backed_up( null, 1 );
	$r = sweep_up();
	same( 'no copy, and a new backup without them', array( false, 3, 1 ), array( $r['ok'], count( $there() ), preg_match( '~^Nothing was deleted\. Not deleted: .*not in the newest complete backup~', $r['message'] ) ) );
	$GLOBALS['wpdb']->packet = '16777216';
	$make();
	$GLOBALS['options']['guardngin_leftovers']['time'] -= 3 * 86400;
	$r = sweep_up();
	same( 'an old check', array( false, 3 ), array( $r['ok'], count( $there() ) ) );
	$make();
	$GLOBALS['options']['guardngin_leftovers']['files'] = array( 'wp-admin/error_log.php' => hash( 'sha256', '<?php' ), DECOY => hash( 'sha256', a_log() ), '../x' => 'x' );
	$r = sweep_up();
	same( 'other names are never deleted', array( false, true, true ), array( $r['ok'], is_file( ABSPATH . 'wp-admin/error_log.php' ), is_file( ABSPATH . DECOY ) ) );
	if ( function_exists( 'posix_geteuid' ) && posix_geteuid() ) {
		$make();
		chmod( ABSPATH . 'wp-admin', 0555 );
		$r = sweep_up();
		chmod( ABSPATH . 'wp-admin', 0755 );
		same( 'the server does not allow it, and no copy is left of what stays', array( array( $log, 'wp-admin/.rnd' ), array( $deep ), 1 ), array( $there(), array_column( GuardNgin_Copies::all(), 'name' ), preg_match( '~error_log \(the server did not allow it\)~', $r['message'] ) ) );
	}
	// The timer never comes back: a visitor brings the files back.
	$make();
	$GLOBALS['took'] = 8;
	$n = 0;
	do {
		GuardNgin_Fixes::apply( 'known-files', 'automatic' );
	} while ( 3 === count( $there() ) && ++$n < 20 );
	GuardNgin_Rules::finish();
	$GLOBALS['slept'] += GuardNgin_Htaccess::WAIT + 1;
	GuardNgin_Rules::finish();
	same( 'the next steps can still come', true, count( $there() ) < 3 && isset( $GLOBALS['options']['guardngin_leftovers_open'] ) );
	$GLOBALS['slept'] += GuardNgin_Steps::GAP + 1;
	GuardNgin_Rules::finish();
	same( 'the next steps did not come: all is as before', array( array_keys( $all ), false, true ), array( $there(), isset( $GLOBALS['options']['guardngin_leftovers_open'] ), array_map( static function ( $n ) {
		return file_get_contents( ABSPATH . $n );
	}, array_keys( $all ) ) === array_values( $all ) ) );
	same( 'and History says so', 1, count( array_filter( get_option( 'guardngin_events' ), static function ( $e ) {
		return 0 === strpos( $e['title'], 'Deleted leftover files were put back: ' ) && 'info' === $e['status'];
	} ) ) );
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
	same( 'other files stay a point of their own', array( 1, 0 ), array( substr_count( $say, 'wp-admin/odd.php' ), substr_count( $say, 'error_log' ) + substr_count( $say, '.rnd' ) ) );
	// Also when wordpress.org does not answer.
	$job = new GuardNgin_Job();
	do {
		$out = GuardNgin_Check_Housekeeping::known_files( $job );
	} while ( null === $out );
	$false = $out[ array_search( 'house-files-false', array_column( $out, 'id' ), true ) ];
	same( 'a false name is urgent, with the reason in the sentence', array( 'house-files-false', 'ask', 'Files that are not what their name says: 1', '', 1, 0, 0, 1, true, 'hosting' ), array( $false['id'], $false['status'], $false['title'], $false['fix'], substr_count( $false['detail'], 'wp-admin/includes/error_log is called error_log, but has PHP code in it' ), substr_count( $false['detail'], '.rnd' ), substr_count( $false['detail'], 'widgets/error_log' ), substr_count( $false['detail'], 'Do not delete it' ), in_array( 'house-files-false', GuardNgin_Events::URGENT, true ), GuardNgin_Tools::place( array( 'items' => array( $false ) ) )['items'][0]['where'] ) );
	same( 'one that cannot be judged is calm', array( 1, false ), array( preg_match( '~^info Leftover files that GuardNgin does not touch: 1 \| wp-admin/\.rnd \(has not the size of a file of OpenSSL\)\. GuardNgin cannot tell that this is only what its name says, so it stays\. There is nothing to do\.$~', left_words( $out )['house-files-unsure'] ), in_array( 'house-files-unsure', GuardNgin_Events::URGENT, true ) ) );
	unlink( ABSPATH . 'wp-admin/index.php' );
	$had || unlink( ABSPATH . 'wp-admin/includes/update.php' );
} );

leftover_group( 'leftovers: a name that only looks alike', static function () {
	foreach ( array( 'error_log.php', 'error.log', 'log.php', '.error_log', 'Error_Log', 'ERROR_LOG', 'error_log ', ' error_log', 'error_log.txt', 'error_log~', "error_log\0", 'error-log' ) as $name ) {
		same( 'not known: ' . trim( json_encode( $name ), '"' ), array( '', '' ), array( GuardNgin_Leftovers::kind( 'wp-admin/' . $name ), GuardNgin_Leftovers::kind( 'wp-includes/x/' . $name ) ) );
	}
	// In the real folders: only one of them is found, and none of the others ever goes.
	$others = array( 'error_log.php', 'error.log', 'log.php', '.error_log', 'error_log ' );
	foreach ( $others as $name ) {
		lay( 'wp-admin/includes/' . $name, a_log() );
	}
	mkdir( ABSPATH . 'wp-admin/error_log' );
	lay( 'wp-admin/error_log/x', a_log() );
	lay( 'wp-includes/widgets/error_log', a_log() );
	same( 'found', array( 'wp-includes/widgets/error_log' ), GuardNgin_Leftovers::find() );
	same( 'a folder with this name', 'odd is a link, or not a file', state( 'wp-admin/error_log' ) );
	left_points( true );
	$GLOBALS['options']['guardngin_leftovers']['files'] += array( 'wp-admin/error_log' => 'x', 'wp-admin/includes/error.log' => hash( 'sha256', a_log() ) );
	sweep_up();
	clearstatcache();
	same( 'only the real one is gone', array( false, true, 5 ), array( is_file( ABSPATH . 'wp-includes/widgets/error_log' ), is_file( ABSPATH . 'wp-admin/error_log/x' ), count( array_filter( $others, static function ( $n ) {
		return is_file( ABSPATH . 'wp-admin/includes/' . $n );
	} ) ) ) );
	foreach ( $others as $name ) {
		unlink( ABSPATH . 'wp-admin/includes/' . $name );
	}
	wipe( ABSPATH . 'wp-admin/error_log' );
} );

leftover_group( 'leftovers: something hidden in the middle of a log', static function () {
	$log = 'wp-admin/error_log';
	$mid = static function ( $text ) use ( $log ) {
		lay( $log, a_log( 200 ) . $text . "\n" . str_repeat( a_log( 100 ), 10 ) . a_log() );
		return state( $log );
	};
	$b64 = substr( base64_encode( str_repeat( hash( 'sha512', 'x', true ), 40 ) ), 0, 2000 );
	same( 'packed in one piece', 'unsure has packed data in it', $mid( substr( $b64, 0, 501 ) ) );
	same( '500 are not enough', 'good', $mid( substr( $b64, 0, 500 ) ) );
	same( 'packed, in a line with a date', 'unsure has packed data in it', $mid( '[01-Jan-2024 10:00:00 UTC] PHP Warning:  ' . $b64 ) );
	same( 'packed, over many short lines', 'unsure has packed data in it', $mid( rtrim( chunk_split( $b64, 76, "\n" ) ) ) );
	same( 'packed, over many short lines of Windows', 'unsure has packed data in it', $mid( rtrim( chunk_split( $b64, 76, "\r\n" ) ) ) );
	same( 'bytes that are no text', 'odd has bytes in it that are no text', $mid( "a \x00 b" ) );
	same( 'letters of other languages, a tab and colours are text', 'good', $mid( "\tSalam \xe4\xbd\xa0 \x1b[31mred" ) );
	same( 'a long piece without a space', 'unsure has a very long piece without a space', $mid( substr( str_repeat( '{"a":"b"},', 201 ), 0, 2001 ) ) );
	same( 'JSON of 2,000 is allowed', 'good', $mid( substr( str_repeat( '{"a":"b"},', 201 ), 0, 2000 ) ) );
	same( 'code says more than the rest', 'odd has PHP code in it', $mid( $b64 . "\n\x00\n<?php" ) );
	same( 'the rest of long SQL errors', 'good', $mid( str_repeat( "WHEN `type` = 9 THEN `IP`\n", 15 ) ) );
	same( 'mostly other lines', 'unsure has mostly lines that are not those of a log of PHP', $mid( str_repeat( "some words here\n", 100 ) ) );
	// Across the border of two pieces, and lines of a second piece.
	$head = a_log( 200 );
	$fill = str_repeat( "#1 a line of a trace\n", (int) ( MB_IN_BYTES / 21 ) );
	$fill = substr( $fill, 0, MB_IN_BYTES - strlen( $head ) - 251 ) . "\n";
	lay( $log, $head . $fill . substr( $b64, 0, 501 ) . "\n" . a_log() );
	same( 'packed across two pieces', 'unsure has packed data in it', state( $log ) );
	lay( $log, $head . $b64 . "\n" . $fill . '<?php' . "\n" . a_log() );
	same( 'code in a later piece still says more', 'odd has PHP code in it', state( $log ) );
	lay( $log, $head . $b64 . "\n" . $fill . a_log() );
	same( 'packed in the first of two pieces', 'unsure has packed data in it', state( $log ) );
	lay( $log, $head . str_repeat( $fill, 3 ) . a_log() );
	same( 'a long good log', 'good', state( $log ) );
	lay( $log, $head . str_repeat( "some words here\n", 200000 ) . a_log() );
	same( 'a long one with other lines', 'unsure has mostly lines that are not those of a log of PHP', state( $log ) );
	// Such a file never goes, whatever is in the option.
	lay( $log, $head . $b64 . "\n" . a_log() );
	left_points( true );
	same( 'only the calm point, and nothing kept', array( array( 'house-files-unsure' ), false ), array( array_keys( left_points() ), get_option( 'guardngin_leftovers' ) ) );
	update_option( 'guardngin_leftovers', array( 'time' => time(), 'files' => array( $log => hash_file( 'sha256', ABSPATH . $log ) ) ) );
	$r = GuardNgin_Fixes::apply( 'known-files' );
	same( 'also not by a click', array( false, true, 1, array() ), array( $r['ok'], is_file( ABSPATH . $log ), preg_match( '~error_log \(has packed data in it\)~', $r['message'] ), GuardNgin_Copies::all() ) );
} );

leftover_group( 'leftovers: what a log says', static function () {
	$log  = 'wp-admin/error_log';
	$line = static function ( $day, $text ) {
		return "[$day 01:02:03 UTC] $text\n";
	};
	$no   = 'UDRPC (key.of.somebody, error): ';
	lay( $log, $line( '02-Jan-2020', 'PHP Warning:  Undefined array key 5 in /home/x/public_html/wp-content/plugins/shop/a.php on line 7' )
		. $line( '03-Jan-2020', 'PHP Warning:  Undefined array key 71 in /home/x/public_html/wp-content/plugins/shop/a.php on line 7' )
		. $line( '04-Jan-2020', 'PHP Notice:  Mail to anna@example.com failed in /opt/private/lib/mail.php on line 1' )
		. str_repeat( $line( '05-Jan-2020', 'Order 881 of Anna Example, secret=abc123' ), 3 )
		. $line( '06-Jan-2020', "WordPress database error Duplicate entry 'anna' for query INSERT INTO x VALUES ('anna')" )
		. "a second line of it\n"
		. $line( '17-Oct-2020', $no . 'Signature verification failed; discarding' )
		. $line( '18-Oct-2020', $no . 'Could not decrypt incoming message' )
		. $line( '19-Oct-2020', 'UDRPC (key.of.somebody, notice): Unencrypted symmetric key (hex): abcdef0123456789' )
		. $line( '20-Oct-2020', 'PHP Deprecated:  strlen(): Passing null in /home/x/public_html/wp-includes/a.php on line 1' ) );
	$say = GuardNgin_Leftovers::tell( $log );
	same( 'numbers and days', 0, strpos( $say, '12 lines, 11 messages from 2020-01-02 to 2020-10-20. Most often: 3 x other messages (their text is left out); 2 x Undefined array key 5 in wp-content/plugins/shop/a.php on line 7; 1 x ' ) );
	same( 'the remote control', 1, preg_match( '~ 2 messages for the remote control of UpdraftPlus were refused, the last one on 2020-10-18\. Other lines about the remote control of UpdraftPlus: 1\.$~', $say ) );
	same( 'nothing private', 0, preg_match( '~anna|881|secret|abc|home/|private|symmetric|somebody|INSERT~i', $say ) );
	lay( $log, $line( '02-Jan-2020', $no . 'Message dropped: apparently a replay (hash: x)' ) );
	same( 'one is one', '1 line, 1 message from 2020-01-02 to 2020-01-02. 1 message for the remote control of UpdraftPlus was refused, the last one on 2020-01-02.', GuardNgin_Leftovers::tell( $log ) );
	lay( $log, a_log() );
	$p = left_points( true )['house-files'];
	same( 'in the point, with the night', array( 1, 1 ), array( preg_match( '~by itself in the next night\..* wp-admin/error_log: 4 lines, 2 messages from ~', $p ), preg_match( '~^fix ~', $p ) ) );
	sweep_up();
	$e = array_values( array_filter( get_option( 'guardngin_events' ), static function ( $e ) {
		return 'A leftover file was deleted' === $e['title'];
	} ) );
	same( 'and in History', 1, preg_match( '~copy in the database\)\. 4 lines, 2 messages from ~', $e[0]['data']['message'] ) );
	$l = array_slice( GuardNgin_Fixes::log(), -1 )[0];
	same( 'and in the line that the command line shows, but not twice', array( 1, false ), array( preg_match( '~copy in the database\)\. wp-admin/error_log: 4 lines, 2 messages from .* answers as before\.$~', $l['message'] ), isset( $l['old']['files'][ $log ]['say'] ) ) );
	lay( $log, a_log() );
	left_points( true );
	GuardNgin_Fixes::apply( 'known-files', 'anna' );
	$e = array_values( array_filter( get_option( 'guardngin_events' ), static function ( $e ) {
		return 'A leftover file was deleted' === $e['title'];
	} ) );
	same( 'who it was', array( 'automatic', 'anna' ), array_column( array_column( $e, 'data' ), 'by' ) );
} );

leftover_group( 'leftovers: ordinary logs alarm nobody, and nothing private is said', static function () {
	$log = 'wp-admin/error_log';
	$db  = '';
	for ( $n = 0; $n < 30; $n++ ) {
		$db .= '[' . gmdate( 'd-M-Y H:i:s', time() - 40 * 86400 ) . " UTC] WordPress database error Duplicate entry for query INSERT INTO x\nSET a = 1,\nb = 2,\nc = 3 made by y\n";
	}
	foreach ( array(
		'database errors over several lines' => $db . a_log(),
		'one long address'                   => a_log( 130 ) . 'https://www.example.com/?q=' . str_repeat( 'a%20', 600 ) . "\n" . a_log(),
		'one long token'                     => a_log( 130 ) . 'token ' . str_repeat( 'aB3', 200 ) . "\n" . a_log(),
		'a larger one than 64 MB'            => null,
	) as $what => $text ) {
		lay( $log, (string) $text );
		if ( null === $text ) {
			$h = fopen( ABSPATH . $log, 'r+' );
			ftruncate( $h, GuardNgin_Leftovers::MAX + 1 );
			fclose( $h );
			touch( ABSPATH . $log, time() - 30 * 86400 );
			clearstatcache();
		}
		$say = left_points();
		same( "ordinary: $what", array( array( 'house-files-unsure' ), 1 ), array( array_keys( $say ), preg_match( '~^info .*wp-admin/error_log \([^)]+\)\. GuardNgin cannot tell that this is only a log, so it stays\.~', $say['house-files-unsure'] ) ) );
	}
	// The last error is one of PHP. What a plugin wrote after it is not shown.
	$key = '[' . gmdate( 'd-M-Y H:i:s', time() - 3600 ) . ' UTC] UDRPC (key.of.somebody, notice): Unencrypted symmetric key (hex): abcdef0123456789' . "\n";
	preg_match( '~\n\[([^ ]+)~', a_log( 5 ), $m );
	$day = gmdate( 'Y-m-d', strtotime( $m[1] . ' UTC' ) ); // As it stands there: midnight can have been meanwhile.
	lay( $log, a_log( 5 ) . $key, 0 );
	$say = left_points()['house-files-log'];
	same( 'private: the last error of PHP, with its day', array( 1, 0 ), array( preg_match( '~The last one: Uncaught Error: Call to undefined function shop_a\(\) in wp-content/plugins/shop/shop\.php:7 \(' . $day . '\)\. Update~', $say ), preg_match( '~somebody|abcdef|symmetric~', $say ) ) );
	lay( $log, $key, 0 );
	$say = left_points()['house-files-log'];
	same( 'private: no error of PHP', array( 1, 0 ), array( preg_match( '~The last one: other messages \(their text is left out\)\. ~', $say ), preg_match( '~somebody|abcdef|symmetric~', $say ) ) );
} );

leftover_group( 'leftovers: can visitors read it', static function () {
	$log  = 'wp-admin/error_log';
	$text = a_log( 0.01 );
	lay( $log, $text, 0 );
	$ask = static function ( $code, $body ) use ( $log ) {
		$GLOBALS['answers'][ '/' . $log ] = array( $code );
		$GLOBALS['bodies'][ '/' . $log ]  = $body;
		return left_points();
	};
	$say = $ask( 200, substr( $text, 0, 300 ) );
	same( 'open: to do, not urgent, and the hosting company', array( array( 'house-files-open', 'house-files-log' ), 1, false ), array( array_keys( $say ), preg_match( '~^ask Visitors can read a log of PHP errors: 1 \| wp-admin/error_log\. .*hosting company~', $say['house-files-open'] ), in_array( 'house-files-open', GuardNgin_Events::URGENT, true ) ) );
	same( 'the other point does not say the opposite', 0, preg_match( '~cannot read~', $say['house-files-log'] ) );
	foreach ( array( 403 => 'No', 404 => 'No', 200 => '<html>The front page</html>' ) as $code => $body ) {
		$say = $ask( $code, $body );
		same( "closed: $code", array( array( 'house-files-log' ), 1, false ), array( array_keys( $say ), preg_match( '~Visitors cannot read the file\.~', $say['house-files-log'] ), in_array( 'house-files-log', GuardNgin_Events::URGENT, true ) ) );
	}
	foreach ( array( 0, 429, 503 ) as $code ) {
		$say = $ask( $code, '' );
		same( "no answer: $code, nothing is said about it", array( array( 'house-files-log' ), 0 ), array( array_keys( $say ), preg_match( '~Visitors~', $say['house-files-log'] ) ) );
	}
	// Also one that stays because it cannot be judged.
	$text = a_log() . str_repeat( "some words here\n", 100 ) . a_log();
	lay( $log, $text );
	same( 'open: one that stays', array( 'house-files-unsure', 'house-files-open' ), array_keys( $ask( 200, substr( $text, 0, 300 ) ) ) );
	lay( $log, a_log() );
	$GLOBALS['bodies'] = array();
	same( 'one that goes is not asked for', array( 'house-files' ), array_keys( left_points() ) );
} );

leftover_group( 'copies: made, proven, limited', static function () {
	$log = 'wp-admin/error_log';
	$C   = 'GuardNgin_Copies';
	lay( $log, a_log() );
	$was = GuardNgin_Leftovers::look( $log ) + array( 'mode' => 0640 );
	$key = $C::save( $log, $was );
	$one = $C::load( $key );
	same( 'comes back', array( $log, a_log(), 0640, $was['time'] ), array( $one['name'], $one['text'], $one['mode'], $one['time'] ) );
	same( 'plain text in the database', 1, preg_match( '~^[A-Za-z0-9+/]+=*$~', get_option( 'guardngin_copy_' . $key )['gzip'] ) );
	same( 'the same file has one copy', array( $key, 1 ), array( $C::save( $log, $was ), count( $C::all() ) ) );
	$GLOBALS['options'][ 'guardngin_copy_' . $key ]['gzip'] = base64_encode( gzencode( strrev( a_log() ) ) );
	same( 'a copy with other bytes does not count', null, $C::load( $key ) );
	$GLOBALS['options'][ 'guardngin_copy_' . $key ]['gzip'] = 'x';
	same( 'broken', null, $C::load( $key ) );
	$C::forget( array( $key ) );
	same( 'nothing left', array( array(), false, false ), array( $C::all(), get_option( 'guardngin_copies' ), get_option( 'guardngin_copy_' . $key ) ) );
	same( 'another content than the one that was looked at', '', $C::save( $log, array( 'sum' => str_repeat( '0', 64 ) ) + $was ) );

	// Limits.
	$noise = static function ( $n ) {
		$out = '';
		for ( $i = 0; strlen( $out ) < $n; $i++ ) {
			$out .= hash( 'sha512', (string) $i, true );
		}
		return substr( $out, 0, $n );
	};
	lay( 'elsewhere.log', str_repeat( 'a line ', 100000 ) );
	same( 'fits', '', $C::why_not( ABSPATH . 'elsewhere.log', 700000 ) );
	same( 'too large', 'large', $C::why_not( ABSPATH . 'elsewhere.log', 5 * MB_IN_BYTES + 1 ) );
	lay( 'elsewhere.log', $noise( 1100000 ) );
	same( 'too large when it is packed', 'large', $C::why_not( ABSPATH . 'elsewhere.log', 1100000 ) );
	lay( 'elsewhere.log', $noise( 900000 ) );
	same( 'fits a usual database', '', $C::why_not( ABSPATH . 'elsewhere.log', 900000 ) );
	$GLOBALS['wpdb']->packet = '1048576';
	same( 'not a small one', 'database', $C::why_not( ABSPATH . 'elsewhere.log', 900000 ) );
	$GLOBALS['wpdb']->packet = null;
	same( 'nobody knows: as a small one', 'database', $C::why_not( ABSPATH . 'elsewhere.log', 900000 ) );
	$GLOBALS['wpdb']->packet = '16777216';

	// 30 days.
	$key = $C::save( $log, $was );
	$GLOBALS['options']['guardngin_copies'][ $key ]['made'] -= 31 * DAY_IN_SECONDS;
	GuardNgin_Runner::finish( 'daily' );
	same( 'the end of a round deletes old ones', array(), $C::all() );
	$key = $C::save( $log, $was );
	$C::expire( time() + 30 * DAY_IN_SECONDS - 60 );
	same( 'still there', 1, count( $C::all() ) );
	$C::expire( time() + 30 * DAY_IN_SECONDS + 60 );
	$e = get_option( 'guardngin_events' );
	same( 'gone, with a line in History', array( array(), false, 'Copies of deleted files were deleted after 30 days: 1', 'info' ), array( $C::all(), get_option( 'guardngin_copy_' . $key ), end( $e )['title'], end( $e )['status'] ) );

	// No place: the files stay.
	$all = array();
	for ( $n = 0; $n < 20; $n++ ) {
		$all[ "k$n" ] = array( 'name' => 'wp-admin/error_log', 'size' => 1, 'sum' => 'x', 'made' => time() );
	}
	update_option( 'guardngin_copies', $all );
	$say = left_points();
	same( 'full', array( array( 'house-files-wait' ), 1, '' ), array( array_keys( $say ), preg_match( '~error_log \(waits until older copies are deleted\)~', $say['house-files-wait'] ), $C::save( $log, $was ) ) );
} );

leftover_group( 'copies: without a proven one nothing goes', static function () {
	$log = 'wp-admin/error_log';
	foreach ( array( 'guardngin_copies', 'guardngin_leftovers_open' ) as $name ) {
		sweep();
		lay( $log, a_log() );
		left_points( true );
		$GLOBALS['refuse'] = $name;
		$r = sweep_up();
		unset( $GLOBALS['refuse'] );
		same( "the database does not keep $name", array( false, true ), array( $r['ok'], is_file( ABSPATH . $log ) ) );
	}
	sweep();
	lay( $log, a_log() );
	left_points( true );
	$old = GuardNgin_Copies::save( $log, GuardNgin_Leftovers::look( $log ) + array( 'mode' => 0644 ) );
	$GLOBALS['options'][ 'guardngin_copy_' . $old ]['gzip'] = 'x';
	$r   = sweep_up();
	$key = $r['old']['files'][ $log ]['key'];
	same( 'a broken copy of before is not used', array( true, false, a_log() ), array( $r['ok'], is_file( ABSPATH . $log ), GuardNgin_Copies::load( $key )['text'] ) );
	// The database keeps something else than it was given.
	sweep();
	lay( $log, a_log() );
	left_points( true );
	add_filter( 'pre_update_option_guardngin_copies', $spoil = static function ( $all ) {
		foreach ( array_keys( (array) $all ) as $key ) {
			add_filter( 'pre_update_option_guardngin_copy_' . $key, static function ( $v ) {
				return array( 'gzip' => substr( $v['gzip'], 0, -8 ) ) + $v;
			} );
		}
		return $all;
	} );
	$r = sweep_up();
	remove_filter( 'pre_update_option_guardngin_copies', $spoil );
	same( 'a copy that was cut off', array( false, true, 1, array() ), array( $r['ok'], is_file( ABSPATH . $log ), preg_match( '~its copy in the database could not be proven~', $r['message'] ), GuardNgin_Copies::all() ) );
} );

leftover_group( 'leftovers: a file that changes in the last moment', static function () {
	$log = 'wp-admin/error_log';
	foreach ( array(
		'a new line'         => static function () use ( $log ) {
			$time = filemtime( ABSPATH . $log );
			file_put_contents( ABSPATH . $log, "new\n", FILE_APPEND );
			touch( ABSPATH . $log, $time );
		},
		'the same size'      => static function () use ( $log ) {
			file_put_contents( ABSPATH . $log, strrev( a_log() ) );
		},
		'a link in its place' => static function () use ( $log ) {
			rename( ABSPATH . $log, ABSPATH . 'elsewhere.log' );
			symlink( ABSPATH . 'elsewhere.log', ABSPATH . $log );
		},
	) as $what => $do ) {
		sweep();
		lay( $log, a_log() );
		left_points( true );
		$n = 0;
		add_filter( 'pre_update_option_guardngin_leftovers_open', $change = static function ( $v ) use ( $do, &$n ) {
			$n++ || $do();
			return $v;
		} );
		$r = sweep_up();
		remove_filter( 'pre_update_option_guardngin_leftovers_open', $change );
		clearstatcache();
		same( "last moment: $what", array( 1, false, true, 1, array(), false ), array( $n, $r['ok'], is_file( ABSPATH . $log ), preg_match( '~error_log \(it changes just now\)~', $r['message'] ), GuardNgin_Copies::all(), get_option( 'guardngin_leftovers_open' ) ) );
	}
} );

leftover_group( 'leftovers: Undo', static function () {
	$log = 'wp-admin/error_log';
	$rnd = str_repeat( "\x01\xfe", 512 );
	$go  = static function () use ( $log, $rnd ) {
		sweep();
		lay( $log, a_log() );
		lay( 'wp-admin/.rnd', $rnd );
		chmod( ABSPATH . $log, 0640 );
		left_points( true );
		$r = sweep_up();
		clearstatcache();
		same( 'gone', array( true, false, false ), array( $r['ok'], is_file( ABSPATH . $log ), is_file( ABSPATH . 'wp-admin/.rnd' ) ) );
		return GuardNgin_Fixes::log()[0];
	};
	$line = $go();
	$text = json_encode( $line );
	$item = GuardNgin_Tools::item( 'house-files', 'fix', 'x', 'Copies. It does this by itself in the next night. More.', 'known-files' );
	same( 'before Undo the point is as it was', $item['detail'], GuardNgin_Fixes::judge( $item )['detail'] );
	same( 'the copy itself is not in the line', true, strlen( $text ) < 2000 );
	$r = GuardNgin_Fixes::undo( $line['key'] );
	clearstatcache();
	same( 'both are back as they were', array( true, a_log(), $rnd, 0640, true ), array( $r['ok'], file_get_contents( ABSPATH . $log ), file_get_contents( ABSPATH . 'wp-admin/.rnd' ), fileperms( ABSPATH . $log ) & 0777, filemtime( ABSPATH . $log ) < time() - 29 * 86400 ) );
	same( 'it does not begin again by itself', 'undone', GuardNgin_Fixes::off( 'known-files' )['why'] );
	same( 'a point from before Undo does not promise it either', 1, preg_match( '~^Somebody took this fix back .* by itself\. Copies\. It does not do this by itself now, a click does it\. More\.$~', GuardNgin_Fixes::judge( $item )['detail'] ) );
	same( 'and the point does not promise it', array( 0, 1 ), array( preg_match( '~next night~', left_points()['house-files'] ), preg_match( '~a click does it~', left_points()['house-files'] ) ) );

	$line = $go();
	lay( $log, 'something new', 0 );
	$r = GuardNgin_Fixes::undo( $line['key'] );
	same( 'never over a new file', array( true, 'something new', 1 ), array( $r['ok'], file_get_contents( ABSPATH . $log ), preg_match( '~are back: wp-admin/\.rnd\. Not put back: wp-admin/error_log\.~', $r['message'] ) ) );

	// The one that stayed away can still come back: the line stays open for it.
	$open = GuardNgin_Fixes::log()[0];
	same( 'the line is open for the other one', array( 0, array( $log ), 1, 'undone' ), array( $open['undone'], array_keys( $open['old']['files'] ), preg_match( '~^Deleted 2: .* Undo of \d{4}-\d\d-\d\d: The files are back: wp-admin/\.rnd\. Not put back: wp-admin/error_log\. .*click Undo again~', $open['message'] ), GuardNgin_Fixes::off( 'known-files' )['why'] ) );
	$r = GuardNgin_Fixes::undo( $line['key'] );
	same( 'again, too early', array( false, 'something new', 0 ), array( $r['ok'], file_get_contents( ABSPATH . $log ), GuardNgin_Fixes::log()[0]['undone'] ) );
	unlink( ABSPATH . $log );
	$r = GuardNgin_Fixes::undo( $line['key'] );
	same( 'again, and the line is closed', array( true, 'The files are back: wp-admin/error_log.', a_log(), true ), array( $r['ok'], $r['message'], file_get_contents( ABSPATH . $log ), GuardNgin_Fixes::log()[0]['undone'] > 0 ) );

	// A file that comes between the look and the writing.
	$line = $go();
	$key  = $line['old']['files'][ $log ]['key'];
	$had  = array( isset( $GLOBALS['cache'] ) ? $GLOBALS['cache'] : null, isset( $GLOBALS['at_start'] ) ? $GLOBALS['at_start'] : null );
	$GLOBALS['at_start'] = array();
	$GLOBALS['cache']    = new Left_Cache();
	$GLOBALS['cache']->on = array( 'guardngin_copy_' . $key => static function () use ( $log ) {
		lay( $log, 'came just now', 0 );
	} );
	$r = GuardNgin_Leftovers::undo( array( $log => $line['old']['files'][ $log ] ) );
	list( $GLOBALS['cache'], $GLOBALS['at_start'] ) = $had;
	same( 'never over a file that came just now', array( false, 'came just now', array( $log ) ), array( $r['ok'], file_get_contents( ABSPATH . $log ), array_keys( $r['open'] ) ) );

	$line = $go();
	lay( $log, a_log() );
	$r = GuardNgin_Fixes::undo( $line['key'] );
	same( 'the same file is there already', 'The files are back: wp-admin/.rnd, wp-admin/error_log.', $r['message'] );

	$line = $go();
	GuardNgin_Copies::expire( time() + 31 * DAY_IN_SECONDS );
	$r = GuardNgin_Fixes::undo( $line['key'] );
	same( 'after 30 days', array( false, 1, 0 ), array( $r['ok'], preg_match( '~^Nothing was put back\. Not put back: .*no copy of it any more, they are deleted after 30 days~', $r['message'] ), GuardNgin_Fixes::log()[0]['undone'] ) );

	// A line that somebody changed in the database never writes another file.
	$line = $go();
	$had  = $line['old']['files'][ $log ];
	foreach ( array( 'wp-admin/evil.php', '../evil', 'wp-content/error_log' ) as $name ) {
		$r = GuardNgin_Leftovers::undo( array( $name => $had ) );
		same( "Undo does not write $name", array( false, false ), array( $r['ok'], file_exists( ABSPATH . $name ) ) );
	}
	backed_up( array( 'wp-admin/evil.php' => '<?php evil();' ) );
	$evil = array( 'key' => '', 'zip' => 'b3-wpcore.zip', 'size' => 13, 'sum' => hash( 'sha256', '<?php evil();' ) ) + $had;
	$r    = GuardNgin_Leftovers::undo( array( 'wp-admin/evil.php' => $evil ) );
	same( 'also not from a zip', array( false, false ), array( $r['ok'], file_exists( ABSPATH . 'wp-admin/evil.php' ) ) );
	$r = GuardNgin_Leftovers::undo( array( 'wp-includes/widgets/error_log' => $had ) );
	same( 'a copy goes back only to its own place', array( false, false ), array( $r['ok'], file_exists( ABSPATH . 'wp-includes/widgets/error_log' ) ) );
} );

leftover_group( 'leftovers: PHP is killed', static function () {
	$log = 'wp-admin/error_log';
	$pre = static function () use ( $log ) {
		sweep();
		lay( $log, a_log() );
		left_points( true );
	};
	$kill = static function () use ( $log ) {
		$keep = null;
		add_filter( 'pre_update_option_guardngin_steps', $stop = static function ( $v ) use ( $log, &$keep ) {
			clearstatcache();
			if ( ! is_file( ABSPATH . $log ) ) {
				throw new RuntimeException( 'killed' );
			}
			$keep = $v;
			return $v;
		} );
		try {
			GuardNgin_Leftovers::delete();
		} catch ( Throwable $e ) {
			unset( $e );
		}
		remove_filter( 'pre_update_option_guardngin_steps', $stop );
		// A killed PHP does not tidy up.
		$GLOBALS['options']['guardngin_steps'] = $keep;
	};
	// Right after the deletion, before the step is written: the next request goes on, with the copy and Undo.
	$pre();
	$kill();
	clearstatcache();
	same( 'gone, with a note', array( false, array( $log ) ), array( is_file( ABSPATH . $log ), array_keys( $GLOBALS['options']['guardngin_leftovers_open']['files'] ) ) );
	$r = GuardNgin_Leftovers::delete();
	same( 'the next try knows it', array( true, false, array( $log ) ), array( $r['ok'], isset( $GLOBALS['options']['guardngin_leftovers_open'] ), array_keys( $r['old']['files'] ) ) );

	$pre();
	$kill();
	GuardNgin_Steps::cancel();
	same( 'GuardNgin is switched off: the file comes back at once', a_log(), @file_get_contents( ABSPATH . $log ) );

	$pre();
	$kill();
	GuardNgin_Rules::finish();
	same( 'not at once: somebody could still work on it', false, is_file( ABSPATH . $log ) );
	$GLOBALS['slept'] += GuardNgin_Htaccess::WAIT + GuardNgin_Steps::GAP;
	GuardNgin_Rules::finish();
	clearstatcache();
	same( 'a visitor brings it back', array( a_log(), false ), array( @file_get_contents( ABSPATH . $log ), isset( $GLOBALS['options']['guardngin_leftovers_open'] ) ) );
} );

group( 'copies: uninstall', static function () {
	$had = $GLOBALS['options'];
	if ( ! function_exists( 'guardngin_uninstall_site' ) ) { // This part alone: nobody has loaded it.
		defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'x' );
		require GUARDNGIN_DIR . 'uninstall.php';
		GuardNgin_Quiet::over( false );
	}
	$GLOBALS['options'] = array( 'guardngin_copies' => array( 'abc' => array(), 'def' => array() ), 'guardngin_copy_abc' => 'x', 'guardngin_copy_def' => 'x', 'blogname' => 'stays' );
	guardngin_uninstall_site();
	same( 'every copy goes', array( 'blogname' => 'stays' ), $GLOBALS['options'] );
	$GLOBALS['options'] = $had;
} );

leftover_group( 'leftovers: one card for one file', static function () {
	// "Files" compares WordPress with the list of wordpress.org, "Housekeeping" looks into these logs. Only one may speak.
	is_file( ABSPATH . 'wp-admin/includes/update.php' ) || lay( 'wp-admin/includes/update.php', '<?php' );
	$log   = 'wp-admin/error_log';
	$cards = static function () use ( $log ) {
		$job = new GuardNgin_Job();
		do {
			$files = GuardNgin_Check_Files::core( $job );
		} while ( null === $files );
		$out = array();
		foreach ( left_words( $files ) + left_points() as $id => $text ) {
			false === strpos( $text, $log ) || $out[] = $id;
		}
		return $out;
	};
	foreach ( array(
		'can go'         => array( a_log(), 30, 'house-files' ),
		'of this week'   => array( a_log( 3 ), 3, 'house-files-wait' ),
		'of today'       => array( a_log( 0.1 ), 0, 'house-files-log' ),
		'with code'      => array( a_log() . '<?php', 30, 'house-files-false' ),
		'something else' => array( "hello\n", 30, 'house-files-unsure' ),
		'empty'          => array( '', 30, 'house-files-unsure' ),
		'too large'      => array( a_log( 30, str_repeat( a_log(), 20000 ) ), 30, 'house-files-backup' ),
	) as $what => list( $text, $days, $id ) ) {
		lay( $log, $text, $days );
		same( "one card: $what", array( $id ), $cards() );
	}
} );
