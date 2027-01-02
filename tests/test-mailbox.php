<?php
/**
 * The mailbox of the client is full, and somebody says so. lane 155. Every enquiry in here is invented.
 *
 * @package GuardNgin
 */

$mailbox_keep = array( $GLOBALS['wpdb'], WPCF7_ContactForm::$all );
require_once __DIR__ . '/vault-stubs.php';

group( 'mailbox: the words of mail servers', static function () {
	foreach ( array(
		// The receiver: the code 4.2.2 or 5.2.2, or words that name the mailbox or the person.
		'SMTP Error: The following recipients failed: ann@example.com: 452 4.2.2 Mailbox is full' => 'mailbox full',
		'552-5.2.2 The email account that you tried to reach is over quota.' => 'mailbox full',
		'552 The email account that you tried to reach is over quota.' => 'mailbox full',
		'450 4.2.2 <ann@example.com>: Recipient address rejected: User is over quota' => 'mailbox full',
		'Mailbox quota exceeded' => 'mailbox full',
		'554 mailbox full' => 'mailbox full',
		'552 5.2.2 <ann@example.com> Quota exceeded (mailbox for user is full)' => 'mailbox full',
		'452 4.2.2 The recipient\'s inbox is out of storage space.' => 'mailbox full',
		'The recipient\'s inbox is out of storage space' => 'mailbox full',
		'554 delivery error: dd This user doesn\'t have a yahoo.com account; mailbox over quota' => 'mailbox full',
		'552 User quota exceeded' => 'mailbox full',
		'550 Mailbox size limit exceeded' => 'mailbox full',
		'Quota exceeded for user ann' => 'mailbox full',
		'552 5.2.2 Over quota' => 'mailbox full',
		'The user has no storage space left' => 'mailbox full',
		'This mailbox has no space' => 'mailbox full',
		'User\'s mailbox is full' => 'mailbox full',
		'452 4.2.2 Full inbox' => 'mailbox full',
		'552 Requested mail action aborted: exceeded storage allocation' => 'mailbox full',
		'522 recipient has exceeded mailbox limit' => 'mailbox full',
		// The service that sends, and then nobody has to empty a mailbox.
		'Your monthly email quota has been reached' => 'sending limit',
		'You have exceeded your plan quota' => 'sending limit',
		'Your account quota is exceeded' => 'sending limit',
		'Quota exceeded for quota metric \'Queries\' and limit \'Queries per minute per user\' of service \'gmail.googleapis.com\' for consumer \'project_number:1\'.' => 'sending limit',
		'550 5.4.5 Daily user sending quota exceeded' => 'sending limit',
		'550 5.4.5 Daily user sending limit exceeded. For more information on Gmail sending limits go to' => 'sending limit',
		'550 5.2.2 Submission quota exceeded: The sender has exceeded the recipient rate limit' => 'sending limit',
		'454 Throttling failure: Daily message quota exceeded.' => 'sending limit',
		'550 user ann has exceeded its 24-hour sending limit. Messages to 250 recipients out of 250 allowed have been sent' => 'sending limit',
		'Domain example.com has exceeded the max emails per hour (100/100 (100%)) allowed. Message will be reattempted later' => 'sending limit',
		'Domain example.com has exceeded the max defers and failures per hour (5/5 (100%)) allowed. Message discarded.' => 'sending limit',
		'550 5.1.90 Your message can\'t be sent because you\'ve reached your daily limit for message recipients' => 'sending limit',
		'Quota exceeded' => 'sending limit',
		'451 4.7.1 Ratelimit "out_ratelimit" exceeded' => 'sending limit',
		'This mailbox has reached its monthly sending quota' => 'sending limit',
		// Something else, or nobody knows.
		'552 5.3.4 Message size exceeds fixed limit' => '',
		'552 5.3.4 Message size exceeds quota' => '',
		'452 4.3.1 Insufficient system storage' => '',
		'552 Message rejected: it speaks about a password' => '',
		'452 Insufficient storage' => '',
		'550 5.1.1 User unknown; full details in the log' => 'address refused',
		'550 5.1.1 User unknown' => 'address refused',
		'550 mailbox not found' => 'address refused',
		'552-5.7.0 This message was blocked because its content presents a potential security issue' => 'refused as spam',
		'The following recipients failed: ann@example.com: 550 5.7.1 blocked using zen.spamhaus.org' => 'refused as spam',
		'550 High probability of spam' => 'refused as spam',
		'SMTP Error: Could not authenticate.' => 'login refused',
		'454 4.7.0 Too many login attempts, please try again later. authentication failed' => 'login refused',
		'SMTP connect() failed.' => 'no connection',
	) as $text => $want ) {
		same( "words: $text", $want, GuardNgin_Maillog::why( $text ) );
	}
	GuardNgin_Maillog::failed( new WP_Error( 'wp_mail_failed', 'The following recipients failed: ann@example.com: 452 4.2.2 Mailbox is full', array( 'to' => 'ann@example.com' ) ) );
	same( 'words: in the email log', 'failed (mailbox full)', GuardNgin_Maillog::all()[0]['result'] );
} );

