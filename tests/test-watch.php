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
	'_get_cron_array' => 'return $GLOBALS["cron"];',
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

	// A note is used up by the comparison, but one that is younger than the look waits for the next.
	watched_site();
	GuardNgin_Watch::plugin_on( 'two/two.php' );
	$GLOBALS['options']['active_plugins'][] = 'two/two.php';
	GuardNgin_Watch::compare( GuardNgin_Watch::look(), time() - 60 );
	same( 'younger note waits', array( 'active:two/two.php' ), array_keys( get_option( GuardNgin_Watch::NOTES ) ) );
	daily();
	same( 'older note is used up', array(), get_option( GuardNgin_Watch::NOTES ) );
	news();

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

// ---- Inside the database -------------------------------------------------------------------------------------------

/**
 * What judge() found: names of the findings.
 *
 * @param array $r Result of judge() or judge_option().
 * @return string Such as "code spam", empty = clean.
 */
function finds( $r ) {
	return implode( ' ', array_keys( array_filter( array( 'code' => $r['code'], 'spam' => $r['spam'], 'script' => $r['script'], 'odd' => ! empty( $r['odd'] ), 'unread' => $r['unread'], 'hosts' => $r['hosts'] ) ) ) );
}

group( 'hacked: normal contents stay quiet', static function () {
	$own  = array( 'example.com' );
	$c    = 'GuardNgin_Check_Hacked';
	$html = '<div class="x"><script type="text/javascript" src="https://js.hsforms.net/forms/v2.js"></script><script>hbspt.forms.create({portalId: "1"});</script></div>';
	$png  = base64_encode( str_repeat( "\x89PNG\r\n\x1a\n" . md5( 'x', true ), 40 ) );
	$json = base64_encode( json_encode( array_fill( 0, 30, array( 'type' => 'text', 'href' => 'https://www.example.com/a' ) ) ) );
	$menu = '<ul style="display: none"><li><a href="https://www.facebook.com/x">Facebook</a></li><li><a href="https://wa.me/60">WhatsApp</a></li><li><a href="/contact">Contact</a></li><li><a href="https://partner.example.net/">Partner</a></li></ul>';
	$good = array(
		'plain text'                   => '<p>We are specialists. Socialism, a time slot, a loan of a book, our pharmacy.</p>',
		'Divi section'                 => '[et_pb_section fb_built="1" custom_padding="0px||0px||true"][et_pb_code]<!-- [et_pb_line_break_holder] --><iframe src="https://www.google.com/maps/embed?pb=1" width="600" height="450" style="border:0;"></iframe>[/et_pb_code][/et_pb_section]',
		'Divi 5 block'                 => '<!-- wp:divi/code {"content":{"innerContent":{"desktop":{"value":"\u003cscript src=\u0022https://static.elfsight.com/platform/platform.js\u0022\u003e\u003c/script\u003e"}}}} /-->',
		'Elementor data'               => json_encode( array( array( 'id' => 'a1b2c3d', 'settings' => array( 'html' => $html, 'background' => array( 'url' => 'https://www.example.com/a.jpg' ) ) ) ) ),
		'WPBakery raw HTML'            => '[vc_raw_html]' . base64_encode( rawurlencode( $html ) ) . '[/vc_raw_html]',
		'picture in the text'          => '<img src="data:image/png;base64,' . $png . '">',
		'picture without its type'     => $png,
		'font in CSS'                  => '@font-face{src:url(data:application/font-woff2;charset=utf-8;base64,' . $png . ')}',
		'template of a builder'        => $json,
		'packed template'              => base64_encode( gzdeflate( str_repeat( '{"type":"section","text":"Hello"}', 300 ) . md5( 'a' ) ) . str_repeat( md5( 'b', true ), 8 ) ),
		'slider with JavaScript'       => 'a:1:{s:9:"custom_js";s:60:"jQuery(document).ready(function(){revapi1.revolution({delay:9000});});";}',
		'Google Tag Manager'           => "<script>(function(w,d,s,l,i){var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','GTM-X');</script><noscript><iframe src=\"https://www.googletagmanager.com/ns.html?id=GTM-X\" height=\"0\" width=\"0\" style=\"display:none;visibility:hidden\"></iframe></noscript>",
		'old Google Analytics'         => "<script>document.write(unescape(\"%3Cscript src='https://ssl.google-analytics.com/ga.js' type='text/javascript'%3E%3C/script%3E\"));</script>",
		'hidden email address'         => '<script>document.write(String.fromCharCode(105,110,102,111,64,101,120,97,109,112,108,101,46,99,111,109))</script>',
		'mobile menu that is hidden'   => $menu,
		'text for screen readers'      => '<a style="position:absolute;left:-9999px" href="#content">Skip</a>',
		'own script and frame'         => '<script src="/wp-content/a.js"></script><script src="https://cdn.example.com/a.js"></script><iframe src="//www.youtube.com/embed/x" width="100%" height="100"></iframe>',
		'one link to a casino hotel'   => '<p>We stayed at <a href="https://hotel.example.net/">the casino hotel</a>.</p>',
		'code example in a text'       => '<pre>&lt;script src="http://203.0.113.5/a.js"&gt;&lt;/script&gt;</pre>',
		'long hex key'                 => str_repeat( 'deadbeef0123', 60 ),
	);
	foreach ( $good as $name => $text ) {
		same( "good: $name", '', finds( $c::judge( $text, $own, 'Example, a website' ) ) );
	}
	// A shop or a casino may write about its own subject.
	$links = str_repeat( '<a href="https://partner.example.net/">casino</a> ', 4 );
	same( 'good: own subject', array( '', 'spam' ), array( finds( $c::judge( $links, $own, 'The best casino in town' ) ), finds( $c::judge( $links, $own, 'A bakery' ) ) ) );
	same( 'good: unknown server is only named', array( 'hosts', array( 'widget.example.net' ) ), array( finds( $c::judge( '<script src="https://widget.example.net/a.js"></script>', $own ) ), $c::judge( '<script src="https://widget.example.net/a.js"></script>', $own )['hosts'] ) );

	$options = array(
		'et_divi'                          => serialize( array( 'divi_integration_head' => $html, 'custom_css' => str_repeat( '.a{color:red}', 500 ) ) ),
		'wp_rocket_settings'               => serialize( array( 'critical_css' => str_repeat( 'a{b:c}', 900 ), 'consumer_key' => md5( 'x' ) ) ),
		'wpseo'                            => serialize( array( 'semrush_tokens' => $json ) ),
		'revslider-addons'                 => $json,
		'woocommerce_some_settings'        => serialize( array( 'logo' => 'data:image/png;base64,' . $png ) ),
		'elementor_pro_license_data'       => $json,
		// Paid plugins keep the answer about new versions under a sum as name.
		md5( 'plugin of a shop' )          => serialize( array( 'timeout' => 1, 'value' => json_encode( array( 'new_version' => '1.2', 'sections' => array( 'changelog' => str_repeat( '<li>Fix for the slider</li>', 60 ) ) ) ) ) ),
		'20261231'                         => '1',
		'_transient_feed_' . md5( 'x' )    => '<script src="http://203.0.113.5/a.js"></script>',
		'_site_transient_update_plugins'   => '<iframe src="https://news.example.net/" width="0" height="0"></iframe>',
		'guardngin_results'                => 'found: ev' . 'al(base64_' . 'decode("x"))',
	);
	foreach ( $options as $name => $value ) {
		same( "good: option $name", '', finds( $c::judge_option( (string) $name, $value, $own ) ) );
	}
	foreach ( array( 'widget_custom_html', 'theme_mods_Divi', 'wpseotracking', 'permalink_structure', 'aiowpsec_db_version', 'woocommercequeue', 'fs_accounts', 'rewrite_rules' ) as $name ) {
		same( "good: name $name", false, $c::random_name( $name ) );
	}
} );

