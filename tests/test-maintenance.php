<?php
/**
 * Tests: the page that visitors see while WordPress updates.
 *
 * That WordPress shows it, with its headers, and that it opens by itself, is proven by hand, see QA-CHECKLIST.md.
 *
 * @package GuardNgin
 */

if ( ! function_exists( 'get_plugins' ) ) {
	function get_plugins() {
		return $GLOBALS['plugins'];
	}
	function get_bloginfo() {
		return '7.2';
	}
	function is_plugin_active_for_network() {
		return false;
	}
	function get_stylesheet() {
		return 'x';
	}
	function wp_get_themes() {
		return array();
	}
}
if ( ! function_exists( 'is_serialized' ) ) {
	function is_serialized( $v ) {
		return is_string( $v ) && ( 'b:0;' === $v || false !== @unserialize( $v, array( 'allowed_classes' => false ) ) );
	}
}
/** A website without anything of it. */
function mnt_site( $html = '<html><body></body></html>' ) {
	$GLOBALS['options']     = array( 'blogname' => 'Kedai &amp; Sons' );
	$GLOBALS['home']        = 'https://www.example.com';
	$GLOBALS['http']        = array( 'https://www.example.com/' => array( 200, '', $html ) );
	$GLOBALS['server']      = null;
	$GLOBALS['asked']       = array();
	$GLOBALS['uploads']     = WP_CONTENT_DIR . '/uploads';
	$GLOBALS['theme_mods']  = array();
	$GLOBALS['attachments'] = array();
	$GLOBALS['main_site']   = true;
	is_dir( $GLOBALS['uploads'] ) || mkdir( $GLOBALS['uploads'], 0755, true );
	is_file( GuardNgin_Maintenance::file() ) && unlink( GuardNgin_Maintenance::file() );
	return GuardNgin_Maintenance::file();
}

/** The point as the check gives it: id, status, fix. */
function mnt_point() {
	$i = GuardNgin_Maintenance::update_page();
	return $i ? array( $i[0]['id'], $i[0]['status'], (string) $i[0]['fix'] ) : array();
}

/** The page of WP Toolkit. */
function mnt_toolkit( $from = '', $to = '' ) {
	return str_replace( $from, $to, str_replace( 'https://example.com', 'https://www.example.com', file_get_contents( __DIR__ . '/samples/maintenance-toolkit.txt' ) ) );
}

/** A logo in the uploads folder, as the one of WordPress. */
function mnt_logo( $name, $make ) {
	$file = $GLOBALS['uploads'] . '/' . $name;
	if ( is_string( $make ) ) {
		file_put_contents( $file, $make );
	} else {
		list( $w, $h, $ground, $ink ) = $make;
		$img                          = imagecreatetruecolor( $w, $h );
		imagesavealpha( $img, true );
		imagealphablending( $img, false );
		imagefill( $img, 0, 0, null === $ground ? imagecolorallocatealpha( $img, 0, 0, 0, 127 ) : imagecolorallocate( $img, ...$ground ) );
		imagefilledrectangle( $img, (int) ( $w / 4 ), (int) ( $h / 4 ), (int) ( $w / 2 ), (int) ( $h / 2 ), imagecolorallocate( $img, ...$ink ) );
		'.jpg' === substr( $name, -4 ) ? imagejpeg( $img, $file ) : imagepng( $img, $file );
	}
	$GLOBALS['theme_mods']['custom_logo'] = 7;
	$GLOBALS['attachments'][7]            = 'https://www.example.com/wp-content/uploads/' . rawurlencode( $name );
	return GuardNgin_Maintenance::text();
}

/** Height of the logo in this page, and where it comes from. */
function mnt_img( $text ) {
	return preg_match( '~<img class="logo" src="([^"]{0,22})[^"]*" alt="[^"]*" style="height:(\d+)px">~', $text, $m ) ? array( (int) $m[2], $m[1] ) : array();
}

