<?php
/**
 * Who may use whom? The code has floors, see parts.txt. A floor may use the ones below it, and never one above it.
 *
 * Rule 1: down is allowed, up is not.
 * Rule 2: only the round starts a repair: GuardNgin_Fixes::apply() keeps the lock, the Undo and the line in History. Everybody else gives a point, and the round does it.
 * (Rule 3 is in test-doors.php. Rule 4: what breaks the rules today stands in known-arrows.txt, and that list may only get shorter.)
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/code.php';

/** The floor of each file, from parts.txt: path => number, 0 = the lowest one. */
function arrows_floors() {
	$out   = array();
	$floor = -1;
	foreach ( GN_Code::lines( 'parts.txt' ) as $line ) {
		if ( '[' === $line[0] ) {
			++$floor;
		} else {
			$out[ $line ] = $floor;
		}
	}
	return $out;
}

/** The methods that do the work of a repair: what the do_ methods of GuardNgin_Fixes call. @return array "Class::method" => 1 */
function arrows_repairs( $code, $floors ) {
	$out = array();
	foreach ( $code->uses as $u ) {
		if ( 0 === strpos( $u[1], 'GuardNgin_Fixes::do_' ) && isset( $code->methods[ "$u[3]::$u[4]" ] ) && in_array( $floors[ $code->home[ $u[3] ] ], array( 2, 3, 4 ), true ) ) {
			$out[ "$u[3]::$u[4]" ] = 1;
		}
	}
	// These three only answer a question.
	unset( $out['GuardNgin_Pictures::others'], $out['GuardNgin_Standard::profile'], $out['GuardNgin_Backup_Known::last_complete'] );
	return $out;
}

/** Every arrow that breaks rule 1 or 2. @return array "rule N: file method > what" => line */
function arrows_wrong( $code, $floors ) {
	$out     = array();
	$repairs = arrows_repairs( $code, $floors );
	$round   = 5;
	foreach ( $code->uses as $u ) {
		list( $path, $method, $line, $class, $member ) = $u;
		$to = $code->home[ $class ];
		if ( $to === $path || ! isset( $floors[ $path ], $floors[ $to ] ) ) {
			continue;
		}
		$place = GN_Code::place( $path, $method );
		if ( $floors[ $path ] < $floors[ $to ] ) {
			$out += array( "rule 1: $place > $class" => "line $line" );
		}
		if ( isset( $repairs[ "$class::$member" ] ) && $round !== $floors[ $path ] || 'GuardNgin_Fixes' === $class && in_array( $member, array( 'apply', 'next' ), true ) && $floors[ $path ] < $round ) {
			$out += array( "rule 2: $place > $class::$member" => "line $line" );
		}
	}
	ksort( $out );
	return $out;
}

group( 'arrows: the code of today', static function () {
	ini_set( 'memory_limit', '512M' );
	$code   = new GN_Code( GUARDNGIN_DIR );
	$floors = arrows_floors();
	same( 'arrows: every file has a floor. Write a new file into tests/parts.txt, as low as it can be', array(), array_values( array_diff( array_keys( $code->files ), array_keys( $floors ) ) ) );
	same( 'arrows: these files are gone. Delete their lines in tests/parts.txt', array(), array_values( array_diff( array_keys( $floors ), array_keys( $code->files ) ) ) );
	GN_Code::compare( 'arrows', arrows_wrong( $code, $floors ), array(
		'rule 1' => 'This file uses a class from a floor above its own, see tests/parts.txt. Move the small thing that it needs down, or let the caller give it.',
		'rule 2' => 'Only the round starts a repair. Give a point with the name of the repair, or ask GuardNgin_Fixes::apply() from a screen.',
	) );
} );

group( 'arrows: every file that a website gets is read', static function () {
	$root = sys_get_temp_dir() . '/gn-arrows-' . getmypid() . '/';
	$all  = array( 'x.php', 'admin/views/x.php', 'includes/a/b/c/x.php', 'new/lib/x.php', 'lib/x.php', 'tests/x.php', 'bin/x.php', '.git/x.php', 'includes/x.txt' );
	foreach ( $all as $path ) {
		is_dir( dirname( $root . $path ) ) || mkdir( dirname( $root . $path ), 0700, true );
		file_put_contents( $root . $path, '<?php // Nothing.' );
	}
	same( 'in whatever folder, but not the library of somebody else and what stays at home', array( 'admin/views/x.php', 'includes/a/b/c/x.php', 'new/lib/x.php', 'x.php' ), array_keys( ( new GN_Code( $root ) )->files ) );
	foreach ( $all as $path ) {
		unlink( $root . $path );
	}
	foreach ( array( 'admin/views', 'admin', 'includes/a/b/c', 'includes/a/b', 'includes/a', 'includes', 'new/lib', 'new', 'lib', 'tests', 'bin', '.git', '' ) as $folder ) {
		rmdir( $root . $folder );
	}
} );

