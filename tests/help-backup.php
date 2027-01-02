<?php
/**
 * For the tests of the backups: a website with backups on the disk, what cPanel says, and a night.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/help-updraft.php';
if ( ! class_exists( 'WP_CLI' ) && preg_match( '~^\tclass WP_CLI \{.*?^\t\}~ms', file_get_contents( __DIR__ . '/test-where.php' ), $bsp_cli ) ) {
	eval( $bsp_cli[0] ); // phpcs:ignore Squiz.PHP.Eval -- a class of our own tests, when this part runs alone.
}

/**
 * A website with UpdraftPlus and complete backups on the disk. A file of a backup is empty inside but has its size, so it takes no space.
 *
 * @param array $sets    Days ago => MB.
 * @param array $account What cPanel says: limit and use in MB. Null = no answer.
 * @param array $options More options.
 * @param bool  $agree   A person has clicked, or GuardNgin has installed it.
 * @param array $timers  Timers that are planned.
 */
function bsp_site( $sets = array(), $account = null, $options = array(), $agree = false, $timers = array( 'updraft_backup', 'updraft_backup_database' ) ) {
	sup_site( $options, $timers, $agree );
	wipe( GuardNgin_Tools::updraft_dir() );
	mkdir( GuardNgin_Tools::updraft_dir(), 0777, true );
	$GLOBALS['options']['updraft_backup_history'] = array();
	foreach ( $sets as $days => $mb ) {
		bsp_set( $days, $mb );
	}
	bsp_still();
	bsp_account( $account );
}

/** The folder of the backups was changed for the last time when its newest file came. */
function bsp_still() {
	$dir = GuardNgin_Tools::updraft_dir();
	clearstatcache();
	touch( $dir, max( array_map( 'filemtime', glob( "$dir/*" ) ) + array( time() - 400 * DAY_IN_SECONDS ) ) );
	clearstatcache();
}

/** GuardNgin itself has set the standard. There is much space. */
function bsp_four( $sets = array( 1 => 100 ) ) {
	bsp_site( $sets, null, bsp_plan( 'fortnightly', 'fortnightly' ), true );
	bsp_cpanel_mb( 100000, bsp_used( 1000 ) );
	bsp_night();
}

/** Some hours go by for what GuardNgin has noted. */
function bsp_hours( $n ) {
	$s = get_option( GuardNgin_Backup_Space::OPTION );
	foreach ( $s ? array( 'time', 'asked' ) : array() as $name ) {
		$s[ $name ] -= empty( $s[ $name ] ) ? 0 : $n * HOUR_IN_SECONDS;
	}
	$s && update_option( GuardNgin_Backup_Space::OPTION, $s );
}

/**
 * One complete backup more.
 *
 * @param float $days   Days ago.
 * @param int   $mb     Size of all files together.
 * @param bool  $listed Does UpdraftPlus list it?
 * @param array $more   More in its entry.
 * @return array Names of its files.
 */
function bsp_set( $days, $mb, $listed = true, $more = array() ) {
	$time = time() - (int) ( $days * DAY_IN_SECONDS );
	$job  = substr( md5( "job $days" ), 0, 12 );
	$set  = array( 'nonce' => $job, 'service' => array( 'none' ), 'native' => true );
	$out  = array();
	foreach ( array( 'db', 'plugins', 'themes', 'uploads', 'others' ) as $part ) {
		$size = 'uploads' === $part ? max( 1, $mb - 4 ) * MB_IN_BYTES : MB_IN_BYTES;
		$name = 'backup_' . wp_date( 'Y-m-d-Hi', $time ) . '_My_Shop_' . $job . '-' . $part . ( 'db' === $part ? '.gz' : '.zip' );
		bsp_file( $name, $size, $time );
		$set[ $part ]           = 'db' === $part ? $name : array( $name );
		$set[ $part . '-size' ] = $size;
		$out[]                  = $name;
	}
	bsp_still();
	if ( $listed ) {
		$GLOBALS['options']['updraft_backup_history'][ $time ] = $more + $set;
	}
	return $out;
}
function bsp_file( $name, $size, $time ) {
	$file = GuardNgin_Tools::updraft_dir() . '/' . $name;
	$f    = fopen( $file, 'c' );
	ftruncate( $f, $size );
	fclose( $f );
	touch( $file, $time );
	clearstatcache();
	return $file;
}

