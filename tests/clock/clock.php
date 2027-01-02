<?php
/**
 * Another hour and another day for the tests, without touching the clock of the computer: see at.sh.
 *
 * PHP 8 lets a function that the settings switch off be written again. So time() and its relatives are switched off in clock.ini, and here they are once more, with a clock
 * that begins at GN_AT and goes on at its normal speed. The PHPs that a test starts get the same clock.
 *
 * It does not reach: new DateTime( 'now' ) and date_create() without a number, SplFileInfo::getMTime() and fstat() of a file that was written just now, programs that are
 * not PHP, and a PHP that is started with -n, with an environment of its own or with its own -d disable_functions. These have the real clock. PHP 7.4 cannot do it.
 *
 * @package GuardNgin
 */

if ( PHP_VERSION_ID >= 80000 && ! function_exists( 'time' ) ) {
	/** Real start of the run as seconds since 1970, the counter of the computer at that moment, and what the clock said then. */
	$GLOBALS['gn_clock'] = array_map( 'floatval', explode( '|', (string) getenv( 'GN_CLOCK_FROM' ) ) );
	if ( 3 !== count( $GLOBALS['gn_clock'] ) ) {
		$now                 = (float) ( new DateTimeImmutable() )->format( 'U.u' );
		$at                  = 'now' === getenv( 'GN_AT' ) ? floor( $now ) : ( new DateTimeImmutable( getenv( 'GN_AT' ) ) )->getTimestamp();
		$GLOBALS['gn_clock'] = array( $now, hrtime( true ) / 1e9, $at + $now - floor( $now ) ); // Both clocks begin a second at the same moment: a file knows only whole ones.
		putenv( 'GN_CLOCK_FROM=' . implode( '|', array_map( static function ( $x ) {
			return sprintf( '%.6F', $x );
		}, $GLOBALS['gn_clock'] ) ) );
	}
	function microtime( $number = false ) {
		static $c = null;
		$c   = $c ? $c : $GLOBALS['gn_clock']; // A test may empty $GLOBALS.
		$now = $c[2] + hrtime( true ) / 1e9 - $c[1];
		return $number ? $now : sprintf( '%.8F %d', $now - floor( $now ), floor( $now ) );
	}
	function time() {
		return (int) microtime( true );
	}
	/** What a file was written at. Only one that was written since the start has the real time. A time that a test has given stays. */
	function gn_clock_file( $at ) {
		static $c = null;
		$c = $c ? $c : $GLOBALS['gn_clock'];
		return $at >= floor( $c[0] ) && $at <= $c[0] + hrtime( true ) / 1e9 - $c[1] + 1 ? (int) round( $at - $c[0] + $c[2] ) : $at;
	}
	function gn_clock_stat( $s ) {
		foreach ( $s ? array( 8 => 'atime', 9 => 'mtime', 10 => 'ctime' ) : array() as $n => $name ) {
			$s[ $n ]    = gn_clock_file( $s[ $n ] );
			$s[ $name ] = $s[ $n ];
		}
		return $s;
	}
	function filemtime( $file ) {
		$s = stat( $file );
		return $s ? gn_clock_file( $s[9] ) : false;
	}
	function filectime( $file ) {
		$s = stat( $file );
		return $s ? gn_clock_file( $s[10] ) : false;
	}
	function fileatime( $file ) {
		$s = stat( $file );
		return $s ? gn_clock_file( $s[8] ) : false;
	}
	function lstat( $file ) {
		if ( ! is_link( $file ) ) {
			return gn_clock_stat( stat( $file ) );
		}
		$s = array(); // A link: PHP has no other function that says more about it.
		foreach ( array( 'dev', 'ino', 'mode', 'nlink', 'uid', 'gid', 'rdev', 'size', 'atime', 'mtime', 'ctime', 'blksize', 'blocks' ) as $n => $name ) {
			$is         = array( 'mode' => 0120755, 'nlink' => 1, 'uid' => getmyuid(), 'gid' => getmygid(), 'size' => strlen( (string) @readlink( $file ) ), 'atime' => time(), 'mtime' => time(), 'ctime' => time() );
			$s[ $n ]    = isset( $is[ $name ] ) ? $is[ $name ] : 0;
			$s[ $name ] = $s[ $n ];
		}
		return $s;
	}
	function gmdate( $format, $at = null ) {
		return ( new DateTimeImmutable( '@' . ( null === $at ? time() : (int) $at ) ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( $format );
	}
	function date( $format, $at = null ) {
		return ( new DateTimeImmutable( '@' . ( null === $at ? time() : (int) $at ) ) )->setTimezone( new DateTimeZone( date_default_timezone_get() ) )->format( $format );
	}
	function gn_clock_make( $zone, $list ) {
		$now = ( new DateTimeImmutable( '@' . time() ) )->setTimezone( $zone );
		foreach ( array( 'G', 'i', 's', 'n', 'j', 'Y' ) as $n => $one ) {
			$list[ $n ] = isset( $list[ $n ] ) ? (int) $list[ $n ] : (int) $now->format( $one );
		}
		return $now->setDate( $list[5], $list[3], $list[4] )->setTime( $list[0], $list[1], $list[2] )->getTimestamp();
	}
	function gmmktime( $hour, $minute = null, $second = null, $month = null, $day = null, $year = null ) {
		return gn_clock_make( new DateTimeZone( 'UTC' ), array( $hour, $minute, $second, $month, $day, $year ) );
	}
	function mktime( $hour, $minute = null, $second = null, $month = null, $day = null, $year = null ) {
		return gn_clock_make( new DateTimeZone( date_default_timezone_get() ), array( $hour, $minute, $second, $month, $day, $year ) );
	}
	function strtotime( $text, $from = null ) {
		$is = date_parse( $text );
		if ( $is['error_count'] ) {
			return false;
		}
		try {
			if ( false !== $is['year'] && ! isset( $is['relative'] ) ) {
				return ( new DateTimeImmutable( $text ) )->getTimestamp();
			}
			$at = ( new DateTimeImmutable( '@' . ( null === $from ? time() : (int) $from ) ) )->setTimezone( new DateTimeZone( date_default_timezone_get() ) )->modify( $text );
		} catch ( Exception $e ) {
			$at = false;
		}
		return $at ? $at->getTimestamp() : false;
	}
	$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
	$_SERVER['REQUEST_TIME']       = time();
}
