<?php
/**
 * The two rules in uploads/.htaccess, with a small web server that reads that file as Apache does.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/tools-pictures.php';

// Inside the website: these tests also write in the folders above uploads.
$GLOBALS['uploads'] = ABSPATH . 'wp-content/uploads-rules';
is_dir( WP_CONTENT_DIR ) || mkdir( WP_CONTENT_DIR, 0777, true );

/**
 * The rules that the server follows now. $GLOBALS['slow'] = it reads the file again only after so many seconds.
 *
 * @param string $text The file.
 * @return string
 */
function followed( $text ) {
	$slow = isset( $GLOBALS['slow'] ) ? $GLOBALS['slow'] : null;
	if ( ! $slow ) {
		return $text;
	}
	$now = GuardNgin_Rules::$clock[0]();
	if ( $now >= $slow['read'] + $slow['seconds'] ) {
		$GLOBALS['slow'] = array( 'read' => $now, 'text' => $text ) + $slow;
	}
	return $GLOBALS['slow']['text'];
}

/** From now on the server needs so many seconds for a changed file. */
function slow_server( $seconds ) {
	$GLOBALS['slow'] = array( 'seconds' => $seconds, 'text' => (string) htaccess(), 'read' => GuardNgin_Rules::$clock[0]() );
}

/** The type that the server names. $GLOBALS['types'] = it keeps the first one of each address, as LiteSpeed does. */
function type_of( $name, $type, $text ) {
	if ( ! isset( $GLOBALS['types'] ) ) {
		return $type;
	}
	$GLOBALS['types'] += array( $name => $type );
	return 'image/webp' === $type && strpos( $text, 'Header set Content-Type image/webp env=GNWEBP' ) ? $type : $GLOBALS['types'][ $name ];
}

/**
 * Start the web server.
 *
 * @param string $how follow = reads .htaccess, ignore = does not, error = answers 500 for everything when there is a rule.
 */
function server( $how ) {
	$GLOBALS['server'] = static function ( $url, $args ) use ( $how ) {
		$GLOBALS['hits'] = isset( $GLOBALS['hits'] ) ? $GLOBALS['hits'] + 1 : 1;
		$name            = rawurldecode( preg_replace( '~^.*/wp-content/uploads/|\?.*$~', '', $url ) );
		$file            = $GLOBALS['uploads'] . '/' . $name;
		$text            = followed( is_file( $GLOBALS['uploads'] . '/.htaccess' ) ? file_get_contents( $GLOBALS['uploads'] . '/.htaccess' ) : '' );
		$say             = static function ( $code, $body = '', $type = 'text/html' ) {
			return array( 'code' => $code, 'headers' => array( 'content-type' => $type ) + ( isset( $GLOBALS['front'] ) ? $GLOBALS['front'] : array() ), 'body' => $body );
		};
		if ( isset( $GLOBALS['during'] ) ) {
			$GLOBALS['during']( $text );
		}
		if ( 'silent' === $how || ( 'dead' === $how && $text ) ) {
			return new WP_Error( 'x', 'cURL error 28: timed out' );
		}
		if ( 'error' === $how && $text ) {
			return $say( 500 );
		}
		// lane 155, lane look156. $GLOBALS['no_auth']: "ignore" = <FilesMatch> lines do nothing here, "error" = this server does not allow them in
		// a .htaccess. "late" = they count only for a file that is there, as LiteSpeed does it. "older" = the same, and it knows only
		// "Deny from all". "nothing" = no line in a folder below does anything.
		$auth   = isset( $GLOBALS['no_auth'] ) ? $GLOBALS['no_auth'] : '';
		$levels = array( $text );
		$at     = $GLOBALS['uploads'];
		foreach ( '.' === dirname( $name ) ? array() : explode( '/', dirname( $name ) ) as $part ) {
			$at      .= '/' . $part;
			$levels[] = is_file( "$at/.htaccess" ) ? file_get_contents( "$at/.htaccess" ) : '';
		}
		$close = '~^<FilesMatch "([^"]+)">\r?\n(?:' . ( 'older' === $auth ? '' : '<IfModule mod_authz_core\.c>\r?\nRequire all denied|' ) . 'Order allow,deny\r?\nDeny from all)~m';
		foreach ( $levels as $one ) {
			if ( 'error' === $auth && preg_match( $close, $one ) ) {
				return $say( 500 );
			}
			if ( 'follow' === $how && ! in_array( $auth, array( 'ignore', 'nothing' ), true ) && ( ! in_array( $auth, array( 'late', 'older' ), true ) || is_file( $file ) ) && preg_match( $close, $one, $m ) && preg_match( '~' . $m[1] . '~', basename( $name ) ) ) {
				return $say( 403 );
			}
		}
		// A folder with rewrite rules of its own does not get the ones of the folder above.
		$rules = 0;
		foreach ( $levels as $n => $one ) {
			$rules = preg_match( '~^RewriteEngine~m', $one ) ? $n : $rules;
		}
		if ( 'follow' === $how && ! ( $rules && 'nothing' === $auth ) && preg_match_all( '~^RewriteRule (\S+) - \[F,L,NC\]~m', $levels[ $rules ], $m ) && preg_match( '~' . implode( '|', $m[1] ) . '~i', $name ) ) {
			return $say( 403 );
		}
		if ( 'always' === $how && $text && is_file( "$file.webp" ) ) {
			return $say( 200, file_get_contents( "$file.webp" ), 'image/webp' );
		}
		if ( 'closed' === $how ) {
			return $say( 403 );
		}
		if ( 'follow' === $how && strpos( $text, 'T=image/webp' ) && false !== strpos( $args['headers']['Accept'], 'image/webp' ) && preg_match( '~\.(png|jpe?g)$~i', $name ) && is_file( "$file.webp" ) ) {
			return $say( 200, file_get_contents( "$file.webp" ), type_of( $name, 'image/webp', $text ) );
		}
		return is_file( $file ) ? $say( 200, file_get_contents( $file ), type_of( $name, 'image/jpeg', $text ) ) : $say( 404 );
	};
}

/**
 * One group with an empty uploads folder and one picture.
 *
 * @param string   $name Group.
 * @param callable $run  Tests.
 */
function rules( $name, $run ) {
	wipe( $GLOBALS['uploads'] );
	mkdir( $GLOBALS['uploads'], 0777, true );
	file_put_contents( $GLOBALS['uploads'] . '/a b.jpg', 'the picture' );
	$GLOBALS['postmeta'] = array();
	$GLOBALS['posts']    = array();
	attachment( 5, 'a b.jpg' );
	server( 'follow' );
	group( "rules $name", $run );
	unset( $GLOBALS['server'], $GLOBALS['during'], $GLOBALS['main_site'], $GLOBALS['slow'], $GLOBALS['types'], $GLOBALS['no_auth'] );
	wipe( $GLOBALS['uploads'] );
}

/** The file. @return string|null */
function htaccess( $text = false ) {
	$file = $GLOBALS['uploads'] . '/.htaccess';
	if ( false !== $text ) {
		file_put_contents( $file, $text );
	}
	return is_file( $file ) ? file_get_contents( $file ) : null;
}

/** The point about PHP in uploads: status, fix and place. @return array */
function uploads_point() {
	do {
		$list = GuardNgin_Runner::step( 'files', 'uploads_rule', new GuardNgin_Job() );
	} while ( null === $list );
	$i = GuardNgin_Tools::place( array( 'items' => $list ) )['items'][0];
	return array( $i['status'], $i['fix'], isset( $i['where'] ) ? $i['where'] : '' );
}

// The block that works on a real website, written by hand.
const BY_HAND = <<<'HTACCESS'
# BEGIN GuardNgin
# No PHP file may open in uploads
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule \.(php[0-9]?|phtml|phar)(/|$) - [F,L,NC]
# Send the WebP copy (picture.jpg.webp) when it exists and the browser can read it
RewriteCond %{HTTP_ACCEPT} image/webp
RewriteCond %{REQUEST_FILENAME}.webp -f
RewriteRule \.(png|jpe?g)$ %{REQUEST_URI}.webp [T=image/webp,E=GNWEBP:1,L,NC]
</IfModule>
# The same for folders with rules of their own
<FilesMatch "\.(?i:php[0-9]?|phtml|phar|pht)$">
<IfModule mod_authz_core.c>
Require all denied
</IfModule>
</FilesMatch>
<IfModule mod_headers.c>
<FilesMatch "(?i)\.(png|jpe?g|webp)$">
Header append Vary Accept
</FilesMatch>
Header set Content-Type image/webp env=GNWEBP
Header set Content-Type image/webp env=REDIRECT_GNWEBP
</IfModule>
AddType image/webp .webp
# END GuardNgin

HTACCESS;
same( 'rules the same lines as by hand', BY_HAND, "# BEGIN GuardNgin\n" . implode( "\n", GuardNgin_Rules::lines( array( 'php', 'webp' ) ) ) . "\n# END GuardNgin\n" );

rules( 'php works', static function () {
	$other = "# mine\r\nOptions -Indexes\r\n";
	htaccess( $other );
	same( 'rules php missing', array( 'fix', 'uploads-no-php', '' ), uploads_point() );
	same( 'rules php written', true, GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'] );
	same( 'rules php only this rule, others stay', array( array( 'php' ), true, false ), array( GuardNgin_Rules::here(), 0 === strpos( htaccess(), $other ) && ! preg_match( '~[^\r]\n~', htaccess() ), get_option( GuardNgin_Rules::OPEN ) ) );
	same( 'rules php found', array( 'ok', '', '' ), uploads_point() );
	$key = GuardNgin_Fixes::log()[0]['key'];
	same( 'rules php undo', array( true, $other ), array( GuardNgin_Fixes::undo( $key )['ok'], htaccess() ) );
	same( 'rules php undo once', false, GuardNgin_Fixes::undo( $key )['ok'] );
	same( 'rules php can be set again, by a person', array( 'ask', 'uploads-no-php', '' ), uploads_point() );
} );

/** What a round does with the point as it is now, or as an older version kept it. @return array Parts to check again, rules in the file, tries in History */
function php_round( $items = null ) {
	do {
		$list = null === $items ? GuardNgin_Check_Files::uploads_rule() : $items;
	} while ( null === $list );
	update_option( 'guardngin_results', array( 'files' => array( 'time' => time(), 'items' => $list ) ) );
	$n = count( GuardNgin_Fixes::log() );
	return array( GuardNgin_Fixes::next(), GuardNgin_Rules::here(), count( GuardNgin_Fixes::log() ) - $n );
}

rules( 'php by itself', static function () {
	$other = "# mine\r\nOptions -Indexes\r\n";
	htaccess( $other );
	$kept = GuardNgin_Check_Files::uploads_rule();
	same( 'by itself: the round writes it', array( array( 'files' ), array( 'php' ), 1 ), php_round() );
	same( 'by itself: tested, found, and nothing more to do', array( 'ok', array( null, array( 'php' ), 0 ) ), array( uploads_point()[0], php_round() ) );
	same( 'by itself: Undo', array( true, $other ), array( GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] )['ok'], htaccess() ) );
	GuardNgin_Fixes::apply( 'expired-transients', 'x' );
	GuardNgin_Runner::finish(); // Another night: what was tried before does not count.
	same( 'by itself: after Undo it never comes back alone', array( null, array(), 0 ), php_round() );
	same( 'by itself: not from a result of before the Undo either', array( null, array(), 0 ), php_round( $kept ) );
	same( 'by itself: nor when it is asked for directly', array( false, $other ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'automatic' )['ok'], htaccess() ) );
	$i = GuardNgin_Check_Files::uploads_rule()[0];
	same( 'by itself: the point says why', array( 'ask', 1 ), array( $i['status'], substr_count( $i['detail'], 'Undo' ) ) );
	same( 'by itself: a click brings it back', array( true, array( 'php' ) ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], GuardNgin_Rules::here() ) );
} );

rules( 'php by itself, a server that does not follow', static function () {
	server( 'ignore' );
	same( 'by itself: tried once, nothing stays', array( array( 'files' ), array(), 1, null ), array_merge( php_round(), array( htaccess() ) ) );
	same( 'by itself: then a person, with the reason', array( array( 'ask', '', 'hosting' ), true ), array( uploads_point(), 0 === strpos( GuardNgin_Check_Files::uploads_rule()[0]['detail'], 'GuardNgin tried it' ) ) );
	GuardNgin_Runner::finish();
	same( 'by itself: not tried again every night', array( null, array(), 0 ), php_round() );
} );

rules( 'php by itself, rules above uploads', static function () {
	$above = dirname( $GLOBALS['uploads'] ) . '/.htaccess';
	try {
		file_put_contents( $above, "RewriteEngine On\nRewriteRule \\.jpg$ - [F]\n" );
		$i = GuardNgin_Check_Files::uploads_rule()[0];
		same( 'above: a person is asked, with a question first', array( 'ask', 'uploads-no-php', true ), array( $i['status'], $i['fix'], ! empty( $i['confirm'] ) ) );
		same( 'above: nothing by itself', array( null, array(), 0 ), php_round() );
		same( 'above: nor for a result that version 1.3.2 kept', array( null, array(), 0 ), php_round( array( array( 'status' => 'fix' ) + $i ) ) );
		same( 'above: nor when the rules came after the check', array( false, null ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'automatic' )['ok'], htaccess() ) );
		same( 'above: a click does it', array( true, array( 'php' ) ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], GuardNgin_Rules::here() ) );
	} finally {
		unlink( $above );
	}
} );

rules( 'php by itself, a rule is there', static function () {
	$older = str_replace( array( '(/|$)', '(?i)' ), array( '$', '' ), BY_HAND );
	htaccess( $older );
	same( 'there: an older line by hand stays as it is', array( null, 0, $older ), array( php_round()[0], php_round()[2], htaccess() ) );
	$half = "RewriteRule \\.php$ - [F,L,NC]\n";
	htaccess( $half );
	same( 'there: the half rule of somebody else stays, ours goes beside it', array( array( array( 'files' ), array( 'php' ), 1 ), true, 'ok' ), array( php_round(), false !== strpos( htaccess(), $half ), uploads_point()[0] ) );
	wipe( $GLOBALS['uploads'] );
	mkdir( $GLOBALS['uploads'] );
	mkdir( $GLOBALS['uploads'] . '/shop.php' );
	same( 'there: a folder with a name like a PHP file', array( null, array(), 0 ), php_round() );
} );

