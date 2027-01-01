<?php
/**
 * Tests of GuardNgin_Output and GuardNgin_Output_Fix: small repairs in the finished page.
 *
 * @package GuardNgin
 */

foreach ( array( 'is_admin', 'is_feed', 'is_robots', 'is_trackback', 'is_preview', 'is_customize_preview', 'is_front_page' ) as $name ) {
	if ( ! function_exists( $name ) ) {
		eval( "function $name() { return ! empty( \$GLOBALS['now_is']['$name'] ); }" );
	}
}
if ( ! function_exists( 'get_the_ID' ) ) {
	function get_the_ID() {
		return $GLOBALS['now_is']['id'];
	}
}
if ( ! function_exists( 'set_url_scheme' ) ) {
	function set_url_scheme( $url, $scheme ) {
		return preg_replace( '~^\w+:~', $scheme . ':', $url );
	}
}
require_once GUARDNGIN_DIR . 'includes/checks/speed.php';
require_once GUARDNGIN_DIR . 'includes/checks/content.php';

group( 'output: own files over https', static function () {
	$O    = 'GuardNgin_Output';
	$to   = static function ( $html ) use ( $O ) {
		return $O::change( $html, true, false );
	};
	$same = static function ( $name, $html ) use ( $to ) {
		same( "https stays: $name", $html, $to( $html ) );
	};
	foreach ( array(
		'a picture'                  => '<img src="http://www.example.com/wp-content/a.jpg" alt="x">',
		'without www, single quotes' => "<img src='http://example.com/wp-content/a.jpg'>",
		'with the port'              => '<img src="http://www.example.com:80/a.png">',
		'without quotes'             => '<img src=http://www.example.com/a.png >',
		'capitals'                   => '<IMG SRC="HTTP://WWW.Example.com/a.PNG">',
		'a style'                    => '<div style="background:url(http://www.example.com/a.png)">',
		'a style with quotes'        => '<div style="background:url(&quot;http://www.example.com/a.png&quot;)">',
		'a style with single quotes' => '<div style="background:url(&#039;http://www.example.com/a.png&#039;)">',
		'a block of styles'          => '<style>.a{background:url(http://www.example.com/a.png)}</style>',
		'a stylesheet'               => '<link rel="stylesheet" href="http://www.example.com/a.css?ver=1">',
		'a script'                   => '<script src="http://www.example.com/a.js?ver=1"></script>',
		'later loaded'               => '<img src="data:x" data-lazy-src="http://www.example.com/a.webp">',
		'in noscript'                => '<noscript><img src="http://www.example.com/a.jpg"></noscript>',
		'a link to a picture'        => '<a href="http://www.example.com/a.jpg">x</a>',
	) as $name => $html ) {
		$is = $to( $html );
		same( "https: $name", array( 0, 1 ), array( preg_match( '~http://~i', $is ), substr_count( $is, 'https://www.example.com/' ) ) );
		same( "https: $name, nothing else changed", preg_replace( '~http://(?:www\.)?example\.com(?::80)?~i', '', $html ), str_replace( 'https://www.example.com', '', $is ) );
	}
	same( 'https: sizes', '<img srcset="https://www.example.com/a-1.jpg 300w, https://www.example.com/a.jpg 600w">', $to( '<img srcset="http://www.example.com/a-1.jpg 300w, http://www.example.com/a.jpg 600w">' ) );
	$same( 'another website', '<img src="http://other.com/a.jpg">' );
	$same( 'a name that only begins the same', '<img src="http://www.example.com.evil.com/a.jpg">' );
	$same( 'a name that only ends the same', '<img src="http://notexample.com/a.jpg">' );
	$same( 'a part of the website', '<img src="http://shop.example.com/a.jpg">' );
	$same( 'another port', '<img src="http://www.example.com:8080/a.jpg">' );
	$same( 'a link to a page', '<a href="http://www.example.com/contact/">x</a>' );
	$same( 'inside of an address', '<img src="https://cdn.com/?u=http://www.example.com/a.jpg">' );
	$same( 'text that a visitor reads', '<p>http://www.example.com/a.jpg </p>' );
	$same( 'inside of a script', '<script>var a = "http://www.example.com/a.jpg", b = "<img src=\'http://www.example.com/b.jpg\'>";</script>' );
	$same( 'data', '<script type="application/ld+json">{"image":"http://www.example.com/a.jpg"}</script>' );
	$same( 'a comment', '<!-- <img src="http://www.example.com/a.jpg"> -->' );
	$same( 'what a visitor sends', '<input type="hidden" value="http://www.example.com/a.jpg">' );
	$same( 'a field for text', '<textarea><img src="http://www.example.com/a.jpg"></textarea>' );
	$same( 'code that is shown', '<pre><img src="http://www.example.com/a.jpg"></pre>' );
	$same( 'for other websites', '<meta property="og:image" content="http://www.example.com/a.jpg">' );
	$same( 'nothing to do', '<img src="https://www.example.com/a.jpg">' );
	$GLOBALS['home'] = 'http://www.example.com';
	$same( 'a website without https', '<img src="http://www.example.com/a.jpg">' );
	unset( $GLOBALS['home'] );
	$html = str_repeat( '<div class="a" data-x=\'{"a":"b>c"}\'>text</div><script>' . str_repeat( 'x<y;', 500 ) . '</script>', 300 ) . '<img src="http://www.example.com/a.jpg"></html>';
	$t    = microtime( true );
	$is   = $to( $html );
	same( 'https: a large page', array( strlen( $html ) + 1, true ), array( strlen( $is ), microtime( true ) - $t < 1 ) );
	same( 'https: with an open quote', 'https://www.example.com/b.jpg', preg_match( '~https://[^"]+~', $to( '<p class="x>broken</p> <b title=">"> <img src="http://www.example.com/b.jpg">' ), $m ) ? $m[0] : '' );

	$p = $O::plain( '<img src="http://www.example.com/a.jpg"><img src="http://www.example.com/a.jpg"><img src="http://other.com/b.jpg"><a href="http://www.example.com/c.jpg"></a><a href="http://other.com/c.jpg"></a><iframe src="http://other.com/map"></iframe><script src="http://other.com/x"></script><link rel="profile" href="http://gmpg.org/xfn/11"><script>"http://www.example.com/d.jpg"</script>' );
	same( 'seen: what a page loads', array( 'own' => array( 'http://www.example.com/a.jpg' ), 'other' => array( 'http://other.com/b.jpg', 'http://other.com/map', 'http://other.com/x' ) ), $p );
	same( 'seen: gone after the change', array(), $O::plain( $to( '<img src="http://www.example.com/a.jpg"><style>a{b:url(http://example.com/x.woff2)}</style>' ) )['own'] );
} );

