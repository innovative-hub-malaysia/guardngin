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
GuardNgin_Job::clock( null ); // join 1517: a click in a part before this one ends with its request, and here that is the same process.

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
	rested(); // lane gentle
	GuardNgin_Job::$from = null === $seconds ? null : GuardNgin_Rules::now() - $seconds;
}

group( 'slow: what GuardNgin remembers of the pages', static function () {
	$P = 'GuardNgin_Pace';
	slow_request( null );
	same( 'nothing known yet: the first one gets all the time', array( 0.0, 12, 20, false ), array( $P::usual(), $P::need(), $P::patience(), $P::is_slow() ) );
	slow_web( 1 );
	slow_ask();
	same( 'a fast website: as before', array( 12, 12, false ), array( $P::need(), $P::patience(), $P::is_slow() ) );
	slow_web( 7 );
	for ( $i = 0; $i < 3; $i++ ) {
		slow_ask();
	}
	same( 'pages of 7 seconds: twice that', array( 7.0, 14.0, 20, true ), array( $P::usual(), $P::need(), $P::patience(), $P::is_slow() ) );
	slow_web( 15 );
	same( 'one without an answer', array( 0, true ), slow_ask( 12 ) );
	same( 'the usual time stays', array( 7.0, 14.0, 20 ), array( $P::usual(), $P::need(), $P::patience() ) );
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

group( 'slow: no question with too little time', static function () {
	$P    = 'GuardNgin_Pace';
	$asks = static function ( $start, $usual, $want = 12 ) use ( $P ) {
		$GLOBALS['options'] = $usual ? array( $P::OPTION => array( $usual, $usual, $usual ) ) : array();
		$GLOBALS['waited']  = array();
		$P::$silent         = false;
		slow_web( 0.1 );
		slow_request( $start );
		$r = GuardNgin_Tools::get( home_url( '/?guardngin=1' ), array( 'timeout' => $want ) );
		return array( count( $GLOBALS['waited'] ), $r['code'], (bool) $P::$silent );
	};
	$yes = array( 1, 200, false );
	$no  = array( 0, 0, true );
	same( 'nobody knows how long a page takes: 3 seconds are enough, 2 are not', array( $yes, $no ), array( $asks( 22.9, 0 ), $asks( 24, 0 ) ) );
	same( 'a page needs 8 seconds: not with 7', array( $yes, $no ), array( $asks( 17, 8 ), $asks( 19, 8 ) ) );
	same( 'also when the question itself may only wait for 7', $no, $asks( 1, 8, 7 ) );
	same( 'a fast website: 2 seconds are enough, one is not', array( $yes, $no ), array( $asks( 23.9, 0.3 ), $asks( 25, 0.3 ) ) );
	same( 'pages that never answer are still asked', $yes, $asks( 1, 20 ) );
	slow_request( 25 );
	$n               = 0;
	$GLOBALS['ajax'] = static function () use ( &$n ) {
		++$n;
		return new WP_Error( 'x', 'no answer' );
	};
	same( 'as which user PHP runs: not asked either', array( array(), 0 ), array( GuardNgin_Check_Php::ask(), $n ) );
	slow_request( null );
	unset( $GLOBALS['server'], $GLOBALS['ajax'] );
	$GLOBALS['options'] = array();
} );

group( 'slow: a request that ended while a class was loaded', static function () {
	$line = static function ( $ago, $text ) {
		return gmdate( '[d-M-Y H:i:s', time() - $ago ) . " UTC] $text\n";
	};
	$one  = static function ( $ago ) use ( $line ) {
		return $line( $ago, 'PHP Warning:  Uncaught Error: Object of class UnwindExit could not be converted to string in ' . ABSPATH . "wp-content/plugins/shop/a.php:15\nStack trace:\n#0 {main}\n  thrown in " . ABSPATH . 'wp-content/plugins/shop/a.php on line 15' )
			. $line( $ago, 'PHP Fatal error:  During class fetch: Uncaught  in ' . ABSPATH . 'wp-content/plugins/shop/a.php on line 15' );
	};
	$n    = static function ( $log ) {
		$r = GuardNgin_Check_Errors::read( $log, time() );
		return array( $r['day'], $r['week'], count( $r['list'] ), '' === $r['text'] );
	};
	same( 'no error', array( 0, 0, 0, true ), $n( $one( 60 ) ) );
	same( 'five in a day, and older ones', array( 0, 0, 0, true ), $n( str_repeat( $one( 2 * DAY_IN_SECONDS ), 9 ) . str_repeat( $one( 60 ), 5 ) ) );
	same( 'six in a day: a page that ends there every time', array( 6, 6, 6, false ), $n( str_repeat( $one( 60 ), 6 ) ) );
	same( 'a class with an error that has a name', array( 1, 1, 1, false ), $n( $line( 60, 'PHP Fatal error:  During class fetch: Uncaught Exception: no in ' . ABSPATH . 'wp-content/plugins/shop/a.php on line 15' ) ) );
	same( 'another error beside it counts', array( 1, 1, 1, false ), $n( $one( 60 ) . $line( 50, 'PHP Fatal error:  Uncaught Error: no in ' . ABSPATH . 'wp-content/plugins/shop/a.php:3' ) ) );
} );

/** What stands in the option of the rest. */
function slow_kept() {
	return get_option( GuardNgin_Pace::REST );
}

/** Ask, and give the seconds that GuardNgin waited before the question. Null = it did not ask. */
function slow_rest( $time = 15 ) {
	$from = $GLOBALS['slept'];
	$n    = count( $GLOBALS['waited'] );
	slow_ask( $time );
	return count( $GLOBALS['waited'] ) === $n ? null : round( $GLOBALS['slept'] - $from - min( $time, $GLOBALS['needs'][0] ), 1 );
}

group( 'gentle: the website rests after every question', static function () {
	$P = 'GuardNgin_Pace';
	slow_request( null );
	slow_web( 7 );
	same( 'as long as the answer took, and not before the first one', array( 0.0, 7.0, 7.0 ), array( slow_rest(), slow_rest(), slow_rest() ) );
	$from = $P::clock();
	slow_ask();
	same( 'whoever measures a page does not count the rest', -7.0, round( $P::clock() - $from ) ); // A pause takes no time in this test.
	$GLOBALS['slept'] += 2;
	same( 'what GuardNgin did in between counts', 5.0, slow_rest() );
	$GLOBALS['slept'] += 60;
	same( 'nothing after a minute', 0.0, slow_rest() );
	slow_web( 0.3 );
	$GLOBALS['slept'] += 60;
	same( 'a fast website the same', array( 0.0, 0.3 ), array( slow_rest(), slow_rest() ) );
	// Files and saved pages take a place as well.
	$GLOBALS['slept'] += 60;
	$GLOBALS['server'] = static function () {
		$GLOBALS['slept'] += 3;
		return array( 'code' => 200, 'headers' => array(), 'body' => 'x' );
	};
	GuardNgin_Tools::get( home_url( '/a.css' ) );
	same( 'after a file too', 3.0, round( $P::wait(), 1 ) );
	$GLOBALS['slept'] += 60;
	// A form that is sent, and the question how PHP runs.
	$r = $P::ask( static function () {
		$GLOBALS['slept'] += 4;
		return array( 'x' );
	}, 30 );
	same( 'after another question too', array( array( 'x' ), 4.0 ), array( $r, round( $P::wait(), 1 ) ) );
	$GLOBALS['slept'] += 60;
	$GLOBALS['ajax'] = static function () {
		$GLOBALS['slept'] += 5;
		return array( 'code' => 400, 'headers' => array(), 'body' => '0' );
	};
	GuardNgin_Check_Php::ask();
	same( 'after the question as which user PHP runs', 5.0, round( $P::wait(), 1 ) );
	unset( $GLOBALS['server'], $GLOBALS['ajax'] );
	slow_request( null );
} );

group( 'gentle: the rest goes on in the next request', static function () {
	$P  = 'GuardNgin_Pace';
	$on = static function ( $seconds ) { // The next request, without the rest at the end of this one.
		GuardNgin_Job::$from = GuardNgin_Rules::now() - $seconds;
		$from                = $GLOBALS['slept'];
		$go                  = GuardNgin_Pace::settle();
		return array( $go, round( $GLOBALS['slept'] - $from, 1 ) );
	};
	slow_request( 0 );
	slow_web( 7 );
	slow_ask();
	same( 'it is written down', array( 7.0, false ), array( round( slow_kept()['until'] - GuardNgin_Rules::now(), 1 ), slow_kept()['cut'] ) );
	$GLOBALS['slept'] += 2;
	same( 'no request sleeps through a long one', array( false, 0.0 ), $on( 0 ) );
	$GLOBALS['slept'] += 3;
	same( 'the next request begins with the end of it', array( true, 2.0 ), $on( 0 ) );
	same( 'and then there is none', array( true, 0.0 ), $on( 0 ) );
	// No answer: that page can still be at work.
	slow_web( 60 );
	same( 'no answer in time', array( 0, true ), slow_ask( 15 ) );
	same( 'it is written down', array( 15.0, true ), array( round( slow_kept()['until'] - GuardNgin_Rules::now(), 1 ), slow_kept()['cut'] ) );
	GuardNgin_Job::$from = GuardNgin_Rules::now() - 15;
	$P::$silent          = false;
	same( 'then this request asks nothing more', array( null, true ), array( slow_rest(), $P::$silent ) );
	same( 'and the next one does nothing', array( false, 0.0 ), $on( 0 ) );
	$GLOBALS['slept'] += 15;
	same( 'the one after it works', array( true, 0.0 ), $on( 0 ) );
	// Small ones are not worth a line in the database.
	$GLOBALS['options'] = array();
	slow_request( 0 );
	slow_web( 0.4 );
	slow_ask();
	same( 'less than a second is not written down', false, slow_kept() );
	// Nobody waits for a clock that was wrong, and not for a broken line.
	foreach ( array( 'the clock went back' => array( 'until' => GuardNgin_Rules::now() + 5000, 'long' => 7, 'cut' => true ), 'broken' => array( 'until' => 'x', 'long' => array(), 'first' => 1 ), 'no list' => 'x' ) as $name => $is ) {
		update_option( $P::REST, $is );
		same( "$name: no rest", array( true, 0.0 ), $on( 0 ) );
	}
	GuardNgin_Job::$from = null;
	unset( $GLOBALS['server'] );
	$GLOBALS['options'] = array();
	slow_request( null );
} );

group( 'gentle: a change and its test', static function () {
	$P = 'GuardNgin_Pace';
	slow_request( 0 );
	slow_web( 3 );
	slow_ask();
	$from = $GLOBALS['slept'];
	$P::ready();
	same( 'the rest comes before the change', 3.0, round( $GLOBALS['slept'] - $from, 1 ) );
	same( 'and after it as always', array( 0.0, 3.0 ), array( slow_rest(), slow_rest() ) );
	// A question needs 14 seconds here and 15 are left: 3 for the rest before the change, because one question has 12 here. What is missing comes after the answer.
	slow_request( 0 );
	slow_web( 7 );
	slow_ask();
	GuardNgin_Job::$from = GuardNgin_Rules::now() - 11;
	$P::ready();
	same( 'its first question does not wait, also when it is a short one', 0.0, slow_rest( 8 ) );
	same( 'what there was no time for comes later', 11.0, round( $P::wait(), 1 ) ); // 7 for the page before and 7 for this one, and 3 were taken.
	// All in one request.
	slow_request( 0 );
	slow_web( 2 );
	same( 'a test in one piece: no rest in it, and all of them after it', array( array( 0.0, 0.0, 0.0 ), 6.0 ), array( $P::together( static function () {
		return array( slow_rest(), slow_rest(), slow_rest() );
	} ), round( $P::wait(), 1 ) ) );
	same( 'the next question of this request waits for 3 seconds of them, and the others come after it', array( 3.0, 5.0 ), array( slow_rest(), round( $P::wait(), 1 ) ) );
	// The next question of a loop comes in the next request, when its rest does not fit in this one.
	slow_request( null );
	GuardNgin_Job::clock( 5 );
	same( 'a loop has time', true, GuardNgin_Job::more() );
	slow_web( 6 );
	slow_ask();
	same( 'the rest belongs to its time', false, GuardNgin_Job::more() );
	slow_request( 0 );
	GuardNgin_Job::clock( 15 );
	same( 'a long rest ends the request, also when there is time', array( true, false ), array( GuardNgin_Job::more(), slow_ask() ? GuardNgin_Job::more() : null ) );
	GuardNgin_Job::clock( null );
	slow_request( 0 );
	slow_web( 4 );
	$n = 0;
	GuardNgin_Htaccess::work( 'x', static function () use ( &$n ) {
		while ( $n < 3 ) {
			GuardNgin_Steps::ask( home_url( '/?guardngin=1' ), null, array( 'timeout' => 5 ) );
			++$n;
		}
		return array( 'ok' => true, 'message' => '' );
	} );
	same( 'so does a step', 1, $n );
	delete_option( GuardNgin_Steps::OPTION );
	// join 1517: with a change in place the test goes on in this request, and the rests come after it.
	slow_request( 0 );
	slow_web( 4 );
	slow_ask();
	$n    = 0;
	$from = $GLOBALS['slept'];
	GuardNgin_Htaccess::work( 'x', static function () use ( &$n ) {
		GuardNgin_Steps::open( 'x' );
		while ( $n < 3 ) {
			GuardNgin_Steps::ask( home_url( '/?guardngin=1' ), null, array( 'timeout' => 5 ) );
			++$n;
		}
		return array( 'ok' => true, 'message' => '' );
	} );
	same( 'but not while a change is in place', array( 3, 12.0, true ), array( $n, round( $GLOBALS['slept'] - $from, 1 ), $P::wait() > 12 ) );
	delete_option( GuardNgin_Steps::OPTION );
	unset( $GLOBALS['server'] );
	slow_request( null );
} );

group( 'gentle: a question without a limit of its own', static function () {
	$P   = 'GuardNgin_Pace';
	$ask = static function ( $seconds, $args = array() ) {
		slow_request( $seconds );
		$GLOBALS['waited'] = array();
		$r                 = GuardNgin_Tools::get( home_url( '/?gnlook=1' ), $args );
		return array( $r['code'], $GLOBALS['waited'] );
	};
	slow_request( null );
	slow_web( 2.5 );
	same( 'a normal website: 12 seconds, as always', array( array( 200, array( 12.0 ) ), array( 200, array( 12.0 ) ) ), array( $ask( 0 ), $ask( 0 ) ) );
	slow_web( 15 );
	slow_ask( 20 );
	slow_ask( 20 );
	same( 'a slow one: as long as it needs, and one that takes 15 seconds answers', array( 200, array( 20.0 ) ), $ask( 0 ) );
	same( 'late in a request: what is left', array( 0, array( 13.0 ) ), $ask( 11 ) );
	same( 'never less than before', 12, array( $P::usual_limit(), slow_request( 18 ), $P::usual_limit() )[2] );
	same( 'a limit of its own stays', array( 0, array( 12.0 ) ), $ask( 0, array( 'timeout' => 12 ) ) );
	unset( $GLOBALS['server'] );
	slow_request( null );
} );

group( 'gentle: a person waits in front of the screen', static function () {
	slow_request( 0 );
	$GLOBALS['stub_ajax'] = true;
	slow_web( 7 );
	slow_ask();
	same( 'three seconds at most', 3.0, slow_rest() );
	slow_request( 0 );
	slow_web( 1 );
	slow_ask();
	same( 'less when the answer took less', 1.0, slow_rest() );
	// Pages that are not slow take a place for a short time. Then a person waits only a quarter, but the timer still rests for all of it.
	foreach ( array( array( 1, true, 0.25 ), array( 4, true, 1.0 ), array( 4, false, 4.0 ), array( 7, true, 3.0 ) ) as $one ) {
		delete_option( GuardNgin_Pace::OPTION );
		update_option( GuardNgin_Pace::OPTION, array( 2, 2, 2 ) );
		slow_request( 0 );
		$GLOBALS['stub_ajax'] = $one[1];
		GuardNgin_Pace::answered( $one[0], false );
		same( "pages of 2 seconds, and one of $one[0], " . ( $one[1] ? 'a person' : 'the timer' ), $one[2], round( GuardNgin_Pace::wait(), 2 ) );
	}
	$GLOBALS['stub_ajax'] = true;
	// The timer has asked a page of 8 seconds, and then the person clicks.
	foreach ( array( 0 => array( false, 0.0 ), 6 => array( true, 2.0 ) ) as $later => $want ) {
		slow_request( 0 );
		$GLOBALS['stub_ajax'] = false;
		GuardNgin_Pace::answered( 8, false );
		$GLOBALS['stub_ajax'] = true;
		$GLOBALS['slept']    += $later;
		$from                 = $GLOBALS['slept'];
		same( "a click $later seconds after the timer", $want, array( GuardNgin_Pace::settle(), round( $GLOBALS['slept'] - $from, 1 ) ) );
	}
	slow_request( 0 );
	slow_web( 60 );
	slow_ask( 15 );
	$from = $GLOBALS['slept'];
	same( 'after no answer the whole time, but the page of the person waits for it, and no place on the server', array( 15.0, false, 0.0 ), array( round( GuardNgin_Pace::wait(), 1 ), GuardNgin_Pace::settle(), round( $GLOBALS['slept'] - $from, 1 ) ) );
	$GLOBALS['stub_ajax'] = false;
	unset( $GLOBALS['server'] );
	slow_request( null );
} );

group( 'gentle: a round of its own stops when the pages get slower', static function () {
	$P     = 'GuardNgin_Pace';
	$timed = GuardNgin_Runner::$timed;
	$all   = static function ( ...$seconds ) use ( $P ) {
		$P::begin();
		$out = array();
		foreach ( $seconds as $n ) {
			slow_request( null );
			slow_web( $n );
			slow_ask( 19 );
			$out[] = $P::felt();
		}
		return $out;
	};
	GuardNgin_Runner::$timed = true;
	slow_request( null );
	same( 'nothing was asked', null, $P::felt() );
	same( 'as before', array( '', '', '', '', '' ), $all( 3, 3, 3, 4, 5 ) );
	same( 'one page more than twice as slow is no reason, two are one', array( '', '', '', '', 'site' ), $all( 3, 3, 3, 7, 7 ) );
	same( 'not two that do not follow each other', array( '', '', '', '', '', '' ), $all( 3, 3, 3, 7, 3, 7 ) );
	same( 'a fast website: not below a second', array( '', '', '', '', '' ), $all( 0.2, 0.2, 0.2, 0.9, 0.9 ) );
	same( 'no answer is one at once', array( '', 'site' ), $all( 3, 60 ) );
	$long = $all( 3, 3, 3, 7, 7, 7, 7, 7, 7, 7, 7, 7, 7 );
	same( 'a website that stays slow: it goes on all the same', array( 2, '' ), array( count( array_filter( $long ) ), end( $long ) ) );
	same( 'a new round begins anew', array( '', '', '' ), $all( 7, 7, 7 ) );
	GuardNgin_Runner::$timed = false;
	same( 'only the round of the timer', array( '', '', '', '', '' ), $all( 3, 3, 3, 7, 7 ) );
	GuardNgin_Runner::$timed = $timed;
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
	return $off && 'failed' === $off['why'] ? (int) round( ( $off['until'] - time() ) / HOUR_IN_SECONDS ) : 0;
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
	same( 'the first page takes 22 seconds: nothing is changed, and this round does not ask again', array( array( 'files' ), false, null, null ), array( slow_part(), slow_log()[0][0], htaccess(), slow_part() ) );
	slow_request( 1 );
	same( 'the next night it is done', array( true, array( 'php' ) ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'automatic' )['ok'], GuardNgin_Rules::here() ) );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	// No answer at all.
	$start();
	slow_web( 60 );
	same( 'never an answer: one try in a round, and one question', array( array( 'files' ), null, 1 ), array( slow_part(), slow_part(), count( $GLOBALS['waited'] ) ) );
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
	slow_request( 1 );
	$n = static function () {
		return count( GuardNgin_Events::all() );
	};
	$F::apply( 'privacy-page', 'automatic' );
	$one = $n();
	// The clock of the sentence is the real one, so the other number is written here.
	$log = $F::log();
	$log[ count( $log ) - 1 ]['message'] = preg_replace( '~within \d+ seconds?~', 'within 17 seconds', $log[ count( $log ) - 1 ]['message'], -1, $seen );
	update_option( $F::LOG, $log );
	same( 'the sentence has a number', 1, $seen );
	slow_request( 1 );
	$F::apply( 'privacy-page', 'automatic' );
	same( 'the same again, only with another number of seconds: one line in History', array( 1, 1 ), array( $one, $n() ) );
	$log = $F::log();
	$log[ count( $log ) - 1 ]['message'] = 'Another reason.';
	update_option( $F::LOG, $log );
	slow_request( 1 );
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
	same( 'silent after the change: one page before it and three pages in each of three requests, and everything is back', array( CLEAN_ALL, 10 ), $go( 2, 60 ) );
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
	same( 'no page could be looked at: nothing is said', array(), $is( $old, array( 'example.com' => 'timed out' ) ) );
	same( 'another error is told all the same', array( 'errors-php' ), array_keys( $is( $old . over_error( 8000 ), array( 'example.com' => 'timed out' ) ) ) );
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
	same( 'no answer after it: off again, and not once more in this round', array( array( false, 1 ), array( array(), 0 ) ), array( slow_all( 'vault-install' ), $is() ) );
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
	same( 'no answer: the next night', array( array( false, 1 ), false, 6 ), array( slow_all( 'copies-close' ), is_file( $file ), slow_hours( 'copies-close' ) ) );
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
		return array( $i ? $i[0]['id'] : null, $i ? $i[0]['title'] : '', count( preg_grep( '~\?~', $GLOBALS['asked'], PREG_GREP_INVERT ) ) ); // join 160: without the address of an advertisement.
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
	// A busy computer made the pretend "timed out" before this a real wait, and then no question is sent.
	rested();
	// The time of this request is over after the first question.
	$clock = new ReflectionProperty( 'GuardNgin_Job', 'clock' );
	PHP_VERSION_ID < 80100 && $clock->setAccessible( true );
	$clock->setValue( null, array( microtime( true ) - 7, 10 ) );
	$job = new GuardNgin_Job();
	same( 'little time already before the first question: in the next request, and there in any case', array( array( null, '', 0 ), $opens( 1 ) ), array( $home( $job, 200 ), $home( $job, 200 ) ) );
	$job = new GuardNgin_Job();
	$home( $job, 200 );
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
		// lane gentle: a page that got no answer is not asked again in this round. 4 and 20 leave no time for the test, and 7 and 19 are the end of a request.
		array( 'the first of 20, 4', 'the first of 20, 7', 'the first of 22, 1', 'the first of 22, 4', 'the first of 22, 7', 'always 19, 7', 'always 22, 1', 'always 22, 4', 'always 22, 7' )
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
		array( 'always 8, 7', 'the first of 20, 7', 'the second of 20, 1', 'the second of 20, 4', 'the second of 20, 7', 'the first of 22, 7', 'the second of 22, 1', 'the second of 22, 4', 'the second of 22, 7', 'the third of 22, 1', 'the third of 22, 4', 'the third of 22, 7', 'every third 22, 1', 'every third 22, 4', 'every third 22, 7', 'always 19, 1', 'always 19, 4', 'always 19, 7', 'always 22, 1', 'always 22, 4', 'always 22, 7' )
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
		array( 'the first of 22, 1', 'the first of 22, 4', 'the first of 22, 7', 'always 22, 1', 'always 22, 4', 'always 22, 7' )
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
	same( 'config-rights: not in this round', array( 'the second of 20, 1', 'the second of 20, 4', 'the first of 22, 1', 'the first of 22, 4', 'the first of 22, 7', 'the second of 22, 1', 'the second of 22, 4', 'the second of 22, 7', 'always 22, 1', 'always 22, 4', 'always 22, 7' ), $no );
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
				$r                             = GuardNgin_Fixes::apply( $fix, 'automatic' );
			} while ( ( ! empty( $r['half'] ) || ! empty( $r['fresh'] ) ) && ++$n < 80 );
			if ( ! $r['ok'] ) {
				$no[] = "$fix, $name";
			}
			same( "$fix, $name", array( $r['ok'], false, true, true ), array( ! untouched(), isset( GuardNgin_Fixes::log()[0]['open'] ), $n < 20, $r['ok'] || slow_hours( $fix ) <= 24 ) );
		}
	}
	// Two such answers in one work are a slow website, and then these rules wait for a day.
	same( 'the rules of the server: not in this round', array_merge( ...array_map( static function ( $fix ) {
		return array( "$fix, the first of 20", "$fix, the second of 20", "$fix, the first of 22", "$fix, the second of 22", "$fix, the third of 22", "$fix, every third 22", "$fix, always 22" );
	}, array( 'hide-php', 'hsts', 'close-includes' ) ) ), $no );
	slow_request( null );
	$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
	again();
	unset( $GLOBALS['W']['during'] );
} );

