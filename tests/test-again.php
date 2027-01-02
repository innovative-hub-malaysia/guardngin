<?php
/**
 * Tests of GuardNgin_Again: what is open is looked at again about once an hour, and when somebody opens the page.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/checks/errors.php';
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts() {
		return array();
	}
}

/**
 * Results with these points, as a round has kept them.
 *
 * @param array $items Items with step and time.
 * @param int   $ago   Age of the round.
 */
function again_kept( $items, $ago = 7200 ) {
	$all = array();
	foreach ( $items as $i ) {
		$all[ explode( '-', $i['id'] )[0] ][] = $i;
	}
	update_option( GuardNgin_Runner::RESULTS, array_map( static function ( $list ) use ( $ago ) {
		return array( 'time' => time() - $ago, 'seconds' => 1, 'items' => $list, 'version' => GUARDNGIN_VERSION );
	}, $all ) );
}

/** Nothing of these tests stays. */
function again_clean() {
	foreach ( array( GuardNgin_Runner::RESULTS, GuardNgin_Runner::HISTORY, GuardNgin_Runner::ROUND, GuardNgin_Events::OPTION, GuardNgin_Again::OPTION, GuardNgin_Job::OPTION ) as $name ) {
		delete_option( $name );
	}
	unset( $GLOBALS['cron'][ GuardNgin_Again::HOOK ] );
	is_file( ABSPATH . 'error_log' ) && unlink( ABSPATH . 'error_log' );
}

group( 'again: which points', static function () {
	$t    = 'GuardNgin_Tools';
	$A    = 'GuardNgin_Again';
	$item = static function ( $id, $step, $ago, $more = array(), $status = 'ask' ) use ( $t ) {
		return $more + $t::item( $id, $status, 'x' ) + array( 'step' => $step, 'time' => time() - $ago );
	};
	again_clean();
	again_kept( array( $item( 'errors-php', 'logs', 7200 ), $item( 'security-ssl', 'website', 9000 ), $item( 'security-response', 'response', 7200, array(), 'ok' ), $item( 'files-core-changed', 'core', 7200 ), $item( 'email-spf', 'run', 7200 ), $item( 'content-tests', 'tests', 60 ), $item( 'settings-search', 'run', 7200, array( 'unknown' => 'never' ) ) ) );
	same( 'again: what found something and is cheap, the oldest first', array( 'security:website', 'errors:logs' ), array_keys( $A::open( 600 ) ) );
	same( 'again: also the new ones when nobody asks for an age', array( 'security:website', 'errors:logs', 'content:tests' ), array_keys( $A::open() ) );
	update_option( $A::OPTION, array( 'security:website' => time() - 60 ) );
	same( 'again: a point can keep its old time, the look counts', array( 'errors:logs' ), array_keys( $A::open( 600 ) ) );
	$GLOBALS['options']['guardngin_settings'] = array( 'ignored' => array( 'errors-php' ) );
	same( 'again: not what a person ignores', array(), array_keys( $A::open( 600 ) ) );
	unset( $GLOBALS['options']['guardngin_settings'] );
	again_clean();
	again_kept( array( $item( 'pictures-space', 'progress', 7200, array( 'now' => true ) ) ) );
	same( 'again: a full disk, so the point goes when there is space again', array( 'pictures:progress' ), array_keys( $A::open( 600 ) ) );
	again_clean();
	// Every step in the list is real, and none of them walks through all files or asks another server.
	$bad = array();
	foreach ( $A::STEPS as $id => $steps ) {
		$bad = array_merge( $bad, array_diff( $steps, GuardNgin_Runner::steps( $id ) ) );
	}
	same( 'again: steps that exist', array(), $bad );
	again_clean();
} );

