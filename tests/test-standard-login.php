<?php
/**
 * Tests of the move of the login address from WPS Hide Login to All-In-One Security, and of its early firewall.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard-login.php';

if ( ! function_exists( 'wp_login_url' ) ) {
	function wp_login_url() {
		return 'https://example.test/wp-login.php';
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts() {
		return array();
	}
}
if ( ! function_exists( 'user_trailingslashit' ) ) {
	function user_trailingslashit( $t ) {
		return rtrim( $t, '/' ) . '/';
	}
}
if ( ! class_exists( 'AIOWPSecurity_Utility_Htaccess' ) ) {
	class AIOWPSecurity_Utility_Htaccess {
		public static function getrules() {
			return '';
		}
	}
}

/** The settings of All-In-One Security. */
class Slo_Configs {
	public function load_config() {}
}

/** The database, with the one question that changes two options. */
class Slo_Db extends Fake_Db {
	public $asked = 0;
	public function query( $q ) {
		if ( is_array( $q ) && 0 === strpos( $q[0], "UPDATE wp_options SET option_value = CASE option_name WHEN 'active_plugins'" ) ) {
			$this->asked++;
			if ( $GLOBALS['slo_refuse'] ) {
				return false;
			}
			if ( $GLOBALS['slo_between'] ) {
				call_user_func( $GLOBALS['slo_between'] ); // Somebody saves something in this moment.
				$GLOBALS['slo_between'] = null;
			}
			if ( $GLOBALS['options']['active_plugins'] !== $q[1][3] || $GLOBALS['options'][ $q[1][4] ] !== $q[1][5] ) {
				return 0;
			}
			$GLOBALS['options']['active_plugins'] = $q[1][0];
			$GLOBALS['options'][ $q[1][2] ]       = $q[1][1];
			return 2;
		}
		return parent::query( $q );
	}
	public function get_var( $q ) {
		return is_array( $q ) && 'aio_wp_security_configs' === $q[1][0] ? $GLOBALS['options'][ $q[1][0] ] : parent::get_var( $q );
	}
}

const SLO_AIOS = 'all-in-one-wp-security-and-firewall/wp-security.php';
const SLO_OLD  = 'wps-hide-login/wps-hide-login.php';

/**
 * A website with both plugins, that answers as the real ones did in the trial.
 *
 * @param array $own  Settings of All-In-One Security, without the start of the names.
 * @param array $more Other options.
 */
