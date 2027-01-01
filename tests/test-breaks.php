<?php
/**
 * A website that breaks off by itself: repairs wait, and come again. lane 155. Uses the invented website of test-headers.php.
 *
 * @package GuardNgin
 */

function_exists( 'heads' ) || require_once __DIR__ . '/test-headers.php';
function_exists( 'memory_line' ) || require_once __DIR__ . '/test-memory.php';
if ( ! function_exists( 'delete_expired_transients' ) ) { // When this part runs alone.
	function delete_expired_transients() {}
}

/**
 * The kept results: these points, each with its fix.
 *
 * @param array $fixes Fixes, in the order of their points.
 * @param array $more  More results, module => items.
 */
function breaks_points( $fixes, $more = array() ) {
	$items = array();
	foreach ( $fixes as $fix ) {
		$items[] = array( 'id' => "x-$fix", 'status' => 'fix', 'fix' => $fix, 'title' => 'x', 'detail' => 'GuardNgin does this by itself.', 'step' => 'x' );
	}
	$out = array( 'security' => array( 'time' => time(), 'seconds' => 1, 'items' => $items ) );
	foreach ( $more as $module => $list ) {
		$out[ $module ] = array( 'time' => time(), 'seconds' => 1, 'items' => $list );
	}
	update_option( 'guardngin_results', $out );
}

/** The point about the memory. */
function breaks_memory( $status ) {
	return array( 'php' => array( array( 'id' => 'php-memory', 'status' => $status, 'fix' => '', 'title' => 'x', 'detail' => 'x' ) ) );
}

/** One round: fixes until nothing is left. Gives the fixes that ran. */
function breaks_round() {
	$n = count( GuardNgin_Fixes::log() );
	for ( $i = 0; $i < 60 && null !== GuardNgin_Fixes::next(); $i++ ) {
		$GLOBALS['slept'] += 1;
	}
	same( 'round: it has an end', true, $i < 60 );
	// The next one is another round.
	$log = GuardNgin_Fixes::log();
	update_option( 'guardngin_history', array( array( 'time' => time(), 'problems' => array(), 'log' => $log ? end( $log )['key'] : '' ) ) );
	return array_column( array_slice( $log, $n ), 'fix' );
}

/** The website gives an error at the home page when this function says so. Counts the questions for it. */
function breaks_when( $bad ) {
	$GLOBALS['homes']  = 0;
	$GLOBALS['server'] = static function ( $url, $args ) use ( $bad ) {
		if ( '/' === wp_parse_url( $url, PHP_URL_PATH ) ) {
			++$GLOBALS['homes'];
			if ( $bad( $GLOBALS['homes'] ) ) {
				return array( 'code' => 500, 'headers' => array(), 'body' => '' );
			}
		}
		return website( $url, $args );
	};
}

/** So many hours go by for what GuardNgin knows of the website. */
function breaks_hours( $hours ) {
	$o = get_option( 'guardngin_breaks', array() );
	foreach ( array( 'seen', 'fine' ) as $k ) {
		isset( $o[ $k ] ) && $o[ $k ] -= $hours * HOUR_IN_SECONDS;
	}
	foreach ( isset( $o['held'] ) ? $o['held'] : array() as $id => $w ) {
		$o['held'][ $id ] = array( $w[0] - $hours * HOUR_IN_SECONDS, $w[1], $w[2] ? $w[2] - $hours * HOUR_IN_SECONDS : 0, $w[3] - $hours * HOUR_IN_SECONDS );
	}
	update_option( 'guardngin_breaks', $o );
}

/** The first point as the page gets it. */
function breaks_point() {
	return GuardNgin_Runner::results()['security']['items'][0];
}