/** A website with a Divi form to client@example.com that has saved enquiries. */
function mailbox_site() {
	vault_site();
	$GLOBALS['wpdb']->run( "UPDATE wp_posts SET post_content = '[et_pb_contact_form email=\"client@example.com\" title=\"x\"]' WHERE ID = 7" );
	vault_files( 'form-vault', true );
	vault_enquiry( 'divi', 1700000000, 'Ann' ); // Makes its table.
	GuardNgin_Runner::load( 'maillog' );
	vault_log();
}

/** Lines in the record of the mail plugin: text, and so many days ago. */
function mailbox_record( $text, $days, $by = 'divi' ) {
	foreach ( (array) $days as $ago ) {
		$GLOBALS['wpdb']->run( 'INSERT INTO wp_easywpsmtp_debug_events ( content, initiator, event_type, created_at ) VALUES ( ?, ?, 0, ? )', array( $text, vault_code( $by ), gmdate( 'Y-m-d H:i:s', time() - (int) ( $ago * DAY_IN_SECONDS ) ) ) );
	}
}

/** The email log: days ago, result, to, mark of the form (empty = none), subject. */
function mailbox_log( ...$lines ) {
	update_option( GuardNgin_Maillog::OPTION, array_map( static function ( $l ) {
		return ( empty( $l[3] ) ? array() : array( 'form' => $l[3] ) ) + array( 'time' => time() - (int) ( $l[0] * DAY_IN_SECONDS ), 'result' => $l[1], 'to' => $l[2], 'subject' => isset( $l[4] ) ? $l[4] : '' );
	}, $lines ) );
}

/** The point: "now" or "to do" and its title. Empty = there is none. */
function mailbox_point() {
	$p = vault_points( 'mailbox' );
	$p = isset( $p['vault-mailbox'] ) ? $p['vault-mailbox'] : null;
	return $p ? ( GuardNgin_Runner::urgent( $p ) ? 'now ' : 'to do ' ) . $p['title'] : '';
}

const MAILBOX_FULL = "SMTP Error: The following recipients failed: client@example.com: 452 4.2.2 Mailbox is full";
const MAILBOX_NOW  = 'now New enquiries do not reach you, because your mailbox is full';

group( 'mailbox: full, and the record of the mail plugin says so', static function () {
	mailbox_site();
	same( 'nothing in the records', '', mailbox_point() );
	mailbox_record( MAILBOX_FULL, array( 40, 12, 3 ) );
	same( 'the newest enquiry did not arrive', MAILBOX_NOW, mailbox_point() );
	$p = vault_points( 'mailbox' )['vault-mailbox'];
	same( 'how often and since when, a person can answer', array( 1, 'mailbox-space', 'you' ), array( preg_match( '~It refused 3 emails since ' . wp_date( 'j M Y', time() - 40 * DAY_IN_SECONDS ) . ', the last one on ~', $p['detail'] ), $p['fix'], GuardNgin_Tools::who( $p ) ) );
	same( 'no address in it', false, strpos( wp_json_encode( array( $p, $GLOBALS['options'] ) ), 'client@example.com' ) );
	mailbox_record( 'SMTP Error: Could not authenticate.', 1 );
	same( 'another reason since', '', mailbox_point() );
	mailbox_site();
	mailbox_record( MAILBOX_FULL, 45 );
	same( 'nobody wrote for a long time: to look at, and no alarm', 'to do The mailbox was full when the last enquiry came', mailbox_point() );
	mailbox_site();
	mailbox_record( MAILBOX_FULL, 2, 'core' );
	same( 'an email of WordPress itself is no enquiry', '', mailbox_point() );
	mailbox_record( MAILBOX_FULL, 1, 'other' );
	same( 'neither is one that nobody knows', '', mailbox_point() );
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 1, 'first' => time() - DAY_IN_SECONDS + 3, 'last' => time() - DAY_IN_SECONDS + 3 );
	same( 'but an enquiry of that minute reached nobody', MAILBOX_NOW, mailbox_point() );
	$GLOBALS['wpdb']->sick = 'debug_events';
	same( 'the database gives no answer: the enquiries are named all the same', 'Enquiries that were saved, but nobody got the email: 1', vault_points( 'unsent' )['vault-unsent']['title'] );
} );

