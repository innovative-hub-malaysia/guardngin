<?php
/**
 * The website calls itself for the next part of the round and of the old pictures. Nobody visits it here: a page cache
 * answers all visitors.
 *
 * @package GuardNgin
 */

/** Time goes by, for the timers, the marks and this request. */
function chain_pass( $seconds ) {
	$GLOBALS['C']['time']    += $seconds;
	$_SERVER['REQUEST_TIME'] -= $seconds;
	foreach ( $GLOBALS['cron'] as $hook => $t ) {
		$GLOBALS['cron'][ $hook ] = $t - $seconds;
	}
	if ( isset( $GLOBALS['options']['_transient_doing_cron'] ) ) {
		$GLOBALS['options']['_transient_doing_cron'] = sprintf( '%.6F', $GLOBALS['options']['_transient_doing_cron'] - $seconds );
	}
}

/** One request to wp-cron.php, as WordPress does it: not when another one works, and its mark goes before "shutdown". */
function chain_request() {
	$C = &$GLOBALS['C'];
	++$C['requests'];
	$at   = $C['time'];
	$keep = array( $_SERVER['REQUEST_TIME'], isset( $GLOBALS['doing_wp_cron'] ) ? $GLOBALS['doing_wp_cron'] : null, isset( $GLOBALS['hooks']['shutdown'] ) ? $GLOBALS['hooks']['shutdown'] : array() );
	$mark = isset( $GLOBALS['options']['_transient_doing_cron'] ) ? $GLOBALS['options']['_transient_doing_cron'] : 0;
	if ( $mark > microtime( true ) - 60 ) {
		return;
	}
	$_SERVER['REQUEST_TIME']                     = time();
	$GLOBALS['hooks']['shutdown']                = array();
	$GLOBALS['doing_wp_cron']                    = sprintf( '%.6F', microtime( true ) );
	$GLOBALS['options']['_transient_doing_cron'] = $GLOBALS['doing_wp_cron'];
	foreach ( $GLOBALS['cron'] as $hook => $t ) {
		if ( $t <= time() && isset( $C['jobs'][ $hook ] ) ) {
			unset( $GLOBALS['cron'][ $hook ] );
			$C['jobs'][ $hook ]();
		}
	}
	unset( $GLOBALS['options']['_transient_doing_cron'] );
	do_action( 'shutdown' );
	$C['longest'] = max( $C['longest'], $C['time'] - $at );
	list( $_SERVER['REQUEST_TIME'], $GLOBALS['doing_wp_cron'], $GLOBALS['hooks']['shutdown'] ) = $keep;
	$_SERVER['REQUEST_TIME'] -= $C['time'] - $at;
}

/** A breath, in whole seconds. */
function chain_nap( $seconds ) {
	chain_pass( (int) round( $seconds ) );
}

/** The website looks at itself: past every cache, and so that WordPress starts no timer in it. */
function chain_answer( $url ) {
	if ( ! preg_match( '~/wp-admin/admin-ajax\.php\?doing_wp_cron=1&guardngin=\d+$~', $url ) ) {
		same( 'chain: a question of another kind', '', $url );
	}
	$GLOBALS['C']['asked'] = isset( $GLOBALS['C']['asked'] ) ? $GLOBALS['C']['asked'] + 1 : 1;
	return array( 'code' => 400, 'headers' => array(), 'body' => '0' );
}

/** Until the website does not call itself any more. */
function chain_run( $most = 400 ) {
	while ( $GLOBALS['C']['calls'] && $most-- > 0 ) {
		--$GLOBALS['C']['calls'];
		chain_request();
	}
}

/** Another request of this website, in a PHP of its own: it does not have what this one holds. */
function chain_apart( $do ) {
	$p = new ReflectionProperty( 'GuardNgin_Lock', 'pool' );
	PHP_VERSION_ID < 80100 && $p->setAccessible( true );
	$was = $p->getValue();
	$p->setValue( null, null );
	$out = $do();
	GuardNgin_Lock::leave_pool();
	$p->setValue( null, $was );
	return $out;
}

/** It is this hour on the website. */
function chain_hour( $h ) {
	$GLOBALS['zone'] = sprintf( '%+03d:00', ( $h - (int) gmdate( 'G' ) + 36 ) % 24 - 12 );
}