function slo_site( $own = array(), $more = array() ) {
	$all = array();
	foreach ( $own as $name => $value ) {
		$all[ 'aiowps_' . $name ] = $value;
	}
	$GLOBALS['options']         = $more + array( 'active_plugins' => array( SLO_AIOS, 'contact-form-7/wp-contact-form-7.php', SLO_OLD ), 'aio_wp_security_configs' => $all + array( 'aiowps_enable_rename_login_page' => '', 'aiowps_login_page_slug' => '', 'aiowps_enable_rename_login_redirect' => '', 'aiowps_rename_login_redirect_slug' => '' ), 'whl_page' => 'shop-door', 'permalink_structure' => '/%postname%/', 'siteurl' => 'https://www.example.com' );
	$GLOBALS['wpdb']            = new Slo_Db();
	$GLOBALS['cron']            = array();
	$GLOBALS['hooks']           = array();
	$GLOBALS['slo_refuse']      = false;
	$GLOBALS['slo_between']     = null;
	$GLOBALS['slo_saved']       = false; // A page cache keeps the login page.
	$GLOBALS['slo_deaf']        = false; // All-In-One Security does not show it.
	$GLOBALS['stub_multisite']  = false;
	$GLOBALS['main_site']       = true;
	$GLOBALS['aio_wp_security'] = (object) array( 'configs' => new Slo_Configs() );
	GuardNgin_Standard::$more   = array();
	is_dir( WP_PLUGIN_DIR . '/wps-hide-login' ) || mkdir( WP_PLUGIN_DIR . '/wps-hide-login', 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/' . SLO_OLD, '<?php' );
	$GLOBALS['server'] = static function ( $url ) {
		$door = slo_door();
		$path = trim( (string) parse_url( $url, PHP_URL_PATH ), '/' );
		if ( '' !== $door && $door === $path ) {
			$GLOBALS['slo_count'] = isset( $GLOBALS['slo_count'] ) ? $GLOBALS['slo_count'] + 1 : 1;
			$cookie = $GLOBALS['slo_saved'] && slo_on() === 'new' ? array() : array( 'set-cookie' => 'wordpress_test_cookie=WP%20Cookie%20check; path=/' );
			return array( 'code' => 200, 'headers' => $cookie, 'body' => '<html><title>Log In</title><form name="loginform" id="loginform" action="https://www.example.com/' . $door . '/" method="post"></form></html>' );
		}
		if ( 'wp-admin' === $path ) {
			// Without a login. WordPress has followed the redirect.
			$to = slo_page();
			return array( 'code' => 0 === strpos( $to, '404' ) ? 404 : ( '' === $to ? 403 : 200 ), 'headers' => array(), 'body' => '<html><title>' . ( '' === $to ? 'No permission' : 'Page ' . $to ) . '</title></html>' );
		}
		if ( 'wp-login.php' === $path && 'example.test' !== parse_url( $url, PHP_URL_HOST ) ) {
			return 'none' === slo_on() ? array( 'code' => 200, 'headers' => array(), 'body' => '<form id="loginform"></form>' ) : array( 'code' => 404, 'headers' => array(), 'body' => '<html></html>' );
		}
		return array( 'code' => 200, 'headers' => array(), 'body' => '<html><title>Shop</title></html>' );
	};
}

/** Which of the two hides the login page? Both together show none, as the real ones do. @return string */
function slo_on() {
	$old = in_array( SLO_OLD, (array) get_option( 'active_plugins' ), true );
	$new = ! empty( get_option( 'aio_wp_security_configs' )['aiowps_enable_rename_login_page'] );
	return $old ? ( $new ? 'both' : 'old' ) : ( $new ? 'new' : 'none' );
}

/** Address of the login page now. @return string */
function slo_door() {
	$is = slo_on();
	return 'old' === $is ? get_option( 'whl_page', 'login' ) : ( 'new' === $is && ! $GLOBALS['slo_deaf'] ? get_option( 'aio_wp_security_configs' )['aiowps_login_page_slug'] : '' );
}
/** Page that somebody without a login gets at wp-admin, behind the address of the website. Empty = an error of the plugin. @return string */
function slo_page() {
	if ( 'new' !== slo_on() ) {
		$is = get_option( 'whl_redirect_admin' );
		return ( $is ? $is : '404' ) . ( '/' === substr( get_option( 'permalink_structure' ), -1 ) ? '/' : '' ); // As the plugin does it.
	}
	$own = get_option( 'aio_wp_security_configs' );
	return '1' === ( $own['aiowps_enable_rename_login_redirect'] ?? '' ) ? $own['aiowps_rename_login_redirect_slug'] : '';
}
/** Everything that GuardNgin keeps. @return string */
function slo_kept() {
	$all = array();
	foreach ( $GLOBALS['options'] as $name => $value ) {
		0 === strpos( $name, 'guardngin' ) && $all[ $name ] = $value;
	}
	return serialize( $all );
}
function slo_points() {
	return array_column( GuardNgin_Standard::points( 'login' ), 'status', 'id' );
}

group( 'login: the address moves', static function () {
	slo_site( array( 'enable_login_lockdown' => '1' ) );
	same( 'it does it by itself, also in the settings of somebody', array( 'standard-login' => 'fix' ), slo_points() );
	$r = GuardNgin_Fixes::apply( 'standard-login', 'automatic' );
	same( 'the same address, from the other plugin', array( true, 'new', 'shop-door' ), array( $r['ok'], slo_on(), slo_door() ) );
	same( 'with one question to the database', 1, $GLOBALS['wpdb']->asked );
	same( 'the other settings and plugins stay', array( '1', array( SLO_AIOS, 'contact-form-7/wp-contact-form-7.php' ) ), array( get_option( 'aio_wp_security_configs' )['aiowps_enable_login_lockdown'], get_option( 'active_plugins' ) ) );
	same( 'the watch for break-ins knows who switched it off', true, in_array( 'watch-plugin-off', array_column( GuardNgin_Events::all(), 'id' ), true ) );
	same( 'the address is not in History, and not in anything that GuardNgin keeps', array( false, false ), array( strpos( $r['message'], 'shop-door' ), strpos( slo_kept(), 'shop-door' ) ) );
	same( 'who opens wp-admin without a login gets the same page as before', '404/', slo_page() );
	$r = GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'Undo: the old plugin shows it again', array( true, 'old', 'shop-door' ), array( $r['ok'], slo_on(), slo_door() ) );
	same( 'the page for wp-admin too, and nothing is kept now either', array( '404/', '', false ), array( slo_page(), get_option( 'aio_wp_security_configs' )['aiowps_enable_rename_login_redirect'], strpos( slo_kept(), 'shop-door' ) ) );
	same( 'the watch knows that it is on again', true, in_array( 'watch-plugin-on', array_column( GuardNgin_Events::all(), 'id' ), true ) );
	same( 'and GuardNgin leaves it so', array( 'standard-login-other' => 'info' ), slo_points() );
} );

