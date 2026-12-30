<?php
/**
 * One check at a time. The lock is one row in the options table, written so that only one process can win.
 *
 * It has an end time: a process that was killed cannot block the checks for ever.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Lock
 */
class GuardNgin_Lock {

	const NAME    = 'guardngin_lock';
	const SECONDS = 90;

	/**
	 * Try to get the lock.
	 *
	 * @return string Value to give back, or empty when another process has it.
	 */
	public static function take() {
		global $wpdb;
		$mine = ( time() + self::SECONDS ) . '|' . wp_generate_password( 20, false );
		if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::NAME, $mine ) ) ) {
			return self::shutdown( $mine );
		}
		$old = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", self::NAME ) );
		if ( (int) $old >= time() ) {
			return '';
		}
		// Expired. The old value in the condition lets only one process take it over.
		return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->options SET option_value = %s WHERE option_name = %s AND option_value = %s", $mine, self::NAME, $old ) ) ? self::shutdown( $mine ) : '';
	}

	/**
	 * Give the lock back. Does nothing when another process took it over.
	 *
	 * @param string $mine Value of take().
	 */
	public static function give( $mine ) {
		global $wpdb;
		if ( $mine ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name = %s AND option_value = %s", self::NAME, $mine ) );
		}
	}

	/**
	 * Give it back too when PHP stops with an error.
	 *
	 * @param string $mine Value.
	 * @return string The same value.
	 */
	private static function shutdown( $mine ) {
		register_shutdown_function( array( __CLASS__, 'give' ), $mine );
		return $mine;
	}

	/**
	 * Read an option again from the database: another process may have changed it.
	 *
	 * @param string $name Option.
	 * @param mixed  $none Value when it does not exist.
	 * @return mixed
	 */
	public static function fresh( $name, $none = false ) {
		wp_cache_delete( $name, 'options' );
		$not = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $not ) && isset( $not[ $name ] ) ) {
			unset( $not[ $name ] );
			wp_cache_set( 'notoptions', $not, 'options' );
		}
		return get_option( $name, $none );
	}
}