// ---------------------------------------------------------------- Repairs that are a setting, in as many requests as they need.

/** What a visitor gets of GuardNgin: on or off, for each setting of these repairs. */
function slow_settings() {
	return array_values( array_filter( GuardNgin_Output::SWITCHES, 'get_option' ) );
}

/** One more request of the timer for this fix. @return array ok, half, and the lines: open, half. */
function slow_next( $id ) {
	slow_request( 1 );
	$r = GuardNgin_Fixes::apply( $id, 'automatic' );
	$l = GuardNgin_Fixes::log()[0];
	slow_request( null );
	return array( $r['ok'], ! empty( $r['half'] ), isset( $l['open'] ), ! empty( $l['half'] ) );
}

/** So many seconds later, without a request in between. */
function slow_sleep( $seconds ) {
	$GLOBALS['slept'] += $seconds;
	$at                = get_option( GuardNgin_Schedule::FIX_OPEN );
	$at && update_option( GuardNgin_Schedule::FIX_OPEN, $at - $seconds );
}

/** A page with a line that keeps letters small, and with a form. */
function slow_zoom( $broken = '' ) {
	$GLOBALS['options'] = array();
	$GLOBALS['memory']  = array();
	$GLOBALS['hooks']   = array();
	$GLOBALS['cron']    = array();
	$page               = zoom_page( '<div id="main-content">' . str_repeat( '<p>text</p>', 50 ) . '<form><input name="a"></form></div>', '<meta name="viewport" content="width=device-width, maximum-scale=1.0, user-scalable=0">' );
	zoom_site( array( '/' => $page, '/about/' => $page ), $broken );
}

