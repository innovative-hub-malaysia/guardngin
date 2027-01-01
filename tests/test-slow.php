<?php
/**
 * Tests: a website whose pages need many seconds. lane slow.
 *
 * The website here is invented: a page that is not saved takes the seconds of $GLOBALS['needs'], and the clock of the tests goes on by them.
 * A question with less time gets no answer. That a real one behaves so is proven by hand, see QA-CHECKLIST.md.
 *
 * @package GuardNgin
 */

unset( $GLOBALS['post_server'] ); // The website of the Divi tests answers no longer.

function_exists( 'rules' ) || require_once __DIR__ . '/test-rules.php';
function_exists( 'rights_site' ) || require_once __DIR__ . '/test-rights.php';
function_exists( 'over_look' ) || require_once __DIR__ . '/test-over.php';

/**
 * From now on the website is slow. What answers is the server that is there already, or a good page.
 *
 * @param float[] $needs Seconds of each page, one after the other. The last one counts for all that follow. A file needs nothing.
 */
function slow_web( ...$needs ) {
	$now               = isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null;
	$real              = isset( $GLOBALS['slow_web'] ) && $now === $GLOBALS['slow_web'][0] ? $GLOBALS['slow_web'][1] : $now;
	$GLOBALS['needs']  = $needs;
	$GLOBALS['waited'] = array();
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real ) {
		$file = preg_match( '~\.(?:jpg|png|css)(?:\?|$)|/wp-content/(?:cache|aiowps_backups)/~', $url );
		// What the server refuses comes from itself, at once.
		$r    = $real ? $real( $url, $args ) : array( 'code' => 200, 'headers' => array(), 'body' => '<html><body>Hello</body></html>' );
		$file = $file || ( is_array( $r ) && 403 === $r['code'] );
		$n    = $file ? 0 : ( count( $GLOBALS['needs'] ) > 1 ? array_shift( $GLOBALS['needs'] ) : $GLOBALS['needs'][0] );
		$file || $GLOBALS['waited'][] = round( $args['timeout'], 1 );
		$GLOBALS['slept'] += min( $n, $args['timeout'] );
		if ( $n > $args['timeout'] ) {
			return new WP_Error( 'x', 'cURL error 28: Operation timed out' );
		}
		return $r;
	};
	$GLOBALS['slow_web'] = array( $GLOBALS['server'], $real );
}

/** Ask the home page past the cache. @return array code, and was there no answer in time? */
function slow_ask( $time = 15, $query = 'guardngin' ) {
	$r = GuardNgin_Tools::get( home_url( '/' ) . "?$query=1", array( 'timeout' => $time ) );
	return array( $r['code'], (bool) $r['slow'] );
}

/** A new request of the timer, so many seconds after its start. Null = the command line, without an end. */
function slow_request( $seconds = 0 ) {
	GuardNgin_Job::$from = null === $seconds ? null : GuardNgin_Rules::now() - $seconds;
	$last                = new ReflectionProperty( 'GuardNgin_Pace', 'last' );
	PHP_VERSION_ID < 80100 && $last->setAccessible( true );
	$last->setValue( null, 0.0 );
}

