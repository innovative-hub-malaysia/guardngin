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
 * Lane 156: a plugin or a theme itself can go the same way, see GuardNgin_Goes. Such a job has "whole": kind, what, dirs, files, on, as
 * GuardNgin_Goes::units() gives them, and its folders have "unit". WordPress would run the uninstall of the plugin when it deletes it,
 * and then the settings would be gone before they are in a copy. So GuardNgin never lets WordPress do it.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-clock.php';

// In the request that updates GuardNgin, the list of the files to load is still the one of the version before.
require_once __DIR__ . '/class-guardngin-quiet.php';
require_once __DIR__ . '/class-guardngin-text.php'; // lane 156
foreach ( array( 'timer', 'list', 'copy', 'files', 'proof', 'look', 'moved' ) as $guardngin_file ) {
	require_once __DIR__ . '/class-guardngin-clean-' . $guardngin_file . '.php';
}
require_once __DIR__ . '/class-guardngin-clean-now.php'; // lane clean-progress
// lane 156
foreach ( array( 'goes', 'goes-use', 'goes-backup', 'goes-set', 'goes-own' /* lane resmush */, 'goes-page' /* lane sitemap-page */, 'clean-guard' /* lane deletions-safe */, 'redirect-auto' ) as $guardngin_file ) {
	require_once __DIR__ . '/class-guardngin-' . $guardngin_file . '.php';
}

/**
 * Class GuardNgin_Clean
 */
class GuardNgin_Clean {

	/** Option: all jobs, key => slug, state (wait, run, done), things and more. The list of what Undo can put back. */
	const JOBS = 'guardngin_clean_jobs';

	/** Option: plugin of the list => when GuardNgin saw for the first time that it is gone. */
	const SEEN = 'guardngin_clean_seen';

	/**
	 * Option: plugin of the list => table => print and its time. Of a table for which the database does not say when somebody wrote into it, see
	 * marks(). So many tables for each plugin.
	 */
	const PRINTS = 'guardngin_clean_prints';
	const PRINTED = 1000;

	/** Option: somebody decided to keep ManageWP, and when. */
	const KEEP = 'guardngin_managewp_keep';

	/** Days that a copy stays. */
	const DAYS = 30;

	/** lane rests-self: so many days tables and folders wait, and so many days nobody may have written into them. See late(). */
	const CALM = 7;

	/** The most that one job copies: before it is packed, and packed. And all copies together. */
	const RAW    = 200 * MB_IN_BYTES;
	const PACKED = 50 * MB_IN_BYTES;
	const ALL    = 150 * MB_IN_BYTES;

	/** Why something stays that is larger than this. */
	const LARGE = self::SIZE;

	/** How it begins in every version. Messages that are saved are known by this. */
	const SIZE = 'too large for an own copy';

	/** When nobody but our team can do something with a copy. */
	const ASK  = ' Press "Need help?" and tell us.';
	const HELP = ' Is something missing?' . self::ASK;

	/** So often PHP may be killed at the same place. */
	const TRIES = 5;

	/** lane clean-progress: seconds until the next piece, when a visitor starts it. */
	const NEXT = 20;

	/** lane clean-progress: the same after a click. Whoever clicked has the page open, and it asks for the next piece, see GuardNgin_Clean_Now::push(). */
	const CLICK = 5;

	/** lane slow: so many requests ask a page that gives no answer. */
	const SILENT = 3;

	/** join holes: every reason that a page gave after the clean-up begins with this. */
	const PAGE = 'After the clean-up ';

	/** lane deletions-safe: the guard brought the folder back. */
	const BROKE = self::PAGE . 'a page of the website did not open as before, so everything was put back.';

	/** lane deletions-safe: no request to the website came past the guard, or PHP does not forget. */
	const UNSURE = 'GuardNgin could not make sure that the website works without it, so everything was put back.';

