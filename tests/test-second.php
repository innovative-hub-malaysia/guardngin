<?php
/**
 * One group per point of the second review of 1.0.0. Every group failed before the correction.
 *
 * @package GuardNgin
 */

/**
 * A site with Contact Form 7 and a test address.
 *
 * @param array $plugins More active plugins.
 */
function forms_site( $plugins = array() ) {
	$GLOBALS['web']           = null;
	$GLOBALS['late']          = null;
	$GLOBALS['spam']          = false;
	$GLOBALS['dead']          = false;
	$GLOBALS['mailer']        = 'Fake_Mailer';
	$GLOBALS['wpdb']->actions = array();
	$GLOBALS['wpdb']->others  = array();
	$GLOBALS['wpdb']->old     = array();
	$GLOBALS['wpdb']->broken  = '';
	WPCF7_ContactForm::$all   = array();
	GuardNgin_Runner::$timed  = false;
	GuardNgin_Settings::save( array( 'test_email' => 'test@example.net' ) );
	$GLOBALS['options']['active_plugins'] = array_merge( array( GUARDNGIN_BASENAME ), $plugins );
	unset( $GLOBALS['wp_filter'] );
}

/**
 * An add-on that connects to Contact Form 7.
 *
 * @param string $name Folder.
 * @param string $code Its code.
 */
function add_on( $name, $code = '' ) {
	$f   = str_replace( '-', '_', $name ) . '_hook';
	$dir = WP_PLUGIN_DIR . '/' . $name;
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	if ( ! function_exists( $f ) ) {
		file_put_contents( "$dir/$name.php", "<?php function $f() {} $code" );
		require "$dir/$name.php";
	}
	$GLOBALS['wp_filter']['wpcf7_mail_sent']           = isset( $GLOBALS['wp_filter']['wpcf7_mail_sent'] ) ? $GLOBALS['wp_filter']['wpcf7_mail_sent'] : (object) array( 'callbacks' => array() );
	$GLOBALS['wp_filter']['wpcf7_mail_sent']->callbacks[10][ $f ] = array( 'function' => $f );
	if ( ! in_array( "$name/$name.php", $GLOBALS['options']['active_plugins'], true ) ) {
		$GLOBALS['options']['active_plugins'][] = "$name/$name.php";
	}
}

/**
 * "Redirection for Contact Form 7", which connects only on some pages.
 *
 * @param string $version Version.
 */
function redirect_add_on( $version = '3.2.21' ) {
	$dir = WP_PLUGIN_DIR . '/wpcf7-redirect';
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	file_put_contents( "$dir/wpcf7-redirect.php", "<?php\n/**\n * Plugin Name:  Redirection for Contact Form 7\n * Version:      $version\n */\n" );
}

/** Everybody who got an email. */
function receivers() {
	$out = array();
	foreach ( $GLOBALS['mails'] as $m ) {
		$out = array_merge( $out, $m['all'] );
	}
	return array_values( array_unique( $out ) );
}

/**
 * The item of one form in a complete run of the forms module.
 *
 * @param int  $id    Form.
 * @param bool $timed Round of the timer.
 * @return array
 */
function form_item( $id, $timed = false ) {
	GuardNgin_Runner::$timed = $timed;
	$GLOBALS['http'][ 'https://www.example.com/?p=' . ( 100 + $id ) ] = array( 200, '' );
	$job = new GuardNgin_Job();
	$all = GuardNgin_Check_Forms::cf7( $job );
	GuardNgin_Runner::$timed = false;
	return array_column( $all, null, 'id' )[ 'forms-test-' . $id ];
}

group( 'B1', static function () {
	forms_site();
	foreach ( array( 'log', 'pwd', 'user_login', 'pass1', 'user_pass' ) as $n => $field ) {
		new WPCF7_ContactForm( $n + 1, array( 'text* your-name', "text* $field" ) );
		$i = GuardNgin_Check_Forms::send( $n + 1 );
		same( "B1 field $field is refused", array( 'info', true ), array( $i['status'], false !== strpos( $i['title'], 'not tested' ) ) );
	}
	same( 'B1 nobody got an email', array(), receivers() );
	new WPCF7_ContactForm( 9, array( 'text* your-name', 'email* your-email' ) );
	same( 'B1 a normal form works', 'ok', GuardNgin_Check_Forms::send( 9 )['status'] );
	same( 'B1 only the test address', array( 'test@example.net' ), receivers() );

	// Such a field all the same: whatever the page or its fields look like, our own test never reaches the client.
	$GLOBALS['mails'] = array();
	$GLOBALS['web']   = static function () {
		$_POST              += array( 'pwd' => 'x', 'log' => 'x' );
		$GLOBALS['pagenow']  = 'wp-login.php';
	};
	GuardNgin_Check_Forms::send( 9 );
	same( 'B1 login fields in our own test', array( 'test@example.net' ), receivers() );
} );

group( 'form test without a test address', static function () {
	forms_site();
	delete_option( GuardNgin_Settings::OPTION );
	new WPCF7_ContactForm( 9, array( 'text* your-name', 'email* your-email' ) );
	$i = form_item( 9, true );
	same( 'no address: the timer tests the form', array( 'info', 1, 1 ), array( $i['status'], preg_match( '~works up to its email, sending was not tested$~', $i['title'] ), preg_match( '~nobody knows yet whether the server can send~', $i['detail'] ) ) );
	same( 'no address: nobody gets an email', array(), receivers() );
	same( 'no address: the log says held', 'held', get_option( GuardNgin_Maillog::OPTION )[0]['result'] );
	same( 'no address: it is not sent again the next night', 0, strpos( form_item( 9, true )['detail'], 'Test of ' ) );
	same( 'no address: the question before a click is true', array( 1, 0 ), array( preg_match( '~not sent to anybody~', GuardNgin_Check_Forms::warning( 9 ) ), preg_match( '~comes to us~', GuardNgin_Check_Forms::warning( 9 ) ) ) );
	delete_option( GuardNgin_Maillog::OPTION );
	GuardNgin_Settings::save( array( 'test_email' => 'test@example.net' ) );
	same( 'with an address: sent', array( 'ok', array( 'test@example.net' ) ), array( GuardNgin_Check_Forms::send( 9 )['status'], receivers() ) );
} );

