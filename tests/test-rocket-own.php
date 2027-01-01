<?php
/**
 * Tests: settings of WP Rocket that GuardNgin changes (combined CSS, sizes of images, critical CSS), and what the CSS of a page says.
 *
 * WP Rocket is a stand-in with the names of its options and hooks.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/rocket.php';
foreach ( array(
	'content_url'  => 'return home_url( "/wp-content/" . ltrim( $a, "/" ) );',
	'plugins_url'  => 'return home_url( "/wp-content/plugins/" . ltrim( $a, "/" ) );',
	'includes_url' => 'return home_url( "/wp-includes/" . ltrim( $a, "/" ) );',
	'get_posts'    => 'return array();',
	'__return_false' => 'return false;',
	'get_registered_settings' => 'return array( "wp_rocket_settings" => array( "sanitize_callback" => "own_clean" ) );',
) as $guardngin_name => $guardngin_code ) {
	if ( ! function_exists( $guardngin_name ) ) {
		eval( "function $guardngin_name( \$a = '' ) { $guardngin_code }" ); // phpcs:ignore Squiz.PHP.Eval -- a function of our own tests.
	}
}
require_once GUARDNGIN_DIR . 'includes/class-guardngin-rocket-own.php';
require_once GUARDNGIN_DIR . 'includes/checks/speed.php';

/** As the real one: it writes its two files. GuardNgin must not let it. */
function rocket_after_save_options() {
	$GLOBALS['own_files'][] = 'htaccess and config';
}

/** As the real one: it asks the server of its maker when it does not like its licence. */
function own_clean( $v ) {
	$GLOBALS['own_files'][] = 'asked its server';
	return $v;
}

/** What the home page looks like with these settings. */
function own_page( $s, $phone, $plain = false ) {
	$css = '.woocommerce div.product div.images{float:left;width:48%}';
	$new = $phone ? $css : $css . '.a{width:50%}';
	$has = empty( $s['async_css'] );
	$url = 'https://www.example.com/wp-content/';
	if ( $has ) {
		// The real one puts the one file behind the title. A file for some screens only stays at its place.
		$one  = ! $plain && ! empty( $s['minify_concatenate_css'] );
		$head = sprintf( $GLOBALS['own_head'], "<link rel='stylesheet' href='{$url}plugins/shop/layout.css?ver=1'>", "<link rel='stylesheet' href='/wp-content/plugins/shop/look.css'>" );
		$head = $one ? "<link rel=\"stylesheet\" href=\"{$url}cache/min/1/" . md5( 'x' ) . '.css" data-minify="1">' . preg_replace( '~<link[^>]*(?:layout|look)\.css[^>]*>~', '', $head ) : ( $plain ? $head : str_replace( "href='{$url}plugins", "data-minify=\"1\" href='{$url}cache/min/1/wp-content/plugins", $head ) );
		return "<html><head><title>Shop</title>$head<link rel='stylesheet' href='/wp-content/plugins/shop/small.css' media='only screen and (max-width: 768px)'><style id=\"late\">.z{color:red}</style>"
			. '</head><body class="woocommerce"><div class="product"><div class="images"><img class="big" src="/a.jpg"></div></div>' . $GLOBALS['own_more'] . '</body></html>';
	}
	return '<html><head><title>Shop</title>' . ( $has ? '' : "<style id=\"rocket-critical-css\">$new</style>" )
		. '<link ' . ( $has ? 'rel="stylesheet"' : 'rel="preload" data-rocket-async="style" as="style"' ) . ' href="https://www.example.com/wp-content/plugins/shop/layout.css?ver=1">'
		. '<link ' . ( $has ? "rel='stylesheet'" : "rel='preload' data-rocket-async=\"style\"" ) . " href='/wp-content/plugins/shop/small.css' media='only screen and (max-width: 768px)'>"
		. '</head><body class="woocommerce"><div class="product"><div class="images"><img class="big" src="/a.jpg"></div></div>' . $GLOBALS['own_more'] . '</body></html>';
}

