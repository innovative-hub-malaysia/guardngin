<?php
/**
 * A PHP that begins with guardngin.php alone, as a website does. run.php loads every class, so it cannot see a class that nobody has loaded.
 *
 * php tests/loads.php <entry> <list>: entry = list, fix:<id> (a person presses it), undo:<id>, next:<id> (a round does it), busy:<id> (the
 * same while an update is open), work:<id> (a round from its begin), module:<id>, hook:<name>, ajax:<name>, off: (GuardNgin is switched off).
 * list = a file that this script writes with "list": the functions of WordPress that the stubs do not have.
 * It prints one line of JSON: missing = classes that were asked for and not loaded, each with the place. It loads them then and goes on.
 * Its autoloader comes before the one of guardngin.php, so it sees what that one would load in silence.
 *
 * @package GuardNgin
 */

error_reporting( 0 );
ini_set( 'display_errors', '0' );
ini_set( 'log_errors', '0' );
list( , $entry, $known ) = $argv;
list( $what, $id ) = explode( ':', $entry, 2 ) + array( '', '' );
$root = dirname( __DIR__ ) . '/';
define( 'ABSPATH', str_replace( '\\', '/', realpath( sys_get_temp_dir() ) ) . '/guardngin-loads-' . getmypid() . '/' );
define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
define( 'WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins' );
define( 'WPINC', 'wp-includes' );
foreach ( array( 'MINUTE' => 60, 'HOUR' => 3600, 'DAY' => 86400, 'WEEK' => 604800, 'MONTH' => 2592000, 'YEAR' => 31536000 ) as $k => $v ) {
	define( $k . '_IN_SECONDS', $v );
}
define( 'KB_IN_BYTES', 1024 );
define( 'MB_IN_BYTES', 1048576 );
define( 'GB_IN_BYTES', 1073741824 );
foreach ( array( 'WP_DEBUG' => false, 'ARRAY_A' => 'ARRAY_A', 'ARRAY_N' => 'ARRAY_N', 'OBJECT' => 'OBJECT' ) as $k => $v ) {
	define( $k, $v );
}
foreach ( array( WP_PLUGIN_DIR . '/guardngin', WPMU_PLUGIN_DIR, WP_CONTENT_DIR . '/uploads', WP_CONTENT_DIR . '/updraft', ABSPATH . 'wp-admin/includes', ABSPATH . 'wp-includes' ) as $dir ) {
	mkdir( $dir, 0777, true );
}
foreach ( array( 'admin', 'plugin', 'file', 'misc', 'update', 'upgrade', 'theme', 'user', 'class-wp-upgrader', 'plugin-install', 'image', 'media' ) as $f ) {
	file_put_contents( ABSPATH . "wp-admin/includes/$f.php", '<?php' );
}
file_put_contents( WPMU_PLUGIN_DIR . '/other.php', "<?php\n/* Plugin Name: Other */\n" );
file_put_contents( WP_CONTENT_DIR . '/object-cache.php', "<?php\n// Other.\n" );
file_put_contents( ABSPATH . '.htaccess', "# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n" );
file_put_contents( ABSPATH . 'wp-config.php', "<?php\ndefine( 'DB_NAME', 'x' );\n" );
$GLOBALS['gn_plugins'] = array();
foreach ( array( 'wordfence', 'w3-total-cache', 'wp-file-manager', 'updraftplus', 'contact-form-7', 'redirection', 'wp-rocket', 'all-in-one-wp-security-and-firewall' ) as $f ) {
	$main = 'w3-total-cache' === $f ? 'w3-total-cache/w3-total-cache.php' : ( 'wp-file-manager' === $f ? 'wp-file-manager/file_folder_manager.php' : ( 'contact-form-7' === $f ? "$f/wp-contact-form-7.php" : ( 'all-in-one-wp-security-and-firewall' === $f ? "$f/wp-security.php" : "$f/$f.php" ) ) );
	mkdir( WP_PLUGIN_DIR . '/' . $f );
	file_put_contents( WP_PLUGIN_DIR . '/' . $main, "<?php\n/* Plugin Name: $f\n * Version: 1.0 */\n" );
	$GLOBALS['gn_plugins'][ $main ] = array( 'Name' => $f, 'Version' => '1.0', 'PluginURI' => '', 'UpdateURI' => '', 'Author' => '', 'AuthorURI' => '', 'Description' => '', 'TextDomain' => $f, 'RequiresWP' => '', 'RequiresPHP' => '', 'Title' => $f, 'Network' => false );
}
register_shutdown_function( static function () {
	$sweep = static function ( $dir ) use ( &$sweep ) {
		foreach ( array_diff( (array) scandir( $dir ), array( '.', '..' ) ) as $f ) {
			is_dir( "$dir/$f" ) && ! is_link( "$dir/$f" ) ? $sweep( "$dir/$f" ) : unlink( "$dir/$f" );
		}
		rmdir( $dir );
	};
	$sweep( rtrim( ABSPATH, '/' ) );
} );