group( 'breaks: which fixes wait', static function () {
	$wait = array(
		'rocket-bloat', 'known-files', 'visitor-files', 'https-address', 'rocket-lists', 'force-https', 'hide-php', 'hsts', 'close-includes', /* lane log */ 'close-logs', 'old-php-ini', 'webp-rule', 'uploads-no-php',
		'uploads-https', 'cache-no-php', 'aios-keys', 'vault-install', 'copies-close', 'rocket-cdn-off', 'gallery-defer', 'https-files', 'access-help', 'robot-off', 'privacy-page',
		'editor-off', 'public-name', // lane names
		'raise-values', // lane values
		'backup-new', // lane 156: what needs it waits too, and then it would be too old.
		'rocket-combine', 'rocket-sizes', // lane rocket-own
		// join 160: all of them test the website.
		'standard-aios', 'standard-aios-again', 'standard-aios-unlock', 'standard-aios-ended', 'standard-aios-install', 'standard-firewall', 'standard-firewall-again', 'standard-login', 'standard-updraft',
		'standard-updraft-again', 'standard-updraft-number', 'standard-updraft-install', 'standard-rocket', 'standard-rocket-again', 'cache-swap', 'cache-swap-on', 'security-swap',
		'copyright-year', // lane copyright-year
	);
	$auto = array();
	foreach ( GuardNgin_Fixes::all() as $id => $f ) {
		if ( $f['auto'] && '' === GuardNgin_Clean_List::slug( $id ) ) {
			$auto[] = $id;
		}
	}
	// A new automatic fix must be decided: does it test the website, or empty its page cache? Then here. If not: GuardNgin_Breaks::FREE.
	same( 'every automatic fix is in one of the lists', array(), array_values( array_diff( $auto, $wait, GuardNgin_Breaks::FREE, GuardNgin_Breaks::FIRST ) ) );
	same( 'and in only one', array( array(), $wait ), array( array_intersect( $wait, GuardNgin_Breaks::FREE ), array_values( array_filter( $wait, array( 'GuardNgin_Breaks', 'is_held' ) ) ) ) );
	same( 'nothing in the list that does not exist', array(), array_values( array_diff( GuardNgin_Breaks::FREE, $auto ) ) );
	same( 'a clean-up waits too', true, GuardNgin_Breaks::is_held( GuardNgin_Clean_List::FIX . 'x' ) );
	same( 'memory first, the others keep their order', array( 'more-memory', 'hsts', 'hide-php' ), GuardNgin_Breaks::order( array( 'hsts', 'hide-php', 'more-memory', 'hsts' ) ) );
	same( 'memory: never waits, also while the website breaks off', 'more-memory', GuardNgin_Breaks::choose( array( 'hsts', 'more-memory' ) ) );
	$GLOBALS['asked'] = array();
	same( 'memory: in the middle of its test, the others wait without a question', array( '', true, array() ), array( GuardNgin_Breaks::choose( array( 'hsts' ), true ), GuardNgin_Breaks::waits( 'hsts' ), $GLOBALS['asked'] ) );
	same( 'memory: and what does not test the website goes on', 'innodb', GuardNgin_Breaks::choose( array( 'hsts', 'innodb' ), true ) );
} );

site( 'breaks: it breaks off before a fix', static function () {
	breaks_when( static function ( $n ) {
		return 2 === $n;
	} );
	breaks_points( array( 'hide-php', 'expired-transients', 'close-includes' ) );
	same( 'only what does not test the website was done', array( 'expired-transients' ), breaks_round() );
	same( 'two questions for all of them', 2, $GLOBALS['homes'] );
	same( 'nothing was changed', array( ROOT, false ), array( root(), GuardNgin_Includes::is_ours() ) );
	$i = breaks_point();
	same( 'the point waits, and says why', array( 'fix', true, 1 ), array( $i['status'], ! empty( $i['held'] ), preg_match( '~^GuardNgin waits with this, because the website breaks off by itself now and then \(error 500\)\. It does this by itself as soon as~', $i['detail'] ) ) );
	same( 'it did not fail', array( null, null, array() ), array( GuardNgin_Fixes::off( 'hide-php' ), GuardNgin_Fixes::failed( 'hide-php' ), get_option( 'guardngin_fix_off', array() ) ) );
	same( 'the card does not turn in a circle', null, GuardNgin_Fixes::next( 'security' ) );
	GuardNgin_Fixes::count_round();
	GuardNgin_Fixes::count_round();
	same( 'no round counts as late', false, ! empty( breaks_point()['late'] ) );
	// The next night the website answers every time.
	breaks_hours( 24 );
	same( 'the next round does both', array( 'hide-php', 'close-includes' ), array_values( array_diff( breaks_round(), array( 'expired-transients' ) ) ) ); // Nobody checks again here, so that point is still there.
	same( 'they are in', array( true, true, array() ), array( GuardNgin_Headers::here( root() )['php'], GuardNgin_Includes::is_ours(), array_diff_key( get_option( 'guardngin_breaks' ), array( 'fine' => 1, 'seen' => 1, 'code' => 1 ) ) ) );
	GuardNgin_Includes::open();
} );

