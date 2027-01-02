<?php
/**
 * Tests of what can keep people out of a website with All-In-One Security: accounts that wait for an approval, a proxy that gives all
 * visitors the same address, and advertisement links that a firewall refuses.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard-aios.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard-proxy.php';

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
if ( ! function_exists( 'rest_url' ) ) {
	function rest_url( $p = '' ) {
		return 'https://www.example.com/wp-json/' . $p;
	}
}
// lane score.
if ( ! function_exists( 'wp_roles' ) ) {
	function wp_roles() {
		return (object) array( 'roles' => array( 'administrator' => array( 'capabilities' => array( 'edit_posts' => true ) ), 'editor' => array( 'capabilities' => array( 'edit_posts' => true ) ), 'subscriber' => array( 'capabilities' => array( 'read' => true ) ) ) );
	}
}
// end of lane score.
if ( ! class_exists( 'AIOWPSecurity_Utility_Htaccess' ) ) {
	class AIOWPSecurity_Utility_Htaccess {
		public static function getrules() {
			return '';
		}
	}
}

/** The settings of All-In-One Security. */
class Sai_Configs {
	public function load_config() {}
}
/** Its file for the firewall. */
class Sai_Rules {
	public static function get_file_content_prefix() {
		return "<?php __halt_compiler();\n";
	}
	public function __toString() {
		return ABSPATH . 'wp-content/uploads/aios/firewall-rules/settings.php';
	}
}
/** The database: accounts that wait, and logins as WordPress keeps them. */
class Sai_Db extends Fake_Db {
	/** The table of the locks that run now: only the question that ends some of them. */
	public function query( $q ) {
		if ( ! is_string( $q ) || false === strpos( $q, 'aiowps_login_lockdown' ) ) {
			return parent::query( $q );
		}
		preg_match_all( "~FIND_IN_SET\\( '(\\w+)', `lock_reason` \\)~", $q, $m );
		$run = 0 === strpos( $q, 'UPDATE `wp_aiowps_login_lockdown` SET `released` = UNIX_TIMESTAMP() WHERE `released` > UNIX_TIMESTAMP() AND ( ' );
		$GLOBALS['sai_locks'] = array_values( array_filter( $GLOBALS['sai_locks'], static function ( $reason ) use ( $m, $run ) {
			return ! $run || ! array_intersect( explode( ',', $reason ), $m[1] );
		} ) );
		return 1;
	}
	public $base_prefix = 'wp_';
	/** The log of the firewall: when it refused an address. */
	public function get_col( $q ) {
		if ( is_array( $q ) && strpos( $q[0], 'HAVING COUNT(*) > 2' ) ) { // What robots tried.
			return array_map( 'strval', isset( $GLOBALS['sai_bots'] ) ? $GLOBALS['sai_bots'] : array() );
		}
		if ( is_array( $q ) && strpos( $q[0], 'ip IN ( SELECT ip' ) ) { // What people who work on the website tried.
			return array_map( 'strval', isset( $GLOBALS['sai_us'] ) ? $GLOBALS['sai_us'] : array() );
		}
		if ( ! is_array( $q ) || "SELECT created FROM `wp_aiowps_audit_log` WHERE event_type = 'rule_triggered' AND created > %d AND details LIKE %s ORDER BY id DESC LIMIT %d" !== $q[0] ) {
			return parent::get_col( $q );
		}
		$m = $q[1];
		same( 'the name of the rule in the log', '%"Block query strings"%', $m[1] );
		rsort( $GLOBALS['sai_log'] );
		return array_slice( array_map( 'strval', array_filter( $GLOBALS['sai_log'], static function ( $time ) use ( $m ) {
			return $time > $m[0];
		} ) ), 0, $m[2] );
	}
	public function get_var( $q ) {
		// lane score: accounts of people who do not work here, and posts. Null = no answer.
		foreach ( array( "capabilities' AND" => 'sai_readers', "post_type = 'post'" => 'sai_posts', "comment_status = 'open'" => 'sai_open' ) as $words => $name ) {
			if ( is_string( $q ) && false !== strpos( $q, $words ) ) {
				'sai_open' === $name && $GLOBALS['sai_asked'] = $q;
				return $GLOBALS[ $name ];
			}
		}
		return is_string( $q ) && false !== strpos( $q, 'aiowps_account_status' ) ? $GLOBALS['sai_waiting'] : parent::get_var( $q );
	}
	public function get_results( $q = null ) {
		if ( ! is_string( $q ) || false === strpos( $q, 'session_tokens' ) ) {
			return parent::get_results( $q );
		}
		$out = array();
		foreach ( $GLOBALS['sai_logins'] as $n => $l ) {
			$out[] = (object) array( 'user_id' => $l[0], 'meta_value' => array( 'x' . $n => array( 'login' => time() - 60 * $n, 'ip' => $l[1], 'ua' => $l[2] ?? 'x', 'expiration' => time() + 999 ) ) );
		}
		return $out;
	}
}

define( 'AIOWPSEC_TBL_LOGIN_LOCKOUT', 'wp_aiowps_login_lockdown' );

/**
 * A website where GuardNgin has installed All-In-One Security.
 *
 * @param array $own  Settings, without the start of the names.
 * @param bool  $agree GuardNgin may set more than the safe ones.
 */
