<?php
/**
 * Tests, lane loader: loader files of cache plugins, a strange file in a cache folder on the next look, and the check after Undo in History.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'cacherule', 'watch', 'own' ) as $gn_file ) {
	require_once $gn_file;
}

const LOADER_WPSC = 'wp-super-cache/wp-cache.php';
const LOADER_W3   = 'w3-total-cache/w3-total-cache.php';

/** A plugin with its own copy of a loader file. */
function loader_plugin( $plugin, $copy, $text, $version = '1.0' ) {
	foreach ( array( $plugin => "<?php\n/*\nPlugin Name: P\nVersion: $version\n*/\n", dirname( $plugin ) . '/' . $copy => $text ) as $file => $code ) {
		is_dir( dirname( WP_PLUGIN_DIR . '/' . $file ) ) || mkdir( dirname( WP_PLUGIN_DIR . '/' . $file ), 0777, true );
		put( WP_PLUGIN_DIR . '/' . $file, $code );
	}
}

/** The plugin goes on or off, and everybody knows it. */
function loader_on( $plugin, $on = true ) {
	$all = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( $plugin ) ) );

	$GLOBALS['options']['active_plugins'] = $on ? array_merge( $all, array( $plugin ) ) : $all;
	$on ? GuardNgin_Watch::plugin_on( $plugin ) : GuardNgin_Watch::plugin_off( $plugin );
}

/** What the watch says about loader files, and then a person knows it. */
function loader_news() {
	clearstatcache();
	daily();
	$out = array_values( preg_grep( '~file-loader~', news() ) );
	login_as( 1 );
	GuardNgin_Watch::known();
	login_as( 0 );
	return $out;
}

/** What the check of the loader files says. */
function loader_point() {
	clearstatcache();
	$i = array_column( GuardNgin_Check_Security::loaders(), null, 'id' )['security-dropins'];
	return $i['status'] . ' ' . ( 'ok' === $i['status'] ? $i['detail'] : $i['title'] );
}

group( 'loader: WP Rocket writes its file, and the watch is quiet', static function () {
	$sign   = array( 'watch-file-loader todo' );
	$rocket = 'wp-rocket/wp-rocket.php';
	$file   = WP_CONTENT_DIR . '/advanced-cache.php';
	$code   = "<?php\nuse WP_Rocket\\Buffer\\Cache;\ndefine( 'WP_ROCKET_ADVANCED_CACHE', true );\n\$rocket_path = '" . ABSPATH . "wp-content/plugins/wp-rocket/';\nrequire \$rocket_path . 'inc/a.php';\n( new Cache( \$rocket_path ) )->maybe_init_process();\n";
	$phones = str_replace( '( new Cache', "if ( ! class_exists( 'Phone' ) ) { require \$rocket_path . 'inc/phone.php'; }\n( new Cache", $code );
	$newer  = str_replace( 'inc/a.php', 'inc/Engine/b.php', $code );
	// As the plugin does it: the filter gets the content each time, also when it goes off and the file is emptied.
	$writes = static function ( $text, $off = false ) use ( $file ) {
		$text = apply_filters( 'rocket_advanced_cache_file', $text );
		put( $file, $off ? '' : $text );
	};
	$start = static function () use ( $rocket, $writes, $code ) {
		watched_site();
		loader_on( $rocket );
		$writes( $code );
		return loader_news();
	};
	same( 'on for the first time', array(), $start() );
	$writes( $code, true );
	loader_on( $rocket, false );
	same( 'off: the file is empty', array(), loader_news() );
	same( 'off: still empty', array(), loader_news() );
	put( $file, $code );
	same( 'off, and somebody puts a file there', $sign, loader_news() );
	put( $file, '' );
	same( 'empty again', array(), loader_news() );
	loader_on( $rocket );
	$writes( $code );
	same( 'on again', array(), loader_news() );
	$writes( $code, true );
	loader_on( $rocket, false );
	loader_on( $rocket );
	$writes( $code );
	same( 'off and on between two looks', array(), loader_news() );
	$writes( $newer );
	same( 'updated: another file', array(), loader_news() );
	put( $file, '' );
	same( 'its own way back to the version before: empty for a moment, and the filter is not asked', array(), loader_news() );
	$writes( $code );
	same( 'and then the file of that version', array(), loader_news() );
	$writes( $phones );
	same( 'settings: own pages for phones', array(), loader_news() );
	$writes( $code );
	same( 'settings: no own pages for phones', array(), loader_news() );
	$writes( $code );
	same( 'settings saved, the same file', array(), loader_news() );
	// One letter by somebody else, in each of these moments.
	foreach ( array( 'on' => $code, 'updated' => $newer, 'phones' => $phones ) as $what => $text ) {
		$start();
		$writes( $text );
		put( $file, str_replace( 'plugins/wp-rocket/', 'plugins/wp-rockat/', $text ) );
		same( "$what: one letter changed before the look", $sign, loader_news() );
		$writes( $text );
		same( "$what: WP Rocket writes it again", array(), loader_news() );
		put( $file, str_replace( 'maybe_init', 'maybe_inot', $text ) );
		same( "$what: one letter changed after the look", $sign, loader_news() );
	}
	$start();
	$writes( $code, true );
	loader_on( $rocket, false );
	put( $file, 'x' );
	same( 'off, and one letter in the empty file', $sign, loader_news() );
	$start();
	$writes( $code, true );
	loader_on( $rocket, false );
	loader_news();
	put( $file, str_replace( 'inc/a.php', 'inc/c.php', $code ) );
	loader_on( $rocket );
	same( 'on again, and the file is not from WP Rocket', $sign, loader_news() );
} );

