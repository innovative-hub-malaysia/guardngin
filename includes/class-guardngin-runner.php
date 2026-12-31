<?php
/**
 * Runs the checks one module at a time, and keeps the results and the last rounds.
 *
 * With GUARDNGIN_READONLY the checks run, but nothing is saved, fixed, submitted or sent.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Runner
 */
class GuardNgin_Runner {

	/**
	 * The same as GuardNgin_Settings::FIRM. In the request of an update this file can be the new one while the settings are
	 * still the old ones in memory, so it does not ask there.
	 */
	const FIRM = array( 'security-admins', 'hacked-changed' );

	const RESULTS = 'guardngin_results';
	const ROUND   = 'guardngin_round';
	const HISTORY = 'guardngin_history';
	const ROUNDS  = 30;

	/**
	 * Seconds of work in all pieces of a daily round together. One piece is never longer than GuardNgin_Job::HARD. What is
	 * left then waits for the weekly round.
	 */
	const DAILY = 300;

	/**
	 * How often the timer looks at each part: "module" (all its steps) or "module.step".
	 *
	 * Daily: what a hacker changes and what stops the website, short and mostly without other servers. A part that is
	 * not in this list is weekly. A new step needs a row here: tests/test-auto.php names the ones that are missing.
	 */
	const RHYTHM = array(
		'backup'               => 'daily',
		'php'                  => 'weekly',
		'cache'                => 'weekly',
		// WordPress itself asks twice a day what is new. The daily round only reads that.
		'updates.ask_core'     => 'weekly',
		'updates.ask_plugins'  => 'weekly',
		'updates.ask_themes'   => 'weekly',
		'updates.compare'      => 'daily',
		// Closed plugins, known holes, and updates outside WordPress: updates-closed-*, updates-hole-*, updates-holes*.
		'updates.ask_org'      => 'daily',
		'updates.ask_list'     => 'daily',
		'updates.holes'        => 'daily',
		'updates.record'       => 'daily',
		// Administrators, also hidden ones.
		'security.users'       => 'daily',
		// Registration, role of new users, rights of wp-config.php.
		'security.settings'    => 'daily',
		// mu-plugins and drop-ins.
		'security.loaders'     => 'daily',
		'security.aios'        => 'weekly',
		'security.firewall'    => 'weekly',
		'security.config_copy' => 'weekly',
		'security.website'     => 'weekly',
		'security.home_page'   => 'daily',
		'security.hidden'      => 'weekly',
		// Version of PHP and HSTS. A problem with the certificate must be seen before HSTS gets longer.
		'security.response'    => 'daily',
		// An update of WordPress can remove the file that closes wp-includes. The website itself is asked once a week.
		'security.includes'    => 'daily',
		'security.logins'      => 'daily',
		// The fixes for it run at night, one step each night.
		'security.https'       => 'daily',
		'security.old_addresses' => 'weekly',
		// Changes past WordPress: administrators, plugins, loader files, settings, PHP files in uploads.
		'hacked.picture'       => 'daily',
		'hacked.uploads'       => 'daily',
		'hacked.changed'       => 'daily',
		'hacked.database'      => 'weekly',
		'hacked.timers'        => 'weekly',
		'hacked.google'        => 'weekly',
		'hacked.sitemap'       => 'weekly',
		'files.core'           => 'weekly',
		'files.plugins'        => 'weekly',
		'files.plugin_folders' => 'daily',
		// PHP files in uploads. The longest one, so it is the last one of the day.
		'files.uploads'        => 'daily',
		'files.uploads_rule'   => 'weekly',
		// "Clear cache" can take the rule away. Most days this only reads the file.
		'files.cache_rule'     => 'daily',
		'files.open_files'     => 'weekly',
		'files.owners'         => 'weekly',
		'files.rights'         => 'weekly',
		'speed.rocket'         => 'weekly',
		// Pages that WP Rocket has lost. Only reads the database.
		'speed.unused_css'     => 'daily',
		'speed.divi'           => 'weekly',
		'speed.animation'      => 'weekly',
		'speed.home'           => 'weekly',
		'speed.autoload'       => 'weekly',
		'pictures.plugins'     => 'weekly',
		'pictures.uploads'     => 'weekly',
		// How far the copies of old pictures are. Only reads the database.
		'pictures.progress'    => 'daily',
		'pictures.problems'    => 'weekly',
		'settings'             => 'weekly',
		'housekeeping'         => 'weekly',
		'email'                => 'weekly',
		'forms'                => 'weekly',
		'content'              => 'weekly',
		'errors.logs'          => 'daily',
		'errors.timer'         => 'daily',
		'errors.lost_jobs'     => 'weekly',
		'maillog'              => 'daily',
	);

