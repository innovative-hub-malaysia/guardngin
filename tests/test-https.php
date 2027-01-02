<?php
/**
 * https for a whole website. With a small web server that evaluates the rewrite rules of the .htaccess as Apache does, also
 * behind a proxy, and a WordPress whose pages follow its addresses.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/tools-pictures.php';

foreach ( array(
	'set_url_scheme'          => 'return preg_replace( "~^\w+://~", $b . "://", $a );',
	'wp_login_url'            => 'return get_option( "siteurl" ) . "/wp-login.php";',
	'includes_url'            => 'return get_option( "siteurl" ) . "/wp-includes/" . $a;',
	'get_posts'               => 'return isset( $GLOBALS["pages"] ) ? $GLOBALS["pages"] : array();',
	'wp_update_urls_to_https' => 'if ( ! empty( $GLOBALS["N"]["stubborn"] ) ) { return false; } foreach ( array( "home", "siteurl" ) as $n ) { update_option( $n, preg_replace( "~^http:~", "https:", get_option( $n ) ) ); } return true;',
) as $name => $code ) {
	if ( ! function_exists( $name ) ) {
		eval( "function $name( \$a = null, \$b = null ) { $code }" );
	}
}

/**
 * The network and the website. cert = names on the certificate, trust = is it a good one, days; way = direct or proxy (the
 * proxy brings every visit over http), signs = what the proxy tells; php = does WordPress see https behind it; www = who
 * leads the other name to this one, and keeps http or https (file, server, or empty); own = HSTS of somebody else; yoast =
 * scheme of its saved addresses; cache = does a page cache keep files for http and https; more = text on every page; front =
 * page, then WordPress leads the home page to the address in its settings (redirect_canonical), and no other page and no
 * file, or posts, then nothing; map = the sitemap that an SEO plugin keeps; edge = code with which the host leads http to
 * https before Apache: all, pages, or none; bare = files come from there too, so no .htaccess counts for them.
 */
$N = array();

/** What can be in the .htaccess of the public folder. */
const PLAIN_WP = "# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule . /index.php [L]\n</IfModule>\n# END WordPress\n";
const HSTS_BY_HAND = "# mine\n<IfModule mod_headers.c>\nHeader always set Strict-Transport-Security \"max-age=31536000; includeSubDomains; preload\"\n</IfModule>\n# end\n";
const WWW_BY_HAND = "<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteCond %{HTTP_HOST} ^example\\.com$ [NC]\nRewriteRule ^(.*)$ %{REQUEST_SCHEME}://www.example.com/$1 [L,R=301]\n</IfModule>\n";

/**
 * All rules of a .htaccess, as mod_rewrite does it: conditions with [NC] and [OR], and after a rule without a redirect the
 * server starts again with the new address.
 *
 * @param string $text Content.
 * @param array  $v    Variables of the server, REQUEST_URI too.
 * @param string $base Folder of the file, as an address.
 * @return string|null Where it leads, null = nowhere, "403" = closed, "webp" = the copy of this picture.
 */
function rewrite( $text, $v, $base = '/' ) {
	$conds = array();
	$fill  = static function ( $t, $m = array() ) use ( $v ) {
		return preg_replace_callback(
			'~%\{([^}]+)\}|\$(\d)~',
			static function ( $k ) use ( $v, $m ) {
				return isset( $k[2] ) && '' !== $k[2] ? ( isset( $m[ $k[2] ] ) ? $m[ $k[2] ] : '' ) : ( isset( $v[ $k[1] ] ) ? $v[ $k[1] ] : '' );
			},
			$t
		);
	};
	foreach ( explode( "\n", str_replace( "\r", '', $text ) ) as $line ) {
		if ( preg_match( '~^\s*RewriteCond (\S+) (\S+)(?: \[(.*)\])?$~', $line, $m ) ) {
			$flags   = isset( $m[3] ) ? $m[3] : '';
			$no      = '!' === $m[2][0];
			if ( '-f' === $m[2] ) {
				$conds[] = array( is_file( $fill( $m[1] ) ), false );
				continue;
			}
			$conds[] = array( $no xor (bool) preg_match( '~' . substr( $m[2], (int) $no ) . '~' . ( false !== strpos( $flags, 'NC' ) ? 'i' : '' ), $fill( $m[1] ) ), false !== strpos( $flags, 'OR' ) );
			continue;
		}
		if ( ! preg_match( '~^\s*RewriteRule (\S+) (\S+)(?: \[(.*)\])?$~', $line, $m ) ) {
			continue;
		}
		$all = true;
		$or  = false;
		foreach ( $conds as $c ) {
			$or = $or || $c[0];
			if ( ! $c[1] ) {
				$all = $all && $or;
				$or  = false;
			}
		}
		$conds = array();
		$path  = substr( strtok( $v['REQUEST_URI'], '?' ), strlen( $base ) );
		if ( ! $all || ! preg_match( '~' . $m[1] . '~', (string) $path, $parts ) ) {
			continue;
		}
		if ( isset( $m[3] ) && preg_match( '~^F\b|T=image/(webp)~', $m[3], $is ) ) {
			return isset( $is[1] ) ? 'webp' : '403';
		}
		if ( preg_match( '~R=30\d~', isset( $m[3] ) ? $m[3] : '' ) ) {
			return $fill( $m[2], $parts ) . ( '' === $v['QUERY_STRING'] ? '' : '?' . $v['QUERY_STRING'] );
		}
		if ( '/index.php' === $m[2] && '/index.php' !== $v['REQUEST_URI'] && ! is_file( ABSPATH . ltrim( $v['REQUEST_URI'], '/' ) ) ) {
			return rewrite( $text, array( 'REQUEST_URI' => '/index.php' ) + $v, $base );
		}
	}
	return null;
}

/** One visit. */
function net( $url, $args, $method = 'GET' ) {
	global $N;
	$N['accept']  = isset( $args['headers']['Accept'] ) ? $args['headers']['Accept'] : '';
	$N['asked'][] = $url;
	$at           = $GLOBALS['slept'];
	$GLOBALS['slept'] += 0.05;
	isset( $N['during'] ) && $N['during']( $url );
	$N['straight'] += isset( $GLOBALS['hooks']['http_api_curl'] ) && array_filter( $GLOBALS['hooks']['http_api_curl'] ) ? 0 : 1;
	$r = answer( $url, $method );
	if ( $GLOBALS['slept'] - $at > $args['timeout'] ) {
		$GLOBALS['slept'] = $at + $args['timeout'];
		return new WP_Error( 'x', 'cURL error 28: Operation timed out' );
	}
	return $r;
}

/** What the server says. A page that WordPress makes takes its time, a file or a redirect of the server does not. */
function answer( $url, $method ) {
	global $N;
	$u    = parse_url( $url );
	$safe = 'https' === $u['scheme'];
	$path = isset( $u['path'] ) ? $u['path'] : '/';
	$q    = isset( $u['query'] ) ? $u['query'] : '';
	if ( ! in_array( $u['host'], array( 'www.example.com', 'example.com' ), true ) || ( 'example.com' === $u['host'] && null === $N['www'] ) ) {
		return new WP_Error( 'x', 'cURL error 6: Could not resolve host' );
	}
	if ( $safe && ! $N['cert'] ) {
		return new WP_Error( 'x', 'cURL error 7: Failed to connect to port 443' );
	}
	if ( $safe && ( ! $N['trust'] || ! in_array( $u['host'], $N['cert'], true ) ) ) {
		return new WP_Error( 'x', 'cURL error 60: SSL certificate problem' );
	}
	$say = static function ( $code, $body = '', $headers = array() ) use ( &$N, $path ) {
		$near    = strpos( $path, 'guardngin-try' ) ? (string) @file_get_contents( dirname( $GLOBALS['uploads'] . substr( $path, 19 ) ) . '/.htaccess' ) : '';
		$headers = $headers + ( $N['own'] ? array( 'Strict-Transport-Security' => $N['own'] ) : array() );
		if ( 'off' !== $N['how'] && preg_match_all( '~^\s*Header (?:always )?set (\S+) "?([^"\n]*)"?( "expr=-z [^"]*")?\s*$~m', @file_get_contents( ABSPATH . '.htaccess' ) . "\n" . $near, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $h ) {
				if ( empty( $h[3] ) || ! isset( $headers[ $h[1] ] ) ) {
					$headers[ $h[1] ] = $h[2];
				}
			}
		}
		return array( 'code' => $code, 'headers' => $headers, 'body' => $body );
	};
	if ( 'server' === $N['www'] && 'example.com' === $u['host'] ) {
		if ( ! empty( $N['other_breaks'] ) && strpos( rootfile(), 'GuardNgin https' ) ) {
			return $say( 500 );
		}
		return $say( 301, '', array( 'Location' => $u['scheme'] . '://www.example.com' . $path . ( $q ? "?$q" : '' ) ) );
	}
	$real = 0 === strpos( $path, '/wp-content/plugins/' ) || 0 === strpos( $path, '/wp-includes/' );
	if ( $N['edge'] && ! $safe && ( 'pages' !== $N['edge'][1] || ! $real ) ) {
		return $say( $N['edge'][0], '', array( 'Location' => 'https://' . $u['host'] . $path . ( $q && 'path' !== $N['edge'][1] ? "?$q" : '' ) ) + ( isset( $N['edge'][2] ) ? $N['edge'][2] : array() ) );
	}
	if ( $N['bare'] && $real ) {
		return $say( 200, 'file' );
	}
	$here = $safe && 'direct' === $N['way'];
	$v    = array(
		'HTTPS' => $here ? 'on' : 'off', 'SERVER_PORT' => $here ? '443' : '80', 'REQUEST_SCHEME' => $here ? 'https' : 'http', 'REQUEST_METHOD' => $method,
		'HTTP_HOST' => $u['host'], 'REQUEST_URI' => $path, 'QUERY_STRING' => $q, 'THE_REQUEST' => "$method $path" . ( $q ? "?$q" : '' ) . ' HTTP/1.1',
	);
	if ( 'proxy' === $N['way'] ) {
		foreach ( $N['signs'] as $name => $value ) {
			$v[ "HTTP:$name" ] = str_replace( '{scheme}', $u['scheme'], $value );
		}
	}
	$root = 'off' === $N['how'] ? '' : (string) @file_get_contents( ABSPATH . '.htaccess' );
	$file = 0 === strpos( $path, '/wp-content/uploads/' ) ? $GLOBALS['uploads'] . substr( $path, 19 ) : ABSPATH . ltrim( $path, '/' );
	$near = dirname( $file ) . '/.htaccess';
	$mine = strpos( $path, 'guardngin-try' ) && 'off' !== $N['how'] ? (string) @file_get_contents( $near ) : '';
	$base = dirname( $path ) . '/';
	if ( '' === $mine && 0 === strpos( $path, '/wp-content/uploads/' ) && 'off' !== $N['how'] && empty( $N['uploads_off'] ) ) {
		$mine = (string) @file_get_contents( $GLOBALS['uploads'] . '/.htaccess' );
		$base = '/wp-content/uploads/';
		$v   += array( 'REQUEST_FILENAME' => rawurldecode( $file ), 'HTTP_ACCEPT' => $N['accept'] );
		$file = rawurldecode( $file );
		$ours = strpos( $mine, 'https://' ) && ! strpos( $path, 'guardngin-try' );
		if ( $ours && ! empty( $N['uploads_break'] ) ) {
			return $say( 500 );
		}
		if ( $ours && ! empty( $N['uploads_loop'] ) && $safe ) {
			return $say( 301, '', array( 'Location' => $url ) );
		}
		if ( ! empty( $N['uploads_deaf'] ) ) {
			$mine = preg_replace( '~^# http leads to https here too.*?^RewriteRule \^ https://[^\n]*$~ms', '', $mine );
		}
	}
	if ( 'refuse' === $N['how'] && false !== strpos( $root . $mine, 'GuardNgin' ) ) {
		return $say( 500 );
	}
	// Rules in a folder take the place of those above it.
	$to = false !== strpos( $mine, 'RewriteEngine' ) ? rewrite( $mine, $v, $base ) : rewrite( $root, $v );
	if ( '403' === $to ) {
		return $say( 403 );
	}
	if ( 'webp' === $to ) {
		return $say( 200, file_get_contents( "$file.webp" ), array( 'content-type' => 'image/webp' ) );
	}
	if ( $to ) {
		return $say( 301, '', array( 'Location' => $to ) );
	}
	if ( 0 === strpos( $path, '/.well-known/' ) ) {
		$GLOBALS['slept'] += $N['slow'];
		return $say( empty( $N['renew_breaks'] ) || ! strpos( $root, 'GuardNgin https' ) ? 404 : 500 );
	}
	if ( is_file( $file ) && '.php' !== substr( $file, -4 ) ) {
		return $say( 200, ! empty( $N['other_folder'] ) && $safe ? 'another website' : file_get_contents( $file ) );
	}
	if ( $real && '.php' !== substr( $path, -4 ) ) {
		return $say( 200, 'file' );
	}
	if ( isset( $N['files'][ $path ] ) ) {
		return $say( 200, $N['files'][ $path ] );
	}
	// WordPress.
	$GLOBALS['slept'] += $N['slow'];
	$ssl   = $here || ( 'proxy' === $N['way'] && $safe && $N['php'] );
	$home  = get_option( 'home' );
	$heads = $N['plugin'] ? array( 'Strict-Transport-Security' => $N['plugin'] ) : array();
	if ( '/wp-login.php' === $path || 0 === strpos( $path, '/wp-admin/' ) ) {
		$want = 0 === strpos( get_option( 'siteurl' ), 'https:' );
		if ( $want && ! $ssl ) {
			return $say( 302, '', array( 'Location' => "https://www.example.com$path" ) );
		}
		return '/wp-login.php' === $path ? $say( 200, '<title>Log in</title><form action="' . ( $ssl ? 'https' : 'http' ) . '://www.example.com/wp-login.php">' ) : $say( 302, '', array( 'Location' => get_option( 'siteurl' ) . '/wp-login.php' ) );
	}
	if ( 'sitemap_index.xml' === ltrim( $path, '/' ) ) {
		$N['map'] = $N['map'] ? $N['map'] : strtok( $home, ':' );
		return $say( 200, "<sitemapindex><sitemap><loc>{$N['map']}://www.example.com/page-sitemap.xml</loc></sitemap></sitemapindex>" );
	}
	$page = '/' === $path ? ( strpos( $q, 'p=7' ) !== false ? 'Page' : ( strpos( $q, 'p=8' ) !== false ? 'Form' : 'Home' ) ) : 'Lost';
	$key  = ( $ssl ? 'https ' : 'http ' ) . $page;
	if ( $N['cache'] && false === strpos( $q, 'guardngin' ) && isset( $N['saved'][ $key ] ) ) {
		return $say( 200, $N['saved'][ $key ] );
	}
	if ( isset( $N['codes'][ $key ] ) ) {
		return $say( $N['codes'][ $key ] );
	}
	// redirect_canonical(). It never looks at http or https alone. It knows the whole address only when the front page is a page.
	if ( ! empty( $N['plugin_leads'] ) && ! $ssl && 'GET' === $method ) {
		return $say( 301, '', array( 'Location' => 'https://www.example.com' . $path . ( $q ? "?$q" : '' ), 'X-Redirect-By' => 'Really Simple' ) );
	}
	$front = 'Home' === $page && 'page' === $N['front'] && 'GET' === $method && ! strpos( " $q", 'wc-api=' );
	$to    = ( $front ? strtok( $home, ':' ) : ( $ssl ? 'https' : 'http' ) ) . '://www.example.com' . $path . ( $q ? "?$q" : '' );
	if ( ( 'www.example.com' !== $u['host'] || $front ) && $to !== ( $ssl ? 'https' : 'http' ) . '://' . $u['host'] . $path . ( $q ? "?$q" : '' ) && ! ( $ssl && 0 === strpos( $to, 'http:' ) ) ) {
		return $say( 301, '', array( 'Location' => $to, 'X-Redirect-By' => 'WordPress' ) );
	}
	if ( isset( $N['back'] ) && $ssl ) {
		return $say( 302, '', array( 'Location' => 'http://www.example.com/' ) );
	}
	// home_url() gives https on a page with https, also when the setting says http.
	$as = $ssl ? 'https' : substr( $home, 0, strpos( $home, ':' ) );
	if ( null === $N['yoast'] ) {
		$N['yoast'] = $as; // The first visit decides what Yoast keeps.
	}
	$name = isset( $N['titles'][ $key ] ) ? $N['titles'][ $key ] : $page;
	$body = "<title>$name</title><link rel=\"canonical\" href=\"{$N['yoast']}://www.example.com/\"><meta property=\"og:url\" content=\"{$N['yoast']}://www.example.com/\">"
		. "<script type=\"application/ld+json\">{\"@id\":\"{$N['yoast']}:\/\/www.example.com\/#website\",\"image\":{\"url\":\"http://www.example.com/old.png\"}}</script>"
		. "<body class=\"$page\"><link rel=\"stylesheet\" href=\"$as://www.example.com/wp-content/cache/style.css\"><img src=\"$as://www.example.com/logo.png\">"
		. ( 'Form' === $page ? '<input name="_wpnonce" value="' . mt_rand() . '">' : '' ) . $N['more'];
	if ( $N['cache'] && false === strpos( $q, 'guardngin' ) ) {
		$N['saved'][ $key ] = $body;
	}
	return $say( 200, $body, $heads );
}