group( 'mailbox: is it still full?', static function () {
	mailbox_site();
	$full = array( 3, 'failed (mailbox full)', 'c***@example.com', 'abc' );
	$test = '[IHTEST www.example.com] x';
	mailbox_log( $full );
	same( 'only the email log of GuardNgin knows it', MAILBOX_NOW, mailbox_point() );
	same( 'and names the mailbox as the log does', 1, preg_match( '~Mailbox: c\*\*\*@example\.com\.~', vault_points( 'mailbox' )['vault-mailbox']['detail'] ) );
	mailbox_log( $full, array( 1, 'sent', 't***@example.net', '', $test ) );
	same( 'a test goes to another mailbox', MAILBOX_NOW, mailbox_point() );
	mailbox_log( $full, array( 1, 'sent', 's***@example.org', 'def' ) );
	same( 'so does the email of another form', MAILBOX_NOW, mailbox_point() );
	mailbox_log( $full, array( 1, 'sent', 'c***@example.com', 'def' ) );
	same( 'an email went to the same mailbox since', '', mailbox_point() );
	mailbox_log( array( 3, 'failed (mailbox full)', 'a***@example.org', 'abc' ) );
	same( 'the mailbox of the visitor is full, who wanted a copy', '', mailbox_point() );
	// The version before had no word for it. The record of the mail plugin has it.
	mailbox_log( array( 3, 'failed (address refused)', 'c***@example.com', 'abc' ) );
	same( 'the older log alone does not say it', '', mailbox_point() );
	mailbox_record( MAILBOX_FULL, 3 );
	same( 'both together, and it is one email', array( MAILBOX_NOW, 1 ), array( mailbox_point(), preg_match( '~It refused an email on ~', vault_points( 'mailbox' )['vault-mailbox']['detail'] ) ) );
	mailbox_log( array( 3, 'failed (address refused)', 'c***@example.com', 'abc' ), array( 1, 'sent', 's***@example.org', 'def' ) );
	same( 'the log knows which mailbox it was', MAILBOX_NOW, mailbox_point() );
} );

group( 'mailbox: the service that sends is at its limit', static function () {
	$limit = 'SMTP Error: The following recipients failed: client@example.com: Your monthly email quota has been reached';
	$point = static function () {
		$all = vault_points( 'mailbox' );
		$p   = isset( $all['vault-limit'] ) ? $all['vault-limit'] : null;
		return array( $p ? ( GuardNgin_Runner::urgent( $p ) ? 'now ' : 'to do ' ) . $p['title'] : '', isset( $all['vault-mailbox'] ) );
	};
	$now   = 'now New enquiries do not reach you, because the service that sends the emails has reached its limit';
	mailbox_site();
	mailbox_record( $limit, array( 5, 3 ) );
	same( 'limit: urgent, and nothing about a mailbox', array( $now, false ), $point() );
	$p = vault_points( 'mailbox' )['vault-limit'];
	same( 'limit: how often, no button, a person can answer', array( 1, '', 'you', 0 ), array( preg_match( '~It refused 2 emails since ~', $p['detail'] ), isset( $p['fix'] ) ? $p['fix'] : '', GuardNgin_Tools::who( $p ), preg_match( '~[Dd]elete~', $p['detail'] ) ) );
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 2, 'first' => time() - 5 * DAY_IN_SECONDS, 'last' => time() - 3 * DAY_IN_SECONDS );
	$d = vault_points( 'unsent' )['vault-unsent']['detail'];
	same( 'limit: the point about the enquiries says why', 1, preg_match( '~says why: the service that sends the emails has reached its limit \(2 times, the last time on [^)]+\)\. See the point about the limit\. Send a test email too~', $d ) );
	mailbox_log( array( 1, 'sent', 't***@example.net', '', '[IHTEST www.example.com] x' ) );
	same( 'limit: a test went out, so the service sends again', array( '', false ), $point() );
	same( 'limit: and the enquiries are old ones now', 1, preg_match( '~The email works again since ~', vault_points( 'unsent' )['vault-unsent']['title'] ) );
	mailbox_site();
	mailbox_record( $limit, 45 );
	same( 'limit: nobody wrote for a long time', 'to do The service that sends the emails was at its limit when the last enquiry came', $point()[0] );
	mailbox_site();
	mailbox_log( array( 3, 'failed (sending limit)', 'v***@example.org', 'abc' ) );
	same( 'limit: the copy for the visitor says it too', $now, $point()[0] );
	mailbox_site();
	mailbox_record( $limit, 2, 'core' );
	same( 'limit: an email of WordPress itself is no enquiry', '', $point()[0] );
	mailbox_site();
	mailbox_log( array( 4, 'failed (mailbox full)', 'c***@example.com', 'abc' ), array( 3, 'failed (sending limit)', 'v***@example.org', 'def' ) );
	same( 'limit: both are true, both are said', array( $now, true ), $point() );
} );