	/**
	 * The modules, in the order of a maintenance round. Name => title.
	 *
	 * @return array
	 */
	public static function modules() {
		return array(
			'backup'       => 'Backup',
			'php'          => 'PHP',
			'cache'        => 'Cache',
			'updates'      => 'Updates and plugins',
			'security'     => 'Security',
			'hacked'       => 'Signs of a hack',
			'files'        => 'Files',
			'speed'        => 'Speed',
			'pictures'     => 'Pictures',
			'settings'     => 'WordPress settings',
			'housekeeping' => 'Housekeeping',
			'email'        => 'Email records',
			'forms'        => 'Forms and WhatsApp',
			'content'      => 'Content',
			'errors'       => 'Errors',
			'maillog'      => 'Email log',
		);
	}

	/**
	 * The steps of a module, in order.
	 *
	 * @param string $id Module.
	 * @return array
	 */
	public static function steps( $id ) {
		$class = self::load( $id );
		return method_exists( $class, 'steps' ) ? call_user_func( array( $class, 'steps' ) ) : array( 'run' );
	}

	/**
	 * How often does the timer look at this step?
	 *
	 * @param string $id   Module.
	 * @param string $step Step.
	 * @return string daily or weekly.
	 */
	public static function rhythm( $id, $step ) {
		foreach ( array( $id . '.' . $step, $id ) as $key ) {
			if ( isset( self::RHYTHM[ $key ] ) ) {
				return self::RHYTHM[ $key ];
			}
		}
		return 'weekly';
	}

	/**
	 * What a round has to do: modules, or for a daily round "module:step,step".
	 *
	 * @param string $kind daily or weekly.
	 * @return array
	 */
	public static function parts( $kind ) {
		$ids = array_keys( self::modules() );
		if ( 'daily' !== $kind ) {
			return $ids;
		}
		$out  = array();
		$last = array();
		foreach ( $ids as $id ) {
			$steps = array();
			foreach ( self::steps( $id ) as $step ) {
				if ( 'daily' === self::rhythm( $id, $step ) ) {
					$steps[] = $step;
				}
			}
			if ( 'files' === $id ) {
				// They can take long, so they come at the end, each one alone.
				foreach ( $steps as $step ) {
					$last[] = $id . ':' . $step;
				}
			} elseif ( 'hacked' === $id ) {
				// It goes through uploads too. Together, because its last step says what the others found.
				array_unshift( $last, $id . ':' . implode( ',', $steps ) );
			} elseif ( $steps ) {
				$out[] = $id . ':' . implode( ',', $steps );
			}
		}
		return array_merge( $out, $last );
	}

	/**
	 * Module and steps of a part.
	 *
	 * @param string $part "module" or "module:step,step".
	 * @return array Module, steps (null = all).
	 */
	public static function split( $part ) {
		$two = explode( ':', $part, 2 );
		return array( $two[0], isset( $two[1] ) ? explode( ',', $two[1] ) : null );
	}

	/**
	 * May this run write anything?
	 *
	 * @return bool
	 */
	public static function readonly() {
		return defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY;
	}