foreach ( array( 'ignore' => array( 'ask', '', 'hosting' ), 'error' => array( 'ask', '', 'hosting' ), 'dead' => array( 'fix', 'uploads-no-php', '' ) ) as $how => $after ) {
	rules( "php $how", static function () use ( $how, $after ) {
		server( $how );
		foreach ( array( null, "Options -Indexes\r\n" ) as $was ) {
			if ( null !== $was && 'ignore' !== $how ) {
				continue; // These two answer nothing useful as soon as the file is there.
			}
			null === $was || htaccess( $was );
			same( "rules php $how: does not stay", false, GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'] );
			same( "rules php $how: the old content, byte by byte", $was, htaccess() );
		}
		wipe( $GLOBALS['uploads'] . '/.htaccess' );
		same( "rules php $how: next check", $after, uploads_point() );
		if ( 'hosting' === $after[2] ) {
			$s = get_option( GuardNgin_Rules::STATE );
			$s['php']['time'] -= 91 * DAY_IN_SECONDS;
			update_option( GuardNgin_Rules::STATE, $s );
			same( "rules php $how: tried again after three months", 'fix', uploads_point()[0] );
		}
	} );
}

rules( 'php by hand', static function () {
	htaccess( "Options -Indexes\n" . BY_HAND );
	same( 'rules by hand: both seen, nothing to do', array( array( 'php', 'webp' ), array( 'ok', '', '' ) ), array( GuardNgin_Rules::here(), uploads_point() ) );
	same( 'rules by hand: file left alone', array( true, "Options -Indexes\n" . BY_HAND ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], htaccess() ) );
	same( 'rules by hand: nothing written, so nothing to undo', false, GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] )['ok'] );
	// Only the rule for pictures stands there: it stays.
	htaccess( "# BEGIN GuardNgin\n" . implode( "\n", GuardNgin_Rules::lines( array( 'webp' ) ) ) . "\n# END GuardNgin\n" );
	file_put_contents( $GLOBALS['uploads'] . '/a b.jpg.webp', 'the copy' );
	same( 'rules one is added, the other stays', array( true, array( 'php', 'webp' ) ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], GuardNgin_Rules::here() ) );
	same( 'rules undo keeps the other', array( true, array( 'webp' ) ), array( GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[1]['key'] )['ok'], GuardNgin_Rules::here() ) );
} );

rules( 'php by hand, the older line', static function () {
	$older = str_replace( array( '(/|$)', '(?i)' ), array( '$', '' ), BY_HAND );
	htaccess( $older );
	same( 'rules older: both count', array( 'php', 'webp' ), GuardNgin_Rules::here() );
	$i = GuardNgin_Check_Files::uploads_rule()[0];
	same( 'rules older: a person is asked, with the right line', array( 'ask', '', implode( '', GuardNgin_Rules::PHP ) ), array( $i['status'], $i['fix'], $i['rule'] ) );
	same( 'rules older: never rewritten', array( false, $older ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], htaccess() ) );
	htaccess( "# BEGIN GuardNgin\n" . implode( "\n", array_slice( explode( "\n", $older ), 1, 4 ) ) . "\n</IfModule>\n# END GuardNgin\n" );
	file_put_contents( $GLOBALS['uploads'] . '/a b.jpg.webp', 'the copy' );
	same( 'rules older: the line stays when the other rule comes', array( true, array( 'php', 'webp' ), true ), array( GuardNgin_Fixes::apply( 'webp-rule', 'x' )['ok'], GuardNgin_Rules::here(), GuardNgin_Rules::is_older() ) );
	htaccess( "RewriteRule \\.php$ - [F,L,NC]\n" );
	same( 'rules somebody else stops only half: ours can be added', array( 'fix', 'uploads-no-php', '' ), uploads_point() );
	same( 'rules and then both ways are stopped', array( true, 'ok' ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], uploads_point()[0] ) );
} );

group( 'rules pattern', static function () {
	preg_match( '~^RewriteRule (\S+) ~', GuardNgin_Rules::PHP[0], $m );
	foreach ( array( 'x.php', 'x.php/a', 'x.PHP7/x', 'x.php5', 'x.phtml/a', 'x.phar' ) as $yes ) {
		same( "rules pattern stops $yes", 1, preg_match( "~$m[1]~i", $yes ) );
	}
	foreach ( array( 'my.php-guide.jpg', 'old.php-files/b.jpg', 'php/a.jpg', 'a.phps.jpg' ) as $no ) {
		same( "rules pattern leaves $no", 0, preg_match( "~$m[1]~i", $no ) );
	}
} );

// lane 155
/** The block as it was until 1.5.4: nothing for the folders below. */
function block_before( $rules = array( 'php' ) ) {
	$text = "# BEGIN GuardNgin\n" . implode( "\n", GuardNgin_Rules::lines( $rules ) ) . "\n# END GuardNgin\n";
	return str_replace( "# The same for folders with rules of their own\n" . implode( "\n", GuardNgin_Rules::BELOW ) . "\n", '', $text );
}

/** The whole point, when the server had time to follow the file. */
function below_point() {
	do {
		$list = GuardNgin_Runner::step( 'files', 'uploads_rule', new GuardNgin_Job() );
	} while ( null === $list );
	return $list[0];
}

/** A folder in uploads with a .htaccess of its own. */
function own_rules( $dir, $text ) {
	$dir = $GLOBALS['uploads'] . '/' . $dir;
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	file_put_contents( $dir . '/.htaccess', $text );
}

rules( 'folders below', static function () {
	$F    = 'GuardNgin_Fixes';
	$asks = static function ( $name ) {
		return GuardNgin_Tools::get( wp_get_upload_dir()['baseurl'] . '/' . $name )['code'];
	};
	$up   = $GLOBALS['uploads'];
	own_rules( 'own', "RewriteEngine On\n" );
	own_rules( 'closed', "Require all denied\n" );
	same( 'below: the whole block', BY_HAND, "# BEGIN GuardNgin\n" . implode( "\n", GuardNgin_Rules::lines( array( 'php', 'webp' ) ) ) . "\n# END GuardNgin\n" );
	htaccess( block_before() );
	unlink( "$up/own/.htaccess" );
	$i = below_point();
	same( 'below: no folder has rules of its own, so the title says nothing of one', array( 'fix', 'uploads-no-php', 'The rule that stops PHP in uploads can be stronger', 1, 0 ), array( $i['status'], $i['fix'], $i['title'], substr_count( $i['detail'], 'GuardNgin found no open folder' ), substr_count( $i['detail'], 'could run' ) ) );
	own_rules( 'own', "RewriteEngine On\n" );
	same( 'below: until now a PHP file opened there', array( 403, 404 ), array( $asks( 'x.php' ), $asks( 'own/x.php' ) ) );
	$i = below_point();
	same( 'below: the check says it, and GuardNgin repairs it', array( 'fix', 'uploads-no-php', 'Uploads has a rule that stops PHP, but it does not count in a folder with rules of its own', 1 ), array( $i['status'], $i['fix'], $i['title'], substr_count( $i['detail'], 'such as own.' ) ) );
	same( 'below: the round does it', array( array( 'files' ), array( 'php' ), 1 ), php_round() );
	same( 'below: now it is refused there too', array( 403, 403, 403 ), array( $asks( 'x.php' ), $asks( 'own/x.php' ), $asks( 'own/x.PHT' ) ) );
	$i = below_point();
	same( 'below: and the sentence says what was tested', array( 'ok', 'Tested on the website, and where a folder has rules of its own.' ), array( $i['status'], $i['detail'] ) );
	same( 'below: one time', array( null, array( 'php' ), 0 ), php_round() );
	same( 'below: images still open', 200, $asks( 'a%20b.jpg' ) );

	// The other rule comes and goes: these lines stay.
	htaccess( block_before( array( 'php', 'webp' ) ) );
	same( 'below: together with the rule for images', array( true, BY_HAND ), array( $F::apply( 'uploads-no-php', 'x' )['ok'], htaccess() ) );
	$F::undo( $F::log()[0]['key'] );
	same( 'below: Undo takes the whole rule out', array( array( 'webp' ), false ), array( GuardNgin_Rules::here(), strpos( htaccess(), 'Require' ) ) );
} );

/** What a test has left in uploads. */
function left_over() {
	return count( glob( $GLOBALS['uploads'] . '/guardngin-test-*' ) ) + count( glob( $GLOBALS['uploads'] . '/*/.htaccess.*' ) );
}

/** The whole block with the older words. */
function block_deny( $rules = array( 'php' ) ) {
	return str_replace( implode( "\n", GuardNgin_Rules::BELOW ), implode( "\n", GuardNgin_Rules::DENY ), "# BEGIN GuardNgin\n" . implode( "\n", GuardNgin_Rules::lines( $rules ) ) . "\n# END GuardNgin\n" );
}

// lane look156: the ways, one after the other. Each server here knows less than the one before.
foreach ( array(
	'late'  => array( 'require', "# BEGIN GuardNgin\n" . implode( "\n", GuardNgin_Rules::lines( array( 'php' ) ) ) . "\n# END GuardNgin\n" ),
	'older' => array( 'deny', block_deny() ),
) as $auth => $way ) {
	rules( "the ways: $auth", static function () use ( $auth, $way ) {
		$F                  = 'GuardNgin_Fixes';
		$GLOBALS['no_auth'] = $auth;
		own_rules( 'own', "RewriteEngine On\n" );
		file_put_contents( $GLOBALS['uploads'] . '/own/x.php', 'a program' );
		htaccess( block_before() );
		// What 1.5.5 has written down on such a server, because it asked for a file that is not there.
		update_option( GuardNgin_Rules::STATE, array( 'below' => time() ) );
		$opens = static function () {
			return GuardNgin_Tools::get( wp_get_upload_dir()['baseurl'] . '/own/x.php' )['code'];
		};
		same( "ways $auth: open, and the check says so", array( 200, 'fix', 1 ), array( $opens(), below_point()['status'], substr_count( below_point()['detail'], 'such as own.' ) ) );
		same( "ways $auth: the round closes it", array( array( 'files' ), array( 'php' ), 1 ), php_round() );
		same( "ways $auth: with this way", array( 403, $way[1] ), array( $opens(), htaccess() ) );
		same( "ways $auth: History names it", 1, substr_count( $F::log()[0]['message'], GuardNgin_Below::SAYS[ $way[0] ] ) );
		same( "ways $auth: the file of the folder is as before, and nothing of a test is left", array( "RewriteEngine On\n", 0 ), array( file_get_contents( $GLOBALS['uploads'] . '/own/.htaccess' ), left_over() ) );
		same( "ways $auth: fine, and only one time", array( 'ok', array( null, array( 'php' ), 0 ) ), array( below_point()['status'], php_round() ) );
		same( "ways $auth: Undo", array( true, null ), array( $F::undo( $F::log()[0]['key'] )['ok'], htaccess() ) );
	} );
}

rules( 'the ways: the other rules keep them', static function () {
	$GLOBALS['no_auth'] = 'older';
	htaccess( block_before( array( 'php', 'webp' ) ) );
	same( 'ways: together with the rule for images', array( true, block_deny( array( 'php', 'webp' ) ) ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], htaccess() ) );
	same( 'ways: these lines are ours', array( 'php', 'webp' ), GuardNgin_Rules::here() );
	GuardNgin_Rules::undo( 'webp' );
	same( 'ways: they stay when the rule for images goes', block_deny(), htaccess() );
} );

foreach ( array( 'ignore', 'error' ) as $auth ) {
	rules( "the ways: the folder itself, $auth", static function () use ( $auth ) {
		$F                  = 'GuardNgin_Fixes';
		$GLOBALS['no_auth'] = $auth;
		$up                 = $GLOBALS['uploads'];
		$own                = static function ( $dir = 'own' ) use ( $up ) {
			return file_get_contents( "$up/$dir/.htaccess" );
		};
		$line               = implode( "\n", GuardNgin_Below::OWN ) . "\n";
		same( "folder $auth: a new rule comes without the lines", array( true, block_before() ), array( $F::apply( 'uploads-no-php', 'x' )['ok'], htaccess() ) );
		same( "folder $auth: and that is fine", array( 'ok', array( null, array( 'php' ), 0 ) ), array( uploads_point()[0], php_round() ) );

		own_rules( 'own', "# theirs\r\nRewriteEngine On\r\nRewriteRule ^old - [L]\r\n" );
		own_rules( 'own/deep', "Options -Indexes\n" );
		own_rules( 'off', "RewriteEngine Off\n" );
		own_rules( 'runs', "RewriteEngine On\nAddHandler application/x-httpd-php .txt\n" );
		$was = array( $own(), $own( 'off' ), $own( 'runs' ) );
		same( "folder $auth: the round repairs it", array( array( 'files' ), 1 ), array_values( array_diff_key( php_round(), array( 1 => 0 ) ) ) );
		same( "folder $auth: our line comes first, theirs is as before", array( $line . $was[0], $was[1], $was[2], block_before() ), array( $own(), $own( 'off' ), $own( 'runs' ), htaccess() ) );
		same( "folder $auth: closed, and below it too", array( 403, 403 ), array( GuardNgin_Rules::file_answer( 'own/x.php' )['code'], GuardNgin_Rules::file_answer( 'own/deep/x.php' )['code'] ) );
		$say = $F::log()[ count( $F::log() ) - 1 ]['message'];
		same( "folder $auth: History names the way and the folder", array( 1, 1 ), array( substr_count( $say, GuardNgin_Below::SAYS['own'] ), substr_count( $say, 'too: own.' ) ) );
		$i = below_point();
		same( "folder $auth: the others are for the hosting company", array( 'ask', '', 'Uploads has a rule that stops PHP, but not in folders with rules of their own: 2', 0 ), array( $i['status'], $i['fix'], $i['title'], left_over() ) );
		same( "folder $auth: not again and again", array( null, array( 'php' ), 0 ), php_round() );

		// A plugin writes its file anew: three times it is repaired, then a person has to look.
		$did = 0;
		for ( $n = 0; $n < 4; $n++ ) {
			own_rules( 'own', $was[0] );
			GuardNgin_Runner::finish(); // Another night.
			$did += php_round()[2];
		}
		same( "folder $auth: the same folder three times in all", array( 2, $was[0] ), array( $did, $own() ) );

		GuardNgin_Rules::remember( 'own', null );
		$F::apply( 'uploads-no-php', 'x' );
		same( "folder $auth: a click does it too", $line . $was[0], $own() );
		own_rules( 'own', $own() . "# new\n" );
		GuardNgin_Rules::remember( 'own', null ); // The options of GuardNgin came from an older backup.
		same( "folder $auth: Undo takes only our line", array( true, null, $was[0] . "# new\n" ), array( $F::undo( $F::log()[ count( $F::log() ) - 1 ]['key'] )['ok'], htaccess(), $own() ) );
		GuardNgin_Runner::finish();
		same( "folder $auth: and it does not come back by itself", array( array(), $was[0] . "# new\n" ), array( php_round()[1], $own() ) );
	} );
}

