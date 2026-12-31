<?php
/**
 * Tests of 1.2.0: events, the fixed schedule, automatic fixes and updates that are always on.
 *
 * @package GuardNgin
 */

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
	for ( $i = 0; $i < $E::MAX['info'] + 20; $i++ ) {
		$E::add( 'login', "l$i", 'info', 'Login' );
	}
	$ids = array_column( $E::all( 0, 9999 ), 'id' );
	same( 'events: flood', array( true, true, false, $E::MAX['info'] + 2 ), array( in_array( 'hack', $ids, true ), in_array( 'php-version', $ids, true ), in_array( 'l3', $ids, true ), count( $ids ) ) );

	// Old ones go, also when nothing new comes.
	$GLOBALS['options'][ $E::OPTION ][0]['time'] = time() - ( $E::DAYS + 1 ) * DAY_IN_SECONDS;
	same( 'events: old ones are not shown', false, in_array( 'php-version', array_column( $E::all( 0, 9999 ), 'id' ), true ) );
	$E::add( 'guard', 'x', 'info', 'x' );
	same( 'events: and are deleted', false, in_array( 'php-version', array_column( get_option( $E::OPTION ), 'id' ), true ) );
	$GLOBALS['options'][ $E::OPTION ] = 'broken';
	same( 'events: broken option', array(), $E::all() );
	foreach ( $E::TYPES as $type ) {
		same( "events: words for $type", true, '' !== $E::words( array( 'type' => $type, 'status' => 'info' ) ) );
	}
} );

group( 'events: for the portal', static function () {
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
	same( 'events: urgent ids', array(), array_values( array_diff( $E::URGENT, array_keys( points() ) ) ) );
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
	same( 'table: rows without a step', array(), array_values( array_diff( array_keys( $R::RHYTHM ), $want ) ) );
	same( 'table: two words', array( 'daily', 'weekly' ), array_values( array_unique( array_values( $R::RHYTHM ) ) ) );
	same( 'table: not in it = weekly', array( 'weekly', 'weekly' ), array( $R::rhythm( 'new', 'x' ), $R::rhythm( 'security', 'new' ) ) );
	same( 'table: a daily round', array( 'backup:run', 'updates:compare', 'security:users,settings,loaders,home_page', 'errors:logs,timer', 'maillog:run', 'files:plugin_folders', 'files:uploads' ), $R::parts( 'daily' ) );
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
		same( "timers $schedule: next night, not repeated by WordPress", array( $S::next(), false ), array( wp_next_scheduled( $S::HOOK ), wp_get_schedule( $S::HOOK ) ) );
		same( "timers $schedule: the setting is gone, others stay", array( false, array( 'anna' ), array( 'x-1' ) ), array( isset( get_option( GuardNgin_Settings::OPTION )['schedule'] ), GuardNgin_Settings::get( 'approved_admins' ), GuardNgin_Settings::get( 'ignored' ) ) );
		same( "timers $schedule: the old round is gone", array( false, false ), array( get_option( GuardNgin_Runner::ROUND ), get_option( 'guardngin_alerted' ) ) );
		GuardNgin_Runner::finish( 'weekly' );
		same( "timers $schedule: a known point is no news", array(), GuardNgin_Events::all() );
	}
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
	same( 'timers: words', array( 1, 1 ), array( preg_match( '~every day, everything every week\. Last daily check: 2026-01-01 00:00\. Last weekly check: not yet\.~', $S::words() ), preg_match( '~missing~', $S::words() ) ) );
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
	same( 'rounds: daily', array( 'daily', 7 ), $todo() );
	$R::begin( 'weekly' );
	same( 'rounds: weekly does not wait for a daily one', array( 'weekly', 15 ), $todo() );
	array_shift( $GLOBALS['options'][ $R::ROUND ]['todo'] );
	$R::begin( 'daily' );
	$R::begin( 'weekly' );
	same( 'rounds: a weekly one goes on', array( 'weekly', 14 ), $todo() );

	// A daily round stops after 20 seconds of work, also over several requests.
	$GLOBALS['options'] = array( $R::ROUND => array( 'started' => time(), 'kind' => 'daily', 'used' => $R::DAILY + 1, 'todo' => array( 'rhythm:one' ), 'stage' => 'check', 'again' => array(), 'left' => array() ) );
	GuardNgin_Check_Rhythm::$ran = array();
	same( 'rounds: out of time', array( true, array() ), array( $R::work(), GuardNgin_Check_Rhythm::$ran ) );
	$h = $R::history();
	same( 'rounds: and says what is left', array( 'daily', array( 'rhythm:one' ) ), array( $h[0]['kind'], $h[0]['left'] ) );
	same( 'rounds: the end is remembered', array( true, 0 ), array( GuardNgin_Schedule::last( 'daily' ) > 0, GuardNgin_Schedule::last( 'weekly' ) ) );
	$GLOBALS['options'][ $R::ROUND ] = array( 'started' => time(), 'kind' => 'weekly', 'used' => 999, 'todo' => array( 'rhythm:one' ), 'stage' => 'check', 'again' => array(), 'left' => array() );
	$R::work();
	same( 'rounds: a weekly one has no limit', array( 'one' ), GuardNgin_Check_Rhythm::$ran );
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
	same( 'round: module, but no detail', array( array( 'where' => 'hosting', 'module' => 'security' ), false ), array( GuardNgin_Events::all()[0]['data'], strpos( wp_json_encode( GuardNgin_Events::all() ), 'secret' ) ) );
	same( 'round: known', array(), $news( $http ) );
	same( 'round: nobody is confirmed yet', array( 'problem security-admins todo' ), $news( $http, $adm ) );
	$news( $http );
	GuardNgin_Settings::save( array( 'approved_admins' => array( 'anna' ) ) );
	same( 'round: a stranger', array( 'problem security-admins urgent' ), $news( $http, $adm ) );
	same( 'round: the same stranger', array(), $news( $http, $adm ) );
	same( 'round: one more', array( 'problem security-admins urgent' ), $news( $http, array( 'title' => 'Unknown administrators: 2' ) + $adm ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'security-headers' ) ) );
	same( 'round: ignored is not solved', array( 'solved security-admins info' ), $news( $http ) );
	same( 'round: comes back', array( 'problem security-admins urgent' ), $news( $adm ) );
} );

group( 'own work', static function () {
	$E = 'GuardNgin_Events';
	same( 'own: not at first', array( false, '' ), array( $E::is_own(), $E::own_reason() ) );
	$in = $E::own( static function () use ( $E ) {
		$inner = $E::own( static function () use ( $E ) {
			return array( $E::is_own(), $E::own_reason() );
		}, 'inner' );
		return array( $inner, $E::is_own(), $E::own_reason() );
	}, 'outer' );
	same( 'own: inside, also after an inner call', array( array( true, 'inner' ), true, 'outer' ), $in );
	same( 'own: off afterwards', array( false, '' ), array( $E::is_own(), $E::own_reason() ) );
	$said = '';
	$mid  = null;
	try {
		$E::own( static function () use ( $E, &$mid ) {
			try {
				$E::own( static function () {
					throw new Error( 'inner' );
				}, 'b' );
			} catch ( Error $e ) {
				$mid = $E::own_reason();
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
