<?php
/**
 * Tests: a picture or a link was missing on a page of this website. Does the page still name it?
 *
 * @package GuardNgin
 */

if ( ! class_exists( 'Small_404', false ) ) {
	require __DIR__ . '/test-small.php';
}

/** The website: path => array( code, text, type ). Everything else is not there. */
function named_site( $pages ) {
	redirection_is_on(); // lane redirect
	$GLOBALS['named_asked'] = array();
	$GLOBALS['server']      = static function ( $url ) use ( $pages ) {
		$path                     = wp_parse_url( $url, PHP_URL_PATH );
		$GLOBALS['named_asked'][] = $path;
		$is                       = isset( $pages[ $path ] ) ? $pages[ $path ] : array( 404, 'not here' );
		return $is[0] ? array( 'code' => $is[0], 'headers' => array( 'content-type' => isset( $is[2] ) ? $is[2] : 'text/html; charset=UTF-8' ), 'body' => $is[1] ) : new WP_Error( 'x', 'cURL error 28: Operation timed out' );
	};
}

/** The points, with this list of Redirection. The last visit was yesterday if nothing else is said. */
function named_points( ...$rows ) {
	redirection_is_on(); // lane redirect
	$GLOBALS['wpdb']       = new Small_404();
	$GLOBALS['wpdb']->rows = array_map( static function ( $r ) {
		return $r + array( 3 => named_time( DAY_IN_SECONDS ) );
	}, $rows );
	$job = new GuardNgin_Job();
	$out = GuardNgin_Check_Content::not_found( $job );
	return array_column( $out, null, 'id' );
}

/** A time as the database of Redirection has it. */
function named_time( $ago ) {
	return wp_date( 'Y-m-d H:i:s', time() - $ago );
}

group( 'named: the page is right again', static function () {
	$h                  = home_url();
	$GLOBALS['options'] = array();
	$row                = array( '/files/team photo.jpg', "$h/our-team/", 22 );
	named_site( array( '/our-team/' => array( 200, '<img src="/files/new.jpg">' ) ) );
	$is = named_points( $row );
	same( 'named: over at once, and only the wrong address stays', array( 'content-404-over' ), array_keys( $is ) );
	$i = $is['content-404-over'];
	same( 'named: in words', array( 'info', 'Not missing any more on pages of this website: 1', 'A picture on the page /our-team/ is missing: team photo.jpg (22 times, last on ' . substr( named_time( DAY_IN_SECONDS ), 0, 10 ) . '). No page names it any more. GuardNgin has opened the pages and looked. There is nothing to do.' ), array( $i['status'], $i['title'], $i['detail'] ) );
	same( 'named: it knows since when', 1, preg_match( '~^\d{10}$~', (string) $i['over']['/files/team photo.jpg'] ) );
	same( 'named: a week later nobody speaks about it', array( 'content-404' ), array_keys( named_points( $row + array( 3 => named_time( 8 * DAY_IN_SECONDS ) ) ) ) );
	// Still there, in every way a page can write it.
	foreach ( array(
		'as a picture'         => '<img src="/files/team%20photo.jpg">',
		'with spaces'          => '<img src="/files/team photo.jpg?ver=2">',
		'other letters'        => '<IMG SRC="/files/Team%20Photo.JPG">',
		'for wide screens'     => '<img src="/a.jpg" srcset="/a.jpg 300w, /files/team%20photo.jpg 600w">',
		'in a script'          => '<script>var a={"src":"https:\/\/www.example.com\/files\/team photo.jpg"}</script>',
		'as a background'      => '<i style="background:url(&quot;/files/team photo.jpg&quot;)">',
		'only the name'        => '<img src="team photo.jpg">',
	) as $what => $html ) {
		named_site( array( '/our-team/' => array( 200, $html ) ) );
		same( "named: $what", array( 'content-404-page' ), array_keys( named_points( $row ) ) );
	}
	// Another file with a name like it.
	foreach ( array( '/files/big-team photo.jpg', '/files/team photo.jpg.webp-old', '/files/team photo.jpeg' ) as $other ) {
		named_site( array( '/our-team/' => array( 200, "<p>text</p><img src=\"$other\">" ) ) );
		same( "named: $other is another one", 'team photo.jpg.webp-old' === basename( $other ) ? array( 'content-404-page' ) : array( 'content-404-over' ), array_keys( named_points( $row ) ) );
	}
} );

