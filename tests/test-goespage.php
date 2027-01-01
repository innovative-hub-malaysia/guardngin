<?php
/**
 * Tests: WP Sitemap Page goes with its page and the links to it, see GuardNgin_Goes_Page and GuardNgin_Link_Out. The whole way, with kills and
 * Undo, is in the trial on a website. Brings the part goes along.
 *
 * @package GuardNgin
 */

if ( ! function_exists( 'goes_site' ) ) {
	require __DIR__ . '/test-goes.php';
}
require_once GUARDNGIN_DIR . 'includes/class-guardngin-goes-page.php';
if ( ! function_exists( 'serialize_block_attributes' ) ) {
	/** As the one of WordPress. */
	function serialize_block_attributes( $a ) {
		return str_replace( array( '\\\\', '--', '<', '>', '&', '\\"' ), array( '\\u005c', '\\u002d\\u002d', '\\u003c', '\\u003e', '\\u0026', '\\u0022' ), json_encode( $a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}
}

// Text => how it is without the link. Null = the link stays, because something would be left behind.
group( 'goes page: only the link goes', static function () {
	$is = static function ( $url ) {
		return (bool) preg_match( '~^(https?://x\.test)?/sitemap/?$|^\?page_id=12$~', $url );
	};
	$S  = '<a href="https://x.test/sitemap/">Sitemap</a>';
	$A  = '<a href="/a/">A</a>';
	$B  = '<a href="/b/">B</a>';
	$t = array(
		"<p>$A | $S | $B</p>" => "<p>$A | $B</p>",
		"<p>$A | $S</p>" => "<p>$A</p>",
		"<p>$S | $B</p>" => "<p>$B</p>",
		"<p>© 2026 Foo. All rights reserved. $S</p>" => "<p>© 2026 Foo. All rights reserved.</p>",
		"<p>© 2026 Foo | $S</p>" => "<p>© 2026 Foo</p>",
		"<p>See our $S for more</p>" => null,
		"<p>See our $S</p>" => null,
		"<p>$S</p><p>x</p>" => "<p>x</p>",
		"<ul>\n<li>$A</li>\n<li>$S</li>\n<li>$B</li>\n</ul>" => "<ul>\n<li>$A</li>\n<li>$B</li>\n</ul>",
		"<h4>x</h4><ul><li><strong>$S</strong></li></ul>" => "<h4>x</h4>",
		"<p>$A &nbsp;|&nbsp; $S</p>" => "<p>$A</p>",
		"<p>$A<span> | </span>$S<span> | </span>$B</p>" => "<p>$A<span> | </span>$B</p>",
		"<p>$A - $S - $B</p>" => "<p>$A - $B</p>",
		"<p>$A, $S, $B</p>" => "<p>$A, $B</p>",
		"<p>$A, $S and $B</p>" => null,
		"<p>$A $S $B</p>" => "<p>$A $B</p>",
		"<p>$A<br />\n$S<br />\n$B</p>" => "<p>$A<br />\n$B</p>",
		"<p>$A<br>$S</p>" => "<p>$A</p>",
		"$A\n$S\n$B" => "$A\n$B",
		"$A |\n$S" => null,
		"[et_pb_section][et_pb_row][et_pb_column][et_pb_text]<p>$A | $S</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]" => "[et_pb_section][et_pb_row][et_pb_column][et_pb_text]<p>$A</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]",
		"[et_pb_section][et_pb_row][et_pb_column][et_pb_text]<p>$S</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]" => null,
		"[et_pb_section][et_pb_row][et_pb_column][et_pb_text]<p>$S</p>[/et_pb_text][/et_pb_column][/et_pb_row][et_pb_row]y[/et_pb_row][/et_pb_section]" => "[et_pb_section][et_pb_row]y[/et_pb_row][/et_pb_section]",
		"[et_pb_row][et_pb_column]x[/et_pb_column][et_pb_column][et_pb_text]{$S}[/et_pb_text][/et_pb_column][/et_pb_row]" => "[et_pb_row][et_pb_column]x[/et_pb_column][et_pb_column][/et_pb_column][/et_pb_row]",
		"[et_pb_column][et_pb_button button_url=\"https://x.test/sitemap/\" button_text=\"Sitemap\"][/et_pb_button][et_pb_text]x[/et_pb_text][/et_pb_column]" => "[et_pb_column][et_pb_text]x[/et_pb_text][/et_pb_column]",
		"[et_pb_blurb title=\"More\"]<p>$S</p>[/et_pb_blurb]x" => null,
		"[et_pb_blurb title=\"Sitemap\" url=\"https://x.test/sitemap/\"]text[/et_pb_blurb]x" => null,
		"<!-- wp:list -->\n<ul><!-- wp:list-item -->\n<li>$A</li>\n<!-- /wp:list-item -->\n\n<!-- wp:list-item -->\n<li>$S</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->" => "<!-- wp:list -->\n<ul><!-- wp:list-item -->\n<li>$A</li>\n<!-- /wp:list-item -->\n\n</ul>\n<!-- /wp:list -->",
		"<!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"c\">$S</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>x</p>\n<!-- /wp:paragraph -->" => "\n\n<!-- wp:paragraph -->\n<p>x</p>\n<!-- /wp:paragraph -->",
		"<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"k\" href=\"/sitemap/\">Sitemap</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->\n\n<!-- wp:paragraph -->\n<p>x</p>\n<!-- /wp:paragraph -->" => "\n\n<!-- wp:paragraph -->\n<p>x</p>\n<!-- /wp:paragraph -->",
		"<!-- wp:navigation-link {\"label\":\"A\",\"url\":\"/a/\"} /-->\n<!-- wp:navigation-link {\"label\":\"Sitemap\",\"type\":\"page\",\"id\":12,\"url\":\"https://x.test/sitemap/\"} /-->" => "<!-- wp:navigation-link {\"label\":\"A\",\"url\":\"/a/\"} /-->",
		"<table><tr><td>$S</td><td>x</td></tr></table>" => null,
		"<script>var a='$S';</script>x" => null,
		"<p>See also: $S</p>" => null,
		"<p><strong>Links</strong> $S</p>" => null,
		"$S" => null,
		"<p>Call e-$S</p>" => null,
		"<p><a href='/sitemap_index.xml'>XML</a> | $B</p>" => null,
		"<p>| $S</p><p>x</p>" => "<p>x</p>",
		"<div class=\"col-4\">$S</div>x" => null,
		"<p>$A | $S | $S | $B</p>" => "<p>$A | $B</p>",
		"<p>© 2026 Foo &#124; $S &#124; $B</p>" => "<p>© 2026 Foo &#124; $B</p>",
		"<p>$A / $S</p>" => "<p>$A</p>",
		"<p><span>$A | $S</span> | $B</p>" => "<p><span>$A</span> | $B</p>",
		"<p>$A | <span>$S | $B</span></p>" => "<p>$A | <span>$B</span></p>",
		"<div>$A |\n $S |\n $B</div>" => "<div>$A |\n  $B</div>",
	);
	$j = static function ( $h ) {
		return serialize_block_attributes( array( 'content' => array( 'innerContent' => array( 'desktop' => array( 'value' => $h ) ) ) ) );
	};
	$t["<!-- wp:divi/column {} --><!-- wp:divi/text " . $j( "<p>$A | $S</p>" ) . " /--><!-- /wp:divi/column -->"] = "<!-- wp:divi/column {} --><!-- wp:divi/text " . $j( "<p>$A</p>" ) . " /--><!-- /wp:divi/column -->";
	$t["<!-- wp:divi/row {} --><!-- wp:divi/column {} --><!-- wp:divi/text " . $j( "<p>$S</p>" ) . " /--><!-- /wp:divi/column --><!-- /wp:divi/row --><!-- wp:divi/row {} /-->"] = "<!-- wp:divi/row {} /-->";
	$t["<!-- wp:divi/section {} --><!-- wp:divi/row {} --><!-- wp:divi/column {} --><!-- wp:divi/text " . $j( "<p>$S</p>" ) . " /--><!-- /wp:divi/column --><!-- /wp:divi/row --><!-- /wp:divi/section -->"] = null;
	$t["<!-- wp:divi/blurb " . $j( "<p>$S</p>" ) . " /-->x"] = null;
	$t["<!-- wp:divi/column {} --><!-- wp:divi/button ".serialize_block_attributes( array( 'button'=>array('innerContent'=>array('desktop'=>array('value'=>array('text'=>'Sitemap','linkUrl'=>'https://x.test/sitemap/'))))))." /-->x<!-- /wp:divi/column -->"] = "<!-- wp:divi/column {} -->x<!-- /wp:divi/column -->";
	foreach ( $t as $in => $want ) {
		$r = GuardNgin_Link_Out::out( $in, $is );
		same( "link: $in", array( null === $want ? $in : $want, null !== $want ), array( $r['text'], $r['out'] > 0 ) );
	}
} );

group( 'goes page: is it nothing but the list?', static function () {
	$P    = 'GuardNgin_Goes_Page';
	$divi = static function ( $in, $head = '[et_pb_section fb_built="1" fullwidth="on"][et_pb_fullwidth_header title="Sitemap" text_orientation="center" background_color="#243b53" button_one_text_size="14px"][/et_pb_fullwidth_header][/et_pb_section]' ) {
		return $head . '[et_pb_section fb_built="1"][et_pb_row][et_pb_column type="4_4"][et_pb_text text_font_size="16px"]' . $in . '[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';
	};
	$d5   = '<!-- wp:divi/section {} --><!-- wp:divi/heading ' . serialize_block_attributes( array( 'title' => array( 'innerContent' => array( 'desktop' => array( 'value' => '%s' ) ) ) ) ) . ' /--><!-- wp:divi/text ' . serialize_block_attributes( array( 'content' => array( 'innerContent' => array( 'desktop' => array( 'value' => '%s' ) ) ) ) ) . ' /--><!-- /wp:divi/section -->';
	foreach ( array(
		'only the short code'               => '[wp_sitemap_page]',
		'with its options'                  => '<p>[wp_sitemap_page only="page" display_title="false"]</p>',
		'a block'                           => "<!-- wp:shortcode -->\n[wp_sitemap_page]\n<!-- /wp:shortcode -->",
		'a heading and the block'           => "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">All our pages</h2>\n<!-- /wp:heading -->\n<!-- wp:shortcode -->\n[wp_sitemap_page]\n<!-- /wp:shortcode -->",
		'Divi: hero picture, title, list'   => $divi( '<p>[wp_sitemap_page]</p>' ),
		'Divi: one picture'                 => $divi( '<h1>Sitemap</h1>[wp_sitemap_page]', '[et_pb_section][et_pb_row][et_pb_column][et_pb_image src="/a.jpg"][/et_pb_image][/et_pb_column][/et_pb_row][/et_pb_section]' ),
		'two lists, for pages and for news' => '<h3>Pages</h3>[wp_sitemap_page only="page"]<h3>News</h3>[wp_sitemap_page only="post"]',
		'Divi 5'                            => vsprintf( $d5, array( 'Sitemap', '[wp_sitemap_page]' ) ),
	) as $name => $text ) {
		same( "only the list: $name", true, $P::is_bare( $text, 'Sitemap' ) );
	}
	foreach ( array(
		'a sentence'                     => '<p>Call us for a price.</p>[wp_sitemap_page]',
		'a form'                         => '[wp_sitemap_page][contact-form-7 id="5"]',
		'products'                       => '[wp_sitemap_page]<!-- wp:woocommerce/product-collection /-->',
		'a button of the hero'           => $divi( '[wp_sitemap_page]', '[et_pb_section][et_pb_fullwidth_header title="Sitemap" button_one_text="Call us" button_one_url="/contact/"][/et_pb_fullwidth_header][/et_pb_section]' ),
		'a second line in the hero'      => $divi( '[wp_sitemap_page]', '[et_pb_section][et_pb_fullwidth_header title="Sitemap" subhead="Since 1990 in town"][/et_pb_fullwidth_header][/et_pb_section]' ),
		'another module'                 => $divi( '[wp_sitemap_page]' ) . '[et_pb_section][et_pb_contact_form][/et_pb_contact_form][/et_pb_section]',
		'a module that is on more pages' => $divi( '[wp_sitemap_page]', '[et_pb_section global_module="77"][/et_pb_section]' ),
		'a link'                         => '<p><a href="/shop/">Shop</a></p>[wp_sitemap_page]',
		'two pictures'                   => '<img src="/a.jpg"><img src="/b.jpg">[wp_sitemap_page]',
		'a phone number as a heading'    => '<h2>Call 03-1234 5678</h2>[wp_sitemap_page]',
		'a frame'                        => '<iframe src="https://maps.example.com/"></iframe>[wp_sitemap_page]',
		'Divi 5 with a sentence'         => vsprintf( $d5, array( 'Sitemap', 'Call us. [wp_sitemap_page]' ) ),
	) as $name => $text ) {
		same( "more than the list: $name", false, $P::is_bare( $text, 'Sitemap' ) );
	}
} );

group( 'goes page: which address is this page?', static function () {
	$pages = array( 12 => '/sitemap', 13 => '/about/all-pages' );
	$was   = $GLOBALS['options'];
	$GLOBALS['options']['home'] = 'https://www.example.com';
	foreach ( array(
		'https://www.example.com/sitemap/'           => 'address',
		'http://www.example.com/sitemap'             => 'address',
		'//www.example.com/sitemap/#top'             => 'address',
		'/Sitemap/'                                  => 'address',
		'/about/all-pages/'                          => 'address',
		'https://www.example.com/?page_id=12'        => 'number',
		'?page_id=12'                                => 'number',
		'@ET-DC@' . base64_encode( '{"dynamic":true,"content":"post_link_url_page","settings":{"post_id":"12"}}' ) . '@' => 'number',
		'@ET-DC@' . base64_encode( '{"dynamic":true,"content":"post_link_url_page","settings":{"post_id":"99"}}' ) . '@' => '',
		'/sitemap_index.xml'                         => '',
		'/sitemap.xml'                               => '',
		'/wp-sitemap.xml'                            => '',
		'/sitemap/news/'                             => '',
		'/all-pages/'                                => '',
		'/sitemap/?print=1'                          => '',
		'https://www.another-website.com/sitemap/'   => '',
		'https://www.example.com/?page_id=99'        => '',
		'#sitemap'                                   => '',
		'mailto:sitemap@example.com'                 => '',
		''                                           => '',
	) as $url => $want ) {
		same( "address: $url", $want, GuardNgin_Goes_Page::leads( $url, $pages ) );
	}
	$GLOBALS['options']['home'] = 'https://www.example.com/shop';
	same( 'a website in a folder', array( 'address', '' ), array( GuardNgin_Goes_Page::leads( '/shop/sitemap/', array( 12 => '/shop/sitemap' ) ), GuardNgin_Goes_Page::leads( '/sitemap/', array( 12 => '/shop/sitemap' ) ) ) );
	$GLOBALS['options'] = $was;
} );

group( 'goes page: when does it go', static function () {
	// join 1517: the same answers as for the others, see GuardNgin_Goes::items().
	$db       = goes_ready( array( 'wp-sitemap-page/wp-sitemap-page.php' => 'WP Sitemap Page' ), array(), array( 'wp-sitemap-page/wp-sitemap-page.php' ), array( 'permalink_structure' => '/%postname%/', 'home' => 'https://www.example.com' ) );
	$db->page = 'Sitemap';
	$db->more = '';
	// Who links to it is another test, and the database here has no answer for that.
	$links = new ReflectionProperty( 'GuardNgin_Goes_Page', 'links' );
	PHP_VERSION_ID < 80100 && $links->setAccessible( true );
	$was = $links->getValue();
	$links->setValue( null, new class() extends ArrayObject {
		#[ReturnTypeWillChange]
		public function offsetExists( $key ) {
			return true;
		}
		#[ReturnTypeWillChange]
		public function offsetGet( $key ) {
			return array( 'hard' => '', 'left' => array(), 'todo' => array() );
		}
	} );
	goes_days();
	$say = static function () {
		$i = goes_point( 'updates-goes-plugin-wp-sitemap-page' );
		return array( $i['status'], preg_match( '~ days\.( .*)?$~', $i['detail'], $m ) && isset( $m[1] ) ? $m[1] : '' );
	};
	same( 'its page shows nothing else', '', GuardNgin_Goes_Page::why() );
	same( 'nothing stops it, and it is night', array( 'fix', '' ), $say() );
	GuardNgin_Goes::halted( GOES_OFF );
	same( 'another one was put back in this night', array( 'ok', ' It waits, because GuardNgin put Old Slider back: without it a page was not as before. The others go in the next night.' ), $say() );
	same( 'the command line says it too', 'It does not go by itself yet: ' . GuardNgin_Goes::halt() . '.', GuardNgin_Goes::asks( 'plugin-wp-sitemap-page' ) );
	$u = GuardNgin_Goes::plan()['plugin-wp-sitemap-page'];
	same( 'after the check of a person', 1, preg_match( '~ It goes in the next minutes\.$~', GuardNgin_Goes_Page::point( array( 'soon' => true ) + $u )['detail'] ) );
	$links->setValue( null, $was );
	goes_end();
} );

group( 'goes page: words', static function () {
	$P     = 'GuardNgin_Goes_Page';
	$pages = array( 12 => array( 'title' => 'Sitemap', 'url' => 'https://www.example.com/sitemap/' ) );
	$job   = array( 'page' => array( 'pages' => $pages, 'from' => array( 'the footer of Divi', 'a widget' ), 'left' => array() ) );
	$was   = $GLOBALS['options'];
	$GLOBALS['options']['home'] = 'https://www.example.com';
	same( 'History: all links are gone', ' The page "Sitemap" is a draft now, and its address /sitemap/ leads to the home page. The links to it are gone from: the footer of Divi, a widget.', $P::says( $job ) );
	$job['page']['left'] = array( 'a widget' );
	same( 'History: one stays, and nobody says that it is gone', ' The page "Sitemap" is a draft now, and its address /sitemap/ leads to the home page. The links to it are gone from: the footer of Divi. A link to it stays in a widget. It leads to the home page.', $P::says( $job ) );
	same( 'History: a plugin without such a page says nothing', '', $P::says( array() ) );
	same( 'the seal of one part does not fit another part or job', 3, count( array_unique( array( $P::seal( 'a', 1, 'x' ), $P::seal( 'a', 2, 'x' ), $P::seal( 'b', 1, 'x' ) ) ) ) );
	$GLOBALS['options'] = $was;
} );
