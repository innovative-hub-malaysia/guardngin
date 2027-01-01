<?php
/**
 * Clean up after a removed plugin: prove that nobody uses it, copy it, move it aside, compare, test the website, and only then
 * delete it. Undo puts everything back, for 30 days.
 *
 * A job goes on over several requests. Its place is saved before each step, and each step can be done twice, so PHP can be
 * killed anywhere: the first request after the end of the lock goes on, 90 seconds at most (GuardNgin_Lock). Until the last step everything is only moved aside, and going back is one step.
 *
 * Steps: moved (old enquiries: is each one in Form Vault?), prove, pages, copy, off (a plugin that is still here), away, compare,
 * light, test, sure (old enquiries: once more), drop. What GuardNgin cannot copy itself stays.
 * Back:  back. Undo: look, build, verify, swap.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

// In the request that updates GuardNgin, the list of the files to load is still the one of the version before.
require_once __DIR__ . '/class-guardngin-quiet.php';
foreach ( array( 'timer', 'list', 'copy', 'files', 'proof', 'look', 'moved' ) as $guardngin_file ) {
	require_once __DIR__ . '/class-guardngin-clean-' . $guardngin_file . '.php';
}

/**
 * Class GuardNgin_Clean
 */
class GuardNgin_Clean {

	/** Option: all jobs, key => slug, state (wait, run, done), things and more. The list of what Undo can put back. */
	const JOBS = 'guardngin_clean_jobs';

	/** Option: plugin of the list => when GuardNgin saw for the first time that it is gone. */
	const SEEN = 'guardngin_clean_seen';

	/** Option: somebody decided to keep ManageWP, and when. */
	const KEEP = 'guardngin_managewp_keep';

	/** Option, or the constant GUARDNGIN_OLD_MANAGEWP: this website was in our ManageWP. Then it goes by itself. */
	const OURS = 'guardngin_old_managewp';

	/** Days until settings and timed jobs of a removed plugin go by themselves, and days that a copy stays. */
	const WAIT = 30;
	const DAYS = 30;

	/** The most that one job copies: before it is packed, and packed. And all copies together. */
	const RAW    = 200 * MB_IN_BYTES;
	const PACKED = 50 * MB_IN_BYTES;
	const ALL    = 150 * MB_IN_BYTES;

	/** Why something stays that is larger than this. */
	const LARGE = self::SIZE . ', the team does it with a full copy of its own';

	/** How it begins in every version. Messages that are saved are known by this. */
	const SIZE = 'too large for an own copy';

	/** So often PHP may be killed at the same place. */
	const TRIES = 5;

	/** For the tests: is called with the name of each place where PHP could be killed. @var callable|null */
	public static $pause = null;

	/** End of a job in the request that started it. @var array|null */
	private static $end = null;

	/** Does the caller wait for the end? @var bool */
	private static $waits = false;