group( 'named: links', static function () {
	$h                  = home_url();
	$GLOBALS['options'] = array();
	$row                = array( '/shop/about/', "$h/blog/", 15 );
	foreach ( array(
		'a link'             => array( '<a href="/shop/about/">x</a>', false ),
		'without a slash'    => array( '<a href="/shop/about">x</a>', false ),
		'from the page'      => array( '<a href="about/">x</a>', false ),
		'with a question'    => array( "<a href='$h/shop/about/?a=1'>x</a>", false ),
		'only a word'        => array( '<p>All about us</p>', true ),
		'a longer one'       => array( '<a href="/about-us/">x</a><a href="/shop/about2/">x</a>', true ),
	) as $what => list( $html, $over ) ) {
		named_site( array( '/blog/' => array( 200, $html ) ) );
		same( "named: $what", array( $over ? 'content-404-over' : 'content-404-page' ), array_keys( named_points( $row ) ) );
	}
	// Somebody made a redirect, or the page is there again: then the link is right as it is.
	named_site( array( '/blog/' => array( 200, '<a href="/shop/about/">x</a>' ), '/shop/about/' => array( 200, 'About' ) ) );
	$is = named_points( $row );
	same( 'named: the address works now', array( array( 'content-404-over' ), 1 ), array( array_keys( $is ), preg_match( '~The address works now\.~', $is['content-404-over']['detail'] ) ) );
	// A plugin leads every missing address to the home page. A picture is not there because of that.
	named_site( array( '/blog/' => array( 200, '<img src="/a.jpg">' ), '/a.jpg' => array( 200, '<html>Home</html>' ) ) );
	same( 'named: a page is no picture', array( 'content-404-page' ), array_keys( named_points( array( '/a.jpg', "$h/blog/", 15 ) ) ) );
	named_site( array( '/blog/' => array( 200, '<img src="/a.jpg">' ), '/a.jpg' => array( 200, 'x', 'image/jpeg' ) ) );
	same( 'named: a picture is one', array( 'content-404-over' ), array_keys( named_points( array( '/a.jpg', "$h/blog/", 15 ) ) ) );
} );

group( 'named: not seen is not over', static function () {
	$h                  = home_url();
	$GLOBALS['options'] = array();
	$row                = array( '/a.jpg', "$h/team/", 15 );
	foreach ( array( 'no answer' => array( 0, '' ), 'an error' => array( 500, 'Error' ), 'closed' => array( 403, 'No' ), 'empty' => array( 200, " \n" ) ) as $what => $page ) {
		named_site( array( '/team/' => $page ) );
		$is = named_points( $row );
		same( "named: the page, $what", array( array( 'content-404-page' ), 1 ), array( array_keys( $is ), preg_match( '~\. GuardNgin could not look if it is still so\. Open the page~', $is['content-404-page']['detail'] ) ) );
	}
	named_site( array( '/team/' => array( 200, 'x' ), '/a.jpg' => array( 0, '' ) ) );
	same( 'named: the address gives no answer', array( 'content-404-page' ), array_keys( named_points( $row ) ) );
	named_site( array() );
	same( 'named: the page is deleted', array( 'content-404-over' ), array_keys( named_points( $row ) ) );
	// Two pages had it, and only one is right.
	named_site( array( '/team/' => array( 200, 'x' ), '/home/' => array( 200, '<img src="/a.jpg">' ) ) );
	same( 'named: one of two pages', array( 'content-404-page' ), array_keys( named_points( $row, array( '/a.jpg', "$h/home/", 1 ) ) ) );
	// Styles that a cache made are gone with every new cache.
	$css = array( '/a.jpg', "$h/wp-content/cache/min/1/x.css", 15 );
	named_site( array() );
	same( 'named: old styles of a cache', array( 'content-404-page' ), array_keys( named_points( $css ) ) );
	// More pages than GuardNgin opens.
	$many = array();
	$site = array();
	for ( $n = 0; $n < 6; $n++ ) {
		$many[]        = array( '/a.jpg', "$h/p$n/", 13 );
		$site["/p$n/"] = array( 200, 'x' );
	}
	named_site( $site );
	same( 'named: too many pages', array( 'content-404-page' ), array_keys( named_points( ...$many ) ) );
	same( 'named: and they are not opened', array( '/a.jpg' ), $GLOBALS['named_asked'] );
	$many = array();
	for ( $n = 0; $n < 25; $n++ ) {
		$many[] = array( "/b$n.jpg", "$h/p0/", 13 );
	}
	$is = named_points( ...$many );
	same( 'named: twenty at a time, the rest stays', array( 'Not missing any more on pages of this website: 20', 'Missing on pages of this website: 5' ), array( $is['content-404-over']['title'], $is['content-404-page']['title'] ) );
} );

