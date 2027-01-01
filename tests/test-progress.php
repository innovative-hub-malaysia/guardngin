<?php
/**
 * Tests: a deletion that is at work says so, in History, on the Dashboard, in its point and in the list of plugins. And it does not wait
 * longer than it has to. lane clean-progress. Brings the part goes along.
 *
 * @package GuardNgin
 */

if ( ! function_exists( 'goes_site' ) ) {
	require __DIR__ . '/test-goes.php';
}
require_once GUARDNGIN_DIR . 'admin/class-guardngin-history.php';

/** A database in which a check has the lock. */
class Progress_Db extends Goes_Db {
	public function query( $q ) {
		return is_string( $q ) && false !== strpos( $q, "'guardngin_lock'" ) ? 0 : parent::query( $q );
	}
}

/** Stop the deletion of "Old Slider" in a step, as when the time of a request is up. Gives the key of the job. */
function progress_at( $step, $more = array() ) {
	$keys = array_keys( GuardNgin_Clean::jobs() );
	$at   = array( 'key' => end( $keys ), 'step' => $step, 'n' => 0, 'part' => 0, 'tries' => 0, 'time' => time() - 60, 'on' => time() );
	$GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] = array_merge( $at, $more );
	return $at['key'];
}

/** A line of the log for a job. */
function progress_line( $key, $more = array() ) {
	$line = array_merge( array( 'key' => 'progress0001', 'time' => time(), 'fix' => 'clean-' . GOES_OFF, 'by' => 'automatic', 'ok' => true, 'message' => 'GuardNgin is deleting Old Slider.', 'old' => array(), 'new' => array( 'job' => $key ), 'undone' => 0 ), $more );
	$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array( $line );
	return $line;
}

/** What a person reads in it. */
function progress_text( $html ) {
	$html = preg_replace( array( '~<span class="screen-reader-text">.*?</span>~', '~<button.*?</button>~', '~<svg.*?</svg>|<time.*?</time>~s' ), array( '', ' [Undo]', '' ), $html );
	return trim( preg_replace( '~\s+~', ' ', html_entity_decode( strip_tags( str_replace( '&ensp;', ' ', $html ) ), ENT_QUOTES ) ) );
}

/** A deletion that was begun and has its job, its place and its line. */
function progress_begin() {
	goes_ready();
	clean_kill( 'copy' );
	GuardNgin_Clean::start( GOES_OFF, true );
	GuardNgin_Clean::$pause = null;
}

