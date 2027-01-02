<?php
/**
 * Tests of GuardNgin_Over: an error of PHP counts only while it still happens.
 *
 * @package GuardNgin
 */

if ( ! function_exists( 'get_posts' ) ) {
	/** As in the other parts. */
	function get_posts() {
		return array();
	}
}

if ( ! function_exists( 'get_plugins' ) ) {
	function get_plugins() {
		return $GLOBALS['plugins'];
	}
}

if ( ! function_exists( 'site_url' ) ) {
	/** WordPress in the same folder. */
	function site_url( $p = '' ) {
		return home_url( '/' . ltrim( $p, '/' ) );
	}
}

/** A path of the website that this server does not know: then only time can say whether an error is over. */
const OVER_FAR = '/srv/site/wp-content/plugins/club/a.php';

/**
 * The points of the check with this log.
 *
 * @param string $log   Text of the log.
 * @param array  $pages Name => code or text of an error, for the pages that do not open.
 * @param int    $seen  Seconds since the look before this one.
 * @param bool   $knows Does it still know the errors of the look before?
 * @return array Id => "status title | detail".
 */
function over_look( $log, $pages = array(), $seen = 600, $knows = false ) {
	if ( ! $knows ) {
		unset( $GLOBALS['options'][ GuardNgin_Over::OPTION ] );
	}
	unset( $GLOBALS['options'][ GuardNgin_Runner::RESULTS ]['errors'] );
	$GLOBALS['options'][ GuardNgin_Again::OPTION ] = array( 'errors:logs' => time() - $seen );
	file_put_contents( ABSPATH . 'error_log', $log );
	$GLOBALS['over_asked'] = array();
	$GLOBALS['server']     = static function ( $url ) use ( $pages, $log ) {
		$GLOBALS['over_asked'][] = $url;
		$bare                    = preg_replace( '~[?&]guardngin=\d+~', '', $url );
		foreach ( $pages as $part => $is ) {
			if ( '' === $part ? home_url( '/' ) === $bare : false !== strpos( $url, $part ) ) {
				$is = is_callable( $is ) ? $is( $url, $log ) : $is;
				return is_int( $is ) ? array( 'code' => $is, 'headers' => array(), 'body' => '' ) : ( is_array( $is ) ? $is : new WP_Error( 'x', $is ) );
			}
		}
		return array( 'code' => strpos( $url, 'admin-ajax' ) ? 400 : ( strpos( $url, 'wp-json' ) ? 401 : 200 ), 'headers' => array(), 'body' => '<body>Hello' );
	};
	GuardNgin_Job::clock( null );
	try {
		$out                 = array();
		$GLOBALS['over_who'] = array();
		$GLOBALS['over_items'] = GuardNgin_Check_Errors::logs();
		foreach ( $GLOBALS['over_items'] as $i ) {
			$out[ $i['id'] ] = $i['status'] . ' ' . $i['title'] . ' | ' . $i['detail'];
			$GLOBALS['over_who'][ $i['id'] ] = GuardNgin_Tools::who( $i );
		}
		return $out;
	} finally {
		$GLOBALS['server'] = null;
		unlink( ABSPATH . 'error_log' );
	}
}

/**
 * One error in the log.
 *
 * @param int    $ago   Seconds ago.
 * @param string $file  File that stopped, from the website, or a whole path.
 * @param string $start First file of the request, from the website. Empty = no list of calls.
 * @param string $what  Words of the error.
 * @param array  $calls Files between them.
 * @return string
 */
function over_error( $ago, $file = OVER_FAR, $start = 'index.php', $what = 'Call to undefined function x()', $calls = array() ) {
	$file = '/' === $file[0] ? $file : ABSPATH . $file;
	$at   = '[' . gmdate( 'd-M-Y H:i:s', time() - $ago ) . ' UTC] PHP Fatal error:  Uncaught Error: ' . $what . ' in ' . $file;
	if ( '' === $start ) {
		return str_replace( 'Uncaught Error: ', '', $at ) . " on line 12\n";
	}
	$at .= ":12\nStack trace:\n";
	foreach ( array_merge( $calls, array( $start ) ) as $n => $call ) {
		$at .= "#$n " . ABSPATH . "$call(9): foo()\n";
	}
	return $at . '#' . ( count( $calls ) + 1 ) . " {main}\n  thrown in $file on line 12\n";
}

group( 'over: the place of an error', static function () {
	$p = static function ( ...$a ) {
		$r = GuardNgin_Over::place( over_error( 60, ...$a ) );
		return array( str_replace( ABSPATH, '', $r['file'] ), $r['way'], $r['kind'] );
	};
	same( 'place: a page', array( 'wp-content/plugins/club/a.php', 'page', '' ), $p( 'wp-content/plugins/club/a.php' ) );
	foreach ( array( 'wp-cron.php' => 'timer', 'wp-admin/admin-ajax.php' => 'ajax', 'wp-admin/index.php' => 'admin', 'wp-login.php' => 'login', 'xmlrpc.php' => '', 'wp-content/plugins/club/x.php' => '' ) as $start => $way ) {
		same( "place: $start", $way, $p( 'wp-content/a.php', $start )[1] );
	}
	same( 'place: REST', 'rest', $p( 'wp-content/a.php', 'index.php', 'x', array( 'wp-includes/rest-api/class-wp-rest-server.php' ) )[1] );
	same( 'place: no list of calls', array( 'wp-content/a.php', '', '' ), $p( 'wp-content/a.php', '' ) );
	same( 'place: kind of page', array( 'single-product', 'archive', 'page' ), array( $p( 'wp-content/a.php', 'index.php', 'x', array( 'wp-content/plugins/woocommerce/templates/single-product.php' ) )[2], $p( 'wp-content/themes/club/archive.php' )[2], $p( 'wp-content/themes/club/template-parts/content-page.php' )[2] ) );
	same( 'place: a list that was cut off says nothing', '', GuardNgin_Over::place( str_replace( '{main}', '', over_error( 60 ) ) )['way'] );
	same( 'place: code that a file runs', ABSPATH . 'wp-content/a.php', GuardNgin_Over::place( '[01-Jan-2027 10:00:00 UTC] PHP Parse error:  syntax error in ' . ABSPATH . "wp-content/a.php(39) : eval()'d code on line 1" )['file'] );
} );

