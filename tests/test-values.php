<?php
/**
 * Tests: GuardNgin raises PHP values that are too low with lines in .user.ini, proves it later, and goes back when that does not work.
 *
 * The pretend website reads the real file, as PHP does it, and follows it only after its minutes. That a real PHP does so is proven by hand,
 * see QA-CHECKLIST.md.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'raise' ) as $gn_file ) {
	require_once $gn_file;
}

unset( $GLOBALS['post_server'] ); // The website of the Divi tests answers no longer.

const VALUES_LOW = array( 'post_max_size' => '8M', 'upload_max_filesize' => '2M', 'max_execution_time' => '300', 'max_input_time' => '60', 'max_input_vars' => '1000' );
const VALUES_ALL = "; BEGIN GuardNgin values\npost_max_size = 128M\nupload_max_filesize = 128M\nmax_input_time = 300\nmax_input_vars = 5000\n; END GuardNgin values\n";

/**
 * A website.
 *
 * @param array  $set  has = the values of the server. locked = values that no website can change. deaf = values that do not follow. ini = name of
 *                     the file and seconds, empty = this PHP reads none. open = a visitor can open the file: always, rights = only while the
 *                     web server may read it. bad = a page that has an error with the change. dead = no answer about the values.
 *                     shift = with the change these are lower.
 * @param string $text Text of .user.ini, empty = there is none.
 */
function values_site( $set = array(), $text = '' ) {
	raise_site( array( 'has' => '256M' ), $text );
	$GLOBALS['values'] = $set + array( 'has' => VALUES_LOW, 'locked' => array(), 'deaf' => array(), 'ini' => array( '.user.ini', 300 ), 'open' => '', 'bad' => '', 'dead' => false, 'shift' => array(), 'asked' => 0 );
	$old               = $GLOBALS['ajax'];
	$GLOBALS['ajax']   = static function ( ...$args ) use ( $old ) {
		$s = &$GLOBALS['values'];
		++$s['asked'];
		if ( $s['dead'] ) {
			return new WP_Error( 'x', 'no answer' );
		}
		$r         = $old( ...$args );
		$r['body'] = json_encode( values_now() + json_decode( $r['body'], true ) );
		return $r;
	};
	$pages             = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, ...$more ) use ( $pages ) {
		$s    = $GLOBALS['values'];
		$path = (string) parse_url( $url, PHP_URL_PATH );
		clearstatcache();
		if ( '/.user.ini' === $path ) {
			$on = is_file( raise_ini() ) && ( 'always' === $s['open'] || ( 'rights' === $s['open'] && fileperms( raise_ini() ) & 0004 ) );
			return array( 'code' => 'late' === $s['open'] ? 503 : ( $on ? 200 : 403 ), 'headers' => array(), 'body' => $on ? file_get_contents( raise_ini() ) : 'no' );
		}
		return $s['bad'] === $path && values_there() ? array( 'code' => 500, 'headers' => array(), 'body' => '' ) : $pages( $url, ...$more );
	};
	raise_look( 'php' );
}

/** Are lines of GuardNgin there? */
function values_there() {
	clearstatcache();
	return is_file( raise_ini() ) && false !== strpos( file_get_contents( raise_ini() ), 'GuardNgin values' );
}

/** What the website says now. */
function values_now() {
	$s    = $GLOBALS['values'];
	$file = values_there() || is_file( raise_ini() ) ? (array) @parse_ini_string( file_get_contents( raise_ini() ), false, INI_SCANNER_NORMAL ) : array();
	$is   = $s['has'];
	foreach ( $s['ini'] ? array_intersect_key( $file, $is ) : array() as $k => $v ) {
		if ( ! in_array( $k, array_merge( $s['locked'], $s['deaf'] ), true ) ) {
			$is[ $k ] = $v;
		}
	}
	return ( values_there() ? $s['shift'] : array() ) + $is + array( 'values' => array( 'can' => $s['ini'] ? array_values( array_diff( array_keys( $is ), $s['locked'] ) ) : array(), 'server' => $s['has'], 'ini' => $s['ini'] ) );
}

/** The repair, as a round does it. */
function values_go( $by = 'automatic' ) {
	raise_request();
	return GuardNgin_Fixes::apply( GuardNgin_Values::FIX, $by );
}