/** A website where these jobs are the parts of GuardNgin. */
function chain( $name, $hour, $run ) {
	$names = array( 'cron', 'options', 'stub_timer', 'post_server', 'zone', 'hooks', 'doing_wp_cron', 'stub_ext_cache', 'server' );
	$keep  = array_intersect_key( $GLOBALS, array_flip( $names ) );
	$was   = $_SERVER;
	group( "chain: $name", static function () use ( $hour, $run ) {
		$_SERVER['REQUEST_TIME'] = time();
		$GLOBALS['cron']         = array();
		$GLOBALS['options']      = array();
		$GLOBALS['hooks']        = array();
		$GLOBALS['stub_timer']   = true;
		$GLOBALS['C']            = array( 'time' => 0, 'calls' => 0, 'requests' => 0, 'longest' => 0, 'jobs' => array() );
		$GLOBALS['server']       = 'chain_answer';
		$GLOBALS['post_server']  = static function ( $url, $args ) {
			if ( ! strpos( $url, '/wp-cron.php' ) || false !== $args['blocking'] ) {
				same( 'chain: a call of another kind', '', $url );
			}
			++$GLOBALS['C']['calls'];
		};
		chain_hour( $hour );
		GuardNgin_Schedule::$nap = 'chain_nap';
		$run();
		GuardNgin_Lock::leave_pool();
	} );
	GuardNgin_Schedule::$nap = null;
	foreach ( $names as $k ) {
		unset( $GLOBALS[ $k ] );
	}
	foreach ( $keep as $k => $v ) {
		$GLOBALS[ $k ] = $v;
	}
	$_SERVER = $was;
}

/** A job with so many parts, each takes so long, with a pause after it. Notes when each part began. */
function chain_job( $hook, $parts, $takes, $pause, &$began ) {
	$began                         = array();
	$GLOBALS['C']['jobs'][ $hook ] = static function () use ( $hook, $parts, $takes, $pause, &$began ) {
		if ( ! GuardNgin_Schedule::may( $hook ) ) {
			return;
		}
		GuardNgin_Schedule::follow();
		$began[] = $GLOBALS['C']['time'];
		chain_pass( $takes );
		if ( count( $began ) < $parts ) {
			wp_schedule_single_event( time() + $pause, $hook );
		}
	};
	$GLOBALS['cron']               = array( $hook => time() );
	$GLOBALS['C']['requests']      = 0;
	$GLOBALS['C']['longest']       = 0;
}

/** Shortest and longest pause between two parts. */
function chain_pauses( $began, $takes ) {
	$out = array();
	for ( $n = 1; $n < count( $began ); $n++ ) {
		$out[] = $began[ $n ] - $began[ $n - 1 ] - $takes;
	}
	return $out ? array( min( $out ), max( $out ) ) : array( -1, -1 );
}

foreach ( array( 3 => 'at night', 13 => 'by day' ) as $hour => $when ) {
	chain( "the round, $when", $hour, static function () use ( $when ) {
		$S = 'GuardNgin_Schedule';
		chain_job( $S::PART, 12, 9, $S::BREATH, $began );
		chain_request(); // The only visitor who came past the cache.
		chain_run();
		same( "chain, round $when: every part, one after the other", array( 12, array( $S::BREATH, $S::BREATH ) ), array( count( $began ), chain_pauses( $began, 9 ) ) );
		same( "chain, round $when: one request for each part, and then it ends", array( 12, 0, array() ), array( $GLOBALS['C']['requests'], $GLOBALS['C']['calls'], $GLOBALS['cron'] ) );
	} );
}

chain( 'the old pictures', 3, static function () {
	$P = 'GuardNgin_Pictures';
	foreach ( array( 3, 12, 20 ) as $takes ) {
		$GLOBALS['C']['asked'] = 0;
		chain_job( $P::NIGHT, 30, $takes, 2, $began );
		chain_request();
		chain_run();
		same( "chain, pictures of $takes seconds: every part, with a breath", array( 30, array( 2, 2 ) ), array( count( $began ), chain_pauses( $began, $takes ) ) );
		same( "chain, pictures of $takes seconds: no request waits longer than 2 seconds, and it ends", array( $takes + 2, 0, array() ), array( $GLOBALS['C']['longest'], $GLOBALS['C']['calls'], $GLOBALS['cron'] ) );
		same( "chain, pictures of $takes seconds: a look at the website before each call", 29, $GLOBALS['C']['asked'] );
	}
} );

chain( 'a part that comes later', 3, static function () {
	$S = 'GuardNgin_Schedule';
	foreach ( array( 8, 60, 600, 20 * HOUR_IN_SECONDS ) as $later ) {
		$GLOBALS['C']['asked'] = 0;
		chain_job( $S::PART, 1, 5, 0, $began );
		$GLOBALS['cron'][ $S::HOOK ] = time() + $later;
		chain_request();
		same( "chain, in $later seconds: nobody waits, asks or calls, and it stays planned", array( 1, 5, 0, 0, $later - 5 ), array( count( $began ), $GLOBALS['C']['longest'], $GLOBALS['C']['asked'], $GLOBALS['C']['calls'], $GLOBALS['cron'][ $S::HOOK ] - time() ) );
		same( "chain, in $later seconds: another website may work now", false, GuardNgin_Lock::pooled() );
	}
} );

