<?php
/**
 * The saved pages go once for all repairs of a round. lane 155. Uses the invented websites of test-output.php and test-calm.php.
 *
 * @package GuardNgin
 */

function_exists( 'output_site' ) || require_once __DIR__ . '/test-output.php';
function_exists( 'calm_rocket' ) || require_once __DIR__ . '/test-calm.php';
require_once __DIR__ . '/rocket.php';

/** A website with WP Rocket and two saved pages, in a new request. */
function once_site( $options = array() ) {
	request();
	$GLOBALS['options'] = $options + array( 'show_on_front' => 'page', 'page_on_front' => '7', 'guardngin_breaks' => array( 'fine' => time() ) );
	$GLOBALS['cron']    = array();
	$GLOBALS['steps']   = array();
	$GLOBALS['stop_at'] = 0;
	$GLOBALS['saved']   = array( '/' => 'old', '/about/' => 'old' );
	GuardNgin_Output::init();
}

/** How often was the page cache emptied, and in how many seconds does the timer do it (0 = there is none)? */
function once_is() {
	$at = wp_next_scheduled( GuardNgin_Once::TIMER );
	return array( count( array_keys( $GLOBALS['steps'], 'pages', true ) ), $at ? $at - time() : 0 );
}

/** These switches change, as in an automatic fix of a round. */
function once_change( $whats ) {
	GuardNgin_Once::$round = true;
	foreach ( $whats as $what ) {
		update_option( GuardNgin_Output::SWITCHES[ $what ], '1' );
	}
	GuardNgin_Once::$round = false;
}

group( 'once: several repairs, and the page cache is emptied one time', static function () {
	same( 'the mark has one name', GuardNgin_Output::DUE, GuardNgin_Once::TIMER );
	once_site();
	update_option( GuardNgin_Output::SWITCHES['https'], '1' );
	same( 'outside of a round: at once', array( 1, 0 ), once_is() );
	once_site();
	same( 'nothing to do at the end', array( true, array( 0, 0 ) ), array( GuardNgin_Once::end(), once_is() ) );
	once_change( array( 'https', 'access', 'robot' ) );
	list( $n, $in ) = once_is();
	same( 'three repairs: not yet, and a timer', array( 0, true ), array( $n, $in > 1000 && $in <= GuardNgin_Once::WAIT ) );
	same( 'the end of the round: once', array( true, array( 1, 0 ), array() ), array( GuardNgin_Once::end(), once_is(), $GLOBALS['saved'] ) );
	GuardNgin_Once::end();
	same( 'not again', array( 1, 0 ), once_is() );

	// Nobody comes to the end of the round.
	once_site();
	once_change( array( 'https', 'access' ) );
	unset( $GLOBALS['cron'][ GuardNgin_Once::TIMER ] );
	do_action( GuardNgin_Once::TIMER );
	same( 'the timer does it', array( 1, 0 ), once_is() );

	// PHP stops while the pages are deleted: a later request does the rest, see finish_clearing().
	once_site();
	once_change( array( 'https' ) );
	$GLOBALS['stop_at'] = 1;
	GuardNgin_Once::end();
	same( 'PHP stopped in it: the mark for the next request is there', true, (bool) get_option( GuardNgin_Schedule::CLEARING ) );
	$GLOBALS['stop_at'] = 0;

	// The timer cannot be set.
	once_site();
	$GLOBALS['stub_refuse'] = GuardNgin_Once::TIMER;
	once_change( array( 'https' ) );
	unset( $GLOBALS['stub_refuse'] );
	same( 'no timer: at once', array( 1, 0 ), once_is() );

	// Something else has emptied the cache meanwhile.
	once_site();
	once_change( array( 'https' ) );
	do_action( 'rocket_after_clean_domain', 'de' );
	same( 'only the pages of one language went: the mark stays', true, once_is()[1] > 0 );
	GuardNgin_Fixes::rocket_pages();
	same( 'all went: nothing is left to do', array( 1, 0 ), once_is() );
	GuardNgin_Once::end();
	same( 'and the end does nothing more', array( 1, 0 ), once_is() );
} );

