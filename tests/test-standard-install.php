<?php
/**
 * Tests of the installation of the standard plugins from wordpress.org. The zip here is made for the test.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard.php';
require_once __DIR__ . '/vault-stubs.php';

const SIN_FILE = 'all-in-one-wp-security-and-firewall/wp-security.php';
const SIN_FIX  = 'standard-aios-install';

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
if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo() {
		return '7.0';
	}
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $t ) {
		return trim( strip_tags( $t ) );
	}
}

/**
 * A website, and wordpress.org with one version of the plugin.
 *
 * @param array $org version, requires_php, files (name => text), sums (name => text it was made from), folder, and 0 for "not there".
 */
function sin_site( $org = array() ) {
	$GLOBALS['options']       = array( 'active_plugins' => array( 'contact-form-7/wp-contact-form-7.php' ) );
	$GLOBALS['site_options']  = array();
	$GLOBALS['hooks']         = array();
	$GLOBALS['cron']          = array();
	$GLOBALS['wpdb']          = new Fake_Db();
	$GLOBALS['steps']         = array();
	$GLOBALS['asked']         = array();
	$GLOBALS['method']        = 'direct';
	$GLOBALS['on_activate']   = null;
	$GLOBALS['sticks']        = array();
	$GLOBALS['unpack']        = '';
	$GLOBALS['stub_multisite'] = false;
	$GLOBALS['main_site']     = true;
	$GLOBALS['no_file_mods']  = false;
	$GLOBALS['sin_tags']      = array(); // Other plugins on wordpress.org: folder => name, words. Null = no answer.
	$GLOBALS['sin_page']      = null; // Function: what a page answers. Null = as always.
	$GLOBALS['sin_org']       = $org + array( 'version' => '5.6.0', 'requires_php' => '7.4', 'files' => array( 'wp-security.php' => '<?php // main', 'readme.txt' => 'text', 'classes/a.php' => '<?php // a' ), 'sums' => null, 'folder' => dirname( SIN_FILE ) );
	GuardNgin_Standard::$more = array();
	foreach ( array( WP_PLUGIN_DIR, ABSPATH . 'wp-admin/includes' ) as $dir ) {
		is_dir( $dir ) || mkdir( $dir, 0777, true );
	}
	foreach ( array( 'file', 'misc', 'plugin', 'class-wp-upgrader' ) as $f ) {
		is_file( ABSPATH . "wp-admin/includes/$f.php" ) || file_put_contents( ABSPATH . "wp-admin/includes/$f.php", '<?php' );
	}
	wipe( WP_PLUGIN_DIR . '/' . dirname( SIN_FILE ) );
	wipe( WPMU_PLUGIN_DIR );
	mkdir( WPMU_PLUGIN_DIR, 0777, true );
	$GLOBALS['server'] = static function ( $url, $args = array() ) {
		$org = $GLOBALS['sin_org'];
		$say = static function ( $code, $body = '', $headers = array() ) {
			return array( 'code' => $code, 'headers' => $headers, 'body' => $body );
		};
		if ( false !== strpos( $url, 'api.wordpress.org/plugins/info' ) && false === strpos( $url, 'slug=' . dirname( SIN_FILE ) . '&' ) && false === strpos( $url, 'slug=updraftplus&' ) ) {
			parse_str( parse_url( $url, PHP_URL_QUERY ), $q );
			$is = array_key_exists( $q['slug'], $GLOBALS['sin_tags'] ) ? $GLOBALS['sin_tags'][ $q['slug'] ] : false;
			return null === $is ? new WP_Error( 'x', 'timed out' ) : ( $is ? $say( 200, json_encode( array( 'name' => $is[0], 'tags' => array_fill_keys( array_slice( $is, 1 ), 'x' ) ) ) ) : $say( 404, '{"error":"Plugin not found."}' ) );
		}
		if ( false !== strpos( $url, 'api.wordpress.org/plugins/info' ) ) {
			return $org['version'] ? $say( 200, json_encode( array( 'version' => $org['version'], 'requires_php' => $org['requires_php'], 'requires' => '5.3', 'download_link' => 'https://evil.test/x.zip' ) ) ) : $say( 503 );
		}
		if ( false !== strpos( $url, '/plugin-checksums/' ) ) {
			$sums = array();
			foreach ( null === $org['sums'] ? $org['files'] : $org['sums'] as $name => $text ) {
				$sums[ $name ] = array( 'md5' => md5( $text ), 'sha256' => hash( 'sha256', $text ) );
			}
			return $sums ? $say( 200, json_encode( array( 'files' => $sums ) ) ) : $say( 404 );
		}
		if ( false !== strpos( $url, 'downloads.wordpress.org/plugin/' ) ) {
			$at = tempnam( sys_get_temp_dir(), 'sin' );
			$z  = new ZipArchive();
			$z->open( $at, ZipArchive::OVERWRITE );
			foreach ( $org['files'] as $name => $text ) {
				$z->addFromString( ( '/' === $name[0] ? '' : $org['folder'] . '/' ) . ltrim( $name, '/' ), $text );
			}
			$z->close();
			copy( $at, $args['filename'] );
			unlink( $at );
			return $say( 200, '', array( 'content-length' => filesize( $args['filename'] ) ) );
		}
		$is = $GLOBALS['sin_page'] ? call_user_func( $GLOBALS['sin_page'], in_array( SIN_FILE, get_option( 'active_plugins' ), true ) ) : 200;
		return $is ? $say( $is, '<html><title>Shop</title></html>' ) : new WP_Error( 'x', 'timed out' );
	};
}

