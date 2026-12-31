<?php
/**
 * Tests of lane watch: firewall files, changes at once, signs of a hack, the page that Google gets.
 *
 * All samples are harmless: they look like the real thing for a check, and do nothing.
 *
 * @package GuardNgin
 */

defined( 'WPMU_PLUGIN_DIR' ) || define( 'WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins' );
if ( ! function_exists( 'content_url' ) ) {
	function content_url( $p = '' ) {
		return 'https://www.example.com/wp-content/' . $p;
	}
}
if ( ! function_exists( 'path_is_absolute' ) ) {
	function path_is_absolute( $p ) {
		return '' !== $p && '/' === $p[0];
	}
}

/**
 * Write a file for a test, with its folder.
 *
 * @param string $file Path.
 * @param string $text Content.
 * @return string The path.
 */
function put( $file, $text = '' ) {
	is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0777, true );
	file_put_contents( $file, $text );
	return $file;
}

/**
 * The bootstrap file as All-In-One Security 5.5.1 writes it.
 *
 * @param string $more Code at the end.
 * @param string $old  The file that was loaded before it.
 * @param bool   $full Whole paths in place of __DIR__, as with a linked plugin folder.
 * @return string
 */
function aios_boot( $more = '', $old = '', $full = false ) {
	$dir  = $full ? "'" . ABSPATH : "__DIR__.'/";
	$fire = $dir . "wp-content/plugins/all-in-one-wp-security-and-firewall/classes/firewall/wp-security-firewall.php'";
	return "<?php\n/**	\n * @version 1.0.2\n * WARNING: Please do not delete this file.\n */\n"
		. ( $old ? "// Previously set auto_prepend_file\nif (file_exists('$old')) {\n\tinclude_once('$old');\n}\n" : '' )
		. "\$GLOBALS['aiowps_firewall_rules_path'] = {$dir}wp-content/uploads/aios/firewall-rules/';\n\n"
		. "\$GLOBALS['aiowps_firewall_data'] = array(\n\t'ABSPATH' => '" . ABSPATH . "',\n);\n\n"
		. "// Begin AIOWPSEC Firewall\nif (file_exists($fire)) {\n\tinclude_once($fire);\n}\n// End AIOWPSEC Firewall\n" . $more;
}

/**
 * The loader in mu-plugins as All-In-One Security 5.5.1 writes it.
 *
 * @param string $path The file that it loads.
 * @param string $more Code at the end.
 * @return string
 */
function aios_loader( $path, $more = '' ) {
	return "<?php\n// Begin AIOWPSEC Firewall\nif (file_exists('$path')) {\n\tinclude_once('$path');\n}\n// End AIOWPSEC Firewall\n" . $more;
}