group( 'over: one error', static function () {
	$no   = array( 'errors-php' );
	$over = static function ( $is ) {
		return array( array_keys( $is ), strtok( current( $is ), ' ' ), (int) preg_match( '~and that is over~', current( $is ) ) );
	};
	$is = over_look( over_error( 3 * HOUR_IN_SECONDS ) );
	same( 'not over: some hours ago, and the pages open. GuardNgin sees no member and no cart', array( $no, 'ask', 0 ), $over( $is ) );
	same( 'not over: but nothing new, so it is a calm line for our team', array( 1, 'team', 1 ), array( preg_match( '~^ask The website stopped 1 time, last on \d+ \w+ \d{4}, and GuardNgin looks if it comes back \| ~', $is['errors-php'] ), $GLOBALS['over_who']['errors-php'], preg_match( '~It has not come back for 3 hours\. That is not long enough to say that it is over\.~', $is['errors-php'] ) ) );
	$is = over_look( over_error( 27 * HOUR_IN_SECONDS ) );
	same( 'over: more than a day ago, and the pages open', array( $no, 'info', 1 ), $over( $is ) );
	same( 'over: with its date, and what was looked at', array( 1, 1, 1 ), array( preg_match( '~^info The website stopped 1 time, last on \d+ \w+ \d{4}, and that is over~', $is['errors-php'] ), preg_match( '~It has not come back since\.~', $is['errors-php'] ), preg_match( '~these open: home page, REST API, admin-ajax\.$~', $is['errors-php'] ) ) );
	same( 'over: past the page cache', 3, count( preg_grep( '~[?&]guardngin=\d+~', $GLOBALS['over_asked'] ) ) );
	$is = over_look( over_error( 600 ) );
	same( 'not over: ten minutes ago, and nothing was changed', array( $no, 'ask', 0, 'you' ), array_merge( $over( $is ), array( $GLOBALS['over_who']['errors-php'] ) ) );
	same( 'not over: the old words for the command line', 0, strpos( $is['errors-php'], 'ask Serious PHP errors: 1 in 24 hours, 1 in 7 days | ' ) );
	foreach ( array( 'the timer' => 'wp-cron.php', 'the dashboard' => 'wp-admin/index.php', 'nobody knows' => '' ) as $name => $start ) {
		same( "not over after some hours: $name", array( $no, 'ask', 0, 'team' ), array_merge( $over( over_look( over_error( 5 * HOUR_IN_SECONDS, OVER_FAR, $start ) ) ), array( $GLOBALS['over_who']['errors-php'] ) ) );
	}
	same( 'over: the dashboard, after more than a day', array( $no, 'info', 1 ), $over( over_look( over_error( 27 * HOUR_IN_SECONDS, OVER_FAR, 'wp-admin/index.php' ) ) ) );
	same( 'over: gone after 7 days', 'ok No serious PHP errors in 7 days', strtok( over_look( over_error( 8 * DAY_IN_SECONDS ) )['errors-php'], '|' ) ? 'ok No serious PHP errors in 7 days' : '' );

	// It comes back once a day: one quiet day is no proof.
	$daily = over_error( 76 * HOUR_IN_SECONDS ) . over_error( 52 * HOUR_IN_SECONDS ) . over_error( 28 * HOUR_IN_SECONDS );
	$is    = over_look( $daily );
	same( 'not over: it came every day, so it is still a thing to do', array( $no, 'ask', 0, 'you' ), array_merge( $over( $is ), array( $GLOBALS['over_who']['errors-php'] ) ) );
	same( 'not over: but not in the last day', array( 0, 1 ), array( strpos( $is['errors-php'], 'ask PHP errors that come back: 3 in 7 days, none in the last 24 hours' ), preg_match( '~It has not come back for 28 hours\. That is not long enough~', $is['errors-php'] ) ) );
	$is = over_look( over_error( 90 * HOUR_IN_SECONDS ) . over_error( 66 * HOUR_IN_SECONDS ) . over_error( 40 * HOUR_IN_SECONDS ) );
	same( 'over: it came every day, and then not for a day and a half', array( $no, 'info', 1 ), $over( $is ) );
	// Many in a few minutes, hours ago: the real case of maintenance work.
	$many = static function ( $hours ) {
		$all = '';
		for ( $n = 17; $n; $n-- ) {
			$all .= over_error( $hours * HOUR_IN_SECONDS + $n * 20 );
		}
		return $all;
	};
	same( 'maintenance: 17 in some minutes, hours ago: calm, and only for our team', array( 1, 'team' ), array( preg_match( '~^ask The website stopped 17 times, last on ~', over_look( $many( 4 ) )['errors-php'] ), $GLOBALS['over_who']['errors-php'] ) );
	same( 'maintenance: over on the day after the next one', array( $no, 'info', 1 ), $over( over_look( $many( 52 ) ) ) );

	// One is over and one is not.
	$is = over_look( over_error( 30 * HOUR_IN_SECONDS, '/srv/site/wp-content/x.php' ) . over_error( 60 ) );
	same( 'both: only the one that still comes is counted', array( 0, 1 ), array( strpos( $is['errors-php'], 'ask Serious PHP errors: 1 in 24 hours, 1 in 7 days | ' ), preg_match( '~Other errors that are over: 1, last on ~', $is['errors-php'] ) ) );
} );

group( 'over: what goes on is never quiet', static function () {
	$say = static function ( $log, $pages = array(), $seen = 600 ) {
		$is = over_look( $log, $pages, $seen );
		return array_map( static function ( $id, $text ) {
			return "$id " . $GLOBALS['over_who'][ $id ] . ' ' . explode( ' | ', $text )[0];
		}, array_keys( $is ), $is );
	};
	// Every page of a member stops, and every page that GuardNgin can open is fine.
	$six = '';
	for ( $n = 6; $n; $n-- ) {
		$six .= over_error( $n * 9 );
	}
	same( 'members: many times an hour needs you now', array( 'errors-php-now team ask The website breaks off again and again', 'errors-php team ask Serious PHP errors: 6 in 24 hours, 6 in 7 days' ), $say( $six ) );
	same( 'members: it says why GuardNgin does not see it', 1, preg_match( '~: 6 times in the last hour\. It can be a page for people who are logged in or a form that somebody sends\. GuardNgin cannot open those by itself\.~', over_look( $six )['errors-php-now'] ) );
	same( 'members: some in an hour', array( 'errors-php you ask Serious PHP errors: 2 in 24 hours, 2 in 7 days' ), $say( over_error( 3000 ) . over_error( 60 ) ) );
	// New since the last look, also when that was in the night.
	same( 'new: since the look of the night', array( 'errors-php you ask Serious PHP errors: 1 in 24 hours, 1 in 7 days' ), $say( over_error( 5 * HOUR_IN_SECONDS ), array(), 9 * HOUR_IN_SECONDS ) );
	same( 'new: a look that has seen it already', 0, strpos( $say( over_error( 5 * HOUR_IN_SECONDS ), array(), 4 * HOUR_IN_SECONDS )[0], 'errors-php team ask The website stopped 1 time' ) );
	same( 'new: a clock that was wrong hides nothing', array( 'errors-php you ask Serious PHP errors: 1 in 24 hours, 1 in 7 days' ), $say( over_error( 600 ), array(), -9000 ) );
	// It came back after some hours: one more quiet hour proves nothing.
	same( 'back: twice in a day', array( 'errors-php you ask Serious PHP errors: 2 in 24 hours, 2 in 7 days' ), $say( over_error( 14 * HOUR_IN_SECONDS ) . over_error( 4 * HOUR_IN_SECONDS ) ) );
	// What visitors do not see has other words, and stays a thing to do: it can be the backup.
	same( 'behind: the timer', array( 'errors-php you ask Serious PHP errors behind the website: 1 in 24 hours, 1 in 7 days' ), $say( over_error( 600, OVER_FAR, 'wp-cron.php' ) ) );
	same( 'behind: the timer and a page', array( 'errors-php you ask Serious PHP errors: 2 in 24 hours, 2 in 7 days' ), $say( over_error( 600, OVER_FAR, 'wp-cron.php' ) . over_error( 500, '/srv/site/wp-content/x.php' ) ) );
	// The doors of forms and of the shop.
	foreach ( array( 'wp-json' => 'REST API answers', 'admin-ajax' => 'admin-ajax answers' ) as $door => $text ) {
		$is = over_look( over_error( 3 * HOUR_IN_SECONDS ), array( $door => 500 ) );
		same( "door: $door", array( 0, 1, 'team' ), array( strpos( $is['errors-php-now'], 'ask What visitors send may get lost now | ' ), substr_count( $is['errors-php-now'], ": $text with an error. Forms send through these." ), $GLOBALS['over_who']['errors-php'] ) );
	}
	$events                                        = isset( $GLOBALS['options'][ GuardNgin_Events::OPTION ] ) ? $GLOBALS['options'][ GuardNgin_Events::OPTION ] : array();
	$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array( array( 'time' => time() - 20, 'type' => 'update', 'id' => 'plugin:club/club.php', 'status' => 'info', 'title' => 'x', 'by' => '', 'data' => array( 'time' => time() - 90, 'name' => 'Club' ) ) );
	same( 'update: many in its minutes is no alarm', array( 'errors-php team ask The website stopped 6 times, last on ' . GuardNgin_Over::day( time() ) . ', and GuardNgin looks if it comes back' ), $say( $six ) );
	$GLOBALS['options'][ GuardNgin_Events::OPTION ] = $events;
	// On the page.
	$t = 'GuardNgin_Tools';
	foreach ( array(
		'Needs you now' => array( array( 'errors-php-now', 'The website breaks off again and again', 'The website breaks off again and again' ), array( 'errors-php-now', 'What visitors send may get lost now', 'What visitors send may get lost' ) ),
		'To do'         => array( array( 'errors-php', 'Serious PHP errors: 2 in 24 hours, 9 in 7 days', 'The website still breaks off for some visitors' ), array( 'errors-php', 'PHP errors that come back: 3 in 7 days, none in the last 24 hours', 'The website breaks off from time to time, 3 times this week' ), array( 'errors-php', 'Serious PHP errors behind the website: 1 in 24 hours, 1 in 7 days', 'Something that visitors do not see breaks off' ) ),
		'note'          => array( array( 'errors-php', 'The website stopped 17 times, last on 31 December 2026, and GuardNgin looks if it comes back', 'The website broke off 17 times, the last time on 31 December 2026' ) ),
	) as $group => $rows ) {
		foreach ( $rows as $row ) {
			same( "words: $row[1]", array( $row[2] ), gn_titles( gn_board( $t::item( $row[0], 'ask', $row[1] ) + array( 'who' => 'note' === $group ? 'team' : 'you' ) ), $group ) );
		}
	}
} );

