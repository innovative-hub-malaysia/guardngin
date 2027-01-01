<?php
/**
 * Tests of the memory that visitors really have, and of a round that stands still without a word.
 *
 * @package GuardNgin
 */

/**
 * memory_limit as the check sees it, in a PHP of its own that loads the real guardngin.php.
 *
 * @param array  $set    Settings of this PHP.
 * @param string $before What a plugin does that is loaded before GuardNgin.
 * @param string $after  What WordPress does after all plugins are loaded.
 * @param string $own    Text of .user.ini in the public folder.
 * @param string $see    What is asked.
 * @return mixed
 */
function memory_seen( $set, $before = '', $after = '', $own = '', $see = 'guardngin_load_checks(); GuardNgin_Runner::load( "php" ); $is = GuardNgin_Check_Php::values()["memory_limit"];' ) {
	$dir = sys_get_temp_dir() . '/guardngin-memory-' . getmypid();
	mkdir( "$dir/site/wp-content/uploads", 0777, true );
	$own && file_put_contents( "$dir/site/.user.ini", $own );
	file_put_contents( "$dir/stubs.php", str_replace( 'function guardngin_load_checks() {}', '', file_get_contents( __DIR__ . '/stubs.php' ) ) );
	$names = array( 'ABSPATH' => "$dir/site/", 'WP_CONTENT_DIR' => "$dir/site/wp-content", 'WP_PLUGIN_DIR' => "$dir/site/wp-content/plugins", 'WPMU_PLUGIN_DIR' => "$dir/site/wp-content/mu-plugins", 'WPINC' => 'wp-includes', 'KB_IN_BYTES' => 1024, 'MB_IN_BYTES' => 1048576, 'GB_IN_BYTES' => 1073741824, 'MINUTE_IN_SECONDS' => 60, 'HOUR_IN_SECONDS' => 3600, 'DAY_IN_SECONDS' => 86400, 'WEEK_IN_SECONDS' => 604800 );
	file_put_contents(
		"$dir/child.php",
		'<?php foreach ( ' . var_export( $names, true ) . ' as $k => $v ) { define( $k, $v ); }
		ini_set( "log_errors", "0" );
		function plugin_dir_path( $f ) { return dirname( $f ) . "/"; }
		function plugin_dir_url( $f ) { return "https://www.example.com/wp-content/plugins/guardngin/"; }
		function plugin_basename( $f ) { return "guardngin/guardngin.php"; }
		function register_activation_hook() {}
		function register_deactivation_hook() {}
		require __DIR__ . "/stubs.php";
		' . $before . '
		require ' . var_export( GUARDNGIN_DIR . 'guardngin.php', true ) . ';
		' . $after . '
		' . $see . '
		echo "SEEN:" . json_encode( $is ) . "\n";'
	);
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . implode( ' ', array_map( static function ( $one ) {
		return '-d ' . escapeshellarg( $one );
	}, $set ) ) . ' ' . escapeshellarg( "$dir/child.php" ) . ' 2>&1' );
	wipe( $dir );
	return preg_match( '~^SEEN:(.*)~m', $out, $m ) ? json_decode( $m[1], true ) : substr( $out, -300 );
}

/**
 * A line of PHP about memory that was full.
 *
 * @param int    $ago  Seconds ago.
 * @param int    $mb   What the request had.
 * @param string $file File that stopped.
 * @return string
 */
function memory_line( $ago, $mb = 128, $file = 'wp-content/plugins/club/a.php' ) {
	return '[' . gmdate( 'd-M-Y H:i:s', time() - $ago ) . ' UTC] PHP Fatal error:  Allowed memory size of ' . $mb * MB_IN_BYTES . ' bytes exhausted (tried to allocate 20480 bytes) in ' . ABSPATH . "$file on line 12\n";
}

/**
 * Status, title and group of the point.
 *
 * @param array $items From GuardNgin_Check_Php::room().
 * @return array
 */
function memory_says( $items ) {
	if ( ! $items ) {
		return array();
	}
	$html = gn_board( $items[0] );
	$in   = '';
	foreach ( array( 'Needs you now', 'To do', 'note', 'idea' ) as $group ) {
		$in .= gn_titles( $html, $group ) ? $group : '';
	}
	return array( count( $items ), $items[0]['id'], $items[0]['status'], $items[0]['title'], $in );
}