/** What happens when WP Rocket is saved in wp-admin. */
function own_saves() {
	add_filter( 'sanitize_option_wp_rocket_settings', 'own_clean' );
	add_filter( 'pre_update_option_wp_rocket_settings', static function ( $v ) {
		return apply_filters( 'sanitize_option_wp_rocket_settings', $v ); // WordPress does this itself, the stand-in does not.
	} );
	add_action( 'update_option_wp_rocket_settings', 'rocket_after_save_options', 10, 2 );
}

/** WP Rocket with these settings. */
function own_rocket( $settings, $more = '' ) {
	wipe( WP_PLUGIN_DIR . '/shop' );
	mkdir( WP_PLUGIN_DIR . '/shop', 0755, true );
	file_put_contents( WP_PLUGIN_DIR . '/shop/layout.css', '/* { */ img{max-width:100%;height:auto} .woocommerce div.product div.images { float:left; width:48% }' );
	file_put_contents( WP_PLUGIN_DIR . '/shop/small.css', '.woocommerce div.product div.images,.x{float:none;width:100%}' );
	file_put_contents( WP_PLUGIN_DIR . '/shop/look.css', '.y{color:red}' );
	foreach ( array( md5( 'x' ) . '.css', 'wp-content/plugins/shop/layout.css' ) as $f ) {
		is_dir( dirname( WP_CONTENT_DIR . "/cache/min/1/$f" ) ) || mkdir( dirname( WP_CONTENT_DIR . "/cache/min/1/$f" ), 0755, true );
		file_put_contents( WP_CONTENT_DIR . "/cache/min/1/$f", file_get_contents( WP_PLUGIN_DIR . '/shop/layout.css' ) );
	}
	$GLOBALS['own_head']  = '%1$s%2$s';
	$GLOBALS['options']   = array( 'wp_rocket_settings' => $settings + array( 'version' => '3.24', 'consumer_key' => 'k', 'other' => 'stays' ), 'active_plugins' => array( 'wp-rocket/wp-rocket.php' ) );
	$GLOBALS['active']    = array( 'wp-rocket/wp-rocket.php' );
	$GLOBALS['memory']    = array();
	$GLOBALS['hooks']     = array();
	$GLOBALS['own_files'] = array();
	$GLOBALS['own_more']  = $more;
	$GLOBALS['agents']    = array();
	$GLOBALS['saved']     = array( 'old page' );
	$GLOBALS['steps']     = array();
	$GLOBALS['stop_at']   = 0;
	own_saves();
	add_action( 'update_option_wp_rocket_settings', static function () {
		// The real one makes its critical CSS new, unless somebody says no.
		apply_filters( 'do_rocket_critical_css_generation', true ) && $GLOBALS['own_files'][] = 'critical CSS';
	}, 11 );
	$GLOBALS['server'] = static function ( $url, $args ) {
		$phone               = false !== strpos( $args['user-agent'], 'Mobile' );
		$GLOBALS['agents'][] = $phone ? 'phone' : 'computer';
		return array( 'code' => 200, 'headers' => array(), 'body' => own_page( get_option( 'wp_rocket_settings' ), $phone, false !== strpos( $url, 'nowprocket' ) ) );
	};
}
/** The settings that matter here. */
function own_is() {
	return array_map( 'intval', array_intersect_key( get_option( 'wp_rocket_settings' ), array_flip( array( 'minify_concatenate_css', 'image_dimensions', 'async_css', 'async_css_mobile', 'optimize_css_delivery', 'remove_unused_css' ) ) ) );
}
/** Id => status and button of the points. */
function own_points( $items ) {
	$out = array();
	foreach ( $items as $i ) {
		$out[ $i['id'] ] = $i['status'] . ' ' . $i['fix'];
	}
	return $out;
}

const OWN_LATER = array( 'async_css' => 1, 'async_css_mobile' => 1, 'optimize_css_delivery' => 1, 'remove_unused_css' => 0 );