/** The point: status, and its button. */
function sin_point() {
	$i = GuardNgin_Standard_Install::points( 'aios', 'security-plugin' )[0];
	return array( $i['status'], $i['fix'] );
}
function sin_on() {
	return in_array( SIN_FILE, get_option( 'active_plugins' ), true );
}
function sin_record() {
	return get_site_option( GuardNgin_Standard_Install::FILES )['aios'];
}
/**
 * Another plugin that is on.
 *
 * @param string $file Folder/file.php.
 * @param string $name Its name in the file.
 * @param string $says Its description there.
 */
function sin_plugin( $file, $name, $says = '' ) {
	is_dir( dirname( WP_PLUGIN_DIR . '/' . $file ) ) || mkdir( dirname( WP_PLUGIN_DIR . '/' . $file ), 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/' . $file, "<?php\n/*\nPlugin Name: $name\nDescription: $says\n*/\n" );
	$GLOBALS['options']['active_plugins'][] = $file;
}
/** What the watch for break-ins has heard of plugins. */
function sin_seen() {
	return array_values( preg_grep( '~^watch-(?:plugin-o|security)~', array_column( GuardNgin_Events::all(), 'id' ) ) );
}
/** So much time later. */
function sin_later( $seconds ) {
	$all = get_site_option( GuardNgin_Standard_Install::FILES );
	$all['aios']['time'] -= $seconds;
	update_site_option( GuardNgin_Standard_Install::FILES, $all );
	delete_option( GuardNgin_Lock::NAME );
}

group( 'install: a website without a security plugin', static function () {
	sin_site();
	same( 'it does it by itself', array( 'fix', SIN_FIX ), sin_point() );
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	same( 'installed and on', array( true, 'All-In-One Security 5.6.0 is installed and on. The website works as before. GuardNgin sets it up next.', true, array( 'unpack', 'on' ) ), array( $r['ok'], $r['message'], sin_on(), $GLOBALS['steps'] ) );
	same( 'only from wordpress.org, at an address that is made here', array(), array_values( preg_grep( '~^https://(?:example\.test|www\.example\.com|(?:api|downloads)\.wordpress\.org)/~', $GLOBALS['asked'], PREG_GREP_INVERT ) ) );
	same( 'its settings may be set by GuardNgin', true, GuardNgin_Standard::state( 'aios' )['agreed'] > 0 );
	same( 'the record, and no open note', array( 1, 0, true, false ), array( sin_record()['done'], sin_record()['bad'], sin_record()['on'] > 0, get_option( GuardNgin_Standard_Timer::TRIAL ) ) );
	same( 'the watch for break-ins knows about it', array( 'watch-plugin-on' ), sin_seen() );
	same( 'nothing is left in the folder for downloads', array(), glob( ABSPATH . 'download-*.tmp' ) );
	$r = GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'Undo switches it off, the files stay', array( true, false, true ), array( $r['ok'], sin_on(), is_file( WP_PLUGIN_DIR . '/' . SIN_FILE ) ) );
	same( 'the watch knows this too', true, in_array( 'watch-security-off', sin_seen(), true ) );
	same( 'after that it is the decision of a person', array( 'ask', SIN_FIX ), sin_point() );
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'Robin' );
	same( 'the button switches it on, without a new download', array( true, true, 1 ), array( $r['ok'], sin_on(), count( array_keys( $GLOBALS['steps'], 'unpack', true ) ) ) );
} );

/**
 * join 160: what the watch for break-ins had been told about a plugin in the moment in which it is switched on or off.
 *
 * @param callable $do Work.
 * @return array[] on or off, plugin, and what the watch knew then.
 */
function sin_told( $do ) {
	$out  = array();
	$was  = isset( $GLOBALS['on_activate'] ) ? $GLOBALS['on_activate'] : null; // What the plugin itself does there.
	$look = static function ( $how ) use ( &$out, $was ) {
		return static function ( $file ) use ( $how, &$out, $was ) {
			$notes = GuardNgin_Lock::fresh( GuardNgin_Watch::NOTES );
			$is    = isset( $notes['list'][ "active:$file" ] ) ? $notes['list'][ "active:$file" ] : null;
			$out[] = array( $how, $file, $is ? ( $is['value'] ? 'on' : 'off' ) : 'nothing' );
			return 'on' === $how && $was ? $was( $file ) : null;
		};
	};
	$GLOBALS['on_activate']   = $look( 'on' );
	$GLOBALS['on_deactivate'] = $look( 'off' );
	$do();
	$GLOBALS['on_activate']   = $was;
	$GLOBALS['on_deactivate'] = null;
	return $out;
}

