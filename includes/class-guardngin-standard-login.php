<?php
/**
 * The login address: All-In-One Security takes it over from WPS Hide Login, so there is one plugin less to look after.
 *
 * The address stays the same, so nobody has to learn a new one. Both plugins together show no login page at all (tested with 5.5.1 and
 * 1.9.25), and none of them brings back the usual address. So the change is one single question to the database: PHP can be killed at any
 * moment, and one of the two shows the login page.
 *
 * The address is a small secret, so GuardNgin keeps only "same": the one that stands in the settings of WPS Hide Login, which stay.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-standard-aios.php';

/**
 * Class GuardNgin_Standard_Login
 */
class GuardNgin_Standard_Login extends GuardNgin_Standard_Profile {

	/** Main file of the old plugin, its option with the address, and the one with the page for everybody who opens wp-admin without a login. */
	const OLD     = 'wps-hide-login/wps-hide-login.php';
	const ADDRESS = 'whl_page';
	const PAGE    = 'whl_redirect_admin';

	/** The settings of All-In-One Security for that page. */
	const REDIRECT = 'enable_rename_login_redirect';
	const TO       = 'rename_login_redirect_slug';

	/** So often it is tried when somebody else saves something in the same moment. */
	const TRIES = 3;

	/** @return string */
	public static function name() {
		return 'the login page';
	}

	/** @return string */
	public static function title() {
		return 'Move the login address from WPS Hide Login to All-In-One Security';
	}

	/** @return array */
	public static function point() {
		return array( 'Two plugins can hide the login page, and one is enough', 'All-In-One Security takes the login address of WPS Hide Login. The address stays the same, so nobody notices it. GuardNgin switches WPS Hide Login off, tests the login page, and goes back when something is not as before.' );
	}

	/**
	 * Is there something to move? After the move there is nothing to say about it.
	 *
	 * @return bool
	 */
	public static function here() {
		return GuardNgin_Tools::active( self::OLD );
	}

	/** @return string */
	public static function part() {
		return 'security:aios';
	}

	/** @return string */
	public static function ready() {
		$why = GuardNgin_Standard_Aios::ready();
		return $why ? $why : ( is_multisite() ? 'In a network of websites a person moves the login address.' : '' );
	}

	/** Lane aios-list. */
	public static function prepare() {
		GuardNgin_Standard_Aios::fill();
	}

	/**
	 * The last part of the login address, as WPS Hide Login has it.
	 *
	 * @return string
	 */
	private static function address() {
		$is = (string) GuardNgin_Lock::fresh( self::ADDRESS, '' );
		return '' === $is ? 'login' : $is;
	}

	/**
	 * What All-In-One Security needs to show the same page as WPS Hide Login: it puts this behind the address of the website.
	 *
	 * @return string
	 */
	private static function page() {
		$is    = (string) GuardNgin_Lock::fresh( self::PAGE, '' );
		$is    = $is ? $is : '404'; // As the plugin does it: a page that is not there.
		$links = (string) get_option( 'permalink_structure' );
		return $links ? $is . ( '/' === substr( $links, -1 ) ? '/' : '' ) : '?' . $is;
	}

	/**
	 * Why can All-In-One Security not show the same page to somebody who opens wp-admin without a login?
	 *
	 * @return string Empty = it can.
	 */
	private static function less() {
		$all = GuardNgin_Lock::fresh( GuardNgin_Standard_Aios::OPTION );
		// lane aios-list: a list that is too short is filled right before the work, see prepare(). It says nothing about the version.
		if ( ( ! is_array( $all ) || ! array_key_exists( GuardNgin_Standard_Aios::START . self::REDIRECT, $all ) ) && ! GuardNgin_Standard_Aios::can_fill() ) {
			return 'This version of All-In-One Security has no setting for that page.';
		}
		if ( 'other' === self::read( array( 'redirect' ) )['redirect'] ) {
			return 'All-In-One Security has another page set for that.';
		}
		return preg_match( '~^\??[a-z0-9_-]+/?$~i', self::page() ) && 'wp-admin' !== trim( self::page(), '?/' ) ? '' : 'All-In-One Security does not take the letters of that page.';
	}

