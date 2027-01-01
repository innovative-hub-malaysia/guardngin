<?php
/**
 * Tests of GuardNgin_Sender and GuardNgin_Sender_Look: the website sends its emails as its own domain. lane sender.
 *
 * @package GuardNgin
 */

/** The parts of PHPMailer that the sender needs, and a server that can refuse. */
class Sender_Mailer {
	public $Mailer = 'mail';
	public $From   = 'wordpress@example.com';
	public $Sender = '';
	public function getTranslations() {
		return array( 'instantiate' => 'Mail-Funktion konnte nicht initialisiert werden.' );
	}
}
if ( ! class_exists( 'PHPMailer\PHPMailer\PHPMailer', false ) ) {
	// phpcs:ignore Squiz.PHP.Eval -- a class in a namespace of its own, only for the test.
	eval( 'namespace PHPMailer\PHPMailer; class PHPMailer { public $CharSet, $Subject, $Body, $Sender = "", $from, $to; function __construct( $e ) {} function isMail() {} function setFrom( $f, $n, $auto ) { $this->from = $f; } function addAddress( $a ) { $this->to = $a; } function send() { return \sender_server( $this ); } }' );
}
/** What the server does with a test email. */
function sender_server( $m ) {
	$GLOBALS['sender_sent'][] = array( $m->to, $m->from, $m->Sender );
	if ( ! call_user_func( $GLOBALS['sender_takes'], $m->Sender ) ) {
		throw new Exception( 'Could not instantiate mail function.' );
	}
	return true;
}
/** The database: which published forms are there? */
class Sender_Db extends Fake_Db {
	public $last_error = '';
	public $breaks     = false;
	public function get_col( $q = null, $x = 0 ) {
		$this->last_error = $this->breaks ? 'gone away' : '';
		return $this->breaks ? array() : array_keys( array_filter( $GLOBALS['posts'], static function ( $p ) {
			return isset( $p['post_status'] ) && 'publish' === $p['post_status'];
		} ) );
	}
}
$sender_was      = array( $GLOBALS['wpdb'], $GLOBALS['posts'], $GLOBALS['postmeta'] );
$GLOBALS['wpdb'] = new Sender_Db();
/** Forms of the website: number => receiver in Contact Form 7, or the content of a page. */
function sender_forms( $forms, $admin = 'owner@gmail.com' ) {
	$GLOBALS['posts']                  = array();
	$GLOBALS['postmeta']               = array();
	$GLOBALS['options']['admin_email'] = $admin;
	foreach ( $forms as $id => $text ) {
		$cf7                      = false === strpos( $text, 'contact_form' );
		$GLOBALS['posts'][ $id ]  = array( 'post_status' => 'publish', 'post_type' => $cf7 ? 'wpcf7_contact_form' : 'page', 'post_content' => $text );
		$cf7 && $GLOBALS['postmeta'][ $id ]['_mail'] = array( 'recipient' => $text );
	}
}
/** A state in which everything fits. */
function sender_on( $more = array(), $to = 'test@example.org' ) {
	$GLOBALS['options'][ GuardNgin_Settings::OPTION ]['test_email'] = $to;
	sender_forms( array( 900 => 'Enquiry@Example.com' ) );
	$GLOBALS['options'][ GuardNgin_Sender::OPTION ] = $more + array( 'box' => array( 'id' => 900, 'sum' => md5( 'enquiry@example.com' ) ), 'on' => time(), 'domains' => array( 'example.com' => time() ), 'host' => GuardNgin_Sender::host(), 'broke' => 0, 'no' => '', 'no_at' => 0 );
}
/** One email: what is its hidden sender when it goes out, and after that? */
function sender_mail( $from, $mailer = null, $ok = true, $error = 'Could not instantiate mail function.' ) {
	$m = $mailer ? $mailer : new Sender_Mailer();
	$GLOBALS['phpmailer'] = $m;
	$m->From              = $from;
	GuardNgin_Sender::sender( $m );
	$out = $m->Sender;
	$ok ? GuardNgin_Sender::clear() : GuardNgin_Sender::failed( new WP_Error( 'wp_mail_failed', $error ) );
	return $out;
}
/** DNS with these answers. false = no answer. */
function sender_dns( $dns, &$dark ) {
	return static function ( $name, $type ) use ( $dns, &$dark ) {
		$r    = isset( $dns[ "$type $name" ] ) ? $dns[ "$type $name" ] : array();
		$dark = $dark || false === $r;
		return $r ? $r : array();
	};
}

