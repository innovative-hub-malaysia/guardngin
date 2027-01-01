<?php
/**
 * Tests of the early firewall of All-In-One Security: a trial in a folder of its own, PHP that reads .user.ini late, the way back.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard-firewall.php';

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
if ( ! class_exists( 'AIOWPSecurity_Utility_Htaccess' ) ) {
	class AIOWPSecurity_Utility_Htaccess {
		public static function getrules() {
			return '';
		}
	}
}

if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( $dir ) {
		return is_dir( $dir ) || mkdir( $dir, 0777, true );
	}
}

/** The files of the plugin, with the content that version 5.5.1 gives them. */
class Sfi_File {
	private $text;
	public function __construct( $text = '' ) {
		$this->text = $text;
	}
	public function get_contents() {
		return $this->text;
	}
}
class AIOWPSecurity_Block_Bootstrap extends Sfi_File {}
class AIOWPSecurity_Block_Muplugin extends Sfi_File {}
class AIOWPSecurity_Block_Userini extends Sfi_File {
	public function get_contents() {
		return "\n# Begin AIOWPSEC Firewall\nauto_prepend_file='" . ABSPATH . "aios-bootstrap.php'\n# End AIOWPSEC Firewall";
	}
}
class AIOWPSecurity_Block_Htaccess extends Sfi_File {
	public function get_contents() {
		return "\n# Begin AIOWPSEC Firewall\n\t<IfModule mod_php.c>\n\t\tphp_value auto_prepend_file '" . ABSPATH . "aios-bootstrap.php'\n\t</IfModule>\n# End AIOWPSEC Firewall";
	}
}
class AIOWPSecurity_Block_Litespeed extends AIOWPSecurity_Block_Htaccess {}
class AIOWPSecurity_Utility_Firewall {
	public static function get_bootstrap_path() {
		return ABSPATH . 'aios-bootstrap.php';
	}
	public static function get_bootstrap_file() {
		$d = "__DIR__.'/wp-content/";
		$f = $d . "plugins/all-in-one-wp-security-and-firewall/classes/firewall/wp-security-firewall.php'";
		return new AIOWPSecurity_Block_Bootstrap( "<?php\n\$GLOBALS['aiowps_firewall_rules_path'] = {$d}uploads/aios/firewall-rules/';\n\n\$GLOBALS['aiowps_firewall_data'] = array(\n\t'ABSPATH' => '" . ABSPATH . "',\n);\n\n// Begin AIOWPSEC Firewall\nif (file_exists($f)) {\n\tinclude_once($f);\n}\n// End AIOWPSEC Firewall\n" );
	}
	public static function get_muplugin_path() {
		return WPMU_PLUGIN_DIR . '/aios-firewall-loader.php';
	}
	public static function get_muplugin_file() {
		$b = self::get_bootstrap_path();
		return new AIOWPSecurity_Block_Muplugin( "<?php\n// Begin AIOWPSEC Firewall\nif (file_exists('$b')) {\n\tinclude_once('$b');\n}\n// End AIOWPSEC Firewall\n" );
	}
}

/** The settings of the plugin: an option, and a file for the firewall. */
class Sfi_Configs {
	public function load_config() {}
}
class Sfi_Rules {
	public static function get_file_content_prefix() {
		return "<?php __halt_compiler();\n";
	}
	public function __toString() {
		return ABSPATH . 'wp-content/uploads/aios/firewall-rules/settings.php';
	}
}

/** What stands for auto_prepend_file in a file. */
function sfi_line( $file ) {
	return is_file( $file ) && preg_match( "~auto_prepend_file[= ]*'([^']+)'~", (string) file_get_contents( $file ), $m ) ? $m[1] : '';
}

/**
 * A website with the plugin, and a server that reads files as a real one does: .user.ini is remembered for 5 minutes in each folder.
 *
 * @param string $sapi  Kind of PHP.
 * @param bool   $agree Nobody has set the plugin up.
 */