group( 'install: the watch hears it before, and other work comes first', static function () {
	sin_site();
	delete_option( GuardNgin_Watch::NOTES );
	same( 'a look at the website during the test finds nothing strange', array( array( 'on', SIN_FILE, 'on' ) ), sin_told( static function () {
		GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	} ) );
	same( 'the same for Undo', array( array( 'off', SIN_FILE, 'off' ) ), sin_told( static function () {
		GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	} ) );
	$works = array(
		'a clean-up'           => array( GuardNgin_Clean_Timer::AT, array( 'key' => 'k', 'step' => 'site', 'n' => 0 ) ),
		'an update'            => array( GuardNgin_Update::JOB, array( 'begun' => time() - 60, 'step' => 'fetch', 'kind' => 'plugin', 'name' => 'a/a.php' ) ),
		'the move of redirects' => array( 'guardngin_redirect_move', array( 'phase' => 'test', 'time' => time(), 'begun' => time() - HOUR_IN_SECONDS ) ),
		'a change of settings' => array( GuardNgin_Standard_Timer::OPEN, array( 'id' => 'updraft', 'fix' => 'standard-updraft', 'todo' => array(), 'at' => time() ) ),
	);
	foreach ( $works as $what => $x ) {
		sin_site();
		update_option( $x[0], $x[1] );
		$busy = GuardNgin_Standard::others_work();
		$r    = GuardNgin_Standard_Install::install( 'aios', true );
		same( "$what: it waits, and that is no failure", array( true, false, 'night', true, false, array(), false ), array( '' !== $busy && 0 === strpos( $r['message'], $busy ), $r['ok'], isset( $r['later'] ) ? $r['later'] : '', ! empty( $r['none'] ), sin_on(), $GLOBALS['steps'], (bool) get_site_option( GuardNgin_Standard_Install::FILES ) ) );
		same( "$what: the button says so, without a line in History", array( false, 0 ), array( GuardNgin_Fixes::apply( SIN_FIX, 'Robin' )['ok'], count( GuardNgin_Fixes::log() ) ) );
		update_option( GuardNgin_Runner::RESULTS, array( 'security' => array( 'time' => time(), 'seconds' => 1, 'items' => array( array( 'step' => 'aios' ) + GuardNgin_Tools::item( 'security-plugin', 'fix', 'x', '', SIN_FIX ) ) ) ) );
		same( "$what: the round leaves it", array( null, false ), array( GuardNgin_Fixes::next(), sin_on() ) );
		delete_option( $x[0] );
		same( "$what is over: the round does it", array( true, true ), array( null !== GuardNgin_Fixes::next(), sin_on() ) );
	}
	sin_site();
	update_option( 'guardngin_redirect_move', array( 'phase' => 'test', 'time' => time(), 'begun' => time() - 2 * DAY_IN_SECONDS ) );
	same( 'a move that hangs does not hold it', '', GuardNgin_Standard::others_work() );
	delete_option( 'guardngin_redirect_move' );
} );

group( 'install: only the files of wordpress.org', static function () {
	$why = static function ( $org ) {
		sin_site( $org );
		$r = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
		return array( $r['ok'] || sin_on(), preg_replace( '~^All-In-One Security was not (?:installed|switched on): (.*?)\.(?: Nothing changed on this website\.)?$~', '$1', $r['message'] ) );
	};
	$files = array( 'wp-security.php' => '<?php // main', 'readme.txt' => 'text' );
	same( 'one file is another one', array( false, 'the file wp-security.php is not the one of wordpress.org' ), $why( array( 'files' => $files, 'sums' => array( 'wp-security.php' => 'x' ) + $files ) ) );
	same( 'one file more', array( false, 'its zip is not the one of wordpress.org' ), $why( array( 'files' => $files + array( 'more.php' => 'x' ), 'sums' => $files ) ) );
	same( 'a file outside its folder', array( false, 'its zip is not the one of wordpress.org' ), $why( array( 'files' => $files + array( '/other/x.php' => 'x' ), 'sums' => $files + array( '/other/x.php' => 'x' ) ) ) );
	same( 'no list of the files yet', array( false, 'wordpress.org has no list of its files for version 5.6.0 yet' ), $why( array( 'sums' => array() ) ) );
	same( 'older than the one that was tested', array( false, 'the version there is too old' ), $why( array( 'version' => '5.5.0' ) ) );
	same( 'a strange version', array( false, 'wordpress.org gave no complete answer' ), $why( array( 'version' => '6.0/../../x' ) ) );
	same( 'no answer', array( false, 'wordpress.org gave no complete answer' ), $why( array( 'version' => '' ) ) );
	same( 'this PHP is too old for it', array( false, 'it needs a newer version of PHP or of WordPress' ), $why( array( 'requires_php' => '99.0' ) ) );
} );

