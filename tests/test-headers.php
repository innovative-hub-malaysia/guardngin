<?php
/**
 * The lines in the .htaccess of the public folder, the file in wp-includes, and old logins. With a small web server that
 * reads the .htaccess of every folder on the way, as Apache does.
 *
 * @package GuardNgin
 */

foreach ( array(
	'set_url_scheme'       => 'return preg_replace( "~^\w+://~", $b . "://", $a );',
	'includes_url'         => 'return "https://www.example.com/wp-includes/" . $a;',
	'wp_login_url'         => 'return "https://www.example.com/wp-login.php";',
	'get_posts'            => 'return isset( $GLOBALS["pages"] ) ? $GLOBALS["pages"] : array();',
	'get_user_by'          => 'return (object) array( "ID" => (int) $b );',
	'get_super_admins'     => 'return isset( $GLOBALS["supers"] ) ? $GLOBALS["supers"] : array();',
	'wp_get_session_token' => 'return "token of now";',
	'wp_roles'             => 'return (object) array( "roles" => array( "administrator" => array( "capabilities" => array( "manage_options" => true ) ), "editor" => array( "capabilities" => array( "edit_posts" => true ) ) ) );',
) as $name => $code ) {
	if ( ! function_exists( $name ) ) {
		eval( "function $name( \$a = null, \$b = null ) { $code }" );
	}
}

/** What the server is like: how (ok, off, refuse, broken), php, own (its own HSTS), slow, web (code after a change). */
$W = array();

/**
 * A .htaccess as the server follows it: with "slow" a changed one counts only after so many seconds.
 *
 * @param string $file Path.
 * @return string
 */
function served( $file ) {
	global $W;
	$text = is_file( $file ) ? file_get_contents( $file ) : '';
	if ( empty( $W['slow'] ) || strpos( $file, 'guardngin-try' ) ) {
		return $text;
	}
	$now = GuardNgin_Htaccess::now();
	$W['seen'] += array( $file => array( 'text' => $text, 'next' => $text, 'since' => $now ) );
	$s = &$W['seen'][ $file ];
	if ( $s['next'] !== $text ) {
		$s['next']  = $text;
		$s['since'] = $now;
	}
	if ( $now - $s['since'] >= $W['slow'] ) {
		$s['text'] = $text;
	}
	return $s['text'];
}

/** The website. */
function website( $url, $args ) {
	global $W;
	$W['asked'][] = $url;
	if ( isset( $W['during'] ) ) {
		$W['during']( $url );
	}
	$path = strpos( $url, '?p=7' ) ? '/page/' : parse_url( $url, PHP_URL_PATH );
	$say  = static function ( $code, $body = '', $headers = array() ) {
		return array( 'code' => $code, 'headers' => $headers, 'body' => $body );
	};
	if ( ! empty( $W['dead'] ) ) {
		return new WP_Error( 'x', $W['dead'] );
	}
	if ( 0 === strpos( $url, 'http://' ) ) {
		return empty( $W['plain'] ) ? $say( 301, '', array( 'Location' => 'https://www.example.com/' ) ) : $say( 200, 'plain' );
	}
	// Which file is it? The rest of the path after a PHP file does not count.
	$rel  = 0 === strpos( $path, '/wp-content/uploads/' ) ? null : ltrim( $path, '/' );
	$file = null === $rel ? $GLOBALS['uploads'] . substr( $path, 19 ) : ABSPATH . $rel;
	$info = preg_match( '~^(.*?\.php)/.*$~', $file, $m );
	$file = $info ? $m[1] : $file;
	$text = served( ABSPATH . '.htaccess' );
	$near = null === $rel || 0 === strpos( $rel, 'wp-includes/' ) ? served( ( null === $rel ? dirname( $file ) : ABSPATH . 'wp-includes' ) . '/.htaccess' ) : '';
	$all  = 'off' === $W['how'] ? '' : $text . "\n" . $near;
	if ( ( 'refuse' === $W['how'] && preg_match( '~^(Header|Require) ~m', $all ) ) || ( 'broken' === $W['how'] && false !== strpos( $text, 'GuardNgin headers' ) ) || preg_match( '~^(<<<|broken)~m', $all ) ) {
		return $say( 500, 'Internal Server Error' );
	}
	if ( preg_match( '~<FilesMatch "([^"]+)">\s*<IfModule mod_authz_core.c>\s*Require all denied~', $all, $m ) && preg_match( '~' . $m[1] . '~', basename( $file ) ) ) {
		return $say( 403 );
	}
	if ( ! empty( $W['rule'] ) && ! $info && preg_match( '~^wp-includes/.*\.php$~', (string) $rel ) ) {
		return $say( 403 ); // A rule in the public folder that forgets name.php/x.
	}
	$php     = '.php' === substr( $file, -4 ) || in_array( $path, array( '/', '/page/' ), true );
	$headers = $php && $W['php'] ? array( 'X-Powered-By' => $W['php'] ) : array();
	if ( ! empty( $W['own'] ) ) {
		$headers['Strict-Transport-Security'] = $W['own'];
	}
	preg_match_all( '~^Header (?:always )?(set|unset) (\S+)(?: "?([^"\n]*)"?)?$~m', str_replace( "\r", '', $all ), $m, PREG_SET_ORDER );
	foreach ( 'no-module' === $W['how'] ? array() : $m as $h ) {
		unset( $headers[ $h[2] ] );
		if ( 'set' === $h[1] ) {
			$headers[ $h[2] ] = 'Strict-Transport-Security' === $h[2] && ! empty( $W['own'] ) ? array( $W['own'], $h[3] ) : $h[3];
		}
	}
	if ( isset( $W['codes'][ $path ] ) && $all !== $W['first'] ) {
		return $say( $W['codes'][ $path ], 'x', $headers );
	}
	if ( in_array( $path, array( '/', '/page/', '/wp-login.php' ), true ) ) {
		return $say( 200, '<title>' . ( isset( $W['title'] ) ? $W['title'] : 'Home' ) . '</title>', $headers );
	}
	if ( $info && ! empty( $W['no_info'] ) ) {
		return $say( 404 );
	}
	return is_file( $file ) ? $say( 200, '.php' === substr( $file, -4 ) ? ( strpos( $file, 'tinymce' ) ? 'the editor' : '' ) : file_get_contents( $file ), $headers ) : $say( 404 );
}