group( 'hacked: signs', static function () {
	$own  = array( 'example.com' );
	$c    = 'GuardNgin_Check_Hacked';
	$ev   = 'ev' . 'al';
	$b    = 'base64_' . 'decode';
	$php  = '<?php $a = 1; echo $a; ' . str_repeat( '/* nothing here */ ', 10 );
	$num  = static function ( $text ) {
		return implode( ',', array_map( 'ord', str_split( $text ) ) );
	};
	$hex  = static function ( $text ) {
		return '\x' . implode( '\x', str_split( bin2hex( $text ), 2 ) );
	};
	$link = '<a href="https://pills.example.net/">viagra</a>';
	$bad  = array(
		'decoded and run'                => array( 'code', "$ev($b('eA=='));" ),
		'the same with spaces'           => array( 'code', "$ev ( @$b ( 'eA==' ) )" ),
		'packed twice'                   => array( 'code', "gzinf" . "late($b('eA=='))" ),
		'code from the visitor'          => array( 'code', '$_POST["a"]($_POST["b"]);' ),
		'JavaScript, packed'             => array( 'code', "$ev(function(p,a,c,k,e,d){return p}('0',1,1,''.split('|'),0,{}))" ),
		'script as numbers'              => array( 'code', '<script>x=String.fromCharCode(' . $num( '<script src=//x.example.net>' ) . ')</script>' ),
		'address in hex'                 => array( 'code', '<script>var a="' . $hex( 'https://x.example.net/a' ) . '"</script>' ),
		'address in hex, in JSON'        => array( 'code', json_encode( array( 'html' => '<script>var a="' . $hex( 'https://x.example.net/a' ) . '"</script>' ) ) ),
		'PHP in a coded value'           => array( 'code', serialize( array( 'x' => base64_encode( $php ) ) ) ),
		'PHP packed in a coded value'    => array( 'code', base64_encode( gzdeflate( $php . sha1( 'x' ) . md5( 'y' ) . sha1( 'z' ) . md5( 'q' ) . sha1( 'w' ) ) ) ),
		'PHP as hex'                     => array( 'code', bin2hex( $php ) ),
		'coded in coded'                 => array( 'code', base64_encode( 'x ' . base64_encode( $php ) ) ),
		'WPBakery with a bad script'     => array( 'script hosts', '[vc_raw_html]' . base64_encode( rawurlencode( '<script src="https://a.example.top/x.js"></script>' . str_repeat( ' ', 60 ) ) ) . '[/vc_raw_html]' ),
		'WPBakery with a long text'      => array( 'script hosts', '[vc_raw_html]' . base64_encode( rawurlencode( str_repeat( '<p>ab</p>', 400 ) . '<script src="https://a.example.top/x.js"></script>' ) ) . '[/vc_raw_html]' ),
		'script of a number'             => array( 'script hosts', '<script src="http://203.0.113.5/a.js"></script>' ),
		'script without quotes'          => array( 'script hosts', "<script type='text/javascript' src=//a.example.icu/x.js></script>" ),
		'script made by a script'        => array( 'script hosts', "s.src = 'https://a.example.top/x.js';" ),
		'hidden frame'                   => array( 'script hosts', '<iframe src="https://a.example.net/" width="1" height="1"></iframe>' ),
		'hidden frame by style'          => array( 'script hosts', '<iframe style="position:absolute;left:-9999px" src="https://a.example.net/"></iframe>' ),
		'hidden spam link'               => array( 'spam', "<div style=\"display:none\">$link</div>" ),
		'off the screen'                 => array( 'spam', "<p>Hello</p><div style='position:absolute; left:-5000px'><div>x</div>$link</div>" ),
		'hidden by a script'             => array( 'spam', "<div id=\"q\">$link</div><script>document.getElementById(\"q\").style.display=\"none\";</script>" ),
		'hidden, Chinese'                => array( 'spam', '<div style="font-size:0"><a href="https://a.example.net/">线上赌场</a></div>' ),
		'hidden, Thai, broken letters'   => array( 'spam', "<div style=\"display:none\">\xff<a href=\"https://a.example.net/\">สล็อต</a></div>" ),
		'hidden, word only in the host'  => array( 'spam', '<span style="display:none"><a href="https://bestcasino.example/">here</a></span>' ),
		'many hidden links'              => array( 'spam', '<div style="display:none">' . implode( '', array_map( static function ( $n ) {
			return "<a href=\"https://site$n.example.net/\">a</a>";
		}, range( 1, 6 ) ) ) . '</div>' ),
		'many open links'                => array( 'spam', str_repeat( $link, 3 ) ),
	);
	foreach ( $bad as $name => $one ) {
		same( "bad: $name", $one[0], finds( $c::judge( $one[1], $own, 'Example, a website' ) ) );
	}
	// A link after the hidden part is not hidden.
	same( 'bad: only what is inside', '', finds( $c::judge( "<div style=\"display:none\"><div>x</div></div>$link", $own ) ) );

	$coded = base64_encode( str_repeat( md5( 'x', true ) . sha1( 'y', true ), 20 ) );
	same( 'option: random name with a coded value', array( 'odd', 'odd', 'odd' ), array( finds( $c::judge_option( md5( 'x' ), $coded, $own ) ), finds( $c::judge_option( 'wp_a8f3k2x9q1', $coded, $own ) ), finds( $c::judge_option( 'xkcdqwrtplk', $coded, $own ) ) ) );
	same( 'option: a good name is no excuse for code', 'code', finds( $c::judge_option( 'elementor_settings', "$ev($b('eA=='))", $own ) ) );
	same( 'option: code in temporary data', 'code', finds( $c::judge_option( '_transient_x', "$ev($b('eA=='))", $own ) ) );

	same( 'excerpt', array( true, 1, 'a b' ), array( strlen( $c::excerpt( str_repeat( '赌', 200 ), 31 ) ) <= 90, preg_match( '~~u', $c::excerpt( str_repeat( '赌', 200 ), 31 ) ), $c::excerpt( "a\n\n b" ) ) );
	ini_set( 'pcre.backtrack_limit', '50' );
	$r = $c::judge( '<a href="https://x.example.net/">' . str_repeat( 'x', 3000 ) . '</a>', $own );
	ini_restore( 'pcre.backtrack_limit' );
	same( 'a pattern that PHP gave up is not clean', true, $r['unread'] );
} );

