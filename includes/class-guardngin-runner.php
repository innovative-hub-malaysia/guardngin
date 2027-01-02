<?php
/**
 * Runs the checks one module at a time, and keeps the results and the last rounds.
 *
 * With GUARDNGIN_READONLY the checks run, but nothing is saved, fixed, submitted or sent.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';

// In the request that updates GuardNgin from version 1.3, the list of the files to load is still the old one.
foreach ( array( 'vault-link', 'vault', 'vault-install', 'vault-past', 'vault-work', 'way', /* lane 155 */ 'mail-why', /* lane mailbox-again */ 'mail-ask' ) as $guardngin_name ) {
	if ( is_file( __DIR__ . '/class-guardngin-' . $guardngin_name . '.php' ) ) {
		require_once __DIR__ . '/class-guardngin-' . $guardngin_name . '.php';
	}
}

// lane connect, for the same reason.
foreach ( array( 'words', 'ignored' ) as $guardngin_name ) {
	require_once __DIR__ . '/class-guardngin-' . $guardngin_name . '.php';
}

// lane 170, for the same reason.
foreach ( array( 'suspect', 'own-address' ) as $guardngin_name ) {
	if ( is_file( __DIR__ . '/class-guardngin-' . $guardngin_name . '.php' ) ) {
		require_once __DIR__ . '/class-guardngin-' . $guardngin_name . '.php';
	}
}

/**
 * Class GuardNgin_Runner
 */
class GuardNgin_Runner {

	/**
	 * The same as GuardNgin_Settings::FIRM. In the request of an update this file can be the new one while the settings are
	 * still the old ones in memory, so it does not ask there.
	 */
	const FIRM = array( 'security-admins', 'hacked-changed', 'security-suspect' );

	const RESULTS = 'guardngin_results';
	const ROUND   = 'guardngin_round';
	const HISTORY = 'guardngin_history';
	const ROUNDS  = 30;

	/**
	 * Seconds of work in all pieces of a daily round together. One piece is never longer than GuardNgin_Job::HARD. What is
	 * left then waits for the weekly round.
	 */
	const DAILY = 300;

	/** So long a round waits for a change that goes on with a timer of its own, see work(). Normally that takes some minutes. */
	const WAITS = GuardNgin_Schedule::HELD;

	/** Days in which GuardNgin tries again by itself when a check could not look. After that a person has to know it. */
	const PATIENCE = 7;

	/** The same for the signs of a break-in. */
	const PATIENCE_HACKED = 2;

	/** Title of a sign that a person has closed, see close(). */
	const MARKED = 'Marked as repaired, and not looked at again yet';

	/**
	 * How often the timer looks at each part: "module" (all its steps) or "module.step".
	 *
	 * Daily: what a hacker changes and what stops the website, short and mostly without other servers. A part that is
	 * not in this list is weekly. A new step needs a row here: tests/test-auto.php names the ones that are missing.
	 */
	const RHYTHM = array(
		// lane cache: backup.opens reads a new backup once, and the same one again after some days.
		'backup.whole'         => 'daily', // lane backup: a file of a backup is opened once.
		'backup.run'           => 'daily',
		'backup.opens'         => 'daily',
		'php'                  => 'weekly',
		// lane memory: a page that stops half-way cannot wait for a week. Reads the log only.
		'php.memory'           => 'daily',
		'cache'                => 'weekly',
		'cache.others'         => 'daily', // lane cache-only: somebody can install one at any time.
		// WordPress itself asks twice a day what is new. The daily round only reads that.
		'updates.ask_core'     => 'weekly',
		'updates.ask_plugins'  => 'weekly',
		'updates.ask_themes'   => 'weekly',
		'updates.compare'      => 'daily',
		'updates.goes'         => 'daily', // lane 156: it counts days, and the night after the last one it goes.
		// Closed plugins, known holes, and updates outside WordPress: updates-closed-*, updates-hole-*, updates-holes*.
		'updates.ask_org'      => 'daily',
		'updates.ask_list'     => 'daily',
		'updates.holes'        => 'daily',
		'updates.record'       => 'daily',
		'updates.update_page'  => 'daily', // lane maintenance: WP Toolkit writes its own page again.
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
		'security.copies'      => 'weekly', // lane calm.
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
		'speed.combine'        => 'weekly', // lane rocket-own
		'speed.phones'         => 'weekly', // lane rocket-own
		'speed.autoload'       => 'weekly',
		'pictures.plugins'     => 'weekly',
		'pictures.uploads'     => 'weekly',
		// lane redirect: both only read the list, and test some of the new addresses.
		'content.not_found'    => 'daily',
		'content.redirects'    => 'daily',
		// lane lost: looks at some files, and at a number that is there already.
		'content.images'       => 'daily',
		'content.year'         => 'daily', // lane copyright-year: so the first night of January finds it.
		'errors.sent_forms'    => 'daily',
		// lane 170
		'security.suspect'     => 'daily',
		'speed.own_questions'  => 'daily',
		// How far the copies of old pictures are. Only reads the database.
		'pictures.progress'    => 'daily',
		'pictures.problems'    => 'weekly',
		'settings'             => 'weekly',
		'settings.sells'       => 'daily', // lane sells: shop or catalog.
		'housekeeping'         => 'weekly',
		'housekeeping.managewp' => 'daily', // lane 156: it goes in the night after the backup that it waits for.
		'email'                => 'weekly',
		'forms'                => 'weekly',
		'content'              => 'weekly',
		'errors.logs'          => 'daily',
		'errors.timer'         => 'daily',
		'errors.lost_jobs'     => 'weekly',
		'maillog'              => 'daily',
		// Form Vault, enquiries that nobody got by email, and how the website sends its email.
		'vault'                => 'daily',
		// lane law: opens up to 10 pages of the website.
		'law'                  => 'weekly',
	);

