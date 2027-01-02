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
		if ( ! empty( $W['only_home'] ) && 'http://www.example.com/' !== $url ) {
			return $say( 200, 'plain' ); // WordPress leads the home page to https, and no other page.
		}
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
	if ( ( 'refuse' === $W['how'] && preg_match( '~^(Header|Require) ~m', $all ) ) || ( 'broken' === $W['how'] && preg_match( '~GuardNgin (headers|logs)~', $text ) ) || preg_match( '~^(<<<|broken)~m', $all ) ) {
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
	foreach ( GuardNgin_Runner::step( 'security', 'response', new GuardNgin_Job() ) as $i ) {
		$i                 = GuardNgin_Fixes::judge( $i );
		$out[ substr( $i['id'], 9 ) ] = $i['status'] . ( 'fix' === $i['status'] ? ' ' . $i['fix'] : '' );
	}
	return $out;
}

/** Do all requests of a fix, as the round does. Gives its last answer, and time = the seconds of each request. */
function whole( $fix, $between = 2 ) {
	$time = array();
	do {
		rested();
		$at     = $GLOBALS['slept'];
		$r      = GuardNgin_Fixes::apply( $fix, 'automatic' );
		$time[] = round( $GLOBALS['slept'] - $at, 3 );
		if ( ! empty( $r['half'] ) ) {
			$GLOBALS['slept'] += $between;
			GuardNgin_Htaccess::finish(); // A visitor comes in between.
		}
	} while ( ! empty( $r['half'] ) && count( $time ) < 99 );
	return $r + array( 'time' => $time );
}