group( 'memory: what a visitor has', static function () {
	if ( ! function_exists( 'shell_exec' ) ) {
		return;
	}
	$raise = 'ini_set( "memory_limit", "256M" );';
	same( 'memory: the timer and wp-admin have 256M, and it says what visitors have', '128M', memory_seen( array( 'memory_limit=128M' ), '', $raise ) );
	same( 'memory: wp-config.php has raised it for everybody before the plugins', '192M', memory_seen( array( 'memory_limit=128M' ), 'ini_set( "memory_limit", "192M" );', $raise ) );
	same( 'memory: the hosting company allows no change: 256M in .user.ini, and nobody has it', '128M', memory_seen( array( 'memory_limit=128M' ), '', '', "memory_limit = 256M\n" ) );
	same( 'memory: no limit', '-1', memory_seen( array( 'memory_limit=-1' ) ) );
} );

group( 'memory: the point', static function () {
	$P    = 'GuardNgin_Check_Php';
	$none = array( 'n' => 0, 'last' => 0, 'size' => 0 );
	$last = time() - HOUR_IN_SECONDS;
	$full = array( 'n' => 14, 'last' => $last, 'size' => 128 * MB_IN_BYTES );
	$one  = array( 1, 'php-memory' );
	same( 'memory: enough', array_merge( $one, array( 'ok', 'PHP memory', '' ) ), memory_says( $P::room( '256M', $none ) ) );
	same( 'memory: no limit, and as a number', array( 'ok', 'There is no limit now.', 'ok', 'Now it has 256 MB.' ), array( $P::room( '-1', $none )[0]['status'], $P::room( '-1', $none )[0]['detail'], $P::room( '268435456', $none )[0]['status'], $P::room( '268435456', $none )[0]['detail'] ) );
	same( 'memory: too low is to do', array_merge( $one, array( 'ask', 'PHP memory is too low: 128 MB', 'To do' ) ), memory_says( $P::room( '128M', $none ) ) );
	same( 'memory: too low, and it was full, is urgent', array_merge( $one, array( 'ask', 'PHP memory was full, and it is too low: 128 MB', 'Needs you now' ) ), memory_says( $P::room( '128M', $full ) ) );
	same( 'memory: urgent for History and the report too', array( false, true ), array( GuardNgin_Runner::urgent( $P::room( '128M', $none )[0] ), GuardNgin_Runner::urgent( $P::room( '128M', $full )[0] ) ) );
	// Nobody can ask for the value. Then only the line in the log is known, and only for a day.
	$day = static function ( $ago ) use ( $full ) {
		return array( 'last' => time() - $ago ) + $full;
	};
	foreach ( array( 'hidden' => null, 'empty' => '', 'zero' => '0' ) as $what => $no ) {
		same( "memory: $what, and the log says nothing", array(), $P::room( $no, $none ) );
		same( "memory: $what, and the log knows it", array_merge( $one, array( 'ask', 'PHP stopped because its memory was full at 128 MB', 'To do' ) ), memory_says( $P::room( $no, $full ) ) );
		same( "memory: $what, and not urgent for History and the report either", array( false, false ), array( GuardNgin_Runner::urgent( $P::room( $no, $full )[0] ), isset( $P::room( $no, $full )[0]['now'] ) ) );
		same( "memory: $what, and nothing for a day: quiet by itself", array( 1, 0 ), array( count( $P::room( $no, $day( DAY_IN_SECONDS - 60 ) ) ), count( $P::room( $no, $day( DAY_IN_SECONDS + 60 ) ) ) ) );
		same( "memory: $what, and nobody says what a page has", array( 1, 0 ), array( preg_match( '~^In the last 7 days that happened 14 times, last on ' . wp_date( 'Y-m-d H:i', $last ) . '\. GuardNgin cannot see how much memory a page has now\. ~', $P::room( $no, $full )[0]['detail'] ), preg_match( '~visitor|has 128|too low~', $P::room( $no, $full )[0]['title'] . $P::room( $no, $full )[0]['detail'] ) ) );
	}
	$say = $P::room( '128M', $full )[0]['detail'];
	same( 'memory: has, needs, how often, when, and whom to ask', 1, preg_match( '~^A page for visitors has 128 MB, and the website needs 256 MB\. In the last 7 days the memory was full 14 times, last on ' . wp_date( 'Y-m-d H:i', $last ) . '\. .*Ask the hosting company to raise memory_limit to 256M~', $say ) );
	same( 'memory: once is one time', 1, preg_match( '~ was full 1 time, ~', $P::room( '128M', array( 'n' => 1 ) + $full )[0]['detail'] ) );
	// Where the hosting company allows no change, wp-admin and the timer have no more than visitors. So no sentence says that they have.
	same( 'memory: it does not say that somebody else has more', 0, preg_match( '~wp-admin|timer|has more|256M (?:here|now)~', $say . $P::room( '128M', $none )[0]['detail'] ) );
	// A person ignores "too low". The first error shows it again, and so does even less memory.
	same( 'memory: too low has a sum of its size', array( true, false ), array( $P::room( '128M', $none )[0]['sum'] === $P::room( '134217728', $none )[0]['sum'], $P::room( '128M', $none )[0]['sum'] === $P::room( '64M', $none )[0]['sum'] ) );
	// The hosting company has raised it.
	same( 'memory: raised since: a quiet line, and not "fine"', array_merge( $one, array( 'info', 'PHP memory was full at 128 MB, and there is more now', '' ) ), memory_says( $P::room( '256M', $full, $last + 600 ) ) );
	same( 'memory: raised, and this is the first look', 'info', $P::room( '256M', $full )[0]['status'] );
	same( 'memory: PHP reads .user.ini some minutes later', array( 'info', 'ask' ), array( $P::room( '256M', $full, $last - 500 )[0]['status'], $P::room( '256M', $full, $last - 700 )[0]['status'] ) );
	// This request has enough, and a newer line has less: a page, or a command on the server. Nobody knows which one.
	$less = $P::room( '256M', $full, $last - DAY_IN_SECONDS );
	same( 'memory: some requests had less: to do, and never urgent', array_merge( $one, array( 'ask', 'Some requests had too little PHP memory: 128 MB', 'To do' ) ), memory_says( $less ) );
	same( 'memory: not urgent for History and the report either', array( false, false ), array( GuardNgin_Runner::urgent( $less[0] ), isset( $less[0]['now'] ) ) );
	same( 'memory: what it knows, and no guess', array( 1, 0 ), array( preg_match( '~that happened 14 times, last on .* GuardNgin itself has 256 MB, and it cannot see which requests have less: it can be a page, or a command on the server~', $less[0]['detail'] ), preg_match( '~visitor|plugin|too low~', $less[0]['title'] . $less[0]['detail'] ) ) );
	same( 'memory: no limit here, and some had less', 1, preg_match( '~GuardNgin itself has no limit, and~', $P::room( '-1', $full, $last - DAY_IN_SECONDS )[0]['detail'] ) );
	same( 'memory: the day since which it is fine stays', array( $last - DAY_IN_SECONDS, $last - DAY_IN_SECONDS, false, true ), array( $less[0]['fine'], $P::room( '256M', $none, $last - DAY_IN_SECONDS )[0]['fine'], isset( $P::room( '128M', $full, 5 )[0]['fine'] ), abs( $P::room( '256M', $none )[0]['fine'] - time() ) < 5 ) );
	// The line can be of a request that had even less. What a page has stands in the value, not in the log.
	$other = $P::room( '128M', array( 'size' => 64 * MB_IN_BYTES ) + $full )[0];
	same( 'memory: too low, and the log has another size', array( 'PHP memory was full, and it is too low: 128 MB', 1, 0 ), array( $other['title'], preg_match( '~^A page for visitors has 128 MB,~', $other['detail'] ), substr_count( $other['detail'], '64' ) ) );
	same( 'memory: not in the list of the other values', array( 'php-values', 'ok' ), array_values( array_intersect_key( array_column( $P::judge( array( 'version' => '8.3.1', 'memory_limit' => '64M', 'post_max_size' => '128M', 'upload_max_filesize' => '128M', 'max_execution_time' => '300', 'max_input_time' => '300', 'max_input_vars' => '5000', 'display_errors' => '0', 'log_errors' => '1', 'zlib.output_compression' => '', 'modules' => array( 'imagick', 'opcache', 'igbinary', 'sodium' ), 'prepend' => '' ) ), null, 'id' )['php-values'], array( 'id' => 1, 'status' => 1 ) ) ) );
} );