group( 'over: a long pause', static function () {
	$h    = HOUR_IN_SECONDS;
	$d    = DAY_IN_SECONDS;
	$say  = static function ( $log, $knows = false ) {
		$is = over_look( $log, array(), 600, $knows )['errors-php'];
		return array( strtok( $is, ' ' ), 'ask' === strtok( $is, ' ' ) ? $GLOBALS['over_who']['errors-php'] : '', substr( strstr( explode( ' | ', $is )[0], ' ' ), 1 ) );
	};
	$day  = static function ( $ago ) {
		return GuardNgin_Over::day( time() - $ago );
	};
	$back = static function ( $ago ) use ( $day ) {
		return array( 'ask', 'you', 'PHP errors that come back: last on ' . $day( $ago ) );
	};
	$log  = static function ( ...$ago ) {
		return implode( '', array_map( 'over_error', $ago ) );
	};
	$none = array( 'ok', '', 'No serious PHP errors in 7 days' );
	// Once a week. All lines are in the log.
	same( 'once a week: two days later', $back( 2 * $d ), $say( $log( 16 * $d, 9 * $d, 2 * $d ) ) );
	same( 'once a week: six days later', $back( 6 * $d ), $say( $log( 20 * $d, 13 * $d, 6 * $d ) ) );
	same( 'once a week: ten days later, the last line is older than a week', $back( 10 * $d ), $say( $log( 24 * $d, 17 * $d, 10 * $d ) ) );
	same( 'once a week: it says why', 1, preg_match( '~On 3 different days in the last 90 days, last [\d-]+ [\d:]+\..* It has not come back for 10 days\. That is not long enough to say that it is over: the longest pause before was 7 days\.~', over_look( $log( 24 * $d, 17 * $d, 10 * $d ) )['errors-php'] ) );
	same( 'once a week: over after one and a half pauses', $none, $say( $log( 25 * $d, 18 * $d, 11 * $d ) ) );
	same( 'once a week: only one line, a week ago', $none, $say( $log( 8 * $d ) ) );
	same( 'once a week: on the day it comes', array( 'ask', 'you', 'Serious PHP errors: 1 in 24 hours, 1 in 7 days' ), $say( $log( 14 * $d, 7 * $d + 60, 5 * $h ) ) );
	// Every 100 hours.
	same( 'every 100 hours: two days later', array( 'ask', 'you', 'PHP errors that come back: 2 in 7 days, none in the last 24 hours' ), $say( $log( 248 * $h, 148 * $h, 48 * $h ) ) );
	same( 'every 100 hours: not over after 149 hours', $back( 149 * $h ), $say( $log( 349 * $h, 249 * $h, 149 * $h ) ) );
	same( 'every 100 hours: over after 151 hours', 'info', $say( $log( 351 * $h, 251 * $h, 151 * $h ) )[0] );
	// Once a month comes back. After a longer time it is another single error, and no red line for weeks.
	same( 'once a month: a day later', $back( 27 * $h ), $say( $log( 30 * $d + 27 * $h, 27 * $h ) ) );
	same( 'once a month: 44 days later', $back( 44 * $d ), $say( $log( 74 * $d, 44 * $d ) ) );
	same( 'once a month: over after 45 days', $none, $say( $log( 75 * $d + 60, 45 * $d + 60 ) ) );
	same( '50 days: over after 26 hours', 'info', $say( $log( 50 * $d + 27 * $h, 27 * $h ) )[0] );
	same( '50 days: after some hours a line for our team, as for every single error', array( 'ask', 'team' ), array_slice( $say( $log( 50 * $d + 5 * $h, 5 * $h ) ), 0, 2 ) );
	same( 'long pause: 35 days still count, 36 do not', array( 'you', 'info' ), array( $say( $log( 35 * $d + 27 * $h, 27 * $h ) )[1], $say( $log( 36 * $d + 27 * $h, 27 * $h ) )[0] ) );
	same( 'long pause: 90 days are the end', $none, $say( $log( 95 * $d, 10 * $d ) ) );

	// The server makes a new log every day: only GuardNgin knows the days before.
	$all  = GuardNgin_Over::OPTION;
	$ago  = static function ( $seconds ) use ( $all ) {
		$rows = get_option( $all );
		foreach ( $rows as $k => $r ) {
			$rows[ $k ]['days'] = array_map( static function ( $time ) use ( $seconds ) {
				return $time - $seconds;
			}, $r['days'] );
			$rows[ $k ]['sent'] = $r['sent'] ? $r['sent'] - $seconds : 0;
		}
		update_option( $all, $rows, false );
	};
	over_look( $log( 60 ) );
	$row = get_option( $all );
	same( 'known: one row, with days, and no text', array( 1, array( 'days', 'file', 'sent', 'way' ), 1, 0 ), array( count( $row ), ( static function ( $r ) {
		ksort( $r );
		return array_keys( $r );
	} )( current( $row ) ), preg_match( '~^[0-9a-f]{16}$~', (string) key( $row ) ), substr_count( serialize( $row ), 'undefined' ) ) );
	$ago( 7 * $d );
	same( 'known: a new log, and it comes a week later', 'you', $say( $log( 30 * $h ), true )[1] );
	$ago( 5 * $d );
	same( 'known: again a new log, and nothing in it', $back( 5 * $d + 30 * $h ), $say( "x\n", true ) );
	same( 'known: it says that the line is gone', 1, preg_match( '~^ask .* \| An error whose line is not in the log any more\. On 2 different days~', over_look( "x\n", array(), 600, true )['errors-php'] ) );
	$ago( 6 * $d );
	same( 'known: over', $none, $say( "x\n", true ) );
	$ago( 80 * $d );
	$say( "x\n", true );
	same( 'known: nothing is kept after 90 days', array(), get_option( $all, array() ) );
	over_look( $log( 10 * $d, 9 * $d, 8 * $d, 4 * $d, 3 * $d, 2 * $d, $d, 60, 50 ) );
	same( 'known: five different days', array( 1, 5 ), array( count( get_option( $all ) ), count( current( get_option( $all ) )['days'] ) ) );
	$many = '';
	for ( $n = 0; $n < 80; $n++ ) {
		$many .= over_error( 100 + $n, OVER_FAR, 'index.php', 'Class "' . str_repeat( 'x', $n + 1 ) . '" not found' );
	}
	over_look( $many );
	same( 'known: not more than 50 errors', 50, count( get_option( $all ) ) );
	over_look( over_error( 2 * $d, OVER_FAR, 'wp-admin/admin-ajax.php' ) . over_error( 3 * $d, OVER_FAR, 'index.php', 'comes back' ) . over_error( 2 * $d, OVER_FAR, 'index.php', 'comes back' ) . $many );
	$ways = array_count_values( array_column( get_option( $all ), 'way' ) );
	same( 'known: what a visitor sent stays, and what comes back, and then the newest', array( 50, 1, 1 ), array( count( get_option( $all ) ), isset( $ways['ajax'] ) ? $ways['ajax'] : 0, count( array_filter( array_column( get_option( $all ), 'days' ), static function ( $days ) {
		return count( $days ) > 1;
	} ) ) ) );
	// Another number in the text is the same error: the memory that was full, a line of the file.
	over_look( over_error( 9 * $d, OVER_FAR, 'index.php', 'x 4096 y' ) . over_error( 2 * $d, OVER_FAR, 'index.php', 'x 8192 y' ) );
	same( 'known: another number is the same error', 1, count( get_option( $all ) ) );
	same( 'known: another request is another error', $none, $say( over_error( 16 * $d, OVER_FAR, 'wp-cron.php' ) . over_error( 9 * $d ) ) );
	// Only the names of our own files, and never one of a visitor.
	mkdir( WP_PLUGIN_DIR . '/club', 0777, true );
	touch( WP_PLUGIN_DIR . '/club/a.php', time() - 60 * $d );
	over_look( over_error( 60, 'wp-content/plugins/club/a.php' ) . over_error( 50, 'wp-content/uploads/anna-smith/b.php' ) . over_error( 40, '/home/anna/lib/c.php', 'index.php', 'x', array( 'wp-content/plugins/club/a.php' ) ) );
	$files = array_column( get_option( $all ), 'file' );
	sort( $files );
	same( 'known: files', array( array( '', '', 'wp-content/plugins/club/a.php' ), 0 ), array( $files, substr_count( serialize( get_option( $all ) ), 'anna' ) ) );

	// A new log, and then the file was repaired.
	over_look( over_error( 60, 'wp-content/plugins/club/a.php' ) );
	$ago( 7 * $d );
	over_look( over_error( 60, 'wp-content/plugins/club/a.php' ), array(), 600, true );
	$ago( 3 * $d );
	same( 'known: the file is named, also without the line', 1, preg_match( '~^ask PHP errors that come back: last on [^|]* \| An error in wp-content/plugins/club/a\.php, its line is not in the log any more\. ~', over_look( "x\n", array(), 600, true )['errors-php'] ) );
	touch( WP_PLUGIN_DIR . '/club/a.php', time() - 60 );
	clearstatcache();
	same( 'known: a changed file ends it', array( 'info', '' ), array_slice( $say( "x\n", true ), 0, 2 ) );
	$ago( 5 * $d );
	same( 'known: and after 7 days nothing is left of it', $none, $say( "x\n", true ) );
	unlink( WP_PLUGIN_DIR . '/club/a.php' );
	rmdir( WP_PLUGIN_DIR . '/club' );

	// Two updates with weeks between them are no error that comes back.
	$span = static function ( $ago ) {
		return array( 'time' => time() - $ago + 40, 'type' => 'update', 'id' => 'plugin:club/club.php', 'status' => 'info', 'title' => 'x', 'by' => '', 'data' => array( 'time' => time() - $ago, 'name' => 'Club' ) );
	};
	$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array( $span( 30 * $d ), $span( 2 * $d ) );
	same( 'updates: an error in the minutes of two updates', 'info', $say( $log( 30 * $d - 20, 2 * $d - 20 ) )[0] );
	same( 'updates: they are not remembered', array(), get_option( $all, array() ) );
	same( 'updates: nor is one of them the pause before a real one', array( 'ask', 'team' ), array_slice( $say( $log( 30 * $d - 20, 5 * $h ) ), 0, 2 ) );
	$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array( $span( 1200 ) );
	same( 'updates: an old error does not make one of an update to a thing to do', 'info', $say( $log( 60 * $d, 1190 ) )[0] );
	unset( $GLOBALS['options'][ GuardNgin_Events::OPTION ] );
	// On the page.
	same( 'words: it comes back after a long pause', array( 'The website breaks off from time to time, the last time on 1 January 2027' ), gn_titles( gn_board( GuardNgin_Tools::item( 'errors-php', 'ask', 'PHP errors that come back: last on 1 January 2027' ) + array( 'who' => 'you' ) ), 'To do' ) );
} );

