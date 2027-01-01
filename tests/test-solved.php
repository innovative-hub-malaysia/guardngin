<?php
/**
 * When is a point solved, and who did it? lane solved.
 *
 * @package GuardNgin
 */

function_exists( 'values_site' ) || require_once __DIR__ . '/test-values.php';
function_exists( 'look2_page' ) || require_once __DIR__ . '/test-look2.php';
require_once __DIR__ . '/stub-people.php';

/** Everything that this file looks at goes. */
function solved_empty() {
	$GLOBALS['people'] = array(); // Other parts leave accounts without a password.
	foreach ( array( GuardNgin_Runner::RESULTS, GuardNgin_Runner::HISTORY, GuardNgin_Events::OPTION, GuardNgin_Fixes::LOG, GuardNgin_Fixes::OFF, GuardNgin_Schedule::FIX_OPEN, GuardNgin_Steps::OPTION, GuardNgin_Clean::JOBS, GuardNgin_Backup_New::STATE, 'auto_updater.lock' ) as $name ) {
		delete_option( $name );
	}
}

/** So many seconds go by: the past moves back. */
function solved_wait( $seconds ) {
	foreach ( array( GuardNgin_Runner::HISTORY, GuardNgin_Events::OPTION, GuardNgin_Fixes::LOG ) as $name ) {
		$all = get_option( $name, array() );
		foreach ( $all as $n => $x ) {
			foreach ( array( 'time', 'over', 'undone' ) as $key ) {
				empty( $x[ $key ] ) || ( $all[ $n ][ $key ] -= $seconds );
			}
		}
		update_option( $name, $all );
	}
	$all = get_option( GuardNgin_Runner::RESULTS, array() );
	foreach ( $all as $m => $r ) {
		$all[ $m ]['time'] -= $seconds;
		foreach ( $r['items'] as $n => $i ) {
			isset( $i['time'] ) && ( $all[ $m ]['items'][ $n ]['time'] -= $seconds );
		}
	}
	update_option( GuardNgin_Runner::RESULTS, $all );
}

/** A check has found these points. Then the end of the round: new, solved, and who. */
function solved_round( $items ) {
	$all = array();
	foreach ( $items as $i ) {
		$all[ explode( '-', $i['id'] )[0] ][] = $i + array( 'step' => 'x', 'time' => time() );
	}
	$all && update_option( GuardNgin_Runner::RESULTS, array_map( static function ( $list ) {
		return array( 'time' => time(), 'seconds' => 1, 'items' => $list );
	}, $all ) );
	return solved_end();
}

/** The end of a round with what is there. */
function solved_end() {
	GuardNgin_Runner::finish( 'daily' );
	$h = GuardNgin_Runner::history();
	$h = end( $h );
	return array( $h['new'], $h['solved'], isset( $h['by'] ) ? $h['by'] : array() );
}

/** A line of the log. */
function solved_line( $fix, $points, $more = array() ) {
	static $n = 0;
	$log   = GuardNgin_Fixes::log();
	$log[] = $more + array( 'key' => 's' . ++$n, 'time' => time(), 'fix' => $fix, 'by' => 'automatic', 'ok' => true, 'message' => 'x', 'old' => array(), 'new' => array(), 'undone' => 0, 'over' => time() ) + ( null === $points ? array() : array( 'points' => $points ) );
	update_option( GuardNgin_Fixes::LOG, $log );
	isset( $more['open'] ) && update_option( GuardNgin_Schedule::FIX_OPEN, time() );
}

/** The events "problem" and "solved", the oldest first: type, id, who. */
function solved_news() {
	return array_reverse( array_values( array_map( static function ( $e ) {
		return trim( $e['type'] . ' ' . $e['id'] . ' ' . ( isset( $e['data']['by'] ) ? $e['data']['by'] : '' ) );
	}, array_filter( GuardNgin_Events::all( 0, 0 ), static function ( $e ) {
		return in_array( $e['type'], array( 'problem', 'solved' ), true );
	} ) ) ) );
}