group( 'memory: what the log says', static function () {
	$need = 256 * MB_IN_BYTES;
	$full = static function ( $log ) use ( $need ) {
		file_put_contents( ABSPATH . 'error_log', $log );
		try {
			$is = GuardNgin_Check_Errors::full( $need );
			return array( $is['n'], $is['last'] ? (int) round( ( time() - $is['last'] ) / 100 ) : 0, $is['size'] / MB_IN_BYTES );
		} finally {
			unlink( ABSPATH . 'error_log' );
		}
	};
	$day  = DAY_IN_SECONDS;
	same( 'log: how many, when last, and how much it had', array( 3, 2, 128 ), $full( memory_line( 3 * $day, 64 ) . memory_line( $day ) . memory_line( 200 ) ) );
	same( 'log: the newest one counts, wherever it stands', array( 2, 2, 64 ), $full( memory_line( 200, 64 ) . memory_line( $day ) ) );
	same( 'log: older than 7 days', array( 1, 1, 128 ), $full( memory_line( 8 * $day ) . memory_line( 100 ) ) );
	same( 'log: 256 MB would not help a request that had them', array( 0, 0, 0 ), $full( memory_line( 100, 256 ) . memory_line( 100, 512 ) ) );
	same( 'log: another error', array( 0, 0, 0 ), $full( str_replace( 'Allowed memory size of', 'Uncaught Error: Allowed memory size of', memory_line( 100 ) ) ) );
	same( 'log: another website on the server', array( 0, 0, 0 ), $full( str_replace( ABSPATH . 'wp-content/plugins/club', '/usr/share/tool', memory_line( 100 ) ) ) );
	same( 'log: there is none', array( 'n' => 0, 'last' => 0, 'size' => 0 ), GuardNgin_Check_Errors::full( $need ) );
} );