// The stubs, without the one that stands for the function of guardngin.php.
$text = preg_replace( '~^function guardngin_load_checks\(\)[^\n]*\n~m', '', file_get_contents( __DIR__ . '/stubs.php' ), 1, $n );
$n || exit( 'The stubs have another guardngin_load_checks() now.' );
file_put_contents( ABSPATH . 'stubs.php', str_replace( '__DIR__', var_export( __DIR__, true ), $text ) );
require ABSPATH . 'stubs.php';

foreach ( array( 'plugin_dir_path' => "return dirname( \$a ) . '/';", 'plugin_dir_url' => "return 'http://www.example.com/wp-content/plugins/guardngin/';", 'plugin_basename' => "return 'guardngin/guardngin.php';", 'register_activation_hook' => '', 'register_deactivation_hook' => '' ) as $f => $do ) {
	function_exists( $f ) || eval( "function $f( \$a, \$b = null ) { $do }" );
}
if ( 'list' === $what ) {
	$names = array();
	foreach ( array_merge( array( $root . 'guardngin.php' ), glob( $root . 'includes/*.php' ), glob( $root . 'includes/checks/*.php' ), glob( $root . 'admin/*.php' ) ) as $file ) {
		$t = token_get_all( file_get_contents( $file ) );
		foreach ( $t as $i => $x ) {
			if ( is_array( $x ) && T_STRING === $x[0] && '(' === ( $t[ $i + 1 ] ?? '' ) ) {
				$before = $t[ $i - 1 ][0] ?? '';
				$before = T_WHITESPACE === $before ? ( $t[ $i - 2 ][0] ?? '' ) : $before;
				in_array( $before, array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW ), true ) || $names[ $x[1] ] = 1;
			}
		}
	}
	$names = array_values( array_filter( array_keys( $names ), static function ( $f ) {
		return ! function_exists( $f ) && 0 !== strpos( $f, 'guardngin_' );
	} ) );
	file_put_contents( $known, json_encode( $names ) );
} else {
	foreach ( (array) json_decode( (string) file_get_contents( $known ), true ) as $f ) {
		// Only the ones that a website always has. The code asks for a function of another plugin with function_exists() first.
		function_exists( $f ) || eval( "function $f( ...\$a ) { return isset( \$a[0] ) && 0 === strpos( '$f', 'sanitize' ) ? \$a[0] : ( 'get_plugins' === '$f' ? \$GLOBALS['gn_plugins'] : null ); }" );
	}
}

$missing = array();
spl_autoload_register( static function ( $class ) use ( &$missing, $root ) {
	if ( 0 !== strpos( $class, 'GuardNgin_' ) ) {
		return;
	}
	$by = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 4 );
	foreach ( $by as $one ) {
		if ( in_array( $one['function'], array( 'class_exists', 'method_exists', 'is_callable', 'is_subclass_of', 'is_a', 'function_exists', 'defined' ), true ) ) {
			// It only asks whether it is there. Without "false" that question can load it, and then the answer is always yes.
			$at = isset( $one['file'] ) ? basename( $one['file'] ) . ':' . $one['line'] : '?';
			$missing[ "$class in $at, only asked, but without class_exists( ..., false ) before it" ] = 1;
			return;
		}
	}
	$from = array( 'file' => '?', 'line' => 0 );
	foreach ( $by as $one ) {
		if ( isset( $one['file'] ) && __FILE__ !== $one['file'] ) {
			$from = $one;
			break;
		}
	}
	$missing[ $class . ' in ' . basename( $from['file'] ) . ':' . $from['line'] ] = 1;
	foreach ( array_merge( glob( $root . 'includes/*.php' ), glob( $root . 'includes/checks/*.php' ), glob( $root . 'admin/*.php' ) ) as $file ) {
		if ( preg_match( '~^(?:abstract |final )?class ' . $class . '\b~m', file_get_contents( $file ) ) ) {
			require_once $file;
			return;
		}
	}
} );