group( 'again: what waits, also when it is calm', static function () {
	$t    = 'GuardNgin_Tools';
	$A    = 'GuardNgin_Again';
	$R    = 'GuardNgin_Runner';
	$keep = get_option( 'updraft_backup_history' );
	$wait = static function ( $id, $step, $waits, $status = 'info' ) use ( $t ) {
		return array( array( 'waits' => $waits ) + $t::item( $id, $status, 'x' ) + array( 'step' => $step, 'time' => time() - 7200 ) );
	};
	$is = static function ( $items ) use ( $A, $R ) {
		again_clean();
		$all = implode( ' ', $R::parts( 'daily' ) );
		again_kept( $items );
		$A::plan();
		$new = implode( ' ', array_diff( $R::parts( 'daily' ), explode( ' ', $all ) ) );
		return array( array_keys( $A::open( 600 ) ), $new, (bool) wp_next_scheduled( $A::HOOK ) );
	};
	$no = array( array(), '', false );
	delete_option( 'updraft_backup_history' );
	same( 'wait: a calm point alone does nothing', $no, $is( $wait( 'security-other', 'aios', null ) ) );
	same( 'wait: each hour, and each night in its place, not at the end', array( array( 'security:aios' ), 'security:users,settings,loaders,aios,home_page,response,includes,logins,https,suspect' /* lane 170 */, true ), $is( $wait( 'security-other', 'aios', true ) ) );
	same( 'wait: a day that has not come', $no, $is( $wait( 'security-other', 'aios', array( 'until' => time() + 600 ) ) ) );
	same( 'wait: and then', array( 'security:aios' ), $is( $wait( 'security-other', 'aios', array( 'until' => time() ) ) )[0] );
	same( 'wait: a step that reads many files, only in the night, and at the end', array( array(), 'housekeeping:removed', false ), $is( $wait( 'housekeeping-gone', 'removed', array( 'until' => time() ) ) ) );
	same( 'wait: for a backup, and there is none', $no, $is( $wait( 'housekeeping-wait', 'known_files', array( 'backup' => 0 ) ) ) );
	same( 'wait: something else is in the field', $no, $is( $wait( 'security-other', 'aios', array( 'x' => 1 ) ) ) );
	same( 'wait: a step that is there every night is there once', '', $is( $wait( 'cache-others', 'others', true ) )[1] );
	$GLOBALS['options']['guardngin_settings'] = array( 'ignored' => array( 'security-other' ) );
	same( 'wait: not what a person ignores', $no, $is( $wait( 'security-other', 'aios', true ) ) );
	unset( $GLOBALS['options']['guardngin_settings'] );
	// The timer looks, and then the point does not wait any more.
	again_clean();
	again_kept( $wait( 'errors-timer', 'timer', true ) );
	$GLOBALS['cron']['x'] = time() + 600;
	$was                  = $A::mark();
	$A::timer();
	same( 'wait: the timer has looked, the page knows it, and no timer is left', array( 'ok', true, false ), array( $R::results()['errors']['items'][0]['status'], $was !== $A::mark(), (bool) wp_next_scheduled( $A::HOOK ) ) );
	unset( $GLOBALS['cron']['x'] );
	again_clean();
	$keep && update_option( 'updraft_backup_history', $keep );
} );