	/** Why the last step goes back after it began. */
	const LESS = 'Somebody deleted the copy or a part of it during the last step, so GuardNgin stopped and put back what was still there.';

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
	 * All jobs, or the place, for everything that writes or deletes. For WordPress a question without an answer is an option that
	 * is not there, and that looks like "no jobs".
	 *
	 * @param string $name Option.
	 * @return array|null Empty = it is not there. Null = the database did not answer.
	 */
	public static function sure( $name = self::JOBS ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT 1 AS here, ( SELECT option_value FROM $wpdb->options WHERE option_name = %s ) AS v", $name ), ARRAY_A );
		if ( empty( $row['here'] ) ) {
			return null;
		}
		// Broken is the same as lost: found() brings the jobs back.
		$all = @unserialize( (string) $row['v'], array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP
		return is_array( $all ) ? $all : array();
	}

	/**
	 * A copy whose job is not in the list: somebody deleted the list, or brought an older one back. The note beside the copy has the
	 * job, so Undo works again, and the copy goes when its own days are over.
	 *
	 * @param string $key Key.
	 * @return array|null|false Job. Null = there is no such copy. False = the database did not answer, so nobody knows.
	 */
	private static function found( $key ) {
		$copies = GuardNgin_Clean_Copy::there();
		$aside  = self::asides();
		$note   = null === $copies || null === $aside ? false : self::noted( $key );
		if ( false === $note || ( ! isset( $copies[ $key ] ) && ! isset( $aside[ $key ] ) ) ) {
			return $note;
		}
		$job = isset( $note['done'] ) || ! empty( $note['slug'] ) ? array( 'lit' => 2 ) + $note : self::unknown( $key );
		if ( ! $job ) {
			return false;
		}
		$job['found'] = time();
		return self::keep( $key, $job ) ? $job : false;
	}

	/**
	 * Read the note beside a copy.
	 *
	 * @param string $key Key.
	 * @return array|null|false Job. Null = there is no note. False = the database did not answer. Without "done" and with an empty
	 *                          slug: there is one, and nobody can read it.
	 */
	private static function noted( $key ) {
		$note = GuardNgin_Clean_Copy::get( $key, GuardNgin_Clean_Copy::NOTE, 0 );
		if ( ! $note && $GLOBALS['wpdb']->last_error ) {
			return array() === GuardNgin_Clean_Copy::there() ? null : false; // The table for copies is made when it is needed.
		}
		$is = $note ? true : GuardNgin_Clean_Copy::has( $key, GuardNgin_Clean_Copy::NOTE, 1 );
		if ( ! $is ) {
			return null === $is ? false : null;
		}
		$job = $note ? unserialize( $note['raw'], array( 'allowed_classes' => false ) ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		return isset( $job['slug'], $job['state'], $job['things'] ) && ( isset( $job['done'] ) || '' !== $job['slug'] ) && ( '' === $job['slug'] || GuardNgin_Clean_List::one( $job['slug'] ) ) ? $job : array( 'slug' => '', 'state' => 'done', 'things' => array() );
	}

	/**
	 * A copy, or something that is moved aside, and nobody knows what it is of or since when it is there. Its days begin now.
	 *
	 * @param string $key Key.
	 * @return array|false Job. False = the database did not answer.
	 */
	private static function unknown( $key ) {
		$aside = self::asides();
		if ( null === $aside || ! GuardNgin_Clean_Copy::ready() ) {
			return false;
		}
		$aside = isset( $aside[ $key ] ) ? $aside[ $key ] : array();
		$job   = array( 'slug' => '', 'state' => 'done', 'done' => time(), 'found' => time(), 'things' => array(), 'aside' => array_keys( $aside ), 'names' => array_merge( array(), ...array_values( $aside ) ) );
		return GuardNgin_Clean_Copy::note( $key, $job, $job['done'] ) ? $job : false;
	}

	/**
	 * Everything that is moved aside now.
	 *
	 * @return array|null Key of the job => number of the thing => names. Null = the database did not answer.
	 */
	private static function asides() {
		global $wpdb;
		$start = self::table( 'old', '', '' );
		$start = substr( $start, 0, -1 );
		$names = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $start ) . '%' ) );
		if ( $wpdb->last_error ) {
			return null;
		}
		$out = array();
		foreach ( (array) $names as $name ) {
			if ( 0 === stripos( (string) $name, $start ) && preg_match( '~^(\w+)_(\d+)$~D', substr( $name, strlen( $start ) ), $m ) ) {
				$out[ $m[1] ][ (int) $m[2] ][] = 'the table ' . $name;
			}
		}
		$dir  = dirname( self::folder( 'old', '', '' ) );
		$dirs = is_dir( $dir ) ? (array) scandir( $dir ) : array();
		$ours = null;
		if ( is_multisite() && $dirs ) {
			// All websites of a network have this folder together, and what another one put there can be the only copy.
			$jobs   = self::sure();
			$copies = GuardNgin_Clean_Copy::there();
			if ( null === $jobs || null === $copies ) {
				return null;
			}
			$ours = $out + $jobs + $copies;
		}
		foreach ( $dirs as $name ) {
			if ( preg_match( '~^old-(\w+)-(\d+)$~D', (string) $name, $m ) && ( null === $ours || isset( $ours[ $m[1] ] ) ) ) {
				$out[ $m[1] ][ (int) $m[2] ][] = 'the folder ' . GuardNgin_Tools::short( $dir . '/' . $name );
			}
		}
		return $out;
	}

	/**
	 * Which parts of a copy does a job know?
	 *
	 * @param array $job Job.
	 * @return string[]
	 */
	private static function parts( $job ) {
		return array_map(
			static function ( $t ) {
				return $t['kind'] . ' ' . $t['parts'];
			},
			$job['things']
		);
	}

	/**
	 * The list of jobs can be older than the website: somebody brought back the table of settings of an hour ago, and no other one.
	 * Then the job seems to be before its copy, and the tables are gone. The note beside the copy is written right before something is
	 * moved or deleted, so it wins. Asked before every step: no step may write over a copy that is the only one.
	 *
	 * @param string $key Key.
	 * @param array  $job Job in the list.
	 * @return array|null|false The job as it really is, and the list and the place say the same. Null = there is nothing of it any more.
	 *                          False = the database did not answer.
	 */
	private static function settle( $key, $job ) {
		$at   = self::at();
		$at   = $at && $at['key'] === $key ? $at : null;
		$step = $at ? $at['step'] : '';
		$note = self::noted( $key );
		if ( false === $note ) {
			return false;
		}
		$over = 'done' === $job['state'];
		$sure = $over || ! empty( $job['gone'] );
		if ( $note && '' === $note['slug'] && ( $sure || in_array( $step, array( 'site' /* lane sitemap-page */, 'off', 'away', 'compare', 'light', 'test', 'sure', 'drop' ), true ) ) ) {
			$note = null; // Nobody can read it, and the list knows enough.
		}
		$older = $note && ! $over && ( 'done' === $note['state'] || ( ! $sure && ( ! empty( $note['gone'] ) || self::parts( $note ) !== self::parts( $job ) ) ) );
		if ( $older ) {
			// What the note does not say: have the settings been deleted since?
			$job = '' === $note['slug'] && ! isset( $note['done'] ) ? self::unknown( $key ) : array( 'lit' => 2 ) + $note;
			if ( ! $job || ! self::keep( $key, $job ) ) {
				return false;
			}
		}
		$to  = $step;
		$why = 'An older list of the clean-ups came back, so GuardNgin stopped, and everything is as before.';
		if ( 'done' === $job['state'] ) {
			$over = true;
			$to   = ! $older && in_array( $step, array( 'look', 'build', 'verify', 'swap', 'drop', 'back' ), true ) ? $step : '';
		} elseif ( ! empty( $job['gone'] ) ) {
			$to = 'drop';
		} elseif ( $older || ( $note && ( in_array( $step, array( 'moved', 'prove', 'pages' ), true ) || ( 'copy' === $step && isset( $job['things'][ $at['n'] ] ) ) ) ) ) {
			$to = 'back';
		}
		if ( ! $note && ( $sure || in_array( $step, array( 'light', 'test', 'sure', 'drop' ), true ) ) ) {
			$copies = GuardNgin_Clean_Copy::there();
			if ( null === $copies ) {
				return false;
			}
			if ( ! isset( $copies[ $key ] ) && $over ) {
				// Undo has brought everything back already, or somebody deleted the copy.
				if ( ! self::keep( $key, null ) ) {
					return false;
				}
				if ( $at ) {
					self::place( null );
					self::tell( $key, $job['slug'], false, 'There is no copy of it any more, so GuardNgin stopped.' );
				}
				return null;
			}
			if ( ! isset( $copies[ $key ] ) ) {
				$to  = 'back';
				$why = 'The copy of it is gone, so GuardNgin stopped, and everything is as before.';
				if ( ! empty( $job['gone'] ) ) {
					// What is still aside is the only one now. So it does not go forward any more, see step_back().
					$job['gone'] = false;
					self::keep( $key, $job );
					$step = 'drop';
				}
				if ( isset( $job['gone'] ) ) {
					$why = self::LESS;
				}
			}
		}
		if ( $at && $to !== $step ) {
			$to ? self::go_to( $at, $to, 0, 0, 'back' === $to ? array( 'why' => $why ) : array() ) : self::place( null );
		}
		return $job;
	}

	/**
	 * The same job with the folders of this website. After a move they are at another path, and the old path can be the one of another
	 * website on the same server: GuardNgin never touches that one.
	 *
	 * @param array $job Job.
	 * @return array|null Null = its tables have names that do not belong to this website, or nobody knows where a folder belongs.
	 */
	private static function at_home( $job ) {
		$prefix = $GLOBALS['wpdb']->prefix;
		$dirs   = array();
		foreach ( array_keys( GuardNgin_Clean_List::one( $job['slug'] )['folders'] ) as $path ) {
			$dirs[ $path ] = WP_CONTENT_DIR . '/' . $path;
		}
		foreach ( empty( $job['whole'] ) ? $job['plugins'] : array() as $file ) { // lane 156: those have "unit"
			$dirs[ dirname( $file ) ] = WP_PLUGIN_DIR . '/' . dirname( $file );
		}
		if ( $job['worker'] ) {
			$dirs[ GuardNgin_Clean_Proof::LOADER ] = WPMU_PLUGIN_DIR . '/' . GuardNgin_Clean_Proof::LOADER;
		}
		foreach ( $job['things'] as $n => $t ) {
			$is = '';
			foreach ( 'folder' === $t['kind'] ? $dirs : array() as $end => $dir ) {
				$is = substr( $t['name'], - strlen( '/' . $end ) ) === '/' . $end ? $dir : $is;
			}
			if ( isset( $t['unit'] ) ) {
				$is = GuardNgin_Goes::paths( array( 'kind' => $job['whole']['kind'], 'dirs' => array( $t['unit'] ) ) )[0]; // lane 156
			}
			if ( 'folder' === $t['kind'] ) {
				$job['things'][ $n ]['name'] = $is;
			}
			$table = in_array( $t['kind'], array( 'table', 'rows' ), true );
			if ( ( 'folder' === $t['kind'] && '' === $is ) || ( $table && ( 0 !== strpos( $t['name'], $prefix ) || ( isset( $job['prefix'] ) && $job['prefix'] !== $prefix ) ) ) ) {
				return null;
			}
		}
		return $job;
	}

	/**
	 * A job that is not for this website as it is now, see at_home(). Nothing is touched, and a person hears of it.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 */
	private static function elsewhere( $at, $job ) {
		$why = 'This website was moved, and its tables have other names now. GuardNgin touches only its own, so it stopped.';
		if ( in_array( $at['step'], array( 'look', 'build', 'verify', 'swap' ), true ) ) {
			self::undo_stops( $at, $job, 'Nothing was put back. ' . $why . ' The copy stays until ' . self::until( $job ) . '.' . self::ASK );
			return;
		}
		$job['done'] = time(); // What is aside has its days too, see expire().
		self::ends( $at, $job, false, self::keeps( $job, $why . ' What it has stays until ' . self::until( $job ) . '.' ), true );
	}

	/**
	 * Not finished with it: something is not at its place, or not as it was. The copy has its days like every one, and a person sees it.
	 *
	 * @param array  $job Job, with "done".
	 * @param string $say What is not as before.
	 * @return string The same for a person.
	 */
	private static function keeps( $job, $say ) {
		$job['state'] = 'done';
		$job['left']  = $say . self::HELP;
		self::save( $job );
		self::note( $job, $job['done'] );
		return $job['left'];
	}

	/**
	 * Write the job beside its copy.
	 *
	 * @param array $job  Job.
	 * @param int   $time The days of the copy count from here.
	 * @return bool
	 */
	private static function note( $job, $time ) {
		$key = $job['key'];
		unset( $job['key'] );
		return GuardNgin_Clean_Copy::note( $key, $job, $time );
	}

	/**
	 * Save one job, or take it out.
	 *
	 * @param string     $key Key.
	 * @param array|null $job Job.
	 * @return bool Is it saved?
	 */
	private static function keep( $key, $job ) {
		$all = self::sure();
		if ( null === $all ) {
			return false; // A new list would be without the others.
		}
		GuardNgin_Lock::fresh( self::JOBS ); // WordPress writes nothing when its memory says that it is there already.
		if ( $job ) {
			$all[ $key ] = $job;
		} else {
			unset( $all[ $key ] );
		}
		$all ? update_option( self::JOBS, $all, false ) : delete_option( self::JOBS );
		$now = self::sure();
		return null !== $now && ( $job ? isset( $now[ $key ] ) && $now[ $key ] === $job : ! isset( $now[ $key ] ) );
	}

	/**
	 * Nobody needs this copy any more: everything is as before, or back. What cannot be deleted in this request goes with expire().
	 *
	 * @param string $key Key.
	 * @param array  $job Job.
	 */
	private static function no_copy( $key, $job ) {
		self::keep( $key, array( 'slug' => $job['slug'], 'state' => 'done', 'done' => 1, 'over' => true, 'things' => array() ) ) && GuardNgin_Clean_Copy::forget( $key ) && self::keep( $key, null );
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
	 * Is a clean-up at work? One that comes to no end again and again does not count: nothing else would ever have its turn.
	 *
	 * @return bool
	 */
	public static function is_on() {
		$at = self::at();
		return $at && ( ! isset( $at['tries'] ) || $at['tries'] < 3 );
	}

	/**
	 * Is the website in the middle of a change: the plugin is off, and its things are moved aside or come back, without a test at the end?
	 *
	 * @return bool
	 */
	public static function is_half() {
		$at = self::at();
		// join 160: in "site" the first change is done when n is not 0 any more.
		return $at && ( in_array( $at['step'], array( 'away', 'compare', 'light', 'test', 'back', 'swap' ), true ) || ( 'site' === $at['step'] && $at['n'] ) );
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
		$at['on'] = time(); // lane clean-progress: the last sign of it, see GuardNgin_Clean_Now.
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
	 * Is the plugin ManageWP Worker installed?
	 *
	 * @return bool
	 */
	public static function has_worker() {
		return GuardNgin_Sight::is_file( WP_PLUGIN_DIR . '/' . GuardNgin_Clean_Proof::WORKER );
	}

	/**
	 * Since when is a plugin gone? When nobody knows it, the time of now is noted, and it counts from there.
	 *
	 * @param string $slug Name in the list.
	 * @return int
	 */
	public static function since( $slug ) {
		$all = get_option( self::SEEN );
		$all = is_array( $all ) ? $all : array();
		if ( empty( $all[ $slug ] ) ) {
			$all[ $slug ] = time();
			GuardNgin_Site::readonly() || update_option( self::SEEN, $all, false );
		}
		return (int) $all[ $slug ];
	}

	/**
	 * Remember which plugins are gone.
	 *
	 * @param array $slugs Those that are gone now and left something.
	 */
	public static function saw( $slugs ) {
		if ( GuardNgin_Site::readonly() ) {
			return;
		}
		$old = get_option( self::SEEN );
		$old = is_array( $old ) ? $old : array();
		$new = array_intersect_key( $old, array_flip( $slugs ) ) + array_fill_keys( $slugs, time() );
		if ( $new != $old ) { // phpcs:ignore Universal.Operators.StrictComparisons -- the order does not matter.
			$new ? update_option( self::SEEN, $new, false ) : delete_option( self::SEEN );
		}
		$old = get_option( self::PRINTS );
		self::print_all( array_intersect_key( is_array( $old ) ? $old : array(), $new ) );
	}

	/**
	 * Keep the prints, see PRINTS.
	 *
	 * @param array $new All of them.
	 */
	private static function print_all( $new ) {
		if ( ! GuardNgin_Site::readonly() && get_option( self::PRINTS, array() ) !== $new ) {
			$new ? update_option( self::PRINTS, $new, false ) : delete_option( self::PRINTS );
		}
	}

	/**
	 * Did somebody write into tables for which the database does not know the time? InnoDB forgets it at each start of the database, so no
	 * time is not "nobody". GuardNgin keeps a small print of such a table and compares it after some days, see CALM.
	 *
	 * @param string   $slug   Name in the list.
	 * @param string[] $tables Those without a time.
	 * @param string[] $all    All tables of the plugin.
	 * @return array|null late = table => time of the print that is not right any more. calm = until when it waits for the next look at a
	 *                    print, 0 = all are the same as before. Null = the database did not answer.
	 */
	private static function marks( $slug, $tables, $all ) {
		$kept = get_option( self::PRINTS );
		$kept = is_array( $kept ) ? $kept : array();
		$old  = isset( $kept[ $slug ] ) ? array_intersect_key( $kept[ $slug ], array_flip( $all ) ) : array();
		$new  = $old;
		$late = array();
		$calm = 0;
		foreach ( $tables as $table ) {
			if ( ! isset( $old[ $table ] ) || $old[ $table ][1] <= time() - self::CALM * DAY_IN_SECONDS ) {
				$is = GuardNgin_Clean_Copy::mark( $table );
				if ( null === $is ) {
					return null;
				}
				if ( isset( $old[ $table ] ) && $old[ $table ][0] === $is ) {
					continue;
				}
				if ( isset( $old[ $table ] ) ) {
					$late[ $table ] = $old[ $table ][1];
				}
				$new[ $table ] = array( $is, time() );
			}
			$calm = max( $calm, $new[ $table ][1] + self::CALM * DAY_IN_SECONDS );
		}
		$kept[ $slug ] = array_slice( $new, -self::PRINTED, null, true );
		self::print_all( array_filter( $kept ) );
		return array( 'late' => $late, 'calm' => $calm );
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
	 * join holes: which plugin or theme is being deleted or brought back at this moment? No update begins meanwhile. One that has not come to
	 * its end for a day holds no update back any more.
	 *
	 * @param string $slug Ask only for this one. Empty = all.
	 * @return string Its name. Empty = none.
	 */
	public static function busy( $slug = '' ) {
		$at   = self::at();
		$jobs = GuardNgin_Lock::fresh( self::JOBS, array() );
		foreach ( is_array( $jobs ) ? $jobs : array() as $key => $job ) {
			$here = $at && (string) $key === (string) $at['key'];
			if ( ( empty( $job['whole'] ) && empty( $job['worker'] ) ) || ( ! $here && 'done' === $job['state'] ) || ( '' !== $slug && $job['slug'] !== $slug ) ) {
				continue;
			}
			if ( max( isset( $job['made'] ) ? $job['made'] : 0, $here && isset( $at['time'] ) ? $at['time'] : 0 ) > time() - DAY_IN_SECONDS ) {
				return GuardNgin_Clean_List::one( $job['slug'] )['name'];
			}
		}
		return '';
	}

	/**
	 * join holes: when was the last plugin or theme deleted?
	 *
	 * @return int 0 = none, as far as the jobs say.
	 */
	public static function ended() {
		$jobs = GuardNgin_Lock::fresh( self::JOBS, array() );
		$last = 0;
		foreach ( is_array( $jobs ) ? $jobs : array() as $job ) {
			$last = ( ! empty( $job['whole'] ) || ! empty( $job['worker'] ) ) && isset( $job['done'] ) ? max( $last, (int) $job['done'] ) : $last;
		}
		return $last;
	}

	/**
	 * Clean up after one plugin. The caller has the lock.
	 *
	 * @param string $slug Name in the list.
	 * @param bool   $auto By itself.
	 * @return array ok, message, old, new.
	 */
	public static function start( $slug, $auto ) {
		$p      = GuardNgin_Clean_List::one( $slug );
		$worker = GuardNgin_Clean_List::WORKER === $slug && self::has_worker();
		$moved  = GuardNgin_Clean_Moved::is( $slug );
		// lane 156: the plugin or theme itself, not only what a removed one left. These and ManageWP are tried again in the next night.
		$goes   = ! $worker && ! $moved && GuardNgin_Goes::here( $slug );
		$no     = static function ( $why, $later = true ) use ( $worker, $goes ) {
			return array( 'ok' => false, 'message' => $why ) + ( $later ? array( 'later' => $worker || $goes ? 'night' : 1 ) : array() );
		};
		if ( self::runs( $slug ) ) {
			return $no( 'GuardNgin is working on this already. It goes on by itself.' );
		}
		$alarm = GuardNgin_Clean_Proof::alarm( $moved );
		if ( $alarm ) {
			return $no( $alarm );
		}
		if ( $moved && ( $auto || 'go' !== GuardNgin_Clean_Moved::ready( $slug ) ) ) {
			return $no( 'Nothing was deleted. The old enquiries can go when all of them have been in Form Vault for ' . GuardNgin_Clean_Moved::DAYS . ' days and a complete backup is newer than that.' );
		}
		$why = $goes ? '' : GuardNgin_Goes::busy( $auto && $worker ); // join holes: stops() asks it too.
		$why = '' === $why && $auto && $worker ? GuardNgin_Goes::halt() : $why;
		if ( '' !== $why ) {
			return $no( GuardNgin_Goes::NO . $why . '.' );
		}
		$why = $goes ? GuardNgin_Goes::stops( $slug, $auto ) : ( $worker ? GuardNgin_Goes_Backup::worker() : '' ); // lane 156
		if ( '' !== $why ) {
			return $no( $why );
		}
		if ( ! $worker && ! $moved && ! $goes && true !== GuardNgin_Clean_Proof::gone( $slug ) ) {
			return $no( self::stays( $slug ) . ' Nothing was deleted.' );
		}
		// lane 156: GuardNgin_Goes_Backup::worker_kept() decides about ManageWP.
		if ( $auto && ! $goes && ( GuardNgin_Clean_Proof::kept( $slug ) || ( $worker ? GuardNgin_Goes_Backup::worker_kept() : GuardNgin_Clean_Proof::rest( self::since( $slug ) ) ) ) ) { // lane rests-self: a day, not 30.
			return $no( 'This does not go by itself.' );
		}
		if ( GuardNgin_Clean_Copy::size() > self::ALL ) {
			return $no( 'The copies of earlier clean-ups are very large. Each one goes 30 days after its clean-up. Try it again then.' );
		}
		// A letter first: PHP makes a number of a key that has only digits.
		$key = 'c' . substr( hash( 'sha256', $slug . wp_rand() . microtime() ), 0, 7 );
		$job = array( 'slug' => $slug, 'light' => $auto && ! $worker && ! $goes, 'worker' => $worker, 'moved' => $moved, 'plugins' => $worker ? array( GuardNgin_Clean_Proof::WORKER ) : ( $moved ? GuardNgin_Clean_Moved::plugins( $slug ) : array() ), 'on' => array(), 'state' => 'wait', 'made' => time(), 'things' => array(), 'stay' => array(), 'packed' => 0, 'lit' => 0, 'prefix' => $GLOBALS['wpdb']->prefix );
		if ( $goes ) {
			// lane 156
			$unit = GuardNgin_Goes::unit( $slug );
			if ( ! $unit ) {
				return $no( GuardNgin_Goes::NO . $p['name'] . ' is not here any more, or somebody uses it again.' );
			}
			$job = array( 'plugins' => $unit['files'], 'name' => $unit['name'], 'version' => $unit['version'], 'whole' => array_intersect_key( $unit, array_flip( array( 'slug', 'kind', 'what', 'dirs', 'files', 'on' ) ) ) ) + $job;
		}
		$job['auto']  = (bool) $auto;
		$job['seals'] = array(); // fix undo-watch, see seal().
		foreach ( $job['plugins'] as $file ) {
			$job['seals'][] = self::seal( $key, 'plugins', $file );
		}
		foreach ( self::dirs( $job ) as $path ) {
			$job['seals'][] = self::seal( $key, 'folder', self::place_of( $path ) );
		}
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
		self::soon( self::CLICK ); // lane clean-progress: the plan from before the work is for a PHP that was killed.
		if ( $goes ) {
			return array( 'ok' => true, 'message' => 'GuardNgin is deleting ' . $p['name'] . '. It goes on by itself in a few minutes, and the end is in History. You can close this page.' ) + $new; // lane 156
		}
		return array( 'ok' => true, 'message' => ( $moved ? 'GuardNgin is deleting the old enquiries of ' : 'GuardNgin is cleaning up after ' ) . $p['name'] . '. It goes on by itself in a few minutes, and the end is in History. You can close this page.' ) + $new;
	}

	/** Start the next job that waits. */
	private static function next() {
		foreach ( self::jobs() as $key => $job ) {
			if ( 'done' === $job['state'] ) {
				continue;
			}
			// One that ran and has no place: PHP was killed right here, or somebody deleted the option. Then it goes back. Is the list
			// older than the website? go() asks that before the first step, see settle().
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
		GuardNgin_Clock::at( GuardNgin_Clean_Timer::HOOK, time() + $seconds ); // lane clean-progress: it reads the list of timers again first.
	}

	/**
	 * lane clean-progress. This request has done its piece, and there is more. Most of the time of a deletion was waiting for the next
	 * visitor. Now the website calls itself after a breath, in the same way as a round does it: not while it is slower than usual, and
	 * not while another website of this server is at work. When it cannot do that, the next visitor starts the next piece, as before.
	 *
	 * Also not when this request did not get further, and not on a slow website: there GuardNgin_Pace rests between two pages inside the
	 * request, and one request after the other would keep a place of the server busy nearly all the time.
	 *
	 * @param int         $else Seconds from now, when a visitor or an open page has to start it.
	 * @param string|null $was  See spot(), from the start of this request. Null = it began in this request.
	 */
	private static function soon( $else = self::NEXT, $was = null ) {
		$at   = self::at();
		$rest = GuardNgin_Pace::is_long() ? (int) ceil( GuardNgin_Pace::wait() ) : 0; // join 1517: a long rest, such as after a question without an answer.
		$slow = $rest || GuardNgin_Pace::is_slow();
		// $pause is set only by the tests: they stop PHP at a certain place, and no second request may go on behind that.
		$goes = ! self::$pause && ! $slow && self::spot() !== $was && ( ! $at || ! $at['tries'] );
		self::plan( $goes && GuardNgin_Schedule::chain_on() ? GuardNgin_Clock::BREATH : ( $slow ? max( self::NEXT, $else, $rest ) : $else ) );
	}

	/**
	 * lane clean-progress: how far is it?
	 *
	 * @return string Empty = nothing has a place.
	 */
	private static function spot() {
		$at = self::at();
		return $at ? implode( '|', array( $at['key'], $at['step'], $at['n'], $at['part'] ) ) : '';
	}

	/** Go on, from the timer. */
	public static function work() {
		if ( GuardNgin_Site::readonly() ) {
			return;
		}
		// Before the work: when PHP is killed, this one goes on.
		self::plan();
		if ( GuardNgin_Standard::at_work() || GuardNgin_Way_Home::is_updating() /* join 1.7.0 */ ) {
			return; // Lanes standard and cache: both test the website, and each one would take the change of the other for its own fault.
		}
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			self::plan( self::NEXT ); // lane clean-progress: a check is at work for some seconds. It waited for two minutes.
			return;
		}
		try {
			if ( null === self::sure( GuardNgin_Clean_Timer::AT ) ) {
				return; // Without an answer it would look as if nothing runs.
			}
			if ( ! GuardNgin_Pace::settle() ) {
				// join 1517: the website still rests from the last question. That is no try, and nobody calls this again before that time.
				self::plan( max( self::NEXT, (int) ceil( GuardNgin_Pace::wait() ) ) );
				return;
			}
			$was = self::spot(); // lane clean-progress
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
		$jobs = self::sure();
		if ( null === $jobs ) {
			self::plan( HOUR_IN_SECONDS );
			return;
		}
		$open = self::at() || array_diff( array_column( $jobs, 'state' ), array( 'done' ) );
		$ends = PHP_INT_MAX;
		foreach ( $jobs as $job ) {
			$ends = isset( $job['done'] ) ? min( $ends, isset( $job['seen'] ) ? $job['seen'] + DAY_IN_SECONDS : $job['done'] + self::DAYS * DAY_IN_SECONDS ) : $ends;
		}
		if ( $open ) {
			// Without progress less and less often, but never not at all: something can be moved aside.
			$tries = self::at() ? (int) self::at()['tries'] : 0;
			// lane clean-progress: it went on, so the next piece comes soon.
			$tries ? self::plan( $tries < 2 ? self::NEXT : (int) min( 6 * HOUR_IN_SECONDS, 60 * pow( 2, min( 12, $tries ) ) ) ) : self::soon( self::NEXT, $was );
		} elseif ( PHP_INT_MAX !== $ends ) {
			self::plan( max( HOUR_IN_SECONDS, $ends + 60 - time() ) );
		} else {
			wp_clear_scheduled_hook( GuardNgin_Clean_Timer::HOOK );
		}
		if ( ! $open && self::ended() > time() - 10 * MINUTE_IN_SECONDS && GuardNgin_Clock::is_quiet() ) {
			// 1.5.18: the updates of this night have waited for this deletion, or the last round has not planned them because of it.
			GuardNgin_Way_Home::load();
			GuardNgin_Update_Night::plan();
		}
	}

	/** One step after the other, until the time of this request is up. The caller has the lock. */
	public static function go() {
		$first = true;
		do {
			$at   = self::at();
			$jobs = $at ? self::sure() : null;
			if ( null === $jobs ) {
				return; // Nothing runs, or the database did not answer. Then again from the same place.
			}
			$job = isset( $jobs[ $at['key'] ] ) ? $jobs[ $at['key'] ] : self::found( $at['key'] );
			if ( false === $job ) {
				return;
			}
			if ( ! $job || ! empty( $job['over'] ) || '' === $job['slug'] ) {
				self::place( null );
				return;
			}
			$key = $at['key'];
			$job = self::settle( $key, $job );
			$at  = self::at();
			if ( ! $job ) {
				return;
			}
			if ( ! $at || '' === $job['slug'] ) {
				if ( 'done' !== $job['state'] || array() !== self::sure( GuardNgin_Clean_Timer::AT ) ) {
					return; // It has a place, and the database did not give it.
				}
				// It was at its end before, and the list did not know that. Perhaps History does not know it either.
				GuardNgin_Clean_Files::leave();
				if ( '' !== $job['slug'] ) {
					self::tell( $key, $job['slug'], empty( $job['left'] ), empty( $job['left'] ) ? self::deleted( $job ) : $job['left'] );
					GuardNgin_Clean_Look::refresh( $job['slug'] );
				}
				return;
			}
			$home = self::at_home( $job );
			if ( ! $home ) {
				self::elsewhere( $at, array( 'key' => $key ) + $job );
				return;
			}
			$job = array( 'key' => $key ) + $home;
			if ( $first ) {
				$first = false;
				if ( $at['tries'] >= self::TRIES && self::give_up( $at, $job ) ) {
					return;
				}
				++$at['tries'];
				self::place( $at );
				if ( in_array( $at['step'], array( 'back', 'swap' ), true ) ) {
					self::unsay( $job, 'back' === $at['step'] ? 'old' : 'new' ); // fix undo-watch
				}
			}
			if ( ! empty( $job['whole'] ) && empty( $job['gone'] ) && in_array( $at['step'], array( 'away', 'compare', 'light', 'test', 'drop' ), true ) && GuardNgin_Clean_Guard::is_home( $key ) ) {
				// lane deletions-safe: the website broke without it, and the guard has brought it back. Or nobody worked on it for a day.
				self::go_to( $at, 'back', 0, 0, array( 'why' => GuardNgin_Clean_Guard::is_old() ? self::UNSURE : self::BROKE ) );
				$at = self::at();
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
	 * @param bool   $stays   Its copy stays, see keeps().
	 * @return bool False: nothing more to do.
	 */
	private static function ends( $at, $job, $ok, $message, $stays = false ) {
		if ( ! $ok && ! $stays ) {
			self::no_copy( $at['key'], $job );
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
		// lane 156: a plugin or theme, and ManageWP. Another night can have another answer of the website, but the same copy or the same page
		// that uses it says the same for days.
		$night = ( GuardNgin_Goes::whole( $slug ) || GuardNgin_Clean_List::WORKER === $slug ) && ! preg_match( '~cannot be copied|cannot copy|too large|still in use|still names it~', $message ) && GuardNgin_Goes::again( $slug, $ok );
		if ( self::$waits ) {
			self::$end = array( 'ok' => $ok, 'message' => $message ) + ( $night ? array( 'later' => 'night' ) : array() );
		} else {
			// With the key: when PHP was killed during the click, the line does not have it yet, and Undo needs it.
			GuardNgin_Fixes::finish( GuardNgin_Clean_List::FIX . $slug, $ok, $message, $ok ? array( 'job' => $key ) : array(), $night );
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
		// lane 156: it can have waited behind another clean-up, or the search began again in another request.
		$whole = empty( $job['whole'] ) ? null : $job['whole'];
		$why   = $whole ? GuardNgin_Goes::stops( $slug, $job['auto'], $job ) : ( $job['worker'] ? GuardNgin_Goes_Backup::worker() : '' );
		if ( '' === $why && $job['worker'] && ! empty( $job['auto'] ) && '' !== GuardNgin_Goes::halt() ) {
			$why = GuardNgin_Goes::NO . GuardNgin_Goes::halt() . '.'; // join holes
		}
		if ( '' !== $why ) {
			return self::ends( $at, $job, false, $why );
		}
		// The folders of a plugin that goes too.
		$dirs = self::dirs( $job );
		$skip = $job['moved'] ? array_merge( $dirs, array( GuardNgin_Vault_Link::folder() ) ) : $dirs;
		$skip = $whole ? GuardNgin_Goes_Use::skip( $dirs ) : $skip; // lane 156
		$has  = GuardNgin_Clean_Proof::found( $slug, (bool) $whole );
		if ( null === $has ) {
			return false;
		}
		if ( $job['light'] ) {
			$why = GuardNgin_Clean_Proof::alarm(); // lane rests-self: it can have waited, and what goes now can be a proof.
			if ( '' !== $why ) {
				return self::ends( $at, $job, false, $why );
			}
			$is   = self::late( $slug, $has );
			$late = $is['late'];
			if ( null === $late ) {
				return false;
			}
			if ( $late ) {
				return self::ends( $at, $job, false, 'Nothing was deleted: this does not go by itself. After ' . $p['name'] . ' went, somebody wrote into what it left, or the website was moved: ' . GuardNgin_Tools::join( $late, 4 ) . '. It goes when nobody has written into it for ' . self::CALM . ' days.' );
			}
			if ( $is['calm'] ) {
				return self::ends( $at, $job, false, 'Nothing was deleted: what ' . $p['name'] . ' left waits until ' . wp_date( 'Y-m-d', $is['calm'] ) . ', because another website can use the same tables or folders.' );
			}
		}
		foreach ( array( 'tables', 'folders' ) as $what ) {
			$has[ $what ] = ! $job['moved'] && GuardNgin_Clean_Proof::kept( $slug, $what ) ? array() : $has[ $what ];
		}
		$world = $whole ? GuardNgin_Goes_Use::world( $job['plugins'] ) : ''; // lane 156
		$s     = isset( $at['data'] ) ? $at['data'] : GuardNgin_Clean_Proof::begin( array( $slug => $has + ( $whole ? array( 'whole' => $whole ) : array() ) ) ) + array( 'world' => $world );
		if ( $whole && $s['world'] !== $world ) {
			self::go_to( $at, 'prove', 0, $at['part'] + 1 ); // Somebody switched another plugin on or off: who uses it is asked again.
			return false;
		}
		$done = GuardNgin_Clean_Proof::search( $s, $skip );
		if ( ! $done ) {
			self::go_to( $at, 'prove', 0, $at['part'] + 1, array( 'data' => $s ) );
			return false;
		}
		if ( ! empty( $s['used'][ $slug ] ) || '' !== $s['unread'] ) {
			$who = $s['used'] ? GuardNgin_Tools::join( array_keys( $s['used'][ $slug ] ), 4 ) : '';
			if ( $whole && $who ) {
				return self::ends( $at, $job, false, GuardNgin_Goes::NO . 'it is still in use: ' . $who . '.' ); // lane 156
			}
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
		if ( $whole && 'redirection' === $whole['what'] && $job['stay'] ) {
			// lane 156: without its list in a copy the plugin stays too.
			return self::ends( $at, $job, false, 'Nothing was deleted: ' . implode( ', ', $job['stay'] ) . ' cannot be copied.' );
		}
		foreach ( $has['folders'] as $path ) {
			$all = self::folder_stays( $slug, $path );
			if ( '' === $all && $whole && ! in_array( $whole['what'], array( 'security', 'cache' ), true ) ) { // lane security-switch, lane cache-only: that is a log or a list of settings, it changes at every visit, and its copy is complete.
				// lane 156: old backups of a file manager. What is in no backup of this website stays, and the plugin goes without it.
				$all = GuardNgin_Goes_Set::left_out( GuardNgin_Goes::newest(), $path );
			}
			if ( '' !== $all ) {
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
				$job['things'][] = array( 'kind' => 'folder', 'name' => $path, 'parts' => 0, 'rows' => 0 ) + ( $whole ? array( 'unit' => basename( $path ) ) : array() ) + ( dirname( $path ) === WPMU_PLUGIN_DIR ? array( 'sum' => GuardNgin_Watch::picture_of( $path ) ) : array() ); // fix undo-watch
				if ( self::fits( $job, 'folder', self::place_of( $path ) ) ) { // fix undo-watch
					$n                           = count( $job['things'] ) - 1;
					$job['things'][ $n ]['seal'] = self::seal( $job['key'], 'thing', self::thing( $job['things'][ $n ] ) );
				}
			}
		}
		if ( $whole && ! $whole['on'] && GuardNgin_Goes::on( $job['plugins'] ) ) {
			// lane 156: the search takes some minutes. Who switched it on meanwhile wants to use it.
			return self::ends( $at, $job, false, GuardNgin_Goes::NO . $p['name'] . ' was switched on again meanwhile.' );
		}
		// lane 156: a second proof comes after the plugin was switched off. So what the first one saw counts too.
		$job['on'] = array_values( array_unique( array_merge( $job['on'], array_filter( $job['plugins'], array( 'GuardNgin_Tools', 'active' ) ) ) ) );
		foreach ( array_filter( $job['plugins'], array( 'GuardNgin_Tools', 'active' ) ) as $file ) { // fix undo-watch
			if ( self::fits( $job, 'plugins', $file ) && ! self::fits( $job, 'on', $file ) ) {
				$job['seals'][] = self::seal( $job['key'], 'on', $file );
			}
		}
		// Those that are on for a whole network come back for the whole network.
		$job['net'] = is_multisite() ? array_values( array_unique( array_merge( isset( $job['net'] ) ? $job['net'] : array(), array_intersect( $job['on'], array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) ) ) ) ) : array();
		if ( $whole || $job['worker'] ) {
			$job['dark'] = GuardNgin_Goes_Set::dark( GuardNgin_Goes::newest() ); // lane 156
		}
		if ( $whole ) {
			GuardNgin_Goes_Own::social( $job ); // lane resmush: now, because later its settings are not there any more.
			$job['world'] = $world;
			$job['stay']  = array_merge( $job['stay'], GuardNgin_Goes_Use::people( $p ) );
		}
		foreach ( $job['moved'] ? GuardNgin_Clean_Moved::rows( $slug ) : array() as $table => $only ) {
			$shape = GuardNgin_Clean_Copy::shape( $table );
			if ( is_string( $shape ) || ! $shape['key'] ) {
				$job['stay'][] = 'the old enquiries in the table ' . $table . ' (' . ( is_string( $shape ) ? $shape : 'it has no key' ) . ')';
				continue;
			}
			$shape['only']   = $only;
			$job['things'][] = array( 'kind' => 'rows', 'name' => $table, 'shape' => $shape, 'parts' => 0, 'rows' => 0 );
		}
		// lane resmush: rows of the plugin itself in the tables of WordPress. When they cannot be copied, the plugin stays too.
		$rows = $whole ? GuardNgin_Goes_Own::rows( $slug ) : array();
		if ( null === $rows ) {
			return false;
		}
		foreach ( $rows as $table => $only ) {
			$shape = GuardNgin_Clean_Copy::shape( $table );
			if ( is_string( $shape ) || ! $shape['key'] ) {
				return self::ends( $at, $job, false, 'Nothing was deleted: its entries in the table ' . $table . ' cannot be copied (' . ( is_string( $shape ) ? $shape : 'it has no key' ) . ').' );
			}
			$shape['only'] = $only;
			$n             = GuardNgin_Clean_Copy::count( $table, $shape );
			if ( null === $n ) {
				return false;
			}
			if ( $n ) {
				$job['things'][] = array( 'kind' => 'rows', 'name' => $table, 'shape' => $shape, 'parts' => 0, 'rows' => 0, 'own' => true );
			}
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
		// lane sitemap-page: the page with the list, its redirect and the links to it.
		$page = $whole ? GuardNgin_Goes_Page::thing( $job ) : array();
		if ( null === $page ) {
			return false;
		}
		if ( $page ) {
			$job['things'][] = $page;
		}
		$secret = $whole ? GuardNgin_Goes_Own::secrets( $slug ) : array(); // lane resmush
		if ( $secret ) {
			$job['things'][] = array( 'kind' => 'secrets', 'name' => $secret, 'parts' => 0, 'rows' => count( $secret ), 'own' => true );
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
		if ( $whole || $job['worker'] ) {
			$job['pages'] = GuardNgin_Goes_Use::pages(); // lane 156
		}
		$url = $whole && GuardNgin_Goes_Own::is( $slug ) ? GuardNgin_Goes_Own::page() : '';
		if ( '' !== $url && ! in_array( $url, array_column( $job['pages'], 'url' ), true ) ) {
			$job['pages'][] = array( 'url' => $url, 'ok' => false, 'must' => true ); // lane resmush: one with images.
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
			// lane 156: and the addresses that came from Redirection, one in each step.
			$bad = self::address( $job, $at['part'], false );
			if ( $bad ) {
				return self::ends( $at, $job, false, GuardNgin_Goes::NO . $bad . '.' );
			}
			null === $bad ? self::go_to( $at, 'copy' ) : self::go_to( $at, 'pages', $n, $at['part'] + 1 );
			return true;
		}
		$is = self::opens( $job['pages'][ $n ]['url'] );
		if ( null === $is && $at['tries'] < self::SILENT ) {
			return false; // lane slow: once more in a request of its own.
		}
		$job['pages'][ $n ]['ok'] = (bool) $is;
		if ( ! empty( $job['pages'][ $n ]['must'] ) ) {
			// lane 156: two good answers from each one. A page that breaks off now and then would say nothing after the clean-up.
			if ( ! $is ) {
				$page = GuardNgin_Text::short( $job['pages'][ $n ]['url'] );
				return self::ends( $at, $job, false, null === $is ? 'Nothing was deleted: a page of this website gave no answer, so GuardNgin could not test it after the clean-up: ' . $page . '.' : 'Nothing was deleted: a page of this website gives no clear answer already before it, so GuardNgin could not test it after that: ' . $page . '.' );
			}
			if ( ! $at['part'] ) {
				self::go_to( $at, 'pages', $n, 1 );
				return true;
			}
		}
		if ( ! $n && ! $is ) {
			return self::ends( $at, $job, false, null === $is ? 'Nothing was deleted: the website gave no answer, so GuardNgin could not test it after the clean-up.' : 'Nothing was deleted: the website gives itself no good answer, so GuardNgin could not test it after the clean-up.' );
		}
		self::save( $job );
		self::go_to( $at, 'pages', $n + 1 );
		return true;
	}

	/**
	 * Lane 156: one of the addresses that came from Redirection, when that plugin goes. Lane resmush: or what a page tells Google, when Schema
	 * Pro goes.
	 *
	 * @param array $job   Job. What was seen before the clean-up is written into it.
	 * @param int   $n     Which one.
	 * @param bool  $after After the clean-up?
	 * @return string|null See GuardNgin_Redirect_Move::answers().
	 */
	private static function address( &$job, $n, $after ) {
		if ( ! empty( $job['whole'] ) && GuardNgin_Goes_Own::is( $job['slug'] ) ) {
			$was = $job;
			$bad = GuardNgin_Goes_Own::look( $job, $n, $after );
			$was === $job || self::save( $job );
			return $bad;
		}
		if ( ! empty( $job['page'] ) ) {
			// lane sitemap-page
			$was = $job;
			$bad = GuardNgin_Goes_Page::look( $job, $n, $after );
			$was === $job || self::save( $job );
			return $bad;
		}
		if ( empty( $job['whole'] ) || 'redirection' !== $job['whole']['what'] ) {
			return null;
		}
		$bad = GuardNgin_Redirect_Move::answers( $n );
		$bad && GuardNgin_Redirect_Move::doubt(); // Then all of them are asked again, and Redirection is switched on when it is so.
		return $bad;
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
		$off  = GuardNgin_Fix_Log::off( GuardNgin_Clean_List::FIX . $slug );
		$size = 0;
		$out  = array();
		$list = GuardNgin_Clean_List::one( $slug );
		foreach ( $tables as $table ) {
			$shape = GuardNgin_Clean_Copy::shape( $table );
			if ( is_array( $shape ) && isset( $list['bare'] ) && GuardNgin_Clean_List::fits( $list['bare'], substr( $table, strlen( $GLOBALS['wpdb']->prefix ) ), true ) ) {
				// lane 156: who visited what. Only how the table is made goes into the copy.
				$shape = array( 'only' => '1 = 0', 'size' => 0 ) + $shape;
			}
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
	 * When did somebody write into the tables and folders of a plugin that is gone? After it went, this can be another website with the
	 * same database or the same folder that still has the plugin. Or the website was moved to another server: then all times are new.
	 * lane rests-self: another website writes into them again and again, and a move happens once. So it waits until nobody has written for some
	 * days, see CALM. The first of these days is the one on which GuardNgin sees that the plugin is gone: what was written before that, the plugin
	 * itself can have written. Settings and timed jobs alone are only of this website.
	 *
	 * @param string $slug Name in the list.
	 * @param array  $has  See GuardNgin_Clean_Proof::found(), with everything that is there.
	 * @return array late: what was written later, with its day, or null: the database did not answer, so nothing goes by itself. calm: until
	 *               when it waits. 0 = it does not.
	 */
	public static function late( $slug, $has ) {
		$since = self::since( $slug );
		$times = array();
		$told  = GuardNgin_Clean_Copy::written( $has['tables'] );
		foreach ( (array) $told as $table => $time ) {
			$times[ 'table ' . $table ] = $time;
		}
		foreach ( $has['folders'] as $path ) {
			$all = GuardNgin_Clean_Files::paths( WP_CONTENT_DIR . '/' . $path );
			$times[ 'folder wp-content/' . $path ] = is_array( $all ) ? GuardNgin_Clean_Files::written( WP_CONTENT_DIR . '/' . $path, $all ) : 0;
		}
		$marks = null === $told ? null : self::marks( $slug, array_keys( $told, 0, true ), $has['tables'] );
		if ( null === $marks ) {
			return array( 'late' => null, 'calm' => 0 );
		}
		$late = array();
		$calm = max( $marks['calm'], $has['tables'] || $has['folders'] ? $since + self::CALM * DAY_IN_SECONDS : 0 );
		foreach ( $times as $what => $time ) {
			if ( $time > max( $since, time() - self::CALM * DAY_IN_SECONDS ) ) {
				$late[] = $what . ' (written or moved on ' . wp_date( 'Y-m-d', $time ) . ')';
				$calm   = max( $calm, $time + self::CALM * DAY_IN_SECONDS );
			}
		}
		foreach ( $marks['late'] as $table => $time ) {
			$late[] = 'table ' . $table . ' (changed after ' . wp_date( 'Y-m-d', $time ) . ')';
		}
		return array( 'late' => $late, 'calm' => $calm > time() ? $calm : 0 );
	}

	/**
	 * Why does a folder of a plugin that is gone stay?
	 *
	 * @param string $slug Name in the list.
	 * @param string $path In wp-content.
	 * @return string Empty = it can go.
	 */
	public static function folder_stays( $slug, $path ) {
		// lane log: this list always wins.
		$people = 'files that visitors sent, or a backup, can be in it';
		if ( GuardNgin_Clean_List::is_visitors( $path ) ) {
			return $people;
		}
		$all = GuardNgin_Clean_Files::paths( WP_CONTENT_DIR . '/' . $path, GuardNgin_Clean_List::one( $slug )['folders'][ $path ] );
		if ( is_string( $all ) ) {
			return $all;
		}
		// lane log
		foreach ( $all as $in => $is_dir ) {
			if ( $is_dir && '' !== $in && GuardNgin_Clean_List::is_visitors( $path . '/' . $in ) ) {
				return $people;
			}
			if ( ! $is_dir && isset( GuardNgin_Clean_List::SAFE[ $path ] ) && preg_match( '~\.ph\w*$~i', $in ) && ! self::is_silent( WP_CONTENT_DIR . '/' . $path . '/' . $in ) ) {
				return 'there is a PHP file in it that does something';
			}
		}
		return '';
	}

	/**
	 * lane log. Does a PHP file do nothing? Plugins put such an index.php in a folder so that nobody sees the list of its files. Another
	 * one can be a hack, and a hack is a proof.
	 *
	 * @param string $file Path.
	 * @return bool
	 */
	private static function is_silent( $file ) {
		$text = filesize( $file ) < 500 ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions
		return is_string( $text ) && 1 === preg_match( '~^\s*(?:<\?php\s*(?:(?://|#(?!\[))(?:(?!\?>)[^\r\n])*(?:\s+|$)|/\*(?:(?!\*/).)*+\*/\s*)*)?(?:\?>\s*)?$~sD', $text );
	}

	/**
	 * Why what a plugin left behind stays, see GuardNgin_Clean_Proof::gone().
	 *
	 * @param string $slug Name in the list.
	 * @return string
	 */
	private static function stays( $slug ) {
		$name = GuardNgin_Clean_List::one( $slug )['name'];
		if ( GuardNgin_Clean_List::ready( $slug ) && null === GuardNgin_Clean_Proof::gone( $slug ) ) {
			return 'GuardNgin could not read the list of plugins.';
		}
		if ( ! GuardNgin_Clean_List::ready( $slug ) ) {
			return GuardNgin_Goes_Own::SCHEMA === $slug ? 'There is no SEO plugin on this website, so what ' . $name . ' left stays.' : 'GuardNgin itself still needs what ' . $name . ' left.';
		}
		return $name . ' or a plugin of its family is installed.';
	}

	/**
	 * Is the plugin here again? Asked right before something is deleted: a clean-up can last for hours, and a person or the hosting
	 * company can install the plugin meanwhile.
	 *
	 * @param array $job Job. When its own plugin goes too, that one is moved aside already.
	 * @return string Empty = it is still gone.
	 */
	private static function is_back( $job ) {
		clearstatcache();
		$name = GuardNgin_Clean_List::one( $job['slug'] )['name'];
		if ( ! empty( $job['whole'] ) ) {
			// lane 156: its folders are moved aside now.
			$on = GuardNgin_Goes::on( $job['plugins'] ) || ( 'theme' === $job['whole']['kind'] && array_intersect( $job['whole']['dirs'], array( get_option( 'stylesheet' ), get_option( 'template' ) ) ) );
			return $on || array_filter( GuardNgin_Goes::paths( $job['whole'] ), 'file_exists' ) ? $name . ' was installed or switched on again meanwhile.' : '';
		}
		if ( ! $job['moved'] && ! GuardNgin_Clean_List::ready( $job['slug'] ) ) {
			return GuardNgin_Goes_Own::SCHEMA === $job['slug'] ? self::stays( $job['slug'] ) : 'GuardNgin itself needs what ' . $name . ' left again.';
		}
		if ( $job['worker'] ) {
			$gone = ! self::has_worker();
		} elseif ( $job['moved'] ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			wp_clean_plugins_cache( false );
			$gone = ! GuardNgin_Clean_Moved::plugins( $job['slug'] );
		} else {
			$gone = GuardNgin_Clean_Proof::gone( $job['slug'] );
		}
		return $gone ? '' : ( null === $gone ? 'GuardNgin could not look if ' . $name . ' is still gone.' : $name . ' was installed again meanwhile.' );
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
			// The copy is complete. Nothing is moved before the note is beside it.
			if ( ! self::note( $job, time() ) ) {
				throw new RuntimeException( 'GuardNgin could not write the note beside the copy.' );
			}
			self::go_to( $at, null !== GuardNgin_Goes_Page::at( $job ) ? 'site' /* lane sitemap-page */ : ( $job['plugins'] ? 'off' : 'away' ) );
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
			} ) || $job['worker'] || $job['moved'] || isset( $t['unit'] ) || isset( $t['own'] ) || ( ! empty( $job['whole'] ) && 'redirection' === $job['whole']['what'] ) ) { // lane 156: unit, whole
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
			if ( $rows && 2 * max( array_map( 'strlen', array_column( $rows, 1 ) ) ) + 64 * KB_IN_BYTES > GuardNgin_Clean_Copy::packet() ) {
				return self::ends( $at, $job, false, 'Nothing was deleted, because one of the settings is too large for the database to put it back.' ); // options_in() sends it as hex.
			}
			$p    = array( 'raw' => serialize( $rows ), 'n' => count( $rows ), 'last' => array() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			$last = count( $t['name'] ) <= ( $part + 1 ) * 100;
		} elseif ( 'jobs' === $t['kind'] ) {
			$rows = self::timers( $t['name'] );
			$p    = array( 'raw' => serialize( $rows ), 'n' => count( $rows ), 'last' => array() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		} elseif ( 'page' === $t['kind'] ) {
			// lane sitemap-page: one page, text or point of a menu in each part, as it is and as it will be.
			$raw = GuardNgin_Goes_Page::part( $job, $t['name'][ $part ] );
			if ( null === $raw ) {
				return $stay( 'somebody changed it a moment ago' );
			}
			$p              = array( 'raw' => $raw, 'n' => 1, 'last' => array() );
			$last           = count( $t['name'] ) <= $part + 1;
			$job['seals'][] = GuardNgin_Goes_Page::seal( $at['key'], $part, $raw );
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
	 * Lane sitemap-page: the page becomes a draft with a redirect, and the links to it go. Before the plugin is switched off: else visitors would
	 * see its short code as text.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @return bool
	 */
	private static function step_site( $at, $job ) {
		self::here( 'site' );
		if ( ! $at['n'] ) {
			// Right before the first change everything is asked once more, as in step_away().
			$why = GuardNgin_Clean_Proof::alarm();
			if ( '' !== $why ) {
				$why .= ' Nothing was deleted.';
			} elseif ( $at['time'] < time() - DAY_IN_SECONDS || GuardNgin_Goes_Use::world( $job['plugins'] ) !== $job['world'] ) {
				$why = GuardNgin_Goes::NO . 'another plugin or theme was switched on or off meanwhile, or the search is more than a day old. So GuardNgin has to look again who uses it.';
			} else {
				$why = GuardNgin_Goes::stops( $job['slug'], $job['auto'], $job );
			}
			if ( '' !== $why ) {
				self::go_to( $at, 'back', 0, 0, array( 'why' => $why ) );
				return true;
			}
		}
		$was = $job;
		$is  = GuardNgin_Goes_Page::change( $job, $at['n'] );
		$was === $job || self::save( $job );
		if ( false === $is ) {
			self::go_to( $at, 'back', 0, 0, array( 'why' => 'WordPress could not change the page or a link to it, so everything is as before.' ) );
			return true;
		}
		if ( null === $is ) {
			GuardNgin_Goes_Page::fresh( $job );
			self::here( 'site done' );
			self::go_to( $at, $job['plugins'] ? 'off' : 'away' );
			return true;
		}
		self::go_to( $at, 'site', $at['n'] + 1 );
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
		if ( ! empty( $job['whole'] ) && array_diff( $on, $job['on'] ) ) {
			// lane 156: it was off when GuardNgin looked. Who switched it on wants to use it.
			self::go_to( $at, 'back', 0, 0, array( 'why' => GuardNgin_Goes::NO . GuardNgin_Clean_List::one( $job['slug'] )['name'] . ' was switched on again meanwhile.' ) );
			return true;
		}
		if ( $on ) {
			// The plugin does not hear of it. ManageWP would delete keys that the way back needs, and a plugin with enquiries could
			// delete them. That one goes off only on this website, never in a whole network: another one can still need it.
			foreach ( $on as $file ) {
				self::fits( $job, 'plugins', $file ) && GuardNgin_Watch::turns( $file, false ); // fix undo-watch
			}
			GuardNgin_Plugin_List::change(
				static function () use ( $on, $job ) {
					deactivate_plugins( $on, true, $job['moved'] ? false : null );
				}
			);
		}
		if ( array_filter( $job['plugins'], array( 'GuardNgin_Tools', 'active' ) ) ) {
			self::go_to( $at, 'back', 0, 0, array( 'why' => 'WordPress could not switch the plugin off, so nothing was changed.' ) );
			return true;
		}
		self::go_to( $at, 'away' );
		return ! empty( $job['whole'] ) && ! $job['on']; // lane 156: one that is off is not loaded either.
	}

	/**
	 * A thing in words.
	 *
	 * @param array $t Thing.
	 * @return string
	 */
	private static function what( $t ) {
		if ( 'page' === $t['kind'] ) {
			return 'its page or a link to it'; // lane sitemap-page
		}
		$words = array( 'table' => 'the table ', 'rows' => empty( $t['own'] ) ? 'the old enquiries in the table ' : 'its entries in the table ' ); // lane resmush: own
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
		if ( ! $moved && ! empty( $job['whole'] ) ) {
			// lane 156: everything is asked once more, right before the first change.
			$why = GuardNgin_Clean_Proof::alarm();
			if ( $why ) {
				$why .= ' Nothing was deleted.';
			} elseif ( GuardNgin_Goes::on( $job['plugins'] ) ) {
				$why = GuardNgin_Goes::NO . GuardNgin_Clean_List::one( $job['slug'] )['name'] . ' was switched on again meanwhile.';
			} elseif ( $at['time'] < time() - DAY_IN_SECONDS || GuardNgin_Goes_Use::world( $job['plugins'] ) !== $job['world'] ) {
				$why = GuardNgin_Goes::NO . 'another plugin or theme was switched on or off meanwhile, or the search is more than a day old. So GuardNgin has to look again who uses it.';
			} else {
				$why = GuardNgin_Goes::stops( $job['slug'], $job['auto'], $job );
			}
			if ( '' !== $why ) {
				self::go_to( $at, 'back', 0, 0, array( 'why' => $why ) );
				return true;
			}
		} elseif ( ! $moved ) {
			// The search is some minutes old, or longer when nobody visits the website.
			if ( $at['time'] < time() - DAY_IN_SECONDS ) {
				if ( ! GuardNgin_Clean_Copy::forget( $at['key'] ) ) {
					return false; // The note beside it would speak of a job that begins again.
				}
				$job['packed'] = 0;
				$job['sum']    = '';
				self::save( $job );
				self::place( array( 'key' => $at['key'], 'step' => 'prove', 'n' => 0, 'part' => 0, 'tries' => 0, 'time' => time() ) );
				return true;
			}
			$why = GuardNgin_Clean_Proof::alarm( (bool) $job['moved'] );
			if ( ! $why && $job['worker'] ) {
				$why = GuardNgin_Goes_Backup::worker(); // lane 156
				if ( '' !== $why ) {
					self::go_to( $at, 'back', 0, 0, array( 'why' => $why ) );
					return true;
				}
			}
			if ( ! $why && $job['moved'] && 'go' !== GuardNgin_Clean_Moved::ready( $job['slug'] ) ) {
				$why = 'Form Vault cannot say any more that it has all old enquiries.';
			}
			if ( ! $why && ! $job['worker'] && ! $job['moved'] ) {
				$why = self::is_back( $job );
			}
			if ( $why ) {
				self::go_to( $at, 'back', 0, 0, array( 'why' => $why . ' Nothing was deleted.' ) );
				return true;
			}
		}
		if ( ! empty( $job['whole'] ) ) {
			// lane deletions-safe: from here on the guard looks after it, until the last step or until everything is back.
			$pairs = array();
			foreach ( $job['things'] as $n => $t ) {
				'folder' === $t['kind'] && $pairs[] = array( self::folder( 'old', $at['key'], $n ), $t['name'] );
			}
			if ( $pairs && ! GuardNgin_Clean_Guard::on( $at['key'], $pairs ) ) {
				self::go_to( $at, 'back', 0, 0, array( 'why' => 'The disk is full, or GuardNgin cannot write into wp-content, so nothing was changed.' ) );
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
				$old = self::folder( 'old', $at['key'], $n );
				self::is_known( $job, $t, $t['name'] ) && GuardNgin_Watch::moves( $t['name'], false ); // fix undo-watch
				$bad = ! GuardNgin_Clean_Files::place() || ! GuardNgin_Clean_Files::move( $t['name'], $old );
				self::here( 'folder moved' );
				$shut = $bad ? false : GuardNgin_Clean_Files::shut( $old ); // lane 156: nobody can call a file in it, whatever server this is.
				if ( null === $shut ) {
					GuardNgin_Clean_Guard::free();
					self::go_to( $at, 'away', 0, $at['part'] + 1 );
					return false;
				}
				$bad = ! $shut;
				self::here( 'folder away' );
			}
			if ( $bad ) {
				GuardNgin_Clean_Guard::free();
				clearstatcache();
				$lost = 'table' === $t['kind'] ? ! self::is_table( $t['name'] ) : ! file_exists( $t['name'] ) && ! file_exists( self::folder( 'old', $at['key'], $n ) );
				self::go_to( $at, 'back', 0, 0, array( 'why' => $lost ? 'Somebody deleted a part of it during the clean-up, so GuardNgin stopped, and everything is as before.' : 'WordPress may not change ' . self::what( $t ) . ', so everything is as before.' ) );
				return true;
			}
		}
		GuardNgin_Clean_Guard::free();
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
		$why = self::is_back( $job );
		if ( $why ) {
			self::go_to( $at, 'back', 0, 0, array( 'why' => $why . ' So everything is as before.' ) );
			return true;
		}
		if ( isset( $job['lit'] ) && ! $job['lit'] ) {
			// Before the first one goes: did somebody change one since the copy? Then all of them are still at their place, and none has
			// to come back. What is different after this was made again, see others().
			$other = self::others( $at['key'], $job );
			if ( null === $other ) {
				return false;
			}
			if ( $other ) {
				self::go_to( $at, 'back', 0, 0, array( 'why' => 'A setting changed during the clean-up, so everything is as before.' ) );
				return true;
			}
			$job['lit'] = 1;
			self::save( $job );
		}
		foreach ( $job['things'] as $n => $t ) {
			if ( ! in_array( $t['kind'], array( 'options', 'jobs' ), true ) ) {
				continue;
			}
			for ( $part = 0; $part < $t['parts']; ++$part ) {
				$rows = self::saved( $at['key'], $n, $part );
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
		if ( ! $n ) {
			self::fresh_pages( $job ); // lane 156
		}
		if ( ! empty( $job['whole'] ) && ! $n && ! $at['part'] && ! GuardNgin_Clean_Guard::is_fresh() ) {
			// lane deletions-safe: one request that does not count, see GuardNgin_Guard::unlearn().
			self::opens( home_url( '/' ) );
			if ( ! GuardNgin_Clean_Guard::is_fresh() && ! GuardNgin_Clean_Guard::is_home( $at['key'] ) ) {
				if ( $at['tries'] < self::SILENT ) {
					return false; // PHP forgets it by itself after some seconds.
				}
				self::go_to( $at, 'back', 0, 0, array( 'why' => self::UNSURE ) );
				return true;
			}
		}
		if ( ! isset( $job['pages'][ $n ] ) ) {
			// lane 156: and the addresses that came from Redirection, one in each step.
			$bad = self::address( $job, $at['part'], true );
			if ( $bad ) {
				self::go_to( $at, 'back', 0, 0, array( 'why' => self::PAGE . $bad . ', so everything was put back.' ) );
				return true;
			}
			null === $bad ? self::go_to( $at, $job['moved'] ? 'sure' : 'drop' ) : self::go_to( $at, 'test', $n, $at['part'] + 1 );
			return true;
		}
		self::here( 'test' );
		$url = $job['pages'][ $n ]['url'];
		// Twice: a page can be slow or busy for a moment.
		if ( $job['pages'][ $n ]['ok'] ) {
			$is = self::opens( $url );
			if ( null === $is && $at['tries'] < self::SILENT ) {
				return false; // lane slow: once more in a request of its own, with all its time.
			}
			if ( ! $is && ! self::opens( $url ) ) {
				self::go_to( $at, 'back', 0, 0, array( 'why' => self::PAGE . ( null === $is ? 'a page of the website gave no answer, so everything was put back.' : 'a page of the website did not open as before, so everything was put back.' ) ) );
				return true;
			}
			$job['pages'][ $n ]['again'] = true;
			self::save( $job );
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
		if ( empty( $job['gone'] ) ) {
			$why = self::is_back( $job );
			if ( $why ) {
				self::go_to( $at, 'back', 0, 0, array( 'why' => $why . ' So everything is as before.' ) );
				return true;
			}
			$stop = self::stops( $at, $job, $job['things'] );
			if ( null !== $stop ) {
				return $stop;
			}
			foreach ( $job['things'] as $n => $t ) {
				$went = self::went( $at['key'], $n, $t, ! isset( $job['lit'] ) );
				if ( null === $went ) {
					return false;
				}
				$job['things'][ $n ]['went'] = $went;
			}
			if ( ! empty( $job['whole'] ) && ! GuardNgin_Clean_Guard::off( $at['key'] ) ) {
				self::go_to( $at, 'back', 0, 0, array( 'why' => self::BROKE ) ); // lane deletions-safe: a visitor was faster.
				return true;
			}
			// From here on it only goes forward, and Undo brings everything back. The copy must know by itself what is in it.
			$job['gone'] = true;
			// lane resmush: noted before the SEO plugin gets them. Whoever goes back after a kill knows that they can be there.
			$job['carries'] = ! empty( $job['whole'] ) && ! empty( $job['social']['new'] );
			if ( ! self::note( $job, time() ) ) {
				throw new RuntimeException( 'GuardNgin could not write the note beside the copy.' );
			}
			self::save( $job );
		}
		if ( ! empty( $job['whole'] ) && GuardNgin_Goes_Own::SCHEMA === $job['slug'] ) {
			// lane resmush: the SEO plugin gets the addresses of the social profiles. How it was before is in the job since the search.
			if ( ! empty( $job['carries'] ) && empty( $job['carried'] ) ) {
				$in = GuardNgin_Goes_Own::social_in( $job );
				self::here( 'social' );
				$job[ $in ? 'carried' : 'carries' ] = $in; // Not written: somebody was faster, and then nothing of it is ours.
				self::save( $job );
			}
			self::here( 'carried' );
		}
		foreach ( $job['things'] as $n => $t ) {
			self::here( 'drop' );
			$stop = self::stops( $at, $job, array( $n => $t ) );
			if ( null !== $stop ) {
				return $stop;
			}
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
				$now       = empty( $t['own'] ) ? GuardNgin_Clean_Proof::found( $job['slug'] ) : null;
				$t['name'] = ! empty( $t['own'] ) ? GuardNgin_Goes_Own::secrets( $job['slug'] ) /* lane resmush: asked again, does nobody else need it? */ : array_values( array_unique( array_merge( $t['name'], array_diff( array_map( 'strval', array_keys( $now ? $now['options'] : array() ) ), GuardNgin_Clean_List::HARMLESS ) ) ) );
				foreach ( $t['name'] as $name ) {
					$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name = %s", $name ) );
				}
				self::flush( $t['name'] );
			}
		}
		// Once more for all of it: History says now that Undo puts everything back.
		$stop = self::stops( $at, $job, $job['things'] );
		if ( null !== $stop ) {
			return $stop;
		}
		if ( ! empty( $job['whole'] ) && ! GuardNgin_Goes_Own::blocks_out( $job['slug'] ) ) {
			return false; // lane resmush
		}
		self::here( 'dropped' );
		empty( $job['carried'] ) || self::fresh_pages( $job );
		foreach ( $job['plugins'] as $file ) {
			GuardNgin_Watch::plugin_deleted( $file, true, GuardNgin_Clean_List::one( $job['slug'] )['name'] );
			wp_clean_plugins_cache( false );
		}
		if ( ! empty( $job['whole'] ) && 'theme' === $job['whole']['kind'] ) {
			wp_clean_themes_cache( false ); // lane 156
		}
		$job['state'] = 'done';
		$job['done']  = time();
		self::save( $job );
		self::note( $job, $job['done'] );
		return self::ends( $at, $job, true, self::deleted( $job ) );
	}

	/**
	 * In the last step: is a part of the copy gone? Then nothing more is deleted, and what is still aside goes back.
	 *
	 * @param array $at     Place.
	 * @param array $job    Job.
	 * @param array $things Number => those that must be in the copy.
	 * @return bool|null Null = all of it is there. Else what the step gives back.
	 */
	private static function stops( $at, $job, $things ) {
		foreach ( $things as $n => $t ) {
			$has = 'secrets' === $t['kind'] ? true : GuardNgin_Clean_Copy::has( $at['key'], $n, $t['parts'] );
			if ( null === $has ) {
				return false;
			}
			if ( $has ) {
				continue;
			}
			$why = 'A part of the copy is gone, so GuardNgin stopped, and everything is as before.';
			if ( ! empty( $job['gone'] ) ) {
				// In the note first: it wins over the list, see settle().
				$job['gone'] = false;
				if ( ! self::note( $job, time() ) ) {
					return false;
				}
				self::save( $job );
				$why = self::LESS;
			}
			self::go_to( $at, 'back', 0, 0, array( 'why' => $why ) );
			return true;
		}
		return null;
	}

	/**
	 * How much of a thing did GuardNgin take away? Asked right before the last step, when it is moved aside.
	 *
	 * @param string $key Key of the job.
	 * @param int    $n   Number of the thing.
	 * @param array  $t   Thing.
	 * @param bool   $old Begun by 1.5.3 or older. That one can have been in the middle of the last step.
	 * @return int|null Null = the database did not answer.
	 */
	private static function went( $key, $n, $t, $old ) {
		if ( 'options' === $t['kind'] ) {
			$now = self::options( $t['name'] );
			return null === $now ? null : count( $t['name'] ) - count( $now );
		}
		if ( 'jobs' === $t['kind'] ) {
			return count( array_diff( $t['name'], array_column( self::timers( $t['name'] ), 1 ) ) );
		}
		if ( 'secrets' === $t['kind'] || 'rows' === $t['kind'] || 'page' === $t['kind'] /* lane sitemap-page */ ) {
			return count( (array) $t['name'] );
		}
		$table = 'table' === $t['kind'];
		if ( $table ? self::is_table( self::table( 'old', $key, $n ) ) : file_exists( self::folder( 'old', $key, $n ) ) ) {
			return 1;
		}
		if ( ! $old || ( $table ? self::is_table( $t['name'] ) : file_exists( $t['name'] ) ) ) {
			return 0; // Somebody else took it away, or it is at its place.
		}
		$has = GuardNgin_Clean_Copy::has( $key, $n, $t['parts'] );
		return null === $has ? null : (int) $has;
	}

	/**
	 * What a clean-up did, for History.
	 *
	 * @param array $job Job at its end.
	 * @return string
	 */
	private static function deleted( $job ) {
		$end = ( array_filter( array_column( $job['pages'], 'again' ) ) ? ' The website was tested.' : '' ) . ' A copy stays until ' . self::until( $job ) . ( self::has( $job, 'secrets' ) ? ', and Undo puts back what is in it.' : ', and Undo puts everything back.' );
		$say = ( $job['worker'] ? 'ManageWP is gone. With the plugin went: ' : 'Deleted what ' . GuardNgin_Clean_List::one( $job['slug'] )['name'] . ' left behind: ' ) . self::say( $job ) . '.' . $end;
		if ( ! empty( $job['whole'] ) ) {
			// lane 156: with the version, so that a person finds the same one again, also a paid one.
			$more = self::say( $job );
			$say  = self::full( $job, true ) . ' is deleted.' . ( '' === $more ? '' : ' With it went: ' . $more . '.' );
			if ( 'redirection' === $job['whole']['what'] ) {
				$n    = (int) GuardNgin_Redirect_Move::state()['all'];
				$say .= ' ' . ( $n > 1 ? 'All ' . $n . ' redirects are' : ( $n ? 'Its redirect is' : 'Its redirects are' ) ) . ' in GuardNgin since ' . wp_date( 'j F Y', GuardNgin_Redirect_Move::since() ) . '. Its lists of visits are not in the copy.';
			}
			$say .= GuardNgin_Goes_Own::says( $job ) . GuardNgin_Goes_Page::says( $job ) /* lane sitemap-page */ . $end; // lane resmush
		}
		if ( $job['moved'] ) {
			$say = 'Deleted ' . self::say( $job ) . '. Each one was compared with Form Vault first' . ( empty( $job['sure'] ) ? ', and all of them are there.' : '. ' . GuardNgin_Clean_Moved::sure( $job['sure'] ) . ' All others are there.' ) . ( $job['files'] ? ' The files of visitors stay in uploads/' . GuardNgin_Clean_Moved::FOLDER . ': Form Vault shows them from there.' : '' ) . $end;
		}
		if ( self::has( $job, 'secrets' ) && ! empty( $job['whole'] ) ) {
			$say .= ' Its licence is not in the copy, so after Undo it may have to be entered again.'; // lane resmush
		} elseif ( self::has( $job, 'secrets' ) ) {
			$say .= ' The keys and addresses of ManageWP are not in the copy: they were deleted and never kept.';
		}
		if ( ! empty( $job['dark'] ) ) {
			// lane 156
			$say .= ' Before that UpdraftPlus made a backup of the website. GuardNgin could not open this backup itself: it lies in another storage, or it is locked or very large.';
		}
		if ( $job['stay'] ) {
			$say .= ' Not touched: ' . implode( ', ', $job['stay'] ) . '.';
		}
		return $say;
	}

	/**
	 * Lane 156: a plugin or theme with its version.
	 *
	 * @param array $job   Job with "whole".
	 * @param bool  $start At the start of a sentence?
	 * @return string
	 */
	private static function full( $job, $start = false ) {
		$old = 'redirection' === $job['whole']['what'] ? 'old ' : '';
		return trim( ( $start ? 'The ' : 'the ' ) . $old . $job['whole']['kind'] . ' ' . $job['name'] . ' ' . $job['version'] );
	}

	/**
	 * Lane 156: WP Rocket makes its pages new, so that the test sees the website as it is now. Only when something that was at work went or
	 * came back: the other ones are in no page.
	 *
	 * @param array $job Job.
	 */
	private static function fresh_pages( $job ) {
		$is = ! empty( $job['whole'] ) && ( $job['on'] || 'redirection' === $job['whole']['what'] );
		$is = $is || GuardNgin_Clean_List::in_pages( $job['things'] ); // lane rests-self
		if ( $is && function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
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
	 * The last day of a copy.
	 *
	 * @param array $job Job.
	 * @return string
	 */
	public static function until( $job ) {
		return wp_date( 'Y-m-d', $job['done'] + self::DAYS * DAY_IN_SECONDS );
	}

	/**
	 * What a job deleted, in words.
	 *
	 * @param array $job Job.
	 * @param bool  $all Everything that is in the copy, for Undo. Else only what really went.
	 * @return string
	 */
	private static function say( $job, $all = false ) {
		if ( $job['moved'] ) {
			return $job['n'] . ' old ' . ( 1 === $job['n'] ? 'enquiry' : 'enquiries' ) . ( $job['plugins'] ? ' and the plugin ' : ' of the plugin ' ) . GuardNgin_Clean_List::one( $job['slug'] )['name'];
		}
		$n = array( 'tables' => 0, 'folders' => 0, 'options' => 0, 'jobs' => 0 );
		$back = $all;
		// Ended by 1.5.3 or older: that one did not write down how much went.
		$all = $all || ! array_column( $job['things'], 'went' );
		$own = 0;
		foreach ( $job['things'] as $t ) {
			if ( $back && 'secrets' === $t['kind'] ) {
				continue; // Keys are never in the copy.
			}
			if ( isset( $t['own'] ) ) {
				$own += 'rows' === $t['kind'] ? (int) $t['rows'] : 0; // lane resmush: and the licence has a sentence of its own.
				continue;
			}
			$is   = 'table' === $t['kind'] || 'folder' === $t['kind'];
			$went = $all ? ( $is ? 1 : count( (array) $t['name'] ) ) : ( isset( $t['went'] ) ? (int) $t['went'] : 0 );
			$n[ $is ? $t['kind'] . 's' : ( 'jobs' === $t['kind'] ? 'jobs' : 'options' ) ] += ( $is && $job['worker'] ) || isset( $t['unit'] ) ? 0 : $went; // lane 156: unit
		}
		$say = GuardNgin_Clean_Look::count( $n );
		if ( ! empty( $job['whole'] ) ) {
			return implode( ', and ', array_filter( array( $say, $own ? $own . ( 1 === $own ? ' entry' : ' entries' ) . ' in the database' : '' ) ) ); // lane 156, lane resmush
		}
		return $say ? $say : ( $job['worker'] ? 'its files' : 'nothing was left of it' );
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
			// GuardNgin is deleting already. The copy is complete, so it goes forward, and Undo brings everything back.
			self::go_to( $at, 'drop' );
			return true;
		}
		$home = ! empty( $job['whole'] ) && GuardNgin_Clean_Guard::hold() && GuardNgin_Clean_Guard::is_home( $at['key'] ); // lane deletions-safe
		clearstatcache();
		$names = array();
		$taken = array(); // Somebody made it again meanwhile. Nothing is overwritten: the one from before stays aside.
		$lost  = array(); // Somebody deleted it. It is only in the copy.
		foreach ( $job['things'] as $n => $t ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . self::table( 'new', $at['key'], $n ) . '`' ); // phpcs:ignore WordPress.DB
			$table = 'table' === $t['kind'];
			if ( ! $table && ( 'folder' !== $t['kind'] || ! empty( $t['off'] ) ) ) {
				continue;
			}
			$old   = $table ? self::table( 'old', $at['key'], $n ) : self::folder( 'old', $at['key'], $n );
			$aside = $table ? self::is_table( $old ) : file_exists( $old );
			$there = $table ? self::is_table( $t['name'] ) : file_exists( $t['name'] );
			if ( $aside && $there ) {
				$taken[ $n ] = $table ? $old : GuardNgin_Tools::short( $old );
			} elseif ( $home && $there && ! $table && self::is_known( $job, $t, $t['name'] ) ) {
				GuardNgin_Watch::moves( $t['name'], true, isset( $t['seal'], $t['sum'] ) ? $t['sum'] : null, $t['name'] ); // The guard could not say it.
			} elseif ( ! $aside && ! $there ) {
				$lost[ $n ] = $n;
			} elseif ( $aside && $table ) {
				$names[] = "`$old` TO `{$t['name']}`";
			}
		}
		if ( $names && false === $wpdb->query( 'RENAME TABLE ' . implode( ', ', $names ) ) ) { // phpcs:ignore WordPress.DB
			return false;
		}
		self::here( 'tables back' );
		foreach ( $job['things'] as $n => $t ) {
			$old = 'folder' === $t['kind'] && ! isset( $taken[ $n ] ) ? self::folder( 'old', $at['key'], $n ) : '';
			$open = $old && file_exists( $old ) ? GuardNgin_Clean_Files::open( $old ) : true; // lane 156: the files have their names again.
			if ( null === $open ) {
				self::go_to( $at, 'back', 0, $at['part'] + 1, isset( $at['why'] ) ? array( 'why' => $at['why'] ) : array() );
				return false;
			}
			if ( ! $open || ( $old && file_exists( $old ) && ! self::put( $old, $t, $job ) ) ) {
				return false;
			}
		}
		if ( ! empty( $job['whole'] ) && ! GuardNgin_Clean_Guard::off( $at['key'], true ) ) {
			return false; // lane deletions-safe
		}
		if ( ! GuardNgin_Clean_Copy::ready() ) {
			return false; // Somebody deleted the whole table with the copies, and nobody could ask it.
		}
		$other = array();
		$no    = array();
		if ( ! isset( $job['lit'] ) || $job['lit'] ) {
			$no    = self::no_more( $at['key'], $job );
			$skip  = $no ? $no['options'] + $no['jobs'] : array();
			$other = $no && self::light_in( $at['key'], $job, $skip ) ? self::others( $at['key'], $job, $skip ) : null;
			$no    = array_map( 'array_sum', (array) $no );
		}
		$did    = self::did( $at['key'], $job, $lost );
		$copies = GuardNgin_Clean_Copy::there();
		if ( null === $other || null === $did || null === $copies ) {
			return false;
		}
		$rest = $did && isset( $copies[ $at['key'] ] );
		$lost = array_diff_key( $lost, $did );
		self::here( 'light back' );
		$copy = array();
		foreach ( $lost as $n ) {
			$has = GuardNgin_Clean_Copy::has( $at['key'], $n, $job['things'][ $n ]['parts'] );
			if ( null === $has ) {
				return false; // Nobody knows if it is the only one that is left of it.
			}
			$copy[ $n ] = $has;
		}
		$social      = empty( $job['carries'] ) ? '' : GuardNgin_Goes_Own::social_out( $job ); // lane resmush: a part of the copy was gone in the last step.
		$on          = self::plugins_on( $job, true );
		$page        = GuardNgin_Goes_Page::back( $job, isset( $job['gone'] ) ); // lane sitemap-page: with the plugin on, so nobody sees its short code.
		if ( ! is_string( $page ) ) {
			false === $page && self::go_to( $at, 'back', 0, $at['part'] + 1, isset( $at['why'] ) ? array( 'why' => $at['why'] ) : array() );
			return false;
		}
		$say         = ( isset( $at['why'] ) ? $at['why'] : 'Everything is as before.' ) . $on . $social . $page;
		self::fresh_pages( $job ); // lane 156
		if ( ( ! empty( $job['whole'] ) || ! empty( $job['worker'] ) ) && isset( $at['why'] ) && 0 === strpos( $at['why'], self::PAGE ) ) {
			GuardNgin_Goes::halted( $job['slug'] ); // join holes
		}
		$job['done'] = time();
		foreach ( $taken as $n => $old ) {
			$say .= ' Except ' . self::what( $job['things'][ $n ] ) . ': somebody made it again meanwhile, and the one from before stays as ' . $old . ' until ' . self::until( $job ) . '.';
		}
		foreach ( $lost as $n ) {
			$say .= ' Except ' . self::what( $job['things'][ $n ] ) . ( self::was_us( $job, $n ) ? ': GuardNgin had deleted it already' : ': somebody deleted it meanwhile' ) . ( $copy[ $n ] ? ', and its copy stays until ' . self::until( $job ) : '' ) . '.';
		}
		$say .= self::but( $job, $other ) . ( array_filter( $no ) ? ' Except ' . GuardNgin_Clean_Look::count( $no ) . ': somebody deleted the copy meanwhile.' : '' );
		$say .= $did ? ' GuardNgin had deleted already: ' . implode( ', ', $did ) . '.' : '';
		$say .= $rest ? ' A part of the copy is missing, and the rest of it stays until ' . self::until( $job ) . '.' : '';
		if ( ! $taken && ! $other && ! $rest && ! array_filter( $copy ) ) {
			return self::ends( $at, $job, false, $say );
		}
		$job['aside'] = array_keys( $taken );
		return self::ends( $at, $job, false, self::keeps( $job, $say ), true );
	}

	/**
	 * Settings and timed jobs that are not here, and their part of the copy is gone too. They cannot come back, so nobody waits for them.
	 *
	 * @param string $key Key of the job.
	 * @param array  $job Job.
	 * @return array|null options, jobs: each part that is gone, "thing part" => how many are missing. Null = the database did not answer.
	 */
	private static function no_more( $key, $job ) {
		$no = array( 'options' => array(), 'jobs' => array() );
		foreach ( $job['things'] as $n => $t ) {
			for ( $part = 0; isset( $no[ $t['kind'] ] ) && $part < $t['parts']; ++$part ) {
				// Is it there, and nobody can read it? Then it is not gone: PHP can be without zlib for some time.
				$has = GuardNgin_Clean_Copy::has( $key, $n, 1, $part );
				if ( $has ) {
					continue;
				}
				$went = null === $has ? null : self::went( $key, $n, array( 'name' => 'options' === $t['kind'] ? array_slice( $t['name'], $part * 100, 100 ) : $t['name'] ) + $t, false );
				if ( null === $went ) {
					return null;
				}
				$no[ $t['kind'] ][ "$n $part" ] = $went;
			}
		}
		return $no;
	}

	/**
	 * Did GuardNgin itself delete a thing that is nowhere, in the last step?
	 *
	 * @param array $job Job.
	 * @param int   $n   Number of the thing.
	 * @return bool
	 */
	private static function was_us( $job, $n ) {
		return isset( $job['gone'] ) && ( ! isset( $job['things'][ $n ]['went'] ) || $job['things'][ $n ]['went'] );
	}

	/**
	 * What GuardNgin deleted in the last step, and there is no complete copy of it any more, in words.
	 *
	 * @param string $key  Key of the job.
	 * @param array  $job  Job.
	 * @param array  $lost Number of each table and folder that is nowhere.
	 * @return string[]|null Number of the thing => what it is. Null = the database did not answer.
	 */
	private static function did( $key, $job, $lost ) {
		$did = array();
		foreach ( isset( $job['gone'] ) ? $job['things'] : array() as $n => $t ) {
			if ( isset( $lost[ $n ] ) && self::was_us( $job, $n ) ) {
				$has = GuardNgin_Clean_Copy::has( $key, $n, $t['parts'] );
				if ( null === $has ) {
					return null;
				}
				$did += $has ? array() : array( $n => self::what( $t ) );
			} elseif ( 'secrets' === $t['kind'] ) {
				$now = self::options( $t['name'] );
				if ( null === $now ) {
					return null;
				}
				$did += count( $now ) < count( $t['name'] ) ? array( $n => empty( $t['own'] ) ? 'the keys and addresses of ManageWP' : 'its licence' ) : array();
			} elseif ( 'rows' === $t['kind'] ) {
				$now = GuardNgin_Clean_Copy::count( $t['name'], $t['shape'] );
				if ( null === $now ) {
					return null;
				}
				$did += $now < $t['rows'] ? array( $n => self::what( $t ) . ' (' . ( $t['rows'] - $now ) . ' of ' . $t['rows'] . ' rows' . ( empty( $t['own'] ) ? ', and each enquiry is in Form Vault' : '' ) . ')' ) : array();
			}
		}
		return $did;
	}

	/**
	 * Settings and timed jobs that are not as in the copy, in words.
	 *
	 * @param array    $job   Job, with "done".
	 * @param string[] $other See others().
	 * @return string Empty, or a sentence.
	 */
	private static function but( $job, $other ) {
		$one = 1 === count( $other );
		return $other ? ' Except ' . GuardNgin_Tools::join( $other, 4 ) . ': somebody made ' . ( $one ? 'it' : 'them' ) . ' again meanwhile, and the ' . ( $one ? 'one from before stays' : 'ones from before stay' ) . ' in the copy until ' . self::until( $job ) . '.' : '';
	}

	/**
	 * fix undo-watch: put a folder or file back at its place, and the watch knows that it was GuardNgin.
	 *
	 * @param string $from Where it is now.
	 * @param array  $t    Thing.
	 * @param array  $job  Job.
	 * @return bool
	 */
	private static function put( $from, $t, $job ) {
		clearstatcache();
		if ( file_exists( $t['name'] ) ) {
			return false; // Somebody else has put something there in this moment. The watch has to report that one.
		}
		self::is_known( $job, $t, $from ) && GuardNgin_Watch::moves( $t['name'], true, isset( $t['seal'], $t['sum'] ) ? $t['sum'] : null, $from );
		self::here( 'said' );
		if ( GuardNgin_Clean_Files::move( $from, $t['name'] ) ) {
			return true;
		}
		GuardNgin_Watch::did_not_come( $t['name'] );
		return false;
	}

	/**
	 * fix undo-watch: the folders and files of the plugins that go with this job.
	 *
	 * @param array $job Job.
	 * @return string[] Paths.
	 */
	private static function dirs( $job ) {
		$dirs = empty( $job['whole'] ) ? array() : GuardNgin_Goes::paths( $job['whole'] );
		foreach ( empty( $job['whole'] ) ? $job['plugins'] : array() as $file ) {
			$dirs[] = WP_PLUGIN_DIR . '/' . dirname( $file );
		}
		if ( $job['worker'] ) {
			$dirs[] = WPMU_PLUGIN_DIR . '/' . GuardNgin_Clean_Proof::LOADER;
		}
		return array_values( array_unique( $dirs ) );
	}

	/**
	 * fix undo-watch: the list of jobs is in the database, and who can write there could let Undo bring something else. So the watch hears
	 * only of what has a seal from the time when the job was made. Without one the step goes on, and the watch reports it.
	 *
	 * @param string $key   Key of the job: the seal of one job does not fit another one.
	 * @param string $part  plugins, folder, on or thing. Another part of GuardNgin can have one of its own: add it to $job['seals'].
	 * @param string $value What.
	 * @return string
	 */
	public static function seal( $key, $part, $value ) {
		return GuardNgin_Watch::seal( "clean|$key|$part|$value" );
	}

	/**
	 * Does this job have a seal for it?
	 *
	 * @param array  $job   Job, with its key.
	 * @param string $part  See seal().
	 * @param string $value What.
	 * @return bool
	 */
	public static function fits( $job, $part, $value ) {
		return isset( $job['seals'] ) && is_array( $job['seals'] ) && in_array( self::seal( $job['key'], $part, $value ), $job['seals'], true );
	}

	/**
	 * Where is it? Without the path of the website, which is another one after a move.
	 *
	 * @param string $path Folder or file.
	 * @return string
	 */
	private static function place_of( $path ) {
		$places = array( WP_PLUGIN_DIR => 'plugins', WPMU_PLUGIN_DIR => 'mu' );
		return ( isset( $places[ dirname( $path ) ] ) ? $places[ dirname( $path ) ] : 'other' ) . '/' . basename( $path );
	}

	/**
	 * What the seal of a thing is made of.
	 *
	 * @param array $t Thing.
	 * @return string
	 */
	private static function thing( $t ) {
		return self::place_of( $t['name'] ) . '|' . ( isset( $t['sum'] ) && is_string( $t['sum'] ) ? $t['sum'] : 'none' );
	}

	/** Until then there can be copies of a version before 1.5.12, and their jobs have no seals: 2027-02-15. */
	const NO_SEALS = 1802649600;

	/**
	 * May the watch hear that this thing goes or comes? A job of an older version has no seals: then only the loader of ManageWP, with
	 * exactly the code that ManageWP writes.
	 *
	 * @param array    $job  Job, with its key.
	 * @param array    $t    Thing.
	 * @param string   $file Where it is now.
	 * @param int|null $now  Time.
	 * @return bool
	 */
	private static function is_known( $job, $t, $file, $now = null ) {
		if ( isset( $job['seals'] ) || isset( $t['seal'] ) ) {
			return isset( $t['seal'] ) && is_string( $t['seal'] ) && hash_equals( self::seal( $job['key'], 'thing', self::thing( $t ) ), $t['seal'] );
		}
		if ( empty( $job['worker'] ) || WPMU_PLUGIN_DIR . '/' . GuardNgin_Clean_Proof::LOADER !== $t['name'] || ( null === $now ? time() : $now ) >= self::NO_SEALS ) {
			return false;
		}
		$class = GuardNgin_Runner::load( 'security' );
		return $class::is_worker( $file );
	}

	/**
	 * PHP was killed after the watch heard that something comes back. What is not there yet, or is there and did not come from here, is
	 * no work of GuardNgin.
	 *
	 * @param array $job  Job, with its key.
	 * @param string $from old or new, see folder().
	 */
	private static function unsay( $job, $from ) {
		clearstatcache();
		foreach ( $job['things'] as $n => $t ) {
			if ( 'folder' === $t['kind'] && ( ! file_exists( $t['name'] ) || file_exists( self::folder( $from, $job['key'], $n ) ) ) ) {
				GuardNgin_Watch::did_not_come( $t['name'] );
			}
		}
		foreach ( $job['on'] as $file ) {
			GuardNgin_Tools::active( $file ) || GuardNgin_Watch::did_not_come( '', $file );
		}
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
		if ( ! empty( $job['whole'] ) ) {
			wp_clean_themes_cache( false ); // lane 156
		}
		foreach ( $job['on'] as $file ) {
			if ( GuardNgin_Sight::is_file( WP_PLUGIN_DIR . '/' . $file ) && ! GuardNgin_Tools::active( $file ) ) {
				self::fits( $job, 'on', $file ) && GuardNgin_Watch::turns( $file, true ); // fix undo-watch
				self::here( 'said on' );
				$one = GuardNgin_Plugin_List::change(
					static function () use ( $file, $quiet, $job ) {
						return activate_plugin( $file, '', isset( $job['net'] ) && in_array( $file, $job['net'], true ), $quiet );
					},
					true
				);
				if ( is_wp_error( $one['r'] ) ) {
					GuardNgin_Watch::did_not_come( '', $file );
					$bad = true;
				}
			}
		}
		return $bad ? ' The plugin could not be switched on again: do it under Plugins.' : '';
	}

	/**
	 * Put the settings and the timed jobs of the copy back. What is there already stays.
	 *
	 * @param string $key  Key of the job.
	 * @param array  $job  Job.
	 * @param array  $skip Parts that are gone, see no_more().
	 * @return bool
	 */
	private static function light_in( $key, $job, $skip = array() ) {
		foreach ( $job['things'] as $n => $t ) {
			if ( ! in_array( $t['kind'], array( 'options', 'jobs' ), true ) ) {
				continue;
			}
			for ( $part = 0; $part < $t['parts']; ++$part ) {
				if ( isset( $skip[ "$n $part" ] ) ) {
					continue;
				}
				$rows = self::saved( $key, $n, $part );
				if ( ! is_array( $rows ) || ! ( 'options' === $t['kind'] ? self::options_in( $rows ) : self::timers_in( $rows ) ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * One part of the settings or timed jobs in the copy.
	 *
	 * @param string $key  Key of the job.
	 * @param int    $n    Number of the thing.
	 * @param int    $part Number of the part.
	 * @return array|null See options() and timers(). Null = it cannot be read.
	 */
	private static function saved( $key, $n, $part ) {
		$copy = GuardNgin_Clean_Copy::get( $key, $n, $part );
		$rows = $copy ? unserialize( $copy['raw'], array( 'allowed_classes' => false ) ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		return is_array( $rows ) ? $rows : null;
	}

	/**
	 * Settings and timed jobs that are here, but not as in the copy: somebody made them again. Only their names, a value can be a secret.
	 *
	 * @param string $key  Key of the job.
	 * @param array  $job  Job.
	 * @param array  $skip Parts that are gone, see no_more().
	 * @return string[]|null Such as "the setting x". Null = it could not be compared.
	 */
	private static function others( $key, $job, $skip = array() ) {
		$out = array();
		foreach ( $job['things'] as $n => $t ) {
			for ( $part = 0; in_array( $t['kind'], array( 'options', 'jobs' ), true ) && $part < $t['parts']; ++$part ) {
				if ( isset( $skip[ "$n $part" ] ) ) {
					continue;
				}
				$rows = self::saved( $key, $n, $part );
				$now  = null === $rows ? null : ( 'options' === $t['kind'] ? self::options( array_column( $rows, 0 ) ) : self::timers( array_column( $rows, 1 ) ) );
				if ( null === $now ) {
					return null;
				}
				$there = 'options' === $t['kind'] ? array_column( $now, 1, 0 ) : array();
				foreach ( $rows as $row ) {
					if ( 'jobs' === $t['kind'] && 'other' === self::timer_is( $row, $rows, $now ) ) {
						$out[] = 'the timed job ' . $row[1];
					} elseif ( isset( $there[ $row[0] ] ) && $there[ $row[0] ] !== $row[1] ) {
						$out[] = 'the setting ' . $row[0];
					}
				}
			}
		}
		return array_values( array_unique( $out ) );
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
			return array( 'ok' => true, 'message' => GuardNgin_Goes_Backup::worker_kept() ? 'The point asks again.' : 'GuardNgin removes ManageWP by itself again, after a fresh complete backup.' ); // lane 156
		}
		$key  = isset( $line['new']['job'] ) ? (string) $line['new']['job'] : '';
		$jobs = self::sure();
		if ( null === $jobs ) {
			return array( 'ok' => false, 'message' => 'The database did not answer. Try it again in some minutes.' );
		}
		$job = isset( $jobs[ $key ] ) ? $jobs[ $key ] : self::found( $key );
		$job = $job && empty( $job['over'] ) ? self::settle( $key, $job ) : $job;
		if ( false === $job ) {
			return array( 'ok' => false, 'message' => 'The database did not answer. Try it again in some minutes.' );
		}
		$at   = self::at();
		$wait = array( 'ok' => true, 'runs' => true, 'message' => 'GuardNgin is putting it back. It goes on by itself in a few minutes, and the end is in History. You can close this page.' );
		if ( ! $job || ! empty( $job['over'] ) ) {
			return array( 'ok' => false, 'message' => 'There is no copy any more: it was kept for ' . self::DAYS . ' days, or Undo was done before.' );
		}
		if ( '' === $job['slug'] ) {
			return array( 'ok' => false, 'message' => 'GuardNgin does not know any more what is in this copy, so Undo does not work. The copy is there until ' . self::until( $job ) . ': press "Need help?" and tell us.' );
		}
		// lane clean-progress: before the next question. It waits because another one is at work.
		if ( 'wait' === $job['state'] ) {
			if ( ! self::keep( $key, null ) ) {
				return array( 'ok' => false, 'message' => 'The database did not answer. Try it again in some minutes.' );
			}
			GuardNgin_Clean_Look::refresh( $job['slug'] );
			return array( 'ok' => true, 'message' => 'It had not begun. Nothing was deleted.' );
		}
		if ( $at && $at['key'] !== $key ) {
			return array( 'ok' => false, 'message' => 'GuardNgin is busy with another clean-up. Try it again in some minutes.' );
		}
		if ( $at && in_array( $at['step'], array( 'look', 'build', 'verify', 'swap', 'back' ), true ) ) {
			return $wait;
		}
		if ( ! $at && 'run' === $job['state'] ) {
			// It lost its place, see next().
			self::plan();
			return array( 'ok' => false, 'message' => 'The clean-up stopped in the middle, and GuardNgin brings it to its end first. Press Undo again in some minutes.' );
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
			self::soon( self::CLICK ); // lane clean-progress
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
					if ( ! $copy ) {
						return self::not_as_it_was( $at, $job, $n );
					}
					$is = GuardNgin_Clean_Moved::rows_there( $t, $copy['raw'] ) ? 'something with the number of ' . ( empty( $t['own'] ) ? 'an old enquiry' : 'one of its entries' ) . ' in the table ' . $t['name'] : '';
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
				return self::undo_stops( $at, $job, 'Nothing was put back: ' . $is . ' is there again, so somebody uses it. The copy stays until ' . self::until( $job ) . '.' );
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
			return self::not_as_it_was( $at, $job, $n );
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
			return self::not_as_it_was( $at, $job, $n );
		}
		$last ? self::go_to( $at, 'build', $n + 1 ) : self::go_to( $at, 'verify', $n, $part + 1, array( 'after' => $p['last'] ) );
		return true;
	}

	/**
	 * Undo: something does not come out of the copy as it was.
	 *
	 * @param array $at  Place.
	 * @param array $job Job.
	 * @param int   $n   Number of the thing.
	 * @return bool
	 */
	private static function not_as_it_was( $at, $job, $n ) {
		$t = $job['things'][ $n ];
		$has = GuardNgin_Clean_Copy::has( $at['key'], $n, $t['parts'] );
		return self::undo_stops( $at, $job, 'Nothing was put back: ' . ( false === $has ? 'a part of the copy of ' . self::what( $t ) . ' is missing.' : self::what( $t ) . ' did not come out of the copy as it was.' . ( $has ? ' The copy stays until ' . self::until( $job ) . '.' : '' ) ) . self::ASK );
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
			$open = $new && file_exists( $new ) ? GuardNgin_Clean_Files::open( $new ) : true; // lane 156
			if ( null === $open ) {
				self::go_to( $at, 'swap', 0, $at['part'] + 1 );
				return false;
			}
			if ( ! $open || ( $new && file_exists( $new ) && ! self::put( $new, $t, $job ) ) ) {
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
		$social = empty( $job['whole'] ) ? '' : GuardNgin_Goes_Own::social_out( $job ); // lane resmush
		$other = self::others( $at['key'], $job );
		if ( null === $other ) {
			return false;
		}
		$job['done'] = time();
		$say         = 'Everything is back that ' . GuardNgin_Clean_List::one( $job['slug'] )['name'] . ' had here: ' . self::say( $job, true ) . '.';
		if ( $job['worker'] ) {
			$say = 'The plugin ManageWP Worker is back.' . self::plugins_on( $job, $job['moved'] );
		} elseif ( $job['moved'] ) {
			$say = 'Back: ' . self::say( $job, true ) . '.' . self::plugins_on( $job, $job['moved'] );
		} elseif ( ! empty( $job['whole'] ) ) {
			// lane 156
			$more = self::say( $job, true );
			$bad  = self::plugins_on( $job, true );
			$page = GuardNgin_Goes_Page::back( $job, true ); // lane sitemap-page
			if ( ! is_string( $page ) ) {
				false === $page && self::go_to( $at, 'swap', 0, $at['part'] + 1 );
				return false;
			}
			$bad  = '' === $bad && 'theme' !== $job['whole']['kind'] ? ( $job['on'] ? ' It is switched on, as before.' : ' It is switched off, as before.' ) : $bad;
			$auto = 'redirection' === $job['slug'] ? GuardNgin_Redirect_Auto::back() : '';
			$bad  = '' === $auto ? $bad : $auto;
			$say  = self::full( $job, true ) . ' is back' . ( '' === $more ? '' : ', with ' . $more ) . '.' . $bad . ' GuardNgin does not delete it again by itself.' . ( null === GuardNgin_Goes_Page::at( $job ) ? '' : ( '' === $page ? ' Its page and the links to it are back too.' : $page ) /* lane sitemap-page */ );
			self::fresh_pages( $job );
		}
		if ( self::has( $job, 'secrets' ) && ! empty( $job['whole'] ) ) {
			$say .= ' Its licence was not kept, so it may have to be entered again.'; // lane resmush
		} elseif ( self::has( $job, 'secrets' ) ) {
			$say .= ' Its keys were not kept, so connect this website in ManageWP again.';
		}
		$say .= $social;
		$say .= self::but( $job, $other );
		// GuardNgin itself wrote into the tables now. So the time since the plugin is gone begins again, see late().
		$seen = get_option( self::SEEN );
		if ( isset( $seen[ $job['slug'] ] ) ) {
			update_option( self::SEEN, array( $job['slug'] => time() ) + $seen, false );
		}
		$seen = get_option( self::PRINTS );
		self::print_all( array_diff_key( is_array( $seen ) ? $seen : array(), array( $job['slug'] => 1 ) ) );
		// lane undo-end: first History, then the copy. When PHP is killed in between, the timer does this step again, and History has the line
		// already. The other way round History offered an Undo for a copy that was gone.
		GuardNgin_Fixes::taken_back( isset( $job['line'] ) ? $job['line'] : '' );
		self::here( 'undo told' );
		if ( $other ) {
			$say = self::keeps( $job, $say );
		} else {
			self::no_copy( $at['key'], $job );
		}
		self::here( 'copy gone' );
		self::place( null );
		self::here( 'undo over' );
		GuardNgin_Clean_Files::leave();
		if ( self::$waits ) {
			self::$end = array( 'ok' => true, 'message' => $say );
		} else {
			if ( ! empty( $page ) ) {
				// lane sitemap-page: nobody waits for the sentence, so it goes into History.
				GuardNgin_Events::add( 'fix', GuardNgin_Clean_List::FIX . $job['slug'], 'info', 'Undo brought back ' . $job['name'] . ', but not everything of its page', array( 'ok' => true, 'message' => trim( $page ) ) );
			}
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
		$now = self::timers( array_column( $rows, 1 ) );
		$add = array();
		foreach ( $rows as $row ) {
			if ( '' === self::timer_is( $row, $rows, $now ) ) {
				$all += array( $row[0] => array() );
				$all[ $row[0] ][ $row[1] ][ $row[2] ] = $row[3];
				$add[] = serialize( $row ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			}
		}
		if ( ! $add ) {
			return true;
		}
		uksort( $all, 'strnatcasecmp' );
		_set_cron_array( $all );
		return ! array_diff( $add, array_map( 'serialize', self::timers( array_column( $rows, 1 ) ) ) );
	}

	/**
	 * Is a timed job of the copy here now? Put back beside another one of its kind it would run twice.
	 *
	 * @param array $row  One of timers().
	 * @param array $rows All of this copy.
	 * @param array $now  Those that are here now.
	 * @return string here (also when WordPress ran it meanwhile and wrote down its next time), other (somebody made it again in another
	 *                way), or empty (it is gone).
	 */
	private static function timer_is( $row, $rows, $now ) {
		$is   = '';
		$text = static function ( $x ) {
			return serialize( $x ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- an object in it is compared as its text.
		};
		$mine = array_map( $text, $rows );
		foreach ( $now as $x ) {
			if ( $text( $x ) === $text( $row ) ) {
				return 'here';
			}
			if ( $x[1] === $row[1] && $x[2] === $row[2] && ! in_array( $text( $x ), $mine, true ) ) {
				$is = $text( $x[3] ) === $text( $row[3] ) ? 'here' : ( $is ? $is : 'other' );
			}
		}
		return $is;
	}

	// ---------------------------------------------------------------- The website, and the end.

	/**
	 * Does a page open?
	 *
	 * @param string $url Address.
	 * @return bool|null Null = no answer in that time. lane slow
	 */
	private static function opens( $url ) {
		$r = GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), $url ), array( 'timeout' => GuardNgin_Job::cap( GuardNgin_Pace::patience() ) ) );
		return ! $r['code'] ? null : $r['code'] >= 200 && $r['code'] < 400 && false !== stripos( $r['body'], '</html>' ) && false === stripos( $r['body'], 'There has been a critical error' );
	}

	/**
	 * Copies whose time is over. What was deleted is only there, so a copy goes only when the note beside it and the list of jobs
	 * both say so, in two looks at least a day apart: the clock of a server can be wrong for a moment. A request that cannot read one
	 * of them, or that brings a job back into the list, deletes nothing.
	 *
	 * @param int|null $now Time.
	 */
	public static function expire( $now = null ) {
		$now = null === $now ? time() : $now;
		// In this order: a job is in the list before it has a copy.
		$copies = GuardNgin_Clean_Copy::there();
		$aside  = self::asides();
		$jobs   = self::sure();
		$at     = self::sure( GuardNgin_Clean_Timer::AT );
		if ( null === $copies || null === $aside || null === $jobs || null === $at ) {
			return;
		}
		$lost = array_keys( array_diff_key( $copies + $aside, $jobs ) );
		if ( $lost && ( array_filter( array_map( array( __CLASS__, 'found' ), $lost ) ) || ! $jobs ) ) {
			self::plan();
			return;
		}
		// One that cannot be brought back does not stop the others. A person sees it, see open_copies().
		foreach ( $jobs as $key => $job ) {
			if ( 'done' !== $job['state'] || ( isset( $at['key'] ) && $at['key'] === $key ) ) {
				continue;
			}
			if ( ! empty( $job['over'] ) ) {
				self::no_copy( $key, $job );
				continue;
			}
			$there = isset( $copies[ $key ] );
			if ( $there && ! $copies[ $key ] ) {
				// Made by 1.5.3 or older. It gets its note now, and is looked at with it the next time.
				GuardNgin_Clean_Copy::note( $key, $job, min( $now, $job['done'] ) );
				continue;
			}
			$more = array_diff_key( isset( $aside[ $key ] ) ? $aside[ $key ] : array(), array_flip( isset( $job['aside'] ) ? $job['aside'] : array() ) );
			if ( $more ) {
				// Nobody knew that this is still there.
				$job['aside'] = array_merge( isset( $job['aside'] ) ? $job['aside'] : array(), array_keys( $more ) );
				$job['names'] = array_merge( isset( $job['names'] ) ? $job['names'] : array(), ...array_values( $more ) );
				$job['found'] = $now;
				self::keep( $key, $job );
				continue;
			}
			if ( max( $job['done'], $there ? $copies[ $key ] : 0 ) > $now - self::DAYS * DAY_IN_SECONDS ) {
				if ( isset( $job['seen'] ) ) {
					unset( $job['seen'] );
					self::keep( $key, $job );
				}
				continue;
			}
			if ( ! isset( $job['seen'] ) || $job['seen'] > $now ) {
				$job['seen'] = $now;
				self::keep( $key, $job );
				continue;
			}
			if ( $job['seen'] > $now - DAY_IN_SECONDS || ! self::aside_out( $key, $job ) || ! GuardNgin_Clean_Copy::forget( $key ) ) {
				continue;
			}
			self::keep( $key, null );
			GuardNgin_Clean_Moved::is( $job['slug'] ) && GuardNgin_Clean_Moved::mean( $job['slug'] );
			$there && GuardNgin_Events::add( 'fix', GuardNgin_Clean_List::FIX . ( '' === $job['slug'] ? 'copy' : $job['slug'] ), 'info', 'A copy was deleted after ' . self::DAYS . ' days: ' . ( '' === $job['slug'] ? 'nobody knew any more what was in it' : ( empty( $job['whole'] ) ? 'what ' . GuardNgin_Clean_List::one( $job['slug'] )['name'] . ' had left' : self::full( $job ) ) ), array( 'ok' => true, 'by' => 'automatic', 'message' => 'Undo is not possible any more.' ) );
		}
	}

	/**
	 * Copies that a person should know of: GuardNgin found them without their job, something could not go back to its place, or they
	 * should be gone and are not.
	 *
	 * @return array One sentence for each.
	 */
	public static function open_copies() {
		$copies = GuardNgin_Clean_Copy::there();
		$aside  = self::asides();
		$jobs   = self::jobs();
		$out    = array();
		foreach ( $jobs as $key => $job ) {
			if ( 'done' !== $job['state'] || ! empty( $job['over'] ) || ( null !== $copies && ! isset( $copies[ $key ] ) && empty( $job['aside'] ) ) ) {
				continue;
			}
			$name = '' === $job['slug'] ? '' : GuardNgin_Clean_List::one( $job['slug'] )['name'];
			$what = ( '' === $name ? 'A copy, and nobody knows any more what is in it' : ( empty( $job['whole'] ) ? 'A copy of what ' . $name . ' left' : 'A copy of ' . self::full( $job ) ) ) . ( empty( $job['names'] ) ? '' : ', with ' . GuardNgin_Tools::join( $job['names'], 4 ) );
			// Since when should it be gone? One without a note cannot get one.
			$late = isset( $job['seen'] ) ? $job['seen'] : ( isset( $copies[ $key ] ) && ! $copies[ $key ] ? $job['done'] + self::DAYS * DAY_IN_SECONDS : time() );
			if ( $late < time() - 7 * DAY_IN_SECONDS ) {
				$out[] = $what . ': it should be gone since ' . self::until( $job ) . ', but GuardNgin cannot delete it.' . self::ASK;
			} elseif ( ! empty( $job['left'] ) ) {
				$out[] = $name . ': ' . $job['left'];
			} elseif ( ! empty( $job['found'] ) ) {
				$out[] = $what . ': it stays until ' . self::until( $job ) . '.' . ( self::in_history( $key ) ? ' Undo is in History.' : self::HELP );
			}
		}
		$lost = count( array_diff_key( (array) $copies + (array) $aside, $jobs ) );
		return array_merge( $out, array_fill( 0, $lost, 'A copy that GuardNgin cannot read, and so it stays.' . self::ASK ) );
	}

	/**
	 * Is there a line with Undo for this job?
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	private static function in_history( $key ) {
		foreach ( GuardNgin_Fix_Log::log() as $line ) {
			if ( isset( $line['new']['job'] ) && $line['new']['job'] === $key && ! empty( $line['ok'] ) && empty( $line['undone'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Delete what could not go back to its place, because somebody had made it again. Its days are over too.
	 *
	 * @param string $key Key.
	 * @param array  $job Job.
	 * @return bool
	 */
	private static function aside_out( $key, $job ) {
		foreach ( isset( $job['aside'] ) ? $job['aside'] : array() as $n ) {
			if ( false === $GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS `' . self::table( 'old', $key, $n ) . '`' ) || ! GuardNgin_Clean_Files::delete( self::folder( 'old', $key, $n ) ) ) { // phpcs:ignore WordPress.DB
				return false;
			}
		}
		GuardNgin_Clean_Files::leave();
		return true;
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
		$now = GuardNgin_Clean_Now::of( $line ); // lane clean-progress
		return $now ? GuardNgin_Clean_Now::word( $now['is'] ) . ': ' . lcfirst( $now['say'] ) : '';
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
			$job = 'wait' === $job['state'] ? self::settle( $key, $job ) : null;
			if ( $job && 'wait' === $job['state'] ) {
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
