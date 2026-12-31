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

/**
 * What the server is like: how (ok, off, refuse, broken), php, own (HSTS of somebody else) and own_in (set = the server adds
 * it, php = a plugin sends it), expr and empty (does it know these conditions: yes, no = it skips the line, blind = it skips
 * only the condition, text = it sends the condition too, void = it sends an empty value), slow and trylag (seconds until it reads a new file), codes (after a change).
 */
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
	$late = strpos( $file, 'guardngin-try' ) ? 'trylag' : 'slow';
	if ( empty( $W[ $late ] ) ) {
		return $text;
	}
	$now = GuardNgin_Htaccess::now();
	$W['seen'] += array( $file => array( 'text' => 'trylag' === $late ? '' : $text, 'next' => $text, 'since' => $now ) );
	$s = &$W['seen'][ $file ];
	if ( $s['next'] !== $text ) {
		$s['next']  = $text;
		$s['since'] = $now;
	}
	if ( $now - $s['since'] >= $W[ $late ] ) {
		$s['text'] = $text;
	}
	return $s['text'];
}

/** The website. */
function website( $url, $args ) {
	global $W;
	$W['asked'][] = $url;
	if ( isset( $W['during'] ) ) {
		$at = $GLOBALS['slept'];
		$W['during']( $url );
		if ( $GLOBALS['slept'] - $at > $args['timeout'] ) {
			$GLOBALS['slept'] = $at + $args['timeout'];
			return new WP_Error( 'x', 'cURL error 28: Operation timed out' );
		}
	}
	$path = strpos( $url, '?p=7' ) ? '/page/' : parse_url( $url, PHP_URL_PATH );
	$say  = static function ( $code, $body = '', $headers = array() ) {
		return array( 'code' => $code, 'headers' => $headers, 'body' => $body );
	};
	if ( ! empty( $W['dead'] ) ) {
		return new WP_Error( 'x', $W['dead'] );
	}
	if ( ! empty( $W['busy'] ) ) {
		return $say( $W['busy'] );
	}
	if ( 0 === strpos( $url, 'http://' ) ) {
		return empty( $W['plain'] ) ? $say( 301, '', array( 'Location' => empty( $W['leads'] ) ? 'https://www.example.com/' : $W['leads'] ) ) : $say( 200, 'plain' );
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
	if ( 'closed.txt' === basename( $file ) && preg_match( '~<Files "closed.txt">\s*<IfModule mod_authz_core.c>\s*Require all denied~', $all ) ) {
		return $say( 403 );
	}
	if ( ! empty( $W['rule'] ) && ! $info && preg_match( '~^wp-includes/.*\.php$~', (string) $rel ) ) {
		return $say( 403 ); // A rule in the public folder that forgets name.php/x.
	}
	$php     = '.php' === substr( $file, -4 ) || in_array( $path, array( '/', '/page/' ), true );
	$hsts    = 'Strict-Transport-Security';
	$own     = empty( $W['own'] ) || ( ! empty( $W['own_for'] ) && ! strpos( $file, $W['own_for'] ) ) ? array() : array( $hsts => $W['own'] );
	$plugin  = $own && isset( $W['own_in'] ) && 'php' === $W['own_in'];
	$headers = ( $php && $W['php'] ? array( 'X-Powered-By' => $W['php'] ) : array() ) + ( $plugin && ! $php ? array() : $own );
	$always  = array();
	// As measured on Apache 2.4: first all lines with "always", then the others. What a plugin sent is replaced by "always set".
	preg_match_all( '~^Header (always )?(set|setifempty|unset) (\S+)(?: "?([^"\n]*?)"?)?( "expr=-z %\{resp:\3\}")?$~m', str_replace( "\r", '', $all ), $m, PREG_SET_ORDER );
	foreach ( array( 'always ', '' ) as $first ) {
		foreach ( 'no-module' === $W['how'] ? array() : $m as $h ) {
			if ( $h[1] !== $first ) {
				continue;
			}
			$to    = $first ? 'always' : 'headers';
			$name  = $h[3];
			$there = isset( $headers[ $name ] ) || isset( $always[ $name ] );
			$knows = ! empty( $h[5] ) ? ( isset( $W['expr'] ) ? $W['expr'] : 'yes' ) : ( 'setifempty' === $h[2] ? ( isset( $W['empty'] ) ? $W['empty'] : 'yes' ) : 'blind' );
			if ( 'no' === $knows || ( 'yes' === $knows && ( empty( $h[5] ) && ! $plugin ? isset( $$to[ $name ] ) : $there ) ) ) {
				continue;
			}
			unset( $$to[ $name ] );
			if ( $first && ( $plugin || 'unset' === $h[2] ) ) {
				unset( $headers[ $name ] );
			}
			if ( 'unset' !== $h[2] ) {
				$$to[ $name ] = 'text' === $knows ? $h[4] . ' expr=-z %{resp:' . $name . '}' : ( 'void' === $knows ? '' : $h[4] );
			}
		}
	}
	foreach ( $always as $name => $value ) {
		$headers[ $name ] = isset( $headers[ $name ] ) ? array( $value, $headers[ $name ] ) : $value;
	}
	if ( preg_match( '~^AddType text/x-guardngin \.txt$~m', $all ) && '.txt' === substr( $file, -4 ) ) {
		$headers['Content-Type'] = 'text/x-guardngin';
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
	foreach ( array( 'guardngin_headers' => array( 'since', 'bad', 'zero', 'other', 'took' ), 'guardngin_includes' => array( 'time' ) ) as $option => $keys ) {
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
	// Every short text out of these signs: a CR alone at the end too.
	$bad = array();
	$all = array( '' );
	foreach ( range( 1, 6 ) as $long ) {
		$next = array();
		foreach ( $all as $text ) {
			foreach ( strlen( $text ) === $long - 1 ? array( 'a', "\r", "\n", '#' ) : array() as $sign ) {
				$next[] = $text . $sign;
			}
		}
		$all = array_merge( $all, $next );
	}
	foreach ( $all as $text ) {
		foreach ( array( array( 'php' => true, 'hsts' => null ), array( 'php' => false, 'hsts' => 5, 'how' => 'empty' ) ) as $want ) {
			$new = $H::with( $text, $want );
			if ( $H::here( $new ) !== $want || $H::with( $new, $no ) !== $text || 0 !== strncmp( $new, $text, strlen( $text ) ) ) {
				$bad[] = json_encode( $text );
			}
		}
	}
	same( 'bytes: short texts', array( 5461, array() ), array( count( $all ), $bad ) );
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
	foreach ( array( 'refuse' => 'refused', 'no-module' => 'no module' ) as $how => $name ) {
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

site( 'two processes of GuardNgin at the same time', static function () {
	$file = ABSPATH . '.htaccess';
	$hsts = array( 'php' => false, 'hsts' => 86400 );
	$both = GuardNgin_Headers::with( GuardNgin_Headers::with( ROOT, $hsts ), array( 'php' => true, 'hsts' => 86400 ) );
	// Another one took the note between the look and the write. WordPress still has the old value in its memory.
	$GLOBALS['wpdb'] = new class() extends Fake_Db {
		public function query( $q ) {
			$sql = is_array( $q ) ? $q[0] : $q;
			return 0 === strpos( $sql, 'INSERT IGNORE' ) && strpos( json_encode( $q ), 'htaccess_open' ) ? 0 : parent::query( $q );
		}
	};
	$node = fileinode( $file );
	$r    = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	same( 'two: the second one does nothing', array( false, 1, $node, false ), array( $r['ok'], preg_match( '~at the same time~', $r['message'] ), fileinode( $file ), is_file( $file . '.guardngin' ) ) );
	$GLOBALS['wpdb']    = new Fake_Db();
	$GLOBALS['options'] = array();

	// Without that lock: the other one adds its line and is ready with it, then the test of this one says no.
	foreach ( array( 'the note of the other one' => 'other', 'no note' => '' ) as $name => $key ) {
		$GLOBALS['options']     = array();
		$done                   = false;
		$GLOBALS['W']['codes']  = array( '/page/' => 500 );
		$GLOBALS['W']['during'] = static function ( $url ) use ( &$done, $key, $both, $file ) {
			if ( ! $done && ! strpos( $url, 'guardngin-try' ) && GuardNgin_Headers::here( (string) root() )['hsts'] ) {
				$done = true;
				$old  = root();
				root( $both );
				unset( $GLOBALS['options']['guardngin_htaccess_open'] );
				if ( $key ) {
					$GLOBALS['options']['guardngin_htaccess_open'] = array( 'time' => time(), 'key' => $key, 'file' => $file, 'was' => base64_encode( $old ), 'sum' => md5( $both ) );
				}
			}
		};
		root( ROOT );
		$r = GuardNgin_Fixes::apply( 'hsts', 'automatic' );
		same( "two: $name, only the own line goes", array( false, true, ROOT . H1 ), array( $r['ok'], $done, root() ) );
	}
	unset( $GLOBALS['W']['during'], $GLOBALS['W']['codes'] );

	// Killed, and in the meantime the line of the other one came: only the line of the killed change goes.
	$one                = GuardNgin_Headers::with( ROOT, $hsts );
	$GLOBALS['options'] = array( 'guardngin_htaccess_open' => array( 'time' => time() - 61, 'key' => 'x', 'file' => $file, 'was' => base64_encode( ROOT ), 'sum' => md5( $one ), 'set' => array( GuardNgin_Headers::here( ROOT ), $hsts ) ) );
	root( $both );
	GuardNgin_Rules::finish();
	same( 'two: killed', ROOT . H1, root() );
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
	// Another fix was killed too: that one has its note in its line, and is tested later. Each one goes its own way.
	same( 'two notes: no fix has both', array(), array_intersect( array_keys( GuardNgin_Fixes::FINISH ), array_merge( GuardNgin_Fixes::FILES, array_keys( GuardNgin_Fixes::RULES ) ) ) );
	foreach ( array( 'the .htaccess first', 'the line first', 'switched off' ) as $n => $what ) {
		$killed();
		$line = array( 'key' => 'k', 'time' => time() - 200, 'fix' => 'innodb', 'by' => 'automatic', 'ok' => false, 'message' => 'PHP stopped during this fix.', 'old' => array(), 'new' => array( 'tables' => array( 'wp_a' ) ), 'undone' => 0, 'open' => 0 );
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array( $line );
		$GLOBALS['options'][ GuardNgin_Schedule::FIX_OPEN ] = time() - 200;
		$GLOBALS['wpdb'] = new class() extends Fake_Db {
			public $base_prefix = 'wp_';
			public function get_results( $q = null ) {
				return array( (object) array( 'Name' => 'wp_a', 'Engine' => 'InnoDB' ) );
			}
		};
		if ( 2 === $n ) {
			GuardNgin_Schedule::deactivate();
			GuardNgin_Quiet::over( false );
		} else {
			$n || GuardNgin_Rules::finish();
			GuardNgin_Schedule::finish_fix();
			$n && GuardNgin_Rules::finish();
		}
		$l = GuardNgin_Fixes::log();
		same( "two notes, $what: both end, each once", array( ROOT, false, 1, true, array( 'tables' => array( 'wp_a' ) ), false, false ), array( root(), get_option( 'guardngin_htaccess_open' ), count( $l ), $l[0]['ok'], $l[0]['new'], isset( $l[0]['open'] ), get_option( GuardNgin_Schedule::FIX_OPEN ) ) );
	}
	$GLOBALS['wpdb']    = new Fake_Db();
	$GLOBALS['options'] = array( 'guardngin_htaccess_open' => array( 'x' ) );
	GuardNgin_Rules::finish();
	same( 'killed: an option that says nothing goes', array(), $GLOBALS['options'] );
} );

site( 'somebody writes right behind the last marker', static function () {
	$plain = rtrim( ROOT );
	$file  = ABSPATH . '.htaccess';
	$hsts  = array( 'php' => false, 'hsts' => 86400 );
	// During the test, and the test says no.
	$during = static function ( $change ) use ( $plain, $file ) {
		$GLOBALS['options'] = array();
		root( $plain );
		$done                   = false;
		$GLOBALS['W']['codes']  = array();
		$GLOBALS['W']['during'] = static function () use ( &$done, $change ) {
			if ( ! $done && strpos( (string) root(), 'BEGIN GuardNgin headers' ) ) {
				$done = true;
				root( $change( root() ) );
				$GLOBALS['W']['codes'] = array( '/wp-login.php' => 500 );
			}
		};
		$r = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
		unset( $GLOBALS['W']['during'], $GLOBALS['W']['codes'] );
		return $r;
	};
	$add = "# BEGIN Other\nFileETag None\n# END Other\n";
	$r   = $during( static function ( $t ) use ( $add ) {
		return $t . $add;
	} );
	same( 'behind: a part of a plugin', array( false, "$plain\n$add", false ), array( $r['ok'], root(), get_option( 'guardngin_htaccess_open' ) ) );
	same( 'behind: all is well', false, isset( heads()['htaccess'] ) );
	$r = $during( static function ( $t ) {
		return $t . "Options -Indexes\nFileETag None\n";
	} );
	same( 'behind: a line that did not count stays as it is', "$plain\n# END GuardNgin headersOptions -Indexes\nFileETag None\n", root() );
	same( 'behind: and that is said', array( 'ask', 1 ), array( heads()['htaccess'], preg_match( '~needs a line of its own~', GuardNgin_Check_Security::response()[2]['detail'] ) ) );
	// The markers are twice there, with a line of somebody else in between. The file was deleted here once.
	$r = $during( static function ( $t ) {
		return str_replace( '# END GuardNgin headers', "FileETag None\n# END GuardNgin headers\n# END GuardNgin headers", $t );
	} );
	same( 'behind: only the own lines go', "$plain\n# BEGIN GuardNgin headers\n<IfModule mod_headers.c>\n</IfModule>\nFileETag None\n# END GuardNgin headers\n# END GuardNgin headers", root() );
	same( 'behind: said too', 'ask', heads()['htaccess'] );
	$r = $during( static function ( $t ) {
		return preg_replace( '~# (BEGIN|END) GuardNgin headers~', '', $t );
	} );
	same( 'behind: the markers are gone', array( 0, 1 ), array( substr_count( root(), 'X-Powered-By' ), substr_count( root(), $plain ) ) );
	// It cannot be told: the same line was there before.
	$old = "Header unset X-Powered-By\n" . $plain;
	$new = GuardNgin_Headers::with( $old, array( 'php' => true, 'hsts' => null ) );
	$now = str_replace( '# BEGIN GuardNgin headers', '#', $new ) . 'x';
	root( $now );
	$GLOBALS['options'] = array( 'guardngin_htaccess_open' => array( 'time' => time() - 61, 'key' => 'x', 'file' => $file, 'was' => base64_encode( $old ), 'sum' => md5( $new ), 'set' => array( GuardNgin_Headers::here( $old ), GuardNgin_Headers::here( $new ) ) ) );
	GuardNgin_Rules::finish();
	same( 'doubt: nothing is touched, nothing is forgotten', array( $now, 1 ), array( root(), get_option( 'guardngin_htaccess_open' )['tries'] ) );
	same( 'doubt: said', array( 'ask', 1 ), array( heads()['htaccess'], preg_match( '~^The file \.htaccess could not be put back after a test~', GuardNgin_Check_Security::response()[2]['title'] ) ) );
	same( 'doubt: no other change', false, GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'] );
	root( ROOT );
	$GLOBALS['options']['guardngin_htaccess_open']['next'] = time() - 1;
	GuardNgin_Rules::finish();
	same( 'doubt: a person repaired it', array( ROOT, false, false ), array( root(), get_option( 'guardngin_htaccess_open' ), isset( heads()['htaccess'] ) ) );
	// The test itself says no, and it cannot be told.
	$r = $during( static function ( $t ) {
		return preg_replace( '~# BEGIN GuardNgin headers~', '#', $t ) . "x\nHeader unset X-Powered-By\n";
	} );
	same( 'doubt: the message does not say that the old file is back', array( false, 1 ), array( $r['ok'], preg_match( '~could not come back completely~', $r['message'] ) ) );
	unset( $GLOBALS['options']['guardngin_htaccess_open'] );
	@unlink( $file . '.guardngin' );
	// Killed while HSTS came to the lines for PHP: those come back whole.
	$one = GuardNgin_Headers::with( $plain, array( 'php' => true, 'hsts' => null ) );
	$two = GuardNgin_Headers::with( $one, array( 'php' => true, 'hsts' => 86400 ) );
	foreach ( array( '# x' => "$one\n# x", 'Options x' => $one . 'Options x' ) as $more => $want ) {
		root( $two . $more );
		$GLOBALS['options'] = array( 'guardngin_htaccess_open' => array( 'time' => time() - 61, 'key' => 'x', 'file' => $file, 'was' => base64_encode( $one ), 'sum' => md5( $two ), 'set' => array( GuardNgin_Headers::here( $one ), GuardNgin_Headers::here( $two ) ) ) );
		GuardNgin_Rules::finish();
		same( "behind: the lines of before come back, $more", $want, root() );
	}
} );

site( 'the certificate has the time of the request', static function () {
	// A server that takes the connection and then says nothing.
	$s = stream_socket_server( 'tcp://127.0.0.1:0', $no, $err );
	$p = (int) substr( strrchr( stream_socket_get_name( $s, false ), ':' ), 1 );
	$t = microtime( true );
	$r = GuardNgin_Htaccess::timed( static function () use ( $p ) {
		$GLOBALS['slept'] += GuardNgin_Htaccess::LIMIT - 1.5;
		return array( GuardNgin_Check_Security::ssl_days( '127.0.0.1', $p ), GuardNgin_Htaccess::left() > -0.2 );
	} );
	same( 'certificate: not longer than what is left', array( null, true, true ), array( $r[0], $r[1], microtime( true ) - $t < 1.1 ) );
	$t = microtime( true );
	$r = GuardNgin_Htaccess::timed( static function () use ( $p ) {
		$GLOBALS['slept'] += GuardNgin_Htaccess::LIMIT;
		return GuardNgin_Check_Security::ssl_days( '127.0.0.1', $p );
	} );
	same( 'certificate: no time, no question', array( null, true ), array( $r, microtime( true ) - $t < 0.2 ) );
	same( 'certificate: without such a work it has its own limit', 8, GuardNgin_Htaccess::cap( 8 ) );
	fclose( $s );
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
	$wait( 'http stays http', 'http does not go to the same name with https' );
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
	same( 'other: comes later, so ours goes', 'fix hsts-end', heads()['hsts'] );
	unset( $GLOBALS['W']['own'] );
	$GLOBALS['options'] = array();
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

// ---------------------------------------------------------------- HSTS of somebody else that comes later.

/** The key of the last line of a fix in the log. */
function key_of( $fix ) {
	$key = '';
	foreach ( GuardNgin_Fixes::log() as $l ) {
		$key = $l['fix'] === $fix ? $l['key'] : $key;
	}
	return $key;
}

site( 'HSTS: another place sends it later', static function () {
	$long = 'max-age=63072000; includeSubDomains';
	foreach ( array( 'set' => array( 'yes', 'no' ), 'php' => array( 'yes' ) ) as $in => $ways ) {
		foreach ( $ways as $knows ) {
			$name                 = "later ($in, condition: $knows)";
			$GLOBALS['options']   = array();
			$GLOBALS['W']['expr'] = $knows;
			unset( $GLOBALS['W']['own'], $GLOBALS['W']['own_in'] );
			root( ROOT );
			same( "$name: ours is on", array( true, array( 'max-age=86400' ) ), array( GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'], shown( 'strict-transport-security' ) ) );
			$GLOBALS['W']['own']    = $long;
			$GLOBALS['W']['own_in'] = $in;
			// A server that knows the first condition never sends two, and never the short one. The other one does until the next night.
			same( "$name: what browsers get", 'yes' === $knows ? array( $long ) : array( 'max-age=86400', $long ), shown( 'strict-transport-security' ) );
			same( "$name: seen", array( 'fix hsts-end', 1 ), array( heads()['hsts'], preg_match( '~now: .*63072000~', said( 'hsts' ) ) ) );
			$r = GuardNgin_Fixes::apply( 'hsts-end', 'automatic' );
			same( "$name: ours goes, the other one stays", array( true, ROOT, array( $long ), 0 ), array( $r['ok'], root(), shown( 'strict-transport-security' ), preg_match( '~max-age=0~', $r['message'] ) ) );
			same( "$name: said", array( 'ok', 1 ), array( heads()['hsts'], preg_match( '~took its own line out~', said( 'hsts' ) ) ) );
			same( "$name: it does not come again while the other one is there", array( false, ROOT ), array( GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'], root() ) );
			unset( $GLOBALS['W']['own'], $GLOBALS['options']['guardngin_fix_off'] );
			days_go( 6 );
			same( "$name: the other one is gone, so it waits", 'info', heads()['hsts'] );
			days_go( 1 );
			same( "$name: after 7 days it can start again", 'fix hsts', heads()['hsts'] );
		}
	}
} );

site( 'HSTS: undo while another place sends it', static function () {
	$long = 'max-age=63072000';
	foreach ( array( 'yes', 'no' ) as $knows ) {
		$GLOBALS['options']   = array();
		$GLOBALS['W']['expr'] = $knows;
		unset( $GLOBALS['W']['own'] );
		root( ROOT );
		GuardNgin_Fixes::apply( 'hsts', 'automatic' );
		$GLOBALS['W']['own']    = $long;
		$zero                   = false;
		$GLOBALS['W']['during'] = static function () use ( &$zero ) {
			$zero = $zero || strpos( (string) root(), 'max-age=0' );
		};
		$r = GuardNgin_Fixes::undo( key_of( 'hsts' ) );
		same( "undo ($knows): out at once, never max-age=0", array( true, ROOT, array( $long ), false, 1 ), array( $r['ok'], root(), shown( 'strict-transport-security' ), $zero, preg_match( '~Another place still sends HSTS~', $r['message'] ) ) );
		unset( $GLOBALS['W']['during'] );
	}
	// Alone, but the website gives no answer: the line goes all the same.
	$GLOBALS['options'] = array();
	unset( $GLOBALS['W']['own'] );
	root( ROOT );
	GuardNgin_Fixes::apply( 'hsts', 'automatic' );
	$GLOBALS['W']['dead'] = 'cURL error 28';
	$r                    = GuardNgin_Fixes::undo( key_of( 'hsts' ) );
	same( 'undo: without an answer', array( true, ROOT, 1 ), array( $r['ok'], root(), preg_match( '~could not tell browsers~', $r['message'] ) ) );
	unset( $GLOBALS['W']['dead'] );
	// The other one came while the way out was running: "forget it" would count for both.
	$GLOBALS['options'] = array();
	GuardNgin_Fixes::apply( 'hsts', 'automatic' );
	GuardNgin_Fixes::undo( key_of( 'hsts' ) );
	$GLOBALS['W']['own'] = $long;
	same( 'undo: on the way out and another one comes', array( 'fix hsts-end', true, ROOT ), array( heads()['hsts'], GuardNgin_Fixes::apply( 'hsts-end', 'automatic' )['ok'], root() ) );
} );

site( 'HSTS: which condition does the server know', static function () {
	foreach ( array( array( 'yes', 'yes', 'expr=-z' ), array( 'no', 'yes', 'setifempty' ), array( 'blind', 'yes', 'setifempty' ), array( 'text', 'yes', 'setifempty' ), array( 'void', 'yes', 'setifempty' ) ) as $n => $w ) {
		$GLOBALS['options']    = array();
		$GLOBALS['W']['expr']  = $w[0];
		$GLOBALS['W']['empty'] = $w[1];
		root( ROOT );
		same( "how $n", array( true, 1, 86400 ), array( GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'], substr_count( root(), $w[2] ), GuardNgin_Headers::here( root() )['hsts'] ) );
		days_go( 7 );
		same( "how $n: the next step in the same way", array( true, 1, 2592000 ), array( GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'], substr_count( root(), $w[2] ), GuardNgin_Headers::here( root() )['hsts'] ) );
	}
	// It knows neither: no line, nothing to do for anybody, and not every night.
	foreach ( array( array( 'blind', 'blind' ), array( 'no', 'no' ), array( 'text', 'no' ), array( 'void', 'blind' ), array( 'text', 'void' ) ) as $n => $w ) {
		$GLOBALS['options']    = array();
		$GLOBALS['W']['expr']  = $w[0];
		$GLOBALS['W']['empty'] = $w[1];
		root( ROOT );
		$node = fileinode( ABSPATH . '.htaccess' );
		$r    = GuardNgin_Fixes::apply( 'hsts', 'automatic' );
		same( "neither $n: no line, not for a moment", array( false, ROOT, $node, 0 ), array( $r['ok'], root(), fileinode( ABSPATH . '.htaccess' ), preg_match( '~Another place~', $r['message'] ) ) );
		same( "neither $n: said, and nobody has to do anything", array( 'info', 1, 0 ), array( heads()['hsts'], preg_match( '~^This server does not let GuardNgin switch HSTS on safely\.~', said( 'hsts' ) ), preg_match( '~Ask ~', said( 'hsts' ) ) ) );
		$until = $GLOBALS['options']['guardngin_fix_off']['hsts']['until'];
		same( "neither $n: again after 90 days", array( true, 'fix hsts' ), array( abs( $until - time() - 90 * DAY_IN_SECONDS ) < 100, array( $GLOBALS['options']['guardngin_fix_off']['hsts']['until'] = time() - 1, heads()['hsts'] )[1] ) );
	}
	$GLOBALS['W'] = array( 'how' => 'refuse' ) + $GLOBALS['W'];
	$GLOBALS['options'] = array();
	GuardNgin_Fixes::apply( 'hsts', 'automatic' );
	same( 'neither: a server that refuses these lines', array( 'info', ROOT ), array( heads()['hsts'], root() ) );
	$GLOBALS['W'] = array( 'how' => 'ok' ) + $GLOBALS['W'];
	// Only the files have it, not the home page: seen in the trial. Not remembered as "this server cannot do it".
	$GLOBALS['options'] = array();
	$GLOBALS['W']       = array( 'expr' => 'yes', 'empty' => 'yes', 'own' => 'max-age=63072000', 'own_for' => 'guardngin-try' ) + $GLOBALS['W'];
	root( ROOT );
	for ( $n = 0; $n < 2; $n++ ) {
		$r = GuardNgin_Fixes::apply( 'hsts', 'automatic' );
		same( "how: another one only for files, night $n", array( false, ROOT, 1 ), array( $r['ok'], root(), preg_match( '~Another place~', $r['message'] ) ) );
	}
	// In the same file, but not sent: it has a condition.
	unset( $GLOBALS['W']['own'], $GLOBALS['W']['own_for'] );
	$GLOBALS['options'] = array();
	$line               = "Header always set Strict-Transport-Security \"max-age=999\" env=HTTPS\n";
	root( $line . ROOT );
	same( 'file: a line that is not sent', array( 'info', 1, false, $line . ROOT ), array( heads()['hsts'], preg_match( '~^There is an HSTS line in \.htaccess, but the website does not send it\. .*max-age=999\.~', said( 'hsts' ) ), GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'], root() ) );
	foreach ( array( "Header unset Strict-Transport-Security\n$line" => 'info', "Header always unset \"Strict-Transport-Security\" x\n" => 'fix hsts', "# $line" => 'fix hsts', "Header onsuccess set strict-transport-security max-age=9 env=X\n" => 'info' ) as $text => $is ) {
		$GLOBALS['options'] = array();
		root( $text . ROOT );
		same( 'file: ' . trim( $text ), $is, heads()['hsts'] );
	}
	// The line comes when GuardNgin has its own already: both stay as they are.
	$GLOBALS['options'] = array();
	root( ROOT );
	GuardNgin_Fixes::apply( 'hsts', 'automatic' );
	root( $line . root() );
	same( 'file: beside the own one', 'ok', heads()['hsts'] );
} );

site( 'HSTS: a folder, a port, another name', static function () {
	$GLOBALS['home'] = 'https://www.example.com/shop';
	same( 'folder', array( 'info', 1, false ), array( heads()['hsts'], preg_match( '~in a folder of its address~', said( 'hsts' ) ), GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'] ) );
	$GLOBALS['options']      = array();
	$GLOBALS['home']         = 'https://www.example.com:8443';
	$asked                   = array();
	$days                    = GuardNgin_Headers::$days;
	GuardNgin_Headers::$days = static function ( $host, $port ) use ( &$asked ) {
		$asked = array( $host, $port );
		return 60;
	};
	heads();
	same( 'port: the certificate of this port', array( 'www.example.com', 8443 ), $asked );
	same( 'port: http is asked without it', array(), preg_grep( '~^http://[^/]*:~', $GLOBALS['W']['asked'] ) );
	GuardNgin_Headers::$days = $days;
	unset( $GLOBALS['home'] );
	$GLOBALS['options']    = array();
	$GLOBALS['W']['leads'] = 'https://parking.example.net/';
	same( 'name: http leads to somebody else', array( 'info', 1 ), array( heads()['hsts'], preg_match( '~same name~', said( 'hsts' ) ) ) );
	$GLOBALS['W']['leads'] = 'https://WWW.example.com/';
	same( 'name: control', 'fix hsts', heads()['hsts'] );
} );

// ---------------------------------------------------------------- Late servers, and the time of one request.

/** Do all steps of a fix, as the round does: next request, next clock. Gives the seconds of each request. */
function requests( $fix ) {
	$out = array();
	for ( $n = 0; $n < 4; $n++ ) {
		$at    = $GLOBALS['slept'];
		$r     = GuardNgin_Fixes::apply( $fix, 'automatic' );
		$out[] = (int) ceil( $GLOBALS['slept'] - $at );
		if ( empty( $r['half'] ) ) {
			break;
		}
	}
	return array( $r['ok'], $out );
}

/** Requests that took too long. */
function too_long( $time ) {
	return array_filter(
		$time,
		static function ( $t ) {
			return $t > 18;
		}
	);
}

site( 'a server that reads new files late', static function () {
	foreach ( array( 'hide-php', 'hsts', 'close-includes' ) as $fix ) {
		foreach ( array( 4, 8 ) as $slow ) {
			$GLOBALS['options'] = array();
			$GLOBALS['W']       = array( 'slow' => $slow, 'trylag' => $slow, 'seen' => array() ) + $GLOBALS['W'];
			root( ROOT );
			served( ABSPATH . '.htaccess' );
			$GLOBALS['slept'] += 60;
			list( $ok, $time ) = requests( $fix );
			same( "late $slow s: $fix works, each request under 18 s", array( true, true, array() ), array( $ok, count( $time ) <= 2, too_long( $time ) ) );
			@unlink( ABSPATH . 'wp-includes/.htaccess' );
		}
	}
	// Later than a trial waits: nothing is known, so nothing is written, and it is tried tomorrow and not after months.
	foreach ( array( 'hide-php', 'hsts', 'close-includes' ) as $fix ) {
		foreach ( array( 'ok', 'refuse', 'off' ) as $how ) {
			$GLOBALS['options'] = array();
			$GLOBALS['W']       = array( 'slow' => 30, 'trylag' => 30, 'seen' => array(), 'how' => $how ) + $GLOBALS['W'];
			root( ROOT );
			$node  = fileinode( ABSPATH . '.htaccess' );
			$r     = GuardNgin_Fixes::apply( $fix, 'automatic' );
			$until = $GLOBALS['options']['guardngin_fix_off'][ $fix ]['until'] - time();
			same( "too late ($how): $fix", array( false, $node, false, 1, true ), array( $r['ok'], fileinode( ABSPATH . '.htaccess' ), is_file( ABSPATH . 'wp-includes/.htaccess' ), preg_match( '~did not show in time~', $r['message'] ), $until <= DAY_IN_SECONDS ) );
		}
	}
	// Late, and then it refuses: known in the trial, so the folder wp-includes never answers 500.
	$GLOBALS['options'] = array();
	$GLOBALS['W']       = array( 'slow' => 0, 'trylag' => 4, 'seen' => array(), 'how' => 'refuse' ) + $GLOBALS['W'];
	$r                  = GuardNgin_Fixes::apply( 'close-includes', 'automatic' );
	same( 'late and refused: never in wp-includes', array( false, 1, false ), array( $r['ok'], preg_match( '~does not allow~', $r['message'] ), is_file( ABSPATH . 'wp-includes/.htaccess' ) ) );
} );

site( 'too much work is no refusal', static function () {
	$n                      = 0;
	$GLOBALS['W']['during'] = static function ( $url ) use ( &$n ) {
		$GLOBALS['W']['busy'] = strpos( $url, 'guardngin-try' ) && $n++ < 2 ? 508 : 0;
	};
	same( 'busy: 508 in the trial, then it works', true, GuardNgin_Fixes::apply( 'hide-php', 'automatic' )['ok'] );
	unset( $GLOBALS['W']['during'], $GLOBALS['W']['busy'] );
} );

site( 'slow pages: no request takes longer than 18 seconds', static function () {
	foreach ( array( 0.5, 1.2, 2, 3.5 ) as $each ) {
		foreach ( array( 'hide-php', 'hsts', 'close-includes' ) as $fix ) {
			$GLOBALS['options']     = array();
			$GLOBALS['W']['during'] = static function () use ( $each ) {
				$GLOBALS['slept'] += $each;
			};
			root( ROOT );
			$GLOBALS['W']['seen'] = array();
			list( $ok, $time )    = requests( $fix );
			same( "slow pages $each s: $fix", array( array(), true ), array( too_long( $time ), $ok || ( ROOT === root() && ! is_file( ABSPATH . 'wp-includes/.htaccess' ) ) ) );
			if ( $ok ) {
				$at = $GLOBALS['slept'];
				same( "slow pages $each s: $fix, undo", array( true, true ), array( GuardNgin_Fixes::undo( key_of( $fix ) )["ok"], round( $GLOBALS["slept"] - $at, 3 ) <= 18 ) );
			}
			@unlink( ABSPATH . 'wp-includes/.htaccess' );
		}
	}
	unset( $GLOBALS['W']['during'] );
} );

site( 'the second half comes in the same round, and only once', static function () {
	$GLOBALS['W']['during'] = static function ( $url ) {
		$GLOBALS['slept'] += strpos( $url, 'guardngin-try' ) ? 3.5 : 0.5;
	};
	$GLOBALS['W']['trylag'] = 5;
	$card = static function () {
		$GLOBALS['options']['guardngin_results'] = array( 'security' => array( 'time' => time(), 'items' => array( array( 'id' => 'security-php-version', 'status' => 'fix', 'fix' => 'hide-php', 'title' => 'x', 'detail' => '', 'step' => 'response' ) ) ) );
	};
	$card();
	$round = array();
	for ( $n = 0; $n < 3; $n++ ) {
		$did     = GuardNgin_Fixes::next();
		$round[] = array( $did, root() === ROOT );
	}
	same( 'half: trial, change, and then no third time', array( array( array( 'security:response' ), true ), array( array( 'security:response' ), false ), array( null, false ) ), $round );
	same( 'half: said in the log', array( true, false, true ), array( ! empty( GuardNgin_Fixes::log()[0]['half'] ), GuardNgin_Fixes::log()[0]['ok'], GuardNgin_Fixes::log()[1]['ok'] ) );
	// The database does not keep what the trial showed: not again and again in one round.
	$GLOBALS['options'] = array();
	$GLOBALS['refuse']  = 'guardngin_htaccess_tried';
	root( ROOT );
	$card();
	same( 'half: only once more', array( array( 'security:response' ), array( 'security:response' ), null, ROOT ), array( GuardNgin_Fixes::next(), GuardNgin_Fixes::next(), GuardNgin_Fixes::next(), root() ) );
	unset( $GLOBALS['refuse'] );
	foreach ( array( 'hide-php', 'hsts', 'close-includes' ) as $fix ) {
		$GLOBALS['options'] = array();
		root( ROOT );
		list( $ok, $time ) = requests( $fix );
		$known             = isset( $known ) ? $known : get_option( 'guardngin_htaccess_tried' );
		same( "half: $fix in two requests", array( true, 2, array() ), array( $ok, count( $time ), too_long( $time ) ) );
	}
	unlink( ABSPATH . 'wp-includes/.htaccess' );
	// Slow pages, and no trial was needed: that is no first half.
	$GLOBALS['W']['during'] = static function () {
		$GLOBALS['slept'] += 3.2;
	};
	$GLOBALS['options']     = array( 'guardngin_htaccess_tried' => $known );
	root( ROOT );
	$old = $GLOBALS['uploads'] . '/guardngin-try-old';
	mkdir( $old );
	touch( $old . '/closed.txt' );
	touch( $old, time() - 7200 );
	$r = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	same( 'half: not because of slow pages', array( false, true, 1, ROOT ), array( $r['ok'], empty( $r['half'] ), preg_match( '~no clear answer~', $r['message'] ), root() ) );
	same( 'half: the folder of an old trial goes, also when no trial is needed', false, is_dir( $old ) );
	unset( $GLOBALS['W']['during'], $GLOBALS['W']['trylag'] );
} );

// ---------------------------------------------------------------- GuardNgin leaves.

/** Titles of all lines in History. */
function history() {
	return array_column( GuardNgin_Events::all( 0, 0 ), 'title' );
}

site( 'GuardNgin leaves: only what is true is said', static function () {
	$ended = 'HSTS ended together with GuardNgin';
	$left  = 'Lines of GuardNgin are still in a file';
	$else  = 'Somebody else wrote lines between the lines of GuardNgin';
	$run   = static function ( $text ) use ( $ended, $left, $else ) {
		$GLOBALS['options'] = array( 'guardngin_headers' => array( 'since' => 5 ) );
		root( $text );
		GuardNgin_Schedule::deactivate();
		GuardNgin_Quiet::over( false );
		return array( root(), in_array( $ended, history(), true ), in_array( $left, history(), true ), in_array( $else, history(), true ), isset( $GLOBALS['options']['guardngin_headers'] ) );
	};
	$full = GuardNgin_Headers::with( ROOT, array( 'php' => true, 'hsts' => 86400 ) );
	same( 'leave: normal', array( ROOT, true, false, false, false ), $run( $full ) );
	// A line of somebody else between the markers stays, in the condition around it.
	$with = str_replace( "\n</IfModule>\n# END GuardNgin", "\nHeader set X-Frame-Options DENY\n</IfModule>\n# END GuardNgin", $full );
	same( 'leave: a foreign line stays', array( ROOT . "<IfModule mod_headers.c>\nHeader set X-Frame-Options DENY\n</IfModule>\n", true, false, true, false ), $run( $with ) );
	// Half of the markers: nobody knows where the part ends.
	$half = str_replace( "# END GuardNgin headers\n", '', $full );
	same( 'leave: markers are broken', array( $half, false, true ), array_slice( $run( $half ), 0, 3 ) );
	$twice = $full . "# BEGIN GuardNgin headers\nx\n# END GuardNgin headers\n";
	same( 'leave: markers are there twice', array( $twice, false, true ), array_slice( $run( $twice ), 0, 3 ) );
	if ( function_exists( 'posix_geteuid' ) && posix_geteuid() ) {
		foreach ( array( 'folder' => rtrim( ABSPATH, '/' ), 'file' => ABSPATH . '.htaccess' ) as $name => $what ) {
			root( $full );
			$h = fopen( ABSPATH . '.htaccess', 'r+' );
			'file' === $name ? flock( $h, LOCK_EX ) : chmod( $what, 0555 );
			$GLOBALS['options'] = array( 'guardngin_headers' => array( 'since' => 5 ) );
			GuardNgin_Schedule::deactivate();
			GuardNgin_Quiet::over( false );
			'file' === $name ? fclose( $h ) : chmod( $what, 0755 );
			$say = implode( array_map( static function ( $e ) {
				return $e['data']['what'] ?? '';
			}, GuardNgin_Events::all( 0, 0 ) ) );
			same( "leave: the $name cannot be written", array( $full, false, true, true, 1 ), array( root(), in_array( $ended, history(), true ), in_array( $left, history(), true ), isset( $GLOBALS['options']['guardngin_headers'] ), preg_match( '~\.htaccess.*BEGIN GuardNgin headers.*END GuardNgin headers.*go on to open~', $say ) ) );
		}
	}
} );

site( 'another version of GuardNgin comes', static function () {
	$open = static function () {
		$GLOBALS['options'] = array( 'guardngin_htaccess_open' => array( 'time' => time(), 'key' => 'x', 'file' => ABSPATH . '.htaccess', 'was' => base64_encode( ROOT ), 'sum' => md5( ROOT . H1 ) ) );
		root( ROOT . H1 );
	};
	$open();
	// As WordPress asks it before the new files take the place of the old ones.
	$hooks            = isset( $GLOBALS['hooks'] ) ? $GLOBALS['hooks'] : array();
	$GLOBALS['hooks'] = array();
	GuardNgin_Schedule::init();
	$ask = static function ( $source ) {
		return apply_filters( 'upgrader_source_selection', $source );
	};
	same( 'version: another plugin', array( '/tmp/x/other/', ROOT . H1 ), array( $ask( '/tmp/x/other/' ), root() ) );
	same( 'version: an error passes', true, is_wp_error( $ask( new WP_Error( 'x', 'y' ) ) ) );
	same( 'version: the open change goes back before the files change', array( '/tmp/x/guardngin/', ROOT, false ), array( $ask( '/tmp/x/guardngin/' ), root(), get_option( 'guardngin_htaccess_open' ) ) );
	$GLOBALS['hooks'] = $hooks;
	$open();
	$GLOBALS['options']['guardngin_version'] = '1.3.2';
	$GLOBALS['stub_admin']                   = true;
	GuardNgin_Schedule::upgrade();
	same( 'version: and in the first request of the new one', array( ROOT, false ), array( root(), get_option( 'guardngin_htaccess_open' ) ) );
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
	foreach ( array( 'refuse' => 'does not allow', 'off' => 'did not show in time' ) as $how => $why ) {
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
