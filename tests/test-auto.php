<?php
/**
 * Tests of 1.2.0: events, the fixed schedule, automatic fixes and updates that are always on.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once __DIR__ . '/stub-people.php'; // lane kill

group( 'events', static function () {
	$E = 'GuardNgin_Events';
	same( 'events: none', array(), $E::all() );
	$E::add( 'problem', 'php-version', 'todo', 'Old <b>PHP</b>', array( 'module' => 'php' ) );
	$GLOBALS['stub_user'] = array( 'id' => 7, 'caps' => array() );
	$E::add( 'fix', 'default-role', 'info', 'Fixed' );
	$all = $E::all();
	same( 'events: newest first', array( 'default-role', 'php-version' ), array_column( $all, 'id' ) );
	same( 'events: who did it', array( 'user7', '' ), array_column( $all, 'user' ) );
	same( 'events: all keys', array( 'time', 'type', 'id', 'status', 'title', 'user', 'data' ), array_keys( $all[1] ) );
	same( 'events: plain title and data', array( 'Old PHP', array( 'module' => 'php' ) ), array( $all[1]['title'], $all[1]['data'] ) );
	same( 'events: limit', array( 'default-role' ), array_column( $E::all( 0, 1 ), 'id' ) );
	same( 'events: since', array( 0, 2 ), array( count( $E::all( time() + 10 ) ), count( $E::all( time() - 10 ) ) ) );

	$E::add( 'nonsense', str_repeat( 'x', 300 ), 'nonsense', str_repeat( 'é', 300 ), array( 'x' => str_repeat( 'x', 3000 ) ) );
	$one = $E::all()[0];
	same( 'events: unknown type and status', array( 'guard', 'info' ), array( $one['type'], $one['status'] ) );
	same( 'events: long things are cut', array( 100, true, true, array( 'too_long' ) ), array( strlen( $one['id'] ), strlen( $one['title'] ) < 210, (bool) preg_match( '~^é+\.\.\.$~u', $one['title'] ), array_keys( $one['data'] ) ) );

	// A flood of one kind does not push the important ones out.
	$E::add( 'file', 'hack', 'urgent', 'Hack' );
	for ( $i = 0; $i < $E::MAX_CHANGES['info'] + 20; $i++ ) {
		$E::add( 'login', "l$i", 'info', 'Login' );
	}
	$ids = array_column( $E::all( 0, 9999 ), 'id' );
	same( 'events: flood', array( true, true, false, $E::MAX_CHANGES['info'] + 2 ), array( in_array( 'hack', $ids, true ), in_array( 'php-version', $ids, true ), in_array( 'l3', $ids, true ), count( $ids ) ) );

	// Old ones go, also when nothing new comes.
	$GLOBALS['options'][ $E::OPTION ][0]['time'] = time() - ( $E::DAYS_CHANGES + 1 ) * DAY_IN_SECONDS;
	same( 'events: old ones are not shown', false, in_array( 'php-version', array_column( $E::all( 0, 9999 ), 'id' ), true ) );
	$E::add( 'guard', 'x', 'info', 'x' );
	same( 'events: and are deleted', false, in_array( 'php-version', array_column( get_option( $E::OPTION ), 'id' ), true ) );
	$GLOBALS['options'][ $E::OPTION ] = 'broken';
	same( 'events: broken option', array(), $E::all() );
	foreach ( $E::TYPES as $type ) {
		same( "events: words for $type", true, '' !== $E::words( array( 'type' => $type, 'status' => 'info' ) ) );
	}
} );

group( 'events: for a report', static function () {
	$E = 'GuardNgin_Events';
	for ( $i = 0; $i < 250; $i++ ) {
		$E::add( 'login', "l$i", 'info', 'Login' );
	}
	same( 'events: everything since a moment', array( 200, 250 ), array( count( $E::all() ), count( $E::all( time() - 60, 0 ) ) ) );
	foreach ( array(
		'Mail to anna.b@example.com failed'        => 'Mail to (email) failed',
		'Old file in /home/abc/public_html/x.php'  => 'Old file in (path)',
		'WordPress address: https://example.com/a/b' => 'WordPress address: https://example.com/a/b',
		'PHP files in uploads: 2, 1/2 done'        => 'PHP files in uploads: 2, 1/2 done',
	) as $in => $out ) {
		$E::add( 'guard', 'x', 'info', $in );
		same( "events: title $in", $out, $E::all( 0, 1 )[0]['title'] );
	}
	// Every urgent id is a point that exists.
	$code = implode( '', array_map( 'file_get_contents', array_merge( glob( GUARDNGIN_DIR . 'includes/checks/*.php' ), array( GUARDNGIN_DIR . 'includes/class-guardngin-watch.php', GUARDNGIN_DIR . 'includes/class-guardngin-over.php', GUARDNGIN_DIR . 'includes/class-guardngin-leftovers.php', /* lane redirect */ GUARDNGIN_DIR . 'includes/class-guardngin-redirect-care.php' ) ) ) );
	same( 'events: urgent ids', array(), array_values( array_filter( $E::URGENT, static function ( $id ) use ( $code ) {
		return false === strpos( $code, "'$id'" );
	} ) ) );
} );

group( 'schedule: the table', static function () {
	$R    = 'GuardNgin_Runner';
	$want = array();
	foreach ( array_keys( $R::modules() ) as $id ) {
		foreach ( $R::steps( $id ) as $step ) {
			$want[] = isset( $R::RHYTHM[ $id ] ) ? $id : "$id.$step";
		}
	}
	// A new step must be decided: put it in GuardNgin_Runner::RHYTHM.
	same( 'table: steps without a row', array(), array_values( array_diff( $want, array_keys( $R::RHYTHM ) ) ) );
	$holes = array( 'updates.ask_org', 'updates.ask_list', 'updates.holes', 'updates.record' );
	// lane redirect: two steps of a weekly module are daily.
	$want = array_merge( $want, array( 'content.not_found', 'content.redirects', /* lane sells */ 'settings.sells', 'php.memory' /* lane memory */, 'content.images' /* lane lost */, 'housekeeping.managewp' /* lane 156 */, 'cache.others' /* lane cache-only */, 'content.year' /* lane copyright-year */ ) );
	same( 'table: rows without a step', array(), array_values( array_diff( array_keys( $R::RHYTHM ), $want ) ) );
	same( 'table: the known holes are daily', array( 'daily' ), array_values( array_unique( array_map( static function ( $s ) use ( $R ) {
		return $R::rhythm( 'updates', substr( $s, 8 ) );
	}, $holes ) ) ) );
	same( 'table: two words', array( 'daily', 'weekly' ), array_values( array_unique( array_values( $R::RHYTHM ) ) ) );
	same( 'table: not in it = weekly', array( 'weekly', 'weekly' ), array( $R::rhythm( 'new', 'x' ), $R::rhythm( 'security', 'new' ) ) );
	$daily = 'updates:' . implode( ',', array_diff( $R::steps( 'updates' ), array( 'ask_core', 'ask_plugins', 'ask_themes' ) ) );
	same( 'table: a daily round', array( /* lane backup: whole */ 'backup:whole,run,opens', 'php:memory', /* lane cache-only */ 'cache:others', $daily, 'security:users,settings,loaders,home_page,response,includes,logins,https,suspect' /* lane 170 */, 'speed:unused_css,own_questions' /* lane 170 */, 'pictures:progress', /* lane sells */ 'settings:sells', /* lane 156 */ 'housekeeping:managewp', /* lane redirect */ 'content:not_found,redirects,images,year', 'errors:logs,timer,sent_forms', 'maillog:run', 'vault:here,past,unsent,mailbox,old,way,sender' /* lane sender */, 'hacked:picture,uploads,changed', 'files:plugin_folders', 'files:uploads', 'files:cache_rule' ), $R::parts( 'daily' ) );
	same( 'table: a weekly round', array_keys( $R::modules() ), $R::parts( 'weekly' ) );
} );