group( 'mailbox: a person made space', static function () {
	mailbox_site();
	mailbox_record( MAILBOX_FULL, 3 );
	$F = 'GuardNgin_Fixes';
	$r = $F::apply( 'mailbox-space' );
	same( 'noted', array( true, '' ), array( $r['ok'], mailbox_point() ) );
	same( 'a second time there is nothing to note', false, $F::apply( 'mailbox-space' )['ok'] );
	$log = array_values( wp_list_filter( $F::log(), array( 'ok' => true ) ) );
	$F::undo( $log[0]['key'] );
	same( 'undo', MAILBOX_NOW, mailbox_point() );
	GuardNgin_Vault::keep( array( 'space' => time() - DAY_IN_SECONDS ) );
	same( 'noted after the newest email', '', mailbox_point() );
	mailbox_record( MAILBOX_FULL, 0.1 );
	same( 'and the next enquiry was refused again', MAILBOX_NOW, mailbox_point() );
} );

// The line of PHPMailer, as far as the clock needs it: each answer takes some seconds, and it waits as long as its limits allow.
if ( ! class_exists( 'PHPMailer\PHPMailer\SMTP', false ) ) {
	// phpcs:ignore Squiz.PHP.Eval -- a class in a namespace of its own, only for the test.
	eval( 'namespace PHPMailer\PHPMailer; class SMTP { public $Timeout = 300; public $Timelimit = 300; private $open; private $on = false;
		function connected() { return $this->on; }
		function connect( $host, $port = null, $timeout = 30, $options = array() ) { $this->open = $timeout; return $this->on = \Mailbox_Server::wait( "open", $timeout ) && "" !== $this->get_lines(); }
		function startTLS() { return "" !== $this->get_lines() && \Mailbox_Server::wait( "tls", $this->open ); }
		protected function get_lines() { return \Mailbox_Server::wait( "answer", $this->Timelimit ) ? "250 ok" : ""; }
		function client_send( $text, $name = "" ) { \Mailbox_Server::$asked[] = trim( $text ); return 1; }
		function quit( $close = true ) { $this->client_send( "QUIT" ); $this->get_lines(); $this->close(); }
		function close() { $this->on = false; }
		function hello() { return "" !== $this->get_lines(); }
		function mail( $from ) { \Mailbox_Server::$asked[] = "from"; return "" !== $this->get_lines(); }
		function recipient( $to ) { \Mailbox_Server::$asked[] = $to; return "" !== $this->get_lines() && empty( \Mailbox_Server::$says[ $to ] ); }
		function getError() { $e = \Mailbox_Server::$says[ end( \Mailbox_Server::$asked ) ] ?? array( "", "", "" ); return array( "error" => "RCPT TO command failed", "smtp_code" => $e[0], "smtp_code_ex" => $e[1], "detail" => $e[2] ); }
		function __call( $name, $args ) { throw new \LogicException( "Nobody may call $name()" ); }
	}' );
}

/** A mail server. It says this to "to whom" for each address, and it writes down what it was asked. lane mailbox-again. */
class Mailbox_Server {
	public $Mailer = 'mail';
	public $Host   = 'localhost';
	public $From   = '';
	public $Sender = '';
	public $SMTPDebug = 3;
	private $line;
	public static $says  = array();
	public static $asked = array();
	public static $up    = true;
	public static $how   = array( 'Mailer' => 'smtp', 'Host' => 'mail.example.com' );
	/** Seconds that a step takes, and the time now. */
	public static $slow = array();
	public static $now  = 0;
	public static function wait( $step, $most ) {
		$needs      = isset( self::$slow[ $step ] ) ? self::$slow[ $step ] : 0;
		self::$now += min( $needs, $most );
		return $needs <= $most;
	}
	public function setSMTPInstance( $line ) {
		$this->line = $line;
	}
	public function isMail() {
		$this->Mailer = 'mail';
	}
	public function setFrom( $from ) {
		$this->From = $from;
	}
	public function smtpConnect() {
		self::$asked[] = 0 === $this->SMTPDebug ? 'login' : 'It prints what it does';
		return self::$up && $this->line->connect( 'x' ) && $this->line->hello() && $this->line->startTLS() && $this->line->hello() && $this->line->hello();
	}
	public function getSMTPInstance() {
		return $this->line;
	}
	public function __call( $name, $args ) {
		throw new LogicException( "Nobody may call $name()" ); // data(), send()
	}
}

if ( ! function_exists( 'do_action_ref_array' ) ) {
	function do_action_ref_array( $name, $args ) {
		do_action( $name, ...$args );
	}
}

/** One more day, and the mail server says this for the mailbox of the forms. What is the point, and what was asked? */
function mailbox_night( $says, $days = 1 ) {
	$GLOBALS['hooks']['phpmailer_init'] = array();
	add_action( 'phpmailer_init', static function ( $m ) {
		foreach ( Mailbox_Server::$how as $k => $v ) {
			$m->$k = $v;
		}
	} );
	GuardNgin_Mail_Ask::$mailer = static function () {
		return new Mailbox_Server();
	};
	$a = GuardNgin_Mail_Ask::last();
	$days && $a['time'] && GuardNgin_Vault::keep( array( 'asked' => array( 'time' => $a['time'] - $days * DAY_IN_SECONDS ) + $a ) );
	Mailbox_Server::$says  = $says ? array( 'client@example.com' => $says ) : array();
	Mailbox_Server::$asked = array();
	return array( mailbox_point(), implode( ' ', Mailbox_Server::$asked ) );
}

