<?php
/**
 * Tests: PHP is killed at each write of a repair and of its Undo. The line in History is not lost, and what a person took back stays so.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'rules', 'join', 'house' ) as $gn_file ) {
	require_once $gn_file;
}

/**
 * Do something, and kill PHP right before the so-many-th write of an option. Nothing after that counts.
 *
 * @param callable $do Work.
 * @param int      $at Which write. 0 = none.
 * @return string The option. Empty = it was not killed.
 */
function kill_at( $do, $at ) {
	$state = null;
	$where = '';
	$names = array( 'guardngin_fix_log', 'guardngin_fix_off', 'guardngin_fix_open', 'guardngin_events', 'guardngin_rules', 'guardngin_breaks', 'default_role' );
	$hooks = array();
	foreach ( $names as $name ) {
		$hooks[ $name ] = static function ( $v ) use ( &$at, &$state, &$where, $name ) {
			if ( null === $state && 0 === --$at ) {
				$state = $GLOBALS['options'];
				$where = $name;
			}
			if ( null !== $state ) {
				throw new Error( 'killed' );
			}
			return $v;
		};
		add_filter( 'pre_update_option_' . $name, $hooks[ $name ] );
	}
	try {
		$do();
	} catch ( Error $e ) {
		if ( null === $state ) {
			throw $e;
		}
	} finally {
		foreach ( $hooks as $name => $hook ) {
			remove_filter( 'pre_update_option_' . $name, $hook );
		}
	}
	if ( null !== $state ) {
		$GLOBALS['options'] = $state; // A new request reads what was saved.
	}
	return $where;
}

/** Lines in History about a fix: done, and taken back. */
function kill_news( $id ) {
	$out = array( 0, 0 );
	foreach ( GuardNgin_Events::all( 0, 0 ) as $e ) {
		if ( $id === $e['id'] ) {
			++$out[ 0 === strpos( $e['title'], 'Taken back' ) ? 1 : 0 ];
		}
	}
	return $out;
}

/** Would GuardNgin do this by itself? */
function kill_again( $id ) {
	return 'fix' === GuardNgin_Fixes::judge( GuardNgin_Tools::item( 'x', 'fix', 'x', 'x', $id ) )['status'];
}

/** What the log says about the newest line: ok, taken back, something has to follow. */
function kill_line() {
	$log  = GuardNgin_Fixes::log();
	$line = $log ? end( $log ) : array( 'ok' => false, 'undone' => 0 );
	return array( $line['ok'], (bool) $line['undone'], ! empty( $line['end'] ) );
}

group( 'kill: the line in History', static function () {
	$F    = 'GuardNgin_Fixes';
	$seen = array();
	for ( $n = 1; $n < 40; $n++ ) {
		$GLOBALS['options'] = array( 'default_role' => 'editor' );
		$where              = kill_at( static function () use ( $F ) {
			$F::apply( 'default-role', 'automatic' );
		}, $n );
		if ( '' === $where ) {
			break;
		}
		list( $ok, , $end ) = kill_line();
		if ( ! $ok ) {
			continue; // Before its end was written. Then it did not work yet.
		}
		$seen[ $where ] = 1;
		same( "done, killed $n before $where: the timer knows that something has to follow", true, ! $end || (bool) get_option( GuardNgin_Schedule::FIX_OPEN ) );
		$F::finish_open();
		same( "done, killed $n before $where: one line in History, and it counts as done", array( array( 1, 0 ), null, array( true, false, false ), false ), array( kill_news( 'default-role' ), $F::off( 'default-role' ), kill_line(), get_option( GuardNgin_Schedule::FIX_OPEN ) ) );
		$F::finish_open();
		same( "done, killed $n before $where: and not once more", array( 1, 0 ), kill_news( 'default-role' ) );
	}
	same( 'done: PHP was killed before the line in History, and the last time not at all', array( true, '' ), array( isset( $seen['guardngin_events'] ), $where ) );
	same( 'done: without a kill there is one line too', array( array( 1, 0 ), array( true, false, false ), false ), array( kill_news( 'default-role' ), kill_line(), get_option( GuardNgin_Schedule::FIX_OPEN ) ) );

	// The next repair comes before the timer.
	$GLOBALS['options'] = array( 'default_role' => 'editor', 'default_comment_status' => 'open' );
	for ( $n = 1; 'guardngin_events' !== $where; $n++ ) {
		$GLOBALS['options'] = array( 'default_role' => 'editor', 'default_comment_status' => 'open' );
		$where              = kill_at( static function () use ( $F ) {
			$F::apply( 'default-role', 'automatic' );
		}, $n );
	}
	same( 'done: it is not there', array( 0, 0 ), kill_news( 'default-role' ) );
	$F::apply( 'comments-off', 'automatic' );
	same( 'done: the next repair writes it first', array( array( 1, 0 ), 'default-role' ), array( kill_news( 'default-role' ), array_values( array_filter( array_reverse( GuardNgin_Events::all( 0, 0 ) ), static function ( $e ) {
		return 'fix' === $e['type'];
	} ) )[0]['id'] ) );

	// What the timer of a clean-up says.
	for ( $n = 1, $where = ''; 'guardngin_events' !== $where; $n++ ) {
		$GLOBALS['options'] = array( $F::LOG => array( array( 'key' => 'k', 'time' => time(), 'fix' => 'vault-import', 'by' => 'anna', 'ok' => false, 'message' => 'x', 'old' => null, 'new' => null, 'undone' => 0 ) ) );
		$where              = kill_at( static function () use ( $F ) {
			$F::finish( 'vault-import', true, 'All of them are there.' );
		}, $n );
	}
	same( 'timer: killed before the line in History', array( array( 0, 0 ), array( true, false, true ) ), array( kill_news( 'vault-import' ), kill_line() ) );
	$F::finish_open();
	same( 'timer: the next request writes it', array( array( 1, 0 ), 'All of them are there.' ), array( kill_news( 'vault-import' ), GuardNgin_Events::all( 0, 0 )[0]['title'] ) );
} );