/** So many seconds later the timer goes on with the open line. */
function values_later( $seconds = 400 ) {
	$log = GuardNgin_Fixes::log();
	foreach ( $log as $n => $l ) {
		if ( isset( $l['open'], $l['new']['time'] ) ) {
			$log[ $n ]['new']['time'] -= $seconds;
		}
	}
	update_option( GuardNgin_Fixes::LOG, $log );
	clearstatcache();
	is_file( raise_ini() ) && touch( raise_ini(), filemtime( raise_ini() ) - $seconds );
	return raise_later();
}

/** The point: status, who, number of values, details. */
function values_point() {
	$i = array_column( GuardNgin_Runner::results()['php']['items'], null, 'id' );
	$i = isset( $i['php-values'] ) ? GuardNgin_Tools::place( array( 'items' => array( $i['php-values'] ) ) )['items'][0] : null;
	return $i ? array( $i['status'], isset( $i['who'] ) ? $i['who'] : '', (int) preg_replace( '~\D~', '', $i['title'] ), $i['detail'] ) : array( '', '', 0, '' );
}

/** The point, made from what the website says. */
function values_says() {
	$i = GuardNgin_Values::point( values_now() );
	return array( $i['status'], isset( $i['who'] ) ? $i['who'] : '', $i['fix'], $i['detail'] );
}

/** Text of the file, null = there is none. */
function values_text() {
	clearstatcache();
	return is_file( raise_ini() ) ? file_get_contents( raise_ini() ) : null;
}

group( 'values: raised, and proven some minutes later', static function () {
	$F  = 'GuardNgin_Fixes';
	$id = GuardNgin_Values::FIX;
	values_site();
	$is = values_point();
	same( 'raised: the point says that GuardNgin does it', array( 'fix', 'you', 4, 1 ), array( $is[0], $is[1], $is[2], preg_match( '~^post_max_size 8M \(needs 128M\), upload_max_filesize 2M \(needs 128M\), max_input_time 60 \(needs 300\), max_input_vars 1000 \(needs 5000\)\. GuardNgin raises them by itself and tests the website\.$~', $is[3] ) ) );
	$r = values_go();
	same( 'raised: the lines are there, and nothing is said before the proof', array( VALUES_ALL, true, true, 0 ), array( values_text(), $r['ok'], $F::is_open( $id ), count( raise_news( $id ) ) ) );
	same( 'raised: the timer comes after the minutes of PHP and one more', true, abs( $GLOBALS['cron'][ GuardNgin_Schedule::FIX_OPEN ] - time() - 360 ) < 5 );
	$asked = $GLOBALS['values']['asked'];
	raise_later();
	same( 'raised: too early nothing is asked, and it waits on', array( $asked, true, true ), array( $GLOBALS['values']['asked'], $F::is_open( $id ), isset( $GLOBALS['cron'][ GuardNgin_Schedule::FIX_OPEN ] ) ) );
	values_later();
	$line = raise_line();
	$say  = 'These PHP values are higher now: post_max_size 128M (before 8M), upload_max_filesize 128M (before 2M), max_input_time 300 (before 60), max_input_vars 5000 (before 1000).';
	same( 'raised: proven', array( true, $say, false, VALUES_ALL, null ), array( $line['ok'], $line['message'], isset( $line['open'] ), values_text(), $F::off( $id ) ) );
	same( 'raised: one line in History', array( 1, true ), array( count( raise_news( $id ) ), raise_news( $id )[0]['data']['ok'] ) );
	same( 'raised: the point knows it at once', array( 'ok', '', 0, 'Upload 128M.' ), values_point() );
	same( 'raised: a file that was not there before is as open as every new one', 0644, fileperms( raise_ini() ) & 0777 );

	// Somebody deletes the file.
	unlink( raise_ini() );
	raise_request();
	raise_look( 'php' );
	same( 'deleted by somebody: the point is back', 'fix', values_point()[0] );
	values_go();
	values_later();
	same( 'deleted by somebody: done again, without one more line in History', array( VALUES_ALL, 1 ), array( values_text(), count( raise_news( $id ) ) ) );

	// Undo.
	$key = $F::log()[0]['key'];
	raise_request();
	$r = $F::undo( $key );
	same( 'undo: the file goes', array( true, null, false ), array( $r['ok'], values_text(), get_option( GuardNgin_Values::COPY ) ) );
	$is = values_point();
	same( 'undo: a notice, and no work', array( 'info', 'team', 4, 1 ), array( $is[0], $is[1], $is[2], preg_match( '~ Somebody took the higher values back on [\d-]+, so GuardNgin does not raise them again by itself\.~', $is[3] ) ) );
	raise_look( 'php' );
	same( 'undo: the next check says the same', $is, values_point() );
	same( 'undo: a person can do it again', array( true, VALUES_ALL ), array( values_go( 'anna' )['ok'], values_text() ) );
} );

