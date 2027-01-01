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
