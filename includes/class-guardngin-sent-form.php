<?php
/**
 * A visitor sent a form, and the website answered with an error of the server (500). Then an enquiry may be lost, and nobody hears of it: the
 * visitor sees an error, and no email comes.
 *
 * Kept are only the times, and whether Form Vault has saved the enquiry. Not which form, which page or who, and nothing of what somebody wrote.
 *
 * Not seen: when PHP is killed from outside, or stops before the plugins are loaded.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Sent_Form
 */
class GuardNgin_Sent_Form {

	/** Option: lists of time and 1 = the enquiry was saved, the oldest first. */
	const OPTION = 'guardngin_sent_forms';

	/** So long, and so many. */
	const KEEP = 30 * DAY_IN_SECONDS;
	const MOST = 200;

	/** Fields that only a form for visitors has: Divi, Contact Form 7, WPForms, Gravity Forms, Formidable. */
	const FIELDS = '~^(?:et_pb_contactform_submit.*|_wpcf7|wpforms|gform_submit|frm_action)$~D';

	/** The same for forms that say it in "action": Elementor, Ninja Forms, Fluent Forms, WPForms, Forminator. */
	const ACTIONS = array( 'elementor_pro_forms_send_form', 'nf_ajax_submit', 'fluentform_submit', 'wpforms_submit', 'forminator_submit_form_custom-forms' );

	/** Did Form Vault save an enquiry in this request? @var bool */
	private static $saved = false;

	/** Memory for the end of a request that stopped because its memory was full. @var string */
	private static $room = '';

	/** A request without a sent form does nothing here. */
	public static function init() {
		if ( ! self::is_form() ) {
			return;
		}
		self::$saved = false;
		self::$room  = str_repeat( ' ', 256 * KB_IN_BYTES );
		GuardNgin_Vault_Link::listen( array( __CLASS__, 'saved' ), '__return_null' );
		// Also after an error that stops PHP. The function of WordPress for errors comes before this, and it sends the 500.
		add_action( 'shutdown', GuardNgin_Quiet::hook( array( __CLASS__, 'end' ) ), 0 );
	}

	/**
	 * Does a visitor send a form in this request? Only the names of the fields count, and the name of the action.
	 *
	 * @return bool
	 */
	public static function is_form() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nothing is done with it.
		if ( ! $_POST || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return false;
		}
		return preg_grep( self::FIELDS, array_map( 'strval', array_keys( $_POST ) ) ) || ( isset( $_POST['action'] ) && in_array( $_POST['action'], self::ACTIONS, true ) );
		// phpcs:enable
	}

	/** Form Vault has saved it. */
	public static function saved() {
		self::$saved = true;
	}

	/** The request is over. */
	public static function end() {
		self::$room = '';
		$error      = GuardNgin_Sight::ask( 'error_get_last' );
		$fatal      = $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true );
		if ( self::is_lost( (int) GuardNgin_Sight::ask( 'http_response_code' ), $fatal ) && ! GuardNgin_Formtest::is_test() ) {
			self::add( self::$saved );
		}
	}

	/**
	 * Was this the answer of a server that broke off? With 503 a firewall refuses robots, or the website is being updated: that is an answer on purpose.
	 *
	 * @param int  $code  Code of the answer.
	 * @param bool $fatal Did PHP stop with an error?
	 * @return bool
	 */
	public static function is_lost( $code, $fatal ) {
		return $code >= 500 && $code < 600 && ( $fatal || 503 !== $code );
	}

	/**
	 * Write it down.
	 *
	 * @param bool $saved Is there a copy of the enquiry?
	 */
	public static function add( $saved ) {
		wp_cache_delete( self::OPTION, 'options' ); // Two visitors at once: the other one can have written since this request began.
		$list   = self::all();
		$list[] = array( time(), $saved ? 1 : 0 );
		update_option( self::OPTION, array_slice( $list, -self::MOST ), false );
	}

	/**
	 * What is kept and not too old.
	 *
	 * @return array
	 */
	private static function all() {
		$list = get_option( self::OPTION, array() );
		return array_values( array_filter( is_array( $list ) ? $list : array(), static function ( $one ) {
			return isset( $one[0], $one[1] ) && $one[0] > time() - self::KEEP;
		} ) );
	}

	/**
	 * The point, as a step of the errors. Something to do as long as it still happens, or when an enquiry has no copy. What is over is a notice for a week.
	 *
	 * @return array Items.
	 */
	public static function sent_forms() {
		$t    = 'GuardNgin_Tools';
		$list = self::all();
		if ( ! $list ) {
			return array();
		}
		$last  = max( array_column( $list, 0 ) );
		$still = $last > time() - DAY_IN_SECONDS;
		$lost  = array_column( array_filter( $list, static function ( $one ) {
			return ! $one[1];
		} ), 0 );
		$day   = static function ( $time ) {
			return wp_date( 'Y-m-d H:i', $time );
		};
		$keeps = ' GuardNgin keeps only the number and the time, and nothing of what somebody wrote.';
		if ( $lost ) {
			$n = count( $lost );
			return array( $t::item( 'errors-sent-forms', 'ask', 'Sent forms ended with an error, and no copy was saved: ' . $n, 'The visitor saw an error, and the enquiry may be lost. Last times: ' . implode( ', ', array_map( $day, array_slice( array_reverse( $lost ), 0, 5 ) ) ) . ( $n > 5 ? ' and ' . ( $n - 5 ) . ' more' : '' ) . '. ' . ( $still ? 'It still happened in the last 24 hours.' : 'It did not happen again in the last 24 hours.' ) . $keeps ) + GuardNgin_Ignored::exact( $lost ) );
		}
		$n = count( $list );
		if ( $still ) {
			return array( $t::item( 'errors-sent-forms', 'ask', 'Sent forms end with an error, and the enquiries were saved: ' . $n, 'The visitor saw an error and may think that nothing arrived. Last on ' . $day( $last ) . '. The enquiries are in Form Vault. When it does not happen again, this is a notice after a day.' . $keeps ) + GuardNgin_Ignored::exact( array_column( $list, 0 ) ) );
		}
		return $last > time() - WEEK_IN_SECONDS ? array( $t::item( 'errors-sent-forms', 'info', 'Sent forms ended with an error, and that is over: ' . $n, 'Last on ' . $day( $last ) . '. The enquiries were saved and are in Form Vault. This line goes away 7 days after the last time.' ) ) : array();
	}
}
