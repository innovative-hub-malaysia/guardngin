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
	 * Was GuardNgin switched off or deleted in this request?
	 *
	 * @var bool
	 */
	private static $over = false;

	/**
	 * Switched off or deleted in this request: the hooks are still there, but nothing is written or loaded any more. Else
	 * options come back after uninstall.php, and files are asked for that are gone.
	 *
	 * @param bool|null $is New value.
	 * @return bool
	 */
	public static function over( $is = null ) {
		self::$over = null === $is ? self::$over : (bool) $is;
		return self::$over;
	}

	/**
	 * Load a class late. Its file can be gone: GuardNgin was deleted, or its update is half done. PHP would stop there, and
	 * nothing can catch that.
	 *
	 * @param string $name Last part of the file name, one word.
	 * @return bool Is it there?
	 */
	public static function load( $name ) {
		if ( ! class_exists( 'GuardNgin_' . ucfirst( $name ), false ) ) {
			$file = __DIR__ . '/class-guardngin-' . $name . '.php';
			if ( ! is_file( $file ) ) {
				return false;
			}
			require_once $file;
		}
		return true;
	}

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
				if ( ( error_reporting() & $no ) && self::is_ours( $file ) ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions, WordPress.PHP.DiscouragedPHPFunctions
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
	 * Does an error come from GuardNgin? From its files, or from a file of WordPress that GuardNgin has called. When another
	 * plugin is in between, such as on a hook, it is the error of that plugin.
	 *
	 * @param string $file File with the error.
	 * @return bool
	 */
	private static function is_ours( $file ) {
		// Without the first one, which is the handler itself.
		$files = array_merge( array( $file ), array_column( array_slice( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ), 1 ), 'file' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		$core  = array();
		foreach ( array_unique( array( ABSPATH, rtrim( (string) realpath( ABSPATH ), '/' ) . '/' ) ) as $dir ) {
			$core[] = $dir . WPINC . '/';
			$core[] = $dir . 'wp-admin/';
		}
		foreach ( $files as $one ) {
			foreach ( $core as $dir ) {
				if ( 0 === strpos( $one, $dir ) ) {
					continue 2;
				}
			}
			return 0 === strpos( $one, dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
		}
		return false;
	}

	/**
	 * The same for a hook. A filter gives its value back unchanged when the work stops half-way.
	 *
	 * @param callable $do Function for the hook.
	 * @return callable
	 */
	public static function hook( callable $do ) {
		return static function ( ...$args ) use ( $do ) {
			if ( self::$over ) {
				return isset( $args[0] ) ? $args[0] : null;
			}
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
		if ( ! class_exists( 'GuardNgin_Sight', false ) ) {
			return; // It is loaded right after this class: only when an update of GuardNgin is half done, its file is not there.
		}
		// A server can switch both functions off. Then PHP 8 would stop here, and this runs in the request of a visitor.
		GuardNgin_Sight::aside(
			static function () use ( $text, $file, $line ) {
				$on = GuardNgin_Sight::ask( 'ini_get', 'log_errors' );
				if ( null === $on || $on ) {
					GuardNgin_Sight::ask( 'error_log', "GuardNgin: $text in $file on line $line" );
				}
			}
		);
	}
}
