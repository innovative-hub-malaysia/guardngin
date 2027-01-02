<?php
/**
 * Copies of small files, made before GuardNgin deletes them. They are in the database and not on the server: nobody can open
 * them from outside, and the next backup of the database has them too.
 *
 * One option for each copy, never loaded at the start of WordPress. A copy counts only after it was read back from the
 * database, unpacked and compared.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

// Loaded late: in the request that updates GuardNgin itself, the version of before has started and does not know it.
require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Copies
 */
class GuardNgin_Copies {

	/** Option: key => name, size, sum, made. Written before the copy itself, so no copy is ever forgotten. */
	const OPTION = 'guardngin_copies';

	/** Start of the name of each copy. After it comes its key. */
	const DATA = 'guardngin_copy_';

	/** Largest file, and the most that it may have packed. */
	const RAW    = 5 * MB_IN_BYTES;
	const PACKED = MB_IN_BYTES;

	/** Copies at the same time, and how long they stay. */
	const MOST = 20;
	const KEEP = 30 * DAY_IN_SECONDS;

	/**
	 * What is kept.
	 *
	 * @return array Key => name, size, sum, made.
	 */
	public static function all() {
		$all = GuardNgin_Lock::fresh( self::OPTION );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Is there a place for so many more?
	 *
	 * @return int
	 */
	public static function free() {
		return max( 0, self::MOST - count( self::all() ) );
	}

	/**
	 * Can this file have a copy? The file is packed in pieces and only counted.
	 *
	 * @param string $path File.
	 * @param int    $size Its size.
	 * @return string Empty = yes. large, gzip = PHP cannot pack, database = it takes only smaller pieces.
	 */
	public static function why_not( $path, $size ) {
		if ( ! function_exists( 'deflate_init' ) || ! function_exists( 'gzencode' ) || ! function_exists( 'gzdecode' ) ) {
			return 'gzip';
		}
		if ( $size > self::RAW ) {
			return 'large';
		}
		$zip    = deflate_init( ZLIB_ENCODING_GZIP, array( 'level' => 6 ) );
		$h      = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$packed = 0;
		while ( $h && ! feof( $h ) ) {
			$packed += strlen( deflate_add( $zip, (string) fread( $h, 256 * KB_IN_BYTES ), ZLIB_NO_FLUSH ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$packed += strlen( deflate_add( $zip, '', ZLIB_FINISH ) );
		$h && fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $h || $packed > self::PACKED ) {
			return 'large';
		}
		return self::takes( $packed ) ? '' : 'database';
	}

	/**
	 * Does the database take a question of this size? When it does not say, it is the old limit of MySQL.
	 *
	 * @param int $packed Bytes of the packed file.
	 * @return bool
	 */
	private static function takes( $packed ) {
		global $wpdb;
		$most = (int) $wpdb->get_var( 'SELECT @@max_allowed_packet' );
		return $packed * 4 / 3 + 64 * KB_IN_BYTES < ( $most ? $most : MB_IN_BYTES );
	}

	/**
	 * Is there memory for it? The file, its packed form as text, and the question to the database are there at the same time.
	 *
	 * @param int $size Bytes of the file.
	 * @return bool
	 */
	private static function has_memory( $size ) {
		wp_raise_memory_limit( 'admin' );
		return GuardNgin_Tools::bytes( (string) GuardNgin_Sight::ask( 'ini_get', 'memory_limit' ) ) - memory_get_usage( true ) > 2 * $size + 10 * MB_IN_BYTES;
	}

	/**
	 * Make a copy and prove it.
	 *
	 * @param string $name File, from the folder of WordPress.
	 * @param array  $was  size, sum, time and mode.
	 * @return string Its key. Empty = there is no proven copy.
	 */
	public static function save( $name, $was ) {
		$all = self::all();
		foreach ( $all as $key => $c ) {
			// PHP was killed after the copy and before the file went: the same copy is good.
			if ( $c['name'] === $name && $c['sum'] === $was['sum'] && self::proven( $key, $was ) ) {
				return $key;
			}
		}
		if ( count( $all ) >= self::MOST || ! self::has_memory( $was['size'] ) ) {
			return '';
		}
		$text = (string) file_get_contents( ABSPATH . $name, false, null, 0, self::RAW + 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( strlen( $text ) !== $was['size'] || hash( 'sha256', $text ) !== $was['sum'] ) {
			return '';
		}
		$text = (string) gzencode( $text, 6 );
		if ( ! $text || strlen( $text ) > self::PACKED ) {
			return '';
		}
		// As text: the column of the options is not made for bytes.
		$text        = base64_encode( $text ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$now         = time();
		$key         = substr( hash( 'sha256', $name . '|' . $was['sum'] . '|' . $now ), 0, 16 );
		$all[ $key ] = array( 'name' => $name, 'size' => $was['size'], 'sum' => $was['sum'], 'made' => $now );
		update_option( self::OPTION, $all, false );
		if ( ! isset( self::all()[ $key ] ) ) {
			return '';
		}
		GuardNgin_Quiet::run(
			static function () use ( $key, $all, $was, $text ) {
				return update_option( self::DATA . $key, $all[ $key ] + array( 'time' => $was['time'], 'mode' => $was['mode'], 'gzip' => $text ), false );
			}
		);
		unset( $text );
		if ( self::proven( $key, $was ) ) {
			return $key;
		}
		self::forget( array( $key ) );
		return '';
	}

	/**
	 * The door for deleting a file that GuardNgin has not made itself. First a copy of it that is proven, then the note of the caller, then a last
	 * look whether it is still the same file. The line in History is written by the caller, who knows why it went.
	 * A file whose whole content is known, and is ours, needs no copy: GuardNgin_Htaccess::put() with null deletes it.
	 *
	 * @param string   $name File, from the folder of WordPress.
	 * @param array    $was  size, sum, time, mode, as the caller has seen them. zip: a backup that has this file, proven by the caller. Then
	 *                       no copy is made here.
	 * @param callable $note Gets the key of the copy, and writes down what is needed to bring the file back. True = it is kept.
	 * @param callable $off  The file did not go: take the note away again.
	 * @return string Empty = it is gone, else why not.
	 */
	public static function delete( $name, $was, $note, $off ) {
		$path = ABSPATH . $name;
		$key  = '';
		if ( empty( $was['zip'] ) ) {
			$key = self::save( $name, $was );
			if ( ! $key ) {
				return 'its copy in the database could not be proven';
			}
		}
		if ( ! $note( $key ) ) {
			return 'the database did not keep the note about it';
		}
		clearstatcache( true, $path );
		// Not wp_delete_file(): a plugin can change the name there.
		$still = ! is_link( $path ) && is_file( $path ) && filesize( $path ) === $was['size'] && filemtime( $path ) === $was['time'];
		if ( ! $still || ! @unlink( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			$off();
			$key && self::forget( array( $key ) );
			return $still ? 'the server did not allow it' : 'it changes just now';
		}
		return '';
	}

	/**
	 * Does the database give this file back?
	 *
	 * @param string $key Key.
	 * @param array  $was size and sum.
	 * @return bool
	 */
	private static function proven( $key, $was ) {
		$c = self::load( $key );
		return $c && $c['size'] === $was['size'] && $c['sum'] === $was['sum'];
	}

	/**
	 * A copy, unpacked and compared with its own sum.
	 *
	 * @param string $key Key.
	 * @return array|null name, size, sum, made, time, mode, text.
	 */
	public static function load( $key ) {
		$c = GuardNgin_Lock::fresh( self::DATA . $key );
		wp_cache_delete( self::DATA . $key, 'options' ); // Large, and nobody asks for it again.
		if ( ! is_array( $c ) || ! isset( $c['name'], $c['size'], $c['sum'], $c['time'], $c['mode'], $c['gzip'] ) ) {
			return null;
		}
		$text = @gzdecode( (string) base64_decode( $c['gzip'], true ), self::RAW + 1 ); // phpcs:ignore WordPress.PHP
		unset( $c['gzip'] );
		return is_string( $text ) && strlen( $text ) === $c['size'] && hash( 'sha256', $text ) === $c['sum'] ? $c + array( 'text' => $text ) : null;
	}

	/**
	 * Delete copies. First the copy, then its line in the list: what is left is still known.
	 *
	 * @param array $keys Keys.
	 * @return array Names of the files whose copy is gone.
	 */
	public static function forget( $keys ) {
		$all  = self::all();
		$gone = array();
		foreach ( $keys as $key ) {
			delete_option( self::DATA . $key );
			if ( isset( $all[ $key ] ) && false === GuardNgin_Lock::fresh( self::DATA . $key ) ) {
				$gone[] = $all[ $key ]['name'];
				unset( $all[ $key ] );
			}
		}
		$all ? update_option( self::OPTION, $all, false ) : delete_option( self::OPTION );
		return $gone;
	}

	/**
	 * The time of some copies is over. At the end of each round.
	 *
	 * @param int|null $now Time.
	 */
	public static function expire( $now = null ) {
		$now = null === $now ? time() : $now;
		$old = array();
		foreach ( self::all() as $key => $c ) {
			if ( $c['made'] < $now - self::KEEP ) {
				$old[] = $key;
			}
		}
		$gone = $old ? self::forget( $old ) : array();
		if ( $gone ) {
			GuardNgin_Events::add( 'fix', 'known-files', 'info', 'Copies of deleted files were deleted after 30 days: ' . count( $gone ), array( 'ok' => true, 'by' => 'automatic', 'message' => 'Copies of ' . GuardNgin_Tools::join( $gone, 6 ) . '. Undo is not possible any more.' ) );
		}
	}
}
