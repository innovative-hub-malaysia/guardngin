<?php
/**
 * Each part in a PHP of its own, and the complete run in several rows of them at the same time.
 *
 * What a part leaves behind (globals, constants, functions, classes, static properties, files) cannot be taken back in PHP, and the next part was green or red by it. So
 * run.php with more than one part runs none of them itself: it starts one fresh PHP after another, each with one part. Every order and every cut is the same then, and a part
 * that is red alone is red in the complete run too.
 * A part that needs functions of another one loads it with brings(). The checks of that one do not run there: they have their own PHP.
 *
 * GN_JOB=<k>/<n>, from php_test.sh: this run is number k of n. Each of them has only its own share. A share is made of pieces: a whole part, or a single group of a part
 * in $cut, whose groups need nothing of each other. Every run goes through the same list and gives the next piece to the share with the least work, so all of them agree
 * without talking. What is not in $heavy counts as short: a new part needs no line here.
 * GN_NOTE=<file> gets each piece, whether it was run here, and its numbers. together.php compares the files of all n: each piece once, none missing.
 * Without GN_JOB there is one share. A class, because the tests have all kinds of names for their own variables.
 *
 * @package GuardNgin
 */

/** Which pieces are ours, and what came out. */
class GN_Share {
	/** Parts that are cut into their groups. What they do outside of a group is a piece too: the name of the part. */
	private static $cut = array( 'look', 'oldpics', 'loads' );
	/** Piece => seconds (PHP 8.3, 2027-01-02, in a complete run), the longest first. Only for even shares: a wrong number or an old name makes nothing wrong. */
	private static $heavy = array(
		// join 160: a fresh PHP for each thing, so the time is that of many small ones.
		'loads: loads: a fresh PHP, fix' => 29,
		'loads: loads: a fresh PHP, undo' => 22,
		'loads: loads: a fresh PHP, next' => 20,
		'goes' => 19,
		'backup-names' => 18,
		'loads: loads: a fresh PHP, hook' => 14,
		'headers' => 10,
		'sight' => 9,
		'https' => 9,
		'vault' => 7.7,
		'loads: loads: a fresh PHP, module' => 6.8,
		'oldpics: pictures old large proofs of a night' => 5.6,
		'small' => 5.3,
		'backup-space' => 4.8,
		'loads: loads: a fresh PHP, ajax' => 4.7,
		'chain' => 4.6,
		'signs' => 4.6,
		'security-swap' => 3.9,
		'oldpics: pictures old again in the same night' => 3.8,
		'law' => 3.7,
		'ini-rule' => 3.6,
		'raise' => 3,
		'oldpics: pictures old free 200' => 3,
		'oldpics: pictures old free 80' => 2.9,
		'join' => 2.9,
		'leftovers' => 2.8,
		'cacherule' => 2.7,
		'oldpics: pictures old large copy' => 2.7,
		'loads: loads: the code' => 2.5,
		'both' => 2.4,
		'loads: loads: a fresh PHP, a round' => 2.3,
		'oldpics: pictures old copies are there already' => 2.2,
		'memory' => 2.1,
		'rules' => 2,
		'oldpics: pictures old by hand' => 1.9,
		'pictures' => 1.9,
		'loader' => 1.9,
		'swap' => 1.9,
		'look2' => 1.6,
		'watch' => 1.6,
		'closing' => 1.6,
		'rights' => 1.5,
		'oldpics: pictures old free 105' => 1.5,
		'values' => 1.5,
		'clean' => 1.4,
		'oldpics: pictures old free 60' => 1.4,
		'oldpics: pictures old free 30' => 1.4,
		'auto' => 1.4,
		'stops' => 1.3,
		'standard-rocket' => 1.2,
		'slow' => 1.2,
		'moved' => 1.1,
		'fresh' => 1.1,
		'truth' => 1.1,
		'oldpics: pictures old full costs no try' => 1,
	);
	/** Number of this run and of all, null = there is only one. */
	private static $job = null;
	private static $file = '';
	private static $load = array();
	/** Piece => is it ours, passed, failed, seconds. */
	private static $all  = array();
	private static $part = '';
	private static $now  = '';
	private static $from = array();
	private static $deep = 0;
	/** Is this the PHP of a single part, in a row that run.php has started? */
	private static $in_row = false;
	/** More than 0: a part is being loaded for its functions only. */
	private static $brought = 0;