group( 'slow: what GuardNgin remembers of the pages', static function () {
	$P = 'GuardNgin_Pace';
	slow_request( null );
	same( 'nothing known yet', array( 0.0, 12, 12, false ), array( $P::usual(), $P::need(), $P::patience(), $P::is_slow() ) );
	slow_web( 1 );
	slow_ask();
	same( 'a fast website: as before', array( 12, 12, false ), array( $P::need(), $P::patience(), $P::is_slow() ) );
	slow_web( 7 );
	for ( $i = 0; $i < 3; $i++ ) {
		slow_ask();
	}
	same( 'pages of 7 seconds: twice that', array( 7.0, 14.0, 14.0, true ), array( $P::usual(), $P::need(), $P::patience(), $P::is_slow() ) );
	slow_web( 15 );
	same( 'one without an answer', array( 0, true ), slow_ask( 12 ) );
	same( 'the usual time stays, and the next question waits longer', array( 7.0, 14.0, 18.0 ), array( $P::usual(), $P::need(), $P::patience() ) );
	slow_web( 40 );
	slow_ask( 18 );
	same( 'never more than a request can wait', array( true, 20 ), array( $P::need() <= 20, $P::patience() ) );
	slow_web( 1 );
	for ( $i = 0; $i < 9; $i++ ) {
		slow_ask();
	}
	same( 'fast again: the old answers are forgotten', array( 9, 1.0, 12 ), array( count( get_option( $P::OPTION ) ), $P::usual(), $P::patience() ) );

	// What says nothing about a page.
	$GLOBALS['options'] = array();
	slow_web( 7 );
	GuardNgin_Tools::get( home_url( '/' ), array( 'timeout' => 15 ) );
	same( 'not the page as visitors get it: it can be a saved one', false, get_option( $P::OPTION ) );
	GuardNgin_Tools::get( home_url( '/wp-content/uploads/x.png?guardngin=1' ) );
	GuardNgin_Tools::get( home_url( '/wp-includes/version.php?guardngin=1' ) );
	same( 'not a file', false, get_option( $P::OPTION ) );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 403, 'headers' => array(), 'body' => '<html></html>' );
	};
	slow_ask();
	$GLOBALS['server'] = static function () {
		return new WP_Error( 'x', 'cURL error 7: Failed to connect' );
	};
	slow_ask();
	same( 'not what comes at once: refused, or nobody is there', false, get_option( $P::OPTION ) );
	unset( $GLOBALS['server'] );
	slow_web( 7 );
	slow_ask( 15, 'gnlook' );
	same( 'the look as a search engine is a page too', 7.0, $P::usual() );
	same( 'a PHP file of WordPress is no page, index.php is one', array( false, true, true ), array_map( array( $P, 'is_page' ), array( 'https://www.example.com/wp-login.php?guardngin=1', 'https://www.example.com/index.php?guardngin=1', 'https://www.example.com/about/?guardngin=1' ) ) );
	$GLOBALS['options'][ $P::OPTION ] = array( 'x', null, 9 );
	same( 'a broken list does no harm', 9.0, $P::usual() );
	$GLOBALS['options'][ $P::OPTION ] = 'x';
	same( 'also when it is no list', 0.0, $P::usual() );
	$GLOBALS['options'][ $P::OPTION ] = array( 4, 19, 4 );
	same( 'one busy moment is not the usual time', array( 4.0, 20 ), array( $P::usual(), $P::patience() ) );
	unset( $GLOBALS['server'] );
} );

group( 'slow: a rest between two pages', static function () {
	$P    = 'GuardNgin_Pace';
	$rest = static function () {
		$from = $GLOBALS['slept'];
		slow_ask( 15 );
		return round( $GLOBALS['slept'] - $from - $GLOBALS['needs'][0] );
	};
	update_option( $P::OPTION, array( 4, 4, 4 ) );
	slow_web( 4 );
	slow_request( null );
	same( 'not when pages take 4 seconds', array( 0.0, 0.0 ), array( $rest(), $rest() ) );
	update_option( $P::OPTION, array( 7, 7, 7 ) );
	slow_web( 7 );
	slow_request( null );
	same( 'from 5 seconds on: not before the first one, and then 3 seconds', array( 0.0, 3.0, 3.0 ), array( $rest(), $rest(), $rest() ) );
	$GLOBALS['slept'] += 2;
	same( 'what GuardNgin did in between counts', 1.0, $rest() );
	$GLOBALS['slept'] += 60;
	same( 'nothing after a minute', 0.0, $rest() );
	// It never takes the time of the question: 15 seconds are left, and the question needs 14.
	slow_request( 4 );
	$rest();
	same( 'only as long as the question still has its time', 1.0, $rest() );
	unset( $GLOBALS['server'] );
	slow_request( null );
} );

group( 'slow: what the request before has asked', static function () {
	$P = 'GuardNgin_Pace';
	same( 'nothing', false, $P::known( 'rights' ) );
	same( 'kept for the next one, and once', array( true, false, true, false ), array( $P::know( 'rights' ), $P::known( 'vault' ), $P::known( 'rights' ), $P::known( 'rights' ) ) );
	$P::know( 'rights' );
	set_transient( $P::KNOWN, array( 'rights' => time() - 6 * MINUTE_IN_SECONDS ) );
	same( 'not after some minutes', false, $P::known( 'rights' ) );
	same( 'a second try: once in an hour', array( true, false, true ), array( $P::twice( 'hide-php' ), $P::twice( 'hide-php' ), $P::twice( 'hide-php' ) ) );
	same( 'each fix for itself', true, $P::twice( 'privacy-page' ) );
} );