group( 'values: what is high enough stays', static function () {
	$id = GuardNgin_Values::FIX;
	$P  = 'GuardNgin_Check_Php';
	$no = array( 'post_max_size' => '0', 'upload_max_filesize' => '1G', 'max_execution_time' => '0', 'max_input_time' => '-1', 'max_input_vars' => '20000' );
	values_site( array( 'has' => $no ) );
	same( 'enough: no limit, and more than needed', array( 'ok', null ), array( values_point()[0], values_text() ) );
	same( 'enough: a click changes nothing', array( true, null ), array( values_go( 'anna' )['ok'], values_text() ) );
	// Only the low ones.
	values_site( array( 'has' => array( 'upload_max_filesize' => '64M' ) + $no ) );
	values_go();
	same( 'enough: only the low one is written', "; BEGIN GuardNgin values\nupload_max_filesize = 128M\n; END GuardNgin values\n", values_text() );
	values_later();
	same( 'enough: the others are as before', array( 'post_max_size' => '0', 'upload_max_filesize' => '128M', 'max_execution_time' => '0', 'max_input_time' => '-1', 'max_input_vars' => '20000' ), array_intersect_key( array_merge( $no, values_now() ), $no ) );
	// Somebody has written more, and PHP has not read it yet.
	$text = "upload_max_filesize = 512M\npost_max_size = 512M\n";
	values_site( array( 'deaf' => array( 'upload_max_filesize', 'post_max_size' ) ), $text );
	values_go();
	same( 'enough: a higher value in the file of somebody else is not written down', array( 0, 0, 1 ), array( preg_match( '~upload_max_filesize = 128M~', values_text() ), preg_match( '~post_max_size = 128M~', values_text() ), preg_match( '~max_input_vars = 5000~', values_text() ) ) );
	values_site( array( 'deaf' => array_keys( VALUES_LOW ) ), $text .= "max_input_time = 900\nmax_input_vars = 9000\n" );
	$r = values_go();
	same( 'enough: all of them: nothing is written', array( false, $text, 1 ), array( $r['ok'], values_text(), preg_match( '~^Higher values are in the file \.user\.ini already, and the server does not follow them\.~', $r['message'] ) ) );
	// The server gives more itself now: then the line could hold it down.
	values_site();
	values_go();
	values_later();
	$GLOBALS['values']['has'] = array( 'upload_max_filesize' => '512M', 'post_max_size' => '512M' ) + VALUES_LOW;
	raise_request();
	$text = values_text();
	GuardNgin_Check_Php::run();
	same( 'enough: the check alone takes no line away', $text, values_text() );
	raise_look( 'php' );
	same( 'enough: the server gives more, so these lines go and the others stay', array( '512M', '300', 'ok' ), array( values_now()['upload_max_filesize'], values_now()['max_input_time'], values_point()[0] ) );
	$GLOBALS['values']['has'] = array_fill_keys( array( 'max_execution_time', 'max_input_time' ), '600' ) + array( 'max_input_vars' => '6000' ) + $GLOBALS['values']['has'];
	raise_look( 'php' );
	same( 'enough: the last ones too, and the file with them', null, values_text() );
} );

