<?php
/**
 * Tests of the check that opens the newest backup: zip files and databases made here byte by byte, whole and broken.
 *
 * @package GuardNgin
 */

if ( ! function_exists( '_get_cron_array' ) ) {
	function _get_cron_array() {
		return $GLOBALS['cron'];
	}
}
if ( ! function_exists( 'path_is_absolute' ) ) {
	function path_is_absolute( $p ) {
		return '' !== $p && '/' === $p[0];
	}
}

/**
 * A zip file.
 *
 * @param array $files Name => content. A number = so many MB of the letter a, made in portions.
 * @param bool  $large With the numbers for a large zip (zip64).
 * @return string
 */
function opens_zip( $files, $large = false ) {
	$out  = '';
	$list = '';
	foreach ( $files as $name => $text ) {
		if ( is_int( $text ) ) {
			$z    = deflate_init( ZLIB_ENCODING_RAW );
			$h    = hash_init( 'crc32b' );
			$pack = '';
			for ( $i = $text; $i; $i-- ) {
				$one   = str_repeat( 'a', MB_IN_BYTES );
				$pack .= deflate_add( $z, $one, 1 === $i ? ZLIB_FINISH : ZLIB_NO_FLUSH );
				hash_update( $h, $one );
			}
			$sum  = hexdec( hash_final( $h ) );
			$size = $text * MB_IN_BYTES;
		} else {
			$pack = gzdeflate( $text );
			$sum  = crc32( $text );
			$size = strlen( $text );
		}
		$from  = strlen( $out );
		$out  .= "PK\x03\x04" . pack( 'vvvvvVVVvv', 20, 0, 8, 0, 0, $sum, strlen( $pack ), $size, strlen( $name ), 0 ) . $name . $pack;
		$extra = $large ? pack( 'vvPPP', 1, 24, $size, strlen( $pack ), $from ) : '';
		$list .= "PK\x01\x02" . pack( 'vvvvvvVVVvvvvvVV', 20, 20, 0, 8, 0, 0, $sum, $large ? 0xFFFFFFFF : strlen( $pack ), $large ? 0xFFFFFFFF : $size, strlen( $name ), strlen( $extra ), 0, 0, 0, 0, $large ? 0xFFFFFFFF : $from ) . $name . $extra;
	}
	$n   = count( $files );
	$end = '';
	if ( $large ) {
		$end = "PK\x06\x06" . pack( 'PvvVVPPPP', 44, 45, 45, 0, 0, $n, $n, strlen( $list ), strlen( $out ) ) . "PK\x06\x07" . pack( 'VPV', 0, strlen( $out ) + strlen( $list ), 1 );
	}
	return $out . $list . $end . "PK\x05\x06" . pack( 'vvvvVVv', 0, 0, $large ? 0xFFFF : $n, $large ? 0xFFFF : $n, $large ? 0xFFFFFFFF : strlen( $list ), $large ? 0xFFFFFFFF : strlen( $out ), 0 );
}

/**
 * A database as UpdraftPlus writes it: several packed pieces, one behind the other.
 *
 * @param array  $tables Names without the start.
 * @param string $end    Last lines.
 * @return string
 */
function opens_db( $tables = array( 'options', 'users', 'usermeta', 'posts', 'postmeta', 'terms', 'x_log' ), $end = "/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;\n/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n", $wp = 'wp_' ) {
	$out = gzencode( "# WordPress MySQL database backup\n# Table prefix: wp_\n" );
	foreach ( $tables as $t ) {
		$out .= gzencode( "\n# Table: `$wp$t`\n\nDROP TABLE IF EXISTS `$wp$t`;\n\nCREATE TABLE `$wp$t` (\n  `id` int\n) ENGINE=InnoDB ;\n" );
		$out .= gzencode( " \nINSERT INTO `$wp$t` VALUES (1, 'a\\nCREATE TABLE `wp_fake` (');\n# End of data contents of table `wp_$t`\n" );
	}
	return $out . gzencode( $end );
}

/**
 * A website with backups.
 *
 * @param array $sets Days ago => part => content of its files, or array( size ) for a file that is not on the server.
 */
function opens_site( $sets ) {
	wipe( WP_CONTENT_DIR . '/updraft' );
	mkdir( WP_CONTENT_DIR . '/updraft', 0777, true );
	$list = array();
	foreach ( $sets as $days => $parts ) {
		$b = array( 'nonce' => 'abc', 'service' => array( 'none' ) );
		foreach ( $parts as $part => $files ) {
			foreach ( array_values( (array) $files ) as $n => $text ) {
				$name = "backup_$days" . "_$part" . ( $n ? $n + 1 : '' ) . ( 0 === strpos( $part, 'db' ) ? '.gz' : '.zip' );
				if ( is_int( $text ) ) {
					$b['service'] = array( 's3' );
				} else {
					file_put_contents( WP_CONTENT_DIR . "/updraft/$name", $text );
				}
				$b[ $part . ( $n ? $n : '' ) . '-size' ] = is_int( $text ) ? $text : strlen( $text );
				'db' === $part ? $b['db'] = $name : $b[ $part ][] = $name;
			}
		}
		$list[ strtotime( '2026-12-20 03:00 UTC' ) - $days * DAY_IN_SECONDS ] = $b;
	}
	$GLOBALS['options'] = array( 'updraft_backup_history' => $list, 'active_plugins' => array( 'updraftplus/updraftplus.php' ) );
	foreach ( array( 'plugins', 'themes', 'others' ) as $part ) {
		$GLOBALS['options'][ "updraft_include_$part" ] = 0;
	}
}

/**
 * More backups for the same website, of so many days before now.
 *
 * @param array $sets As in opens_site().
 */
function opens_later( $sets ) {
	foreach ( $sets as $days => $parts ) {
		$b = array( 'nonce' => 'abc', 'service' => array( 'none' ) );
		foreach ( $parts as $part => $text ) {
			$name = "later_$days" . "_$part" . ( 'db' === $part ? '.gz' : '.zip' );
			is_int( $text ) ? $b['service'] = array( 's3' ) : file_put_contents( WP_CONTENT_DIR . "/updraft/$name", $text );
			$b[ $part . '-size' ] = is_int( $text ) ? $text : strlen( $text );
			$b[ $part ]           = 'db' === $part ? $name : array( $name );
		}
		$GLOBALS['options']['updraft_backup_history'][ time() - $days * DAY_IN_SECONDS ] = $b;
	}
	krsort( $GLOBALS['options']['updraft_backup_history'] );
}

