<?php
/**
 * A folder packed into tar.gz files, and out of them again. Used for the version before an update.
 *
 * Not ZipArchive: not every PHP has it, and the one of WordPress keeps the whole archive in memory. A pack has several files, so
 * that it can be made in several requests. Each of them is a normal archive that every computer can open.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Pack
 */
class GuardNgin_Pack {

	/** Bytes of one file of the pack before packing, and files in it. */
	const PART  = 16 * MB_IN_BYTES;
	const FILES = 3000;

	/** Bytes that are read at once. */
	const READ = 262144;

	/**
	 * Everything in a folder, sorted.
	 *
	 * @param string $dir Folder.
	 * @return array|null Path below the folder => size, -1 for a folder. Null = something in it cannot be read, or is a link.
	 */
	public static function files( $dir ) {
		$out = array();
		$go  = array( '' );
		while ( $go ) {
			$at    = array_pop( $go );
			$names = @scandir( $dir . '/' . $at ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- the result says it.
			if ( ! is_array( $names ) ) {
				return null;
			}
			foreach ( array_diff( $names, array( '.', '..' ) ) as $name ) {
				$path = $dir . '/' . $at . $name;
				if ( is_link( $path ) || ! is_readable( $path ) ) {
					return null;
				}
				if ( is_dir( $path ) ) {
					$out[ $at . $name ] = -1;
					$go[]               = $at . $name . '/';
				} else {
					$out[ $at . $name ] = (int) filesize( $path );
				}
			}
		}
		ksort( $out, SORT_STRING );
		return $out;
	}

	/**
	 * One checksum for a folder: names and content of everything in it.
	 *
	 * @param string $dir Folder.
	 * @return string Empty = it cannot be read.
	 */
	public static function sum( $dir ) {
		$all = is_dir( $dir ) ? self::files( $dir ) : null;
		if ( null === $all ) {
			return '';
		}
		$h = hash_init( 'sha256' );
		foreach ( $all as $name => $size ) {
			$one = $size < 0 ? 'folder' : (string) md5_file( $dir . '/' . $name );
			if ( '' === $one ) {
				return '';
			}
			hash_update( $h, $name . "\n" . $one . "\n" );
		}
		return hash_final( $h );
	}

	/**
	 * Give a copy of a folder the same rights and times. What cannot be set is not worth an error: the content counts.
	 *
	 * @param string $from Folder.
	 * @param string $to   Its copy.
	 */
	public static function rights( $from, $to ) {
		$all = array( '' => -1 ) + (array) self::files( $from );
		foreach ( array_reverse( array_keys( $all ) ) as $name ) { // A folder after everything in it.
			$x = $from . '/' . $name;
			self::set( $to . '/' . $name, fileperms( $x ) & 0777, (int) filemtime( $x ) );
		}
	}

	/**
	 * Rights and time of one file or folder.
	 *
	 * @param string $path Path.
	 * @param int    $mode Rights.
	 * @param int    $time Time.
	 */
	private static function set( $path, $mode, $time ) {
		$mode && @chmod( $path, $mode ); // phpcs:ignore WordPress
		$time && @touch( $path, $time ); // phpcs:ignore WordPress
	}

	/**
	 * Write the next file of a pack, and read it back. When PHP is killed, the same file is made again.
	 *
	 * @param string $dir    Folder.
	 * @param string $target Start of the names of the files.
	 * @param int    $part   Number of the file to make, from 0.
	 * @return int|string Next number, 0 = the pack is ready. Text = why not.
	 */
	public static function make( $dir, $target, $part ) {
		$all = self::files( $dir );
		if ( ! $all ) {
			return 'its folder cannot be read';
		}
		$parts = self::split( $all );
		$file  = $target . '-' . $part . '.tar.gz';
		$out   = @gzopen( $file, 'wb6' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- the result says it.
		if ( ! $out ) {
			return 'the copy cannot be written';
		}
		$want = array();
		$ok   = true;
		foreach ( $parts[ $part ] as $name ) {
			$want[ $name ] = self::write( $out, $dir, $name, $all[ $name ] );
			$ok            = $ok && false !== $want[ $name ];
			if ( ! $ok ) {
				break;
			}
		}
		$ok = $ok && 1024 === gzwrite( $out, str_repeat( "\0", 1024 ) );
		$ok = gzclose( $out ) && $ok;
		if ( ! $ok || self::read( $file ) !== $want ) {
			@unlink( $file ); // phpcs:ignore WordPress
			return 'the copy is not complete, the disk can be full';
		}
		return isset( $parts[ $part + 1 ] ) ? $part + 1 : 0;
	}

	/**
	 * Which files go into which file of the pack.
	 *
	 * @param array $all From files().
	 * @return array Lists of names.
	 */
	private static function split( $all ) {
		$out  = array( array() );
		$size = 0;
		foreach ( $all as $name => $bytes ) {
			$n = count( $out ) - 1;
			if ( $out[ $n ] && ( $size + $bytes > self::PART || count( $out[ $n ] ) >= self::FILES ) ) {
				$out[ ++$n ] = array();
				$size        = 0;
			}
			$out[ $n ][] = (string) $name;
			$size       += max( 0, $bytes );
		}
		return $out;
	}

	/**
	 * One file or folder.
	 *
	 * @param resource $out  Pack.
	 * @param string   $dir  Folder.
	 * @param string   $name Path below it.
	 * @param int      $size Size, -1 = a folder.
	 * @return string|false Checksum of what was written.
	 */
	private static function write( $out, $dir, $name, $size ) {
		$path = $dir . '/' . $name;
		$mode = fileperms( $path ) & 0777;
		if ( strlen( $name ) > 99 ) {
			// Long names have an entry of their own before them, as GNU tar does it.
			$long = $name . "\0";
			$ok   = self::put( $out, self::head( '././@LongLink', strlen( $long ), 0, 0, 'L' ) . self::full( $long ) );
			if ( ! $ok ) {
				return false;
			}
		}
		if ( ! self::put( $out, self::head( substr( $name, 0, 99 ), max( 0, $size ), $mode, (int) filemtime( $path ), $size < 0 ? '5' : '0' ) ) ) {
			return false;
		}
		if ( $size < 0 ) {
			return 'folder';
		}
		$in = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $in ) {
			return false;
		}
		$h    = hash_init( 'md5' );
		$left = $size;
		while ( $left > 0 ) {
			$text = fread( $in, min( self::READ, $left ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( false === $text || '' === $text || ! self::put( $out, $text ) ) {
				fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				return false;
			}
			hash_update( $h, $text );
			$left -= strlen( $text );
		}
		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$rest = $size % 512 ? 512 - $size % 512 : 0;
		return ! $rest || self::put( $out, str_repeat( "\0", $rest ) ) ? hash_final( $h ) : false;
	}

	/**
	 * Write all of it, or say no.
	 *
	 * @param resource $out  Pack.
	 * @param string   $text Text.
	 * @return bool
	 */
	private static function put( $out, $text ) {
		return strlen( $text ) === @gzwrite( $out, $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- the result says it.
	}

	/**
	 * Fill up to whole blocks.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function full( $text ) {
		return str_pad( $text, (int) ceil( strlen( $text ) / 512 ) * 512, "\0" );
	}

	/**
	 * Head of an entry.
	 *
	 * @param string $name Name.
	 * @param int    $size Size.
	 * @param int    $mode Rights.
	 * @param int    $time Time.
	 * @param string $type 0 = file, 5 = folder, L = long name.
	 * @return string
	 */
	private static function head( $name, $size, $mode, $time, $type ) {
		$head = pack( 'a100a8a8a8a12a12A8a1a100a6a2a32a32a8a8a155a12', $name, sprintf( '%07o', $mode ), '0000000', '0000000', sprintf( '%011o', $size ), sprintf( '%011o', $time ), '', $type, '', 'ustar', '00', '', '', '', '', '', '' );
		$sum  = array_sum( unpack( 'C*', $head ) );
		return substr_replace( $head, sprintf( "%06o\0 ", $sum ), 148, 8 );
	}

	/**
	 * Read a file of a pack, and write its content into a folder when there is one.
	 *
	 * @param string $file    File.
	 * @param string $dir     Folder, empty = only read.
	 * @param array  $folders Gets the folders: path => rights, time. They are set when everything is in them.
	 * @return array|null Path => checksum. Null = it is damaged, or the folder cannot be written.
	 */
	public static function read( $file, $dir = '', &$folders = array() ) {
		$in = is_file( $file ) ? @gzopen( $file, 'rb' ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors -- the result says it.
		if ( ! $in ) {
			return null;
		}
		$out  = array();
		$long = '';
		$end  = false;
		while ( ! $end ) {
			$head = self::get( $in, 512 );
			if ( null === $head ) {
				break; // No end: damaged.
			}
			if ( '' === trim( $head, "\0" ) ) {
				$end = true;
				break;
			}
			$x = unpack( 'a100name/a8mode/a16/a12size/a12time/a8sum/a1type', $head );
			if ( octdec( trim( $x['sum'] ) ) !== array_sum( unpack( 'C*', substr_replace( $head, '        ', 148, 8 ) ) ) ) {
				break;
			}
			$size = (int) octdec( trim( $x['size'], "\0 " ) );
			if ( 'L' === $x['type'] ) {
				$long = rtrim( (string) self::get( $in, (int) ceil( $size / 512 ) * 512 ), "\0" );
				continue;
			}
			$name = '' !== $long ? $long : rtrim( $x['name'], "\0" );
			$long = '';
			if ( '' === $name || '/' === $name[0] || preg_match( '~(^|/)\.\.(/|$)~', $name ) ) {
				break;
			}
			$mode = octdec( trim( $x['mode'], "\0 " ) ) & 0777;
			$time = (int) octdec( trim( $x['time'], "\0 " ) );
			$sum  = '5' === $x['type'] ? self::folder( $dir, $name ) : self::one( $in, $size, $dir, $name, $mode ? $mode : 0644, $time );
			if ( null === $sum ) {
				break;
			}
			if ( '5' === $x['type'] ) {
				$folders[ $name ] = array( $mode, $time );
			}
			$out[ $name ] = $sum;
		}
		gzclose( $in );
		return $end ? $out : null;
	}

	/**
	 * Make a folder.
	 *
	 * @param string $dir  Where, empty = nowhere.
	 * @param string $name Path below it.
	 * @return string|null
	 */
	private static function folder( $dir, $name ) {
		return '' === $dir || is_dir( $dir . '/' . $name ) || @mkdir( $dir . '/' . $name, 0755, true ) ? 'folder' : null; // phpcs:ignore WordPress
	}

	/**
	 * Read one file, and write it.
	 *
	 * @param resource $in   Pack.
	 * @param int      $size Size.
	 * @param string   $dir  Where, empty = nowhere.
	 * @param string   $name Path below it.
	 * @param int      $mode Rights.
	 * @param int      $time Time.
	 * @return string|null Checksum.
	 */
	private static function one( $in, $size, $dir, $name, $mode, $time ) {
		$to = null;
		if ( '' !== $dir ) {
			$to = is_dir( dirname( $dir . '/' . $name ) ) ? @fopen( $dir . '/' . $name, 'wb' ) : false; // phpcs:ignore WordPress
			if ( ! $to ) {
				return null;
			}
		}
		$h  = hash_init( 'md5' );
		$ok = true;
		for ( $left = $size; $ok && $left > 0; $left -= strlen( $text ) ) {
			$text = (string) self::get( $in, min( self::READ, $left ) );
			$ok   = '' !== $text && ( ! $to || strlen( $text ) === @fwrite( $to, $text ) ); // phpcs:ignore WordPress
			hash_update( $h, $text );
		}
		if ( $to ) {
			$ok = fclose( $to ) && $ok; // phpcs:ignore WordPress.WP.AlternativeFunctions
			self::set( $dir . '/' . $name, $mode, $time );
		}
		$ok = $ok && ( 0 === $size % 512 || null !== self::get( $in, 512 - $size % 512 ) );
		return $ok ? hash_final( $h ) : null;
	}

	/**
	 * Exactly so many bytes.
	 *
	 * @param resource $in    Pack.
	 * @param int      $bytes Bytes.
	 * @return string|null
	 */
	private static function get( $in, $bytes ) {
		$text = '';
		while ( strlen( $text ) < $bytes ) {
			$more = @gzread( $in, $bytes - strlen( $text ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- the result says it.
			if ( false === $more || '' === $more ) {
				return null;
			}
			$text .= $more;
		}
		return $text;
	}

	/**
	 * Files of a pack, in order.
	 *
	 * @param string $target Start of the names.
	 * @return array
	 */
	public static function parts( $target ) {
		$out = array();
		for ( $n = 0; is_file( $target . '-' . $n . '.tar.gz' ); $n++ ) {
			$out[] = $target . '-' . $n . '.tar.gz';
		}
		return $out;
	}

	/**
	 * Unpack all files of a pack into a new folder and compare it.
	 *
	 * @param string $target Start of the names.
	 * @param string $dir    New folder.
	 * @param string $sum    Checksum of the folder that was packed, see sum().
	 * @return bool
	 */
	public static function open( $target, $dir, $sum ) {
		if ( file_exists( $dir ) || ! @mkdir( $dir, 0755, true ) ) { // phpcs:ignore WordPress
			return false;
		}
		$folders = array();
		foreach ( self::parts( $target ) as $file ) {
			if ( null === self::read( $file, $dir, $folders ) ) {
				return false;
			}
		}
		foreach ( array_reverse( $folders, true ) as $name => list( $mode, $time ) ) {
			self::set( $dir . '/' . $name, $mode, $time );
		}
		return '' !== $sum && hash_equals( $sum, self::sum( $dir ) );
	}

	/**
	 * Delete a folder of GuardNgin with everything in it. Links in it are taken away, not followed.
	 *
	 * @param string $dir Folder.
	 * @return bool Is it gone?
	 */
	public static function clear( $dir ) {
		if ( is_link( $dir ) || is_file( $dir ) ) {
			return @unlink( $dir ); // phpcs:ignore WordPress
		}
		foreach ( is_dir( $dir ) ? array_diff( (array) @scandir( $dir ), array( '.', '..' ) ) : array() as $name ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			self::clear( $dir . '/' . $name );
		}
		return ! is_dir( $dir ) || @rmdir( $dir ); // phpcs:ignore WordPress
	}
}
