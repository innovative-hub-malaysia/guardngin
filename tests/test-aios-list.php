<?php
/**
 * Lane aios-list: All-In-One Security keeps its whole list of settings when GuardNgin switches it on, and a list that got lost is filled.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard-aios.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard-login.php';

if ( ! class_exists( 'AIOWPSecurity_Utility_Htaccess' ) ) {
	class AIOWPSecurity_Utility_Htaccess {
		public static function getrules() {
			return '';
		}
	}
}

/** Its settings, as the plugin does it: read once, and saved as a whole. */
class Ali_Configs {
	public $configs = array();
	public function load_config() {
		$all           = get_option( 'aio_wp_security_configs' );
		$this->configs = is_array( $all ) ? $all : array();
	}
	public function add_value( $name, $value ) {
		$this->configs += array( $name => $value );
	}
	public function save_config() {
		return update_option( 'aio_wp_security_configs', $this->configs );
	}
}
class AIOWPSecurity_Configure_Settings {
	public static $ran = array();
	/** Somebody saves something after the plugin has read its list. */
	public static $between = null;
	public static function add_option_values( $activating ) {
		self::$ran[] = $activating;
		$own         = $GLOBALS['aio_wp_security']->configs;
		$own->load_config();
		self::$between && call_user_func( self::$between );
		foreach ( array( 'enable_debug' => '', 'enable_rename_login_page' => '', 'login_page_slug' => '', 'enable_rename_login_redirect' => '', 'rename_login_redirect_slug' => '', 'enable_login_lockdown' => '', 'max_login_attempts' => '3' ) as $name => $value ) {
			$own->add_value( 'aiowps_' . $name, $value );
		}
		$own->save_config();
	}
}
class AIOWPSecurity_Installer {
	public static $ran = 0;
	public static function run_installer( $activating = false ) {
		if ( empty( $GLOBALS['ali'] ) ) {
			return; // Another part of the tests, with a plugin of its own.
		}
		self::$ran++;
		same( 'set-up: nobody sees it active yet', false, in_array( GuardNgin_Standard_Aios::PLUGIN, get_option( 'active_plugins' ), true ) );
		AIOWPSecurity_Configure_Settings::add_option_values( $activating );
		update_option( 'aiowpsec_db_version', AIO_WP_SECURITY_DB_VERSION );
	}
}
defined( 'AIO_WP_SECURITY_DB_VERSION' ) || define( 'AIO_WP_SECURITY_DB_VERSION', '2.1.5' );
defined( 'AIO_WP_SECURITY_PATH' ) || define( 'AIO_WP_SECURITY_PATH', ABSPATH . 'wp-content/plugins/all-in-one-wp-security-and-firewall' );

/**
 * A website.
 *
 * @param array|null $own     Settings. Null = no list.
 * @param string     $version The one of the last set-up.
 * @param bool       $on      Is it active?
 */
function ali_site( $own, $version = '2.1.5', $on = true ) {
	$GLOBALS['ali']     = true;
	$GLOBALS['options'] = array( 'active_plugins' => $on ? array( GuardNgin_Standard_Aios::PLUGIN, 'wps-hide-login/wps-hide-login.php' ) : array( 'wps-hide-login/wps-hide-login.php' ), 'whl_page' => 'studio-door', 'whl_redirect_admin' => '404', 'permalink_structure' => '/%postname%/' );
	null === $own || $GLOBALS['options']['aio_wp_security_configs'] = $own;
	$version && $GLOBALS['options']['aiowpsec_db_version'] = $version;
	$GLOBALS['hooks']                          = array();
	$GLOBALS['stub_multisite']                 = false;
	$GLOBALS['main_site']                      = true;
	$GLOBALS['aio_wp_security']                = (object) array( 'configs' => new Ali_Configs() );
	AIOWPSecurity_Configure_Settings::$ran     = array();
	AIOWPSecurity_Configure_Settings::$between = null;
	AIOWPSecurity_Installer::$ran              = 0;
	$p = new ReflectionProperty( 'GuardNgin_Standard_Aios', 'short' );
	PHP_VERSION_ID < 80100 && $p->setAccessible( true );
	$p->setValue( null, false );
}
/** The list of now. */
function ali_list() {
	return get_option( 'aio_wp_security_configs' );
}
/** Why must a person decide about the login address? */
function ali_less() {
	$m = new ReflectionMethod( 'GuardNgin_Standard_Login', 'less' );
	PHP_VERSION_ID < 80100 && $m->setAccessible( true );
	return $m->invoke( null );
}

$lost = array( 'aiowps_enable_login_lockdown' => '1', 'aiowps_max_login_attempts' => '5', 'aiowps_converted_http_authentication_password' => '1' );