$out  = array();
$stop = '';
$say  = static function () use ( &$out, &$stop, &$missing ) {
	$e = error_get_last();
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	echo json_encode( array( 'missing' => array_keys( $missing ), 'stop' => '' === $stop && $e && in_array( $e['type'], array( E_ERROR, E_COMPILE_ERROR ), true ) ? $e['message'] : $stop ) + $out ), "\n";
};
register_shutdown_function( $say );
ob_start();
$GLOBALS['stub_admin'] = in_array( $what, array( 'ajax', 'fix', 'undo', 'list' ), true );
$_SERVER['REQUEST_METHOD'] = 'POST';
$GLOBALS['stub_user'] = $GLOBALS['stub_admin'] ? array( 'id' => 1, 'caps' => array( 'manage_options', 'activate_plugins', 'update_plugins', 'delete_plugins', 'install_plugins' ) ) : array( 'id' => 0, 'caps' => array() );
$GLOBALS['options']['active_plugins'] = array_keys( $GLOBALS['gn_plugins'] );
set_time_limit( 60 );
try {
	require $root . 'guardngin.php';
	$gn_classes = static function () {
		return array_values( preg_grep( '~^GuardNgin_~', get_declared_classes() ) );
	};
	$item = static function ( $fix ) {
		return array( 'id' => 'x-' . $fix, 'status' => 'fix', 'title' => 'x', 'detail' => '', 'fix' => $fix, 'step' => '' );
	};
	switch ( $what ) {
		case 'list':
			$hooks = array_keys( $GLOBALS['hooks'] );
			$plain = array_values( array_diff( $gn_classes(), array( 'GuardNgin_Admin', 'GuardNgin_Redirect_Page' ) ) ); // Those two only in wp-admin.
			guardngin_load_checks();
			$checks = $gn_classes();
			GuardNgin_Redirects::load();
			$checks = array_values( array_unique( array_merge( $checks, $gn_classes() ) ) );
			GuardNgin_Way_Home::load();
			$out = array(
				'plain'   => $plain,
				'checks'  => $checks,
				'updates' => $gn_classes(),
				'fixes'   => array_keys( GuardNgin_Fixes::all() ),
				'auto'    => array_keys( array_filter( GuardNgin_Fixes::all(), static function ( $f ) { return ! empty( $f['auto'] ); } ) ),
				'modules' => array_keys( GuardNgin_Runner::modules() ),
				'hooks'   => array_values( preg_grep( '~^(?:guardngin_|updraft)~', $hooks ) ),
				'ajax'    => array_values( preg_grep( '~^(?:wp_ajax_|admin_post_)~', $hooks ) ),
			);
			$missing = array();
			break;
		case 'fix':
			$_POST = array( 'fix' => $id, 'nonce' => wp_create_nonce( GuardNgin_Admin::NONCE ) );
			do_action( 'wp_ajax_guardngin_fix' );
			break;
		case 'busy':
			update_option( 'guardngin_update_job', array( 'kind' => 'plugin', 'name' => 'redirection/redirection.php', 'time' => time(), 'step' => 'look' ) );
			// And as a round.
		case 'next':
			guardngin_load_checks();
			update_option( GuardNgin_Runner::RESULTS, array( 'security' => array( 'time' => time(), 'items' => array( $item( $id ) ) ) ) );
			GuardNgin_Runner::$timed = true;
			GuardNgin_Job::clock();
			GuardNgin_Fixes::next();
			break;
		case 'undo':
			$time = time() - 60;
			update_option( 'guardngin_fix_log', array( array( 'key' => 'k1', 'time' => $time, 'fix' => $id, 'title' => 'x', 'ok' => true, 'message' => 'x', 'by' => 'automatic', 'old' => array(), 'new' => array(), 'undone' => 0, 'module' => 'security' ) ) );
			$_POST = array( 'key' => 'k1', 'nonce' => wp_create_nonce( GuardNgin_Admin::NONCE ) );
			do_action( 'wp_ajax_guardngin_undo' );
			break;
		case 'module':
			guardngin_load_checks();
			GuardNgin_Job::clock();
			for ( $n = 0; $n < 30 && ! GuardNgin_Runner::slice( $id ); $n++ );
			break;
		case 'work':
			guardngin_load_checks();
			update_option( GuardNgin_Runner::RESULTS, array( 'security' => array( 'time' => time(), 'items' => array( $item( $id ) ) ) ) );
			update_option( GuardNgin_Runner::ROUND, array( 'started' => time(), 'todo' => array(), 'on' => time() ) );
			GuardNgin_Runner::$timed = true;
			GuardNgin_Job::clock();
			GuardNgin_Runner::work();
			break;
		case 'off':
			GuardNgin_Schedule::deactivate();
			break;
		case 'hook':
		case 'ajax':
			$_POST = array( 'nonce' => class_exists( 'GuardNgin_Admin', false ) ? wp_create_nonce( GuardNgin_Admin::NONCE ) : 'x', 'module' => 'security', 'start' => '1', 'item' => 'x' );
			do_action( $id );
			break;
	}
} catch ( Throwable $e ) {
	$stop = get_class( $e ) . ': ' . $e->getMessage() . ' in ' . basename( $e->getFile() ) . ':' . $e->getLine();
}
