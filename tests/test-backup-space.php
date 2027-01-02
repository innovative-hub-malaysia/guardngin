<?php
/**
 * Tests of the number of backups: who says how much space the hosting account has, how many fit, when the first one starts and when none may
 * start, how old the newest one may be, damaged ones, and old files that UpdraftPlus does not list any more.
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

/** GuardNgin itself has set 8 and 8, every week. There is much space. */
function bsp_eight( $sets = array( 1 => 100 ) ) {
	bsp_site( $sets, null, bsp_plan( 'weekly', 'weekly' ), true );
	bsp_cpanel_mb( 100000, bsp_used( 1000 ) );
	bsp_night();
}

/** Some hours go by for what GuardNgin has noted. */
function bsp_hours( $n ) {
	$s = get_option( GuardNgin_Backup_Space::OPTION );
	foreach ( $s ? array( 'time', 'asked', 'less', 'fewer' ) : array() as $name ) {
		$s[ $name ] -= empty( $s[ $name ] ) ? 0 : $n * HOUR_IN_SECONDS;
	}
	$s && update_option( GuardNgin_Backup_Space::OPTION, $s );
}

/** cPanel writes the same in two nights, and no backup comes. Gives both numbers after the first one and after the second one. */
function bsp_two( $quota, $used ) {
	$out = array();
	bsp_week();
	foreach ( array( 1, 2 ) as $night ) {
		bsp_cpanel_mb( $quota, $used );
		bsp_hours( 24 );
		bsp_night();
		$out[] = implode( ' ', bsp_keeps() );
	}
	return $out;
}

/** The same, and the backups get older too. */
function bsp_later( $n ) {
	$dir = GuardNgin_Tools::updraft_dir();
	$was = filemtime( $dir );
	$new = array();
	bsp_hours( $n );
	foreach ( glob( $dir . '/*' ) as $file ) {
		touch( $file, filemtime( $file ) - $n * HOUR_IN_SECONDS );
	}
	touch( $dir, $was - $n * HOUR_IN_SECONDS );
	clearstatcache();
	foreach ( get_option( 'updraft_backup_history', array() ) as $time => $set ) {
		$new[ $time - $n * HOUR_IN_SECONDS ] = $set;
	}
	$GLOBALS['options']['updraft_backup_history'] = $new;
}
/** A day later UpdraftPlus has made a new backup. */
function bsp_more( $mb = 100 ) {
	bsp_later( 24 );
	bsp_set( 0.05 + 0.0001 * count( $GLOBALS['options']['updraft_backup_history'] ), $mb );
}
/** Each 13 hours cPanel writes the file anew. @return array Both numbers, each time. */
function bsp_files( $n, $quota, $used ) {
	$out = array();
	while ( $n-- ) {
		bsp_later( 13 );
		bsp_cpanel_mb( $quota, $used );
		bsp_night();
		$out[] = implode( ' ', bsp_keeps() );
	}
	return $out;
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
	return array_column( GuardNgin_Check_Backup::run(), null, 'id' );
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
$bsp_both  = array( 'updraft_interval' => 'weekly', 'updraft_interval_database' => 'weekly' );
$bsp_eight = $bsp_both + array( 'updraft_retain' => '8', 'updraft_retain_db' => '8' );

group( 'backup: how many fit', static function () {
	$S = 'GuardNgin_Backup_Space';
	foreach ( array(
		// Real websites. Quota, used without backups, one complete backup, in MB.
		'A' => array( 11260, 1897, 1600, 4 ),
		'B' => array( 10240, 3941, 245, 8 ),
		'C' => array( 10240, 6076, 1000, 0 ),
		'D' => array( 50000, 40600, 505, 4 ), // 40,600 + 5 x 505 = 43,125. 90% are 45,000.
		'E' => array( 10000, 1876, 240, 8 ),
		'F' => array( 50000, 18700, 1150, 8 ),
		'G' => array( 10240, 5941, 870, 0 ), // 5,941 + 5 x 870 = 10,291. 90% are 9,216.
		'exactly 80%'            => array( 10000, 7100, 100, 8 ),
		'one MB more'            => array( 10000, 7101, 100, 6 ),
		'six, exactly 80%'       => array( 10000, 7300, 100, 6 ),
		'then four'              => array( 10000, 7301, 100, 4 ),
		'four, exactly 90%'      => array( 10000, 8500, 100, 4 ),
		'not even four'          => array( 10000, 8501, 100, 0 ),
		'0 = no limit'           => array( 0, 900000, 5000, 8 ),
	) as $name => $r ) {
		same( "fits: $name", $r[3], $S::fits( $r[0], $r[1], $r[2] ) );
	}
	same( 'fits: no limit, but the disk of the server itself is nearly full', array( 8, 6, 4, 0 ), array( $S::fits( 0, 1, 100, 0, 1000 ), $S::fits( 0, 1, 100, 0, 800 ), $S::fits( 0, 1, 100, 0, 600 ), $S::fits( 0, 1, 100, 0, 500 ) ) );
	same( 'fits: what is there already needs no new space', 8, $S::fits( 0, 1, 100, 800, 120 ) );
	same( 'fits: the copies are in another place, here is only the one that is being made', array( 8, 4, 0 ), array( $S::fits( 10000, 7000, 1000, 0, null, false ), $S::fits( 10000, 7500, 1000, 0, null, false ), $S::fits( 10000, 8500, 1000, 0, null, false ) ) );
	same( 'one step at a time', array( 6, 8, 8, 6, 4, 4, 4, 6 ), array( $S::step( 4, 8 ), $S::step( 6, 8 ), $S::step( 8, 8 ), $S::step( 8, 4 ), $S::step( 6, 4 ), $S::step( 4, 4 ), $S::step( 4, 0 ), $S::step( 8, 0 ) ) );
} );

group( 'backup: who says how much space there is', static function () {
	$S   = 'GuardNgin_Backup_Space';
	$ask = static function ( $answers ) use ( $S ) {
		$GLOBALS['bsp_asked'] = array();
		$S::$run              = static function ( $c, $until ) use ( $answers ) {
			$GLOBALS['bsp_asked'][] = $c;
			$GLOBALS['bsp_wait']    = max( isset( $GLOBALS['bsp_wait'] ) ? $GLOBALS['bsp_wait'] : 0, $until - microtime( true ) );
			foreach ( $answers as $start => $text ) {
				if ( 0 === strpos( $c, $start ) ) {
					return $text;
				}
			}
			return null;
		};
		return $S::account();
	};
	$full = '/usr/local/cpanel/bin/uapi';
	$json = bsp_json( 10240, 3941.5 );
	same( 'cPanel', array( 'from' => 'cpanel', 'quota' => 10240, 'used' => 3942 ), $ask( array( $full => $json ) ) );
	same( 'with its whole path first, and one answer is enough', array( $full . ' --output=json Quota get_quota_info' ), $GLOBALS['bsp_asked'] );
	same( 'its short name', 'cpanel', $ask( array( 'uapi' => $json ) )['from'] );
	same( 'the same without "result"', 10240, $ask( array( 'uapi' => json_encode( json_decode( $json, true )['result'] ) ) )['quota'] );
	same( 'text before it', 10240, $ask( array( 'uapi' => "Some warning\n" . $json ) )['quota'] );
	same( 'no limit', array( 'from' => 'cpanel', 'quota' => 0, 'used' => 12 ), $ask( array( $full => bsp_json( 0, 12 ) ) ) );
	same( 'nonsense is no answer', array( null, null, null, null ), array( $ask( array( $full => '{"result":{"data":{"megabyte_limit":"unlimited","megabytes_used":"5"}}}' ) ), $ask( array( $full => '{"result":{"data":{"megabyte_limit":"100"}}}' ) ), $ask( array( $full => '<html>' ) ), $ask( array( $full => '{"result":{"data":null,"errors":["no"]}}' ) ) ) );
	$quota = "Disk quotas for user shop (uid 1001): \n     Filesystem  blocks   quota   limit   grace   files   quota   limit   grace\n      /dev/sda2  4036608  10485760 10485760           12345       0       0        \n";
	same( 'the program quota, in KB', array( 'from' => 'quota', 'quota' => 10240, 'used' => 3942 ), $ask( array( 'quota' => $quota ) ) );
	same( 'quota: over its limit, with a star and the time that is left', array( 1000, 1172 ), array_values( array_slice( $ask( array( 'quota' => str_replace( '4036608  10485760 10485760        ', '1200000* 900000 1024000   6days', $quota ) ) ), 1 ) ) );
	same( 'quota: a long name has a line of its own', 10240, $ask( array( 'quota' => str_replace( '/dev/sda2  ', "/dev/mapper/centos-home\n                 ", $quota ) ) )['quota'] );
	same( 'quota: two disks, the one with the files', 10240, $ask( array( 'quota' => $quota . "      /dev/sdb1  12  500  600           1       0       0        \n" ) )['quota'] );
	same( 'quota: no limit is written down there, so nobody knows', array( null, null ), array( $ask( array( 'quota' => 'Disk quotas for user shop (uid 1001): none' ) ), $ask( array( 'quota' => str_replace( '10485760 10485760', '0 0', $quota ) ) ) ) );
	same( 'nobody waits longer than some seconds', true, $GLOBALS['bsp_wait'] <= 6 );
} );

group( 'backup: programs of the server', static function () {
	$S = 'GuardNgin_Backup_Space';
	$c = new ReflectionMethod( $S, 'command' );
	PHP_VERSION_ID < 80100 ? $c->setAccessible( true ) : null;
	$S::$run = null;
	same( 'its answer', "a b\n", $c->invoke( null, "printf 'a b\\n'", microtime( true ) + 60 ) );
	same( 'a long one', 300000, strlen( (string) $c->invoke( null, 'head -c 300000 /dev/zero', microtime( true ) + 60 ) ) );
	same( 'there is none', null, $c->invoke( null, 'guardngin-no-such-program', microtime( true ) + 60 ) );
	same( 'it stops with an error, but it has said something', "x\n", $c->invoke( null, "sh -c 'echo x; exit 1'", microtime( true ) + 60 ) );
	$t = microtime( true );
	same( 'one that never ends is stopped', array( null, true ), array( $c->invoke( null, 'sleep 100', microtime( true ) + 0.5 ), microtime( true ) - $t < 60 ) );
	same( 'no time left: it does not start', null, $c->invoke( null, 'echo x', microtime( true ) - 1 ) );
	// Switched off by the hosting company: a PHP of its own, as it is there. This computer may have no program "timeout".
	$bin = ABSPATH . 'bin';
	is_dir( $bin ) || mkdir( $bin, 0777, true );
	file_put_contents( $bin . '/timeout', "#!/bin/sh\nshift\nexec \"\$@\"\n" );
	chmod( $bin . '/timeout', 0755 );
	$code = 'foreach(array("MINUTE"=>60,"HOUR"=>3600,"DAY"=>86400,"WEEK"=>604800) as $k=>$v){define($k."_IN_SECONDS",$v);}define("MB_IN_BYTES",1048576);define("ABSPATH","/");foreach(array("sight","backup-space") as $f){require ' . var_export( GUARDNGIN_DIR . 'includes/class-guardngin-', true ) . '.$f.".php";}$m=new ReflectionMethod("GuardNgin_Backup_Space","command");PHP_VERSION_ID<80100&&$m->setAccessible(true);echo json_encode($m->invoke(null,"echo hello",microtime(true)+5));';
	$off  = static function ( $names ) use ( $code, $bin ) {
		return trim( (string) shell_exec( 'PATH=' . escapeshellarg( $bin . ':' . getenv( 'PATH' ) ) . ' ' . escapeshellarg( PHP_BINARY ) . ' -n -d error_reporting=-1 -d display_errors=1 -d disable_functions=' . $names . ' -r ' . escapeshellarg( $code ) . ' 2>&1' ) );
	};
	same( 'nothing is off', '"hello\n"', $off( 'passthru' ) );
	same( 'all three are off: no answer, and no word of PHP', 'null', $off( 'exec,shell_exec,proc_open,passthru,system,popen' ) );
	same( 'without proc_open', '"hello\n"', $off( 'proc_open' ) );
	same( 'one helper of it is off', '"hello\n"', $off( 'proc_terminate' ) );
	same( 'only shell_exec is left', '"hello\n"', $off( 'proc_open,exec' ) );
} );

group( 'backup: a new website', static function () {
	bsp_site( array(), array( 10240, 2000 ), array(), false, array() );
	$i = bsp_points()['standard-updraft'];
	same( 'it does it by itself', array( 'fix', 'GuardNgin sets the backups to every week. Copies that are kept: 8', 1 ), array( $i['status'], $i['title'], substr_count( $i['detail'], 'the last 8 weeks' ) ) );
	$r = GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	same( 'every week, 8 are kept', array( true, array( 'weekly', 'weekly', '8', '8' ) ), array( $r['ok'], sup_is( 'updraft_interval', 'updraft_interval_database', 'updraft_retain', 'updraft_retain_db' ) ) );
	same( 'set as in the standard', array( 'ok', false, false ), array( bsp_points()['standard-updraft']['status'], isset( bsp_points()['backup-room'] ), isset( bsp_points()['backup-account'] ) ) );
	$u = GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'Undo', array( true, false, false ), array( $u['ok'], isset( $GLOBALS['cron']['updraft_backup'] ), get_option( 'updraft_retain' ) ) );
	bsp_night();
	same( 'and it stays so', false, get_option( 'updraft_retain' ) );
	// Its files are measured while there is no backup to compare with.
	bsp_site( array(), array( 1000, 900 ), array(), false, array() );
	$GLOBALS['sup_tables'] = (string) ( 100 * MB_IN_BYTES );
	$i = bsp_points();
	same( 'too small: nothing is set, and nobody says that all is well', array( false, false, 1 ), array( isset( $i['standard-updraft'] ), isset( $i['standard-updraft-other'] ), substr_count( $i['backup-room']['detail'], 'so it sets no schedule.' ) ) );
	same( 'too small: one point for the team', array( 'ask', 'team', 'The backups do not fit into this hosting account' ), array( $i['backup-room']['status'], $i['backup-room']['who'], $i['backup-room']['title'] ) );
	bsp_night();
	same( 'too small: not in the night either', array( 'manual', false ), array( sup_is( 'updraft_interval' )[0], get_option( 'updraft_retain' ) ) );
	// Nobody knows anything.
	bsp_site( array(), null, array(), false, array() );
	bsp_night();
	same( 'nothing known: 4', array( '4', '4' ), bsp_keeps() );
	$i = bsp_points()['backup-account'];
	same( 'nothing known: one quiet point, with a button to enter it', array( 'ask', 'team', 1, 1 ), array( $i['status'], $i['who'], $i['space'], substr_count( $i['detail'], '"Disk Usage"' ) ) );
	bsp_site( array(), null, array(), false, array() );
	$GLOBALS['sup_tables'] = (string) ( 2049 * MB_IN_BYTES );
	bsp_night();
	same( 'nothing known, and one backup has more than 2 GB: that can fill a usual account', array( 'manual', false, 1 ), array( sup_is( 'updraft_interval' )[0], get_option( 'updraft_retain' ), substr_count( bsp_points()['backup-account']['detail'], '2 GB' ) ) );
	bsp_site( array(), null, array(), false, array() );
	$GLOBALS['sup_tables'] = null;
	bsp_night();
	same( 'the database does not say how large it is: no schedule by itself', array( 'manual', 'ask' ), array( sup_is( 'updraft_interval' )[0], bsp_points()['backup-account']['status'] ) );
	bsp_site( array(), array( 100000, 900 ), array(), false, array() );
	$GLOBALS['sup_tables'] = null;
	bsp_night();
	same( 'but it can never be larger than all that is in use', array( '8', '8' ), bsp_keeps() );
	same( 'only the tables of this website', array( true, 'wp\\_%' ), array( false !== strpos( $GLOBALS['sup_asked'][0], 'DATABASE()' ), $GLOBALS['sup_asked'][1][0] ) );
	bsp_site( array(), array( 0, 900 ), array(), false, array() );
	GuardNgin_Backup_Space::$free = 1;
	bsp_night();
	same( 'no limit, and a full disk', array( false, 1 ), array( get_option( 'updraft_retain' ), substr_count( bsp_points()['backup-room']['detail'], 'the disk of the server' ) ) );
	bsp_site( array(), null, array(), false, array() );
	GuardNgin_Backup_Space::$free = 1;
	bsp_night();
	$i = bsp_points();
	same( 'nothing known, and a full disk: one point', array( false, true, false ), array( get_option( 'updraft_retain' ), isset( $i['backup-room'] ), isset( $i['backup-account'] ) ) );
} );

