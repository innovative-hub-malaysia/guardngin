<?php
/**
 * Tests of the redirects.
 *
 * @package GuardNgin
 */

if ( ! class_exists( 'PDO', false ) || ! in_array( 'sqlite', PDO::getAvailableDrivers(), true ) ) {
	echo "SKIPPED the redirects: this PHP has no SQLite\n";
	return;
}
require_once __DIR__ . '/redirect-db.php';
defined( 'DB_NAME' ) || define( 'DB_NAME', 'test' );

foreach ( array(
	'url_to_postid'            => static function ( $url ) {
		$at = isset( $GLOBALS['links'] ) ? array_search( $url, $GLOBALS['links'], true ) : false;
		return false === $at ? 0 : $at;
	},
	'get_post'                 => static function ( $id ) {
		$row = isset( $GLOBALS['wpdb']->posts ) ? $GLOBALS['wpdb']->get_row( 'SELECT * FROM wp_posts WHERE ID = ' . (int) $id ) : null;
		return $row ? $row : ( isset( $GLOBALS['links'][ $id ] ) ? (object) array( 'ID' => $id, 'post_name' => 'x', 'post_status' => 'publish', 'post_type' => 'page', 'post_password' => '' ) : null );
	},
	'taxonomy_exists'          => static function ( $name ) {
		return 0 !== strpos( $name, 'gone_' );
	},
	'is_taxonomy_viewable'     => static function ( $name ) {
		return 'hidden' !== $name && 0 !== strpos( $name, 'gone_' );
	},
	'get_term_link'            => static function ( $id ) {
		return $GLOBALS['term_links'][ $id ];
	},
	'rocket_clean_files'       => static function ( $urls ) {
		$GLOBALS['cleaned'] = array_merge( isset( $GLOBALS['cleaned'] ) ? $GLOBALS['cleaned'] : array(), $urls );
	},
	'rocket_clean_home'        => static function () {
		$GLOBALS['cleaned'][] = 'home';
	},
	'is_serialized'            => static function ( $text ) {
		return (bool) preg_match( '~^a:\d+:\{~', $text );
	},
	'is_404'                   => static function () {
		return ! empty( $GLOBALS['is_404'] );
	},
	'doing_action'             => null,
	'deactivate_plugins'       => static function ( $file ) {
		// As WordPress: the list is read before the plugin works, and written after it.
		$on = (array) get_option( 'active_plugins', array() );
		do_action( 'deactivated_plugin', $file );
		update_option( 'active_plugins', array_values( array_diff( $on, array( $file ) ) ) );
	},
	'activate_plugin'          => static function ( $file ) {
		empty( $GLOBALS['on_activate'] ) || $GLOBALS['on_activate']( $file ); // lane 156: the file of the plugin runs first.
		update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins', array() ), array( $file ) ) );
	},
) as $gn_name => $gn_f ) {
	$GLOBALS['redirect_stub'][ $gn_name ] = $gn_f;
	if ( $gn_f && ! function_exists( $gn_name ) ) {
		eval( "function $gn_name( ...\$a ) { return \$GLOBALS['redirect_stub']['$gn_name']( ...\$a ); }" ); // phpcs:ignore Squiz.PHP.Eval -- only for the tests.
	}
}

/**
 * A small website that answers as WordPress does, with the redirects of the table and, when it is active, the ones of Redirection.
 *
 * @param string $url  Address.
 * @param array  $args Of the request.
 * @return array|WP_Error
 */
function redirect_site( $url, $args ) {
	$g    = 'GuardNgin_Redirects';
	$say  = static function ( $code, $h = array() ) {
		return array( 'code' => $code, 'headers' => $h, 'body' => '' );
	};
	$look = isset( $args['headers'][ GuardNgin_Redirects::HEADER ] ) ? strtok( $args['headers'][ GuardNgin_Redirects::HEADER ], ':' ) : '';
	$GLOBALS['site']['asked'][] = trim( $look . ' ' . $url );
	if ( ! $g::is_own( $url ) ) {
		$is = isset( $GLOBALS['site']['world'][ $url ] ) ? $GLOBALS['site']['world'][ $url ] : 200;
		return is_int( $is ) ? ( $is ? $say( $is ) : new WP_Error( 'x', 'cURL error 28: timed out' ) ) : $say( 301, array( 'Location' => $is ) );
	}
	if ( ! empty( $GLOBALS['site']['down'] ) ) {
		return $say( 503 );
	}
	list( $path, $query ) = $g::parts( $url );
	$pages                = $GLOBALS['site']['pages'];
	$other                = $path;
	foreach ( array( $path . '?' . $query, $path ) as $try ) {
		// "/a/?x=1" and "/a/?" = Redirection answers only to exactly this, "/a/" = whatever the query is.
		$other = isset( $GLOBALS['site']['other'][ $try ] ) ? $try : $other;
	}
	$page                 = isset( $pages[ rtrim( $path, '/' ) . '/' ] ) ? $pages[ rtrim( $path, '/' ) . '/' ] : 0;
	$vars                 = array_intersect( array( 's', 'p' ), array_map( static function ( $q ) {
		return strtok( $q, '=' );
	}, $g::query( $query ) ) );
	$h                    = array();
	if ( 'only' !== $look && 'none' !== $look && in_array( 'redirection/redirection.php', (array) get_option( 'active_plugins', array() ), true ) && isset( $GLOBALS['site']['other'][ $other ] ) ) {
		return $say( $GLOBALS['site']['other'][ $other ][0], array( 'Location' => $GLOBALS['site']['other'][ $other ][1], 'X-Redirect-By' => 'redirection' ) );
	}
	$row = null;
	if ( 'none' !== $look && empty( $GLOBALS['site']['cached'][ $path ] ) ) {
		$row = $g::pick(
			array_filter(
				$g::rows( $g::keys( $path, $query, true ), 'only' === $look ),
				static function ( $row ) use ( $page ) {
					return ! $page || $row->early;
				}
			),
			$path,
			$query
		);
	}
	if ( $look ) {
		$h[ $g::ANSWER ] = ( ! $page ? 'no' : ( '' !== $query && ! $vars ? 'same' : 'yes' ) ) . ( $row ? ' ' . $row->id : '' );
	}
	if ( $row && $row->code >= 300 && $row->code < 400 && $g::parts( $g::target( $row, $path, $query ) ) !== array( $path, $query ) && ( $g::is_own( $g::target( $row, $path, $query ) ) || $g::seal( $row ) === $row->okay ) ) {
		return $say( (int) $row->code, $h + array( 'Location' => $g::target( $row, $path, $query ), 'X-Redirect-By' => 'GuardNgin' ) );
	}
	if ( is_string( $page ) ) {
		return $say( 301, array( 'Location' => $page ) );
	}
	if ( 200 === $page && ! empty( $GLOBALS['site']['slash'] ) && '/' !== substr( $path, -1 ) ) {
		return $say( 301, $h + array( 'Location' => $g::absolute( $path . '/' . ( '' === $query ? '' : '?' . $query ) ) ) );
	}
	return $say( $page ? $page : ( $row && $row->code >= 400 ? (int) $row->code : 404 ), $h );
}

/**
 * A new website for a test.
 *
 * @param array  $pages Path => code, or the address where it leads.
 * @param string $home  Its address.
 */
function redirect_new( $pages = array(), $home = 'https://www.example.com' ) {
	$GLOBALS['wpdb']    = new Redirect_Db();
	$GLOBALS['options'] = array( 'home' => $home, 'permalink_structure' => '/%postname%/' );
	$GLOBALS['site']    = array( 'pages' => $pages, 'world' => array(), 'other' => array(), 'asked' => array(), 'cached' => array() );
	$GLOBALS['server']  = 'redirect_site';
	$GLOBALS['links']   = array();
	GuardNgin_Redirect_Test::fresh();
	same( 'the tables', true, GuardNgin_Redirect_List::ready() );
}

/**
 * Add one, and say how it went.
 *
 * @param string $old  Old address.
 * @param string $new  New address.
 * @param array  $more More.
 * @param array  $yes  Confirmed.
 * @return string Code.
 */
function redirect_add( $old, $new, $more = array(), $yes = array() ) {
	GuardNgin_Redirect_Test::fresh();
	return GuardNgin_Redirect_Test::add( array( array( 'old' => $old, 'new' => $new ) + $more ), $yes )[0]['code'];
}

/**
 * Where does a visitor get? As the website answers.
 *
 * @param string $url Path.
 * @return string Code and address.
 */
function redirect_to( $url ) {
	$r = redirect_site( GuardNgin_Redirects::absolute( $url ), array() );
	return $r['code'] . ( isset( $r['headers']['Location'] ) ? ' ' . $r['headers']['Location'] : '' );
}

/**
 * A row as clean() makes it, with something else.
 *
 * @param array $more Columns.
 * @return object
 */
function redirect_row( $more = array() ) {
	return (object) ( $more + array( 'id' => 1, 'old' => '/a/', 'new' => '/b/', 'kind' => 'one', 'code' => 301, 'query' => 'any', 'strict' => 0, 'early' => 0, 'place' => 0, 'active' => 1, 'okay' => '' ) );
}

/**
 * A part of the page in wp-admin.
 *
 * @param string $part Name of the function.
 * @param mixed  ...$with What it gets.
 * @return string HTML.
 */
function redirect_page( $part, ...$with ) {
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-redirect-page.php';
	$f = new ReflectionMethod( 'GuardNgin_Redirect_Page', $part );
	PHP_VERSION_ID < 80100 && $f->setAccessible( true );
	return $f->invoke( null, ...$with );
}

$gn_db = $GLOBALS['wpdb'];
isset( $GLOBALS['uploads'] ) || $GLOBALS['uploads'] = ABSPATH . 'uploads';
foreach ( array( ABSPATH . 'wp-admin/includes/plugin.php', WP_PLUGIN_DIR . '/redirection/redirection.php' ) as $gn_file ) {
	is_dir( dirname( $gn_file ) ) || mkdir( dirname( $gn_file ), 0755, true );
	is_file( $gn_file ) || file_put_contents( $gn_file, '<?php' );
}

group( 'redirect: addresses', static function () {
	$g                          = 'GuardNgin_Redirects';
	$GLOBALS['options']['home'] = 'https://www.example.com';
	same( 'umlaut', '/über-uns/', $g::plain( '/%C3%BCber-uns/' ) );
	same( 'umlaut, small code', '/über-uns/', $g::plain( '/%c3%bcber-uns/' ) );
	same( 'Chinese', '/关于我们/', $g::plain( '/%E5%85%B3%E4%BA%8E%E6%88%91%E4%BB%AC/' ) );
	same( 'back again', '/%E5%85%B3%E4%BA%8E%E6%88%91%E4%BB%AC/', $g::coded( '/关于我们/' ) );
	same( 'what has a meaning stays', '/a%2Fb%3Fc%23d%25e', $g::plain( '/a%2fb%3fc%23d%25e' ) );
	same( 'coded twice is the same', $g::coded( '/50%25/ü/' ), $g::coded( $g::plain( $g::coded( '/50%25/ü/' ) ) ) );
	same( 'no UTF-8', '/caf%E9/', $g::plain( '/caf%e9/' ) );
	same( 'no UTF-8 stays in coded', '/caf%E9/', $g::coded( '/caf%E9/' ) );
	same( 'a space', '/a%20b/', $g::coded( $g::plain( '/a%20b/' ) ) );
	same( 'a line in it', '/a%0Ab', $g::plain( '/a%0ab' ) );
	class_exists( 'Normalizer', false ) && same( 'ü of a Mac', $g::plain( '/%C3%BC' ), $g::plain( "/u\xCC\x88" ) );
	same( 'parts', array( '/a/b/', 'x=1' ), $g::parts( 'https://www.example.com//a//b/?x=1#top' ) );
	same( 'parts, front', array( array( '/', '' ), array( '/', 'p=1' ) ), array( $g::parts( 'https://www.example.com' ), $g::parts( 'https://www.example.com?p=1' ) ) );
	same( 'a path that looks like a host', array( '/evil.example/x', '' ), $g::parts( '//evil.example/x' ) );
	same( 'key: case, slash, code', array( $g::key( '/über/x' ) ), array_values( array_unique( array( $g::key( '/über/x' ), $g::key( '/ÜBER/X/' ), $g::key( $g::plain( '/%C3%9Cber/x' ) ) ) ) ) );
	same( 'query in another order', $g::query( 'b=2&a=1' ), $g::query( 'a=1&b=2' ) );
	same( 'query without utm', array( 'id=5' ), $g::query( 'utm_source=x&id=5&fbclid=1&gclid=2', false ) );
	same( 'own', array( true, true, true, false, false, false, false ), array_map( array( $g, 'is_own' ), array( 'https://www.example.com/a', 'http://example.com', 'https://EXAMPLE.com/', 'https://shop.example.com/', 'https://www.example.com.evil.test/', 'https://www.example.com@evil.test/', '/a' ) ) );
	same( 'absolute', array( 'https://www.example.com/a', 'https://x.test/', '', '', 'https://www.example.com/evil.test/' ), array_map( array( $g, 'absolute' ), array( '/a', 'https://x.test/', 'a', 'javascript:alert(1)', '//evil.test/' ) ) );
	$GLOBALS['options']['home'] = 'https://www.example.com/shop';
	same( 'folder', array( '/shop/', 'https://www.example.com' ), array( $g::base(), $g::origin() ) );
} );

group( 'redirect: what fits', static function () {
	$g                          = 'GuardNgin_Redirects';
	$GLOBALS['options']['home'] = 'https://www.example.com';
	$go                         = static function ( $row, $url ) use ( $g ) {
		list( $path, $query ) = $g::parts( $url );
		$row                  = redirect_row( $row );
		// The key has to find everything that fits.
		if ( $g::fits( $row, $path, $query ) && ! in_array( $g::row_key( $row ), $g::keys( $path, $query, true ), true ) ) {
			return 'NO KEY';
		}
		return $g::fits( $row, $path, $query ) ? preg_replace( '~^https://www.example.com~', '', $g::target( $row, $path, $query ) ) : '-';
	};
	foreach ( array(
		array( 'exact', array(), array( '/a/' => '/b/', '/a' => '/b/', '/A/' => '/b/', '/a/x' => '-', '/ab/' => '-', '/a/?x=1' => '/b/?x=1', '/a/?utm_source=q' => '/b/?utm_source=q' ) ),
		array( 'case and slash count', array( 'strict' => 3 ), array( '/a/' => '/b/', '/a' => '-', '/A/' => '-' ) ),
		array( 'with a query', array( 'old' => '/a/?id=5', 'query' => 'track' ), array( '/a/' => '-', '/a/?id=5' => '/b/', '/a/?id=6' => '-', '/a/?id=5&x=1' => '-', '/a/?utm_source=q&id=5' => '/b/?utm_source=q' ) ),
		array( 'with a query, everything goes along', array( 'old' => '/a/?id=5', 'query' => 'any' ), array( '/a/' => '-', '/a/?x=1&id=5' => '/b/?x=1&id=5' ) ),
		array( 'the name of a part in any case, its value not', array( 'old' => '/a/?Id=x', 'query' => 'drop', 'strict' => 1 ), array( '/a/?id=x' => '/b/', '/a/?id=X' => '-' ) ),
		array( 'a list has an order', array( 'old' => '/a/?x[]=1&x[]=2', 'query' => 'exact' ), array( '/a/?x[]=1&x[]=2' => '/b/', '/a/?x%5B%5D=1&x[]=2' => '/b/', '/a/?x[]=2&x[]=1' => '-' ) ),
		array( 'in this order', array( 'old' => '/a/?s=%C3%BC&b=1', 'query' => 'order' ), array( '/a/?s=ü&b=1' => '/b/', '/a/?b=1&s=%C3%BC' => '-', '/a/?s=%c3%bc&B=1' => '/b/' ) ),
		array( 'drop', array( 'query' => 'drop' ), array( '/a/?x=1' => '/b/' ) ),
		array( 'exact query', array( 'query' => 'exact' ), array( '/a/?x=1' => '-', '/a/' => '/b/' ) ),
		array( 'all', array( 'kind' => 'all', 'query' => 'drop' ), array( '/a/' => '/b/', '/a' => '/b/', '/a/x/y?z=1' => '/b/', '/ab' => '-' ) ),
		array( 'all, slash counts', array( 'kind' => 'all', 'query' => 'drop', 'strict' => 3 ), array( '/a/' => '/b/', '/a' => '-', '/a/x' => '/b/' ) ),
		array( 'rest', array( 'kind' => 'rest' ), array( '/a/' => '/b/', '/a' => '/b/', '/a/x/y/?z=1' => '/b/x/y/?z=1', '/A/x' => '/b/x', '/a/%C3%BC/' => '/b/%C3%BC/', '/ab' => '-' ) ),
		array( 'rest, to another website', array( 'kind' => 'rest', 'new' => 'https://x.test/n/' ), array( '/a//evil.test/' => 'https://x.test/n/evil.test/', '/a/\\evil' => 'https://x.test/n/%5Cevil' ) ),
		array( 'rest, letters that get longer', array( 'kind' => 'rest', 'old' => '/%C4%B0/' ), array( '/%C4%B0/abc' => '/b/abc' ) ),
		array( 'regex', array( 'kind' => 'regex', 'old' => '^/a/(\d+)/(.*)', 'new' => '/b/$2?id=$1' ), array( '/a/12/x' => '/b/x?id=12', '/a/x/' => '-', '/A/1/' => '/b/?id=1' ) ),
		array( 'regex never to another website', array( 'kind' => 'regex', 'old' => '^/go(.*)', 'new' => '/$1' ), array( '/go/evil.test' => '/evil.test', '/go/\\evil.test' => '/evil.test' ) ),
		array( 'regex that is broken', array( 'kind' => 'regex', 'old' => '^/a/((', 'new' => '/b/' ), array( '/a/' => '-' ) ),
		array( 'fragment', array( 'new' => '/b/#top' ), array( '/a/?x=1' => '/b/?x=1#top' ) ),
		array( 'the new address has its own query', array( 'new' => '/b/?x=9' ), array( '/a/?x=1&y=2' => '/b/?x=9&y=2' ) ),
		array( 'Chinese', array( 'old' => '/%E5%85%B3/' ), array( '/%e5%85%b3' => '/b/', '/关/' => '/b/' ) ),
	) as $t ) {
		$is = array();
		foreach ( $t[2] as $url => $want ) {
			$is[ $url ] = $go( $t[1], $url );
		}
		same( 'fits: ' . $t[0], $t[2], $is );
	}
	$rows = array(
		redirect_row( array( 'id' => 1, 'kind' => 'regex', 'old' => '^/a', 'new' => '/regex/' ) ),
		redirect_row( array( 'id' => 2, 'kind' => 'all', 'old' => '/a/', 'new' => '/all/' ) ),
		redirect_row( array( 'id' => 3, 'kind' => 'rest', 'old' => '/a/b/', 'new' => '/rest/' ) ),
		redirect_row( array( 'id' => 4, 'old' => '/a/b/c/', 'new' => '/one/' ) ),
		redirect_row( array( 'id' => 5, 'old' => '/a/b/c/?x=1', 'query' => 'track', 'new' => '/x/' ) ),
	);
	$is = array();
	foreach ( array( '/a/b/c/', '/a/b/c/?x=1', '/a/b/d', '/a/z', '/az' ) as $url ) {
		$is[] = $g::pick( $rows, ...$g::parts( $url ) )->id;
	}
	same( 'the closest one', array( 4, 5, 3, 2, 1 ), $is );
} );

group( 'redirect: + is a space', static function () {
	redirect_new();
	// Redirection reads it like that in a path, but not in a pattern.
	$g   = 'GuardNgin_Redirects';
	$fit = static function ( $old, $url, $more = array() ) use ( $g ) {
		$row = redirect_row( array( 'old' => $old ) + $more );
		list( $path, $query ) = $g::parts( $url );
		return (int) ( in_array( $g::row_key( $row ), $g::keys( $path, $query, true ), true ) && $g::fits( $row, $path, $query ) );
	};
	same( 'in the request', array( 1, 1, 1 ), array( $fit( '/space page', '/space+page' ), $fit( '/space%20page/', '/space+page' ), $fit( '/space page', '/space%20page' ) ) );
	same( 'in the old address', array( 1, 1 ), array( $fit( '/space+page', '/space%20page' ), $fit( '/space+page', '/space+page/' ) ) );
	same( 'also exactly, and below', array( 1, 1, 1 ), array( $fit( '/a b', '/a+b', array( 'strict' => 3 ) ), $fit( '/a b', '/a+b/c', array( 'kind' => 'all' ) ), $fit( '/a+b', '/a%20b/c', array( 'kind' => 'rest' ) ) ) );
	same( 'nothing else', array( 0, 0 ), array( $fit( '/space page', '/spacepage' ), $fit( '/space page', '/space-page' ) ) );
	same( 'a pattern', array( 1, 0 ), array( $fit( '^/a b$', '/a%20b', array( 'kind' => 'regex' ) ), $fit( '^/a b$', '/a+b', array( 'kind' => 'regex' ) ) ) );
	same( 'the rest goes along as it was', 'https://www.example.com/n/c+d', $g::target( redirect_row( array( 'old' => '/a b/', 'new' => '/n/', 'kind' => 'rest' ) ), '/a b/c+d', '' ) );
	$ex = static function ( $old ) {
		return GuardNgin_Redirect_Move::examples( redirect_row( array( 'old' => $old ) ) );
	};
	same( 'both forms are tested before Redirection goes', array( array( '/space page', '/space+page' ), array( '/x+y/?a=b+c', '/x%20y/?a=b+c' ), array( '/x/' ) ), array( $ex( '/space page' ), $ex( '/x+y/?a=b+c' ), $ex( '/x/' ) ) );
} );

group( 'redirect: what a person writes', static function () {
	$l = 'GuardNgin_Redirect_List';
	redirect_new();
	$code = static function ( $old, $new, $more = array() ) use ( $l ) {
		$r = $l::clean( array( 'old' => $old, 'new' => $new ) + $more );
		return is_object( $r ) ? $r->old . ' ' . $r->new . ( $r->strict . $r->early ? '' : '!' ) : $r[0];
	};
	foreach ( array(
		array( 'about', 'team', '/about /team' ),
		array( ' /a/ ', 'https://www.example.com/b/', '/a/ /b/' ),
		array( 'https://example.com/a/?x=ü', '/b/', '/a/?x=%C3%BC /b/' ),
		array( '/über uns/', '/关于/', '/%C3%BCber%20uns/ /%E5%85%B3%E4%BA%8E/' ),
		array( '', '/b/', 'empty' ),
		array( 'https://other.test/a', '/b/', 'outside' ),
		array( '//other.test/a', '/b/', 'outside' ),
		array( 'mailto:x', '/b/', 'bad' ),
		array( '/a/', 'javascript:alert(1)', 'bad' ),
		array( '/a/', 'data:text/html,x', 'bad' ),
		array( '/a/', 'other.test/b', 'bad' ),
		array( '/a/', 'https://user:pass@other.test/', 'bad' ),
		array( '/a/', "/b/\r\nSet-Cookie: x", 'bad' ),
		array( '/a/', '//Other.TEST/B', '/a/ https://other.test/B' ),
		array( '/', '/b/', 'front' ),
		array( '/index.php', '/b/', 'front' ),
		array( '/?p=12', '/b/', '/?p=12 /b/' ),
		array( '/wp-admin/', '/b/', 'wordpress' ),
		array( '/wp-login.php', '/b/', 'wordpress' ),
		array( '/wp-json/x', '/b/', 'wordpress' ),
		array( '/wp-content/uploads/x.pdf', '/b/', '/wp-content/uploads/x.pdf /b/' ),
		array( '/a/', '/a', 'self' ),
		array( '/A/', '/a/', '/A/ /a/' ),
	) as $t ) {
		same( 'clean ' . $t[0] . ' > ' . $t[1], $t[2], $code( $t[0], $t[1] ) );
	}
	same( 'kind', array( 'kind', 'kind', 'circle', 'code' ), array( $code( '/a/', '/b/', array( 'kind' => 'regex' ) ), $code( '/a/?x=1', '/b/', array( 'kind' => 'all' ) ), $code( '/a/', '/a/b/', array( 'kind' => 'rest' ) ), $code( '/a/', '/b/', array( 'code' => 200 ) ) ) );
	redirect_new( array(), 'https://www.example.com/shop' );
	same( 'in a folder', array( 'outside', '/shop/a /b', 'front' ), array( $code( '/a', '/b' ), $code( '/shop/a', '/b' ), $code( '/shop/', '/b' ) ) );
} );