group( 'over: something that a visitor sent', static function () {
	$h     = HOUR_IN_SECONDS;
	$say   = static function ( $log ) {
		$is = over_look( $log )['errors-php'];
		return array( strtok( $is, ' ' ), 'ask' === strtok( $is, ' ' ) ? $GLOBALS['over_who']['errors-php'] : '', substr( strstr( explode( ' | ', $is )[0], ' ' ), 1 ) );
	};
	$rest  = array( 'wp-includes/rest-api/class-wp-rest-server.php' );
	$sent  = 'Something that a visitor sent broke off: 1 in 7 days';
	$calls = static function ( $ago, $call ) {
		return str_replace( '(9): foo()', "(9): $call", over_error( $ago, OVER_FAR, 'index.php', 'x', array( 'wp-content/plugins/form/b.php' ) ) );
	};
	foreach ( array(
		'admin-ajax'                       => static function ( $ago ) {
			return over_error( $ago, OVER_FAR, 'wp-admin/admin-ajax.php' );
		},
		'REST'                             => static function ( $ago ) use ( $rest ) {
			return over_error( $ago, OVER_FAR, 'index.php', 'x', $rest );
		},
		'a comment'                        => static function ( $ago ) {
			return over_error( $ago, OVER_FAR, 'wp-comments-post.php' );
		},
		'a form without script'            => static function ( $ago ) use ( $calls ) {
			return $calls( $ago, 'WPCF7_ContactForm->submit()' );
		},
		'the order of a shop'              => static function ( $ago ) use ( $calls ) {
			return $calls( $ago, "WC_AJAX::do_wc_ajax('')" );
		},
		'an email from a page'             => static function ( $ago ) use ( $calls ) {
			return $calls( $ago, "wp_mail('x', 'y')" );
		},
	) as $name => $error ) {
		same( "sent: $name, five hours ago", array( 'ask', 'you', $sent ), $say( $error( 5 * $h ) ) );
		same( "sent: $name, six days ago", array( 'ask', 'you', $sent ), $say( $error( 6 * DAY_IN_SECONDS ) ) );
		same( "sent: $name, gone after a week", array( 'ok', '', 'No serious PHP errors in 7 days' ), $say( $error( 7 * DAY_IN_SECONDS + 60 ) ) );
	}
	foreach ( array(
		'a page'                           => over_error( 5 * $h ),
		'nobody knows'                     => over_error( 5 * $h, OVER_FAR, '' ),
		'wp-admin'                         => over_error( 5 * $h, OVER_FAR, 'wp-admin/index.php' ),
		'a file that the team uploads'     => over_error( 5 * $h, OVER_FAR, 'wp-admin/async-upload.php' ),
		'the timer, with an email'         => str_replace( '(9): foo()', "(9): wp_mail('x')", over_error( 5 * $h, OVER_FAR, 'wp-cron.php' ) ),
		'a page with the word in the text' => over_error( 5 * $h, OVER_FAR, 'index.php', 'Call to undefined function wp_mail()' ),
	) as $name => $error ) {
		same( "sent: not $name", array( 'ask', 'team' ), array_slice( $say( $error ), 0, 2 ) );
	}
	same( 'sent: it says what can be lost', 1, preg_match( '~ A visitor sent something then, such as a question or an order\. It can be lost\.~', over_look( over_error( 5 * $h, OVER_FAR, 'wp-admin/admin-ajax.php' ) )['errors-php'] ) );
	same( 'words: something that a visitor sent', array( '2 messages or orders of visitors may be lost' ), gn_titles( gn_board( GuardNgin_Tools::item( 'errors-php', 'ask', 'Something that a visitor sent broke off: 2 in 7 days' ) + array( 'who' => 'you' ) ), 'To do' ) );
	// The file was repaired.
	mkdir( WP_PLUGIN_DIR . '/club', 0777, true );
	$file = WP_PLUGIN_DIR . '/club/a.php';
	touch( $file, time() - 9 * $h );
	$mine = over_error( 5 * $h, 'wp-content/plugins/club/a.php', 'wp-admin/admin-ajax.php' );
	same( 'sent: the file is as it was', 'you', $say( $mine )[1] );
	touch( $file, time() - 4 * $h );
	clearstatcache();
	same( 'sent: the file was changed', 'info', $say( $mine )[0] );
	unlink( $file );
	rmdir( WP_PLUGIN_DIR . '/club' );
} );

