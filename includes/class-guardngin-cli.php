<?php
/**
 * Command line: wp guardngin check | fix | undo | log | set
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checks and fixes this website.
 */
class GuardNgin_CLI {

	/**
	 * Run the checks. Read-only, except that the results are kept.
	 *
	 * ## OPTIONS
	 *
	 * [--module=<name>]
	 * : Only this module, or several with a comma.
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * [--problems]
	 * : Only what needs something.
	 *
	 * [--finish]
	 * : End the round as well: automatic fixes, history. No email.
	 *
	 * @param array $args  Arguments.
	 * @param array $assoc Options.
	 */
	public function check( $args, $assoc ) {
		guardngin_load_checks();
		$all  = GuardNgin_Runner::modules();
		$want = empty( $assoc['module'] ) ? array_keys( $all ) : explode( ',', $assoc['module'] );
		$out  = array();
		$rows = array();
		foreach ( $want as $id ) {
			if ( ! isset( $all[ $id ] ) ) {
				WP_CLI::error( 'Unknown module ' . $id . '. Modules: ' . implode( ', ', array_keys( $all ) ) );
			}
			$out[ $id ] = GuardNgin_Runner::run( $id );
		}
		if ( ! empty( $assoc['finish'] ) ) {
			GuardNgin_Runner::finish( false );
			$out = array_intersect_key( GuardNgin_Runner::results(), $out );
		}
		foreach ( $out as $id => $r ) {
			foreach ( $r['items'] as $n => $i ) {
				if ( ! empty( $assoc['problems'] ) && ! in_array( $i['status'], array( 'fix', 'ask' ), true ) ) {
					unset( $out[ $id ]['items'][ $n ] );
					continue;
				}
				$rows[] = array( 'module' => $id, 'status' => strtoupper( $i['status'] ), 'title' => $i['title'], 'detail' => $i['detail'], 'id' => $i['id'], 'fix' => $i['fix'] );
			}
			$out[ $id ]['items'] = array_values( $out[ $id ]['items'] );
		}
		if ( isset( $assoc['format'] ) && 'json' === $assoc['format'] ) {
			WP_CLI::line( wp_json_encode( array( 'site' => home_url( '/' ), 'version' => GUARDNGIN_VERSION, 'time' => time(), 'modules' => $out ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'module', 'status', 'title', 'detail', 'fix' ) );
	}

	/**
	 * Run one fix.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Name of the fix, as shown by the check.
	 *
	 * @param array $args Arguments.
	 */
	public function fix( $args ) {
		guardngin_load_checks();
		$this->say( GuardNgin_Fixes::apply( $args[0] ) );
	}

	/**
	 * Put the old value of a fix back.
	 *
	 * ## OPTIONS
	 *
	 * <key>
	 * : Key of the line in "wp guardngin log".
	 *
	 * @param array $args Arguments.
	 */
	public function undo( $args ) {
		guardngin_load_checks();
		$this->say( GuardNgin_Fixes::undo( $args[0] ) );
	}

	/**
	 * Show the fixes that were done.
	 */
	public function log() {
		guardngin_load_checks();
		$rows = array();
		foreach ( array_reverse( GuardNgin_Fixes::log() ) as $l ) {
			$rows[] = array( 'key' => $l['key'], 'time' => wp_date( 'Y-m-d H:i', $l['time'] ), 'fix' => $l['fix'], 'by' => $l['by'], 'ok' => $l['ok'] ? 'yes' : 'no', 'undone' => $l['undone'] ? 'yes' : '', 'message' => $l['message'] );
		}
		$rows ? WP_CLI\Utils\format_items( 'table', $rows, array( 'key', 'time', 'fix', 'by', 'ok', 'undone', 'message' ) ) : WP_CLI::line( 'No fixes yet.' );
	}

	/**
	 * Read or change settings. Without options: show them.
	 *
	 * ## OPTIONS
	 *
	 * [--test_email=<email>]
	 * : Address that receives the form tests.
	 *
	 * [--alert_email=<email>]
	 * : Address that receives alerts.
	 *
	 * [--schedule=<schedule>]
	 * : off, weekly or monthly.
	 *
	 * [--form_test=<onoff>]
	 * : 1 = test the contact forms by itself, 0 = not.
	 *
	 * [--auto_update=<onoff>]
	 * : 1 or 0.
	 *
	 * [--approved_admins=<logins>]
	 * : User names of the known administrators, with a comma.
	 *
	 * [--auto_fix=<ids>]
	 * : The automatic fixes that stay on, with a comma. "none" = all off.
	 *
	 * [--ignored=<ids>]
	 * : Points to ignore, with a comma. "none" = nothing.
	 *
	 * @param array $args  Arguments.
	 * @param array $assoc Options.
	 */
	public function set( $args, $assoc ) {
		$list = static function ( $v ) {
			return 'none' === $v ? array() : array_filter( array_map( 'trim', explode( ',', (string) $v ) ) );
		};
		foreach ( array( 'test_email', 'alert_email' ) as $k ) {
			if ( ! empty( $assoc[ $k ] ) && ! is_email( $assoc[ $k ] ) ) {
				WP_CLI::error( $k . ' is not an email address.' );
			}
		}
		foreach ( array( 'approved_admins', 'ignored' ) as $k ) {
			if ( isset( $assoc[ $k ] ) ) {
				$assoc[ $k ] = $list( $assoc[ $k ] );
			}
		}
		if ( isset( $assoc['auto_fix'] ) ) {
			$assoc['auto_fix'] = array_fill_keys( $list( $assoc['auto_fix'] ), 1 );
		}
		if ( $assoc ) {
			GuardNgin_Settings::save( $assoc );
		}
		WP_CLI::line( wp_json_encode( GuardNgin_Settings::get(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Show the result of a fix.
	 *
	 * @param array $r ok, message.
	 */
	private function say( $r ) {
		$r['ok'] ? WP_CLI::success( $r['message'] ) : WP_CLI::error( $r['message'] );
	}
}
