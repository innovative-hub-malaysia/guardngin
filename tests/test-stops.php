<?php
/**
 * What kills the round again and again is left out for some time, and everything else goes on. lane round-dies.
 *
 * @package GuardNgin
 */

if ( defined( 'STOPS_CHILD' ) ) {
	// One request of the timer in a PHP of its own, see the last group.
	$GLOBALS['hooks']   = array();
	$GLOBALS['options'] = unserialize( file_get_contents( STOPS_CHILD . '/options' ) );
	$keep               = static function () {
		file_put_contents( STOPS_CHILD . '/options', serialize( $GLOBALS['options'] ) );
	};
	add_filter( 'pre_update_option_guardngin_fix_log', static function ( $v ) use ( $keep ) {
		if ( 'default-role' !== end( $v )['fix'] ) {
			return $v;
		}
		if ( 'kill' === file_get_contents( STOPS_CHILD . '/how' ) ) {
			$keep();
			posix_kill( getmypid(), 9 );
		}
		register_shutdown_function( $keep ); // After the one of GuardNgin_Stops.
		ini_set( 'memory_limit', (string) ( memory_get_usage( true ) + 4 * MB_IN_BYTES ) );
		return str_repeat( 'x', 64 * MB_IN_BYTES );
	} );
	GuardNgin_Job::clock();
	$over = GuardNgin_Runner::work();
	$keep();
	file_put_contents( STOPS_CHILD . '/end', $over ? 'over' : 'more' );
	exit;
}

require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';

/** Three repairs that ask no website. The role of the website is wrong, and there is nothing to do for the others. */
function stops_site() {
	request();
	$GLOBALS['options'] = array(
		'default_role'      => 'administrator',
		'guardngin_results' => array( 'errors' => array( 'time' => time(), 'items' => array() ) ),
		'guardngin_history' => array( array( 'time' => time() - HOUR_IN_SECONDS, 'kind' => 'daily', 'problems' => array(), 'log' => '' ) ),
	);
	$GLOBALS['cron']    = array();
	$GLOBALS['hooks']   = array();
	stops_round();
}

/** The checks of a round are over, and its repairs come now. */
function stops_round( $todo = array() ) {
	$items = array();
	foreach ( array( 'default-role', 'innodb', 'hsts-end' ) as $fix ) {
		$items[] = array( 'id' => "x-$fix", 'status' => 'fix', 'fix' => $fix, 'title' => 'x', 'detail' => 'x', 'step' => 'x' );
	}
	$all = get_option( 'guardngin_results', array() );
	update_option( 'guardngin_results', array( 'security' => array( 'time' => time(), 'items' => $items ) ) + $all );
	update_option( GuardNgin_Runner::ROUND, array( 'started' => time(), 'on' => time(), 'kind' => 'daily', 'todo' => $todo, 'stage' => 'check', 'again' => array(), 'left' => array(), 'goes' => 1 ) );
	$GLOBALS['options']['guardngin_fix_off'] = array();
}

/** PHP stops in this place, and the next request begins. */
function stops_dies( $place, $said = '' ) {
	GuardNgin_Stops::begin();
	GuardNgin_Stops::at( $place );
	if ( $said ) {
		$GLOBALS['options'][ GuardNgin_Stops::OPTION ]['said'] = $said;
	}
	foreach ( array( 'on' => false, 'at' => '' ) as $name => $v ) {
		$p = new ReflectionProperty( 'GuardNgin_Stops', $name );
		PHP_VERSION_ID < 80100 && $p->setAccessible( true );
		$p->setValue( null, $v );
	}
	GuardNgin_Stops::begin();
	GuardNgin_Stops::end();
}

/** So many hours go by. */
function stops_hours( $hours ) {
	foreach ( $GLOBALS['options'][ GuardNgin_Stops::OPTION ]['all'] as $place => $e ) {
		$GLOBALS['options'][ GuardNgin_Stops::OPTION ]['all'][ $place ]['until'] -= $hours * HOUR_IN_SECONDS;
	}
}

/** Hours until this place has its next try. */
function stops_left( $place ) {
	$until = GuardNgin_Stops::out( $place );
	return $until ? (int) round( ( $until - time() ) / HOUR_IN_SECONDS ) : 0;
}

/** Requests of the timer until the round is over. Gives how many, or 99. */
function stops_work() {
	for ( $n = 1; $n < 30; $n++ ) {
		GuardNgin_Job::clock();
		if ( GuardNgin_Runner::work() ) {
			GuardNgin_Job::clock( null );
			return $n;
		}
	}
	return 99;
}