site( 'breaks: for more than a week', static function () {
	breaks_when( static function () {
		return true;
	} );
	breaks_points( array( 'hide-php' ) );
	for ( $n = 0; $n < 9; $n++ ) {
		breaks_round();
		GuardNgin_Fixes::count_round();
		breaks_hours( 24 );
	}
	breaks_round();
	GuardNgin_Fixes::count_round();
	same( 'then somebody has to look', array( true, 'team' ), array( ! empty( breaks_point()['late'] ), breaks_point()['who'] ) );
	same( 'and nothing was tried', array(), GuardNgin_Fixes::log() );
	// The point was gone for some weeks: it begins anew.
	breaks_hours( 24 * 30 );
	breaks_round();
	same( 'another time', true, GuardNgin_Breaks::waits( 'hide-php' ) );
} );

site( 'breaks: no answer is not "breaks off"', static function () {
	$GLOBALS['W']['dead'] = 'cURL error 7: refused';
	breaks_points( array( 'hide-php' ) );
	same( 'the fix says itself what it needs', array( array( 'hide-php' ), false ), array( breaks_round(), GuardNgin_Breaks::waits( 'hide-php' ) ) );
} );

site( 'breaks: it breaks off in the test of a fix', static function () {
	$seen = false;
	breaks_when( static function () use ( &$seen ) {
		$seen = $seen || GuardNgin_Headers::here( root() )['php'];
		return $seen;
	} );
	breaks_points( array( 'hide-php' ) );
	same( 'tried once', array( 'hide-php' ), breaks_round() );
	$line = GuardNgin_Fixes::log()[0];
	same( 'the change is out, and the line says what was wrong', array( false, ROOT, 1 ), array( $line['ok'], root(), preg_match( '~The website gives an error without this change too, so GuardNgin tries it again later\.$~', $line['message'] ) ) );
	same( 'it is not off for 90 days', array( null, true ), array( GuardNgin_Fixes::off( 'hide-php' ), ! empty( breaks_point()['held'] ) ) );
	// Two good answers can be luck: not again in the same night, and no question for it.
	$seen             = false;
	$GLOBALS['homes'] = 0;
	breaks_hours( 2 );
	same( 'not two times in a night', array( array(), 0 ), array( breaks_round(), $GLOBALS['homes'] ) );
	breaks_hours( 20 );
	same( 'the next night', array( 'hide-php' ), breaks_round() );
	same( 'the second line is not in History', array( true, true ), array( empty( GuardNgin_Fixes::log()[0]['again'] ), ! empty( GuardNgin_Fixes::log()[1]['again'] ) ) );
	breaks_when( static function () {
		return false;
	} );
	breaks_hours( 22 );
	same( 'the third night it works', array( array( 'hide-php' ), true ), array( breaks_round(), GuardNgin_Headers::here( root() )['php'] ) );
} );

