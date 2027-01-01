<?php
/**
 * Does the website show what the law asks for? Footers and policies of invented companies, and the whole check on small websites.
 *
 * tests/law/*-seen.json: written together with the patterns. tests/law/*-blind.json: written by somebody who did not know the patterns.
 *
 * @package GuardNgin
 */

/**
 * A page with this footer.
 *
 * @param string $foot HTML of the footer.
 * @param string $main HTML of the content.
 * @return string
 */
function law_page( $foot, $main = '<p>Welcome to our website.</p>' ) {
	return '<!DOCTYPE html><html><head><title>x</title></head><body><header><a href="/">Home</a></header><main id="main-content">' . $main . '</main><footer id="main-footer">' . $foot . '</footer></body></html>';
}

/**
 * How often is the check wrong about the examples of a file?
 *
 * @param string $file File in tests/law.
 * @param bool   $say  Print every mistake.
 * @return array n = decisions, false = says "missing" or "wrong" and it is not, blind = finds nothing where something is missing.
 */
function law_measure( $file, $say = false ) {
	$out  = array( 'n' => 0, 'false' => 0, 'blind' => 0 );
	$note = static function ( $id, $what, $want, $is, $bad ) use ( &$out, $say ) {
		++$out['n'];
		if ( $want !== $is ) {
			++$out[ $bad ? 'false' : 'blind' ];
			if ( $say ) {
				echo "  $id $what: wanted " . json_encode( $want ) . ', is ' . json_encode( $is ) . "\n";
			}
		}
	};
	$rules = 'GuardNgin_Law_My';
	foreach ( json_decode( file_get_contents( $file ), true ) as $one ) {
		$want = $one['expect'];
		if ( isset( $want['number'] ) ) {
			$page = GuardNgin_Law_Page::read( law_page( $one['html'] ) );
			$c    = $rules::facts( $page, array( 'home' ) )['company'];
			$note( $one['id'], 'name (' . implode( ' | ', $c['names'] ) . ')', $want['name'], (bool) $c['names'], $want['name'] );
			$note( $one['id'], 'number (' . $c['shown'] . ')', $want['number'], $c['number'], in_array( $want['number'], array( 'ok', 'old' ), true ) );
			$note( $one['id'], 'kind', 'unknown' === $want['kind'] ? '' : $want['kind'], $c['type'], ! in_array( $want['kind'], array( 'company', 'llp' ), true ) );
			continue;
		}
		$page = GuardNgin_Law_Page::read( law_page( '<p>Footer</p>', $one['html'] ) );
		$is   = $rules::facts( $page, array( 'policy' ) );
		$p    = $is['policy'];
		foreach ( array( 'ms', 'en' ) as $l ) {
			$has = in_array( $l, $want['langs'], true );
			$note( $one['id'], "language $l", $has, in_array( $l, $p['langs'], true ), $has );
		}
		foreach ( array( 'data', 'purpose', 'source', 'access', 'third', 'choice', 'must', 'else' ) as $part ) {
			$no  = in_array( $part, $want['missing'], true );
			$say_no = in_array( $part, $p['missing'], true ) || ( 'access' === $part && in_array( 'contact', $p['missing'], true ) );
			$note( $one['id'], "part $part missing", $no, $say_no, ! $no );
		}
		$note( $one['id'], 'template (' . implode( ' | ', $p['template'] ) . ')', $want['template'], (bool) $p['template'], ! $want['template'] );
		$is     += array( 'url' => 'https://' . $one['domain'] . '/privacy', 'is' => array( 'policy' ) );
		$is['company']['names'] = array( $one['company'] );
		$items  = array_column( $rules::judge( array( $is ), array( 'title' => $one['company'], 'host' => $one['domain'], 'sells' => false, 'policy' => array() ) ), null, 'id' );
		$alien  = isset( $items['law-policy-name'] );
		$note( $one['id'], 'somebody else (' . ( $alien ? $items['law-policy-name']['detail'] : '' ) . ')', $want['other_company'], $alien, ! $want['other_company'] );
	}
	return $out;
}

foreach ( array( 'get_posts' => array(), 'get_post_status' => 'publish', 'wp_specialchars_decode' => null ) as $law_name => $law_none ) {
	if ( ! function_exists( $law_name ) ) {
		// phpcs:ignore Squiz.PHP.Eval -- as WordPress has it, for a test alone.
		eval( 'function ' . $law_name . '( $x = null ) { return isset( $GLOBALS["law"]["' . $law_name . '"] ) ? $GLOBALS["law"]["' . $law_name . '"] : ' . ( null === $law_none ? '$x' : var_export( $law_none, true ) ) . '; }' );
	}
}
if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( $what = 'name' ) {
		return 'version' === $what ? '7.0' : 'Kedai Teh';
	}
}

if ( ! function_exists( 'url_to_postid' ) ) {
	/** As WordPress: 0 for an address that is no post, page or product. $GLOBALS['law']['ids'] = path => number, $GLOBALS['posts'] has the type. */
	function url_to_postid( $url ) {
		if ( isset( $GLOBALS['links'] ) ) {
			return (int) array_search( $url, $GLOBALS['links'], true ); // In the complete run this one is for test-redirect.php too.
		}
		$path = preg_replace( '~^https?://[^/]+~', '', $url );
		return isset( $GLOBALS['law']['ids'][ $path ] ) ? $GLOBALS['law']['ids'][ $path ] : 0;
	}
}

/** A database without pages with a form. $GLOBALS['law']['product'] = number of a product with a price. */
class Law_Db extends Fake_Db {
	public function get_col( $q ) {
		return is_string( $q ) && false !== strpos( $q, "'product'" ) && isset( $GLOBALS['law']['product'] ) ? array( $GLOBALS['law']['product'] ) : array(); // lane sells.
	}
	public function get_results( $q = null ) {
		$is = is_string( $q ) && false !== strpos( $q, "'_price'" ) && isset( $GLOBALS['law']['product'] );
		return $is ? array( (object) array( 'post_id' => $GLOBALS['law']['product'], 'meta_key' => '_price', 'meta_value' => '12.00' ) ) : parent::get_results( $q );
	}
}

/**
 * A website, and what the check says about it.
 *
 * @param array $pages Path => HTML, or code of the answer, or array( code, headers, body ).
 * @param array $more  options, law (see above).
 * @return array Items by id.
 */
function law_look( $pages, $more = array() ) {
	$more += array( 'options' => array(), 'law' => array(), 'home' => 'https://www.kedaiteh.com.my' );
	$GLOBALS['options'] = $more['options'] + $GLOBALS['options'];
	$GLOBALS['law']     = $more['law'];
	$GLOBALS['home']    = $more['home'];
	$GLOBALS['wpdb']    = new Law_Db();
	$was                = isset( $GLOBALS['pages'] ) ? $GLOBALS['pages'] : null;
	$GLOBALS['pages']   = isset( $more['law']['get_posts'] ) ? $more['law']['get_posts'] : array(); // In the complete run get_posts() is the one of test-headers.php.
	$links              = isset( $GLOBALS['links'] ) ? $GLOBALS['links'] : null;
	$GLOBALS['links']   = null; // See url_to_postid() above.
	$GLOBALS['asked']   = array();
	$GLOBALS['server']  = static function ( $url ) use ( $pages, $more ) {
		$path = 0 === strpos( $url, $more['home'] ) ? substr( $url, strlen( $more['home'] ) ) : $url;
		$is   = isset( $pages[ $path ] ) ? $pages[ $path ] : 404;
		if ( 0 === $is ) {
			return new WP_Error( 'x', 'cURL error 28: Operation timed out' );
		}
		return is_array( $is ) ? array( 'code' => $is[0], 'headers' => $is[1], 'body' => isset( $is[2] ) ? $is[2] : '' ) : array( 'code' => is_int( $is ) ? $is : 200, 'headers' => array( 'Content-Type' => 'text/html; charset=UTF-8' ), 'body' => is_int( $is ) ? 'x' : $is );
	};
	$items = null;
	GuardNgin_Job::clock( null ); // A test before can have started it.
	for ( $n = 0, $job = new GuardNgin_Job(); null === $items && $n < 50; $n++ ) {
		$items = GuardNgin_Runner::step( 'law', 'look', $job );
	}
	$GLOBALS['pages'] = $was;
	$GLOBALS['links'] = $links;
	unset( $GLOBALS['server'], $GLOBALS['home'] );
	$GLOBALS['wpdb'] = new Fake_Db();
	return array_column( (array) $items, null, 'id' );
}

/** A policy with every part in two languages. */
function law_policy( $name = 'Kedai Teh Sdn Bhd', $more = '' ) {
	foreach ( json_decode( file_get_contents( __DIR__ . '/law/policies-1.json' ), true ) as $one ) {
		if ( array( 'en', 'ms' ) === $one['expect']['langs'] && ! $one['expect']['missing'] && ! $one['expect']['template'] && ! $one['expect']['other_company'] ) {
			return str_replace( array( $one['company'], $one['domain'] ), array( $name, 'kedaiteh.com.my' ), $one['html'] ) . $more;
		}
	}
	return '';
}

/** A footer as it should be. */
function law_foot( $more = '' ) {
	return '<p>Copyright © ' . gmdate( 'Y' ) . ' Kedai Teh Sdn Bhd 202301012345 (1506267-A)</p><p><a href="/privacy-policy/">Privacy Policy</a> <a href="/contact/">Contact</a></p>' . $more;
}

group( 'law: how often is it wrong', static function () {
	// Written by somebody who did not know the patterns. Of the first run, before anything was corrected: footers 3 of 144 decisions wrong
	// (1 of them a false "missing"), policies 8 of 240 (7 of them). Now none, and it has to stay like that.
	foreach ( array( 'footers' => array( 2, 48, 144 ), 'policies' => array( 4, 20, 240 ) ) as $what => $want ) {
		$sum  = array( 'n' => 0, 'false' => 0, 'blind' => 0 );
		$many = 0;
		for ( $n = 1; $n <= $want[0]; $n++ ) {
			$file  = __DIR__ . "/law/$what-$n.json";
			$many += count( json_decode( file_get_contents( $file ), true ) );
			foreach ( law_measure( $file, true ) as $k => $v ) {
				$sum[ $k ] += $v;
			}
		}
		same( "examples: $what", array( $want[1], array( 'n' => $want[2], 'false' => 0, 'blind' => 0 ) ), array( $many, $sum ) );
	}
} );