group( 'slow: help for screen readers, step by step', static function () {
	$db              = $GLOBALS['wpdb'];
	$GLOBALS['wpdb'] = new Zoom_Db();
	foreach ( array( 1 => 1, 4 => 2, 7 => 2, 9 => 3, 15 => 3 ) as $seconds => $requests ) {
		slow_zoom();
		slow_web( $seconds );
		same( "pages of $seconds seconds", array( array( true, $requests ), array( 'guardngin_out_access' ), 1, false, false, false ), array( slow_all( 'access-help' ), slow_settings(), count( GuardNgin_Fixes::log() ), isset( GuardNgin_Fixes::log()[0]['open'] ), get_option( GuardNgin_Steps::OPTION ), get_option( GuardNgin_Schedule::FIX_OPEN ) ) );
	}

	// Between two requests: it is on, the old value is written down, and nothing else may begin.
	$start = static function ( $seconds, $broken = '', $until = null ) {
		slow_zoom( $broken );
		slow_web( $seconds );
		$n = 0;
		do {
			$is = slow_next( 'access-help' );
		} while ( $is[1] && ++$n < 9 && ( null === $until || slow_settings() !== $until ) );
		return $is;
	};
	$on    = array( 'guardngin_out_access' );
	$half  = array( false, true, true, true );
	same( 'the change is there, and its test waits for the next request', array( $half, $on, array( 'guardngin_out_access' => '' ), true ), array( $start( 9, '', $on ), slow_settings(), GuardNgin_Fixes::log()[0]['old'], (bool) get_option( GuardNgin_Schedule::FIX_OPEN ) ) );
	$r = GuardNgin_Fixes::apply( 'privacy-page', 'automatic' );
	same( 'another repair waits', array( false, 1, 1 ), array( $r['ok'], preg_match( '~still testing another change~', $r['message'] ), count( GuardNgin_Fixes::log() ) ) );
	slow_sleep( 60 );
	same( 'the next request goes on with it', array( array( true, false, false, false ), $on ), array( slow_next( 'access-help' ), slow_settings() ) );

	// The pages are worse after it.
	foreach ( array( 'code' => 144, 'half' => 144, 'form' => 144 ) as $broken => $hours ) {
		same( "worse after it ($broken): back, and after some days again", array( array( false, false, false, false ), array(), $hours, false ), array( $start( 9, $broken ), slow_settings(), slow_hours( 'access-help' ), get_option( GuardNgin_Steps::OPTION ) ) );
	}
	slow_zoom();
	slow_web( 9, 60 );
	same( 'no answer after it: asked twice, back, and the next night', array( false, array(), 6, 1 ), array( slow_all( 'access-help' )[0], slow_settings(), slow_hours( 'access-help' ), preg_match( '~gives no answer .* after the change\. The old value is back\.$~', GuardNgin_Fixes::log()[0]['message'] ) ) );
	same( 'so the daily round looks at it again, although it has no point', true, in_array( 'content:help', GuardNgin_Runner::parts( 'daily' ), true ) );
	$off                = get_option( GuardNgin_Fixes::OFF );
	$off['access-help'] = array( 'first' => time() - 8 * DAY_IN_SECONDS ) + $off['access-help'];
	update_option( GuardNgin_Fixes::OFF, $off );
	same( 'after a week only the complete round does', false, in_array( 'content:help', GuardNgin_Runner::parts( 'daily' ), true ) );

	// Nobody comes any more: no visitor, and the timer does not run.
	$S = 'GuardNgin_Schedule';
	foreach ( array( '' => array( true, $on ), 'code' => array( false, array() ) ) as $broken => $want ) {
		$start( 9, $broken, $on );
		slow_sleep( 200 );
		unset( $GLOBALS['cron'][ $S::FIX_OPEN ] );
		$S::finish_fix();
		same( "after 200 seconds the next step can still come ($broken)", array( $on, true, true ), array( slow_settings(), isset( GuardNgin_Fixes::log()[0]['open'] ), isset( $GLOBALS['cron'][ $S::FIX_OPEN ] ) ) );
		slow_sleep( 101 );
		$S::finish_fix();
		$l = GuardNgin_Fixes::log()[0];
		same( "after 5 minutes the first request tests it: it stays or goes back ($broken)", array_merge( $want, array( false, false, 1, 1, false ) ), array( $l['ok'], slow_settings(), isset( $l['open'] ), isset( $l['half'] ), preg_match( '~^The test of this was interrupted~', $l['message'] ), count( GuardNgin_Fixes::log() ), get_option( $S::FIX_OPEN ) ) );
	}
	// PHP was killed in the middle of the second request.
	$start( 9, '', $on );
	update_option( GuardNgin_Steps::OPTION, array( 'busy' => true ) + get_option( GuardNgin_Steps::OPTION ) );
	same( 'PHP was killed: no more steps, the change is tested at once', array( array( true, false, false, false ), 1, false, 1 ), array( slow_next( 'access-help' ), count( GuardNgin_Fixes::log() ), get_option( GuardNgin_Steps::OPTION ), preg_match( '~^The test of this was interrupted~', GuardNgin_Fixes::log()[0]['message'] ) ) );
	// The same, and GuardNgin is switched off before anybody comes.
	$start( 9, 'code', $on );
	update_option( GuardNgin_Steps::OPTION, array( 'busy' => true ) + get_option( GuardNgin_Steps::OPTION ) );
	$S::deactivate();
	same( 'killed, and then switched off: tested, and not left as it is', array( array(), false, false ), array( slow_settings(), isset( GuardNgin_Fixes::log()[0]['open'] ), get_option( GuardNgin_Steps::OPTION ) ) );
	// A later request stops with an error. The old value is still in the line.
	$start( 9, '', $on );
	$real              = $GLOBALS['server'];
	$old               = null;
	$GLOBALS['server'] = static function () use ( $real, &$old ) {
		$GLOBALS['server'] = $real;
		$old               = GuardNgin_Fixes::log()[0]['old'];
		throw new Error( 'Out of order' );
	};
	same( 'an error in a later request: the old value is written down, and it is tested', array( array( true, false, false, false ), array( 'guardngin_out_access' => '' ), 1 ), array( slow_next( 'access-help' ), $old, preg_match( '~Out of order~', GuardNgin_Fixes::log()[0]['message'] ) ) );
	// lane gentle: no answer after the change. It goes back, and nobody asks for that page again in this round.
	slow_zoom();
	slow_web( 9, 60, 9 );
	same( 'one question without an answer', array( false, array(), 2 ), array( slow_all( 'access-help' )[0], slow_settings(), count( $GLOBALS['waited'] ) ) );
	// A page that is another one by itself is asked again. One that is not complete is not.
	foreach ( array( 'short' => false, 'no end' => false, 'other, once' => true, 'other' => false ) as $bad => $ok ) {
		slow_zoom();
		$real              = $GLOBALS['server'];
		$n                 = 0;
		$GLOBALS['server'] = static function ( $url, $args ) use ( $real, $bad, &$n ) {
			$r = $real( $url, $args );
			if ( get_option( 'guardngin_out_access' ) && ( 'other, once' !== $bad || ! $n++ ) ) {
				$to        = array( 'short' => array( str_repeat( '<p>text</p>', 50 ), '<p>text</p>' ), 'no end' => array( '</html>', '<html>' ) );
				$to       += array( $bad => array( '<p>text</p>', '<p><b>t</b></p>' ) );
				$r['body'] = str_replace( $to[ $bad ][0], $to[ $bad ][1], $r['body'] );
			}
			return $r;
		};
		same( "a page after it: $bad", array( $ok, $ok ? $on : array() ), array( slow_all( 'access-help' )[0], slow_settings() ) );
		'no end' === $bad && same( 'the end of the page is missing, and that is what it says', 1, preg_match( '~A page was not complete after the change~', GuardNgin_Fixes::log()[0]['message'] ) );
	}
	// The same tags, and only less text: 15 of 100 is a page that broke off, 5 of 100 can be a page that changes by itself.
	foreach ( array( 170 => 1, 190 => 0 ) as $long => $bad ) {
		slow_zoom();
		$real              = $GLOBALS['server'];
		$GLOBALS['server'] = static function ( $url, $args ) use ( $real, $long ) {
			$r         = $real( $url, $args );
			$r['body'] = str_replace( '<p>text</p>', '<p>' . str_repeat( 'x', get_option( 'guardngin_out_access' ) ? $long : 200 ) . '</p>', $r['body'] );
			return $r;
		};
		same( "a page after it with $long of 200 letters", array( ! $bad, $bad ), array( slow_all( 'access-help' )[0], preg_match( '~A page was not complete after the change~', GuardNgin_Fixes::log()[0]['message'] ) ) );
	}
	// GuardNgin is updated between two requests, and while another request is in the middle of it.
	$start( 9, '', $on );
	$S::new_version( '/tmp/' . dirname( GUARDNGIN_BASENAME ) );
	$l = GuardNgin_Fixes::log()[0];
	same( 'an update between two steps: the old value is back at once', array( array(), false, false, 1, false ), array( slow_settings(), isset( $l['open'] ), isset( $l['half'] ), preg_match( '~^GuardNgin was updated in the middle of the test\. Everything is as before~', $l['message'] ), get_option( GuardNgin_Steps::OPTION ) ) );
	$start( 9, '', $on );
	update_option( GuardNgin_Steps::OPTION, array( 'busy' => true ) + get_option( GuardNgin_Steps::OPTION ) );
	$S::new_version( '/tmp/' . dirname( GUARDNGIN_BASENAME ) );
	same( 'an update while another request tests it: nobody takes it away from there', array( $on, true ), array( slow_settings(), isset( GuardNgin_Fixes::log()[0]['open'] ) ) );
	// The requests come too seldom for a change that waits for its proof.
	slow_zoom();
	slow_web( 9 );
	slow_next( 'access-help' );
	$first = slow_settings();
	slow_sleep( 200 );
	same( 'the timer comes too seldom: nothing is changed', array( array(), false, array(), 1 ), array( $first, slow_next( 'access-help' )[0], slow_settings(), preg_match( '~comes too seldom~', GuardNgin_Fixes::log()[0]['message'] ) ) );

	// As the round does it: the check finds it, and it goes on with the check in the next request.
	slow_zoom();
	slow_web( 9 );
	same( 'from the check', array( array( 'access-help ok automatic' ), $on ), array( zoom_look(), slow_settings() ) );
	slow_zoom();
	update_option( GuardNgin_Pace::OPTION, array( 15, 15, 15 ) );
	slow_web( 15 );
	same( 'from the check, pages of 15 seconds', array( array( 'access-help ok automatic' ), $on ), array( zoom_look(), slow_settings() ) );
	// Or the round has done the rest of it before the check goes on.
	slow_zoom();
	slow_web( 9 );
	$job = new GuardNgin_Job();
	$is  = array( GuardNgin_Output_Look::help( $job ), $job->data['goes'] );
	$n   = slow_all( 'access-help' );
	same( 'from the check, and the round did the rest', array( array( null, 'access' ), true, array(), 1 ), array( $is, $n[0], GuardNgin_Output_Look::help( $job ), count( GuardNgin_Fixes::log() ) ) );
	$GLOBALS['wpdb'] = $db;
	unset( $GLOBALS['server'] );
} );