group( 'watch: files of the firewall', static function () {
	$s                  = 'GuardNgin_Check_Security';
	$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads';
	$boot               = ABSPATH . 'aios-bootstrap.php';
	$loader             = WPMU_PLUGIN_DIR . '/aios-firewall-loader.php';
	$on                 = array( 'active_plugins' => array( GuardNgin_Check_Security::AIOS ), 'home' => 'https://www.example.com', 'siteurl' => 'https://www.example.com' );
	$is                 = static function ( $text ) use ( $s, $boot ) {
		return $s::firewall_of( put( $boot, $text ) );
	};
	$GLOBALS['options'] = $on;
	put( ABSPATH . 'wp-content/plugins/all-in-one-wp-security-and-firewall/classes/firewall/wp-security-firewall.php', '<?php' );
	same( 'firewall: as written', 'All-In-One Security', $is( aios_boot() ) );
	same( 'firewall: whole paths', 'All-In-One Security', $is( aios_boot( '', '', true ) ) );
	same( 'firewall: one line more', '', $is( aios_boot( 'include_once("/x/y.php");' ) ) );
	same( 'firewall: text after the code', '', $is( aios_boot( '?><b>x</b>' ) ) );
	same( 'firewall: only the comments are right', '', $is( "<?php\n// Begin AIOWPSEC Firewall\n\$x = 1;\n// End AIOWPSEC Firewall\n" ) );
	same( 'firewall: another file is loaded', '', $is( str_replace( 'wp-security-firewall.php', 'other.php', aios_boot() ) ) );
	same( 'firewall: rules in another place', '', $is( str_replace( 'aios/firewall-rules', '2020/01', aios_boot() ) ) );
	same( 'firewall: empty', '', $is( '' ) );

	$waf = ABSPATH . 'wordfence-waf.php';
	put( $waf, '<?php echo 1;' );
	same( 'firewall: an unknown file that was loaded before', '', $is( aios_boot( '', $waf ) ) );
	same( 'firewall: the file from before is gone', 'All-In-One Security', $is( aios_boot( '', ABSPATH . 'gone.php' ) ) );
	$wf = "<?php\n// Before removing this file, please verify the PHP ini setting `auto_prepend_file` does not point to this.\n\nif (file_exists(__DIR__.'/wp-content/plugins/wordfence/waf/bootstrap.php')) {\n\tdefine(\"WFWAF_LOG_PATH\", __DIR__.'/wp-content/wflogs/');\n\tinclude_once __DIR__.'/wp-content/plugins/wordfence/waf/bootstrap.php';\n}\n?>";
	put( $waf, $wf );
	same( 'firewall: Wordfence is off', '', $s::firewall_of( $waf ) );
	$GLOBALS['options']['active_plugins'][] = 'wordfence/wordfence.php';
	same( 'firewall: Wordfence', 'Wordfence', $s::firewall_of( $waf ) );
	same( 'firewall: Wordfence was loaded before', 'All-In-One Security', $is( aios_boot( '', $waf ) ) );
	put( $waf, str_replace( '?>', '$x = 1; ?>', $wf ) );
	same( 'firewall: Wordfence with one line more', '', $s::firewall_of( $waf ) );
	unlink( $waf );

	// mu-plugins.
	$GLOBALS['options'] = $on;
	put( $boot, aios_boot() );
	put( $loader, aios_loader( $boot ) );
	$mu = static function () use ( $s ) {
		return $s::loaders()[0];
	};
	same( 'mu: the loader is known', array( 'ok', 'Only known files in mu-plugins', 'aios-firewall-loader.php (All-In-One Security)' ), array( $mu()['status'], $mu()['title'], $mu()['detail'] ) );
	put( WPMU_PLUGIN_DIR . '/other.php', '<?php' );
	same( 'mu: another one is still reported', array( 'ask', 'Files in mu-plugins: 1', false ), array( $mu()['status'], $mu()['title'], strpos( $mu()['detail'], 'aios' ) ) );
	unlink( WPMU_PLUGIN_DIR . '/other.php' );
	foreach ( array( 'more code' => aios_loader( $boot, '$x = 1;' ), 'another file' => aios_loader( ABSPATH . 'x.php' ) ) as $n => $text ) {
		put( $loader, $text );
		same( "mu: $n", 'ask', $mu()['status'] );
	}
	put( $loader, aios_loader( $boot ) );
	put( $boot, aios_boot( '$x = 1;' ) );
	same( 'mu: the loader of a changed file', 'ask', $mu()['status'] );
	put( $boot, aios_boot() );
	$GLOBALS['options']['active_plugins'] = array();
	same( 'mu: the plugin is off', array( 'ask', '' ), array( $mu()['status'], $s::firewall_of( $boot ) ) );
	same( 'firewall: no point without the plugin', array(), $s::firewall() );

	// Is it set up?
	$GLOBALS['options']   = $on;
	$GLOBALS['main_site'] = true;
	$point                = static function () use ( $s ) {
		return array( $s::firewall()[0]['status'], isset( $s::firewall()[0]['where'] ) );
	};
	same( 'set up: only with WordPress', array( 'info', false ), $point() );
	put( ABSPATH . '.user.ini', "memory_limit = 256M\n; auto_prepend_file='/no/comment.php'\n# Begin AIOWPSEC Firewall\nauto_prepend_file='$boot'\n# End AIOWPSEC Firewall" );
	same( 'set up: before every page', array( 'ok', false ), $point() );
	put( $boot, aios_boot( '$x = 1;' ) );
	same( 'set up: the file was changed', array( 'ask', true ), $point() );
	unlink( $boot );
	same( 'set up: no file', array( 'ask', false ), $point() );
	same( 'set up: file, but nothing loads it', 'ask', $s::judge_firewall( true, true, false, false )['status'] );

	// A path that does not exist.
	put( ABSPATH . '.htaccess', "# php_value auto_prepend_file '/no/comment.php'\n\t<IfModule LiteSpeed>\n\t\tphp_value auto_prepend_file '/old/home/aios-bootstrap.php'\n\t</IfModule>\n\t<IfModule lsapi_module>\n\t\tphp_value auto_prepend_file '/old/home/aios-bootstrap.php'\n\t</IfModule>\nphp_value auto_prepend_file none\n" );
	same( 'prepend: lines', array( $boot => '.user.ini', '/old/home/aios-bootstrap.php' => '.htaccess' ), $s::prepends() );
	put( $boot, aios_boot() );
	$i = GuardNgin_Check_Php::judge_prepends( $s::prepends(), array( $s, 'there' ) );
	same( 'prepend: one is gone', array( 1, 'php-prepend-missing', 'ask', 0 ), array( count( $i ), $i[0]['id'], $i[0]['status'], strpos( $i[0]['detail'], 'aios-bootstrap.php in .htaccess (auto_prepend_file). When' ) ) );
	unlink( ABSPATH . '.htaccess' );
	same( 'prepend: all there', array(), GuardNgin_Check_Php::judge_prepends( $s::prepends(), array( $s, 'there' ) ) );
	$i = GuardNgin_Check_Php::judge_prepends( array( '/x/a.php' => '.user.ini' ), '__return_null_for_test' );
	same( 'prepend: PHP may not look', array( 'ask', 1 ), array( $i[0]['status'], preg_match( '~may not look~', $i[0]['title'] ) ) );

	// WordPress in a folder of its own: the files are one level higher.
	$GLOBALS['options']['siteurl'] = 'https://www.example.com/' . basename( ABSPATH );
	same( 'roots: folder', array( dirname( ABSPATH ) . '/', ABSPATH ), $s::roots() );
	$GLOBALS['options']['siteurl'] = 'https://www.example.com/other';
	same( 'roots: another folder name', array( ABSPATH ), $s::roots() );
	array_map( 'unlink', array( ABSPATH . '.user.ini', $boot, $loader ) );

	// PHP check.
	$v = array( 'version' => '8.3.0', 'memory_limit' => '256M', 'post_max_size' => '128M', 'upload_max_filesize' => '128M', 'max_input_time' => '300', 'max_input_vars' => '5000', 'max_execution_time' => '300', 'display_errors' => '0', 'log_errors' => '1', 'zlib.output_compression' => '', 'modules' => array( 'imagick', 'opcache', 'igbinary', 'sodium' ) );
	$p = static function ( $more ) use ( $v ) {
		$i = array_column( GuardNgin_Check_Php::judge( $v + $more ), 'status', 'id' );
		return isset( $i['php-prepend'] ) ? $i['php-prepend'] : '';
	};
	same( 'php: prepend', array( 'ok', 'ask', '', '' ), array( $p( array( 'prepend' => '/x/a.php', 'firewall' => 'Wordfence' ) ), $p( array( 'prepend' => '/x/a.php', 'firewall' => '' ) ), $p( array( 'prepend' => 'none' ) ), $p( array( 'prepend' => '' ) ) ) );
} );