group( 'loader: what WP Rocket wrote, for the check of the loader files', static function () {
	$name = 'advanced-cache.php';
	$code = "<?php\ndefine( 'WP_ROCKET_ADVANCED_CACHE', true );\n\$p = '" . ABSPATH . "wp-content/plugins/wp-rocket/';\nrequire \$p . 'inc/a.php';\n\$b = 10;\n";
	$ok   = array( 'ok', "$name (WP Rocket)", false );
	$soft = array( 'ask', "$name (WP Rocket, but GuardNgin cannot match it)", false );
	watched_site();
	loader_plugin( 'wp-rocket/wp-rocket.php', 'x.php', '<?php // x' );
	loader_on( 'wp-rocket/wp-rocket.php' );
	put( WP_CONTENT_DIR . '/' . $name, apply_filters( 'rocket_advanced_cache_file', $code ) );
	loader_news();
	same( 'the file of the last look', $ok, loader_says( $name, $code ) );
	same( 'another number in it', $ok, loader_says( $name, str_replace( '10;', '11;', $code ) ) );
	$bad = str_replace( 'plugins/wp-rocket/', 'uploads/wp-rocket/', $code );
	same( 'another folder', $soft, loader_says( $name, $bad ) );
	put( WP_CONTENT_DIR . '/' . $name, $bad );
	daily();
	same( 'and after the look', $soft, loader_says( $name, $bad ) );
	put( WP_CONTENT_DIR . '/' . $name, $bad );
	loader_news();
	same( 'and after a person knows it', $ok, loader_says( $name, $bad ) );
	$GLOBALS['options'] = array_diff_key( $GLOBALS['options'], array( GuardNgin_Watch::OPTION => 1 ) );
	same( 'no picture yet', $ok, loader_says( $name, $code ) );
	news();
	wipe( WP_PLUGIN_DIR . '/wp-rocket' );
} );

group( 'loader: a file that is too large', static function () {
	watched_site();
	loader_news();
	$name = 'object-cache.php';
	$file = WP_CONTENT_DIR . '/' . $name;
	$text = "<?php // Redis\n" . str_repeat( ' ', GuardNgin_Loader::MAX );
	$size = strlen( $text ) - GuardNgin_Loader::MAX;
	same( 'as large as it may be', array( 'ask', "$name (Redis, but that plugin is gone)", false ), loader_says( $name, substr( $text, 0, -$size - 3 ) . '$a;' ) );
	same( 'one more', array( 'ask', "$name (unknown)", true ), loader_says( $name, substr( $text, 0, -$size - 2 ) . '$a;' ) );
	foreach ( array( $name, 'advanced-cache.php' ) as $one ) {
		put( WP_CONTENT_DIR . '/' . $one, $text );
		same( "the watch sees it: $one", array( 'watch-file-loader todo' ), loader_news() );
		same( "the same at the next look: $one", array(), loader_news() );
		put( WP_CONTENT_DIR . '/' . $one, $text . ' ' );
		same( "one letter more: $one", array( 'watch-file-loader todo' ), loader_news() );
		unlink( WP_CONTENT_DIR . '/' . $one );
	}
} );