group( 'memory: the whole check', static function () {
	$was  = isset( $GLOBALS['ajax'] ) ? $GLOBALS['ajax'] : null;
	$has  = '128M';
	$good = array( 'version' => '8.3.1', 'post_max_size' => '128M', 'upload_max_filesize' => '128M', 'max_execution_time' => '300', 'max_input_time' => '300', 'max_input_vars' => '5000', 'display_errors' => '0', 'log_errors' => '1', 'zlib.output_compression' => '', 'modules' => array( 'imagick', 'opcache', 'igbinary', 'sodium' ), 'opcache' => '1', 'prepend' => '', 'off' => array(), 'memory' => array( 'locked' => true ) ); // GuardNgin cannot raise it here. Where it can: test-raise.php.
	$asked = 0;
	$down  = false;
	$GLOBALS['ajax'] = static function () use ( &$has, $good, &$asked, &$down ) {
		++$asked;
		return $down ? new WP_Error( 'x', 'no answer' ) : array( 'code' => 200, 'headers' => array(), 'body' => json_encode( array( 'memory_limit' => $has ) + $good ) );
	};
	// The same check again and again, each time with the result of the one before.
	$look = static function ( $log, $part = 'php' ) {
		file_put_contents( ABSPATH . 'error_log', $log );
		GuardNgin_Job::clear( $part );
		GuardNgin_Job::clock();
		GuardNgin_Runner::slice( $part );
		GuardNgin_Job::clock( null );
		unlink( ABSPATH . 'error_log' );
		$is = array_column( GuardNgin_Runner::results()['php']['items'], null, 'id' );
		$is = isset( $is['php-memory'] ) ? $is['php-memory'] : array( 'status' => 'none' );
		return array( $is['status'], ! empty( $is['now'] ), isset( $is['where'] ) ? $is['where'] : '', isset( $is['who'] ) ? $is['who'] : '' );
	};
	$past = static function () {
		$all = get_option( GuardNgin_Runner::RESULTS );
		foreach ( $all['php']['items'] as $n => $i ) {
			isset( $i['fine'] ) ? $all['php']['items'][ $n ]['fine'] -= DAY_IN_SECONDS : null;
		}
		update_option( GuardNgin_Runner::RESULTS, $all );
	};
	$red  = array( 'ask', true, 'hosting', 'you' );
	$todo = array( 'ask', false, 'hosting', 'you' );
	same( 'check: low', $todo, $look( '' ) );
	same( 'check: low and full', $red, $look( memory_line( 900 ) ) );
	$has = '256M';
	same( 'check: raised', array( 'info', false, '', '' ), $look( memory_line( 900 ) ) );
	same( 'check: and quiet for 7 days', array( 'ok', false, '', '' ), $look( '' ) );
	$past();
	same( 'check: a day later some had less again, and that stays at the next looks', array( $todo, $todo ), array( $look( memory_line( 900 ) ), $look( memory_line( 900 ) ) ) );

	// Every night, without the rest of this part. The website is asked only when it was too low at the last look.
	$R   = 'GuardNgin_Runner';
	$has = '128M';
	$look( '' );
	$asked = 0;
	$rest  = array_diff( array_column( $R::results()['php']['items'], 'id' ), array( 'php-memory' ) );
	$night = array_values( preg_grep( '~^php:~', $R::parts( 'daily' ) ) );
	same( 'night: only this step', array( array( 'php:memory' ), 'weekly' ), array( $night, $R::rhythm( 'php', 'run' ) ) );
	same( 'night: an error of the day is seen', $red, $look( memory_line( 900 ), $night[0] ) );
	same( 'night: it was too low: one question, and the other points stay', array( 1, $rest ), array( $asked, array_values( array_diff( array_column( $R::results()['php']['items'], 'id' ), array( 'php-memory' ) ) ) ) );
	same( 'night: the hourly look does it too', true, in_array( 'memory', GuardNgin_Again::STEPS['php'], true ) );
	$has = '512M';
	same( 'night: somebody has raised it since, and nobody waits a week for that', array( 'info', false, '', '' ), $look( memory_line( 900 ), 'php:memory' ) );
	$asked = 0;
	$look( '', 'php:memory' );
	same( 'night: it was enough: no question', 0, $asked );
	$has = '128M';
	$look( '', 'php:run' );
	same( 'night: a newer answer of the website counts, also of a look without this step, and it is not asked twice', array( $red, 1 ), array( $look( memory_line( 900 ), 'php:memory' ), $asked ) );
	$has = '512M';
	$look( '' );
	$down = true;
	$has  = '128M';
	$look( '' );
	same( 'night: the website gave no answer: the last value stays', array( 'ok', array( 'php-values', 'php-memory' ) ), array( $look( '', 'php:memory' )[0], array_values( array_intersect( array_column( $R::results()['php']['items'], 'id' ), array( 'php-version', 'php-values', 'php-memory' ) ) ) ) );
	$down = false;
	$has  = null;
	$is   = $look( '' )[0];
	$gaps = array_intersect_key( array_column( $R::results()['php']['items'], 'unknown', 'id' ), array( 'php-not-seen-run' => 1, 'php-not-seen-memory' => 1 ) );
	same( 'check: the website hides it now: the old value does not count any more, and the step says that it cannot ask', array( 'none', array( 'php-not-seen-memory' => 'try' ) ), array( $is, $gaps ) );
	same( 'check: hidden: the log alone, and only for a day', array( array( 'ask', false, 'hosting', 'you' ), 'none' ), array( $look( memory_line( 900 ), 'php:memory' ), $look( memory_line( 2 * DAY_IN_SECONDS ), 'php:memory' )[0] ) );
	same( 'check: the note between the two steps is gone', false, get_transient( GuardNgin_Check_Php::TOLD ) );
	$GLOBALS['ajax'] = $was;
} );