group( 'values: 0 is no limit, but for the number of fields', static function () {
	$k = 'max_input_vars';
	foreach ( array( '0', '-1' ) as $free ) {
		values_site( array( 'has' => array( $k => '1000' ) + array_fill_keys( array_keys( VALUES_LOW ), $free ) ) );
		same( "free $free: only the fields are too low", array( 'fix', 1, 1 ), array( values_point()[0], values_point()[2], preg_match( '~^max_input_vars 1000 \(needs 5000\)\. ~', values_point()[3] ) ) );
		values_go();
		same( "free $free: no other line is written", "; BEGIN GuardNgin values\nmax_input_vars = 5000\n; END GuardNgin values\n", values_text() );
		values_later();
		same( "free $free: proven", array( true, 'ok' ), array( raise_line()['ok'], values_point()[0] ) );
	}
	// 0 with the change is not lower than before. A number is lower than 0.
	foreach ( array( 'upload_max_filesize', 'post_max_size', 'max_input_time', 'max_execution_time' ) as $one ) {
		$has = array( $one => '200' . ( 'max' === substr( $one, 0, 3 ) ? '0' : 'M' ), $k => '1000' ) + array_fill_keys( array_keys( VALUES_LOW ), '0' );
		values_site( array( 'has' => $has, 'shift' => array( $one => '0' ) ) );
		values_go();
		values_later();
		same( "free: $one is 0 with it, and that is more", true, raise_line()['ok'] );
		values_site( array( 'has' => array( $one => '0' ) + $has, 'shift' => array( $one => $has[ $one ] ) ) );
		values_go();
		values_later();
		same( "free: $one was 0, and has a limit with it", array( false, 'This value is lower with it: ' . $one . '. Everything is as before.' ), array( raise_line()['ok'], raise_line()['message'] ) );
	}
	// What somebody else has written, and PHP has not read yet.
	values_site( array( 'deaf' => array( 'upload_max_filesize', 'max_input_time' ) ), "upload_max_filesize = 0\nmax_input_time = 0\n" );
	values_go();
	same( 'free: 0 in the file of somebody else is not written down', array( 0, 0, 1 ), array( preg_match( '~upload_max_filesize = 128M~', values_text() ), preg_match( '~max_input_time = 300~', values_text() ), preg_match( '~post_max_size = 128M~', values_text() ) ) );
	values_site( array( 'has' => array( $k => '0' ) + array_fill_keys( array_keys( VALUES_LOW ), '0' ) ) );
	same( 'free: no fields at all is too low', array( 'fix', 1 ), array( values_point()[0], values_point()[2] ) );
} );

group( 'values: how long a page may work is only said', static function () {
	$not  = 'GuardNgin does not raise max_execution_time, because a page that hangs would keep the server busy for longer.';
	$high = array( 'post_max_size' => '128M', 'upload_max_filesize' => '128M', 'max_execution_time' => '30', 'max_input_time' => '300', 'max_input_vars' => '5000' );
	values_site( array( 'has' => $high ) );
	$is = values_says();
	same( 'time: alone: a notice without a button', array( 'info', 'team', '', 0, 1 ), array( $is[0], $is[1], $is[2], strpos( $is[3], 'max_execution_time 30 (needs 300). ' . $not . ' ' ), preg_match( '~ask the hosting company to raise~', $is[3] ) ) );
	same( 'time: alone: a click changes nothing', array( true, null ), array( values_go( 'anna' )['ok'], values_text() ) );
	values_site( array( 'has' => array( 'max_execution_time' => '30' ) + VALUES_LOW ) );
	same( 'time: with others: not one of those that GuardNgin raises', array( 'fix', 4, false, true ), array( values_point()[0], values_point()[2], strpos( values_point()[3], 'max_execution_time 30' ), strpos( values_point()[3], $not ) > 0 ) );
	values_go();
	same( 'time: with others: its line is not written', VALUES_ALL, values_text() );
	values_later();
	$is = values_point();
	same( 'time: with others: they are raised, and it is a notice then', array( true, 'info', 'team', 1, '30' ), array( raise_line()['ok'], $is[0], $is[1], $is[2], values_now()['max_execution_time'] ) );
	raise_look( 'php' );
	same( 'time: the next check has nothing to do', array( 'info', '' ), array( values_says()[0], values_says()[2] ) );
	values_site( array( 'has' => array( 'max_execution_time' => '30' ) + VALUES_LOW, 'locked' => array_keys( VALUES_LOW ) ) );
	same( 'time: all of them kept: each has its reason', array( 'info', 1 ), array( values_says()[0], preg_match( '~ The hosting company keeps post_max_size, upload_max_filesize, max_input_time, max_input_vars, so GuardNgin cannot raise them\. GuardNgin does not raise max_execution_time, ~', values_says()[3] ) ) );
} );

