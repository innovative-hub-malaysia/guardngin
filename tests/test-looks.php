<?php
/**
 * A check looks. It may keep its own notes, plan work, and make a test file that it takes away itself. It changes nothing of the website, and starts no repair.
 *
 * From every step of every check this follows all calls, as far as the code shows them, to the places that change something. What breaks the rule today stands in
 * known-looks.txt, and that list may only get shorter.
 * It does not use the read-only mode: there GuardNgin skips its writing, so it would hide exactly what this looks for.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/code.php';

/** The work of the round. A check that gets here has started it, and everything behind it is not its own. */
function looks_round() {
	return array_fill_keys( array( 'GuardNgin_Fixes::apply', 'GuardNgin_Fixes::undo', 'GuardNgin_Fixes::next', 'GuardNgin_Fixes::finish', 'GuardNgin_Fixes::finish_open', 'GuardNgin_Runner::work', 'GuardNgin_Runner::run', 'GuardNgin_Runner::slice', 'GuardNgin_Steps::run', 'GuardNgin_Steps::cancel' ), 1 );
}

/** The doors for files. Who calls one changes the file: the line has the name of the caller. With the name of the door every new caller would be hidden behind the first one. */
function looks_doors() {
	return array( 'GuardNgin_Htaccess::put' => 1 );
}

/**
 * What can these steps change?
 *
 * @param GN_Code $code  Code.
 * @param array   $steps Name of a step => "Class::method".
 * @return array "step > file method" => what it does there, and the way from the step.
 */
function looks_reach( $code, $steps ) {
	$calls = $code->calls();
	$ends  = looks_round();
	$does  = array();
	foreach ( $code->writes as $w ) {
		isset( GN_Code::OWN[ $w[1] ] ) || $does[ $w[1] ][ $w[3] ] = 1;
	}
	foreach ( $calls as $at => $all ) {
		if ( array_intersect_key( $all, looks_doors() ) ) {
			$calls[ $at ]                     = array_diff_key( $all, looks_doors() );
			$does[ $at ]['file through a door'] = 1;
		}
	}
	$out = array();
	foreach ( $steps as $name => $first ) {
		$from = array( $first => '' );
		for ( $todo = array( $first ); $todo; ) {
			$at = array_shift( $todo );
			if ( isset( $does[ $at ] ) || isset( $ends[ $at ] ) ) {
				for ( $way = $at, $x = $from[ $at ]; '' !== $x; $x = $from[ $x ] ) {
					$way = "$x > $way";
				}
				$out[ "$name > " . GN_Code::place( $code->methods[ $at ], $at ) ] = ( isset( $ends[ $at ] ) ? 'starts a repair' : implode( ', ', array_keys( $does[ $at ] ) ) ) . ': ' . str_replace( 'GuardNgin_', '', $way );
			}
			foreach ( isset( $ends[ $at ] ) || ! isset( $calls[ $at ] ) ? array() : $calls[ $at ] as $to => $one ) {
				if ( ! isset( $from[ $to ] ) ) {
					$from[ $to ] = $at;
					$todo[]      = $to;
				}
			}
		}
	}
	ksort( $out );
	return $out;
}

group( 'looks: the code of today', static function () {
	ini_set( 'memory_limit', '512M' );
	$code  = new GN_Code( GUARDNGIN_DIR );
	$steps = array();
	foreach ( array_keys( GuardNgin_Runner::modules() ) as $id ) {
		foreach ( GuardNgin_Runner::steps( $id ) as $step ) {
			$steps[ "$id.$step" ] = ( isset( GuardNgin_Runner::MORE[ $id ][ $step ] ) ? GuardNgin_Runner::MORE[ $id ][ $step ] : GuardNgin_Runner::load( $id ) ) . '::' . $step;
		}
	}
	same( 'looks: the steps of all checks are there', array( true, array() ), array( count( $steps ) > 100, array_diff( $steps, array_keys( $code->methods ) ) ) );
	same( 'looks: the work of the round has still these names', array(), array_values( array_diff( array_keys( looks_round() ), array_keys( $code->methods ) ) ) );
	GN_Code::compare( 'looks', looks_reach( $code, $steps ), array(
		'' => 'A check only looks, and this one can change the website now: in brackets stands how it gets there. Let it give a point with the name of the repair. The round does it then, with Undo and a line in History.',
	) );
} );

group( 'looks: does this test see it?', static function () {
	$is = static function ( $body, $more = '' ) {
		return looks_reach( new GN_Code( '/nowhere/', array(
			'check.php' => "<?php\nclass GuardNgin_Check_X {\n\tpublic static function step() {\n\t\t$body\n\t}\n}\n",
			'b.php'     => "<?php\nclass GuardNgin_B {\n\tconst NOTE = 'guardngin_b';\n\tpublic static function one() {\n\t\treturn self::two();\n\t}\n\tprivate static function two() {\n\t\tunlink( 'x' );\n\t}\n\tpublic static function three() {\n\t\tupdate_option( self::NOTE, 1 );\n\t\t$more\n\t}\n}\n",
			'fixes.php' => "<?php\nclass GuardNgin_Fixes {\n\tpublic static function apply() {\n\t\tGuardNgin_B::one();\n\t}\n}\n",
		) ), array( 'x.step' => 'GuardNgin_Check_X::step' ) );
	};
	same( 'nothing', array(), $is( 'return 1;' ) );
	same( 'its own note', array(), $is( 'GuardNgin_B::three();' ) );
	same( 'directly', array( 'x.step > check.php step' => 'rights: Check_X::step' ), $is( "chmod( 'x', 0644 );" ) );
	same( 'two calls behind it', array( 'x.step > b.php two' => 'delete file: Check_X::step > B::one > B::two' ), $is( 'return GuardNgin_B::one();' ) );
	same( 'through a door: the name of the caller, not of the door', array( 'x.step > c.php back' => 'file through a door: Check_X::step > C::back' ), looks_reach( new GN_Code( '/nowhere/', array(
		'check.php' => "<?php\nclass GuardNgin_Check_X {\n\tpublic static function step() {\n\t\tGuardNgin_C::back();\n\t}\n}\n",
		'c.php'     => "<?php\nclass GuardNgin_C {\n\tpublic static function back() {\n\t\treturn GuardNgin_Htaccess::put( 'x', 'a', 'b' );\n\t}\n}\n",
		'door.php'  => "<?php\nclass GuardNgin_Htaccess {\n\tpublic static function put( \$file, \$text, \$expect ) {\n\t\tunlink( \$file );\n\t}\n}\n",
	) ), array( 'x.step' => 'GuardNgin_Check_X::step' ) ) );
	same( 'the same as a callback', array( 'x.step > b.php two' ), array_keys( $is( "return array_map( array( 'GuardNgin_B', 'one' ), array() );" ) ) );
	same( 'a repair: that one line, and not everything that it does', array( 'x.step > fixes.php apply' => 'starts a repair: Check_X::step > Fixes::apply' ), $is( "GuardNgin_Fixes::apply( 'x' );" ) );
	same( 'two that call each other have an end', array(), $is( 'GuardNgin_B::three();', 'self::three();' ) );
} );
