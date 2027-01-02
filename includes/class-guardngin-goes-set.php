<?php
/**
 * Is a backup of UpdraftPlus good enough to delete something after it?
 *
 * Its list and the size of its files are looked at by GuardNgin_Check_Backup. Here the files are opened: of a zip the list at its end is read,
 * of the database the first bytes and the last line. A file that is not on this server, or that is locked with a password, cannot be opened.
 * Then the backup counts only when UpdraftPlus itself says that it came to its end without an error, and History says that GuardNgin
 * could not open it.
 *
 * Only reads. From 1.6.0 on GuardNgin_Backup_Look opens every backup in the check, and GuardNgin_Check_Backup knows the damaged ones.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Goes_Set
 */
class GuardNgin_Goes_Set {

	/** Option: name of a file => its size, its time, what is wrong with it (empty = nothing, DARK = it could not be opened). */
	const SEEN = 'guardngin_goes_set';

	/** What must open before anything goes. */
	const PARTS = array( 'db', 'plugins', 'themes' );

	/** It could not be opened. That is no damage. */
	const DARK = '?';

	/** Seconds to read a database to its last line. A larger one is DARK. */
	const TIME = 5;

	/** What UpdraftPlus leaves out of the uploads when nobody has changed that list. */
	const OUT = 'backup*,*backups,backwpup*,wp-clone,snapshots,wp-staging';

	/** What UpdraftPlus writes at the end of every database file. */
	const LAST = '~/\*!40101 SET \w+\s*=\s*@OLD_\w+ \*/;\s*$~D';

	/**
	 * Can this backup be used?
	 *
	 * @param int      $time  Its time, as in the list of UpdraftPlus.
	 * @param string[] $parts Parts that must open.
	 * @return string Empty = yes. Else why not, to stand behind "the backup cannot be used: ".
	 */
	public static function wrong( $time, $parts = self::PARTS ) {
		$dark = false;
		foreach ( self::files( $time, $parts ) as $one ) {
			$is = self::look( $one[1] );
			if ( self::DARK === $is ) {
				$dark = true;
			} elseif ( '' !== $is ) {
				return 'its file of the ' . ( 'db' === $one[0] ? 'database' : $one[0] ) . ' ' . $is;
			}
		}
		return $dark && ! self::says_yes( $time ) ? 'GuardNgin cannot open all of it, and UpdraftPlus does not say that it came to its end without an error' : '';
	}

