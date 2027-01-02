<?php
/**
 * Tests of the small repairs for people who see or hear a page in another way (GuardNgin_Output_Access), of the spam check that no form
 * uses (GuardNgin_Output_Robot), and of the saved pages after a plugin has gone (GuardNgin_Output_Gone).
 *
 * @package GuardNgin
 */

if ( ! function_exists( 'get_posts' ) ) {
	function get_posts() {
		return isset( $GLOBALS['pages'] ) ? $GLOBALS['pages'] : array(); // As in test-headers.php and test-https.php.
	}
}
if ( ! function_exists( 'wp_dequeue_script' ) ) {
	function wp_dequeue_script( $name ) {
		$GLOBALS['zoom_out'][] = $name;
	}
}

require_once __DIR__ . '/stub-people.php';
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );

// What belongs to all parts. It comes back at the end of this file, also when a test stops half-way.
$zoom_keep = array();
// tests/rocket.php is loaded only once, so what it begins with has to be there for the others too.
foreach ( array( 'steps' => array(), 'saved' => array(), 'stop_at' => 0 ) as $zoom_name => $zoom_was ) {
	$GLOBALS[ $zoom_name ] = isset( $GLOBALS[ $zoom_name ] ) ? $GLOBALS[ $zoom_name ] : $zoom_was;
}
foreach ( array( 'wpdb', 'cron', 'steps', 'saved', 'stop_at', 'server', 'now_is', 'people', 'pages' ) as $zoom_name ) {
	$zoom_keep[ $zoom_name ] = isset( $GLOBALS[ $zoom_name ] ) ? $GLOBALS[ $zoom_name ] : null;
}
unset( $GLOBALS['pages'] );

/** The tables that the search for a form asks. Posts: number => array( text, type, status ). */
class Zoom_Db extends Fake_Db {
	public $texts  = array();
	public $values = array();
	public $asked  = 0;
	/** Which question gets no answer: "posts", "options" or both. */
	public $refused = '';
	public function get_results( $q = null, $how = null ) {
		$this->asked++;
		list( $sql, $args ) = $q;
		// As the real one: every question forgets the error of the one before.
		$this->last_error = $this->broken || ( $this->refused && false !== strpos( $sql, 'FROM wp_' . $this->refused ) ) ? 'gone away' : '';
		if ( $this->last_error ) {
			return array();
		}
		$like               = static function ( $text, $words ) {
			foreach ( $words as $word ) {
				if ( false !== stripos( $text, stripslashes( trim( $word, '%' ) ) ) ) {
					return true;
				}
			}
			return false;
		};
		$out                = array();
		if ( false !== strpos( $sql, 'option_value' ) ) {
			foreach ( $this->values as $name => $value ) {
				if ( preg_match( '~^(?:widget_|et_)~', $name ) && $like( $value, array_slice( $args, 2 ) ) ) {
					$out[] = array( 'option_value' => $value );
				}
			}
			return $out;
		}
		foreach ( $this->texts as $id => list( $text, $type, $status ) ) {
			if ( $id > $args[0] && 'revision' !== $type && ! in_array( $status, array( 'trash', 'auto-draft' ), true ) && $like( $text, array_slice( $args, 1, 3 ) ) && count( $out ) < end( $args ) ) {
				$out[] = array( 'ID' => (string) $id, 'post_content' => $text );
			}
		}
		return $out;
	}
	public function get_col( $q ) {
		$out = array();
		foreach ( $this->texts as $id => list( $text, $type, $status ) ) {
			if ( 'page' === $type && 'publish' === $status && preg_match( '~\[et_pb_contact_form|\[et_pb_signup|divi/contact-form~', $text ) ) {
				$out[] = (string) $id;
			}
		}
		return array_slice( $out, 0, 2 );
	}
}

/** A page with something in its head and its body. */
function zoom_page( $body, $head = '', $html = '<html lang="en-US">' ) {
	return "<!DOCTYPE html>\n$html<head><title>x</title>$head</head><body>$body</body></html>";
}

/** What History got, newest first. */
function zoom_events() {
	return array_map( static function ( $e ) {
		return "$e[type] $e[id] $e[status] $e[title]";
	}, GuardNgin_Events::all() );
}

/** The line "viewport" after the change, without the script. */
function zoom_line( $line ) {
	$is = GuardNgin_Output_Access::change( '<html><meta name="viewport" content="' . $line . '"></html>' );
	return preg_match( '~content="([^"]*)">~', $is, $m ) ? $m[1] : $is;
}

group( 'zoom: the line "viewport"', static function () {
	$A = 'GuardNgin_Output_Access';
	foreach ( array(
		'Divi'                      => array( 'width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0', 'width=device-width, initial-scale=1.0, minimum-scale=1.0' ),
		'the word no'               => array( 'width=device-width, initial-scale=1, user-scalable=no', 'width=device-width, initial-scale=1, minimum-scale=1' ),
		'only the largest size'     => array( 'width=device-width, initial-scale=1, maximum-scale=1', 'width=device-width, initial-scale=1' ),
		'a largest size of 4.9'     => array( 'width=device-width,initial-scale=1,maximum-scale=4.9', 'width=device-width,initial-scale=1' ),
		'the smallest size is there' => array( 'width=device-width, initial-scale=1, minimum-scale=1.0, maximum-scale=1, user-scalable=no', 'width=device-width, initial-scale=1, minimum-scale=1.0' ),
		'in front'                  => array( 'user-scalable=no, maximum-scale=1, width=device-width, initial-scale=1', 'width=device-width, initial-scale=1, minimum-scale=1' ),
		'in the middle'             => array( 'width=device-width, user-scalable=no, initial-scale=1', 'width=device-width, initial-scale=1, minimum-scale=1' ),
		'semicolons, capitals'      => array( 'Width=device-width; Initial-Scale=1; User-Scalable=NO;', 'Width=device-width; Initial-Scale=1, minimum-scale=1' ),
		'spaces'                    => array( 'width = device-width, initial-scale = 1, user-scalable = no', 'width = device-width, initial-scale = 1, minimum-scale=1' ),
		'without the first size'    => array( 'width=device-width, user-scalable=no', 'width=device-width, minimum-scale=1' ),
		'a word of nobody'          => array( 'width=device-width, initial-scale=1, user-scalable=false', 'width=device-width, initial-scale=1, minimum-scale=1' ),
		'the rest stays'            => array( 'width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover', 'width=device-width, initial-scale=1, viewport-fit=cover' ),
	) as $name => list( $from, $to ) ) {
		same( "viewport: $name", $to, zoom_line( $from ) );
		same( "viewport: $name, once more changes nothing", $to, zoom_line( $to ) );
	}
	foreach ( array(
		'fine already'                 => 'width=device-width, initial-scale=1',
		'a largest size of 5'          => 'width=device-width, initial-scale=1, maximum-scale=5',
		'allowed'                      => 'width=device-width, initial-scale=1, user-scalable=yes',
		'allowed as a number'          => 'width=device-width, initial-scale=1, user-scalable=1',
		'a page with a fixed width'    => 'width=1100, user-scalable=no',
		'may get smaller'              => 'width=device-width, initial-scale=1, minimum-scale=0.5, user-scalable=no',
		'the same word twice'          => 'width=device-width, initial-scale=1, user-scalable=no, user-scalable=yes',
		'a size that is no number'     => 'width=device-width, initial-scale=auto, user-scalable=no',
		'smaller than the first size'  => 'width=device-width, initial-scale=1, maximum-scale=0.5',
		'not clear'                    => 'width=device-width, initial-scale=1, user-scalable=no, {x}',
		'nothing'                      => '',
	) as $name => $line ) {
		same( "viewport stays: $name", $line, zoom_line( $line ) );
	}
	$line = 'width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0';
	$meta = '<meta name="viewport" content="' . $line . '" />';
	$is   = $A::change( zoom_page( '<p>x</p>', $meta . '<link rel="x">' ) );
	same( 'viewport: the script stands right behind it, with the line as it was', 1, preg_match( '~<meta name="viewport" content="width=device-width, initial-scale=1\.0, minimum-scale=1\.0" /><script id="guardngin-zoom"[^>]*>[^<]*guardngin_zoom[^<]*"' . preg_quote( $line, '~' ) . '"\)</script><link rel="x">~', $is ) );
	same( 'viewport: nothing else changed', zoom_page( '<p>x</p>', $meta . '<link rel="x">' ), str_replace( 'initial-scale=1.0, minimum-scale=1.0', 'initial-scale=1.0, maximum-scale=1.0, user-scalable=0', preg_replace( '~<script.*?</script>~', '', $is ) ) );
	same( 'viewport: once more changes nothing', $is, $A::change( $is ) );
	same( 'viewport: without the script nothing', zoom_page( '', $meta ), $A::change( zoom_page( '', $meta ), false ) );
	same( 'viewport: a website that forbids scripts in the page', zoom_page( '', '<meta http-equiv="Content-Security-Policy" content="script-src \'self\'">' . $meta ), $A::change( zoom_page( '', '<meta http-equiv="Content-Security-Policy" content="script-src \'self\'">' . $meta ) ) );
	$two = '<meta name="viewport" content="width=device-width, initial-scale=1">';
	same( 'viewport: two lines, the last one counts and is fine', zoom_page( '', $meta . $two ), $A::change( zoom_page( '', $meta . $two ) ) );
	same( 'viewport: two lines, the last one counts', array( 1, true ), array( substr_count( $A::change( zoom_page( '', $two . $meta ) ), 'guardngin-zoom' ), false === strpos( $A::change( zoom_page( '', $two . $meta ) ), '<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum' ) ) );
	foreach ( array( "<script>var a='$meta';</script>", "<!-- $meta -->", "<textarea>$meta</textarea>", "<noscript>$meta</noscript>", '<p data-x=\'' . $meta . '\'>x</p>', str_replace( 'viewport', 'Viewport', $meta ) ) as $html ) {
		same( 'viewport: not this one: ' . substr( $html, 0, 12 ), zoom_page( $html ), $A::change( zoom_page( $html ) ) );
	}
	foreach ( array( '' => true, 'upgrade-insecure-requests' => true, "frame-ancestors 'self'" => true, "script-src 'self' 'unsafe-inline'" => true, "default-src 'self'" => false, "script-src 'self'" => false, "img-src *; script-src 'self' https://x.com" => false, "script-src 'unsafe-inline' 'nonce-abc'" => false, "script-src 'unsafe-inline' 'sha256-abc'" => false, "default-src * 'unsafe-inline', script-src 'self'" => false ) as $rule => $want ) {
		same( "rule for scripts: $rule", $want, $A::may( $rule ) );
	}
} );