/** The same, for a test that only needs to know if it worked. */
function requests( $fix ) {
	$r = whole( $fix );
	return array( $r['ok'], $r['time'] );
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

site( 'a folder that PHP may not read', static function () {
	GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	same( 'closed: before, HSTS can go in', false, strpos( said( 'hsts' ), 'may not look' ) );
	chmod( ABSPATH, 0300 );
	$say = said( 'hsts' );
	chmod( ABSPATH, 0755 );
	same( 'closed: another website may be in it, so nothing goes in', true, false !== strpos( $say, 'GuardNgin may not look whether another website is in a folder of this one' ) );
	$file = ABSPATH . 'wp-includes/.htaccess';
	file_put_contents( $file, 'Options -Indexes' );
	chmod( dirname( $file ), 0 );
	GuardNgin_Sight::start(); // In one request the rights of a folder are asked once.
	$is = GuardNgin_Htaccess::read( $file );
	chmod( dirname( $file ), 0755 );
	GuardNgin_Sight::start();
	same( 'closed: a file that nobody can see is not called missing', array( false, 'Options -Indexes' ), array( $is, GuardNgin_Htaccess::read( $file ) ) );
	unlink( $file );
	same( 'closed: this one is really not there', null, GuardNgin_Htaccess::read( $file ) );
	GuardNgin_Sight::stop();
} );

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
	$r = whole( 'hide-php' );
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
	$r = whole( 'hide-php' );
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
	// The same with the rule for https, which is a part of its own.
	$rule               = GuardNgin_Https::with( ROOT, true );
	$none               = GuardNgin_Headers::here( ROOT );
	$GLOBALS['options'] = array( 'guardngin_htaccess_open' => array( 'time' => time() - 61, 'key' => 'x', 'file' => $file, 'was' => base64_encode( ROOT ), 'sum' => md5( $rule ), 'set' => array( $none, $none, true ) ) );
	root( $rule . "# others\n" );
	GuardNgin_Rules::finish();
	same( 'two: killed, the rule for https', array( true, ROOT . "# others\n" ), array( $rule !== ROOT, root() ) );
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
	// After five tries no request of a visitor tries it any more. The checks and the repairs still do.
	$tired = static function () use ( $killed ) {
		$killed();
		$GLOBALS['options']['guardngin_htaccess_open'] += array( 'tries' => 5, 'next' => time() - 1 );
		GuardNgin_Rules::finish();
	};
	foreach ( array( 'response', 'https' ) as $step ) {
		$tired();
		GuardNgin_Check_Security::$step();
		same( "killed: the check $step alone writes nothing", array( ROOT . H1, 5 ), array( root(), get_option( 'guardngin_htaccess_open' )['tries'] ) );
		GuardNgin_Runner::step( 'security', $step, new GuardNgin_Job() );
		same( "killed: the upkeep before $step puts it back", array( ROOT, false ), array( root(), get_option( 'guardngin_htaccess_open' ) ) );
	}
	$GLOBALS['options'] = array();
	GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	$want = root();
	$tired();
	same( 'killed: a repair puts it back first, and then works as always', array( true, true, $want, false ), array( GuardNgin_Fixes::apply( 'hide-php', 'automatic' )['ok'], $want !== ROOT, root(), get_option( 'guardngin_htaccess_open' ) ) );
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
	foreach ( array( '# x' => "$one\n# x", '   # x' => "$one\n   # x", "\t# x" => "$one\n\t# x", 'Options x' => $one . 'Options x' ) as $more => $want ) {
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
	// 0.75 seconds. Its own limit would be 4: the room between is for a busy computer. One that was busier than that is asked once more.
	for ( $n = 0, $ok = false; $n < 5 && ! $ok; $n++ ) {
		$t  = microtime( true );
		$r  = GuardNgin_Htaccess::timed( static function () use ( $p ) {
			$GLOBALS['slept'] += GuardNgin_Htaccess::LIMIT - 1.5;
			return array( GuardNgin_Check_Security::ssl_days( '127.0.0.1', $p ), GuardNgin_Htaccess::left() > -2 );
		} );
		$ok = $r[1] && microtime( true ) - $t < 3.5;
	}
	same( 'certificate: not longer than what is left', array( null, true ), array( $r[0], $ok ) );
	$c = @stream_socket_accept( $s, 0 );
	same( 'certificate: it was asked for', true, (bool) $c );
	while ( $c ) {
		fclose( $c );
		$c = @stream_socket_accept( $s, 0 );
	}
	$r = GuardNgin_Htaccess::timed( static function () use ( $p ) {
		$GLOBALS['slept'] += GuardNgin_Htaccess::LIMIT;
		return GuardNgin_Check_Security::ssl_days( '127.0.0.1', $p );
	} );
	same( 'certificate: no time, no question', array( null, false ), array( $r, @stream_socket_accept( $s, 0 ) ) );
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
	$GLOBALS['W']['only_home'] = true;
	$wait( 'only the home page leads to https', 'on every page' );
	unset( $GLOBALS['W']['only_home'] );
	$GLOBALS['home'] = 'http://www.example.com';
	same( 'wait: http address, that has a point of its own', array( false, 1 ), array( isset( heads()['hsts'] ), preg_match( '~still uses http\.~', GuardNgin_Fixes::apply( 'hsts' )['message'] ) ) );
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
	// Alone, but there is no time for the whole test: browsers are told all the same. The line for it works already.
	$GLOBALS['options'] = array();
	unset( $GLOBALS['W']['own'] );
	root( ROOT );
	GuardNgin_Fixes::apply( 'hsts', 'automatic' );
	$GLOBALS['W']['dead'] = 'cURL error 28';
	$r                    = GuardNgin_Fixes::undo( key_of( 'hsts' ) );
	same( 'undo: without an answer', array( true, 0, 1 ), array( $r['ok'], GuardNgin_Headers::here( root() )['hsts'], preg_match( '~to forget it~', $r['message'] ) ) );
	unset( $GLOBALS['W']['dead'] );
	$GLOBALS['options'] = array();
	root( ROOT );
	GuardNgin_Fixes::apply( 'hsts', 'automatic' );
	$GLOBALS['W']['codes'] = array( '/' => 500 );
	$r                     = GuardNgin_Fixes::undo( key_of( 'hsts' ) );
	same( 'undo: with an error the line goes', array( true, ROOT, 1 ), array( $r['ok'], root(), preg_match( '~could not tell browsers~', $r['message'] ) ) );
	$GLOBALS['W']['codes'] = array();
	root( ROOT );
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

site( 'a marker is gone', static function () {
	foreach ( array( '# BEGIN GuardNgin headers', '# END GuardNgin headers' ) as $mark ) {
		$GLOBALS['options'] = array();
		root( ROOT );
		foreach ( array( 'hide-php', 'hsts' ) as $fix ) {
			GuardNgin_Fixes::apply( $fix, 'automatic' );
		}
		$text = str_replace( "$mark\n", '', root() );
		root( $text );
		same( "marker: without $mark, HSTS is still sent", array( 'max-age=86400' ), shown( 'strict-transport-security' ) );
		same( "marker: without $mark, no other place is blamed", array( 'info', 0, 1 ), array( heads()['hsts'], preg_match( '~[Aa]nother place~', said( 'hsts' ) ), preg_match( '~line of GuardNgin has lost its marker.*max-age=86400~', said( 'hsts' ) ) ) );
		same( "marker: without $mark, no guess about the cause", array( 'ask', 0 ), array( heads()['htaccess'], preg_match( '~same moment~', said( 'htaccess' ) ) ) );
		foreach ( array( 'hide-php', 'hsts' ) as $fix ) {
			$r = GuardNgin_Fixes::undo( key_of( $fix ) );
			same( "marker: without $mark, undo of $fix", array( false, 1, 0, $text ), array( $r['ok'], preg_match( '~damaged.*A person has to look~', $r['message'] ), preg_match( '~not there any more~', $r['message'] ), root() ) );
		}
		// A line of somebody else is still a line of somebody else.
		root( str_replace( 'max-age=86400', 'max-age=63072000; includeSubDomains', $text ) );
		same( "marker: without $mark, a changed line is not ours", 0, preg_match( '~lost its marker~', said( 'hsts' ) ) );
	}
	$GLOBALS['options'] = array();
	root( ROOT );
	GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	$key = key_of( 'hide-php' );
	root( ROOT );
	// The same line in another place, and our part is in order: a person copied it, so it is not ours to change.
	root( GuardNgin_Headers::with( ROOT, array( 'php' => false, 'hsts' => 86400 ) ) );
	$line = implode( "\n", preg_grep( '~max-age~', explode( "\n", root() ) ) );
	root( GuardNgin_Headers::with( ROOT, array( 'php' => true, 'hsts' => null ) ) . "$line\n" );
	same( 'marker: a copy of the line', 0, preg_match( '~lost its marker~', said( 'hsts' ) ) );
	root( ROOT );
	same( 'marker: control, the lines are really gone', 1, preg_match( '~not there any more~', GuardNgin_Fixes::undo( $key )['message'] ) );
} );

// ---------------------------------------------------------------- Late servers, and the time of one request.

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
			same( "late $slow s: $fix works, each request under 18 s", array( true, array() ), array( $ok, too_long( $time ) ) );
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
			$r     = whole( $fix );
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

/** Every answer takes so many seconds. */
function each_takes( $seconds ) {
	$n                      = 0;
	$GLOBALS['W']['during'] = static function () use ( $seconds, &$n ) {
		$all               = (array) $seconds;
		$GLOBALS['slept'] += $all[ $n++ % count( $all ) ];
	};
}

/** The files as they were? */
function untouched() {
	return ROOT === root() && ! is_file( ABSPATH . 'wp-includes/.htaccess' );
}

/** Start again with nothing changed. */
function again() {
	$GLOBALS['options'] = array();
	@unlink( ABSPATH . 'wp-includes/.htaccess' );
	root( ROOT );
	$GLOBALS['W']['seen'] = array();
	rested();
}

/** A time that jumps, the same in every run. */
function jumping() {
	mt_srand( 7 );
	$out = array();
	for ( $n = 0; $n < 97; $n++ ) {
		$out[] = mt_rand( 10, 60 ) / 10;
	}
	return $out;
}

site( 'slow pages: as many requests as needed, none longer than 18 seconds', static function () {
	foreach ( array( '0.5' => 0.5, '2' => 2, '3' => 3, '5' => 5, '8' => 8, '1 to 6' => jumping() ) as $name => $each ) {
		foreach ( array( 'hide-php', 'hsts', 'close-includes' ) as $fix ) {
			again();
			each_takes( $each );
			$r = whole( $fix );
			same( "slow $name s: $fix", array( true, array(), false, false, false ), array( $r['ok'], too_long( $r['time'] ), untouched(), get_option( 'guardngin_steps' ), get_option( 'guardngin_htaccess_open' ) ) );
			same( "slow $name s: $fix, one line in the log", array( 1, true, false ), array( count( GuardNgin_Fixes::log() ), GuardNgin_Fixes::log()[0]['ok'], isset( GuardNgin_Fixes::log()[0]['half'] ) ) );
			$at = $GLOBALS['slept'];
			$u  = GuardNgin_Fixes::undo( key_of( $fix ) );
			same( "slow $name s: $fix, undo", array( true, true, 'hsts' !== $fix, 'hsts' === $fix ? 0 : null ), array( $u['ok'], round( $GLOBALS['slept'] - $at, 3 ) <= 18, untouched(), GuardNgin_Headers::here( root() )['hsts'] ) );
		}
	}
	// Slower than that: the reason, and nothing was written, not even for a moment. lane gentle: one question without an answer is enough.
	foreach ( array( 9.5, 11, 14, 60 ) as $each ) {
		foreach ( array( 'hide-php', 'hsts', 'close-includes' ) as $fix ) {
			again();
			each_takes( $each );
			$node = fileinode( ABSPATH . '.htaccess' );
			$r    = whole( $fix );
			same( "too slow $each s: $fix", array( false, 1, array(), true, $node ), array( $r['ok'], preg_match( $each > 12 ? '~only up to 8 seconds|no clear answer|gives no answer within~' : '~only up to 8 seconds~', $r['message'] ), too_long( $r['time'] ), untouched(), fileinode( ABSPATH . '.htaccess' ) ) );
		}
	}
	// lane gentle: an answer that does not come is not asked again in this round, because its page can still be at work. Nothing was changed.
	again();
	$n                      = 0;
	$GLOBALS['W']['during'] = static function () use ( &$n ) {
		$GLOBALS['slept'] += 0 === ++$n % 4 ? 60 : 1;
	};
	same( 'slow: some answers do not come', array( false, true, true ), array( whole( 'hide-php' )['ok'], untouched(), $GLOBALS['options']['guardngin_fix_off']['hide-php']['until'] - time() <= DAY_IN_SECONDS ) );
	again();
	unset( $GLOBALS['W']['during'] );
} );

/** Requests until the change is in place and waits for its test. */
function until_open( $fix ) {
	for ( $n = 0; $n < 50; $n++ ) {
		rested();
		$r = GuardNgin_Fixes::apply( $fix, 'automatic' );
		if ( get_option( 'guardngin_htaccess_open' ) || empty( $r['half'] ) ) {
			return ! empty( $r['half'] );
		}
		$GLOBALS['slept'] += 2;
	}
	return false;
}

site( 'the way back when a step is missing', static function () {
	foreach ( array( 'hide-php', 'hsts', 'close-includes' ) as $fix ) {
		again();
		each_takes( 8 );
		same( "missing: $fix is in place", array( true, false, true ), array( until_open( $fix ), untouched(), (bool) get_option( 'guardngin_steps' ) ) );
		$GLOBALS['slept'] += 290;
		GuardNgin_Htaccess::finish();
		same( "missing: $fix, not too early", false, untouched() );
		$GLOBALS['slept'] += 11;
		GuardNgin_Htaccess::finish();
		same( "missing: $fix, back after 5 minutes", array( true, false ), array( untouched(), get_option( 'guardngin_htaccess_open' ) ) );
		same( "missing: $fix, not again tonight", true, isset( $GLOBALS['options']['guardngin_fix_off'][ $fix ] ) );
		$log = GuardNgin_Fixes::log();
		each_takes( 1 );
		unset( $GLOBALS['options']['guardngin_fix_off'] );
		same( "missing: $fix, later it works", true, whole( $fix )['ok'] );
		same( "missing: $fix, the old line says so", array( false, 1 ), array( isset( GuardNgin_Fixes::log()[0]['half'] ), preg_match( '~^The test was interrupted\. .* tries it again by itself~', GuardNgin_Fixes::log()[0]['message'] ) ) );
	}
	// The next step comes, but the old content is back already.
	again();
	each_takes( 8 );
	until_open( 'hide-php' );
	GuardNgin_Htaccess::back();
	$r = whole( 'hide-php' );
	same( 'missing: nobody goes on with a change that is gone', array( false, true, 1 ), array( $r['ok'], untouched(), preg_match( '~no clear answer~', $r['message'] ) ) );
	// put() also writes other files. What is in those, or was written into an old one, never comes into this one.
	$other = ABSPATH . 'wp-content/other.htaccess';
	foreach ( array( 'refused' => "seen\n", 'written' => "Deny from all\n" ) as $kind => $seen ) {
		again();
		each_takes( 8 );
		until_open( 'hide-php' );
		file_put_contents( $other, "Deny from all\n" );
		$h = fopen( $other, 'r+' );
		same( "another file, $kind", 'written' === $kind, GuardNgin_Htaccess::put( $other, "# new\n", $seen ) );
		'written' === $kind && fwrite( $h, 'Somebody' );
		fclose( $h );
		same( "another file, $kind: this one comes back as it was", array( true, true, false ), array( GuardNgin_Htaccess::back(), untouched(), get_option( 'guardngin_htaccess_open' ) ) );
		unlink( $other );
	}
	// Between two requests somebody writes into the file.
	again();
	each_takes( 8 );
	until_open( 'hide-php' );
	file_put_contents( ABSPATH . '.htaccess', "# mine\n" . root() );
	$r = whole( 'hide-php' );
	same( 'missing: a line of somebody else in between stays', array( 0, 1 ), array( strpos( root(), "# mine\n" ), (int) ( false === get_option( 'guardngin_htaccess_open' ) ) ) );
	// The page becomes bad while the change waits.
	again();
	each_takes( 5 );
	until_open( 'hide-php' );
	$GLOBALS['W']['codes'] = array( '/' => 500, '/page/' => 500, '/wp-login.php' => 500 );
	$r                     = whole( 'hide-php' );
	same( 'missing: an error in a later request', array( false, true ), array( $r['ok'], untouched() ) );
	$GLOBALS['W']['codes'] = array();
	again();
	unset( $GLOBALS['W']['during'] );
} );

site( 'the rules of the steps', static function () {
	// A website that is slow, and a server that follows late: at least three tries, whatever the clock says.
	foreach ( array( 'hide-php', 'close-includes' ) as $fix ) {
		again();
		each_takes( 8 );
		$GLOBALS['W']['trylag'] = 70;
		same( "steps: late and slow, $fix", true, whole( $fix, 60 )['ok'] );
		unset( $GLOBALS['W']['trylag'] );
	}
	// The change and the first question after it are one request: a website that is broken now does not wait for the timer.
	foreach ( array( 3, 5, 8 ) as $each ) {
		again();
		each_takes( $each );
		$GLOBALS['W']['asked'] = array();
		until_open( 'hide-php' );
		$n = 0;
		foreach ( array_keys( $GLOBALS['options']['guardngin_steps']['steps'] ) as $name ) {
			$n += $n || preg_match( '~^\d+ change$~', $name ) ? 1 : 0;
		}
		same( "steps: a question right after the change, $each s", true, $n > 2 );
	}
	// What a trial has shown is not asked again in these days.
	again();
	each_takes( 0.1 );
	foreach ( array( true, false ) as $first ) {
		$GLOBALS['W']['asked'] = array();
		root( ROOT );
		GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
		same( 'steps: the trial, ' . ( $first ? 'first time' : 'known' ), $first, array() !== preg_grep( '~guardngin-try~', $GLOBALS['W']['asked'] ) );
	}
	// WordPress itself needed 6 seconds before the work began: that comes from the time of the request.
	foreach ( array( 3, 5, 8, array( 4.9, 11.9 ) ) as $each ) {
		again();
		each_takes( $each );
		$time = array();
		do {
			rested();
			$at                             = $GLOBALS['slept'];
			$_SERVER['REQUEST_TIME_FLOAT'] = GuardNgin_Htaccess::now() - 6;
			$r                              = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
			$time[]                         = $GLOBALS['slept'] - $at;
		} while ( ! empty( $r['half'] ) && count( $time ) < 40 );
		same( 'steps: a slow start, ' . json_encode( $each ), array( true, true ), array( $r['ok'], max( $time ) <= 15.51 ) );
	}
	// One slow answer is a busy moment, two are a slow website.
	foreach ( array( 1 => array( 8, 10, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8, 8 ), 2 => array( 8, 10, 10, 8, 8, 8, 8, 8 ) ) as $n => $each ) {
		again();
		each_takes( $each );
		same( "steps: $n slow answers", 1 === $n, whole( 'hide-php' )['ok'] );
	}
	unset( $_SERVER['REQUEST_TIME_FLOAT'] );
	// What HSTS will be is decided before the file changes.
	again();
	each_takes( 8 );
	same( 'steps: HSTS says how long', 1, preg_match( '~HSTS is on, for 1 day:~', whole( 'hsts' )['message'] ) );
	// Proven, but PHP stopped before it was said: the next request says it.
	again();
	each_takes( 8 );
	until_open( 'hide-php' );
	unset( $GLOBALS['options']['guardngin_htaccess_open'] );
	@unlink( ABSPATH . '.htaccess.guardngin' );
	same( 'steps: proven already', array( true, false ), array( whole( 'hide-php' )['ok'], untouched() ) );
	// Somebody writes into the old file in the same request, and that request has no time for the end of the test.
	again();
	each_takes( 8 );
	$h    = fopen( ABSPATH . '.htaccess', 'r+' );
	$wait = $GLOBALS['W']['during'];
	$GLOBALS['W']['during'] = static function () use ( &$h, $wait ) {
		$wait();
		if ( $h && strpos( (string) root(), 'GuardNgin headers' ) ) {
			fseek( $h, 0, SEEK_END );
			fwrite( $h, "# mine\n" );
			fclose( $h );
			$h = null;
		}
	};
	$r = whole( 'hide-php' );
	same( 'steps: into the old file, and its change stays', array( false, ROOT . "# mine\n", 1, false ), array( $r['ok'], root(), preg_match( '~changed the same file at the same time~', $r['message'] ), get_option( 'guardngin_steps' ) ) );
	// The website got another address, or the test never ends: the change goes back.
	foreach ( array( 'siteurl', 'runs' ) as $what ) {
		again();
		each_takes( 8 );
		until_open( 'hide-php' );
		$key = $GLOBALS['options']['guardngin_steps']['open'];
		if ( 'runs' === $what ) {
			$GLOBALS['options']['guardngin_steps']['runs'] = 80;
			$r = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
			same( 'steps: no end', array( false, false, 1, true, false ), array( $r['ok'], ! empty( $r['half'] ), preg_match( '~did not come to an end~', $r['message'] ), untouched(), get_option( 'guardngin_steps' ) ) );
		} else {
			$GLOBALS['options']['siteurl'] = 'https://new.example.com';
			$r = GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
			same( 'steps: another address, from the start', array( true, true, 1 ), array( ! empty( $r['half'] ), untouched(), $GLOBALS['options']['guardngin_steps']['runs'] ) );
			unset( $GLOBALS['options']['siteurl'] );
		}
	}
	// A note of somebody else does not wait because this work goes on.
	again();
	each_takes( 8 );
	GuardNgin_Fixes::apply( 'hide-php', 'automatic' );
	root( ROOT . H1 );
	$GLOBALS['options']['guardngin_htaccess_open'] = array( 'time' => (int) GuardNgin_Htaccess::now() - 61, 'key' => 'other', 'file' => ABSPATH . '.htaccess', 'was' => base64_encode( ROOT ), 'sum' => md5( ROOT . H1 ) );
	GuardNgin_Htaccess::finish();
	same( 'steps: the note of another process goes back in time', ROOT, root() );
	// And nobody else takes the place of a change that waits.
	again();
	until_open( 'hide-php' );
	$now               = root();
	$GLOBALS['slept'] += 100;
	$why               = GuardNgin_Htaccess::timed( static function () {
		return GuardNgin_Htaccess::change( ABSPATH . 'wp-includes/.htaccess', null, "# x\n", static function () {
			return true;
		} );
	} );
	same( 'steps: one change at a time', array( 'busy', $now, false ), array( $why, root(), is_file( ABSPATH . 'wp-includes/.htaccess' ) ) );
	// When the next steps never come, the next try is after 6 days and not after 90.
	$until = $GLOBALS['options']['guardngin_fix_off']['hide-php']['until'] - time();
	same( 'steps: the next try', true, $until > 5 * DAY_IN_SECONDS && $until <= 6 * DAY_IN_SECONDS );
	GuardNgin_Htaccess::back();
	again();
	unset( $GLOBALS['W']['during'] );
} );

site( 'PHP is killed in a step', static function () {
	// Every moment of the whole change once: at each question, and each time before GuardNgin remembers a step. The request ends
	// there, without any of our own code after it. Then the next step never comes, or it comes at once.
	foreach ( array( 'hide-php', 'hsts', 'close-includes' ) as $fix ) {
		foreach ( array( false, true ) as $goes_on ) {
			$bad = array();
			$yes = 0;
			for ( $at = 1; $at < 200; $at++ ) {
				again();
				$GLOBALS['hooks'] = array();
				$n    = 0;
				$tick = static function ( $v = null ) use ( &$n, $at ) {
					if ( ++$n === $at ) {
						$GLOBALS['killed'] = array( $GLOBALS['options'], root(), GuardNgin_Htaccess::read( ABSPATH . 'wp-includes/.htaccess' ) );
					}
					return $v;
				};
				$GLOBALS['W']['during'] = static function () use ( $tick ) {
					$GLOBALS['slept'] += 3;
					$tick();
				};
				add_filter( 'pre_update_option_guardngin_steps', $tick );
				whole( $fix );
				if ( $n < $at ) {
					break;
				}
				// What was there at that moment, and nothing else.
				list( $GLOBALS['options'], $text, $in ) = $GLOBALS['killed'];
				root( $text );
				null === $in ? @unlink( ABSPATH . 'wp-includes/.htaccess' ) : file_put_contents( ABSPATH . 'wp-includes/.htaccess', $in );
				// Proven, and the note is gone: it stays.
				$ok = ! untouched() && ! get_option( 'guardngin_htaccess_open' );
				if ( $goes_on ) {
					$GLOBALS['slept'] += 11;
					$ok = whole( $fix )['ok'];
				}
				// Between two requests it is 5 minutes, see above.
				$GLOBALS['slept'] += empty( $GLOBALS['killed'][0]['guardngin_steps'] ) || $GLOBALS['killed'][0]['guardngin_steps']['busy'] ? 61 : 301;
				GuardNgin_Htaccess::finish();
				if ( $ok === untouched() || get_option( 'guardngin_htaccess_open' ) ) {
					$bad[] = $at;
				}
				$yes += $ok ? 1 : 0;
			}
			same( "killed: $fix, " . ( $goes_on ? 'and the next step comes: ready, or as before' : 'as before after a minute' ), array( array(), true, true ), array( $bad, $at > 20 && $at < 200, $goes_on ? $yes > 10 : $yes < 3 ) );
		}
	}
	wipe( $GLOBALS['uploads'] );
	mkdir( $GLOBALS['uploads'], 0777, true );
	foreach ( glob( ABSPATH . '{.htaccess.*,wp-includes/.htaccess.*}', GLOB_BRACE ) as $f ) {
		unlink( $f );
	}
	again();
	unset( $GLOBALS['W']['during'], $GLOBALS['killed'] );
} );

site( 'a change that waits, and everybody else', static function () {
	// The timer of WordPress comes too seldom: then the change does not begin.
	again();
	each_takes( 8 );
	$node = fileinode( ABSPATH . '.htaccess' );
	$r    = whole( 'hide-php', 200 );
	same( 'seldom: nothing was written', array( false, $node, 1 ), array( $r['ok'], fileinode( ABSPATH . '.htaccess' ), preg_match( '~timer of WordPress~', $r['message'] ) ) );
	// Another change and Undo have to wait.
	again();
	each_takes( 0.1 );
	GuardNgin_Fixes::apply( 'close-includes', 'automatic' );
	each_takes( 8 );
	until_open( 'hide-php' );
	$now = root();
	same( 'others: another change waits', array( false, 1 ), array( ( $r = GuardNgin_Fixes::apply( 'hsts' ) )['ok'], preg_match( '~still testing another change: Do not show the version~', $r['message'] ) ) );
	foreach ( array( 'cache-no-php', 'config-rights', 'file-rights', 'aios-keys', 'cache-keys', 'expired-transients' ) as $other ) {
		$r = GuardNgin_Fixes::apply( $other, 'automatic' );
		same( "others: $other waits, and leaves no line", array( false, 1, array() ), array( $r['ok'], preg_match( '~still testing~', $r['message'] ), array_keys( array_column( GuardNgin_Fixes::log(), 'fix' ), $other, true ) ) );
	}
	$GLOBALS['cron'] = array();
	GuardNgin_Schedule::finish_fix();
	same( 'others: the end of a killed fix waits too', true, isset( $GLOBALS['cron'][ GuardNgin_Schedule::FIX_OPEN ] ) );
	same( 'others: Undo waits', array( false, 1, true ), array( ( $r = GuardNgin_Fixes::undo( key_of( 'close-includes' ) ) )['ok'], preg_match( '~still testing~', $r['message'] ), GuardNgin_Includes::is_ours() ) );
	same( 'others: the change is still there, and gets ready', array( $now, true ), array( root(), whole( 'hide-php' )['ok'] ) );
	// Another version of GuardNgin, and GuardNgin goes.
	again();
	until_open( 'hide-php' );
	GuardNgin_Schedule::new_version( '/tmp/x/guardngin/' );
	same( 'others: another version comes', array( true, false ), array( untouched(), get_option( 'guardngin_steps' ) ) );
	again();
	until_open( 'hide-php' );
	GuardNgin_Schedule::deactivate();
	GuardNgin_Quiet::over( false );
	same( 'others: GuardNgin leaves', array( true, false ), array( untouched(), get_option( 'guardngin_steps' ) ) );
	again();
	unset( $GLOBALS['W']['during'] );
} );

site( 'the round goes on with a change before anything else', static function () {
	again();
	each_takes( 5 );
	$GLOBALS['options']['guardngin_results'] = array( 'security' => array( 'time' => time(), 'seconds' => 1, 'items' => array( array( 'id' => 'security-php-version', 'status' => 'fix', 'fix' => 'hide-php', 'title' => 'x', 'detail' => '', 'step' => 'response' ), array( 'id' => 'security-includes', 'status' => 'fix', 'fix' => 'close-includes', 'title' => 'x', 'detail' => '', 'step' => 'includes' ) ) ) );
	$did = array();
	do {
		$r     = GuardNgin_Fixes::next();
		$did[] = array( $r, GuardNgin_Steps::going() );
		$GLOBALS['slept'] += 2;
	} while ( null !== $r && count( $did ) < 60 );
	$names = array_values( array_filter( array_column( $did, 1 ) ) );
	$parts = array_values( array_filter( array_column( $did, 0 ) ) );
	same( 'round: one after the other, then both points again', array( array( 'hide-php', 'close-includes' ), array( array( 'security:response' ), array( 'security:includes' ) ), true ), array( array_values( array_unique( $names ) ), $parts, count( $did ) < 60 ) );
	same( 'round: both are done', array( true, true ), array( GuardNgin_Headers::here( root() )['php'], GuardNgin_Includes::is_ours() ) );
	// The timer: the next step is due at once, and somebody starts it, also when nobody visits the website.
	again();
	$GLOBALS['hooks'] = array();
	same( 'timer: half', true, ! empty( GuardNgin_Fixes::apply( 'hide-php', 'wp-admin' )['half'] ) );
	$sent                   = array();
	$GLOBALS['post_server'] = static function ( $url ) use ( &$sent ) {
		$sent[] = $url;
		return array( 'code' => 200, 'headers' => array(), 'body' => '' );
	};
	$timer                  = isset( $GLOBALS['stub_timer'] ) ? $GLOBALS['stub_timer'] : null;
	$GLOBALS['stub_timer']  = true;
	GuardNgin_Schedule::part();
	same( 'timer: due now', true, 'hide-php' === GuardNgin_Steps::going() && wp_next_scheduled( GuardNgin_Schedule::PART ) <= time() );
	do_action( 'shutdown' );
	same( 'timer: started at the end of the request', array( 'https://www.example.com/wp-cron.php' ), $sent );
	$GLOBALS['hooks'] = array();
	for ( $n = 0; $n < 40 && GuardNgin_Steps::going(); $n++ ) {
		$GLOBALS['slept'] += 2;
		$GLOBALS['hooks']  = array();
		GuardNgin_Schedule::part();
	}
	$sent  = array();
	$slept = 0;
	$left  = array_keys( $GLOBALS['cron'] );
	GuardNgin_Schedule::$nap = static function ( $seconds ) use ( &$slept ) {
		$slept += $seconds;
	};
	do_action( 'shutdown' );
	GuardNgin_Schedule::$nap = null;
	$GLOBALS['stub_timer']   = $timer;
	same( 'timer: ready, and after a breath only the old pictures are left', array( true, array( GuardNgin_Pictures::NIGHT ), 1, true ), array( GuardNgin_Headers::here( root() )['php'], $left, count( $sent ), 3.0 === round( $slept, 1 ) ) ); // lane gentle: its last answer took 5 seconds, and no request sleeps longer than 3.
	unset( $GLOBALS['post_server'] );
	// The questions of a check to a slow website get a request of their own.
	$GLOBALS['slept'] += 60;
	$clock = new ReflectionProperty( 'GuardNgin_Job', 'clock' );
	PHP_VERSION_ID < 80100 && $clock->setAccessible( true );
	$clock->setValue( null, array( microtime( true ) - 4, 10 ) );
	foreach ( array( 'response', 'includes', 'https', 'website' ) as $step ) {
		same( "check: $step waits for the next request", null, GuardNgin_Check_Security::$step() );
	}
	$clock->setValue( null, array( microtime( true ) - 1, 10 ) );
	same( 'check: control', true, is_array( GuardNgin_Check_Security::response() ) );
	$clock->setValue( null, null );
	// The one that has begun comes first, also when another one is before it in the list.
	again();
	until_open( 'close-includes' );
	$GLOBALS['options']['guardngin_results'] = array( 'security' => array( 'time' => time(), 'seconds' => 1, 'items' => array( array( 'id' => 'security-php-version', 'status' => 'fix', 'fix' => 'hide-php', 'title' => 'x', 'detail' => '', 'step' => 'response' ) ) ) );
	$log = GuardNgin_Fixes::log();
	same( 'round: first the one that waits', array( array(), 'close-includes', count( $log ) ), array( GuardNgin_Fixes::next(), end( $log )['fix'], count( GuardNgin_Fixes::log() ) ) );
	// A person clicked, and closed the page: the timer goes on, and the point is looked at again.
	again();
	same( 'closed page: half', true, ! empty( GuardNgin_Fixes::apply( 'hide-php', 'wp-admin' )['half'] ) );
	same( 'closed page: the timer knows', true, (bool) wp_next_scheduled( GuardNgin_Schedule::PART ) );
	$GLOBALS['options']['guardngin_results'] = array( 'security' => array( 'time' => time(), 'seconds' => 1, 'items' => array( array( 'id' => 'security-php-version', 'status' => 'fix', 'fix' => 'hide-php', 'title' => 'x', 'detail' => '', 'step' => 'response' ) ) ) );
	$is = GuardNgin_Runner::results()['security']['items'][0];
	same( 'closed page: the point has no button, and says why', array( 'info', '', 0 ), array( $is['status'], $is['fix'], strpos( $is['detail'], 'GuardNgin is still testing this.' ) ) );
	$line = GuardNgin_Fixes::log()[0];
	same( 'closed page: History says that it goes on', 'Not finished yet. GuardNgin tests the website step by step, because it is slow. This goes on by itself.', GuardNgin_Fixes::unfinished( $line ) );
	$work = $GLOBALS['options']['guardngin_steps'];
	$GLOBALS['options']['guardngin_steps']['last'] -= 2000;
	same( 'the next step never came: History does not say that it goes on', array( 'The test was interrupted. ' . GuardNgin_Fixes::AGAIN, false ), array( GuardNgin_Fixes::unfinished( $line ), false !== strpos( GuardNgin_Runner::results()['security']['items'][0]['detail'], 'still testing' ) ) );
	$GLOBALS['options']['guardngin_steps'] = $work;
	// lane memory: a round waits for this change, and it goes on. Without one the change makes none before its end.
	$round = array( 'started' => time() - 7200, 'on' => time() - 3600, 'kind' => 'daily', 'todo' => array(), 'stage' => 'again', 'again' => array() );
	$GLOBALS['options'][ GuardNgin_Runner::ROUND ] = $round;
	$GLOBALS['slept'] += 2;
	$is = array( GuardNgin_Runner::work(), GuardNgin_Steps::going(), get_option( GuardNgin_Runner::ROUND ) );
	same( 'closed page: a part of the change is a part of the round', array( false, 'hide-php', true, array_diff_key( $round, array( 'on' => 1 ) ) ), array( $is[0], $is[1], $is[2]['on'] >= time() - 5, array_diff_key( $is[2], array( 'on' => 1 ) ) ) );
	unset( $GLOBALS['options'][ GuardNgin_Runner::ROUND ] );
	$GLOBALS['slept'] += 2;
	same( 'closed page: without a round it makes none', array( false, 'hide-php', false ), array( GuardNgin_Runner::work(), GuardNgin_Steps::going(), get_option( GuardNgin_Runner::ROUND ) ) );
	for ( $n = 0; $n < 60 && ! GuardNgin_Runner::work(); $n++ ) {
		$GLOBALS['slept'] += 2;
	}
	$items = $GLOBALS['options']['guardngin_results']['security']['items'];
	same( 'closed page: done, and the point says it', array( true, 'ok', 'wp-admin', false ), array( GuardNgin_Headers::here( root() )['php'], $items[ array_search( 'security-php-version', array_column( $items, 'id' ), true ) ]['status'], GuardNgin_Fixes::log()[0]['by'], get_option( GuardNgin_Runner::ROUND ) ) );
	again();
	unset( $GLOBALS['W']['during'] );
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
	// Only the first marker is gone: the lines are still there, and that is said. What GuardNgin knows about them stays.
	$half = str_replace( "# BEGIN GuardNgin headers\n", '', $full );
	same( 'leave: only the last marker is there', array( $half, false, true, false, true ), $run( $half ) );
	same( 'leave: and that one line is HSTS', 1, preg_match( '~One of them is HSTS~', implode( array_map( static function ( $e ) {
		return $e['data']['what'] ?? '';
	}, GuardNgin_Events::all( 0, 0 ) ) ) ) );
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
		$r                   = whole( 'close-includes' );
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
	same( 'logins: one line in History, no name', array( 1, 0 ), array( count( GuardNgin_Fixes::log() ), preg_match( '~user|admin@|192\.~', wp_json_encode( GuardNgin_Fixes::log() ) ) ) );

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
