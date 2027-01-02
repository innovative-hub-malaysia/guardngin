<?php
/**
 * Tests of the updates with a way back: which update is made by whom, the copies, the guard, the points.
 *
 * What needs a real WordPress (kills, a full disk, broken versions) was tried by hand, see QA-CHECKLIST.md.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'holes' ) as $gn_file ) {
	require_once $gn_file;
}
require_once GUARDNGIN_DIR . 'includes/guard.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';
is_dir( ABSPATH . 'wp-admin/includes' ) || mkdir( ABSPATH . 'wp-admin/includes', 0755, true );
is_file( ABSPATH . 'wp-admin/includes/update.php' ) || file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
if ( ! function_exists( 'wp_cache_flush' ) ) {
	function wp_cache_flush() {
		return true;
	}
}
if ( ! function_exists( 'wp_safe_remote_head' ) ) {
	/** Size of each package on wordpress.org, by its address. Without one there is no answer. */
	$GLOBALS['sizes'] = array();
	function wp_safe_remote_head( $url ) {
		$GLOBALS['heads'][] = $url;
		return isset( $GLOBALS['sizes'][ $url ] ) ? array( 'code' => 200, 'headers' => array( 'content-length' => (string) $GLOBALS['sizes'][ $url ] ), 'body' => '' ) : new WP_Error( 'x', 'no answer' );
	}
}
if ( ! function_exists( 'wp_login_url' ) ) {
	function wp_login_url() {
		return home_url( '/wp-login.php' );
	}
}
if ( ! function_exists( 'sanitize_file_name' ) ) {
	function sanitize_file_name( $name ) {
		return preg_replace( '~[^\w.-]~', '-', $name );
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts() {
		return array();
	}
}
if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( $dir ) {
		return is_dir( $dir ) || mkdir( $dir, 0777, true );
	}
}
if ( ! function_exists( 'update_site_option' ) ) {
	function update_site_option( $k, $v ) {
		$GLOBALS['site_options'][ $k ] = $v;
		return true;
	}
}

// lane 157: these tests are about the normal updates too, and those come with 1.7.0. It is off again at the end of this file. What 1.5.7 does
// without them is in test-closing.php.
GuardNgin_Way_Home::$all = true;

/**
 * An update for decide(): a small new version of a normal plugin, known for ten days.
 *
 * @param array $x What is different.
 * @return array
 */
function update_x( $x = array() ) {
	return $x + array( 'own' => false, 'alone' => false, 'unfit' => '', 'source' => 'home', 'refused' => '', 'paid' => false, 'bad' => '', 'tried' => '', 'folder' => 'contact-form-7', 'title' => 'X', 'from' => '6.2.5', 'to' => '6.2.7', 'hole' => false, 'since' => time() - 10 * DAY_IN_SECONDS );
}

/**
 * A website for decide(): the switch is on, no shop, nothing done tonight.
 *
 * @param array $x What is different.
 * @return array
 */
function update_site( $x = array() ) {
	return $x + array( 'on' => true, 'network' => false, 'blocked' => '', 'shop' => '', 'day' => '', 'made' => 0, 'stop' => false, 'now' => time() );
}

group( 'update: who makes which update', static function () {
	$big   = array( 'folder' => 'woocommerce', 'from' => '11.3.2', 'to' => '11.4.0' );
	$small = array( 'folder' => 'woocommerce', 'from' => '11.3.2', 'to' => '11.3.3' );
	$hole  = array( 'hole' => true );
	$shop  = array( 'shop' => 'Easy Digital Downloads' );
	$new   = array( 'since' => time() - 6 * DAY_IN_SECONDS );
	$own   = array( 'on' => false, 'holes' => array( 'click' => '', 'wait' => '' ) ); // lane 157
	foreach (
		array(
			'normal, ten days old'             => array( 'auto', array(), array() ),
			'no shop and no try, as false'     => array( 'auto', array( 'tried' => false ), array( 'shop' => false ) ),
			'the switch is off'                => array( 'click', array(), array( 'on' => false ) ),
			'switch off, known hole'           => array( 'click', $hole, array( 'on' => false ) ),
			'six days old'                     => array( 'wait', $new, array() ),
			'six days old, known hole'         => array( 'auto', $hole + $new, array() ),
			'almost seven days old'            => array( 'wait', array( 'since' => time() - 7 * DAY_IN_SECONDS + 60 ), array() ),
			'seven days old'                   => array( 'auto', array( 'since' => time() - 7 * DAY_IN_SECONDS - 1 ), array() ),
			'seven days old, shop'             => array( 'click', array( 'since' => time() - 7 * DAY_IN_SECONDS - 1 ), $shop ),
			'three in this night'              => array( 'wait', array(), array( 'made' => 3 ) ),
			'three in this night, known hole'  => array( 'auto', $hole, array( 'made' => 3 ) ),
			'day without updates'              => array( 'wait', array(), array( 'day' => 'Christmas' ) ),
			'day without updates, known hole'  => array( 'auto', $hole, array( 'day' => 'Christmas' ) ),
			'shop'                             => array( 'click', array(), $shop ),
			'shop, known hole'                 => array( 'click', $hole, $shop ),
			'shop, day without updates, hole'  => array( 'click', $hole, $shop + array( 'day' => 'Christmas' ) ),
			'big WooCommerce'                  => array( 'click', $big, array() ),
			'big WooCommerce, known hole'      => array( 'click', $big + $hole, array() ),
			'small WooCommerce in a shop'      => array( 'click', $small, $shop ),
			'small WooCommerce in a shop, hole' => array( 'click', $small + $hole, $shop ),
			'big Divi'                         => array( 'click', array( 'folder' => 'Divi', 'from' => '5.1.0', 'to' => '5.2.0' ), array() ),
			'second number of a normal plugin' => array( 'auto', array( 'from' => '6.2.5', 'to' => '6.3' ), array() ),
			'first number of a normal plugin'  => array( 'click', array( 'from' => '6.2.5', 'to' => '7.0' ), array() ),
			'first number, known hole'         => array( 'click', array( 'from' => '6.2.5', 'to' => '7.0' ) + $hole, array() ),
			'Yoast counts like that'           => array( 'auto', array( 'folder' => 'wordpress-seo', 'from' => '22.9', 'to' => '23.0' ), array() ),
			'Yoast, two steps'                 => array( 'click', array( 'folder' => 'wordpress-seo', 'from' => '22.9', 'to' => '24.0' ), array() ),
			'Jetpack counts like that'         => array( 'auto', array( 'folder' => 'jetpack', 'from' => '15.9.2', 'to' => '16.0' ), array() ),
			'private plugin, or a changed copy' => array( 'click', array( 'source' => 'changed' ), array() ),
			'changed copy, known hole'         => array( 'click', array( 'source' => 'changed' ) + $hole, array() ),
			'no list of its files'             => array( 'click', array( 'source' => 'unlisted' ), array() ),
			'no list of its files, known hole' => array( 'click', array( 'source' => 'unlisted' ) + $hole, array() ),
			'files that nobody can read'       => array( 'click', array( 'source' => 'closed' ), array() ),
			'a theme'                          => array( 'click', array( 'source' => 'theme' ) + $hole, array() ),
			'nobody has compared it yet'       => array( 'wait', array( 'source' => 'unasked' ), array() ),
			'own server'                       => array( 'click', array( 'source' => 'other' ), array() ),
			'own server, known hole'           => array( 'click', array( 'source' => 'other' ) + $hole, array() ),
			'wordpress.org did not answer'     => array( 'wait', array( 'source' => 'unasked' ) + $hole, array() ),
			'one file without a folder'        => array( 'cannot', array( 'alone' => true ) + $hole, array() ),
			'does not fit the others'          => array( 'click', array( 'unfit' => 'it needs WooCommerce' ) + $hole, array() ),
			'two went back tonight'            => array( 'wait', $hole, array( 'stop' => true ) ),
			'did not work here'                => array( 'bad', $hole + array( 'bad' => 'x' ), array() ),
			'could not be installed tonight'   => array( 'wait', $hole + array( 'tried' => 'x' ), array() ),
			'no licence'                       => array( 'paid', $hole + array( 'paid' => true ), array() ),
			'needs a newer PHP'                => array( 'cannot', $hole + array( 'refused' => 'x' ), array() ),
			'no way back on this server'       => array( 'cannot', $hole, array( 'blocked' => 'x' ) ),
			'network of websites'              => array( 'click', $hole, array( 'network' => true ) ),
			'GuardNgin itself'                 => array( 'own', array( 'own' => true ), array( 'on' => false ) ),
			// lane 157: closing known holes has its own switch, and the owner said yes to it in general. The switch for normal updates is off.
			'hole: small'                      => array( 'auto', $hole, $own ),
			'hole: no hole, so a person'       => array( 'click', array(), $own ),
			'hole: six days old'               => array( 'auto', $hole + $new, $own ),
			'hole: big WooCommerce in a shop'  => array( 'auto', $big + $hole, $own + $shop ),
			'hole: first number'               => array( 'auto', array( 'from' => '6.2.5', 'to' => '7.0' ) + $hole, $own ),
			'hole: day without updates'        => array( 'auto', $hole, $own + array( 'day' => 'Christmas' ) ),
			'hole: from the server of its maker' => array( 'auto', array( 'source' => 'maker' ) + $hole, $own ),
			'hole: maker, without a hole'      => array( 'click', array( 'source' => 'maker' ), array( 'on' => true ) + $own ),
			'hole: from another server'        => array( 'click', array( 'source' => 'other' ) + $hole, $own ),
			'hole: changed files'              => array( 'click', array( 'source' => 'changed' ) + $hole, $own ),
			'hole: nobody has compared it yet' => array( 'wait', array( 'source' => 'unasked' ) + $hole, $own ),
			'hole: a theme'                    => array( 'click', array( 'source' => 'theme' ) + $hole, $own ),
			'hole: network of websites'        => array( 'click', $hole, $own + array( 'network' => true ) ),
			'hole: it needs another plugin'    => array( 'click', array( 'unfit' => 'it needs X' ) + $hole, $own ),
			'hole: it needs a newer PHP'       => array( 'cannot', array( 'refused' => 'x' ) + $hole, $own ),
			'hole: no licence'                 => array( 'paid', array( 'paid' => true ) + $hole, $own ),
			'hole: no way back'                => array( 'cannot', $hole, $own + array( 'blocked' => 'x' ) ),
			'hole: it did not work here'       => array( 'bad', array( 'bad' => 'x' ) + $hole, $own ),
			'hole: the website was too slow'   => array( 'wait', array( 'slow' => time() + DAY_IN_SECONDS ) + $hole, $own ),
			'hole: two went back tonight'      => array( 'wait', $hole, $own + array( 'stop' => true ) ),
			'hole: every version has one'      => array( 'click', array( 'goal' => 'none' ) + $hole, $own ),
			'hole: its version is not known'   => array( 'wait', array( 'goal' => 'ask' ) + $hole, $own ),
			'hole: a person has to'            => array( 'click', $hole, array( 'holes' => array( 'click' => 'x', 'wait' => 'y' ) ) + $own ),
			'hole: it has to wait'             => array( 'wait', $hole, array( 'holes' => array( 'click' => '', 'wait' => 'y' ) ) + $own ),
		) as $name => list( $want, $x, $site )
	) {
		same( "decide: $name", $want, GuardNgin_Update_Plan::decide( update_x( $x ), update_site( $site ) )['how'] );
	}
	$d = GuardNgin_Update_Plan::decide( update_x( $new ), update_site() );
	same( 'decide: says when it starts', $new['since'] + 7 * DAY_IN_SECONDS, $d['from'] );
	// lane 157
	$d = GuardNgin_Update_Plan::decide( update_x( $hole ), update_site( array( 'holes' => array( 'click' => '', 'wait' => 'it waits' ) ) ) );
	same( 'decide: a hole waits for its own reason', array( 'wait', 'it waits' ), array( $d['how'], $d['why'] ) );
} );

group( 'update: big versions, and days without updates', static function () {
	foreach ( array( array( '11.3.2', '11.3.9', false ), array( '11.3', '11.3.1', false ), array( '11.3.2', '11.4', true ), array( '11.9', '12.0', true ), array( '4.4.6', '4.4.6.1', false ), array( 'v5.1', '5.1.1', false ), array( '5', '5.0.1', false ) ) as list( $from, $to, $want ) ) {
		same( "big: $from > $to", $want, GuardNgin_Update_Plan::is_big( $from, $to ) );
	}
	$all = GuardNgin_Update_Plan::DAYS;
	foreach ( array( '2027-11-09' => false, '2027-11-10' => true, '2027-11-12' => true, '2027-11-13' => false, '2027-12-23' => false, '2027-12-24' => true, '2027-12-31' => true, '2028-01-01' => true, '2028-01-02' => true, '2028-01-03' => false, '2027-02-06' => true, '2027-02-20' => false, '2028-01-26' => true ) as $day => $want ) {
		same( "days: $day", $want, '' !== GuardNgin_Update_Plan::no_day( $all, $day ) );
	}
	$GLOBALS['options'] = array();
	same( 'days: own ones', array( true, true, false, false ), array( GuardNgin_Update_Plan::day( '2027-05-03', 'Sale' ), GuardNgin_Update_Plan::day( '06-01..06-05', 'Fair' ), GuardNgin_Update_Plan::day( '3 May', 'x' ), GuardNgin_Update_Plan::day( '2027-13-41', 'x' ) ) );
	$own = GuardNgin_Update_Plan::days();
	same( 'days: own ones count', array( 'Sale', '', 'Fair', 'Fair' ), array( GuardNgin_Update_Plan::no_day( $own, '2027-05-03' ), GuardNgin_Update_Plan::no_day( $own, '2028-05-03' ), GuardNgin_Update_Plan::no_day( $own, '2028-06-05' ), GuardNgin_Update_Plan::no_day( $own, '2031-06-01' ) ) );
	GuardNgin_Update_Plan::common( false );
	same( 'days: the common ones are off, the own ones stay', array( '', 'Sale' ), array( GuardNgin_Update_Plan::no_day( GuardNgin_Update_Plan::days(), '2027-12-25' ), GuardNgin_Update_Plan::no_day( GuardNgin_Update_Plan::days(), '2027-05-03' ) ) );
	GuardNgin_Update_Plan::day( '2027-05-03', '' );
	same( 'days: taken away', '', GuardNgin_Update_Plan::no_day( GuardNgin_Update_Plan::days(), '2027-05-03' ) );
	same( 'switch: nobody has touched it, so it is on, also beside other settings', true, GuardNgin_Update_Plan::is_on() );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'auto' => 0, 'since' => 0, 'common' => 0 );
	same( 'switch: an older version wrote 0 beside other settings, and nobody had said no', true, GuardNgin_Update_Plan::is_on() );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = 'broken';
	same( 'switch: what nobody can read is no yes', false, GuardNgin_Update_Plan::is_on() );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array();
	GuardNgin_Update_Plan::turn( false );
	GuardNgin_Update_Plan::day( '2027-05-04', 'Sale' );
	same( 'switch: off stays off', array( false, true ), array( GuardNgin_Update_Plan::is_on(), get_option( GuardNgin_Update_Plan::OPTION )['since'] > 0 ) );
} );

group( 'update: is a page worse than before?', static function () {
	$was = array( 'code' => 200, 'slow' => false, 'fatal' => false, 'end' => true, 'text' => 4000, 'json' => false, 'errors' => 0, 'forms' => array( 'contact' => 6, 'search' => 1 ), 'menu' => 12, 'files' => array(), 'own' => 2, 'inline' => 500, 'dead' => array( 'a' => 'loads a file that is not there (a.css)' ), 'blind' => false );
	foreach (
		array(
			'the same'                => array( '', array() ),
			'a bit shorter'           => array( '', array( 'text' => 2500 ) ),
			'fatal error'             => array( 'ends with a PHP error', array( 'fatal' => true ) ),
			'500'                     => array( 'ends with a PHP error', array( 'code' => 500 ) ),
			'404'                     => array( 'answers 404, not 200', array( 'code' => 404 ) ),
			'white'                   => array( 'is white', array( 'end' => false, 'text' => 0 ) ),
			'cut'                     => array( 'stops in the middle', array( 'end' => false ) ),
			'text gone'               => array( 'lost most of its text', array( 'text' => 900 ) ),
			'all forms gone'          => array( 'lost its form "contact"', array( 'forms' => array() ) ),
			'one form gone'           => array( 'lost its form "contact"', array( 'forms' => array( 'search' => 1 ) ) ),
			'one more form'           => array( '', array( 'forms' => array( 'contact' => 6, 'search' => 1, 'news' => 1 ) ) ),
			'the form has another name' => array( '', array( 'forms' => array( 'contact-new' => 6, 'search' => 1 ) ) ),
			'another name, and empty' => array( 'has fewer fields in its forms (1, before 7)', array( 'forms' => array( 'contact-new' => 0, 'search' => 1 ) ) ),
			'one field less'          => array( '', array( 'forms' => array( 'contact' => 5, 'search' => 1 ) ) ),
			'half of the fields'      => array( 'has fewer fields in its form "contact" (3, before 6)', array( 'forms' => array( 'contact' => 3, 'search' => 1 ) ) ),
			'a form without fields'   => array( 'has fewer fields in its form "search" (0, before 1)', array( 'forms' => array( 'contact' => 6, 'search' => 0 ) ) ),
			'no menu'                 => array( 'lost its menu', array( 'menu' => 0 ) ),
			'half of the menu'        => array( 'has fewer links in its menu (6, before 12)', array( 'menu' => 6 ) ),
			'two links less'          => array( '', array( 'menu' => 10 ) ),
			'no styles'               => array( 'does not load its styles any more', array( 'own' => 0 ) ),
			'one stylesheet less'     => array( '', array( 'own' => 1 ) ),
			'styles inside the page'  => array( '', array( 'own' => 0, 'inline' => 900 ) ),
			'a file is not there'     => array( 'loads a file that is not there (b.css)', array( 'dead' => array( 'b' => 'loads a file that is not there (b.css)' ) ) ),
			'it was not there before' => array( '', array( 'dead' => array( 'a' => 'loads a file that is not there (a.css)' ) ) ),
			'a PHP error on the page' => array( 'shows a PHP error', array( 'errors' => 1 ) ),
			'no answer'               => array( 'gives no answer', array( 'code' => 0 ) ),
			'endless loop'            => array( 'needs too long', array( 'code' => 0, 'slow' => true ) ),
		) as $name => list( $want, $x )
	) {
		same( "worse: $name", $want, GuardNgin_Update_Pages::worse( $was, $x + $was ) );
	}
	same( 'worse: nobody can see the files of this website', '', GuardNgin_Update_Pages::worse( array( 'blind' => true ) + $was, array( 'dead' => array( 'b' => 'x' ) ) + $was ) );
	same( 'worse: a person puts the version before back, so only errors count', array( '', 'is white' ), array( GuardNgin_Update_Pages::worse( $was, array( 'menu' => 0, 'forms' => array() ) + $was, false ), GuardNgin_Update_Pages::worse( $was, array( 'end' => false, 'text' => 0 ) + $was, false ) ) );
	same( 'worse: it was broken before in the same way', '', GuardNgin_Update_Pages::worse( array( 'code' => 404 ) + $was, array( 'code' => 403 ) + $was ) );
} );

