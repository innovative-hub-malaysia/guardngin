<?php
/**
 * Form test of Contact Form 7 and of Divi: no email of a test reaches the client.
 *
 * Two kinds of test:
 * - GuardNgin sends one itself. The request carries a secret that only this site knows. Every email of that request
 *   goes to the test address, and an email that cannot be redirected does not go out at all.
 * - A person fills in a Contact Form 7 form on the website, with a field that is IHTEST or starts with that word.
 *
 * Only the email of the same request is changed. A form that also saves entries or calls another service still does that.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Formtest
 */
class GuardNgin_Formtest {

	const WORD = 'IHTEST';

	/** ".invalid" can never exist (RFC 2606), so this email cannot arrive anywhere. */
	const NOWHERE = 'form-test@guardngin.invalid';

	/** Field with the secret, option with its hash, and how long it counts. A slow server may work on it for long. */
	const FIELD = 'guardngin_test';
	const TOKEN = 'guardngin_form_token';
	const VALID = HOUR_IN_SECONDS;

	/** Field with the word in every test of our own, for forms without a text field. */
	const SPARE = 'guardngin_word';

	/**
	 * A test of a Divi form sends the two fields that start the form with this in front of their names. They get their names back
	 * only when the secret is valid. So a test that is not known as one does nothing: Divi knows no word for tests.
	 */
	const HIDE = 'guardngin_is_';

	/** The answer to such a test has this line, with the add-ons that got the entry. */
	const HEADER = 'x-guardngin-also';

	/**
	 * Does this request carry a valid secret? Looked up once: an email can also leave at the very end of a request.
	 *
	 * @var bool|null
	 */
	private static $ours = null;

	/**
	 * Did this request have the word in the spare field?
	 *
	 * @var bool
	 */
	private static $word = false;

