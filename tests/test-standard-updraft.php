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
	same( 'every week, 8 are kept', array( true, array( 'weekly', 'weekly', '8', '8' ) ), array( $r['ok'], sup_is( 'updraft_interval', 'updraft_interval_database', 'updraft_retain', 'updraft_retain_db' ) ) );
	same( 'files and database at the same time, so they come into one backup', true, $GLOBALS['cron']['updraft_backup'] === $GLOBALS['cron']['updraft_backup_database'] );
	$hour = (int) ( new DateTimeImmutable( '@' . $GLOBALS['cron']['updraft_backup'] ) )->setTimezone( new DateTimeZone( 'Asia/Kuala_Lumpur' ) )->format( 'G' );
	same( "in the night of the website (hour $hour)", true, $hour < 5 );
	same( 'the filter is gone', array(), array_filter( (array) ( $GLOBALS['hooks']['updraftplus_schedule_firsttime_files'] ?? array() ) ) );
	same( 'all is as in the standard', array( 'standard-updraft' => 'ok' ), sup_points() );
	$r = GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'Undo: no timer, no numbers', array( true, false, false, false ), array( $r['ok'], isset( $GLOBALS['cron']['updraft_backup'] ), isset( $GLOBALS['cron']['updraft_backup_database'] ), get_option( 'updraft_retain' ) ) );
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

group( 'updraft: the schedule of somebody', static function () use ( $sup_both ) {
	$own = array( 'updraft_interval' => 'monthly', 'updraft_interval_database' => 'daily', 'updraft_retain' => '4', 'updraft_retain_db' => '30' );
	sup_site( $own, $sup_both );
	same( 'another one than the standard: a list, and a backup is never a quiet line', array( 'standard-updraft-list' => 'ask' ), sup_points() );
	same( 'for a person', 'you', GuardNgin_Tools::who( GuardNgin_Standard::points( 'updraft' )[0] ) );
	$r = GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	same( 'never by itself', array( false, array_values( $own ) ), array( $r['ok'], sup_is( ...array_keys( $own ) ) ) );
	GuardNgin_Fixes::apply( 'standard-updraft-keep', 'Robin' );
	same( 'a person wants to keep it: a notice', array( array( 'standard-updraft-other' => 'info' ), array_values( $own ) ), array( sup_points(), sup_is( ...array_keys( $own ) ) ) );

	sup_site( $own, $sup_both );
	GuardNgin_Fixes::apply( 'standard-updraft', 'Robin' );
	same( 'with the button it is the standard. Once a month becomes weekly, and the database stays daily, with its 30', array( 'weekly', 'daily', '8', '30' ), sup_is( ...array_keys( $own ) ) );
	same( 'both begin at the same time: then UpdraftPlus puts them into one backup, once a week', $GLOBALS['cron']['updraft_backup_database'], $GLOBALS['cron']['updraft_backup'] );

	$good = array( 'updraft_interval' => 'weekly', 'updraft_interval_database' => 'weekly', 'updraft_retain' => '8', 'updraft_retain_db' => '8' );
	sup_site( $good, array( 'updraft_backup_database' ), true );
	$at = $GLOBALS['cron']['updraft_backup_database'];
	same( 'the schedule is there, its timer is not', array( 'standard-updraft' => 'fix' ), sup_points() );
	GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	// It was there at the last look. Two requests that write the timers at the same moment: one of them is lost. Nobody wanted that.
	sup_site( $good, $sup_both, true );
	sup_points();
	unset( $GLOBALS['cron']['updraft_backup'] );
	same( 'a timer that got lost is no wish of a person', array( array( 'standard-updraft' => 'fix' ), array( 'standard-updraft' => 'fix' ) ), array( sup_points(), sup_points() ) );
	GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	same( 'it is back', array( array( 'standard-updraft' => 'ok' ), true ), array( sup_points(), isset( $GLOBALS['cron']['updraft_backup'] ) ) );
	// The schedule of a person, who wants to keep it.
	sup_site( $own, $sup_both );
	sup_points();
	GuardNgin_Fixes::apply( 'standard-updraft-keep', 'Robin' );
	sup_points();
	unset( $GLOBALS['cron']['updraft_backup'] );
	$i = array_column( GuardNgin_Check_Backup::run(), null, 'id' );
	same( 'the timer of a person: GuardNgin sets no other schedule, and says what to click', array( 'ask', 'you', 1, 'monthly', false ), array( $i['backup-schedule-files']['status'], GuardNgin_Tools::who( $i['backup-schedule-files'] ), substr_count( $i['backup-schedule-files']['detail'], 'set to "monthly", but the timer for it is gone' ), get_option( 'updraft_interval' ), isset( $i['standard-updraft-changed'] ) || isset( $i['backup-schedule-database'] ) ) );
	sup_site( $good, array( 'updraft_backup_database' ), true );
	$at = $GLOBALS['cron']['updraft_backup_database'];
	GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	same( 'the timer is back, together with the other one', array( 'weekly', $at, $at ), array( get_option( 'updraft_interval' ), $GLOBALS['cron']['updraft_backup'], $GLOBALS['cron']['updraft_backup_database'] ) );
} );

group( 'updraft: what else is in a backup', static function () use ( $sup_both ) {
	$good = array( 'updraft_interval' => 'weekly', 'updraft_interval_database' => 'weekly', 'updraft_retain' => '8', 'updraft_retain_db' => '8' );
	sup_site( array( 'updraft_include_others_exclude' => 'upgrade,updraft' ) + $good, $sup_both );
	GuardNgin_Fixes::apply( 'standard-updraft', 'automatic' );
	same( 'the page cache stays out, also in the settings of somebody', 'cache,upgrade,updraft', get_option( 'updraft_include_others_exclude' ) );
	sup_site( array( 'updraft_service' => array( 'googledrive' ) ) + $good, $sup_both );
	same( 'a place of somebody is only shown', array( array( 'standard-updraft-other' => 'info' ), array( 'googledrive' ) ), array( sup_points(), get_option( 'updraft_service' ) ) );
	sup_site( array( 'updraft_include_uploads' => '0' ) + $good, $sup_both );
	same( 'the pictures are not in it: a list', array( 'standard-updraft-list' => 'ask' ), sup_points() );
	sup_site( array( 'updraft_include_wpcore' => '0' ) + $good, $sup_both );
	same( 'the free version cannot save WordPress itself', array( 'standard-updraft' => 'ok' ), sup_points() );
	$GLOBALS['sup_paid'] = true;
	same( 'the paid one can', array( 'standard-updraft-list' => 'ask' ), sup_points() );
	sup_site( $good, $sup_both );
	$GLOBALS['stub_multisite'] = true;
	same( 'a network is not judged', array( 'standard-updraft' => 'info' ), sup_points() );
	$GLOBALS['stub_multisite'] = false;
} );

// Enough space first: test-backup-space.php.

$GLOBALS['server'] = null;
$GLOBALS['hooks']  = array();
$GLOBALS['zone']   = 'UTC';
unset( $GLOBALS['updraftplus'] );