/** The point for our team, as it is on the page. */
function stops_point() {
	$r = GuardNgin_Runner::results();
	foreach ( isset( $r['errors'] ) ? $r['errors']['items'] : array() as $i ) {
		if ( 'errors-stopped' === $i['id'] ) {
			return $i;
		}
	}
	return array();
}

/** An error comes each time when GuardNgin writes the line of this repair. That is before the place where a repair catches its errors. */
function stops_breaks_in( $fix ) {
	add_filter( 'pre_update_option_guardngin_fix_log', static function ( $v ) use ( $fix ) {
		$last = end( $v );
		if ( $last && $fix === $last['fix'] ) {
			throw new Error( 'Call to undefined function gone() of anna@example.com in ' . ABSPATH . 'wp-content/plugins/x/x.php' );
		}
		return $v;
	} );
}

group( 'stops: a repair that stops PHP each time', static function () {
	$S = 'GuardNgin_Stops';
	stops_site();
	stops_breaks_in( 'default-role' );
	$n = stops_work();
	same( 'three requests stop, then the round goes on to its end', array( 4, false ), array( $n, get_option( GuardNgin_Runner::ROUND ) ) );
	same( 'the other repairs ran', array( 'innodb', 'hsts-end' ), array_column( GuardNgin_Fixes::log(), 'fix' ) );
	same( 'this one is left out for a day, and a little less, so that the next night has it', 20, stops_left( 'fix:default-role' ) );
	same( 'the first time: a line in History, and no point', array( 1, array() ), array( count( array_filter( GuardNgin_Events::all(), static function ( $e ) {
		return 'errors-stopped' === $e['id'];
	} ) ), stops_point() ) );
	stops_round();
	$i = GuardNgin_Runner::results()['security']['items'][0];
	same( 'the page: it waits, and says until when', array( true, true, 1 ), array( ! empty( $i['held'] ), ! empty( $i['rests'] ), preg_match( '~^PHP stopped again and again in this repair, so GuardNgin leaves it out until \d+ \w+ \d{4} and then tries it again\.~', $i['detail'] ) ) );
	same( 'the page: no other repair says that', false, ! empty( GuardNgin_Runner::results()['security']['items'][1]['held'] ) );
	same( 'the next round in this day does not stop once', array( 1, 20 ), array( stops_work(), stops_left( 'fix:default-role' ) ) );

	stops_hours( 21 );
	stops_round();
	same( 'the next night it has three tries again, then it rests for a week', array( 4, 7 * 24 - 4 ), array( stops_work(), stops_left( 'fix:default-role' ) ) );
	$p = stops_point();
	same( 'now our team has a calm point', array( 'info', 'team' ), array( $p['status'], GuardNgin_Tools::who( $p ) ) );
	same( 'it says which repair, and the first line of the error', array( true, true, true ), array(
		false !== strpos( $p['detail'], 'The repair "' . GuardNgin_Fixes::all()['default-role']['title'] . '": PHP stopped 6 times' ),
		false !== strpos( $p['detail'], 'Call to undefined function gone()' ),
		false !== strpos( $p['detail'], 'in tests/test-stops.php, line ' ),
	) );
	same( 'no folder of the server, and no data of a person', array( false, false, false ), array( strpos( $p['detail'], ABSPATH ), strpos( $p['detail'], GUARDNGIN_DIR ), strpos( $p['detail'], 'anna' ) ) );
	same( 'the check of every day keeps the point', array( 'errors-stopped' ), array_column( $S::points(), 'id' ) );

	stops_hours( 7 * 24 );
	$GLOBALS['hooks'] = array();
	stops_round();
	same( 'after the week it comes again, and now it works', array( 1, 'subscriber' ), array( stops_work(), get_option( 'default_role' ) ) );
	same( 'nothing is left of it', array( false, array() ), array( get_option( $S::OPTION ), $S::points() ) );
} );