	/**
	 * What somebody without a login gets at wp-admin must be the same before and after. Not when a person has clicked, who knows that
	 * it will be another one.
	 *
	 * @return array Addresses.
	 */
	public static function pages() {
		return self::less() ? array() : array( admin_url() );
	}

	/**
	 * Why can All-In-One Security not take over this address?
	 *
	 * @return string
	 */
	private static function against() {
		$own = GuardNgin_Standard_Aios::read( array( 'enable_rename_login_page', 'login_page_slug', 'enable_whitelisting', 'enable_brute_force_attack_prevention' ) );
		if ( $own['enable_rename_login_page'] && $own['login_page_slug'] !== self::address() ) {
			return 'All-In-One Security has another login address than WPS Hide Login. Ask which one people use. Set that one in All-In-One Security, then switch WPS Hide Login off.';
		}
		if ( $own['enable_whitelisting'] || $own['enable_brute_force_attack_prevention'] ) {
			// They would begin to count at this address, and lock out people who can log in today.
			return 'All-In-One Security lets only some people log in (allow list, or a secret word in the address). After the move that would count at this address too, and somebody could be locked out.';
		}
		return preg_match( '~^[a-z0-9_-]+$~i', self::address() ) && 'wp-admin' !== self::address() ? '' : 'All-In-One Security does not take the letters of this login address.';
	}

	/** @return array */
	public static function settings() {
		$why  = self::against();
		$less = $why ? '' : self::less();
		$kind = $why ? array( 'kind' => 'show' ) : ( $less ? array( 'kind' => 'click', 'more' => 'anyway' ) : array( 'kind' => 'safe' ) );
		$say  = static function ( $is ) {
			return '' === $is ? 'not set' : ( 'same' === $is ? 'the one of WPS Hide Login' : 'another one' );
		};
		$out  = array(
			'address'  => $kind + array( 'step' => 'move', 'words' => 'the login address in All-In-One Security', 'why' => $why ? $why : 'The address stays the same.', 'want' => 'same', 'say' => $say ),
			'redirect' => $kind + array( 'step' => 'move', 'words' => 'the page for visitors who open wp-admin without a login', 'why' => 'It stays the same, too.', 'want' => 'same', 'say' => $say ),
			'old'      => $kind + array( 'step' => 'move', 'words' => 'the plugin WPS Hide Login', 'why' => $why ? 'It must stay on until then.' : ( $less ? $less : 'All-In-One Security does the same.' ), 'want' => '' ),
		);
		if ( $why || $less ) {
			unset( $out['redirect'] );
		}
		return $out;
	}

	/** @return array */
	public static function buttons() {
		return array(
			'anyway' => array(
				'title' => 'Move the login address, and let All-In-One Security choose what visitors see at wp-admin',
				'says'  => 'Two plugins can hide the login page, but they do not do the same at wp-admin',
				'why'   => 'The login address stays the same. But WPS Hide Login sends everybody who opens wp-admin without a login to a page of this website, and here All-In-One Security cannot take that over. After the click such a visitor gets the page that is set in All-In-One Security, or its sentence "You do not have permission to access this page". When customers use that way to their login, do not click.',
			),
		);
	}