group( 'B1 closed', static function () {
	// Mail of our own test that cannot be redirected does not go out at all.
	forms_site();
	new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
	$GLOBALS['web'] = static function () {
		add_filter( 'wp_mail', static function ( $m ) {
			$m['to'] = 'client@example.com';
			return $m;
		}, PHP_INT_MAX );
	};
	$i = GuardNgin_Check_Forms::send( 9 );
	same( 'B1 receiver changed again: nothing is sent', array(), receivers() );
	same( 'B1 and the dashboard says so', array( 'ask', true ), array( $i['status'], false !== strpos( $i['title'], 'stopped the email' ) ) );

	$GLOBALS['web'] = static function () {
		add_filter( 'wp_mail', static function ( $m ) {
			$m['headers'][] = 'Bcc: boss@example.com';
			return $m;
		}, PHP_INT_MAX );
	};
	GuardNgin_Check_Forms::send( 9 );
	same( 'B1 copy added again: nothing is sent', array(), receivers() );

	$GLOBALS['web']    = null;
	$GLOBALS['mailer'] = 'Stubborn_Mailer';
	GuardNgin_Check_Forms::send( 9 );
	same( 'B1 a mailer that keeps a receiver: nothing is sent', array(), receivers() );

	// The word IHTEST typed by a person needs the same.
	$GLOBALS['mailer'] = 'Fake_Mailer';
	request( array( 'pwd' => 'x', 'n' => 'IHTEST' ), array( 'pwd' => 'x', 'n' => 'IHTEST' ) );
	wp_mail( 'client@example.com', 'x', 'x' );
	same( 'B1 a person tests a form with such a field', array( 'test@example.net' ), receivers() );
} );

/** Its list of receivers cannot be emptied, but it knows them. */
class Stubborn_Mailer extends Fake_Mailer {
	public $n = 0;
	public function clearAllRecipients() {
		$this->list = $this->n++ ? array() : array( 'client@example.com' => true );
	}
}

group( 'token', static function () {
	forms_site();
	$token = GuardNgin_Formtest::open();
	same( 'token is not saved', false, strpos( json_encode( $GLOBALS['options'] ), $token ) );
	foreach ( array( 'wrong' => 'x' . $token, 'the word' => 'IHTEST', 'list' => array( $token ), 'empty' => '' ) as $n => $try ) {
		request( array( 'guardngin_test' => $try ) );
		same( "token $n", false, GuardNgin_Formtest::is_test() );
	}
	request( array( 'guardngin_test' => $token ) );
	same( 'token right', true, GuardNgin_Formtest::is_test() );
	$GLOBALS['options'][ GuardNgin_Formtest::TOKEN ]['until'] = time() - 1;
	same( 'token stays valid to the end of its request', true, GuardNgin_Formtest::is_test() );
	request( array( 'guardngin_test' => $token ) );
	same( 'token is over', false, GuardNgin_Formtest::is_test() );

	new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
	GuardNgin_Check_Forms::send( 9 );
	same( 'token is deleted after the answer', false, get_option( GuardNgin_Formtest::TOKEN ) );
	// Another plugin empties the submitted data before the email leaves.
	$GLOBALS['dead'] = false;
	$GLOBALS['web']  = static function () {
		$_POST                  = array();
		WPCF7_Submission::$data = array();
	};
	$GLOBALS['mails'] = array();
	GuardNgin_Check_Forms::send( 9 );
	same( 'token is not forgotten', array( 'test@example.net' ), receivers() );
	$GLOBALS['dead'] = true;
	GuardNgin_Check_Forms::send( 9 );
	same( 'token stays when the server is still working', true, (bool) get_option( GuardNgin_Formtest::TOKEN ) );
} );

group( 'B2', static function () {
	forms_site();
	$GLOBALS['wpdb']->others = array( '[wpforms ' => 2 );
	$i = GuardNgin_Check_Forms::others();
	same( 'B2 other form plugins are listed', array( array( 'forms-other-wpforms', 'info', 'WPForms on 2 pages: not tested yet by GuardNgin' ) ), array_map( static function ( $x ) {
		return array( $x['id'], $x['status'], $x['title'] );
	}, $i ) );
	same( 'B2 words for everybody', array( 0, 1 ), array( preg_match( '~IHTEST~', $i[0]['detail'] ), preg_match( '~Please test this one yourself: the email of the test comes to your mailbox~', $i[0]['detail'] ) ) );
	same( 'B2 no problem, no alert', array(), GuardNgin_Runner::problems( array( 'forms' => array( 'items' => $i ) ) ) );
	foreach ( array( 'README.md', 'readme.txt' ) as $f ) {
		if ( is_file( GUARDNGIN_DIR . $f ) ) {
			same( "B2 $f says it", 1, preg_match( '~Contact Form 7 and Divi 4 only~', file_get_contents( GUARDNGIN_DIR . $f ) ) );
		}
	}
} );

group( 'A2', static function () {
	// Receivers that another plugin adds to the mailer itself, early, late, and after GuardNgin connected.
	forms_site();
	new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
	$GLOBALS['web'] = static function () {
		foreach ( array( 10, PHP_INT_MAX ) as $p ) {
			add_action( 'phpmailer_init', static function ( $mailer ) use ( $p ) {
				$mailer->addBCC( "bcc$p@example.com" );
			}, $p );
		}
	};
	same( 'A2 test works', 'ok', GuardNgin_Check_Forms::send( 9 )['status'] );
	same( 'A2 all receivers', array( 'test@example.net' ), receivers() );
} );

