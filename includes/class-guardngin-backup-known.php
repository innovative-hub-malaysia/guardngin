<?php
/**
 * What is known about the backups of UpdraftPlus: each set in its list, compared with the files on the disk. The check "backup" makes points of it.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-backup-names.php'; // As the check does: in the request of an update the list of files can be the old one.

/**
 * Class GuardNgin_Backup_Known
 */
class GuardNgin_Backup_Known {

	/** Names of the other places where UpdraftPlus can keep a backup. */
	const PLACES = array(
		'googledrive'  => 'Google Drive',
		'googlecloud'  => 'Google Cloud',
		'dropbox'      => 'Dropbox',
		'onedrive'     => 'OneDrive',
		's3'           => 'Amazon S3',
		's3generic'    => 'an S3 storage',
		'updraftvault' => 'UpdraftVault',
		'azure'        => 'Microsoft Azure',
		'backblaze'    => 'Backblaze',
		'pcloud'       => 'pCloud',
		'ftp'          => 'FTP',
		'sftp'         => 'FTP',
		'webdav'       => 'WebDAV',
	);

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
	 * lane whole: the same for an update. One whose names are not compared yet counts only when the comparison did not end in a night: a known
	 * hole cannot wait for it.
	 *
	 * @return int
	 */
	public static function last_sure() {
		foreach ( self::sets() as $time => $set ) {
			if ( $set['complete'] && ! GuardNgin_Backup_Names::is_early( $time, $set['names'] ) ) {
				return $time;
			}
		}
		return 0;
	}

	/**
	 * Every backup set in the list, compared with the files on the disk. The list alone proves nothing.
	 *
	 * @return array Time => complete, why, parts, size, dark (nobody can see its files), far (names of the other places, when a file is not here: only UpdraftPlus says that it is there, nobody has looked), wrong (names of files with another size than noted, or damaged), cut (name => what is wrong, when it was opened), names (see GuardNgin_Backup_Names::of()).
	 */
	public static function sets() {
		$need = array( 'db' );
		foreach ( array( 'plugins', 'themes', 'uploads' ) as $part ) {
			if ( get_option( 'updraft_include_' . $part, 1 ) ) {
				$need[] = $part;
			}
		}
		$out = array();
		foreach ( (array) get_option( 'updraft_backup_history', array() ) as $time => $b ) {
			if ( is_numeric( $time ) && is_array( $b ) ) {
				// The other files of wp-content are only in a backup where they are needed. When they are in it, they must be good.
				$one = self::one( $b, empty( $b['others'] ) ? $need : array_merge( $need, array( 'others' ) ), GuardNgin_Tools::updraft_dir() );
				// lane whole: all its files are there, and still files of the website can be missing in them.
				$one['names'] = GuardNgin_Backup_Names::of( (int) $time, $b );
				if ( $one['names']['lost'] ) {
					$one['complete'] = false;
					$one['why']      = implode( ', ', array_filter( array_merge( array( $one['why'] ), GuardNgin_Backup_Names::why( $one['names']['lost'] ) ) ) );
				}
				$out[ (int) $time ] = $one;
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
		$wrong   = array(); // GuardNgin_Backup_Space counts them.
		$cut     = array(); // lane backup.
		$size    = 0;
		$dark    = false;
		$away    = false;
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
				$away   = $away || ( $is < 0 && $remote );
				$size  += max( $is, $should );
				if ( $is < 0 && ! $remote ) {
					$missing[] = $part . ' file not on the server';
				} elseif ( $is >= 0 && ( 0 === $is || ( $should && $is !== $should ) ) ) {
					$missing[] = $part . ' file has the wrong size';
					$wrong[]   = basename( (string) $name );
				} elseif ( $is > 0 && GuardNgin_Backup_Look::known( $file, $is ) ) {
					// lane backup.
					$cut[ basename( $file ) ] = GuardNgin_Backup_Look::known( $file, $is );
					$missing[]                = $part . ' file is damaged';
					$wrong[]                  = basename( $file );
				}
			}
		}
		return array(
			'complete' => ! $missing,
			'why'      => implode( ', ', array_unique( $missing ) ),
			'parts'    => count( $need ),
			'size'     => $size,
			'dark'     => $dark,
			'far'      => $away ? array_values( array_unique( array_map( static function ( $s ) {
				return isset( self::PLACES[ $s ] ) ? self::PLACES[ $s ] : 'another place';
			}, $remote ) ) ) : array(),
			'wrong'    => $wrong,
			'cut'      => $cut,
		);
	}
}
