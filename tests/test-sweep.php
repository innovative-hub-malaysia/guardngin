<?php
/**
 * Every step of every module on a small website, once. test-sight.php starts it in four own processes and reads the answers.
 *
 * GN_SWEEP=light: everything answers. net: no server answers, also not this website itself. files: PHP may read no folder and no
 * file. inner: it may read the folders of WordPress, but nothing that is deeper in them. db: the database refuses every question.
 * planted: everything answers, and there is something to find in many places. Together with -d disable_functions=... this is a server
 * that has switched off a function of PHP. What the watch knows from before is then taken from the file GN_KNOWN, which the first one
 * of these websites writes: in it all functions work.
 *
 * @package GuardNgin
 */

defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
defined( 'ARRAY_N' ) || define( 'ARRAY_N', 'ARRAY_N' );
define( 'WP_CACHE', true );
define( 'WP_ROCKET_VERSION', '3.18' );
$GLOBALS['dark'] = (string) getenv( 'GN_SWEEP' );
foreach ( array( 'AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE' ) as $k ) {
	defined( $k . '_KEY' ) || define( $k . '_KEY', str_repeat( "$k key ", 8 ) );
	defined( $k . '_SALT' ) || define( $k . '_SALT', str_repeat( "$k salt ", 8 ) );
}
$GLOBALS['home'] = 'https://www.shop.test';
$GLOBALS['main_site'] = true;

/** A database that knows this website, or refuses. */
class Sweep_Db extends Fake_Db {
	public $prefix      = 'wp_';
	public $base_prefix = 'wp_';
	public $comments    = 'wp_comments';
	public $terms       = 'wp_terms';
	public $dbname      = 'shop';
	public $insert_id   = 0;
	/** Question => answer. The first one that fits. */
	public $says = array();
	public function tables() {
		return array( 'posts' => 'wp_posts', 'postmeta' => 'wp_postmeta', 'options' => 'wp_options', 'users' => 'wp_users', 'usermeta' => 'wp_usermeta', 'comments' => 'wp_comments' );
	}
	private function ask( $q, $none ) {
		$sql  = is_array( $q ) ? $q[0] : (string) $q;
		$args = is_array( $q ) && $q[1] ? ( is_array( $q[1][0] ) ? $q[1][0] : $q[1] ) : array();
		$sql  = $args ? vsprintf( str_replace( '%i', '%s', $sql ), $args ) : $sql;
		$this->last_error = '';
		if ( 'db' === $GLOBALS['dark'] ) {
			// As wpdb::print_error() does it, also when it shows nothing.
			$this->last_error         = 'MySQL server has gone away';
			$GLOBALS['EZSQL_ERROR'][] = array( 'query' => $sql, 'error_str' => $this->last_error );
			return $none;
		}
		foreach ( $this->says as $part => $answer ) {
			if ( preg_match( '~' . $part . '~is', $sql ) ) {
				return $answer instanceof Closure ? $answer( $sql ) : $answer;
			}
		}
		return $none;
	}
	public function get_results( $q = null, $how = '' ) {
		return $this->ask( $q, array() );
	}
	public function get_col( $q ) {
		return $this->ask( $q, array() );
	}
	public function get_var( $q ) {
		$r = $this->ask( $q, null );
		return is_array( $r ) ? null : $r;
	}
	public function get_row( $q ) {
		$r = $this->ask( $q, null );
		return is_array( $r ) ? reset( $r ) : $r;
	}
}