/**
 * Look, in one request or in very short ones.
 *
 * @param bool $slow A new request after each piece.
 * @return array Ids => status, title, detail, unknown. Plus n = requests.
 */
function opens_look( $slow = false ) {
	$job = new GuardNgin_Job();
	$n   = 0;
	do {
		GuardNgin_Job::clock( $slow ? 0 : null );
		$job->data = json_decode( json_encode( $job->data ), true ); // Only what can be saved.
		$items     = GuardNgin_Check_Backup::opens( $job );
	} while ( null === $items && ++$n < 500 );
	GuardNgin_Job::clock( null );
	$out = array( 'n' => $n );
	foreach ( (array) $items as $i ) {
		$out[ $i['id'] ] = array( $i['status'], $i['title'], $i['detail'], isset( $i['unknown'] ) ? $i['unknown'] : '' );
	}
	return $out;
}

/** Many small files. */
function opens_many( $n, $large = false ) {
	$files = array();
	for ( $i = 0; $i < $n; $i++ ) {
		$files[ "uploads/2026/$i.txt" ] = str_repeat( "line $i\n", 50 );
	}
	return opens_zip( $files, $large );
}

group( 'opens: a whole backup', static function () {
	$zip = opens_many( 40 );
	opens_site( array( 1 => array( 'db' => opens_db(), 'uploads' => array( $zip, opens_many( 1 ) ) ) ) );
	$i = opens_look();
	same( 'whole', array( 'ok', 'The newest complete backup can be opened', 'Backup of ' . wp_date( 'Y-m-d H:i', strtotime( '2026-12-19 03:00 UTC' ) ) . '. Opened: 3 of 3 files. The database has 7 tables and is complete to its last line. GuardNgin reads the list of files in every part and a few of the files, not all of them.', '' ), $i['backup-opens'] );
	same( 'in one request', 0, $i['n'] );
	$slow = opens_look( true );
	same( 'in many short requests the same', array( true, $i['backup-opens'][0] ), array( $slow['n'] > 5, 'ok' ) );
	opens_site( array( 1 => array( 'db' => opens_db(), 'uploads' => opens_many( 9, true ) ) ) );
	same( 'a zip with the numbers of a large one', 'ok', opens_look()['backup-opens'][0] );
	// Its own end has the real numbers too, as some programs write it.
	$both = opens_many( 9, true );
	$real = unpack( 'Pn/Plen/Pfrom', substr( $both, strpos( $both, "PK\x06\x06" ) + 32, 24 ) );
	opens_site( array( 1 => array( 'db' => opens_db(), 'uploads' => substr( $both, 0, -14 ) . pack( 'vvVVv', 9, 9, $real['len'], $real['from'], 0 ) ) ) );
	same( 'both ends', 'ok', opens_look()['backup-opens'][0] );
	if ( class_exists( 'ZipArchive' ) ) {
		$z = new ZipArchive();
		$z->open( ABSPATH . 'real.zip', ZipArchive::CREATE );
		$z->addEmptyDir( 'uploads' );
		$z->addFromString( 'uploads/a.txt', str_repeat( 'abc', 9000 ) );
		$z->addFromString( 'uploads/b.jpg', implode( '', array_map( static function ( $n ) {
			return md5( (string) $n, true );
		}, range( 1, 1875 ) ) ) );
		$z->setCompressionName( 'uploads/b.jpg', ZipArchive::CM_STORE );
		$z->close();
		opens_site( array( 1 => array( 'db' => opens_db(), 'uploads' => file_get_contents( ABSPATH . 'real.zip' ) ) ) );
		unlink( ABSPATH . 'real.zip' );
		same( 'a zip of PHP itself', 'ok', opens_look()['backup-opens'][0] );
	}
	// Older versions of UpdraftPlus ended with another line, and nothing in uploads is no fault of a zip.
	opens_site( array( 1 => array( 'db' => opens_db( array( 'options', 'users', 'usermeta', 'posts', 'postmeta', 'terms' ), "/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;\n" ), 'uploads' => $zip ) ) );
	same( 'an older last line', 'ok', opens_look()['backup-opens'][0] );
	$GLOBALS['options']['active_plugins'] = array();
	same( 'without UpdraftPlus nothing', array( 'n' => 0 ), opens_look() );
	opens_site( array() );
	same( 'no backup: another point says it', array( 'n' => 0 ), opens_look() );
} );