group( 'backup: up and down', static function () {
	$S = 'GuardNgin_Backup_Space';
	bsp_site( array( 1 => 100 ), array( 10000, 1000 ), bsp_plan( 'weekly', 'weekly' ), true );
	bsp_night();
	$n = count( $GLOBALS['bsp_asked'] );
	bsp_night();
	same( 'cPanel is not asked every night', array( array( '8', '8' ), $n ), array( bsp_keeps(), count( $GLOBALS['bsp_asked'] ) ) );
	bsp_eight( array( 1 => 100, 8 => 90 ) );
	same( 'all fits', array( '8', '8' ), bsp_keeps() );
	// Mail grows.
	$file = bsp_cpanel_mb( 10000, 8600 );
	bsp_night();
	same( 'before the week is over nobody looks', array( array( '8', '8' ), 0 ), array( bsp_keeps(), bsp_note( 'less' ) ) );
	bsp_week();
	bsp_night();
	$i = bsp_points();
	same( 'cPanel says for the first time that it is too much: nothing goes down', array( array( '8', '8' ), false, true ), array( bsp_keeps(), isset( $i['backup-room'] ), bsp_note( 'less' ) > 0 ) );
	same( 'and the team reads it', 1, substr_count( $i['backup-number']['team'], 'On ' . wp_date( 'Y-m-d', bsp_note( 'less' ) ) . ' cPanel said that these are too many. GuardNgin lowers the number one step at a time, and only when cPanel has said it in two nights' ) );
	bsp_hours( 24 );
	touch( $file, filemtime( $file ) - DAY_IN_SECONDS + HOUR_IN_SECONDS );
	bsp_night();
	same( 'the same file is no second one', array( '8', '8' ), bsp_keeps() );
	bsp_eight( array( 1 => 100, 8 => 90 ) );
	bsp_cpanel_mb( 10000, 8600 );
	bsp_week();
	bsp_night();
	bsp_hours( 5 );
	bsp_cpanel_mb( 10000, 8600, 0.01 );
	$S::look( null, true );
	bsp_night();
	same( 'two in one night are no two nights', array( '8', '8' ), bsp_keeps() );
	bsp_hours( 8 );
	$S::look( null, true );
	$i = bsp_points()['standard-updraft-number'];
	same( 'the second night says it too: the point says from and to', array( 'fix', 'GuardNgin changes how many backups are kept: from 8 to 6' ), array( $i['status'], $i['title'] ) );
	$log = count( GuardNgin_Fixes::log() );
	bsp_night();
	same( 'one step down, and nobody has to do anything', array( array( '6', '6' ), false ), array( bsp_keeps(), isset( bsp_points()['backup-room'] ) ) );
	$l = GuardNgin_Fixes::log();
	same( 'one line in History, and it says what it means', array( $log + 1, 1, 1 ), array( count( $l ), substr_count( end( $l )['message'], 'GuardNgin keeps 6 backups of this website now. Before it was 8.' ), substr_count( end( $l )['message'], 'Undo does not bring' ) ) );
	same( 'why it is fewer, for the team', 1, substr_count( bsp_points()['backup-number']['team'], 'GuardNgin keeps 6 and not 8, because of the space: 8,600 MB of 10,000 MB' ) );
	// The second review of 1 January 2027: four files in 39 hours, no backup in between, and it went from 8 to 6 to 4.
	bsp_eight( array( 1 => 100, 8 => 90 ) );
	bsp_week();
	same( 'no second step before the next backup', array( array( '8 8', '6 6', '6 6', '6 6', '6 6', '6 6' ), 0 ), array( bsp_files( 6, 10000, 8600 ), bsp_note( 'less' ) ) );
	$at = bsp_note( 'fewer' );
	// A backup that was made before the step is found only now.
	bsp_set( ( time() - $at ) / DAY_IN_SECONDS + 0.1, 100 );
	same( 'one that had begun before the step does not count', array( '6 6', '6 6', '6 6' ), bsp_files( 3, 10000, 8600 ) );
	$gone = bsp_set( 0.1, 100 )[1];
	rename( GuardNgin_Tools::updraft_dir() . '/' . $gone, ABSPATH . 'gone.zip' );
	bsp_still();
	same( 'one that is not complete does not count', array( '6 6', '6 6', '6 6' ), bsp_files( 3, 10000, 8600 ) );
	bsp_more();
	same( 'after a new backup: two files again, and then it waits for the next one', array( '6 6', '4 4', '4 4' ), bsp_files( 3, 10000, 8600 ) );
	// Between the look and the change somebody deletes a backup: the numbers are from before that.
	bsp_eight( array( 1 => 100, 8 => 90 ) );
	bsp_two( 10000, 1000 );
	bsp_week();
	bsp_cpanel_mb( 10000, 8600 );
	bsp_night();
	bsp_hours( 24 );
	bsp_cpanel_mb( 10000, 8600 );
	$a = bsp_points()['standard-updraft-number']['title'];
	touch( GuardNgin_Tools::updraft_dir(), time() );
	clearstatcache();
	GuardNgin_Fixes::apply( 'standard-updraft-number', 'automatic' );
	same( 'the folder has changed since the look: it stays', array( 'GuardNgin changes how many backups are kept: from 8 to 6', array( '8', '8' ) ), array( $a, bsp_keeps() ) );
	// Full once, and then there is space again: the first time does not count any more.
	bsp_eight();
	$a = bsp_two( 10000, 8600 )[0];
	bsp_eight();
	bsp_cpanel_mb( 10000, 8600 );
	bsp_week();
	bsp_night();
	bsp_cpanel_mb( 10000, 1000 );
	bsp_hours( 24 );
	bsp_night();
	same( 'space again in between: it starts anew', array( '8 8', 0, '8 8' ), array( $a, bsp_note( 'less' ), bsp_two( 10000, 8600 )[0] ) );
	// Even 4 do not fit any more.
	bsp_eight( array( 1 => 100, 8 => 90 ) );
	bsp_two( 10000, 8600 );
	bsp_more();
	bsp_two( 10000, 8600 );
	bsp_more();
	same( 'never below 4', array( '4 4', '4 4' ), bsp_two( 10000, 9500 ) );
	$i = bsp_points();
	same( 'never below 4: and the team reads it', array( 'ask', 'team', 'weekly', 1 ), array( $i['backup-room']['status'], $i['backup-room']['who'], get_option( 'updraft_interval' ), substr_count( $i['backup-room']['detail'], 'GuardNgin never keeps fewer than 4, so it changes nothing.' ) ) );
	same( 'never below 4: one point, not two', array( false, false, false ), array( isset( $i['standard-updraft-other'] ), isset( $i['standard-updraft-list'] ), isset( $i['standard-updraft-number'] ) ) );
	// A larger package.
	bsp_cpanel_mb( 30000, 9500 );
	bsp_week();
	bsp_night();
	same( 'one step up, and one file is enough', array( array( '6', '6' ), 1 ), array( bsp_keeps(), substr_count( bsp_points()['backup-number']['team'], 'GuardNgin keeps 6 and not 8 yet. It goes up one step at a time.' ) ) );
	bsp_week();
	bsp_night();
	same( 'and one more', array( array( '8', '8' ), false ), array( bsp_keeps(), isset( bsp_points()['backup-room'] ) ) );
	// A backup has come since the last look.
	$at = bsp_note( 'time' );
	bsp_set( 0.005, 100 );
	$GLOBALS['options'][ GuardNgin_Backup_Space::OPTION ]['time'] -= 60;
	bsp_night();
	same( 'after each finished backup it looks again', true, bsp_note( 'time' ) >= $at );
	// Undo.
	bsp_more();
	bsp_two( 10000, 7950 );
	$l = GuardNgin_Fixes::log();
	$a = bsp_keeps();
	$r = GuardNgin_Fixes::undo( end( $l )['key'] );
	same( 'Undo: 8 again', array( array( '6', '6' ), true, array( '8', '8' ) ), array( $a, $r['ok'], bsp_keeps() ) );
	same( 'and GuardNgin leaves it', array( '8 8', '8 8' ), bsp_two( 10000, 7950 ) );
	// While UpdraftPlus works, its new files are half there.
	bsp_site( array( 1 => 100 ), array( 10000, 1000 ), bsp_plan( 'weekly', 'weekly' ), true );
	bsp_night();
	bsp_account( array( 10000, 9000 ) );
	bsp_week();
	$GLOBALS['cron'] += array( time() + 100 => array( 'updraft_backup_resume' => array( 'x' => array( 'schedule' => false, 'args' => array( 1, 'abcdef123456' ) ) ) ) );
	bsp_night();
	same( 'nothing while UpdraftPlus makes a backup', array( array( '8', '8' ), array() ), array( bsp_keeps(), $GLOBALS['bsp_asked'] ) );
} );

group( 'backup: fewer only in one case', static function () {
	$S     = 'GuardNgin_Backup_Space';
	$often = static function ( $files, $base ) {
		$GLOBALS['options'] = bsp_plan( $files, $base ) + $GLOBALS['options'];
	};
	$set   = static function ( $files, $base ) {
		$GLOBALS['options'] = array( 'updraft_retain' => $files, 'updraft_retain_db' => $base ) + $GLOBALS['options'];
	};
	// Who has set the numbers, and what GuardNgin may lower of them.
	$who = array(
		'GuardNgin has set 8 and 8'                  => array( static function () {
			bsp_eight();
		}, true, true ),
		'a person has set 30 after GuardNgin'        => array( static function () use ( $set ) {
			bsp_eight();
			$set( '30', '30' );
		}, false, false ),
		'a person has set only the files'            => array( static function () use ( $set ) {
			bsp_eight();
			$set( '30', '8' );
		}, false, true ),
		'a person has set 8 before GuardNgin came'   => array( static function () {
			bsp_site( array( 1 => 100 ), null, bsp_plan( 'weekly', 'weekly', '8' ), true );
		}, false, false ),
		'a person has set 12 before GuardNgin came'  => array( static function () {
			bsp_site( array( 1 => 100 ), null, bsp_plan( 'weekly', 'weekly', '12' ), true );
		}, false, false ),
		'a person has set 5 after GuardNgin'         => array( static function () use ( $set ) {
			bsp_eight();
			$set( '5', '5' );
		}, false, false ),
		'daily: a person has set 30'                 => array( static function () {
			bsp_site( array( 1 => 100 ), null, bsp_plan( 'daily', 'daily', '30' ), true );
		}, false, false ),
		'every 12 hours: GuardNgin has set 16, then a person wants weekly' => array( static function () use ( $often ) {
			bsp_site( array( 1 => 100 ), null, bsp_plan( 'twicedaily', 'twicedaily' ), true );
			bsp_cpanel_mb( 100000, bsp_used( 1000 ) );
			bsp_night();
			$often( 'weekly', 'weekly' );
		}, true, true ),
	);
	// What the nights say. The account is nearly full in all of them. Only in the first one fewer may be kept.
	$days = array(
		'a new file each night'                      => static function () {
			bsp_cpanel_mb( 10000, 8600 );
		},
		'a file of 3 days'                           => static function () {
			bsp_cpanel_mb( 10000, 8600, 3 );
		},
		'a file that is older than the newest backup' => static function () {
			bsp_cpanel_mb( 10000, 8600, 0.5 );
			bsp_set( 0.1, 100 );
		},
		'a person has deleted a backup after the file' => static function () {
			bsp_cpanel_mb( 10000, 8600 );
			touch( GuardNgin_Tools::updraft_dir(), time() - 60 );
			clearstatcache();
		},
		'no file, a program answers'                 => static function () {
			bsp_cpanel( null );
			bsp_account( array( 10000, 8600 ) );
		},
		'nobody answers'                             => static function () {
			bsp_cpanel( null );
			bsp_account( null );
		},
		'our team says it each night'                => static function () use ( $S ) {
			bsp_cpanel( null );
			$S::team( '10000', '8600' );
		},
		'UpdraftPlus is working'                     => static function () {
			bsp_cpanel_mb( 10000, 8600 );
			$GLOBALS['cron'] += array( time() + 100 => array( 'updraft_backup_resume' => array( 'x' => array( 'schedule' => false, 'args' => array( 1, 'abcdef123456' ) ) ) ) );
		},
		'they go to another place too'               => static function () {
			bsp_cpanel_mb( 10000, 9600 );
			$GLOBALS['options']['updraft_service'] = array( 'ftp' );
		},
		'the schedule changes each night'            => static function () use ( $often ) {
			static $n = 0;
			bsp_cpanel_mb( 100000, 8600 );
			++$n % 2 ? $often( 'weekly', 'daily' ) : $often( 'weekly', 'weekly' );
		},
	);
	foreach ( $who as $name => $w ) {
		foreach ( $days as $when => $do ) {
			$w[0]();
			$was  = bsp_keeps();
			$less = array( false, false );
			for ( $n = 0; $n < 7; $n++ ) {
				$do();
				bsp_hours( $n ? 24 : 24 * 8 );
				bsp_night();
				foreach ( bsp_keeps() as $half => $is ) {
					$less[ $half ] = $less[ $half ] || (int) $is < (int) $was[ $half ];
				}
			}
			same( "fewer? $name, $when", 'a new file each night' === $when ? array( $w[1], $w[2] ) : array( false, false ), $less );
		}
	}
	// A damaged one is gone. UpdraftPlus keeps one good one more, as long as that fits.
	bsp_eight( array( 1 => 50, 8 => 50, 15 => 50 ) );
	$put = static function ( $n ) {
		$GLOBALS['options'][ GuardNgin_Backup_Space::OPTION ] = array( 'broken' => $n ) + get_option( GuardNgin_Backup_Space::OPTION );
	};
	$put( 1 );
	GuardNgin_Fixes::apply( 'standard-updraft-number', 'automatic' );
	$a = bsp_keeps();
	$put( 0 );
	GuardNgin_Fixes::apply( 'standard-updraft-number', 'automatic' );
	same( 'a damaged one comes and goes', array( array( '9', '9' ), array( '9', '9' ) ), array( $a, bsp_keeps() ) );
	same( '9 as long as they fit', array( '9 9', '9 9' ), bsp_two( 10000, bsp_used( 1000 ) ) );
	same( '9 do not fit, but 8 do', array( '9 9', '8 8' ), bsp_two( 10000, bsp_used( 7530 ) ) );
} );