rules( 'the ways: none works', static function () {
	$GLOBALS['no_auth'] = 'nothing';
	htaccess( block_before() );
	own_rules( 'own', "RewriteEngine On\n" );
	same( 'none: tried one time, everything is as before', array( array( 'files' ), array( 'php' ), 1, block_before(), "RewriteEngine On\n", 0 ), array_merge( php_round(), array( htaccess(), file_get_contents( $GLOBALS['uploads'] . '/own/.htaccess' ), left_over() ) ) );
	same( 'none: it did not work, and it says so', array( false, 1 ), array( GuardNgin_Fixes::log()[0]['ok'], substr_count( GuardNgin_Fixes::log()[0]['message'], 'as before' ) ) );
	GuardNgin_Runner::finish();
	$i = below_point();
	same( 'none: still open, so the folder itself was tried too, and then a person is asked', array( true, 'ask', '' ), array( php_round()[2] <= 1, below_point()['status'], below_point()['fix'] ) );
	GuardNgin_Runner::finish();
	same( 'none: not every night', 0, php_round()[2] );
	same( 'none: our line is not in the folder', "RewriteEngine On\n", file_get_contents( $GLOBALS['uploads'] . '/own/.htaccess' ) );
	GuardNgin_Rules::forget( 'php' );
	same( 'none: again when the website itself was broken then', true, GuardNgin_Rules::is_open_below() );
} );

rules( 'the ways: PHP was killed', static function () {
	$up = $GLOBALS['uploads'];
	htaccess( block_before() );
	$GLOBALS['no_auth'] = 'ignore';
	own_rules( 'own', implode( "\n", GuardNgin_Below::OWN ) . "\nRewriteEngine On\n" );
	mkdir( "$up/guardngin-test-abcdefghij12/o/in", 0777, true );
	file_put_contents( "$up/guardngin-test-abcdefghij12/o/in/x.php", '' );
	mkdir( "$up/guardngin-test-ABC" );
	touch( "$up/guardngin-test-abcdefghij12", time() - 200 );
	GuardNgin_Rules::remember( 'trying', array( time(), array( 'own' ) ) );
	GuardNgin_Below::mend();
	same( 'killed: a test that still runs is left alone', 1, substr_count( file_get_contents( "$up/own/.htaccess" ), 'BEGIN' ) );
	GuardNgin_Rules::remember( 'trying', array( time() - 200, array( 'own' ) ) );
	GuardNgin_Check_Files::uploads_rule();
	same( 'killed: a check alone leaves the line there', 1, substr_count( file_get_contents( "$up/own/.htaccess" ), 'BEGIN' ) );
	GuardNgin_Runner::step( 'files', 'uploads_rule', new GuardNgin_Job() );
	same( 'killed: the next check takes the line and the folder of the test away', array( "RewriteEngine On\n", false, true ), array( file_get_contents( "$up/own/.htaccess" ), is_dir( "$up/guardngin-test-abcdefghij12" ), is_dir( "$up/guardngin-test-ABC" ) ) );
} );

rules( 'the ways: somebody else has the file', static function () {
	$file = $GLOBALS['uploads'] . '/own/.htaccess';
	$line = implode( "\n", GuardNgin_Below::OWN ) . "\n";
	htaccess( block_before() );
	own_rules( 'own', $line . "RewriteEngine On\n" );
	chmod( $file, 0640 );
	$h = fopen( $file, 'rb' );
	flock( $h, LOCK_EX );
	same( 'locked: nothing is written, and it is said', array( array( 'own' ), $line . "RewriteEngine On\n" ), array( GuardNgin_Below::out( array( 'own' ) ), file_get_contents( $file ) ) );
	GuardNgin_Rules::remember( 'trying', array( time() - 200, array( 'own' ) ) );
	GuardNgin_Below::mend();
	same( 'locked: it stays written down', array( 1, array( 'own' ) ), GuardNgin_Rules::state( 'trying' ) );
	flock( $h, LOCK_UN );
	fclose( $h );
	GuardNgin_Below::mend();
	clearstatcache();
	same( 'locked: then it goes, with the rights as before', array( null, "RewriteEngine On\n", 0640, 0 ), array( GuardNgin_Rules::state( 'trying' ), file_get_contents( $file ), fileperms( $file ) & 0777, left_over() ) );
	// A link: the file behind it belongs to somebody else.
	rename( $file, dirname( $file ) . '/real' );
	file_put_contents( dirname( $file ) . '/real', $line . "RewriteEngine On\n" );
	symlink( dirname( $file ) . '/real', $file );
	same( 'link: not written', array( array( 'own' ), true, $line . "RewriteEngine On\n" ), array( GuardNgin_Below::out( array( 'own' ) ), is_link( $file ), file_get_contents( $file ) ) );
} );

rules( 'the ways: no answer', static function () {
	$up = $GLOBALS['uploads'];
	htaccess( block_before() );
	own_rules( 'own', "RewriteEngine On\n" );
	$GLOBALS['no_auth'] = 'ignore';
	$real               = $GLOBALS['server'];
	$GLOBALS['server']  = static function ( $url, $args ) use ( $real, $up ) {
		// Only while our line is in the folder.
		return strpos( file_get_contents( "$up/own/.htaccess" ), 'GuardNgin' ) ? new WP_Error( 'x', 'cURL error 28: timed out' ) : $real( $url, $args );
	};
	$r = GuardNgin_Fixes::apply( 'uploads-no-php', 'x' );
	same( 'no answer: not sure, and everything is as before', array( false, true, "RewriteEngine On\n", block_before(), 0 ), array( $r['ok'], ! empty( $r['unsure'] ), file_get_contents( "$up/own/.htaccess" ), htaccess(), left_over() ) );
	$GLOBALS['server'] = $real;
	same( 'no answer: the next one does it', array( true, 403 ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], GuardNgin_Rules::file_answer( 'own/x.php' )['code'] ) );
} );

group( 'rules: the hosting company switched a function off', static function () {
	$dir = sys_get_temp_dir() . '/guardngin-off-' . getmypid();
	$code = 'foreach ( array( "ABSPATH" => ' . var_export( "$dir/", true ) . ', "WP_CONTENT_DIR" => ' . var_export( "$dir/wp-content", true ) . ', "WP_PLUGIN_DIR" => "/nowhere", "WPMU_PLUGIN_DIR" => "/nowhere", "WPINC" => "wp-includes", "GUARDNGIN_VERSION" => "9.0.0", "GUARDNGIN_BASENAME" => "guardngin/guardngin.php", "GUARDNGIN_URL" => "http://www.example.com/", "GUARDNGIN_DIR" => ' . var_export( GUARDNGIN_DIR, true ) . ', "MINUTE_IN_SECONDS" => 60, "HOUR_IN_SECONDS" => 3600, "DAY_IN_SECONDS" => 86400, "WEEK_IN_SECONDS" => 604800, "KB_IN_BYTES" => 1024, "MB_IN_BYTES" => 1048576, "GB_IN_BYTES" => 1073741824 ) as $k => $v ) { define( $k, $v ); }
		require ' . var_export( __DIR__ . '/stubs.php', true ) . ';
		foreach ( array( "quiet", "text", "sight", "rules" ) as $f ) { require_once GUARDNGIN_DIR . "includes/class-guardngin-$f.php"; }
		echo "SAYS ", GuardNgin_Rules::blocked();';
	$say  = static function ( $off ) use ( $code, $dir ) {
		is_dir( "$dir/wp-content/uploads" ) || mkdir( "$dir/wp-content/uploads", 0777, true ); // The stubs tidy up at the end.
		return (string) strstr( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=0 -d disable_functions=' . $off . ' -r ' . escapeshellarg( $code ) . ' 2>/dev/null' ), 'SAYS ' );
	};
	same( 'off: nothing that it needs', 'SAYS ', $say( 'popen' ) );
	same( 'off: flock, and the reason has a name', 'SAYS The hosting company has switched off functions of PHP that a safe change of uploads/.htaccess needs.', $say( 'flock' ) );
	is_dir( $dir ) && exec( 'rm -rf ' . escapeshellarg( $dir ) );
} );

group( 'rules of a folder in uploads', static function () {
	GuardNgin_Quiet::load( 'ownrules' );
	$runs = static function ( $text ) {
		return count( GuardNgin_Ownrules::runs( $text ) );
	};
	foreach ( array(
		'an image is a program'          => "AddType application/x-httpd-php .jpg\n",
		'another ending'                 => "AddHandler application/x-httpd-php80 .txt\n",
		'everything is a program'        => "<IfModule mime_module>\nSetHandler application/x-httpd-php\n</IfModule>\n",
		'through a handler of PHP-FPM'   => "SetHandler \"proxy:unix:/run/php.sock|fcgi://localhost\"\n",
		'PHP is on again'                => "php_flag engine on\n",
		'a file before every other one'  => "php_value auto_prepend_file /tmp/x.jpg\n",
		'through a rewrite rule'         => "RewriteRule \\.jpg$ - [H=application/x-httpd-php]\n",
		'PHP files are open again'       => "<FilesMatch \"\\.(php|phtml)$\">\nRequire all granted\n</FilesMatch>\n",
		'the same, the older way'        => "<Files *.php>\nOrder allow,deny\nAllow from all\n</Files>\n",
		'open again under a condition'   => "<If \"%{REQUEST_URI} =~ m#x#\">\nRequire all granted\n</If>\n",
		'with a > in the condition'      => "<If \"%{TIME_HOUR} -gt 5 && 'b' > 'a'\">\nRequire all granted\n</If>\n",
		'in any other case'              => "<If \"false\">\nRequire all denied\n</If>\n<Else>\nRequire all granted\n</Else>\n",
		'another condition'              => "<ElseIf \"true\">\nAllow from all\n</ElseIf>\n",
		'a pattern that nobody can read' => "<FilesMatch \"(((\">\nRequire all granted\n</FilesMatch>\n",
		'in two lines'                   => "AddType \\\n application/x-httpd-php .gif\n",
	) as $name => $text ) {
		same( "own rules: $name", 1, $runs( $text ) );
	}
	foreach ( array(
		'closed'                             => "Order deny,allow\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n",
		'a form plugin closes its folder'    => "<Files *>\n  SetHandler none\n  SetHandler default-handler\n  Options -ExecCGI\n  RemoveHandler .cgi .php .phtml .pl .py\n</Files>\n<IfModule mod_php5.c>\n  php_flag engine off\n</IfModule>\n<IfModule headers_module>\n  Header set X-Robots-Tag \"noindex\"\n</IfModule>\n",
		'only images are open'               => "<Files ~ \".*\\..*\">\nDeny from all\n</Files>\n<FilesMatch \"\\.(jpg|jpeg|png|gif)$\">\nAllow from all\n</FilesMatch>\n",
		'only images, under a condition'     => "<FilesMatch \"\\.(jpg|png)$\">\n<If \"true\">\nRequire all granted\n</If>\n</FilesMatch>\n",
		'after the end of a condition'       => "<If \"true\">\nRequire all denied\n</If>\nRequire all granted\n",
		'<IfModule> is no condition'         => "<IfModule mod_authz_core.c>\nRequire all granted\n</IfModule>\n",
		'PHP files are text'                 => "AddType text/plain .php .phtml\n",
		'programs without the right to run'  => "Options -Indexes -ExecCGI\nAddHandler cgi-script .php .pl .py\n",
		'the whole folder is open'           => "Require all granted\n",
		'only a remark'                      => "# AddType application/x-httpd-php .jpg\n",
		'nothing'                            => '',
	) as $name => $text ) {
		same( "own rules, fine: $name", 0, $runs( $text ) );
	}
	same( 'own rules: does it have rewrite rules?', array( true, true, false ), array( GuardNgin_Ownrules::rewrites( "<IfModule mod_rewrite.c>\n RewriteEngine Off\n</IfModule>" ), GuardNgin_Ownrules::rewrites( "RewriteRule ^ - [L]" ), GuardNgin_Ownrules::rewrites( "# RewriteEngine On\nDeny from all\n" ) ) );
} );

rules( 'a folder that runs images', static function () {
	$look = static function () {
		$job = new GuardNgin_Job();
		do {
			$out = GuardNgin_Check_Files::uploads( $job );
		} while ( null === $out );
		return array_column( $out, null, 'id' );
	};
	own_rules( '2026/12', "Options -Indexes\n" );
	same( 'opened: nothing', array( 'files-uploads-php' ), array_keys( $look() ) );
	own_rules( '2026/12', "AddType application/x-httpd-php .jpg\n" );
	$i = $look()['files-uploads-opened'];
	same( 'opened: an urgent sign, with the line', array( 'ask', true, 1, true ), array( $i['status'], GuardNgin_Runner::is_sign( $i ), substr_count( $i['detail'], '2026/12/.htaccess (AddType application/x-httpd-php .jpg)' ), ! empty( $i['sum'] ) ) );
	htaccess( "AddType application/x-httpd-php .php\n" );
	same( 'opened: the file at the top is not one of them', 1, substr_count( $look()['files-uploads-opened']['detail'], '.htaccess (' ) );
} );

rules( 'never touched', static function () {
	foreach ( array(
		'other lines'   => str_replace( '# END', "Header set X-Mine 1\n# END", BY_HAND ),
		'no end'        => str_replace( '# END GuardNgin', '', BY_HAND ) . 'Options -Indexes',
		'end first'     => "# END GuardNgin\nOptions -Indexes\n# BEGIN GuardNgin\n",
		'two parts'     => BY_HAND . BY_HAND,
	) as $n => $text ) {
		$text = str_replace( GuardNgin_Rules::PHP[0] . "\n", '', $text );
		htaccess( $text );
		same( "rules $n: not written", array( false, $text ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], htaccess() ) );
		same( "rules $n: a person must do it", array( 'ask', '', 'hosting' ), uploads_point() );
	}
	unlink( $GLOBALS['uploads'] . '/.htaccess' );
	$GLOBALS['stub_multisite'] = true;
	same( 'rules part of a network', array( false, null, 'ask' ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], htaccess(), uploads_point()[0] ) );
	$GLOBALS['main_site'] = true;
	same( 'rules main site of a network', true, GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'] );
	$GLOBALS['stub_multisite'] = false;
	unlink( $GLOBALS['uploads'] . '/.htaccess' );
	// A website that refuses everything says nothing about PHP files.
	server( 'closed' );
	same( 'rules everything refused', array( 'fix', false, null, '' ), array( uploads_point()[0], GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], htaccess(), GuardNgin_Rules::why_not( 'php' ) ) );
	htaccess( "<Files *.php>\nRequire all denied\n</Files>\n" );
	same( 'rules cannot be tested, but a rule is there', 'ok', uploads_point()[0] );
	server( 'ignore' );
	same( 'rules a rule that the server does not follow', 'fix', uploads_point()[0] );
} );