group( 'update: the parts of a page', static function () {
	$read = static function ( $html ) {
		return GuardNgin_Update_Parts::read( "<html><body>$html</body></html>" );
	};
	$cf7  = '<form action="/contact/?guardngin_look=123#wpcf7-f12-p34-o1" method="post" class="wpcf7-form init" data-x="1"><input type="hidden" name="_wpcf7" value="12"><input size="40" type="text" name="a"><input type="email" name="b"><textarea name="c"></textarea><select name="d"><option>1</option></select><input class="x" type="submit" value="Send"></form>';
	same( 'form: only what a visitor can fill in counts', array( 'wpcf7-form' => 4 ), $read( $cf7 )['forms'] );
	same( 'form: two of the same kind', array( 'wpcf7-form' => 4, 'wpcf7-form 2' => 4 ), $read( $cf7 . $cf7 )['forms'] );
	same( 'form: numbers and keys in its name are not looked at', array( 'wpforms-form-N' => 1, 'f-N' => 0 ), $read( '<form class="a" id="wpforms-form-77"><input name="q"></form><form id="f-66f3a9b2"></form>' )['forms'] );
	same( 'form: a word is no key', array( 'feedbacked' => 0 ), $read( '<form id="feedbacked"></form>' )['forms'] );
	same( 'form: Elementor and WooCommerce by name', array( 'New' => 1, 'checkout' => 2 ), $read( '<form class="elementor-form" method="post" name="New Form"><input type="tel"></form><form name="checkout" class="checkout woocommerce-checkout"><input id="billing_first_name" type="text"><input type="checkbox" name="terms"></form>' )['forms'] );
	same( 'form: not in a script and not in a comment', array(), $read( '<script>var a = "<form><input></form>";</script><!-- <form><input></form> -->' )['forms'] );
	same( 'form: the new checkout of WooCommerce', array( 'checkout block' => 2 ), $read( '<div data-block-name="woocommerce/checkout" class="wp-block-woocommerce-checkout alignwide"><div data-block-name="woocommerce/checkout-fields-block"></div><div data-block-name="woocommerce/checkout-totals-block"></div></div>' )['forms'] );
	$li = '<li id="menu-item-5" class="menu-item menu-item-type-post_type"><a title="x" href="/a/?guardngin_look=11">A</a></li><li class="menu-item"><a href="/b/">B</a></li>';
	same( 'menu: different links, also when the menu is there twice', 2, $read( "<nav><ul>$li</ul></nav><div class='mobile'><ul>" . str_replace( '=11', '=22', $li ) . '</ul></div>' )['menu'] );
	same( 'menu: the block of WordPress', 1, $read( '<nav><ul><li class=" wp-block-navigation-item wp-block-navigation-link"><a class="wp-block-navigation-item__content" href="/a/"><span>A</span></a></li></ul></nav>' )['menu'] );
	same( 'menu: a theme with its own one', 2, $read( '<nav class="n"><a href="/a/">A</a><div><a class="b" href="/b/">B</a></div></nav><p><a href="/c/">C</a></p>' )['menu'] );

	// Files. The server knows these.
	$home  = home_url( '/' );
	$there = array(
		'wp-content/plugins/up-x/x.css'      => 'a{}',
		'wp-content/plugins/up-x/x.js'       => 'x',
		'wp-content/plugins/up-x/none.css'   => '',
		'wp-content/plugins/other/o.css'     => 'a{}',
		'wp-content/uploads/made/p-1.css'    => 'a{}',
	);
	$keep  = isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null;
	$asked = array();
	$GLOBALS['server'] = static function ( $url ) use ( &$there, &$asked, $home ) {
		$path    = substr( strtok( $url, '?' ), strlen( $home ) );
		$asked[] = basename( $path );
		return array( 'code' => isset( $there[ $path ] ) ? 200 : 404, 'headers' => array(), 'body' => isset( $there[ $path ] ) ? $there[ $path ] : 'no' );
	};
	$page = static function ( $css, $js = array() ) use ( $home ) {
		$out = '';
		foreach ( $css as $x ) {
			$out .= "<link rel='stylesheet' id='x-css' href='" . ( strpos( $x, '//' ) ? $x : "{$home}wp-content/$x?ver=1&#038;b=2" ) . "' media='all' />";
		}
		foreach ( $js as $x ) {
			$out .= '<script defer src="/wp-content/' . $x . '"></script>';
		}
		return $out . '<style>body{}</style>';
	};
	GuardNgin_Update_Parts::about( WP_PLUGIN_DIR . '/up-x' );
	$html = $page( array( 'plugins/other/o.css', 'plugins/up-x/x.css', 'uploads/made/p-1.css', 'https://cdn.example.org/y.css' ), array( 'plugins/up-x/x.js', 'plugins/other/gone.js' ) );
	$was  = GuardNgin_Update_Parts::files( $html );
	same( 'files: only the ones of the plugin and the ones that are made here are asked for', array( 'x.css', 'p-1.css', 'x.js' ), $asked );
	same( 'files: all are there', array( 5, 1, 6, array(), false ), array( count( $was['files'] ), $was['own'], $was['inline'], $was['dead'], $was['blind'] ) );
	$both = static function ( $html ) use ( $was ) {
		$x = array( 'forms' => array(), 'menu' => 0 );
		return GuardNgin_Update_Parts::worse( $x + $was, $x + GuardNgin_Update_Parts::files( $html, array(), $was ) );
	};
	same( 'files: the same page after it', '', $both( $html ) );
	unset( $there['wp-content/uploads/made/p-1.css'] );
	same( 'files: a stylesheet that was made here was deleted', 'loads a file that is not there (p-1.css)', $both( $html ) );
	$there['wp-content/uploads/made/p-1.css'] = " \n";
	same( 'files: or is empty now', 'loads a file that is empty (p-1.css)', $both( $html ) );
	$there['wp-content/uploads/made/p-1.css'] = 'a{}';
	same( 'files: the new version names a file that it does not have', 'loads a file that is not there (new.css)', $both( $page( array( 'plugins/up-x/x.css', 'plugins/up-x/new.css' ) ) ) );
	same( 'files: an empty one of the maker can be meant so', '', $both( $page( array( 'plugins/up-x/x.css', 'plugins/up-x/none.css' ) ) ) );
	same( 'files: no stylesheet of the plugin any more', 'does not load its styles any more', $both( $page( array( 'plugins/other/o.css' ), array( 'plugins/up-x/x.js' ) ) ) );

	// A new version that loads its stylesheet only where it is needed, such as TablePress 3.
	$body = '<body class="home page"><main id="content"><p class="intro big">x</p></main>';
	foreach (
		array(
			'a table that is not on this page'    => array( false, "@charset \"UTF-8\";/* .intro */:root{--a:1}.table{color:red;background:url(a.intro)}.table .intro,.table>td{b:c}@media (max-width:9px){.table{x:y}}@keyframes k{from{a:b}50%{a:b}to{a:b}}", array() ),
			'its script is still on the page'     => array( true, '.table{}', array( 'plugins/up-x/x.js' ) ),
			'a class of this page'                => array( true, '.table{}.intro.big{a:b}', array() ),
			'only one of its two classes'         => array( false, '.intro.small{a:b}', array() ),
			'inside @media'                       => array( true, '@media print{.table{a:b}#content p{a:b}}', array() ),
			'a list in brackets (TablePress)'     => array( false, '.table>:where(thead,tfoot)>*>th,.table :is(.a,:not(.b,td)):hover{a:b}', array() ),
			'not in this class'                   => array( true, '.intro:not(.small,.table){a:b}', array() ),
			'every link'                          => array( true, '.table{}a{b:c}', array() ),
			'only variables'                      => array( true, ':root{--a:1}', array() ),
			'a name with a sign'                  => array( false, '.intro\\:x{a:b}', array() ),
			'too long to read all of it'          => array( true, str_repeat( '.table{a:b}', 30000 ), array() ),
			'the server refuses it'               => array( true, null, array() ),
		) as $name => list( $bad, $css, $js )
	) {
		$there['wp-content/plugins/up-x/x.css'] = $css;
		if ( null === $css ) {
			unset( $there['wp-content/plugins/up-x/x.css'] );
		}
		$was = GuardNgin_Update_Parts::files( $page( array( 'plugins/other/o.css', 'plugins/up-x/x.css' ), array( 'plugins/up-x/x.js' ) ) . $body );
		same( "files: its stylesheet is gone: $name", $bad ? 'does not load its styles any more' : '', GuardNgin_Update_Parts::worse( array( 'forms' => array(), 'menu' => 0 ) + $was, array( 'forms' => array(), 'menu' => 0 ) + GuardNgin_Update_Parts::files( $page( array( 'plugins/other/o.css' ), $js ) . $body, array(), $was ) ) );
	}
	$there['wp-content/plugins/up-x/x.css'] = '.intro{}';
	$there['']                               = '<html>' . $page( array( 'plugins/up-x/x.css' ), array( 'plugins/up-x/x.js' ) ) . $body . '</body></html>';
	$r = GuardNgin_Update_Pages::look( 'home', $home );
	same( 'files: the page itself keeps its own answer beside them', array( 200, true, 1, 1, true ), array( $r['code'], $r['end'], $r['own'], $r['used'], GuardNgin_Update_Pages::usable( 'home', $r ) ) );
	$there = array();
	same( 'files: the server refuses all of them', array( true, 3 ), array( GuardNgin_Update_Parts::files( $html )['blind'], count( GuardNgin_Update_Parts::files( $html )['dead'] ) ) );
	$GLOBALS['server'] = $keep;
} );

group( 'update: the copy of a folder', static function () {
	$dir = ABSPATH . 'pack/plugin';
	mkdir( $dir . '/a/b', 0777, true );
	file_put_contents( $dir . '/plugin.php', "<?php // \0 x\n" );
	file_put_contents( $dir . '/a/empty.txt', '' );
	file_put_contents( $dir . '/a/b/' . str_repeat( 'long', 40 ) . '.css', str_repeat( 'x', 1500 ) );
	file_put_contents( $dir . "/a/\u{5916}.txt", 'name' );
	chmod( $dir . '/plugin.php', 0755 );
	chmod( $dir . '/a/empty.txt', 0600 );
	touch( $dir . '/a/empty.txt', 1500000000 );
	chmod( $dir . '/a/b', 0700 );
	touch( $dir . '/a/b', 1500000001 );
	chmod( $dir . '/a', 0750 );
	$how = static function ( $dir ) {
		clearstatcache();
		$out = array();
		foreach ( array( 'plugin.php', 'a', 'a/b', 'a/empty.txt' ) as $name ) {
			$out[ $name ] = decoct( fileperms( "$dir/$name" ) & 0777 ) . ' ' . filemtime( "$dir/$name" );
		}
		return $out;
	};
	$sum = GuardNgin_Pack::sum( $dir );
	$to  = ABSPATH . 'pack/copy';
	same( 'copy: done in one part', 0, GuardNgin_Pack::make( $dir, $to, 0 ) );
	same( 'copy: comes back the same', array( true, $sum ), array( GuardNgin_Pack::open( $to, ABSPATH . 'pack/new', $sum ), GuardNgin_Pack::sum( ABSPATH . 'pack/new' ) ) );
	same( 'copy: rights and times of files and folders', $how( $dir ), $how( ABSPATH . 'pack/new' ) );
	foreach ( array( 'plugin.php', 'a', 'a/b', 'a/empty.txt' ) as $name ) {
		chmod( ABSPATH . "pack/new/$name", 0755 );
		touch( ABSPATH . "pack/new/$name" );
	}
	GuardNgin_Pack::rights( $dir, ABSPATH . 'pack/new' );
	same( 'copy: rights and times after a copy of WordPress', $how( $dir ), $how( ABSPATH . 'pack/new' ) );
	same( 'copy: not over a folder that is there', false, GuardNgin_Pack::open( $to, ABSPATH . 'pack/new', $sum ) );
	same( 'copy: another sum', false, GuardNgin_Pack::open( $to, ABSPATH . 'pack/new2', str_repeat( '0', 64 ) ) );
	$raw = file_get_contents( $to . '-0.tar.gz' );
	file_put_contents( $to . '-0.tar.gz', substr( $raw, 0, -40 ) );
	same( 'copy: cut', false, GuardNgin_Pack::open( $to, ABSPATH . 'pack/new3', $sum ) );
	// A copy that somebody else has made cannot write outside.
	$tar = gzdecode( $raw );
	$bad = str_replace( "plugin.php\0\0\0", "../out.php\0\0\0", $tar );
	$bad = substr_replace( $bad, sprintf( "%06o\0 ", array_sum( array_map( 'ord', str_split( substr_replace( substr( $bad, $at = strpos( $bad, '../out.php' ), 512 ), '        ', 148, 8 ) ) ) ) ), $at + 148, 8 );
	file_put_contents( $to . '-0.tar.gz', gzencode( $bad ) );
	same( 'copy: nothing outside', array( false, false ), array( GuardNgin_Pack::open( $to, ABSPATH . 'pack/new4', $sum ), file_exists( ABSPATH . 'pack/out.php' ) ) );
	file_put_contents( $dir . '/plugin.php', 'changed' );
	same( 'copy: the sum sees a change', false, GuardNgin_Pack::sum( $dir ) === $sum );
	GuardNgin_Pack::clear( ABSPATH . 'pack' );
	same( 'copy: cleaned', false, file_exists( ABSPATH . 'pack' ) );
} );

/**
 * An open update with an old folder outside and a new one at its place.
 *
 * @param array $more What is different.
 * @return array
 */
function update_open( $more = array() ) {
	$up = GuardNgin_Guard::folder();
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
	$id = 'abcdefghijkl';
	$at = WP_PLUGIN_DIR . '/up-test';
	GuardNgin_Pack::clear( $at );
	mkdir( "$up/$id/old", 0777, true );
	mkdir( $at, 0777, true );
	file_put_contents( "$up/$id/old/x.php", 'old' );
	file_put_contents( "$at/x.php", 'new' );
	$open = $more + array( 'id' => $id, 'token' => hash( 'sha256', 'key' ), 'path' => $at, 'old' => "$up/$id/old", 'bad' => "$up/$id/bad", 'main' => "$at/x.php", 'until' => time() + 60, 'time' => time(), 'data' => array() );
	file_put_contents( GuardNgin_Guard::file( 'open' ), GuardNgin_Guard::HEAD . json_encode( $open ) );
	file_put_contents( "$up/room", 'x' );
	return $open;
}