group( 'backup: a person sets more, and nobody knows the space for sure', static function () {
	$S  = 'GuardNgin_Backup_Space';
	$st = static function () {
		return GuardNgin_Standard::state( 'updraft' )['kept'];
	};
	// The review of 1 January 2027: 12 weekly backups, GuardNgin keeps 8, the file is 3 days old, and a person sets 30.
	$go = static function ( $quota ) {
		bsp_eight( array_fill_keys( range( 1, 78, 7 ), 50 ) );
		bsp_cpanel_mb( $quota, bsp_used( 1000 ), 3 );
		bsp_week();
		bsp_night();
		$GLOBALS['options']['updraft_retain']    = '30';
		$GLOBALS['options']['updraft_retain_db'] = '30';
		bsp_hours( 24 );
		bsp_night();
	};
	$go( 100000 );
	same( 'it is written down in the first night', array( array( '30', '30' ), array( 'updraft_retain' => '30', 'updraft_retain_db' => '30' ), 1, 1 ), array( bsp_keeps(), $st(), bsp_events( 'Somebody changed settings of UpdraftPlus: 2' ), bsp_events( 'before \\"8\\", then \\"30\\"' ) > 0 ? 1 : 0 ) );
	same( 'a new file, and two nights', array( '30 30', '30 30' ), bsp_two( 100000, bsp_used( 1000 ) ) );
	$go( 2000 );
	same( 'the same in a small account', array( '30 30', '30 30' ), bsp_two( 2000, bsp_used( 1000 ) ) );
	$i = bsp_points();
	// 1,000 + 31 x 50 = 2,550, and 90 percent are 1,800.
	same( 'one point for the team, with the numbers', array( 'ask', 'team', 'The backups do not fit into this hosting account', 1, 1, 1 ), array( $i['backup-room']['status'], $i['backup-room']['who'], $i['backup-room']['title'], substr_count( $i['backup-room']['detail'], 'For 30 of them, a new one and some free space 750 MB are missing.' ), substr_count( $i['backup-room']['detail'], 'Somebody has chosen in UpdraftPlus to keep 30. GuardNgin never lowers a number of somebody.' ), substr_count( $i['backup-room']['detail'], 'What helps: a smaller number in UpdraftPlus > Settings, a larger hosting package' ) ) );
	// Before GuardNgin came: it asks when they fit, and nobody is asked twice when they do not.
	foreach ( array( 100000 => array( 'weekly weekly 12 12', array( 'standard-updraft-list' ) ), 1700 => array( 'weekly weekly 12 12', array( 'backup-room' ) ) ) as $quota => $want ) {
		bsp_site( array( 1 => 50 ), null, bsp_plan( 'weekly', 'weekly', '12' ), true );
		bsp_cpanel_mb( $quota, bsp_used( 1000 ) );
		bsp_night();
		bsp_hours( 24 );
		bsp_night();
		same( "12 from before, $quota MB", $want, array( bsp_now(), bsp_open_points() ) );
	}
	// A person sets 30, and later 8 again: now 8 is the number of this person.
	bsp_eight();
	foreach ( array( '30', '8' ) as $n ) {
		$GLOBALS['options']['updraft_retain']    = $n;
		$GLOBALS['options']['updraft_retain_db'] = $n;
		bsp_hours( 24 );
		bsp_night();
	}
	same( '30, and later 8 again: it stays 8', array( '8 8', '8 8' ), bsp_two( 10000, 8600 ) );
	// A person sets fewer: that is not raised again either.
	bsp_eight();
	bsp_cpanel_mb( 100000, bsp_used( 1000 ), 3 );
	bsp_week();
	bsp_night();
	$GLOBALS['options']['updraft_retain']    = '4';
	$GLOBALS['options']['updraft_retain_db'] = '4';
	bsp_hours( 24 );
	bsp_night();
	same( 'fewer stays too', array( array( 'updraft_retain' => '4', 'updraft_retain_db' => '4' ), '4 4', '4 4' ), array_merge( array( $st() ), bsp_two( 100000, bsp_used( 1000 ) ) ) );
	// In the same minute: GuardNgin goes from 8 to 6, and a person saves 30.
	$to   = $GLOBALS['server'];
	$soon = static function () {
		bsp_eight();
		bsp_cpanel_mb( 10000, 8600 );
		bsp_week();
		bsp_night();
		bsp_hours( 13 );
		bsp_cpanel_mb( 10000, 8600, 0.01 );
		return bsp_points()['standard-updraft-number']['title'];
	};
	// What History says, and what stops the next try.
	$calm = static function () {
		$l = GuardNgin_Fixes::log();
		return array( end( $l )['ok'], bsp_events( 'This did not work' ), bsp_events( 'Tell the team' ), get_option( 'guardngin_fix_off', array() ), end( $l )['message'] );
	};
	$says = ' Somebody has changed this in UpdraftPlus at the same time, and it stays like that: ';
	$half = 'backups of the files that it keeps.';
	foreach ( array(
		'before GuardNgin writes'             => static function () {
			$GLOBALS['options']['updraft_retain'] = '30';
		},
		'in the moment of writing'            => static function () {
			add_action( 'update_option_updraft_retain_db', static function () {
				$GLOBALS['options']['updraft_retain'] = '30';
			} );
		},
		'while GuardNgin tests the new number' => static function () {
			'6' === get_option( 'updraft_retain' ) && $GLOBALS['options']['updraft_retain'] = '30';
		},
	) as $when => $do ) {
		$is                = $soon();
		$GLOBALS['server'] = static function ( ...$a ) use ( $to, $do ) {
			$do();
			return $to( ...$a );
		};
		$r                 = GuardNgin_Fixes::apply( 'standard-updraft-number', 'automatic' );
		$GLOBALS['server'] = $to;
		unset( $GLOBALS['hooks']['update_option_updraft_retain_db'] );
		same( "a person saves 30 for the files $when", array( 'GuardNgin changes how many backups are kept: from 8 to 6', true, array( '30', '6' ) ), array( $is, $r['ok'], bsp_keeps() ) );
		same( "a person saves 30 for the files $when: that is no failure", array( true, 0, 0, array(), 'UpdraftPlus: 1 setting is as in the standard now, and the website works as before.' . $says . $half ), $calm() );
		bsp_hours( 24 );
		bsp_night();
		same( "a person saves 30 for the files $when: the next check writes it down", array( array( 'updraft_retain' => '30' ), 1 ), array( $st(), bsp_events( 'Somebody changed settings of UpdraftPlus: 1' ) ) );
		bsp_more();
		same( "a person saves 30 for the files $when: it stays, and the next step is not stopped", array( '30 6', '30 4' ), bsp_two( 10000, 8600 ) );
	}
	// Between the two: the first one is written, and a person saves the second one.
	$soon();
	add_action( 'update_option_updraft_retain', static function () {
		$GLOBALS['options']['updraft_retain_db'] = '30';
	} );
	GuardNgin_Fixes::apply( 'standard-updraft-number', 'automatic' );
	unset( $GLOBALS['hooks']['update_option_updraft_retain'] );
	same( 'a person saves 30 for the database, right before GuardNgin writes that one', array( array( '6', '30' ), array( true, 0, 0, array(), 'UpdraftPlus: 1 setting is as in the standard now, and the website works as before.' . $says . 'backups of the database that it keeps.' ) ), array( bsp_keeps(), $calm() ) );
	// Both numbers.
	$soon();
	$GLOBALS['server'] = static function ( ...$a ) use ( $to ) {
		$GLOBALS['options']['updraft_retain']    = '30';
		$GLOBALS['options']['updraft_retain_db'] = '30';
		return $to( ...$a );
	};
	GuardNgin_Fixes::apply( 'standard-updraft-number', 'automatic' );
	$GLOBALS['server'] = $to;
	same( 'a person saves both', array( array( '30', '30' ), array( true, 0, 0, array(), 'GuardNgin has changed nothing in UpdraftPlus.' . $says . 'backups of the files that it keeps, backups of the database that it keeps.' ) ), array( bsp_keeps(), $calm() ) );
	$l = GuardNgin_Fixes::log();
	same( 'a person saves both: there is nothing to take back', null, end( $l )['old'] );
	// The website does not work with 6, and while GuardNgin goes back a person saves 30. That is a failure of 6, and 30 stays.
	$soon();
	$GLOBALS['server'] = static function ( ...$a ) use ( $to ) {
		if ( '6' !== get_option( 'updraft_retain_db' ) ) {
			return $to( ...$a );
		}
		$GLOBALS['options']['updraft_retain'] = '30';
		return array( 'code' => 500, 'headers' => array(), 'body' => 'x' );
	};
	$r                 = GuardNgin_Fixes::apply( 'standard-updraft-number', 'automatic' );
	$GLOBALS['server'] = $to;
	same( 'the website breaks, and a person saves 30', array( false, array( '30', '8' ), 'Nothing was changed in UpdraftPlus.' . $says . $half . ' Not set: backups of the database that it keeps. The website was not as before. The old values are back.', true ), array( $r['ok'], bsp_keeps(), $r['message'], isset( get_option( 'guardngin_fix_off' )['standard-updraft-number'] ) ) );
	// An Undo, and a person saves 30 in that moment.
	$soon();
	GuardNgin_Fixes::apply( 'standard-updraft-number', 'automatic' );
	$l                 = GuardNgin_Fixes::log();
	$GLOBALS['server'] = static function ( ...$a ) use ( $to ) {
		$GLOBALS['options']['updraft_retain'] = '30';
		return $to( ...$a );
	};
	$r                 = GuardNgin_Fixes::undo( end( $l )['key'] );
	$GLOBALS['server'] = $to;
	same( 'Undo, and a person saves 30', array( true, array( '30', '8' ), 'The old settings of UpdraftPlus are back: 1. GuardNgin does not change them again by itself.' . $says . $half ), array( $r['ok'], bsp_keeps(), $r['message'] ) );
	// The plugin does not keep the number, and nobody has saved another one: a failure, as before.
	$soon();
	$GLOBALS['refuse'] = 'updraft_retain';
	$r                 = GuardNgin_Fixes::apply( 'standard-updraft-number', 'automatic' );
	$GLOBALS['refuse'] = null;
	same( 'the number is not kept, and no person is in it', array( false, array( '8', '8' ), 1, 0 ), array( $r['ok'], bsp_keeps(), substr_count( $r['message'], 'The plugin did not keep the new value.' ), substr_count( $r['message'], 'Somebody' ) ) );
	// The website does not work with the new number: the old one comes back, and it is still the one of GuardNgin.
	bsp_eight();
	bsp_cpanel_mb( 10000, 8600 );
	bsp_week();
	bsp_night();
	bsp_hours( 13 );
	bsp_cpanel_mb( 10000, 8600, 0.01 );
	bsp_points();
	$GLOBALS['server'] = static function ( $url, ...$a ) use ( $to ) {
		return '6' === get_option( 'updraft_retain' ) ? array( 'code' => 500, 'headers' => array(), 'body' => 'x' ) : $to( $url, ...$a );
	};
	GuardNgin_Fixes::apply( 'standard-updraft-number', 'automatic' );
	$GLOBALS['server'] = $to;
	$s = $S::state();
	same( 'the old number is back, and nobody says that a person has set it', array( array( '8', '8' ), array( 'updraft_retain' => '8', 'updraft_retain_db' => '8' ), 8, 0, 0 ), array( bsp_keeps(), $s['wrote'], $s['step'], $s['fewer'], substr_count( implode( ' ', array_column( bsp_points(), 'detail' ) ), 'Somebody has chosen' ) ) );
	// Going up after going down is no going back: History says from what it came.
	bsp_eight();
	bsp_two( 10000, 8600 );
	$a = bsp_keeps();
	bsp_cpanel_mb( 30000, 9500 );
	bsp_week();
	bsp_night();
	$l = GuardNgin_Fixes::log();
	same( 'down and up again: the line in History', array( array( '6', '6' ), array( '8', '8' ), 1 ), array( $a, bsp_keeps(), substr_count( end( $l )['message'], 'GuardNgin keeps 8 backups of this website now. Before it was 6.' ) ) );
} );