group( 'values: it does not work', static function () {
	$F  = 'GuardNgin_Fixes';
	$id = GuardNgin_Values::FIX;
	$go = static function ( $set, $text = '' ) use ( $F, $id ) {
		values_site( $set, $text );
		values_go();
		values_later();
		$off  = $F::off( $id );
		$line = raise_line();
		$same = '' === $text ? null === values_text() : values_text() === $text;
		return array( $same, $line ? $line['ok'] : null, $line ? $line['message'] : '', $off ? ( $off['until'] ? (int) round( ( $off['until'] - time() ) / HOUR_IN_SECONDS ) : 0 ) : null );
	};
	$back = ' Everything is as before.';
	same( 'no: the server does not follow: again after 30 days', array( true, false, 'The server does not follow the file .user.ini.' . $back, 720 ), $go( array( 'deaf' => array_keys( VALUES_LOW ) ) ) );
	$is = values_point();
	same( 'no: one notice, and no alarm', array( 'info', 'team', 4, 1, 1 ), array( $is[0], $is[1], $is[2], preg_match( '~GuardNgin tried to raise them on [\d-]+: The server does not follow~', $is[3] ), count( raise_news( $id ) ) ) );
	raise_look( 'php' );
	same( 'no: and the next check does not begin again', array( $is, '' ), array( values_point(), array_column( GuardNgin_Runner::results()['php']['items'], 'fix', 'id' )['php-values'] ) );
	same( 'no: a page has an error: never again by itself', array( true, false, 'This page had an error with it: https://www.example.com/.' . $back, 0 ), $go( array( 'bad' => '/' ) ) );
	same( 'no: the login has an error', array( true, false, 'This page had an error with it: https://www.example.com/wp-login.php.' . $back, 0 ), $go( array( 'bad' => '/wp-login.php' ) ) );
	same( 'no: another value got lower', array( true, false, 'This value is lower with it: max_input_time.' . $back, 0 ), $go( array( 'has' => array( 'max_input_time' => '900' ) + VALUES_LOW, 'shift' => array( 'max_input_time' => '20' ) ) ) );
	same( 'no: a visitor can open the file', array( true, false, 'On this server a visitor could open the file .user.ini, and no rule closes it.' . $back, 720 ), $go( array( 'open' => 'always' ) ) );
	same( 'no: nothing stays open', array( false, false ), array( get_option( GuardNgin_Schedule::FIX_OPEN ), get_option( GuardNgin_Values::COPY ) ) );
	same( 'no: a line that PHP cannot read', array( true, false, 'The file .user.ini has a line that PHP cannot read, or it counts only for one folder. So GuardNgin does not add anything to it.' . $back, 720 ), $go( array(), "a = 1\nthis is (broken\n" ) );
	same( 'no: only for one folder', array( true, false, 720 ), array_values( array_diff_key( $go( array(), "a = 1\n[PATH=/home/x]\nb = 2\n" ), array( 2 => 1 ) ) ) );

	// The website says nothing.
	values_site();
	$GLOBALS['values']['dead'] = true;
	$r                         = values_go();
	same( 'no: no answer before: nothing was written', array( false, null ), array( $r['ok'], values_text() ) );
	values_site();
	values_go();
	$GLOBALS['values']['dead'] = true;
	values_later();
	same( 'no: no answer after it: back, and the next night', array( null, false, 1, 'fix' ), array( values_text(), raise_line()['ok'], preg_match( '~^The website did not say which PHP values a page has with it\.~', raise_line()['message'] ), values_point()[0] ) );

	// Nothing is tried where it cannot work.
	foreach ( array( 'locked' => array( 'locked' => array_keys( VALUES_LOW ) ), 'no file is read' => array( 'ini' => array() ) ) as $what => $set ) {
		values_site( $set );
		$is = values_point();
		same( "never, $what: a notice", array( 'info', 'team', 4, 1, 1 ), array( $is[0], $is[1], $is[2], preg_match( '~ The hosting company keeps these values, so GuardNgin cannot raise them\. The website works with them\.~', $is[3] ), preg_match( '~ask the hosting company to raise them~', $is[3] ) ) );
		same( "never, $what: a click changes nothing", array( false, null ), array( values_go( 'anna' )['ok'], values_text() ) );
	}
} );

