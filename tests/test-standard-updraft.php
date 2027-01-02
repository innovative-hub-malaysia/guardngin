<?php
/**
 * Tests of the standard settings of UpdraftPlus.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/help-updraft.php';
$sup_both = array( 'updraft_backup', 'updraft_backup_database' );

group( 'updraft: nobody has set it', static function () {
	sup_site();
	same( 'it does it by itself', array( 'standard-updraft' => 'fix' ), sup_points() );
	$r = GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	// Until 1.7.2: every week, 8 of them. The owner has decided on 2 January 2027: every two weeks, 4 of them.
	same( 'every two weeks, 4 are kept', array( true, array( 'fortnightly', 'fortnightly', '4', '4' ) ), array( $r['ok'], sup_is( 'updraft_interval', 'updraft_interval_database', 'updraft_retain', 'updraft_retain_db' ) ) );
	same( 'files and database at the same time, so they come into one backup', true, $GLOBALS['cron']['updraft_backup'] === $GLOBALS['cron']['updraft_backup_database'] );
	$hour = (int) ( new DateTimeImmutable( '@' . $GLOBALS['cron']['updraft_backup'] ) )->setTimezone( new DateTimeZone( 'Asia/Kuala_Lumpur' ) )->format( 'G' );
	same( "in the night of the website (hour $hour)", true, $hour < 5 );
	same( 'the filter is gone', array(), array_filter( (array) ( $GLOBALS['hooks']['updraftplus_schedule_firsttime_files'] ?? array() ) ) );
	same( 'all is as in the standard', array( 'standard-updraft' => 'ok' ), sup_points() );
	// Until 1.7.2 there was an Undo. Since 1.7.3 GuardNgin decides about these settings, and the next check would set them again.
	same( 'no Undo', array( false, false ), array( GuardNgin_Fixes::all()['standard-updraft']['undo'], GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] )['ok'] ) );
} );

group( 'updraft: the first backup has not come yet', static function () use ( $sup_both ) {
	require_once GUARDNGIN_DIR . 'includes/checks/backup.php';
	$is = static function () {
		$i = array_column( GuardNgin_Check_Backup::run(), null, 'id' )['backup-complete'];
		return array( $i['status'], $i['title'], $i['detail'] );
	};
	sup_site();
	GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	same( 'GuardNgin has just set the schedule: no work for anybody', array( 'info', 'The first backup has not been made yet', 'It comes by itself on ' . wp_date( 'Y-m-d H:i', $GLOBALS['cron']['updraft_backup'] ) . '.' ), $is() );
	$log                                       = $GLOBALS['options'][ GuardNgin_Fixes::LOG ];
	$GLOBALS['options'][ GuardNgin_Fixes::LOG ][0]['time'] -= 3 * DAY_IN_SECONDS;
	same( 'three days later without one: it did not work', 'ask', $is()[0] );
	$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = $log;
	unset( $GLOBALS['cron']['updraft_backup'] );
	same( 'its timer is gone', 'ask', $is()[0] );
	sup_site( array( 'updraft_interval' => 'weekly', 'updraft_interval_database' => 'weekly', 'updraft_retain' => '2', 'updraft_retain_db' => '2' ), $sup_both );
	same( 'the schedule of somebody else says nothing', 'ask', $is()[0] );
	$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array( array( 'fix' => 'standard-updraft-install', 'key' => 'x', 'ok' => true, 'undone' => 0, 'time' => time() - HOUR_IN_SECONDS, 'by' => 'automatic', 'message' => '', 'old' => array(), 'new' => array() ) );
	same( 'installed, and the schedule comes next', array( 'info', 'The first backup has not been made yet', 'GuardNgin has installed UpdraftPlus and sets the schedule next. After that it comes by itself.' ), $is() );
} );

// Until 1.7.2 the schedule and the numbers of a person stayed, and a list asked. The owner has decided on 2 January 2027: always our standard.
group( 'updraft: the schedule of somebody', static function () use ( $sup_both ) {
	$own  = array( 'updraft_interval' => 'monthly', 'updraft_interval_database' => 'daily', 'updraft_retain' => '4', 'updraft_retain_db' => '30' );
	$good = array( 'fortnightly', 'fortnightly', '4', '4' );
	sup_site( $own, $sup_both );
	same( 'no question, GuardNgin sets it', array( 'standard-updraft' => 'fix' ), sup_points() );
	$r = GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	same( 'by itself it is the standard', array( true, $good, array( 'standard-updraft' => 'ok' ) ), array( $r['ok'], sup_is( ...array_keys( $own ) ), sup_points() ) );
	same( 'both begin at the same time: then UpdraftPlus puts them into one backup', $GLOBALS['cron']['updraft_backup_database'], $GLOBALS['cron']['updraft_backup'] );
	// A "Leave it" or an Undo from before 1.7.3.
	sup_site( $own, $sup_both );
	$GLOBALS['options'][ GuardNgin_Standard::OPTION ] = array( 'updraft' => array( 'kept' => $own ) );
	same( 'somebody pressed "Leave it" before: it does not count any more', array( 'standard-updraft' => 'fix' ), sup_points() );
	GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	same( 'somebody pressed "Leave it" before: it is the standard', $good, sup_is( ...array_keys( $own ) ) );
	sup_site( $own, $sup_both );
	$GLOBALS['options']['guardngin_fix_off'] = array( 'standard-updraft' => array( 'why' => 'undone', 'message' => 'x', 'time' => time() - DAY_IN_SECONDS, 'until' => 0 ) );
	same( 'somebody pressed "Undo" before: it does not hold it up', null, GuardNgin_Fixes::soon( 'standard-updraft' ) );
	$GLOBALS['options']['guardngin_fix_off'] = array( 'standard-updraft' => array( 'why' => 'failed', 'message' => 'x', 'time' => time() - 60, 'first' => time() - 60, 'until' => time() + DAY_IN_SECONDS ) );
	same( 'one that did not work does', 'failed', GuardNgin_Fixes::soon( 'standard-updraft' )['why'] );

	$good = array( 'updraft_include_others' => '0', 'updraft_split_every' => '50', 'updraft_interval' => 'fortnightly', 'updraft_interval_database' => 'fortnightly', 'updraft_retain' => '4', 'updraft_retain_db' => '4' );
	// It was there at the last look. Two requests that write the timers at the same moment: one of them is lost. Nobody wanted that.
	sup_site( $good, $sup_both );
	sup_points();
	unset( $GLOBALS['cron']['updraft_backup'] );
	same( 'a timer that got lost', array( array( 'standard-updraft' => 'fix' ), array( 'standard-updraft' => 'fix' ) ), array( sup_points(), sup_points() ) );
	GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	same( 'it is back', array( array( 'standard-updraft' => 'ok' ), true ), array( sup_points(), isset( $GLOBALS['cron']['updraft_backup'] ) ) );
	sup_site( $good, array( 'updraft_backup_database' ) );
	$at = $GLOBALS['cron']['updraft_backup_database'];
	GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	same( 'the timer is back, together with the other one', array( 'fortnightly', $at, $at ), array( get_option( 'updraft_interval' ), $GLOBALS['cron']['updraft_backup'], $GLOBALS['cron']['updraft_backup_database'] ) );
} );

group( 'updraft: what else is in a backup', static function () use ( $sup_both ) {
	$good = array( 'updraft_include_others' => '0', 'updraft_split_every' => '50', 'updraft_interval' => 'fortnightly', 'updraft_interval_database' => 'fortnightly', 'updraft_retain' => '4', 'updraft_retain_db' => '4' );
	$do   = static function () {
		$was = sup_points();
		GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
		return array( $was, sup_points() );
	};
	$done = array( array( 'standard-updraft' => 'fix' ), array( 'standard-updraft' => 'ok' ) );
	sup_site( array( 'updraft_include_uploads' => '0' ) + $good, $sup_both );
	same( 'the pictures were not in it: now they are', array( $done, '1' ), array( $do(), get_option( 'updraft_include_uploads' ) ) );
	// Until 1.7.2 the paid version was asked to save WordPress itself too. Now that stays as somebody has set it, on or off.
	foreach ( array( '0', '1' ) as $core ) {
		sup_site( array( 'updraft_include_wpcore' => $core ) + $good, $sup_both );
		$GLOBALS['sup_paid'] = true;
		same( 'WordPress itself stays as it is: ' . $core, array( array( 'standard-updraft' => 'ok' ), $core ), array( sup_points(), get_option( 'updraft_include_wpcore' ) ) );
	}
	sup_site( $good, $sup_both );
	$GLOBALS['stub_multisite'] = true;
	same( 'a network is not judged', array( 'standard-updraft' => 'info' ), sup_points() );
	$GLOBALS['stub_multisite'] = false;
} );

group( 'updraft: a place outside the website', static function () use ( $sup_both ) {
	$keys = array( 'settings' => array( 's-1' => array( 'token' => 'x' ) ) );
	$far  = array( 'updraft_service' => array( 'googledrive' ), 'updraft_googledrive' => $keys, 'updraft_delete_local' => 1, 'updraft_interval' => 'monthly', 'updraft_interval_database' => 'monthly', 'updraft_retain' => '5', 'updraft_retain_db' => '5', 'updraft_email' => 'somebody@example.test', 'updraft_split_every' => '100' );
	sup_site( $far, $sup_both );
	same( 'the rest is set, and the place is only a fact for the team', array( 'standard-updraft' => 'fix', 'standard-updraft-other' => 'info', 'standard-updraft-own' => 'info' ), sup_points() );
	GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	$stay = array_diff_key( $far, array( 'updraft_interval' => 1, 'updraft_interval_database' => 1, 'updraft_retain' => 1, 'updraft_retain_db' => 1, 'updraft_split_every' => 1 ) );
	// The number stays too: the copies in that place belong to whoever has set it.
	same( 'the place, its keys, the address and the number: all as before. The rest is the standard', array( array( 'fortnightly', 'fortnightly', '5', '5', '50' ), $stay ), array( sup_is( 'updraft_interval', 'updraft_interval_database', 'updraft_retain', 'updraft_retain_db', 'updraft_split_every' ), array_intersect_key( $GLOBALS['options'], $stay ) ) );
	$i = array_column( GuardNgin_Standard::points( 'updraft' ), null, 'id' )['standard-updraft-other'];
	same( 'no point of it for anybody here', array( true, 1 ), array( $i['fact'], substr_count( $i['detail'], 'googledrive' ) ) );
	sup_site( array( 'updraft_retain' => '2', 'updraft_retain_db' => '2' ) + $far, $sup_both );
	GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	same( 'there too at least 4', array( '4', '4' ), sup_is( 'updraft_retain', 'updraft_retain_db' ) );
} );

group( 'updraft: somebody changes it again and again', static function () use ( $sup_both ) {
	$good = array( 'updraft_include_others' => '0', 'updraft_split_every' => '50', 'updraft_interval' => 'fortnightly', 'updraft_interval_database' => 'fortnightly', 'updraft_retain' => '4', 'updraft_retain_db' => '4' );
	$said = static function () {
		return array_values( array_filter( GuardNgin_Events::all(), static function ( $e ) {
			return 'standard-updraft-changed' === $e['id'];
		} ) );
	};
	$log = static function () {
		return count( array_filter( GuardNgin_Fixes::log(), static function ( $l ) {
			return 'standard-updraft' === $l['fix'] && empty( $l['quiet'] );
		} ) );
	};
	// A day: a check, what runs by itself, and a check after it. Gives what it was set to.
	$night = static function () {
		'fix' === ( sup_points()['standard-updraft'] ?? '' ) && GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
		sup_points();
		return get_option( 'updraft_interval' );
	};
	// Everything that is written down gets older by some days.
	$days = static function ( $n ) {
		$s = get_option( GuardNgin_Standard::OPTION );
		foreach ( array( 'look', 'agreed' ) as $k ) {
			$s['updraft'][ $k ] -= $n * DAY_IN_SECONDS;
		}
		foreach ( array( 'changes', 'said', 'back' ) as $k ) {
			foreach ( $s['updraft'][ $k ] ?? array() as $i => $t ) {
				$s['updraft'][ $k ][ $i ] = $t - $n * DAY_IN_SECONDS;
			}
		}
		foreach ( $s['updraft']['moved'] as $i => $m ) {
			$s['updraft']['moved'][ $i ] = array( 'from' => $m['from'] - $n * DAY_IN_SECONDS, 'to' => $m['to'] - $n * DAY_IN_SECONDS ) + $m;
		}
		update_option( GuardNgin_Standard::OPTION, $s );
	};
	sup_site( $good, $sup_both );
	$night();
	$was = $log();
	update_option( 'updraft_interval', 'monthly' );
	update_option( 'updraft_retain', '2' );
	same( 'the next check sets it back', 'fortnightly', $night() );
	same( 'the number too', '4', get_option( 'updraft_retain' ) );
	$all = $said();
	same( 'History says it once: what it was, and that it goes back', array( 1, 'Somebody changed settings of UpdraftPlus: 2', 1, 1, 0 ), array( count( $all ), $all[0]['title'], substr_count( $all[0]['data']['what'], 'before every two weeks, then monthly' ), substr_count( $all[0]['data']['what'], 'GuardNgin sets it back' ), substr_count( $all[0]['data']['what'], 'stays' ) ) );
	same( 'and no second line that says the same', $was, $log() );
	$days( 1 );
	update_option( 'updraft_interval', 'monthly' );
	same( 'the next day again: it goes back, and History is quiet', array( 'fortnightly', 1, $was ), array( $night(), count( $said() ), $log() ) );
	// Every night.
	$is = array();
	for ( $n = 0; $n < 12; $n++ ) {
		$days( 1 );
		update_option( 'updraft_interval', 'monthly' );
		$is[] = $night();
	}
	same( 'every day: every check sets it back', array_fill( 0, 12, 'fortnightly' ), $is );
	same( 'and still one line in History', 1, count( $said() ) );
	$i = array_column( GuardNgin_Standard::points( 'updraft' ), null, 'id' );
	same( 'the team reads that something changes it', array( true, 1 ), array( $i['standard-updraft-changed']['fact'] ?? null, substr_count( $i['standard-updraft-changed']['title'] ?? '', 'again and again' ) ) );
	$days( 31 );
	update_option( 'updraft_interval', 'fortnightly' );
	$night();
	update_option( 'updraft_interval', 'monthly' );
	same( 'a month later: a new line', array( 'fortnightly', 2 ), array( $night(), count( $said() ) ) );
} );

// Enough space first: test-backup-space.php.

$GLOBALS['server'] = null;
$GLOBALS['hooks']  = array();
$GLOBALS['zone']   = 'UTC';
unset( $GLOBALS['updraftplus'] );