/** The .htaccess of a normal website, with rules of WP Rocket and WordPress. */
const ROOT = "# BEGIN WP Rocket v3\n<IfModule mod_headers.c>\nFileETag None\n</IfModule>\n# END WP Rocket\n\n# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\n</IfModule>\n# END WordPress\n";

/** The root file. */
function root( $text = false ) {
	false === $text || file_put_contents( ABSPATH . '.htaccess', $text );
	clearstatcache();
	return is_file( ABSPATH . '.htaccess' ) ? file_get_contents( ABSPATH . '.htaccess' ) : null;
}

/** The fake for $GLOBALS['wpdb'] with logins: id => array( umeta_id, text ). */
class Login_Db extends Fake_Db {
	public $tokens = array();
	public $before = null;
	public $hidden = array();
	public $n      = 0;
	public function get_col( $q ) {
		$this->last_error = 'people' === $this->broken ? 'gone' : '';
		return is_array( $q ) && strpos( $q[0], 'DISTINCT user_id' ) ? array_map( 'strval', array_diff( array_keys( $this->tokens ), $this->hidden ) ) : parent::get_col( $q );
	}
	public function get_results( $q = null ) {
		if ( is_array( $q ) && strpos( $q[0], 'session_tokens' ) ) {
			$id = $q[1][0];
			return isset( $this->tokens[ $id ] ) ? array( (object) array( 'umeta_id' => (string) ( 100 + $id ), 'meta_value' => $this->tokens[ $id ] ) ) : array();
		}
		return parent::get_results( $q );
	}
	public function query( $q ) {
		if ( is_array( $q ) && strpos( $q[0], 'umeta_id = %d' ) ) {
			++$this->n;
			if ( $this->before ) {
				call_user_func( $this->before, $this );
			}
			list( $new, $row, $old ) = $q[1];
			if ( ! strpos( $q[0], 'AS BINARY' ) || $this->tokens[ $row - 100 ] !== $old ) {
				return 0;
			}
			$this->tokens[ $row - 100 ] = $new;
			return 1;
		}
		return parent::query( $q );
	}
}

/**
 * One group on a fresh website.
 *
 * @param string   $name Group.
 * @param callable $run  Tests.
 */
function site( $name, $run ) {
	$keep = array( isset( $GLOBALS['uploads'] ) ? $GLOBALS['uploads'] : null, $GLOBALS['wpdb'], isset( $GLOBALS['main_site'] ) ? $GLOBALS['main_site'] : null );
	$GLOBALS['uploads'] = ABSPATH . 'wp-content/uploads-headers';
	foreach ( array( $GLOBALS['uploads'], ABSPATH . 'wp-includes/js/jquery', ABSPATH . 'wp-includes/js/tinymce' ) as $dir ) {
		is_dir( $dir ) || mkdir( $dir, 0777, true );
	}
	foreach ( array( 'version.php', 'js/jquery/jquery.min.js', 'js/tinymce/wp-tinymce.php' ) as $f ) {
		file_put_contents( ABSPATH . "wp-includes/$f", 'content' );
	}
	root( ROOT );
	$GLOBALS['W']         = array( 'how' => 'ok', 'php' => 'PHP/8.1.2', 'seen' => array(), 'asked' => array(), 'first' => ROOT . "\n" );
	$GLOBALS['days']      = 60;
	$GLOBALS['main_site'] = true;
	$GLOBALS['wpdb']      = new Fake_Db();
	$GLOBALS['pages']     = array( 7 );
	$GLOBALS['server']    = 'website';
	GuardNgin_Headers::$days = static function () {
		return $GLOBALS['days'];
	};
	group(
		"headers: $name",
		static function () use ( $run ) {
			$_SERVER['SERVER_SOFTWARE'] = 'Apache';
			$run();
		}
	);
	same( "headers: $name: nothing is left behind", array(), array_merge( (array) glob( ABSPATH . '.htaccess.*' ), (array) glob( ABSPATH . 'wp-includes/.htaccess.*' ), (array) glob( $GLOBALS['uploads'] . '/*' ) ) );
	GuardNgin_Headers::$days = null;
	unset( $GLOBALS['server'], $GLOBALS['pages'] );
	wipe( $GLOBALS['uploads'] );
	foreach ( array( ABSPATH . '.htaccess', ABSPATH . 'wp-includes/.htaccess' ) as $f ) {
		is_link( $f ) || is_file( $f ) ? unlink( $f ) : null;
	}
	array_map( 'unlink', (array) glob( ABSPATH . '.htaccess.*' ) );
	list( $GLOBALS['uploads'], $GLOBALS['wpdb'], $GLOBALS['main_site'] ) = $keep;
}

/** The two points: id => status and fix. */
function heads() {
	$out = array();
	foreach ( GuardNgin_Check_Security::response() as $i ) {
		$i                 = GuardNgin_Fixes::judge( $i );
		$out[ substr( $i['id'], 9 ) ] = $i['status'] . ( 'fix' === $i['status'] ? ' ' . $i['fix'] : '' );
	}
	return $out;
}

/** Text of a point. */
function said( $id ) {
	foreach ( array_merge( GuardNgin_Check_Security::response(), GuardNgin_Check_Security::includes() ) as $i ) {
		if ( "security-$id" === $i['id'] ) {
			return $i['title'] . '. ' . $i['detail'];
		}
	}
	return '';
}

/** The last answers of the home page. */
function shown( $name ) {
	return GuardNgin_Htaccess::header( GuardNgin_Htaccess::ask( home_url( '/' ) ), $name );
}

/** Days go by for what GuardNgin remembers. */
function days_go( $days ) {
	foreach ( array( 'guardngin_headers' => array( 'since', 'bad', 'zero' ), 'guardngin_includes' => array( 'time' ) ) as $option => $keys ) {
		foreach ( $keys as $k ) {
			if ( ! empty( $GLOBALS['options'][ $option ][ $k ] ) ) {
				$GLOBALS['options'][ $option ][ $k ] -= $days * DAY_IN_SECONDS;
			}
		}
	}
}

const H1 = "# BEGIN GuardNgin headers\n<IfModule mod_headers.c>\nHeader unset X-Powered-By\nHeader always unset X-Powered-By\n</IfModule>\n# END GuardNgin headers\n";

// ---------------------------------------------------------------- The part between the markers.