group( 'own: which rules a phone follows', static function () {
	$is = array();
	foreach ( array( '', 'all', 'screen', 'print', 'only screen and (max-width: 768px)', '(min-width:981px)', '(min-width: 320px) and (max-width: 480px)', '(max-width:320px)', 'print, (max-width:600px)', '(min-width: 48em)', '(width <= 600px)', '(width>=601px)', '(orientation:landscape)', 'not all' ) as $m ) {
		$is[ $m ] = GuardNgin_Page_Css::applies( $m );
	}
	same( 'media', array( '' => true, 'all' => true, 'screen' => true, 'print' => false, 'only screen and (max-width: 768px)' => true, '(min-width:981px)' => false, '(min-width: 320px) and (max-width: 480px)' => true, '(max-width:320px)' => false, 'print, (max-width:600px)' => true, '(min-width: 48em)' => false, '(width <= 600px)' => true, '(width>=601px)' => false, '(orientation:landscape)' => false, 'not all' => false ), $is );
	$r = GuardNgin_Page_Css::rules( '@charset "x";/* } */.a > .b , .c{color:red;width:50% !important}@media (min-width:981px){.d{width:20%}}@font-face{font-family:x;width:1px}@keyframes k{from{width:0}to{width:9px}}.e::before{content:"{width:3px}";max-height:5px}@supports (display:grid){@media print{.f{width:1px}}.g{height:auto}}.h{line-height:3px;max-width:9px}.i{background:url(data:x;width:4px{);width:7px}' );
	same( 'rules', array(
		array( '.a>.b', array( 'width' => array( '50%', true ) ), true ),
		array( '.c', array( 'width' => array( '50%', true ) ), true ),
		array( '.d', array( 'width' => array( '20%', false ) ), false ),
		array( '.e::before', array( 'max-height' => array( '5px', false ) ), true ),
		array( '.f', array( 'width' => array( '1px', false ) ), false ),
		array( '.g', array( 'height' => array( 'auto', false ) ), true ),
		array( '.i', array( 'width' => array( '7px', false ) ), true ),
	), $r );
	same( 'a file that brings another one', array( null, array() ), array( GuardNgin_Page_Css::rules( '@import url("more.css");.a{width:1px}' ), GuardNgin_Page_Css::rules( '@import url("https://fonts.googleapis.com/css2?family=A;B");' ) ) );
	same( 'where a file is', array( WP_PLUGIN_DIR . '/a/b.css', WP_CONTENT_DIR . '/cache/min/1/c.css', '', '', '' ), array_map( array( 'GuardNgin_Page_Css', 'on_disk' ), array( 'https://example.com/wp-content/plugins/a/b.css?v=1', '//www.example.com/wp-content/cache/min/1/c.css', 'https://www.example.com/wp-content/../wp-config.php', 'https://cdn.example.org/wp-content/a.css', 'https://www.example.com/wp-content/a.php' ) ) );
} );

group( 'own: the widths of a phone', static function () {
	$page = static function ( $first, $design, $body = '<div class="a b"></div>' ) {
		return "<html><head><style id=\"rocket-critical-css\">$first</style><style>$design</style></head><body>$body</body></html>";
	};
	$is   = static function ( ...$p ) use ( $page ) {
		$r = GuardNgin_Page_Css::narrow( $page( ...$p ) );
		return $r['parts'];
	};
	$wide = '.a{width:48%}@media (max-width:768px){.a{width:100%}}';
	same( 'the rule for small screens is not in the list', array( '.a' => array( '48%', '100%' ) ), $is( '.a{width:48%}', $wide ) );
	same( 'control: it is there', array(), $is( $wide, $wide ) );
	same( 'the rule of a wide screen lost its condition', array( '.a' => array( '47.25%', '' ) ), $is( '.a{width:47.25%}', '@media (min-width:981px){.a{width:47.25%}}' ) );
	same( 'control: it kept it', array(), $is( '@media (min-width:981px){.a{width:47.25%}}', '@media (min-width:981px){.a{width:47.25%}}' ) );
	same( 'important wins', array(), $is( '.a{width:48%}', '.a{width:48%!important}' . $wide ) );
	same( 'not on this page', array(), $is( '.z{width:48%}', str_replace( '.a', '.z', $wide ) ) );
	same( 'the same on purpose', array(), $is( '.a{width:48%}', '.a{width:48%}' ) );
	same( 'another selector: it cannot be seen', array(), $is( '.a{width:48%}', '.a{width:48%}@media (max-width:768px){.b{width:100%}}' ) );
	same( 'a file that nobody can read: nothing is said', array( 'parts' => array(), 'whole' => false ), GuardNgin_Page_Css::narrow( $page( '.a{width:48%}', $wide, '<link rel="stylesheet" href="https://cdn.example.org/a.css"><p class="a">' ) ) );
	same( 'a page without critical CSS', null, GuardNgin_Page_Css::narrow( '<style>.a{width:48%}</style>' ) );
} );