/** Yoast SEO keeps its sitemap until this is called. */
class WPSEO_Sitemaps_Cache_Validator {
	public static function invalidate_storage() {
		$GLOBALS['N']['map'] = empty( $GLOBALS['N']['map_stays'] ) ? '' : $GLOBALS['N']['map'];
	}
}

/** The database for the pages and the old addresses. */
class Https_Db extends Fake_Db {
	public $counts = array( 'posts' => 0, 'options' => array(), 'yoast' => null );
	public $sql    = array();
	public function get_var( $q ) {
		$this->sql[] = is_array( $q ) ? $q[0] : $q;
		$sql         = end( $this->sql );
		if ( strpos( $sql, 'SELECT ID FROM' ) !== false ) {
			return 8;
		}
		if ( strpos( $sql, 'SELECT option_value' ) !== false ) {
			return get_option( $q[1][0], null );
		}
		if ( strpos( $sql, 'SHOW TABLES' ) !== false ) {
			return null === $this->counts['yoast'] ? null : 'wp_yoast_indexable';
		}
		if ( strpos( $sql, 'yoast_indexable' ) !== false ) {
			return $this->counts['yoast'];
		}
		return strpos( $sql, 'COUNT(*)' ) !== false ? $this->counts['posts'] : null;
	}
	public function get_col( $q ) {
		$this->sql[] = is_array( $q ) ? $q[0] : $q;
		if ( strpos( end( $this->sql ), "'image/jpeg', 'image/png'" ) ) {
			return array_keys( $GLOBALS['posts'] );
		}
		return $this->counts['options'];
	}
	public $prefix = 'wp_';
}

/** The same website again, with http everywhere. */
function plain_site( $more = array() ) {
	unset( $GLOBALS['home'] );
	$GLOBALS['options'] = array( 'home' => 'http://www.example.com', 'siteurl' => 'http://www.example.com' );
	$GLOBALS['home']    = &$GLOBALS['options']['home'];
	$GLOBALS['N']       = $more + array(
		'how' => 'ok', 'cert' => array( 'www.example.com', 'example.com' ), 'trust' => true, 'days' => 48, 'way' => 'direct', 'signs' => array(), 'php' => false, 'www' => 'file', 'own' => '', 'plugin' => '', 'front' => 'page', 'map' => '', 'edge' => null, 'bare' => false, 'yoast' => 'http', 'cache' => true, 'more' => '',
		'saved' => array(), 'straight' => 0, 'titles' => array(), 'slow' => 0.2, 'asked' => array(), 'codes' => array(), 'files' => array( '/logo.png' => 'png', '/wp-content/cache/style.css' => 'a{}' ),
	);
	$GLOBALS['stub_timer'] = true;
	file_put_contents( ABSPATH . '.htaccess', PLAIN_WP );
	clearstatcache();
	fresh();
}

/** A new request. */
function fresh() {
	rested();
	foreach ( array( 'ssl' => null, 'old_page' => '', 'mine' => '' ) as $name => $value ) {
		$p = new ReflectionProperty( 'GuardNgin_Https', $name );
		PHP_VERSION_ID < 80100 && $p->setAccessible( true );
		$p->setValue( null, $value );
	}
}

/** The .htaccess of the public folder. */
function rootfile() {
	return (string) @file_get_contents( ABSPATH . '.htaccess' );
}

/** Both points: id => status and fix, and one text. */
function look_https( $id = '' ) {
	fresh();
	$out = array();
	foreach ( array_merge( GuardNgin_Check_Security::website(), GuardNgin_Https::points() ) as $i ) {
		$i = GuardNgin_Fixes::judge( $i );
		if ( $id === $i['id'] ) {
			return $i['title'] . ' | ' . $i['detail'];
		}
		$out[ str_replace( 'security-', '', $i['id'] ) ] = trim( $i['status'] . ' ' . ( isset( $i['fix'] ) ? $i['fix'] : '' ) );
	}
	return $id ? '' : $out;
}

/** A fix as the round does it, with all its requests. Gives ok, message, the seconds of the longest request, and their number. */
function run_https( $fix ) {
	$long = 0;
	for ( $n = 1; $n < 99; $n++ ) {
		fresh();
		unset( $GLOBALS['options']['guardngin_fix_off'] );
		$at   = $GLOBALS['slept'];
		$r    = GuardNgin_Fixes::apply( $fix, 'automatic' );
		$long = max( $long, $GLOBALS['slept'] - $at );
		if ( empty( $r['half'] ) ) {
			break;
		}
		$GLOBALS['slept'] += 2;
		GuardNgin_Htaccess::finish(); // A visitor comes in between.
		GuardNgin_Https::finish();
	}
	return array( $r['ok'], $r['message'], $long, $n );
}

/** Does a browser come from this address to a page? Gives the steps, or "loop". */
function walk( $url, $hsts = false ) {
	$steps = array();
	for ( $n = 0; $n < 8; $n++ ) {
		$url = $hsts ? preg_replace( '~^http:~', 'https:', $url ) : $url;
		$r   = net( $url, array( 'timeout' => 9 ) );
		if ( is_wp_error( $r ) || $r['code'] < 300 || $r['code'] >= 400 ) {
			$steps[] = is_wp_error( $r ) ? 'error' : $r['code'];
			return $steps;
		}
		$url     = $r['headers']['Location'];
		$steps[] = $url;
	}
	return array( 'loop' );
}

/** One group. */
function web( $name, $run ) {
	$keep = array_intersect_key( $GLOBALS, array_flip( array( 'uploads', 'wpdb', 'main_site', 'pages', 'server', 'options', 'home', 'stub_timer' ) ) );
	$GLOBALS['uploads']     = ABSPATH . 'wp-content/uploads-https';
	is_dir( $GLOBALS['uploads'] ) || mkdir( $GLOBALS['uploads'], 0777, true );
	$GLOBALS['main_site']   = true;
	$GLOBALS['wpdb']        = new Https_Db();
	$GLOBALS['pages']       = array( 7 );
	$GLOBALS['server']      = 'net';
	$GLOBALS['post_server'] = static function ( $url, $args ) {
		return net( $url, $args, 'POST' );
	};
	GuardNgin_Headers::$days = static function () {
		return $GLOBALS['N']['days'];
	};
	GuardNgin_Https::$dns = static function ( $host ) {
		return 'example.com' === $host && null === $GLOBALS['N']['www'] ? array( array(), $host ) : array( array( '8.8.8.8' ), '8.8.8.8' );
	};
	group(
		"https: $name",
		static function () use ( $run ) {
			$_SERVER['SERVER_SOFTWARE'] = 'Apache';
			// As a page cache: http and https at once. As Yoast: it forgets its addresses when the address of the website changes.
			foreach ( array( 'litespeed_purge_all', 'rocket_after_clean_domain' ) as $hook ) {
				add_action(
					$hook,
					static function () {
						$GLOBALS['N']['saved']        = array();
						$GLOBALS['N']['cleared']      = ( isset( $GLOBALS['N']['cleared'] ) ? $GLOBALS['N']['cleared'] : 0 ) + 1;
						$GLOBALS['N']['cleared_http'] = 0 === strpos( get_option( 'home' ), 'http:' );
					}
				);
			}
			add_filter(
				'pre_update_option_home',
				static function ( $v ) {
					$GLOBALS['N']['yoast'] = empty( $GLOBALS['N']['yoast_keeps'] ) ? null : $GLOBALS['N']['yoast'];
					return $v;
				}
			);
			plain_site();
			$run();
		}
	);
	same( "https: $name: nothing is left behind", array(), array_merge( (array) glob( ABSPATH . '.htaccess.*' ), (array) glob( $GLOBALS['uploads'] . '/*' ) ) );
	@unlink( ABSPATH . '.htaccess' );
	unset( $GLOBALS['home'], $GLOBALS['post_server'] );
	GuardNgin_Headers::$days = null;
	GuardNgin_Https::$dns    = null;
	foreach ( array( 'uploads', 'wpdb', 'main_site', 'pages', 'server', 'options', 'home', 'stub_timer' ) as $k ) {
		if ( array_key_exists( $k, $keep ) ) {
			$GLOBALS[ $k ] = $keep[ $k ];
		} else {
			unset( $GLOBALS[ $k ] );
		}
	}
}

// ---------------------------------------------------------------- The mini server itself.

web( 'the server of these tests', static function () {
	$v = array( 'HTTPS' => 'off', 'HTTP_HOST' => 'example.com', 'REQUEST_URI' => '/a', 'QUERY_STRING' => 'x=1', 'REQUEST_SCHEME' => 'http' );
	same( 'server: a www rule keeps http', 'http://www.example.com/a?x=1', rewrite( WWW_BY_HAND, $v ) );
	same( 'server: OR', array( null, '/z' ), array( rewrite( "RewriteCond a ^b$ [OR]\nRewriteCond a ^c$\nRewriteRule ^ /z [R=301,L]", array( 'QUERY_STRING' => '' ) + $v ), rewrite( "RewriteCond a ^b$ [OR]\nRewriteCond a ^a$\nRewriteRule ^ /z [R=301,L]", array( 'QUERY_STRING' => '' ) + $v ) ) );
	$GLOBALS['N']['way'] = 'proxy';
	file_put_contents( ABSPATH . '.htaccess', "RewriteEngine On\nRewriteCond %{HTTPS} !^on$\nRewriteRule ^ https://www.example.com%{REQUEST_URI} [R=301,L]\n" );
	same( 'server: the usual rule makes a loop behind such a proxy', array( 'loop' ), walk( 'http://www.example.com/' ) );
} );

// ---------------------------------------------------------------- The whole way.

/** Night after night until nothing is to be done: the fixes in their order. */
function nights( $max = 6 ) {
	$out = array();
	for ( $n = 0; $n < $max; $n++ ) {
		fresh();
		$items = array_merge( GuardNgin_Check_Security::website(), GuardNgin_Https::points(), array_slice( GuardNgin_Headers::points(), 1 ) );
		$todo  = '';
		foreach ( $items as $i ) {
			$i    = GuardNgin_Fixes::judge( $i );
			$todo = ! $todo && 'fix' === $i['status'] ? $i['fix'] : $todo;
		}
		if ( ! $todo ) {
			break;
		}
		$r     = run_https( $todo );
		$out[] = $todo . ( $r[0] ? '' : ' NO: ' . $r[1] );
		$GLOBALS['slept'] += DAY_IN_SECONDS;
	}
	return $out;
}