/** PHP may not look there. */
function __return_null_for_test() {
	return null;
}

group( 'watch: the copy of wp-config.php', static function () {
	$j = static function ( ...$a ) {
		return GuardNgin_Check_Security::judge_copy( ...$a )['status'];
	};
	same( 'copy: closed', array( 'ok', 'ok', 'ok' ), array( $j( 0600, 403, true ), $j( 0400, 403, false ), $j( 0600, 404, true ) ) );
	same( 'copy: not safe', array( 'ask', 'ask', 'ask' ), array( $j( 0644, 403, true ), $j( 0640, 403, true ), $j( 0600, 200, true ) ) );
	same( 'copy: not known is not ok', array( 'ask', 'ask', 'ask' ), array( $j( 0600, 0, true ), $j( 0600, 500, true ), $j( 0600, 404, false ) ) );
	same( 'copy: nothing there', array(), GuardNgin_Check_Security::config_copy() );
	$f = put( WP_CONTENT_DIR . '/aiowps_backups/backup.wp-config.php', '<?php // DB_PASSWORD' );
	put( WP_CONTENT_DIR . '/aiowps_backups/index.html' );
	chmod( $f, 0600 );
	$url              = 'https://www.example.com/wp-content/aiowps_backups/index.html';
	$GLOBALS['http']  = array( $url => array( 403, '' ) );
	$GLOBALS['asked'] = array();
	same( 'copy: safe', 'ok', GuardNgin_Check_Security::config_copy()[0]['status'] );
	same( 'copy: the copy itself is never opened', array( $url ), $GLOBALS['asked'] );
	chmod( $f, 0644 );
	same( 'copy: rights', 1, preg_match( '~rights 644~', GuardNgin_Check_Security::config_copy()[0]['detail'] ) );
	wipe( WP_CONTENT_DIR . '/aiowps_backups' );
} );