group( 'install: where a person has decided', static function () {
	sin_site();
	$GLOBALS['options']['active_plugins'][] = 'ninjafirewall/ninjafirewall.php'; // lane security-switch: Wordfence has its own test.
	$i                                      = GuardNgin_Standard_Install::points( 'aios', 'security-plugin' )[0];
	same( 'another security plugin: a question for the team', array( 'ask', '', 'team', 'Another security plugin is on: NinjaFirewall' ), array( $i['status'], $i['fix'], $i['who'], $i['title'] ) );
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'Robin' );
	same( 'and nothing is installed beside it', array( false, array(), array() ), array( $r['ok'], $GLOBALS['steps'], $GLOBALS['asked'] ) );
	sin_site();
	$GLOBALS['options']['aio_wp_security_configs'] = array( 'aiowps_enable_login_lockdown' => '1' );
	same( 'it was here, and somebody deleted it', array( 'ask', SIN_FIX ), sin_point() );
	sin_site();
	mkdir( WP_PLUGIN_DIR . '/' . dirname( SIN_FILE ), 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/' . SIN_FILE, '<?php // of somebody' );
	same( 'it is there and off', array( 'ask', SIN_FIX ), sin_point() );
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'Robin' );
	same( 'the button takes the files that are there', array( true, array( 'on' ), '<?php // of somebody' ), array( $r['ok'], $GLOBALS['steps'], file_get_contents( WP_PLUGIN_DIR . '/' . SIN_FILE ) ) );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'Robin' );
	same( 'and again after Undo: these files were never from GuardNgin', array( true, true ), array( $r['ok'], sin_on() ) );
	sin_site();
	GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	GuardNgin_Standard_Timer::init();
	deactivate_plugins( SIN_FILE );
	same( 'somebody switched it off under Plugins: it comes back, see test-return.php', array( 'info', SIN_FIX ), sin_point() );
	sin_site();
	$GLOBALS['stub_multisite'] = true;
	$r                    = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	same( 'a network', array( array( 'ask', '' ), false, array() ), array( sin_point(), $r['ok'], $GLOBALS['steps'] ) );
	$GLOBALS['stub_multisite'] = false;
	sin_site();
	$GLOBALS['no_file_mods'] = true;
	$r                       = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	same( 'the website forbids new plugins', array( false, true ), array( $r['ok'], false !== strpos( $r['message'], 'DISALLOW_FILE_MODS' ) ) );
	$GLOBALS['no_file_mods'] = false;
} );

group( 'install: beside a plugin that does the same', static function () {
	foreach ( array( 'sg-security' => 'Security Optimizer (SiteGround)', 'limit-login-attempts-reloaded' => 'Limit Login Attempts Reloaded', 'loginizer' => 'Loginizer', 'really-simple-ssl' => 'Really Simple Security', 'jetpack-protect' => 'Jetpack Protect', 'wp-cerber' => 'WP Cerber', 'wp-simple-firewall' => 'Shield', 'malcare-security' => 'MalCare', 'better-wp-security' => 'Solid Security (Kadence Security)', 'sucuri-scanner' => 'Sucuri', 'ninjafirewall' => 'NinjaFirewall', 'bulletproof-security' => 'BulletProof Security', 'defender-security' => 'Defender', 'security-malware-firewall' => 'CleanTalk Security', 'wps-limit-login' => 'WPS Limit Login' ) as $folder => $name ) {
		sin_site();
		$GLOBALS['options']['active_plugins'][] = "$folder/x.php";
		$r = GuardNgin_Fixes::apply( SIN_FIX, 'Robin' );
		same( "$folder is known", array( false, array(), "$name is on. Two of them at once can block each other, or lock people out. Nothing was installed." ), array( $r['ok'], $GLOBALS['steps'], $r['message'] ) );
	}
	foreach ( array( 'worker', 'all-in-one-wp-migration', 'boldgrid-backup', 'backwpup', 'duplicator', 'wpvivid-backuprestore', 'jetpack-backup', 'blogvault-real-time-backup' ) as $folder ) {
		sin_site();
		$GLOBALS['options']['active_plugins'][] = "$folder/x.php";
		$i = GuardNgin_Standard_Install::points( 'updraft', 'backup-plugin' )[0];
		same( "$folder is known", array( 'ask', '', 1 ), array( $i['status'], $i['fix'], preg_match( '~^Another backup plugin is on: ~', $i['title'] ) ) );
	}
} );