group( 'law: footers that are easy to get wrong', static function () {
	$year = gmdate( 'Y' );
	foreach ( array(
		// HTML => names, number, type.
		array( "&copy; $year Kopi Fajar Sdn. Bhd. [202101004321 (1404620-V)]. All rights reserved.", 'Kopi Fajar Sdn. Bhd.', 'ok', 'company' ),
		array( "© 2019 - $year KOPI FAJAR SDN BHD(1404620V)", 'KOPI FAJAR SDN BHD', 'old', 'company' ),
		array( '<b>Kopi Fajar</b><br>Sdn Bhd<br>Company No: 1404620-V', 'Kopi Fajar Sdn Bhd', 'old', 'company' ),
		array( 'Kopi Fajar Sdn Bhd（202101004321）', 'Kopi Fajar Sdn Bhd', 'ok', 'company' ),
		array( 'Kopi Fajar Sdn&nbsp;Bhd &#8211; 2021 0100 4321', 'Kopi Fajar Sdn Bhd', 'ok', 'company' ),
		array( 'Kopi Fajar Sdn Bhd (20210100432)', 'Kopi Fajar Sdn Bhd', 'wrong', 'company' ),
		array( 'Kopi Fajar Sdn Bhd (202103004321)', 'Kopi Fajar Sdn Bhd', 'wrong', 'company' ), // The number of a business.
		array( 'Kopi Fajar PLT (LLP0012345-LGN)', 'Kopi Fajar PLT', 'old', 'llp' ),
		array( 'Kopi Fajar PLT 202104001234 (LLP0012345-LGN)', 'Kopi Fajar PLT', 'ok', 'llp' ),
		array( 'Fajar Enterprise (002345678-K)', '', 'old', 'business' ),
		array( 'Fajar Enterprise 201903123456 (SA0123456-X)', '', 'ok', 'business' ),
		array( 'Kopi Fajar Sdn Bhd<br>No. 12-A, Jalan Mawar 3, 47300 Petaling Jaya<br>Tel: 03-7806 1234 Fax 03-7806 1235', 'Kopi Fajar Sdn Bhd', 'none', 'company' ),
		array( 'Kopi Fajar Sdn Bhd<br>+60 12-345 6789<br>SST No: B16-1808-32000123', 'Kopi Fajar Sdn Bhd', 'none', 'company' ),
		array( 'Kopi Fajar Sdn Bhd<br>Licence No: 202001001234', 'Kopi Fajar Sdn Bhd', 'none', 'company' ),
		array( "© $year Kopi Fajar. Web design by Laman Biru Sdn Bhd (202001001234)", '', 'none', '' ),
		array( "© $year Kopi Fajar<br>Powered by<br>Laman Biru Sdn Bhd", '', 'none', '' ),
		array( "© $year Kopi Fajar Sdn Bhd (1404620-V) | Website by Laman Biru Sdn Bhd (202001001234)", 'Kopi Fajar Sdn Bhd', 'old', 'company' ),
		array( 'Fajar is a brand of Kopi Fajar Berhad 199001012345 (201234-H)', 'Kopi Fajar Berhad', 'ok', 'company' ),
		array( 'Hak Cipta Terpelihara © Kopi Fajar Sendirian Berhad. No. Syarikat: 202101004321', 'Kopi Fajar Sendirian Berhad', 'ok', 'company' ),
		array( '版权所有 © 法嘉咖啡 Kopi Fajar Sdn Bhd 公司注册号：202101004321', '法嘉咖啡 Kopi Fajar Sdn Bhd', 'ok', 'company' ),
		array( "© $year Kopi Fajar Industries (M) Sdn Bhd (201234-H). All Rights Reserved.", 'Kopi Fajar Industries (M) Sdn Bhd', 'old', 'company' ),
		array( "© $year (Kopi Fajar Sdn Bhd) 202101004321", 'Kopi Fajar Sdn Bhd', 'ok', 'company' ),
		array( "KOPI FAJAR SDN BHD<br>202101004321 (1404620-V)<br>© $year Kopi Fajar Sdn Bhd", 'KOPI FAJAR SDN BHD | Kopi Fajar Sdn Bhd', 'ok', 'company' ),
		array( "© $year Kopi Fajar", '', 'none', '' ),
		array( '<img src="/footer.png" alt="Kopi Fajar">', '', 'none', '' ),
	) as $n => $one ) {
		$page = GuardNgin_Law_Page::read( law_page( $one[0] ) );
		$c    = GuardNgin_Law_My::facts( $page, array( 'home' ) )['company'];
		same( "footer $n: " . trim( strip_tags( $one[0] ) ), array_slice( $one, 1 ), array( implode( ' | ', $c['names'] ), $c['number'], $c['type'] ) );
	}
} );

group( 'law: reading a page', static function () {
	$read = static function ( $html ) {
		return GuardNgin_Law_Page::read( $html );
	};
	$p = $read( '<html><head><script>var a = "Hidden Sdn Bhd";</script><style>x{}</style></head><body><header>Top</header><!-- Old Sdn Bhd --><article><footer class="entry-footer">Posted by A Sdn Bhd</footer></article><main>One</main><div class="et_pb_section_footer"><footer id="main-footer">B Sdn Bhd</footer></div><script>later()</script></body></html>' );
	same( 'footer: the one of the page', array( 'B Sdn Bhd', true, "Top\nPosted by A Sdn Bhd\nOne\nB Sdn Bhd" ), array( $p['foot'], $p['found'], $p['text'] ) );
	$p = $read( '<body><p>Text</p><p>B Sdn Bhd</p></body>' );
	same( 'footer: none', array( false, "Text\nB Sdn Bhd" ), array( $p['found'], $p['foot'] ) );
	same( 'footer: pictures', 1, $read( law_page( '<img src="a.png">' ) )['pictures'] );
	same( 'text: letters that are broken', true, is_string( $read( law_page( "Caf\xE9 Sdn Bhd" ) )['text'] ) );
	// A very long page on a server that switched the fast way of patterns off: still an answer, never "nothing there".
	$jit = ini_get( 'pcre.jit' );
	$max = ini_get( 'pcre.backtrack_limit' );
	ini_set( 'pcre.jit', '0' );
	$long = law_page( law_foot(), str_repeat( '<div class="et_pb_module x"><p>Some words about tea, coffee and more. <a href="/x/">Read more</a></p></div>', 9000 ) . '<script>' . str_repeat( 'var x = 1; ', 60000 ) . '</script>' );
	$t    = microtime( true );
	$p    = $read( $long );
	$c    = GuardNgin_Law_My::facts( $p, array( 'home', 'policy' ) );
	same( 'long page: company', array( array( 'Kedai Teh Sdn Bhd' ), 'ok' ), array( $c['company']['names'], $c['company']['number'] ) );
	same( 'long page: less than 6 seconds', true, microtime( true ) - $t < 6 ); // 0.2 on a Mac. It was 15 with PHP 7.4.
	ini_set( 'pcre.backtrack_limit', '1000' );
	$c = GuardNgin_Law_My::policy( law_policy() );
	same( 'patterns stopped: no part is called missing', array(), $c['missing'] );
	ini_set( 'pcre.jit', $jit );
	ini_set( 'pcre.backtrack_limit', $max );
	// Languages.
	same( 'languages: both', array( 'en', 'ms' ), GuardNgin_Law_Page::languages( (string) GuardNgin_Law_Page::text( law_policy() ) ) );
	same( 'languages: a name of a law is no language', array( 'en' ), GuardNgin_Law_Page::languages( str_repeat( 'We keep your data for the time that is needed and we do not sell it to any other company. ', 5 ) . 'Akta Perlindungan Data Peribadi 2010 dan Jabatan Perlindungan Data Peribadi' ) );
	same( 'languages: Chinese', array( 'zh' ), GuardNgin_Law_Page::languages( str_repeat( '我们会保护您的个人资料。', 12 ) ) );
	// The year behind the copyright is no change, everything else is one.
	same( 'sum: a new year', GuardNgin_Law_Page::sum( '© 2026 Kopi Fajar' ), GuardNgin_Law_Page::sum( '©  2027 Kopi  Fajar' ) );
	same( 'sum: a new name', false, GuardNgin_Law_Page::sum( '© 2026 Kopi Fajar' ) === GuardNgin_Law_Page::sum( '© 2026 Kopi Senja' ) );
} );

group( 'law: forms', static function () {
	$fields = '<input type="text" name="your-name"><input type="email" name="your-email"><textarea name="message"></textarea><input type="submit" value="Send">';
	foreach ( array(
		// HTML => kind, word about privacy. Null = no form that asks for personal data.
		'Contact Form 7'      => array( '<div class="wpcf7"><form class="wpcf7-form">' . $fields . '</form></div>', 'Contact Form 7', false ),
		'with a sentence'     => array( '<form class="wpcf7-form">' . $fields . '<p>By sending you accept our <a href="/x/">privacy policy</a>.</p></form>', 'Contact Form 7', true ),
		'link only'           => array( '<form class="wpcf7-form">' . $fields . '<a href="/privacy-policy/">Read this</a></form>', 'Contact Form 7', true ),
		// Seen on a real WordPress: a short page, and the menu above the form has the privacy policy.
		'only in the menu'    => array( '<header><nav><a href="/privacy-policy/">Privacy Policy</a></nav></header><main><h1>Contact us</h1><p>Write to us.</p><form class="wpcf7-form">' . $fields . '</form></main>', 'Contact Form 7', false ),
		'only in a menu, no tag for it' => array( '<div class="menu"><a href="/privacy-policy/">Privacy Policy</a></div><h1>Contact us</h1><form class="wpcf7-form">' . $fields . '</form>', 'Contact Form 7', false ),
		'only in a menu below' => array( '<form class="wpcf7-form">' . $fields . '</form><nav><a href="/privacy-policy/">Privacy Policy</a></nav>', 'Contact Form 7', false ),
		'beside it'           => array( '<div class="et_pb_contact"><form class="et_pb_contact_form">' . $fields . '</form></div><p>See our Privacy Notice.</p>', 'Divi', true ),
		'far away'            => array( '<form class="wpforms-form">' . $fields . '</form><p>' . str_repeat( 'Many words about tea. ', 40 ) . '</p><p>Privacy Policy</p>', 'WPForms', false ),
		'Malay'               => array( '<form class="elementor-form"><label>Nama</label><input type="text" name="form_fields[a]"><input type="tel" name="form_fields[b]" placeholder="Telefon"><p>Dasar Privasi</p></form>', 'Elementor', true ),
		'Chinese'             => array( '<div class="gform_wrapper"><form id="gform_1"><label>姓名</label><input type="text" name="input_1"><p>请阅读隐私政策</p></form></div>', 'Gravity Forms', true ),
		'only for Google'     => array( '<form class="wpforms-form">' . $fields . '<p>This site is protected by reCAPTCHA and the Google <a href="https://policies.google.com/privacy">Privacy Policy</a> and <a href="https://policies.google.com/terms">Terms of Service</a> apply.</p></form>', 'WPForms', false ),
		'newsletter'          => array( '<div class="et_pb_newsletter"><form><input type="email" name="et_pb_signup_email"></form></div>', 'Divi newsletter', false ),
		'search'              => array( '<form role="search"><input type="text" name="s" placeholder="Name of a product"></form>', null, null ),
		'login'               => array( '<form><input type="text" name="email"><input type="password" name="pwd"></form>', null, null ),
		'comment'             => array( '<form id="commentform" action="/wp-comments-post.php">' . $fields . '</form>', null, null ),
		'only hidden'         => array( '<form><input type="hidden" name="email"><input type="submit"></form>', null, null ),
	) as $name => $one ) {
		$f = GuardNgin_Law_Page::read( law_page( 'Privacy Policy', $one[0] ) )['forms'];
		same( "form: $name", array( $one[1], $one[2] ), $f ? array( $f[0]['kind'], $f[0]['privacy'] ) : array( null, null ) );
	}
	$asks = GuardNgin_Law_Page::read( law_page( '', '<form class="wpcf7-form"><label>Name</label><input type="text" name="your-name"><label>Contact Number</label><input type="text" name="contact-number"></form>' ) )['forms'][0]['asks'];
	same( 'form: a contact number is a phone number', array( 'name', 'phone' ), $asks );
	$sum = static function ( $n ) use ( $fields ) {
		return GuardNgin_Law_Page::read( law_page( '', '<form class="et_pb_contact_form">' . $fields . "<span>$n</span></form>" ) )['forms'][0]['sum'];
	};
	$near = static function ( $before, $after, $foot = '' ) use ( $fields ) {
		$form = '<form class="wpcf7-form">' . $fields . '</form>';
		return GuardNgin_Law_Page::read( law_page( $foot ? '<p>Tea</p>' . $form : 'x', $before . ( $foot ? '' : $form ) . $after ) )['forms'][0]['near'];
	};
	same( 'form: the text beside it', array( true, false, false ), array( $near( '<p>One.</p>', 'x' ) === $near( '<p>One.</p>', 'x' ), $near( '<p>One.</p>', 'x' ) === $near( '<p>Two.</p>', 'x' ), $near( '<p>One.</p>', 'x' ) === $near( '<p>One.</p>', 'y' ) ) );
	same( 'form: in the footer, the page above it is not beside it', true, $near( '<p>One.</p>', '', 'foot' ) === $near( '<p>Two.</p>', '', 'foot' ) );
	same( 'form: another sum to solve is no change', $sum( '3 + 9 =' ), $sum( '12 + 4 =' ) );
} );