group( 'A8', static function () {
	forms_site();
	new WPCF7_ContactForm( 9, array( 'text* your-name', 'recaptcha', 'turnstile' ) );
	$GLOBALS['spam'] = true;
	$i               = GuardNgin_Check_Forms::send( 9 );
	same( 'A8 our test is not spam, and the text says what was not tested', array( 'ok', true ), array( $i['status'], false !== strpos( $i['detail'], 'spam was skipped' ) ) );
	request( array( 'guardngin_test' => GuardNgin_Formtest::open() ) );
	same( 'A8 no question to Google, and no answer of others', array( true, false ), array( apply_filters( 'wpcf7_skip_spam_check', false ), apply_filters( 'wpcf7_spam', true ) ) );
	foreach ( array( array( 'your-name' => 'IHTEST' ), array( 'your-name' => 'x', 'guardngin_test' => 'IHTEST' ) ) as $post ) {
		request( $post, $post );
		same( 'A8 everybody else is checked', array( false, true ), array( apply_filters( 'wpcf7_skip_spam_check', false ), apply_filters( 'wpcf7_spam', true ) ) );
	}
} );

group( 'switch', static function () {
	forms_site( array( 'wpcf7-redirect/wpcf7-redirect.php' ) );
	redirect_add_on();
	$form                     = new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
	$GLOBALS['wpdb']->actions = array( 'redirect', 'popup' );
	$i                        = form_item( 9, true );
	same( 'switch: first no automatic test and no switch', array( 'ask', false, array() ), array( $i['status'], isset( $i['auto'] ), receivers() ) );
	same( 'switch: cannot be forced', null, GuardNgin_Check_Forms::automate( 9, true ) );
	$i = GuardNgin_Check_Forms::send( 9 );
	same( 'switch: there after a test that worked', array( 'ok', 'off' ), array( $i['status'], $i['auto'] ) );
	$i = GuardNgin_Check_Forms::automate( 9, true );
	same( 'switch: on', 'on', $i['auto'] );
	$age = static function () {
		$GLOBALS['options'][ GuardNgin_Check_Forms::LAST ][9]['time'] = time() - 26 * 86400;
		$GLOBALS['mails'] = array();
	};
	$age();
	form_item( 9, false );
	same( 'switch: check now sends nothing', array(), receivers() );
	same( 'switch: the timer sends it', array( 'ok', array( 'test@example.net' ), 'on' ), array( form_item( 9, true )['status'], receivers(), form_item( 9 )['auto'] ) );

	// The form changes.
	$age();
	$form->props['form'] .= ' [text more]';
	$i                    = form_item( 9, true );
	same( 'switch: off when the form changed', array( 'ask', array(), false, 1 ), array( $i['status'], receivers(), isset( $i['auto'] ), preg_match( '~switched off~', $i['title'] ) ) );
	same( 'switch: says why, also the next time', 1, preg_match( '~form or its email was changed~', form_item( 9 )['detail'] ) );
	same( 'switch: one visit later still off', array( 'ask', array() ), array( form_item( 9, true )['status'], receivers() ) );
	GuardNgin_Check_Forms::send( 9 );
	same( 'switch: on again after a new test', 'on', GuardNgin_Check_Forms::automate( 9, true )['auto'] );

	// An add-on comes, and an add-on goes.
	$age();
	add_on( 'quiet-thing' );
	same( 'switch: off when an add-on came', 1, preg_match( '~switched off.*quiet-thing~', implode( ' ', form_item( 9, true ) ) ) );
	same( 'switch: nothing sent', array(), receivers() );
	same( 'switch: not again with an unknown add-on', array( 'ok', false, null ), array( GuardNgin_Check_Forms::send( 9 )['status'], isset( form_item( 9 )['auto'] ), GuardNgin_Check_Forms::automate( 9, true ) ) );
	unset( $GLOBALS['wp_filter'] );
	$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( 'quiet-thing/quiet-thing.php' ) ) );
	GuardNgin_Check_Forms::send( 9 );
	GuardNgin_Check_Forms::automate( 9, true );
	same( 'switch: off by hand', 'off', GuardNgin_Check_Forms::automate( 9, false )['auto'] );
	$age();
	form_item( 9, true );
	same( 'switch: then no test', array(), receivers() );
} );

group( 'switch: Form Vault', static function () {
	foreach ( array( 'form-vault', 'divi-form-vault' ) as $name ) {
		foreach ( array( '2.0.0' => 'on', '1.2.0' => 'none', '3.0.0' => 'none', '' => 'none' ) as $version => $want ) {
			forms_site( array( "$name/$name.php" ) );
			new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
			add_on( $name );
			unset( $GLOBALS['options'][ GuardNgin_Check_Forms::AUTO ], $GLOBALS['options'][ GuardNgin_Check_Forms::LAST ] );
			file_put_contents( WP_PLUGIN_DIR . "/$name/$name.php", "<?php\n/**\n * Plugin Name: Form Vault\n" . ( $version ? " * Version: $version\n" : '' ) . " */\n" );
			$i = GuardNgin_Check_Forms::send( 9 );
			same( "vault: $name $version", array( 'ok', $want ), array( $i['status'], isset( $i['auto'] ) ? $i['auto'] : 'none' ) );
			if ( 'on' === $want ) {
				same( "vault: $name can be switched off and on", array( 'off', 'on' ), array( GuardNgin_Check_Forms::automate( 9, false )['auto'], GuardNgin_Check_Forms::automate( 9, true )['auto'] ) );
				$GLOBALS['options'][ GuardNgin_Check_Forms::LAST ][9]['time'] -= 40 * 86400;
				$GLOBALS['mails'] = array();
				add_action( 'dfv_test_captured', 'strlen' );
				$i = form_item( 9, true );
				same( "vault: $name, somebody listens to tests: no test, no switch", array( false, 1, array() ), array( isset( $i['auto'] ), preg_match( '~waits for a click~', $i['title'] ), receivers() ) );
				unset( $GLOBALS['hooks']['dfv_test_captured'] );
			}
			unset( $GLOBALS['wp_filter'] );
			wipe( WP_PLUGIN_DIR . "/$name" );
		}
	}
} );

