<?php
/**
 * Update one plugin or theme with a way back.
 *
 * The work is cut into steps. The first ones only prepare, and nothing happens when PHP is killed there: check, pack the version of
 * now, download the new one, open the pages that are compared later. Then comes the window (GuardNgin_Window), in one request.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';
require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Update
 */
class GuardNgin_Update {

	/** Option: the update that is prepared or runs now. */
	const JOB = 'guardngin_update_job';

	/** Option: versions that did not work here, "kind:name" => version, time, why, tries, killed, unready (so often its own work after the
	 *  update was not ready in time). */
	const BAD = 'guardngin_update_bad';

	/** A job that did not end after this time starts again. */
	const OLD = 2 * HOUR_IN_SECONDS;

	/** An update is tried so many times when it was not the fault of the new version. */
	const TRIES = 2;

	/** 1.5.18: so often a new version gives no answer while the version before does. Then it is not tried any more. */
	const SILENT = 3;

	/** Days for which the version before is kept, and versions per plugin. */
	const DAYS = 14;

	/** Steps in order, and what a person reads meanwhile. */
	const STEPS = array( 'look', 'pack', 'fetch', 'pages', 'window' );

	/**
	 * Is this update ours at this moment? Then GuardNgin_Record leaves the line for History to us.
	 *
	 * @var string
	 */
	public static $now = '';

	/**
	 * What became of the database step of the plugin that is updated now: done, none, later (it takes too long), left (not tried) or button
	 * (it waits for a person, lane 157).
	 * Empty = this plugin has none.
	 *
	 * @var string
	 */
	public static $data = '';

	/**
	 * Folder with the versions before.
	 *
	 * @return string Empty = it cannot be made.
	 */
	public static function folder() {
		$dir = WP_CONTENT_DIR . '/guardngin/versions';
		if ( ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		is_file( dirname( $dir ) . '/index.php' ) || @file_put_contents( dirname( $dir ) . '/index.php', "<?php\n// Nothing here.\n" ); // phpcs:ignore WordPress
		// A web server such as nginx does not read .htaccess: there only the long names in this folder keep the copies secret.
		foreach ( array( 'index.php' => "<?php\n// Nothing here.\n", '.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ) as $name => $text ) {
			if ( ! is_file( $dir . '/' . $name ) ) {
				@file_put_contents( $dir . '/' . $name, $text ); // phpcs:ignore WordPress
			}
		}
		return $dir;
	}

	/**
	 * What WordPress knows about the update of a plugin or theme.
	 *
	 * @param string $kind plugin or theme.
	 * @param string $name File of the plugin, folder of the theme.
	 * @return array|null title, from, to, package, path, main, active, network, needs, php, slug (name on wordpress.org, when it is offered from
	 *                    there). For a known hole also goal (to is the version that closes it) and older (it is not the newest one).
	 */
	public static function offer( $kind, $name ) {
		$all   = get_site_transient( 'update_' . $kind . 's' );
		$offer = isset( $all->response[ $name ] ) ? (array) $all->response[ $name ] : array();
		$slug  = isset( $offer['id'], $offer['package'] ) && 'plugin' === $kind && GuardNgin_Update_Plan::is_home( $offer['package'] ) && preg_match( '~^w\.org/plugins/([\w.-]+)$~D', (string) $offer['id'], $m ) ? $m[1] : '';
		$path  = 'plugin' === $kind ? WP_PLUGIN_DIR . '/' . dirname( $name ) : get_theme_root( $name ) . '/' . $name;
		$main  = 'plugin' === $kind ? WP_PLUGIN_DIR . '/' . $name : $path . '/style.css';
		clearstatcache();
		if ( ! is_file( $main ) || ( 'plugin' === $kind && '.' === dirname( $name ) ) ) {
			return null;
		}
		$head = get_file_data( $main, array( 'name' => 'plugin' === $kind ? 'Plugin Name' : 'Theme Name', 'version' => 'Version' ) );
		// lane 157: for a known hole not the newest version, but the one that was chosen for it.
		$goal = $offer && 'plugin' === $kind ? GuardNgin_Update_Holes::goal( $name, $head['version'] ) : null;
		$more = array();
		if ( $goal && '' !== $goal['package'] ) {
			$more  = array( 'goal' => true, 'older' => true );
			$offer = array( 'new_version' => $goal['to'], 'package' => $goal['package'], 'requires' => $goal['requires'], 'requires_php' => $goal['php'] );
		} elseif ( $goal && isset( $offer['new_version'] ) && $goal['to'] === (string) $offer['new_version'] ) {
			$more  = array( 'goal' => true, 'older' => false );
			$offer = array( 'requires' => '' === $goal['requires'] ? ( isset( $offer['requires'] ) ? $offer['requires'] : '' ) : $goal['requires'], 'requires_php' => '' === $goal['php'] ? ( isset( $offer['requires_php'] ) ? $offer['requires_php'] : '' ) : $goal['php'] ) + $offer;
		}
		return $more + array(
			'title'   => wp_strip_all_tags( $head['name'] ),
			'from'    => $head['version'],
			'to'      => isset( $offer['new_version'] ) ? (string) $offer['new_version'] : '',
			'package' => isset( $offer['package'] ) ? (string) $offer['package'] : '',
			'path'    => wp_normalize_path( $path ),
			'main'    => 'plugin' === $kind ? wp_normalize_path( $main ) : wp_normalize_path( $path . '/functions.php' ),
			'active'  => 'plugin' === $kind ? GuardNgin_Window::is_on( $name ) : in_array( $name, array( get_stylesheet(), get_template() ), true ),
			'network' => 'plugin' === $kind && is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $name ] ),
			'needs'   => isset( $offer['requires'] ) ? (string) $offer['requires'] : '',
			'php'     => isset( $offer['requires_php'] ) ? (string) $offer['requires_php'] : '',
			'slug'    => $slug,
		);
	}

	/**
	 * Why this update cannot be made now.
	 *
	 * @param string     $kind  Kind.
	 * @param string     $name  Name.
	 * @param array|null $offer From offer().
	 * @return string Empty = it can.
	 */
	public static function refused( $kind, $name, $offer ) {
		if ( ! $offer ) {
			return 'it has no folder of its own';
		}
		if ( 'plugin' === $kind && GUARDNGIN_BASENAME === $name ) {
			return 'GuardNgin is updated by WordPress, with a way back of its own';
		}
		if ( '' === $offer['to'] || ! GuardNgin_Holes::cmp( $offer['to'], $offer['from'], 'gt' ) ) {
			return 'there is no newer version for it';
		}
		if ( '' === $offer['package'] ) {
			return GuardNgin_Update_Holes::closed( 'plugin' === $kind ? $name : '' ); // lane 157.
		}
		$why = self::misfit( $offer );
		$why = '' === $why ? GuardNgin_Update_Plan::blocked() : $why;
		return '' === $why ? GuardNgin_Window::blocked( $offer['path'] ) : $why;
	}