// ---- Changes at once -------------------------------------------------------------------------------------------------

if ( ! class_exists( 'GuardNgin_Events', false ) && ! is_file( GUARDNGIN_DIR . 'includes/class-guardngin-events.php' ) ) {
	/** As in lane auto: only what these tests need. */
	class GuardNgin_Events {
		public static $own = false;
		public static function add( string $type, string $id, string $status, string $title, array $data = array() ) {
			$list   = get_option( 'guardngin_events', array() );
			$list[] = compact( 'type', 'id', 'status', 'title', 'data' ) + array( 'time' => time(), 'user' => is_user_logged_in() ? wp_get_current_user()->user_login : '' );
			update_option( 'guardngin_events', $list );
		}
		public static function all( int $since = 0, int $limit = 200 ) {
			return array_slice( array_reverse( get_option( 'guardngin_events', array() ) ), 0, $limit );
		}
		public static function own( callable $do, string $why = '' ) {
			self::$own = true;
			try {
				return $do();
			} finally {
				self::$own = false;
			}
		}
		public static function is_own() {
			return self::$own;
		}
	}
}
$GLOBALS['people'] = array();
foreach ( array(
	'get_userdata'    => 'return isset( $GLOBALS["people"][ $a ] ) ? clone $GLOBALS["people"][ $a ] : false;',
	'get_user_meta'   => 'return isset( $GLOBALS["people"][ $a ] ) ? array_fill_keys( $GLOBALS["people"][ $a ]->roles, true ) : "";',
	'wp_check_password' => 'return $b === "hash of " . $a;',
	'doing_filter'    => 'return ! empty( $GLOBALS["doing"] ) && $GLOBALS["doing"] === $a;',
	'is_super_admin'  => 'return false;',
	'get_theme_root'  => 'return WP_CONTENT_DIR . "/themes";',
) as $name => $code ) {
	if ( ! function_exists( $name ) ) {
		eval( "function $name( \$a = null, \$b = null, \$c = null ) { $code }" ); // phpcs:ignore -- short stubs of WordPress.
	}
}

/** Users and options as the comparison reads them, and rows for the search. */
class Watch_Db extends Fake_Db {
	public $usermeta = 'wp_usermeta';
	public $users    = 'wp_users';
	public $down     = false;
	public $table    = array();
	public function get_blog_prefix() {
		return 'wp_';
	}
	public function get_results( $q = null ) {
		$sql              = is_array( $q ) ? $q[0] : $q;
		$this->last_error = $this->down ? 'gone away' : '';
		if ( $this->down ) {
			return array();
		}
		if ( false !== strpos( $sql, 'wp_usermeta' ) ) {
			return array_values( array_filter( $GLOBALS['people'], static function ( $u ) {
				return in_array( 'administrator', $u->roles, true );
			} ) );
		}
		if ( false !== strpos( $sql, "option_name IN ( 'siteurl'" ) ) {
			$out = array();
			foreach ( $GLOBALS['options'] as $k => $v ) {
				$out[] = (object) array( 'option_name' => $k, 'option_value' => is_array( $v ) ? serialize( $v ) : (string) $v );
			}
			return $out;
		}
		foreach ( array( 'FROM wp_options' => 0, 'FROM wp_posts' => 1, 'FROM wp_postmeta' => 2 ) as $from => $n ) {
			if ( false !== strpos( $sql, $from ) ) {
				$out = array();
				foreach ( isset( $this->table[ $n ] ) ? $this->table[ $n ] : array() as $id => $row ) {
					if ( $id > $q[1][1] && count( $out ) < 10 ) {
						$out[] = (object) array( 'id' => (string) $id, 'name' => $row[0], 'size' => (string) strlen( $row[1] ), 'text' => substr( $row[1], 0, $q[1][0] ) );
					}
				}
				return $out;
			}
		}
		return array();
	}
	public function get_var( $q ) {
		if ( false !== strpos( $q[0], 'SUBSTRING' ) ) {
			return substr( $this->table[ false !== strpos( $q[0], 'wp_options' ) ? 0 : 1 ][ $q[1][2] ][1], $q[1][0] - 1, $q[1][1] );
		}
		return parent::get_var( $q );
	}
}