group( 'own: the shape of an image', static function () {
	$is   = static function ( $css, $img ) {
		return GuardNgin_Page_Css::pressed( "<html><style>$css</style><body class=\"top\">$img</body></html>" );
	};
	$auto = 'img{max-width:100%;height:auto}';
	$no   = 'the design gives an image a height and no width';
	same( 'the height follows', '', $is( $auto, '<img src="a.jpg">' ) );
	same( 'all have their size', '', $is( '', '<img src="a.jpg" width="3" height="4">' ) );
	same( 'the design does not say it', 'the design does not say that the height of an image follows its width', $is( 'img{max-width:100%}', '<img src="a.jpg">' ) );
	same( 'a logo with only a height', $no, $is( $auto . '.top .logo{max-height:54px}', '<img class="logo" src="a.jpg">' ) );
	same( 'control: with a width too', '', $is( $auto . '.top .logo{max-height:54px;width:auto}', '<img class="logo" src="a.jpg">' ) );
	same( 'control: on another page', '', $is( $auto . '.foot .logo{max-height:54px}', '<img class="logo" src="a.jpg">' ) );
	same( 'in the tag itself', $no, $is( $auto, '<img style="height:40px" src="a.jpg">' ) );
	$deep = ini_get( 'pcre.backtrack_limit' );
	$jit  = ini_set( 'pcre.jit', '0' );
	$page = "<html><style>$auto</style><body class=\"top\"><img src=\"a.jpg\"><script>" . str_repeat( 'x', 9000 ) . '</script></body></html>';
	$all  = array();
	foreach ( array( '100', $deep ) as $limit ) {
		ini_set( 'pcre.backtrack_limit', $limit );
		$all[] = array( GuardNgin_Page_Css::pressed( $page ), GuardNgin_Page_Css::order( $page ) );
	}
	ini_set( 'pcre.jit', (string) $jit );
	same( 'PHP gives up on the page: that is not "no image". Control: with its usual limit', array( array( 'GuardNgin could not read the page', null ), array( '', array( array( '', false ) ) ) ), $all );
	same( 'a box around it is no image', '', $is( $auto . '.top div{height:40px}', '<div><img src="a.jpg"></div>' ) );
} );

group( 'own: points', static function () {
	$is = static function ( $s ) {
		own_rocket( $s );
		return own_points( GuardNgin_Check_Speed::rocket() );
	};
	$life = array( 'purge_cron_interval' => 10 );
	same( 'sizes by itself, and combined CSS has its own step', array( 'speed-rocket' => 'ok ', 'speed-rocket-sizes' => 'fix rocket-sizes', 'speed-cache-life' => 'ok ' ), $is( $life + array( 'minify_concatenate_css' => 1, 'image_dimensions' => 0 ) ) );
	same( 'right already', array( 'speed-rocket' => 'ok ', 'speed-cache-life' => 'ok ' ), $is( $life + array( 'minify_concatenate_css' => 0, 'image_dimensions' => 1 ) ) );
	same( 'a version without them', array( 'speed-rocket' => 'ok ', 'speed-cache-life' => 'ok ' ), $is( $life ) );
	same( '"remove unused CSS" stays with a person', array( 'speed-rocket' => 'ask ', 'speed-cache-life' => 'ok ' ), $is( $life + array( 'remove_unused_css' => 0 ) ) );
	$GLOBALS['stub_multisite'] = true;
	same( 'in a network they stay in the list', array( 'speed-rocket' => 'ask ', 'speed-cache-life' => 'ok ' ), $is( $life + array( 'image_dimensions' => 0 ) ) );
} );