rules( 'PHP stops', static function () {
	// Killed in the middle of the test: what the next request finds.
	foreach ( array( null, "Options -Indexes\r\n\xE9" ) as $was ) {
		wipe( $GLOBALS['uploads'] . '/.htaccess' );
		is_file( $GLOBALS['uploads'] . '/.htaccess' ) && unlink( $GLOBALS['uploads'] . '/.htaccess' );
		null === $was || htaccess( $was );
		$seen              = null;
		$GLOBALS['during'] = static function ( $text ) use ( &$seen ) {
			if ( $text && strpos( $text, 'BEGIN' ) && ! $seen ) {
				$seen = array( $text, get_option( GuardNgin_Rules::OPEN ) );
			}
		};
		GuardNgin_Fixes::apply( 'uploads-no-php', 'x' );
		unset( $GLOBALS['during'] );
		htaccess( $seen[0] );
		update_option( GuardNgin_Rules::OPEN, $seen[1] );
		GuardNgin_Rules::finish();
		same( 'rules a test that is still running is not disturbed', $seen[0], htaccess() );
		$seen[1]['time'] -= 61;
		update_option( GuardNgin_Rules::OPEN, $seen[1] );
		GuardNgin_Rules::finish();
		same( 'rules the old content is back after a dead PHP', array( $was, false ), array( htaccess(), get_option( GuardNgin_Rules::OPEN ) ) );
		// Somebody else wrote in the file meanwhile.
		htaccess( $seen[0] . "\n# new" );
		update_option( GuardNgin_Rules::OPEN, $seen[1] );
		GuardNgin_Rules::finish();
		same( 'rules lines of others stay', array( array(), true ), array( GuardNgin_Rules::here(), false !== strpos( (string) htaccess(), '# new' ) ) );
	}
} );

if ( ! GuardNgin_Pictures::engine() ) {
	echo "SKIPPED rules for WebP: this PHP has no imagick or gd with WebP\n";
	return;
}

/** Status, and whether the copy and the file with the rules are there. @return array */
function webp_state() {
	$r = GuardNgin_Fixes::apply( 'webp-rule', 'x' );
	return array( $r['ok'], is_file( $GLOBALS['uploads'] . '/2026/a b.jpg.webp' ), GuardNgin_Rules::here(), GuardNgin_Rules::sending(), GuardNgin_Rules::why_not( 'webp' ), (bool) get_option( GuardNgin_Rules::OPEN ) );
}

/** Like rules(), with a real picture. */
function webp_rules( $name, $run ) {
	rules( "webp $name", static function () use ( $run ) {
		picture( '2026/a b.jpg' );
		$GLOBALS['posts'] = array();
		attachment( 6, '2026/a b.jpg' );
		$run();
	} );
}

webp_rules( 'works', static function () {
	htaccess( "Options -Indexes\n" );
	same( 'webp written, with its first copy', array( true, true, array( 'webp' ), 'yes', '', false ), webp_state() );
	same( 'webp the rule for PHP goes with it', array( true, array( 'php', 'webp' ) ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], GuardNgin_Rules::here() ) );
	same( 'webp undo keeps the other', array( true, array( 'php' ), 'no', 'undone' ), array( GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] )['ok'], GuardNgin_Rules::here(), GuardNgin_Rules::sending(), GuardNgin_Rules::why_not( 'webp' ) ) );
	same( 'webp again by hand', array( true, true, array( 'php', 'webp' ), 'yes', '', false ), webp_state() );
	same( 'webp nothing left to do', array( true, true, array( 'php', 'webp' ), 'yes', '', false ), webp_state() );
} );

foreach ( array( 'ignore' => array( 'no', 'server' ), 'error' => array( 'no', 'server' ), 'dead' => array( '', '' ) ) as $how => $want ) {
	webp_rules( $how, static function () use ( $how, $want ) {
		server( $how );
		same( "webp $how: no rule, no copy", array( false, false, array(), $want[0], $want[1], false ), webp_state() );
		same( "webp $how: no file left", null, htaccess() );
		if ( 'ignore' === $how ) {
			file_put_contents( $GLOBALS['uploads'] . '/2026/a b.jpg.webp', 'made before' );
			same( 'webp a copy that was there stays', array( false, true ), array_slice( webp_state(), 0, 2 ) );
		}
	} );
}

webp_rules( 'only when it is safe', static function () {
	$up = $GLOBALS['uploads'];
	server( 'silent' );
	same( 'webp no answer says nothing about the server', array( false, false, array(), '', '', false ), webp_state() );
	server( 'always' );
	same( 'webp an old browser gets the copy too: the rule does not stay', array( false, false, array(), 'no', 'cache', false ), webp_state() );
	delete_option( GuardNgin_Rules::STATE );
	file_put_contents( "$up/2026/a b.jpg.webp", 'RIFFxxxxWEBPx' );
	htaccess( '# of somebody else' );
	same( 'webp check: old browsers cannot show it', array( array( 'pictures-rule', 'ask', '', 'hosting' ), 'no' ), array( webp_point(), GuardNgin_Rules::sending() ) );
	unlink( "$up/.htaccess" );
	unlink( "$up/2026/a b.jpg.webp" );
	delete_option( GuardNgin_Rules::STATE );
	server( 'closed' );
	same( 'webp the website does not send the picture itself', array( false, false, array(), 'no', 'server', false ), webp_state() );
	server( 'follow' );
	update_option( 'active_plugins', array( 'imagify/imagify.php' ) );
	same( 'webp another picture plugin', array( false, false, array() ), array_slice( webp_state(), 0, 3 ) );
	update_option( 'active_plugins', array() );
	// A rule for PHP files that stands higher does not work any more when uploads gets rules of its own.
	$real              = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real, $up ) {
		return strpos( $url, '.php' ) && ! is_file( "$up/.htaccess" ) ? array( 'code' => 403, 'headers' => array(), 'body' => '' ) : $real( $url, $args );
	};
	same( 'webp must not switch off the rule for PHP files', array( false, false, array(), 'no', 'server', false ), webp_state() );
	server( 'follow' );
	$GLOBALS['posts'] = array();
	same( 'webp no picture', array( false, false, array() ), array_slice( webp_state(), 0, 3 ) );
} );

webp_rules( 'PHP stops', static function () {
	$seen              = null;
	$GLOBALS['during'] = static function ( $text ) use ( &$seen ) {
		$seen = $text && ! $seen ? array( $text, get_option( GuardNgin_Rules::OPEN ) ) : $seen;
	};
	webp_state();
	unset( $GLOBALS['during'] );
	$seen[1]['time'] -= 61;
	update_option( GuardNgin_Rules::OPEN, $seen[1] );
	GuardNgin_Rules::finish();
	same( 'webp the rule and the copy for the test are gone', array( null, false ), array( htaccess(), is_file( $GLOBALS['uploads'] . '/2026/a b.jpg.webp' ) ) );
} );

/** The point about the rule, after a walk through uploads. @return array id, status, fix, where */
function webp_point() {
	$job = new GuardNgin_Job( array() );
	do {
		$list = GuardNgin_Runner::step( 'pictures', 'uploads', $job );
	} while ( null === $list );
	foreach ( GuardNgin_Tools::place( array( 'items' => $list ) )['items'] as $i ) {
		if ( in_array( $i['id'], array( 'pictures-rule', 'pictures-not-sent', 'pictures-cdn' ), true ) ) {
			return array( $i['id'], $i['status'], $i['fix'], isset( $i['where'] ) ? $i['where'] : '' );
		}
	}
}

webp_rules( 'both rules in one round', static function () {
	$job = new GuardNgin_Job( array() );
	do {
		$list = GuardNgin_Check_Pictures::uploads( $job );
	} while ( null === $list );
	update_option( 'guardngin_results', array( 'files' => array( 'time' => time(), 'items' => GuardNgin_Check_Files::uploads_rule() ), 'pictures' => array( 'time' => time(), 'items' => $list ) ) );
	same( 'both: first the one for PHP', array( array( 'files' ), array( 'php' ) ), array( GuardNgin_Fixes::next(), GuardNgin_Rules::here() ) );
	same( 'both: then the one for pictures', array( array( 'pictures' ), array( 'php', 'webp' ) ), array( GuardNgin_Fixes::next(), GuardNgin_Rules::here() ) );
	same( 'both: and then nothing', null, GuardNgin_Fixes::next() );
	same( 'both: they work together', array( 'ok', 'yes' ), array( uploads_point()[0], GuardNgin_Rules::sending() ) );
} );

webp_rules( 'check', static function () {
	$copy = $GLOBALS['uploads'] . '/2026/a b.jpg.webp';
	$fix  = array( 'pictures-rule', 'fix', 'webp-rule', '' );
	$ok   = array( 'pictures-rule', 'ok', '', '' );
	$calm = array( 'pictures-not-sent', 'info', '', 'hosting' );
	same( 'webp check: nothing yet', $fix, webp_point() );
	webp_state();
	same( 'webp check: works', $ok, webp_point() );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'webp check: taken out by a person, so it does not come back by itself', array( 'pictures-rule', 'info', 'webp-rule', '' ), webp_point() );
	server( 'ignore' );
	webp_state();
	same( 'webp check: calm, also with copies that we made before', array( true, $calm, 'no' ), array( is_file( $copy ), webp_point(), GuardNgin_Rules::sending() ) );
	// The hosting company has set a rule of its own.
	server( 'follow' );
	htaccess( BY_HAND );
	same( 'webp check: the hosting company did it', array( $ok, 'yes' ), array( webp_point(), GuardNgin_Rules::sending() ) );
	// It worked, and now it does not.
	unlink( $GLOBALS['uploads'] . '/.htaccess' );
	update_option( GuardNgin_Rules::STATE, array( 'sends' => 'yes' ) );
	same( 'webp check: the rule is gone, so it is written again', array( $fix, '' ), array( webp_point(), GuardNgin_Rules::sending() ) );
	unlink( $copy );
	update_option( GuardNgin_Rules::STATE, array( 'webp' => array( 'why' => 'server', 'time' => time() ) ) );
	$GLOBALS['stub_multisite'] = true;
	same( 'webp check: part of a network', array( 'pictures-rule', 'info', '', '' ), webp_point() );
} );

webp_rules( 'new pictures', static function () {
	$P                    = 'GuardNgin_Pictures';
	$copy                 = $GLOBALS['uploads'] . '/2026/a b.jpg.webp';
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'upload_files' ) );
	$queue                = static function () use ( $P ) {
		return isset( $GLOBALS['postmeta'][6][ $P::QUEUE ] );
	};
	server( 'ignore' );
	$P::uploaded( array(), 6 );
	same( 'webp new: waits for the first test', true, $queue() );
	$P::run();
	same( 'webp new: nothing sends it, so no copy', array( false, false, 'no' ), array( is_file( $copy ), $queue(), GuardNgin_Rules::sending() ) );
	$P::uploaded( array(), 6 );
	same( 'webp new: not even in the queue', false, $queue() );
	server( 'follow' );
	delete_option( GuardNgin_Rules::STATE );
	$P::uploaded( array(), 6 );
	$P::run();
	same( 'webp new: tested with the first picture', array( array( 'webp' ), true ), array( GuardNgin_Rules::here(), is_file( $copy ) ) );
	$P::run();
	same( 'webp new: then the queue goes on', false, $queue() );
} );

group( 'webp round', static function () {
	$t = 'GuardNgin_Tools';
	update_option( 'guardngin_results', array( 'pictures' => array( 'items' => array( $t::item( 'pictures-rule', 'fix', 'x', '', 'webp-rule' ) ) ) ) );
	update_option( 'active_plugins', array( 'imagify/imagify.php' ) );
	same( 'webp round: the module is checked again, also when it did not work', array( 'pictures' ), GuardNgin_Fixes::next() );
	same( 'webp round: once per round', null, GuardNgin_Fixes::next() );
	same( 'webp round: a server without it is no alarm', array( array( 'info' ), array() ), array( array_column( GuardNgin_Events::all(), 'status' ), $GLOBALS['mails'] ) );
} );

// The run on a site without the plugin loads its own list of files.
preg_match_all( "~includes/class-guardngin-([a-z]+)\.php~", file_get_contents( GUARDNGIN_DIR . 'guardngin.php' ), $files );
$list = file_get_contents( GUARDNGIN_DIR . 'tests/readonly-run.php' );
same( 'read-only run loads every class', array(), array_values( array_filter( $files[1], static function ( $f ) use ( $list ) {
	return 'cli' !== $f && false === strpos( $list, "'$f'" );
} ) ) );

