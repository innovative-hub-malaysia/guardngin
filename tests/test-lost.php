<?php
/**
 * Tests: a missing image for which one that fits is here, and a sent form that ended with an error. lane lost.
 *
 * @package GuardNgin
 */

/** A real start of a PNG file. */
function lost_png( $width, $height, $more = '' ) {
	$head = 'IHDR' . pack( 'NN', $width, $height ) . "\x08\x02\x00\x00\x00";
	return "\x89PNG\r\n\x1a\n" . pack( 'N', 13 ) . $head . pack( 'N', crc32( $head ) ) . $more;
}

/** An uploads folder with these files: name => text. The website gives out what is there. */
function lost_site( $files ) {
	$dir = sys_get_temp_dir() . '/lost-' . bin2hex( random_bytes( 4 ) );
	mkdir( "$dir/2026/12", 0755, true );
	foreach ( $files as $name => $text ) {
		file_put_contents( "$dir/2026/12/$name", $text );
	}
	$GLOBALS['uploads'] = $dir;
	$GLOBALS['server']  = static function ( $url ) use ( $dir ) {
		$file = $dir . substr( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), strlen( '/wp-content/uploads' ) );
		return is_file( $file ) ? array( 'code' => 200, 'headers' => array( 'content-type' => 'image/png' ), 'body' => 'x' ) : array( 'code' => 404, 'headers' => array( 'content-type' => 'text/html' ), 'body' => '' );
	};
	return "$dir/2026/12/";
}

/** The points for these missing files, and keep them as the result of the check. */
function lost_points( $names ) {
	$t    = 'GuardNgin_Tools';
	$lost = array();
	foreach ( $names as $name ) {
		$lost[ "2026/12/$name" ] = 'the page "About"';
	}
	$job        = new GuardNgin_Job();
	$item       = GuardNgin_Found_Image::mark( $t::item( 'content-pictures', 'ask', 'Pages that show a missing file: ' . count( $names ), implode( ', ', $names ) ), $lost, count( $names ) );
	$job->items = array( array_merge( $item, array( 'step' => 'in_pages' ) ) );
	$items      = GuardNgin_Found_Image::images( $job );
	update_option( GuardNgin_Runner::RESULTS, array( 'content' => array( 'time' => time(), 'seconds' => 1, 'items' => array_merge( $job->items, $items ) ) ) );
	return array_merge( array( $item ), $items );
}

group( 'lost: what fits', static function () {
	$one  = lost_png( 1024, 612 );
	$dir  = lost_site( array(
		'team-1024x612.png'   => $one,
		'two-300x200.png'     => lost_png( 300, 200 ),
		'two-2-300x200.png'   => lost_png( 300, 200 ),
		'liar-300x200.png'    => lost_png( 301, 200 ),
		'text-300x200.png'    => '<html>',
		'jpeg-300x200.jpg'    => lost_png( 300, 200 ),
		'only-3-300x200.png'  => lost_png( 300, 200 ),
		'there-300x200.png'   => lost_png( 300, 200 ),
		'there-1-300x200.png' => lost_png( 300, 200 ),
		'year-300x200.png'    => lost_png( 300, 200 ),
	) );
	$fits = static function ( $name ) {
		return array_map( 'basename', GuardNgin_Found_Image::fits( "2026/12/$name" ) );
	};
	same( 'fits: the name without the number, the same size', array( 'team-1024x612.png' ), $fits( 'team-1-1024x612.png' ) );
	same( 'fits: another size', array(), $fits( 'team-1-300x200.png' ) );
	same( 'fits: two of them, so a person has to choose', array( 'two-300x200.png', 'two-2-300x200.png' ), $fits( 'two-1-300x200.png' ) );
	same( 'fits: the name says another size than the image has', array(), $fits( 'liar-1-300x200.png' ) );
	same( 'fits: not an image', array(), $fits( 'text-1-300x200.png' ) );
	same( 'fits: another kind than its name', array(), $fits( 'jpeg-1-300x200.jpg' ) );
	same( 'fits: another number is another image', array(), $fits( 'only-1-300x200.png' ) );
	same( 'fits: it is not missing', array(), $fits( 'there-1-300x200.png' ) );
	same( 'fits: a year is not a number of WordPress', array(), $fits( 'year-2023-300x200.png' ) );
	same( 'fits: without a size nobody can compare', array(), $fits( 'team-1.png' ) );
	mkdir( dirname( $dir, 3 ) . '/' . basename( dirname( $dir, 2 ) ) . '-out' );
	$out = basename( dirname( $dir, 2 ) ) . '-out';
	file_put_contents( dirname( $dir, 3 ) . "/$out/a-300x200.png", lost_png( 300, 200 ) );
	symlink( dirname( $dir, 3 ) . "/$out", "{$dir}link" );
	same( 'fits: never outside the uploads folder', array( array(), array() ), array( GuardNgin_Found_Image::fits( "../$out/a-1-300x200.png" ), GuardNgin_Found_Image::fits( '2026/12/link/a-1-300x200.png' ) ) );
	same( 'files: only from the uploads folder, without the part behind the question mark', array( '2026/12/a b-1-3x2.png' => 'x' ), GuardNgin_Found_Image::files( array( '/wp-content/uploads/2026/12/a%20b-1-3x2.png?w=1' => 'x', '/team-1-3x2.png' => 'y' ) ) );
} );