group( 'law: sentences of many templates', static function () {
	// What a sentence says of the parts of the notice. Empty: it has their words, and says none of them. Seen on real websites, and written
	// again with other words: with such a sentence a part counted as found that is not there. Every name behind "third" is let through.
	foreach ( array(
		array( '', 'By browsing this website you accept our privacy notice and agree to its terms.' ),
		array( '', 'By accessing this website you agree to be bound by this Privacy Policy.' ),
		array( '', 'We can update this notice on any day. Please come back to this page for the newest information.' ),
		array( '', 'We reserve the right to amend this Privacy Policy at any time. Changes to your personal data rights will be shown on this page.' ),
		array( '', 'This notice does not cover information that was collected on paper or via the telephone.' ),
		array( '', 'This Privacy Policy tells you what we do with personal data.' ),
		array( '', 'This page has a list with the privacy notice of each partner.' ),
		array( '', 'For more information about cookies, please see the information on this page.' ),
		array( '', 'The counter has no information that shows who a person is.' ),
		array( '', 'We cannot guarantee the security of data that is sent over the internet.' ),
		array( '', 'No method of transmission over the internet is completely secure, and we cannot promise that nothing will happen.' ),
		array( '', 'If you do not agree with this policy, please do not use our website.' ),
		array( '', 'If you do not agree to these terms, you should not use this website.' ),
		array( '', 'Our website is made for adults and not for children.' ),
		array( '', 'We are not responsible for the privacy practices of other websites.' ),
		array( '', 'We keep your personal data as long as it is required by law.' ),
		array( '', 'Your personal data is required to be kept safe, and we take that seriously.' ),
		array( '', 'We protect your personal data with passwords and locked rooms.' ),
		array( '', 'We respect your privacy and take good care of your data.' ),
		array( '', 'We are committed to complying with the Personal Data Protection Act 2010.' ),
		array( '', 'Our website may have links to other websites. We encourage you to read their privacy policies.' ),
		array( '', 'Dengan menggunakan laman web ini, anda bersetuju dengan dasar privasi ini.' ),
		array( '', 'Kami boleh mengemas kini dasar privasi ini dari semasa ke semasa.' ),
		array( '', 'Kami melindungi data peribadi anda dengan baik.' ),
		array( '', 'Jika anda tidak bersetuju dengan dasar ini, sila jangan gunakan laman web ini. Kami tidak bertanggungjawab.' ),
		array( '', '使用本网站即表示您同意本隐私政策。' ),
		array( '', '我们可能会不时更新本隐私政策的信息。' ),
		array( '', '我们非常重视您的隐私。' ),
		array( 'contact', 'If you have questions about this policy, please contact us.' ),
		array( 'purpose', 'We use your personal data to answer your enquiry.' ),
		array( 'purpose', 'Your data is collected for the purpose of sending you a quotation.' ),
		array( 'purpose', 'We use what we collect in some ways, such as to run our shop.' ),
		array( 'purpose', 'Such information helps us to make better tea.' ),
		array( 'source', 'We collect the data that you give us when you fill in a form.' ),
		array( 'source', 'When you open a page, we automatically collect the name of your browser.' ),
		array( 'source', 'If you write to our shop, we may receive more details of your order.' ),
		array( 'access', 'You have the right to ask for a copy of your personal data and to correct it.' ),
		array( 'access', 'You can ask us to update your details at any time.' ),
		array( 'access', 'You may request access to the personal data that we hold about you and correct any mistake.' ),
		array( 'access', 'You may request that we correct any detail that you think is wrong.' ),
		array( 'access', 'Each customer may access the details that we have, and ask that they are corrected or updated.' ),
		array( 'access', 'Please write to us if you wish to see what information we have about you.' ),
		array( 'choice', 'You may withdraw your consent at any time.' ),
		array( 'choice', 'You can ask us to stop sending you messages.' ),
		array( 'choice', 'You may ask that we restrict how your personal data is used.' ),
		array( 'choice', 'You can opt out of our weekly tea letter.' ),
		array( 'choice', 'You can ask us to delete your personal data.' ),
		array( 'must', 'Fields with a star are mandatory, all others are voluntary.' ),
		array( 'must', 'Name and email address are required fields.' ),
		array( 'must', 'You must provide your name and phone number.' ),
		array( 'else', 'If you do not give us this data, we cannot answer your enquiry.' ),
		array( 'else', 'Without your phone number we are not able to deliver your order.' ),
		array( 'else', 'Failure to supply the data may result in us being unable to process your request.' ),
		array( 'else', 'If you choose not to provide the information, we may not be able to help you.' ),
		array( 'else', 'Jika anda tidak memberikan data ini, kami tidak dapat membalas pertanyaan anda.' ),
		array( 'third', 'We share your data with our courier.' ),
		array( 'third', 'We do not sell your personal data to anybody.' ),
		array( 'third', 'We may disclose your data to our service providers.' ),
	) as list( $want, $text ) ) {
		$is = array_values( array_diff( array_keys( GuardNgin_Law_My::PARTS ), GuardNgin_Law_My::policy( $text )['missing'] ) );
		same( "sentence: $text", array( $want ? array( $want ) : array() ), array( $want ? array_values( array_intersect( array( $want ), $is ) ) : array_values( array_diff( $is, array( 'third' ) ) ) ) );
	}
	// Cookies and technical data: words of their own, and they never count where people type something in. So the part stays "missing" here.
	foreach ( array(
		array( 'data', 'Our server keeps your IP address for a month.' ),
		array( 'data', 'We see the type of your browser and the pages that you open.' ),
		array( 'data', 'The cookies remember your language and count your visits.' ),
		array( 'data', 'Kami menyimpan alamat IP dan jenis pelayar anda.' ),
		array( 'data', 'Kuki ini mengingati bahasa anda.' ),
		array( 'data', '我们会看到您的 IP 地址和浏览器类型。' ),
		array( 'data', '这些 Cookie 会记住您的语言。' ),
		array( 'source', 'Your browser sends us your IP address with every page.' ),
		array( 'source', 'Our server records each visit.' ),
		array( 'source', 'Pelayan kami merekodkan setiap lawatan.' ),
		array( 'source', '您的浏览器会把 IP 地址发送给我们。' ),
		array( 'choice', 'You can turn cookies off in your browser.' ),
		array( 'choice', 'Most browsers let you control cookies in their settings.' ),
		array( 'choice', 'Cookies can be blocked in the settings of your browser.' ),
		array( 'choice', 'Anda boleh menyekat kuki dalam tetapan pelayar anda.' ),
		array( 'choice', '您可以在浏览器中拒绝或删除 Cookie。' ),
		array( 'must', 'You can refuse the cookies.' ),
		array( 'must', 'Only the cookie for the language is necessary.' ),
		array( 'must', 'Anda boleh menolak kuki.' ),
		array( 'must', '您可以拒绝 Cookie。' ),
		array( 'else', 'If you block cookies, some parts of the website may not work.' ),
		array( 'else', 'Some pages may not work properly when you turn cookies off.' ),
		array( 'else', 'If you choose to reject cookies, this could affect certain features of our website.' ),
		array( 'else', 'Jika anda menyekat kuki, sebahagian laman web mungkin tidak berfungsi.' ),
		array( 'else', '如果您拒绝 Cookie，网站的部分功能可能无法使用。' ),
	) as list( $want, $text ) ) {
		$p = GuardNgin_Law_My::policy( $text );
		same( "by itself: $text", array( true, true ), array( in_array( $want, $p['missing'], true ), in_array( $want, $p['auto'], true ) ) );
	}
	foreach ( array(
		'We use cookies.',
		'We use cookies to improve your experience.',
		'By using this website you accept our cookies.',
		'Our cookies do not store personal data.',
		'Our cookies don\'t collect your name.',
		'If you do not agree to these terms, you should not use this website.',
		'Our website may have links to other websites. We encourage you to read their privacy policies.',
		'We protect your personal data with passwords and locked rooms.',
		'We respect your privacy and take good care of your data.',
		'Laman web ini menggunakan kuki.',
		'Kuki kami tidak menyimpan data peribadi.',
		'Kami melindungi data peribadi anda dengan baik.',
		'本网站使用 Cookie。',
		'我们的 Cookie 不会收集您的姓名。',
		'使用本网站即表示您同意本隐私政策。',
	) as $text ) {
		same( "by itself, says nothing: $text", array(), GuardNgin_Law_My::policy( $text )['auto'] );
	}
	foreach ( array(
		array( 'email', 'We collect your email address.' ),
		array( 'email', 'We collect your email address when you join our newsletter.' ),
		array( 'email', "We collect the following data:\nEmail address\n" ),
		array( 'email', 'Your email address is only used to send you our tea letter.' ),
		array( 'email', 'To join you have to enter an e-mail address.' ),
		array( 'email', 'Kami mengumpul alamat e-mel anda untuk surat berita.' ),
		array( 'email', 'E-mel anda disimpan selama setahun.' ),
		array( 'email', '我们会收集您的电邮地址。' ),
		array( 'email', '您的邮箱只用于发送通讯。' ),
		array( 'phone', 'We keep your phone number for a year.' ),
		array( 'phone', 'Kami menyimpan nombor telefon anda.' ),
		array( 'phone', '我们会保存您的手机号码。' ),
		array( '', 'You can send your question to our email address.' ),
		array( '', 'We do not collect your email address.' ),
		array( '', "We keep your data safe\nEmail address: hello@kedaiteh.com.my\nPhone number: +60 3-1234 5678\n" ),
		array( '', "Kedai Teh Holdings Sdn Bhd\nEmail address\n" ),
		array( '', "Kami menyimpan data dengan selamat\nE-mel: hello@kedaiteh.com.my\n" ),
		array( '', 'If you have questions, use our email address or our phone number.' ),
		array( '', 'We send you an email when this policy changes.' ),
		array( '', 'Contact us by email or by phone.' ),
		array( '', 'Sila gunakan e-mel kami jika ada soalan.' ),
		array( '', '请使用我们的电邮联系我们。' ),
	) as list( $want, $text ) ) {
		$p = GuardNgin_Law_My::policy( $text );
		same( "one thing: $text", array( true, $want ? array( $want ) : array() ), array( in_array( 'data', $p['missing'], true ), $p['asked'] ) );
	}
	// A right that the text gives only to people in other countries.
	$far = static function ( $text ) {
		$p = GuardNgin_Law_My::policy( $text );
		return array( in_array( 'access', $p['missing'], true ), $p['far'] );
	};
	same( 'abroad: only for people in Europe', array( true, array( 'access' ) ), $far( 'If you are a European resident, you may ask to access your personal data and to have it corrected.' ) );
	same( 'abroad: only for people in California', array( true, array( 'access' ) ), $far( 'As a resident of California you can see your data and correct it.' ) );
	same( 'abroad: for everybody too', array( false, array() ), $far( 'If you are a European resident, you may ask to access and correct your data. All other visitors can ask us to correct their data too.' ) );
	same( 'abroad: Malaysia is not abroad', array( false, array() ), $far( 'If you are a resident of Malaysia, you may ask to access your personal data and to have it corrected.' ) );
	foreach ( array( 'Last update: 3rd Nov 2020' => true, 'Last updated on 3 November 2020' => true, 'Date: 1 January 2024' => true, 'Tarikh kemas kini: 1 Januari 2024' => true, 'We work since 2004.' => false ) as $text => $want ) {
		same( "date: $text", $want, GuardNgin_Law_My::policy( $text )['date'] );
	}
	same( 'template: the known writing mistake', array( 'webste' ), GuardNgin_Law_My::policy( 'We use your data to improve our webste.' )['template'] );
	// Who is named? An address of a page names nobody, and "for clarity" is no service.
	$named = static function ( $text ) {
		return array_values( array_intersect( array( 'Microsoft Clarity', 'Meta Pixel' ), GuardNgin_Law_My::policy( $text )['named'] ) );
	};
	same( 'named: an address', array(), $named( 'Bing: https://advertise.bingads.microsoft.com/en-us/resources. For the sake of clarity: we use meta data.' ) );
	same( 'named: by its name', array( 'Microsoft Clarity', 'Meta Pixel' ), $named( 'We use Microsoft Clarity and the Meta Pixel.' ) );
} );