/** One part of a round: the automatic fixes, in a new request. @return array|null See GuardNgin_Fixes::next(). */
function slow_part() {
	slow_request( 1 );
	$r = GuardNgin_Fixes::next();
	return GuardNgin_Fixes::$fresh ? 'again' : $r;
}

/** The lines of the log: ok and message. */
function slow_log() {
	return array_map( static function ( $l ) {
		return array( $l['ok'], $l['message'] );
	}, GuardNgin_Fixes::log() );
}

/** In how many hours is this fix tried again? */
function slow_hours( $id ) {
	$off = GuardNgin_Fixes::off( $id );
	return $off ? (int) round( ( $off['until'] - time() ) / HOUR_IN_SECONDS ) : 0;
}

rules( 'slow: no PHP file in uploads', static function () {
	$t               = 'GuardNgin_Tools';
	$db              = $GLOBALS['wpdb'];
	$GLOBALS['wpdb'] = new Fake_Db(); // Another part can have left its own.
	$start = static function () use ( $t ) {
		$GLOBALS['options'] = array( 'guardngin_breaks' => array( 'fine' => time() ) );
		$GLOBALS['memory']  = array();
		is_file( $GLOBALS['uploads'] . '/.htaccess' ) && unlink( $GLOBALS['uploads'] . '/.htaccess' );
		update_option( 'guardngin_results', array( 'files' => array( 'time' => time(), 'items' => array( $t::item( 'files-uploads-php', 'fix', 'x', '', 'uploads-no-php' ) ) ) ) );
	};
	foreach ( array( 4, 7, 11 ) as $seconds ) {
		$start();
		slow_web( $seconds );
		same( "pages of $seconds seconds: done at once", array( array( 'files' ), true, array( 'php' ) ), array( slow_part(), slow_log()[0][0], GuardNgin_Rules::here() ) );
		GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	}
	// One busy moment.
	$start();
	slow_web( 22, 7 );
	same( 'the first page takes 22 seconds: nothing is said, and the same round does it once more', array( 'again', array(), null ), array( slow_part(), slow_log(), htaccess() ) );
	same( 'and then it is done', array( array( 'files' ), true, array( 'php' ) ), array( slow_part(), slow_log()[0][0], GuardNgin_Rules::here() ) );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	// No answer at all.
	$start();
	slow_web( 60 );
	same( 'never an answer: two tries in a round', array( 'again', array( 'files' ), null ), array( slow_part(), slow_part(), slow_part() ) );
	same( 'one line, and nothing is there', array( array( array( false, 'It could not be tested on the website. uploads/.htaccess is as before.' ) ), null ), array( slow_log(), htaccess() ) );
	same( 'a person who presses the button gets the answer at once', array( false, 2 ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'anna' )['ok'], count( GuardNgin_Fixes::log() ) ) );
	// The last question is for an image that is there. An image that a CDN sends says nothing about the server.
	foreach ( array( 'the server' => array(), 'a CDN' => array( 'cf-cache-status' => 'HIT' ) ) as $who => $front ) {
		$start();
		$GLOBALS['front'] = $front;
		$GLOBALS['asked'] = array();
		slow_web( 7 );
		slow_part();
		same( "the image comes from $who", array( true, $front ? 1 : 0 ), array( slow_log()[0][0], count( preg_grep( '~\.txt~', $GLOBALS['asked'] ) ) ) );
		GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	}
	unset( $GLOBALS['front'] );
	$GLOBALS['wpdb'] = $db;
} );