/** What cPanel answers now: limit and use, or nothing. */
function bsp_account( $a ) {
	$GLOBALS['bsp_asked']        = array();
	GuardNgin_Backup_Space::$run = static function ( $command ) use ( $a ) {
		$GLOBALS['bsp_asked'][] = $command;
		return $a && false !== strpos( $command, 'uapi' ) ? bsp_json( $a[0], $a[1] ) : null;
	};
}
function bsp_json( $limit, $used ) {
	return json_encode( array( 'apiversion' => 3, 'func' => 'get_quota_info', 'module' => 'Quota', 'result' => array( 'data' => array( 'megabyte_limit' => number_format( $limit, 2, '.', '' ), 'megabytes_used' => number_format( $used, 2, '.', '' ), 'inodes_used' => '1' ), 'errors' => null, 'status' => 1 ) ) );
}

/** All points of the part Backup. id => item. */
function bsp_points() {
	return array_column( GuardNgin_Runner::step( 'backup', 'run', new GuardNgin_Job() ), null, 'id' );
}
/** What the next night does: check, then what runs by itself, and check again. */
function bsp_night() {
	for ( $n = 0; $n < 4; $n++ ) {
		$do = array();
		foreach ( bsp_points() as $i ) {
			if ( 'fix' === $i['status'] && 0 === strpos( $i['fix'], 'standard-' ) ) {
				$do[] = $i['fix'];
			}
		}
		if ( ! $do ) {
			return;
		}
		GuardNgin_Fixes::apply( $do[0], 'automatic' );
	}
}
function bsp_keeps() {
	return array( get_option( 'updraft_retain' ), get_option( 'updraft_retain_db' ) );
}
function bsp_note( $name ) {
	return GuardNgin_Backup_Space::state()[ $name ];
}
/** A week goes by: the numbers are old. */
function bsp_week() {
	$s          = get_option( GuardNgin_Backup_Space::OPTION );
	$s['time'] -= 8 * DAY_IN_SECONDS;
	update_option( GuardNgin_Backup_Space::OPTION, $s );
}
/** How much is in use, when so much is not in the folder of the backups. */
function bsp_used( $rest ) {
	return $rest + array_sum( array_map( 'filesize', glob( GuardNgin_Tools::updraft_dir() . '/*' ) ) ) / MB_IN_BYTES;
}
/** A zip with one file that is not packed, large and empty inside. */
function bsp_zip( $file, $mb, $time ) {
	$size = $mb * MB_IN_BYTES;
	$f    = fopen( $file, 'w' );
	fwrite( $f, "PK\x03\x04" . pack( 'vvvvvVVVvv', 20, 0, 0, 0, 0, 0, $size, $size, 1, 0 ) . 'x' );
	ftruncate( $f, 31 + $size );
	fseek( $f, 31 + $size );
	$list = "PK\x01\x02" . pack( 'vvvvvvVVVvvvvvVV', 20, 20, 0, 0, 0, 0, 0, $size, $size, 1, 0, 0, 0, 0, 0, 0 ) . 'x';
	fwrite( $f, $list . "PK\x05\x06" . pack( 'vvvvVVv', 0, 0, 1, 1, strlen( $list ), 31 + $size, 0 ) );
	fclose( $f );
	touch( $file, $time );
	clearstatcache();
}
/** Give the files of the listed backups a real inside, as UpdraftPlus writes it. */
function bsp_real() {
	foreach ( $GLOBALS['options']['updraft_backup_history'] as $time => $b ) {
		foreach ( array( 'db', 'plugins', 'themes', 'uploads', 'others' ) as $part ) {
			$file = GuardNgin_Tools::updraft_dir() . '/' . ( (array) $b[ $part ] )[0];
			if ( 'db' === $part ) {
				file_put_contents( $file, gzencode( "# WordPress\n/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n" ) );
				touch( $file, $time );
			} else {
				bsp_zip( $file, max( 1, (int) ( filesize( $file ) / MB_IN_BYTES ) - 1 ), $time );
			}
			clearstatcache();
			$GLOBALS['options']['updraft_backup_history'][ $time ][ $part . '-size' ] = filesize( $file );
		}
	}
}
/** The step that opens all backups. Gives the number of requests. */
function bsp_open( $slow = false ) {
	$job = new GuardNgin_Job();
	for ( $n = 1; $n < 200; $n++ ) {
		GuardNgin_Job::clock( $slow ? 0 : null );
		$job->data = json_decode( json_encode( $job->data ), true ); // Only what can be saved.
		$items     = GuardNgin_Check_Backup::whole( $job );
		if ( null !== $items ) {
			break;
		}
	}
	GuardNgin_Job::clock( null );
	same( 'the step itself says nothing', array(), $items );
	return $n;
}
/** UpdraftPlus begins a backup, and its log is there before it asks. May it start? */
function bsp_start( $timer, $files, $base, $looked = true ) {
	$began = new ReflectionProperty( 'GuardNgin_Backup_Space', 'began' );
	PHP_VERSION_ID < 80100 && $began->setAccessible( true );
	$began->setValue( null, null );
	$looked && GuardNgin_Backup_Space::begins();
	$time = filemtime( GuardNgin_Tools::updraft_dir() );
	$log  = bsp_file( 'log.fedcba987654.txt', 10, time() );
	touch( GuardNgin_Tools::updraft_dir() );
	$GLOBALS['doing'] = $timer;
	$is               = GuardNgin_Backup_Space::may_start( true, $files, $base );
	$GLOBALS['doing'] = '';
	unlink( $log );
	touch( GuardNgin_Tools::updraft_dir(), $time );
	clearstatcache();
	return $is;
}

