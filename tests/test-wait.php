<?php
/**
 * The round of the night waits for a change that has a timer of its own, and takes no PHP from visitors meanwhile. lane quiet-wait.
 * Only a slow chain with one sleeping request keeps the change going. Uses the invented timer of WordPress of test-chain.php.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'chain' ) as $gn_file ) {
	require_once $gn_file;
}

/** Time goes by, also for the round and for the marks of the slow chain. */
function wait_pass( $seconds ) {
	chain_pass( $seconds );
	foreach ( array( GuardNgin_Runner::ROUND => array( 'started', 'on', 'waits' ), GuardNgin_Schedule::CHAIN => array( 'until', 'asked' ) ) as $name => $keys ) {
		foreach ( $keys as $k ) {
			if ( ! empty( $GLOBALS['options'][ $name ][ $k ] ) ) {
				$GLOBALS['options'][ $name ][ $k ] -= $seconds;
			}
		}
	}
	// The turn keeps its value, and only its time runs out.
	$turn = isset( $GLOBALS['wpdb']->rows[ GuardNgin_Lock::TURN ] ) ? $GLOBALS['wpdb']->rows[ GuardNgin_Lock::TURN ] : '';
	if ( $turn ) {
		$C = &$GLOBALS['C'];
		if ( ! isset( $C['turn'] ) || $C['turn'][0] !== $turn ) {
			$C['turn'] = array( $turn, (int) $turn - time() );
		}
		$C['turn'][1] -= $seconds;
		if ( $C['turn'][1] < 0 ) {
			$GLOBALS['wpdb']->rows[ GuardNgin_Lock::TURN ] = '1|over';
		}
	}
	$GLOBALS['C']['token'] = empty( $GLOBALS['C']['token'] ) ? 0 : $GLOBALS['C']['token'] - $seconds;
}

/**
 * A night in which the round has done its checks, and a change is at work.
 *
 * @param array $steps Seconds until the next step, for each step. The last step is the end. kill = PHP is killed in this step, and the timer that
 *                     was planned before the work is left. gone = also that one is lost.
 * @param int   $every A visitor comes past the cache after so many seconds, also while a request sleeps. 0 = nobody comes.
 * @param int   $until So many seconds.
 * @param array $how   slow = the website needs so many seconds for a page. deaf = its calls start nothing. person = is called once a
 *                     request has slept for 8 seconds. works = seconds of one step, otherwise 3.
 * @return array calls = how often the website called itself, looks = of the round, end = when the change ended, over = when the round did, sleep =
 *               the longest sleep of one request, slept = of all, both = requests that slept at the same time, beside =
 *               for so many seconds, age = of the oldest request that slept.
 */