group( 'zoom: the main part', static function () {
	$A   = 'GuardNgin_Output_Access';
	$to  = static function ( $html ) use ( $A ) {
		return $A::change( zoom_page( $html ) );
	};
	$div = '<div id="main-content"><div class="container">x</div></div>';
	same( 'main: Divi', zoom_page( '<div role="main" id="main-content"><div class="container">x</div></div>' ), $to( $div ) );
	same( 'main: with a class', zoom_page( "<div role=\"main\" class='a' id='main-content'>x</div>" ), $to( "<div class='a' id='main-content'>x</div>" ) );
	foreach ( array(
		'there is one'              => "<main>x</main>$div",
		'there is one by its role'  => "<section role=\"main\">x</section>$div",
		'there is one without quotes' => "<section role=main>x</section>$div",
		'two of them'               => $div . $div,
		'the second in a template'  => "$div<template>$div</template>",
		'it has another role'       => '<div id="main-content" role="region">x</div>',
		'hidden'                    => '<div id="main-content" aria-hidden="true">x</div>',
		'a style asks for the role' => "<style>[role='main'] { color: red }</style>$div",
		'another tag'               => '<section id="main-content">x</section>',
		'another name'              => '<div id="main-content-2">x</div><div id="my-main-content">x</div><div class="main-content">x</div>',
		'in a script'               => "<script>a='$div'</script>",
		'in a comment'              => "<!-- $div -->",
		'in an attribute'           => '<p title=\'<div id="main-content">\'>x</p>',
	) as $name => $html ) {
		same( "main stays: $name", zoom_page( $html ), $to( $html ) );
	}
	same( 'main: words that only begin so', 1, substr_count( $to( '<nav role="navigation" data-role="main">x</nav><i class="main-role">main</i>' . $div ), ' role="main"' ) );
} );

group( 'zoom: names', static function () {
	$A  = 'GuardNgin_Output_Access';
	$to = static function ( $html, $tag = '<html lang="en-US">' ) use ( $A ) {
		return preg_match_all( '~<(?:a|button) aria-label="([^"]*)"~', $A::change( zoom_page( $html, '', $tag ) ), $m ) ? implode( ',', $m[1] ) : '';
	};
	foreach ( array(
		'https://www.facebook.com/shop'           => 'Facebook',
		'http://fb.com/shop'                      => 'Facebook',
		'//m.facebook.com/shop'                   => 'Facebook',
		'https://instagram.com/shop/'             => 'Instagram',
		'https://www.tiktok.com/@shop'            => 'TikTok',
		'https://youtu.be/abc'                    => 'YouTube',
		'https://www.youtube.com/c/x'             => 'YouTube',
		'https://my.linkedin.com/company/x'       => 'LinkedIn',
		'https://x.com/shop'                      => 'X',
		'https://twitter.com/shop'                => 'X',
		'https://wa.me/60120000000?text=Hi'       => 'WhatsApp',
		'https://api.whatsapp.com/send?phone=6'   => 'WhatsApp',
		'whatsapp://send?phone=6'                 => 'WhatsApp',
		'https://shopee.com.my/shop'              => 'Shopee',
		'https://shopee.sg/shop'                  => 'Shopee',
		'https://www.lazada.com.my/shop/x'        => 'Lazada',
		'https://www.example.com/'                => '',
		'https://notfacebook.com/'                => '',
		'https://facebook.com.evil.com/'          => '',
		'https://netflix.com/'                    => '',
		'https://www.example.com/?u=facebook.com' => '',
		'https://shopee.example.com/'             => '',
		'mailto:a@facebook.com'                   => '',
		'#facebook'                               => '',
	) as $url => $name ) {
		same( "network: $url", $name, $to( '<a href="' . $url . '"><img src="/a.png"></a>' ) );
	}
	$a = static function ( $in, $more = '' ) use ( $to ) {
		return $to( '<a class="b" href="https://www.facebook.com/x"' . $more . '>' . $in . '</a>' );
	};
	foreach ( array(
		'a picture'                      => '<img src="a.png">',
		'a picture with an empty text'   => '<img src="a.png" alt="">',
		'a picture with one space'       => "<img alt=' ' src='a.png'>",
		'a picture of Divi'              => '<span class="et_pb_image_wrap "><img decoding="async" src="a.png" alt="" title="" /></span>',
		'an icon'                        => '<i class="fab fa-facebook"></i>',
		'an icon that hides'             => '<i class="fab fa-facebook" aria-hidden="true"></i>',
		'an icon of Divi'                => '<span class="et-pb-icon">&#xe093;</span>',
		'an icon of Divi that is a sign' => '<span class="et_pb_image_wrap"><span class="et-waypoint et_pb_animation_top et-pb-icon">!</span></span>',
		'a letter of an icon font'       => "<span>\u{E093}</span>",
		'a drawing'                      => '<svg viewBox="0 0 1 1"><style>.a{fill:red}</style><path d="M0 0"/></svg>',
		'nothing, the style shows it'    => '',
		'only space'                     => " \n\t&nbsp;&#8203; ",
		'a comment'                      => '<!-- Facebook --><img src="a.png">',
	) as $name => $in ) {
		same( "link: $name", 'Facebook', $a( $in ) );
	}
	foreach ( array(
		'a word'                     => 'Follow us',
		'a word behind the picture'  => '<img src="a.png"> Follow us',
		'a number'                   => '<i></i>3',
		'a picture with a text'      => '<img src="a.png" alt="Our page">',
		'one of two pictures'        => '<img src="a.png" alt=""><img src="a.png" alt="Our page">',
		'a text without quotes'      => '<img src=a.png alt=Page>',
		'a text for screen readers'  => '<i></i><span class="screen-reader-text">Facebook</span>',
		'a drawing with a name'      => '<svg><title>Our page</title><path/></svg>',
		'a name inside'              => '<i aria-label="Our page"></i>',
		'a title inside'             => '<i title="Our page"></i>',
		'a button'                   => '<button></button>',
		'bytes that are no text'     => "\xff",
	) as $name => $in ) {
		same( "link stays: $name", '', $a( $in ) );
	}
	foreach ( array( ' title="Our page"', ' aria-labelledby="x"', ' aria-hidden="true"', ' tabindex="-1"', ' role="presentation"' ) as $more ) {
		same( "link stays:$more", '', $a( '<i></i>', $more ) );
	}
	same( 'link: with a name, no second one', '', $a( '<i></i>', ' aria-label="Us"' ) );
	same( 'link: an empty title is no name', 'Facebook', $a( '<i></i>', ' title=""' ) );
	$li = '<li class="et-social-icon et-social-facebook">' . "\n\t" . '<a href="https://www.facebook.com/x" class="icon">' . "\n\t" . '<span>Facebook</span></a></li>';
	same( 'header of Divi: its style hides the word', 'Facebook', $to( $li ) );
	same( 'the same word somewhere else can be seen', '', $to( str_replace( '<li class="et-social-icon et-social-facebook">', '<li class="x">', $li ) ) );
	foreach ( array( "<script>var a='<a href=\"https://facebook.com/x\"><i></i></a>';</script>", '<!-- <a href="https://facebook.com/x"><i></i></a> -->', '<textarea><a href="https://facebook.com/x"><i></i></a></textarea>', '<p data-html="<a href=\'https://facebook.com/x\'><i></i></a>">x</p>', '<a href="https://facebook.com/x"><i></i>' ) as $html ) {
		same( 'link: not in ' . substr( $html, 0, 10 ), zoom_page( $html ), $A::change( zoom_page( $html ) ) );
	}

	$menu = '<button type="button" class="et_pb_menu__icon et_pb_menu__search-button"></button><button type="button" class="et_pb_menu__icon et_pb_menu__close-search-button"></button><button type="submit" id="searchsubmit_header"></button>';
	same( 'search of Divi', 'Search,Close search,Search', $to( $menu ) );
	same( 'search of Divi: not in another language', '', $to( $menu, '<html lang="ms-MY">' ) );
	same( 'search of Divi: the language is not known', '', $to( $menu, '<html>' ) );
	same( 'networks in every language', 'Facebook', $to( $li, '<html lang="zh-CN">' ) );
	same( 'search of Divi: has a name', '', $to( '<button class="et_pb_menu__search-button">Find</button><button class="et_pb_menu__search-button" title="Find"></button>' ) );
	same( 'another button', '', $to( '<button class="hamburger"></button>' ) );

	$sum = '<p class="clearfix"><span class="et_pb_contact_captcha_question">3 + 7</span> = <input type="text" size="2" class="input et_pb_contact_captcha" data-first_digit="3" name="et_pb_contact_captcha_0"></p>';
	$is  = $A::change( zoom_page( $sum . $sum ) );
	same( 'sum: the field points at the question beside it', array( array( 'guardngin-sum-1', 'guardngin-sum-2' ), array( 'guardngin-sum-1', 'guardngin-sum-2' ) ), array( preg_match_all( '~<span id="([^"]+)" class="et_pb_contact_captcha_question">3 \+ 7</span>~', $is, $m ) ? $m[1] : 0, preg_match_all( '~<input aria-labelledby="([^"]+)" type="text"~', $is, $m ) ? $m[1] : 0 ) );
	same( 'sum: nothing else changed', zoom_page( $sum . $sum ), preg_replace( '~ (?:id|aria-labelledby)="guardngin-sum-\d"~', '', $is ) );
	same( 'sum: once more changes nothing', $is, $A::change( $is ) );
	same( 'sum: the question has an id', 1, substr_count( $A::change( zoom_page( str_replace( '<span ', '<span id="q" ', $sum ) ) ), ' aria-labelledby="q"' ) );
	foreach ( array( 'a name' => str_replace( '<input', '<input aria-label="Sum"', $sum ), 'a word in the field' => str_replace( '<input', '<input placeholder="Sum"', $sum ), 'a label' => '<label for="s">x</label>' . str_replace( '<input', '<input id="s"', $sum ), 'another field' => str_replace( 'input et_pb_contact_captcha"', 'input"', $sum ), 'not beside it' => str_replace( ' = ', ' = <br>', $sum ) ) as $name => $html ) {
		same( "sum stays: $name", zoom_page( $html ), $A::change( zoom_page( $html ) ) );
	}
} );