group( 'update: the guard', static function () {
	$in = static function () {
		return array( (string) @file_get_contents( WP_PLUGIN_DIR . '/up-test/x.php' ), implode( ' ', array_filter( array( 'open', 'back', 'undone', 'done' ), static function ( $n ) {
			return is_file( GuardNgin_Guard::file( $n ) );
		} ) ) );
	};
	$open = update_open();
	same( 'guard: open', $open['id'], GuardNgin_Guard::read( 'open' )['id'] );
	same( 'guard: another update cannot close it', array( false, array( 'new', 'open' ) ), array( GuardNgin_Guard::keep( 'zzzzzzzzzzzz' ), $in() ) );
	same( 'guard: keep', array( true, array( 'new', 'done' ) ), array( GuardNgin_Guard::keep( $open['id'] ), $in() ) );
	same( 'guard: no way back after it', array( true, array( 'new', 'done' ) ), array( GuardNgin_Guard::undo( $open['id'] ), $in() ) );
	$open = update_open();
	same( 'guard: back', array( true, array( 'old', 'undone' ), false ), array( GuardNgin_Guard::undo( $open['id'] ), $in(), is_file( GuardNgin_Guard::folder() . '/room' ) ) );
	same( 'guard: cannot be kept after it', array( false, array( 'old', 'undone' ) ), array( GuardNgin_Guard::keep( $open['id'] ), $in() ) );
	$open = update_open( array( 'data' => array( 'x' => 'y' ) ) );
	same( 'guard: the database is next', array( true, array( 'old', 'back' ) ), array( GuardNgin_Guard::undo( $open['id'] ), $in() ) );
	$open = update_open();
	GuardNgin_Pack::clear( $open['path'] );
	same( 'guard: killed before the new one was there', array( true, array( 'old', 'undone' ) ), array( GuardNgin_Guard::undo( $open['id'] ), $in() ) );
	$open = update_open();
	GuardNgin_Pack::clear( $open['old'] );
	same( 'guard: killed before the old one was away', array( true, array( 'new', 'undone' ) ), array( GuardNgin_Guard::undo( $open['id'] ), $in() ) );
	// Nobody is there any more: the next request brings it back.
	$open = update_open();
	GuardNgin_Guard::release( 'lock' );
	same( 'guard: the next request', array( null, 'old' ), array( GuardNgin_Guard::start(), $in()[0] ) );
	GuardNgin_Guard::release( 'lock' );
	// WordPress updates GuardNgin, shows its maintenance page, and PHP is killed before the update is open.
	$page = ABSPATH . '.maintenance';
	$note = GuardNgin_Guard::folder() . '/note';
	$look = static function ( $upgrading ) use ( $page, $note ) {
		update_open();
		unlink( GuardNgin_Guard::file( 'open' ) );
		file_put_contents( $page, "<?php \$upgrading = $upgrading; ?>" );
		file_put_contents( $note, '1798750000' );
	};
	$look( 1798750000 );
	$other = proc_open( array( PHP_BINARY, '-r', '$h = fopen( $argv[1], "c" ); flock( $h, LOCK_EX ); echo "held"; fgets( STDIN );', GuardNgin_Guard::folder() . '/lock' ), array( array( 'pipe', 'r' ), array( 'pipe', 'w' ) ), $pipes );
	GuardNgin_Guard::release( 'lock' );
	fread( $pipes[1], 4 );
	GuardNgin_Guard::start();
	same( 'guard: the page stays while the request is alive', array( true, true ), array( is_file( $page ), is_file( $note ) ) );
	fwrite( $pipes[0], "\n" );
	proc_close( $other );
	GuardNgin_Guard::start();
	same( 'guard: killed before the update was open, the page goes', false, is_file( $page ) );
	GuardNgin_Guard::release( 'lock' );
	$look( 1798750001 );
	GuardNgin_Guard::release( 'lock' );
	GuardNgin_Guard::start();
	same( 'guard: the page of somebody else stays', true, is_file( $page ) );
	GuardNgin_Guard::release( 'lock' );
	$open = update_open( array( 'page' => 1798750001, 'time' => 1798750010 ) );
	GuardNgin_Guard::keep( $open['id'] );
	GuardNgin_Guard::release( 'lock' );
	GuardNgin_Guard::start();
	same( 'guard: killed after the new version was kept, the page goes too', array( false, array( 'new', 'done' ) ), array( is_file( $page ), $in() ) );
	GuardNgin_Guard::release( 'lock' );
	foreach ( array( array( 'old' => '/etc/x' ), array( 'id' => '../../x' ), array( 'path' => WP_PLUGIN_DIR . '/../x' ), array( 'bad' => WP_CONTENT_DIR . '/guardngin/update/zzzzzzzzzzzz/bad' ) ) as $n => $x ) {
		update_open( $x );
		same( "guard: a wrong file $n is not read", null, GuardNgin_Guard::read( 'open' ) );
	}
	update_open();
	file_put_contents( GuardNgin_Guard::file( 'open' ), 'x' );
	same( 'guard: a broken file', null, GuardNgin_Guard::read( 'open' ) );
	// A page that is not there, and it ends with an error. In a process of its own, because the error is a real one.
	$run  = <<<'RUN'
define( 'ABSPATH', $argv[1] );
define( 'WP_CONTENT_DIR', $argv[1] );
require $argv[2];
$new = ( new ReflectionClass( 'GuardNgin_Guard' ) )->newInstanceWithoutConstructor();
( function () {
	$this->state = array( 'id' => 'x', 'path' => 'y' );
} )->call( $new );
header( 'HTTP/1.1 404 Not Found', true, 404 );
register_shutdown_function( static function () use ( $new ) {
	$new->handle();
	echo '|', http_response_code(), '|', strpos( error_get_last()['message'], 'nobody_knows_this' ) ? 'only that' : error_get_last()['message'];
} );
ob_start();
nobody_knows_this();
RUN;
	$other = proc_open( array( PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', '-r', $run, WP_CONTENT_DIR, GUARDNGIN_DIR . 'includes/guard.php' ), array( array( 'pipe', 'r' ), array( 'pipe', 'w' ) ), $pipes );
	$say   = stream_get_contents( $pipes[1] );
	proc_close( $other );
	same( 'guard: an error on a page that is not there is a 500, without a warning', "\n<!-- guardngin-fatal -->|500|only that", $say );
	// The way back began on the command line and was killed: the old files are back, the database not yet. In a process of its own, once as a
	// request of a visitor and once as the command line.
	$run = <<<'RUN'
define( 'ABSPATH', $argv[1] . '/' );
define( 'WP_CONTENT_DIR', $argv[1] );
require $argv[2];
echo null === GuardNgin_Guard::$data ? 'somebody else' : 'this request';
RUN;
	$web = WP_CONTENT_DIR . '/web/fatal-error-handler.php';
	wp_mkdir_p( dirname( $web ) );
	file_put_contents( dirname( $web ) . '/run.php', "<?php\n" . $run );
	foreach (
		array(
			'a visitor'                              => array( "'fpm-fcgi'", false, 0, 'this request', true ),
			'a visitor, and it was too long ago'     => array( "'fpm-fcgi'", false, 500, 'somebody else', true ),
			'a visitor, and another one did it'      => array( "'fpm-fcgi'", true, 0, 'this request', 'as before' ),
			'the command line, it cannot do it'      => array( 'PHP_SAPI', false, 0, 'this request', false ),
		) as $name => list( $who, $fresh, $age, $does, $want )
	) {
		GuardNgin_Pack::clear( GuardNgin_Guard::folder() );
		update_open( array( 'data' => array( 'x' => 1 ) ) );
		rename( GuardNgin_Guard::file( 'open' ), GuardNgin_Guard::file( 'back' ) );
		touch( GuardNgin_Guard::file( 'back' ), time() - $age );
		$fresh && touch( GuardNgin_Guard::folder() . '/fresh', 1000000000 );
		file_put_contents( $web, str_replace( 'PHP_SAPI', $who, file_get_contents( GUARDNGIN_DIR . 'includes/guard.php' ) ) );
		$say = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( dirname( $web ) . '/run.php' ) . ' ' . escapeshellarg( WP_CONTENT_DIR ) . ' ' . escapeshellarg( $web ) );
		clearstatcache();
		$is = is_file( GuardNgin_Guard::folder() . '/fresh' );
		same( "guard: the old files are back, $name: PHP reads them again", array( $does, $want ), array( $say, $is && 1000000000 === filemtime( GuardNgin_Guard::folder() . '/fresh' ) ? 'as before' : $is ) );
	}
	GuardNgin_Pack::clear( dirname( $web ) );
	$code = file_get_contents( GUARDNGIN_DIR . 'includes/guard.php' );
	preg_match_all( '~GuardNgin_(\w+)~', preg_replace( '~/\*.*?\*/|//[^\n]*~s', '', $code ), $m );
	same( 'guard: needs no other part of GuardNgin', array( 'Guard' ), array_values( array_unique( $m[1] ) ) );
	same( 'guard: is known as ours when GuardNgin is deleted', 1, substr_count( $code, "\tfinal class GuardNgin_Guard" ) );
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/up-test' );
	is_file( WP_CONTENT_DIR . '/fatal-error-handler.php' ) && unlink( WP_CONTENT_DIR . '/fatal-error-handler.php' );
} );

/**
 * A website with real folders, and offers for them.
 *
 * @param array $plugins Folder => name, version, new version, package (default: there is one).
 */
function update_website( $plugins ) {
	$all = array();
	foreach ( $plugins as $slug => $p ) {
		$all[ "$slug/$slug.php" ] = array( $p[0], $p[1], 'org', $p[2] );
		is_dir( WP_PLUGIN_DIR . "/$slug" ) || mkdir( WP_PLUGIN_DIR . "/$slug", 0777, true );
		file_put_contents( WP_PLUGIN_DIR . "/$slug/$slug.php", "<?php\n/*\nPlugin Name: $p[0]\nVersion: $p[1]\n*/\n" );
	}
	holes_site( $all );
	foreach ( $plugins as $slug => $p ) {
		if ( $p[1] === $p[2] ) {
			continue; // Nothing new.
		}
		$GLOBALS['site_options']['_site_transient_update_plugins']->response[ "$slug/$slug.php" ]->package = isset( $p[3] ) ? $p[3] : "https://downloads.wordpress.org/plugin/$slug.zip";
	}
	$GLOBALS['options']['active_plugins']  = array_keys( $all );
	$GLOBALS['options']['timezone_string'] = 'Asia/Kuala_Lumpur';
	// wordpress.org has answered: it knows these plugins, and the new versions came out after that.
	foreach ( $plugins as $slug => $p ) {
		$GLOBALS['options'][ GuardNgin_Holes::OPTION ][ "org/$slug" ] = array( 'time' => time(), 'state' => 'open', 'name' => $p[0], 'version' => $p[1], 'changed' => time() - 100 * DAY_IN_SECONDS );
		// And the installed files are the ones of wordpress.org.
		$GLOBALS['options']['guardngin_update_same'][ "plugin:$slug/$slug.php" ] = array( 'version' => $p[1], 'how' => 'same', 'what' => '', 'time' => time() );
	}
	GuardNgin_Update_Points::forget();
}

/**
 * Nothing stands against closing known holes here: there is a complete backup of yesterday, and PHP has enough
 * memory. The night is known from update_website(). // lane 157
 */
function update_gate() {
	$last = time() - DAY_IN_SECONDS;
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]   = array( 'start' => time() - 2 * DAY_IN_SECONDS );
	$GLOBALS['options']['guardngin_results']['php']['items'] = array( GuardNgin_Tools::item( 'php-memory', 'ok', 'x' ) );
	$GLOBALS['options']['updraft_backup_history']            = array( $last => array_fill_keys( array( 'db', 'plugins', 'themes', 'uploads', 'others' ), 'x.zip' ) + array( 'service' => 'dropbox' ) );
	$GLOBALS['options']['updraft_last_backup']               = array( 'success' => 1, 'backup_time' => $last ); // Nobody can open it from here, and UpdraftPlus says that it is good.
	GuardNgin_Update_Holes::forget();
}

/**
 * The points about updates.
 *
 * lane 157: with the ones about the normal updates, as the check of 1.7.0 puts them in. Until then it has only the ones about known holes.
 *
 * @return array Id => item.
 */
function update_points() {
	GuardNgin_Update_Plan::look();
	$all = array();
	foreach ( array_filter( GuardNgin_Check_Updates::compare() ) as $i ) {
		$kind = array( 'updates-plugins' => 'plugin', 'updates-themes' => 'theme' );
		$all  = array_merge( $all, isset( $kind[ $i['id'] ] ) ? GuardNgin_Update_Points::offers( $kind[ $i['id'] ], $i ) : array( $i ) );
	}
	$all = array_merge( $all, GuardNgin_Update_Points::more(), GuardNgin_Check_Updates::holes() );
	return array_column( array_filter( $all ), null, 'id' );
}

group( 'update: the database step inside the update', static function () {
	foreach (
		array(
			'plenty'                     => array( 55, 190, 10, 2 ),
			'slow pages'                 => array( 54, 190, 45, 2 ),
			'slow pages, slow database'  => array( 30, 190, 45, 10 ),
			'not worth it'               => array( 0, 100, 25, 5 ),
			'nothing left'               => array( 0, -5, 0, 0 ),
		) as $name => list( $want, $left, $need, $copied )
	) {
		same( "inside: seconds, $name", $want, GuardNgin_Window::seconds( $left, $need, $copied ) );
	}
	$GLOBALS['options'] = array();
	defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
	defined( 'ARRAY_N' ) || define( 'ARRAY_N', 'ARRAY_N' );
	$db              = $GLOBALS['wpdb'];
	$GLOBALS['wpdb'] = new class() {
		public $base_prefix = 'wp_';
		public $options     = 'wp_options';
		public $asked       = array();
		public $good        = true;
		public function query( $sql ) {
			$this->asked[] = $sql;
			return $this->good || false === strpos( $sql, 'DELETE FROM `wp_options`' ) ? 1 : false;
		}
		public function prepare( $sql ) {
			return $sql;
		}
		public function esc_like( $x ) {
			return $x;
		}
		public function get_results() {
			return array();
		}
		public function get_row( $sql ) {
			return array( 'x', "CREATE TABLE `x` ( a )" );
		}
	};
	$ask = static function ( $body, $time = 240 ) {
		update_open( array( 'until' => time() + $time, 'kind' => 'plugin', 'name' => 'elementor/elementor.php', 'title' => 'Elementor', 'active' => true, 'data' => array( 'options' => 'wp_options', 'copies' => array( 'wp_options' => 'wp_gnup_0' ), 'before' => array() ) ) );
		$GLOBALS['server'] = static function ( $url, $args ) use ( $body ) {
			$GLOBALS['inside'] = array( $url, $args );
			return array( 'code' => 200, 'headers' => array(), 'body' => $body );
		};
		$r = GuardNgin_Window::work( 5 );
		return array( $r['how'], $r['why'] );
	};
	same( 'inside: done', array( 'done', '' ), $ask( 'x{"guardngin":"abcdefghijkl","how":"done","why":""}' ) );
	same( 'inside: it is asked with the key, and gets its time', array( 1, 'fresh', true, 65 ), array( preg_match( '~[?&]guardngin_step=55\b~', $GLOBALS['inside'][0] ), $GLOBALS['inside'][1]['headers']['X-GuardNgin-Step'], isset( $GLOBALS['inside'][1]['headers']['X-GuardNgin-Token'] ), $GLOBALS['inside'][1]['timeout'] ) );
	same( 'inside: not a look, that would switch the work off', false, strpos( $GLOBALS['inside'][0], 'guardngin_look' ) );
	same( 'inside: nothing to do', array( 'none', '' ), $ask( '{"guardngin":"abcdefghijkl","how":"none","why":""}' ) );
	same( 'inside: an error', array( 'error', 'it ended with an error: x' ), $ask( '{"guardngin":"abcdefghijkl","how":"error","why":"it ended with an error: x"}' ) );
	same( 'inside: a fatal error', 'error', $ask( 'half a page<!-- guardngin-fatal -->' )[0] );
	same( 'inside: nothing was put back so far', array(), $GLOBALS['wpdb']->asked );
	same( 'inside: too long', array( 'later', '' ), $ask( '{"guardngin":"abcdefghijkl","how":"later","why":""}' ) );
	same( 'inside: another page, or stopped by the server', array( 'later', 'later', 'later' ), array( $ask( '<html>504</html>' )[0], $ask( '' )[0], $ask( '{"guardngin":"zzzzzzzzzzzz","how":"done","why":""}' )[0] ) );
	same( 'inside: too long, then the data are as before', 4, count( preg_grep( '~^DELETE FROM `wp_options` WHERE~', $GLOBALS['wpdb']->asked ) ) );
	$GLOBALS['wpdb']->good = false;
	same( 'inside: they cannot be put back', array( 'error', 'the tables could not be put back' ), $ask( '' ) );
	$GLOBALS['inside'] = null;
	same( 'inside: no time for it, so nobody is asked', array( array( 'left', '' ), null ), array( $ask( '', 60 ), $GLOBALS['inside'] ) );
	$GLOBALS['server'] = null;
	$GLOBALS['wpdb']   = $db;

	// The older version cannot read the new data: no button for it.
	$l = array( 'kind' => 'plugin', 'name' => 'elementor/elementor.php', 'from' => '4.4.0', 'to' => '4.4.6' );
	update_option( 'elementor_version', '4.4.0' );
	$was = GuardNgin_Update_Undo::changed( $l );
	update_option( 'elementor_version', '4.4.6' );
	same( 'undo: not after the step', array( false, true, false ), array( $was, GuardNgin_Update_Undo::changed( $l ), GuardNgin_Update_Undo::changed( array( 'name' => 'x/x.php' ) + $l ) ) );
} );

group( 'update: the new version switched itself off, and somebody switches another plugin off in the same moment', static function () {
	$db   = $GLOBALS['wpdb'];
	$back = static function ( $other ) {
		$GLOBALS['wpdb'] = new class( $other ) extends Fake_Db {
			/** @var string */
			private $other;
			public function __construct( $other ) {
				$this->other = $other;
			}
			public function query( $q ) {
				if ( is_array( $q ) && isset( $q[1][1] ) && 'active_plugins' === $q[1][1] ) {
					// Another request, a moment before the list is written.
					$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( $this->other ) ) );
				}
				return parent::query( $q );
			}
		};
		$GLOBALS['options'] = array( 'active_plugins' => array( 'guardngin/guardngin.php', 'one/one.php', 'two/two.php' ) );
		$open               = update_open( array( 'kind' => 'plugin', 'name' => 'up-test/x.php', 'title' => 'Test', 'from' => '1.0', 'to' => '2.0', 'by' => 'person', 'active' => true, 'core' => false ) );
		GuardNgin_Guard::undo( $open['id'] );
		GuardNgin_Window::settle( 'the new version switched itself off' );
		return $GLOBALS['options']['active_plugins'];
	};
	same( 'list: nobody else is there', array( 'guardngin/guardngin.php', 'one/one.php', 'two/two.php', 'up-test/x.php' ), $back( '' ) );
	same( 'list: the other one stays off', array( 'guardngin/guardngin.php', 'one/one.php', 'up-test/x.php' ), $back( 'two/two.php' ) );
	same( 'list: also GuardNgin itself, and the old version still comes back', array( 'one/one.php', 'two/two.php', 'up-test/x.php' ), $back( 'guardngin/guardngin.php' ) );
	$GLOBALS['wpdb']    = $db;
	$GLOBALS['options'] = array();
} );

