<?php
/**
 * No visitor can open .user.ini before GuardNgin raises PHP values with it. Needs the part headers before it, and brings values along.
 *
 * @package GuardNgin
 */

if ( ! function_exists( 'values_site' ) ) {
	require __DIR__ . '/test-values.php';
}

/** What a way of GuardNgin_Ini_Rule looks like in a .htaccess. */
function ini_way( $text ) {
	foreach ( GuardNgin_Ini_Rule::WAYS as $way => $lines ) {
		if ( false !== strpos( (string) $text, "# BEGIN GuardNgin settings files\n" . implode( "\n", $lines ) . "\n# END" ) ) {
			return $way;
		}
	}
	return '';
}

/**
 * A website whose server gives .user.ini out.
 *
 * @param array  $follow Ways that the server follows.
 * @param string $text   Text of .user.ini, empty = there is none.
 * @param array  $set    refuse = a way with which everything says 500. bad = this page has an error with the rule. shut = the server
 *                       refuses the file by itself. kill = PHP stops at the first question with the rule. slow = seconds for an answer.
 *                       says = the code of a file that the rule closes, with a page of somebody else when it is no refusal.
 */
function ini_site( $follow, $text = '', $set = array() ) {
	$_SERVER['SERVER_SOFTWARE'] = 'Apache';
	values_site( array(), $text );
	$GLOBALS['uploads'] = ABSPATH . 'wp-content/uploads-ini'; // After values_site(), which can have its own. A part before this one can have taken that folder away.
	is_dir( $GLOBALS['uploads'] ) || mkdir( $GLOBALS['uploads'], 0777, true );
	$GLOBALS['options'] = array_diff_key( $GLOBALS['options'], array( GuardNgin_Htaccess::TRIED => 1 ) );
	root( ROOT );
	$GLOBALS['ini']    = $set + array( 'follow' => $follow, 'refuse' => '', 'bad' => '', 'shut' => false, 'kill' => false, 'slow' => 0, 'says' => 403, 'leak' => 0, 'asked' => 0, 'ways' => array() );
	$old               = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, ...$more ) use ( $old ) {
		$s    = &$GLOBALS['ini'];
		$path = (string) parse_url( $url, PHP_URL_PATH );
		$way  = ini_way( root() );
		$say  = static function ( $code, $body = '', $headers = array() ) {
			return array( 'code' => $code, 'headers' => $headers, 'body' => $body );
		};
		++$s['asked'];
		$s['ways'][ $way ] = 1;
		$GLOBALS['slept'] += $s['slow'];
		if ( $way && $s['kill'] ) {
			throw new Error( 'killed' );
		}
		if ( preg_match( '~/(guardngin-try-\w+)/(test|closed)\.txt$~', $path, $m ) ) {
			$dir  = $GLOBALS['uploads'] . '/' . $m[1];
			$near = (string) @file_get_contents( "$dir/.htaccess" );
			if ( $s['refuse'] && false !== strpos( $near, implode( "\n", GuardNgin_Ini_Rule::WAYS[ $s['refuse'] ] ) ) ) {
				return $say( 500 );
			}
			return 'closed' === $m[2] ? $say( 403 ) : $say( 200, (string) @file_get_contents( "$dir/test.txt" ), preg_match( '~Header set X-GuardNgin-Try (\w+)~', $near, $w ) ? array( 'Content-Type' => 'text/x-guardngin', 'X-GuardNgin-Try' => $w[1] ) : array() );
		}
		if ( '/.user.ini' === $path ) {
			$file = values_text();
			if ( null === $file ) {
				return $say( 404 );
			}
			if ( $s['shut'] ) {
				return $say( 403 );
			}
			if ( $way && in_array( $way, $s['follow'], true ) ) {
				return $say( $s['says'], 'A page of a cache or a login.' );
			}
			$s['leak'] += false !== strpos( $file, 'GuardNgin values' ) ? 1 : 0;
			return $say( 200, $file );
		}
		return $way && $s['bad'] === $path ? $say( 500 ) : $old( $url, ...$more );
	};
}

/** The repair to the end of its first part, with as many requests as it needs. */
function ini_go() {
	$n = 0;
	do {
		$r = values_go();
	} while ( ! empty( $r['half'] ) && ++$n < 200 );
	return $r + array( 'n' => $n );
}

/** In how many hours is the repair tried again? Six mean the next night. */
function ini_again() {
	$off = GuardNgin_Fixes::off( GuardNgin_Values::FIX );
	return $off && $off['until'] ? (int) round( ( $off['until'] - time() ) / HOUR_IN_SECONDS ) : 0;
}