rules( 'every byte stays', static function () {
	$one = "# BEGIN GuardNgin\n" . implode( "\n", GuardNgin_Rules::lines( array( 'webp' ) ) ) . "\n# END GuardNgin";
	foreach ( array(
		'nothing'             => null,
		'LF'                  => "Options -Indexes\n\n\n",
		'no last line end'    => "Options -Indexes",
		'CRLF'                => "# a\r\nOptions -Indexes\r\n",
		'CRLF, no last end'   => "# a\r\nOptions -Indexes",
		'other bytes, tabs'   => "\xEF\xBB\xBF# caf\xE9\t \n\tOptions -Indexes  \n",
		'ours in the middle'  => "Options -Indexes\n$one\n# after\r\nFileETag None",
		'ours at the end'     => "Options -Indexes\n$one",
	) as $n => $was ) {
		is_file( $GLOBALS['uploads'] . '/.htaccess' ) && unlink( $GLOBALS['uploads'] . '/.htaccess' );
		null === $was || htaccess( $was );
		$ok   = GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'];
		$with = htaccess();
		$log  = GuardNgin_Fixes::log();
		same( "bytes $n: undo gives the same file", array( true, true, true, $was ), array( $ok, $with !== $was, GuardNgin_Fixes::undo( end( $log )['key'] )['ok'], htaccess() ) );
	}
	$text = "# x\r\nOptions -Indexes";
	htaccess( $text );
	chmod( $GLOBALS['uploads'] . '/.htaccess', 0640 );
	GuardNgin_Fixes::apply( 'uploads-no-php', 'x' );
	clearstatcache();
	same( 'bytes: the text before and the rights stay', array( 0, 0640, array( '.', '..', '.htaccess', 'a b.jpg' ) ), array( strpos( htaccess(), $text . "\r\n# BEGIN" ), fileperms( $GLOBALS['uploads'] . '/.htaccess' ) & 0777, scandir( $GLOBALS['uploads'] ) ) );
	rename( $GLOBALS['uploads'] . '/.htaccess', $GLOBALS['uploads'] . '/real' );
	file_put_contents( $GLOBALS['uploads'] . '/real', $text );
	symlink( $GLOBALS['uploads'] . '/real', $GLOBALS['uploads'] . '/.htaccess' );
	same( 'bytes: a link is left alone', array( false, $text, true ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], htaccess(), is_link( $GLOBALS['uploads'] . '/.htaccess' ) ) );
} );

rules( 'the disk is full', static function () {
	// A folder with the name of the new file: nothing can be written there, as on a full disk.
	$full = $GLOBALS['uploads'] . '/.htaccess' . GuardNgin_Rules::tail();
	$was  = "Options -Indexes\r\n";
	htaccess( $was );
	mkdir( $full );
	same( 'full: the file is as before, nothing waits', array( false, $was, false ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], htaccess(), get_option( GuardNgin_Rules::OPEN ) ) );
	rmdir( $full );
	// It gets full in the middle of the test, and the test fails.
	$real              = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args ) use ( $full ) {
		$rule = strpos( (string) htaccess(), 'BEGIN' );
		$rule && ! is_dir( $full ) && mkdir( $full );
		return array( 'code' => strpos( $url, '.jpg' ) && ! $rule ? 200 : 404, 'headers' => array(), 'body' => 'the picture' );
	};
	GuardNgin_Fixes::apply( 'uploads-no-php', 'x' );
	$with = htaccess();
	$keep = get_option( GuardNgin_Rules::OPEN );
	same( 'full: the old content is still kept', array( true, $was, 1 ), array( $with !== $was, base64_decode( $keep['was'] ), $keep['tries'] ) );
	same( 'full: one red point, no other change offered', array( array( 'files-htaccess' ), array( 'ask', '', 'hosting' ) ), array( array_column( GuardNgin_Check_Files::uploads_rule(), 'id' ), uploads_point() ) );
	same( 'full: no second change on top', array( false, GuardNgin_Rules::STUCK, $with ), array( GuardNgin_Fixes::apply( 'webp-rule', 'x' )['ok'], GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['message'], htaccess() ) );
	$tries = static function () {
		return get_option( GuardNgin_Rules::OPEN )['tries'];
	};
	$n = $tries();
	GuardNgin_Rules::finish();
	same( 'full: not in every request of a visitor', $n, $tries() );
	for ( $i = 0; $i < 9; $i++ ) {
		$keep         = get_option( GuardNgin_Rules::OPEN );
		$keep['next'] = time() - 1;
		$i || $keep['tries'] = 1;
		update_option( GuardNgin_Rules::OPEN, $keep );
		GuardNgin_Rules::finish();
	}
	same( 'full: five tries, then visitors are left alone', 5, $tries() );
	rmdir( $full );
	server( 'follow' );
	$with = htaccess();
	GuardNgin_Check_Files::uploads_rule();
	GuardNgin_Check_Pictures::uploads( new GuardNgin_Job() );
	same( 'full: a check alone writes nothing', array( $with, 5 ), array( htaccess(), $tries() ) );
	$keep = get_option( GuardNgin_Rules::OPEN );
	same( 'full: the next check puts it back', array( 'ask', $was, false ), array( uploads_point()[0], htaccess(), get_option( GuardNgin_Rules::OPEN ) ) );
	// The look of the timer after an update asks about the older lines, and ends a killed change first.
	htaccess( $with );
	update_option( GuardNgin_Rules::OPEN, $keep );
	$looked = new ReflectionMethod( 'GuardNgin_Schedule', 'looked' );
	PHP_VERSION_ID < 80100 && $looked->setAccessible( true );
	$looked->invoke( null );
	same( 'full: the look after an update puts it back too', array( $was, false ), array( htaccess(), get_option( GuardNgin_Rules::OPEN ) ) );
} );

rules( 'two at the same time', static function () {
	$was = "Options -Indexes\n";
	htaccess( $was );
	$other = array( 'time' => time() - 20, 'key' => 'another process', 'was' => base64_encode( $was ), 'copy' => '' );
	update_option( GuardNgin_Rules::OPEN, $other );
	htaccess( $was . BY_HAND );
	same( 'two: the second one does nothing', array( false, $other, $was . BY_HAND ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], get_option( GuardNgin_Rules::OPEN ), htaccess() ) );
	$other['time'] = time() - 100;
	update_option( GuardNgin_Rules::OPEN, $other );
	same( 'two: one that died is finished first', array( true, array( 'php' ), false ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], GuardNgin_Rules::here(), get_option( GuardNgin_Rules::OPEN ) ) );
	$log = GuardNgin_Fixes::log();
	GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'two: and its old content was the start', $was, htaccess() );
	// A visitor puts the old content back while the test still runs.
	$real              = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real, $was ) {
		$r = $real( $url, $args );
		if ( ! strpos( $url, '.php' ) ) { // lane slow: an image that is there is the last question, and no .txt.
			htaccess( $was );
			delete_option( GuardNgin_Rules::OPEN );
		}
		return $r;
	};
	same( 'two: never "done" when the rule is not there', array( false, $was ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], htaccess() ) );
	// The test took longer than another request waits.
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real ) {
		$keep = get_option( GuardNgin_Rules::OPEN );
		if ( $keep ) {
			$keep['time'] = time() - 50;
			update_option( GuardNgin_Rules::OPEN, $keep );
		}
		return $real( $url, $args );
	};
	same( 'two: too slow is not done', array( false, $was, false ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], htaccess(), get_option( GuardNgin_Rules::OPEN ) ) );
} );

rules( 'time', static function () {
	$until = new ReflectionProperty( 'GuardNgin_Rules', 'until' );
	PHP_VERSION_ID < 80100 && $until->setAccessible( true );
	$real              = $GLOBALS['server'];
	$seen              = array();
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real, $until, &$seen ) {
		$seen[] = $args['timeout'];
		$until->setValue( null, $until->getValue() - 9 );
		return $real( $url, $args );
	};
	$r = GuardNgin_Fixes::apply( 'uploads-no-php', 'x' );
	same( 'time: three slow answers and the test is over', array( false, null, 3 ), array( $r['ok'], htaccess(), count( $seen ) ) );
	same( 'time: a page that is not there gets the time of a page, and then what is left', array( 20, true ), array( $seen[0], $seen[2] < 7.1 && $seen[2] > 3 ) ); // lane slow
	same( 'time: no limit is left behind', 0, $until->getValue() );
} );

webp_rules( 'rules above uploads', static function () {
	$above = dirname( $GLOBALS['uploads'] ) . '/.htaccess';
	$hot   = "RewriteEngine On\nRewriteCond %{HTTP_REFERER} !example\nRewriteRule \\.jpg$ - [F]\n";
	try {
		file_put_contents( $above, $hot );
		same( 'above: found, with its name', 1, count( GuardNgin_Parents::lost() ) );
		same( 'above: the timer does not write', array( false, null, 'no', '' ), array( GuardNgin_Fixes::apply( 'webp-rule', 'automatic' )['ok'], htaccess(), GuardNgin_Rules::sending(), GuardNgin_Rules::why_not( 'webp' ) ) );
		same( 'above: a person is asked and can click', array( 'pictures-rule', 'ask', 'webp-rule', '' ), webp_point() );
		$i = GuardNgin_Check_Files::uploads_rule()[0];
		same( 'above: the button for PHP says it too', array( 'ask', true, GuardNgin_Parents::CONFIRM ), array( $i['status'], false !== strpos( $i['detail'], 'HTTP_REFERER' ), $i['confirm'] ) );
		same( 'above: after the click it is written, and accepted', array( true, array( 'webp' ), array() ), array( GuardNgin_Fixes::apply( 'webp-rule', 'anna' )['ok'], GuardNgin_Rules::here(), GuardNgin_Rules::missed() ) );
		// More lines come later.
		file_put_contents( $above, $hot . "RewriteRule ^private/ - [F]\n" );
		$was  = htaccess();
		$list = GuardNgin_Check_Files::uploads_rule();
		same( 'above: new lines are reported, nothing is changed', array( array( 'files-uploads-rule', 'files-parents' ), 'ask', $was ), array( array_column( $list, 'id' ), $list[1]['status'], htaccess() ) );
		same( 'above: the button does not ask again about what is lost already', false, isset( $list[0]['confirm'] ) );
		// Uploads had rewrite rules of its own before: nothing more is lost.
		htaccess( "RewriteEngine On\n" );
		same( 'above: switched off already', array(), GuardNgin_Parents::lost() );
		htaccess( "<IfModule mod_rewrite.c>\nRewriteEngine On\n</IfModule>\n" );
		same( 'above: switched off already, in the usual block', array(), GuardNgin_Parents::lost() );
		htaccess( "RewriteEngine On\nRewriteOptions Inherit\n" );
		same( 'above: uploads still follows them', 2, count( GuardNgin_Parents::lost() ) );
		unlink( $GLOBALS['uploads'] . '/.htaccess' );
		if ( 0 !== posix_getuid() ) {
			chmod( $above, 0 );
			same( 'above: cannot be read', 1, preg_match( '~cannot be read$~', implode( '', GuardNgin_Parents::lost() ) ) );
			chmod( $above, 0644 );
		}
		file_put_contents( $above, "# BEGIN WordPress\nRewriteEngine On\nRewriteRule . /index.php [L]\n# END WordPress\n" );
		delete_option( GuardNgin_Rules::STATE );
		same( 'above: only WordPress, so the timer writes', true, GuardNgin_Fixes::apply( 'webp-rule', 'automatic' )['ok'] );
		// Rules for wp-admin/includes and wp-includes never concern uploads.
		$never = "RewriteRule ^wp-admin/includes/ - [F,L]\nRewriteRule !^wp-includes/ - [S=1]\nRewriteRule ^wp-includes/[^/]+\\.php$ - [F,L]\n";
		$clean = static function () {
			is_file( $GLOBALS['uploads'] . '/.htaccess' ) && unlink( $GLOBALS['uploads'] . '/.htaccess' );
			array_map( 'delete_option', array( GuardNgin_Rules::STATE, GuardNgin_Rules::OPEN ) );
		};
		$clean();
		file_put_contents( $above, "RewriteEngine On\nRewriteBase /\n$never" );
		same( 'above: only wp-includes, so no question and the timer writes', array( 'fix', false, true, true ), array( GuardNgin_Check_Files::uploads_rule()[0]['status'], isset( GuardNgin_Check_Files::uploads_rule()[0]['confirm'] ), GuardNgin_Fixes::apply( 'uploads-no-php', 'automatic' )['ok'], GuardNgin_Fixes::apply( 'webp-rule', 'automatic' )['ok'] ) );
		same( 'above: only wp-includes, and nothing is missed', array( array(), 3 ), array( GuardNgin_Rules::missed(), count( GuardNgin_Parents::lost( true ) ) ) );
		// A person has accepted the longer list with an older version. That is still an answer to the shorter one.
		file_put_contents( $above, $hot . $never );
		$state = get_option( GuardNgin_Rules::STATE );
		update_option( GuardNgin_Rules::STATE, array( 'known' => md5( implode( "\n", GuardNgin_Parents::lost( true ) ) ) ) + $state );
		same( 'above: accepted with an older version', array( array(), 1 ), array( GuardNgin_Rules::missed(), count( GuardNgin_Parents::lost() ) ) );
		file_put_contents( $above, $hot . $never . "RewriteRule ^private/ - [F]\n" );
		same( 'above: accepted with an older version, and a new line after it', 2, count( GuardNgin_Rules::missed() ) );
		// The folder of uploads can have such a name itself.
		file_put_contents( $above, "RewriteEngine On\n$never" );
		$clean();
		$GLOBALS['uploads_url'] = 'https://example.com/WP-Includes/uploads';
		same( 'above: the address of uploads is in such a folder', 3, count( GuardNgin_Parents::lost() ) );
		unset( $GLOBALS['uploads_url'] );
		$real = $GLOBALS['uploads'];
		foreach ( array( 'wp-includes/files' => 3, 'wp-admin2' => 3, 'my-wp-admin' => 0 ) as $name => $n ) {
			$GLOBALS['uploads'] = dirname( $real ) . '/' . $name;
			same( "above: uploads is $name", $n, count( GuardNgin_Parents::lost() ) );
		}
		$GLOBALS['uploads'] = $real;
	} finally {
		unlink( $above );
	}
} );

group( 'cdn headers', static function () {
	foreach ( array( array( 'cf-cache-status' => 'HIT' ), array( 'x-cache' => 'MISS' ), array( 'x-served-by' => 'x' ), array( 'x-proxy-cache' => 'HIT' ), array( 'cdn-cache' => 'HIT' ), array( 'age' => '5', 'via' => '1.1 varnish' ), array( 'server' => 'cloudflare' ) ) as $yes ) {
		same( 'cdn: ' . key( $yes ), true, '' !== GuardNgin_Rules::cdn( $yes ) );
	}
	same( 'cdn: a normal server', '', GuardNgin_Rules::cdn( array( 'server' => 'Apache', 'content-type' => 'image/jpeg', 'cache-control' => 'max-age=5', 'vary' => 'Accept', 'etag' => 'x', 'age' => '0' ) ) );
} );

