<?php
/**
 * All-In-One Security locks the login after some wrong passwords, and says only that the address is blocked and that somebody should ask
 * the administrator. Nobody has to: the lock ends by itself. So the login page says when.
 *
 * The time is the one that All-In-One Security keeps for the address of this visitor, never a guess. It says nothing about the account:
 * the text is the same for a name that exists and for one that does not.
 *
 * Only for that lock. An address that somebody has blocked for ever is sent away by the plugin before the login page.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Login_Note
 */
class GuardNgin_Login_Note {

	/**
	 * Hooks. The plugin asks the first two only when somebody is locked out.
	 */
	public static function init() {
		add_filter( 'aios_ip_blocked_error_msg', GuardNgin_Quiet::hook( array( __CLASS__, 'text' ) ), PHP_INT_MAX );
		add_filter( 'aios_ip_blocked_output_page', GuardNgin_Quiet::hook( array( __CLASS__, 'page' ) ), PHP_INT_MAX, 2 );
		// The plugin locks at 100, and says only at the next try that it has.
		add_filter( 'authenticate', GuardNgin_Quiet::hook( array( __CLASS__, 'locked_now' ) ), 101, 3 );
	}

	/**
	 * Until when is the address of this visitor locked?
	 *
	 * @return int|null Time. 0 = it is not. Null = it cannot be read.
	 */
	private static function until() {
		global $wpdb;
		if ( ! defined( 'AIOWPSEC_TBL_LOGIN_LOCKOUT' ) || ! method_exists( 'AIOWPSecurity_Utility_IP', 'get_user_ip_address' ) ) {
			return null;
		}
		$ip = AIOWPSecurity_Utility_IP::get_user_ip_address();
		if ( ! $ip ) {
			return 0;
		}
		$time = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(`released`) FROM `' . AIOWPSEC_TBL_LOGIN_LOCKOUT . '` WHERE `failed_login_ip` = %s AND `released` > UNIX_TIMESTAMP()', $ip ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- name of its table.
		return $wpdb->last_error ? null : (int) $time;
	}

	/**
	 * What a person reads.
	 *
	 * @param int|null $until See until().
	 * @param int      $now   The time now.
	 * @return string
	 */
	public static function say( $until, $now ) {
		$say = 'Too many login attempts. ';
		if ( ! $until || $until <= $now ) {
			return $say . 'Please try again later.';
		}
		$n     = (int) ceil( ( $until - $now ) / MINUTE_IN_SECONDS );
		$until = (int) ceil( $until / MINUTE_IN_SECONDS ) * MINUTE_IN_SECONDS; // The page shows no seconds, and a minute too early is still locked.
		$in    = 1 === $n ? '1 minute' : $n . ' minutes';
		if ( $n > 90 ) {
			$n  = (int) round( $n / 60 );
			$in = $n > 48 ? round( $n / 24 ) . ' days' : $n . ' hours';
		}
		$time = (string) get_option( 'time_format' );
		$time = wp_date( $time ? $time : 'H:i', $until );
		$day  = wp_date( 'Y-m-d', $until );
		if ( wp_date( 'Y-m-d', $now + DAY_IN_SECONDS ) === $day ) {
			$time .= ' tomorrow';
		} elseif ( wp_date( 'Y-m-d', $now ) !== $day ) {
			$time = wp_date( (string) get_option( 'date_format' ) ? (string) get_option( 'date_format' ) : 'Y-m-d', $until ) . ', ' . $time;
		}
		return $say . 'Please try again after ' . $time . ' (in about ' . $in . ').';
	}

	/**
	 * In place of the text of the plugin.
	 *
	 * @return string HTML.
	 */
	public static function text() {
		return esc_html( self::say( self::until(), time() ) );
	}

	/**
	 * The page for somebody who is locked out. On the login page it looks like the login page, also at an address of its own. Anywhere
	 * else, such as in a shop or an app, the plugin shows the text in its own way.
	 *
	 * @param string $text Text, and the form to ask for an email when the plugin offers that.
	 * @param string $form That form.
	 * @return string
	 */
	public static function page( $text, $form = '' ) {
		if ( ! function_exists( 'login_header' ) || ! did_action( 'login_init' ) ) {
			return $text;
		}
		status_header( 503 );
		nocache_headers();
		$text = $form ? str_replace( $form, '', $text ) : $text;
		login_header( __( 'Log In' ), '', new WP_Error( 'guardngin_locked', $text ) );
		// The lock is only for the login. A new password can be chosen meanwhile.
		echo '<p class="message">Forgot your password? <a href="' . esc_url( wp_lostpassword_url() ) . '">Choose a new one</a> now, and log in with it after that time.</p>';
		echo $form; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML of the plugin.
		login_footer();
		exit;
	}

	/**
	 * This wrong password was the last one: the address is locked from now on.
	 *
	 * @param mixed  $user     Error, when the login did not work.
	 * @param string $name     Name.
	 * @param string $password Password.
	 * @return mixed
	 */
	public static function locked_now( $user, $name = '', $password = '' ) {
		if ( ! is_wp_error( $user ) || '' === (string) $name || '' === (string) $password || 'account_pending' === $user->get_error_code() || ( defined( 'AIOS_DISABLE_LOGIN_LOCKOUT' ) && AIOS_DISABLE_LOGIN_LOCKOUT ) ) {
			return $user;
		}
		$until = self::until();
		return $until ? new WP_Error( 'guardngin_locked', esc_html( self::say( $until, time() ) ) ) : $user;
	}
}
