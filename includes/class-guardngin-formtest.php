<?php
/**
 * Form test. When a submitted form field is IHTEST, or starts with the word IHTEST, no email of that request
 * reaches the client: it goes to the test address only. Without a test address the email is held.
 *
 * Only forms on the public website count: not wp-admin, not login, registration or password forms.
 * Only the email is changed. A form that also saves entries or calls another service still does that.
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

	/**
	 * Hooks. Last in line, so that no other plugin can add a recipient after us.
	 */
	public static function init() {
		add_filter( 'wp_mail', array( __CLASS__, 'redirect' ), PHP_INT_MAX );
		add_filter( 'pre_wp_mail', array( __CLASS__, 'hold' ), PHP_INT_MAX, 2 );
		add_action( 'phpmailer_init', array( __CLASS__, 'only_us' ), PHP_INT_MAX );
	}

	/**
	 * Is this request a form test?
	 *
	 * @param mixed $value Part of the submitted data (null = this request).
	 * @param int   $depth Protection against very deep data.
	 * @return bool
	 */
	public static function is_test( $value = null, $depth = 0 ) {
		if ( null === $value ) {
			return self::public_form() && self::is_test( self::submitted() );
		}
		if ( is_array( $value ) ) {
			if ( $depth > 8 ) {
				return false;
			}
			foreach ( $value as $item ) {
				if ( null !== $item && self::is_test( $item, $depth + 1 ) ) {
					return true;
				}
			}
			return false;
		}
		return is_string( $value ) && 1 === preg_match( '~^\s*' . self::WORD . '\b~i', $value );
	}

	/**
	 * The submitted data. Two form plugins pack all fields into one text: Ninja Forms (formData, JSON)
	 * and Fluent Forms (data, like an address).
	 *
	 * @return array
	 */
	private static function submitted() {
		$post = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only, compared with a constant.
		if ( isset( $post['formData'] ) && is_string( $post['formData'] ) ) {
			$json = json_decode( wp_unslash( $post['formData'] ), true );
			$json = is_array( $json ) ? $json : json_decode( $post['formData'], true );
			if ( is_array( $json ) ) {
				$post['formData'] = $json;
			}
		}
		if ( isset( $post['data'] ) && is_string( $post['data'] ) && false !== strpos( $post['data'], '=' ) ) {
			parse_str( wp_unslash( $post['data'] ), $fields );
			$post['data'] = $fields;
		}
		return $post;
	}

	/**
	 * Is this a form on the public website?
	 *
	 * @return bool
	 */
	private static function public_form() {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || wp_doing_cron() ) {
			return false;
		}
		if ( is_admin() ) {
			$from = isset( $_SERVER['HTTP_REFERER'] ) ? (string) $_SERVER['HTTP_REFERER'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only.
			// admin-post.php and admin-ajax.php also serve forms on the website. The page that sent the request tells which.
			$both = wp_doing_ajax() || ( isset( $GLOBALS['pagenow'] ) && 'admin-post.php' === $GLOBALS['pagenow'] );
			if ( ! $both || preg_match( '~^https?://[^/]+(?:/[^?#]*)?/wp-admin/~i', $from ) ) {
				return false;
			}
		}
		if ( isset( $GLOBALS['pagenow'] ) && in_array( $GLOBALS['pagenow'], array( 'wp-login.php', 'wp-signup.php', 'wp-activate.php', 'wp-comments-post.php' ), true ) ) {
			return false;
		}
		// Without this, a stranger could add IHTEST to a password form and stop the email of a real user.
		foreach ( array( 'user_login', 'log', 'pwd', 'pass1', 'user_pass', 'wc_reset_password', 'woocommerce-login-nonce', 'woocommerce-register-nonce', 'woocommerce-lost-password-nonce', 'woocommerce-reset-password-nonce', 'woocommerce-process-checkout-nonce' ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- presence only.
				return false;
			}
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? rawurldecode( (string) $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only.
		return 1 !== preg_match( '~(?:/' . preg_quote( rest_get_url_prefix(), '~' ) . '|[?&]rest_route=)/+(?:wp|wc|wc-[\w-]+|wp-[\w-]+|batch)/~i', $uri );
	}

	/**
	 * Change the receiver, drop Cc and Bcc, and mark the subject.
	 *
	 * @param array $mail wp_mail arguments.
	 * @return array
	 */
	public static function redirect( $mail ) {
		if ( is_array( $mail ) && self::is_test() ) {
			$to              = GuardNgin_Settings::get( 'test_email' );
			$mail['to']      = $to ? $to : self::NOWHERE;
			$mail['headers'] = self::no_copies( isset( $mail['headers'] ) ? $mail['headers'] : '' );
			$mail['subject'] = '[' . self::WORD . ' ' . wp_parse_url( home_url(), PHP_URL_HOST ) . '] ' . ( isset( $mail['subject'] ) ? $mail['subject'] : '' );
		}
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
	 * No test address: do not send anything, but let the form finish as usual.
	 *
	 * @param null|bool $send Answer of another plugin.
	 * @param array     $mail wp_mail arguments.
	 * @return null|bool
	 */
	public static function hold( $send, $mail ) {
		if ( self::is_test() && ! GuardNgin_Settings::get( 'test_email' ) ) {
			GuardNgin_Maillog::add( 'held', $mail );
			return true;
		}
		return $send;
	}

	/**
	 * Drop every To, Cc and Bcc, whoever added it, and keep only the test address.
	 *
	 * @param object $phpmailer The mailer.
	 */
	public static function only_us( $phpmailer ) {
		if ( ! self::is_test() ) {
			return;
		}
		$phpmailer->clearAllRecipients();
		$to = GuardNgin_Settings::get( 'test_email' );
		$phpmailer->addAddress( $to ? $to : self::NOWHERE );
	}
}