group( 'law: what follows visitors', static function () {
	foreach ( array(
		'Google Analytics'   => '<script async src="https://www.googletagmanager.com/gtag/js?id=G-ABC1234567"></script>',
		'Google Ads'         => '<script type="rocketlazyloadscript" data-rocket-src="https://www.googletagmanager.com/gtag/js?id=AW-123456789"></script>',
		'Google Tag Manager' => '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-ABCD12"></iframe></noscript>',
		'Meta Pixel'         => "<script>fbq('init', '123456789');</script>",
		'TikTok'             => "<script>ttq.load('ABC');</script>",
		'LinkedIn'           => '<script>_linkedin_partner_id = "1";</script>',
		'Microsoft Clarity'  => '<script src="https://www.clarity.ms/tag/abc"></script>',
	) as $name => $html ) {
		same( "tracker $name", array( $name ), GuardNgin_Law_Page::read( law_page( 'x', $html ) )['trackers'] );
	}
	same( 'tracker: a link to Facebook is none', array(), GuardNgin_Law_Page::read( law_page( '<a href="https://www.facebook.com/x">Facebook</a><a href="https://www.linkedin.com/x">LinkedIn</a>' ) )['trackers'] );
} );

group( 'law: which country', static function () {
	$is = static function ( $host, $foot, $shop = '' ) {
		$GLOBALS['home']    = 'https://' . $host;
		$GLOBALS['options'] = $shop ? array( 'active_plugins' => array( 'woocommerce/woocommerce.php' ), 'woocommerce_default_country' => $shop ) : array();
		$out                = GuardNgin_Law::country( $foot );
		unset( $GLOBALS['home'] );
		return $out;
	};
	same( 'country: domain', 'MY', $is( 'www.kopi.com.my', 'Hello' ) );
	same( 'country: name in the footer', 'MY', $is( 'kopi.com', 'Kopi Fajar Sdn Bhd' ) );
	same( 'country: address', 'MY', $is( 'kopi.com', "12, Jalan Mawar\n47300 Petaling Jaya, Selangor" ) );
	same( 'country: phone', 'MY', $is( 'kopi.com', '+60 12-345 6789' ) );
	same( 'country: only the word', '', $is( 'kopi.com', 'We deliver to Malaysia and Thailand' ) );
	same( 'country: the web designer is here, the website not', '', $is( 'kopi.com', 'Website by Laman Biru Sdn Bhd' ) );
	same( 'country: shop', 'MY', $is( 'kopi.com', 'Hello', 'MY:SGR' ) );
	same( 'country: shop as it comes', '', $is( 'kopi.com', 'Hello', 'US:CA' ) );
	same( 'country: two of them in the footer', '', $is( 'kopi.com', "Kopi Fajar Sdn Bhd\nKopi Fajar Pte Ltd" ) );
	same( 'country: they do not agree', '', $is( 'kopi.my', 'Kopi Fajar Pte Ltd' ) );
	same( 'country: Singapore', 'SG', $is( 'kopi.com', 'Kopi Fajar Pte. Ltd. Singapore 068808' ) );
	same( 'country: everybody has this ending', '', $is( 'kopi.co', 'Hello' ) );
	same( 'country: nonsense', false, GuardNgin_Law::set_country( 'Malaysia' )['ok'] );
	same( 'country: a person said it', array( true, 'SG' ), array( GuardNgin_Law::set_country( 'sg' )['ok'], GuardNgin_Law::country( 'Kopi Fajar Sdn Bhd' ) ) );
	GuardNgin_Law::set_country( 'auto' );
	same( 'country: guess again', 'MY', $is( 'kopi.com', 'Kopi Fajar Sdn Bhd' ) );

	$i = law_look( array( '/' => law_page( 'Hello' ) ), array( 'home' => 'https://kopi.com' ) );
	same( 'unknown country: one question, nothing is called fine', array( array( 'law-country' ), 'ask', 'Not looked at yet: which country?' ), array( array_keys( $i ), $i['law-country']['status'], $i['law-country']['title'] ) );
	$i = law_look( array( '/' => law_page( 'Kopi Fajar Pte Ltd' ) ), array( 'home' => 'https://kopi.com' ) );
	same( 'country without rules', array( array( 'law-country' ), 'info', 'never' ), array( array_keys( $i ), $i['law-country']['status'], $i['law-country']['unknown'] ) );
} );

group( 'law: a website from start to end', static function () {
	$form = '<form class="wpcf7-form"><input type="text" name="your-name"><input type="email" name="your-email"></form>';
	$good = array(
		'/'                => law_page( law_foot() ),
		'/privacy-policy/' => law_page( law_foot(), law_policy() ),
		'/contact/'        => law_page( law_foot(), $form . '<p><a href="/privacy-policy/">Privacy Policy</a></p>' ),
	);
	$i    = law_look( $good );
	same( 'good: nothing to do', array(), array_keys( array_filter( $i, static function ( $x ) {
		return in_array( $x['status'], array( 'ask', 'fix', 'tip' ), true );
	} ) ) );
	same( 'good: what was looked at', array( 'law-company', 'law-policy', 'law-policy-language', 'law-policy-parts', 'law-forms', 'law-tracking', 'law-note' ), array_keys( $i ) );
	same( 'good: one full stop, no blank at the end', 0, preg_match( '~[^.]\.\.(?!\.)|\s"~', wp_json_encode( array_column( $i, 'detail' ) ) ) );
	same( 'good: it never says that a website is lawful', 0, preg_match( '~\b(?:lawful|legal\b(?! advice)|illegal|compliant)~i', wp_json_encode( $i ) ) );
	same( 'good: pages', 3, count( $GLOBALS['asked'] ) );
	same( 'good: nothing is kept', array(), GuardNgin_Law::all()['week'] );

	$bad  = array(
		'/'                => law_page( '© Kedai Teh', "<script>fbq('init', '1');</script>" ),
		'/privacy-policy/' => law_page( '© Kedai Teh', '<p>We at [Company Name] keep your name and email address for the purpose of answering you.</p>' . str_repeat( '<p>We take care of your data and we do not lose it.</p>', 5 ) ),
	);
	$bad['/'] = str_replace( '</main>', $form . '<a href="/privacy-policy/">Privacy</a></main>', $bad['/'] );
	$i        = law_look( $bad );
	$todo     = array();
	foreach ( $i as $id => $x ) {
		if ( 'ask' === $x['status'] ) {
			$todo[ $id ] = isset( $x['who'] ) ? $x['who'] : 'wp-admin';
		}
	}
	// The owner's rule: only what a person can do in wp-admin in a minute is "To do". The rest is work for our team.
	same( 'bad: what, and who', array( 'law-company' => 'team', 'law-policy-link' => 'wp-admin', 'law-policy-language' => 'team', 'law-policy-parts' => 'team', 'law-policy-template' => 'wp-admin', 'law-tracking' => 'team' ), $todo );
	same( 'bad: every one can be answered', array(), array_filter( $i, static function ( $x ) {
		return 'ask' === $x['status'] && ( empty( $x['sum'] ) || $x['fix'] );
	} ) );

	// One form on two pages, two of one kind on one page. Divi keeps a copy in every page, so every place is named.
	$two = '<form class="wpcf7-form"><p>For a person</p><input type="text" name="your-name"><input type="tel" name="phone"></form><form class="wpcf7-form"><p>For a company</p><input type="text" name="company-name"><input type="email" name="email"></form>';
	$i   = law_look( array( '/' => law_page( law_foot(), '<p>Tea.</p>' . $form ), '/contact/' => law_page( law_foot(), '<p>Write to us.</p>' . $form . $two ) ) + $good );
	same( 'forms: every place', array( 'Forms where no word about privacy was found: 3', 1 ), array( $i['law-forms']['title'], preg_match( '~: Contact Form 7 \(home page, /contact/\), Contact Form 7 \(/contact/\), 2 forms\. Advice~', $i['law-forms']['detail'] ) ) );
	$i   = law_look( array( '/privacy-policy/' => law_page( law_foot(), '<p>We use your data to answer you.</p><p>If you are a European resident, you may ask to access your data and to correct it.</p>' . str_repeat( '<p>We take care of your data and we do not lose it.</p>', 9 ) ) ) + $good );
	same( 'policy: a right only for others', 1, preg_match( '~correct their data \(the text says it only to people in Europe or another country\)~', $i['law-policy-parts']['detail'] ) );

	// Without a policy.
	$i = law_look( array( '/' => law_page( law_foot() ) ), array( 'options' => array( 'wp_page_for_privacy_policy' => 3 ), 'law' => array( 'get_post_status' => 'draft' ) ) );
	same( 'policy: a link that does not open', array( 'ask', 'The privacy policy does not open' ), array( $i['law-policy-closed']['status'], $i['law-policy-closed']['title'] ) );
	$i = law_look( array( '/' => law_page( 'Kedai Teh Sdn Bhd 202301012345' ) ), array( 'options' => array( 'wp_page_for_privacy_policy' => 3 ), 'law' => array( 'get_post_status' => 'draft' ) ) );
	same( 'policy: only a draft', array( 'ask', 'team', 1 ), array( $i['law-policy']['status'], $i['law-policy']['who'], preg_match( '~is not published~', $i['law-policy']['detail'] ) ) );
	$i = law_look( array( '/' => law_page( str_replace( '/privacy-policy/', 'https://files.example.org/privacy.pdf', law_foot() ) ) ) );
	same( 'policy: a file', array( 'info', 'never' ), array( $i['law-policy']['status'], $i['law-policy']['unknown'] ) );
	$i = law_look( array( '/privacy-policy/' => law_page( law_foot(), '<img src="policy.png">' ) ) + $good );
	same( 'policy: a picture', 'The privacy policy has almost no text', $i['law-policy']['title'] );
	$i = law_look( array( '/privacy-policy/' => law_page( law_foot(), law_policy( 'Restoran Senja Sdn Bhd' ) ) ) + $good );
	same( 'policy: of somebody else', array( 'ask', 'team', 1 ), array( $i['law-policy-name']['status'], $i['law-policy-name']['who'], preg_match( '~Restoran Senja Sdn Bhd~', $i['law-policy-name']['detail'] ) ) );

	// Another way to write the tags.
	$p = GuardNgin_Law_Page::read( law_page( '<A HREF=/privacy-policy/ class=x>Privacy Policy</A><a class="y" href=\'/terms/\'>Terms</a><abbr>x</abbr><a name="z">Z</a>' ) );
	same( 'links: with other quotes and without', array( array( 'href' => '/privacy-policy/', 'text' => 'Privacy Policy', 'foot' => true ), array( 'href' => '/terms/', 'text' => 'Terms', 'foot' => true ) ), array_slice( $p['links'], 1 ) );

	// The two languages are two pages.
	$en = str_repeat( '<p>We use your personal data for the purpose of answering you and we do not sell it to any other company.</p>', 6 );
	$ms = str_repeat( '<p>Kami menggunakan data peribadi anda untuk menjawab pertanyaan dan kami tidak menjualnya kepada pihak lain.</p>', 6 );
	$i  = law_look( array( '/privacy-policy/' => law_page( law_foot(), $en . '<a href="/ms/dasar/" hreflang="ms-MY">BM</a>' ), '/ms/dasar/' => law_page( law_foot(), $ms ) ) + $good );
	same( 'policy: two pages', 'ok', $i['law-policy-language']['status'] );
	// One page with a button that changes the language: both texts are in it, and one of them is hidden.
	$i = law_look( array( '/privacy-policy/' => law_page( law_foot(), '<button data-lang="ms">BM</button><div lang="en">' . $en . '</div><div lang="ms" hidden style="display:none">' . $ms . '</div>' ) ) + $good );
	same( 'policy: one page that changes the language', 'ok', $i['law-policy-language']['status'] );
	// Who helps, and who checks it. Nobody has to write it alone, and no second page is asked for.
	$i = law_look( array( '/privacy-policy/' => law_page( law_foot(), $en ) ) + $good );
	same( 'policy: a language is missing', array( 'team', true, true ), array( $i['law-policy-language']['who'], false !== strpos( $i['law-policy-language']['detail'], 'No second page is needed' ), false !== strpos( $i['law-policy-language']['detail'], 'A language is missing? Add it, and let a lawyer check it.' ) ) );
	$i = law_look( array( '/privacy-policy/' => law_page( law_foot(), $en . '<a href="/ms/">BM</a>' ), '/ms/' => law_page( law_foot(), str_repeat( '<p>Kami menjual teh dan kopi yang sedap untuk anda dan keluarga anda.</p>', 9 ) ) ) + $good );
	same( 'policy: the home page in Malay is no policy', 'Privacy policy, not found in: Bahasa Malaysia', $i['law-policy-language']['title'] );
} );