group( 'named: it comes back', static function () {
	$h                  = home_url();
	$GLOBALS['options'] = array();
	named_site( array( '/team/' => array( 200, '<script>show("a")</script>' ) ) );
	$row = array( '/a.jpg', "$h/team/", 15 );
	$i   = named_points( $row )['content-404-over'];
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'content' => array( 'time' => time(), 'items' => array( array( 'over' => array( '/a.jpg' => time() - 5 * HOUR_IN_SECONDS ) ) + $i ) ) );
	same( 'named: no new visit', array( 'content-404-over' ), array_keys( named_points( $row ) ) );
	same( 'named: the day stays the same', true, abs( time() - 5 * HOUR_IN_SECONDS - named_points( $row )['content-404-over']['over']['/a.jpg'] ) < 5 );
	same( 'named: a browser that had the old page open', array( 'content-404-over' ), array_keys( named_points( $row + array( 3 => named_time( 4.5 * HOUR_IN_SECONDS ) ) ) ) );
	$is = named_points( array( 3 => named_time( HOUR_IN_SECONDS ) ) + $row );
	same( 'named: a visitor today, so a script makes it', array( array( 'content-404-page' ), 1 ), array( array_keys( $is ), preg_match( '~\. The text of the page does not name it any more, but browsers still ask for it\. So a script or the styles make this address\. Open~', $is['content-404-page']['detail'] ) ) );
	$GLOBALS['options'] = array();
} );

group( 'named: in pieces, and without counting itself', static function () {
	$h    = home_url();
	$rows = array();
	$site = array();
	for ( $n = 0; $n < 6; $n++ ) {
		$rows[]        = array( "/b$n.jpg", "$h/p$n/", 13, named_time( DAY_IN_SECONDS ) );
		$site["/p$n/"] = array( 200, $n % 2 ? 'x' : "<img src=\"/b$n.jpg\">" );
	}
	named_site( $site );
	$GLOBALS['wpdb']       = new Small_404();
	$GLOBALS['wpdb']->rows = $rows;
	$is = in_pieces( array( 'GuardNgin_Check_Content', 'not_found' ), -1 );
	same( 'named: no time at all, and it ends', array( 'never ends' ), $is );
	$is = in_pieces( array( 'GuardNgin_Check_Content', 'not_found' ), 10 );
	same( 'named: three and three', array( 1, 1 ), array( preg_match( '~: 3 ~', $is['content-404-over'] ), preg_match( '~: 3 ~', $is['content-404-page'] ) ) );
	foreach ( $GLOBALS['wpdb']->asked as $q ) {
		strpos( $q, 'GROUP BY u' ) && same( 'named: visits of GuardNgin are no visits', 1, preg_match( '~agent IS NULL OR LOCATE\( \'guardngin\', LOWER\(agent\) \) = 0~', $q ) );
	}
	same( 'named: it is looked at every hour', true, in_array( 'not_found', GuardNgin_Again::STEPS['content'], true ) );
} );