function wait_night( $steps, $every, $until, $how = array() ) {
	$O       = GuardNgin_Standard_Timer::OPEN;
	$P       = GuardNgin_Schedule::PART;
	$C       = &$GLOBALS['C'];
	$is      = array( 'calls' => 0, 'looks' => 0, 'end' => 0, 'over' => 0, 'sleep' => 0, 'slept' => 0, 'both' => 0, 'beside' => 0, 'age' => 0 );
	$C       = array( 'time' => 0, 'calls' => 0, 'requests' => 0, 'longest' => 0, 'jobs' => array() );
	$options = array( 'guardngin_breaks' => array( 'fine' => time() ), $O => array( 'id' => 'toy', 'fix' => 'standard-toy', 'todo' => array( 1 ), 'at' => time(), 'key' => 'k' ) );
	$asleep  = 0;
	$now     = 0;

	GuardNgin_Lock::end_turn();
	$GLOBALS['options'] = $options + array( GuardNgin_Runner::ROUND => array( 'started' => time(), 'on' => time(), 'kind' => 'daily', 'todo' => array(), 'stage' => 'check', 'again' => array(), 'left' => array(), 'goes' => 1 ) );
	empty( $how['slow'] ) || $GLOBALS['options'][ GuardNgin_Pace::OPTION ] = array_fill( 0, 5, $how['slow'] );
	$GLOBALS['cron']        = array( $O => time(), $P => time() );
	$GLOBALS['post_server'] = static function ( $url ) use ( &$C, &$is, $how ) {
		++$is['calls'];
		if ( empty( $how['deaf'] ) ) {
			++$C['calls'];
			$C['token'] = preg_match( '~guardngin=(\d+)$~', $url, $m ) ? (int) $m[1] : 0;
		}
	};
	$request = static function ( $called ) use ( &$C, &$now ) {
		$was  = array( $now, $_GET );
		$now  = 0;
		$_GET = $called && ! empty( $C['token'] ) ? array( 'guardngin' => (string) $C['token'] ) : array();
		chain_request();
		list( $now, $_GET ) = $was;
	};
	GuardNgin_Schedule::$nap = static function ( $seconds ) use ( &$C, &$is, &$asleep, &$now, $every, $request, $how ) {
		++$asleep;
		$is['both'] = max( $is['both'], $asleep );
		for ( $n = 0; $n < (int) round( $seconds ); $n++ ) {
			wait_pass( 1 );
			++$is['slept'];
			$is['beside'] += 1 < $asleep ? 1 : 0;
			8 === $now + 1 && isset( $how['person'] ) && $how['person']();
			$is['sleep'] = max( $is['sleep'], ++$now );
			$is['age']   = max( $is['age'], time() - $_SERVER['REQUEST_TIME'] );
			if ( $every && 0 === $C['time'] % $every && 1 === $asleep ) {
				chain_apart( static function () use ( $request ) {
					$request( false );
				} );
			}
		}
		--$asleep;
	};
	$C['jobs'][ $O ]         = static function () use ( &$steps, &$is, &$C, $O, $how ) {
		if ( ! GuardNgin_Schedule::may( $O ) ) {
			return;
		}
		GuardNgin_Schedule::follow();
		GuardNgin_Schedule::at( $O, time() + 95 );
		wait_pass( isset( $how['works'] ) ? $how['works'] : 3 );
		$next = array_shift( $steps );
		if ( 'kill' === $next || 'gone' === $next ) {
			'gone' === $next && GuardNgin_Schedule::at( $O, 0 );
			$GLOBALS['hooks']['shutdown'] = array();
			return;
		}
		GuardNgin_Schedule::at( $O, null === $next ? 0 : time() + $next );
		if ( null === $next ) {
			delete_option( $O );
			$is['end'] = $C['time'];
		}
		GuardNgin_Schedule::wake();
	};
	$C['jobs'][ $P ]         = static function () use ( &$is ) {
		++$is['looks'];
		GuardNgin_Schedule::part();
	};
	while ( $C['time'] < $until && ! $is['over'] ) {
		if ( $C['calls'] ) {
			--$C['calls'];
			$request( true );
		} elseif ( 0 === $C['time'] || ( $every && 0 === $C['time'] % $every ) ) {
			$request( false ); // A visitor.
			wait_pass( 1 );
		} else {
			wait_pass( 1 );
		}
		if ( ! get_option( GuardNgin_Runner::ROUND ) ) {
			$is['over'] = $C['time'];
		}
	}
	getenv( 'WAIT_SAY' ) && fwrite( STDERR, wp_json_encode( array( 'visitor' => $every ) + $how + $is ) . "\n" );
	return $is;
}

/** Steps of a change that waits 5 and 20 seconds between some of them, as the change of the security plugin does. */
function wait_steps( $times ) {
	return array_merge( ...array_fill( 0, $times, array( 5, 0, 20, 0 ) ) );
}