const SOLVED_NO = array( array(), array(), array() );

group( 'solved: PHP values, from the repair to its proof', static function () {
	solved_empty();
	values_site();
	$at    = time();
	$title = GuardNgin_Runner::problems( GuardNgin_Runner::results() )['php-values']['title'];
	same( 'values: a new point', array( 'php-values' ), array_values( array_intersect( solved_end()[0], array( 'php-values' ) ) ) );
	solved_wait( DAY_IN_SECONDS );
	values_go();
	same( 'values: the line says for which point', array( 'php-values' ), raise_line()['points'] );
	raise_look( 'php' ); // PHP has read the file already, so the check finds it good, and the test is still to come.
	$i = array_column( GuardNgin_Runner::results()['php']['items'], null, 'id' )['php-values'];
	same( 'values: the point says that the test goes on', array( 'info', 1 ), array( $i['status'], substr_count( $i['detail'], 'GuardNgin is still testing this.' ) ) );
	same( 'values: a round before the proof says nothing', SOLVED_NO, solved_end() );
	same( 'values: no event either', array( 'problem php-values' ), preg_grep( '~php-values~', solved_news() ) ? array_values( preg_grep( '~php-values~', solved_news() ) ) : array() );
	same( 'values: the round remembers it', array( 'php-values' => $title ), GuardNgin_Runner::history()[1]['held'] );
	values_later();
	same( 'values: proven', array( true, false ), array( raise_line()['ok'], isset( raise_line()['open'] ) ) );
	solved_wait( 60 );
	raise_look( 'php' );
	same( 'values: solved after the proof, by GuardNgin', array( array(), array( $title ), array( 'guardngin' ) ), solved_end() );
	same( 'values: one event', array( 'problem php-values', 'solved php-values guardngin' ), array_values( preg_grep( '~php-values~', solved_news() ) ) );
	same( 'values: said once', SOLVED_NO, solved_end() );

	// The same, but the test does not work.
	solved_empty();
	values_site( array( 'bad' => '/' ) );
	$GLOBALS['values']['bad'] = '';
	solved_end();
	solved_wait( DAY_IN_SECONDS );
	values_go();
	raise_look( 'php' );
	same( 'taken back: not solved before the test', SOLVED_NO, solved_end() );
	$GLOBALS['values']['bad'] = '/';
	values_later();
	same( 'taken back: it is', array( false, false ), array( raise_line()['ok'], values_there() ) );
	solved_wait( 60 );
	same( 'taken back: no line says solved, and it is not new either', SOLVED_NO, solved_end() );
	$GLOBALS['values']['has'] = array( 'post_max_size' => '256M', 'upload_max_filesize' => '256M', 'max_input_time' => '600', 'max_input_vars' => '9000' ) + VALUES_LOW;
	raise_look( 'php' );
	same( 'taken back: PHP can still have the old file in its memory, so good news waits', SOLVED_NO, solved_end() );
	solved_wait( 2 * HOUR_IN_SECONDS );
	raise_look( 'php' );
	$is = solved_end();
	same( 'taken back: the hosting company raises them later: solved, and not by GuardNgin', array( 1, array( 'other' ) ), array( count( $is[1] ), $is[2] ) );
	same( 'taken back: the events', array( 'problem php-values', 'solved php-values other' ), array_values( preg_grep( '~php-values~', solved_news() ) ) );
	values_site();
	solved_empty();
} );