/**
 * A person of the website.
 *
 * @param int    $id    Number.
 * @param string $login Name.
 * @param array  $roles Roles.
 */
function person( $id, $login, $roles = array( 'administrator' ) ) {
	$GLOBALS['people'][ $id ] = (object) array( 'ID' => $id, 'user_login' => $login, 'user_email' => $login . '@example.com', 'user_pass' => 'hash of ' . $login, 'roles' => $roles );
}

/** A new page load for the watch: it forgets what it has reported. */
function watch_request() {
	$done = new ReflectionProperty( 'GuardNgin_Watch', 'done' );
	PHP_VERSION_ID < 80100 && $done->setAccessible( true );
	$done->setValue( null, array() );
	$GLOBALS['hooks'] = array();
	GuardNgin_Watch::init();
}

/**
 * New events since the last call: "id status" each.
 *
 * @return array
 */
function news() {
	$out = array();
	foreach ( array_reverse( GuardNgin_Events::all() ) as $e ) {
		$out[] = $e['id'] . ' ' . $e['status'];
	}
	delete_option( 'guardngin_events' );
	watch_request();
	return $out;
}

/** What the daily check does. */
function daily() {
	GuardNgin_Check_Hacked::picture();
	$job = new GuardNgin_Job();
	GuardNgin_Check_Hacked::uploads( $job );
	return GuardNgin_Check_Hacked::changed()[0];
}

/** A website that was looked at once. */
function watched_site() {
	$GLOBALS['wpdb']      = new Watch_Db();
	$GLOBALS['main_site'] = true;
	$GLOBALS['people']    = array();
	$GLOBALS['uploads']   = WP_CONTENT_DIR . '/uploads';
	wipe( WP_CONTENT_DIR );
	put( WP_CONTENT_DIR . '/uploads/2026/12/a.jpg' );
	put( WP_PLUGIN_DIR . '/one/one.php', "<?php\n/* Plugin Name: One */" );
	person( 1, 'anna' );
	$GLOBALS['options'] = array( 'siteurl' => 'https://www.example.com', 'home' => 'https://www.example.com', 'admin_email' => 'owner@example.com', 'users_can_register' => '0', 'active_plugins' => array( 'one/one.php', GuardNgin_Watch::SECURITY ), 'aio_wp_security_configs' => array( 'aiowps_disable_file_editing' => '1' ), 'guardngin_settings' => array( 'approved_admins' => array( 'anna', 'ben' ) ) );
	watch_request();
	daily();
	news();
}

/** Somebody makes an administrator, with the hooks of WordPress. */
function make_admin( $id, $login ) {
	person( $id, $login );
	do_action( 'added_user_meta', 9, $id, 'wp_capabilities', array( 'administrator' => true ) );
}
$GLOBALS['old_db'] = $GLOBALS['wpdb'];