group( 'headers: every other byte stays', static function () {
	$H   = 'GuardNgin_Headers';
	$no  = array( 'php' => false, 'hsts' => null );
	$bad = array();
	foreach ( array( ROOT, rtrim( ROOT ), str_replace( "\n", "\r\n", ROOT ), '', "x", "a\n\n\n", "# BEGIN GuardNgin\nx\n# END GuardNgin\n", "\xff\xfe\n" ) as $n => $text ) {
		foreach ( array( array( 'php' => true, 'hsts' => null ), array( 'php' => true, 'hsts' => 86400 ), array( 'php' => false, 'hsts' => 0 ) ) as $want ) {
			$new = $H::with( $text, $want );
			if ( 0 !== strncmp( $new, $text, strlen( $text ) ) || $H::here( $new ) !== $want || $H::with( $new, $no ) !== $text ) {
				$bad[] = array( $n, $want );
			}
			// Another set of lines in the same place, also with lines of others behind it.
			$mid = $H::with( $new . "\n# more\n", array( 'php' => true, 'hsts' => 2592000 ) );
			if ( "\n# more\n" !== substr( $mid, -8 ) || 0 !== strncmp( $mid, $text, strlen( $text ) ) ) {
				$bad[] = array( $n, $want, 'middle' );
			}
		}
	}
	same( 'bytes', array(), $bad );
	same( 'the lines', ROOT . H1, $H::with( ROOT, array( 'php' => true, 'hsts' => null ) ) );
	same( 'nothing to do, nothing changes', ROOT, $H::with( ROOT, $no ) );
	same( 'only Header lines', array(), preg_grep( '~^(Header (always )?(un)?set |</?IfModule)~', $H::lines( array( 'php' => true, 'hsts' => 5 ) ), PREG_GREP_INVERT ) );
	same( 'never for subdomains, never preload', 0, preg_match( '~includeSub|preload~i', implode( $H::lines( array( 'php' => true, 'hsts' => 31536000 ) ) ) ) );
} );

// ---------------------------------------------------------------- The version of PHP.

site( 'the version of PHP', static function () {
	same( 'php: seen', 'fix hide-php', heads()['php-version'] );
	chmod( ABSPATH . '.htaccess', 0640 );
	$r = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	same( 'php: done', array( true, ROOT . H1, array() ), array( $r['ok'], root(), shown( 'x-powered-by' ) ) );
	same( 'php: same rights as before', '640', decoct( fileperms( ABSPATH . '.htaccess' ) & 0777 ) );
	same( 'php: ok now', 'ok', heads()['php-version'] );
	same( 'php: nothing is open', false, get_option( 'guardngin_htaccess_open' ) );
	$log = GuardNgin_Fixes::log();
	$r   = GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'php: undo', array( true, ROOT, array( 'PHP/8.1.2' ) ), array( $r['ok'], root(), shown( 'x-powered-by' ) ) );
	same( 'php: it does not come back by itself', 'ask', heads()['php-version'] );
} );

site( 'other values are no PHP version', static function () {
	foreach ( array( '' => 'ok', 'WP Rocket/3.20' => 'ok', 'PleskLin' => 'ok', 'WP Rocket/3.20, PHP/7.4' => 'fix hide-php', 'php/8.3.1' => 'fix hide-php' ) as $value => $want ) {
		$GLOBALS['W']['php'] = $value;
		same( "php: $value", $want, heads()['php-version'] );
	}
	$GLOBALS['W']['php']  = 'PHP/8';
	$GLOBALS['W']['dead'] = 'cURL error 28: timed out';
	same( 'php: no answer is not ok', 'info', heads()['php-version'] );
} );

site( 'the trial says no: the root file is never touched', static function () {
	foreach ( array( 'refuse' => 'refused', 'off' => 'no .htaccess', 'no-module' => 'no module' ) as $how => $name ) {
		$GLOBALS['options']  = array();
		$GLOBALS['W']['how'] = $how;
		$ino = fileinode( ABSPATH . '.htaccess' );
		$r   = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
		clearstatcache();
		same( "trial $name", array( false, ROOT, $ino, 1 ), array( $r['ok'], root(), fileinode( ABSPATH . '.htaccess' ), preg_match( '~does not allow~', $r['message'] ) ) );
		same( "trial $name: whom to ask", array( 'ask', 1 ), array( heads()['php-version'], preg_match( '~does not allow.*hosting company~', said( 'php-version' ) ) ) );
		// Tried again after months: the website may be on another server.
		$GLOBALS['options']['guardngin_fix_off']['hide-php']['until'] = time() - 1;
		same( "trial $name: later again", 'fix hide-php', heads()['php-version'] );
	}
} );

site( 'an error of the website after the change', static function () {
	$GLOBALS['W']['how'] = 'broken'; // The trial works, the root file does not.
	$r                   = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	same( 'error: back at once', array( false, ROOT, 0, 1 ), array( $r['ok'], root(), (int) $GLOBALS['slept'], preg_match( '~came back at once~', $r['message'] ) ) );
	same( 'error: ask', 'ask', heads()['php-version'] );
} );

site( 'another page, or the login, is worse', static function () {
	foreach ( array( '/' => 503, '/wp-login.php' => 500, '/page/' => 403 ) as $path => $code ) {
		$GLOBALS['options']    = array();
		$GLOBALS['W']['codes'] = array( $path => $code );
		$r = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
		same( "worse $path", array( false, ROOT ), array( $r['ok'], root() ) );
	}
	$GLOBALS['W']['codes'] = array();
	$GLOBALS['options']    = array();
	$GLOBALS['W']['during'] = static function () {
		$GLOBALS['W']['title'] = false === strpos( root(), 'GuardNgin' ) ? 'Home' : 'Error in the database';
	};
	same( 'worse: another title', array( false, ROOT ), array( GuardNgin_Fixes::apply( 'hide-php', 'automatic' )['ok'], root() ) );
	unset( $GLOBALS['W']['title'] );
	// The login gives no answer before the change. An error after it could then not be told from "as before".
	$GLOBALS['options']     = array();
	$GLOBALS['W']['codes']  = array( '/wp-login.php' => 500 );
	$node                   = fileinode( ABSPATH . '.htaccess' );
	$GLOBALS['W']['during'] = static function ( $url ) {
		$GLOBALS['W']['dead'] = strpos( $url, 'wp-login' ) && ROOT === root() ? 'cURL error 28: Operation timed out' : '';
	};
	$r = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	same( 'worse: no answer before, so nothing is written', array( false, ROOT, $node, 1 ), array( $r['ok'], root(), fileinode( ABSPATH . '.htaccess' ), preg_match( '~no clear answer~', $r['message'] ) ) );
	unset( $GLOBALS['W']['during'], $GLOBALS['W']['dead'] );
	$GLOBALS['W']['codes'] = array();
	$GLOBALS['options']    = array();
	same( 'worse: control, it works', true, GuardNgin_Fixes::apply( 'hide-php', 'automatic' )['ok'] );
} );

