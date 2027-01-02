<?php
/**
 * The complete run in several PHPs at the same time.
 *
 * GN_JOB=<k>/<n>, from php_test.sh: this PHP is number k of n. Each of them loads all parts in the same order, so every function and class of an earlier part is there,
 * but it runs only its own share. A share is made of pieces: a whole part, or a single group of a part in $cut, whose groups need nothing of each other.
 * Every PHP goes through the same list and gives the next piece to the share with the least work, so all of them agree without talking. What is not in $heavy counts as
 * short: a new part needs no line here.
 * GN_NOTE=<file> gets each piece, whether it was run here, and its numbers. together.php compares the files of all n: each piece once, none missing.
 * Without GN_JOB there is one share, and everything is as always. A class, because the tests have all kinds of names for their own variables.
 *
 * @package GuardNgin
 */

/** Which pieces are ours, and what came out. */
class GN_Share {
	/** Parts that are cut into their groups. What they do outside of a group is a piece too: the name of the part. */
	private static $cut = array( 'look', 'oldpics', 'loads' );
	/** Piece => seconds (PHP 8.4, 2027-01-01, 22:45, on a busy Mac), the longest first. Only for even shares: a wrong number or an old name makes nothing wrong. */
	private static $heavy = array(
		// join 160: a fresh PHP for each thing, so the time is that of many small ones.
		'loads: loads: a fresh PHP, fix' => 28,
		'loads: loads: a fresh PHP, undo' => 26,
		'loads: loads: a fresh PHP, next' => 14,
		'loads: loads: a fresh PHP, hook' => 9,
		'loads: loads: a fresh PHP, ajax' => 4,
		'loads: loads: a fresh PHP, a round' => 3,
		'loads: loads: a fresh PHP, module' => 3,
		'loads: loads: the code' => 6,
		'sight' => 9,
		'vault' => 8.4,
		'fresh' => 7.5,
		'small' => 6,
		'oldpics: pictures old large proofs of a night' => 5.7,
		'goes' => 5.6,
		'chain' => 4.7,
		'headers' => 4.5,
		'signs' => 4.2,
		'oldpics: pictures old again in the same night' => 3.9,
		'https' => 3.7,
		'ini-rule' => 3.4,
		'oldpics: pictures old large copy' => 3.1,
		'oldpics: pictures old copies are there already' => 3,
		'cacherule' => 2.8,
		'oldpics: pictures old free 105' => 2.7,
		'oldpics: pictures old by hand' => 2.5,
		'leftovers' => 2,
		'values' => 1.8,
		'pictures' => 1.8,
		'rules' => 1.4,
		'auto' => 1.2,
		'rights' => 1,
	);
	/** Number of this PHP and of all, null = there is only one. */
	private static $job = null;
	private static $file = '';
	private static $load = array();
	/** Piece => is it ours, passed, failed, seconds. */
	private static $all  = array();
	private static $part = '';
	private static $now  = '';
	private static $from = array();
	private static $deep = 0;
	/** The website that the tests pretend, as it was before the first part. */
	private static $site = array();
	/** Class of stubs.php => its public static properties, at the same time. */
	private static $stubs = array();

	/** Read what is wanted. Not for the PHPs that a test starts. @param bool $first Is this the first PHP? */
	public static function start( $first ) {
		if ( $first && preg_match( '~^(\d+)/(\d+)$~', (string) getenv( 'GN_JOB' ), $m ) && $m[1] > 0 && $m[2] >= $m[1] ) {
			self::$job  = array( (int) $m[1], (int) $m[2] );
			self::$load = array_fill( 1, self::$job[1], 0.0 );
			foreach ( self::$heavy as $name => $seconds ) {
				self::$heavy[ $name ] = self::give( $seconds );
			}
		}
		self::$file = $first ? (string) getenv( 'GN_NOTE' ) : '';
		putenv( 'GN_JOB' );
		putenv( 'GN_NOTE' );
	}