group( 'mailbox: GuardNgin asks the mail server, without an email', static function () {
	$is    = array( '452', '4.2.2', 'Mailbox is full' );
	$asked = 'login from client@example.com QUIT';
	$dns   = GuardNgin_Sight::$dns;
	$mx    = static function ( $mail, $web = '203.0.113.5' ) {
		GuardNgin_Sight::$dns = static function ( $name, $type ) use ( $mail, $web ) {
			if ( DNS_MX === $type ) {
				return array( array( 'target' => 'mx.example.com' ) );
			}
			return array( array( 'ip' => 'mx.example.com' === $name ? $mail : $web ) );
		};
	};
	$say = static function () {
		return vault_points( 'mailbox' )['vault-mailbox']['detail'];
	};
	$mx( '203.0.113.9' ); // The mailbox is at another server than the one that sends.

	// It said "full" to GuardNgin, and later it does not.
	mailbox_site();
	mailbox_record( '452 4.2.2 Mailbox is full', 3 );
	same( 'ask: still full', array( MAILBOX_NOW, $asked ), mailbox_night( $is ) );
	same( 'ask: the point says so', 1, preg_match( '~on [^.]+\. GuardNgin asked the mail server on \d+ \w+ \d{4}, without sending an email: the mailbox is still full\. It asks again every day~', $say() ) );
	same( 'ask: not again in the next hour', array( MAILBOX_NOW, '' ), mailbox_night( $is, 0 ) );
	Mailbox_Server::$up = false;
	same( 'ask: the server does not answer', array( MAILBOX_NOW, 'login' ), mailbox_night( null ) );
	Mailbox_Server::$up = true;
	same( 'ask: another refusal says nothing', array( MAILBOX_NOW, $asked ), mailbox_night( array( '451', '4.7.1', 'Greylisted, try again later' ) ) );
	same( 'ask: what it said before is still known', 'full', GuardNgin_Mail_Ask::last()['said'] );
	same( 'ask: there is space again, and the point goes', array( '', $asked ), mailbox_night( null ) );
	same( 'ask: noted as with the button', array( true, GuardNgin_Mail_Ask::NOTHING ), array( abs( GuardNgin_Vault::state( 'space' ) - time() ) < 5, GuardNgin_Mail_Ask::last() ) );
	$told = static function () {
		return array_map( static function ( $e ) {
			return array( $e['title'], $e['data']['by'] );
		}, array_values( wp_list_filter( GuardNgin_Events::all( 0, 0 ), array( 'type' => 'solved', 'id' => 'vault-mailbox' ) ) ) );
	};
	same( 'ask: one line in History', array( array( 'There is space in the mailbox again', 'other' ) ), $told() );
	same( 'ask: no point, no question', array( '', '' ), mailbox_night( null ) );
	same( 'ask: and no second line', 1, count( $told() ) );
	GuardNgin_Vault::keep( array( 'space' => time() - DAY_IN_SECONDS ) );
	mailbox_record( '452 4.2.2 Mailbox is full', 0.1 );
	same( 'ask: the next enquiry was refused, so it is back', MAILBOX_NOW, mailbox_night( $is )[0] );
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 3, 'first' => time() - 5 * DAY_IN_SECONDS, 'last' => time() - 3 * DAY_IN_SECONDS );
	mailbox_night( null );
	same( 'ask: the enquiries that did not arrive stay', true, isset( vault_points( 'unsent' )['vault-unsent'] ) );

	// The round, and the look between two rounds, know that it was said already.
	$round = static function ( $how, $itself ) use ( $told, $is ) {
		mailbox_site();
		mailbox_record( '452 4.2.2 Mailbox is full', 3 );
		update_option( GuardNgin_Events::OPTION, array() );
		update_option( GuardNgin_Runner::HISTORY, array() );
		// As the round does it: one step of the check, and its result is kept.
		$keep = static function () {
			for ( $n = 0; $n < 5 && ! GuardNgin_Runner::slice( 'vault:mailbox' ); $n++ );
		};
		update_option( GuardNgin_Runner::RESULTS, array() );
		mailbox_night( $is );
		$keep();
		GuardNgin_Runner::finish( 'daily' );
		$look = static function () use ( $itself, $keep ) {
			if ( $itself ) {
				$a = GuardNgin_Mail_Ask::last();
				GuardNgin_Vault::keep( array( 'asked' => array( 'time' => $a['time'] - DAY_IN_SECONDS ) + $a ) );
				Mailbox_Server::$says = array();
			} else {
				GuardNgin_Vault::keep( array( 'space' => time() ) );
			}
			$keep();
		};
		if ( 'between' === $how ) {
			GuardNgin_Runner::between( $look );
		} else {
			$look();
		}
		GuardNgin_Runner::finish( 'daily' );
		GuardNgin_Runner::finish( 'daily' ); // The night after it.
		return array_column( $told(), 0 );
	};
	foreach ( array( 'between', 'night' ) as $how ) {
		same( "history: $how, one line", array( 'There is space in the mailbox again' ), $round( $how, true ) );
		same( "history: $how, GuardNgin did not ask", array( substr( MAILBOX_NOW, 4 ) ), $round( $how, false ) );
	}

	// "Yes" alone is no proof.
	mailbox_site();
	mailbox_record( MAILBOX_FULL, 3 );
	same( 'yes: from a server that has never said "full"', array( MAILBOX_NOW, $asked ), mailbox_night( null ) );
	same( 'yes: and the point says what is known', 1, preg_match( '~it takes emails for this mailbox now\. This server did not say "full" to GuardNgin before, so that is no proof yet\. Please look into the mailbox\. Is it still full\? Delete~', $say() ) );
	same( 'yes: also not on the next day', MAILBOX_NOW, mailbox_night( null )[0] );
	mailbox_night( $is );
	Mailbox_Server::$how['Host'] = 'smtp.example.net';
	same( 'yes: "full" came from another server', MAILBOX_NOW, mailbox_night( null )[0] );
	Mailbox_Server::$how['Host'] = 'mail.example.com';
	$mx( '203.0.113.5' );
	same( 'yes: the server has the mailbox, and the record says that the receiver was refused', '', mailbox_night( null )[0] );
	mailbox_site();
	mailbox_record( 'SMTP Error: data not accepted. 552 5.2.2 Mailbox is full', 3 );
	same( 'yes: refused only with the text, so this question does not show it', MAILBOX_NOW, mailbox_night( null )[0] );
	mailbox_site();
	mailbox_record( MAILBOX_FULL, 3 );
	GuardNgin_Sight::$dns = static function () {
		return false;
	};
	same( 'yes: DNS does not answer', MAILBOX_NOW, mailbox_night( null )[0] );

	// The email log of GuardNgin knows the server.
	mailbox_site();
	$GLOBALS['phpmailer'] = (object) array( 'Mailer' => 'smtp', 'Host' => 'mail.example.com' );
	GuardNgin_Maillog::failed( new WP_Error( 'wp_mail_failed', MAILBOX_FULL, array( 'to' => 'client@example.com' ) ) );
	$at = GuardNgin_Mail_Ask::server( $GLOBALS['phpmailer'] );
	same( 'log: the server, as a short sum', array( 12, $at ), array( strlen( $at ), GuardNgin_Maillog::all()[0]['at'] ) );
	GuardNgin_Maillog::failed( new WP_Error( 'wp_mail_failed', 'SMTP Error: data not accepted. 552 5.2.2 Mailbox is full', array( 'to' => 'client@example.com' ) ) );
	same( 'log: not when only the text was refused', false, isset( GuardNgin_Maillog::all()[1]['at'] ) );
	$GLOBALS['phpmailer']->Mailer = 'mail';
	GuardNgin_Maillog::failed( new WP_Error( 'wp_mail_failed', MAILBOX_FULL, array( 'to' => 'client@example.com' ) ) );
	same( 'log: not without a mail server', false, isset( GuardNgin_Maillog::all()[2]['at'] ) );
	unset( $GLOBALS['phpmailer'] );
	$line = array( 'form' => 'abc', 'at' => $at, 'time' => time() - HOUR_IN_SECONDS, 'result' => 'failed (mailbox full)', 'to' => 'c***@example.com', 'subject' => '' );
	update_option( GuardNgin_Maillog::OPTION, array( $line ) );
	same( 'log: the same server takes it an hour later', array( '', $asked ), mailbox_night( null ) );

	// The log does not name everybody, so nobody is asked.
	$log  = static function ( $to ) use ( $line ) {
		mailbox_site();
		update_option( GuardNgin_Maillog::OPTION, array( array( 'to' => $to ) + $line ) );
	};
	$form = static function ( $to ) {
		$GLOBALS['wpdb']->run( "UPDATE wp_posts SET post_content = '[et_pb_contact_form email=\"$to\" title=\"x\"]' WHERE ID = 7" );
	};
	$sent = static function ( $to, $error ) {
		mailbox_site();
		update_option( GuardNgin_Maillog::OPTION, array() );
		$GLOBALS['phpmailer'] = (object) array( 'Mailer' => 'smtp', 'Host' => 'mail.example.com' );
		GuardNgin_Maillog::failed( new WP_Error( 'wp_mail_failed', 'SMTP Error: The following recipients failed: ' . $error, array( 'to' => $to ) ) );
		unset( $GLOBALS['phpmailer'] );
		$one = GuardNgin_Maillog::all()[0];
		update_option( GuardNgin_Maillog::OPTION, array( array( 'form' => 'abc', 'time' => time() - HOUR_IN_SECONDS ) + $one ) );
		return $one;
	};
	$four = array( 'client@example.com', 'sales@example.com', 'info@example.com', 'boss@example.com' );
	$no   = ': 452 4.2.2 Mailbox is full';
	$one  = $sent( $four, 'boss@example.com' . $no );
	$form( implode( ', ', $four ) );
	same( 'who: 4 receivers, and the 4th is full', array( 'c***@example.com, s***@example.com, i***@example.com', array( MAILBOX_NOW, '' ) ), array( $one['to'], mailbox_night( null ) ) );
	$log( 'c***@example.com, s***@example.com, i***@example.com' );
	$form( implode( ', ', array_slice( $four, 0, 3 ) ) );
	same( 'who: exactly 3 names, there can be more', array( MAILBOX_NOW, '' ), mailbox_night( null ) );
	$log( 'c***@example.com, b***@example.com' );
	$form( 'client@example.com' );
	same( 'who: no form names one of them', array( MAILBOX_NOW, '' ), mailbox_night( null ) );
	$log( 'c***@example.com, c***@example.com' );
	$form( 'client@example.com' );
	same( 'who: two receivers with the same letter, and the forms have one', array( MAILBOX_NOW, '' ), mailbox_night( null ) );
	$log( 'c***@example.com' );
	$form( 'client@example.com, care@example.com, sales@example.com' );
	same( 'who: two addresses fit the same name, so both are asked', array( '', 'login from care@example.com client@example.com QUIT' ), mailbox_night( null ) );
	$log( 'c***@example.com, s***@example.com' );
	$form( 'client@example.com, sales@example.com' );
	same( 'who: two names, and both are known', array( '', 'login from client@example.com sales@example.com QUIT' ), mailbox_night( null ) );
	same( 'who: a copy (Bcc) was refused, which the log does not name', array( 'other', array( MAILBOX_NOW, '' ) ), array( $sent( 'client@example.com', 'boss@example.com' . $no )['at'], mailbox_night( null ) ) );
	same( 'who: two were refused, both are receivers', $at, $sent( array( 'Client <client@example.com>', 'sales@example.com' ), "client@example.com{$no}sales@example.com$no" )['at'] );
	same( 'who: the error names nobody', 'other', $sent( 'client@example.com', 'Mailbox is full' )['at'] );
	same( 'who: nothing of an address is kept', 0, preg_match( '~client|boss~', wp_json_encode( array( GuardNgin_Maillog::all(), GuardNgin_Mail_Ask::last() ) ) ) );

	// One clock for everything.
	$slow = static function ( $slow ) use ( $log ) {
		$log( 'c***@example.com' );
		Mailbox_Server::$slow     = $slow;
		Mailbox_Server::$now      = 1000;
		GuardNgin_Rules::$clock   = array( static function () {
			return Mailbox_Server::$now;
		}, static function () {} );
		$is                       = mailbox_night( null );
		Mailbox_Server::$slow     = array();
		GuardNgin_Rules::$clock   = null;
		return array( $is[0], Mailbox_Server::$now - 1000 );
	};
	same( 'slow: a second for each answer', array( '', 7 ), $slow( array( 'answer' => 1 ) ) );
	foreach ( array( 'nobody takes the call' => array( 'open' => 99 ), 'no answer' => array( 'answer' => 99 ), '7 seconds for each answer' => array( 'answer' => 7 ), 'no TLS' => array( 'answer' => 1, 'tls' => 99 ), 'every step is slow' => array( 'open' => 3, 'answer' => 3, 'tls' => 3 ), '2 seconds for each' => array( 'open' => 2, 'answer' => 2, 'tls' => 2 ) ) as $what => $steps ) {
		$is = $slow( $steps );
		same( "slow: $what", array( MAILBOX_NOW, true ), array( $is[0], $is[1] <= GuardNgin_Mail_Ask::ALL + 1 ) );
	}
	// The questions about the domain.
	mailbox_site();
	mailbox_record( MAILBOX_FULL, 3 );
	$n                      = 0;
	Mailbox_Server::$now    = 1000;
	GuardNgin_Rules::$clock = array( static function () {
		return Mailbox_Server::$now;
	}, static function () {} );
	GuardNgin_Sight::$dns   = static function ( $name, $type ) use ( &$n ) {
		++$n;
		Mailbox_Server::$now += 2;
		return array( DNS_MX === $type ? array( 'target' => 'mx.example.com' ) : array( 'ip' => '203.0.113.5' ) );
	};
	same( 'slow: DNS, and no third question', array( MAILBOX_NOW, 2 ), array( mailbox_night( null )[0], $n ) );
	GuardNgin_Rules::$clock = null;

	// Nobody can be asked.
	mailbox_site();
	mailbox_record( MAILBOX_FULL, 3 );
	$mx( '203.0.113.5' );
	foreach ( array( 'mail', 'sendgrid' ) as $kind ) {
		Mailbox_Server::$how['Mailer'] = $kind;
		same( "nobody: the emails go out with $kind", array( MAILBOX_NOW, '' ), mailbox_night( null ) );
	}
	Mailbox_Server::$how['Mailer'] = 'smtp';
	$GLOBALS['wpdb']->run( "UPDATE wp_posts SET post_content = '[et_pb_contact_form title=\"x\"]' WHERE ID = 7" );
	$GLOBALS['options']['admin_email'] = '';
	same( 'nobody: no form names an address', '', mailbox_night( null )[1] );
	// Two mailboxes, and nobody knows which one it was.
	mailbox_site();
	mailbox_record( MAILBOX_FULL, 3 );
	$GLOBALS['wpdb']->run( "UPDATE wp_posts SET post_content = '[et_pb_contact_form email=\"client@example.com, sales@example.com\" title=\"x\"]' WHERE ID = 7" );
	same( 'two: both are asked', array( '', 'login from client@example.com sales@example.com QUIT' ), mailbox_night( null ) );

	GuardNgin_Sight::$dns       = $dns;
	GuardNgin_Mail_Ask::$mailer = null;
} );