group( 'slow: no answer is not "it does not work"', static function () {
	$F    = 'GuardNgin_Fixes';
	$soon = new ReflectionMethod( $F, 'soon' );
	PHP_VERSION_ID < 80100 && $soon->setAccessible( true );
	// The privacy page.
	proofs_site( 'About us', 'Privacy Policy' );
	$choose = static function ( $seconds, $code = 200 ) use ( $F ) {
		$GLOBALS['options'] = array();
		$GLOBALS['server']  = static function () use ( $code ) {
			return array( 'code' => $code, 'headers' => array(), 'body' => '' );
		};
		slow_web( $seconds );
		slow_request( 1 );
		return array( $F::apply( 'privacy-page', 'automatic' )['ok'], slow_hours( 'privacy-page' ) );
	};
	same( 'the page opens in 9 seconds', array( true, 0 ), $choose( 9 ) );
	same( 'no answer: the next night', array( false, 6 ), $choose( 60 ) );
	same( 'an error is an answer: after 6 days', array( false, 144 ), $choose( 1, 404 ) );
	// After a week of such nights it is a thing to look at.
	$choose( 60 );
	foreach ( array( 5 => array( 6, true ), 8 => array( 144, false ) ) as $days => $want ) {
		$off                 = get_option( $F::OFF );
		$off['privacy-page'] = array( 'first' => time() - $days * DAY_IN_SECONDS ) + $off['privacy-page'];
		update_option( $F::OFF, $off );
		for ( $i = 0; $i < 2; $i++ ) {
			$F::apply( 'privacy-page', 'automatic' );
			same( "$days days without an answer, try $i", array_merge( $want, array( $days ) ), array( slow_hours( 'privacy-page' ), (bool) $soon->invoke( null, 'privacy-page' ), (int) round( ( time() - $F::off( 'privacy-page' )['first'] ) / DAY_IN_SECONDS ) ) );
		}
	}

	// History: the same words once, other words again.
	$GLOBALS['options'] = array();
	slow_web( 60 );
	$n = static function () {
		return count( GuardNgin_Events::all() );
	};
	$F::apply( 'privacy-page', 'automatic' );
	$one = $n();
	update_option( GuardNgin_Pace::OPTION, array( 9, 9, 9 ) ); // It waits longer now, so the sentence has another number.
	$F::apply( 'privacy-page', 'automatic' );
	same( 'the same again, only with another number of seconds: one line in History', array( 1, 1 ), array( $one, $n() ) );
	$log = $F::log();
	$log[ count( $log ) - 1 ]['message'] = 'Another reason.';
	update_option( $F::LOG, $log );
	$F::apply( 'privacy-page', 'automatic' );
	same( 'other words: a new line', 2, $n() );
	unset( $GLOBALS['server'] );
	slow_request( null );
} );

group( 'slow: the rights of files', static function () {
	$open  = array( 'wp-config.php' => 0666 );
	$start = static function () use ( $open ) {
		rights_site( $open );
		rights_point();
		rights_php();
	};
	$start();
	slow_request( 3 );
	same( 'enough time: in one request', array( true, 2 ), array( GuardNgin_Fixes::apply( 'config-rights', 'automatic' )['ok'], $GLOBALS['questions'] ) );
	$start();
	slow_request( 16 );
	$was = rights_of( 'wp-config.php' );
	$r   = GuardNgin_Fixes::apply( 'config-rights', 'automatic' );
	same( 'ten seconds left after the first question: the change comes in the next request', array( true, $was, 1, array() ), array( ! empty( $r['fresh'] ), rights_of( 'wp-config.php' ), $GLOBALS['questions'], GuardNgin_Fixes::log() ) );
	slow_request( 1 );
	same( 'that one begins with the change', array( true, 2, array( '640' ) ), array( GuardNgin_Fixes::apply( 'config-rights', 'automatic' )['ok'], $GLOBALS['questions'], rights_of( 'wp-config.php' ) ) );
	// An error is an answer.
	$start();
	$ajax            = $GLOBALS['ajax'];
	$GLOBALS['ajax'] = static function () use ( $ajax ) {
		return $GLOBALS['questions'] ? array( 'code' => 500, 'headers' => array(), 'body' => '' ) : $ajax();
	};
	slow_request( 1 );
	same( 'an error after the change: back, and after 6 days again', array( false, $was, 144 ), array( GuardNgin_Fixes::apply( 'config-rights', 'automatic' )['ok'], rights_of( 'wp-config.php' ), slow_hours( 'config-rights' ) ) );
	slow_request( null );
	rights_site();
} );

group( 'slow: a clean-up', static function () {
	$go = static function ( ...$needs ) {
		clean_wordfence();
		slow_web( ...$needs );
		$job = GuardNgin_Clean::start( 'wordfence', false );
		for ( $i = 0; $i < 20 && get_option( GuardNgin_Clean_Timer::AT ); $i++ ) {
			GuardNgin_Clean::go();
		}
		$log = GuardNgin_Clean::jobs();
		return array( clean_left(), count( $GLOBALS['waited'] ) );
	};
	same( 'pages of 9 seconds are no fault of it', CLEAN_NONE, $go( 9 )[0] );
	same( 'the home page needs 40 seconds two times: it is asked once more, each time in a new request', CLEAN_NONE, $go( 40, 40, 2 )[0] );
	same( 'never an answer: nothing is deleted', CLEAN_ALL, $go( 60 )[0] );
	same( 'silent after the change: three requests, and everything is back', CLEAN_ALL, $go( 2, 60 )[0] );
	clean_end();
} );