group( 'stops: how long a place is left out', static function () {
	$died = Closure::bind( static function ( $place ) {
		GuardNgin_Stops::died( $place, '' );
	}, null, 'GuardNgin_Stops' );
	$said = static function () {
		foreach ( GuardNgin_Events::all() as $e ) { // The newest is the first.
			if ( 'errors-stopped' === $e['id'] ) {
				return preg_match( '~for a (day|week)\.~', $e['title'], $m ) ? $m[1] : $e['title'];
			}
		}
		return '';
	};
	$day  = array( 20, 'day' );
	foreach ( array( 'goes' => array( $day, array( 164, 'week' ), array( 164, 'week' ) ), 'end' => array( $day, $day, $day ), 'repairs' => array( $day, $day, $day ) ) as $place => $want ) {
		stops_site();
		$is = array();
		for ( $n = 0; $n < 9; $n++ ) {
			$died( $place );
			if ( 2 === $n % 3 ) {
				$is[] = array( stops_left( $place ), $said() );
			}
		}
		same( "$place: after the first, the second and the third time", $want, $is );
	}
	// A row that somebody else wrote.
	$GLOBALS['options'][ GuardNgin_Stops::OPTION ]['all']['repairs']['until'] = time() + WEEK_IN_SECONDS + 60;
	same( 'longer than a week: it is not left out', 0, GuardNgin_Stops::out( 'repairs' ) );
	$GLOBALS['options'][ GuardNgin_Stops::OPTION ]['all']['repairs']['until'] = PHP_INT_MAX;
	same( 'for ever: neither', 0, GuardNgin_Stops::out( 'repairs' ) );
	delete_option( GuardNgin_Stops::OPTION );
} );

group( 'stops: another version, and a click', static function () {
	$S = 'GuardNgin_Stops';
	stops_site();
	foreach ( range( 1, 2 ) as $n ) {
		stops_dies( 'fix:default-role' );
	}
	same( 'two stops leave nothing out', 0, stops_left( 'fix:default-role' ) );
	stops_dies( 'fix:default-role' );
	same( 'three do', 20, stops_left( 'fix:default-role' ) );
	$GLOBALS['options'][ $S::OPTION ]['version'] = '8.9.9';
	same( 'after an update the counts begin at 0', array( 0, array(), '' ), array( stops_left( 'fix:default-role' ), $S::points(), $S::why( 'default-role' ) ) );
	stops_dies( 'fix:default-role' );
	same( 'and one stop is only one', array( 1, 1 ), array( get_option( $S::OPTION )['all']['fix:default-role']['n'], get_option( $S::OPTION )['all']['fix:default-role']['sum'] ) );
	$GLOBALS['options'][ $S::OPTION ] = array( 'version' => '8.9.9', 'at' => 'fix:default-role', 'said' => '', 'all' => array() );
	$S::guard( 'memory', '__return_true', false );
	$S::end();
	same( 'a stop of the version before does not count', false, get_option( $S::OPTION ) );

	foreach ( range( 1, 3 ) as $n ) {
		stops_dies( 'fix:default-role' );
	}
	same( 'a person can press the button all the same, and then it is over', array( true, false ), array( GuardNgin_Fixes::apply( 'default-role', 'somebody' )['ok'], get_option( $S::OPTION ) ) );
	foreach ( array( 'fix:default-role', 'repairs' ) as $place ) {
		foreach ( range( 1, 3 ) as $n ) {
			stops_dies( $place );
		}
	}
	$S::again( 'fix:default-role' );
	same( 'a click gives the tries back, also for a change over several requests', array( 0, 0 ), array( stops_left( 'fix:default-role' ), stops_left( 'repairs' ) ) );
	foreach ( range( 1, 3 ) as $n ) {
		stops_dies( 'fix:default-role' );
	}
	same( 'and it is not forgotten that it was left out before', 164, stops_left( 'fix:default-role' ) );
} );