group( 'opens: damaged', static function () {
	$zip  = opens_many( 40 );
	$db   = opens_db();
	$mid  = static function ( $text, $from, $new ) {
		return substr( $text, 0, $from ) . $new . substr( $text, $from + strlen( $new ) );
	};
	$say  = static function ( $sets, $slow = false ) {
		opens_site( array( 1 => $sets ) );
		$i = opens_look( $slow )['backup-opens'];
		return 'ask' === $i[0] ? preg_replace( '~^.*?\d\d:\d\d\. (.*?)\. The website cannot.*$~s', '$1', $i[2] ) : $i[0];
	};
	$name = 'images and other uploads: ';
	foreach ( array(
		'cut off'                            => array( substr( $zip, 0, -100 ), 'the end of the file is missing' ),
		'only its start'                     => array( substr( $zip, 0, 300 ), 'the end of the file is missing' ),
		'not a zip'                          => array( str_repeat( '<html>Error 500</html>', 90 ), 'the end of the file is missing' ),
		'a piece in the middle is gone'      => array( substr( $zip, 0, 500 ) . substr( $zip, 900 ), 'a part of the file is missing' ),
		'the first file has other bytes'     => array( $mid( $zip, 60, 'XXXX' ), 'files in it are damaged' ),
		'the start of the first file is odd' => array( $mid( $zip, 0, 'XXXX' ), 'files in it are damaged' ),
		'the list is overwritten'            => array( $mid( $zip, strlen( $zip ) - 800, str_repeat( "\0", 100 ) ), 'the list of its files is damaged' ),
		'nothing in it'                      => array( opens_zip( array() ), 'the file is empty' ),
	) as $what => $x ) {
		same( "zip: $what", $name . $x[1], $say( array( 'db' => $db, 'uploads' => $x[0] ) ) );
		same( "zip: $what, in short requests", $name . $x[1], $say( array( 'db' => $db, 'uploads' => $x[0] ), true ) );
	}
	$note = substr( $zip, 0, -2 ) . pack( 'v', 5 ) . 'hello';
	same( 'a zip with a note at its end', 'ok', $say( array( 'db' => $db, 'uploads' => $note ) ) );
	same( 'and cut off in the note', $name . 'the end of the file is missing', $say( array( 'db' => $db, 'uploads' => substr( $note, 0, -2 ) ) ) );
	same( 'more files in the list than its end says', $name . 'the list of its files is damaged', $say( array( 'db' => $db, 'uploads' => $mid( $zip, strlen( $zip ) - 14, pack( 'vv', 39, 39 ) ) ) ) );
	same( 'a file does not fit its sum', $name . 'files in it are damaged', $say( array( 'db' => $db, 'uploads' => $mid( $zip, strpos( $zip, "PK\x01\x02" ) + 16, 'XXXX' ) ) ) );
	same( 'database: the options are empty', 'database: without the main tables options', $say( array( 'db' => gzencode( "\nCREATE TABLE `wp_options` (\n" ) . opens_db( array( 'users', 'usermeta', 'posts', 'postmeta', 'terms' ) ), 'uploads' => $zip ) ) );
	$large = opens_many( 9, true );
	same( 'a large zip without its second end', $name . 'the list of its files is damaged', $say( array( 'db' => $db, 'uploads' => $mid( $large, strlen( $large ) - 42, 'XXXX' ) ) ) );
	foreach ( array(
		'cut off'                  => array( substr( $db, 0, -40 ), 'its end is missing' ),
		'half'                     => array( substr( $db, 0, (int) ( strlen( $db ) / 2 ) ), 'its end is missing' ),
		'a hole in the middle'     => array( $mid( $db, (int) ( strlen( $db ) / 2 ), str_repeat( 'X', 60 ) ), 'its end is missing' ),
		'UpdraftPlus was stopped'  => array( opens_db( array( 'options', 'users', 'usermeta', 'posts', 'postmeta', 'terms' ), "\n" ), 'its end is missing' ),
		'main tables are missing'  => array( opens_db( array( 'options', 'users', 'usermeta', 'terms', 'fake' ) ), 'without the main tables posts, postmeta' ),
		'of another website'       => array( opens_db( array( 'options', 'posts' ), "/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n", 'xx_' ), 'without the main tables options, posts, postmeta, users, usermeta, terms' ),
	) as $what => $x ) {
		same( "database: $what", 'database: ' . $x[1], $say( array( 'db' => $x[0], 'uploads' => $zip ) ) );
	}
	same( 'two of them', 'images and other uploads: the end of the file is missing, database: its end is missing', $say( array( 'uploads' => array( $zip, substr( $zip, 0, 300 ) ), 'db' => substr( $db, 0, 300 ) ) ) );
	opens_site( array( 1 => array( 'uploads' => array( $zip, substr( $zip, 0, 300 ) ), 'db' => substr( $db, 0, 300 ) ) ) );
	$i = opens_look()['backup-opens'];
	same( 'the title has the number and no name', array( 'ask', 'Damaged files in the newest backup: 2', '' ), array( $i[0], $i[1], $i[3] ) );
	// Only the newest complete one counts, and the older ones are not looked at.
	opens_site( array( 1 => array( 'db' => $db, 'uploads' => $zip ), 8 => array( 'db' => 'x', 'uploads' => 'y' ) ) );
	same( 'an older one is damaged', 'ok', opens_look()['backup-opens'][0] );
} );

group( 'opens: what nobody can look at here', static function () {
	$zip = opens_many( 5 );
	opens_site( array( 1 => array( 'db' => 5000, 'uploads' => 90000 ) ) );
	same( 'in the cloud', array( 'info', 'The newest backup could not be opened here', 'never' ), array_values( array_diff_key( opens_look()['backup-opens'], array( 2 => 1 ) ) ) );
	opens_site( array( 1 => array( 'db' => opens_db(), 'uploads' => 90000 ) ) );
	$i = opens_look()['backup-opens'];
	same( 'a part in the cloud', array( 'A part of the newest backup could not be opened here', 'never', 1, 1 ), array( $i[1], $i[3], substr_count( $i[2], 'Not on this server: 1 of 2 files' ), substr_count( $i[2], 'complete to its last line' ) ) );
	opens_site( array( 1 => array( 'db' => opens_db(), 'uploads' => $zip ) ) );
	$list = $GLOBALS['options']['updraft_backup_history'];
	$time = key( $list );
	rename( WP_CONTENT_DIR . '/updraft/backup_1_db.gz', WP_CONTENT_DIR . '/updraft/backup_1_db.gz.crypt' );
	$GLOBALS['options']['updraft_backup_history'][ $time ]['db'] = 'backup_1_db.gz.crypt';
	$i = opens_look()['backup-opens'];
	same( 'with a password', array( 'info', 'never', 1 ), array( $i[0], $i[3], substr_count( $i[2], 'locked with a password' ) ) );
	// The paid version adds files later, and saves other databases.
	opens_site( array( 1 => array( 'db' => opens_db(), 'uploads' => $zip ) ) );
	file_put_contents( WP_CONTENT_DIR . '/updraft/backup_1_uploads2.zip', substr( $zip, 0, 200 ) );
	file_put_contents( WP_CONTENT_DIR . '/updraft/db1.gz', opens_db( array( 'shop' ) ) );
	$GLOBALS['options']['updraft_backup_history'][ $time ]['db1']              = 'db1.gz';
	same( 'another database needs no tables of WordPress', array( 'ok', 1 ), array( opens_look()['backup-opens'][0], substr_count( opens_look()['backup-opens'][2], '3 of 3 files. The database has 7 tables' ) ) );
	$GLOBALS['options']['updraft_backup_history'][ $time ]['uploads'][5]    = 'backup_1_uploads2.zip';
	same( 'a file that came later is looked at too', 'Damaged files in the newest backup: 1', opens_look()['backup-opens'][1] );
	// UpdraftPlus made a new backup and deleted the old one while GuardNgin was reading.
	opens_site( array( 3 => array( 'db' => opens_db(), 'uploads' => opens_many( 40 ) ) ) );
	$job = new GuardNgin_Job();
	GuardNgin_Job::clock( 0 );
	GuardNgin_Check_Backup::opens( $job );
	opens_site( array( 1 => array( 'db' => opens_db(), 'uploads' => $zip ) ) );
	GuardNgin_Job::clock( null );
	$i = GuardNgin_Check_Backup::opens( $job );
	same( 'a new one in between', array( 'ok', 1, 1 ), array( $i[0]['status'], substr_count( $i[0]['detail'], '2 of 2 files' ), substr_count( $i[0]['detail'], 'Backup of ' . wp_date( 'Y-m-d', strtotime( '2026-12-19 03:00 UTC' ) ) ) ) );
	// A database that needs more time than a request has.
	opens_site( array( 1 => array( 'db' => gzencode( str_repeat( str_repeat( 'x', 99 ) . "\n", 9000 ) ) . opens_db(), 'uploads' => $zip ) ) );
	$i = opens_look( true );
	same( 'too long', array( 'info', 'never', 1 ), array( $i['backup-opens'][0], $i['backup-opens'][3], substr_count( $i['backup-opens'][2], 'could not be read to its end in the time of one request' ) ) );
	same( 'and with more time not', 'ok', opens_look()['backup-opens'][0] );
	$job = new GuardNgin_Job();
	GuardNgin_Job::clock( 0 );
	$i = GuardNgin_Check_Backup::opens( $job );
	GuardNgin_Job::clock( null );
	same( 'the end of a request: once more with a whole one', array( null, 'ok' ), array( $i, GuardNgin_Check_Backup::opens( $job )[0]['status'] ) );
} );