	/**
	 * Load the class of one module.
	 *
	 * @param string $id Module.
	 * @return string Class name.
	 */
	public static function load( $id ) {
		$class = 'GuardNgin_Check_' . ucfirst( $id );
		if ( ! class_exists( $class, false ) ) {
			require_once GUARDNGIN_DIR . 'includes/checks/' . $id . '.php';
		}
		return $class;
	}

	/**
	 * Run one module from start to end, in as many pieces as it needs. For the command line.
	 *
	 * @param string $id Module, or a part of it.
	 * @return array time, seconds, items.
	 */
	public static function run( $id ) {
		$first = true;
		do {
			$lock = self::readonly() ? 'none' : self::wait();
			if ( ! $lock ) {
				return array( 'time' => time(), 'seconds' => 0, 'items' => array( self::broken( self::split( $id )[0], 'Another check is running. Try again in two minutes.' ) ) );
			}
			if ( $first ) {
				GuardNgin_Job::clear( $id );
			}
			$first = false;
			GuardNgin_Job::clock();
			$done = self::slice( $id );
			GuardNgin_Job::clock( null );
			$result = $done ? self::judged( self::$last ) : array();
			if ( ! self::readonly() ) {
				GuardNgin_Lock::give( $lock );
			}
		} while ( ! $done );
		return $result;
	}

	/**
	 * Wait for the lock, up to two minutes. Not for requests of a browser or the timer.
	 *
	 * @return string
	 */
	public static function wait() {
		for ( $i = 0; $i < 120; $i++ ) {
			$lock = GuardNgin_Lock::take();
			if ( $lock ) {
				return $lock;
			}
			sleep( 1 );
		}
		return '';
	}

	/**
	 * Result of the last finished module.
	 *
	 * @var array
	 */
	private static $last = array();

	/**
	 * Work on one module until it is done or the time of this request is up. The caller has the lock.
	 *
	 * @param string $part Module, or some of its steps: "module:step,step".
	 * @return bool True when it is done and its result is kept.
	 */
	public static function slice( $part ) {
		$start             = microtime( true );
		$job               = GuardNgin_Job::load( $part );
		list( $id, $only ) = self::split( $part );
		$class             = self::load( $id );
		$steps             = self::steps( $id );
		$used              = $job->seconds;
		add_filter( 'http_request_args', array( 'GuardNgin_Job', 'http' ), PHP_INT_MAX, 2 );
		while ( isset( $steps[ $job->step ] ) ) {
			if ( $only && ! in_array( $steps[ $job->step ], $only, true ) ) {
				++$job->step;
				continue;
			}
			$name = $id . '-not-finished' . ( count( $steps ) > 1 ? '-' . $job->step : '' );
			$out  = null;
			if ( $job->tries >= GuardNgin_Job::TRIES || $job->slices >= GuardNgin_Job::SLICES ) {
				// PHP died here again and again, or it never ends: report it and go on with the next step.
				$long = $job->slices >= GuardNgin_Job::SLICES;
				$out  = array( GuardNgin_Tools::item( $name, 'ask', 'A part of this check did not finish', $long ? 'It takes too long on this site.' : 'PHP stopped during this check, usually because of the memory limit. Ask the hosting company to raise memory_limit to 256M, and to send you the last lines of the PHP error log.' ) + ( $long ? array() : array( 'where' => 'hosting' ) ) );
			} else {
				++$job->tries;
				$job->save( $part );
				try {
					$do  = array( $class, $steps[ $job->step ] );
					// Only the forms do something by themselves: the test that is due.
					$out = 'forms' === $id ? GuardNgin_Events::own(
						static function () use ( $do, $job ) {
							return call_user_func( $do, $job );
						},
						'form test'
					) : call_user_func( $do, $job );
				} catch ( Throwable $e ) {
					$out = array( GuardNgin_Tools::item( $name, 'ask', 'A part of this check did not finish', $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')' ) );
				}
			}
			$job->tries   = 0;
			$job->seconds = $used + microtime( true ) - $start;
			if ( null === $out ) {
				++$job->slices;
				break;
			}
			foreach ( array_filter( (array) $out ) as $item ) {
				$job->items[] = array_merge( $item, array( 'step' => $steps[ $job->step ], 'time' => time() ) );
			}
			$job->data   = array();
			$job->slices = 0;
			++$job->step;
			if ( ! GuardNgin_Job::more() ) {
				break;
			}
		}
		remove_filter( 'http_request_args', array( 'GuardNgin_Job', 'http' ), PHP_INT_MAX );
		if ( isset( $steps[ $job->step ] ) ) {
			$job->save( $part );
			return false;
		}
		self::$last = array( 'time' => time(), 'seconds' => round( $job->seconds, 1 ), 'items' => $job->items );
		if ( $only ) {
			self::$last = self::merge( $id, $only, $steps, self::$last );
		}
		self::keep( $id, self::$last );
		GuardNgin_Job::clear( $part );
		return true;
	}