group( 'memory: the value in a request of the timer, and a half update', static function () {
	if ( ! function_exists( 'shell_exec' ) ) {
		return;
	}
	$has = '$f = new ReflectionMethod( "GuardNgin_Check_Php", "has" ); PHP_VERSION_ID < 80100 && $f->setAccessible( true ); $is = $f->invoke( null, array( "has" => "64M" ), %s )[0];';
	$see = 'guardngin_load_checks(); GuardNgin_Runner::load( "php" ); ' . $has;
	$up  = 'ini_set( "memory_limit", "256M" );';
	same( 'value: in the timer the one that visitors have, on the command line what the website said', array( '128M', '64M' ), array( memory_seen( array( 'memory_limit=128M' ), '', $up, '', sprintf( $see, 'false' ) ), memory_seen( array( 'memory_limit=128M' ), '', $up, '', sprintf( $see, 'true' ) ) ) );
	// The list of classes in the request of an update is the one of the version before.
	$half = 'class GuardNgin_Check_Errors {} guardngin_load_checks(); GuardNgin_Runner::load( "php" ); $GLOBALS["options"]["guardngin_results"] = %s; $is = array_column( GuardNgin_Check_Php::memory(), "title" );';
	same( 'half an update: no error, and the last result stays', array( array( 'PHP memory is too low: 128 MB' ), array() ), array( memory_seen( array(), '', '', '', sprintf( $half, 'array( "php" => array( "time" => time(), "items" => array( array( "id" => "php-memory", "status" => "ask", "title" => "PHP memory is too low: 128 MB", "detail" => "", "fix" => "" ) ) ) )' ) ), memory_seen( array(), '', '', '', sprintf( $half, 'array()' ) ) ) );
} );