site( 'breaks: it breaks off, and it refuses the change too', static function () {
	$seen = false;
	breaks_when( static function () use ( &$seen ) {
		$seen = $seen || GuardNgin_Headers::here( root() )['php'];
		return $seen;
	} );
	$nights = static function ( $n ) use ( &$seen ) {
		$out = array();
		for ( ; $n > 0; $n-- ) {
			$seen = false;
			breaks_points( array( 'hide-php' ) );
			$out[] = count( breaks_round() );
			$seen  = false;
			GuardNgin_Breaks::choose( array() ); // The next round finds out why it failed.
			breaks_hours( 22 );
		}
		return $out;
	};
	same( 'three tries, one in a night, and no other one', array( 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0 ), $nights( 12 ) );
	$off = GuardNgin_Fixes::off( 'hide-php' );
	same( 'off for 90 days', array( 'failed', true, false ), array( $off['why'], abs( $off['until'] - time() - 90 * DAY_IN_SECONDS ) < 100, GuardNgin_Breaks::waits( 'hide-php' ) ) );
	breaks_points( array( 'hide-php' ) );
	same( 'a point for a person, that says why', array( 'ask', false, 1 ), array( breaks_point()['status'], ! empty( breaks_point()['held'] ), preg_match( '~It did not work: .*error~', breaks_point()['detail'] ) ) );
	// More memory: one more try, also when that happens again and again.
	$more = array();
	for ( $n = 0; $n < 4; $n++ ) {
		GuardNgin_Breaks::over();
		$more = array_merge( $more, $nights( 1 ) );
	}
	same( 'the reason of the errors is gone: one more try, and only one', array( 1, 0, 0, 0 ), $more );
} );

site( 'breaks: the change is the reason', static function () {
	$GLOBALS['W']['how'] = 'broken'; // Only with the new lines in the file.
	breaks_points( array( 'hide-php' ) );
	same( 'tried once', array( 'hide-php' ), breaks_round() );
	$off = GuardNgin_Fixes::off( 'hide-php' );
	same( 'off for 90 days, as before', array( 'failed', true, false ), array( $off['why'], abs( $off['until'] - time() - 90 * DAY_IN_SECONDS ) < 100, GuardNgin_Breaks::waits( 'hide-php' ) ) );
	same( 'and the line says nothing else', 0, preg_match( '~without this change~', GuardNgin_Fixes::log()[0]['message'] ) );
	// A person clicks, and the website is the reason this time.
	$GLOBALS['options']['guardngin_fix_off'] = array( 'hide-php' => array( 'why' => 'undone', 'time' => time(), 'message' => '', 'until' => 0 ) );
	GuardNgin_Fixes::apply( 'hide-php' );
	breaks_when( static function () {
		return true;
	} );
	GuardNgin_Fixes::next();
	same( 'what a person took back stays so', 'undone', GuardNgin_Fixes::off( 'hide-php' )['why'] );
} );

site( 'breaks: the log says it', static function () {
	// The website breaks off once, with a full memory, and answers every question after it.
	$bad = true;
	breaks_when( static function () use ( &$bad ) {
		$is  = $bad && GuardNgin_Headers::here( root() )['php'];
		$bad = $bad && ! $is;
		$is && file_put_contents( ABSPATH . 'error_log', memory_line( 1 ) );
		return $is;
	} );
	breaks_points( array( 'hide-php' ), breaks_memory( 'ask' ) );
	breaks_round();
	same( 'full memory in its test: waits', array( null, true, 1 ), array( GuardNgin_Fixes::off( 'hide-php' ), GuardNgin_Breaks::waits( 'hide-php' ), preg_match( '~^GuardNgin waits with this, because the website has too little memory \(error 500\)~', breaks_point()['detail'] ) ) );
	$GLOBALS['homes'] = 0;
	breaks_points( array( 'close-includes' ) );
	breaks_hours( 1 );
	GuardNgin_Breaks::choose( array( 'close-includes' ) );
	same( 'full memory in the last day: four questions', 4, $GLOBALS['homes'] );
	unlink( ABSPATH . 'error_log' );
} );