	/**
	 * What the new version needs and this website does not have.
	 *
	 * @param array $offer From offer().
	 * @return string Empty = nothing.
	 */
	public static function misfit( $offer ) {
		if ( '' !== $offer['php'] && ! GuardNgin_Holes::cmp( PHP_VERSION, $offer['php'], 'ge' ) ) {
			return 'version ' . $offer['to'] . ' needs PHP ' . $offer['php'] . ', this website has ' . PHP_VERSION;
		}
		if ( '' !== $offer['needs'] && ! GuardNgin_Holes::cmp( strtok( get_bloginfo( 'version' ), '-' ), $offer['needs'], 'ge' ) ) {
			return 'version ' . $offer['to'] . ' needs WordPress ' . $offer['needs'] . ', this website has ' . get_bloginfo( 'version' );
		}
		return '';
	}

	/**
	 * join 1.7.0: is another work of GuardNgin in the middle? Then no update begins, none is taken back, and no database step is done.
	 *
	 * @return string Reason. Empty = no.
	 */
	public static function others() {
		$busy = GuardNgin_Clean::busy(); // join holes
		if ( '' !== $busy ) {
			return 'GuardNgin deletes ' . $busy . ' or brings it back at this moment. Try it again in some minutes';
		}
		// join 160: a change over several requests compares the website with how it was before.
		$busy = GuardNgin_Standard::half_done();
		if ( '' !== $busy ) {
			return rtrim( $busy, '.' ) . '. Try it again in some minutes';
		}
		// The same for a fix that needs several requests, and for redirects that are being tested.
		if ( '' !== GuardNgin_Steps::going() || ( class_exists( 'GuardNgin_Redirects', false ) && GuardNgin_Redirects::load() && 'now' === GuardNgin_Redirect_Move::moves() ) ) {
			return 'GuardNgin is still testing another change. Try it again in some minutes';
		}
		return '';
	}

	/**
	 * Begin an update. work() does it.
	 *
	 * @param string $kind plugin or theme.
	 * @param string $name File of the plugin, folder of the theme.
	 * @param string $by   night, person or command.
	 * @param bool   $hole Does it close a known hole?
	 * @param string $seen What the question before the click has said about changes in the files, see GuardNgin_Update_Same::mark().
	 * @return string Reason why not. Empty = it has begun.
	 */
	public static function start( $kind, $name, $by, $hole = false, $seen = '' ) {
		$job = self::job();
		if ( $job && ( $job['kind'] !== $kind || $job['name'] !== $name ) && $job['begun'] > time() - self::OLD ) {
			return 'the update of ' . $job['title'] . ' is not finished';
		}
		if ( $job && $job['begun'] > time() - self::OLD ) {
			return ''; // The same one, asked again.
		}
		$busy = self::others();
		if ( '' !== $busy ) {
			return $busy;
		}
		$offer = self::offer( $kind, $name );
		$why   = self::refused( $kind, $name, $offer );
		if ( '' !== $why ) {
			return $why;
		}
		self::drop( $job );
		unset( $offer['package'] ); // lane 157: the address of a paid plugin has its licence in it. step_fetch() asks for it again.
		self::save( array( 'kind' => $kind, 'name' => $name, 'by' => $by, 'hole' => $hole, 'seen' => $seen, 'user' => 'person' === $by ? get_current_user_id() : 0 /* join 1.7.0: for the Activity log */, 'begun' => time(), 'step' => 'look', 'n' => 0, 'deaths' => 0, 'id' => strtolower( wp_generate_password( 32, false ) ) ) + $offer );
		return '';
	}

	/**
	 * The job of now.
	 *
	 * @return array|null
	 */
	public static function job() {
		$job = GuardNgin_Lock::fresh( self::JOB, null );
		return is_array( $job ) && isset( $job['step'], $job['kind'], $job['name'], $job['begun'] ) ? $job : null;
	}

	/**
	 * join 160: is an update at work? Then no change over several requests may begin or go on: it would take a fault of the new version for its
	 * own. A job that nobody goes on with does not count.
	 *
	 * @return bool
	 */
	public static function is_on() {
		$job = self::job();
		return $job && $job['begun'] > time() - self::OLD;
	}

	/**
	 * Keep the place.
	 *
	 * @param array $job Job.
	 */
	private static function save( $job ) {
		update_option( self::JOB, $job, false );
	}

	/**
	 * Forget a job, with what it has prepared.
	 *
	 * @param array|null $job  Job.
	 * @param bool       $pack The packed version too?
	 */
	private static function drop( $job, $pack = true ) {
		if ( $job ) {
			self::zip( $job ) && wp_delete_file( self::zip( $job ) );
			foreach ( $pack ? GuardNgin_Pack::parts( self::pack( $job ) ) : array() as $file ) {
				wp_delete_file( $file );
			}
			delete_option( self::JOB );
		}
	}

	/**
	 * Start of the names of the packed version.
	 *
	 * @param array $job Job.
	 * @return string
	 */
	private static function pack( $job ) {
		return self::folder() . '/' . $job['id'] . '-' . sanitize_file_name( basename( $job['path'] ) . '-' . $job['from'] );
	}

	/**
	 * The downloaded new version.
	 *
	 * @param array $job Job.
	 * @return string Empty = it is not there.
	 */
	private static function zip( $job ) {
		$file = self::folder() . '/' . $job['id'] . '-new.zip';
		return is_file( $file ) ? $file : '';
	}

	/**
	 * Work on the job until it is done or the time of this request is over.
	 *
	 * @return array|null ok, message. Null = there is more to do.
	 */
	public static function work() {
		while ( true ) {
			$job = self::job();
			if ( ! $job ) {
				return array( 'ok' => false, 'message' => 'No update is waiting.' );
			}
			if ( GuardNgin_Guard::read( 'open' ) && ! GuardNgin_Guard::hold( 'lock' ) ) {
				return null; // Another request is in the middle of it.
			}
			if ( 'window' === $job['step'] && 'night' === $job['by'] && '' !== GuardNgin_Update_Calm::why() ) {
				// Somebody came while the pages were tested. When it is calm again, they are tested again.
				unset( $job['urls'] );
				self::save( array( 'step' => 'pages', 'n' => 0, 'at' => 0 ) + $job );
				return null;
			}
			// PHP was killed in this step before, perhaps because of it.
			if ( ! empty( $job['at'] ) && ++$job['deaths'] > self::TRIES ) {
				return self::fail( $job, 'the server stops the work before it is done' );
			}
			$job['at'] = 1;
			self::save( $job );
			GuardNgin_Window::step( 'step-' . $job['step'] );
			$r = GuardNgin_Quiet::run(
				static function () use ( $job ) {
					return call_user_func( array( __CLASS__, 'step_' . $job['step'] ), $job );
				},
				'GuardNgin made a mistake, see the error log'
			);
			if ( is_array( $r ) && isset( $r['later'] ) ) { // 1.5.19: first, because the window can say it too.
				return self::later( $job, $r['why'], $r['later'], isset( $r['inner'] ) ? $r['inner'] : '' );
			}
			if ( is_array( $r ) && isset( $r['rest'] ) ) {
				self::save( array( 'at' => 0, 'asked' => 1 ) + $job ); // 1.5.19: the same step again, with all the time of a new request.
				return null;
			}
			if ( 'window' === $job['step'] ) {
				return self::result( $job, $r );
			}
			if ( is_string( $r ) ) {
				return self::fail( $job, $r );
			}
			$r['at'] = 0;
			if ( $r['step'] === $job['step'] && 0 === $r['n'] ) {
				$r['step'] = self::STEPS[ array_search( $job['step'], self::STEPS, true ) + 1 ];
			}
			self::save( $r );
			if ( ! GuardNgin_Job::more() || 'window' === $r['step'] && 'window' !== $job['step'] && ! self::fits() ) {
				return null;
			}
		}
	}