function sfi_site( $sapi = 'fpm-fcgi', $agree = true ) {
	foreach ( array( '.user.ini', '.htaccess', 'aios-bootstrap.php', 'pay.php' ) as $file ) {
		is_file( ABSPATH . $file ) && unlink( ABSPATH . $file );
	}
	wipe( WPMU_PLUGIN_DIR );
	foreach ( array( 'wp-content/uploads/aios/firewall-rules', 'wp-content/plugins/all-in-one-wp-security-and-firewall/classes/firewall' ) as $dir ) {
		is_dir( ABSPATH . $dir ) || mkdir( ABSPATH . $dir, 0777, true );
	}
	file_put_contents( ABSPATH . 'wp-content/plugins/all-in-one-wp-security-and-firewall/classes/firewall/wp-security-firewall.php', '<?php' );
	file_put_contents( (string) new Sfi_Rules(), Sfi_Rules::get_file_content_prefix() . '{"aiowps_6g_block_request":true}' );
	$GLOBALS['uploads']                = WP_CONTENT_DIR . '/uploads';
	$GLOBALS['options']                = array( 'active_plugins' => array( 'all-in-one-wp-security-and-firewall/wp-security.php' ), 'aio_wp_security_configs' => array( 'aiowps_enable_6g_firewall' => '1' ), 'home' => 'https://www.example.com', 'siteurl' => 'https://www.example.com' );
	$GLOBALS['wpdb']                   = new Fake_Db();
	$GLOBALS['cron']                   = array();
	$GLOBALS['hooks']                  = array();
	$GLOBALS['stub_multisite']         = false;
	$GLOBALS['main_site']              = true;
	$GLOBALS['aio_wp_security']        = (object) array( 'configs' => new Sfi_Configs() );
	$GLOBALS['aiowps_firewall_config'] = new Sfi_Rules();
	$GLOBALS['sfi_sapi']               = $sapi;
	$GLOBALS['sfi_name']               = '.user.ini';
	$GLOBALS['sfi_deaf']               = false; // The server does not follow the line.
	$GLOBALS['sfi_breaks']             = '';    // Where the firewall stops every page: trial, site.
	$GLOBALS['sfi_memory']             = array(); // Folder => time and what .user.ini said then.
	$GLOBALS['sfi_trials']             = 0;
	$GLOBALS['sfi_first']              = array();
	GuardNgin_Standard::$more          = array();
	sfi_new();
	$agree && GuardNgin_Standard::agree( 'aios' );
	$GLOBALS['server'] = static function ( $url ) {
		$path = trim( (string) parse_url( $url, PHP_URL_PATH ), '/' );
		if ( 0 === strpos( $path, 'guardngin-try-' ) ) {
			$GLOBALS['sfi_trials']++;
			$first = sfi_first( ABSPATH . $path . '/' );
			if ( $first && 'trial' === $GLOBALS['sfi_breaks'] ) {
				return array( 'code' => 500, 'headers' => array(), 'body' => '' );
			}
			preg_match( "~'word' => '(\w+)'~", (string) file_get_contents( ABSPATH . $path . '/index.php' ), $m );
			return array( 'code' => 200, 'headers' => array(), 'body' => json_encode( array( 'word' => $m[1], 'sapi' => $GLOBALS['sfi_sapi'], 'name' => $GLOBALS['sfi_name'], 'every' => 300, 'first' => ABSPATH . 'aios-bootstrap.php' === $first ) ) );
		}
		$first = sfi_first( ABSPATH );
		$bad   = $first && 'site' === $GLOBALS['sfi_breaks'] && is_file( $first ) && strpos( file_get_contents( $first ), 'include_once' );
		return array( 'code' => $bad ? 500 : 200, 'headers' => array(), 'body' => $bad ? '' : '<html><title>Shop</title></html>' );
	};
	$GLOBALS['ajax']   = static function () {
		return array( 'code' => 200, 'headers' => array(), 'body' => json_encode( array( 'version' => '8.3', 'modules' => array(), 'prepend' => sfi_first( ABSPATH ) ) ) );
	};
}
function sfi_put( $file, $text ) {
	is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0777, true );
	file_put_contents( $file, $text );
	return $file;
}
function sfi_new() {
	$p = new ReflectionProperty( 'GuardNgin_Standard_Firewall', 'php' );
	PHP_VERSION_ID < 80100 && $p->setAccessible( true );
	$p->setValue( null, array() );
	foreach ( array( 'start', 'slow' ) as $name ) {
		$p = new ReflectionProperty( 'GuardNgin_Standard', $name );
		PHP_VERSION_ID < 80100 && $p->setAccessible( true );
		$p->setValue( null, 0 );
	}
}

