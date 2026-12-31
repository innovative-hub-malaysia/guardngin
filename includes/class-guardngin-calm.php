<?php
/**
 * In wp-admin: no advert for RocketCDN. WP Rocket shows it to every user until each one closes it. The filters are its own ones, for
 * exactly this. Versions before them keep "this user has closed it" as a value of the user: it is answered here, not saved.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Calm
 */
class GuardNgin_Calm {

	/** What WP Rocket saves when a user closes the advert. */
	const CLOSED = 'rocketcdn_dismiss_notice';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_filter( 'rocket_hide_rocketcdn_notices', array( __CLASS__, 'yes' ), 99 );
		add_filter( 'rocket_display_rocketcdn_cta', array( __CLASS__, 'no' ), 99 );
		add_filter( 'get_user_metadata', array( __CLASS__, 'closed' ), 10, 3 );
	}

	/**
	 * Yes.
	 *
	 * @return bool
	 */
	public static function yes() {
		return true;
	}

	/**
	 * No.
	 *
	 * @return bool
	 */
	public static function no() {
		return false;
	}

	/**
	 * This user has closed the advert.
	 *
	 * @param mixed  $value Value, null = WordPress reads it.
	 * @param int    $user  User.
	 * @param string $key   Name.
	 * @return mixed
	 */
	public static function closed( $value, $user, $key ) {
		return self::CLOSED === $key ? true : $value;
	}
}