group( 'own: combined CSS', static function () {
	$in = '<style id="in">.b{color:blue}</style>';
	$is = static function ( $head, $change = null, $server = null ) {
		own_rocket( array( 'minify_concatenate_css' => 1, 'image_dimensions' => 1 ) );
		$GLOBALS['own_head'] = $head;
		$good                = $GLOBALS['server'];
		$GLOBALS['server']   = static function ( $url, $args ) use ( $good, $change, $server ) {
			$r = $good( $url, $args );
			if ( $server ) {
				$r = $server( $r, $url, $args );
			}
			$r['body'] = $change && ! own_is()['minify_concatenate_css'] && ! strpos( $url, 'nowprocket' ) ? $change( $r['body'] ) : $r['body'];
			return $r;
		};
		$i = GuardNgin_Rocket_Own::combine();
		$r = GuardNgin_Fixes::apply( 'rocket-combine', 'automatic' );
		return array( $i ? $i[0]['status'] : '', $r['ok'], own_is()['minify_concatenate_css'], $r['message'], $i ? $i[0]['detail'] : '' );
	};
	$three = static function ( ...$p ) use ( $is ) {
		return array_slice( $is( ...$p ), 0, 3 );
	};
	$r = $is( '%1$s%2$s' );
	same( 'nothing between the files: by itself', array( 'fix', true, 0 ), array_slice( $r, 0, 3 ) );
	same( 'the text: look once, the old files stay, and no more than that', array( true, true, false ), array( false !== strpos( $r[4], 'Look at the website once' ), false !== strpos( $r[3], 'already stay on the disk' ), strpos( $r[4], 'disk' ) ) );
	same( 'CSS behind the files is no reason', array( 'fix', true, 0 ), $three( '%1$s%2$s' . $in ) );
	same( 'CSS for paper between them: no reason', array( 'fix', true, 0 ), $three( '%1$s<style media="print">.b{color:blue}</style>%2$s' ) );
	same( 'CSS of WP Rocket itself: no reason', array( 'fix', true, 0 ), $three( '%1$s<style id="rocket-lazyload-inline-css">.b{color:blue}</style>%2$s' ) );
	foreach ( array( 'between' => '%1$s' . $in . '%2$s', 'in front' => $in . '%1$s%2$s', 'a file from a program' => '%1$s<link rel="stylesheet" href="/?css=1">%2$s' ) as $name => $head ) {
		$r = $is( $head );
		same( "$name: not by itself", array( 'ask', false, 1, true, true ), array( $r[0], $r[1], $r[2], false !== strpos( $r[3], 'the order of the design rules can change here' ), false !== strpos( $r[4], 'GuardNgin does not switch it off by itself, because the order of the design rules can change here. Look' ) ) );
		same( "$name: after a click", array( true, 0 ), array( GuardNgin_Fixes::apply( 'rocket-combine', 'Robin' )['ok'], own_is()['minify_concatenate_css'] ) );
	}
	same( 'a file twice: not by itself', array( 'ask', false, 1 ), $three( '%1$s%2$s%1$s' ) );
	$bad = array(
		'one is missing'    => static function ( $b ) {
			return preg_replace( '~<link[^>]*look\.css[^>]*>~', '', $b );
		},
		'one is there twice' => static function ( $b ) {
			return preg_replace( '~<link[^>]*look\.css[^>]*>~', '$0$0', $b );
		},
		'another order'     => static function ( $b ) {
			return preg_replace( '~(<link[^>]*layout\.css[^>]*>)(<link[^>]*look\.css[^>]*>)~', '$2$1', $b );
		},
		'CSS came between'  => static function ( $b ) use ( $in ) {
			return preg_replace( '~<link[^>]*look\.css~', $in . '$0', $b );
		},
	);
	foreach ( $bad as $name => $change ) {
		same( "after it $name: the old value is back", array( 'fix', false, 1 ), $three( '%1$s%2$s', $change ) );
	}
	same( 'the page without WP Rocket does not open: not by itself', array( 'ask', false, 1 ), $three( '%1$s%2$s', null, static function ( $r, $url ) {
		return array( 'code' => strpos( $url, 'nowprocket' ) ? 500 : 200 ) + $r;
	} ) );
	$same = static function ( $r, $url, $args ) {
		return array( 'body' => own_page( get_option( 'wp_rocket_settings' ), false ) ) + $r; // Something keeps WP Rocket on at every address.
	};
	same( 'nobody can see what went into the one file: not by itself, and a click does it', array( array( 'ask', false, 1 ), true ), array( $three( '%1$s%2$s', null, $same ), GuardNgin_Fixes::apply( 'rocket-combine', 'Robin' )['ok'] ) );
	$none = static function ( $r, $url, $args ) {
		return array( 'code' => strpos( $args['user-agent'], 'Mobile' ) ? 503 : 200 ) + $r;
	};
	$r    = $is( '%1$s%2$s', null, $none );
	same( 'no page for phones: not by itself', array( 'ask', false, 1, true ), array( $r[0], $r[1], $r[2], false !== strpos( $r[3], 'no page for phones opened' ) ) );
	$r = GuardNgin_Fixes::apply( 'rocket-combine', 'Robin' );
	same( 'no page for phones, after a click: the real numbers', array( true, true ), array( $r['ok'], false !== strpos( $r['message'], 'looked at 1 page before and after: 1 as a computer, 0 as a phone. No page opened as a phone' ) ) );
	own_rocket( array( 'image_dimensions' => 0 ) );
	$good              = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args ) use ( $good, $none ) {
		return $none( $good( $url, $args ), $url, $args );
	};
	same( 'the sizes too', array( false, 0 ), array( GuardNgin_Fixes::apply( 'rocket-sizes', 'automatic' )['ok'], own_is()['image_dimensions'] ) );
	own_rocket( array( 'minify_concatenate_css' => 1 ) );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 200, 'headers' => array(), 'body' => own_page( array(), false ) );
	};
	$new = array( GuardNgin_Rocket_Own::combine(), own_points( GuardNgin_Check_Speed::rocket() ) );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 503, 'headers' => array(), 'body' => '' );
	};
	$i = GuardNgin_Rocket_Own::combine();
	$l = GuardNgin_Check_Speed::rocket()[0];
	same( 'no page opens: it stays in the list, and the next night looks again', array( 'ask', true, true ), array( $l['status'], false !== strpos( $l['detail'], 'combine CSS: off' ), (bool) array_filter( $i, array( 'GuardNgin_Runner', 'is_gap' ) ) ) );
	same( 'a new WP Rocket keeps the setting and does nothing: no point', array( array(), array( 'speed-rocket' => 'ok ', 'speed-cache-life' => 'ask ' ) ), $new );
} );