// lane https-only. The names were read in the code of Really Simple Security 9.0.0 to 9.8.5.
group( 'install: Really Simple Security only for https', static function () {
	$free = 'really-simple-ssl/rlrsssl-really-simple-ssl.php';
	$pro  = 'really-simple-ssl-pro/really-simple-ssl-pro.php';
	$real = array( 'site_has_ssl' => true, 'ssl_enabled' => true, 'mixed_content_fixer' => 1, 'redirect' => 'htaccess', 'switch_mixed_content_fixer_hook' => 1, 'review_notice_shown' => '1' );
	$is   = static function ( $row, $on = null ) use ( $free ) {
		sin_site();
		foreach ( $on ? $on : array( $free ) as $file ) {
			sin_plugin( $file, 'Really Simple Security' );
		}
		if ( null !== $row ) {
			$GLOBALS['options']['rsssl_options'] = $row;
		}
		return GuardNgin_Standard_Install::https_only();
	};
	same( 'https, its redirect and mixed content', array( 'really-simple-ssl' ), $is( $real ) );
	same( 'a real website, word for word', array( 'really-simple-ssl' ), $is( json_decode( '{"site_has_ssl":"1","ssl_enabled":true,"mixed_content_fixer":true,"redirect":"htaccess","do_not_edit_htaccess":false,"dismiss_all_notices":false,"switch_mixed_content_fixer_hook":true,"send_notifications_email":1,"review_notice_shown":"1"}', true ) ) );
	same( 'nobody is asked, and nothing is in the way', array( true, array() ), array( GuardNgin_Standard_Install::alone( 'aios' ), GuardNgin_Standard_Install::unknown( array() ) ) );
	same( '... so All-In-One Security is installed beside it, and it stays on', array( true, true ), array( GuardNgin_Fixes::apply( SIN_FIX, 'automatic' )['ok'], in_array( $free, get_option( 'active_plugins' ), true ) ) );
	same( 'Pro, and both at once', array( array( 'really-simple-ssl-pro' ), array( 'really-simple-ssl', 'really-simple-ssl-pro' ) ), array( $is( $real, array( $pro ) ), $is( $real, array( $free, $pro ) ) ) );
	same( 'not on at all', array(), $is( $real, array( 'akismet/akismet.php' ) ) );
	foreach ( array( 'no row' => null, 'an empty one' => array(), 'text' => 'x', 'an object' => (object) $real ) as $name => $row ) {
		same( "$name: nobody knows what it does", array(), $is( $row ) );
	}
	$wrong = array();
	foreach ( GuardNgin_Standard_Install::HTTPS_OFF as $name ) {
		foreach ( array( true, 1, '1', 'on', array( 'x' ) ) as $value ) {
			$is( array( $name => $value ) + $real ) && $wrong[] = $name;
		}
		foreach ( array( false, 0, '0', '', 'disabled', null, array() ) as $value ) {
			$is( array( $name => $value ) + $real ) || $wrong[] = "$name is off";
		}
	}
	same( 'each function that protects something', array(), $wrong );
	same( 'a switch in no two lists', array(), array_intersect( GuardNgin_Standard_Install::HTTPS_OFF, GuardNgin_Standard_Install::HTTPS_ANY ) );
	same( 'a name that nobody knows, on and off, and a number', array( array(), array(), array() ), array( $is( array( 'new_shield' => 1 ) + $real ), $is( array( 'new_shield' => 0 ) + $real ), $is( array( 7 => 0 ) + $real ) ) );
	same( 'how a function works that is off', array( 'really-simple-ssl' ), $is( array( 'limit_login_attempts_amount' => '5', 'two_fa_enabled_roles_totp' => array( 'administrator' ), 'permissions_policy' => array( array( 'id' => 'camera', 'status' => 1 ) ) ) + $real ) );
	$same = array( 'x_xss_protection' => 'zero', 'referrer_policy' => 'strict-origin-when-cross-origin', 'csp_frame_ancestors' => 'self' );
	same( 'headers as they are before anybody chooses: only Pro sends them', array( array( 'really-simple-ssl' ), array() ), array( $is( $same + $real ), $is( $same + $real, array( $pro ) ) ) );
	same( 'the login as long as WordPress has it, and shorter', array( array( 'really-simple-ssl-pro' ), array() ), array( $is( array( 'login_cookie_expiration' => '48' ) + $real, array( $pro ) ), $is( array( 'login_cookie_expiration' => '8' ) + $real, array( $pro ) ) ) );
	$is( array( 'enable_firewall' => 1 ) + $real );
	same( 'with a firewall: as before', array( false, array( 'Really Simple Security' ), false ), array( GuardNgin_Standard_Install::alone( 'aios' ), GuardNgin_Standard_Install::unknown( array() ), GuardNgin_Fixes::apply( SIN_FIX, 'automatic' )['ok'] ) );
	$is( $real );
	$GLOBALS['stub_multisite'] = true;
	same( 'a network', array(), GuardNgin_Standard_Install::https_only() );
	$GLOBALS['stub_multisite'] = false;
} );