group( 'output: videos', static function () {
	$O  = 'GuardNgin_Output';
	$to = static function ( $html ) use ( $O ) {
		return $O::change( $html, false, true );
	};
	same( 'video: waits for a click', '<video preload="none" controls src="a.mp4"></video>', $to( '<video controls src="a.mp4"></video>' ) );
	same( 'video: another word before', '<video preload="none" controls></video>', $to( '<video controls preload="auto"></video>' ) );
	same( 'video: the word alone', '<video preload="none" controls></video>', $to( '<video preload controls></video>' ) );
	foreach ( array( '<video autoplay muted loop src="a.mp4"></video>', '<video autoplay="autoplay" preload="auto"></video>', '<video preload="none"></video>', "<video preload='none'></video>", '<script>var a = "<video controls>";</script>', '<p>video</p>' ) as $html ) {
		same( "video stays: $html", $html, $to( $html ) );
	}
	same( 'video: counted', array( 2, 0 ), array( $O::waiting( '<video src="a"></video><video autoplay></video><video preload="metadata"></video><video preload=none></video>' ), $O::waiting( $to( '<video src="a"></video><video preload="metadata"></video>' ) ) ) );
} );

group( 'output: only whole pages for visitors', static function () {
	$O     = 'GuardNgin_Output';
	$whole = PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FINAL;
	$old   = $GLOBALS['options'];
	$hooks = $GLOBALS['hooks'];
	$on    = new ReflectionProperty( $O, 'on' );
	PHP_VERSION_ID < 80100 ? $on->setAccessible( true ) : null;
	$on->setValue( null, array() );
	$GLOBALS['options'] = array();
	$GLOBALS['hooks']   = array();
	$O::init();
	same( 'init: nothing is on, nothing runs', array( false, false ), array( isset( $GLOBALS['hooks']['template_redirect'] ), isset( $GLOBALS['hooks']['the_content'] ) ) );
	$GLOBALS['options'] = array( 'guardngin_out_https' => '' );
	$O::init();
	same( 'init: after Undo nothing runs', false, isset( $GLOBALS['hooks']['template_redirect'] ) );
	$GLOBALS['options'] = array( 'guardngin_out_https' => '1' );
	$O::init();
	same( 'init: on', array( true, false ), array( isset( $GLOBALS['hooks']['template_redirect'] ), isset( $GLOBALS['hooks']['the_content'] ) ) );
	$html = '<!DOCTYPE html><img src="http://www.example.com/a.jpg">'; // lane zoom: only a whole page.
	same( 'page: changed', '<!DOCTYPE html><img src="https://www.example.com/a.jpg">', $O::page( $html, $whole ) );
	same( 'page: in pieces, not touched', array( $html, $html, $html ), array( $O::page( $html, PHP_OUTPUT_HANDLER_START ), $O::page( $html, 0 ), $O::page( $html, PHP_OUTPUT_HANDLER_FINAL ) ) );
	same( 'page: very large, not touched', 'http', substr( $O::page( str_repeat( ' ', $O::LARGEST ) . $html, $whole ), $O::LARGEST + 25, 4 ) );
	$level = ob_get_level();
	foreach ( array( 'is_admin', 'is_feed', 'is_robots', 'is_trackback', 'is_preview', 'is_customize_preview' ) as $what ) {
		$GLOBALS['now_is'] = array( $what => true );
		if ( ! $what() ) {
			// Another part of the tests has its own function of this name.
			continue;
		}
		$O::start();
		same( "start: not for $what", $level, ob_get_level() );
	}
	$GLOBALS['now_is'] = array();
	$_GET['et_fb']     = '1';
	$O::start();
	same( 'start: not when somebody builds the page', $level, ob_get_level() );
	unset( $_GET['et_fb'] );
	ob_start();
	$O::start();
	echo $html;
	ob_end_flush();
	same( 'start: a page', '<!DOCTYPE html><img src="https://www.example.com/a.jpg">', ob_get_clean() );
	$on->setValue( null, array() );
	$GLOBALS['options'] = $old;
	$GLOBALS['hooks']   = $hooks;
} );