group( 'still: a round that stands still', static function () {
	$S     = 'GuardNgin_Schedule';
	$was   = isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null;
	$kept  = isset( $GLOBALS['cron'] ) ? $GLOBALS['cron'] : null;
	$now   = time();
	$min   = MINUTE_IN_SECONDS;
	$at    = static function ( $ago ) use ( $now ) {
		return wp_date( 'j M, H:i', $now - $ago );
	};
	$say   = static function ( $started, $on = null, $chain = array(), $kind = 'weekly' ) use ( $S, $now ) {
		$GLOBALS['options']['guardngin_round'] = array( 'started' => $now - $started, 'kind' => $kind, 'todo' => array( 'php' ) ) + ( null === $on ? array() : array( 'on' => $now - $on ) );
		$GLOBALS['options'][ $S::CHAIN ]       = $chain;
		return $S::halted();
	};
	same( 'still: 19 minutes are no reason', '', $say( 60 * $min, 19 * $min ) );
	same( 'still: 21 minutes are, and nobody knows why', 'The check has not gone on since ' . $at( 21 * $min ) . '. ', $say( 60 * $min, 21 * $min ) );
	same( 'still: its first part died', 'The check has not gone on since ' . $at( 25 * $min ) . '. ', $say( 25 * $min, 25 * $min ) );
	same( 'still: a round of a person is not one of the timer', '', $say( 60 * $min, 30 * $min, array(), '' ) );
	$since = 'The check has not gone on since ' . $at( 30 * $min ) . '. ';
	same( 'still: an error, with its code', $since . 'The website answered GuardNgin with an error then (500). ', $say( 60 * $min, 30 * $min, array( 'bad' => $now - 30 * $min, 'code' => 500 ) ) );
	same( 'still: no answer', $since . 'The website gave GuardNgin no answer then. ', $say( 60 * $min, 30 * $min, array( 'bad' => $now - 29 * $min, 'code' => 0 ) ) );
	same( 'still: slow', $since . 'The website was slower than usual then. ', $say( 60 * $min, 30 * $min, array( 'bad' => $now - 29 * $min, 'code' => 400 ) ) );
	same( 'still: what was before the last part is not the reason', $since, $say( 60 * $min, 30 * $min, array( 'bad' => $now - 31 * $min, 'code' => 500, 'since' => $now - 90 * $min ) ) );
	// It may wait an hour for another website of the server. Nothing stands still before that is over.
	$wait = static function ( $since, $on = null, $bad = array(), $started = 100 ) use ( $say, $now, $min ) {
		return $say( $started * $min, ( null === $on ? $since + 2 : $on ) * $min, array( 'since' => $now - $since * $min ) + $bad );
	};
	same( 'wait: 25 minutes, 59, and 20 more after the hour', array( '', '', '' ), array( $wait( 25 ), $wait( 59 ), $wait( 79 ) ) );
	same( 'wait: then it stands still, and since its last part', 'The check has not gone on since ' . $at( 83 * $min ) . '. Another website on the same server was at work then. ', $wait( 81 ) );
	same( 'wait: after three hours the same', array( '', true ), array( $wait( 70, 72, array(), 300 ), 0 === strpos( $wait( 81, 83, array(), 300 ), 'The check of ' ) ) );
	same( 'wait: one that was over before the last part', $since, $wait( 90, 30 ) );
	// A change that is being tested does not wait, so a part of it can end in the middle of a wait. The website still waits on purpose.
	same( 'wait: a part in the middle of it, and nothing is said', array( '', '', '' ), array( $wait( 40, 30 ), $wait( 59, 21 ), $wait( 79, 50 ) ) );
	same( 'wait: a part in the middle of it, and then it stands still', 'The check has not gone on since ' . $at( 50 * $min ) . '. Another website on the same server was at work then. ', $wait( 81, 50 ) );
	same( 'wait: an error after it is the reason', 'The check has not gone on since ' . $at( 92 * $min ) . '. The website answered GuardNgin with an error then (500). ', $wait( 90, 92, array( 'bad' => $now - 25 * $min, 'code' => 500 ) ) );
	same( 'wait: an error before it is not', 'The check has not gone on since ' . $at( 92 * $min ) . '. Another website on the same server was at work then. ', $wait( 90, 92, array( 'bad' => $now - 91 * $min, 'code' => 500 ) ) );
	same( 'wait: as long as the timer waits', true, $S::WAIT === HOUR_IN_SECONDS && 1 === substr_count( file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-schedule.php' ), '( $old ? DAY_IN_SECONDS : self::WAIT )' ) );

	// A round that 1.5.2 began: that version did not note the end of a part.
	same( 'old round: nothing at the first look, also after hours', array( '', '' ), array( $say( 25 * $min ), $say( 300 * $min ) ) );
	$seen = get_option( $S::CHAIN )['seen'];
	same( 'old round: the time begins at the first look', true, abs( $seen - $now ) < 5 );
	same( 'old round: the next looks do not begin again', array( '', $now - 19 * $min ), array( $say( 300 * $min, null, array( 'seen' => $now - 19 * $min ) ), get_option( $S::CHAIN )['seen'] ) );
	same( 'old round: 20 minutes later', array( 'The check has not gone on since ' . $at( 21 * $min ) . '. ', 'The check of ' . $at( 300 * $min ) . ' did not finish. The next one does what was left. ' ), array( $say( 60 * $min, null, array( 'seen' => $now - 21 * $min ) ), $say( 300 * $min, null, array( 'seen' => $now - 21 * $min ) ) ) );
	same( 'old round: what was seen of another one does not count', '', $say( 60 * $min, null, array( 'seen' => $now - 90 * $min ) ) );
	same( 'old round: a part of this version has ended', '', $say( 60 * $min, 5 * $min, array( 'seen' => $now - 30 * $min ) ) );
	delete_option( 'guardngin_round' );
	GuardNgin_Runner::begin( 'daily' );
	same( 'new round: it has the time from its start', true, abs( get_option( 'guardngin_round' )['on'] - time() ) < 5 );

	same( 'still: after three hours it is over, and the reason stays', 'The check of ' . $at( 200 * $min ) . ' did not finish. The website answered GuardNgin with an error then (503). The next one does what was left. ', $say( 200 * $min, 100 * $min, array( 'bad' => $now - 100 * $min, 'code' => 503 ) ) );
	same( 'still: a long one that goes on is not over', '', $say( 200 * $min, $min ) );

	if ( function_exists( 'shell_exec' ) ) {
		// "wp guardngin log" asks before the checks are loaded.
		same( 'still: also without the checks', 1, preg_match( '~^The check has not gone on since .* answered GuardNgin with an error then \(500\)\. $~', (string) memory_seen( array(), '', '', '', '$GLOBALS["options"] = array( "guardngin_round" => array( "started" => time() - 2400, "on" => time() - 2400, "kind" => "daily", "todo" => array() ), "guardngin_chain" => array( "bad" => time() - 2000, "code" => 500 ) ); $is = class_exists( "GuardNgin_Lock", false ) ? "loaded already" : GuardNgin_Schedule::halted();' ) ) );
	}

	// On the dashboard, also when the complete check is the one that stands still.
	$line = static function () {
		preg_match( '~<h1[^>]*>.*?</h1><p>(.*?)</p>~s', gn_board(), $m );
		return html_entity_decode( $m[1] );
	};
	$say( 60 * $min, 30 * $min, array( 'bad' => $now - 30 * $min, 'code' => 500 ), 'daily' );
	same( 'still: the dashboard says it', 1, substr_count( $line(), $since . 'The website answered GuardNgin with an error then (500). ' ) );
	$S::ended( 'weekly' );
	$say( 60 * $min, 30 * $min );
	$to = static function () use ( $S ) {
		return $S::to_come( array() );
	};
	same( 'still: it is not "still going on" then', array( 'The complete check is not finished yet.', 'The complete check is still going on.' ), array( $to(), $say( 60 * $min, $min ) . $to() ) );

	// What is written down, and with how many questions.
	$asked             = 0;
	$code              = 500;
	$GLOBALS['server'] = static function () use ( &$asked, &$code ) {
		++$asked;
		return $code ? array( 'code' => $code, 'headers' => array(), 'body' => '' ) : new WP_Error( 'x', 'cURL error 28' );
	};
	$note = static function () use ( $S ) {
		$c = get_option( $S::CHAIN ) + array( 'bad' => 0, 'code' => 0 );
		return array( abs( $c['bad'] - time() ) < 5, $c['code'] );
	};
	delete_option( $S::CHAIN );
	same( 'note: an error, its time and its code, with one question', array( 'down', array( true, 500 ), 1 ), array( $S::feels( true ), $note(), $asked ) );
	$code = 0;
	same( 'note: no answer', array( 'down', array( true, 0 ), 2 ), array( $S::feels( true ), $note(), $asked ) );
	$code = 400;
	delete_option( $S::CHAIN );
	same( 'note: a good answer is no note', array( '', array( false, 0 ), 3 ), array( $S::feels( true ), $note(), $asked ) );
	$GLOBALS['server'] = static function () {
		usleep( 1100000 );
		return array( 'code' => 400, 'headers' => array(), 'body' => '0' );
	};
	update_option( $S::CHAIN, array( 'usual' => 0.05 ) );
	same( 'note: slower than usual', array( 'site', array( true, 400 ) ), array( $S::feels( true ), $note() ) );

	// The parts of a round note their end, in place of the one before.
	$round = static function ( $more ) use ( $now, $min ) {
		$GLOBALS['options'] = array( 'guardngin_round' => $more + array( 'started' => $now - 60 * $min, 'on' => $now - 50 * $min, 'kind' => 'daily', 'used' => 0, 'todo' => array( 'php' ), 'stage' => 'check', 'again' => array(), 'left' => array() ) );
		$seen               = array();
		$GLOBALS['hooks']   = array();
		add_filter( 'pre_update_option_guardngin_round', static function ( $v ) use ( &$seen ) {
			$seen[] = isset( $v['on'] ) && abs( $v['on'] - time() ) < 5;
			return $v;
		} );
		$done             = GuardNgin_Runner::work();
		$GLOBALS['hooks'] = array();
		GuardNgin_Job::clock( null );
		return array( $done, count( $seen ) > 0, array_keys( $seen, false, true ) );
	};
	GuardNgin_Job::clock();
	GuardNgin_Job::more( 1 );
	same( 'note: every part writes the time', array( true, true, array() ), $round( array( 'used' => GuardNgin_Runner::DAILY ) ) );
	GuardNgin_Job::clock( 0.0 );
	same( 'note: a step that is not finished does too', array( array( false, true, array() ), array( 'php' ) ), array( $round( array() ), get_option( 'guardngin_round' )['todo'] ) );
	$GLOBALS['server'] = $was;
	$GLOBALS['cron']   = $kept;
} );