	/** The share with the least work gets a piece. @param float $seconds Its length. @return int Number of the share. */
	private static function give( $seconds ) {
		$to                 = array_search( min( self::$load ), self::$load, true );
		self::$load[ $to ] += $seconds;
		return $to;
	}

	/** Another piece goes on, or begins. The one before gets its numbers. @param string $name Piece, '' = none. */
	private static function piece( $name ) {
		$is = array( 1 => $GLOBALS['passed'], $GLOBALS['failed'], microtime( true ) );
		foreach ( '' === self::$now ? array() : $is as $n => $value ) {
			self::$all[ self::$now ][ $n ] += $value - self::$from[ $n ];
		}
		if ( '' !== $name && ! isset( self::$all[ $name ] ) ) {
			$ours               = ! self::$job || self::$job[0] === ( isset( self::$heavy[ $name ] ) ? self::$heavy[ $name ] : self::give( strpos( $name, 'half results' ) ? 2 : 0.3 ) );
			self::$all[ $name ] = array( $ours, 0, 0, 0 );
		}
		self::$now  = $name;
		self::$from = $is;
	}

	/**
	 * A part begins. In a share it finds the same database, the same answers of the website and the same forms as if no other part had run: many parts leave these to the
	 * next one, and that one may be in another PHP.
	 *
	 * @param string $part Part.
	 */
	public static function part( $part ) {
		if ( self::$job ) {
			'' === self::$part && self::keep();
			foreach ( self::$site as $name => $value ) {
				$GLOBALS[ $name ] = is_object( $value ) ? clone $value : $value; // A copy: tests write into the database that they find.
			}
			foreach ( self::$stubs as $name => $values ) {
				foreach ( $values as $key => $value ) {
					$name::$$key = $value;
				}
			}
			$GLOBALS['themes'] = array();
			unset( $GLOBALS['template'] );
			if ( function_exists( 'vault_state' ) ) {
				$GLOBALS['fv'] = vault_state(); // Its functions stay, and some parts take away what they answer with.
			}
			if ( class_exists( 'GuardNgin_Job', false ) ) {
				GuardNgin_Job::clock( null ); // A part can leave its ten seconds running. On a busy computer they are over in the middle of the next one.
			}
		}
		self::$part = $part;
		self::piece( $part );
	}

	/** What a part finds: see part(). */
	private static function keep() {
		foreach ( array( 'wpdb', 'server', 'post_server' ) as $name ) {
			$value               = isset( $GLOBALS[ $name ] ) ? $GLOBALS[ $name ] : null;
			self::$site[ $name ] = is_object( $value ) ? clone $value : $value;
		}
		foreach ( get_declared_classes() as $name ) {
			$class = new ReflectionClass( $name );
			if ( __DIR__ . '/stubs.php' === $class->getFileName() ) {
				foreach ( $class->getProperties( ReflectionProperty::IS_STATIC ) as $one ) {
					if ( $one->isPublic() ) {
						self::$stubs[ $name ][ $one->getName() ] = $one->getValue();
					}
				}
			}
		}
	}

	/** Has another PHP what is running now? @return bool */
	public static function skips() {
		return '' !== self::$now && ! self::$all[ self::$now ][0];
	}

	/** Run a group, when it is ours. @param string $name Group. @param callable $run Tests. */
	public static function group( $name, $run ) {
		$back = self::$now;
		if ( self::$job && ! self::$deep && in_array( self::$part, self::$cut, true ) ) {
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

	/** All parts are through. A PHP that stops before this has no file, and that is an error. */
	public static function done() {
		self::piece( '' );
		if ( '' === self::$file ) {
			return;
		}
		$lines = array();
		foreach ( self::$all as $name => $m ) {
			$lines[] = implode( "\t", array( $name, $m[0] ? 1 : 0, $m[1], $m[2], round( $m[3], 2 ) ) );
		}
		$lines[] = implode( "\t", array( 'end', self::$job ? implode( '/', self::$job ) : '1/1', $GLOBALS['passed'], $GLOBALS['failed'], '' ) );
		file_put_contents( self::$file, implode( "\n", $lines ) . "\n" );
	}
}