	/**
	 * New results of some steps in the kept result of their module. The other points stay as they were, with the time
	 * when they were checked.
	 *
	 * @param string $id    Module.
	 * @param array  $only  Steps that were done now.
	 * @param array  $steps All steps, in order.
	 * @param array  $new   Result of these steps.
	 * @return array
	 */
	private static function merge( $id, $only, $steps, $new ) {
		$all = self::readonly() ? array() : GuardNgin_Lock::fresh( self::RESULTS, array() );
		$old = isset( $all[ $id ]['items'] ) ? $all[ $id ] : null;
		if ( ! $old ) {
			return $new;
		}
		$ids  = array_column( $new['items'], 'id' );
		$list = array();
		foreach ( $old['items'] as $i ) {
			// A result of 1.1 or older does not say which step it is from.
			if ( isset( $i['step'] ) ? ! in_array( $i['step'], $only, true ) : ! in_array( $i['id'], $ids, true ) ) {
				$list[] = $i;
			}
		}
		$by = array_fill_keys( array_merge( $steps, array( '' ) ), array() );
		foreach ( array_merge( $list, $new['items'] ) as $i ) {
			$by[ isset( $i['step'], $by[ $i['step'] ] ) ? $i['step'] : '' ][] = $i;
		}
		return array( 'time' => $old['time'], 'part' => $new['time'], 'seconds' => $old['seconds'], 'items' => array_merge( ...array_values( $by ) ) );
	}

	/**
	 * Save the result of a module.
	 *
	 * @param string $id     Module.
	 * @param array  $result Result.
	 */
	private static function keep( $id, $result ) {
		if ( self::readonly() ) {
			return;
		}
		$all        = GuardNgin_Lock::fresh( self::RESULTS, array() );
		$all        = is_array( $all ) ? $all : array();
		$all[ $id ] = $result;
		update_option( self::RESULTS, $all, false );
	}

	/**
	 * Put one new item in the kept result of a module.
	 *
	 * @param string $id   Module.
	 * @param array  $item Item.
	 * @param bool   $add  Add it when it is not there yet.
	 */
	public static function replace( $id, $item, $add = false ) {
		$all = GuardNgin_Lock::fresh( self::RESULTS, array() );
		if ( ! isset( $all[ $id ]['items'] ) || self::readonly() ) {
			return;
		}
		foreach ( $all[ $id ]['items'] as $n => $i ) {
			if ( $i['id'] === $item['id'] ) {
				$all[ $id ]['items'][ $n ] = $item + array_intersect_key( $i, array( 'step' => 1 ) ) + array( 'time' => time() );
				$add                       = false;
			}
		}
		if ( $add ) {
			$all[ $id ]['items'][] = $item + array( 'time' => time() );
		}
		update_option( self::RESULTS, $all, false );
	}

	/**
	 * A module that could not finish must be seen, never skipped in silence.
	 *
	 * @param string $id  Module.
	 * @param string $why Reason.
	 * @return array
	 */
	private static function broken( $id, $why ) {
		return GuardNgin_Tools::item( $id . '-not-finished', 'ask', 'This check did not finish', $why );
	}