group( 'solved: every repair whose proof comes later', static function () {
	$t    = 'GuardNgin_Tools';
	$bad  = $t::item( 'speed-x', 'ask', 'Something is slow' );
	$good = $t::item( 'speed-x', 'ok', 'Fast' );
	$info = $t::item( 'speed-x', 'info', 'Other words' );
	foreach ( array_keys( GuardNgin_Fixes::FINISH ) as $fix ) {
		solved_empty();
		solved_round( array( $bad ) );
		solved_wait( 7200 );
		solved_line( $fix, array( 'speed-x' ), array( 'open' => 0, 'ok' => false ) );
		$one = solved_round( array( $good ) );
		$log = GuardNgin_Fixes::log();
		unset( $log[0]['open'] );
		update_option( GuardNgin_Fixes::LOG, array( array( 'ok' => true ) + $log[0] ) );
		same( "later proof: $fix", array( SOLVED_NO, array( array(), array( 'Something is slow' ), array( 'guardngin' ) ) ), array( $one, solved_round( array( $good ) ) ) );
		// The same, and it is taken back.
		solved_empty();
		solved_round( array( $bad ) );
		solved_wait( 7200 );
		solved_line( $fix, array( 'speed-x' ), array( 'open' => 0, 'ok' => false ) );
		$one = solved_round( array( $good ) );
		update_option( GuardNgin_Fixes::LOG, array( array_diff_key( GuardNgin_Fixes::log()[0], array( 'open' => 1 ) ) ) );
		same( "taken back: $fix", array( SOLVED_NO, SOLVED_NO, SOLVED_NO, array( 'problem speed-x' ) ), array( $one, solved_round( array( $bad ) ), solved_round( array( $info ) ), solved_news() ) );
	}

	// A clean-up: a timer goes on with it.
	$late = static function ( $fix, $more, $start, $end, $id = 'speed-x' ) use ( $t ) {
		solved_empty();
		solved_round( array( $t::item( $id, 'ask', 'Something is slow' ) ) );
		solved_wait( 7200 );
		solved_line( $fix, array( $id ), $more );
		$start();
		$one = solved_round( array( $t::item( $id, 'ok', 'Good' ) ) );
		$end();
		return array( $one, solved_round( array( $t::item( $id, 'ok', 'Good' ) ) ) );
	};
	$then = array( SOLVED_NO, array( array(), array( 'Something is slow' ), array( 'guardngin' ) ) );
	$job  = static function ( $state ) {
		return static function () use ( $state ) {
			update_option( GuardNgin_Clean::JOBS, array( 'cabc' => array( 'slug' => 'wordfence', 'state' => $state, 'done' => time(), 'things' => array() ) ) );
		};
	};
	$slug = GuardNgin_Clean_List::slug( 'clean-wordfence' );
	same( 'clean-up: the name is in the list', 'wordfence', $slug );
	same( 'clean-up: only when its job is over', $then, $late( 'clean-wordfence', array( 'new' => array( 'job' => 'cabc' ) ), $job( 'run' ), $job( 'done' ) ) );
	$state = static function ( $s ) {
		return static function () use ( $s ) {
			$s ? update_option( GuardNgin_Backup_New::STATE, $s ) : delete_option( GuardNgin_Backup_New::STATE );
		};
	};
	same( 'backup: only when the new one was opened', $then, $late( 'backup-new', array(), $state( array( 'time' => time(), 'end' => 0 ) ), $state( array() ) ) );
	$lock = static function ( $on ) {
		return static function () use ( $on ) {
			$on ? update_option( 'auto_updater.lock', time() ) : delete_option( 'auto_updater.lock' );
		};
	};
	same( 'update: WordPress takes a broken version back before its lock goes', $then, $late( 'hsts', array(), $lock( true ), $lock( false ), 'updates-itself' ) );
	$one = $late( 'hsts', array(), $lock( false ), $lock( false ) );
	same( 'control: a repair that is proven at once is solved at once', $then[1], $one[0] );
	solved_empty();
} );