group( 'named: an address without a link here that opens', static function () {
	$GLOBALS['options'] = array();
	$say                = static function ( ...$rows ) {
		$is = named_points( ...$rows );
		return $is['content-404']['status'] . ' ' . $is['content-404']['title'] . ' | ' . $is['content-404']['detail'];
	};
	// "w" is a word of WordPress: with ?w=123 it looks for a week, and says "not found" for a page that is there.
	$clam = array( '/clamshell/?w=123', '', 16 );
	$old  = array( '/old-shop/', '', 19 );
	$fine = 'ok No address is asked for often and not found | Last 30 days, without robots.';
	named_site( array( '/clamshell/' => array( 200, 'Clamshell' ) ) );
	same( 'opens: a page that is there', $fine, $say( $clam ) );
	same( 'opens: asked once, without the question', array( '/clamshell/' ), $GLOBALS['named_asked'] );
	same( 'opens: the other one stays', 'ask Addresses that visitors do not find: 1 | /old-shop/ (19). Add a redirect only for a real old page.', $say( $clam, $old ) );
	named_site( array( '/clamshell/' => array( 500, 'x' ) ) );
	same( 'opens: an error is no page', 1, preg_match( '~^ask .*: 1 \| /clamshell/ \(16\)\.~', $say( $clam ) ) );
	named_site( array( '/clamshell/' => array( 0, '' ) ) );
	same( 'opens: no answer, so it stays', 1, preg_match( '~^ask .*: 1 \| /clamshell/ \(16\)\.~', $say( $clam ) ) );
	named_site( array( '/x/a.webp' => array( 200, 'Home' ) ) );
	same( 'opens: a picture that leads to a page is no picture', 1, preg_match( '~^ask .*: 1 \| /x/a\.webp \(16\)\.~', $say( array( '/x/a.webp', '', 16 ) ) ) );
	$GLOBALS['server'] = static function ( $url ) {
		$to = array( '/clamshell/' => '/new-clamshell/', '/old-shop/' => '/gone/' );
		$p  = wp_parse_url( $url, PHP_URL_PATH );
		return isset( $to[ $p ] ) ? array( 'code' => 301, 'headers' => array( 'location' => home_url( $to[ $p ] ) ), 'body' => '' ) : array( 'code' => '/new-clamshell/' === $p ? 200 : 404, 'headers' => array( 'content-type' => 'text/html' ), 'body' => 'x' );
	};
	same( 'opens: a redirect counts when it leads to a page', 1, preg_match( '~^ask .*: 1 \| /old-shop/ \(19\)\.~', $say( $clam, $old ) ) );
	// Many of them: the first ones are looked at, in small steps.
	$many = array();
	$site = array();
	for ( $n = 0; $n < 25; $n++ ) {
		$many[]        = array( "/m$n/", '', 100 - $n );
		$site["/m$n/"] = array( 200, 'x' );
	}
	named_site( $site );
	same( 'opens: twenty are looked at, the rest stays', array( 1, 20 ), array( preg_match( '~^ask .*: 5 \| /m20/ ~', $say( ...$many ) ), count( $GLOBALS['named_asked'] ) ) );
	$GLOBALS['wpdb']       = new Small_404();
	$GLOBALS['wpdb']->rows = array( $clam, $old );
	same( 'opens: no time at all, and it ends', array( 'never ends' ), in_pieces( array( 'GuardNgin_Check_Content', 'not_found' ), -1 ) );
	same( 'opens: in pieces', 1, preg_match( '~: 2 ~', in_pieces( array( 'GuardNgin_Check_Content', 'not_found' ), 10 )['content-404'] ) );
} );
$GLOBALS['server'] = null;
$GLOBALS['wpdb']   = new Fake_Db();
