<?php
/**
 * A note of GuardNgin in the database that it acts on later: it writes files from it, or deletes a plugin because of it.
 *
 * Whoever can only write into the database must not be able to write such a note. So it has a seal with the secret of wp-config.php, and
 * without a good seal nobody reads it.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Sealed
 */
class GuardNgin_Sealed {

	/** Name of the seal in the note. */
	const SEAL = 'seal';

	/**
	 * The note with its seal. The seal is good for this option on this website only.
	 *
	 * @param string $name  Option.
	 * @param array  $value Note.
	 * @return array
	 */
	public static function sealed( $name, $value ) {
		unset( $value[ self::SEAL ] );
		return $value + array( self::SEAL => GuardNgin_Watch::seal( 'note|' . $name . '|' . serialize( $value ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- never read back.
	}

	/**
	 * Keep a note.
	 *
	 * @param string $name     Option.
	 * @param array  $value    Note.
	 * @param bool   $autoload Is it needed in every request?
	 * @return bool Is it saved, and will read() take it?
	 */
	public static function put( $name, $value, $autoload = false ) {
		unset( $value[ self::SEAL ] );
		update_option( $name, self::sealed( $name, $value ), $autoload );
		return $value === self::read( $name, true );
	}

	/**
	 * Read a note.
	 *
	 * @param string $name  Option.
	 * @param bool   $fresh From the database itself.
	 * @return array Without the seal. Empty = there is none, or GuardNgin did not write it.
	 */
	public static function read( $name, $fresh = false ) {
		$is = self::raw( $name, $fresh );
		if ( ! $is || ! self::is_good( $name, $is ) ) {
			return array();
		}
		unset( $is[ self::SEAL ] );
		return $is;
	}

	/**
	 * Is there a note that GuardNgin did not write?
	 *
	 * @param string $name Option.
	 * @return bool
	 */
	public static function is_strange( $name ) {
		$is = self::raw( $name, false );
		return $is && ! self::is_good( $name, $is );
	}

	/**
	 * What is in the database.
	 *
	 * @param string $name  Option.
	 * @param bool   $fresh From the database itself.
	 * @return array
	 */
	private static function raw( $name, $fresh ) {
		$is = $fresh ? GuardNgin_Lock::fresh( $name ) : get_option( $name );
		return is_array( $is ) ? $is : array();
	}

	/**
	 * Is the seal good?
	 *
	 * @param string $name Option.
	 * @param array  $is   Note with its seal.
	 * @return bool
	 */
	private static function is_good( $name, $is ) {
		return isset( $is[ self::SEAL ] ) && is_string( $is[ self::SEAL ] ) && hash_equals( self::sealed( $name, $is )[ self::SEAL ], $is[ self::SEAL ] );
	}
}