group( 'maintenance: whose page is it', static function () {
	$M = 'GuardNgin_Maintenance';
	mnt_site();
	$ours = $M::text();
	foreach ( array(
		'no file'                       => array( 'none', null ),
		'PHP may not read it'           => array( 'closed', false ),
		'guardngin'                          => array( 'guardngin', $ours ),
		'ours with more PHP'            => array( 'other', str_replace( '</body>', '<?php x(); ?></body>', $ours ) ),
		'ours with a short tag'         => array( 'other', str_replace( '</body>', '<?= 1 ?></body>', $ours ) ),
		'WP Toolkit'                    => array( 'known', mnt_toolkit() ),
		'WP Toolkit, http'              => array( 'known', mnt_toolkit( 'https://www.example.com', 'http://example.com' ) ),
		'WP Toolkit, another folder'    => array( 'known', mnt_toolkit( '/home/example/public_html', '/var/www/vhosts/a b/httpdocs' ) ),
		'WP Toolkit, other line ends'   => array( 'known', mnt_toolkit( "\n", "\r\n" ) ),
		'WP Toolkit, other words'       => array( 'changed', mnt_toolkit( 'Sorry for the inconvenience.', 'Sorry!' ) ),
		'WP Toolkit, other links'       => array( 'changed', mnt_toolkit( 'instagram.com/cPanel', 'instagram.com/us' ) ),
		'WP Toolkit, another address'   => array( 'changed', mnt_toolkit( 'https://www.example.com/wp-content/maintenance', 'https://old.example.net/wp-content/maintenance' ) ),
		'WP Toolkit with more PHP'      => array( 'other', mnt_toolkit( "header('Retry-After: 600');", "header('Retry-After: 600'); x();" ) ),
		'WP Toolkit with PHP below'     => array( 'other', mnt_toolkit( '</body>', '<?php x(); ?></body>' ) ),
		'PHP hidden in the comment'     => array( 'other', mnt_toolkit( '/home/example/public_html/', "/home/?><?php x(); //" ) ),
		'somebody else'                 => array( 'other', '<?php echo "We are back soon";' ),
		'empty'                         => array( 'other', '' ),
	) as $name => list( $want, $text ) ) {
		same( "whose: $name", $want, $M::whose( $text ) );
	}
} );

group( 'maintenance: the copy of the old page is no sign of a break-in', static function () {
	$M    = 'GuardNgin_Maintenance';
	$own  = array( 'www.example.com', 'example.com' );
	$sign = static function ( $raw ) use ( $own, $M ) {
		$r = GuardNgin_Check_Hacked::judge_option( $M::OPTION, $raw, $own );
		return array( '' !== $r['code'] || $r['odd'], '' !== $r['spam'] );
	};
	$keep = static function ( $text, $more = array() ) {
		return serialize( $more + array( 'was' => array( 'text' => base64_encode( $text ), 'mode' => 420 ), 'sums' => array( str_repeat( 'a', 64 ) ), 'found' => array( 'phone' => '' ), 'looked' => 1 ) );
	};
	$bad  = '<?php ' . 'ev' . 'al( base64' . '_decode( $_POST["x"] ) ); ' . str_repeat( '// more of it ', 60 );
	// As GuardNgin really writes it, and as the check reads it.
	$file = mnt_site();
	file_put_contents( $file, mnt_toolkit() );
	same( 'written', true, $M::write( true )['ok'] );
	$raw = serialize( get_option( $M::OPTION ) );
	same( 'the coded page is in it', true, false !== strpos( $raw, base64_encode( mnt_toolkit() ) ) );
	same( 'as GuardNgin writes it', array( false, false ), $sign( $raw ) );
	same( 'the usual page', array( false, false ), $sign( $keep( mnt_toolkit() ) ) );
	same( 'with other words', array( false, false ), $sign( $keep( mnt_toolkit( 'Sorry for the inconvenience.', 'Sorry!' ) ) ) );
	same( 'the same value in another option is a sign', true, '' !== GuardNgin_Check_Hacked::judge_option( 'another_option', $raw, $own )['code'] );
	same( 'bad code in its place', true, $sign( $keep( $bad ) )[0] );
	same( 'bad code, and its sum beside it', true, $sign( $keep( $bad, array( 'sums' => array( hash( 'sha256', $bad ) ) ) ) )[0] );
	same( 'the page with more PHP', true, $sign( $keep( mnt_toolkit( '</body>', '<?php x(); ?></body>' ) ) )[0] );
	same( 'bad code beside the usual page', true, $sign( $keep( mnt_toolkit(), array( 'more' => base64_encode( $bad ) ) ) )[0] );
	same( 'no list', true, $sign( base64_encode( $bad ) )[0] );
	$M::undo();
} );