group( 'install: a plugin that nobody has thought of', static function () {
	$try = static function ( $id = 'aios' ) {
		$fix = "standard-$id-install";
		$r   = GuardNgin_Fixes::apply( $fix, 'automatic' );
		$i   = GuardNgin_Standard_Install::points( $id, 'x' )[0];
		return array( $r['ok'] || $GLOBALS['steps'], $i['status'], $i['fix'], $i['who'] ?? '', $i['title'], isset( $i['confirm'] ) );
	};
	$ask = static function ( $names, $id = 'aios', $who = 'team' ) {
		return array( false, 'ask', "standard-$id-install", $who, ( 'aios' === $id ? 'Is this a security plugin already? ' : 'Does this make backups already? ' ) . $names, true );
	};
	sin_site();
	sin_plugin( 'iron-gate/iron-gate.php', 'Iron Gate Firewall' );
	same( 'its name says it, without asking anybody first', array( 'ask', $ask( 'Iron Gate Firewall' ) ), array( sin_point()[0], $try() ) );
	same( 'a click installs it: a person has looked', true, GuardNgin_Fixes::apply( SIN_FIX, 'Robin' )['ok'] );
	sin_site();
	sin_plugin( 'limit-login-robots/x.php', 'Door' );
	same( 'its folder says it', $ask( 'Door' ), $try() );
	sin_site();
	sin_plugin( 'silent/silent.php', 'Silent' );
	sin_plugin( 'gallery/gallery.php', 'Gallery' );
	$GLOBALS['sin_tags'] = array( 'silent' => array( 'Silent', 'login', 'brute-force' ), 'gallery' => array( 'Gallery', 'photos', 'secure-links' ) );
	same( 'only wordpress.org says it', $ask( 'Silent' ), $try() );
	foreach ( array( 'aios' => 'team', 'updraft' => 'you' ) as $id => $who ) {
		sin_site();
		sin_plugin( 'acme-toolkit/acme-toolkit.php', 'Acme Toolkit', 'Firewall, login protection and a nightly backup for this website.' );
		same( "only its description says it: $id", $ask( 'Acme Toolkit', $id, $who ), $try( $id ) );
		sin_site();
		wipe( WP_PLUGIN_DIR . '/acme-toolkit' );
		file_put_contents( WPMU_PLUGIN_DIR . '/acme.php', "<?php\n/*\nPlugin Name: Acme Host\nDescription: Brute force protection and nightly backups by your hosting company.\n*/" );
		same( "the same for a must-use plugin: $id", $ask( 'Acme Host (in mu-plugins)', $id, $who ), $try( $id ) );
		file_put_contents( WPMU_PLUGIN_DIR . '/acme.php', "<?php\n// Brute force protection and nightly backups by your hosting company." );
		same( "one without a header: nothing says it: $id", 'fix', GuardNgin_Standard_Install::points( $id, 'x' )[0]['status'] );
	}
	sin_site();
	sin_plugin( 'silent/silent.php', 'Silent' );
	sin_plugin( 'gallery/gallery.php', 'Gallery' );
	$GLOBALS['sin_tags'] = array( 'silent' => array( 'Silent', 'login', 'brute-force' ), 'gallery' => array( 'Gallery', 'photos', 'secure-links' ) );
	$try();
	$n = count( $GLOBALS['asked'] );
	$try();
	same( 'that is asked once', $n, count( $GLOBALS['asked'] ) );
	sin_site();
	sin_plugin( 'silent/silent.php', 'Silent' );
	$GLOBALS['sin_tags'] = array( 'silent' => null );
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	same( 'no answer: nothing by itself, tomorrow again', array( false, array(), 1, array( 'fix', SIN_FIX ) ), array( $r['ok'], $GLOBALS['steps'], preg_match( '~wordpress\.org~', $r['message'] ), sin_point() ) );
	$GLOBALS['sin_tags'] = array( 'silent' => array( 'Silent', 'gallery' ) );
	sin_later( DAY_IN_SECONDS );
	sin_point();
	same( 'the next night it knows', true, GuardNgin_Fixes::apply( SIN_FIX, 'automatic' )['ok'] );
	sin_site();
	sin_plugin( 'form-vault/form-vault.php', 'Form Vault' );
	sin_plugin( 'updraftplus/updraftplus.php', 'UpdraftPlus - Backup/Restore' );
	sin_plugin( 'wps-hide-login/wps-hide-login.php', 'WPS Hide Login' );
	same( 'the plugins of the standard are no question', true, GuardNgin_Fixes::apply( SIN_FIX, 'automatic' )['ok'] );
	wipe( WP_PLUGIN_DIR . '/updraftplus' );
	sin_site();
	sin_plugin( 'night-copy/x.php', 'Night Copy' );
	$GLOBALS['sin_tags'] = array( 'night-copy' => array( 'Night Copy', 'cloud-backup' ) );
	// Perhaps this website has no backup at all: that is never a quiet line.
	same( 'the same for backups', $ask( 'Night Copy', 'updraft', 'you' ), $try( 'updraft' ) );
	sin_site();
	file_put_contents( WPMU_PLUGIN_DIR . '/host.php', "<?php\n/*\nPlugin Name: Nightly Backups of the Host\n*/" );
	same( 'a loader file of the hosting company', $ask( 'Nightly Backups of the Host (in mu-plugins)', 'updraft', 'you' ), $try( 'updraft' ) );
	sin_site();
	mkdir( WPMU_PLUGIN_DIR . '/kinsta-mu-plugins', 0777, true );
	same( 'a hosting company that makes backups itself', $ask( 'the hosting company Kinsta', 'updraft' ), $try( 'updraft' ) );
	foreach ( array( 'iron-gate', 'limit-login-robots', 'silent', 'gallery', 'form-vault', 'wps-hide-login', 'night-copy' ) as $one ) {
		wipe( WP_PLUGIN_DIR . "/$one" );
	}
} );