group( 'again: the timer', static function () {
	$t    = 'GuardNgin_Tools';
	$A    = 'GuardNgin_Again';
	$R    = 'GuardNgin_Runner';
	$next = static function () use ( $A ) {
		$at = wp_next_scheduled( $A::HOOK );
		return $at ? (int) round( ( $at - time() ) / 60 ) : null;
	};
	$bad  = $t::item( 'errors-timer', 'ask', 'The timer of WordPress is late: 3 days' ) + array( 'step' => 'timer', 'time' => time() - 7200 );
	again_clean();
	again_kept( array( array( 'status' => 'ok' ) + $bad ) );
	$A::plan();
	same( 'timer: nothing is open, no timer', null, $next() );
	again_kept( array( $bad ) );
	$A::plan();
	same( 'timer: in an hour', 60, $next() );
	$GLOBALS['cron'][ $A::HOOK ] = time() + 600;
	$A::plan();
	same( 'timer: an earlier one stays', 10, $next() );

	// It is repaired: the jobs of the timer in these tests are not late.
	update_option( $R::HISTORY, array( array( 'time' => time() - 7200, 'kind' => 'daily', 'counts' => array(), 'problems' => array( 'errors-timer' => $bad['title'] ), 'new' => array(), 'solved' => array() ) ) );
	$GLOBALS['cron']['x'] = time() + 600;
	$round                = $R::results()['errors']['time'];
	$A::timer();
	$now = $R::results()['errors'];
	same( 'timer: the point is good now', array( 'ok', 'errors-timer' ), array( $now['items'][0]['status'], $now['items'][0]['id'] ) );
	same( 'timer: the round keeps its time, the part has its own', array( $round, true ), array( $now['time'], $now['part'] >= time() - 5 ) );
	$e = GuardNgin_Events::all( 0, 5 );
	same( 'timer: a line in History, no round', array( 1, 'solved', 'errors-timer', 1 ), array( count( $e ), $e[0]['type'], $e[0]['id'], count( $R::history() ) ) );
	same( 'timer: nothing is open any more, no timer', null, $next() );
	$R::finish( 'daily' );
	same( 'timer: the night does not say it a second time', array( 1, array() ), array( count( GuardNgin_Events::all( 0, 5 ) ), $R::history()[1]['solved'] ) );

	// Solved in the day, and there again in the night: that is news.
	again_clean();
	update_option( $R::HISTORY, array( array( 'time' => time() - 7200, 'kind' => 'daily', 'counts' => array(), 'problems' => array( 'errors-timer' => $bad['title'] ), 'new' => array(), 'solved' => array() ) ) );
	GuardNgin_Events::add( 'solved', 'errors-timer', 'info', 'x' );
	again_kept( array( $bad ) );
	$R::finish( 'daily' );
	same( 'timer: there again', array( 'problem', array( 'errors-timer' ) ), array( GuardNgin_Events::all( 0, 1 )[0]['type'], $R::history()[1]['new'] ) );
	same( 'timer: a round plans the look', 60, $next() );

	// A round is busy, or a person.
	again_clean();
	again_kept( array( $bad ) );
	update_option( $R::ROUND, array( 'started' => time(), 'kind' => 'daily', 'used' => 0, 'todo' => array( 'errors:logs,timer' ), 'stage' => 'check', 'again' => array(), 'left' => array() ) );
	$A::timer();
	same( 'timer: a round comes first', array( 'ask', 60 ), array( $R::results()['errors']['items'][0]['status'], $next() ) );
	same( 'timer: and it is still there', true, is_array( get_option( $R::ROUND ) ) );
	delete_option( $R::ROUND );
	$lock = GuardNgin_Lock::take();
	$A::timer();
	same( 'timer: somebody checks by hand', array( 'ask', 60 ), array( $R::results()['errors']['items'][0]['status'], $next() ) );
	GuardNgin_Lock::give( $lock );
	again_clean();
} );

group( 'again: in pieces, and not forever', static function () {
	$t = 'GuardNgin_Tools';
	$A = 'GuardNgin_Again';
	$R = 'GuardNgin_Runner';
	again_clean();
	$late = $t::item( 'errors-timer', 'ask', 'The timer of WordPress is late: 3 days' ) + array( 'step' => 'timer', 'time' => time() - 9000 );
	$php  = $t::item( 'errors-php', 'ask', 'Serious PHP errors: 1 in 24 hours, 1 in 7 days' ) + array( 'step' => 'logs', 'time' => time() - 7200 );
	again_kept( array( $late, $php ) );
	GuardNgin_Job::clock( 0 );
	$left = array();
	do {
		$more   = $A::look( 600 );
		$left[] = count( $A::open( 600 ) );
	} while ( $more && count( $left ) < 9 );
	GuardNgin_Job::clock( null );
	same( 'pieces: without time one after the other, and then the end', array( false, true, array( 0, 1, 2 ) ), array( $more, count( $left ) > 2, array_values( array_unique( array_reverse( $left ) ) ) ) );
	$A::plan( true );
	same( 'pieces: not finished, so in a minute', 1, (int) round( ( wp_next_scheduled( $A::HOOK ) - time() ) / 60 ) );
	// An hour later it is due again, but only when something is open.
	same( 'pieces: nothing to do', false, $A::look( 600 ) );
	same( 'pieces: the mark follows the titles', array( true, false ), array( $A::mark() === $A::mark(), ( static function () use ( $A, $late, $R ) {
		$was = $A::mark();
		again_kept( array( array( 'title' => 'other', 'time' => time() ) + $late ) );
		return $A::mark() === $was;
	} )() ) );
	again_clean();
} );