group( 'kill: a person took it back', static function () {
	$F    = 'GuardNgin_Fixes';
	$back = 0;
	for ( $n = 1; $n < 40; $n++ ) {
		$GLOBALS['options'] = array( 'default_role' => 'editor' );
		$F::apply( 'default-role', 'automatic' );
		$key   = $F::log()[0]['key'];
		$where = kill_at( static function () use ( $F, $key ) {
			$F::undo( $key );
		}, $n );
		if ( '' === $where ) {
			break;
		}
		$is    = 'editor' === get_option( 'default_role' );
		$back += $is ? 1 : 0;
		same( "undo, killed $n before $where: when something was changed, GuardNgin does not do it again", $is ? false : 1 === $n, kill_again( 'default-role' ) );
		$F::finish_open();
		$line = kill_line();
		same( "undo, killed $n before $where: the same after the timer, and History has what the log has", array( $is ? false : 1 === $n, array( 1, $line[1] ? 1 : 0 ), false ), array( kill_again( 'default-role' ), kill_news( 'default-role' ), $line[2] ) );
	}
	same( 'undo: PHP was killed after the change several times, and the last time not at all', array( true, '' ), array( $back > 3, $where ) );
	same( 'undo: without a kill', array( 'editor', false, array( 1, 1 ), array( true, true, false ) ), array( get_option( 'default_role' ), kill_again( 'default-role' ), kill_news( 'default-role' ), kill_line() ) );
	same( 'undo: a person can do it again, and then it runs by itself', array( true, true ), array( $F::apply( 'default-role', 'anna' )['ok'], kill_again( 'default-role' ) ) );

	// An Undo that does nothing leaves no note.
	$GLOBALS['options'] = array( 'default_role' => 'editor' );
	$F::apply( 'default-role', 'automatic' );
	update_option( 'default_role', 'author' );
	$off = get_option( $F::OFF );
	same( 'undo refused: nothing is remembered', array( false, $off, true, array( 1, 0 ) ), array( $F::undo( $F::log()[0]['key'] )['ok'], get_option( $F::OFF ), kill_again( 'default-role' ), kill_news( 'default-role' ) ) );
} );