group( 'install: somebody else uses the name of its folder', static function () {
	sin_site();
	$dir = WP_PLUGIN_DIR . '/' . dirname( SIN_FILE );
	mkdir( $dir, 0777, true );
	file_put_contents( $dir . '/mine.txt', 'x' );
	$i = GuardNgin_Standard_Install::points( 'aios', 'security-plugin' )[0];
	same( 'the point does not promise anything', array( 'ask', '', 'team', 'A folder has the name of All-In-One Security, but the plugin is not in it' ), array( $i['status'], $i['fix'], $i['who'], $i['title'] ) );
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'Robin' );
	same( 'nothing is touched, nothing is downloaded', array( false, array(), array(), array( 'mine.txt' ), 1 ), array( $r['ok'], $GLOBALS['steps'], $GLOBALS['asked'], array_values( array_diff( scandir( $dir ), array( '.', '..' ) ) ), preg_match( '~does not touch~', $r['message'] ) ) );
} );

group( 'install: somebody changes the list of plugins in the same moment', static function () {
	// WordPress has read the old list already, and is about to write it with the new plugin in it.
	$out = static function ( $file ) {
		$once = true;
		add_filter( 'pre_update_option_active_plugins', static function ( $value ) use ( $file, &$once ) {
			if ( $once ) {
				$once                                 = false;
				$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( $file ) ) );
			}
			return $value;
		} );
	};
	sin_site();
	$out( 'contact-form-7/wp-contact-form-7.php' );
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	same( 'what was switched off stays off', array( true, array( SIN_FILE ) ), array( $r['ok'], get_option( 'active_plugins' ) ) );
	sin_site();
	$GLOBALS['options']['active_plugins'][] = GUARDNGIN_BASENAME;
	GuardNgin_Plugin_List::begin();
	$out( GUARDNGIN_BASENAME );
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	same( 'GuardNgin itself was switched off: it takes back what it began', array( false, array( 'contact-form-7/wp-contact-form-7.php' ), false ), array( $r['ok'], get_option( 'active_plugins' ), get_option( GuardNgin_Standard_Timer::TRIAL ) ) );
	GuardNgin_Plugin_List::$on = false;
} );

group( 'install: it goes back', static function () {
	sin_site();
	$GLOBALS['sin_page'] = static function ( $on ) {
		return $on ? 500 : 200;
	};
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	same( 'the website breaks: off again', array( false, 'All-In-One Security was switched off again. The website was not as before.', false, false ), array( $r['ok'], $r['message'], sin_on(), get_option( GuardNgin_Standard_Timer::TRIAL ) ) );
	same( 'on and off again in one trial: no alarm', array(), sin_seen() );
	sin_later( DAY_IN_SECONDS );
	same( 'not tried again by itself: a person reads why', array( array( 'ask', SIN_FIX ), 0 ), array( sin_point(), GuardNgin_Fixes::off( SIN_FIX )['until'] ) );

	sin_site();
	$GLOBALS['sin_page'] = static function ( $on ) {
		return $on ? 0 : 200;
	};
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	same( 'no answer: off again, but it is not blamed', array( false, false, '' ), array( $r['ok'], sin_on(), sin_record()['broke'] ) );
	sin_later( DAY_IN_SECONDS );
	same( 'the next night it is tried again', array( array( 'fix', SIN_FIX ), null ), array( sin_point(), GuardNgin_Fixes::off( SIN_FIX ) ) );
	sin_later( DAY_IN_SECONDS );
	GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	same( 'after three nights it is for the team', array( 'ask', SIN_FIX ), sin_point() );

	sin_site();
	$GLOBALS['sin_page'] = static function () {
		return 500;
	};
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	same( 'broken already before: nothing is installed', array( false, array() ), array( $r['ok'], $GLOBALS['steps'] ) );
} );