group( 'slow: the other settings, step by step', static function () {
	$results = $GLOBALS['options'];
	$start   = static function () {
		$GLOBALS['memory']  = array();
		$GLOBALS['hooks']   = array();
		$GLOBALS['cron']    = array();
		$GLOBALS['options'] = array( 'show_on_front' => 'page', 'page_on_front' => '7' );
		$about              = array( 'pages' => array( 'https://www.example.com/about/' ) );
		update_option( GuardNgin_Runner::RESULTS, array( 'content' => array( 'time' => time(), 'items' => array(
			GuardNgin_Tools::item( 'content-http', 'fix', 'x', '', 'https-files' ) + array( 'files' => array( 'http://www.example.com/a.jpg', 'http://example.com/b.jpg' ) ) + $about,
			GuardNgin_Tools::tip( 'content-videos', 'x', '', 'x', 'videos-later' ) + $about,
		) ) ) );
		$fill = str_repeat( '<p>text</p>', 50 );
		output_site( array(
			'/'       => '<html><img src="http://www.example.com/a.jpg"><i class="x et_animated"></i><i class="y et_animated"></i>' . $fill . '</html>',
			'/about/' => '<html><img src="http://example.com/b.jpg"><video src="/v.mp4"></video>' . $fill . '</html>',
		) );
	};
	foreach ( array( 'https-files' => 'guardngin_out_https', 'still-start' => 'guardngin_out_still', 'videos-later' => 'guardngin_out_videos' ) as $fix => $option ) {
		foreach ( array( 4, 9, 15 ) as $seconds ) {
			$start();
			update_option( GuardNgin_Pace::OPTION, array( $seconds, $seconds, $seconds ) ); // The checks before it have opened pages.
			slow_web( $seconds );
			$r = slow_all( $fix, 12 );
			same( "$fix, pages of $seconds seconds", array( true, array( $option ), 1 ), array( $r[0], slow_settings(), count( GuardNgin_Fixes::log() ) ) );
		}
		$start();
		slow_web( 60 );
		same( "$fix, never an answer: nothing is changed, and the next night when it is one that runs by itself", array( false, array(), 'https-files' === $fix ? 6 : 0 ), array( slow_all( $fix )[0], slow_settings(), slow_hours( $fix ) ) );
	}

	// WP Rocket.
	foreach ( array( array( array( 9 ), true, 0, 0 ), array( array( 9, 60 ), false, 1, 6 ), array( array( 60 ), false, 1, 6 ) ) as $n => list( $needs, $ok, $cdn, $hours ) ) {
		calm_rocket( CALM_CDN );
		slow_web( ...$needs );
		same( "RocketCDN, $n", array( $ok, $cdn, $hours ), array( slow_all( 'rocket-cdn-off' )[0], get_option( 'wp_rocket_settings' )['cdn'], slow_hours( 'rocket-cdn-off' ) ) );
	}
	calm_rocket( CALM_CDN );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 500, 'headers' => array(), 'body' => '' );
	};
	same( 'RocketCDN, an error before it: nothing is changed', array( false, 1, 1 ), array( slow_all( 'rocket-cdn-off' )[0], get_option( 'wp_rocket_settings' )['cdn'], preg_match( '~could not open the home page~', GuardNgin_Fixes::log()[0]['message'] ) ) );
	unset( $GLOBALS['server'] );
	$GLOBALS['template'] = 'Divi';
	$meta                = static function () {
		return array_map( static function ( $id ) {
			return metadata_exists( 'post', $id, GuardNgin_Rocket_Look::META ) ? get_post_meta( $id, GuardNgin_Rocket_Look::META, true ) : null;
		}, array( 4, 5, 6 ) );
	};
	foreach ( array( array( array( 9 ), true, array( '1', '1', '1' ), 0 ), array( array( 9, 9, 9, 60 ), false, array( null, '0', null ), 6 ), array( array( 60 ), false, array( null, '0', null ), 6 ), array( array( 1 ), false, array( null, '0', null ), 144 ) ) as $n => list( $needs, $ok, $want, $hours ) ) {
		calm_rocket( array( 'defer_all_js' => 1 ) );
		$GLOBALS['cleaned']  = array();
		$GLOBALS['postmeta'] = array( 5 => array( GuardNgin_Rocket_Look::META => '0' ) );
		$GLOBALS['server']   = static function ( $url ) use ( $n ) {
			$id = (int) substr( $url, strrpos( $url, '=' ) + 1 );
			// The last one: WP Rocket does not follow the setting.
			return array( 'code' => 200, 'headers' => array(), 'body' => 3 !== $n && '1' === get_post_meta( $id, GuardNgin_Rocket_Look::META, true ) ? '<script src="a.js">' : '<script src="a.js" data-rocket-defer defer>' );
		};
		calm_db(
			array(
				"post_type = 'et_pb_layout'" => array(),
				'SELECT DISTINCT p.ID'       => static function () {
					return array_values( array_filter( array( '4', '5', '6' ), static function ( $id ) {
						return '1' !== get_post_meta( (int) $id, GuardNgin_Rocket_Look::META, true );
					} ) );
				},
				"'et_header_layout'"         => '0',
			),
			static function () use ( $needs, $ok, $want, $hours, $meta, $n ) {
				slow_web( ...$needs );
				same( "galleries, $n", array( $ok, $want, $hours ), array( slow_all( 'gallery-defer', 20 )[0], $meta(), slow_hours( 'gallery-defer' ) ) );
			}
		);
	}
	unset( $GLOBALS['template'] );

	// The login keys. The first question is for the small file of WordPress behind forms. WP Rocket saves pages only with this.
	defined( 'WP_CACHE' ) || define( 'WP_CACHE', true );
	foreach ( array( array( array( 9 ), true, false, 0 ), array( array( 9, 9, 60 ), false, true, 6 ), array( array( 60 ), false, true, 6 ), array( array( 9, 9, 60, 9 ), false, true, 6 ) ) as $n => list( $needs, $ok, $on, $hours ) ) {
		keys_site();
		slow_web( ...$needs );
		$ajax            = $GLOBALS['ajax'];
		$GLOBALS['ajax'] = static function ( $url, $args ) use ( $ajax ) {
			$need              = count( $GLOBALS['needs'] ) > 1 ? array_shift( $GLOBALS['needs'] ) : $GLOBALS['needs'][0];
			$GLOBALS['slept'] += min( $need, $args['timeout'] );
			return $need > $args['timeout'] ? new WP_Error( 'x', 'cURL error 28: Operation timed out' ) : $ajax( $url, $args );
		};
		$timer = $GLOBALS['cron'][ KEYS_TIMER ];
		same( "login keys, $n", array( $ok, $on, $on ? $timer : null, $hours ), array( slow_all( 'aios-keys', 20 )[0], keys_on(), isset( $GLOBALS['cron'][ KEYS_TIMER ] ) ? $GLOBALS['cron'][ KEYS_TIMER ] : null, slow_hours( 'aios-keys' ) ) );
	}
	unset( $GLOBALS['server'] );
	$GLOBALS['options'] = $results;
} );

group( 'slow: what is left of a work that nobody goes on with', static function () {
	$keep = $GLOBALS['options'];
	$left = static function ( $ago, $busy ) {
		$GLOBALS['options'][ GuardNgin_Steps::OPTION ] = array( 'fix' => 'access-help', 'sum' => 'x', 'last' => GuardNgin_Htaccess::now() - $ago, 'gap' => 0, 'runs' => 4, 'open' => 'log', 'slow' => array( 0, 0 ), 'steps' => array(), 'busy' => $busy );
		GuardNgin_Steps::let_go();
		return isset( $GLOBALS['options'][ GuardNgin_Steps::OPTION ] );
	};
	same( 'left: killed a moment ago, killed long ago, waits for its next step, waited too long', array( false, false, true, false ), array( $left( 5, true ), $left( 700, true ), $left( 5, false ), $left( 700, false ) ) );
	$GLOBALS['options'] = $keep;
} );

unset( $GLOBALS['wp_filter'] ); // keys_site() ties it to the list of hooks, and the parts after this one fill both.