group( 'switch on the page', static function () {
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
	$html = static function ( $more ) {
		$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'forms' => array( 'time' => time(), 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( 'forms-test-9', 'ok', 'x' ) + $more ) ) );
		return GuardNgin_Admin::card( 'forms' );
	};
	same( 'switch on the page: off', 1, preg_match( '~<input type="checkbox" data-do="formauto" data-form="9" data-to="on">~', $html( array( 'form' => 9, 'auto' => 'off' ) ) ) );
	same( 'switch on the page: on', 1, preg_match( '~data-form="9" data-to="off" checked>~', $html( array( 'form' => 9, 'auto' => 'on' ) ) ) );
	same( 'switch on the page: none', array( 1, 0 ), array( substr_count( $html( array( 'form' => 9 ) ), 'data-do="formtest"' ), substr_count( $html( array( 'form' => 9 ) ), 'formauto' ) ) );
} );

group( 'switch never', static function () {
	// What keeps the entries or passes them on never gets the switch, and loses it.
	foreach ( array(
		'wpcf7-redirect save'  => array( 'wpcf7-redirect', array( 'redirect', 'save_lead' ), '' ),
		'wpcf7-redirect api'   => array( 'wpcf7-redirect', array( 'api_url_request' ), '' ),
		'wpcf7-redirect other' => array( 'wpcf7-redirect', array( 'mailchimp' ), '' ),
		'flamingo'             => array( 'flamingo', array(), '' ),
		'zapier'               => array( 'cf7-to-zapier', array(), '' ),
		'sheets'               => array( 'cf7-google-sheets-connector', array(), '' ),
		'unknown, sends'       => array( 'my-sender', array(), 'function my_sender_x() { wp_remote_post( "x" ); }' ),
		'unknown, saves'       => array( 'my-saver', array(), 'function my_saver_x( $wpdb ) { $wpdb->insert( "x", array() ); }' ),
		'unknown, later'       => array( 'my-later', array(), 'function my_later_x() { wp_schedule_single_event( 1, "x" ); }' ),
	) as $name => $x ) {
		$GLOBALS['options'] = array();
		$GLOBALS['mails']   = array();
		forms_site( array( "$x[0]/$x[0].php" ) );
		new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
		$GLOBALS['wpdb']->actions = $x[1];
		redirect_add_on();
		'wpcf7-redirect' === $x[0] || add_on( $x[0], $x[2] );
		$i = GuardNgin_Check_Forms::send( 9 );
		same( "switch never: $name", array( 'ok', false, null ), array( $i['status'], isset( $i['auto'] ), GuardNgin_Check_Forms::automate( 9, true ) ) );
		$GLOBALS['options'][ GuardNgin_Check_Forms::LAST ] = array();
		$GLOBALS['mails']                                  = array();
		form_item( 9, true );
		same( "switch never: $name, no automatic test", array(), receivers() );
	}
	// It was harmless when a person switched it on, and is not any more.
	$GLOBALS['options'] = array();
	forms_site( array( 'wpcf7-redirect/wpcf7-redirect.php' ) );
	new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
	$GLOBALS['wpdb']->actions = array( 'redirect' );
	GuardNgin_Check_Forms::send( 9 );
	GuardNgin_Check_Forms::automate( 9, true );
	$GLOBALS['options'][ GuardNgin_Check_Forms::LAST ][9]['time'] = time() - 26 * 86400;
	$GLOBALS['wpdb']->actions = array( 'redirect', 'save_lead' );
	$GLOBALS['mails']         = array();
	$i                        = form_item( 9, true );
	same( 'switch never: goes off, with the reason', array( 'ask', 1, array() ), array( $i['status'], preg_match( '~save_lead~', $i['detail'] ), receivers() ) );
} );

$GLOBALS['uploads'] = isset( $GLOBALS['uploads'] ) ? $GLOBALS['uploads'] : rtrim( ABSPATH, '/' ) . '/uploads';

group( 'B3', static function () {
	$P = 'GuardNgin_Pictures';
	$n = static function ( $folder, $file, $options = array(), $site = array() ) use ( $P ) {
		$GLOBALS['options']      = $options + array( 'active_plugins' => array( "$folder/$file" ) );
		$GLOBALS['site_options'] = $site;
		return count( $P::others() );
	};
	same( 'B3 wp compress', 1, $n( 'wp-compress-image-optimizer', 'wp-compress.php' ) );
	same( 'B3 webp uploads', 1, $n( 'webp-uploads', 'load.php' ) );
	same( 'B3 wp-optimize, pictures off', 0, $n( 'wp-optimize', 'wp-optimize.php', array( 'wp-optimize-autosmush' => '' ) ) );
	same( 'B3 wp-optimize smush', 1, $n( 'wp-optimize', 'wp-optimize.php', array( 'wp-optimize-autosmush' => '1' ) ) );
	same( 'B3 wp-optimize webp', 1, $n( 'wp-optimize', 'wp-optimize.php', array( 'wp-optimize-webp_conversion' => '1' ) ) );
	$GLOBALS['stub_multisite'] = array( 1 );
	same( 'B3 wp-optimize in a network', 1, $n( 'wp-optimize', 'wp-optimize.php', array(), array( 'wp-optimize-mu-autosmush' => '1' ) ) );
	$GLOBALS['stub_multisite'] = false;
	same( 'B3 siteground, pictures off', 0, $n( 'sg-cachepress', 'sg-cachepress.php', array( 'siteground_optimizer_compression_level' => '0', 'siteground_optimizer_webp_support' => '0' ) ) );
	same( 'B3 siteground compression', 1, $n( 'sg-cachepress', 'sg-cachepress.php', array( 'siteground_optimizer_compression_level' => '2' ) ) );
	same( 'B3 siteground webp', 1, $n( 'sg-cachepress', 'sg-cachepress.php', array( 'siteground_optimizer_webp_support' => '1' ) ) );
	same( 'B3 jetpack boost, pictures off', 0, $n( 'jetpack-boost', 'jetpack-boost.php' ) );
	same( 'B3 jetpack boost', 1, $n( 'jetpack-boost', 'jetpack-boost.php', array( 'jetpack_boost_status_image-cdn' => '1' ) ) );
	same( 'B3 litespeed that does not answer', 1, $n( 'litespeed-cache', 'litespeed-cache.php' ) );
	foreach ( array( '' => 0, 'img_optm-auto' => 1, 'img_optm-webp' => 1 ) as $on => $want ) {
		$GLOBALS['hooks'] = array();
		add_filter( 'litespeed_conf', static function ( $id ) use ( $on ) {
			return $id === $on;
		} );
		same( "B3 litespeed [$on]", $want, $n( 'litespeed-cache', 'litespeed-cache.php' ) );
	}
	$items = GuardNgin_Check_Pictures::plugins();
	same( 'B3 no advice to switch a cache plugin off', array( 'info', 1 ), array( $items[0]['status'], count( $items ) ) );
} );