group( 'breaks: PHP stopped in a fix', static function () {
	$died = static function ( $log, $fix = 'hide-php' ) {
		$GLOBALS['options'] = array();
		update_option( 'guardngin_fix_log', array( array( 'key' => 'k', 'time' => time() - 100, 'fix' => $fix, 'by' => 'automatic', 'ok' => false, 'message' => GuardNgin_Fixes::DIED, 'old' => null, 'new' => null, 'undone' => 0 ) ) );
		$GLOBALS['options']['guardngin_fix_off'] = array( $fix => array( 'why' => 'failed', 'time' => time() - 100, 'message' => GuardNgin_Fixes::DIED, 'until' => 0 ) );
		file_put_contents( ABSPATH . 'error_log', $log );
		GuardNgin_Breaks::choose( array() );
		unlink( ABSPATH . 'error_log' );
		return array( GuardNgin_Breaks::waits( $fix ), (bool) GuardNgin_Fixes::off( $fix ) );
	};
	same( 'the memory was full: it waits', array( true, false ), $died( memory_line( 90 ) ) );
	same( 'full before it: that says nothing', array( false, true ), $died( memory_line( 5000 ) ) );
	same( 'nothing in the log', array( false, true ), $died( '' ) );
	same( 'a fix that does not test the website', array( false, true ), $died( memory_line( 90 ), 'innodb' ) );
} );

site( 'breaks: more memory, and all that waited is tried', static function () {
	$bad = true;
	breaks_when( static function () use ( &$bad ) {
		return $bad;
	} );
	breaks_points( array( 'hide-php', 'close-includes' ), breaks_memory( 'ask' ) );
	same( 'both wait', array(), breaks_round() );
	same( 'because of the memory', 1, preg_match( '~too little memory~', breaks_point()['detail'] ) );
	$bad = false;
	breaks_points( array( 'hide-php', 'close-includes' ), breaks_memory( 'ok' ) );
	same( 'the point about it is gone: both at once, in this round', array( 'hide-php', 'close-includes' ), breaks_round() );
	GuardNgin_Includes::open();
	// The full memory of before does not count any more.
	$GLOBALS['options'] = array();
	file_put_contents( ABSPATH . 'error_log', memory_line( 600 ) );
	GuardNgin_Breaks::over();
	$GLOBALS['homes'] = 0;
	GuardNgin_Breaks::choose( array( 'hide-php' ) );
	same( 'two questions again', 2, $GLOBALS['homes'] );
	unlink( ABSPATH . 'error_log' );
} );