	/**
	 * The window needs a request of its own, with as much time as the server gives.
	 *
	 * @return bool
	 */
	private static function fits() {
		return 'cli' === PHP_SAPI || GuardNgin_Job::more( 1 );
	}

	/**
	 * It ends before anything has changed.
	 *
	 * @param array  $job Job.
	 * @param string $why Reason.
	 * @return array
	 */
	private static function fail( $job, $why ) {
		if ( in_array( $why, GuardNgin_Window::BUSY, true ) ) {
			return self::later( $job, $why, 'lock' );
		}
		self::bad( $job, $why, false );
		self::drop( $job );
		$log               = GuardNgin_Window::log();
		$log[ $job['id'] ] = array( 'kind' => $job['kind'], 'name' => $job['name'], 'title' => $job['title'], 'from' => $job['from'], 'to' => $job['to'], 'start' => time(), 'end' => time(), 'by' => $job['by'], 'result' => 'failed', 'why' => $why, 'killed' => false, 'pack' => '', 'sum' => '', 'copies' => false );
		update_option( GuardNgin_Window::LOG, array_slice( $log, -GuardNgin_Window::LINES, null, true ), false );
		self::event( $log[ $job['id'] ] );
		return array( 'ok' => false, 'message' => $job['title'] . ' was not updated: ' . $why . '. Nothing has changed.' );
	}

	/**
	 * It ends before anything has changed, and the new version has nothing to do with it: no line in History, and it does not count as a try.
	 *
	 * @param array  $job  Job.
	 * @param string $why  Reason.
	 * @param string $code Key of GuardNgin_Update_Plan::LATER, or ask: a person has to say yes first. new: there is a newer version now, and
	 *                     the plan of the night knows what to do with that one.
	 * @param string $inner What it was exactly. No page shows it.
	 * @return array
	 */
	private static function later( $job, $why, $code, $inner = '' ) {
		'night' === $job['by'] && 'new' !== $code && self::wait( $job, $why, $code, $inner );
		self::drop( $job );
		'next' === $code && GuardNgin_Update_Holes::look(); // lane 157: another version has to close the hole.
		return array( 'ok' => false, 'message' => $job['title'] . ' was not updated: ' . $why . '. Nothing has changed.' );
	}

	/**
	 * Try this one again in the next night.
	 *
	 * @param array  $x    kind, name, to.
	 * @param string $why  Reason.
	 * @param string $code Key of GuardNgin_Update_Plan::LATER.
	 * @param string $inner See later().
	 */
	private static function wait( $x, $why, $code, $inner = '' ) {
		$all         = self::bads();
		$key         = $x['kind'] . ':' . $x['name'];
		$old         = isset( $all[ $key ] ) && $all[ $key ]['version'] === $x['to'] ? $all[ $key ] : array();
		if ( $old && $old['tries'] < 99 && $old['time'] < time() - WEEK_IN_SECONDS ) {
			$old = array_intersect_key( $old, array( 'unready' => 1 ) ); // Its week is over. With the time of now, the failures of then would cost one more week.
		}
		$all[ $key ] = array( 'time' => time(), 'later' => $code, 'inner' => $inner ) + $old + array( 'version' => $x['to'], 'why' => $why, 'tries' => 0, 'killed' => false );
		update_option( self::BAD, $all, false );
	}

	/**
	 * An update that the rules wanted and that could not begin.
	 *
	 * @param array  $x   Row of GuardNgin_Update_Plan::all().
	 * @param string $why Reason.
	 */
	public static function not_started( $x, $why ) {
		if ( in_array( $why, GuardNgin_Window::BUSY, true ) ) {
			self::wait( $x, $why, 'lock' );
			return;
		}
		self::bad( $x, $why, false );
		self::bad( $x, $why, false ); // Not again in this week.
	}

	/**
	 * This version is not installed by itself any more.
	 *
	 * @param array  $x   kind, name, to.
	 * @param string $why Reason.
	 */
	public static function never( $x, $why ) {
		self::bad( $x, $why, true );
	}

	/**
	 * Forget the job of now, when nothing has changed yet.
	 */
	public static function forget() {
		if ( ! GuardNgin_Guard::read( 'open' ) ) {
			self::drop( self::job() );
		}
	}

	/**
	 * Remember a version that did not work here.
	 *
	 * @param array  $x     Job or line: kind, name, to.
	 * @param string $why   Reason.
	 * @param bool   $guilt Was it the new version? Then it is not tried again.
	 */
	private static function bad( $x, $why, $guilt ) {
		$all         = self::bads();
		$key         = $x['kind'] . ':' . $x['name'];
		$was         = isset( $all[ $key ] ) && $all[ $key ]['version'] === $x['to'] ? $all[ $key ] : array();
		$old         = $was ? $was['tries'] : 0;
		$late        = ( isset( $was['unready'] ) ? $was['unready'] : 0 ) + ( isset( $x['slow'] ) && 'unready' === $x['slow'] ? 1 : 0 ); // lane 157.
		$mute        = ( isset( $was['silent'] ) ? $was['silent'] : 0 ) + ( isset( $x['slow'] ) && 'silent' === $x['slow'] ? 1 : 0 ); // 1.5.18.
		$guilt       = $guilt || $mute >= self::SILENT;
		$all[ $key ] = array( 'silent' => $mute, 'unready' => $late, 'version' => $x['to'], 'time' => time(), 'why' => $why, 'tries' => $guilt ? 99 : $old + 1, 'killed' => ! empty( $x['killed'] ), 'slow' => ! empty( $x['slow'] ), 'person' => ! empty( $x['person'] ) ); // slow: join 1.7.0. person: taken back by one, lane 157.
		update_option( self::BAD, $all, false );
	}

	/**
	 * Was PHP stopped in the update to this version the last time? Perhaps the server does not give so much time. Then the update is
	 * tried once more without the database step inside, so that the website is closed for a shorter time.
	 *
	 * @param array $job kind, name, to.
	 * @return bool
	 */
	private static function was_killed( $job ) {
		$all = self::bads();
		$x   = isset( $all[ $job['kind'] . ':' . $job['name'] ] ) ? $all[ $job['kind'] . ':' . $job['name'] ] : array();
		return ! empty( $x['killed'] ) && $x['version'] === $job['to'];
	}

	/**
	 * Versions that did not work.
	 *
	 * @return array
	 */
	public static function bads() {
		$all = GuardNgin_Lock::fresh( self::BAD, array() );
		return array_filter(
			is_array( $all ) ? $all : array(),
			static function ( $x ) {
				return ! self::never_asked( $x ) && ! self::was_moved( $x );
			}
		);
	}