/** What a visitor gets for .user.ini. */
function ini_code() {
	return $GLOBALS['server']( 'https://www.example.com/.user.ini' )['code'];
}

group( 'ini rule: every other byte stays', static function () {
	$I = 'GuardNgin_Ini_Rule';
	foreach ( array_keys( $I::WAYS ) as $way ) {
		foreach ( array( '', ROOT, 'x', "x\r\ny\r\n", GuardNgin_Logs::with( ROOT, true ) ) as $n => $text ) {
			$new = $I::with( $text, $way );
			same( "$way, $n: there and back", array( $text, true, $new, false ), array( $I::with( $new ), $I::has( $new ), $I::with( $new, $way ), $I::has( $text ) ) );
		}
	}
	$by_hand = str_replace( 'php', 'my', $I::with( ROOT, 'deny' ) );
	same( 'lines that somebody changed are not ours', array( false, $by_hand ), array( $I::has( $by_hand ), $I::with( $by_hand ) ) );
	same( 'only these two names', array( 1, 1, 0, 0, 0 ), array_map( static function ( $f ) {
		return preg_match( '~^(\.user\.ini|php\.ini)$~', $f );
	}, array( '.user.ini', 'php.ini', 'my.ini', 'php.ini.bak', 'xuser.ini' ) ) );
} );

group( 'ini rule: one way after the other', static function () {
	$F = 'GuardNgin_Fixes';
	foreach ( array( 'require', 'deny', 'rewrite' ) as $way ) {
		ini_site( array( $way ) );
		same( "$way: control: a file there opens", 200, array( file_put_contents( raise_ini(), 'x' ), ini_code(), unlink( raise_ini() ) )[1] );
		$r = ini_go();
		same( "$way: closed, and then raised", array( true, $way, VALUES_ALL, 403, 0 ), array( $r['ok'], ini_way( root() ), values_text(), ini_code(), $GLOBALS['ini']['leak'] ) );
		values_later();
		same( "$way: proven, and History says it", array( true, 1 ), array( raise_line()['ok'], substr_count( raise_line()['message'], 'A rule in the file .htaccess closes the file .user.ini for visitors.' ) ) );
		raise_request();
		$log = $F::log();
		$F::undo( end( $log )['key'] );
		same( "$way: Undo: both as before", array( null, ROOT ), array( values_text(), root() ) );
	}
	ini_site( array( 'deny' ), '', array( 'refuse' => 'require' ) );
	ini_go();
	same( 'the server refuses the first one: the next one', array( 'deny', VALUES_ALL, 0 ), array( ini_way( root() ), values_text(), $GLOBALS['ini']['leak'] ) );
	ini_site( array( 'deny' ), RAISE_AIOS );
	root( GuardNgin_Ini_Rule::with( ROOT, 'require' ) );
	ini_go();
	same( 'the way that is there does not work any more: the next one, and only one', array( GuardNgin_Ini_Rule::with( ROOT, 'deny' ), true, 0 ), array( root(), values_there(), $GLOBALS['ini']['leak'] ) );
	$by_hand = str_replace( 'php', 'my', GuardNgin_Ini_Rule::with( ROOT, 'deny' ) );
	ini_site( array( 'deny' ) );
	root( $by_hand );
	$r = ini_go();
	same( 'somebody changed the lines: nothing is written', array( false, $by_hand, null ), array( $r['ok'], root(), values_text() ) );
	ini_site( array(), '', array( 'shut' => true ) );
	ini_go();
	same( 'the server refuses the file by itself: no rule', array( ROOT, VALUES_ALL ), array( root(), values_text() ) );
} );

group( 'ini rule: not proven, so nothing is written', static function () {
	foreach ( array( '', RAISE_AIOS ) as $text ) {
		$was = '' === $text ? null : $text;
		ini_site( array(), $text );
		$r = ini_go();
		same( 'no way works', array( false, $was, ROOT, 0, 1 ), array( $r['ok'], values_text(), root(), $GLOBALS['ini']['leak'], substr_count( $r['message'], 'a visitor could open the file .user.ini, and no rule closes it. Everything is as before.' ) ) );
		ini_site( array( 'require', 'deny', 'rewrite' ), $text, array( 'bad' => '/' ) );
		$r = ini_go();
		same( 'a page has an error with the rule', array( false, $was, ROOT, 0 ), array( $r['ok'], values_text(), root(), $GLOBALS['ini']['leak'] ) );
		ini_site( array( 'require' ), $text );
		$r = ini_go();
		same( 'control: with a way that works', array( true, 'require', true ), array( $r['ok'], ini_way( root() ), values_there() ) );
	}
} );