	/**
	 * Steps that are in a class of their own, behind the steps of their module. Module => step => class. Its function has the name
	 * of the step.
	 *
	 * @var array
	 */
	const MORE = array( // lane calm.
		'cache'    => array(
			'rocket_cdn'  => 'GuardNgin_Rocket_Look',
			'rocket_real' => 'GuardNgin_Rocket_Look',
			'gallery'     => 'GuardNgin_Rocket_Look',
		),
		'content'  => array( 'idle' => 'GuardNgin_Idle', /* lane zoom */ 'help' => 'GuardNgin_Output_Look', /* lane lost: behind all others */ 'images' => 'GuardNgin_Found_Image', /* lane copyright-year */ 'year' => 'GuardNgin_Year' ),
		'errors'   => array( 'sent_forms' => 'GuardNgin_Sent_Form' ), // lane lost
		'security' => array( 'copies' => 'GuardNgin_Aios_Copies', /* lane 170 */ 'suspect' => 'GuardNgin_Suspect' ),
		'updates'  => array( 'update_page' => 'GuardNgin_Maintenance' ), // lane maintenance
		'speed'    => array( 'combine' => 'GuardNgin_Rocket_Own', 'phones' => 'GuardNgin_Rocket_Own', /* lane 170 */ 'own_questions' => 'GuardNgin_Own_Address' ), // lane rocket-own
		'settings' => array( 'sells' => 'GuardNgin_Sells' ), // lane sells.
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
			'pictures'     => 'Images',
			'settings'     => 'WordPress settings',
			'housekeeping' => 'Housekeeping',
			'email'        => 'Email records',
			'forms'        => 'Forms and WhatsApp',
			'content'      => 'Content',
			'errors'       => 'Errors',
			'maillog'      => 'Email log',
			'vault'        => 'Enquiries and website email',
			// lane law.
			'law'          => 'Company details and privacy',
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
		$more  = isset( self::MORE[ $id ] ) ? array_keys( self::MORE[ $id ] ) : array(); // lane calm.
		return array_merge( method_exists( $class, 'steps' ) ? call_user_func( array( $class, 'steps' ) ) : array( 'run' ), $more );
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
		// fix-160-wait: what it waited for can be there now. A cheap step comes in its place: a large website does not reach the end of the list.
		$wait = array();
		foreach ( self::waiting( self::results() ) as $i ) {
			$wait[ $i['module'] ][] = isset( $i['step'] ) ? $i['step'] : 'run';
		}
		foreach ( $ids as $id ) {
			$steps = array();
			foreach ( self::steps( $id ) as $step ) {
				if ( 'daily' === self::rhythm( $id, $step ) || ( isset( $wait[ $id ] ) && in_array( $step, $wait[ $id ], true ) && GuardNgin_Again::is_cheap( $id, $step ) ) ) {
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
		return array_merge( $out, $last, self::missed() );
	}

	/**
	 * Steps of the complete round that could not look the last time, or whose point waits for something, see waiting(). The next nights try
	 * them again, after everything else.
	 *
	 * @return array Parts.
	 */
	private static function missed() {
		$out  = array();
		$all  = self::results();
		$wait = self::waiting( $all ); // fix-160-wait: what it waited for can be there now.
		foreach ( $all as $id => $r ) {
			foreach ( $r['items'] as $i ) {
				if ( isset( $i['step'] ) && ( isset( $i['unseen'] ) || ( isset( $wait[ $i['id'] ] ) && ! GuardNgin_Again::is_cheap( $id, $i['step'] ) ) || ( self::is_gap( $i ) && ! self::is_stuck( $i, self::PATIENCE ) ) ) && in_array( $i['step'], self::steps( $id ), true ) && 'daily' !== self::rhythm( $id, $i['step'] ) ) {
					$out[ $id . ':' . $i['step'] ] = array_search( $id, array_keys( self::modules() ), true );
				}
			}
		}
		// lane slow: these repairs have no point. The website gave no answer in their test, so their step looks again in the next night.
		if ( array_filter( GuardNgin_Output_Look::FIXES, array( 'GuardNgin_Fixes', 'soon' ) ) ) {
			$out['content:help'] = array_search( 'content', array_keys( self::modules() ), true );
		}
		asort( $out );
		return array_keys( $out );
	}

	/**
	 * Could the check not look, and can it work the next time?
	 *
	 * A check says that itself: unknown = try. The other value is never: nobody can look here, for example into a paid
	 * plugin. What was found then is no answer, neither a good nor a bad one.
	 *
	 * @param array $i Item.
	 * @return bool
	 */
	public static function is_gap( $i ) {
		return isset( $i['unknown'] ) && 'try' === $i['unknown'];
	}

	/**
	 * Is there a step in these points that did not see everything? It could not look, or it did not come to its end.
	 *
	 * @param array $items Items of one step, or of several.
	 * @return bool
	 */
	public static function blind( $items ) {
		foreach ( $items as $i ) {
			if ( self::is_gap( $i ) || preg_match( '~-not-finished(?:-\d+)?$~D', $i['id'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is that so for too long? Signs of a break-in wait only two days.
	 *
	 * @param array    $i    Item.
	 * @param int|null $days Null = as many as this point may wait.
	 * @return bool
	 */
	public static function is_stuck( $i, $days = null ) {
		$days = null === $days ? ( 0 === strpos( $i['id'], 'hacked-' ) ? self::PATIENCE_HACKED : self::PATIENCE ) : $days;
		return self::is_gap( $i ) && isset( $i['since'] ) && $i['since'] < time() - $days * DAY_IN_SECONDS;
	}

	/**
	 * Is this a sign of a break-in that a check has found? What it says decides, not only its name.
	 *
	 * @param array $i Item.
	 * @return bool
	 */
	public static function is_sign( $i ) {
		if ( ! isset( $i['status'], $i['title'] ) || 'ask' !== $i['status'] || ! empty( $i['calm'] ) || isset( $i['unknown'] ) ) {
			return false;
		}
		require_once __DIR__ . '/class-guardngin-words.php';
		return GuardNgin_Words::look( $i['id'], $i['title'], isset( $i['detail'] ) ? $i['detail'] : '' )['sign'];
	}

	/**
	 * What the steps could not look at, and the signs of a break-in that nobody has answered since.
	 *
	 * The first day without a look (since) belongs to the step: another name for it, or a check that stopped, does not start it again.
	 * A good answer does.
	 *
	 * A sign stays until a positive answer, and this is the one place that decides it. It goes only when its step came to its end,
	 * could look at everything, and does not name it any more, or as something that is fine. Who reads the reports of a website
	 * judges in the same way. In a sign that stays, unseen = the day since which nobody could look, or other = what is found under
	 * its name now. When no answer can come any more, a person ends it, see close(). That line stays too, until a look sees everything.
	 *
	 * @param array $items New items of a module.
	 * @param array $old   Its items before.
	 * @return array items, and lost: ids of other points that are only gone because nobody could look.
	 */
	private static function gaps( $items, $old ) {
		$step  = static function ( $i ) {
			return isset( $i['step'] ) ? $i['step'] : '';
		};
		$since = array();
		foreach ( $old as $i ) {
			if ( isset( $i['since'] ) ) {
				$since[ $step( $i ) ] = isset( $since[ $step( $i ) ] ) ? min( $since[ $step( $i ) ], $i['since'] ) : $i['since'];
			}
		}
		$blind = array();
		foreach ( $items as $n => $i ) {
			if ( self::blind( array( $i ) ) ) {
				$items[ $n ] += array( 'since' => isset( $since[ $step( $i ) ] ) ? $since[ $step( $i ) ] : ( isset( $i['time'] ) ? $i['time'] : time() ) );
				// Old results do not know their step. Then every step that could not look counts.
				$blind[ $step( $i ) ] = $items[ $n ]['since'];
				$blind['']            = isset( $blind[''] ) ? min( $blind[''], $items[ $n ]['since'] ) : $items[ $n ]['since'];
			}
		}
		$at   = array_flip( array_column( $items, 'id' ) );
		$lost = array();
		foreach ( $old as $i ) {
			$new  = isset( $at[ $i['id'] ] ) ? $items[ $at[ $i['id'] ] ] : null;
			$dark = isset( $blind[ $step( $i ) ] ) ? $blind[ $step( $i ) ] : 0;
			if ( ! self::is_sign( $i ) ) {
				if ( ! $new && $dark && self::MARKED === $i['title'] ) {
					$items[] = $i;
				} elseif ( ! $new && $dark && in_array( $i['status'], array( 'fix', 'ask' ), true ) && ! self::blind( array( $i ) ) ) {
					$lost[] = $i['id'];
				}
				continue;
			}
			if ( $new && self::is_sign( $new ) ) {
				continue;
			}
			$dark = $new && isset( $new['unknown'] ) && ! $dark ? time() : $dark;
			if ( ! $dark && ( ! $new || ! in_array( $new['status'], array( 'fix', 'ask' ), true ) || self::is_over( $i, $new ) ) ) {
				continue;
			}
			$i = array_diff_key( $i, array( 'unseen' => 1, 'other' => 1, 'since' => 1 ) ) + ( $dark ? array( 'unseen' => $dark, 'since' => $dark ) : array( 'other' => $new['title'] ) );
			if ( $new ) {
				$items[ $at[ $i['id'] ] ] = $i;
			} else {
				$items[] = $i;
			}
		}
		return array( 'items' => $items, 'lost' => $lost );
	}

	/**
	 * Is every file that made this a sign gone from the new point? The title names them: "db.php (unknown)". Such a point can have
	 * a harmless rest, for example a file of a plugin that is gone. A file that is still named there is no answer, whatever is
	 * said about it now.
	 *
	 * @param array $old Sign.
	 * @param array $new Point with the same id, from a step that could look at everything.
	 * @return bool
	 */
	private static function is_over( $old, $new ) {
		if ( ! preg_match_all( '~([\w.-]+) \(unknown\)~', $old['title'], $m ) ) {
			return false;
		}
		foreach ( $m[1] as $name ) {
			if ( preg_match( '~(?<![\w.-])' . preg_quote( $name, '~' ) . '(?![\w.-])~', $new['title'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A person says that a sign is repaired, because no check can look at it again. Only a sign that stays without an answer, and
	 * only as it was seen. When a check finds it again, it is new.
	 *
	 * @param string $id   Module.
	 * @param string $item Id of the point.
	 * @param string $mark From GuardNgin_Fixes::mark().
	 * @return array|null The sign that was closed.
	 */
	public static function close( $id, $item, $mark ) {
		$all = self::kept();
		foreach ( isset( $all[ $id ]['items'] ) && ! self::readonly() ? $all[ $id ]['items'] : array() as $n => $i ) {
			if ( $i['id'] === $item && self::is_kept( $i ) && hash_equals( GuardNgin_Fixes::mark( $i ), $mark ) ) {
				// Until the next look nobody knows more.
				$all[ $id ]['items'][ $n ]      = GuardNgin_Tools::item( $item, 'info', self::MARKED ) + array( 'unknown' => 'try', 'since' => time(), 'time' => time() ) + array_intersect_key( $i, array( 'step' => 1 ) );
				$all[ $id ]['closed'][ $item ] = time();
				update_option( self::RESULTS, $all, false );
				return $i;
			}
		}
		return null;
	}

	/**
	 * Is this a sign that stays, because no check has given an answer since?
	 *
	 * @param array $i Item.
	 * @return bool
	 */
	public static function is_kept( $i ) {
		return ( isset( $i['unseen'] ) || isset( $i['other'] ) ) && self::is_sign( $i );
	}

	/**
	 * Signs that a person has closed, and when. What was said about them before that does not count any more.
	 *
	 * @return array Id => time.
	 */
	private static function closed() {
		$out = array();
		foreach ( self::whole( get_option( self::RESULTS, array() ) ) as $r ) {
			$out += isset( $r['closed'] ) ? $r['closed'] : array();
		}
		return $out;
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
			GuardNgin_Pace::settle(); // lane gentle: nobody stops the command line, so it always takes the whole rest.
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
		$start             = GuardNgin_Pace::clock(); // lane gentle: the rests are no work.
		$job               = GuardNgin_Job::load( $part );
		list( $id, $only ) = self::split( $part );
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
				GuardNgin_Job::watch( $job->short < GuardNgin_Job::SHORT );
				try {
					$out = self::step( $id, $steps[ $job->step ], $job );
				} catch ( Throwable $e ) {
					$out = array( GuardNgin_Tools::item( $name, 'ask', 'A part of this check did not finish', GuardNgin_Text::short( $e->getMessage() ) . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')' ) );
				}
			}
			$job->tries   = 0;
			$job->seconds = $used + GuardNgin_Pace::clock() - $start;
			if ( null === $out ) {
				GuardNgin_Job::is_short() ? ++$job->short : ++$job->slices;
				break;
			}
			foreach ( array_filter( (array) $out ) as $item ) {
				$job->items[] = array_merge( $item, array( 'step' => $steps[ $job->step ], 'time' => time() ) );
			}
			$job->data   = array();
			$job->missed = array();
			$job->slices = 0;
			$job->short  = 0;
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
		self::$last = array( 'time' => time(), 'seconds' => round( $job->seconds, 1 ), 'items' => $job->items ) + ( $only ? array() : array( 'version' => GUARDNGIN_VERSION ) );
		if ( $only ) {
			self::$last = self::merge( $id, $only, $steps, self::$last );
		}
		self::$last = self::keep( $id, self::$last );
		GuardNgin_Job::clear( $part );
		return true;
	}

	/**
	 * One step of a module, or the next piece of it.
	 *
	 * "Could not look" is never a good answer. When something that the step needs could not be read, and the step does not say so
	 * itself, this is the one place that says it: what sounds good goes, and a point that it could not look comes instead.
	 * What it did find stays.
	 *
	 * @param string        $id   Module.
	 * @param string        $step Step.
	 * @param GuardNgin_Job $job  Its place, and what it could not look at in the requests before.
	 * @return array|null Items. Null = it goes on in the next request.
	 */
	public static function step( $id, $step, $job ) {
		$do  = array( isset( self::MORE[ $id ][ $step ] ) ? self::MORE[ $id ][ $step ] : self::load( $id ), $step ); // lane calm.
		$end = null;
		GuardNgin_Sight::start( $job->missed );
		try {
			// Only the forms do something by themselves: the test that is due.
			$out = 'forms' === $id ? GuardNgin_Events::own(
				static function () use ( $do, $job ) {
					return call_user_func( $do, $job );
				},
				'form test'
			) : call_user_func( $do, $job );
		} catch ( RuntimeException $e ) {
			// A step may stop when it gets no answer: then it is known what could not be read, and that is said below.
			$end = $e;
			$out = array();
		} finally {
			$job->missed = GuardNgin_Sight::stop();
		}
		if ( $end && ! $job->missed ) {
			throw $end;
		}
		if ( null === $out ) {
			return null;
		}
		$out = GuardNgin_Own_Address::calm( array_values( array_filter( (array) $out ) ) ); // lane 170: calm()
		if ( ! $job->missed || array_filter( $out, array( __CLASS__, 'is_gap' ) ) ) {
			return $out;
		}
		$found   = array_filter(
			$out,
			static function ( $i ) {
				return isset( $i['unknown'] ) || ! in_array( $i['status'], array( 'ok', 'info' ), true );
			}
		);
		$found[] = GuardNgin_Sight::item( $id, $step, $job->missed );
		return array_values( $found );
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
		$all = self::readonly() ? array() : self::kept();
		$old = isset( $all[ $id ]['items'] ) ? $all[ $id ] : null;
		if ( ! $old ) {
			return $new + array( 'some' => 1 ); // lane connect: the other steps never ran.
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
		$out = array( 'time' => $old['time'], 'part' => $new['time'], 'seconds' => isset( $old['seconds'] ) ? $old['seconds'] : null, 'items' => array_merge( ...array_values( $by ) ) ) + array_intersect_key( $old, array( 'version' => 1, 'some' => 1 ) );
		return isset( $out['seconds'] ) ? $out : array_diff_key( $out, array( 'seconds' => 1 ) );
	}

	/**
	 * Parts without a complete result of this version. The one before did not say everything that the page has to know, for example what its
	 * checks could not look at.
	 *
	 * @param array $results Module => result.
	 * @return string[] Modules.
	 */
	public static function missing( $results ) {
		$out = array();
		foreach ( array_keys( self::modules() ) as $id ) {
			if ( ! isset( $results[ $id ]['version'] ) || GUARDNGIN_VERSION !== $results[ $id ]['version'] ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Save the result of a module.
	 *
	 * @param string $id     Module.
	 * @param array  $result Result.
	 * @return array The result as it is kept.
	 */
	private static function keep( $id, $result ) {
		if ( self::readonly() ) {
			return $result;
		}
		$all         = self::kept();
		// lane kill: a person has pressed a button while this check was under way. What was written then is newer than what the check has
		// seen before that. Not for a sign that was marked as repaired: that the check has found it again counts.
		$old = array_column( isset( $all[ $id ]['items'] ) ? $all[ $id ]['items'] : array(), null, 'id' );
		foreach ( $result['items'] as $n => $i ) {
			$was = isset( $old[ $i['id'] ]['time'], $i['time'] ) ? $old[ $i['id'] ] : null;
			if ( $was && $was['time'] > $i['time'] && $was['time'] <= time() && self::MARKED !== $was['title'] ) {
				$result['items'][ $n ] = $was;
			}
		}
		$new         = self::gaps( $result['items'], isset( $all[ $id ]['items'] ) ? $all[ $id ]['items'] : array() );
		$new['lost'] = array_unique( array_merge( isset( $all[ $id ]['lost'] ) ? $all[ $id ]['lost'] : array(), $new['lost'] ) );
		$result      = array( 'items' => $new['items'] ) + ( $new['lost'] ? array( 'lost' => $new['lost'] ) : array() ) + $result;
		// As long as History can still have the line from before.
		$closed = array_filter(
			isset( $all[ $id ]['closed'] ) ? $all[ $id ]['closed'] : array(),
			static function ( $time ) {
				return $time > time() - ( GuardNgin_Events::DAYS + 1 ) * DAY_IN_SECONDS;
			}
		);
		if ( $closed ) {
			$result['closed'] = $closed;
		}
		// lane connect: before the results are saved, see GuardNgin_Ignored.
		foreach ( GuardNgin_Ignored::look( $id, $result['items'] ) as $name ) {
			$result['closed'][ $name ] = time() - 1; // Its line in History comes after that.
		}
		$all[ $id ]  = $result;
		update_option( self::RESULTS, $all, false );
		return $result;
	}

	/**
	 * Put one new item in the kept result of a module.
	 *
	 * @param string $id   Module.
	 * @param array  $item Item.
	 * @param bool   $add  Add it when it is not there yet.
	 */
	public static function replace( $id, $item, $add = false ) {
		$all = self::kept();
		if ( ! isset( $all[ $id ]['items'] ) || self::readonly() ) {
			return;
		}
		foreach ( $all[ $id ]['items'] as $n => $i ) {
			if ( $i['id'] === $item['id'] ) {
				// A sign of a break-in stays when this look could not see it, see gaps().
				$all[ $id ]['items'][ $n ] = isset( $item['unknown'] ) && self::is_sign( $i ) ? $i + array( 'unseen' => time() ) : $item + array_intersect_key( $i, array( 'step' => 1 ) ) + array( 'time' => time() );
				$add                       = false;
			}
		}
		if ( $add ) {
			$all[ $id ]['items'][] = $item + array( 'time' => time() );
		}
		// lane connect
		foreach ( GuardNgin_Ignored::look( $id, $all[ $id ]['items'] ) as $name ) {
			$all[ $id ]['closed'][ $name ] = time() - 1;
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
		$all = array_filter(
			array_intersect_key( self::whole( get_option( self::RESULTS, array() ) ), self::modules() ),
			static function ( $r ) {
				return isset( $r['items'] );
			}
		);
		return array_map( array( __CLASS__, 'judged' ), $all );
	}

	/**
	 * Kept results as every reader can use them. A check that was cut off, another version or a tool can leave a result without a field that
	 * this version always writes. Nobody may stumble over that, and nothing that is missing is good news: without its points a part
	 * was not checked, without a time nobody knows when (0), and a point without a name is one that could not be checked.
	 *
	 * @param mixed $all What is in the option.
	 * @return array Module => result. What is complete stays exactly as it is. No points = no items.
	 */
	public static function whole( $all ) {
		$all = array_filter( is_array( $all ) ? $all : array(), 'is_array' );
		foreach ( $all as $id => $r ) {
			foreach ( array( 'items', 'lost', 'closed' ) as $key ) {
				if ( isset( $r[ $key ] ) && ! is_array( $r[ $key ] ) ) {
					unset( $r[ $key ] );
				}
			}
			foreach ( array( 'time', 'part', 'seconds' ) as $key ) {
				if ( isset( $r[ $key ] ) && ! is_numeric( $r[ $key ] ) ) {
					unset( $r[ $key ] );
				}
			}
			$r = array_filter(
				$r,
				static function ( $v ) {
					return null !== $v;
				}
			);
			if ( isset( $r['items'] ) ) {
				foreach ( $r['items'] as $n => $i ) {
					$r['items'][ $n ] = self::point( $id, $i );
				}
			}
			$all[ $id ] = $r + array( 'time' => isset( $r['items'] ) ? (int) max( array_merge( array( 0 ), array_column( $r['items'], 'time' ) ) ) : 0 );
		}
		return $all;
	}

	/**
	 * One point of a kept result, complete.
	 *
	 * @param string $id Module.
	 * @param mixed  $i  What was kept.
	 * @return array Item.
	 */
	private static function point( $id, $i ) {
		if ( ! is_array( $i ) || ! isset( $i['id'] ) || ! is_string( $i['id'] ) || '' === $i['id'] ) {
			return GuardNgin_Tools::item( $id . '-not-finished', 'info', 'A part of this check did not finish' ) + array( 'unknown' => 'try' );
		}
		foreach ( array( 'status', 'title', 'detail', 'fix' ) as $key ) {
			if ( ! isset( $i[ $key ] ) || ! is_string( $i[ $key ] ) ) {
				$i[ $key ] = isset( $i[ $key ] ) && is_numeric( $i[ $key ] ) ? (string) $i[ $key ] : '';
			}
		}
		foreach ( array( 'time', 'since', 'unseen' ) as $key ) {
			if ( isset( $i[ $key ] ) && ! is_numeric( $i[ $key ] ) ) {
				unset( $i[ $key ] );
			}
		}
		foreach ( array( 'say', 'step', 'where', 'who', 'unknown', 'other', 'confirm', 'rule', 'sum', 'team' ) as $key ) {
			if ( isset( $i[ $key ] ) && ! is_string( $i[ $key ] ) ) {
				unset( $i[ $key ] );
			}
		}
		foreach ( array( 'fixes', 'seen' ) as $key ) {
			if ( isset( $i[ $key ] ) && ! is_array( $i[ $key ] ) ) {
				unset( $i[ $key ] );
			}
		}
		// The button of old enquiries: all of it, or no button.
		if ( isset( $i['meant'] ) && ( ! is_array( $i['meant'] ) || 5 !== count( array_filter( array_intersect_key( $i['meant'], array( 'slug' => 1, 'mark' => 1, 'n' => 1, 'label' => 1, 'ask' => 1 ) ), 'is_scalar' ) ) ) ) {
			unset( $i['meant'] );
		}
		return $i;
	}

	/**
	 * The same for who changes them: the newest ones, not from the memory of this request.
	 *
	 * @return array Module => result.
	 */
	private static function kept() {
		return self::whole( GuardNgin_Lock::fresh( self::RESULTS, array() ) );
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
	 * Points that wait for something, and it is time to look again. They can be calm, so problems() does not have them. Without this only
	 * the complete round would notice that a backup is there now. Not what a person ignores.
	 *
	 * The check says it where it makes the point, with "waits":
	 * - true: look again each time. Only for a step that is cheap, see GuardNgin_Again::STEPS.
	 * - array( 'backup' => time of the newest complete backup, 0 = none ): when there is another one. For a step that reads many files.
	 * - array( 'until' => time ): from then on.
	 *
	 * @param array $results Module => result.
	 * @return array Item id => item.
	 */
	public static function waiting( $results ) {
		$ignored = self::ignored();
		$last    = null;
		$out     = array();
		foreach ( $results as $module => $r ) {
			foreach ( (array) ( isset( $r['items'] ) ? $r['items'] : array() ) as $i ) {
				if ( empty( $i['waits'] ) || in_array( $i['id'], $ignored, true ) ) {
					continue;
				}
				if ( isset( $i['waits']['backup'] ) ) {
					$last = null === $last ? self::last_backup() : $last;
					$due  = $last && (int) $i['waits']['backup'] !== $last;
				} else {
					$due = true === $i['waits'] || ( isset( $i['waits']['until'] ) && $i['waits']['until'] <= time() );
				}
				if ( $due ) {
					$out[ $i['id'] ] = array_merge( $i, array( 'module' => $module ) );
				}
			}
		}
		return $out;
	}

	/**
	 * The newest complete backup. Asked for each page and each look, and the answer looks at every file of every backup: once in a request is
	 * enough, as long as the list of UpdraftPlus is the same.
	 *
	 * @return int Time. 0 = none.
	 */
	private static function last_backup() {
		static $known = array();
		$list = md5( serialize( get_option( 'updraft_backup_history' ) ) );
		if ( ! isset( $known[ $list ] ) ) {
			$known = array( $list => (int) call_user_func( array( self::load( 'backup' ), 'last_complete' ) ) );
		}
		return $known[ $list ];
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

	/** lane quiet-wait: did the round leave, because a change with a timer of its own is at work? @var bool */
	public static $waits = false;

	/**
	 * join holes: did a person ask for this check, with the button or with "wp guardngin check --finish"? What goes by itself then goes right
	 * after it, see GuardNgin_Goes::after_check(). Not for a command that only looks.
	 *
	 * @var bool
	 */
	public static $asked = false;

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
		GuardNgin_Pace::begin(); // lane gentle
		update_option(
			self::ROUND,
			array(
				'started' => time(),
				'on'      => time(), // lane memory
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
	 * Does the timer do a complete round now?
	 *
	 * @return bool
	 */
	public static function is_on() {
		$round = GuardNgin_Lock::fresh( self::ROUND );
		return is_array( $round ) && 'weekly' === self::of( $round ) && $round['started'] > time() - DAY_IN_SECONDS;
	}

	/** lane look156. A round that saved nothing for so many seconds rests. One part, or one repair, takes less. */
	const MOVES = 180;

	/**
	 * lane look156. Where is the round that works at this moment? Nothing while it rests or stands still.
	 *
	 * @return array all = its areas, todo = the ones that are not done, the first of them is checked now. Empty = no round works.
	 */
	public static function place() {
		$round = GuardNgin_Lock::fresh( self::ROUND );
		if ( ! is_array( $round ) || '' === self::of( $round ) || ! isset( $round['on'], $round['stage'], $round['todo'] ) || $round['on'] < time() - self::MOVES ) {
			return array();
		}
		$areas = static function ( $parts ) {
			$out = array();
			foreach ( (array) $parts as $part ) {
				$out[ self::split( $part )[0] ] = 1;
			}
			return array_keys( $out );
		};
		$todo = 'check' === $round['stage'] ? $areas( $round['todo'] ) : array();
		return array( 'all' => array_values( array_unique( array_merge( $areas( self::parts( self::of( $round ) ) ), $todo ) ) ), 'todo' => $todo );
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
		self::$waits = false;
		GuardNgin_Stops::begin(); // lane round-dies: did PHP stop in the request before, and where?
		try {
			return self::go_on();
		} catch ( Throwable $e ) {
			self::$timed = false;
			GuardNgin_Stops::caught( $e );
			return false;
		} finally {
			GuardNgin_Stops::end();
		}
	}

	/**
	 * The work of this request.
	 *
	 * @return bool See work().
	 */
	private static function go_on() {
		$round = GuardNgin_Lock::fresh( self::ROUND );
		$going = GuardNgin_Steps::going();
		if ( $going && GuardNgin_Fixes::is_mine( $going ) && ( GuardNgin_Stops::out( 'fix:' . $going ) || GuardNgin_Stops::out( 'repairs' ) ) ) {
			// lane round-dies: its steps stop PHP again and again. What it has changed goes back, and the round goes on.
			if ( GuardNgin_Stops::out( 'back' ) ) {
				delete_option( GuardNgin_Steps::OPTION ); // Its note stays, and the timer for that puts it back.
			} else {
				GuardNgin_Stops::at( 'back' );
				GuardNgin_Steps::let_go(); // One that was stopped in the middle stays an open line, and is tested and put back later.
				GuardNgin_Steps::cancel( 'PHP stopped in it again and again.' );
			}
			$going = '';
		}
		if ( $going && GuardNgin_Fixes::is_mine( $going ) ) {
			GuardNgin_Stops::at( 'repairs' );
			// A change that needs several requests: it cannot wait for the checks. A person can have started it.
			$parts = (array) GuardNgin_Fixes::next();
			if ( GuardNgin_Steps::going() ) {
				// lane memory: the round waits for this change, and it goes on. Read again, because the change can take long.
				$round = GuardNgin_Lock::fresh( self::ROUND );
				is_array( $round ) && self::save( $round );
				return false;
			}
			if ( ! is_array( $round ) && ! $parts ) {
				return true;
			}
			$round           = is_array( $round ) ? $round : array( 'started' => time(), 'kind' => '', 'todo' => array(), 'stage' => 'again', 'again' => array() );
			$list            = 'check' === $round['stage'] ? 'again' : 'todo';
			$round[ $list ]  = array_values( array_unique( array_merge( $round[ $list ], $parts ) ) );
			self::save( $round );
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
				if ( GuardNgin_Stops::out( 'check:' . $round['todo'][0] ) ) {
					// lane round-dies: this part keeps its last result.
					$round['left'][] = $round['todo'][0];
					GuardNgin_Job::clear( array_shift( $round['todo'] ) );
					self::save( $round );
					continue;
				}
				GuardNgin_Stops::at( 'check:' . $round['todo'][0] );
				$start          = GuardNgin_Pace::clock();
				$done           = self::slice( $round['todo'][0] );
				$round['used'] += GuardNgin_Pace::clock() - $start;
				if ( ! $done ) {
					self::save( $round );
					break;
				}
				array_shift( $round['todo'] );
			} elseif ( 'check' === $round['stage'] ) {
				if ( GuardNgin_Stops::out( 'repairs' ) ) { // lane round-dies
					$round['todo']  = array_values( array_unique( $round['again'] ) );
					$round['stage'] = 'again';
					self::save( $round );
					continue;
				}
				GuardNgin_Stops::at( 'repairs' );
				if ( ! GuardNgin_Standard::at_work() ) {
					unset( $round['waits'] );
				} elseif ( ! isset( $round['waits'] ) || $round['waits'] > time() - self::WAITS ) {
					// Lanes standard and cache: a change with a timer of its own. Nothing else may change the website meanwhile, so the round
					// waits for its end. Then the next one can still have its turn in this night.
					$round      += array( 'waits' => time() );
					self::$waits = true;
					update_option( self::ROUND, $round, false );
					break;
				}
				if ( ! GuardNgin_Job::more( 1 ) ) {
					// A fix can wait up to 25 seconds for the server. It gets a request of its own.
					break;
				}
				if ( empty( $round['goes'] ) ) {
					$round['goes'] = 1; // lane 156: once in each round.
					$goes          = class_exists( 'GuardNgin_Goes', false ) && ! GuardNgin_Stops::out( 'goes' );
					$goes && GuardNgin_Stops::at( 'goes' );
					if ( $goes && GuardNgin_Goes::waited() ) {
						$round['todo'] = array( 'updates:goes' );
						self::save( $round );
						continue;
					}
					GuardNgin_Stops::at( 'repairs' );
				}
				$parts = GuardNgin_Fixes::next();
				if ( GuardNgin_Fixes::$fresh ) {
					break; // It is late in this request. The next part begins with this fix.
				}
				if ( null === $parts ) {
					$round['todo']  = array_values( array_unique( $round['again'] ) );
					$round['stage'] = 'again';
				} else {
					$round['again'] = array_merge( $round['again'], $parts );
				}
			} else {
				// First forget the round, so that it can never end twice.
				GuardNgin_Stops::at( 'end' );
				delete_option( self::ROUND );
				self::$timed = false;
				if ( GuardNgin_Stops::out( 'end' ) ) { // lane round-dies: or the same round would begin again and again.
					self::of( $round ) && GuardNgin_Schedule::ended( self::of( $round ) );
					return true;
				}
				self::of( $round ) && GuardNgin_Fixes::count_round(); // lane pictures-late
				self::finish( self::of( $round ), $round['left'] );
				return true;
			}
			self::save( $round );
		} while ( GuardNgin_Job::more() );
		self::$timed = false;
		return false;
	}

	/**
	 * Save the place of the round. lane memory: with the time, so that the page can say since when nothing went on.
	 *
	 * @param array $round Round.
	 */
	private static function save( $round ) {
		update_option( self::ROUND, array( 'on' => time() ) + $round, false );
	}

	/**
	 * Does this point need somebody at once?
	 *
	 * @param array $i Item. calm = its id is an urgent one, but not what it says now. now = the other way round. unknown = nobody could look,
	 *                 that is no alarm.
	 * @return bool
	 */
	public static function urgent( $i ) { // lane connect: public, and unknown
		return ( ! empty( $i['now'] ) || in_array( $i['id'], GuardNgin_Events::URGENT, true ) ) && empty( $i['calm'] ) && ! isset( $i['unknown'] );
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
		$infos    = self::infos();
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
		// lane solved: a point whose repair was not tested to the end is still known.
		$held    = $history && isset( end( $history )['held'] ) ? end( $history )['held'] : array();
		$before += $held;
		foreach ( self::closed() as $id => $time ) {
			if ( $history && $time >= end( $history )['time'] ) {
				unset( $before[ $id ] ); // Not solved, and new when it is there again.
			}
		}
		$said    = array();
		foreach ( $history && isset( end( $history )['time'] ) ? GuardNgin_Events::all( (int) end( $history )['time'], 0 ) : array() as $e ) {
			if ( in_array( $e['type'], array( 'problem', 'solved' ), true ) && ! isset( $said[ $e['id'] ] ) ) {
				$said[ $e['id'] ] = $e['type'];
				if ( 'solved' === $e['type'] ) {
					unset( $before[ $e['id'] ] ); // Solved between two rounds, and said then. New when it is there again.
				} elseif ( ! isset( $before[ $e['id'] ] ) && ! isset( $problems[ $e['id'] ] ) && GuardNgin_Solved::held( array( $e['id'] => $e['title'] ) ) ) {
					$before[ $e['id'] ] = $e['title']; // lane solved: found between two rounds, and its repair is not over.
				}
			}
		}
		$log    = GuardNgin_Fixes::log();
		$new    = array_diff_key( $problems, $before );
		$lost   = self::lost();
		$held   = GuardNgin_Solved::held( array_diff_key( $before, $problems, array_flip( array_merge( self::ignored(), $lost ) ) ), $held );
		$solved = array_diff_key( self::gone( $before, $problems, $infos, $lost ), $held );
		$by     = array_map( array( 'GuardNgin_Solved', 'by' ), array_map( 'strval', array_keys( $solved ) ) );
		$late   = GuardNgin_Solved::late( $problems );
		$history[] = array(
			'time'     => time(),
			'kind'     => $kind,
			'left'     => $left,
			'counts'   => $counts,
			'fixed'    => count( wp_list_filter( $fixes, array( 'ok' => true ) ) ),
			'did'      => GuardNgin_Fixes::did(), // lane 155: for the card at the top.
			'log'      => $log ? end( $log )['key'] : '',
			'problems' => wp_list_pluck( $problems, 'title' ),
			'new'      => array_keys( $new ),
			'solved'   => array_values( $solved ),
		) + ( $solved ? array( 'by' => $by ) : array() ) + ( $held ? array( 'held' => $held ) : array() ) + ( $late ? array( 'late' => $late ) : array() ); // lane solved: by = who, in the same order as solved.
		update_option( self::HISTORY, array_slice( $history, -self::ROUNDS ), false );
		self::tell( $before, $problems, $solved, $by );
		GuardNgin_Copies::expire();
		GuardNgin_Logs::rest(); // lane log
		GuardNgin_Ini_Rule::rest();
		if ( $kind ) {
			GuardNgin_Schedule::ended( $kind );
		}
		class_exists( 'GuardNgin_Again', false ) && GuardNgin_Again::plan();
		'' === $kind && class_exists( 'GuardNgin_Goes', false ) && GuardNgin_Goes::after_check(); // join holes
		return $problems;
	}

	/**
	 * Look at some steps between two rounds. The same events as at the end of a round, but no line of a round in the history.
	 *
	 * @param callable $do Work with slice().
	 * @return mixed Its answer.
	 */
	public static function between( $do ) {
		$start  = time();
		$before = wp_list_pluck( self::problems( self::results() ), 'title' );
		$out    = $do();
		$now    = self::problems( self::results() );
		$gone   = self::gone( $before, $now, self::infos(), self::lost( false ) );
		$gone   = array_diff_key( $gone, GuardNgin_Solved::held( $gone ) ); // lane solved
		foreach ( $gone ? GuardNgin_Events::all( $start, 0 ) : array() as $e ) {
			if ( 'solved' === $e['type'] ) {
				unset( $gone[ $e['id'] ] ); // lane mailbox-again: the check has said it itself, in better words.
			}
		}
		self::tell( $before, $now, $gone, array_map( array( 'GuardNgin_Solved', 'by' ), array_map( 'strval', array_keys( $gone ) ) ) );
		return $out;
	}

	/**
	 * Titles of all points that are only information.
	 *
	 * @return array Id => title.
	 */
	private static function infos() {
		$out = array();
		foreach ( self::results() as $r ) {
			$out = wp_list_pluck( wp_list_filter( $r['items'], array( 'status' => 'info' ) ), 'title', 'id' ) + $out;
		}
		return $out;
	}

	/**
	 * Which points are solved?
	 *
	 * @param array $before   Id => title.
	 * @param array $problems Points now.
	 * @param array $infos    See infos().
	 * @param array $lost     See lost().
	 * @return array Id => title of before.
	 */
	private static function gone( $before, $problems, $infos, $lost ) {
		// A point that a person ignores now is not solved, and neither is one that nobody could look at.
		$solved = array_diff_key( $before, $problems, array_flip( array_merge( self::ignored(), $lost ) ) );
		// The same words as before, only as information since a new version of GuardNgin: nobody has solved anything.
		$solved = array_diff_assoc( $solved, $infos );
		if ( isset( $problems['maillog-login'] ) ) {
			// Not solved: from some emails to all of them.
			unset( $solved['maillog'] );
		}
		return $solved;
	}

	/**
	 * An event for every point that is new, worse or solved.
	 *
	 * @param array $before   Id => title.
	 * @param array $problems Points now.
	 * @param array $solved   Id => title.
	 * @param array $by       lane solved: who did it, in the same order. Asked before the line of the round is written.
	 */
	private static function tell( $before, $problems, $solved, $by ) {
		foreach ( $problems as $id => $i ) {
			if ( isset( $before[ $id ] ) ? self::urgent( $i ) && self::worse( $before[ $id ], $i['title'] ) : ! self::told( $i ) ) {
				self::event( $i );
			}
		}
		foreach ( $solved as $id => $title ) {
			$who = array_shift( $by );
			GuardNgin_Events::add( 'solved', $id, 'info', $title, $who ? array( 'by' => $who ) : array() );
		}
	}

	/**
	 * Points that are gone from the results of this round only because their check could not look. The next round asks again.
	 *
	 * @param bool $forget The round is at its end.
	 * @return array Ids.
	 */
	private static function lost( $forget = true ) {
		$all = self::kept();
		$out = array();
		foreach ( $all as $id => $r ) {
			if ( isset( $r['lost'] ) ) {
				$out = array_merge( $out, $r['lost'] );
				unset( $all[ $id ]['lost'] );
			}
		}
		$out && $forget && update_option( self::RESULTS, $all, false );
		return $out;
	}

	/**
	 * Is the newest event about this point "problem"? Then it is known already, also when that was between two rounds. Not when a
	 * person has closed it after that.
	 *
	 * @param array $i Item.
	 * @return bool
	 */
	private static function told( $i ) {
		$closed = self::closed();
		foreach ( GuardNgin_Events::all( 0, 0 ) as $e ) {
			if ( 'watch-confirm' === $e['id'] && 'security-admins' === $i['id'] && ! empty( $i['calm'] ) ) {
				// GuardNgin_Watch has said the same: confirm them. One thing to do is one line.
				return true;
			}
			if ( $e['id'] === $i['id'] && in_array( $e['type'], array( 'problem', 'solved' ), true ) ) {
				return 'problem' === $e['type'] && ( ! isset( $closed[ $i['id'] ] ) || $e['time'] > $closed[ $i['id'] ] );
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
		GuardNgin_Events::add( 'problem', $i['id'], self::urgent( $i ) ? 'urgent' : 'todo', $i['title'], array_intersect_key( $i, array( 'module' => 1, 'where' => 1, 'who' => 1 ) ) );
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
		} elseif ( 'ok' === $item['status'] && $told && ! GuardNgin_Solved::waits( $item['id'], $item['title'], $item ) ) { // lane solved
			$who = GuardNgin_Solved::by( $item['id'] );
			GuardNgin_Events::add( 'solved', $item['id'], 'info', $item['title'], $who ? array( 'by' => $who ) : array() );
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