group( 'stops: outside of a repair', static function () {
	$S = 'GuardNgin_Stops';
	stops_site();
	foreach ( range( 1, 3 ) as $n ) {
		stops_dies( 'repairs', 'Allowed memory size of 41943040 bytes exhausted' );
	}
	same( 'the round comes to its end without the repairs', array( 1, false, array() ), array( stops_work(), get_option( GuardNgin_Runner::ROUND ), GuardNgin_Fixes::log() ) );
	stops_round();
	same( 'every repair says that it waits', array( true, true, true ), array_column( GuardNgin_Runner::results()['security']['items'], 'rests' ) );
	same( 'and why', 1, preg_match( '~^PHP stopped again and again when GuardNgin began its repairs, so they wait until ~', GuardNgin_Runner::results()['security']['items'][1]['detail'] ) );
	stops_hours( 21 );
	stops_round();
	same( 'the next night they come', array( 1, 3 ), array( stops_work(), count( GuardNgin_Fixes::log() ) ) );

	// A change over several requests, whose next request stops each time.
	foreach ( array( false, true ) as $busy ) {
		stops_site();
		update_option( GuardNgin_Steps::OPTION, array( 'fix' => 'hide-php', 'sum' => '', 'last' => GuardNgin_Htaccess::now(), 'steps' => array(), 'open' => $busy ? GuardNgin_Steps::NOTE : '', 'busy' => $busy ) );
		same( 'control: it goes on', 'hide-php', GuardNgin_Steps::going() );
		foreach ( range( 1, 3 ) as $n ) {
			stops_dies( 'fix:hide-php' );
		}
		same( 'a change in steps is given up, and the round goes on', array( 1, '', array( 'default-role', 'innodb', 'hsts-end' ) ), array( stops_work(), GuardNgin_Steps::going(), array_values( array_diff( array_column( GuardNgin_Fixes::log(), 'fix' ), array( 'hide-php' ) ) ) ) );
	}

	// A part of the check that stops outside of its steps.
	stops_site();
	stops_round( array( 'errors:timer' ) );
	foreach ( range( 1, 3 ) as $n ) {
		stops_dies( 'check:errors:timer' );
	}
	same( 'a check: it is left out, and the repairs still come', array( 1, 3, array( 'errors:timer' ) ), array( stops_work(), count( GuardNgin_Fixes::log() ), (array) ( end( $GLOBALS['options']['guardngin_history'] )['left'] ?? array( 'errors:timer' ) ) ) );
	// A step has a count of its own: each time another one.
	stops_site();
	foreach ( array( 1, 2, 1, 2 ) as $k => $tries ) {
		$job        = GuardNgin_Job::load( 'errors:timer' );
		$job->step  = (int) ( $k / 2 );
		$job->tries = $tries;
		$job->save( 'errors:timer' );
		stops_dies( 'check:errors:timer' );
	}
	same( 'a check that gets on step by step is not left out', 0, stops_left( 'check:errors:timer' ) );

	stops_site();
	$did = 0;
	$do  = static function () use ( &$did ) {
		++$did;
		throw new Error( 'x' );
	};
	foreach ( range( 1, 5 ) as $n ) {
		$is = $S::guard( 'memory', $do, 'else' );
		$S::end();
	}
	same( 'the look before the round: three times, then the round goes on without it', array( 3, 'else' ), array( $did, $is ) );
} );

group( 'stops: nothing stands still and says that GuardNgin is on it', static function () {
	$S = 'GuardNgin_Stops';
	stops_site();
	same( 'the last round ended an hour ago', '', $S::rests() );
	$GLOBALS['options']['guardngin_history'][0]['time'] = time() - 30 * HOUR_IN_SECONDS;
	same( 'a round has just begun', '', $S::rests() );
	$GLOBALS['options'][ GuardNgin_Runner::ROUND ]['started'] = time() - 4 * HOUR_IN_SECONDS;
	same( 'the last one is over a day old, and this one does not end', 1, preg_match( '~^The check of the night has not come to its end since \d+ \w+ \d{4}, so this waits\.$~', $S::rests() ) );
	$tag = new ReflectionMethod( 'GuardNgin_Board', 'tag' );
	PHP_VERSION_ID < 80100 && $tag->setAccessible( true );
	$is = static function ( $i ) use ( $tag ) {
		return $tag->invoke( null, $i )[1];
	};
	same( 'the line of a repair', 'GuardNgin waits', $is( GuardNgin_Runner::results()['security']['items'][0] ) );
	delete_option( GuardNgin_Runner::ROUND );
	same( 'also when no round comes at all', true, '' !== $S::rests() );
	$GLOBALS['options']['guardngin_history'][0]['time'] = time() - 25 * HOUR_IN_SECONDS;
	same( 'a round that is an hour late is no reason', array( '', 'GuardNgin is on it' ), array( $S::rests(), $is( GuardNgin_Runner::results()['security']['items'][0] ) ) );
	$GLOBALS['options']['guardngin_history'] = array();
	same( 'a new website', '', $S::rests() );
	$item = array( 'id' => 'x', 'status' => 'info', 'fix' => '', 'title' => 'x', 'detail' => '' );
	same( 'a change of a plugin: for a day', array( 'GuardNgin is on it', 'GuardNgin is on it', 'GuardNgin waits' ), array( $is( $item + array( 'at_work' => true ) ), $is( $item + array( 'at_work' => time() - 3 * HOUR_IN_SECONDS ) ), $is( $item + array( 'at_work' => time() - 25 * HOUR_IN_SECONDS ) ) ) );
} );

