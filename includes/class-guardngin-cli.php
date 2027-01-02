<?php
/**
 * Command line: wp guardngin check | fix | undo | keep | formtest | formauto | log | pictures | redirects | set | law | backup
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
	 * : End the round as well: automatic fixes, history, events. Unneeded plugins and themes go in the next minutes.
	 *
	 * @param array $args  Arguments.
	 * @param array $assoc Options.
	 */
	public function check( $args, $assoc ) {
		guardngin_load_checks();
		$all  = GuardNgin_Results::modules();
		$want = empty( $assoc['module'] ) ? array_keys( $all ) : explode( ',', $assoc['module'] );
		$out  = array();
		$rows = array();
		GuardNgin_Runner::$asked = ! empty( $assoc['finish'] ); // join holes
		foreach ( $want as $id ) {
			if ( ! isset( $all[ $id ] ) ) {
				WP_CLI::error( 'Unknown module ' . $id . '. Modules: ' . implode( ', ', array_keys( $all ) ) );
			}
			$out[ $id ] = GuardNgin_Runner::run( $id );
		}
		if ( ! empty( $assoc['finish'] ) ) {
			$again = array();
			do { // lane at-once: one lock for one repair, as the page does it.
				$lock = self::lock();
				$m    = GuardNgin_Fixes::next();
				GuardNgin_Lock::give( $lock );
				$again = array_merge( $again, (array) $m );
			} while ( null !== $m );
			array_map( array( 'GuardNgin_Runner', 'run' ), array_unique( $again ) );
			$lock = self::lock();
			GuardNgin_Runner::finish();
			GuardNgin_Lock::give( $lock );
			$out = array_intersect_key( GuardNgin_Results::results(), $out );
		}
		foreach ( $out as $id => $r ) {
			foreach ( $r['items'] as $n => $i ) {
				if ( ! empty( $assoc['problems'] ) && ! in_array( $i['status'], array( 'fix', 'ask' ), true ) ) {
					unset( $out[ $id ]['items'][ $n ] );
					continue;
				}
				// What only the dashboard needs. The output for scripts stays as it is.
				$out[ $id ]['items'][ $n ] = array_diff_key( $i, array( 'unknown' => 1, 'since' => 1, 'unseen' => 1, 'other' => 1, 'sum' => 1, 'seen' => 1 ) );
				$rows[] = array( 'module' => $id, 'status' => strtoupper( $i['status'] ), 'title' => GuardNgin_Words::image( $i['title'] ), 'detail' => GuardNgin_Words::image( trim( $i['detail'] . ( isset( $i['team'] ) ? ' ' . $i['team'] : '' ) ) ), 'id' => $i['id'], 'fix' => $i['fix'] );
			}
			$out[ $id ]['items'] = array_values( $out[ $id ]['items'] );
			unset( $out[ $id ]['lost'], $out[ $id ]['closed'], $out[ $id ]['version'] );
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
	 * [--yes]
	 * : Also a plugin or theme that does not go by itself: somebody keeps it, its 24 hours are not over, or a person has to decide.
	 *
	 * @param array $args  Arguments.
	 * @param array $assoc Options.
	 */
	public function fix( $args, $assoc = array() ) {
		guardngin_load_checks();
		// lane 156
		$never = false;
		$ask   = empty( $assoc['yes'] ) ? GuardNgin_Goes::asks( GuardNgin_Clean_List::slug( $args[0] ), $never ) : '';
		if ( '' !== $ask ) {
			WP_CLI::error( $ask . ' Nothing was deleted' . ( $never ? ', and as long as this is so, --yes does not delete it either.' : '. To delete it all the same, write --yes behind the command.' ) );
		}
		do {
			$r = $this->locked( array( 'GuardNgin_Fixes', 'apply' ), $args[0] );
			// lane standard: its settings go on with a timer of their own.
		} while ( ( ! empty( $r['half'] ) && ! GuardNgin_Standard::has( $args[0] ) ) || ! empty( $r['fresh'] ) );
		$this->say( $r );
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
	 * Keep a point as it is, with the reason. The same as the button "Ignore" on the dashboard, which takes it back too.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Point, as "wp guardngin check --format=json" shows it.
	 *
	 * <reason>
	 * : Why, in one sentence. The dashboard shows it with the point.
	 *
	 * @param array $args Arguments.
	 */
	public function keep( $args ) {
		guardngin_load_checks();
		$id  = sanitize_key( $args[0] );
		$why = sanitize_text_field( $args[1] );
		if ( in_array( $id, GuardNgin_Settings::FIRM, true ) ) {
			WP_CLI::error( 'Nobody can ignore this point: a hacker could hide that way. It has its own button on the dashboard.' );
		}
		$is = null;
		foreach ( GuardNgin_Results::results() as $r ) {
			foreach ( $r['items'] as $i ) {
				$is = $id === $i['id'] && ( in_array( $i['status'], array( 'fix', 'ask', 'tip' ), true ) || GuardNgin_Runner::is_stuck( $i ) ) ? $i : $is;
			}
		}
		if ( ! $is ) {
			WP_CLI::error( 'The last check has no such point, or it needs nothing.' );
		}
		if ( '' === $why ) {
			WP_CLI::error( 'Say why, so that the next person knows it.' );
		}
		GuardNgin_Settings::save(
			array(
				'ignored' => array_merge( (array) GuardNgin_Settings::get( 'ignored' ), array( $id ) ),
				'reasons' => array_merge( (array) GuardNgin_Settings::get( 'reasons' ), array( $id => $why ) ),
			)
		);
		GuardNgin_Events::add( 'guard', 'point-kept', 'info', 'A point is ignored from now on, with a reason', array( 'what' => $is['title'] . '. Why: ' . $why ) );
		WP_CLI::success( 'GuardNgin does not ask about this any more: ' . GuardNgin_Words::image( $is['title'] ) );
	}

	/**
	 * Send the test of one form now. The email goes to the test address. Saved entries and other systems get it too.
	 *
	 * ## OPTIONS
	 *
	 * <form>
	 * : Number of the form. Contact Form 7: the number in its address in the editor. Divi: the long number behind forms-test- in `wp guardngin check --module=forms`.
	 *
	 * @param array $args Arguments.
	 */
	public function formtest( $args ) {
		guardngin_load_checks();
		$forms = GuardNgin_Runner::load( 'forms' );
		WP_CLI::line( $forms::warning( (int) $args[0] ) );
		$item = $this->locked(
			static function ( $form ) use ( $forms ) {
				return GuardNgin_Events::own(
					static function () use ( $forms, $form ) {
						return $forms::send( $form );
					},
					'form test'
				);
			},
			(int) $args[0]
		);
		if ( empty( $item['id'] ) ) {
			WP_CLI::error( isset( $item['message'] ) ? $item['message'] : 'This form is on no page.' );
		}
		GuardNgin_Results::replace( 'forms', $item );
		WP_CLI::line( strtoupper( $item['status'] ) . ' ' . $item['title'] . '. ' . $item['detail'] );
	}

	/**
	 * Test a form with add-ons once a month by itself, or not any more. Possible after one test of it worked. "on" for one form of
	 * Divi allows it for all forms of Divi on this website, and nothing is sent before the next night.
	 *
	 * ## OPTIONS
	 *
	 * <form>
	 * : Number of the form, as "wp guardngin check" shows it in the id.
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
				$item = $forms::automate( $id, 'on' === $args[1] );
				$item && $id >= GuardNgin_Divitest::FIRST && GuardNgin_Runner::slice( 'forms:divi' ); // One click is for all forms of Divi.
				return $item;
			},
			(int) $args[0]
		);
		if ( empty( $item['id'] ) ) {
			WP_CLI::error( isset( $item['message'] ) ? $item['message'] : 'Not possible for this form. Send a test first. Only a form whose add-ons are known to be quiet can have it.' );
		}
		GuardNgin_Results::replace( 'forms', $item );
		WP_CLI::success( 'Form ' . (int) $args[0] . ': automatic test ' . ( 'on' === $args[1] ? 'on.' : 'off.' ) );
	}

	/** lane at-once: nothing goes on without the lock. */
	const LOCKED = 'A check is running. Try again in two minutes.';

	/**
	 * The lock, or the command ends here. Static, so that it is no command itself.
	 *
	 * @return string Value to give back.
	 */
	public static function lock() {
		$lock = GuardNgin_Runner::wait();
		$lock || WP_CLI::error( self::LOCKED );
		return $lock;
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
			return array( 'ok' => false, 'message' => self::LOCKED );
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
	 * : New problems, solved ones, fixes and updates, as JSON. A solved one says in data who did it: by = guardngin, or other. unfinished: a sentence when the last check did not finish, or when it stands still.
	 *
	 * [--since=<time>]
	 * : Only what happened from this time on. A date in the time of the website, such as 2027-01-31 or "2027-01-31 18:00", or seconds since 1970.
	 *
	 * [--limit=<number>]
	 * : How many lines at most, the newest ones. Without this: all fixes, and 200 events, or all of them with --since.
	 *
	 * @param array $args  Arguments.
	 * @param array $assoc Options.
	 */
	public function log( $args = array(), $assoc = array() ) {
		if ( isset( $assoc['since'] ) ) {
			$since = self::time( $assoc['since'] );
			if ( null === $since ) {
				WP_CLI::error( 'GuardNgin does not understand the time in --since. Write a date such as --since=2027-01-31, a date with a time such as --since="2027-01-31 18:00", or seconds since 1970.' );
			}
			$assoc['since'] = $since;
		}
		if ( ! empty( $assoc['events'] ) ) {
			$all = GuardNgin_Events::all( isset( $assoc['since'] ) ? (int) $assoc['since'] : 0, isset( $assoc['limit'] ) ? (int) $assoc['limit'] : ( isset( $assoc['since'] ) ? 0 : 200 ) );
			WP_CLI::line( wp_json_encode( array( 'site' => home_url( '/' ), 'version' => GUARDNGIN_VERSION, 'time' => time(), 'unfinished' => trim( GuardNgin_Schedule::halted() ), 'events' => $all ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		GuardNgin_Schedule::halted() && WP_CLI::warning( trim( GuardNgin_Schedule::halted() ) );
		guardngin_load_checks();
		$rows = array();
		foreach ( array_reverse( GuardNgin_Fix_Log::log() ) as $l ) {
			if ( ( isset( $assoc['since'] ) && $l['time'] < (int) $assoc['since'] ) || ( ! empty( $assoc['limit'] ) && count( $rows ) >= (int) $assoc['limit'] ) ) {
				break;
			}
			$open   = GuardNgin_Fixes::unfinished( $l );
			$rows[] = array( 'key' => $l['key'], 'time' => wp_date( 'Y-m-d H:i', $l['time'] ), 'fix' => $l['fix'], 'by' => $l['by'], 'ok' => $l['ok'] ? 'yes' : 'no', 'undone' => $l['undone'] ? 'yes' : '', 'message' => $open ? $open : $l['message'] );
		}
		$rows ? WP_CLI\Utils\format_items( 'table', $rows, array( 'key', 'time', 'fix', 'by', 'ok', 'undone', 'message' ) ) : WP_CLI::line( isset( $assoc['since'] ) ? 'No fixes since ' . wp_date( 'Y-m-d H:i', $assoc['since'] ) . '.' : 'No fixes yet.' );
	}

	/**
	 * A time that somebody wrote.
	 *
	 * @param mixed $text Date, date with time, or seconds since 1970.
	 * @return int|null Null = this is no time.
	 */
	private static function time( $text ) {
		$text = is_string( $text ) || is_int( $text ) ? trim( (string) $text ) : '';
		if ( '0' === $text || preg_match( '~^\d{9,11}$~D', $text ) ) {
			return (int) $text; // 20270131 is no time: it would be a day in 1970, and then everything is shown.
		}
		if ( ! preg_match( '~^(\d{4})-(\d\d)-(\d\d)(?:[T ]([01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?(?:Z|[+-]\d\d:?\d\d)?)?$~D', $text, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		$time = date_create_immutable( $text, wp_timezone() );
		return $time ? $time->getTimestamp() : null;
	}

	/**
	 * Show how many images have a WebP copy, and what the copies save for visitors, in bytes. As JSON.
	 *
	 * done, all, left: images with numbers, that can get a copy, and left out because their author may not upload. null =
	 * not known. before, after: what visitors get, all sizes. disk: extra space that the copies use.
	 * wait, nights: images that wait, and about how many nights they need. night: what the last night did, and all that it
	 * wrote on the disk.
	 */
	public function pictures() {
		$n = GuardNgin_Pictures::saved();
		WP_CLI::line( wp_json_encode( array( 'site' => home_url( '/' ), 'time' => time() ) + $n + GuardNgin_Old_Pictures::numbers( $n ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Write the whole list of redirects to the screen, for the day when the website moves away or GuardNgin goes.
	 *
	 * ## OPTIONS
	 *
	 * --export=<format>
	 * : csv: a table, GuardNgin can read it again. htaccess: lines for Apache and LiteSpeed. redirection: a file that the
	 * plugin Redirection can import.
	 * ---
	 * options:
	 *   - csv
	 *   - htaccess
	 *   - redirection
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp guardngin redirects --export=csv > redirects.csv
	 *
	 * @param array $args  Arguments.
	 * @param array $assoc Options.
	 */
	public function redirects( $args, $assoc ) {
		$as = isset( $assoc['export'] ) ? $assoc['export'] : '';
		if ( ! in_array( $as, array( 'csv', 'htaccess', 'redirection' ), true ) ) {
			WP_CLI::error( 'Say which one: --export=csv, --export=htaccess or --export=redirection.' );
		}
		guardngin_load_checks();
		if ( ! GuardNgin_Redirects::load() || ! GuardNgin_Redirect_List::ready() ) {
			WP_CLI::error( 'The database did not take the table for the redirects.' );
		}
		try {
			$text = call_user_func( array( 'GuardNgin_Redirect_Out', $as ) );
		} catch ( RuntimeException $e ) {
			WP_CLI::error( 'The database gave no answer, so the list would not be complete. Try it again.' );
		}
		WP_CLI::line( rtrim( $text, "\n" ) );
	}

	/**
	 * Read or change the two lists of this website, and the two numbers on its page for updates. Without options: show them. There are no
	 * settings.
	 *
	 * ## OPTIONS
	 *
	 * [--approved_admins=<logins>]
	 * : User names of the known administrators, with a comma. "none" = nobody. This also confirms names that are in the
	 * list already.
	 *
	 * [--ignored=<ids>]
	 * : Points to ignore, with a comma. "none" = nothing.
	 *
	 * [--phone=<number>]
	 * : Primary phone number, for the page that visitors see during an update. "none" = the one on the home page.
	 *
	 * [--whatsapp=<number>]
	 * : WhatsApp number for the same page. "none" = the one on the home page.
	 *
	 * @param array $args  Arguments.
	 * @param array $assoc Options.
	 */
	public function set( $args, $assoc ) {
		$new = array();
		foreach ( array( 'approved_admins', 'ignored' ) as $k ) {
			if ( isset( $assoc[ $k ] ) ) {
				$new[ $k ] = 'none' === $assoc[ $k ] ? array() : array_filter( array_map( 'trim', explode( ',', (string) $assoc[ $k ] ) ) );
			}
		}
		if ( $new ) {
			guardngin_load_checks();
			$new = GuardNgin_Settings::save( $new );
			if ( isset( $assoc['approved_admins'] ) ) {
				// A name that was in the list before is no change of it, and still has to be confirmed.
				array_map( array( 'GuardNgin_Watch', 'approve' ), $new['approved_admins'] );
				GuardNgin_Events::add( 'user', 'known-admin', 'info', 'Known administrators were set on the command line: ' . count( $new['approved_admins'] ), array( 'login' => implode( ', ', $new['approved_admins'] ) ) );
			}
		}
		// lane maintenance
		guardngin_load_checks();
		$numbers = array_intersect_key( $assoc, array( 'phone' => 1, 'whatsapp' => 1 ) );
		if ( $numbers ) {
			$this->say( $this->locked( array( 'GuardNgin_Maintenance', 'fill' ), str_replace( 'none', '', array_map( 'strval', $numbers ) ) ) );
		}
		WP_CLI::line( wp_json_encode( array_intersect_key( GuardNgin_Settings::get(), array( 'approved_admins' => 1, 'ignored' => 1 ) ) + GuardNgin_Maintenance::filled(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Lane law. The check of company details and privacy: set the country, or say that a point is all right. Without options: show what is saved.
	 *
	 * ## OPTIONS
	 *
	 * [--country=<code>]
	 * : Two letters, such as MY. "auto" = GuardNgin guesses.
	 *
	 * [--ok=<id>]
	 * : Somebody looked at this point, and it is all right. It comes back when the text of the page changes.
	 * law-door = these pages are the website, look at them anyway. That needs no reason.
	 *
	 * [--reason=<text>]
	 * : Why. Needed for --ok, but not for law-door. No names of people.
	 *
	 * [--again=<id>]
	 * : Look at this point again.
	 *
	 * @param array $args  Arguments.
	 * @param array $assoc Options.
	 */
	public function law( $args, $assoc ) {
		guardngin_load_checks();
		foreach ( array( 'country', 'ok', 'again' ) as $what ) {
			if ( isset( $assoc[ $what ] ) ) {
				$this->say( GuardNgin_Law::answer( $what, (string) $assoc[ $what ], '', isset( $assoc['reason'] ) ? (string) $assoc['reason'] : '' ) );
			}
		}
		$all = GuardNgin_Law::all();
		WP_CLI::line( wp_json_encode( array( 'country' => $all['country'] ? $all['country'] : 'auto', 'ok' => $all['ok'] ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Lane backup. How much space the hosting account has, and how many backups GuardNgin keeps in it. Without options: show the numbers.
	 *
	 * ## OPTIONS
	 *
	 * [--space=<MB>]
	 * : What the hosting account has, in MB. 0 = no limit. Only for a server that does not tell it to GuardNgin.
	 *
	 * [--used=<MB>]
	 * : What is in use in it now, in MB, with the backups. Both numbers are needed together. In cPanel they stand on the right, under "Disk Usage".
	 *
	 * [--dry-run]
	 * : Ask and count now, and only show it. Nothing is saved, set, or written into History.
	 *
	 * ## EXAMPLES
	 *
	 *     wp guardngin backup --dry-run
	 *     wp guardngin backup --space=10240 --used=3900
	 *
	 * @param array $args  Arguments.
	 * @param array $assoc Options.
	 */
	public function backup( $args, $assoc ) {
		guardngin_load_checks();
		$dry = ! empty( $assoc['dry-run'] );
		if ( $dry && ! GuardNgin_Site::readonly() ) {
			define( 'GUARDNGIN_READONLY', true ); // Only this command runs in this PHP.
		}
		if ( isset( $assoc['space'] ) || isset( $assoc['used'] ) ) {
			// An option without a number behind it is true.
			$mb = array_filter( $assoc, 'is_string' ) + array( 'space' => '', 'used' => '' );
			$is = GuardNgin_Backup_Space::team( $mb['space'], $mb['used'] );
			$this->say( array( 'ok' => $is['ok'], 'message' => $is['message'] . ( $is['ok'] ? '' : ' Example: --space=10240 --used=3900' ) ) );
		} else {
			$seen = GuardNgin_Backup_Space::look( null, $dry );
			$seen || WP_CLI::warning( 'GuardNgin cannot see the backups at the moment, or UpdraftPlus is making one. These are the numbers from before.' );
		}
		WP_CLI::line( wp_json_encode( GuardNgin_Backup_Space::numbers(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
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