group( 'backup: the file is older than the newest backup', static function () {
	// The review of 1 January 2027: 1,000 MB, 320 of them without backups, 8 backups of 51 MB. The weekly one runs, and nothing else happens.
	$old = range( 8, 57, 7 );
	bsp_eight( array_fill_keys( $old, 51 ) );
	bsp_cpanel_mb( 1000, bsp_used( 320 ), 1 );
	bsp_week();
	bsp_night();
	$a = array( bsp_keeps(), bsp_note( 'fits' ), bsp_note( 'rest' ) );
	bsp_set( 0.1, 51 );
	$list = $GLOBALS['options']['updraft_backup_history'];
	ksort( $list );
	$last = array_keys( $list )[0];
	foreach ( array( 'db', 'plugins', 'themes', 'uploads', 'others' ) as $part ) {
		unlink( GuardNgin_Tools::updraft_dir() . '/' . ( (array) $list[ $last ][ $part ] )[0] );
	}
	unset( $GLOBALS['options']['updraft_backup_history'][ $last ] );
	clearstatcache();
	for ( $n = 0; $n < 3; $n++ ) {
		bsp_hours( 24 );
		bsp_night();
	}
	$k = GuardNgin_Backup_Space::numbers();
	same( 'the number stays', array( array( array( '8', '8' ), 8, 320 ), array( '8', '8' ), 8, 320, false ), array( $a, bsp_keeps(), $k['fit'], $k['without_backups'], $k['sure'] ) );
	same( 'and the next backup starts', true, bsp_start( 'updraft_backup', true, true ) );
	// Only 60 MB are free, and one backup has 51: it fits.
	bsp_cpanel_mb( 1000, 940, 0.5 );
	same( 'an old number stops no backup', true, bsp_start( 'updraft_backup', true, true ) );
	bsp_cpanel_mb( 1000, 940, 0.05 );
	bsp_still();
	same( 'a new one: 60 MB are enough', true, bsp_start( 'updraft_backup', true, true ) );
	bsp_cpanel_mb( 1000, 960, 0.05 );
	same( 'a new one: 40 MB are not', false, bsp_start( 'updraft_backup', true, true ) );
	// WordPress runs the timer twice: now the log of the first one is there, and it is newer than the file of cPanel.
	$log = bsp_file( 'log.0123456789ab.txt', 10, time() );
	touch( GuardNgin_Tools::updraft_dir() );
	same( 'a second time in the same minute: no again', false, bsp_start( 'updraft_backup', true, true ) );
	$GLOBALS['options'][ GuardNgin_Backup_Space::OPTION ]['stop']['time'] -= 2 * HOUR_IN_SECONDS;
	same( 'hours later the number is old', true, bsp_start( 'updraft_backup', true, true ) );
	unlink( $log );
	bsp_still();
	$a = bsp_start( 'updraft_backup', true, true );
	bsp_file( 'backup_2027-01-01-0101_My_Shop_0123456789ab-db.gz', 10, time() );
	same( 'a backup of a person in between: nobody knows', array( false, true ), array( $a, bsp_start( 'updraft_backup', true, true ) ) );
	bsp_eight( array( 1 => 51 ) );
	same( 'without the time from before UpdraftPlus began nobody knows how new it is: it starts', true, bsp_start( 'updraft_backup', true, true, false ) );
	$main = file_get_contents( GUARDNGIN_DIR . 'guardngin.php' );
	same( 'the time is looked at before UpdraftPlus begins', array( 1, 1 ), array( substr_count( $main, "array( 'updraft_backup', 'updraft_backup_database' ) as" ), substr_count( $main, 'GuardNgin_Backup_Space::begins();' ) ) );
} );

group( 'backup: a number of somebody', static function () use ( $bsp_both, $bsp_eight ) {
	bsp_site( array( 1 => 100 ), array( 10000, 1000 ), array( 'updraft_interval' => 'monthly', 'updraft_interval_database' => 'monthly', 'updraft_retain' => '30', 'updraft_retain_db' => '30' ) );
	bsp_night();
	$i = bsp_points()['standard-updraft-list'];
	same( 'it asks, and changes nothing', array( 'ask', array( '30', '30' ), 'monthly', 2 ), array( $i['status'], bsp_keeps(), get_option( 'updraft_interval' ), substr_count( $i['detail'], 'now "30", the standard is "8"' ) ) );
	GuardNgin_Fixes::apply( 'standard-updraft', 'Robin' );
	same( 'with one click it is the standard at once', array( array( '8', '8' ), 'weekly', 'weekly' ), array( bsp_keeps(), get_option( 'updraft_interval' ), get_option( 'updraft_interval_database' ) ) );
	$l = GuardNgin_Fixes::log();
	GuardNgin_Fixes::undo( end( $l )['key'] );
	same( 'Undo', array( array( '30', '30' ), 'monthly' ), array( bsp_keeps(), get_option( 'updraft_interval' ) ) );
	// Somebody changes it after GuardNgin.
	bsp_site( array( 1 => 100 ), array( 10000, 1000 ), $bsp_eight, true );
	bsp_night();
	$GLOBALS['options']['updraft_retain'] = '12';
	bsp_night();
	bsp_week();
	bsp_night();
	same( 'a number that a person has changed stays', array( '12', '8' ), bsp_keeps() );
	// The same as what fits by chance: still the number of a person.
	bsp_site( array( 1 => 100 ), array( 10000, 8600 ), $bsp_both + array( 'updraft_retain' => '4', 'updraft_retain_db' => '4' ) );
	bsp_night();
	same( 'it is right for now', 'ok', bsp_points()['standard-updraft']['status'] );
	bsp_account( array( 50000, 8600 ) );
	bsp_week();
	bsp_night();
	same( 'the number of a person never moves by itself', array( array( '4', '4' ), 'ask' ), array( bsp_keeps(), bsp_points()['standard-updraft-list']['status'] ) );
	// Nothing known: a larger number of somebody is not made smaller.
	bsp_site( array( 1 => 100 ), null, $bsp_both + array( 'updraft_retain' => '10', 'updraft_retain_db' => '10' ), true );
	bsp_night();
	same( 'nothing known: 10 stays 10', array( '10', '10' ), bsp_keeps() );
} );

group( 'backup: no answer one day', static function () use ( $bsp_eight ) {
	$S   = 'GuardNgin_Backup_Space';
	$old = static function () {
		$s          = get_option( GuardNgin_Backup_Space::OPTION );
		$s['asked'] = time() - 91 * DAY_IN_SECONDS;
		update_option( GuardNgin_Backup_Space::OPTION, $s );
		bsp_week();
	};
	bsp_site( array( 1 => 100 ), array( 10000, 1000 ), $bsp_eight, true );
	bsp_night();
	bsp_account( null );
	bsp_week();
	bsp_night();
	same( 'the numbers from before count', array( array( '8', '8' ), false ), array( bsp_keeps(), isset( bsp_points()['backup-account'] ) ) );
	$old();
	bsp_night();
	same( 'for 90 days. Then no copy is lost for that, and nobody is asked: the backups run', array( array( '8', '8' ), false ), array( bsp_keeps(), isset( bsp_points()['backup-account'] ) ) );
	$asks = static function () {
		return isset( bsp_points()['backup-account'] );
	};
	update_option( 'updraft_interval_database', 'manual' );
	same( 'the database has no schedule: GuardNgin asks', true, $asks() );
	update_option( 'updraft_interval_database', 'weekly' );
	same( 'it has one again: no question', false, $asks() );
	bsp_site( array( 20 => 100 ), null, $bsp_eight, true );
	same( 'the last one is from 20 days ago: no question', false, $asks() );
	bsp_site( array( 36 => 100 ), null, $bsp_eight, true );
	same( 'the last one is too old: GuardNgin asks', true, $asks() );
	bsp_site( array(), null, $bsp_eight, true );
	same( 'there is none yet: GuardNgin asks', true, $asks() );
	bsp_site( array( 1 => 100, 8 => 100 ), null, $bsp_eight, true );
	same( 'two good ones: no question', false, $asks() );
	$all = glob( GuardNgin_Tools::updraft_dir() . '/*' );
	file_put_contents( $all[0], 'x' );
	bsp_week();
	same( 'one of them is damaged, as in a full account: GuardNgin asks', array( true, 1 ), array( $asks(), bsp_note( 'broken' ) ) );
	// Our team says it.
	bsp_site( array( 1 => 1000 ), null, $bsp_eight, true );
	bsp_night();
	$r = $S::team( '10240', '7076' );
	same( 'the team has looked in cPanel', array( true, 1 ), array( $r['ok'], substr_count( $r['message'], '10,240 MB' ) ) );
	same( 'its numbers count at once', array( 'team', 10240, 6076, 0 ), array( bsp_note( 'from' ), bsp_note( 'quota' ), bsp_note( 'rest' ), bsp_note( 'fits' ) ) );
	same( 'no question any more', array( false, true ), array( isset( bsp_points()['backup-account'] ), isset( bsp_points()['backup-room'] ) ) );
	$old();
	update_option( 'updraft_interval', 'manual' );
	$i = bsp_points()['backup-account'];
	same( 'older than 90 days: it asks again, with the day', array( 'ask', 1 ), array( $i['status'], substr_count( $i['detail'], wp_date( 'Y-m-d', time() - 91 * DAY_IN_SECONDS ) ) ) );
	foreach ( array( array( '0', '5' ), array( '-5', '5' ), array( '100', '0' ), array( 'x', '5' ), array( '100', null ), array( null, '5' ), array( '50', '102' ), array( '', '5' ), array( '10.5', '5' ) ) as $n => $bad ) {
		same( "team: nonsense $n", 0 === $n, $S::team( $bad[0], $bad[1] )['ok'] );
	}
	// cPanel answers again.
	bsp_account( array( 20000, 3000 ) );
	bsp_week();
	bsp_points();
	same( 'cPanel knows it better', 'cpanel', bsp_note( 'from' ) );
} );

group( 'backup: the command of our team', static function () use ( $bsp_eight ) {
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-cli.php';
	$say = static function ( $assoc ) {
		WP_CLI::$out = '';
		try {
			( new GuardNgin_CLI() )->backup( array(), $assoc );
		} catch ( Exception $e ) {
			return 'error: ' . $e->getMessage();
		}
		return json_decode( strstr( WP_CLI::$out, '{' ), true );
	};
	bsp_site( array( 1 => 1000 ), null, $bsp_eight, true );
	same( 'one number alone: an error that says so', array( 1, 1 ), array( substr_count( $say( array( 'space' => '10240' ) ), 'needed together' ), substr_count( $say( array( 'used' => '3900' ) ), 'needed together' ) ) );
	same( 'without a number behind it', 1, substr_count( $say( array( 'space' => true, 'used' => true ) ), 'needed together' ) );
	same( 'nothing was noted', 0, bsp_note( 'time' ) );
	$is = $say( array() );
	same( 'without options: what is known', array( 'nobody knows', null, 1000, '8' ), array( $is['from'], $is['space'], $is['one_backup'], $is['kept_now']['files'] ) );
	$is = $say( array( 'space' => '10240', 'used' => '3900' ) );
	same( 'both together: nothing goes down for it', array( 'team', 10240, 3900, 2900, 4, array( 'files' => 4, 'database' => 4 ) ), array( $is['from'], $is['space'], $is['used'], $is['without_backups'], $is['fit'], $is['guardngin_wants'] ) );
	same( 'nothing is set by it, only the next night does that', array( '8', '8' ), bsp_keeps() );
	same( 'a line in History', 1, substr_count( wp_json_encode( GuardNgin_Events::all() ), 'Somebody told GuardNgin how much space there is: the hosting account has 10,240 MB, and 3,900 MB are in use. There is space for 4 backups.' ) );
	// The same in the page, as cPanel shows it.
	$S = 'GuardNgin_Backup_Space';
	foreach ( array(
		'3.85 GB / 10 GB'              => array( 10240, 3943 ),
		' 3.85 GB/10 GB (38.5%) '      => array( 10240, 3943 ),
		'3,942.5 MB / 10,240 MB'       => array( 10240, 3943 ),
		'900 mb / 1.5 TB'              => array( 1572864, 900 ),
		"3.85 GB / \xe2\x88\x9e"       => array( 0, 3943 ),
		'3.85 GB / Unlimited'          => array( 0, 3943 ),
	) as $text => $want ) {
		same( "page: $text", array( true, $want ), array( $S::said( $text )['ok'], array( bsp_note( 'quota' ), bsp_note( 'used' ) ) ) );
	}
	foreach ( array( '', '10 GB', '3.85 / 10', '3.85 GB 10 GB', '10 GB / 3.85 GB', '0 MB / 10 GB', '3.85 GB / 10 GB <b>', '-1 GB / 10 GB' ) as $text ) {
		$r = $S::said( $text );
		same( "page: not \"$text\"", array( false, 1, array( 0, 3943 ) ), array( $r['ok'], substr_count( $r['message'], 'Nothing was noted.' ), array( bsp_note( 'quota' ), bsp_note( 'used' ) ) ) );
	}
	$S::said( '3.85 GB / 10 GB' );
	$closed = GuardNgin_Tools::updraft_dir();
	chmod( $closed, 0 );
	clearstatcache();
	GuardNgin_Sight::start(); // A new request.
	$is = is_readable( $closed . '/.' ) ? 'cannot see' : $say( array( 'space' => '20000', 'used' => '3900' ) ); // The administrator of a computer can read everything.
	chmod( $closed, 0777 );
	clearstatcache();
	GuardNgin_Sight::start();
	same( 'the folder is closed: nobody says "Noted"', array( 1, 10240 ), array( substr_count( $is, 'cannot see' ), bsp_note( 'quota' ) ) );
	GuardNgin_Backup_Space::said( '6 GB / 10 GB' );
	same( 'a larger package was bought: the new numbers can be entered', 1, bsp_points()['backup-room']['space'] );
} );

group( 'backup: one a month, and 4 weekly ones do not fit', static function () {
	// A real website: 5,941 MB without backups, 870 MB for one, 10,240 MB in all.
	$own  = array( 'updraft_interval' => 'monthly', 'updraft_interval_database' => 'monthly', 'updraft_retain' => '2', 'updraft_retain_db' => '2' );
	$said = static function ( $points ) {
		return array_keys( array_filter( $points, static function ( $i ) {
			return 'ok' !== $i['status'] && ! in_array( $i['id'], array( 'backup-number', 'backup-space' ), true );
		} ) );
	};
	foreach ( array( 'a person has set it' => false, 'GuardNgin may set the standard' => true ) as $name => $agree ) {
		bsp_site( array( 3 => 870 ), null, $own, $agree );
		bsp_account( array( 10240, bsp_used( 5941 ) ) );
		bsp_night();
		$i = bsp_points();
		same( "$name: it stays monthly", array_values( $own ), sup_is( ...array_keys( $own ) ) );
		same( "$name: it is said once, to the team", array( array( 'backup-room' ), 'ask', 'team' ), array( $said( $i ), $i['backup-room']['status'], $i['backup-room']['who'] ) );
		same( "$name: nobody says that all is as in the standard", false, isset( $i['standard-updraft'] ) );
		same( "$name: with the numbers", array( 1, 1, 1, 1 ), array( substr_count( $i['backup-room']['detail'], '6,811 MB of 10,240 MB are in use: backups 870 MB' ), substr_count( $i['backup-room']['detail'], 'One backup has 870 MB.' ), substr_count( $i['backup-room']['detail'], '1,075 MB are missing' ), substr_count( $i['backup-room']['detail'], 'the backups stay as they are: monthly.' ) ) );
		same( "$name: a click sets nothing either", array( false, array_values( $own ) ), array( GuardNgin_Fixes::apply( 'standard-updraft', 'Robin' )['ok'], sup_is( ...array_keys( $own ) ) ) );
	}
	bsp_points();
	unset( $GLOBALS['cron']['updraft_backup'] );
	$i = bsp_points();
	same( 'its timer gets lost: a person here reads what to press', array( 'ask', false, 1 ), array( $i['backup-schedule-files']['status'], isset( $i['backup-schedule-files']['who'] ), substr_count( $i['backup-schedule-files']['detail'], '"monthly"' ) ) );
	// A larger package.
	bsp_site( array( 3 => 870 ), null, $own, true );
	bsp_account( array( 10240, bsp_used( 5941 ) ) );
	bsp_night();
	bsp_account( array( 30000, bsp_used( 5941 ) ) );
	bsp_week();
	bsp_night();
	same( 'a larger package: now it is set', array( 'weekly', 'weekly', '8', '8' ), sup_is( ...array_keys( $own ) ) );
	// What is not about the space is still said.
	bsp_site( array( 3 => 870 ), null, $own + array( 'updraft_service' => array( 'googledrive' ), 'updraft_delete_local' => 0 ), false );
	bsp_account( array( 10240, bsp_used( 5941 ) ) );
	$i = bsp_points();
	same( 'another place too: only that is in the notice', array( 'Other settings of UpdraftPlus than usual: 1', 1, 0 ), array( $i['standard-updraft-other']['title'], substr_count( $i['standard-updraft-other']['detail'], 'googledrive' ), substr_count( $i['standard-updraft-other']['detail'], 'monthly' ) ) );
} );