chain( 'a visitor comes in the breath', 3, static function () {
	$P = 'GuardNgin_Pictures';
	chain_job( $P::NIGHT, 10, 4, 2, $began );
	GuardNgin_Schedule::$nap = static function ( $seconds ) {
		chain_request(); // Nothing is due for this one.
		chain_nap( $seconds );
	};
	chain_request();
	chain_run();
	same( 'chain, visitors: all parts, one after the other', array( 10, array( 2, 2 ) ), array( count( $began ), chain_pauses( $began, 4 ) ) );
	same( 'chain, visitors: it ends', array( 0, array() ), array( $GLOBALS['C']['calls'], $GLOBALS['cron'] ) );
} );

// The part is due while the request before it still breathes, and WordPress starts it for a visitor.
foreach ( array( 'Pictures::NIGHT', 'Schedule::PART' ) as $which ) {
	chain( "a visitor starts the part in the breath, $which", 3, static function () use ( $which ) {
		$S    = 'GuardNgin_Schedule';
		$L    = 'GuardNgin_Lock';
		$hook = constant( "GuardNgin_$which" );
		chain_job( $hook, 10, 4, 0, $began );
		$S::$nap = static function ( $seconds ) {
			chain_apart( 'chain_request' );
			chain_nap( $seconds );
		};
		chain_request();
		chain_run();
		same( "own: $which: all parts, one after the other", array( 10, array( 2, 2 ) ), array( count( $began ), chain_pauses( $began, 4 ) ) );
		same( "own: $which: this website is not another one, and it ends", array( 0, 0, array() ), array( get_option( $S::CHAIN )['since'], $GLOBALS['C']['calls'], $GLOBALS['cron'] ) );
		// The one that breathes leaves, because it sees the request of the visitor at work. Then that one goes on.
		$GLOBALS['hooks']['shutdown'] = array();
		$S::$nap                      = 'chain_nap';
		$L::pool();
		$GLOBALS['cron'] = array( $hook => time() );
		$is              = array( chain_apart( static function () use ( $S, $hook ) {
			return $S::may( $hook );
		} ), $GLOBALS['cron'][ $hook ] <= time() + $S::BREATH );
		$L::leave_pool();
		do_action( 'shutdown' );
		same( "own: $which: one of the two goes on", array( false, true, 1 ), array( $is[0], $is[1], $GLOBALS['C']['calls'] ) );
	} );
}