group( 'sender: asleep, as it is delivered', static function () {
	same( 'asleep', true, GuardNgin_Sender::asleep() );
	$hooks = static function () {
		$GLOBALS['hooks'] = array();
		GuardNgin_Sender::init();
		return array_keys( $GLOBALS['hooks'] );
	};
	same( 'asleep: no hook', array(), $hooks() );
	sender_on();
	$was = $GLOBALS['options'][ GuardNgin_Sender::OPTION ];
	same( 'asleep: a website where it was on sends as before', '', sender_mail( 'wordpress@example.com' ) );
	$job  = new GuardNgin_Job();
	$look = GuardNgin_Runner::load( 'vault' );
	same( 'asleep: no point, and no question to DNS', array( array(), array() ), array( $look::sender( $job ), (array) $job->data ) );
	$GLOBALS['sender_sent']  = array();
	$GLOBALS['sender_takes'] = '__return_true';
	$r                       = GuardNgin_Fixes::apply( 'sender-own', 'automatic' );
	same( 'asleep: not by itself and not by hand, no email, no line', array( false, false, array(), array() ), array( GuardNgin_Fixes::is_mine( 'sender-own' ), $r['ok'], $GLOBALS['sender_sent'], GuardNgin_Fixes::log() ) );
	same( 'asleep: the option stays', $was, $GLOBALS['options'][ GuardNgin_Sender::OPTION ] );

	// The update from 1.5.9: the point and its button go at once.
	$t = 'GuardNgin_Tools';
	update_option( 'guardngin_results', array( 'vault' => array( 'time' => time(), 'items' => array( $t::item( 'email-sender', 'fix', 'x', '', 'sender-own' ), $t::item( 'vault-old', 'info', 'y' ) ) ) ) );
	$GLOBALS['options'][ GuardNgin_Schedule::VERSION ] = '1.5.9';
	$GLOBALS['stub_admin']                             = true;
	GuardNgin_Schedule::upgrade();
	$GLOBALS['stub_admin'] = false;
	same( 'asleep: no old point after the update', array( 'vault-old' ), array_column( get_option( 'guardngin_results' )['vault']['items'], 'id' ) );
	same( 'asleep: and the option is as it was', $was, $GLOBALS['options'][ GuardNgin_Sender::OPTION ] );

	// A line of 1.5.9 in History.
	update_option( GuardNgin_Fixes::LOG, array( array( 'key' => 'k', 'time' => time() - 60, 'fix' => 'sender-own', 'by' => 'automatic', 'ok' => true, 'message' => 'x', 'old' => array(), 'new' => array(), 'undone' => 0 ) ) );
	$r = GuardNgin_Fixes::undo( 'k' );
	same( 'asleep: its Undo works, and is remembered', array( true, 0, 'undone' ), array( $r['ok'], GuardNgin_Sender::state()['on'], GuardNgin_Fixes::off( 'sender-own' )['why'] ) );
	GuardNgin_Sender::$awake = true;
	same( 'the control: awake it has its hooks', array( 'phpmailer_init', 'wp_mail_succeeded', 'wp_mail_failed' ), $hooks() );
} );