group( 'slow: what the full memory stopped before the raise is over', static function () {
	$set = static function ( $ago, $has = '256M', $own = true ) {
		$GLOBALS['options'][ GuardNgin_Runner::RESULTS ]['php'] = array( 'time' => time(), 'items' => array( array( 'id' => 'php-memory', 'status' => 'info', 'has' => $has, 'fine' => time() - $ago ) + ( $own ? array( 'own' => true ) : array() ) ) );
	};
	$log = static function ( $list ) {
		$out = '';
		foreach ( $list as $ago => $mb ) {
			$out .= str_replace( ABSPATH . 'wp-content/plugins/club/a.php', OVER_FAR, memory_line( $ago, $mb ) );
		}
		return $out;
	};
	$is = static function ( $text, $pages = array() ) {
		return array_map( static function ( $i ) {
			return strtok( $i, '|' );
		}, over_look( $text, $pages ) );
	};
	$old  = $log( array( 1300 => 128, 1250 => 128, 1200 => 128, 1150 => 128, 1100 => 128, 1050 => 128 ) );
	$gone = array( 'errors-php' => 'info The website stopped 6 times, last on ' . GuardNgin_Over::day( time() - 1050 ) . ', and that is over ' );
	$set( 900, '256M', false );
	same( 'nobody knows why there is more: as before', array( 'errors-php-now', 'errors-php' ), array_keys( $is( $old ) ) );
	$set( 900 );
	same( 'GuardNgin has raised it: over at once', $gone, $is( $old ) );
	same( 'the sentence says why', true, false !== strpos( $GLOBALS['over_items'][0]['detail'], 'That was before GuardNgin gave PHP more memory.' ) );
	same( 'nothing of it is remembered as an error that comes back', array(), get_option( GuardNgin_Over::OPTION, array() ) );
	same( 'a page that the website does not answer now says nothing against it', $gone, $is( $old, array( '' => 'timed out' ) ) );
	same( 'a page with an error now does', 'ask', strtok( $is( $old, array( '' => 500 ) )['errors-php'], ' ' ) );
	// The server follows after some minutes.
	$set( 1000 );
	$late = $log( array( 1300 => 128, 700 => 128 ) );
	same( 'in the ten minutes after the raise', array( 'errors-php' => str_replace( '6 times', '2 times', $gone['errors-php'] ) ), $is( $late ) );
	// It comes again.
	$set( 7200 );
	$more = $is( $log( array( 9000 => 128, 8000 => 128, 300 => 256 ) ) );
	same( 'the larger memory is full too: this one counts, and only this one', 'ask Serious PHP errors: 1 in 24 hours, 1 in 7 days ', $more['errors-php'] );
	same( 'the smaller one came after the raise', 'ask Serious PHP errors: 1 in 24 hours, 1 in 7 days ', $is( $log( array( 9000 => 128, 300 => 128 ) ) )['errors-php'] );
	// Another reason stays.
	$other = $is( $log( array( 9000 => 128 ) ) . over_error( 8000 ) );
	same( 'another error stays', true, 0 === strpos( $other['errors-php'], 'ask ' ) );
	// The days of this error, kept before the raise.
	$GLOBALS['options'] = array();
	over_look( $log( array( 3 * DAY_IN_SECONDS => 128, 8000 => 128 ) ) );
	$set( 7200 );
	$all = over_look( $log( array( 3 * DAY_IN_SECONDS => 128, 8000 => 128 ) ), array(), 600, true );
	same( 'kept days do not bring it back', 'info', strtok( $all['errors-php'], ' ' ) );

	// Errors are looked at once more after the raise.
	$GLOBALS['options'] = array();
	update_option( GuardNgin_Runner::ROUND, array( 'started' => time(), 'kind' => 'daily', 'todo' => array( 'files' ), 'stage' => 'check', 'again' => array( 'php' ) ) );
	GuardNgin_Schedule::rested();
	GuardNgin_Schedule::rested();
	same( 'a round that is busy looks at the errors once more', array( 'php', 'errors:logs' ), get_option( GuardNgin_Runner::ROUND )['again'] );
	$GLOBALS['options'] = array();
	GuardNgin_Schedule::rested();
	same( 'without a round there is nothing to add to', false, get_option( GuardNgin_Runner::ROUND ) );
} );