group( 'solved: by GuardNgin, or not', static function () {
	$t   = 'GuardNgin_Tools';
	$R   = 'GuardNgin_Runner';
	$bad = static function ( ...$ids ) use ( $t ) {
		return array_map( static function ( $id ) use ( $t ) {
			return $t::item( $id, 'ask', "About $id" );
		}, $ids );
	};
	$ok  = static function ( ...$ids ) use ( $t ) {
		return array_map( static function ( $id ) use ( $t ) {
			return $t::item( $id, 'ok', 'Good' );
		}, $ids );
	};
	$who = static function ( $ids, $do, $wait = 7200 ) use ( $bad, $ok ) {
		solved_empty();
		solved_round( $bad( ...$ids ) );
		solved_wait( $wait );
		$do();
		$is = solved_round( $ok( ...$ids ) );
		return array_combine( $is[1], $is[2] );
	};
	same( 'who: one was repaired, the others were changed by people', array( 'About security-a' => 'guardngin', 'About updates-plugins' => 'other', 'About email-dns' => 'other', 'About php-modules' => 'other' ), $who( array( 'security-a', 'updates-plugins', 'email-dns', 'php-modules' ), static function () {
		solved_line( 'hsts', array( 'security-a' ) );
	} ) );
	same( 'who: the event says it too', array( 'solved security-a guardngin', 'solved updates-plugins other', 'solved email-dns other', 'solved php-modules other' ), array_values( preg_grep( '~^solved~', solved_news() ) ) );
	same( 'who: not a repair that did not work, was taken back, had nothing to do, or only kept something', array( 'About speed-a' => 'other', 'About speed-b' => 'other', 'About speed-c' => 'other', 'About speed-d' => 'other' ), $who( array( 'speed-a', 'speed-b', 'speed-c', 'speed-d' ), static function () {
		solved_line( 'hsts', array( 'speed-a' ), array( 'ok' => false ) );
		solved_line( 'hide-php', array( 'speed-b' ), array( 'undone' => time() ) );
		solved_line( 'comments-off', array( 'speed-c' ), array( 'none' => true ) );
		solved_line( 'goes-keep-x', array( 'speed-d' ) );
	} ) );
	same( 'who: a line of an older version does not say for what it was, so nobody is named', array( 'About speed-a' => '' ), $who( array( 'speed-a' ), static function () {
		solved_line( 'hsts', null );
	} ) );
	same( 'who: errors after more memory: nobody can say it', array( 'About errors-php' => '', 'About speed-a' => 'other' ), $who( array( 'errors-php', 'speed-a' ), static function () {
		solved_line( 'more-memory', array( 'php-memory' ) );
	} ) );
	same( 'who: GuardNgin updated itself', array( 'About updates-itself' => 'guardngin' ), $who( array( 'updates-itself' ), static function () {
		GuardNgin_Events::add( 'update', 'plugin:' . GUARDNGIN_BASENAME, 'info', 'Updated', array( 'ok' => true, 'how' => 'auto' ) );
	} ) );
	same( 'who: a person updated GuardNgin', array( 'About updates-itself' => 'other' ), $who( array( 'updates-itself' ), static function () {
		GuardNgin_Events::add( 'update', 'plugin:' . GUARDNGIN_BASENAME, 'info', 'Updated', array( 'ok' => true, 'how' => 'person' ) );
	} ) );
	// join 1517: GuardNgin installs updates too. They have no line in the log of the repairs.
	$up  = static function ( $key, $how, $from = '1.0', $to = '1.1', $ok = true ) {
		GuardNgin_Events::add( 'update', $key, 'info', 'Updated', array( 'ok' => $ok, 'how' => $how, 'from' => $from, 'to' => $to ) );
	};
	$hole = 'updates-hole-plugin-old-slider-1-1';
	same( 'who: GuardNgin closed a known hole, and a person another one', array( "About $hole" => 'guardngin', 'About updates-hole-plugin-old-map-2-0' => 'other', 'About updates-hole-theme-look-3-0' => 'guardngin' ), $who( array( $hole, 'updates-hole-plugin-old-map-2-0', 'updates-hole-theme-look-3-0' ), static function () use ( $up ) {
		$up( 'plugin:old-slider/slider.php', 'guardngin' );
		$up( 'plugin:old-map/old-map.php', 'person' );
		$up( 'theme:look', 'guardngin' );
	} ) );
	same( 'who: not an update that did not work, went back to the version before, or is of another plugin', array( "About $hole" => 'other' ), $who( array( $hole ), static function () use ( $up ) {
		$up( 'plugin:old-slider/slider.php', 'guardngin', '1.0', '1.1', false );
		$up( 'plugin:old-slider/slider.php', 'guardngin', '1.1', '1.0' );
		$up( 'plugin:old/old.php', 'guardngin' );
	} ) );
	same( 'who: a list of updates, all by GuardNgin', array( 'About updates-plugins' => 'guardngin', 'About updates-themes' => 'other' ), $who( array( 'updates-plugins', 'updates-themes' ), static function () use ( $up ) {
		$up( 'plugin:a/a.php', 'guardngin' );
	} ) );
	same( 'who: a list of updates, one by a person', array( 'About updates-plugins' => 'other' ), $who( array( 'updates-plugins' ), static function () use ( $up ) {
		$up( 'plugin:a/a.php', 'guardngin' );
		$up( 'plugin:b/b.php', 'person' );
	} ) );
	// join 1517: a hole is also gone with its plugin.
	$gone = static function ( $job, $more = array() ) {
		return static function () use ( $job, $more ) {
			update_option( GuardNgin_Clean::JOBS, array( 'c1234567' => $job + array( 'slug' => 'plugin-old-slider', 'state' => 'done', 'made' => time(), 'plugins' => array( 'old-slider/slider.php' ), 'worker' => false, 'moved' => false ) ) );
			solved_line( 'clean-plugin-old-slider', array(), $more + array( 'new' => array( 'job' => 'c1234567' ) ) );
		};
	};
	$whole = static function ( $dir, $kind = 'plugin' ) {
		return array( 'whole' => array( 'slug' => 'x', 'kind' => $kind, 'dirs' => array( $dir ) ) );
	};
	same( 'who: GuardNgin deleted the plugin with the hole', array( "About $hole" => 'guardngin' ), $who( array( $hole ), $gone( $whole( 'old-slider' ) ) ) );
	same( 'who: a plugin of one file, and a theme', array( array( "About $hole" => 'guardngin' ), array( 'About updates-hole-theme-look-3-0' => 'guardngin' ) ), array( $who( array( $hole ), $gone( $whole( 'old-slider.php' ) ) ), $who( array( 'updates-hole-theme-look-3-0' ), $gone( $whole( 'look', 'theme' ) ) ) ) );
	same( 'who: ManageWP is deleted in another way', array( 'About updates-hole-plugin-worker-4-9' => 'guardngin' ), $who( array( 'updates-hole-plugin-worker-4-9' ), $gone( array( 'worker' => true, 'plugins' => array( 'worker/init.php' ) ) ) ) );
	same( 'who: not when it deleted another one, a theme with this name, or only what was left', array( array( "About $hole" => 'other' ), array( "About $hole" => 'other' ), array( "About $hole" => 'other' ) ), array( $who( array( $hole ), $gone( $whole( 'old' ) ) ), $who( array( $hole ), $gone( $whole( 'old-slider', 'theme' ) ) ), $who( array( $hole ), $gone( array() ) ) ) );
	same( 'who: not when the deletion did not work or was taken back', array( array( "About $hole" => 'other' ), array( "About $hole" => 'other' ) ), array( $who( array( $hole ), $gone( $whole( 'old-slider' ), array( 'ok' => false ) ) ), $who( array( $hole ), $gone( $whole( 'old-slider' ), array( 'undone' => time() ) ) ) ) );
	same( 'who: GuardNgin deleted the plugins that were off', array( 'About updates-inactive' => 'guardngin' ), $who( array( 'updates-inactive' ), static function () {
		solved_line( 'clean-wordfence', array( 'updates-inactive' ) );
	} ) );
	same( 'who: and a person one of them', array( 'About updates-inactive' => 'other' ), $who( array( 'updates-inactive' ), static function () {
		solved_line( 'clean-wordfence', array( 'updates-inactive' ) );
		GuardNgin_Events::add( 'plugin', 'watch-plugin-deleted', 'info', 'A plugin was deleted', array( 'plugin' => 'a/a.php' ) );
	} ) );

	// It repaired something, and the next check still found the point. So it was not that.
	solved_empty();
	solved_round( $bad( 'speed-a' ) );
	solved_wait( 7200 );
	solved_line( 'hsts', array( 'speed-a' ) );
	solved_wait( 60 );
	solved_round( $bad( 'speed-a' ) );
	solved_wait( 7200 );
	same( 'who: an earlier repair did not help', array( array(), array( 'About speed-a' ), array( 'other' ) ), solved_round( $ok( 'speed-a' ) ) );
	// But here nobody had looked again when the round ended.
	solved_empty();
	solved_round( $bad( 'speed-a' ) );
	solved_wait( 7200 );
	solved_line( 'hsts', array( 'speed-a' ) );
	solved_end();
	solved_wait( 7200 );
	same( 'who: the check had no time after the repair', array( array(), array( 'About speed-a' ), array( 'guardngin' ) ), solved_round( $ok( 'speed-a' ) ) );

	// What is still to be deleted by GuardNgin is not solved.
	solved_empty();
	solved_round( $bad( 'updates-inactive' ) );
	solved_wait( 7200 );
	$goes = array( $t::item( 'updates-goes-plugins', 'ask', 'Plugins that GuardNgin deletes at night: 2' ) );
	// join 1517: one that stays says nothing about the other kind.
	foreach ( array( 'plugin-old-map' => array( 'updates-inactive' ), 'theme-old-look' => array( 'updates-extra-themes' ), 'schema-pro' => array( 'updates-inactive', 'updates-extra-themes' ) ) as $slug => $want ) {
		update_option( GuardNgin_Runner::RESULTS, array( 'updates' => array( 'time' => time(), 'items' => array( $t::item( "updates-goes-$slug", 'info', 'It is still on this website' ) ) ) ) );
		same( "goes: $slug is still there", $want, array_keys( GuardNgin_Solved::held( array( 'updates-inactive' => 'a', 'updates-extra-themes' => 'b' ) ) ) );
	}
	same( 'goes: they are still there', array( array( 'updates-goes-plugins' ), array(), array() ), solved_round( array_merge( $ok( 'updates-inactive' ), $goes ) ) );
	same( 'goes: now they are gone', array( 'Plugins that GuardNgin deletes at night: 2', 'About updates-inactive' ), solved_round( $ok( 'updates-inactive' ) )[1] );

	// Found between two rounds.
	solved_empty();
	$R::found( 'speed', $bad( 'speed-a' )[0] );
	solved_wait( 60 );
	solved_line( 'https-files', array( 'speed-a' ), array( 'open' => 0 ) );
	$R::found( 'speed', $ok( 'speed-a' )[0] );
	same( 'between: not before the proof', array( 'problem speed-a' ), solved_news() );
	solved_end();
	update_option( GuardNgin_Fixes::LOG, array( array_diff_key( GuardNgin_Fixes::log()[0], array( 'open' => 1 ) ) ) );
	$R::found( 'speed', $ok( 'speed-a' )[0] );
	same( 'between: after it, with who', array( 'problem speed-a', 'solved speed-a guardngin' ), solved_news() );
	same( 'between: the round does not say it again', array(), solved_end()[1] );
	solved_empty();
} );