group( 'values: the hosting company keeps some of them', static function () {
	$F  = 'GuardNgin_Fixes';
	$id = GuardNgin_Values::FIX;
	values_site( array( 'locked' => array( 'upload_max_filesize' ) ) );
	same( 'some: the point names it', array( 'fix', 1 ), array( values_point()[0], preg_match( '~ The hosting company keeps upload_max_filesize\.$~', values_point()[3] ) ) );
	values_go();
	same( 'some: it is not written', 0, preg_match( '~upload_max_filesize~', values_text() ) );
	values_later();
	$is = values_point();
	same( 'some: then only that one is a notice', array( true, 'info', 'team', 1, 1 ), array( raise_line()['ok'], $is[0], $is[1], $is[2], preg_match( '~^upload_max_filesize 2M \(needs 128M\)\. The hosting company keeps this value, so GuardNgin cannot raise it\.~', $is[3] ) ) );

	// Nobody says that it is locked, and it does not follow.
	values_site( array( 'deaf' => array( 'max_input_vars' ) ) );
	values_go();
	values_later();
	same( 'some, without effect: its line goes, the others stay', array( true, 0, 1, 1 ), array( raise_line()['ok'], preg_match( '~max_input_vars~', values_text() ), preg_match( '~max_input_time = 300~', values_text() ), preg_match( '~ The hosting company keeps max_input_vars\.$~', raise_line()['message'] ) ) );
	raise_request();
	raise_look( 'php' );
	same( 'some, without effect: the next night does not write it again', array( 'info', 1 ), array( values_point()[0], values_point()[2] ) );
	$copy                           = get_option( GuardNgin_Values::COPY );
	$copy['kept']['max_input_vars'] = time() - 31 * DAY_IN_SECONDS;
	update_option( GuardNgin_Values::COPY, $copy );
	raise_look( 'php' );
	same( 'some, without effect: after 30 days it does', 'fix', values_point()[0] );
	$GLOBALS['values']['deaf'] = array();
	values_go();
	values_later();
	same( 'some, later: in the same lines', array( VALUES_ALL, 'ok' ), array( values_text(), values_point()[0] ) );
	same( 'some, later: Undo takes all of them', null, $F::undo( $F::log()[0]['key'] )['ok'] ? values_text() : 'no' );
	// One more that does not work takes only itself back.
	values_site( array( 'locked' => array( 'max_input_vars' ) ) );
	values_go();
	values_later();
	$text                        = values_text();
	$GLOBALS['values']['locked'] = array();
	$GLOBALS['values']['deaf']   = array( 'max_input_vars' );
	raise_look( 'php' );
	values_go();
	same( 'one more: written with the others', VALUES_ALL, values_text() );
	values_later();
	same( 'one more: it did not work, and the others stay', array( $text, false ), array( values_text(), raise_line()['ok'] ) );
} );