	/**
	 * Is there a file in it that GuardNgin could not open itself?
	 *
	 * @param int $time Its time.
	 * @return bool
	 */
	public static function dark( $time ) {
		foreach ( self::files( $time, self::PARTS ) as $one ) {
			if ( self::DARK === self::look( $one[1] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * UpdraftPlus keeps a note about its last backup only, and writes it after the files came to the other storage.
	 *
	 * @param int $time Time of a backup.
	 * @return bool
	 */
	private static function says_yes( $time ) {
		$last = get_option( 'updraft_last_backup' );
		return is_array( $last ) && ! empty( $last['success'] ) && isset( $last['backup_time'] ) && (int) $last['backup_time'] === (int) $time && ! GuardNgin_Backup_New::is_running();
	}

	/**
	 * The files of some parts.
	 *
	 * @param int      $time  Time of a backup.
	 * @param string[] $parts Parts.
	 * @return array Each one part, path.
	 */
	private static function files( $time, $parts ) {
		$all = (array) get_option( 'updraft_backup_history', array() );
		$out = array();
		foreach ( $parts as $part ) {
			foreach ( isset( $all[ $time ][ $part ] ) ? (array) $all[ $time ][ $part ] : array() as $name ) {
				$out[] = array( $part, GuardNgin_Tools::updraft_dir() . '/' . basename( (string) $name ) );
			}
		}
		return $out;
	}

	/**
	 * Open one file. Once: as long as its size and its time are the same, the answer is the same.
	 *
	 * @param string $file Path.
	 * @return string Empty = it is good, DARK, or what is wrong.
	 */
	private static function look( $file ) {
		if ( ! GuardNgin_Sight::is_file( $file ) ) {
			return self::DARK;
		}
		clearstatcache( true, $file );
		$id   = array( GuardNgin_Sight::ask( 'filesize', $file ), GuardNgin_Sight::ask( 'filemtime', $file ) );
		$name = basename( $file );
		$all  = get_option( self::SEEN );
		$all  = is_array( $all ) ? $all : array();
		if ( isset( $all[ $name ] ) && array_slice( $all[ $name ], 0, 2 ) === $id ) {
			return $all[ $name ][2];
		}
		$is = self::DARK;
		if ( preg_match( '~\.zip$~i', $name ) ) {
			$is = self::zip( $file, (int) $id[0] );
		} elseif ( preg_match( '~\.gz$~i', $name ) ) {
			$is = self::database( $file );
		}
		if ( ! GuardNgin_Site::readonly() ) {
			// Only files that are still there are remembered.
			$keep = array();
			foreach ( $all as $old => $one ) {
				if ( is_file( GuardNgin_Tools::updraft_dir() . '/' . $old ) ) {
					$keep[ $old ] = $one;
				}
			}
			update_option( self::SEEN, array( $name => array( $id[0], $id[1], $is ) ) + $keep, false );
		}
		return $is;
	}

	/**
	 * Is the list of files at the end of a zip there? One that was cut off does not have it.
	 *
	 * @param string $file Path.
	 * @param int    $size Its size.
	 * @return string See look().
	 */
	private static function zip( $file, $size ) {
		if ( class_exists( 'ZipArchive' ) ) {
			$zip = new ZipArchive();
			$is  = @$zip->open( $file, defined( 'ZipArchive::RDONLY' ) ? ZipArchive::RDONLY : 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( true !== $is ) {
				return in_array( $is, array( ZipArchive::ER_MEMORY, ZipArchive::ER_OPEN, ZipArchive::ER_READ ), true ) ? self::DARK : 'is no zip file, or its end is missing';
			}
			$n = $zip->numFiles; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			$zip->close();
			return $n ? '' : 'is empty';
		}
		// This PHP has no ZipArchive. The last bytes say where the list of files is, and it has to end right before them.
		$h = GuardNgin_Sight::can( 'fopen', 'fseek', 'fread' ) ? @fopen( $file, 'rb' ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( ! $h ) {
			return self::DARK;
		}
		$from = max( 0, $size - 65557 );
		$tail = 0 === fseek( $h, $from ) ? (string) stream_get_contents( $h ) : '';
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$p = strrpos( $tail, "PK\x05\x06" );
		$e = false !== $p && strlen( $tail ) >= $p + 22 ? unpack( 'vn/Vlen/Vfrom', substr( $tail, $p + 10, 10 ) ) : null;
		if ( ! $e ) {
			return 'is no zip file, or its end is missing';
		}
		if ( 0xFFFF === $e['n'] || 0xFFFFFFFF === $e['from'] || 0xFFFFFFFF === $e['len'] ) {
			return self::DARK; // So large that its numbers are in another place.
		}
		return ! $e['n'] ? 'is empty' : ( $e['from'] + $e['len'] === $from + $p ? '' : 'has a part missing' );
	}

	/**
	 * Does the database begin as one, and does it have its last line? It is packed, so nobody sees its end without reading all of it.
	 *
	 * @param string $file Path.
	 * @return string See look().
	 */
	private static function database( $file ) {
		if ( ! GuardNgin_Sight::can( 'gzopen', 'gzread', 'gzeof', 'gzclose', 'file_get_contents' ) ) {
			return self::DARK;
		}
		$head = @file_get_contents( $file, false, null, 0, 3 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		$h    = false === $head ? false : @gzopen( $file, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $h ) {
			return self::DARK;
		}
		if ( "\x1f\x8b\x08" !== $head ) {
			gzclose( $h );
			return 'is no packed file';
		}
		$end  = microtime( true ) + self::TIME;
		$last = '';
		while ( ! gzeof( $h ) ) {
			$text = @gzread( $h, 262144 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( ! is_string( $text ) || '' === $text ) {
				break;
			}
			if ( '' === $last && ! preg_match( '~^\s*(?:#|--|/\*)~', $text ) ) {
				gzclose( $h );
				return 'does not begin like one';
			}
			$last = substr( $last . $text, -300 );
			if ( microtime( true ) > $end && ! gzeof( $h ) ) {
				gzclose( $h );
				return self::DARK;
			}
		}
		gzclose( $h );
		return preg_match( self::LAST, $last ) ? '' : 'does not have its last line';
	}

	// ---------------------------------------------------------------- A folder in uploads.

	/**
	 * Why is this folder of uploads not in the backup? It has old backups in it, and what is in no backup stays.
	 *
	 * @param int    $time Time of the backup.
	 * @param string $path Folder in wp-content, such as uploads/name.
	 * @return string Empty = it is in it. Else the reason, to stand in brackets.
	 */
	public static function left_out( $time, $path ) {
		$full = WP_CONTENT_DIR . '/' . $path;
		$base = wp_get_upload_dir()['basedir'];
		if ( 0 !== strpos( $full . '/', $base . '/' ) || ! get_option( 'updraft_include_uploads', 1 ) || ! self::files( $time, array( 'uploads' ) ) ) {
			return 'the backup does not have it';
		}
		if ( '' !== self::wrong( $time, array( 'uploads' ) ) ) {
			return 'the uploads in the backup cannot be opened';
		}
		$all = GuardNgin_Clean_Files::paths( $full );
		if ( is_string( $all ) ) {
			return $all;
		}
		if ( GuardNgin_Clean_Files::written( $full, $all ) - GuardNgin_Goes::$older >= $time ) {
			return 'somebody wrote into it after the backup';
		}
		$list = self::rules(); // lane whole
		// The folder itself, each folder above it, and everything in it.
		$name  = trim( substr( $full, strlen( $base ) ), '/' );
		$names = array();
		for ( $up = $name; '' !== $up && '.' !== $up; $up = dirname( $up ) ) {
			$names[ $up ] = true;
		}
		foreach ( $all as $in => $is_dir ) {
			if ( '' !== (string) $in ) {
				$names[ $name . '/' . rtrim( (string) $in, '/' ) ] = $is_dir;
			}
		}
		foreach ( $names as $one => $is_dir ) {
			$why = self::skips( $list, 'uploads', $base, (string) $one, $is_dir ); // lane whole
			if ( '' !== $why ) {
				return $why;
			}
		}
		return '';
	}

	// lane whole: rules(), skips(). Out of left_out(), also for GuardNgin_Backup_Names.
	/**
	 * What UpdraftPlus leaves out of a part.
	 *
	 * @param string $part uploads, plugins or themes. Only for uploads there is a field on its page.
	 * @return string[]
	 */
	public static function rules( $part = 'uploads' ) {
		$list = defined( 'UPDRAFT_DEFAULT_UPLOADS_EXCLUDE' ) ? UPDRAFT_DEFAULT_UPLOADS_EXCLUDE : self::OUT;
		$list = 'uploads' === $part ? explode( ',', (string) get_option( 'updraft_include_uploads_exclude', $list ) ) : (array) apply_filters( 'updraftplus_include_' . $part . '_exclude', array() );
		$list = array_filter( array_map( 'trim', $list ), 'strlen' );
		if ( defined( 'UPDRAFTPLUS_EXCLUDE_EXTENSIONS' ) ) {
			foreach ( explode( ',', UPDRAFTPLUS_EXCLUDE_EXTENSIONS ) as $end ) {
				$list[] = 'ext:' . trim( $end );
			}
		}
		return $list;
	}

	/**
	 * Does UpdraftPlus leave this one out? Only it is asked about, not the folders above it.
	 *
	 * @param string[] $list   See rules().
	 * @param string   $part   uploads, plugins or themes.
	 * @param string   $base   Folder of this part.
	 * @param string   $one    Path in it.
	 * @param bool     $is_dir Is it a folder?
	 * @return string Empty = no. Else a sentence without its end.
	 */
	public static function skips( $list, $part, $base, $one, $is_dir ) {
		foreach ( $list as $rule ) {
			if ( self::fits( $rule, $one, $is_dir ) ) {
				return 'UpdraftPlus leaves it out of the backup: ' . GuardNgin_Text::short( $rule );
			}
		}
		$full = $base . '/' . $one;
		return ( $is_dir ? is_file( $full . '/.donotbackup' ) || apply_filters( 'updraftplus_exclude_directory', false, $full, $part . '/' . $one ) : apply_filters( 'updraftplus_exclude_file', false, $full ) ) ? 'UpdraftPlus leaves it out of the backup' : '';
	}
	// end of lane whole

	/**
	 * Does a rule of UpdraftPlus leave this one out? A star stands only at the start or at the end, and only for names in the same folder.
	 *
	 * @param string $rule   Rule.
	 * @param string $name   Path in uploads.
	 * @param bool   $is_dir Is it a folder?
	 * @return bool
	 */
	private static function fits( $rule, $name, $is_dir ) {
		$last = basename( $name );
		if ( preg_match( '~^(ext|prefix):(.+)$~i', $rule, $m ) ) {
			$part = 'ext' === strtolower( $m[1] ) ? substr( $last, -strlen( $m[2] ) ) : substr( $last, 0, strlen( $m[2] ) );
			return ! $is_dir && 0 === strcasecmp( $part, $m[2] );
		}
		$rule = trim( preg_replace( '~/+~', '/', $rule ), '/' );
		if ( false === strpos( $rule, '*' ) ) {
			return $rule === $name;
		}
		if ( dirname( $rule ) !== dirname( $name ) ) {
			return false;
		}
		$rule = basename( $rule );
		$word = preg_quote( trim( $rule, '*' ), '~' );
		return '' !== $word && 1 === preg_match( '~' . ( '*' === $rule[0] ? '' : '^' ) . $word . ( '*' === substr( $rule, -1 ) ? '' : '$' ) . '~D', $last );
	}
}