chain( 'nobody visits the website at night', 3, static function () {
	$wait = GuardNgin_Runner::WAITS;
	$long = array( 300, 300, 300, 300 );

	// The server needs five minutes until it follows, four times.
	$is = wait_night( $long, 0, 3000 );
	same( 'slow chain, 20 minutes: the change comes to its end, and the round right after it', array( true, true ), array( $is['end'] >= 1200 && $is['end'] < 1300, $is['over'] && $is['over'] <= $is['end'] + 10 ) );
	same( 'slow chain, 20 minutes: some calls, not hundreds', array( true, true ), array( $is['calls'] >= 20 && $is['calls'] <= 85, $is['looks'] <= 85 ) );
	same( 'slow chain, 20 minutes: no request sleeps longer than 15 seconds, and one at a time', array( true, 1 ), array( $is['sleep'] <= 15, $is['both'] ) );

	$is = wait_night( wait_steps( 12 ), 0, 3000 );
	same( 'slow chain, short waits: it ends, and not much later than with a visitor at every moment', array( true, true ), array( $is['end'] && $is['end'] < 700, $is['over'] && $is['over'] <= $is['end'] + 10 ) );
	same( 'slow chain, short waits: not two calls for each step', array( true, true, 1 ), array( $is['calls'] <= 80, $is['sleep'] <= 15, $is['both'] ) );

	// A step that works for 20 seconds, and sleeps after it: the server must not end that request.
	$is = wait_night( wait_steps( 6 ), 0, 3000, array( 'works' => 20 ) );
	same( 'slow chain, long steps: no request is older than 25 seconds, and it ends', array( true, true ), array( $is['age'] <= 26, $is['over'] && $is['over'] <= $is['end'] + 10 ) );

	// Many short steps without a wait call at once, as before.
	$is = wait_night( array_fill( 0, 200, 0 ), 0, 3000 );
	same( 'slow chain, 200 steps: one call for each step, and for the end', array( true, true, true ), array( $is['calls'] >= 200 && $is['calls'] <= 204, $is['looks'] <= $is['end'] / 30 + 3, $is['sleep'] <= 2 ) );

	// The change never ends, and nobody comes.
	$is = wait_night( array_fill( 0, 100, 300 ), 0, 2 * $wait );
	same( 'slow chain, never: after half an hour the round goes on without it', array( 0, true ), array( $is['end'] * ( $is['end'] < $is['over'] ), $is['over'] >= $wait && $is['over'] <= $wait + 2 * MINUTE_IN_SECONDS ) );
	same( 'slow chain, never: the calls stay few', true, $is['calls'] <= 130 );
	// Also when the next step would come after that time.
	$is = wait_night( array( 290, 300, 300, 300, 300, 250, 900 ), 0, 2 * $wait );
	same( 'slow chain, never: nobody sleeps past that time', true, $is['over'] >= $wait && $is['over'] <= $wait + 10 );

	// Its timer is lost in a step that was killed: only somebody who comes can start it again.
	$is = wait_night( array( 0, 'gone' ), 30, 2 * $wait );
	same( 'slow chain, lost: after half an hour the round goes on without it', array( 0, true ), array( $is['end'], $is['over'] >= $wait && $is['over'] <= $wait + 2 * MINUTE_IN_SECONDS ) );

	// PHP is killed in a step. The next visitor starts the chain again, and the timer from before the work goes on with the change.
	$is = wait_night( array( 0, 'kill', 5, 20 ), 40, 3000 );
	same( 'slow chain, killed: the change and the round come to their end', array( true, true ), array( $is['end'] >= 95 && $is['end'] < 250, $is['over'] && $is['over'] <= $is['end'] + 10 ) );
} );

chain( 'visitors come while a request sleeps', 3, static function () {
	foreach ( array( 3, 7, 60 ) as $every ) {
		foreach ( array( 'long' => array( 300, 300, 300, 300 ), 'short' => wait_steps( 12 ) ) as $name => $steps ) {
			$is = wait_night( $steps, $every, 3000 );
			same( "slow chain, a visitor every $every seconds, $name waits: it ends, never two sleep for it, and few calls", array( true, true, true, true ), array( $is['end'] && $is['end'] < 1300, $is['over'] && $is['over'] <= $is['end'] + 10, $is['both'] <= 2 && ( 'short' === $name || $is['beside'] <= 4 ) /* only the breath of one that goes on at once */, $is['calls'] <= 85 ) );
		}
	}
} );

chain( 'another request goes on with the change', 3, static function () {
	$is = wait_night( array( 300 ), 0, 20, array( 'person' => array( 'GuardNgin_Lock', 'end_turn' ) ) );
	same( 'slow chain: the one that sleeps leaves in some seconds, and does not call', array( true, 0 ), array( $is['slept'] <= 12, $is['calls'] ) );
} );

chain( 'a slow website waits for a change', 3, static function () {
	$is = wait_night( array( 300, 300, 300, 300 ), 0, 3000, array( 'slow' => 8 ) );
	same( 'slow website, 20 minutes: the change and the round come to their end', array( true, true ), array( $is['end'] >= 1200 && $is['end'] < 1400, $is['over'] && $is['over'] <= $is['end'] + 10 ) );
	same( 'slow website: no request sleeps longer than 15 seconds', array( true, 1, true ), array( $is['sleep'] <= GuardNgin_Schedule::GAP, $is['both'], $is['calls'] <= 100 ) );
	$is = wait_night( wait_steps( 12 ), 0, 3000, array( 'slow' => 8 ) );
	same( 'slow website, short waits: a step comes every half minute, not sooner', array( true, true, true ), array( $is['end'] >= 24 * 30, $is['end'] < 24 * 30 + 300, $is['sleep'] <= GuardNgin_Schedule::GAP ) );
	$is = wait_night( array_fill( 0, 100, 300 ), 0, 2 * GuardNgin_Runner::WAITS, array( 'slow' => 8 ) );
	same( 'slow website, never: half an hour', true, $is['over'] >= GuardNgin_Runner::WAITS && $is['over'] <= GuardNgin_Runner::WAITS + 2 * MINUTE_IN_SECONDS );
} );