// What WordPress has and stubs.php has not. A function that asks the database gives what it gives when that refuses: nothing.
function sweep_ask( $what ) {
	return $GLOBALS['wpdb']->get_var( 'SELECT 1 FROM wp_posts /* ' . $what . ' */' );
}
function get_bloginfo( $what = '' ) {
	return 'version' === $what ? '7.2' : 'Shop';
}
function get_locale() {
	return 'en_US';
}
function content_url( $p = '' ) {
	return home_url( '/wp-content/' . ltrim( $p, '/' ) );
}
function get_plugins() {
	// As WordPress: a folder that it may not read has no plugins, and it says nothing. The first list counts for this request.
	static $kept = array();
	if ( isset( $kept[ $GLOBALS['dark'] ] ) && 'light' !== $GLOBALS['dark'] ) {
		return $kept[ $GLOBALS['dark'] ];
	}
	$out   = array();
	$files = array();
	$dir   = @opendir( WP_PLUGIN_DIR );
	while ( $dir && false !== ( $name = readdir( $dir ) ) ) {
		$in = '.' !== $name[0] && is_dir( WP_PLUGIN_DIR . '/' . $name ) ? @opendir( WP_PLUGIN_DIR . '/' . $name ) : false;
		while ( $in && false !== ( $file = readdir( $in ) ) ) {
			'.php' === substr( $file, -4 ) && $files[] = WP_PLUGIN_DIR . "/$name/$file";
		}
	}
	sort( $files );
	foreach ( $files as $f ) {
		$h = @is_readable( $f ) ? get_file_data( $f, array( 'Name' => 'Plugin Name', 'Version' => 'Version', 'PluginURI' => 'Plugin URI', 'AuthorURI' => 'Author URI', 'UpdateURI' => 'Update URI' ) ) : array();
		if ( ! empty( $h['Name'] ) ) {
			$out[ basename( dirname( $f ) ) . '/' . basename( $f ) ] = $h;
		}
	}
	$kept[ $GLOBALS['dark'] ] = $out;
	return $out;
}
function is_plugin_active_for_network() {
	return false;
}
class Sweep_Theme {
	private $slug;
	public function __construct( $slug ) {
		$this->slug = $slug;
	}
	public function get( $k ) {
		return 'Name' === $k ? ucfirst( $this->slug ) : '1.0';
	}
	public function parent() {
		return false;
	}
	public function exists() {
		return true;
	}
	public function get_stylesheet() {
		return $this->slug;
	}
	// lane 156.
	public function get_template() {
		return $this->slug;
	}
	/** join 160: for the part about the year. */
	public function get_files( ...$a ) {
		return array();
	}
	public function get_theme_root() {
		return get_theme_root();
	}
}
class WP_Theme {
	public static function get_core_default_theme() {
		return @is_file( get_theme_root() . '/twentytwentyfive/style.css' ) ? new Sweep_Theme( 'twentytwentyfive' ) : false;
	}
}
function wp_get_themes() {
	$out = array();
	foreach ( (array) @scandir( get_theme_root() ) as $slug ) {
		if ( $slug && '.' !== $slug[0] && @is_file( get_theme_root() . "/$slug/style.css" ) ) {
			$out[ $slug ] = new Sweep_Theme( $slug );
		}
	}
	return $out;
}
/** join 160. */
function post_type_exists( $type ) {
	return false;
}
function wp_get_theme( $slug = '' ) {
	return new Sweep_Theme( $slug ? $slug : 'divi' );
}
$GLOBALS['template'] = 'Divi'; // For get_template() of stubs.php.
function get_stylesheet() {
	return 'Divi';
}
function get_core_checksums( $version, $locale ) {
	$r    = wp_remote_get( 'https://api.wordpress.org/core/checksums/1.0/?version=' . $version . '&locale=' . $locale );
	$json = is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
	return empty( $json['checksums'] ) ? false : $json['checksums'];
}
function sweep_update( $what, $empty ) {
	// The time of the last question is kept in any case, the answer only when there is one.
	$name = '_site_transient_update_' . $what;
	$r    = wp_remote_post( 'https://api.wordpress.org/' . $what . '/update-check/1.1/', array( 'body' => array() ) );
	if ( ! is_wp_error( $r ) ) {
		$GLOBALS['site_options'][ $name ] = (object) ( array( 'last_checked' => time() ) + $empty );
	}
}
function wp_version_check() {
	sweep_update( 'core', array( 'updates' => array( (object) array( 'response' => 'latest', 'current' => '7.2', 'version' => '7.2' ) ), 'version_checked' => '7.2' ) );
}
function wp_update_plugins() {
	sweep_update( 'plugins', array( 'response' => array(), 'no_update' => array(), 'checked' => array_column( get_plugins(), 'Version', 'Name' ), 'translations' => array() ) );
}
function wp_update_themes() {
	sweep_update( 'themes', array( 'response' => array(), 'no_update' => array(), 'checked' => array( 'Divi' => '1.0' ), 'translations' => array() ) );
}
function get_users() {
	return $GLOBALS['wpdb']->get_results( 'SELECT u.ID, u.user_login FROM wp_users u' );
}
function count_users() {
	return array( 'total_users' => (int) sweep_ask( 'users' ), 'avail_roles' => array( 'administrator' => 1 ) );
}
function get_super_admins() {
	return array();
}
function get_user_meta() {
	return '';
}
function get_userdata() {
	return false;
}
function wp_check_password() {
	return false;
}
function get_posts() {
	return $GLOBALS['wpdb']->get_col( 'SELECT ID FROM wp_posts LIMIT 1' );
}
function get_post( $id ) {
	return sweep_ask( 'post' ) ? (object) array( 'ID' => $id, 'post_content' => 'Welcome', 'post_type' => 'page' ) : null;
}
function get_post_status() {
	return 'publish';
}
function get_post_type() {
	return 'page';
}
function get_the_title() {
	return 'Home';
}
function get_nav_menu_locations() {
	return array( 'primary' => 1 );
}
function wp_get_nav_menu_items() {
	return array();
}
function includes_url( $p = '' ) {
	return home_url( '/wp-includes/' . ltrim( $p, '/' ) );
}
function get_template_directory() {
	return get_theme_root() . '/Divi';
}
function get_stylesheet_directory() {
	return get_theme_root() . '/Divi';
}
function wp_roles() {
	return (object) array( 'roles' => array( 'administrator' => array( 'capabilities' => array( 'manage_options' => true ) ), 'editor' => array( 'capabilities' => array( 'edit_posts' => true ) ) ) );
}
function has_site_icon() {
	return true;
}
function wp_timezone_string() {
	return 'Asia/Kuala_Lumpur';
}
require_once __DIR__ . '/rocket.php'; // get_rocket_option().
function get_gmt_from_date( $t ) {
	return $t;
}
function get_current_network_id() {
	return 1;
}
function doing_filter() {
	return false;
}
function wp_mkdir_p( $dir ) {
	return is_dir( $dir ) || @mkdir( $dir, 0777, true );
}

