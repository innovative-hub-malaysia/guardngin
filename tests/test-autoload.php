<?php
/**
 * The autoloader in guardngin.php: whoever names a class of GuardNgin gets its file, and nobody else pays for it.
 *
 * It runs alone in a fresh PHP, with folders that exist only in memory. So each question for a file is seen and counted.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/code.php';

/**
 * Ask the autoloader for classes, in a PHP of its own.
 *
 * @param array    $files Path in the plugin => code.
 * @param string[] $names Classes.
 * @return array Name => array( is it there, files that were asked for, files that were opened ). And "said" = what PHP printed.
 */
function autoload_ask( $files, $names ) {
	preg_match( '~^spl_autoload_register\( static function.*?^\} \);~ms', file_get_contents( GUARDNGIN_DIR . 'guardngin.php' ), $m );
	$run = '<?php error_reporting( E_ALL ); ini_set( "display_errors", "1" ); define( "GUARDNGIN_DIR", "gnmem://x/" );
class GN_Mem {
	public static $files, $asked = array(), $opened = array();
	public $context;
	private $text, $at = 0;
	public function url_stat( $p, $f ) { self::$asked[] = substr( $p, 10 ); return isset( self::$files[ substr( $p, 10 ) ] ) ? array( "mode" => 0100644, "size" => strlen( self::$files[ substr( $p, 10 ) ] ) ) : false; }
	public function stream_open( $p ) { self::$opened[] = substr( $p, 10 ); $this->text = self::$files[ substr( $p, 10 ) ]; return true; }
	public function stream_read( $n ) { $s = substr( $this->text, $this->at, $n ); $this->at += strlen( $s ); return $s; }
	public function stream_eof() { return $this->at >= strlen( $this->text ); }
	public function stream_stat() { return array( "size" => strlen( $this->text ) ); }
	public function stream_set_option( $a, $b, $c ) { return false; }
}
stream_wrapper_register( "gnmem", "GN_Mem" );
GN_Mem::$files = json_decode( ' . var_export( json_encode( $files ), true ) . ', true );
' . ( isset( $m[0] ) ? $m[0] : '' ) . '
$out = array();
ob_start();
foreach ( json_decode( ' . var_export( json_encode( $names ), true ) . ', true ) as $name ) {
	GN_Mem::$asked = GN_Mem::$opened = array();
	try {
		$there = class_exists( $name );
	} catch ( Throwable $e ) {
		$there = get_class( $e ) . ": " . $e->getMessage();
	}
	$out[ $name ] = array( $there, GN_Mem::$asked, GN_Mem::$opened );
}
try {
	GuardNgin_Nobody::x();
} catch ( Error $e ) {
	$out["error"] = $e->getMessage();
}
$out["said"] = ob_get_clean();
echo json_encode( $out );';
	$file = tempnam( sys_get_temp_dir(), 'gn-autoload' );
	file_put_contents( $file, $run );
	$text = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $file ) . ' 2>&1' );
	unlink( $file );
	$is = json_decode( $text, true );
	return is_array( $is ) ? $is : array( 'said' => $text );
}

group( 'autoload: every class of today', static function () {
	ini_set( 'memory_limit', '512M' );
	$home  = ( new GN_Code( GUARDNGIN_DIR ) )->home;
	$files = array();
	foreach ( $home as $class => $path ) {
		$files[ $path ] = ( isset( $files[ $path ] ) ? $files[ $path ] : '<?php ' ) . "class $class {} ";
	}
	// This one runs without WordPress too, as a copy in wp-content. Only GuardNgin_Window loads it, with its own line.
	$guard = $home['GuardNgin_Guard'];
	unset( $home['GuardNgin_Guard'] );
	$is = autoload_ask( $files, array_merge( array_keys( $home ), array( 'GuardNgin_Guard' ) ) );
	same( 'autoload: it says nothing', '', $is['said'] );
	same( 'autoload: each class is found. A class in the file of another one comes into the short list $other', array(), array_keys( array_filter( $home, static function ( $c ) use ( $is ) {
		return empty( $is[ $c ][0] );
	}, ARRAY_FILTER_USE_KEY ) ) );
	$wrong = array();
	$had   = array();
	foreach ( $home as $class => $path ) {
		// A file with two classes is opened once, with the first of them.
		in_array( $path, $had, true ) || array( $path ) === $is[ $class ][2] || $wrong[ $class ] = $is[ $class ][2];
		$had[] = $path;
	}
	same( 'autoload: each in its own file, and no other file is opened for it', array(), $wrong );
	same( 'autoload: not the one that runs without WordPress', array( false, array() ), array( $is['GuardNgin_Guard'][0], $is['GuardNgin_Guard'][2] ) );
	same( 'autoload: that one is where it was', 'includes/guard.php', $guard );
} );