web( 'the website that waits for it', static function () {
	// HSTS by hand with subdomains and preload, no redirect, both addresses http, the other name leads here and keeps http.
	file_put_contents( ABSPATH . '.htaccess', HSTS_BY_HAND . WWW_BY_HAND . PLAIN_WP );
	$GLOBALS['N']['own'] = 'max-age=31536000; includeSubDomains; preload';
	foreach ( array( 'http', 'https' ) as $as ) {
		walk( "$as://www.example.com/" ); // The page cache has both.
	}
	same( 'site: no word about a certificate', array( 'ssl' => 'ok', 'https-address' => 'fix https-address' ), look_https() );
	same( 'site: the words', 1, preg_match( '~^The certificate is there, but the website still uses http \| .*GuardNgin changes this tonight~', look_https( 'security-https-address' ) ) );
	GuardNgin_Runner::load( 'settings' );
	$one = GuardNgin_Check_Settings::address();
	same( 'site: one cause, one point, and nobody is sent to the hosting company', array( 'ok', 0 ), array( $one['status'], preg_match( '~hosting company~', look_https( 'security-https-address' ) . look_https( 'security-ssl' ) . $one['detail'] ) ) );
	same( 'site: HSTS is seen and left alone', array( 'ok', 1, 1 ), array( GuardNgin_Headers::points()[1]['status'], preg_match( '~max-age=31536000; includeSubDomains; preload\.~', GuardNgin_Headers::points()[1]['detail'] ), preg_match( '~only with https already~', GuardNgin_Headers::points()[1]['detail'] ) ) );
	same( 'site: two nights, and never HSTS', array( 'https-address', 'force-https' ), nights() );
	same( 'site: the foreign lines are the same', array( HSTS_BY_HAND . WWW_BY_HAND . PLAIN_WP, 0 ), array( GuardNgin_Https::with( rootfile(), false ), substr_count( rootfile(), 'GuardNgin headers' ) ) );
	same( 'site: http leads there in one step', array( 'https://www.example.com/', 200 ), walk( 'http://www.example.com/' ) );
	same( 'site: the other name too', array( 'https://www.example.com/', 200 ), walk( 'http://example.com/' ) );
	same( 'site: the other name with https', array( 'https://www.example.com/', 200 ), walk( 'https://example.com/' ) );
	same( 'site: a page with a question', array( 'https://www.example.com/?p=7&a=%20b', 200 ), walk( 'http://www.example.com/?p=7&a=%20b' ) );
	foreach ( array( '/.well-known/acme-challenge/x' => 404, '/wp-cron.php' => 200, '/xmlrpc.php' => 200, '/wc-api/pay/' => 200, '/?wc-api=pay' => 200 ) as $path => $code ) {
		same( "site: $path stays on http", array( $code ), walk( "http://www.example.com$path" ) );
	}
	same( 'site: POST stays', 200, net( 'http://www.example.com/', array( 'timeout' => 5 ), 'POST' )['code'] );
	foreach ( array( 'http', 'https' ) as $as ) {
		same( "site: canonical and schema, $as, from the cache too", array( '', '' ), array( GuardNgin_Https::told( net( "$as://www.example.com/", array( 'timeout' => 5 ) )['body'] ), GuardNgin_Https::told( net( 'https://www.example.com/', array( 'timeout' => 5 ) )['body'] ) ) );
	}
	same( 'site: all is right', array( 'ssl' => 'ok', 'https-address' => 'ok', 'https-redirect' => 'ok' ), look_https() );
	same( 'site: the watch sees no copy', array(), array_filter( array_column( GuardNgin_Events::all( 0, 0 ), 'status' ), static function ( $l ) {
		return 'info' !== $l;
	} ) );
	same( 'site: both changes are in History', array( 'force-https', 'https-address' ), array_values( array_intersect( array( 'force-https', 'https-address' ), array_column( GuardNgin_Events::all( 0, 0 ), 'id' ) ) ) );
	// Undo: with a browser that keeps to https because of the foreign HSTS.
	$r = GuardNgin_Fixes::undo( array_values( array_filter( GuardNgin_Fixes::log(), static function ( $l ) {
		return 'force-https' === $l['fix'] && $l['ok'];
	} ) )[0]['key'] );
	same( 'site: undo', array( true, 'http://www.example.com', 'http://www.example.com', HSTS_BY_HAND . WWW_BY_HAND . PLAIN_WP ), array( $r['ok'], get_option( 'home' ), get_option( 'siteurl' ), rootfile() ) );
	same( 'site: undo, no loop for a browser with HSTS', array( array( 200 ), array( 200 ), array( 200 ) ), array( walk( 'http://www.example.com/', true ), walk( 'http://www.example.com/wp-login.php', true ), walk( 'http://www.example.com/' ) ) );
	same( 'site: undo, it does not come back by itself', array( 'ssl' => 'ok', 'https-address' => 'ask https-address' ), look_https() );
	same( 'site: undo, and the text does not promise it', array( 0, 1 ), array( preg_match( '~tonight~', look_https( 'security-https-address' ) ), preg_match( '~The button changes this~', look_https( 'security-https-address' ) ) ) );
	same( 'site: undo, every line of the log', array(), array_filter( GuardNgin_Fixes::log(), static function ( $l ) {
		return $l['ok'] && ! $l['undone'];
	} ) );
} );

web( 'a www rule in the server itself', static function () {
	$GLOBALS['N']['www'] = 'server';
	same( 'www: both nights', array( 'https-address', 'force-https' ), array_slice( nights( 2 ), 0, 2 ) );
	same( 'www: two steps, and that is accepted', array( 'http://www.example.com/', 'https://www.example.com/', 200 ), walk( 'http://example.com/' ) );
	plain_site( array( 'www' => null ) );
	same( 'www: there is no other name', array( 'https-address', 'force-https' ), array_slice( nights( 2 ), 0, 2 ) );
} );

web( 'the home page alone says nothing', static function () {
	$say = static function () {
		return look_https( 'security-https-redirect' );
	};
	$ask = array( 'http://www.example.com/', 'http://www.example.com/?p=7&a=1', 'http://www.example.com/wp-content/plugins/guardngin/assets/admin.css', 'http://example.com/?p=7&a=1' );
	$is  = static function () use ( $ask ) {
		return array_map( static function ( $url ) {
			return count( walk( $url ) ) - 1;
		}, $ask );
	};
	foreach ( array( 'page' => array( 1, 0, 0, 1 ), 'posts' => array( 0, 0, 0, 1 ) ) as $front => $before ) {
		half_way( array( 'front' => $front ) );
		file_put_contents( ABSPATH . '.htaccess', WWW_BY_HAND . PLAIN_WP );
		same( "alone, front page is $front: how many redirects before", $before, $is() );
		same( "alone, $front: it is seen", array( 'fix force-https', 1 ), array( look_https()['https-redirect'], preg_match( 'page' === $front ? '~^http leads to https only on the home page \| WordPress or a plugin does that one\. .*of the rest\.~' : '~^http does not lead to https \| Visitors can still open the unsafe address of every page\.~', $say() ) ) );
		same( "alone, $front: the rule comes", array( true, true, 0 ), array( run_https( 'force-https' )[0], GuardNgin_Https::has_rule(), preg_match( '~Only files~', GuardNgin_Fixes::log()[0]['message'] ) ) );
		same( "alone, $front: one step for every address", array( 1, 1, 1, 1 ), $is() );
		same( "alone, $front: and then all is right", 'http leads to https | GuardNgin does it with a rule in the file .htaccess.', $say() );
	}
	// The host does it before Apache.
	$edge = static function ( $code, $what = 'all', $more = array() ) {
		half_way( array( 'edge' => array( $code, $what ), 'www' => null ) + $more );
	};
	foreach ( array( 301, 308 ) as $code ) {
		$edge( $code );
		$r = run_https( 'force-https' );
		same( "host, $code: nothing to do", array( 'ok', true, 'http leads to https already. Nothing was changed.', PLAIN_WP ), array( look_https()['https-redirect'], $r[0], $r[1], rootfile() ) );
	}
	// In its own way: not a lasting one, or with the name of PHP. Every visitor is led, so there is no work, also when an older version tried its rule here.
	foreach ( array( '302' => array( 302, 'all' ), 'PHP' => array( 301, 'all', array( 'X-Powered-By' => 'PHP/8.3' ) ), 'a name' => array( 301, 'all', array( 'X-Redirect-By' => 'host' ) ), '307 and a name' => array( 307, 'all', array( 'X-Redirect-By' => 'host' ) ) ) as $name => $how ) {
		half_way( array( 'edge' => $how, 'www' => null ) );
		$calm = 'http leads to https | The redirect is not a lasting one (301), or a plugin makes it. For visitors that is the same.';
		same( "host, $name: nobody has work", array( 'ok', $calm ), array( look_https()['https-redirect'], $say() ) );
		$r = run_https( 'force-https' );
		same( "host, $name: nothing is tried", array( true, 'http leads to https already. Nothing was changed.', PLAIN_WP ), array( $r[0], $r[1], rootfile() ) );
		update_option( 'guardngin_fix_off', array( 'force-https' => array( 'why' => 'failed', 'time' => time(), 'until' => time() + 80 * DAY_IN_SECONDS, 'message' => 'This server does not follow the rule as it should.' ) ) );
		same( "host, $name: a refusal of an older version is not said any more", $calm, $say() );
	}
	$edge( 302, 'pages', array( 'bare' => true ) );
	same( 'host, 302 only for pages: files are still said', 1, preg_match( '~everywhere \| Files do not\.~', $say() ) );
	$edge( 301, 'path' );
	same( 'host, it loses what stands behind the question mark: files yes, so it is left alone', array( 'ok', false, PLAIN_WP ), array( look_https()['https-redirect'], run_https( 'force-https' )[0], rootfile() ) );
	// A server that sends files by itself.
	half_way( array( 'bare' => true ) );
	$r = run_https( 'force-https' );
	same( 'files: the rule stays, and it is said', array( true, 1, true ), array( $r[0], preg_match( '~Tested on the website\. Only files such as images still open with http too~', $r[1] ), GuardNgin_Https::has_rule() ) );
	same( 'files: no work for anybody', 1, preg_match( '~^http leads to https \| GuardNgin does it .* Only files~', $say() ) );
	$edge( 301, 'pages', array( 'bare' => true ) );
	same( 'files: the host does the pages', array( 'fix force-https', 1 ), array( look_https()['https-redirect'], preg_match( '~everywhere \| Files do not\.~', $say() ) ) );
	$r = run_https( 'force-https' );
	same( 'files: the rule cannot work there, and nobody is sent to the hosting company for that', array( false, PLAIN_WP, 1 ), array( $r[0], rootfile(), preg_match( '~^http leads to https \| Only files~', $say() ) ) );
	// A plugin leads all pages there, but no file.
	half_way( array( 'plugin_leads' => true ) );
	same( 'plugin: said, and the rule comes', array( 1, true ), array( preg_match( '~everywhere \| Files do not\.~', $say() ), run_https( 'force-https' )[0] ) );
	// The page is too slow for this check, but the file and the home page say enough.
	half_way( array( 'during' => static function ( $url ) {
		$GLOBALS['slept'] += strpos( $url, 'p=7&a=1' ) ? 25 : 0;
	} ) );
	same( 'slow page: it is seen all the same', array( 'fix force-https', 1 ), array( look_https()['https-redirect'], preg_match( '~everywhere \| Files do not\.~', $say() ) ) );
	half_way( array( 'bare' => true ) );
	file_put_contents( ABSPATH . '.htaccess', "RewriteEngine On\nRewriteCond %{HTTPS} off\nRewriteRule ^(.*)$ https://www.example.com/$1 [R=301,L]\n" );
	same( 'files: a rule of somebody else for the pages', 1, preg_match( '~^http leads to https \| Only files~', $say() ) );
} );

/** A website with the rule for https, a picture with a copy, one without, and these rules of GuardNgin in uploads. */
function with_uploads( $rules, $more = array() ) {
	half_way( $more );
	$dir = $GLOBALS['uploads'];
	no_uploads();
	foreach ( array( 5 => 'a b.jpg', 6 => 'c.jpg' ) as $id => $name ) {
		file_put_contents( "$dir/$name", "picture $id, and it is longer than its copy" );
		attachment( $id, $name );
	}
	file_put_contents( "$dir/a b.jpg.webp", 'copy' );
	run_https( 'force-https' );
	$text = $rules ? "# mine\n# BEGIN GuardNgin\n" . implode( "\n", GuardNgin_Rules::lines( $rules ) ) . "\n# END GuardNgin\n# end\n" : '';
	$text && file_put_contents( "$dir/.htaccess", $text );
	return $text;
}

/** The uploads folder is empty again. */
function no_uploads() {
	foreach ( array( '.htaccess', 'a b.jpg', 'a b.jpg.webp', 'c.jpg' ) as $name ) {
		is_file( $GLOBALS['uploads'] . "/$name" ) && unlink( $GLOBALS['uploads'] . "/$name" );
	}
	$GLOBALS['posts']    = array();
	$GLOBALS['postmeta'] = array();
}

/** What a visitor gets for some addresses in uploads: code, or where it leads, or the kind of picture. */
function in_uploads( $scheme ) {
	$out = array();
	foreach ( array( 'a%20b.jpg' => 'image/webp,*/*', 'a%20b.jpg?' => 'image/png', 'c.jpg?a=1' => 'image/webp', 'x.php' => '', 'x.php/a' => '' ) as $name => $accept ) {
		$r     = net( "$scheme://www.example.com/wp-content/uploads/$name", array( 'timeout' => 9, 'headers' => array( 'Accept' => $accept ) ) );
		$out[] = isset( $r['headers']['Location'] ) ? $r['headers']['Location'] : ( 200 === $r['code'] ? strtok( $r['body'], ' ' ) : $r['code'] );
	}
	return $out;
}