/** A cache that ignores Vary, in front of the server. It asks the server for an address with a number each time. */
function mixing() {
	server( 'follow' );
	$real              = $GLOBALS['server'];
	$GLOBALS['kept']   = array();
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real ) {
		if ( strpos( $url, '?' ) ) {
			return $real( $url, $args );
		}
		if ( ! isset( $GLOBALS['kept'][ $url ] ) ) {
			$GLOBALS['kept'][ $url ] = $real( $url, $args );
		}
		return $GLOBALS['kept'][ $url ];
	};
}

webp_rules( 'a CDN in front', static function () {
	try {
		$GLOBALS['front'] = array( 'cf-cache-status' => 'DYNAMIC' );
		$r                = GuardNgin_Fixes::apply( 'webp-rule', 'automatic' );
		same( 'cdn: nothing is written, no copies', array( false, null, 'cdn', 'no' ), array( $r['ok'], htaccess(), GuardNgin_Rules::why_not( 'webp' ), GuardNgin_Rules::sending() ) );
		same( 'cdn: a calm point without a button', array( 'pictures-cdn', 'ask', '', 'hosting' ), webp_point() );
		same( 'cdn: the rule for PHP does not care', true, GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'] );
	} finally {
		unset( $GLOBALS['front'] );
	}
} );

webp_rules( 'a cache without a header that mixes', static function () {
	mixing();
	same( 'mix: the test with the plain address finds it', array( false, null, 'cache', 'no' ), array( GuardNgin_Fixes::apply( 'webp-rule', 'automatic' )['ok'], htaccess(), GuardNgin_Rules::why_not( 'webp' ), GuardNgin_Rules::sending() ) );
	$s                 = get_option( GuardNgin_Rules::STATE );
	$s['webp']['time'] = time() - 400 * DAY_IN_SECONDS;
	update_option( GuardNgin_Rules::STATE, $s );
	same( 'mix: also not tried again after a year', 'cache', GuardNgin_Rules::why_not( 'webp' ) );
} );

webp_rules( 'a cache that comes later', static function () {
	server( 'follow' );
	GuardNgin_Fixes::apply( 'webp-rule', 'automatic' );
	$file   = $GLOBALS['uploads'] . '/2026/a b.jpg';
	$served = new ReflectionMethod( 'GuardNgin_Check_Pictures', 'served' );
	PHP_VERSION_ID < 80100 && $served->setAccessible( true );
	is_file( "$file.webp" ) || file_put_contents( "$file.webp", 'copy' );
	same( 'later: good', array( 'ok', array( 'webp' ) ), array( $served->invoke( null, $file )['status'], GuardNgin_Rules::here() ) );
	// One wrong answer is not enough.
	$real              = $GLOBALS['server'];
	$n                 = 0;
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real, &$n ) {
		return $real( $url, 2 === ++$n ? array( 'headers' => array( 'Accept' => 'image/webp' ) ) : $args );
	};
	$served->invoke( null, $file );
	same( 'later: one wrong answer changes nothing', array( array( 'webp' ), 3 ), array( GuardNgin_Rules::here(), $n ) );
	mixing();
	$points = static function ( $alone ) {
		$job = new GuardNgin_Job();
		do {
			$out = $alone ? GuardNgin_Check_Pictures::uploads( $job ) : GuardNgin_Runner::step( 'pictures', 'uploads', $job );
		} while ( null === $out );
		return array_column( $out, null, 'id' );
	};
	$n = count( GuardNgin_Fixes::log() );
	$points( true );
	same( 'later: the check alone takes nothing out', array( array( 'webp' ), $n ), array( GuardNgin_Rules::here(), count( GuardNgin_Fixes::log() ) ) );
	$i   = $points( false )['pictures-cdn'];
	$log = GuardNgin_Fixes::log();
	same( 'later: our rule is out by itself, and in History', array( null, 'cache', 'webp-out', 'automatic', true ), array( htaccess(), GuardNgin_Rules::why_not( 'webp' ), end( $log )['fix'], end( $log )['by'], end( $log )['ok'] ) );
	same( 'later: the point says to clear the cache', array( 'pictures-cdn', 'ask', '', true, 'no' ), array( $i['id'], $i['status'], $i['fix'], false !== strpos( $i['detail'], 'Clear that cache once' ), GuardNgin_Rules::sending() ) );
	$n = count( $log );
	$points( false );
	same( 'later: done once', $n, count( GuardNgin_Fixes::log() ) );
} );

webp_rules( 'a cache that comes later, and another plugin works on the pictures', static function () {
	server( 'follow' );
	GuardNgin_Fixes::apply( 'webp-rule', 'automatic' );
	$file = $GLOBALS['uploads'] . '/2026/a b.jpg.webp';
	is_file( $file ) || file_put_contents( $file, 'copy' );
	mixing();
	$GLOBALS['options']['active_plugins'] = array( 'resmushit-image-optimizer/resmushit.php' );
	$had = GuardNgin_Rules::here();
	$job = new GuardNgin_Job();
	do {
		$out = GuardNgin_Runner::step( 'pictures', 'uploads', $job );
	} while ( null === $out );
	$log = GuardNgin_Fixes::log();
	same( 'others: our rule is out there too, and the point says what is wrong', array( array( 'webp' ), array(), 'webp-out', 'Old browsers get a WebP picture too, and cannot show it' ), array( $had, GuardNgin_Rules::here(), end( $log )['fix'], array_column( $out, 'title', 'id' )['pictures-rule'] ) );
} );

rules( 'a file that PHP may not read', static function () {
	if ( 0 === posix_getuid() ) {
		return;
	}
	$file = $GLOBALS['uploads'] . '/.htaccess';
	htaccess( 'Options -Indexes' );
	update_option( GuardNgin_Rules::OPEN, array( 'time' => 1, 'key' => 'k', 'was' => null, 'copy' => '' ) );
	chmod( $file, 0200 );
	$stuck = GuardNgin_Rules::stuck();
	delete_option( GuardNgin_Rules::OPEN );
	$r = GuardNgin_Fixes::apply( 'uploads-no-php', 'x' );
	chmod( $file, 0644 );
	same( 'closed: nothing is written', array( true, false, 'Options -Indexes' ), array( $stuck, $r['ok'], htaccess() ) );
} );

webp_rules( 'the server stops following', static function () {
	$out = 'The rule was taken out of uploads/.htaccess.';
	$run = static function ( $id = 'webp-rule' ) {
		do { // As every caller does it: a test that needs more time goes on in a new request. lane look156
			$r = GuardNgin_Fixes::apply( $id, 'automatic' );
		} while ( ! empty( $r['fresh'] ) );
		return array( $r['ok'], htaccess(), GuardNgin_Rules::here(), get_option( GuardNgin_Rules::OPEN ) );
	};
	$message = static function () {
		$log = GuardNgin_Fixes::log();
		return end( $log )['message'];
	};
	foreach ( array( null, "# mine\r\nOptions -Indexes" ) as $was ) {
		server( 'follow' );
		delete_option( GuardNgin_Rules::STATE );
		is_file( GuardNgin_Rules::file() ) && unlink( GuardNgin_Rules::file() );
		null === $was || htaccess( $was );
		same( 'stops: first it works', true, $run()[0] );
		server( 'ignore' );
		same( 'stops: the rule goes out of the file, the rest stays', array( false, $was, array(), false ), $run() );
		same( 'stops: and that is what the log says', true, false !== strpos( $message(), $out ) && 'no' === GuardNgin_Rules::sending() && 'server' === GuardNgin_Rules::why_not( 'webp' ) );
		same( 'stops: next time nothing was there', true, ! $run()[0] && false !== strpos( $message(), 'uploads/.htaccess is as before.' ) );
	}
	// The other rule stays.
	server( 'follow' );
	GuardNgin_Fixes::apply( 'webp-rule', 'x' );
	GuardNgin_Fixes::apply( 'uploads-no-php', 'x' );
	server( 'ignore' );
	same( 'stops: only this rule', array( false, array( 'php' ) ), array( $run()[0], GuardNgin_Rules::here() ) );
	same( 'stops: the rule for PHP too', array( false, array(), $was ), array( $run( 'uploads-no-php' )[0], GuardNgin_Rules::here(), htaccess() ) );
	// It cannot be taken out: then the log says that.
	server( 'follow' );
	GuardNgin_Fixes::apply( 'webp-rule', 'x' );
	server( 'ignore' );
	mkdir( $GLOBALS['uploads'] . '/.htaccess' . GuardNgin_Rules::tail() );
	$run();
	same( 'stops: still there, and the log says so', array( array( 'webp' ), true, false ), array( GuardNgin_Rules::here(), false !== strpos( $message(), 'The rule is still in uploads/.htaccess.' ), strpos( $message(), 'taken out' ) ) );
	rmdir( $GLOBALS['uploads'] . '/.htaccess' . GuardNgin_Rules::tail() );
	// A cache came in between.
	mixing();
	same( 'stops: mixed up, found by the fix itself', array( false, $was, 'cache' ), array( $run()[0], htaccess(), GuardNgin_Rules::why_not( 'webp' ) ) );
	same( 'stops: with the reason', GuardNgin_Rules::MIXED . ' ' . $out, $message() );
} );

webp_rules( 'somebody else sends the copies, and a cache mixes them', static function () {
	mixing();
	$text = "RewriteEngine On\nRewriteRule x y [T=image/webp]\n";
	htaccess( $text );
	same( 'foreign: not ours, so not "ours was taken out"', array( false, $text, 'cdn' ), array( GuardNgin_Fixes::apply( 'webp-rule', 'x' )['ok'], htaccess(), GuardNgin_Rules::why_not( 'webp' ) ) );
} );

group( 'menu', static function () {
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
	if ( ! function_exists( 'add_menu_page' ) ) {
		/** Keeps the place. */
		function add_menu_page( ...$all ) {
			$GLOBALS['menu_place'] = end( $all );
		}
	}
	GuardNgin_Admin::menu();
	same( 'menu: between Plugins (65) and Users (70)', true, $GLOBALS['menu_place'] > 65 && $GLOBALS['menu_place'] < 70 );
} );

webp_rules( 'small things', static function () {
	$file = GuardNgin_Rules::file();
	// Written by hand, with an empty line in our part: also those bytes come back.
	GuardNgin_Fixes::apply( 'uploads-no-php', 'x' );
	$was = str_replace( "RewriteEngine On\n", "RewriteEngine On\n\n  ", htaccess() );
	htaccess( $was );
	server( 'ignore' );
	GuardNgin_Fixes::apply( 'webp-rule', 'x' );
	same( 'small: our own part byte by byte too', $was, htaccess() );
	unlink( $file );
	// Another process keeps its own old content while the test runs.
	server( 'follow' );
	$other             = array( 'time' => time(), 'key' => 'another', 'was' => null, 'copy' => '' );
	$real              = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real, $other ) {
		if ( strpos( (string) htaccess(), 'BEGIN' ) !== false ) {
			update_option( GuardNgin_Rules::OPEN, $other );
		}
		return $real( $url, $args );
	};
	same( 'small: the old content of another process is not forgotten', array( false, $other ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], get_option( GuardNgin_Rules::OPEN ) ) );
	same( 'small: undo waits too', GuardNgin_Rules::STUCK, GuardNgin_Rules::undo( 'php' )['message'] );
	$copy = $GLOBALS['uploads'] . '/2026/a b.jpg.webp';
	server( 'follow' );
	is_file( $copy ) || file_put_contents( $copy, 'copy' );
	delete_option( GuardNgin_Rules::STATE );
	same( 'small: the pictures wait for the file', 'info', GuardNgin_Check_Pictures::copies( GuardNgin_Tools::item( 'pictures-rule', 'ask', 'x' ), 1 )['status'] );
	delete_option( GuardNgin_Rules::OPEN );
	is_file( $file ) && unlink( $file );
	$near = dirname( $GLOBALS['uploads'] ) . '/.htaccess';
	$far  = dirname( $GLOBALS['uploads'], 2 ) . '/.htaccess';
	try {
		file_put_contents( $far, "RewriteEngine On\nRewriteRule \\.jpg$ - [F]\n" );
		same( 'small: found two folders above, but not missed while we have no rule', array( 1, array() ), array( count( GuardNgin_Parents::lost() ), GuardNgin_Rules::missed() ) );
		file_put_contents( $near, "RewriteEngine On\n" );
		same( 'small: a nearer folder has switched it off already', array(), GuardNgin_Parents::lost() );
	} finally {
		array_map( 'unlink', array_filter( array( $near, $far ), 'is_file' ) );
	}
} );

webp_rules( 'a block with other comments', static function () {
	$file = GuardNgin_Rules::file();
	GuardNgin_Fixes::apply( 'webp-rule', 'x' );
	htaccess( str_replace( "# BEGIN GuardNgin\n", "# BEGIN GuardNgin\n# Any changes to the directives between these markers will be overwritten.\n", htaccess() ) );
	server( 'ignore' );
	same( 'comments: it is still ours, and goes out', array( false, null ), array( GuardNgin_Fixes::apply( 'webp-rule', 'automatic' )['ok'], htaccess() ) );
} );

webp_rules( 'last details', static function () {
	mixing();
	same( 'details: the log names the cache', GuardNgin_Rules::MIXED . ' uploads/.htaccess is as before.', GuardNgin_Fixes::apply( 'webp-rule', 'automatic' )['message'] );
	delete_option( GuardNgin_Rules::STATE );
	server( 'follow' );
	GuardNgin_Fixes::apply( 'uploads-no-php', 'x' );
	$above = dirname( $GLOBALS['uploads'] ) . '/.htaccess';
	try {
		file_put_contents( $above, "RewriteEngine On\nRewriteRule \\.jpg$ - [F]\n" );
		same( 'details: our other rule is in already, so nothing more is lost', true, GuardNgin_Fixes::apply( 'webp-rule', 'automatic' )['ok'] );
	} finally {
		unlink( $above );
	}
	$code = file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-admin.php' );
	preg_match( "~foreach \( array\( ([^)]+) \) as .name \)~", $code, $m );
	preg_match_all( '~function ajax_(\w+)~', $code, $all );
	$on = explode( ', ', str_replace( "'", '', $m[1] ) );
	// lane quiet: an answer with a line of its own.
	preg_match_all( "~add_action\( 'wp_ajax_guardngin_(\w+)', array\( __CLASS__, 'ajax_~", $code, $own );
	$on = array_merge( $on, $own[1] );
	sort( $on );
	sort( $all[1] );
	same( 'details: every answer for the page is connected', $all[1], $on );
} );