function sai_site( $own = array(), $agree = true, $clear = true ) {
	$all = array( 'aiowps_enable_login_lockdown' => '' );
	foreach ( $own as $name => $value ) {
		$all[ 'aiowps_' . $name ] = $value;
	}
	is_dir( ABSPATH . 'wp-content/uploads/aios/firewall-rules' ) || mkdir( ABSPATH . 'wp-content/uploads/aios/firewall-rules', 0777, true );
	file_put_contents( (string) new Sai_Rules(), Sai_Rules::get_file_content_prefix() . '{"aiowps_6g_block_query":false}' );
	is_file( ABSPATH . '.htaccess' ) && unlink( ABSPATH . '.htaccess' );
	$GLOBALS['options']                = array( 'active_plugins' => array( 'all-in-one-wp-security-and-firewall/wp-security.php' ), 'aio_wp_security_configs' => $all, 'users_can_register' => '0', 'home' => 'https://www.example.com', 'siteurl' => 'https://www.example.com' );
	$GLOBALS['wpdb']                   = new Sai_Db();
	$GLOBALS['cron']                   = array();
	$GLOBALS['hooks']                  = array();
	$GLOBALS['stub_multisite']         = false;
	$GLOBALS['main_site']              = true;
	$GLOBALS['sai_waiting']            = 0;
	$GLOBALS['sai_logins']             = array();
	$GLOBALS['sai_readers']            = 0; // lane score, this one and the next two.
	$GLOBALS['sai_posts']              = 0;
	$GLOBALS['sai_open']               = 0; // Posts and pages with open comments.
	$GLOBALS['sai_locks']              = array(); // Reasons of the locks that run now.
	$GLOBALS['sai_log']                = array(); // When the firewall refused an address.
	$GLOBALS['sai_refuses']            = array(); // Words in an address that the server refuses.
	$GLOBALS['aio_wp_security']        = (object) array( 'configs' => new Sai_Configs() );
	$GLOBALS['aiowps_firewall_config'] = new Sai_Rules();
	GuardNgin_Standard::$more          = array();
	$agree && GuardNgin_Standard::agree( 'aios' );
	$clear && sai_visit( array( 'REMOTE_ADDR' => '198.51.100.7' ) );
	$GLOBALS['cron'] = array();
	$GLOBALS['server'] = static function ( $url, $args = array() ) {
		$own = json_decode( substr( file_get_contents( (string) new Sai_Rules() ), strlen( Sai_Rules::get_file_content_prefix() ) ), true );
		$bad = ! empty( $own['aiowps_6g_block_agents'] ) && isset( $args['user-agent'] ) && false !== strpos( $args['user-agent'], 'sqlmap' );
		if ( ! empty( $own['aiowps_6g_block_query'] ) && preg_match( '~[|<>\~]~', rawurldecode( $url ) ) ) {
			$bad                  = true;
			$GLOBALS['sai_log'][] = time();
		}
		foreach ( $GLOBALS['sai_refuses'] as $word ) {
			$bad = $bad || false !== strpos( rawurldecode( $url ), $word );
		}
		return array( 'code' => $bad ? 403 : 200, 'headers' => array(), 'body' => $bad ? '' : '<html><title>Shop</title></html>' );
	};
	$GLOBALS['ajax']   = static function () {
		return array( 'code' => 200, 'headers' => array(), 'body' => json_encode( array( 'version' => '8.3', 'modules' => array(), 'prepend' => '', 'proxy' => $GLOBALS['sai_seen'] ) ) );
	};
	$GLOBALS['sai_seen'] = array(); // Headers of a proxy that PHP of the website sees.
}
/** Cloudflare in front of the website, without a server that puts the address right. */
const SAI_CF = array( 'REMOTE_ADDR' => '172.70.1.2', 'HTTP_CF_CONNECTING_IP' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7' );
/** Somebody opens wp-admin: with the right to manage the website, or only to write. */
function sai_visit( $server, $manager = true ) {
	GuardNgin_Standard_Proxy::person( $server + array( 'HTTP_USER_AGENT' => 'Mozilla/5.0' ), $manager );
}
/** The timer of WordPress does what is due. Returns how often. */
function sai_timer() {
	for ( $n = 0; $n < 40 && ! empty( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] ); $n++ ) {
		$GLOBALS['slept'] += max( 0, $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] - time() );
		unset( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] );
		GuardNgin_Standard_Timer::go_on();
	}
	return $n;
}
/** So many days pass. */
function sai_days( $n ) {
	$all = get_option( GuardNgin_Standard_Proxy::OPTION );
	foreach ( array( 'time', 'clear', 'wait' ) as $k ) {
		$all[ $k ] = empty( $all[ $k ] ) ? 0 : $all[ $k ] - $n * DAY_IN_SECONDS;
	}
	$GLOBALS['options'][ GuardNgin_Standard_Proxy::OPTION ] = $all;
}
/** One setting in the file of the firewall. */
function sai_fire( $name, $value = null ) {
	$at  = strlen( Sai_Rules::get_file_content_prefix() );
	$own = json_decode( substr( file_get_contents( (string) new Sai_Rules() ), $at ), true );
	if ( null !== $value ) {
		file_put_contents( (string) new Sai_Rules(), Sai_Rules::get_file_content_prefix() . json_encode( array( 'aiowps_' . $name => $value ) + $own ) );
	}
	return $own[ 'aiowps_' . $name ] ?? null;
}
/** Somebody chooses where the plugin takes the address of a visitor from. It reads that from the file of its firewall. */
function sai_method( $n ) {
	$at  = strlen( Sai_Rules::get_file_content_prefix() );
	$own = json_decode( substr( file_get_contents( (string) new Sai_Rules() ), $at ), true );
	file_put_contents( (string) new Sai_Rules(), Sai_Rules::get_file_content_prefix() . json_encode( array( 'aios_ip_retrieve_method' => $n ) + $own ) );
}
function sai_points() {
	return array_column( GuardNgin_Standard::points( 'aios' ), 'status', 'id' );
}
function sai_point( $id ) {
	$all = array_column( GuardNgin_Standard::points( 'aios' ), null, 'id' );
	return isset( $all[ $id ] ) ? $all[ $id ] : array( 'status' => '', 'title' => '', 'detail' => '', 'fix' => '', 'who' => '' );
}
function sai_is( $name ) {
	return get_option( 'aio_wp_security_configs' )[ 'aiowps_' . $name ] ?? null;
}
function sai_do( $fix = 'standard-aios', $by = 'automatic' ) {
	$r = GuardNgin_Fixes::apply( $fix, $by );
	sai_timer();
	return $r;
}