group( 'again: a point that nobody could look at is not solved', static function () {
	$t = 'GuardNgin_Tools';
	$A = 'GuardNgin_Again';
	$R = 'GuardNgin_Runner';
	again_clean();
	again_kept( array( $t::item( 'errors-php', 'ask', 'Serious PHP errors: 1 in 24 hours, 1 in 7 days' ) + array( 'step' => 'logs', 'time' => time() - 7200 ) ) );
	update_option( $R::HISTORY, array( array( 'time' => time() - 7200, 'kind' => 'daily', 'counts' => array(), 'problems' => array( 'errors-php' => 'Serious PHP errors: 1 in 24 hours, 1 in 7 days' ), 'new' => array(), 'solved' => array() ) ) );
	// The step stops: PHP died twice in it.
	$job          = new GuardNgin_Job();
	$job->tries   = 2;
	$job->started = time();
	$job->save( 'errors:logs' );
	$A::look( 600 );
	same( 'lost: the check did not finish, and that is said', array( 'errors-not-finished-0' ), array_column( $R::results()['errors']['items'], 'id' ) );
	same( 'lost: not solved', array(), array_filter( GuardNgin_Events::all( 0, 9 ), static function ( $e ) {
		return 'solved' === $e['type'];
	} ) );
	$R::finish( 'daily' );
	same( 'lost: also not in the night', array(), $R::history()[1]['solved'] );
	again_clean();
} );

group( 'again: broken pages are opened again, and only they', static function () {
	$h    = home_url();
	$C    = 'GuardNgin_Check_Content';
	$site = static function ( $pages ) {
		$GLOBALS['again_asked'] = array();
		$GLOBALS['server']      = static function ( $url ) use ( $pages ) {
			$path                     = wp_parse_url( $url, PHP_URL_PATH );
			$GLOBALS['again_asked'][] = $path;
			return array( 'code' => isset( $pages[ $path ] ) ? 200 : 404, 'headers' => array( 'content-type' => 'text/html' ), 'body' => isset( $pages[ $path ] ) ? $pages[ $path ] : '' );
		};
	};
	$look = static function () use ( $C ) {
		$job = new GuardNgin_Job();
		$out = $C::links( $job );
		return array_column( $out, null, 'id' );
	};
	$keep = static function ( $all ) {
		again_kept( array_map( static function ( $i ) {
			return $i + array( 'step' => 'links', 'time' => time() - 7200 );
		}, array_values( $all ) ) );
	};
	$small = static function () use ( $look ) {
		GuardNgin_Again::$now = true;
		$is                   = $look();
		GuardNgin_Again::$now = false;
		return $is;
	};
	again_clean();
	$first = array( '/' => 'Home <a href="/team/">x</a> <a href="/gone/">y</a> <a href="/shop/">z</a>', '/team/' => 'Team', '/shop/' => 'Shop' );
	$job   = new GuardNgin_Job();
	$job->data = array( 'pages' => array( "$h/", "$h/bad/" ), 'n' => 0, 'links' => array(), 'l' => 0, 'bad' => array(), 'slow' => array(), 'gone' => array(), 'plain' => array(), 'seconds' => 0 );
	$site( $first );
	$is = array_column( $C::links( $job ), null, 'id' );
	same( 'again links: it says where the link stands', array( 'Broken pages or links: 2', "$h/bad/ (404), $h/gone/ (404), a link on $h/. 2 of 2 pages opened, 3 other links tested.", array( "$h/bad/" => '', "$h/gone/" => "$h/" ) ), array( $is['content-links']['title'], $is['content-links']['detail'], $is['content-links']['look'] ) );
	$is['content-webp-only'] = GuardNgin_Tools::item( 'content-webp-only', 'info', 'Pictures of which only the WebP copy is left: 1' );
	$keep( $is );
	same( 'again links: it is one of the parts', array( 'content:links' ), array_keys( GuardNgin_Again::open( 600 ) ) );
	$site( $first );
	$is = $small();
	same( 'again links: nothing has changed', array( 'Broken pages or links: 2', array( '/bad/', '/', '/gone/' ), true ), array( $is['content-links']['title'], $GLOBALS['again_asked'], isset( $is['content-webp-only'] ) ) );
	$site( array( '/bad/' => 'Here again' ) + $first );
	$is = $small();
	same( 'again links: one page is there', array( 'Broken pages or links: 1', "$h/gone/ (404), a link on $h/. GuardNgin opened the pages with a problem again. All pages have their turn once a week." ), array( $is['content-links']['title'], $is['content-links']['detail'] ) );
	$site( array( '/' => 'Home <a href="/team/">x</a>', '/bad/' => 'x' ) + $first );
	$is = $small();
	same( 'again links: the link is taken out, nobody asks for the address', array( 'ok', array( '/bad/', '/' ) ), array( $is['content-links']['status'], $GLOBALS['again_asked'] ) );
	$site( array( '/bad/' => 'x', '/gone/' => 'x' ) + $first );
	same( 'again links: the address is there again', 'ok', $small()['content-links']['status'] );
	// Too much for an hour: everything stays, and nothing is opened.
	$many = array();
	for ( $n = 0; $n < 25; $n++ ) {
		$many[ "$h/p$n/" ] = '';
	}
	$keep( array( array( 'look' => array_slice( $many, 0, 21 ) ) + GuardNgin_Tools::item( 'content-links', 'ask', 'Broken pages or links: 25' ) ) );
	$site( array() );
	$is = $small();
	same( 'again links: many wait for the round', array( 'Broken pages or links: 25', array() ), array( $is['content-links']['title'], $GLOBALS['again_asked'] ) );
	// The round does not go on with a small look that was not finished.
	$job       = new GuardNgin_Job();
	$job->data = array( 'again' => true, 'pages' => array( "$h/bad/" ), 'n' => 1, 'links' => array(), 'l' => 0, 'bad' => array(), 'slow' => array(), 'gone' => array(), 'plain' => array(), 'seconds' => 0 );
	$GLOBALS['wpdb'] = new Fake_Db();
	$C::links( $job );
	same( 'again links: the round looks at all pages', true, in_array( '/', $GLOBALS['again_asked'], true ) );
	$GLOBALS['server'] = null;
	again_clean();
} );

