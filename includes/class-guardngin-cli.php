<?php
/**
 * Command line: wp guardngin check | fix | undo | formtest | formauto | log | set
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checks and fixes this website.
 */
class GuardNgin_CLI {

	/**
	 * Run the checks. Nothing on the website changes, except with --finish. Only GuardNgin's own results are written.
	 *
	 * Does not send form tests: see "wp guardngin formtest".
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
			$lock  = GuardNgin_Runner::wait();
			$again = array();
			for ( $m = $lock ? GuardNgin_Fixes::next() : null; null !== $m; $m = GuardNgin_Fixes::next() ) {
				$again = array_merge( $again, $m );
			}
			GuardNgin_Lock::give( $lock );
			array_map( array( 'GuardNgin_Runner', 'run' ), array_unique( $again ) );
			$lock = GuardNgin_Runner::wait();
			GuardNgin_Runner::finish( false );
			GuardNgin_Lock::give( $lock );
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
		$this->say( $this->locked( array( 'GuardNgin_Fixes', 'apply' ), $args[0] ) );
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
		$this->say( $this->locked( array( 'GuardNgin_Fixes', 'undo' ), $args[0] ) );
	}

	/**
	 * Send the test of one form now. The email goes to the test address. Saved entries and other systems get it too.
	 *
	 * ## OPTIONS
	 *
	 * <form>
	 * : Number of the Contact Form 7 form.
	 *
	 * @param array $args Arguments.
	 */
	public function formtest( $args ) {
		guardngin_load_checks();
		$forms = GuardNgin_Runner::load( 'forms' );
		WP_CLI::line( $forms::warning( (int) $args[0] ) );
		$item = $this->locked( array( $forms, 'send' ), (int) $args[0] );
		if ( empty( $item['id'] ) ) {
			WP_CLI::error( isset( $item['message'] ) ? $item['message'] : 'This form is on no page.' );
		}
		GuardNgin_Runner::replace( 'forms', $item );
		WP_CLI::line( strtoupper( $item['status'] ) . ' ' . $item['title'] . '. ' . $item['detail'] );
	}

	/**
	 * Test a form with add-ons once a month by itself, or not any more. Possible after one test of it worked.
	 *
	 * ## OPTIONS
	 *
	 * <form>
	 * : Number of the Contact Form 7 form.
	 *
	 * <onoff>
	 * : on or off.
	 *
	 * @param array $args Arguments.
	 */
	public function formauto( $args ) {
		guardngin_load_checks();
		$forms = GuardNgin_Runner::load( 'forms' );
		$item  = $this->locked(
			static function ( $id ) use ( $forms, $args ) {
				return $forms::automate( $id, 'on' === $args[1] );
			},
			(int) $args[0]
		);
		if ( empty( $item['id'] ) ) {
			WP_CLI::error( isset( $item['message'] ) ? $item['message'] : 'Not possible for this form. Send a test first. Only a form whose add-ons are known to be quiet can have it.' );
		}
		GuardNgin_Runner::replace( 'forms', $item );
		WP_CLI::success( 'Form ' . (int) $args[0] . ': automatic test ' . ( 'on' === $args[1] ? 'on.' : 'off.' ) );
	}

	/**
	 * Do something while no check is running.
	 *
	 * @param callable $do  Work.
	 * @param mixed    $arg Its argument.
	 * @return mixed
	 */
	private function locked( $do, $arg ) {
		$lock = GuardNgin_Runner::wait();
		if ( ! $lock ) {
			return array( 'ok' => false, 'message' => 'A check is running. Try again in two minutes.' );
		}
		$r = call_user_func( $do, $arg );
		GuardNgin_Lock::give( $lock );
		return $r;
	}

	/**
	 * Show the fixes that were done. With --events: everything that happened, newest first, as JSON.
	 *
	 * ## OPTIONS
	 *
	 * [--events]
	 * : New problems, solved ones, fixes and updates, as JSON.
	 *
	 * [--since=<time>]
	 * : Events from this time on, in seconds since 1970.
	 *
	 * [--limit=<number>]
	 * : How many events at most. 200 without this.
	 *
	 * @param array $args  Arguments.
	 * @param array $assoc Options.
	 */
	public function log( $args = array(), $assoc = array() ) {
		if ( ! empty( $assoc['events'] ) ) {
			$all = GuardNgin_Events::all( isset( $assoc['since'] ) ? (int) $assoc['since'] : 0, isset( $assoc['limit'] ) ? (int) $assoc['limit'] : 200 );
			WP_CLI::line( wp_json_encode( array( 'site' => home_url( '/' ), 'version' => GUARDNGIN_VERSION, 'time' => time(), 'events' => $all ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}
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
	 * : 1 = test the contact forms once a month, 0 = not.
	 *
	 * [--test_phone=<phone>]
	 * : Phone number for the form test.
	 *
	 * [--test_country=<country>]
	 * : Country for the form test.
	 *
	 * [--auto_update=<onoff>]
	 * : 1 or 0.
	 *
	 * [--webp=<onoff>]
	 * : 1 = make a WebP copy of new pictures, 0 = not.
	 *
	 * [--shrink=<onoff>]
	 * : 1 = also replace a new JPG by a smaller one. Cannot be undone.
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