group( 'schedule: the night', static function () {
	$S   = 'GuardNgin_Schedule';
	$bad = array();
	$n   = 0;
	$min = array();
	foreach ( array( 'UTC', 'Asia/Kuala_Lumpur', 'Asia/Kolkata', 'Asia/Kathmandu', 'Australia/Lord_Howe', 'America/St_Johns', 'Europe/Berlin', 'America/New_York', 'Pacific/Chatham', 'Pacific/Apia', '+05:30', '-09:30', '+14:00' ) as $zone ) {
		$GLOBALS['zone'] = $zone;
		foreach ( array( 'https://a.example.com', 'https://www.b.example.com', 'http://c.example.com/shop', 'https://dd.example.org' ) as $home ) {
			$GLOBALS['home'] = $home;
			$at              = 1767225600; // 2026-01-01.
			for ( $i = 0; $i < 370; $i++ ) {
				$next = $S::next( $at );
				$hour = (int) ( new DateTimeImmutable( "@$next" ) )->setTimezone( new DateTimeZone( $zone ) )->format( 'G' );
				$gap  = $next - $at;
				if ( $next <= $at || $hour < 1 || $hour > 5 || ( $i && ( $gap < 22 * 3600 || $gap > 26 * 3600 ) ) ) {
					$bad[] = "$zone $home " . gmdate( 'c', $next );
				}
				$at = $next;
				++$n;
			}
			$min[ $home ] = $S::share( 'minute', $S::MINUTES );
		}
	}
	same( 'night: always between 1 and 5, every day once', array( 19240, array() ), array( $n, $bad ) );
	same( 'night: every website has its own minute', 4, count( array_unique( $min ) ) );
	$GLOBALS['zone'] = 'UTC';
	$GLOBALS['home'] = 'https://www.a.example.com/';
	$one             = $S::share( 'minute', 240 );
	$GLOBALS['home'] = 'http://a.example.com';
	same( 'night: the same with www, http and a slash', $one, $S::share( 'minute', 240 ) );

	// Many websites on one server are spread.
	$all = array();
	for ( $i = 0; $i < 200; $i++ ) {
		$GLOBALS['home'] = "https://site$i.example.com";
		$all[]           = $S::share( 'weekday', 7 );
	}
	same( 'night: weekdays are spread', array( 7, true ), array( count( array_count_values( $all ) ), max( array_count_values( $all ) ) < 50 ) );
	unset( $GLOBALS['home'], $GLOBALS['zone'] );
} );

group( 'schedule: which round', static function () {
	$S = 'GuardNgin_Schedule';
	same( 'which: nothing known yet', 'weekly', $S::kind() );
	$kinds = '';
	$at    = 1767225600;
	for ( $i = 0; $i < 21; $i++ ) {
		$at     = $S::next( $at );
		$kind   = $S::kind( $at );
		$kinds .= $kind[0];
		update_option( $S::LAST, array( 'weekly' => 'weekly' === $kind ? $at + 600 : $S::last( 'weekly' ) ) );
	}
	same( 'which: once a week', 1, preg_match( '~^wd{0,6}(wd{6})+wd*$~', $kinds ) );
	// Nobody opened the website in the night of the weekly round: the next one that runs is complete.
	$week = $at;
	while ( 'weekly' !== $S::kind( $week ) ) {
		$week = $S::next( $week );
	}
	same( 'which: missed, and two days late', array( 'weekly', 'weekly' ), array( $S::kind( $week + 8 * 3600 ), $S::kind( $S::next( $S::next( $week ) ) ) ) );
} );

group( 'schedule: another plugin writes the list of timers as it was before', static function () {
	// Seen with Wordfence: it plans something at the end of the request that updated GuardNgin, with the list that this request read at its
	// beginning. The round that the new version planned meanwhile was gone, and nothing happened until the night.
	$S     = 'GuardNgin_Schedule';
	$night = time() + 18 * HOUR_IN_SECONDS;
	$in    = static function () use ( $S ) {
		return wp_next_scheduled( $S::HOOK ) - time();
	};
	$GLOBALS['options'] = array( GuardNgin_Runner::RESULTS => array( 'php' => array( 'time' => 5, 'seconds' => 1, 'items' => array() ) ), GuardNgin_Watch::OPTION => array(), $S::VERSION => '1.5.10' );
	$GLOBALS['cron']    = array( $S::HOOK => $night );
	$GLOBALS['stub_timer'] = true;
	$S::upgrade();
	same( 'lost: after the update a round comes in some minutes', true, $in() <= 180 );
	$GLOBALS['cron'] = array( $S::HOOK => $night );
	$GLOBALS['stub_timer'] = false;
	$GLOBALS['stub_admin'] = true;
	$S::upgrade();
	same( 'lost: a page in wp-admin does not ask for it', $night, wp_next_scheduled( $S::HOOK ) );
	$GLOBALS['stub_timer'] = true;
	$S::upgrade();
	same( 'lost: the next timed job plans it again', true, $in() >= 59 && $in() <= 180 );
	// It begins: the note is gone, and the night stays the night.
	$lock = GuardNgin_Lock::take();
	$S::start();
	same( 'lost: the timer came, so the note is gone', 0, $S::last( 'soon' ) );
	GuardNgin_Lock::give( $lock );
	$GLOBALS['cron'] = array( $S::HOOK => $night );
	$S::upgrade();
	same( 'lost: and the night stays the night', $night, wp_next_scheduled( $S::HOOK ) );
	// A check after a backup, later than some minutes: its timer is right as it is.
	$GLOBALS['cron'] = array( $S::HOOK => $night, $S::PART => time() + 30 );
	$GLOBALS['options']['guardngin_goes'] = array( 'wait' => true );
	$S::backup_made();
	$S::upgrade();
	same( 'lost: a check in half an hour stays there', true, abs( $in() - 30 * MINUTE_IN_SECONDS ) < 5 );
	$GLOBALS['cron'] = array( $S::HOOK => $night );
	$GLOBALS['options'][ $S::LAST ] = array( 'soon' => time() - HOUR_IN_SECONDS );
	$S::upgrade();
	same( 'lost: it comes back also an hour later', true, abs( $in() - MINUTE_IN_SECONDS ) < 5 );
	$GLOBALS['options'] = array();
	$GLOBALS['cron']    = array();
	unset( $GLOBALS['stub_timer'], $GLOBALS['stub_admin'] );
} );