group( 'hacked: reading the database', static function () {
	watched_site();
	$db   = $GLOBALS['wpdb'];
	$ev   = 'ev' . 'al(base64_' . "decode('eA=='))";
	$scan = static function () {
		$job = new GuardNgin_Job();
		$n   = 0;
		do {
			$out = GuardNgin_Check_Hacked::database( $job );
		} while ( null === $out && ++$n < 500 );
		return array( array_column( $out, null, 'id' ), $n );
	};
	$status = static function ( $all ) {
		return array_map( static function ( $i ) {
			return $i['status'];
		}, $all );
	};
	$db->table = array( array(), array(), array() );
	for ( $i = 1; $i < 35; $i++ ) {
		$db->table[1][ $i * 3 ] = array( 'page', '<p>Text</p>' );
	}
	$db->table[0][5] = array( 'blogname', 'Example' );
	list( $all )     = $scan();
	same( 'clean', array( 'security-odd-options' => 'ok', 'hacked-database' => 'ok' ), $status( $all ) );
	same( 'clean: every row was looked at', 'The database was looked through: 35 settings and pages', $all['hacked-database']['title'] );

	$db->table[0][9]   = array( 'widget_text', '<div style="display:none"><a href="https://a.example.net/">viagra</a></div>' );
	$db->table[0][12]  = array( 'abc_cache', $ev );
	$db->table[1][200] = array( 'page', str_repeat( 'Long text. ', 40000 ) . "<script>$ev</script>" );
	$db->table[1][201] = array( 'post', '<script src="https://widget.example.net/a.js"></script>' );
	$db->table[2][7]   = array( 'page 12', json_encode( array( 'html' => '<iframe width="0" height="0" src="https://b.example.net/"></iframe>' ) ) );
	list( $all )       = $scan();
	same( 'found', array( 'security-odd-options' => 'ask', 'security-odd-content' => 'ask', 'hacked-spam' => 'ask', 'hacked-scripts' => 'ask', 'hacked-database' => 'ok' ), $status( $all ) );
	same( 'found: where', array( 1, 1, 1, 1 ), array( preg_match( '~^setting abc_cache \[ev~', $all['security-odd-options']['detail'] ), preg_match( '~^page 200 \[~', $all['security-odd-content']['detail'] ), preg_match( '~^widgets \(widget_text\) \[hidden link: viagra~', $all['hacked-spam']['detail'] ), preg_match( '~^page 12 \[hidden frame of b\.example\.net\]~', $all['hacked-scripts']['detail'] ) ) );
	unset( $db->table[2][7] );
	same( 'an unknown server is only information', array( 'info', 1 ), array( $scan()[0]['hacked-scripts']['status'], preg_match( '~^widget\.example\.net \(post 201\)~', $scan()[0]['hacked-scripts']['detail'] ) ) );

	// In small pieces: the same result, nothing twice, nothing left out.
	GuardNgin_Job::clock( 0.0 );
	list( $slow, $n ) = $scan();
	GuardNgin_Job::clock( null );
	same( 'in pieces', array( true, $scan()[0] ), array( $n > 30, $slow ) );

	$db->down    = true;
	list( $all ) = $scan();
	same( 'no answer is not ok', array( 'hacked-database' => 'ask' ), $status( $all ) );
	$GLOBALS['wpdb'] = $GLOBALS['old_db'];
} );