	/**
	 * 1.5.16.2: an older GuardNgin noted "gives no answer" as the fault of the new version, also when it had no time left to ask the page. Such
	 * a note does not count. There are no new ones: now it always says "slow" too, see GuardNgin_Window::compare().
	 *
	 * @param array $x Row of bads(), or a line of the log.
	 * @return bool
	 */
	public static function never_asked( $x ) {
		return empty( $x['slow'] ) && empty( $x['person'] ) && isset( $x['why'] ) && 1 === preg_match( '~ gives no answer$~D', $x['why'] );
	}

	/**
	 * 1.5.19: until then it counted as a try when the list of WordPress was empty for a moment. Such a note does not count. There are no new
	 * ones, see moved().
	 *
	 * @param array $x Row of bads().
	 * @return bool
	 */
	private static function was_moved( $x ) {
		return isset( $x['why'], $x['tries'] ) && $x['tries'] < 99 && 'something changed while the update was prepared' === $x['why'];
	}

	/**
	 * Did this version fail here, so that it is not installed by itself any more?
	 *
	 * @param string $kind    Kind.
	 * @param string $name    Name.
	 * @param string $version Version.
	 * @return array|null version, time, why, tries.
	 */
	public static function is_bad( $kind, $name, $version ) {
		$all = self::bads();
		$x   = isset( $all[ $kind . ':' . $name ] ) ? $all[ $kind . ':' . $name ] : null;
		// Not the fault of the new version, such as a full disk: it gets another chance after a week.
		// join 1.7.0: after a slow website it waits for a week too, already the first time. Each try closes the website for some minutes.
		return $x && $x['version'] === $version && ( $x['tries'] >= 99 || ( ( $x['tries'] >= self::TRIES || ! empty( $x['slow'] ) ) && $x['time'] > time() - WEEK_IN_SECONDS ) ) ? $x : null;
	}