group( 'solved: what a person reads in History', static function () {
	$GLOBALS['zone'] = 'UTC'; // join 160: a part before this one can have left another.
	$noon = look2_empty();
	$see  = static function () {
		return look2_lines( str_replace( '<li class="gn-by">', '<li>', look2_page( array( 'place' => 'checks' ) ) ) );
	};
	look2_round( $noon - 7200 );
	look2_event( $noon, 'solved', 'email-dns', 'The record SPF is missing', array( 'by' => 'other' ) );
	look2_event( $noon, 'solved', 'security-x', 'Something open', array( 'by' => 'guardngin' ) );
	look2_event( $noon, 'problem', 'house-tomorrow', 'Old downloads: 4', array(), '', 'todo' );
	look2_event( $noon, 'solved', 'speed-x', 'Nobody knows who' );
	look2_round( $noon, array( 'house-tomorrow' => 'Old downloads: 4' ), array( 'house-tomorrow' ), array( 'The record SPF is missing', 'Something open', 'Nobody knows who' ) );
	same( 'History: two groups, and the first line stays short', '12:00 Check: 1 new, 3 solved | New: Old downloads: 4 | Solved: Nobody knows who | Fixed by GuardNgin: 1 | Something open | Solved without GuardNgin: 1 | The record SPF is missing', $see()[0] );
	// Only the round knows it: its events are out of the list.
	look2_empty();
	look2_round( $noon - 7200 );
	look2_round( $noon, array(), array(), array( 'One', 'Two' ) );
	$old = $see()[0];
	$GLOBALS['options'][ GuardNgin_Runner::HISTORY ][1]['by'] = array( 'other', 'guardngin' );
	same( 'History: a round of an older version is as before', '12:00 Check: 2 solved | Solved: One | Solved: Two', $old );
	same( 'History: a round without its events', '12:00 Check: 2 solved | Fixed by GuardNgin: 1 | Two | Solved without GuardNgin: 1 | One', $see()[0] );
	$GLOBALS['options'][ GuardNgin_Runner::HISTORY ][1]['by'] = array( '<b>x', array() );
	same( 'History: nonsense is like nothing', $old, $see()[0] );
	look2_empty();
} );

