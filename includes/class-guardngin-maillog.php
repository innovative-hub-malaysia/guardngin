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
		$names = array_slice( array_filter( array_map( array( __CLASS__, 'mask' ), $to ) ), 0, 3 );
		$more  = array();
		if ( 'failed' === $result ) {
			$by   = self::caller();
			$more = ( $names ? array() : self::nobody( $to, $form, $by ) ) + array( 'visitor' => $form || self::visitor( $by ) ? 1 : 0 );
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
		$kinds = array(
			array( 'unauthenticated|\bdmarc\b|\bspf\b|\bdkim\b', 'sender not trusted' ),
			array( 'could not authenticate|(?:^|[\s:(])53[458][ -]', 'login refused' ),
			array( 'recipient|no such user|user unknown|unknown user|mailbox (?:unavailable|not found)', 'address refused' ),
			array( 'authentication (?:failed|failure|unsuccessful|rejected|required|error|credentials)|(?:incorrect|invalid|bad) (?:authentication|login|credentials|password|user ?name)|(?:login|password) (?:is |was )?(?:failed|denied|refused|rejected|incorrect|invalid|wrong|not accepted)|invalid_grant', 'login refused' ),
			array( 'connect|timed? ?out', 'no connection' ),
			array( 'address', 'address refused' ),
			array( 'instantiate', 'PHP mail does not work' ),
		);
		$error = (string) preg_replace( '~[^\s<>@,;"\']+@[a-z0-9.-]+~i', ' ', (string) $error );
		foreach ( $kinds as $one ) {
			if ( preg_match( '~' . $one[0] . '~i', $error ) ) {
				return ' (' . $one[1] . ')';
			}
		}
		return '';
	}

	/**
	 * The log, oldest first.
	 *
	 * @return array
	 */
	public static function all() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? $log : array();
	}
}
