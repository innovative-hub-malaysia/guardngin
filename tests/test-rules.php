<?php
/**
 * The two rules in uploads/.htaccess, with a small web server that reads that file as Apache does.
 *
 * @package GuardNgin
 */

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
		$text            = is_file( $GLOBALS['uploads'] . '/.htaccess' ) ? file_get_contents( $GLOBALS['uploads'] . '/.htaccess' ) : '';
		$say             = static function ( $code, $body = '', $type = 'text/html' ) {
			return array( 'code' => $code, 'headers' => array( 'content-type' => $type ), 'body' => $body );
		};
		if ( isset( $GLOBALS['during'] ) ) {
			$GLOBALS['during']( $text );
		}
		if ( 'dead' === $how && $text ) {
			return new WP_Error( 'x', 'cURL error 28: timed out' );
		}
		if ( 'error' === $how && $text ) {
			return $say( 500 );
		}
		if ( 'follow' === $how && strpos( $text, '[F,L,NC]' ) && preg_match( '~\.(php[0-9]?|phtml|phar)$~i', $name ) ) {
			return $say( 403 );
		}
		if ( 'closed' === $how ) {
			return $say( 403 );
		}
		if ( 'follow' === $how && strpos( $text, 'T=image/webp' ) && false !== strpos( $args['headers']['Accept'], 'image/webp' ) && preg_match( '~\.(png|jpe?g)$~i', $name ) && is_file( "$file.webp" ) ) {
			return $say( 200, file_get_contents( "$file.webp" ), 'image/webp' );
		}
		return is_file( $file ) ? $say( 200, file_get_contents( $file ), 'image/jpeg' ) : $say( 404 );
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
	mkdir( $GLOBALS['uploads'] );
	file_put_contents( $GLOBALS['uploads'] . '/a b.jpg', 'the picture' );
	$GLOBALS['postmeta'] = array();
	$GLOBALS['posts']    = array();
	attachment( 5, 'a b.jpg' );
	server( 'follow' );
	group( "rules $name", $run );
	unset( $GLOBALS['server'], $GLOBALS['during'], $GLOBALS['main_site'] );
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
	$i = GuardNgin_Tools::place( array( 'items' => GuardNgin_Check_Files::uploads_rule() ) )['items'][0];
	return array( $i['status'], $i['fix'], isset( $i['where'] ) ? $i['where'] : '' );
}

// The block that works on a real website, written by hand.
const BY_HAND = <<<'HTACCESS'
# BEGIN GuardNgin
# No PHP file may open in uploads
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule \.(php[0-9]?|phtml|phar)$ - [F,L,NC]
# Send the WebP copy (picture.jpg.webp) when it exists and the browser can read it
RewriteCond %{HTTP_ACCEPT} image/webp
RewriteCond %{REQUEST_FILENAME}.webp -f
RewriteRule \.(png|jpe?g)$ %{REQUEST_URI}.webp [T=image/webp,E=GNWEBP:1,L,NC]
</IfModule>
<IfModule mod_headers.c>
<FilesMatch "\.(png|jpe?g|webp)$">
Header append Vary Accept
</FilesMatch>
</IfModule>
AddType image/webp .webp
# END GuardNgin

HTACCESS;
same( 'rules the same lines as by hand', BY_HAND, "# BEGIN GuardNgin\n" . implode( "\n", GuardNgin_Rules::lines( array( 'php', 'webp' ) ) ) . "\n# END GuardNgin\n" );

rules( 'php works', static function () {
	$other = "# mine\r\nOptions -Indexes\r\n";
	htaccess( $other );
	same( 'rules php missing', array( 'fix', 'uploads-no-php', '' ), uploads_point() );
	same( 'rules php not by itself', null, ( static function () {
		update_option( 'guardngin_results', array( 'files' => array( 'items' => GuardNgin_Check_Files::uploads_rule() ) ) );
		return GuardNgin_Fixes::next();
	} )() );
	same( 'rules php written', true, GuardNgin_Fixes::apply( 'uploads-no-php', 'x' )['ok'] );
	same( 'rules php only this rule, others stay', array( array( 'php' ), true, false ), array( GuardNgin_Rules::here(), 0 === strpos( htaccess(), "# mine\nOptions -Indexes\n" ), get_option( GuardNgin_Rules::OPEN ) ) );
	same( 'rules php found', array( 'ok', '', '' ), uploads_point() );
	$key = GuardNgin_Fixes::log()[0]['key'];
	same( 'rules php undo', array( true, "# mine\nOptions -Indexes" ), array( GuardNgin_Fixes::undo( $key )['ok'], trim( htaccess() ) ) );
	same( 'rules php undo once', false, GuardNgin_Fixes::undo( $key )['ok'] );
	same( 'rules php can be set again', array( 'fix', 'uploads-no-php', '' ), uploads_point() );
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