group( 'solved: what other programs get', static function () {
	look2_empty();
	$send = new ReflectionMethod( 'GuardNgin_Report', 'events' );
	PHP_VERSION_ID < 80100 && $send->setAccessible( true );
	look2_event( time() - 9, 'solved', 'email-dns', 'One', array( 'by' => 'other' ) );
	look2_event( time() - 8, 'solved', 'security-x', 'Two', array( 'by' => 'guardngin' ) );
	look2_event( time() - 7, 'solved', 'speed-x', 'Three' );
	look2_event( time() - 6, 'solved', 'speed-y', 'Four', array( 'by' => 'anna.boss' ) );
	look2_event( time() - 5, 'fix', 'hsts', 'Five', array( 'by' => 'anna.boss', 'ok' => true ) );
	$rows = $send->invoke( null, 0, time(), 100 )['list'];
	same( 'portal: two ids, and never a name', array( 'other', 'guardngin', '', '', '' ), array_map( static function ( $r ) {
		return isset( $r['by'] ) ? $r['by'] : '';
	}, $rows ) );
	same( 'portal: everything else is as before', array( 'time', 'type', 'about', 'status', 'title' ), array_slice( array_keys( $rows[0] ), 0, 5 ) );
	look2_empty();
} );

group( 'solved: nobody waits for ever', static function () {
	$t    = 'GuardNgin_Tools';
	$bad  = array( $t::item( 'speed-x', 'ask', 'Something is slow' ) );
	$same = array( $t::item( 'speed-x', 'info', 'Something is slow' ) );
	$held = static function () {
		$h = GuardNgin_Runner::history();
		$h = end( $h );
		return isset( $h['held'] ) ? array_keys( $h['held'] ) : array();
	};
	$start = static function ( $more = array() ) use ( $bad ) {
		solved_empty();
		solved_round( $bad );
		solved_wait( 7200 );
		solved_line( 'hsts', array( 'speed-x' ), $more );
	};
	// A good repair, and the point stays as information with the same words.
	$start();
	same( 'info: the next check looks again', array( SOLVED_NO, array( 'speed-x' ) ), array( solved_round( $same ), $held() ) );
	solved_wait( 6 * DAY_IN_SECONDS );
	same( 'info: also after 6 days', array( SOLVED_NO, array( 'speed-x' ) ), array( solved_round( $same ), $held() ) );
	solved_wait( 2 * DAY_IN_SECONDS );
	same( 'info: not after 8 days, and nothing is called solved', array( SOLVED_NO, array() ), array( solved_round( $same ), $held() ) );
	$start();
	solved_round( $same );
	delete_option( GuardNgin_Fixes::LOG );
	same( 'info: not without its line', array( SOLVED_NO, array() ), array( solved_round( $same ), $held() ) );
	// Taken back, with other words: without its line it is still not solved.
	$start( array( 'ok' => false ) );
	$info = array( $t::item( 'speed-x', 'info', 'Other words' ) );
	solved_round( $info );
	delete_option( GuardNgin_Fixes::LOG );
	same( 'taken back: also without its line not solved', array( SOLVED_NO, array( 'speed-x' ) ), array( solved_round( $info ), $held() ) );

	// A new backup that never gets an end.
	$B = 'GuardNgin_Backup_New';
	$s = static function ( $ago ) use ( $B ) {
		update_option( $B::STATE, array( 'time' => time() - $ago, 'was' => 0, 'own' => true, 'keep' => array(), 'end' => 0, 'bad' => '' ) );
		return $B::runs();
	};
	$cron            = isset( $GLOBALS['cron'] ) ? $GLOBALS['cron'] : array();
	$GLOBALS['cron'] = array();
	same( 'backup: on its way for 2 days after its time, then it is over', array( true, true, false ), array( $s( -DAY_IN_SECONDS ), $s( 2 * DAY_IN_SECONDS - 60 ), $s( 2 * DAY_IN_SECONDS + 60 ) ) );
	same( 'backup: that is not written down, so a late answer still counts', 0, get_option( $B::STATE )['end'] );
	// Then the point speaks again, and not in words of a backup that is on its way. GuardNgin does not start one after the other.
	class_exists( 'UpdraftPlus_Backup_History' ) || eval( 'class UpdraftPlus_Backup_History { static function get_history() { return array(); } static function save_history( $x ) {} }' );
	$hooks = isset( $GLOBALS['hooks']['updraft_backupnow_backup_all'] ) ? $GLOBALS['hooks']['updraft_backupnow_backup_all'] : null;
	$GLOBALS['hooks']['updraft_backupnow_backup_all'] = array( 1 );
	$old   = $t::item( 'backup-age', 'ask', 'The last complete backup is old', 'Detail.' );
	$say   = static function ( $ago ) use ( $s, $B, $old ) {
		$s( $ago );
		$i = $B::judge( $old );
		return array( $i['status'], (int) strpos( ' ' . $i['detail'], 'GuardNgin lets UpdraftPlus make a new backup: ' ), (int) ( false !== strpos( $i['detail'], 'GuardNgin could not find out whether the new one is good.' ) ) );
	};
	same( 'backup: the point waits, and speaks again after that', array( array( 'info', 1, 0 ), array( 'ask', 0, 1 ) ), array( $say( DAY_IN_SECONDS ), $say( 3 * DAY_IN_SECONDS ) ) );
	$GLOBALS['hooks']['updraft_backupnow_backup_all'] = $hooks;
	$GLOBALS['cron'] = $cron;

	// The page asks this for each point.
	solved_empty();
	$GLOBALS['cache'] = array();
	$fresh            = 0;
	GuardNgin_Solved::tests( 'speed-x' );
	$GLOBALS['cache'][ GuardNgin_Steps::OPTION ] = 'seen';
	for ( $n = 0; $n < 50; $n++ ) {
		GuardNgin_Solved::tests( 'speed-' . $n );
		$fresh += isset( $GLOBALS['cache'][ GuardNgin_Steps::OPTION ] ) && 'seen' === $GLOBALS['cache'][ GuardNgin_Steps::OPTION ] ? 0 : 1;
	}
	unset( $GLOBALS['cache'] );
	same( 'page: the database is not asked again for each point', 0, $fresh );
	solved_empty();
} );