group( 'loader: PHP gives up, or has no tokenizer', static function () {
	$child = sys_get_temp_dir() . '/guardngin-loadertoken-' . getmypid() . '.php';
	file_put_contents(
		$child,
		'<?php define( "ABSPATH", sys_get_temp_dir() . "/" ); define( "MB_IN_BYTES", 1048576 ); define( "GUARDNGIN_DIR", ' . var_export( GUARDNGIN_DIR, true ) . ' );
		foreach ( array( "sight", "job", "runner", "loader" ) as $f ) { require GUARDNGIN_DIR . "includes/class-guardngin-$f.php"; }
		echo function_exists( "token_get_all" ) ? "with" : "without";
		foreach ( array_slice( $argv, 1 ) as $c ) { echo ",", GuardNgin_Loader::is_bad( hex2bin( $c ) ) ? "bad" : "fine"; }'
	);
	$all = array(
		'<?php echo 1;'                                     => 'fine',
		'<?php eval( $a );'                                 => 'bad',
		'<?php $a = `id`;'                                  => 'bad',
		'<?php exec( $a );'                                 => 'fine',
		'<?php $a = $_GET[1]; exec( $a );'                  => 'bad',
		"<?php // `a` eval( 1 )\n/* `b` */ # `c`\n\$a = '`d`' . \"\\\" eval( \";" => 'fine',
		'<?php $a = "/*"; eval( $b ); $c = "*/";'           => 'bad',
		"<?php // ?><p><?php eval( \$a );"                  => 'bad',
		"<?php // a\reval( \$a );"                          => 'bad',
		"<?php \$a; ?><p>it's `a`</p><?php // eval( 1 )\n?> /* <?= 1 ?>" => 'fine',
		"<?php \$a; ?> /* ' <?php eval( \$a ); // */ '"     => 'bad',
		"<?php \$a; ?> <? /* ?><?php eval( \$a ); // */"    => 'bad',
		"<?php \$a = <<<A\n/*\nA;\neval( \$a ); /* */"      => 'bad',
		"<?php \$a = <<<'A'\nA;\neval( \$a );\n\$b = <<<A\n A;\n" => 'bad',
		"<?php \$a = <<<A\n A\x80 /*\nA;\neval( \$a ); /* */" => 'bad',
		"<?php \$a = <<<\x80\n/*\n\x80;\neval( \$a ); /* */" => 'bad',
		"<?php \$a = <<<LUA\n`a` eval( 1 )\nLUA;\n"         => 'fine',
		"'<?php eval( \$a ); // '"                          => 'bad',
	);
	$run = static function ( $how, $list = null ) use ( $child, $all ) {
		return (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . $how . escapeshellarg( $child ) . ' ' . implode( ' ', array_map( 'bin2hex', $list ? $list : array_keys( $all ) ) ) . ' 2>&1' );
	};
	same( 'with the tokenizer', 'with,' . implode( ',', $all ), $run( '' ) );
	same( 'without the tokenizer', 'without,' . implode( ',', $all ), $run( '-d disable_functions=token_get_all ' ) );
	same( 'without the tokenizer: <? alone can be PHP', 'without,bad', $run( '-d disable_functions=token_get_all ', array( '<?php $a; ?> <? eval( $a );' ) ) );
	// join 1517: below PHP 8 a #[ is a comment, so the ' in it begins no text, and the code in the next line counts. From PHP 8 on it is none.
	$attr = array( "<?php #[ it's\neval( \$a ); // '", "<?php #[A] eval( \$a );" );
	same( 'without the tokenizer: #[ goes by the version of PHP', 'without,' . ( PHP_VERSION_ID < 80000 ? 'bad,fine' : 'fine,bad' ), $run( '-d disable_functions=token_get_all ', $attr ) );
	$less = '-d pcre.jit=0 -d pcre.backtrack_limit=2 ';
	same( 'PHP gives up: bad', 'with' . str_repeat( ',bad', count( $all ) ), $run( $less ) );
	same( 'PHP gives up, and no tokenizer: bad', 'without' . str_repeat( ',bad', count( $all ) ), $run( $less . '-d disable_functions=token_get_all ' ) );
	unlink( $child );
} );

group( 'loader: files that a cache plugin copies', static function () {
	$sign = array( 'watch-file-loader todo' );
	foreach ( GuardNgin_Loader::FROM as $name => $plugins ) {
		foreach ( $plugins as $plugin => $copy ) {
			$what = $name . ' of ' . GuardNgin_Loader::NAMES[ $plugin ];
			$file = WP_CONTENT_DIR . '/' . $name;
			$code = "<?php\n// Cache loader, one.\nif ( ! defined( 'ABSPATH' ) ) { die(); }\ninclude_once X . 'phase1.php';\n";
			watched_site();
			loader_news();
			loader_plugin( $plugin, $copy, $code );
			loader_on( $plugin );
			put( $file, $code );
			same( "$what: known", array( array(), "ok $name (" . GuardNgin_Loader::NAMES[ $plugin ] . ')' ), array( loader_news(), loader_point() ) );
			put( $file, str_replace( 'phase1', 'phase2', $code ) );
			same( "$what: one letter is a sign", array( $sign, "ask Loader files to check: $name (unknown)" ), array( loader_news(), loader_point() ) );
			put( $file, $code );
			same( "$what: and back", array( array(), 0 ), array( loader_news(), strpos( loader_point(), 'ok' ) ) );
			loader_on( $plugin, false );
			same( "$what: the plugin is off, and nobody has touched the file", array( array(), "ask Loader files to check: $name (unknown)" ), array( loader_news(), loader_point() ) );
			put( $file, $code . '//' );
			same( "$what: off, and then a letter more", $sign, loader_news() );
			unlink( $file );
			wipe( WP_PLUGIN_DIR . '/' . dirname( $plugin ) );
		}
	}
} );