group( 'sender: at each email', static function () {
	sender_on();
	same( 'the host sets nothing in this PHP', '', GuardNgin_Sender::hindered() );
	same( 'the mailbox of the form, not the address in From', 'enquiry@example.com', sender_mail( 'wordpress@example.com' ) );
	same( 'large letters in the domain', 'enquiry@example.com', sender_mail( 'Info@Example.com' ) );
	foreach ( array( 'a@gmail.com', 'a@shop.example.com', 'a@notexample.com', 'a@example.com.evil.org', 'a b@example.com', "a@example.com\n-X/tmp/x", 'a@example.com -X/tmp/x', '-a@example.com', "a'b@example.com", 'a+b@example.com', '"a"@example.com', 'ä@example.com', '', null ) as $bad ) {
		same( 'not this one: ' . json_encode( $bad ), '', sender_mail( $bad ) );
	}
	$m         = new Sender_Mailer();
	$m->Mailer = 'smtp';
	same( 'not when a plugin sends over SMTP', '', sender_mail( 'a@example.com', $m ) );
	$m         = new Sender_Mailer();
	$m->Sender = 'bounce@example.net';
	same( 'another plugin has set one: it stays', 'bounce@example.net', sender_mail( 'a@example.com', $m ) );
	same( 'also after the email', 'bounce@example.net', $m->Sender );
	GuardNgin_Sender::sender( null );
	GuardNgin_Sender::sender( new stdClass() );
	same( 'something that is no PHPMailer does nothing', true, true );
} );

group( 'sender: when it does not count', static function () {
	foreach ( array(
		'off'                         => array( 'on' => 0 ),
		'another server'              => array( 'host' => 'x' ),
		'no name of the server'       => array( 'host' => '' ),
		'the yes is older than a month' => array( 'domains' => array( 'example.com' => time() - 31 * DAY_IN_SECONDS ) ),
		'no domain'                   => array( 'domains' => array() ),
	) as $name => $more ) {
		sender_on( $more );
		same( $name, '', sender_mail( 'a@example.com' ) );
	}
	sender_on();
	same( 'and with all of it', 'enquiry@example.com', sender_mail( 'a@example.com' ) );
	$GLOBALS['options'][ GuardNgin_Sender::OPTION ] = 'broken';
	same( 'a broken option', '', sender_mail( 'a@example.com' ) );
} );

group( 'sender: three emails with the same PHPMailer', static function () {
	sender_on();
	$m = new Sender_Mailer();
	same( 'own, foreign, own', array( 'enquiry@example.com', '', 'enquiry@example.com' ), array( sender_mail( 'a@example.com', $m ), sender_mail( 'x@gmail.com', $m ), sender_mail( 'b@example.com', $m ) ) );
	// A plugin that took the two hooks at the end away.
	$GLOBALS['phpmailer'] = $m;
	$m->From              = 'a@example.com';
	GuardNgin_Sender::sender( $m );
	$m->From = 'x@gmail.com';
	GuardNgin_Sender::sender( $m );
	same( 'also without the end of the first one', '', $m->Sender );
} );

group( 'sender: an email fails', static function () {
	sender_on();
	sender_mail( 'a@example.com', null, false, 'Invalid address: (to): x' );
	same( 'a wrong address is not the sender', true, GuardNgin_Sender::state()['on'] > 0 );
	sender_mail( 'x@gmail.com', null, false );
	same( 'an email without our sender neither', true, GuardNgin_Sender::state()['on'] > 0 );
	$m = new Sender_Mailer();
	sender_mail( 'a@example.com', $m, false );
	same( 'PHP could not hand it over: off', array( 0, 1, '' ), array( GuardNgin_Sender::state()['on'], GuardNgin_Sender::state()['broke'], $m->Sender ) );
	sender_on();
	sender_mail( 'a@example.com', null, false, 'Mail-Funktion konnte nicht initialisiert werden.' );
	same( 'in the language of the website', 0, GuardNgin_Sender::state()['on'] );
} );