group( 'once: when it has to wait', static function () {
	once_site();
	once_change( array( 'https' ) );
	update_option( 'guardngin_breaks', array( 'seen' => time() - 60, 'code' => 500 ) );
	same( 'the website breaks off: the saved pages stay, and the round ends', array( true, 2 ), array( GuardNgin_Once::end(), count( $GLOBALS['saved'] ) ) );
	same( 'tomorrow again', true, once_is()[1] > DAY_IN_SECONDS - 60 );
	update_option( 'guardngin_breaks', array( 'seen' => time() - 2 * HOUR_IN_SECONDS, 'code' => 500 ) );
	GuardNgin_Once::end();
	same( 'the next round is fine: now', array( 1, 0 ), once_is() );
	same( 'and nothing is left of the waiting', false, get_option( GuardNgin_Once::SINCE ) );

	// It breaks off every day.
	once_site();
	once_change( array( 'https' ) );
	$days = array();
	for ( $day = 0; $day < 4; $day++ ) {
		update_option( 'guardngin_breaks', array( 'seen' => time() - 60, 'code' => 500 ) );
		GuardNgin_Once::end();
		GuardNgin_Once::end(); // Somebody presses the button once more on the same day: that is no other time.
		$days[] = once_is()[0];
		get_option( GuardNgin_Once::SINCE ) && update_option( GuardNgin_Once::SINCE, get_option( GuardNgin_Once::SINCE ) - DAY_IN_SECONDS );
	}
	same( 'put off three times, then the pages go all the same', array( array( 0, 0, 0, 1 ), false ), array( $days, get_option( GuardNgin_Once::SINCE ) ) );
	once_site();
	update_option( GuardNgin_Once::SINCE, time() - 9 * DAY_IN_SECONDS );
	GuardNgin_Output::fresh();
	same( 'somebody else emptied the cache: the waiting is over too', false, get_option( GuardNgin_Once::SINCE ) );

	once_site();
	once_change( array( 'https' ) );
	GuardNgin_Job::$from = GuardNgin_Rules::now() - GuardNgin_Job::END + 3;
	same( 'too little time in this request: the next one', array( false, 0 ), array( GuardNgin_Once::end(), once_is()[0] ) );
	same( 'the page is closed now: the timer comes in a minute', true, once_is()[1] > 0 && once_is()[1] <= 60 );
	same( 'the next request has no more time: it does it all the same', array( true, array( 1, 0 ) ), array( GuardNgin_Once::end(), once_is() ) );
	GuardNgin_Job::$from = null;
} );

group( 'once: a round with a real fix', static function () {
	$fill  = str_repeat( '<p>text</p>', 50 );
	$pages = array( '/' => '<html><img src="http://www.example.com/a.jpg">' . $fill . '</html>', '/about/' => '<html><img src="http://example.com/b.jpg">' . $fill . '</html>' );
	$start = static function () use ( $pages ) {
		once_site();
		$item = array( 'step' => 'x', 'files' => array( 'http://www.example.com/a.jpg' ), 'pages' => array( 'https://www.example.com/about/' ) ) + GuardNgin_Tools::item( 'content-http', 'fix', 'x', '', 'https-files' );
		update_option( GuardNgin_Runner::RESULTS, array( 'content' => array( 'time' => time(), 'seconds' => 1, 'items' => array( $item ) ) ) );
		output_site( $pages );
		$GLOBALS['saved'] = $pages;
		$GLOBALS['steps'] = array();
	};
	$start();
	$parts = GuardNgin_Fixes::next();
	$log   = GuardNgin_Fixes::log();
	$last  = end( $log );
	same( 'done, and its check comes again', array( 'https-files', true, array( 'content:x' ) ), array( $last['fix'], $last['ok'], $parts ) );
	same( 'the saved pages are the old ones until the end, and the line says nothing of it', array( 0, $pages['/'], false ), array( once_is()[0], $GLOBALS['saved']['/'], strpos( $last['message'], 'saved pages' ) ) );
	same( 'no other fix: the end', array( null, array( 1, 0 ) ), array( GuardNgin_Fixes::next(), once_is() ) );
	same( 'the mark for a round is off', false, GuardNgin_Once::$round );
	$start();
	$r = GuardNgin_Fixes::apply( 'https-files', 'anna' );
	same( 'a person starts it: at once', array( true, array( 1, 0 ) ), array( $r['ok'], once_is() ) );
	$GLOBALS['server'] = null;
} );

group( 'once: what has to empty the cache itself', static function () {
	same( 'it comes last', array( 'https-files', 'hsts', 'rocket-lists', 'rocket-bloat' ), GuardNgin_Breaks::order( array( 'rocket-bloat', 'https-files', 'rocket-lists', 'hsts' ) ) );
	once_site();
	once_change( array( 'https', 'access' ) );
	GuardNgin_Once::$round = true;
	GuardNgin_Fixes::do_rocket_bloat( true, false );
	GuardNgin_Once::$round = false;
	same( 'its files are gone, so the pages go at once, and nothing is left for the end', array( 0, 0 ), array( count( $GLOBALS['saved'] ), once_is()[1] ) );

	// More pages with a gallery than WP Rocket should clear one by one.
	$ids  = range( 1, 25 );
	$old  = array( 'pages' => array_fill_keys( $ids, null ) );
	$new  = array( 'pages' => $ids, 'see' => array( 3, 4 ) );
	$look = static function () {
		$GLOBALS['template'] = 'Divi';
		calm_rocket( array( 'defer_all_js' => 1 ) );
		$GLOBALS['cleaned']  = array();
		$GLOBALS['postmeta'] = array();
		$GLOBALS['cron']     = array();
		$GLOBALS['steps']    = array();
		$GLOBALS['saved']    = array( '/' => 'old' );
	};
	$look();
	GuardNgin_Once::$round = true;
	$r                     = GuardNgin_Rocket_Look::gallery_finish( $old, $new, false );
	GuardNgin_Once::$round = false;
	same( 'galleries: only the pages of its own test at once', array( true, array( 3, 4 ), 0, true ), array( $r['ok'], $GLOBALS['cleaned'], once_is()[0], once_is()[1] > 0 ) );
	$look();
	$r = GuardNgin_Rocket_Look::gallery_finish( $old, $new, false );
	same( 'galleries: a person starts it', array( true, array(), array( 1, 0 ) ), array( $r['ok'], $GLOBALS['cleaned'], once_is() ) );
	$GLOBALS['server']   = null;
	$GLOBALS['template'] = '';
	$GLOBALS['options']  = array();
	request();
} );