site( 'a server that reads the file late', static function () {
	$GLOBALS['W']['slow'] = 6;
	$r = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	same( 'slow: 6 seconds', array( true, ROOT . H1, true ), array( $r['ok'], root(), $GLOBALS['slept'] >= 6 ) );
	$log              = GuardNgin_Fixes::log();
	$GLOBALS['slept'] += 60;
	served( ABSPATH . '.htaccess' );
	$GLOBALS['W']['php'] = ''; // The hosting company switched it off: the old file gives the same answer.
	$at                  = $GLOBALS['slept'];
	$r                   = GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'slow: a good answer that proves nothing waits', array( true, ROOT, true ), array( $r['ok'], root(), $GLOBALS['slept'] - $at >= 12 ) );
} );

site( 'a server that never reads it', static function () {
	$GLOBALS['W']['slow'] = 500;
	$r = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	same( 'deaf', array( false, ROOT, 1 ), array( $r['ok'], root(), preg_match( '~does not follow~', $r['message'] ) ) );
} );

site( 'files that GuardNgin leaves alone', static function () {
	$no = static function ( $name, $why, $point = true ) {
		$GLOBALS['options'] = array();
		$was = root();
		$GLOBALS['W']['asked'] = array();
		$r   = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
		same( "alone: $name", array( false, $was, 1, array() ), array( $r['ok'], root(), preg_match( "~$why~", $r['message'] ), $GLOBALS['W']['asked'] ) );
		if ( ! $point ) {
			return; // Their lines work, so there is nothing to ask for.
		}
		$i = heads()['php-version'];
		same( "alone: $name: the point says why", array( 'ask', 1 ), array( $i, preg_match( "~$why.*hosting company~", said( 'php-version' ) ) ) );
	};
	root( str_repeat( "# x\n", 60000 ) );
	$no( 'too large', 'larger than usual' );
	root( ROOT . "# BEGIN GuardNgin headers\n" );
	$no( 'half a pair', 'not one pair' );
	root( ROOT . H1 . H1 );
	$no( 'twice', 'not one pair', false );
	root( ROOT . str_replace( '</If', "Options -Indexes\n</If", H1 ) );
	$no( 'lines of somebody else in it', 'Somebody else changed', false );
	root( ROOT . 'RewriteRule x \\' );
	$no( 'an open last line', 'not complete' );
	root( ROOT );
	$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.2';
	$no( 'nginx', 'Nginx' );
	$_SERVER['SERVER_SOFTWARE'] = 'LiteSpeed';
	if ( function_exists( 'posix_geteuid' ) && posix_geteuid() ) {
		chmod( ABSPATH . '.htaccess', 0444 );
		$no( 'not writable', 'may not change' );
		chmod( ABSPATH . '.htaccess', 0644 );
	}
	link( ABSPATH . '.htaccess', ABSPATH . 'second' );
	$no( 'two names', 'is a link' );
	unlink( ABSPATH . 'second' );
	rename( ABSPATH . '.htaccess', ABSPATH . 'real' );
	symlink( ABSPATH . 'real', ABSPATH . '.htaccess' );
	$no( 'link', 'is a link' );
	unlink( ABSPATH . '.htaccess' );
	unlink( ABSPATH . 'real' );
	$no( 'none', 'no file .htaccess' );
	same( 'alone: none is made', null, root() );
	root( ROOT );
	$GLOBALS['options'] = array();
	same( 'alone: control, LiteSpeed is written', true, GuardNgin_Fixes::apply( 'hide-php', 'automatic' )['ok'] );
} );

// ---------------------------------------------------------------- Others who write the same file.

site( 'somebody writes at the same time', static function () {
	$add = "# BEGIN All In One WP Security\nx\n# END All In One WP Security\n";
	// Between reading and writing: during the trial.
	$GLOBALS['W']['during'] = static function ( $url ) use ( $add ) {
		if ( strpos( $url, 'guardngin-try' ) ) {
			root( $add . ROOT );
		}
	};
	$node = fileinode( ABSPATH . '.htaccess' );
	$r    = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	same( 'same time: before the write', array( false, $add . ROOT, 1 ), array( $r['ok'], root(), preg_match( '~at the same time~', $r['message'] ) ) );
	same( 'same time: and nothing was written, not even for a moment', $node, fileinode( ABSPATH . '.htaccess' ) );

	// Another program holds the file at this moment, as WordPress does while it writes.
	$GLOBALS['options'] = array();
	root( ROOT );
	unset( $GLOBALS['W']['during'] );
	$h = fopen( ABSPATH . '.htaccess', 'r+' );
	flock( $h, LOCK_EX );
	same( 'same time: locked', array( false, ROOT, $node ), array( GuardNgin_Fixes::apply( 'hide-php', 'automatic' )['ok'], root(), fileinode( ABSPATH . '.htaccess' ) ) );
	fclose( $h );

	// While this change is tested another process took over the kept content. Its rights: 600, it can hold rules of others.
	$GLOBALS['options']     = array();
	$rights                 = null;
	$GLOBALS['W']['during'] = static function () use ( &$rights ) {
		if ( ! $rights && strpos( (string) root(), 'GuardNgin headers' ) ) {
			$rights = fileperms( ABSPATH . '.htaccess.guardngin' ) & 0777;
			$GLOBALS['options']['guardngin_htaccess_open']['key'] = 'another';
		}
	};
	same( 'same time: another process has the change now', array( false, 0600 ), array( GuardNgin_Fixes::apply( 'hide-php', 'automatic' )['ok'], $rights ) );
	unset( $GLOBALS['W']['during'], $GLOBALS['options']['guardngin_htaccess_open'] );
	@unlink( ABSPATH . '.htaccess.guardngin' );

	// After the write, during the test, and then the test says no: only the own part goes.
	$GLOBALS['options'] = array();
	root( ROOT );
	$GLOBALS['W']['during'] = static function () use ( $add ) {
		if ( strpos( (string) root(), 'GuardNgin headers' ) && ! strpos( root(), 'All In One' ) ) {
			root( root() . $add );
			$GLOBALS['W']['codes'] = array( '/wp-login.php' => 500 );
		}
	};
	$r = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	same( 'same time: during the test', array( false, ROOT . $add ), array( $r['ok'], root() ) );

	// A program that opened the old file before, and writes into it after the new one took its place.
	$GLOBALS['options']    = array();
	$GLOBALS['W']['codes'] = array();
	root( ROOT );
	$h                      = fopen( ABSPATH . '.htaccess', 'r+' );
	$GLOBALS['W']['during'] = static function () use ( &$h, $add ) {
		if ( $h && strpos( (string) root(), 'GuardNgin headers' ) ) {
			ftruncate( $h, 0 );
			fwrite( $h, $add . ROOT );
			fclose( $h );
			$h = null;
		}
	};
	$r = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	same( 'same time: into the old file', array( false, $add . ROOT ), array( $r['ok'], root() ) );
	unset( $GLOBALS['W']['during'] );
	$GLOBALS['options'] = array();
	$GLOBALS['W']['php'] = 'PHP/8.1.2';
	same( 'same time: control', true, GuardNgin_Fixes::apply( 'hide-php', 'automatic' )['ok'] );

	// All-In-One Security takes the spaces and empty lines away and puts its part on top. The own part is still known.
	root( "\n" . $add . implode( "\n", array_map( 'trim', explode( "\n", root() ) ) ) );
	same( 'same time: the own part survives', array( 'ok', true ), array( heads()['php-version'], GuardNgin_Headers::here( root() )['php'] ) );
} );