// It is switched on without its hooks.
ali_site( null, '', false );
GuardNgin_Standard_Aios::arrive( false );
update_option( 'active_plugins', array( 'contact-form-7/wp-contact-form-7.php' ) );
same( 'set-up: not for another plugin', 0, AIOWPSecurity_Installer::$ran );
update_option( 'active_plugins', array( GuardNgin_Standard_Aios::PLUGIN ) );
same( 'set-up: once, and the list is full', array( 1, 7, '2.1.5' ), array( AIOWPSecurity_Installer::$ran, count( ali_list() ), get_option( 'aiowpsec_db_version' ) ) );
same( 'set-up: then it is active', array( GuardNgin_Standard_Aios::PLUGIN ), get_option( 'active_plugins' ) );
update_option( 'active_plugins', array( GuardNgin_Standard_Aios::PLUGIN, 'x/x.php' ) );
same( 'set-up: not again', 1, AIOWPSecurity_Installer::$ran );

ali_site( array( 'aiowps_enable_debug' => '1', 'aiowps_enable_rename_login_page' => '1' ), '2.1.5', false );
GuardNgin_Standard_Aios::arrive( false );
update_option( 'active_plugins', array( GuardNgin_Standard_Aios::PLUGIN ) );
same( 'set-up: it was here before, and nothing is missing', array( 0, array(), 2 ), array( AIOWPSecurity_Installer::$ran, AIOWPSecurity_Configure_Settings::$ran, count( ali_list() ) ) );

ali_site( null, '', false );
GuardNgin_Standard_Aios::arrive( false );
GuardNgin_Standard_Aios::arrive( true );
update_option( 'active_plugins', array( GuardNgin_Standard_Aios::PLUGIN ) );
same( 'set-up: only while GuardNgin switches it on', 0, AIOWPSecurity_Installer::$ran );

ali_site( null, '', false );
$GLOBALS['stub_multisite'] = true;
GuardNgin_Standard_Aios::arrive( false );
update_option( 'active_plugins', array( GuardNgin_Standard_Aios::PLUGIN ) );
same( 'set-up: a network does it itself', 0, AIOWPSecurity_Installer::$ran );

// A website that has lost its list.
ali_site( $lost );
same( 'lost: no reason to ask a person about the login address', '', ali_less() );
same( 'lost: looking changes nothing', array( $lost, array() ), array( ali_list(), AIOWPSecurity_Configure_Settings::$ran ) );
GuardNgin_Standard_Login::prepare();
same( 'lost: full before the login address moves', array( 8, array( false ) ), array( count( ali_list() ), AIOWPSecurity_Configure_Settings::$ran ) );
same( 'lost: what was set stays', $lost, array_intersect_key( ali_list(), $lost ) );
same( 'lost: the plugin knows it in this request', ali_list(), $GLOBALS['aio_wp_security']->configs->configs );
same( 'lost: still no reason to ask', '', ali_less() );
GuardNgin_Standard_Login::prepare();
same( 'lost: once', 1, count( AIOWPSecurity_Configure_Settings::$ran ) );
same( 'lost: no filter stays', false, (bool) array_filter( (array) ( $GLOBALS['hooks']['pre_update_option_aio_wp_security_configs'] ?? array() ) ) );

ali_site( $lost );
AIOWPSecurity_Configure_Settings::$between = static function () use ( $lost ) {
	$GLOBALS['options']['aio_wp_security_configs'] = array( 'aiowps_max_login_attempts' => '9', 'aiowps_login_page_slug' => 'door' ) + $lost;
};
GuardNgin_Standard_Aios::fill();
same( 'lost: what somebody saves in the same moment stays', array( '9', 'door', true ), array( ali_list()['aiowps_max_login_attempts'], ali_list()['aiowps_login_page_slug'], isset( ali_list()['aiowps_enable_debug'] ) ) );

// Nothing to do, or not possible.
$full = array( 'aiowps_enable_debug' => '', 'aiowps_enable_rename_login_page' => '', 'aiowps_enable_rename_login_redirect' => '' );
ali_site( $full );
GuardNgin_Standard_Aios::fill();
same( 'full: nothing happens', array( $full, array() ), array( ali_list(), AIOWPSecurity_Configure_Settings::$ran ) );
ali_site( $lost, '2.1.4' );
GuardNgin_Standard_Aios::fill();
same( 'its own set-up is still to come: nothing happens', array( $lost, array() ), array( ali_list(), AIOWPSecurity_Configure_Settings::$ran ) );
same( 'and then a person is asked, as before', 'This version of All-In-One Security has no setting for that page.', ali_less() );
ali_site( $lost );
$GLOBALS['aio_wp_security'] = null;
GuardNgin_Standard_Aios::fill();
same( 'it did not start in this request: nothing happens', $lost, ali_list() );
ali_site( $lost );
AIOWPSecurity_Configure_Settings::$between = static function () {
	throw new RuntimeException( 'stopped' );
};
GuardNgin_Standard_Aios::fill();
same( 'it stops with an error: the list stays', $lost, ali_list() );
same( 'and GuardNgin does not count on it', 'This version of All-In-One Security has no setting for that page.', ali_less() );

ali_site( null );
$GLOBALS['hooks'] = array();
unset( $GLOBALS['aio_wp_security'], $GLOBALS['ali'] );