group( 'aios: new accounts and the approval', static function () {
	foreach ( array( '0', '1' ) as $open ) { // lane score: not even where nobody can register. A plugin that GuardNgin does not know can make accounts.
		sai_site();
		$GLOBALS['options']['users_can_register'] = $open;
		sai_do();
		same( "GuardNgin never makes new customers wait, registration $open", array( null, '1' ), array( sai_is( 'enable_manual_registration_approval' ), sai_is( 'enable_login_lockdown' ) ) );
	}
	same( 'and it is no question either', false, isset( GuardNgin_Standard_Aios::settings()['enable_manual_registration_approval'] ) );
	$GLOBALS['sai_waiting'] = 2;
	same( 'accounts are marked from before, and the approval is off: they can log in, so nobody waits', array(), array_intersect( array( 'standard-aios-approval', 'standard-aios-waiting' ), array_keys( sai_points() ) ) );
	sai_site( array( 'enable_manual_registration_approval' => '1' ) );
	same( 'it is on, and nobody can register: nothing to say', false, isset( sai_points()['standard-aios-approval'] ) );
	$GLOBALS['options']['users_can_register'] = '1';
	$i = sai_point( 'standard-aios-approval' );
	same( 'everybody can register: a person decides, with a button', array( 'ask', 'New customers must wait for an approval before they can log in', 'standard-aios-approval', false, false ), array( $i['status'], $i['title'], $i['fix'], isset( $i['who'] ), isset( $i['now'] ) ) );
	same( 'the click is explained first', 1, preg_match( '~everybody who has registered can log in~i', $i['confirm'] ) );
	same( 'nobody waits', false, isset( sai_points()['standard-aios-waiting'] ) );
	$GLOBALS['sai_waiting'] = 3;
	$i = sai_point( 'standard-aios-approval' );
	same( 'one point, not two', false, isset( sai_points()['standard-aios-waiting'] ) );
	same( 'somebody waits, whatever plugin has made the account: now', array( true, true ), array( ! empty( $i['now'] ), false !== strpos( $i['detail'], '3 accounts are waiting' ) ) );
	// lane score: nobody can register here, so it can be a robot, or a plugin that GuardNgin does not know. A person looks.
	$GLOBALS['options']['users_can_register'] = '0';
	same( 'then it is work for the team, and the other point is gone', array( array( 'ask', 'team', 'Accounts that wait for an approval: 3', '', false ), false ), array( array( sai_point( 'standard-aios-waiting' )['status'], sai_point( 'standard-aios-waiting' )['who'], sai_point( 'standard-aios-waiting' )['title'], sai_point( 'standard-aios-waiting' )['fix'] ?? '', isset( sai_point( 'standard-aios-waiting' )['now'] ) ), isset( sai_points()['standard-aios-approval'] ) ) );
	same( 'with what to do, for a robot and for a customer', 1, preg_match( '~Manual approval: approve the real ones and delete the others\..*customers or members.*"Enable manual approval of new registrations"~', sai_point( 'standard-aios-waiting' )['detail'] ) );
	// The other points of this plugin are made once a week. Who waits cannot log in for so long.
	$night = static function () {
		GuardNgin_Standard_Aios::every_night();
		return isset( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] );
	};
	$GLOBALS['cron'] = array();
	same( 'the next night looks again', array( true, 'aios' ), array( $night(), get_option( GuardNgin_Standard_Timer::OPEN )['look'] ) );
	sai_timer();
	$GLOBALS['sai_waiting'] = 0;
	same( 'also when nobody waits any more: the point must go, too', array( true, false ), array( $night(), isset( sai_points()['standard-aios-waiting'] ) ) );
	sai_timer();
	$GLOBALS['options']['aio_wp_security_configs']['aiowps_enable_manual_registration_approval'] = '';
	same( 'the approval is off: no look', false, $night() );
	$GLOBALS['options']['aio_wp_security_configs']['aiowps_enable_manual_registration_approval'] = '1';
	$GLOBALS['sai_waiting'] = null;
	same( 'no answer of the database: nothing is claimed', false, isset( sai_points()['standard-aios-waiting'] ) );
	$GLOBALS['options']['users_can_register'] = '1';
	$GLOBALS['sai_waiting']                   = 3;
	sai_do();
	same( 'never by itself', '1', sai_is( 'enable_manual_registration_approval' ) );
	$r = sai_do( 'standard-aios-approval', 'Ana' );
	same( 'the button switches it off', array( true, '', false ), array( $r['ok'], sai_is( 'enable_manual_registration_approval' ), isset( sai_points()['standard-aios-approval'] ) ) );
	$GLOBALS['options']['aio_wp_security_configs']['aiowps_enable_manual_registration_approval'] = '1';
	same( 'somebody switches it on again: said again, and not taken for the wish of a person', array( true, false ), array( isset( sai_points()['standard-aios-approval'] ), isset( sai_points()['standard-aios-changed'] ) ) );
	sai_do( 'standard-aios-approval', 'Ana' );
	$log = GuardNgin_Fixes::log();
	GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'Undo: on again, and the point is there', array( '1', true ), array( sai_is( 'enable_manual_registration_approval' ), isset( sai_points()['standard-aios-approval'] ) ) );
} );