/**
 * Write one file of the website.
 *
 * @param string $file Path from the folder of WordPress.
 * @param string $text Content.
 */
function sweep_put( $file, $text = '' ) {
	wp_mkdir_p( dirname( ABSPATH . $file ) );
	file_put_contents( ABSPATH . $file, $text );
}

/**
 * The website.
 */
function sweep_site() {
	$plugin = "<?php\n/**\n * Plugin Name: %s\n * Version: %s\n * Plugin URI: https://wordpress.org/plugins/x/\n */\n";
	foreach ( array( 'updraftplus/updraftplus.php', 'wp-rocket/wp-rocket.php', 'all-in-one-wp-security-and-firewall/wp-security.php', 'contact-form-7/wp-contact-form-7.php', 'redirection/redirection.php' ) as $f ) {
		sweep_put( "wp-content/plugins/$f", sprintf( $plugin, ucfirst( dirname( $f ) ), '1.0' ) );
		$GLOBALS['options']['active_plugins'][] = $f;
	}
	sweep_put( 'wp-content/plugins/index.php', "<?php\n// Silence is golden.\n" );
	foreach ( array( 'Divi', 'twentytwentyfive' ) as $f ) {
		sweep_put( "wp-content/themes/$f/style.css", "/*\nTheme Name: $f\nVersion: 1.0\n*/" );
		sweep_put( "wp-content/themes/$f/functions.php", "<?php\nadd_action( 'shop_job', 'x' );\n" );
	}
	sweep_put( 'wp-config.php', "<?php\ndefine( 'AUTH_KEY', 'x' );\n" );
	chmod( ABSPATH . 'wp-config.php', 0600 );
	foreach ( array( 'index.php', 'wp-load.php', 'wp-login.php', 'wp-admin/index.php', 'wp-includes/version.php' ) as $f ) {
		sweep_put( $f, "<?php // $f\n" );
	}
	sweep_put( 'wp-admin/includes/update.php', '<?php' );
	sweep_put( '.htaccess', "# BEGIN WordPress\n# END WordPress\n" );
	sweep_put( 'wp-content/advanced-cache.php', "<?php\n// WP Rocket\ndefine( 'WP_ROCKET_ADVANCED_CACHE', true );\n" );
	sweep_put( 'wp-content/cache/wp-rocket/www.shop.test/index-https.html', '<html></html>' );
	sweep_put( 'wp-content/et-cache/7/et-core.css', 'a{}' );
	sweep_put( 'wp-content/uploads/2026/12/a.jpg', "\xFF\xD8\xFF" . str_repeat( 'x', 897 ) );
	sweep_put( 'wp-content/uploads/2026/12/a.jpg.webp', 'RIFF0000WEBP' . str_repeat( 'x', 400 ) );
	sweep_put( 'wp-content/uploads/.htaccess', "<FilesMatch \"\\.php$\">\nRequire all denied\n</FilesMatch>\n" );
	sweep_put( 'error_log', '[' . gmdate( 'd-M-Y H:i:s', time() - 40 * DAY_IN_SECONDS ) . " UTC] PHP Notice:  x in /x.php on line 1\n" );
	foreach ( array( 'db', 'plugins', 'themes', 'uploads', 'others' ) as $part ) {
		// lane cache: a backup that can be opened. A zip with one file, and a database with its main tables and its last line.
		$tables = implode( '', array_map( static function ( $name ) {
			return "\nCREATE TABLE `wp_$name` (\n)\n\nINSERT INTO `wp_$name` VALUES (1);";
		}, array( 'options', 'posts', 'postmeta', 'users', 'usermeta', 'terms' ) ) );
		$head = pack( 'vvvvvVVVvv', 20, 0, 0, 0, 0, crc32( 'x' ), 1, 1, 1, 0 ) . 'a';
		$zip  = "PK\x03\x04{$head}xPK\x01\x02" . pack( 'v', 20 ) . substr( $head, 0, 26 ) . pack( 'vvvVV', 0, 0, 0, 0, 0 ) . 'a';
		$name = "backup_1-$part" . ( 'db' === $part ? '.gz' : '.zip' );
		sweep_put( "wp-content/updraft/$name", 'db' === $part ? gzencode( "$tables\n/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n" ) : $zip . "PK\x05\x06" . pack( 'vvvvVVv', 0, 0, 1, 1, 47, 32, 0 ) );
		$set[ $part ] = 'db' === $part ? $name : array( $name );
		// end of lane cache
	}
	if ( 'planted' === getenv( 'GN_SWEEP' ) ) {
		// The loader of a known firewall. Nobody has to look at it.
		$boot = ABSPATH . 'aios-bootstrap.php';
		sweep_put( 'wp-content/mu-plugins/aios-firewall-loader.php', "<?php\nif (file_exists('$boot')) {\n\tinclude_once('$boot');\n}\n" );
		// PHP finds this file by its name alone. Nothing is wrong with the line.
		sweep_put( '.user.ini', 'auto_prepend_file = "gn-here.php"' );
		sweep_put( 'gn-lib/gn-here.php', '<?php // here' );
		set_include_path( ABSPATH . 'gn-lib' );
	}
	$GLOBALS['uploads']     = WP_CONTENT_DIR . '/uploads';
	$GLOBALS['uploads_url'] = $GLOBALS['home'] . '/wp-content/uploads';
	$GLOBALS['cron']    = array();
	$yes                = static function ( $list ) {
		return array_fill_keys( array_map( static function ( $k ) {
			return 'aiowps_' . $k;
		}, array_keys( $list ) ), '1' );
	};
	$GLOBALS['options'] += array(
		'home'                   => $GLOBALS['home'],
		'siteurl'                => $GLOBALS['home'],
		'blogname'               => 'Shop',
		'admin_email'            => 'owner@shop.test',
		'timezone_string'        => 'Asia/Kuala_Lumpur',
		'permalink_structure'    => '/%postname%/',
		'blog_public'            => '1',
		'default_role'           => 'subscriber',
		'users_can_register'     => '0',
		'default_comment_status' => 'closed',
		'updraft_dir'            => 'updraft',
		'updraft_interval'       => 'weekly',
		'updraft_interval_database' => 'daily',
		'updraft_backup_history' => array( time() - DAY_IN_SECONDS => $set, time() - 8 * DAY_IN_SECONDS => $set ),
		'cron'                   => array( time() + 600 => array( 'shop_job' => array( 'x' => array( 'schedule' => 'daily', 'args' => array() ) ) ), 'version' => 2 ),
		'aio_wp_security_configs' => $yes( GuardNgin_Check_Security::aios_on() ),
		'et_divi'                => array(),
	);
	foreach ( array( 'wp_version_check', 'wp_update_plugins', 'wp_update_themes' ) as $ask ) {
		try {
			$ask();
		} catch ( Error $e ) {
			continue; // Without a function of PHP that WordPress needs for it, it never had an answer.
		}
	}
	$row = static function ( ...$all ) {
		return array_map( static function ( $one ) {
			return (object) $one;
		}, $all );
	};
	$GLOBALS['types']      = array( 'post' => true, 'page' => true, 'attachment' => true, 'wp_block' => false );
	$GLOBALS['wpdb']       = new Sweep_Db();
	$GLOBALS['wpdb']->says = array(
		'^SELECT 1 FROM wp_posts /\*'          => '1',
		'FROM wp_usermeta m JOIN wp_users'     => $row( array( 'ID' => 1, 'user_login' => 'owner', 'user_email' => 'owner@shop.test', 'user_pass' => 'x', 'display_name' => 'Kim', 'user_registered' => '2026-01-01 00:00:00' ) ),
		'FROM wp_users u'                      => $row( array( 'ID' => 1, 'user_login' => 'owner' ) ),
		"meta_key = '_wp_attached_file' AND meta_id" => $row( array( 'meta_id' => 1, 'meta_value' => '2026/12/a.jpg' ) ),
		'^SELECT p.ID AS id, p.post_author'    => static function ( $sql ) use ( $row ) {
			return strpos( $sql, 'p.ID > 0' ) ? $row( array( 'id' => 5, 'author' => 1, 'file' => '2026/12/a.jpg', 'saved' => '900|400|400|1' ) ) : array();
		},
		"post_type = 'attachment'"             => array( '5' ),
		'^SELECT DISTINCT user_id FROM wp_usermeta' => array( '1' ),
		'^SELECT ID FROM wp_posts WHERE ID IN' => array( '7' ),
		'^SELECT ID FROM wp_posts LIMIT 1'     => array( '7' ),
		'^SELECT ID FROM wp_posts WHERE post_status' => array( '7' ),
		'SHOW TABLE STATUS'                    => $row( array( 'Name' => 'wp_posts', 'Engine' => 'InnoDB', 'Data_length' => 1000, 'Index_length' => 100, 'Data_free' => 0, 'Rows' => 5 ) ),
		'SHOW TABLES LIKE wp_redirection_404'  => 'wp_redirection_404',
		'SHOW TABLES LIKE wp%'                 => array( 'wp_posts', 'wp_options', 'wp_postmeta', 'wp_users', 'wp_usermeta', 'wp_comments' ),
		'SELECT SUM\(LENGTH'                   => '200000',
		'SELECT COUNT'                         => '0',
		'SELECT SUPPORT'                       => 'DEFAULT',
		'SELECT ID, user_login FROM wp_users WHERE user_login IN' => $row( array( 'ID' => 1, 'user_login' => 'owner' ) ),
		'^SELECT option_name, option_value'    => static function () {
			$out = array();
			foreach ( array_intersect_key( $GLOBALS['options'], array_flip( array( 'siteurl', 'home', 'admin_email', 'users_can_register', 'active_plugins', 'aio_wp_security_configs', GuardNgin_Settings::OPTION ) ) ) as $name => $value ) {
				$out[] = (object) array( 'option_name' => $name, 'option_value' => is_array( $value ) ? serialize( $value ) : $value );
			}
			return $out;
		},
		'^SELECT ID, post_title, post_type, post_content' => static function ( $sql ) use ( $row ) {
			return strpos( $sql, 'ID > 0' ) ? $row( array( 'ID' => 7, 'post_title' => 'Home', 'post_type' => 'page', 'post_content' => '<img src="/wp-content/uploads/2026/12/a.jpg">' ) ) : array();
		},
		// One setting and one page.
		'^SELECT MAX\( id \)'                  => static function ( $sql ) {
			return preg_match( '~wp_(options|posts) WHERE \w+ > 0 ~', $sql ) ? '3' : null;
		},
		'^SELECT option_id AS id'              => $row( array( 'id' => 3, 'name' => 'blogname', 'size' => 4, 'text' => 'Shop' ) ),
		'^SELECT ID AS id'                     => $row( array( 'id' => 3, 'name' => 'page', 'size' => 7, 'text' => 'Welcome' ) ),
	);
	$GLOBALS['posts'][5]    = array( 'type' => 'image/jpeg', 'time' => time() );
	$GLOBALS['postmeta'][5] = array( '_wp_attached_file' => '2026/12/a.jpg' );
	new WPCF7_ContactForm( 9, array( 'text* your-name', 'email* your-email' ) );
}