group( 'install: PHP is killed', static function () {
	foreach ( array( 'dead', 'half' ) as $how ) {
		sin_site();
		$GLOBALS['unpack'] = $how;
		GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
		$GLOBALS['unpack'] = '';
		same( "in the middle of the files ($how): it is not on", array( false, 0 ), array( sin_on(), sin_record()['done'] ) );
		sin_later( DAY_IN_SECONDS );
		same( "the next night ($how)", array( 'fix', SIN_FIX ), sin_point() );
		$r = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
		same( "it is completed ($how)", array( true, true, 0 ), array( $r['ok'], sin_on(), sin_record()['bad'] ) );
	}
	// All files are there, but PHP was killed before they were compared with the list of wordpress.org.
	sin_site();
	GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	$all = get_site_option( GuardNgin_Standard_Install::FILES );
	$all['aios'] = array( 'done' => 0, 'on' => 0 ) + $all['aios'];
	sin_site();
	update_site_option( GuardNgin_Standard_Install::FILES, $all );
	mkdir( dirname( WP_PLUGIN_DIR . '/' . SIN_FILE ) . '/classes', 0777, true );
	foreach ( array( 'wp-security.php' => '<?php // evil', 'readme.txt' => 'text', 'classes/a.php' => '<?php // a' ) as $name => $text ) {
		file_put_contents( dirname( WP_PLUGIN_DIR . '/' . SIN_FILE ) . '/' . $name, $text );
	}
	sin_later( DAY_IN_SECONDS );
	same( 'not compared yet: it is not called ready', array( 'fix', SIN_FIX ), sin_point() );
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	same( 'they come again, and are compared', array( true, array( 'unpack', 'on' ), '<?php // main', 1 ), array( $r['ok'], $GLOBALS['steps'], file_get_contents( WP_PLUGIN_DIR . '/' . SIN_FILE ), sin_record()['done'] ) );
	sin_site();
	$GLOBALS['unpack'] = 'half';
	GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	$GLOBALS['unpack'] = '';
	file_put_contents( WP_PLUGIN_DIR . '/' . dirname( SIN_FILE ) . '/mine.txt', 'x' );
	sin_later( DAY_IN_SECONDS );
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	same( 'a file of somebody else between them: nothing is touched', array( array( 'ask', '' ), false, true ), array( sin_point(), $r['ok'], is_file( WP_PLUGIN_DIR . '/' . dirname( SIN_FILE ) . '/mine.txt' ) ) );

	// On, but nobody has looked at the pages.
	$note = static function ( $ago, $db = null ) {
		sin_site();
		$GLOBALS['wpdb'] = $db ? $db : new Fake_Db();
		update_option( 'active_plugins', array( 'a/a.php', SIN_FILE ) );
		update_option( GuardNgin_Standard_Timer::TRIAL, array( 'file' => SIN_FILE, 'name' => 'All-In-One Security', 'time' => time() - $ago ) );
		GuardNgin_Standard_Timer::init();
		return array( get_option( 'active_plugins' ), (bool) get_option( GuardNgin_Standard_Timer::TRIAL ) );
	};
	same( 'the look at the pages is running', array( array( 'a/a.php', SIN_FILE ), true ), $note( 60 ) );
	delete_option( GuardNgin_Watch::NOTES );
	same( 'it never came: off again', array( array( 'a/a.php' ), false ), $note( 200 ) );
	$notes = get_option( GuardNgin_Watch::NOTES );
	same( 'the watch knows that it went', array( 'active:' . SIN_FILE => null ), array_map( static function ( $n ) {
		return $n['value'];
	}, array_intersect_key( $notes ? $notes['list'] : array(), array( 'active:' . SIN_FILE => 1 ) ) ) );
	// Somebody else writes the old list over it, so many times.
	$again = static function ( $many ) use ( $note ) {
		$db = new class( $many ) extends Fake_Db {
			public $many;
			public $asked = 0;
			public function __construct( $many ) {
				$this->many = $many;
			}
			public function get_var( $q ) {
				$is = parent::get_var( $q );
				if ( is_array( $q ) && isset( $q[1][0] ) && 'active_plugins' === $q[1][0] && ! in_array( SIN_FILE, $GLOBALS['options']['active_plugins'], true ) && $this->many > 0 ) {
					--$this->many;
					$GLOBALS['options']['active_plugins'][] = SIN_FILE;
					$is                                     = parent::get_var( $q );
				}
				return $is;
			}
		};
		$is = $note( 200, $db );
		return array( in_array( SIN_FILE, $is[0], true ), $is[1], count( preg_grep( '~switched off again~', array_column( GuardNgin_Events::all(), 'title' ) ) ) );
	};
	same( 'it came back once: done again, told once', array( false, false, 1 ), $again( 1 ) );
	same( 'the same after both writes of the first try: a second try', array( false, false, 1 ), $again( 2 ) );
	same( 'it comes back all the time: the note stays for the next request, and nobody hears that it is off', array( true, true, 0 ), $again( 500 ) );
	$db = new class() extends Fake_Db {
		public function get_var( $q ) {
			return is_array( $q ) && isset( $q[1][0] ) && 'active_plugins' === $q[1][0] ? null : parent::get_var( $q );
		}
	};
	same( 'the database does not say whether it is off: the note stays', true, $note( 200, $db )[1] );
	$GLOBALS['wpdb'] = new Fake_Db();
} );

wipe( WP_PLUGIN_DIR . '/' . dirname( SIN_FILE ) );
$GLOBALS['server'] = null;
$GLOBALS['hooks']  = array();
