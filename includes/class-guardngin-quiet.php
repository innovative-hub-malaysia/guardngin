<?php
/**
 * GuardNgin works along in the request of a visitor: it logs an email, notes a change, puts a new picture in the queue.
 * When that goes wrong, the visitor must not notice. One printed error in the answer of a form, and the form hangs.
 *
 * So nothing is printed and nothing is thrown. What went wrong is in the error log of the server. Errors of other plugins
 * stay as they are.
 *
 * Not for work that must stop when it fails, such as the check of the signature of an update.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Quiet
 */
class GuardNgin_Quiet {

	/**
	 * Do a piece of work of GuardNgin itself.
	 *
	 * @param callable $do   Work.
	 * @param mixed    $else What to give back when the work stops half-way.
	 * @return mixed What the work gives back.
	 */
	public static function run( callable $do, $else = null ) {
		global $wpdb;
		$db    = is_object( $wpdb ) && method_exists( $wpdb, 'hide_errors' ) ? $wpdb : null;
		$show  = $db ? $db->hide_errors() : false; // Not suppress_errors(): that keeps the error out of the log too.
		$error = $db ? $db->last_error : '';
		$other = null;
		$other = set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- put back below.
			static function ( $no, $text, $file = '', $line = 0, ...$more ) use ( &$other ) {
				if ( ( error_reporting() & $no ) && 0 === strpos( $file, dirname( __DIR__ ) . DIRECTORY_SEPARATOR ) ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions, WordPress.PHP.DiscouragedPHPFunctions
					self::log( $text, $file, $line );
					return true;
				}
				return $other ? $other( $no, $text, $file, $line, ...$more ) : false;
			}
		);
		try {
			return $do();
		} catch ( Throwable $e ) {
			self::log( get_class( $e ) . ': ' . $e->getMessage(), $e->getFile(), $e->getLine() );
			return $else;
		} finally {
			restore_error_handler();
			if ( $db ) {
				$db->show_errors( $show );
				$db->last_error = $error;
			}
		}
	}

	/**
	 * The same for a hook. A filter gives its value back unchanged when the work stops half-way.
	 *
	 * @param callable $do Function for the hook.
	 * @return callable
	 */
	public static function hook( callable $do ) {
		return static function ( ...$args ) use ( $do ) {
			return self::run(
				static function () use ( $do, $args ) {
					return $do( ...$args );
				},
				isset( $args[0] ) ? $args[0] : null
			);
		};
	}

	/**
	 * Write an error into the log of the server, when it has one.
	 *
	 * @param string $text Error.
	 * @param string $file File.
	 * @param int    $line Line.
	 */
	public static function log( $text, $file, $line ) {
		if ( ini_get( 'log_errors' ) ) {
			error_log( "GuardNgin: $text in $file on line $line" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}
	}
}