group( 'lost: the points', static function () {
	lost_site( array( 'a-300x200.png' => lost_png( 300, 200 ), 'b-300x200.png' => lost_png( 300, 200 ), 'two-300x200.png' => lost_png( 300, 200 ), 'two-2-300x200.png' => lost_png( 300, 200 ) ) );
	$see = static function ( $points ) {
		return array_map( static function ( $i ) {
			return array( $i['id'], $i['status'], $i['fix'] );
		}, $points );
	};
	$a = 'content-image-' . substr( md5( '2026/12/a-1-300x200.png' ), 0, 8 );
	$b = 'content-image-' . substr( md5( '2026/12/b-1-300x200.png' ), 0, 8 );
	$p = lost_points( array( 'a-1-300x200.png' ) );
	same( 'points: one to click, and the point about the page only tells it', array( array( 'content-pictures', 'info', '' ), array( $a, 'ask', 'image-use' ) ), $see( $p ) );
	same( 'points: a person in wp-admin does it', 'you', GuardNgin_Tools::who( $p[1] ) );
	$html = GuardNgin_Found_Image::show( $p[1] );
	same( 'points: both addresses and the image', array( 1, 2, 1 ), array( substr_count( $html, '/uploads/2026/12/a-1-300x200.png' ), substr_count( $html, '/uploads/2026/12/a-300x200.png' ), substr_count( $html, '<img ' ) ) );
	same( 'points: others have nothing to show', '', GuardNgin_Found_Image::show( $p[0] ) );
	same( 'points: one is still without an image', array( array( 'content-pictures', 'ask', '' ), array( $a, 'ask', 'image-use' ) ), $see( lost_points( array( 'a-1-300x200.png', 'gone-1-300x200.png' ) ) ) );
	$p = lost_points( array( 'a-1-300x200.png', 'b-1-300x200.png' ) );
	same( 'points: one after the other', array( $a, 2, 1 ), array( $p[1]['id'], count( $p ), substr_count( $p[1]['detail'], '1 more' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array( $a ) ) );
	same( 'points: one is ignored, so the next one comes', array( 'content-pictures', $a, $b ), array_column( lost_points( array( 'a-1-300x200.png', 'b-1-300x200.png' ) ), 'id' ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	same( 'points: more than one fits, so only the names', array( array( 'content-pictures', 'ask', '' ), array( 'content-images-many', 'info', '' ) ), $see( lost_points( array( 'two-1-300x200.png' ) ) ) );
	same( 'points: nothing fits, nothing is said', array( array( 'content-pictures', 'ask', '' ) ), $see( lost_points( array( 'gone-1-300x200.png' ) ) ) );
	// Another step alone: what the others have found is in the results.
	lost_points( array( 'a-1-300x200.png' ) );
	same( 'points: this step alone', array( $a ), array_column( GuardNgin_Found_Image::images( new GuardNgin_Job() ), 'id' ) );
} );

group( 'lost: the click and Undo', static function () {
	$F    = 'GuardNgin_Fixes';
	$text = lost_png( 300, 200, 'image' );
	$dir  = lost_site( array( 'a-300x200.png' => $text, 'b-300x200.png' => lost_png( 300, 200 ) ) );
	$to   = $dir . 'a-1-300x200.png';
	$all  = static function () use ( $dir ) {
		return array_values( array_diff( scandir( $dir ), array( '.', '..' ) ) );
	};
	$was  = $all();
	lost_points( array( 'a-1-300x200.png', 'b-1-300x200.png' ) );
	GuardNgin_Found_Image::$seen = 'other';
	same( 'click: another image than the one beside the button', array( false, $was ), array( $F::apply( 'image-use' )['ok'], $all() ) );
	GuardNgin_Found_Image::$seen = '';
	same( 'click: a button that does not say which one', array( false, $was ), array( $F::apply( 'image-use' )['ok'], $all() ) );
	GuardNgin_Found_Image::$seen = substr( md5( '2026/12/a-1-300x200.png' ), 0, 8 );
	$r = $F::apply( 'image-use' );
	same( 'click: the copy is there, and nothing else', array( true, $text, 3 ), array( $r['ok'], (string) @file_get_contents( $to ), count( $all() ) ) );
	$log = $F::log();
	$key = end( $log )['key'];
	same( 'undo: only the copy goes', array( true, $was ), array( $F::undo( $key )['ok'], $all() ) );
	same( 'undo: once', false, $F::undo( $key )['ok'] );

	$again = static function () use ( $F ) {
		lost_points( array( 'a-1-300x200.png' ) );
		$r   = $F::apply( 'image-use' );
		$log = $F::log();
		return array( $r['ok'], end( $log )['key'] );
	};
	list( $ok, $key ) = $again();
	file_put_contents( $to, 'changed' );
	same( 'undo: somebody changed it, so it stays', array( true, false, 'changed' ), array( $ok, $F::undo( $key )['ok'], file_get_contents( $to ) ) );
	unlink( $to );
	list( $ok, $key ) = $again();
	unlink( $dir . 'a-300x200.png' );
	same( 'undo: the copy is the only one, so it stays', array( true, false, $text ), array( $ok, $F::undo( $key )['ok'], file_get_contents( $to ) ) );
	rename( $to, $dir . 'a-300x200.png' );

	lost_points( array( 'a-1-300x200.png' ) );
	file_put_contents( $dir . 'a-2-300x200.png', $text );
	same( 'click: a second one fits since the check', array( false, false ), array( $F::apply( 'image-use' )['ok'], is_file( $to ) ) );
	unlink( $dir . 'a-2-300x200.png' );

	$open = $GLOBALS['server'];
	foreach ( array( 'an error' => 500, 'no image' => 404 ) as $name => $code ) {
		lost_points( array( 'a-1-300x200.png' ) );
		$n                 = 0;
		$GLOBALS['server'] = static function () use ( &$n, $code ) {
			return array( 'code' => $n++ ? $code : 404, 'headers' => array(), 'body' => '' );
		};
		same( "test: $name for visitors, so the copy goes again", array( false, $was ), array( $F::apply( 'image-use' )['ok'], $all() ) );
	}
	lost_points( array( 'a-1-300x200.png' ) );
	$GLOBALS['server'] = static function ( $url ) use ( $open ) {
		return strpos( $url, '?' ) ? $open( $url ) : array( 'code' => 404, 'headers' => array(), 'body' => '' );
	};
	$r = $F::apply( 'image-use' );
	same( 'test: a cache still has the old answer', array( true, 1 ), array( $r['ok'], substr_count( $r['message'], 'for some time' ) ) );
	$GLOBALS['server'] = $open;
} );

group( 'lost: PHP was killed', static function () {
	$F    = 'GuardNgin_Fixes';
	$text = lost_png( 300, 200, 'image' );
	$dir  = lost_site( array( 'a-300x200.png' => $text ) );
	$to   = $dir . 'a-1-300x200.png';
	$temp = $dir . GuardNgin_Found_Image::TEMP . substr( md5( '2026/12/a-1-300x200.png' ), 0, 12 );
	$new  = array( 'file' => '2026/12/a-1-300x200.png', 'from' => '2026/12/a-300x200.png', 'sum' => hash( 'sha256', $text ) );
	$end  = static function ( $back = false ) use ( $F, $new ) {
		// As the timer finds it: the line is open.
		update_option( $F::LOG, array( array( 'key' => 'k', 'time' => time(), 'fix' => 'image-use', 'by' => 'a', 'ok' => false, 'message' => '', 'old' => array(), 'new' => $new, 'undone' => 0, 'open' => $back ? $F::TRIES : 0 ) ) );
		$F::finish_open();
		return $F::log()[0];
	};
	file_put_contents( $temp, substr( $text, 0, 9 ) );
	$l = $end();
	same( 'killed: half of the copy was written', array( false, false, false, false ), array( $l['ok'], isset( $l['open'] ), is_file( $temp ), is_file( $to ) ) );
	file_put_contents( $to, $text );
	file_put_contents( $temp, $text );
	$l = $end();
	same( 'killed: before the test, and it works', array( true, false, true ), array( $l['ok'], is_file( $temp ), is_file( $to ) ) );
	same( 'killed: and Undo', array( true, false ), array( $F::undo( 'k' )['ok'], is_file( $to ) ) );
	file_put_contents( $to, $text );
	$l = $end( true );
	same( 'killed: every time, so it goes back', array( false, false ), array( $l['ok'], is_file( $to ) ) );
	file_put_contents( $to, 'of somebody else' );
	$l = $end( true );
	same( 'killed: the file of somebody else stays', array( false, 'of somebody else' ), array( $l['ok'], file_get_contents( $to ) ) );
} );

group( 'lost: the steps that find a missing image say it', static function () {
	$dir = lost_site( array( 'a-300x200.png' => lost_png( 300, 200 ) ) );
	$db  = isset( $GLOBALS['wpdb'] ) ? $GLOBALS['wpdb'] : null;
	$GLOBALS['wpdb'] = new class() {
		public $posts = 'p';
		public $postmeta = 'm';
		public $last_error = '';
		public function prepare( $sql ) {
			return $sql;
		}
		public function esc_like( $text ) {
			return $text;
		}
		public function get_results() {
			return array( (object) array( 'ID' => 7, 'post_title' => 'About', 'post_type' => 'page', 'post_content' => '<img src="https://www.example.com/wp-content/uploads/2026/12/a-1-300x200.png">' ) );
		}
	};
	$job = new GuardNgin_Job();
	$i   = GuardNgin_Check_Content::in_pages( $job );
	$GLOBALS['wpdb'] = $db;
	same( 'steps: a page that names it', array( 'info', array( '2026/12/a-1-300x200.png' => 'the page "About"' ) ), array( $i[0]['status'], isset( $i[0]['lost'] ) ? $i[0]['lost'] : null ) );
	$at        = 'https://www.example.com/about/';
	$job       = new GuardNgin_Job();
	$job->data = array( 'pages' => array( $at ), 'n' => 1, 'answers' => 1, 'links' => array(), 'l' => 0, 'seconds' => 0, 'gone' => array( '2026/12/a-1-300x200.png' => $at ), 'bad' => array(), 'slow' => array(), 'from' => array(), 'plain' => array() );
	$i         = array_column( (array) GuardNgin_Check_Content::links( $job ), null, 'id' );
	same( 'steps: a page that shows it to visitors, so it does not ask twice', array( 'info', array( '2026/12/a-1-300x200.png' => 'the page ' . $at ) ), isset( $i['content-shown']['lost'] ) ? array( $i['content-shown']['status'], $i['content-shown']['lost'] ) : $i );
	same( 'steps: the new ones are in the list', array( true, true ), array( in_array( 'images', GuardNgin_Runner::steps( 'content' ), true ), in_array( 'sent_forms', GuardNgin_Runner::steps( 'errors' ), true ) ) );
} );

group( 'lost: a sent form that ended with an error', static function () {
	$S  = 'GuardNgin_Sent_Form';
	$is = static function ( $post, $method = 'POST' ) use ( $S ) {
		$_POST                     = $post;
		$_SERVER['REQUEST_METHOD'] = $method;
		return (bool) $S::is_form();
	};
	same( 'form: Divi, Contact Form 7, Elementor', array( true, true, true ), array( $is( array( 'et_pb_contactform_submit_0' => 'x' ) ), $is( array( '_wpcf7' => '5' ) ), $is( array( 'action' => 'elementor_pro_forms_send_form' ) ) ) );
	same( 'form: a login, the timer of a browser, a list, an address', array( false, false, false, false ), array( $is( array( 'log' => 'a', 'pwd' => 'b' ) ), $is( array( 'action' => 'heartbeat' ) ), $is( array( 'action' => array( 'wpforms_submit' ) ) ), $is( array( '_wpcf7' => '5' ), 'GET' ) ) );
	same( 'lost: which answers', array( true, true, true, false, false, false ), array( $S::is_lost( 500, true ), $S::is_lost( 502, false ), $S::is_lost( 503, true ), $S::is_lost( 503, false ), $S::is_lost( 200, true ), $S::is_lost( 403, false ) ) );

	$see = static function ( $list ) use ( $S ) {
		update_option( $S::OPTION, $list );
		$i = $S::sent_forms();
		return $i ? array( $i[0]['status'], $i[0]['title'] ) : array();
	};
	$now = time();
	$no  = 'Sent forms ended with an error, and no copy was saved: ';
	same( 'point: none', array(), $see( array() ) );
	same( 'point: not saved, so it stays a thing to do', array( 'ask', $no . 2 ), $see( array( array( $now - 9 * DAY_IN_SECONDS, 0 ), array( $now - 3 * DAY_IN_SECONDS, 0 ), array( $now - 60, 1 ) ) ) );
	same( 'point: not saved, and long ago', array(), $see( array( array( $now - 31 * DAY_IN_SECONDS, 0 ) ) ) );
	same( 'point: saved, and it still happens', array( 'ask', 'Sent forms end with an error, and the enquiries were saved: 1' ), $see( array( array( $now - HOUR_IN_SECONDS, 1 ) ) ) );
	same( 'point: saved, and over', array( 'info', 'Sent forms ended with an error, and that is over: 1' ), $see( array( array( $now - 2 * DAY_IN_SECONDS, 1 ) ) ) );
	same( 'point: saved, and over for a week', array(), $see( array( array( $now - 8 * DAY_IN_SECONDS, 1 ) ) ) );
	same( 'point: a person here hears of it', 'you', GuardNgin_Tools::who( GuardNgin_Tools::item( 'errors-sent-forms', 'ask', '' ) ) );

	update_option( $S::OPTION, array( array( $now - 31 * DAY_IN_SECONDS, 0 ) ) );
	$_POST = array( '_wpcf7' => '5', 'your-name' => 'Somebody', 'your-email' => 'somebody@example.com' );
	$S::add( false );
	$S::add( true );
	same( 'kept: only the time and if it was saved', array( array( $now, 0 ), array( $now, 1 ) ), array_map( static function ( $one ) use ( $now ) {
		return array( abs( $one[0] - $now ) < 5 ? $now : $one[0], $one[1] );
	}, get_option( $S::OPTION ) ) );
} );