web( 'files in uploads', static function () {
	$file = $GLOBALS['uploads'] . '/.htaccess';
	$say  = static function () {
		return look_https( 'security-https-redirect' );
	};
	$fix  = static function () {
		return GuardNgin_Fixes::apply( 'uploads-https', 'automatic' );
	};
	$safe = 'https://www.example.com/wp-content/uploads/';
	$http = array( $safe . 'a%20b.jpg', $safe . 'a%20b.jpg', $safe . 'c.jpg?a=1', 403, 403 );
	$good = array( 'copy', 'picture', 'picture', 403, 403 );
	with_uploads( array() );
	same( 'uploads, no rules of its own: nothing to do', array( 'ok', array_slice( $http, 0, 3 ) ), array( look_https()['https-redirect'], array_slice( in_uploads( 'http' ), 0, 3 ) ) );
	foreach ( array( 'php webp', 'php', 'webp' ) as $rules ) {
		$list = explode( ' ', $rules );
		$was  = with_uploads( $list );
		$open = in_uploads( 'http' );
		same( "uploads, $rules: before, pictures stay on http", array( true, 'picture', 'fix uploads-https', 1 ), array( in_array( $open[0], array( 'copy', 'picture' ), true ), $open[2], look_https()['https-redirect'], preg_match( '~^http does not lead to https for pictures~', $say() ) ) );
		$safe_was = in_uploads( 'https' );
		$r        = $fix();
		same( "uploads, $rules: it works", array( true, 1 ), array( $r['ok'], preg_match( '~Tested on the website~', $r['message'] ) ) );
		same( "uploads, $rules: every address of a picture", array_slice( $http, 0, 3 ), array_slice( in_uploads( 'http' ), 0, 3 ) );
		same( "uploads, $rules: with https all is as before", $safe_was, in_uploads( 'https' ) );
		same( "uploads, $rules: the point", array( 'http leads to https | GuardNgin does it with a rule in the file .htaccess.', false ), array( $say(), GuardNgin_Rules::hides_https() ) );
		same( "uploads, $rules: the file is right for the other rules", array( '', false ), array( GuardNgin_Rules::blocked(), GuardNgin_Rules::is_behind() ) );
		same( "uploads, $rules: once more changes nothing", 1, preg_match( '~already~', $fix()['message'] ) );
		// Undo of the small one.
		$key = GuardNgin_Fixes::log()[ count( GuardNgin_Fixes::log() ) - 2 ]['key'];
		same( "uploads, $rules: Undo", array( true, $was, true ), array( GuardNgin_Fixes::undo( $key )['ok'], file_get_contents( $file ), GuardNgin_Https::has_rule() ) );
		same( "uploads, $rules: after Undo it is said, and nobody has work", 1, preg_match( '~^http leads to https \| .*Only files in uploads still open with http too\..*Somebody took the rule for them out\.$~', $say() ) );
		same( "uploads, $rules: a click brings it back", true, GuardNgin_Fixes::apply( 'uploads-https', 'anna' )['ok'] );
		// Undo of the large one takes it along.
		foreach ( GuardNgin_Fixes::log() as $l ) {
			$key = 'force-https' === $l['fix'] && $l['ok'] ? $l['key'] : $key;
		}
		$r = GuardNgin_Fixes::undo( $key );
		same( "uploads, $rules: Undo of https", array( true, $was, false, array() ), array( $r['ok'], file_get_contents( $file ), GuardNgin_Https::has_rule(), array_filter( GuardNgin_Fixes::log(), static function ( $l ) {
			return 'uploads-https' === $l['fix'] && $l['ok'] && ! $l['undone'];
		} ) ) );
		same( "uploads, $rules: without the rule of the public folder it cannot come", array( false, $was ), array( $fix()['ok'], file_get_contents( $file ) ) );
	}
	// GuardNgin is switched off.
	$was = with_uploads( array( 'php', 'webp' ) );
	$fix();
	same( 'uploads, switched off: both rules go', array( true, false, $was ), array( GuardNgin_Https::leave(), GuardNgin_Https::has_rule(), file_get_contents( $file ) ) );
	// The other two rules come and go beside it.
	with_uploads( array( 'php' ) );
	$fix();
	$r = GuardNgin_Fixes::apply( 'webp-rule', 'anna' );
	same( 'uploads: the rule for WebP comes later', array( true, array( 'php', 'https', 'webp' ), $good, $http ), array( $r['ok'], GuardNgin_Rules::here(), in_uploads( 'https' ), in_uploads( 'http' ) ) );
	GuardNgin_Rules::undo( 'php' );
	same( 'uploads: the one for PHP goes, this one stays', array( 'https', 'webp' ), GuardNgin_Rules::here() );
	GuardNgin_Rules::undo( 'webp' );
	same( 'uploads: alone it is not needed', array( array(), "# mine\n# end\n" ), array( GuardNgin_Rules::here(), file_get_contents( $file ) ) );
	// It does not work, or breaks something.
	$was = with_uploads( array( 'php', 'webp' ), array( 'uploads_off' => true ) );
	$r   = $fix();
	same( 'uploads, the server does not read the file there: then the one above counts, and there is nothing to change', 'ok', $r['ok'] ? 'ok' : $r['message'] );
	$was = with_uploads( array( 'php', 'webp' ), array( 'uploads_break' => true ) );
	$r   = $fix();
	same( 'uploads, it breaks: as before', array( false, $was, 1 ), array( $r['ok'], file_get_contents( $file ), preg_match( '~^http leads to https \| .*The server does not follow the rule for them\.$~', $say() ) ) );
	foreach ( array( 'uploads_deaf' => 'it does not lead', 'uploads_loop' => 'https leads to itself' ) as $how => $name ) {
		$was = with_uploads( array( 'php', 'webp' ), array( $how => true ) );
		$r   = $fix();
		same( "uploads, $name: as before, and nobody has work", array( false, $was, true, 1 ), array( $r['ok'], file_get_contents( $file ), GuardNgin_Https::has_rule(), preg_match( '~^http leads to https \| .*Only files in uploads still open with http too~', $say() ) ) );
	}
	// PHP was killed in the middle: the next request puts the old content back.
	$was = with_uploads( array( 'php', 'webp' ) );
	$fix();
	$with = file_get_contents( $file );
	file_put_contents( $file, $was . "# new\n" );
	update_option( GuardNgin_Rules::OPEN, array( 'time' => 1, 'key' => 'dead', 'was' => base64_encode( $with ), 'copy' => '' ) );
	GuardNgin_Rules::back();
	same( 'uploads, killed: the rule for https comes back too, and new lines stay', $with . "# new\n", file_get_contents( $file ) );
	no_uploads();
} );

web( 'the sitemap of an SEO plugin', static function () {
	$loc = static function () {
		preg_match( '~<loc>(\w+)~', net( 'https://www.example.com/sitemap_index.xml', array( 'timeout' => 5 ) )['body'], $m );
		return $m[1];
	};
	same( 'sitemap: kept with http', 'http', $loc() );
	$r = run_https( 'https-address' );
	same( 'sitemap: made new', array( true, 'https', 0 ), array( $r[0], $loc(), preg_match( '~old page~', $r[1] ) ) );
	$note = static function () {
		return array_values( array_intersect_key( get_option( 'guardngin_new_address' ), array_flip( array( 'home', 'old', 'own', 'done' ) ) ) );
	};
	same( 'https, last step: WP Rocket will hear of it', array( array( 'https://www.example.com/', 'http://www.example.com/', true, '' ), true ), array( $note(), (bool) wp_next_scheduled( 'guardngin_new_address' ) ) );
	update_option( 'guardngin_new_address', array( 'done' => 'yes', 'tries' => 1 ) + get_option( 'guardngin_new_address' ) );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'sitemap: and on the way back', 'http', $loc() );
	same( 'https, last step of Undo: and of this too', array( 'http://www.example.com/', 'https://www.example.com/', true, '' ), $note() );
	plain_site( array( 'map' => 'http', 'map_stays' => true ) );
	$r = run_https( 'https-address' );
	same( 'sitemap: a cache still has the old one', array( true, 1 ), array( $r[0], preg_match( '~still holds an old page \(sitemap http://www\.example\.com/page-sitemap\.xml\)~', $r[1] ) ) );
} );

// ---------------------------------------------------------------- The certificate.

web( 'the certificate', static function () {
	$ready = static function ( $more ) {
		plain_site( $more );
		return look_https();
	};
	foreach ( array( 7 => 'ask', 8 => 'fix https-address' ) as $days => $is ) {
		same( "certificate: $days days", $is, $ready( array( 'days' => $days ) )['https-address'] );
	}
	foreach ( array( 22 => 'ok', 21 => 'ask', 7 => 'ask', 6 => 'ask now', 0 => 'ask now' ) as $days => $is ) {
		plain_site( array( 'days' => $days ) );
		$i = GuardNgin_Check_Security::website()[0];
		same( "certificate: how loud with $days days", array( 'security-ssl', $is ), array( $i['id'], $i['status'] . ( empty( $i['now'] ) ? '' : ' now' ) ) );
	}
	same( 'certificate: 48 days are enough', 'fix https-address', $ready( array( 'days' => 48 ) )['https-address'] );
	same( 'certificate: not for the other name, which leads here', 'ask', $ready( array( 'cert' => array( 'www.example.com' ) ) )['https-address'] );
	same( 'certificate: not for the other name, and there is none', 'fix https-address', $ready( array( 'cert' => array( 'www.example.com' ), 'www' => null ) )['https-address'] );
	same( 'certificate: none, one point', array( 'ssl' => 'ask' ), $ready( array( 'cert' => array() ) ) );
	same( 'certificate: none, whom to ask', 1, preg_match( '~hosting company~', look_https( 'security-ssl' ) ) );
	same( 'certificate: a bad one, one point', array( 'ssl' => 'ask' ), $ready( array( 'trust' => false ) ) );
	same( 'certificate: a bad one, the words', 1, preg_match( '~^The SSL certificate is not valid, and the website still uses http \| .* After that GuardNgin changes the website to https\.$~', look_https( 'security-ssl' ) ) );
	$loud = static function () {
		$i = GuardNgin_Check_Security::website()[0];
		return array( $i['title'], GuardNgin_Ignored::kind( array( 'detail' => '' ) + $i ), GuardNgin_Ignored::kind( $i ) );
	};
	same( 'certificate: a bad one that nobody uses can wait, also when only the title is known', array( 'The SSL certificate is not valid, and the website still uses http', '', '' ), $loud() );
	update_option( 'home', 'https://www.example.com' );
	update_option( 'siteurl', 'https://www.example.com' );
	same( 'certificate: a bad one with https is for now', array( 'The SSL certificate is not valid', 'now', 'now' ), $loud() );
	update_option( 'home', 'http://www.example.com' );
	update_option( 'siteurl', 'http://www.example.com' );
	same( 'certificate: a bad one, nothing is changed', array( false, 'http://www.example.com' ), array( run_https( 'https-address' )[0], get_option( 'home' ) ) );
	same( 'certificate: neither http nor https opens from here', array( 'ssl' => 'info', 'https-address' => 'info' ), $ready( array( 'cert' => array(), 'during' => static function () {
		$GLOBALS['slept'] += 99;
	} ) ) );
	same( 'certificate: https is only too slow now', 'info', $ready( array( 'during' => static function ( $url ) {
		$GLOBALS['slept'] += 0 === strpos( $url, 'https' ) ? 25 : 0;
	} ) )['ssl'] );
	// The words for the hosting company: which part is wrong.
	$why  = array( 'GuardNgin_Check_Security', 'problem_of' );
	$cert = static function ( $names, $from = -5, $to = 50 ) {
		return array( 'validFrom_time_t' => time() + $from * DAY_IN_SECONDS, 'validTo_time_t' => time() + $to * DAY_IN_SECONDS, 'subject' => array( 'CN' => 'cn.example.com' ) ) + ( $names ? array( 'extensions' => array( 'subjectAltName' => 'DNS:' . implode( ', DNS:', $names ) ) ) : array() );
	};
	$is = static function ( $c, $host = 'www.example.com' ) use ( $why ) {
		return preg_replace( '~\W.*$~s', '', substr( call_user_func( $why, $c, $host ), strpos( call_user_func( $why, $c, $host ), ' ' ) ? 0 : 0 ) ) . ' ' . (int) preg_match( '~not for ' . preg_quote( $host, '~' ) . '~', call_user_func( $why, $c, $host ) );
	};
	same( 'certificate: ended', 1, preg_match( '~^It ended on ~', call_user_func( $why, $cert( array( 'www.example.com' ), -90, -1 ), 'www.example.com' ) ) );
	same( 'certificate: not yet', 1, preg_match( '~^It starts on ~', call_user_func( $why, $cert( array( 'www.example.com' ), 2 ), 'www.example.com' ) ) );
	$said = static function ( $text ) use ( $why ) {
		return call_user_func( $why, null, 'www.example.com', 'cURL error 60: ' . $text );
	};
	same( 'certificate: it cannot be read, but the question said why', array( 'It has ended.', 'Its first day is still to come.', 'It is for another name, not for www.example.com.', 'It is for another name, not for www.example.com.', GuardNgin_Check_Security::CHAIN, GuardNgin_Check_Security::CHAIN, 'The server does not say what is wrong with it.' ), array(
		$said( 'SSL certificate problem: certificate has expired' ), $said( 'SSL certificate problem: certificate is not yet valid or the system clock is incorrect' ), $said( "SSL: no alternative certificate subject name matches target host name 'www.example.com'" ), $said( "SSL: certificate subject name 'x' does not match target host name" ),
		$said( 'SSL certificate problem: self-signed certificate' ), $said( 'SSL certificate problem: unable to get local issuer certificate' ), $said( 'x' ),
	) );
	same( 'certificate: names', array( 'Nobody 0', 'Nobody 0', 'It 1', 'It 1', 'It 1', 'Nobody 0', 'The 0' ), array(
		$is( $cert( array( 'www.example.com' ) ) ), $is( $cert( array( '*.example.com', 'example.com' ) ) ), $is( $cert( array( '*.example.com' ) ), 'example.com' ), $is( $cert( array( '*.example.com' ) ), 'a.b.example.com' ),
		$is( $cert( array( 'other.example.net' ) ) ), $is( $cert( array() ), 'cn.example.com' ), $is( null ),
	) );
} );

web( 'the point about the certificate, when the website has https already', static function () {
	foreach ( array( 'home', 'siteurl' ) as $name ) {
		update_option( $name, 'https://www.example.com' );
	}
	foreach ( array( array( array(), 'ok' ), array( array( 'days' => 21 ), 'ask' ), array( array( 'trust' => false ), 'ask' ), array( array( 'cert' => array( 'example.com' ) ), 'ask' ), array( array( 'days' => null ), 'info' ), array( array( 'cert' => array() ), 'info' ), array( array( 'during' => static function () {
		$GLOBALS['slept'] += 99;
	} ), 'info' ) ) as $n => $t ) {
		$GLOBALS['N'] = $t[0] + $GLOBALS['N'];
		same( "ssl $n", $t[1], look_https()['ssl'] );
		plain_site();
		foreach ( array( 'home', 'siteurl' ) as $name ) {
			update_option( $name, 'https://www.example.com' );
		}
	}
} );

// ---------------------------------------------------------------- When it must not be done.