group( 'update: WordPress installs GuardNgin, and its page goes away last', static function () {
	$page = ABSPATH . '.maintenance';
	$got  = array();
	foreach ( array( 'the end of the request' => 1798750000, 'the page of somebody else' => 1798750001 ) as $name => $upgrading ) {
		$GLOBALS['options'] = array();
		$GLOBALS['hooks']   = array();
		file_put_contents( $page, "<?php \$upgrading = $upgrading; ?>" );
		$open = update_open( array( 'kind' => 'plugin', 'name' => 'guardngin/guardngin.php', 'title' => 'GuardNgin', 'from' => '1.7.0', 'to' => '1.7.1', 'by' => 'wordpress', 'active' => false, 'core' => false, 'page' => 1798750000 ) );
		file_put_contents( GuardNgin_Window::guard(), '<?php // GuardNgin: the way back while a plugin or theme is updated.' );
		GuardNgin_Window::keep();
		$is    = static function () {
			clearstatcache();
			return array( is_file( GuardNgin_Window::guard() ), null !== GuardNgin_Guard::read( 'done' ) );
		};
		$one   = array( $is(), count( GuardNgin_Window::log() ) );
		GuardNgin_Window::finish();
		$got[ $name ] = array_merge( $one, array( $is(), is_file( $page ), has_action( 'shutdown' ) ) );
	}
	same( 'page: the guard stays until WordPress is ready, and does not wait for the page of somebody else', array( 'the end of the request' => array( array( true, true ), 1, array( false, false ), true, true ), 'the page of somebody else' => array( array( false, false ), 1, array( false, false ), true, false ) ), $got );
	unlink( $page );
	$GLOBALS['options'] = array();
	$GLOBALS['hooks']   = array();
} );

group( 'update: the door for a new version', static function () {
	if ( ! class_exists( 'Plugin_Upgrader', false ) ) {
		// What WordPress asks on its way, in its order. $GLOBALS['upgrade']: what bulk_upgrade() gives back for a plugin, or null = as the last filter says.
		eval( 'class WP_Ajax_Upgrader_Skin { public $e; public function get_errors() { return $this->e ? $this->e : new WP_Error(); } }
			class Plugin_Upgrader {
				private $skin;
				public function __construct( $skin ) { $this->skin = $skin; }
				public function bulk_upgrade( $names, $args ) {
					echo "noise";
					$out = array();
					foreach ( array_merge( array( "other/other.php" ), $names ) as $name ) {
						$extra = apply_filters( "upgrader_package_options", array( "hook_extra" => array( "plugin" => $name, "temp_backup" => array( 1 ) ) ) )["hook_extra"];
						$file  = apply_filters( "upgrader_pre_download", false, "https://x", $this, $extra );
						$from  = apply_filters( "upgrader_source_selection", "/tmp/$name/", "", $this, $extra );
						$GLOBALS["upgraded"][ $name ] = array( isset( $extra["temp_backup"] ), $file, is_wp_error( $from ) ? "stopped" : $from );
						$this->skin->e = is_wp_error( $from ) ? $from : ( $GLOBALS["upgrade"] instanceof WP_Error ? $GLOBALS["upgrade"] : null );
						$out[ $name ]  = $this->skin->e || false === $GLOBALS["upgrade"] ? false : array( "destination" => "x" );
					}
					return $out;
				}
			}' );
	}
	$go = static function ( $upgrade, $last = null ) {
		$GLOBALS['upgrade']  = $upgrade;
		$GLOBALS['upgraded'] = array();
		ob_start();
		$why = GuardNgin_Install::update( 'plugin', 'one/one.php', '/new.zip', $last ? $last : static function ( $source ) {
			return $source;
		} );
		return array( $why, ob_get_clean() );
	};
	$GLOBALS['hooks'] = array();
	same( 'door: it works, and WordPress says nothing on the page', array( '', '' ), $go( null ) );
	same( 'door: our zip and no second backup, only for this one plugin', array( 'other/other.php' => array( true, false, '/tmp/other/other.php/' ), 'one/one.php' => array( false, '/new.zip', '/tmp/one/one.php/' ) ), $GLOBALS['upgraded'] );
	same( 'door: no filter stays', array(), array_filter( array_map( static function ( $h ) {
		return array_filter( $h );
	}, $GLOBALS['hooks'] ) ) );
	same( 'door: what the caller finds in the new folder stops it', array( 'the old folder cannot be moved', '' ), $go( null, static function () {
		return new WP_Error( 'guardngin_move', 'the old folder cannot be moved.' );
	} ) );
	same( 'door: the reason of WordPress', 'Could not copy file. one.php', $go( new WP_Error( 'copy_failed', 'Could not copy file. ' . ABSPATH . 'wp-content/one.php' ) )[0] );
	same( 'door: the reason in the data', 'This needs PHP 9', $go( new WP_Error( 'x', 'The package could not be installed.', 'This needs PHP 9.' ) )[0] );
	same( 'door: no reason', 'WordPress could not install it', $go( false )[0] );
	$GLOBALS['hooks'] = array();
} );

group( 'update: nobody rests while the website is closed', static function () {
	// join 1517
	$GLOBALS['options'] = array();
	$GLOBALS['server']  = static function () {
		$GLOBALS['slept'] += 4;
		return array( 'code' => 200, 'headers' => array(), 'body' => '<html><body>' . str_repeat( 'Hello ', 50 ) . '</body></html>' );
	};
	$ask = static function ( $own, $closed ) {
		rested();
		GuardNgin_Tools::get( home_url( '/?guardngin=1' ), array( 'timeout' => 15 ) );
		GuardNgin_Pace::closed( $closed );
		$from = $GLOBALS['slept'];
		for ( $n = 0; $n < 3; $n++ ) {
			GuardNgin_Tools::get( home_url( '/?guardngin=1' ), array( 'timeout' => 15 ) + ( $own ? array( 'own_time' => true ) : array() ) );
		}
		GuardNgin_Pace::closed( false );
		return array( round( $GLOBALS['slept'] - $from ), round( GuardNgin_Pace::wait() ) );
	};
	same( 'closed: the control, a rest before each page', array( 24.0, 4.0 ), $ask( false, false ) );
	same( 'closed: no rest, and all of them come after it', array( 12.0, 16.0 ), $ask( false, true ) );
	same( 'own time: the same without closed()', array( 12.0, 16.0 ), $ask( true, false ) );
	// The page before gave no answer, a long rest has begun, and PHP has used all its time. Each one is asked all the same, with all of its seconds.
	$all = static function ( $own ) {
		rested();
		$GLOBALS['options'][ GuardNgin_Pace::OPTION ] = array( 8, 8, 8 );
		$from                = GuardNgin_Job::$from;
		GuardNgin_Job::$from = GuardNgin_Rules::now() - 25;
		GuardNgin_Pace::answered( 30, true );
		$long = GuardNgin_Pace::is_long();
		$time = array();
		$old  = $GLOBALS['server'];
		$GLOBALS['server'] = static function ( $url, $args ) use ( &$time ) {
			$time[] = $args['timeout'];
			return array( 'code' => 200, 'headers' => array(), 'body' => '<html><body><link rel="stylesheet" href="' . home_url( '/wp-content/cache/a.css' ) . '">' . str_repeat( 'Hello ', 50 ) . '</body></html>' );
		};
		$r = $own ? GuardNgin_Update_Pages::look( 'home', home_url( '/' ), array(), 30 ) : GuardNgin_Tools::get( home_url( '/?guardngin=1' ), array( 'timeout' => 30 ) );
		$GLOBALS['server']   = $old;
		GuardNgin_Job::$from = $from;
		return array( $long, $r['code'], count( $time ), $time ? $time[0] : 0 );
	};
	same( 'own time: the control, another question is not asked', array( true, 0, 0, 0 ), $all( false ) );
	same( 'own time: the page after an update and its file are asked', array( true, 200, 2, 30 ), $all( true ) );
	$GLOBALS['options'] = array();
	// From open() to the end, good or bad.
	$free = new ReflectionProperty( 'GuardNgin_Pace', 'free' );
	PHP_VERSION_ID < 80100 && $free->setAccessible( true );
	$is = array();
	foreach ( array( 'keep', 'back' ) as $end ) {
		update_open( array( 'kind' => 'plugin', 'name' => 'up-test/x.php', 'title' => 'Test', 'from' => '1.0', 'to' => '2.0', 'by' => 'person', 'active' => false, 'core' => false ) );
		GuardNgin_Pace::closed( true );
		'keep' === $end ? GuardNgin_Window::keep() : GuardNgin_Window::back( 'x' );
		$is[ $end ] = $free->getValue();
	}
	same( 'closed: open again, and the rests are back', array( 'keep' => false, 'back' => false ), $is );
	$code = file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-window.php' );
	same( 'closed: open() says it before its first question', true, strpos( $code, 'GuardNgin_Pace::closed( true )' ) < strpos( $code, 'self::prove( $state )' ) );
	$GLOBALS['server']  = null;
	$GLOBALS['options'] = array();
	rested();
} );

group( 'update: a database step that did not work is not tried every night', static function () {
	$end = static function ( $kind, $why ) {
		$GLOBALS['options'] = array();
		$open = update_open( array( 'kind' => $kind, 'name' => 'elementor/elementor.php', 'title' => 'Elementor', 'from' => '4.4.0', 'to' => '4.4.6', 'by' => 'night', 'active' => false, 'core' => false ) );
		GuardNgin_Guard::undo( $open['id'] );
		GuardNgin_Window::settle( $why );
		return array( GuardNgin_Window::log()[ $open['id'] ]['result'], null !== GuardNgin_Update::is_bad( $kind, 'elementor/elementor.php', '4.4.6' ) );
	};
	same( 'step: put back, and it was the step', array( 'back', true ), $end( 'step', 'the home page ends with a PHP error' ) );
	same( 'step: PHP was killed, that can be the server', array( 'back', false ), $end( 'step', null ) );
	$GLOBALS['options'] = array();
	$x = array( 'kind' => 'plugin', 'name' => 'elementor/elementor.php', 'to' => '4.4.6' );
	$f = new ReflectionMethod( 'GuardNgin_Update', 'was_killed' );
	PHP_VERSION_ID < 80100 && $f->setAccessible( true );
	$got = array( $f->invoke( null, $x ) );
	GuardNgin_Update::ended( 'a', $x + array( 'title' => 'Elementor', 'from' => '4.4.0', 'result' => 'back', 'why' => 'PHP was stopped in the middle', 'killed' => true, 'by' => 'night', 'start' => time(), 'hole' => false, 'undo' => false, 'data' => '' ) );
	$got[] = $f->invoke( null, $x );
	$got[] = $f->invoke( null, array( 'to' => '4.4.7' ) + $x );
	same( 'inside: not a second time after a kill, but in the next version', array( false, true, false ), $got );
} );

group( 'update: a new version every week', static function () {
	update_website( array( 'up-week' => array( 'Weekly', '1.0', '1.1' ) ) );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'auto' => 1, 'since' => time(), 'backed' => time(), 'common' => 0 );
	$key  = 'plugin:up-week/up-week.php';
	$how  = static function () {
		return array_column( GuardNgin_Update_Plan::all(), 'how', 'folder' )['up-week'];
	};
	$days = static function ( $n ) use ( $key ) {
		// So many days go by.
		$seen                  = get_option( GuardNgin_Update_Plan::SEEN );
		$seen[ $key ]['time'] -= $n * DAY_IN_SECONDS;
		update_option( GuardNgin_Update_Plan::SEEN, $seen );
		GuardNgin_Update_Plan::look();
	};
	GuardNgin_Update_Plan::look();
	$got = array();
	for ( $week = 1; $week <= 4; $week++ ) {
		$days( 6 );
		$got[] = $how();
		$GLOBALS['site_options']['_site_transient_update_plugins']->response['up-week/up-week.php']->new_version = '1.' . ( $week + 1 );
		GuardNgin_Update_Plan::look();
	}
	same( 'weekly: never seven days old', array( 'wait', 'wait', 'wait', 'wait' ), $got );
	$days( 6 );
	$got = array( $how() );
	$days( 1 );
	same( 'weekly: also after a month the newest one waits for seven days', array( 'wait', 'auto' ), array( $got[0], $how() ) );
	same( 'weekly: it is the newest one', '1.5', GuardNgin_Update_Plan::next()['to'] );
	// A switch of a trial, from a version before 1.7.0.
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'on' => 1, 'since' => time(), 'common' => 0 );
	same( 'switch: an old one counts no more, and nobody has touched the new one', true, GuardNgin_Update_Plan::is_on() );
	GuardNgin_Update_Plan::turn( true );
	$got = array( GuardNgin_Update_Plan::is_on(), isset( get_option( GuardNgin_Update_Plan::OPTION )['on'] ), get_option( GuardNgin_Update_Plan::OPTION )['common'] );
	GuardNgin_Update_Plan::turn( false );
	same( 'switch: on and off', array( true, false, 0, false ), array_merge( $got, array( GuardNgin_Update_Plan::is_on() ) ) );
} );