rules( 'files of other processes', static function () {
	$up  = $GLOBALS['uploads'];
	$all = array( '.htaccess.gn-tmp' => 7200, '.htaccess.1.gn-tmp' => 7200, '.htaccess' . preg_replace( '~[0-9]~', 'a', GuardNgin_Rules::tail() ) => 7200, '.htaccess.2.gn-tmp' => 60, '.htaccess.old' => 7200, 'x.gn-tmp' => 7200 );
	foreach ( $all as $name => $age ) {
		file_put_contents( "$up/$name", 'x' );
		touch( "$up/$name", time() - $age );
	}
	same( 'temp: the rule is written', true, GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'] );
	same( 'temp: only an old leftover goes', array( '.htaccess', '.htaccess.2.gn-tmp', '.htaccess.gn-tmp', '.htaccess.old', 'a b.jpg', 'x.gn-tmp' ), array_values( array_diff( scandir( $up ), array( '.', '..' ) ) ) );
} );

rules( 'another program has uploads/.htaccess', static function () {
	$file = $GLOBALS['uploads'] . '/.htaccess';
	$F    = 'GuardNgin_Fixes';
	$was  = "Options -Indexes\n";
	htaccess( $was );
	$h = fopen( $file, 'rb' );
	flock( $h, LOCK_EX );
	$r = $F::apply( 'uploads-no-php', 'x' );
	same( 'locked: nothing is written, nothing waits, it can be tried again', array( false, true, $was, false ), array( $r['ok'], ! empty( $r['unsure'] ), htaccess(), get_option( GuardNgin_Rules::OPEN ) ) );
	flock( $h, LOCK_UN );
	fclose( $h );
	same( 'locked: then it works', true, $F::apply( 'uploads-no-php', 'x' )['ok'] );

	// Undo while it is locked: the rule stays, and the old content is not forgotten.
	$with = htaccess();
	$h    = fopen( $file, 'rb' );
	flock( $h, LOCK_EX );
	$r = GuardNgin_Rules::undo( 'php' );
	same( 'locked: Undo says it', array( false, 'uploads/.htaccess could not be written. Nothing was changed.', $with, false ), array( $r['ok'], $r['message'], htaccess(), get_option( GuardNgin_Rules::OPEN ) ) );

	// PHP was killed in a test, and another program has the file when the next request puts it back: later again.
	update_option( GuardNgin_Rules::OPEN, array( 'time' => time() - 1000, 'key' => 'k', 'was' => base64_encode( $was ), 'copy' => '' ) );
	GuardNgin_Rules::finish();
	same( 'locked: the way back waits', array( $with, 1, true ), array( htaccess(), get_option( GuardNgin_Rules::OPEN )['tries'], get_option( GuardNgin_Rules::OPEN )['next'] > time() ) );
	flock( $h, LOCK_UN );
	fclose( $h );
	update_option( GuardNgin_Rules::OPEN, array( 'next' => time() - 1 ) + get_option( GuardNgin_Rules::OPEN ) );
	GuardNgin_Rules::finish();
	same( 'locked: then it is as before', array( $was, false ), array( htaccess(), get_option( GuardNgin_Rules::OPEN ) ) );
} );

rules( 'folders with a name like a PHP file', static function () {
	$up = $GLOBALS['uploads'];
	mkdir( "$up/2026/12/shop.php", 0777, true );
	mkdir( "$up/my.php-guide" );
	mkdir( "$up/a.jpg" );
	touch( "$up/2026/12/x.php" );
	same( 'folders: found, files and other names not', array( '2026/12/shop.php' ), GuardNgin_Rules::folders() );
	GuardNgin_Rules::$most = 5;
	same( 'folders: found before the limit', array( '2026/12/shop.php' ), GuardNgin_Rules::folders() );
	GuardNgin_Rules::$most = 2;
	same( 'folders: too many is not "none"', null, GuardNgin_Rules::folders() );
	$i = GuardNgin_Check_Files::uploads_rule()[0];
	same( 'folders: too many, a person is asked', array( 'ask', true ), array( $i['status'], 0 === strpos( $i['confirm'], 'Uploads has too many folders' ) ) );
	same( 'folders: too many, never by itself', array( false, null ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'automatic' )['ok'], htaccess() ) );
	GuardNgin_Rules::$most = 5000;
	mkdir( "$up/sites/2/2026/12/x.php", 0777, true );
	same( 'folders: a site of a network too', true, in_array( 'sites/2/2026/12/x.php', GuardNgin_Rules::folders(), true ) );
	rmdir( "$up/sites/2/2026/12/x.php" );
	$i = GuardNgin_Check_Files::uploads_rule()[0];
	same( 'folders: a person is asked, with the name', array( 'ask', 'uploads-no-php', 2 ), array( $i['status'], $i['fix'], substr_count( $i['detail'] . $i['confirm'], '2026/12/shop.php' ) ) );
	same( 'folders: never by itself', array( false, null ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'automatic' )['ok'], htaccess() ) );
	same( 'folders: after a click', array( true, array( 'php' ) ), array( GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'], GuardNgin_Rules::here() ) );
	same( 'folders: and then it stays red', array( 'ask', '', 'hosting' ), uploads_point() );
	rmdir( "$up/2026/12/shop.php" );
	same( 'folders: gone, all is well', 'ok', uploads_point()[0] );
} );

/** Run a fix and say how long it waited. @return array ok, message, seconds */
function patience( $fix, $by = 'automatic' ) {
	$from = $GLOBALS['slept'];
	$r    = GuardNgin_Fixes::apply( $fix, $by );
	return array( $r['ok'], $r['message'], $GLOBALS['slept'] - $from );
}

webp_rules( 'a server that needs some seconds for a new file', static function () {
	slow_server( 6 );
	list( $ok, $say, $time ) = patience( 'webp-rule' );
	same( 'slow: it waits, and the rule stays', array( true, array( 'webp' ), 'yes', true ), array( $ok, GuardNgin_Rules::here(), GuardNgin_Rules::sending(), $time >= 5 && $time <= 7 ) );
	same( 'slow: nothing waits after a rule that works', false, GuardNgin_Rules::settling() );
	list( $ok, $say, $time ) = patience( 'uploads-no-php' );
	same( 'slow: the rule for PHP too', array( true, array( 'php', 'webp' ), true ), array( $ok, GuardNgin_Rules::here(), $time >= 5 && $time <= 7 ) );
	// Out by a person. The website still refuses PHP for some seconds: that is not "a rule is there".
	$log = GuardNgin_Fixes::log();
	GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'slow: right after Undo the check gives no answer yet', null, GuardNgin_Check_Files::uploads_rule() );
	same( 'slow: and then the right one', array( 'ask', 'uploads-no-php', '' ), uploads_point() );
	GuardNgin_Fixes::apply( 'uploads-no-php', 'x' );
	$log = GuardNgin_Fixes::log();
	GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'slow: a click right after Undo writes it again', array( true, array( 'php', 'webp' ) ), array( patience( 'uploads-no-php', 'x' )[0], GuardNgin_Rules::here() ) );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'slow: the pictures after Undo', array( 'pictures-rule', 'info', 'webp-rule', '' ), webp_point() );
} );

webp_rules( 'a server that never follows, or much too late', static function () {
	slow_server( 40 );
	list( $ok, $say, $time ) = patience( 'webp-rule' );
	same( 'late: it gives up after about 12 seconds, and nothing stays', array( false, null, 'server', true ), array( $ok, htaccess(), GuardNgin_Rules::why_not( 'webp' ), $time >= 11 && $time <= 14 ) );
	$wait = patience( 'uploads-no-php' );
	same( 'late: the rule for PHP the same, also right after the other one', array( false, null, true ), array( $wait[0], htaccess(), $wait[2] <= GuardNgin_Rules::LIMIT ) );
	unset( $GLOBALS['slow'] );
	server( 'error' );
	$GLOBALS['slept'] += GuardNgin_Rules::SLOW;
	same( 'late: a server that fails with the rule is not left like that for 12 seconds', 0, (int) patience( 'webp-rule' )[2] );
} );

webp_rules( 'the request is old already', static function () {
	// The server stops PHP after 30 seconds. WordPress and other timers can have used some before the fix begins.
	$until = new ReflectionProperty( 'GuardNgin_Rules', 'until' );
	PHP_VERSION_ID < 80100 && $until->setAccessible( true );
	$real = $GLOBALS['server'];
	$has  = static function ( $seconds ) use ( $real, $until ) {
		$out               = 0;
		$GLOBALS['server'] = static function ( $url, $args ) use ( $real, $until, &$out ) {
			$out = $out ? $out : round( $until->getValue() - GuardNgin_Rules::$clock[0]() );
			return $real( $url, $args );
		};
		slow_server( 40 );
		GuardNgin_Job::$from = $seconds ? GuardNgin_Rules::now() - $seconds : null;
		$ok                  = patience( 'webp-rule' )[0];
		GuardNgin_Job::$from = null;
		$GLOBALS['server']   = $real;
		$GLOBALS['slept']   += GuardNgin_Rules::SLOW; // Else the next one waits first: the file was changed a moment ago.
		unset( $GLOBALS['slow'] );
		return array( $ok, $out, htaccess() );
	};
	same( 'old request: less time, never less than a test needs, and nothing stays', array( array( false, 25.0, null ), array( false, 20.0, null ), array( false, 15.0, null ) ), array( $has( 0 ), $has( 6 ), $has( 20 ) ) );
	slow_server( 2 );
	GuardNgin_Job::$from = GuardNgin_Rules::now() - 11;
	same( 'old request: a server that is quick enough', array( true, array( 'webp' ) ), array( patience( 'webp-rule' )[0], GuardNgin_Rules::here() ) );
	GuardNgin_Job::$from = null;
	unset( $GLOBALS['slow'] );
} );

webp_rules( 'no time left for the wait', static function () {
	slow_server( 6 );
	$real              = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real ) {
		$GLOBALS['slept'] += null === htaccess() ? 7 : 0;
		return $real( $url, $args );
	};
	list( $ok, , $time ) = patience( 'webp-rule' );
	same( 'no time: that says nothing about the server', array( false, null, '', '', true ), array( $ok, htaccess(), GuardNgin_Rules::why_not( 'webp' ), GuardNgin_Rules::sending(), $time <= GuardNgin_Rules::LIMIT + 3 ) );
} );

webp_rules( 'a visitor and a dead PHP during the long wait', static function () {
	slow_server( 40 );
	htaccess( "# mine\n" );
	$seen              = array();
	$GLOBALS['during'] = static function () use ( &$seen ) {
		if ( GuardNgin_Rules::here() ) {
			GuardNgin_Rules::finish();
			$seen[] = GuardNgin_Rules::here();
			$seen['keep'] = array( htaccess(), get_option( GuardNgin_Rules::OPEN ) );
		}
	};
	patience( 'webp-rule' );
	unset( $GLOBALS['during'] );
	$keep = $seen['keep'];
	unset( $seen['keep'] );
	same( 'wait: a visitor does not take the rule out while it is tested', array( array( 'webp' ) ), array_values( array_unique( $seen, SORT_REGULAR ) ) );
	same( 'wait: many questions', true, count( $seen ) > 10 );
	// PHP dies in the last second of the wait.
	htaccess( $keep[0] );
	update_option( GuardNgin_Rules::OPEN, $keep[1] );
	$GLOBALS['slept'] += GuardNgin_Rules::WAIT + 1;
	GuardNgin_Rules::finish();
	same( 'wait: after a dead PHP the next visitor puts it back', array( "# mine\n", false ), array( htaccess(), get_option( GuardNgin_Rules::OPEN ) ) );
} );

/** The block as versions 1.1 to 1.3.0 wrote it. */
function block_130( $rules = array( 'webp' ) ) {
	return "# BEGIN GuardNgin\n" . implode( "\n", array_diff( GuardNgin_Rules::lines( $rules ), GuardNgin_Rules::TYPE ) ) . "\n# END GuardNgin\n";
}

webp_rules( 'a server that remembers the type', static function () {
	$copy             = $GLOBALS['uploads'] . '/2026/a b.jpg.webp';
	$ask              = static function ( $accept, $name = '2026/a b.jpg' ) {
		$r = $GLOBALS['server']( 'https://www.example.com/wp-content/uploads/' . rawurlencode( $name ), array( 'headers' => array( 'Accept' => $accept ) ) );
		return $r['headers']['content-type'] . ' ' . ( 'RIFF' === substr( $r['body'], 0, 4 ) ? 'copy' : 'picture' );
	};
	$GLOBALS['types'] = array();
	same( 'type: the rule stays', array( true, array( 'webp' ) ), array( patience( 'webp-rule' )[0], GuardNgin_Rules::here() ) );
	foreach ( array( 'old browser first' => array( 'image/png', 'image/webp', 'image/png' ), 'new browser first' => array( 'image/webp', 'image/png', 'image/webp' ) ) as $n => $order ) {
		$GLOBALS['types'] = array();
		$got              = array_map( $ask, $order );
		same( "type: $n, the copy is called webp", array( 'image/webp copy' ), array_values( array_unique( preg_grep( '~copy~', $got ) ) ) );
	}
	same( 'type: a picture without a copy', 'image/jpeg picture', $ask( 'image/webp', 'a b.jpg' ) );
	// The older lines on such a server.
	unlink( $copy );
	picture( '2026/a b.jpg' );
	GuardNgin_Pictures::webp( $GLOBALS['uploads'] . '/2026/a b.jpg' );
	$was = "Options -Indexes\r\n" . block_130( array( 'php', 'webp' ) );
	htaccess( $was );
	$GLOBALS['types'] = array( '2026/a b.jpg' => 'image/jpeg' );
	update_option( GuardNgin_Rules::STATE, array( 'sends' => 'yes' ) );
	same( 'type: the older lines are found', array( 'pictures-rule', 'fix', 'webp-rule', '' ), webp_point() );
	slow_server( 6 );
	$r = patience( 'webp-rule' );
	same( 'type: the newer lines come by themselves', array( true, str_replace( "Vary Accept\n</FilesMatch>\n", "Vary Accept\n</FilesMatch>\n" . implode( "\n", GuardNgin_Rules::TYPE ) . "\n", $was ), 'yes', false ), array( $r[0], htaccess(), GuardNgin_Rules::sending(), GuardNgin_Rules::is_behind() ) );
	same( 'type: and all is well', array( 'pictures-rule', 'ok', '', '' ), webp_point() );
	$log = GuardNgin_Fixes::log();
	same( 'type: this step has no Undo of its own', false, GuardNgin_Fixes::undo( end( $log )['key'] )['ok'] );
} );