group( 'maintenance: the numbers', static function () {
	$M = 'GuardNgin_Maintenance';
	foreach ( array(
		'012-345 6789'      => array( '+60123456789', '012-345 6789' ),
		'+60 12-345 6789'   => array( '+60123456789', '012-345 6789' ),
		'+60 (0)12 3456789' => array( '+60123456789', '012-345 6789' ),
		'60123456789'       => array( '+60123456789', '012-345 6789' ),
		'0060123456789'     => array( '+60123456789', '012-345 6789' ),
		'011-2345 6789'     => array( '+601123456789', '011-2345 6789' ),
		'03-1234 5678'      => array( '+60312345678', '03-1234 5678' ),
		'04-123 4567'       => array( '+6041234567', '04-123 4567' ),
		'088-123 456'       => array( '+6088123456', '088-123 456' ),
		'1300-88-1234'      => array( '1300881234', '1300-88-1234' ),
		'+65 6123 4567'     => array( '+6561234567', '+6561234567' ),
		'12345'             => array( '', '' ),
		'3456789'           => array( '', '' ),
		'012-345'           => array( '', '' ),
		'call us'           => array( '', '' ),
		'"><script>'        => array( '', '' ),
		''                  => array( '', '' ),
	) as $in => list( $n, $shown ) ) {
		same( "number: $in", array( $n, $shown ), array( $M::number( $in ), $M::number( $in ) ? $M::shown( $M::number( $in ) ) : '' ) );
	}
	foreach ( array(
		'one of each'                   => array( '<a href="tel:+60312345678">a</a><a href="https://wa.me/60123456789?text=Hi">b</a>', '+60312345678', '+60123456789' ),
		'the same twice'                => array( '<a href="tel:0312345678">a</a><a href="tel:+603-1234%205678">a</a>', '+60312345678', '' ),
		'two phones'                    => array( '<a href="tel:0312345678">a</a><a href="tel:0323456789">a</a>', '', '' ),
		'one good and one broken phone' => array( '<a href="tel:0312345678">a</a><a href="tel:123">a</a>', '', '' ),
		'api address'                   => array( "<a class=x href='https://api.whatsapp.com/send?text=a&amp;phone=%2B60123456789'>b</a>", '', '+60123456789' ),
		'two for WhatsApp'              => array( '<a href="https://wa.me/60123456789">b</a><a href="https://api.whatsapp.com/send?phone=60198765432">b</a>', '', '' ),
		'WhatsApp without the country'  => array( '<a href="https://wa.me/0123456789">b</a>', '', '' ),
		'a group and a short link'      => array( '<a href="https://wa.me/message/ABC1">b</a><a href="https://chat.whatsapp.com/60123456789">b</a>', '', '' ),
		'only text'                     => array( 'Call 03-1234 5678', '', '' ),
		'a comment in its place'        => array( '<article><ol class="commentlist"><li id="comment-4" class="comment even"><div class="comment-body"><p>Hi <br><a href="tel:0312345678">me</a></div></li></ol></article>', '', '' ),
		'a comment of a block theme'    => array( '<div class="wp-block-comment-content"><p><a href="https://wa.me/60123456789">me</a></p></div>', '', '' ),
		'a comment that only WordPress marked' => array( '<div><a href="tel:0312345678" rel="nofollow ugc">me</a></div>', '', '' ),
		'after a comment, and its own'  => array( '<div id="comments"><p><a href="tel:0323456789">me</a></div><p><a rel="nofollow" href="tel:0312345678">a</a></p>', '+60312345678', '' ),
		'a page that says something of comments' => array( '<body class="comments-closed"><p class="nocomment"><a href="tel:0312345678">a</a></p></body>', '+60312345678', '' ),
		'not shown'                     => array( '<!-- <a href="tel:0312345678">a</a> --><script>x = \'<a href="tel:0323456789">\';</script>', '', '' ),
		'several, one in the footer'    => array( '<main><a href="tel:0323456789">a</a></main><footer id="main-footer"><a href="tel:0312345678">a</a></footer>', '+60312345678', '' ),
		'several, one in the line above the header' => array( '<div id="top-header"><a href="tel:0312345678">a</a></div><div><a href="tel:0323456789">a</a></div>', '+60312345678', '' ),
		'several in header and footer'  => array( '<header><a href="tel:0312345678">a</a></header><footer><a href="tel:0323456789">a</a></footer>', '', '' ),
		'several, none in them'         => array( '<header></header><a href="tel:0312345678">a</a><a href="tel:0323456789">a</a>', '', '' ),
		'the header of a post is none'  => array( '<article><header><a href="tel:0312345678">a</a></header></article><p><a href="tel:0323456789">a</a></p>', '', '' ),
		'a comment in the footer'       => array( '<a href="tel:0323456789">a</a><a href="tel:0378901234">a</a><footer><ul class="comments"><li><a href="tel:0312345678">a</a></ul></footer>', '', '' ),
	) as $name => list( $html, $phone, $whatsapp ) ) {
		same( "home page: $name", array( 'phone' => $phone, 'whatsapp' => $whatsapp ), $M::read( $html ) );
	}

	mnt_site( '<html><a href="tel:0312345678">a</a></html>' );
	$M::write();
	same( 'from the home page', array( 'Call' => '+60312345678' ), $M::links() );
	same( 'filled in goes first, and the page has it at once', array( array( true, 'Saved. The page for updates has the numbers now.' ), 1, 1, 0 ), array( array_values( $M::fill( array( 'phone' => '012-345 6789', 'whatsapp' => '019-876 5432' ) ) ), substr_count( file_get_contents( $M::file() ), '<a href="tel:+60123456789">' ), substr_count( file_get_contents( $M::file() ), '<a href="https://wa.me/60198765432">' ), substr_count( file_get_contents( $M::file() ), '60312345678' ) ) );
	same( 'a wrong one changes nothing', array( false, array( 'phone' => '+60123456789', 'whatsapp' => '+60198765432' ) ), array( $M::fill( array( 'phone' => '12', 'whatsapp' => '' ) )['ok'], $M::filled() ) );
	same( 'WhatsApp needs a number with a country', false, $M::fill( array( 'whatsapp' => '1300-88-1234' ) )['ok'] );
	same( 'one alone, and the other stays', array( true, array( 'phone' => '', 'whatsapp' => '+60198765432' ) ), array( $M::fill( array( 'phone' => '' ) )['ok'], $M::filled() ) );
	same( 'an empty one takes the home page again', array( 'Call' => '+60312345678', 'WhatsApp' => '+60198765432' ), $M::links() );
	$GLOBALS['options'][ $M::OPTION ]['looked'] = 1;
	$GLOBALS['http']                            = array();
	$M::update_page();
	same( 'the home page does not answer: the number stays', '+60312345678', $M::links()['Call'] );
} );