group( 'update: where it comes from, the same number again, and the plugins around it', static function () {
	$how = static function ( $folder, $what = 'how' ) {
		return array_column( GuardNgin_Update_Plan::all(), $what, 'folder' )[ $folder ];
	};
	$on  = static function () {
		$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'auto' => 1, 'since' => time(), 'backed' => time(), 'common' => 0 );
		foreach ( array( 'plugin:up-a/up-a.php' => '1.1', 'plugin:up-b/up-b.php' => '1.1', 'plugin:up-c/up-c.php' => '1.1' ) as $key => $to ) {
			$GLOBALS['options'][ GuardNgin_Update_Plan::SEEN ][ $key ] = array( 'version' => $to, 'time' => time() - 10 * DAY_IN_SECONDS );
		}
	};
	$box = static function ( $slug, $more = array() ) {
		foreach ( $more as $k => $v ) {
			$GLOBALS['site_options']['_site_transient_update_plugins']->response[ "$slug/$slug.php" ]->$k = $v;
		}
	};
	update_website( array( 'up-a' => array( 'A', '1.0', '1.1' ), 'up-b' => array( 'B', '1.0', '1.1', 'https://maker.example.org/b.zip' ), 'up-c' => array( 'C', '1.0', '1.1' ) ) );
	$on();
	same( 'source: only wordpress.org by itself', array( 'auto', 'click' ), array( $how( 'up-a' ), $how( 'up-b' ) ) );
	$box( 'up-c', array( 'id' => 'maker.example.org/c' ) );
	same( 'source: a package of wordpress.org, but another plugin offers it', 'click', $how( 'up-c' ) );
	foreach ( array( 'https://downloads.wordpress.org.example.org/a.zip', 'http://downloads.wordpress.org/a.zip', 'https://example.org/?https://downloads.wordpress.org/a.zip' ) as $url ) {
		$box( 'up-a', array( 'package' => $url ) );
		same( "source: $url", 'click', $how( 'up-a' ) );
	}
	$box( 'up-a', array( 'package' => 'https://downloads.wordpress.org/plugin/up-a.1.1.zip' ) );
	$org = &$GLOBALS['options'][ GuardNgin_Holes::OPTION ]['org/up-a'];
	$was = $org;
	$org = array( 'time' => time(), 'state' => 'closed' );
	same( 'source: closed on wordpress.org', 'click', $how( 'up-a' ) );
	$org = array( 'time' => time() - 20 * DAY_IN_SECONDS ) + $was;
	same( 'source: the answer is too old', 'wait', $how( 'up-a' ) );
	unset( $GLOBALS['options'][ GuardNgin_Holes::OPTION ]['org/up-a'] );
	same( 'source: never asked', 'wait', $how( 'up-a' ) );

	// The same number a second time.
	unset( $org );
	$GLOBALS['options'][ GuardNgin_Holes::OPTION ]['org/up-a'] = array( 'version' => '1.1', 'changed' => time() - 9 * DAY_IN_SECONDS ) + $was;
	same( 'again: nine days old', 'auto', $how( 'up-a' ) );
	GuardNgin_Update::never( array( 'kind' => 'plugin', 'name' => 'up-a/up-a.php', 'to' => '1.1' ), 'white' );
	$GLOBALS['options'][ GuardNgin_Update::BAD ]['plugin:up-a/up-a.php']['time'] = time() - 8 * DAY_IN_SECONDS;
	same( 'again: it did not work', 'bad', $how( 'up-a' ) );
	$GLOBALS['options'][ GuardNgin_Holes::OPTION ]['org/up-a']['changed'] = time() - DAY_IN_SECONDS;
	same( 'again: changed on wordpress.org after that, so its days begin again', 'wait', $how( 'up-a' ) );
	$GLOBALS['options'][ GuardNgin_Holes::OPTION ]['org/up-a']['changed'] = time() - 7 * DAY_IN_SECONDS - 60;
	same( 'again: and then it is tried again', 'auto', $how( 'up-a' ) );

	// Another package under the same number.
	$x                       = array( 'kind' => 'plugin', 'name' => 'up-a/up-a.php', 'to' => '1.1', 'hole' => false );
	$GLOBALS['heads']        = array();
	$GLOBALS['sizes']        = array( 'https://downloads.wordpress.org/plugin/up-a.1.1.zip' => 5000 );
	GuardNgin_Update_Plan::look();
	same( 'package: its size is kept, and only wordpress.org is asked', array( 5000, false ), array( GuardNgin_Update_Plan::noted( $x, 'size' ), in_array( 'https://maker.example.org/b.zip', $GLOBALS['heads'], true ) ) );
	$GLOBALS['heads'] = array();
	GuardNgin_Update_Plan::look();
	same( 'package: not asked again', false, in_array( 'https://downloads.wordpress.org/plugin/up-a.1.1.zip', $GLOBALS['heads'], true ) );
	same( 'package: the same one', array( true, 'auto' ), array( GuardNgin_Update_Plan::same_package( $x, 5000 ), $how( 'up-a' ) ) );
	same( 'package: another one, its days begin again', array( false, 'wait' ), array( GuardNgin_Update_Plan::same_package( $x, 5001 ), $how( 'up-a' ) ) );
	GuardNgin_Update_Plan::look();
	same( 'package: also on the next day', array( 'wait', 5001 ), array( $how( 'up-a' ), GuardNgin_Update_Plan::noted( $x, 'size' ) ) );
	same( 'package: a known hole does not wait', true, GuardNgin_Update_Plan::same_package( array( 'hole' => true ) + $x, 5002 ) );
	$GLOBALS['sizes'] = array();

	// The plugins around it.
	$head = static function ( $more ) {
		return "<?php\n/**\n * Plugin Name: A\n" . $more . " */\n";
	};
	foreach (
		array(
			'nothing said'                 => array( '', '', '' ),
			'needs one that is on'         => array( " * Requires Plugins: up-b, up-c\n", '', '' ),
			'needs one that is not here'   => array( " * Requires Plugins: up-b, woocommerce\n", '', 'version 1.1 needs another plugin that is not switched on here: woocommerce' ),
			'no shop, so nothing to say'   => array( " * WC requires at least: 12.0\n", '', '' ),
			'fits this WooCommerce'        => array( " * WC requires at least: 9.0\n * WC tested up to: 11.2\n", '11.4.2', '' ),
			'needs a newer WooCommerce'    => array( " * WC requires at least: 12.0\n", '11.4.2', 'version 1.1 needs WooCommerce 12.0, this shop has 11.4.2' ),
			'made for an older WooCommerce' => array( " * WC tested up to: 10.9\n", '11.4.2', 'version 1.1 was tested by its maker only up to WooCommerce 10.9, this shop has 11.4.2' ),
			'last line of the comment'     => array( " * WC tested up to: 10.9 */ ?>\n", '11.4.2', 'version 1.1 was tested by its maker only up to WooCommerce 10.9, this shop has 11.4.2' ),
		) as $name => list( $lines, $shop, $want )
	) {
		same( "around it: $name", $want, GuardNgin_Update::reads( $head( $lines ), '1.1', $shop, 'up-a' ) );
	}
	$box( 'up-a', array( 'requires_plugins' => array( 'woocommerce' ) ) );
	same( 'around it: said in the offer', array( 'click', 'version 1.1 needs another plugin that is not switched on here: woocommerce' ), array( $how( 'up-a' ), $how( 'up-a', 'why' ) ) );
	$box( 'up-a', array( 'requires_plugins' => array() ) );
	unset( $GLOBALS['options'][ GuardNgin_Update_Plan::SEEN ]['plugin:up-a/up-a.php']['again'] );
	same( 'around it: nothing said, so by itself', 'auto', $how( 'up-a' ) );
	GuardNgin_Update_Plan::told( $x, 'version 1.1 needs more' );
	GuardNgin_Update_Plan::look();
	same( 'around it: read from the package, and kept', array( 'click', 'version 1.1 needs more' ), array( $how( 'up-a' ), $how( 'up-a', 'why' ) ) );
	$GLOBALS['options']['active_plugins'] = array( 'up-a/up-a.php' );
	same( 'around it: other plugins are on now, so it is read again', 'auto', $how( 'up-a' ) );

	// WooCommerce itself.
	update_website( array( 'woocommerce' => array( 'WooCommerce', '11.4.2', '12.0.0' ), 'up-pay' => array( 'Pay', '1.0', '1.0' ), 'up-old' => array( 'Old Pay', '1.0', '1.0' ) ) );
	foreach ( array( 'up-pay' => '12.1', 'up-old' => '11.9' ) as $slug => $most ) {
		file_put_contents( WP_PLUGIN_DIR . "/$slug/$slug.php", "<?php\n/*\nPlugin Name: $slug\nVersion: 1.0\nWC tested up to: $most\n*/\n" );
	}
	same( 'WooCommerce: the plugins that are not ready for it', array( 'click', 'these plugins were not tested with WooCommerce 12 by their makers: Old Pay' ), array( $how( 'woocommerce' ), $how( 'woocommerce', 'why' ) ) );

	// One file, no folder.
	update_website( array( 'up-a' => array( 'A', '1.0', '1.0' ) ) );
	file_put_contents( WP_PLUGIN_DIR . '/up-one.php', "<?php\n/*\nPlugin Name: One\nVersion: 1.7.1\n*/\n" );
	$GLOBALS['plugins']['up-one.php'] = array( 'Name' => 'One', 'Version' => '1.7.1', 'UpdateURI' => '', 'PluginURI' => '' );
	$GLOBALS['site_options']['_site_transient_update_plugins']->response['up-one.php'] = (object) array( 'id' => 'w.org/plugins/up-one', 'slug' => 'up-one', 'new_version' => '1.7.2', 'package' => 'https://downloads.wordpress.org/plugin/up-one.zip' );
	$one = update_points()['updates-plugins'];
	same( 'one file: it is in the list, with the reason and without a button', array( 'ask', 'Plugin updates: 1', array(), true ), array( $one['status'], $one['title'], $one['update'], false !== strpos( $one['detail'], 'One 1.7.1 > 1.7.2. Why not by itself: it is one file without a folder' ) ) );
	unlink( WP_PLUGIN_DIR . '/up-one.php' );
	foreach ( array( 'up-a', 'up-b', 'up-c', 'up-pay', 'up-old', 'woocommerce' ) as $slug ) {
		GuardNgin_Pack::clear( WP_PLUGIN_DIR . "/$slug" );
	}
} );

/**
 * What wordpress.org says about the files of a version.
 *
 * @param string $slug    Plugin.
 * @param string $version Version.
 * @param array  $files   Name => content. Null = it has no list.
 */
function update_list( $slug, $version, $files ) {
	$sums = array();
	foreach ( (array) $files as $name => $text ) {
		$sums[ $name ] = array( 'md5' => is_array( $text ) ? array_map( 'md5', $text ) : md5( $text ), 'sha256' => 'x' );
	}
	$GLOBALS['http'][ "https://downloads.wordpress.org/plugin-checksums/$slug/$version.json" ] = null === $files ? array( 404, '', '' ) : array( 200, '', json_encode( array( 'plugin' => $slug, 'version' => $version, 'files' => $sums ) ) );
}

group( 'update: are the installed files the ones of wordpress.org?', static function () {
	$keep             = isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null;
	$http             = isset( $GLOBALS['http'] ) ? $GLOBALS['http'] : array();
	$file             = 'up-gal/up-gal.php';
	$dir              = WP_PLUGIN_DIR . '/up-gal';
	$on               = static function ( $files ) use ( $dir ) {
		GuardNgin_Pack::clear( $dir );
		update_website( array( 'up-gal' => array( 'Gallery', '1.0', '1.0.1' ) ) );
		$GLOBALS['server'] = null; // The answers are in $GLOBALS['http'].
		foreach ( $files as $name => $text ) {
			wp_mkdir_p( dirname( "$dir/$name" ) );
			file_put_contents( "$dir/$name", $text );
		}
		unset( $GLOBALS['options']['guardngin_update_same'], $GLOBALS['options'][ GuardNgin_Update::BAD ] );
		$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'auto' => 1, 'since' => time(), 'backed' => time(), 'common' => 0 );
		$GLOBALS['options'][ GuardNgin_Update_Plan::SEEN ]["plugin:up-gal/up-gal.php"] = array( 'version' => '1.0.1', 'time' => time() - 10 * DAY_IN_SECONDS );
	};
	$row              = static function () {
		$x = GuardNgin_Update_Plan::all()[0];
		return array( $x['how'], $x['source'], $x['what'] );
	};
	$main             = "<?php\n/*\nPlugin Name: Gallery\nVersion: 1.0\n*/\n";
	$real             = array( 'up-gal.php' => $main, 'inc/a.php' => '<?php // a', 'x.js' => 'x', 'x.css' => 'a{}', 'readme.txt' => 'old', 'icon.png' => 'png', 'de.mo' => 'de' );
	foreach (
		array(
			'the real one'                      => array( 'auto', 'home', '', $real ),
			'another readme, no picture'        => array( 'auto', 'home', '', array_diff_key( array( 'readme.txt' => 'new' ) + $real, array( 'icon.png' => 1 ) ) ),
			'one more picture'                  => array( 'auto', 'home', '', $real + array( 'more.png' => 'png' ) ),
			'a private plugin, the same folder' => array( 'click', 'changed', 'up-gal.php, inc/a.php, x.js and 1 more', array( 'up-gal.php' => $main . '// ours', 'de.mo' => 'de' ) ),
			'a changed program'                 => array( 'click', 'changed', 'inc/a.php', array( 'inc/a.php' => '<?php // b' ) + $real ),
			'a changed style'                   => array( 'click', 'changed', 'x.css', array( 'x.css' => 'b{}' ) + $real ),
			'a changed script'                  => array( 'click', 'changed', 'x.js', array( 'x.js' => 'y' ) + $real ),
			'one more program'                  => array( 'click', 'changed', 'inc/own.php', $real + array( 'inc/own.php' => '<?php' ) ),
			'one more style'                    => array( 'click', 'changed', 'own.css', $real + array( 'own.css' => 'a{}' ) ),
			'another licence and changelog'     => array( 'auto', 'home', '', array( 'license.html' => 'new', 'CHANGELOG.md' => 'new', 'readme-de.txt' => 'new' ) + $real ),
			'a program with the name of a readme' => array( 'click', 'changed', 'readme.php', array( 'readme.php' => '<?php // b' ) + $real ),
			'a licence without an ending'       => array( 'click', 'changed', 'LICENSE', array( 'LICENSE' => 'new' ) + $real ),
			'a translation of somebody'         => array( 'click', 'changed', 'ms_MY.mo', $real + array( 'ms_MY.mo' => 'ms' ) ),
		) as $name => list( $how, $source, $what, $files )
	) {
		$on( $files );
		update_list( 'up-gal', '1.0', $real + array_map( static function () {
			return 'old';
		}, array_diff_key( array_intersect_key( $files, array_flip( array( 'license.html', 'CHANGELOG.md', 'readme-de.txt', 'readme.php', 'LICENSE' ) ) ), $real ) ) );
		same( "files: $name, nobody has compared it", array( 'wait', 'unasked', '' ), $row() );
		same( "files: $name, compared", array( true, $how, $source, $what ), array_merge( array( GuardNgin_Update_Same::round() ), $row() ) );
		same( "files: $name, not again tonight", false, GuardNgin_Update_Same::round() );
	}
	$on( $real );
	update_list( 'up-gal', '1.0', null );
	same( 'files: wordpress.org has no list of this version', array( true, 'click', 'unlisted', '' ), array_merge( array( GuardNgin_Update_Same::round() ), $row() ) );
	same( 'files: the point says why', true, (bool) strpos( update_points()['updates-plugins']['detail'], 'wordpress.org has no list of the files of this version' ) );
	$on( $real );
	unset( $GLOBALS['http']['https://downloads.wordpress.org/plugin-checksums/up-gal/1.0.json'] );
	same( 'files: no answer, so it waits, and is not asked all night', array( true, 'wait', 'unasked', '', false ), array_merge( array( GuardNgin_Update_Same::round() ), $row(), array( GuardNgin_Update_Same::round() ) ) );
	same( 'files: nothing in that says who asks', GuardNgin_Holes::AGENT, $GLOBALS['last_args']['user-agent'] );
	update_list( 'up-gal', '1.0', array( 'x.js' => array( 'other', 'x' ) ) + $real );
	unset( $GLOBALS['options']['guardngin_update_same'] );
	GuardNgin_Update_Same::round();
	same( 'files: one version was put out twice, both count', 'home', $row()[1] );
	$GLOBALS['options']['guardngin_update_same']["plugin:$file"]['time'] -= 4 * DAY_IN_SECONDS;
	same( 'files: an old answer does not count', 'unasked', $row()[1] );

	// It was changed, and then repaired by hand.
	$kept = static function ( $less ) {
		$GLOBALS['options']['guardngin_update_same']['plugin:up-gal/up-gal.php']['time'] = time() - $less;
	};
	$list = 'https://downloads.wordpress.org/plugin-checksums/up-gal/1.0.json';
	$on( array( 'inc/a.php' => '<?php // b', 'notes.txt' => 'of our team' ) + $real );
	update_list( 'up-gal', '1.0', $real );
	GuardNgin_Update_Same::round();
	same( 'repaired: it was changed', array( 'click', 'changed', 'inc/a.php' ), $row() );
	file_put_contents( "$dir/inc/a.php", '<?php // a' );
	touch( "$dir/inc/a.php", 1000000000 ); // With the time of the package, as many programs write it.
	$kept( 60 );
	same( 'repaired: a minute later the night does not ask again', array( false, 'changed' ), array( GuardNgin_Update_Same::round(), $row()[1] ) );
	$GLOBALS['asked'] = array();
	$points           = update_points();
	same( 'repaired: "Check again" compares it again', array( array( $list ), 'home', false ), array( array_values( array_intersect( $GLOBALS['asked'], array( $list ) ) ), $row()[1], isset( $points['updates-plugins']['update'] ) ) );
	$GLOBALS['options']['guardngin_update_same']["plugin:$file"] = array( 'how' => 'changed', 'what' => 'inc/a.php' ) + $GLOBALS['options']['guardngin_update_same']["plugin:$file"];
	$kept( 2 * HOUR_IN_SECONDS );
	same( 'repaired: and so does the night', array( true, 'auto', 'home' ), array( GuardNgin_Update_Same::round(), $row()[0], $row()[1] ) );
	file_put_contents( "$dir/inc/a.php", '<?php // b' );
	$kept( 0 );
	$GLOBALS['options']['guardngin_update_same']["plugin:$file"]['how'] = 'changed';
	unlink( "$dir/notes.txt" );
	$kept( -60 ); // After the last change.
	$GLOBALS['asked'] = array();
	update_points();
	same( 'repaired: nothing is newer than the answer, so nobody is asked', array( array(), 'changed' ), array( array_values( array_intersect( $GLOBALS['asked'], array( $list ) ) ), $row()[1] ) );

	// The question before the click says it, and the click without it does nothing. The plugin has no tables.
	$db              = $GLOBALS['wpdb'];
	$GLOBALS['wpdb'] = new class() extends Fake_Db {
		public $base_prefix = 'wp_';
		public $prefix      = 'wp_';
		public function tables() {
			return array();
		}
		public function get_results( $q = null ) {
			return array();
		}
		public function get_col( $q = null ) {
			return array();
		}
		public function get_var( $q = null ) {
			return null;
		}
	};
	defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
	GuardNgin_Job::clock( 0 ); // One step in each request. After this one it would pack the version of now.
	$press = static function ( $item ) {
		$r = GuardNgin_Update_Points::press( $item );
		GuardNgin_Update::forget();
		return array( $r ? $r['message'] : '', $r ? 'stopped' : 'goes on' );
	};
	$on( array( 'x.css' => 'b{}' ) + $real );
	update_list( 'up-gal', '1.0', $real );
	GuardNgin_Update_Same::round();
	$one = update_points()['updates-plugins'];
	same( 'click: the reason, the question and its mark', array( true, true, 1 ), array( (bool) strpos( $one['detail'], 'Why not by itself: this plugin was changed, or it is not the one of wordpress.org. An update would delete the changes.' ), 0 === strpos( $one['update'][0]['confirm'], 'Gallery 1.0.1 comes in place of 1.0. Look first: this plugin was changed, or it is not the one of wordpress.org. An update would delete the changes: x.css. ' ), preg_match( '~^install\|plugin:up-gal/up-gal\.php\|seen-[0-9a-f]{8}$~D', $one['update'][0]['item'] ) ) );
	same( 'click: the question says how long the old folder is kept', true, (bool) strpos( $one['update'][0]['confirm'], ' GuardNgin keeps the old folder, with all of its files, for 14 days, or until the next update of this plugin. Visitors see ' ) );
	$told = $one['update'][0]['item'];
	same( 'click: the question has said it', 'goes on', $press( $told )[1] );
	file_put_contents( "$dir/inc/a.php", '<?php // b' );
	$r = $press( $told );
	same( 'click: another file was changed after the question, so it asks again', array( true, 'stopped' ), array( (bool) strpos( $r[0], 'would delete the changes: inc/a.php, x.css. Press the button again' ), $r[1] ) );
	file_put_contents( "$dir/inc/a.php", '<?php // a' );
	file_put_contents( "$dir/x.css", 'a{}' );
	same( 'click: repaired after the question: it compares again, and goes on', array( 'goes on', 'same' ), array( $press( $told )[1], $GLOBALS['options']['guardngin_update_same']["plugin:$file"]['how'] ) );
	unset( $GLOBALS['http'][ $list ] );
	same( 'click: wordpress.org says nothing now, but the question has said that changes get lost', 'goes on', $press( $told )[1] );
	file_put_contents( "$dir/x.css", 'b{}' );
	update_list( 'up-gal', '1.0', $real );
	unset( $GLOBALS['options']['guardngin_update_same'] );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ]['auto'] = 0;
	$one = update_points()['updates-plugins']['update'][0];
	same( 'click: nobody has compared it, so the question cannot say it', array( false, "install|plugin:$file" ), array( strpos( $one['confirm'], 'Look first' ), $one['item'] ) );
	same( 'click: then the first click says it, and changes nothing', array( 'Gallery was not updated: this plugin was changed, or it is not the one of wordpress.org. An update would delete the changes: x.css. Press the button again to install it all the same. Nothing has changed.', 'stopped' ), $press( $one['item'] ) );
	same( 'click: that is no line in History, and no try', array( array(), array() ), array( GuardNgin_Update::bads(), GuardNgin_Window::log() ) );
	same( 'click: the second one does it', 'goes on', $press( $one['item'] )[1] );
	file_put_contents( "$dir/inc/a.php", 'changed too' );
	same( 'click: another file was changed since then, so it asks again', array( true, 'stopped' ), array( (bool) strpos( ( $r = $press( $one['item'] ) )[0], 'inc/a.php' ), $r[1] ) );
	$GLOBALS['options']['guardngin_update_same']["plugin:$file"]['when'] -= 2 * HOUR_IN_SECONDS;
	same( 'click: the answer of long ago does not count', 'stopped', $press( $one['item'] )[1] );
	unset( $GLOBALS['options']['guardngin_update_same'], $GLOBALS['http']['https://downloads.wordpress.org/plugin-checksums/up-gal/1.0.json'] );
	same( 'click: wordpress.org does not answer, and that is said too', array( true, 'stopped' ), array( 0 === strpos( ( $r = $press( $one['item'] ) )[0], 'Gallery was not updated: wordpress.org did not answer, so GuardNgin cannot see whether somebody changed the files of this plugin.' ), $r[1] ) );
	$on( $real );
	update_list( 'up-gal', '1.0', $real );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ]['auto'] = 0;
	same( 'click: the real one goes on at once', 'goes on', $press( $one['item'] )[1] );

	// join 1.7.0: other files in the folder, such as a note. The question names them when they are known, and else the first click does.
	$on( $real );
	update_list( 'up-gal', '1.0', $real );
	GuardNgin_Update_Same::round();
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ]['auto'] = 0;
	$short = 'Gallery 1.0.1 comes in place of 1.0. Visitors see your page for updates for about half a minute. GuardNgin tests the website after it and brings 1.0 back when something is missing. Look at the website afterwards, also on a phone.';
	$one   = update_points()['updates-plugins'];
	same( 'others: there are none, so the question is short', array( $short, "install|plugin:$file" ), array( $one['update'][0]['confirm'], $one['update'][0]['item'] ) );
	same( 'others: the point has the list, and why once in another point', array( 0, false ), array( strpos( $one['detail'], 'Gallery 1.0 > 1.0.1. GuardNgin tests the website after each update and takes it back when something is missing.' ), strpos( $one['detail'], 'Why not by itself' ) ) );
	file_put_contents( "$dir/note.txt", 'x' );
	file_put_contents( "$dir/error_log", 'x' );
	$r = $press( $one['update'][0]['item'] );
	same( 'others: the first click names them, and changes nothing', array( 'Gallery was not updated: other files in its folder go too: note.txt. Press the button again to install it all the same. Nothing has changed.', 'stopped' ), $r );
	file_put_contents( "$dir/note2.txt", 'x' );
	same( 'others: the second one does it, also with one more', 'goes on', $press( $one['update'][0]['item'] )[1] );
	$GLOBALS['options']['guardngin_update_same']["plugin:$file"]['when'] = 0;
	$one = update_points()['updates-plugins']['update'][0];
	same( 'others: now the question has it', array( true, 1 ), array( 0 === strpos( $one['confirm'], 'Gallery 1.0.1 comes in place of 1.0. Look first: other files in its folder go too: note.txt, note2.txt. GuardNgin keeps the old folder, with all of its files, for 14 days' ), preg_match( '~\|seen-[0-9a-f]{8}$~D', $one['item'] ) ) );
	unlink( "$dir/note2.txt" );
	same( 'others: so one click is enough', 'goes on', $press( $one['item'] )[1] );
	unset( $GLOBALS['http'][ $list ] );
	$r = $press( $one['item'] );
	same( 'others: wordpress.org says nothing, and the question has said nothing about changes', array( true, 'stopped' ), array( (bool) strpos( $r[0], 'wordpress.org did not answer' ), $r[1] ) );
	update_list( 'up-gal', '1.0', $real );
	file_put_contents( "$dir/x.css", 'b{}' );
	$r = $press( $one['item'] );
	same( 'others: a changed file is another thing, and is asked for', array( true, 'stopped' ), array( (bool) strpos( $r[0], 'would delete the changes: x.css. Other files in its folder go too: note.txt. Press' ), $r[1] ) );
	unlink( "$dir/note.txt" );
	unlink( "$dir/error_log" );

	// The night looks again right before the update.
	$go = static function () use ( $file ) {
		$why = GuardNgin_Update::start( 'plugin', $file, 'night' );
		$r   = '' === $why ? GuardNgin_Update::work() : array( 'message' => $why );
		$job = GuardNgin_Update::job();
		GuardNgin_Update::forget();
		return array( $r ? $r['message'] : '', $job ? 'goes on' : 'stopped' );
	};
	$on( $real );
	GuardNgin_Update_Same::round();
	same( 'night: it was the real one', 'auto', $row()[0] );
	file_put_contents( "$dir/x.css", 'b{}' );
	$r = $go();
	same( 'night: and was changed after that', array( 'Gallery was not updated: this plugin was changed, or it is not the one of wordpress.org. An update would delete the changes: x.css. A person has to decide. Nothing has changed.', 'stopped', 'click' ), array( $r[0], $r[1], $row()[0] ) );
	$on( $real );
	GuardNgin_Update_Same::round();
	unset( $GLOBALS['http']['https://downloads.wordpress.org/plugin-checksums/up-gal/1.0.json'] );
	$r = $go();
	same( 'night: wordpress.org does not answer', array( 'stopped', array(), 0 ), array( $r[1], GuardNgin_Window::log(), GuardNgin_Update::bads()[ "plugin:$file" ]['tries'] ) );
	update_list( 'up-gal', '1.0', $real );
	unset( $GLOBALS['options']['guardngin_update_same'] );
	GuardNgin_Update_Same::round();
	$x = GuardNgin_Update_Plan::all()[0];
	same( 'night: that is said, and it is tried in the next night', array( 'wait', 'wordpress.org did not answer in the last night, so GuardNgin tries again' ), array( $x['how'], $x['why'] ) );

	// WordPress has its lock.
	$on( $real );
	GuardNgin_Update_Same::round();
	update_option( 'auto_updater.lock', time() );
	$x = GuardNgin_Update_Plan::next();
	same( 'lock: the update cannot begin', array( 'WordPress itself updates something at this moment', 'stopped' ), $go() );
	GuardNgin_Update::not_started( $x, 'WordPress itself updates something at this moment' );
	$x = GuardNgin_Update_Plan::all()[0];
	same( 'lock: own words, no line in History, no try', array( 'wait', 'WordPress itself or somebody else was installing something in the last night, so GuardNgin tries again', array(), 0, null ), array( $x['how'], $x['why'], GuardNgin_Window::log(), GuardNgin_Update::bads()[ "plugin:$file" ]['tries'], GuardNgin_Update::is_bad( 'plugin', $file, '1.0.1' ) ) );
	$GLOBALS['options'][ GuardNgin_Update::BAD ][ "plugin:$file" ]['time'] -= 13 * HOUR_IN_SECONDS;
	same( 'lock: the next night', 'auto', $row()[0] );
	GuardNgin_Update::not_started( $x, 'the disk is full' );
	same( 'lock: a real reason still counts', array( 2, 'the disk is full', false ), array( GuardNgin_Update::bads()[ "plugin:$file" ]['tries'], GuardNgin_Update::bads()[ "plugin:$file" ]['why'], isset( GuardNgin_Update::bads()[ "plugin:$file" ]['later'] ) ) );
	$GLOBALS['options'][ GuardNgin_Update::BAD ][ "plugin:$file" ]['time'] -= 8 * DAY_IN_SECONDS;
	same( 'lock: a week after two failed tries it may go in again', 'auto', $row()[0] );
	GuardNgin_Update::not_started( $x, 'WordPress itself updates something at this moment' );
	$GLOBALS['options'][ GuardNgin_Update::BAD ][ "plugin:$file" ]['time'] -= 13 * HOUR_IN_SECONDS;
	same( 'lock: then the lock does not cost one more week', array( null, 'auto' ), array( GuardNgin_Update::is_bad( 'plugin', $file, '1.0.1' ), $row()[0] ) );
	delete_option( 'auto_updater.lock' );
	GuardNgin_Job::clock( null );
	$GLOBALS['wpdb'] = $db;
	GuardNgin_Pack::clear( $dir );
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
	$GLOBALS['server'] = $keep;
	$GLOBALS['http']   = $http;
	$GLOBALS['options'] = array();
} );

