<?php
/**
 * Module: backup (UpdraftPlus)
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Backup
 */
class GuardNgin_Check_Backup {

	/**
	 * The check.
	 *
	 * @return array
	 */
	public static function run() {
		$t   = 'GuardNgin_Tools';
		$out = array();
		if ( ! $t::active( 'updraftplus/updraftplus.php' ) ) {
			return array( $t::item( 'backup-plugin', 'ask', 'No UpdraftPlus', 'GuardNgin can only check UpdraftPlus backups. Install it, or make sure there is another backup.' ) );
		}
		$sets = self::sets();
		$good = array_filter( wp_list_pluck( $sets, 'complete' ) );
		$last = $good ? max( array_keys( $good ) ) : 0;
		$days = $last ? (int) floor( ( time() - $last ) / DAY_IN_SECONDS ) : null;
		$dark = array_filter( wp_list_pluck( $sets, 'dark' ) );
		$sets = $dark ? array() : $sets; // Nobody knows whether the files are there. The runner says so.
		if ( $dark ) {
			$last = 0;
		} elseif ( ! $last ) {
			$out[] = $t::item( 'backup-complete', 'ask', 'No complete backup', 'No set has all parts with their files on the server or in remote storage. Make a new backup before anything else.' );
		} else {
			$out[] = $t::item( 'backup-complete', $days > 35 ? 'ask' : 'ok', 'Last complete backup: ' . wp_date( 'Y-m-d H:i', $last ), $days > 35 ? $days . ' days old. Make a new one.' : 'All parts are there: ' . $sets[ $last ]['parts'] . ', ' . $t::mb( $sets[ $last ]['size'] ) . '.' );
		}
		$bad = array();
		foreach ( $sets as $time => $s ) {
			if ( ! $s['complete'] ) {
				$bad[] = wp_date( 'Y-m-d', $time ) . ' (' . $s['why'] . ')';
			}
		}
		if ( $bad ) {
			$out[] = $t::item( 'backup-incomplete', $last ? 'info' : 'ask', 'Incomplete backups in the list: ' . count( $bad ), $t::join( $bad, 4 ) . '. They cannot be used to restore the whole site.' );
		}
		foreach ( array( 'updraft_interval' => 'files', 'updraft_interval_database' => 'database' ) as $option => $what ) {
			if ( 'manual' === get_option( $option, 'manual' ) ) {
				$out[] = $t::item( 'backup-schedule-' . $what, 'ask', 'No automatic backup of the ' . $what, 'Set a schedule in UpdraftPlus > Settings.' );
			}
		}
		$of = array();
		foreach ( array_keys( $good ) as $time ) {
			$of[] = wp_date( 'j F Y', $time );
		}
		// One number for people. How many UpdraftPlus is told to keep is another number, and only for our team.
		$out[] = $t::item( 'backup-number', count( $good ) >= 2 ? 'ok' : 'info', 'Complete backups: ' . count( $good ), $of ? 'Of ' . $t::join( $of, 6 ) . '.' : '' ) + array( 'team' => 'UpdraftPlus is set to keep ' . (int) get_option( 'updraft_retain', 1 ) . ' of the files and ' . (int) get_option( 'updraft_retain_db', 1 ) . ' of the database.' );

		$size = 0;
		foreach ( GuardNgin_Sight::glob( $t::updraft_dir() . '/*' ) as $f ) {
			$size += GuardNgin_Sight::is_file( $f ) ? GuardNgin_Sight::ask( 'filesize', $f ) : 0;
		}
		$out[] = $t::item( 'backup-space', 'info', 'Space used by backups: ' . $t::mb( $size ), 'Folder ' . $t::short( $t::updraft_dir() ) . '.' );

		$empty = $t::empty_leftovers();
		if ( $empty ) {
			$out[] = $t::item( 'backup-empty-files', 'fix', 'Empty files left by failed backups: ' . count( $empty ), $t::join( array_map( 'basename', $empty ), 3 ), 'empty-temp-files' );
		}
		return $out;
	}

	/**
	 * Time of the newest complete backup, 0 when there is none.
	 *
	 * @return int
	 */
	public static function last_complete() {
		$good = array_filter( wp_list_pluck( self::sets(), 'complete' ) );
		return $good ? max( array_keys( $good ) ) : 0;
	}

	/**
	 * Every backup set in the list, compared with the files on the disk. The list alone proves nothing.
	 *
	 * @return array Time => complete, why, parts, size, dark (nobody can see its files), wrong (names of files with another size than noted).
	 */
	public static function sets() {
		$need = array( 'db' );
		foreach ( array( 'plugins', 'themes', 'uploads', 'others' ) as $part ) {
			if ( get_option( 'updraft_include_' . $part, 1 ) ) {
				$need[] = $part;
			}
		}
		$out = array();
		foreach ( (array) get_option( 'updraft_backup_history', array() ) as $time => $b ) {
			if ( is_numeric( $time ) && is_array( $b ) ) {
				$out[ (int) $time ] = self::one( $b, $need, GuardNgin_Tools::updraft_dir() );
			}
		}
		krsort( $out );
		return $out;
	}

	/**
	 * Is one set complete?
	 *
	 * @param array  $b    Entry of UpdraftPlus.
	 * @param array  $need Parts it must have.
	 * @param string $dir  Backup folder.
	 * @return array
	 */
	public static function one( $b, $need, $dir ) {
		$remote  = array_filter( (array) ( isset( $b['service'] ) ? $b['service'] : array() ), static function ( $s ) {
			return $s && 'none' !== $s && 'email' !== $s;
		} );
		$missing = array();
		$wrong   = array(); // lane 156, as in lane backup: GuardNgin_Backup_Space counts them.
		$size    = 0;
		$dark    = false;
		foreach ( $need as $part ) {
			if ( empty( $b[ $part ] ) ) {
				$missing[] = $part . ' missing';
				continue;
			}
			foreach ( array_values( (array) $b[ $part ] ) as $n => $name ) {
				$file   = $dir . '/' . basename( (string) $name );
				$key    = $part . ( $n ? $n : '' ) . '-size';
				$should = isset( $b[ $key ] ) ? (int) $b[ $key ] : 0;
				$is     = GuardNgin_Sight::is_file( $file ) ? GuardNgin_Sight::ask( 'filesize', $file ) : -1;
				if ( null === $is ) {
					$dark = true; // It is there. How large it is, nobody knows.
					continue;
				}
				$is     = (int) $is;
				$dark   = $dark || ( $is < 0 && ! $remote && ! GuardNgin_Sight::gone( $file ) );
				$size  += max( $is, $should );
				if ( $is < 0 && ! $remote ) {
					$missing[] = $part . ' file not on the server';
				} elseif ( $is >= 0 && ( 0 === $is || ( $should && $is !== $should ) ) ) {
					$missing[] = $part . ' file has the wrong size';
					$wrong[]   = basename( (string) $name ); // lane 156
				}
			}
		}
		return array(
			'complete' => ! $missing,
			'why'      => implode( ', ', array_unique( $missing ) ),
			'parts'    => count( $need ),
			'size'     => $size,
			'dark'     => $dark,
			'wrong'    => $wrong, // lane 156
		);
	}
}