// On one server only one website works.
chain( 'other websites', 3, static function () {
	$S    = 'GuardNgin_Schedule';
	$L    = 'GuardNgin_Lock';
	$N    = 'GuardNgin_Pictures';
	$dir  = $L::$folder;
	$file = "$dir/guardngin-" . ( function_exists( 'posix_geteuid' ) ? posix_geteuid() : getmyuid() ) . '.lock';
	same( 'pool: this website has it, and only once', array( true, true, true ), array( $L::pool(), $L::pool(), $L::pooled() ) );
	same( 'pool: one file, and it names nobody', array( array( basename( $file ) ), 1 ), array( array_values( array_diff( scandir( $dir ), array( '.', '..' ) ) ), preg_match( '~^0+\|[0-9a-f]{20}$~', file_get_contents( $file ) ) ) );
	$L::leave_pool( 20 );
	$mine = file_get_contents( $file );
	same( 'pool: kept for the next part, without a name', 1, preg_match( '~^\d+\|[0-9a-f]{20}$~', $mine ) );
	same( 'pool: the next part gets it', true, $L::pool() );
	$L::leave_pool();
	$other = static function ( $seconds ) use ( $file ) {
		file_put_contents( $file, ( time() + $seconds ) . '|' . str_repeat( 'a', 20 ) );
	};
	$is = array();
	foreach ( array( 15, -1, 3000 ) as $seconds ) {
		$other( $seconds );
		$is[] = $L::pool();
		$L::leave_pool();
	}
	same( 'pool: the next part of another website comes at once; one that did not come; nonsense', array( false, true, true ), $is );
	// Another account of the server can lock a file that it can read, for as long as it wants.
	$rights = static function () use ( $file ) {
		clearstatcache();
		return is_file( $file ) ? substr( decoct( fileperms( $file ) ), -3 ) : '';
	};
	$L::leave_pool();
	unlink( $file );
	$was = umask( 0 );
	$is  = array( $L::pool(), $rights(), umask() );
	umask( $was );
	$L::leave_pool();
	same( 'pool: from the first moment only this user can read the file', array( true, '600', 0 ), $is );
	foreach ( array( 0644, 0640, 0666, 0604 ) as $mode ) {
		chmod( $file, $mode );
		$f = fopen( $file, 'r' );
		flock( $f, LOCK_EX );
		$is = array( $L::pool(), $rights() );
		$L::leave_pool();
		same( 'pool: a file with rights ' . decoct( $mode ) . ' is not used, whoever holds it', array( true, '600' ), $is );
		fclose( $f );
	}
	// After a call the next part has it, and no other website comes in between. After the last part it is free.
	unlink( $file );
	chain_job( $S::PART, 2, 5, 2, $began );
	chain_request();
	same( 'pool: a call keeps it for the next part', array( 1, false, 1 ), array( $GLOBALS['C']['calls'], $L::pooled(), preg_match( '~^\\d+\\|[0-9a-f]{20}$~', file_get_contents( $file ) ) ) );
	chain_run();
	same( 'pool: free after the last part', array( 2, '' ), array( count( $began ), file_get_contents( $file ) ) );
	// Another website works.
	$f = fopen( $file, 'c+' );
	flock( $f, LOCK_EX );
	chain_job( $S::PART, 3, 5, 2, $began );
	chain_request();
	$at = $GLOBALS['cron'][ $S::PART ] - time();
	same( 'other: this one does nothing, holds nothing and comes again in 2 to 5 minutes', array( 0, 0, 0, true ), array( count( $began ), $GLOBALS['C']['longest'], $GLOBALS['C']['calls'], $at >= 119 && $at <= 300 ) );
	$note = $GLOBALS['options'][ $S::CHAIN ];
	same( 'other: since when', true, abs( $note['since'] - time() ) < 3 );
	$GLOBALS['options'][ $S::CHAIN ]['since'] = time() - 3500;
	same( 'other: for one hour', array( false, false, false ), array( $S::may( $S::HOOK ), $S::may( $S::PART ), $S::may( $N::NIGHT ) ) );
	$GLOBALS['options'][ $S::CHAIN ]['since'] = time() - 3700;
	same( 'other: then the checks go on, the old pictures wait', array( true, true, true, false ), array( $S::may( $S::HOOK ), $S::may( $S::PART ), $S::may( $N::HOOK ), $S::may( $N::NIGHT ) ) );
	// The old pictures: one night in the end, and the team can read it.
	$news = static function () {
		return array_column( GuardNgin_Events::all(), 'id' );
	};
	$night = static function ( $since, $alone = 0 ) use ( $S, $N, $news ) {
		$GLOBALS['options'][ $S::CHAIN ]['since'] = time() - $since;
		$GLOBALS['options'][ $S::CHAIN ]['alone'] = $alone ? time() - $alone : 0;
		return array( $S::may( $N::NIGHT ), $S::may( $N::NIGHT ), count( $news() ) );
	};
	same( 'other, old pictures: they wait for 24 hours', array( false, false, 0 ), $night( DAY_IN_SECONDS - 100 ) );
	same( 'other, old pictures: then they go on, with one line in History', array( true, true, 1 ), $night( DAY_IN_SECONDS + 100 ) );
	same( 'other, old pictures: the same night', array( true, true, 1 ), $night( DAY_IN_SECONDS + 100, 6 * HOUR_IN_SECONDS ) );
	same( 'other, old pictures: the next night, one more line', array( true, true, 2 ), $night( 2 * DAY_IN_SECONDS, 23 * HOUR_IN_SECONDS ) );
	$S::may( $S::PART );
	same( 'other, old pictures: calm, and only they write it', array( array( 'old-pictures', 'old-pictures' ), array( 'info', 'info' ) ), array( $news(), array_column( GuardNgin_Events::all(), 'status' ) ) );
	$GLOBALS['cron'] = array( $S::PART => time() );
	chain_request();
	same( 'other: one part for each visitor, without a call', array( 1, 0, true ), array( count( $began ), $GLOBALS['C']['calls'], isset( $GLOBALS['cron'][ $S::PART ] ) ) );
	$GLOBALS['options'][ $S::CHAIN ]['since'] = time();
	$GLOBALS['options'][ GuardNgin_Steps::OPTION ] = array( 'fix' => 'x', 'sum' => 'x', 'steps' => array(), 'open' => '', 'last' => GuardNgin_Htaccess::now() );
	same( 'other: a change in the middle of its test does not wait', array( 'x', true, false ), array( GuardNgin_Steps::going(), $S::may( $S::PART ), $S::may( $S::PART ) && GuardNgin_Lock::pooled() ) );
	unset( $GLOBALS['options'][ GuardNgin_Steps::OPTION ] );
	// lane memory: the last part of this change ended 25 minutes ago, and since then the website waits on purpose.
	$round = isset( $GLOBALS['options']['guardngin_round'] ) ? $GLOBALS['options']['guardngin_round'] : null;
	$GLOBALS['options']['guardngin_round']    = array( 'started' => time() - 3600, 'on' => time() - 1500, 'kind' => 'daily', 'todo' => array( 'php' ) );
	$GLOBALS['options'][ $S::CHAIN ]['since'] = time() - 3000;
	same( 'other: it waits after a change, and nobody says that it stands still', array( false, '' ), array( $S::may( $S::PART ), $S::halted() ) );
	$GLOBALS['options']['guardngin_round'] = $round;
	if ( null === $round ) {
		unset( $GLOBALS['options']['guardngin_round'] );
	}
	flock( $f, LOCK_UN );
	fclose( $f );
	same( 'other: ready, and the note is gone', array( true, 0 ), array( $S::may( $S::PART ), get_option( $S::CHAIN )['since'] ) );
	$L::leave_pool();
	// GuardNgin is deleted: the file goes, but not while another website needs it.
	$f = fopen( $file, 'c+' );
	flock( $f, LOCK_EX );
	$L::remove();
	$is = array( $rights() );
	fclose( $f );
	$other( 15 );
	$L::remove();
	$is[] = $rights();
	$other( -1 );
	$L::remove();
	$is[] = $rights();
	$L::remove();
	$is[] = $rights();
	$is[] = $L::pool();
	$L::remove();
	$is[] = $rights();
	same( 'pool, deleted: another website works; its next part comes; free; no file; this website has it', array( '600', '600', '', '', true, '' ), $is );
	// Where it cannot be made: the work goes on as before, without calls.
	symlink( "$dir/target", $file );
	$is = array( $L::pool(), file_exists( "$dir/target" ) );
	unlink( $file );
	file_put_contents( "$dir/target", 'x' );
	link( "$dir/target", $file );
	$is[] = $L::pool();
	$is[] = file_get_contents( "$dir/target" );
	unlink( $file );
	unlink( "$dir/target" );
	$L::$folder = "$dir/none";
	$is[]       = $L::pool();
	same( 'pool: a link, a second name of a file, no folder', array( null, false, null, 'x', null ), $is );
	chain_job( $S::PART, 3, 5, 2, $began );
	chain_request();
	same( 'pool, not possible: one part, and the next one waits for a visitor', array( 1, 0, 5, true ), array( count( $began ), $GLOBALS['C']['calls'], $GLOBALS['C']['longest'], isset( $GLOBALS['cron'][ $S::PART ] ) ) );
	$L::$folder = $dir;
} );