group( 'output: the first section', static function () {
	$O     = 'GuardNgin_Output';
	$old   = $GLOBALS['options'];
	$hooks = $GLOBALS['hooks'];
	$on    = new ReflectionProperty( $O, 'on' );
	PHP_VERSION_ID < 80100 ? $on->setAccessible( true ) : null;
	$GLOBALS['options'] = array( 'guardngin_out_still' => '7' );
	$O::init();
	$GLOBALS['now_is'] = array( 'is_front_page' => true, 'id' => 7 );
	$text              = 'a [et_pb_section disabled_on="on|off|off"]x[/et_pb_section][et_pb_section fb_built="1"]y[/et_pb_section][et_pb_section]z[/et_pb_section]';
	same( 'mark: the first that somebody sees', 'a [et_pb_section disabled_on="on|off|off"]x[/et_pb_section][et_pb_section guardngin_still="1" fb_built="1"]y[/et_pb_section][et_pb_section]z[/et_pb_section]', $O::mark( $text ) );
	same( 'mark: no section', 'text', $O::mark( 'text' ) );
	$GLOBALS['now_is']['id'] = 8;
	same( 'mark: another text on the home page', $text, $O::mark( $text ) );
	$GLOBALS['now_is'] = array( 'is_front_page' => false, 'id' => 7 );
	same( 'mark: not on the home page', $text, $O::mark( $text ) );
	$look = array( 'animation_style' => 'fade', 'title' => 'x' );
	same( 'still: outside', $look, $O::still( $look ) );
	same( 'still: the content is not touched', false, $O::enter( false, 'et_pb_section', array( 'guardngin_still' => '1' ) ) );
	same( 'still: inside', array( 'animation_style' => 'none', 'title' => 'x' ), $O::still( $look ) );
	$O::leave( 'x', 'et_pb_row' );
	same( 'still: a row ends, still inside', 'none', $O::still( $look )['animation_style'] );
	same( 'still: a part without animation', array( 'title' => 'x' ), $O::still( array( 'title' => 'x' ) ) );
	same( 'still: the section ends', array( 'x', 'fade' ), array( $O::leave( 'x', 'et_pb_section' ), $O::still( $look )['animation_style'] ) );
	$O::enter( false, 'et_pb_section', '' );
	same( 'still: the next section', 'fade', $O::still( $look )['animation_style'] );
	$on->setValue( null, array() );
	$GLOBALS['options'] = $old;
	$GLOBALS['hooks']   = $hooks;
	$GLOBALS['now_is']  = array();
} );

/**
 * A website with a page cache: pages with "guardngin-look" are always new.
 *
 * @param array $pages Path => HTML before any change.
 */