group( 'hacked: timed jobs', static function () {
	$own = array( 'example.com' );
	$j   = static function ( $hook, $args = '[]', $files = array() ) use ( $own ) {
		return GuardNgin_Check_Hacked::judge_timer( $hook, $args, $files, $own );
	};
	foreach ( array( 'wp_version_check', 'wp_scheduled_delete', 'recovery_mode_clean_expired_keys', 'wpseo_permalink_structure_check', 'rocket_purge_time_event', 'aiowps_hourly_cron_event', 'updraft_backup', 'woocommerce_cleanup_sessions', 'action_scheduler_run_queue', 'puc_cron_check_updates-guardngin', 'elementor_1_elementor_updater_cron', 'jetpack_v2_heartbeat', 'delete_expired_transients', 'wpcf7clean' ) as $hook ) {
		same( "timer: $hook", '', $j( $hook ) );
	}
	same( 'timer: code of a plugin', '', $j( 'x_y', '[["https://www.example.com/a.zip"]]', array( WP_PLUGIN_DIR . '/one/one.php', ABSPATH . 'wp-includes/update.php', WP_CONTENT_DIR . '/themes/Divi/functions.php' ) ) );
	same( 'timer: random name', array( 'random name', 'random name' ), array( $j( md5( 'x' ) ), $j( 'wp_a8f3k2x9q1' ) ) );
	same( 'timer: code in uploads', 'its code is in wp-content/uploads/a.php', $j( 'x_y', '[]', array( WP_CONTENT_DIR . '/uploads/a.php' ) ) );
	same( 'timer: code in a folder with a similar name', 'its code is in wp-content/plugins-x/a.php', $j( 'x_y', '[]', array( WP_CONTENT_DIR . '/plugins-x/a.php' ) ) );
	same( 'timer: hidden code', 'hidden code in it', $j( 'x_y', json_encode( array( 'ev' . "al(base64_" . "decode('eA=='))" ) ) ) );

	$GLOBALS['cron'] = array( time() => array( 'wp_version_check' => array( 'k' => array( 'args' => array() ) ), md5( 'x' ) => array( 'k' => array( 'args' => array() ) ), 'x_y' => array( 'k' => array( 'args' => array() ) ) ) );
	$GLOBALS['wp_filter'] = array( 'x_y' => (object) array( 'callbacks' => array( 10 => array( array( 'function' => 'daily' ), array( 'function' => 'no_such_function' ), array( 'function' => 'strlen' ) ) ) ) );
	$i                    = GuardNgin_Check_Hacked::timers()[0];
	same( 'timers', array( 'ask', 'Doubtful timed jobs: 2', 1 ), array( $i['status'], $i['title'], preg_match( '~x_y \(its code is in test-watch\.php\)~', $i['detail'] ) ) );
	$GLOBALS['cron'] = false;
	same( 'timers: not readable is not ok', 'ask', GuardNgin_Check_Hacked::timers()[0]['status'] );
	$GLOBALS['cron'] = array();
	unset( $GLOBALS['wp_filter'] );
} );