web( 'reasons against the addresses', static function () {
	$no = static function ( $name, $why, $more = array(), $first = null ) {
		plain_site( $more );
		$first && $first();
		$text = look_https( 'security-https-address' );
		$r    = run_https( 'https-address' );
		same( "no: $name", array( 1, false, 0 ), array( preg_match( "~$why~", $text ), $r[0], preg_match( '~^https:~', get_option( 'home' ) ) ) );
		if ( 1 !== preg_match( "~$why~", $text ) ) {
			echo "   $text\n";
		}
	};
	$no( 'https leads back to http', 'leads back to http', array( 'back' => true ) );
	$no( 'https shows an error', 'answers 500', array( 'codes' => array( 'https Home' => 500 ) ) );
	$no( 'https shows another page', 'not the same as with http|answers 503', array( 'codes' => array( 'https Page' => 503 ) ) );
	$no( 'https shows another title', 'not the same as with http', array( 'titles' => array( 'https Page' => 'Welcome to nginx' ) ) );
	$no( 'a script of others over http', 'refuse a file.*http://cdn\.example\.net/x\.js', array( 'more' => '<script src="http://cdn.example.net/x.js"></script>' ) );
	$no( 'PHP does not see https', 'Flexible', array( 'way' => 'proxy', 'signs' => array( 'X-Forwarded-Proto' => '{scheme}' ) ) );
	$no( 'an address in wp-config.php cannot be tested here: a folder', 'in a folder or has a port', array(), static function () {
		update_option( 'home', 'http://www.example.com/shop' );
	} );
	$no( 'a port', 'in a folder or has a port', array(), static function () {
		update_option( 'home', 'http://www.example.com:8080' );
	} );
	$no( 'two names', 'different names', array(), static function () {
		update_option( 'siteurl', 'http://example.com' );
	} );
	$GLOBALS['stub_multisite'] = array( 1 );
	$no( 'network', 'network' );
	$GLOBALS['stub_multisite'] = false;
	mkdir( ABSPATH . 'shop' );
	touch( ABSPATH . 'shop/wp-load.php' );
	$no( 'another WordPress below', 'Another WordPress' );
	wipe( ABSPATH . 'shop' );
	plain_site( array( 'other_folder' => true ) );
	same( 'no: https shows another folder', array( false, 1 ), array( run_https( 'https-address' )[0], preg_match( '~another folder~', GuardNgin_Fixes::log()[0]['message'] ) ) );
} );

web( 'only at night', static function () {
	$GLOBALS['options']['guardngin_results'] = array( 'security' => array( 'time' => time(), 'items' => array( array( 'id' => 'security-https-address', 'status' => 'fix', 'fix' => 'https-address', 'title' => 'x', 'detail' => '', 'step' => 'https' ) ) ) );
	$GLOBALS['stub_timer']                   = false;
	same( 'night: a person who checks now is not logged out', array( null, 'http://www.example.com' ), array( GuardNgin_Fixes::next(), get_option( 'home' ) ) );
	$GLOBALS['stub_timer'] = true;
	// The complete round after an update of GuardNgin comes at any time.
	$zone  = isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : 'UTC';
	$clock = static function ( $hour ) {
		$ahead                            = ( $hour + 24 - (int) gmdate( 'G' ) ) % 24;
		$GLOBALS['zone']                  = sprintf( '%+03d:00', $ahead > 12 ? $ahead - 24 : $ahead );
		$GLOBALS['options']['gmt_offset'] = 1; // Somebody has set it.
	};
	// lane gentle: with a rest after every question it needs more than one request.
	$next = static function () {
		for ( $n = 0; $n < 5; $n++ ) {
			fresh();
			$r = GuardNgin_Fixes::next();
			if ( array() !== $r ) {
				break;
			}
		}
		return $r;
	};
	update_option( GuardNgin_Schedule::LAST, array( 'again' => 1 ) );
	$clock( 14 );
	same( 'night: after an update by day, nobody is logged out', array( null, 'http://www.example.com' ), array( GuardNgin_Fixes::next(), get_option( 'home' ) ) );
	$GLOBALS['options'][ GuardNgin_Schedule::LAST ] = array( 'again' => 1 );
	$keep = $GLOBALS['options'];
	$clock( 3 );
	same( 'night: after an update at night', array( array( 'security:https' ), 'https://www.example.com' ), array( $next(), get_option( 'home' ) ) );
	$GLOBALS['options'] = $keep;
	GuardNgin_Schedule::ended( 'weekly' );
	$GLOBALS['zone'] = $zone;
	fresh();
	same( 'night: the timer does it', array( array( 'security:https' ), 'https://www.example.com' ), array( $next(), get_option( 'home' ) ) );
} );

// ---------------------------------------------------------------- The addresses had https, and something is wrong.

web( 'the addresses come back', static function () {
	$back = static function ( $name, $why, $more ) {
		plain_site( $more );
		$r = run_https( 'https-address' );
		same( "back: $name", array( false, 1, 'http://www.example.com', 'http://www.example.com', false ), array( $r[0], preg_match( "~$why~", $r[1] ), get_option( 'home' ), get_option( 'siteurl' ), get_option( 'guardngin_https_open' ) ) );
		if ( ! preg_match( "~$why~", $r[1] ) ) {
			echo "   {$r[1]}\n";
		}
		// Pages that were saved with the new addresses go too.
		same( "back: $name, the caches are cleared once more after that", true, ! empty( $GLOBALS['N']['cleared_http'] ) );
	};
	$back( 'a script of the own website that is fixed to http', 'refuse a file.*http://www\.example\.com/x\.js', array( 'more' => '<script src="http://www.example.com/x.js"></script>' ) );
	$back( 'the SEO plugin still says http', 'tells search engines the address with http: canonical', array( 'yoast_keeps' => true ) );
	$back( 'a font in a style', 'refuse a font', array( 'files' => array( '/logo.png' => 'png', '/wp-content/cache/style.css' => '@font-face{src:url(http://www.example.com/a.woff2)}' ) ) );
	$back( 'the picture is gone', 'image does not open', array( 'files' => array( '/wp-content/cache/style.css' => 'a{}' ), 'during' => static function ( $url ) {
		if ( strpos( get_option( 'home' ), 'https' ) === 0 ) {
			$GLOBALS['N']['codes']['https Lost'] = 404;
		}
	} ) );
	$back( 'a page with an error', 'answers 500', array( 'during' => static function () {
		$GLOBALS['N']['codes'] = strpos( get_option( 'home' ), 'https' ) === 0 ? array( 'https Form' => 500 ) : array();
	} ) );
	$back( 'another page comes', 'is not the same as before', array( 'during' => static function () {
		$GLOBALS['N']['titles'] = strpos( get_option( 'home' ), 'https' ) === 0 ? array( 'https Page' => 'Install' ) : array();
	} ) );
	$back( 'no answer any more', 'no clear answer', array( 'during' => static function () {
		$GLOBALS['slept'] += strpos( get_option( 'home' ), 'https' ) === 0 ? 99 : 0;
	} ) );
	// A link to a licence in a comment, and the address of an old picture in the schema: no reason.
	plain_site( array( 'more' => '<!-- http://www.example.com/x.js --><a href="http://www.example.com/">x</a><style>/* http://www.example.com/a.woff2 url(http://www.example.com/a.woff2) */</style>' ) );
	walk( 'http://www.example.com/' );
	$GLOBALS['N']['straight'] = 0;
	$r                        = run_https( 'https-address' );
	same( 'back: control, and no old page is left in the cache', array( true, 0, 0 ), array( $r[0], preg_match( '~old page~', $r[1] ), $GLOBALS['N']['straight'] ) );
	look_https();
	run_https( 'force-https' );
	same( 'every question goes the way of a visitor', 0, $GLOBALS['N']['straight'] );
	plain_site();
	GuardNgin_Https::points(); // Alone in its request, so it asks for the certificate itself.
	same( 'and in the part of the check that is alone in its request', 0, $GLOBALS['N']['straight'] );
	// WordPress says no.
	plain_site( array( 'stubborn' => true ) );
	same( 'back: WordPress changes nothing', array( false, 'http://www.example.com', false ), array( run_https( 'https-address' )[0], get_option( 'home' ), get_option( 'guardngin_https_open' ) ) );
	// Killed in the middle: the next request, but not too early. An address that somebody else set stays.
	plain_site();
	$GLOBALS['options']['guardngin_https_open'] = array( 'home' => 'http://www.example.com', 'siteurl' => 'http://www.example.com', 'time' => (int) GuardNgin_Htaccess::now() - 20, 'key' => 'x' );
	update_option( 'home', 'https://www.example.com' );
	update_option( 'siteurl', 'https://www.example.com' );
	GuardNgin_Https::finish();
	same( 'back: killed, it can still run', 'https://www.example.com', get_option( 'home' ) );
	$GLOBALS['options']['guardngin_https_open']['time'] = (int) GuardNgin_Htaccess::now() - 61;
	update_option( 'siteurl', 'https://new.example.net' );
	GuardNgin_Https::finish();
	same( 'back: killed', array( 'http://www.example.com', 'https://new.example.net', false ), array( get_option( 'home' ), get_option( 'siteurl' ), get_option( 'guardngin_https_open' ) ) );
} );

// ---------------------------------------------------------------- The rule.

/** A website with the first step done. */
function half_way( $more = array() ) {
	plain_site( $more );
	foreach ( array( 'home', 'siteurl' ) as $name ) {
		update_option( $name, 'https://www.example.com' );
	}
}