group( 'sender: SPF', static function () {
	$at = static function ( $spf, $ours = array( '203.0.113.5' ), $more = array() ) {
		$dark = false;
		$ask  = sender_dns( array( 'TXT example.com' => $spf ) + $more, $dark );
		return GuardNgin_Sender_Look::allowed( $ask, 'example.com', $ours, $dark );
	};
	same( 'allowed', true, $at( array( 'x=1', 'v=spf1 ip4:203.0.113.0/24 ~all' ) ) );
	same( 'not allowed', false, $at( array( 'v=spf1 ip4:192.0.2.0/24 ~all' ) ) );
	same( 'no record', false, $at( array( 'x=1' ) ) );
	same( 'no answer: not known', null, $at( false ) );
	same( 'two records', false, $at( array( 'v=spf1 ip4:203.0.113.5 ~all', 'v=spf1 a ~all' ) ) );
	same( 'too many questions in it', false, $at( array( 'v=spf1 ip4:203.0.113.5 ' . str_repeat( 'a:x.example.com ', 11 ) . '~all' ) ) );
	same( 'address of the server not known', null, $at( array( 'v=spf1 ip4:203.0.113.5 ~all' ), array() ) );
	same( 'one of two addresses is missing', false, $at( array( 'v=spf1 ip4:203.0.113.5 ~all' ), array( '203.0.113.5', '2600:1::5' ) ) );
	same( 'both are there', true, $at( array( 'v=spf1 ip4:203.0.113.5 ip6:2600:1::/64 ~all' ), array( '203.0.113.5', '2600:1::5' ) ) );
	same( 'the new kind by a name, written in another way', true, $at( array( 'v=spf1 a ~all' ), array( '2600:1::5' ), array( 'AAAA example.com' => array( '2600:0001:0:0:0:0:0:5' ) ) ) );
	same( 'part of a byte', array( true, false ), array( GuardNgin_Sender_Look::in_six( '2600:1:8000::1', 'ip6:2600:1:8000::/33' ), GuardNgin_Sender_Look::in_six( '2600:1:7000::1', 'ip6:2600:1:8000::/33' ) ) );
	same( 'not one with ip4, and nothing broken', array( false, false, false ), array( GuardNgin_Sender_Look::in_six( '2600::1', 'ip4:0.0.0.0/0' ), GuardNgin_Sender_Look::in_six( '2600::1', 'ip6:zz' ), GuardNgin_Sender_Look::in_six( '', 'ip6:::/0' ) ) );
	$dark = false;
	$ask  = sender_dns( array( 'A s1.example.net' => array( '203.0.113.9', '10.0.0.1' ), 'AAAA s1.example.net' => array( '2600:1::5' ) ), $dark );
	same( 'the addresses of a server', array( '203.0.113.5', '203.0.113.9', '2600:1::5' ), GuardNgin_Sender_Look::addresses( $ask, '203.0.113.5', 's1.example.net' ) );
	same( 'behind a proxy, and the name says nothing', array(), GuardNgin_Sender_Look::addresses( $ask, '10.0.0.4', 'web' ) );
} );

group( 'sender: what is kept', static function () {
	unset( $GLOBALS['options'][ GuardNgin_Sender::OPTION ] );
	$s = GuardNgin_Sender_Look::keep( array( 'example.com' => true ) );
	same( 'a yes, and it is not on by that', array( 0, array( 'example.com' ), GuardNgin_Sender::host() ), array( $s['on'], array_keys( $s['domains'] ), $s['host'] ) );
	sender_on();
	same( 'no answer: it stays', true, isset( GuardNgin_Sender_Look::keep( array( 'example.com' => null ) )['domains']['example.com'] ) );
	same( 'a no: gone, and the next email has nothing', array( array(), '' ), array( GuardNgin_Sender_Look::keep( array( 'example.com' => false ) )['domains'], sender_mail( 'a@example.com' ) ) );
	sender_on( array( 'host' => 'old', 'no' => 'server', 'broke' => 3 ) );
	$s = GuardNgin_Sender_Look::keep( array( 'example.com' => true ) );
	same( 'another server starts again', array( 0, 0, '' ), array( $s['on'], $s['broke'], $s['no'] ) );
} );