/**
 * The servers.
 *
 * @param string $url  Address.
 * @param array  $args Request.
 * @return array|WP_Error
 */
function sweep_server( $url, $args = array() ) {
	if ( 'net' === $GLOBALS['dark'] ) {
		return new WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect' );
	}
	$say  = static function ( $code, $body = '', $headers = array() ) {
		return array( 'code' => $code, 'headers' => $headers, 'body' => $body );
	};
	$home = array( 'X-Frame-Options' => 'SAMEORIGIN', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'strict-origin', 'Content-Type' => 'text/html', 'Content-Encoding' => 'gzip' );
	$path = (string) parse_url( $url, PHP_URL_PATH );
	if ( false !== strpos( $url, 'core/checksums' ) ) {
		$sums = array();
		foreach ( array( 'index.php', 'wp-load.php', 'wp-login.php', 'wp-admin/index.php', 'wp-includes/version.php', 'wp-admin/includes/update.php', 'wp-admin/includes/plugin.php', 'wp-includes/pluggable.php' ) as $f ) {
			$sums[ $f ] = $GLOBALS['sums'][ $f ];
		}
		return $say( 200, json_encode( array( 'checksums' => $sums ) ) );
	}
	if ( preg_match( '~/plugin-checksums/([^/]+)/~', $url, $m ) ) {
		$file = key( preg_grep( '~^' . preg_quote( $m[1], '~' ) . '/~', array_combine( $GLOBALS['options']['active_plugins'], $GLOBALS['options']['active_plugins'] ) ) );
		return $say( 200, json_encode( array( 'files' => array( basename( $file ) => array( 'md5' => $GLOBALS['sums'][ "wp-content/plugins/$file" ] ) ) ) ) );
	}
	if ( preg_match( '~plugins/info/.*slug%5D=([\w-]+)~', $url, $m ) ) {
		return $say( 200, json_encode( array( 'slug' => $m[1], 'name' => ucfirst( $m[1] ), 'version' => '1.0', 'last_updated' => gmdate( 'Y-m-d' ) ) ) );
	}
	if ( preg_match( '~wpvulnerability\.net/(\w+)/([^/]+)/~', $url, $m ) ) {
		return $say( 200, json_encode( array( 'error' => 0, 'data' => array( $m[1] => $m[2], 'name' => $m[2], 'vulnerability' => null ), 'message' => null ) ) );
	}
	if ( 'planted' === $GLOBALS['dark'] && isset( $args['body']['action'] ) && 'guardngin_php' === $args['body']['action'] ) {
		return $say( 200, json_encode( GuardNgin_Check_Php::values() ) );
	}
	if ( ! GuardNgin_Tools::same_site( $url ) ) {
		return $say( 200 );
	}
	if ( 0 === strpos( $url, 'http://' ) ) {
		return $say( 301, '', array( 'Location' => 'https://' . substr( $url, 7 ) ) ); // Every address, to the same page.
	}
	if ( '/robots.txt' === $path ) {
		return $say( 200, "User-agent: *\nDisallow: /wp-admin/\n\nSitemap: {$GLOBALS['home']}/wp-sitemap.xml\n", array( 'Content-Type' => 'text/plain' ) );
	}
	if ( '/wp-sitemap.xml' === $path ) {
		return $say( 200, "<urlset><url><loc>{$GLOBALS['home']}/</loc></url></urlset>", array( 'Content-Type' => 'application/xml' ) );
	}
	if ( preg_match( '~\.php~', $path ) && preg_match( '~/(uploads|cache|et-cache|wp-includes)/~', $path ) ) {
		return $say( 403 );
	}
	if ( 0 === strpos( $path, '/wp-content/' ) ) {
		// With a rule for the copies, as a web server sends them.
		$accept = isset( $args['headers']['Accept'] ) ? $args['headers']['Accept'] : '';
		$file   = ABSPATH . ltrim( $path, '/' );
		$copy   = false !== strpos( $accept, 'webp' ) && is_file( $file . '.webp' );
		return is_file( $file ) ? $say( 200, file_text( $file . ( $copy ? '.webp' : '' ) ), array( 'Content-Type' => $copy ? 'image/webp' : 'image/jpeg' ) ) : $say( 404 );
	}
	return $say( 200, '<!DOCTYPE html><html lang="en"><head><title>Shop</title><meta name="viewport" content="width=device-width"></head><body><p>Welcome</p><a href="/">Shop</a><a href="https://wa.me/60123456789">WhatsApp</a><form class="wpcf7-form" action="/#wpcf7-f9-o1"><input name="_wpcf7" value="9"></form></body></html>', $home );
}