group( 'own: by itself, and Undo', static function () {
	foreach ( array( 'rocket-combine' => array( 'minify_concatenate_css', 1, 0 ), 'rocket-sizes' => array( 'image_dimensions', 0, 1 ) ) as $fix => $x ) {
		own_rocket( array( $x[0] => $x[1] ) );
		$r = GuardNgin_Fixes::apply( $fix, 'automatic' );
		$s = get_option( 'wp_rocket_settings' );
		same( "$fix: done, and nothing else", array( true, $x[2], 'stays', 'k' ), array( $r['ok'], (int) $s[ $x[0] ], $s['other'], $s['consumer_key'] ) );
		same( "$fix: the saved pages are gone, WP Rocket wrote none of its files", array( array(), array() ), array( $GLOBALS['saved'], $GLOBALS['own_files'] ) );
		same( "$fix: looked at as a computer and as a phone, before and after", 'rocket-combine' === $fix ? array( 'computer', 'computer', 'phone', 'phone', 'computer', 'phone' ) : array( 'computer', 'phone', 'computer', 'phone' ), $GLOBALS['agents'] );
		same( "$fix: the real numbers", true, false !== strpos( $r['message'], 'looked at 2 pages before and after: 1 as a computer, 1 as a phone.' ) );
		$GLOBALS['saved'] = array( 'new page' );
		request();
		own_saves();
		$log = GuardNgin_Fixes::log();
		same( "$fix: Undo", array( true, $x[1], array(), array() ), array( GuardNgin_Fixes::undo( end( $log )['key'] )['ok'], own_is()[ $x[0] ], $GLOBALS['saved'], $GLOBALS['own_files'] ) );
		update_option( 'wp_rocket_settings', array( 'x' => 1 ) + get_option( 'wp_rocket_settings' ) );
		same( "$fix: WP Rocket saves as before after it", array( 'asked its server', 'htaccess and config' ), $GLOBALS['own_files'] );
		same( "$fix: not again by itself", 'ask', GuardNgin_Fixes::judge( 'rocket-combine' === $fix ? GuardNgin_Rocket_Own::combine()[0] : GuardNgin_Rocket_Own::points()[ $x[0] ] )['status'] );
	}
	own_rocket( array( 'image_dimensions' => 0 ), '<style>.images .big{max-height:80px}</style>' );
	$r = GuardNgin_Fixes::apply( 'rocket-sizes', 'automatic' );
	same( 'an image would change its shape: nothing is done', array( false, 0, true ), array( $r['ok'], own_is()['image_dimensions'], false !== strpos( $r['message'], 'a height and no width' ) ) );
} );

