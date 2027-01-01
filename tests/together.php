<?php
/**
 * Were all shares of a complete run there, and is each piece in exactly one of them? php tests/together.php <shares> <file> [file ...] [--one <file>]
 *
 * The files are from GN_NOTE, see share.php. --one: the file of a run in one PHP, the numbers of each part must be the same.
 * Says "N passed, M failed" like a run in one PHP. What does not fit is a line with MISSING, TWICE or OTHER and the exit code 1.
 *
 * @package GuardNgin
 */

$args = array_slice( $argv, 1 );
$want = (int) array_shift( $args );
$one  = null;
if ( count( $args ) > 1 && '--one' === $args[ count( $args ) - 2 ] ) {
	$one = array_pop( $args );
	array_pop( $args );
}
$bad = array();

/** Read one file. @return array|null Pieces and the last line, null = the PHP did not come to its end. */
function read_note( $file ) {
	$lines = is_file( $file ) ? file( $file, FILE_IGNORE_NEW_LINES ) : array();
	$end   = explode( "\t", (string) array_pop( $lines ) );
	if ( 'end' !== $end[0] || 5 !== count( $end ) ) {
		return null;
	}
	$all = array();
	foreach ( $lines as $line ) {
		list( $name, $ours, $passed, $failed ) = explode( "\t", $line );
		$all[ $name ] = array( (int) $ours, (int) $passed, (int) $failed );
	}
	return array( $all, $end );
}

$sum   = array(); // Piece => passed, failed.
$list  = null;
$there = array();
$ends  = array( 0, 0 );
foreach ( $args as $file ) {
	$note = read_note( $file );
	if ( ! $note ) {
		$bad[] = 'MISSING ' . basename( $file ) . ': this share did not come to its end';
		continue;
	}
	list( $all, $end )   = $note;
	$there[ $end[1] ][]  = 1;
	$ends[0]            += (int) $end[2];
	$ends[1]            += (int) $end[3];
	$list                = null === $list ? array_keys( $all ) : $list;
	if ( array_keys( $all ) !== $list ) {
		$bad[] = 'OTHER ' . basename( $file ) . ': this share has another list of pieces: ' . implode( ', ', array_slice( array_merge( array_diff( array_keys( $all ), $list ), array_diff( $list, array_keys( $all ) ) ), 0, 5 ) );
	}
	foreach ( $all as $name => $m ) {
		if ( ! $m[0] ) {
			$m[1] + $m[2] && $bad[] = "TWICE $name: counted in " . basename( $file ) . ', which does not have it';
			continue;
		}
		isset( $sum[ $name ] ) && $bad[] = "TWICE $name";
		$sum[ $name ] = array( $m[1], $m[2] );
	}
}
for ( $n = 1; $n <= $want; $n++ ) {
	$is = isset( $there[ "$n/$want" ] ) ? count( $there[ "$n/$want" ] ) : 0;
	1 === $is || $bad[] = ( $is ? 'TWICE' : 'MISSING' ) . " share $n of $want";
}
foreach ( array_diff( (array) $list, array_keys( $sum ) ) as $name ) {
	$bad[] = "MISSING $name: no share has run it";
}
$total = array( array_sum( array_column( $sum, 0 ) ), array_sum( array_column( $sum, 1 ) ) );
$total === $ends || $bad[] = "OTHER the pieces have $total[0] passed and $total[1] failed, the shares $ends[0] and $ends[1]";

if ( $one ) {
	$note = read_note( $one );
	$note || $bad[] = 'MISSING the run in one PHP did not come to its end';
	$part = array();
	foreach ( $sum as $name => $m ) {
		$name          = explode( ': ', $name )[0]; // A group counts for its part.
		$part[ $name ] = ( isset( $part[ $name ] ) ? $part[ $name ] : 0 ) + array_sum( $m );
	}
	$single = array();
	foreach ( $note ? $note[0] : array() as $name => $m ) {
		$single[ $name ] = $m[1] + $m[2];
	}
	foreach ( $single + $part as $name => $x ) {
		$a = isset( $single[ $name ] ) ? $single[ $name ] : 'none';
		$b = isset( $part[ $name ] ) ? $part[ $name ] : 'none';
		$a === $b || $bad[] = "OTHER $name: $a checks in one PHP, $b in the shares";
	}
}
foreach ( array_slice( $bad, 0, 20 ) as $line ) {
	echo "$line\n";
}
echo "$total[0] passed, " . ( $total[1] + count( $bad ) ) . " failed\n";
exit( $bad || $total[1] || ! $total[0] ? 1 : 0 );