// ---------------------------------------------------------------- PHP is killed.

site( 'PHP is killed between the change and the test', static function () {
	$killed = static function () {
		root( ROOT );
		$GLOBALS['options'] = array( 'guardngin_htaccess_open' => array( 'time' => time() - 61, 'key' => 'other', 'file' => ABSPATH . '.htaccess', 'was' => base64_encode( ROOT ), 'sum' => md5( ROOT . H1 ) ) );
		file_put_contents( ABSPATH . '.htaccess.guardngin', ROOT );
		root( ROOT . H1 );
	};
	$killed();
	$GLOBALS['options']['guardngin_htaccess_open']['time'] = time() - 20;
	GuardNgin_Rules::finish();
	same( 'killed: not while it can still run', ROOT . H1, root() );
	same( 'killed: and no other change starts', false, GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'] );
	same( 'killed: it stays as it is', ROOT . H1, root() );
	$killed();
	GuardNgin_Rules::finish();
	same( 'killed: the next request puts it back', array( ROOT, false, false ), array( root(), get_option( 'guardngin_htaccess_open' ), is_file( ABSPATH . '.htaccess.guardngin' ) ) );
	$killed();
	root( root() . "# new\n" );
	GuardNgin_Rules::finish();
	same( 'killed: a change of others stays', ROOT . "# new\n", root() );
	if ( function_exists( 'posix_geteuid' ) && posix_geteuid() ) {
		$killed();
		chmod( rtrim( ABSPATH, '/' ), 0555 );
		GuardNgin_Rules::finish();
		$keep = get_option( 'guardngin_htaccess_open' );
		chmod( rtrim( ABSPATH, '/' ), 0755 );
		same( 'killed: cannot be written, so it is tried again', array( ROOT . H1, 1 ), array( root(), $keep['tries'] ) );
		GuardNgin_Rules::finish();
		same( 'killed: not in every request', ROOT . H1, root() );
		$GLOBALS['options']['guardngin_htaccess_open']['next'] = time() - 1;
		GuardNgin_Rules::finish();
		same( 'killed: the second time it works', ROOT, root() );
	}
	$GLOBALS['options'] = array( 'guardngin_htaccess_open' => array( 'x' ) );
	GuardNgin_Rules::finish();
	same( 'killed: an option that says nothing goes', array(), $GLOBALS['options'] );
} );

site( 'the old content cannot be kept', static function () {
	$GLOBALS['refuse'] = 'guardngin_htaccess_open';
	$r                 = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	unset( $GLOBALS['refuse'] );
	same( 'not kept: nothing is written', array( false, ROOT ), array( $r['ok'], root() ) );
} );

// ---------------------------------------------------------------- HSTS.

site( 'HSTS in steps', static function () {
	$step = static function () {
		return GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'];
	};
	same( 'hsts: ready', 'fix hsts', heads()['hsts'] );
	same( 'hsts: 1 day', array( true, array( 'max-age=86400' ) ), array( $step(), shown( 'strict-transport-security' ) ) );
	same( 'hsts: on', 'ok', heads()['hsts'] );
	same( 'hsts: not longer on the same day', array( false, array( 'max-age=86400' ) ), array( $step(), shown( 'strict-transport-security' ) ) );
	$GLOBALS['options']['guardngin_fix_off'] = array();
	days_go( 6 );
	same( 'hsts: not after 6 days', 'ok', heads()['hsts'] );
	days_go( 1 );
	same( 'hsts: after 7 days', array( 'fix hsts', true, array( 'max-age=2592000' ) ), array( heads()['hsts'], $step(), shown( 'strict-transport-security' ) ) );
	days_go( 29 );
	same( 'hsts: not after 29 days', 'ok', heads()['hsts'] );
	// A problem with the certificate starts the time again.
	$GLOBALS['days'] = 13;
	heads();
	$GLOBALS['days'] = 80;
	days_go( 2 );
	same( 'hsts: a problem in between', array( 'ok', false ), array( heads()['hsts'], $step() ) );
	$GLOBALS['options']['guardngin_fix_off'] = array();
	days_go( 28 );
	same( 'hsts: 30 days after the problem', array( 'fix hsts', true, array( 'max-age=31536000' ) ), array( heads()['hsts'], $step(), shown( 'strict-transport-security' ) ) );
	days_go( 400 );
	same( 'hsts: the last step', array( 'ok', false ), array( heads()['hsts'], $step() ) );
	same( 'hsts: the lines about PHP can come too', array( true, 31536000 ), array( GuardNgin_Fixes::apply( 'hide-php', 'automatic' )['ok'], GuardNgin_Headers::here( root() )['hsts'] ) );
} );

site( 'HSTS waits', static function () {
	$wait = static function ( $name, $why ) {
		$GLOBALS['options']['guardngin_fix_off'] = array();
		same( "wait: $name", array( 'info', 1, false, ROOT ), array( heads()['hsts'], preg_match( "~$why~", said( 'hsts' ) ), GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'], root() ) );
		$GLOBALS['options'] = array();
	};
	$GLOBALS['days'] = 13;
	$wait( 'certificate ends', 'not in order' );
	$GLOBALS['days'] = null;
	$wait( 'certificate not read', 'could not be read' );
	$GLOBALS['days']      = 60;
	$GLOBALS['W']['dead'] = 'cURL error 60: SSL certificate problem: self-signed certificate';
	$wait( 'certificate of nobody', 'not in order' );
	unset( $GLOBALS['W']['dead'] );
	$GLOBALS['W']['plain'] = true;
	$wait( 'http stays http', 'http does not go to https' );
	unset( $GLOBALS['W']['plain'] );
	$GLOBALS['home'] = 'http://www.example.com';
	same( 'wait: http address', array( 'info', 1 ), array( heads()['hsts'], preg_match( '~is not https~', said( 'hsts' ) ) ) );
	unset( $GLOBALS['home'] );
	mkdir( ABSPATH . 'other.example.net' );
	$wait( 'another website in a folder', 'Another website' );
	rmdir( ABSPATH . 'other.example.net' );
	mkdir( ABSPATH . 'shop' );
	touch( ABSPATH . 'shop/wp-load.php' );
	$wait( 'another WordPress in a folder', 'Another website' );
	wipe( ABSPATH . 'shop' );
	$GLOBALS['stub_multisite'] = array( 1 );
	$wait( 'network', 'network' );
	$GLOBALS['stub_multisite'] = false;
	$GLOBALS['days']           = 13;
	heads();
	$GLOBALS['days'] = 60;
	$GLOBALS['options']     = array();
	$GLOBALS['W']['during'] = static function () {
		$GLOBALS['slept'] += 4;
	};
	same( 'wait: a slow website', array( false, ROOT ), array( GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'], root() ) );
	$GLOBALS['options']     = array();
	$first                  = 2;
	$GLOBALS['W']['during'] = static function () use ( &$first ) {
		$GLOBALS['slept'] += $first-- > 0 ? 6 : 0;
	};
	same( 'wait: the time went away before the start', array( false, ROOT ), array( GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'], root() ) );
	unset( $GLOBALS['W']['during'] );
	$GLOBALS['options'] = array();
	$GLOBALS['days']    = 13;
	heads();
	$GLOBALS['days'] = 60;
	same( 'wait: a problem in the last week', 'info', heads()['hsts'] );
	days_go( 7 );
	same( 'wait: control', 'fix hsts', heads()['hsts'] );
} );

site( 'HSTS of somebody else', static function () {
	$GLOBALS['W']['own'] = 'max-age=63072000; includeSubDomains';
	same( 'other: left alone', array( 'ok', 1, false, ROOT ), array( heads()['hsts'], preg_match( '~HSTS is on~', said( 'hsts' ) ), GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'], root() ) );
	$GLOBALS['options']    = array();
	$GLOBALS['W']['asked'] = array();
	$r                     = GuardNgin_Fixes::apply( 'hsts', 'automatic' );
	same( 'other: not even a trial', array( 1, array() ), array( preg_match( '~already~', $r['message'] ), preg_grep( '~guardngin-try~', $GLOBALS['W']['asked'] ) ) );
	same( 'other: the lines about PHP go in without a word on HSTS', array( true, ROOT . H1 ), array( GuardNgin_Fixes::apply( 'hide-php', 'automatic' )['ok'], root() ) );
	unset( $GLOBALS['W']['own'] );
	$GLOBALS['options'] = array();
	GuardNgin_Fixes::apply( 'hsts', 'automatic' );
	days_go( 8 );
	$GLOBALS['W']['own'] = 'max-age=100';
	same( 'other: comes later, so it does not get longer', 'ok', heads()['hsts'] );
	unset( $GLOBALS['W']['own'] );
	$GLOBALS['W']['how'] = 'off';
	same( 'other: not sent any more', 'ask', heads()['hsts'] );
} );

site( 'HSTS: undo', static function () {
	GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	GuardNgin_Fixes::apply( 'hsts', 'automatic' );
	$log = GuardNgin_Fixes::log();
	$r   = GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'undo: browsers must forget it', array( true, array( 'max-age=0' ), 1 ), array( $r['ok'], shown( 'strict-transport-security' ), preg_match( '~Browsers remember it.*30 days~', $r['message'] ) ) );
	same( 'undo: said', array( 'info', false ), array( heads()['hsts'], GuardNgin_Fixes::apply( 'hsts-end', 'automatic' )['ok'] ) );
	$GLOBALS['options']['guardngin_fix_off'] = array( 'hsts' => $GLOBALS['options']['guardngin_fix_off']['hsts'] );
	days_go( 29 );
	same( 'undo: 29 days', 'info', heads()['hsts'] );
	days_go( 1 );
	same( 'undo: the line goes after 30 days', array( 'fix hsts-end', true, ROOT . H1 ), array( heads()['hsts'], GuardNgin_Fixes::apply( 'hsts-end', 'automatic' )['ok'], root() ) );
	same( 'undo: it does not come back by itself', 'ask', heads()['hsts'] );
	same( 'undo: a person can start it again', array( true, array( 'max-age=86400' ) ), array( GuardNgin_Fixes::apply( 'hsts' )['ok'], shown( 'strict-transport-security' ) ) );
} );

// ---------------------------------------------------------------- wp-includes.

/** The point. */
function closed() {
	$i = GuardNgin_Fixes::judge( GuardNgin_Check_Security::includes()[0] );
	return $i['status'] . ( 'fix' === $i['status'] ? ' ' . $i['fix'] : '' );
}

/** Code of a file in wp-includes. */
function code( $name ) {
	return website( "https://www.example.com/wp-includes/$name", array() )['code'];
}

site( 'wp-includes', static function () {
	$file = ABSPATH . 'wp-includes/.htaccess';
	same( 'includes: open', array( 'fix close-includes', 200, 200 ), array( closed(), code( 'version.php' ), code( 'version.php/x' ) ) );
	$r = GuardNgin_Fixes::apply( 'close-includes', 'automatic' );
	same( 'includes: closed, and what is needed opens', array( true, 403, 403, 200, 200 ), array( $r['ok'], code( 'version.php' ), code( 'version.php/x' ), code( 'js/jquery/jquery.min.js' ), code( 'js/tinymce/wp-tinymce.php' ) ) );
	same( 'includes: the public folder is not touched', ROOT, root() );
	$GLOBALS['W']['asked'] = array();
	same( 'includes: known, nobody is asked', array( 'ok', array() ), array( closed(), $GLOBALS['W']['asked'] ) );
	days_go( 7 );
	closed();
	same( 'includes: asked again every week', true, count( $GLOBALS['W']['asked'] ) > 0 );
	unlink( $file );
	same( 'includes: gone after an update of WordPress', 'fix close-includes', closed() );
	same( 'includes: comes back', array( true, true ), array( GuardNgin_Fixes::apply( 'close-includes', 'automatic' )['ok'], GuardNgin_Includes::is_ours() ) );
	$log = GuardNgin_Fixes::log();
	$r   = GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'includes: undo', array( true, false, 200 ), array( $r['ok'], is_file( $file ), code( 'version.php' ) ) );
	same( 'includes: does not come back by itself', 'ask', closed() );
	$old = GuardNgin_Includes::text( true );
	same( 'includes: ms-files only in an old network', array( true, false ), array( false !== strpos( $old, 'ms-files' ), strpos( GuardNgin_Includes::text(), 'ms-files' ) ) );
} );

site( 'wp-includes closed by others', static function () {
	$file = ABSPATH . 'wp-includes/.htaccess';
	$GLOBALS['W']['rule']    = true;
	same( 'others: with a hole', array( 403, 200, 'fix close-includes', true, 403 ), array( code( 'version.php' ), code( 'version.php/x' ), closed(), GuardNgin_Fixes::apply( 'close-includes', 'automatic' )['ok'], code( 'version.php/x' ) ) );
	unlink( $file );
	$GLOBALS['options']      = array();
	$GLOBALS['W']['no_info'] = true;
	same( 'others: without a hole nothing is written', array( 'ok', true, false ), array( closed(), GuardNgin_Fixes::apply( 'close-includes', 'automatic' )['ok'], is_file( $file ) ) );
	$GLOBALS['options']      = array();
	unset( $GLOBALS['W']['rule'], $GLOBALS['W']['no_info'] );
	file_put_contents( $file, "# mine\n" );
	same( 'others: a file of somebody else', array( 'ask', false, "# mine\n" ), array( closed(), GuardNgin_Fixes::apply( 'close-includes', 'automatic' )['ok'], file_get_contents( $file ) ) );
	$GLOBALS['options'] = array();
	same( 'others: and says so', 1, preg_match( '~in wp-includes already~', GuardNgin_Fixes::apply( 'close-includes', 'automatic' )['message'] ) );
} );

site( 'wp-includes and a server that does not follow', static function () {
	$file = ABSPATH . 'wp-includes/.htaccess';
	foreach ( array( 'refuse' => 'does not allow', 'off' => 'does not follow' ) as $how => $why ) {
		$GLOBALS['options']  = array();
		$GLOBALS['W']['how'] = $how;
		$r                   = GuardNgin_Fixes::apply( 'close-includes', 'automatic' );
		same( "includes $how", array( false, false, 1, 'ask' ), array( $r['ok'], is_file( $file ), preg_match( "~$why~", $r['message'] ), closed() ) );
	}
	$GLOBALS['options'] = array();
	$GLOBALS['W']['how'] = 'ok';
	// The website refuses its own server: that is not "closed".
	unlink( ABSPATH . 'wp-includes/js/jquery/jquery.min.js' );
	$GLOBALS['W']['rule']    = true;
	$GLOBALS['W']['no_info'] = true;
	same( 'includes: without the script nothing is said', 'info', closed() );
	unset( $GLOBALS['W']['rule'] );
	same( 'includes: and nothing is written', array( false, false ), array( GuardNgin_Fixes::apply( 'close-includes', 'automatic' )['ok'], is_file( $file ) ) );
	$GLOBALS['W']['dead'] = 'cURL error 28';
	same( 'includes: no answer', 'info', closed() );
} );

site( 'wp-includes: pages lose their scripts', static function () {
	$GLOBALS['W']['codes'] = array( '/wp-includes/js/jquery/jquery.min.js' => 500 );
	$r = GuardNgin_Fixes::apply( 'close-includes', 'automatic' );
	same( 'scripts: out again at once', array( false, false, 0 ), array( $r['ok'], is_file( ABSPATH . 'wp-includes/.htaccess' ), (int) $GLOBALS['slept'] ) );
	$GLOBALS['options']    = array();
	$GLOBALS['W']['codes'] = array( '/wp-includes/js/tinymce/wp-tinymce.php' => 403 );
	same( 'scripts: the editor too', array( false, false ), array( GuardNgin_Fixes::apply( 'close-includes', 'automatic' )['ok'], is_file( ABSPATH . 'wp-includes/.htaccess' ) ) );
	// Killed with the file in place: the next request takes it out.
	$GLOBALS['W']['codes'] = array();
	$text                  = GuardNgin_Includes::text();
	file_put_contents( GuardNgin_Includes::file(), $text );
	$GLOBALS['options'] = array( 'guardngin_htaccess_open' => array( 'time' => time() - 61, 'key' => 'other', 'file' => GuardNgin_Includes::file(), 'was' => null, 'sum' => md5( $text ) ) );
	GuardNgin_Rules::finish();
	same( 'scripts: killed', array( false, ROOT ), array( is_file( GuardNgin_Includes::file() ), root() ) );
} );

site( 'wp-includes: the check for files that do not belong to WordPress', static function () {
	file_put_contents( GuardNgin_Includes::file(), GuardNgin_Includes::text() );
	same( 'extra: ours is known', true, GuardNgin_Includes::is_ours() );
	file_put_contents( GuardNgin_Includes::file(), GuardNgin_Includes::text() . 'AddType application/x-httpd-php .js' );
	same( 'extra: one more line is not ours', false, GuardNgin_Includes::is_ours() );
	unlink( GuardNgin_Includes::file() );
	$F = 'GuardNgin_Check_Files';
	same( 'extra: copies', array( false, true, true ), array( $F::is_open_copy( '.htaccess.guardngin' ), $F::is_open_copy( '.htaccess.old' ), $F::is_open_copy( '.htaccess.guardngin.bak' ) ) );
} );

// ---------------------------------------------------------------- Switched off.

site( 'switched off and deleted', static function () {
	$on = static function () {
		$GLOBALS['options'] = array();
		foreach ( array( 'hide-php', 'hsts', 'close-includes' ) as $fix ) {
			GuardNgin_Fixes::apply( $fix, 'automatic' );
		}
		return array( GuardNgin_Headers::here( root() ), GuardNgin_Includes::is_ours() );
	};
	same( 'off: all there', array( array( 'php' => true, 'hsts' => 86400 ), true ), $on() );
	GuardNgin_Schedule::deactivate();
	GuardNgin_Quiet::over( false );
	same( 'off: all gone', array( ROOT, false, false ), array( root(), is_file( GuardNgin_Includes::file() ), get_option( 'guardngin_headers' ) ) );
	same( 'off: History says how long browsers remember it', 1, count( array_filter( GuardNgin_Events::all( 0, 0 ), static function ( $e ) {
		return 'hsts' === $e['id'] && 'guard' === $e['type'];
	} ) ) );
	$on();
	root( root() . "# later\n" );
	defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'x' );
	require GUARDNGIN_DIR . 'uninstall.php';
	GuardNgin_Quiet::over( false );
	same( 'deleted: all gone, lines of others stay', array( ROOT . "# later\n", false, array() ), array( root(), is_file( GuardNgin_Includes::file() ), $GLOBALS['options'] ) );
} );

// ---------------------------------------------------------------- Old logins.

/** Saved logins: name => days ago. Negative rest = expired. */
function tokens( $all, $rest = 5 ) {
	$out = array();
	foreach ( $all as $key => $days ) {
		$out[ $key ] = array( 'expiration' => time() + $rest * DAY_IN_SECONDS, 'ip' => '192.0.2.1', 'ua' => "Ünicode 'x'", 'login' => time() - (int) ( $days * DAY_IN_SECONDS ) );
	}
	return serialize( $out );
}

site( 'old logins', static function () {
	$db   = new Login_Db();
	$GLOBALS['wpdb'] = $db;
	$keys = static function ( $id ) use ( $db ) {
		return array_keys( unserialize( $db->tokens[ $id ] ) );
	};
	$point = static function () {
		$i = GuardNgin_Check_Security::logins()[0];
		return $i['status'] . preg_replace( '~\D~', '', substr( $i['title'], -3 ) );
	};
	// 12 is a customer: he cannot manage the website.
	$start      = array( 2 => tokens( array( 'a' => 8, 'b' => 6.9, 'c' => 13 ) ), 3 => tokens( array( 'd' => 1 ) ), 12 => tokens( array( 'e' => 13 ) ) );
	$db->tokens = $start;
	same( 'logins: counted', 'fix2', $point() );
	$r = GuardNgin_Fixes::apply( 'end-old-logins', 'automatic' );
	same( 'logins: ended', array( true, 1, array( 'b' ), $start[3], $start[12] ), array( $r['ok'], preg_match( '~: 2\.$~', $r['message'] ), $keys( 2 ), $db->tokens[3], $db->tokens[12] ) );
	same( 'logins: the next night nothing', 'ok', $point() );
	same( 'logins: one line in History, no name', array( 1, 0 ), array( count( GuardNgin_Fixes::log() ), preg_match( '~user|admin@|192~', wp_json_encode( GuardNgin_Fixes::log() ) ) ) );

	// Somebody logs in at the same moment.
	$db->tokens = $start;
	$db->before = static function ( $db ) {
		$db->before    = null;
		$all           = unserialize( $db->tokens[2] );
		$all['new']    = array( 'expiration' => time() + 100, 'login' => time() );
		$db->tokens[2] = serialize( $all );
	};
	$r = GuardNgin_Logins::end();
	same( 'logins: a new one at the same moment is kept', array( true, array( 'b', 'new' ) ), array( $r['ok'], $keys( 2 ) ) );
	// Again and again: it stops, and says so.
	$db->tokens = array( 2 => $start[2] );
	$db->before = static function ( $db ) {
		$all                 = unserialize( $db->tokens[2] );
		$all[ 'n' . $db->n ] = array( 'expiration' => time() + 100, 'login' => time() );
		$db->tokens[2]       = serialize( $all );
	};
	$db->n = 0;
	same( 'logins: gives up', array( false, 3 ), array( GuardNgin_Logins::end()['ok'], $db->n ) );
	$db->before = null;

	// The person who clicks now.
	$me                   = hash( 'sha256', 'token of now' );
	$db->tokens           = array( 2 => tokens( array( $me => 9, 'a' => 9 ) ) );
	$GLOBALS['stub_user'] = array( 'id' => 2, 'caps' => array( 'manage_options' ) );
	GuardNgin_Logins::end();
	same( 'logins: not in the middle of the work', array( $me ), $keys( 2 ) );
	$GLOBALS['stub_user'] = array( 'id' => 0, 'caps' => array() );
	GuardNgin_Logins::end();
	same( 'logins: but the next night', array(), $keys( 2 ) );

	// A super admin of a network has no role on this website.
	$db->tokens                = array( 2 => tokens( array( 'a' => 9 ) ), 5 => tokens( array( 'a' => 9 ) ) );
	$db->hidden                = array( 5 );
	$GLOBALS['supers']         = array( '5' );
	same( 'logins: one website has no super admins', 'fix1', $point() );
	$GLOBALS['stub_multisite'] = array( 1 );
	same( 'logins: super admins of a network', 'fix2', $point() );
	$GLOBALS['stub_multisite'] = false;
	$db->hidden                = array();
	unset( $GLOBALS['supers'] );

	$db->tokens = array( 2 => tokens( array( 'a' => 20 ), -1 ), 3 => 'no list', 4 => 'a:1:{s:1:"x";O:8:"stdClass":0:{}}' );
	same( 'logins: what is over, or is no list, does not count', 'ok', $point() );
	$db->broken = 'people';
	same( 'logins: no answer is not ok', 'info', $point() );
	$db->broken = '';
	add_filter( 'session_token_manager', static function () {
		return 'Other_Manager';
	} );
	same( 'logins: kept somewhere else', 'info', $point() );
} );