/** What PHP loads first in a folder. A file that is told so and is gone stops the page. @return string */
function sfi_first( $dir ) {
	if ( $GLOBALS['sfi_deaf'] ) {
		return '';
	}
	if ( 'fpm-fcgi' !== $GLOBALS['sfi_sapi'] ) {
		$is = sfi_line( $dir . '.htaccess' );
	} else {
		$now = microtime( true ) + $GLOBALS['slept'];
		if ( ! isset( $GLOBALS['sfi_memory'][ $dir ] ) || $GLOBALS['sfi_memory'][ $dir ][0] < $now - 300 ) {
			$GLOBALS['sfi_memory'][ $dir ] = array( $now, sfi_line( $dir . '.user.ini' ) );
		}
		$is = $GLOBALS['sfi_memory'][ $dir ][1];
	}
	if ( $is && ! is_file( $is ) ) {
		$GLOBALS['sfi_first'][] = 'every page stops: ' . $is;
	}
	return $is;
}
function sfi_do( $fix = 'standard-firewall', $by = 'automatic' ) {
	return GuardNgin_Fixes::apply( $fix, $by );
}
function sfi_all() {
	for ( $n = 0; $n < 40 && ! empty( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] ); $n++ ) {
		$GLOBALS['slept'] += max( 0, $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] - time() );
		unset( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] );
		sfi_new();
		GuardNgin_Standard_Timer::go_on();
	}
	return $n;
}
function sfi_points() {
	return array_column( GuardNgin_Check_Security::firewall(), 'status', 'id' );
}
/** Folders of a trial that are left. */
function sfi_left() {
	return glob( ABSPATH . 'guardngin-try-*' );
}

group( 'firewall: .user.ini, read every 5 minutes', static function () {
	sfi_site();
	file_put_contents( ABSPATH . '.user.ini', "memory_limit = 256M\n" );
	same( 'it does it by itself', array( 'standard-firewall' => 'fix' ), sfi_points() );
	sfi_first( ABSPATH ); // PHP has just read the old file.
	$r = sfi_do();
	same( 'not finished: PHP does not know it yet', array( false, true ), array( $r['ok'], ! empty( $r['half'] ) ) );
	same( 'tried in folders of their own, and these are gone', array( 2, array() ), array( $GLOBALS['sfi_trials'], sfi_left() ) );
	$n = sfi_all();
	$l = GuardNgin_Fixes::log()[0];
	same( "then it is set ($n more requests)", array( true, 'The early firewall: 1 setting is as in the standard now, and the website works as before.' ), array( $l['ok'], $l['message'] ) );
	same( 'the other lines stay', 0, strpos( file_get_contents( ABSPATH . '.user.ini' ), "memory_limit = 256M\n" ) );
	same( 'WordPress loads it too', true, is_file( WPMU_PLUGIN_DIR . '/aios-firewall-loader.php' ) );
	$r = GuardNgin_Fixes::undo( $l['key'] );
	same( 'Undo is ready at once', true, $r['ok'] );
	same( 'the line is gone, the file that runs first stays', array( "memory_limit = 256M\n", true, false ), array( file_get_contents( ABSPATH . '.user.ini' ), is_file( ABSPATH . 'aios-bootstrap.php' ), is_file( WPMU_PLUGIN_DIR . '/aios-firewall-loader.php' ) ) );
	sfi_all();
	same( 'no page was ever told to load a file that is not there', array(), $GLOBALS['sfi_first'] );
	same( 'nobody takes that file for one of a hacker', 'All-In-One Security', GuardNgin_Check_Security::firewall_of( ABSPATH . 'aios-bootstrap.php' ) );
	same( 'the same words with code behind them are', '', GuardNgin_Check_Security::firewall_of( ABSPATH . 'other.php' ) . GuardNgin_Check_Security::firewall_of( sfi_put( ABSPATH . 'aios-bootstrap.php', GuardNgin_Standard_Firewall::NONE . 'eval( $x );' ) ) );
	sfi_put( ABSPATH . 'aios-bootstrap.php', GuardNgin_Standard_Firewall::NONE );
	same( 'taken back', true, GuardNgin_Fixes::log()[0]['undone'] > 0 );
	same( 'a person wants it so', array( 'standard-firewall-other' => 'info' ), sfi_points() );
} );

group( 'firewall: .htaccess', static function () {
	foreach ( array( 'apache2handler', 'litespeed' ) as $sapi ) {
		sfi_site( $sapi );
		file_put_contents( ABSPATH . '.htaccess', "# BEGIN WordPress\n# END WordPress\n" );
		sfi_do();
		sfi_all();
		same( "$sapi: set", array( true, true, false ), array( GuardNgin_Fixes::log()[0]['ok'], '' !== sfi_line( ABSPATH . '.htaccess' ), is_file( ABSPATH . '.user.ini' ) ) );
		GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
		sfi_all();
		same( "$sapi: Undo gives the same file", "# BEGIN WordPress\n# END WordPress\n", file_get_contents( ABSPATH . '.htaccess' ) );
	}
} );