// The website is slower than usual, or does not answer.
chain( 'a slow website', 3, static function () {
	$S   = 'GuardNgin_Schedule';
	$one = static function ( $usual, $answer ) use ( $S ) {
		$GLOBALS['options'] = array( $S::CHAIN => array( 'usual' => $usual ) );
		$GLOBALS['server']  = $answer;
		$GLOBALS['C']['calls'] = 0;
		chain_job( $S::PART, 3, 5, 2, $began );
		chain_request();
		return array( count( $began ), $GLOBALS['C']['calls'], $GLOBALS['cron'][ $S::PART ] - time() );
	};
	$slow = static function ( $url ) {
		usleep( 1100000 );
		return chain_answer( $url );
	};
	$down = static function () {
		return array( 'code' => 503, 'headers' => array(), 'body' => '' );
	};
	same( 'slow: three times slower than usual: it ends, and goes on after a minute', array( 1, 0, 60 ), $one( 0.05, $slow ) ); // lane slow
	same( 'slow: also for the other websites', false, GuardNgin_Lock::pooled() );
	same( 'slow: what is usual moves slowly, and it is not a good answer', array( true, 0 ), array( $S::took() > 1 && abs( get_option( $S::CHAIN )['usual'] - 0.8 * 0.05 - 0.2 * $S::took() ) < 0.001, get_option( $S::CHAIN )['good'] ) );
	$usual = 1;
	do {
		$is    = $one( $usual, $slow );
		$long  = $S::took() > 3 * $usual; // This computer was busy, and it was slow for such a website too.
		$usual = $S::took();
	} while ( $long );
	same( 'slow: a website that always is', array( 1, 1 ), array_slice( $is, 0, 2 ) );
	same( 'slow: no answer', array( 1, 0, 60 ), $one( 0.05, $down ) );
	// lane slow: each rest is longer than the one before, and after a good answer it begins again.
	$rests = array();
	foreach ( array( $down, $down, $down, $down, $down, 'chain_answer', $down ) as $answer ) {
		$GLOBALS['server'] = $answer;
		chain_job( $S::PART, 3, 5, 2, $began );
		'chain_answer' === $answer ? $S::feels( true ) : chain_request();
		$rests[] = 'chain_answer' === $answer ? 0 : $GLOBALS['cron'][ $S::PART ] - time();
	}
	same( 'slow: the rests become longer', array( 120, 300, 600, 600, 600, 0, 60 ), $rests );
	same( 'slow: it never answers itself, so the visitors go on', array( 1, 0, 2 ), $one( 0, $down ) );
	// lane slow: an answer that needs 7 seconds is an answer, also the first time.
	$wait = 0;
	$late = static function ( $url, $args ) use ( &$wait ) {
		$wait = $args['timeout'];
		return 7 > $wait ? new WP_Error( 'x', 'cURL error 28: Operation timed out' ) : chain_answer( $url );
	};
	same( 'slow: the first answer may take as long as a page', array( array( 1, 1 ), true ), array( array_slice( $one( 0, $late ), 0, 2 ), $wait >= 12 ) );
	same( 'slow: and not for ever', array( array( 1, 1 ), 15 ), array( array_slice( $one( 7, $late ), 0, 2 ), (int) $wait ) );
	// lane gentle: a part that has asked pages knows how they answer. Then nobody asks once more at its end, and the website rests first.
	$part = static function ( ...$answers ) use ( $S, &$began ) {
		$GLOBALS['options'] = array( $S::CHAIN => array( 'usual' => 0.05 ) );
		$GLOBALS['server']  = 'chain_answer';
		chain_job( $S::PART, 2, 5, 2, $began );
		$job                             = $GLOBALS['C']['jobs'][ $S::PART ];
		$GLOBALS['C']['jobs'][ $S::PART ] = static function () use ( $job, $answers ) {
			GuardNgin_Pace::settle();
			$job();
			foreach ( $answers as $cut ) {
				GuardNgin_Pace::saw( 4, array( 'code' => $cut ? 0 : 200, 'slow' => $cut ? 4 : 0, 'body' => $cut ? '' : '<html></html>' ) );
				GuardNgin_Pace::answered( 4, $cut );
			}
		};
		$GLOBALS['C']['asked'] = 0;
		$GLOBALS['C']['calls'] = 0;
		$GLOBALS['C']['time']  = 0;
		chain_request();
		$out = array( $GLOBALS['C']['asked'], $GLOBALS['C']['calls'], $GLOBALS['C']['time'] - 5, isset( $GLOBALS['cron'][ $S::PART ] ) ? $GLOBALS['cron'][ $S::PART ] - time() : null );
		GuardNgin_Pace::settle();
		return $out;
	};
	same( 'gentle: no page was asked: one question, and a breath of 2 seconds', array( 1, 1, 2, 0 ), $part() );
	same( 'gentle: a page of 4 seconds was asked: no question, a breath of 3, and the next request looks whether the rest is over', array( 0, 1, 3, -1 ), $part( false ) );
	same( 'gentle: a page gave no answer: no question, no call, and a minute', array( 0, 0, 0, 60 ), $part( true ) );
	// A part begins with the rest that the one before has left, and nothing else comes first.
	$rest = static function ( $cut ) use ( $S ) {
		$GLOBALS['options'] = array();
		GuardNgin_Pace::settle();
		GuardNgin_Pace::answered( 2, $cut );
		$from = $GLOBALS['slept'];
		GuardNgin_Job::$from = GuardNgin_Rules::now();
		$GLOBALS['cron']     = array( $S::PART => time() );
		$S::part();
		GuardNgin_Job::$from = null;
		return round( $GLOBALS['slept'] - $from, 1 );
	};
	same( 'gentle: a part begins with the rest', array( 2.0, 2.0 ), array( $rest( false ), $rest( true ) ) );
	$GLOBALS['hooks']['shutdown'] = array();
	// A longer one holds no place: the request notes when the part may begin, and calls the next one after 3 seconds.
	foreach ( array( false, true ) as $cut ) {
		$GLOBALS['options'] = array();
		GuardNgin_Pace::settle();
		GuardNgin_Pace::answered( 12, $cut );
		$GLOBALS['C']                 = array( 'asked' => 0, 'calls' => 0, 'time' => 0 ) + $GLOBALS['C'];
		$from                         = $GLOBALS['slept'];
		GuardNgin_Job::$from          = GuardNgin_Rules::now();
		$GLOBALS['hooks']['shutdown'] = array();
		$GLOBALS['cron']              = array( $S::PART => time() );
		$S::part();
		$at = $GLOBALS['cron'][ $S::PART ] - time();
		do_action( 'shutdown' );
		GuardNgin_Job::$from          = null;
		$GLOBALS['hooks']['shutdown'] = array();
		same( 'gentle: a long rest holds no place' . ( $cut ? ', after no answer' : '' ), array( 0.0, 12, 0, 1, 3, true ), array( $GLOBALS['slept'] - $from, $at, $GLOBALS['C']['asked'], $GLOBALS['C']['calls'], $GLOBALS['C']['time'], $GLOBALS['cron'][ $S::PART ] <= time() ) );
	}
	GuardNgin_Pace::answered( 0, false );
	// A good answer counts for some seconds, but not before a call.
	$GLOBALS['server']     = 'chain_answer';
	$GLOBALS['options']    = array();
	$GLOBALS['C']['asked'] = 0;
	same( 'slow: asked once, and again before a call', array( '', '', 1, '', 2 ), array( $S::feels(), $S::feels(), $GLOBALS['C']['asked'], $S::feels( true ), $GLOBALS['C']['asked'] ) );
} );