	/**
	 * Is everything as it was when the job began, and is there room?
	 *
	 * @param array $job Job.
	 * @return array|string Job, or why not, or later and why: see later().
	 */
	private static function step_look( $job ) {
		if ( ! empty( $job['slug'] ) ) {
			// Now, not from an old answer: somebody can have changed or repaired a file since then.
			$r    = GuardNgin_Update_Same::look( $job['name'], $job );
			$why  = GuardNgin_Update_Same::why( $r['how'], $r['what'] );
			$sign = $why;
			if ( '' !== $why && 'night' === $job['by'] ) {
				return '' === $r['how'] ? array( 'later' => 'net', 'why' => $why ) : $why . '. A person has to decide';
			}
			// The question before the click has named these files. Or it has said that changes get lost, and wordpress.org does not answer now.
			if ( 'person' === $job['by'] ) {
				$more = isset( $r['others'] ) ? $r['others'] : '';
				$sign = GuardNgin_Update_Same::sign( $r['how'], $r['what'], $more );
				$why  = GuardNgin_Update_Same::full( $r['how'], $r['what'], $more ); // join 1.7.0: perhaps nobody knew it when the question was made. The command line says it always.
			}
			$told = ! empty( $job['seen'] ) && ( ( '' === $r['how'] && GuardNgin_Update_Same::mark( GuardNgin_Update_Same::sign( 'same', '', 'x' ) ) !== $job['seen'] /* that one has only said that there are other files */ ) || GuardNgin_Update_Same::mark( $sign ) === $job['seen'] );
			if ( '' !== $why && ! $told && ! GuardNgin_Update_Same::said( $job['name'], $sign ) ) {
				return array( 'later' => 'ask', 'why' => $why . '. Press the button again to install it all the same' );
			}
		}
		$files = GuardNgin_Pack::files( $job['path'] );
		if ( ! $files ) {
			return 'its folder has something that cannot be copied';
		}
		$size = array_sum( array_map( static function ( $n ) {
			return max( 0, $n );
		}, $files ) );
		$free = GuardNgin_Sight::can( 'disk_free_space' ) ? @disk_free_space( WP_CONTENT_DIR ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a hosting company can forbid it.
		if ( $free && $free < 3 * $size + 50 * MB_IN_BYTES ) {
			return 'the disk of the server has too little space';
		}
		if ( ! self::folder() ) {
			return 'GuardNgin cannot write into wp-content';
		}
		$own           = GuardNgin_Update_Data::of( $job['path'] );
		$bytes         = array_sum( $own );
		$all           = GuardNgin_Update_Steps::has( $job ) ? GuardNgin_Update_Steps::tables( $own ) : array();
		$job['inside'] = $all && array_sum( $all ) <= GuardNgin_Update_Data::LARGEST && ! self::was_killed( $job );
		if ( ! empty( $job['hole'] ) && GuardNgin_Update_Steps::WOO === $job['name'] ) {
			$job['inside'] = false; // lane 157: it has no way back, so a person starts it. See GuardNgin_Way_Home::hold().
		}
		if ( GuardNgin_Update_Rocket::is( $job ) ) {
			$job['inside'] = true; // lane 157: never without it, see GuardNgin_Update_Rocket.
			$all           = $own;
		}
		$job['tables'] = array_keys( $job['inside'] ? $all : $own );
		if ( $bytes > GuardNgin_Update_Data::LARGEST ) {
			GuardNgin_Runner::load( 'backup' );
			if ( GuardNgin_Check_Backup::last_sure() < time() - DAY_IN_SECONDS ) {
				$why = 'its tables in the database have ' . GuardNgin_Tools::mb( $bytes ) . ', too much for a copy, and there is no complete backup of the last 24 hours';
				return array( 'later' => 'large', 'why' => $why ); // lane 157: no fault of the new version. It waits for a backup. join 1.7.0: a normal update too, or a backup that is not compared yet would cost it its tries.
			}
			$job['tables'] = array();
		}
		$job['sum']   = GuardNgin_Pack::sum( $job['path'] );
		$job['mode']  = fileperms( $job['path'] ) & 0777; // The pack has the rights of everything in the folder.
		$job['shape'] = GuardNgin_Update_Data::shape( $own );
		return $job;
	}

	/**
	 * Pack the version of now. Every part is read back.
	 *
	 * @param array $job Job.
	 * @return array|string
	 */
	private static function step_pack( $job ) {
		$n = GuardNgin_Pack::make( $job['path'], self::pack( $job ), $job['n'] );
		if ( is_string( $n ) ) {
			return $n;
		}
		$job['n']    = $n;
		$job['pack'] = basename( self::pack( $job ) );
		return $job;
	}

	/**
	 * Download the new version, the way WordPress does it: with the licence and the signature check of the maker.
	 *
	 * @param array $job Job.
	 * @return array|string
	 */
	private static function step_fetch( $job ) {
		$is = self::moved( $job );
		if ( $is ) {
			return $is;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$now = self::offer( $job['kind'], $job['name'] );
		$up = new WP_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$up->init();
		$up->fs_connect( array( WP_CONTENT_DIR ) );
		$file = $up->download_package( $now['package'], false, array( $job['kind'] => $job['name'] ) );
		if ( is_wp_error( $file ) ) {
			$soft = $file->get_error_data( 'softfail-filename' );
			if ( ! $soft ) {
				return 'the download did not work: ' . GuardNgin_Text::short( $file->get_error_message() );
			}
			$file = $soft;
		}
		$to = self::folder() . '/' . $job['id'] . '-new.zip';
		$ok = @copy( $file, $to ) && md5_file( $file ) === md5_file( $to ); // phpcs:ignore WordPress
		if ( $file !== $now['package'] ) {
			wp_delete_file( $file );
		}
		if ( ! $ok ) {
			return 'the new version cannot be saved, the disk can be full';
		}
		$night = 'night' === $job['by'];
		// lane less-notices: our own plugin comes from our own place, and our signature says so. Also after a click.
		$vault = 'plugin' === $job['kind'] && GuardNgin_Way_Home::is_vault( $job['name'] );
		if ( $vault && ! GuardNgin_Vault_Install::is_ours( $to, $job['name'], $job['to'], $now['package'] ) ) {
			return function_exists( 'hash_file' ) ? 'its package is not signed with the key of its maker' : 'the hosting company has switched off hash_file() in PHP, so nothing can prove its package';
		}
		if ( $night && ! $vault && ! GuardNgin_Update_Plan::is_home( $now['package'] ) && ( empty( $job['hole'] ) || ! GuardNgin_Update_Holes::is_maker( $job['name'], $now['package'] ) ) ) { // maker: lane 157.
			return 'its package does not come from wordpress.org any more';
		}
		if ( $night && ! GuardNgin_Update_Plan::same_package( $job, (int) filesize( $to ) ) ) {
			return 'its maker has put out another package under the same number, so its days begin again';
		}
		$why = empty( $job['goal'] ) ? '' : self::right( $to, $job ); // lane 157.
		if ( '' !== $why ) {
			return $why;
		}
		$why = 'plugin' === $job['kind'] ? self::unfit( $to, $job ) : '';
		if ( '' !== $why && GuardNgin_Update_Plan::told( $job ) !== $why ) {
			GuardNgin_Update_Plan::told( $job, $why );
			return $why . ( $night ? '. A person has to decide' : '. Press the button again to install it all the same' );
		}
		return $job;
	}

	/**
	 * Is this package the version that closes the hole, and does it run here? wordpress.org says what a version needs only for the newest
	 * one. // lane 157
	 *
	 * @param string $zip File.
	 * @param array  $job Job.
	 * @return array|string Reason why not, or later and why: see later(). Empty = all is well.
	 */
	private static function right( $zip, $job ) {
		$text = self::text( $zip, $job );
		if ( self::head( $text, 'Version' ) !== $job['to'] ) {
			$why = 'the package of version ' . $job['to'] . ' is another version, or another plugin';
			if ( empty( $job['older'] ) ) {
				return $why;
			}
			GuardNgin_Update_Holes::skip( $job['name'], $job['to'] );
			return array( 'later' => 'next', 'why' => $why );
		}
		$needs = array( 'php' => self::head( $text, 'Requires PHP' ), 'needs' => self::head( $text, 'Requires at least' ), 'to' => $job['to'] );
		$why   = self::misfit( $needs );
		if ( '' === $why ) {
			return '';
		}
		GuardNgin_Update_Holes::needs( $job['name'], $needs['php'], $needs['needs'] );
		return array( 'later' => 'needs', 'why' => $why );
	}

	/**
	 * What the new version says in its own first lines about the plugins around it. Nobody else knows that before the download.
	 *
	 * @param string $zip File.
	 * @param array  $job Job.
	 * @return string Why it does not fit, empty = it does.
	 */
	private static function unfit( $zip, $job ) {
		return self::reads( self::text( $zip, $job ), $job['to'], defined( 'WC_VERSION' ) ? WC_VERSION : '', dirname( $job['name'] ), ! empty( $job['hole'] ) );
	}

	/**
	 * First lines of the main file in the package.
	 *
	 * @param string $zip File.
	 * @param array  $job Job.
	 * @return string Empty = it is not in there.
	 */
	private static function text( $zip, $job ) {
		$text = '';
		if ( class_exists( 'ZipArchive' ) ) {
			$z    = new ZipArchive();
			$text = true === $z->open( $zip ) ? (string) $z->getFromName( $job['name'], 8192 ) : '';
		} else {
			require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
			$all  = ( new PclZip( $zip ) )->extract( PCLZIP_OPT_BY_NAME, $job['name'], PCLZIP_OPT_EXTRACT_AS_STRING );
			$text = isset( $all[0]['content'] ) ? substr( $all[0]['content'], 0, 8192 ) : '';
		}
		return $text;
	}

	/**
	 * One of these lines.
	 *
	 * @param string $text First lines of the main file.
	 * @param string $name Such as Version.
	 * @return string Empty = there is none.
	 */
	private static function head( $text, $name ) {
		return preg_match( '~^[ \t/*#@]*' . $name . ':(.*)$~mi', $text, $m ) ? trim( preg_replace( '~\s*(?:\*/|\?>).*~', '', $m[1] ) ) : '';
	}

	/**
	 * See unfit().
	 *
	 * @param string $text   First lines of the main file.
	 * @param string $to     Version.
	 * @param string $shop   Version of WooCommerce here, empty = none.
	 * @param string $folder Folder of the plugin.
	 * @param bool   $hole   Does it close a known hole? Then it is enough that nobody says that it does not work.
	 * @return string
	 */
	public static function reads( $text, $to, $shop, $folder, $hole = false ) {
		$why = GuardNgin_Update_Plan::unfit( $folder, $to, self::head( $text, 'Requires Plugins' ), $hole );
		if ( '' !== $why || '' === $shop || 'woocommerce' === $folder ) {
			return $why;
		}
		$least = self::head( $text, 'WC requires at least' );
		$most  = self::head( $text, 'WC tested up to' );
		if ( '' !== $least && GuardNgin_Holes::cmp( $shop, $least, 'lt' ) ) {
			return 'version ' . $to . ' needs WooCommerce ' . $least . ', this shop has ' . $shop;
		}
		return ! $hole && (int) $most && (int) $most < (int) $shop ? 'version ' . $to . ' was tested by its maker only up to WooCommerce ' . $most . ', this shop has ' . $shop : '';
	}

	/**
	 * Open the pages before the update. Only what works now can be compared later.
	 *
	 * @param array $job Job.
	 * @return array|string
	 */
	private static function step_pages( $job ) {
		GuardNgin_Update_Parts::about( $job['path'] );
		if ( ! isset( $job['urls'] ) ) {
			$job['urls']   = GuardNgin_Update_Pages::pages( ! $job['active'] );
			$job['before'] = array();
			$job['need']   = 0;
			GuardNgin_Update_Pages::logout_killed();
		}
		try {
			foreach ( array_slice( $job['urls'], $job['n'], null, true ) as $name => $url ) {
				$r = GuardNgin_Update_Pages::look( $name, $url );
				if ( $r['gate'] ) {
					return 'another update is not finished';
				}
				if ( ! GuardNgin_Update_Pages::usable( $name, $r ) ) {
					$was = $r;
					$r   = GuardNgin_Update_Pages::look( $name, $url );
					if ( 'night' === $job['by'] && ! empty( $job['hole'] ) ) { // lane 157: not while the website breaks off by itself.
						$now = GuardNgin_Update_Pages::usable( $name, $r );
						if ( $now && ( ! $was['code'] || $was['code'] >= 500 ) ) {
							return array( 'later' => 'broke', 'why' => GuardNgin_Update_Plan::LATER['broke'] );
						}
						if ( ! $now && 'home' === $name ) {
							return array( 'later' => 'home', 'why' => GuardNgin_Update_Plan::LATER['home'] );
						}
					}
				}
				++$job['n'];
				if ( GuardNgin_Update_Pages::usable( $name, $r ) ) {
					if ( $job['need'] + $r['time'] > GuardNgin_Update_Pages::TOGETHER ) {
						break; // The website must not be closed for longer.
					}
					$job['need']           += $r['time'];
					$job['before'][ $name ] = $r;
				} elseif ( 'home' === $name ) {
					return 'the server cannot open the home page now (' . GuardNgin_Tools::answer( array( 'code' => $r['code'], 'slow' => 0 ) ) . '), so nobody could see whether the update breaks it';
				}
				if ( ! GuardNgin_Job::more() && $job['n'] < count( $job['urls'] ) ) {
					return $job;
				}
			}
		} finally {
			GuardNgin_Update_Pages::logout();
		}
		$job['n'] = 0;
		return $job;
	}

	/**
	 * 1.5.19: is everything still as it was when the update was prepared? If not, nobody is to blame, so it never counts as a try.
	 *
	 * WordPress empties its list of new versions after each installation, and for some seconds while it asks for a new one. So a version that
	 * is not in the list says nothing: the list is read again, and if that does not help, WordPress asks for it one time.
	 *
	 * @param array $job   Job.
	 * @param bool  $files Look at the files too.
	 * @return array Empty = yes. later, why, inner: see later(). rest: yes, but it took time, so a new request goes on.
	 */
	private static function moved( $job, $files = false ) {
		$same = static function ( $now ) use ( $job ) {
			return $now && $now['to'] === $job['to'] && $now['from'] === $job['from'];
		};
		$rest = false;
		$now  = self::offer( $job['kind'], $job['name'] );
		if ( ! $same( $now ) ) {
			self::read_list( $job['kind'] );
			$now = self::offer( $job['kind'], $job['name'] );
			$ask = 'wp_update_' . $job['kind'] . 's';
			if ( ! $same( $now ) && empty( $job['asked'] ) && function_exists( $ask ) ) {
				$ask();
				$now  = self::offer( $job['kind'], $job['name'] );
				$rest = true;
			}
		}
		$inner = '';
		if ( ! $now || '' === $now['to'] ) {
			$inner = 'no offer';
		} elseif ( $now['from'] !== $job['from'] ) {
			$inner = 'installed is ' . $now['from'];
		} elseif ( $now['to'] !== $job['to'] ) {
			if ( GuardNgin_Holes::cmp( $now['to'], $job['to'], 'gt' ) ) {
				return array( 'later' => 'new', 'why' => 'version ' . $now['to'] . ' came out in this moment' );
			}
			$inner = 'offered is ' . $now['to'];
		} elseif ( $files && ! self::zip( $job ) ) {
			$inner = 'the package is gone';
		} elseif ( $files && GuardNgin_Pack::sum( $job['path'] ) !== $job['sum'] ) {
			$inner = 'the files are others';
		}
		if ( '' !== $inner ) {
			return array( 'later' => 'moved', 'why' => 'something changed on the website while the update was prepared', 'inner' => $inner );
		}
		return $rest ? array( 'rest' => true ) : array();
	}

	/**
	 * 1.5.19: read the list of new versions again: another request can have written it since this one began.
	 *
	 * @param string $kind plugin or theme.
	 */
	private static function read_list( $kind ) {
		$name = 'update_' . $kind . 's';
		if ( wp_using_ext_object_cache() ) {
			wp_cache_get( $name, 'site-transient', true );
		} elseif ( is_multisite() ) {
			wp_cache_delete( get_current_network_id() . ':_site_transient_' . $name, 'site-options' );
		} else {
			GuardNgin_Lock::fresh( '_site_transient_' . $name );
		}
	}

	/**
	 * The dangerous part, in one request.
	 *
	 * @param array $job Job.
	 * @return string|array Reason why the new version is not there. Empty = it is. Array: see moved().
	 */
	private static function step_window( $job ) {
		$is = self::moved( $job, true );
		if ( $is ) {
			return $is;
		}
		$why = GuardNgin_Window::busy();
		if ( '' !== $why ) {
			return $why;
		}
		$step = GuardNgin_Update_Steps::has( $job );
		if ( $step && GuardNgin_Update_Steps::works( $job['name'] ) ) {
			return 'the plugin changes its database at this moment';
		}
		self::$now  = $job['kind'] . ':' . $job['name'];
		self::$data = $step ? 'left' : '';
		$rocket     = GuardNgin_Update_Rocket::is( $job ); // lane 157.
		if ( $step && ! empty( $job['hole'] ) && GuardNgin_Update_Steps::WOO === $job['name'] ) {
			// Before the files change: the first page that loads the new version may not begin with it.
			GuardNgin_Update_Holes::woo( $job['to'] );
			self::$data = 'button';
		}
		// Before the website is closed.
		foreach ( array( 'file', 'misc', 'plugin', 'theme', 'class-wp-upgrader' ) as $file ) {
			require_once ABSPATH . 'wp-admin/includes/' . $file . '.php';
		}
		$state = array_intersect_key( $job, array_flip( array( 'kind', 'name', 'title', 'path', 'main', 'from', 'to', 'by', 'user', 'hole', 'active', 'network', 'tables', 'pack', 'sum', 'mode', 'shape' ) ) );
		$why   = GuardNgin_Window::open( $state );
		if ( '' !== $why ) {
			return $why;
		}
		$ok = false;
		$rocket && GuardNgin_Update_Rocket::hold();
		try {
			$why = self::install( $job );
			GuardNgin_Window::step( 'installed' );
			if ( '' === $why && ! empty( $job['inside'] ) ) {
				$r          = GuardNgin_Window::work( $job['need'] );
				self::$data = $rocket ? '' : $r['how'];
				$why        = 'error' === $r['how'] ? ( $rocket ? 'its own work after the update did not end well: ' : 'the change of its database did not work: ' ) . $r['why'] : '';
			}
			$why = '' === $why ? GuardNgin_Window::judge( $job['before'], $job['urls'] ) : $why;
			$ok  = '' === $why && GuardNgin_Window::keep();
		} catch ( Throwable $e ) {
			$why = 'the update itself ended with an error: ' . GuardNgin_Text::short( $e->getMessage() );
		} finally {
			if ( ! $ok ) {
				GuardNgin_Window::back( '' === $why ? 'the tests needed too long' : $why );
			}
			$rocket && GuardNgin_Update_Rocket::free();
			GuardNgin_Update_Pages::logout();
		}
		return $ok ? '' : ( '' === $why ? 'the tests needed too long' : $why );
	}

	/**
	 * Let WordPress install the new version. The old folder goes out of the way in the moment when the new one is unpacked and
	 * looked at, not before.
	 *
	 * @param array $job Job.
	 * @return string Reason why it did not work.
	 */
	private static function install( $job ) {
		$zip     = self::zip( $job );
		$options = static function ( $o ) use ( $job ) {
			if ( isset( $o['hook_extra'][ $job['kind'] ] ) && $job['name'] === $o['hook_extra'][ $job['kind'] ] ) {
				unset( $o['hook_extra']['temp_backup'] ); // We have our own.
			}
			return $o;
		};
		$load    = static function ( $reply, $package = '', $upgrader = null, $extra = array() ) use ( $job, $zip ) {
			return isset( $extra[ $job['kind'] ] ) && $job['name'] === $extra[ $job['kind'] ] ? $zip : $reply;
		};
		$source  = static function ( $source, $remote = '', $upgrader = null, $extra = array() ) use ( $job ) {
			if ( is_wp_error( $source ) || ! isset( $extra[ $job['kind'] ] ) || $job['name'] !== $extra[ $job['kind'] ] ) {
				return $source;
			}
			if ( basename( $source ) !== basename( $job['path'] ) || ! is_file( $source . basename( 'plugin' === $job['kind'] ? $job['name'] : 'style.css' ) ) ) {
				return new WP_Error( 'guardngin_folder', 'the new version has another folder or another main file' );
			}
			return GuardNgin_Window::move() ? $source : new WP_Error( 'guardngin_move', 'the old folder cannot be moved' );
		};
		// lane 157: WordPress installs the newest version that it knows, and checks what that one needs. Here it knows the one for the hole.
		$offer = static function ( $all ) use ( $job ) {
			if ( empty( $job['older'] ) || ! isset( $all->response[ $job['name'] ] ) ) {
				return $all;
			}
			$all                            = clone $all;
			$all->response[ $job['name'] ] = (object) ( array( 'new_version' => $job['to'], 'requires' => $job['needs'], 'requires_php' => $job['php'] ) + (array) $all->response[ $job['name'] ] );
			return $all;
		};
		add_filter( 'site_transient_update_plugins', $offer, PHP_INT_MAX );
		add_filter( 'upgrader_package_options', $options, 5 );
		add_filter( 'upgrader_pre_download', $load, 5, 4 );
		add_filter( 'upgrader_source_selection', $source, PHP_INT_MAX, 4 );
		// Asking wordpress.org and loading translations have time until the website is open again.
		foreach ( array( 'wp_version_check', 'wp_update_plugins', 'wp_update_themes' ) as $f ) {
			remove_action( 'upgrader_process_complete', $f, 10 );
		}
		remove_action( 'upgrader_process_complete', array( 'Language_Pack_Upgrader', 'async_upgrade' ), 20 );
		$skin = new WP_Ajax_Upgrader_Skin();
		$up   = 'plugin' === $job['kind'] ? new Plugin_Upgrader( $skin ) : new Theme_Upgrader( $skin );
		ob_start();
		try {
			$all = $up->bulk_upgrade( array( $job['name'] ), array( 'clear_update_cache' => false ) );
		} finally {
			ob_end_clean();
			remove_filter( 'site_transient_update_plugins', $offer, PHP_INT_MAX );
			remove_filter( 'upgrader_package_options', $options, 5 );
			remove_filter( 'upgrader_pre_download', $load, 5 );
			remove_filter( 'upgrader_source_selection', $source, PHP_INT_MAX );
		}
		$one = isset( $all[ $job['name'] ] ) ? $all[ $job['name'] ] : false;
		if ( ! is_array( $one ) ) {
			$errors = is_wp_error( $one ) ? $one : $skin->get_errors();
			$say    = is_wp_error( $errors ) && $errors->has_errors() ? GuardNgin_Text::short( $errors->get_error_message() ) : 'WordPress could not install it';
			// The reason itself is often in the data, such as "needs PHP 9".
			$more   = is_wp_error( $errors ) ? $errors->get_error_data() : '';
			$say    = is_string( $more ) && strpos( $more, ' ' ) && false === strpos( $say, $more ) ? $more : $say;
			$say    = rtrim( GuardNgin_Text::short( wp_strip_all_tags( $say ) ), '. ' );
			return 'the installation did not work: ' . ( '' === $say ? 'the new files could not be written, the disk can be full' : $say );
		}
		$now = self::offer( $job['kind'], $job['name'] );
		return $now && $now['from'] === $job['to'] ? '' : 'the new files say another version (' . ( $now ? $now['from'] : 'none' ) . ')';
	}

	/**
	 * Called when the window is closed, also in the request after a kill.
	 *
	 * @param string $id   Update.
	 * @param array  $line Line of the log.
	 */
	public static function ended( $id, $line ) {
		$key = $line['kind'] . ':' . $line['name'];
		if ( GuardNgin_Update_Steps::WOO === $line['name'] && ( 'updated' !== $line['result'] || 'step' === $line['kind'] ) && ( 'step' !== $line['kind'] || 'updated' === $line['result'] ) ) {
			GuardNgin_Update_Holes::woo( '' ); // lane 157: the new version is not here, or its step is done.
		}
		if ( GuardNgin_Update_Rocket::is( $line ) && 'updated' === $line['result'] ) {
			GuardNgin_Update_Rocket::begin( $line['end'] ); // Also after an Undo: the saved pages are from the other version.
		}
		if ( 'updated' === $line['result'] ) {
			$all = self::bads();
			if ( isset( $all[ $key ] ) ) {
				unset( $all[ $key ] );
				update_option( self::BAD, $all, false );
			}
		} else {
			// Killed: it can be the server. Slow (join 1.7.0): it was the website, or nobody knows. Everything else after the change is the
			// new version.
			self::bad( $line, $line['why'], 'back' === $line['result'] && ! $line['killed'] && empty( $line['slow'] ) );
		}
		self::event( $line );
		$job = self::job();
		if ( $job && $job['name'] === $line['name'] ) {
			self::drop( $job, 'updated' !== $line['result'] );
		}
	}

	/**
	 * One event for History, and the version for the record: the next round must not report it a second time.
	 *
	 * @param array $line Line.
	 */
	private static function event( $line ) {
		if ( 'wordpress' === $line['by'] ) {
			return; // GuardNgin_Record has seen that one.
		}
		if ( 'step' === $line['kind'] ) {
			$ok = 'updated' === $line['result'];
			GuardNgin_Events::add( 'update', 'step:' . $line['name'], 'info', $ok ? 'Database step done: ' . $line['title'] : 'Database step taken back: ' . $line['title'], array( 'ok' => $ok, 'why' => mb_substr( $line['why'], 0, 300 ), 'name' => $line['title'], 'from' => $line['from'], 'to' => $line['to'], 'time' => $line['start'], 'how' => 'guardngin' ) );
			return;
		}
		$key  = $line['kind'] . ':' . $line['name'];
		$now  = 'updated' === $line['result'] ? $line['to'] : $line['from'];
		$say  = array(
			'updated' => 'Updated: ' . $line['title'] . ' ' . $line['from'] . ' > ' . $line['to'],
			'back'    => 'Update taken back: ' . $line['title'] . ' ' . $line['to'] . ' > ' . $line['from'],
			'failed'  => 'Not updated: ' . $line['title'] . ' stays at ' . $line['from'],
		);
		if ( ! empty( $line['undo'] ) ) {
			$say['updated'] = 'Version before put back: ' . $line['title'] . ' ' . $line['from'] . ' > ' . $line['to'];
			$say['back']    = 'Version before not put back: ' . $line['title'] . ' stays at ' . $line['from'];
		}
		if ( 'updated' === $line['result'] ) { // join 1.7.0: the hooks of WordPress do not say it, because it is our own work.
			GuardNgin_Activity::did( empty( $line['undo'] ) ? 'updated' : 'put-back', $key, $line['title'], $line['from'] . ' to ' . $line['to'], empty( $line['user'] ) ? 0 : (int) $line['user'], 'command' === $line['by'] ? 'cli' : 'self' );
		}
		$seen = get_option( GuardNgin_Record::SEEN, array() );
		if ( is_array( $seen ) && $seen ) {
			$seen[ $key ] = $now;
			update_option( GuardNgin_Record::SEEN, $seen, false );
		}
		GuardNgin_Events::add( 'update', $key, 'info', $say[ $line['result'] ] . ', by GuardNgin' . ( 'updated' === $line['result'] && ! empty( $line['data'] ) && 'later' === $line['data'] ? '. The change of its database comes later' : '' ) . ( 'updated' === $line['result'] && ! empty( $line['data'] ) && 'button' === $line['data'] ? '. The change of its database waits for a click' : '' ), array( 'now' => $now, 'ok' => 'updated' === $line['result'], 'why' => mb_substr( $line['why'], 0, 300 ), 'name' => $line['title'], 'from' => $line['from'], 'to' => $line['to'], 'time' => $line['start'], 'who' => '', 'how' => 'guardngin' ) );
	}

	/**
	 * What to say at the end.
	 *
	 * @param array  $job Job.
	 * @param string $why Reason, empty = it worked.
	 * @return array
	 */
	private static function result( $job, $why ) {
		self::$now  = '';
		self::$data = '';
		$log        = GuardNgin_Window::log();
		$line       = $log ? end( $log ) : array();
		if ( ! $line || $line['name'] !== $job['name'] || $line['start'] < $job['begun'] ) {
			return self::fail( $job, (string) $why ); // The window never opened.
		}
		self::old();
		return self::told( $line );
	}

	/**
	 * Why a new version did not stay, for the message after the click. The text of the error stands in the point and in History. // join 1.7.0
	 *
	 * @param string $why Reason from the log.
	 * @return string End of a sentence.
	 */
	private static function short( $why ) {
		if ( 1 === preg_match( '~^(.+?) (?:ends with|shows) a PHP error~', $why, $m ) ) {
			return 'gave an error on ' . $m[1];
		}
		return 0 === strpos( $why, 'it ended with a PHP error' ) ? 'gave an error' : 'did not work here: ' . preg_replace( '~: (?:Uncaught|Allowed memory|Maximum execution|Cannot|syntax error)\b.*$~s', '', $why );
	}

	/**
	 * What became of an update, in words.
	 *
	 * @param array $line Line of the log.
	 * @return array ok, message.
	 */
	public static function told( $line ) {
		$title = $line['title'];
		if ( 'back' === $line['result'] && 'unready' === ( isset( $line['slow'] ) ? $line['slow'] : '' ) ) { // lane 157.
			return array( 'ok' => false, 'message' => $title . ' has version ' . $line['from'] . ' again: ' . $line['why'] . '. The website is as before.' );
		}
		$bad = self::is_bad( $line['kind'], $line['name'], $line['to'] );
		if ( 'back' === $line['result'] && ! empty( $line['slow'] ) && ! ( $bad && $bad['tries'] >= 99 ) ) { // join 1.7.0. 99: 1.5.18, see SILENT.
			return array( 'ok' => false, 'message' => $title . ' has version ' . $line['from'] . ' again. Version ' . $line['to'] . ' could not be tested to the end: ' . $line['why'] . '. It can be tried again after 7 days.' );
		}
		if ( 'updated' !== $line['result'] ) {
			return array( 'ok' => false, 'message' => 'back' === $line['result'] ? $title . ' is back on ' . $line['from'] . '. The new version ' . $line['to'] . ' ' . self::short( $line['why'] ) . '.' : $title . ' was not updated: ' . $line['why'] . '. Nothing has changed.' );
		}
		$say = array(
			'done'  => ' The change of its database is done too, so there is no way back to version ' . $line['from'] . ' any more, except with a backup.',
			'later' => ' The change of its database could not be finished within a minute, so ' . $title . ' does it by itself in the next minutes. After that there is no way back to version ' . $line['from'] . ', except with a backup. GuardNgin says when it stays unfinished.',
			'button' => ' When it has to change its database, GuardNgin shows a button for that: it has no way back, except with a backup.', // lane 157.
			'left'  => ' When it has to change its database, it does that by itself in the next minutes. After that there is no way back to version ' . $line['from'] . ', except with a backup. GuardNgin says when it stays unfinished.',
		);
		return array( 'ok' => true, 'message' => $title . ' has version ' . $line['to'] . ' now. ' . ( $line['active'] ? GuardNgin_Update_Parts::TOLD : 'It is switched off, so nobody can see whether it works. The website is as before.' ) . ( isset( $say[ $line['data'] ] ) ? $say[ $line['data'] ] : '' ) );
	}

	/**
	 * Delete versions that nobody needs any more: two weeks old, or a newer one of the same plugin is there.
	 */
	public static function old() {
		$log  = GuardNgin_Window::log();
		$keep = array();
		foreach ( array_reverse( $log, true ) as $x ) {
			$key = $x['kind'] . ':' . $x['name'];
			if ( '' !== $x['pack'] && 'updated' === $x['result'] && ! isset( $keep[ $key ] ) && $x['end'] > time() - self::DAYS * DAY_IN_SECONDS ) {
				$keep[ $key ] = $x['pack'];
			}
		}
		$job = self::job();
		if ( $job ) {
			$keep[] = basename( self::pack( $job ) );
			$keep[] = $job['id'] . '-new';
		}
		// join 1.7.0: "I think this website was hacked" promises that nothing is deleted. An old version can be the evidence.
		$hold = class_exists( 'GuardNgin_Suspect', false ) && GuardNgin_Suspect::since() > time() - GuardNgin_Suspect::VERSIONS * DAY_IN_SECONDS;
		$dir  = WP_CONTENT_DIR . '/guardngin/versions';
		foreach ( is_dir( $dir ) && GuardNgin_Sight::can( 'scandir' ) ? array_diff( (array) scandir( $dir ), array( '.', '..' ) ) : array() as $file ) {
			$file = $dir . '/' . $file;
			if ( is_dir( (string) $file ) && preg_match( '~/open-[a-z0-9]{10,32}$~D', (string) $file ) && filemtime( (string) $file ) < time() - HOUR_IN_SECONDS ) {
				GuardNgin_Pack::clear( $file ); // Unpacked for an Undo, and PHP was killed.
				continue;
			}
			$name = preg_replace( '~(-\d+\.tar\.gz|\.zip)$~', '', basename( (string) $file ) );
			if ( preg_match( '~^[a-z0-9]{12,32}-(.+\.tar\.gz|new\.zip)$~D', basename( (string) $file ) ) && ! in_array( $name, $keep, true ) && ! ( $hold && '.zip' !== substr( (string) $file, -4 ) ) ) {
				wp_delete_file( $file );
			}
		}
	}
}