rules( 'kill: a rule was taken back', static function () {
	$F   = 'GuardNgin_Fixes';
	$dir = $GLOBALS['uploads'];
	$put = static function () use ( $F, $dir ) {
		$GLOBALS['options'] = array();
		is_file( "$dir/.htaccess" ) && unlink( "$dir/.htaccess" );
		return $F::apply( 'uploads-no-php', 'automatic' )['ok'];
	};
	$gone = 0;
	for ( $n = 1; $n < 40; $n++ ) {
		same( "rule $n: it works", true, $put() );
		$key   = $F::log()[0]['key'];
		$where = kill_at( static function () use ( $F, $key ) {
			$F::undo( $key );
		}, $n );
		if ( '' === $where ) {
			break;
		}
		clearstatcache();
		$is    = ! is_file( "$dir/.htaccess" ) || false === strpos( file_get_contents( "$dir/.htaccess" ), 'GuardNgin' );
		$gone += $is ? 1 : 0;
		same( "rule, killed $n before $where: when it is out, it stays out", $is ? false : 1 === $n, kill_again( 'uploads-no-php' ) );
	}
	same( 'rule: PHP was killed after the change, and the last time not at all', array( true, '' ), array( $gone > 1, $where ) );
	same( 'rule: then only GuardNgin_Rules remembers it', array( 'undone', array(), false ), array( GuardNgin_Rules::why_not( 'php' ), get_option( $F::OFF ), kill_again( 'uploads-no-php' ) ) );
	same( 'rule: a person can do it again', array( true, '', true ), array( $F::apply( 'uploads-no-php', 'anna' )['ok'], GuardNgin_Rules::why_not( 'php' ), kill_again( 'uploads-no-php' ) ) );
} );

/** The point about the administrators, as the page shows it: its id, its status, and the names that have a button. */
function kill_people() {
	$all = array_column( GuardNgin_Runner::results()['security']['items'], null, 'id' );
	$i   = $all['security-admins'];
	preg_match_all( '~data-do="know"[^>]*data-item="([^"]+)"~', GuardNgin_Admin::card( 'security' ), $m );
	return array( $i['status'], $i['title'], $m[1], array_values( array_filter( array( 'anna', 'ben' ), static function ( $name ) use ( $i ) {
		return false !== strpos( $i['detail'], $name );
	} ) ) );
}

/** A check of a whole module that has looked at the people some minutes ago, and comes to its end now. */
function kill_late( $id, $items, $ago ) {
	$keep = new ReflectionMethod( 'GuardNgin_Runner', 'keep' );
	PHP_VERSION_ID < 80100 && $keep->setAccessible( true );
	foreach ( $items as $n => $i ) {
		$items[ $n ] = array( 'time' => time() - $ago ) + $i;
	}
	$keep->invoke( null, $id, array( 'time' => time(), 'seconds' => 200, 'items' => $items ) );
}

