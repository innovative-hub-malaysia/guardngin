<?php
/**
 * Tests: which addresses that visitors do not find are worth a look, and which requests are our own?
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/redirect-db.php';
if ( ! function_exists( 'redirect_new' ) ) {
	require __DIR__ . '/test-redirect.php';
}

$missing_db = isset( $GLOBALS['wpdb'] ) ? $GLOBALS['wpdb'] : null; // The tests after these have the one of before.

/** A browser. */
const MISSING_BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15';

/** Address => what GuardNgin thinks of it, from the table of the plugin Redirection. */
function missing_say( $db ) {
	$GLOBALS['wpdb'] = $db;
	redirection_is_on();
	$out = array();
	foreach ( GuardNgin_Missing::all() as $row ) {
		$out[ $row->old ] = $row->say;
	}
	ksort( $out );
	return $out;
}

/** The points, from that table. Nothing in it is there again. */
function missing_points( $db ) {
	$GLOBALS['wpdb'] = $db;
	redirection_is_on();
	$GLOBALS['server'] = static function () {
		return array( 'code' => 404, 'headers' => array(), 'body' => '' );
	};
	$job = new GuardNgin_Job();
	$out = array_column( GuardNgin_Check_Content::not_found( $job ), null, 'id' );
	$GLOBALS['server'] = null;
	return $out;
}

group( 'missing: real numbers of two websites', static function () {
	// Address, visits, visitors, days.
	$one = array(
		array( '/resize.php', 530, 425, 10 ),
		array( '/403.shtml', 347, 200, 5 ),
		array( '/menu_single.php', 81, 79, 7 ),
		array( '/product/', 48, 8, 5 ),
		array( '/project_category/leather-sofa/', 43, 4, 5 ),
		array( '/javascripts/custom/main.js', 30, 29, 3 ),
		array( '/contact-us', 13, 11, 4 ),
		array( '/images/banner4.jpg', 13, 10, 5 ),
		array( '/project_category/chair', 11, 8, 7 ),
		array( '/wp-login.php', 15, 6, 3 ),
	);
	$two = array(
		array( '/wp-content/uploads/2022/03/team.jpg', 44, 1, 7 ),
		array( '/wp-content/uploads/2022/03/hall.jpg', 41, 1, 7 ),
		array( '/SiteMap.aspx', 13, 1, 6 ),
		array( '/clamshell/', 6, 1, 1 ),
		array( '/anti-static-tray/', 3, 1, 1 ),
	);
	$new = static function ( $rows ) {
		$db = new Redirect_Db();
		missing_table( $db );
		foreach ( $rows as $r ) {
			missing_add( $db, $r[0], $r[1], array( 'who' => $r[2], 'days' => $r[3] ) );
		}
		return $db;
	};
	$ours = 'for Innovative Hub';
	same( 'numbers: what GuardNgin thinks', array(
		'/contact-us'                     => $ours,
		'/images/banner4.jpg'             => $ours,
		'/product/'                       => $ours,
		'/project_category/chair'         => $ours,
		'/project_category/leather-sofa/' => $ours,
	), missing_say( $new( $one ) ) );
	$is = missing_points( $new( $one ) );
	same( 'numbers: one point, for the team', array( array( 'content-404' ), 'ask', 'Addresses that visitors do not find: 5', 'team' ), array( array_keys( $is ), $is['content-404']['status'], $is['content-404']['title'], GuardNgin_Tools::who( $is['content-404'] ) ) );
	same( 'numbers: the other website', array(
		'/anti-static-tray/'                   => 'ignored: only 1 day',
		'/clamshell/'                          => 'ignored: only 1 day',
		'/wp-content/uploads/2022/03/hall.jpg' => 'ignored: only 1 visitor',
		'/wp-content/uploads/2022/03/team.jpg' => 'ignored: only 1 visitor',
	), missing_say( $new( $two ) ) );
	$is = missing_points( $new( $two ) );
	same( 'numbers: and no point there', array( array( 'content-404' ), 'ok', 'No address is asked for often and not found' ), array( array_keys( $is ), $is['content-404']['status'], $is['content-404']['title'] ) );
} );