group( 'arrows: does this test see it?', static function () {
	$files = array(
		'low.php'  => "<?php\nclass GuardNgin_Low {\n\tpublic static function ask() {\n\t\treturn 1;\n\t}\n}\n",
		'mid.php'  => "<?php\nclass GuardNgin_Mid {\n\tpublic static function work() {\n\t\treturn GuardNgin_Low::ask();\n\t}\n}\n",
		'high.php' => "<?php\nclass GuardNgin_Fixes {\n\tpublic static function apply() {}\n\tprivate static function do_it() {\n\t\treturn GuardNgin_Mid::work();\n\t}\n}\n",
	);
	$floors = array( 'low.php' => 0, 'mid.php' => 3, 'high.php' => 5, 'top.php' => 7 );
	$is     = static function ( $change = array() ) use ( $files, $floors ) {
		return arrows_wrong( new GN_Code( '/nowhere/', $change + $files ), $floors );
	};
	same( 'down is allowed', array(), $is() );
	foreach ( array(
		'by its name'         => 'return GuardNgin_Mid::work();',
		'in a variable'       => "\$m = 'GuardNgin_Mid';\n\t\treturn \$m::work();",
		'as a callback'       => "return call_user_func( array( 'GuardNgin_Mid', 'work' ) );",
		'as a text'           => "return call_user_func( 'GuardNgin_Mid::work' );",
		'when it only asks'   => "return class_exists( 'GuardNgin_Mid', false );",
	) as $name => $body ) {
		same( "up is not, $name", true, isset( $is( array( 'low.php' => str_replace( 'return 1;', $body, $files['low.php'] ) ) )['rule 1: low.php ask > GuardNgin_Mid'] ) );
	}
	same( 'a remark is no use', array(), $is( array( 'low.php' => str_replace( 'return 1;', "return 1; // See GuardNgin_Mid::work().", $files['low.php'] ) ) ) );
	$wrong = str_replace( 'return 1;', 'return GuardNgin_Mid::other();', $files['low.php'] );
	same( 'lines above it change nothing but the number', array( array( 'rule 1: low.php ask > GuardNgin_Mid' => 'line 4' ), array( 'rule 1: low.php ask > GuardNgin_Mid' => 'line 24' ) ), array( $is( array( 'low.php' => $wrong ) ), $is( array( 'low.php' => str_replace( '<?php', '<?php' . str_repeat( "\n// More.", 20 ), $wrong ) ) ) ) );
	same( 'a screen does not do the work of a repair itself', array( 'rule 2: top.php click > GuardNgin_Mid::work' => 'line 4' ), $is( array( 'top.php' => "<?php\nclass GuardNgin_Top {\n\tpublic static function click() {\n\t\tGuardNgin_Mid::work();\n\t}\n}\n" ) ) );
	same( 'a screen may ask the round for it', array(), $is( array( 'top.php' => "<?php\nclass GuardNgin_Top {\n\tpublic static function click() {\n\t\tGuardNgin_Fixes::apply();\n\t}\n}\n" ) ) );
	same( 'a repair does not start the round', array( 'rule 1: mid.php work > GuardNgin_Fixes', 'rule 2: mid.php work > GuardNgin_Fixes::apply' ), array_keys( $is( array( 'mid.php' => str_replace( 'GuardNgin_Low::ask', 'GuardNgin_Fixes::apply', $files['mid.php'] ) ) ) ) );
	same( 'the list: one is new, one is not needed any more, one stands there twice', array( array( 'b' => 'line 2' ), array( 'c' ), array( 'a' ) ), GN_Code::differ( array( 'a', 'c', 'a' ), array( 'a' => 'line 1', 'b' => 'line 2' ) ) );
} );