chain( 'the lock of WordPress', 3, static function () {
	$S    = 'GuardNgin_Schedule';
	$lock = '_transient_doing_cron';
	$last = static function ( $mark ) use ( $S, $lock ) {
		$GLOBALS['C']['calls']       = 0;
		$GLOBALS['C']['time']        = 0;
		$GLOBALS['hooks']            = array();
		$GLOBALS['cron']             = array( $S::PART => time() );
		$_SERVER['REQUEST_TIME']     = time();
		$GLOBALS['options'][ $lock ] = $mark;
		$S::may( $S::PART );
		$S::follow();
		do_action( 'shutdown' );
		return array( $GLOBALS['C']['calls'], $GLOBALS['C']['time'] );
	};
	$GLOBALS['doing_wp_cron'] = '1.5';
	same( 'chain, lock: another request works: no call, and nobody waits', array( 0, 0 ), $last( sprintf( '%.6F', microtime( true ) - 40 ) ) );
	same( 'chain, lock: the part stays planned', true, isset( $GLOBALS['cron'][ $S::PART ] ) );
	same( 'chain, lock: an old mark does not count', array( 1, 2 ), $last( sprintf( '%.6F', microtime( true ) - 61 ) ) );
	$GLOBALS['doing_wp_cron'] = sprintf( '%.6F', microtime( true ) );
	same( 'chain, lock: the own mark of a job that died goes', array( array( 1, 2 ), false ), array( $last( $GLOBALS['doing_wp_cron'] ), isset( $GLOBALS['options'][ $lock ] ) ) );
	// Another request did the part in the breath, and the next one is a day away.
	$GLOBALS['doing_wp_cron'] = '1.5';
	GuardNgin_Schedule::$nap  = static function ( $seconds ) use ( $S ) {
		chain_nap( $seconds );
		$GLOBALS['cron'] = array( $S::HOOK => time() + DAY_IN_SECONDS );
	};
	same( 'chain, lock: the other one has done it all', array( 0, 2 ), $last( 0 ) );
	// The mark can also stand in the memory of the server.
	GuardNgin_Schedule::$nap   = 'chain_nap';
	$GLOBALS['stub_ext_cache'] = true;
	$had                       = isset( $GLOBALS['cache'] ) ? $GLOBALS['cache'] : null;
	$GLOBALS['cache']          = array( 'doing_cron' => sprintf( '%.6F', microtime( true ) ) );
	same( 'chain, lock in the memory of the server', array( 0, 0 ), $last( 0 ) );
	$GLOBALS['cache'] = $had;
	if ( null === $had ) {
		unset( $GLOBALS['cache'] );
	}
} );