webp_rules( 'the newer lines do not work', static function () {
	GuardNgin_Pictures::webp( $GLOBALS['uploads'] . '/2026/a b.jpg' );
	$was = str_replace( array( '(/|$)', '(?i)' ), array( '$', '' ), block_130( array( 'php', 'webp' ) ) );
	htaccess( $was );
	$GLOBALS['types']  = array( '2026/a b.jpg' => 'image/jpeg' );
	$real              = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real ) {
		return strpos( (string) htaccess(), 'Header set Content-Type' ) ? array( 'code' => 500, 'headers' => array(), 'body' => '' ) : $real( $url, $args );
	};
	$r = patience( 'webp-rule' );
	same( 'newer: the older lines are back, byte by byte', array( false, $was, 'The newer lines for WebP copies do not work here. The lines from before are back.' ), array( $r[0], htaccess(), $r[1] ) );
	same( 'newer: the copies still count, and it is not tried every night', array( array( 'pictures-rule', 'ok', '', '' ), 'yes', '' ), array( webp_point(), GuardNgin_Rules::sending(), GuardNgin_Rules::why_not( 'webp' ) ) );
	same( 'newer: a click does not take the older lines out', array( false, $was, 'yes' ), array( patience( 'webp-rule', 'x' )[0], htaccess(), GuardNgin_Rules::sending() ) );
	$GLOBALS['server'] = $real;
	$GLOBALS['types']  = array( '2026/a b.jpg' => 'image/jpeg' );
	delete_option( GuardNgin_Rules::STATE );
	same( 'newer: lines by hand keep their own way to write it', array( true, true, array( 'php', 'webp' ), 2 ), array( patience( 'webp-rule' )[0], GuardNgin_Rules::is_older(), GuardNgin_Rules::here(), preg_match_all( '~^Header set Content-Type~m', htaccess() ) ) );
	// Not one of our older blocks: somebody else has written in it.
	htaccess( str_replace( '# END', "Header set X 1\n# END", $was ) );
	same( 'newer: not when somebody else has lines there', false, GuardNgin_Rules::is_behind() );
	htaccess( $was );
	server( 'ignore' );
	same( 'newer: older lines that the server does not follow go out as before', array( false, array( 'php' ) ), array( patience( 'webp-rule' )[0], GuardNgin_Rules::here() ) );
} );

webp_rules( 'a picture without a copy is called webp', static function () {
	attachment( 7, 'a b.jpg' );
	$real              = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real ) {
		$r = $real( $url, $args );
		if ( strpos( (string) htaccess(), 'Header set' ) && strpos( $url, 'uploads/a' ) ) {
			$r['headers']['content-type'] = 'image/webp';
		}
		return $r;
	};
	same( 'plain: then the rule does not stay', array( false, null ), array( patience( 'webp-rule' )[0], htaccess() ) );
} );

webp_rules( 'after the update to 1.3.1', static function () {
	$S                     = 'GuardNgin_Schedule';
	$GLOBALS['stub_admin'] = true;
	$start                 = static function ( $version, $state ) use ( $S ) {
		update_option( $S::VERSION, $version );
		update_option( $S::LAST, array( 'weekly' => time(), 'daily' => time() ) );
		update_option( GuardNgin_Rules::STATE, $state );
		update_option( GuardNgin_Watch::OPTION, array( 'x' => 1 ) );
		$GLOBALS['cron'] = array();
		$S::upgrade();
		$soon = wp_next_scheduled( $S::HOOK ) < time() + 601;
		return array( GuardNgin_Rules::why_not( 'php' ), GuardNgin_Rules::why_not( 'webp' ), GuardNgin_Rules::sending(), $soon || 'daily' !== $S::kind() ? ( $soon ? '' : 'late ' ) . $S::kind() : 'daily' );
	};
	$no                    = array( 'why' => 'server', 'time' => time() - 5 );
	same( 'update: "server" is forgotten, and the next round is a complete one', array( '', '', '', 'weekly' ), $start( '1.3.0', array( 'php' => $no, 'webp' => $no, 'sends' => 'no' ) ) );
	same( 'update: the timer writes the rule then', array( 'pictures-rule', 'fix', 'webp-rule', '' ), webp_point() );
	$S::ended( 'weekly' );
	same( 'update: only one complete round', array( 'daily', array( 'weekly', 'daily' ) ), array( $S::kind(), array_keys( get_option( $S::LAST ) ) ) );
	same( 'update: a later update does not try again', array( 'server', 'server', 'no', 'daily' ), $start( '1.3.1', array( 'php' => $no, 'webp' => $no, 'sends' => 'no' ) ) );
	foreach ( array( 'undone', 'cdn', 'cache' ) as $why ) {
		same( "update: $why stays", array( '', $why, 'no', 'daily' ), $start( '1.3.0', array( 'webp' => array( 'why' => $why ) + $no, 'sends' => 'no' ) ) );
	}
	same( 'update: all is well, so no complete round', array( '', '', 'yes', 'daily' ), $start( '1.3.0', array( 'sends' => 'yes' ) ) );
	htaccess( block_130() );
	GuardNgin_Pictures::webp( $GLOBALS['uploads'] . '/2026/a b.jpg' );
	$run = static function () use ( $S ) {
		$GLOBALS['cron'] = array();
		$S::start();
		return array( $S::kind(), wp_next_scheduled( $S::HOOK ) < time() + 60, (bool) $S::last( 'look' ), (bool) get_option( GuardNgin_Runner::ROUND ) );
	};
	same( 'update: older lines, only a look is planned', array( '', '', 'yes', 'daily' ), $start( '1.2.1', array( 'sends' => 'yes' ) ) );
	same( 'update: the look is planned', array( true, true ), array( (bool) $S::last( 'look' ), wp_next_scheduled( $S::HOOK ) < time() + 601 ) );
	same( 'update: they work, so no round', array( 'daily', false, false, false ), $run() );
	$GLOBALS['types'] = array( '2026/a b.jpg' => 'image/jpeg' );
	$start( '1.3.0', array( 'sends' => 'yes' ) );
	same( 'update: they fail, so a complete round comes at once', array( 'weekly', true, false, false ), $run() );
} );

webp_rules( 'an older block on a slow server', static function () {
	GuardNgin_Pictures::webp( $GLOBALS['uploads'] . '/2026/a b.jpg' );
	attachment( 7, 'a b.jpg' );
	$was  = "Options -Indexes\r\n" . block_130( array( 'php', 'webp' ) );
	$real = $GLOBALS['server'];
	$new  = 'Header set Content-Type image/webp env=GNWEBP';
	$bad  = array(
		'500' => static function ( $r ) {
			return array( 'code' => 500, 'headers' => array(), 'body' => '' );
		},
		'env' => static function ( $r ) {
			$r['headers']['content-type'] = 'image/webp';
			return $r;
		},
	);
	// It works: nothing is written, whatever the newer lines would do here.
	foreach ( $bad as $name => $change ) {
		foreach ( array( false, true ) as $mixed ) {
			htaccess( $was );
			delete_option( GuardNgin_Rules::STATE );
			unset( $GLOBALS['types'] );
			$mixed && $GLOBALS['types'] = array( '2026/a b.jpg' => 'image/jpeg' );
			$GLOBALS['server'] = static function ( $url, $args ) use ( $real, $change, $new ) {
				$r = $real( $url, $args );
				return isset( $GLOBALS['slow'] ) && strpos( $GLOBALS['slow']['text'], $new ) ? $change( $r ) : $r;
			};
			slow_server( 6 );
			$writes = 0;
			if ( ! $mixed ) {
				same( "older $name: it works, so the check is quiet", array( 'pictures-rule', 'ok', '', '' ), webp_point() );
				$GLOBALS['during'] = static function () use ( &$writes, $was ) {
					$writes += htaccess() === $was ? 0 : 1;
				};
			}
			$r = patience( 'webp-rule' );
			unset( $GLOBALS['during'] );
			same( "older $name: " . ( $mixed ? 'new lines that do harm go out again' : 'it stays as it is' ), array( ! $mixed, $was, 0 ), array( $r[0], htaccess(), $writes ) );
			foreach ( array( 30, 30 ) as $wait ) {
				GuardNgin_Rules::$clock[1]( $wait );
				$r = $GLOBALS['server']( 'https://www.example.com/wp-content/uploads/a%20b.jpg', array( 'headers' => array( 'Accept' => 'image/webp' ) ) );
			}
			same( "older $name: later a picture is a picture", array( 200, 'image/jpeg' ), array( $r['code'], $r['headers']['content-type'] ) );
		}
	}
	// The older lines answer right now and then: that is no proof of the new ones.
	htaccess( $was );
	delete_option( GuardNgin_Rules::STATE );
	unset( $GLOBALS['types'] );
	$asked             = 0;
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real, $bad, $new, &$asked ) {
		$r = $real( $url, $args );
		if ( strpos( $GLOBALS['slow']['text'], $new ) ) {
			return $bad['500']( $r );
		}
		if ( ++$asked < 4 && 'RIFF' === substr( $r['body'], 0, 4 ) ) {
			$r['headers']['content-type'] = 'image/jpeg';
		}
		return $r;
	};
	slow_server( 6 );
	same( 'older: a good answer of the old lines proves nothing', array( false, $was ), array( patience( 'webp-rule' )[0], htaccess() ) );
	// The rule for PHP comes beside an older block, or goes: the lines for the copies stay.
	$GLOBALS['server'] = $real;
	htaccess( block_130() );
	delete_option( GuardNgin_Rules::STATE );
	slow_server( 6 );
	same( 'older: the rule for PHP leaves its lines alone', array( true, block_130( array( 'php', 'webp' ) ) ), array( patience( 'uploads-no-php' )[0], htaccess() ) );
	$log = GuardNgin_Fixes::log();
	GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'older: Undo of it too', block_130(), htaccess() );
} );

webp_rules( 'an older block, and answers that say little', static function () {
	GuardNgin_Pictures::webp( $GLOBALS['uploads'] . '/2026/a b.jpg' );
	$was  = block_130();
	$real = $GLOBALS['server'];
	htaccess( $was );
	$GLOBALS['types'] = array( '2026/a b.jpg' => 'image/webp' );
	same( 'older: an old browser gets the picture, called webp', array( 'pictures-rule', 'fix', 'webp-rule', '' ), webp_point() );
	unset( $GLOBALS['types'] );
	// The plain address gives no answer.
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real ) {
		return strpos( $url, '?' ) ? $real( $url, $args ) : new WP_Error( 'x', 'cURL error 28: timed out' );
	};
	$r = patience( 'webp-rule' );
	same( 'older: half a test is no test', array( false, 'It could not be tested on the website. The rule is still in uploads/.htaccess.', $was ), array( $r[0], $r[1], htaccess() ) );
} );

rules( 'the server reads the new file in the middle of the test', static function () {
	$real              = $GLOBALS['server'];
	$asked             = 0;
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real, &$asked ) {
		if ( ! htaccess() ) {
			return $real( $url, $args );
		}
		// The first question for a PHP file is the first one that sees the rule. Pictures break with it.
		$php    = false !== strpos( $url, '.php' );
		$asked += $php ? 1 : 0;
		return array( 'code' => $php ? 403 : ( $asked ? 500 : 200 ), 'headers' => array(), 'body' => '' );
	};
	same( 'middle: a picture that opened before the rule proves nothing', array( false, null ), array( patience( 'uploads-no-php' )[0], htaccess() ) );
} );

webp_rules( 'it could not be tested, again and again', static function () {
	server( 'silent' );
	$see = static function () {
		$GLOBALS['stub_admin'] = true;
		ob_start();
		include GUARDNGIN_DIR . 'admin/tab-history.php';
		$events = array_filter( GuardNgin_Events::all( 0, 100 ), static function ( $e ) {
			return 'fix' === $e['type'];
		} );
		return array( substr_count( ob_get_clean(), 'It could not be tested' ), count( $events ), count( GuardNgin_Fixes::log() ) );
	};
	patience( 'webp-rule' );
	$one = $see();
	patience( 'webp-rule' );
	patience( 'webp-rule' );
	same( 'again: one event, and all tries in the log', array( $one[1], 1, 3 ), array( $see()[1], $one[1], $see()[2] ) );
	same( 'again: nothing more on the History tab', array( $one[0], true ), array( $see()[0], $one[0] > 0 ) );
	patience( 'webp-rule', 'x' );
	same( 'again: a click has its line', 2, $see()[1] );
	server( 'follow' );
	patience( 'webp-rule' );
	same( 'again: and the success too', 3, $see()[1] );
} );

group( 'a fix late in a request', static function () {
	$R     = 'GuardNgin_Runner';
	$clock = new ReflectionProperty( 'GuardNgin_Job', 'clock' );
	PHP_VERSION_ID < 80100 && $clock->setAccessible( true );
	$t = 'GuardNgin_Tools';
	update_option( $R::RESULTS, array( 'pictures' => array( 'time' => time(), 'seconds' => 1, 'items' => array( $t::item( 'pictures-rule', 'fix', 'x', '', 'webp-rule' ) ) ) ) );
	update_option( $R::ROUND, array( 'todo' => array(), 'stage' => 'check', 'again' => array(), 'start' => time() ) );
	$clock->setValue( null, array( microtime( true ) - 6, 10 ) );
	$done = $R::work();
	same( 'late fix: it waits for a request of its own', array( false, array() ), array( $done, GuardNgin_Fixes::log() ) );
	$clock->setValue( null, null );
	$R::work();
	same( 'late fix: which does it', 1, count( GuardNgin_Fixes::log() ) );
} );