group( 'mailbox: the points about the enquiries say why', static function () {
	$say = static function ( $text, $days = array( 30, 20, 3 ) ) {
		mailbox_site();
		$text && mailbox_record( $text, $days );
		$GLOBALS['fv']['status']['unsent'] = array( 'open' => 35, 'first' => time() - 30 * DAY_IN_SECONDS, 'last' => time() - 3 * DAY_IN_SECONDS );
		return vault_points( 'unsent' )['vault-unsent']['detail'];
	};
	$day = wp_date( 'j M Y', time() - 3 * DAY_IN_SECONDS );
	$d   = $say( MAILBOX_FULL );
	same( 'full: the reason, how often, and no advice to send a test', array( 1, 0 ), array( preg_match( "~The record of the emails says why: the mailbox is full \(3 times, the last time on $day\)\. See the point about the full mailbox\.~", $d ), preg_match( '~Send a test email~', $d ) ) );
	same( 'an unknown address', 1, preg_match( '~says why: the mail server does not take emails for this address \(3 times~', $say( '550 5.1.1 User unknown' ) ) );
	same( 'spam', 1, preg_match( '~says why: the mail server took the email for spam ~', $say( '550 High probability of spam' ) ) );
	same( 'the login', 1, preg_match( '~says why: the mailbox that sends the emails refused the login .*Send a test email too~', $say( 'SMTP Error: Could not authenticate.' ) ) );
	same( 'the record has no reason', 1, preg_match( '~Send a test email too, see below: does the email work now\?$~', $say( 'Something' ) ) );
	same( 'there is no record', 1, preg_match( '~Send a test email too, see below: does the email work now\?$~', $say( '' ) ) );
	$say( MAILBOX_FULL );
	mailbox_log( array( 1, 'sent', 't***@example.net', '', '[IHTEST www.example.com] x' ) );
	same( 'a test went out: the enquiries still reach nobody', 'Enquiries that were saved, but nobody got the email: 35', vault_points( 'unsent' )['vault-unsent']['title'] );
} );