group( 'progress: every step has its words, and only what is at work turns', static function () {
	progress_begin();
	same( 'begin: it has a job and a place', array( 1, 'copy' ), array( count( GuardNgin_Clean::jobs() ), $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'] ) );
	same( 'begin: the place knows when it was written', true, abs( time() - $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['on'] ) < 5 );
	$code = file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-clean.php' );
	preg_match_all( '~private static function step_(\w+)\(~', $code, $m );
	same( 'steps: each step of the engine has words', array(), array_diff( $m[1], array_keys( GuardNgin_Clean_Now::STEPS ) ) );
	same( 'steps: the control, a step without words is seen', array( 'new' ), array_values( array_diff( array( 'copy', 'new' ), array_keys( GuardNgin_Clean_Now::STEPS ) ) ) );
	$say = array();
	foreach ( array( 'pages' => 'Testing the website.', 'copy' => 'Making a copy.', 'test' => 'Testing once more.', 'drop' => 'Deleting.', 'build' => 'Making it again from the copy.', 'swap' => 'Putting it back.', 'other' => 'Working.' ) as $step => $text ) {
		$key  = progress_at( $step );
		$html = GuardNgin_History::one( progress_line( $key ) );
		$undo = in_array( $step, array( 'drop', 'build', 'swap' ), true ) ? '' : ' [Undo]';
		same( "history: $step", array( 'Delete the plugin Old Slider Working on it ' . $text . ' You can close this page.' . $undo, 1, 0, 1 ), array( progress_text( $html ), substr_count( $html, 'class="gn-turn"' ), substr_count( $html, 'Not finished' ), substr_count( $html, 'data-works="' . $key . ':run' . (int) ( '' !== $undo ) . ':progress0001"' ) ) );
	}
	same( 'history: no tick before the end', 0, substr_count( $html, GuardNgin_UI::ic( 'fixes' ) ) );
	$done = GuardNgin_History::one( progress_line( '' ) );
	same( 'history: the control, one that is done has the tick and no ring', array( 1, 0, 0 ), array( substr_count( $done, GuardNgin_UI::ic( 'fixes' ) ), substr_count( $done, 'gn-turn' ), substr_count( $done, 'data-works' ) ) );
	$css = file_get_contents( GUARDNGIN_DIR . 'assets/ui.css' );
	same( 'look: the ring turns only when somebody wants things to move', array( 1, 1 ), array( preg_match( '~prefers-reduced-motion: no-preference\) \{[^@]*\.gn-turn \{ animation~', $css ), preg_match_all( '~\.gn-turn \{[^}]*animation~', $css ) ) );
	goes_end();
} );

group( 'progress: what stopped says something else, and what waits too', static function () {
	progress_begin();
	$key  = progress_at( 'test', array( 'tries' => 2 ) );
	$line = progress_line( $key );
	same( 'stop: two times is no stop yet', 'run', GuardNgin_Clean_Now::all()[ $key ]['is'] );
	progress_at( 'test', array( 'tries' => 3 ) );
	$GLOBALS['cron'][ GuardNgin_Clean_Timer::HOOK ] = time() + 480;
	$html = GuardNgin_History::one( $line );
	same( 'stop: three times at the same step', array( 'Delete the plugin Old Slider Not finished It stopped several times at the same step: Testing once more. GuardNgin tries it again at ' . wp_date( 'H:i', time() + 480 ) . '. [Undo]', 0 ), array( progress_text( $html ), substr_count( $html, 'gn-turn' ) ) );
	progress_at( 'copy', array( 'on' => time() - 21 * MINUTE_IN_SECONDS ) );
	$GLOBALS['cron'][ GuardNgin_Clean_Timer::HOOK ] = time() - 5;
	same( 'stop: no sign of it for a long time', array( 'stop', true ), array( GuardNgin_Clean_Now::all()[ $key ]['is'], 0 === strpos( GuardNgin_Clean_Now::all()[ $key ]['say'], 'It has not gone on since ' ) ) );
	progress_at( 'copy', array( 'on' => time() - 11 * MINUTE_IN_SECONDS ) );
	same( 'stop: a pause for visitors is no stop', 'run', GuardNgin_Clean_Now::all()[ $key ]['is'] );
	$at = progress_at( 'copy' );
	unset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['on'] );
	same( 'stop: a place of the version before has no such note', 'run', GuardNgin_Clean_Now::all()[ $at ]['is'] );
	// A second one behind it.
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ]['c1111111'] = array( 'slug' => 'wordfence', 'state' => 'wait', 'made' => time(), 'plugins' => array() ) + $GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ];
	$all = GuardNgin_Clean_Now::all();
	same( 'wait: it says for what, and Undo is there', array( 'wait', 'It begins when GuardNgin is done with the one before.', true ), array( $all['c1111111']['is'], $all['c1111111']['say'], $all['c1111111']['undo'] ) );
	$html = GuardNgin_History::one( progress_line( 'c1111111', array( 'key' => 'progress0002' ) ) );
	same( 'wait: its line has the button', array( 1, 1 ), array( substr_count( $html, 'data-do="undo"' ), substr_count( $html, 'data-works="c1111111:wait1:progress0002"' ) ) );
	$keep = $GLOBALS['options'];
	$r    = GuardNgin_Clean::undo( progress_line( 'c1111111' ) );
	same( 'wait: Undo while another one is at work, and it does not begin', array( true, 'It had not begun. Nothing was deleted.', array( $key ), $keep[ GuardNgin_Clean_Timer::AT ] ), array( $r['ok'], $r['message'], array_keys( GuardNgin_Clean::jobs() ), $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ) );
	progress_line( 'c1111111', array( 'undone' => time() ) );
	same( 'wait: after Undo its line does not say that it is at work', array( 0, 1 ), array( substr_count( GuardNgin_History::one( GuardNgin_Fixes::log()[0] ), 'GuardNgin is deleting' ), substr_count( GuardNgin_History::one( GuardNgin_Fixes::log()[0] ), 'Taken back</span>' ) ) );
	same( 'wait: another open page hears that it stays', 1, preg_match( '~ stays\.$~', GuardNgin_Works::news( 'c1111111:wait1:progress0001', false )['end'][0] ) );
	$GLOBALS['options'] = $keep;
	same( 'wait: it is not at work yet', array( 0, 0 ), array( strpos( $all['c1111111']['title'], 'GuardNgin will delete ' ), strpos( $all[ $key ]['title'], 'GuardNgin is deleting ' ) ) );
	same( 'wait: what is at work comes first', array( $key, 'c1111111' ), array_keys( $all ) );
	same( 'wait: nothing turns', 0, substr_count( GuardNgin_Works::flag( $all['c1111111'] ), 'gn-turn' ) );
	goes_end();
} );

