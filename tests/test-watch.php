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
		return ( empty( $GLOBALS['content_http'] ) ? 'https' : 'http' ) . '://www.example.com/wp-content/' . $p;
	}
}
if ( ! function_exists( 'set_url_scheme' ) ) {
	function set_url_scheme( $url, $scheme = null ) {
		return preg_replace( '~^\w+://~', $scheme . '://', $url );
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
	put( WP_PLUGIN_DIR . '/all-in-one-wp-security-and-firewall/classes/firewall/wp-security-firewall.php' );
	foreach ( array( 'phar:///x/a.jpg/b.php', 'data://text/plain,x', 'php://input' ) as $odd ) {
		same( "aios: older file $odd", '', $is( aios_boot( '', $odd ) ) );
	}
	$GLOBALS['options'] = $on;
	put( ABSPATH . 'wp-content/plugins/all-in-one-wp-security-and-firewall/classes/firewall/wp-security-firewall.php', '<?php' );
	same( 'firewall: as written', 'All-In-One Security', $is( aios_boot() ) );
	same( 'firewall: whole paths', 'All-In-One Security', $is( aios_boot( '', '', true ) ) );
	same( 'firewall: one line more', '', $is( aios_boot( 'include_once("/x/y.php");' ) ) );
	same( 'firewall: text after the code', '', $is( aios_boot( '?><b>x</b>' ) ) );
	same( 'firewall: only the comments are right', '', $is( "<?php\n// Begin AIOWPSEC Firewall\n\$x = 1;\n// End AIOWPSEC Firewall\n" ) );
	same( 'firewall: another file is loaded', '', $is( str_replace( 'wp-security-firewall.php', 'other.php', aios_boot() ) ) );
	same( 'firewall: rules in another place', '', $is( str_replace( 'aios/firewall-rules', '2020/01', aios_boot() ) ) );
	same( 'firewall: WordPress is loaded from another folder', '', $is( str_replace( "'ABSPATH' => '" . ABSPATH, "'ABSPATH' => '/tmp/.cache/", aios_boot() ) ) );
	same( 'firewall: no folder for WordPress', '', $is( str_replace( "'ABSPATH' => '" . ABSPATH, "'ABSPATH' => '", aios_boot() ) ) );
	same( 'firewall: empty', '', $is( '' ) );
	// lane back: what the plugin leaves when somebody switches it off or deletes it. Seen on a real website.
	$left = preg_replace( '~// Begin AIOWPSEC Firewall.*// End AIOWPSEC Firewall\n~s', '', aios_boot() );
	same( 'firewall: taken out by the plugin itself', array( false, 'All-In-One Security' ), array( strpos( $left, 'include_once' ), $is( $left ) ) );
	$GLOBALS['options']['active_plugins'] = array();
	same( 'firewall: the same when the plugin is gone', 'All-In-One Security', $is( $left ) );
	same( 'firewall: one line more in it', '', $is( $left . 'eval( $x );' ) );
	same( 'firewall: it loads something else', '', $is( preg_replace( '~// Begin AIOWPSEC Firewall.*// End AIOWPSEC Firewall\n~s', '', aios_boot( '', 'phar:///x/a.jpg/b.php' ) ) ) );
	same( 'firewall: the rules are in another place', '', $is( str_replace( 'aios/firewall-rules', '2020/01', $left ) ) );
	same( 'firewall: the whole file, and the plugin is gone', '', $is( aios_boot() ) );
	same( 'firewall: the same text in another file', '', $s::firewall_of( put( ABSPATH . 'other-boot.php', $left ) ) );
	unlink( ABSPATH . 'other-boot.php' );
	$GLOBALS['options'] = $on;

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
	$root = static function () {
		$f = GuardNgin_Runner::load( 'files' );
		$r = $f::root( array( 'index.php' => 1 ), array( 'index.php' ) );
		return array( $r['firewall'], in_array( 'aios-bootstrap.php', $r['extra'], true ) );
	};
	same( 'files: the firewall file in the public folder is known', array( array( 'aios-bootstrap.php (All-In-One Security)' ), false ), $root() );
	put( $boot, aios_boot( '$x = 1;' ) );
	same( 'files: with one line more it is a stranger', array( array(), true ), $root() );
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
	$home             = 'https://www.example.com/'; // It opens, so the 403 is about the folder.
	$GLOBALS['http']  = array( $url => array( 403, '' ), $home => array( 200, '' ) );
	$GLOBALS['asked'] = array();
	same( 'copy: safe', 'ok', GuardNgin_Check_Security::config_copy()[0]['status'] );
	same( 'copy: the copy itself is never opened', array( $url, $home ), $GLOBALS['asked'] );
	$GLOBALS['content_http'] = true;
	$GLOBALS['asked']        = array();
	same( 'copy: the command line says http, the website is https', array( 'ok', array( $url, $home ) ), array( GuardNgin_Check_Security::config_copy()[0]['status'], $GLOBALS['asked'] ) );
	unset( $GLOBALS['content_http'] );
	chmod( $f, 0644 );
	same( 'copy: rights', 1, preg_match( '~rights 644~', GuardNgin_Check_Security::config_copy()[0]['detail'] ) );
	wipe( WP_CONTENT_DIR . '/aiowps_backups' );
} );

// ---- Changes at once -------------------------------------------------------------------------------------------------