foreach ( array( 3, 13 ) as $hour ) {
	chain( "an update of GuardNgin at $hour o'clock", $hour, static function () {
		$S                  = 'GuardNgin_Schedule';
		$GLOBALS['options'] = array( $S::VERSION => '1.4.0', 'guardngin_results' => array( 'php' => array( 'time' => time(), 'items' => array() ) ), 'guardngin_round' => array( 'started' => time(), 'kind' => 'daily', 'todo' => array() ) );
		$n                  = 0;
		$GLOBALS['C']['jobs'][ $S::HOOK ] = static function () use ( &$n ) {
			++$n;
		};
		$S::upgrade();
		$at = wp_next_scheduled( $S::HOOK ) - time();
		same( 'chain, update: a new round in one to three minutes', array( false, true ), array( get_option( 'guardngin_round' ), $at >= 59 && $at <= 180 ) );
		do_action( 'shutdown' );
		chain_run();
		same( 'chain, update: nobody waits for it, a visitor or the timer of the server starts it', array( 0, 0 ), array( $n, $GLOBALS['C']['time'] ) );
	} );
}

chain( 'it ends by itself', 3, static function () {
	$S = 'GuardNgin_Schedule';
	$n = 0;
	$GLOBALS['C']['jobs'][ $S::PART ] = static function () use ( $S, &$n ) {
		$S::may( $S::PART );
		$S::follow();
		++$n;
		wp_schedule_single_event( time(), $S::PART ); // A part that never ends.
	};
	update_option( $S::CHAIN, array( 'day' => gmdate( 'Y-m-d' ), 'calls' => $S::CALLS - 5 ) );
	$GLOBALS['cron'] = array( $S::PART => time() );
	chain_request();
	chain_run();
	same( 'chain, limit of a day', array( 6, 0, $S::CALLS ), array( $n, $GLOBALS['C']['calls'], get_option( $S::CHAIN )['calls'] ) );
	update_option( $S::CHAIN, array( 'day' => '2020-01-01', 'calls' => $S::CALLS ) );
	chain_request();
	same( 'chain, the next day it begins again', 1, $GLOBALS['C']['calls'] );
	$GLOBALS['options'][ $S::CHAIN ] = 'broken';
	chain_request();
	same( 'chain, a broken note is made new', true, is_array( get_option( $S::CHAIN ) ) );
	// The website does not reach itself.
	$GLOBALS['C']['calls']  = 0;
	$GLOBALS['post_server'] = static function () {
		return new WP_Error( 'x', 'cURL error 28' );
	};
	$n = 0;
	chain_request();
	chain_run();
	same( 'chain, no answer: one part, and the next one waits for a visitor as before', array( 1, true ), array( $n, isset( $GLOBALS['cron'][ $S::PART ] ) ) );
} );