	/**
	 * Read settings, only as "same" (as in WPS Hide Login), "other" or nothing.
	 *
	 * @param array $names Names.
	 * @return array
	 */
	public static function read( $names ) {
		$own = GuardNgin_Standard_Aios::read( array( 'enable_rename_login_page', 'login_page_slug', self::REDIRECT, self::TO ) );
		$is  = static function ( $on, $value, $same ) use ( $own ) {
			return null === $own[ $on ] ? null : ( $own[ $on ] ? ( (string) $own[ $value ] === $same ? 'same' : 'other' ) : '' );
		};
		GuardNgin_Lock::fresh( 'active_plugins' );
		$all = array(
			'address'  => $is( 'enable_rename_login_page', 'login_page_slug', self::address() ),
			'redirect' => $is( self::REDIRECT, self::TO, self::page() ),
			'old'      => GuardNgin_Tools::active( self::OLD ) ? '1' : '',
		);
		return array_intersect_key( $all, array_flip( $names ) );
	}

	/**
	 * Write settings, both options at once. Only when both are still as they were read: else somebody has saved something in between, and
	 * it is tried again with that.
	 *
	 * @param array $values Name => value.
	 * @throws RuntimeException When the old plugin is gone, or the database refuses it.
	 */
	public static function write( $values ) {
		global $wpdb, $aio_wp_security;
		$own = GuardNgin_Standard_Aios::OPTION;
		for ( $try = 1, $is = 0; ! $is && $try <= self::TRIES; $try++ ) {
			$was = array();
			foreach ( array( 'active_plugins', $own ) as $name ) {
				$was[ $name ] = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", $name ) );
			}
			$on  = maybe_unserialize( $was['active_plugins'] );
			$all = maybe_unserialize( $was[ $own ] );
			if ( ! is_array( $on ) || ! is_array( $all ) ) {
				throw new RuntimeException( 'The settings could not be read.' );
			}
			$new = self::changed( $on, $all, $values );
			if ( array( $on, $all ) === $new ) {
				$is = 1;
				break;
			}
			// The inner question has a name of its own: without that MySQL does not read from the table that it changes.
			$is = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = CASE option_name WHEN 'active_plugins' THEN %s ELSE %s END WHERE option_name IN ( 'active_plugins', %s ) AND 2 = ( SELECT n FROM ( SELECT COUNT(*) AS n FROM {$wpdb->options} WHERE ( option_name = 'active_plugins' AND option_value = %s ) OR ( option_name = %s AND option_value = %s ) ) AS guardngin )", maybe_serialize( $new[0] ), maybe_serialize( $new[1] ), $own, $was['active_plugins'], $own, $was[ $own ] ) );
		}
		foreach ( array( 'alloptions', 'active_plugins', $own ) as $name ) {
			wp_cache_delete( $name, 'options' );
		}
		$aio_wp_security->configs->load_config();
		if ( ! $is ) {
			throw new RuntimeException( false === $is ? 'The database refused the change.' : 'Somebody else changed the plugins or the settings of All-In-One Security in the same moment.' );
		}
		if ( isset( $values['old'] ) ) {
			// Past the functions of WordPress: without this the watch would call it a change from outside, a sign of a break-in.
			$values['old'] ? GuardNgin_Watch::plugin_on( self::OLD ) : GuardNgin_Watch::plugin_off( self::OLD );
		}
	}

	/**
	 * Both options with the new values in them.
	 *
	 * @param array $on     Active plugins.
	 * @param array $all    Settings of All-In-One Security.
	 * @param array $values See write().
	 * @return array Both.
	 * @throws RuntimeException When there would be no login page.
	 */
	private static function changed( $on, $all, $values ) {
		$to = static function ( $name, $switch, $value, $same ) use ( &$all, $values ) {
			if ( isset( $values[ $name ] ) ) {
				if ( ! in_array( $values[ $name ], array( '', 'same' ), true ) ) {
					throw new RuntimeException( 'GuardNgin does not keep login addresses, so it cannot put back another one.' );
				}
				$all[ GuardNgin_Standard_Aios::START . $switch ] = $values[ $name ] ? '1' : '';
				$all[ GuardNgin_Standard_Aios::START . $value ]  = $values[ $name ] ? $same : '';
			}
		};
		$to( 'address', 'enable_rename_login_page', 'login_page_slug', self::address() );
		$to( 'redirect', self::REDIRECT, self::TO, self::page() );
		if ( isset( $values['old'] ) ) {
			if ( $values['old'] && ! empty( $all[ GuardNgin_Standard_Aios::START . 'enable_rename_login_page' ] ) ) {
				throw new RuntimeException( 'All-In-One Security has another login address now. With WPS Hide Login beside it nobody could log in.' );
			}
			$on = array_values( array_diff( $on, array( self::OLD ) ) );
			if ( $values['old'] ) {
				if ( ! file_exists( WP_PLUGIN_DIR . '/' . self::OLD ) ) {
					throw new RuntimeException( 'WPS Hide Login is not installed any more.' );
				}
				$on[] = self::OLD;
				sort( $on );
			}
		}
		return array( $on, $all );
	}