group( 'zoom: a page that is not understood goes out as it came', static function () {
	$A    = 'GuardNgin_Output_Access';
	$good = '<meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no"><div id="main-content"><a href="https://facebook.com/x"><i></i></a></div>';
	same( 'all three in one page', 4, count( $A::edits( zoom_page( $good ) ) ) );
	foreach ( array( 'a script without an end' => '<script>var a = 1;', 'a comment without an end' => '<!-- x', 'a style without an end' => '<style>a{}', 'a field without an end' => '<textarea>x' ) as $name => $bad ) {
		same( $name, zoom_page( $good . $bad ), $A::change( zoom_page( $good . $bad ) ) );
	}
	foreach ( array( '<html amp lang="en">', '<html ⚡ lang="en">' ) as $tag ) {
		same( "a page for AMP: $tag", zoom_page( $good, '', $tag ), $A::change( zoom_page( $good, '', $tag ) ) );
	}
	same( 'no page', array( '', 'x', '{"a":1}' ), array( $A::change( '' ), $A::change( 'x' ), $A::change( '{"a":1}' ) ) );
	$odd = '<p title=\'it\'s\'>a</p><a title="x>y" href=/z>b</a><p class="a" "b>c</p><img alt="5 > 3"><script>if(a<b){c("<\/div>")}</script>';
	$is  = $A::change( zoom_page( $odd . $good . $odd ) );
	same( 'odd tags around it stay', array( 2, 4 ), array( substr_count( $is, $odd ), count( $A::edits( zoom_page( $odd . $good . $odd ) ) ) ) );

	// A page of 500 KB as Divi makes it.
	$row  = '<div class="et_pb_section et_pb_section_1 et_section_regular"><div class="et_pb_row et_pb_row_2"><div class="et_pb_column et_pb_column_4_4 et_pb_css_mix_blend_mode_passthrough"><div class="et_pb_module et_pb_text"><div class="et_pb_text_inner"><p>Some text that a visitor reads, with a <a href="/contact/">link</a>.</p></div></div><a href="https://www.instagram.com/x"><span class="et-pb-icon">&#xe09a;</span></a></div></div></div><script>var a="' . str_repeat( 'x<y;', 40 ) . '";</script>';
	$html = zoom_page( '<div id="main-content">' . str_repeat( $row, (int) ceil( 470000 / strlen( $row ) ) ) . '</div>', '<style>' . str_repeat( '.a{color:red}', 2400 ) . '</style>' . substr( $good, 0, strpos( $good, '<div' ) ) );
	$best = 9;
	for ( $i = 0; $i < 5; $i++ ) {
		$t    = worked();
		$is   = $A::change( $html );
		$best = min( $best, worked() - $t );
	}
	same( 'a page of 500 KB', array( true, true ), array( strlen( $html ) > 490000, substr_count( $is, 'aria-label="Instagram"' ) > 500 ) );
	same( 'in less than 50 ms, also on a slow Mac', true, $best < 0.05 );
	getenv( 'GN_SAY' ) && print( 'access: ' . strlen( $html ) . ' bytes, ' . count( $A::edits( $html ) ) . ' places, ' . round( $best * 1000, 2 ) . " ms\n" );
} );

/** Divi's script and the one of Google, as Divi writes them. */
const ZOOM_ROBOT = '<script src="https://www.google.com/recaptcha/api.js?render=x" id="et-recaptcha-v3-js"></script><script id="et-core-api-spam-recaptcha-js" src="/core/admin/js/recaptcha.js"></script>';

/**
 * A website with a page cache. What GuardNgin turned on works in it.
 *
 * @param array  $pages  Path or number of the page => HTML before any change.
 * @param string $broken What goes wrong after the change.
 * @param array  $more   Headers of every answer.
 */