group( 'loader: what does not make it known', static function () {
	$file = WP_CONTENT_DIR . '/advanced-cache.php';
	$sign = array( 'watch-file-loader todo' );
	$one  = "<?php // One.\n\$a = 1;";
	$two  = "<?php // Two.\n\$a = 1;";
	$sums = static function ( ...$all ) {
		return array( 'advanced-cache.php' => array( 'md5' => array_map( 'md5', $all ) ) );
	};
	$start = static function ( $code, $version = '1.0' ) use ( $file ) {
		watched_site();
		loader_news();
		loader_plugin( LOADER_WPSC, 'advanced-cache.php', $code, $version );
		loader_on( LOADER_WPSC );
		put( $file, $code );
	};
	$start( $one );
	GuardNgin_Loader::learn( 'wp-super-cache', '1.0', $sums( $two, $one ) );
	same( 'the list of wordpress.org has it', array(), loader_news() );
	$start( $one );
	GuardNgin_Loader::learn( 'wp-super-cache', '1.0', $sums( $two ) );
	same( 'the plugin is changed too, and its list is known: a sign', array( $sign, 'ask Loader files to check: advanced-cache.php (unknown)' ), array( loader_news(), loader_point() ) );
	$start( $one );
	GuardNgin_Loader::learn( 'wp-super-cache', '1.0', array() );
	same( 'the list does not have the file at all: a sign', $sign, loader_news() );
	$start( $one );
	GuardNgin_Loader::learn( 'wp-super-cache', '0.9', $sums( $two ) );
	same( 'the list of another version says nothing', array(), loader_news() );
	// It was known without the list, and then the list comes.
	GuardNgin_Loader::learn( 'wp-super-cache', '1.0', $sums( $two ) );
	same( 'the list comes later: a sign, although it was known before', $sign, loader_news() );

	// An update: the plugin has a new copy, and writes the file again some time later.
	$start( $one );
	same( 'update: before', array(), loader_news() );
	loader_plugin( LOADER_WPSC, 'advanced-cache.php', $two, '1.1' );
	GuardNgin_Loader::learn( 'wp-super-cache', '1.1', $sums( $two ) );
	same( 'update: the old file is still there', array( array(), 0 ), array( loader_news(), strpos( loader_point(), 'ok' ) ) );
	same( 'update: and one more night', array( array(), 0 ), array( loader_news(), strpos( loader_point(), 'ok' ) ) );
	put( $file, $two );
	same( 'update: and now the new one', array(), loader_news() );
	put( $file, $one );
	same( 'update: the old one comes back: a sign', $sign, loader_news() );

	// Off and on again, as in the trial.
	$start( $one );
	loader_news();
	unlink( $file );
	loader_on( LOADER_WPSC, false );
	same( 'off: the plugin deletes its file', array(), loader_news() );
	put( $file, $one );
	same( 'off: the same file comes by itself: a sign', $sign, loader_news() );
	loader_on( LOADER_WPSC );
	same( 'on again: known', array(), loader_news() );

	// The change was open when this version came.
	$start( $one );
	unlink( $file );
	loader_on( LOADER_WPSC, false );
	daily();
	put( $file, $one );
	$open = static function () {
		clearstatcache();
		return preg_match( '~A loader file in wp-content is new or changed~', daily()['detail'] );
	};
	same( 'open before', 1, $open() );
	loader_on( LOADER_WPSC );
	same( 'known now: the open change goes', 0, $open() );
	// Another plugin of the table does not help.
	$start( $one );
	loader_on( LOADER_WPSC, false );
	loader_plugin( LOADER_W3, 'wp-content/advanced-cache.php', $two );
	loader_on( LOADER_W3 );
	same( 'the plugin that is on has another one', $sign, loader_news() );
	unlink( $file );
	wipe( WP_PLUGIN_DIR . '/wp-super-cache' );
	wipe( WP_PLUGIN_DIR . '/w3-total-cache' );
	delete_option( GuardNgin_Loader::OPTION );
} );

/** The point about loader files with this file in wp-content: status, title without its begin, sign of a break-in. */
function loader_says( $name, $code ) {
	put( WP_CONTENT_DIR . '/' . $name, $code );
	clearstatcache();
	$i = array_column( GuardNgin_Check_Security::loaders(), null, 'id' )['security-dropins'];
	unlink( WP_CONTENT_DIR . '/' . $name );
	return array( $i['status'], 'ok' === $i['status'] ? $i['detail'] : str_replace( 'Loader files to check: ', '', $i['title'] ), GuardNgin_Runner::is_sign( $i ) );
}

/** What a break-in does in a loader file. Each of them alone. */
const LOADER_BAD = array(
	'code that was hidden'           => 'eval( gzinflate( base64_decode( "x" ) ) );',
	'hidden, with a text in front'   => 'eval( "?>" . base64_decode( "x" ) );',
	'a value, one line later'        => '$a = $_POST["a"]; eval( $a );',
	'a comment in between'           => 'eval /* x */ ( $a );',
	'a program from the visitor'     => '@system( "a " . trim( $_GET["c"] ) );',
	'the same with a backslash'      => '\\passthru( $_COOKIE["c"] );',
	'a header'                       => 'assert( $_SERVER["HTTP_X"] );',
	'a function from the visitor'    => '$_GET["a"]( $_GET["b"] );',
	'a function in a value'          => '$f( $_REQUEST["b"] );',
	'a function in a list'           => '$f["b"]( stripslashes( $_REQUEST["b"] ) );',
	'call_user_func'                 => 'call_user_func( "x", $_POST["x"] );',
	'what comes in'                  => 'assert( file_get_contents( "php://input" ) );',
	'backticks'                      => '$a = `id`;',
	'a file from another server'     => 'include "http://203.0.113.5/a.txt";',
	'the same, put together'         => 'require_once( $a . "https://example.com/" . $b );',
	'a file in the address'          => '@include_once $_GET["f"];',
	'data as a file'                 => "include 'data:text/plain;base64,x';",
	'the value comes from another line' => '$c = $_COOKIE["k"]; system( $c );',
	'the same in a text'             => '$c = $_COOKIE["k"]; system( "{$c} 1" );',
	'the function too'               => '$f = "sys" . "tem"; $c = $_POST["k"]; $f( $c );',
	'from the address'               => '$c = $_SERVER["QUERY_STRING"]; exec( $c );',
	'the name of a header in a value' => '$n = "HTTP_X"; $c = $_SERVER[ $n ]; exec( $c );',
	'with the function for it'       => '$c = filter_input( INPUT_GET, "c" ); passthru( $c );',
);