group( 'update: what is a shop?', static function () {
	foreach (
		array(
			'none'                => array( '', array( 'contact-form-7/wp-contact-form-7.php', 'the-events-calendar/the-events-calendar.php' ) ),
			'WooCommerce'         => array( 'WooCommerce', array( 'easy-digital-downloads/easy-digital-downloads.php', 'woocommerce/woocommerce.php' ) ),
			'EDD'                 => array( 'Easy Digital Downloads', array( 'easy-digital-downloads/easy-digital-downloads.php' ) ),
			'bookings'            => array( 'Amelia', array( 'ameliabooking/ameliabooking.php' ) ),
			'members'             => array( 'MemberPress', array( 'memberpress/memberpress.php' ) ),
			'one file, no folder' => array( '', array( 'hello.php' ) ),
		) as $name => list( $want, $on )
	) {
		$GLOBALS['options']['active_plugins'] = $on;
		same( "shop: $name", array( $want, '' !== $want, $want ), array( GuardNgin_Update_Plan::shop(), GuardNgin_Update_Plan::is_shop(), GuardNgin_Update_Plan::site()['shop'] ) );
	}
	update_website( array( 'easy-digital-downloads' => array( 'EDD', '3.0', '3.0' ), 'up-two' => array( 'Second', '1.0', '1.1' ) ) );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'auto' => 1, 'since' => time(), 'backed' => time(), 'common' => 0 );
	$all = update_points();
	same( 'shop: without WooCommerce, nothing by itself', array( null, 'click', 'A person installs the updates of this website', true ), array( GuardNgin_Update_Plan::next(), GuardNgin_Update_Plan::all()[0]['how'], $all['updates-auto']['title'], (bool) strpos( $all['updates-auto']['detail'], '(Easy Digital Downloads)' ) ) );
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/easy-digital-downloads' );
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/up-two' );
	$GLOBALS['options'] = array();
} );

group( 'update: the pages of the test', static function () {
	$keep              = isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null;
	$asked             = array();
	$GLOBALS['server'] = static function ( $url, $args ) use ( &$asked ) {
		$asked[] = $args['user-agent'];
		return array( 'code' => 200, 'headers' => array(), 'body' => '<html><body>x</body></html>' );
	};
	$db              = $GLOBALS['wpdb'];
	$GLOBALS['wpdb'] = new class() {
		public $posts    = 'wp_posts';
		public $postmeta = 'wp_postmeta';
		public function esc_like( $x ) {
			return $x;
		}
		public function prepare( $q ) {
			return $q;
		}
		public function get_var() {
			return null;
		}
	};
	$all             = GuardNgin_Update_Pages::pages();
	$GLOBALS['wpdb'] = $db;
	same( 'pages: the home page twice, and Posts beside Plugins', array( $all['home'], admin_url( 'edit.php' ), 'phone', 'posts' ), array( $all['phone'], $all['posts'], array_keys( $all )[4], array_keys( $all )[5] ) );
	same( 'pages: a plugin that is off needs only four', array( 'home', 'login', 'ajax', 'admin' ), array_keys( GuardNgin_Update_Pages::pages( true ) ) );
	GuardNgin_Update_Pages::look( 'home', $all['home'] );
	$n = count( $asked );
	GuardNgin_Update_Pages::look( 'phone', $all['phone'] );
	same( 'pages: once as a computer, once as a phone', array( false, true ), array( strpos( $asked[0], 'iPhone' ), (bool) strpos( $asked[ $n ], 'iPhone' ) ) );
	same( 'pages: their names', array( 'the home page on a phone', 'the page Posts in wp-admin' ), array( GuardNgin_Update_Pages::say( 'phone' ), GuardNgin_Update_Pages::say( 'posts' ) ) );
	$GLOBALS['server'] = $keep;
} );

group( 'update: the points', static function () {
	update_website( array( 'contact-form-7' => array( 'Contact Form 7', '6.2.4', '6.2.7' ), 'up-two' => array( 'Second', '1.0', '1.1' ), 'up-paid' => array( 'Paid', '1.0', '2.0', '' ), 'elementor' => array( 'Elementor', '4.4.0', '4.5.0' ) ) );
	update_gate();
	holes_round();
	GuardNgin_Update_Plan::turn( false );
	GuardNgin_Update_Holes::turn( false );
	$all = update_points();
	same( 'off: a person has the buttons', array( 'ask', 'you', 2 ), array( $all['updates-plugins']['status'], $all['updates-plugins']['who'], count( $all['updates-plugins']['update'] ) ) );
	same( 'off: is said, and is no alarm', array( 'info', 'team', 'GuardNgin does not install updates by itself on this website' ), array( $all['updates-auto']['status'], $all['updates-auto']['who'], $all['updates-auto']['title'] ) );
	same( 'off: a known hole has a button', array( 'ask', 'install|plugin:contact-form-7/contact-form-7.php' ), array( $all['updates-hole-plugin-contact-form-7-6-2-5']['status'], $all['updates-hole-plugin-contact-form-7-6-2-5']['update'][0]['item'] ) );
	same( 'off: nothing for the night', null, GuardNgin_Update_Plan::next() );
	same( 'without a licence: for the team', array( 'ask', 'team', 'New versions that need a licence: 1' ), array( $all['updates-paid']['status'], $all['updates-paid']['who'], $all['updates-paid']['title'] ) );

	same( 'off: the known hole is not a second time in the list', false, strpos( $all['updates-plugins']['detail'], 'Contact Form 7 6.2.4 >' ) );
	GuardNgin_Update_Holes::turn( true );
	$all = update_points();
	GuardNgin_Update_Holes::waits(); // The night asks this first, see GuardNgin_Update_Night::plan().
	same( 'only the switch for holes: the hole, and nothing else', array( 'info', 'contact-form-7/contact-form-7.php', array( 'auto', 'click', 'click', 'paid' ) ), array( $all['updates-hole-plugin-contact-form-7-6-2-5']['status'], GuardNgin_Update_Plan::next()['name'], (static function ( $how ) {
		sort( $how );
		return $how;
	})( array_column( GuardNgin_Update_Plan::all(), 'how' ) ) ) );
	GuardNgin_Update_Plan::turn( true );
	$all = update_points();
	same( 'on: only the big version is for a person', array( 'Plugin updates: 1', 'Update Elementor now' ), array( $all['updates-plugins']['title'], $all['updates-plugins']['update'][0]['text'] ) );
	same( 'on: the button says what comes after the click', array( 1, 1, 1 ), array( substr_count( $all['updates-plugins']['update'][0]['confirm'], 'one or two minutes, at most four' ), substr_count( $all['updates-plugins']['update'][0]['confirm'], 'some minutes later' ), substr_count( $all['updates-plugins']['update'][0]['confirm'], 'nobody can go back to version 4.4.0 any more, except with a backup' ) ) );
	same( 'on: the others come by themselves', array( 'info', 'Updates that GuardNgin installs by itself: 2' ), array( $all['updates-auto']['status'], $all['updates-auto']['title'] ) );
	same( 'on: the known hole is no work for a person', array( 'info', true, false ), array( $all['updates-hole-plugin-contact-form-7-6-2-5']['status'], 0 === strpos( $all['updates-hole-plugin-contact-form-7-6-2-5']['detail'], 'GuardNgin updates it to 6.2.7 tonight. ' ), (bool) strpos( $all['updates-hole-plugin-contact-form-7-6-2-5']['detail'], 'Dashboard' ) ) );
	same( 'on: the hole is first', 'contact-form-7/contact-form-7.php', GuardNgin_Update_Plan::next()['name'] );
	// join 1.7.0: two short lines, and the page shows them with a name.
	$keep = $GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ];
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ]['common'] = 0; // The test runs on every day of the year.
	$auto = update_points()['updates-auto'];
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = $keep;
	$say = GuardNgin_Facts::split( $auto['title'], $auto['detail'] );
	same( 'on: when they come, in short lines', array( array( 'In the next night', 'After 7 days' ), array() ), array( array_column( $say['facts'], 0 ), $say['more'] ) );
	same( 'on: with the day', 1, preg_match( '~ After 7 days: Second 1\.0 > 1\.1 \(from \d{4}-\d\d-\d\d\)\.$~D', $auto['detail'] ) );
	// Three days later it is still there: then a person has to look.
	$seen = get_option( GuardNgin_Update_Holes::OPTION );
	$seen['start'] -= 4 * DAY_IN_SECONDS;
	$seen['files']['contact-form-7/contact-form-7.php']['first'] -= 4 * DAY_IN_SECONDS;
	update_option( GuardNgin_Update_Holes::OPTION, $seen );
	GuardNgin_Update_Holes::forget();
	$one = update_points()['updates-hole-plugin-contact-form-7-6-2-5'];
	same( 'on: the hole is not closed after three nights', array( 'ask', 'you', 'install|plugin:contact-form-7/contact-form-7.php', true ), array( $one['status'], $one['who'], $one['update'][0]['item'], (bool) strpos( $one['detail'], 'Why not by itself: it did not happen in the last 3 nights.' ) ) );

	// It did not work.
	GuardNgin_Update::never( array( 'kind' => 'plugin', 'name' => 'contact-form-7/contact-form-7.php', 'to' => '6.2.7' ), 'the home page ends with a PHP error' );
	$all = update_points();
	same( 'put back: a line for the team', array( 'info', 'team' ), array( $all['updates-put-back']['status'], $all['updates-put-back']['who'] ) );
	same( 'put back: the hole is still a hole', array( 'ask', true ), array( $all['updates-hole-plugin-contact-form-7-6-2-5']['status'], 0 === strpos( $all['updates-hole-plugin-contact-form-7-6-2-5']['detail'], 'Version 6.2.7 did not work on this website' ) ) );
	same( 'put back: not again by itself', null, GuardNgin_Update_Plan::next() );
	$GLOBALS['site_options']['_site_transient_update_plugins']->response['contact-form-7/contact-form-7.php']->new_version = '6.2.8';
	update_points(); // wordpress.org is asked for the versions again.
	same( 'put back: the next version is tried', array( '6.2.8' ), array( GuardNgin_Update_Plan::next()['to'] ) );

	// A big new version of a page builder closes a hole. The owner said yes to that, so it goes by itself. // lane 157
	update_website( array( 'elementor' => array( 'Elementor', '4.4.0', '4.5.0' ) ) );
	$GLOBALS['lists']                 = array( 'elementor' => array( array( null, null, '4.5.0', 'lt', '0' ) ) );
	$GLOBALS['versions']['elementor'] = holes_versions( 'elementor', array( '4.4.0', '4.5.0' ) );
	update_gate();
	holes_round();
	$GLOBALS['lists'] = array();
	$all = update_points();
	$one = $all['updates-hole-plugin-elementor-4-5-0'];
	GuardNgin_Update_Holes::waits();
	same( 'big version with a hole: by itself, with a button for who does not want to wait', array( 'info', 'Update now', 'elementor/elementor.php' ), array( $one['status'], $one['update'][0]['text'], GuardNgin_Update_Plan::next()['name'] ) );
	// A person has to do it when somebody has switched that off.
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'auto' => 1, 'since' => time(), 'backed' => time(), 'holes' => 0 );
	GuardNgin_Update_Holes::forget();
	$all = update_points();
	$one = isset( $all['updates-hole-plugin-elementor-4-5-0'] ) ? $all['updates-hole-plugin-elementor-4-5-0'] : array( 'status' => '', 'detail' => '' );
	same( 'big version with a hole: a person, with the button and the reason', array( 'ask', 'you', 'install|plugin:elementor/elementor.php', true ), array( $one['status'], $one['who'], $one['update'][0]['item'], (bool) strpos( $one['detail'], 'Why not by itself: closing known holes by itself is switched off on this website.' ) ) );
	same( 'big version with a hole: not by itself', null, GuardNgin_Update_Plan::next() );
	same( 'big version with a hole: not also under To do', array( 'ok', 'No other plugin update that a person must install' ), array( $all['updates-plugins']['status'], $all['updates-plugins']['title'] ) );
	$board = GuardNgin_Board::things( array( 'updates' => array( 'items' => array_values( $all ), 'time' => time() ) ) );
	same( 'big version with a hole: under "Needs you now", and only there', array( true, false ), array( in_array( 'updates-hole-plugin-elementor-4-5-0', array_column( $board['now'], 'key' ), true ), in_array( 'updates-plugins', array_column( $board['wait'], 'key' ), true ) ) );

	// WordPress does the same.
	unset( $GLOBALS['versions']['elementor'] );
	update_website( array( 'contact-form-7' => array( 'Contact Form 7', '6.2.4', '6.2.8' ), 'up-two' => array( 'Second', '1.0', '1.1' ), 'up-paid' => array( 'Paid', '1.0', '2.0', '' ), 'elementor' => array( 'Elementor', '4.4.0', '4.5.0' ) ) );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'auto' => 1, 'since' => time(), 'backed' => time() );
	$GLOBALS['wp_auto'] = 1;
	update_site_option( 'auto_update_plugins', array( 'up-two/up-two.php' ) );
	$all = update_points();
	same( 'WordPress installs it too', array( 'ask', 'alone|' ), array( $all['updates-others']['status'], $all['updates-others']['update'][0]['item'] ) );
	same( 'only GuardNgin', array( true, array(), false ), array( GuardNgin_Update_Points::press( 'alone|' )['ok'], get_site_option( 'auto_update_plugins' ), isset( update_points()['updates-others'] ) ) );
	same( 'and back', array( true, array( 'up-two/up-two.php' ) ), array( GuardNgin_Update_Points::press( 'together|' )['ok'], get_site_option( 'auto_update_plugins' ) ) );
	add_filter( 'auto_update_plugin', static function ( $x, $item ) {
		return true;
	}, 10, 2 );
	update_site_option( 'auto_update_plugins', array() );
	same( 'another plugin installs it: for the team', array( 'info', 'team' ), array( update_points()['updates-others-forced']['status'], update_points()['updates-others-forced']['who'] ) );
	unset( $GLOBALS['wp_auto'] );
	same( 'an unknown button', false, GuardNgin_Update_Points::press( 'x|y' )['ok'] );
	$GLOBALS['no_file_mods'] = true;
	$all = update_points();
	same( 'no changes of files: said, and no button', array( 'team', 0 ), array( $all['updates-way-back']['who'], count( isset( $all['updates-plugins']['update'] ) ? $all['updates-plugins']['update'] : array() ) ) );
	$GLOBALS['no_file_mods'] = false;
} );