group( 'schedule: timers', static function () {
	$S = 'GuardNgin_Schedule';
	// Version 1.x: a monthly timer, a round that is half done, a schedule that was switched off.
	$old = static function ( $schedule ) use ( $S ) {
		$GLOBALS['cron']    = array( $S::HOOK => time() + 20 * DAY_IN_SECONDS, $S::PART => time() );
		$GLOBALS['cron_names'] = array( $S::HOOK => 'guardngin_monthly' );
		$GLOBALS['options'] = array(
			GuardNgin_Settings::OPTION => array( 'schedule' => $schedule, 'approved_admins' => array( 'anna' ), 'ignored' => array( 'x-1' ) ),
			GuardNgin_Runner::RESULTS  => array( 'php' => array( 'time' => 5, 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( 'php-version', 'ask', 'Old PHP' ) ) ) ),
			GuardNgin_Runner::HISTORY  => array( array( 'time' => 5, 'problems' => array( 'php-version' => 'Old PHP' ), 'log' => '' ) ),
			GuardNgin_Runner::ROUND    => array( 'started' => time(), 'todo' => array( 'php' ), 'stage' => 'check', 'again' => array() ),
			'guardngin_alerted'        => array( 'php-version' ),
			// The first look has a test of its own, in test-join.php.
			GuardNgin_Watch::OPTION    => array(),
		);
	};
	$old( 'monthly' );
	$S::upgrade();
	same( 'timers: a visitor pays nothing', false, isset( $GLOBALS['options'][ $S::VERSION ] ) );
	foreach ( array( 'monthly', 'off' ) as $schedule ) {
		$old( $schedule );
		if ( 'off' === $schedule ) {
			$GLOBALS['cron'] = array();
		}
		$GLOBALS['stub_admin'] = true;
		$S::upgrade();
		$soon = wp_next_scheduled( $S::HOOK ) - time();
		same( "timers $schedule: a complete round in some minutes, not repeated by WordPress", array( true, 'weekly', false ), array( $soon >= 59 && $soon <= 180, $S::kind(), wp_get_schedule( $S::HOOK ) ) );
		$S::upgrade();
		same( "timers $schedule: the next request does not move it", $soon, wp_next_scheduled( $S::HOOK ) - time() );
		delete_option( GuardNgin_Runner::RESULTS );
		$old( $schedule );
		unset( $GLOBALS['options'][ GuardNgin_Runner::RESULTS ], $GLOBALS['cron'][ $S::HOOK ] );
		$S::upgrade();
		same( "timers $schedule: without a result nothing is old, so the next night", array( $S::next(), false ), array( wp_next_scheduled( $S::HOOK ), wp_get_schedule( $S::HOOK ) ) );
		$old( $schedule );
		$S::upgrade();
		same( "timers $schedule: the setting is gone, others stay", array( false, array( 'anna' ), array( 'x-1' ) ), array( isset( get_option( GuardNgin_Settings::OPTION )['schedule'] ), GuardNgin_Settings::get( 'approved_admins' ), GuardNgin_Settings::get( 'ignored' ) ) );
		same( "timers $schedule: the old round is gone", array( false, false ), array( get_option( GuardNgin_Runner::ROUND ), get_option( 'guardngin_alerted' ) ) );
		GuardNgin_Runner::finish( 'weekly' );
		same( "timers $schedule: a known point is no news", array(), GuardNgin_Events::all() );
	}
	// lane 155. Read in every request, so it has to exist.
	$old( 'monthly' );
	$S::upgrade();
	same( 'options: the one of Form Vault is there', array(), get_option( GuardNgin_Vault::OPTION ) );
	$old( 'monthly' );
	$GLOBALS['options'][ GuardNgin_Vault::OPTION ] = array( 'mine' => 1 );
	$S::upgrade();
	same( 'options: and stays as it is', array( 'mine' => 1 ), get_option( GuardNgin_Vault::OPTION ) );
	// Lost for another reason.
	$GLOBALS['cron'] = array();
	$S::upgrade();
	same( 'timers: comes back', $S::next(), wp_next_scheduled( $S::HOOK ) );
	// Switched on for the first time.
	$GLOBALS['cron']    = array();
	$GLOBALS['options'] = array();
	$S::activate();
	same( 'timers: first round after five minutes', true, abs( wp_next_scheduled( $S::HOOK ) - time() - 300 ) < 5 );
	$GLOBALS['cron']    = array();
	update_option( $S::LAST, array( 'daily' => 1767225600 ) );
	same( 'timers: words', 'The next check is not planned. Load this page again.', $S::words() );
} );

/** A round in one go. Every step gives one point with its name, unless $GLOBALS['points'] says something else. */
class GuardNgin_Check_Rhythm {
	public static $ran = array();
	public static function steps() {
		return array( 'one', 'two', 'three' );
	}
	public static function __callStatic( $step, $args ) {
		self::$ran[] = $step;
		return isset( $GLOBALS['points'][ $step ] ) ? $GLOBALS['points'][ $step ] : array( GuardNgin_Tools::item( "rhythm-$step", 'ok', $step ) );
	}
}

group( 'schedule: a part of a module', static function () {
	$R                 = 'GuardNgin_Runner';
	$ids               = static function () use ( $R ) {
		return array_column( get_option( $R::RESULTS )['rhythm']['items'], 'id' );
	};
	$t                 = 'GuardNgin_Tools';
	$GLOBALS['points'] = array( 'two' => array( $t::item( 'rhythm-hack', 'ask', 'Hack' ), $t::item( 'rhythm-two', 'ok', 'two' ) ) );
	same( 'part: all', true, $R::slice( 'rhythm' ) );
	$GLOBALS['options'][ $R::RESULTS ]['rhythm']['time'] = 7;
	foreach ( array( 0, 1, 2, 3 ) as $n ) {
		$GLOBALS['options'][ $R::RESULTS ]['rhythm']['items'][ $n ]['time'] = 7;
	}
	GuardNgin_Check_Rhythm::$ran = array();
	$GLOBALS['points']           = array();
	same( 'part: one step', true, $R::slice( 'rhythm:two' ) );
	$r = get_option( $R::RESULTS )['rhythm'];
	same( 'part: only that step ran', array( 'two' ), GuardNgin_Check_Rhythm::$ran );
	same( 'part: its solved point is gone, the others stay in order', array( 'rhythm-one', 'rhythm-two', 'rhythm-three' ), $ids() );
	same( 'part: every point knows its time', array( true, array( 7, 7, 7 ) ), array( $r['items'][1]['time'] > 7 && $r['part'] > 7, array( $r['time'], $r['items'][0]['time'], $r['items'][2]['time'] ) ) );

	// Results of 1.x do not say from which step they are.
	$GLOBALS['options'][ $R::RESULTS ]['rhythm'] = array( 'time' => 7, 'seconds' => 1, 'items' => array( $t::item( 'rhythm-one', 'ok', 'x' ), $t::item( 'rhythm-two', 'ask', 'x' ) ) );
	$R::slice( 'rhythm:two' );
	$list = $ids();
	sort( $list );
	same( 'part: old results are not doubled', array( 'rhythm-one', 'rhythm-two' ), $list );

	// A check by hand and the timer do not share their place.
	GuardNgin_Job::load( 'rhythm:two' )->save( 'rhythm:two' );
	GuardNgin_Job::clear( 'rhythm' );
	same( 'part: own place', array( 'rhythm:two' ), array_keys( get_option( GuardNgin_Job::OPTION ) ) );
	$R::replace( 'rhythm', $t::item( 'rhythm-one', 'ask', 'y' ) );
	$i = array_column( get_option( $R::RESULTS )['rhythm']['items'], null, 'id' )['rhythm-one'];
	same( 'part: a point that is replaced gets a new time', true, $i['time'] > 7 );
} );