group( 'loader: a word in the file proves nothing', static function () {
	$soft = ', but GuardNgin cannot match it';
	$off  = ', but that plugin is off';
	$gone = ', but that plugin is gone';
	$code = "<?php\n// %s\nif ( ! defined( 'ABSPATH' ) ) { exit; }\n\$a = \$db->eval( \$script, 0 );\ninclude_once WP_CONTENT_DIR . '/plugins/x/a.php';\n";
	$all  = array(
		array( 'advanced-cache.php', LOADER_WPSC, 'WP SUPER CACHE 1.2', 'WP Super Cache' ),
		array( 'db.php', LOADER_W3, 'W3 Total Cache Database Module', 'W3 Total Cache' ),
		array( 'advanced-cache.php', 'hummingbird-performance/wp-hummingbird.php', 'WPHB_ADVANCED_CACHE', 'Hummingbird' ),
		array( 'object-cache.php', 'redis-cache/redis-cache.php', 'Redis Object Cache Drop-In', 'Redis' ),
		array( 'object-cache.php', 'litespeed-cache/litespeed-cache.php', 'LiteSpeed Object Cache', 'LiteSpeed' ),
		array( 'db.php', 'query-monitor/query-monitor.php', 'Query Monitor Database Class', 'Query Monitor' ),
	);
	foreach ( $all as $x ) {
		list( $name, $plugin, $word, $who ) = $x;
		watched_site();
		$text = sprintf( $code, $word );
		same( "$who: gone", array( 'ask', "$name ($who$gone)", false ), loader_says( $name, $text ) );
		loader_plugin( $plugin, GuardNgin_Loader::FROM[ $name ][ $plugin ], $text );
		same( "$who: off", array( 'ask', "$name ($who$off)", false ), loader_says( $name, $text ) );
		loader_on( $plugin );
		same( "$who: on, and the same file", 'ok', loader_says( $name, $text )[0] );
		same( "$who: on, and an old file", array( 'ask', "$name ($who$soft)", false ), loader_says( $name, $text . '$b = 1;' ) );
		same( "$who: on, and bad code in it", array( 'ask', "$name (unknown)", true ), loader_says( $name, $text . 'eval( $_POST["a"] );' ) );
		// Somebody has changed the copy of the plugin too.
		GuardNgin_Loader::learn( dirname( $plugin ), '1.0', array( GuardNgin_Loader::FROM[ $name ][ $plugin ] => array( 'md5' => 'x' ) ) );
		same( "$who: the same file, and wordpress.org has another one", array( 'ask', "$name (unknown)", true ), loader_says( $name, $text ) );
		delete_option( GuardNgin_Loader::OPTION );
		loader_on( $plugin, false );
		wipe( WP_PLUGIN_DIR . '/' . dirname( $plugin ) );
	}
	same( 'Memcached: no plugin of its own', array( 'ask', "object-cache.php (Memcache$soft)", false ), loader_says( 'object-cache.php', sprintf( $code, 'Memcached' ) ) );
	same( 'no word', array( 'ask', 'object-cache.php (unknown)', true ), loader_says( 'object-cache.php', sprintf( $code, 'x' ) ) );
	same( 'bad code far behind', array( 'ask', 'object-cache.php (unknown)', true ), loader_says( 'object-cache.php', sprintf( $code, 'Redis' ) . str_repeat( "\$a = 'text';\n", 10000 ) . 'eval( $_POST["a"] );' ) );
	// A calm file beside a bad one: still a sign, and it ends with the bad one.
	put( WP_CONTENT_DIR . '/db.php', '<?php eval( $a );' );
	same( 'both', array( 'ask', "object-cache.php (Redis$gone), db.php (unknown)", true ), loader_says( 'object-cache.php', sprintf( $code, 'Redis' ) ) );
	unlink( WP_CONTENT_DIR . '/db.php' );
} );

