<?php
/**
 * Email log: time, subject and result. Never the text or the receiver (personal data).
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
		self::add( isset( $mail['subject'] ) ? $mail['subject'] : '', 'sent' );
	}

	/**
	 * An email that could not be sent.
	 *
	 * @param WP_Error $error The error, with the mail data in it.
	 */
	public static function failed( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return;
		}
		$data = $error->get_error_data();
		self::add( is_array( $data ) && isset( $data['subject'] ) ? $data['subject'] : '', 'failed', $error->get_error_message() );
	}

	/**
	 * Add one line and keep the newest 200.
	 *
	 * @param string $subject Subject.
	 * @param string $result  sent, failed or held.
	 * @param string $note    Reason. Email addresses are removed.
	 */
	public static function add( $subject, $result, $note = '' ) {
		$hide  = static function ( $text ) {
			$text = preg_replace( '/[^\s<>"\']+@[^\s<>"\']+/', '(address)', wp_strip_all_tags( (string) $text ) );
			return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 160 ) : substr( $text, 0, 160 );
		};
		$log   = self::all();
		$log[] = array(
			'time'    => time(),
			'subject' => $hide( $subject ),
			'result'  => $result,
			'note'    => $hide( $note ),
		);
		update_option( self::OPTION, array_slice( $log, -self::MAX ), false );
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
