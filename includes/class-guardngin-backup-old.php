<?php
/**
 * Old files in the folder of UpdraftPlus that it does not list any more, such as backups from before its list was lost. It never deletes
 * them, and nobody sees them. Some websites have gigabytes of them, from years ago.
 *
 * GuardNgin shows them with their names, dates and sizes, and a person deletes them with one click. Never by itself: an old backup can
 * be the only copy of something.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Backup_Old
 */
class GuardNgin_Backup_Old {

	/** The point, and its button. */
	const ID = 'backup-old-files';

	/** Option: the files that a person has read about: name => size, time. Only these are deleted. */
	const SHOWN = 'guardngin_backup_old';

	/** Days. A younger file can belong to a backup that is not in the list yet. */
	const AGE = 30;

	/** So many backups are shown at a time, the oldest first. */
	const MOST = 20;

	/** How UpdraftPlus names its files: time, name of the website, code of the backup, part, number. */
	const NAME = '~^(backup_(\d{4})-(\d\d)-(\d\d)-\d{4}_.*_([0-9a-f]{12}))-([a-z\-]+?)(\d*)(?:\.(?:zip|gz|gz\.crypt))$~iD';

	/**
	 * The files, as they are now.
	 *
	 * @return array Name => size, time, part, set (name of its backup without the part). The oldest first. Empty also when nobody can say what
	 *               is old: then no list of UpdraftPlus is there to compare with.
	 */
	private static function files() {
		GuardNgin_Runner::load( 'backup' );
		$list = GuardNgin_Lock::fresh( 'updraft_backup_history' );
		// Without one good backup in the list, the list itself can be what is lost, and these files the only backups.
		if ( ! is_array( $list ) || ! GuardNgin_Check_Backup::last_complete() || GuardNgin_Backup_New::is_running() || ! GuardNgin_Sight::can( 'filesize', 'filemtime' ) ) {
			return array();
		}
		$known = strtolower( (string) wp_json_encode( $list ) );
		$old   = time() - self::AGE * DAY_IN_SECONDS;
		$out   = array();
		foreach ( GuardNgin_Sight::glob( GuardNgin_Tools::updraft_dir() . '/backup_*' ) as $file ) {
			$name = basename( $file );
			if ( ! preg_match( self::NAME, $name, $m ) || false !== GuardNgin_Sight::ask( 'is_link', $file ) || ! GuardNgin_Sight::is_file( $file ) ) {
				continue;
			}
			// The code of a backup that is in the list, also when only this one file is missing there.
			if ( false !== strpos( $known, strtolower( $m[5] ) ) || gmmktime( 0, 0, 0, (int) $m[3], (int) $m[4], (int) $m[2] ) > $old ) {
				continue;
			}
			clearstatcache( true, $file );
			$size = GuardNgin_Sight::ask( 'filesize', $file );
			$time = GuardNgin_Sight::ask( 'filemtime', $file );
			if ( is_int( $size ) && is_int( $time ) && $time < $old ) {
				$out[ $name ] = array( $size, $time, strtolower( $m[6] ), $m[1] );
			}
		}
		ksort( $out ); // The name begins with the date.
		return $out;
	}

	/**
	 * How much space do they take?
	 *
	 * @return int MB.
	 */
	public static function size() {
		return (int) round( array_sum( array_column( self::files(), 0 ) ) / MB_IN_BYTES );
	}