group( 'loader: files that a plugin puts together', static function () {
	$soft = ', but that plugin is off';
	$gone = ', but that plugin is gone';
	$root = wp_normalize_path( WP_CONTENT_DIR );
	// Made up, in the way of the real ones.
	$files = array(
		'wp-rocket/wp-rocket.php'              => array( 'advanced-cache.php', "<?php\nuse WP_Rocket\\Buffer\\Cache;\ndefined( 'ABSPATH' ) || exit;\ndefine( 'WP_ROCKET_ADVANCED_CACHE', true );\n\$p = '$root/plugins/wp-rocket/';\nif ( version_compare( phpversion(), '7.3', '<' ) || ! file_exists( \$p ) ) {\n\treturn;\n}\nspl_autoload_register( function ( \$class ) use ( \$p ) {\n\t\$file = \$p . 'a.php';\n\trequire \$file;\n} );\n( new Cache( array( 'a' => \$p ) ) )->maybe_init_process();\n" ),
		'wp-optimize/wp-optimize.php'          => array( 'advanced-cache.php', "<?php\nif (!defined('ABSPATH')) die('No direct access allowed');\n// WP-Optimize advanced-cache.php (written by version: 4.3.0) (homeurl: https://www.example.com/)\n\$host = \$_SERVER['HTTP_HOST'];\nif (strcasecmp('https://www.example.com/', 'x://' . \$host . \$_SERVER['REQUEST_URI']) === 0) { error_log('x'); }\ninclude_once(WPO_CACHE_CONFIG_DIR . '/config-a.php');\n" ),
		'breeze/breeze.php'                    => array( 'advanced-cache.php', "<?php \n\rdefined( 'ABSPATH' ) || exit;\n\rdefine( 'BREEZE_ADVANCED_CACHE', true );\n\$domain = strtolower( stripslashes( \$_SERVER['HTTP_HOST'] ) );\n\$config['config_path'] = '$root/breeze-config/breeze-config.php';\ninclude_once '$root/plugins/breeze/inc/cache/execute-cache.php';\n" ),
		'cache-enabler/cache-enabler.php'      => array( 'advanced-cache.php', "<?php\n/** The drop-in file for Cache Enabler. */\n\$cache_enabler_constants_file = '$root/plugins/cache-enabler/constants.php';\nrequire \$cache_enabler_constants_file;\n" ),
		'sg-cachepress/sg-cachepress.php'      => array( 'object-cache.php', "<?php\n/*\nPlugin Name: Memcached\n*/\ndefine( 'WP_CACHE_KEY_SALT', 'a`b~eval(x1\$_GET' );\nif ( isset( \$_GET['debug_queries'] ) ) { echo 1; }\n" ),
		'sqlite-database-integration/load.php' => array( 'db.php', "<?php\n// SQLite integration\nrequire_once '$root/plugins/sqlite-database-integration/wp-includes/sqlite/db.php';\n" ),
	);
	same( 'every one of the table', array_keys( GuardNgin_Loader::WRITTEN ), array_keys( $files ) );
	foreach ( $files as $plugin => $one ) {
		list( $name, $code ) = $one;
		$who  = GuardNgin_Loader::WRITTEN[ $plugin ][2];
		$calm = 'sg-cachepress/sg-cachepress.php' === $plugin ? "$name (Memcache, but GuardNgin cannot match it)" : '';
		watched_site();
		same( "$who: gone", array( 'ask', $calm ? $calm : "$name ($who$gone)", false ), loader_says( $name, $code ) );
		loader_plugin( $plugin, 'x.php', '<?php // x' );
		same( "$who: off", array( 'ask', $calm ? $calm : "$name ($who$soft)", false ), loader_says( $name, $code ) );
		loader_on( $plugin );
		if ( 'WP Rocket' === $who ) {
			same( 'WP Rocket: on, and nobody announced the file', array( 'ask', "$name (WP Rocket, but GuardNgin cannot match it)", false ), loader_says( $name, $code ) );
			apply_filters( 'rocket_advanced_cache_file', $code );
		}
		same( "$who: on", array( 'ok', "$name ($who)", false ), loader_says( $name, $code ) );
		same( "$who: on, and a method gets a value", 'WP Rocket' === $who ? 'ask' : 'ok', loader_says( $name, $code . '$a = $_COOKIE["k"]; $b = call_user_func_array( [ $this->redis, "x" ], $a ); $redis->exec( $a ); $c = new $d( $a ); function exec( $a ) {}' )[0] );
		same( "$who: on, and no word of it", array( 'ask', "$name (unknown)", true ), loader_says( $name, "<?php\n\$a = 1;\n" ) );
		foreach ( LOADER_BAD as $what => $bad ) {
			same( "$who: on, and $what", array( 'ask', "$name (unknown)", true ), loader_says( $name, $code . $bad ) );
		}
		// The word is in another loader file than the one that the plugin writes.
		$other = 'db.php' === $name ? 'sunrise.php' : 'db.php';
		same( "$who: in $other", array( 'ask', false ), array_values( array_diff_key( loader_says( $other, $code ), array( 1 => 1 ) ) ) );
		loader_on( $plugin, false );
		wipe( WP_PLUGIN_DIR . '/' . dirname( $plugin ) );
	}
} );