group( 'breaks: what failed before is free again', static function () {
	$was = array(
		'hide-php'     => array( 'failed', 'The website answered with an error after the change. The old file .htaccess came back at once.' ),
		'privacy-page' => array( 'failed', 'The page answers 500.' ),
		'hsts'         => array( 'failed', 'This server does not allow these lines.' ),
		'robot-off'    => array( 'undone', 'The website answered with an error after the change.' ),
		'https-files'  => array( 'person', 'PHP stopped during this fix.' ), // until = 0, see GuardNgin_Fixes::only_a_person().
	);
	$set = static function () use ( $was ) {
		$off = array();
		foreach ( $was as $id => $o ) {
			$off[ $id ] = array( 'why' => 'person' === $o[0] ? 'failed' : $o[0], 'time' => time() - 100, 'message' => $o[1], 'until' => 'failed' === $o[0] ? time() + 80 * DAY_IN_SECONDS : 0 );
		}
		$GLOBALS['options']['guardngin_fix_off'] = $off;
		$GLOBALS['options']['guardngin_rules']   = array( 'php' => array( 'why' => 'server', 'time' => time() - 100 ) );
		update_option( 'guardngin_fix_log', array( array( 'key' => 'k', 'time' => time() - 100, 'fix' => 'uploads-no-php', 'by' => 'automatic', 'ok' => false, 'message' => 'It could not be tested on the website. uploads/.htaccess is as before.', 'old' => null, 'new' => null, 'undone' => 0 ) ) );
	};
	$is = static function () {
		return array( array_keys( get_option( 'guardngin_fix_off' ) ), GuardNgin_Rules::why_not( 'php' ), ! empty( GuardNgin_Fixes::log()[0]['room'] ) );
	};
	$admin = $GLOBALS['stub_admin'];
	$set();
	same( 'only those that broke off', array( array( 'hide-php', 'privacy-page', 'uploads-no-php' ), array( array( 'hsts', 'robot-off', 'https-files' ), '', true ) ), array( GuardNgin_Fixes::free(), $is() ) );
	same( 'a second time there is nothing', array(), GuardNgin_Fixes::free() );
	// The memory itself: its own try is no reason for a round. And what only a person may start again has no line that counts.
	$GLOBALS['options'] = array( 'guardngin_fix_off' => array(
		'more-memory'   => array( 'why' => 'failed', 'time' => time(), 'message' => 'PHP stopped during this fix.', 'until' => time() + DAY_IN_SECONDS, 'first' => time() ),
		'vault-install' => array( 'why' => 'failed', 'time' => time(), 'message' => 'PHP stopped during this fix.', 'until' => 0, 'first' => time() ),
	) );
	$lines = array();
	foreach ( array( 'more-memory', 'vault-install' ) as $id ) {
		$lines[] = array( 'key' => $id, 'time' => time() - 100, 'fix' => $id, 'by' => 'automatic', 'ok' => false, 'message' => 'PHP stopped during this fix.', 'old' => null, 'new' => null, 'undone' => 0 );
	}
	update_option( 'guardngin_fix_log', $lines );
	same( 'not the memory itself, and not what only a person may start', array( array(), array( 'more-memory', 'vault-install' ), $lines ), array( GuardNgin_Fixes::free(), array_keys( get_option( 'guardngin_fix_off' ) ), GuardNgin_Fixes::log() ) );
	same( 'also when the website breaks off without it', array( false, $lines ), array( GuardNgin_Fixes::excuse( 'vault-install' ), GuardNgin_Fixes::log() ) );
	// A rule for uploads, which has only its lines: so often it was excused before.
	$often = static function ( $n, $worked = false ) use ( $is ) {
		$GLOBALS['options']                    = array();
		$GLOBALS['options']['guardngin_rules'] = array( 'php' => array( 'why' => 'server', 'time' => time() - 100 ) );
		$line = array( 'time' => time() - 100, 'fix' => 'uploads-no-php', 'by' => 'automatic', 'ok' => false, 'message' => 'It could not be tested on the website.', 'old' => null, 'new' => null, 'undone' => 0 );
		$log  = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$log[] = array( 'key' => "k$i", 'room' => true ) + $line;
		}
		$worked && $log[] = array( 'key' => 'w', 'ok' => true ) + $line;
		$log[] = array( 'key' => 'z' ) + $line;
		update_option( 'guardngin_fix_log', $log );
		return array( (bool) GuardNgin_Fixes::free(), GuardNgin_Rules::why_not( 'php' ) );
	};
	same( 'a rule: two times excused, one more try', array( true, '' ), $often( 2 ) );
	same( 'a rule: that was it', array( false, 'server' ), $often( 3 ) );
	same( 'a rule: it worked meanwhile, so the count begins anew', array( true, '' ), $often( 3, true ) );
	$set();
	$GLOBALS['cron'] = array();
	GuardNgin_Breaks::over( true );
	same( 'more memory from the timer: a round comes soon', array( array( array( 'hsts', 'robot-off', 'https-files' ), '', true ), true ), array( $is(), wp_next_scheduled( GuardNgin_Schedule::HOOK ) <= time() + 2 * MINUTE_IN_SECONDS ) );
	foreach ( array( '1.5.4' => array( 'hsts', 'robot-off', 'https-files' ), '1.5.5' => array_keys( $was ) ) as $from => $want ) {
		$GLOBALS['options'] = array();
		$set();
		$GLOBALS['options'][ GuardNgin_Schedule::VERSION ] = $from;
		$GLOBALS['options'][ GuardNgin_Pace::OPTION ]      = array(); // lane slow: see below.
		$GLOBALS['stub_admin'] = true;
		GuardNgin_Schedule::upgrade();
		$GLOBALS['stub_admin'] = $admin;
		same( "update from $from", $want, $is()[0] );
	}
	// lane slow: from a version that did not give a slow website enough time. Once, also without another number of the version.
	$GLOBALS['options'] = array();
	$set();
	$GLOBALS['options'][ GuardNgin_Schedule::VERSION ] = '1.5.5';
	$GLOBALS['stub_admin'] = true;
	GuardNgin_Schedule::upgrade();
	$GLOBALS['stub_admin'] = $admin;
	same( 'update from a version without its pace', array( array( 'hsts', 'robot-off', 'https-files' ), array() ), array( $is()[0], get_option( GuardNgin_Pace::OPTION ) ) );
} );