group( 'maintenance: the page', static function () {
	$M    = 'GuardNgin_Maintenance';
	$file = mnt_site( '<html><a href="tel:0312345678">a</a><a href="https://wa.me/60123456789">b</a></html>' );
	$M::write();
	$text = file_get_contents( $file );
	$out  = array();
	exec( escapeshellarg( PHP_BINARY ) . ' -n -d display_errors=1 -r ' . escapeshellarg( 'define( "ABSPATH", "x" ); include $argv[1]; echo "|" . http_response_code();' ) . ' ' . escapeshellarg( $file ), $out );
	$out = implode( "\n", $out );
	same( 'a PHP of its own, without WordPress: whole, and 503', array( 1, 1, 0 ), array( preg_match( '~^<!doctype html>~', $out ), preg_match( '~</html>\s*\|503$~', $out ), preg_match( '~Warning|Notice|Fatal|<\?~', $out ) ) );
	$none = array();
	exec( escapeshellarg( PHP_BINARY ) . ' -n ' . escapeshellarg( $file ), $none );
	same( 'somebody opens the file itself: nothing', '', implode( '', $none ) );
	// join 160: something was sent before it. No buffer, so that the headers are gone.
	$late = static function ( $page ) {
		$out = array();
		exec( escapeshellarg( PHP_BINARY ) . ' -n -d display_errors=1 -d output_buffering=0 -r ' . escapeshellarg( 'define( "ABSPATH", "x" ); echo "sent\n"; flush(); include $argv[1];' ) . ' ' . escapeshellarg( $page ), $out );
		return array( substr_count( implode( "\n", $out ), 'headers already sent' ), substr_count( implode( "\n", $out ), '</html>' ) );
	};
	$old = $M::BEFORE . substr( $text, strlen( $M::HEAD ) );
	file_put_contents( $file . '.old', $old );
	same( 'something was sent already: no warning, and the page is whole', array( 0, 1 ), $late( $file ) );
	same( 'the control: the page until 1.5.18 warned', array( 3, 1 ), $late( $file . '.old' ) );
	unlink( $file . '.old' );
	same( 'words of the design', array( 1, 1, 1, 1, 0, 0 ), array( substr_count( $text, '<title>We’ll be right back - Kedai &amp; Sons</title>' ), substr_count( $text, '<h1>We’ll be right back</h1>' ), substr_count( $text, '<p>We’re updating our website.<br>It usually takes a few minutes.</p>' ), substr_count( $text, '<div class="name">Kedai &amp; Sons</div>' ), substr_count( $text, 'mailto:' ), substr_count( $text, '{' . 'name}' ) ) );
	same( 'numbers as people write them', array( 1, 1 ), array( substr_count( $text, 'Call 03-1234 5678</a>' ), substr_count( $text, 'WhatsApp 012-345 6789</a>' ) ) );
	same( 'nothing from another place, and nothing of the visitor', array( 0, 0 ), array( preg_match( '~(?:src|href)="https?://(?!wa\.me/)~', $text ), preg_match( '~\$_|getenv|REQUEST_URI|HTTP_HOST~', $text ) ) );
	same( 'planned work is prepared', array( 1, 1 ), array( substr_count( $M::text( 'today at 3:00 PM' ), '<h1>We’re working on our website</h1>' ), substr_count( $M::text( 'today at 3:00 PM' ), '<p>We expect to be back today at 3:00 PM.<br>Thank you for your patience.</p>' ) ) );

	$GLOBALS['options']['blogname'] = '</title><script>x()</script> <?php x(); ?> "{now}" {say}';
	$bad                            = $M::text();
	same( 'a name with code in it is only text', array( true, 0, 0, 1 ), array( $M::is_good( $bad ), substr_count( $bad, 'x()</script>' ), substr_count( $bad, '<?php x' ), substr_count( $bad, '<h1>' ) ) );
	$GLOBALS['options']['blogname'] = '';
	same( 'no name: the address', 1, substr_count( $M::text(), '<div class="name">example.com</div>' ) );
	same( 'a page that PHP cannot read is not good', array( false, false, false ), array( $M::is_good( $M::HEAD . 'x' ), $M::is_good( str_replace( '</html>', '<?php ( </html>', $text ) ), $M::is_good( substr( $text, 0, -9 ) ) ) );
	same( 'our PHP is good PHP', true, $M::is_good( $text ) );
} );