group( 'law: a website without a form', static function () {
	$en   = array(
		'cookies'   => '<p>Kedai Teh Sdn Bhd respects your privacy. Our cookies remember your language and count your visits. We use them to make the website better. They are placed on your device when you visit us. You can block or delete cookies in the settings of your browser. Then some parts of the website may not work. We share the numbers with Google. You can ask us to see your data and to correct it: contact us on +60 3-1234 5678.</p>',
		'technical' => '<p>Kedai Teh Sdn Bhd respects your privacy. Your browser sends us your IP address and the type of your browser with every page. We use this to keep the website safe. Nobody else gets it, and we do not sell it. Cookies can be refused. If you refuse them, some pages may not work. You can ask us to see your data and to correct it: contact us on +60 3-1234 5678.</p>',
		'nothing'   => '<p>Kedai Teh Sdn Bhd respects your privacy. We use cookies to improve your experience. We collect data directly from you. We do not sell it. You can withdraw your consent. It is voluntary, but without your data we cannot help you. You can ask us to see your data and to correct it: contact us on +60 3-1234 5678.</p>',
	);
	$form = '<form class="wpcf7-form"><p>Privacy Policy</p><input type="text" name="your-name"><input type="email" name="your-email"></form>';
	$look = static function ( $text, $more = '', $site = array() ) {
		return law_look( array( '/' => law_page( law_foot(), '<h1>Tea</h1><p>Welcome to our tea house.</p>' ), '/privacy-policy/' => law_page( law_foot(), '<h1>Privacy Policy</h1>' . $text . $text ), '/contact/' => law_page( law_foot(), '<h1>Contact</h1><p>Call us.</p>' . $more ) ), $site )['law-policy-parts'];
	};
	$asks = static function ( $i ) {
		return array( $i['status'], 'ask' === $i['status'] ? strtok( $i['detail'], '.' ) : '', preg_match( '~No form that asks for personal data was found, so~', $i['detail'] ) );
	};
	$all  = 'Please look for: which data is collected, ';
	same( 'no form: cookies are what is collected', array( 'ok', '', 1 ), $asks( $look( $en['cookies'] ) ) );
	same( 'no form: technical data too', array( 'ok', '', 1 ), $asks( $look( $en['technical'] ) ) );
	same( 'no form: "we use cookies" says nothing of the data', array( 'ask', 'Please look for: which data is collected', 0 ), $asks( $look( $en['nothing'] ) ) );
	same( 'a form asks for a name: cookies are not enough', array( 'ask', $all . 'how people can limit the use, which data is obligatory and which is not, what happens without the data', 0 ), $asks( $look( str_replace( 'block or delete', 'refuse', $en['cookies'] ), $form ) ) );
	same( 'a form: technical data is not enough', 'ask', $look( $en['technical'], $form )['status'] );
	same( 'a form of Google: not enough', 'ask', $look( $en['cookies'], '<iframe src="https://docs.google.com/forms/d/e/x/viewform"></iframe>' )['status'] );
	// A newsletter asks for one thing only.
	$rest = ' We use it to send you our tea letter, and we get it directly from you. We do not sell it. You can unsubscribe at any time. It is voluntary, but without it we cannot send you the letter. You can ask us to see your data and to correct it: contact us on +60 3-1234 5678.</p>';
	$mail = '<p>Kedai Teh Sdn Bhd respects your privacy. We collect your email address.' . $rest;
	$news = '<form class="mc4wp-form"><p>Privacy Policy</p><input type="email" name="EMAIL"></form>';
	$only = static function ( $i ) {
		return array( $i['status'], 'ask' === $i['status'] ? strtok( $i['detail'], '.' ) : '', preg_match( '~No form that was found asks for a name~', $i['detail'] ) );
	};
	$no   = array( 'ask', 'Please look for: which data is collected', 0 );
	same( 'newsletter: the email address is enough', array( 'ok', '', 1 ), $only( $look( $mail, $news ) ) );
	same( 'newsletter: the text does not say what it collects', $no, $only( $look( str_replace( 'We collect your email address.', 'We collect your data.', $mail ), $news ) ) );
	same( 'newsletter, and a form that asks for a name', $no, $only( $look( $mail, $news . $form ) ) );
	same( 'newsletter, and a form of Google', $no, $only( $look( $mail, $news . '<iframe src="https://docs.google.com/forms/d/e/x/viewform"></iframe>' ) ) );
	same( 'newsletter with a phone number that the text does not name', $no, $only( $look( $mail, str_replace( '</form>', '<input type="tel" name="phone"></form>', $news ) ) ) );
	same( 'the text names it too', array( 'ok', '', 1 ), $only( $look( str_replace( 'email address.', 'email address and your phone number.', $mail ), str_replace( '</form>', '<input type="tel" name="phone"></form>', $news ) ) ) );
	same( 'newsletter: cookies are not enough', 'ask', $look( $en['cookies'], $news )['status'] );
	same( 'newsletter: name and email address in the text, as before', array( 'ok', '', 0 ), $only( $look( str_replace( 'your email', 'your name and your email', $mail ), $news ) ) );
	// The answer "looked at, all right" ends when a form comes.
	same( 'a form comes: another sum', true, $look( $en['nothing'] )['sum'] !== $look( $en['cookies'], $form )['sum'] );
	// A shop asks for a name in its checkout, which is not opened.
	$page = array( 'url' => 'https://www.kedaiteh.com.my/privacy-policy/', 'is' => array( 'policy' ) ) + GuardNgin_Law_My::facts( GuardNgin_Law_Page::read( law_page( law_foot(), $en['cookies'] . $en['cookies'] ) ), array( 'policy' ) );
	foreach ( array( 'no shop' => false, 'a shop' => true ) as $name => $sells ) {
		$i = array_column( GuardNgin_Law_My::judge( array( $page ), array( 'title' => 'Kedai Teh', 'host' => 'www.kedaiteh.com.my', 'sells' => $sells, 'policy' => array() ) ), null, 'id' );
		same( "$name: cookies", $sells ? 'ask' : 'ok', $i['law-policy-parts']['status'] );
	}
} );

group( 'law: a page that gives no answer', static function () {
	$site = array( '/' => law_page( law_foot() ), '/privacy-policy/' => law_page( law_foot(), law_policy() ), '/contact/' => 0 );
	$i    = law_look( array( '/' => 0 ) );
	same( 'home page: nothing is said about the company', array( 'law-not-read' ), array_keys( $i ) );
	same( 'home page: tried again', 'try', $i['law-not-read']['unknown'] );
	$i = law_look( array( '/privacy-policy/' => 503, '/contact/' => 404 ) + $site );
	same( 'policy: not called missing', array( false, false, true ), array( isset( $i['law-policy'] ), isset( $i['law-policy-language'] ), isset( $i['law-not-read'] ) ) );
	$i = law_look( $site );
	same( 'contact: the rest is known', array( 'ok', 'ok', 'try' ), array( $i['law-company']['status'], $i['law-policy']['status'], $i['law-not-read']['unknown'] ) );
	same( 'week: what is kept', array( 3, 1, 2 ), array( GuardNgin_Law::all()['week']['n'], count( GuardNgin_Law::all()['week']['dark'] ), count( GuardNgin_Law::all()['week']['pages'] ) ) );
	// The next night opens only what gave no answer.
	GuardNgin_Runner::$timed                = true;
	$GLOBALS['options']['guardngin_round'] = array( 'kind' => 'daily', 'started' => time() );
	$i = law_look( array( '/contact/' => law_page( law_foot() ) ) + $site );
	same( 'next night: one page', array( array( 'https://www.kedaiteh.com.my/contact/' ), false, 'ok', array() ), array( $GLOBALS['asked'], isset( $i['law-not-read'] ), $i['law-policy-parts']['status'], GuardNgin_Law::all()['week'] ) );
	// Ten are the most of a week, also with the nights.
	law_look( $site );
	$w      = GuardNgin_Law::all();
	$w['week']['n'] = 10;
	$GLOBALS['options']['guardngin_law'] = $w;
	law_look( $site );
	same( 'next night: ten were opened', array(), $GLOBALS['asked'] );
	GuardNgin_Runner::$timed = false;
	$many = array();
	$list = '';
	foreach ( range( 1, 20 ) as $n ) {
		$many[ "/privacy-$n/" ] = law_page( law_foot(), $n );
		$list                  .= "<a href=\"/privacy-$n/\">Privacy Policy $n</a>";
	}
	$GLOBALS['options']['guardngin_round'] = array( 'kind' => 'weekly', 'started' => time() );
	law_look( array( '/' => law_page( law_foot( $list ) ) ) + $many + $site );
	same( 'never more than ten pages', true, count( $GLOBALS['asked'] ) <= 10 );
	// PHP is stopped half-way: the job goes on where it was.
	$GLOBALS['options'] = array();
	GuardNgin_Job::clock( 0 );
	$job = new GuardNgin_Job();
	same( 'no time: later', null, GuardNgin_Check_Law::look( $job ) );
	same( 'no time: the place is kept', array( 0, 1 ), array( $job->data['n'], count( $job->data['todo'] ) ) );
	GuardNgin_Job::clock( null );
} );