group( 'aios: behind a proxy', static function () {
	$read = static function ( $server, $person = true ) {
		return GuardNgin_Standard_Proxy::read( $server, $person );
	};
	$cf = SAI_CF;
	same( 'no proxy', array(), $read( array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_USER_AGENT' => 'x' ) ) );
	same( 'the header of a proxy', array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR' ), $read( $cf ) );
	same( 'the server has put the address right', array(), $read( array( 'REMOTE_ADDR' => '198.51.100.7' ) + $cf ) );
	same( 'with a port, a list and brackets', array( 'HTTP_X_FORWARDED_FOR', 'HTTP_FORWARDED' ), $read( array( 'REMOTE_ADDR' => '192.0.2.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7:51000, 10.1.1.1', 'HTTP_FORWARDED' => 'for="[2a02:4780::7]:4711";proto=https' ) ) );
	same( 'a proxy in the office of the visitor says nothing about the website', array(), $read( array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '192.168.1.20' ) ) );
	foreach ( array( '10.0.0.5', '192.168.4.4', '172.20.0.1', '100.64.3.3', '127.0.0.1', 'fd00::5' ) as $ip ) {
		same( "a person comes from $ip", array( 'private' ), $read( array( 'REMOTE_ADDR' => $ip ) ) );
	}
	same( 'Cloudflare, then a proxy on the server that says the address of Cloudflare', array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR' ), $read( array( 'HTTP_X_REAL_IP' => '172.70.1.2', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7, 172.70.1.2' ) + $cf ) );
	same( 'the same when that one writes a new list', array( 'HTTP_CF_CONNECTING_IP' ), $read( array( 'HTTP_X_REAL_IP' => '172.70.1.2', 'HTTP_X_FORWARDED_FOR' => '172.70.1.2' ) + $cf ) );
	same( 'an unknown proxy, then one on the server', array( 'HTTP_X_FORWARDED_FOR' ), $read( array( 'REMOTE_ADDR' => '192.0.2.1', 'HTTP_X_REAL_IP' => '192.0.2.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7, 192.0.2.1' ) ) );
	same( 'the address is right, and only the proxy on the server speaks of Cloudflare', array(), $read( array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_REAL_IP' => '172.70.1.2' ) + $cf ) );
	same( 'Cloudflare writes a made-up old address for a new one', array( 'HTTP_CF_CONNECTING_IP' ), $read( array( 'REMOTE_ADDR' => '172.70.1.2', 'HTTP_CF_CONNECTING_IP' => '240.1.2.3', 'HTTP_X_FORWARDED_FOR' => '240.1.2.3' ) ) );
	same( 'the office of the visitor has a proxy, and the website too', array( 'HTTP_X_FORWARDED_FOR' ), $read( array( 'REMOTE_ADDR' => '192.0.2.1', 'HTTP_X_FORWARDED_FOR' => '192.168.1.20, 198.51.100.7' ) ) );
	foreach ( array( 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR' ) as $name ) {
		same( "the same inside address in $name does not make it a real one", array( 'private' ), $read( array( 'REMOTE_ADDR' => '10.0.0.5', $name => '10.0.0.5' ) ) );
	}
	same( 'a visitor cannot have the address of the server', array( 'private' ), $read( array( 'REMOTE_ADDR' => '192.0.2.10', 'SERVER_ADDR' => '192.0.2.10' ) ) );
	same( 'the server asks itself from such an address: normal', array(), $read( array( 'REMOTE_ADDR' => '10.0.0.5' ), false ) );
	same( 'nonsense', array(), $read( array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => 'unknown, <script>', 'HTTP_X_REAL_IP' => array( 'x' ) ) ) );

	// The lock is off.
	sai_site();
	GuardNgin_Standard_Proxy::keep( $read( $cf ) );
	$i = sai_point( 'standard-aios-lock' );
	same( 'a point for the team, with the setting that is needed', array( 'ask', 'team', 'standard-aios-lock', 1 ), array( $i['status'], $i['who'], $i['fix'], preg_match( '~HTTP_CF_CONNECTING_IP.*IP address detection settings|IP address detection settings.*HTTP_CF_CONNECTING_IP~', $i['detail'] ) ) );
	sai_do();
	same( 'the lock is not set by itself, the rest is', array( '', '5', '1' ), array( sai_is( 'enable_login_lockdown' ), sai_is( 'max_login_attempts' ), sai_is( 'enable_basic_firewall' ) ?? '1' ) );
	$GLOBALS['options']['aio_wp_security_configs']['aiowps_ip_retrieve_method'] = '1';
	same( 'the option alone does nothing in the plugin', true, isset( sai_points()['standard-aios-lock'] ) );
	sai_method( '1' );
	same( 'somebody has chosen the right setting: no point', false, isset( sai_points()['standard-aios-lock'] ) );
	sai_do();
	same( 'then the lock comes by itself', '1', sai_is( 'enable_login_lockdown' ) );
	sai_method( '5' );
	same( 'another header is not the right setting: GuardNgin takes its lock back', true, isset( sai_points()['standard-aios-unlock'] ) );

	// The lock is on already.
	sai_site( array( 'enable_login_lockdown' => '1' ), false );
	GuardNgin_Standard_Proxy::keep( $read( $cf ) );
	$i = sai_point( 'standard-aios-lock' );
	same( 'the same point', array( 'ask', 'team', '', 1 ), array( $i['status'], $i['who'], $i['fix'], preg_match( '~HTTP_CF_CONNECTING_IP~', $i['detail'] ) ) );

	// GuardNgin asks PHP of the website right before it sets the lock.
	sai_site();
	$GLOBALS['sai_seen'] = array( 'HTTP_X_REAL_IP' );
	sai_do();
	same( 'only the website itself sees the proxy: not set', array( '', true ), array( sai_is( 'enable_login_lockdown' ), isset( sai_points()['standard-aios-lock'] ) ) );

	// What WordPress knows from earlier logins.
	sai_site();
	$GLOBALS['sai_logins'] = array( array( 1, '10.0.0.5' ), array( 1, '198.51.100.9' ) );
	$i = sai_point( 'standard-aios-lock' );
	same( 'the last login came from an address inside the server', array( 'ask', 1 ), array( $i['status'], preg_match( '~hosting company~', $i['detail'] ) ) );
	sai_visit( array( 'REMOTE_ADDR' => '198.51.100.7' ) );
	$GLOBALS['sai_logins'] = array( array( 1, '198.51.100.9' ), array( 1, '10.0.0.5' ) );
	same( 'the one before that says nothing any more', false, isset( sai_points()['standard-aios-lock'] ) );

	// 1.6.0.1: a login that a program made on the server is no person. On a live website it took the lock away.
	foreach ( array( 'WP CLI 2.12.0', 'WP-CLI 3.0', 'WordPress/7.2; https://www.example.com', '' ) as $who ) {
		$GLOBALS['sai_logins'] = array( array( 1, '127.0.0.1', $who ), array( 1, '127.0.0.1', $who ), array( 1, '198.51.100.9' ) );
		same( "a login of \"$who\" is no sign of a proxy", false, isset( sai_points()['standard-aios-lock'] ) );
		sai_site( array( 'enable_login_lockdown' => '1' ), true );
		$GLOBALS['options']['guardngin_standard']['aios']['own']['enable_login_lockdown'] = '1';
		$GLOBALS['sai_logins'] = array( array( 1, '127.0.0.1', $who ), array( 1, '198.51.100.9' ) );
		GuardNgin_Standard_Aios::prepare();
		same( "the lock of GuardNgin stays after a login of \"$who\"", array( false, '1', false ), array( isset( sai_points()['standard-aios-unlock'] ), sai_is( 'enable_login_lockdown' ), ! empty( $GLOBALS['options']['guardngin_standard_proxy']['names'] ) ) );
		sai_site();
		sai_visit( array( 'REMOTE_ADDR' => '198.51.100.7' ) );
	}
	$GLOBALS['sai_logins'] = array( array( 1, '127.0.0.1', 'Mozilla/5.0' ), array( 1, '127.0.0.1', 'WP CLI 2.12.0' ) );
	same( 'a browser with the address of the server is one', true, isset( sai_points()['standard-aios-lock'] ) );
	$GLOBALS['sai_logins'] = array();
	$GLOBALS['options']['guardngin_standard_proxy'] = array( 'names' => array( 'private' ), 'time' => time() - 60, 'clear' => 0, 'wait' => 0, 'head' => 0, 'bare' => 0 );
	same( 'the wrong note of 1.6.0 counts no more', array(), GuardNgin_Standard_Proxy::signs( '' ) );
	$old = array( 'names' => array( 'private' ), 'time' => time() - 60, 'clear' => 0, 'wait' => 0, 'head' => 0, 'bare' => time() - 60, 'v' => 1 );
	$GLOBALS['options']['guardngin_standard_proxy'] = $old;
	same( 'nor the one that 1.7.1 made of its own look', array( array(), false, null ), array( GuardNgin_Standard_Proxy::signs( '' ), GuardNgin_Standard_Proxy::clear( '' ), GuardNgin_Standard_Proxy::comments() ) );
	$GLOBALS['options']['guardngin_standard_proxy'] = array( 'names' => array(), 'time' => 0, 'clear' => time() - 60 ) + $old;
	same( 'nor that 1.7.1 itself came without a sign', array( false, null ), array( GuardNgin_Standard_Proxy::clear( '' ), GuardNgin_Standard_Proxy::comments() ) );
	sai_visit( array( 'REMOTE_ADDR' => '198.51.100.7' ) );
	same( '... the next person shows it', array( true, true ), array( GuardNgin_Standard_Proxy::clear( '' ), GuardNgin_Standard_Proxy::comments() ) );
	$GLOBALS['options']['guardngin_standard_proxy'] = array( 'names' => array( 'HTTP_X_REAL_IP' ), 'head' => time() - 60 ) + $old;
	same( 'a header that 1.7.1 saw counts', array( array( 'HTTP_X_REAL_IP' ), false ), array( GuardNgin_Standard_Proxy::signs( '' ), GuardNgin_Standard_Proxy::comments() ) );
	sai_visit( array( 'REMOTE_ADDR' => '10.0.0.5' ) );
	same( 'a person with an address from inside is still a sign', array( 'private' ), GuardNgin_Standard_Proxy::signs( '' ) );
	$GLOBALS['options']['guardngin_standard_proxy'] = array( 'names' => array( 'HTTP_X_REAL_IP' ), 'time' => time() - 60, 'clear' => 0, 'wait' => 0, 'head' => 0, 'bare' => 0 );
	same( 'a header that 1.6.0 saw counts', array( 'HTTP_X_REAL_IP' ), GuardNgin_Standard_Proxy::signs( '' ) );
	GuardNgin_Standard_Proxy::keep( array( 'private' ) );
	same( 'a new note with the same sign counts', array( 'private' ), GuardNgin_Standard_Proxy::signs( '' ) );
	sai_site();
	sai_visit( array( 'REMOTE_ADDR' => '198.51.100.7' ) );
	$GLOBALS['sai_logins'] = array( array( 1, '198.51.100.9' ), array( 2, '198.51.100.9' ), array( 3, '198.51.100.9' ) );
	same( 'three people with one address', 'ask', sai_point( 'standard-aios-lock' )['status'] );
	sai_do();
	same( 'not by itself', '', sai_is( 'enable_login_lockdown' ) );
	$GLOBALS['sai_logins'][] = array( 4, '198.51.100.10' );
	same( 'another address is among them', false, isset( sai_points()['standard-aios-lock'] ) );
	array_pop( $GLOBALS['sai_logins'] );
	sai_do( 'standard-aios-lock', 'Ana' );
	$i = sai_point( 'standard-aios-lock' );
	same( 'a person knows that they sit in one office: on, and only a notice', array( '1', 'info', 'team' ), array( sai_is( 'enable_login_lockdown' ), $i['status'], $i['who'] ) );

	// What is kept.
	sai_site();
	GuardNgin_Standard_Proxy::keep( $read( $cf ) );
	same( 'no address is kept', false, strpos( serialize( get_option( GuardNgin_Standard_Proxy::OPTION ) ), '198.51' ) );
	GuardNgin_Standard_Proxy::keep( array() );
	same( 'one look without it proves nothing', true, (bool) get_option( GuardNgin_Standard_Proxy::OPTION ) );
	$GLOBALS['options'][ GuardNgin_Standard_Proxy::OPTION ]['time'] -= 8 * DAY_IN_SECONDS;
	sai_do();
	same( 'the server asks itself past the proxy: that proves nothing, however old the sign is', array( '', true ), array( sai_is( 'enable_login_lockdown' ), isset( sai_points()['standard-aios-lock'] ) ) );
	GuardNgin_Standard_Proxy::keep( array() );
	same( 'a week without it: over', false, get_option( GuardNgin_Standard_Proxy::OPTION ) );
} );

group( 'aios: no sign is not no proxy', static function () {
	$lock = static function () {
		$i = sai_point( 'standard-aios-lock' );
		return array( sai_is( 'enable_login_lockdown' ), $i['status'], $i['title'], $i['who'] ?? '' );
	};
	$wait = array( '', 'info', 'The login is not locked after wrong passwords yet', 'team' );
	$once = array( '', 'ask', 'Log in once, so that GuardNgin can set the lock against guessed passwords', 'team' );
	sai_site( array(), true, false );
	sai_do();
	same( 'nobody was seen: no lock by itself, all the rest', array( $wait, '5', '1' ), array( $lock(), sai_is( 'max_login_attempts' ), sai_is( 'enable_6g_firewall' ) ) );
	sai_days( 6 );
	same( 'six nights', $wait, $lock() );
	same( '... and it is looked at again until then', true, sai_point( 'standard-aios-lock' )['waits'] ?? false );
	sai_days( 1 );
	same( 'seven nights: one point for the team', array( $once, 1 ), array( $lock(), count( preg_grep( '~lock~', array_keys( sai_points() ) ) ) ) );
	sai_visit( array( 'REMOTE_ADDR' => '198.51.100.7' ), false );
	sai_do();
	same( 'an editor without a sign is not enough', $once, $lock() );
	sai_visit( array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_USER_AGENT' => 'WordPress/7.2; https://www.example.com' ) );
	sai_do();
	same( 'the website asks itself with the login of a person', $once, $lock() );
	$GLOBALS['options'][ GuardNgin_Standard_Proxy::OPTION ] = $note = get_option( GuardNgin_Standard_Proxy::OPTION );
	foreach ( array( '10.0.0.5', '198.51.100.7' ) as $from ) {
		sai_visit( array( 'REMOTE_ADDR' => $from, 'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; GuardNgin/1.7.0)' ) );
		sai_visit( array( 'REMOTE_ADDR' => $from, 'HTTP_X_GUARDNGIN_LOOK' => '1' ) );
		same( "GuardNgin looks at wp-admin from $from: no person, and no note", $note, get_option( GuardNgin_Standard_Proxy::OPTION ) );
	}
	sai_do();
	same( '... and no lock because of that', $once, $lock() );
	sai_visit( array() );
	sai_do();
	same( 'no address', $once, $lock() );
	$GLOBALS['ajax'] = static function () {
		return array( 'code' => 403, 'headers' => array(), 'body' => '' );
	};
	sai_do();
	same( 'its own question is refused', $once, $lock() );
	$GLOBALS['cron'] = array();
	sai_visit( array( 'REMOTE_ADDR' => '198.51.100.7' ) );
	same( 'somebody who manages the website: looked at again at once', true, ! empty( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] ) );
	sai_do();
	same( 'the lock is set, without a point', array( '1', '', '', '' ), $lock() );
	same( 'the day is kept, not the address', array( true, false ), array( time() - get_option( GuardNgin_Standard_Proxy::OPTION )['clear'] < 5, strpos( serialize( get_option( GuardNgin_Standard_Proxy::OPTION ) ), '198.51' ) ) );

	sai_site();
	sai_days( 40 );
	sai_do();
	same( 'that was long ago: the website can have moved since', $wait, $lock() );

	sai_site( array( 'enable_login_honeypot' => '1' ), false, false );
	same( 'settings of a person: the list does not offer the lock before that', array( $wait, 0 ), array( $lock(), preg_match( '~lock the login~i', sai_point( 'standard-aios-list' )['detail'] ) ) );
	sai_visit( array( 'REMOTE_ADDR' => '198.51.100.7' ) );
	same( 'then it does', 1, preg_match( '~lock the login~i', sai_point( 'standard-aios-list' )['detail'] ) );

	// A person has switched the lock off.
	sai_site();
	sai_do();
	sai_points();
	$GLOBALS['options']['aio_wp_security_configs']['aiowps_enable_login_lockdown'] = '';
	sai_points();
	sai_days( 40 );
	same( 'a person wants no lock: nobody has to log in for it', '', $lock()[1] );
} );

group( 'aios: a proxy comes later', static function () {
	$points = static function () {
		return array_values( preg_grep( '~lock|changed~', array_keys( sai_points() ) ) );
	};
	sai_site();
	sai_do();
	same( 'GuardNgin has set the lock', array( '1', array() ), array( sai_is( 'enable_login_lockdown' ), $points() ) );
	$running = array( 'too_many_failed_logins', '404', 'invalid_username,username_blacklisted', 'audit-log' );
	$GLOBALS['sai_locks'] = $running;
	sai_do();
	same( 'the lock is on: nobody ends one that runs', $running, $GLOBALS['sai_locks'] );
	$n               = count( GuardNgin_Fixes::log() );
	$GLOBALS['cron'] = array();
	sai_visit( SAI_CF, false );
	same( 'a writer can send any header: the lock stays', array( '1', array(), array() ), array( sai_is( 'enable_login_lockdown' ), $points(), $GLOBALS['cron'] ) );
	sai_visit( SAI_CF );
	same( 'somebody who manages the website comes through Cloudflare: said until it is done', array( array( 'fix', 'standard-aios-unlock' ), array( 'standard-aios-unlock' ) ), array( array( sai_point( 'standard-aios-unlock' )['status'], sai_point( 'standard-aios-unlock' )['fix'] ), $points() ) );
	sai_timer();
	$log = array_values( array_filter( GuardNgin_Fixes::log(), static function ( $l ) {
		return 'standard-aios-ended' !== $l['fix']; // lane score: "no comments through a proxy" ends at the same moment, in a line of its own.
	} ) );
	$l   = end( $log );
	same( 'the timer switches it off, not the next night: one line in History', array( '', $n + 1, 'standard-aios-unlock', 'automatic', true, 1 ), array( sai_is( 'enable_login_lockdown' ), count( $log ), $l['fix'], $l['by'], $l['ok'], preg_match( '~proxy~', $l['message'] ) ) );
	same( 'who is locked out can log in now, not in an hour. What a person or another part has locked stays', array( '404', 'audit-log' ), $GLOBALS['sai_locks'] );
	$i = sai_point( 'standard-aios-lock' );
	same( 'and the point of the team names the setting', array( array( 'standard-aios-lock' ), 'ask', 'team', 1 ), array( $points(), $i['status'], $i['who'], preg_match( '~HTTP_CF_CONNECTING_IP~', $i['detail'] ) ) );
	sai_do();
	same( 'it stays off', '', sai_is( 'enable_login_lockdown' ) );
	sai_method( '1' );
	sai_do();
	same( 'the setting is right: on again by itself', array( '1', array() ), array( sai_is( 'enable_login_lockdown' ), $points() ) );

	// PHP was killed at the very start of it: the note is gone, and the action rests for some days as every one that failed.
	$dead = static function () {
		sai_site();
		sai_do();
		sai_visit( SAI_CF );
		$GLOBALS['cron'] = array();
		unset( $GLOBALS['options'][ GuardNgin_Standard_Timer::OPEN ] );
		$GLOBALS['options'][ GuardNgin_Fixes::OFF ]['standard-aios-unlock'] = array( 'why' => 'failed', 'time' => time(), 'message' => 'PHP stopped during this fix.', 'until' => time() + 6 * DAY_IN_SECONDS );
	};
	$dead();
	GuardNgin_Standard_Aios::every_night();
	sai_timer();
	same( 'the next night tries again, not after a week: this lock can lock everybody out', '', sai_is( 'enable_login_lockdown' ) );
	$dead();
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ]['standard-aios-unlock'] = array( 'why' => 'undone', 'time' => time(), 'message' => '', 'until' => 0 );
	GuardNgin_Standard_Aios::every_night();
	sai_timer();
	same( 'but never against a person', '1', sai_is( 'enable_login_lockdown' ) );

	// Undo of the switching off.
	sai_site();
	sai_do();
	sai_visit( SAI_CF );
	sai_timer();
	$log = wp_list_filter( GuardNgin_Fixes::log(), array( 'fix' => 'standard-aios-unlock' ) ); // lane score: it is not the last line any more.
	GuardNgin_Fixes::undo( end( $log )['key'] );
	sai_timer();
	sai_do( 'standard-aios-unlock' );
	same( 'a person puts the lock back: now it is the lock of a person', array( '1', array( 'standard-aios-lock' ) ), array( sai_is( 'enable_login_lockdown' ), $points() ) );

	// Nobody opens wp-admin. The website asks itself every night.
	sai_site();
	sai_do();
	$GLOBALS['sai_seen'] = array( 'HTTP_CF_CONNECTING_IP' );
	GuardNgin_Standard_Aios::every_night();
	sai_timer();
	same( 'only the website itself sees it', array( '', array( 'standard-aios-lock' ) ), array( sai_is( 'enable_login_lockdown' ), $points() ) );

	// The lock of a person.
	sai_site( array( 'enable_login_lockdown' => '1' ), false );
	sai_visit( SAI_CF );
	sai_timer();
	sai_do( 'standard-aios-unlock' );
	same( 'a person has set it: it stays, with the point', array( '1', array( 'standard-aios-lock' ) ), array( sai_is( 'enable_login_lockdown' ), $points() ) );
	sai_site( array( 'enable_login_honeypot' => '1' ), false );
	sai_do( 'standard-aios', 'Ana' );
	same( 'the list of a person has the lock in it', '1', sai_is( 'enable_login_lockdown' ) );
	sai_visit( SAI_CF );
	sai_timer();
	same( 'the same when a person has clicked for it', '1', sai_is( 'enable_login_lockdown' ) );
	sai_site();
	sai_do();
	$GLOBALS['options']['aio_wp_security_configs']['aiowps_enable_login_lockdown'] = '';
	sai_points();
	$GLOBALS['options']['aio_wp_security_configs']['aiowps_enable_login_lockdown'] = '1';
	sai_points();
	sai_visit( SAI_CF );
	sai_timer();
	same( 'and when a person has switched it off and on again', '1', sai_is( 'enable_login_lockdown' ) );

	// Three people of one office, and later one from home.
	sai_site();
	sai_do();
	$GLOBALS['sai_logins'] = array( array( 1, '198.51.100.9' ), array( 2, '198.51.100.9' ), array( 3, '198.51.100.9' ) );
	sai_do( 'standard-aios-unlock' );
	$GLOBALS['sai_logins'][] = array( 4, '198.51.100.10' );
	sai_do();
	same( 'the same address for different people: off, and it does not go on and off', '', sai_is( 'enable_login_lockdown' ) );
	sai_days( 8 );
	sai_visit( array( 'REMOTE_ADDR' => '198.51.100.7' ) );
	sai_do();
	same( 'a week without the sign: on', '1', sai_is( 'enable_login_lockdown' ) );

	// The website gives no answer in this moment.
	sai_site();
	sai_do();
	$ok                = $GLOBALS['server'];
	$GLOBALS['server'] = static function () {
		return new WP_Error( 'x', 'timed out' );
	};
	sai_visit( SAI_CF );
	// join 160: another try is planned within the hour, and until then nothing is asked. The clock stands still here, so only two calls.
	$tried = static function () {
		$n = array_count_values( array_column( array_filter( GuardNgin_Fixes::log(), static function ( $l ) {
			return ! $l['ok'];
		} ), 'fix' ) );
		return $n ? max( $n ) : 0; // Each of them once.
	};
	for ( $n = 0; $n < 5 && ! $tried(); $n++ ) {
		GuardNgin_Standard_Timer::go_on();
	}
	GuardNgin_Standard_Timer::go_on();
	GuardNgin_Standard_Timer::go_on();
	same( 'no answer: tried once, and not again and again', array( 1, '1' ), array( $tried(), sai_is( 'enable_login_lockdown' ) ) );
	$GLOBALS['server'] = $ok;
	sai_do( 'standard-aios-unlock' );
	same( 'the night does it', '', sai_is( 'enable_login_lockdown' ) );
} );

group( 'aios: the complete 6G firewall', static function () {
	sai_site();
	sai_do();
	same( 'all parts are on', array( '1', true, true, true, true ), array( sai_is( 'enable_6g_firewall' ), sai_fire( '6g_block_query' ), sai_fire( '6g_block_request' ), sai_fire( '6g_block_referrers' ), sai_fire( '6g_block_agents' ) ) );
	$s = GuardNgin_Standard_Aios::settings();
	same( 'the text says what else it refuses', array( 1, 1, 1 ), array( preg_match( '~campaigns use only letters, numbers, - and _~', $s['fw_6g_block_query']['why'] ), preg_match( '~comma~', $s['fw_6g_block_request']['why'] ), preg_match( '~python~', $s['fw_6g_block_agents']['why'] ) ) );
	sai_points();
	sai_fire( '6g_block_query', false );
	sai_points();
	sai_do();
	same( 'a person switches that part off: it stays off', false, sai_fire( '6g_block_query' ) );

	sai_site( array( 'enable_6g_firewall' => '1', 'max_login_attempts' => '3' ), false );
	foreach ( array( 'request', 'referrers', 'agents' ) as $one ) {
		sai_fire( "6g_block_$one", true );
	}
	sai_do();
	same( 'a person has set 6G without it: only a line in the list of the team', array( false, 1 ), array( sai_fire( '6g_block_query' ), preg_match( '~6G: attacks behind~', sai_point( 'standard-aios-list' )['detail'] ) ) );

	// Somebody has chosen more than the standard asks for: that is no question, and no button makes it weaker.
	$strict = array( 'max_login_attempts' => '4', 'retry_time_period' => '120', 'lockout_time_length' => '240', 'max_lockout_time_length' => '1440' );
	$words  = '~wrong passwords before that|within so many minutes|time of a lock|longest lock~i';
	sai_site( $strict + array( 'copy_protection' => '1' ), false );
	same( 'stricter than the standard: not in the list', array( 1, 0 ), array( preg_match( '~copy protection~i', sai_point( 'standard-aios-list' )['detail'] ), preg_match( $words, sai_point( 'standard-aios-list' )['detail'] ) ) );
	sai_do( 'standard-aios', 'Ana' );
	same( 'the button leaves them as they are', array_values( $strict ), array_map( 'sai_is', array_keys( $strict ) ) );
	same( 'nothing else is left: no question', array( '', 1 ), array( sai_point( 'standard-aios-list' )['status'], preg_match( $words, sai_point( 'standard-aios' )['detail'] ) ) );
	sai_site( array( 'copy_protection' => '1', 'max_login_attempts' => '9', 'retry_time_period' => '1', 'lockout_time_length' => '2', 'max_lockout_time_length' => '3' ), false );
	same( 'weaker than the standard: all four are in it', 4, preg_match_all( $words, sai_point( 'standard-aios-list' )['detail'] ) );
	sai_site( array( 'copy_protection' => '1', 'max_login_attempts' => '0' ), false );
	same( 'a number that means nothing is not strict', 1, preg_match( '~wrong passwords before that~i', sai_point( 'standard-aios-list' )['detail'] ) );

	// The owner wants it otherwise for one website.
	GuardNgin_Standard_Aios::$queries = false;
	sai_site();
	sai_do();
	same( 'switch in wp-config.php: 6G without that part', array( '1', false, true ), array( sai_is( 'enable_6g_firewall' ), sai_fire( '6g_block_query' ), sai_fire( '6g_block_agents' ) ) );
	sai_points();
	sai_fire( '6g_block_query', true );
	sai_points();
	sai_do();
	same( 'what a person has switched on stays on', true, sai_fire( '6g_block_query' ) );
	GuardNgin_Standard_Aios::$queries = true;
	sai_site();
	sai_do();
	GuardNgin_Standard_Aios::$queries = false;
	sai_do();
	same( 'and what GuardNgin has switched on goes off', false, sai_fire( '6g_block_query' ) );
	GuardNgin_Standard_Aios::$queries = null;

	foreach ( array( 'robot' => false, 'address' => true ) as $name => $only ) {
		sai_site();
		$GLOBALS['server'] = static function ( $url, $args = array() ) use ( $only ) {
			$robot = isset( $args['user-agent'] ) && false !== strpos( $args['user-agent'], 'sqlmap' );
			$words = false !== strpos( rawurldecode( $url ), '<' );
			$bad   = $only ? $robot : $words; // It stops only one of the two.
			return array( 'code' => $bad ? 403 : 200, 'headers' => array(), 'body' => '<html><title>Shop</title></html>' );
		};
		sai_do();
		same( "a firewall that lets the test $name through is not kept", '', sai_is( 'enable_6g_firewall' ) );
	}
} );

group( 'aios: what the lock does, in words', static function () {
	sai_site();
	$s = GuardNgin_Standard_Aios::settings()['enable_login_lockdown'];
	same( 'the text says who is locked out', 1, preg_match( '~same (?:internet )?address~', $s['why'] ) );
	foreach ( array( 'README.md', 'readme.txt', 'includes/class-guardngin-standard-aios.php' ) as $file ) {
		same( "$file promises nothing else", 0, preg_match( '~nobody is (?:ever )?locked out~i', file_get_contents( GUARDNGIN_DIR . $file ) ) );
	}
	same( 'the way back without wp-admin is written down', 1, preg_match( "~define\\( ?'AIOS_DISABLE_LOGIN_LOCKOUT', true ?\\);~", file_get_contents( GUARDNGIN_DIR . 'README.md' ) ) );
} );

group( 'advertisement links', static function () {
	$is = static function () {
		require_once GUARDNGIN_DIR . 'includes/class-guardngin-ad-links.php';
		$i = GuardNgin_Ad_Links::points()[0];
		return array( $i['id'], $i['status'], $i['title'], isset( $i['who'] ) ? $i['who'] : '', isset( $i['unknown'] ) ? $i['unknown'] : '' );
	};
	sai_site();
	$GLOBALS['options']['active_plugins'] = array(); // Not only the firewall of this plugin does it.
	same( 'they work', array( 'security-ad-links', 'ok', 'Advertisement links with | or ~ work', '', '' ), $is() );
	$GLOBALS['sai_refuses'] = array( '|' );
	$say                    = static function ( $words ) {
		return 1 === preg_match( "~$words~", GuardNgin_Ad_Links::points()[0]['detail'] );
	};
	$refused = array( 'security-ad-links', 'ask', 'Advertisement links with | or ~ are refused', 'team', '' );
	$quiet   = array( 'security-ad-links', 'ok', 'Advertisement links with | or ~: no visit was refused', '', '' );
	same( 'another firewall refuses them: for the team', $refused, $is() );
	same( 'and what the team can do', true, $say( 'Names of campaigns use only letters, numbers, - and _' ) );
	same( 'which address', true, $say( 'but https://www\.example\.com/\?utm_campaign=a\|b gets error 403\.' ) );
	same( 'nobody knows whether a visitor was refused', true, $say( 'cannot see here whether it refused a visitor' ) );
	// "Ignore" stays, also when the number is another one on the next day.
	$sum = GuardNgin_Ad_Links::points()[0]['sum'];

	// The firewall of All-In-One Security keeps a log.
	$rules = static function ( $json ) {
		file_put_contents( (string) new Sai_Rules(), Sai_Rules::get_file_content_prefix() . $json );
	};
	$early = static function () {
		// The questions of GuardNgin until now were an hour ago.
		$GLOBALS['sai_log'] = array_map( static function ( $t ) {
			return $t - HOUR_IN_SECONDS;
		}, $GLOBALS['sai_log'] );
		update_option( GuardNgin_Ad_Links::OWN, array_map( static function ( $one ) {
			return array( $one[0] - HOUR_IN_SECONDS, $one[1] - HOUR_IN_SECONDS );
		}, get_option( GuardNgin_Ad_Links::OWN, array() ) ) );
	};
	$GLOBALS['sai_refuses'] = array();
	$GLOBALS['options'][ GuardNgin_Ad_Links::OWN ] = array();
	$rules( '{"aiowps_6g_block_query":true}' );
	same( 'log: nobody was refused, only GuardNgin itself', $quiet, $is() );
	$early();
	same( 'log: nor on the next day', array( $quiet, 2 ), array( $is(), count( $GLOBALS['sai_log'] ) ) );
	same( 'log: what it says', true, $say( 'In the last 7 days it refused nobody for that' ) );
	array_push( $GLOBALS['sai_log'], time() - 6 * DAY_IN_SECONDS, time() - 2 * DAY_IN_SECONDS );
	same( 'log: two visits were refused', $refused, $is() );
	same( 'log: how many, when, and that it can have been an attacker', true, $say( 'because of their address: 2, the last one on ' . preg_quote( wp_date( 'j F Y, H:i', time() - 2 * DAY_IN_SECONDS ), '~' ) . '\. It does not keep the address, so some or all of them can be attackers' ) );
	same( 'log: when it goes away', true, $say( 'goes away by itself when no visit was refused for 7 days' ) );
	same( 'log: "Ignore" does not end with the number', $sum, GuardNgin_Ad_Links::points()[0]['sum'] );
	$early();
	$GLOBALS['sai_us'] = array_values( array_filter( $GLOBALS['sai_log'], static function ( $time ) {
		return $time < time() - DAY_IN_SECONDS;
	} ) );
	same( 'log: both came from people who work on the website', array( 2, $quiet ), array( count( $GLOBALS['sai_us'] ), $is() ) );
	array_pop( $GLOBALS['sai_us'] );
	same( 'log: only one of them did', array( $refused, true ), array( $is(), $say( 'because of their address: 1, ' ) ) );
	$GLOBALS['sai_us'] = array();
	$GLOBALS['sai_bots'] = array_values( array_filter( $GLOBALS['sai_log'], static function ( $time ) {
		return $time < time() - DAY_IN_SECONDS;
	} ) );
	same( 'log: both were robots', array( $quiet, true ), array( $is(), $say( 'it refused only robots for that, 2 times\.' ) ) );
	array_pop( $GLOBALS['sai_bots'] );
	same( 'log: one of them was a robot, the other one counts', array( $refused, true ), array( $is(), $say( 'because of their address: 1, ' ) ) );
	$GLOBALS['sai_bots'] = array();
	$early();
	$GLOBALS['sai_log'] = array( time() - 8 * DAY_IN_SECONDS );
	same( 'log: a week later it is gone', $quiet, $is() );
	// An attack: more than anybody reads.
	$GLOBALS['sai_log'] = range( time() - DAY_IN_SECONDS, time() - DAY_IN_SECONDS + 3000 );
	same( 'log: very many', true, $say( 'because of their address: more than 1000, ' ) );
	// Its own question does not stand in the log: then an empty log says nothing.
	$GLOBALS['sai_log']     = array();
	$GLOBALS['sai_refuses'] = array( '|' );
	$rules( '{"aiowps_6g_block_query":false}' );
	same( 'log: it does not work, or another firewall was first', array( $refused, true ), array( $is(), $say( 'cannot see here whether it refused a visitor' ) ) );
	$GLOBALS['sai_log'] = array( time() - 2 * DAY_IN_SECONDS );
	same( 'log: old lines, but not the question of just now', true, $say( 'cannot see here whether it refused a visitor' ) );
	$GLOBALS['sai_log'] = array();
	for ( $n = 0; $n < 120; $n++ ) {
		GuardNgin_Ad_Links::own( time() );
	}
	same( 'log: what GuardNgin keeps does not grow', 100, count( get_option( GuardNgin_Ad_Links::OWN ) ) );
	$rules( '{"aiowps_6g_block_query":false}' );
	$GLOBALS['server'] = static function () {
		return new WP_Error( 'x', 'cURL error 28: timed out' );
	};
	same( 'no answer is no finding', array( 'security-ad-links', 'info', 'It could not be checked whether advertisement links work', '', 'try' ), $is() );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 503, 'headers' => array(), 'body' => '' );
	};
	same( 'too much work for the server is none either', 'try', $is()[4] );
} );

sai_site();
unlink( (string) new Sai_Rules() );
$GLOBALS['server'] = null;
$GLOBALS['ajax']   = null;
unset( $GLOBALS['aio_wp_security'], $GLOBALS['aiowps_firewall_config'] );