// The owner of a slow website has said twice "I know this person", both were saved, and the point stayed with both names: it waited for
// a check of the whole module that came to no end.
group( 'kill: what a person says counts at once, without a check', static function () {
	$F = 'GuardNgin_Fixes';
	old_site( array( 1 => 'anna', 2 => 'ben' ), array() );
	round_of_night();
	// No check answers here, and nothing asks the website.
	$asked = 0;
	add_filter( 'pre_http_request', static function () use ( &$asked ) {
		++$asked;
		return new WP_Error( 'x', 'No answer.' );
	} );
	$old = GuardNgin_Runner::results();
	same( 'people: before it', array( 'ask', 'Administrators: 2, not confirmed yet', array( 'anna', 'ben' ), array( 'anna', 'ben' ) ), kill_people() );

	list( $ok, $r ) = page_asks( 'know', array( 'item' => 'anna', 'place' => 'overview' ) );
	same( 'people: one is confirmed, and the answer has the new page', array( true, true, 0, 1 ), array( $ok, ! empty( $r['now'] ), strpos( $r['message'], 'Saved. ' ), (int) ! empty( $r['html'] ) ) );
	same( 'people: only the other name is left', array( 'ask', 'Administrators: 1, not confirmed yet', array( 'ben' ), array( 'ben' ) ), kill_people() );
	// The check that has begun before the click comes to its end after it.
	kill_late( 'security', $old['security']['items'], 60 );
	same( 'people: a check from before the click does not bring the old point back', array( 'ben' ), kill_people()[3] );

	$open = count( GuardNgin_Runner::problems( GuardNgin_Runner::results() ) );
	page_asks( 'know', array( 'item' => 'ben', 'place' => 'overview' ) );
	same( 'people: the last one, and the point is gone', array( 'ok', 'All administrators are known: 2', array(), array() ), kill_people() );
	same( 'people: one point less is counted', $open - 1, count( GuardNgin_Runner::problems( GuardNgin_Runner::results() ) ) );
	kill_late( 'security', $old['security']['items'], 60 );
	same( 'people: and it stays gone', 'ok', kill_people()[0] );

	// Undo: the point is there again in the same way.
	$line           = GuardNgin_Fixes::log();
	$good           = GuardNgin_Runner::results();
	list( $ok, $r ) = page_asks( 'undo', array( 'key' => end( $line )['key'], 'place' => 'overview' ) );
	same( 'people: Undo, and the answer has the new page', array( true, true, 1 ), array( $ok, ! empty( $r['now'] ), (int) ! empty( $r['html'] ) ) );
	same( 'people: the name is open again', array( 'ask', 'Administrators: 1, not confirmed yet', array( 'ben' ), array( 'ben' ) ), kill_people() );
	kill_late( 'security', $good['security']['items'], 60 );
	same( 'people: a check from before Undo does not close it', 'ask', kill_people()[0] );
	// A check that looks after the click is newer, and counts.
	kill_late( 'security', $good['security']['items'], 0 );
	same( 'people: a later check counts', 'ok', kill_people()[0] );
	same( 'people: nobody has asked the website', 0, $asked );

	// Names from before version 1.3, all with one click.
	old_site( array( 1 => 'anna', 2 => 'ben' ), array( 'anna', 'ben' ) );
	round_of_night();
	same( 'people: two from before', array( 'ask', array( 'anna', 'ben' ) ), array( kill_people()[0], $F::waiting() ) );
	list( $ok, $r ) = page_asks( 'knowall', array( 'item' => '["anna","ben"]', 'place' => 'overview' ) );
	same( 'people: all of them', array( true, true, 'ok', array() ), array( $ok, ! empty( $r['now'] ), kill_people()[0], kill_people()[2] ) );

	// Names that are out of the list, and changes that are all right.
	$GLOBALS['options']['guardngin_settings']['approved_admins'][] = 'ghost';
	put( WP_CONTENT_DIR . '/mu-plugins/new.php', '<?php echo 1;' );
	round_of_night();
	$was = GuardNgin_Runner::results();
	same( 'changes: found', 'ask', $was['hacked']['items'][0]['status'] );
	page_asks( 'known', array( 'item' => $F::seen( $was['hacked']['items'][0] ), 'place' => 'overview' ) );
	page_asks( 'dropnames', array( 'place' => 'overview' ) );
	same( 'changes: closed at once', 'ok', GuardNgin_Runner::results()['hacked']['items'][0]['status'] );
	kill_late( 'hacked', $was['hacked']['items'], 60 );
	same( 'changes: a check from before the click does not bring them back', 'ok', GuardNgin_Runner::results()['hacked']['items'][0]['status'] );
	login_as( 0 );

	// Ignored: the setting counts, whatever the result of a check says later.
	card_checked( 'php', array( GuardNgin_Tools::item( 'php-x', 'ask', 'Something', 'Detail.' ) ) );
	$i = GuardNgin_Runner::results()['php']['items'][0];
	page_asks( 'ignore', array( 'module' => 'php', 'item' => 'php-x', 'key' => GuardNgin_Ignored::shown( $i ), 'to' => 'ignore', 'place' => 'overview' ) );
	kill_late( 'php', array( $i ), 60 );
	same( 'ignored: gone at once, and it stays so', false, isset( GuardNgin_Runner::problems( GuardNgin_Runner::results() )['php-x'] ) );

	// A sign that was marked as repaired, and a check that has found it again: it counts.
	$sign = GuardNgin_Tools::item( 'hacked-x', 'ask', 'x.php (unknown)', 'Detail.' );
	card_checked( 'php', array( GuardNgin_Tools::item( 'php-y', 'info', GuardNgin_Runner::MARKED ) ) );
	kill_late( 'php', array( array( 'id' => 'php-y' ) + $sign ), 60 );
	same( 'repaired: what a check has found counts', 'x.php (unknown)', GuardNgin_Runner::results()['php']['items'][0]['title'] );

	$js = file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' );
	same( 'page: it does not wait for a check then', 1, preg_match( '~if \( r\.success && r\.data\.now \) \{\s+later = [^;]+;\s+return;\s+\}\s+// Also when it did not work~', $js ) );
	same( 'page: the check behind it begins when the page is free, and never changes a page that works', array( 1, 2 ), array( preg_match( '~busy = false;[^}]+if \( later \) \{\s+behind\(~', $js ), preg_match_all( '~if \( busy \|\| (?:! left|! r\.success) \) \{~', $js ) ) );
} );
