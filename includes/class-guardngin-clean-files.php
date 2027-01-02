<?php
/**
 * Folders that a clean-up takes away: read them in portions for the copy, move them aside, build them again, delete them.
 *
 * A link is never followed, and a folder with a link in it is not touched.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Clean_Files
 */
class GuardNgin_Clean_Files {

	/** More files or bytes than this are not copied. lane cache-only: W3 Total Cache alone has 6,000 files and folders and 61 MB. */
	const MOST = 8000;
	const SIZE = 100 * MB_IN_BYTES;

	/**
	 * Lane 156: a file that a server could run has another name as long as it lies in place(). The .htaccess there is only for Apache and
	 * LiteSpeed. The new name has no dot, because some servers run name.php.old too: index.php is gn-off-index%2Ephp.
	 */
	const SHUT = 'gn-off-';
	const RUNS = '~\.(?:php|pht|phar|cgi|fcgi|pl|py|rb|sh|asp|jsp)\w*(?:\.|$)|^\.(?:htaccess|user\.ini)$~i';

	/**
	 * A folder for things on their way, beside GuardNgin's other data. Nobody can open what is in it.
	 *
	 * @return string Empty = it cannot be made.
	 */
	public static function place() {
		$dir = WP_CONTENT_DIR . '/guardngin';
		if ( ! wp_mkdir_p( $dir ) || is_link( $dir ) ) {
			return '';
		}
		$dir .= '/clean';
		if ( ! wp_mkdir_p( $dir ) || is_link( $dir ) ) {
			return '';
		}
		$file = $dir . '/.htaccess';
		if ( ! is_file( $file ) ) {
			@file_put_contents( $file, "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
		}
		return $dir;
	}

	/**
	 * Lane 156: is this path in place()? There the real names stand behind shut().
	 *
	 * @param string $dir Path.
	 * @return bool
	 */
	private static function is_aside( $dir ) {
		return 0 === strpos( $dir, WP_CONTENT_DIR . '/guardngin/clean/' );
	}

	/**
	 * Lane 156: the other name of a file, and back.
	 *
	 * @param string $name Name.
	 * @return string The same one when no server runs it.
	 */
	private static function closed( $name ) {
		return preg_match( self::RUNS, $name ) ? self::SHUT . strtr( $name, array( '%' => '%25', '.' => '%2E' ) ) : $name;
	}

	/**
	 * See closed().
	 *
	 * @param string $name Name on the disk.
	 * @return string The real one.
	 */
	private static function opened( $name ) {
		return 0 === strpos( $name, self::SHUT ) ? strtr( substr( $name, strlen( self::SHUT ) ), array( '%25' => '%', '%2E' => '.' ) ) : $name;
	}

	/**
	 * Lane 156: where is a file of a folder now?
	 *
	 * @param string $dir  Folder, or one file.
	 * @param string $path Path in it, with its real name.
	 * @return string
	 */
	private static function at( $dir, $path ) {
		$full = '' === $path ? $dir : $dir . '/' . rtrim( $path, '/' );
		if ( '' === $path || ! self::is_aside( $dir ) || '/' === substr( $path, -1 ) ) {
			return $full;
		}
		$shut = dirname( $full ) . '/' . self::closed( basename( $full ) );
		return file_exists( $shut ) ? $shut : $full;
	}

	/**
	 * Lane 156: give every file in a folder that is moved aside its other name, see SHUT. Can be stopped at any file and begins again.
	 *
	 * @param string $dir Folder in place(), or a file there.
	 * @return bool|null True = all of them have it. False = the server does not let GuardNgin. Null = the time of this request is up.
	 */
	public static function shut( $dir ) {
		return self::names( $dir, 'closed' );
	}

	/**
	 * Lane 156: the real names again, right before the folder goes back.
	 *
	 * @param string $dir Folder in place(), or a file there.
	 * @return bool|null See shut().
	 */
	public static function open( $dir ) {
		return self::names( $dir, 'opened' );
	}

	/**
	 * See shut() and open().
	 *
	 * @param string $dir Folder in place().
	 * @param string $how closed or opened.
	 * @return bool|null
	 */
	private static function names( $dir, $how ) {
		if ( ! self::is_aside( $dir ) || is_link( $dir ) ) {
			return false;
		}
		if ( ! is_dir( $dir ) ) {
			return true; // One file: in place() it has no name that a server runs.
		}
		$names = is_readable( $dir ) ? scandir( $dir ) : false;
		if ( ! is_array( $names ) ) {
			return false;
		}
		foreach ( array_diff( $names, array( '.', '..' ) ) as $name ) {
			$name = (string) $name;
			$full = $dir . '/' . $name;
			if ( is_link( $full ) ) {
				return false;
			}
			if ( is_dir( $full ) ) {
				$is = self::names( $full, $how );
				if ( true !== $is ) {
					return $is;
				}
				continue;
			}
			$new = 0 === strpos( $name, self::SHUT ) && 'closed' === $how ? $name : call_user_func( array( __CLASS__, $how ), $name );
			if ( $new === $name ) {
				continue;
			}
			if ( file_exists( $dir . '/' . $new ) || ! @rename( $full, $dir . '/' . $new ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
				return false;
			}
			if ( ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		return true;
	}

	/** Take that folder away when nothing is in it any more. */
	public static function leave() {
		$dir = WP_CONTENT_DIR . '/guardngin/clean';
		if ( is_dir( $dir ) && ! is_link( $dir ) && ! array_diff( (array) scandir( $dir ), array( '.', '..', '.htaccess' ) ) ) {
			@unlink( $dir . '/.htaccess' ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
			@rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
		}
	}

	/**
	 * Everything in a folder, a folder before its content, in a fixed order.
	 *
	 * @param string $dir  Folder, or one file.
	 * @param string $rule Names of files that may be in it, see GuardNgin_Clean_List. Empty = every name.
	 * @return array|string Path => is it a folder? The folder itself is ''. As text: why it is not touched.
	 */
	public static function paths( $dir, $rule = '' ) {
		if ( is_link( $dir ) ) {
			return 'it is a link to another place';
		}
		if ( is_file( $dir ) ) {
			return is_readable( $dir ) ? array( '' => false ) : 'GuardNgin may not read it';
		}
		$out   = array( '' => true );
		$todo  = array( '' );
		$size  = 0;
		$aside = self::is_aside( $dir ); // lane 156
		while ( $todo ) {
			$in    = array_shift( $todo );
			$names = is_readable( $dir . '/' . $in ) ? scandir( $dir . '/' . $in ) : false;
			if ( ! is_array( $names ) ) {
				return 'GuardNgin may not read all of it';
			}
			if ( 0700 !== ( fileperms( $dir . '/' . $in ) & 0700 ) ) {
				return 'a folder in it is locked against changes'; // fill() could not make it again as it was.
			}
			foreach ( array_diff( $names, array( '.', '..' ) ) as $name ) {
				$name = (string) $name;
				$full = $dir . '/' . $in . $name;
				$path = $in . ( $aside && ! is_dir( $full ) ? self::opened( $name ) : $name ); // lane 156
				if ( isset( $out[ $path ] ) || ( ! $aside && 0 === strpos( $name, self::SHUT ) ) ) {
					return 'there is a file in it with a name that GuardNgin needs itself';
				}
				if ( is_link( $full ) ) {
					return 'there is a link to another place in it';
				}
				if ( is_dir( $full ) ) {
					$out[ $path . '/' ] = true;
					$todo[]             = $path . '/';
				} elseif ( ! is_file( $full ) || ! is_readable( $full ) ) {
					return 'GuardNgin may not read all of it';
				} elseif ( $rule && ! GuardNgin_Clean_List::fits( $rule, $path ) ) {
					return 'there is a file in it that this plugin does not write';
				} else {
					$out[ $path ] = false;
					$size        += (int) filesize( $full );
				}
				if ( count( $out ) > self::MOST || $size > self::SIZE ) {
					return 'it is very large';
				}
			}
		}
		ksort( $out, SORT_STRING );
		return $out;
	}

	/**
	 * When was a file in it written the last time? Not the time of a folder: that one is new after Undo.
	 *
	 * @param string $dir Folder, or one file.
	 * @param array  $all See paths().
	 * @return int 0 = nobody knows.
	 */
	public static function written( $dir, $all ) {
		$last = 0;
		foreach ( $all as $path => $is_dir ) {
			$last = $is_dir ? $last : max( $last, (int) filemtime( self::at( $dir, (string) $path ) ) );
		}
		return $last;
	}

	/**
	 * Read one part of a folder.
	 *
	 * @param string   $dir   Folder, or one file.
	 * @param array    $after Place: path, and how far in it. Empty = from the start.
	 * @param int|null $n     So many entries. Null = as many as fit into one part.
	 * @return array|string n, last, raw, sum, more. As text: the reason.
	 */
	public static function portion( $dir, $after = array(), $n = null ) {
		$all = self::paths( $dir );
		if ( is_string( $all ) ) {
			return $all;
		}
		$out  = array();
		$last = $after;
		$size = 0;
		$more = false;
		foreach ( $all as $path => $is_dir ) {
			$path = (string) $path;
			if ( $after && ( strcmp( $path, $after[0] ) < 0 || ( $path === $after[0] && -1 === $after[1] ) ) ) {
				continue;
			}
			$at   = $after && $path === $after[0] ? $after[1] : 0;
			$full = self::at( $dir, $path ); // lane 156
			clearstatcache( true, $full );
			$mode = fileperms( $full ) & 0777;
			do {
				if ( null === $n ? $size >= GuardNgin_Clean_Copy::PIECE || count( $out ) >= 500 : count( $out ) >= $n ) {
					$more = true;
					break 2;
				}
				if ( $is_dir ) {
					$out[] = array( $path, $mode );
					$at    = -1;
				} else {
					$whole = (int) filesize( $full );
					$text  = (string) file_get_contents( $full, false, null, $at, GuardNgin_Clean_Copy::PIECE ); // phpcs:ignore WordPress.WP.AlternativeFunctions
					if ( strlen( $text ) !== min( GuardNgin_Clean_Copy::PIECE, $whole - $at ) ) {
						return 'one of its files could not be read, or it is changing now';
					}
					$out[] = array( $path, $mode, (int) filemtime( $full ), $whole, $at, $text );
					$size += strlen( $text ) + 100;
					$at   += strlen( $text );
					$at    = $at >= $whole ? -1 : $at;
				}
				$last = array( $path, $at );
			} while ( -1 !== $at );
		}
		$raw = serialize( $out ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- only lists, numbers and text.
		return array( 'n' => count( $out ), 'last' => $last, 'raw' => $raw, 'sum' => hash( 'sha256', $raw ), 'more' => $more );
	}

	/**
	 * Write one part into a new folder. The same part can be written twice.
	 *
	 * @param string $dir New folder, or file.
	 * @param string $raw Part, see portion().
	 * @return bool
	 */
	public static function fill( $dir, $raw ) {
		$all    = unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$rights = static function ( $path, $mode ) {
			@chmod( $path, $mode ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
		};
		foreach ( is_array( $all ) ? $all : array( null ) as $one ) {
			$path = isset( $one[0] ) ? $one[0] : '..';
			if ( preg_match( '~(?:^|/)\.\.(?:/|$)|\0~', $path ) ) {
				return false;
			}
			$full = '' === $path ? $dir : $dir . '/' . rtrim( $path, '/' );
			if ( 2 === count( $one ) ) {
				if ( ! is_dir( $full ) && ! @mkdir( $full, 0755 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
					return false;
				}
				// Never less than what GuardNgin needs to go on writing in it. One with less is never copied, see paths().
				$rights( $full, $one[1] | 0700 );
				continue;
			}
			if ( '' !== $path && self::is_aside( $dir ) ) {
				$full = dirname( $full ) . '/' . self::closed( basename( $full ) ); // lane 156: also while it is built for Undo.
			}
			is_file( $full ) && $rights( $full, $one[1] | 0200 ); // Its first part can have made it read-only.
			$h = @fopen( $full, 'c+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
			if ( ! $h ) {
				return false;
			}
			$ok = 0 === fseek( $h, $one[4] ) && strlen( $one[5] ) === fwrite( $h, $one[5] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$ok = $ok && ( $one[4] + strlen( $one[5] ) < $one[3] || ftruncate( $h, $one[3] ) );
			fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( ! $ok ) {
				return false;
			}
			$rights( $full, $one[1] );
			@touch( $full, $one[2] ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
		}
		return is_array( $all );
	}

	/**
	 * Delete a folder that GuardNgin has moved aside or was building.
	 *
	 * @param string $dir Folder in place(), or a file there.
	 * @return bool Is it gone? False = the time of this request is up, or something cannot be deleted.
	 */
	public static function delete( $dir ) {
		$place = WP_CONTENT_DIR . '/guardngin/clean/';
		if ( 0 !== strpos( $dir, $place ) || is_link( $dir ) || strlen( $dir ) <= strlen( $place ) || false !== strpos( $dir, '..' ) ) {
			return false;
		}
		if ( is_file( $dir ) ) {
			return @unlink( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
		}
		if ( ! is_dir( $dir ) ) {
			return true;
		}
		@chmod( $dir, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
		foreach ( array_diff( (array) scandir( $dir ), array( '.', '..' ) ) as $name ) {
			$full = $dir . '/' . $name;
			if ( ! GuardNgin_Job::more() ) {
				return false;
			}
			if ( is_dir( $full ) && ! is_link( $full ) ) {
				if ( ! self::delete( $full ) ) {
					return false;
				}
			} elseif ( ! @unlink( $full ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
				return false;
			}
		}
		return @rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
	}

	/**
	 * Move a folder. In one step: it is at the old place or at the new one, never in between.
	 *
	 * @param string $from Folder.
	 * @param string $to   New place, where nothing is.
	 * @return bool Is it there now? Also when it was moved before.
	 */
	public static function move( $from, $to ) {
		clearstatcache();
		if ( ! file_exists( $from ) ) {
			return file_exists( $to );
		}
		return ! file_exists( $to ) && ! is_link( $from ) && wp_is_writable( dirname( $from ) ) && @rename( $from, $to ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
	}
}