group( 'login: the page for visitors who open wp-admin', static function () {
	slo_site( array(), array( 'whl_redirect_admin' => 'members' ) );
	$r = GuardNgin_Fixes::apply( 'standard-login', 'automatic' );
	same( 'a page of the website moves with it', array( true, 'new', 'members/' ), array( $r['ok'], slo_on(), slo_page() ) );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'Undo', array( 'old', 'members/', '' ), array( slo_on(), slo_page(), get_option( 'aio_wp_security_configs' )['aiowps_rename_login_redirect_slug'] ) );
	slo_site( array(), array( 'whl_redirect_admin' => 'members', 'permalink_structure' => '/%postname%' ) );
	GuardNgin_Fixes::apply( 'standard-login', 'automatic' );
	same( 'this website has no slash at the end', 'members', get_option( 'aio_wp_security_configs' )['aiowps_rename_login_redirect_slug'] );
	slo_site( array(), array( 'permalink_structure' => '' ) );
	$old = GuardNgin_Standard_Login::settings()['redirect'];
	GuardNgin_Standard_Login::write( array( 'redirect' => $old['want'] ) );
	same( 'nor nice addresses', '?404', get_option( 'aio_wp_security_configs' )['aiowps_rename_login_redirect_slug'] );

	foreach ( array(
		'an older version cannot do it'  => array( array( 'enable_rename_login_redirect' => null ), array( 'whl_redirect_admin' => 'members' ) ),
		'another page is set there'      => array( array( 'enable_rename_login_redirect' => '1', 'rename_login_redirect_slug' => 'staff/' ), array( 'whl_redirect_admin' => 'members' ) ),
		'letters that it would not keep' => array( array(), array( 'whl_redirect_admin' => '%e4%bc%9a%e5%91%98' ) ),
	) as $words => $site ) {
		slo_site( ...$site );
		if ( array_key_exists( 'enable_rename_login_redirect', $site[0] ) && null === $site[0]['enable_rename_login_redirect'] ) {
			unset( $GLOBALS['options']['aio_wp_security_configs']['aiowps_enable_rename_login_redirect'] );
		}
		$i = GuardNgin_Standard::points( 'login' )[0];
		same( $words . ': a person decides, and reads what changes', array( 'standard-login-anyway', 'ask', 'standard-login-anyway', 'team', 1 ), array( $i['id'], $i['status'], $i['fix'], $i['who'], preg_match( '~wp-admin without a login~', $i['confirm'] ) ) );
		GuardNgin_Fixes::apply( 'standard-login', 'automatic' );
		same( $words . ': not by itself', 'old', slo_on() );
		$r = GuardNgin_Fixes::apply( 'standard-login-anyway', 'Robin' );
		same( $words . ': the click moves the address, and leaves the page of the other plugin alone', array( true, 'new', 'shop-door', isset( $site[0]['rename_login_redirect_slug'] ) ? 'staff/' : '' ), array( $r['ok'], slo_on(), slo_door(), slo_page() ) );
	}
} );