group( 'redirect: the tests before saving', static function () {
	redirect_new( array( '/' => 200, '/new/' => 200, '/page/' => 200, '/hop/' => 'https://www.example.com/new/', '/login/' => 'https://other.test/' ) );
	$g = 'GuardNgin_Redirects';
	same( 'saved', 'saved', redirect_add( '/gone/', '/new/' ) );
	same( 'and works', '301 https://www.example.com/new/', redirect_to( '/gone/' ) );
	same( 'the same again', 'same', redirect_add( '/GONE', '/new/' ) );
	same( 'another one for it', 'double', redirect_add( '/gone', '/page/' ) );
	same( 'dead', 'dead', redirect_add( '/x1/', '/nothing/' ) );
	same( 'the old one exists', 'exists', redirect_add( '/page/', '/new/' ) );
	same( 'the server sends it on already', 'taken', redirect_add( '/hop/', '/page/' ) );
	same( 'a chain is made short', 'saved', redirect_add( '/x2/', '/hop/' ) );
	same( 'to its end', '301 https://www.example.com/new/', redirect_to( '/x2/' ) );
	same( 'another website', 'other', redirect_add( '/x3/', 'https://other.test/' ) );
	same( 'confirmed', 'saved', redirect_add( '/x3/', 'https://other.test/', array(), array( 'other' ) ) );
	same( 'and works too', '301 https://other.test/', redirect_to( '/x3/' ) );
	same( 'the way ends on another website', 'other', redirect_add( '/x4/', '/login/' ) );
	$GLOBALS['site']['world']['https://slow.test/'] = 0;
	same( 'no answer', array( 'unsure', 'saved' ), array( redirect_add( '/x5/', 'https://slow.test/', array(), array( 'other' ) ), redirect_add( '/x5/', 'https://slow.test/', array(), array( 'other', 'unsure' ) ) ) );
	same( 'a question of nobody', 'saved', redirect_add( '/?id=12', '/new/' ) );
	same( 'stands in front of the home page', array( '301 https://www.example.com/new/', '200' ), array( redirect_to( '/?id=12' ), redirect_to( '/' ) ) );
	$GLOBALS['site']['cached']['/x6/'] = 1;
	same( 'a cache still has the old page', 'hidden', redirect_add( '/x6/', '/new/' ) );
	// A circle over two redirects.
	same( 'circle, first half', 'dead', redirect_add( '/c1/', '/c2/' ) );
	$GLOBALS['site']['pages']['/c2/'] = 200;
	redirect_add( '/c1/', '/c2/' );
	unset( $GLOBALS['site']['pages']['/c2/'] );
	same( 'circle', 'circle', redirect_add( '/c2/', '/c1/' ) );
	// /a to /b is there, now /b goes to /new: the first one is made short by itself.
	$GLOBALS['site']['pages']['/b/'] = 200;
	redirect_add( '/a/', '/b/' );
	unset( $GLOBALS['site']['pages']['/b/'] );
	same( 'the next step', 'saved', redirect_add( '/b/', '/new/' ) );
	same( 'both straight', array( '301 https://www.example.com/new/', '301 https://www.example.com/new/' ), array( redirect_to( '/a/' ), redirect_to( '/b/' ) ) );
	same( 'the option knows how many', (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_guardngin_redirects WHERE active = 1' ), $g::state()['n'] );
	same( 'and the one in front of a page', array( $g::key( '/', array( 'id=12' ) ) ), $g::state()['early'] );
	$GLOBALS['site']['down'] = true;
	same( 'the website does not answer', 'unsure', redirect_add( '/x7/', '/new/' ) );
	$GLOBALS['site']['down']  = false;
	$GLOBALS['wpdb']->refuse = 'INSERT INTO';
	same( 'the database says no', 'database', redirect_add( '/x7/', '/new/' ) );
	$GLOBALS['wpdb']->refuse = '';
} );

group( 'redirect: many at once', static function () {
	redirect_new( array( '/' => 200, '/z/' => 200 ) );
	$list = array( array( 'old' => '/x/', 'new' => '/y/' ), array( 'old' => '/y/', 'new' => 'https://example.com/z/' ), array( 'old' => '/p/', 'new' => '/q/' ), array( 'old' => '/q/', 'new' => '/p/' ), array( 'old' => '/x', 'new' => '/z/' ), 'nonsense' );
	$r    = GuardNgin_Redirect_Test::add( $list );
	same( 'a chain in the list, a circle, twice the same', array( 'saved', 'saved', 'dead', 'dead', 'same', 'empty' ), array_column( $r, 'code' ) );
	same( 'nothing is left for later', array( 'later' ), array_column( GuardNgin_Redirect_Test::add( array( $list[0] ), array(), time() - 1 ), 'code' ) );
	redirect_new( array( '/z/' => 200 ) );
	same( 'only a test', array( 'good', 0 ), array( GuardNgin_Redirect_Test::add( array( array( 'old' => '/x/', 'new' => '/z/' ) ), array(), 0, false )[0]['code'], GuardNgin_Redirects::state()['n'] ) );
} );

group( 'redirect: change and delete', static function () {
	redirect_new( array( '/n1/' => 200, '/n2/' => 200, '/page/' => 200 ) );
	$l = 'GuardNgin_Redirect_List';
	$t = 'GuardNgin_Redirect_Test';
	redirect_add( '/a/', '/n1/', array( 'note' => 'first' ) );
	same( 'new address', 'saved', $t::change( 1, array( 'new' => '/n2/' ) )['code'] );
	same( 'works', '301 https://www.example.com/n2/', redirect_to( '/a/' ) );
	same( 'not to nothing', 'dead', $t::change( 1, array( 'new' => '/n3/' ) )['code'] );
	same( 'not from a page', 'exists', $t::change( 1, array( 'old' => '/page/' ) )['code'] );
	same( 'still the old one', '301 https://www.example.com/n2/', redirect_to( '/a/' ) );
	same( 'off', array( 'saved', '404', 0 ), array( $t::change( 1, array( 'active' => false ) )['code'], redirect_to( '/a/' ), GuardNgin_Redirects::state()['n'] ) );
	$GLOBALS['site']['pages']['/a/'] = 200;
	same( 'not on again when there is a page now', 'exists', $t::change( 1, array( 'active' => true ) )['code'] );
	unset( $GLOBALS['site']['pages']['/a/'] );
	same( 'on', array( 'saved', '301 https://www.example.com/n2/' ), array( $t::change( 1, array( 'active' => true ) )['code'], redirect_to( '/a/' ) ) );
	same( 'the note stays', 'first', $l::get( 1 )->note );
	same( 'delete', array( 1, 0, '404', 'missing' ), array( $l::remove( array( 1 ) ), $l::remove( array( 1 ) ), redirect_to( '/a/' ), $t::change( 1, array( 'new' => '/n1/' ) )['code'] ) );
	same( 'what a person made is not refused', false, get_option( $l::REFUSED ) );
	redirect_add( '/a/', '/n1/', array( 'made' => 'found' ) );
	$l::remove( array( $l::find()['rows'][0]->id ) );
	same( 'what GuardNgin made is', array( GuardNgin_Redirects::key( '/a' ) ), get_option( $l::REFUSED ) );
	foreach ( array( '100%', "a'b", '/n1', 'x_y' ) as $text ) {
		same( "search $text", 0, $l::find( array( 'search' => $text ) )['total'] );
	}
	redirect_add( '/über/', '/n1/' );
	same( 'search', array( 1, 1, 1 ), array( $l::find( array( 'search' => 'über' ) )['total'], $l::find( array( 'search' => 'https://www.example.com/n1/' ) )['total'], $l::find( array( 'only' => 'on', 'search' => 'ber' ) )['total'] ) );
} );

group( 'redirect: what a person does stands in History', static function () {
	redirect_new( array( '/n1/' => 200, '/n2/' => 200 ) );
	$T = 'GuardNgin_Redirect_Test';
	$E = 'GuardNgin_Events';
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'manage_options' ) );
	$new = static function () use ( $E ) {
		static $at = 0;
		$all = array_slice( get_option( $E::OPTION, array() ), $at );
		$at += count( $all );
		return array_map( static function ( $e ) use ( $E ) {
			return array( $e['type'], $e['id'], $e['title'], $E::more( $e ) );
		}, $all );
	};
	$GLOBALS['options'][ $E::OPTION ] = array();
	foreach ( array( 'a', 'b', 'c' ) as $n ) {
		redirect_add( "/$n/", '/n1/' );
	}
	$new();
	$T::change( 1, array( 'new' => '/n2/' ) );
	same( 'history: changed, with the addresses of before', array( array( 'guard', 'redirect-changed', 'A redirect was changed', '/a/ > /n2/, before: /a/ > /n1/' ) ), $new() );
	$T::change( 1, array( 'new' => '/nowhere/' ) );
	$T::change( 1, array( 'note' => 'Only a note' ) );
	same( 'history: nothing for one that was not saved, and nothing for a note', array(), $new() );
	$T::change( 1, array( 'active' => false ) );
	$T::change( 1, array( 'active' => false ) );
	$T::change( 1, array( 'active' => true ) );
	same( 'history: off once, and on', array( array( 'guard', 'redirect-off', 'A redirect was switched off', '/a/ > /n2/' ), array( 'guard', 'redirect-on', 'A redirect was switched on', '/a/ > /n2/' ) ), $new() );
	same( 'history: deleted', array( 1, 0, array( array( 'guard', 'redirect-gone', 'A redirect was deleted', '/a/ > /n2/' ) ) ), array( $T::remove( array( 1 ) ), $T::remove( array( 1 ) ), $new() ) );
	same( 'history: many are one line', array( 2, array( array( 'guard', 'redirect-gone', 'Redirects were deleted: 2', '/b/ > /n1/, /c/ > /n1/' ) ) ), array( $T::remove( array( 2, 3, 99 ) ), $new() ) );
	for ( $i = 1; $i < 11; $i++ ) {
		redirect_add( "/m$i/", '/n1/' );
	}
	$new();
	$T::remove( array_column( GuardNgin_Redirect_List::find()['rows'], 'id' ) );
	same( 'history: very many are not a long line', array( 'Redirects were deleted: 10', 1 ), array( ( $all = $new() )[0][2], preg_match( '~^(?:/m\d+/ > /n1/, ){8}and 2 more$~', $all[0][3] ) ) );
	$e = get_option( $E::OPTION );
	same( 'history: who did it', 'user1', end( $e )['user'] );
	// The same way for the page and for the command interface, so neither forgets it.
	foreach ( array( 'admin/class-guardngin-redirect-page.php', 'includes/class-guardngin-redirect-rest.php' ) as $f ) {
		same( "history: $f", array( 0, true ), array( substr_count( file_get_contents( GUARDNGIN_DIR . $f ), 'Redirect_List::remove(' ), 0 < substr_count( file_get_contents( GUARDNGIN_DIR . $f ), 'GuardNgin_Redirect_Test::remove(' ) ) );
	}
	same( 'history: deleting asks first, in our own pop-up', 1, preg_match( "~guardnginPop\.\w+\([^;]*Delete this redirect~s", file_get_contents( GUARDNGIN_DIR . 'assets/redirects.js' ) ) );
} );

group( 'redirect: PHP is killed in the middle', static function () {
	redirect_new( array( '/n1/' => 200 ) );
	$db       = $GLOBALS['wpdb'];
	$db->kill = "SELECT COUNT(*) n, SUM(kind = 'regex')";
	try {
		redirect_add( '/a/', '/n1/' );
	} catch ( Exception $e ) {
		same( 'killed', 'killed', $e->getMessage() );
	}
	$is = GuardNgin_Redirects::state();
	same( 'the row is there, and every request asks for it', array( 1, 0, true ), array( (int) $db->get_var( 'SELECT COUNT(*) FROM wp_guardngin_redirects' ), $is['n'], $is['rough'] > 0 ) );
	GuardNgin_Redirect_List::ready();
	$is = GuardNgin_Redirects::state();
	same( 'a later request counts again', array( 1, 0 ), array( $is['n'], $is['rough'] ) );
} );

group( 'redirect: somebody changes an address', static function () {
	redirect_new( array( '/' => 200 ) );
	$l    = 'GuardNgin_Redirect_List';
	$s    = 'GuardNgin_Redirect_Slugs';
	$u    = 'https://www.example.com';
	$all  = static function () {
		$out = array();
		foreach ( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_guardngin_redirects WHERE active = 1 ORDER BY id' ) as $row ) {
			$out[] = $row->kind . ' ' . $row->old . ' ' . $row->new;
		}
		return $out;
	};
	$s::moved( "$u/a/", "$u/b/" );
	same( 'a page', array( 'one /a/ /b/' ), $all() );
	$s::moved( "$u/b/", "$u/c/" );
	same( 'once more: no chain', array( 'one /a/ /c/', 'one /b/ /c/' ), $all() );
	$s::moved( "$u/c/", "$u/a/" );
	same( 'back again: its redirect goes', array( 'one /b/ /a/', 'one /c/ /a/' ), $all() );
	$GLOBALS['links'][7] = "$u/c/";
	$s::moved( "$u/c/", "$u/d/" );
	same( 'another page has the old address', array( 'one /b/ /a/', 'one /c/ /a/' ), $all() );
	redirect_new();
	$s::moved( "$u/team/", "$u/people/", true );
	same( 'with pages below it', array( 'one /team/ /people/', 'rest /team/ /people/' ), $all() );
	same( 'a child', '301 https://www.example.com/people/lee/', redirect_to( '/team/lee/' ) );
	$s::moved( "$u/people/lee/", "$u/people/kim/" );
	same( 'the child moves later', array( '301 https://www.example.com/people/kim/', '301 https://www.example.com/people/kim/', '301 https://www.example.com/people/ann/' ), array( redirect_to( '/team/lee/' ), redirect_to( '/people/lee/' ), redirect_to( '/team/ann/' ) ) );
	$s::moved( "$u/people/", "$u/crew/", true );
	same( 'the branch moves once more', array( '301 https://www.example.com/crew/', '301 https://www.example.com/crew/ann/', '301 https://www.example.com/crew/ann/' ), array( redirect_to( '/team/' ), redirect_to( '/team/ann/' ), redirect_to( '/people/ann/' ) ) );
	redirect_new( array( '/x/' => 200 ) );
	redirect_add( '/shop/', '/x/', array( 'note' => 'by hand' ) );
	$s::moved( "$u/y/", "$u/shop/" );
	same( 'one of a person is only switched off', array( 'one /y/ /shop/' ), $all() );
	same( 'and says why', 'Switched off: a page has this address now', $l::get( 1 )->note );
	$s::moved( "$u/?p=1", "$u/z/" );
	$s::moved( 'https://other.test/a/', "$u/z/" );
	same( 'no address of its own', array( 'one /y/ /shop/' ), $all() );
	// Right after an update of GuardNgin, before anybody opened wp-admin.
	redirect_new( array( '/' => 200, '/new-one/' => 200 ) );
	$GLOBALS['wpdb']->query( 'DROP TABLE wp_guardngin_redirects' );
	delete_option( GuardNgin_Redirects::OPTION );
	GuardNgin_Redirect_Slugs::moved( 'https://www.example.com/old-one/', 'https://www.example.com/new-one/' );
	same( 'the table is made then', '301 https://www.example.com/new-one/', redirect_to( '/old-one/' ) );
} );

group( 'redirect: addresses that are not found', static function () {
	redirect_new( array( '/' => 200, '/product-category/leather-sofa/' => 200 ) );
	$c  = 'GuardNgin_Redirect_Care';
	$g  = 'GuardNgin_Redirects';
	$db = $GLOBALS['wpdb'];
	foreach ( array(
		'/project_category/leather-sofa/' => true, '/über-uns' => true, '/shop/new-sofa/' => true, '/wp-content/uploads/2024/a.jpg' => true,
		'/' => false, '/wp-login.php' => false, '/.env' => false, '/x/.git/config' => false, '/wp-content/plugins/x/readme.txt' => false, '/a.php' => false, '/me@example.com/' => false,
		'/reset/0123456789abcdef0123456789abcdef/' => false, '/feed/' => false, '/a<script>' => false, '/backup/' => true, '/tel:123' => false, '/caf%E9' => false, '/apple-touch-icon.png' => false,
	) as $url => $want ) {
		same( "counts $url", $want, $g::counts( $url ) );
	}
	// A long word of mixed letters and numbers can open an account or an order. A name that a person gives to a page never looks like that.
	foreach ( array(
		'/reset/AbCdEf123456GhIjKl' => false, '/reset/AbCdEf123456GhIjKl/' => false, '/confirm/k3j9x0q2m4n7p1z8/' => false, '/key/dGVzdHRva2VuZm9ydGVzdA/' => false, '/order/wc_order_aB3dE5fG7hJ9k/' => false,
		'/u/0f8fad5b-d9cb-469f-a165-70867728950e/' => false, '/t/eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIx.c2ln/' => false, '/d/Ab3-xY9_kLm2-Qr7Zt5/' => false, '/x/AbCdEf123456GhIjKl-view/more/' => false,
		'/donaudampfschifffahrtsgesellschaft/' => true, '/covid-19-update-2021/' => true, '/2024/05/12/our-10-best-sofas-of-2024/' => true, '/wp-content/uploads/2024/05/IMG_20240512_103055-1024x768.jpg' => true, '/product/iphone-15-pro-max-256gb/' => true,
		'/About-Us/Our-Company-History/' => true, '/iso-9001-2015-certificate/' => true, '/关于我们/公司历史/' => true, '/A4-Paper-80gsm-500-Sheets/' => true, '/product/b2b-3m-n95-mask-10pcs/' => true,
	) as $url => $want ) {
		same( "secret $url", $want, $g::counts( $url ) );
	}
	$c::count( '/project_category/leather-sofa/' );
	$c::count( '/Project_Category/leather-sofa' );
	$row = $c::missed()[0];
	same( 'counted together', array( 2, 1 ), array( $row->n, $row->days ) );
	same( 'nothing about the visitor in the table', array( 'k', 'day', 'old', 'visits', 'outside' ), array_keys( (array) $db->get_row( 'SELECT * FROM wp_guardngin_missed' ) ) );
	$db->query( "INSERT INTO wp_terms VALUES (5, 'leather-sofa'), (6, 'both'), (8, 'empty')" );
	$db->query( "INSERT INTO wp_term_taxonomy VALUES (5, 'product_cat', 3), (6, 'product_cat', 1), (8, 'product_cat', 0)" );
	$db->query( "INSERT INTO wp_posts (ID, post_name, post_status, post_type) VALUES (1, 'both', 'publish', 'page'), (2, 'contact', 'publish', 'page'), (3, 'secret', 'draft', 'page'), (4, '2024', 'publish', 'page')" );
	$GLOBALS['term_links'] = array( 5 => 'https://www.example.com/product-category/leather-sofa/', 6 => 'https://www.example.com/product-category/both/', 8 => 'https://www.example.com/product-category/empty/' );
	$GLOBALS['links']      = array( 1 => 'https://www.example.com/both/', 2 => 'https://www.example.com/contact/', 3 => 'https://www.example.com/secret/', 4 => 'https://www.example.com/2024/' );
	same( 'one with the same last part', array( 'sure' => true, 'list' => array( '/product-category/leather-sofa/' ) ), $c::match( '/project_category/leather-sofa/' ) );
	same( 'two of them', array( false, 2 ), array( $c::match( '/x/both/' )['sure'], count( $c::match( '/x/both/' )['list'] ) ) );
	same( 'contact-us is not contact', array(), $c::match( '/contact-us/' )['list'] );
	same( 'not a draft, an empty category, a number', array(), array_merge( $c::match( '/x/secret/' )['list'], $c::match( '/x/empty/' )['list'], $c::match( '/x/2024/' )['list'] ) );
	same( 'page 2 and .html are only a suggestion', array( false, false, 1, 1 ), array( $c::match( '/x/contact/page/2/' )['sure'], $c::match( '/contact.html' )['sure'], count( $c::match( '/x/contact/page/2/' )['list'] ), count( $c::match( '/contact.html' )['list'] ) ) );
	same( 'one day is not enough', array(), $c::wanted() );
	$db->query( "INSERT INTO wp_guardngin_missed VALUES ('" . $row->k . "', '" . gmdate( 'Y-m-d', time() - 86400 ) . "', '/project_category/leather-sofa/', 1, 0)" );
	same( 'two days, but nothing says that this address was ever here', array(), $c::wanted() );
	// The plugin with this kind of category is gone, its categories are still in the database.
	$db->query( "INSERT INTO wp_terms VALUES (15, 'leather-sofa')" );
	$db->query( "INSERT INTO wp_term_taxonomy VALUES (15, 'gone_category', 3)" );
	$old = array( '/project_category/leather-sofa/', '/gone_category/leather-sofa/', '/gone-category/leather-sofa/', '/gone_category/x/leather-sofa/', '/x/leather-sofa/' );
	same( 'a category of before', array( false, true, true, false, false ), array_map( static function ( $url ) use ( $c ) {
		return $c::once( $url )['is'];
	}, $old ) );
	$db->query( "UPDATE wp_guardngin_missed SET outside = 1 WHERE day = '" . gmdate( 'Y-m-d' ) . "'" );
	same( 'somebody came from another website: that can be a lie', array(), $c::wanted() );
	$db->query( "UPDATE wp_posts SET post_title = 'Contact', post_content = '<a href=\"/project_category/leather-sofa/\">Sofas</a>' WHERE ID = 2" );
	same( 'a page here has a link to it', array( '/project_category/leather-sofa/' => '/product-category/leather-sofa/' ), $c::wanted() );
	$r = $c::make();
	same( 'made', array( true, '302 https://www.example.com/product-category/leather-sofa/' ), array( $r['ok'], redirect_to( '/project_category/leather-sofa/' ) ) );
	same( 'out of the list', array(), $c::missed() );
	$r = $c::undo( array( 'fix' => 'redirect-found' ) + $r );
	same( 'undo', array( true, '404', array() ), array( $r['ok'], redirect_to( '/project_category/leather-sofa/' ), $c::wanted() ) );
	// The list does not grow for ever.
	$db->query( 'DELETE FROM wp_guardngin_missed' );
	for ( $i = 0; $i < 1011; $i++ ) {
		$c::$now = 6 * $i; // Ten in a minute, lane 155.
		$c::count( "/robot-$i/" );
		$i || $c::count( '/robot-0/' );
	}
	same( 'at most 1,000, and the one with more visits stays', array( '1000', '2' ), array( $db->get_var( 'SELECT COUNT(DISTINCT k) FROM wp_guardngin_missed' ), $db->get_var( "SELECT visits FROM wp_guardngin_missed WHERE old = '/robot-0/'" ) ) );
	$db->query( "UPDATE wp_guardngin_missed SET day = '2020-01-01' WHERE old <> '/robot-0/'" );
	$c::$now += 60;
	$c::count( '/robot-new/' );
	$c::$now = null;
	same( '30 days', '2', $db->get_var( 'SELECT COUNT(*) FROM wp_guardngin_missed' ) );
	// A picture under another name.
	$was                = isset( $GLOBALS['uploads'] ) ? $GLOBALS['uploads'] : null;
	$GLOBALS['uploads'] = ABSPATH . 'redirect-uploads';
	$dir = $GLOBALS['uploads'] . '/2024/05';
	is_dir( $dir ) || mkdir( $dir, 0755, true );
	foreach ( array( 'sofa-scaled.jpg', 'sofa-300x200.jpg', 'sofa-red.jpg', 'chair-1.webp' ) as $name ) {
		touch( "$dir/$name" );
	}
	$p = static function ( $name ) use ( $c ) {
		return $c::picture( "/wp-content/uploads/2024/05/$name" );
	};
	same( 'pictures', array( '/wp-content/uploads/2024/05/sofa-scaled.jpg', '/wp-content/uploads/2024/05/sofa-scaled.jpg', '/wp-content/uploads/2024/05/chair-1.webp', '', null ), array( $p( 'sofa.jpg' ), $p( 'sofa-1024x683.jpg' ), $p( 'chair.png' ), $p( 'table.jpg' ), $p( 'x.pdf' ) ) );
	same( 'never by itself', false, $c::match( '/wp-content/uploads/2024/05/sofa.jpg' )['sure'] );
	same( 'not out of the folder', '', $p( '../../../sofa.jpg' ) );
	wipe( $GLOBALS['uploads'] );
	$GLOBALS['uploads'] = $was;
	$db->query( "INSERT INTO wp_posts (ID, post_name, post_title, post_content, post_status, post_type) VALUES (9, 'x', 'Team', 'a <a href=\"https://www.example.com/old-price/\">b</a> /old-price-list', 'publish', 'page')" );
	// What a visitor sent with a form is kept as a published post by some plugins. Its words are no page of this website.
	$db->query( "INSERT INTO wp_posts (ID, post_name, post_title, post_content, post_status, post_type) VALUES (10, 'm', 'Hello', 'x /qa/team/ x', 'publish', 'flamingo_inbound'), (11, 'f', '', '<a href=\"/imprint-old/\">b</a>', 'publish', 'et_footer_layout')" );
	same( 'linked: a message of a visitor is no page, a part of the design is one', array( '', 'a page without a title' ), array( $c::linked( '/qa/team/' ), $c::linked( '/imprint-old/' ) ) );
	same( 'linked', array( 'the page "Team"', '', '' ), array( $c::linked( '/old-price/' ), $c::linked( '/old/' ), $c::linked( '/price/' ) ) );
} );

group( 'redirect: did this address exist once?', static function () {
	redirect_new( array( '/' => 200 ) );
	$c  = 'GuardNgin_Redirect_Care';
	$db = $GLOBALS['wpdb'];
	$db->query( "INSERT INTO wp_posts (ID, post_name, post_status, post_type) VALUES (1, 'cleaning__trashed', 'trash', 'page'), (2, 'cleaning', 'publish', 'page'), (3, 'summer-2024', 'publish', 'page'), (4, 'draft', 'draft', 'page'), (5, 'prices', 'private', 'gone_plan')" );
	$db->query( "INSERT INTO wp_postmeta VALUES (1, '_wp_desired_post_slug', 'cleaning'), (3, '_wp_old_slug', 'summer'), (4, '_wp_old_slug', 'once'), (9, '_wp_old_slug', 'nobody'), (6, '_wp_attached_file', '2024/05/sofa.jpg'), (7, '_wp_attached_file', '2024/05/bed-scaled.jpg')" );
	$u                = 'https://www.example.com';
	$GLOBALS['links'] = array( 1 => "$u/services__trashed/%postname%/", 2 => "$u/cleaning/", 3 => "$u/news/%postname%/", 4 => "$u/%postname%/" );
	$is               = static function ( $url ) use ( $c ) {
		$r = $c::once( $url );
		return ( $r['is'] ? 'yes' : 'no' ) . ( '' === $r['to'] ? '' : ' ' . $r['to'] );
	};
	same( 'a page in the trash, only at its own address', array( 'yes', 'yes', 'no', 'no' ), array_map( $is, array( '/services/cleaning/', '/Services/cleaning', '/cleaning/', '/1991/03/cleaning/' ) ) );
	same( 'and it leads to the page with the same name', array( true, array( '/cleaning/' ) ), array_values( $c::match( '/services/cleaning/' ) ) );
	$GLOBALS['links'][3] = "$u/news/%postname%/";
	same( 'an address of before, and who had it', array( 'yes', 'no', 'no', 'no' ), array_map( static function ( $url ) use ( $is ) {
		return strtok( $is( $url ), ' ' );
	}, array( '/news/summer/', '/2024/summer/', '/once/', '/nobody/' ) ) );
	same( 'a kind of post that no plugin knows any more', array( 'yes', 'no' ), array_map( $is, array( '/gone-plan/prices/', '/plan/prices/' ) ) );
	same( 'a file of the media library', array( 'yes', 'yes', 'yes', 'no' ), array_map( $is, array( '/wp-content/uploads/2024/05/sofa.jpg', '/wp-content/uploads/2024/05/sofa-300x200.jpg', '/wp-content/uploads/2024/05/bed.jpg', '/wp-content/uploads/2024/05/chair.jpg' ) ) );
	redirect_new( array( '/' => 200 ), 'https://www.example.com/shop' );
	$GLOBALS['wpdb']->query( "INSERT INTO wp_posts (ID, post_name, post_status, post_type) VALUES (5, 'prices', 'publish', 'gone_plan')" );
	same( 'in a subfolder', array( 'yes', 'no' ), array_map( $is, array( '/shop/gone_plan/prices/', '/gone_plan/prices/' ) ) );
} );

