<?php
/**
 * The fixes: small, safe, written down with the old value, and with undo where that is possible.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Fixes
 */
class GuardNgin_Fixes {

	const LOG = 'guardngin_fix_log';
	const MAX = 100;

	/**
	 * All fixes. auto = may run by itself (setting), undo = the old value can come back.
	 *
	 * @return array
	 */
	public static function all() {
		return array(
			'expired-transients' => array( 'title' => 'Delete expired temporary data', 'auto' => true, 'undo' => false ),
			'rocket-bloat'       => array( 'title' => 'Clear the page cache and the theme CSS files together', 'auto' => true, 'undo' => false ),
			'default-role'       => array( 'title' => 'New users start with the lowest role', 'auto' => true, 'undo' => true ),
			'empty-temp-files'   => array( 'title' => 'Delete empty leftover files', 'auto' => true, 'undo' => false ),
			'comments-off'       => array( 'title' => 'Turn off comments and pingbacks for new posts', 'auto' => false, 'undo' => true ),
			'registration-off'   => array( 'title' => 'Turn off open registration', 'auto' => false, 'undo' => true ),
		);
	}

	/**
	 * Run the automatic fixes that are switched on and needed.
	 *
	 * @param array $problems Item id => item with module and fix.
	 * @return array Modules that changed.
	 */
	public static function automatic( $problems ) {
		$on      = (array) GuardNgin_Settings::get( 'auto_fix' );
		$all     = self::all();
		$done    = array();
		$modules = array();
		foreach ( $problems as $i ) {
			$id = $i['fix'];
			if ( 'fix' !== $i['status'] || empty( $all[ $id ]['auto'] ) || empty( $on[ $id ] ) ) {
				continue;
			}
			if ( ! isset( $done[ $id ] ) ) {
				$done[ $id ] = self::apply( $id, 'automatic' )['ok'];
			}
			if ( $done[ $id ] ) {
				$modules[] = $i['module'];
			}
		}
		return $modules;
	}