group( 'again: what is too much for every hour runs when something has changed', static function () {
	$t    = 'GuardNgin_Tools';
	$A    = 'GuardNgin_Again';
	$file = ABSPATH . 'wp-content/uploads/bad.php';
	is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0777, true );
	file_put_contents( $file, 'x' );
	again_clean();
	$keep = static function ( $seen ) use ( $t ) {
		again_kept( array( array( 'seen' => $seen ) + $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' ) + array( 'step' => 'uploads', 'time' => time() - 7200 ) ) );
	};
	$seen = $A::seen( array( 'wp-content/uploads/bad.php', 'wp-content/uploads/not-there.jpg' ) );
	same( 'again seen: a time for what is there', array( (string) filemtime( $file ), '' ), array_values( $seen ) );
	$keep( $seen );
	same( 'again seen: as it was', array(), $A::open( 600 ) );
	touch( $file, time() - 500 );
	clearstatcache();
	same( 'again seen: another one', array( 'files:uploads' ), array_keys( $A::open( 600 ) ) );
	$keep( $A::seen( array( 'wp-content/uploads/bad.php' ) ) );
	unlink( $file );
	clearstatcache();
	same( 'again seen: deleted', array( 'files:uploads' ), array_keys( $A::open( 600 ) ) );
	same( 'again seen: not every minute', array(), array_keys( $A::open( 3 * HOUR_IN_SECONDS ) ) );
	$keep( array( 'wp-content/uploads/not-there.jpg' => '' ) );
	same( 'again seen: still gone', array(), $A::open( 600 ) );
	touch( ABSPATH . 'wp-content/uploads/not-there.jpg' );
	clearstatcache();
	same( 'again seen: a missing picture is there', array( 'files:uploads' ), array_keys( $A::open( 600 ) ) );
	unlink( ABSPATH . 'wp-content/uploads/not-there.jpg' );
	$GLOBALS['stub_posts'] = array( 12 => '2027-01-01 10:00:00' );
	$keep( $A::seen( array(), array( 12, 13 ) ) );
	same( 'again seen: pages', array(), $A::open( 600 ) );
	$GLOBALS['stub_posts'][12] = '2027-01-01 11:00:00';
	same( 'again seen: a page was edited', array( 'files:uploads' ), array_keys( $A::open( 600 ) ) );
	$GLOBALS['stub_posts'] = array();
	same( 'again seen: a page was deleted', array( 'files:uploads' ), array_keys( $A::open( 600 ) ) );
	same( 'again seen: not too many', 30, count( $A::seen( range( 1, 99 ) ) ) );
	again_clean();
} );