function zoom_site( $pages, $broken = '', $more = array() ) {
	$GLOBALS['saved']    = array();
	$GLOBALS['zoom_got'] = 0;
	$GLOBALS['server']   = static function ( $url ) use ( $pages, $broken, $more ) {
		$GLOBALS['zoom_got']++;
		$url  = html_entity_decode( $url );
		$path = preg_match( '~[?&]p=(\d+)~', $url, $m ) ? $m[1] : (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( ! isset( $pages[ $path ] ) ) {
			return array( 'code' => 404, 'headers' => array(), 'body' => '' );
		}
		$look = false !== strpos( $url, 'guardngin-look' );
		if ( ! $look && isset( $GLOBALS['saved'][ $path ] ) ) {
			return array( 'code' => 200, 'headers' => $more, 'body' => $GLOBALS['saved'][ $path ] );
		}
		$html   = is_callable( $pages[ $path ] ) ? $pages[ $path ]() : $pages[ $path ];
		$access = (string) get_option( 'guardngin_out_access', '' );
		$robot  = (string) get_option( 'guardngin_out_robot', '' );
		$old    = $html;
		$html   = $access ? GuardNgin_Output_Access::change( $html, '2' !== $access ) : $html;
		$html   = $robot && false === strpos( $html, 'et_pb_recaptcha_enabled' ) ? str_replace( ZOOM_ROBOT, '', $html ) : $html;
		if ( $broken && ( $access || $robot ) ) {
			$html = array( 'code' => '', 'half' => substr( $html, 0, 100 ), 'same' => $old, 'form' => str_replace( '<input', '<b', $html ), 'grown' => str_replace( '</body>', str_repeat( '<b>x</b>', 500 ) . '</body>', $html ) )[ $broken ];
			return array( 'code' => 'code' === $broken ? 500 : 200, 'headers' => $more, 'body' => $html );
		}
		$GLOBALS['saved'][ $path ] = $html;
		return array( 'code' => 200, 'headers' => $more, 'body' => $html );
	};
}

/** Look at the website as the round does it. Gives the lines in History, and how many requests it needed. */
function zoom_look() {
	$n   = 0;
	$job = new GuardNgin_Job();
	do {
		$out       = GuardNgin_Runner::step( 'content', 'help', $job );
		$job->data = json_decode( json_encode( $job->data ), true );
	} while ( null === $out && ++$n < 20 );
	same( 'the look makes no point for the dashboard', array(), $out );
	return array_map( static function ( $l ) {
		return $l['fix'] . ' ' . ( $l['ok'] ? 'ok' : 'no' ) . ' ' . $l['by'];
	}, GuardNgin_Fixes::log() );
}

group( 'zoom: in the finished page', static function () {
	$O     = 'GuardNgin_Output';
	$whole = PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FINAL;
	$on    = new ReflectionProperty( $O, 'on' );
	PHP_VERSION_ID < 80100 ? $on->setAccessible( true ) : null;
	$html = zoom_page( '<div id="main-content"><img src="http://www.example.com/a.jpg"></div>', '<meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no">' );
	$see  = static function ( $options, $phase ) use ( $O, $on, $html ) {
		$GLOBALS['hooks']   = array();
		$GLOBALS['options'] = $options;
		$on->setValue( null, array() );
		$O::init();
		$is = $O::page( $html, $phase );
		$on->setValue( null, array() );
		return array( substr_count( $is, 'guardngin-zoom' ), substr_count( $is, 'role="main"' ), substr_count( $is, 'https://www' ), isset( $GLOBALS['hooks']['template_redirect'] ), apply_filters( 'rocket_delay_js_exclusions', array( 'x' ) ), apply_filters( 'rocket_excluded_inline_js_content', array( 'x' ) ) );
	};
	same( 'page: on', array( 1, 1, 0, true, array( 'x', 'guardngin-zoom' ), array( 'x', 'guardngin_zoom' ) ), $see( array( 'guardngin_out_access' => '1' ), $whole ) );
	same( 'page: on, without the line "viewport"', array( 0, 1, 0 ), array_slice( $see( array( 'guardngin_out_access' => '2' ), $whole ), 0, 3 ) );
	same( 'page: together with another switch', array( 1, 1, 1 ), array_slice( $see( array( 'guardngin_out_access' => '1', 'guardngin_out_https' => '1' ), $whole ), 0, 3 ) );
	same( 'page: in pieces, not touched', array( 0, 0, 0 ), array_slice( $see( array( 'guardngin_out_access' => '1' ), PHP_OUTPUT_HANDLER_START ), 0, 3 ) );
	same( 'page: off', array( 0, 0, 0, false, array( 'x' ), array( 'x' ) ), $see( array(), $whole ) );
	$js = sprintf( GuardNgin_Output_Access::SCRIPT, '"x"' );
	// A rule in the headers of this answer forbids the small script.
	$GLOBALS['hooks']   = array();
	$GLOBALS['options'] = array( 'guardngin_out_access' => '1', 'guardngin_out_https' => '1', 'guardngin_out_videos' => '1' );
	$O::init();
	$with = static function ( ...$lines ) use ( $O, $html ) {
		$is = $O::repaired( $html, $lines );
		return array( substr_count( $is, 'guardngin-zoom' ), substr_count( $is, 'role="main"' ), substr_count( $is, 'https://www' ) );
	};
	same( 'page: headers that say nothing about it', array( 1, 1, 1 ), $with( 'X-Powered-By: PHP', 'Content-Type: text/html; charset=UTF-8', 'Content-Security-Policy: upgrade-insecure-requests' ) );
	same( 'page: a header forbids scripts in the page', array( 0, 1, 1 ), $with( 'Content-Type: text/html', "Content-Security-Policy: script-src 'self'" ) );
	same( 'page: the second of two headers forbids them', array( 0, 1, 1 ), $with( 'content-security-policy: upgrade-insecure-requests', "content-security-policy: default-src 'self'" ) );
	same( 'page: a header that only reports', array( 1, 1, 1 ), $with( "Content-Security-Policy-Report-Only: default-src 'self'" ) );
	foreach ( array( 'Content-Type: application/json', 'Content-Length: 5', 'Content-Encoding: gzip' ) as $line ) {
		same( "page: not with $line", array( 0, 0, 0 ), $with( $line ) );
	}

	// Sent as "text/html", and no page.
	$inside = "<html lang='en'><meta name='viewport' content='width=device-width, initial-scale=1, user-scalable=no'><div id='main-content'><a href='https://www.facebook.com/x'></a><img src='http://www.example.com/a.jpg'><video src='/a.mp4'></video></div></html>";
	$part   = '<div id="main-content"><a href="https://www.facebook.com/x"></a><img src="http://www.example.com/a.jpg"><video src="/a.mp4"></video></div>';
	foreach ( array(
		'JSON, quotes of one kind'     => '{"html":"' . $inside . '","ok":true}',
		'JSON as WordPress writes it'  => json_encode( array( 'success' => true, 'data' => $inside ) ),
		'JSON, a list'                 => '["' . $inside . '"]',
		'JSON, only a text'            => '"' . $inside . '"',
		'JSON behind a space'          => "\n " . '{"html":"' . $inside . '"}',
		'a function with JSON'         => '/**/jQuery123({"html":"' . $inside . '"});',
		'XML'                          => '<?xml version="1.0" encoding="UTF-8"?><data><![CDATA[' . $inside . ']]></data>',
		'an answer of WordPress in XML' => "<?xml version='1.0' standalone='yes'?><wp_ajax><response_data><![CDATA[$inside]]></response_data></wp_ajax>",
		'a feed'                       => '<?xml version="1.0"?><rss version="2.0"><channel><item><description>' . $inside . '</description></item></channel></rss>',
		'a feed without its first line' => '<rss version="2.0"><channel><item><description>' . $inside . '</description></item></channel></rss>',
		'a picture'                    => '<svg xmlns="http://www.w3.org/2000/svg"><foreignObject>' . $inside . '</foreignObject></svg>',
		'a picture with its first line' => '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "x"><svg>' . $inside . '</svg>',
		'a part for a script'          => $part,
		'a part behind a comment'      => "<!-- part -->\n" . $part,
		'a comment without its end'    => '<!-- ' . $inside,
		'a page in a comment'          => "<!-- $inside -->" . $part,
		'another tag'                  => '<html-part>' . $part . '</html-part>',
		'text'                         => 'ok ' . $inside,
		'nothing'                      => '',
	) as $name => $body ) {
		same( "no page: $name", array( false, $body, $body ), array( $O::is_page( $body ), $O::page( $body, $whole ), GuardNgin_Output_Access::change( $body ) ) );
	}
	$page = '<html lang="en"><div id="main-content"><img src="http://www.example.com/a.jpg"></div></html>';
	foreach ( array( '' => 'begins with its tag', '<!DOCTYPE html>' => 'a doctype', "\xEF\xBB\xBF<!doctype html>\n" => 'the mark of a file', "\n\n \xEF\xBB\xBF\t<!DOCTYPE HTML PUBLIC \"-//W3C//DTD XHTML 1.0 Transitional//EN\" \"x\">" => 'an old doctype behind empty lines', "<!-- a - b -- c -->\n<!-- <p> --><!DOCTYPE html>" => 'comments in front' ) as $front => $name ) {
		same( "a page: $name", array( true, 1, 1 ), array( $O::is_page( $front . $page ), substr_count( $O::page( $front . $page, $whole ), 'role="main"' ), substr_count( $O::page( $front . $page, $whole ), 'https://www' ) ) );
	}
	same( 'a page: nothing but comments, very long', false, $O::is_page( str_repeat( '<!-- - -- -->' . "\n", 200000 ) ) );
	$on->setValue( null, array() );
	same( 'script: WP Rocket finds it by both words', array( 1, 1 ), array( substr_count( $js, 'id="guardngin-zoom"' ), (int) ( strpos( $js, 'guardngin_zoom' ) > strpos( $js, '>' ) ) ) );
} );

group( 'zoom: turned on by itself, with a look before and after', static function () {
	$F    = 'GuardNgin_Fixes';
	$db   = $GLOBALS['wpdb'];
	$GLOBALS['wpdb'] = new Zoom_Db();
	$meta = '<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0">';
	$fill = str_repeat( '<p>text</p>', 50 );
	$form = '<form><input name="a"><textarea></textarea></form>';
	$divi = zoom_page( '<div id="main-content">' . $fill . $form . '</div>', $meta );
	$good = zoom_page( '<main>' . $fill . '</main>' );
	$start = static function ( $pages, $broken = '', $more = array() ) {
		$GLOBALS['options'] = array();
		$GLOBALS['hooks']   = array();
		foreach ( GuardNgin_Output::SWITCHES as $option ) {
			add_action( 'update_option_' . $option, static function () {
				$GLOBALS['saved'] = array();
			} );
		}
		zoom_site( $pages, $broken, $more );
	};
	$start( array( '/' => $divi ) );
	GuardNgin_Tools::get( home_url( '/' ) );
	same( 'access: done by itself', array( 'access-help ok automatic' ), zoom_look() );
	same( 'access: the switch is on, and a visitor gets the new page', array( '1', 1 ), array( get_option( 'guardngin_out_access' ), substr_count( GuardNgin_Tools::get( home_url( '/' ) )['body'], 'role="main"' ) ) );
	$got = $GLOBALS['zoom_got'];
	same( 'access: the next look does nothing', array( array( 'access-help ok automatic' ), 0 ), array( zoom_look(), $GLOBALS['zoom_got'] - $got ) );
	$log = $F::log();
	same( 'access: Undo', array( true, '', 0 ), array( $F::undo( end( $log )['key'] )['ok'], (string) get_option( 'guardngin_out_access' ), substr_count( GuardNgin_Tools::get( home_url( '/' ) )['body'], 'role="main"' ) ) );
	same( 'access: after Undo it does not come back by itself', array( 1, '' ), array( count( zoom_look() ), (string) get_option( 'guardngin_out_access' ) ) );

	$start( array( '/' => $good ) );
	same( 'access: nothing to do, no line', array( array(), 1 ), array( zoom_look(), $GLOBALS['zoom_got'] ) );
	$start( array() );
	same( 'access: the website does not open, no line', array(), zoom_look() );
	foreach ( array( 'code' => '~after the change~', 'half' => '~not complete~', 'same' => '~did not change as they should~', 'form' => '~not the same after~', 'grown' => '~not the same after~' ) as $broken => $why ) {
		$start( array( '/' => $divi ), $broken );
		same( "access: worse ($broken), the old value is back", array( array( 'access-help no automatic' ), '', 1 ), array( zoom_look(), (string) get_option( 'guardngin_out_access' ), preg_match( $why, $F::log()[0]['message'] ) ) );
		$got = $GLOBALS['zoom_got'];
		same( "access: worse ($broken), not again in the next round", array( 1, 0 ), array( count( zoom_look() ), $GLOBALS['zoom_got'] - $got ) );
	}
	// A page that shows something else every time, and once another number of fields.
	$n = 0;
	$start( array( '/' => static function () use ( $divi, &$n ) {
		return str_replace( '</form>', ( 4 === ++$n ? '<input name="b">' : '' ) . '</form>' . str_repeat( '<b>x</b>', $n % 3 ), $divi );
	} ) );
	same( 'access: a page that differs by itself gets a second chance', array( 'access-help ok automatic' ), zoom_look() );
	$start( array( '/' => $divi ), '', array( 'content-security-policy' => "default-src 'self'" ) );
	same( 'access: a website that forbids scripts in the page gets the rest', array( array( 'access-help ok automatic' ), '2', 0, 1, 0 ), array( zoom_look(), get_option( 'guardngin_out_access' ), substr_count( GuardNgin_Tools::get( home_url( '/' ) )['body'], 'guardngin-zoom' ), substr_count( GuardNgin_Tools::get( home_url( '/' ) )['body'], 'role="main"' ), substr_count( $F::log()[0]['message'], 'two fingers' ) ) );

	$start( array( '/' => $divi ) );
	GuardNgin_Again::$now = true;
	same( 'access: not in the hourly look', array( array(), 0 ), array( zoom_look(), $GLOBALS['zoom_got'] ) );
	GuardNgin_Again::$now = false;

	// No time left in this request: the next one does it, and opens no page twice.
	$start( array( '/' => $divi ) );
	$clock = new ReflectionProperty( 'GuardNgin_Job', 'clock' );
	PHP_VERSION_ID < 80100 ? $clock->setAccessible( true ) : null;
	$clock->setValue( null, array( microtime( true ) - 7, 10 ) );
	$job = new GuardNgin_Job();
	same( 'access: late in a request it waits for the next one', array( null, array(), 1 ), array( GuardNgin_Output_Look::help( $job ), $F::log(), $GLOBALS['zoom_got'] ) );
	$clock->setValue( null, null );
	GuardNgin_Output_Look::help( $job );
	same( 'access: and then it is done', '1', get_option( 'guardngin_out_access' ) );

	// PHP is killed after the change.
	foreach ( array( '' => true, 'code' => false ) as $broken => $ok ) {
		$start( array( '/' => $divi ), $broken );
		$line = array( 'key' => 'k', 'time' => time() - 200, 'fix' => 'access-help', 'by' => 'automatic', 'ok' => false, 'message' => 'PHP stopped during this fix.', 'undone' => false, 'old' => array( 'guardngin_out_access' => false ), 'new' => array( 'guardngin_out_access' => '1' ), 'open' => 0 );
		update_option( $F::LOG, array( $line ) );
		update_option( 'guardngin_out_access', '1' );
		update_option( GuardNgin_Schedule::FIX_OPEN, time() - 200 );
		$F::finish_open();
		same( 'access: killed, ' . ( $ok ? 'and it works' : 'and it is worse' ), array( $ok, $ok ? '1' : '' ), array( $F::log()[0]['ok'], (string) get_option( 'guardngin_out_access' ) ) );
	}
	$GLOBALS['server'] = null;
	$GLOBALS['wpdb']   = $db;
} );

group( 'zoom: does a form use the spam check of Google?', static function () {
	$R = 'GuardNgin_Output_Robot';
	foreach ( array(
		'no form'                       => array( false, 'text' ),
		'a form that says nothing'      => array( false, '[et_pb_contact_form captcha="on"][/et_pb_contact_form]' ),
		'off'                           => array( false, '[et_pb_contact_form use_spam_service="off" _builder_version="4.27"]' ),
		'on'                            => array( true, '[et_pb_contact_form use_spam_service="on"]' ),
		'one of two'                    => array( true, '[et_pb_contact_form use_spam_service="off"][et_pb_signup use_spam_service="on"]' ),
		'off, quotes of WordPress'      => array( false, '[et_pb_contact_form use_spam_service=&#8221;off&#8221;]' ),
		'off, curly quotes'             => array( false, "[et_pb_contact_form use_spam_service=\u{201D}off\u{201D}]" ),
		'on, quotes of WordPress'       => array( true, '[et_pb_contact_form use_spam_service=&#8221;on&#8221;]' ),
		'JSON, off'                     => array( false, '{"use_spam_service":"off"}' ),
		'JSON in JSON, off'             => array( false, '{\\"use_spam_service\\":\\"off\\"}' ),
		'JSON of a block, off'          => array( false, 'use_spam_service=\\u0022off\\u0022' ),
		'JSON, on'                      => array( true, '{"use_spam_service":"on"}' ),
		'as PHP saves it, off'          => array( false, 's:16:"use_spam_service";s:3:"off";' ),
		'as PHP saves it, on'           => array( true, 's:16:"use_spam_service";s:2:"on";' ),
		'not clear'                     => array( true, '[et_pb_contact_form use_spam_service="%22"]' ),
		'another word'                  => array( true, '[et_pb_contact_form use_spam_service="official"]' ),
		'bytes that are no text'        => array( true, "\xff use_spam_service=\"off\"" ),
		'Divi 5, nothing about it'      => array( false, '<!-- wp:divi/contact-form {"module":{"advanced":{"captcha":{"desktop":{"value":"on"}}}}} -->' ),
		'Divi 5, something about it'    => array( true, '<!-- wp:divi/contact-form {"module":{"advanced":{"spamProtection":{"desktop":{"value":{"enabled":"on"}}}}}} -->' ),
		'Divi 5, the old word, off'     => array( false, '<!-- wp:divi/contact-form --> use_spam_service="off"' ),
		'the word spam on a page without a form' => array( false, '<!-- wp:divi/text --> We hate spam' ),
		'nothing'                       => array( false, '' ),
		'no text'                       => array( false, null ),
	) as $name => list( $want, $text ) ) {
		same( "asks: $name", $want, $R::asks( $text ) );
	}
	$GLOBALS['options'] = array();
	same( 'key: none', false, $R::has_key() );
	$GLOBALS['options'] = array( $R::KEYS => array( 'accounts' => array( 'recaptcha' => array( 'x' => array( 'site_key' => '', 'secret_key' => 'x' ) ) ) ) );
	same( 'key: an empty one', false, $R::has_key() );
	$GLOBALS['options'][ $R::KEYS ]['accounts']['recaptcha']['x']['site_key'] = 'x';
	same( 'key: saved', true, $R::has_key() );
	$page = zoom_page( '<form></form>' . ZOOM_ROBOT );
	same( 'a page that loads it for nothing', array( true, false, false ), array( $R::is_idle( $page ), $R::is_idle( str_replace( '<form>', '<form class="et_pb_recaptcha_enabled">', $page ) ), $R::is_idle( str_replace( ZOOM_ROBOT, '<script src="https://www.google.com/recaptcha/api.js?render=x" id="google-recaptcha-js"></script>', $page ) ) ) );
	same( 'its name in a script or a style is no form', true, $R::is_idle( str_replace( '<form>', '<style>.et_pb_recaptcha_enabled{}</style><script>a=".et_pb_recaptcha_enabled"</script><form>', $page ) ) );
} );

group( 'zoom: the spam check goes, and comes back', static function () {
	$F     = 'GuardNgin_Fixes';
	$R     = 'GuardNgin_Output_Robot';
	$old   = $GLOBALS['wpdb'];
	$fill  = str_repeat( '<p>text</p>', 500 );
	$main  = '<main>' . $fill . '</main>';
	$key   = array( $R::KEYS => array( 'accounts' => array( 'recaptcha' => array( 'x' => array( 'site_key' => 'x', 'secret_key' => 'x' ) ) ) ) );
	$form  = '[et_pb_contact_form captcha="on" use_spam_service="off"]';
	$start = static function ( $texts, $values = array() ) use ( $key, $main ) {
		$GLOBALS['options']      = $key;
		$GLOBALS['wpdb']         = new Zoom_Db();
		$GLOBALS['wpdb']->texts  = $texts;
		$GLOBALS['wpdb']->values = $values;
		zoom_site( array( '/' => zoom_page( $main ), '7' => zoom_page( $main . '<form class="et_pb_contact_form"></form>' . ZOOM_ROBOT ) ) );
	};
	$one = array( 7 => array( $form, 'page', 'publish' ) );
	$start( $one );
	same( 'robot: done by itself', array( array( 'robot-off ok automatic' ), '1', 0 ), array( zoom_look(), get_option( 'guardngin_out_robot' ), substr_count( GuardNgin_Tools::get( get_permalink( 7 ) )['body'], 'recaptcha' ) ) );
	getenv( 'GN_SAY' ) && print( $F::log()[0]['message'] . "\n" );
	same( 'robot: the key stays', $key[ $R::KEYS ], get_option( $R::KEYS ) );
	$log = $F::log();
	same( 'robot: Undo', array( true, '' ), array( $F::undo( end( $log )['key'] )['ok'], (string) get_option( 'guardngin_out_robot' ) ) );
	same( 'robot: after Undo it does not come back by itself', 1, count( zoom_look() ) );
	$on = '[et_pb_contact_form use_spam_service="on"]';
	foreach ( array(
		'another page'               => array( $one + array( 9 => array( $on, 'page', 'publish' ) ), array() ),
		'a page that is not public'  => array( $one + array( 9 => array( $on, 'page', 'private' ) ), array() ),
		'the library'                => array( $one + array( 9 => array( $on, 'et_pb_layout', 'publish' ) ), array() ),
		'the Theme Builder'          => array( $one + array( 9 => array( $on, 'et_footer_layout', 'publish' ) ), array() ),
		'a widget'                   => array( $one, array( 'widget_text' => 's:16:"use_spam_service";s:2:"on";' ) ),
		'a preset'                   => array( $one, array( 'et_divi_builder_global_presets_ng' => '{"use_spam_service":"on"}' ) ),
		'behind many others'         => array( $one + array_fill( 100, 120, array( $form, 'page', 'draft' ) ) + array( 900 => array( $on, 'page', 'publish' ) ), array() ),
	) as $name => list( $texts, $values ) ) {
		$start( $texts, $values );
		same( "robot: used in $name, nothing happens", array( array(), '' ), array( zoom_look(), (string) get_option( 'guardngin_out_robot' ) ) );
		same( "robot: used in $name, also not by hand", array( false, 1 ), array( $F::apply( 'robot-off', 'anna' )['ok'], preg_match( '~uses the spam check~', $F::log()[0]['message'] ) ) );
	}
	foreach ( array( 'the trash' => array( $on, 'page', 'trash' ), 'an old version' => array( $on, 'revision', 'inherit' ) ) as $name => $text ) {
		$start( $one + array( 9 => $text ) );
		same( "robot: in $name it does not count", array( 'robot-off ok automatic' ), zoom_look() );
	}
	$start( $one );
	$GLOBALS['wpdb']->broken = 'x';
	same( 'robot: the database does not answer, nothing happens', array( array(), false ), array( zoom_look(), $F::apply( 'robot-off', 'anna' )['ok'] ) );
	foreach ( array( 'posts', 'options' ) as $table ) {
		$start( $one );
		$GLOBALS['wpdb']->refused = $table;
		same( "robot: only the question about $table gets no answer, nothing happens", array( null, array(), false, '' ), array( $R::free(), zoom_look(), $F::apply( 'robot-off', 'anna' )['ok'], (string) get_option( 'guardngin_out_robot' ) ) );
	}
	$start( $one );
	unset( $GLOBALS['options'][ $R::KEYS ] );
	same( 'robot: no key, nothing is asked', array( array(), 0 ), array( zoom_look(), $GLOBALS['wpdb']->asked ) );

	// It is on, and a form gets it.
	$wanted = new ReflectionProperty( $R, 'wanted' );
	PHP_VERSION_ID < 80100 ? $wanted->setAccessible( true ) : null;
	$reset = static function () use ( $wanted ) {
		$wanted->setValue( null, false );
		$GLOBALS['hooks']    = array();
		$GLOBALS['zoom_out'] = array();
		$GLOBALS['options']  = array( 'guardngin_out_robot' => '1' );
		$on                  = new ReflectionProperty( 'GuardNgin_Output', 'on' );
		PHP_VERSION_ID < 80100 ? $on->setAccessible( true ) : null;
		$on->setValue( null, array() );
		GuardNgin_Output::init();
		$on->setValue( null, array() );
	};
	$reset();
	same( 'robot: a part of the page stays as it is', '<form class="a">', apply_filters( 'do_shortcode_tag', '<form class="a">', 'et_pb_contact_form', array(), array() ) );
	// WordPress prints the scripts at 10. Afterwards it is too late to take one out.
	$printed = null;
	add_action( 'wp_print_footer_scripts', static function () use ( &$printed ) {
		$printed = $GLOBALS['zoom_out'];
	} );
	do_action( 'wp_print_footer_scripts' );
	same( 'robot: no form of this page uses it, the script of Divi goes', array( 'et-core-api-spam-recaptcha' ), $GLOBALS['zoom_out'] );
	same( 'robot: and before WordPress prints the scripts', array( 'et-core-api-spam-recaptcha' ), $printed );
	foreach ( array( 'do_shortcode_tag', 'render_block' ) as $hook ) {
		$reset();
		apply_filters( $hook, '<form class="et_pb_contact_form et_pb_recaptcha_enabled">', array(), array() );
		apply_filters( $hook, '<p>', array(), array() );
		do_action( 'wp_print_footer_scripts' );
		same( "robot: a form of this page uses it ($hook), the script stays", array(), $GLOBALS['zoom_out'] );
	}
	$post = static function ( $text, $type = 'page', $status = 'publish' ) {
		return (object) array( 'post_content' => $text, 'post_type' => $type, 'post_status' => $status );
	};
	foreach ( array(
		'a page is saved with it'          => array( true, 'wp_after_insert_post', array( 5, $post( $on ) ) ),
		'a footer is saved with it'        => array( true, 'wp_after_insert_post', array( 5, $post( $on, 'et_footer_layout' ) ) ),
		'a page is saved without it'       => array( false, 'wp_after_insert_post', array( 5, $post( $form ) ) ),
		'an old version'                   => array( false, 'wp_after_insert_post', array( 5, $post( $on, 'revision' ) ) ),
		'a preset is saved with it'        => array( true, 'update_option', array( 'et_divi_builder_global_presets_ng', array(), array( 'use_spam_service' => 'on' ) ) ),
		'a new widget with it'             => array( true, 'added_option', array( 'widget_text', array( 2 => array( 'text' => $on ) ) ) ),
		'a widget without it'              => array( false, 'update_option', array( 'widget_text', array( 2 => array( 'text' => $on ) ), array( 2 => array( 'text' => $form ) ) ) ),
		'another option'                   => array( false, 'update_option', array( 'some_plugin', '', $on ) ),
	) as $name => list( $back, $hook, $args ) ) {
		$reset();
		do_action( $hook, ...$args );
		do_action( 'wp_print_footer_scripts' );
		same( "robot: $name", array( $back ? '' : '1', $back ? array() : array( 'et-core-api-spam-recaptcha' ) ), array( (string) get_option( 'guardngin_out_robot' ), $GLOBALS['zoom_out'] ) );
		do_action( $hook, ...$args );
		same( "robot: $name, in History " . ( $back ? 'at once, and once' : 'nothing' ), $back ? array( 'fix robot-off info Pages with a form load the spam check of Google again' ) : array(), zoom_events() );
	}
	$start( $one + array( 9 => array( $on, 'page', 'publish' ) ) );
	update_option( 'guardngin_out_robot', '1' );
	GuardNgin_Output_Look::help( new GuardNgin_Job() );
	same( 'robot: the check alone leaves it on', array( '1', 0 ), array( (string) get_option( 'guardngin_out_robot' ), count( zoom_events() ) ) );
	zoom_look();
	same( 'robot: it is on, and a form came past WordPress', array( '', 1 ), array( (string) get_option( 'guardngin_out_robot' ), count( zoom_events() ) ) );
	$start( $one );
	update_option( 'guardngin_out_robot', '1' );
	$GLOBALS['wpdb']->broken = 'x';
	zoom_look();
	same( 'robot: it is on, and the database does not answer: it stays', '1', (string) get_option( 'guardngin_out_robot' ) );
	$GLOBALS['server'] = null;
	$GLOBALS['wpdb']   = $old;
} );

group( 'zoom: the saved pages after a plugin has gone', static function () {
	$G     = 'GuardNgin_Output_Gone';
	$hook  = GuardNgin_Output::GONE;
	$reset = static function ( $options = array() ) {
		request(); // A new page load, as for WP Rocket.
		$GLOBALS['options']     = $options;
		$GLOBALS['cron']        = array();
		$GLOBALS['steps']       = array();
		$GLOBALS['saved']       = array( '/' => 'old' );
		$GLOBALS['zoom_admins'] = array( 3 => '', 5 => array( 'another_box' ) );
		GuardNgin_Output::init();
	};
	$next = static function () use ( $hook ) {
		$at = wp_next_scheduled( $hook );
		return $at ? $at - time() : 0;
	};
	$fire = static function () use ( $hook ) {
		unset( $GLOBALS['cron'][ $hook ] );
		do_action( $hook );
		return array( count( $GLOBALS['saved'] ), count( array_keys( $GLOBALS['steps'], 'pages', true ) ) );
	};
	// Without WP Rocket nothing: php tests/run.php has it from tests/rocket.php, and zoom alone loads it here.
	if ( ! function_exists( 'rocket_clean_domain' ) ) {
		$reset();
		$G::plugin( 'club/club.php' );
		$G::clear();
		same( 'gone: without WP Rocket nothing', array( 0, 1 ), array( $next(), count( $GLOBALS['saved'] ) ) );
		require_once __DIR__ . '/rocket.php';
	}
	$reset();
	GuardNgin_Watch::plugin_off( 'club/club.php' );
	$at = $next();
	same( 'gone: some minutes later', true, $at >= $G::WAIT - 1 && $at <= $G::WAIT );
	$GLOBALS['cron'][ $hook ] = time() + 60;
	GuardNgin_Watch::plugin_deleted( 'club/club.php' );
	GuardNgin_Watch::plugin_deleted( 'other/other.php' );
	same( 'gone: once for several plugins, and the first one says when', array( true, 1 ), array( $next() <= 60, count( $GLOBALS['saved'] ) ) );
	same( 'gone: all saved pages go, once', array( 0, 1 ), $fire() );
	same( 'gone: the notice of WP Rocket goes for every administrator, the rest stays', array( 3 => array( $G::NOTICE ), 5 => array( 'another_box', $G::NOTICE ) ), $GLOBALS['zoom_admins'] );
	$G::plugin( 'third/third.php' );
	same( 'gone: not twice in 10 minutes', true, $next() >= $G::PAUSE - 2 );
	foreach ( array( 1800 => 'by half an hour', 86400 => 'by a day' ) as $wrong => $name ) {
		$reset( array( $G::RECORD => array( 'at' => array( time() + $wrong ) ) ) );
		$G::plugin( 'third/third.php' );
		same( "gone: a clock that was wrong $name", true, $next() > 0 && $next() <= $G::PAUSE );
	}
	foreach ( array( GUARDNGIN_BASENAME, 'wp-rocket/wp-rocket.php', 'classic-editor/classic-editor.php', 'updraftplus/updraftplus.php' ) as $file ) {
		$reset();
		GuardNgin_Output::gone( $file );
		same( "gone: not for $file", 0, $next() );
	}
	$reset();
	GuardNgin_Watch::plugin_deleted( 'club/club.php', false );
	same( 'gone: deleting did not work', 0, $next() );
	foreach ( array( 'auto_updater.lock', 'core_updater.lock' ) as $lock ) {
		$reset( array( $lock => (string) time() ) );
		same( "gone: not during an update ($lock)", array( 1, 0 ), $fire() );
		same( "gone: then later ($lock)", true, $next() > 0 );
		$reset( array( $lock => (string) ( time() - 2 * HOUR_IN_SECONDS ) ) );
		same( "gone: a lock that nobody took away ($lock)", array( 0, 1 ), $fire() );
	}
	// Somebody presses the button of WP Rocket before that.
	$reset();
	$G::plugin( 'club/club.php' );
	rocket_clean_domain();
	same( 'gone: somebody was quicker', array( 0, array( $G::NOTICE ) ), array( $next(), $GLOBALS['zoom_admins'][3] ) );
	$reset();
	$G::plugin( 'club/club.php' );
	do_action( 'rocket_after_clean_domain', 'de' );
	same( 'gone: only the pages of one language went', true, $next() > 0 );
	$reset();
	rocket_clean_domain();
	same( 'gone: nothing was planned, the notice stays', '', $GLOBALS['zoom_admins'][3] );
	// Time goes by: everything in the record gets older.
	$later = static function ( $seconds ) use ( $G ) {
		$r       = get_option( $G::RECORD );
		$r['at'] = array_map( static function ( $t ) use ( $seconds ) {
			return $t - $seconds;
		}, $r['at'] );
		foreach ( $r['off'] as $file => $one ) {
			$r['off'][ $file ] = array( $one[0] - $seconds, $one[1] ? $one[1] - $seconds : 0 );
		}
		$GLOBALS['options'][ $G::RECORD ] = $r;
	};
	// A new request in which the timer runs, when there is one. How often were the saved pages emptied?
	$run = static function () use ( $hook, $next, $later ) {
		if ( ! $next() ) {
			return 0;
		}
		$later( $next() );
		request();
		GuardNgin_Output::init();
		GuardNgin_Watch::init();
		$GLOBALS['steps'] = array();
		unset( $GLOBALS['cron'][ $hook ] );
		do_action( $hook );
		return count( array_keys( $GLOBALS['steps'], 'pages', true ) );
	};
	$off = static function ( $file ) use ( $run ) {
		do_action( 'deactivated_plugin', $file, false );
		return $run();
	};
	$on = static function ( $file ) {
		do_action( 'activated_plugin', $file, false );
	};
	$start = static function ( $options = array() ) use ( $reset ) {
		$reset( $options );
		GuardNgin_Watch::init();
	};
	$waits = static function () use ( $G ) {
		return array_map( static function ( $boxes ) use ( $G ) {
			return ! in_array( $G::NOTICE, (array) $boxes, true );
		}, $GLOBALS['zoom_admins'] );
	};
	$start();
	$n = 0;
	for ( $i = 0; $i < 143; $i++ ) { // 10 minutes each: a little less than a day.
		$n += $off( 'club/club.php' );
		$later( 300 );
		$on( 'club/club.php' );
		$later( 300 );
	}
	same( 'limit: a program switches one plugin off and on all day, once', 1, $n );
	$later( 1200 );
	same( 'limit: once more on the next day', array( 1, 0 ), array( $off( 'club/club.php' ), $off( 'club/club.php' ) ) );
	$start();
	$n = 0;
	for ( $i = 0; $i < 143; $i++ ) {
		$n += $off( "p$i/p.php" );
		$later( 600 );
	}
	same( 'limit: always another plugin, 3 in a day', array( 3, 3 ), array( $n, count( get_option( $G::RECORD )['at'] ) ) );
	same( 'limit: the record stays small', true, count( get_option( $G::RECORD )['off'] ) <= 3 );
	$start();
	$n = 0;
	for ( $i = 0; $i < 20; $i++ ) {
		$n += $off( 'club/club.php' );
		$on( 'club/club.php' );
		$later( 3700 );
	}
	same( 'limit: on for more than an hour each time, and still 3 in a day', 3, $n );

	$start();
	same( 'same plugin: the first time', 1, $off( 'club/club.php' ) );
	$later( 7200 );
	GuardNgin_Watch::plugin_deleted( 'club/club.php' );
	same( 'same plugin: it is deleted some time after it was switched off: no page has it, and nobody is asked for anything', array( 0, array( 3 => false, 5 => false ) ), array( $run(), $waits() ) );
	$on( 'club/club.php' );
	$later( 3500 );
	same( 'same plugin: on for less than an hour', 0, $off( 'club/club.php' ) );
	$later( 7200 );
	GuardNgin_Watch::plugin_deleted( 'club/club.php' );
	same( 'same plugin: deleted after that, the time in which it was off does not count', 0, $run() );
	$on( 'club/club.php' );
	$later( 3000 );
	$off( 'club/club.php' );
	$on( 'club/club.php' );
	$later( 3000 );
	same( 'same plugin: two short times do not make a long one', 0, $off( 'club/club.php' ) );
	$on( 'club/club.php' );
	$later( 3700 );
	same( 'same plugin: on for more than an hour', 1, $off( 'club/club.php' ) );
	same( 'same plugin: another one is not held back', 1, $off( 'other/other.php' ) );
	$on( 'other/other.php' );
	$later( 4000 );
	same( 'same plugin: also then 3 in a day', 0, $off( 'other/other.php' ) );
	$later( 86400 );
	same( 'same plugin: a day later', 1, $off( 'club/club.php' ) );
	$start();
	$on( 'club/club.php' );
	same( 'a plugin that is switched on writes nothing down', false, get_option( $G::RECORD ) );

	// What is not done by itself stays for a person. WP Rocket shows its notice again only to the one who did it, and a program is nobody.
	$start();
	$off( 'club/club.php' );
	same( 'notice: gone after the pages were emptied', array( 3 => false, 5 => false ), $waits() );
	$on( 'club/club.php' );
	$off( 'club/club.php' );
	same( 'notice: not emptied, so it is there for every administrator, and the rest stays', array( array( 3 => true, 5 => true ), array( 'another_box' ) ), array( $waits(), $GLOBALS['zoom_admins'][5] ) );
	$GLOBALS['zoom_admins'][3] = array( $G::NOTICE );
	$on( 'club/club.php' );
	$off( 'club/club.php' );
	same( 'notice: a person has closed it, and it does not come back every time', array( 3 => false, 5 => true ), $waits() );
	$off( 'b/b.php' );
	$off( 'c/c.php' );
	same( 'notice: gone again after the next emptying', array( 3 => false, 5 => false ), $waits() );
	$off( 'd/d.php' );
	same( 'notice: the fourth plugin of a day', array( 3 => true, 5 => true ), $waits() );
	// The saved pages will be emptied soon anyway, because of another plugin. Then that is for all of them, also for one that was on for a
	// short time, and for one that was off before.
	$start();
	$off( 'short/short.php' );
	$off( 'off/off.php' );
	$later( 7200 );
	$on( 'short/short.php' );
	$later( 600 );
	foreach ( array( 'other/other.php', 'short/short.php', 'off/off.php' ) as $file ) {
		do_action( 'deactivated_plugin', $file, false );
	}
	$times = array_column( get_option( $G::RECORD )['off'], 0 );
	same( 'notice: it stays closed when the timer is there already, and that counts for all plugins', array( array( 3 => false, 5 => false ), true, 3, true ), array( $waits(), $next() > 0, count( $times ), min( $times ) >= time() - 5 ) );
	$start( array( $G::RECORD => array( 'at' => array( time() - 5000, time() - 4000, time() - 3000 ), 'off' => array(), 'told' => true ) ) );
	same( 'limit: also when the timer runs', array( array( 1, 0 ), array( 3 => true, 5 => true ) ), array( $fire(), $waits() ) );

	$start( array( $G::RECORD => array( 'at' => array( time() - 1 ), 'off' => array(), 'told' => false ) ) );
	same( 'limit: two requests run the same timer', array( array( 1, 0 ), 1 ), array( $fire(), count( get_option( $G::RECORD )['at'] ) ) );
	$start( array( $G::RECORD => array( 'at' => array( time() + 2 * 86400, time() + 2 * 86400, time() + 2 * 86400 ), 'off' => array( 'club/club.php' => array( time() + 2 * 86400, 0 ) ), 'told' => true ) ) );
	same( 'limit: a clock that was wrong stops nothing', 1, $off( 'club/club.php' ) );

	// The record has an end.
	$start( array( $G::RECORD => array( 'at' => array( time() - 86400 ), 'off' => array( 'a/a.php' => array( time() - 86400, 0 ) ), 'told' => true ) ) );
	GuardNgin_Output_Look::help( new GuardNgin_Job() );
	same( 'record: a day later it is gone', false, get_option( $G::RECORD ) );
	$record = array( 'at' => array(), 'off' => array( 'a/a.php' => array( time() - 86000, 0 ) ), 'told' => true );
	$start( array( $G::RECORD => $record ) );
	GuardNgin_Output_Look::help( new GuardNgin_Job() );
	same( 'record: before that it stays', $record, get_option( $G::RECORD ) );
	foreach ( array( '5', 'x', array( 'at' => 'x', 'off' => 'x' ), array( 'at' => array( 'x', array() ), 'off' => array( 'club/club.php' => 'x', 'x' => array( 1 ) ) ) ) as $odd ) {
		$start( array( $G::RECORD => $odd ) );
		same( 'record: something else stands there: ' . json_encode( $odd ), 1, $off( 'club/club.php' ) );
	}

	// GuardNgin was switched off in this request, and another plugin right after it. Or it only looks.
	$tries = static function () use ( $hook ) {
		$is = array();
		foreach ( array( 'gone' => array( 'club/club.php' ), 'came' => array( 'a/a.php' ), 'clear' => array(), 'emptied' => array() ) as $do => $args ) {
			$GLOBALS['steps'] = array();
			if ( 'gone' !== $do ) {
				$GLOBALS['cron'][ $hook ] = time() + 60;
			}
			$before = array( $GLOBALS['options'], $GLOBALS['cron'], $GLOBALS['zoom_admins'] );
			GuardNgin_Output::$do( ...$args );
			$is[ $do ] = array( $GLOBALS['options'], $GLOBALS['cron'], $GLOBALS['zoom_admins'] ) === $before && ! $GLOBALS['steps'];
		}
		$GLOBALS['options']['guardngin_out_robot'] = '1';
		GuardNgin_Output_Robot::back();
		$is['back'] = isset( $GLOBALS['options']['guardngin_out_robot'] );
		return $is;
	};
	foreach ( array( false, true ) as $over ) {
		$start( array( $G::RECORD => array( 'at' => array(), 'off' => array( 'a/a.php' => array( time() - 50, 0 ) ), 'told' => false ) ) );
		GuardNgin_Quiet::over( $over );
		$is = $tries();
		GuardNgin_Quiet::over( false );
		same( 'gone: GuardNgin is ' . ( $over ? 'switched off, nothing is written' : 'on, each of them writes' ), array_fill_keys( array( 'gone', 'came', 'clear', 'emptied', 'back' ), $over ), $is );
	}

	// PHP stops in the middle: the mark for a later request is there.
	$reset();
	$GLOBALS['stop_at'] = 1;
	$fire();
	$GLOBALS['stop_at'] = 0;
	same( 'gone: PHP stops, a later request goes on', true, '' !== (string) get_option( GuardNgin_Schedule::CLEARING, '' ) );
} );

group( 'zoom: GuardNgin only looks', static function () {
	$child = sys_get_temp_dir() . '/guardngin-zoom-' . getmypid() . '.php';
	file_put_contents( $child, '<?php define( "GUARDNGIN_READONLY", true ); $argv = array( "run.php", "where" ); register_shutdown_function( static function () { echo "SAVE:", var_export( GuardNgin_Output::may_save(), true ); } ); require ' . var_export( __DIR__ . '/run.php', true ) . ';' );
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $child ) . ' 2>&1' );
	unlink( $child );
	same( 'only looks: nothing may be saved', array( 'SAVE:false', true ), array( substr( $out, (int) strrpos( $out, 'SAVE:' ) ), GuardNgin_Output::may_save() ) );
} );