group( 'redirect: somebody invents addresses', static function () {
	$c     = 'GuardNgin_Redirect_Care';
	$g     = 'GuardNgin_Redirects';
	$names = array();
	$begin = static function () use ( &$names ) {
		$names = array();
		$pages = array( '/' => 200 );
		for ( $i = 1; $i <= 40; $i++ ) {
			$names[]            = "page-no-$i";
			$pages[ "/page-no-$i/" ] = 200;
		}
		redirect_new( $pages );
		foreach ( $names as $i => $name ) {
			$GLOBALS['wpdb']->query( "INSERT INTO wp_posts (ID, post_name, post_status, post_type, post_content) VALUES (" . ( $i + 1 ) . ", '$name', 'publish', 'page', '')" );
			$GLOBALS['links'][ $i + 1 ] = "https://www.example.com/$name/";
		}
	};
	$ask   = static function ( $url, $outside, $days = array( 0, 1 ), $n = 2 ) use ( $g ) {
		foreach ( $days as $day ) {
			$GLOBALS['wpdb']->insert( 'wp_guardngin_missed', array( 'k' => $g::key( rtrim( $url, '/' ) ), 'day' => gmdate( 'Y-m-d', time() - $day * 86400 ), 'old' => $url, 'visits' => $n, 'outside' => (int) $outside ) );
		}
	};
	$made  = static function () {
		return (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_guardngin_redirects WHERE made = 'found'" );
	};
	$night = static function () use ( $c ) {
		GuardNgin_Redirect_Test::fresh();
		return array_column( redirect_missed(), null, 'id' );
	};
	$begin();
	for ( $i = 0; $i < 80; $i++ ) {
		$ask( '/' . ( 1990 + intdiv( $i, 12 ) ) . sprintf( '/%02d/', $i % 12 + 1 ) . ( $i % 2 ? 'page-no-1/' : 'page-no-2/' ), false );
	}
	$r = $night();
	same( 'invented: no redirect, and nothing to do', array( 0, array( 'ok' ) ), array( $made(), array_column( $r, 'status' ) ) );
	// The same, and every request names another website as the one before. Anybody can write that.
	$GLOBALS['wpdb']->query( 'UPDATE wp_guardngin_missed SET outside = 1' );
	$r = $night();
	same( 'from another website: still nothing', array( 0, array( 'ok' ) ), array( $made(), array_column( $r, 'status' ) ) );
	// Asked for often, and on many days: a person in our team looks. GuardNgin makes nothing.
	$GLOBALS['wpdb']->query( 'DELETE FROM wp_guardngin_missed' );
	for ( $i = 0; $i < 12; $i++ ) {
		$ask( sprintf( '/1991/%02d/page-no-1/', $i + 1 ), true, array( 0, 1, 2 ), 4 );
	}
	$r = $night();
	same( 'the same, and often', array( 0, array( 'redirect-suggest' ), 'Addresses for which GuardNgin has a suggestion: 12', 'team' ), array( $made(), array_keys( $r ), $r['redirect-suggest']['title'], GuardNgin_Tools::who( $r['redirect-suggest'] ) ) );
	$begin();
	foreach ( $names as $i => $name ) {
		$ask( "/some-folder/$name/", true );
	}
	$night();
	same( 'one folder, many names', 0, $made() );
	$begin();
	// Nor when nothing is alike: every address another folder and another page. Who asks can write any website as the one before.
	$free = array( '/qa/about-us/' => '/about-us/', '/qb/services/' => '/services/', '/qc/pricing/' => '/pricing/', '/qd/contact/' => '/contact/', '/qe/sample-page/' => '/sample-page/' );
	redirect_new( array( '/' => 200 ) + array_fill_keys( array_values( $free ), 200 ) );
	$id = 0;
	foreach ( $free as $url => $to ) {
		$GLOBALS['wpdb']->query( 'INSERT INTO wp_posts (ID, post_name, post_status, post_type, post_content) VALUES (' . ( ++$id ) . ", '" . trim( $to, '/' ) . "', 'publish', 'page', '')" );
		$GLOBALS['links'][ $id ] = "https://www.example.com$to";
		$ask( $url, true );
	}
	$r = $night();
	same( 'never here, and everybody came from another website: no redirect', 0, $made() );
	same( 'nobody is asked to do something', array( 0, array( 'ok' ) ), array( count( GuardNgin_Fixes::log() ), array_column( $r, 'status' ) ) );
	same( 'a person can take the page with the same name', array( array( '/contact/' ), true ), array( $c::match( '/qd/contact/' )['list'], in_array( '/qd/contact/', array_column( $c::missed(), 'old' ), true ) ) );
	// What the database knows is no invention, and it may look alike.
	$begin();
	foreach ( array_slice( $names, 0, 30 ) as $i => $name ) {
		$GLOBALS['wpdb']->query( "INSERT INTO wp_terms VALUES (" . ( 100 + $i ) . ", '$name')" );
		$GLOBALS['wpdb']->query( "INSERT INTO wp_term_taxonomy VALUES (" . ( 100 + $i ) . ", 'gone_kind', 1)" );
		$ask( "/gone_kind/$name/", false );
	}
	$night();
	same( 'at most so many in one night', $c::MAKE, $made() );
	$r = $night();
	same( 'the rest in the next one', array( 30, false ), array( $made(), isset( $r['redirect-suggest'] ) ) );
	// The end.
	$GLOBALS['wpdb']->query( "DELETE FROM wp_guardngin_redirects WHERE id > 10" );
	for ( $i = 0; $i < $c::MOST - 12; $i++ ) {
		$GLOBALS['wpdb']->query( "INSERT INTO wp_guardngin_redirects (k, t, old, new, made, created) VALUES ('x$i', '', '/x$i/', '/page-no-1/', 'found', '2026-01-01 00:00:00')" );
	}
	$GLOBALS['wpdb']->query( 'UPDATE wp_guardngin_missed SET visits = 5' );
	$GLOBALS['wpdb']->query( "INSERT INTO wp_guardngin_missed SELECT k, '" . gmdate( 'Y-m-d', time() - 5 * 86400 ) . "', old, 5, outside FROM wp_guardngin_missed WHERE day = '" . gmdate( 'Y-m-d' ) . "'" );
	$night();
	same( 'never more than this in total', $c::MOST, $made() );
	$r = $night();
	same( 'then a person has the last word', array( $c::MOST, 'ask', true ), array( $made(), $r['redirect-suggest']['status'], false !== strpos( $r['redirect-suggest']['detail'], (string) $c::MOST ) ) );
	$GLOBALS['wpdb']->refuse = "made = 'found'";
	same( 'nobody knows how many: none', array(), $c::wanted() );
	$r = $night();
	same( 'and nobody says that there are so many', false, strpos( isset( $r['redirect-suggest'] ) ? $r['redirect-suggest']['detail'] : '', (string) $c::MOST ) );
	$GLOBALS['wpdb']->refuse = '';
	// A link on an own page is a proof too.
	$begin();
	$ask( '/any/where/page-no-7/', false );
	$GLOBALS['wpdb']->query( "UPDATE wp_posts SET post_title = 'Team', post_content = '<a href=\"/any/where/page-no-7/\">x</a>' WHERE ID = 3" );
	same( 'an own page has the link', array( '/any/where/page-no-7/' => '/page-no-7/' ), $c::wanted() );
} );

// lane 155
group( 'redirect: the yes for another website', static function () {
	redirect_new( array( '/' => 200, '/new/' => 200 ) );
	$g    = 'GuardNgin_Redirects';
	$l    = 'GuardNgin_Redirect_List';
	$db   = $GLOBALS['wpdb'];
	$is   = array( $g, 'is_confirmed' );
	$okay = static function ( $id, $text = null ) use ( $db ) {
		null === $text || $db->update( 'wp_guardngin_redirects', array( 'okay' => $text ), array( 'id' => $id ) );
		return $db->get_var( "SELECT okay FROM wp_guardngin_redirects WHERE id = $id" );
	};
	redirect_add( '/a/', 'https://other.test/', array(), array( 'other' ) );
	redirect_add( '/b/', 'https://other.test/b/', array(), array( 'other' ) );
	update_option( GuardNgin_Schedule::VERSION, '1.5.5' );
	$row = $l::get( 1 );
	same( 'yes: it has a secret in it', array( true, false, 12 ), array( $is( $row ), $g::seal_before( $row ) === $row->okay, strlen( $row->okay ) ) );
	$row->okay = $g::seal_before( $row );
	same( 'yes: somebody who writes the old one into the database gets nothing', false, $is( $row ) );
	$row->okay = '';
	same( 'yes: nobody said it', false, $is( $row ) );
	// A website that comes from 1.5.4.
	update_option( GuardNgin_Schedule::VERSION, '1.5.4' );
	$old = $g::seal_before( $l::get( 1 ) );
	$okay( 1, $old );
	$okay( 2, 'wrong' );
	same( 'yes: no redirect stops right after the update', array( true, false ), array( $is( $l::get( 1 ) ), $is( $l::get( 2 ) ) ) );
	$l::seal_again();
	update_option( GuardNgin_Schedule::VERSION, '1.5.5' );
	same( 'yes: it got the new one, and a wrong one did not', array( true, $g::seal( $l::get( 1 ) ), 'wrong' ), array( $is( $l::get( 1 ) ), $okay( 1 ), $okay( 2 ) ) );
	// Undo of a line of History from before the update.
	$was  = array( 'new' => 'https://other.test/', 'code' => 301, 'active' => 1, 'okay' => $old, 'note' => (string) $l::get( 1 )->note );
	$line = array( 'fix' => 'redirect-tidy', 'old' => array( 1 => $was + array( 'strict' => 3 ) ), 'new' => array( 'ids' => array( 1 ), 'is' => array( 1 => $was + array( 'strict' => 0 ) ) ) );
	same( 'yes: Undo of a line from before', array( '1 redirect is as before.', 3, true ), array( GuardNgin_Redirect_Care::undo( $line )['message'], (int) $l::get( 1 )->strict, $is( $l::get( 1 ) ) ) );
} );

group( 'redirect: the website got new security keys', static function () {
	redirect_new( array( '/' => 200, '/new/' => 200 ) );
	$c    = 'GuardNgin_Redirect_Care';
	$g    = 'GuardNgin_Redirects';
	$l    = 'GuardNgin_Redirect_List';
	$F    = 'GuardNgin_Fixes';
	$db   = $GLOBALS['wpdb'];
	$salt = isset( $GLOBALS['salt'] ) ? $GLOBALS['salt'] : null;
	update_option( GuardNgin_Schedule::VERSION, '1.5.5' );
	// New security keys. Another part of the tests can have written one into "wp-config.php" already: then the others are added there.
	$keys = static function () {
		foreach ( defined( 'AUTH_KEY' ) ? array( 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT' ) : array() as $name ) {
			if ( ! defined( $name ) ) {
				define( $name, 'only for the tests, ' . $name );
				return;
			}
		}
		$GLOBALS['salt'] = ( isset( $GLOBALS['salt'] ) ? $GLOBALS['salt'] : '' ) . 'new';
	};
	// What the first request in wp-admin does, see GuardNgin_Redirects::init().
	$request = static function () use ( $c, $g ) {
		$g::state()['keys'] === $g::keys_mark() || $c::new_keys();
	};
	$points  = static function () {
		$all = GuardNgin_Runner::results();
		return array_intersect_key( array_column( isset( $all['content'] ) ? $all['content']['items'] : array(), 'title', 'id' ), array( 'redirect-keys' => 1, 'redirect-other' => 1 ) );
	};
	$events  = static function () {
		$out = array();
		foreach ( GuardNgin_Events::all() as $e ) {
			0 === strpos( $e['id'], 'redirect-keys' ) && $out[] = $e['status'];
		}
		return $out;
	};
	$start   = static function () use ( $request ) {
		update_option( 'guardngin_results', array( 'content' => array( 'time' => time(), 'seconds' => 1, 'items' => array() ) ) );
		update_option( GuardNgin_Fixes::LOG, array() );
		$request();
	};
	redirect_add( '/a/', 'https://other.test/', array(), array( 'other' ) );
	redirect_add( '/b/', 'https://other.test/b/', array(), array( 'other' ) );
	redirect_add( '/c/', '/new/' );
	$start();
	same( 'keys: the first look only remembers them', array( array(), array(), '301 https://other.test/' ), array( $points(), $events(), redirect_to( '/a/' ) ) );
	$keys();
	same( 'keys: after new ones nobody is sent to the other website', array( '404', '301 https://www.example.com/new/' ), array( redirect_to( '/a/' ), redirect_to( '/c/' ) ) );
	$request();
	same( 'keys: the next request says it, without a check', array( array( 'redirect-keys' => 'Redirects to another website that have to be confirmed again: 2' ), array( 'todo' ) ), array( $points(), $events() ) );
	$i = array_column( GuardNgin_Runner::results()['content']['items'], null, 'id' )['redirect-keys'];
	same( 'keys: with both addresses and the button, and no alarm', array( 1, 'redirect-okay', false, false, 'you' ), array( preg_match( '~/b/ to other\.test/b/|/b/ to https://other\.test/b/~', $i['detail'] ), $i['fix'], GuardNgin_Runner::urgent( $i ), GuardNgin_Runner::is_sign( $i ), GuardNgin_Tools::who( $i ) ) );
	$request();
	same( 'keys: said once', array( 'todo' ), $events() );
	same( 'keys: the next check says the same', array( 'redirect-keys' ), array_values( array_intersect( array_column( $c::items( 3, 0 ), 'id' ), array( 'redirect-keys', 'redirect-other' ) ) ) );
	// A stranger writes into the database in the meantime: into one of them, and a new one with a yes that looks like an old one.
	$db->query( "UPDATE wp_guardngin_redirects SET new = 'https://evil.test/' WHERE id = 2" );
	$db->query( "INSERT INTO wp_guardngin_redirects (k, t, old, new, okay, created) VALUES ('x', '', '/x/', 'https://evil.test/x', 'abcdefabcdef', '2026-01-01 00:00:00')" );
	$is = array_column( $c::items( 4, 0 ), 'title', 'id' );
	// And writes both into the list of those that had a yes. Without the security keys there is no fitting seal.
	$list = get_option( $c::KEYS );
	$rows = $db->get_results( 'SELECT id, old, new, okay FROM wp_guardngin_redirects WHERE new LIKE "https://evil.test/%"' );
	$evil = array();
	foreach ( $rows as $row ) {
		$evil[ (int) $row->id ] = substr( md5( $row->old . '|' . $row->new . '|' . $row->okay ), 0, 12 );
	}
	foreach ( array( $evil + $list['rows'], array( 'rows' => $evil + $list['rows'] ) + $list, array( 'rows' => $evil, 'seal' => array() ), 'x' ) as $n => $fake ) {
		update_option( $c::KEYS, $fake );
		same( "keys: a list that somebody else wrote counts as empty, $n", array( 'redirect-other' => 'Redirects to another website that nobody confirmed: 3' ), array_intersect_key( array_column( $c::items( 4, 0 ), 'title', 'id' ), array( 'redirect-keys' => 1, 'redirect-other' => 1 ) ) );
	}
	same( 'keys: two rows of a stranger', 2, count( $evil ) );
	update_option( $c::KEYS, $list );
	same( 'keys: these two are a sign of a break-in', array( 'Redirects to another website that have to be confirmed again: 1', 'Redirects to another website that nobody confirmed: 2' ), array( $is['redirect-keys'], $is['redirect-other'] ) );
	$r = $F::apply( 'redirect-okay' );
	same( 'keys: the button is for what stood in the point, and only for that', array( true, '1 redirect leads to another website again.', '301 https://other.test/', '404', '404' ), array( $r['ok'], $r['message'], redirect_to( '/a/' ), redirect_to( '/b/' ), redirect_to( '/x/' ) ) );
	same( 'keys: a second time there is nothing to do', false, $F::apply( 'redirect-okay' )['ok'] );
	$log = array_values( wp_list_filter( $F::log(), array( 'ok' => true, 'fix' => 'redirect-okay' ) ) );
	$F::undo( $log[0]['key'] );
	same( 'keys: undo', array( '404', 1 ), array( redirect_to( '/a/' ), count( wp_list_filter( $c::items( 4, 0 ), array( 'id' => 'redirect-keys' ) ) ) ) );
	// More than the point can show.
	$db->query( 'DELETE FROM wp_guardngin_redirects' );
	for ( $n = 1; $n <= $c::LISTED + 2; $n++ ) {
		redirect_add( "/m$n/", "https://other.test/m$n/", array(), array( 'other' ) );
	}
	$start();
	$keys();
	$request();
	same( 'keys: many', array( 'redirect-keys' => 'Redirects to another website that have to be confirmed again: 32' ), $points() );
	same( 'keys: the button takes what can be read', array( '30 redirects lead to another website again.', '2 redirects lead to another website again.' ), array( $F::apply( 'redirect-okay' )['message'], $F::apply( 'redirect-okay' )['message'] ) );
	// One without a yes was there before: then the new keys explain nothing.
	$db->query( "UPDATE wp_guardngin_redirects SET new = 'https://evil.test/' WHERE id = ( SELECT MIN( id ) FROM wp_guardngin_redirects )" );
	$start();
	GuardNgin_Runner::replace( 'content', $c::items( 32, 0 )[0], true );
	$keys();
	$request();
	same( 'keys: with a sign before, all of them stay a sign', array( 'redirect-other' => 'Redirects to another website that nobody confirmed: 32' ), $points() );
	$GLOBALS['salt'] = $salt;
} );

group( 'redirect: one visitor cannot fill the list of addresses', static function () {
	redirect_new( array( '/' => 200 ) );
	$c    = 'GuardNgin_Redirect_Care';
	$db   = $GLOBALS['wpdb'];
	$list = static function ( $which = "k < 'g'" ) use ( $db ) {
		return (int) $db->get_var( "SELECT COUNT(DISTINCT k) FROM wp_guardngin_missed WHERE $which" );
	};
	$db->query( 'DELETE FROM wp_guardngin_missed' );
	$db->insert( 'wp_guardngin_missed', array( 'k' => GuardNgin_Redirects::key( '/known' ), 'day' => gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), 'old' => '/known/', 'visits' => 4 ) );
	$c::$now = 600;
	for ( $i = 0; $i < 500; $i++ ) {
		$c::count( "/words-of-a-stranger-$i/" );
	}
	same( 'flood: ten in a minute', 1 + $c::IN_A_MINUTE, $list() );
	$c::count( '/words-of-a-stranger-3/' );
	same( 'flood: one that is in the list counts', '2', $db->get_var( "SELECT visits FROM wp_guardngin_missed WHERE old = '/words-of-a-stranger-3/'" ) );
	$c::count( '/known/' );
	same( 'flood: also one from another day', '5', $db->get_var( "SELECT SUM(visits) FROM wp_guardngin_missed WHERE old = '/known/'" ) );
	$c::count( '/robot/', false, 'robot' );
	same( 'flood: robots have their own number', 1, $list( "k > 'g'" ) );
	$db->asked = array();
	$c::count( '/one-more/' );
	$n = count( $db->asked );
	$c::count( '/words-of-a-stranger-4/' );
	same( 'flood: cheap for the database', array( 2, 1 ), array( $n, count( $db->asked ) - $n ) );
	$c::$now = 660;
	$c::count( '/one-more/' );
	same( 'flood: in the next minute there is place again', 2 + $c::IN_A_MINUTE, $list() );
	$c::$now = null;
} );

group( 'redirect: where a visitor came from', static function () {
	redirect_new( array( '/' => 200 ) );
	$g                  = 'GuardNgin_Redirects';
	$was                = $_SERVER;
	$GLOBALS['is_404']  = true;
	$see                = static function ( $from ) use ( $g ) {
		$GLOBALS['wpdb']->query( 'DELETE FROM wp_guardngin_missed' );
		$_SERVER = array( 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/old/thing/', 'HTTP_HOST' => 'www.example.com', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:140.0) Gecko/20100101 Firefox/140.0' ) + ( null === $from ? array() : array( 'HTTP_REFERER' => $from ) );
		$g::seen( '/old/thing/' );
		$row = $GLOBALS['wpdb']->get_row( 'SELECT * FROM wp_guardngin_missed' );
		return $row ? $row->outside : 'none';
	};
	same( 'another website, a search', array( '1', '1' ), array( $see( 'https://blog.other.test/list?user=jane' ), $see( 'https://www.google.com/' ) ) );
	same( 'nothing of it is kept', false, strpos( json_encode( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_guardngin_missed' ) ), 'google' ) );
	same( 'nobody, an own page, no address', array( '0', '0', '0', '0', '0' ), array( $see( null ), $see( 'https://www.example.com/x/' ), $see( 'http://example.com/' ), $see( 'x' ), $see( array( 'https://a.test/' ) ) ) );
	$see( 'https://www.example.com/Old/thing?x=1' );
	same( 'the address itself as the page before: a robot', 'r', $GLOBALS['wpdb']->get_row( 'SELECT * FROM wp_guardngin_missed' )->k[0] );
	$see( 'https://www.other.test/old/thing/' );
	same( 'the same path on another website: a visitor', array( '1', false ), ( static function ( $row ) {
		return array( $row->outside, 'r' === $row->k[0] );
	} )( $GLOBALS['wpdb']->get_row( 'SELECT * FROM wp_guardngin_missed' ) ) );
	$see( 'https://blog.other.test/' );
	$_SERVER['HTTP_REFERER'] = '';
	$g::seen( '/old/thing/' );
	same( 'one of two is enough', array( '1', '2' ), array( $GLOBALS['wpdb']->get_var( 'SELECT outside FROM wp_guardngin_missed' ), $GLOBALS['wpdb']->get_var( 'SELECT visits FROM wp_guardngin_missed' ) ) );
	$GLOBALS['is_404'] = false;
	$_SERVER           = $was;
} );

group( 'redirect: who counts as a visitor', static function () {
	$is = static function ( $agent ) {
		return GuardNgin_Redirects::who( $agent );
	};
	$people = array(
		'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15',
		'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:140.0) Gecko/20100101 Firefox/140.0',
		'Mozilla/5.0 (Linux; Android 15; CUBOT X90) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36',
		'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 350.0',
	);
	same( 'people', array( '', '', '', '' ), array_map( $is, $people ) );
	$robots = array(
		'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
		'Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)',
		'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
		'curl/8.7.1',
		'python-requests/2.32.3 with something',
		'WordPress/7.2; https://www.example.com',
		'',
		array( 'x' ),
	);
	same( 'robots and programs', array( 'robot', 'robot', 'robot', 'program', 'program', 'robot', 'program', 'program' ), array_map( $is, $robots ) );
} );

/** Does the clean-up see Redirection as gone, with its folder or after somebody deleted it? */
function redirect_gone( $deleted ) {
	$dir = WP_PLUGIN_DIR . '/redirection';
	$deleted && rename( $dir, WP_CONTENT_DIR . '/away' );
	$is = GuardNgin_Clean_Proof::gone( 'redirection' );
	$deleted && rename( WP_CONTENT_DIR . '/away', $dir );
	return $is;
}

/** The step of the check, in as many requests as it needs. */
function redirect_missed() {
	$job = new GuardNgin_Job();
	do {
		GuardNgin_Job::clock();
		$r = GuardNgin_Runner::step( 'content', 'not_found', $job );
	} while ( null === $r );
	return $r;
}

/** The step of the check about the list itself. */
function redirect_look() {
	GuardNgin_Redirect_Test::fresh();
	$job = new GuardNgin_Job();
	do {
		GuardNgin_Job::clock();
		$r = GuardNgin_Runner::step( 'content', 'redirects', $job );
	} while ( null === $r );
	return $r;
}

group( 'redirect: the points about addresses that are not found', static function () {
	redirect_new( array( '/' => 200, '/company/about/' => 200 ) );
	$c   = 'GuardNgin_Redirect_Care';
	$db  = $GLOBALS['wpdb'];
	// lane missing: so many visits in all, on three days, the last one so many days ago. With less than 10 on one day only.
	$day = static function ( $url, $days, $n ) use ( $db ) {
		foreach ( $n < 10 ? array( $n ) : array( $n - 8, 4, 4 ) as $i => $part ) {
			$db->insert( 'wp_guardngin_missed', array( 'k' => GuardNgin_Redirects::key( rtrim( $url, '/' ) ), 'day' => gmdate( 'Y-m-d', time() - ( $days + $i ) * 86400 ), 'old' => $url, 'visits' => $part ) );
		}
	};
	$is  = static function () use ( $c ) {
		GuardNgin_Redirect_Test::fresh();
		GuardNgin_Job::clock();
		$out = array();
		foreach ( redirect_missed() as $item ) {
			$out[ $item['id'] ] = $item['status'] . ' ' . $item['title'] . ' | ' . $item['detail'];
		}
		return $out;
	};
	$say = static function ( $text, $part ) {
		return strpos( $text, $part ) !== false ? $part : $text;
	};
	same( 'nothing', array( 'content-404' ), array_keys( $is() ) );
	$db->query( "INSERT INTO wp_posts (ID, post_name, post_title, post_content, post_status, post_type) VALUES (1, 'about', 'About us', 'x', 'publish', 'page'), (2, 'x', 'Prices', '<a href=\"/old-price/\">b</a>', 'publish', 'page')" );
	$GLOBALS['links'] = array( 1 => 'https://www.example.com/company/about/', 2 => 'https://www.example.com/x/' );
	$day( '/old-price/', 20, 15 );
	$day( '/about.html', 1, 14 );
	$day( '/nobody-knows/', 2, 16 );
	$day( '/over/', 12, 19 );
	$day( '/twice/', 1, 2 );
	$day( '/nine/', 1, 9 );
	$r = $is();
	same( 'the ids', array( 'content-404-page', 'content-404', 'redirect-suggest' ), array_keys( $r ) );
	$last = gmdate( 'Y-m-d', time() - 20 * DAY_IN_SECONDS );
	$want = "ask Missing on pages of this website: 1 | Nothing is at /old-price/, and the page \"Prices\" names it (15 times, last on $last). Open the page, and put the right image or link there.";
	same( 'a link on an own page: the same point as with the plugin Redirection', $want, $say( $r['content-404-page'], $want ) );
	same( 'a suggestion', 'ask Addresses for which GuardNgin has a suggestion: 1 | /about.html (14).', $r['redirect-suggest'] );
	same( 'what is over is not in it, and what was asked for only some times', 'ask Addresses that visitors do not find: 1 | /nobody-knows/ (16).', $say( $r['content-404'], 'ask Addresses that visitors do not find: 1 | /nobody-knows/ (16).' ) );
	// WordPress says "not found" for an address with words of its own behind it, although the page is there.
	$day( '/clamshell/', 1, 16 );
	$GLOBALS['site']['pages']['/clamshell/'] = 200;
	$r                                       = $is();
	same( 'a page that opens is not in the list', array( false, '0' ), array( strpos( $r['content-404'], 'clamshell' ), $db->get_var( "SELECT COUNT(*) FROM wp_guardngin_missed WHERE old = '/clamshell/'" ) ) );
	GuardNgin_Redirect_List::refuse( array( GuardNgin_Redirects::key( '/about.html' ) ) );
	same( 'somebody has said no', array( 'content-404-page', 'content-404' ), array_keys( $is() ) );
	GuardNgin_Redirect_List::refuse( array( GuardNgin_Redirects::key( '/nobody-knows' ) ) );
	// Somebody made the page.
	$GLOBALS['site']['pages']['/old-price/'] = 200;
	$r                                       = $is();
	same( 'it is there now', 0, strpos( $r['content-404'], 'ok ' ) );
	same( 'and out of the list', '0', $db->get_var( "SELECT COUNT(*) FROM wp_guardngin_missed WHERE old = '/old-price/'" ) );
	// By itself, with a line in History.
	$day( '/old/about/', 1, 1 );
	$day( '/old/about/', 3, 1 );
	$is();
	same( 'not when nothing says that it was here', '404', redirect_to( '/old/about/' ) );
	$db->query( "UPDATE wp_guardngin_missed SET outside = 1 WHERE old = '/old/about/'" );
	$is();
	same( 'nor when only a visitor from another website says it', '404', redirect_to( '/old/about/' ) );
	$db->query( "INSERT INTO wp_posts (ID, post_name, post_title, post_content, post_status, post_type) VALUES (9, 'v', 'News', '<a href=\"/old/about/\">b</a>', 'publish', 'page')" );
	GuardNgin_Again::$now = true;
	$is();
	GuardNgin_Again::$now = false;
	same( 'the look of every hour repairs nothing', '404', redirect_to( '/old/about/' ) );
	// The time of this request is nearly over: the tests of a new redirect need more. The next request has it.
	$clock = new ReflectionProperty( 'GuardNgin_Job', 'clock' );
	PHP_VERSION_ID < 80100 && $clock->setAccessible( true );
	$clock->setValue( null, array( microtime( true ) - 7, 10 ) );
	$job = new GuardNgin_Job();
	same( 'no time left: later', array( null, '404' ), array( GuardNgin_Runner::step( 'content', 'not_found', $job ), redirect_to( '/old/about/' ) ) );
	same( 'and it knows what it wanted', array( '/old/about/' => '/company/about/' ), $job->data['todo'] );
	GuardNgin_Job::clock();
	$c::not_found( new GuardNgin_Job() );
	same( 'the check alone repairs nothing', '404', redirect_to( '/old/about/' ) );
	$is();
	$log = GuardNgin_Fixes::log();
	same( 'made at night', array( 'redirect-found', true, 'automatic', '302 https://www.example.com/company/about/' ), array( end( $log )['fix'], end( $log )['ok'], end( $log )['by'], redirect_to( '/old/about/' ) ) );
	$db->refuse = 'SELECT COUNT(*) FROM `wp_guardngin_redirects` WHERE active = 1';
	$r          = $c::look( (object) array( 'data' => array() ) );
	$db->refuse = '';
	same( 'the database does not answer', array( 'info', 'try' ), array( $r[0]['status'], $r[0]['unknown'] ) );
} );

group( 'redirect: the list at night', static function () {
	redirect_new( array( '/' => 200, '/n1/' => 200, '/n2/' => 200, '/moved/' => 200 ) );
	$c   = 'GuardNgin_Redirect_Care';
	$l   = 'GuardNgin_Redirect_List';
	$db  = $GLOBALS['wpdb'];
	$ids = static function ( $items ) {
		return array_column( $items, 'status', 'id' );
	};
	// Every look as a new night: what was tested a week ago is tested again.
	$job  = null;
	$look = static function ( $alone = false ) use ( $c, $db, &$job ) {
		$db->query( "UPDATE wp_guardngin_redirects SET tested = '2020-01-01 00:00:00' WHERE tested IS NOT NULL" );
		GuardNgin_Redirect_Test::fresh();
		GuardNgin_Job::clock();
		$job = new GuardNgin_Job();
		do {
			$r = $alone ? $c::look( $job ) : GuardNgin_Runner::step( 'content', 'redirects', $job );
		} while ( null === $r );
		return $r;
	};
	same( 'empty', array( 'redirect-list' => 'ok' ), $ids( $look() ) );
	redirect_add( '/a/', '/n1/' );
	redirect_add( '/b/', '/moved/' );
	same( 'all is well', array( 'redirect-list' => 'ok' ), $ids( $look() ) );
	unset( $GLOBALS['site']['pages']['/n1/'] );
	same( 'dead for one night says nothing yet', array( 'redirect-list' => 'ok' ), $ids( $look() ) );
	same( 'dead for two nights', array( 'redirect-dead' => 'ask' ), $ids( $look() ) );
	$GLOBALS['site']['pages']['/n1/'] = 200;
	same( 'it is back', array( 'redirect-list' => 'ok' ), $ids( $look() ) );
	$GLOBALS['site']['pages']['/moved/'] = 'https://www.example.com/n2/';
	$look( true );
	same( 'the check alone changes nothing in the list', '/moved/', $l::get( 2 )->new );
	$look();
	same( 'a chain is made short', '/n2/', $l::get( 2 )->new );
	$n = count( GuardNgin_Fixes::log() );
	GuardNgin_Runner::step( 'content', 'redirects', $job );
	same( 'PHP was killed right after it: it is not done and not written down a second time', array( array( 2 => '/n2/' ), $n ), array( $job->data['chain'], count( GuardNgin_Fixes::log() ) ) );
	$log = GuardNgin_Fixes::log();
	same( 'written down', array( 'redirect-tidy', true, 'automatic' ), array( end( $log )['fix'], end( $log )['ok'], end( $log )['by'] ) );
	$r = GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'undo', array( true, '/moved/' ), array( $r['ok'], $l::get( 2 )->new ) );
	// Every hour: only those with a problem, and nothing is changed.
	$again = static function () use ( $c ) {
		GuardNgin_Redirect_Test::fresh();
		$GLOBALS['site']['asked'] = array();
		GuardNgin_Again::$now     = true;
		$r                        = $c::look( (object) array( 'data' => array() ) );
		GuardNgin_Again::$now     = false;
		return $r;
	};
	$db->query( "UPDATE wp_guardngin_redirects SET tested = NULL" );
	same( 'hourly: nothing is wrong, nobody is asked', array( array( 'redirect-list' => 'info' ), array(), '/moved/' ), array( $ids( $again() ), $GLOBALS['site']['asked'], $l::get( 2 )->new ) );
	$db->query( "UPDATE wp_guardngin_redirects SET tested = '" . gmdate( 'Y-m-d H:i:s' ) . "', fault = 'dead' WHERE id = 1" );
	unset( $GLOBALS['site']['pages']['/n1/'] );
	same( 'hourly: it is still so', array( 'redirect-dead' => 'ask' ), array_intersect_key( $ids( $again() ), array( 'redirect-dead' => 1 ) ) );
	$GLOBALS['site']['pages']['/n1/'] = 200;
	same( 'hourly: it is over, and the point is gone', array( array( 'redirect-list' ), '' ), array( array_keys( $ids( $again() ) ), $l::get( 1 )->fault ) );
	// Somebody writes into the database.
	$db->query( "UPDATE wp_guardngin_redirects SET new = 'https://evil.test/' WHERE id = 1" );
	$r = $look();
	same( 'another website that nobody confirmed', 'ask', $ids( $r )['redirect-other'] );
	same( 'no visitor gets there', '404', redirect_to( '/a/' ) );
	$sum = static function () use ( $look ) {
		return array_column( $look(), 'sum', 'id' )['redirect-other'];
	};
	$was = $sum();
	same( 'ignored: the same as long as nothing changes', $was, $sum() );
	$db->query( "UPDATE wp_guardngin_redirects SET new = 'https://worse.test/' WHERE id = 1" );
	same( 'ignored: another website in its place is news', false, $was === $sum() );
	$db->query( 'DELETE FROM wp_guardngin_redirects' );
	$GLOBALS['site']['pages']['/c2/'] = 200;
	redirect_add( '/c1/', '/c2/' );
	unset( $GLOBALS['site']['pages']['/c2/'] );
	$db->query( "INSERT INTO wp_guardngin_redirects (k, t, old, new, created) VALUES ('" . GuardNgin_Redirects::key( '/c2' ) . "', '', '/c2/', '/c1/', '2026-01-01 00:00:00')" );
	$look();
	same( 'one of a circle is off, the other one is dead then', '1', $db->get_var( 'SELECT COUNT(*) FROM wp_guardngin_redirects WHERE active = 1' ) );
	$db->query( 'DELETE FROM wp_guardngin_redirects' );
	redirect_add( '/f/', '/n2/', array( 'made' => 'found', 'code' => 302 ) );
	$look();
	$id = $l::find()['rows'][0]->id;
	same( 'new: for some time', '302', $l::get( $id )->code );
	$db->query( "UPDATE wp_guardngin_redirects SET created = '2026-01-01 00:00:00'" );
	$look();
	same( 'after 30 days: for good', '301', $l::get( $id )->code );
	// Another website is never asked at night, only the own one: does it send visitors there?
	$db->query( 'DELETE FROM wp_guardngin_redirects' );
	redirect_add( '/out/', 'https://other.test/x', array(), array( 'other' ) );
	$GLOBALS['site']['pages']['/hop/'] = 200;
	redirect_add( '/in/', '/hop/' );
	$GLOBALS['site']['pages']['/hop/'] = 'https://third.test/';
	$GLOBALS['links']                  = array();
	$GLOBALS['site']['world']          = array( 'https://other.test/x' => 404, 'https://third.test/' => 404 );
	$GLOBALS['site']['asked']          = array();
	$r                                 = $look();
	$r                                 = $look();
	same( 'no request to another website', array(), preg_grep( '~//(?!www\.example\.com)~', $GLOBALS['site']['asked'] ) );
	same( 'the own one was asked for both', array( true, true ), array( in_array( 'https://www.example.com/out/', $GLOBALS['site']['asked'], true ), in_array( 'https://www.example.com/hop/', $GLOBALS['site']['asked'], true ) ) );
	same( 'what was not looked at is said', array( 'ok', 'Every new address on this website opens, and none goes in a circle. Redirects to other websites: 1. GuardNgin does not open those websites, it only tests that visitors are sent there.' ), array( $r[0]['status'], $r[0]['detail'] ) );
	$GLOBALS['site']['cached']['/out/'] = 1; // Something in front of WordPress answers "not found".
	$look();
	same( 'the own website does not send them there', array( 'redirect-dark' => 'info' ), $ids( $look() ) );
	unset( $GLOBALS['site']['cached']['/out/'] );
	same( 'it does again', array( 'redirect-list' => 'ok' ), $ids( $look() ) );
	$GLOBALS['site']['pages']['/out/'] = 200;
	same( 'a page is there now, so nobody is sent on', array( 'redirect-list' => 'ok' ), $ids( $look() ) );
	unset( $GLOBALS['site']['pages']['/out/'] );
	// Somebody switches Redirection on again.
	same( 'one list', array(), array_column( $c::two( true ), 'id' ) );
	$db->query( "UPDATE wp_guardngin_redirects SET made = 'move' WHERE old = '/in/'" );
	same( 'Redirection is off', array(), $c::two( false ) );
	$r = $c::two( true );
	same( 'two lists: a point for the team', array( 'redirect-two', 'ask', 'team', true ), array( $r[0]['id'], $r[0]['status'], $r[0]['who'], false !== strpos( $r[0]['detail'], '1 redirect' ) ) );
	$db->query( 'UPDATE wp_guardngin_redirects SET active = 2' );
	same( 'not in the middle of taking over', array(), $c::two( true ) );
} );

group( 'redirect: the timer does not hold the server', static function () {
	// lane gentle: also while a person waits.
	redirect_new( array( '/' => 200, '/b/' => 200 ) );
	$at                    = array();
	$GLOBALS['stub_ajax']  = true;
	$GLOBALS['server']     = static function ( $url, $args ) use ( &$at ) {
		$at[]              = GuardNgin_Rules::now();
		$GLOBALS['slept'] += 2;
		return redirect_site( $url, $args );
	};
	GuardNgin_Redirect_Test::ask( array( array( 'https://www.example.com/', 'none' ), array( 'https://www.example.com/b/', 'none' ) ) );
	$GLOBALS['stub_ajax']  = false;
	same( 'one after the other, with a rest in between', array( 2, 2.5 ), array( count( $at ), round( end( $at ) - $at[0], 1 ) ) );
	rested();
	// And none waits longer than this request may live.
	redirect_new( array( '/' => 200 ) );
	$clock = new ReflectionProperty( 'GuardNgin_Job', 'clock' );
	PHP_VERSION_ID < 80100 && $clock->setAccessible( true );
	$clock->setValue( null, array( microtime( true ) - GuardNgin_Job::HARD + 3, 10 ) );
	$GLOBALS['server'] = static function ( $url, $args ) {
		$GLOBALS['redirect_wait'] = $args['timeout'];
		return redirect_site( $url, $args );
	};
	GuardNgin_Redirect_Test::ask( array( array( 'https://www.example.com/', 'none' ) ) );
	GuardNgin_Job::clock( null );
	same( 'the time that a request may wait', true, $GLOBALS['redirect_wait'] <= 3 );
} );

/** PHP is killed right before this question to the database, and nothing of this request happens after it. */
function redirect_killed( $do, $at ) {
	$db       = $GLOBALS['wpdb'];
	$db->kill = $at;
	$db->dead = true;
	try {
		$do();
	} catch ( Throwable $e ) {
		$GLOBALS['killed'] = $e->getMessage();
	}
	same( 'killed: really', true, is_array( $db->left ) );
	$GLOBALS['options'] = is_array( $db->left ) ? $db->left : $GLOBALS['options'];
	$db->kill           = '';
	$db->dead           = false;
	$db->left           = null;
	GuardNgin_Redirect_Test::fresh();
}

group( 'redirect: PHP is killed at night, and History knows it', static function () {
	$c    = 'GuardNgin_Redirect_Care';
	$l    = 'GuardNgin_Redirect_List';
	$f    = 'GuardNgin_Fixes';
	$last = static function () use ( $f ) {
		$log = $f::log();
		return end( $log );
	};
	$all  = static function () {
		return array_map( 'intval', $GLOBALS['wpdb']->get_col( "SELECT id FROM wp_guardngin_redirects WHERE made = 'found' ORDER BY id" ) );
	};
	$make = static function () use ( $c ) {
		redirect_missed();
	};
	// One of an earlier night, and two addresses that visitors want.
	$new  = static function () use ( $l ) {
		redirect_new( array( '/' => 200, '/company/about/' => 200, '/company/team/' => 200 ) );
		$db = $GLOBALS['wpdb'];
		$db->query( "INSERT INTO wp_posts (ID, post_name, post_title, post_content, post_status, post_type) VALUES (1, 'about', 'About', 'x', 'publish', 'page'), (2, 'team', 'Team', '<a href=\"/old/about/\">a</a> <a href=\"/old/team/\">b</a>', 'publish', 'page')" );
		$GLOBALS['links'] = array( 1 => 'https://www.example.com/company/about/', 2 => 'https://www.example.com/company/team/' );
		redirect_add( '/first/', '/company/about/', array( 'made' => 'found', 'code' => 302 ) );
		foreach ( array( '/old/about/', '/old/team/' ) as $url ) {
			foreach ( array( 1, 3 ) as $days ) {
				$db->insert( 'wp_guardngin_missed', array( 'k' => GuardNgin_Redirects::key( rtrim( $url, '/' ) ), 'day' => gmdate( 'Y-m-d', time() - $days * 86400 ), 'old' => $url, 'visits' => 1 ) );
			}
		}
	};
	$new();
	$make();
	same( 'not killed: both, in one line', array( array( 1, 2, 3 ), true, array( 'ids' => array( 2, 3 ) ), 1 ), array( $all(), $last()['ok'], $last()['new'], count( $f::log() ) ) );

	// Right after the first one is in the list.
	$new();
	redirect_killed( $make, "SELECT COUNT(*) n, SUM(kind = 'regex')" );
	same( 'killed after the first: it works', array( array( 1, 2 ), 2 ), array( $all(), count( array_filter( array( redirect_to( '/old/about/' ), redirect_to( '/old/team/' ), redirect_to( '/first/' ) ), static function ( $is ) {
		return '302' === substr( $is, 0, 3 );
	} ) ) ) );
	same( 'killed after the first: History has its line, and a later request looks at it', array( 'redirect-found', false, true, true ), array( $last()['fix'], $last()['ok'], isset( $last()['open'] ), get_option( GuardNgin_Schedule::FIX_OPEN ) > 0 ) );
	$f::finish_open();
	same( 'killed after the first: the line says which one', array( true, false, array( 'ids' => array( 2 ) ), 1, 1, false ), array( $last()['ok'], isset( $last()['open'] ), $last()['new'], preg_match( '~^PHP stopped during this fix, .* /old/(about|team)/ to /company/\\1/\\.~', $last()['message'] ), count( $f::log() ), get_option( GuardNgin_Schedule::FIX_OPEN ) ) );
	same( 'killed after the first: it was tested', true, null !== $l::get( 2 )->tested );
	$make();
	same( 'killed after the first: the other one comes too', array( 1, 2, 3 ), $all() );
	$key = $f::log()[0]['key'];
	same( 'killed after the first: Undo takes back only this one', array( true, array( 1, 3 ) ), array( $f::undo( $key )['ok'], $all() ) );

	// Before the first one is in the list.
	$new();
	redirect_killed( $make, 'INSERT INTO `wp_guardngin_redirects`' );
	$f::finish_open();
	same( 'killed before the first: nothing was made, and the line says so', array( array( 1 ), false, false, null, 1 ), array( $all(), $last()['ok'], isset( $last()['open'] ), $last()['new'], preg_match( '~No redirect was made~', $last()['message'] ) ) );

	// A click or the next night comes before the timer.
	$new();
	redirect_killed( $make, "SELECT COUNT(*) n, SUM(kind = 'regex')" );
	$make();
	same( 'the next night ends the line of the last one', array( 1, true, array( 'ids' => array( 2 ) ) ), array( count( $f::log() ), $last()['ok'], $last()['new'] ) );

	// No line, no redirect.
	$new();
	$GLOBALS['refuse'] = $f::LOG;
	$make();
	unset( $GLOBALS['refuse'] );
	same( 'History does not take the line: no redirect', array( 1 ), $all() );
	$new();
	$GLOBALS['wpdb']->refuse = 'MAX(id)';
	$make();
	$GLOBALS['wpdb']->refuse = '';
	same( 'the database does not answer: no redirect, and no line that owns another one', array( array( 1 ), false, null ), array( $all(), $last()['ok'], $last()['new'] ) );

	// The list is put in order: two chains, killed after the first.
	$tidy = static function () {
		redirect_look();
	};
	$two  = static function () {
		redirect_new( array( '/' => 200, '/m1/' => 200, '/m2/' => 200, '/end/' => 200 ) );
		redirect_add( '/a/', '/m1/' );
		redirect_add( '/b/', '/m2/' );
		$GLOBALS['site']['pages']['/m1/'] = 'https://www.example.com/end/';
		$GLOBALS['site']['pages']['/m2/'] = 'https://www.example.com/end/';
		$GLOBALS['wpdb']->query( "UPDATE wp_guardngin_redirects SET tested = '2020-01-01 00:00:00'" );
	};
	$to   = static function () {
		return $GLOBALS['wpdb']->get_col( 'SELECT new FROM wp_guardngin_redirects ORDER BY id' );
	};
	$two();
	$tidy();
	same( 'in order: both', array( array( '/end/', '/end/' ), array( 1, 2 ) ), array( $to(), array_keys( $last()['old'] ) ) );
	$two();
	redirect_killed( $tidy, "SELECT COUNT(*) n, SUM(kind = 'regex')" );
	same( 'in order, killed after the first', array( array( '/end/', '/m2/' ), true ), array( $to(), isset( $last()['open'] ) ) );
	$f::finish_open();
	same( 'in order, killed after the first: the line has only that one', array( true, false, array( 1 ), 1 ), array( $last()['ok'], isset( $last()['open'] ), array_keys( $last()['old'] ), preg_match( '~ 1 redirect was put in order\\.$~', $last()['message'] ) ) );
	same( 'in order, killed after the first: Undo', array( true, array( '/m1/', '/m2/' ) ), array( $f::undo( $last()['key'] )['ok'], $to() ) );
	$two();
	redirect_killed( $tidy, 'UPDATE `wp_guardngin_redirects` SET k' );
	$f::finish_open();
	same( 'in order, killed before the first: nothing was changed', array( false, null, array( '/m1/', '/m2/' ) ), array( $last()['ok'], $last()['old'], $to() ) );
	$two();
	$GLOBALS['refuse'] = $f::LOG;
	$tidy();
	unset( $GLOBALS['refuse'] );
	same( 'in order: History does not take the line, so nothing is changed', array( '/m1/', '/m2/' ), $to() );
} );

group( 'redirect: a click on a website that was never checked', static function () {
	// See tests/test-fresh.php: a fix says that something is done only when it did it, and never that all is well.
	foreach ( array( 'redirect-found', 'redirect-tidy', 'redirect-move' ) as $id ) {
		redirect_new( array( '/' => 200 ) );
		$GLOBALS['wpdb']->query( "INSERT INTO wp_posts (ID, post_name, post_title, post_content, post_status, post_type) VALUES (1, 'about', 'About us', 'x', 'publish', 'page')" );
		$r = GuardNgin_Fixes::apply( $id, 'anna' );
		same( "never checked: $id", array( false, true, 0, 0 ), array( $r['ok'], '' !== $r['message'], preg_match( '~already|in order|nothing to do|all is well~i', $r['message'] ), (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_guardngin_redirects' ) ) );
	}
} );

group( 'redirect: a saved page in front', static function () {
	redirect_new( array( '/' => 200, '/n1/' => 200 ) );
	$see = static function ( $url ) {
		$GLOBALS['cleaned'] = array();
		GuardNgin_Redirect_List::forget( array( $url ) );
		return $GLOBALS['cleaned'];
	};
	same( 'WP Rocket: one address', array( 'https://www.example.com/a/b/' ), $see( '/a/b/' ) );
	same( 'with a query: only that one', array( 'https://www.example.com/shop/?x=1' ), $see( '/shop/?x=1' ) );
	// The folder of the home page is the folder of the whole website.
	same( 'never everything for one address', array( array( 'home' ), array( 'home' ), array( 'home' ) ), array( $see( '/?id=12' ), $see( '/' ), $see( '' ) ) );
	same( 'letters', array( 'https://www.example.com/%C3%BCber/' ), $see( '/%C3%BCber/' ) );
	redirect_new( array( '/shop/' => 200 ), 'https://www.example.com/shop' );
	same( 'a website in a folder', array( array( 'home' ), array( 'home' ), array( 'https://www.example.com/shop/a/' ) ), array( $see( '/shop/' ), $see( '/shop?x=1' ), $see( '/shop/a/' ) ) );
} );

group( 'redirect: in and out', static function () {
	redirect_new( array( '/n1/' => 200, '/n2/' => 200 ) );
	$o = 'GuardNgin_Redirect_Out';
	$f = static function ( $text ) use ( $o ) {
		return array_map( static function ( $in ) {
			return empty( $in['bad'] ) ? $in['old'] . ' > ' . $in['new'] . ' ' . $in['code'] : 'bad';
		}, $o::lines( $text ) );
	};
	same( 'lines', array( '/a > /b 301', '/a > /b 301', '/a > /b 302', '/a > https://x.test/b 301', '/a > /b 301', '/a > /b 301', '/a?x=1,2 > /b 301', '/a b/ > /c d/ 301', 'bad' ), $f( "/a /b\n/a,/b\r\n/a -> /b 302\n# a comment\n\n/a;https://x.test/b\n/a\t/b\n\"/a\", \"/b\"\n/a?x=1,2 /b\n/a b/ /c d/\nonly one" ) );
	same( 'CSV of Redirection', array( '/a > /b 301', '/c,d > /e 302' ), $f( "source,target,regex,code,type,hits,title,status\n/a,/b,0,301,url,5,\"x, y\",enabled\n\"/c,d\",/e,0,302,url,0,,disabled" ) );
	same( 'on and off', array( true, false ), array_column( $o::lines( "source,target,status\n/a,/b,enabled\n/c,/e,disabled" ), 'active' ) );
	same( 'CSV of Excel in German', array( '/ü > /b 301' ), $f( "Old address;New address\n/\xFC;/b" ) );
	redirect_add( '/a/', '/n1/', array( 'note' => '=1+1, "x"' ) );
	redirect_add( '/50%25 ü/', '/n1/' );
	redirect_add( '/q/?id=5', '/n1/?a=1' );
	redirect_add( '/s/', '/n2/', array( 'kind' => 'rest' ) );
	redirect_add( '/t/', '/n2/', array( 'kind' => 'all', 'code' => 302 ) );
	redirect_add( '/w/', 'https://other.test/ü', array(), array( 'other' ) );
	$csv = $o::csv();
	same( 'a formula is no formula', true, false !== strpos( $csv, "\"'=1+1, \"\"x\"\"\"" ) );
	$in = $o::lines( $csv );
	same( 'comes in again', array( 6, '=1+1, "x"', array( 'one', 'one', 'one', 'rest', 'all', 'one' ) ), array( count( $in ), $in[0]['note'], array_column( $in, 'kind' ) ) );
	$text = $o::htaccess();
	getenv( 'SHOW' ) && print( $text );
	foreach ( array(
		'RewriteRule "^a/?$" "https://www.example.com/n1/" [NC,NE,R=301,L]',
		'RewriteCond %{QUERY_STRING} "(^|&)id=5(&|$)" [NC]',
		'RewriteRule "^50%[ +]ü/?$" "https://www.example.com/n1/" [NC,NE,R=301,L]',
		'RewriteRule "^s(?:/(.*))?$" "https://www.example.com/n2/$1" [NC,NE,R=301,L]',
		'RewriteRule "^t(?:/|$)" "https://www.example.com/n2/" [NC,NE,R=302,L]',
		'"https://other.test/\%C3\%BC"',
	) as $line ) {
		same( ".htaccess: $line", true, false !== strpos( $text, $line ) );
	}
	// Apache has to say the same about a query as GuardNgin.
	$bad = array();
	foreach ( array( 'id=5', 'b=2&a=1', 'a[]=1&a[]=2', 's=%C3%BC', 'x', 'p=a+b', 'q=a.b%2Fc', '' ) as $old ) {
		foreach ( array( 'exact', 'order', 'track', 'any', 'drop' ) as $kind ) {
			$row = redirect_row( array( 'old' => '/a/' . ( '' === $old ? '' : '?' . $old ), 'query' => $kind, 'strict' => 1 ) );
			foreach ( array( '', 'id=5', 'id=5&x=1', 'id=55', 'utm_source=n&id=5', 'fbclid=1', 'a=1&b=2', 'b=2&a=1', 'b=2&a=1&z=9', 'a%5B%5D=1&a[]=2', 's=%c3%bc', 's=%C3%BC&utm_medium=x', 'x', 'x=', 'x=1', 'p=a%20b', 'p=a+b', 'q=a.b/c', 'q=axb/c' ) as $has ) {
				$fits = 1;
				foreach ( $o::asked( $row, $old ) as $pattern ) {
					$fits = $fits && preg_match( '~' . str_replace( '~', '\~', $pattern ) . '~', $has );
				}
				if ( (bool) $fits !== GuardNgin_Redirects::fits( $row, '/a/', $has ) ) {
					$bad[] = "$kind $old | $has";
				}
			}
		}
	}
	same( 'every query as in GuardNgin', array(), $bad );
	$json = json_decode( $o::redirection(), true );
	same( 'for Redirection', array( 6, array( '/a/', '^/s(?:/([^?]*))?(\?.*)?$' ), '/n2/$1$2' ), array( count( $json['redirects'] ), array( $json['redirects'][0]['url'], $json['redirects'][3]['url'] ), $json['redirects'][3]['action_data']['url'] ) );
	// A page has the old address now. Here the page wins, and it has to stay like that elsewhere.
	redirect_new( array( '/' => 200, '/n1/' => 200 ) );
	same( 'one with a page later, and one without', array( 'saved', 'saved' ), array( redirect_add( '/up/later/', '/n1/' ), redirect_add( '/x/later/', '/n1/' ) ) );
	$GLOBALS['wpdb']->query( "INSERT INTO wp_posts (ID, post_name, post_title, post_content, post_status, post_type) VALUES (1, 'later', 'Later', '', 'publish', 'page')" );
	$GLOBALS['links'] = array( 1 => 'https://www.example.com/up/later/' );
	$list             = json_decode( GuardNgin_Redirect_Out::redirection(), true )['redirects'];
	same( 'only when no page is found', array( '/up/later/' => 'page 404', '/x/later/' => 'url ' ), array_combine( array_column( $list, 'url' ), array_map( static function ( $row ) {
		return $row['match_type'] . ' ' . ( isset( $row['action_data']['page'] ) ? $row['action_data']['page'] : '' );
	}, $list ) ) );
	$text = GuardNgin_Redirect_Out::htaccess();
	same( 'not in .htaccess', array( 1, true, true ), array( substr_count( $text, 'RewriteRule' ), false !== strpos( $text, 'x/later' ), false !== strpos( $text, "it would not open any more:\n# /up/later/ to /n1/\n" ) ) );
} );

/**
 * The tables of Redirection with some redirects.
 *
 * @param array $items Rows, only what is not usual.
 * @param array $set   Its settings.
 */
function redirect_other( $items, $set = array() ) {
	$db = $GLOBALS['wpdb'];
	$db->query( 'DROP TABLE IF EXISTS wp_redirection_items' );
	$db->query( 'DROP TABLE IF EXISTS wp_redirection_groups' );
	$db->query( 'DROP TABLE IF EXISTS wp_redirection_logs' );
	$db->query( 'CREATE TABLE wp_redirection_items (id INTEGER PRIMARY KEY, url TEXT, match_url TEXT, match_data TEXT, regex INTEGER, position INTEGER, last_count INTEGER, last_access TEXT, group_id INTEGER, status TEXT, action_type TEXT, action_code INTEGER, action_data TEXT, match_type TEXT, title TEXT)' );
	$db->query( 'CREATE TABLE wp_redirection_groups (id INTEGER PRIMARY KEY, name TEXT, tracking INTEGER, module_id INTEGER, status TEXT, position INTEGER)' );
	$db->query( 'CREATE TABLE wp_redirection_logs (id INTEGER PRIMARY KEY, url TEXT, redirection_id INTEGER)' );
	$db->query( "INSERT INTO wp_redirection_groups VALUES (1, 'Redirections', 1, 1, 'enabled', 0), (2, 'Apache', 1, 2, 'enabled', 1)" );
	foreach ( $items as $n => $item ) {
		$db->insert( 'wp_redirection_items', $item + array( 'id' => $n + 1, 'url' => '/a/', 'match_url' => '', 'match_data' => null, 'regex' => 0, 'position' => $n, 'last_count' => 3, 'last_access' => '2026-12-01 10:00:00', 'group_id' => 1, 'status' => 'enabled', 'action_type' => 'url', 'action_code' => 301, 'action_data' => '/n1/', 'match_type' => 'url', 'title' => null ) );
	}
	$GLOBALS['options']['redirection_options'] = $set + array( 'flag_query' => 'pass', 'flag_case' => true, 'flag_trailing' => true, 'https' => false, 'headers' => array(), 'aliases' => array(), 'permalinks' => array(), 'relocate' => '', 'preferred_domain' => '' );
	$GLOBALS['options']['active_plugins']      = array( 'redirection/redirection.php' );
	$GLOBALS['on_activate']                    = null; // For activate_plugin() of vault-stubs.php.
	GuardNgin_Plugin_List::begin();
}

group( 'redirect: what Redirection has', static function () {
	redirect_new();
	$m    = 'GuardNgin_Redirect_Move';
	$make = static function ( $item, $set = array() ) use ( $m ) {
		redirect_other( array( $item ), $set );
		$r = $m::read();
		return $r['stop'] ? 'stop' : ( $r['no'] ? $r['no'][0][1] : implode( ' ', array_intersect_key( (array) $r['rows'][0], array_flip( array( 'old', 'new', 'kind', 'query', 'strict', 'code', 'early' ) ) ) ) );
	};
	$row  = static function ( $old, $new, $kind, $code, $query, $strict, $early ) {
		return "$old $new $kind $code $query $strict $early";
	};
	same( 'simple', $row( '/a/', '/n1/', 'one', 301, 'any', 0, 2 ), $make( array() ) );
	same( 'its own flags', $row( '/a/', '/n1/', 'one', 301, 'order', 3, 2 ), $make( array( 'match_data' => '{"source":{"flag_query":"exactorder","flag_case":false,"flag_trailing":false}}' ) ) );
	same( 'only for "not found"', $row( '/a/', '/n1/', 'one', 301, 'any', 0, 0 ), $make( array( 'match_type' => 'page', 'action_data' => serialize( array( 'page' => '404', 'url' => '/n1/' ) ) ) ) );
	same( 'gone', $row( '/a/', '', 'one', 410, 'any', 0, 2 ), $make( array( 'action_type' => 'error', 'action_code' => 410, 'action_data' => null ) ) );
	same( 'nothing', $row( '/a/', '', 'one', 0, 'any', 0, 2 ), $make( array( 'action_type' => 'nothing', 'action_data' => null ) ) );
	same( '307', $row( '/a/', '/n1/', 'one', 307, 'any', 0, 2 ), $make( array( 'action_code' => 307 ) ) );
	foreach ( array( 'login', 'agent', 'referrer', 'cookie', 'header', 'ip', 'language', 'server', 'role', 'custom', 'future' ) as $type ) {
		same( "condition $type is named", 1, preg_match( '~^It ~', $make( array( 'match_type' => $type, 'action_data' => serialize( array( 'url_from' => '/x', 'url_notfrom' => '/y' ) ) ) ) ) );
	}
	same( 'random, pass', array( 'It leads to a random post.', 'It shows another page under the old address ("pass-through").' ), array( $make( array( 'action_type' => 'random' ) ), $make( array( 'action_type' => 'pass' ) ) ) );
	same( 'Apache', 'It is in a group for the file of the server (Apache), not in WordPress.', $make( array( 'group_id' => 2 ) ) );
	same( 'settings', array( 'stop', 'stop', 'stop' ), array( $make( array(), array( 'https' => true ) ), $make( array(), array( 'headers' => array( array( 'type' => 'x' ) ) ) ), $make( array(), array( 'permalinks' => array( '/%year%/' ) ) ) ) );
	foreach ( array(
		array( '^/old/(.*)$', '/new/$1', '/old/ /new/ rest' ),
		array( '^/old/(.*)', 'https://x.test/n/$1', '/old/ https://x.test/n/ rest' ),
		array( '^/old/.*', '/new/', '/old/ /new/ all' ),
		array( '^/old/?$', '/new/', '/old /new/ one' ),
		array( '^/old$', '/new/', '/old /new/ one' ),
		array( '^/old\\.html$', '/new/', '/old.html /new/ one' ),
		array( '^/(.*)', '/new/$1', '^/(.*) /new/$1 regex' ),
		array( '^/old(.*)', '/new$1', '^/old(.*) /new$1 regex' ),
		array( '/old/(.*)', '/new/$1', '/old/(.*) /new/$1 regex' ),
		array( '^/(a|b)/(\\d+)', '/new/$2', '^/(a|b)/(\\d+) /new/$2 regex' ),
	) as $t ) {
		same( 'pattern ' . $t[0], $t[2], preg_replace( '~ 301 .*~', '', $make( array( 'regex' => 1, 'url' => $t[0], 'action_data' => $t[1] ) ) ) );
	}
	same( 'pattern with a mistake', 1, preg_match( '~^Its pattern has a mistake~', $make( array( 'regex' => 1, 'url' => '^/a/((' ) ) ) );
	same( 'pattern too difficult', 1, preg_match( '~^Its pattern is too difficult~', $make( array( 'regex' => 1, 'url' => '^/(?=x)(?!y)\\w+' ) ) ) );
	foreach ( array( '^/(a|b)/(\\d+)' => '/a/1', '^/product/([^/]+)/?$' => '/product/a', '/blog/\\d{4}/' => '/blog/1111/', '^/x-[A-Z]{2}(\\.html)?$' => '/x-AA', '^/(?:en|de)/.+' => '/en/a', 'shop' => '/shop' ) as $pattern => $want ) {
		same( "example $pattern", $want, $m::example( $pattern, 1 ) );
	}
	// The second one never works in Redirection, and it may not begin to work in GuardNgin.
	redirect_other( array( array( 'url' => '^/s/.*', 'regex' => 1 ), array( 'url' => '/s/x/', 'action_data' => '/n2/' ), array( 'url' => '/s2/' ), array( 'url' => '/S2', 'action_data' => '/n2/' ), array( 'url' => '/off/', 'status' => 'disabled' ) ) );
	same( 'never used, and off', array( 2, 3, 2, 3, 3 ), array_column( $m::read()['rows'], 'active' ) );
	// The first one is not for capitals, not without the slash, or not for every query: then the second one has work.
	$small = '{"source":{"flag_query":"pass","flag_case":false,"flag_trailing":true}}';
	redirect_other( array( array( 'url' => '/s/', 'match_data' => $small ), array( 'url' => '/s/' ), array( 'url' => '/t/', 'match_data' => '{"source":{"flag_query":"exact"}}' ), array( 'url' => '/t' ), array( 'url' => '/u/?b=1' ), array( 'url' => '/u/' ), array( 'url' => '/u/?c=1' ) ) );
	$r = $m::read()['rows'];
	same( 'used for a part', array( 2, 2, 2, 2, 2, 2, 3 ), array_column( $r, 'active' ) );
	$r = array_map(
		static function ( $row ) {
			return (object) ( (array) $row + array( 'id' => $row->ref ) );
		},
		$r
	);
	same( 'in the order of Redirection', array( 1, 2, 3, 4, 5, 6 ), array_map(
		static function ( $at ) use ( $r ) {
			return GuardNgin_Redirects::pick( $r, ...$at )->ref;
		},
		array( array( '/s/', '' ), array( '/S/', '' ), array( '/t/', '' ), array( '/t/', 'x=1' ), array( '/u/', 'b=1' ), array( '/u/', 'c=1' ) )
	) );
} );

// lane missing.
group( 'redirect: after the move', static function () {
	$m    = 'GuardNgin_Redirect_Move';
	$page = static function () {
		return wp_strip_all_tags( str_replace( '</p>', ' ', redirect_page( 'other' ) ) );
	};
	$has  = static function ( $text, $part ) {
		return false !== strpos( $text, $part ) ? $part : $text;
	};
	$run  = static function ( $items ) use ( $m ) {
		redirect_new( array( '/' => 200, '/n1/' => 200 ) );
		redirect_other( $items );
		$GLOBALS['site']['other'] = array( '/a/' => array( 301, 'https://www.example.com/n1/' ), '/b/' => array( 301, 'https://www.example.com/n1/' ) );
		return $m::read();
	};
	$go   = static function () use ( $m ) {
		$m::start( array() );
		do {
			$r = $m::part();
		} while ( 'test' === $m::state()['phase'] );
		return $r;
	};
	// join holes: every piece of the test writes a new time, so the day in moves() counts from the beginning.
	$old = time() - 25 * HOUR_IN_SECONDS;
	$set = static function ( $begun ) use ( $m ) {
		update_option( $m::STATE, array( 'begun' => $begun ) + $m::state() );
	};
	$run( array( array() ) );
	delete_option( $m::STATE );
	$m::start( array() );
	same( 'begun: now', array( 'now', true ), array( $m::moves(), abs( $m::state()['begun'] - time() ) < 5 ) );
	$set( $old );
	$m::part();
	$is = $m::state();
	same( 'begun: a piece of the test keeps it, and after a day it does not count', array( $old, true, '' ), array( $is['begun'], $is['time'] > $old, 'done' === $is['phase'] ? '' : $m::moves() ) );
	foreach ( array( 'the day before' => array( $old, true ), 'two weeks before' => array( time() - 2 * WEEK_IN_SECONDS, false ), 'a clock that was wrong' => array( time() + DAY_IN_SECONDS, false ) ) as $name => $x ) {
		$run( array( array() ) );
		$set( $x[0] );
		$m::start( array() );
		same( "begun: it begins again, $name", $x[1], $x[0] === $m::state()['begun'] );
	}
	$GLOBALS['options']['active_plugins'] = array();
	$m::part();
	same( 'begun: broken off, and the next try knows it', 'stuck', $m::state()['phase'] );
	same( 'begun: still there', true, $m::state()['begun'] > 0 );
	delete_option( $m::STATE );
	// Two in the list, and the second one never had any work.
	$list = $run( array( array(), array( 'action_data' => '/n2/' ) ) );
	same( 'one of two: counted', array( 2, 1, 0 ), array( count( $list['rows'] ), $list['never'], $list['off'] ) );
	$want = 'Redirection has 2 redirects. GuardNgin can take all of them over.';
	$text = $page();
	same( 'one of two: before', $want, $has( $text, $want ) );
	$want = '1 of them does nothing, because another one takes its address first. It comes along, but switched off.';
	same( 'one of two: before, and why', $want, $has( $text, $want ) );
	$r    = $go();
	$want = 'GuardNgin has 1 redirect of Redirection now. 1 more is in the list but switched off, because it did nothing in Redirection either. Every address answers as before';
	same( 'one of two: after', array( true, $want ), array( $r['ok'], $has( $r['message'], $want ) ) );
	// Only one.
	$run( array( array() ) );
	$want = 'Redirection has 1 redirect. GuardNgin can take it over.';
	same( 'one: before', $want, $has( $page(), $want ) );
	$want = 'GuardNgin has 1 redirect of Redirection now. Every address';
	same( 'one: after', $want, $has( $go()['message'], $want ) );
	$run( array( array(), array( 'url' => '/b/' ), array( 'url' => '/c/', 'status' => 'disabled' ), array( 'url' => '/d/', 'status' => 'disabled' ) ) );
	$want = 'Redirection has 4 redirects, 2 of them are off. GuardNgin can take all of them over.';
	same( 'two are off: before', $want, $has( $page(), $want ) );
	$want = 'GuardNgin has 2 redirects of Redirection now. 2 more are in the list but switched off, because they did nothing in Redirection either. Every';
	same( 'two are off: after', $want, $has( $go()['message'], $want ) );

	// The point about plugins that are switched off.
	$day = static function ( $time ) {
		return wp_date( 'j F Y', $time );
	};
	$age = static function ( $days ) use ( $m ) {
		return $GLOBALS['options'][ $m::STATE ]['time'] = time() - (int) ( $days * DAY_IN_SECONDS );
	};
	$at  = $m::since();
	same( 'off: the time is the one of the change', true, $at > time() - 60 );
	$tests = array( '', 'Redirection is switched off and stays until GuardNgin has tested its addresses. GuardNgin has its redirects since ' . $day( $at ) . '.' );
	same( 'off: not in the list before its addresses are tested', $tests, $m::off( 'Redirection' ) );
	$age( 15 );
	same( 'off: also not some days later', '', $m::off( 'Redirection' )[0] );
	$GLOBALS['options'][ $m::STATE ]['proved'] = time();
	$at = $age( 15 );
	same( 'off: after the test, and where its redirects are', array( 'Redirection (its redirects are in GuardNgin since ' . $day( $at ) . ')', '' ), $m::off( 'Redirection' ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_redirection_items SET url = '/later/' WHERE id = 1" );
	same( 'off: its list is another one now', array( 'Redirection (somebody changed its list after GuardNgin took it over on ' . $day( $at ) . ', so look at it first)', '' ), $m::off( 'Redirection' ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_redirection_items SET url = '/a/' WHERE id = 1" );
	$age( 1 );
	$log = GuardNgin_Fixes::log();
	GuardNgin_Fixes::undo( end( $log )['key'] );
	update_option( 'active_plugins', array() );
	same( 'off: after Undo the normal rule counts', array( array( 'Redirection', '' ), false ), array( $m::off( 'Redirection' ), $m::waits() ) );
} );

// lane missing.
group( 'redirect: the type of the tables', static function () {
	foreach ( array( 'DEFAULT' => 'InnoDB', 'YES' => 'InnoDB', 'NO' => 'the usual one', '' => 'the usual one' ) as $inno => $want ) {
		redirect_new();
		$db                 = new Redirect_Db();
		$db->inno           = '' === $inno ? null : $inno;
		$GLOBALS['wpdb']    = $db;
		$GLOBALS['options'] = array( 'home' => 'https://www.example.com' );
		same( "tables: InnoDB is \"$inno\"", array( true, array( 'wp_guardngin_redirects' => $want, 'wp_guardngin_missed' => $want ) ), array( GuardNgin_Redirect_List::ready(), $db->types ) );
	}
	// It says that it has InnoDB, and then it does not take it.
	$db                 = new Redirect_Db();
	$db->refuse         = 'ENGINE=InnoDB';
	$GLOBALS['wpdb']    = $db;
	$GLOBALS['options'] = array( 'home' => 'https://www.example.com' );
	same( 'tables: refused, so they are made as before', array( true, array( 'the usual one' ) ), array( GuardNgin_Redirect_List::ready(), array_values( array_unique( $db->types ) ) ) );
	// The table with the copies of the clean-up.
	$GLOBALS['wpdb'] = new class() {
		public $prefix = 'wp_';
		public $asked  = array();
		public function prepare( $sql ) {
			return $sql;
		}
		public function esc_like( $text ) {
			return $text;
		}
		public function get_var( $sql ) {
			return strpos( $sql, 'ENGINES' ) ? 'YES' : ( $this->asked ? 'wp_guardngin_copy' : null );
		}
		public function query( $sql ) {
			$this->asked[] = $sql;
			return true;
		}
	};
	same( 'tables: the copies', array( true, 1, true ), array( GuardNgin_Clean_Copy::ready(), count( $GLOBALS['wpdb']->asked ), ' ENGINE=InnoDB' === substr( $GLOBALS['wpdb']->asked[0], -14 ) ) );
} );

// lane missing.
group( 'redirect: one that is too exact', static function () {
	$c     = 'GuardNgin_Redirect_Care';
	$l     = 'GuardNgin_Redirect_List';
	$start = static function ( ...$rows ) {
		redirect_new( array( '/' => 200, '/n1/' => 200, '/n2/' => 200 ) );
		foreach ( $rows as $n => $row ) {
			$row += array( 'old' => '/contact-us/', 'new' => '/n1/', 'kind' => 'one', 'code' => 301, 'query' => 'any', 'strict' => 3, 'early' => 0, 'place' => $n + 1, 'active' => 1, 'made' => 'move', 'ref' => $n + 1, 'okay' => '' );
			GuardNgin_Redirect_List::change(
				static function () use ( $row ) {
					$GLOBALS['wpdb']->insert( 'wp_guardngin_redirects', array( 'k' => GuardNgin_Redirects::row_key( (object) $row ), 'created' => gmdate( 'Y-m-d H:i:s' ) ) + $row );
				}
			);
		}
	};
	$ask   = static function ( $url, $days = 2 ) {
		$GLOBALS['wpdb']->query( 'DELETE FROM wp_guardngin_missed' );
		for ( $i = 0; $i < $days; $i++ ) {
			$GLOBALS['wpdb']->insert( 'wp_guardngin_missed', array( 'k' => GuardNgin_Redirects::key( rtrim( $url, '/' ) ), 'day' => gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ), 'old' => $url, 'visits' => 5 ) );
		}
		GuardNgin_Redirect_Test::fresh();
	};
	$n1    = '301 https://www.example.com/n1/';
	$start( array() );
	same( 'exact: as in Redirection', array( $n1, '404', '404' ), array_map( 'redirect_to', array( '/contact-us/', '/contact-us', '/Contact-Us/' ) ) );
	$ask( '/contact-us', 1 );
	redirect_missed();
	same( 'exact: one day is not enough', '404', redirect_to( '/contact-us' ) );
	$ask( '/contact-us', 3 );
	$r = array_column( redirect_missed(), 'status', 'id' );
	same( 'exact: after that it is not so exact any more, and there is no point', array( array( 'content-404' => 'ok' ), $n1, $n1, $n1, '1' ), array( $r, redirect_to( '/contact-us/' ), redirect_to( '/contact-us' ), redirect_to( '/Contact-Us' ), $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_guardngin_redirects' ) ) );
	$log  = GuardNgin_Fixes::log();
	$line = end( $log );
	same( 'exact: History', array( 'redirect-tidy', true, 'automatic', 'In the list of redirects: 1 redirect works without the slash at the end and with capital letters too now, because visitors asked like that.' ), array( $line['fix'], $line['ok'], $line['by'], $line['message'] ) );
	same( 'exact: what comes from there stays marked', array( 'move', '301', '1' ), array( $l::get( 1 )->made, $l::get( 1 )->code, $l::get( 1 )->ref ) );
	$r = GuardNgin_Fixes::undo( $line['key'] );
	redirect_missed();
	same( 'exact: Undo, and GuardNgin does not do it again', array( true, '3', '404', GuardNgin_Missing::REFUSED ), array( $r['ok'], $l::get( 1 )->strict, redirect_to( '/contact-us' ), array_column( GuardNgin_Missing::all(), 'say', 'old' )['/contact-us'] ) );
	$start( array( 'strict' => 1 ) );
	$ask( '/Contact-Us' );
	redirect_missed();
	same( 'exact: capital letters', $n1, redirect_to( '/Contact-Us' ) );
	// Where it stays as it is.
	foreach ( array(
		'two with the same address'  => array( array(), array( 'old' => '/Contact-Us/', 'new' => '/n2/' ) ),
		'one for a query'            => array( array(), array( 'old' => '/contact-us/?a=1', 'query' => 'exact', 'new' => '/n2/' ) ),
		'one that is off'            => array( array( 'active' => 0 ) ),
		'one with a problem'         => array( array( 'fault' => 'dead' ) ),
		'one that leaves it alone'   => array( array( 'code' => 0, 'new' => '' ) ),
		'a folder'                   => array( array( 'kind' => 'rest' ) ),
		'another address'            => array( array( 'old' => '/contact/' ) ),
	) as $what => $rows ) {
		$start( ...$rows );
		$ask( '/contact-us' );
		redirect_missed();
		same( "exact: not for $what", array( '3', '404' ), array( $l::get( 1 )->strict, redirect_to( '/contact-us' ) ) );
	}
	// Every hour, and while the plugin Redirection is at work, nothing is changed.
	$start( array() );
	$ask( '/contact-us' );
	GuardNgin_Again::$now = true;
	redirect_missed();
	GuardNgin_Again::$now = false;
	same( 'exact: not every hour', '3', $l::get( 1 )->strict );
	// PHP is killed right after the change: History knows it, and Undo too.
	$db       = $GLOBALS['wpdb'];
	$db->kill = "strict = '0'";
	try {
		redirect_missed();
	} catch ( Exception $e ) {
		$db->kill = '';
	}
	same( 'exact: killed before it, so it is as before', '3', $l::get( 1 )->strict );
	$was = array( 1 => array( 'new' => '/n1/', 'code' => 301, 'active' => 1, 'okay' => '', 'note' => '', 'strict' => 3 ) );
	same( 'exact: and History does not say that something was done', false, $c::finish_tidy( $was, array(), false )['ok'] );
	$l::set( array( 1 ), array( 'strict' => 0 ) );
	$r = $c::finish_tidy( $was, array(), false );
	same( 'exact: killed after it, and Undo knows how it was', array( true, $was ), array( $r['ok'], $r['old'] ) );

	// Nobody changes by itself what is exact about the query: that is decided only when the list is taken over.
	$start( array( 'query' => 'exact' ) );
	redirect_missed();
	redirect_look();
	same( 'exact: the query stays as it is', array( 'exact', '404' ), array( $l::get( 1 )->query, redirect_to( '/contact-us/?gclid=x' ) ) );
	// It differs from its new address only by the slash: with both it would go in a circle with the page.
	$start( array( 'new' => '/contact-us' ) );
	$ask( '/Contact-us/' );
	redirect_missed();
	same( 'exact: not when it leads to the same page', '3', $l::get( 1 )->strict );
	// Not more than a few in one night.
	$start( ...array_map( static function ( $n ) {
		return array( 'old' => "/old-page-$n/" );
	}, range( 1, 5 ) ) );
	for ( $i = 1; $i < 6; $i++ ) {
		foreach ( array( 0, 1 ) as $day ) {
			$GLOBALS['wpdb']->insert( 'wp_guardngin_missed', array( 'k' => GuardNgin_Redirects::key( "/old-page-$i" ), 'day' => gmdate( 'Y-m-d', time() - $day * DAY_IN_SECONDS ), 'old' => "/old-page-$i", 'visits' => 5 ) );
		}
	}
	$exact = static function () {
		GuardNgin_Redirect_Test::fresh();
		redirect_missed();
		return (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_guardngin_redirects WHERE strict = 3' );
	};
	same( 'exact: three in the first night, the others in the next one', array( 2, 0 ), array( $exact(), $exact() ) );
} );

/**
 * Rows for the table, as they come out of a takeover.
 *
 * @param array $rows  Columns.
 * @param array $pages Pages of the website.
 */
function redirect_rows( $rows, $pages ) {
	redirect_new( $pages );
	$GLOBALS['site']['slash'] = true;
	GuardNgin_Redirect_List::change(
		static function () use ( $rows ) {
			foreach ( $rows as $n => $row ) {
				$row += array( 'new' => '/end/', 'kind' => 'one', 'code' => 301, 'query' => 'exact', 'strict' => 0, 'early' => 0, 'place' => $n + 1, 'active' => 1, 'made' => 'move', 'ref' => $n + 1, 'okay' => '' );
				$to   = GuardNgin_Redirects::parts( $row['new'] );
				$GLOBALS['wpdb']->insert( 'wp_guardngin_redirects', array( 'k' => GuardNgin_Redirects::row_key( (object) $row ), 't' => GuardNgin_Redirects::key( $to[0], GuardNgin_Redirects::query( $to[1] ) ), 'created' => gmdate( 'Y-m-d H:i:s' ) ) + $row );
			}
		}
	);
}

/**
 * Where does a browser end?
 *
 * @param string $url Path.
 * @return string Code and address, or "circle".
 */
function redirect_end( $url ) {
	$url = GuardNgin_Redirects::absolute( $url );
	for ( $i = 0; $i < 12; $i++ ) {
		$r = redirect_site( $url, array() );
		if ( ! isset( $r['headers']['Location'] ) ) {
			return $r['code'] . ' ' . str_replace( 'https://www.example.com', '', $url );
		}
		$url = strtok( $r['headers']['Location'], '#' );
	}
	return 'circle';
}

/** One more night: everything is tested again. */
function redirect_night() {
	$GLOBALS['wpdb']->query( 'UPDATE wp_guardngin_redirects SET tested = NULL' );
	return redirect_look();
}

group( 'redirect: one wrong redirect does not change the others', static function () {
	$l    = 'GuardNgin_Redirect_List';
	$all  = static function ( $what = 'new' ) {
		return $GLOBALS['wpdb']->get_col( "SELECT $what FROM wp_guardngin_redirects ORDER BY id" );
	};
	$last = static function () {
		$log = GuardNgin_Fixes::log();
		return end( $log );
	};
	$say  = static function ( $items ) {
		return array_column( $items, 'title', 'id' );
	};
	$some = array( '/' => 200, '/pricing/' => 200, '/services/' => 200, '/about-us/' => 200, '/end/' => 200 );
	// The list of the review: /pricing goes in a circle with the slash of WordPress, and it stands behind the good ones.
	$list = array(
		array( 'old' => '/temp', 'new' => '/pricing/', 'code' => 307 ),
		array( 'old' => '/noslash', 'new' => '/pricing' ),
		array( 'old' => '/slash/', 'new' => '/pricing/' ),
		array( 'old' => '/Case-Page', 'new' => '/services/' ),
		array( 'old' => '/a/b/c/', 'new' => '/services/#top' ),
		array( 'old' => '/promo', 'new' => '/about-us/' ),
		array( 'old' => '/promo?utm_source=fb', 'new' => '/services/' ),
		array( 'old' => '/services', 'new' => '/services?utm_campaign=x', 'strict' => 3, 'early' => 1 ),
		array( 'old' => '/About-Us', 'new' => '/about-us', 'strict' => 3, 'early' => 1 ),
		array( 'old' => '/pricing', 'new' => '/pricing?utm_source=old', 'query' => 'track', 'early' => 1 ),
	);
	redirect_rows( $list, $some );
	same( 'spread: this one goes in a circle', array( 'circle', 'circle', 'circle' ), array_map( 'redirect_end', array( '/pricing/', '/temp', '/slash/' ) ) );
	$was = $all();
	$say( redirect_night() );
	same( 'spread: only this one is switched off, and no new address is another one', array( $was, array( '1', '1', '1', '1', '1', '1', '1', '1', '1', '0' ) ), array( $all(), $all( 'active' ) ) );
	same( 'spread: one line for one redirect', array( 'In the list of redirects: 1 redirect went in a circle and is off now.', array( 10 ) ), array( $last()['message'], $last()['new']['ids'] ) );
	same( 'spread: the others have no problem any more', array_fill( 0, 10, '' ), $all( 'fault' ) );
	same( 'spread: every address opens', array( '200 /pricing/', '200 /pricing/', '200 /services/', '200 /services/', '200 /services/?utm_campaign=x' ), array_map( 'redirect_end', array( '/temp', '/noslash', '/a/b/c/', '/promo?utm_source=fb', '/services' ) ) );
	$was = $last()['key'];
	redirect_night();
	same( 'spread: and the next night has nothing to do', $was, $last()['key'] );
	// As 1.5.0 has it: nothing is "track".
	$list[9]['query'] = 'exact';
	redirect_rows( $list, $some );
	$was = array( $all(), $all( 'active' ) );
	redirect_night();
	same( 'spread: with exact ones nothing is changed at all', array( $was, false ), array( array( $all(), $all( 'active' ) ), $last() ) );

	// A page that goes in a circle by itself, as with a wrong setting for https: no redirect has a part in it.
	$here = static function ( $n ) {
		return array_map( static function ( $i ) {
			return array( 'old' => "/x$i/", 'new' => "/m$i/" );
		}, range( 1, $n ) );
	};
	redirect_rows( $here( 8 ), $some );
	for ( $i = 1; $i < 9; $i++ ) {
		$GLOBALS['site']['pages'][ "/m$i/" ] = "https://www.example.com/m$i/";
	}
	$r = $say( redirect_night() );
	same( 'many: a website that goes in a circle switches nothing off', array( array_fill( 0, 8, '1' ), false, array( 'redirect-many' ), 1 ), array( $all( 'active' ), $last(), array_keys( $r ), preg_match( '~: 8$~', $r['redirect-many'] ) ) );

	redirect_rows( $here( 2 ), $some );
	$GLOBALS['site']['pages']['/m1/'] = 'https://www.example.com/m1/';
	same( 'many: one page that goes in a circle is the point of before', array( 'redirect-circle' => 'Redirects that go in a circle: 1' ), $say( redirect_night() ) );

	// The website sends everybody to one page for a night.
	foreach ( array( array( 5, 0 ), array( 4, 0 ), array( 3, 3 ) ) as $case ) {
		redirect_rows( $here( $case[0] ), $some );
		for ( $i = 1; $i < 9; $i++ ) {
			$GLOBALS['site']['pages'][ "/m$i/" ] = 'https://www.example.com/end/';
		}
		$r = redirect_night();
		same( "many: {$case[0]} at once, so {$case[1]} are changed", $case[1], count( array_keys( $all(), '/end/', true ) ) );
	}
	redirect_rows( array_merge( $here( 5 ), array( array( 'old' => '/fine/' ) ) ), $some );
	for ( $i = 1; $i < 6; $i++ ) {
		$GLOBALS['site']['pages'][ "/m$i/" ] = 'https://www.example.com/end/';
	}
	$r = redirect_night();
	$r = array_column( $r, null, 'id' );
	same( 'many: one point for the team, and no line in History', array( array( 'redirect-many' ), 'ask', 'team', 'Redirects that GuardNgin did not change, because they were too many at once: 5', false ), array( array_keys( $r ), $r['redirect-many']['status'], $r['redirect-many']['who'], $r['redirect-many']['title'], $last() ) );
	GuardNgin_Again::$now = true;
	$r                    = $say( redirect_look() );
	GuardNgin_Again::$now = false;
	same( 'many: it stays in the look of every hour', true, isset( $r['redirect-many'] ) );
	$r = $say( redirect_look() );
	same( 'many: and in the next night', array( true, '/m1/' ), array( isset( $r['redirect-many'] ), $all()[0] ) );
	for ( $i = 1; $i < 6; $i++ ) {
		$GLOBALS['site']['pages'][ "/m$i/" ] = 200;
	}
	same( 'many: the website is well again, and the point is gone', array( 'redirect-list' ), array_keys( $say( redirect_look() ) ) );
	// A long list: a tenth of it, and never more than twenty.
	$few = new ReflectionMethod( 'GuardNgin_Redirect_Care', 'few' );
	PHP_VERSION_ID < 80100 && $few->setAccessible( true );
	same( 'many: how many are a few', array( 3, 3, 3, 4, 20, 20 ), array_map( static function ( $n ) use ( $few ) {
		return $few->invoke( null, $n );
	}, array( 1, 30, 39, 40, 200, 5000 ) ) );

	// A new address is taken only when it is another page, and when nothing is lost.
	foreach ( array(
		'only a query'        => array( '/m1/', 'https://www.example.com/m1/?utm_source=old', '/m1/' ),
		'only the slash'      => array( '/about-us', 'https://www.example.com/about-us/', '/about-us' ),
		'it has a # part'     => array( '/m1/#top', 'https://www.example.com/end/', '/m1/#top' ),
		'the next one has it' => array( '/m1/', 'https://www.example.com/end/#top', '/m1/' ),
		'another page'        => array( '/m1/', 'https://www.example.com/end/?a=1', '/end/?a=1' ),
	) as $what => $case ) {
		redirect_rows( array( array( 'old' => '/x/', 'new' => $case[0] ) ), array_diff_key( $some, array( '/about-us/' => 1 ) ) );
		$GLOBALS['server'] = static function ( $url, $args ) use ( $case ) {
			$at = strtok( $case[0], '#' );
			return 'https://www.example.com' . $at === $url ? array( 'code' => 301, 'headers' => array( 'Location' => $case[1] ), 'body' => '' ) : array( 'code' => 200, 'headers' => array(), 'body' => '' );
		};
		redirect_night();
		same( "new address: $what", array( $case[2] ), $all() );
	}

	// A person adds one: those that lead to it go on, but not when it does not answer there.
	$add = static function ( $one, $row ) use ( $some, $l, $all ) {
		redirect_rows( array( $one ), $some );
		$l::insert( (object) ( $row + array( 'kind' => 'one', 'code' => 301, 'query' => 'any', 'strict' => 0, 'early' => 0, 'place' => 0, 'active' => 1, 'okay' => '', 'made' => 'hand', 'note' => '' ) ) );
		return $all()[0];
	};
	same( 'along: as before', '/end/', $add( array( 'old' => '/x/', 'new' => '/old/' ), array( 'old' => '/old', 'new' => '/end/' ) ) );
	same( 'along: not without its # part', '/old/#top', $add( array( 'old' => '/x/', 'new' => '/old/#top' ), array( 'old' => '/old/', 'new' => '/end/' ) ) );
	same( 'along: not for a new query', '/old/', $add( array( 'old' => '/x/', 'new' => '/old/' ), array( 'old' => '/old/', 'new' => '/old/?a=1' ) ) );
	same( 'along: not when the slash counts there', '/old/', $add( array( 'old' => '/x/', 'new' => '/old/' ), array( 'old' => '/old', 'new' => '/end/', 'strict' => 2 ) ) );
	same( 'along: not for a while only', '/old/', $add( array( 'old' => '/x/', 'new' => '/old/' ), array( 'old' => '/old/', 'new' => '/end/', 'code' => 302 ) ) );

	// Undo gives back only what GuardNgin left, and it changes no other one.
	redirect_rows( array( array( 'old' => '/x1/', 'new' => '/m1/' ), array( 'old' => '/x2/', 'new' => '/m2/' ), array( 'old' => '/x3/', 'new' => '/x1/' ) ), $some );
	$GLOBALS['site']['pages'] += array( '/m1/' => 'https://www.example.com/end/', '/m2/' => 'https://www.example.com/end/' );
	redirect_night();
	same( 'undo: all three, and History has all three', array( array( '/end/', '/end/', '/end/' ), array( 1, 2, 3 ) ), array( $all(), $last()['new']['ids'] ) );
	$GLOBALS['site']['pages']['/m1/'] = 200;
	same( 'undo: a person changes one', 'saved', GuardNgin_Redirect_Test::change( 2, array( 'new' => '/about-us/' ) )['code'] );
	$r = GuardNgin_Fixes::undo( $last()['key'] );
	same( 'undo: that one stays, and the sentence says so', array( array( '/m1/', '/about-us/', '/x1/' ), '2 redirects are as before. 1 was changed since then, so it stays as it is.' ), array( $all(), $r['message'] ) );
} );

group( 'redirect: visitors from advertisements', static function () {
	$m     = 'GuardNgin_Redirect_Move';
	$u     = 'https://www.example.com';
	$exact = array( 'match_data' => '{"source":{"flag_query":"exact"}}' );
	$is    = static function () {
		return $GLOBALS['wpdb']->get_col( 'SELECT query FROM wp_guardngin_redirects ORDER BY id' );
	};
	// Takes a list over. Redirection answers only without a query, or with the one that it asks for.
	$take  = static function ( $items, $pages = array(), $more = array() ) use ( $m, $u ) {
		redirect_new( $pages + array( '/' => 200, '/n1/' => 200, '/pricing/' => 200 ) );
		redirect_other( $items );
		$GLOBALS['site']['slash'] = true;
		$GLOBALS['site']['other'] = $more;
		foreach ( $items as $item ) {
			$item += array( 'url' => '/a/', 'action_data' => '/n1/', 'regex' => 0, 'status' => 'enabled' );
			if ( ! $item['regex'] && 'enabled' === $item['status'] ) {
				$old  = explode( '?', $item['url'] . '?' );
				$to   = array( 301, $u . $item['action_data'] );
				$also = isset( $item['match_data'] ) && strpos( $item['match_data'], 'trailing' ) ? $old[0] : rtrim( $old[0], '/' );
				$GLOBALS['site']['other'] += array( $old[0] . '?' . $old[1] => $to, $also . '?' . $old[1] => $to, $also . '/?' . $old[1] => $to );
			}
		}
		$r = $m::start( array() );
		while ( 'test' === $m::state()['phase'] ) {
			$r = $m::part();
		}
		return $r + array( 'ok' => false, 'message' => '' );
	};
	$r     = $take( array( $exact, array( 'url' => '/c/' ) ) );
	same( 'tags: only now, and only what was exact', array( true, array( 'track', 'any' ) ), array( $r['ok'], $is() ) );
	same( 'tags: the message says how many', 1, preg_match( '~Redirection is off\. 1 redirect works for visitors from advertisements too now \(gclid, utm_source and other such tags\)\. They found nothing there before\. GuardNgin tests~', $r['message'] ) );
	same( 'tags: the new address gets them, and another query still does not count', array( "301 $u/n1/?gclid=x", "301 $u/n1/?gclid=a%2Fb&utm_source=x", '404', '404' ), array_map( 'redirect_to', array( '/a/?gclid=x', '/a/?gclid=a%2Fb&utm_source=x', '/a/?y=1', '/a/?y=1&gclid=x' ) ) );
	$log = GuardNgin_Fixes::log();
	same( 'tags: Undo of the move', array( true, 'one', array() ), array( GuardNgin_Fixes::undo( end( $log )['key'] )['ok'], $m::here(), $is() ) );

	// The two of the review.
	$r = $take( array( array( 'url' => '/pricing', 'action_data' => '/pricing?utm_source=old' ) + $exact, array( 'url' => '/x/', 'action_data' => '/pricing/' ) ) );
	$w = array_map( 'redirect_end', array( '/pricing/', '/pricing', '/pricing/?gclid=9', '/x/' ) );
	redirect_night();
	same( 'tags: a page with a query as its new address', array( true, array( 'exact', 'any' ), array( '200 /pricing/?utm_source=old', '200 /pricing/?utm_source=old', '200 /pricing/?gclid=9', '200 /pricing/?utm_source=old' ), $w ), array( $r['ok'], $is(), $w, array_map( 'redirect_end', array( '/pricing/', '/pricing', '/pricing/?gclid=9', '/x/' ) ) ) );
	$r = $take( array( array( 'url' => '/promo' ) + $exact, array( 'url' => '/promo?utm_source=fb', 'action_data' => '/pricing/' ) + $exact ) );
	same( 'tags: two for one address', array( 'exact', 'exact', "301 $u/pricing/", '404' ), array_merge( $is(), array_map( 'redirect_to', array( '/promo?utm_source=fb', '/promo?gclid=1' ) ) ) );

	// Where it stays as it is in Redirection.
	$regex = array( 'regex' => 1, 'action_data' => '/n1/' );
	foreach ( array(
		'a query of its own'                  => array( array( array( 'url' => '/a/?b=1' ) + $exact ) ),
		'a new address with a query'          => array( array( array( 'action_data' => '/n1/?b=1' ) + $exact ) ),
		'the same page'                       => array( array( array( 'url' => '/N1', 'action_data' => '/n1/', 'match_data' => '{"source":{"flag_query":"exact","flag_case":false,"flag_trailing":false}}' ) ) ),
		'another one that is off'             => array( array( $exact, array( 'url' => '/A?x=1', 'status' => 'disabled' ) ) ),
		'a pattern for this address'          => array( array( $exact, array( 'url' => '^/a/\\?utm_source=fb$' ) + $regex ), array(), array( '/a/?utm_source=fb' => array( 301, "$u/n1/" ) ) ),
		'a pattern that is off'               => array( array( $exact, array( 'url' => '^/a/.*fb$', 'status' => 'disabled' ) + $regex ) ),
		'a page that these visitors see'      => array( array( $exact ), array( '/a/' => 200 ) ),
		'a new address that sends them back'  => array( array( array( 'action_data' => '/hop/' ) + $exact ), array( '/hop/' => "$u/a/?gclid=1" ) ),
		'a new address that does not open'    => array( array( array( 'action_data' => '/none/' ) + $exact ) ),
	) as $what => $case ) {
		$r = $take( ...$case );
		same( "tags: not for $what", array( 'exact', true ), array( $is()[0], $r['ok'] ) );
	}
	$take( array( $exact, array( 'url' => '^/(news|blog)/(\\d+)' ) + $regex ) );
	same( 'tags: a pattern for other addresses does no harm', 'track', $is()[0] );
	// PHP was killed between the change and the test of it.
	redirect_new( array( '/' => 200, '/n1/' => 200 ) );
	redirect_other( array( array( 'action_data' => '/none/' ) + $exact ) );
	$GLOBALS['site']['other'] = array( '/a/?' => array( 301, "$u/none/" ) );
	$m::start( array() );
	$GLOBALS['wpdb']->query( "UPDATE wp_guardngin_redirects SET query = 'track'" );
	$m::part();
	same( 'tags: killed in the middle, and tested again', 'exact', $is()[0] );
} );

group( 'redirect: the move', static function () {
	$m    = 'GuardNgin_Redirect_Move';
	$here = static function () {
		redirect_new( array( '/' => 200, '/n1/' => 200, '/page/' => 200 ) );
		redirect_other( array( array(), array( 'url' => '/page/' ), array( 'url' => '/o/', 'action_data' => 'https://other.test/' ), array( 'url' => '/off/', 'status' => 'disabled' ) ) );
		$u                           = 'https://www.example.com';
		$GLOBALS['site']['other']    = array( '/a/' => array( 301, "$u/n1/" ), '/page/' => array( 301, "$u/n1/" ), '/o/' => array( 301, 'https://other.test/' ) );
	};
	$run  = static function () use ( $m ) {
		do {
			$r = $m::part();
		} while ( in_array( $m::state()['phase'], array( 'test' ), true ) );
		return $r;
	};
	// Nothing in the list: nothing to take over, and nobody switches Redirection off for that.
	$here();
	$GLOBALS['wpdb']->query( 'DELETE FROM wp_redirection_items' );
	$r = $m::read();
	same( 'an empty list', array( 0, array(), false, true ), array( $r['all'], $r['stop'], $m::start( array() )['ok'], in_array( 'redirection/redirection.php', get_option( 'active_plugins' ), true ) ) );
	// The real database gives an empty list for an error too. That is no empty list.
	$here();
	$was             = $GLOBALS['wpdb'];
	$GLOBALS['wpdb'] = new class( $was ) {
		public $last_error = '';
		private $db;
		public function __construct( $db ) {
			$this->db = $db;
		}
		public function __get( $name ) {
			return $this->db->$name;
		}
		public function __call( $name, $args ) {
			$this->last_error = '';
			return $this->db->$name( ...$args );
		}
		public function get_results( $sql ) {
			$bad              = strpos( $sql, 'SELECT * FROM `wp_redirection_items`' ) === 0;
			$this->last_error = $bad ? 'Lock wait timeout' : '';
			return $bad ? array() : $this->db->get_results( $sql );
		}
	};
	$r               = $m::read();
	same( 'a list that cannot be read', array( null, 1, false, 0 ), array( $r['all'], count( $r['stop'] ), $m::start( array( 'other.test' ) )['ok'], (int) $was->get_var( 'SELECT COUNT(*) FROM wp_guardngin_redirects' ) ) );
	$GLOBALS['wpdb'] = $was;
	$here();
	same( 'the other website first', false, $m::start( array() )['ok'] );
	same( 'start', true, $m::start( array( 'other.test' ) )['ok'] );
	same( 'no visitor sees the copies', array( '301 https://www.example.com/n1/', 0 ), array( redirect_to( '/a/' ), GuardNgin_Redirects::state()['n'] ) );
	$r = $run();
	same( 'done', array( true, '', array() ), array( $r['ok'], $m::here(), get_option( 'active_plugins' ) ) );
	same( 'the same as before', array( '301 https://www.example.com/n1/', '301 https://www.example.com/n1/', '301 https://other.test/', '404' ), array_map( 'redirect_to', array( '/a/', '/page/', '/o/', '/off/' ) ) );
	same( 'only the one with a page stands in front', array( GuardNgin_Redirects::key( '/page' ) ), GuardNgin_Redirects::state()['early'] );
	same( 'visits came along', '3', GuardNgin_Redirect_List::get( 1 )->visits );
	redirect_add( '/mine/', '/n1/' );
	$log = GuardNgin_Fixes::log();
	$r   = GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'undo', array( true, 'one', 1, '301 https://www.example.com/n1/' ), array( $r['ok'], $m::here(), GuardNgin_Redirects::state()['n'], redirect_to( '/mine/' ) ) );

	// The tables of Redirection: who needs them, and when does the clean-up speak about them?
	$gone = static function () {
		return array_keys( GuardNgin_Check_Housekeeping::old_tables( array( 'wp_redirection_items', 'wp_yarpp_x' ), 'wp_', array() ) );
	};
	$here();
	same( 'tables: it is at work, whatever is in the folder of the plugins', array( 'wp_yarpp_x' ), $gone() );
	$m::start( array( 'other.test' ) );
	update_option( 'active_plugins', array() );
	same( 'tables: the move needs them', array( 'wp_yarpp_x' ), $gone() );
	same( 'tables: switched off in the middle, so the clean-up does not know them', false, GuardNgin_Clean_List::ready( 'redirection' ) );
	update_option( 'active_plugins', array( $m::PLUGIN ) );
	$ready = static function () {
		return array( GuardNgin_Clean_List::ready( 'redirection' ), GuardNgin_Clean_List::has_table( 'wp_redirection_items', 'wp_' ), GuardNgin_Clean_List::has_table( 'wp_redirection_logs', 'wp_' ) );
	};
	$tell = new ReflectionMethod( 'GuardNgin_Check_Housekeeping', 'say_gone' );
	PHP_VERSION_ID < 80100 && $tell->setAccessible( true );
	$say = static function ( $table ) use ( $tell ) {
		return false !== strpos( $tell->invoke( null, array( $table => array( 'rest', 'x' ) ) )[0]['detail'], 'To keep them, install that plugin again.' );
	};
	GuardNgin_Clean_List::$points = true;
	same( 'tables: before the end the clean-up does not know them', array( array( false, false, false ), false ), array( $ready(), redirect_gone( true ) ) );
	$run();
	// lane missing: Undo needs its list, so until the test is over nobody offers to delete it, also not when the plugin is deleted already.
	$prove = static function ( $time = null ) use ( $m ) {
		$GLOBALS['options'][ $m::STATE ]['proved'] = null === $time ? time() : $time;
	};
	$age = static function ( $days ) use ( $m ) {
		$GLOBALS['options'][ $m::STATE ]['time'] = time() - (int) ( $days * DAY_IN_SECONDS );
	};
	same( 'tables: not before the test', array( array( false, false, false ), false, array( 'wp_yarpp_x' ) ), array( $ready(), redirect_gone( true ), $gone() ) );
	$age( 3 );
	same( 'tables: not some days later', array( array( false, false, false ), false, array( 'wp_yarpp_x' ) ), array( $ready(), redirect_gone( true ), $gone() ) );
	$prove();
	same( 'tables: after it, and the plugin is deleted, it does', array( true, true, true ), $ready() );
	same( 'tables: with the plugin itself nothing is offered', array( false, true ), array( redirect_gone( false ), redirect_gone( true ) ) );
	same( 'tables: the other ones were always ready', true, GuardNgin_Clean_List::ready( 'yarpp' ) );
	// It was switched on again later, and somebody added a redirect there.
	$GLOBALS['wpdb']->query( "UPDATE wp_redirection_items SET url = '/later/' WHERE id = 4" );
	same( 'tables: its list is another one now, so it stays', array( false, false, false ), $ready() );
	same( 'tables: and the point says how to keep the redirects', array( true, false ), array( $say( 'wp_redirection_items' ), $say( 'wp_posts' ) ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_redirection_items SET url = '/off/' WHERE id = 4" );
	same( 'tables: and back', array( true, true, true ), $ready() );
	GuardNgin_Clean_List::$points = false;

	// lane 156: the old plugin goes by itself. Each of these alone stops it.
	$age( 15 );
	$every = static function () use ( $m ) {
		for ( $n = 0; '' === ( $is = $m::answers( $n ) ); $n++ ); // phpcs:ignore
		return array( $n, $is );
	};
	$moved = (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_guardngin_redirects WHERE active = 1 AND made = 'move'" );
	same( 'goes: everything is as on the day of the change', array( '', true, array( $moved, null ) ), array( $m::stays(), $moved > 1, $every() ) );
	same( 'goes: not more addresses than after the change', null, $m::answers( $m::LAST ) );
	$sql = static function ( $change, $back ) use ( $m ) {
		$GLOBALS['wpdb']->query( $change );
		$why = $m::stays();
		$GLOBALS['wpdb']->query( $back );
		return array( $why, $m::stays() );
	};
	$age( 0.01 );
	same( 'goes: on the same day too', '', $m::stays() );
	$prove( 0 );
	same( 'goes: not before the test', 'GuardNgin still tests its addresses', $m::stays() );
	$prove();
	$age( 15 );
	update_option( 'active_plugins', array( $m::PLUGIN ) );
	same( 'goes: somebody switched it on again', 'somebody switched it on again', $m::stays() );
	update_option( 'active_plugins', array() );
	$say_list = 'its list is another one than on ' . wp_date( 'j F Y', time() - 15 * DAY_IN_SECONDS ) . ', when GuardNgin took it over, or nobody can read it';
	same( 'goes: somebody changed a redirect there', array( $say_list, '' ), $sql( "UPDATE wp_redirection_items SET action_data = '/page/' WHERE id = 1", "UPDATE wp_redirection_items SET action_data = '/n1/' WHERE id = 1" ) );
	same( 'goes: one more redirect there', array( $say_list, '' ), $sql( "UPDATE wp_redirection_items SET url = '/later/' WHERE id = 4", "UPDATE wp_redirection_items SET url = '/off/' WHERE id = 4" ) );
	$ref = (int) $GLOBALS['wpdb']->get_var( "SELECT ref FROM wp_guardngin_redirects WHERE made = 'move' LIMIT 1" );
	$is  = $sql( "UPDATE wp_guardngin_redirects SET made = 'hand' WHERE ref = $ref AND made = 'move'", "UPDATE wp_guardngin_redirects SET made = 'move' WHERE ref = $ref AND made = 'hand'" );
	same( 'goes: a redirect is not in GuardNgin any more', array( true, '' ), array( 0 === strpos( $is[0], 'GuardNgin does not have these of its redirects: /' ), $is[1] ) );
	// One that does nothing there (off, or the second one for an address) is not missed here. One that works is.
	$idle = $GLOBALS['wpdb']->get_col( "SELECT ref FROM wp_guardngin_redirects WHERE made = 'move' AND active <> 1" );
	same( 'goes: there are some that do nothing', true, count( $idle ) > 0 );
	foreach ( $idle as $ref ) {
		same( "goes: somebody deleted $ref here, which did nothing", array( '', '' ), $sql( "UPDATE wp_guardngin_redirects SET made = 'hand' WHERE ref = $ref AND made = 'move'", "UPDATE wp_guardngin_redirects SET made = 'move' WHERE ref = $ref AND made = 'hand'" ) );
	}
	foreach ( $GLOBALS['wpdb']->get_col( "SELECT ref FROM wp_guardngin_redirects WHERE made = 'move' AND active = 1" ) as $ref ) {
		$is = $sql( "UPDATE wp_guardngin_redirects SET made = 'hand' WHERE ref = $ref AND made = 'move'", "UPDATE wp_guardngin_redirects SET made = 'move' WHERE ref = $ref AND made = 'hand'" );
		same( "goes: $ref works, so it keeps the plugin", array( true, '' ), array( 0 === strpos( $is[0], 'GuardNgin does not have these of its redirects: /' ), $is[1] ) );
	}
	$was    = $GLOBALS['wpdb'];
	$broken = static function ( $part ) use ( $was, $m ) {
		$GLOBALS['wpdb'] = new class( $was, $part ) {
			public $last_error = '';
			private $db;
			private $part;
			public function __construct( $db, $part ) {
				$this->db   = $db;
				$this->part = $part;
			}
			public function __get( $name ) {
				return $this->db->$name;
			}
			public function __call( $name, $args ) {
				$bad              = in_array( $name, array( 'get_results', 'get_col', 'get_var' ), true ) && false !== strpos( $args[0], $this->part );
				$this->last_error = $bad ? 'Lock wait timeout' : '';
				return $bad ? ( 'get_var' === $name ? null : array() ) : $this->db->$name( ...$args );
			}
		};
		$why             = $m::stays();
		$GLOBALS['wpdb'] = $was;
		return $why;
	};
	same( 'goes: nobody knows whether its table is there', $say_list, $broken( 'SHOW TABLES' ) );
	same( 'goes: nobody can read its list', true, '' !== $broken( 'FROM `wp_redirection_items`' ) );
	same( 'goes: nobody can read the list of GuardNgin', 'the lists of redirects cannot be read', $broken( 'SELECT ref FROM' ) );
	$is = $m::state();
	foreach ( array( 'one', 'test', 'stuck', 'undone', '' ) as $phase ) {
		$GLOBALS['options'][ $m::STATE ]['phase'] = $phase;
		same( "goes: not while the change is '$phase'", false, '' === $m::stays() );
	}
	$GLOBALS['options'][ $m::STATE ] = $is;
	// A visitor does not get there any more.
	$old               = $GLOBALS['server'];
	$GLOBALS['server'] = static function () {
		return array( 'code' => 404, 'headers' => array(), 'body' => '' );
	};
	same( 'goes: every address says "not found", with GuardNgin and without it', 1, preg_match( '~^/\S* answers 404 and not 301 to /n1/$|^/o/ answers 404 and not 301 to https://other\.test/$~D', $m::answers() ) );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 301, 'headers' => array( 'Location' => 'https://www.example.com/n1/', 'X-Redirect-By' => 'WordPress' ), 'body' => '' );
	};
	same( 'goes: WordPress guesses the address, and GuardNgin is not at work', true, '' !== $m::answers() );
	$GLOBALS['server'] = $old;
	same( 'goes: nobody can read the redirects', 'the list of redirects could not be read', ( static function () use ( $m, $was ) {
		$GLOBALS['wpdb'] = new class() {
			public $prefix     = 'wp_';
			public $last_error = 'Lock wait timeout';
			public function prepare( $q ) {
				return $q;
			}
			public function get_results() {
				return array();
			}
		};
		$why             = $m::answers();
		$GLOBALS['wpdb'] = $was;
		return $why;
	} )() );
	same( 'goes: and now it can go', array( '', array( $moved, null ) ), array( $m::stays(), $every() ) );
	$age( 14 );

	// Somebody deleted Redirection, and its list with it. Undo must not take the only one that is left.
	$log = GuardNgin_Fixes::log();
	$key = end( $log )['key'];
	$GLOBALS['wpdb']->query( 'DELETE FROM wp_redirection_items WHERE id > 1' );
	$GLOBALS['wpdb']->query( "UPDATE wp_redirection_items SET url = '/new-one/' WHERE id = 1" );
	$r = GuardNgin_Fixes::undo( $key );
	same( 'undo: its list is another one now', array( false, '', '301 https://www.example.com/n1/' ), array( $r['ok'], $m::here(), redirect_to( '/a/' ) ) );
	$GLOBALS['wpdb']->query( 'DROP TABLE wp_redirection_items' );
	$age( 14 );
	$r = GuardNgin_Fixes::undo( $key );
	same( 'tables: without its list there is nothing to lose', true, GuardNgin_Clean_List::ready( 'redirection' ) );
	same( 'undo: its list is gone', array( false, '', '301 https://www.example.com/n1/', 'The list of Redirection is not there any more' ), array( $r['ok'], $m::here(), redirect_to( '/a/' ), strtok( $r['message'], ',' ) ) );
	$here();
	$m::start( array( 'other.test' ) );
	$run();
	$log = GuardNgin_Fixes::log();
	$GLOBALS['wpdb']->query( "DELETE FROM wp_redirection_items WHERE url = '/a/'" );
	$r = GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'tables: after Undo the clean-up does not know them', false, GuardNgin_Redirect_Move::over() );
	same( 'undo: one that Redirection does not have any more stays here', array( true, 'one', '1', true ), array( $r['ok'], $m::here(), $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_guardngin_redirects' ), false !== strpos( $r['message'], ' redirects that came from it are gone here. 1 that Redirection does not have any more stays here.' ) ) );

	// Its folder is deleted by FTP while it is on: WordPress still has it in the list, but it is not at work.
	$here();
	$m::start( array( 'other.test' ) );
	$run();
	$log  = GuardNgin_Fixes::log();
	$file = WP_PLUGIN_DIR . '/' . $m::PLUGIN;
	update_option( 'active_plugins', array( $m::PLUGIN ) );
	rename( $file, "$file.away" );
	$r = GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'deleted by FTP while it is on: Undo keeps the redirects', array( '', false, '3' ), array( $m::here(), $r['ok'], $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_guardngin_redirects WHERE active = 1" ) ) );
	rename( "$file.away", $file );
	same( 'its folder is back', 'one', $m::here() );

	// Nobody looks at the page: the timer goes on, when it is the turn of this website.
	$here();
	$m::start( array( 'other.test' ) );
	GuardNgin_Lock::leave_pool();
	GuardNgin_Lock::pool();
	$pool = new ReflectionProperty( 'GuardNgin_Lock', 'pool' );
	PHP_VERSION_ID < 80100 && $pool->setAccessible( true );
	$hold = $pool->getValue();
	rewind( $hold );
	fwrite( $hold, sprintf( '%010d|%s', 0, 'another website of this server' ) );
	fflush( $hold );
	$pool->setValue( null, null ); // From now on another PHP has it.
	unset( $GLOBALS['cron'][ $m::TIMER ] );
	$m::on();
	same( 'timer: another website of this server works, so it waits', array( 0, true, 'one' ), array( $m::state()['done'], isset( $GLOBALS['cron'][ $m::TIMER ] ), $m::here() ) );
	flock( $hold, LOCK_UN );
	fclose( $hold );
	$GLOBALS['site']['asked'] = array();
	$m::on();
	same( 'timer: then it goes on to the end', array( '', '301 https://www.example.com/n1/', 0, true ), array( $m::here(), redirect_to( '/a/' ), $m::state()['proved'], isset( $GLOBALS['cron'][ $m::TIMER ] ) ) );
	$m::on();
	same( 'timer: and then every address is asked once more', array( true, '', false ), array( $m::state()['proved'] > 0, $m::stays(), isset( $GLOBALS['cron'][ $m::TIMER ] ) ) );
	// A long list: the next piece comes at once, and when nothing went on, in some minutes.
	$here();
	$m::start( array( 'other.test' ) );
	$clock = new ReflectionProperty( 'GuardNgin_Job', 'clock' );
	PHP_VERSION_ID < 80100 && $clock->setAccessible( true );
	$GLOBALS['cron']    = array();
	$server             = $GLOBALS['server'];
	$GLOBALS['server']  = static function ( $url, $args = array() ) use ( $server, $clock ) {
		$clock->setValue( null, array( microtime( true ) - GuardNgin_Job::HARD, 10 ) ); // The time of this request is over.
		return $server( $url, $args );
	};
	$m::on();
	$is = array( $m::state()['phase'], $m::state()['done'] > 0, $GLOBALS['cron'][ $m::TIMER ] - time() <= GuardNgin_Schedule::BREATH );
	same( 'timer: the next piece is due soon', array( 'test', true, true ), $is );
	$GLOBALS['server'] = $server;
	$lock              = GuardNgin_Lock::take();
	$GLOBALS['cron']   = array();
	$m::on();
	GuardNgin_Lock::give( $lock );
	same( 'timer: a person is at work, so it comes in some minutes', true, $GLOBALS['cron'][ $m::TIMER ] - time() > 60 );
	$m::stop();
	GuardNgin_Lock::leave_pool();

	$here();
	$GLOBALS['site']['other']['/a/'][1] = 'https://www.example.com/page/';
	$m::start( array( 'other.test' ) );
	$run();
	$is = $m::state();
	same( 'one answers in another way: nothing is switched', array( 'stuck', 1, '/a/', 'one', 0 ), array( $is['phase'], $is['nbad'], $is['bad'][0][0], $m::here(), GuardNgin_Redirects::state()['n'] ) );

	$here();
	$m::start( array( 'other.test' ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_redirection_items SET action_data = '/page/' WHERE id = 1" );
	$run();
	same( 'somebody changed Redirection in between', array( 'stuck', 0 ), array( $m::state()['phase'], (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_guardngin_redirects' ) ) );

	// Killed right after the copies are on, and Redirection too.
	$here();
	$m::start( array( 'other.test' ) );
	$GLOBALS['wpdb']->kill = "SELECT COUNT(*) n, SUM(kind = 'regex')";
	$run();
	same( 'killed: a visitor gets there', '301 https://www.example.com/n1/', redirect_to( '/a/' ) );
	GuardNgin_Fixes::finish_open();
	same( 'the next request ends it', array( '', '301 https://www.example.com/n1/', '404' ), array( $m::here(), redirect_to( '/a/' ), redirect_to( '/off/' ) ) );

	// The website is different after the change: Redirection comes back.
	$here();
	$m::start( array( 'other.test' ) );
	$old                     = $GLOBALS['server'];
	$GLOBALS['server']       = static function ( $url, $args ) use ( $old, $m ) {
		return '' === $m::here() && empty( $args['headers'] ) ? array( 'code' => 500, 'headers' => array(), 'body' => '' ) : $old( $url, $args );
	};
	$r                       = $run();
	$GLOBALS['server']       = $old;
	same( 'back', array( false, 'one', 0, 'stuck', '301 https://www.example.com/n1/' ), array( $r['ok'], $m::here(), GuardNgin_Redirects::state()['n'], $m::state()['phase'], redirect_to( '/a/' ) ) );

	// Somebody switches another plugin off in the same moment. WordPress writes the whole list, so it would come back.
	$on   = static function ( ...$list ) {
		update_option( 'active_plugins', $list );
		GuardNgin_Plugin_List::begin();
	};
	$away = static function ( $file ) {
		$GLOBALS['hooks']['deactivated_plugin'] = array();
		add_action( 'deactivated_plugin', static function () use ( $file ) {
			$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( $file ) ) );
		} );
	};
	$here();
	$on( GUARDNGIN_BASENAME, 'x/x.php', $m::PLUGIN );
	$m::start( array( 'other.test' ) );
	$away( 'x/x.php' );
	$r = $run();
	same( 'another plugin goes off in the same moment: it stays off', array( true, array( GUARDNGIN_BASENAME ) ), array( $r['ok'], get_option( 'active_plugins' ) ) );

	// GuardNgin itself: then nobody would answer for the old addresses.
	$here();
	$on( GUARDNGIN_BASENAME, $m::PLUGIN );
	$m::start( array( 'other.test' ) );
	$away( GUARDNGIN_BASENAME );
	$r = $run();
	same( 'GuardNgin goes off in the same moment: Redirection is on again', array( false, array( $m::PLUGIN ), 0, 1 ), array( $r['ok'], get_option( 'active_plugins' ), GuardNgin_Redirects::state()['n'], substr_count( $r['message'], 'GuardNgin itself was switched off in the meantime.' ) ) );
	$GLOBALS['hooks']['deactivated_plugin'] = array();

	// PHP was killed in the middle, and then GuardNgin is switched off. WordPress writes its list after that, as it was before.
	$here();
	$on( GUARDNGIN_BASENAME, $m::PLUGIN );
	$m::start( array( 'other.test' ) );
	redirect_killed( $run, "SELECT COUNT(*) n, SUM(kind = 'regex')" );
	$on( GUARDNGIN_BASENAME ); // Redirection was off already.
	$GLOBALS['doing'] = 'deactivate_' . GUARDNGIN_BASENAME;
	same( 'GuardNgin is switched off after a kill: something is left to do', true, $m::release() );
	GuardNgin_Fixes::finish_open();
	unset( $GLOBALS['doing'] );
	update_option( 'active_plugins', array() );
	$m::leave();
	same( 'Redirection is on, and the copies wait', array( array( $m::PLUGIN ), 0, false ), array( get_option( 'active_plugins' ), GuardNgin_Redirects::state()['n'], $m::release() ) );
	$m::leave();
	same( 'it is on already: once in the list', array( $m::PLUGIN ), get_option( 'active_plugins' ) );
	$here();
	$on( GUARDNGIN_BASENAME, $m::PLUGIN );
	$m::start( array( 'other.test' ) );
	redirect_killed( $run, "SELECT COUNT(*) n, SUM(kind = 'regex')" );
	$on(); // The lock of the PHP that died is still there, so finish_open() did not come.
	$m::leave();
	same( 'the lock is still there: Redirection is on too', 'one', $m::here() );
	$on( GUARDNGIN_BASENAME, $m::PLUGIN );
	GuardNgin_Fixes::finish_open();
	same( 'GuardNgin is on again: it ends the change', array( '', array( GUARDNGIN_BASENAME ), 'done', '301 https://www.example.com/n1/' ), array( $m::here(), get_option( 'active_plugins' ), $m::state()['phase'], redirect_to( '/a/' ) ) );

	// 1.6.0: a change of the cache plugin is open. Every fix waits for it, and nothing is lost.
	$here();
	$m::start( array( 'other.test' ) );
	$GLOBALS['options'][ GuardNgin_Cache_Swap::STATE ] = GuardNgin_Sealed::sealed( GuardNgin_Cache_Swap::STATE, array( 'stage' => 'bare', 'time' => time(), 'end' => 0, 'ok' => false, 'undo' => false, 'old' => array() ) );
	$r = $run();
	$r = isset( $r['message'] ) ? $r : $m::part();
	same( 'another work is open: it waits', array( false, 'ready', 'one', 1, array() ), array( $r['ok'], $m::state()['phase'], $m::here(), substr_count( $r['message'], 'Nothing was changed.' ), GuardNgin_Fixes::log() ) );
	unset( $GLOBALS['options'][ GuardNgin_Cache_Swap::STATE ] );
	$r = $m::part();
	same( 'then it goes on', array( true, 'done', '' ), array( $r['ok'], $m::state()['phase'], $m::here() ) );
} );

// lane 156.
group( 'redirect: the test after the change', static function () {
	$m    = 'GuardNgin_Redirect_Move';
	$u    = 'https://www.example.com';
	$here = static function () use ( $u ) {
		redirect_new( array( '/' => 200, '/n1/' => 200, '/page/' => 200, '/only/' => 200 ) );
		redirect_other( array( array(), array( 'url' => '/b/' ), array( 'url' => '/only/', 'match_type' => 'page', 'action_data' => serialize( array( 'page' => '404', 'url' => '/n1/' ) ) ), array( 'url' => '^/p/(\\d+)', 'regex' => 1 ) ) );
		$GLOBALS['site']['other'] = array( '/a/' => array( 301, "$u/n1/" ), '/b/' => array( 301, "$u/n1/" ), '/p/1' => array( 301, "$u/n1/" ), '/p/11' => array( 301, "$u/n1/" ) );
	};
	$run  = static function () use ( $m ) {
		$r = $m::start( array() );
		for ( $n = 0; $n < 20 && in_array( $m::state()['phase'], array( 'test', 'ready' ), true ); $n++ ) {
			$r = $m::part();
		}
		return $r;
	};
	$bend = static function ( $how ) {
		$old               = $GLOBALS['server'];
		$GLOBALS['server'] = static function ( $url, $args ) use ( $old, $how ) {
			$r = $how( $url, $args );
			return null === $r ? $old( $url, $args ) : $r;
		};
		return $old;
	};
	$line = static function () {
		foreach ( array_reverse( GuardNgin_Fixes::log() ) as $one ) {
			if ( 'redirect-move' === $one['fix'] ) {
				return $one;
			}
		}
	};
	$here();
	$r   = $run();
	$all = get_option( $m::BEFORE );
	same( 'after: taken over, with the answers from before', array( true, 4, array( 200, 301, 301, 301 ) ), array( $r['ok'], count( $all ), ( static function ( $codes ) {
		sort( $codes );
		return $codes;
	} )( array_column( $all, 'code' ) ) ) );
	same( 'after: no address of a visitor is kept', false, strpos( wp_json_encode( $all ), '/p/' ) );
	$time = $m::since();
	$m::on();
	same( 'after: all are right, also a page that Redirection lets open', array( true, '', $time ), array( $m::state()['proved'] > 0, $m::stays(), $m::since() ) );

	// One answers in another way, and GuardNgin itself does not know that it is wrong: only the answer from before says so.
	$here();
	$run();
	$old = $bend( static function ( $url ) use ( $u ) {
		return false !== strpos( $url, '/b/' ) ? array( 'code' => 301, 'headers' => array( 'Location' => "$u/page/", 'X-Redirect-By' => 'GuardNgin' ), 'body' => '' ) : null;
	} );
	$m::on();
	$GLOBALS['server'] = $old;
	$is                = $m::state();
	same( 'after: one is wrong, so Redirection is on again', array( 'one', 'stuck', 0, 0, "301 $u/n1/" ), array( $m::here(), $is['phase'], $m::since(), GuardNgin_Redirects::state()['n'], redirect_to( '/b/' ) ) );
	same( 'after: the address is named, and History has it', array( 1, true, true ), array( preg_match( '~^After the change /b/ answers 301 to /page/ and not 301 to /n1/~', $is['why'] ), ! empty( $line()['undone'] ), false !== strpos( wp_json_encode( GuardNgin_Events::all() ), 'The plugin Redirection is on again' ) ) );
	same( 'after: no timer is left', false, isset( $GLOBALS['cron'][ $m::TIMER ] ) );
	// What the switch itself saw.
	$here();
	$run();
	$own = null;
	$GLOBALS['on_activate'] = static function () use ( &$own ) {
		$own = GuardNgin_Events::is_own();
	};
	$GLOBALS['options'][ $m::STATE ]['wrong'] = 'After the change /b/ answers 404.';
	$m::on();
	$GLOBALS['on_activate'] = null;
	same( 'after: it is the own work of GuardNgin, so nobody is warned', array( 'one', true ), array( $m::here(), $own ) );

	// The plugin is deleted: Undo of the takeover changes nothing and says what comes first.
	$here();
	$run();
	$dir = dirname( WP_PLUGIN_DIR . '/' . $m::PLUGIN );
	rename( $dir, "$dir-away" );
	$r = GuardNgin_Fixes::undo( $line()['key'] );
	rename( "$dir-away", $dir );
	same( 'undo: the plugin is deleted, so that one comes first', array( false, 1, '', "301 $u/n1/" ), array( $r['ok'], substr_count( $r['message'], 'Undo its deletion first' ), $m::here(), redirect_to( '/b/' ) ) );

	// PHP was killed when Redirection was on again, and the copies were on too.
	$here();
	$run();
	$GLOBALS['options'][ $m::STATE ]['wrong'] = 'After the change /b/ answers 404.';
	update_option( 'active_plugins', array( $m::PLUGIN ) );
	$m::on();
	same( 'after: killed on the way back, and the next piece ends it', array( 'one', 'stuck', '', 0, true ), array( $m::here(), $m::state()['phase'], $m::state()['wrong'], GuardNgin_Redirects::state()['n'], ! empty( $line()['undone'] ) ) );

	// A busy server and a database without an answer are no wrong redirect.
	$here();
	$run();
	$old = $bend( static function ( $url ) {
		return false !== strpos( $url, '/b/' ) ? array( 'code' => 503, 'headers' => array(), 'body' => '' ) : null;
	} );
	$m::on();
	same( 'after: it was not the first of this piece, so it had not the whole time and does not count', array( true, 0 ), array( $m::state()['at'] > 0, $m::state()['dumb'] ) ); // lane 156
	$m::on();
	$is = $m::state();
	same( 'after: the server is busy, so it is asked again later', array( '', 'done', 1, 0, true ), array( $m::here(), $is['phase'], $is['dumb'], $is['proved'], $GLOBALS['cron'][ $m::TIMER ] > time() + 60 ) );
	$m::on();
	same( 'after: and once more', array( '', 2 ), array( $m::here(), $m::state()['dumb'] ) );
	$GLOBALS['server'] = $old;
	$m::on();
	same( 'after: it was only busy', array( '', true, 0 ), array( $m::here(), $m::state()['proved'] > 0, $m::state()['dumb'] ) );
	$here();
	$run();
	$bend( static function ( $url ) {
		return false !== strpos( $url, '/b/' ) ? array( 'code' => 503, 'headers' => array(), 'body' => '' ) : null;
	} );
	$m::on();
	$m::on();
	$m::on();
	$m::on();
	same( 'after: three times no good answer, so Redirection is on again', 'one', $m::here() );

	// Somebody switched it on again in the middle.
	$here();
	$run();
	update_option( 'active_plugins', array( $m::PLUGIN ) );
	$m::on();
	same( 'after: a person switched it on, so nothing is done', array( 'done', 0, false, 'somebody switched it on again' ), array( $m::state()['phase'], $m::state()['proved'], isset( $GLOBALS['cron'][ $m::TIMER ] ), $m::stays() ) );

	// A person changes one of them in between: that is no mistake.
	$here();
	$run();
	$id = (int) $GLOBALS['wpdb']->get_var( "SELECT id FROM wp_guardngin_redirects WHERE old = '/b/'" );
	GuardNgin_Redirect_Test::change( $id, array( 'new' => '/page/' ) );
	$m::on();
	same( 'after: a person changed one, and that is right', array( '', true ), array( $m::here(), $m::state()['proved'] > 0 ) );

	// Taken over by an older version: there are no answers from before.
	$here();
	$run();
	delete_option( $m::BEFORE );
	$m::on();
	same( 'after: an older version took it over, and all are right', '', $m::stays() );
	$here();
	$run();
	delete_option( $m::BEFORE );
	$old = $bend( static function ( $url ) {
		return false !== strpos( $url, '/b/' ) ? array( 'code' => 404, 'headers' => array(), 'body' => '' ) : null;
	} );
	$m::on();
	same( 'after: an older version, and one is wrong: nothing is switched, and it stays', array( '', 'done', '/b/ answers 404 and not 301 to /n1/', false ), array( $m::here(), $m::state()['phase'], $m::stays(), isset( $GLOBALS['cron'][ $m::TIMER ] ) ) );
	// Up to 200 questions are not asked in every check. After a week they are, or when somebody changed one of these redirects.
	$next = static function () use ( $m ) {
		GuardNgin_Redirect_Auto::point( true, '' );
		$is = (bool) wp_next_scheduled( $m::TIMER );
		wp_clear_scheduled_hook( $m::TIMER );
		return $is;
	};
	same( 'after: an older version, and one is wrong: the next check does not ask all of them again', false, $next() );
	$was = $m::state();
	GuardNgin_Redirect_List::change( static function () {
		$GLOBALS['wpdb']->query( 'UPDATE `' . GuardNgin_Redirects::table() . "` SET new = '/page/' WHERE old = '/b/'" );
	} );
	same( 'after: somebody changed that redirect, so it does', array( true, 0 ), array( $next(), $m::state()['at'] ) );
	$GLOBALS['options'][ $m::STATE ]         = $was;
	$GLOBALS['options'][ $m::STATE ]['rest'] = strtr( $was['rest'], array( strtok( $was['rest'], '/' ) => time() - 8 * DAY_IN_SECONDS ) );
	GuardNgin_Redirect_List::change( static function () {
		$GLOBALS['wpdb']->query( 'UPDATE `' . GuardNgin_Redirects::table() . "` SET new = '/n1/' WHERE old = '/b/'" );
	} );
	same( 'after: and after a week', true, $next() );
	$GLOBALS['server'] = $old;
	$m::on();
	same( 'after: now it is right again', array( '', '' ), array( $m::stays(), $m::state()['why'] ) );
	$m::doubt();
	same( 'after: an address was wrong when the plugin was about to go', array( 'GuardNgin still tests its addresses', true ), array( $m::stays(), isset( $GLOBALS['cron'][ $m::TIMER ] ) ) );

	// Settings of Redirection that are for the whole website: they would go with the plugin, and nobody would know.
	foreach ( array( 'https' => true, 'preferred_domain' => 'www', 'headers' => array( array( 'headerName' => 'X-Frame-Options' ) ), 'flag_case' => false ) as $name => $value ) {
		$here();
		$m::start( array() );
		$GLOBALS['options']['redirection_options'][ $name ] = $value;
		$m::part();
		same( "settings: $name changed during the test, so nothing is switched", array( 'one', 'stuck', 0 ), array( $m::here(), $m::state()['phase'], GuardNgin_Redirects::state()['n'] ) );
	}
	$here();
	$m::start( array() );
	$GLOBALS['options'][ $m::STATE ]['phase']         = 'ready';
	$GLOBALS['options']['redirection_options']['https'] = true;
	$GLOBALS['options'][ $m::STATE ]['sum']           = $m::sum(); // Only the switch itself can see it now.
	$r = $m::go();
	same( 'settings: the switch looks itself', array( false, 'one', 1 ), array( $r['ok'], $m::here(), substr_count( $r['message'], 'from http to https' ) ) );
	$r = $m::finish( array(), array( 'redirects' => 4 ), false );
	same( 'settings: also when PHP was stopped in the middle of it', array( false, 'one', 'stuck' ), array( $r['ok'], $m::here(), $m::state()['phase'] ) );
	$here();
	$run();
	$m::on();
	$is                                                 = $m::stays();
	$GLOBALS['options']['redirection_options']['https'] = true;
	same( 'settings: after the change the plugin stays, and says why', array( '', 'a setting of it is for the whole website, and GuardNgin does not do that: Redirection sends every visitor from http to https' ), array( $is, $m::stays() ) );
	$GLOBALS['options']['redirection_options']['https'] = false;
	$GLOBALS['options'][ $m::STATE ]['sum']             = explode( '/', $m::sum() )[0];
	same( 'settings: a takeover by an older version counts as before', array( true, '' ), array( $m::over(), $m::stays() ) );

	// Not more than 200, and the rest is not asked.
	$here();
	$items = array();
	for ( $i = 1; $i <= 210; $i++ ) {
		$items[]                              = array( 'url' => "/r$i/" );
		$GLOBALS['site']['other'][ "/r$i/" ] = array( 301, "$u/n1/" );
	}
	$site = $GLOBALS['site']['other'];
	redirect_other( $items );
	$GLOBALS['site']['other'] = $site;
	$run();
	same( 'after: answers are kept for 200', 200, count( array_filter( get_option( $m::BEFORE ) ) ) );
	for ( $i = 0; $i < 50 && ! $m::state()['proved']; $i++ ) {
		$m::on();
	}
	same( 'after: and 200 are asked', array( true, 200 ), array( $m::state()['proved'] > 0, $m::state()['at'] ) );
} );

// lane 156.
group( 'redirect: taken over without a click', static function () {
	$m    = 'GuardNgin_Redirect_Move';
	$u    = 'https://www.example.com';
	$here = static function ( $items = array( array(), array( 'url' => '/b/' ) ), $set = array() ) use ( $u ) {
		redirect_new( array( '/' => 200, '/n1/' => 200 ) );
		redirect_other( $items, $set );
		$GLOBALS['site']['other'] = array( '/a/' => array( 301, "$u/n1/" ), '/b/' => array( 301, "$u/n1/" ), '/o/' => array( 301, 'https://other.test/' ) );
	};
	$say  = static function ( $timer = true, $alarm = '' ) {
		$r = GuardNgin_Redirect_Auto::point( $timer, $alarm );
		return $r ? array( $r['status'], $r['title'] ) : null;
	};
	$end  = static function () use ( $m ) {
		for ( $n = 0; $n < 20 && wp_next_scheduled( $m::TIMER ); $n++ ) {
			$m::on();
		}
		return array( $m::here(), $m::state()['phase'], $m::state()['proved'] > 0 );
	};
	$runs = array( 'info', 'GuardNgin is taking over the redirects of the plugin Redirection' );
	$soon = array( 'ok', 'GuardNgin takes over the redirects of the plugin Redirection by itself' );
	$here();
	same( 'auto: a person presses Check: it is only said', array( $soon, '' ), array( $say( false ), $m::state()['phase'] ) );
	same( 'auto: a sign of a break-in: not now', array( $soon, '' ), array( $say( true, 'Look at the files first.' ), $m::state()['phase'] ) );
	same( 'auto: the timer begins', array( $runs, 'test', 'automatic' ), array( $say(), $m::state()['phase'], $m::state()['by'] ) );
	same( 'auto: the next check only tells', $runs, $say() );
	same( 'auto: to the end without a click', array( array( '', 'done', true ), "301 $u/n1/", '' ), array( $end(), redirect_to( '/a/' ), $m::stays() ) );
	same( 'auto: and then it says nothing more', null, $say() );

	// Undo of the deletion: both are taken back.
	same( 'auto: Undo brings all of it back', array( ' It is switched on and does the redirects again, as before.', 'one', 'undone', '0' ), array( GuardNgin_Redirect_Auto::back(), $m::here(), $m::state()['phase'], $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_guardngin_redirects' ) ) );
	same( 'auto: and it is not taken over again', array( null, 'undone' ), array( $say(), $m::state()['phase'] ) );
	// PHP was stopped in the middle of Undo: both lists are on, or Redirection is not even on yet. The next check brings Undo to its end.
	foreach ( array( 'both are on' => true, 'before it is on' => false ) as $when => $on ) {
		foreach ( array( 'check', 'Undo of the deletion' ) as $who ) {
			$here();
			$say();
			$end();
			$GLOBALS['options'][ $m::STATE ]['undoing'] = 1;
			$on && update_option( 'active_plugins', array( $m::PLUGIN ) );
			$is = array( '' !== $m::stays(), 'check' === $who ? $say() : GuardNgin_Redirect_Auto::back() );
			same( "auto: Undo was stopped, $when, and the $who goes on", array( array( true, 'check' === $who ? null : ' It is switched on and does the redirects again, as before.' ), 'one', 'undone', '0' ), array( $is, $m::here(), $m::state()['phase'], $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM `' . GuardNgin_Redirects::table() . "` WHERE made = 'move'" ) ) );
			same( "auto: $when, $who: and nothing begins again", array( null, 'undone' ), array( $say(), $m::state()['phase'] ) );
		}
	}
	// And Undo itself writes down that it has begun, before it changes anything.
	$here();
	$say();
	$end();
	$GLOBALS['options']['active_plugins'] = array();
	$is = null;
	add_filter( 'pre_update_option_active_plugins', $see = static function ( $v ) use ( $m, &$is ) {
		$is = $m::state()['undoing'];
		return $v;
	} );
	$m::undo();
	remove_filter( 'pre_update_option_active_plugins', $see );
	same( 'auto: Undo is written down first', array( 1, 'undone', 0 ), array( $is, $m::state()['phase'], $m::state()['undoing'] ) );
	// PHP ends right before a note is written: with the old note, and never without any.
	$kill = static function ( $phase, $do ) use ( $m ) {
		$f = static function ( $v ) use ( $phase ) {
			if ( is_array( $v ) && $phase === $v['phase'] ) {
				throw new Error( 'killed' );
			}
			return $v;
		};
		add_filter( 'pre_update_option_' . $m::STATE, $f );
		try {
			$do();
			$r = 'not killed';
		} catch ( Error $e ) {
			$r = $e->getMessage();
		}
		remove_filter( 'pre_update_option_' . $m::STATE, $f );
		return $r;
	};
	$line = static function () {
		$all = array_filter( GuardNgin_Fixes::log(), static function ( $l ) {
			return 'redirect-move' === $l['fix'] && $l['ok'];
		} );
		return (bool) end( $all )['undone'];
	};
	foreach ( array( 'all are in Redirection' => 0, 'one is not in Redirection any more' => 1, 'none of the rest is' => 2 ) as $when => $left ) {
		$here();
		$say();
		$end();
		if ( $left ) {
			$GLOBALS['wpdb']->query( "DELETE FROM wp_redirection_items WHERE url = '/b/'" );
		}
		same( "auto: Undo, killed before its end, $when", array( 'killed', 'done', 1, 'one' ), array( $kill( 'undone', array( $m, 'undo' ) ), $m::state()['phase'], $m::state()['undoing'], $m::here() ) );
		if ( 2 === $left ) { // The person presses it again.
			$r = $m::undo();
			same( 'auto: Undo again after a kill says what is true', array( true, true ), array( $r['ok'], false !== strpos( $r['message'], 'has its list as before. The redirects that came from it are gone here. 1 that' ) ) );
		}
		same( "auto: and the next check ends it, $when", array( null, 'undone', 'one', min( 1, $left ), true ), array( $say(), $m::state()['phase'], $m::here(), (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_guardngin_redirects' ), $line() ) );
		same( "auto: and nothing begins again, $when", array( null, 'undone' ), array( $say(), $m::state()['phase'] ) );
	}
	$here();
	$say();
	$end();
	$m::undo();
	same( 'auto: killed right before History was told: the next check does it', array( false, null, true ), array( $line(), $say(), $line() ) );
	$here();
	$say();
	same( 'auto: Stop, killed before its note', array( 'killed', 'test', 'automatic' ), array( $kill( 'stopped', array( $m, 'stop' ) ), $m::state()['phase'], $m::state()['by'] ) );
	$here();
	$say();
	$GLOBALS['wpdb']->query( "UPDATE wp_redirection_items SET action_data = '/other/' WHERE url = '/b/'" );
	same( 'auto: another list in the test, killed before its note', array( 'killed', 'test' ), array( $kill( 'stuck', array( $m, 'part' ) ), $m::state()['phase'] ) );

	// Killed right after the note of Stop: the copies and the timer are still there. The timer takes them away, and so does a new start.
	foreach ( array( 'the timer', 'a person who starts again' ) as $who ) {
		$here();
		$say();
		$f = static function () {
			throw new Error( 'killed' );
		};
		add_action( 'update_option_' . $m::STATE, $f );
		try {
			$m::stop();
		} catch ( Error $e ) {
			unset( $e );
		}
		remove_filter( 'update_option_' . $m::STATE, $f );
		$copies = static function () {
			return (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_guardngin_redirects' );
		};
		same( "auto: Stop, killed after its note, before $who", array( 'stopped', 2, true, 'stopped', 2 ), array( $m::state()['phase'], $copies(), (bool) wp_next_scheduled( $m::TIMER ), $m::part()['phase'], $copies() ) );
		if ( 'the timer' === $who ) {
			$m::on();
			same( 'auto: the timer takes the copies away and ends', array( 'stopped', 0, false, null, 'one' ), array( $m::state()['phase'], $copies(), (bool) wp_next_scheduled( $m::TIMER ), $say(), $m::here() ) );
		} else {
			same( 'auto: a new start has each redirect once', array( true, 2, 2 ), array( $m::start( array(), 'sam' )['ok'], $copies(), $m::state()['all'] ) );
		}
	}
	// The database does not take the copies: what a person decided before stays.
	foreach ( array( 'undone' => 'undone', 'stopped' => 'stopped', '' => 'stuck' ) as $was => $then ) {
		$here();
		GuardNgin_Redirect_List::ready();
		$was && $GLOBALS['options'][ $m::STATE ] = array( 'phase' => $was, 'time' => 5, 'by' => 'automatic' );
		$GLOBALS['wpdb']->refuse = 'INSERT INTO `wp_guardngin_redirects`';
		$r = $was ? $m::start( array(), 'sam' ) : array( 'ok' => $say() && false );
		$GLOBALS['wpdb']->refuse = '';
		same( "auto: the database does not take the copies, before it was '$was'", array( false, $then, $was ? null : array( 'info', 'The plugin Redirection stays for now' ), $then ), array( $r['ok'], $m::state()['phase'], $say(), $m::state()['phase'] ) );
	}

	// Redirection ends PHP when it is switched on. Two tries, and then no check dies there any more.
	$n    = 0;
	$dies = static function () use ( &$n ) {
		++$n;
		throw new Error( 'a fatal error in Redirection' );
	};
	$try  = static function ( $do ) {
		try {
			return $do();
		} catch ( Error $e ) {
			return 'PHP ended';
		}
	};
	$here();
	$say();
	$end();
	$GLOBALS['on_activate'] = $dies;
	same( 'auto: Undo with a plugin that ends PHP', array( 'PHP ended', 'PHP ended', 2, 1 ), array( $try( array( $m, 'undo' ) ), $try( $say ), $n, $m::state()['undoing'] ) );
	$off = array( 'info', 'Undo did not work: the plugin Redirection does not start' );
	same( 'auto: after two tries there is a point', array( $off, $off, $off, 2, '' ), array( $say(), $say(), $say( false ), $n, $m::here() ) );
	$r = GuardNgin_Redirect_Auto::point( false, '' );
	same( 'auto: it says what happened, and the redirects work', array( true, 'team', "301 $u/n1/" ), array( false !== strpos( $r['detail'], 'PHP stopped 2 times' ), GuardNgin_Tools::who( $r ), redirect_to( '/a/' ) ) );
	same( 'auto: and the plugin is not deleted', 'somebody pressed Undo, and it could not be switched on', $m::stays() );
	same( 'auto: a person can press it again', array( 'PHP ended', 3 ), array( $try( array( $m, 'undo' ) ), $n ) );
	$GLOBALS['on_activate'] = null;
	same( 'auto: and when it works again, Undo comes to its end', array( null, 'undone', 'one', true ), array( $say(), $m::state()['phase'], $m::here(), $line() ) );

	// Undo of the deletion is a press too: a try of an earlier day does not count. One that goes on after a kill does.
	foreach ( array( 0 => 'one', 1 => '' ) as $going => $is ) {
		$here();
		$say();
		$end();
		$GLOBALS['options'][ $m::STATE ] = array( 'tries' => 2, 'undoing' => $going ) + $m::state();
		GuardNgin_Redirect_Auto::back();
		same( 'auto: Undo of the deletion with 2 tries from before, ' . ( $going ? 'it goes on' : 'a press' ), array( $is, 0 ), array( $m::here(), $m::state()['tries'] ) );
	}

	// The same on the way back after an address that answers in another way.
	$here();
	$say();
	for ( $i = 0; $i < 20 && '' !== $m::here(); $i++ ) {
		$m::on();
	}
	$GLOBALS['site']['other']['/b/'][1] = "$u/other/";
	$GLOBALS['options'][ $m::STATE ]['wrong'] = 'After the change /b/ answers 404 and not 301.';
	$n                      = 0;
	$GLOBALS['on_activate'] = $dies;
	$m::plan();
	for ( $i = 0; $i < 9 && wp_next_scheduled( $m::TIMER ); $i++ ) {
		GuardNgin_Lock::give( get_option( GuardNgin_Lock::NAME ) );
		$try( array( $m, 'on' ) );
	}
	$GLOBALS['on_activate'] = null;
	same( 'auto: way back with a plugin that ends PHP: two tries, and the redirects stay in GuardNgin', array( 2, '', 'done', '', true, "301 $u/n1/" ), array( $n, $m::here(), $m::state()['phase'], $m::state()['wrong'], false !== strpos( $m::state()['why'], 'PHP stopped 2 times' ), redirect_to( '/a/' ) ) );

	// A person pressed the button: that one stays.
	$here();
	$m::start( array(), 'sam' );
	$end();
	same( 'auto: a person took it over, so Undo of the deletion leaves that', array( '', '' ), array( GuardNgin_Redirect_Auto::back(), $m::here() ) );

	$here();
	$say();
	$m::stop();
	same( 'auto: a person pressed Stop', array( null, 'stopped', 'one' ), array( $say(), $m::state()['phase'], $m::here() ) );
	$here();
	update_option( GuardNgin_Goes::KEEP, array( 'redirection' => time() ) );
	same( 'auto: a person wants to keep it', array( null, '' ), array( $say(), $m::state()['phase'] ) );

	$here( array( array(), array( 'url' => '/o/', 'action_data' => 'https://other.test/' ) ) );
	$r = GuardNgin_Redirect_Auto::point( true, '' );
	same( 'auto: other websites need a person, and the point is to do', array( 'ask', 'you', 'Redirects that lead to other websites: 1', true, '' ), array( $r['status'], GuardNgin_Tools::who( $r ), $r['title'], false !== strpos( $r['detail'], 'other.test' ), $m::state()['phase'] ) );
	$here( array( array(), array( 'url' => '/l/', 'match_type' => 'login', 'action_data' => serialize( array( 'url_from' => '/x', 'url_notfrom' => '/y' ) ) ) ) );
	$r = GuardNgin_Redirect_Auto::point( true, '' );
	same( 'auto: one cannot be taken over, so nothing is', array( 'info', '/l/: It depends on who is logged in. Nothing was changed.', '', 'one' ), array( $r['status'], $r['detail'], $m::state()['phase'], $m::here() ) );
	$here( array( array() ), array( 'https' => true ) );
	same( 'auto: it does more than redirects', array( 'info', '' ), array( $say()[0], $m::state()['phase'] ) );

	// A slow website: each request has time for some questions, and then nothing comes back. That is no other answer.
	$all = array();
	for ( $i = 1; $i <= 12; $i++ ) {
		$all[] = array( 'url' => "/s$i/" );
	}
	$slow = static function ( $has, $never = '' ) use ( &$asked, $here, $all, $u ) {
		$here( $all );
		foreach ( $all as $one ) {
			$GLOBALS['site']['other'][ $one['url'] ] = array( 301, "$u/n1/" );
		}
		$old               = $GLOBALS['server'];
		$asked             = 0;
		$GLOBALS['server'] = static function ( $url, $args ) use ( &$asked, $has, $never ) {
			return ++$asked > $has || ( '' !== $never && strpos( $url, $never ) ) ? new WP_Error( 'x', 'cURL error 28: timed out' ) : redirect_site( $url, $args );
		};
		return $old;
	};
	$GLOBALS['stub_timer'] = true;
	$old = $slow( 11 );
	$say();
	for ( $i = 0; $i < 80 && wp_next_scheduled( $m::TIMER ); $i++ ) {
		$asked = 0;
		$m::on();
	}
	$GLOBALS['server'] = $old;
	same( 'slow: taken over in small pieces, and nothing counts as different', array( '', 'done', true, 0, 12 ), array( $m::here(), $m::state()['phase'], $m::state()['proved'] > 0, $m::state()['nbad'], $m::state()['done'] ) );

	// One address never gives an answer: three times with the whole time, and then the point says what it is. The next check tries again.
	$old = $slow( 11, '/s3/' );
	$say();
	for ( $i = 0; $i < 80 && wp_next_scheduled( $m::TIMER ); $i++ ) {
		$asked = 0;
		$m::on();
	}
	$r = GuardNgin_Redirect_Auto::point( false, '' );
	same( 'slow: an address without any answer', array( 'one', 'stuck', 'info', 'The website gave no answer in time, so GuardNgin could not compare every address. Redirection stays on, and nothing was changed for visitors. /s3/ (no answer in time). GuardNgin tries again in the next check.' ), array( $m::here(), $m::state()['phase'], $r['status'], $r['detail'] ) );
	$GLOBALS['server'] = $old;
	same( 'slow: the next check tries again, and not only after a week', array( $runs, 'test' ), array( $say(), $m::state()['phase'] ) );

	// 1.5.15 counted a missing answer as another one, and stopped for a week. The first check after the update begins again.
	$old_bad = array(
		'in the test' => array( 'why' => 'Not every address answers the same with GuardNgin. Redirection stays on, and nothing was changed for visitors.', 'bad' => array( array( '/s1/', 'no answer', 'no answer' ), array( '/s2/', '301 to /n1/', 'no answer' ) ), 'nbad' => 2 ),
		'right after the change' => array( 'why' => 'After the change /s1/ answered no answer and not 301 to /n1/. Redirection is on again, as before.' ),
		'later' => array( 'why' => 'After the change /s1/ answers no answer and not 301 to /n1/. Redirection is on again, as before.' ),
		'the other side' => array( 'why' => 'After the change /s1/ answered 301 to /n1/ and not no answer. Redirection is on again, as before.' ),
	);
	foreach ( $old_bad as $when => $state ) {
		$here();
		$say();
		$GLOBALS['options'][ $m::STATE ] = $state + array( 'phase' => 'stuck', 'time' => time(), 'sum' => $m::sum(), 'by' => 'automatic' );
		same( "slow: 1.5.15 stopped $when: a person who checks sees that it goes on", array( array( 'info', 'The plugin Redirection stays for now' ), 1, 'stuck' ), array( $say( false ), substr_count( GuardNgin_Redirect_Auto::point( false, '' )['detail'], 'tries again in the next check' ), $m::state()['phase'] ) );
		same( "slow: 1.5.15 stopped $when, and the first check begins again", array( $runs, 'test' ), array( $say(), $m::state()['phase'] ) );
	}
	// Three tries without an answer, and then a week of rest. Both for the test before the change and for the one after it.
	$go = static function () use ( $m, &$asked ) {
		for ( $i = 0; $i < 80 && wp_next_scheduled( $m::TIMER ); $i++ ) {
			$asked = 0;
			$m::on();
		}
	};
	$old = $slow( 11, '/s3/' );
	$n   = 0;
	while ( $n < 9 && $runs === $say() ) {
		++$n;
		$go();
	}
	$r = GuardNgin_Redirect_Auto::point( true, '' );
	same( 'slow: an address that never answers is tried three times', array( 3, 3, 1, 1 ), array( $n, (int) $m::state()['silent'], substr_count( $r['detail'], '/s3/ (no answer in time). GuardNgin has tried it 3 times. It tries again when its list changes, or in a week.' ), substr_count( $r['detail'], 'gave no answer in time' ) ) );
	$GLOBALS['options'][ $m::STATE ]['time'] = time() - 8 * DAY_IN_SECONDS;
	$say();
	$go();
	same( 'slow: after the week one try, and then it rests again', array( 4, 'stuck' ), array( (int) $m::state()['silent'], call_user_func( static function () use ( $say, $m ) {
		$say();
		return $m::state()['phase'];
	} ) ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_redirection_items SET action_data = '/other/' WHERE url = '/s5/'" );
	$say();
	same( 'slow: with another list the count begins again', array( 'test', 0 ), array( $m::state()['phase'], (int) $m::state()['silent'] ) );
	$GLOBALS['server'] = $old;

	// The address answers until Redirection is off.
	$old   = $slow( 11 );
	$inner = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args ) use ( $inner, $m ) {
		return '' === $m::here() && $m::since() && strpos( $url, '/s3/' ) ? new WP_Error( 'x', 'cURL error 28: timed out' ) : $inner( $url, $args );
	};
	$back = static function () {
		return count( array_filter( GuardNgin_Fixes::log(), static function ( $l ) {
			return 'redirect-move' === $l['fix'] && $l['undone'];
		} ) );
	};
	$was = $back();
	$n   = 0;
	while ( $n < 9 && $runs === $say() ) {
		++$n;
		$go();
	}
	$r = GuardNgin_Redirect_Auto::point( true, '' );
	same( 'slow: no answer only after the change: three times on and off, and then a week of rest', array( 3, 3, 'one', 'stuck', 1 ), array( $n, $back() - $was, $m::here(), $m::state()['phase'], substr_count( $r['detail'], 'After the change /s3/ gave no answer in time. Redirection is on again, as before. GuardNgin has tried it 3 times.' ) ) );
	$GLOBALS['server'] = $old;

	// Taken over by an older version: nothing is switched there, and the questions have the same limit.
	$old = $slow( 99 );
	$say();
	$go();
	delete_option( $m::BEFORE );
	$GLOBALS['options'][ $m::STATE ] = array( 'proved' => 0, 'at' => 0 ) + $m::state();
	$inner = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args ) use ( $inner ) {
		return strpos( $url, '/s3/' ) ? new WP_Error( 'x', 'cURL error 28: timed out' ) : $inner( $url, $args );
	};
	$n = 0;
	$say();
	while ( $n < 9 && wp_next_scheduled( $m::TIMER ) ) {
		++$n;
		$go();
		$say();
	}
	same( 'slow: taken over before, and one address never answers: three times, and then a week of rest', array( 3, '', 3, '/s3/ gave no answer in time' ), array( $n, $m::here(), (int) $m::state()['silent'], $m::stays() ) );
	$GLOBALS['server'] = $old;

	// The same error with both lists: nobody has compared this redirect.
	$old   = $slow( 11 );
	$inner = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args ) use ( $inner ) {
		return strpos( $url, '/s3/' ) ? array( 'code' => 500, 'headers' => array(), 'body' => '' ) : $inner( $url, $args );
	};
	$say();
	$go();
	$r = GuardNgin_Redirect_Auto::point( false, '' );
	same( 'slow: an error with both lists is no proof', array( 'one', 'stuck', 1, 0, 1 ), array( $m::here(), $m::state()['phase'], $m::state()['nbad'], (int) $m::state()['silent'], substr_count( $r['detail'], 'The website answered with an error, so GuardNgin could not compare every address. Redirection stays on, and nothing was changed for visitors. /s3/ (error 500). GuardNgin tries again when' ) ) );
	$GLOBALS['server'] = $old;

	// The whole website stops right when Redirection is off.
	foreach ( array( true, null ) as $timer ) {
		$GLOBALS['stub_timer'] = $timer;
		$here();
		$say();
		$inner = $GLOBALS['server'];
		$GLOBALS['server'] = static function ( $url, $args ) use ( $inner, $m ) {
			return '' === $m::here() ? array( 'code' => 500, 'headers' => array(), 'body' => '' ) : $inner( $url, $args );
		};
		$n = 0;
		while ( 'stuck' !== $m::state()['phase'] && ! $m::since() && $n++ < 20 ) {
			$m::part();
		}
		$GLOBALS['server'] = $inner;
		same( 'right after the change every address answers 500: back at once' . ( $timer ? ', timer' : '' ), array( 'one', 'stuck', 1, 0 ), array( $m::here(), $m::state()['phase'], preg_match( '~^After the change /\w+/ answered 500\. Redirection is on again, as before\.$~', $m::state()['why'] ), (int) $m::state()['silent'] ) );
	}
	$GLOBALS['stub_timer'] = true;
	$here();
	$say();
	$GLOBALS['options'][ $m::STATE ] = array( 'phase' => 'stuck', 'time' => time(), 'sum' => $m::sum(), 'why' => 'x', 'nbad' => 2, 'bad' => array( array( '/a/', 'no answer', 'no answer' ), array( '/b/', '301 to /x/', '301 to /y/' ) ) );
	$say();
	same( 'slow: a real difference beside it rests a week', 'stuck', $m::state()['phase'] );

	$GLOBALS['stub_timer'] = null;

	// An empty list.
	$here( array() );
	same( 'auto: no redirects, so it is only switched off', array( $runs, array( '', 'done', true ), '' ), array( $say(), $end(), $m::stays() ) );

	// A test that failed.
	$here();
	$GLOBALS['site']['other']['/b/'][1] = "$u/other/";
	$say();
	$end();
	$r = GuardNgin_Redirect_Auto::point( true, '' );
	same( 'auto: one answers in another way, and the point names it', array( 'stuck', 'info', true ), array( $m::state()['phase'], $r['status'], false !== strpos( $r['detail'], '/b/ (now 301 to /other/, with GuardNgin 301 to /n1/)' ) ) );
	same( 'auto: the same list is not tried every day', 'stuck', $m::state()['phase'] );
	$GLOBALS['wpdb']->query( "UPDATE wp_redirection_items SET action_data = '/other/' WHERE url = '/b/'" );
	same( 'auto: another list is', array( $runs, 'test' ), array( $say(), $m::state()['phase'] ) );
	$here();
	$say();
	$GLOBALS['options'][ $m::STATE ] = array( 'phase' => 'stuck', 'time' => time() - 8 * DAY_IN_SECONDS, 'sum' => $m::sum(), 'why' => 'x' );
	same( 'auto: and after a week too', $runs, $say() );
	$here();
	$GLOBALS['options'][ $m::STATE ] = array( 'phase' => 'copy', 'time' => time(), 'sum' => $m::sum() );
	same( 'auto: killed while it copied, so it begins again', array( $runs, 'test' ), array( $say(), $m::state()['phase'] ) );

	// Taken over before this version, and nobody tested it after that.
	$here();
	$m::start( array(), 'sam' );
	while ( 'test' === $m::state()['phase'] || 'ready' === $m::state()['phase'] ) {
		$m::part();
	}
	wp_clear_scheduled_hook( $m::TIMER );
	delete_option( $m::BEFORE );
	same( 'auto: an older version took it over, so the check begins the test', array( null, true, array( '', 'done', true ) ), array( $say(), (bool) wp_next_scheduled( $m::TIMER ), $end() ) );
} );

group( 'redirect: a second take-over that breaks off leaves the first one alone', static function () {
	$m = 'GuardNgin_Redirect_Move';
	$u = 'https://www.example.com';
	redirect_new( array( '/' => 200, '/n1/' => 200, '/n2/' => 200 ) );
	redirect_other( array( array( 'url' => '/a/' ) ) );
	$GLOBALS['site']['slash'] = true;
	$GLOBALS['site']['other'] = array( '/a/?' => array( 301, "$u/n1/" ), '/a?' => array( 301, "$u/n1/" ) );
	$m::start( array() );
	while ( 'test' === $m::state()['phase'] ) {
		$m::part();
	}
	$was = redirect_to( '/a/' );
	// Redirection was deleted, somebody installs it again with one new redirect, and this time the change is killed every time.
	redirect_other( array( array( 'url' => '/b/', 'action_data' => '/n2/' ) ) );
	$GLOBALS['site']['other'] = array( '/b/?' => array( 301, "$u/n2/" ), '/b?' => array( 301, "$u/n2/" ) );
	$m::start( array() );
	$m::finish( array(), array(), true );
	same( 'second: the first ones still answer', array( true, $was ), array( '' !== (string) wp_json_encode( $was ), redirect_to( '/a/' ) ) );
	$GLOBALS['options']['active_plugins'] = array( 'redirection/redirection.php' );
	$m::start( array() );
	same( 'second: and a new try does not delete them', 1, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . GuardNgin_Redirects::table() . " WHERE old LIKE '%/a%' AND active = 1" ) );
} );

group( 'redirect: the page', static function () {
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'manage_options' ) );
	$open                 = static function () {
		ob_start();
		redirect_page( 'page' );
		return ob_get_clean();
	};
	$rows = static function ( $html ) {
		preg_match_all( '~<summary class="gn-row">(.*?)</summary>~s', $html, $m );
		return array_map( static function ( $row ) {
			return trim( preg_replace( '~\s+~', ' ', wp_strip_all_tags( str_replace( '</span>', ' ', $row ) ) ) );
		}, $m[1] );
	};
	// Empty.
	redirect_new( array( '/n1/' => 200, '/n2/' => 200 ) );
	$html = $open();
	same( 'page: empty', array( 1, 1, 1 ), array( substr_count( $html, 'No redirects yet. When you change the address of a page, GuardNgin makes one by itself.' ), substr_count( $html, '<form id="gr-find" class="gr-find gr-js" role="search" hidden>' ), substr_count( $html, 'class="gn-btn gn-main gr-js" data-gr="new" aria-haspopup="dialog">New redirect</button>' ) ) );
	same( 'page: the list comes before the missing pages', true, strpos( $html, 'id="gr-list"' ) < strpos( $html, 'Pages not found' ) );
	$seen = explode( '<template', $html );
	same( 'page: the form is not on it, only in the pop-up', array( 0, 1, 1 ), array( substr_count( $seen[0], 'name="old"' ), substr_count( $seen[1], 'name="old"' ), substr_count( $seen[1], '<textarea name="text"' ) ) );
	same( 'page: what is not there any more', 0, preg_match( '~<b>Need help\?</b>|(?:our|the) team|When GuardNgin goes|Delete the list|admin-post\.php~', $html ) );
	same( 'page: old and new address, the rest is folded', array( array( 'old', 'new' ), array( 'kind', 'code', 'note' ) ), array_map( static function ( $part ) {
		preg_match_all( '~ name="(\w+)"~', $part, $m );
		return $m[1];
	}, explode( 'More options', explode( '</form>', $seen[1] )[0] ) ) );
	// Three.
	redirect_add( '/a/', '/n1/', array( 'note' => 'Flyer & "menu"' ) );
	redirect_add( '/b/', '/n2/', array( 'kind' => 'all', 'code' => 302, 'made' => 'slug' ) );
	redirect_add( '/c/', 'https://other.test/x/', array(), array( 'other' ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_guardngin_redirects SET visits = 1, last = '2026-12-03 10:00:00' WHERE old = '/a/'" );
	$GLOBALS['wpdb']->query( "UPDATE wp_guardngin_redirects SET visits = 1200, active = 0 WHERE old = '/b/'" );
	$GLOBALS['wpdb']->query( "UPDATE wp_guardngin_redirects SET fault = 'dead' WHERE old = '/c/'" );
	$html = redirect_page( 'table', '', '', 1 );
	same( 'page: a row has the two addresses and the visits', array( '/c/ Does not open to https://other.test/x/ No visit yet', '/b/ Off to /n2/ 1,200 visits', '/a/ to /n1/ 1 visit' ), $rows( $html ) );
	same( 'page: the rest is under it', array( 1, 1, 1, 1 ), array( substr_count( $html, '<p>For good. The last visit was on 3 Dec 2026.</p><p>Note: Flyer &amp; &quot;menu&quot;</p>' ), substr_count( $html, '<p>For some time. Everything below it too. Made when an address was changed.</p>' ), substr_count( $html, '<p><b>The new address does not open.</b></p>' ), substr_count( $html, 'selected>For some time (302)' ) ) );
	same( 'page: three need no number and no search', array( 0, false ), array( substr_count( $html, 'gr-pages' ), redirect_page( 'many' ) ) );
	same( 'page: nothing found is not "none"', array( 1, 1 ), array( substr_count( redirect_page( 'table', 'zzz', '', 1 ), 'Nothing found.' ), substr_count( redirect_page( 'table', '', 'fault', 1 ), '1 redirect<' ) ) );
	// From 10 on.
	$GLOBALS['wpdb']->query( "UPDATE wp_guardngin_redirects SET code = 410, new = '' WHERE old = '/c/'" );
	same( 'page: one that answers', '/c/ Does not open Answers 410 No visit yet', $rows( redirect_page( 'table', '', '', 1 ) )[0] );
	same( 'page: and cannot be changed', array( 0, 1 ), ( static function ( $one ) {
		return array( substr_count( $one, 'name="old"' ), substr_count( $one, 'It can be switched off or deleted here, but not changed.' ) );
	} )( explode( '</details>', redirect_page( 'table', '/c/', '', 1 ) )[0] ) );
	for ( $i = 4; $i < 10; $i++ ) {
		redirect_add( "/x$i/", '/n1/' );
	}
	same( 'page: nine, no search', array( 1, 9 ), array( substr_count( $open(), 'role="search" hidden>' ), (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_guardngin_redirects' ) ) );
	redirect_add( '/x10/', '/n1/' );
	same( 'page: ten, with search', array( 0, 1 ), array( substr_count( $open(), 'role="search" hidden>' ), substr_count( redirect_page( 'table', '', '', 1 ), '10 redirects<' ) ) );
	// The places of the pages.
	$pages = new ReflectionProperty( 'GuardNgin_UI', 'pages' );
	PHP_VERSION_ID < 80100 && $pages->setAccessible( true );
	$keep = $pages->getValue();
	$pages->setValue( null, array() );
	GuardNgin_Admin::init();
	GuardNgin_Redirect_Page::init();
	GuardNgin_UI::add( 'last', array( 'title' => 'Last', 'cap' => 'manage_options', 'show' => '__return_true', 'after' => 'nowhere' ) );
	$GLOBALS['subs'] = array();
	GuardNgin_UI::menu();
	same( 'page: the order of the tabs and of the menu', array( array( 'dashboard', 'redirects', 'history', 'emergency', 'last' ), array( 'Dashboard', 'Redirects', 'History', 'Emergency', 'Last' ) ), array( array_keys( GuardNgin_UI::pages() ), array_column( $GLOBALS['subs'], 2 ) ) );
	same( 'page: no door for a file any more', false, isset( $GLOBALS['hooks']['admin_post_guardngin_redirects'] ) );
	// It stands in the menu at the side of the dashboard, and not at the top. Its address and its line in the menu of WordPress stay.
	ob_start();
	GuardNgin_UI::open( 'redirects' );
	GuardNgin_Redirect_Page::page();
	GuardNgin_UI::close();
	$html = ob_get_clean();
	preg_match_all( '~<a class="gn-tab" href="[^"]*"( aria-current="page")?>(.*?)</a>~', $html, $m );
	same( 'page: the tabs, and Dashboard is marked', array( array( 'Dashboard', 'History', 'Emergency', 'Last' ), array( 1 ) ), array( $m[2], array_map( 'strlen', array_filter( $m[1] ) ) ? array( count( array_filter( $m[1] ) ) ) : 0 ) );
	same( 'page: Dashboard it is', 1, preg_match( '~aria-current="page">Dashboard</a>~', $html ) );
	same( 'page: in the menu at the side it is marked, with its old address', 1, preg_match( '~<nav class="gn-side" aria-label="Dashboard">.*<a href="[^"]*admin\.php\?page=guardngin-redirects" aria-current="page"><svg.*?</svg><span>Redirects</span>~s', $html ) );
	same( 'page: one is marked in each menu, and one title', array( 2, 1, 1 ), array( substr_count( $html, 'aria-current="page"' ), substr_count( $html, '<h1' ), substr_count( $html, '<div class="gn-places">' ) ) );
	same( 'page: every box is closed', substr_count( $html, '<div' ), substr_count( $html, '</div>' ) );
	$pages->setValue( null, $keep );
} );

group( 'redirect: who may press a button', static function () {
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-redirect-page.php';
	$P     = 'GuardNgin_Redirect_Page';
	$press = static function ( $post, $how = '' ) use ( $P ) {
		return gn_press( array( $P, 'ajax' ), $P::SLUG, $post, $how );
	};
	redirect_new( array( '/n1/' => 200, '/n2/' => 200 ) );
	redirect_add( '/a/', '/n1/' );
	$id   = (int) $GLOBALS['wpdb']->get_var( 'SELECT id FROM wp_guardngin_redirects' );
	$is   = static function () {
		return array_column( GuardNgin_Redirect_Out::lines( GuardNgin_Redirect_Out::csv() ), 'new', 'old' );
	};
	$was  = $is();
	$more = wp_json_encode( array( array( 'old' => '/b/', 'new' => '/n2/' ) ) );
	$all  = array(
		'list'   => array( 'what' => 'list' ),
		'add'    => array( 'what' => 'add', 'list' => $more ),
		'change' => array( 'what' => 'change', 'id' => (string) $id, 'list' => wp_json_encode( array( 'new' => '/n2/' ) ) ),
		'remove' => array( 'what' => 'remove', 'id' => (string) $id ),
	);
	same( 'may: one redirect is there', 1, count( $was ) );
	foreach ( array( 'key' => 'without the key', 'wrong' => 'the key of another page', 'right' => 'without the right', 'get' => 'an address' ) as $how => $say ) {
		foreach ( $all as $name => $post ) {
			same( "may: $name, $say", array( array( false, 'Not allowed. Load the page again.', 403 ), $was ), array( $press( $post, $how ), $is() ) );
		}
	}
	$r = $press( $all['list'] );
	same( 'may: all right, the list', array( true, 1 ), array( $r[0], substr_count( $r[1]['html'], '<b>/a/</b>' ) ) );
	same( 'may: all right, one more', array( true, 2 ), array( $press( $all['add'] )[0], count( $is() ) ) );
	same( 'may: all right, changed', true, $press( $all['change'] )[0] );
	same( 'may: all right, deleted', array( array( true, array( 'message' => 'Deleted.' ), 200 ), 1 ), array( $press( $all['remove'] ), count( $is() ) ) );
} );

group( 'redirect: the list on the command line', static function () {
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-cli.php';
	$say = static function ( $assoc ) {
		WP_CLI::$out = '';
		try {
			( new GuardNgin_CLI() )->redirects( array(), $assoc );
		} catch ( Exception $e ) {
			return 'no: ' . $e->getMessage();
		}
		return WP_CLI::$out;
	};
	redirect_new( array( '/n1/' => 200 ) );
	same( 'command: an empty list', 'old,new,code,kind,on,visits,last visit,note', $say( array( 'export' => 'csv' ) ) );
	redirect_add( '/a/', '/n1/', array( 'note' => 'x' ) );
	redirect_add( '/b/', '/n1/' );
	foreach ( array( 'csv', 'htaccess', 'redirection' ) as $as ) {
		same( "command: $as", rtrim( GuardNgin_Redirect_Out::$as() ), $say( array( 'export' => $as ) ) );
	}
	same( 'command: both are in it', array( 2, 2, 2 ), array( count( GuardNgin_Redirect_Out::lines( $say( array( 'export' => 'csv' ) ) ) ), substr_count( $say( array( 'export' => 'htaccess' ) ), 'RewriteRule' ), count( json_decode( $say( array( 'export' => 'redirection' ) ), true )['redirects'] ) ) );
	foreach ( array( array(), array( 'export' => 'lines' ), array( 'export' => true ) ) as $assoc ) {
		same( 'command: not without a name that it knows, ' . wp_json_encode( $assoc ), 0, strpos( $say( $assoc ), 'no: Say which one: --export=csv' ) );
	}
	$GLOBALS['wpdb']->refuse = 'ORDER BY id LIMIT 500';
	same( 'command: no answer of the database is no empty list', 0, strpos( $say( array( 'export' => 'csv' ) ), 'no: The database gave no answer' ) );
	$GLOBALS['wpdb']->refuse = '';
} );

unset( $GLOBALS['server'], $GLOBALS['links'], $GLOBALS['term_links'], $GLOBALS['site'] );
$GLOBALS['wpdb']    = $gn_db;
$GLOBALS['options'] = array();