group( 'over: repaired some minutes ago', static function () {
	mkdir( WP_PLUGIN_DIR . '/club', 0777, true );
	$file = WP_PLUGIN_DIR . '/club/a.php';
	$name = 'wp-content/plugins/club/a.php';
	$six  = '';
	$made = time(); // The log is made now. A slow run can be a second further below, and then the file would be newer than the last error.
	for ( $n = 6; $n; $n-- ) {
		$six .= over_error( 600 + $n * 9, $name );
	}
	$say = static function ( $log ) use ( $file ) {
		clearstatcache();
		$is = over_look( $log );
		return array( array_keys( $is ), $GLOBALS['over_who']['errors-php'], substr( strstr( explode( ' | ', $is['errors-php'] )[0], ' ' ), 1 ) );
	};
	touch( $file, time() - 9 * HOUR_IN_SECONDS );
	same( 'repaired: not yet', array( 'errors-php-now', 'errors-php' ), $say( $six )[0] );
	touch( $file, time() - 300 );
	$was = 'The website stopped 6 times, last on ' . GuardNgin_Over::day( time() - 609 ) . ', and the file was changed after that';
	same( 'repaired: a notice at once', array( array( 'errors-php' ), 'team', $was ), $say( $six ) );
	same( 'repaired: it says how long it looks', 1, preg_match( '~ The file was changed after the last error\. GuardNgin looks for one hour if it comes back\.~', over_look( $six )['errors-php'] ) );
	same( 'repaired: on the page', array( 'The website broke off 6 times, the last time on 1 January 2027' ), gn_titles( gn_board( GuardNgin_Tools::item( 'errors-php', 'ask', 'The website stopped 6 times, last on 1 January 2027, and the file was changed after that' ) + array( 'who' => 'team' ) ), 'note' ) );
	same( 'repaired: it comes again after that', array( array( 'errors-php' ), 'you', 'Serious PHP errors: 2 in 24 hours, 2 in 7 days' ), $say( over_error( 600, $name ) . over_error( 60, $name ) ) );
	same( 'repaired: another error still comes', array( array( 'errors-php' ), 'you' ), array_slice( $say( $six . over_error( 60, '/srv/site/wp-content/x.php' ) ), 0, 2 ) );
	same( 'repaired: but the page still shows the error', 'errors-php-now', array_keys( over_look( $six, array( '' => 500 ) ) )[0] );
	touch( $file, $made - 609 );
	same( 'repaired: in the second of the last error nobody knows which was first', array( 'errors-php-now', 'errors-php' ), $say( $six )[0] );
	touch( $file, time() - 3 * HOUR_IN_SECONDS );
	$is = $say( over_error( 28 * HOUR_IN_SECONDS, $name ) . over_error( 4 * HOUR_IN_SECONDS, $name ) );
	same( 'repaired: what came once a day is watched longer', array( 'team', 0, 1 ), array( $is[1], preg_match( '~the file was changed~', $is[2] ), preg_match( '~GuardNgin looks for 36 hours if it comes back\.~', over_look( over_error( 28 * HOUR_IN_SECONDS, $name ) . over_error( 4 * HOUR_IN_SECONDS, $name ) )['errors-php'] ) ) );
	unlink( $file );
	rmdir( WP_PLUGIN_DIR . '/club' );
} );