/** An automatic fix, in as many requests as it wants. @return array ok, and how many. */
function slow_all( $id, $most = 9, $boot = 1 ) {
	for ( $n = 1; $n <= $most; $n++ ) {
		slow_request( $boot );
		$r = GuardNgin_Fixes::apply( $id, 'automatic', '', true );
		if ( empty( $r['fresh'] ) && empty( $r['half'] ) ) {
			break;
		}
	}
	slow_request( null );
	return array( $r['ok'], $n );
}

group( 'slow: the cache rule', static function () {
	foreach ( array( 2, 4, 7, 9 ) as $seconds ) {
		cache_site( array( 'cache/a.css' => 'a{}' ) );
		$GLOBALS['options'] = array();
		$GLOBALS['memory']  = array();
		slow_web( $seconds );
		$r = slow_all( 'cache-no-php' );
		same( "the home page needs $seconds seconds: closed", array( true, true, array() ), array( $r[0], null !== cache_htaccess(), cache_left() ) );
	}
	cache_site( array( 'cache/a.css' => 'a{}' ) );
	$GLOBALS['options'] = array();
	$GLOBALS['memory']  = array();
	slow_web( 60 );
	$r = slow_all( 'cache-no-php' );
	same( 'never an answer: as before, and the next night', array( false, null, 6 ), array( $r[0], cache_htaccess(), slow_hours( 'cache-no-php' ) ) );
	unset( $GLOBALS['server'] );
	cache_site();
} );

group( 'slow: Form Vault', static function () {
	$ready = static function ( ...$needs ) {
		vault_site();
		vault_ours();
		slow_web( ...$needs );
	};
	$is = static function () {
		return array( get_option( 'active_plugins' ), GuardNgin_Vault::state( 'trial' ) );
	};
	$on = array( array( 'form-vault/form-vault.php' ), 0 );
	$ready( 2 );
	same( 'fast pages: in one request', array( array( true, 1 ), $on ), array( slow_all( 'vault-install' ), $is() ) );
	$ready( 7 );
	same( 'pages of 7 seconds: the look before it has a request of its own', array( array( true, 2 ), $on ), array( slow_all( 'vault-install' ), $is() ) );
	same( 'each page is looked at once before and once after', 4, count( $GLOBALS['waited'] ) );
	$ready( 2, 2, 60 );
	same( 'no answer after it: off again', array( array( false, 2 ), array( array(), 0 ) ), array( slow_all( 'vault-install' ), $is() ) );
	same( 'and the next night tries it, not only a person', 6, slow_hours( 'vault-install' ) );
	$ready( 2 );
	$GLOBALS['broken_page'] = array( 'p=7' => 'code' );
	same( 'an error after it is an answer: only a person starts it again', array( array( false, 1 ), 0 ), array( slow_all( 'vault-install' ), GuardNgin_Fixes::off( 'vault-install' )['until'] ) );
	unset( $GLOBALS['server'] );
} );

group( 'slow: the copies of the security plugin', static function () {
	$file = WP_CONTENT_DIR . '/aiowps_backups/.htaccess';
	calm_copies( CALM_COPY );
	$GLOBALS['server'] = static function () {
		return new WP_Error( 'x', 'cURL error 28: Operation timed out' );
	};
	same( 'no answer: once more in this round, and then the next night', array( array( false, 2 ), false, 6 ), array( slow_all( 'copies-close' ), is_file( $file ), slow_hours( 'copies-close' ) ) );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 503, 'headers' => array(), 'body' => '' );
	};
	same( 'an error: after 6 days', array( array( false, 1 ), 144 ), array( slow_all( 'copies-close' ), slow_hours( 'copies-close' ) ) );
	unset( $GLOBALS['server'] );
} );