group( 'autoload: later, missing and strange', static function () {
	$later = array( 'includes/core', 'includes/checks', 'includes/connections', 'includes/repairs/cleaning', 'includes/repairs/server', 'includes/repairs/standards', 'includes/repairs/updates', 'includes/repairs/redirects', 'includes/repairs/pages', 'includes/repairs/cache', 'includes/repairs/vault', 'includes/repairs/backup', 'admin', 'includes' );
	$files = array();
	$want  = array();
	foreach ( $later as $n => $folder ) {
		$files[ "$folder/class-guardngin-moved-$n.php" ] = "<?php class GuardNgin_Moved_$n {}";
		$want[ "GuardNgin_Moved_$n" ]                    = true;
	}
	$files += array(
		'includes/class-guardngin-vault.php' => '<?php class GuardNgin_Vault {}',
		'includes/checks/vault.php'          => '<?php class GuardNgin_Check_Vault {}',
		'includes/class-guardngin-half.php'  => '<?php class GuardNgin_Half { public static function x() { return array( 1, ',
		'includes/class-guardngin-word.php'  => '<?php class GuardNgin_Word { const X = \'a text that has no e',
		'includes/class-guardngin-start.php' => '<?php // The copy ended before the class.',
		'includes/class-guardngin-empty.php' => '',
		'includes/class-guardngin-child.php' => '<?php class GuardNgin_Child extends GuardNgin_Half {}',
		'includes/class-guardngin-fault.php' => '<?php class GuardNgin_Fault extends Nobody_Has_This {}',
	);
	$others = array( 'GuardNgin_', 'GuardNgin_../core/Moved_0', 'GuardNgin_Moved/0', "GuardNgin_Gone\n", 'GuardNgin_Moved-0', 'WooCommerce', 'guardngin_moved_99', 'GuardNgin', 'My_GuardNgin_Moved_1', 'GN\GuardNgin_Moved_1', 'Later', 'AIOWPSecurity_Utility' );
	$is     = autoload_ask( $files, array_merge( array_keys( $want ), array( 'GuardNgin_Vault', 'GuardNgin_Check_Vault', 'GuardNgin_Half', 'GuardNgin_Word', 'GuardNgin_Start', 'GuardNgin_Empty', 'GuardNgin_Child', 'GuardNgin_Fault', 'GuardNgin_Gone', 'GuardNgin_Check_Gone', 'GuardNgin_Later' ), $others ) );
	same( 'autoload: the folders that come later, and the flat one', $want, array_map( static function ( $a ) {
		return $a[0];
	}, array_intersect_key( $is, $want ) ) );
	same( 'autoload: a check and another class with the same end of their names', array( array( 'includes/class-guardngin-vault.php' ), array( 'includes/checks/vault.php' ) ), array( $is['GuardNgin_Vault'][2], $is['GuardNgin_Check_Vault'][2] ) );
	foreach ( array( 'GuardNgin_Half', 'GuardNgin_Word', 'GuardNgin_Start', 'GuardNgin_Empty', 'GuardNgin_Gone', 'GuardNgin_Check_Gone', 'GuardNgin_Later' ) as $name ) {
		same( "autoload: a half copied plugin, $name", false, $is[ $name ][0] );
	}
	same( 'autoload: and not a word about it', '', $is['said'] );
	foreach ( array( 'GuardNgin_Child' => 'GuardNgin_Half', 'GuardNgin_Fault' => 'Nobody_Has_This' ) as $name => $needs ) {
		same( "autoload: $name is a whole file, and its error is not hidden", "Error: Class \"$needs\" not found", str_replace( "'", '"', $is[ $name ][0] ) );
	}
	same( 'autoload: whoever uses a missing one gets the same error as without it', 'Class "GuardNgin_Nobody" not found', str_replace( "'", '"', $is['error'] ) );
	same( 'autoload: it did look for a missing one', true, count( $is['GuardNgin_Gone'][1] ) > 10 );
	foreach ( $others as $name ) {
		same( "autoload: $name is no name of ours, so no file is asked for", array( false, array(), array() ), $is[ $name ] );
	}
} );