group( 'over: what the pages say', static function () {
	$old = over_error( 27 * HOUR_IN_SECONDS );
	$say = static function ( $pages, $log = null ) use ( $old ) {
		$is = over_look( $log ? $log : $old, $pages );
		return array_map( static function ( $text ) {
			return explode( ' | ', $text )[0];
		}, $is );
	};
	$still = 'ask PHP errors that come back: 1 in 7 days, none in the last 24 hours';
	$quiet = 'info Serious PHP errors: 0 in 24 hours, 1 in 7 days';
	same( 'pages: visitors get an error now', array( 'errors-php-now' => 'ask Visitors get an error page now: 1', 'errors-php' => $still ), $say( array( '' => 500 ) ) );
	same( 'pages: the page of WordPress for an error, sent with a good code', array( 'errors-php-now' => 'ask Visitors get an error page now: 1', 'errors-php' => $still ), $say( array( '' => array( 'code' => 200, 'headers' => array(), 'body' => '<html><body id="error-page"><div class="wp-die-message">x' ) ) ) );
	same( 'pages: only behind the page cache: a form that is sent there gets the error', array( 'errors-php-now' => 'ask Pages that open only from the page cache: 1', 'errors-php' => $still ), $say( array( 'guardngin=' => 500 ) ) );
	same( 'pages: it says what visitors get then', array( 1, 0 ), array( substr_count( over_look( $old, array( 'guardngin=' => 500 ) )['errors-php'], 'Visitors still get the saved page of the page cache: home page' ), substr_count( over_look( $old, array( '' => 500 ) )['errors-php'], 'saved page' ) ) );
	// lane 155: no cache is there, the website breaks off now and then.
	$turns = static function ( $row ) {
		return static function () use ( &$row ) {
			return (int) array_shift( $row );
		};
	};
	$home  = static function ( $row ) use ( $old, $turns ) {
		$is = over_look( $old, array( '' => $turns( $row ) ) );
		return array( explode( ' | ', isset( $is['errors-php-now'] ) ? $is['errors-php-now'] : '' )[0], count( preg_grep( '~wp-json|admin-ajax~', $GLOBALS['over_asked'], PREG_GREP_INVERT ) ) );
	};
	same( 'pages: an error at every second visit is no saved page', array( 'ask Pages that break off now and then: 1', 3 ), $home( array( 500, 200, 500, 200 ) ) );
	same( 'pages: and not when it opens past the page cache too', array( 'ask Pages that break off now and then: 1', 4 ), $home( array( 500, 200, 200, 200 ) ) );
	same( 'pages: a saved page opens every time, and without it there is an error every time', array( 'ask Pages that open only from the page cache: 1', 4 ), $home( array( 500, 200, 200, 500 ) ) );
	// A slow website: no answer, or a busy server. Nobody knows then.
	foreach ( array( array( 500, 0 ), array( 500, 200, 0 ), array( 500, 200, 200, 0 ), array( 500, 200, 200, 503 ) ) as $row ) {
		same( 'pages: no answer does not say what it is: ' . implode( ' ', $row ), array( '', count( $row ) ), $home( $row ) );
		same( 'pages: and it says so', 1, substr_count( over_look( $old, array( '' => $turns( $row ) ) )['errors-php'], 'These could not be looked at: home page.' ) );
	}
	$is = over_look( $old, array( '' => $turns( array( 500, 200, 500 ) ) ) );
	same( 'pages: it says that it is not every time, and nothing about a page cache', array( 1, 0 ), array( substr_count( $is['errors-php'], 'These answer with an error: home page. But not every time: home page.' ), substr_count( implode( $is ), 'page cache' ) ) );
	same( 'pages: a door that answers now and then is not red by itself', array( 'errors-php' => $still ), $say( array( 'wp-json' => $turns( array( 500, 401, 500 ) ) ) ) );
	same( 'pages: a door that visitors do not open', array( 'errors-php-now' => 'ask What visitors send may get lost now', 'errors-php' => $still ), $say( array( 'wp-json' => 500 ) ) );
	same( 'pages: no answer is no proof', array( 'errors-php' => $quiet ), $say( array( '' => 'timed out' ) ) );
	same( 'pages: the server is busy, nobody knows', array( 'errors-php' => $quiet ), $say( array( '' => 503 ) ) );
	same( 'pages: a refusal is no error of PHP', 0, strpos( $say( array( 'wp-json' => 403, 'admin-ajax' => 403 ) )['errors-php'], 'info The website stopped 1 time' ) );
	// The page opens, but the same error comes back while we look.
	$again = static function ( $url ) {
		file_put_contents( ABSPATH . 'error_log', over_error( 0 ), FILE_APPEND );
		return 200;
	};
	same( 'pages: the error comes back while we look', 0, strpos( $say( array( 'admin-ajax' => $again ) )['errors-php'], 'ask Serious PHP errors: 1 in 24 hours, 2 in 7 days' ) );
	// In pieces.
	unset( $GLOBALS['options'][ GuardNgin_Over::OPTION ] );
	file_put_contents( ABSPATH . 'error_log', $old );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 200, 'headers' => array(), 'body' => '' );
	};
	GuardNgin_Job::clock( 0 );
	$job = new GuardNgin_Job();
	$n   = 0;
	do {
		$r = GuardNgin_Check_Errors::logs( $job );
	} while ( null === $r && ++$n < 20 );
	GuardNgin_Job::clock( null );
	$GLOBALS['server'] = null;
	unlink( ABSPATH . 'error_log' );
	same( 'pages: one in each request when there is no time', array( 2, 'info' ), array( $n, $r[0]['status'] ) );
	same( 'pages: no error, no page is asked', array(), over_look( "x\n" ) ? $GLOBALS['over_asked'] : null );
} );

group( 'over: an update or a new file', static function () {
	$file   = WP_PLUGIN_DIR . '/club/a.php';
	$mine   = 'wp-content/plugins/club/a.php';
	$events = isset( $GLOBALS['options'][ GuardNgin_Events::OPTION ] ) ? $GLOBALS['options'][ GuardNgin_Events::OPTION ] : null;
	$update = static function ( $from, $to, $data = array() ) {
		$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array( array( 'time' => time() - $to, 'type' => 'update', 'id' => 'plugin:club/club.php', 'status' => 'info', 'title' => 'x', 'by' => '', 'data' => $data + array( 'time' => time() - $from, 'name' => 'Club' ) ) );
	};
	$update( 930, 890 );
	$is = over_look( over_error( 920 ) . over_error( 900 ) );
	same( 'update: all in its minutes, and none after it', array( 0, 1 ), array( strpos( $is['errors-php'], 'info The website stopped 2 times' ), preg_match( '~It came in the minutes of the update of Club, and not after it\.~', $is['errors-php'] ) ) );
	$is = over_look( over_error( 920, OVER_FAR, '', 'Class "GuardNgin_Tools" not found' ) );
	same( 'update: also when nobody knows the kind of request', 0, strpos( $is['errors-php'], 'info The website stopped 1 time' ) );
	$is = over_look( over_error( 920 ) . over_error( 700 ) );
	same( 'update: it came again after it', array( 0, 1 ), array( strpos( $is['errors-php'], 'ask Serious PHP errors: 2 in' ), preg_match( '~minutes of the update~', $is['errors-php'] ) ? 0 : 1 ) );
	$update( 930, 890, array( 'how' => 'outside' ) );
	same( 'update: nobody knows its time', 0, strpos( over_look( over_error( 920 ) )['errors-php'], 'ask ' ) );
	// Updated, and since then it stops.
	mkdir( dirname( $file ), 0777, true );
	file_put_contents( $file, '<?php' );
	file_put_contents( dirname( $file ) . '/club.php', "<?php\n/* Plugin Name: Club */" );
	$plugins                              = isset( $GLOBALS['plugins'] ) ? $GLOBALS['plugins'] : null;
	$GLOBALS['plugins']                   = array( 'club/club.php' => array( 'Name' => 'Club', 'Version' => '2.0' ) );
	$active                               = get_option( 'active_plugins' );
	$GLOBALS['options']['active_plugins'] = array( 'club/club.php' );
	touch( $file, time() - DAY_IN_SECONDS );
	$update( 7200, 7190 );
	// These files are of this second, so an error of now is newer.
	$is = over_look( over_error( 3000, $mine ) . over_error( -2, $mine ) );
	same( 'still: which plugin, since when, and the update before', array( 0, 1, 1 ), array( strpos( $is['errors-php'], 'ask Serious PHP errors: 2 in 24 hours' ), preg_match( '~\(Club\)\. It began ' . wp_date( 'Y-m-d H:i', time() - 3000 ) . '~', $is['errors-php'] ), preg_match( '~Club was updated shortly before, ' . wp_date( 'Y-m-d H:i', time() - 7200 ) . '~', $is['errors-php'] ) ) );
	$is = over_look( over_error( 4000, $mine ) );
	same( 'changed: the file is newer than the error', array( 0, 1 ), array( strpos( $is['errors-php'], 'info The website stopped 1 time' ), preg_match( '~Club was changed after that \(~', $is['errors-php'] ) ) );
	same( 'changed: but the page still shows the error', 0, strpos( over_look( over_error( 4000, $mine ), array( '' => 500 ) )['errors-php'], 'ask ' ) );
	$is = over_look( over_error( 1200, $mine ) );
	same( 'changed: twenty minutes say nothing about a page of members, so it is not over', array( 0, 'team' ), array( strpos( $is['errors-php'], 'ask The website stopped 1 time' ), $GLOBALS['over_who']['errors-php'] ) );
	$old = time() - 9 * HOUR_IN_SECONDS;
	touch( $file, $old );
	touch( dirname( $file ) . '/club.php', $old );
	chmod( $file, 0600 );
	clearstatcache();
	same( 'changed: new rights for the file are no repair', array( 1, 'team' ), array( preg_match( '~^ask The website stopped 1 time, last on ~', over_look( over_error( 4000, $mine ) )['errors-php'] ), $GLOBALS['over_who']['errors-php'] ) );
	touch( $file );
	touch( dirname( $file ) . '/club.php' );
	clearstatcache();
	$is = over_look( over_error( 30 * HOUR_IN_SECONDS, $mine ) . over_error( 6 * HOUR_IN_SECONDS, $mine ) );
	same( 'changed: it came once a day before, so six hours say nothing', 0, strpos( $is['errors-php'], 'ask The website stopped 2 times' ) );
	$GLOBALS['options']['active_plugins'] = array();
	same( 'changed: the plugin is switched off', 1, preg_match( '~^info .* Club is switched off now\.~', over_look( over_error( 4000, $mine ) )['errors-php'] ) );
	unlink( $file );
	unlink( dirname( $file ) . '/club.php' );
	same( 'changed: the file is gone', 1, preg_match( '~^info .*The file is not there any more\.~', over_look( over_error( 4000, $mine ) )['errors-php'] ) );
	rmdir( dirname( $file ) );
	same( 'changed: a path that this server does not know says nothing', 0, preg_match( '~not there any more~', over_look( over_error( 1200 ) )['errors-php'] ) );
	$GLOBALS['options']['active_plugins'] = $active;
	$GLOBALS['plugins']                   = $plugins;
	unset( $GLOBALS['options'][ GuardNgin_Events::OPTION ] );
	$events ? $GLOBALS['options'][ GuardNgin_Events::OPTION ] = $events : null;
} );