group( 'values: the file of somebody else', static function () {
	$F = 'GuardNgin_Fixes';
	foreach ( array( 'All-In-One Security' => RAISE_AIOS, 'cPanel' => RAISE_HOST, 'no end of the line' => 'memory_limit = 256M', 'Windows' => "a = 1\r\nb = 2\r\n", 'empty' => "\n" ) as $what => $text ) {
		values_site( array(), $text );
		chmod( raise_ini(), 0640 );
		values_go();
		values_later();
		same( "foreign, $what: every line stays, and the lines of GuardNgin are the last ones", array( true, 0, '128M', 0640 ), array( raise_line()['ok'], strpos( values_text(), $text ), values_now()['upload_max_filesize'], fileperms( raise_ini() ) & 0777 ) );
		same( "foreign, $what: Undo makes it exactly as before", array( true, $text, 0640 ), array( $F::undo( $F::log()[0]['key'] )['ok'], values_text(), fileperms( raise_ini() ) & 0777 ) );
	}
	// Somebody writes more in the meantime.
	values_site( array(), RAISE_AIOS );
	values_go();
	values_later();
	file_put_contents( raise_ini(), values_text() . "max_file_uploads = 50\n" );
	$F::undo( $F::log()[0]['key'] );
	same( 'foreign: what was written after it stays', RAISE_AIOS . "max_file_uploads = 50\n", values_text() );
	// Somebody writes between the lines.
	values_site();
	values_go();
	values_later();
	file_put_contents( raise_ini(), $odd = str_replace( '; END', "auto_prepend_file = x.php\n; END", values_text() ) );
	same( 'foreign: between the lines: nothing is touched, and GuardNgin says it', array( false, $odd, array( raise_ini() ) ), array( $F::undo( $F::log()[0]['key'] )['ok'], values_text(), GuardNgin_Values::out() ) );
	// A link.
	values_site();
	$to = ABSPATH . 'real.ini';
	file_put_contents( $to, "a = 1\n" );
	symlink( $to, raise_ini() );
	same( 'foreign: a link stays one', array( false, true, "a = 1\n" ), array( values_go()['ok'], is_link( raise_ini() ), file_get_contents( $to ) ) );
	unlink( raise_ini() );
	unlink( $to );
	// The memory has its lines in the same file.
	values_site( array(), 'x = 1' );
	values_go();
	values_later();
	$GLOBALS['options'][ GuardNgin_Memory::COPY ] = array( 'file' => raise_ini(), 'text' => values_text() );
	file_put_contents( raise_ini(), values_text() . GuardNgin_Memory::LINES );
	GuardNgin_Values::out();
	same( 'memory: its lines stay', "x = 1\n" . GuardNgin_Memory::LINES, values_text() );
	GuardNgin_Memory::out();
	same( 'memory: and go by themselves', "x = 1\n", values_text() );
} );

group( 'values: a visitor must not open the file', static function () {
	$F = 'GuardNgin_Fixes';
	values_site( array( 'open' => 'rights' ) );
	values_go();
	same( 'open: only PHP may read it then', array( 0600, true ), array( fileperms( raise_ini() ) & 0777, values_there() ) );
	values_later();
	same( 'open: and it works', array( true, 'ok' ), array( raise_line()['ok'], values_point()[0] ) );
	values_site( array( 'open' => 'rights' ), RAISE_AIOS );
	chmod( raise_ini(), 0644 );
	values_go();
	values_later();
	same( 'open: the file of somebody else too', array( true, 0600 ), array( raise_line()['ok'], fileperms( raise_ini() ) & 0777 ) );
	$F::undo( $F::log()[0]['key'] );
	same( 'open: Undo gives it its rights back', array( RAISE_AIOS, 0644 ), array( values_text(), fileperms( raise_ini() ) & 0777 ) );
	// No clear answer: nothing is written.
	values_site( array( 'open' => 'late' ) );
	$r = values_go();
	same( 'open: nobody knows it: nothing is written, and the next night', array( false, null, false, 1 ), array( $r['ok'], values_text(), $F::is_open( GuardNgin_Values::FIX ), preg_match( '~^The website gave no clear answer to its own server\. Everything is as before\.~', $r['message'] ) ) );
	// The answer is missing only after the lines were written: it asks again, and not for ever.
	values_site();
	values_go();
	$log = $F::log();
	unset( $log[ count( $log ) - 1 ]['new']['shut'] );
	update_option( $F::LOG, $log );
	$GLOBALS['values']['open'] = 'late';
	for ( $n = 0; $n < 20 && $F::is_open( GuardNgin_Values::FIX ); $n++ ) {
		raise_later();
	}
	same( 'open: nobody knows it after that: back', array( true, false, null ), array( $n > 0 && $n < 12, raise_line()['ok'], values_text() ) );
} );