/** What UpdraftPlus is set to, in one line. */
function bsp_now() {
	return implode( ' ', array_merge( sup_is( 'updraft_interval', 'updraft_interval_database' ), bsp_keeps() ) );
}
/** Ids of the points that are not fine and not only a number. */
function bsp_open_points() {
	return array_keys( array_filter( bsp_points(), static function ( $i ) {
		return 'ok' !== $i['status'] && ! in_array( $i['id'], array( 'backup-number', 'backup-space' ), true );
	} ) );
}
/** Both schedules and both numbers. */
function bsp_plan( $files, $base, $keep = null, $keep_db = null ) {
	return array( 'updraft_interval' => $files, 'updraft_interval_database' => $base ) + ( null === $keep ? array() : array( 'updraft_retain' => $keep, 'updraft_retain_db' => null === $keep_db ? $keep : $keep_db ) );
}
function bsp_events( $text ) {
	return substr_count( wp_json_encode( GuardNgin_Events::all() ), $text );
}

/**
 * The file of cPanel in the home folder of an account.
 *
 * @param string|null $text Content. Null = no such file.
 * @param float       $days So old.
 * @param string      $name Account, as it stands in the name of the file.
 * @return string Its path.
 */
function bsp_cpanel( $text, $days = 0.02, $name = 'shop' ) {
	$home = ABSPATH . 'home/shop';
	wipe( ABSPATH . 'home' );
	mkdir( "$home/.cpanel/datastore", 0777, true );
	mkdir( "$home/public_html/blog", 0777, true );
	$GLOBALS['bsp_asked']         = array();
	GuardNgin_Backup_Space::$home = array( "$home/public_html/", ABSPATH . 'home' );
	$file                         = "$home/.cpanel/datastore/_Cpanel::Quota.pm__$name";
	if ( null !== $text ) {
		file_put_contents( $file, $text );
		chmod( $file, 0600 );
		touch( $file, time() - (int) ( $days * DAY_IN_SECONDS ) );
	}
	clearstatcache();
	return $file;
}
/** The same with MB. */
function bsp_cpanel_mb( $quota, $used, $days = 0.02 ) {
	$mb = MB_IN_BYTES;
	return bsp_cpanel( wp_json_encode( array( 'data' => array( (int) ( $used * $mb ), $quota * $mb, (int) ( ( $quota - $used ) * $mb ), 39033, null, null ), 'VERSION' => '2.5' ) ), $days );
}