web( 'the rule behind a proxy', static function () {
	$signs = array(
		'X-Forwarded-Proto'          => '{scheme}',
		'X-Forwarded-Scheme'         => '{scheme}',
		'X-Url-Scheme'               => '{scheme}',
		'CloudFront-Forwarded-Proto' => '{scheme}',
		'CF-Visitor'                 => '{"scheme":"{scheme}"}',
		'Forwarded'                  => 'for=192.0.2.1;proto={scheme}',
	);
	foreach ( $signs as $name => $value ) {
		half_way( array( 'way' => 'proxy', 'php' => true, 'signs' => array( $name => $value ) ) );
		$r = run_https( 'force-https' );
		same( "proxy $name: works, without a loop", array( true, array( 200 ), array( 'https://www.example.com/', 200 ) ), array( $r[0], walk( 'https://www.example.com/' ), walk( 'http://www.example.com/' ) ) );
	}
	foreach ( array( 'no sign' => array(), 'only the address of the visitor' => array( 'X-Forwarded-For' => '192.0.2.1' ), 'always http' => array( 'X-Forwarded-Proto' => 'http' ) ) as $name => $signs ) {
		half_way( array( 'way' => 'proxy', 'php' => true, 'signs' => $signs ) );
		$node = fileinode( ABSPATH . '.htaccess' );
		$r    = run_https( 'force-https' );
		same( "proxy, $name: seen in the trial, the file was never touched", array( false, PLAIN_WP, $node, array( 200 ) ), array( $r[0], rootfile(), fileinode( ABSPATH . '.htaccess' ), walk( 'https://www.example.com/' ) ) );
	}
	// The server knows it and WordPress does not: wp-admin would lead to itself.
	half_way( array( 'way' => 'proxy', 'php' => false, 'front' => 'posts', 'signs' => array( 'X-Forwarded-Proto' => '{scheme}' ) ) );
	$r = run_https( 'force-https' );
	same( 'proxy: PHP does not see https', array( false, 1, PLAIN_WP ), array( $r[0], preg_match( '~Flexible~', $r[1] ), rootfile() ) );
	// All signs at once say https, whatever the server sees.
	$bad = array();
	foreach ( array( 'HTTPS' => 'on', 'HTTPS ' => '1', 'SERVER_PORT' => '443', 'HTTP:X-Forwarded-Proto' => 'https', 'HTTP:X-Forwarded-Protocol' => 'https', 'HTTP:X-Forwarded-Scheme' => 'https', 'HTTP:X-Url-Scheme' => 'https', 'HTTP:X-Forwarded-Ssl' => 'on', 'HTTP:Front-End-Https' => 'on', 'HTTP:X-Forwarded-Port' => '443', 'HTTP:CloudFront-Forwarded-Proto' => 'https', 'HTTP:CF-Visitor' => '{"scheme":"https"}', 'HTTP:Forwarded' => 'proto=https' ) as $name => $value ) {
		$v = array( trim( $name ) => $value ) + array( 'HTTPS' => 'off', 'SERVER_PORT' => '80', 'REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'www.example.com', 'REQUEST_URI' => '/', 'QUERY_STRING' => '', 'THE_REQUEST' => 'GET / HTTP/1.1' );
		$bad = null === rewrite( implode( "\n", GuardNgin_Https::lines() ), $v ) ? $bad : array_merge( $bad, array( $name ) );
	}
	same( 'proxy: each sign alone is enough', array(), $bad );
} );

web( 'a server that does not find its own website', static function () {
	$dns                  = GuardNgin_Https::$dns;
	GuardNgin_Https::$dns = static function ( $host ) {
		return array( array(), '10.0.0.7' );
	};
	same( 'dns: the card says what to do', 1, preg_match( '~does not find this website from outside.* Ask the hosting company to check the DNS~', look_https( 'security-https-address' ) ) );
	GuardNgin_Https::$dns = $dns;
} );

web( 'the rule in the file', static function () {
	half_way();
	same( 'rule: works, and it is the first one', array( true, 0 ), array( run_https( 'force-https' )[0], strpos( rootfile(), '# BEGIN GuardNgin https' ) ) );
	same( 'rule: once more changes nothing', array( true, 1 ), array( run_https( 'force-https' )[0], substr_count( rootfile(), '# BEGIN GuardNgin https' ) ) );
	same( 'rule: the pages in the caches go', true, ! empty( $GLOBALS['N']['cleared'] ) );
	foreach ( array( PLAIN_WP, str_replace( "\n", "\r\n", PLAIN_WP ), 'x', "a\r", "\n\n", '' ) as $n => $text ) {
		same( "rule: bytes $n", array( $text, $text ), array( GuardNgin_Https::with( GuardNgin_Https::with( $text, true ), false ), substr( GuardNgin_Https::with( $text, true ), -strlen( $text ), strlen( $text ) ) ?: $text ) );
	}
	$no = static function ( $name, $why, $text, $more = array() ) {
		half_way( $more );
		file_put_contents( ABSPATH . '.htaccess', $text );
		$say = look_https( 'security-https-redirect' );
		$r   = run_https( 'force-https' );
		same( "rule, no: $name", array( 1, false, $text ), array( preg_match( "~$why~", $say . $r[1] ), $r[0], rootfile() ) );
	};
	$no( 'a rule of others that asks for https', 'rule for https of somebody else', "RewriteEngine On\nRewriteCond %{HTTPS} off\nRewriteCond %{REQUEST_URI} ^/shop\nRewriteRule ^(.*)$ https://www.example.com/$1 [R=301,L]\n" . PLAIN_WP );
	$no( 'half a pair of markers', 'not one pair', "# BEGIN GuardNgin https\n" . PLAIN_WP );
	$no( 'the server refuses', 'does not follow the rule', PLAIN_WP, array( 'how' => 'refuse' ) );
	$no( 'the server does not read the file', 'does not follow the rule|no clear answer', PLAIN_WP, array( 'how' => 'off' ) );
	// Somebody else leads http there already.
	half_way();
	file_put_contents( ABSPATH . '.htaccess', "RewriteEngine On\nRewriteCond %{HTTPS} off\nRewriteRule ^(.*)$ https://www.example.com/$1 [R=301,L]\n" );
	same( 'rule: others do it already', 'ok', look_https()['https-redirect'] );
	$r = run_https( 'force-https' );
	same( 'rule: and the fix does not say the opposite', array( false, 1, 0 ), array( $r[0], preg_match( '~rule for https of somebody else in the file \.htaccess, so GuardNgin adds none~', $r[1] ), preg_match( '~not lead~', $r[1] ) ) );
	// The addresses are http again: no rule.
	plain_site();
	$r = run_https( 'force-https' );
	same( 'rule: not before the addresses', array( false, 1, PLAIN_WP ), array( $r[0], preg_match( '~do not start with https yet~', $r[1] ), rootfile() ) );
	// A page breaks with the rule: out at once.
	half_way( array( 'during' => static function ( $url ) {
		$GLOBALS['N']['codes'] = strpos( rootfile(), 'GuardNgin https' ) ? array( 'https Page' => 500 ) : array();
	} ) );
	same( 'rule: a page breaks', array( false, PLAIN_WP ), array( run_https( 'force-https' )[0], rootfile() ) );
	// The folder of the certificate gives another answer with the rule, or the other name breaks.
	foreach ( array( 'renew_breaks', 'other_breaks' ) as $what ) {
		half_way( array( $what => true, 'www' => 'server' ) );
		same( "rule: $what", array( false, PLAIN_WP ), array( run_https( 'force-https' )[0], rootfile() ) );
	}
	half_way( array( 'www' => 'server' ) );
	same( 'rule: control', true, run_https( 'force-https' )[0] );
} );

web( 'somebody writes into the part with the rule', static function () {
	$during = static function ( $change ) {
		$done = false;
		half_way( array( 'during' => static function () use ( $change, &$done ) {
			if ( ! $done && strpos( rootfile(), 'GuardNgin https' ) ) {
				$done = true;
				file_put_contents( ABSPATH . '.htaccess', $change( rootfile() ) );
				$GLOBALS['N']['codes'] = array( 'https Page' => 500 );
			}
		} ) );
		return run_https( 'force-https' );
	};
	$left = static function () {
		return GuardNgin_Https::has_core( rootfile() ) || strpos( rootfile(), 'RewriteCond' ) ? 'rule' : '';
	};
	$damage = static function () {
		return in_array( 'security-htaccess', array_column( GuardNgin_Headers::points(), 'id' ), true );
	};
	$r = $during( static function ( $t ) {
		return $t . '# more';
	} );
	same( 'into: at the end of the file', array( false, PLAIN_WP . '# more', false ), array( $r[0], rootfile(), $damage() ) );
	$during( static function ( $t ) {
		return str_replace( '# END GuardNgin https', "FileETag None\n# END GuardNgin https", $t );
	} );
	same( 'into: a line between the markers stays, the rule goes, and it is said', array( '', 1, 1, true ), array( $left(), substr_count( rootfile(), 'FileETag None' ), substr_count( rootfile(), PLAIN_WP ), $damage() ) );
	$during( static function ( $t ) {
		return preg_replace( '~# (BEGIN|END) GuardNgin https\n~', '', $t );
	} );
	same( 'into: the markers are gone, and the rule too', array( '', 1 ), array( $left(), substr_count( rootfile(), PLAIN_WP ) ) );
	$r = $during( static function ( $t ) {
		return str_replace( 'RewriteCond %{SERVER_PORT}', "FileETag None\nRewriteCond %{SERVER_PORT}", $t );
	} );
	same( 'into: it cannot be told, so it is kept and said', array( false, 1, true, true ), array( $r[0], preg_match( '~could not come back~', $r[1] ), isset( get_option( 'guardngin_htaccess_open' )['tries'] ), $damage() ) );
	unset( $GLOBALS['options']['guardngin_htaccess_open'] );
	@unlink( ABSPATH . '.htaccess.guardngin' );
	// An earlier change that was killed, and no request of a visitor tries it any more: the repair puts it back first.
	half_way();
	$was = rootfile();
	file_put_contents( ABSPATH . '.htaccess', $was . "# killed\n" );
	$GLOBALS['options']['guardngin_htaccess_open'] = array( 'time' => (int) GuardNgin_Htaccess::now() - 61, 'key' => 'other', 'file' => ABSPATH . '.htaccess', 'was' => base64_encode( $was ), 'sum' => md5( $was . "# killed\n" ), 'tries' => 5, 'next' => (int) GuardNgin_Htaccess::now() - 1 );
	$r = run_https( 'force-https' );
	same( 'into: a repair ends the killed change first', array( true, 'rule', 0, false ), array( $r[0], $left(), substr_count( rootfile(), '# killed' ), get_option( 'guardngin_htaccess_open' ) ) );
	// GuardNgin leaves, and somebody has a line there.
	half_way();
	run_https( 'force-https' );
	same( 'into: control', false, $damage() );
	file_put_contents( ABSPATH . '.htaccess', str_replace( '# END GuardNgin https', "FileETag None\n# END GuardNgin https", rootfile() ) );
	same( 'into: a working rule with a line of somebody else is no damage', false, $damage() );
	GuardNgin_Schedule::deactivate();
	GuardNgin_Quiet::over( false );
	same( 'into: leave', array( '', 1 ), array( $left(), substr_count( rootfile(), 'FileETag None' ) ) );
	half_way();
	file_put_contents( ABSPATH . '.htaccess', implode( "\n", GuardNgin_Https::lines() ) . "\n" . PLAIN_WP );
	same( 'into: leave without markers', array( true, 1 ), array( GuardNgin_Https::leave(), substr_count( rootfile(), PLAIN_WP ) ) );
	file_put_contents( ABSPATH . '.htaccess', "# mine\n" . GuardNgin_Https::lines()[ count( GuardNgin_Https::lines() ) - 2 ] . "\n" );
	same( 'into: leave says when it cannot', false, GuardNgin_Https::leave() );
	GuardNgin_Schedule::deactivate();
	GuardNgin_Quiet::over( false );
	same( 'into: in History too', 1, count( array_keys( array_column( GuardNgin_Events::all( 0, 0 ), 'id' ), 'left-https', true ) ) );
} );

// ---------------------------------------------------------------- Time.

/** Does somebody write the addresses? */
function watch_home() {
	add_filter( 'pre_update_option_home', static function ( $v ) {
		$GLOBALS['N']['touched'] = true;
		return $v;
	} );
}

web( 'as many requests as needed, none longer than 18 seconds', static function () {
	mt_srand( 7 );
	$jump = static function () {
		$GLOBALS['N']['slow'] = mt_rand( 10, 60 ) / 10;
	};
	foreach ( array( '0.2' => 0.2, '1.9' => 1.9, '3' => 3, '5' => 5, '8' => 8, '1 to 6' => null ) as $name => $slow ) {
		$more = null === $slow ? array( 'during' => $jump ) : array( 'slow' => $slow );
		plain_site( $more );
		fresh();
		$at = $GLOBALS['slept'];
		$is = GuardNgin_Https::points()[0];
		same( "time $name: the check", array( 'https-address', true ), array( isset( $is['fix'] ) ? $is['fix'] : $is, $GLOBALS['slept'] - $at <= 18.01 ) );
		same( "time $name: the check only looks", array(), glob( $GLOBALS['uploads'] . '/*' ) );
		$r = run_https( 'https-address' );
		same( "time $name: the addresses", array( true, true, 'https://www.example.com', false, false ), array( $r[0], $r[2] <= 18.01, get_option( 'home' ), get_option( 'guardngin_steps' ), get_option( 'guardngin_https_open' ) ) );
		same( "time $name: how many logins end", 1, substr_count( $r[1], 'log in once more' ) );
		$r = run_https( 'force-https' );
		same( "time $name: the rule", array( true, true, true, false ), array( $r[0], $r[2] <= 18.01, GuardNgin_Https::has_rule(), get_option( 'guardngin_steps' ) ) );
		$k = '';
		foreach ( GuardNgin_Fixes::log() as $l ) {
			$k = 'force-https' === $l['fix'] && $l['ok'] ? $l['key'] : $k;
		}
		$at = $GLOBALS['slept'];
		$r  = GuardNgin_Fixes::undo( $k );
		same( "time $name: undo", array( true, true, false, 'http://www.example.com' ), array( $r['ok'], $GLOBALS['slept'] - $at <= 18.01, GuardNgin_Https::has_rule(), get_option( 'home' ) ) );
	}
	// Slower than that: the reason, and the website never has the change for some seconds.
	foreach ( array( 9.5, 11, 14 ) as $slow ) {
		$why = $slow > 12 ? '~only up to 8 seconds|no clear answer|gives no answer~' : '~only up to 8 seconds~'; // lane gentle: one question without an answer is enough.
		plain_site( array( 'slow' => $slow ) );
		watch_home();
		$r = run_https( 'https-address' );
		same( "time $slow: the addresses, not touched", array( false, 1, false, true ), array( $r[0], preg_match( $why, $r[1] ), isset( $GLOBALS['N']['touched'] ), $r[2] <= 18.01 ) );
		half_way( array( 'slow' => $slow ) );
		$node = fileinode( ABSPATH . '.htaccess' );
		$r    = run_https( 'force-https' );
		same( "time $slow: the rule, not touched", array( false, 1, $node, true ), array( $r[0], preg_match( $why, $r[1] ), fileinode( ABSPATH . '.htaccess' ), $r[2] <= 18.01 ) );
	}
} );

/** Requests until the change waits for its test. */
function https_open( $fix ) {
	$note = 'force-https' === $fix ? 'guardngin_htaccess_open' : 'guardngin_https_open';
	for ( $n = 0; $n < 60; $n++ ) {
		fresh();
		$r = GuardNgin_Fixes::apply( $fix, 'automatic' );
		if ( get_option( $note ) || empty( $r['half'] ) ) {
			return ! empty( $r['half'] );
		}
		$GLOBALS['slept'] += 2;
	}
	return false;
}

/** What a visitor does with every request. */
function visitor_comes( $later ) {
	$GLOBALS['slept'] += $later;
	fresh();
	GuardNgin_Htaccess::finish();
	GuardNgin_Https::finish();
	return array( get_option( 'home' ), get_option( 'siteurl' ), GuardNgin_Https::has_rule() );
}

web( 'https: the way back when a step is missing', static function () {
	$old  = 'http://www.example.com';
	$new  = 'https://www.example.com';
	plain_site( array( 'slow' => 8 ) );
	same( 'missing: the addresses wait', array( true, $new ), array( https_open( 'https-address' ), get_option( 'home' ) ) );
	same( 'missing: not too early', array( $new, $new, false ), visitor_comes( 290 ) );
	same( 'missing: the old addresses after 5 minutes', array( $old, $old, false ), visitor_comes( 11 ) );
	$r = run_https( 'https-address' );
	same( 'missing: and later it works', true, $r[0] );
	$GLOBALS['N']['slow'] = 8;
	same( 'missing: the rule waits', array( true, true ), array( https_open( 'force-https' ), GuardNgin_Https::has_rule() ) );
	same( 'missing: the rule, not too early', true, visitor_comes( 290 )[2] );
	same( 'missing: the rule is out after 5 minutes', array( $new, $new, false ), visitor_comes( 11 ) );
	$say = look_https( 'security-https-redirect' );
	same( 'missing: nobody is asked for it', array( 1, 0 ), array( preg_match( '~The test was interrupted\. .*GuardNgin tries it again by itself~', $say ), preg_match( '~hosting company~', $say ) ) );
	$GLOBALS['options']['guardngin_fix_off']['force-https']['message'] = 'The server does not follow the rule.';
	same( 'missing: after a real failure the hosting company is', 1, preg_match( '~does not follow the rule\. Ask the hosting company~', look_https( 'security-https-redirect' ) ) );
	// Only the timer goes on with it, and it comes first.
	plain_site( array( 'slow' => 8 ) );
	https_open( 'https-address' );
	$GLOBALS['stub_timer'] = false;
	same( 'missing: a page of a person does not go on with it', null, GuardNgin_Fixes::next() );
	same( 'missing: nor a round without the timer, and it does not hang', true, GuardNgin_Runner::work() );
	$GLOBALS['stub_timer'] = true;
	// Another version comes, and GuardNgin goes: no addresses that nobody has tested.
	foreach ( array( 'new_version' => '/tmp/x/guardngin/', 'deactivate' => false ) as $what => $arg ) {
		plain_site( array( 'slow' => 8 ) );
		https_open( 'https-address' );
		GuardNgin_Schedule::$what( $arg );
		GuardNgin_Quiet::over( false );
		$line = array_slice( GuardNgin_Fixes::log(), -1 )[0];
		same( "missing: $what, History knows the reason", array( 1, false, false ), array( preg_match( 'deactivate' === $what ? '~^GuardNgin was switched off in the middle~' : '~^GuardNgin was updated in the middle of the test\. .* tries it again by itself~', $line['message'] ), isset( $line['half'] ), $line['ok'] ) );
		same( "missing: $what, not again at once", $line['message'], GuardNgin_Fixes::off( 'https-address' )['message'] );
		same( "missing: $what", array( $old, $old, false, false ), array( get_option( 'home' ), get_option( 'siteurl' ), get_option( 'guardngin_steps' ), get_option( 'guardngin_https_open' ) ) );
	}
	// An error in a later request, and an address that somebody else has set in between.
	plain_site( array( 'slow' => 5 ) );
	https_open( 'https-address' );
	$GLOBALS['N']['codes'] = array( 'https Page' => 500 );
	$r                     = run_https( 'https-address' );
	same( 'missing: an error later', array( false, $old, $old ), array( $r[0], get_option( 'home' ), get_option( 'siteurl' ) ) );
	wipe( $GLOBALS['uploads'] );
	mkdir( $GLOBALS['uploads'], 0777, true );
} );

web( 'https: the rules of the steps', static function () {
	// Proven, but PHP stopped before it was said.
	plain_site( array( 'slow' => 8 ) );
	https_open( 'https-address' );
	unset( $GLOBALS['options']['guardngin_https_open'] );
	same( 'steps: proven already', array( true, 'https://www.example.com', 'http://www.example.com' ), array( run_https( 'https-address' )[0], get_option( 'home' ), get_option( 'guardngin_https' )['home'] ) );
	// The old addresses came back while the work slept: nothing is said to be ready.
	plain_site( array( 'slow' => 8 ) );
	https_open( 'https-address' );
	$GLOBALS['options']['guardngin_https_open']['key'] = 'another';
	same( 'steps: the note is of somebody else', false, run_https( 'https-address' )[0] );
	// A timer that comes too seldom.
	plain_site( array( 'slow' => 8 ) );
	watch_home();
	for ( $n = 0; $n < 40; $n++ ) {
		fresh();
		$r = GuardNgin_Fixes::apply( 'https-address', 'automatic' );
		if ( empty( $r['half'] ) ) {
			break;
		}
		$GLOBALS['slept'] += 200;
	}
	same( 'steps: the timer comes too seldom', array( false, 1, false ), array( $r['ok'], preg_match( '~timer of WordPress~', $r['message'] ), isset( $GLOBALS['N']['touched'] ) ) );
	// A question right after the change, in the same request.
	foreach ( array( 2, 2.5, 3, 3.7, 4.4, 5, 5.5, 6, 7, 8 ) as $slow ) {
		plain_site( array( 'slow' => $slow ) );
		if ( ! https_open( 'https-address' ) ) {
			continue; // Ready in one request.
		}
		$n = 0;
		foreach ( array_keys( $GLOBALS['options']['guardngin_steps']['steps'] ) as $name ) {
			$n += $n || preg_match( '~^\d+ change$~', $name ) ? 1 : 0;
		}
		same( "steps: a question right after the change, $slow s", true, $n > 1 );
	}
	// What the first requests found out about the other name counts in the last ones too.
	half_way( array( 'slow' => 8, 'www' => 'server', 'other_breaks' => true ) );
	$r = run_https( 'force-https' );
	same( 'steps: the other name is tested in a later request', array( false, false ), array( $r[0], GuardNgin_Https::has_rule() ) );
	$ways = array();
	$note = static function () use ( &$ways ) {
		if ( get_option( 'guardngin_htaccess_open' ) || get_option( 'guardngin_https_open' ) ) {
			$p = new ReflectionProperty( 'GuardNgin_Https', 'way' );
			PHP_VERSION_ID < 80100 && $p->setAccessible( true );
			$ways[] = count( $p->getValue() );
		}
	};
	plain_site( array( 'slow' => 8, 'www' => 'server', 'during' => $note ) );
	same( 'steps: every question goes the way from outside, for both names', array( true, array( 2 ) ), array( run_https( 'https-address' )[0], array_values( array_unique( $ways ) ) ) );
	$ways = array();
	half_way( array( 'slow' => 8, 'www' => 'server', 'during' => $note ) );
	same( 'steps: and with the rule', array( true, array( 2 ) ), array( run_https( 'force-https' )[0], array_values( array_unique( $ways ) ) ) );
} );

web( 'https: PHP is killed in a step', static function () {
	foreach ( array( 'https-address', 'force-https' ) as $fix ) {
		foreach ( array( false, true ) as $goes_on ) {
			$bad = array();
			$yes = 0;
			for ( $at = 1; $at < 200; $at++ ) {
				unset( $GLOBALS['hooks']['pre_update_option_guardngin_steps'] );
				$n    = 0;
				$more = array( 'slow' => 3 );
				'force-https' === $fix ? half_way( $more ) : plain_site( $more );
				$was                    = array( get_option( 'home' ), get_option( 'siteurl' ), false );
				$text                   = rootfile();
				$tick                   = static function ( $v = null ) use ( &$n, $at ) {
					if ( ++$n === $at ) {
						$GLOBALS['killed'] = array( unserialize( serialize( $GLOBALS['options'] ) ), rootfile(), $GLOBALS['N'] );
					}
					return $v;
				};
				$GLOBALS['N']['during'] = static function () use ( $tick ) {
					$tick();
				};
				add_filter( 'pre_update_option_guardngin_steps', $tick );
				run_https( $fix );
				if ( $n < $at ) {
					break;
				}
				unset( $GLOBALS['home'] );
				$GLOBALS['options'] = $GLOBALS['killed'][0];
				$GLOBALS['home']    = &$GLOBALS['options']['home'];
				$GLOBALS['N']       = array( 'during' => null ) + $GLOBALS['killed'][2];
				file_put_contents( ABSPATH . '.htaccess', $GLOBALS['killed'][1] );
				$GLOBALS['slept'] += 11;
				// Proven, and the note is gone: it stays.
				$ok = ! get_option( 'guardngin_https_open' ) && ! get_option( 'guardngin_htaccess_open' ) && array( get_option( 'home' ), get_option( 'siteurl' ), GuardNgin_Https::has_rule() ) !== $was;
				$ok = $goes_on ? run_https( $fix )[0] : $ok;
				$is = visitor_comes( empty( $GLOBALS['killed'][0]['guardngin_steps'] ) || $GLOBALS['killed'][0]['guardngin_steps']['busy'] ? 61 : 301 );
				if ( $ok ? $is === $was : ( $is !== $was || rootfile() !== $text ) ) {
					$bad[] = $at;
				}
				$yes += $ok ? 1 : 0;
			}
			same( "killed: $fix, " . ( $goes_on ? 'and the next step comes: ready, or as before' : 'as before after a minute' ), array( array(), true, true ), array( $bad, $at > 20 && $at < 200, $goes_on ? $yes > 10 : $yes < 3 ) );
		}
	}
	unset( $GLOBALS['killed'] );
	wipe( $GLOBALS['uploads'] );
	mkdir( $GLOBALS['uploads'], 0777, true );
	array_map( 'unlink', (array) glob( ABSPATH . '.htaccess.*' ) );
} );

// ---------------------------------------------------------------- After it.

web( 'HSTS comes a week later', static function () {
	nights( 2 );
	fresh();
	$hsts = static function () {
		$i = GuardNgin_Headers::points()[1];
		return $i['status'] . ' ' . (int) preg_match( '~less than 7 days~', $i['detail'] );
	};
	same( 'hsts: not in the same week', 'info 1', $hsts() );
	$GLOBALS['options']['guardngin_https']['time'] -= 8 * DAY_IN_SECONDS;
	same( 'hsts: after it', 'fix 0', $hsts() );
	same( 'hsts: on', true, GuardNgin_Fixes::apply( 'hsts', 'automatic' )['ok'] );
	// Undo of https with HSTS on: browsers are told to forget it before the rule goes.
	$k = '';
	foreach ( GuardNgin_Fixes::log() as $l ) {
		$k = 'force-https' === $l['fix'] && $l['ok'] ? $l['key'] : $k;
	}
	$r = GuardNgin_Fixes::undo( $k );
	same( 'hsts: undo of https switches it off first', array( true, 0, false ), array( $r['ok'], GuardNgin_Headers::here( rootfile() )['hsts'], GuardNgin_Https::has_rule() ) );
} );

web( 'old addresses in the database', static function () {
	$db = $GLOBALS['wpdb'];
	same( 'old: not before the change', array(), GuardNgin_Https::old_addresses() );
	half_way();
	same( 'old: none', 'ok', GuardNgin_Https::old_addresses()[0]['status'] );
	$db->counts = array( 'posts' => 3, 'options' => array( 'et_divi', 'widget_text' ), 'yoast' => 25 );
	$i          = GuardNgin_Https::old_addresses()[0];
	same( 'old: named', array( 'info', 1 ), array( $i['status'], preg_match( '~3 pages, 2 settings, 25 of Yoast SEO .*et_divi, widget_text.*does not change them by itself~', $i['title'] . ' ' . $i['detail'] ) ) );
	same( 'old: nobody looks at guid', array(), preg_grep( '~guid~', $db->sql ) );
	$db->counts['posts'] = null;
	same( 'old: no answer', 'info', GuardNgin_Https::old_addresses()[0]['status'] );
} );

web( 'GuardNgin leaves', static function () {
	nights( 2 );
	fresh();
	GuardNgin_Schedule::deactivate();
	GuardNgin_Quiet::over( false );
	same( 'leave: the rule is out, the addresses stay', array( PLAIN_WP, 'https://www.example.com' ), array( rootfile(), get_option( 'home' ) ) );
	same( 'leave: it opens', array( 200 ), walk( 'https://www.example.com/' ) );
} );

web( 'nothing of GuardNgin takes it for another website', static function () {
	$minute = GuardNgin_Schedule::share( 'minute', 9999 );
	$events = count( GuardNgin_Events::all( 0, 0 ) );
	GuardNgin_Watch::address( 'http://www.example.com', 'https://www.example.com' );
	same( 'same: the watch says nothing', $events, count( GuardNgin_Events::all( 0, 0 ) ) );
	GuardNgin_Watch::address( 'http://www.example.com', 'https://www.example.net' );
	same( 'same: control', $events + 1, count( GuardNgin_Events::all( 0, 0 ) ) );
	half_way();
	same( 'same: its time of the night stays', $minute, GuardNgin_Schedule::share( 'minute', 9999 ) );
} );

web( 'the address in the settings', static function () {
	$is = static function ( $home, $site ) {
		update_option( 'home', $home );
		update_option( 'siteurl', $site );
		$i = call_user_func( array( GuardNgin_Runner::load( 'settings' ), 'address' ) );
		return $i['status'] . ( preg_match( '~hosting|certificate~', $i['title'] . $i['detail'] ) ? ' !' : '' );
	};
	same( 'settings: http, and the way to https is in Security', array( 'ok', 'ok', 'ok', 'ask' ), array(
		$is( 'http://www.example.com', 'http://www.example.com' ), $is( 'https://www.example.com', 'http://www.example.com' ), $is( 'https://www.example.com', 'https://www.example.com' ), $is( 'https://www.example.com', 'https://example.com' ),
	) );
} );

// ---------------------------------------------------------------- The lists of WP Rocket.

require_once __DIR__ . '/rocket.php';

/** The tables of WP Rocket: name without prefix => rows. */
class Rocket_Lists_Db extends Https_Db {
	public $tables = array();
	private function rows( $sql ) {
		preg_match( '~FROM `wp_(\w+)`~', $sql, $m );
		return $this->tables[ $m[1] ];
	}
	public function get_col( $q ) {
		$sql = is_array( $q ) ? $q[0] : $q;
		if ( 0 === strpos( $sql, 'SHOW TABLES' ) ) {
			$this->sql[] = $sql;
			return array_merge( array( 'wp_wpr_rocket_cache' ), preg_filter( '~^~', 'wp_', array_keys( $this->tables ) ) );
		}
		if ( 0 === strpos( $sql, 'SHOW COLUMNS' ) ) {
			$this->sql[] = $sql;
			return array_keys( current( $this->rows( $sql ) ) );
		}
		return parent::get_col( $q );
	}
	public function get_var( $q ) {
		if ( ! is_array( $q ) || ! strpos( $q[0], '`wp_wpr_' ) ) {
			return parent::get_var( $q );
		}
		$this->sql[] = $q[0];
		preg_match_all( '~`(\w+)` LIKE %s~', $q[0], $m );
		$n = 0;
		foreach ( $this->rows( $q[0] ) as $row ) {
			$is = false;
			foreach ( $m[1] as $k => $column ) {
				// As MySQL: % is anything, and a backslash takes the meaning of the next sign away.
				$is = $is || preg_match( '~^' . preg_replace_callback( '~\\\\(.)|%|.~s', static function ( $c ) {
					return '%' === $c[0] ? '.*' : preg_quote( isset( $c[1] ) ? $c[1] : $c[0], '~' );
				}, $q[1][0][ $k ] ) . '$~is', $row[ $column ] );
			}
			$n += $is && 'completed' === $row['status'] ? 1 : 0;
		}
		return (string) $n;
	}
	public function query( $q ) {
		$this->sql[] = is_array( $q ) ? $q[0] : $q;
		return parent::query( $q );
	}
}

/** A part of WP Rocket with the name of the real one: it empties its tables, and leaves rows alone that it still works on. */
class Rocket_Part {
	private $names;
	public function __construct( $names ) {
		$this->names = $names;
	}
	private function clean( $step ) {
		$GLOBALS['tried'] = get_option( 'guardngin_rocket_lists' );
		step( $step );
		foreach ( $this->names as $name ) {
			$GLOBALS['wpdb']->tables[ $name ] = array_filter( $GLOBALS['wpdb']->tables[ $name ], static function ( $row ) {
				return 'completed' !== $row['status'];
			} ) + array( 'last' => array_fill_keys( array_keys( current( $GLOBALS['wpdb']->tables[ $name ] ) ), '' ) );
		}
	}
	public function truncate_tables() {
		$this->clean( 'lists' );
	}
	public function truncate_used_css() {
		$this->clean( 'reduced' );
	}
}

/** The box of WP Rocket with its parts. */
class Rocket_Box {
	private $parts;
	public function __construct( $parts ) {
		$this->parts = $parts;
	}
	public function has( $name ) {
		return isset( $this->parts[ $name ] );
	}
	public function get( $name ) {
		return $this->parts[ $name ];
	}
}

/** A website with WP Rocket. $parts = which calls this version has. */
function rocket_site( $https, $parts = array( 'performance_hints_admin_controller', 'rucss_admin_subscriber' ) ) {
	$https && update_option( 'home', 'https://www.example.com' );
	$https && update_option( 'siteurl', 'https://www.example.com' );
	update_option( 'wp_rocket_settings', array( 'remove_unused_css' => 1 ) );
	$row = static function ( $url, $column, $text, $status = 'completed' ) {
		return array( 'id' => '1', 'url' => $url, $column => $text, 'status' => $status );
	};
	$font                = 'http:\/\/www.example.com\/a_b.woff2';
	$GLOBALS['wpdb']     = new Rocket_Lists_Db();
	$GLOBALS['steps']    = array();
	$GLOBALS['wpdb']->tables = array(
		'wpr_preload_fonts'               => array(
			$row( 'https://www.example.com', 'fonts', '["' . $font . '"]' ),
			$row( 'https://www.example.com/a', 'fonts', '["' . str_replace( 'www.', '', $font ) . '"]' ),
			$row( 'https://www.example.com/b', 'fonts', '["https:\/\/www.example.com\/a.woff2","http:\/\/www.example.org\/a.woff2","\/x"]' ),
			$row( 'https://www.example.com/c', 'fonts', '["' . $font . '"]', 'in-progress' ),
		),
		'wpr_above_the_fold'              => array( $row( 'https://www.example.com', 'lcp', '{"src":"http://www.example.com/a.jpg"}' ) ),
		'wpr_lazy_render_content'         => array( $row( 'https://www.example.com', 'below_the_fold', '["abc"]' ) ),
		'wpr_preconnect_external_domains' => array( $row( 'https://www.example.com', 'domains', '["https:\/\/fonts.gstatic.com"]' ) ),
		'wpr_rucss_used_css'              => array( $row( 'http://www.example.com/a', 'css', '' ), $row( 'http://www.example.com/b', 'css', '' ) ),
	);
	$all = array(
		'performance_hints_admin_controller' => new Rocket_Part( array( 'wpr_preload_fonts', 'wpr_above_the_fold', 'wpr_lazy_render_content', 'wpr_preconnect_external_domains' ) ),
		'rucss_admin_subscriber'             => new Rocket_Part( array( 'wpr_rucss_used_css' ) ),
	);
	add_filter( 'rocket_container', static function () use ( $all, $parts ) {
		return new Rocket_Box( array_intersect_key( $all, array_flip( $parts ) ) );
	} );
}

/** The point as the page shows it: status, fix, and the text. */
function rocket_point() {
	$i = GuardNgin_Https::rocket_point();
	return $i ? array( trim( $i[0]['status'] . ' ' . $i[0]['fix'] ), $i[0]['title'] . ' | ' . $i[0]['detail'], isset( $i[0]['who'] ) ? $i[0]['who'] : '' ) : array( '', '', '' );
}

/** WP Rocket has filled its tables again, all with https. $names = these only, the others stay. */
function rocket_good( $names = null ) {
	$was = $GLOBALS['wpdb']->tables;
	$GLOBALS['wpdb']->tables = array();
	$steps = $GLOBALS['steps'];
	$parts = $GLOBALS['hooks']['rocket_container'];
	$sql   = $GLOBALS['wpdb'];
	rocket_site( strpos( get_option( 'home' ), 'https' ) === 0 );
	$new = $GLOBALS['wpdb']->tables;
	array_walk_recursive( $new, static function ( &$text ) {
		$text = preg_replace( '~http:(?=//|\\\\/)~', 'https:', $text );
	} );
	$sql->tables                          = array_merge( $was, null === $names ? $new : array_intersect_key( $new, array_flip( $names ) ) );
	$GLOBALS['wpdb']                      = $sql;
	$GLOBALS['steps']                     = $steps;
	$GLOBALS['hooks']['rocket_container'] = $parts;
}

/** So many rows of WP Rocket are ready. */
function rocket_ready() {
	return count( array_filter( array_merge( ...array_values( array_map( 'array_values', $GLOBALS['wpdb']->tables ) ) ), static function ( $row ) {
		return 'completed' === $row['status'];
	} ) );
}

web( 'WP Rocket forgets the old addresses with the change', static function () {
	rocket_site( false );
	same( 'rocket: no point before https', '', rocket_point()[0] );
	same( 'rocket: and the fix does nothing', array( false, 8, array() ), array( GuardNgin_Https::rocket_lists()['ok'], rocket_ready(), $GLOBALS['steps'] ) );
	$r = run_https( 'https-address' );
	same( 'rocket: the addresses changed, the tables are empty', array( true, 0, 0 ), array( $r[0], rocket_ready(), substr_count( $r[1], 'WP Rocket' ) ) );
	same( 'rocket: the tables first, then the saved pages', array( 'lists', 'reduced', 'pages' ), array_slice( $GLOBALS['steps'], 0, 3 ) );
	same( 'rocket: what it still works on stays', array( 'in-progress' ), array_values( array_filter( array_column( $GLOBALS['wpdb']->tables['wpr_preload_fonts'], 'status' ) ) ) );
	same( 'rocket: no point after it, and this was no try of the fix', array( '', false ), array( rocket_point()[0], get_option( 'guardngin_rocket_lists' ) ) );
	// WP Rocket fills the tables again, with https. The second night and later changes leave them alone.
	rocket_good();
	$GLOBALS['slept'] += DAY_IN_SECONDS;
	$GLOBALS['steps']  = array();
	same( 'rocket: the rule for https empties no table that is right', array( true, array( 'pages' ), 8 ), array( run_https( 'force-https' )[0], array_values( array_unique( array_intersect( $GLOBALS['steps'], array( 'lists', 'reduced', 'pages' ) ) ) ), rocket_ready() ) );
	$GLOBALS['steps'] = array();
	$k                = '';
	foreach ( GuardNgin_Fixes::log() as $l ) {
		$k = 'https-address' === $l['fix'] && $l['ok'] ? $l['key'] : $k;
	}
	GuardNgin_Fixes::undo( $k );
	same( 'rocket: Undo, now the ones with https are wrong', array( 'http://www.example.com', array( 'lists', 'reduced' ), 0 ), array( get_option( 'home' ), array_slice( $GLOBALS['steps'], 0, 2 ), rocket_ready() ) );
	same( 'rocket: GuardNgin itself only reads the tables', array(), preg_grep( '~wpr_~', preg_grep( '~^(SELECT|SHOW)~', $GLOBALS['wpdb']->sql, PREG_GREP_INVERT ) ) );
} );

web( 'somebody else changed the addresses, and WP Rocket has the old ones', static function () {
	rocket_site( true );
	list( $is, $text ) = rocket_point();
	same( 'by hand: the point, only ready ones of this website', array( 'fix rocket-lists', 1 ), array( $is, preg_match( '~^WP Rocket still uses old addresses with http: 5 \|.* It does this by itself in the next night\.$~', $text ) ) );
	same( 'by hand: it comes with the check of old addresses', array( 'security-https-old', 'security-https-rocket' ), array_column( GuardNgin_Check_Security::old_addresses(), 'id' ) );
	$r = GuardNgin_Fixes::apply( 'rocket-lists', 'automatic' );
	same( 'by hand: done', array( true, 1, 0 ), array( $r['ok'], preg_match( '~Old addresses with http in them: 5\.~', $r['message'] ), rocket_ready() ) );
	same( 'by hand: the tables first, then the saved pages, and no mark is left', array( array( 'lists', 'reduced', 'pages' ), false ), array( array_slice( $GLOBALS['steps'], 0, 3 ), get_option( GuardNgin_Schedule::CLEARING ) ) );
	same( 'by hand: solved', '', rocket_point()[0] );
	same( 'by hand: the try is counted before the work begins, so a kill counts too', 1, $GLOBALS['tried']['n'] );
	$GLOBALS['steps'] = array();
	$r                = GuardNgin_Fixes::apply( 'rocket-lists', 'anna' );
	same( 'by hand: nothing to do, so nothing is done and nothing is counted', array( true, 1, array(), 1 ), array( $r['ok'], preg_match( '~Nothing was changed~', $r['message'] ), $GLOBALS['steps'], get_option( 'guardngin_rocket_lists' )['n'] ) );
	// The theme still names a font with http, so WP Rocket finds it again.
	rocket_site( true );
	list( $is, $text, $who ) = rocket_point();
	same( 'again: never in a circle, a person looks for the cause', array( 'info', 'team', 1 ), array( $is, $who, preg_match( '~^WP Rocket saves old addresses with http again: 5 \|~', $text ) ) );
	update_option( 'guardngin_fix_log', array() );
	same( 'again: the log of the fixes has forgotten it, the count has not', 'info', rocket_point()[0] );
	$GLOBALS['options']['guardngin_rocket_lists']['time'] -= 31 * DAY_IN_SECONDS;
	same( 'again: after a month it is tried once more', 'fix rocket-lists', rocket_point()[0] );
	$GLOBALS['rocket_off'] = true;
	same( 'by hand: a table that WP Rocket does not use does not count, its licence has ended', 1, preg_match( '~: 3 \|~', rocket_point()[1] ) );
	$GLOBALS['rocket_off'] = false;
	update_option( 'wp_rocket_settings', array( 'remove_unused_css' => 0 ) );
	same( 'by hand: the same when it is switched off', 1, preg_match( '~: 3 \|~', rocket_point()[1] ) );
	update_option( 'wp_rocket_settings', array( 'remove_unused_css' => 1 ) );
	same( 'again: the second time', true, GuardNgin_Fixes::apply( 'rocket-lists', 'automatic' )['ok'] );
	foreach ( array( 0, 31, 400 ) as $days ) {
		rocket_site( true );
		$GLOBALS['options']['guardngin_rocket_lists']['time'] -= $days * DAY_IN_SECONDS;
		list( $is, $text, $who ) = rocket_point();
		same( "again: after two times never by itself, $days days later", array( 'info', 'team', 1, 0 ), array( $is, $who, preg_match( '~ 2 times, the last time on .*does not do it again by itself~', $text ), preg_match( '~next night~', $text ) ) );
	}
} );

web( 'only the table with an old address is emptied', static function () {
	foreach ( array( 'lists' => array( 'wpr_rucss_used_css' ), 'reduced' => array( 'wpr_preload_fonts', 'wpr_above_the_fold' ) ) as $want => $good ) {
		plain_site();
		$GLOBALS['hooks']['rocket_container'] = array();
		rocket_site( true );
		rocket_good( $good );
		$GLOBALS['steps'] = array();
		$keep             = array_intersect_key( $GLOBALS['wpdb']->tables, array_flip( $good ) );
		$r                = GuardNgin_Fixes::apply( 'rocket-lists', 'automatic' );
		same( "only $want: the other one stays as it is", array( true, array( $want ), $keep ), array( $r['ok'], array_values( array_intersect( $GLOBALS['steps'], array( 'lists', 'reduced' ) ) ), array_intersect_key( $GLOBALS['wpdb']->tables, array_flip( $good ) ) ) );
	}
} );

web( 'a WP Rocket without that call', static function () {
	foreach ( array( 'none' => array(), 'only one' => array( 'rucss_admin_subscriber' ) ) as $name => $parts ) {
		plain_site();
		$GLOBALS['hooks']['rocket_container'] = array();
		rocket_site( false, $parts );
		$r = run_https( 'https-address' );
		same( "older, $name: the addresses change, and the message says what stays", array( true, 1 ), array( $r[0], preg_match( '~WP Rocket still has old addresses with http in its own tables: \d+\. .*Update WP Rocket\.$~', $r[1] ) ) );
		$n = rocket_ready();
		list( $is, $text, $who ) = rocket_point();
		same( "older, $name: the point asks for an update", array( 'info', 'team', 1, $n ), array( $is, $who, preg_match( '~^This WP Rocket keeps old addresses with http: \d+ \|.* Update WP Rocket\.~', $text ), rocket_ready() ) );
		// The command line can call it all the same.
		$GLOBALS['steps'] = array();
		$r                = GuardNgin_Fixes::apply( 'rocket-lists', 'command line' );
		same( "older, $name: the fix does nothing at all", array( false, 1, $n, array(), false, false ), array( $r['ok'], preg_match( '~Nothing was changed\. Update WP Rocket~', $r['message'] ), rocket_ready(), $GLOBALS['steps'], get_option( 'guardngin_rocket_lists' ), get_option( GuardNgin_Schedule::CLEARING ) ) );
	}
	$GLOBALS['hooks']['rocket_container'] = array();
	same( 'older: no box at all', 'info', rocket_point()[0] );
} );

web( 'the database refuses a question about the tables of WP Rocket', static function () {
	rocket_site( true );
	$GLOBALS['wpdb']->last_error = 'gone away';
	$r = GuardNgin_Fixes::apply( 'rocket-lists', 'automatic' );
	same( 'refused: it does not say that there are none', array( false, 1, 8, array() ), array( $r['ok'], preg_match( '~did not answer.*Nothing was changed~', $r['message'] ), rocket_ready(), $GLOBALS['steps'] ) );
} );

web( 'WP Rocket stops in the middle', static function () {
	rocket_site( true );
	$GLOBALS['stop_at'] = 1;
	$r                  = GuardNgin_Fixes::apply( 'rocket-lists', 'automatic' );
	$GLOBALS['stop_at'] = 0;
	same( 'stop: an error of WP Rocket stops nothing, and the message says it', array( false, 1, true ), array( $r['ok'], preg_match( '~did not empty its tables\. Entries with http in them: 3\.~', $r['message'] ), in_array( 'pages', $GLOBALS['steps'], true ) ) );
	same( 'stop: it did not work, so it is offered once more', array( 'fix rocket-lists', 1 ), array( rocket_point()[0], get_option( 'guardngin_rocket_lists' )['n'] ) );
	rocket_site( true );
	$GLOBALS['stop_at'] = 3;
	GuardNgin_Fixes::apply( 'rocket-lists', 'automatic' );
	$GLOBALS['stop_at'] = 0;
	same( 'stop: tables empty, pages not cleared: the mark for a later request is there', array( 0, true ), array( rocket_ready(), (bool) get_option( GuardNgin_Schedule::CLEARING ) ) );
	rocket_site( true );
	list( $is, $text, $who ) = rocket_point();
	same( 'stop: twice, then only a notice that does not say it worked', array( 'info', 'team', 1 ), array( $is, $who, preg_match( '~^WP Rocket keeps old addresses with http: 5 \|.* 2 times, the last time on .*did not come to an end\. .*again by itself~', $text ) ) );
} );