group( 'sender: a mailbox that takes emails', static function () {
	$to = static function ( $forms, $admin = 'owner@gmail.com', $log = array(), $old = array() ) {
		sender_forms( $forms, $admin );
		$GLOBALS['options'][ GuardNgin_Maillog::OPTION ] = array_map( static function ( $l ) {
			return array( 'time' => time() - 60 + $l[0], 'result' => $l[1], 'to' => $l[2], 'subject' => '' );
		}, $log );
		return GuardNgin_Sender::box( array( 'box' => GuardNgin_Sender_Look::choose( 'example.com', $old ) ) );
	};
	same( 'the receiver of a form', 'info@example.com', $to( array( 5 => 'Info@example.com' ) ) );
	same( 'before the administration email', 'info@example.com', $to( array( 5 => 'info@example.com' ), 'boss@example.com' ) );
	same( 'the one of most forms', 'b@example.com', $to( array( 5 => 'a@example.com', 6 => 'b@example.com', 7 => 'x@gmail.com, b@example.com' ) ) );
	same( 'a form of Divi', 'divi@example.com', $to( array( 8 => '[et_pb_contact_form email="divi@example.com"]' ) ) );
	same( 'the form names the administration email', 'boss@example.com', $to( array( 5 => '[_site_admin_email]' ), 'boss@example.com' ) );
	same( 'no form: the administration email', 'boss@example.com', $to( array(), 'Boss@example.com' ) );
	foreach ( array( 'x@gmail.com', 'x@shop.example.com', 'x@notexample.com', '[your-email]', 'a+b@example.com' ) as $other ) {
		same( 'none: ' . $other, '', $to( array( 5 => $other ) ) );
	}
	same( 'wordpress@ of From is never taken', '', $to( array() ) );
	$full = 'failed (mailbox full)';
	same( 'full: the next one', 'boss@example.com', $to( array( 5 => 'info@example.com' ), 'boss@example.com', array( array( 1, $full, 'i***@example.com' ) ) ) );
	same( 'full, and no other one', '', $to( array( 5 => 'info@example.com' ), 'x@gmail.com', array( array( 1, $full, 'i***@example.com' ) ) ) );
	same( 'does not exist', '', $to( array( 5 => 'info@example.com' ), 'x@gmail.com', array( array( 1, 'failed (address refused)', 'x***@gmail.com, i***@example.com' ) ) ) );
	same( 'an email went out to it since', 'info@example.com', $to( array( 5 => 'info@example.com' ), 'x@gmail.com', array( array( 1, $full, 'i***@example.com' ), array( 2, 'sent', 'i***@example.com' ) ) ) );
	same( 'another error says nothing about it', 'info@example.com', $to( array( 5 => 'info@example.com' ), 'x@gmail.com', array( array( 1, 'failed (login refused)', 'i***@example.com' ) ) ) );
	$GLOBALS['wpdb']->breaks = true;
	same( 'the database does not answer: the old choice', 'info@example.com', $to( array( 5 => 'info@example.com' ), 'x@gmail.com', array(), array( 'id' => 5, 'sum' => md5( 'info@example.com' ) ) ) );
	$GLOBALS['wpdb']->breaks = false;
	unset( $GLOBALS['options'][ GuardNgin_Maillog::OPTION ] );
	sender_on();
	same( 'no address in the option', 0, preg_match( '~enquiry~i', serialize( GuardNgin_Sender_Look::keep( array( 'example.com' => true ) ) ) ) );
	$GLOBALS['postmeta'][900]['_mail']['recipient'] = 'new@example.com';
	same( 'somebody changes the form: nothing, until the check', '', sender_mail( 'a@example.com' ) );
	GuardNgin_Sender_Look::keep( array( 'example.com' => true ) );
	same( 'after the check the new one', 'new@example.com', sender_mail( 'a@example.com' ) );
	$GLOBALS['posts'][900]['post_status'] = 'trash';
	same( 'the form is in the trash', '', sender_mail( 'a@example.com' ) );
} );

