<?php
/**
 * One reader for the attributes of a tag, and the checks that read a page with it. lane less-notices.
 *
 * @package GuardNgin
 */

class_exists( 'GuardNgin_Check_Settings', false ) || require GUARDNGIN_DIR . 'includes/checks/settings.php';

group( 'attribute: what a browser takes', static function () {
	$a = 'GuardNgin_Attribute';
	foreach ( array(
		'<a href="/x/">'                      => '/x/',
		'<a href ="/x/">'                     => '/x/',
		'<a href= "/x/">'                     => '/x/',
		"<a\n\thref\n=\n'/x/'>"               => '/x/',
		'<a href=/x/>'                        => '/x/',
		'<A HREF="/x/">'                      => '/x/',
		'<a href=" /x/ ">'                    => '/x/',
		'<a class="b"href="/x/">'             => '/x/',
		'<a/href="/x/">'                      => '/x/',
		'<a href="/x/" href="/y/">'           => '/x/',
		'<a title="a > b" href="/x/">'        => '/x/',
		'<a title=\'href="/no/"\' href="/x/">' => '/x/',
		'<a href="/x/?a=1&amp;b=2">'          => '/x/?a=1&b=2',
		'<a href="">'                         => '',
		'<a href>'                            => '',
		'<a data-href="/no/">'                => null,
		'<a title="href=/no/">'               => null,
		'<a>'                                 => null,
		''                                    => null,
	) as $tag => $want ) {
		same( "attribute: $tag", $want, $a::get( $tag, 'href' ) );
	}
	same( 'attribute: all of them', array( 'type' => 'email', 'required' => '', 'value' => 'a=b', 'name' => "it's" ), $a::all( '<input type = email required value="a=b" NAME="it\'s" />' ) );
	same( 'attribute: without its tag, as it stands there', array( 'href' => '/?a&amp;b' ), $a::all( ' href ="/?a&amp;b"', false ) );
} );

group( 'attribute: a page in one way of writing', static function () {
	$a = 'GuardNgin_Attribute';
	$good = '<!DOCTYPE html><p class="a b" id=\'c\'>1 < 2 and a = b</p><br/><img src="/a.png" alt="" />';
	same( 'plain: what is written well stays letter by letter', $good, $a::plain( $good ) );
	same( 'plain: spaces, capitals, no quotes', '<a href="/x/" class="b">A = B</a>', $a::plain( '<a href ="/x/" CLASS=b>A = B</a>' ) );
	same( 'plain: a quote inside stays whole', '<a title=\'say "hi"\' href="/x/">', $a::plain( '<a title = \'say "hi"\' href="/x/">' ) );
	same( 'plain: a quote that never ends takes no other tag with it', '<a href ="/x/><b class="c">', $a::plain( '<a href ="/x/><b class= c>' ) );
	$long = '<p ' . implode( ' ', array_map( static function ( $n ) {
		return "A$n = b";
	}, range( 1, 300 ) ) ) . '>';
	same( 'plain: three hundred of them are no tag of a page', $long, $a::plain( $long ) );
	same( 'plain: a long value stays', strlen( '<p data-x="' ) + 300000 + 2, strlen( $a::plain( '<p data-x = "' . str_repeat( 'x', 300000 ) . '">' ) ) );
	$t = microtime( true );
	$a::plain( str_repeat( '<a href ="', 60000 ) . str_repeat( '<a b = \'c ', 60000 ) );
	same( 'plain: a broken page of a million letters is read quickly', true, microtime( true ) - $t < 2 );
} );

group( 'attribute: the checks that read a page', static function () {
	// The website where the link was there and GuardNgin did not see it.
	foreach ( array( 'href ="%s"', "href = '%s'", 'href=%s', 'HREF="%s"' ) as $way ) {
		$page = GuardNgin_Law_Page::read( '<html><body><main><p>Hi</p></main><footer id ="main-footer"><p>Copyright 2026 | <a ' . sprintf( $way, 'https://www.example.com/privacy-policy/' ) . '>Privacy Policy</a></p></footer></body></html>', 'https://www.example.com/' );
		same( "law: the link is found: $way", true, false !== strpos( json_encode( $page, JSON_UNESCAPED_SLASHES ), '/privacy-policy/' ) );
	}
	same( 'content: links', array( 'https://www.example.com/a/', 'https://www.example.com/b', 'https://www.example.com/c' ), GuardNgin_Check_Content::links_in( '<a href ="/a/#x"></a><a class=x href=/b?y=1></a><A HREF = \'/c\'></a><a href="#top"></a><a name="x"></a>', 'www.example.com' ) );
	foreach ( array(
		'<meta name="robots" content="noindex, nofollow">' => true,
		'<meta content="noindex" name="robots">'           => true,
		"<META NAME = 'robots' CONTENT = NOINDEX>"         => true,
		'<meta name="robots" content="index, follow">'     => false,
		'<meta name="googlebot-news" content="noindex">'   => false,
		'<meta name="description" content="robots noindex">' => false,
	) as $tag => $want ) {
		same( "settings: $tag", $want, GuardNgin_Check_Settings::says_no( "<head>$tag</head>" ) );
	}
} );