group( 'opens: memory', static function () {
	// 60 MB of text in a small file, and a zip with a file that says it is small and is not.
	$db = str_repeat( gzencode( str_repeat( "INSERT INTO `wp_options` VALUES (1, '" . str_repeat( 'a', 1000 ) . "');\n", 6000 ) ), 10 ) . opens_db();
	opens_site( array( 1 => array( 'db' => $db, 'uploads' => opens_many( 3000 ) ) ) );
	unset( $db );
	gc_collect_cycles();
	$from = memory_get_usage();
	if ( function_exists( 'memory_reset_peak_usage' ) ) {
		memory_reset_peak_usage();
		$i = opens_look();
		same( 'less than 12 MB', array( 'ok', true ), array( $i['backup-opens'][0], memory_get_peak_usage() - $from < 12 * MB_IN_BYTES ) );
	}
	$bomb = opens_zip( array( 'a.txt' => 30 ) );
	$p    = strpos( $bomb, "PK\x01\x02" );
	$bomb = substr( $bomb, 0, 22 ) . pack( 'V', 100 ) . substr( $bomb, 26, $p - 2 ) . pack( 'V', 100 ) . substr( $bomb, $p + 28 );
	$from = memory_get_usage();
	opens_site( array( 1 => array( 'db' => opens_db(), 'uploads' => $bomb ) ) );
	unset( $bomb );
	same( 'a file that is larger than it says', 1, substr_count( opens_look()['backup-opens'][2], 'files in it are damaged' ) );
} );

/** UpdraftPlus, as far as GuardNgin calls it. */
class UpdraftPlus_Backup_History {
	/** Does the database keep it? @var bool */
	public static $works = true;
	/** Does PHP stop right after it? @var bool */
	public static $stop = false;
	/** join 160: for the part "return". */
	public static function rebuild() {
		$GLOBALS['rtn_rebuilt'] = ( $GLOBALS['rtn_rebuilt'] ?? 0 ) + 1;
		update_option( 'updraft_backup_history', array( 1 => array() ) );
	}
	public static function get_history() {
		return $GLOBALS['options']['updraft_backup_history'];
	}
	public static function save_history( $list ) {
		self::$works && $GLOBALS['options']['updraft_backup_history'] = $list;
		if ( self::$stop ) {
			throw new Exception( 'stopped' );
		}
	}
}