// WP Rocket and Divi: what was done, in order.
require_once __DIR__ . '/rocket.php';
function rocket_clean_minify() {
	step( 'minify' );
}
class ET_Core_PageResource {
	public static function do_remove_static_resources() {
		step( 'css' );
		$GLOBALS['saved'][] = 'a page with the old files';
	}
}

group( 'B5', static function () {
	$do = static function ( $stop ) {
		$GLOBALS['options'] = array();
		$GLOBALS['steps']   = array();
		$GLOBALS['stop_at'] = $stop;
		return GuardNgin_Fixes::apply( 'rocket-bloat', 'automatic' )['ok'];
	};
	same( 'B5 works', true, $do( 0 ) );
	same( 'B5 pages first and last', array( 'pages', 'pages' ), array( $GLOBALS['steps'][0], end( $GLOBALS['steps'] ) ) );
	same( 'B5 a page that a visitor opened in between is gone too', array(), $GLOBALS['saved'] );
	same( 'B5 no mark stays', false, get_option( 'guardngin_clearing' ) );
	// The new home page names a file that is not there.
	$was  = isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null;
	$code = 404;
	$seen = array();
	$GLOBALS['server'] = static function ( $url ) use ( &$code, &$seen ) {
		$seen[] = $url;
		$home   = '<link href="/wp-content/cache/min/1/a.css?ver=2&#038;x=1"><link href="https://cdn.example.net/wp-content/cache/min/1/b.css"><link href="/wp-content/themes/x/style.css">';
		return false === strpos( $url, '/cache/min/' ) ? array( 'code' => 200, 'headers' => array(), 'body' => $home ) : array( 'code' => $code, 'headers' => array(), 'body' => '' );
	};
	$do( 0 );
	same( 'B5 a file is lost: the pages are cleared once more', array( array( 'pages', 'css', 'minify', 'pages', 'pages' ), 2, home_url( '/wp-content/cache/min/1/a.css?ver=2&x=1' ) ), array( $GLOBALS['steps'], count( $seen ), $seen[1] ) );
	$code = 200;
	$do( 0 );
	same( 'B5 all files are there', array( 'pages', 'css', 'minify', 'pages' ), $GLOBALS['steps'] );
	$GLOBALS['server'] = $was;
	foreach ( array( 1, 2, 3, 4 ) as $stop ) {
		same( "B5 PHP stops at step $stop", false, $do( $stop ) );
		$GLOBALS['stop_at'] = 0;
		$GLOBALS['steps']   = array();
		GuardNgin_Schedule::finish_clearing();
		same( "B5 stop $stop: not while the fix can still be running", array(), $GLOBALS['steps'] );
		$GLOBALS['options']['guardngin_clearing'] = ( time() - 31 ) . '|0';
		GuardNgin_Schedule::finish_clearing();
		GuardNgin_Schedule::finish_clearing();
		same( "B5 stop $stop: the next request clears the pages, once", array( array( 'pages' ), false ), array( $GLOBALS['steps'], get_option( 'guardngin_clearing' ) ) );
	}
	// The clean-up stops too: again later, but not for ever.
	$GLOBALS['options'] = array( 'guardngin_clearing' => ( time() - 31 ) . '|0' );
	$GLOBALS['steps']   = array();
	for ( $n = 0; $n < 9; $n++ ) {
		$GLOBALS['stop_at'] = count( $GLOBALS['steps'] ) + 1;
		GuardNgin_Schedule::finish_clearing();
		if ( isset( $GLOBALS['options']['guardngin_clearing'] ) ) {
			$GLOBALS['options']['guardngin_clearing'] = preg_replace( '~^\d+~', time() - 31, $GLOBALS['options']['guardngin_clearing'] );
		}
	}
	same( 'B5 five times at most', array( 5, false ), array( count( $GLOBALS['steps'] ), get_option( 'guardngin_clearing' ) ) );
	$GLOBALS['stop_at'] = 0;
	GuardNgin_Schedule::init();
	same( 'B5 connected to every request', true, ! empty( $GLOBALS['hooks']['init'] ) );
} );

group( 'A5', static function () {
	$log = static function ( $text ) {
		return GuardNgin_Check_Errors::read( '[' . gmdate( 'd-M-Y H:i:s' ) . ' UTC] PHP Fatal error:  ' . $text . "\n", time() )['text'];
	};
	$secret = array(
		"Uncaught Exception: Member Anna Lee has no plan in /home/annalee/public_html/wp-content/plugins/club/a.php:12",
		"Uncaught mysqli_sql_exception: Duplicate entry 'anna.lee@example.com' for key 'email' in " . ABSPATH . 'wp-includes/class-wpdb.php:2351',
		"Uncaught Error: Unknown value 'Anna Lee' for +60 12-345 6789 from 203.0.113.77 and 2001:db8:0:1:2:3:4:5 in /home/annalee/public_html/wp-content/themes/x/f.php:3",
		"Uncaught Error: Cannot open https://user.example.com/reset?key=abc123&email=anna%40example.com in " . ABSPATH . 'wp-content/plugins/club/b.php:9',
		'Uncaught Error: Cannot open https://user.example.com/anna-lee?key=abc123 in ' . ABSPATH . 'wp-content/plugins/club/b.php:9',
		"require(): Failed opening required '/home/annalee/lib/x.php' (include_path='.:/usr/share/annalee') in /home/annalee/public_html/index.php on line 4",
		'Uncaught Error: bad picture ' . ABSPATH . 'wp-content/uploads/2026/12/anna-lee-passport.jpg in ' . ABSPATH . 'wp-content/plugins/club/c.php:1',
		str_repeat( 'x', 205 ) . ' anna.lee@example.com',
	);
	foreach ( $secret as $n => $text ) {
		same( "A5 nothing personal $n", 0, preg_match( '~anna|lee|6789|203\.0|db8|abc123|/home|/usr/~i', $log( $text ) ) );
	}
	same( 'A5 the place of an exception stays', 'Uncaught Exception in wp-content/plugins/club/a.php:12', $log( $secret[0] ) );
	same( 'A5 useful text stays', 'Uncaught Error: Call to undefined function abc_def() in wp-content/plugins/club/a.php:12', $log( 'Uncaught Error: Call to undefined function abc_def() in ' . ABSPATH . 'wp-content/plugins/club/a.php:12' ) );
	same( 'A5 name of a class stays', 'Uncaught Error: Class "Club_Card" not found in wp-content/plugins/club/a.php:12', $log( 'Uncaught Error: Class "Club_Card" not found in ' . ABSPATH . 'wp-content/plugins/club/a.php:12' ) );
	same( 'A5 memory stays', 'Allowed memory size of 268435456 bytes exhausted (tried to allocate 20480 bytes) in wp-content/plugins/x/y.php on line 7', $log( 'Allowed memory size of 268435456 bytes exhausted (tried to allocate 20480 bytes) in ' . ABSPATH . 'wp-content/plugins/x/y.php on line 7' ) );
} );