group( 'watch: hooks', static function () {
	watched_site();
	same( 'first look: nothing is reported', array(), news() );
	make_admin( 2, 'evil' );
	do_action( 'added_user_meta', 9, 2, 'wp_capabilities', array( 'administrator' => true ) );
	same( 'an unknown administrator, once', array( 'watch-admin-new urgent' ), news() );
	make_admin( 3, 'Ben' );
	same( 'a known one', array( 'watch-admin-known info' ), news() );
	person( 4, 'carl', array( 'editor' ) );
	do_action( 'added_user_meta', 9, 4, 'wp_capabilities', array( 'editor' => true ) );
	do_action( 'added_user_meta', 9, 4, 'nickname', 'administrator' );
	same( 'an editor is no news', array(), news() );
	do_action( 'update_user_meta', 9, 4, 'wp_capabilities', array( 'administrator' => true ) );
	$GLOBALS['people'][4]->roles = array( 'administrator' );
	do_action( 'updated_user_meta', 9, 4, 'wp_capabilities', array( 'administrator' => true ) );
	same( 'the editor becomes administrator', array( 'watch-admin-new urgent' ), news() );
	do_action( 'update_user_meta', 9, 4, 'wp_capabilities', array( 'administrator' => true ) );
	do_action( 'updated_user_meta', 9, 4, 'wp_capabilities', array( 'administrator' => true, 'x' => true ) );
	same( 'was administrator before', array(), news() );
	same( 'the next day: all of it went through WordPress', 'ok', daily()['status'] );
	same( 'the next day: no event', array(), news() );

	$old = clone $GLOBALS['people'][1];
	$GLOBALS['people'][1]->user_email = 'new@example.net';
	do_action( 'profile_update', 1, $old );
	$e = GuardNgin_Events::all()[0];
	same( 'email: masked, and nothing of it in the title', array( 'a***@example.com', 'n***@example.net', 0 ), array( $e['data']['from'], $e['data']['to'], preg_match( '~@|anna~', $e['title'] ) ) );
	same( 'email', array( 'watch-admin-email todo' ), news() );
	$old = clone $GLOBALS['people'][1];
	$GLOBALS['people'][1]->user_pass = 'hash of new';
	do_action( 'wp_set_password', 'new', 1, $old );
	do_action( 'profile_update', 1, $old );
	same( 'password, once', array( 'watch-admin-password todo' ), news() );
	do_action( 'wp_set_password', 'new', 1, $GLOBALS['people'][1] );
	same( 'the same password in a newer way', array(), news() );
	$GLOBALS['doing'] = 'authenticate';
	do_action( 'wp_set_password', 'new', 1 );
	$GLOBALS['doing'] = '';
	same( 'at a login, WordPress before 6.7', array(), news() );
	same( 'no password is kept anywhere', false, strpos( serialize( $GLOBALS['options'] ), 'hash of' ) );

	// Plugins and settings.
	do_action( 'activated_plugin', 'two/two.php' );
	do_action( 'deactivated_plugin', 'two/two.php' );
	do_action( 'deleted_plugin', 'two/two.php', true );
	do_action( 'deleted_plugin', 'three/three.php', false );
	do_action( 'upgrader_process_complete', (object) array( 'result' => array( 'destination_name' => 'four' ) ), array( 'type' => 'plugin', 'action' => 'install' ) );
	do_action( 'upgrader_process_complete', (object) array( 'result' => array( 'destination_name' => 'five' ) ), array( 'type' => 'plugin', 'action' => 'update' ) );
	do_action( 'upgrader_process_complete', (object) array( 'result' => null ), array( 'type' => 'plugin', 'action' => 'install' ) );
	same( 'plugins', array( 'watch-plugin-on todo', 'watch-plugin-off todo', 'watch-plugin-deleted todo', 'watch-plugin-installed todo' ), news() );
	do_action( 'deactivated_plugin', GuardNgin_Watch::SECURITY );
	same( 'the security plugin', array( 'watch-security-off urgent' ), news() );
	do_action( 'update_option_users_can_register', '0', '1' );
	do_action( 'update_option_aio_wp_security_configs', array( 'aiowps_disable_file_editing' => '1' ), array( 'aiowps_disable_file_editing' => '' ) );
	do_action( 'update_option_admin_email', 'a@example.com', 'b@example.com' );
	do_action( 'update_option_siteurl', 'https://www.example.com', 'https://evil.example.net', 'siteurl' );
	do_action( 'update_option_home', 'https://www.example.com', 'https://evil.example.net', 'home' );
	same( 'settings', array( 'watch-registration-on todo', 'watch-editor-on todo', 'watch-site-email todo', 'watch-address urgent' ), news() );
	do_action( 'update_option_users_can_register', '1', '0' );
	do_action( 'update_option_aio_wp_security_configs', array( 'aiowps_disable_file_editing' => '' ), array( 'aiowps_disable_file_editing' => '1' ) );
	do_action( 'update_option_home', 'http://example.com/', 'https://www.example.com', 'home' );
	same( 'switched off again, and https: no news', array(), news() );
	foreach ( GuardNgin_Watch::EVENTS as $id => $e ) {
		same( "title of $id", array( 0, true ), array( preg_match( '~[/@\\\\]|\.php~', $e[2] ), 'urgent' !== $e[1] || in_array( $id, GuardNgin_Watch::URGENT, true ) ) );
	}
} );