group( 'ini rule: only a refusal says that the file is closed', static function () {
	foreach ( array( 200, 302, 500, 503, 429 ) as $code ) {
		ini_site( array( 'require', 'deny', 'rewrite' ), RAISE_AIOS, array( 'says' => $code ) );
		$r = ini_go();
		same( "$code: not clear, so everything is as before, and a later night tries it again", array( false, RAISE_AIOS, ROOT, 0, 1, 6 ), array( $r['ok'], values_text(), root(), $GLOBALS['ini']['leak'], substr_count( $r['message'], 'could not be proven' ), ini_again() ) );
	}
	ini_site( array(), RAISE_AIOS );
	ini_go();
	same( 'control: the file still opens with every rule: not before some weeks', 24 * GuardNgin_Values::DAYS, ini_again() );
	foreach ( array( 401, 403, 404 ) as $code ) {
		ini_site( array( 'require' ), RAISE_AIOS, array( 'says' => $code ) );
		same( "control: $code: closed", array( true, 'require', true ), array( ini_go()['ok'], ini_way( root() ), values_there() ) );
	}
} );

group( 'ini rule: after an error on a page no other way is tried', static function () {
	ini_site( array( 'require', 'deny', 'rewrite' ), RAISE_AIOS, array( 'bad' => '/' ) );
	$r = ini_go();
	same( 'one way, taken back, and a later night', array( false, 6, array( '', 'require' ), ROOT, RAISE_AIOS ), array( $r['ok'], ini_again(), array_keys( $GLOBALS['ini']['ways'] ), root(), values_text() ) );
	ini_site( array( 'rewrite' ), RAISE_AIOS );
	$r = ini_go();
	same( 'control: a server that does not follow gets all of them', array( true, array( '', 'require', 'deny', 'rewrite' ) ), array( $r['ok'], array_keys( $GLOBALS['ini']['ways'] ) ) );
} );

group( 'ini rule: the values cannot go, so the rule stays', static function () {
	$S     = 'GuardNgin_Schedule';
	$leave = new ReflectionMethod( $S, 'leave' );
	PHP_VERSION_ID < 80100 && $leave->setAccessible( true );
	foreach ( array( true, false ) as $odd ) {
		ini_site( array( 'require' ), RAISE_AIOS );
		ini_go();
		values_later();
		$rule = root();
		// Somebody wrote between the lines of the values, so GuardNgin does not touch them.
		$odd && file_put_contents( raise_ini(), str_replace( '; END', "auto_prepend_file = x.php\n; END", values_text() ) );
		$text = values_text();
		$leave->invoke( null );
		$news = raise_news( 'left-values' );
		if ( $odd ) {
			same( 'switched off: both stay, and visitors still cannot open the file', array( true, 'require', $text, $rule, 403, 1 ), array( $rule !== ROOT, ini_way( root() ), values_text(), root(), ini_code(), count( $news ) ) );
			same( 'and a person reads about both files', array( true, true ), array( false !== strpos( $news[0]['data']['what'], raise_ini() ), false !== strpos( $news[0]['data']['what'], GuardNgin_Headers::file() ) ) );
		} else {
			same( 'control: when the values go, the rule goes too', array( RAISE_AIOS, ROOT ), array( values_text(), root() ) );
		}
	}
	// The same when GuardNgin is deleted. In a process of its own, because uninstall.php takes everything away.
	foreach ( array( "auto_prepend_file = x.php\n" => '403 values', '' => '200' ) as $more => $want ) {
		$child = sys_get_temp_dir() . '/guardngin-ini-gone-' . getmypid() . '.php';
		file_put_contents(
			$child,
			'<?php $argv = array( "run.php", "where" ); register_shutdown_function( static function () {
				$_SERVER["SERVER_SOFTWARE"] = "Apache";
				$own = "; BEGIN GuardNgin values\n" . ' . var_export( $more, true ) . ' . "upload_max_filesize = 128M\n; END GuardNgin values\n";
				file_put_contents( ABSPATH . ".user.ini", "a = 1\n" . $own );
				file_put_contents( ABSPATH . ".htaccess", GuardNgin_Ini_Rule::with( "# mine\n", "require" ) );
				define( "WP_UNINSTALL_PLUGIN", "x" );
				require GUARDNGIN_DIR . "uninstall.php";
				echo "LEFT:", GuardNgin_Ini_Rule::has( file_get_contents( ABSPATH . ".htaccess" ) ) ? "403" : "200", false !== strpos( file_get_contents( ABSPATH . ".user.ini" ), "GuardNgin values" ) ? " values" : "";
			} ); require ' . var_export( __DIR__ . '/run.php', true ) . ';'
		);
		$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $child ) . ' 2>&1' );
		unlink( $child );
		same( 'deleted: ' . ( '' === $more ? 'control: both go' : 'both stay' ), 'LEFT:' . $want, substr( $out, (int) strrpos( $out, 'LEFT:' ) ) );
	}
} );

