<?php
/**
 * Settings: one option, with defaults.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Settings
 */
class GuardNgin_Settings {

	const OPTION = 'guardngin_settings';

	/**
	 * Defaults. No address is built in: the plugin is public.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'test_email'      => '',
			'alert_email'     => '',
			'schedule'        => 'monthly',
			'form_test'       => 1,
			'test_phone'      => '0123456789',
			'test_country'    => '',
			'auto_fix'        => array(
				'expired-transients' => 1,
				'rocket-bloat'       => 1,
				'default-role'       => 1,
				'empty-temp-files'   => 1,
				'webp-rule'          => 1,
			),
			'approved_admins' => array(),
			'ignored'         => array(),
			'auto_update'     => 1,
			'webp'            => 1,
			'shrink'          => 0,
		);
	}

	/**
	 * Who may see and use GuardNgin. In a network a site administrator normally cannot touch plugins, so there it is
	 * the administrator of the network.
	 *
	 * @return string Capability.
	 */
	public static function cap() {
		return is_multisite() ? 'manage_network_options' : 'manage_options';
	}

	/**
	 * May the current user change something?
	 *
	 * @return bool
	 */
	public static function may_change() {
		return current_user_can( self::cap() );
	}

	/**
	 * All settings, or one.
	 *
	 * @param string|null $key Setting name.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		$saved = get_option( self::OPTION, array() );
		$all   = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		foreach ( array( 'auto_fix', 'approved_admins', 'ignored' ) as $list ) {
			$all[ $list ] = is_array( $all[ $list ] ) ? $all[ $list ] : array();
		}
		// A fix that is newer than the saved settings follows its default.
		$all['auto_fix'] += self::defaults()['auto_fix'];
		if ( defined( 'GUARDNGIN_TEST_EMAIL' ) && is_email( GUARDNGIN_TEST_EMAIL ) ) {
			$all['test_email'] = GUARDNGIN_TEST_EMAIL;
		}
		return null === $key ? $all : ( isset( $all[ $key ] ) ? $all[ $key ] : null );
	}

	/**
	 * Clean and save. Keys that are not in $new keep their value.
	 *
	 * @param array $new New values.
	 * @return array Saved values.
	 */
	public static function save( array $new ) {
		$old   = get_option( self::OPTION, array() );
		$all   = array_merge( self::defaults(), is_array( $old ) ? $old : array() );
		$clean = array();
		foreach ( array( 'test_email', 'alert_email' ) as $k ) {
			$v           = isset( $new[ $k ] ) ? sanitize_email( trim( (string) $new[ $k ] ) ) : $all[ $k ];
			$clean[ $k ] = is_email( $v ) ? $v : '';
		}
		$s                 = isset( $new['schedule'] ) ? (string) $new['schedule'] : $all['schedule'];
		$clean['schedule'] = in_array( $s, array( 'off', 'weekly', 'monthly' ), true ) ? $s : 'monthly';
		$clean['auto_fix'] = array();
		foreach ( array_keys( self::defaults()['auto_fix'] ) as $id ) {
			$from                     = isset( $new['auto_fix'] ) && is_array( $new['auto_fix'] ) ? $new['auto_fix'] : (array) $all['auto_fix'] + self::defaults()['auto_fix'];
			$clean['auto_fix'][ $id ] = empty( $from[ $id ] ) ? 0 : 1;
		}
		$admins                   = isset( $new['approved_admins'] ) ? (array) $new['approved_admins'] : (array) $all['approved_admins'];
		$clean['approved_admins'] = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'login' ), $admins ) ) ) );
		$ignored                  = isset( $new['ignored'] ) ? (array) $new['ignored'] : (array) $all['ignored'];
		$clean['ignored']         = array_values( array_unique( array_filter( array_map( 'sanitize_key', $ignored ) ) ) );
		foreach ( array( 'auto_update', 'form_test', 'webp', 'shrink' ) as $k ) {
			$v           = isset( $new[ $k ] ) ? $new[ $k ] : $all[ $k ];
			$clean[ $k ] = empty( $v ) ? 0 : 1;
		}
		foreach ( array( 'test_phone', 'test_country' ) as $k ) {
			$v           = isset( $new[ $k ] ) && is_scalar( $new[ $k ] ) ? $new[ $k ] : $all[ $k ];
			$clean[ $k ] = substr( sanitize_text_field( (string) $v ), 0, 60 );
		}
		$clean['test_phone'] = '' === $clean['test_phone'] ? self::defaults()['test_phone'] : $clean['test_phone'];
		update_option( self::OPTION, $clean );
		return $clean;
	}

	/**
	 * Clean a user name without changing its letters.
	 *
	 * @param mixed $login User name.
	 * @return string
	 */
	private static function login( $login ) {
		return is_scalar( $login ) ? sanitize_user( trim( (string) $login ) ) : '';
	}
}