group( 'law: "not found" is not "not there", and "not read" is not "not found"', static function () {
	$form = '<form class="wpcf7-form"><input type="text" name="your-name"><input type="email" name="your-email"></form>';
	$bare = '<p>© 2026 Kedai Teh Sdn Bhd 202301012345 (1506267-A)</p><p><a href="/contact/">Contact</a></p>'; // Without a link to a policy.
	$link = '<p><a href="/privacy-policy/">Privacy Policy</a></p>';
	$site = array( '/' => law_page( $bare ), '/privacy-policy/' => law_page( $bare, law_policy() ), '/contact/' => law_page( $bare, $form . $link ) );
	// Only the page with the form has the link.
	$i = law_look( $site );
	same( 'policy: the link is on another page than the home page', array( 'ok', 'ok', 'ask', 3 ), array( $i['law-policy']['status'], $i['law-policy-parts']['status'], $i['law-policy-link']['status'], count( $GLOBALS['asked'] ) ) );
	$i = law_look( array( '/contact/' => law_page( $bare, $form ) ) + $site );
	same( 'policy: no page has a link', array( 'ask', 'Privacy policy: not found', 1 ), array( $i['law-policy']['status'], $i['law-policy']['title'], preg_match( '~no link to one: home page, /contact/\. GuardNgin does not know every page~', $i['law-policy']['detail'] ) ) );
	same( 'policy: who helps, and who checks it', array( 'team', true ), array( $i['law-policy']['who'], false !== strpos( $i['law-policy']['detail'], 'There is none? Write one, and let a lawyer check it. One page with Bahasa Malaysia and English is enough.' ) ) );
	// The page with the link gives no answer: nobody knows if there is a policy.
	$i = law_look( array( '/contact/' => 503 ) + $site );
	same( 'policy: the page that can have the link was not read', array( false, false, true ), array( isset( $i['law-policy'] ), isset( $i['law-policy-closed'] ), isset( $i['law-not-read'] ) ) );
	// 403 is often a firewall that stops only this check.
	$i = law_look( array( '/privacy-policy/' => 403 ) + $site );
	same( 'policy: 403 is no answer', array( false, true ), array( isset( $i['law-policy-closed'] ) || isset( $i['law-policy'] ), isset( $i['law-not-read'] ) ) );
	$i = law_look( array( '/contact/' => law_page( $bare, '<a href="https://stripe.com/privacy">Privacy Policy of Stripe</a>' ) ) + $site );
	same( 'policy: the one of a payment service is not the one of this website', 'Privacy policy: not found', $i['law-policy']['title'] );
	$i = law_look( array( '/contact/' => law_page( $bare, '<a href="/files/policy.pdf">Privacy Policy</a>' ) ) + $site );
	same( 'policy: a file, linked from the contact page', 'The privacy policy is no page of this website', $i['law-policy']['title'] );
	// The page was opened as one of the newest pages before another one says that it is the policy.
	$at = array( 'home' => 'https://www.example.com', 'law' => array( 'get_posts' => array( 5, 6 ) ) );
	$i  = law_look( array( '/' => law_page( '© 2026 Kedai Teh Sdn Bhd 202301012345' ), '/?p=5' => law_page( 'x', law_policy() ), '/?p=6' => law_page( 'x', '<a href="/?p=5">Privacy Policy</a>' ) ), $at );
	same( 'policy: opened as something else first', array( 'ok', 4 ), array( $i['law-policy']['status'], count( $GLOBALS['asked'] ) ) );
	$GLOBALS['proofs_pages'] = array( 5 => 1 ); // In the complete run get_post_status() is the one of test-proofs.php.
	law_look( array( '/' => law_page( '© 2026 Kedai Teh Sdn Bhd <a href="/?p=6">Contact</a>' ), '/?p=5' => law_page( 'x', law_policy() ), '/?p=6' => law_page( 'x' ) ), array( 'options' => array( 'wp_page_for_privacy_policy' => 5 ) ) + $at );
	same( 'policy: it is opened before the others', array( 'https://www.example.com/?p=5', 'https://www.example.com/?p=6' ), array_slice( $GLOBALS['asked'], 1 ) );
	unset( $GLOBALS['options']['wp_page_for_privacy_policy'] );
	$i = law_look( array( '/contact/' => law_page( $bare, '<a href="https://www.kedaiteh.com.my/contact/#privacy">Privacy</a><h2 id="privacy">Hello</h2>' . $form ) ) + $site );
	same( 'policy: a place in a page does not make the page a policy', 'Privacy policy: not found', $i['law-policy']['title'] );

	// Ten pages: the last one is kept for a policy.
	$at['law']['get_posts'] = range( 11, 30 );
	$at['options']          = array( 'active_plugins' => array( 'woocommerce/woocommerce.php' ) );
	$at['law']['product']   = 7;
	$many = array();
	foreach ( array_merge( array( 7 ), range( 11, 30 ) ) as $n ) {
		$many[ "/?p=$n" ] = law_page( 'x', "Tea number $n" );
	}
	$d = array( 'pages' => array(), 'dark' => array(), 'n' => 9, 'country' => 'MY', 'policy' => array(), 'sells' => false, 'again' => false, 'door' => array(), 'anyway' => array(), 'time' => time() );
	$run = static function ( $todo, $page, $more = array() ) use ( $d ) {
		$GLOBALS['home']   = 'https://www.example.com';
		$GLOBALS['asked']  = array();
		$GLOBALS['server'] = static function () use ( $page ) {
			return array( 'code' => 200, 'headers' => array( 'Content-Type' => 'text/html' ), 'body' => $page );
		};
		GuardNgin_Job::clock( null );
		$job       = new GuardNgin_Job();
		$job->data = array( 'todo' => $todo ) + $more + $d;
		$items     = array_column( GuardNgin_Check_Law::look( $job ), null, 'id' );
		unset( $GLOBALS['server'], $GLOBALS['home'] );
		return array( count( $GLOBALS['asked'] ), isset( $items['law-not-read'] ), isset( $items['law-policy'] ) ? $items['law-policy']['status'] : '' );
	};
	$x = 'https://www.example.com/x/';
	same( 'ten pages: the last one is kept', array( 0, false, 'ask' ), $run( array( $x => array( 'other' ) ), law_page( 'x' ) ) );
	same( 'ten pages: a policy gets it', array( 1, false, 'ok' ), $run( array( $x => array( 'policy' ) ), law_page( 'x', law_policy() ) ) );
	same( 'ten pages: a policy that nobody could open any more was not read', array( 0, true, '' ), $run( array( $x => array( 'policy' ) ), law_page( 'x' ), array( 'n' => 10 ) ) );
	same( 'ten pages: what still has no answer stays "not read"', array( 0, true, '' ), $run( array( $x => array( 'contact' ) ), law_page( 'x' ), array( 'n' => 10, 'again' => true ) ) );
} );