	/**
	 * The point.
	 *
	 * @return array Items.
	 */
	public static function points() {
		$all  = self::files();
		$sets = array();
		foreach ( $all as $name => $f ) {
			$sets[ $f[3] ][ $name ] = $f;
		}
		$show = array_slice( $sets, 0, self::MOST, true );
		$note = array();
		$say  = array();
		$sum  = 0;
		foreach ( $show as $set => $files ) {
			$parts = array_unique( array_column( $files, 2 ) );
			$is    = array_sum( array_column( $files, 0 ) );
			$sum  += $is;
			// In the order of UpdraftPlus.
			$parts = array_merge( array_intersect( array_keys( GuardNgin_Backup_Look::NAMES ), $parts ), array_diff( $parts, array_keys( GuardNgin_Backup_Look::NAMES ) ) );
			$parts = array_merge( array_intersect( array( 'db' ), $parts ), array_diff( $parts, array( 'db' ) ) );
			$say[] = substr( $set, 7, 10 ) . ': ' . $set . ' (' . count( $files ) . ( 1 === count( $files ) ? ' file: ' : ' files: ' ) . implode( ', ', $parts ) . '), ' . self::mb( $is );
			foreach ( $files as $name => $f ) {
				$note[ $name ] = array( $f[0], $f[1] );
			}
		}
		if ( ! GuardNgin_Runner::readonly() && get_option( self::SHOWN, array() ) !== $note ) {
			$note ? update_option( self::SHOWN, $note, false ) : delete_option( self::SHOWN );
		}
		if ( ! $note ) {
			return array();
		}
		$more = count( $all ) - count( $note );
		$last = wp_date( 'Y-m-d', GuardNgin_Check_Backup::last_complete() );
		return array(
			GuardNgin_Tools::item( 'backup-old-files', 'ask', 'Old backup files that UpdraftPlus does not list any more: ' . count( $note ), 'They take ' . self::mb( $sum ) . ', and UpdraftPlus never deletes them. ' . implode( '; ', $say ) . '.' . ( $more ? ' After these there are ' . $more . ' more files.' : '' ) . ' The newest complete backup is from ' . $last . '. Does somebody still need an old one? Then download it first, or let UpdraftPlus list it again with "Rescan local folder".', self::ID ) + array(
				'who'     => 'team',
				'fixes'   => array( self::ID ), // The row under "Notice" has its button too, not only the area.
				'confirm' => 'Delete these ' . count( $note ) . ' old backup files for good? GuardNgin keeps no copy of them, and there is no Undo. The newest complete backup is from ' . $last . ' and stays.',
			),
		);
	}

	/**
	 * The button: delete what stood in the list, and is still the same.
	 *
	 * @return array ok, message.
	 */
	public static function delete() {
		$shown = GuardNgin_Lock::fresh( self::SHOWN );
		$gone  = array();
		$sum   = 0;
		$left  = 0;
		delete_option( self::SHOWN ); // Once for each time that somebody has read it.
		foreach ( array_intersect_key( self::files(), is_array( $shown ) ? $shown : array() ) as $name => $f ) {
			if ( $shown[ $name ] !== array( $f[0], $f[1] ) ) {
				continue;
			}
			$file = GuardNgin_Tools::updraft_dir() . '/' . $name;
			wp_delete_file( $file );
			clearstatcache( true, $file );
			if ( ! GuardNgin_Sight::gone( $file ) ) {
				++$left;
				continue;
			}
			$gone[] = substr( $name, 7, 10 ); // Its day. 20 names of files are a wall that nobody reads, and they stood in the point.
			$sum   += $f[0];
		}
		if ( ! $gone ) {
			return array( 'ok' => false, 'message' => $left ? 'No file could be deleted. The hosting company may own them.' : 'Nothing was deleted: the files are not the same any more, or UpdraftPlus lists them again. Check this card again and read the new list.', 'later' => true );
		}
		GuardNgin_Backup_Space::again();
		return array( 'ok' => true, 'message' => 'Deleted ' . count( $gone ) . ' old backup files, ' . self::mb( $sum ) . ', from: ' . GuardNgin_Tools::join( array_values( array_unique( $gone ) ), 20 ) . '.' . ( $left ? ' Not deleted, the hosting company may own them: ' . $left . '.' : '' ) );
	}

	/**
	 * Bytes as MB, like all numbers about the space.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	private static function mb( $bytes ) {
		return GuardNgin_Backup_Space::mb( (int) round( $bytes / MB_IN_BYTES ) );
	}
}