/**
 * Close the website for PHP. Files that WordPress has loaded before any check starts stay open.
 *
 * @param string $dir Folder.
 */
function sweep_close( $dir ) {
	foreach ( dir_names( $dir ) as $f ) {
		$open = in_array( substr( "$dir/$f", strlen( ABSPATH ) ), array( 'wp-admin/includes/plugin.php', 'wp-admin/includes/update.php' ), true );
		is_dir( "$dir/$f" ) ? sweep_close( "$dir/$f" ) : chmod( "$dir/$f", $open ? 0444 : 0 );
	}
	$name = trim( substr( "$dir/", strlen( ABSPATH ) ), '/' );
	if ( 'inner' === $GLOBALS['dark'] && in_array( $name, array( '', 'wp-content', 'wp-content/plugins', 'wp-content/themes', 'wp-content/uploads', 'wp-content/cache', 'wp-content/updraft' ), true ) ) {
		return;
	}
	chmod( $dir, in_array( $name, array( '', 'wp-admin', 'wp-admin/includes' ), true ) ? 0311 : 0 );
}

/**
 * Open it again, or nobody can delete it.
 *
 * @param string $dir Folder.
 */
function sweep_open( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return; // Deleted already.
	}
	chmod( $dir, 0755 );
	foreach ( dir_names( $dir ) as $f ) {
		is_dir( "$dir/$f" ) ? sweep_open( "$dir/$f" ) : chmod( "$dir/$f", 0644 );
	}
}

