<?php
/**
 * What GuardNgin remembers about this website. There is no settings page: nothing here can be switched off.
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
	 * Mailbox for the form tests of all websites. Empty = no form is tested by itself. The only place for it.
	 *
	 * The constant GUARDNGIN_TEST_EMAIL and an address that a website stored with version 1.0 or 1.1 come first.
	 */
	const TEST_EMAIL = '';

	/** The same on every website. A stored value of an older version does not count. */
	const FIXED = array(
		'form_test'    => 1,
		'test_phone'   => '0123456789',
		'test_country' => '',
		'webp'         => 1,
		'auto_fix'     => array( 'webp-rule' => 1 ),
	);

	/** Points that nobody can ignore. They have a button of their own, and a hacker could use the list to hide. */
	const FIRM = array( 'security-admins', 'hacked-changed', 'security-suspect' );

	/** Option: such a point that this website ignored with an older version => when it came back. */
	const BACK = 'guardngin_back';

	/**
	 * What is stored: the lists that a person fills on the dashboard, and the old address for the form tests.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'test_email'      => '',
			'approved_admins' => array(),
			'ignored'         => array(),
			'reasons'         => array(),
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
	 * All values, or one.
	 *
	 * @param string|null $key Name.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		$saved = get_option( self::OPTION, array() );
		$all   = array_merge( self::defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::defaults() ) : array() );
		foreach ( array( 'approved_admins', 'ignored', 'reasons' ) as $list ) {
			$all[ $list ] = is_array( $all[ $list ] ) ? $all[ $list ] : array();
		}
		foreach ( array( defined( 'GUARDNGIN_TEST_EMAIL' ) ? GUARDNGIN_TEST_EMAIL : '', $all['test_email'], self::TEST_EMAIL ) as $email ) {
			if ( is_email( $email ) ) {
				$all['test_email'] = $email;
				break;
			}
		}
		$all += self::FIXED;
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
		$email = isset( $new['test_email'] ) ? $new['test_email'] : $all['test_email'];
		$email = is_scalar( $email ) ? sanitize_email( trim( (string) $email ) ) : '';
		$clean = array( 'test_email' => is_email( $email ) ? $email : '' );

		$admins                   = isset( $new['approved_admins'] ) ? (array) $new['approved_admins'] : (array) $all['approved_admins'];
		$clean['approved_admins'] = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'login' ), $admins ) ) ) );
		$ignored                  = isset( $new['ignored'] ) ? (array) $new['ignored'] : (array) $all['ignored'];
		$clean['ignored']         = array_values( array_unique( array_diff( array_filter( array_map( 'sanitize_key', $ignored ) ), self::FIRM ) ) );
		// Point => why somebody ignores it. It goes together with the point.
		$reasons          = (array) ( isset( $new['reasons'] ) ? $new['reasons'] : $all['reasons'] );
		$clean['reasons'] = array_filter( array_map( 'sanitize_text_field', array_intersect_key( $reasons, array_flip( $clean['ignored'] ) ) ) );
		// lane connect: what was seen, see GuardNgin_Ignored.
		$was  = array_map( 'strval', array_filter( (array) $all['ignored'], 'is_scalar' ) );
		$kept = GuardNgin_Quiet::load( 'ignored' );
		$kept && GuardNgin_Ignored::add( array_diff( $clean['ignored'], $was ) );
		update_option( self::OPTION, $clean );
		$kept && GuardNgin_Ignored::drop( array_diff( $was, $clean['ignored'] ) );
		return $clean;
	}

	/**
	 * Is this a known administrator: in the list, and confirmed by a person? See GuardNgin_Watch::approved().
	 *
	 * @param string $login User name.
	 * @return bool
	 */
	public static function knows( $login ) {
		return in_array( strtolower( $login ), array_map( 'strtolower', GuardNgin_Watch::approved() ), true );
	}

	/**
	 * After an update: write the values again, without the settings that do not exist any more.
	 */
	public static function upgrade() {
		if ( is_array( get_option( self::OPTION ) ) ) {
			$back = array_intersect( self::get( 'ignored' ), self::FIRM );
			if ( $back ) {
				update_option( self::BACK, array_fill_keys( $back, time() ), false );
			}
			self::save( array() );
		}
	}

	/**
	 * Was this point ignored until a month ago or less? Then the dashboard says why it is back.
	 *
	 * @param string $id Point.
	 * @return bool
	 */
	public static function came_back( $id ) {
		$all = in_array( $id, self::FIRM, true ) ? get_option( self::BACK, array() ) : array();
		return isset( $all[ $id ] ) && (int) $all[ $id ] > time() - 30 * DAY_IN_SECONDS;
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