group( 'A6', static function () {
	$GLOBALS['stub_multisite'] = array( 1, 2 );
	$GLOBALS['blogs']          = array( 1 => array(), 2 => array() );
	$GLOBALS['cron']           = array();
	switch_to_blog( 1 );
	$GLOBALS['options']['default_comment_status'] = 'open';
	$GLOBALS['options']['active_plugins']         = array( 'resmushit-image-optimizer/resmushit.php' );
	$GLOBALS['stub_user']                         = array( 'id' => 3, 'caps' => array( 'manage_options' ) );
	foreach ( array( 'comments-off', 'resmushit-off' ) as $fix ) {
		same( "A6 administrator of one site: $fix", array( false, 1 ), array( GuardNgin_Fixes::apply( $fix )['ok'], preg_match( '~Not allowed~', GuardNgin_Fixes::apply( $fix )['message'] ) ) );
	}
	same( 'A6 nothing changed', array( 'open', array( 'resmushit-image-optimizer/resmushit.php' ) ), array( get_option( 'default_comment_status' ), get_option( 'active_plugins' ) ) );
	$GLOBALS['stub_user']['caps'][] = 'manage_network_options';
	same( 'A6 administrator of the network', true, GuardNgin_Fixes::apply( 'comments-off' )['ok'] );
	$key                          = GuardNgin_Fixes::log()[0]['key'];
	$GLOBALS['stub_user']['caps'] = array( 'manage_options' );
	same( 'A6 undo needs it too', false, GuardNgin_Fixes::undo( $key )['ok'] );
	same( 'A6 the page asks for the same right', array( 0, 0 ), array( preg_match( "~'manage_options'~", file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-admin.php' ) ), preg_match( '~current_user_can~', file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-admin.php' ) ) ) );

	GuardNgin_Schedule::init();
	same( 'A6 connected', true, ! empty( $GLOBALS['hooks']['wp_initialize_site'][900] ) );
	GuardNgin_Schedule::new_site( (object) array( 'blog_id' => 2 ) );
	same( 'A6 no timer when active on one site only', array(), $GLOBALS['cron'] );
	$GLOBALS['site_options']['active_sitewide_plugins'] = array( GUARDNGIN_BASENAME => 1 );
	GuardNgin_Schedule::new_site( (object) array( 'blog_id' => 2 ) );
	same( 'A6 a new site gets its timer', true, isset( $GLOBALS['cron'][ GuardNgin_Schedule::HOOK ] ) );
	unset( $GLOBALS['options'] );
	$GLOBALS['options']        = array( 'default_comment_status' => 'open' );
	$GLOBALS['stub_multisite'] = false;
	same( 'A6 one site: its administrator can', true, GuardNgin_Fixes::apply( 'comments-off' )['ok'] );
} );

group( 'A7', static function () {
	foreach ( array( 'administrator' => true, 'editor' => true, 'shop_manager' => true, 'author' => false, 'contributor' => false, 'gone_role' => false ) as $role => $want ) {
		$GLOBALS['options'] = array( 'default_role' => $role );
		$ok                 = GuardNgin_Fixes::apply( 'default-role', 'automatic' )['ok'];
		same( "A7 $role", array( $want, $want ? 'subscriber' : $role ), array( $ok, get_option( 'default_role' ) ) );
	}
	$GLOBALS['options'] = array( 'default_role' => 'author' );
	$i                  = array_column( GuardNgin_Check_Security::settings(), null, 'id' )['security-default-role'];
	same( 'A7 author is a recommendation without a button', array( 'tip', '', true ), array( $i['status'], $i['fix'], ! empty( $i['say'] ) ) );
} );

/** With a throwaway key. */
class Signed_Updates extends GuardNgin_Updates {
	const PUBLIC_KEY = TEST_PUBLIC_KEY;
}

/** Without a key. */
class Unsigned_Updates extends GuardNgin_Updates {
	const PUBLIC_KEY = '';
}

group( 'A1', static function () {
	same( 'A1 the plugin has a real key', 32, strlen( (string) base64_decode( GuardNgin_Updates::PUBLIC_KEY, true ) ) );
	same( 'A1 no key in the plugin: no updates', array( '', false ), array( Unsigned_Updates::PUBLIC_KEY, Unsigned_Updates::auto_update( true, (object) array( 'plugin' => GUARDNGIN_BASENAME ) ) ) );
	same( 'A1 other plugins are not touched', true, GuardNgin_Updates::auto_update( true, (object) array( 'plugin' => 'x/x.php' ) ) );
} );

if ( ! function_exists( 'sodium_crypto_sign_keypair' ) ) {
	echo "SKIPPED A1 signature: this PHP has no sodium. WordPress brings its own copy.\n";
	return;
}
$pair = sodium_crypto_sign_keypair();
define( 'TEST_PUBLIC_KEY', base64_encode( sodium_crypto_sign_publickey( $pair ) ) );

