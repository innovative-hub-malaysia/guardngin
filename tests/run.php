<?php
/**
 * Unit tests without WordPress: php tests/run.php
 *
 * @package GuardNgin
 */

error_reporting( E_ALL );
define( 'ABSPATH', sys_get_temp_dir() . '/guardngin-tests/' );
define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
define( 'WPINC', 'wp-includes' );
foreach ( array( 'MINUTE' => 60, 'HOUR' => 3600, 'DAY' => 86400, 'WEEK' => 604800 ) as $k => $v ) {
	define( $k . '_IN_SECONDS', $v );
}
define( 'KB_IN_BYTES', 1024 );
define( 'MB_IN_BYTES', 1048576 );
define( 'GUARDNGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'GUARDNGIN_BASENAME', 'guardngin/guardngin.php' );
define( 'GUARDNGIN_VERSION', 'test' );
set_error_handler(
	static function ( $no, $text, $file, $line ) {
		if ( ! ( error_reporting() & $no ) ) {
			return true; // Silenced on purpose with @.
		}
		echo "PHP: $text in " . basename( $file ) . ":$line\n";
		$GLOBALS['failed']++;
		return true;
	}
);

require __DIR__ . '/stubs.php';
foreach ( array( 'settings', 'formtest', 'maillog', 'schedule', 'pictures', 'updates', 'tools', 'lock', 'job', 'fixes', 'runner' ) as $f ) {
	if ( is_file( GUARDNGIN_DIR . "includes/class-guardngin-$f.php" ) ) {
		require GUARDNGIN_DIR . "includes/class-guardngin-$f.php";
	}
}
foreach ( array( 'backup', 'php', 'security', 'files', 'speed', 'pictures', 'housekeeping', 'email', 'forms', 'content', 'errors' ) as $f ) {
	require GUARDNGIN_DIR . "includes/checks/$f.php";
}

$passed = 0;
$failed = 0;
/**
 * Compare.
 *
 * @param string $name Test.
 * @param mixed  $want Expected.
 * @param mixed  $is   Result.
 */
function same( $name, $want, $is ) {
	if ( $want === $is ) {
		$GLOBALS['passed']++;
		return;
	}
	$GLOBALS['failed']++;
	echo "FAILED $name\n  want " . json_encode( $want ) . "\n  is   " . json_encode( $is ) . "\n";
}
foreach ( array( 'checks', 'plugin', 'review', 'pictures' ) as $f ) {
	require __DIR__ . "/test-$f.php";
}
echo "$passed passed, $failed failed\n";
exit( $failed ? 1 : 0 );