group( 'own: another plugin stops it', static function () {
	own_rocket( array( 'minify_concatenate_css' => 1 ) );
	$hooks = static function () {
		$all = array();
		foreach ( $GLOBALS['hooks'] as $name => $h ) {
			$all[ $name ] = strpos( $name, 'rocket' ) ? array_filter( array_map( 'count', $h ) ) : array();
		}
		return array_filter( $all );
	};
	$was  = $hooks();
	$line = array( 'set' => array( 'minify_concatenate_css' => 0 ), 'see' => array() );
	foreach ( array( GuardNgin_Schedule::CLEARING => 'before the settings', 'wp_rocket_settings' => 'at the settings' ) as $option => $name ) {
		$GLOBALS['throw_on']  = $option;
		$GLOBALS['own_files'] = array();
		$stop                 = '';
		try {
			GuardNgin_Rocket_Own::finish( array( 'minify_concatenate_css' => 1 ), $line, false );
		} catch ( RuntimeException $e ) {
			$stop = $e->getMessage();
		}
		$GLOBALS['throw_on'] = '';
		same( "$name: nothing of GuardNgin is left at the hooks", array( 'another plugin stopped', $was ), array( $stop, $hooks() ) );
		update_option( 'wp_rocket_settings', array( 'other' => $name ) + get_option( 'wp_rocket_settings' ) );
		same( "$name: and somebody can save WP Rocket in the same request", array( $name, array( 'asked its server', 'htaccess and config', 'critical CSS' ) ), array( get_option( 'wp_rocket_settings' )['other'], $GLOBALS['own_files'] ) );
	}
} );

group( 'own: worse than before', static function () {
	$bad = array(
		'an error'             => static function ( $body ) {
			return array( 500, $body );
		},
		'another title'        => static function ( $body ) {
			return array( 200, str_replace( 'Shop', 'Error', $body ) );
		},
		'the page is cut off'  => static function ( $body ) {
			return array( 200, substr( $body, 0, -20 ) );
		},
		'a file is missing'    => static function ( $body ) {
			return array( 200, str_replace( '</head>', '<link rel="stylesheet" href="https://www.example.com/wp-content/cache/min/1/gone.css"></head>', $body ) );
		},
		'only the phone page'  => static function ( $body, $phone ) {
			return array( $phone ? 500 : 200, $body );
		},
	);
	foreach ( $bad as $name => $make ) {
		own_rocket( array( 'minify_concatenate_css' => 1 ) );
		$good              = $GLOBALS['server'];
		$GLOBALS['server'] = static function ( $url, $args ) use ( $good, $make ) {
			$r = $good( $url, $args );
			if ( ! own_is()['minify_concatenate_css'] ) {
				list( $r['code'], $r['body'] ) = $make( $r['body'], false !== strpos( $args['user-agent'], 'Mobile' ) );
			}
			return $r;
		};
		same( "$name: the old value is back", array( false, 1 ), array( GuardNgin_Fixes::apply( 'rocket-combine', 'automatic' )['ok'], own_is()['minify_concatenate_css'] ) );
	}
	own_rocket( array( 'minify_concatenate_css' => 1 ) );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 500, 'headers' => array(), 'body' => '' );
	};
	same( 'broken already: not touched', array( false, 1, array( 'old page' ) ), array( GuardNgin_Fixes::apply( 'rocket-combine', 'automatic' )['ok'], own_is()['minify_concatenate_css'], $GLOBALS['saved'] ) );
	own_rocket( array( 'minify_concatenate_css' => 1 ) );
	$new = array( 'set' => array( 'minify_concatenate_css' => 0 ), 'see' => array( array( home_url( '/' ), true, md5( 'Shop' ), true, true ) ) );
	same( 'PHP was killed: it goes on', array( true, 0 ), array( GuardNgin_Rocket_Own::finish( array( 'minify_concatenate_css' => 1 ), $new, false )['ok'], own_is()['minify_concatenate_css'] ) );
	same( 'the test breaks off every time: the old value', array( false, 1 ), array( GuardNgin_Rocket_Own::finish( array( 'minify_concatenate_css' => 1 ), $new, true )['ok'], own_is()['minify_concatenate_css'] ) );
	$line = array( 'old' => array( 'minify_concatenate_css' => 1 ), 'new' => $new );
	same( 'Undo a second time, after a kill', true, GuardNgin_Rocket_Own::undo( $line )['ok'] );
} );

