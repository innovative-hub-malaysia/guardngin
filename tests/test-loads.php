<?php
/**
 * Is every class loaded where it is used? run.php loads all of them, and a website only some: a round that asked for the class of the updates
 * died there, and every test was green.
 *
 * Two looks. The first reads the code: a method that uses a class of a later load must load it, or ask whether it is there. When another
 * method has loaded it for sure, the pair stands in loads-known.txt. The second starts a fresh PHP for each thing that a website does.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/code.php';

/** A list that this run has made once: what there is, and the functions that the stubs do not have. */
function loads_list() {
	static $out = null;
	if ( null === $out ) {
		$file = sys_get_temp_dir() . '/loads-functions-' . getmypid() . '.json';
		$out  = loads_run( 'list', $file ) + array( 'file' => $file );
	}
	return $out;
}

/** One fresh PHP. */
function loads_run( $entry, $file ) {
	set_time_limit( 0 ); // A part before can have set one, and this part is the longest.
	$text = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/loads.php' ) . ' ' . escapeshellarg( $entry ) . ' ' . escapeshellarg( $file ) . ' 2>/dev/null' );
	$is   = json_decode( $text, true );
	return is_array( $is ) ? $is : array( 'missing' => array( "$entry gave no answer: " . substr( $text, 0, 300 ) ), 'stop' => '' );
}

/** Classes that were asked for and not loaded, in these entries. */
function loads_missing( $what, $ids ) {
	$out = array();
	foreach ( $ids as $id ) {
		foreach ( loads_run( "$what:$id", loads_list()['file'] )['missing'] as $one ) {
			$out[ $one ][] = $id;
		}
	}
	return $out;
}

/**
 * Uses of a class that nobody near them has loaded.
 *
 * @param string[] $files Files.
 * @param array    $list  plain, checks, updates: the classes that are there after each load.
 * @return string[] "Class::method Other".
 */