group( 'law: a page that is not the website', static function () {
	$no = static function ( $html, $more = array() ) {
		return array_keys( law_look( array( '/' => $html ) + $more ) );
	};
	$page = static function ( $body, $title = 'x' ) {
		return "<html><head><title>$title</title></head><body>$body</body></html>";
	};
	$doors = array(
		'robot'            => $page( '<h1>Checking your browser before you see the website.</h1><p>Please enable JavaScript and cookies to continue. Ray ID 123</p><p><a href="https://www.cloudflare.com/">Cloudflare</a></p>' ),
		'robot, wait'      => $page( '<h1>One moment, please...</h1><p>Please wait while your request is being verified...</p>' ),
		'blocked'          => $page( '<h1>Sorry, you have been blocked</h1><h2>You are unable to access this website</h2><p>' . str_repeat( 'This website uses a security service to protect itself from attacks. ', 12 ) . '</p>' ),
		'login'            => $page( '<div id="login"><h1><a href="https://wordpress.org/">Powered by WordPress</a></h1><form name="loginform" id="loginform" action="/wp-login.php" method="post"><label>Username or Email Address</label><input type="text" name="log"><label>Password</label><input type="password" name="pwd"></form><p><a href="/wp-login.php?action=lostpassword">Lost your password?</a></p><p><a href="/">Go to Kedai Teh</a></p><a href="/privacy-policy/">Privacy Policy</a></div>' ),
		'only a browser'   => $page( '<div id="root">Loading...</div><noscript>You need to enable JavaScript to run this app.</noscript><script src="/app.js"></script>' ),
		'only a name'      => $page( '<div id="app">Kedai Teh</div><script src="/app.js"></script>' ),
		'coming soon'      => $page( '<h1>Kedai Teh</h1><p>Our new website is coming soon!</p><a href="/">Home</a>' ),
		'error, code 200'  => $page( '<p>There has been a critical error on this website.</p><p><a href="https://wordpress.org/documentation/article/faq-troubleshooting/">Learn more about troubleshooting WordPress.</a></p>' ),
		'PHP error'        => $page( "PHP Fatal error: Uncaught Error: Call to undefined function tea() in /home/x/functions.php:12\nStack trace:\n#0 {main}" ),
		'PHP error, long'  => "<br />\n<b>Fatal error</b>:  Uncaught Error: Call to undefined function tea() in /home/x/functions.php:12\nStack trace:\n" . str_repeat( "#1 /home/x/wp-includes/class-wp-hook.php(324): tea('kopi', Array)\n", 60 ) . '<b>/home/x/functions.php</b> on line <b>12</b><br />',
		'PHP error, half'  => '<html><head><title>Kedai Teh</title></head><body><nav><a href="/">Home</a><a href="/tea/">Tea</a><a href="/about/">About</a><a href="/contact/">Contact</a></nav><p>We sell tea.</p>' . "<br />\n<b>Fatal error</b>:  Uncaught Error: x in /home/x/a.php:1<br />",
		'WordPress error'  => '<html><head><title>WordPress &rsaquo; Error</title></head><body id="error-page"><div class="wp-die-message">' . str_repeat( 'The database is not there now. ', 60 ) . '</div></body></html>',
		'soon, 100 words'  => $page( '<h1>Kedai Teh</h1><p>Our new website is under construction.</p><p>' . str_repeat( 'We sell green tea in Ipoh. ', 15 ) . '</p><a href="/">Home</a>' ),
		'soon, 300 words'  => $page( '<h1>Kedai Teh</h1><p>' . str_repeat( 'We sell green tea in Ipoh. ', 50 ) . '</p>', 'Coming Soon - Kedai Teh' ),
		'soon, heading'    => $page( '<h1 class="big">We are <b>coming soon</b></h1><p>' . str_repeat( 'We sell green tea in Ipoh. ', 50 ) . '</p>' ),
		'closed account'   => $page( '<h1>This account has been suspended.</h1><p>Contact your hosting provider for more information.</p>' ),
	);
	foreach ( $doors as $name => $html ) {
		same( "door: $name", array( 'law-door' ), $no( $html ) );
	}
	$i = law_look( array( '/' => $doors['robot'] ) );
	same( 'door: what is said', array( 'info', 'try', 'Pages that do not look like the website itself: 1' ), array( $i['law-door']['status'], $i['law-door']['unknown'], $i['law-door']['title'] ) );
	$good = array( '/' => law_page( law_foot() ), '/privacy-policy/' => law_page( law_foot(), law_policy() ), '/contact/' => law_page( law_foot() ) );
	$i    = law_look( array( '/privacy-policy/' => $doors['robot'] ) + $good );
	same( 'door: in front of the policy', array( false, true ), array( isset( $i['law-policy'] ) || isset( $i['law-policy-name'] ), isset( $i['law-door'] ) ) );
	// Real pages with such words, and very short ones. They have to be read.
	$tea  = '<p>' . str_repeat( 'We sell green tea and black tea in our shop in Ipoh. ', 24 ) . '</p>';
	$menu = '<nav><a href="/">Home</a><a href="/tea/">Tea</a><a href="/about/">About</a><a href="/contact/">Contact</a></nav>';
	foreach ( array(
		'short, with a menu'            => $page( $menu . '<h1>Kedai Teh</h1><p>Two new teas are coming soon. Please wait while we cook.</p>' ),
		'one page without a menu'       => $page( '<a href="#tea">Tea</a><h1>Kedai Teh</h1>' . $tea . '<p>Coffee: coming soon</p>' ),
		'a login box on a real page'    => $page( $menu . '<form><input type="text" name="log"><input type="password" name="pwd"></form><h1>Kedai Teh</h1>' ),
		'a form with a robot question'  => $page( '<h1>Kedai Teh</h1>' . $form = '<p>We sell tea in Ipoh, open every day but Monday, and answer every message on the same day with a smile.</p><form><input type="email" name="email"><p>This site is protected by reCAPTCHA. Are you a robot?</p></form>' ),
		'hardly any words'              => law_page( '© Kedai Teh' ),
		'one small page, its own menu'  => $page( '<a href="#tea">Tea</a><a href="#us">Us</a><h1>Kedai Teh</h1><div id="tea">Green tea</div><div id="us">Ipoh</div>' ),
		'the same with "coming soon"'   => $page( '<a href="#tea">Tea</a><a href="#us">Us</a><a href="#map">Map</a><h1>Kedai Teh</h1><div id="tea">Coffee: coming soon</div><div id="us">Ipoh</div><div id="map">Map</div>' ),
		'maintenance contract'          => $page( '<h1>Kedai Aircond</h1><p>' . str_repeat( 'We clean and repair air conditioners in Ipoh. ', 5 ) . 'Your machine is under maintenance contract for one year. A security check is part of it.</p>' ),
		'it writes about PHP errors'    => $page( $menu . '<h1>Kedai Teh</h1><pre>Fatal error: Uncaught Error</pre><p>That is what you see when tea is in the server.</p>' ),
	) as $name => $html ) {
		same( "no door: $name", array( false, true ), array( in_array( 'law-not-read', $no( $html ), true ), in_array( 'law-company', $no( $html ), true ) ) );
	}
	same( 'no door: a page that is too long was not read', array( 'law-not-read' ), $no( law_page( law_foot(), str_repeat( '<p>Tea and coffee.</p>', 80000 ) ) ) );
} );

group( 'law: look at it anyway', static function () {
	$page = static function ( $words, $year = 2026 ) {
		return "<html><head><title>x</title></head><body><h1>Kedai Teh</h1><p>$words</p><p>© $year Kedai Teh Sdn Bhd</p></body></html>";
	};
	$run  = static function ( $html ) {
		$i = law_look( array( '/' => $html ) );
		$GLOBALS['options']['guardngin_results']['law'] = array( 'time' => time(), 'items' => array_values( $i ) );
		return $i;
	};
	GuardNgin_Law::save( array( 'ok' => array(), 'week' => array(), 'country' => '' ) );
	$i   = $run( $page( 'Coffee is coming soon' ) );
	$key = md5( implode( ',', $i['law-door']['doors'] ) );
	same( 'anyway: at first it was not looked at', array( array( 'law-door' ), 1 ), array( array_keys( $i ), count( $i['law-door']['doors'] ) ) );
	same( 'anyway: another page than the one on the screen', false, GuardNgin_Law::answer( 'ok', 'law-door', md5( 'x' ) )['ok'] );
	same( 'anyway: nothing was saved', array(), GuardNgin_Law::all()['ok'] );
	same( 'anyway: a person says it, without a reason', true, GuardNgin_Law::answer( 'ok', 'law-door', $key )['ok'] );
	$event = array_slice( GuardNgin_Events::all(), -1 )[0];
	same( 'anyway: History', array( 'guard', 'law-door' ), array( $event['type'], $event['id'] ) );
	$i = $run( $page( 'Coffee is coming soon' ) );
	same( 'anyway: now it is looked at, and that is said', array( 'Company number: not found', 'Looked at anyway, although it does not look like the website itself: 1', false ), array( $i['law-company']['title'], $i['law-door']['title'], isset( $i['law-door']['unknown'] ) ) );
	same( 'anyway: a new year is no change', true, isset( $run( $page( 'Coffee is coming soon', 2027 ) )['law-company'] ) );
	$i = $run( $page( 'Everything is coming soon' ) );
	same( 'anyway: the page has changed', array( 'law-door' ), array_keys( $i ) );
	same( 'anyway: a page that looks like a website needs no answer', false, isset( $run( law_page( law_foot() ) )['law-door'] ) );
	$run( $page( 'Coffee is coming soon' ) );
	same( 'anyway: a person takes it back', array( true, array( 'law-door' ) ), array( GuardNgin_Law::answer( 'again', 'law-door' )['ok'], array_keys( $run( $page( 'Coffee is coming soon' ) ) ) ) );
	// The next night only this page is asked again, and the button is still there.
	$GLOBALS['options'][ GuardNgin_Runner::ROUND ] = array( 'kind' => 'daily' );
	$was                      = GuardNgin_Runner::$timed;
	GuardNgin_Runner::$timed = true;
	$i                        = $run( $page( 'Coffee is coming soon' ) );
	same( 'anyway: the next night', array( 1, 1 ), array( count( $GLOBALS['asked'] ), count( $i['law-door']['doors'] ) ) );
	GuardNgin_Runner::$timed = $was;
	unset( $GLOBALS['options'][ GuardNgin_Runner::ROUND ] );
	GuardNgin_Law::save( array( 'ok' => array(), 'week' => array() ) );
	// What was not found can still be there.
	$i = law_look( array( '/' => law_page( law_foot() ), '/privacy-policy/' => law_page( law_foot(), preg_replace( '~<p>[^<]*(?:updated|effective|kemas kini)[^<]*</p>|\b20\d\d\b~i', '', law_policy() ) ) ) );
	same( 'policy: a date was not found', array( 1, 0 ), array( preg_match( '~A date was not found in it\.~', $i['law-policy']['detail'] ), preg_match( '~has no date~', $i['law-policy']['detail'] ) ) );
} );

group( 'law: a broken page costs no minutes', static function () {
	// 1.5 MB is the most that is read. Before the repair: links 30 s, forms more than a minute, letters before an @ 7 s, on a fast Mac.
	foreach ( array(
		'links without an end'       => '<a href="/x/">link ',
		'forms without an end'       => '<form class="x"><input type="text" name="your-name">',
		'letters and dots, and an @' => 'a.b-c+d.',
		'tags without an end'        => '<p ',
		'drawings without an end'    => '<svg>',
		'the word footer'            => 'footer ',
		'many labels'                => '<label>Name ',
		'dots behind a label'        => 'reg.',
		'names with a dash'          => 'A-',
		'one long word'              => 'ship',
	) as $name => $piece ) {
		$html = law_page( law_foot(), '<p>' . str_repeat( $piece, (int) ( 1500000 / strlen( $piece ) ) ) . '@ x</p>' );
		$t    = microtime( true );
		$page = GuardNgin_Law_Page::read( $html );
		$f    = GuardNgin_Law_My::facts( $page, array( 'home', 'policy', 'terms' ) );
		$t    = microtime( true ) - $t;
		same( "broken: $name, less than 8 seconds", true, $t < 8 ? true : $t ); // Less than 0.5 on a Mac, 3 with PHP 7.4 without the fast way of patterns.
		same( "broken: $name, the footer is still read", array( array( 'Kedai Teh Sdn Bhd' ), 'ok', true ), array( $f['company']['names'], $f['company']['number'], $f['linked'] ) );
	}
	$p = GuardNgin_Law_Page::read( law_page( law_foot(), '<form class="wpcf7-form"><input name="your-name"><form class="wpforms-form"><input type="email" name="e"></form><p>3 < 4 and <b>5</b></p>' ) );
	same( 'broken: a form without an end is over where the next one begins', array( array( 'Contact Form 7', array( 'name' ) ), array( 'WPForms', array( 'email' ) ) ), array_map( static function ( $f ) {
		return array( $f['kind'], $f['asks'] );
	}, $p['forms'] ) );
	same( 'broken: a small sign in a text stays', 1, preg_match( '~^3 < 4 and 5$~m', $p['text'] ) );
} );

group( 'law: shops', static function () {
	$shop = array( 'options' => array( 'active_plugins' => array( 'woocommerce/woocommerce.php' ) ), 'law' => array( 'product' => 7 ) );
	$foot = law_foot( '<p>12, Jalan Mawar, 47300 Petaling Jaya</p><p>hello@kedaiteh.com.my 03-7806 1234</p><a href="/terms/">Terms</a><a href="/penghantaran/">Penghantaran</a>' );
	$site = array(
		'/'                => law_page( $foot ),
		'/privacy-policy/' => law_page( $foot, law_policy() ),
		'https://www.example.com/?p=7' => 404,
	);
	// The address of a product in the tests is on example.com, so this website is there.
	$at   = array( 'home' => 'https://www.example.com' ) + $shop;
	$item = '<p>Teh Boh RM12.00</p><button name="add-to-cart" value="7" class="single_add_to_cart_button">Beli</button>';
	$i    = law_look( array( '/?p=7' => law_page( $foot, $item ) ) + $site, $at + array( 'x' => 1 ) );
	same( 'shop: what is missing', array( 'ask', 'team', 'Please look for: what the delivery costs, how long the delivery takes, how people can pay, terms and conditions' ), array( $i['law-shop']['status'], $i['law-shop']['who'], strtok( $i['law-shop']['detail'], '.' ) ) );
	same( 'shop: Bahasa Malaysia', 'team', $i['law-shop-language']['who'] );
	$ms = '<p>' . str_repeat( 'Kami menghantar pesanan anda dalam 3 hari dan caj penghantaran adalah RM8 untuk semua pesanan. ', 6 ) . '</p><p>Bayaran melalui FPX atau kad kredit.</p>';
	$i  = law_look( array( '/?p=7' => law_page( $foot, $item ), '/penghantaran/' => law_page( $foot, $ms ), '/terms/' => law_page( $foot, 'Terma' ) ) + $site, $at );
	same( 'shop: all found', array( 'ok', false ), array( $i['law-shop']['status'], isset( $i['law-shop-language'] ) ) );
	$i = law_look( array( '/?p=7' => law_page( $foot, '<p>Teh Boh. Ask us for a price.</p>' ) ) + $site, $at );
	same( 'shop: only a catalogue', array( 'info', false ), array( $i['law-shop']['status'], isset( $i['law-shop-language'] ) ) );
	$i = law_look( array( '/?p=7' => law_page( $foot, $item ), '/terms/' => 0 ) + $site, $at );
	same( 'shop: a page without an answer is not "missing"', false, isset( $i['law-shop'] ) );
	$i = law_look( array( '/?p=7' => law_page( $foot, $item ) ) + $site, array( 'home' => 'https://www.example.com' ) );
	same( 'no shop: not a word about it', false, isset( $i['law-shop'] ) );
} );

