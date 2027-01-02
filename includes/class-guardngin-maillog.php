<?php
/**
 * Email log: time, result and masked receiver of the last 200 emails.
 *
 * The subject is kept only for the form tests and the emails of GuardNgin itself. Other subjects can hold personal data.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Maillog
 */
class GuardNgin_Maillog {

	const OPTION = 'guardngin_mail_log';
	const MAX    = 200;
	const DAYS   = 90; // lane activity

	/**
	 * True while GuardNgin sends its own email.
	 *
	 * @var bool
	 */
	public static $own = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'ok' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'failed' ) );
	}

	/**
	 * A sent email.
	 *
	 * @param array $mail Mail data.
	 */
	public static function ok( $mail ) {
		self::add( 'sent', $mail );
	}

	/**
	 * An email that could not be sent.
	 *
	 * @param WP_Error $error The error, with the mail data in it.
	 */
	public static function failed( $error ) {
		if ( is_wp_error( $error ) ) {
			self::add( 'failed', $error->get_error_data(), $error->get_error_message() );
		}
	}

	/**
	 * Add one line and keep the newest 200. Whatever happens here, the email and the form of a visitor go on.
	 *
	 * @param string $result sent, failed or held.
	 * @param mixed  $mail   Mail data.
	 * @param string $error  Error text. Only its kind is kept.
	 */
	public static function add( $result, $mail, $error = '' ) {
		if ( GuardNgin_Quiet::over() ) {
			return;
		}
		GuardNgin_Quiet::run(
			static function () use ( $result, $mail, $error ) {
				self::write( $result, $mail, $error );
			}
		);
	}

	/**
	 * See add().
	 *
	 * @param string $result sent, failed or held.
	 * @param mixed  $mail   Mail data.
	 * @param string $error  Error text.
	 */
	private static function write( $result, $mail, $error ) {
		$mail  = is_array( $mail ) ? $mail : array();
		$to    = isset( $mail['to'] ) ? $mail['to'] : array();
		$to    = is_array( $to ) ? $to : explode( ',', (string) $to );
		$log   = self::all();
		$form  = self::form();
		$names = array_slice( array_filter( array_map( array( __CLASS__, 'mask' ), $to ) ), 0, 3 ); // Also in GuardNgin_Mail_Ask::NAMES.
		$more  = array();
		if ( 'failed' === $result ) {
			$by   = self::caller();
			$more = ( $names ? array() : self::nobody( $to, $form, $by ) ) + array( 'visitor' => $form || self::visitor( $by ) ? 1 : 0 );
			// lane mailbox-again: which server said "full", see GuardNgin_Mail_Ask.
			$at   = 'mailbox full' === self::why( $error ) && isset( $GLOBALS['phpmailer'] ) && GuardNgin_Quiet::load( 'mail-ask' ) ? GuardNgin_Mail_Ask::at( $GLOBALS['phpmailer'], $error, $to ) : '';
			$more = $more + ( $at ? array( 'at' => $at ) : array() );
		}
		$log[] = ( $form ? array( 'form' => $form ) : array() ) + $more + array(
			'time'    => time(),
			'result'  => $result . ( $error ? self::kind( $error ) : '' ),
			'to'      => implode( ', ', $names ),
			'subject' => ( self::$own || GuardNgin_Formtest::is_test() ) && isset( $mail['subject'] ) ? substr( sanitize_text_field( $mail['subject'] ), 0, 160 ) : '',
		);
		update_option( self::OPTION, array_slice( $log, -self::MAX ), false );
	}

	/**
	 * An email failed, and no address can be read in it. Often a plugin has a field for an address, and nobody typed one in: then
	 * the email goes to nobody, every time, and nobody misses it.
	 *
	 * @param array  $to   Receivers as the plugin gave them.
	 * @param string $form See form().
	 * @param string $by   See caller().
	 * @return array to = in words. by = folder of the plugin that wanted to send it. nobody = there is no address, and it is not the
	 *               email of a visitor: an enquiry that reaches nobody gets lost.
	 */
	private static function nobody( $to, $form, $by ) {
		$text   = array_filter( $to, 'is_string' );
		$mailer = isset( $GLOBALS['phpmailer'] ) && is_object( $GLOBALS['phpmailer'] ) ? $GLOBALS['phpmailer'] : null;
		$copies = $mailer && is_callable( array( $mailer, 'getAllRecipientAddresses' ) ) && $mailer->getAllRecipientAddresses();
		$more   = $by ? array( 'by' => $by ) : array();
		if ( trim( implode( '', $text ) ) ) {
			return $more + array( 'to' => 'a wrong address' );
		}
		if ( $copies || count( $text ) < count( $to ) ) {
			return $more + array( 'to' => 'an unknown address' );
		}
		return $more + array( 'to' => 'nobody' ) + ( $form || self::is_visitor() || self::sells( $by ) ? array() : array( 'nobody' => 1 ) );
	}

	/**
	 * Does somebody who is not logged in open this page?
	 *
	 * @return bool
	 */
	private static function is_visitor() {
		return ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() );
	}

	/**
	 * Can this email be the question or the order of a visitor? WordPress itself only sends passwords and news about comments.
	 *
	 * @param string $by See caller().
	 * @return bool
	 */
	private static function visitor( $by ) {
		return ! self::$own && ! GuardNgin_Formtest::is_test() && '' !== $by && ( self::is_visitor() || self::sells( $by ) );
	}

	/**
	 * Is this a plugin for forms, bookings or a shop? Some of them send the email of a form later, by the timer.
	 *
	 * @param string $folder Folder of a plugin.
	 * @return bool
	 */
	public static function sells( $folder ) {
		return (bool) preg_match( '~form|contact|enquir|inquir|lead|quote|book|shop|commerce|order~i', $folder );
	}

	/**
	 * Which plugin called wp_mail()?
	 *
	 * @return string Its folder. Empty = none, or nobody knows.
	 */
	private static function caller() {
		$files = array();
		foreach ( (array) GuardNgin_Sight::ask( 'debug_backtrace', DEBUG_BACKTRACE_IGNORE_ARGS ) as $call ) {
			if ( isset( $call['function'] ) && 'wp_mail' === $call['function'] && ! isset( $call['class'] ) ) {
				$files = array(); // The files before this one only send it.
			}
			$files[] = isset( $call['file'] ) ? wp_normalize_path( $call['file'] ) : '';
		}
		$roots = array_filter( array( WP_PLUGIN_DIR, GuardNgin_Sight::ask( 'realpath', WP_PLUGIN_DIR ) ) );
		foreach ( $files as $file ) {
			foreach ( $roots as $root ) {
				$root = wp_normalize_path( $root ) . '/';
				$name = 0 === strpos( $file, $root ) ? explode( '/', substr( $file, strlen( $root ) ) )[0] : '';
				if ( '' !== $name && basename( dirname( __DIR__ ) ) !== $name ) {
					return $name;
				}
			}
		}
		return '';
	}

	/**
	 * Does a visitor send a form in this request? Only Contact Form 7 and Divi say so. For the question how many enquiries
	 * did not arrive.
	 *
	 * @return string The same letters for all emails of this request, they say nothing. Empty = no form, or our own test.
	 */
	private static function form() {
		static $mark = '';
		$divi        = preg_grep( '~^et_pb_contactform_submit~', array_map( 'strval', array_keys( $_POST ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only the names of the fields.
		if ( ( ! $divi && ! ( class_exists( 'WPCF7_Submission', false ) && WPCF7_Submission::get_instance() ) ) || GuardNgin_Formtest::is_test() ) {
			return '';
		}
		$mark = $mark ? $mark : wp_generate_password( 6, false );
		return $mark;
	}

	/**
	 * First letter and domain of an address.
	 *
	 * @param mixed $address Address, also as "Name <address>".
	 * @return string
	 */
	public static function mask( $address ) {
		return is_string( $address ) && preg_match( '~([^\s<>@,"]+)@([a-z0-9.-]+)~i', $address, $m ) ? $m[1][0] . '***@' . strtolower( $m[2] ) : '';
	}

	/**
	 * Kind of error, in fixed words: the text itself can hold addresses.
	 *
	 * "login refused" is an urgent point, so only the words of a server that really refused the login count. An address
	 * such as weblogin@example.com says nothing.
	 *
	 * @param string $error Text.
	 * @return string
	 */
	private static function kind( $error ) {
		$why = self::why( $error );
		return $why ? " ($why)" : '';
	}

	/**
	 * lane 155. The same without brackets, also for the words that a mail plugin has written down.
	 *
	 * A full mailbox comes first: the text around it says "recipient" too, and then it looks like a wrong address.
	 *
	 * @param string $error Text.
	 * @return string Empty = nobody knows.
	 */
	public static function why( $error ) {
		$kinds = array(
			array( 'unauthenticated|\bdmarc\b|\bspf\b|\bdkim\b', 'sender not trusted' ),
			array( 'could not authenticate|(?:^|[\s:(])53[458][ -]', 'login refused' ),
			array( '\bspam\b|\bblocked using\b|\b(?:black|block) ?list|\b(?:dns|r)bl\b|\b(?:message|email|mail|content) (?:was |is |has been )?blocked|\breputation\b', 'refused as spam' ),
			array( 'recipient|no such user|user unknown|unknown user|mailbox (?:unavailable|not found)', 'address refused' ),
			array( 'authentication (?:failed|failure|unsuccessful|rejected|required|error|credentials)|(?:incorrect|invalid|bad) (?:authentication|login|credentials|password|user ?name)|(?:login|password) (?:is |was )?(?:failed|denied|refused|rejected|incorrect|invalid|wrong|not accepted)|invalid_grant', 'login refused' ),
			array( 'connect|timed? ?out', 'no connection' ),
			array( 'address', 'address refused' ),
			array( 'instantiate', 'PHP mail does not work' ),
		);
		$error = (string) preg_replace( '~[^\s<>@,;"\']+@[a-z0-9.-]+~i', ' ', substr( (string) $error, 0, 4000 ) );
		if ( self::full( $error ) ) {
			return 'mailbox full';
		}
		if ( self::limit( $error ) ) {
			return 'sending limit';
		}
		foreach ( $kinds as $one ) {
			if ( preg_match( '~' . $one[0] . '~i', $error ) ) {
				return $one[1];
			}
		}
		return '';
	}

	/** lane 155. Words about the limit of the one who sends: so many emails in an hour or a month, or what a plan allows. */
	const SENDS = '\b(?:submission|sending|outgoing|relay(?:ing)?|daily|hourly|weekly|monthly|\d+[ -]hour|plan|rate) ?(?:\w+ ){0,3}(?:quota|limits?)\b|\brate ?limit|\bquota metric|googleapis|\bper (?:second|minute|hour|day|month)\b|\bmax (?:defers|emails)|\bsender(?:\W?s)? (?:\w+ ){0,4}(?:quota|limit|full|storage)|\byour (?:\w+ ){0,2}(?:plan|account)\b';

	/** lane 155. An email that is too large, and a mail server that has no space itself. */
	const ITSELF = '\b(?:message|mail|email) (?:size|too (?:big|large))|\b[45]\.3\.\d|\bsystem storage';

	/**
	 * lane 155. Does a mail server say that the mailbox of the receiver is full?
	 *
	 * Only with a sign of the receiver: the code 4.2.2 or 5.2.2, or words that name the mailbox or the person in it. "Quota exceeded" alone
	 * is not enough. The service that sends the emails says that too, and then nobody should delete emails in a mailbox.
	 *
	 * @param string $error Text, without addresses.
	 * @return bool
	 */
	private static function full( $error ) {
		$box  = '(?:mail ?box(?:es)?|in-?box|mail ?dir|mail ?drop)';
		$who  = '(?:user|recipient|addressee|account (?:that )?you tried to reach)';
		$no   = '(?:over ?quota|over (?:the |its |their |his |her )?(?:\w+ )?quota|quota (?:\w+ ){0,2}(?:exceeded|reached|full)|exceed(?:s|ed|ing)? (?:\w+ ){0,4}(?:quota|storage)|(?:no|out of|insufficient|not enough) (?:\w+ ){0,2}(?:storage|space)|storage (?:\w+ ){0,3}(?:exceeded|full))\b';
		$full = 'full\b(?! (?:details|text|log|name|error|message))';
		$over = "exceed(?:s|ed|ing)? (?:\\w+ ){0,3}(?:storage allocation|$box (?:\\w+ )?limit)"; // The first one is the usual text of the code 552.
		$is   = "\\b[45]\\.2\\.2\\b|\\b$over\\b|\\b$box\\b[^.;]{0,40}\\b(?:$full|$no|(?:size|storage) limit)|\\bfull $box\\b|\\b$who\\b[^.;]{0,40}\\b(?:is $full|$no)|\\b$no" . "[^.;]{0,40}\\b(?:$box|$who)\\b";
		return preg_match( "~$is~i", $error ) && ! preg_match( '~' . self::SENDS . '|' . self::ITSELF . '~i', $error );
	}

	/**
	 * lane 155. Does the service that sends the emails say that it has reached its limit? Every "quota" that is not the one of the receiver.
	 *
	 * @param string $error Text, without addresses.
	 * @return bool
	 */
	private static function limit( $error ) {
		return preg_match( '~\b(?:over)?quota\b|\b(?:sending|outgoing|relay(?:ing)?|daily|hourly|weekly|monthly|\d+[ -]hour|plan) (?:\w+ ){0,3}limits?\b|\brate ?limit\b|\bmax (?:defers|emails)|\btoo many (?:emails|messages)~i', $error ) && ! preg_match( '~' . self::ITSELF . '~i', $error );
	}

	/**
	 * lane 155. Did the mailbox of the receiver refuse it? Then a test says nothing about it: a test goes to another address.
	 *
	 * @param string $result Result of a line.
	 * @return bool
	 */
	public static function theirs( $result ) {
		return in_array( $result, array( 'failed (address refused)', 'failed (mailbox full)', 'failed (refused as spam)' ), true );
	}

	/**
	 * The log, oldest first.
	 *
	 * @return array
	 */
	public static function all() {
		$log = get_option( self::OPTION, array() );
		// lane activity: not longer than that.
		return is_array( $log ) ? array_values( array_filter( $log, static function ( $l ) {
			return $l['time'] >= time() - self::DAYS * DAY_IN_SECONDS;
		} ) ) : array();
	}

	/** lane activity: the night takes out what is too old, also when no new email comes. */
	public static function tidy() {
		$is = get_option( self::OPTION, array() );
		$to = self::all();
		is_array( $is ) && count( $to ) < count( $is ) && update_option( self::OPTION, $to, false );
	}
}