group( 'backup: what takes the space', static function () use ( $bsp_both ) {
	bsp_site( array( 1 => 1000, 8 => 1000 ), null, $bsp_both + array( 'updraft_retain' => '4', 'updraft_retain_db' => '4' ), true );
	bsp_account( array( 10240, bsp_used( 6076 ) ) );
	$GLOBALS['sup_tables'] = (string) ( 76 * MB_IN_BYTES );
	$d = bsp_points()['backup-room']['detail'];
	// The parts before this one leave some files in wp-content.
	preg_match( '~the website with its database ([\d,]+) MB, mail and everything else ([\d,]+) MB~', $d, $m );
	$m = array_map( 'intval', str_replace( ',', '', $m + array( '', 0, 0 ) ) );
	same( 'used, by what, and what is missing', array( 1, 1, true, 6076, 1 ), array( substr_count( $d, '8,076 MB of 10,240 MB are in use' ), substr_count( $d, 'backups 2,000 MB' ), $m[1] >= 76 && $m[1] < 200, $m[1] + $m[2], substr_count( $d, '1,860 MB are missing' ) ) );
	same( 'no dash, no name of a program, nothing empty', 0, preg_match( "~\xe2\x80\x94|uapi|  |\\b0 MB~", $d ) );
	// Old files that nobody deletes are not free space.
	bsp_site( array( 1 => 100 ), null, $bsp_both, true );
	bsp_set( 1500, 5000, false );
	bsp_account( array( 9000, bsp_used( 3000 ) ) );
	$d = bsp_points()['backup-room']['detail'];
	same( 'files that UpdraftPlus does not know any more stay, so they count', 8000, bsp_note( 'rest' ) );
	same( 'and they are named', 1, substr_count( $d, 'old backup files that UpdraftPlus does not list any more 5,000 MB' ) );
	bsp_site( array( 1 => 100 ), null, $bsp_both, true );
	bsp_set( 400, 500, true, array( 'always_keep' => true ) );
	bsp_account( array( 10240, bsp_used( 3000 ) ) );
	bsp_points();
	same( 'a backup that a person keeps for ever, too', 3500, bsp_note( 'rest' ) );
	$GLOBALS['options'][ GuardNgin_Backup_New::STATE ] = array( 'time' => time(), 'keep' => array_keys( $GLOBALS['options']['updraft_backup_history'] ) );
	bsp_week();
	bsp_points();
	same( 'but not the mark that GuardNgin set itself for some days', 3000, bsp_note( 'rest' ) );
	bsp_site( array( 1 => 100, 8 => 300, 15 => 200, 22 => 900 ), array( 10240, 5000 ), $bsp_both, true );
	bsp_points();
	same( 'the largest of the last three', 300, bsp_note( 'set' ) );
	// Another place.
	$far = array( 'updraft_service' => array( 'googledrive' ), 'updraft_retain' => '2', 'updraft_retain_db' => '2' );
	bsp_site( array( 1 => 100 ), array( 10240, 5000 ), $bsp_both + $far, true );
	bsp_night();
	$i = bsp_points();
	same( 'another place: nobody knows how much fits there, so a person decides', array( array( '2', '2' ), 'ask', 1, array( 'googledrive' ) ), array( bsp_keeps(), $i['standard-updraft-list']['status'], substr_count( $i['standard-updraft-list']['detail'], 'enough space in that place' ), get_option( 'updraft_service' ) ) );
	GuardNgin_Fixes::apply( 'standard-updraft', 'Robin' );
	same( 'another place: with a click', array( array( '8', '8' ), array( 'googledrive' ) ), array( bsp_keeps(), get_option( 'updraft_service' ) ) );
} );

group( 'backup: when it starts', static function () use ( $bsp_eight ) {
	$hour = static function ( $at ) {
		return (int) ( new DateTimeImmutable( '@' . $at ) )->setTimezone( new DateTimeZone( 'Asia/Kuala_Lumpur' ) )->format( 'G' );
	};
	bsp_site( array(), array( 10240, 2000 ), array(), false, array() );
	bsp_night();
	$at = $GLOBALS['cron']['updraft_backup'];
	same( 'the first one: in the next night', array( true, true, $at ), array( $at > time(), $at < time() + 25 * HOUR_IN_SECONDS, $GLOBALS['cron']['updraft_backup_database'] ) );
	same( 'not in the hour of our round', array( true, HOUR_IN_SECONDS ), array( $hour( $at ) < 5, GuardNgin_Schedule::next( $at + 1 ) - $at ) );
	same( 'the filter is gone', array(), array_filter( (array) ( $GLOBALS['hooks']['updraftplus_schedule_firsttime_files'] ?? array() ) ) );
	// There is a good one already.
	foreach ( array( 1 => 6, 3 => 4, 6 => 1 ) as $days => $wait ) {
		bsp_site( array( $days => 100 ), array( 10240, 2000 ), array(), true, array() );
		bsp_night();
		$in = $GLOBALS['cron']['updraft_backup'] - time();
		same( "a complete one is $days days old: about 7 days after it", true, abs( $in - $wait * DAY_IN_SECONDS ) <= DAY_IN_SECONDS / 2 + 600 && $hour( $GLOBALS['cron']['updraft_backup'] ) < 5 );
	}
	bsp_site( array( 20 => 100 ), array( 10240, 2000 ), array(), true, array() );
	bsp_night();
	same( 'the last one is old: in the next night', true, $GLOBALS['cron']['updraft_backup'] < time() + 25 * HOUR_IN_SECONDS );
	// From every two weeks to every week.
	bsp_site( array( 1 => 100 ), array( 10240, 2000 ), array( 'updraft_interval' => 'fortnightly', 'updraft_interval_database' => 'fortnightly' ) + $bsp_eight, true );
	bsp_night();
	same( 'every two weeks becomes weekly: also in the night, not when UpdraftPlus likes', array( 'weekly', true, true ), array( get_option( 'updraft_interval' ), $hour( $GLOBALS['cron']['updraft_backup'] ) < 5, $GLOBALS['cron']['updraft_backup'] === $GLOBALS['cron']['updraft_backup_database'] ) );
	// Only the database is wrong.
	bsp_site( array( 1 => 100 ), array( 10240, 2000 ), array( 'updraft_interval_database' => 'manual' ) + $bsp_eight, true, array( 'updraft_backup' ) );
	$at = $GLOBALS['cron']['updraft_backup'] = time() + 3 * DAY_IN_SECONDS;
	bsp_night();
	same( 'the database starts together with the files, whose time stays', array( $at, $at ), array( $GLOBALS['cron']['updraft_backup'], $GLOBALS['cron']['updraft_backup_database'] ) );
	bsp_site( array( 1 => 100 ), array( 10240, 2000 ), array( 'updraft_interval' => 'monthly' ) + $bsp_eight, true );
	$at = $GLOBALS['cron']['updraft_backup_database'] = time() + 2 * DAY_IN_SECONDS;
	bsp_night();
	same( 'the other way round', array( $at, $at ), array( $GLOBALS['cron']['updraft_backup'], $GLOBALS['cron']['updraft_backup_database'] ) );
} );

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

group( 'backup: more often than every week', static function () use ( $bsp_eight ) {
	$S = 'GuardNgin_Backup_Space';
	// Schedule, numbers before, MB of the account, in use without backups => what the night makes of it on a website that agreed. One backup has 100 MB.
	foreach ( array(
		'daily, no number yet: 8 days'                 => array( 'daily', null, 10000, 2000, 'daily daily 8 8' ),
		'daily, at 89%: still 8, never 6 or 4'         => array( 'daily', null, 10000, 8000, 'daily daily 8 8' ),
		'daily, and 8 do not fit: nothing is set'      => array( 'daily', '2', 10000, 8150, 'daily daily 2 2' ),
		'daily, and somebody has 30, which fit'        => array( 'daily', '30', 10000, 2000, 'daily daily 30 30' ),
		'daily, 30 do not fit: they stay too'          => array( 'daily', '30', 10000, 6500, 'daily daily 30 30' ),
		'daily, no limit'                              => array( 'daily', '30', 0, 5500, 'daily daily 30 30' ),
		'every 12 hours: 16'                           => array( 'twicedaily', '4', 10000, 2000, 'twicedaily twicedaily 16 16' ),
		'every 12 hours, 16 do not fit, 8 would'       => array( 'twicedaily', '4', 10000, 7500, 'twicedaily twicedaily 4 4' ),
		'every 3 days: 8, 24 days'                     => array( 'every3days', '2', 10000, 2000, 'every3days every3days 8 8' ),
		'every 3 days, little space: 4, 12 days'       => array( 'every3days', '2', 10000, 8400, 'every3days every3days 4 4' ),
		'every two weeks becomes weekly'               => array( 'fortnightly', '2', 10000, 2000, 'weekly weekly 8 8' ),
		'once a month becomes weekly'                  => array( 'monthly', '2', 10000, 2000, 'weekly weekly 8 8' ),
		'none becomes weekly'                          => array( 'manual', '2', 10000, 2000, 'weekly weekly 8 8' ),
		'weekly, and somebody has 12: they stay'       => array( 'weekly', '12', 10000, 2000, 'weekly weekly 12 12' ),
	) as $name => $r ) {
		bsp_site( array( 1 => 100 ), null, bsp_plan( $r[0], $r[0], $r[1] ), true );
		bsp_account( array( $r[2], bsp_used( $r[3] ) ) );
		bsp_night();
		same( $name, $r[4], bsp_now() );
		$before = get_option( 'updraft_retain' );
		bsp_week();
		bsp_night();
		bsp_week();
		bsp_night();
		same( "$name: and it stays like that", array( $r[4], $before ), array( bsp_now(), get_option( 'updraft_retain' ) ) );
	}
	same( 'a schedule as people call it', array( 'never by itself', 'daily', 'every 12 hours', 'monthly', 'every 3 days', 'unknown', 'set, but without a timer' ), array_map( array( $S, 'name' ), array( 'manual', 'daily', 'twicedaily', 'monthly', 'every3days', 'unknown', '' ) ) );
	same( 'a schedule in words', array( 'every 12 hours', 'every day', 'every 3 days', 'every week', 'every 14 days' ), array_map( array( $S, 'called' ), array( 'twicedaily', 'daily', 'every3days', 'weekly', 'fortnightly' ) ) );
	// What it says.
	bsp_site( array( 1 => 100 ), array( 10000, 2000 ), bsp_plan( 'daily', 'daily', '2' ), true );
	$i = bsp_points()['standard-updraft'];
	same( 'by itself: it does not say "every week", and the schedule stays', array( 'fix', 'Settings of UpdraftPlus that GuardNgin sets: 2', 1 ), array( $i['status'], $i['title'], substr_count( $i['detail'], 'Somebody has chosen a backup every day. That is more often than the standard, one every week, so it stays.' ) ) );
	bsp_site( array( 1 => 100 ), null, bsp_plan( 'daily', 'daily', '2' ) );
	bsp_account( array( 10000, bsp_used( 5500 ) ) );
	$i = bsp_points()['standard-updraft-list'];
	same( 'the question: how far back, and that the schedule stays', array( 'ask', 1, 1, 0 ), array( $i['status'], substr_count( $i['detail'], 'now "2", the standard is "8". One every day: with 8 of them the website can go back 8 days.' ), substr_count( $i['detail'], 'Somebody has chosen a backup every day. That is more often than the standard, one every week, so it stays.' ), substr_count( $i['detail'], 'How often' ) ) );
	GuardNgin_Fixes::apply( 'standard-updraft', 'Robin' );
	same( 'the click: the schedule stays', 'daily daily 8 8', bsp_now() );
	bsp_site( array( 1 => 100 ), null, bsp_plan( 'daily', 'daily', '2' ), true );
	bsp_account( array( 10000, bsp_used( 8150 ) ) );
	bsp_night();
	$i = bsp_points();
	same( 'not even 8 days fit: one point for the team, with the numbers', array( array( 'backup-room' ), 1, 1 ), array( bsp_open_points(), substr_count( $i['backup-room']['detail'], 'For 8 of them, a new one and some free space 50 MB are missing.' ), substr_count( $i['backup-room']['detail'], 'GuardNgin never keeps fewer than 8, to go back 8 days, so the backups stay as they are: daily.' ) ) );
	bsp_site( array( 1 => 100 ), array( 10000, 2000 ), bsp_plan( 'daily', 'daily' ), true );
	bsp_night();
	same( 'it gets tight later: 8 stay, and nobody says that it will be fewer', array( array( '8 8', '8 8' ), 'daily daily 8 8', 1, 0 ), array( bsp_two( 10000, bsp_used( 8150 ) ), bsp_now(), substr_count( bsp_points()['backup-room']['detail'], 'GuardNgin never keeps fewer than 8, so it changes nothing.' ), substr_count( bsp_points()['backup-room']['detail'], 'one step at a time' ) ) );
	// Nobody knows the space.
	bsp_site( array( 1 => 100 ), null, bsp_plan( 'daily', 'daily', '6' ), true );
	bsp_night();
	same( 'nobody knows the space: what is there stays', 'daily daily 6 6', bsp_now() );
	// The timer gets lost.
	bsp_site( array( 1 => 100 ), array( 10000, 2000 ), bsp_plan( 'daily', 'daily', '8' ), true );
	bsp_night();
	unset( $GLOBALS['cron']['updraft_backup'] );
	bsp_night();
	same( 'its timer gets lost: it comes back daily', array( 'daily daily 8 8', true ), array( bsp_now(), isset( $GLOBALS['cron']['updraft_backup'] ) ) );
} );