group( 'zoom: in the request of a visitor and of a timer only few files are loaded', static function () {
	$main = strstr( file_get_contents( GUARDNGIN_DIR . 'guardngin.php' ), 'function guardngin_load_checks', true );
	$here = array();
	preg_match_all( '~includes/(class-guardngin-[\w-]+\.php)~', $main, $m );
	foreach ( $m[1] as $file ) {
		preg_match( '~^class (\w+)~m', file_get_contents( GUARDNGIN_DIR . 'includes/' . $file ), $c );
		$here[] = $c[1];
	}
	same( 'loaded: the list could be read', true, count( $here ) > 15 && in_array( 'GuardNgin_Output', $here, true ) );
	// What only the round uses: GuardNgin_Output_Robot::free().
	$round = array( 'GuardNgin_Job' );
	foreach ( array( 'output', 'output-access', 'output-robot', 'output-gone' ) as $name ) {
		$text = file_get_contents( GUARDNGIN_DIR . "includes/class-guardngin-$name.php" );
		$code = preg_replace( '~/\*.*?\*/|//[^\n]*~s', '', $text );
		preg_match_all( '~\b(GuardNgin_\w+)::~', $code, $used );
		preg_match_all( '~(?:load\( \'|class-guardngin-)([\w-]+)~', $code, $own );
		$has = array_merge( $here, $round, array_map( static function ( $n ) {
			return 'GuardNgin_' . str_replace( ' ', '_', ucwords( str_replace( '-', ' ', $n ) ) );
		}, array_merge( $own[1], array( $name ) ) ) );
		same( "loaded: what $name needs", array(), array_values( array_diff( array_unique( $used[1] ), $has ) ) );
	}
} );

// The next part finds everything as it was before this one.
foreach ( $zoom_keep as $zoom_name => $zoom_was ) {
	if ( null === $zoom_was ) {
		unset( $GLOBALS[ $zoom_name ] );
	} else {
		$GLOBALS[ $zoom_name ] = $zoom_was;
	}
}
unset( $GLOBALS['zoom_admins'], $GLOBALS['zoom_out'], $GLOBALS['zoom_got'], $zoom_keep, $zoom_was, $zoom_name );
$GLOBALS['options'] = array();
$GLOBALS['hooks']   = array();