group( 'watch: own work and known people make no noise', static function () {
	watched_site();
	$all = static function () {
		do_action( 'activated_plugin', 'two/two.php' );
		do_action( 'update_option_users_can_register', '0', '1' );
	};
	GuardNgin_Events::own( $all, 'test' );
	same( 'own work', array( 'watch-plugin-on info', 'watch-registration-on info' ), news() );
	$all();
	same( 'after it', array( 'watch-plugin-on todo', 'watch-registration-on todo' ), news() );
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array() );
	$all();
	same( 'somebody who is not in the list', array( 'watch-plugin-on todo', 'watch-registration-on todo' ), news() );
	$GLOBALS['options']['guardngin_settings']['approved_admins'][] = 'user1';
	$all();
	same( 'a known administrator', array( 'watch-plugin-on info', 'watch-registration-on info' ), news() );
	$urgent = static function () {
		make_admin( 7, 'evil' );
		do_action( 'deactivated_plugin', GuardNgin_Watch::SECURITY );
		do_action( 'update_option_home', 'https://www.example.com', 'https://evil.example.net', 'home' );
	};
	$urgent();
	same( 'three stay urgent for a known one', array( 'watch-admin-new urgent', 'watch-security-off urgent', 'watch-address urgent' ), news() );
	$GLOBALS['stub_user'] = array( 'id' => 0, 'caps' => array() );
	GuardNgin_Events::own( $urgent, 'test' );
	same( 'three stay urgent in own work', array( 'watch-admin-new urgent', 'watch-security-off urgent', 'watch-address urgent' ), news() );

	// Own work and a hack in the same minute.
	watched_site();
	GuardNgin_Events::own( static function () {
		put( WP_PLUGIN_DIR . '/new/new.php', '<?php' );
		do_action( 'upgrader_process_complete', (object) array( 'result' => array( 'destination_name' => 'new' ) ), array( 'type' => 'plugin', 'action' => 'install' ) );
		put( WP_PLUGIN_DIR . '/one/more.php', '<?php' );
		do_action( 'upgrader_process_complete', (object) array( 'result' => array( 'destination_name' => 'one' ) ), array( 'type' => 'plugin', 'action' => 'update' ) );
	}, 'test' );
	news();
	same( 'own installation and update: no alarm the next day', array( 'ok', array() ), array( daily()['status'], news() ) );
	GuardNgin_Events::own( static function () {
		put( WP_PLUGIN_DIR . '/newer/newer.php', '<?php' );
		do_action( 'upgrader_process_complete', (object) array( 'result' => array( 'destination_name' => 'newer' ) ), array( 'type' => 'plugin', 'action' => 'install' ) );
	}, 'test' );
	put( WP_CONTENT_DIR . '/uploads/2026/12/x.php', '<?php echo 1;' );
	put( WPMU_PLUGIN_DIR . '/x.php', '<?php echo 1;' );
	put( WP_PLUGIN_DIR . '/strange/strange.php', '<?php' );
	news();
	$point = daily();
	same( 'files of somebody else are found', array( 'ask', 'Changes that nobody made in WordPress: 3', 0 ), array( $point['status'], $point['title'], substr_count( $point['detail'], 'newer' ) ) );
	same( 'and reported once', array( 'watch-plugin-installed todo', 'watch-file-mu todo', 'watch-file-uploads todo' ), news() );
	same( 'the point stays, the event does not come again', array( 'ask', array() ), array( daily()['status'], news() ) );
} );