group( 'A1 signature', static function () use ( $pair ) {
	$U    = 'Signed_Updates';
	$url  = 'https://github.com/x/guardngin/releases/download/v9.1.0/guardngin-9.1.0.zip';
	$zip  = ABSPATH . 'new.zip';
	$old  = ABSPATH . 'old.zip';
	file_put_contents( $zip, 'new code' );
	file_put_contents( $old, 'old code' );
	$sign = static function ( $file, $version, $with = null ) use ( $pair ) {
		return base64_encode( sodium_crypto_sign_detached( "guardngin release\n$version\n" . hash_file( 'sha256', $file ), sodium_crypto_sign_secretkey( $with ? $with : $pair ) ) ) . "\n";
	};
	// lane 155. The signed time of the release, in its file .info. null = there is no such file.
	$when = time() - HOUR_IN_SECONDS;
	$info = static function ( $version ) use ( $pair, &$when ) {
		return null === $when ? null : "$when\n0\n" . base64_encode( sodium_crypto_sign_detached( GuardNgin_Updates::info_message( $version, $when, 0 ), sodium_crypto_sign_secretkey( $pair ) ) ) . "\n";
	};
	// One update. Gives "installed", or the reason.
	$try = static function ( $file, $sig, $version = '9.1.0', $extra = array( 'plugin' => GUARDNGIN_BASENAME ), $reply = false ) use ( $U, $url, $info ) {
		$GLOBALS['zips']         = array( $url => $file );
		$GLOBALS['http']         = ( null === $sig ? array() : array( "$url.sig" => array( 200, '', $sig ) ) ) + ( null === $info( $version ) ? array() : array( "$url.info" => array( 200, '', $info( $version ) ) ) );
		$GLOBALS['site_options'] = array_intersect_key( $GLOBALS['site_options'], array( GuardNgin_Updates::NEWEST => 1 ) ) + array( '_site_transient_update_plugins' => (object) array( 'response' => array( GUARDNGIN_BASENAME => (object) array( 'new_version' => $version, 'package' => $url ) ) ) );
		$r                       = $U::download( $reply, $url, null, $extra );
		$left                    = count( glob( ABSPATH . 'download-*.tmp' ) );
		array_map( 'unlink', glob( ABSPATH . 'download-*.tmp' ) );
		return is_wp_error( $r ) ? ( $left ? 'file stays! ' : '' ) . preg_replace( '~^GuardNgin was not updated: |\. Nothing.*$~', '', $r->get_error_message() ) : ( is_string( $r ) ? 'installed' : $r );
	};
	same( 'A1 right signature', 'installed', $try( $zip, $sign( $zip, '9.1.0' ) ) );
	same( 'A1 bulk and automatic', 'installed', $try( $zip, $sign( $zip, '9.1.0' ), '9.1.0', array( 'plugin' => GUARDNGIN_BASENAME, 'temp_backup' => array() ) ) );
	same( 'A1 no signature', 'its signature is missing', $try( $zip, null ) );
	same( 'A1 empty signature', 'its signature is wrong', $try( $zip, '' ) );
	same( 'A1 nonsense', 'its signature is wrong', $try( $zip, 'hello' ) );
	same( 'A1 another key', 'its signature is wrong', $try( $zip, $sign( $zip, '9.1.0', sodium_crypto_sign_keypair() ) ) );
	same( 'A1 another zip', 'its signature is wrong', $try( $old, $sign( $zip, '9.1.0' ) ) );
	same( 'A1 old signed zip as a new version', 'its signature is wrong', $try( $old, $sign( $old, '8.0.0' ) ) );
	same( 'A1 older version', 'the offered version is not newer', $try( $old, $sign( $old, '8.9.9' ), '8.9.9' ) );
	// lane 155. Signed, and still not the newest: somebody with the login at GitHub offers it again.
	$seen = static function ( $version, $time ) {
		$GLOBALS['site_options'] = array( GuardNgin_Updates::NEWEST => array( 'version' => $version, 'time' => $time ) );
	};
	$good = $sign( $zip, '9.1.0' );
	$GLOBALS['site_options'] = array();
	same( 'S5 the first one is written down', array( 'installed', array( 'version' => '9.1.0', 'time' => $when ) ), array( $try( $zip, $good ), get_site_option( $U::NEWEST ) ) );
	same( 'S5 the same one again', 'installed', $try( $zip, $good ) );
	$seen( '9.2.0', $when + 60 );
	same( 'S5 an older release than one that was seen', array( 'this release is older than version 9.2.0, which this website has seen before', '9.2.0' ), array( $try( $zip, $good ), get_site_option( $U::NEWEST )['version'] ) );
	$seen( '9.0.0', $when + 60 );
	same( 'S5 a higher number, but made before the installed one', array( 'this release is older than version 9.0.0, which this website has seen before', '9.0.0' ), array( $try( $zip, $good ), get_site_option( $U::NEWEST )['version'] ) );
	$seen( '9.0.0', $when - 60 );
	same( 'S5 newer in both', 'installed', $try( $zip, $good ) );
	$GLOBALS['site_options'] = array();
	$was  = $when;
	$when = null;
	same( 'S5 without the signed time', 'the signed time of its release is missing', $try( $zip, $good ) );
	$when = time() + 30 * DAY_IN_SECONDS;
	$try( $zip, $good );
	same( 'S5 a wrong clock at a release does not stop the next one', true, get_site_option( $U::NEWEST )['time'] <= time() );
	$when                    = $was;
	$GLOBALS['site_options'] = array();
	update_option( $U::OFFER, array( 'version' => '9.1.0', 'seen' => time(), 'time' => $when, 'urgent' => 0, 'ok' => time() ) );
	$GLOBALS['asked'] = array();
	same( 'S5 the timer has asked for the time already', array( 'installed', array() ), array( $try( $zip, $good ), array_values( preg_grep( '~\.info$~', $GLOBALS['asked'] ) ) ) );
	delete_option( $U::OFFER );
	file_put_contents( ABSPATH . 'other.zip', 'bad code' );
	same( 'A1 a file that another plugin downloaded', 'its signature is wrong', $try( $zip, $sign( $zip, '9.1.0' ), '9.1.0', array( 'plugin' => GUARDNGIN_BASENAME ), ABSPATH . 'other.zip' ) );
	same( 'A1 another plugin is not our business', false, $try( $zip, null, '9.1.0', array( 'plugin' => 'x/x.php' ) ) );
	same( 'A1 plugin without a key takes nothing', false, Unsigned_Updates::signed( $zip, '9.1.0', $sign( $zip, '9.1.0' ) ) );
	same( 'A1 the real key does not take a stranger', false, GuardNgin_Updates::signed( $zip, '9.1.0', $sign( $zip, '9.1.0' ) ) );
	Unsigned_Updates::init();
	same( 'A1 connected, also without a key', array( true, true ), array( ! empty( $GLOBALS['hooks']['upgrader_pre_download'][ PHP_INT_MAX ] ), ! empty( $GLOBALS['hooks']['auto_update_plugin'] ) ) );
} );