chain( 'a website that cannot call itself', 3, static function () {
	$is = wait_night( array( 300, 300, 300, 300 ), 60, 3000, array( 'deaf' => true ) );
	same( 'deaf: after two calls nobody sleeps for it any more', array( true, true ), array( $is['slept'] <= 2 * GuardNgin_Schedule::GAP + 4, $is['calls'] <= 3 ) );
	same( 'deaf: the visitors bring the change and the round to their end', array( true, true ), array( $is['end'] >= 1200 && $is['end'] < 1600, $is['over'] && $is['over'] <= $is['end'] + 120 ) );
	// A day later it is tried again, and one answer is enough.
	$chain = get_option( GuardNgin_Schedule::CHAIN );
	same( 'deaf: it is written down', array( 1, true ), array( $chain['missed'], $chain['asked'] > 0 ) );
} );

chain( 'a person while the round waits', 3, static function () {
	$did = null;
	wait_night( array( 300 ), 0, 20, array( 'person' => static function () use ( &$did ) {
		if ( $did ) {
			return;
		}
		$next = $GLOBALS['cron'][ GuardNgin_Schedule::PART ];
		$lock = GuardNgin_Lock::take();
		GuardNgin_Job::clock();
		$did = array( (bool) $lock, GuardNgin_Runner::slice( 'errors:timer' ), $GLOBALS['cron'][ GuardNgin_Schedule::PART ] === $next );
		GuardNgin_Job::clock( null );
		GuardNgin_Lock::give( $lock );
	} ) );
	same( 'a person: "Check now" begins at once while a request sleeps, and does not touch the round', array( true, true, true ), $did );
	$GLOBALS['options'][ GuardNgin_Runner::ROUND ]['waits']   = time() - 25 * MINUTE_IN_SECONDS;
	$GLOBALS['options'][ GuardNgin_Runner::ROUND ]['on']      = time() - 25 * MINUTE_IN_SECONDS;
	$GLOBALS['options'][ GuardNgin_Runner::ROUND ]['started'] = time() - 26 * MINUTE_IN_SECONDS;
	same( 'a person: a round that may wait does not stand still', '', GuardNgin_Schedule::halted() );
} );

group( 'wait: the command line asks without the checks', static function () {
	$m    = new ReflectionMethod( 'GuardNgin_Schedule', 'halted' );
	$code = implode( '', array_slice( file( $m->getFileName() ), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1 ) );
	same( 'wait: that word needs no class of the checks', array( array( 'GuardNgin_Lock' ), 1800 ), array( array_values( array_unique( preg_match_all( '~\bGuardNgin_\w+~', $code, $found ) ? $found[0] : array() ) ), GuardNgin_Runner::WAITS ) );
} );

// The clean-up and the updates of the night do not call themselves while they wait.
chain( 'others that wait for a change', 3, static function () {
	$K = GuardNgin_Clean_Timer::HOOK;
	wait_night( array( 300 ), 0, 20 );
	$GLOBALS['C']['calls']      = 0;
	$GLOBALS['C']['jobs'][ $K ] = array( 'GuardNgin_Clean_Timer', 'work' );
	update_option( GuardNgin_Clean_Timer::AT, array( 'key' => 'x', 'step' => 'copy', 'n' => 0, 'part' => 0, 'tries' => 0, 'time' => time() ) );
	$GLOBALS['cron'][ $K ] = time();
	chain_request();
	same( 'others: the clean-up comes again in two minutes, without a call', array( 0, true ), array( $GLOBALS['C']['calls'], $GLOBALS['cron'][ $K ] >= time() + 100 ) );
	GuardNgin_Way_Home::load();
	same( 'others: an update comes again in five minutes', 5 * MINUTE_IN_SECONDS, GuardNgin_Update_Night::work() );
} );
