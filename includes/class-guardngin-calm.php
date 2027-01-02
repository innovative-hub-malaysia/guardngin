<?php
/**
 * Small things that every request needs: no advert for RocketCDN in wp-admin, and what the button "I think this website was
 * hacked" leaves behind: application passwords stay off.
 *
 * WP Rocket shows its advert to every user until each one closes it. The filters are its own ones, for exactly this. Versions
 * before them keep "this user has closed it" as a value of the user: it is answered here, not saved.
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

	/** Since when are application passwords off? In a network for all its websites. */
	const APPS = 'guardngin_apps_off';

	/** Timer: the old logins that were kept as evidence go. */
	const OLD = 'guardngin_old_sessions';

	/** The old logins have this name until the old values are noted. When it stays, the click did not finish. */
	const ENDED = 'guardngin_ended_sessions';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( self::value( self::APPS ) ) {
			add_filter( 'wp_is_application_passwords_available', array( __CLASS__, 'no' ), PHP_INT_MAX );
		}
		add_action( self::OLD, array( __CLASS__, 'forget' ) );
		if ( ! is_admin() ) {
			return;
		}
		add_filter( 'rocket_hide_rocketcdn_notices', array( __CLASS__, 'yes' ), 99 );
		add_filter( 'rocket_display_rocketcdn_cta', array( __CLASS__, 'no' ), 99 );
		add_filter( 'get_user_metadata', array( __CLASS__, 'closed' ), 10, 3 );
	}

	/**
	 * A value for the whole installation. On a single website it is loaded with all options, so asking costs nothing.
	 *
	 * @param string $name Option.
	 * @return mixed False = none.
	 */
	public static function value( $name ) {
		if ( is_multisite() ) {
			return get_site_option( $name );
		}
		$all = wp_load_alloptions();
		return isset( $all[ $name ] ) ? maybe_unserialize( $all[ $name ] ) : false;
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

	/** The old logins have addresses of people in them, so they are not kept for ever. The list from that day goes too. */
	public static function forget() {
		global $wpdb;
		$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => self::OLD ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => self::ENDED ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		// As long as registration is off, its old value is in there.
		self::value( self::APPS ) || delete_option( 'guardngin_suspect' );
	}
}