group( 'mailbox: what is not read', static function () {
	mailbox_site();
	mailbox_record( MAILBOX_FULL, 3 );
	$GLOBALS['wpdb']->asked = array();
	mailbox_point();
	same( 'never the text of an enquiry', array(), array_values( preg_grep( '~dfv_submissions.*SELECT.*fields|SELECT.*fields.*FROM wp_dfv~i', $GLOBALS['wpdb']->asked ) ) );
	same( 'a record with a limit', 1, count( preg_grep( '~debug_events WHERE event_type = 0 ORDER BY id DESC LIMIT 500$~', $GLOBALS['wpdb']->asked ) ) );
	// A version of the mail plugin that keeps no words.
	$GLOBALS['wpdb']->run( 'DROP TABLE wp_easywpsmtp_debug_events' );
	$GLOBALS['wpdb']->run( 'CREATE TABLE wp_easywpsmtp_debug_events ( id INTEGER PRIMARY KEY, event_type INTEGER, created_at TEXT )' );
	$GLOBALS['wpdb']->run( 'INSERT INTO wp_easywpsmtp_debug_events ( event_type, created_at ) VALUES ( 0, ? )', array( gmdate( 'Y-m-d H:i:s' ) ) );
	same( 'no column with words: nobody knows', '', mailbox_point() );
} );

$GLOBALS['server'] = null;
unset( $GLOBALS['zone'], $GLOBALS['template'] );
$GLOBALS['cron'] = array();
list( $GLOBALS['wpdb'], WPCF7_ContactForm::$all ) = $mailbox_keep;