group( 'firewall: it does not work here', static function () {
	sfi_site();
	$GLOBALS['sfi_breaks'] = 'trial';
	sfi_put( ABSPATH . 'guardngin-try-killed/index.php', '<?php' );
	$r = sfi_do();
	same( 'WordPress stops in the trial folder: the website never got it', array( false, false, false, array() ), array( $r['ok'], is_file( ABSPATH . '.user.ini' ), is_file( ABSPATH . 'aios-bootstrap.php' ), sfi_left() ) );
	same( 'not tried again', array( 'standard-firewall-refused' => 'info' ), sfi_points() );
	sfi_site();
	$GLOBALS['sfi_deaf'] = true;
	sfi_do();
	sfi_all();
	same( 'the server does not follow the line', array( false, 1, false ), array( GuardNgin_Fixes::log()[0]['ok'], preg_match( '~does not load a file before every page~', GuardNgin_Fixes::log()[0]['message'] ), is_file( ABSPATH . '.user.ini' ) ) );
	sfi_site();
	$GLOBALS['sfi_name'] = '';
	$r = sfi_do();
	same( 'the server reads no .user.ini', array( false, 1, false ), array( $r['ok'], preg_match( '~hosting company~', $r['message'] ), is_file( ABSPATH . '.user.ini' ) ) );
	sfi_site( 'cli-server' );
	same( 'an unknown server', array( false, false ), array( sfi_do()['ok'], is_file( ABSPATH . '.user.ini' ) ) );

	sfi_site();
	sfi_first( ABSPATH );
	$GLOBALS['sfi_breaks'] = 'site';
	sfi_do();
	sfi_all();
	$page = $GLOBALS['server']( 'https://www.example.com/' )['code'];
	same( 'the website stops only after some minutes: back, and the pages come at once, before PHP reads the file again', array( false, '', array(), 200, true ), array( GuardNgin_Fixes::log()[0]['ok'], sfi_line( ABSPATH . '.user.ini' ), $GLOBALS['sfi_first'], $page, '' !== sfi_first( ABSPATH ) ) );
	same( 'and it does not call the team for that', 0, preg_match( '~Tell the team~', GuardNgin_Fixes::log()[0]['message'] ) );
} );

group( 'firewall: a person has to look', static function () {
	sfi_site( 'fpm-fcgi', false );
	same( 'somebody else has set the plugin up', array( 'standard-firewall-list' => 'ask' ), sfi_points() );
	sfi_site();
	file_put_contents( ABSPATH . 'pay.php', '<?php' );
	$i = GuardNgin_Check_Security::firewall()[0];
	same( 'a PHP file that is not from WordPress: the reason stands beside the button', array( 'standard-firewall-files', 'ask', true, 'team' ), array( $i['id'], $i['status'], false !== strpos( $i['detail'], 'pay.php' ), $i['who'] ) );
	sfi_do();
	same( 'not by itself', false, is_file( ABSPATH . '.user.ini' ) );
	unlink( ABSPATH . 'pay.php' );
	sfi_site();
	sfi_put( ABSPATH . 'wordfence-waf.php', '<?php' );
	file_put_contents( ABSPATH . '.user.ini', "auto_prepend_file = '" . ABSPATH . "wordfence-waf.php'\n" );
	$was = file_get_contents( ABSPATH . '.user.ini' );
	sfi_do( 'standard-firewall', 'Robin' );
	same( 'another firewall runs first', array( array( 'standard-firewall-other' => 'info' ), $was ), array( sfi_points(), file_get_contents( ABSPATH . '.user.ini' ) ) );
	unlink( ABSPATH . 'wordfence-waf.php' );
	sfi_site();
	sfi_put( ABSPATH . 'old/wp-load.php', '<?php' );
	same( 'another WordPress in a folder', array( 'standard-firewall-other' => 'info' ), sfi_points() );
	wipe( ABSPATH . 'old' );
	sfi_site();
	$GLOBALS['options']['aio_wp_security_configs'] = array();
	same( 'without rules there is nothing to run', array( 'standard-firewall-other' => 'info' ), sfi_points() );
	sfi_site();
	sfi_put( ABSPATH . 'aios-bootstrap.php', '<?php eval( $x );' );
	same( 'the file is not as the plugin writes it', array( 'security-aios-firewall' => 'ask' ), sfi_points() );
	same( 'then nothing is written over it', array( false, '<?php eval( $x );' ), array( sfi_do()['ok'], file_get_contents( ABSPATH . 'aios-bootstrap.php' ) ) );
} );

sfi_site();
unlink( (string) new Sfi_Rules() );
wipe( WPMU_PLUGIN_DIR );
$GLOBALS['server'] = null;
$GLOBALS['ajax']   = null;
unset( $GLOBALS['aio_wp_security'], $GLOBALS['aiowps_firewall_config'] );