/**
 * Something to find in many places, each one with another function of PHP.
 */
function sweep_plant() {
	sweep_put( 'wp-content/uploads/2026/12/odd.php', '<?php echo 1;' );
	sweep_put( 'wp-content/mu-plugins/odd.php', '<?php echo 2;' );
	sweep_put( 'wp-content/db.php', '<?php echo 1; // whose' );
	sweep_put( 'wp-login.php', '<?php // changed' );
	sweep_put( 'wp-admin/odd.php', '<?php echo 3;' );
	sweep_put( 'odd.php', '<?php echo 4;' );
	sweep_put( 'wp-includes/error_log', '<?php echo 8;' );
	chmod( ABSPATH . 'odd.php', 0666 );
	sweep_put( 'wp-content/cache/odd.php', '<?php echo 7;' );
	sweep_put( 'wp-content/uploads/2026/12/a.jpg', str_repeat( 'x', 900 ) );
	sweep_put( 'wp-content/plugins/contact-form-7/odd.php', '<?php echo 5;' );
	sweep_put( 'wp-content/plugins/redirection/redirection.php', "<?php\n/**\n * Plugin Name: Redirection\n * Version: 1.0\n */\necho 6;" );
	sweep_put( 'wp-content/plugins/odd-folder/readme.txt', 'x' );
	sweep_put( 'dump.sql', 'x' );
	sweep_put( 'wp-content/debug.log', 'x' );
	sweep_put( 'error_log', '[' . gmdate( 'd-M-Y H:i:s', time() - 600 ) . ' UTC] PHP Fatal error:  Uncaught Error: x in ' . WP_PLUGIN_DIR . "/redirection/redirection.php:3\nStack trace:\n#0 {main}\n  thrown in " . WP_PLUGIN_DIR . "/redirection/redirection.php on line 3\n" );
	sweep_put( 'wp-content/temp-write-test-1', '' );
	touch( WP_CONTENT_DIR . '/temp-write-test-1', time() - 9 * DAY_IN_SECONDS );
	chmod( ABSPATH . 'wp-config.php', 0666 );
	$code = '<script>' . str_repeat( 'var a=1;', 20 ) . 'eval(atob("x"));document.write("<script src=//odd.test/x.js></script>")</script>';
	$row  = static function ( $id, $name, $text ) {
		return (object) array( 'id' => $id, 'name' => $name, 'size' => 900, 'text' => 'x "' . $text . '"' );
	};
	$GLOBALS['wpdb']->says['^SELECT option_id AS id'] = array( $row( 1, 'odd', base64_encode( $code ) ), $row( 2, 'odd_packed', base64_encode( gzdeflate( $code ) ) ), $row( 3, 'odd_hex', bin2hex( $code ) ) );
}