group( 'backup: somebody chooses another schedule after GuardNgin', static function () {
	bsp_site( array( 1 => 100 ), array( 10000, 2000 ), array(), false, array() );
	bsp_night();
	$GLOBALS['options'][ GuardNgin_Standard::OPTION ]['updraft']['agreed'] = time();
	bsp_points();
	bsp_night();
	$said = static function () {
		return bsp_events( 'Somebody changed settings of UpdraftPlus' );
	};
	same( 'GuardNgin has set it, and that is no change of somebody', array( 'weekly weekly 8 8', 0 ), array( bsp_now(), $said() ) );
	$GLOBALS['options'] = bsp_plan( 'daily', 'daily' ) + $GLOBALS['options'];
	bsp_night();
	bsp_points();
	bsp_week();
	bsp_night();
	same( 'daily: it stays, one line in History, no point', array( 'daily daily 8 8', 1, 1, array() ), array( bsp_now(), $said(), bsp_events( 'How often it saves the files: before weekly, then daily. It stays like that. How often it saves the database: before weekly, then daily. It stays like that.' ), bsp_open_points() ) );
	$GLOBALS['options'] = bsp_plan( 'twicedaily', 'twicedaily' ) + $GLOBALS['options'];
	$i = bsp_points()['standard-updraft-number'];
	same( 'every 12 hours: counted at once, not next week', array( 'fix', 'GuardNgin changes how many backups are kept: from 8 to 16' ), array( $i['status'], $i['title'] ) );
	bsp_night();
	same( 'every 12 hours: 16, so it still goes back 8 days', array( 'twicedaily twicedaily 16 16', 2 ), array( bsp_now(), $said() ) );
	$GLOBALS['options'] = bsp_plan( 'weekly', 'weekly' ) + $GLOBALS['options'];
	bsp_night();
	same( 'weekly again: nothing is deleted for that, as long as all fit', array( 'weekly weekly 16 16', 3, array( '16 16', '16 16' ) ), array( bsp_now(), $said(), bsp_two( 100000, 2000 ) ) );
	same( '16 do not fit, and 8 do', array( '16 16', '8 8' ), bsp_two( 10000, bsp_used( 7000 ) ) );
	$GLOBALS['options'] = bsp_plan( 'monthly', 'monthly' ) + $GLOBALS['options'];
	bsp_night();
	same( 'once a month: it stays too, and that one is in a notice', array( 'monthly monthly 8 8', 4, array( 'standard-updraft-changed' ) ), array( bsp_now(), $said(), bsp_open_points() ) );
	// Not enough space for 16.
	bsp_site( array( 1 => 100 ), null, bsp_plan( 'weekly', 'weekly', '8' ), true );
	bsp_account( array( 10000, bsp_used( 7000 ) ) );
	bsp_night();
	$GLOBALS['options'] = bsp_plan( 'twicedaily', 'twicedaily' ) + $GLOBALS['options'];
	bsp_account( array( 10000, bsp_used( 7500 ) ) );
	bsp_night();
	same( 'every 12 hours, and 16 do not fit: 8 stay, and the team reads it', array( 'twicedaily twicedaily 8 8', array( 'backup-room' ) ), array( bsp_now(), bsp_open_points() ) );
} );

group( 'backup: files and database with different schedules', static function () {
	// The next time of the database is not ours to change.
	$go = static function ( $plan, $rest = 2000, $cron = array() ) {
		bsp_site( array( 1 => 100 ), null, $plan, true );
		bsp_account( array( 10000, bsp_used( $rest ) ) );
		$GLOBALS['cron'] = $cron + $GLOBALS['cron'];
		bsp_night();
		return bsp_now();
	};
	same( 'files weekly, database daily: both stay. The database goes back 15 days', 'weekly daily 8 15', $go( bsp_plan( 'weekly', 'daily', '2' ) ) );
	same( 'somebody has 30 of the database', 'weekly daily 8 30', $go( bsp_plan( 'weekly', 'daily', '2', '30' ) ) );
	$at = time() + 5 * HOUR_IN_SECONDS;
	same( 'files once a month: weekly, together with the next database', array( 'weekly daily 8 15', $at ), array( $go( bsp_plan( 'monthly', 'daily', '2' ), 2000, array( 'updraft_backup_database' => $at ) ), $GLOBALS['cron']['updraft_backup'] ) );
	same( 'files daily, no database: daily with the files', array( 'daily daily 8 8', true ), array( $go( bsp_plan( 'daily', 'manual', '2' ) ), $GLOBALS['cron']['updraft_backup'] === $GLOBALS['cron']['updraft_backup_database'] ) );
	$go( bsp_plan( 'weekly', 'daily', '2' ) );
	$i = bsp_points();
	same( 'UpdraftPlus is told two numbers', 1, substr_count( $i['backup-number']['team'], 'keep 8 of the files and 15 of the database' ) );
	// 7,100 + 9 x 100 = 8,000. And 7 databases more, each with 1 MB.
	same( 'the databases need space too', array( 'weekly daily 8 15', 'weekly daily 6 15' ), array( $go( bsp_plan( 'weekly', 'daily', '2' ), 7093 ), $go( bsp_plan( 'weekly', 'daily', '2' ), 7094 ) ) );
	// Most backups have only one half now. UpdraftPlus deletes these too.
	bsp_site( array( 1 => 100 ), null, bsp_plan( 'weekly', 'daily', '8', '15' ), true );
	foreach ( array( 1.5, 2.5 ) as $days ) {
		bsp_set( $days, 100 );
		foreach ( array( 'plugins', 'themes', 'uploads', 'others' ) as $part ) {
			unset( $GLOBALS['options']['updraft_backup_history'][ time() - (int) ( $days * DAY_IN_SECONDS ) ][ $part ] );
		}
	}
	bsp_account( array( 10000, bsp_used( 2000 ) ) );
	bsp_points();
	same( 'a backup with only the database goes away one day, so it is not "the rest"', array( 2000 + 2 * 99, 1 ), array( bsp_note( 'rest' ), bsp_note( 'base' ) ) );
	$list = static function () {
		$i = bsp_points();
		return isset( $i['backup-incomplete'] ) ? $i['backup-incomplete']['title'] : '';
	};
	$times = array_keys( $GLOBALS['options']['updraft_backup_history'] );
	rsort( $times );
	$a = $list();
	unset( $GLOBALS['options']['updraft_backup_history'][ $times[1] ]['db'] );
	$b = $list();
	$GLOBALS['options']['updraft_backup_history'][ $times[1] ]['plugins'] = array( 'gone.zip' );
	$c = $list();
	$GLOBALS['options']['updraft_interval_database'] = 'weekly';
	same( 'and nobody reads that it is not complete. But one without anything, and with the same schedule each', array( '', 'Incomplete backups in the list: 1', 'Incomplete backups in the list: 1', 'Incomplete backups in the list: 2' ), array( $a, $b, $c, $list() ) );
	bsp_site( array( 1 => 100 ), array( 10000, 2000 ), bsp_plan( 'weekly', 'daily', '2', '5' ) );
	$i = bsp_points()['standard-updraft-list']['detail'];
	same( 'the question names both', array( 1, 1, 1 ), array( substr_count( $i, 'One every week: with 8 of them the website can go back 8 weeks.' ), substr_count( $i, 'One every day: with 15 of them the website can go back 15 days.' ), substr_count( $i, 'Somebody has chosen a backup of the database every day.' ) ) );
	$k = GuardNgin_Backup_Space::numbers();
	same( 'the command shows both', array( array( 'files' => 8, 'database' => 15 ), array( 'files' => 'weekly', 'database' => 'daily' ) ), array( $k['guardngin_wants'], $k['schedule'] ) );
} );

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