group( 'schedule: rounds', static function () {
	$R    = 'GuardNgin_Runner';
	$todo = static function () use ( $R ) {
		$r = get_option( $R::ROUND );
		return array( $r['kind'], count( $r['todo'] ) );
	};
	$R::begin( 'daily' );
	same( 'rounds: daily', array( 'daily', 12 + 1 /* lane redirect: content */ + 1 /* lane sells: settings */ + 1 /* lane memory: php */ + 1 /* lane 156: housekeeping */ + 1 /* lane cache-only: cache */ ), $todo() );
	$R::begin( 'weekly' );
	same( 'rounds: weekly does not wait for a daily one', array( 'weekly', GN_N ), $todo() );
	array_shift( $GLOBALS['options'][ $R::ROUND ]['todo'] );
	$R::begin( 'daily' );
	$R::begin( 'weekly' );
	same( 'rounds: a weekly one goes on', array( 'weekly', GN_N - 1 ), $todo() );

	// A daily round has several pieces, but does not go on for ever.
	same( 'rounds: one piece is short, a night can have many', true, GuardNgin_Job::HARD <= 20 && $R::DAILY >= 5 * GuardNgin_Job::HARD );
	$GLOBALS['options'] = array( $R::ROUND => array( 'started' => time(), 'kind' => 'daily', 'used' => $R::DAILY + 1, 'todo' => array( 'rhythm:one' ), 'stage' => 'check', 'again' => array(), 'left' => array() ) );
	GuardNgin_Check_Rhythm::$ran = array();
	same( 'rounds: out of time', array( true, array() ), array( $R::work(), GuardNgin_Check_Rhythm::$ran ) );
	$h = $R::history();
	same( 'rounds: and says what is left', array( 'daily', array( 'rhythm:one' ) ), array( $h[0]['kind'], $h[0]['left'] ) );
	same( 'rounds: the end is remembered', array( true, 0 ), array( GuardNgin_Schedule::last( 'daily' ) > 0, GuardNgin_Schedule::last( 'weekly' ) ) );
	$GLOBALS['options'][ $R::ROUND ] = array( 'started' => time(), 'kind' => 'weekly', 'used' => 999, 'todo' => array( 'rhythm:one' ), 'stage' => 'check', 'again' => array(), 'left' => array() );
	$R::work();
	same( 'rounds: a weekly one has no limit', array( 'one' ), GuardNgin_Check_Rhythm::$ran );
	// A fix can need 25 seconds. When the checks have used a second, it waits for the next request.
	$J    = 'GuardNgin_Job';
	$keep = $GLOBALS['options'];
	$left = static function ( $used ) use ( $R, $J, $keep ) {
		$GLOBALS['options'] = $keep;
		update_option( $R::ROUND, array( 'started' => time(), 'kind' => 'weekly', 'used' => 0, 'todo' => array(), 'stage' => 'check', 'again' => array(), 'left' => array() ) );
		$J::clock();
		usleep( (int) ( $used * 1000000 ) );
		$done = $R::work();
		$J::clock( null );
		$r = get_option( $R::ROUND );
		return array( $done, $r ? $r['stage'] : '' );
	};
	same( 'rounds: a fix only begins in a fresh request', array( array( false, 'check' ), array( true, '' ) ), array( $left( 1.02 ), $left( 0 ) ) );
	$GLOBALS['options'] = $keep;
	// No request of a fix waits longer than this PHP lives.
	$wait = static function ( $used, $args ) use ( $J ) {
		$J::$from = $used ? GuardNgin_Rules::now() - $used : 0;
		$is       = round( $J::last( $args )['timeout'] );
		$J::$from = null;
		return $is;
	};
	same( 'time: a request of a fix', array( 12.0, 12.0, 6.0, 3.0, 1.0, 5.0 ), array( $wait( 0, array( 'timeout' => 12 ) ), $wait( 2, array( 'timeout' => 12, 'redirection' => 0 ) ), $wait( 20, array( 'timeout' => 12, 'redirection' => 0 ) ), $wait( 20, array( 'timeout' => 12, 'redirection' => 1 ) ), $wait( 29, array( 'timeout' => 12, 'redirection' => 0 ) ), $wait( 0, array() ) ) );
	same( 'time: the command line has no end', true, $J::left() > DAY_IN_SECONDS );
	same( 'time: the limit is on while a fix runs, and only then', array( 1, 1 ), array( preg_match( '~add_filter\( .http_request_args., array\( .GuardNgin_Job., .last. \), PHP_INT_MAX \);\s+try \{\s+.r = GuardNgin_Events::own~', $code = file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-fixes.php' ) ), preg_match( '~\} finally \{\s+remove_filter\( .http_request_args., array\( .GuardNgin_Job., .last. \), PHP_INT_MAX \);~', $code ) ) );
} );

group( 'events of a round', static function () {
	$t    = 'GuardNgin_Tools';
	$R    = 'GuardNgin_Runner';
	$news = static function ( ...$items ) use ( $R ) {
		$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array();
		$GLOBALS['options'][ $R::RESULTS ]              = array( 'security' => array( 'time' => time(), 'seconds' => 1, 'items' => $items ) );
		$R::finish( 'daily' );
		$out = array();
		foreach ( GuardNgin_Events::all() as $e ) {
			$out[] = $e['type'] . ' ' . $e['id'] . ' ' . $e['status'];
		}
		return $out;
	};
	$http = $t::item( 'security-headers', 'ask', 'Headers missing', 'secret detail' );
	$adm  = $t::item( 'security-admins', 'ask', 'Unknown administrators: 1', 'evilguy' );
	same( 'round: new', array( 'problem security-headers todo' ), $news( $http ) );
	same( 'round: no email', array(), $GLOBALS['mails'] );
	same( 'round: module, but no detail', array( array( 'where' => 'hosting', 'who' => 'team', 'module' => 'security' ), false ), array( GuardNgin_Events::all()[0]['data'], strpos( wp_json_encode( GuardNgin_Events::all() ), 'secret' ) ) );
	same( 'round: known', array(), $news( $http ) );
	same( 'round: nobody is confirmed yet', array( 'problem security-admins todo' ), $news( $http, array( 'calm' => true ) + $adm ) );
	$news( $http );
	same( 'round: a stranger', array( 'problem security-admins urgent' ), $news( $http, $adm ) );
	same( 'round: the same stranger', array(), $news( $http, $adm ) );
	same( 'round: one more', array( 'problem security-admins urgent' ), $news( $http, array( 'title' => 'Unknown administrators: 2' ) + $adm ) );
	same( 'round: one less is no alarm', array(), $news( $http, $adm ) );
	same( 'round: from "please confirm" to a stranger', array( array(), array( 'problem security-admins urgent' ) ), array( $news( $http, array( 'title' => 'Confirm the administrators once more: 2', 'calm' => true ) + $adm ), $news( $http, $adm ) ) );
	$GLOBALS['stub_user'] = array( 'id' => 7, 'caps' => array( 'manage_options' ) );
	$news();
	same( 'round: who clicked "Check and fix" did not make the problem', array( array( 'problem security-headers todo' ), '' ), array( $news( $http ), GuardNgin_Events::all()[0]['user'] ) );
	GuardNgin_Events::add( 'user', 'watch-admin-new', 'urgent', 'x', array( 'found' => 'check' ) );
	GuardNgin_Events::add( 'user', 'watch-admin-new', 'urgent', 'x', array() );
	same( 'events: found by the comparison = nobody did it', array( 'user7', '' ), array_slice( array_column( GuardNgin_Events::all(), 'user' ), 0, 2 ) );
	$GLOBALS['stub_user'] = array( 'id' => 0, 'caps' => array() );
	$news( $http, $adm );
	GuardNgin_Settings::save( array( 'ignored' => array( 'security-headers' ) ) );
	same( 'round: ignored is not solved', array( 'solved security-admins info' ), $news( $http ) );
	same( 'round: comes back', array( 'problem security-admins urgent' ), $news( $adm ) );
} );

/** Why GuardNgin is at work at this moment: the innermost name. @return string Empty when it is not. */
function auto_why() {
	$own = new ReflectionProperty( 'GuardNgin_Events', 'own' );
	PHP_VERSION_ID < 80100 && $own->setAccessible( true );
	$all = $own->getValue();
	return $all ? (string) end( $all ) : '';
}

group( 'own work', static function () {
	$E = 'GuardNgin_Events';
	same( 'own: not at first', array( false, '' ), array( $E::is_own(), auto_why() ) );
	$in = $E::own( static function () use ( $E ) {
		$inner = $E::own( static function () use ( $E ) {
			return array( $E::is_own(), auto_why() );
		}, 'inner' );
		return array( $inner, $E::is_own(), auto_why() );
	}, 'outer' );
	same( 'own: inside, also after an inner call', array( array( true, 'inner' ), true, 'outer' ), $in );
	same( 'own: off afterwards', array( false, '' ), array( $E::is_own(), auto_why() ) );
	$said = '';
	$mid  = null;
	try {
		$E::own( static function () use ( $E, &$mid ) {
			try {
				$E::own( static function () {
					throw new Error( 'inner' );
				}, 'b' );
			} catch ( Error $e ) {
				$mid = auto_why();
			}
			throw new RuntimeException( 'outer' );
		}, 'a' );
	} catch ( RuntimeException $e ) {
		$said = $e->getMessage();
	}
	same( 'own: errors go on, and it is off again', array( 'a', 'outer', false ), array( $mid, $said, $E::is_own() ) );
	// "exit" in the work: the hooks at the end of the request are not own work.
	$end = null;
	$E::own( static function () use ( $E, &$end ) {
		do_action( 'shutdown' );
		$end = $E::is_own();
	}, 'x' );
	same( 'own: off at the end of the request', false, $end );
	same( 'own: nothing from outside', array(), array_filter( ( new ReflectionClass( $E ) )->getProperties(), static function ( $p ) {
		return ! $p->isPrivate();
	} ) );
} );

group( 'no settings', static function () {
	// Values of 1.x: only the lists and the address for the form tests count.
	update_option( GuardNgin_Settings::OPTION, array( 'test_email' => 'test@example.net', 'alert_email' => 'team@example.net', 'schedule' => 'off', 'form_test' => 0, 'test_phone' => '1', 'auto_fix' => array( 'default-role' => 0 ), 'auto_update' => 0, 'webp' => 0, 'shrink' => 1, 'approved_admins' => array( 'anna' ), 'ignored' => array( 'x-1' ) ) );
	$s = GuardNgin_Settings::get();
	same( 'settings: switches of 1.x do not count', array( 1, '0123456789', 1, false, false, false ), array( $s['form_test'], $s['test_phone'], $s['webp'], isset( $s['shrink'] ), isset( $s['alert_email'] ), isset( $s['auto_update'] ) ) );
	GuardNgin_Settings::upgrade();
	same( 'settings: and are gone after the update', array( 'test_email' => 'test@example.net', 'approved_admins' => array( 'anna' ), 'ignored' => array( 'x-1' ), 'reasons' => array() ), get_option( GuardNgin_Settings::OPTION ) );
	same( 'settings: the test address stays', 'test@example.net', GuardNgin_Settings::get( 'test_email' ) );
	delete_option( GuardNgin_Settings::OPTION );
	same( 'settings: none is built in yet', '', GuardNgin_Settings::get( 'test_email' ) );
	GuardNgin_Settings::upgrade();
	same( 'settings: nothing stored, nothing written', false, get_option( GuardNgin_Settings::OPTION ) );
	same( 'settings: no page, and an old bookmark opens the dashboard', array( false, 0, true ), array( is_file( GUARDNGIN_DIR . 'admin/tab-settings.php' ), preg_match( "~'settings' *=>~", file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-admin.php' ) ), false !== strpos( file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-admin.php' ), "isset( \$tabs[ \$tab ] ) ? \$tab : 'dashboard'" ) ) );
} );

group( 'no email', static function () {
	$t = 'GuardNgin_Tools';
	$R = 'GuardNgin_Runner';
	// Also when 1.x had an address for alerts.
	update_option( GuardNgin_Settings::OPTION, array( 'alert_email' => 'team@example.net', 'test_email' => 'test@example.net', 'approved_admins' => array( 'anna' ) ) );
	$GLOBALS['options'][ $R::RESULTS ] = array(
		'security' => array( 'time' => time(), 'seconds' => 1, 'items' => array( $t::item( 'security-admins', 'ask', 'Unknown administrators: 1', 'evilguy' ), array( 'step' => 'settings' ) + $t::item( 'security-default-role', 'fix', 'Role of new users: editor', '', 'default-role' ) ) ),
		'php'      => array( 'time' => time(), 'seconds' => 1, 'items' => array( $t::item( 'php-version', 'ask', 'Old PHP' ) ) ),
	);
	$GLOBALS['options']['default_role'] = 'editor';
	$GLOBALS['options'][ $R::ROUND ]    = array( 'started' => time(), 'kind' => 'daily', 'used' => 0, 'todo' => array(), 'stage' => 'check', 'again' => array(), 'left' => array() );
	$R::work();
	same( 'no email: a round with an urgent problem and a fix', array( array(), 'subscriber', 1 ), array( $GLOBALS['mails'], get_option( 'default_role' ), count( wp_list_filter( GuardNgin_Events::all(), array( 'status' => 'urgent' ) ) ) ) );
	$where = array();
	foreach ( GuardNgin_Events::all() as $e ) {
		if ( 'php-version' === $e['id'] ) {
			$where = $e['data'];
		}
	}
	same( 'no email: the event says who can solve it', array( 'where' => 'hosting', 'who' => 'team', 'module' => 'php' ), $where );
	$calls = array();
	foreach ( array_merge( glob( GUARDNGIN_DIR . 'includes/*.php' ), glob( GUARDNGIN_DIR . 'includes/checks/*.php' ), glob( GUARDNGIN_DIR . 'admin/*.php' ) ) as $f ) {
		foreach ( token_get_all( file_get_contents( $f ) ) as $x ) {
			if ( is_array( $x ) && T_STRING === $x[0] && 'wp_mail' === $x[1] ) {
				$calls[] = basename( $f );
			}
		}
	}
	same( 'no email: no call in the code', array(), $calls );
} );

group( 'fixes are always on', static function () {
	$F    = 'GuardNgin_Fixes';
	$R    = 'GuardNgin_Runner';
	$t    = 'GuardNgin_Tools';
	$GLOBALS['wpdb']->rows = array();
	$role = static function ( $status = 'fix' ) use ( $R, $t ) {
		update_option( $R::RESULTS, array( 'security' => array( 'time' => time(), 'seconds' => 1, 'items' => array( array( 'step' => 'settings' ) + $t::item( 'security-default-role', $status, 'Role of new users: editor', 'Detail.', 'default-role' ) ) ) ) );
	};
	$point = static function () use ( $R ) {
		$i = $R::results()['security']['items'][0];
		return array( $i['status'], $i['detail'] );
	};
	$GLOBALS['options']['default_role'] = 'editor';
	update_option( GuardNgin_Settings::OPTION, array( 'auto_fix' => array( 'default-role' => 0 ), 'ignored' => array( 'security-default-role' ) ) );
	$role();
	same( 'fixes: a 0 of 1.x and "ignore" do not switch it off', array( array( 'security:settings' ), 'subscriber' ), array( $F::next(), get_option( 'default_role' ) ) );
	$e = GuardNgin_Events::all()[0];
	same( 'fixes: an event, never urgent', array( 'fix', 'default-role', 'info', true ), array( $e['type'], $e['id'], $e['status'], $e['data']['ok'] ) );

	// Undo by a person.
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	$F::undo( $F::log()[0]['key'] );
	$R::finish();
	$role();
	list( $status, $detail ) = $point();
	same( 'fixes: after Undo a person must look, and reads why', array( 'ask', 1 ), array( $status, preg_match( '~^Somebody took this fix back on \d{4}-\d\d-\d\d, so GuardNgin does not do it again by itself\. Detail\.$~', $detail ) ) );
	same( 'fixes: and it does not come back', array( null, 'editor' ), array( $F::next(), get_option( 'default_role' ) ) );
	// Also when the log has long forgotten the line.
	update_option( $F::LOG, array() );
	same( 'fixes: not even when the log is empty', null, $F::next() );
	$F::apply( 'default-role', 'anna' );
	$GLOBALS['options']['default_role'] = 'editor';
	same( 'fixes: a click switches it on again', array( 'fix', array( 'security:settings' ) ), array( $point()[0], $F::next() ) );

	// It does not work on this website.
	$R::finish();
	$GLOBALS['options']['default_role'] = 'editor';
	$GLOBALS['throw_on']                = 'default_role';
	same( 'fixes: failed', array(), $F::next() );
	$GLOBALS['throw_on'] = '';
	$R::finish();
	same( 'fixes: not again, with the reason', array( 'ask', 1, null ), array( $point()[0], preg_match( '~^GuardNgin tried to fix this on .* It did not work: ~', $point()[1] ), $F::next() ) );
	// What a check by hand shows is the same.
	same( 'fixes: only for the automatic ones', null, $F::off( 'registration-off' ) );

	// PHP died in the middle: the line before the work counts.
	$GLOBALS['options'][ $F::OFF ] = array( 'default-role' => array( 'why' => 'failed', 'time' => time(), 'message' => 'x', 'until' => time() - 1 ) );
	same( 'fixes: a reason that can pass is tried again later', null, $F::off( 'default-role' ) );
	touch( ABSPATH . 'temp-write-test-auto', time() - 3 * DAY_IN_SECONDS );
	$F::apply( 'empty-temp-files', 'automatic' );
	unlink( ABSPATH . 'temp-write-test-auto' );
	same( 'fixes: no backup yet is such a reason', true, $F::off( 'empty-temp-files' )['until'] > time() + 5 * DAY_IN_SECONDS );
	// Two places start a repair: apply(), and since 1.7.2.1 old_backups(), for a deletion that PHP did not live to the end. Both say that it is work of ours.
	same( 'fixes: own work', 2, substr_count( file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-fixes.php' ), "'fix ' . \$id" ) );
} );

group( 'own work in fixes', static function () {
	$seen = array();
	add_action( 'update_option_users_can_register', static function () use ( &$seen ) {
		$seen[] = auto_why();
	} );
	$GLOBALS['options']['users_can_register'] = '1';
	GuardNgin_Fixes::apply( 'registration-off' );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	update_option( 'users_can_register', '0' );
	same( 'own: fix and undo are, a person is not', array( 'fix registration-off', 'undo', '' ), $seen );
} );

group( 'known administrators', static function () {
	$F                  = 'GuardNgin_Fixes';
	$GLOBALS['hooks']   = array();
	GuardNgin_Watch::init();
	$GLOBALS['admins']  = array( 'anna', 'bob', 'Eve' );
	$click              = static function ( $id, $login ) use ( $F ) {
		$GLOBALS['stub_user'] = array( 'id' => $id, 'caps' => array( 'manage_options' ) );
		$r                    = $F::know( $login );
		$e                    = GuardNgin_Events::all( 0, 1 );
		return array( $r['ok'], $e ? $e[0]['status'] : '', $e ? $e[0]['user'] : '' );
	};
	same( 'admins: nobody is known', array( 'anna', 'bob', 'Eve' ), $F::strangers() );
	same( 'admins: the first one is no alarm', array( true, 'info', 'user1' ), $click( 1, 'anna' ) );
	same( 'admins: small and capital letters', array( 'bob', 'Eve' ), $F::strangers() );
	same( 'admins: by somebody who is not known', array( true, 'urgent', 'user1' ), $click( 1, 'bob' ) );
	GuardNgin_Settings::save( array( 'approved_admins' => array( 'anna', 'user1' ) ) );
	same( 'admins: by a known one', array( true, 'info', 'user1' ), $click( 1, 'bob' ) );
	// An unknown administrator for the own account.
	$GLOBALS['admins'][] = 'user5';
	$r                   = $click( 5, 'user5' );
	$e                   = GuardNgin_Events::all( 0, 1 )[0];
	same( 'admins: nobody confirms the own account in silence', array( true, 'urgent', 'user5', 1, 'user5' ), array_merge( $r, array( substr_count( $e['title'], 'own account' ), $e['data']['login'] ) ) );
	same( 'admins: no name in a title', 0, preg_match( '~anna|bob|user\d~', implode( ' ', array_column( GuardNgin_Events::all(), 'title' ) ) ) );
	same( 'admins: only administrators, once', array( false, false ), array( $F::know( 'somebody' )['ok'], $F::know( 'bob' )['ok'] ) );
	$GLOBALS['stub_user'] = array( 'id' => 3, 'caps' => array() );
	same( 'admins: needs the right', false, $F::know( 'Eve' )['ok'] );
	// History and Undo.
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'manage_options' ) );
	$log                  = $F::log();
	$last                 = end( $log );
	same( 'admins: line in History', array( 'known-admin', 'user5', true ), array( $last['fix'], $last['by'], $last['ok'] ) );
	same( 'admins: undo', array( true, array( 'anna', 'user1', 'bob' ) ), array( $F::undo( $last['key'] )['ok'], GuardNgin_Settings::get( 'approved_admins' ) ) );
	same( 'admins: undo once', false, $F::undo( $last['key'] )['ok'] );
	same( 'admins: no other way in', false, $F::apply( 'known-admin' )['ok'] );

	// The buttons.
	update_option( GuardNgin_Runner::RESULTS, array( 'security' => array( 'time' => time(), 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( 'security-admins', 'ask', 'Unknown administrators: 2', 'x' ), GuardNgin_Tools::item( 'security-headers', 'ask', 'x' ) ) ) ) );
	$GLOBALS['admins'][] = '"><i>';
	$html                = GuardNgin_Admin::card( 'security' );
	same( 'admins: a button for each one, escaped', array( 3, 1, 0 ), array( substr_count( $html, 'data-do="know"' ), substr_count( $html, 'data-item="Eve"' ), substr_count( $html, '<i>' ) ) );
	unset( $GLOBALS['admins'] );
} );

/** Without a key: only the hooks, no update checker. */
class Auto_No_Key extends GuardNgin_Updates {
	const PUBLIC_KEY = '';
}

group( 'emails of WordPress about updates', static function () {
	$fail = new WP_Error( 'x', 'reason' );
	$one  = static function ( $kind, $name, $result, $from = '1.0', $to = '1.1' ) {
		return (object) array( 'item' => (object) array( $kind => $name, 'new_version' => $to, 'current_version' => $from ), 'result' => $result, 'name' => $name, 'messages' => array() );
	};
	$end  = static function ( $results ) {
		$GLOBALS['wordpress_mails'] = array();
		$GLOBALS['hooks']           = array();
		Auto_No_Key::init();
		( new WP_Automatic_Updater() )->finish( $results );
		return $GLOBALS['wordpress_mails'];
	};
	same( 'emails: all is well', array(), $end( array( 'plugin' => array( $one( 'plugin', 'a/a.php', true ) ), 'theme' => array( $one( 'theme', 't', true ) ) ) ) );
	same( 'emails: a theme failed', array( 'fail: u' ), $end( array( 'theme' => array( $one( 'theme', 't', true ), $one( 'theme', 'u', $fail ) ) ) ) );
	same( 'emails: a plugin that failed alone', array( 'fail: a' ), $end( array( 'plugin' => array( $one( 'plugin', 'a', $fail ) ) ) ) );
	same( 'emails: another plugin stopped them', false, GuardNgin_Updates::no_email( false, array( $one( 'plugin', 'a', $fail ) ) ) );
	foreach ( array( 'success' => false, 'fail' => true, 'critical' => true, 'manual' => true ) as $type => $want ) {
		same( "emails: WordPress $type", $want, apply_filters( 'auto_core_update_send_email', true, $type ) );
	}
	same( 'emails: nothing about accounts is touched', array(), array_values( preg_grep( '~password|user|email_change|admin_email|wp_mail~', array_keys( $GLOBALS['hooks'] ) ) ) );
} );

if ( ! function_exists( 'sodium_crypto_sign_keypair' ) ) {
	echo "SKIPPED updates of its own: this PHP has no sodium.\n";
	return;
}
$auto_pair = sodium_crypto_sign_keypair();
define( 'AUTO_PUBLIC_KEY', base64_encode( sodium_crypto_sign_publickey( $auto_pair ) ) );
/** With a key of its own. */
class Auto_Updates extends GuardNgin_Updates {
	const PUBLIC_KEY = AUTO_PUBLIC_KEY;
}

group( 'updates itself', static function () use ( $auto_pair ) {
	$U    = 'Auto_Updates';
	$url  = 'https://github.com/x/guardngin/releases/download/v9.1.0/guardngin-9.1.0.zip';
	$item = (object) array( 'plugin' => GUARDNGIN_BASENAME, 'new_version' => '9.1.0', 'package' => $url );
	$file = static function ( $time, $urgent, $version = '9.1.0', $first = '' ) use ( $auto_pair ) {
		$text = $first ? $first : GuardNgin_Updates::info_message( $version, $time, $urgent );
		return "$time\n$urgent\n" . base64_encode( sodium_crypto_sign_detached( $text, sodium_crypto_sign_secretkey( $auto_pair ) ) ) . "\n";
	};
	// One look of the timer. Gives its answer.
	$ask  = static function ( $info = null, $fresh = true ) use ( $U, $url, $item ) {
		if ( $fresh ) {
			delete_option( $U::OFFER );
		}
		$GLOBALS['http']  = null === $info ? array() : array( "$url.info" => array( 200, '', $info ) );
		$GLOBALS['asked'] = array();
		$GLOBALS['doing'] = 'wp_maybe_auto_update';
		$r                = $U::auto_update( null, $item );
		$GLOBALS['doing'] = '';
		return $r;
	};
	$wait = GuardNgin_Schedule::share( 'update', $U::SPREAD );
	same( 'itself: a waiting time that can be tested', true, $wait > HOUR_IN_SECONDS );
	// The Plugins screen.
	$GLOBALS['asked'] = array();
	same( 'itself: the screen says yes and asks nobody', array( true, array() ), array( $U::auto_update( false, $item ), $GLOBALS['asked'] ) );
	same( 'itself: text in place of the link', array( 'Updates itself', 'x' ), array( $U::column( '<a>Disable</a>', GUARDNGIN_BASENAME ), $U::column( 'x', 'a/a.php' ) ) );
	same( 'itself: other plugins are not our business', false, $U::auto_update( false, (object) array( 'plugin' => 'a/a.php' ) ) );
	update_option( GuardNgin_Settings::OPTION, array( 'auto_update' => 0 ) );
	same( 'itself: a 0 of 1.x does not count', true, $U::auto_update( false, $item ) );
	$GLOBALS['hooks'] = array();
	Auto_No_Key::init();
	add_filter( 'auto_update_plugin', static function () {
		return false;
	}, 99, 2 );
	same( 'itself: another plugin cannot switch it off', true, apply_filters( 'auto_update_plugin', null, $item ) );

	// The waiting time.
	same( 'itself: a new release waits', false, $ask( $file( time(), 0 ) ) );
	same( 'itself: its time has come', true, $ask( $file( time() - $wait - 5, 0 ) ) );
	same( 'itself: not a minute before', false, $ask( $file( time() - $wait + 60, 0 ) ) );
	same( 'itself: urgent', true, $ask( $file( time(), 1 ) ) );
	$ask( $file( time(), 0 ) );
	same( 'itself: the file is asked for once', array( false, array() ), array( $ask( $file( time(), 0 ), false ), $GLOBALS['asked'] ) );
	// Nothing, or nothing that is signed: from the first look on.
	foreach ( array( 'missing' => null, 'nonsense' => 'hello', 'another version' => $file( time(), 1, '9.0.5' ), 'the signature of a zip' => $file( time(), 1, '', "guardngin release\n9.1.0\nx" ), 'changed after signing' => preg_replace( '~\n0\n~', "\n1\n", $file( time(), 0 ) ) ) as $name => $info ) {
		same( "itself: $name: not urgent", false, $ask( $info ) );
		$GLOBALS['options'][ $U::OFFER ]['seen'] = time() - $wait - 5;
		same( "itself: $name: but not never", true, $ask( $info, false ) );
	}
	$ask( $file( time() + 9 * DAY_IN_SECONDS, 0 ) );
	$GLOBALS['options'][ $U::OFFER ]['seen'] = time() - $wait - 5;
	same( 'itself: a release from the future does not wait for ever', true, $ask( null, false ) );
	define( 'GUARDNGIN_EARLY', true );
	same( 'itself: the first website at once', true, $ask( null ) );
} );

group( 'the point about itself', static function () {
	$U   = 'Auto_Updates';
	$say = static function ( $offer = array() ) use ( $U ) {
		update_option( $U::OFFER, $offer + array( 'version' => '9.0.0', 'seen' => time(), 'time' => 0, 'urgent' => 0, 'ok' => time() ) );
		$i = $U::point();
		return array( $i['id'], $i['status'], $i['title'], isset( $i['where'] ) ? $i['where'] : '' );
	};
	same( 'point: well', array( 'updates-itself', 'ok', 'GuardNgin ' . GUARDNGIN_VERSION, '' ), $say() );
	$say( array( 'version' => '99.1.0' ) );
	same( 'point: a new version waits', 1, preg_match( '~^Version 99\.1\.0 is installed by itself, from \d~', $U::point()['detail'] ) );
	same( 'point: seven days behind', array( 'updates-itself', 'ask', 'GuardNgin did not update itself', '' ), $say( array( 'version' => '99.1.0', 'seen' => time() - 8 * DAY_IN_SECONDS ) ) );
	same( 'point: no connection', array( 'updates-itself', 'ask', 'GuardNgin cannot look for new versions', 'hosting' ), $say( array( 'ok' => time() - 4 * DAY_IN_SECONDS ) ) );
	$GLOBALS['no_file_mods'] = true;
	same( 'point: no changes of files', array( 'updates-itself', 'ask', 'GuardNgin cannot update itself', 'hosting' ), $say() );
	unset( $GLOBALS['no_file_mods'] );
	$off = static function () {
		return true;
	};
	add_filter( 'automatic_updater_disabled', $off );
	same( 'point: automatic updates are off', 'GuardNgin cannot update itself', $say()[2] );
	remove_filter( 'automatic_updater_disabled', $off );
	update_option( $U::FAILED, array( 'time' => time(), 'version' => '99.1.0', 'why' => 'its signature is wrong' ) );
	same( 'point: refused', 'GuardNgin could not update itself', $say( array( 'version' => '99.1.0' ) )[2] );
	delete_option( $U::FAILED );
	same( 'point: the version after it counts again', 'ok', $say( array( 'version' => '99.2.0' ) )[1] );

	// The answer of GitHub.
	$lib = implode( '', array_map( 'file_get_contents', glob( GUARDNGIN_DIR . 'lib/plugin-update-checker/Puc/v5*/UpdateChecker.php' ) ) );
	same( 'point: the update checker still has the hook that tells it', array( 1, 1 ), array( substr_count( $lib, "getUniqueName('request_update_result')" ), substr_count( $lib, "\$name = 'puc_' . \$baseTag;" ) ) );
	delete_option( $U::OFFER );
	$U::answered( null );
	same( 'point: no answer changes nothing', false, get_option( $U::OFFER ) );
	$U::answered( (object) array( 'version' => '99.1.0', 'download_url' => 'https://github.com/x/guardngin/releases/download/v99.1.0/guardngin-99.1.0.zip' ) );
	$o = get_option( $U::OFFER );
	same( 'point: seen for the first time', array( '99.1.0', true, true ), array( $o['version'], $o['seen'] > time() - 5, $o['ok'] > time() - 5 ) );
	$GLOBALS['options'][ $U::OFFER ]['seen'] = 5;
	$U::answered( (object) array( 'version' => '99.1.0', 'download_url' => 'https://github.com/x/guardngin/releases/download/v99.1.0/guardngin-99.1.0.zip' ) );
	same( 'point: the first time stays', 5, get_option( $U::OFFER )['seen'] );
	// After an update.
	$GLOBALS['options'][ $U::OFFER ]['ok'] = 5;
	$U::upgraded();
	same( 'point: the days without an answer start again', true, get_option( $U::OFFER )['ok'] > 5 );
} );

// Since 6.6 WordPress opens the home page after an automatic update, and puts the version before back.
group( 'WordPress took it back', static function () {
	$U    = 'Auto_Updates';
	$item = (object) array( 'plugin' => GUARDNGIN_BASENAME, 'new_version' => '99.1.0', 'package' => 'https://github.com/x/guardngin/releases/download/v99.1.0/guardngin-99.1.0.zip' );
	$go   = static function ( $home ) use ( $U, $item ) {
		$GLOBALS['hooks'] = array();
		$GLOBALS['cron']  = array();
		$GLOBALS['http']  = array( 'https://www.example.com/' => $home );
		Auto_No_Key::init();
		foreach ( array( $U::FAILED, GuardNgin_Events::OPTION, GuardNgin_Runner::RESULTS, 'guardngin_told' ) as $o ) {
			delete_option( $o );
		}
		update_option( $U::OFFER, array( 'version' => '99.1.0', 'seen' => time() - 3 * DAY_IN_SECONDS, 'time' => 0, 'urgent' => 0, 'ok' => time() ) );
		$U::remember( array( 'plugin' => array( (object) array( 'item' => $item, 'name' => 'GuardNgin', 'result' => new WP_Error( 'plugin_update_fatal_error_rollback_successful', 'fatal' ) ) ) ) );
		$GLOBALS['asked'] = array();
		$early            = array( $U::point()['detail'], count( $GLOBALS['asked'] ), isset( $GLOBALS['cron'][ $U::RESULT ] ) );
		$U::tell();
		$GLOBALS['doing'] = 'wp_maybe_auto_update';
		$again            = $U::auto_update( null, $item );
		$GLOBALS['doing'] = '';
		return array( $early, $U::point(), array_column( GuardNgin_Events::all(), 'title' ), $again );
	};
	list( $early, $point, $titles, $again ) = $go( array( 200, '', 'page' ) );
	same( 'back: at first nothing is asked and nothing is claimed', array( 1, 0, true ), array( preg_match( '~It is not tried again by itself\.$~', $early[0] ), $early[1], $early[2] ) );
	same( 'back: the version is to blame', array( 'ask', 1 ), array( $point['status'], preg_match( '~do not install version 99\.1\.0 by hand~', $point['detail'] ) ) );
	same( 'back: History does not say that it was updated', array( 'WordPress took the new version of GuardNgin back' ), $titles );
	same( 'back: not twice a day again', false, $again );
	$GLOBALS['options'][ $U::FAILED ]['time'] -= 20 * DAY_IN_SECONDS;
	$GLOBALS['doing'] = 'wp_maybe_auto_update';
	same( 'back: also not after two weeks', array( false, 'ask' ), array( $U::auto_update( null, $item ), $U::point()['status'] ) );
	$GLOBALS['doing'] = '';
	foreach ( array( 'no answer' => 'cURL error 7: refused', 'an error' => array( 500, '' ) ) as $n => $home ) {
		$point = $go( $home )[1];
		same( "back: the server gets $n from its own website", array( 0, 1 ), array( preg_match( '~by hand~', $point['detail'] ), preg_match( '~update GuardNgin under Plugins~', $point['detail'] ) ) );
	}
	$GLOBALS['doing'] = 'wp_maybe_auto_update';
	same( 'back: the next version is tried', true, $U::auto_update( null, (object) array( 'plugin' => GUARDNGIN_BASENAME, 'new_version' => '99.2.0', 'package' => 'https://github.com/x/guardngin/releases/download/v99.2.0/guardngin-99.2.0.zip' ) ) );
	$GLOBALS['doing'] = '';
} );

// GitHub gives the releases slowly or not at all, and still answers the question for the tags.
group( 'GitHub answers only half', static function () {
	$U   = 'Auto_Updates';
	$zip = 'https://github.com/x/guardngin/releases/download/v99.1.0/guardngin-99.1.0.zip';
	$old = 'https://api.github.com/repos/x/guardngin/zipball/refs/tags/v99.1.0';
	$GLOBALS['hooks'] = array();
	Auto_No_Key::init();
	foreach ( array( 'Api', 'Reference', 'ReleaseAssetSupport', 'ReleaseFilteringFeature', 'GitHubApi' ) as $file ) {
		require_once GUARDNGIN_DIR . 'lib/plugin-update-checker/Puc/v5p7/Vcs/' . $file . '.php';
	}
	// The real library, as init() and the library itself set it up.
	$ask = static function ( $latest ) use ( $U, $old ) {
		$api  = 'YahnisElsts\\PluginUpdateChecker\\v5p7\\Vcs\\GitHubApi';
		$api  = new $api( $U::REPO_URL );
		$at   = 'https://api.github.com/repos/innovative-hub-malaysia/guardngin';
		$GLOBALS['asked'] = array();
		$GLOBALS['http']  = array(
			$at . '/releases/latest' => $latest,
			$at . '/tags'            => array( 200, '', wp_json_encode( array( array( 'name' => 'v99.1.0', 'zipball_url' => $old ) ) ) ),
			$at . '/branches/main'   => array( 200, '', wp_json_encode( array( 'name' => 'main', 'commit' => array( 'commit' => array( 'author' => array( 'date' => '2026-12-31' ) ) ) ) ) ),
		);
		$api->setSlug( 'guardngin' );
		$api->setStrategyFilterName( 'puc_vcs_update_detection_strategies-guardngin' );
		$api->enableReleaseAssets( $U::ASSET, $api::REQUIRE_RELEASE_ASSETS );
		$r = $api->chooseReference( 'main' );
		return array( $r ? $r->downloadUrl : null, count( $GLOBALS['asked'] ) );
	};
	$release = static function ( $assets ) use ( $old ) {
		return array( 200, '', wp_json_encode( array( 'tag_name' => 'v99.1.0', 'zipball_url' => $old, 'created_at' => '2026-12-31', 'assets' => $assets ) ) );
	};
	same( 'half: a release', array( $zip, 1 ), $ask( $release( array( array( 'name' => 'guardngin-99.1.0.zip', 'browser_download_url' => $zip, 'download_count' => 1 ) ) ) ) );
	same( 'half: no answer about releases is no answer', array( null, 1 ), $ask( 'cURL error 28: timed out' ) );
	same( 'half: an error is no answer', array( null, 1 ), $ask( array( 403, '' ) ) );
	same( 'half: a release without its zip yet', array( null, 1 ), $ask( $release( array() ) ) );
	$lib = file_get_contents( GUARDNGIN_DIR . 'lib/plugin-update-checker/Puc/v5p7/Vcs/PluginUpdateChecker.php' );
	same( 'half: the library still has this filter', 1, substr_count( $lib, "getUniqueName('vcs_update_detection_strategies')" ) );

	// Such an offer comes anyway, for example from before this version.
	foreach ( array( $U::OFFER, $U::FAILED ) as $o ) {
		delete_option( $o );
	}
	$GLOBALS['cron'] = array();
	same( 'half: an offer of the archive is no answer', array( null, false ), array( $U::answered( (object) array( 'version' => '99.1.0', 'download_url' => $old ) ), get_option( $U::OFFER ) ) );
	foreach ( array( $old, 'https://github.com/x/guardngin/releases/download/v99.0.0/guardngin-99.0.0.zip', 'https://example.com/guardngin-99.1.0.zip', $zip . '?x', '' ) as $package ) {
		$GLOBALS['doing'] = 'wp_maybe_auto_update';
		same( "half: the timer does not try $package", array( false, false ), array( $U::auto_update( null, (object) array( 'plugin' => GUARDNGIN_BASENAME, 'new_version' => '99.1.0', 'package' => $package ) ), get_option( $U::OFFER ) ) );
		$GLOBALS['doing'] = '';
	}
	$GLOBALS['asked']        = array();
	$GLOBALS['site_options'] = array( '_site_transient_update_plugins' => (object) array( 'response' => array( GUARDNGIN_BASENAME => (object) array( 'new_version' => '99.1.0', 'package' => $old ) ) ) );
	$r                       = $U::download( false, $old, null, array( 'plugin' => GUARDNGIN_BASENAME ) );
	same( 'half: a click stops, and says to try later', array( 'guardngin_later', 1, array() ), array( $r->get_error_code(), substr_count( $r->get_error_message(), 'Try again later' ), $GLOBALS['asked'] ) );
	$U::remember( array( 'plugin' => array( (object) array( 'item' => (object) array( 'plugin' => GUARDNGIN_BASENAME, 'new_version' => '99.1.0' ), 'name' => 'GuardNgin', 'result' => $r ) ) ) );
	same( 'half: that is no failed update', array( false, array(), 'ok' ), array( get_option( $U::FAILED ), $GLOBALS['cron'], $U::point()['status'] ) );
	// The next try with the real zip is judged again.
	$U::download( false, $zip, null, array( 'plugin' => GUARDNGIN_BASENAME ) );
	$U::remember( array( 'plugin' => array( (object) array( 'item' => (object) array( 'plugin' => GUARDNGIN_BASENAME, 'new_version' => '99.1.0' ), 'name' => 'GuardNgin', 'result' => null ) ) ) );
	same( 'half: a release without a signature is refused', 'its signature is missing', get_option( $U::FAILED )['why'] );
	delete_option( $U::FAILED );
	unset( $GLOBALS['site_options'] );
} );

// The alert email is gone. What it said must be on the dashboard, in full.
group( 'the dashboard says all', static function () {
	$show = static function ( $item ) {
		$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'updates' => array( 'time' => time(), 'seconds' => 1, 'items' => array( $item ) ) );
		return GuardNgin_Admin::card( 'updates' );
	};
	$card = $show( GuardNgin_Tools::item( 'forms-send', 'ask', 'Form without address', 'It goes to office@example.com, page https://www.example.com/contact/' ) );
	same( 'all: address and page', array( 1, 1 ), array( substr_count( $card, 'office@example.com' ), substr_count( $card, 'https://www.example.com/contact/' ) ) );
	$GLOBALS['no_file_mods'] = true;
	$point                   = Auto_Updates::point();
	$card                    = $show( $point );
	unset( $GLOBALS['no_file_mods'] );
	same( 'all: who can solve it is in the data, and no task for a reader who has nothing to do', array( 'hosting', 1, 0, 0 ), array( $point['where'], substr_count( $point['detail'], 'Ask the hosting company to remove that line' ), substr_count( $card, '<dt>Needs</dt>' ), substr_count( $card, 'Ask the hosting' ) ) );
} );

group( 'header', static function () {
	preg_match( '~^ \* Update URI:\s+(\S+)$~m', file_get_contents( GUARDNGIN_DIR . 'guardngin.php' ), $m );
	same( 'header: wordpress.org never offers a plugin with our name', GuardNgin_Updates::REPO_URL, $m[1] );
} );