chain( 'who may call', 3, static function () {
	$S                     = 'GuardNgin_Schedule';
	$GLOBALS['cron']       = array( $S::PART => time() );
	$GLOBALS['stub_timer'] = false;
	$S::follow();
	same( 'chain, a request of a visitor: never', false, has_action( 'shutdown' ) );
	// With a constant, or without a function: in a PHP of its own. Calls, seconds, did it note a call?
	if ( ! function_exists( 'popen' ) ) {
		return;
	}
	// Each of them really waits for a breath, so they all start together, and then each one is read.
	$start = static function ( $names, $next, $off = '' ) {
		return popen( 'GN_CHAIN=' . escapeshellarg( "$names," ) . ' GN_NEXT=' . (int) $next . ' ' . escapeshellarg( PHP_BINARY ) . ' -d disable_functions=' . escapeshellarg( $off ) . ' ' . escapeshellarg( __DIR__ . '/run.php' ) . ' chain 2>/dev/null', 'r' );
	};
	$was = umask( 0022 ); // For the one that may not change it.
	$all = array();
	foreach ( array( array( '', 2 ), array( 'ALTERNATE_WP_CRON', 0 ), array( 'GUARDNGIN_READONLY', 0 ), array( 'WP_CLI', 0 ), array( '', 0, 'usleep' ), array( '', 40, 'usleep' ), array( '', 0, 'flock' ), array( '', 0, 'umask' ), array( 'DISABLE_WP_CRON', 0 ) ) as $how ) {
		$all[ implode( '|', $how ) ] = $start( ...$how );
	}
	umask( $was );
	$in = static function ( ...$how ) use ( $all ) {
		$out = (string) stream_get_contents( $all[ implode( '|', $how ) ] );
		pclose( $all[ implode( '|', $how ) ] );
		return json_decode( preg_match( '~CHAIN:(.*)~', $out, $m ) ? $m[1] : 'null', true );
	};
	$is = $in( '', 2 );
	same( 'chain, in a PHP of its own: a breath, and it calls', array( 1, true, 1 ), array( $is[0], $is[1] >= 1 && $is[1] <= 4, $is[2] ) );
	same( 'chain, timed jobs in a request of a visitor: never', array( 0, 0, 0 ), $in( 'ALTERNATE_WP_CRON', 0 ) );
	same( 'chain, only looking: never', array( 0, 0, 0 ), $in( 'GUARDNGIN_READONLY', 0 ) );
	same( 'chain, command line: the same', 1, $in( 'WP_CLI', 0 )[0] );
	same( 'chain, without usleep(): only what is due, at once', array( array( 1, 0, 1 ), array( 0, 0, 0 ) ), array( $in( '', 0, 'usleep' ), $in( '', 40, 'usleep' ) ) );
	same( 'chain, without a lock: never', array( 0, 0, 0 ), $in( '', 0, 'flock' ) );
	same( 'chain, the lock cannot be kept from others: never', array( 0, 0, 0 ), $in( '', 0, 'umask' ) );
	same( 'chain, a real timer of the server beside it: the same', 1, $in( 'DISABLE_WP_CRON', 0 )[0] );
} );

chain( 'a round that did not finish', 3, static function () {
	$S   = 'GuardNgin_Schedule';
	$say = static function ( $round ) use ( $S ) {
		$GLOBALS['options']['guardngin_round'] = $round;
		return array( $S::halted(), 1 === preg_match( '~did not finish~', $S::words() ) );
	};
	$old = time() - 4 * HOUR_IN_SECONDS;
	same( 'halted: said', array( 'The check of ' . wp_date( 'j M, H:i', $old ) . ' did not finish. The next one does what was left. ', true ), $say( array( 'started' => $old, 'on' => $old, 'kind' => 'daily', 'todo' => array() ) ) ); // lane memory: on
	same( 'halted: one that is still at work is not', array( '', false ), $say( array( 'started' => time() - HOUR_IN_SECONDS, 'on' => time() - 60, 'kind' => 'daily', 'todo' => array() ) ) ); // lane memory: on
	same( 'halted: one that a person started is not', array( '', false ), $say( array( 'started' => $old, 'kind' => '', 'todo' => array() ) ) );
	same( 'halted: none', array( '', false ), $say( null ) );
} );