group( 'maintenance: the logo', static function () {
	mnt_site();
	$dark = array( 30, 40, 90 );
	same( 'wide: not wider than 300', array( 43, 'data:image/png;base64,' ), mnt_img( mnt_logo( 'wide.png', array( 560, 80, null, $dark ) ) ) );
	same( 'square', array( 112, 'data:image/png;base64,' ), mnt_img( mnt_logo( 'square.png', array( 320, 320, null, $dark ) ) ) );
	same( 'JPG with a white ground', array( 82, 'data:image/jpeg;base64' ), mnt_img( mnt_logo( 'a b.jpg', array( 300, 150, array( 255, 255, 255 ), $dark ) ) ) );
	same( 'white on nothing: the name', array(), mnt_img( mnt_logo( 'white.png', array( 300, 150, null, array( 255, 255, 255 ) ) ) ) );
	same( 'white on a dark ground stays', 82, mnt_img( mnt_logo( 'ground.png', array( 300, 150, $dark, array( 255, 255, 255 ) ) ) )[0] );
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 100"><path %s d="M0 0h9v9z"/></svg>';
	same( 'drawing', array( 67, 'data:image/svg+xml;bas' ), mnt_img( mnt_logo( 'a.svg', sprintf( $svg, 'fill="#1F2A44"' ) ) ) );
	same( 'drawing without a colour is black', 67, mnt_img( mnt_logo( 'a.svg', sprintf( $svg, '' ) ) )[0] );
	same( 'white drawing: the name', array( array(), array() ), array( mnt_img( mnt_logo( 'a.svg', sprintf( $svg, 'fill="#fff"' ) ) ), mnt_img( mnt_logo( 'a.svg', sprintf( $svg, 'style="fill:white"' ) ) ) ) );
	same( 'no image', array(), mnt_img( mnt_logo( 'x.png', '<?php x();' ) ) );
	// Only the first bytes of an image with so many pixels: whoever looks at it gets nothing.
	$png = static function ( $w, $h ) {
		$head = 'IHDR' . pack( 'NNCCCCC', $w, $h, 8, 6, 0, 0, 0 );
		return "\x89PNG\r\n\x1a\n" . pack( 'N', 13 ) . $head . pack( 'N', crc32( $head ) );
	};
	same( 'more than 3 megapixels, and no smaller one: the name', array( array(), 1 ), array( mnt_img( mnt_logo( 'large.png', $png( 4000, 1000 ) ) ), substr_count( GuardNgin_Maintenance::text(), '<div class="name">' ) ) );
	$sizes = static function ( $sizes ) {
		wp_update_attachment_metadata( 7, array( 'sizes' => array_map( static function ( $name ) {
			return array( 'file' => $name );
		}, $sizes ) ) );
	};
	mnt_logo( 'large-768.png', array( 768, 192, null, $dark ) );
	mnt_logo( 'large-white.png', array( 300, 75, null, array( 255, 255, 255 ) ) );
	$sizes( array( 'medium' => 'large-white.png', 'medium_large' => 'large-768.png' ) );
	same( 'the smaller one of WordPress, and not the large one', array( array( 58, 'data:image/png;base64,' ), true ), array( mnt_img( mnt_logo( 'large.png', $png( 4000, 1000 ) ) ), false !== strpos( GuardNgin_Maintenance::text(), base64_encode( file_get_contents( $GLOBALS['uploads'] . '/large-768.png' ) ) ) ) );
	$sizes( array( 'medium' => 'large-white.png' ) );
	same( 'a smaller one that is white: the name', array(), mnt_img( GuardNgin_Maintenance::text() ) );
	$sizes( array( 'medium' => 'large-white.png', 'medium_large' => '../../../secret.png' ) );
	same( 'a smaller one that is not there: the name', array(), mnt_img( GuardNgin_Maintenance::text() ) );
	// Divi knows only the address of its logo.
	$sizes( array( 'medium_large' => 'large-768.png' ) );
	$GLOBALS['theme_mods'] = array();
	$GLOBALS['template']   = 'Divi';
	$GLOBALS['options']['et_divi'] = array( 'divi_logo' => $GLOBALS['attachments'][7] );
	same( 'the same with the logo of Divi', 58, mnt_img( GuardNgin_Maintenance::text() )[0] );
	unset( $GLOBALS['template'], $GLOBALS['options']['et_divi'] );
	$sizes( array() );
	same( 'with fewer it is looked at', array(), mnt_img( mnt_logo( 'less.png', $png( 2000, 500 ) ) ) );
	$big = mnt_logo( 'big.svg', sprintf( $svg, '' ) . str_repeat( ' ', GuardNgin_Maintenance::LOGO ) );
	same( 'a large one stays a file', array( 67, 'https://www.example.co' ), mnt_img( $big ) );
	file_put_contents( ABSPATH . 'secret.svg', sprintf( $svg, '' ) );
	foreach ( array( 'another website' => 'https://cdn.example.net/wp-content/uploads/a.svg', 'outside the folder' => 'https://www.example.com/wp-content/uploads/../../secret.svg', 'not there' => 'https://www.example.com/wp-content/uploads/none.svg' ) as $name => $url ) {
		$GLOBALS['attachments'][7] = $url;
		same( "$name: the name", array(), mnt_img( GuardNgin_Maintenance::text() ) );
	}
	unlink( ABSPATH . 'secret.svg' );
} );