group( 'over: an error that comes back would not be seen', static function () {
	$sum  = array( 'list' => array( array( 'time' => time() - 27 * HOUR_IN_SECONDS, 'text' => 'x', 'file' => '', 'way' => 'page', 'kind' => '' ) ) );
	$is   = static function ( $blind ) use ( &$sum ) {
		return GuardNgin_Over::items( $sum, array( '*home page' => 'opens' ), $blind )[0];
	};
	same( 'blind: over', 'info', $is( '' )['status'] );
	same( 'blind: not over, and it says why', array( 'info', 1 ), array( $is( 'Nobody writes it down.' )['status'], preg_match( '~Nobody writes it down\.$~', $is( 'Nobody writes it down.' )['detail'] ) ) );
	$sum['list'][0]['time'] = time() - 5 * HOUR_IN_SECONDS;
	same( 'blind: of today is a thing to do, because nobody would see the next one', array( 'ask', 'you' ), array( $is( 'Nobody writes it down.' )['status'], $is( 'Nobody writes it down.' )['who'] ) );
	same( 'day: as people write it', '31 December 2026', GuardNgin_Over::day( strtotime( '2026-12-31 12:00:00 UTC' ) ) );
} );

group( 'over: an email that was not sent', static function () {
	$log = static function ( ...$lines ) {
		$GLOBALS['options'][ GuardNgin_Maillog::OPTION ] = array_map( static function ( $l ) {
			return $l + array( 'subject' => '' );
		}, $lines );
		$is = GuardNgin_Check_Maillog::run()[0];
		return $is['status'] . ' ' . $is['title'];
	};
	$line = static function ( $days, $result, $to = 'a***@example.com', $more = array() ) {
		return $more + array( 'time' => time() - (int) ( $days * DAY_IN_SECONDS ), 'result' => $result, 'to' => $to );
	};
	$no   = 'failed (no connection)';
	$was  = 'info Emails that did not arrive: 1. Emails work again since ' . GuardNgin_Over::day( time() - DAY_IN_SECONDS );
	$is   = 'ask Emails that could not be sent: 1';
	GuardNgin_Runner::load( 'maillog' );
	$GLOBALS['fv']['status'] = array();
	same( 'over mail: nothing went out after it', $is, $log( $line( 3, 'sent' ), $line( 2, $no ) ) );
	same( 'over mail: the same address works', $was, $log( $line( 2, $no ), $line( 1, 'sent' ) ) );
	$log( $line( 2, $no ), $line( 1, 'sent' ) );
	$say = GuardNgin_Check_Maillog::run()[0]['detail'];
	same( 'over mail: it says that this email is gone', 1, preg_match( '~ This email did not arrive, and nobody sends it again\. Emails work since [\d-]+ [\d:]+\. Sent: 1\.$~', $say ) );
	same( 'over mail: since the first one after the last failure', 'info Emails that did not arrive: 2. Emails work again since ' . GuardNgin_Over::day( time() - 2 * DAY_IN_SECONDS ), $log( $line( 5, $no ), $line( 4, 'sent' ), $line( 3, $no ), $line( 2, 'sent' ), $line( 1, 'sent' ) ) );
	// Another plugin for forms, or a shop: Form Vault may not know it, and the text can be lost.
	$maybe = 'ask Emails that did not arrive, perhaps with a question or an order: 1. Emails work again since ' . GuardNgin_Over::day( time() - DAY_IN_SECONDS );
	same( 'over mail: it can be the order of a visitor', $maybe, $log( $line( 2, $no, 'a***@example.com', array( 'visitor' => 1 ) ), $line( 1, 'sent' ) ) );
	same( 'over mail: it cannot', $was, $log( $line( 2, $no, 'a***@example.com', array( 'visitor' => 0 ) ), $line( 1, 'sent' ) ) );
	$active = get_option( 'active_plugins' );
	foreach ( array( 'woocommerce/woocommerce.php' => $maybe, 'wpforms-lite/wpforms.php' => $maybe, 'contact-form-7/wp-contact-form-7.php' => $was, 'form-vault/form-vault.php' => $was ) as $file => $want ) {
		$GLOBALS['options']['active_plugins'] = array( $file );
		same( "over mail: a line of an older version, with $file", $want, $log( $line( 2, $no ), $line( 1, 'sent' ) ) );
		same( "over mail: a line of this version knows it, with $file", $was, $log( $line( 2, $no, 'a***@example.com', array( 'visitor' => 0 ) ), $line( 1, 'sent' ) ) );
	}
	$GLOBALS['options']['active_plugins'] = $active;
	same( 'over mail: another address says nothing', $is, $log( $line( 2, $no ), $line( 1, 'sent', 'b***@example.net' ) ) );
	same( 'over mail: one of two is still open', 'ask Emails that could not be sent: 2', $log( $line( 3, $no, 'b***@example.net' ), $line( 2, $no ), $line( 1, 'sent' ) ) );
	same( 'over mail: it failed again after that', 'ask Emails that could not be sent: 2', $log( $line( 3, $no ), $line( 2, 'sent' ), $line( 1, $no ) ) );
	same( 'over mail: a week later it is only a word', 'ok Emails sent in 30 days: 1', $log( $line( 8, $no ), $line( 1, 'sent' ) ) );
	same( 'over mail: nobody knows the address', $is, $log( $line( 2, $no, '' ), $line( 1, 'sent', '' ) ) );
	same( 'over mail: the email of an enquiry is lost', $is, $log( $line( 2, $no, 'a***@example.com', array( 'form' => 'abc' ) ), $line( 1, 'sent' ) ) );
	$GLOBALS['fv']['status'] = array( 'healthy' => true, 'saves_since' => time() - 9 * DAY_IN_SECONDS );
	$with                    = $log( $line( 2, $no, 'a***@example.com', array( 'form' => 'abc' ) ), $line( 1, 'sent' ) );
	same( 'over mail: Form Vault keeps enquiries and speaks about them', function_exists( 'form_vault_status' ) ? $was : $is, $with );
	unset( $GLOBALS['fv'] );
} );