/**
 * It is night at the website now, wherever this test runs.
 */
function update_night() {
	foreach ( DateTimeZone::listIdentifiers() as $zone ) {
		$GLOBALS['zone']                       = $zone;
		$GLOBALS['options']['timezone_string'] = $zone;
		if ( GuardNgin_Schedule::is_quiet() ) {
			return;
		}
	}
}

group( 'update: a night with both switches off', static function () {
	defined( 'ELEMENTOR_PRO_VERSION' ) || define( 'ELEMENTOR_PRO_VERSION', '4.4.0' );
	$zone  = isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : null;
	$start = static function ( $on ) {
		// A known hole, two normal updates that are old enough, and a database step that nobody has finished.
		update_website( array( 'contact-form-7' => array( 'Contact Form 7', '6.2.4', '6.2.7' ), 'up-two' => array( 'Second', '1.0', '1.1' ), 'elementor-pro' => array( 'Elementor Pro', '4.4.0', '4.4.1' ) ) );
		touch( WP_PLUGIN_DIR . '/elementor-pro/elementor-pro.php', time() - DAY_IN_SECONDS );
		update_option( 'elementor_pro_version', '4.0.0' );
		update_gate();
		holes_round();
		$GLOBALS['cron'] = array();
		update_night();
		$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = $on ? array( 'auto' => 1, 'since' => time(), 'backed' => time(), 'common' => 0 ) : array( 'auto' => 0, 'since' => 1, 'holes' => 0 ); // lane 157
		GuardNgin_Update_Holes::forget();
	};
	$all   = static function () {
		$files = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WP_CONTENT_DIR, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$files[ $file->getPathname() ] = $file->getMTime() . ' ' . md5_file( $file->getPathname() );
		}
		ksort( $files );
		return array( $GLOBALS['options'], $GLOBALS['site_options'], $GLOBALS['cron'], $files );
	};
	$night = static function ( $timer = true ) {
		// The whole check of the updates, then the timer, as if one was left from before.
		$points = update_points();
		GuardNgin_Way_Home::load();
		GuardNgin_Update_Night::plan();
		$timer && GuardNgin_Update_Night::run();
		return $points;
	};
	$start( false );
	$night(); // The first one finds out which version closes the hole: the button of a person needs that too. // lane 157
	$was    = $all();
	$points = $night();
	$now    = $all();
	same( 'switch off: it is night, and there is work', array( true, true ), array( GuardNgin_Schedule::is_quiet(), isset( GuardNgin_Update_Steps::open()['elementor-pro/elementor-pro.php'] ) ) );
	foreach ( array( 'options', 'options of the network', 'timers', 'files' ) as $n => $name ) {
		same( "switch off: a night changes no $name", $was[ $n ], $now[ $n ] );
	}
	same( 'switch off: the step of the database has a button', array( 'ask', 'step|elementor-pro/elementor-pro.php' ), array( $points['updates-step-elementor-pro']['status'], $points['updates-step-elementor-pro']['update'][0]['item'] ) );
	// The same night with the switch on: this test can see a difference.
	$start( true );
	$was = $all();
	$night( false ); // What the timer does then needs a real WordPress.
	$now = $all();
	same( 'switch on: the same night does something', array( false, false ), array( $was[0] === $now[0], $was[2] === $now[2] ) );
	same( 'switch on: the step comes by itself', array( 'info', 'elementor-pro/elementor-pro.php' ), array( update_points()['updates-step-elementor-pro']['status'], GuardNgin_Update_Steps::next() ) );
	// join 1.7.0: the website was too slow to test the step.
	$to = GuardNgin_Update_Steps::open()['elementor-pro/elementor-pro.php']['version'];
	update_option( GuardNgin_Update::BAD, array( 'step:elementor-pro/elementor-pro.php' => array( 'version' => $to, 'time' => time(), 'why' => 'the website was slow, not this step', 'tries' => 1, 'killed' => false, 'slow' => true ) ) );
	$i = update_points()['updates-step-elementor-pro'];
	same( 'the website was slow: the step waits, and the point says how long', array( 'info', 'team', true, '' ), array( $i['status'], $i['who'], false !== strpos( $i['detail'], 'the website was slow, not this step, again after 7 days.' ), GuardNgin_Update_Steps::next() ) );
	delete_option( GuardNgin_Update::BAD );
	$GLOBALS['zone'] = $zone;
	$GLOBALS['cron'] = array();
	GuardNgin_Update::forget();
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/elementor-pro' );
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
} );

group( 'update: the night waits while somebody uses the website', static function () {
	$db   = $GLOBALS['wpdb'];
	$fake = new class() extends Fake_Db {
		/** Newest mark of an editor. */
		public $lock = null;
		/** Tables that are there, and the time of the newest line in each. */
		public $tables = array();
		/** The table of the options and pages does not answer. */
		public $down = false;
		public function get_var( $q ) {
			$this->last_error = '';
			if ( is_string( $q ) && false !== strpos( $q, '_edit_lock' ) ) {
				$this->last_error = $this->down ? 'gone away' : '';
				return $this->down ? null : $this->lock;
			}
			if ( is_array( $q ) && preg_match( '~^SELECT 1 FROM `?wp_(\w+)`? ~', $q[0], $m ) ) {
				return isset( $this->tables[ $m[1] ] ) && $this->tables[ $m[1] ] >= $q[1][0] ? 1 : null;
			}
			return parent::get_var( $q );
		}
		public function get_col( $q ) {
			if ( is_array( $q ) && 0 === strpos( $q[0], 'SHOW TABLES' ) ) {
				return array_map( static function ( $name ) {
					return 'wp_' . $name;
				}, array_keys( $this->tables ) );
			}
			return parent::get_col( $q );
		}
	};
	$zone            = isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : 'UTC';
	$GLOBALS['zone'] = 'UTC'; // join 1517: the times below are in it, and a part before this one can have left another.
	$ago  = static function ( $seconds ) {
		return gmdate( 'Y-m-d H:i:s', time() - $seconds );
	};
	update_website( array( 'contact-form-7' => array( 'Contact Form 7', '6.2.4', '6.2.7' ) ) );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'auto' => 1, 'since' => time(), 'backed' => time(), 'common' => 0 );
	$GLOBALS['wpdb'] = $fake;
	foreach (
		array(
			'nobody'                                  => array( '', 0, null, array() ),
			'at work ten minutes ago'                 => array( 'somebody was at work in wp-admin', 600, null, array() ),
			'at work 21 minutes ago'                  => array( '', 1260, null, array() ),
			'a page is open in an editor'             => array( 'somebody edited a page', 0, 100, array() ),
			'an editor closed an hour ago'            => array( '', 0, 3600, array() ),
			'the clock of the editor is a bit fast'   => array( 'somebody edited a page', 0, -60, array() ),
			'a mark from the far future'              => array( '', 0, -90000, array() ),
			'an enquiry in Form Vault'                => array( 'an enquiry or an order came in', 0, null, array( 'dfv_submissions' => $ago( 60 ) ) ),
			'an enquiry ten minutes ago'              => array( '', 0, null, array( 'dfv_submissions' => $ago( 600 ) ) ),
			'an enquiry of Elementor'                 => array( 'an enquiry or an order came in', 0, null, array( 'e_submissions' => $ago( 60 ) ) ),
			'an email of a form that stores nothing'  => array( 'the website sent an email, and that can be an enquiry', 0, null, array(), array( array( 'time' => time() - 60, 'subject' => '' ) ) ),
			'an email that could not be sent'         => array( 'the website sent an email, and that can be an enquiry', 0, null, array(), array( array( 'time' => time() - 60, 'result' => 'failed', 'subject' => '' ) ) ),
			'an email ten minutes ago'                => array( '', 0, null, array(), array( array( 'time' => time() - 600, 'subject' => '' ) ) ),
			'a test of GuardNgin'                     => array( '', 0, null, array(), array( array( 'time' => time() - 600, 'subject' => '' ), array( 'time' => time() - 60, 'subject' => 'Test' ) ) ),
			'a test of GuardNgin after an email'      => array( 'the website sent an email, and that can be an enquiry', 0, null, array(), array( array( 'time' => time() - 90, 'subject' => '' ), array( 'time' => time() - 60, 'subject' => 'Test' ) ) ),
			'an order that is a page'                 => array( 'an enquiry or an order came in', 0, null, array( 'posts' => $ago( 60 ) ) ),
		) as $name => $all
	) {
		list( $want, $work, $lock, $tables ) = $all;
		$GLOBALS['options'][ GuardNgin_Maillog::OPTION ] = isset( $all[4] ) ? $all[4] : array();
		unset( $GLOBALS['options'][ GuardNgin_Way_Home::ACTIVE ] );
		$work && update_option( GuardNgin_Way_Home::ACTIVE, time() - $work );
		$fake->lock   = null === $lock ? null : (string) ( time() - $lock );
		$fake->tables = $tables;
		same( "calm: $name", $want, GuardNgin_Update_Calm::why() );
	}
	$cron = $GLOBALS['cron'] ?? array();
	$fake->tables = array();
	$GLOBALS['options'][ GuardNgin_Maillog::OPTION ] = array();
	$runs = static function ( $seconds ) {
		$GLOBALS['cron'] = array( time() + $seconds => array( 'updraft_backup_resume' => array( 'x' => array( 'args' => array( 3, 'abc123' ) ) ) ) );
		return GuardNgin_Update_Calm::why();
	};
	same( 'calm: a backup is being written, and one that died hours ago holds nobody up', array( 'UpdraftPlus was making a backup', 'UpdraftPlus was making a backup', '' ), array( $runs( 300 ), $runs( -600 ), $runs( -3 * HOUR_IN_SECONDS ) ) );
	$GLOBALS['cron'] = $cron;
	unset( $GLOBALS['options'][ GuardNgin_Way_Home::ACTIVE ] );
	$GLOBALS['zone'] = $zone;
	$fake->tables = array();
	$fake->down   = true;
	same( 'calm: the database does not answer, so it waits', 'the database did not say whether somebody edits a page', GuardNgin_Update_Calm::why() );
	$fake->down = false;

	// The night: nothing begins, the next try is some minutes later.
	$GLOBALS['options'][ GuardNgin_Update_Plan::SEEN ]['plugin:contact-form-7/contact-form-7.php'] = array( 'version' => '6.2.7', 'time' => time() - 8 * DAY_IN_SECONDS );
	$fake->lock = (string) time();
	same( 'calm: the night waits, and nothing has begun', array( GuardNgin_Update_Calm::AGAIN, null ), array( GuardNgin_Update_Night::work(), GuardNgin_Update::job() ) );
	same( 'calm: the point says why', true, (bool) strpos( update_points()['updates-auto']['detail'], 'GuardNgin waited, because somebody edited a page' ) );
	$fake->lock = null;
	same( 'calm: nobody is there any more, and nothing is said', array( false, '' ), array( GuardNgin_Update_Calm::waits(), GuardNgin_Update_Calm::said() ) );
	// Somebody comes while the pages are tested: nothing is closed, the pages are tested again later.
	$job = array( 'kind' => 'plugin', 'name' => 'contact-form-7/contact-form-7.php', 'by' => 'night', 'hole' => false, 'begun' => time(), 'step' => 'window', 'n' => 0, 'deaths' => 0, 'id' => 'aaaaaaaaaaaa', 'urls' => array( 'home' => 'x' ), 'before' => array(), 'need' => 1 );
	update_option( GuardNgin_Update::JOB, $job );
	$fake->lock = (string) time();
	same( 'calm: not closed while somebody works', null, GuardNgin_Update::work() );
	$now = GuardNgin_Update::job();
	same( 'calm: back to the pages', array( 'pages', false, 0 ), array( $now['step'], isset( $now['urls'] ), $now['at'] ) );
	delete_option( GuardNgin_Update::JOB );
	$GLOBALS['wpdb'] = $db;

	// Who is at work?
	$user = $GLOBALS['stub_user'];
	$seen = static function ( $caps, $ajax = false, $action = '', $request = null ) {
		unset( $GLOBALS['options'][ GuardNgin_Way_Home::ACTIVE ] );
		$GLOBALS['stub_user']['caps'] = $caps;
		$GLOBALS['stub_ajax']         = $ajax;
		$_REQUEST['action']           = $action;
		$back                         = GuardNgin_Way_Home::active( 'answer', null, $request );
		$GLOBALS['stub_ajax']         = false;
		unset( $_REQUEST['action'] );
		return 'answer' === $back && (bool) get_option( GuardNgin_Way_Home::ACTIVE );
	};
	$rest = static function ( $method ) {
		return new class( $method ) {
			private $method;
			public function __construct( $method ) {
				$this->method = $method;
			}
			public function get_method() {
				return $this->method;
			}
		};
	};
	$can  = array( 'edit_posts' );
	same( 'at work: a page of wp-admin', true, $seen( $can ) );
	same( 'at work: a customer in his account', false, $seen( array( 'read' ) ) );
	same( 'at work: a forgotten page asks again and again', array( false, false ), array( $seen( $can, true, 'heartbeat' ), $seen( $can, true, 'wordfence_activityLogUpdate' ) ) );
	same( 'at work: Elementor and Divi save', array( true, true ), array( $seen( $can, true, 'elementor_ajax' ), $seen( $can, true, 'et_fb_ajax_save' ) ) );
	same( 'at work: the editor of WordPress saves, but does not only read', array( true, false ), array( $seen( $can, false, '', $rest( 'POST' ) ), $seen( $can, false, '', $rest( 'GET' ) ) ) );
	$_SERVER['HTTP_X_GUARDNGIN_LOOK'] = '1';
	same( 'at work: not GuardNgin itself', false, $seen( $can ) );
	unset( $_SERVER['HTTP_X_GUARDNGIN_LOOK'] );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ]['auto'] = 0;
	same( 'at work: nothing is written while the switch is off', false, $seen( $can ) );
	$GLOBALS['stub_user'] = $user;
	unset( $GLOBALS['options'][ GuardNgin_Way_Home::ACTIVE ] );
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/contact-form-7' );
} );