group( 'loader: before any other check', static function () {
	// A second PHP that has loaded only what a website has at that moment: each check comes when it runs.
	$child = sys_get_temp_dir() . '/guardngin-loaderfirst-' . getmypid() . '.php';
	file_put_contents(
		$child,
		'<?php define( "ABSPATH", sys_get_temp_dir() . "/" ); define( "GUARDNGIN_DIR", ' . var_export( GUARDNGIN_DIR, true ) . ' );
		foreach ( array( "sight", "job", "runner", "loader" ) as $f ) { require GUARDNGIN_DIR . "includes/class-guardngin-$f.php"; }
		echo "FIRST:", GuardNgin_Loader::is_bad( "<?php echo 1;" ) ? "bad" : "fine", ",", GuardNgin_Loader::is_bad( "<?php gzinflate( base64_decode( 1 ) );" ) ? "bad" : "fine";'
	);
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $child ) . ' 2>&1' );
	unlink( $child );
	same( 'the look for bad code loads what it needs', 'FIRST:fine,bad', $out );
} );

group( 'loader: an empty one, and one for updates', static function () {
	watched_site();
	// WP Rocket empties its file when somebody switches it off, and WP-Optimize leaves one comment.
	foreach ( array( '', "\n", "<?php\n", "<?php\n// WP-Optimize: page cache disabled" ) as $n => $code ) {
		same( "nothing in it $n", array( 'ok', 'advanced-cache.php (empty)', false ), loader_says( 'advanced-cache.php', $code ) );
	}
	same( 'an attribute is no comment', array( 'ask', 'advanced-cache.php (unknown)', true ), loader_says( 'advanced-cache.php', '<?php #[A] fn() => 1; system( 1 );' ) );
	same( 'the end of PHP in a comment', array( 'ask', 'advanced-cache.php (unknown)', true ), loader_says( 'advanced-cache.php', "<?php // a ?><?php \$a = 1;" ) );
	same( 'text for the visitor is something', array( 'ask', 'advanced-cache.php (unknown)', true ), loader_says( 'advanced-cache.php', 'x' ) );
	$page = "<?php\n// WP Toolkit\nrequire '/usr/local/maintenance/template.phtml';\n";
	same( 'the page of WP Toolkit', array( 'ok', 'maintenance.php (WP Toolkit of the hosting panel)', false ), loader_says( 'maintenance.php', $page ) );
	same( 'the same with bad code', array( 'ask', 'maintenance.php (unknown)', true ), loader_says( 'maintenance.php', $page . 'eval( $_POST["a"] );' ) );
} );

group( 'loader: the list of wordpress.org', static function () {
	$L = 'GuardNgin_Loader';
	delete_option( $L::OPTION );
	$L::learn( 'akismet', '1', array( 'a.php' => array( 'md5' => 'x' ) ) );
	same( 'another plugin: nothing is kept', false, get_option( $L::OPTION ) );
	$L::learn( 'w3-total-cache', '2', array( 'a.php' => array( 'md5' => 'x' ), 'wp-content/db.php' => array( 'md5' => 'y' ), 'wp-content/object-cache.php' => array( 'md5' => array( 'v', 'w' ) ) ) );
	same( 'only the three files', array( 'w3-total-cache' => array( 'version' => '2', 'files' => array( 'wp-content/advanced-cache.php' => array(), 'wp-content/object-cache.php' => array( 'v', 'w' ), 'wp-content/db.php' => array( 'y' ) ) ) ), get_option( $L::OPTION ) );
	delete_option( $L::OPTION );
	same( 'uninstall takes it along', 1, substr_count( file_get_contents( GUARDNGIN_DIR . 'uninstall.php' ), "'guardngin_loader'" ) );
} );