group( 'sender: the point', static function () {
	$is = static function ( $s, $may = true, $to = 'test@example.org' ) {
		sender_on( $s, $to );
		$i = GuardNgin_Sender_Look::item( GuardNgin_Sender::state(), $may );
		return array( $i['status'], $i['fix'] );
	};
	same( 'on', array( 'ok', '' ), $is( array() ) );
	same( 'could be on', array( 'fix', 'sender-own' ), $is( array( 'on' => 0 ) ) );
	same( 'the server refused it: no more tries', array( 'info', '' ), $is( array( 'on' => 0, 'no' => 'server' ) ) );
	same( 'failed twice: once more', array( 'fix', 'sender-own' ), $is( array( 'on' => 0, 'broke' => 2 ) ) );
	same( 'failed three times', array( 'info', '' ), $is( array( 'on' => 0, 'broke' => 3 ) ) );
	same( 'SPF does not allow it', array( 'info', '' ), $is( array( 'domains' => array() ), false ) );
	same( 'not known', array( 'info', '' ), $is( array( 'domains' => array() ), null ) );
	$no = array( 'box' => array() );
	same( 'no mailbox: calm, no fix, also when it was on', array( array( 'info', '' ), array( 'info', '' ) ), array( $is( $no + array( 'on' => 0 ) ), $is( $no ) ) );
	sender_on();
	same( 'who gets the message about a lost email, without the whole address', array( true, false ), array( false !== strpos( GuardNgin_Sender_Look::item( GuardNgin_Sender::state(), true )['detail'], 'e***@example.com' ), strpos( GuardNgin_Sender_Look::item( GuardNgin_Sender::state(), true )['detail'], 'enquiry' ) ) );
	same( 'no address for a test: it says so', array( 'info', '' ), $is( array( 'on' => 0 ), true, '' ) );
} );

group( 'sender: the test, and Undo', static function () {
	$run = static function ( $takes ) {
		sender_on( array( 'on' => 0 ) );
		$GLOBALS['sender_sent']  = array();
		$GLOBALS['sender_takes'] = $takes;
		unset( $GLOBALS['options'][ GuardNgin_Maillog::OPTION ] );
		$r = GuardNgin_Fixes::apply( 'sender-own', 'automatic' );
		return array( $r['ok'], GuardNgin_Sender::state()['on'] > 0, GuardNgin_Sender::state()['no'], array_column( $GLOBALS['sender_sent'], 2 ), count( GuardNgin_Maillog::all() ) );
	};
	same( 'the server takes it', array( true, true, '', array( 'enquiry@example.com' ), 1 ), $run( static function () {
		return true;
	} ) );
	same( 'only to the test address', array( array( 'test@example.org', 'wordpress@example.com', 'enquiry@example.com' ) ), $GLOBALS['sender_sent'] );
	same( 'emails have it from now on', 'enquiry@example.com', sender_mail( 'a@example.com' ) );
	$log = GuardNgin_Fixes::log();
	$r   = GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'Undo', array( true, '', 'undone' ), array( $r['ok'], sender_mail( 'a@example.com' ), GuardNgin_Fixes::off( 'sender-own' )['why'] ) );
	unset( $GLOBALS['options'][ GuardNgin_Fixes::OFF ] );
	same( 'the server refuses the sender', array( false, false, 'server', array( 'enquiry@example.com', '' ), 0 ), $run( static function ( $sender ) {
		return '' === $sender;
	} ) );
	unset( $GLOBALS['options'][ GuardNgin_Fixes::OFF ] );
	same( 'the server takes nothing: that is not the sender', array( false, false, '', array( 'enquiry@example.com', '' ), 0 ), $run( static function () {
		return false;
	} ) );
	unset( $GLOBALS['options'][ GuardNgin_Fixes::OFF ] );
	sender_on( array( 'on' => 0, 'domains' => array() ) );
	$GLOBALS['sender_sent'] = array();
	same( 'SPF changed in between: no email at all', array( false, array() ), array( GuardNgin_Fixes::apply( 'sender-own', 'automatic' )['ok'], $GLOBALS['sender_sent'] ) );
} );

GuardNgin_Sender::$awake = false;
unset( $GLOBALS['options'][ GuardNgin_Sender::OPTION ], $GLOBALS['options'][ GuardNgin_Fixes::OFF ], $GLOBALS['options'][ GuardNgin_Maillog::OPTION ], $GLOBALS['phpmailer'] );
list( $GLOBALS['wpdb'], $GLOBALS['posts'], $GLOBALS['postmeta'] ) = $sender_was;