	/**
	 * All jobs, fresh from the database.
	 *
	 * @return array
	 */
	public static function jobs() {
		$all = GuardNgin_Lock::fresh( self::JOBS );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Save one job, or take it out.
	 *
	 * @param string     $key Key.
	 * @param array|null $job Job.
	 * @return bool Is it saved?
	 */
	private static function keep( $key, $job ) {
		$all = self::jobs();
		if ( $job ) {
			$all[ $key ] = $job;
		} else {
			unset( $all[ $key ] );
		}
		$all ? update_option( self::JOBS, $all, false ) : delete_option( self::JOBS );
		$now = self::jobs();
		return $job ? isset( $now[ $key ] ) && $now[ $key ] === $job : ! isset( $now[ $key ] );
	}

	/**
	 * Place of the job that runs.
	 *
	 * @return array|null
	 */
	private static function at() {
		$at = GuardNgin_Lock::fresh( GuardNgin_Clean_Timer::AT );
		return is_array( $at ) && isset( $at['key'], $at['step'] ) ? $at : null;
	}

	/**
	 * Save the place. The key of a row can have any letter in it, and the table of settings takes only text.
	 *
	 * @param array|null $at Place. Null = nothing runs.
	 */
	private static function place( $at ) {
		if ( ! $at ) {
			delete_option( GuardNgin_Clean_Timer::AT );
			return;
		}
		update_option( GuardNgin_Clean_Timer::AT, $at, true );
		$now = self::at();
		if ( ! $now || $now['step'] !== $at['step'] || $now['n'] !== $at['n'] || $now['part'] !== $at['part'] ) {
			throw new RuntimeException( 'GuardNgin could not write down what it does.' );
		}
	}

	/**
	 * Go to a step.
	 *
	 * @param array  $at   Place.
	 * @param string $step Its name.
	 * @param int    $n    Number of the thing.
	 * @param int    $part Number of the part.
	 * @param array  $more after, data.
	 */
	private static function go_to( $at, $step, $n = 0, $part = 0, $more = array() ) {
		if ( isset( $more['after'] ) ) {
			$more['after'] = bin2hex( serialize( $more['after'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
		self::place( $more + array( 'key' => $at['key'], 'step' => $step, 'n' => $n, 'part' => $part, 'tries' => 0, 'time' => $at['time'] ) );
	}

	/**
	 * Where the last part ended.
	 *
	 * @param array $at Place.
	 * @return array
	 */
	private static function after( $at ) {
		$v = isset( $at['after'] ) ? unserialize( (string) hex2bin( $at['after'] ), array( 'allowed_classes' => false ) ) : array(); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		return is_array( $v ) ? $v : array();
	}

	/**
	 * A place where PHP could be killed.
	 *
	 * @param string $name Name.
	 */
	private static function here( $name ) {
		if ( self::$pause ) {
			call_user_func( self::$pause, $name );
		}
	}

	/**
	 * Name of a table that is moved aside (old) or not finished (new).
	 *
	 * @param string $what old or new.
	 * @param string $key  Key of the job.
	 * @param int    $n    Number of the thing.
	 * @return string
	 */
	private static function table( $what, $key, $n ) {
		return $GLOBALS['wpdb']->prefix . 'guardngin_' . $what . '_' . $key . '_' . $n;
	}

	/**
	 * The same for a folder.
	 *
	 * @param string $what old or new.
	 * @param string $key  Key of the job.
	 * @param int    $n    Number of the thing.
	 * @return string
	 */
	private static function folder( $what, $key, $n ) {
		return WP_CONTENT_DIR . '/guardngin/clean/' . $what . '-' . $key . '-' . $n;
	}

	/**
	 * Is a table there?
	 *
	 * @param string $name Full name.
	 * @return bool
	 */
	private static function is_table( $name ) {
		global $wpdb;
		$is = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $name ) );
		if ( null === $is ) {
			throw new RuntimeException( 'The database did not answer.' );
		}
		return (bool) (int) $is;
	}

	// ---------------------------------------------------------------- Begin.

	/**
	 * Is this website one that was in our ManageWP?
	 *
	 * @return bool
	 */
	public static function was_ours() {
		return ( defined( 'GUARDNGIN_OLD_MANAGEWP' ) && GUARDNGIN_OLD_MANAGEWP ) || (bool) get_option( self::OURS );
	}

	/**
	 * Is the plugin ManageWP Worker installed?
	 *
	 * @return bool
	 */
	public static function has_worker() {
		return GuardNgin_Sight::is_file( WP_PLUGIN_DIR . '/' . GuardNgin_Clean_Proof::WORKER );
	}

	/**
	 * Since when is a plugin gone?
	 *
	 * @param string $slug Name in the list.
	 * @return int 0 = not known.
	 */
	public static function since( $slug ) {
		$all = get_option( self::SEEN );
		return is_array( $all ) && isset( $all[ $slug ] ) ? (int) $all[ $slug ] : 0;
	}

	/**
	 * Remember which plugins are gone.
	 *
	 * @param array $slugs Those that are gone now and left something.
	 */
	public static function saw( $slugs ) {
		if ( GuardNgin_Runner::readonly() ) {
			return;
		}
		$old = get_option( self::SEEN );
		$old = is_array( $old ) ? $old : array();
		$new = array_intersect_key( $old, array_flip( $slugs ) ) + array_fill_keys( $slugs, time() );
		if ( $new != $old ) { // phpcs:ignore Universal.Operators.StrictComparisons -- the order does not matter.
			$new ? update_option( self::SEEN, $new, false ) : delete_option( self::SEEN );
		}
	}

	/**
	 * Is a job for this plugin on its way?
	 *
	 * @param string $slug Name in the list.
	 * @return bool
	 */
	public static function runs( $slug ) {
		$jobs = get_option( self::JOBS );
		foreach ( is_array( $jobs ) ? $jobs : array() as $job ) {
			if ( $job['slug'] === $slug && 'done' !== $job['state'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Clean up after one plugin. The caller has the lock.
	 *
	 * @param string $slug Name in the list.
	 * @param bool   $auto By itself: then only settings and timed jobs, and only when the plugin is gone for 30 days.
	 * @return array ok, message, old, new.
	 */
	public static function start( $slug, $auto ) {
		$p      = GuardNgin_Clean_List::one( $slug );
		$worker = GuardNgin_Clean_List::WORKER === $slug && self::has_worker();
		$moved  = GuardNgin_Clean_Moved::is( $slug );
		$no     = static function ( $why, $later = true ) {
			return array( 'ok' => false, 'message' => $why ) + ( $later ? array( 'later' => 1 ) : array() );
		};
		if ( self::runs( $slug ) ) {
			return $no( 'GuardNgin is working on this already. It goes on by itself.' );
		}
		$alarm = GuardNgin_Clean_Proof::alarm();
		if ( $alarm ) {
			return $no( $alarm );
		}
		if ( $moved && ( $auto || 'go' !== GuardNgin_Clean_Moved::ready( $slug ) ) ) {
			return $no( 'Nothing was deleted. The old enquiries can go when all of them have been in Form Vault for ' . GuardNgin_Clean_Moved::DAYS . ' days and a complete backup is newer than that.' );
		}
		if ( ! $worker && ! $moved && true !== GuardNgin_Clean_Proof::gone( $slug ) ) {
			return $no( $p['name'] . ' or a plugin of its family is installed. Nothing was deleted.' );
		}
		if ( $auto && ( GuardNgin_Clean_Proof::kept( $slug ) || ( $worker ? ! self::was_ours() || get_option( self::KEEP ) : ! self::since( $slug ) || self::since( $slug ) > time() - self::WAIT * DAY_IN_SECONDS ) ) ) {
			return $no( 'This does not go by itself.' );
		}
		if ( GuardNgin_Clean_Copy::size() > self::ALL ) {
			return $no( 'The copies of earlier clean-ups are very large. Each one goes 30 days after its clean-up. Try it again then.' );
		}
		// A letter first: PHP makes a number of a key that has only digits.
		$key = 'c' . substr( hash( 'sha256', $slug . wp_rand() . microtime() ), 0, 7 );
		$job = array( 'slug' => $slug, 'light' => $auto && ! $worker, 'worker' => $worker, 'moved' => $moved, 'plugins' => $worker ? array( GuardNgin_Clean_Proof::WORKER ) : ( $moved ? GuardNgin_Clean_Moved::plugins( $slug ) : array() ), 'on' => array(), 'state' => 'wait', 'made' => time(), 'things' => array(), 'stay' => array(), 'packed' => 0 );
		// Before the job is written down: when PHP is killed in between, the timer finds it.
		self::plan();
		if ( ! GuardNgin_Clean_Copy::ready() || ! self::keep( $key, $job ) ) {
			return $no( 'GuardNgin could not write down what it does. Nothing was deleted.' );
		}
		if ( $worker ) {
			delete_option( self::KEEP );
		}
		$new = array( 'old' => array(), 'new' => array( 'job' => $key ) );
		if ( ! self::at() ) {
			self::next();
			self::$waits = true;
			self::$end   = null;
			try {
				self::go();
			} finally {
				self::$waits = false;
			}
			if ( self::$end ) {
				return self::$end + ( self::$end['ok'] ? $new : array( 'later' => true ) );
			}
		}
		return array( 'ok' => true, 'message' => ( $moved ? 'GuardNgin is deleting the old enquiries of ' : 'GuardNgin is cleaning up after ' ) . $p['name'] . '. It goes on by itself in a few minutes, and the end is in History. You can close this page.' ) + $new;
	}

	/** Start the next job that waits. */
	private static function next() {
		foreach ( self::jobs() as $key => $job ) {
			if ( 'done' === $job['state'] ) {
				continue;
			}
			// One that ran and has no place: PHP was killed right here, or somebody deleted the option. Then it goes back.
			$step         = 'run' === $job['state'] ? 'back' : 'prove';
			$job['state'] = 'run';
			self::keep( $key, $job );
			self::place( array( 'key' => $key, 'step' => $step, 'n' => 0, 'part' => 0, 'tries' => 0, 'time' => time() ) );
			return;
		}
	}

	/**
	 * Plan the timer.
	 *
	 * @param int $seconds From now.
	 */
	private static function plan( $seconds = 120 ) {
		wp_clear_scheduled_hook( GuardNgin_Clean_Timer::HOOK );
		wp_schedule_single_event( time() + $seconds, GuardNgin_Clean_Timer::HOOK );
	}

	/** Go on, from the timer. */
	public static function work() {
		if ( GuardNgin_Runner::readonly() ) {
			return;
		}
		// Before the work: when PHP is killed, this one goes on.
		self::plan();
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			return;
		}
		try {
			if ( ! self::at() ) {
				self::next();
			}
			GuardNgin_Job::clock();
			GuardNgin_Events::own( array( __CLASS__, 'go' ), 'clean-up' );
			self::expire();
		} finally {
			GuardNgin_Job::clock( null );
			GuardNgin_Lock::give( $lock );
		}
		$open = self::at() || array_diff( array_column( self::jobs(), 'state' ), array( 'done' ) );
		$ends = min( array_merge( array( PHP_INT_MAX ), array_filter( array_column( self::jobs(), 'done' ) ) ) );
		if ( $open ) {
			// Without progress less and less often, but never not at all: something can be moved aside.
			$tries = self::at() ? (int) self::at()['tries'] : 0;
			self::plan( $tries < 2 ? 20 : (int) min( 6 * HOUR_IN_SECONDS, 60 * pow( 2, min( 12, $tries ) ) ) );
		} elseif ( PHP_INT_MAX !== $ends ) {
			self::plan( max( HOUR_IN_SECONDS, $ends + self::DAYS * DAY_IN_SECONDS + 60 - time() ) );
		} else {
			wp_clear_scheduled_hook( GuardNgin_Clean_Timer::HOOK );
		}
	}

	/** One step after the other, until the time of this request is up. The caller has the lock. */
	public static function go() {
		$first = true;
		do {
			$at  = self::at();
			$job = $at && isset( self::jobs()[ $at['key'] ] ) ? self::jobs()[ $at['key'] ] : null;
			if ( ! $job ) {
				self::place( null );
				return;
			}
			$job['key'] = $at['key'];
			if ( $first ) {
				$first = false;
				if ( $at['tries'] >= self::TRIES && self::give_up( $at, $job ) ) {
					return;
				}
				++$at['tries'];
				self::place( $at );
			}
			try {
				$more = GuardNgin_Clean_Copy::session(
					static function () use ( $at, $job ) {
						$GLOBALS['wpdb']->query( 'SET SESSION lock_wait_timeout = 10' );
						return call_user_func( array( __CLASS__, 'step_' . $at['step'] ), $at, $job );
					}
				);
			} catch ( Throwable $e ) {
				GuardNgin_Quiet::log( $e->getMessage(), $e->getFile(), $e->getLine() );
				return; // Again from the same place in some minutes.
			}
		} while ( $more && GuardNgin_Job::more() );
	}

	/**
	 * It stopped at the same place again and again.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool Is there something else to do now? Else the same step is tried once more.
	 */
	private static function give_up( $at, $job ) {
		if ( in_array( $at['step'], array( 'moved', 'prove', 'pages', 'backup', 'copy' ), true ) ) {
			self::ends( $at, $job, false, 'It stopped again and again before the clean-up. Nothing was deleted.' );
			return true;
		}
		if ( in_array( $at['step'], array( 'look', 'build', 'verify' ), true ) ) {
			self::undo_stops( $at, $job, 'It stopped again and again. Nothing was put back. Try Undo once more when the website has less to do.' );
			return true;
		}
		if ( ! in_array( $at['step'], array( 'drop', 'swap', 'back' ), true ) ) {
			self::go_to( $at, 'back', 0, 0, array( 'why' => 'It stopped again and again, so everything is as before.' ) );
			return true;
		}
		// What is moved aside is still there, or a complete copy of it. It is tried again and again, and a person hears of it.
		if ( self::TRIES === $at['tries'] ) {
			GuardNgin_Events::add( 'fix', GuardNgin_Clean_List::FIX . $job['slug'], 'info', 'GuardNgin tries again to ' . ( 'drop' === $at['step'] ? 'finish the clean-up' : 'put everything back' ) . ': ' . GuardNgin_Clean_List::one( $job['slug'] )['name'], array( 'ok' => false, 'message' => 'The database or the server refuses a step. Nothing is lost: it is moved aside or in the copy.' ) );
		}
		return false;
	}

	/**
	 * A job is over without a clean-up: its copy goes, and nothing stays of it.
	 *
	 * @param array  $at      Place.
	 * @param array  $job     Job.
	 * @param bool   $ok      Did it work?
	 * @param string $message For a person.
	 * @return bool False: nothing more to do.
	 */
	private static function ends( $at, $job, $ok, $message ) {
		if ( ! $ok ) {
			GuardNgin_Clean_Copy::forget( $at['key'] );
			self::keep( $at['key'], null );
		}
		self::place( null );
		GuardNgin_Clean_Files::leave();
		self::tell( $at['key'], $job['slug'], $ok, $message );
		GuardNgin_Clean_Look::refresh( $job['slug'] );
		return false;
	}

	/**
	 * Say how it ended: to the caller that waits, or in History.
	 *
	 * @param string $key     Key of the job.
	 * @param string $slug    Name in the list.
	 * @param bool   $ok      Did it work?
	 * @param string $message For a person.
	 */
	private static function tell( $key, $slug, $ok, $message ) {
		if ( self::$waits ) {
			self::$end = array( 'ok' => $ok, 'message' => $message );
		} else {
			// With the key: when PHP was killed during the click, the line does not have it yet, and Undo needs it.
			GuardNgin_Fixes::finish( GuardNgin_Clean_List::FIX . $slug, $ok, $message, $ok ? array( 'job' => $key ) : array() );
		}
	}

	// ---------------------------------------------------------------- The steps of a clean-up. Each gives back: go on in this request?

	/**
	 * Prove that nobody uses it, and write down what goes.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_prove( $at, $job ) {
		$slug = $job['slug'];
		$p    = GuardNgin_Clean_List::one( $slug );
		if ( $job['moved'] && empty( $job['sum'] ) ) {
			self::go_to( $at, 'moved' );
			return true;
		}
		// The folders of a plugin that goes too.
		$dirs = array();
		foreach ( $job['plugins'] as $file ) {
			$dirs[] = WP_PLUGIN_DIR . '/' . dirname( $file );
		}
		if ( $job['worker'] ) {
			$dirs[] = WPMU_PLUGIN_DIR . '/' . GuardNgin_Clean_Proof::LOADER;
		}
		$dirs = array_values( array_unique( $dirs ) );
		$skip = $job['moved'] ? array_merge( $dirs, array( GuardNgin_Vault_Link::folder() ) ) : $dirs;
		$has  = GuardNgin_Clean_Proof::found( $slug );
		if ( null === $has ) {
			return false;
		}
		if ( $job['light'] ) {
			$has['tables']  = array();
			$has['folders'] = array();
		}
		foreach ( array( 'tables', 'folders' ) as $what ) {
			$has[ $what ] = ! $job['moved'] && GuardNgin_Clean_Proof::kept( $slug, $what ) ? array() : $has[ $what ];
		}
		$s    = isset( $at['data'] ) ? $at['data'] : GuardNgin_Clean_Proof::begin( array( $slug => $has ) );
		$done = GuardNgin_Clean_Proof::search( $s, $skip );
		if ( ! $done ) {
			self::go_to( $at, 'prove', 0, $at['part'] + 1, array( 'data' => $s ) );
			return false;
		}
		if ( ! empty( $s['used'][ $slug ] ) || '' !== $s['unread'] ) {
			$who = $s['used'] ? GuardNgin_Tools::join( array_keys( $s['used'][ $slug ] ), 4 ) : '';
			return self::ends( $at, $job, false, $who ? 'Nothing was deleted, because somebody still names it: ' . $who . '.' : 'Nothing was deleted, because GuardNgin could not read everything that may use it: ' . $s['unread'] . '.' );
		}
		self::here( 'proved' );
		$job['things'] = array();
		$job['stay']   = array();
		foreach ( self::shapes( $slug, $has['tables'] ) as $table => $shape ) {
			if ( is_string( $shape ) ) {
				$job['stay'][] = 'table ' . $table . ' (' . $shape . ')';
			} else {
				$job['things'][] = array( 'kind' => 'table', 'name' => $table, 'shape' => $shape, 'parts' => 0, 'rows' => 0 );
			}
		}
		foreach ( $has['folders'] as $path ) {
			$all = GuardNgin_Clean_Files::paths( WP_CONTENT_DIR . '/' . $path, $p['folders'][ $path ] );
			if ( is_string( $all ) ) {
				$job['stay'][] = 'folder wp-content/' . $path . ' (' . $all . ')';
			} else {
				$job['things'][] = array( 'kind' => 'folder', 'name' => WP_CONTENT_DIR . '/' . $path, 'parts' => 0, 'rows' => 0 );
			}
		}
		foreach ( $dirs as $path ) {
			$all = file_exists( $path ) ? GuardNgin_Clean_Files::paths( $path ) : null;
			if ( is_string( $all ) ) {
				return self::ends( $at, $job, false, 'Nothing was changed. ' . GuardNgin_Tools::short( $path ) . ' cannot be copied: ' . $all . '.' );
			}
			if ( $all ) {
				$job['things'][] = array( 'kind' => 'folder', 'name' => $path, 'parts' => 0, 'rows' => 0 );
			}
		}
		$job['on'] = array_values( array_filter( $job['plugins'], array( 'GuardNgin_Tools', 'active' ) ) );
		foreach ( $job['moved'] ? GuardNgin_Clean_Moved::rows( $slug ) : array() as $table => $only ) {
			$shape = GuardNgin_Clean_Copy::shape( $table );
			if ( is_string( $shape ) || ! $shape['key'] ) {
				$job['stay'][] = 'the old enquiries in the table ' . $table . ' (' . ( is_string( $shape ) ? $shape : 'it has no key' ) . ')';
				continue;
			}
			$shape['only']   = $only;
			$job['things'][] = array( 'kind' => 'rows', 'name' => $table, 'shape' => $shape, 'parts' => 0, 'rows' => 0 );
		}
		if ( $job['moved'] && $job['stay'] ) {
			// All of it or nothing.
			return self::ends( $at, $job, false, 'Nothing was deleted: ' . implode( ', ', $job['stay'] ) . ' cannot be copied.' );
		}
		$options = array_map( 'strval', array_keys( $has['options'] ) );
		$secret  = GuardNgin_Clean_List::WORKER === $slug ? array_values( array_diff( $options, GuardNgin_Clean_List::HARMLESS ) ) : array();
		$options = array_values( array_diff( $options, $secret ) );
		if ( $options ) {
			$job['things'][] = array( 'kind' => 'options', 'name' => $options, 'parts' => 0, 'rows' => 0 );
		}
		if ( $secret ) {
			$job['things'][] = array( 'kind' => 'secrets', 'name' => $secret, 'parts' => 0, 'rows' => count( $secret ) );
		}
		if ( $has['jobs'] ) {
			$job['things'][] = array( 'kind' => 'jobs', 'name' => $has['jobs'], 'parts' => 0, 'rows' => 0 );
		}
		if ( ! $job['things'] ) {
			return self::ends( $at, $job, false, $job['stay'] ? 'Nothing was deleted: ' . implode( ', ', $job['stay'] ) . '.' : 'There is nothing left to clean up.' );
		}
		$job['pages'] = array();
		foreach ( array_slice( GuardNgin_Tools::sample_pages(), 0, 3 ) + array( 'login' => wp_login_url() ) as $url ) {
			$job['pages'][] = array( 'url' => $url, 'ok' => false );
		}
		self::save( $job );
		self::go_to( $at, 'pages' );
		return true;
	}

	/**
	 * Old enquiries: is every single one in Form Vault?
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_moved( $at, $job ) {
		if ( 'go' !== GuardNgin_Clean_Moved::ready( $job['slug'] ) ) {
			return self::ends( $at, $job, false, 'Nothing was deleted: Form Vault cannot say any more that it has all old enquiries, or the complete backup is gone.' );
		}
		$s    = isset( $at['data'] ) ? $at['data'] : GuardNgin_Clean_Moved::begin( $job['slug'] );
		$done = GuardNgin_Clean_Moved::compare( $s );
		self::here( 'asked' );
		if ( ! $done ) {
			self::go_to( $at, 'moved', 0, $at['part'] + 1, array( 'data' => $s ) );
			return false;
		}
		if ( $s['miss'] || ! $s['n'] ) {
			return self::ends( $at, $job, false, 'Nothing was deleted. ' . ( $s['n'] ? GuardNgin_Clean_Moved::why( $s ) : 'There are no old enquiries.' ) );
		}
		$job['sum']   = $s['sum'];
		$job['n']     = $s['n'];
		$job['files'] = $s['files'];
		$job['sure']  = $s['sure'];
		self::save( $job );
		self::go_to( $at, 'prove' );
		return true;
	}

	/**
	 * Old enquiries, right before the end: the old ones as they were, each one in Form Vault, and each file of a visitor still at
	 * its place with the same checksum.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_sure( $at, $job ) {
		$names = array();
		foreach ( $job['things'] as $n => $t ) {
			if ( 'table' === $t['kind'] ) {
				$names[ substr( $t['name'], strlen( $GLOBALS['wpdb']->prefix ) ) ] = self::table( 'old', $at['key'], $n );
			}
		}
		$s    = isset( $at['data'] ) ? $at['data'] : GuardNgin_Clean_Moved::begin( $job['slug'], $names );
		$done = GuardNgin_Clean_Moved::compare( $s );
		self::here( 'sure' );
		if ( ! $done ) {
			self::go_to( $at, 'sure', 0, $at['part'] + 1, array( 'data' => $s ) );
			return false;
		}
		if ( $s['miss'] || $s['sum'] !== $job['sum'] ) {
			self::go_to( $at, 'back', 0, 0, array( 'why' => 'The enquiries changed during the clean-up, so everything is as before. ' . ( $s['miss'] ? GuardNgin_Clean_Moved::why( $s ) : '' ) ) );
			return true;
		}
		self::go_to( $at, 'drop' );
		return true;
	}

	/**
	 * How does the website answer before the clean-up? One page at a time, because they can be slow.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_pages( $at, $job ) {
		$n = $at['n'];
		if ( ! isset( $job['pages'][ $n ] ) ) {
			self::go_to( $at, 'copy' );
			return true;
		}
		$job['pages'][ $n ]['ok'] = self::opens( $job['pages'][ $n ]['url'] );
		if ( ! $n && ! $job['pages'][0]['ok'] ) {
			return self::ends( $at, $job, false, 'Nothing was deleted: the website gives itself no good answer, so GuardNgin could not test it after the clean-up.' );
		}
		self::save( $job );
		self::go_to( $at, 'pages', $n + 1 );
		return true;
	}

	/**
	 * Save a job without its key.
	 *
	 * @param array $job Job.
	 */
	private static function save( $job ) {
		$key = $job['key'];
		unset( $job['key'] );
		if ( ! self::keep( $key, $job ) ) {
			throw new RuntimeException( 'GuardNgin could not write down what it does.' );
		}
	}

	/**
	 * How are the tables of a plugin made, and which of them fit into the copy? All together may have so much, see RAW.
	 *
	 * @param string   $slug   Name in the list.
	 * @param string[] $tables Names.
	 * @return array Name => see GuardNgin_Clean_Copy::shape(), or why this one stays.
	 */
	public static function shapes( $slug, $tables ) {
		$off  = GuardNgin_Fixes::off( GuardNgin_Clean_List::FIX . $slug );
		$size = 0;
		$out  = array();
		foreach ( $tables as $table ) {
			$shape = GuardNgin_Clean_Copy::shape( $table );
			// Is only its packed copy too large? That is known after a try, and the answer of the try has it.
			$tried = $off && false !== strpos( (string) $off['message'], 'table ' . $table . ' (' . self::SIZE );
			if ( is_array( $shape ) && ( $tried || $size + $shape['size'] > self::RAW ) ) {
				$shape = self::LARGE;
			}
			$size         += is_array( $shape ) ? $shape['size'] : 0;
			$out[ $table ] = $shape;
		}
		return $out;
	}

	/**
	 * Copy one part.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_copy( $at, $job ) {
		$n = $at['n'];
		if ( ! isset( $job['things'][ $n ] ) ) {
			self::go_to( $at, $job['plugins'] ? 'off' : 'away' );
			return true;
		}
		$t    = $job['things'][ $n ];
		$part = $at['part'];
		$last = true;
		$stay = static function ( $why ) use ( $at, $job, $n, $t ) {
			// This one cannot be copied, so it stays. Its first parts are written over by the next thing with this number, or go at the end.
			$job['stay'][] = self::what( $t ) . ' (' . $why . ')';
			$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'DELETE FROM `' . GuardNgin_Clean_Copy::table() . '` WHERE job = %s AND thing = %d', $job['key'], $n ) ); // phpcs:ignore WordPress.DB
			array_splice( $job['things'], $n, 1 );
			if ( ! array_filter( $job['things'], static function ( $x ) {
				return 'secrets' !== $x['kind'];
			} ) || $job['worker'] || $job['moved'] ) {
				return self::ends( $at, $job, false, 'Nothing was deleted: ' . implode( ', ', $job['stay'] ) . '.' );
			}
			self::save( $job );
			self::go_to( $at, 'copy', $n );
			return true;
		};
		if ( 'rows' === $t['kind'] || 'table' === $t['kind'] ) {
			$p = GuardNgin_Clean_Copy::portion( $t['name'], $t['shape'], self::after( $at ) );
			if ( is_string( $p ) ) {
				return $stay( $p );
			}
			if ( ! $part ) {
				// Can this server make the table again, and take its rows back? Tried with the first part.
				$try  = self::table( 'new', $at['key'], $n );
				$bare = self::bare( $t['shape'] );
				$good = GuardNgin_Clean_Copy::make( $t['name'], $try, $bare ) && GuardNgin_Clean_Copy::fill( $try, $bare, $p['raw'] );
				$back = $good ? GuardNgin_Clean_Copy::portion( $try, $bare, array(), $p['n'] ) : '';
				$GLOBALS['wpdb']->query( "DROP TABLE IF EXISTS `$try`" ); // phpcs:ignore WordPress.DB
				if ( ! is_array( $back ) || $back['sum'] !== $p['sum'] ) {
					return $stay( 'a trial did not bring it back byte for byte' );
				}
			}
			$last = ! $t['shape']['key'] || ! GuardNgin_Clean_Copy::has_more( $t['name'], $t['shape'], $p['last'] );
		} elseif ( 'folder' === $t['kind'] ) {
			$p = GuardNgin_Clean_Files::portion( $t['name'], self::after( $at ) );
			if ( is_string( $p ) ) {
				return $stay( $p );
			}
			$last = ! $p['more'];
		} elseif ( 'options' === $t['kind'] ) {
			$from = array_slice( $t['name'], $part * 100, 100 );
			$rows = self::options( $from );
			if ( null === $rows ) {
				throw new RuntimeException( 'The database did not answer.' );
			}
			$p    = array( 'raw' => serialize( $rows ), 'n' => count( $rows ), 'last' => array() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			$last = count( $t['name'] ) <= ( $part + 1 ) * 100;
		} elseif ( 'jobs' === $t['kind'] ) {
			$rows = self::timers( $t['name'] );
			$p    = array( 'raw' => serialize( $rows ), 'n' => count( $rows ), 'last' => array() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		} else {
			$p = null; // Secrets are never copied.
		}
		if ( $p ) {
			self::here( 'copy' );
			$packed = GuardNgin_Clean_Copy::put( $at['key'], $n, $part, $p['n'], $p['raw'] );
			if ( ! $packed || $job['packed'] + $packed > self::PACKED ) {
				if ( 'options' === $t['kind'] || 'jobs' === $t['kind'] ) {
					return self::ends( $at, $job, false, 'Nothing was deleted, because the copy of the settings could not be made.' );
				}
				return $stay( $packed ? self::LARGE : 'its copy could not be proven' );
			}
			$job['packed']                 += $packed;
			$job['things'][ $n ]['parts']   = $part + 1;
			$job['things'][ $n ]['rows']   += $p['n'];
			self::save( $job );
		}
		self::here( 'copied' );
		$last ? self::go_to( $at, 'copy', $n + 1 ) : self::go_to( $at, 'copy', $n, $part + 1, array( 'after' => $p['last'] ) );
		return true;
	}

	/**
	 * Switch the plugin off. It is loaded in this request and can write its settings once more at the end, so the rest comes in
	 * the next one.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_off( $at, $job ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		self::here( 'off' );
		$on = array_filter( $job['plugins'], array( 'GuardNgin_Tools', 'active' ) );
		if ( $on ) {
			// The plugin does not hear of it. ManageWP would delete keys that the way back needs, and a plugin with enquiries could
			// delete them.
			deactivate_plugins( $on, true );
		}
		if ( array_filter( $job['plugins'], array( 'GuardNgin_Tools', 'active' ) ) ) {
			self::go_to( $at, 'back', 0, 0, array( 'why' => 'WordPress could not switch the plugin off, so nothing was changed.' ) );
			return true;
		}
		self::go_to( $at, 'away' );
		return false;
	}

	/**
	 * A thing in words.
	 *
	 * @param array $t Thing.
	 * @return string
	 */
	private static function what( $t ) {
		$words = array( 'table' => 'the table ', 'rows' => 'the old enquiries in the table ' );
		return isset( $words[ $t['kind'] ] ) ? $words[ $t['kind'] ] . $t['name'] : 'the folder ' . GuardNgin_Tools::short( $t['name'] );
	}

	/**
	 * The shape of a table for all of its rows, not only for some.
	 *
	 * @param array $shape See GuardNgin_Clean_Copy::shape().
	 * @return array
	 */
	private static function bare( $shape ) {
		unset( $shape['only'] );
		return $shape;
	}

	/**
	 * Look once more, then move everything aside.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_away( $at, $job ) {
		global $wpdb;
		$moved = false;
		$names = array();
		foreach ( $job['things'] as $n => $t ) {
			if ( 'table' === $t['kind'] ) {
				$old   = self::table( 'old', $at['key'], $n );
				$there = self::is_table( $t['name'] );
				$moved = $moved || self::is_table( $old );
				if ( $there && self::is_table( $old ) ) {
					self::go_to( $at, 'back', 0, 0, array( 'why' => 'Somebody made the table ' . $t['name'] . ' again meanwhile, so everything is as before.' ) );
					return true;
				}
				if ( $there ) {
					$names[] = "`{$t['name']}` TO `$old`";
				}
			} elseif ( 'folder' === $t['kind'] ) {
				$moved = $moved || file_exists( self::folder( 'old', $at['key'], $n ) );
			}
		}
		if ( ! $moved ) {
			// The search is some minutes old, or longer when nobody visits the website.
			if ( $at['time'] < time() - DAY_IN_SECONDS ) {
				GuardNgin_Clean_Copy::forget( $at['key'] );
				$job['packed'] = 0;
				$job['sum']    = '';
				self::save( $job );
				self::place( array( 'key' => $at['key'], 'step' => 'prove', 'n' => 0, 'part' => 0, 'tries' => 0, 'time' => time() ) );
				return true;
			}
			$why = GuardNgin_Clean_Proof::alarm();
			if ( ! $why && $job['moved'] && 'go' !== GuardNgin_Clean_Moved::ready( $job['slug'] ) ) {
				$why = 'Form Vault cannot say any more that it has all old enquiries.';
			}
			if ( ! $why && ! $job['worker'] && ! $job['moved'] && true !== GuardNgin_Clean_Proof::gone( $job['slug'] ) ) {
				$why = 'The plugin was installed again meanwhile.';
			}
			if ( $why ) {
				self::go_to( $at, 'back', 0, 0, array( 'why' => $why . ' Nothing was deleted.' ) );
				return true;
			}
		}
		self::here( 'away' );
		if ( $names ) {
			$wpdb->query( 'RENAME TABLE ' . implode( ', ', $names ) ); // phpcs:ignore WordPress.DB -- all of them or none.
		}
		self::here( 'tables away' );
		foreach ( $job['things'] as $n => $t ) {
			if ( $job['worker'] && 'folder' === $t['kind'] && WPMU_PLUGIN_DIR . '/' . GuardNgin_Clean_Proof::LOADER === $t['name'] && ! file_exists( $t['name'] ) && ! file_exists( self::folder( 'old', $at['key'], $n ) ) ) {
				// ManageWP deletes its loader file itself when it is switched off.
				$job['things'][ $n ]['off'] = true;
				self::save( $job );
				continue;
			}
			$bad = 'table' === $t['kind'] && ( self::is_table( $t['name'] ) || ! self::is_table( self::table( 'old', $at['key'], $n ) ) );
			if ( 'folder' === $t['kind'] ) {
				$bad = ! GuardNgin_Clean_Files::place() || ! GuardNgin_Clean_Files::move( $t['name'], self::folder( 'old', $at['key'], $n ) );
				self::here( 'folder away' );
			}
			if ( $bad ) {
				self::go_to( $at, 'back', 0, 0, array( 'why' => 'WordPress may not change ' . self::what( $t ) . ', so everything is as before.' ) );
				return true;
			}
		}
		self::go_to( $at, 'compare' );
		return true;
	}

	/**
	 * Is the copy the same as what is moved aside now? Somebody may have written into it after the copy.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_compare( $at, $job ) {
		$n = $at['n'];
		while ( isset( $job['things'][ $n ] ) && ( ! in_array( $job['things'][ $n ]['kind'], array( 'table', 'rows', 'folder' ), true ) || ! empty( $job['things'][ $n ]['off'] ) ) ) {
			++$n;
		}
		if ( ! isset( $job['things'][ $n ] ) ) {
			self::go_to( $at, 'light' );
			return true;
		}
		$t    = $job['things'][ $n ];
		$part = $n === $at['n'] ? $at['part'] : 0;
		$name = 'rows' === $t['kind'] ? $t['name'] : ( 'table' === $t['kind'] ? self::table( 'old', $at['key'], $n ) : self::folder( 'old', $at['key'], $n ) );
		$p    = self::again( $t, $name, $n === $at['n'] ? self::after( $at ) : array(), $at['key'], $n, $part );
		$same = (bool) $p;
		$last = $part + 1 >= $t['parts'];
		if ( $same && $last && ( 'folder' !== $t['kind'] ? $t['shape']['key'] && false !== GuardNgin_Clean_Copy::has_more( $name, $t['shape'], $p['last'] ) : $p['more'] ) ) {
			$same = false;
		}
		if ( ! $same ) {
			self::go_to( $at, 'back', 0, 0, array( 'why' => 'Somebody wrote into ' . self::what( $t ) . ' during the clean-up, so everything is as before.' ) );
			return true;
		}
		self::here( 'compared' );
		$last ? self::go_to( $at, 'compare', $n + 1 ) : self::go_to( $at, 'compare', $n, $part + 1, array( 'after' => $p['last'] ) );
		return true;
	}

	/**
	 * Read a part again and compare it with the copy.
	 *
	 * @param array  $t     Thing.
	 * @param string $name  Where it is now.
	 * @param array  $after Place.
	 * @param string $key   Key of the job.
	 * @param int    $n     Number of the thing.
	 * @param int    $part  Number of the part.
	 * @return array|null The part. Null = it is another one, or the copy cannot be read.
	 */
	private static function again( $t, $name, $after, $key, $n, $part ) {
		$copy = GuardNgin_Clean_Copy::get( $key, $n, $part );
		if ( ! $copy ) {
			return null;
		}
		$p = 'folder' !== $t['kind'] ? GuardNgin_Clean_Copy::portion( $name, $t['shape'], $after, $t['shape']['key'] ? $copy['n'] : null ) : GuardNgin_Clean_Files::portion( $name, $after, $copy['n'] );
		return is_array( $p ) && $p['sum'] === $copy['sum'] ? $p : null;
	}

	/**
	 * Delete the settings and the timed jobs that are in the copy, when they are still the same.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_light( $at, $job ) {
		foreach ( $job['things'] as $n => $t ) {
			if ( ! in_array( $t['kind'], array( 'options', 'jobs' ), true ) ) {
				continue;
			}
			for ( $part = 0; $part < $t['parts']; ++$part ) {
				$copy = GuardNgin_Clean_Copy::get( $at['key'], $n, $part );
				$rows = $copy ? unserialize( $copy['raw'], array( 'allowed_classes' => false ) ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				$ok   = is_array( $rows ) && ( 'options' === $t['kind'] ? self::options_out( $rows ) : self::timers_out( $rows ) );
				if ( ! $ok ) {
					self::go_to( $at, 'back', 0, 0, array( 'why' => 'A setting changed during the clean-up, so everything is as before.' ) );
					return true;
				}
				self::here( 'light' );
			}
		}
		self::go_to( $at, 'test' );
		return true;
	}

	/**
	 * Is the website as before?
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_test( $at, $job ) {
		$n = $at['n'];
		if ( ! isset( $job['pages'][ $n ] ) ) {
			self::go_to( $at, $job['moved'] ? 'sure' : 'drop' );
			return true;
		}
		self::here( 'test' );
		$url = $job['pages'][ $n ]['url'];
		// Twice: a page can be slow or busy for a moment.
		if ( $job['pages'][ $n ]['ok'] && ! self::opens( $url ) && ! self::opens( $url ) ) {
			self::go_to( $at, 'back', 0, 0, array( 'why' => 'After the clean-up a page of the website did not open as before, so everything was put back.' ) );
			return true;
		}
		self::go_to( $at, 'test', $n + 1 );
		return true;
	}

	/**
	 * Delete what is moved aside. From here on the copy is what counts.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_drop( $at, $job ) {
		global $wpdb;
		if ( $job['moved'] && empty( $job['gone'] ) ) {
			// Rows cannot be moved aside. From here on it only goes forward, and Undo brings them back.
			$job['gone'] = true;
			self::save( $job );
		}
		foreach ( $job['things'] as $n => $t ) {
			self::here( 'drop' );
			for ( $part = $n === $at['n'] ? $at['part'] : 0; 'rows' === $t['kind'] && $n >= $at['n'] && $part < $t['parts']; ++$part ) {
				$copy = GuardNgin_Clean_Copy::get( $at['key'], $n, $part );
				if ( ! $copy || ! GuardNgin_Clean_Moved::rows_out( $t, $copy['raw'] ) ) {
					return false;
				}
				self::here( 'rows out' );
				if ( ! GuardNgin_Job::more() ) {
					self::go_to( $at, 'drop', $n, $part + 1 );
					return false;
				}
			}
			if ( 'table' === $t['kind'] ) {
				$old = self::table( 'old', $at['key'], $n );
				$wpdb->query( "DROP TABLE IF EXISTS `$old`" ); // phpcs:ignore WordPress.DB
				if ( self::is_table( $old ) ) {
					return false;
				}
			} elseif ( 'folder' === $t['kind'] && ! GuardNgin_Clean_Files::delete( self::folder( 'old', $at['key'], $n ) ) ) {
				return false;
			} elseif ( 'secrets' === $t['kind'] ) {
				// ManageWP can have written another one since the search.
				GuardNgin_Clean_Proof::forget();
				$now       = GuardNgin_Clean_Proof::found( $job['slug'] );
				$t['name'] = array_values( array_unique( array_merge( $t['name'], array_diff( array_map( 'strval', array_keys( $now ? $now['options'] : array() ) ), GuardNgin_Clean_List::HARMLESS ) ) ) );
				foreach ( $t['name'] as $name ) {
					$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name = %s", $name ) );
				}
				self::flush( $t['name'] );
			}
		}
		self::here( 'dropped' );
		foreach ( $job['plugins'] as $file ) {
			GuardNgin_Watch::plugin_deleted( $file );
			wp_clean_plugins_cache( false );
		}
		$job['state'] = 'done';
		$job['done']  = time();
		self::save( $job );
		$say = ( $job['worker'] ? 'ManageWP is gone. With the plugin went: ' : 'Deleted what ' . GuardNgin_Clean_List::one( $job['slug'] )['name'] . ' left behind: ' ) . self::say( $job ) . '. The website was tested. A copy stays until ' . wp_date( 'Y-m-d', $job['done'] + self::DAYS * DAY_IN_SECONDS ) . ', and Undo puts everything back.';
		if ( $job['moved'] ) {
			$say = 'Deleted ' . self::say( $job ) . '. Each one was compared with Form Vault first' . ( empty( $job['sure'] ) ? ', and all of them are there.' : '. ' . GuardNgin_Clean_Moved::sure( $job['sure'] ) . ' All others are there.' ) . ( $job['files'] ? ' The files of visitors stay in uploads/' . GuardNgin_Clean_Moved::FOLDER . ': Form Vault shows them from there.' : '' ) . ' The website was tested. A copy stays until ' . wp_date( 'Y-m-d', $job['done'] + self::DAYS * DAY_IN_SECONDS ) . ', and Undo puts everything back.';
		}
		if ( self::has( $job, 'secrets' ) ) {
			$say .= ' The keys and addresses of ManageWP are not in the copy: they were deleted and never kept.';
		}
		if ( $job['stay'] ) {
			$say .= ' Not touched: ' . implode( ', ', $job['stay'] ) . '.';
		}
		return self::ends( $at, $job, true, $say );
	}

	/**
	 * Does a job have something of this kind?
	 *
	 * @param array  $job  Job.
	 * @param string $kind Kind.
	 * @return bool
	 */
	private static function has( $job, $kind ) {
		return in_array( $kind, array_column( $job['things'], 'kind' ), true );
	}

	/**
	 * What a job deletes, in words.
	 *
	 * @param array $job Job.
	 * @return string
	 */
	private static function say( $job ) {
		if ( $job['moved'] ) {
			return $job['n'] . ' old ' . ( 1 === $job['n'] ? 'enquiry' : 'enquiries' ) . ( $job['plugins'] ? ' and the plugin ' : ' of the plugin ' ) . GuardNgin_Clean_List::one( $job['slug'] )['name'];
		}
		$n = array( 'tables' => 0, 'folders' => 0, 'options' => 0, 'jobs' => 0 );
		foreach ( $job['things'] as $t ) {
			if ( 'table' === $t['kind'] || 'folder' === $t['kind'] ) {
				$n[ $t['kind'] . 's' ] += $job['worker'] ? 0 : 1;
			} else {
				$n[ 'jobs' === $t['kind'] ? 'jobs' : 'options' ] += count( $t['name'] );
			}
		}
		$say = GuardNgin_Clean_Look::count( $n );
		return $say ? $say : 'its files';
	}

	// ---------------------------------------------------------------- Back, and Undo.

	/**
	 * Put everything back that is only moved aside.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_back( $at, $job ) {
		global $wpdb;
		self::here( 'back' );
		if ( ! empty( $job['gone'] ) ) {
			// Some rows are deleted already. The copy is complete, so it goes forward, and Undo brings them back.
			self::go_to( $at, 'drop' );
			return true;
		}
		$names = array();
		foreach ( $job['things'] as $n => $t ) {
			$old = 'table' === $t['kind'] ? self::table( 'old', $at['key'], $n ) : '';
			$dir = 'folder' === $t['kind'] && empty( $t['off'] ) ? self::folder( 'old', $at['key'], $n ) : '';
			if ( ( $old && ! self::is_table( $old ) && ! self::is_table( $t['name'] ) ) || ( $dir && ! file_exists( $dir ) && ! file_exists( $t['name'] ) ) ) {
				// Deleted already. So it goes forward: the copy is complete, and Undo brings it back.
				self::go_to( $at, 'drop' );
				return true;
			}
			if ( $old && self::is_table( $old ) ) {
				if ( self::is_table( $t['name'] ) ) {
					// Made again meanwhile. Nothing is overwritten: the old one stays aside, and a person hears of it.
					return false;
				}
				$names[] = "`$old` TO `{$t['name']}`";
			}
			$wpdb->query( 'DROP TABLE IF EXISTS `' . self::table( 'new', $at['key'], $n ) . '`' ); // phpcs:ignore WordPress.DB
		}
		if ( $names && false === $wpdb->query( 'RENAME TABLE ' . implode( ', ', $names ) ) ) { // phpcs:ignore WordPress.DB
			return false;
		}
		self::here( 'tables back' );
		foreach ( $job['things'] as $n => $t ) {
			$old = 'folder' === $t['kind'] ? self::folder( 'old', $at['key'], $n ) : '';
			if ( $old && file_exists( $old ) && ! GuardNgin_Clean_Files::move( $old, $t['name'] ) ) {
				return false;
			}
		}
		if ( ! self::light_in( $at['key'], $job ) ) {
			return false;
		}
		self::here( 'light back' );
		$on = self::plugins_on( $job, true );
		return self::ends( $at, $job, false, ( isset( $at['why'] ) ? $at['why'] : 'Everything is as before.' ) . $on );
	}

	/**
	 * Switch the plugins on again that were on.
	 *
	 * @param array $job   Job.
	 * @param bool  $quiet The plugin does not hear of it: ManageWP would empty its keys.
	 * @return string Empty, or a sentence when it did not work.
	 */
	private static function plugins_on( $job, $quiet ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		wp_clean_plugins_cache( false );
		$bad = false;
		foreach ( $job['on'] as $file ) {
			if ( GuardNgin_Sight::is_file( WP_PLUGIN_DIR . '/' . $file ) && ! GuardNgin_Tools::active( $file ) ) {
				$bad = is_wp_error( activate_plugin( $file, '', false, $quiet ) ) || $bad;
			}
		}
		return $bad ? ' The plugin could not be switched on again: do it under Plugins.' : '';
	}

	/**
	 * Put the settings and the timed jobs of the copy back. What is there already stays.
	 *
	 * @param string $key Key of the job.
	 * @param array  $job Job.
	 * @return bool
	 */
	private static function light_in( $key, $job ) {
		foreach ( $job['things'] as $n => $t ) {
			if ( ! in_array( $t['kind'], array( 'options', 'jobs' ), true ) ) {
				continue;
			}
			for ( $part = 0; $part < $t['parts']; ++$part ) {
				$copy = GuardNgin_Clean_Copy::get( $key, $n, $part );
				$rows = $copy ? unserialize( $copy['raw'], array( 'allowed_classes' => false ) ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				if ( ! is_array( $rows ) || ! ( 'options' === $t['kind'] ? self::options_in( $rows ) : self::timers_in( $rows ) ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Undo of a line in History. The caller has the lock.
	 *
	 * @param array $line Line.
	 * @return array ok, message.
	 */
	public static function undo( $line ) {
		if ( 'managewp-keep' === $line['fix'] ) {
			delete_option( self::KEEP );
			GuardNgin_Clean_Look::refresh( GuardNgin_Clean_List::WORKER );
			return array( 'ok' => true, 'message' => 'The point asks again.' );
		}
		$key  = isset( $line['new']['job'] ) ? (string) $line['new']['job'] : '';
		$job  = isset( self::jobs()[ $key ] ) ? self::jobs()[ $key ] : null;
		$at   = self::at();
		$wait = array( 'ok' => true, 'runs' => true, 'message' => 'GuardNgin is putting it back. It goes on by itself in a few minutes, and the end is in History. You can close this page.' );
		if ( ! $job ) {
			return array( 'ok' => false, 'message' => 'There is no copy any more: it was kept for ' . self::DAYS . ' days.' );
		}
		if ( $at && $at['key'] !== $key ) {
			return array( 'ok' => false, 'message' => 'GuardNgin is busy with another clean-up. Try it again in some minutes.' );
		}
		if ( 'wait' === $job['state'] ) {
			self::keep( $key, null );
			GuardNgin_Clean_Look::refresh( $job['slug'] );
			return array( 'ok' => true, 'message' => 'It had not begun. Nothing was deleted.' );
		}
		if ( $at && in_array( $at['step'], array( 'look', 'build', 'verify', 'swap', 'back' ), true ) ) {
			return $wait;
		}
		$job['line'] = $line['key'];
		self::keep( $key, $job );
		if ( $at && 'drop' === $at['step'] ) {
			return array( 'ok' => false, 'message' => 'The clean-up is at its last step. Press Undo again in some minutes.' );
		}
		self::place( array( 'key' => $key, 'step' => $at ? 'back' : 'look', 'n' => 0, 'part' => 0, 'tries' => 0, 'time' => time() ) + ( $at ? array( 'why' => 'Somebody stopped the clean-up, so everything is as before.' ) : array() ) );
		self::plan();
		self::$waits = true;
		self::$end   = null;
		$clock       = GuardNgin_Job::more( 0 );
		$clock && GuardNgin_Job::clock();
		try {
			self::go();
		} finally {
			self::$waits = false;
			$clock && GuardNgin_Job::clock( null );
		}
		if ( ! self::$end ) {
			return $wait;
		}
		// Stopped before anything was deleted: that is what Undo wanted.
		return $at ? array( 'ok' => true, 'message' => self::$end['message'] ) : self::$end;
	}

	/**
	 * Undo does not go on.
	 *
	 * @param array  $at  Place.
	 * @param array  $job Job.
	 * @param string $why Reason.
	 * @return bool
	 */
	private static function undo_stops( $at, $job, $why ) {
		foreach ( $job['things'] as $n => $t ) {
			$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS `' . self::table( 'new', $at['key'], $n ) . '`' ); // phpcs:ignore WordPress.DB
			if ( ! GuardNgin_Clean_Files::delete( self::folder( 'new', $at['key'], $n ) ) ) {
				continue;
			}
		}
		self::place( null );
		GuardNgin_Clean_Files::leave();
		if ( self::$waits ) {
			self::$end = array( 'ok' => false, 'message' => $why );
		} else {
			GuardNgin_Events::add( 'fix', GuardNgin_Clean_List::FIX . $job['slug'], 'info', 'Undo did not work: ' . GuardNgin_Clean_List::one( $job['slug'] )['name'], array( 'ok' => false, 'message' => $why ) );
		}
		return false;
	}

	/**
	 * Undo: is the place of everything free? Nothing is ever overwritten.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_look( $at, $job ) {
		foreach ( $job['things'] as $n => $t ) {
			$is = '';
			if ( 'table' === $t['kind'] && self::is_table( $t['name'] ) ) {
				$is = 'the table ' . $t['name'];
			} elseif ( 'rows' === $t['kind'] ) {
				for ( $part = 0; $part < $t['parts'] && '' === $is; ++$part ) {
					$copy = GuardNgin_Clean_Copy::get( $at['key'], $n, $part );
					$is   = ! $copy || GuardNgin_Clean_Moved::rows_there( $t, $copy['raw'] ) ? 'something with the number of an old enquiry in the table ' . $t['name'] : '';
				}
			} elseif ( 'folder' === $t['kind'] && file_exists( $t['name'] ) ) {
				$is = GuardNgin_Tools::short( $t['name'] );
			} elseif ( 'options' === $t['kind'] ) {
				$there = array();
				foreach ( (array) self::options( $t['name'] ) as $row ) {
					$there[ $row[0] ] = $row;
				}
				for ( $part = 0; $part < $t['parts'] && $there; ++$part ) {
					$copy = GuardNgin_Clean_Copy::get( $at['key'], $n, $part );
					foreach ( $copy ? unserialize( $copy['raw'], array( 'allowed_classes' => false ) ) : array() as $row ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
						$is = isset( $there[ $row[0] ] ) && $there[ $row[0] ] !== $row ? 'the setting ' . $row[0] : $is;
					}
				}
			}
			if ( $is ) {
				return self::undo_stops( $at, $job, 'Nothing was put back: ' . $is . ' is there again, so somebody uses it. The copy stays until ' . wp_date( 'Y-m-d', $job['done'] + self::DAYS * DAY_IN_SECONDS ) . '.' );
			}
		}
		self::go_to( $at, 'build' );
		return true;
	}

	/**
	 * Undo: build one part beside its place, and compare it with the copy.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_build( $at, $job ) {
		$n = $at['n'];
		while ( isset( $job['things'][ $n ] ) && ! in_array( $job['things'][ $n ]['kind'], array( 'table', 'rows', 'folder' ), true ) ) {
			++$n;
		}
		if ( ! isset( $job['things'][ $n ] ) ) {
			self::go_to( $at, 'swap' );
			return true;
		}
		$t     = $job['things'][ $n ];
		$table = 'folder' !== $t['kind'];
		if ( 'rows' === $t['kind'] ) {
			$t['shape'] = self::bare( $t['shape'] );
		}
		$part  = $n === $at['n'] ? $at['part'] : 0;
		$after = $n === $at['n'] ? self::after( $at ) : array();
		$new   = $table ? self::table( 'new', $at['key'], $n ) : self::folder( 'new', $at['key'], $n );
		$ok    = true;
		if ( ! $part ) {
			$ok = $table ? GuardNgin_Clean_Copy::make( $t['name'], $new, $t['shape'] ) : GuardNgin_Clean_Files::place() && GuardNgin_Clean_Files::delete( $new );
		}
		$copy = $ok ? GuardNgin_Clean_Copy::get( $at['key'], $n, $part ) : null;
		self::here( 'build' );
		$ok   = $copy && ( $table ? GuardNgin_Clean_Copy::fill( $new, $t['shape'], $copy['raw'] ) : GuardNgin_Clean_Files::fill( $new, $copy['raw'] ) );
		$last = $part + 1 >= $t['parts'];
		$p    = array( 'last' => array() );
		if ( $ok && $table ) {
			$p  = self::again( $t, $new, $after, $at['key'], $n, $part );
			$ok = $p && ( ! $last || 'rows' === $t['kind'] || GuardNgin_Clean_Copy::same( $t['name'], $new, $t['shape'], true ) );
		}
		if ( ! $ok ) {
			return self::not_as_it_was( $at, $job, $t );
		}
		self::here( 'built' );
		if ( $last && ! $table ) {
			// A large file is in several parts, so a folder can be compared only when all of it is there.
			self::go_to( $at, 'verify', $n );
		} else {
			$last ? self::go_to( $at, 'build', $n + 1 ) : self::go_to( $at, 'build', $n, $part + 1, array( 'after' => $p['last'] ) );
		}
		return true;
	}

	/**
	 * Undo: is a folder that was built the same as the copy?
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_verify( $at, $job ) {
		$n    = $at['n'];
		$t    = $job['things'][ $n ];
		$part = $at['part'];
		$last = $part + 1 >= $t['parts'];
		$p    = self::again( $t, self::folder( 'new', $at['key'], $n ), self::after( $at ), $at['key'], $n, $part );
		if ( ! $p || ( $last && $p['more'] ) ) {
			return self::not_as_it_was( $at, $job, $t );
		}
		$last ? self::go_to( $at, 'build', $n + 1 ) : self::go_to( $at, 'verify', $n, $part + 1, array( 'after' => $p['last'] ) );
		return true;
	}

	/**
	 * Undo: something does not come out of the copy as it was.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @param array $t   Thing.
	 * @return bool
	 */
	private static function not_as_it_was( $at, $job, $t ) {
		return self::undo_stops( $at, $job, 'Nothing was put back: ' . self::what( $t ) . ' did not come out of the copy as it was. The copy stays. Press "Need help?" and tell us.' );
	}

	/**
	 * Undo: put everything at its place.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_swap( $at, $job ) {
		global $wpdb;
		self::here( 'swap' );
		$names = array();
		foreach ( $job['things'] as $n => $t ) {
			$new = self::table( 'new', $at['key'], $n );
			if ( 'table' === $t['kind'] && self::is_table( $new ) ) {
				if ( self::is_table( $t['name'] ) ) {
					return self::undo_stops( $at, $job, 'Nothing was put back: the table ' . $t['name'] . ' is there again, so somebody uses it.' );
				}
				$names[] = "`$new` TO `{$t['name']}`";
			}
		}
		if ( $names && false === $wpdb->query( 'RENAME TABLE ' . implode( ', ', $names ) ) ) { // phpcs:ignore WordPress.DB
			return false;
		}
		self::here( 'swapped' );
		foreach ( $job['things'] as $n => $t ) {
			$new = 'folder' === $t['kind'] ? self::folder( 'new', $at['key'], $n ) : '';
			if ( $new && file_exists( $new ) && ! GuardNgin_Clean_Files::move( $new, $t['name'] ) ) {
				return false;
			}
		}
		self::here( 'folders swapped' );
		foreach ( $job['things'] as $n => $t ) {
			$new = self::table( 'new', $at['key'], $n );
			if ( 'rows' === $t['kind'] && self::is_table( $new ) && ! GuardNgin_Clean_Moved::rows_in( $t, $new ) ) {
				return false;
			}
			self::here( 'rows in' );
		}
		if ( ! self::light_in( $at['key'], $job ) ) {
			return false;
		}
		self::here( 'light swapped' );
		$say = 'Everything is back that ' . GuardNgin_Clean_List::one( $job['slug'] )['name'] . ' had here: ' . self::say( $job ) . '.';
		if ( $job['worker'] ) {
			$say = 'The plugin ManageWP Worker is back.' . self::plugins_on( $job, $job['moved'] );
		} elseif ( $job['moved'] ) {
			$say = 'Back: ' . self::say( $job ) . '.' . self::plugins_on( $job, $job['moved'] );
		}
		if ( self::has( $job, 'secrets' ) ) {
			$say .= ' Its keys were not kept, so connect this website in ManageWP again.';
		}
		if ( $job['worker'] ) {
			// It would be asked again at once, or go again by itself.
			delete_option( self::OURS );
		}
		GuardNgin_Clean_Copy::forget( $at['key'] );
		self::keep( $at['key'], null );
		self::place( null );
		GuardNgin_Clean_Files::leave();
		if ( self::$waits ) {
			self::$end = array( 'ok' => true, 'message' => $say );
		} else {
			GuardNgin_Fixes::taken_back( isset( $job['line'] ) ? $job['line'] : '' );
		}
		GuardNgin_Clean_Look::refresh( $job['slug'] );
		return false;
	}

	// ---------------------------------------------------------------- Settings and timed jobs.

	/**
	 * Settings as they are in the database, byte for byte.
	 *
	 * @param array $names Names.
	 * @return array|null List of name, value, autoload.
	 */
	private static function options( $names ) {
		global $wpdb;
		if ( ! $names ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, CAST( option_value AS BINARY ), autoload FROM $wpdb->options WHERE option_name IN (" . implode( ', ', array_fill( 0, count( $names ), '%s' ) ) . ') ORDER BY option_name', $names ), ARRAY_N ); // phpcs:ignore WordPress.DB
		return $wpdb->last_error || ! is_array( $rows ) ? null : $rows;
	}

	/**
	 * Forget settings that WordPress keeps in memory.
	 *
	 * @param array $names Names.
	 */
	private static function flush( $names ) {
		foreach ( $names as $name ) {
			wp_cache_delete( $name, 'options' );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Delete settings, each one only when it is still as in the copy.
	 *
	 * @param array $rows See options().
	 * @return bool Are all of them gone?
	 */
	private static function options_out( $rows ) {
		global $wpdb;
		foreach ( $rows as $row ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name = %s AND SHA2( CAST( option_value AS BINARY ), 256 ) = %s", $row[0], hash( 'sha256', $row[1] ) ) );
		}
		$names = array_column( $rows, 0 );
		self::flush( $names );
		return array() === self::options( $names );
	}

	/**
	 * Put settings back that are not there.
	 *
	 * @param array $rows See options().
	 * @return bool Is each one there as in the copy?
	 */
	private static function options_in( $rows ) {
		global $wpdb;
		$charset = preg_replace( '~\W~', '', (string) $wpdb->get_col_charset( $wpdb->options, 'option_value' ) );
		$names   = array_column( $rows, 0 );
		foreach ( $rows as $row ) {
			$value = '' === $row[1] ? "''" : ( $charset ? '_' . $charset . ' ' : '' ) . "x'" . bin2hex( $row[1] ) . "'";
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) SELECT %s, ", $row[0] ) . $value . $wpdb->prepare( ', %s FROM DUAL', $row[2] ) ); // phpcs:ignore WordPress.DB
		}
		self::flush( $names );
		$now = array_column( (array) self::options( $names ), null, 0 );
		foreach ( $rows as $row ) {
			// Another value of now stays: somebody uses it. Only a missing one is a failure.
			if ( ! isset( $now[ $row[0] ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Timed jobs with these names.
	 *
	 * @param array $names Names.
	 * @return array List of time, name, key, and what WordPress keeps of it.
	 */
	private static function timers( $names ) {
		wp_cache_delete( 'alloptions', 'options' );
		$out = array();
		foreach ( (array) _get_cron_array() as $time => $hooks ) {
			foreach ( array_intersect_key( (array) $hooks, array_flip( $names ) ) as $hook => $all ) {
				foreach ( $all as $key => $one ) {
					$out[] = array( $time, $hook, $key, $one );
				}
			}
		}
		return $out;
	}

	/**
	 * Take timed jobs out.
	 *
	 * @param array $rows See timers().
	 * @return bool
	 */
	private static function timers_out( $rows ) {
		foreach ( $rows as $row ) {
			if ( has_action( $row[1] ) ) {
				return false;
			}
			wp_unschedule_event( $row[0], $row[1], $row[3]['args'] );
		}
		return ! array_intersect( array_map( 'serialize', self::timers( array_unique( array_column( $rows, 1 ) ) ) ), array_map( 'serialize', $rows ) );
	}

	/**
	 * Put timed jobs back. Not with the function of WordPress: it refuses a rhythm that only the removed plugin knew.
	 *
	 * @param array $rows See timers().
	 * @return bool
	 */
	private static function timers_in( $rows ) {
		wp_cache_delete( 'alloptions', 'options' );
		$all = (array) _get_cron_array();
		foreach ( $rows as $row ) {
			$all += array( $row[0] => array() );
			if ( ! isset( $all[ $row[0] ][ $row[1] ][ $row[2] ] ) ) {
				$all[ $row[0] ][ $row[1] ][ $row[2] ] = $row[3];
			}
		}
		uksort( $all, 'strnatcasecmp' );
		_set_cron_array( $all );
		return ! array_diff( array_map( 'serialize', $rows ), array_map( 'serialize', self::timers( array_unique( array_column( $rows, 1 ) ) ) ) );
	}

	// ---------------------------------------------------------------- The website, and the end.

	/**
	 * Does a page open?
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	private static function opens( $url ) {
		$r = GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), $url ), array( 'timeout' => GuardNgin_Job::cap( 8 ) ) );
		return $r['code'] >= 200 && $r['code'] < 400 && false !== stripos( $r['body'], '</html>' ) && false === stripos( $r['body'], 'There has been a critical error' );
	}

	/**
	 * Copies whose time is over.
	 *
	 * @param int|null $now Time.
	 */
	public static function expire( $now = null ) {
		$now = null === $now ? time() : $now;
		$at  = self::at();
		// Parts of a job that ended before its clean-up, and that could not be deleted in that request.
		GuardNgin_Clean_Copy::only( array_map( 'strval', array_keys( self::jobs() ) ) );
		foreach ( self::jobs() as $key => $job ) {
			if ( 'done' !== $job['state'] || $job['done'] > $now - self::DAYS * DAY_IN_SECONDS || ( $at && $at['key'] === $key ) || ! GuardNgin_Clean_Copy::forget( $key ) ) {
				continue;
			}
			self::keep( $key, null );
			GuardNgin_Clean_Moved::is( $job['slug'] ) && GuardNgin_Clean_Moved::mean( $job['slug'] );
			GuardNgin_Events::add( 'fix', GuardNgin_Clean_List::FIX . $job['slug'], 'info', 'A copy was deleted after ' . self::DAYS . ' days: what ' . GuardNgin_Clean_List::one( $job['slug'] )['name'] . ' had left', array( 'ok' => true, 'by' => 'automatic', 'message' => 'Undo is not possible any more.' ) );
		}
	}

	/**
	 * A person keeps ManageWP.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function keep_worker() {
		update_option( self::KEEP, time(), false );
		return array( 'ok' => true, 'message' => 'ManageWP stays. GuardNgin does not ask again.', 'old' => array(), 'new' => array() );
	}

	/**
	 * What History says about a line whose job still runs.
	 *
	 * @param array $line Line.
	 * @return string Empty = the line says it itself.
	 */
	public static function unfinished( $line ) {
		$key  = isset( $line['new']['job'] ) ? $line['new']['job'] : '';
		$at   = get_option( GuardNgin_Clean_Timer::AT );
		$jobs = get_option( self::JOBS );
		$runs = $key && ( ( isset( $at['key'] ) && $at['key'] === $key ) || ( isset( $jobs[ $key ] ) && 'done' !== $jobs[ $key ]['state'] ) );
		return $runs ? 'Not finished yet. GuardNgin goes on by itself.' : '';
	}

	/**
	 * GuardNgin is switched off. Nothing stays half done: what is only moved aside goes back now.
	 */
	public static function leave() {
		wp_clear_scheduled_hook( GuardNgin_Clean_Timer::HOOK );
		if ( ! array_diff( array_column( self::jobs(), 'state' ), array( 'done' ) ) && ! self::at() ) {
			return;
		}
		// Another request may be in the middle of it. It works for some seconds only, and nobody goes on after that.
		$lock = GuardNgin_Lock::take();
		for ( $n = 0; $n < 25 && ! $lock; $n++ ) {
			sleep( 1 );
			$lock = GuardNgin_Lock::take();
		}
		GuardNgin_Events::own(
			static function () {
				self::stop_all();
			},
			'clean-up'
		);
		GuardNgin_Lock::give( $lock );
		wp_clear_scheduled_hook( GuardNgin_Clean_Timer::HOOK );
	}

	/** The work of leave(). */
	private static function stop_all() {
		foreach ( self::jobs() as $key => $job ) {
			if ( 'wait' === $job['state'] ) {
				self::keep( $key, null );
				self::tell( $key, $job['slug'], false, 'GuardNgin was switched off before it began. Nothing was deleted.' );
			}
		}
		$at = self::at();
		if ( ! $at ) {
			self::next();
			$at = self::at();
		}
		for ( $n = 0; $at && $n < 20; $n++ ) {
			$jobs = self::jobs();
			if ( isset( $jobs[ $at['key'] ] ) && in_array( $at['step'], array( 'look', 'build', 'verify' ), true ) ) {
				self::undo_stops( $at, $jobs[ $at['key'] ], 'GuardNgin was switched off. Nothing was put back.' );
			} elseif ( ! in_array( $at['step'], array( 'drop', 'swap', 'back' ), true ) ) {
				self::go_to( $at, 'back', 0, 0, array( 'why' => 'GuardNgin was switched off during the clean-up, so everything is as before.' ) );
			}
			self::go();
			$at = self::at();
		}
	}
}