	/**
	 * Run one fix and write it down.
	 *
	 * @param string $id Fix.
	 * @param string $by Who started it.
	 * @return array ok, message.
	 */
	public static function apply( $id, $by = '' ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) || GuardNgin_Runner::readonly() ) {
			return array( 'ok' => false, 'message' => 'Unknown fix, or this is a read-only run.' );
		}
		$r     = call_user_func( array( __CLASS__, 'do_' . str_replace( '-', '_', $id ) ) );
		$log   = self::log();
		$log[] = array(
			'key'     => wp_generate_password( 12, false ),
			'time'    => time(),
			'fix'     => $id,
			'by'      => $by ? $by : ( is_user_logged_in() ? wp_get_current_user()->user_login : 'command line' ),
			'ok'      => $r['ok'],
			'message' => $r['message'],
			'old'     => isset( $r['old'] ) ? $r['old'] : null,
			'new'     => isset( $r['new'] ) ? $r['new'] : null,
			'undone'  => 0,
		);
		update_option( self::LOG, array_slice( $log, -self::MAX ), false );
		return $r;
	}

	/**
	 * Put the old value back. Not when somebody changed it again since.
	 *
	 * @param string $key Key of the log line.
	 * @return array ok, message.
	 */
	public static function undo( $key ) {
		$log = self::log();
		$all = self::all();
		foreach ( $log as $n => $line ) {
			if ( $line['key'] !== $key ) {
				continue;
			}
			if ( empty( $all[ $line['fix'] ]['undo'] ) || ! $line['ok'] || $line['undone'] || ! is_array( $line['old'] ) ) {
				return array( 'ok' => false, 'message' => 'This line cannot be undone.' );
			}
			foreach ( $line['new'] as $option => $value ) {
				if ( (string) get_option( $option ) !== (string) $value ) {
					return array( 'ok' => false, 'message' => 'The setting ' . $option . ' was changed again after this fix. Nothing was put back.' );
				}
			}
			foreach ( $line['old'] as $option => $value ) {
				update_option( $option, $value );
			}
			$log[ $n ]['undone'] = time();
			update_option( self::LOG, $log, false );
			return array( 'ok' => true, 'message' => 'The old value is back.' );
		}
		return array( 'ok' => false, 'message' => 'Not found in the log.' );
	}

	/**
	 * Fixes done, oldest first.
	 *
	 * @return array
	 */
	public static function log() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Change options and remember the old values.
	 *
	 * @param array  $new     Option => value.
	 * @param string $message Text for the log.
	 * @return array
	 */
	private static function options( $new, $message ) {
		$old = array();
		foreach ( $new as $option => $value ) {
			$old[ $option ] = get_option( $option );
			update_option( $option, $value );
		}
		foreach ( $new as $option => $value ) {
			if ( (string) get_option( $option ) !== (string) $value ) {
				return array( 'ok' => false, 'message' => 'WordPress did not keep the new value of ' . $option . '.' );
			}
		}
		return array( 'ok' => true, 'message' => $message, 'old' => $old, 'new' => $new );
	}

	/** Expired transients. @return array */
	private static function do_expired_transients() {
		$before = GuardNgin_Tools::expired_transients();
		delete_expired_transients( true );
		return array( 'ok' => true, 'message' => 'Deleted ' . max( 0, $before - GuardNgin_Tools::expired_transients() ) . ' expired entries.' );
	}

	/** Page cache, minified files and Divi CSS belong together: clearing only one breaks the look. @return array */
	private static function do_rocket_bloat() {
		if ( ! function_exists( 'rocket_clean_domain' ) ) {
			return array( 'ok' => false, 'message' => 'WP Rocket is not active.' );
		}
		if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'do_remove_static_resources' ) ) {
			ET_Core_PageResource::do_remove_static_resources( 'all', 'all' );
		}
		rocket_clean_domain();
		if ( function_exists( 'rocket_clean_minify' ) ) {
			rocket_clean_minify();
		}
		return array( 'ok' => true, 'message' => 'The cache is cleared. It fills again by itself.' );
	}

	/** Default role. @return array */
	private static function do_default_role() {
		$role = class_exists( 'WooCommerce' ) && get_role( 'customer' ) ? 'customer' : 'subscriber';
		return self::options( array( 'default_role' => $role ), 'Default role is now ' . $role . '.' );
	}

	/** Comments. @return array */
	private static function do_comments_off() {
		return self::options(
			array(
				'default_pingback_flag'  => '0',
				'default_ping_status'    => 'closed',
				'default_comment_status' => 'closed',
			),
			'Comments and pingbacks are off for new posts.'
		);
	}

	/** Registration. @return array */
	private static function do_registration_off() {
		return self::options( array( 'users_can_register' => '0' ), 'Registration is off.' );
	}

	/** Empty files. Each one is looked at again right before it goes. @return array */
	private static function do_empty_temp_files() {
		GuardNgin_Runner::load( 'backup' );
		if ( GuardNgin_Check_Backup::last_complete() < time() - 40 * DAY_IN_SECONDS ) {
			return array( 'ok' => false, 'message' => 'No complete backup of the last 40 days, so nothing was deleted.' );
		}
		$gone = array();
		foreach ( GuardNgin_Tools::empty_leftovers() as $file ) {
			clearstatcache( true, $file );
			if ( is_file( $file ) && ! is_link( $file ) && 0 === filesize( $file ) && wp_delete_file( $file ) !== false && ! file_exists( $file ) ) {
				$gone[] = GuardNgin_Tools::short( $file );
			}
		}
		return array( 'ok' => (bool) $gone, 'message' => $gone ? 'Deleted ' . count( $gone ) . ' empty files: ' . GuardNgin_Tools::join( $gone, 20 ) : 'No file could be deleted. The hosting company may own them.' );
	}
}