group( 'watch: past WordPress', static function () {
	watched_site();
	$GLOBALS['options']['active_plugins'] = array( 'one/one.php' );
	$GLOBALS['options']['siteurl']        = 'https://evil.example.net';
	person( 8, 'evil' );
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array() );
	$p                    = daily();
	$e                    = GuardNgin_Events::all()[3];
	same( 'the event says that the check found it', array( 'check', array( 'evil' ), 1 ), array( $e['data']['found'], $e['data']['what'], preg_match( '~, not through WordPress$~', $e['title'] ) ) );
	same( 'database', array( 'watch-admin-new urgent', 'watch-address urgent', 'watch-editor-on todo', 'watch-security-off urgent' ), news() );
	same( 'database: the point', 1, preg_match( '~known ones: evil \(\d{4}-\d\d-\d\d\)\. ~', $p['detail'] ) );
	$GLOBALS['options']['guardngin_settings']['approved_admins'][] = 'evil';
	same( 'confirmed: that line goes', false, strpos( daily()['detail'], 'evil (' ) );
	news();

	// The same person changed in WordPress, and then again in the database.
	watched_site();
	$old = clone $GLOBALS['people'][1];
	$GLOBALS['people'][1]->user_email = 'new@example.com';
	do_action( 'profile_update', 1, $old );
	news();
	$GLOBALS['people'][1]->user_email = 'evil@example.net';
	daily();
	same( 'a note covers only its own value', array( 'watch-admin-email todo' ), news() );
	$GLOBALS['people'][1]->user_pass = 'hash of other';
	daily();
	same( 'password in the database', array( 'watch-admin-password todo' ), news() );

	// Back to normal, gone, too old.
	watched_site();
	$f = put( WPMU_PLUGIN_DIR . '/x.php', '<?php echo 1;' );
	same( 'mu', 'ask', daily()['status'] );
	unlink( $f );
	same( 'mu is gone', 'ok', daily()['status'] );
	put( $f, '<?php echo 1;' );
	daily();
	$GLOBALS['options'][ GuardNgin_Watch::OPTION ]['open']['mu:x.php']['time'] -= 31 * DAY_IN_SECONDS;
	same( 'after 30 days', 'ok', daily()['status'] );
	put( $f, '<?php echo 2;' );
	same( 'changed again', 'ask', daily()['status'] );
	GuardNgin_Watch::known();
	same( 'known', 'ok', daily()['status'] );

	// A question that failed never becomes the new picture.
	watched_site();
	person( 8, 'evil' );
	$GLOBALS['wpdb']->down = true;
	$i                     = GuardNgin_Check_Hacked::picture()[0];
	same( 'no answer is not ok', array( 'hacked-not-compared', 'ask', 1 ), array( $i['id'], $i['status'], preg_match( '~administrators, settings, active plugins~', $i['detail'] ) ) );
	same( 'no answer: no event', array(), news() );
	$GLOBALS['wpdb']->down = false;
	daily();
	same( 'found when it answers again', array( 'watch-admin-new urgent' ), news() );

	// WP Rocket writes its loader file itself.
	watched_site();
	$GLOBALS['options']['active_plugins'][] = 'wp-rocket/wp-rocket.php';
	GuardNgin_Watch::plugin_on( 'wp-rocket/wp-rocket.php' );
	news();
	$cache = put( WP_CONTENT_DIR . '/advanced-cache.php', "<?php\ndefined( 'ABSPATH' ) || exit;\ndefine( 'WP_ROCKET_ADVANCED_CACHE', true );\n" );
	same( 'loader of WP Rocket', 'ok', daily()['status'] );
	put( $cache, "<?php\ndefine( 'WP_ROCKET_ADVANCED_CACHE', true );\n\$x = \$_POST['x'];" );
	same( 'loader of WP Rocket with more in it', 'ask', daily()['status'] );
	news();

	// The first look compares nothing.
	watched_site();
	unset( $GLOBALS['options'][ GuardNgin_Watch::OPTION ] );
	same( 'first look is not ok', 'info', daily()['status'] );
	$GLOBALS['wpdb'] = $GLOBALS['old_db'];
} );