group( 'progress: a person stops one that waits', static function () {
	// join 1517: its point is there again at once with its button, GuardNgin does not begin with it again, and the button works.
	goes_ready( array( 'second/second.php' => 'Second' ) );
	$second = GuardNgin_Goes::slug( 'plugin', 'second' );
	$point  = static function () use ( $second ) {
		$all = array_column( GuardNgin_Runner::results()['updates']['items'], null, 'id' );
		$p   = isset( $all[ GuardNgin_Goes::ID . $second ] ) ? $all[ GuardNgin_Goes::ID . $second ] : array( 'status' => '', 'title' => '', 'fix' => '' );
		return array( $p['status'], $p['title'], $p['fix'] );
	};
	$check  = static function () {
		$GLOBALS['options'][ GuardNgin_Runner::RESULTS ]['updates'] = array( 'time' => time(), 'items' => GuardNgin_Goes::items() );
	};
	$check();
	same( 'stop: the control, it would go now', array( 'fix', 'clean-' . $second ), array( $point()[0], $point()[2] ) );
	clean_kill( 'copy' );
	GuardNgin_Fixes::apply( 'clean-' . GOES_OFF, 'automatic' );
	GuardNgin_Clean::$pause = null;
	$r    = GuardNgin_Fixes::apply( 'clean-' . $second, 'automatic' );
	$line = array_slice( GuardNgin_Fixes::log(), -1 )[0];
	same( 'stop: the second one waits', array( true, 'clean-' . $second, array( 'run', 'wait' ) ), array( $r['ok'], $line['fix'], array_column( GuardNgin_Clean::jobs(), 'state' ) ) );
	$at = $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ];
	$r  = GuardNgin_Fixes::undo( $line['key'] );
	same( 'stop: it does not begin, and the other one goes on', array( true, 'It had not begun. Nothing was deleted.', $at ), array( $r['ok'], $r['message'], $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ) );
	same( 'stop: its point has the button at once', array( 'info', 'Second stays for now', 'clean-' . $second ), $point() );
	$say = GuardNgin_Words::look( GuardNgin_Goes::ID . $second, $point()[1] );
	same( 'stop: the page has words for it', array( true, 'Second stays for now', 'The details say why. GuardNgin deleted nothing, and the website works as before.' ), array( $say['known'], $say['text'], $say['means'] ) );
	goes_on();
	// The next rounds.
	$check();
	for ( $n = 0; $n < 9 && null !== GuardNgin_Fixes::next(); $n++ ) {
		goes_on();
	}
	same( 'stop: GuardNgin does not delete it by itself, and the other one is gone', array( true, false ), array( goes_is( 'plugins/second' )[0], goes_is( 'plugins/old-slider' )[0] ) );
	$r = GuardNgin_Fixes::apply( 'clean-' . $second, 'tester' );
	goes_on();
	same( 'stop: the button still works', array( true, false ), array( $r['ok'], goes_is( 'plugins/second' )[0] ) );
	goes_end();
	// What an old plugin left behind.
	$has = array( 'tables' => array( 'ab_x' ), 'folders' => array(), 'options' => array(), 'jobs' => array() );
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array( 'clean-yarpp' => array( 'why' => 'undone', 'time' => time(), 'message' => '', 'until' => 0 ) );
	$p = GuardNgin_Clean_Look::item( 'yarpp', $has );
	same( 'stop: also what an old plugin left behind keeps its button', array( 'info', 'clean-yarpp' ), array( $p['status'], $p['fix'] ) );
	$GLOBALS['options'] = array();
} );

