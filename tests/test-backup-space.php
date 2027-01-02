<?php
/**
 * Tests of the number of backups: who says how much space the hosting account has, how many fit, when the first one starts and when none may
 * start, how old the newest one may be, and damaged ones. See also test-backup-standard.php.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/help-backup.php';

$bsp_both = array( 'updraft_interval' => 'fortnightly', 'updraft_interval_database' => 'fortnightly' );
$bsp_four = $bsp_both + array( 'updraft_retain' => '4', 'updraft_retain_db' => '4' );

// Until 1.7.2: 8, 6 or 4 every week, and not one less than 4. The owner has decided on 2 January 2027: 4 every two weeks, 3 or 2 where there is less.
group( 'backup: how many fit', static function () {
	$S = 'GuardNgin_Backup_Space';
	foreach ( array(
		// Real websites. Quota, used without backups, one complete backup, in MB.
		'A' => array( 11260, 3348, 1609, 3 ), // 3,348 + 5 x 1,609 = 11,393, 4 x = 9,784. 90% are 10,134.
		'B' => array( 10240, 3941, 245, 4 ),
		'C' => array( 10240, 6076, 1000, 2 ), // 6,076 + 4 x 1,000 = 10,076, 3 x = 9,076. 90% are 9,216.
		'D' => array( 50000, 40600, 505, 4 ),
		'E' => array( 10000, 1876, 240, 4 ),
		'F' => array( 50000, 18700, 1150, 4 ),
		'G' => array( 10240, 5370, 870, 3 ),  // 5,370 + 5 x 870 = 9,720, 4 x = 8,850.
		'H' => array( 10240, 6115, 995, 2 ),  // 3 backups of 870 to 995 MB in it: 8,850 in all.
		'I' => array( 10240, 6700, 870, 0 ),  // 6,700 + 3 x 870 = 9,310.
		'four, exactly 90%'  => array( 10000, 8500, 100, 4 ),
		'one MB more'        => array( 10000, 8501, 100, 3 ),
		'three, exactly 90%' => array( 10000, 8600, 100, 3 ),
		'then two'           => array( 10000, 8601, 100, 2 ),
		'two, exactly 90%'   => array( 10000, 8700, 100, 2 ),
		'not even two'       => array( 10000, 8701, 100, 0 ),
		'0 = no limit'       => array( 0, 900000, 5000, 4 ),
	) as $name => $r ) {
		same( "fits: $name", $r[3], $S::fits( $r[0], $r[1], $r[2] ) );
	}
	same( 'fits: no limit, but the disk of the server itself is nearly full', array( 4, 3, 2, 0 ), array( $S::fits( 0, 1, 100, 0, 560 ), $S::fits( 0, 1, 100, 0, 500 ), $S::fits( 0, 1, 100, 0, 400 ), $S::fits( 0, 1, 100, 0, 300 ) ) );
	same( 'fits: what is there already needs no new space', 4, $S::fits( 0, 1, 100, 400, 120 ) );
	same( 'fits: the copies are in another place, here is only the one that is being made', array( 4, 0 ), array( $S::fits( 10000, 8000, 1000, 0, null, false ), $S::fits( 10000, 8500, 1000, 0, null, false ) ) );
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
	same( 'it does it by itself', array( 'fix', 'GuardNgin sets the backups to every two weeks. Copies that are kept: 4', 1 ), array( $i['status'], $i['title'], substr_count( $i['detail'], 'keeps the last 4.' ) ) );
	$r = GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	same( 'every two weeks, 4 are kept', array( true, array( 'fortnightly', 'fortnightly', '4', '4' ) ), array( $r['ok'], sup_is( 'updraft_interval', 'updraft_interval_database', 'updraft_retain', 'updraft_retain_db' ) ) );
	same( 'set as in the standard', array( 'ok', false, false ), array( bsp_points()['standard-updraft']['status'], isset( bsp_points()['backup-room'] ), isset( bsp_points()['backup-account'] ) ) );
	// Its files are measured while there is no backup to compare with.
	bsp_site( array(), array( 1000, 900 ), array(), false, array() );
	$GLOBALS['sup_tables'] = (string) ( 100 * MB_IN_BYTES );
	$i = bsp_points();
	$of = array( $i['backup-room']['status'], isset( $i['backup-room']['who'] ), $i['backup-room']['title'], $i['backup-room']['detail'] );
	same( 'too small: one point for a person here, in plain words', array( 'ask', false, 'There is too little storage for the backups', 'This website needs space for 2 backups, and its hosting account does not have it. Contact us for a larger one: press "Need help?".' ), $of );
	same( 'too small: the numbers are for the team', 1, substr_count( $i['backup-room']['team'], 'MB are missing.' ) );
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
	same( 'but it can never be larger than all that is in use', array( '4', '4' ), bsp_keeps() );
	same( 'only the tables of this website', array( true, 'wp\\_%' ), array( false !== strpos( $GLOBALS['sup_asked'][0], 'DATABASE()' ), $GLOBALS['sup_asked'][1][0] ) );
	bsp_site( array(), array( 0, 900 ), array(), false, array() );
	GuardNgin_Backup_Space::$free = 1;
	bsp_night();
	same( 'no limit, and a full disk', array( false, 1 ), array( get_option( 'updraft_retain' ), substr_count( bsp_points()['backup-room']['team'], 'the disk of the server' ) ) );
	bsp_site( array(), null, array(), false, array() );
	GuardNgin_Backup_Space::$free = 1;
	bsp_night();
	$i = bsp_points();
	same( 'nothing known, and a full disk: one point', array( false, true, false ), array( get_option( 'updraft_retain' ), isset( $i['backup-room'] ), isset( $i['backup-account'] ) ) );
} );

group( 'backup: 4, 3, 2, or nothing more than now', static function () {
	// Quota, MB without backups, days ago => MB, schedule, number, and what it is after a night. Who has set it does not matter.
	foreach ( array(
		'a weekly one with 8'                          => array( 100000, 1000, array( 1 => 100 ), 'weekly', '8', 'fortnightly fortnightly 4 4' ),
		'daily with 30'                                => array( 100000, 1000, array( 1 => 100 ), 'daily', '30', 'fortnightly fortnightly 4 4' ),
		'monthly with 2, and there is space'           => array( 100000, 1000, array( 1 => 100 ), 'monthly', '2', 'fortnightly fortnightly 4 4' ),
		'never'                                        => array( 100000, 1000, array( 1 => 100 ), 'manual', '', 'fortnightly fortnightly 4 4' ),
		'monthly because of the space, and 3 fit'      => array( 10240, 5370, array( 3 => 870, 33 => 870, 63 => 870, 93 => 870 ), 'monthly', '4', 'fortnightly fortnightly 3 3' ),
		'3 backups of 870 to 995 MB: 2 fit'            => array( 10240, 6115, array( 3 => 995, 33 => 870, 63 => 870 ), 'monthly', '4', 'fortnightly fortnightly 2 2' ),
		'weekly with 2 of 1,609 MB: 3 fit'             => array( 11260, 3348, array( 1 => 1609, 8 => 1581 ), 'weekly', '2', 'fortnightly fortnightly 3 3' ),
		'not even 2 fit, monthly with 2: it stays'     => array( 10240, 6700, array( 3 => 870 ), 'monthly', '2', 'monthly monthly 2 2' ),
		'not even 2 fit, monthly with 1: it stays'     => array( 10240, 6700, array( 3 => 870 ), 'monthly', '1', 'monthly monthly 1 1' ),
		'not even 2 fit, never: it stays'              => array( 10240, 6700, array( 3 => 870 ), 'manual', '2', 'manual manual 2 2' ),
		'not even 2 fit, daily with 8: that is less'   => array( 10240, 6700, array( 3 => 870 ), 'daily', '8', 'fortnightly fortnightly 2 2' ),
	) as $name => $r ) {
		bsp_site( $r[2], null, bsp_plan( $r[3], $r[3], $r[4] ), false, 'manual' === $r[3] ? array() : array( 'updraft_backup', 'updraft_backup_database' ) );
		bsp_account( array( $r[0], bsp_used( $r[1] ) ) );
		bsp_night();
		same( $name, $r[5], bsp_now() );
		$i    = bsp_points();
		$full = false !== strpos( $name, 'not even' );
		same( "$name: one point about storage, or none", $full ? array( 'backup-room' ) : array(), bsp_open_points() );
		same( "$name: nobody says that all is well when it is not", ! $full, isset( $i['standard-updraft'] ) && 'ok' === $i['standard-updraft']['status'] );
		$n    = (int) substr( $r[5], -1 );
		same( "$name: fewer than 4 is a fact for the team", ! $full && $n < 4 ? 'There is no space for 4 backups, so fewer are kept: ' . $n : null, $i['backup-number']['facts']['backup-fewer'] ?? null );
	}
	// What makes a backup larger waits too, what does not is set.
	bsp_site( array( 3 => 870 ), null, bsp_plan( 'monthly', 'monthly', '2' ) + array( 'updraft_include_plugins' => '0', 'updraft_split_every' => '400', 'updraft_debug_mode' => '1' ) );
	bsp_account( array( 10240, bsp_used( 6700 ) ) );
	bsp_night();
	same( 'not even 2 fit: no part comes to it, and the rest is set', array( '0', '50', '0' ), array( get_option( 'updraft_include_plugins' ), get_option( 'updraft_split_every' ), (string) get_option( 'updraft_debug_mode' ) ) );
	bsp_account( array( 30000, bsp_used( 6700 ) ) );
	bsp_week();
	bsp_night();
	same( 'a larger package: now all of it', array( 'fortnightly fortnightly 4 4', '1', array() ), array( bsp_now(), get_option( 'updraft_include_plugins' ), bsp_open_points() ) );
	bsp_account( array( 9000, bsp_used( 8300 ) ) );
	bsp_week();
	bsp_night();
	same( 'the mail grows until nothing fits: 2, and a person here reads it', array( 'fortnightly fortnightly 2 2', array( 'backup-room' ) ), array( bsp_now(), bsp_open_points() ) );
	// cPanel is asked once a week, and after each new backup.
	bsp_site( array( 1 => 100 ), array( 10000, 1000 ), bsp_plan( 'weekly', 'weekly' ) );
	bsp_night();
	$n = count( $GLOBALS['bsp_asked'] );
	bsp_night();
	same( 'cPanel is not asked every night', $n, count( $GLOBALS['bsp_asked'] ) );
	// Counted by a version before 1.7.2.1, a minute ago: its rule wanted more room, so its answer does not count.
	unset( $GLOBALS['options'][ GuardNgin_Backup_Space::OPTION ]['copies'] );
	$GLOBALS['options'][ GuardNgin_Backup_Space::OPTION ] = array( 'fits' => 0 ) + $GLOBALS['options'][ GuardNgin_Backup_Space::OPTION ];
	bsp_night();
	same( 'an answer of the old rule is counted again at once', array( 4, 4 ), array( bsp_note( 'copies' ), bsp_note( 'fits' ) ) );
	$at = bsp_note( 'time' );
	bsp_set( 0.005, 100 );
	$GLOBALS['options'][ GuardNgin_Backup_Space::OPTION ]['time'] -= 60;
	bsp_night();
	same( 'after each finished backup it looks again', true, bsp_note( 'time' ) >= $at );
	// While UpdraftPlus works, its new files are half there.
	bsp_site( array( 1 => 100 ), array( 10000, 1000 ), bsp_plan( 'weekly', 'weekly', '8' ) );
	$GLOBALS['cron'] += array( time() + 100 => array( 'updraft_backup_resume' => array( 'x' => array( 'schedule' => false, 'args' => array( 1, 'abcdef123456' ) ) ) ) );
	bsp_night();
	same( 'nothing while UpdraftPlus makes a backup', 'weekly weekly 8 8', bsp_now() );
	unset( $GLOBALS['cron'][ time() + 100 ], $GLOBALS['cron'][ time() + 99 ] );
	// Nobody knows the space, and a backup is not small.
	bsp_site( array( 1 => 300 ), null, bsp_plan( 'weekly', 'weekly', '2' ) );
	bsp_night();
	$i = bsp_points();
	same( 'nobody knows the space: 2 stay 2, every two weeks, and the team is asked', array( 'fortnightly fortnightly 2 2', 'team' ), array( bsp_now(), $i['backup-account']['who'] ) );
	bsp_site( array( 1 => 300 ), null, bsp_plan( 'weekly', 'weekly', '8' ) );
	bsp_night();
	same( 'nobody knows the space: 8 become 4', 'fortnightly fortnightly 4 4', bsp_now() );
} );

group( 'backup: the file is older than the newest backup', static function () {
	// The review of 1 January 2027: 1,000 MB, 320 of them without backups, 8 backups of 51 MB. The weekly one runs, and nothing else happens.
	$old = range( 8, 57, 7 );
	bsp_four( array_fill_keys( $old, 51 ) );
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
	same( 'the number stays', array( array( array( '4', '4' ), 4, 320 ), array( '4', '4' ), 4, 320, false ), array( $a, bsp_keeps(), $k['fit'], $k['without_backups'], $k['sure'] ) );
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
	bsp_four( array( 1 => 51 ) );
	same( 'without the time from before UpdraftPlus began nobody knows how new it is: it starts', true, bsp_start( 'updraft_backup', true, true, false ) );
	$main = file_get_contents( GUARDNGIN_DIR . 'guardngin.php' );
	same( 'the time is looked at before UpdraftPlus begins', array( 1, 1 ), array( substr_count( $main, "array( 'updraft_backup', 'updraft_backup_database' ) as" ), substr_count( $main, 'GuardNgin_Backup_Space::begins();' ) ) );
} );

group( 'backup: no answer one day', static function () use ( $bsp_four ) {
	$S   = 'GuardNgin_Backup_Space';
	$old = static function () {
		$s          = get_option( GuardNgin_Backup_Space::OPTION );
		$s['asked'] = time() - 91 * DAY_IN_SECONDS;
		update_option( GuardNgin_Backup_Space::OPTION, $s );
		bsp_week();
	};
	bsp_site( array( 1 => 100 ), array( 10000, 1000 ), $bsp_four, true );
	bsp_night();
	bsp_account( null );
	bsp_week();
	bsp_night();
	same( 'the numbers from before count', array( array( '4', '4' ), false ), array( bsp_keeps(), isset( bsp_points()['backup-account'] ) ) );
	$old();
	bsp_night();
	same( 'for 90 days. Then no copy is lost for that, and nobody is asked: the backups run', array( array( '4', '4' ), false ), array( bsp_keeps(), isset( bsp_points()['backup-account'] ) ) );
	$asks = static function () {
		return isset( bsp_points()['backup-account'] );
	};
	update_option( 'updraft_interval_database', 'manual' );
	same( 'the database has no schedule: GuardNgin asks', true, $asks() );
	update_option( 'updraft_interval_database', 'fortnightly' );
	same( 'it has one again: no question', false, $asks() );
	bsp_site( array( 20 => 100 ), null, $bsp_four, true );
	same( 'the last one is from 20 days ago: no question', false, $asks() );
	bsp_site( array( 36 => 100 ), null, $bsp_four, true );
	same( 'the last one is too old: GuardNgin asks', true, $asks() );
	bsp_site( array(), null, $bsp_four, true );
	same( 'there is none yet: GuardNgin asks', true, $asks() );
	bsp_site( array( 1 => 100, 8 => 100 ), null, $bsp_four, true );
	same( 'two good ones: no question', false, $asks() );
	$all = glob( GuardNgin_Tools::updraft_dir() . '/*' );
	file_put_contents( $all[0], 'x' );
	bsp_week();
	same( 'one of them is damaged, as in a full account: GuardNgin asks', array( true, 1 ), array( $asks(), bsp_note( 'broken' ) ) );
	// Our team says it.
	bsp_site( array( 1 => 1000 ), null, $bsp_four, true );
	bsp_night();
	$r = $S::team( '10240', '7076' );
	same( 'the team has looked in cPanel', array( true, 1 ), array( $r['ok'], substr_count( $r['message'], '10,240 MB' ) ) );
	same( 'its numbers count at once', array( 'team', 10240, 6076, 2 ), array( bsp_note( 'from' ), bsp_note( 'quota' ), bsp_note( 'rest' ), bsp_note( 'fits' ) ) );
	same( 'no question any more', array(), array_diff( bsp_open_points(), array( 'standard-updraft' ) ) );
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

group( 'backup: the command of our team', static function () use ( $bsp_four ) {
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
	bsp_site( array( 1 => 1000 ), null, $bsp_four, true );
	same( 'one number alone: an error that says so', array( 1, 1 ), array( substr_count( $say( array( 'space' => '10240' ) ), 'needed together' ), substr_count( $say( array( 'used' => '3900' ) ), 'needed together' ) ) );
	same( 'without a number behind it', 1, substr_count( $say( array( 'space' => true, 'used' => true ) ), 'needed together' ) );
	same( 'nothing was noted', 0, bsp_note( 'time' ) );
	$is = $say( array() );
	same( 'without options: what is known', array( 'nobody knows', null, 1000, '4' ), array( $is['from'], $is['space'], $is['one_backup'], $is['kept_now']['files'] ) );
	$is = $say( array( 'space' => '10240', 'used' => '3900' ) );
	same( 'both together: nothing goes down for it', array( 'team', 10240, 3900, 2900, 4, array( 'files' => '4', 'database' => '4' ) ), array( $is['from'], $is['space'], $is['used'], $is['without_backups'], $is['fit'], $is['guardngin_wants'] ) );
	same( 'nothing is set by it, only the next night does that', array( '4', '4' ), bsp_keeps() );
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
	GuardNgin_Backup_Space::said( '9 GB / 10 GB' );
	same( 'a larger package was bought: the new numbers can be entered', 1, bsp_points()['backup-room']['space'] );
} );

group( 'backup: what takes the space', static function () use ( $bsp_both ) {
	bsp_site( array( 1 => 1000, 8 => 1000 ), null, $bsp_both + array( 'updraft_retain' => '4', 'updraft_retain_db' => '4' ), true );
	bsp_account( array( 10240, bsp_used( 7076 ) ) );
	$GLOBALS['sup_tables'] = (string) ( 76 * MB_IN_BYTES );
	$d = bsp_points()['backup-room']['team'];
	// The parts before this one leave some files in wp-content.
	preg_match( '~the website with its database ([\d,]+) MB, mail and everything else ([\d,]+) MB~', $d, $m );
	$m = array_map( 'intval', str_replace( ',', '', $m + array( '', 0, 0 ) ) );
	same( 'used, by what, and what is missing', array( 1, 1, true, 7076, 1 ), array( substr_count( $d, '9,076 MB of 10,240 MB are in use' ), substr_count( $d, 'backups 2,000 MB' ), $m[1] >= 76 && $m[1] < 200, $m[1] + $m[2], substr_count( $d, '860 MB are missing' ) ) );
	same( 'no dash, no name of a program, nothing empty', 0, preg_match( "~\xe2\x80\x94|uapi|  |\\b0 MB~", $d ) );
	// Old files that nobody deletes are not free space.
	bsp_site( array( 1 => 100 ), null, $bsp_both, true );
	bsp_set( 1500, 5000, false );
	bsp_account( array( 9100, bsp_used( 3000 ) ) );
	$d = bsp_points()['backup-room']['team'];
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
	same( 'another place: the standard too, and the place stays', array( array( '4', '4' ), array( 'googledrive' ) ), array( bsp_keeps(), get_option( 'updraft_service' ) ) );
} );

group( 'backup: when it starts', static function () use ( $bsp_four ) {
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
	foreach ( array( 1 => 13, 3 => 11, 13 => 1 ) as $days => $wait ) {
		bsp_site( array( $days => 100 ), array( 10240, 2000 ), array(), true, array() );
		bsp_night();
		$in = $GLOBALS['cron']['updraft_backup'] - time();
		same( "a complete one is $days days old: about 14 days after it", true, abs( $in - $wait * DAY_IN_SECONDS ) <= DAY_IN_SECONDS / 2 + 600 && $hour( $GLOBALS['cron']['updraft_backup'] ) < 5 );
	}
	bsp_site( array( 20 => 100 ), array( 10240, 2000 ), array(), true, array() );
	bsp_night();
	same( 'the last one is old: in the next night', true, $GLOBALS['cron']['updraft_backup'] < time() + 25 * HOUR_IN_SECONDS );
	// From every week to every two weeks.
	bsp_site( array( 1 => 100 ), array( 10240, 2000 ), array( 'updraft_interval' => 'weekly', 'updraft_interval_database' => 'weekly' ) + $bsp_four, true );
	bsp_night();
	same( 'weekly becomes every two weeks: also in the night, not when UpdraftPlus likes', array( 'fortnightly', true, true ), array( get_option( 'updraft_interval' ), $hour( $GLOBALS['cron']['updraft_backup'] ) < 5, $GLOBALS['cron']['updraft_backup'] === $GLOBALS['cron']['updraft_backup_database'] ) );
	// Only the database is wrong.
	bsp_site( array( 1 => 100 ), array( 10240, 2000 ), array( 'updraft_interval_database' => 'manual' ) + $bsp_four, true, array( 'updraft_backup' ) );
	$at = $GLOBALS['cron']['updraft_backup'] = sup_night() + 3 * DAY_IN_SECONDS;
	bsp_night();
	same( 'the database starts together with the files, whose time stays', array( $at, $at ), array( $GLOBALS['cron']['updraft_backup'], $GLOBALS['cron']['updraft_backup_database'] ) );
	bsp_site( array( 1 => 100 ), array( 10240, 2000 ), array( 'updraft_interval' => 'monthly' ) + $bsp_four, true );
	$at = $GLOBALS['cron']['updraft_backup_database'] = sup_night() + 2 * DAY_IN_SECONDS;
	bsp_night();
	same( 'the other way round', array( $at, $at ), array( $GLOBALS['cron']['updraft_backup'], $GLOBALS['cron']['updraft_backup_database'] ) );
} );

// GuardNgin sets both to the same. Until then, and where there is no space for that, they can be different.
group( 'backup: files and database with different schedules', static function () {
	// Most backups have only one half now. UpdraftPlus deletes these too.
	bsp_site( array( 1 => 100 ), null, bsp_plan( 'weekly', 'daily', '8', '15' ), true );
	foreach ( array( 1.5, 2.5 ) as $days ) {
		bsp_set( $days, 100 );
		$time = min( array_keys( $GLOBALS['options']['updraft_backup_history'] ) ); // Not time() once more: a second can have gone by.
		foreach ( array( 'plugins', 'themes', 'uploads', 'others' ) as $part ) {
			unset( $GLOBALS['options']['updraft_backup_history'][ $time ][ $part ] );
		}
	}
	bsp_account( array( 10000, bsp_used( 2000 ) ) );
	bsp_points();
	same( 'a backup with only the database goes away one day, so it is not "the rest"', 2000 + 2 * 99, bsp_note( 'rest' ) );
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
	bsp_points();
	$k = GuardNgin_Backup_Space::numbers();
	same( 'the command shows both', array( array( 'files' => '4', 'database' => '4' ), array( 'files' => 'weekly', 'database' => 'daily' ) ), array( $k['guardngin_wants'], $k['schedule'] ) );
} );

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
	bsp_four();
	$was = bsp_note( 'quota' );
	$a   = array( $get( $kb( 10240, 4200 ) ) );
	$a[] = bsp_start( 'updraft_backup', true, true );
	foreach ( array( 1, 2, 3 ) as $n ) {
		bsp_cpanel( $kb( 10240, 4200 ) );
		bsp_hours( 24 * 8 );
		bsp_night();
	}
	same( 'KB: no answer, no backup is stopped, and the number stays', array( null, true, array( '4', '4' ), $was, false ), array( $a[0], $a[1], bsp_keeps(), bsp_note( 'quota' ), isset( bsp_points()['backup-room'] ) ) );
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
	same( 'KB: seen with the first backup', array( array( 10, true ), null, 'fortnightly fortnightly 4 4', false ), array( $a, bsp_note( 'quota' ), bsp_now(), isset( bsp_points()['backup-room'] ) ) );
	bsp_four();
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
	$new = bsp_plan( 'fortnightly', 'fortnightly' );
	// Numbers from before the newest backup count without the backups that came after them.
	bsp_site( array( 1 => 100, 5 => 100 ), null, $new, true );
	bsp_cpanel_mb( 10000, 2100, 3 );
	bsp_points();
	same( 'the first look: a backup that came after the file is not in its number', array( 2000, false ), array( bsp_note( 'rest' ), bsp_note( 'sure' ) ) );
	// The limit counts, also of an old one that is newer than the last look. What was in use then does not.
	bsp_site( array( 5 => 100 ), null, $new, true );
	bsp_cpanel_mb( 10000, 2100 );
	bsp_night();
	bsp_cpanel_mb( 10000, 9900, 4 );
	bsp_week();
	bsp_night();
	same( 'an old number takes no backup away', array( '4', 2100, false ), array( get_option( 'updraft_retain' ), $S::numbers()['used'], $S::numbers()['sure'] ) );
	$s          = get_option( $S::OPTION );
	$s['asked'] = time() - 9 * DAY_IN_SECONDS;
	update_option( $S::OPTION, $s );
	bsp_cpanel_mb( 50000, 9900, 4 );
	bsp_week();
	bsp_points();
	same( 'a larger package, and the file is old: the new limit', 50000, bsp_note( 'quota' ) );
	// Full at the first look, with an old file.
	bsp_site( array( 20 => 1000 ), null, $new, true );
	bsp_cpanel_mb( 10000, 9500, 10 );
	$d = bsp_points()['backup-room']['team'];
	same( 'the first look says the day of the number', 1, substr_count( $d, '9,500 MB of 10,000 MB are in use (on ' . wp_date( 'j F Y', time() - 10 * DAY_IN_SECONDS ) . ', cPanel has no newer number): ' ) );
	// Our team has looked later.
	bsp_site( array( 5 => 100 ), null, $new, true );
	bsp_cpanel_mb( 10000, 2100, 10 );
	$S::team( '30000', '2100' );
	bsp_night();
	bsp_week();
	bsp_night();
	same( 'what a person has entered is newer than an old file', array( 'team', 30000, '4' ), array( bsp_note( 'from' ), bsp_note( 'quota' ), get_option( 'updraft_retain' ) ) );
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
	same( 'nothing by itself, only a fact for the team, and nobody says that all is set', array( 'manual', false, 'Other settings of UpdraftPlus than usual: 6', 1 ), array( sup_is( 'updraft_interval' )[0], isset( $i['standard-updraft'] ), $i['backup-number']['facts']['standard-updraft-other'] ?? '', substr_count( $i['backup-number']['team'], GuardNgin_Standard_Install::PLUGINS['updraft']['others']['duplicator'] ) ) );
	bsp_site( array( 2 => 100 ), array( 10240, 2000 ), $other + array( 'updraft_interval' => 'weekly', 'updraft_interval_database' => 'weekly', 'updraft_retain' => '2', 'updraft_retain_db' => '2' ), true );
	bsp_night();
	same( 'UpdraftPlus is the one in use', array( '4', '4' ), bsp_keeps() );
} );

group( 'backup: how old the newest one is', static function () use ( $bsp_four ) {
	$is = static function ( $days, $every = array() ) use ( $bsp_four ) {
		bsp_site( array( $days => 100 ), array( 10240, 2000 ), $every + $bsp_four );
		$i = bsp_points()['backup-complete'];
		return array( $i['status'], GuardNgin_Tools::who( $i ), isset( $i['now'] ) );
	};
	$C = 'GuardNgin_Check_Backup';
	same( 'the days stand in one place: 14 days, and some for a late one', array( 21, 30 ), array( $C::LATE, $C::LOST ) );
	same( '20 days: fine, the one of every two weeks may be some days late', array( array( 'ok', '', false ), array( 'ok', '', false ) ), array( $is( '15' ), $is( '20.9' ) ) );
	same( '21 days: for our team', array( 'ask', 'team', false ), $is( '21.1' ) );
	same( '29 days: still', array( 'ask', 'team', false ), $is( '29.9' ) );
	same( '30 days: a thing to do, but not an alarm', array( 'ask', 'you', false ), $is( '30.1' ) );
	$month = array( 'updraft_interval' => 'monthly', 'updraft_interval_database' => 'monthly' );
	same( 'every month, where there is no space for more: 36 days are not late', array( 'ok', '', false ), $is( '36.5', $month ) );
	same( 'every month: 37 days are', array( 'ask', 'team', false ), $is( '37.5', $month ) );
	same( 'every month: 61 days', array( 'ask', 'you', false ), $is( '61.5', $month ) );
	$day = array( 'updraft_interval' => 'daily', 'updraft_interval_database' => 'daily' );
	same( 'every day: the same as every two weeks', array( array( 'ok', '', false ), array( 'ask', 'team', false ) ), array( $is( '20.9', $day ), $is( '21.1', $day ) ) );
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
	same( 'UpdraftPlus keeps one more, so 4 good ones stay', array( '5', '5' ), bsp_keeps() );
	same( 'and that stays so', array( array( '5', '5' ), 'ok', 1 ), array( bsp_keeps(), bsp_points()['standard-updraft']['status'], substr_count( bsp_points()['backup-number']['team'], 'Damaged ones do not count, so UpdraftPlus keeps so many more: 1.' ) ) );
	same( 'its files are not free space', true, bsp_note( 'rest' ) > 2000 - 150 - 1 );
	same( 'GuardNgin deletes nothing because of it', true, is_file( $file( 1, 'others' ) ) );
	// UpdraftPlus deletes it, when it is the oldest one.
	$list = $GLOBALS['options']['updraft_backup_history'];
	krsort( $list );
	unset( $GLOBALS['options']['updraft_backup_history'][ array_keys( $list )[1] ] );
	bsp_night();
	same( 'it is gone: 4 again', array( '4', '4' ), bsp_keeps() );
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

group( 'backup: too little space for the next one', static function () use ( $bsp_four ) {
	bsp_site( array( 7 => 500 ), array( 10000, 3000 ), $bsp_four, true );
	same( 'enough', array( true, array() ), array( bsp_start( 'updraft_backup', true, true ), bsp_note( 'stop' ) ) );
	bsp_points();
	bsp_account( array( 10000, 9700 ) );
	same( 'too little: it does not start', false, bsp_start( 'updraft_backup', true, true ) );
	$i = bsp_points()['backup-room'];
	same( 'one point for a person here', array( 'ask', false, 'A backup did not start: too little storage' ), array( $i['status'], isset( $i['who'] ), $i['title'] ) );
	same( 'the team reads how much is missing, and when it tries again', array( 1, 1, 1 ), array( substr_count( $i['team'], 'about 500 MB' ), substr_count( $i['team'], '300 MB were free' ), substr_count( $i['team'], 'The next try: ' ) ) );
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

// Old files: GuardNgin deletes them by itself now, see test-backup-standard.php. Until 1.7.2 there was a button for it.

wipe( GuardNgin_Tools::updraft_dir() );
GuardNgin_Backup_Space::$free = null;
GuardNgin_Backup_Space::$run  = static function () {
	return null;
};
$GLOBALS['server'] = null;
$GLOBALS['hooks']  = array();
$GLOBALS['zone']   = 'UTC';
unset( $GLOBALS['updraftplus'] );

group( 'backup space: a zip with exactly 65,535 files', static function () {
	$file = tempnam( sys_get_temp_dir(), 'gn' );
	$list = str_repeat( 'x', 100 );
	$look = new ReflectionMethod( 'GuardNgin_Backup_Look', 'end_of_zip' );
	PHP_VERSION_ID < 80100 && $look->setAccessible( true );
	$ask = static function ( $end ) use ( $file, $list, $look ) {
		file_put_contents( $file, $list . $end );
		$h = fopen( $file, 'rb' );
		$r = $look->invoke( null, $h, filesize( $file ) );
		fclose( $h );
		return is_array( $r ) ? $r['n'] : $r;
	};
	$is = static function ( $n, $len, $from ) {
		return "PK\x05\x06" . pack( 'vvvvVVv', 0, 0, $n, $n, $len, $from, 0 );
	};
	same( 'it is whole', 65535, $ask( $is( 65535, 100, 0 ) ) );
	same( 'a cut one is still found', 'a part of the file is missing', $ask( $is( 65535, 90, 0 ) ) );
	same( 'and a large one without its second place too', 'the list of its files is damaged', $ask( $is( 65535, 0xFFFFFFFF, 0 ) ) );
	unlink( $file );
} );