group( 'ini rule: a slow website needs more than one request', static function () {
	foreach ( array( 3, 7 ) as $slow ) {
		foreach ( array( 'require', 'deny', 'rewrite' ) as $way ) {
			ini_site( array( $way ), RAISE_AIOS, array( 'slow' => $slow ) );
			$r = ini_go();
			same( "$way, $slow s: closed, and then raised", array( true, 7 === $slow || 'require' !== $way, $way, true, 0, false ), array( $r['ok'], $r['n'] > 0, ini_way( root() ), values_there(), $GLOBALS['ini']['leak'], GuardNgin_Steps::going() === GuardNgin_Values::FIX ) );
		}
		ini_site( array(), '', array( 'slow' => $slow ) );
		$r = ini_go();
		same( "no way works, $slow s", array( false, true, null, ROOT, 0 ), array( $r['ok'], $r['n'] > 0, values_text(), root(), $GLOBALS['ini']['leak'] ) );
	}
} );

group( 'ini rule: another settings file is there', static function () {
	$F = 'GuardNgin_Fixes';
	ini_site( array( 'require' ), RAISE_AIOS );
	ini_go();
	values_later();
	raise_request();
	$log = $F::log();
	$r   = $F::undo( end( $log )['key'] );
	same( 'Undo does not open it again', array( true, RAISE_AIOS, 'require', 403, 1 ), array( $r['ok'], values_text(), ini_way( root() ), ini_code(), substr_count( $r['message'], 'visitors still cannot open the file .user.ini' ) ) );
	GuardNgin_Ini_Rule::rest();
	same( 'the next round neither', 'require', ini_way( root() ) );
	unlink( raise_ini() );
	file_put_contents( ABSPATH . 'php.ini', "x = 1\n" );
	GuardNgin_Ini_Rule::rest();
	same( 'a php.ini counts too', 'require', ini_way( root() ) );
	file_put_contents( ABSPATH . 'php.ini', "\n" );
	GuardNgin_Ini_Rule::rest();
	same( 'nothing is in any of them: the rule goes', ROOT, root() );
	unlink( ABSPATH . 'php.ini' );
	// GuardNgin is switched off: all its lines go.
	root( GuardNgin_Ini_Rule::with( ROOT, 'deny' ) );
	file_put_contents( raise_ini(), RAISE_AIOS );
	same( 'switched off', array( true, ROOT ), array( GuardNgin_Ini_Rule::leave(), root() ) );
	unlink( raise_ini() );
} );

group( 'ini rule: PHP is killed while the rule is tested', static function () {
	foreach ( array( null, RAISE_AIOS ) as $was ) {
		ini_site( array( 'require' ), (string) $was, array( 'kill' => true ) );
		$keep = null;
		add_filter( 'pre_update_option_guardngin_steps', $see = static function ( $v ) use ( &$keep ) {
			$keep = $v;
			return $v;
		} );
		try {
			GuardNgin_Ini_Rule::ready( GuardNgin_Values::FIX, raise_ini() );
		} catch ( Throwable $e ) {
			unset( $e );
		}
		remove_filter( 'pre_update_option_guardngin_steps', $see );
		$GLOBALS['ini']['kill'] = false;
		// Whoever comes next: everything of this request is gone.
		GuardNgin_Htaccess::end();
		delete_option( 'guardngin_steps' );
		GuardNgin_Ini_Rule::rest();
		same( 'everything is as before', array( $was, ROOT, true, false ), array( values_text(), root(), is_array( $keep ), strpos( json_encode( $keep ), 'aios-bootstrap' ) ) );
		raise_request();
		same( 'and it works the next time', array( true, 'require', 0 ), array( ini_go()['ok'], ini_way( root() ), $GLOBALS['ini']['leak'] ) );
	}
	wipe( $GLOBALS['uploads'] );
	is_file( raise_ini() ) && unlink( raise_ini() );
	unlink( ABSPATH . '.htaccess' );
	$GLOBALS['server'] = null;
} );