group( 'progress: the Dashboard, the point and the list of plugins say the same', static function () {
	progress_begin();
	$key = progress_at( 'pages' );
	same( 'card: one row', array( 'GuardNgin is deleting Old Slider Working on it Testing the website. You can close this page.', 1 ), array( progress_text( GuardNgin_Works::card() ), substr_count( GuardNgin_Works::card(), 'class="gn-row"' ) ) );
	same( 'point: of this plugin, and of no other', array( 'Testing the website. Working on it', '' ), array( progress_text( GuardNgin_Works::point( GuardNgin_Goes::ID . GOES_OFF ) ), GuardNgin_Works::point( GuardNgin_Goes::ID . 'theme-old-look' ) ) );
	same( 'plugins: its row says it, and no other', array( array( 'Version 1.2', '<strong>GuardNgin is deleting this plugin</strong>' ), array( 'Version 1.2' ) ), array( GuardNgin_Admin::plugin_row( array( 'Version 1.2' ), 'old-slider/old-slider.php' ), GuardNgin_Admin::plugin_row( array( 'Version 1.2' ), 'other/other.php' ) ) );
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ]['c1111111'] = array( 'slug' => 'wordfence', 'state' => 'wait', 'plugins' => array( 'second/second.php' ) ) + $GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ];
	same( 'plugins: one that waits is not at work yet', array( '<strong>GuardNgin will delete this plugin</strong>' ), GuardNgin_Admin::plugin_row( array(), 'second/second.php' ) );
	unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ]['c1111111'] );
	progress_at( 'back' );
	same( 'plugins: on its way back', array( '<strong>GuardNgin is putting this plugin back</strong>' ), GuardNgin_Admin::plugin_row( array(), 'old-slider/old-slider.php' ) );
	same( 'card: on its way back', 'GuardNgin is putting Old Slider back Working on it Putting it back. You can close this page.', progress_text( GuardNgin_Works::card() ) );
	GuardNgin_Clean::$pause = null;
	unset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] );
	same( 'plugins: nothing is at work', array( 'x' ), GuardNgin_Admin::plugin_row( array( 'x' ), 'old-slider/old-slider.php' ) );
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['state'] = 'done';
	same( 'card: nothing is at work', array( '', array() ), array( GuardNgin_Works::card(), GuardNgin_Clean_Now::all() ) );
	goes_end();
} );