group( 'backup: the file of cPanel', static function () {
	$S = 'GuardNgin_Backup_Space';
	bsp_site( array(), null );
	$get = static function ( $text, ...$more ) use ( $S ) {
		bsp_cpanel( $text, ...$more );
		$is = $S::account();
		return $is ? array( $is['from'], $is['quota'], $is['used'], $is['files'] ?? null, $is['files_most'] ?? null ) : $is;
	};
	// As on two real servers.
	$one = '{"data":[5274488832,11806965760,6532476928,39033,null,null],"VERSION":"2.5"}';
	$two = '{"data":[9216610304,10737418240,1520807936,28935,250000,221065],"VERSION":"2.5"}';
	same( 'a real one, without a limit for the number of files', array( 'file', 11260, 5031, 39033, null ), $get( $one ) );
	same( 'no program is started', array(), $GLOBALS['bsp_asked'] );
	same( 'a real one with both, and another order of the keys', array( array( 'file', 10240, 8790, 28935, 250000 ), array( 'file', 10240, 8790, 28935, 250000 ) ), array( $get( $two ), $get( '{"VERSION":"2.5","data":[9216610304,10737418240,1520807936,28935,250000,221065]}' ) ) );
	// The second review of 1 January 2027: a file with KB in it was read as "4 MB of 10 MB in use".
	$kb = static function ( $quota, $used ) {
		return wp_json_encode( array( 'data' => array( $used * 1024, $quota * 1024, ( $quota - $used ) * 1024, 39033, null, null ) ) );
	};
	bsp_eight();
	$was = bsp_note( 'quota' );
	$a   = array( $get( $kb( 10240, 4200 ) ) );
	$a[] = bsp_start( 'updraft_backup', true, true );
	foreach ( array( 1, 2, 3 ) as $n ) {
		bsp_cpanel( $kb( 10240, 4200 ) );
		bsp_hours( 24 * 8 );
		bsp_night();
	}
	same( 'KB: no answer, no backup is stopped, and the number stays', array( null, true, array( '8', '8' ), $was, false ), array( $a[0], $a[1], bsp_keeps(), bsp_note( 'quota' ), isset( bsp_points()['backup-room'] ) ) );
	// A new website: without a backup nobody can see it. With the first one what was noted before it goes too.
	bsp_site( array(), null, array(), true );
	foreach ( array( 1, 2 ) as $n ) {
		bsp_cpanel( $kb( 10240, 4200 ) );
		bsp_hours( 24 * 8 );
		bsp_night();
	}
	$a = array( bsp_note( 'quota' ), bsp_start( 'updraft_backup', true, true ) );
	bsp_set( 0.05, 100 );
	bsp_hours( 24 * 8 );
	bsp_cpanel( $kb( 10240, 4200 ) );
	bsp_night();
	same( 'KB: seen with the first backup', array( array( 10, true ), null, 'weekly weekly 4 4', false ), array( $a, bsp_note( 'quota' ), bsp_now(), isset( bsp_points()['backup-room'] ) ) );
	bsp_eight();
	bsp_account( array( 10240, 4200 ) );
	same( 'KB: then the program is asked', array( 'cpanel', 10240, 4200, null, null ), $get( $kb( 10240, 4200 ) ) );
	bsp_account( array( 10, 5 ) );
	same( 'a program with less than the backups have: no answer either', null, $get( null ) );
	bsp_account( null );
	// The backups have 100 MB.
	$mb = static function ( $quota, $used, ...$more ) use ( $get ) {
		return $get( wp_json_encode( array( 'data' => array( $used * MB_IN_BYTES, $quota * MB_IN_BYTES, max( 0, $quota - $used ) * MB_IN_BYTES, 1, null, null ) ) ), ...$more ) ? 'yes' : 'no';
	};
	same( 'in use: as much as the backups, and one MB less', array( 'yes', 'no' ), array( $mb( 10240, 100 ), $mb( 10240, 99 ) ) );
	same( 'the limit: as much as the backups, and one MB less', array( 'yes', 'no' ), array( $mb( 100, 100 ), $mb( 99, 100 ) ) );
	same( 'no limit: only what is in use counts', array( array( 'file', 0, 4200, 1, null ), null ), array( $get( '{"data":[4404019200,0,0,1,null,null]}' ), $get( '{"data":[4300800,0,0,1,null,null]}' ) ) );
	same( 'a file from before the backup: in use was less than that, and that can be true', 'yes', $mb( 10240, 50, 2 ) );
	same( 'a file from before the backup: but not with a limit below it', 'no', $mb( 60, 50, 2 ) );
	bsp_site( array(), null );
	bsp_file( 'log.0123456789ab.txt', 200 * MB_IN_BYTES, time() - DAY_IN_SECONDS );
	same( 'only files of backups count', 'yes', $mb( 10240, 50 ) );
	bsp_site( array(), null );
	same( 'the folder has another name than the account', array( 'file', 11260 ), array_slice( (array) $get( $one, 0.02, 'shopmy' ), 0, 2 ) );
	$file = bsp_cpanel( $one );
	$S::$home = array( ABSPATH . 'home/shop/public_html/blog', ABSPATH . 'home' );
	same( 'WordPress in a folder below', 11260, $S::account()['quota'] );
	// An old home folder was copied into the website.
	$copy = static function ( $in ) {
		mkdir( "$in/.cpanel/datastore", 0777, true );
		foreach ( array( basename( $in ), 'shop' ) as $name ) {
			file_put_contents( "$in/.cpanel/datastore/_Cpanel::Quota.pm__$name", '{"data":[1048576,2097152,1048576]}' );
		}
	};
	$copy( ABSPATH . 'home/shop/public_html' );
	$copy( ABSPATH . 'home/shop/public_html/blog' );
	same( 'a copy in the folder of the website: the real one counts', 11260, $S::account()['quota'] );
	unlink( $file );
	same( 'a copy in the folder of the website, and no real one: nobody knows', null, $S::account() );
	$S::$home = array( ABSPATH . 'home/shop', ABSPATH . 'home' );
	$copy( ABSPATH . 'home/other' );
	same( 'WordPress is the home folder itself: nobody knows', null, $S::account() );
	$S::$home = array( ABSPATH . 'home/shop/not-there', ABSPATH . 'home' );
	same( 'no answer about the owner: nobody knows', null, $S::account() );
	// PHP may look only into the folder of the website, so it does not see where the account ends. In that folder lies the copy. A PHP of its own.
	$code = 'foreach(array("MINUTE"=>60,"HOUR"=>3600,"DAY"=>86400,"WEEK"=>604800) as $k=>$v){define($k."_IN_SECONDS",$v);}define("KB_IN_BYTES",1024);define("MB_IN_BYTES",1048576);define("ABSPATH",' . var_export( realpath( ABSPATH . 'home/shop/public_html/blog' ) . '/', true ) . ');function untrailingslashit($a){return rtrim($a,"/");}function wp_normalize_path($a){return $a;}foreach(array("sight","backup-space") as $f){require ' . var_export( GUARDNGIN_DIR . 'includes/class-guardngin-', true ) . '.$f.".php";}$m=new ReflectionMethod("GuardNgin_Backup_Space","file");PHP_VERSION_ID<80100&&$m->setAccessible(true);ini_set("open_basedir",dirname(ABSPATH));echo is_file(dirname(ABSPATH)."/.cpanel/datastore/_Cpanel::Quota.pm__public_html")?"copy ":"",json_encode($m->invoke(null));';
	same( 'PHP sees only the folder of the website: nobody knows', 'copy null', trim( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -n -d error_reporting=-1 -d display_errors=1 -r ' . escapeshellarg( $code ) . ' 2>&1' ) ) );
	// Two accounts: nobody knows which one it is.
	$file = bsp_cpanel( $one, 0.02, 'shopmy' );
	copy( $file, dirname( $file ) . '/_Cpanel::Quota.pm__other' );
	same( 'two of them, and none has the name of the folder', null, $S::account() );
	copy( $file, dirname( $file ) . '/_Cpanel::Quota.pm__shop' );
	same( 'the one with the name of the folder', 11260, $S::account()['quota'] );
	// What is no such file.
	$file = bsp_cpanel( $one );
	rename( $file, "$file.real" );
	symlink( "$file.real", $file );
	same( 'a link', null, $S::account() );
	$file = bsp_cpanel( null );
	mkdir( $file );
	same( 'a folder', null, $S::account() );
	same( 'more than 1 KB', null, $get( $one . str_repeat( ' ', 1024 ) ) );
	$file = bsp_cpanel( $one );
	chmod( $file, 0 );
	is_readable( $file ) || same( 'PHP may not read it', null, $S::account() );
	foreach ( array(
		'empty'                       => '',
		'cut off'                     => substr( $one, 0, 50 ),
		'no list'                     => '{"data":"5274488832"}',
		'another answer'              => '{"data":{"megabytes_used":"5030","megabyte_limit":"11260"}}',
		'too short'                   => '{"data":[5274488832,11806965760]}',
		'texts'                       => '{"data":["5274488832","11806965760","6532476928"]}',
		'broken numbers'              => '{"data":[5274488832.5,11806965760,6532476928]}',
		'below 0'                     => '{"data":[-5,11806965760,11806965765]}',
		'nothing in use'              => '{"data":[0,11806965760,11806965760]}',
		'the three do not fit'        => '{"data":[5274488832,11806965760,9532476928]}',
		'in MB, not in bytes'         => '{"data":[5030,11260,6230]}',
		'no limit, and still a rest'  => '{"data":[5274488832,0,6532476928]}',
		'the limit is a word'         => '{"data":[5274488832,"unlimited",null]}',
	) as $name => $text ) {
		same( "as if it was not there: $name", null, $get( $text ) );
		same( "then the programs: $name", $S::ASK, $GLOBALS['bsp_asked'] );
	}
	same( 'more in use than allowed', array( array( 10240, 10300 ), array( 10240, 10300 ) ), array( array_slice( $get( '{"data":[10800332800,10737418240,0,5,null,null]}' ), 1, 2 ), array_slice( $get( '{"data":[10800332800,10737418240,-62914560,5,null,null]}' ), 1, 2 ) ) );
	same( 'no limit', array( array( 0, 5031 ), array( 0, 5031 ) ), array( array_slice( $get( '{"data":[5274488832,0,0,39033,null,null]}' ), 1, 2 ), array_slice( $get( '{"data":[5274488832,null,null,39033,null,null]}' ), 1, 2 ) ) );
	// Its age.
	bsp_cpanel( $one, 1.9 );
	$a = $S::account();
	bsp_cpanel( $one, 2.1 );
	$b = $S::account();
	same( 'up to 2 days: new. Then old, and the programs are asked', array( false, true, $S::ASK ), array( $a['old'], $b['old'], $GLOBALS['bsp_asked'] ) );
	bsp_account( array( 20000, 3000 ) );
	bsp_cpanel( $one, 2.1 );
	same( 'a program that answers is newer', array( 'cpanel', 20000 ), array_slice( array_values( $S::account() ), 0, 2 ) );
	bsp_account( null );
	same( '90 days: as if it was not there. And a time that has not come yet', array( 11260, null, null ), array( $get( $one, 89 )[1], $get( $one, 91 ), $get( $one, -2 ) ) );
	// Backups since then.
	bsp_site( array( 1 => 100 ), null );
	bsp_cpanel( $one, 0.5 );
	$is = static function () use ( $S ) {
		$a = $S::account();
		return array( $a['used'], $a['old'] );
	};
	same( 'the newest backup is older than it', array( 5031, false ), $is() );
	bsp_cpanel( $one, 1.5 );
	same( 'the newest backup is newer: what was in use says nothing about now', array( 5031, true ), $is() );
	bsp_cpanel( $one, 0.5 );
	unlink( glob( GuardNgin_Tools::updraft_dir() . '/*-themes.zip' )[0] );
	same( 'something was deleted after it: the same', array( 5031, true ), $is() );
	bsp_cpanel( $one, -0.01 );
	same( 'a newer file knows that already', array( 5031, false ), $is() );
} );

group( 'backup: the real server, where no program answers', static function () {
	$S        = 'GuardNgin_Backup_Space';
	// What the program of cPanel says there to a normal account.
	$no       = "[2027-01-01 10:39:35 +0800] warn [uapi] Failed to execute /usr/local/cpanel/cpanel: No such file or directory\n\tat bin/apitool.pl line 278.\n";
	$S::$run  = static function ( $c ) use ( $no ) {
		$GLOBALS['bsp_asked'][] = $c;
		return 0 === strpos( $c, 'quota' ) ? null : $no;
	};
	bsp_site( array( 1 => 100 ), null, bsp_plan( 'weekly', 'weekly', '8' ), true );
	$S::$run  = static function ( $c ) use ( $no ) {
		$GLOBALS['bsp_asked'][] = $c;
		return 0 === strpos( $c, 'quota' ) ? null : $no;
	};
	bsp_cpanel( null );
	same( 'its words are no answer', array( null, $S::ASK ), array( $S::account(), $GLOBALS['bsp_asked'] ) );
	bsp_cpanel( '{"data":[9216610304,10737418240,1520807936,28935,250000,221065],"VERSION":"2.5"}' );
	$a = $S::account();
	same( 'the file says it', array( 'file', 10240 ), array( $a['from'], $a['quota'] ) );
	bsp_points();
	$k = $S::numbers();
	same( 'the number of files is kept, and nobody reads a point about it', array( 28935, 250000, 0 ), array( $k['files'], $k['files_most'], substr_count( wp_json_encode( array_column( bsp_points(), 'detail' ) ), '28935' ) ) );
	// A real program that fails, with its words on the other way out too. Only what it says as an answer is read.
	$dir = ABSPATH . 'programs';
	is_dir( $dir ) || mkdir( $dir );
	file_put_contents( "$dir/uapi", "#!/bin/sh\necho '[x] warn [uapi] Failed {\"data\":1}' >&2\nprintf '%s' " . escapeshellarg( $no ) . "\nexit 1\n" );
	chmod( "$dir/uapi", 0755 );
	$S::$run = null;
	$c       = new ReflectionMethod( $S, 'command' );
	PHP_VERSION_ID < 80100 && $c->setAccessible( true );
	$text = (string) $c->invoke( null, escapeshellarg( "$dir/uapi" ), microtime( true ) + 60 );
	$d    = new ReflectionMethod( $S, 'cpanel' );
	PHP_VERSION_ID < 80100 && $d->setAccessible( true );
	same( 'a program that fails', array( $no, null, null ), array( $text, $d->invoke( null, $text ), $d->invoke( null, "warn {\n" . $text ) ) );
	bsp_account( null );
} );

group( 'backup: an old file of cPanel', static function () {
	$S   = 'GuardNgin_Backup_Space';
	$day = static function () {
		$s          = get_option( GuardNgin_Backup_Space::OPTION );
		$s['time'] -= 20 * HOUR_IN_SECONDS;
		update_option( GuardNgin_Backup_Space::OPTION, $s );
		bsp_night();
	};
	$new = bsp_plan( 'weekly', 'weekly' );
	// Nothing known from before.
	bsp_site( array( 5 => 100 ), null, $new, true );
	bsp_cpanel_mb( 10000, 2100, 10 );
	bsp_night();
	$k = $S::numbers();
	same( 'the first look: 4, although 8 fit', array( '4', 8, false, 2100, 'file' ), array( get_option( 'updraft_retain' ), $k['fit'], $k['sure'], $k['used'], $k['from'] ) );
	$day();
	bsp_week();
	bsp_night();
	same( 'as long as it is old: 4', '4', get_option( 'updraft_retain' ) );
	bsp_site( array( 1 => 100 ), null, $new, true );
	bsp_cpanel_mb( 10000, 2100, 3 );
	bsp_night();
	same( 'why only 4: the numbers are old, not the space', array( array( '4', '4' ), 1, 0 ), array( bsp_keeps(), substr_count( bsp_points()['backup-number']['team'], 'GuardNgin keeps 4 and not 8, because the numbers of cPanel are from ' . wp_date( 'Y-m-d H:i', time() - 3 * DAY_IN_SECONDS ) . ': older than 2 days, or older than the last backup.' ), substr_count( bsp_points()['backup-number']['team'], 'because of the space' ) ) );
	// Numbers from before the newest backup count without the backups that came after them.
	bsp_site( array( 1 => 100, 5 => 100 ), null, $new, true );
	bsp_cpanel_mb( 10000, 2100, 3 );
	bsp_points();
	same( 'the first look: a backup that came after the file is not in its number', array( 2000, false ), array( bsp_note( 'rest' ), bsp_note( 'sure' ) ) );
	bsp_site( array( 5 => 100 ), null, $new, true );
	bsp_cpanel_mb( 10000, 2100, 10 );
	bsp_night();
	bsp_cpanel_mb( 10000, 2100 );
	$day();
	same( 'the next night with a new one: one step', array( '6', true ), array( get_option( 'updraft_retain' ), $S::numbers()['sure'] ) );
	$day();
	same( 'then a week', '6', get_option( 'updraft_retain' ) );
	bsp_week();
	bsp_night();
	same( 'and the next step', '8', get_option( 'updraft_retain' ) );
	// It is full, and the number is old: no backup is lost for it.
	bsp_cpanel_mb( 10000, 9900, 5 );
	bsp_week();
	bsp_night();
	same( 'an old number takes no backup away', array( '8', 2100, false ), array( get_option( 'updraft_retain' ), $S::numbers()['used'], $S::numbers()['sure'] ) );
	same( 'two new ones do', array( array( '8 8', '6 6' ), 9900 ), array( bsp_two( 10000, 9900 ), $S::numbers()['used'] ) );
	same( 'and somebody reads it', 1, substr_count( bsp_points()['backup-room']['detail'], '9,900 MB of 10,000 MB are in use: ' ) );
	// The limit counts, also of an old one that is newer than the last look.
	$s          = get_option( $S::OPTION );
	$s['asked'] = time() - 9 * DAY_IN_SECONDS;
	update_option( $S::OPTION, $s );
	bsp_cpanel_mb( 50000, 9900, 5 );
	bsp_week();
	$i = bsp_points();
	same( 'a larger package, and the file is old: the new limit, and the number stays', array( 50000, '6', false ), array( bsp_note( 'quota' ), get_option( 'updraft_retain' ), isset( $i['backup-room'] ) ) );
	// Full at the first look, with an old file.
	bsp_site( array( 20 => 1000 ), null, $new, true );
	bsp_cpanel_mb( 10000, 9500, 10 );
	$d = bsp_points()['backup-room']['detail'];
	same( 'the first look says the day of the number', 1, substr_count( $d, '9,500 MB of 10,000 MB are in use (on ' . wp_date( 'j F Y', time() - 10 * DAY_IN_SECONDS ) . ', cPanel has no newer number): ' ) );
	// Our team has looked later.
	bsp_site( array( 5 => 100 ), null, $new, true );
	bsp_cpanel_mb( 10000, 2100, 10 );
	$S::team( '30000', '2100' );
	bsp_night();
	bsp_week();
	bsp_night();
	same( 'what a person has entered is newer than an old file', array( 'team', 30000, '8' ), array( bsp_note( 'from' ), bsp_note( 'quota' ), get_option( 'updraft_retain' ) ) );
	// cPanel writes its file again, and a backup comes after that.
	bsp_cpanel_mb( 10000, 2100, 3 );
	$past = static function () {
		$s          = get_option( GuardNgin_Backup_Space::OPTION );
		$s['asked'] = time() - 4 * DAY_IN_SECONDS;
		update_option( GuardNgin_Backup_Space::OPTION, $s );
		bsp_week();
		bsp_points();
		return array( bsp_note( 'from' ), bsp_note( 'quota' ), bsp_note( 'sure' ) );
	};
	same( 'the limit in it is the one of that day: what the person said still counts', array( 'team', 30000, true ), $past() );
	bsp_cpanel_mb( 20000, 2100, 3 );
	same( 'another limit: nobody is sure any more', array( 'file', 20000, false ), $past() );
	bsp_cpanel( null );
	same( 'and that stays so when the file is gone', array( 'file', 20000, false ), $past() );
	bsp_cpanel_mb( 10000, 2100 );
	bsp_week();
	bsp_points();
	same( 'a new file knows it better', array( 'file', 10000 ), array( bsp_note( 'from' ), bsp_note( 'quota' ) ) );
	// More often than weekly, and the number is old.
	bsp_site( array( 1 => 100 ), null, bsp_plan( 'daily', 'daily', '30' ), true );
	bsp_cpanel_mb( 10000, 9000, 10 );
	$S::$free = 1000000;
	bsp_night();
	same( 'daily with 30, and the number is old: they stay', 'daily daily 30 30', bsp_now() );
	// Before a backup starts.
	foreach ( array( 'new and nearly full: no' => array( 9950, 1, false ), 'new, and there is space: yes' => array( 9000, 1, true ), 'old: nobody knows, so it starts' => array( 9950, 3, true ) ) as $name => $r ) {
		bsp_site( array( 7 => 100 ), null, bsp_plan( 'weekly', 'weekly', '8' ), true );
		bsp_cpanel_mb( 10000, $r[0], $r[1] );
		same( "before a backup: $name", $r[2], bsp_start( 'updraft_backup', true, false ) );
	}
	wipe( ABSPATH . 'home' );
	wipe( ABSPATH . 'programs' );
} );

group( 'backup: another plugin makes the backups', static function () {
	$other = array( 'active_plugins' => array( 'updraftplus/updraftplus.php', 'duplicator/duplicator.php' ) );
	bsp_site( array(), array( 10240, 2000 ), $other, false, array() );
	bsp_night();
	$i = bsp_points();
	same( 'nothing by itself, only a notice for the team', array( 'manual', false, 'info', 'team', true ), array( sup_is( 'updraft_interval' )[0], isset( $i['standard-updraft'] ), $i['standard-updraft-other']['status'], $i['standard-updraft-other']['who'], false !== strpos( $i['standard-updraft-other']['detail'], GuardNgin_Standard_Install::PLUGINS['updraft']['others']['duplicator'] ) ) );
	bsp_site( array( 2 => 100 ), array( 10240, 2000 ), $other + array( 'updraft_interval' => 'weekly', 'updraft_interval_database' => 'weekly', 'updraft_retain' => '2', 'updraft_retain_db' => '2' ), true );
	bsp_night();
	same( 'UpdraftPlus is the one in use', array( '8', '8' ), bsp_keeps() );
} );

group( 'backup: how old the newest one is', static function () use ( $bsp_eight ) {
	$is = static function ( $days, $every = array() ) use ( $bsp_eight ) {
		bsp_site( array( $days => 100 ), array( 10240, 2000 ), $every + $bsp_eight );
		$i = bsp_points()['backup-complete'];
		return array( $i['status'], GuardNgin_Tools::who( $i ), isset( $i['now'] ) );
	};
	$C = 'GuardNgin_Check_Backup';
	same( 'the days stand in one place', array( 8, 15 ), array( $C::LATE, $C::LOST ) );
	same( '7 days: fine', array( 'ok', '', false ), $is( '7.9' ) );
	same( '8 days: for our team', array( 'ask', 'team', false ), $is( '8.1' ) );
	same( '14 days: still', array( 'ask', 'team', false ), $is( '14.9' ) );
	same( '15 days: a thing to do, but not an alarm', array( 'ask', 'you', false ), $is( '15.1' ) );
	$month = array( 'updraft_interval' => 'monthly', 'updraft_interval_database' => 'monthly' );
	same( 'somebody wants it every month: 30 days are not late', array( 'ok', '', false ), $is( '30.5', $month ) );
	same( 'every month: 31 days are', array( 'ask', 'team', false ), $is( '31.5', $month ) );
	same( 'every month: 61 days', array( 'ask', 'you', false ), $is( '61.5', $month ) );
	$day = array( 'updraft_interval' => 'daily', 'updraft_interval_database' => 'daily' );
	same( 'every day: the same as every week', array( array( 'ok', '', false ), array( 'ask', 'team', false ) ), array( $is( '7.9', $day ), $is( '8.1', $day ) ) );
} );

group( 'backup: a damaged one does not count', static function () {
	$file = static function ( $n, $part ) {
		$list = $GLOBALS['options']['updraft_backup_history'];
		krsort( $list );
		return GuardNgin_Tools::updraft_dir() . '/' . ( (array) array_values( $list )[ $n ][ $part ] )[0];
	};
	// The disk was full: the file has an end, but not its own. UpdraftPlus has noted the size that it has.
	$cut = static function ( $n, $part ) use ( $file ) {
		$f    = $file( $n, $part );
		$time = filemtime( $f );
		$h    = fopen( $f, 'r+' );
		ftruncate( $h, (int) ( filesize( $f ) / 2 ) );
		fclose( $h );
		touch( $f, $time );
		clearstatcache();
		$list = $GLOBALS['options']['updraft_backup_history'];
		krsort( $list );
		$GLOBALS['options']['updraft_backup_history'][ array_keys( $list )[ $n ] ][ $part . '-size' ] = filesize( $f );
	};
	$make = static function () {
		bsp_site( array( 1 => 50, 8 => 50, 15 => 50, 22 => 50 ), array( 10000, 2000 ), bsp_plan( 'weekly', 'weekly' ), true );
		bsp_real();
		bsp_night();
	};
	$make();
	same( 'all are good: one request', array( 1, 20, 'Complete backups: 4' ), array( bsp_open(), count( get_option( GuardNgin_Backup_Look::FILES ) ), bsp_points()['backup-number']['title'] ) );
	$make();
	$cut( 1, 'others' );
	same( 'UpdraftPlus and the sizes say nothing about it', 'Complete backups: 4', bsp_points()['backup-number']['title'] );
	bsp_open();
	$i = bsp_points();
	same( 'the list of files at the end of the zip is missing', array( 'Complete backups: 3', 'ok' ), array( $i['backup-number']['title'], $i['backup-complete']['status'] ) );
	same( 'one quiet point for the team', array( 'info', 'team', 'Incomplete backups in the list: 1', 1 ), array( $i['backup-incomplete']['status'], $i['backup-incomplete']['who'], $i['backup-incomplete']['title'], substr_count( $i['backup-incomplete']['detail'], 'others file is damaged' ) ) );
	bsp_night();
	same( 'UpdraftPlus keeps one more, so 8 good ones stay', array( '9', '9' ), bsp_keeps() );
	same( 'and that stays so', array( array( '9', '9' ), 'ok', 1 ), array( bsp_keeps(), bsp_points()['standard-updraft']['status'], substr_count( bsp_points()['backup-number']['team'], 'Damaged ones do not count, so UpdraftPlus keeps so many more: 1.' ) ) );
	same( 'its files are not free space', true, bsp_note( 'rest' ) > 2000 - 150 - 1 );
	same( 'GuardNgin deletes nothing because of it', true, is_file( $file( 1, 'others' ) ) );
	// UpdraftPlus deletes it, when it is the oldest one.
	$list = $GLOBALS['options']['updraft_backup_history'];
	krsort( $list );
	unset( $GLOBALS['options']['updraft_backup_history'][ array_keys( $list )[1] ] );
	bsp_night();
	same( 'it is gone: one good one more, as long as all fit', array( '9', '9' ), bsp_keeps() );
	// The database without its last line.
	$make();
	$cut( 2, 'db' );
	bsp_open();
	same( 'a database that stops in the middle', array( 'Complete backups: 3', 1 ), array( bsp_points()['backup-number']['title'], substr_count( bsp_points()['backup-incomplete']['detail'], 'db file is damaged' ) ) );
	// The newest one: GuardNgin lets UpdraftPlus make a new one, as before.
	$make();
	$cut( 0, 'others' );
	bsp_open();
	$i = bsp_points();
	same( 'the newest one', array( 'Damaged files in the newest backup: 1', 1, false ), array( $i['backup-damaged']['title'], substr_count( $i['backup-damaged']['detail'], '(the end of the file is missing)' ), isset( $i['backup-incomplete'] ) ) );
	same( 'the size of it is not wrong, and nobody says so', 0, substr_count( $i['backup-damaged']['detail'], 'do not have the size' ) );
	// Each file is opened once.
	$f    = $file( 1, 'themes' );
	$time = filemtime( $f );
	$size = filesize( $f );
	file_put_contents( $f, str_repeat( 'x', $size ) );
	touch( $f, $time );
	clearstatcache();
	bsp_open();
	same( 'a file with the same size and time is not opened again', 'Complete backups: 3', bsp_points()['backup-number']['title'] );
	touch( $f, $time + 5 );
	clearstatcache();
	bsp_open();
	same( 'one that has changed is', 'Complete backups: 2', bsp_points()['backup-number']['title'] );
	$make();
	same( 'a slow server: a few files in each request', array( true, 20 ), array( bsp_open( true ) > 5, count( get_option( GuardNgin_Backup_Look::FILES ) ) ) );
	$make();
	$GLOBALS['cron'] += array( time() + 100 => array( 'updraft_backup_resume' => array( 'x' => array( 'schedule' => false, 'args' => array( 1, 'abcdef123456' ) ) ) ) );
	bsp_open();
	same( 'not while UpdraftPlus writes', false, get_option( GuardNgin_Backup_Look::FILES ) );
} );

group( 'backup: too little space for the next one', static function () use ( $bsp_eight ) {
	bsp_site( array( 7 => 500 ), array( 10000, 3000 ), $bsp_eight, true );
	same( 'enough', array( true, array() ), array( bsp_start( 'updraft_backup', true, true ), bsp_note( 'stop' ) ) );
	bsp_points();
	bsp_account( array( 10000, 9700 ) );
	same( 'too little: it does not start', false, bsp_start( 'updraft_backup', true, true ) );
	$i = bsp_points()['backup-room'];
	same( 'one point for the team', array( 'ask', 'team', 'A backup did not start: too little space in the hosting account' ), array( $i['status'], $i['who'], $i['title'] ) );
	same( 'it says how much is missing, and when it tries again', array( 1, 1, 1, 1 ), array( substr_count( $i['detail'], 'about 500 MB' ), substr_count( $i['detail'], '300 MB were free: 200 MB are missing' ), substr_count( $i['detail'], 'The next try: ' ), substr_count( $i['detail'], 'What helps:' ) ) );
	same( 'a person who clicks "Backup Now" knows why', array( true, true ), array( bsp_start( '', true, true ), bsp_start( 'updraft_backup', 1, 1 ) ) );
	same( 'the other half of the same backup: nothing to do', true, bsp_start( 'updraft_backup_database', false, false ) );
	same( 'the database alone is small', true, bsp_start( 'updraft_backup_database', false, true ) );
	same( 'somebody else has said no already', false, GuardNgin_Backup_Space::may_start( false, true, true ) );
	bsp_start( 'updraft_backup', true, true );
	bsp_account( array( 20000, 9700 ) );
	same( 'there is space again', array( true, array() ), array( bsp_start( 'updraft_backup', true, true ), bsp_note( 'stop' ) ) );
	same( 'the point goes', false, isset( bsp_points()['backup-room'] ) );
	bsp_account( null );
	same( 'nobody knows: it starts', true, bsp_start( 'updraft_backup', true, true ) );
	GuardNgin_Backup_Space::$free = 400;
	same( 'the disk of the server is full', false, bsp_start( 'updraft_backup', true, true ) );
	GuardNgin_Backup_Space::$free = 1000000;
	bsp_account( array( 10000, 9700 ) );
	$GLOBALS['options']['updraft_backup_history'] = array();
	same( 'the very first one: nobody knows how large it gets', true, bsp_start( 'updraft_backup', true, true ) );
	same( 'GuardNgin is asked by UpdraftPlus itself', 1, substr_count( file_get_contents( GUARDNGIN_DIR . 'guardngin.php' ), "add_filter( 'updraftplus_boot_backup'" ) );
} );

group( 'backup: old files', static function () use ( $bsp_eight ) {
	$dir = static function () {
		return array_map( 'basename', glob( GuardNgin_Tools::updraft_dir() . '/*' ) );
	};
	bsp_site( array( 1 => 100 ), array( 20000, 9000 ), $bsp_eight );
	same( 'none', false, isset( bsp_points()['backup-old-files'] ) );
	$a = bsp_set( 1800, 700, false );
	$b = bsp_set( 1500, 900, false );
	bsp_set( 20, 50, false ); // Not listed, but not old.
	bsp_file( 'log.0123456789ab.txt', 10, time() - 900 * DAY_IN_SECONDS );
	bsp_file( 'my-own-backup.zip', 10, time() - 900 * DAY_IN_SECONDS );
	$first = reset( $GLOBALS['options']['updraft_backup_history'] )['uploads'][0];
	bsp_file( preg_replace( '~^backup_\d{4}~', 'backup_2020', str_replace( '-uploads.zip', '-uploads2.zip', $first ) ), 10, time() - 900 * DAY_IN_SECONDS ); // Of a listed one.
	symlink( __FILE__, GuardNgin_Tools::updraft_dir() . '/' . str_replace( 'plugins', 'more', $a[1] ) );
	mkdir( GuardNgin_Tools::updraft_dir() . '/' . str_replace( '.zip', '9.zip', $a[1] ) );
	$all = $dir();
	$i   = bsp_points()['backup-old-files'];
	same( 'its button stands under Notice too', array( 'backup-old-files' ), $i['fixes'] );
	same( 'one point, with a button, for the team', array( 'ask', 'team', 'backup-old-files', 'Old backup files that UpdraftPlus does not list any more: 10' ), array( $i['status'], $i['who'], $i['fix'], $i['title'] ) );
	$day = wp_date( 'Y-m-d', time() - 1800 * DAY_IN_SECONDS );
	same( 'names, dates and sizes', array( 1, 1, 1 ), array( substr_count( $i['detail'], $day . ': ' . substr( $a[0], 0, -6 ) . ' (5 files: db, plugins, themes, uploads, others), 700 MB' ), substr_count( $i['detail'], ', 900 MB' ), substr_count( $i['detail'], '1,600 MB' ) ) );
	same( 'a question before it, which says that there is no way back', 1, substr_count( $i['confirm'], 'no Undo' ) );
	bsp_night();
	bsp_points();
	same( 'never by itself', array( $all, false ), array( $dir(), GuardNgin_Fixes::all()['backup-old-files']['auto'] ) );
	// One of them changes after somebody has read the list, and another one is new.
	bsp_file( $a[0], 3 * MB_IN_BYTES, time() - 1700 * DAY_IN_SECONDS );
	bsp_set( 1200, 30, false );
	$r = GuardNgin_Fixes::apply( 'backup-old-files', 'Robin' );
	same( 'only what stood in the list, and is still the same', array( true, 1 ), array( $r['ok'], substr_count( $r['message'], 'Deleted 9 old backup files' ) ) );
	same( 'the sentence has the days and no names of files', array( 1, 0 ), array( substr_count( $r['message'], 'from: ' . $day ), substr_count( $r['message'], 'backup_' ) ) );
	same( 'nothing else is gone', array_slice( array_merge( $a, $b ), 1 ), array_values( array_intersect( array_merge( $a, $b ), array_diff( $all, $dir() ) ) ) );
	same( 'the space is looked at again', 0, bsp_note( 'time' ) );
	$r = GuardNgin_Fixes::apply( 'backup-old-files', 'Robin' );
	same( 'a second click without a new look: nothing', false, $r['ok'] );
	same( 'the next list has the rest', 'Old backup files that UpdraftPlus does not list any more: 6', bsp_points()['backup-old-files']['title'] );
	// UpdraftPlus lists them again in the meantime.
	$GLOBALS['options']['updraft_backup_history'][ time() - 1200 * DAY_IN_SECONDS ] = array( 'nonce' => substr( md5( 'job 1200' ), 0, 12 ), 'db' => 'backup_x' );
	$n = count( $dir() );
	GuardNgin_Fixes::apply( 'backup-old-files', 'Robin' );
	same( 'one that is listed again stays', $n - 1, count( $dir() ) );
	// The list itself is lost: then every good backup looks like an old file.
	foreach ( array( 'the list is empty' => array(), 'the list is gone' => false, 'no complete one in it' => array( time() => array( 'nonce' => 'abc', 'db' => 'x' ) ) ) as $name => $list ) {
		bsp_site( array( 1 => 100 ), array( 20000, 9000 ), $bsp_eight );
		bsp_set( 1800, 700, false );
		bsp_points();
		$GLOBALS['options']['updraft_backup_history'] = $list;
		$n = count( $dir() );
		$r = GuardNgin_Fixes::apply( 'backup-old-files', 'Robin' );
		same( "$name: no button, and the click of before deletes nothing", array( false, $n, false ), array( isset( bsp_points()['backup-old-files'] ), count( $dir() ), $r['ok'] ) );
	}
	// Many: only what is shown goes.
	bsp_site( array( 1 => 10 ), array( 20000, 9000 ), $bsp_eight );
	for ( $n = 0; $n < 23; $n++ ) {
		bsp_set( 1000 + $n, 5, false );
	}
	$i = bsp_points()['backup-old-files'];
	same( 'many: 20 backups at a time', array( 20, 1 ), array( substr_count( $i['detail'], ' files: ' ), substr_count( $i['detail'], '15 more files' ) ) );
	$r = GuardNgin_Fixes::apply( 'backup-old-files', 'Robin' );
	same( 'many: the newer ones are still there', array( true, 20 ), array( $r['ok'], count( $dir() ) ) );
} );

wipe( GuardNgin_Tools::updraft_dir() );
GuardNgin_Backup_Space::$free = null;
GuardNgin_Backup_Space::$run  = static function () {
	return null;
};
$GLOBALS['server'] = null;
$GLOBALS['hooks']  = array();
$GLOBALS['zone']   = 'UTC';
unset( $GLOBALS['updraftplus'] );