group( 'stops: what the page says of the repairs', static function () {
	stops_site();
	$did = new ReflectionMethod( 'GuardNgin_Board', 'did' );
	PHP_VERSION_ID < 80100 && $did->setAccessible( true );
	foreach ( range( 1, 3 ) as $n ) {
		stops_dies( 'fix:default-role' );
	}
	$items = GuardNgin_Runner::results()['security']['items'];
	same( 'one of them rests, and only its line says why', array( true, false ), array( false !== strpos( $did->invoke( null, array( $items[0] ) ), '1 repair rests, and its line says why.' ), strpos( $did->invoke( null, array( $items[1] ) ), 'rest' ) ) );
	foreach ( range( 1, 3 ) as $n ) {
		stops_dies( 'repairs' );
	}
	same( 'all of them', true, false !== strpos( $did->invoke( null, GuardNgin_Runner::results()['security']['items'] ), '3 repairs rest, and their lines say why.' ) );
} );

group( 'stops: the newest backup is asked for once in a request', static function () {
	stops_site();
	$dir = GuardNgin_Tools::updraft_dir();
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	$set = static function ( $time ) use ( $dir ) {
		$b = array();
		foreach ( array( 'db', 'plugins', 'themes', 'uploads', 'others' ) as $part ) {
			file_put_contents( "$dir/stops-$part", 'x' );
			$b[ $part ] = 'db' === $part ? "stops-$part" : array( "stops-$part" );
		}
		$GLOBALS['options']['updraft_backup_history'] = array( $time => $b );
	};
	$is  = static function () {
		return array_keys( GuardNgin_Runner::waiting( array( 'x' => array( 'items' => array( array( 'id' => 'x', 'status' => 'info', 'waits' => array( 'backup' => 0 ) ) ) ) ) ) );
	};
	same( 'there is none', array(), $is() );
	$set( time() - 60 );
	same( 'the list has one now, so it is asked again', array( 'x' ), $is() );
	array_map( 'unlink', glob( "$dir/stops-*" ) );
	same( 'the same list: no file is asked for again', array( 'x' ), $is() );
	$GLOBALS['options']['updraft_backup_history'] = array();
	same( 'another list: asked again', array(), $is() );
} );

// Real requests: each one is a PHP of its own, and the options are all that stays.
group( 'stops: a PHP that is really stopped', static function () {
	$dir = sys_get_temp_dir() . '/guardngin-stops-' . getmypid();
	mkdir( $dir );
	file_put_contents(
		"$dir/child.php",
		'<?php $argv = array( "run.php", "stops" ); ini_set( "display_errors", "0" );
		define( "STOPS_CHILD", ' . var_export( $dir, true ) . ' );
		require ' . var_export( __DIR__ . '/run.php', true ) . ';'
	);
	$run = static function ( $how ) use ( $dir ) {
		stops_site();
		file_put_contents( "$dir/options", serialize( $GLOBALS['options'] ) );
		file_put_contents( "$dir/how", $how );
		for ( $n = 1; $n < 9; $n++ ) {
			file_put_contents( "$dir/end", '' );
			shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( "$dir/child.php" ) . ' 2>&1' );
			if ( 'over' === file_get_contents( "$dir/end" ) ) {
				break;
			}
		}
		$GLOBALS['options'] = unserialize( file_get_contents( "$dir/options" ) );
		$e                  = get_option( GuardNgin_Stops::OPTION )['all']['fix:default-role'];
		return array( $n, stops_left( 'fix:default-role' ), array_column( GuardNgin_Fixes::log(), 'fix' ), (string) preg_replace( '~\d+$~', 'N', $e['error'] ) );
	};
	$rest = array( 'innodb', 'hsts-end' );
	same( 'an error that nobody can catch', array( 4, 20, $rest, 'Allowed memory size of N bytes exhausted, in tests/test-stops.php, line N' ), array_map( static function ( $v ) {
		return is_string( $v ) ? preg_replace( array( '~size of \d+~', '~exhausted.*?, in~' ), array( 'size of N', 'exhausted, in' ), $v ) : $v;
	}, $run( 'memory' ) ) );
	if ( function_exists( 'posix_kill' ) ) {
		same( 'the server stops PHP without a word', array( 4, 20, $rest, '' ), $run( 'kill' ) );
	}
	array_map( 'unlink', glob( "$dir/*" ) );
	rmdir( $dir );
} );