group( 'progress: an open page hears what is new, and only that', static function () {
	progress_begin();
	$key = progress_at( 'copy' );
	progress_line( $key );
	$was = "$key:run1:progress0001";
	$n   = GuardNgin_Works::news( $was, false );
	same( 'news: the same state has only its words', array( array( $key => 'Making a copy.' ), array(), array(), false ), array_values( $n ) );
	progress_at( 'drop' );
	$n = GuardNgin_Works::news( $was, false );
	same( 'news: Undo goes away, so it is a new line', array( array(), 1, 0 ), array( $n['say'], substr_count( $n['rows'][ $key ], "$key:run0:progress0001" ), substr_count( $n['rows'][ $key ], 'data-do="undo"' ) ) );
	$n = GuardNgin_Works::news( $was, true );
	same( 'news: the Dashboard comes anew', array( array(), true ), array( $n['rows'], $n['board'] ) );
	same( 'news: one that the Dashboard does not know', true, GuardNgin_Works::news( '', true )['board'] );
	// The end, good and bad.
	unset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] );
	$jobs = $GLOBALS['options'][ GuardNgin_Clean::JOBS ];
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['state'] = 'done';
	progress_line( $key, array( 'message' => 'Old Slider 1.2 is deleted. A copy stays for 30 days.' ) );
	$n = GuardNgin_Works::news( $was, false );
	same( 'news: the end', array( 'Old Slider 1.2 is deleted A copy stays for 30 days. [Undo]', array( 'Old Slider 1.2 is deleted.' ), 0 ), array( progress_text( $n['rows'][ $key ] ), $n['end'], substr_count( $n['rows'][ $key ], 'data-works' ) ) );
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ] = array();
	progress_line( '', array( 'ok' => false, 'message' => 'Nothing was deleted: it is still in use. Look at it.', 'new' => array() ) );
	$n = GuardNgin_Works::news( $was, false );
	same( 'news: an end that did not work has its line too, although the job is not in it any more', array( 'Delete the plugin Old Slider Did not work Nothing was deleted: it is still in use. Look at it.', array( 'Nothing was deleted: it is still in use.' ) ), array( progress_text( $n['rows'][ $key ] ), $n['end'] ) );
	progress_line( $key, array( 'undone' => time() ) );
	same( 'news: the end of Undo', array( 'Old Slider is back.' ), GuardNgin_Works::news( $was, false )['end'] );
	same( 'news: what nobody sends', array( array(), array(), array(), false ), array_values( GuardNgin_Works::news( "<b>,$key,x:run1:y,$key:run1:a\"b", false ) ) );
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ] = $jobs;
	goes_end();
} );

