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
		$log[] = ( $form ? array( 'form' => $form ) : array() ) + array(
			'time'    => time(),
			'result'  => $result . ( $error ? self::kind( $error ) : '' ),
			'to'      => implode( ', ', array_slice( array_filter( array_map( array( __CLASS__, 'mask' ), $to ) ), 0, 3 ) ),
			'subject' => ( self::$own || GuardNgin_Formtest::is_test() ) && isset( $mail['subject'] ) ? substr( sanitize_text_field( $mail['subject'] ), 0, 160 ) : '',
		);
		update_option( self::OPTION, array_slice( $log, -self::MAX ), false );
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