group( 'loader: a strange file in a cache folder', static function () {
	$S     = GuardNgin_Cache_Rule::STATE;
	$hack  = '<?php eval( $_POST["a"] );';
	$found = static function () {
		clearstatcache();
		$i = cache_points();
		return isset( $i['files-cache-php'] ) ? $i['files-cache-php']['title'] : '';
	};
	$title = 'PHP files in the cache folders that nobody knows: ';
	cache_site();
	same( 'nothing there', '', $found() );
	$time = get_option( $S )['cache']['time'];
	// The same minute, by a person and by the timer.
	foreach ( array( false, true ) as $timer ) {
		$who                   = $timer ? 'timer' : 'person';
		$GLOBALS['stub_timer'] = $timer;
		cache_put( 'cache/a/x.php', $hack );
		$GLOBALS['asked'] = array();
		same( "$who: it is found at once", $title . 1, $found() );
		same( "$who: and the website was asked nothing", array( array(), $time ), array( $GLOBALS['asked'], get_option( $S )['cache']['time'] ) );
		unlink( WP_CONTENT_DIR . '/cache/a/x.php' );
		same( "$who: and gone", '', $found() );
		$time = get_option( $S )['cache']['time'];
	}
	// A large cache: after a look it rests, and a slow one is not for every night.
	$took = static function ( $seconds, $ago ) use ( $S ) {
		$GLOBALS['options'][ $S ]['cache']['took']   = $seconds;
		$GLOBALS['options'][ $S ]['cache']['walked'] = time() - $ago;
	};
	cache_put( 'cache/a/x.php', $hack );
	foreach ( array(
		'3 seconds, a moment ago, by a person'    => array( 3, 1, false, $title . 1 ),
		'3 seconds, a moment ago, by the timer: it rests' => array( 3, 50, true, '' ),
		'3 seconds, a minute ago, by the timer'   => array( 3, 61, true, $title . 1 ),
		'40 seconds, a day ago, by a person'      => array( 40, DAY_IN_SECONDS, false, $title . 1 ),
		'40 seconds, a day ago, by the timer: no' => array( 40, DAY_IN_SECONDS, true, '' ),
		'30 seconds, a day ago, by the timer'     => array( 30, DAY_IN_SECONDS, true, $title . 1 ),
		'the clock went back'                     => array( 3, -500, true, $title . 1 ),
	) as $what => $is ) {
		unlink( WP_CONTENT_DIR . '/cache/a/x.php' );
		$GLOBALS['stub_timer'] = false;
		$GLOBALS['options']    = array_diff_key( $GLOBALS['options'], array( $S => 1 ) );
		$found();
		cache_put( 'cache/a/x.php', $hack );
		$took( $is[0], $is[1] );
		$GLOBALS['stub_timer'] = $is[2];
		same( $what, $is[3], $found() );
	}
	// A slow one all the same after the days.
	$took( 40, DAY_IN_SECONDS );
	$GLOBALS['stub_timer'] = true;
	$GLOBALS['options'][ $S ]['cache']['time'] -= 7 * DAY_IN_SECONDS;
	same( 'slow, after a week, by the timer', $title . 1, $found() );
	$GLOBALS['stub_timer'] = false;
	// What the version before has noted has no "opened": everything once.
	unset( $GLOBALS['options'][ $S ]['cache']['opened'] );
	$GLOBALS['asked'] = array();
	$found();
	same( 'after the update: a complete look', true, array() !== $GLOBALS['asked'] && isset( get_option( $S )['cache']['opened'] ) );
	wipe( WP_CONTENT_DIR . '/cache' );
	// W3 Total Cache on the disk: four bytes with a time, and then a file that stops at once.
	foreach ( array(
		'a time'                            => array( "y\xd97k", '' ),
		'a time with the first sign of code' => array( 'ab?<', '' ),
		'a time of zeros'                   => array( "\0\0\0\0", '' ),
		'a line end in it'                  => array( "a\nbc", '' ),
		'code in front'                     => array( '<?=`', $title . 1 ),
		'code in front, the last two bytes' => array( 'ab<?', $title . 1 ),
		'three bytes'                       => array( 'abc', $title . 1 ),
		'five bytes'                        => array( 'abcde', $title . 1 ),
	) as $what => $is ) {
		cache_site( array( 'cache/object/0ed/x.php' => $is[0] . '<?php exit; ?>a:1:{s:1:"a";s:9:"<?php 1;";}' ) );
		same( "W3 Total Cache, $what", $is[1], $found() );
	}
	cache_site( array( 'cache/object/0ed/x.php' => "y\xd97k<?php system( 'id' ); exit; ?>" ) );
	same( 'W3 Total Cache: something before the end', $title . 1, $found() );
	wipe( WP_CONTENT_DIR . '/cache' );
	// The reason for a question is as new as the files.
	$ao = own_sample( 'autoptimize-3.1.18' );
	cache_site( array( 'plugins/autoptimize/autoptimize.php' => '<?php // Autoptimize.' ) );
	$i = cache_points()['files-cache-rule'];
	same( 'the rule comes by itself', 'fix', $i['status'] );
	cache_put( 'cache/autoptimize/autoptimize_d41d8cd98f00b204e9800998ecf8427e.php', $ao );
	$i = cache_points()['files-cache-rule'];
	same( 'Autoptimize has written a file since: a question', array( 'ask', 1 ), array( $i['status'], substr_count( $i['confirm'], 'Autoptimize has made' ) ) );
	wipe( WP_CONTENT_DIR . '/cache' );
} );

group( 'loader: Undo in History', static function () {
	$item = GuardNgin_Tools::item( 'security-registration', 'fix', 'Anyone can register', '', 'registration-off' ) + array( 'step' => 'settings', 'time' => time() );

	$GLOBALS['options']                       = array( 'users_can_register' => '1', 'active_plugins' => array() );
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'security' => array( 'time' => time(), 'seconds' => 1, 'items' => array( $item ) ) );
	$r   = GuardNgin_Fixes::apply( 'registration-off', 'Robin' );
	$log = GuardNgin_Fixes::log();
	$key = end( $log )['key'];
	delete_option( GuardNgin_Runner::RESULTS );
	same( 'the line knows which step found it', array( true, 'security:settings' ), array( $r['ok'], GuardNgin_Fixes::part( $key ) ) );
	GuardNgin_Fixes::undo( $key );
	same( 'also after Undo', 'security:settings', GuardNgin_Fixes::part( $key ) );
	same( 'no such line', '', GuardNgin_Fixes::part( 'x' ) );
	unset( $GLOBALS['options'][ GuardNgin_Fixes::LOG ][0]['part'] );
	same( 'a line of an older version', '', GuardNgin_Fixes::part( $key ) );
	$js = file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' );
	same( 'the page asks for that step', array( 1, 1 ), array( substr_count( $js, 'due.push( r.data.part )' ), substr_count( file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-admin.php' ), "'part' => GuardNgin_Fixes::part(" ) ) );
} );