	/** Read what is wanted. Not for the PHPs that a test starts. @param bool $first Is this the first PHP? */
	public static function start( $first ) {
		$row          = json_decode( (string) getenv( 'GN_ROW' ), true ); // See child().
		self::$in_row = is_array( $row );
		if ( self::$in_row ) {
			list( self::$job, self::$load, self::$heavy, self::$file ) = $row;
		} elseif ( $first ) {
			self::$file = (string) getenv( 'GN_NOTE' );
			if ( preg_match( '~^(\d+)/(\d+)$~', (string) getenv( 'GN_JOB' ), $m ) && $m[1] > 0 && $m[2] >= $m[1] ) {
				self::$job  = array( (int) $m[1], (int) $m[2] );
				self::$load = array_fill( 1, self::$job[1], 0.0 );
				foreach ( self::$heavy as $name => $seconds ) {
					self::$heavy[ $name ] = self::give( $seconds );
				}
			}
		}
		putenv( 'GN_JOB' );
		putenv( 'GN_NOTE' );
		putenv( 'GN_ROW' );
	}

	/** The share with the least work gets a piece. @param float $seconds Its length. @return int Number of the share. */
	private static function give( $seconds ) {
		$to                 = array_search( min( self::$load ), self::$load, true );
		self::$load[ $to ] += $seconds;
		return $to;
	}

	/** Is a piece in our share? Every share asks for every piece, in the same order. @param string $name Piece. @return bool */
	private static function ours( $name ) {
		return ! self::$job || self::$job[0] === ( isset( self::$heavy[ $name ] ) ? self::$heavy[ $name ] : self::give( strpos( $name, 'half results' ) ? 2 : 0.3 ) );
	}

	/** Another piece goes on, or begins. The one before gets its numbers. @param string $name Piece, '' = none. */
	private static function piece( $name ) {
		$is = array( 1 => $GLOBALS['passed'], $GLOBALS['failed'], microtime( true ) );
		foreach ( '' === self::$now ? array() : $is as $n => $value ) {
			self::$all[ self::$now ][ $n ] += $value - self::$from[ $n ];
		}
		if ( '' !== $name && ! isset( self::$all[ $name ] ) ) {
			self::$all[ $name ] = array( self::ours( $name ), 0, 0, 0 );
		}
		self::$now  = $name;
		self::$from = $is;
	}

	/**
	 * Which parts run in this PHP: a single one. More than one: none of them, each gets a fresh PHP, and here are only the numbers.
	 *
	 * @param string[] $parts Parts.
	 * @return string[]
	 */
	public static function here( $parts ) {
		if ( 1 === count( $parts ) && ( self::$in_row || ! self::$job ) ) {
			self::$part = $parts[0];
			self::piece( $parts[0] );
			return $parts;
		}
		foreach ( array_unique( $parts ) as $part ) {
			if ( in_array( $part, self::$cut, true ) ) {
				self::child( $part );
			} elseif ( self::ours( $part ) ) {
				self::child( $part, true );
			} else {
				self::$all[ $part ] = array( false, 0, 0, 0 );
			}
		}
		return array();
	}