group( 'update: Undo is offered for 14 days', static function () {
	update_website( array( 'up-two' => array( 'Second', '1.1', '1.1' ) ) );
	$dir = GuardNgin_Update::folder();
	$id  = str_repeat( 'a', 32 );
	file_put_contents( "$dir/$id-up-two-1.0-0.tar.gz", 'x' );
	$days = static function ( $n ) use ( $id ) {
		$GLOBALS['options'][ GuardNgin_Window::LOG ] = array( $id => array( 'kind' => 'plugin', 'name' => 'up-two/up-two.php', 'title' => 'Second', 'from' => '1.0', 'to' => '1.1', 'start' => time() - $n * DAY_IN_SECONDS - 60, 'end' => time() - $n * DAY_IN_SECONDS - 30, 'by' => 'person', 'result' => 'updated', 'why' => '', 'killed' => false, 'pack' => "$id-up-two-1.0", 'sum' => 'x', 'copies' => false, 'active' => true ) );
		return count( GuardNgin_Update_Undo::all() );
	};
	same( 'undo: offered on the 13th day, not on the 14th, also when the copy is still there', array( 1, 0 ), array( $days( 13 ), $days( 14 ) ) );
	$days( 1 );
	$done = update_points()['updates-done'];
	same( 'undo: the question says what is lost', true, (bool) strpos( $done['update'][0]['confirm'], 'Files that were written into its folder after the update are lost.' ) );
	same( 'undo: nobody can list the folders', array( true, true ), array( is_file( $dir . '/index.php' ), is_file( dirname( $dir ) . '/index.php' ) ) );
	$days( 15 );
	GuardNgin_Update::old();
	same( 'undo: the night deletes the copy', false, is_file( "$dir/$id-up-two-1.0-0.tar.gz" ) );
	unset( $GLOBALS['options'][ GuardNgin_Window::LOG ] );
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/up-two' );
} );

group( 'update: how often it is tried', static function () {
	$x   = array( 'kind' => 'plugin', 'name' => 'up-two/up-two.php', 'to' => '1.1' );
	$bad = static function () {
		return null !== GuardNgin_Update::is_bad( 'plugin', 'up-two/up-two.php', '1.1' );
	};
	$GLOBALS['options'] = array();
	GuardNgin_Update::not_started( $x, 'the disk is full' );
	same( 'tries: not its fault, so not in this week', true, $bad() );
	$all = get_option( GuardNgin_Update::BAD );
	$all['plugin:up-two/up-two.php']['time'] -= 8 * DAY_IN_SECONDS;
	update_option( GuardNgin_Update::BAD, $all );
	same( 'tries: again after a week', false, $bad() );
	GuardNgin_Update::never( $x, 'white' );
	$all = get_option( GuardNgin_Update::BAD );
	$all['plugin:up-two/up-two.php']['time'] -= 80 * DAY_IN_SECONDS;
	update_option( GuardNgin_Update::BAD, $all );
	same( 'tries: its fault, so never again', true, $bad() );
	same( 'tries: WordPress does not install it either', array( false, true ), array( GuardNgin_Way_Home::not_again( true, (object) array( 'plugin' => 'up-two/up-two.php', 'new_version' => '1.1' ) ), GuardNgin_Way_Home::not_again( true, (object) array( 'plugin' => 'up-two/up-two.php', 'new_version' => '1.2' ) ) ) );
	update_option( 'guardngin_update_log', array( 'a' => array( 'title' => 'Second', 'from' => '1.0', 'to' => '1.1', 'start' => 1000, 'end' => 1030 ) ) );
	same( 'during: an error in the minutes of an update', array( '', 'Second 1.0 > 1.1', 'Second 1.0 > 1.1', '' ), array( GuardNgin_Way_Home::during( 900 ), GuardNgin_Way_Home::during( 1010 ), GuardNgin_Way_Home::during( 1080 ), GuardNgin_Way_Home::during( 1200 ) ) );
	// A page that GuardNgin only looks at must not let Elementor change its data: the copy would be too late.
	$name = 'pre_site_transient_elementor_1_elementor_updater_process_lock';
	same( 'look: a visitor changes nothing', false, (bool) apply_filters( $name, false ) );
	$_GET['guardngin_look'] = '1';
	defined( 'GUARDNGIN_FILE' ) || define( 'GUARDNGIN_FILE', dirname( __DIR__ ) . '/guardngin.php' );
	GuardNgin_Way_Home::init();
	same( 'look: Elementor and Elementor Pro read that they work already', array( true, true ), array( (bool) apply_filters( $name, false ), (bool) apply_filters( str_replace( 'elementor_updater', 'elementor_pro_updater', $name ), false ) ) );
	unset( $_GET['guardngin_look'] );
	foreach ( array( 'contact-form-7', 'up-two', 'up-paid', 'elementor' ) as $slug ) {
		GuardNgin_Pack::clear( WP_PLUGIN_DIR . "/$slug" );
	}
} );
GuardNgin_Way_Home::$all = false; // lane 157, see the beginning.

group( 'update: the message when a new version came back', static function () {
	$say = static function ( $why ) {
		return GuardNgin_Update::told( array( 'kind' => 'plugin', 'name' => 'x/x.php', 'title' => 'Form', 'from' => '1.0', 'to' => '1.1', 'result' => 'back', 'why' => $why, 'active' => true, 'data' => '' ) )['message'];
	};
	same( 'came back: what it means, without the text of the error', 'Form is back on 1.0. The new version 1.1 gave an error on the home page.', $say( 'the home page ends with a PHP error: Uncaught Error: a: b in plugins/x/x.php:2' ) );
	same( 'came back: shown in a page', 'Form is back on 1.0. The new version 1.1 gave an error on the login page.', $say( 'the login page shows a PHP error' ) );
	same( 'came back: in its own work', 'Form is back on 1.0. The new version 1.1 gave an error.', $say( 'it ended with a PHP error: Uncaught Error: a' ) );
	same( 'came back: without the error behind it', 'Form is back on 1.0. The new version 1.1 did not work here: the home page is white.', $say( 'the home page is white: Uncaught Error: a' ) );
	same( 'came back: another reason stays', 'Form is back on 1.0. The new version 1.1 did not work here: the page with a form lost its form "A: b".', $say( 'the page with a form lost its form "A: b"' ) );
} );

// lane less-notices.
group( 'update: Form Vault comes by itself, and nobody hears about it', static function () {
	$was                     = GuardNgin_Way_Home::$all;
	GuardNgin_Way_Home::$all = true;
	$vault = 'form-vault/form-vault.php';
	$zip   = static function ( $slug, $v ) {
		return "https://github.com/innovative-hub-malaysia/$slug/releases/download/v$v/$slug-$v.zip";
	};
	$site  = static function ( $more = array() ) use ( $zip ) {
		update_website( array( 'form-vault' => array( 'Form Vault', '2.3.0', '2.4.0', $zip( 'form-vault', '2.4.0' ) ) ) + $more );
		unset( $GLOBALS['options'][ GuardNgin_Holes::OPTION ]['org/form-vault'], $GLOBALS['options']['guardngin_update_same']['plugin:form-vault/form-vault.php'] );
		update_gate();
		$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'auto' => 0, 'since' => 1, 'common' => 0 );
		GuardNgin_Update_Points::forget();
	};
	$site();
	same( 'vault: the switch is off, and it comes all the same', array( false, $vault, 'auto' ), array( GuardNgin_Update_Plan::is_on(), GuardNgin_Update_Plan::next()['name'], GuardNgin_Update_Plan::next()['how'] ) );
	$all = update_points();
	same( 'vault: no point for the client', array( 'ok', false ), array( $all['updates-plugins']['status'], isset( $all['updates-vault'] ) ) );
	same( 'vault: the night has work', true, GuardNgin_Update_Plan::has_vault() );
	$x = array_column( GuardNgin_Update_Plan::all(), null, 'name' )[ $vault ];
	$s = GuardNgin_Update_Plan::site();
	$d = static function ( $a, $b = array() ) use ( $x, $s ) {
		return GuardNgin_Update_Plan::decide( $a + $x, $b + $s )['how'];
	};
	same( 'vault: in a shop, on a common day without updates, before the first backup', array( 'auto', 'auto', 'auto' ), array( $d( array(), array( 'shop' => 'WooCommerce' ) ), $d( array(), array( 'day' => 'Christmas' ) ), $d( array(), array( 'backup' => 'none' ) ) ) );
	same( 'vault: what speaks against it', array( 'wait', 'wait', 'wait', 'wait', 'wait', 'bad', 'cannot', 'own' ), array( $d( array( 'slow' => time() + 9 ) ), $d( array( 'tried' => 'x' ) ), $d( array(), array( 'stop' => true ) ), $d( array(), array( 'mine' => 'Sale' ) ), $d( array(), array( 'big' => 'x' ) ), $d( array( 'bad' => 'x' ) ), $d( array( 'refused' => 'PHP' ) ), $d( array(), array( 'network' => true ) ) ) );
	$all = null;
	$GLOBALS['site_options']['_site_transient_update_plugins']->response[ $vault ]->requires_php = '99.0';
	GuardNgin_Update_Points::forget();
	$all = update_points();
	same( 'vault: it cannot come, and only the team hears it', array( 'info', 'info', 'team' ), array( $all['updates-plugins']['status'], $all['updates-vault']['status'], $all['updates-vault']['who'] ) );
	same( 'vault: both of its names, and nothing else', array( true, true, false, false ), array_map( array( 'GuardNgin_Way_Home', 'is_vault' ), array( $vault, 'divi-form-vault/divi-form-vault.php', 'other/form-vault.php', GUARDNGIN_BASENAME ) ) );

	// A website with normal updates: what only waits is no point. What a person must do is one.
	$site( array( 'up-two' => array( 'Second', '1.0', '1.1' ), 'elementor' => array( 'Elementor', '4.4.0', '4.5.0' ) ) );
	unset( $GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] );
	$all = update_points();
	same( 'on, and nobody had to switch it: only the big version', array( 'Plugin updates: 1', true, false ), array( $all['updates-plugins']['title'], false !== strpos( $all['updates-plugins']['detail'], 'Elementor' ), strpos( $all['updates-plugins']['detail'], 'Form Vault' ) ) );
	GuardNgin_Way_Home::$all = $was;
} );

// Seen whole with a real MySQL, with the same table and with one that the new version had changed.
group( 'update: the way back keeps what a visitor and a backup wrote meanwhile', static function () {
	$keep = $GLOBALS['wpdb'];
	$db   = new class() extends Fake_Db {
		public $base_prefix = 'wp_';
		public $asked       = array();
		public function get_col( $q ) {
			return array( 'id', 'name' );
		}
		public function get_results( $q = null ) {
			return array( (object) array( 'Field' => 'id', 'Extra' => 'auto_increment' ), (object) array( 'Field' => 'name', 'Extra' => '' ), (object) array( 'Field' => 'new', 'Extra' => '' ) );
		}
		public function get_var( $q ) {
			return '2';
		}
		public function query( $q ) {
			$this->asked[] = $q;
			return 1;
		}
	};
	$GLOBALS['wpdb'] = $db;
	$carry           = new ReflectionMethod( 'GuardNgin_Update_Data', 'carry' );
	PHP_VERSION_ID < 80100 && $carry->setAccessible( true );
	$carry->invoke( null, 'wp_' . GuardNgin_Vault_Link::TABLE, 'copy' );
	$carry->invoke( null, 'wp_some_cache', 'copy' );
	$GLOBALS['wpdb'] = $keep;
	same( 'way back: an enquiry that is newer than the copy comes into it, other tables do not', array( 'INSERT INTO `copy` ( `id`, `name` ) SELECT `id`, `name` FROM `wp_' . GuardNgin_Vault_Link::TABLE . '` WHERE `id` > 2' ), $db->asked );
	same( 'way back: the list of the backups is not in the copy', array( 1, 1 ), array( substr_count( GuardNgin_Update_Data::NOT, "'updraft_backup_history','updraft_last_backup'" ), substr_count( GuardNgin_Update_Data::NOT, 'updraft\\_jobdata' ) ) );
} );

group( 'update: a new website waits for its first backup', static function () {
	$was                     = GuardNgin_Way_Home::$all;
	GuardNgin_Way_Home::$all = true;
	update_website( array( 'up-two' => array( 'Second', '1.0', '1.1' ) ) );
	update_gate();
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'common' => 0 );
	$GLOBALS['options'][ GuardNgin_Update_Plan::SEEN ]   = array( 'plugin:up-two/up-two.php' => array( 'version' => '1.1', 'time' => time() - 9 * DAY_IN_SECONDS ) );
	$history = $GLOBALS['options']['updraft_backup_history'];
	$GLOBALS['options']['updraft_backup_history'] = array();
	$row = static function () {
		GuardNgin_Update_Holes::forget();
		return array_column( GuardNgin_Update_Plan::all(), null, 'name' )['up-two/up-two.php'];
	};
	same( 'first backup: there is none', array( 'wait', true, null ), array( $row()['how'], 0 === strpos( $row()['why'], 'GuardNgin needs a complete backup of this website first: ' ), GuardNgin_Update_Plan::next() ) );
	$GLOBALS['options']['updraft_backup_history'] = $history;
	same( 'first backup: now', array( 'auto', '' ), array( $row()['how'], $row()['why'] ) );
	$GLOBALS['options']['updraft_backup_history'] = array();
	same( 'first backup: it is good for 40 days, each update has a way back of its own', 'auto', $row()['how'] );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ]['backed'] = time() - 41 * DAY_IN_SECONDS;
	same( 'first backup: then the backups have stopped, and the normal updates wait', 'wait', $row()['how'] );
	$GLOBALS['options']['updraft_backup_history'] = $history;
	same( 'first backup: a new one came', array( 'auto', true ), array( $row()['how'], GuardNgin_Update_Plan::settings()['backed'] > time() - 40 * DAY_IN_SECONDS ) );
	same( 'first backup: and nobody has touched the switch', array( true, 0 ), array( GuardNgin_Update_Plan::is_on(), GuardNgin_Update_Plan::settings()['since'] ) );
	GuardNgin_Way_Home::$all = $was;
} );

group( 'update: a package of Form Vault needs our signature', static function () {
	$zip = ABSPATH . 'vault.zip';
	file_put_contents( $zip, 'zip' );
	$at   = 'https://github.com/innovative-hub-malaysia/form-vault/releases/download/v2.4.0/form-vault-2.4.0.zip';
	$keep = isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null;
	$GLOBALS['server'] = static function ( $url ) use ( $at ) {
		$GLOBALS['gn_sig'] = $url;
		return array( 'code' => 200, 'headers' => array(), 'body' => 'signature' );
	};
	$test = new class() extends GuardNgin_Vault_Install {
		/** Only the right text has a signature. */
		protected static function proven( $text, $signature ) {
			return 'signature' === $signature && in_array( $text, array( "form-vault release\n2.4.0\n" . hash( 'sha256', 'zip' ), "divi-form-vault release\n2.4.0\n" . hash( 'sha256', 'zip' ) ), true );
		}
	};
	$is = static function ( $file, $version, $package ) use ( $zip, $test ) {
		$GLOBALS['gn_sig'] = '';
		return $test::is_ours( $zip, $file, $version, $package );
	};
	same( 'signature: ours', array( true, "$at.sig" ), array( $is( 'form-vault/form-vault.php', '2.4.0', $at ), $GLOBALS['gn_sig'] ) );
	same( 'signature: the older form has its own', array( true, 'https://github.com/innovative-hub-malaysia/form-vault/releases/download/v2.4.0/divi-form-vault-2.4.0.zip.sig' ), array( $is( 'divi-form-vault/divi-form-vault.php', '2.4.0', str_replace( array( 'form-vault/rel', 'form-vault-2' ), array( 'divi-form-vault/rel', 'divi-form-vault-2' ), $at ) ), $GLOBALS['gn_sig'] ) );
	same( 'signature: another version, another place: nobody is asked', array( false, false, false, '' ), array( $is( 'form-vault/form-vault.php', '2.5.0', $at ), $is( 'form-vault/form-vault.php', '2.4.0', str_replace( 'github.com', 'example.com', $at ) ), $is( 'form-vault/form-vault.php', '2.4.0', str_replace( 'innovative-hub-malaysia', 'somebody', $at ) ), $GLOBALS['gn_sig'] ) );
	file_put_contents( $zip, 'changed' );
	same( 'signature: another file', false, $is( 'form-vault/form-vault.php', '2.4.0', $at ) );
	$GLOBALS['server'] = $keep;
	unlink( $zip );
} );
