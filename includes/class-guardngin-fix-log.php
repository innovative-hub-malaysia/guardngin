<?php
/**
 * The log of the repairs: every repair with its time, its result and what was there before. GuardNgin_Fixes does the repairs.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Fix_Log
 */
class GuardNgin_Fix_Log {

	const LOG = 'guardngin_fix_log';
	const MAX = 100;

	/** Option: automatic fixes that a person took back, or that did not work here. Fix => why, time, message, until. */
	const OFF = 'guardngin_fix_off';

	/**
	 * Why does this automatic fix not run here?
	 *
	 * The rules in uploads/.htaccess are here only when PHP was killed in an Undo: GuardNgin_Rules remembers that itself, and the point says it.
	 *
	 * @param string $id Fix.
	 * @return array|null why (undone, failed, done = a careful one that worked), time, message. Null = it runs.
	 */
	public static function off( $id ) {
		$off = self::waits( $id );
		return $off && ( ! $off['until'] || $off['until'] > time() ) ? $off : null;
	}

	/**
	 * What is remembered of a fix that does not run here. Until 1.4.0 one that is tried every night now waited for six days,
	 * and a person was asked at once: such a note has no "first", and its week begins with that try.
	 *
	 * @param string $id Fix.
	 * @return array|null
	 */
	public static function waits( $id ) {
		$all = get_option( self::OFF, array() );
		$off = is_array( $all ) && isset( $all[ $id ] ) ? $all[ $id ] : null;
		$off = $off && 'undone' === $off['why'] && GuardNgin_Fixes::is_firm( $id ) ? null : $off; // lane backup-standard: taken back before 1.7.3.
		if ( $off && ! isset( $off['first'] ) && $off['until'] && ! empty( GuardNgin_Fixes::all()[ $id ]['night'] ) ) {
			$off['first'] = $off['time'];
			$off['until'] = min( $off['until'], $off['time'] + 6 * HOUR_IN_SECONDS );
		}
		return $off;
	}

	/**
	 * Add a line to the log, or replace the line with the same key.
	 *
	 * @param array $line Line.
	 * @param array $log  The log, when other lines of it change too.
	 */
	public static function write( $line, $log = null ) {
		$log = null === $log ? self::log() : $log;
		$n   = array_search( $line['key'], array_column( $log, 'key' ), true );
		if ( false === $n ) {
			$log[] = $line;
		} else {
			$log[ $n ] = $line;
		}
		update_option( self::LOG, array_values( array_slice( $log, -self::MAX ) ), false );
	}

	/**
	 * Fixes done, oldest first.
	 *
	 * @return array
	 */
	public static function log() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? $log : array();
	}
}
