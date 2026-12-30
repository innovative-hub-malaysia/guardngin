<?php
/**
 * Form test. When any submitted form field is exactly "IHTEST", no email of that request reaches the client:
 * it goes to our test address only. Without a test address the email is held and only written in the email log.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Formtest
 */
class GuardNgin_Formtest {

	const WORD = 'IHTEST';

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
	 * @param mixed $value Part of the submitted data (null = all of it).
	 * @param int   $depth Protection against very deep data.
	 * @return bool
	 */
	public static function is_test( $value = null, $depth = 0 ) {
		if ( null === $value ) {
			$value = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only, compared with a constant.
		}
		if ( is_array( $value ) ) {
			if ( $depth > 5 ) {
				return false;
			}
			foreach ( $value as $item ) {
				if ( null !== $item && self::is_test( $item, $depth + 1 ) ) {
					return true;
				}
			}
			return false;
		}
		return is_string( $value ) && self::WORD === strtoupper( trim( $value ) );
	}

	/**
	 * Change the receiver and mark the subject.
	 *
	 * @param array $mail wp_mail arguments.
	 * @return array
	 */
	public static function redirect( $mail ) {
		if ( is_array( $mail ) && self::is_test() ) {
			$to = GuardNgin_Settings::get( 'test_email' );
			if ( $to ) {
				$mail['to'] = $to;
			}
			$mail['subject'] = '[' . self::WORD . ' ' . wp_parse_url( home_url(), PHP_URL_HOST ) . '] ' . ( isset( $mail['subject'] ) ? $mail['subject'] : '' );
		}
		return $mail;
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
			GuardNgin_Maillog::add( isset( $mail['subject'] ) ? $mail['subject'] : '', 'held', 'Form test without a test address' );
			return true;
		}
		return $send;
	}

	/**
	 * Drop every To, Cc and Bcc, whoever added it, and keep only our address.
	 *
	 * @param object $phpmailer The mailer.
	 */
	public static function only_us( $phpmailer ) {
		if ( ! self::is_test() ) {
			return;
		}
		$phpmailer->clearAllRecipients();
		$to = GuardNgin_Settings::get( 'test_email' );
		if ( $to ) {
			$phpmailer->addAddress( $to );
		}
	}
}