function output_site( $pages, $broken = '' ) {
	$GLOBALS['saved']  = array();
	$GLOBALS['server'] = static function ( $url ) use ( $pages, $broken ) {
		$out  = static function ( $code, $body = '', $headers = array() ) {
			return array( 'code' => $code, 'headers' => $headers, 'body' => $body );
		};
		$path = (string) preg_replace( '~\?.*~', '', substr( $url, strlen( 'https://www.example.com' ) - ( 0 === strpos( $url, 'http:' ) ? 1 : 0 ) ) );
		if ( 0 === strpos( $url, 'http:' ) && ! empty( $GLOBALS['no_force'] ) ) {
			return $out( 200 );
		}
		if ( 0 === strpos( $url, 'http:' ) && ! preg_match( '~\.jpg$~', $url ) ) {
			return $out( 301, '', array( 'Location' => 'https://www.example.com' . $path ) );
		}
		if ( preg_match( '~\.jpg$~', $path ) ) {
			return $out( 0 === strpos( $url, 'https:' ) && ! empty( $GLOBALS['no_file'] ) ? 404 : 200 );
		}
		if ( ! isset( $pages[ $path ] ) ) {
			return $out( 404 );
		}
		if ( ! strpos( $url, 'guardngin-look' ) && isset( $GLOBALS['saved'][ $path ] ) ) {
			return $out( 200, $GLOBALS['saved'][ $path ] );
		}
		$on   = static function ( $what ) {
			return ! empty( $GLOBALS['options'][ GuardNgin_Output::SWITCHES[ $what ] ] );
		};
		$html = GuardNgin_Output::change( $pages[ $path ], $on( 'https' ), $on( 'videos' ) );
		$html = $on( 'still' ) ? preg_replace( '~ et_animated~', '', $html, 1 ) : $html;
		if ( $broken && ( $on( 'https' ) || $on( 'still' ) || $on( 'videos' ) ) ) {
			return 'code' === $broken ? $out( 500 ) : $out( 200, 'half' === $broken ? substr( $html, 0, 100 ) : $pages[ $path ] );
		}
		if ( ! strpos( $url, 'guardngin-look' ) ) { // lane 155: a page with something behind the "?" is not the saved one.
			$GLOBALS['saved'][ $path ] = $html;
		}
		return $out( 200, $html );
	};
}