function loads_scan( $files, $list ) {
	$level = array_fill_keys( $list['plain'], 0 ) + array_fill_keys( $list['checks'], 1 ) + array_fill_keys( $list['updates'], 3 );
	$home  = array();
	foreach ( $files as $f ) {
		preg_match_all( '~^(?:abstract |final )?class (GuardNgin_\w+)~m', file_get_contents( $f ), $m );
		$home += array_fill_keys( $m[1], $f );
	}
	$by = static function ( $file ) use ( $home ) {
		return array_keys( array_filter( $home, static function ( $f ) use ( $file ) {
			return basename( $f ) === basename( $file );
		} ) );
	};
	$out = array();
	foreach ( $files as $f ) {
		$t     = token_get_all( file_get_contents( $f ) );
		$n     = count( $t );
		$class = '';
		$fn    = '';
		$depth = 0;
		$end   = -1;
		$all   = array(); // Loaded for the whole file.
		$here  = array();
		$text  = static function ( $from, $to ) use ( $t, $n ) {
			$s = '';
			for ( $j = max( 0, $from ); $j < min( $n, $to ); $j++ ) {
				$s .= is_array( $t[ $j ] ) ? $t[ $j ][1] : $t[ $j ];
			}
			return $s;
		};
		for ( $i = 0; $i < $n; $i++ ) {
			$x = $t[ $i ];
			if ( ! is_array( $x ) ) {
				$depth += '{' === $x ? 1 : ( '}' === $x ? -1 : 0 );
				if ( '}' === $x && $depth === $end ) {
					$fn   = '';
					$end  = -1;
					$here = array();
				}
				continue;
			}
			$next = isset( $t[ $i + 2 ] ) && is_array( $t[ $i + 2 ] ) && T_STRING === $t[ $i + 2 ][0] ? $t[ $i + 2 ][1] : '';
			if ( in_array( $x[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) {
				++$depth;
			} elseif ( T_CLASS === $x[0] && '' !== $next ) {
				$class = $next;
			} elseif ( T_FUNCTION === $x[0] && '' === $fn && '' !== $next ) {
				$fn   = $next;
				$end  = $depth;
				$here = array();
			} elseif ( in_array( $x[0], array( T_REQUIRE, T_REQUIRE_ONCE ), true ) ) {
				if ( preg_match( '~([\w-]+\.php)\'~', $text( $i, $i + 9 ), $m ) ) {
					foreach ( $by( $m[1] ) as $c ) {
						'' === $fn ? $all[] = $c : $here[] = $c;
					}
				}
			} elseif ( T_STRING === $x[0] && 'guardngin_load_checks' === $x[1] ) {
				$here[] = 1;
			} elseif ( T_STRING === $x[0] && in_array( $x[1], array( 'class_exists', 'method_exists', 'is_callable' ), true ) ) {
				preg_match( '~GuardNgin_\w+~', $text( $i, $i + 9 ), $m ) && $here[] = $m[0];
			}
			if ( 'GuardNgin_Way_Home' === $class && T_STRING === $x[0] && 'self::load(' === $text( $i, $i + 4 ) ) {
				array_push( $here, 1, 3 );
			}
			if ( T_STRING !== $x[0] || ! isset( $home[ $x[1] ] ) || ! is_array( $t[ $i + 1 ] ) || T_DOUBLE_COLON !== $t[ $i + 1 ][0] ) {
				continue;
			}
			$ref = $x[1];
			$arg = preg_match( '~^\w+::(load|profile)\(\s*\'([\w-]+)\'~', $text( $i, $i + 8 ), $m ) ? $m[2] : '';
			if ( 'load' === $next || 'profile' === $next ) {
				if ( 'GuardNgin_Way_Home' === $ref ) {
					array_push( $here, 1, 3 );
				} elseif ( 'GuardNgin_Runner' === $ref ) {
					$here[] = 'GuardNgin_Check_' . ucfirst( $arg );
				} elseif ( 'GuardNgin_Quiet' === $ref ) {
					$here = array_merge( $here, $by( "class-guardngin-$arg.php" ) );
				} elseif ( 'GuardNgin_Standard' === $ref ) {
					array_push( $here, 'GuardNgin_Standard_' . ucfirst( $arg ), in_array( $arg, array( 'firewall', 'login' ), true ) ? 'GuardNgin_Standard_Aios' : '' );
				}
			}
			$from = isset( $level[ $class ] ) ? $level[ $class ] : 9;
			$to   = isset( $level[ $ref ] ) ? $level[ $ref ] : 9;
			// A class of a later load. One file for a single check or plugin uses the others of its kind as it likes: see the fresh PHPs.
			if ( $home[ $ref ] === $f || 'class' === $next || 0 === $to || ( $to <= $from && ( 9 !== $from || 3 !== $to ) ) ) {
				continue;
			}
			if ( ! in_array( $ref, $all, true ) && ! in_array( $ref, $here, true ) && ! in_array( $to, $here, true ) ) {
				$out[ "$class::$fn $ref" ] = basename( $f ) . ':' . $x[2];
			}
		}
	}
	return $out;
}

group( 'loads: the code', static function () {
	$list  = loads_list();
	$files = array_merge( glob( GUARDNGIN_DIR . 'includes/*.php' ), glob( GUARDNGIN_DIR . 'includes/checks/*.php' ), glob( GUARDNGIN_DIR . 'admin/class-*.php' ) );
	same( 'guardngin.php alone loads some classes, and guardngin_load_checks() more', array( true, true, true ), array( count( $list['plain'] ) > 20, count( $list['checks'] ) > count( $list['plain'] ) + 50, in_array( 'GuardNgin_Update', array_diff( $list['updates'], $list['checks'] ), true ) ) );
	$is    = loads_scan( $files, $list );
	$known = array_filter( array_map( 'trim', file( __DIR__ . '/loads-known.txt' ) ), static function ( $l ) {
		return '' !== $l && '#' !== $l[0];
	} );
	same( 'a class that nobody has loaded there. Load it in the method, or when it is there for sure, write the pair into loads-known.txt', array(), array_diff_key( $is, array_flip( $known ) ) );
	same( 'the list has no pair that is gone', array(), array_values( array_diff( $known, array_keys( $is ) ) ) );

	// Whoever asks whether a class is there wants to know whether it is loaded, or there at all in a half copied plugin. An autoloader must not load it for the question.
	ini_set( 'memory_limit', '512M' );
	$code = new GN_Code( GUARDNGIN_DIR );
	same( 'every question is safe: class_exists( \'GuardNgin_X\', false ), and that also before method_exists(), is_callable() and defined() with the name of a class', array(), array_map( static function ( $a ) {
		return "$a[0]:$a[2] $a[3]";
	}, $code->asks ) );
	foreach ( array(
		"class_exists( 'GuardNgin_B' )"                                                      => 1,
		"class_exists( 'GuardNgin_B', true )"                                                => 1,
		"class_exists( 'GuardNgin_B', false )"                                               => 0,
		"method_exists( 'GuardNgin_B', 'x' )"                                                => 1,
		"class_exists( 'GuardNgin_B', false ) && method_exists( 'GuardNgin_B', 'x' )"        => 0,
		"class_exists( 'GuardNgin_C', false ) && method_exists( 'GuardNgin_B', 'x' )"        => 1,
		"! class_exists( 'GuardNgin_B', false ) || ! method_exists( 'GuardNgin_B', 'x' )"    => 0,
		"class_exists( 'GuardNgin_B', false ) || method_exists( 'GuardNgin_B', 'x' )"        => 1,
		"! class_exists( 'GuardNgin_B', false ) && ! method_exists( 'GuardNgin_B', 'x' )"    => 1,
		"is_callable( array( 'GuardNgin_B', 'x' ) )"                                         => 1,
		"class_exists( 'GuardNgin_B', false ) && is_callable( array( 'GuardNgin_B', 'x' ) )" => 0,
		"defined( 'GuardNgin_B::X' )"                                                        => 1,
		"defined( 'GUARDNGIN_X' )"                                                           => 0,
		"class_exists( 'WooCommerce' )"                                                      => 0,
	) as $ask => $n ) {
		$code = new GN_Code( '/nowhere/', array( 'a.php' => "<?php\nclass GuardNgin_A {\n\tpublic static function x() {\n\t\treturn $ask;\n\t}\n}\nclass GuardNgin_B {\n}\nclass GuardNgin_C {\n}\n" ) );
		same( "safe or not: $ask", $n, count( $code->asks ) );
	}

	// It sees the one of 1.6.0 that stopped every round.
	$dir = sys_get_temp_dir() . '/loads-' . getmypid();
	mkdir( $dir );
	$put = static function ( $body ) use ( $dir, $files, $list ) {
		file_put_contents( $dir . '/a.php', "<?php\nclass GuardNgin_Standard {\n\tpublic static function others_work() {\n\t\t$body\n\t}\n}\n" );
		return array_keys( loads_scan( array_merge( array_diff( $files, array( GUARDNGIN_DIR . 'includes/class-guardngin-standard.php' ) ), array( $dir . '/a.php' ) ), $list ) );
	};
	$has = 'GuardNgin_Standard::others_work GuardNgin_Update';
	foreach ( array(
		'without a load'        => array( 'return GuardNgin_Update::is_on();', true ),
		'the load comes later'  => array( 'GuardNgin_Update::is_on(); GuardNgin_Way_Home::load();', true ),
		'loaded before'         => array( 'GuardNgin_Way_Home::load(); return GuardNgin_Update::is_on();', false ),
		'asked before'          => array( "return class_exists( 'GuardNgin_Update', false ) && GuardNgin_Update::is_on();", false ),
		'another one was asked' => array( "return class_exists( 'GuardNgin_Window', false ) && GuardNgin_Update::is_on();", true ),
	) as $name => $one ) {
		same( "the look at the code, $name", $one[1], in_array( $has, $put( $one[0] ), true ) );
	}
	unlink( $dir . '/a.php' );
	rmdir( $dir );
} );

foreach ( array( 'fix' => 'fixes', 'undo' => 'fixes', 'next' => 'auto', 'module' => 'modules', 'hook' => 'hooks', 'ajax' => 'ajax' ) as $gn_what => $gn_of ) {
	group( "loads: a fresh PHP, $gn_what", static function () use ( $gn_what, $gn_of ) {
		$ids = loads_list()[ $gn_of ];
		same( 'there is something to try', true, count( $ids ) > 5 );
		same( 'every class is there', array(), loads_missing( $gn_what, $ids ) );
	} );
}
unset( $gn_what, $gn_of );

group( 'loads: a fresh PHP, a round', static function () {
	$long = array( 'standard-aios-install', 'standard-updraft-install', 'standard-aios', 'security-swap', 'cache-swap', 'backup-new', 'expired-transients' );
	same( 'from its begin', array(), loads_missing( 'work', $long ) );
	same( 'while an update is open', array(), loads_missing( 'busy', $long ) );
	same( 'GuardNgin is switched off', array(), loads_missing( 'off', array( '' ) ) );
} );