group( 'own: critical CSS and phones', static function () {
	own_rocket( OWN_LATER );
	$i = GuardNgin_Rocket_Own::phones();
	same( 'the list makes the product narrow: a button', array( 'speed-phones' => 'ask rocket-phones' ), own_points( $i ) );
	same( 'the widths are in the result, and nobody has to read them', array( 1, 0 ), array( substr_count( $i[0]['parts'][0], '48% in place of 100% (.woocommerce div.product div.images)' ), preg_match( '~%|woocommerce|What to do~', $i[0]['detail'] ) ) );
	same( 'the page, and two sentences', 1, preg_match( '~^https?://\S+\. WP Rocket shows a page first [^.]+\. After the fix, pages can take a moment longer to appear\.$~', $i[0]['detail'] ) );
	same( 'asked as a phone', array( 'phone' ), $GLOBALS['agents'] );
	$r = GuardNgin_Fixes::apply( 'rocket-phones', 'Robin' );
	same( 'the button: all three', array( true, array( 'async_css' => 0, 'async_css_mobile' => 0, 'optimize_css_delivery' => 0, 'remove_unused_css' => 0 ), array() ), array( $r['ok'], own_is(), $GLOBALS['own_files'] ) );
	same( 'after it: no point', array(), GuardNgin_Rocket_Own::phones() );
	$log = GuardNgin_Fixes::log();
	same( 'Undo, and the critical CSS stays as it was', array( true, OWN_LATER, array() ), array( GuardNgin_Fixes::undo( end( $log )['key'] )['ok'], own_is(), $GLOBALS['own_files'] ) );

	own_rocket( OWN_LATER );
	file_put_contents( WP_PLUGIN_DIR . '/shop/small.css', '.x{width:100%}' );
	same( 'nothing to see: only an idea', array( 'speed-css-later' => 'tip rocket-phones' ), own_points( GuardNgin_Rocket_Own::phones() ) );
	unlink( WP_PLUGIN_DIR . '/shop/small.css' );
	$i = GuardNgin_Rocket_Own::phones();
	same( 'a file that cannot be read: it says so', array( 'tip', true ), array( $i[0]['status'], false !== strpos( $i[0]['detail'], 'could not read all CSS files' ) ) );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 503, 'headers' => array(), 'body' => '' );
	};
	same( 'no answer: an idea too, and not "nothing wrong"', true, false !== strpos( GuardNgin_Rocket_Own::phones()[0]['detail'], 'could not read' ) );

	own_rocket( array( 'async_css' => 0 ) + OWN_LATER );
	same( 'a new WP Rocket has the one for phones on, and it does nothing', array( array(), false ), array( GuardNgin_Rocket_Own::phones(), GuardNgin_Fixes::apply( 'rocket-phones', 'Robin' )['ok'] ) );
	own_rocket( array( 'remove_unused_css' => 1 ) + OWN_LATER );
	GuardNgin_Fixes::apply( 'rocket-phones', 'Robin' );
	same( '"remove unused CSS" keeps its switch', array( 'remove_unused_css' => 1, 'async_css' => 0, 'async_css_mobile' => 0, 'optimize_css_delivery' => 1 ), own_is() );
	own_rocket( OWN_LATER );
	$good              = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args ) use ( $good ) {
		return array( 'body' => own_page( OWN_LATER, true ) ) + $good( $url, $args );
	};
	same( 'the page still has it: back', array( false, OWN_LATER ), array( GuardNgin_Fixes::apply( 'rocket-phones', 'Robin' )['ok'], own_is() ) );
	wipe( WP_PLUGIN_DIR . '/shop' );
	wipe( WP_CONTENT_DIR . '/cache/min' );
} );