group( 'login: somebody else is at work in the same moment', static function () {
	slo_site();
	$GLOBALS['slo_between'] = static function () {
		$GLOBALS['options']['active_plugins'][] = 'new/new.php';
		$GLOBALS['options']['aio_wp_security_configs']['aiowps_max_login_attempts'] = '7';
	};
	$r = GuardNgin_Fixes::apply( 'standard-login', 'automatic' );
	same( 'what they change stays', array( true, 'new', true, '7', 2 ), array( $r['ok'], slo_on(), in_array( 'new/new.php', get_option( 'active_plugins' ), true ), get_option( 'aio_wp_security_configs' )['aiowps_max_login_attempts'], $GLOBALS['wpdb']->asked ) );
	$GLOBALS['options']['aio_wp_security_configs']['aiowps_login_page_slug'] = 'new-door';
	$r = GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'a person chose another address since: with both plugins on there would be no login page at all', array( false, 'new', 'new-door' ), array( $r['ok'], slo_on(), slo_door() ) );
} );

group( 'login: it goes back by itself', static function () {
	slo_site();
	$GLOBALS['slo_deaf'] = true;
	$r = GuardNgin_Fixes::apply( 'standard-login', 'automatic' );
	same( 'the other plugin shows no login page', array( false, 'old', 'shop-door' ), array( $r['ok'], slo_on(), slo_door() ) );
	slo_site();
	$GLOBALS['slo_saved'] = true;
	$r = GuardNgin_Fixes::apply( 'standard-login', 'automatic' );
	same( 'a page cache keeps the login page', array( false, 'old', true ), array( $r['ok'], slo_on(), false !== strpos( $r['message'], 'A page cache saves the login page' ) ) );
	slo_site();
	$GLOBALS['slo_refuse'] = true;
	$r = GuardNgin_Fixes::apply( 'standard-login', 'automatic' );
	same( 'the database refuses it', array( false, 'old' ), array( $r['ok'], slo_on() ) );
	slo_site();
	GuardNgin_Fixes::apply( 'standard-login', 'automatic' );
	unlink( WP_PLUGIN_DIR . '/' . SLO_OLD );
	$r = GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'Undo without the files of the old plugin: the login page stays', array( false, 'new', 'shop-door' ), array( $r['ok'], slo_on(), slo_door() ) );
} );

group( 'login: a person has to look', static function () {
	foreach ( array(
		'another address in the other plugin'  => array( array( 'enable_rename_login_page' => '1', 'login_page_slug' => 'other-door' ), array() ),
		'only some addresses may log in'       => array( array( 'enable_whitelisting' => '1' ), array() ),
		'a secret word is needed for the login' => array( array( 'enable_brute_force_attack_prevention' => '1' ), array() ),
		'letters that the other one refuses'   => array( array(), array( 'whl_page' => '%e7%99%bb%e5%bd%95' ) ),
	) as $words => $site ) {
		slo_site( ...$site );
		$was = get_option( 'aio_wp_security_configs' );
		same( $words . ': only shown', array( 'standard-login-other' => 'info' ), slo_points() );
		GuardNgin_Fixes::apply( 'standard-login', 'Robin' );
		same( $words . ': nothing changed', array( $was, true ), array( get_option( 'aio_wp_security_configs' ), in_array( SLO_OLD, get_option( 'active_plugins' ), true ) ) );
	}
	slo_site( array(), array( 'whl_page' => '' ) );
	GuardNgin_Fixes::apply( 'standard-login', 'automatic' );
	same( 'the address that the old plugin has when nobody chose one', array( 'new', 'login' ), array( slo_on(), slo_door() ) );
} );

$GLOBALS['server'] = null;
$GLOBALS['hooks']  = array();
$GLOBALS['wpdb']   = new Fake_Db();
unset( $GLOBALS['aio_wp_security'] );