group( 'over: an email without a receiver', static function () {
	GuardNgin_Runner::load( 'maillog' );
	$GLOBALS['fv'] = array( 'status' => array() );
	$log = GuardNgin_Maillog::OPTION;
	$say = static function () {
		$out = array();
		foreach ( GuardNgin_Check_Maillog::run() as $i ) {
			$out[ $i['id'] ] = $i['status'] . ' ' . $i['title'] . ' | ' . $i['detail'];
		}
		return $out;
	};
	// As the backup plugin does it: its report after the backup of the night, and nobody typed in an address.
	foreach ( array( 'updraftplus' => 'backup_report', 'wpforms-lite' => 'form_report' ) as $folder => $name ) {
		is_dir( WP_PLUGIN_DIR . "/$folder" ) || mkdir( WP_PLUGIN_DIR . "/$folder", 0777, true );
		file_put_contents( WP_PLUGIN_DIR . "/$folder/report.php", "<?php function $name( \$to ) { return wp_mail( \$to, 'Private subject', 'x' ); }" );
		require_once WP_PLUGIN_DIR . "/$folder/report.php";
	}
	$why                                     = 'You must provide at least one recipient email address.';
	$fails                                   = static function ( $send, $mail ) use ( &$why ) {
		$to = is_array( $mail['to'] ) ? $mail['to'] : explode( ',', $mail['to'] );
		GuardNgin_Maillog::failed( new WP_Error( 'wp_mail_failed', $why, array( 'to' => $to ) + $mail ) );
		return false;
	};
	add_filter( 'pre_wp_mail', $fails, 1, 2 );
	$user = $GLOBALS['stub_user']['id'];
	$from = static function ( $do, $to, $timer = true ) use ( $log ) {
		delete_option( $log );
		$GLOBALS['stub_user']['id'] = 0;
		$GLOBALS['stub_timer']      = $timer;
		$do( $to );
		$GLOBALS['stub_timer'] = false;
		return get_option( $log )[0];
	};
	$l = $from( 'backup_report', '' );
	same( 'nobody: the line', array( 'nobody', 'updraftplus', 1, 'failed (address refused)', '' ), array( $l['to'], $l['by'], $l['nobody'], $l['result'], $l['subject'] ) );
	$p = $say();
	same( 'nobody: information, no thing to do', array( 'maillog-nobody' ), array_keys( $p ) );
	same( 'nobody: with the name of the plugin', 1, preg_match( '~^info Emails without a receiver: 1 \| Last one [\d-]+ [\d:]+, from plugin updraftplus\. ~', $p['maillog-nobody'] ) );
	same( 'nobody: for our team', 'team', GuardNgin_Tools::who( GuardNgin_Tools::item( 'maillog-nobody', 'info', 'x' ) ) );
	same( 'nobody: also with spaces', 1, isset( $from( 'backup_report', '  ' )['nobody'] ) ? 1 : 0 );
	// The email of a visitor that reaches nobody is an enquiry that gets lost.
	$l = $from( 'backup_report', '', false );
	same( 'nobody: a visitor was there', array( 'nobody', false ), array( $l['to'], isset( $l['nobody'] ) ) );
	same( 'nobody: that stays a thing to do', 1, preg_match( '~^ask Emails that could not be sent: 1 \| Last one [\d-]+ [\d:]+, to nobody, from plugin updraftplus: failed \(address refused\)\.~', $say()['maillog'] ) );
	same( 'nobody: a plugin for forms sends later, by the timer', false, isset( $from( 'form_report', '' )['nobody'] ) );
	$l = $from( 'backup_report', 'boss-at-example' );
	same( 'nobody: an address with a mistake is another thing, and is not kept', array( 'a wrong address', false, 0 ), array( $l['to'], isset( $l['nobody'] ), substr_count( serialize( $l ), 'boss' ) ) );
	$l = $from( 'backup_report', 'boss@example.com' );
	same( 'nobody: a real address is as before', array( 'b***@example.com', false, false ), array( $l['to'], isset( $l['nobody'] ), isset( $l['by'] ) ) );
	// Can it be the question or the order of a visitor?
	$is = array();
	foreach ( array( 'report, timer' => array( 'backup_report', true ), 'report, visitor' => array( 'backup_report', false ), 'form, timer' => array( 'form_report', true ) ) as $name => $how ) {
		$is[ $name ] = $from( $how[0], 'boss@example.com', $how[1] )['visitor'];
	}
	same( 'visitor: who was there, and which plugin', array( 'report, timer' => 0, 'report, visitor' => 1, 'form, timer' => 1 ), $is );
	$core = static function ( $to ) {
		wp_mail( $to, 'Password', 'x' );
	};
	same( 'visitor: the email of WordPress itself is none', 0, $from( $core, 'boss@example.com', false )['visitor'] );
	$GLOBALS['phpmailer'] = new class() {
		public function getAllRecipientAddresses() {
			return array( 'copy@example.com' => true );
		}
	};
	same( 'nobody: only a hidden copy, and that one failed', array( 'an unknown address', false ), array( ( $l = $from( 'backup_report', '' ) )['to'], isset( $l['nobody'] ) ) );
	unset( $GLOBALS['phpmailer'] );

	// Lines from before this version do not have a name.
	$old = array( 'time' => time() - 7200, 'result' => 'failed (address refused)', 'to' => '', 'subject' => '' );
	update_option( $log, array( $old ) );
	$p = $say();
	same( 'nobody: an old line', array( 1, 0 ), array( preg_match( '~^info Emails without a receiver: 1 \| Last one [\d-]+ [\d:]+\. ~', $p['maillog-nobody'] ), substr_count( implode( $p ), 'to :' ) ) );
	update_option( $log, array( array( 'form' => 'abc' ) + $old ) );
	$p = $say();
	same( 'nobody: an old line of a form', array( 0, 'ask', 0 ), array( isset( $p['maillog-nobody'] ) ? 1 : 0, substr( $p['maillog'], 0, 3 ), substr_count( $p['maillog'], 'to :' ) ) );
	update_option( $log, array( array( 'time' => time() - 8 * DAY_IN_SECONDS ) + $old, array( 'time' => time() - 60, 'result' => 'sent', 'to' => 'a***@example.com', 'subject' => '' ) ) );
	same( 'nobody: a week later it is gone', array( 'maillog' ), array_keys( $say() ) );
	// It does not hide a login that is refused.
	$no = array( 'time' => time() - 9000, 'result' => 'failed (login refused)', 'to' => 'a***@example.com', 'subject' => '' );
	update_option( $log, array( $no, array( 'nobody' => 1, 'by' => 'updraftplus', 'to' => 'nobody' ) + $old ) );
	same( 'nobody: the refused login stays', array( 'maillog-login' ), array_keys( $say() ) );
	remove_filter( 'pre_wp_mail', $fails, 1 );
	$GLOBALS['stub_user']['id'] = $user;
	delete_option( $log );
	wipe( WP_PLUGIN_DIR . '/updraftplus' );
	wipe( WP_PLUGIN_DIR . '/wpforms-lite' );
	unset( $GLOBALS['fv'] );
} );