	/**
	 * Add-ons that may get the entry of our own test of a Divi form, null = another test.
	 *
	 * @var array|null
	 */
	private static $also = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		self::$ours = null;
		self::$also = null;
		self::ours();
		self::take_out();
		if ( null !== self::$also ) {
			add_action( 'template_redirect', array( __CLASS__, 'gate' ), PHP_INT_MAX );
		}
		self::last_in_line();
		add_filter( 'wp_mail', array( __CLASS__, 'redirect' ), PHP_INT_MAX );
		// The test comes from the server and cannot answer a check against robots.
		add_filter( 'wpcf7_skip_spam_check', array( __CLASS__, 'no_spam_check' ), PHP_INT_MAX );
		add_filter( 'wpcf7_spam', array( __CLASS__, 'not_spam' ), PHP_INT_MAX );
	}

	/**
	 * Come after every other plugin, also after one that connected later with the same number.
	 */
	private static function last_in_line() {
		remove_filter( 'pre_wp_mail', array( __CLASS__, 'hold' ), PHP_INT_MAX );
		add_filter( 'pre_wp_mail', array( __CLASS__, 'hold' ), PHP_INT_MAX, 2 );
		remove_action( 'phpmailer_init', array( __CLASS__, 'only_us' ), PHP_INT_MAX );
		add_action( 'phpmailer_init', array( __CLASS__, 'only_us' ), PHP_INT_MAX );
	}

	/**
	 * Remember our two fields and take them out of the request, so that no plugin that stores entries saves them.
	 */
	private static function take_out() {
		// phpcs:disable WordPress.Security.NonceVerification -- read only, compared with a constant.
		self::$word = isset( $_POST[ self::SPARE ] ) && self::has_word( $_POST[ self::SPARE ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( array( self::FIELD, self::SPARE ) as $field ) {
			unset( $_POST[ $field ], $_REQUEST[ $field ] );
		}
		foreach ( array_keys( $_POST ) as $field ) {
			if ( 0 !== strpos( (string) $field, self::HIDE ) ) {
				continue;
			}
			$name = substr( $field, strlen( self::HIDE ) );
			if ( null !== self::$also && self::hidden_name( $name ) ) {
				$_POST[ $name ] = $_POST[ $field ];
			}
			unset( $_POST[ $field ], $_REQUEST[ $field ] );
		}
		// phpcs:enable
	}

	/**
	 * Is this one of the two fields that start a form of Divi?
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	public static function hidden_name( $name ) {
		return 1 === preg_match( '~^(?:et_pb_contactform_submit_|_wpnonce-et-pb-contact-form-submitted-)[\w-]+$~D', $name );
	}

	/**
	 * Our own test of a Divi form, right before WordPress makes the page: is it still right to send it?
	 *
	 * Here the website is as for a visitor, and code that connects only on some pages is there too. With an add-on that nobody
	 * has allowed, or with an old key in the page, the request ends here, before anything was sent.
	 */
	public static function gate() {
		guardngin_load_checks();
		$all = call_user_func( array( GuardNgin_Runner::load( 'forms' ), 'connected' ), GuardNgin_Divitest::HOOKS );
		$new = array_diff( $all, self::$also );
		$key = current( preg_grep( '~^_wpnonce-et-pb-contact-form-submitted-~', array_map( 'strval', array_keys( $_POST ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- it is looked at in the next line.
		$ok  = $key && is_string( $_POST[ $key ] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ), 'et-pb-contact-form-submit' );
		if ( $new || ! $ok ) {
			nocache_headers();
			wp_send_json( array( 'guardngin' => $new ? 'others' : 'old key', 'also' => array_values( $new ) ) );
		}
		// Only whoever has the secret gets here. So an add-on that is gone is forgotten after this test.
		GuardNgin_Sight::ask( 'headers_sent' ) || GuardNgin_Sight::ask( 'header', self::HEADER . ': ' . rawurlencode( implode( ',', $all ) ) );
	}

	/**
	 * A new secret for one test. Only its hash is saved.
	 *
	 * @param array|null $also For a form of Divi: the add-ons that may get the entry too.
	 * @return string
	 */
	public static function open( $also = null ) {
		$token = wp_generate_password( 40, false );
		update_option( self::TOKEN, array( 'hash' => hash( 'sha256', $token ), 'until' => time() + self::VALID ) + ( null === $also ? array() : array( 'also' => array_values( $also ) ) ), false );
		return $token;
	}

	/**
	 * The test is over. Not called when the server gave no answer: it may still be working on the form.
	 */
	public static function close() {
		delete_option( self::TOKEN );
	}

	/**
	 * Is this request a test that GuardNgin sent itself?
	 *
	 * @return bool
	 */
	public static function ours() {
		if ( null === self::$ours ) {
			$token      = isset( $_POST[ self::FIELD ] ) ? $_POST[ self::FIELD ] : ''; // phpcs:ignore WordPress.Security -- a secret, compared with its hash.
			$saved      = is_string( $token ) && '' !== $token ? get_option( self::TOKEN ) : null;
			self::$ours = isset( $saved['hash'], $saved['until'] ) && $saved['until'] > time() && hash_equals( $saved['hash'], hash( 'sha256', $token ) );
			self::$also = self::$ours && isset( $saved['also'] ) && is_array( $saved['also'] ) ? $saved['also'] : null;
		}
		return self::$ours;
	}

	/**
	 * Is this request a form test?
	 *
	 * The word counts only while Contact Form 7 is really working on a form. Without that, a stranger could add it to
	 * a password form and stop the email of a real user.
	 *
	 * @return bool
	 */
	public static function is_test() {
		if ( self::ours() ) {
			return true;
		}
		$form = class_exists( 'WPCF7_Submission', false ) ? WPCF7_Submission::get_instance() : null;
		return $form && ( self::$word || self::has_word( $form->get_posted_data() ) || self::has_word( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only, compared with a constant.
	}

	/**
	 * Is one of the fields the word, or does it start with it?
	 *
	 * @param mixed $value Submitted data.
	 * @param int   $depth Protection against very deep data.
	 * @return bool
	 */
	public static function has_word( $value, $depth = 0 ) {
		if ( is_array( $value ) ) {
			foreach ( $depth > 8 ? array() : $value as $item ) {
				if ( self::has_word( $item, $depth + 1 ) ) {
					return true;
				}
			}
			return false;
		}
		return is_string( $value ) && 1 === preg_match( '~^\s*' . self::WORD . '\b~i', $value );
	}

	/**
	 * Change the receiver, drop Cc and Bcc, and mark the subject.
	 *
	 * @param array $mail wp_mail arguments.
	 * @return array
	 */
	public static function redirect( $mail ) {
		if ( is_array( $mail ) && self::is_test() ) {
			self::last_in_line();
			$to              = GuardNgin_Settings::get( 'test_email' );
			$mail            = null === self::$also ? $mail : self::note( $mail );
			$mail['to']      = $to ? $to : self::NOWHERE;
			$mail['headers'] = self::no_copies( isset( $mail['headers'] ) ? $mail['headers'] : '' );
			$mail['subject'] = '[' . self::WORD . ' ' . wp_parse_url( home_url(), PHP_URL_HOST ) . '] ' . ( isset( $mail['subject'] ) ? $mail['subject'] : '' );
		}
		return $mail;
	}

	/**
	 * Write into the email of our own test who gets it without the test. That can be seen only here: it is the setting of the form,
	 * and what other code has made of it.
	 *
	 * @param array $mail wp_mail arguments.
	 * @return array
	 */
	private static function note( $mail ) {
		$to = isset( $mail['to'] ) ? $mail['to'] : '';
		$to = is_array( $to ) ? implode( ', ', array_filter( $to, 'is_string' ) ) : (string) $to;
		foreach ( isset( $mail['headers'] ) ? (array) $mail['headers'] : array() as $lines ) {
			if ( is_string( $lines ) && preg_match_all( '~^\s*(b?cc)\s*:\s*(.+)$~im', $lines, $m, PREG_SET_ORDER ) ) {
				foreach ( $m as $one ) {
					$to .= ', ' . $one[1] . ' ' . trim( $one[2] );
				}
			}
		}
		$text = 'This is a test by GuardNgin. It came only to you. A real enquiry goes to: ' . ( '' === $to ? 'nobody, the form has no address' : $to ) . '.';
		$body = isset( $mail['message'] ) && is_string( $mail['message'] ) ? $mail['message'] : '';
		$mail['message'] = preg_match( '~</[a-z]~i', $body ) ? $body . '<p>' . esc_html( $text ) . '</p>' : rtrim( $body ) . "\r\n\r\n" . $text;
		return $mail;
	}

	/**
	 * Headers without Cc and Bcc.
	 *
	 * @param string|array $headers Headers as WordPress accepts them.
	 * @return array
	 */
	private static function no_copies( $headers ) {
		$out = array();
		if ( ! is_array( $headers ) ) {
			// A long header goes on in the next line when that line starts with a space.
			$headers = explode( "\n", preg_replace( '~\r?\n[ \t]+~', ' ', str_replace( "\r\n", "\n", (string) $headers ) ) );
		}
		foreach ( $headers as $name => $line ) {
			if ( ( is_string( $name ) && preg_match( '~^\s*b?cc\s*$~i', $name ) ) || ( is_string( $line ) && preg_match( '~^\s*b?cc\s*:~i', $line ) ) || '' === $line ) {
				continue;
			}
			if ( is_string( $name ) ) {
				$out[ $name ] = $line;
			} else {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * Last look before sending. Without a test address, or when the receiver is not ours after all, the email of a test
	 * is not sent. The form finishes as usual.
	 *
	 * @param null|bool $send Answer of another plugin.
	 * @param array     $mail wp_mail arguments.
	 * @return null|bool
	 */
	public static function hold( $send, $mail ) {
		if ( ! self::is_test() ) {
			return $send;
		}
		$ours    = GuardNgin_Settings::get( 'test_email' );
		$to      = isset( $mail['to'] ) ? (array) $mail['to'] : array();
		$headers = isset( $mail['headers'] ) ? $mail['headers'] : '';
		$clean   = self::no_copies( $headers );
		$copies  = is_array( $headers ) ? count( $clean ) !== count( array_diff( $headers, array( '' ) ) ) : 1 === preg_match( '~^\s*b?cc\s*:~im', (string) $headers );
		if ( ! $ours || array( $ours ) !== array_values( $to ) || $copies ) {
			GuardNgin_Maillog::add( 'held', $mail );
			return true;
		}
		return $send;
	}

	/**
	 * Drop every To, Cc and Bcc, whoever added it, and keep only the test address. When that does not work the email
	 * has no receiver, and then it cannot be sent.
	 *
	 * @param object $phpmailer The mailer.
	 * @throws RuntimeException When the mailer of another plugin cannot do this.
	 */
	public static function only_us( $phpmailer ) {
		if ( ! self::is_test() ) {
			return;
		}
		if ( ! is_callable( array( $phpmailer, 'clearAllRecipients' ) ) || ! is_callable( array( $phpmailer, 'getAllRecipientAddresses' ) ) ) {
			throw new RuntimeException( 'GuardNgin stopped the email of a form test: its receiver cannot be changed.' );
		}
		$phpmailer->clearAllRecipients();
		$to = GuardNgin_Settings::get( 'test_email' );
		$to = $to ? $to : self::NOWHERE;
		$phpmailer->addAddress( $to );
		if ( array( strtolower( $to ) ) !== array_map( 'strtolower', array_keys( $phpmailer->getAllRecipientAddresses() ) ) ) {
			$phpmailer->clearAllRecipients();
		}
	}

	/**
	 * Skip the check against spam, for our own test only.
	 *
	 * @param bool $skip Answer of others.
	 * @return bool
	 */
	public static function no_spam_check( $skip ) {
		return self::ours() ? true : $skip;
	}

	/**
	 * The same for versions of Contact Form 7 without that switch, and for plugins that answer anyway.
	 *
	 * @param bool $spam Answer of others.
	 * @return bool
	 */
	public static function not_spam( $spam ) {
		return self::ours() ? false : $spam;
	}
}