// The real class when it is here. Before the branches are merged: the one of lane auto, when git has it.
$real = GUARDNGIN_DIR . 'includes/class-guardngin-events.php';
if ( ! class_exists( 'GuardNgin_Events', false ) && ! is_file( $real ) ) {
	$text = (string) shell_exec( 'git -C ' . escapeshellarg( GUARDNGIN_DIR ) . ' show lane-auto:includes/class-guardngin-events.php 2>/dev/null' );
	$real = sys_get_temp_dir() . '/guardngin-events-' . getmypid() . '.php';
	if ( false !== strpos( $text, 'class GuardNgin_Events' ) ) {
		file_put_contents( $real, $text );
		require $real;
		unlink( $real );
		$GLOBALS['real_events'] = true;
	}
} else {
	class_exists( 'GuardNgin_Events', false ) || require $real;
	$GLOBALS['real_events'] = true;
}
if ( ! class_exists( 'GuardNgin_Events', false ) ) {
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
require_once __DIR__ . '/stub-people.php'; // lane zoom
$GLOBALS['people'] = array();
$GLOBALS['menu']   = array();
defined( 'AUTH_KEY' ) || define( 'AUTH_KEY', 'only for the tests, long enough' );
foreach ( array(
	'get_userdata'    => 'return isset( $GLOBALS["people"][ $a ] ) ? clone $GLOBALS["people"][ $a ] : false;',
	'wp_check_password' => 'return $b === "hash of " . $a;',
	'doing_filter'    => 'return ! empty( $GLOBALS["doing"] ) && $GLOBALS["doing"] === $a;',
	'is_super_admin'  => 'return in_array( $a, $GLOBALS["supers"], true );',
	'get_super_admins' => 'return isset( $GLOBALS["supers"] ) ? $GLOBALS["supers"] : array();', // lane kill
	'wp_mkdir_p'             => 'return is_dir( $a ) || @mkdir( $a, 0777, true );',
	'get_current_network_id' => 'return 1;',
	'get_nav_menu_locations' => 'return $GLOBALS["menu"] ? array( "main" => 3 ) : array();',
	'wp_get_nav_menu_items'  => 'return array_map( static function ( $t ) { return (object) array( "title" => $t ); }, $GLOBALS["menu"] );',
	'_get_cron_array' => 'return gn_cron_list();', // lane quiet
	'get_theme_root'  => 'return WP_CONTENT_DIR . "/themes";',
) as $name => $code ) {
	if ( ! function_exists( $name ) ) {
		eval( "function $name( \$a = null, \$b = null, \$c = null ) { $code }" ); // phpcs:ignore -- short stubs of WordPress.
	}
}

$GLOBALS['supers'] = array();

/** Users and options as the comparison reads them, and rows for the search. */
class Watch_Db extends Fake_Db {
	public $usermeta = 'wp_usermeta';
	public $users    = 'wp_users';
	public $sitemeta = 'wp_sitemeta';
	public $titles   = array();
	public $asked    = array();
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
		if ( false !== strpos( $sql, 'wp_sitemeta' ) ) {
			$logins = array();
			foreach ( $GLOBALS['supers'] as $id ) {
				$logins[] = $GLOBALS['people'][ $id ]->user_login;
			}
			return $logins ? array( (object) array( 'meta_value' => serialize( $logins ) ) ) : array();
		}
		if ( false !== strpos( $sql, 'user_login IN' ) ) {
			return array_values( array_filter( $GLOBALS['people'], static function ( $u ) use ( $q ) {
				return in_array( strtolower( $u->user_login ), $q[1][0], true );
			} ) );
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
		$n = $this->source( $sql );
		if ( null === $n ) {
			return array();
		}
		$this->asked[] = $q[1][2] - $q[1][1];
		$out           = array();
		foreach ( $this->table[ $n ] as $id => $row ) {
			if ( '' !== $row[1] && $id > $q[1][1] && $id <= $q[1][2] && count( $out ) < 10 ) {
				$out[] = (object) array( 'id' => (string) $id, 'name' => $row[0], 'size' => (string) strlen( $row[1] ), 'text' => substr( $row[1], 0, $q[1][0] ) );
			}
		}
		return $out;
	}
	/** Which of the three tables is this question about? */
	private function source( $sql ) {
		if ( ! preg_match( '~FROM (wp_options|wp_postmeta|wp_posts)\b~', $sql, $m ) ) {
			return null;
		}
		$n = array_search( $m[1], array( 'wp_options', 'wp_posts', 'wp_postmeta' ), true );
		return isset( $this->table[ $n ] ) ? $n : null;
	}
	public function get_var( $q ) {
		$n = $this->source( $q[0] );
		if ( false !== strpos( $q[0], 'SUBSTRING' ) ) {
			return substr( $this->table[ $n ][ $q[1][2] ][1], $q[1][0] - 1, $q[1][1] );
		}
		if ( false !== strpos( $q[0], 'MAX( id )' ) ) {
			$this->last_error = $this->down ? 'gone away' : '';
			$ids              = array();
			foreach ( null === $n || $this->down ? array() : array_keys( $this->table[ $n ] ) as $id ) {
				$id > $q[1][0] && $ids[] = $id;
			}
			return $ids ? (string) max( array_slice( $ids, 0, $q[1][1] ) ) : null;
		}
		return parent::get_var( $q );
	}
	public function get_col( $q ) {
		return false !== strpos( $q[0], 'SELECT post_title' ) ? $this->titles : parent::get_col( $q );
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
	$GLOBALS['people'][ $id ] = (object) array( 'ID' => $id, 'user_login' => $login, 'user_email' => $login . '@example.com', 'user_pass' => 'hash of ' . $login, 'user_registered' => '2020-01-01 10:00:00', 'roles' => $roles );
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

/**
 * Somebody saves the list of known administrators, with the filter of WordPress.
 *
 * @param array $logins Logins.
 */
function save_known( $logins ) {
	update_option( 'guardngin_settings', array( 'approved_admins' => $logins ) + get_option( 'guardngin_settings' ) );
}

/**
 * Change what the watch has kept, with a right signature.
 *
 * @param callable $do Changes the value.
 */
function edit_picture( $do ) {
	$keep = new ReflectionMethod( 'GuardNgin_Watch', 'keep' );
	PHP_VERSION_ID < 80100 && $keep->setAccessible( true );
	$all = $GLOBALS['options'][ GuardNgin_Watch::OPTION ];
	$do( $all );
	$keep->invoke( null, GuardNgin_Watch::OPTION, $all );
}

/** An administrator who may change GuardNgin, or nobody. */
function login_as( $id ) {
	$GLOBALS['stub_user'] = array( 'id' => $id, 'caps' => $id ? array( 'manage_options', 'manage_network_options' ) : array() );
}

/** What the daily check does. */
function daily() {
	GuardNgin_Check_Hacked::picture();
	$job = new GuardNgin_Job();
	GuardNgin_Check_Hacked::uploads( $job );
	return GuardNgin_Check_Hacked::changed()[0];
}

/**
 * A person confirms these administrators.
 *
 * @param string ...$logins Logins.
 */
function confirm( ...$logins ) {
	GuardNgin_Events::own(
		static function () use ( $logins ) {
			array_map( array( 'GuardNgin_Watch', 'approve' ), $logins );
		},
		'test'
	);
}

/** A website that was looked at once. */
function watched_site() {
	$GLOBALS['wpdb']      = new Watch_Db();
	$GLOBALS['main_site'] = true;
	$GLOBALS['people']    = array();
	$GLOBALS['supers']    = array();
	login_as( 0 );
	$GLOBALS['uploads']   = WP_CONTENT_DIR . '/uploads';
	wipe( WP_CONTENT_DIR );
	put( WP_CONTENT_DIR . '/uploads/2026/12/a.jpg' );
	put( WP_PLUGIN_DIR . '/one/one.php', "<?php\n/* Plugin Name: One */" );
	person( 1, 'anna' );
	$GLOBALS['options'] = array( 'siteurl' => 'https://www.example.com', 'home' => 'https://www.example.com', 'admin_email' => 'owner@example.com', 'users_can_register' => '0', 'active_plugins' => array( 'one/one.php', GuardNgin_Watch::SECURITY ), 'aio_wp_security_configs' => array( 'aiowps_disable_file_editing' => '1' ), 'guardngin_settings' => array( 'approved_admins' => array( 'anna', 'ben' ) ) );
	watch_request();
	confirm( 'anna', 'ben' );
	daily();
	news();
}

/** The same list in the order of the alphabet. */
function sorted( $list ) {
	sort( $list );
	return $list;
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
		same( "title of $id", array( 0, true ), array( preg_match( '~[/@\\\\]|\.php~', $e[2] ), ! in_array( $e[1], array( 'urgent' ), true ) || 'watch-approved' === $id || in_array( $id, GuardNgin_Watch::URGENT, true ) ) );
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
	login_as( 1 );
	save_known( array( 'anna', 'ben', 'user1' ) );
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
	same( 'files of somebody else are found', array( 'ask', 'Changes made outside WordPress: 3', 0 ), array( $point['status'], $point['title'], substr_count( $point['detail'], 'newer' ) ) );
	same( 'and reported once', array( 'watch-plugin-installed todo', 'watch-file-mu todo', 'watch-file-uploads todo' ), news() );
	same( 'the point stays, the event does not come again', array( 'ask', array() ), array( daily()['status'], news() ) );
} );

/** A folder of GuardNgin's own test in uploads, as a killed request leaves it. */
function killed_test() {
	$make = new ReflectionMethod( 'GuardNgin_Below', 'make' );
	PHP_VERSION_ID < 80100 && $make->setAccessible( true );
	$on = "RewriteEngine On\n";
	return wp_get_upload_dir()['basedir'] . '/' . $make->invoke( null, array( 'o' => array( null, $on ), 'require' => array( $on, $on ), 'deny' => array( $on, $on ), 'own' => array( null, $on ) ) )[0];
}

/** The point about PHP files in uploads. */
function php_in_uploads() {
	$i = array_column( GuardNgin_Runner::load( 'files' )::uploads( new GuardNgin_Job() ), null, 'id' )['files-uploads-php'];
	return array( $i['status'], $i['title'] );
}

group( 'watch: two-flaws, the own test of GuardNgin was killed', static function () {
	watched_site();
	$up  = wp_get_upload_dir()['basedir'];
	$dir = killed_test();
	same( 'there are four PHP files', 4, count( glob( "$dir/*/in/x.php" ) ) );
	same( 'no sign of a break-in, and no event', array( 'ok', array() ), array( daily()['status'], news() ) );
	same( 'the part Files says nothing either', array( 'ok', 'No PHP files in uploads' ), php_in_uploads() );
	file_put_contents( "$dir/deny/in/x.php", '' );
	same( 'killed before the text was in the file', array( 'ok', array() ), array( daily()['status'], news() ) );

	// The name alone is believed by nobody.
	$own  = file_get_contents( "$dir/o/in/x.php" );
	$word = strtok( substr( $own, strpos( $own, "'" ) + 1 ), "'" );
	$bad  = array(
		'other code'          => '<?php eval( $_POST[1] );',
		'more behind it'      => $own . 'eval( $_POST[1] );',
		'code before it'      => '<?php eval( $_POST[1] ); ?>' . $own,
		'code in the word'    => str_replace( $word, "'.exec(`id`).'aaaaaa", $own ),
		'another word'        => str_replace( $word, str_repeat( 'A', 20 ), $own ),
		'the word is shorter' => str_replace( $word, substr( $word, 1 ), $own ),
		'one letter changed'  => str_replace( 'strrev', 'system', $own ),
	);
	foreach ( $bad as $what => $text ) {
		file_put_contents( "$dir/o/in/x.php", $text );
		same( "$what: a sign, with the one file", array( 'ask', 'Changes made outside WordPress: 1', array( 'ask', 'PHP files in uploads: 1' ) ), array( daily()['status'], daily()['title'], php_in_uploads() ) );
		file_put_contents( "$dir/o/in/x.php", $own );
		same( "$what: closed at the next look when it is gone", 'ok', daily()['status'] );
	}
	foreach ( array( 'guardngin-test-abcdefghij12/o/in/y.php', 'guardngin-test-abcdefghij12/x.php', 'guardngin-test-abcdefghij12/other/x.php', 'guardngin-test-short/o/in/x.php', '2026/guardngin-test-abcdefghij12/o/in/x.php', '2026/x.php' ) as $n => $name ) {
		put( "$up/$name", $own );
		same( "our text in another place, $name", 'ask', daily()['status'] );
		unlink( "$up/$name" );
		same( "our text in another place, $name: gone", 'ok', daily()['status'] );
	}
	news();

	// A sign of 1.5.18 for these files, and the folder is still there or gone.
	edit_picture( static function ( &$all ) use ( $dir ) {
		$key                                = basename( $dir ) . '/o/in/x.php';
		$all['parts']['uploads'][ $key ]    = '97 1';
		$all['open'][ 'uploads:' . $key ] = array( 'id' => 'watch-file-uploads', 'part' => 'uploads', 'key' => $key, 'time' => time(), 'value' => '97 1' );
	} );
	same( 'the sign of an older version is open', 1, count( GuardNgin_Watch::open() ) );
	same( 'and closes at the next look', array( 'ok', array() ), array( daily()['status'], news() ) );

	// The next run takes the folder away, when nobody can be using it any more.
	GuardNgin_Below::sweep();
	same( 'a test of this request stays', true, is_dir( $dir ) );
	$old = "$up/guardngin-test-zyxwvutsrq98";
	rename( $dir, $old );
	GuardNgin_Below::sweep();
	same( 'a young folder stays', true, is_dir( $old ) );
	touch( $old, time() - 200 );
	GuardNgin_Below::sweep();
	same( 'then it goes', false, is_dir( $old ) );
	rename( killed_test(), $old );
	file_put_contents( "$old/o/in/x.php", '<?php echo 1;' );
	touch( $old, time() - 200 );
	GuardNgin_Below::sweep();
	same( 'somebody else put a PHP file in: everything stays, it can be a proof', array( 4, 'ask' ), array( count( glob( "$old/*/in/x.php" ) ), daily()['status'] ) );
} );

group( 'watch: two-flaws, files that are gone again close their sign', static function () {
	watched_site();
	$file = wp_get_upload_dir()['basedir'] . '/2026/12/x.php';
	put( $file, '<?php echo 1;' );
	same( 'a PHP file of somebody else', 'ask', daily()['status'] );
	GuardNgin_Watch::compare( array( 'uploads' => null ) );
	same( 'nobody could look: it stays open', 1, count( GuardNgin_Watch::open() ) );
	unlink( $file );
	same( 'gone: closed', 'ok', daily()['status'] );
	same( 'its event stays in History, and it is the only one', array( 'watch-file-uploads todo' ), news() );
	put( $file, '<?php echo 1;' );
	same( 'there again: a new sign', array( 'ask', array( 'watch-file-uploads todo' ) ), array( daily()['status'], news() ) );
	put( dirname( $file ) . '/y.php', '<?php echo 2;' );
	daily();
	unlink( $file );
	same( 'only one of two is gone: the other one keeps it open', array( 'ask', 'Changes made outside WordPress: 1' ), array( daily()['status'], daily()['title'] ) );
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
	login_as( 1 );
	save_known( array( 'anna', 'ben', 'evil' ) );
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
	same( 'younger note waits', array( 'active:two/two.php' ), array_keys( get_option( GuardNgin_Watch::NOTES )['list'] ) );
	daily();
	same( 'older note is used up', array(), get_option( GuardNgin_Watch::NOTES )['list'] );
	news();

	// Back to normal, gone, too old.
	watched_site();
	$f = put( WPMU_PLUGIN_DIR . '/x.php', '<?php echo 1;' );
	same( 'mu', 'ask', daily()['status'] );
	unlink( $f );
	same( 'mu is gone', 'ok', daily()['status'] );
	put( $f, '<?php echo 1;' );
	daily();
	edit_picture( static function ( &$all ) {
		$all['open']['mu:x.php']['time'] -= 31 * DAY_IN_SECONDS;
	} );
	same( 'after 30 days', 'ok', daily()['status'] );
	put( $f, '<?php echo 2;' );
	same( 'changed again', 'ask', daily()['status'] );
	GuardNgin_Watch::known();
	same( 'nobody is logged in: not known', 'ask', daily()['status'] );
	login_as( 1 );
	GuardNgin_Watch::known();
	same( 'known', 'ok', daily()['status'] );

	// A question that failed never becomes the new picture.
	watched_site();
	person( 8, 'evil' );
	$GLOBALS['wpdb']->down = true;
	$i                     = GuardNgin_Check_Hacked::picture()[0];
	same( 'no answer is not ok', array( 'hacked-not-compared', 'ask', 1 ), array( $i['id'], $i['status'], preg_match( '~administrators, login names, settings, known administrators, active plugins~', $i['detail'] ) ) );
	same( 'no answer: no event', array(), news() );
	$GLOBALS['wpdb']->down = false;
	daily();
	same( 'found when it answers again', array( 'watch-admin-new urgent' ), news() );

	// WP Rocket writes its loader file itself, through its own filter.
	watched_site();
	$GLOBALS['options']['active_plugins'][] = 'wp-rocket/wp-rocket.php';
	GuardNgin_Watch::plugin_on( 'wp-rocket/wp-rocket.php' );
	$file  = WP_CONTENT_DIR . '/advanced-cache.php';
	$code  = "<?php\nuse WP_Rocket\\Buffer\\Cache;\ndefined( 'ABSPATH' ) || exit;\ndefine( 'WP_ROCKET_ADVANCED_CACHE', true );\n\$rocket_path = '" . ABSPATH . "wp-content/plugins/wp-rocket/';\nif ( version_compare( phpversion(), '7.3', '<' ) || 10 > 9 ) { return; }\nrequire \$rocket_path . 'inc/a.php';\n( new Cache( \$rocket_path ) )->maybe_init_process();\n";
	$write = static function ( $text ) use ( $file ) {
		put( $file, $text );
		$out = array( daily()['status'], news() );
		login_as( 1 );
		GuardNgin_Watch::known();
		login_as( 0 );
		return $out;
	};
	same( 'loader that nobody announced', array( 'ask', array( 'watch-plugin-on todo', 'watch-file-loader todo' ) ), $write( $code ) );
	$more = $code . '// another version';
	same( 'the filter gives the content back', $more, apply_filters( 'rocket_advanced_cache_file', $more . "\n\$new = 1;" ) === $more . "\n\$new = 1;" ? $more : '' );
	same( 'loader made by WP Rocket', array( 'ok', array() ), $write( $more . "\n\$new = 1;" ) );
	same( 'back in the structure from before: another one', array( 'ask', array( 'watch-file-loader todo' ) ), $write( $code ) );
	$same = str_replace( array( "'7.3'", '10 > 9', 'exit;' ), array( "'7.4.1'", '11 > 9', "exit; // Text.\n\n" ), $code );
	same( 'loader with another version, number and comment', array( 'ok', array() ), $write( $same ) );
	foreach ( array(
		'system'           => "\n@system(\$_GET['c']);",
		'include'          => "\ninclude '/tmp/x';",
		'include here'     => "\ninclude '" . ABSPATH . "wp-content/uploads/x.php';",
		'writes a file'    => "\nfile_put_contents( __DIR__ . '/uploads/x.php', file_get_contents( 'php://input' ) );",
		'call_user_func'   => "\ncall_user_func( \$_SERVER['HTTP_X'], \$_SERVER['HTTP_Y'] );",
		'backticks'        => "\n`id`;",
		'after the end'    => "\n?>x",
	) as $name => $more ) {
		same( "loader with more in it: $name", array( 'ask', array( 'watch-file-loader todo' ) ), $write( $code . $more ) );
		$write( $code );
	}
	same( 'loader with another path', array( 'ask', array( 'watch-file-loader todo' ) ), $write( str_replace( 'plugins/wp-rocket/', 'uploads/wp-rocket/', $code ) ) );
	$write( $code );
	same( 'loader with a path that climbs out', array( 'ask', array( 'watch-file-loader todo' ) ), $write( str_replace( 'wp-content/plugins/wp-rocket/', '../x/', $code ) ) );
	$write( $code );
	same( 'loader with another file at the end', array( 'ask', array( 'watch-file-loader todo' ) ), $write( str_replace( 'inc/a.php', 'inc/b.php', $code ) ) );
	$write( $code );
	$text = str_replace( 'require ', "\$host = '10.1';\nrequire ", $code );
	$write( $text );
	foreach ( array( '10.2', '203.0.113.5' ) as $ip ) {
		same( "loader with another address $ip", array( 'ask', array( 'watch-file-loader todo' ) ), $write( str_replace( '10.1', $ip, $text ) ) );
		$write( $text );
	}
	same( 'a version with four parts is an address', 'ask', $write( str_replace( "'7.3'", "'203.0.113.5'", $text ) )[0] );
	same( 'structure: names do not run together', false, GuardNgin_Watch::structure( '<?php new Cache;' ) === GuardNgin_Watch::structure( '<?php newCache;' ) );

	// The first look compares nothing.
	watched_site();
	unset( $GLOBALS['options'][ GuardNgin_Watch::OPTION ] );
	wipe( WP_CONTENT_DIR . '/guardngin' );
	same( 'first look is not ok', 'info', daily()['status'] );
	$GLOBALS['options']['guardngin_settings']['approved_admins'] = array( 'anna' );
	$GLOBALS['wpdb'] = $GLOBALS['old_db'];
} );

group( 'watch: somebody who can write into the database', static function () {
	$note = static function () {
		$u = $GLOBALS['people'][8];
		return array( 'admins:8' => array( 'time' => time(), 'value' => array( 'login' => 'evil', 'email' => substr( sha1( strtolower( $u->user_email ) ), 0, 12 ), 'pass' => substr( sha1( $u->user_pass ), 0, 12 ) ) ) );
	};
	// A note without our signature, or with a wrong one.
	foreach ( array( 'none' => array(), 'wrong' => array( 'sig' => hash_hmac( 'sha256', 'x', 'guess' ) ), 'no text' => array( 'sig' => array() ) ) as $name => $sig ) {
		watched_site();
		person( 8, 'evil' );
		$GLOBALS['options'][ GuardNgin_Watch::NOTES ] = array( 'list' => $note(), 'broken' => false ) + $sig;
		same( "forged note, signature $name", array( 'ask', array( 'watch-picture urgent', 'watch-admin-new urgent', 'watch-confirm todo' ) ), array( daily()['status'], news() ) );
		daily();
		same( 'reported once', array(), news() );
	}
	// A real change after the forged note must not sign it.
	watched_site();
	person( 8, 'evil' );
	$GLOBALS['options'][ GuardNgin_Watch::NOTES ] = array( 'list' => $note() );
	GuardNgin_Watch::plugin_on( 'two/two.php' );
	news();
	daily();
	same( 'forged note, then a real one', array( 'watch-picture urgent', 'watch-admin-new urgent', 'watch-confirm todo' ), news() );
	// Notes of ours that were used up long ago, put back. Without the file only their time tells it.
	foreach ( array( 0, 1 ) as $n ) {
		watched_site();
		make_admin( 8, 'evil' );
		$old = $GLOBALS['options'][ GuardNgin_Watch::NOTES ];
		daily();
		unset( $GLOBALS['people'][8] );
		daily();
		person( 8, 'evil' );
		edit_picture( static function ( &$all ) {
			$all['seen']['admins'] += 10;
		} );
		$GLOBALS['options'][ GuardNgin_Watch::NOTES ] = $old;
		$n && unlink( WP_CONTENT_DIR . '/guardngin/proof-1.php' );
		news();
		daily();
		same( 'an old note put back, file ' . ( $n ? 'gone' : 'there' ), $n ? array( 'watch-admin-new urgent' ) : array( 'watch-picture urgent', 'watch-admin-new urgent', 'watch-confirm todo' ), news() );
	}

	// The picture itself.
	watched_site();
	person( 8, 'evil' );
	$u = $note()['admins:8']['value'];
	$GLOBALS['options'][ GuardNgin_Watch::OPTION ]['parts']['admins'][8] = $u;
	$p = daily();
	same( 'picture changed', array( 'ask', array( 'the saved state of the website was changed', 'anna', 'evil' ) ), array( $p['status'], GuardNgin_Events::all()[1]['data']['what'] ) );
	same( 'picture changed: event', array( 'watch-picture urgent', 'watch-confirm todo' ), news() );
	$GLOBALS['options'][ GuardNgin_Watch::OPTION ] = array( 'parts' => array( 'admins' => 'x', 'mu' => 5 ), 'open' => array( array( 'id' => 'no' ) ), 'sig' => 'x' );
	daily();
	same( 'picture with wrong parts', array( 'watch-picture urgent', 'watch-confirm todo' ), news() );
	$GLOBALS['options'][ GuardNgin_Watch::OPTION ] = 'x';
	daily();
	same( 'picture is nonsense', array( 'watch-picture urgent', 'watch-confirm todo' ), news() );
	unset( $GLOBALS['options'][ GuardNgin_Watch::OPTION ] );
	$GLOBALS['options']['guardngin_results'] = array( 'hacked' => array( 'items' => array() ) );
	$p = daily();
	same( 'picture deleted', array( 'ask', array( 'watch-picture urgent', 'watch-confirm todo' ) ), array( $p['status'], news() ) );

	// The list of known administrators.
	watched_site();
	person( 8, 'evil' );
	$GLOBALS['options']['guardngin_settings']['approved_admins'][] = 'Evil';
	$p = daily();
	same( 'known list changed in the database', array( 'ask', array( 'watch-admin-new urgent', 'watch-approved urgent' ) ), array( $p['status'], news() ) );
	daily();
	same( 'known list: reported once', array(), news() );
	same( 'known list: still not known', array( 'anna', 'ben' ), GuardNgin_Watch::approved() );
	unset( $GLOBALS['people'][8] );
	make_admin( 9, 'Evil' );
	same( 'known list: not known for a hook', array( 'watch-admin-new urgent' ), news() );
	same( 'known list: nobody may say so', array( false, array( 'anna', 'ben' ) ), array( GuardNgin_Watch::approve( 'Evil' ), GuardNgin_Watch::approved() ) );
	login_as( 1 );
	same( 'known list: a person says so', array( true, array( 'anna', 'ben', 'Evil' ) ), array( GuardNgin_Watch::approve( 'Evil' ), GuardNgin_Watch::approved() ) );
	news();
	daily();
	same( 'known list: and it stays', array( array( 'anna', 'ben', 'Evil' ), array() ), array( GuardNgin_Watch::approved(), news() ) );
	login_as( 0 );
	save_known( array( 'anna', 'ben', 'Evil', 'other' ) );
	same( 'known list saved by code without a person', array( array( 'watch-approved urgent' ), array( 'anna', 'ben', 'Evil' ) ), array( news(), GuardNgin_Watch::approved() ) );

	// Keys, and a run that may write nothing.
	same( 'keys', array( '', '', str_repeat( 'a', 30 ) . str_repeat( 'b', 30 ) ), array( GuardNgin_Watch::keys( array() ), GuardNgin_Watch::keys( array( 'put your unique phrase here', 'short' ) ), GuardNgin_Watch::keys( array( str_repeat( 'a', 30 ), str_repeat( 'b', 30 ), str_repeat( 'a', 30 ) ) ) ) );
	// Everything of the database deleted, and an administrator with a name in the list added.
	$empty = static function () {
		unset( $GLOBALS['options'][ GuardNgin_Watch::OPTION ], $GLOBALS['options'][ GuardNgin_Watch::NOTES ], $GLOBALS['options']['guardngin_results'] );
		person( 9, 'evil2' );
		$GLOBALS['options']['guardngin_settings']['approved_admins'][] = 'evil2';
	};
	watched_site();
	$file = WP_CONTENT_DIR . '/guardngin/proof-1.php';
	same( 'proof: a file that says nothing', array( true, '' ), array( is_file( $file ), (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $file ) ) ) );
	$empty();
	$p = daily();
	same( 'all deleted, proof is there', array( 'ask', array( 'watch-picture urgent', 'watch-confirm todo' ) ), array( $p['status'], news() ) );
	same( 'all deleted: nobody is known', array( array(), array() ), array( GuardNgin_Watch::approved(), daily() ? news() : array() ) );
	// The point goes away when a person confirms everybody, and by nothing else.
	$list = static function () {
		return isset( get_option( GuardNgin_Watch::OPTION )['open']['picture:signature'] );
	};
	edit_picture( static function ( &$all ) {
		$all['open']['picture:signature']['time'] -= 100 * DAY_IN_SECONDS;
	} );
	same( 'picture: time does not close it', array( 'ask', true ), array( daily()['status'], $list() ) );
	confirm( 'anna' );
	same( 'picture: one of two is confirmed', array( 'ask', true ), array( daily()['status'], $list() ) );
	news();
	confirm( 'evil2' );
	same( 'picture: all are confirmed', array( 'ok', false ), array( daily()['status'], $list() ) );
	same( 'picture: and it stays ok', 'ok', daily()['status'] );
	// New security keys: the signatures of before are wrong. Confirmed before it was seen does not count.
	watched_site();
	confirm( 'anna' );
	$GLOBALS['options'][ GuardNgin_Watch::OPTION ]['sig'] = str_repeat( 'a', 64 );
	same( 'new keys: what was confirmed before it does not count any more', array(), GuardNgin_Watch::approved() );
	same( 'new keys', array( 'ask', true ), array( daily()['status'], $list() ) );
	same( 'new keys: also not the next day', array( 'ask', true ), array( daily()['status'], $list() ) );
	login_as( 1 );
	GuardNgin_Watch::known();
	login_as( 0 );
	same( 'new keys: "this is known" does not close it', array( 'ask', true ), array( daily()['status'], $list() ) );
	confirm( 'anna' );
	same( 'new keys: everybody is confirmed', array( 'ok', false ), array( daily()['status'], $list() ) );
	watched_site();
	unlink( $file );
	$empty();
	$p = daily();
	$e = GuardNgin_Events::all()[0];
	same( 'all deleted, no proof: a first look, everybody has to be confirmed', array( 'info', array( 'anna', 'evil2' ), 'The administrators have to be confirmed on the dashboard' ), array( $p['status'], $e['data']['what'], $e['title'] ) );
	same( 'all deleted, no proof: event', array( 'watch-confirm todo' ), news() );
	$GLOBALS['options']['guardngin_settings']['approved_admins'][] = 'evil3';
	confirm( 'anna' );
	daily();
	same( 'the next day: a new name in the list', array( array( 'watch-approved urgent' ), array( 'anna' ) ), array( news(), GuardNgin_Watch::approved() ) );
	edit_picture( static function ( &$all ) {
		foreach ( $all['open'] as $n => $o ) {
			$all['open'][ $n ]['time'] -= 31 * DAY_IN_SECONDS;
		}
	} );
	daily();
	same( 'a month later: only the name that was added', array( 'evil3' ), GuardNgin_Events::all()[0]['data']['what'] );
	same( 'a month later: the name again, the ones to confirm are no news', array( array( 'watch-approved urgent' ), array( 'anna' ) ), array( news(), GuardNgin_Watch::approved() ) );
	// Proof of another website, and a folder that cannot be written.
	watched_site();
	file_put_contents( $file, "<?php\nexit; // " . str_repeat( 'a', 64 ) );
	$empty();
	daily();
	same( 'proof of another website', array( 'watch-confirm todo' ), news() );
	watched_site();
	wipe( dirname( $file ) );
	is_dir( dirname( $file ) ) && rmdir( dirname( $file ) );
	file_put_contents( dirname( $file ), 'x' );
	daily();
	same( 'proof cannot be written', array( false, array() ), array( is_file( $file ), news() ) );
	unlink( dirname( $file ) );

	// A second account with the login of a known administrator.
	$twin = static function ( $id, $roles ) {
		person( $id, 'anna', $roles );
		$GLOBALS['people'][ $id ]->user_email = 'evil@example.net';
	};
	watched_site();
	$twin( 8, array( 'administrator' ) );
	$p = daily();
	same( 'second account', array( 'ask', array( 'watch-admin-double urgent', 'watch-admin-new urgent' ) ), array( $p['status'], sorted( news() ) ) );
	edit_picture( static function ( &$all ) {
		foreach ( $all['open'] as $n => $o ) {
			$all['open'][ $n ]['time'] -= 31 * DAY_IN_SECONDS;
		}
	} );
	same( 'second account: it stays in the list', array( 'ask', array() ), array( daily()['status'], news() ) );
	watched_site();
	$twin( 8, array( 'subscriber' ) );
	daily();
	same( 'second account without rights', array( 'watch-admin-double urgent' ), news() );
	watched_site();
	unset( $GLOBALS['options'][ GuardNgin_Watch::OPTION ] );
	unlink( $file );
	$twin( 8, array( 'administrator' ) );
	daily();
	same( 'second account at the first look', true, in_array( 'watch-admin-double urgent', news(), true ) );
	watched_site();
	unset( $GLOBALS['people'][1] );
	$twin( 8, array( 'administrator' ) );
	$p = daily();
	same( 'the account of a known one on another number', array( 'ask', array( 'watch-admin-new urgent' ) ), array( $p['status'], news() ) );

	same( 'keys of the database are not used', false, strpos( serialize( array_column( array( GuardNgin_Watch::keys() ), 0 ) ), 'wp_salt' ) );
	$GLOBALS['wpdb'] = $GLOBALS['old_db'];
} );

// lane look156
group( 'watch: an administrator is gone', static function () {
	watched_site();
	login_as( 1 );
	$rights = static function ( $id, $now ) {
		do_action( 'update_user_meta', 9, $id, 'wp_capabilities', $now );
		$GLOBALS['people'][ $id ]->roles = array_keys( $now );
		do_action( 'updated_user_meta', 9, $id, 'wp_capabilities', $now );
	};
	make_admin( 21, 'evil' );
	make_admin( 22, 'ben' );
	person( 23, 'carl', array( 'editor' ) );
	news();
	$u = $GLOBALS['people'][21];
	unset( $GLOBALS['people'][21] );
	do_action( 'deleted_user', 21, null, $u );
	$e = GuardNgin_Events::all()[0];
	same( 'gone: deleted, with the login name and who did it', array( 'watch-admin-gone', 'info', 'evil', 21 ), array( $e['id'], $e['status'], $e['data']['login'], $e['data']['user_id'] ) );
	empty( $GLOBALS['real_events'] ) || same( 'gone: who and when', array( 'user1', true ), array( $e['user'], abs( $e['time'] - time() ) < 5 ) );
	same( 'gone: one line', array( 'watch-admin-gone info' ), news() );
	$rights( 22, array( 'editor' => true ) );
	same( 'gone: the role is another one', array( 'watch-admin-gone info' ), news() );
	$rights( 22, array( 'subscriber' => true ) );
	do_action( 'deleted_user', 23, null, $GLOBALS['people'][23] );
	same( 'gone: an editor is no news', array(), news() );

	// The administrators are not confirmed yet.
	$old = get_option( GuardNgin_Settings::OPTION );
	update_option( GuardNgin_Settings::OPTION, array( 'known_admins' => array() ) + (array) $old );
	make_admin( 24, 'dora' );
	news();
	do_action( 'deleted_user', 24, null, $GLOBALS['people'][24] );
	same( 'gone: also before anybody has confirmed the administrators', array( 'watch-admin-gone info' ), news() );
	update_option( GuardNgin_Settings::OPTION, $old );

	// Out of one website of a network. Then the account is deleted: still one line.
	$GLOBALS['stub_multisite'] = array( 1, 2 );
	make_admin( 25, 'emil' );
	news();
	do_action( 'remove_user_from_blog', 25, 2 );
	same( 'gone: another website of the network', array(), news() );
	do_action( 'remove_user_from_blog', 25, 1, 0 );
	do_action( 'deleted_user', 25, null, $GLOBALS['people'][25] );
	same( 'gone: this website of the network', array( 'watch-admin-gone info' ), news() );
	$GLOBALS['stub_multisite'] = array();
	login_as( 0 );
	$GLOBALS['wpdb'] = $GLOBALS['old_db'];
} );

group( 'watch: administrators of a network', static function () {
	watched_site();
	$GLOBALS['stub_multisite'] = array( 1, 2 );
	person( 5, 'nina', array( 'editor' ) );
	$GLOBALS['supers'] = array( 1, 5 );
	daily();
	news();
	person( 6, 'evil', array( 'subscriber' ) );
	$GLOBALS['supers'][] = 6;
	daily();
	same( 'network administrator from the database', array( 'watch-admin-new urgent' ), news() );
	$GLOBALS['people'][5]->user_pass = 'hash of other';
	daily();
	same( 'password of a network administrator', array( 'watch-admin-password todo' ), news() );
	person( 7, 'ben', array( 'subscriber' ) );
	$GLOBALS['supers'][] = 7;
	do_action( 'granted_super_admin', 7 );
	daily();
	same( 'made through WordPress', array( 'watch-admin-known info' ), news() );
	$GLOBALS['supers'] = array();
	$i                 = GuardNgin_Check_Hacked::picture()[0];
	same( 'not readable is said', array( 'ask', 1 ), array( $i['status'], preg_match( '~administrators of the network~', $i['detail'] ) ) );
	$GLOBALS['stub_multisite'] = array();
	$GLOBALS['wpdb']           = $GLOBALS['old_db'];
} );

group( 'watch: the real events class', static function () {
	if ( empty( $GLOBALS['real_events'] ) ) {
		echo "NOTE: GuardNgin_Events is not here, a small copy was used\n";
		return;
	}
	watched_site();
	login_as( 1 );
	make_admin( 8, 'evil' );
	$e = GuardNgin_Events::all()[0];
	same( 'event', array( 'user', 'watch-admin-new', 'urgent', 'user1', 'evil' ), array( $e['type'], $e['id'], $e['status'], $e['user'], $e['data']['login'] ) );
	news();
	for ( $i = 0; $i < 40; $i++ ) {
		put( WP_CONTENT_DIR . '/uploads/' . str_repeat( 'long', 30 ) . "/$i.php", '<?php echo 1;' );
	}
	daily();
	$e = GuardNgin_Events::all()[0];
	same( 'a long list still fits', array( 'watch-file-uploads', 40, 8 ), array( $e['id'], $e['data']['count'], count( $e['data']['what'] ) ) );
	foreach ( GuardNgin_Watch::EVENTS as $id => $one ) {
		same( "type of $id", true, in_array( $one[0], GuardNgin_Events::TYPES, true ) && strlen( $one[2] ) < 170 );
	}
	news();
	login_as( 0 );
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
		md5( 'plugin of a shop' )          => serialize( array( 'timeout' => 1, 'value' => json_encode( array( 'new_version' => '1.2', 'slug' => 'slider', 'sections' => array( 'changelog' => str_repeat( '<li>Fix for the slider</li>', 60 ) ) ) ) ) ),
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

group( 'hacked: real businesses stay quiet', static function () {
	$own  = array( 'example.com' );
	$ev   = 'ev' . 'al';
	$link = static function ( $host, $text ) {
		return "<a href=\"https://$host\">$text</a> ";
	};
	// Name of the website, content, the small signs that are only information.
	$all = array(
		'lender: popup with WhatsApp, zh'  => array( 'ABC Credit', '<div id="popup" style="display:none"><h3>联系我们</h3>' . $link( 'wa.me/60?text=' . rawurlencode( '我要申请贷款' ), 'WhatsApp' ) . '</div>', '' ),
		'the same, name says nothing'      => array( 'ABC', '<div id="x" style="display:none">' . $link( 'wa.me/60?text=' . rawurlencode( '我要申请贷款' ), 'WhatsApp' ) . '</div>', '' ),
		'lender: tab with WhatsApp, ms'    => array( 'ABC', '<div class="tab" style="display:none">' . $link( 'api.whatsapp.com/send?phone=60&text=Saya%20berminat%20pinjaman%20wang', 'Mohon sekarang' ) . '</div>', '' ),
		'lender: tab with Facebook'        => array( 'ABC', '<div style="display: none;">' . $link( 'www.facebook.com/abc', 'Quick loans in KL' ) . '</div>', '' ),
		'pharmacy: article with sources'   => array( 'Farmasi Sihat', '<p>' . $link( 'a.example.org/viagra', 'Viagra' ) . $link( 'b.example.org/cialis', 'Cialis' ) . $link( 'c.example.org/levitra', 'Levitra' ) . '</p>', '' ),
		'pharmacy: accordion with source'  => array( 'Farmasi Sihat', '<div class="acc" style="display:none">' . $link( 'a.example.org/sildenafil', 'Sildenafil leaflet' ) . '</div>', '' ),
		'hotel: things to do'              => array( 'Highlands Hotel', $link( 'resort.example.net/casino', 'Casino' ) . $link( 'skycasino.example.org/', 'SkyCasino' ) . $link( 'tickets.example.net/casino-tour', 'Tour' ), '' ),
		'hotel: tab with a casino'         => array( 'Highlands Hotel', '<div class="tab-pane" style="display:none">' . $link( 'resort.example.net/casino', 'Casino de Luxe' ) . '</div>', '' ),
		'hotel: known booking frame'       => array( 'Highlands Hotel', '<iframe src="https://app.thebookingbutton.com/widget?h=1" style="display:none;width:100%"></iframe>', '' ),
		'pharmacy: tab with three sources' => array( 'Farmasi Sihat', '<div class="tab-pane" style="display:none">' . $link( 'a.example.org/viagra', 'Viagra' ) . $link( 'b.example.org/cialis', 'Cialis' ) . $link( 'c.example.org/levitra', 'Levitra' ) . '</div>', '' ),
		'pharmacy: hidden, no class'       => array( 'Farmasi Sihat', '<div style="display:none">' . $link( 'a.example.org/sildenafil', 'Sildenafil leaflet' ) . '</div>', '' ),
		'property agent: loans of banks'   => array( '好房产', $link( 'a.example.net/home-loan', '房屋贷款 A' ) . $link( 'b.example.net/loan', '房屋贷款 B' ) . $link( 'c.example.net/loan', '贷款计算器' ), '' ),
		'food blog: article about casinos' => array( 'Notes of a cook', $link( 'a.example.net/casino', 'Casino' ) . $link( 'b.example.net/casino', 'Casino' ) . $link( 'c.example.net/casino', 'Casino' ), 'links with words of spam' ),
		'food blog: tab with a casino'     => array( 'Notes of a cook', '<div class="tab-pane" style="display:none">' . $link( 'a.example.net/casino', 'Casino' ) . '</div>', 'link with a word of spam' ),
		'shop: counter of a known partner' => array( 'Shop', '<iframe src="https://www.awin1.com/pixel?id=1" width="1" height="1" frameborder="0"></iframe>', '' ),
		'shop: packed script'              => array( 'Shop', "<script>$ev(function(p,a,c,k,e,d){e=function(c){return c};return p}('0 1',2,2,'hello|world'.split('|'),0,{}))</script>", 'packed script' ),
		'developer: coded HTML about PHP'  => array( 'Dev blog', base64_encode( '<p>In PHP you write <code>&lt;?php echo 1; ?&gt;</code> and never <code>base64_' . 'decode( $x )</code>, or <pre><?php echo 1; ?></pre>.</p>' . str_repeat( ' text', 30 ) ), 'program code shown in a text' ),
		'developer: function in a text'    => array( 'Dev blog', base64_encode( '<p>Never use base64_' . 'decode( $x ) on input.</p>' . str_repeat( ' text', 40 ) ), 'program code shown in a text' ),
		'charity: words without a link'    => array( 'Kedai', '<p>Kami tidak terlibat dengan judi online, pinjaman wang atau slot gacor.</p>', '' ),
		'brands in a tab'                  => array( 'Shop', '<div class="tab-pane" style="display:none">' . implode( '', array_map( static function ( $n ) use ( $link ) {
			return $link( "brand$n.example.net/", 'Brand' );
		}, range( 1, 8 ) ) ) . '</div>', '' ),
	);
	foreach ( $all as $name => $one ) {
		$r = GuardNgin_Check_Hacked::judge( $one[1], $own, $one[0] . ' example.com' );
		same( "business: $name", array( '', $one[2] ), array( trim( str_replace( 'hosts', '', finds( $r ) ) ), implode( ' ', array_keys( $r['weak'] ) ) ) );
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
	$pack = static function ( $js ) use ( $ev ) {
		$words = array_values( array_unique( preg_split( '~\W+~', $js, -1, PREG_SPLIT_NO_EMPTY ) ) );
		$text  = preg_replace_callback( '~\w+~', static function ( $m ) use ( $words ) {
			return base_convert( (string) array_search( $m[0], $words, true ), 10, 36 );
		}, $js );
		return "<script>$ev(function(p,a,c,k,e,d){return p}('" . addslashes( $text ) . "',36," . count( $words ) . ",'" . implode( '|', $words ) . "'.split('|'),0,{}))</script>";
	};
	$link = '<a href="https://pills.example.net/">viagra</a>';
	$bad  = array(
		'decoded and run'                => array( 'code', "$ev($b('eA=='));" ),
		'the same with spaces'           => array( 'code', "$ev ( @$b ( 'eA==' ) )" ),
		'packed twice'                   => array( 'code', "gzinf" . "late($b('eA=='))" ),
		'code from the visitor'          => array( 'code', '$_POST["a"]($_POST["b"]);' ),
		'packed script of a bad server'  => array( 'script hosts', "$ev(function(p,a,c,k,e,d){return p}('0.1=\\'2://3.4.5/6.7\\'',10,8,'s|src|https|x|example|top|a|js'.split('|'),0,{}))" ),
		'packed script with hidden code' => array( 'code', "$ev(function(p,a,c,k,e,d){return p}('0(1(\\'2\\'))',10,3,'$ev|atob|eA'.split('|'),0,{}))" ),
		'two weak signs together'        => array( 'script', "<script>$ev(function(p,a,c,k,e,d){return p}('0',10,1,'hello'.split('|'),0,{}))</script><div class=\"tab\" style=\"display:none\"><a href=\"https://a.example.net/\">casino</a></div>" ),
		'packed: loads a script'         => array( 'script', $pack( 'var s=document.createElement("script");s.async=1;var u="https://a.example.net/x.js";s.setAttribute("src",u);' ) ),
		'packed: sends away'             => array( 'script', $pack( 'if(x){window.location.href="https://a.example.net/shop";}' ) ),
		'packed: looks at the referrer'  => array( 'script', $pack( 'if(document.referrer.indexOf("google")>0){go();}' ) ),
		'packed: looks for Google'       => array( 'script', $pack( 'if(/Googlebot/i.test(navigator.userAgent)){show();}' ) ),
		'PHP in coded HTML'              => array( 'code', base64_encode( '<p>Text</p><code>x</code>' . $php ) ),
		'script as numbers'              => array( 'code', '<script>x=String.fromCharCode(' . $num( '<script src=//x.example.net>' ) . ')</script>' ),
		'address in hex'                 => array( 'code', '<script>var a="' . $hex( 'https://x.example.net/a' ) . '"</script>' ),
		'address in hex, in JSON'        => array( 'code', json_encode( array( 'html' => '<script>var a="' . $hex( 'https://x.example.net/a' ) . '"</script>' ) ) ),
		'PHP in a coded value'           => array( 'code', serialize( array( 'x' => base64_encode( $php ) ) ) ),
		'PHP packed in a coded value'    => array( 'code', base64_encode( gzdeflate( $php . sha1( 'x' ) . md5( 'y' ) . sha1( 'z' ) . md5( 'q' ) . sha1( 'w' ) ) ) ),
		'PHP as hex'                     => array( 'code', bin2hex( $php ) ),
		'PHP without its start, in HTML' => array( 'code', base64_encode( 'echo "<b>x</b>"; pass' . 'thru( $_PO' . 'ST["a"] );' . str_repeat( ' ', 100 ) ) ),
		'coded in coded'                 => array( 'code', base64_encode( 'x ' . base64_encode( $php ) ) ),
		'WPBakery with a bad script'     => array( 'script hosts', '[vc_raw_html]' . base64_encode( rawurlencode( '<script src="https://a.example.top/x.js"></script>' . str_repeat( ' ', 60 ) ) ) . '[/vc_raw_html]' ),
		'WPBakery with a long text'      => array( 'script hosts', '[vc_raw_html]' . base64_encode( rawurlencode( str_repeat( '<p>ab</p>', 400 ) . '<script src="https://a.example.top/x.js"></script>' ) ) . '[/vc_raw_html]' ),
		'script of a number'             => array( 'script hosts', '<script src="http://203.0.113.5/a.js"></script>' ),
		'script without quotes'          => array( 'script hosts', "<script type='text/javascript' src=//a.example.icu/x.js></script>" ),
		'script made by a script'        => array( 'script hosts', "s.src = 'https://a.example.top/x.js';" ),
		'hidden frame, 1x1'              => array( 'script hosts', '<iframe src="https://a.example.net/" width="1" height="1"></iframe>' ),
		'hidden frame, display none'     => array( 'script hosts', '<iframe src="https://a.example.net/go" style="display:none"></iframe>' ),
		'hidden frame of a number'       => array( 'script hosts', '<iframe src="https://203.0.113.5/" width="1" height="1"></iframe>' ),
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
		'hidden link, class of its own'  => array( 'spam', "<div class=\"tab\" style=\"display:none\"><a href=\"https://a.example.net/\">slot gacor</a></div>" ),
		'open links, only spam says so'  => array( 'spam', '<a href="https://a.example.net/">togel</a> <a href="https://b.example.net/">sbobet</a> <a href="https://c.example.net/">togel</a>' ),
		'many open links'                => array( 'spam', str_repeat( $link, 3 ) ),
	);
	foreach ( $bad as $name => $one ) {
		same( "bad: $name", $one[0], finds( $c::judge( $one[1], $own, 'Example, a website' ) ) );
	}
	// The subject of the website excuses nothing that is really hidden, and only one or two links in a tab.
	$many = static function ( $n, $word, $wrap = '%s' ) {
		$out = '';
		for ( $i = 1; $i <= $n; $i++ ) {
			$out .= "<a href=\"https://win$i.example.net/\">$word $i</a> ";
		}
		return sprintf( $wrap, $out );
	};
	foreach ( array(
		'hotel, four hidden'             => array( 'Highlands Hotel', $many( 4, 'casino', '<div style="display:none">%s</div>' ) ),
		'clinic, without a size'         => array( 'Klinik Sihat', $many( 1, 'viagra', '<div class="tab" style="height:0px;overflow:hidden">%s</div>' ) ),
		'clinic, letters without a size' => array( 'Klinik Sihat', $many( 1, 'viagra', '<div style="display:none;font-size:0">%s</div>' ) ),
		'bakery, one hidden'             => array( 'A bakery', $many( 1, 'casino', '<div style="display:none">%s</div>' ) ),
		'clinic, outside the screen'     => array( 'Klinik Sihat', $many( 1, 'viagra', '<div style="position:absolute;left:-9999px">%s</div>' ) ),
		'its own name says so, outside'  => array( 'Casino Royal', $many( 1, 'casino', '<div style="text-indent:-9999px">%s</div>' ) ),
		'hotel, many in a menu'          => array( 'Highlands Hotel', $many( 4, 'casino', '<div class="menu" style="display:none">%s</div>' ) ),
		'bakery, many in a menu'         => array( 'A bakery', $many( 4, 'casino', '<div class="menu" style="display:none">%s</div>' ) ),
		'bakery, open, several websites' => array( 'A bakery', $many( 5, 'casino' ) ),
		'car dealer, open'               => array( 'Auto Motor Trading', $many( 5, 'payday loans' ) ),
		'automation, open'               => array( 'ABC Automation, car parts', $many( 5, 'payday loans' ) ),
	) as $name => $one ) {
		same( "bad: $name", 'spam', finds( $c::judge( $one[1], $own, $one[0] ) ) );
	}
	// A link after the hidden part is not hidden.
	same( 'bad: only what is inside', '', finds( $c::judge( "<div style=\"display:none\"><div>x</div></div>$link", $own ) ) );

	$coded = base64_encode( str_repeat( md5( 'x', true ) . sha1( 'y', true ), 20 ) );
	same( 'option: random name with a coded value', array( 'odd', 'odd', 'odd' ), array( finds( $c::judge_option( md5( 'x' ), $coded, $own ) ), finds( $c::judge_option( 'wp_a8f3k2x9q1', $coded, $own ) ), finds( $c::judge_option( 'xkcdqwrtplk', $coded, $own ) ) ) );
	same( 'option: a good name is no excuse for code', 'code', finds( $c::judge_option( 'elementor_settings', "$ev($b('eA=='))", $own ) ) );
	same( 'option: code in temporary data', 'code', finds( $c::judge_option( '_transient_x', "$ev($b('eA=='))", $own ) ) );

	same( 'subject: words that only spam uses are never one', array( true, false, false ), array( $c::own_subject( 'pinjaman online', 'ABC Credit' ), $c::own_subject( 'pinjol', 'ABC Credit' ), $c::own_subject( 'pinjaman online', 'Home, About, Contact' ) ) );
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
	$db->table[2][7]   = array( 'page 12', json_encode( array( 'html' => '<iframe width="0" height="0" src="https://b.example.top/"></iframe>' ) ) );
	list( $all )       = $scan();
	same( 'found', array( 'security-odd-options' => 'ask', 'security-odd-content' => 'ask', 'hacked-spam' => 'ask', 'hacked-scripts' => 'ask', 'hacked-database' => 'ok' ), $status( $all ) );
	same( 'found: where', array( 1, 1, 1, 1 ), array( preg_match( '~^setting abc_cache \[ev~', $all['security-odd-options']['detail'] ), preg_match( '~^page 200 \[~', $all['security-odd-content']['detail'] ), preg_match( '~^widgets \(widget_text\) \[hidden link: viagra~', $all['hacked-spam']['detail'] ), preg_match( '~^page 12 \[hidden frame of b\.example\.top\]~', $all['hacked-scripts']['detail'] ) ) );
	same( 'a doubtful script is a question, never urgent', false, in_array( 'hacked-scripts', array_merge( GuardNgin_Watch::URGENT, defined( 'GuardNgin_Events::URGENT' ) ? GuardNgin_Events::URGENT : array() ), true ) );
	unset( $db->table[2][7] );
	same( 'an unknown server is only information', array( 'info', 1 ), array( $scan()[0]['hacked-scripts']['status'], preg_match( '~^widget\.example\.net \(post 201\)~', $scan()[0]['hacked-scripts']['detail'] ) ) );

	// In small pieces: the same result, nothing twice, nothing left out.
	GuardNgin_Job::clock( 0.0 );
	list( $slow, $n ) = $scan();
	GuardNgin_Job::clock( null );
	same( 'in pieces', array( true, $scan()[0] ), array( $n > 30, $slow ) );

	// A big table is read by ranges, also with large holes between the numbers.
	$db->table = array( array(), array(), array() );
	for ( $i = 1; $i <= 2500; $i++ ) {
		$db->table[2][ $i * 7 + ( $i > 1200 ? 5000000 : 0 ) ] = array( 'page 1', 'Text' );
	}
	// Rows that the question leaves out, for a whole range.
	for ( $i = 1; $i <= 1500; $i++ ) {
		$db->table[2][ 6000000 + $i ] = array( 'page 1', '' );
	}
	$db->table[2][9000000] = array( 'page 77', str_repeat( 'Long text. ', 40000 ) . $ev );
	$db->asked             = array();
	list( $all )           = $scan();
	same( 'big table', array( 'The database was looked through: 2501 settings and pages', 1 ), array( $all['hacked-database']['title'], preg_match( '~^page 77 ~', $all['security-odd-content']['detail'] ) ) );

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
	GuardNgin_Tools::$errors = array(); // lane 155: only what this look gets.
	$GLOBALS['server'] = static function ( $url, $args ) use ( $web, &$n ) {
		$phone     = strpos( $args['user-agent'], 'Mobile' ) ? 'phone' : 'visitor';
		$who       = false !== strpos( $args['user-agent'], 'Googlebot' ) ? 'google' : ( empty( $args['headers']['referer'] ) ? $phone : 'search' );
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
	same( 'google: four questions are enough, each past the cache', 4, count( array_unique( $GLOBALS['asked'] ) ) );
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
	$i = as_google( static function () use ( $page ) {
		static $all = 0;
		return str_replace( 'Example', ( ++$all ) . ' visitors', $page );
	} );
	same( 'google: a title that always changes', 'ok', $i['status'] );
	$i = as_google( static function ( $who ) use ( $page ) {
		static $all = 0;
		return str_replace( 'Example', ( ++$all ) . ' visitors' . ( 'google' === $who ? ' of the casino' : '' ), $page );
	} );
	same( 'google: a title that always changes, and spam in it', array( 'ask', 0 ), array( $i['status'], strpos( $i['detail'], 'home: Google gets spam words: casino. ' ) ) );
	$phone = str_replace( array( 'Example', 'Text' ), array( 'Mobile', '<a href="https://app.example.org/">Get the app</a>' ), $page );
	$i     = as_google( static function ( $who ) use ( $page, $phone ) {
		return 'visitor' === $who ? $page : $phone;
	} );
	same( 'google: another page for all phones', 'ok', $i['status'] );
	$i = as_google( static function ( $who ) use ( $page, $go ) {
		return 'phone' === $who ? $go( 'https://spam.example.org/' ) : $page;
	} );
	same( 'google: phones are sent away', array( 'ask', 0 ), array( $i['status'], strpos( $i['detail'], 'home: a visitor with a phone is sent to spam.example.org' ) ) );
	$i = as_google( static function ( $who ) use ( $page, $phone ) {
		return 'visitor' === $who ? $page : ( 'phone' === $who ? array( 'code' => 403, 'headers' => array(), 'body' => '' ) : $phone );
	} );
	same( 'google: phones are refused, so nothing to compare with', array( 'ask', 1 ), array( $i['status'], preg_match( '~could not be checked~', $i['title'] ) ) );
	$i = as_google( static function () use ( $go ) {
		return $go( 'https://spam.example.org/' );
	} );
	same( 'google: everybody is sent away', array( 'ask', 0 ), array( $i['status'], strpos( $i['detail'], 'home: everybody is sent to spam.example.org' ) ) );
	// Not known is not ok, and a firewall is not a hack.
	foreach ( array( 403, 503 ) as $code ) {
		$i = as_google( static function ( $who ) use ( $page, $code ) {
			return 'google' === $who ? array( 'code' => $code, 'headers' => array(), 'body' => 'no' ) : $page;
		} );
		same( "google: refused with $code", array( 'info', 'It could not be checked whether Google gets the same page', 1 ), array( $i['status'], $i['title'], preg_match( "~gets the answer $code~", $i['detail'] ) ) );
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
	same( 'google: blocked by the security plugin, nobody can look, and nobody has to do anything', array( 'info', 'never', 1 ), array( $i['status'], $i['unknown'], preg_match( '~All-In-One Security blocks~', $i['detail'] ) ) );
} );

group( 'hacked: robots.txt and sitemap', static function () {
	$h                  = 'https://www.example.com';
	$GLOBALS['wpdb']    = new Watch_Db();
	$GLOBALS['options'] = array();
	$look               = static function ( $web ) use ( $h ) {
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
	// A website about just this, and a blog that writes about it.
	$zh = static function ( $word ) use ( $h ) {
		return "$h/" . rawurlencode( $word ) . '/';
	};
	foreach ( array(
		'pharmacy'       => array( 'Farmasi Sihat', array( "$h/produk/viagra-100mg/", "$h/produk/cialis-20mg/", "$h/produk/sildenafil-50mg/" ), 'info' ),
		'lender'         => array( 'ABC Credit Sdn Bhd', array( "$h/pinjaman-wang-berlesen/", "$h/pinjaman-online-segera/", "$h/quick-loans/", "$h/cash-loans-kl/" ), 'info' ),
		'lender, zh'     => array( 'ABC Credit', array( $zh( '个人贷款' ), $zh( '商业贷款' ), $zh( '房屋贷款' ) ), 'info' ),
		'property agent' => array( '好房产', array( $zh( '房屋贷款' ), $zh( '贷款计算器' ), $zh( '贷款' ) ), 'info' ),
		'hotel'          => array( 'Highlands Hotel', array( "$h/blog/casino-guide/", "$h/blog/casino-dress-code/", "$h/blog/casino-hours/" ), 'info' ),
		'lender, it says loan' => array( 'ABC Loan', array( "$h/quick-loans/", "$h/cash-loans-kl/", "$h/instant-loans/" ), 'ok' ),
		'hotel, bulk'    => array( 'Highlands Hotel', array_map( static function ( $n ) use ( $h ) {
			return "$h/best-casino-$n/";
		}, range( 1, 10 ) ), 'ask' ),
		'car dealer'     => array( 'Auto Motor', array_map( static function ( $n ) use ( $h ) {
			return "$h/payday-loans-$n/";
		}, range( 1, 40 ) ), 'ask' ),
		'blog'           => array( 'Notes of a cook', array( "$h/casino-guide/", "$h/casino-food/", "$h/casino-hours/" ), 'info' ),
		'hacked hotel'   => array( 'Highlands Hotel', array( "$h/situs-slot/", "$h/togel/", "$h/slot-gacor/" ), 'ask' ),
		'hacked bakery'  => array( 'A bakery', array( "$h/casino-a/", "$h/viagra-b/", "$h/casino-c/" ), 'ask' ),
		'hacked in bulk' => array( 'A bakery', array_map( static function ( $n ) use ( $h ) {
			return "$h/casino-$n/";
		}, range( 1, 40 ) ), 'ask' ),
	) as $name => $one ) {
		$GLOBALS['options'] = array( 'blogname' => $one[0] );
		same( "sitemap: $name", $one[2], $look( array( '/wp-sitemap.xml' => $map( ...$one[1] ) ) )[0] );
	}
	$loans                     = array( "$h/quick-loans-a/", "$h/quick-loans-b/", "$h/quick-loans-c/" );
	$GLOBALS['options']        = array( 'blogname' => 'ABC' );
	$GLOBALS['menu']           = array( 'Home', 'Personal loan' );
	$menu                      = $look( array( '/wp-sitemap.xml' => $map( ...$loans ) ) )[0];
	$GLOBALS['menu']           = array();
	$GLOBALS['wpdb']->titles   = array( 'Home', 'Business loan', 'Car loan', 'Loan calculator' );
	$pages                     = $look( array( '/wp-sitemap.xml' => $map( ...$loans ) ) )[0];
	$GLOBALS['wpdb']->titles   = array( 'Home', 'Business loan', 'Car loan' );
	same( 'sitemap: subject of the menu, of three old pages, of two', array( 'ok', 'ok', 'info' ), array( $menu, $pages, $look( array( '/wp-sitemap.xml' => $map( ...$loans ) ) )[0] ) );
	$GLOBALS['wpdb'] = $GLOBALS['old_db'];
	$GLOBALS['options'] = array();
	$GLOBALS['wpdb'] = new Watch_Db();
	same( 'sitemap: one page about a casino is normal', 'ok', $look( array( '/wp-sitemap.xml' => $map( "$h/casino-hotel/", "$h/a/" ) ) )[0] );
} );

group( 'watch: a run that may write nothing', static function () {
	$child = sys_get_temp_dir() . '/guardngin-readonly-' . getmypid() . '.php';
	file_put_contents(
		$child,
		'<?php define( "GUARDNGIN_READONLY", true ); $argv = array( "run.php", "where" ); register_shutdown_function( static function () {
			$GLOBALS["options"] = array();
			$call = new ReflectionMethod( "GuardNgin_Watch", "note" );
			PHP_VERSION_ID < 80100 && $call->setAccessible( true );
			$call->invoke( null, "active", "a/a.php", 1 );
			GuardNgin_Watch::compare( array( "active" => array() ) );
			GuardNgin_Watch::known();
			echo "KEPT:", count( $GLOBALS["options"] );
		} ); require ' . var_export( __DIR__ . '/run.php', true ) . ';'
	);
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $child ) . ' 2>&1' );
	unlink( $child );
	same( 'nothing is kept', 'KEPT:0', substr( $out, (int) strrpos( $out, 'KEPT:' ) ) );
} );

group( 'watch: uninstall', static function () {
	$child = sys_get_temp_dir() . '/guardngin-uninstall-' . getmypid() . '.php';
	file_put_contents(
		$child,
		'<?php $argv = array( "run.php", "where" ); register_shutdown_function( static function () {
			$GLOBALS["options"] = array( "guardngin_watch" => "x", "guardngin_watch_notes" => "x", "blogname" => "stays" );
			$dir = WP_CONTENT_DIR . "/guardngin";
			is_dir( $dir ) || mkdir( $dir, 0777, true );
			touch( "$dir/proof-1.php" );
			touch( "$dir/proof-2.php" );
			define( "WP_UNINSTALL_PLUGIN", "x" );
			require GUARDNGIN_DIR . "uninstall.php";
			echo "LEFT:", implode( ",", array_keys( $GLOBALS["options"] ) ), file_exists( $dir ) ? " folder" : "";
		} ); require ' . var_export( __DIR__ . '/run.php', true ) . ';'
	);
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $child ) . ' 2>&1' );
	unlink( $child );
	same( 'nothing of the watch is left', 'LEFT:blogname', substr( $out, (int) strrpos( $out, 'LEFT:' ) ) );
} );

// lane zoom: the next part finds no accounts of this one.
$GLOBALS['people'] = array();
$GLOBALS['supers'] = array();
$GLOBALS['menu']   = array();
unset( $GLOBALS['doing'] );