group( 'law: a person has looked', static function () {
	$run = static function ( $foot ) {
		$i = law_look( array( '/' => law_page( $foot ), '/privacy-policy/' => law_page( $foot, law_policy() ) ) );
		$GLOBALS['options']['guardngin_results']['law'] = array( 'time' => time(), 'items' => array_values( $i ) );
		return $i;
	};
	$i = $run( '© 2026 Kedai Teh <a href="/privacy-policy/">Privacy Policy</a>' );
	same( 'before', array( 'ask', 'team' ), array( $i['law-company']['status'], $i['law-company']['who'] ) );
	$sum = $i['law-company']['sum'];
	same( 'without a reason', false, GuardNgin_Law::confirm( 'law-company', $sum, ' .. ' )['ok'] );
	same( 'another point than the one on the page', false, GuardNgin_Law::confirm( 'law-company', 'x', 'It is a sole proprietor' )['ok'] );
	same( 'a point that nobody can answer', false, GuardNgin_Law::confirm( 'law-note', '', 'It is a sole proprietor' )['ok'] );
	same( 'with a reason', true, GuardNgin_Law::confirm( 'law-company', $sum, 'It is a sole proprietor, says owner@kedaiteh.com.my, 012-345 6789' )['ok'] );
	$kept = array_column( $GLOBALS['options']['guardngin_results']['law']['items'], null, 'id' )['law-company'];
	same( 'at once', array( 'info', 'Looked at, all right: Company name and number: not found' ), array( $kept['status'], $kept['title'] ) );
	same( 'nobody is named', 0, preg_match( '~owner@|345 6789~', wp_json_encode( $GLOBALS['options'] ) ) );
	$event = GuardNgin_Events::all()[0];
	same( 'History', array( 'guard', 'law-company', 1 ), array( $event['type'], $event['id'], preg_match( '~Reason: It is a sole proprietor~', GuardNgin_Events::more( $event ) ) ) );
	same( 'next week, in a new year', 'info', $run( '© 2027 Kedai Teh <a href="/privacy-policy/">Privacy Policy</a>' )['law-company']['status'] );
	same( 'twice', false, GuardNgin_Law::confirm( 'law-company', '', 'It is a sole proprietor' )['ok'] );
	$i = $run( '© 2027 Kedai Teh and Kopi <a href="/privacy-policy/">Privacy Policy</a>' );
	same( 'the text has changed', array( 'ask', 1 ), array( $i['law-company']['status'], preg_match( '~^Somebody said on .* that it is all right \(It is a sole proprietor.*Something has changed~', $i['law-company']['detail'] ) ) );
	same( 'look again', array( true, false ), array( GuardNgin_Law::again( 'law-company' )['ok'], GuardNgin_Law::again( 'law-company' )['ok'] ) );
	same( 'forgotten', array(), GuardNgin_Law::all()['ok'] );
	same( 'one door', array( true, false ), array( GuardNgin_Law::answer( 'country', 'MY' )['ok'], GuardNgin_Law::answer( 'ok', 'law-forms' )['ok'] ) );
} );

group( 'law: an answer ends when the page changes', static function () {
	$form = '<form class="wpcf7-form"><input type="text" name="your-name"><input type="email" name="your-email"></form>';
	$run  = static function ( $foot, $beside = '<p>Write to us.</p>', $law = array() ) use ( $form ) {
		$i = law_look( array( '/' => law_page( $foot, '<h1>Tea</h1>' . $beside . $form ), '/privacy-policy/' => law_page( $foot, law_policy() ) ), array( 'law' => $law ) );
		$GLOBALS['options']['guardngin_results']['law'] = array( 'time' => time(), 'items' => array_values( $i ) );
		return $i;
	};
	$old = $GLOBALS['posts'] ?? null;
	$GLOBALS['posts'] = array( 21 => array( 'post_type' => 'post' ), 22 => array( 'post_type' => 'post' ), 23 => array( 'post_type' => 'page' ) );
	$law  = array( 'ids' => array( '/news-1/' => 21, '/news-2/' => 22, '/about/' => 23 ) );
	$foot = static function ( $post, $name, $about ) {
		return "<p>© 2026 Kedai Teh</p><ul><li><a href=\"/$post/\">$name</a></li></ul><a href=\"/about/\">$about</a> <a href=\"/privacy-policy/\">Privacy Policy</a>";
	};
	$i = $run( $foot( 'news-1', 'New tea from Perak', 'About us' ), '<p>Write to us.</p>', $law );
	same( 'answer: both points are there', array( 'ask', 'ask' ), array( $i['law-company']['status'], $i['law-forms']['status'] ) );
	foreach ( array( 'law-company', 'law-forms' ) as $id ) {
		same( "answer: $id", true, GuardNgin_Law::confirm( $id, $i[ $id ]['sum'], 'It is a sole proprietor and all is right' )['ok'] );
	}
	$is = static function ( $i ) {
		return array( $i['law-company']['status'], $i['law-forms']['status'] );
	};
	same( 'answer: a new post in the list of the footer is no change', array( 'info', 'info' ), $is( $run( $foot( 'news-2', 'Our shop is closed on Monday', 'About us' ), '<p>Write to us.</p>', $law ) ) );
	same( 'answer: other words of a link in the footer', array( 'ask', 'info' ), $is( $run( $foot( 'news-1', 'New tea from Perak', 'Kedai Teh belongs to Teh Besar now' ), '<p>Write to us.</p>', $law ) ) );
	same( 'answer: other words beside the form', array( 'info', 'ask' ), $is( $run( $foot( 'news-1', 'New tea from Perak', 'About us' ), '<p>We give your number to our friends.</p>', $law ) ) );
	$GLOBALS['posts'] = $old;
} );

group( 'law: words', static function () {
	// Every title that the check can give has a row of its own. Else the first row of the id speaks for it, and that one says "not found".
	$rows   = json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true )['rows'];
	$text   = file_get_contents( GUARDNGIN_DIR . 'includes/checks/law.php' ) . str_replace( 'GuardNgin_Law::ASK', "'law-country'", file_get_contents( GUARDNGIN_DIR . 'includes/checks/law.php' ) ) . file_get_contents( GUARDNGIN_DIR . 'includes/checks/law-my.php' );
	preg_match_all( "~::(?:item|tip)\( '(law-[a-z-]+)', (?:'(?:ok|info|ask|fix)', )?'([^']+)'( \. )?~", $text, $m, PREG_SET_ORDER );
	$titles = array();
	foreach ( $m as $one ) {
		$titles[ $one[2] ] = array( $one[1], $one[2] . ( isset( $one[3] ) ? ( ': ' === substr( $one[2], -2 ) && 'law-policy-language' === $one[1] ? 'English' : '3' ) : '' ) );
		if ( preg_match( "~'" . preg_quote( $one[1], '~' ) . "', 'ask'~", $one[0] ) && 'law-country' !== $one[1] ) {
			$titles[ 'looked ' . $one[2] ] = array( $one[1], 'Looked at, all right: ' . $titles[ $one[2] ][1] );
		}
	}
	same( 'words: titles were found', true, count( $titles ) > 50 );
	$none = array();
	$loud = array();
	foreach ( $titles as list( $id, $title ) ) {
		$fits = false;
		foreach ( $rows as $row ) {
			$ids = array_map( static function ( $x ) {
				return explode( ' (', $x )[0];
			}, $row['ids'] );
			foreach ( in_array( $id, $ids, true ) ? $row['titles'] : array() as $like ) {
				$fits = $fits || preg_match( '~^' . strtr( preg_quote( $like, '~' ), array( '\{n\}' => '\d+', '\{what\}' => '.+' ) ) . '$~D', $title );
			}
		}
		$say = GuardNgin_Words::look( $id, $title );
		if ( ! $fits || ! $say['known'] ) {
			$none[] = "$id: $title";
		}
		// What a check did not find can still be there.
		if ( preg_match( '~\b(?:has|have|there is|with) no\b|\bis missing\b|\bdoes not have\b(?! to)|\bsay nothing\b|\bdo not show\b|\bwithout\b|\bneeds? neither\b|\bbelongs? beside\b|\b(?:policy )?has to name\b~', $say['text'] . ' ' . $say['means'] ) ) {
			$loud[] = "$id: $say[text] $say[means]";
		}
	}
	same( 'words: every title has its row', array(), $none );
	same( 'words: "not found", never "is not there"', array(), $loud );
	$say = static function ( $id, $title ) {
		return GuardNgin_Words::look( $id, $title )['text'];
	};
	same( 'words: a policy that is a file', 'The privacy policy is a file or on another website, so GuardNgin has not read it', $say( 'law-policy', 'The privacy policy is no page of this website' ) );
	same( 'words: found is not "not found"', 'A privacy policy was found', $say( 'law-policy', 'A privacy policy was found' ) );
	same( 'words: looked at', 'Looked at, all right: Privacy policy: not found', $say( 'law-policy', 'Looked at, all right: Privacy policy: not found' ) );
	// Only what stands in our note about the law, and advice is called advice.
	same( 'words: no sentence goes further than the note', 0, preg_match( '~needs neither|has to name (?:it|them)|belongs? beside|They belong (?:in|at)|have to find it~', $text . wp_json_encode( $rows ) ) );
} );

group( 'law: never loud', static function () {
	$text = '';
	foreach ( array( 'checks/law.php', 'checks/law-my.php', 'class-guardngin-law.php', 'class-guardngin-law-page.php' ) as $f ) {
		$text .= file_get_contents( GUARDNGIN_DIR . 'includes/' . $f );
	}
	preg_match_all( "~'(law-[a-z-]+)'~", $text, $m );
	same( 'ids', true, count( array_unique( $m[1] ) ) > 12 );
	same( 'never urgent', array(), array_intersect( $m[1], GuardNgin_Events::URGENT ) );
	same( 'never repairs anything', 0, preg_match( "~item\\( '[^']+', 'fix'~", $text ) );
	same( 'never writes a page', 0, preg_match( '~wp_(?:insert|update)_post|update_post_meta|\$wpdb->(?:update|insert|query|delete)~', $text ) );
	same( 'once a week', 'weekly', GuardNgin_Runner::rhythm( 'law', 'look' ) );
} );

if ( getenv( 'LAW_MEASURE' ) ) {
	foreach ( explode( ',', getenv( 'LAW_MEASURE' ) ) as $file ) {
		echo basename( $file ), "\n";
		echo '  = ', json_encode( law_measure( $file, true ) ), "\n";
	}
}