group( 'progress: the next piece comes soon, and never beside another one', static function () {
	$keep = isset( $GLOBALS['stub_timer'] ) ? $GLOBALS['stub_timer'] : null;
	$next = static function () {
		return isset( $GLOBALS['cron'][ GuardNgin_Clean_Timer::HOOK ] ) ? $GLOBALS['cron'][ GuardNgin_Clean_Timer::HOOK ] - time() : null;
	};
	$is   = static function ( $seconds, $want ) {
		return null !== $seconds && abs( $seconds - $want ) <= 1;
	};
	goes_ready();
	GuardNgin_Job::clock( 0 );
	GuardNgin_Clean::start( GOES_OFF, true );
	GuardNgin_Job::clock( null );
	same( 'click: there is more to do, and it does not wait for two minutes', array( true, true ), array( isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ), $is( $next(), 5 ) ) );
	// A check has the lock.
	$db              = $GLOBALS['wpdb'];
	$GLOBALS['wpdb'] = new Progress_Db();
	$at              = $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ];
	GuardNgin_Clean::work();
	same( 'lock: nothing is done beside a check, and it comes again soon', array( $at, true ), array( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ], $is( $next(), 20 ) ) );
	$GLOBALS['wpdb'] = $db;
	// join 1517: the website still rests from the last question. That is no try.
	GuardNgin_Pace::answered( 30, true );
	$from = GuardNgin_Job::$from;
	GuardNgin_Job::$from = GuardNgin_Rules::now();
	GuardNgin_Clean::work();
	same( 'rest: nothing is done and nothing is counted, and it comes when the rest is over', array( $at, true ), array( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ], $is( $next(), 30 ) ) );
	GuardNgin_Job::$from = $from;
	rested();
	// Without progress it is not asked again at once.
	$GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['tries'] = 1;
	$soon = new ReflectionMethod( 'GuardNgin_Clean', 'soon' );
	PHP_VERSION_ID < 80100 && $soon->setAccessible( true );
	$GLOBALS['stub_timer'] = true;
	$folder                = GuardNgin_Lock::$folder;
	GuardNgin_Lock::$folder = WP_CONTENT_DIR;
	GuardNgin_Lock::leave_pool();
	$soon->invoke( null );
	same( 'chain: no progress, no call', array( true, false ), array( $is( $next(), 20 ), GuardNgin_Lock::pooled() ) );
	// This request did not get further, and nobody counted it as a try.
	$GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['tries'] = 0;
	$spot = new ReflectionMethod( 'GuardNgin_Clean', 'spot' );
	PHP_VERSION_ID < 80100 && $spot->setAccessible( true );
	$here = $spot->invoke( null );
	$soon->invoke( null, 20, $here );
	same( 'chain: it only waited, no call', array( true, false ), array( $is( $next(), 20 ), GuardNgin_Lock::pooled() ) );
	// A slow website: also after a click it has its twenty seconds, and it never calls itself.
	$GLOBALS['options'][ GuardNgin_Pace::OPTION ] = array( 6, 6, 6 );
	$soon->invoke( null, 5, 'before' );
	same( 'chain: a slow website, no call', array( true, false ), array( $is( $next(), 20 ), GuardNgin_Lock::pooled() ) );
	$GLOBALS['options'][ GuardNgin_Pace::OPTION ] = array( 2, 2, 2 );
	$soon->invoke( null, 20, 'before' );
	same( 'chain: the control, it got further on a fast one', array( true, true ), array( $is( $next(), GuardNgin_Schedule::BREATH ), GuardNgin_Lock::pooled() ) );
	GuardNgin_Lock::leave_pool();
	// join 1517: a fast website whose last question had no answer has a long rest. It does not call itself only to hear that.
	GuardNgin_Pace::answered( 30, true );
	$from                = GuardNgin_Job::$from;
	GuardNgin_Job::$from = GuardNgin_Rules::now();
	$GLOBALS['options'][ GuardNgin_Pace::OPTION ] = array( 2, 2, 2 );
	$soon->invoke( null, 20, 'before' );
	same( 'chain: a long rest, no call, and it begins after it', array( true, false ), array( $is( $next(), 30 ), GuardNgin_Lock::pooled() ) );
	GuardNgin_Job::$from = $from;
	rested();
	// A second one waits behind it: the first comes to its end, and the next piece follows this request.
	foreach ( array( 'free' => array( '', true ), 'another website of this server is at work' => array( time() + 30 . '|another', false ) ) as $what => $x ) {
		goes_ready();
		GuardNgin_Lock::$folder = WP_CONTENT_DIR;
		$GLOBALS['stub_timer']  = false;
		GuardNgin_Job::clock( 0 );
		GuardNgin_Clean::start( GOES_OFF, true );
		GuardNgin_Clean::start( 'theme-old-look', true );
		GuardNgin_Job::clock( null );
		same( "chain, $what: two of them", array( 'run', 'wait' ), array_column( GuardNgin_Clean::jobs(), 'state' ) );
		GuardNgin_Lock::pool();
		GuardNgin_Lock::leave_pool();
		$file = current( glob( WP_CONTENT_DIR . '/guardngin-*.lock' ) );
		file_put_contents( $file, $x[0] );
		$GLOBALS['stub_timer'] = true;
		GuardNgin_Clean::work();
		same( "chain, $what: one is done, the other one comes " . ( $x[1] ? 'after a breath' : 'with the next visitor' ), array( array( 'done', 'wait' ), true, $x[1] ), array( array_column( GuardNgin_Clean::jobs(), 'state' ), $is( $next(), $x[1] ? GuardNgin_Schedule::BREATH : 20 ), GuardNgin_Lock::pooled() ) );
		GuardNgin_Lock::leave_pool();
	}
	// The last one is done: nothing calls any more.
	file_put_contents( $file, '' );
	GuardNgin_Clean::work();
	same( 'chain: at the end nothing calls any more', array( array( 'done', 'done' ), true, false ), array( array_column( GuardNgin_Clean::jobs(), 'state' ), $next() > HOUR_IN_SECONDS, GuardNgin_Lock::pooled() ) );
	GuardNgin_Lock::leave_pool();
	GuardNgin_Lock::$folder = $folder;
	goes_end();
	$GLOBALS['stub_timer'] = $keep;
} );