	/**
	 * Last results of all modules.
	 *
	 * @return array
	 */
	public static function results() {
		$all = get_option( self::RESULTS, array() );
		return is_array( $all ) ? array_map( array( __CLASS__, 'judged' ), array_intersect_key( $all, self::modules() ) ) : array();
	}

	/**
	 * What is only known when a result is read: a fix that stopped here, and where a point is solved.
	 *
	 * @param array $result Result of a module.
	 * @return array
	 */
	private static function judged( $result ) {
		if ( isset( $result['items'] ) ) {
			$time            = isset( $result['time'] ) ? (int) $result['time'] : 0;
			$result['items'] = array_map(
				static function ( $i ) use ( $time ) {
					return GuardNgin_Fixes::judge( $i, isset( $i['time'] ) ? (int) $i['time'] : $time );
				},
				$result['items']
			);
		}
		return GuardNgin_Tools::place( $result );
	}

	/**
	 * Points that a person ignores. Not the ones about administrators and about changes made outside WordPress: these have
	 * a button of their own, and the list of ignored points is in the database.
	 *
	 * @return array Ids.
	 */
	public static function ignored() {
		return array_values( array_diff( (array) GuardNgin_Settings::get( 'ignored' ), self::FIRM ) );
	}

	/**
	 * Items of a list that still need something, without the ignored ones.
	 *
	 * @param array $results Module => result.
	 * @return array Item id => item, with the module added.
	 */
	public static function problems( $results ) {
		$ignored = self::ignored();
		$out     = array();
		foreach ( $results as $module => $r ) {
			foreach ( (array) ( isset( $r['items'] ) ? $r['items'] : array() ) as $i ) {
				if ( in_array( $i['status'], array( 'fix', 'ask' ), true ) && ! in_array( $i['id'], $ignored, true ) ) {
					$out[ $i['id'] ] = array_merge( $i, array( 'module' => $module ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Recommendations for the client: they would change how a page looks or what it says, so they are never a problem and never a fix.
	 *
	 * @param array $results Module => result.
	 * @return array Item id => item.
	 */
	public static function tips( $results ) {
		$ignored = self::ignored();
		$out     = array();
		foreach ( $results as $id => $r ) {
			foreach ( (array) ( isset( $r['items'] ) ? $r['items'] : array() ) as $i ) {
				if ( 'tip' === $i['status'] && ! in_array( $i['id'], $ignored, true ) ) {
					$out[ $i['id'] ] = $i + array( 'module' => $id );
				}
			}
		}
		return $out;
	}

	/**
	 * True during the round of the timer. Only then a form test may run by itself.
	 *
	 * @var bool
	 */
	public static $timed = false;

	/**
	 * Start a round. A round that is already busy (younger than 3 days) goes on, except that a complete one does not
	 * wait for a short one.
	 *
	 * @param string $kind daily or weekly.
	 */
	public static function begin( $kind = 'weekly' ) {
		$round = GuardNgin_Lock::fresh( self::ROUND );
		if ( is_array( $round ) && $round['started'] > time() - 3 * DAY_IN_SECONDS && '' !== self::of( $round ) && ( 'weekly' !== $kind || self::of( $round ) === $kind ) ) {
			return;
		}
		foreach ( is_array( $round ) ? $round['todo'] : array() as $part ) {
			GuardNgin_Job::clear( $part );
		}
		self::readonly() || GuardNgin_Login_Keys::look_again();
		update_option(
			self::ROUND,
			array(
				'started' => time(),
				'kind'    => $kind,
				'used'    => 0,
				'todo'    => self::parts( $kind ),
				'stage'   => 'check',
				'again'   => array(),
				'left'    => array(),
			),
			false
		);
	}

	/**
	 * Kind of a round.
	 *
	 * @param array $round Round.
	 * @return string Empty = only the points of a change that a person started.
	 */
	private static function of( $round ) {
		return isset( $round['kind'] ) ? $round['kind'] : 'weekly';
	}

	/**
	 * Go on with the round until the time of this request is up. The caller has the lock.
	 *
	 * First all modules, then the automatic fixes one by one, then the fixed modules again, then the end.
	 *
	 * @return bool True when there is nothing left to do.
	 */
	public static function work() {
		$round = GuardNgin_Lock::fresh( self::ROUND );
		$going = GuardNgin_Steps::going();
		if ( $going && GuardNgin_Fixes::is_mine( $going ) ) {
			// A change that needs several requests: it cannot wait for the checks. A person can have started it.
			$parts = (array) GuardNgin_Fixes::next();
			if ( GuardNgin_Steps::going() ) {
				return false;
			}
			if ( ! is_array( $round ) && ! $parts ) {
				return true;
			}
			$round           = is_array( $round ) ? $round : array( 'started' => time(), 'kind' => '', 'todo' => array(), 'stage' => 'again', 'again' => array() );
			$list            = 'check' === $round['stage'] ? 'again' : 'todo';
			$round[ $list ]  = array_values( array_unique( array_merge( $round[ $list ], $parts ) ) );
			update_option( self::ROUND, $round, false );
			return false;
		}
		if ( ! is_array( $round ) ) {
			return true;
		}
		$round      += array( 'used' => 0, 'left' => array() );
		self::$timed = true;
		do {
			if ( $round['todo'] && 'check' === $round['stage'] && 'daily' === self::of( $round ) && $round['used'] >= self::DAILY ) {
				// A large or slow website: the rest keeps its last result until the weekly round.
				array_map( array( 'GuardNgin_Job', 'clear' ), $round['todo'] );
				$round['left'] = $round['todo'];
				$round['todo'] = array();
			}
			if ( $round['todo'] ) {
				$start          = microtime( true );
				$done           = self::slice( $round['todo'][0] );
				$round['used'] += microtime( true ) - $start;
				if ( ! $done ) {
					update_option( self::ROUND, $round, false );
					break;
				}
				array_shift( $round['todo'] );
			} elseif ( 'check' === $round['stage'] ) {
				if ( ! GuardNgin_Job::more( 4 ) ) {
					// A fix can wait up to half a minute for the server. It gets a request of its own.
					break;
				}
				$parts = GuardNgin_Fixes::next();
				if ( null === $parts ) {
					$round['todo']  = array_values( array_unique( $round['again'] ) );
					$round['stage'] = 'again';
				} else {
					$round['again'] = array_merge( $round['again'], $parts );
				}
			} else {
				// First forget the round, so that it can never end twice.
				delete_option( self::ROUND );
				self::$timed = false;
				self::finish( self::of( $round ), $round['left'] );
				return true;
			}
			update_option( self::ROUND, $round, false );
		} while ( GuardNgin_Job::more() );
		self::$timed = false;
		return false;
	}

	/**
	 * Does this point need somebody at once?
	 *
	 * @param array $i Item. calm = its id is an urgent one, but not what it says now.
	 * @return bool
	 */
	private static function urgent( $i ) {
		return in_array( $i['id'], GuardNgin_Events::URGENT, true ) && empty( $i['calm'] );
	}

	/**
	 * Is an urgent point worse than before, or another one? The same words with a smaller number are good news.
	 *
	 * @param string $before Title.
	 * @param string $now    Title.
	 * @return bool
	 */
	private static function worse( $before, $now ) {
		$number = static function ( $title ) {
			return preg_match( '~\d+$~', $title, $m ) ? (int) $m[0] : 0;
		};
		$words  = static function ( $title ) {
			return preg_replace( '~\d+$~', '', $title );
		};
		return $before !== $now && ( $words( $before ) !== $words( $now ) || $number( $now ) > $number( $before ) );
	}

	/**
	 * End of a round: history, and an event for every point that is new or solved. No email.
	 *
	 * @param string $kind daily or weekly, empty when a person did it.
	 * @param array  $left Parts that had no time.
	 * @return array Problems left.
	 */
	public static function finish( $kind = '', $left = array() ) {
		if ( self::readonly() ) {
			return array();
		}
		$problems = self::problems( self::results() );
		$counts   = array( 'ok' => 0, 'info' => 0, 'tip' => 0, 'fix' => 0, 'ask' => 0 );
		foreach ( self::results() as $r ) {
			foreach ( $r['items'] as $i ) {
				if ( isset( $counts[ $i['status'] ] ) ) {
					++$counts[ $i['status'] ];
				}
			}
		}
		$fixes   = GuardNgin_Fixes::since();
		$history = self::history();
		$before  = $history ? (array) end( $history )['problems'] : array();
		$log     = GuardNgin_Fixes::log();
		$new     = array_diff_key( $problems, $before );
		// A point that a person ignores now is not solved.
		$solved    = array_diff_key( $before, $problems, array_flip( self::ignored() ) );
		if ( isset( $problems['maillog-login'] ) ) {
			// Not solved: from some emails to all of them.
			unset( $solved['maillog'] );
		}
		$history[] = array(
			'time'     => time(),
			'kind'     => $kind,
			'left'     => $left,
			'counts'   => $counts,
			'fixed'    => count( wp_list_filter( $fixes, array( 'ok' => true ) ) ),
			'log'      => $log ? end( $log )['key'] : '',
			'problems' => wp_list_pluck( $problems, 'title' ),
			'new'      => array_keys( $new ),
			'solved'   => array_values( $solved ),
		);
		update_option( self::HISTORY, array_slice( $history, -self::ROUNDS ), false );
		foreach ( $problems as $id => $i ) {
			if ( isset( $new[ $id ] ) ? ! self::told( $i ) : self::urgent( $i ) && self::worse( $before[ $id ], $i['title'] ) ) {
				self::event( $i );
			}
		}
		foreach ( $solved as $id => $title ) {
			GuardNgin_Events::add( 'solved', $id, 'info', $title );
		}
		GuardNgin_Copies::expire();
		if ( $kind ) {
			GuardNgin_Schedule::ended( $kind );
		}
		return $problems;
	}

	/**
	 * Is the newest event about this point "problem"? Then it is known already, also when that was between two rounds.
	 *
	 * @param array $i Item.
	 * @return bool
	 */
	private static function told( $i ) {
		foreach ( GuardNgin_Events::all( 0, 0 ) as $e ) {
			if ( 'watch-confirm' === $e['id'] && 'security-admins' === $i['id'] && ! empty( $i['calm'] ) ) {
				// GuardNgin_Watch has said the same: confirm them. One thing to do is one line.
				return true;
			}
			if ( $e['id'] === $i['id'] && in_array( $e['type'], array( 'problem', 'solved' ), true ) ) {
				return 'problem' === $e['type'];
			}
		}
		return false;
	}

	/**
	 * Write down that a point is a problem now.
	 *
	 * @param array $i Item, with its module.
	 */
	private static function event( $i ) {
		GuardNgin_Events::add( 'problem', $i['id'], self::urgent( $i ) ? 'urgent' : 'todo', $i['title'], array_intersect_key( $i, array( 'module' => 1, 'where' => 1 ) ) );
	}

	/**
	 * A point that was found between two rounds: keep it, with an event at once when it is new, or when it is solved.
	 *
	 * @param string $id   Module.
	 * @param array  $item Item.
	 */
	public static function found( $id, $item ) {
		self::replace( $id, $item, true );
		$bad  = isset( self::problems( array( $id => array( 'items' => array( $item ) ) ) )[ $item['id'] ] );
		$told = self::told( $item );
		if ( $bad && ! $told ) {
			self::event( $item + array( 'module' => $id ) );
		} elseif ( 'ok' === $item['status'] && $told ) {
			GuardNgin_Events::add( 'solved', $item['id'], 'info', $item['title'] );
		}
	}

	/**
	 * Rounds, oldest first.
	 *
	 * @return array
	 */
	public static function history() {
		$h = get_option( self::HISTORY, array() );
		return is_array( $h ) ? $h : array();
	}
}
