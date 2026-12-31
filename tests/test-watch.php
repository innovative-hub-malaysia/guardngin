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
	same( 'firewall: WordPress is loaded from another folder', '', $is( str_replace( "'ABSPATH' => '" . ABSPATH, "'ABSPATH' => '/tmp/.cache/", aios_boot() ) ) );
	same( 'firewall: no folder for WordPress', '', $is( str_replace( "'ABSPATH' => '" . ABSPATH, "'ABSPATH' => '", aios_boot() ) ) );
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
	$GLOBALS['http']  = array( $url => array( 403, '' ) );
	$GLOBALS['asked'] = array();
	same( 'copy: safe', 'ok', GuardNgin_Check_Security::config_copy()[0]['status'] );
	same( 'copy: the copy itself is never opened', array( $url ), $GLOBALS['asked'] );
	$GLOBALS['content_http'] = true;
	$GLOBALS['asked']        = array();
	same( 'copy: the command line says http, the website is https', array( 'ok', array( $url ) ), array( GuardNgin_Check_Security::config_copy()[0]['status'], $GLOBALS['asked'] ) );
	unset( $GLOBALS['content_http'] );
	chmod( $f, 0644 );
	same( 'copy: rights', 1, preg_match( '~rights 644~', GuardNgin_Check_Security::config_copy()[0]['detail'] ) );
	wipe( WP_CONTENT_DIR . '/aiowps_backups' );
} );