site( 'breaks: after the update, what the server can have refused waits for the night', static function () {
	$zone = isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : 'UTC';
	// Is it night at the website? The zone moves, not the clock.
	$night = static function ( $want ) {
		for ( $h = -11; $h <= 12; $h++ ) {
			$GLOBALS['zone'] = sprintf( '%s%02d:00', $h < 0 ? '-' : '+', abs( $h ) );
			if ( GuardNgin_Schedule::is_night() === $want ) {
				break;
			}
		}
		same( 'the test found the time', $want, GuardNgin_Schedule::is_night() );
	};
	$start = static function ( $more = array(), $log = '' ) use ( $night ) {
		GuardNgin_Includes::open();
		$GLOBALS['options'] = array();
		breaks_when( static function () {
			return false;
		} );
		breaks_points( array( 'close-includes', 'hide-php' ), $more );
		update_option( 'guardngin_fix_off', array( 'close-includes' => array( 'why' => 'failed', 'time' => time() - 100, 'message' => 'With the rule the files of the pages did not open any more, so it was taken out again at once.', 'until' => time() + 80 * DAY_IN_SECONDS ) ) );
		file_put_contents( ABSPATH . 'error_log', $log );
		GuardNgin_Breaks::upgrade();
		unlink( ABSPATH . 'error_log' );
		same( 'free', null, GuardNgin_Fixes::off( 'close-includes' ) );
		$night( false );
	};
	$start();
	$p = breaks_point();
	same( 'the point says that it waits, and why, and not that it is tried soon', array( true, true, 0, null ), array( $p['held'], $p['at_night'], strpos( $p['detail'], 'GuardNgin waits with this until the next night, because it did not work the last time, ' ), GuardNgin_Fixes::failed( 'close-includes' ) ) );
	same( 'the other one says nothing of it', false, isset( GuardNgin_Runner::results()['security']['items'][1]['held'] ) );
	same( 'by day it is left out, and the others are done', array( 'hide-php' ), breaks_round() );
	GuardNgin_Fixes::count_round();
	same( 'and nobody counts that as a round without success', false, isset( get_option( GuardNgin_Fixes::ROUNDS, array() )['x-close-includes'] ) );
	$night( true );
	breaks_points( array( 'close-includes' ) );
	same( 'at night the point does not wait any more', false, isset( breaks_point()['held'] ) );
	same( 'at night it is tried', array( 'close-includes' ), breaks_round() );
	$night( false );
	same( 'that was the one time', false, GuardNgin_Breaks::is_for_night( 'close-includes' ) );
	$start( array(), memory_line( 2 * DAY_IN_SECONDS ) );
	same( 'the log has a full memory: at once', array( 'close-includes', 'hide-php' ), breaks_round() );
	$start( breaks_memory( 'ask' ) );
	same( 'the point about the memory is open: at once', array( 'close-includes', 'hide-php' ), breaks_round() );
	$start();
	$o = get_option( 'guardngin_breaks' );
	$o['night']['close-includes'] -= 8 * DAY_IN_SECONDS;
	update_option( 'guardngin_breaks', $o );
	same( 'a week without a round at night: by day', array( 'close-includes', 'hide-php' ), breaks_round() );
	$start();
	GuardNgin_Breaks::over();
	same( 'the website got more memory: at once', array( 'close-includes', 'hide-php' ), breaks_round() );
	GuardNgin_Includes::open();
	$GLOBALS['zone'] = $zone;
} );