	/** One part in a fresh PHP. @param string $part Part. @param bool $whole All of it, not only our groups. */
	private static function child( $part, $whole = false ) {
		$note = sys_get_temp_dir() . '/row.note';
		@unlink( $note );
		putenv( 'GN_ROW=' . json_encode( array( $whole ? null : self::$job, self::$load, self::$heavy, $note ) ) );
		$run = proc_open( array( PHP_BINARY, __DIR__ . '/run.php', $part ), array( 1 => STDOUT, 2 => STDERR ), $io );
		putenv( 'GN_ROW' );
		if ( function_exists( 'pcntl_signal' ) ) {
			// Who stops this run stops its part too.
			pcntl_async_signals( true );
			foreach ( array( SIGINT, SIGTERM, SIGHUP ) as $signal ) {
				pcntl_signal( $signal, static function ( $no ) use ( $run ) {
					proc_terminate( $run );
					exit( 128 + $no );
				} );
			}
		}
		do {
			usleep( 5000 ); // proc_close() would wait without looking at signals.
			$is = proc_get_status( $run );
		} while ( $is['running'] );
		proc_close( $run );
		$code  = $is['exitcode'];
		$lines = is_file( $note ) ? file( $note, FILE_IGNORE_NEW_LINES ) : array();
		$end   = explode( "\t", (string) array_pop( $lines ) );
		if ( 'end' !== $end[0] || (bool) $code !== (bool) $end[3] ) {
			echo "FAILED $part did not come to its end: exit $code\n";
			$lines = array( "$part\t1\t0\t1\t0" );
		}
		foreach ( $lines as $line ) {
			list( $name, $ours, $passed, $failed, $seconds ) = explode( "\t", $line );
			$whole || self::ours( $name ); // It was given away there, so here as well.
			self::$all[ $name ]  = array( (bool) $ours, (int) $passed, (int) $failed, (float) $seconds );
			$GLOBALS['passed']  += (int) $passed;
			$GLOBALS['failed']  += (int) $failed;
		}
		foreach ( glob( sys_get_temp_dir() . '/guardngin-run-*', GLOB_ONLYDIR ) as $dir ) {
			gn_sweep_run( $dir );
		}
	}

	/**
	 * Parts whose functions, classes and pretended websites this part needs: foreach ( GN_Share::brings( 'house' ) as $f ) { require_once $f; }
	 * Their checks do not run here. A loop, so that their variables are where they belong.
	 *
	 * @param string ...$parts Parts.
	 * @return Generator Files.
	 */
	public static function brings( ...$parts ) {
		foreach ( $parts as $part ) {
			self::$brought++;
			yield __DIR__ . "/test-$part.php";
			self::$brought--;
		}
	}

	/** Has another PHP what is running now? @return bool */
	public static function skips() {
		return self::$brought || '' !== self::$now && ! self::$all[ self::$now ][0];
	}

	/** Run a group, when it is ours. @param string $name Group. @param callable $run Tests. */
	public static function group( $name, $run ) {
		$back = self::$now;
		if ( self::$job && ! self::$deep && ! self::$brought && in_array( self::$part, self::$cut, true ) ) {
			$name = self::$part . ': ' . $name;
			for ( $piece = $name, $n = 2; isset( self::$all[ $piece ] ); $n++ ) {
				$piece = "$name, $n"; // Two groups with one name.
			}
			self::piece( $piece );
		}
		self::$deep++;
		try {
			self::skips() || $run();
		} finally {
			self::$deep--;
			self::$now === $back || self::$deep || self::piece( $back );
		}
	}

	/** All parts are through. A PHP that stops before this has no file, and that is an error. @return bool Are the numbers for a person? */
	public static function done() {
		self::piece( '' );
		if ( '' === self::$file ) {
			return true;
		}
		$lines = array();
		foreach ( self::$all as $name => $m ) {
			$lines[] = implode( "\t", array( $name, $m[0] ? 1 : 0, $m[1], $m[2], round( $m[3], 2 ) ) );
		}
		$lines[] = implode( "\t", array( 'end', self::$job ? implode( '/', self::$job ) : '1/1', $GLOBALS['passed'], $GLOBALS['failed'], '' ) );
		file_put_contents( self::$file, implode( "\n", $lines ) . "\n" );
		return ! self::$in_row;
	}
}