// Here $dark would be $GLOBALS['dark'] itself.
$which             = $GLOBALS['dark'];
$GLOBALS['dark']   = 'light';
$GLOBALS['server'] = 'sweep_server';
// Questions of WordPress about updates.
$GLOBALS['ajax'] = 'wp_remote_get';
GuardNgin_Sight::$dns = static function ( $name, $type ) {
	if ( 'net' === $GLOBALS['dark'] ) {
		return false;
	}
	$say = array(
		DNS_MX  => 'shop.test' === $name ? array( array( 'target' => 'aspmx.l.google.com' ) ) : array(),
		DNS_TXT => array( 'shop.test' => array( array( 'txt' => 'v=spf1 include:_spf.google.com ~all' ) ), '_dmarc.shop.test' => array( array( 'txt' => 'v=DMARC1; p=none' ) ), 'google._domainkey.shop.test' => array( array( 'txt' => 'v=DKIM1; p=abc' ) ) ),
	);
	return DNS_TXT === $type ? ( isset( $say[ $type ][ $name ] ) ? $say[ $type ][ $name ] : array() ) : ( isset( $say[ $type ] ) ? $say[ $type ] : array() );
};
sweep_site();
$GLOBALS['sums'] = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ABSPATH, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
	$GLOBALS['sums'][ substr( $f->getPathname(), strlen( ABSPATH ) ) ] = md5( file_text( $f->getPathname() ) );
}
$classes = array_map( array( 'GuardNgin_Runner', 'load' ), array_keys( GuardNgin_Runner::modules() ) );
$closed = in_array( $which, array( 'files', 'inner' ), true );
$closed && sweep_put( 'wp-content/uploads/2026/12/known.php', "<?php echo 1;\n" );
// The watch knows this website already. The lists of known holes have answered before, but not when nothing answers now.
$known = 'planted' === $which ? (string) getenv( 'GN_KNOWN' ) : '';
$have  = $known && is_file( $known );
foreach ( array_merge( $have ? array() : array( 'hacked.picture', 'hacked.uploads', 'hacked.changed' ), 'net' === $which ? array() : array( 'updates.ask_org', 'updates.ask_list' ) ) as $step ) {
	GuardNgin_Runner::step( strtok( $step, '.' ), strtok( '' ), new GuardNgin_Job() );
}
if ( $have ) {
	$GLOBALS['options'] = array_merge( $GLOBALS['options'], unserialize( file_text( $known ) ) );
} elseif ( $known ) {
	file_put_contents( $known, serialize( array_intersect_key( $GLOBALS['options'], array( GuardNgin_Watch::OPTION => 1, GuardNgin_Watch::NOTES => 1 ) ) ) );
}
$GLOBALS['dark'] = $which;
'planted' === $which && sweep_plant();
if ( $closed ) {
	sweep_close( rtrim( ABSPATH, '/' ) );
	register_shutdown_function( 'sweep_open', rtrim( ABSPATH, '/' ) );
	clearstatcache( true );
}
$all = array( 'closed' => $closed && ! is_readable( WP_CONTENT_DIR . '/uploads/2026' ) );
foreach ( array_keys( GuardNgin_Runner::modules() ) as $id ) {
	$items = array();
	foreach ( GuardNgin_Runner::steps( $id ) as $step ) {
		$job        = new GuardNgin_Job();
		$job->items = $items;
		$out        = null;
		try {
			for ( $n = 0; $n < 100 && null === $out; $n++ ) {
				$out = GuardNgin_Runner::step( $id, $step, $job );
			}
			$items = array_merge( $items, (array) $out );

			$all['steps'][ "$id.$step" ] = array_map( static function ( $i ) {
				return array( $i['id'], $i['status'], $i['title'], isset( $i['unknown'] ) ? $i['unknown'] : '' );
			}, (array) $out );
		} catch ( Throwable $e ) {
			$all['steps'][ "$id.$step" ] = array( array( 'stopped', 'stopped', $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')', '' ) );
		}
	}
}
$closed && sweep_open( rtrim( ABSPATH, '/' ) );
// Light again: what could not be read in between is not new now.
$GLOBALS['dark'] = 'light';
clearstatcache( true );
$items = array();
foreach ( array( 'picture', 'uploads', 'changed' ) as $step ) {
	$job        = new GuardNgin_Job();
	$job->items = $items;
	$items      = array_merge( $items, GuardNgin_Runner::step( 'hacked', $step, $job ) );
}
$all['after'] = array_column( $items, 'title' );
echo "\nSWEEP:" . json_encode( $all ) . "\n";