// ---- As Google -----------------------------------------------------------------------------------------------------

/**
 * Look at the home page of a website that answers as $web says.
 *
 * @param callable $web Gets who asks (visitor, google, search) and the number of the question.
 * @return array The point.
 */
function as_google( $web ) {
	$n                 = array();
	$GLOBALS['server'] = static function ( $url, $args ) use ( $web, &$n ) {
		$who       = false !== strpos( $args['user-agent'], 'Googlebot' ) ? 'google' : ( empty( $args['headers']['referer'] ) ? 'visitor' : 'search' );
		$n[ $who ] = isset( $n[ $who ] ) ? $n[ $who ] + 1 : 1;
		$r         = $web( $who, $n[ $who ] );
		return is_string( $r ) ? array( 'code' => 200, 'headers' => array(), 'body' => $r ) : $r;
	};
	$job               = new GuardNgin_Job();
	$job->data         = array( 'pages' => array( 'home' => 'https://www.example.com/' ) );
	$i                 = GuardNgin_Check_Hacked::google( $job )[0];
	$GLOBALS['server'] = null;
	return $i;
}

group( 'hacked: the page that Google gets', static function () {
	$GLOBALS['asked'] = array();
	$page = '<html><head><title>Example &amp; Co</title></head><body><a href="https://partner.example.net/">Partner</a> Text</body></html>';
	$i    = as_google( static function () use ( $page ) {
		return $page;
	} );
	same( 'google: three questions are enough, each past the cache', 3, count( array_unique( $GLOBALS['asked'] ) ) );
	same( 'google: the same page', array( 'ok', 1 ), array( $i['status'], preg_match( '~Search Console~', $i['detail'] ) ) );
	$go  = static function ( $to ) {
		return array( 'code' => 302, 'headers' => array( 'Location' => $to ), 'body' => '' );
	};
	$bad = array(
		'other title'        => array( 'google', str_replace( 'Example', 'Cheap', $page ), 'Google gets another title: Cheap & Co' ),
		'spam words'         => array( 'google', str_replace( 'Text', 'Text casino togel', $page ), 'Google gets spam words: casino, togel' ),
		'new links'          => array( 'google', str_replace( 'Text', '<a href="https://spam.example.org/">a</a>', $page ), 'Google gets links to spam.example.org' ),
		'sent away'          => array( 'google', $go( 'https://spam.example.org/x' ), 'Google is sent to spam.example.org' ),
		'sent from a search' => array( 'search', $go( 'https://spam.example.org/x' ), 'a visitor from a Google search is sent to spam.example.org' ),
		'sent by a script'   => array( 'search', str_replace( 'Text', '<script>window.location.href="https://spam.example.org/";</script>', $page ), 'a visitor from a Google search is sent to spam.example.org by a script' ),
		'sent by the page'   => array( 'search', str_replace( '<title>', '<meta http-equiv="refresh" content="0;url=https://spam.example.org/"><title>', $page ), 'a visitor from a Google search is sent to spam.example.org' ),
	);
	foreach ( $bad as $name => $one ) {
		$i = as_google( static function ( $who ) use ( $page, $one ) {
			return $who === $one[0] ? $one[1] : $page;
		} );
		same( "google: $name", array( 'ask', 0, 1 ), array( $i['status'], strpos( $i['detail'], 'home: ' . $one[2] . '. This is' ), preg_match( '~Google itself is not found this way~', $i['detail'] ) ) );
	}
	$i = as_google( static function ( $who ) use ( $page ) {
		return str_replace( 'Text', '<button onclick="location.href=\'https://shop.example.org/\'">Shop</button>' . ( 'search' === $who ? '<b onclick="location.href=\'https://wa.me/1\'">Chat</b>' : '' ), $page );
	} );
	same( 'google: a button to another website', 'ok', $i['status'] );
	// Parts that change with every load are normal.
	$i = as_google( static function ( $who, $n ) use ( $page ) {
		static $all = 0;
		return str_replace( 'Text', '<a href="https://ad' . ( ++$all ) . '.example.org/">a</a>', $page );
	} );
	same( 'google: a changing link', 'ok', $i['status'] );
	$i = as_google( static function ( $who, $n ) use ( $page ) {
		return 'google' === $who && 1 === $n ? str_replace( 'Example', 'Sale', $page ) : $page;
	} );
	same( 'google: another title only once', 'ok', $i['status'] );
	$i = as_google( static function () use ( $go ) {
		return $go( 'https://spam.example.org/' );
	} );
	same( 'google: everybody is sent away', array( 'ask', 0 ), array( $i['status'], strpos( $i['detail'], 'home: everybody is sent to spam.example.org' ) ) );
	// Not known is not ok, and a firewall is not a hack.
	foreach ( array( 403, 503 ) as $code ) {
		$i = as_google( static function ( $who ) use ( $page, $code ) {
			return 'google' === $who ? array( 'code' => $code, 'headers' => array(), 'body' => 'no' ) : $page;
		} );
		same( "google: refused with $code", array( 'ask', 'It could not be checked whether Google gets the same page', 1 ), array( $i['status'], $i['title'], preg_match( "~gets the answer $code~", $i['detail'] ) ) );
	}
	$i = as_google( static function () {
		return new WP_Error( 'x', 'timeout' );
	} );
	same( 'google: no answer', array( 'ask', 1 ), array( $i['status'], preg_match( '~could not be checked~', $i['title'] ) ) );
	$GLOBALS['options'] = array( 'active_plugins' => array( GuardNgin_Check_Security::AIOS ), 'aio_wp_security_configs' => array( 'aiowps_block_fake_googlebots' => '1' ) );
	$i                  = as_google( static function ( $who ) use ( $page ) {
		same( 'google: not asked when the security plugin blocks it', true, 'google' !== $who );
		return $page;
	} );
	same( 'google: blocked by the security plugin', array( 'ask', 1 ), array( $i['status'], preg_match( '~All-In-One Security blocks~', $i['detail'] ) ) );
} );