group( 'slow: a website is not closed after one error', static function () {
	$home = static function ( $job, ...$codes ) {
		$GLOBALS['codes']  = $codes;
		$GLOBALS['server'] = static function () {
			$code = count( $GLOBALS['codes'] ) > 1 ? array_shift( $GLOBALS['codes'] ) : $GLOBALS['codes'][0];
			return $code ? array( 'code' => $code, 'headers' => array(), 'body' => '<html><body>Hello</body></html>' ) : new WP_Error( 'x', 'cURL error 28: Operation timed out' );
		};
		$GLOBALS['asked'] = array();
		$i                = GuardNgin_Check_Security::home_page( $job );
		return array( $i ? $i[0]['id'] : null, $i ? $i[0]['title'] : '', count( $GLOBALS['asked'] ) );
	};
	$opens = static function ( $n ) {
		return array( 'security-headers', 'Security headers missing: X-Frame-Options, X-Content-Type-Options, Referrer-Policy', $n );
	};
	$job   = new GuardNgin_Job();
	same( 'it opens', $opens( 1 ), $home( $job, 200 ) );
	same( 'one error, and then it opens', $opens( 2 ), $home( $job, 500, 200 ) );
	same( 'two errors, and then it opens', $opens( 3 ), $home( $job, 500, 503, 200 ) );
	same( 'never', array( 'security-home-page', 'The home page answers 500', 3 ), $home( $job, 500 ) );
	same( 'closed', array( 'security-home-page', 'The home page answers 403', 3 ), $home( $job, 403 ) );
	same( 'one time without an answer', $opens( 2 ), $home( $job, 0, 200 ) );
	same( 'without an answer each question takes long: two are enough', array( 'security-home-page', 2 ), array_values( array_diff_key( $home( $job, 0 ), array( 1 => 1 ) ) ) );
	// The time of this request is over after the first question.
	$clock = new ReflectionProperty( 'GuardNgin_Job', 'clock' );
	PHP_VERSION_ID < 80100 && $clock->setAccessible( true );
	$clock->setValue( null, array( microtime( true ) - 7, 10 ) );
	$job = new GuardNgin_Job();
	same( 'each of the others in a request of its own', array( array( null, '', 1 ), 1 ), array( $home( $job, 500 ), $job->data['home'] ) );
	same( 'the next one goes on, and does not begin again', array( array( null, '', 1 ), array( 'security-home-page', 'The home page answers 500', 1 ) ), array( $home( $job, 500 ), $home( $job, 500 ) ) );
	GuardNgin_Job::clock( null );
	unset( $GLOBALS['server'] );
} );

// What was seen at a real website: pages of 8 seconds, and now and then an answer of 20 or 22. WordPress itself needs up to 7 before it.
const SLOW_CASES = array(
	'always 8'        => array( 8 ),
	'the first of 20' => array( 20, 8 ),
	'the second of 20' => array( 8, 20, 8 ),
	'the first of 22' => array( 22, 8 ),
	'the second of 22' => array( 8, 22, 8 ),
	'the third of 22' => array( 8, 8, 22, 8 ),
	'every third 22'  => array( 8, 8, 22, 8, 8, 22, 8, 8, 22, 8, 8, 22, 8, 8, 22, 8, 8, 22, 8, 8, 22, 8, 8, 22, 8, 8, 22, 8, 8, 22, 8 ),
	'always 19'       => array( 19 ),
	'always 22'       => array( 22 ),
);

/**
 * Each case with each start: is the repair done in the same round, and if not, is everything as before, and the next night tries it again?
 *
 * @param string   $fix   Fix.
 * @param callable $site  Makes the website.
 * @param callable $there Is the change there?
 * @param string[] $not   Cases that are not done in this round: "name, start".
 */
function slow_cases( $fix, $site, $there, $not ) {
	$server = isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null;
	$no     = array();
	foreach ( SLOW_CASES as $name => $needs ) {
		foreach ( array( 1, 4, 7 ) as $boot ) {
			$GLOBALS['server'] = $server;
			$site();
			$GLOBALS['memory'] = array();
			update_option( GuardNgin_Pace::OPTION, array( 8, 8, 8 ) );
			slow_web( ...$needs );
			$r = slow_all( $fix, 40, $boot );
			if ( ! $r[0] ) {
				$no[] = "$name, $boot";
			}
			$l = GuardNgin_Fixes::log();
			same( "$fix, $name, start of $boot seconds", array( $r[0], false, true, true ), array( $there(), isset( end( $l )['open'] ), $r[1] <= 4, $r[0] || slow_hours( $fix ) <= 6 ) );
		}
	}
	same( "$fix: not in this round", $not, $no );
	$GLOBALS['server'] = $server;
}

rules( 'slow: an answer of 20 seconds, no PHP file in uploads', static function () {
	$db              = $GLOBALS['wpdb'];
	$GLOBALS['wpdb'] = new Fake_Db();
	slow_cases(
		'uploads-no-php',
		static function () {
			$GLOBALS['options'] = array( 'guardngin_breaks' => array( 'fine' => time() ) );
			is_file( $GLOBALS['uploads'] . '/.htaccess' ) && unlink( $GLOBALS['uploads'] . '/.htaccess' );
		},
		static function () {
			return null !== htaccess();
		},
		array( 'always 19, 7', 'always 22, 1', 'always 22, 4', 'always 22, 7' ) // 7 and 19 are 26: the end of a request.
	);
	$GLOBALS['wpdb'] = $db;
} );