group( 'missing: each of the three numbers counts', static function () {
	$say = static function ( $n, $is ) {
		$db = new Redirect_Db();
		missing_table( $db );
		missing_add( $db, '/old-page/', $n, $is );
		return array( current( missing_say( $db ) ), count( array_diff( array( 'ok' ), array( current( missing_points( $db ) )['status'] ) ) ) );
	};
	same( 'three: exactly enough', array( 'for Innovative Hub', 1 ), $say( 10, array( 'who' => 3, 'days' => 3 ) ) );
	same( 'three: a visit less', array( 'ignored: only 9 visits', 0 ), $say( 9, array( 'who' => 3, 'days' => 3 ) ) );
	same( 'three: a day less', array( 'ignored: only 2 days', 0 ), $say( 50, array( 'who' => 9, 'days' => 2 ) ) );
	same( 'three: a visitor less', array( 'ignored: only 2 visitors', 0 ), $say( 50, array( 'who' => 2, 'days' => 9 ) ) );
	same( 'three: Redirection keeps no address of a visitor', array( 'for Innovative Hub', 1 ), $say( 10, array( 'ip' => '', 'days' => 3 ) ) );
	same( 'three: nor of this kind', array( 'for Innovative Hub', 1 ), $say( 10, array( 'ip' => null, 'days' => 3 ) ) );
	same( 'three: older than 30 days', array( false, 0 ), $say( 50, array( 'last' => gmdate( 'Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS ) ) ) );
} );

group( 'missing: who asks', static function () {
	$say = static function ( ...$all ) {
		$db = new Redirect_Db();
		missing_table( $db );
		foreach ( $all as $is ) {
			missing_add( $db, '/old-page/', 30, $is );
		}
		$out = missing_say( $db );
		return $out ? current( $out ) : 'not in the list';
	};
	$g   = 'GuardNgin_Redirects';
	foreach ( array(
		MISSING_BROWSER                                                              => '',
		'Mozilla/5.0 (Linux; Android 15; CUBOT X90) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36' => '',
		'Mozilla/5.0 (compatible; MSIE 10.0; Windows NT 6.2; Trident/6.0)'           => '',
		'Opera/9.80 (J2ME/MIDP; Opera Mini/7.1; U; en) Presto/2.8.119 Version/11.10' => '',
		'curl/8.7.1'                                                                 => 'program',
		'Wget/1.21.4'                                                                => 'program',
		'python-requests/2.32.3'                                                     => 'program',
		'Python/3.12 aiohttp/3.10.5'                                                 => 'program',
		'Go-http-client/2.0'                                                         => 'program',
		'Java/17.0.9'                                                                => 'program',
		'Apache-HttpClient/4.5.13 (Java/11.0.22)'                                    => 'program',
		'axios/1.7.7'                                                                => 'program',
		''                                                                           => 'program',
		'Mozilla/5.0'                                                                => 'program',
		'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/140.0.0.0 Safari/537.36' => 'program',
		'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'   => 'robot',
		'Mozilla/5.0 (compatible; Google-InspectionTool/1.0;)'                       => 'robot',
		'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)' => 'robot',
		'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'  => 'robot',
	) as $agent => $want ) {
		$agent = (string) $agent;
		same( "who: $agent", $want, $g::who( $agent ) );
		same( "who: in the database, $agent", $want ? "ignored: a $want" : 'for Innovative Hub', $say( array( 'agent' => $agent ) ) );
	}
	same( 'who: nothing at all', array( 'program', 'ignored: a program' ), array( $g::who( null ), $say( array( 'agent' => null ) ) ) );
	same( 'who: a robot and 30 browsers', 'for Innovative Hub', $say( array( 'agent' => 'curl/8.7.1' ), array() ) );
	same( 'who: it names itself as the page before', 'ignored: no real visit', $say( array( 'referrer' => home_url( '/old-page/' ) ) ) );
	same( 'who: also in another way of writing', 'ignored: no real visit', $say( array( 'referrer' => 'http://example.com/old-page?x=1' ) ) );
	same( 'who: another website with the same name of a page', 'for Innovative Hub', $say( array( 'referrer' => 'https://www.example.net/old-page/' ) ) );
	same( 'who: from the dashboard', 'ignored: no real visit', $say( array( 'referrer' => home_url( '/wp-admin/post.php?post=1' ) ) ) );
	same( 'who: an own page has the link', 'for Innovative Hub', $say( array( 'referrer' => home_url( '/blog/' ) ) ) );
	// Our own testing is nowhere. Programs of others are in the list.
	same( 'ours: the word', array( 'not in the list', 'not in the list' ), array( $say( array( 'agent' => 'GuardNgin/test' ) ), $say( array( 'agent' => 'Mozilla/5.0 (compatible; guardngin/1.5.1)' ) ) ) );
	$was     = $_SERVER;
	$_SERVER = array( 'SERVER_ADDR' => '198.51.100.7' );
	same( 'ours: from the server itself', array( 'not in the list', 'not in the list' ), array( $say( array( 'ip' => '198.51.100.7' ), array( 'agent' => 'GuardNgin/test' ) ), missing_ours_and_one() ) );
	same( 'ours: every visitor has the address of the server, because a program stands in front of it', 'for Innovative Hub', $say( array( 'ip' => '198.51.100.7' ) ) );
	$_SERVER = $was;
} );

/** Our own visits, and one of somebody else at another address: only then the address of the server says something. */
function missing_ours_and_one() {
	$db = new Redirect_Db();
	missing_table( $db );
	missing_add( $db, '/old-page/', 30, array( 'ip' => '198.51.100.7' ) );
	missing_add( $db, '/other/', 1 );
	$is = missing_say( $db );
	return isset( $is['/old-page/'] ) ? $is['/old-page/'] : 'not in the list';
}

group( 'missing: names that nobody types', static function () {
	$g = 'GuardNgin_Redirects';
	foreach ( array( '/sitemap.txt', '/sitemap.html', '/sitemap-index.xml', '/news-sitemap.xml', '/news_sitemap.xml', '/SiteMap.aspx', '/.well-known/traffic-advice', '/config.js', '/x/config.json', '/composer.json', '/auth.json', '/info.php', '/phpinfo.php', '/js/app.js.map', '/owa/', '/owa/auth/logon.aspx', '/menu_single.php', '/resize.php', '/403.shtml', '/-/-/-/', '/tel:+123456', '/contact/tel:123', '/mailto%3Ax', '/index.php/x.php', '/a.php/b' ) as $url ) {
		same( "scan: $url", array( true, false ), array( $g::is_scan( $url ), $g::counts( $url ) ) );
	}
	foreach ( array( '/wp', '/wp/', '/bk', '/bc', '/new', '/new/', '/wordpress', '/old/', '/backup/', '/blog/wp/' ) as $url ) {
		// They are kept, so that a person sees it when GuardNgin is wrong. But nobody is asked to look.
		same( "guess: $url", array( false, true, true, true ), array( $g::is_scan( $url ), $g::is_guess( $url ), $g::counts( $url ), GuardNgin_Check_Content::is_scan( $url ) ) );
	}
	foreach ( array( '/new-sofa/', '/new/blue-sofa/', '/wordpress/about/', '/shop/new/', '/index.php/about/', '/sitemap/', '/site-map/', '/newsletter/', '/telephone/', '/product/json-lamp/', '/map/' ) as $url ) {
		same( "a page: $url", array( false, false, true ), array( $g::is_scan( $url ), $g::is_guess( $url ), $g::counts( $url ) ) );
	}
	$db = new Redirect_Db();
	missing_table( $db );
	foreach ( array( '/new/', '/owa/', '/sitemap.txt', '/a.php' ) as $url ) {
		missing_add( $db, $url, 40 );
	}
	same( 'guess: in the list, and nothing of the others', array( '/new/' => 'ignored: a guessed name' ), missing_say( $db ) );
	same( 'guess: no point', 'ok', missing_points( $db )['content-404']['status'] );
} );

group( 'missing: the list with the plugin Redirection', static function () {
	$db = new Redirect_Db();
	missing_table( $db );
	$GLOBALS['options']['redirection_options'] = array( 'flag_case' => true, 'flag_trailing' => true );
	$db->query( "INSERT INTO wp_redirection_items (url, status) VALUES ('/Old-Shop', 'enabled'), ('/off/', 'disabled')" );
	missing_add( $db, '/old-shop/', 40 );
	missing_add( $db, '/off/', 40, array( 'last' => gmdate( 'Y-m-d H:i:s' ) ) );
	$rows = ( static function () use ( $db ) {
		missing_say( $db );
		return GuardNgin_Missing::all();
	} )();
	same( 'list: the newest first, and one that leads on', array( '/off/ for Innovative Hub', '/old-shop/ has a redirect now' ), array_map( static function ( $row ) {
		return $row->old . ' ' . $row->say;
	}, $rows ) );
	// Without these settings Redirection is exact: a visitor of /old-shop/ does not get on, and the list does not say that he does.
	$one = static function () {
		GuardNgin_Redirect_Test::fresh();
		return array_column( GuardNgin_Missing::all(), 'say', 'old' )['/old-shop/'];
	};
	$GLOBALS['options']['redirection_options'] = array();
	same( 'list: a redirect that is too exact is none', GuardNgin_Missing::OURS, $one() );
	$db->query( "UPDATE wp_redirection_items SET match_data = '{\"source\":{\"flag_case\":true,\"flag_trailing\":true}}' WHERE url = '/Old-Shop'" );
	same( 'list: its own setting counts more', GuardNgin_Missing::DONE, $one() );
	$db->query( "UPDATE wp_redirection_items SET match_data = NULL, match_type = 'agent' WHERE url = '/Old-Shop'" );
	same( 'list: one with a condition is a redirect', GuardNgin_Missing::DONE, $one() );
	$db->query( 'DELETE FROM wp_redirection_items' );
	unset( $GLOBALS['options']['redirection_options'] );
	same( 'list: no address of a visitor in it', 0, preg_match( '~192\.0\.2~', serialize( $rows ) ) );
	for ( $i = 0; $i < 260; $i++ ) {
		missing_add( $db, "/x$i/", 1 );
	}
	same( 'list: not without end', GuardNgin_Missing::ROWS, count( missing_say( $db ) ) );
	$db->refuse = 'GROUP BY u';
	$is         = missing_points( $db );
	same( 'list: no answer of the database is not "fine"', array( 'info', 'try' ), array( $is['content-404']['status'], $is['content-404']['unknown'] ) );
	same( 'list: and the page says that it could not look', null, GuardNgin_Missing::all() );
	$db->refuse = 'SUM(IF(';
	same( 'list: the same when only the second question has no answer', array( null, null ), array( GuardNgin_Missing::all(), GuardNgin_Missing::redirection( true ) ) );
	$db->refuse = '';
	// What is worth a look is always in it, also when many newer ones came after it.
	missing_add( $db, '/long-ago/', 40, array( 'last' => gmdate( 'Y-m-d H:i:s', time() - 20 * DAY_IN_SECONDS ) ) );
	$rows = array_column( GuardNgin_Missing::all(), 'say', 'old' );
	same( 'list: 200 lines, and the old one that is worth a look is the last of them', array( GuardNgin_Missing::ROWS, '/long-ago/', GuardNgin_Missing::OURS ), array( count( $rows ), array_keys( $rows )[ count( $rows ) - 1 ], end( $rows ) ) );
	$db->asked = array();
	GuardNgin_Missing::redirection( true );
	same( 'list: the slow question is only about addresses that were asked for often', array( 1, 1 ), ( static function ( $all ) {
		$all = array_values( array_filter( $all, static function ( $sql ) {
			return false !== strpos( $sql, 'REGEXP' );
		} ) );
		return array( count( $all ), preg_match( "~ IN \\( ('/(off|old-shop|long-ago)/'(, )?)+ \\) GROUP BY u~", $all[0] ) );
	} )( $db->asked ) );
} );

group( 'missing: the own list', static function () {
	redirect_new( array( '/' => 200, '/company/about/' => 200 ) );
	$GLOBALS['options']['active_plugins'] = array();
	$db  = $GLOBALS['wpdb'];
	$c   = 'GuardNgin_Redirect_Care';
	$day = static function ( $url, $n, $ago, $who = '' ) use ( $db ) {
		$db->insert( 'wp_guardngin_missed', array( 'k' => substr( $who . GuardNgin_Redirects::key( rtrim( $url, '/' ) ), 0, 20 ), 'day' => gmdate( 'Y-m-d', time() - $ago * DAY_IN_SECONDS ), 'old' => $url, 'visits' => $n ) );
	};
	$say = static function () {
		$out = array();
		foreach ( GuardNgin_Missing::all() as $row ) {
			$out[ $row->old ] = $row->say;
		}
		return $out;
	};
	// One browser that asks again and again, for two days or for three.
	$day( '/again/', 400, 0 );
	$day( '/again/', 400, 1 );
	$day( '/one-day/', 400, 0 );
	$day( '/one-day/', 1, 1 );
	$day( '/one-day/', 1, 2 );
	$day( '/real/', 4, 0 );
	$day( '/real/', 4, 1 );
	$day( '/real/', 2, 2 );
	$day( '/robot/', 50, 0, 'r' );
	$day( '/tool/', 50, 0, 'p' );
	$day( '/real/', 9, 0, 'r' );
	$day( '/new/', 9, 0 );
	$is = $say();
	ksort( $is );
	same( 'own: what GuardNgin thinks', array(
		'/again/'   => 'ignored: only 2 days',
		'/new/'     => 'ignored: a guessed name',
		'/one-day/' => 'ignored: nearly all on one day',
		'/real/'    => 'for Innovative Hub',
		'/robot/'   => 'ignored: a robot',
		'/tool/'    => 'ignored: a program',
	), $is );
	$r = array_column( redirect_missed(), null, 'id' );
	same( 'own: one point', array( array( 'content-404' ), 1, 'team' ), array( array_keys( $r ), preg_match( '~^Addresses that visitors do not find: 1 /real/ \(10\)\. ~', $r['content-404']['title'] . ' ' . $r['content-404']['detail'] ), GuardNgin_Tools::who( $r['content-404'] ) ) );
	same( 'own: robots make no redirect', false, in_array( '/robot/', array_column( $c::missed( 100 ), 'old' ), true ) );
	// A person says that nobody needs it.
	GuardNgin_Redirect_List::refuse( array( GuardNgin_Redirects::key( '/real' ) ) );
	same( 'own: a person said no', array( 'ignored: a person said no', 'ok' ), array( $say()['/real/'], array_column( redirect_missed(), 'status', 'id' )['content-404'] ) );
	// What is worth a look is in the list, also when many newer ones came after it.
	foreach ( array( 5, 6, 7, 20, 21, 22 ) as $ago ) {
		$day( $ago < 10 ? '/some-days-ago/' : '/long-ago/', 9, $ago );
	}
	for ( $i = 0; $i < 700; $i++ ) {
		$day( "/x$i/", 1, 0 );
	}
	$is = $say();
	same( 'own: 200 lines, and the old ones with enough visits are the last of them', array( GuardNgin_Missing::ROWS, array( '/some-days-ago/' => 'for Innovative Hub', '/long-ago/' => 'ignored: nobody asked for a week' ) ), array( count( $is ), array_slice( $is, -2 ) ) );
	same( 'own: the point and the list say the same', 'Addresses that visitors do not find: 1', array_column( redirect_missed(), 'title', 'id' )['content-404'] );
	$db->refuse = 'SUM(visits)';
	$r          = array_column( redirect_missed(), null, 'id' );
	same( 'own: no answer of the database is not "fine"', array( null, 'info', 'try', GuardNgin_Missing::BLIND[0] ), array( GuardNgin_Missing::all(), $r['content-404']['status'], $r['content-404']['unknown'], $r['content-404']['title'] ) );
	$db->refuse = '';
	// The number of robots cannot push a visitor out.
	$db->query( 'DELETE FROM wp_guardngin_missed' );
	$c::count( '/visitor/' );
	for ( $i = 0; $i < 230; $i++ ) {
		$c::count( "/r$i/", false, $i % 2 ? 'robot' : 'program' );
	}
	same( 'own: so many of them, and the visitor stays', array( (string) GuardNgin_Missing::ROWS, '1' ), array( $db->get_var( "SELECT COUNT(*) FROM wp_guardngin_missed WHERE k > 'g'" ), $db->get_var( "SELECT COUNT(*) FROM wp_guardngin_missed WHERE k < 'g'" ) ) );
	same( 'own: nothing about the visitor in the table', array( 'k', 'day', 'old', 'visits', 'outside' ), array_keys( (array) $db->get_row( 'SELECT * FROM wp_guardngin_missed' ) ) );
} );

group( 'missing: is this request our own?', static function () {
	$was  = $_SERVER;
	$role = isset( $GLOBALS['can'] ) ? $GLOBALS['can'] : null;
	$is   = static function ( $s ) {
		$_SERVER = $s + array( 'HTTP_USER_AGENT' => MISSING_BROWSER, 'REMOTE_ADDR' => '192.0.2.9', 'SERVER_ADDR' => '198.51.100.7' );
		return GuardNgin_Own_Visit::is();
	};
	same( 'ours: a visitor is not', false, $is( array() ) );
	foreach ( array(
		'our tools'                  => array( 'HTTP_USER_AGENT' => 'GuardNgin/test' ),
		'inside a browser name'      => array( 'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; GuardNgin/1.5.1)' ),
		'the header'                 => array( 'HTTP_X_GUARDNGIN_TEST' => '1' ),
		'the header, empty'          => array( 'HTTP_X_GUARDNGIN_TEST' => '' ),
		'the server'                 => array( 'REMOTE_ADDR' => '198.51.100.7' ),
		'this computer'              => array( 'REMOTE_ADDR' => '127.0.0.1' ),
		'this computer, new way'     => array( 'REMOTE_ADDR' => '::1' ),
		'the server, in another way' => array( 'REMOTE_ADDR' => '::ffff:198.51.100.7' ),
	) as $what => $s ) {
		same( "ours: $what", true, $is( $s ) );
	}
	foreach ( array( 'HTTP_X_FORWARDED_FOR' => '192.0.2.9', 'HTTP_X_REAL_IP' => '192.0.2.9', 'HTTP_CF_CONNECTING_IP' => '192.0.2.9', 'HTTP_X_FORWARDED_PROTO' => 'https' ) as $name => $value ) {
		same( "ours: not behind a program on the same server, $name", false, $is( array( 'REMOTE_ADDR' => '127.0.0.1', $name => $value ) ) );
	}
	same( 'ours: no address at all', false, $is( array( 'REMOTE_ADDR' => '', 'SERVER_ADDR' => '' ) ) );
	same( 'ours: what is no text', false, $is( array( 'HTTP_USER_AGENT' => array( 'GuardNgin' ), 'REMOTE_ADDR' => array( '127.0.0.1' ) ) ) );
	$_SERVER = $was;
	// It is for numbers only. Whatever looks for an attack must not ask it, because anybody can write the word.
	$who = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( GUARDNGIN_DIR, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		$name = str_replace( '\\', '/', substr( $file->getPathname(), strlen( GUARDNGIN_DIR ) ) );
		if ( '.php' === substr( $name, -4 ) && 0 !== strpos( $name, 'tests/' ) && preg_match( '~GuardNgin_Own_Visit\b|HTTP_X_GUARDNGIN_TEST~', file_get_contents( $file->getPathname() ) ) ) {
			$who[] = $name;
		}
	}
	sort( $who );
	same( 'ours: only the lists of addresses and visits ask', array( 'includes/checks/content.php', 'includes/class-guardngin-missing.php', 'includes/class-guardngin-own-visit.php', 'includes/class-guardngin-redirects.php' ), $who );
} );

unset( $GLOBALS['server'], $GLOBALS['links'], $GLOBALS['term_links'], $GLOBALS['site'] );
$GLOBALS['wpdb']    = $missing_db;
$GLOBALS['options'] = array();