group( 'opens: a new backup by itself', static function () {
	$N     = 'GuardNgin_Backup_New';
	$call  = 'updraft_backupnow_backup_all';
	// As in WordPress: the timer of a backup that is at work has values of its own, and wp_next_scheduled() without them does not find it.
	$resume = array( 'updraft_backup_resume' => array( 'x' => array( 'schedule' => false, 'args' => array( 1, 'abcdef123456' ) ) ) );
	$zip   = opens_many( 5 );
	$bad   = array( 'db' => substr( opens_db(), 0, 200 ), 'uploads' => $zip );
	$good  = array( 'db' => opens_db(), 'uploads' => $zip );
	$at    = time();
	$before             = isset( $GLOBALS['uploads'] ) ? $GLOBALS['uploads'] : null;
	$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads-opens';
	wipe( $GLOBALS['uploads'] );
	mkdir( $GLOBALS['uploads'], 0777, true );
	$start = static function ( $sets ) use ( $call ) {
		opens_site( array() );
		opens_later( $sets );
		$GLOBALS['hooks'][ $call ][10] = array( array( 'x', 1 ) );
		$GLOBALS['cron']               = array();
	};
	$run   = static function ( $id = 'backup-opens' ) {
		$items = GuardNgin_Runner::step( 'backup', 'backup-opens' === $id ? 'opens' : 'run', new GuardNgin_Job() );
		foreach ( $items as $i ) {
			if ( $id === $i['id'] ) {
				return $i;
			}
		}
		return null;
	};
	$last  = static function () {
		$log = GuardNgin_Fixes::log();
		return $log ? array( end( $log )['ok'], end( $log )['message'] ) : null;
	};
	$marks = static function () {
		$out = array();
		foreach ( $GLOBALS['options']['updraft_backup_history'] as $b ) {
			$out[] = empty( $b['always_keep'] ) ? 0 : 1;
		}
		return $out;
	};
	// The newest is damaged, the one before is good.
	$start( array( 5 => $bad, 12 => $good ) );
	$i = $run();
	same( 'new: GuardNgin does it', array( 'fix', 'backup-new' ), array( $i['status'], $i['fix'] ) );
	$r = GuardNgin_Fixes::apply( 'backup-new', 'automatic' );
	same( 'new: planned', array( true, true ), array( $r['ok'], isset( $GLOBALS['cron'][ $call ] ) ) );
	same( 'new: in the night or at once, never in the past', true, $GLOBALS['cron'][ $call ] >= $at );
	// lane backup: a damaged one is known from now on. It gets no mark, and its point is the one about the newest backup.
	same( 'new: UpdraftPlus may not push out the good older one', array( 0, 1 ), $marks() );
	same( 'new: until then no person is asked', array( 'info', 'ok' ), array( $run( 'backup-damaged' )['status'], $run()['status'] ) );
	same( 'new: a second click plans nothing', array( true, 1 ), array( $N::start( false )['ok'], substr_count( $N::start( false )['message'], 'on its way already' ) ) );
	// By day it waits for the night, after a click it does not.
	foreach ( array( 12 => array( true, false ), 2 => array( false, false ) ) as $hour => $waits ) {
		foreach ( array( true, false ) as $n => $auto ) {
			$start( array( 5 => $bad, 12 => $good ) );
			$GLOBALS['zone']                  = sprintf( '%+03d:00', ( $hour - (int) gmdate( 'G' ) + 35 ) % 24 - 11 );
			$GLOBALS['options']['gmt_offset'] = 1;
			$N::start( $auto );
			same( "new: at $hour o'clock, " . ( $auto ? 'by itself' : 'after a click' ), $waits[ $n ], $GLOBALS['cron'][ $call ] > time() + 5 );
		}
	}
	unset( $GLOBALS['zone'] );
	$start( array( 5 => $bad, 12 => $good ) );
	GuardNgin_Fixes::apply( 'backup-new', 'automatic' );
	// It came, and it is good.
	$s         = get_option( $N::STATE );
	$s['time'] = time() - 22 * HOUR_IN_SECONDS;
	update_option( $N::STATE, $s );
	$n = count( GuardNgin_Events::all() );
	opens_later( array( 0 => $good ) );
	same( 'new: good', 'ok', $run()['status'] );
	same( 'new: the marks are gone, and the note', array( array( 0, 0, 0 ), false ), array( $marks(), get_option( $N::STATE ) ) );
	same( 'new: History says it', array( true, 1, $n + 1 ), array( $last()[0], substr_count( $last()[1], 'There is a new complete backup' ), count( GuardNgin_Events::all() ) ) );
	$run();
	same( 'new: only once', $n + 1, count( GuardNgin_Events::all() ) );
	// It came, and it is damaged too.
	$start( array( 5 => $bad, 12 => $good ) );
	$run();
	$N::start( true );
	$s['time'] = time() - 22 * HOUR_IN_SECONDS;
	update_option( $N::STATE, array( 'time' => $s['time'] ) + get_option( $N::STATE ) );
	opens_later( array( 0 => $bad ) );
	$i = $run();
	same( 'new: damaged too, now a person', array( 'ask', '', 1 ), array( $i['status'], $i['fix'], substr_count( $i['detail'], 'The new backup is damaged too.' ) ) );
	same( 'new: the good old one stays', array( 0, 0, 1 ), $marks() );
	same( 'new: said again the next day', 1, substr_count( $run( 'backup-damaged' )['detail'], 'The new backup is damaged too.' ) );
	update_option( $N::STATE, array( 'end' => time() - 8 * DAY_IN_SECONDS ) + get_option( $N::STATE ) );
	same( 'new: tried again after a week', 'fix', $run( 'backup-damaged' )['status'] );
	$N::start( true );
	same( 'new: GuardNgin still knows its first mark', 1, count( get_option( $N::STATE )['keep'] ) );
	// Nothing came of it.
	$start( array( 40 => $good ) );
	$i = $run( 'backup-complete' );
	same( 'old: GuardNgin does it', array( 'fix', 'backup-new' ), array( $i['status'], $i['fix'] ) );
	$N::start( true );
	same( 'old: on its way', 'info', $run( 'backup-complete' )['status'] );
	update_option( $N::STATE, array( 'time' => time() - 21 * HOUR_IN_SECONDS ) + get_option( $N::STATE ) );
	$GLOBALS['cron'][ time() + 60 ] = $resume;
	same( 'old: UpdraftPlus still works on it', 'info', $run( 'backup-complete' )['status'] );
	$GLOBALS['cron'] = array();
	$s               = get_option( $N::STATE );
	GuardNgin_Check_Backup::run();
	same( 'old: the check alone ends nothing', $s, get_option( $N::STATE ) );
	$i               = $run( 'backup-complete' );
	same( 'old: nothing came, now a person', array( 'ask', 1 ), array( $i['status'], substr_count( $i['detail'], 'No complete backup came of it.' ) ) );
	// The first backup of a new UpdraftPlus still works when the round begins: no second one beside it.
	$start( array() );
	$GLOBALS['cron'][ time() + 60 ] = $resume;
	$i = $run( 'backup-complete' );
	$r = $N::start( true );
	same( 'at work: no second one', array( 'info', 0, false, false, false ), array( $i['status'], strpos( $i['detail'], 'UpdraftPlus is making a backup at the moment.' ), $r['ok'], isset( $GLOBALS['cron'][ $call ] ), get_option( $N::STATE ) ) );
	$start( array() );
	$GLOBALS['cron'][ time() - 2 * DAY_IN_SECONDS ] = $resume;
	same( 'at work: a timer that nobody calls any more does not count', 'fix', $run( 'backup-complete' )['status'] );
	// None at all.
	$start( array() );
	same( 'none: GuardNgin does it', 'fix', $run( 'backup-complete' )['status'] );
	// UpdraftPlus has its own one planned: wait for that, once.
	$start( array( 40 => $good ) );
	$GLOBALS['options']['updraft_interval'] = 'weekly';
	$GLOBALS['options']['updraft_interval_database'] = 'weekly';
	$GLOBALS['cron']['updraft_backup'] = time() + 5 * HOUR_IN_SECONDS;
	$r = $N::start( true );
	same( 'planned: no second one', array( true, false, 1 ), array( $r['ok'], isset( $GLOBALS['cron'][ $call ] ), substr_count( $r['message'], 'UpdraftPlus makes the next backup by itself' ) ) );
	update_option( $N::STATE, array( 'time' => time() - 21 * HOUR_IN_SECONDS ) + get_option( $N::STATE ) );
	same( 'planned: it did not come, so GuardNgin starts one', 'fix', $run( 'backup-complete' )['status'] );
	$N::start( true );
	same( 'planned: and does not wait for the next planned one', true, isset( $GLOBALS['cron'][ $call ] ) );
	// The mark for the older ones is not kept: then no new one, it could push out the last good one.
	$start( array( 5 => $bad, 12 => $good ) );
	UpdraftPlus_Backup_History::$works = false;
	$r = $N::start( true );
	UpdraftPlus_Backup_History::$works = true;
	same( 'no mark, no backup', array( false, false, false ), array( $r['ok'], isset( $GLOBALS['cron'][ $call ] ), get_option( $N::STATE ) ) );
	// Not enough space. The list says how large the last one was.
	$start( array( 40 => array( 'db' => $good['db'], 'uploads' => 900000 * MB_IN_BYTES * 100 ) ) );
	$i = $run( 'backup-complete' );
	same( 'no space: a person', array( 'ask', 1 ), array( $i['status'], substr_count( $i['detail'], 'GuardNgin did not start a new backup by itself: it needs about' ) ) );
	same( 'no space: also not after a click', false, $N::start( false )['ok'] );
	// The disk has space, but the account has less: the file of the proof cannot become large enough. Nothing is started then.
	$disk = static function ( $most, $speed = 0 ) {
		return new class( $most, $speed ) {
			public $most, $speed, $n = 0, $clock = 0, $names = array(), $stop = false, $lies = false;
			public function __construct( $most, $speed ) {
				$this->most  = $most;
				$this->speed = $speed;
			}
			public function now() {
				return $this->clock;
			}
			public function write( $f, $part ) {
				if ( $this->stop ) {
					throw new Error( 'PHP stops here.' );
				}
				$this->names  = array_values( array_map( 'basename', array_filter( glob( $GLOBALS['uploads'] . '/guardngin-space*' ), 'is_file' ) ) );
				$this->n     += strlen( $part );
				$this->clock += $this->speed ? strlen( $part ) / $this->speed : 0;
				return $this->lies || ( $this->n <= $this->most && ftruncate( $f, $this->n ) );
			}
		};
	};
	$tmp   = wp_get_upload_dir()['basedir'] . GuardNgin_Old_Pictures::TMP;
	$large = array( 40 => array( 'db' => $good['db'], 'uploads' => 200 * MB_IN_BYTES ) );
	foreach ( array(
		'too little for the account'   => array( $large, 100 * MB_IN_BYTES, 0, false, 'there is not enough space left for it in this hosting account' ),
		'enough'                       => array( $large, 1000 * MB_IN_BYTES, 0, true, '' ),
		'a slow disk: nobody knows'    => array( $large, 1000 * MB_IN_BYTES, 2 * MB_IN_BYTES, true, 'GuardNgin cannot see how much space is left for it in this hosting account.' ),
		'a very large backup: nobody knows' => array( array( 40 => array( 'db' => $good['db'], 'uploads' => 3000 * MB_IN_BYTES ) ), 9000 * MB_IN_BYTES, 0, true, 'GuardNgin cannot see how much space is left for it in this hosting account.' ),
		'no backup to compare with'    => array( array(), 9000 * MB_IN_BYTES, 0, true, 'GuardNgin cannot see how much space is left for it in this hosting account.' ),
	) as $name => $one ) {
		$start( $one[0] );
		GuardNgin_Old_Pictures::$disk = $disk( $one[1], $one[2] );
		$r     = $N::start( true );
		$wrote = GuardNgin_Old_Pictures::$disk->n;
		$time  = GuardNgin_Old_Pictures::$disk->clock;
		same( "space, $name: the file has no name while it grows, so nothing can stay behind", array(), GuardNgin_Old_Pictures::$disk->names );
		GuardNgin_Old_Pictures::$disk = null;
		same( "space, $name", array( $one[3], $one[3] ), array( $r['ok'], isset( $GLOBALS['cron'][ $call ] ) ) );
		same( "space, $name: it says so", $one[4] ? 1 : 0, substr_count( $r['message'], $one[4] ? $one[4] : 'space' ) );
		same( "space, $name: never more than 500 MB or 11 seconds, and nothing is left", array( true, true, false ), array( $wrote <= 501 * MB_IN_BYTES, $time <= 11, is_file( $tmp ) ) );
		if ( ! $one[3] ) {
			$i = $run( 'backup-complete' );
			same( "space, $name: no mark, and now a person", array( array( 0 ), 'ask', 1 ), array( $marks(), $i['status'], substr_count( $i['detail'], 'There is not enough space left for it in this hosting account.' ) ) );
		}
	}
	// The newest one is damaged, the older one is good, and there is no space: the old one does not count as the new one.
	$start( array( 3 => $good, 12 => $good ) );
	file_put_contents( WP_CONTENT_DIR . '/updraft/later_3_uploads.zip', 'x' );
	clearstatcache();
	GuardNgin_Old_Pictures::$disk = $disk( 0 );
	$N::start( true );
	GuardNgin_Old_Pictures::$disk = null;
	$run();
	same( 'space: a person learns it', array( 'ask', 1 ), array( $run( 'backup-damaged' )['status'], substr_count( $run( 'backup-damaged' )['detail'], 'There is not enough space left' ) ) );
	update_option( $N::STATE, array( 'end' => time() - 8 * DAY_IN_SECONDS ) + get_option( $N::STATE ) );
	same( 'space: a week later GuardNgin tries it again', 'fix', $run( 'backup-damaged' )['status'] );
	opens_later( array( 0 => $good ) );
	$run();
	same( 'space: a person made a good one', array( false, null ), array( get_option( $N::STATE ), $run( 'backup-damaged' ) ) );
	// UpdraftPlus makes its own one soon: nothing is written for that.
	$start( $large );
	$GLOBALS['options']['updraft_interval'] = $GLOBALS['options']['updraft_interval_database'] = 'weekly';
	$GLOBALS['cron']['updraft_backup']      = time() + 5 * HOUR_IN_SECONDS;
	GuardNgin_Old_Pictures::$disk = $disk( 0 );
	same( 'space: its own one comes anyway', array( true, 0 ), array( $N::start( true )['ok'], GuardNgin_Old_Pictures::$disk->n ) );
	GuardNgin_Old_Pictures::$disk = null;
	// The work with the old pictures measures at this moment: its file stays, and nobody says that there is no space.
	$start( $large );
	file_put_contents( $tmp, 'x' );
	$r = $N::start( true );
	same( 'space: somebody else is measuring', array( true, 1, 'x' ), array( $r['ok'], substr_count( $r['message'], 'GuardNgin cannot see how much space is left' ), file_get_contents( $tmp ) ) );
	@unlink( $tmp );
	// A real file on the real disk.
	$start( array( 3 => $good ) );
	$r = $N::start( true );
	same( 'space: a real file', array( true, 0, array() ), array( $r['ok'], substr_count( $r['message'], 'space' ), glob( $GLOBALS['uploads'] . '/guardngin-space*' ) ) );
	// PHP hears that all is written, and the file is not that large.
	$start( $large );
	GuardNgin_Old_Pictures::$disk       = $disk( 0 );
	GuardNgin_Old_Pictures::$disk->lies = true;
	same( 'space: only the size of the file counts', false, $N::start( true )['ok'] );
	// Left by a PHP that was killed in the short moment in which the file has a name. It is empty.
	touch( $GLOBALS['uploads'] . $N::TMP );
	$start( $large );
	GuardNgin_Old_Pictures::$disk = $disk( 1000 * MB_IN_BYTES );
	$N::start( true );
	same( 'space: an empty file of a killed PHP does not matter', array( array(), array() ), array( GuardNgin_Old_Pictures::$disk->names, glob( $GLOBALS['uploads'] . '/guardngin-space*' ) ) );
	// A server on which the name of an open file cannot be deleted: a folder has this name here.
	mkdir( $GLOBALS['uploads'] . $N::TMP );
	foreach ( array( 'enough' => 1000, 'too little' => 100 ) as $name => $most ) {
		$start( $large );
		GuardNgin_Old_Pictures::$disk = $disk( $most * MB_IN_BYTES );
		$r     = $N::start( true );
		$names = GuardNgin_Old_Pictures::$disk->names;
		GuardNgin_Old_Pictures::$disk = null;
		clearstatcache();
		same( "space, the file keeps its name, $name", array( 1000 === $most, array( basename( $tmp ) ), false ), array( $r['ok'], $names, is_file( $tmp ) ) );
		file_put_contents( $tmp, 'x' );
		$N::stopped();
		same( "space, the file keeps its name, $name: at the end of PHP a file of somebody else stays", true, is_file( $tmp ) );
		unlink( $tmp );
		same( "space, the file keeps its name, $name: a timer comes for the case that PHP is killed", true, abs( $GLOBALS['cron'][ GuardNgin_Schedule::FIX_OPEN ] - time() - 180 ) < 5 );
	}
	$start( $large );
	GuardNgin_Old_Pictures::$disk = $disk( 1000 * MB_IN_BYTES );
	GuardNgin_Old_Pictures::$disk->stop = true;
	try {
		$N::start( true );
		same( 'space: PHP stops', true, false );
	} catch ( Error $e ) {
		clearstatcache();
		$there = is_file( $tmp );
		$N::stopped();
		clearstatcache();
		same( 'space: PHP stops with an error in the middle: the file goes at the end', array( true, false ), array( $there, is_file( $tmp ) ) );
	}
	GuardNgin_Old_Pictures::$disk = null;
	rmdir( $GLOBALS['uploads'] . $N::TMP );
	same( 'space: every timer looks for it', 1, preg_match( '~foreach \( array\( GuardNgin_Schedule::HOOK, GuardNgin_Schedule::PART, [^)]*GuardNgin_Schedule::FIX_OPEN[^)]*\) as .{0,250}GuardNgin_Backup_New::sweep\(\);~s', file_get_contents( GUARDNGIN_DIR . 'guardngin.php' ) ) );
	// PHP was killed in the proof.
	foreach ( array( 60 => true, 130 => false, 3600 => false ) as $old => $stays ) {
		file_put_contents( $tmp, 'x' );
		touch( $tmp, time() - $old );
		clearstatcache(); // PHP 7.4 remembers the time.
		3600 === $old ? $run( 'backup-complete' ) : $N::sweep();
		clearstatcache();
		same( "space: a file that was left $old seconds ago", $stays, is_file( $tmp ) );
	}
	@unlink( $tmp );
	// The newest one has a file with another size than UpdraftPlus noted, and the one before is complete.
	$cut = static function ( $days, $part = 'uploads' ) {
		$file = WP_CONTENT_DIR . "/updraft/later_$days" . "_$part" . ( 'db' === $part ? '.gz' : '.zip' );
		file_put_contents( $file, substr( file_get_contents( $file ), 0, -9 ) );
		clearstatcache();
	};
	$start( array( 3 => $good, 12 => $good ) );
	same( 'size: all is well', null, $run( 'backup-damaged' ) );
	$cut( 3 );
	$i = $run( 'backup-damaged' );
	same( 'size: GuardNgin does it', array( 'fix', 'backup-new', 'Damaged files in the newest backup: 1' ), array( $i['status'], $i['fix'], $i['title'] ) );
	same( 'size: which file, and which one is good', 1, preg_match( '~: later_3_uploads\\.zip\\. The website cannot be brought back with it\\. The complete one before it is from ' . wp_date( 'Y-m-d', time() - 12 * DAY_IN_SECONDS ) . '~', $i['detail'] ) );
	same( 'size: said once, and the older one is not called the newest', array( null, 'ok', 'The newest complete backup can be opened' ), array( $run( 'backup-incomplete' ), $run()['status'], $run()['title'] ) );
	$N::start( true );
	same( 'size: planned, and the good one stays', array( true, array( 0, 1 ), 'info' ), array( isset( $GLOBALS['cron'][ $call ] ), $marks(), $run( 'backup-damaged' )['status'] ) );
	update_option( $N::STATE, array( 'time' => time() - 22 * HOUR_IN_SECONDS ) + get_option( $N::STATE ) );
	opens_later( array( 0 => $good ) );
	$run();
	same( 'size: a good one came', array( null, 'Incomplete backups in the list: 1', false, true ), array( $run( 'backup-damaged' ), $run( 'backup-incomplete' )['title'], get_option( $N::STATE ), $last() ? $last()[0] : true ) );
	$start( array( 3 => $good, 12 => $good ) );
	$cut( 3, 'db' );
	$N::start( true );
	update_option( $N::STATE, array( 'time' => time() - 22 * HOUR_IN_SECONDS ) + get_option( $N::STATE ) );
	opens_later( array( 0 => $good ) );
	$cut( 0 );
	same( 'size: the new one too, now a person', array( 'ask', 1 ), array( $run( 'backup-damaged' )['status'], substr_count( $run( 'backup-damaged' )['detail'], 'No complete backup came of it.' ) ) );
	$start( array( 3 => $good, 12 => $good ) );
	$cut( 3 );
	$GLOBALS['cron'][ time() + 60 ] = $resume;
	same( 'size: UpdraftPlus is still working on it', array( null, 'info' ), array( $run( 'backup-damaged' ), $run( 'backup-incomplete' )['status'] ) );
	$start( array( 3 => $good, 12 => $good ) );
	$cut( 12 );
	same( 'size: only an older one: a notice', array( null, 'info' ), array( $run( 'backup-damaged' ), $run( 'backup-incomplete' )['status'] ) );
	$start( array( 3 => array( 'db' => $good['db'] ), 12 => $good ) );
	same( 'size: somebody saved only the database: no damage', array( null, 'info' ), array( $run( 'backup-damaged' ), $run( 'backup-incomplete' )['status'] ) );
	$start( array( 3 => $good, 12 => $good ) );
	unlink( WP_CONTENT_DIR . '/updraft/later_3_uploads.zip' );
	clearstatcache();
	same( 'size: a file is gone, somebody deleted it: no damage', array( null, 'info' ), array( $run( 'backup-damaged' ), $run( 'backup-incomplete' )['status'] ) );
	// The damaged one is some minutes old: it is not the new one, and nobody says that a new one is damaged too.
	$start( array( 0 => $bad, 12 => $good ) );
	$N::start( false );
	same( 'new: the one from a moment ago is not it', 'info', $run()['status'] );
	// The note is lost, and the timer is still there: that time counts, and not a second one.
	$start( array( 5 => $bad ) );
	$GLOBALS['cron'][ $call ] = time() + 5000;
	$N::start( false );
	same( 'new: planned already', array( true, true ), array( $GLOBALS['cron'][ $call ] > time() + 4000, get_option( $N::STATE )['time'] === $GLOBALS['cron'][ $call ] ) );
	// PHP is stopped right after the marks: GuardNgin knows them all the same, and goes on later.
	$start( array( 5 => $bad, 12 => $good ) );
	UpdraftPlus_Backup_History::$stop = true;
	try {
		$N::start( true );
	} catch ( Exception $e ) {
		same( 'killed: after the marks', array( 'stopped', array( 1, 1 ), 2 ), array( $e->getMessage(), $marks(), count( get_option( $N::STATE )['keep'] ) ) );
	}
	UpdraftPlus_Backup_History::$stop = false;
	same( 'killed: nothing is planned', false, isset( $GLOBALS['cron'][ $call ] ) );
	update_option( $N::STATE, array( 'end' => get_option( $N::STATE )['end'] - DAY_IN_SECONDS - 5 ) + get_option( $N::STATE ) );
	same( 'killed: tried again the next day', array( 'fix', true, 2 ), array( $run()['status'], $N::start( true )['ok'], count( get_option( $N::STATE )['keep'] ) ) );
	// GuardNgin is switched off: UpdraftPlus decides again how many it keeps. A mark of a person stays.
	$start( array( 5 => $bad, 12 => $good ) );
	$list                         = $GLOBALS['options']['updraft_backup_history'];
	$first                        = min( array_keys( $list ) );
	$list[ $first ]['always_keep'] = true;
	$GLOBALS['options']['updraft_backup_history'] = $list;
	$N::start( true );
	same( 'off: marked before', array( 2, 1 ), array( array_sum( $marks() ), count( get_option( $N::STATE )['keep'] ) ) );
	$GLOBALS['cron'][ time() + 60 ] = $resume;
	$N::release();
	same( 'off: UpdraftPlus is working, so the marks and the note stay', array( 2, true ), array( array_sum( $marks() ), is_array( get_option( $N::STATE ) ) ) );
	$GLOBALS['cron'] = array( $call => time() + 5000 );
	$N::release();
	same( 'off: the backup that would come without anybody does not start', false, isset( $GLOBALS['cron'][ $call ] ) );
	same( 'off: only the mark of the person is left, and no note', array( 1, true, false ), array( array_sum( $marks() ), $GLOBALS['options']['updraft_backup_history'][ $first ]['always_keep'], get_option( $N::STATE ) ) );
	same( 'off: it is done when GuardNgin is switched off', 1, substr_count( file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-schedule.php' ), 'GuardNgin_Backup_New::release();' ) );
	// UpdraftPlus is not loaded: nothing is promised.
	$start( array( 40 => $good ) );
	unset( $GLOBALS['hooks'][ $call ] );
	same( 'without UpdraftPlus: a person', array( 'ask', false ), array( $run( 'backup-complete' )['status'], $N::start( true )['ok'] ) );
	// In a round by itself the same backup is opened once.
	$start( array( 5 => $good ) );
	$run();
	file_put_contents( WP_CONTENT_DIR . '/updraft/later_5_uploads.zip', str_repeat( 'x', strlen( $zip ) ) );
	GuardNgin_Runner::$timed = true;
	$a = $run()['status'];
	update_option( 'guardngin_backup_look', array( 'at' => time() - 11 * DAY_IN_SECONDS ) + get_option( 'guardngin_backup_look' ) );
	$b = $run()['status'];
	GuardNgin_Runner::$timed = false;
	same( 'again after some days', array( 'ok', 'fix' ), array( $a, $b ) );
	unset( $GLOBALS['hooks'][ $call ] );
	wipe( $GLOBALS['uploads'] );
	$GLOBALS['uploads'] = $before;
	$GLOBALS['cron'] = array();
} );

group( 'opens: much smaller than before', static function () {
	$set = static function ( $db, $uploads ) {
		return array( 'db' => $db * MB_IN_BYTES, 'uploads' => array_map( static function ( $n ) {
			return $n * MB_IN_BYTES;
		}, (array) $uploads ) );
	};
	// Since 1.7.3 another step says it, and only when GuardNgin is there for longer than 30 days. See also test-backup-standard.php.
	$look = static function () {
		$GLOBALS['options'][ GuardNgin_Backup_Smaller::OPTION ] = array( 'first' => time() - 100 * DAY_IN_SECONDS );
		$out = array();
		foreach ( GuardNgin_Backup_Smaller::look( GuardNgin_Check_Backup::sets() )['items'] as $i ) {
			$out[ $i['id'] ] = array( $i['status'], $i['title'], $i['detail'] );
		}
		return $out;
	};
	$say = static function ( $new, $old, $older = null ) use ( $look ) {
		opens_site( array( 1 => $new, 8 => $old ) + ( $older ? array( 15 => $older ) : array() ) );
		$i = $look();
		return isset( $i['backup-smaller'] ) ? preg_replace( '~\. The one before.*$~s', '', $i['backup-smaller'][2] ) : '';
	};
	same( 'the same', '', $say( $set( 20, 400 ), $set( 21, 410 ) ) );
	same( 'the database', 'database 6 MB, before 20 MB', $say( $set( 6, 400 ), $set( 20, 400 ) ) );
	same( 'all files of a part together', 'images and other uploads 400 MB, before 1.2 GB', $say( $set( 20, 400 ), $set( 20, array( 400, 400, 400 ) ) ) );
	same( 'half is not much', '', $say( $set( 10, 200 ), $set( 20, 400 ) ) );
	same( 'a small one says nothing', '', $say( $set( 1, 400 ), $set( 3, 400 ) ) );
	same( 'only the one before counts', '', $say( $set( 6, 400 ), $set( 6, 400 ), $set( 20, 400 ) ) );
	opens_site( array( 1 => $set( 6, 400 ) ) );
	same( 'the first one', false, isset( $look()['backup-smaller'] ) );
	opens_site( array( 1 => $set( 6, 400 ), 8 => $set( 20, 400 ) ) );
	$i = $look()['backup-smaller'];
	same( 'status and title', array( 'ask', 'The newest backup is much smaller than the one before' ), array( $i[0], $i[1] ) );
} );