group( 'maintenance: point, repair and Undo', static function () {
	$M    = 'GuardNgin_Maintenance';
	$F    = 'GuardNgin_Fixes';
	$fix  = array( $M::ITEM, 'fix', $M::FIX );
	$file = mnt_site();
	$do   = static function ( $by = 'automatic' ) use ( $F, $M ) {
		return $F::apply( $M::FIX, $by )['ok'];
	};
	// join 160: the page until 1.5.18 is there, with its sum in the database, without it, and changed by somebody.
	$do();
	$new = file_get_contents( $file );
	$old = $M::BEFORE . substr( $new, strlen( $M::HEAD ) );
	foreach ( array( 'with its sum' => array( hash( 'sha256', $old ) ), 'without it' => array() ) as $what => $sums ) {
		file_put_contents( $file, $old );
		$GLOBALS['options'][ $M::OPTION ]['sums'] = $sums;
		same( "the page until 1.5.18, $what: a new one takes its place", array( 'guardngin', $fix, true, $new ), array( $M::whose( $old ), mnt_point(), $do(), file_get_contents( $file ) ) );
	}
	$GLOBALS['options'][ $M::OPTION ]['sums'] = array();
	file_put_contents( $file, str_replace( 'be right back', 'be gone', $old ) );
	same( 'the page until 1.5.18, and somebody changed it: GuardNgin asks', array( array( $M::ITEM . '-edited', 'info', $M::FIX ), false ), array( mnt_point(), $do() ) );
	$file = mnt_site();
	same( 'none: GuardNgin makes one', array( $fix, true, 'guardngin', array( $M::ITEM, 'ok', '' ) ), array( mnt_point(), $do(), $M::whose( file_get_contents( $file ) ), mnt_point() ) );
	$log = $F::log();
	same( 'Undo: gone again, and it stays so', array( true, false, array( $M::ITEM . '-changed', 'info', $M::FIX ) ), array( $F::undo( end( $log )['key'] )['ok'], file_exists( $file ), mnt_point() ) );
	same( 'the button puts it back', array( true, 'ok' ), array( $do( '' ), mnt_point()[1] ) );

	foreach ( array( 'known' => mnt_toolkit(), 'changed' => mnt_toolkit( 'Sorry', 'Oh' ) ) as $whose => $old ) {
		mnt_site();
		file_put_contents( $file, $old );
		chmod( $file, 0640 );
		if ( 'changed' === $whose ) {
			same( 'changed: a notice with a button, and never by itself', array( array( $M::ITEM . '-changed', 'info', $M::FIX ), false, $old ), array( mnt_point(), $do(), file_get_contents( $file ) ) );
			$GLOBALS['options'][ $F::OFF ] = array();
			same( 'changed: by a person', true, $do( '' ) );
		} else {
			same( 'WP Toolkit: GuardNgin replaces it by itself', array( $fix, true ), array( mnt_point(), $do() ) );
		}
		// WP Toolkit writes its own one again, and a name changes: two more lines, and still the first page is kept.
		$GLOBALS['options']['blogname'] = 'Another name';
		same( "$whose: another name, so it is written again", array( $fix, true, 'ok' ), array( mnt_point(), $do(), mnt_point()[1] ) );
		$log = $F::log();
		clearstatcache();
		same( "$whose: Undo", array( true, $old, 0640 ), array( $F::undo( end( $log )['key'] )['ok'], file_get_contents( $file ), fileperms( $file ) & 0777 ) );
		$do( '' );
		$M::leave();
		same( "$whose: GuardNgin is deleted, the page is back", $old, file_get_contents( $file ) );
	}

	mnt_site();
	$do();
	file_put_contents( $file, mnt_toolkit() );
	same( 'WP Toolkit wrote it again: ours comes back', array( $fix, true, 'guardngin' ), array( mnt_point(), $do(), $M::whose( file_get_contents( $file ) ) ) );

	mnt_site();
	file_put_contents( $file, '<?php echo "Mine";' );
	same( 'of somebody else: it stays, also with a click', array( array( $M::ITEM . '-own', 'info', '' ), false, false, '<?php echo "Mine";' ), array( mnt_point(), $do(), $do( '' ), file_get_contents( $file ) ) );
	$M::leave();
	same( 'and when GuardNgin is deleted', '<?php echo "Mine";', file_get_contents( $file ) );

	mnt_site();
	$GLOBALS['refuse'] = $M::OPTION;
	file_put_contents( $file, mnt_toolkit() );
	same( 'no copy, no change', array( false, mnt_toolkit() ), array( $do( '' ), file_get_contents( $file ) ) );
	$GLOBALS['refuse'] = $F::LOG;
	same( 'no note, no change', array( false, mnt_toolkit() ), array( $do( '' ), file_get_contents( $file ) ) );
	unset( $GLOBALS['refuse'] );

	mnt_site();
	file_put_contents( $file, mnt_toolkit() );
	$M::write();
	same( 'killed after the change: done', array( true, false ), array( $M::finish( array( 'page' => 'known' ), array( 'page' => 1 ), false )['ok'], $M::finish( array( 'page' => 'guardngin' ), array( 'page' => 1 ), false )['ok'] === false ) );
	file_put_contents( $file, mnt_toolkit() );
	same( 'killed before it: later', array( false, true ), array_intersect_key( array_values( $M::finish( array( 'page' => 'known' ), array( 'page' => 1 ), false ) ), array( 0 => 1 ) ) + array( 1 => $M::finish( array( 'page' => 'known' ), array( 'page' => 1 ), false )['later'] ) );

	// The page of a version before this one, with other PHP at its top.
	$old = str_replace( 'Retry-After: 120', 'Retry-After: 300', file_get_contents( $file ) === mnt_toolkit() ? $M::text() : '' );
	file_put_contents( $file, $old );
	same( 'a page of GuardNgin with an old top, without its sum', 'other', $M::whose( $old ) );
	$GLOBALS['options'][ $M::OPTION ]['sums'] = array( hash( 'sha256', $old ) );
	same( 'and with it: written again', array( 'guardngin', $fix, true, $M::text() ), array( $M::whose( $old ), mnt_point(), $do(), file_get_contents( $file ) ) );

	mnt_site();
	$do();
	$old                                = file_get_contents( $file );
	$GLOBALS['translated']['blogname'] = 'Nama lain';
	same( 'another plugin gives another name: the page stays as it is', array( 'ok', $old ), array( mnt_point()[1], $M::text() ) );
	unset( $GLOBALS['translated'] );
	$GLOBALS['options']['blogname'] = 'New name';
	same( 'a new name that is stored counts', array( 'fix', false ), array( mnt_point()[1], $old === $M::text() ) );
	$do();
	file_put_contents( $file, $old );
	same( 'killed before a new name is there: still ours, and not "somebody changed it"', array( 'guardngin', $fix, true ), array( $M::whose( $old ), mnt_point(), $do() ) );

	mnt_site();
	$GLOBALS['stub_multisite'] = true;
	$GLOBALS['main_site']      = false;
	same( 'network, another website', array( array(), false, false ), array( mnt_point(), $do( '' ), file_exists( $file ) ) );
	$GLOBALS['stub_multisite'] = false;
	$GLOBALS['main_site']      = true;
} );

