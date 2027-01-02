<?php
/**
 * What a visitor cannot open is never opened, and a point that GuardNgin does by itself does not promise that for ever.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'calm' ) as $gn_file ) {
	require_once $gn_file;
}

group( 'library: saved parts of a page builder are no pages', static function () {
	$t = 'GuardNgin_Tools';
	// Divi and Elementor say that visitors can open them.
	$GLOBALS['types'] = array( 'post' => true, 'page' => true, 'attachment' => true, 'product' => true, 'slide' => false, 'et_pb_layout' => true, 'elementor_library' => true );
	same( 'library: the kinds of pages to open', array( 'post', 'page', 'product' ), $t::seen_types() );
	same( 'library: also those that are meant to be found', "'post','page','product'", $t::sql_types( true ) );
	same( 'library: its texts are read all the same', array( 'post', 'page', 'product', 'et_pb_layout', 'elementor_library' ), $t::seen_types( false, true ) );
	same( 'library: one kind', array( true, false, false, false ), array( $t::is_seen( 'page' ), $t::is_seen( 'et_pb_layout' ), $t::is_seen( 'elementor_library' ), $t::is_seen( 'slide' ) ) );

	// The false point of a website: a part with a gallery that no page shows.
	$GLOBALS['template'] = 'Divi';
	calm_rocket( array( 'defer_all_js' => 1 ) );
	calm_db( array( "post_type = 'et_pb_layout'" => array( '85' ), 'SELECT DISTINCT p.ID' => static function ( $sql ) {
		$in = preg_match( '~p\.post_type IN \(([^)]*)\)~', $sql, $m ) ? $m[1] : '';
		return false !== strpos( $in, 'et_pb_layout' ) ? array( '85' ) : ( false !== strpos( $sql, 'global\_module="85"' ) ? array() : array( '999' ) );
	}, "'et_header_layout'" => '0' ), static function () {
		same( 'library: a gallery that no page shows is no point', 'ok', GuardNgin_Rocket_Look::gallery()[0]['status'] );
	} );

	// A new name of such a part makes no redirect, and no old address leads to it.
	$public = new ReflectionMethod( 'GuardNgin_Redirect_Slugs', 'is_public' );
	PHP_VERSION_ID < 80100 && $public->setAccessible( true );
	$GLOBALS['options']['permalink_structure'] = '/%postname%/';
	$is = static function ( $type ) use ( $public ) {
		return (bool) $public->invoke( null, (object) array( 'post_status' => 'publish', 'post_password' => '', 'post_type' => $type ) );
	};
	same( 'library: no redirect for it', array( true, false ), array( $is( 'page' ), $is( 'et_pb_layout' ) ) );
	$rows = static function ( $type ) {
		return calm_db( array( 'WHERE post_name = %s' => array( (object) array( 'ID' => 85, 'post_type' => $type ) ), 'wp_terms' => array() ), static function () {
			return GuardNgin_Redirect_Care::named( 'opt-section' );
		} );
	};
	same( 'library: nobody is sent to it', array( 1, 0 ), array( count( $rows( 'page' ) ), count( $rows( 'et_pb_layout' ) ) ) );

	// A form in a part that page 91 shows: the page is opened, not the part.
	$page = new ReflectionMethod( 'GuardNgin_Check_Forms', 'cf7_pages' );
	PHP_VERSION_ID < 80100 && $page->setAccessible( true );
	$was  = WPCF7_ContactForm::$all;
	$form = new class() {
		public function id() {
			return 77;
		}
	};
	WPCF7_ContactForm::$all = array( 77 => $form );
	$of = static function ( $shown ) use ( $page ) {
		delete_option( GuardNgin_Places::PARTS );
		return calm_db( $shown + array( '[contact-form-7 %' => array( (object) array( 'ID' => 85, 'post_type' => 'et_pb_layout', 'post_content' => '[contact-form-7 id="77"]' ) ) ), static function () use ( $page ) {
			return $page->invoke( null );
		} );
	};
	$by = static function ( $type, $text, $id = 91 ) {
		return array( "SELECT ID FROM wp_posts WHERE post_status = 'publish' AND post_type IN (" => array( '85', '86' ), 'ID <= %d' => array( (object) array( 'ID' => $id, 'post_type' => $type, 'post_content' => $text ) ) );
	};
	same( 'library: a form in it has the page that shows it, or none', array( array( 77 => 91 ), array() ), array( $of( $by( 'page', '[et_pb_row global_module="85"]' ) ), $of( $by( 'page', '[et_pb_row global_module="86"]' ) ) ) );
	foreach ( array( '[showmodule id="85"]', "[showmodule id='85' x]", '[showmodule id=85]', '{"text":"[showmodule id=\\"85\\"]"}', '[showmodule id=&quot;85&quot;]', '[showmodule id=&#8221;85&#8243;]' ) as $text ) {
		same( "library: a shortcode with its number, $text", array( array( 77 => -85 ), 91, 0 ), array( $of( $by( 'page', $text ) ), GuardNgin_Places::first( 85 ), GuardNgin_Places::used( 85 ) ) );
	}
	same( 'library: another number', array(), $of( $by( 'page', '[showmodule id="850"][x id="5"] data-id="85" id="85-a"' ) ) );
	same( 'library: the database did not answer, so nobody knows', array( 77 => -85 ), $of( array( 'ID <= %d' => null ) + $by( 'page', '' ) ) );
	$GLOBALS['options']['sidebars_widgets'] = array( 'wp_inactive_widgets' => array( 'text-3' ), 'footer-1' => array( 'text-2' ), 'array_version' => 3 );
	$GLOBALS['options']['widget_text']      = array( 2 => array( 'text' => '[showmodule id="85"]' ), 3 => array( 'text' => '[showmodule id="86"]' ) );
	same( 'library: a widget shows it', array( array( 77 => -85 ), null ), array( $of( $by( 'page', '' ) ), GuardNgin_Places::used( 86 ) ) );
	$GLOBALS['options']['widget_text'][2]['text'] = '[contact-form-7 id="77"]';
	$GLOBALS['options']['widget_text'][3]['text'] = '[contact-form-7 id="78"]';
	same( 'library: a form in a widget is on some page', array( 77 => -1 ), $of( array( '[contact-form-7 %' => array() ) + $by( 'page', '' ) ) );
	unset( $GLOBALS['options']['sidebars_widgets'], $GLOBALS['options']['widget_text'] );
	// WordPress keeps the changed footer of a theme that is not on any more.
	$GLOBALS['block_theme']                = true;
	$GLOBALS['types']['wp_template_part'] = false;
	foreach ( array( 'the theme that is on' => array( get_stylesheet(), -85, 0 ), 'another theme' => array( 'old-theme', null, null ) ) as $what => $one ) {
		$GLOBALS['terms_of'] = array( 70 => array( $one[0] ) );
		$is                  = $of( $by( 'wp_template_part', '[et_pb_row global_module="85"]', 70 ) );
		same( "library: a footer of $what", array( $one[1], $one[2] ), array( isset( $is[77] ) ? $is[77] : null, GuardNgin_Places::used( 85 ) ) );
		$is = $of( array( '[contact-form-7 %' => array( (object) array( 'ID' => 70, 'post_type' => 'wp_template_part', 'post_content' => '[contact-form-7 id="77"]' ) ) ) + $by( 'page', '' ) );
		same( "library: a form in a footer of $what", null === $one[1] ? array() : array( 77 => -70 ), $is );
	}
	unset( $GLOBALS['block_theme'], $GLOBALS['types']['wp_template_part'], $GLOBALS['terms_of'] );
	// The part stands in a footer of Divi, and no page names that.
	$foot = $by( 'et_footer_layout', '[et_pb_row global_module="85"]', 60 );
	$GLOBALS['types']['et_footer_layout'] = false;
	$GLOBALS['types']['elementor-hf']     = true;
	same( 'library: in a footer of Divi it is shown by conditions', array( 77 => -85 ), $of( $foot ) );
	$texts = static function ( $rows ) use ( $page ) {
		return calm_db( array( '[contact-form-7 %' => array_map( static function ( $r ) {
			return (object) array( 'ID' => $r[0], 'post_type' => $r[1], 'post_content' => '[contact-form-7 id="77"]' );
		}, $rows ) ), static function () use ( $page ) {
			return $page->invoke( null );
		} );
	};
	same( 'library: a footer of another page builder is not dropped', array( 77 => -60 ), $texts( array( array( 60, 'elementor-hf' ) ) ) );
	same( 'library: nor one of Divi itself', array( 77 => -61 ), $texts( array( array( 61, 'et_footer_layout' ) ) ) );
	same( 'library: a page that has the form itself is better', array( 77 => 92 ), $texts( array( array( 60, 'elementor-hf' ), array( 92, 'post' ) ) ) );
	same( 'library: the parts of Divi are read', array( true, false ), array( in_array( 'et_footer_layout', $t::seen_types( false, true ), true ), in_array( 'et_footer_layout', $t::seen_types(), true ) ) );
	WPCF7_ContactForm::$all = $was;

	// Form Vault: there is a form, and only its page is opened.
	$vault = static function ( $shown ) {
		delete_option( GuardNgin_Places::PARTS );
		return calm_db( $shown + array( 'post_password' => static function ( $sql ) {
			return false !== strpos( $sql, 'et_pb_layout' ) ? '85' : null;
		} ), static function () {
			$f = GuardNgin_Vault_Work::forms();
			return array( $f['divi'], $f['pages'] );
		} );
	};
	same( 'library: Form Vault', array( array( true, array( 91 ) ), array( true, array() ) ), array( $vault( $by( 'page', '[et_pb_row global_module="85"]' ) ), $vault( $by( 'page', '' ) ) ) );
	unset( $GLOBALS['types'], $GLOBALS['options']['permalink_structure'] );
} );

group( 'places: a part that is shown by conditions', static function () {
	$L    = 'GuardNgin_Places';
	$old  = isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null;
	$opts = $GLOBALS['options'];
	$GLOBALS['types'] = array( 'post' => true, 'page' => true, 'attachment' => true, 'project' => true, 'elementor-hf' => true );
	$open = array();
	$web  = array();
	$GLOBALS['server'] = static function ( $url ) use ( &$open, &$web ) {
		$open[] = $url;
		$web   += array( $url => '<p>Nothing</p>' );
		return is_int( $web[ $url ] ) ? array( 'code' => $web[ $url ], 'headers' => array(), 'body' => '' ) : array( 'code' => 200, 'headers' => array(), 'body' => $web[ $url ] );
	};
	$db = array( "post_type = '" => array(), 'post_type = %s' => static function ( $sql ) {
		return false !== strpos( $sql, '/*page|' ) ? array( '31', '32', '33' ) : ( false !== strpos( $sql, '/*project|' ) ? array( '41' ) : array( '51' ) );
	} );
	$home = home_url( '/' );
	$at   = static function ( $id ) {
		return get_permalink( $id );
	};
	$find = static function ( $key = 'k', $first = 0, $keep = false ) use ( $L, $db, &$open ) {
		$open     = array();
		$L::$html = $keep ? $L::$html : array();
		return calm_db( $db, static function () use ( $L, $key, $first ) {
			return $L::find( $key, static function ( $html ) {
				return false !== strpos( $html, 'wpcf7-f77-' );
			}, $first );
		} );
	};
	$web[ $home ] = 'x wpcf7-f77-o1 x';
	same( 'places: the home page comes first', array( 0, array( $home ), 0 ), array( $find(), $open, $L::known( 'k' ) ) );
	$web = array( $at( 41 ) => 'wpcf7-f77-o1' );
	same( 'places: a footer that is only on projects', array( 41, true, 41 ), array( $find(), $open[0] === $home && end( $open ) === $at( 41 ), $L::known( 'k' ) ) );
	same( 'places: the next time it begins there', array( 41, array( $at( 41 ) ) ), array( $find(), $open ) );
	$web = array( $at( 51 ) => 'wpcf7-f77-o1' );
	same( 'places: it has moved', array( 51, true ), array( $find(), $open[0] === $at( 41 ) ) );
	$web = array();
	same( 'places: on no page that was opened', array( null, 6 ), array( $find(), count( $open ) ) );
	same( 'places: that answer stays for a while', array( null, array() ), array( $find(), $open ) );
	$GLOBALS['options'][ $L::OPTION ]['k']['time'] -= 21 * HOUR_IN_SECONDS;
	$web = array( $at( 32 ) => 500 );
	$find();
	same( 'places: a page without an answer proves nothing, so it looks again', array( null, 6 ), array( $find(), count( $open ) ) );
	$web = array( $at( 77 ) => 'wpcf7-f77-o1' );
	same( 'places: a page that names it comes first', array( 77, array( $at( 77 ) ) ), array( $find( 'n', 77 ), $open ) );
	// One page in each request, and in the end all of them.
	$web = array( $at( 51 ) => 'wpcf7-f77-o1' );
	$n   = 0;
	do {
		GuardNgin_Job::clock( 0 );
		$r = $find( 'slow' );
		$n = false === $r ? $n + count( $open ) : $n;
	} while ( false === $r && $n < 20 );
	GuardNgin_Job::clock( null );
	same( 'places: it goes on in the next request', array( 51, true ), array( $r, $n > 2 && $n < 7 ) );
	// Many things at once: 10 pages for all of them together, and not for each.
	$all = static function ( $n, $tired = false ) use ( $L, $db, &$open, &$look ) {
		$open   = array();
		$things = array();
		for ( $i = 1; $i <= $n; $i++ ) {
			$things[ "many-$i" ] = array( static function ( $html ) use ( $i ) {
				return false !== strpos( $html, "[thing $i]" );
			}, 0 );
		}
		$L::$html = array();
		return calm_db( $db, static function () use ( $L, $things, &$look, $tired ) {
			return $L::search( $things, $look, $tired );
		} );
	};
	$web  = array( $home => '[thing 1]', $at( 41 ) => '[thing 2][thing 3]' );
	$look = array();
	same( 'places: 12 things, every page only once', array( true, 6, 6, array( 'many-1' => 0, 'many-2' => 41, 'many-3' => 41 ), false ), array( $all( 12 ), count( $open ), count( array_unique( $open ) ), $look['seen'], $look['limit'] ) );
	$look = array();
	same( 'places: a moment later nothing is opened', array( true, array(), 41 ), array( $all( 12 ), $open, $look['seen']['many-3'] ) );
	// The time for the whole search is over after each page: the next round opens the next one.
	delete_option( $L::OPTION );
	$L::$work = 0;
	$seen     = array();
	for ( $i = 0; $i < 6; $i++ ) {
		$look = array();
		$all( 3 );
		$seen[] = array( count( $open ), $look['limit'] );
		if ( 1 === $i ) {
			same( 'places: what was found stays, the others are not known', array( 'many-1' => 0 ), $look['seen'] );
		}
		foreach ( $GLOBALS['options'][ $L::OPTION ] as $key => $row ) {
			$GLOBALS['options'][ $L::OPTION ][ $key ]['time'] -= 0 === $i ? 0 : DAY_IN_SECONDS;
		}
	}
	$L::$work = 60;
	same( 'places: every round goes on where the last one stopped', array( array( 1, true ), 41 ), array( $seen[0], $GLOBALS['options'][ $L::OPTION ]['many-2']['page'] ) );
	$look = array();
	delete_option( $L::OPTION );
	same( 'places: stopped by the server, so no page is opened', array( true, array(), true, array() ), array( $all( 3, true ), $open, $look['limit'], $look['seen'] ) );

	// 5000 posts in pieces: one request after the other, and the place is kept.
	$posts = static function ( $sql ) {
		preg_match( '~/\*(\d+)\|(\d+)~', $sql, $m );
		return $m[1] < 4800 && $m[2] >= 4800 ? array( (object) array( 'ID' => 4800, 'post_type' => 'page', 'post_content' => '[x id="60"]' ) ) : array();
	};
	$big = array( "SELECT ID FROM wp_posts WHERE post_status = 'publish' AND post_type IN (" => array( '60', '61' ), 'ID <= %d' => $posts, 'OFFSET 1999' => static function ( $sql ) {
		preg_match( '~/\*(\d+)~', $sql, $m );
		return $m[1] + 2000 <= 5000 ? (string) ( $m[1] + 2000 ) : null;
	} );
	delete_option( $L::PARTS );
	$n = 0;
	do {
		GuardNgin_Job::clock( 0 );
		$is = calm_db( $big, static function () use ( $L ) {
			return $L::pass();
		} );
		++$n;
	} while ( ! $is && $n < 9 );
	same( 'places: a big website in pieces', array( 3, 4800, null ), array( $n, $L::first( 60 ), $L::used( 61 ) ) );
	GuardNgin_Job::clock( null );
	// A text that PHP could not search: then nobody can say that nothing names the part.
	delete_option( $L::PARTS );
	$ini = array( ini_set( 'pcre.jit', '0' ), ini_set( 'pcre.backtrack_limit', '2' ) );
	calm_db( $big, static function () use ( $L ) {
		return $L::pass();
	} );
	ini_set( 'pcre.jit', $ini[0] );
	ini_set( 'pcre.backtrack_limit', $ini[1] );
	same( 'places: a text that could not be searched', array( false, true ), array( $L::used( 61 ), $GLOBALS['options'][ $L::PARTS ]['full'] ) );
	// The limit of a round: nobody says "on no page", and the next round goes on.
	delete_option( $L::PARTS );
	$round = static function () use ( $L, $big ) {
		return calm_db( $big, static function () use ( $L ) {
			return array( $L::pass( true, 0 ), $L::used( 61 ), $L::first( 60 ) );
		} );
	};
	$week  = static function ( $is ) use ( $L ) {
		$GLOBALS['options'][ $L::PARTS ]['time'] -= WEEK_IN_SECONDS;
		return $is;
	};
	same( 'places: after the limit nobody knows it, and one round in a week comes to the end', array( array( true, false, 0 ), array( true, false, 0 ), array( true, null, 4800 ) ), array( $week( $round() ), $week( $round() ), $round() ) );
	// Stopped by the server in the database: the step goes on with what is known.
	delete_option( $L::PARTS );
	$job        = new GuardNgin_Job();
	$job->tries = 2;
	same( 'places: stopped in the database', array( true, false ), calm_db( array( 'ID <= %d' => static function () {
		throw new Exception( 'the database was asked' );
	} ) + $big, static function () use ( $L, $job ) {
		return array( $L::ready( $job ), $L::used( 61 ) );
	} ) );
	delete_option( $L::PARTS );
	same( 'places: words', array( 'Footer, seen on the home page', 'Footer, its page is not known' ), array( $L::words( 'Footer', 0 ), $L::words( 'Footer', null ) ) );

	// The card: the form is in the footer of another page builder.
	$was  = WPCF7_ContactForm::$all;
	$html = '<form class="wpcf7-form"></form><div id="wpcf7-f77-o1"></div><script src="/dist/hooks.js"></script><script src="/dist/i18n.js"></script><script src="/wp-content/plugins/contact-form-7/includes/js/index.js"></script>';
	$card = new ReflectionMethod( 'GuardNgin_Check_Forms', 'on_page' );
	PHP_VERSION_ID < 80100 && $card->setAccessible( true );
	$form = new class() {
		public function id() {
			return 77;
		}
		public function title() {
			return 'Ask';
		}
	};
	$say = static function ( $page ) use ( $card, $form ) {
		$all = $card->invoke( null, $form, $page );
		$i   = end( $all );
		return array( $i['id'], $i['status'], $i['title'] );
	};
	$web = array( $home => $html );
	same( 'places: a form on the home page', array( 'forms-page-77', 'ok', 'Form "Ask" is on the page, with its script' ), $say( 0 ) );
	same( 'places: a form without a known page', array( 'forms-where-77', 'info', 'Form "Ask": GuardNgin does not know its page' ), $say( null ) );
	WPCF7_ContactForm::$all = $was;
	$GLOBALS['server']  = $old;
	$GLOBALS['options'] = $opts;
	$L::$html           = array();
	unset( $GLOBALS['types'] );
} );

group( 'stays: a promise has an end', static function () {
	$t     = 'GuardNgin_Tools';
	$F     = 'GuardNgin_Fixes';
	$S     = 'GuardNgin_Schedule';
	$kept  = $GLOBALS['options'];
	$item  = $t::item( 'cache-gallery', 'fix', 'Pages with a gallery that can stand still: 1', 'GuardNgin switches this off for these pages only.', 'gallery-defer' );
	$round = static function ( $kind = 'daily' ) {
		// At its end: nothing is left to check, and nothing to fix.
		$GLOBALS['options']['guardngin_round'] = array( 'started' => time(), 'kind' => $kind, 'todo' => array(), 'stage' => 'again', 'again' => array() );
		GuardNgin_Job::clock();
		return GuardNgin_Runner::work();
	};
	$now   = static function ( $id = 'cache', $n = 0 ) {
		$i = GuardNgin_Runner::results()[ $id ]['items'][ $n ];
		return array( $i['status'], $i['who'], ! empty( $i['late'] ) );
	};
	$html  = static function ( $id = 'cache' ) {
		$h = GuardNgin_Admin::card( $id );
		return array( substr_count( $h, 'GuardNgin does this by itself after the next check' ), substr_count( $h, 'rounds it is still not done' ), substr_count( $h, 'data-do="fix"' ) );
	};
	$GLOBALS['options'] = array_diff_key( $kept, array( $F::OFF => 1, $F::LOG => 1, $F::ROUNDS => 1, 'guardngin_results' => 1 ) );
	$GLOBALS['options'][ $S::LAST ] = array( 'daily' => time(), 'weekly' => time() );
	card_checked( 'cache', array( $item ) );
	same( 'stays: before the first round', array( array( 'fix', 'you', false ), array( 1, 0, 0 ) ), array( $now(), $html() ) );
	same( 'stays: the round of a person does not count', array( true, 0 ), array( $round( '' ), count( (array) get_option( $F::ROUNDS, array() ) ) ) );
	$round();
	same( 'stays: after one round', array( array( 'fix', 'you', false ), array( 1, 0, 0 ) ), array( $now(), $html() ) );
	$round();
	same( 'stays: after two rounds another sentence, a button, and our team', array( array( 'fix', 'team', true ), array( 0, 1, 1 ) ), array( $now(), $html() ) );
	$things = GuardNgin_Board::things( GuardNgin_Runner::results(), false );
	same( 'stays: a quiet line, not "GuardNgin is on it"', array( 1, 0, 0 ), array( count( $things['note'] ), count( $things['own'] ), count( $things['wait'] ) ) );
	same( 'stays: its words do not promise it either', array( 1, 0 ), array( substr_count( $things['note'][0]['words']['means'], 'GuardNgin wanted to do this by itself, and it is still not done.' ), substr_count( $things['note'][0]['words']['means'], 'at night' ) ) );
	same( 'stays: no internal word', 0, preg_match( '~\b(we|our|ours|us)\b~i', GuardNgin_Runner::results()['cache']['items'][0]['detail'] ) );
	card_checked( 'cache', array( $t::item( 'cache-gallery', 'ok', 'Fine' ) ) );
	$round();
	card_checked( 'cache', array( $item ) );
	same( 'stays: gone once, it begins again', array( array( 'fix', 'you', false ), array() ), array( $now(), get_option( $F::ROUNDS ) ) );

	// A folder with copies that strangers can open does not get quiet.
	card_checked( 'security', array( $t::item( 'security-copies', 'fix', 'Visitors can open the copies', 'x', 'copies-close' ) ) );
	$round();
	$round();
	same( 'stays: what is open stays a thing to do', array( 'fix', 'you', true ), $now( 'security' ) );
	same( 'stays: every one of them is a fix that runs by itself', array(), array_filter( $F::DOORS, static function ( $id ) use ( $F ) {
		return empty( $F::all()[ $id ]['auto'] );
	} ) );
	card_checked( 'security', array() );
	card_checked( 'cache', array( $item ) );
	delete_option( $F::ROUNDS );

	// It was tried and failed: the reason is there already, the team gets it, and the week after that promises nothing.
	$fail = static function ( $until ) use ( $F ) {
		$GLOBALS['options'][ $F::OFF ] = array( 'gallery-defer' => array( 'why' => 'failed', 'time' => time(), 'message' => 'GuardNgin could not open these pages.', 'until' => $until ) );
	};
	$fail( time() + 1000 );
	$round();
	same( 'stays, failed: once', array( 'ask', 'you', false ), $now() );
	$round();
	same( 'stays, failed: twice', array( 'ask', 'team', true ), $now() );
	same( 'stays, failed: it says why', 1, substr_count( GuardNgin_Runner::results()['cache']['items'][0]['detail'], 'It did not work: GuardNgin could not open these pages.' ) );
	$GLOBALS['options'][ $F::OFF ] = array();
	$GLOBALS['options'][ $F::LOG ] = array( array( 'key' => 'k1', 'time' => time() - 7 * DAY_IN_SECONDS, 'fix' => 'gallery-defer', 'by' => 'automatic', 'ok' => false, 'message' => 'GuardNgin could not open these pages.', 'old' => null, 'new' => null, 'undone' => 0 ) );
	same( 'stays, failed: some days later it still promises nothing', array( array( 'fix', 'team', true ), 1, 0 ), array( $now(), substr_count( GuardNgin_Admin::card( 'cache' ), 'GuardNgin could not open these pages.' ), substr_count( GuardNgin_Admin::card( 'cache' ), 'It tries again in the next round' ) ) );
	$GLOBALS['options'][ $F::LOG ] = array();

	// What a person took back, and what only a person does now, is no work of a round.
	foreach ( array( 'undone' => 0, 'failed' => 0 ) as $why => $until ) {
		delete_option( $F::ROUNDS );
		$GLOBALS['options'][ $F::OFF ] = array( 'gallery-defer' => array( 'why' => $why, 'time' => time(), 'message' => 'x', 'until' => $until ) );
		$round();
		$round();
		same( "stays: $why for good is not counted", array( array( 'ask', 'you', false ), 0 ), array( $now(), count( (array) get_option( $F::ROUNDS, array() ) ) ) );
	}
	$GLOBALS['options'][ $F::OFF ] = array();

	// Right after an update a round can come at noon, and a change that people notice waits for the night.
	$careful = '';
	foreach ( $F::all() as $id => $fix ) {
		$careful = ! $careful && $fix['auto'] && $F::question( $id ) ? $id : $careful;
	}
	card_checked( 'cache', array( $t::item( 'x-careful', 'fix', 'Careful', '', $careful ) ) );
	$GLOBALS['options']['timezone_string'] = 'x';
	$GLOBALS['zone'] = 'UTC';
	foreach ( array( 'UTC', 'Etc/GMT+12' ) as $zone ) {
		$GLOBALS['zone'] = $S::is_night() ? $zone : $GLOBALS['zone'];
	}
	$GLOBALS['options'][ $S::LAST ]['again'] = 1;
	$round();
	$round();
	same( 'stays: a round at noon after an update says nothing about a careful one', array( false, array() ), array( $S::is_night(), (array) get_option( $F::ROUNDS, array() ) ) );
	unset( $GLOBALS['options'][ $S::LAST ]['again'] );
	$round();
	same( 'stays: a usual round does', array( 'x-careful' => 1 ), get_option( $F::ROUNDS ) );
	$GLOBALS['options'] = $kept;
	unset( $GLOBALS['zone'] );
} );

group( 'command line: a time that somebody writes', static function () {
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-cli.php';
	function_exists( 'WP_CLI\\Utils\\format_items' ) || eval( 'namespace WP_CLI\\Utils; function format_items( $as, $rows, $names ) { $GLOBALS["rows"] = $rows; }' );
	$F   = 'GuardNgin_Fixes';
	$log = static function ( $since, $events = false ) {
		$GLOBALS['rows'] = array();
		WP_CLI::$out     = '';
		try {
			( new GuardNgin_CLI() )->log( array(), array( 'since' => $since ) + ( $events ? array( 'events' => true ) : array() ) );
		} catch ( Exception $e ) {
			return 0 === strpos( $e->getMessage(), 'GuardNgin does not understand the time in --since.' ) ? 'error' : $e->getMessage();
		}
		return $events ? 'fine' : implode( ' ', array_column( $GLOBALS['rows'], 'key' ) );
	};
	$kept = $GLOBALS['options'];
	$zone = isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : null;

	$GLOBALS['zone'] = 'Asia/Kuala_Lumpur'; // A date is a day of the website, not one in London.
	$at              = static function ( $time ) {
		return ( new DateTimeImmutable( $time, wp_timezone() ) )->getTimestamp();
	};
	$GLOBALS['options'][ $F::LOG ] = array();
	foreach ( array( 'a' => '2026-12-30 12:00', 'b' => '2026-12-31 00:00', 'c' => '2026-12-31 18:30' ) as $key => $time ) {
		$GLOBALS['options'][ $F::LOG ][] = array( 'key' => $key, 'time' => $at( $time ), 'fix' => 'hsts', 'by' => 'anna', 'ok' => true, 'message' => 'x', 'old' => null, 'new' => null, 'undone' => 0 );
	}
	foreach ( array(
		'2026-12-31'                          => 'c b',
		'2026-12-31 18:00'                    => 'c',
		'2026-12-31T18:30:00'                 => 'c',
		'2026-12-31 18:31'                    => '',
		(string) $at( '2026-12-31 00:00' )    => 'c b',
		gmdate( 'Y-m-d\TH:i:s\Z', $at( '2026-12-31 18:30' ) ) => 'c',
		'0'                                   => 'c b a',
		'yesterday'                           => 'error',
		'31.12.2026'                          => 'error',
		'2026-02-30'                          => 'error',
		'20261231'                            => 'error',
		'2026-12-31 25:00'                    => 'error',
		''                                    => 'error',
		'-5'                                  => 'error',
	) as $since => $want ) {
		same( "since: \"$since\"", $want, $log( (string) $since ) );
	}
	same( 'since: without a value', 'error', $log( true ) );
	same( 'since: also for the events', array( 'error', 'fine' ), array( $log( 'last week', true ), $log( '2026-12-31', true ) ) );
	$log( '2026-12-31 18:31' );
	same( 'since: nothing since then', 'No fixes since ' . wp_date( 'Y-m-d H:i', $at( '2026-12-31 18:31' ) ) . '.', WP_CLI::$out );
	$GLOBALS['options'] = $kept;
	$GLOBALS['zone']    = $zone;
	if ( null === $zone ) {
		unset( $GLOBALS['zone'] );
	}
	$help = (string) ( new ReflectionMethod( 'GuardNgin_CLI', 'formtest' ) )->getDocComment();
	same( 'help of formtest: both kinds of forms', array( true, true ), array( false !== strpos( $help, 'Contact Form 7:' ), false !== strpos( $help, 'Divi:' ) ) );
} );