group( 'values: PHP is killed', static function () {
	$F  = 'GuardNgin_Fixes';
	$id = GuardNgin_Values::FIX;
	// At each question after the change, in the first request and in the later one.
	foreach ( array( 1, 2, 3, 4 ) as $at ) {
		values_site( array(), RAISE_AIOS );
		$left  = $at;
		$state = null;
		$were  = array( $GLOBALS['ajax'], $GLOBALS['server'] );
		foreach ( array( 'ajax', 'server' ) as $n => $name ) {
			$GLOBALS[ $name ] = static function ( ...$args ) use ( $were, $n, &$left, &$state ) {
				if ( null === $state && values_there() && 0 === --$left ) {
					$state = array( $GLOBALS['options'], $GLOBALS['cron'] );
				}
				if ( null !== $state ) {
					throw new Error( 'killed' );
				}
				return $were[ $n ]( ...$args );
			};
		}
		try {
			values_go();
			null === $state && values_later();
		} catch ( Error $e ) {
			$GLOBALS['killed'] = $e->getMessage();
		}
		list( $GLOBALS['ajax'], $GLOBALS['server'] ) = $were;
		same( "killed $at: PHP was really killed, and the lines are there", array( true, true ), array( null !== $state, values_there() ) );
		list( $GLOBALS['options'], $GLOBALS['cron'] ) = $state;
		raise_request();
		same( "killed $at: the line is open, and the point says so", array( true, 'info' ), array( $F::is_open( $id ), values_point()[0] ) );
		for ( $n = 0; $n < 4 && $F::is_open( $id ); $n++ ) {
			values_later();
		}
		same( "killed $at: a later request ends it", array( true, 'ok', 0, 1 ), array( raise_line()['ok'], values_point()[0], strpos( values_text(), RAISE_AIOS ), count( raise_news( $id ) ) ) );
	}
	// Right before the change.
	values_site( array(), RAISE_AIOS );
	values_go();
	file_put_contents( raise_ini(), RAISE_AIOS );
	values_later();
	same( 'killed before it was written: everything is as before, and the next night does it', array( false, RAISE_AIOS, 1 ), array( raise_line()['ok'], values_text(), preg_match( '~^(?:PHP stopped during this fix, so GuardNgin tested it again later\. )?The change was gone before its test\. Everything is as before\.$~', raise_line()['message'] ) ) );
	// Every test stops.
	values_site( array(), RAISE_AIOS );
	values_go();
	$log            = $F::log();
	$n              = count( $log ) - 1;
	$log[ $n ]      = array( 'open' => GuardNgin_Fixes::TRIES ) + $log[ $n ];
	update_option( $F::LOG, $log );
	values_later();
	same( 'killed every time: it is taken back', array( false, RAISE_AIOS ), array( raise_line()['ok'], values_text() ) );
} );

group( 'values: network, leaving, and the real numbers', static function () {
	$V = 'GuardNgin_Values';
	values_site();
	$GLOBALS['stub_multisite'] = true;
	$GLOBALS['main_site']      = false;
	same( 'network: another website leaves it to the main one', array( 'info', 'team', false, null ), array( values_says()[0], values_says()[1], values_go( 'anna' )['ok'], values_text() ) );
	$GLOBALS['main_site'] = true;
	same( 'network: the main one does it', array( true, true ), array( values_go()['ok'], values_there() ) );
	$GLOBALS['stub_multisite'] = false;
	same( 'leaving: the lines and the copy go', array( array(), null, false ), array( $V::out(), values_text(), get_option( $V::COPY ) ) );
	values_site( array(), RAISE_AIOS );
	same( 'leaving: without lines nothing is touched', array( array(), RAISE_AIOS ), array( $V::out(), values_text() ) );
	// What stands in the file and has no effect is no answer.
	file_put_contents( raise_ini(), "max_input_vars = 9999\nupload_max_filesize = 999M\n" );
	$v = GuardNgin_Check_Php::values();
	same( 'real: what PHP has, and not what the file says', array( ini_get( 'max_input_vars' ), ini_get( 'upload_max_filesize' ) ), array( $v['max_input_vars'], $v['upload_max_filesize'] ) );
	same( 'real: this PHP reads no file', array( array(), array() ), array( $V::here()['ini'], $V::here()['can'] ) );
	unlink( raise_ini() );
	same( 'dark: nobody can ask for one of them', null, $V::point( array( 'post_max_size' => null ) + array( 'upload_max_filesize' => '128M', 'max_execution_time' => '300', 'max_input_time' => '300', 'max_input_vars' => '5000' ) ) );
} );