group( 'maintenance: the other checks know it', static function () {
	$M    = 'GuardNgin_Maintenance';
	$file = mnt_site();
	$M::write();
	$text = file_get_contents( $file );
	$sum  = new ReflectionMethod( 'GuardNgin_Watch', 'loader_sum' );
	$note = new ReflectionMethod( 'GuardNgin_Watch', 'notes' );
	PHP_VERSION_ID < 80100 && $sum->setAccessible( true );
	PHP_VERSION_ID < 80100 && $note->setAccessible( true );
	same( 'watch: our change is noted', md5( $text ), $note->invoke( null )[0]['loaders:maintenance.php']['value'] );
	same( 'watch: the page of WP Toolkit is no news, a changed one is', array( 'known', false ), array( $sum->invoke( null, 'maintenance.php', mnt_toolkit() ), 'known' === $sum->invoke( null, 'maintenance.php', mnt_toolkit( 'Sorry', 'Oh' ) ) ) );
	same( 'watch: only in this file', false, 'known' === $sum->invoke( null, 'db.php', mnt_toolkit() ) );
	$bad = str_replace( '</body>', '<script src="//bad.example"></script></body>', $text );
	file_put_contents( $file, $bad );
	same( 'somebody changed our page: GuardNgin says it, and does not repair it in silence', array( 'edited', array( $M::ITEM . '-edited', 'info', $M::FIX ), false, $bad ), array( $M::whose( $bad ), mnt_point(), GuardNgin_Fixes::apply( $M::FIX, 'automatic' )['ok'], file_get_contents( $file ) ) );
	same( 'a person writes it again, and the changed one is not kept', array( true, $text, null ), array( GuardNgin_Fixes::apply( $M::FIX )['ok'], file_get_contents( $file ), $GLOBALS['options'][ $M::OPTION ]['was'] ) );
	unset( $GLOBALS['options'][ $M::OPTION ]['sums'] );
	same( 'without the sum: the page of today is still ours', 'guardngin', $M::whose( $text ) );
	$GLOBALS['options'][ $M::OPTION ]['sums'] = array( hash( 'sha256', $text ) );
	same( 'loaders: ours, and not with a word more', array( true, false ), array( $M::is_written( $text ), $M::is_written( str_replace( '</body>', '<script src="//bad.example"></script></body>', $text ) ) ) );
	$M::undo();
	same( 'watch: gone is noted', array( true, null ), array( array_key_exists( 'value', $note->invoke( null )[0]['loaders:maintenance.php'] ), $note->invoke( null )[0]['loaders:maintenance.php']['value'] ) );
	same( 'the step is in the list, and daily', array( true, 'daily' ), array( in_array( 'update_page', GuardNgin_Runner::steps( 'updates' ), true ), GuardNgin_Runner::RHYTHM['updates.update_page'] ) );
	$all = file_get_contents( GUARDNGIN_DIR . 'uninstall.php' );
	same( 'uninstall: the page before the options', true, strpos( $all, 'GuardNgin_Maintenance::leave()' ) < strpos( $all, "\nif ( is_multisite() )" ) && false !== strpos( $all, "'guardngin_update_page'" ) && false !== strpos( $all, "'guardngin_contact'" ) );
	mnt_site();
} );