group( 'hacked: robots.txt and sitemap', static function () {
	$h    = 'https://www.example.com';
	$look = static function ( $web ) use ( $h ) {
		$GLOBALS['http'] = array();
		foreach ( $web as $path => $r ) {
			$GLOBALS['http'][ $h . $path ] = is_string( $r ) ? array( 200, '', $r ) : $r;
		}
		foreach ( array( '/robots.txt', '/sitemap_index.xml', '/wp-sitemap.xml', '/sitemap.xml' ) as $path ) {
			$GLOBALS['http'] += array( $h . $path => array( 404, '' ) );
		}
		$i = GuardNgin_Check_Hacked::sitemap( new GuardNgin_Job() )[0];
		return array( $i['status'], $i['detail'] );
	};
	$map  = static function ( ...$urls ) {
		return '<?xml version="1.0"?><urlset><url><loc>' . implode( '</loc></url><url><loc>', $urls ) . '</loc><image:image><image:loc>https://cdn.example.net/a.jpg</image:loc></image:image></url></urlset>';
	};
	$good = $map( "$h/a/", 'http://example.com/b/' );
	same( 'sitemap: fine', array( 'ok', '3 addresses looked at.' ), $look( array( '/robots.txt' => "User-agent: *\nSitemap: $h/sitemap_index.xml", '/sitemap_index.xml' => '<sitemapindex><sitemap><loc>' . $h . '/page-sitemap.xml</loc></sitemap></sitemapindex>', '/page-sitemap.xml' => $good ) ) );
	same( 'sitemap: found without robots.txt', 'ok', $look( array( '/wp-sitemap.xml' => $good ) )[0] );
	same( 'sitemap: none', 'info', $look( array() )[0] );
	$bad = array(
		'robots.txt names a sitemap of evil.example.net' => array( '/robots.txt' => 'Sitemap: https://evil.example.net/sitemap.xml' ),
		'robots.txt goes to evil.example.net'            => array( '/robots.txt' => array( 302, 'https://evil.example.net/' ) ),
		'sitemap.xml goes to evil.example.net'           => array( '/sitemap.xml' => array( 302, 'https://evil.example.net/' ) ),
		'wp-sitemap.xml has addresses of evil.example.net' => array( '/wp-sitemap.xml' => $map( "$h/a/", 'https://evil.example.net/b/' ) ),
		'pages with spam words in the address: 3, such as casino' => array( '/wp-sitemap.xml' => $map( "$h/a/", "$h/best-casino/", "$h/online-casinos-x/", "$h/togel/" ) ),
	);
	foreach ( $bad as $text => $web ) {
		$r = $look( $web );
		same( "sitemap: $text", array( 'ask', 0 ), array( $r[0], strpos( $r[1], $text . '. ' ) ) );
	}
	$r = $look( array( '/robots.txt' => array( 500, '' ) ) );
	same( 'sitemap: robots.txt does not answer', array( 'ask', 0 ), array( $r[0], strpos( $r[1], 'robots.txt answers 500' ) ) );
	$r = $look( array( '/robots.txt' => "Sitemap: $h/gone.xml", '/gone.xml' => array( 404, '' ) ) );
	same( 'sitemap: the named one is gone', array( 'ask', 0 ), array( $r[0], strpos( $r[1], 'gone.xml answers 404' ) ) );
	same( 'sitemap: one page about a casino is normal', 'ok', $look( array( '/wp-sitemap.xml' => $map( "$h/casino-hotel/", "$h/a/" ) ) )[0] );
} );