group( 'slow: an answer of 20 seconds, other repairs', static function () {
	slow_cases(
		'cache-no-php',
		static function () {
			cache_site( array( 'cache/a.css' => 'a{}' ) );
			$GLOBALS['options'] = array();
		},
		static function () {
			return null !== cache_htaccess();
		},
		// Here the front page is never saved, so it is made three times. A start of 7 seconds leaves no time for that.
		array( 'always 8, 7', 'the first of 20, 7', 'the second of 20, 7', 'the first of 22, 7', 'the second of 22, 7', 'the third of 22, 7', 'every third 22, 1', 'every third 22, 4', 'every third 22, 7', 'always 19, 1', 'always 19, 4', 'always 19, 7', 'always 22, 1', 'always 22, 4', 'always 22, 7' )
	);
	slow_cases(
		'privacy-page',
		static function () {
			proofs_site( 'About us', 'Privacy Policy' );
			$GLOBALS['options'] = array();
		},
		static function () {
			return (bool) get_option( 'wp_page_for_privacy_policy' );
		},
		array( 'always 22, 1', 'always 22, 4', 'always 22, 7' )
	);
	unset( $GLOBALS['server'] );
	cache_site();
} );

group( 'slow: an answer of 20 seconds, the rights of files', static function () {
	$no = array();
	foreach ( SLOW_CASES as $name => $needs ) {
		foreach ( array( 1, 4, 7 ) as $boot ) {
			rights_site( array( 'wp-config.php' => 0666 ) );
			rights_point();
			rights_php();
			$was               = rights_of( 'wp-config.php' );
			$GLOBALS['memory'] = array();
			$GLOBALS['needs']  = $needs;
			$ajax              = $GLOBALS['ajax'];
			$GLOBALS['ajax']   = static function ( $url = '', $args = array( 'timeout' => 20 ) ) use ( $ajax ) {
				$need              = count( $GLOBALS['needs'] ) > 1 ? array_shift( $GLOBALS['needs'] ) : $GLOBALS['needs'][0];
				$GLOBALS['slept'] += min( $need, $args['timeout'] );
				return $need > $args['timeout'] ? new WP_Error( 'x', 'cURL error 28: Operation timed out' ) : $ajax( $url, $args );
			};
			$r = slow_all( 'config-rights', 40, $boot );
			if ( ! $r[0] ) {
				$no[] = "$name, $boot";
			}
			same( "config-rights, $name, start of $boot seconds", array( $r[0] ? array( '640' ) : $was, true ), array( rights_of( 'wp-config.php' ), $r[0] || slow_hours( 'config-rights' ) <= 6 ) );
		}
	}
	same( 'config-rights: not in this round', array( 'always 22, 1', 'always 22, 4', 'always 22, 7' ), $no );
	rights_site();
} );

site( 'slow: an answer of 20 seconds, the rules of the server', static function () {
	$no = array();
	foreach ( array( 'hide-php', 'hsts', 'close-includes' ) as $fix ) {
		foreach ( SLOW_CASES as $name => $needs ) {
			again();
			update_option( GuardNgin_Pace::OPTION, array( 8, 8, 8 ) );
			each_takes( $needs );
			$n = 0;
			do {
				slow_request( 7 );
				$_SERVER['REQUEST_TIME_FLOAT'] = GuardNgin_Htaccess::now() - 7;
				$r                             = GuardNgin_Fixes::apply( $fix, 'automatic', '', true );
			} while ( ( ! empty( $r['half'] ) || ! empty( $r['fresh'] ) ) && ++$n < 80 );
			if ( ! $r['ok'] ) {
				$no[] = "$fix, $name";
			}
			same( "$fix, $name", array( $r['ok'], false, true, true ), array( ! untouched(), isset( GuardNgin_Fixes::log()[0]['open'] ), $n < 20, $r['ok'] || slow_hours( $fix ) <= 24 ) );
		}
	}
	// Two such answers in one work are a slow website, and then these rules wait for a day.
	same( 'the rules of the server: not in this round', array( 'hide-php, always 22', 'hsts, the first of 22', 'hsts, always 22', 'close-includes, always 19', 'close-includes, always 22' ), $no );
	slow_request( null );
	$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
	again();
	unset( $GLOBALS['W']['during'] );
} );