// The scripts for a release are not in the zip, and need more than a website has.
if ( ! is_dir( GUARDNGIN_DIR . 'bin' ) || ! class_exists( 'ZipArchive' ) || ! function_exists( 'proc_open' ) ) {
	echo "SKIPPED A1 scripts\n";
	return;
}
group( 'A1 scripts', static function () {
	$run = static function ( $args, $key = null ) {
		$env = array_intersect_key( getenv(), array_flip( array( 'PATH', 'PHP_INI_SCAN_DIR', 'GN_CLOCK', 'GN_CLOCK_FROM' ) ) ) + ( null === $key ? array() : array( 'GUARDNGIN_SIGNING_KEY' => $key ) );
		$p   = proc_open( escapeshellarg( PHP_BINARY ) . ' ' . $args, array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $io, null, $env );
		$out = array( stream_get_contents( $io[1] ), stream_get_contents( $io[2] ) );
		return array( proc_close( $p ), $out[0], $out[1] );
	};
	$bin                       = GUARDNGIN_DIR . 'bin/';
	list( $code, $key, $text ) = $run( escapeshellarg( $bin . 'make-key.php' ) );
	$public                    = trim( substr( $text, strrpos( $text, ':' ) + 1 ) );
	same( 'A1 key: private on stdout only', array( 0, 64, 32, false ), array( $code, strlen( base64_decode( $key, true ) ), strlen( base64_decode( $public, true ) ), strpos( $text, $key ) ) );
	$zip = ABSPATH . 'guardngin-9.1.0.zip';
	$z   = new ZipArchive();
	$z->open( $zip, ZipArchive::CREATE );
	$z->addFromString( 'guardngin/guardngin.php', "<?php\n/**\n * Version:           9.1.0\n */" );
	$z->addFromString( 'guardngin/includes/class-guardngin-updates.php', "<?php const PUBLIC_KEY = '$public';" );
	$z->close();
	$sign = escapeshellarg( $bin . 'sign-release.php' ) . ' ';
	$r    = $run( $sign . escapeshellarg( $zip ), $key );
	same( 'A1 sign', array( 0, 'signed' ), array( $r[0], substr( $r[1], 0, 6 ) ) );
	same( 'A1 sign never shows the key', false, strpos( $r[1] . $r[2] . file_get_contents( "$zip.sig" ), $key ) );
	same( 'A1 the plugin takes this signature', true, sodium_crypto_sign_verify_detached( base64_decode( trim( file_get_contents( "$zip.sig" ) ) ), GuardNgin_Updates::message( $zip, '9.1.0' ), base64_decode( $public ) ) );
	$info = static function () use ( $zip, $public ) {
		list( $time, $urgent, $signature ) = explode( "\n", trim( file_get_contents( "$zip.info" ) ) );
		return array( abs( time() - $time ) < 60, $urgent, sodium_crypto_sign_verify_detached( base64_decode( $signature ), GuardNgin_Updates::info_message( '9.1.0', $time, $urgent ), base64_decode( $public ) ) );
	};
	same( 'A1 the plugin takes the release time', array( true, '0', true ), $info() );
	$run( $sign . escapeshellarg( $zip ) . ' --urgent', $key );
	same( 'A1 an urgent release', array( true, '1', true ), $info() );
	unlink( "$zip.info" );
	unlink( "$zip.sig" );
	// lane 155. A release with a time that is too old would be refused by every website.
	$late = ABSPATH . 'late/guardngin-9.1.0.zip';
	is_dir( dirname( $late ) ) || mkdir( dirname( $late ) );
	file_put_contents( ABSPATH . 'late.php', "<?php\n/**\n * Version:           9.1.0\n */" );
	touch( ABSPATH . 'late.php', time() + 3 * DAY_IN_SECONDS );
	$z = new ZipArchive();
	$z->open( $late, ZipArchive::CREATE | ZipArchive::OVERWRITE );
	$z->addFile( ABSPATH . 'late.php', 'guardngin/guardngin.php' );
	$z->addFromString( 'guardngin/includes/class-guardngin-updates.php', "<?php const PUBLIC_KEY = '$public';" );
	$z->close();
	unlink( ABSPATH . 'late.php' ); // The firewall of a later part counts PHP files in this folder.
	$r = $run( $sign . escapeshellarg( $late ), $key );
	same( 'S5 sign refuses: the clock is behind', array( 1, 1, false ), array( $r[0], substr_count( $r[2], 'the clock of this computer' ), is_file( "$late.sig" ) ) );
	copy( $zip, ABSPATH . 'guardngin-9.2.0.zip' );
	foreach ( array( 'no key' => array( $zip, null ), 'wrong key' => array( $zip, base64_encode( sodium_crypto_sign_secretkey( sodium_crypto_sign_keypair() ) ) ), 'public key' => array( $zip, $public ), 'other version in the name' => array( ABSPATH . 'guardngin-9.2.0.zip', $key ) ) as $n => $x ) {
		same( "A1 sign refuses: $n", array( 1, false ), array( $run( $sign . escapeshellarg( $x[0] ), $x[1] )[0], is_file( "$x[0].sig" ) ) );
	}
} );