group( 'output: a fix with a look before and after', static function () {
	$F     = 'GuardNgin_Fixes';
	$t     = 'GuardNgin_Tools';
	$old   = $GLOBALS['options'];
	$hooks = $GLOBALS['hooks'];
	$fill  = str_repeat( '<p>text</p>', 50 );
	$pages = array(
		'/'       => '<html><img src="http://www.example.com/a.jpg"><i class="x et_animated"></i><i class="y et_animated"></i>' . $fill . '</html>',
		'/about/' => '<html><img src="http://example.com/b.jpg"><video src="/v.mp4"></video>' . $fill . '</html>',
	);
	$start = static function () {
		$GLOBALS['options'] = array( 'show_on_front' => 'page', 'page_on_front' => '7' );
		update_option( GuardNgin_Runner::RESULTS, array( 'content' => array( 'time' => time(), 'items' => array(
			GuardNgin_Tools::item( 'content-http', 'fix', 'Files that pages load without https: 2', '', 'https-files' ) + array( 'files' => array( 'http://www.example.com/a.jpg', 'http://example.com/b.jpg' ), 'pages' => array( 'https://www.example.com/about/' ) ),
			GuardNgin_Tools::tip( 'content-videos', 'Videos over 10 MB: 1', '', 'x', 'videos-later' ) + array( 'pages' => array( 'https://www.example.com/about/' ) ),
		) ) ) );
		// As in WordPress: the page cache is cleared with the option.
		$GLOBALS['saved'] = array();
	};
	$GLOBALS['hooks'] = array();
	foreach ( GuardNgin_Output::SWITCHES as $option ) {
		add_action( 'update_option_' . $option, static function () {
			$GLOBALS['saved'] = array();
		} );
	}
	foreach ( array( 'https-files' => 'guardngin_out_https', 'still-start' => 'guardngin_out_still', 'videos-later' => 'guardngin_out_videos' ) as $fix => $option ) {
		$start();
		output_site( $pages );
		$r = $F::apply( $fix, 'https-files' === $fix ? 'automatic' : 'anna' );
		same( "$fix: done", array( true, 'still-start' === $fix ? '7' : '1' ), array( $r['ok'], get_option( $option ) ) );
		$log = $F::log();
		$r   = $F::undo( end( $log )['key'] );
		same( "$fix: Undo", array( true, '' ), array( $r['ok'], (string) get_option( $option ) ) );
		foreach ( array( 'code' => '~after the change~', 'half' => '~not complete~', 'same' => '~did not change as they should~' ) as $broken => $why ) {
			$start();
			output_site( $pages, $broken );
			$r = $F::apply( $fix, 'automatic' );
			same( "$fix: worse ($broken), the old value is back", array( false, '', 1 ), array( $r['ok'], (string) get_option( $option ), preg_match( $why, $r['message'] ) ) );
		}
		$start();
		output_site( array( '/' => '<html>' . $fill . '</html>', '/about/' => '<html>' . $fill . '</html>' ) );
		$r = $F::apply( $fix, 'automatic' );
		same( "$fix: nothing there any more", array( false, '', 1 ), array( $r['ok'], (string) get_option( $option ), preg_match( '~nothing to repair any more~', $r['message'] ) ) );
		$start();
		output_site( array() );
		$r = $F::apply( $fix, 'automatic' );
		same( "$fix: the website does not answer before", array( false, '', 1 ), array( $r['ok'], (string) get_option( $option ), preg_match( '~before the change~', $r['message'] ) ) );

		// PHP is killed after the change. The next request looks at the website.
		foreach ( array( '' => true, 'code' => false ) as $broken => $ok ) {
			$start();
			output_site( $pages, $broken );
			$line = array( 'key' => 'k' . $fix, 'time' => time() - 200, 'fix' => $fix, 'by' => 'automatic', 'ok' => false, 'message' => 'PHP stopped during this fix.', 'undone' => false, 'old' => array( $option => false ), 'new' => array( $option => '1' ), 'open' => 0 );
			update_option( $F::LOG, array( $line ) );
			update_option( $option, '1' );
			update_option( GuardNgin_Schedule::FIX_OPEN, time() - 200 );
			$F::finish_open();
			$log = $F::log();
			same( "$fix: killed, " . ( $ok ? 'and it works' : 'and it is worse' ), array( $ok, $ok ? '1' : '' ), array( $log[0]['ok'], (string) get_option( $option ) ) );
			if ( $ok ) {
				same( "$fix: killed, Undo works after that", array( true, '' ), array( $F::undo( $log[0]['key'] )['ok'], (string) get_option( $option ) ) );
			}
		}
	}

	$start();
	output_site( $pages );
	$GLOBALS['no_force'] = true;
	$r                   = $F::apply( 'https-files', 'automatic' );
	same( 'https: http still works for visitors', array( false, '', 1 ), array( $r['ok'], (string) get_option( 'guardngin_out_https' ), preg_match( '~from http to https~', $r['message'] ) ) );
	unset( $GLOBALS['no_force'] );
	$start();
	$GLOBALS['no_file'] = true;
	$r                  = $F::apply( 'https-files', 'automatic' );
	same( 'https: a file is not there over https', array( false, '', 1 ), array( $r['ok'], (string) get_option( 'guardngin_out_https' ), preg_match( '~a\.jpg~', $r['message'] ) ) );
	unset( $GLOBALS['no_file'] );
	$start();
	$GLOBALS['home'] = 'http://www.example.com';
	same( 'https: the website has none', false, $F::apply( 'https-files', 'automatic' )['ok'] );
	unset( $GLOBALS['home'] );
	$start();
	update_option( 'show_on_front', 'posts' );
	same( 'still: no home page of its own', false, $F::apply( 'still-start', 'anna' )['ok'] );

	// On already, and a saved page was old.
	$start();
	output_site( $pages );
	update_option( 'guardngin_out_https', '1' );
	$r = $F::apply( 'https-files', 'automatic' );
	same( 'https: on already, only the saved pages were old', array( true, '1' ), array( $r['ok'], get_option( 'guardngin_out_https' ) ) );
	$start();
	output_site( $pages, 'same' );
	update_option( 'guardngin_out_https', '1' );
	$r = $F::apply( 'https-files', 'automatic' );
	same( 'https: on already, and it does not help', array( false, '1', 1 ), array( $r['ok'], get_option( 'guardngin_out_https' ), preg_match( '~something else makes it~', $r['message'] ) ) );
	$GLOBALS['server']  = null;
	$GLOBALS['options'] = $old;
	$GLOBALS['hooks']   = $hooks;
} );