	/**
	 * The login page that people open.
	 *
	 * @return string
	 */
	public static function url( $slug = '' ) {
		$slug = '' === $slug ? self::address() : $slug;
		return get_option( 'permalink_structure' ) ? home_url( user_trailingslashit( '/' . $slug ) ) : home_url( '/?' . $slug );
	}

	/**
	 * WP Rocket leaves out the address of WPS Hide Login only when its own config file knows it, so there can be a saved copy of the login
	 * page. That one would still answer after the move, and refuse everybody. A new one is not saved then, see GuardNgin_Standard_Timer::login().
	 *
	 * @param array $names Names.
	 */
	public static function after( $names ) {
		if ( function_exists( 'rocket_clean_files' ) ) {
			rocket_clean_files( array( self::url() ) );
		}
	}

	/**
	 * The login address with the form that sends to itself, and no login form at the usual address of WordPress. Asked twice without
	 * anything behind it: the second answer can come from a page cache, and a saved login page refuses everybody.
	 *
	 * @param array $names Names.
	 * @param array $new   Name => value.
	 * @return bool|string|null
	 */
	public static function test( $names, $new ) {
		return self::works( self::address() );
	}

	/**
	 * See test(). Also for a login address that All-In-One Security had before, see GuardNgin_Return_Work.
	 *
	 * @param string $slug Last part of the login address.
	 * @return bool|string|null
	 */
	public static function works( $slug ) {
		$url = self::url( $slug );
		foreach ( array( 1, 2 ) as $time ) {
			$r = GuardNgin_Tools::get( $url, array( 'own_time' => true /* join 160 */, 'timeout' => GuardNgin_Pace::is_slow() ? GuardNgin_Pace::need() : 8, 'redirection' => 2 ) );
			if ( ! $r['code'] ) {
				return null;
			}
			if ( 200 !== $r['code'] || ! preg_match( '~<form[^>]*\sid=.loginform.[^>]*>~i', $r['body'], $form ) ) {
				return 'The login address does not show the login page.';
			}
			if ( ! preg_match( '~\saction=(["\'])(.*?)\1~i', $form[0], $to ) || false === strpos( html_entity_decode( $to[2] ), $slug ) ) {
				return 'The login page sends the password to another address.';
			}
		}
		$cookie = isset( $r['headers']['set-cookie'] ) ? implode( ' ', (array) $r['headers']['set-cookie'] ) : '';
		if ( false === strpos( $cookie, 'wordpress_test_cookie' ) ) {
			return 'A page cache saves the login page, and nobody can log in with a saved one. Leave the login address out of the page cache first.';
		}
		$r = GuardNgin_Tools::get( add_query_arg( 'guardngin', (string) wp_rand( 1000, 99999999 ), untrailingslashit( (string) get_option( 'siteurl' ) ) . '/wp-login.php' ), array( 'own_time' => true /* join 160 */, 'timeout' => GuardNgin_Pace::is_slow() ? GuardNgin_Pace::need() : 8, 'redirection' => 0 ) );
		return $r['code'] ? ( false === strpos( $r['body'], 'loginform' ) ? true : 'The usual login address of WordPress shows the login page again.' ) : null;
	}
}
