<?php
/**
 * WP Rocket takes the place of another cache plugin: by itself in the night, or after a click of a person.
 *
 * In small steps, each one in a request of its own: WordPress has a plugin loaded until the request ends, also when it is switched off.
 * The timer for the next step is planned before the work of this one, so a step that is killed is done again. Every step can be done
 * twice. The pages are tested before, without any cache, and with WP Rocket. When something is worse the old plugin comes back by
 * itself, and the pages are tested again.
 *
 * After it the old plugin goes, with a copy (GuardNgin_Cache_Only). Undo brings its files back first, and then goes the same way back.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-clock.php';

// Loaded late: in the request that updates GuardNgin itself, the version of before has started and does not know them.
require_once __DIR__ . '/class-guardngin-quiet.php';
require_once __DIR__ . '/class-guardngin-text.php';
require_once __DIR__ . '/class-guardngin-sealed.php'; // lane cache-only
require_once __DIR__ . '/class-guardngin-cache-only.php'; // lane cache-only.

/**
 * Class GuardNgin_Cache_Swap
 */
class GuardNgin_Cache_Swap {

	/**
	 * Option: the change that is running, loaded with every page as long as it runs. After it: what came of it.
	 * stage, time, at (a step runs since), tries (stopped so many times), n (waits in this step), fix, old (plugins), rocket (was WP
	 * Rocket active before?), was (pages), test, never (rules), odd, kept, object, early (its files), lines, block (WP Rocket's own lines
	 * before), added, new, why, undo, end, ok.
	 */
	const STATE = 'guardngin_cache_swap';

	/** Option: what Undo needs. */
	const OLD = 'guardngin_cache_old';

	/** Start of the line in wp-config.php that lets WordPress use saved pages. */
	const DEFINE = '^[ \t]*define\(\s*[\'"]WP_CACHE[\'"]\s*,\s*';

	/** A line in wp-config.php that belongs to a cache plugin, with nothing else in it than a comment. */
	const ROW = '~^[ \t]*define\(\s*([\'"])(?:WP_CACHE|WPCACHEHOME)\1\s*,[^;]*\);[ \t]*(?:(?://|#)[^\'"]*)?$~iD';

	/** So many days can a change be taken back. As long is the copy of the old plugin kept. */
	const DAYS = 30;

	/** Timer. */
	const HOOK = 'guardngin_cache_swap';

	/** The fixes: usual, and for a shop whose object cache goes too. */
	const FIX  = 'cache-swap';
	const SHOP = 'cache-swap-shop';

	/** Lane back: WP Rocket alone is switched on again after a person switched it off. The same steps, without an old plugin. */
	const ON = 'cache-swap-on';

	/** The lines of WP Rocket in a .htaccess. */
	const BLOCK = '~^# BEGIN WP Rocket(?: v[^\r\n]*)?\R.*?^# END WP Rocket[^\r\n]*(?:\R|\z)~ms';

	/** A step that stopped so many times is not tried again. */
	const TRIES = 3;

	/** Seconds until a step that was killed is done again. The lock of GuardNgin has its end by then. */
	const AGAIN = 95;

	/**
	 * lane cache-only: such a line may come back into wp-config.php from the note. Narrower than ROW: WP_CACHE only with a plain value, and
	 * WPCACHEHOME only with a path, see is_plain(). Another line comes back as the plain line WP_CACHE.
	 */
	const PLAIN = '~^[ \t]*define\(\s*([\'"])(WP_CACHE|WPCACHEHOME)\1\s*,\s*(?:(true|false|[01])|(?:(WP_CONTENT_DIR|WP_PLUGIN_DIR|ABSPATH)\s*\.\s*)?([\'"])([\w./: -]*)\5)\s*\);[ \t]*(?:(?://|#)[^\'"?\r\n]*)?$~iD';

	/**
	 * lane cache-only: lines of .htaccess that make the server run something, or that tell PHP something. No cache plugin needs them, so a
	 * block with one of them does not come back.
	 */
	const RUNS = '~^[ \t]*(?:AddHandler|SetHandler|Action|Script|ScriptAlias\w*|php_\w+|SetEnv[ \t]+PHP\w*|(?:Add|Set)(?:Input|Output)Filter[ \t]+"?INCLUDES|Options\b.*(?:ExecCGI|Includes))\b|^[ \t]*(?:AddType|ForceType|DefaultType)\b.*(?:php|httpd|cgi|parsed)|\[[^\]\r\n]*\b(?:H|handler)=|x-httpd|php-script|cgi-script|server-parsed|fcgi:~mi';

	/** The state of this request. @var array */
	private static $s = array();

	/** Seconds until the next step, when it only waits for something. @var int */
	private static $wait = 0;

	/** Is the next step asked for at the end of this request? @var bool */
	private static $kick = false;

	/** Questions to the website in this request, and answers. @var int[] */
	private static $talk = array( 0, 0 );

	// ---------------------------------------------------------------- State.

	/**
	 * The change that is running, or the last one. Lines of wp-config.php and .htaccess are written from it, so only one with the seal of
	 * GuardNgin counts.
	 *
	 * @param bool $fresh From the database itself.
	 * @return array Empty = there was none, or GuardNgin did not write it.
	 */
	public static function state( $fresh = false ) {
		$s = GuardNgin_Sealed::read( self::STATE, $fresh );
		return isset( $s['stage'] ) ? $s : array();
	}

	/**
	 * The note for Undo. lane cache-only.
	 *
	 * @return array Empty = there is none, or GuardNgin did not write it.
	 */
	public static function note() {
		$s = GuardNgin_Sealed::read( self::OLD );
		return ! empty( $s['old'] ) ? $s : array();
	}

	/**
	 * Does GuardNgin know all plugins in this note? Asked before anything is done from it.
	 *
	 * @param array $s State or note.
	 * @return bool
	 */
	private static function is_known( $s ) {
		return empty( $s['old'] ) || ( is_array( $s['old'] ) && ! array_diff( $s['old'], array_keys( GuardNgin_Cache_Others::ALL ) ) );
	}

	/**
	 * lane cache-only: somebody has changed the note of GuardNgin in the database. GuardNgin does nothing with such a note, puts
	 * an ended one in its place, and says it once. Right before the check.
	 */
	public static function refuse() {
		if ( GuardNgin_Sealed::is_strange( self::STATE ) ) {
			wp_clear_scheduled_hook( self::HOOK );
			$say     = 'GuardNgin found a note about a change of the cache plugin in the database that it did not write. It did nothing with it.';
			self::$s = array( 'stage' => 'over', 'end' => time(), 'refused' => time(), 'why' => $say ) + self::blank();
			self::save();
			$open = null;
			foreach ( GuardNgin_Fix_Log::log() as $line ) {
				$open = 0 === strpos( $line['fix'], self::FIX ) && $line['ok'] && ! $line['undone'] && null === $line['old'] ? $line['fix'] : $open;
			}
			$open ? GuardNgin_Fixes::finish( $open, false, $say ) : GuardNgin_Events::add( 'guard', 'cache-others', 'info', $say );
		}
	}

	/**
	 * lane cache-only: the point about that, for some days.
	 *
	 * @return array Items.
	 */
	public static function strange() {
		$t = 'GuardNgin_Tools';
		$s = self::state();
		return ! empty( $s['refused'] ) && $s['refused'] > time() - self::DAYS * DAY_IN_SECONDS ? array( $t::item( 'cache-note-changed', 'info', 'A note of GuardNgin in the database was changed', $s['why'] . ' That was on ' . wp_date( 'j F Y', $s['refused'] ) . '. New security keys in wp-config.php do this too. When nobody has changed them, look who can write into the database.' ) + array( 'who' => 'team' ) ) : array();
	}

	/**
	 * Is it running?
	 *
	 * @return bool
	 */
	public static function is_open() {
		$s = self::state();
		return $s && ! $s['end'];
	}

	/**
	 * lane cache-only: is it at work on the website now? Not while an Undo waits for the files of the old plugin: GuardNgin_Clean brings them
	 * back and would wait for this. The copy of W3 Total Cache needs more than one request.
	 *
	 * @return bool
	 */
	public static function holds() {
		return self::is_open() && 'files' !== self::state()['stage'];
	}

	/**
	 * Keep the state.
	 *
	 * @return bool Is it saved?
	 */
	private static function save() {
		return GuardNgin_Sealed::put( self::STATE, self::$s, ! self::$s['end'] );
	}

	/**
	 * Plan the next step.
	 *
	 * @param int $seconds 0 = at once. Then the website is asked for it at the end of this request, so that it does not need a visitor.
	 */
	private static function soon( $seconds = 0 ) {
		GuardNgin_Clock::at( self::HOOK, time() + $seconds ); // lane cache-only: it reads the list of timers again first.
		// In a timed job the next request is called like the ones of the round, and keeps the lock of the server.
		if ( ! $seconds && ! self::$kick && ! GuardNgin_Schedule::follow() ) {
			self::$kick = true;
			register_shutdown_function( array( __CLASS__, 'kick' ) );
		}
	}

	/**
	 * Ask the website for its timers once, at the end of this request. spawn_cron() does nothing in a request that is a timer itself.
	 * Without a key wp-cron.php takes the lock of WordPress itself, so two never run at the same time.
	 */
	public static function kick() {
		if ( self::$kick && ! GuardNgin_Quiet::over() ) {
			wp_remote_post( site_url( 'wp-cron.php' ), array( 'timeout' => 0.01, 'blocking' => false, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- of WordPress.
		}
		self::$kick = false;
	}

	/**
	 * In every request while a change is running. WP Rocket writes its lines in .htaccess by itself as soon as somebody opens
	 * wp-admin. Here they are tried first, so it must wait. And a timer that got lost is planned again.
	 */
	public static function watch() {
		if ( ! self::is_open() ) {
			return;
		}
		add_filter( 'rocket_disable_htaccess', '__return_true' );
		GuardNgin_Site::readonly() || wp_next_scheduled( self::HOOK ) || self::state()['at'] > time() - self::AGAIN || self::soon();
	}

	// ---------------------------------------------------------------- Does the website answer?

	/** Count from here on. */
	private static function listen() {
		self::$talk = array( 0, 0 );
		add_action( 'http_api_debug', array( __CLASS__, 'heard' ), 10, 4 );
	}

	/**
	 * WordPress has asked somebody. Only what GuardNgin asks counts.
	 *
	 * @param array|WP_Error $r       Answer.
	 * @param string         $context Of WordPress.
	 * @param string         $by      Of WordPress.
	 * @param array          $args    Of the request.
	 */
	public static function heard( $r, $context = '', $by = '', $args = array() ) {
		if ( isset( $args['user-agent'] ) && false !== strpos( $args['user-agent'], 'GuardNgin' ) ) {
			++self::$talk[0];
			self::$talk[1] += is_wp_error( $r ) ? 0 : 1;
		}
	}

	/**
	 * Did GuardNgin ask in this request and get no answer at all? A website with too much work says so, and that is an answer.
	 *
	 * @return bool
	 */
	private static function is_mute() {
		return self::$talk[0] && ! self::$talk[1];
	}

	/**
	 * Ask for the home page, and wait only a short time. GuardNgin_Htaccess::ask() waits twice as long, for slow websites. When this one has
	 * stopped to answer, that only holds a PHP process.
	 *
	 * @return array See GuardNgin_Tools::get().
	 */
	private static function short() {
		return GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), home_url( '/' ) ), array( 'own_time' => true /* join 160 */, 'timeout' => 6, 'redirection' => 0, 'sslverify' => true ) );
	}

	/**
	 * One more question, so that a server which only starts again does not count as mute.
	 *
	 * @return bool Is it still mute?
	 */
	private static function still_mute() {
		self::short();
		self::$s['mute'] = self::is_mute();
		return self::$s['mute'];
	}

	/**
	 * Some websites cannot ask themselves. Every question then holds a PHP process of the server until its time is over. So after the first
	 * step without any answer it goes back, and on the way back it asks only once.
	 *
	 * @return string The next step.
	 */
	private static function give_up() {
		if ( 0 === strpos( self::$s['stage'], 'back' ) ) {
			self::$s['half'] = true;
			return self::bad( 'Nobody could test the website after the way back. Look at it now.' );
		}
		return self::bad( 'The website gave GuardNgin no answer, so nobody could test it.' );
	}

	// ---------------------------------------------------------------- Can it be done?

	/**
	 * Why can GuardNgin not do it here?
	 *
	 * @param string[] $old Plugins that are to be replaced.
	 * @return array Empty = it can. Else a sentence, and who can change it (empty = whoever reads it).
	 */
	public static function no( $old ) {
		$rocket = GuardNgin_Tools::active( GuardNgin_Cache_Others::ROCKET );
		if ( is_multisite() ) {
			return array( 'In a network of websites GuardNgin does not change the cache plugin.', 'team' );
		}
		foreach ( $old as $file ) {
			if ( GuardNgin_Cache_Others::forgets( $file ) ) {
				return array( GuardNgin_Cache_Others::names( array( $file ) ) . ' is set to delete its settings when it is switched off. Change that in its settings first, so that there is a way back.', '' );
			}
		}
		if ( ! $rocket && ! GuardNgin_Sight::is_file( WP_PLUGIN_DIR . '/' . GuardNgin_Cache_Others::ROCKET ) && '' === GuardNgin_Cache_Only::package() ) {
			return array( 'WP Rocket is not installed on this website, and GuardNgin has no package of it.', 'team' );
		}
		if ( ! $rocket && ! self::has_licence() ) {
			return array( 'WP Rocket is installed, but it has no licence on this website.', 'team' );
		}
		if ( in_array( 'litespeed-cache/litespeed-cache.php', $old, true ) && get_option( 'litespeed.conf.cdn-quic' ) ) {
			return array( 'The visitors come through QUIC.cloud, which belongs to LiteSpeed Cache. The address of the website has to lead to the server itself first.', 'team' );
		}
		$own = GuardNgin_Cache_Others::owner( 'advanced-cache.php' );
		if ( null === $own || 'other' === $own ) {
			return array( null === $own ? 'PHP may not read the file advanced-cache.php in wp-content, so nobody knows which program saves the pages.' : 'The file advanced-cache.php in wp-content belongs to another program that GuardNgin does not know.', 'team' );
		}
		$blocked = GuardNgin_Htaccess::is_nginx() ? '' : GuardNgin_Htaccess::blocked( GuardNgin_Headers::file() );
		if ( $blocked ) {
			return array( $blocked, 'team' );
		}
		return wp_is_writable( self::config() ) && wp_is_writable( WP_CONTENT_DIR ) ? array() : array( 'WordPress may not change wp-config.php or the folder wp-content. A cache plugin has to write there.', 'team' );
	}

	/**
	 * Path of wp-config.php.
	 *
	 * @return string
	 */
	private static function config() {
		return GuardNgin_Sight::is_file( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : dirname( ABSPATH ) . '/wp-config.php';
	}

	/**
	 * Is there a licence of WP Rocket? Only whether it is there: GuardNgin does not read it.
	 *
	 * @return bool
	 */
	private static function has_licence() {
		$s = get_option( 'wp_rocket_settings' );
		return ( defined( 'WP_ROCKET_KEY' ) && defined( 'WP_ROCKET_EMAIL' ) ) || GuardNgin_Sight::is_file( WP_PLUGIN_DIR . '/wp-rocket/licence-data.php' ) || ! empty( $s['consumer_key'] );
	}

	/**
	 * Is there an object cache of one of these plugins?
	 *
	 * @param string[] $old Plugins.
	 * @return bool
	 */
	public static function has_object( $old ) {
		return isset( self::early( $old )['object-cache.php'] );
	}

	/**
	 * Files in wp-content of these plugins that WordPress loads early.
	 *
	 * @param string[] $old Plugins.
	 * @return array Name => plugin.
	 */
	private static function early( $old ) {
		$all = array_combine( GuardNgin_Cache_Others::EARLY, array_map( array( 'GuardNgin_Cache_Others', 'owner' ), GuardNgin_Cache_Others::EARLY ) );
		return array_intersect( array_filter( $all ), $old );
	}

	/**
	 * Is it a question of its own, because this is a shop with such an object cache?
	 *
	 * @param string[] $old Plugins.
	 * @return bool
	 */
	public static function is_shop( $old ) {
		return class_exists( 'WooCommerce', false ) && self::has_object( $old );
	}

	/**
	 * Can this request do such work? From the command line nobody knows the web server, and WP Rocket would take its lines out again.
	 *
	 * @return bool
	 */
	private static function is_web() {
		return ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! empty( $_SERVER['SERVER_SOFTWARE'] );
	}

	// ---------------------------------------------------------------- Start.

	/**
	 * The fix: only the start. The steps come with the timer.
	 *
	 * @param string $fix  FIX, SHOP or ON.
	 * @param bool   $auto By itself?
	 * @return array ok, message.
	 */
	public static function start( $fix, $auto = false ) {
		$no  = static function ( $why ) use ( $auto, $fix ) {
			return array( 'ok' => false, 'message' => $why ) + ( $auto && self::ON !== $fix ? array( 'later' => 'night' ) : array() );
		};
		$old = GuardNgin_Cache_Others::active();
		if ( self::is_open() ) {
			return $no( 'GuardNgin is changing the cache plugin already.' );
		}
		// lane cache-only: those that save pages. A person can also change one that does not go by itself.
		if ( self::ON !== $fix ) {
			$go  = GuardNgin_Cache_Only::going();
			$old = $go || $auto ? $go : $old;
			if ( GuardNgin_Security_Swap::is_open() ) {
				return $no( 'GuardNgin is changing the security plugin at the moment. Nothing was changed.' );
			}
			if ( $auto && ! GuardNgin_Clock::is_night() ) {
				return $no( 'This goes by itself only at night. Nothing was changed.' );
			}
			if ( $auto && $old && ! GuardNgin_Goes::newest( $late ) ) {
				return $no( 'It waits, because ' . $late . '. Nothing was changed.' );
			}
		}
		if ( self::ON === $fix && ( $old || GuardNgin_Tools::active( GuardNgin_Cache_Others::ROCKET ) ) ) {
			return $no( ( $old ? GuardNgin_Cache_Others::names( $old ) : 'WP Rocket' ) . ' is on already. Nothing was changed.' ); // lane back.
		}
		if ( ! $old && self::ON !== $fix ) {
			return $no( 'There is no other cache plugin that GuardNgin knows.' );
		}
		$why = self::no( $old );
		if ( $why ) {
			return $no( $why[0] );
		}
		if ( self::FIX === $fix && self::is_shop( $old ) ) {
			return $no( 'This is a shop, and its object cache would go too. That is a question of its own.' );
		}
		self::$s = array(
			'stage'  => 'look',
			'fix'    => $fix,
			'by'     => $auto ? 'automatic' : '',
			'old'    => $old,
			'rocket' => GuardNgin_Tools::active( GuardNgin_Cache_Others::ROCKET ),
			'object' => self::has_object( $old ),
			'early'  => self::early( $old ),
		) + self::blank();
		if ( self::ON === $fix ) {
			// lane back.
			if ( ! self::begin() ) {
				return $no( 'The database did not keep a note of GuardNgin, so nothing was changed.' );
			}
			GuardNgin_Return_Work::begin( 'rocket' );
			return array( 'ok' => true, 'message' => 'GuardNgin switches WP Rocket on again. ' . self::goes_on() );
		}
		return self::begin() ? array( 'ok' => true, 'message' => ( self::$s['rocket'] ? 'GuardNgin switches ' . GuardNgin_Cache_Others::names( $old ) . ' off' : 'WP Rocket takes the place of ' . GuardNgin_Cache_Others::names( $old ) ) . '. ' . self::goes_on() ) : $no( 'The database did not keep a note of GuardNgin, so nothing was changed.' );
	}

	/**
	 * Undo: the same way back.
	 *
	 * @param int $time When was the change that is taken back?
	 * @return array ok, message.
	 */
	public static function undo( $time ) {
		$old = self::note();
		$no  = static function ( $why ) {
			return array( 'ok' => false, 'message' => $why );
		};
		if ( self::is_open() ) {
			return $no( 'GuardNgin is still changing the cache plugin. Try it again in some minutes.' );
		}
		if ( ! $old || ! self::is_known( $old ) ) {
			return $no( 'GuardNgin has no note of the old cache plugin any more.' );
		}
		if ( abs( $old['time'] - $time ) > 5 * MINUTE_IN_SECONDS ) {
			return $no( 'The cache plugin was changed once more after this. Only the last change can be taken back.' );
		}
		$ended = self::ended( $old );
		if ( $ended ) {
			return $no( $ended );
		}
		GuardNgin_Sealed::put( self::OLD, array( 'asked' => time() ) + $old ); // lane cache-only: from now on the old plugin is not deleted any more, whatever comes of it.
		self::$s = array( 'stage' => 'files', 'undo' => true, 'time' => time() ) + $old + self::blank();
		return self::begin() ? array( 'ok' => true, 'message' => GuardNgin_Cache_Others::names( $old['old'] ) . ' comes back. ' . self::goes_on() ) : $no( 'The database did not keep a note of GuardNgin, so nothing was changed.' );
	}

	/**
	 * Can this change still be taken back?
	 *
	 * @param int $time When was it?
	 * @return bool
	 */
	public static function can_undo( $time ) {
		$old = self::note();
		return is_array( $old ) && ! empty( $old['old'] ) && abs( $old['time'] - $time ) <= 5 * MINUTE_IN_SECONDS && ! self::ended( $old );
	}

	/**
	 * Is it too late to take the change back? Asked each time, because GuardNgin can have been off for a while.
	 *
	 * @param array $old The note for Undo.
	 * @return string Empty = no, else a sentence.
	 */
	private static function ended( $old ) {
		$gone = array_filter(
			self::deleted( $old['old'] ),
			static function ( $file ) {
				return ! GuardNgin_Cache_Only::copy( $file ); // lane cache-only: GuardNgin deleted it itself, and Undo brings it back.
			}
		);
		$on   = array_filter( $old['old'], array( 'GuardNgin_Tools', 'active' ) );
		if ( $gone ) {
			$why = GuardNgin_Cache_Others::names( $gone ) . ( count( $gone ) > 1 ? ' were' : ' was' ) . ' deleted';
		} elseif ( $on ) {
			$why = GuardNgin_Cache_Others::names( $on ) . ( count( $on ) > 1 ? ' were' : ' was' ) . ' switched on again';
		} elseif ( $old['time'] <= time() - self::DAYS * DAY_IN_SECONDS ) {
			$why = GuardNgin_Cache_Others::names( $old['old'] ) . ( count( $old['old'] ) > 1 ? ' have' : ' has' ) . ' been off for ' . self::DAYS . ' days';
		} else {
			return '';
		}
		return $why . ', so the change of the cache plugin cannot be taken back any more.';
	}

	/**
	 * Plugins that are off, and that the way back needs. While the change is running WP Rocket is one of them too. After it an old one goes
	 * with a copy of its own, see GuardNgin_Cache_Only::handed(). Only when WP Rocket is off again it has to stay as long as Undo works.
	 *
	 * @return int[] Folder/file.php => until when.
	 */
	public static function kept() {
		$open = self::is_open();
		$s    = $open ? self::state() : self::note();
		if ( ! is_array( $s ) || empty( $s['old'] ) || ( ! $open && ( $s['time'] + self::DAYS * DAY_IN_SECONDS <= time() || GuardNgin_Tools::active( GuardNgin_Cache_Others::ROCKET ) ) ) ) {
			return array();
		}
		return array_fill_keys( array_merge( $s['old'], $open ? array( GuardNgin_Cache_Others::ROCKET ) : array() ), $s['time'] + self::DAYS * DAY_IN_SECONDS );
	}

	/**
	 * Which of these plugins are not on this website any more? When nobody can look, they are still there.
	 *
	 * @param string[] $list Plugins.
	 * @return string[]
	 */
	private static function deleted( $list ) {
		return array_filter(
			$list,
			static function ( $file ) {
				$sure = true;
				return ! GuardNgin_Sight::there( WP_PLUGIN_DIR . '/' . $file, $sure ) && $sure;
			}
		);
	}

	/**
	 * The note for Undo ends when an old plugin is deleted, when somebody has switched it on again, or after 30 days without it. Until
	 * then its files, tables and settings stay for the way back.
	 */
	public static function forget() {
		$old = self::note();
		if ( ! is_array( $old ) || empty( $old['old'] ) || self::is_open() || GuardNgin_Site::readonly() ) {
			return;
		}
		$ended = self::ended( $old );
		if ( $ended ) {
			delete_option( self::OLD );
			GuardNgin_Events::add( 'fix', $old['fix'], 'info', $ended );
		}
	}

	/**
	 * An empty state.
	 *
	 * @return array
	 */
	private static function blank() {
		return array( 'stage' => '', 'time' => time(), 'at' => 0, 'tries' => 0, 'n' => 0, 'fix' => self::FIX, 'by' => '', 'old' => array(), 'rocket' => false, 'was' => array(), 'test' => array(), 'never' => array(), 'odd' => 0, 'kept' => array(), 'object' => false, 'early' => array(), 'lines' => '', 'block' => null, 'added' => array(), 'new' => false, 'off' => array(), 'no_file' => false, 'define' => false, 'rows' => array(), 'mute' => false, 'why' => '', 'undo' => false, 'half' => false, 'end' => 0, 'ok' => false );
	}

	/**
	 * Keep the state and plan the first step.
	 *
	 * @return bool
	 */
	private static function begin() {
		if ( ! self::save() ) {
			delete_option( self::STATE );
			return false;
		}
		self::soon();
		return true;
	}

	/**
	 * What a person reads as long as it runs.
	 *
	 * @return string
	 */
	public static function goes_on() {
		return 'It goes in small steps, and the website is tested after each one. This takes some minutes, also when this page is closed. The result comes in History.';
	}

	// ---------------------------------------------------------------- Steps.

	/** The timer: do the next step. */
	public static function go_on() {
		if ( GuardNgin_Site::readonly() || ! self::is_open() ) {
			return;
		}
		if ( ! self::is_web() ) {
			self::soon(); // The website is asked itself.
			return;
		}
		GuardNgin_Schedule::wake(); // lane quiet-wait
		if ( GuardNgin_Way_Home::is_updating() ) { // join 160: as in the change of the security plugin.
			self::soon( MINUTE_IN_SECONDS );
			return;
		}
		// Others of this server wait for this one.
		if ( ! GuardNgin_Schedule::may( self::HOOK ) ) {
			return;
		}
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			self::soon( 20 );
			return;
		}
		if ( ! GuardNgin_Pace::settle() ) { // join 160: the website still rests from the last question.
			GuardNgin_Lock::give( $lock );
			GuardNgin_Schedule::follow();
			self::soon( (int) ceil( GuardNgin_Pace::wait() ) );
			return;
		}
		try {
			self::$s = self::state( true );
			if ( ! self::$s || self::$s['end'] || ! self::is_known( self::$s ) ) {
				return;
			}
			// First the timer, then the work: PHP can be killed in it.
			self::soon( self::AGAIN );
			if ( self::$s['at'] && ++self::$s['tries'] >= self::TRIES ) {
				self::stopped();
			}
			self::$s['at'] = time();
			if ( ! self::save() ) {
				return;
			}
			add_filter( 'rocket_disable_htaccess', '__return_true' );
			self::$wait = 0;
			GuardNgin_Events::own( array( __CLASS__, 'step' ), 'cache plugin' );
			if ( GuardNgin_Plugin_List::gone() ) {
				// Somebody has switched GuardNgin off during this step. That request waits for this one, but the server can stop it.
				self::way_back();
				return;
			}
			self::$s['at']    = 0;
			self::$s['tries'] = 0;
			self::save();
			if ( ! self::$s['end'] ) {
				self::soon( self::$wait );
			} else {
				GuardNgin_Clock::at( self::HOOK, 0 ); // lane at-once: the step took seconds, and others can have planned a timer.
				self::$s['ok'] && ! self::$s['undo'] && self::ON !== self::$s['fix'] && GuardNgin_Cache_Only::after( self::$s['old'], self::$s['by'] ); // lane cache-only.
				self::look();
			}
		} finally {
			GuardNgin_Lock::give( $lock );
			GuardNgin_Schedule::wake(); // lane quiet-wait
		}
	}

	/**
	 * What the page says about the cache is from before the change, and the next weekly round can be six days away. So look again now: the
	 * page is right, and the next night can set WP Rocket. Also at the plugins that are off: the old one is there for Undo.
	 */
	private static function look() {
		$all = GuardNgin_Lock::fresh( GuardNgin_Results::RESULTS );
		GuardNgin_Job::clock();
		foreach ( array( 'cache:plugin,others', 'speed:rocket', 'updates:compare', 'updates:goes' ) as $part ) {
			isset( $all[ explode( ':', $part )[0] ] ) && GuardNgin_Runner::slice( $part );
		}
		GuardNgin_Job::clock( null );
	}

	/** PHP stopped again and again in the same step. */
	private static function stopped() {
		self::$s['tries'] = 0;
		if ( 'tidy' === self::$s['stage'] ) {
			self::$s['stage'] = 'end'; // Everything works. Only old saved pages are left.
			return;
		}
		if ( 0 === strpos( self::$s['stage'], 'back' ) ) {
			// There is no other way than back. Go on with the next step of it.
			$all               = array( 'back', 'back_on', 'back_set', 'back_test', 'back_end' );
			$n                 = array_search( self::$s['stage'], $all, true );
			self::$s['stage']  = $all[ min( 4, $n + 1 ) ];
			self::$s['why']   .= ' PHP stopped several times on the way back. Look at the website now.';
			self::$s['half']   = true;
			self::$s['test']   = array();
			return;
		}
		if ( in_array( self::$s['stage'], array( 'nothing', 'end' ), true ) && ++self::$s['n'] < 5 ) {
			return; // Everything is done, or nothing was. Only the last line is missing, so that one is tried again.
		}
		self::bad( 'PHP stopped several times in the same step.' );
	}

	/** One step. Public only for GuardNgin_Events::own(). */
	public static function step() {
		$stage = self::$s['stage'];
		self::listen();
		try {
			$next = call_user_func( array( __CLASS__, 'do_' . $stage ) );
		} catch ( Throwable $e ) {
			// An error of a plugin. The next step sees whether the work is done.
			$next = ++self::$s['n'] < self::TRIES ? null : 0;
			$next = 0 === $next ? self::bad( 'A plugin stopped with an error: ' . GuardNgin_Text::short( $e->getMessage() ) ) : $next;
		}
		if ( null === $next && self::is_mute() && null === self::pause( 3 ) && self::still_mute() ) {
			$next = self::give_up();
		}
		if ( $next && $next !== $stage ) {
			self::$s['stage'] = $next;
			self::$s['n']     = 0;
			self::$s['test']  = array();
		}
		if ( function_exists( 'opcache_invalidate' ) && $next ) {
			// Else the next request can still see the old wp-config.php.
			foreach ( array_merge( array( self::config() ), array_map( static function ( $name ) {
				return WP_CONTENT_DIR . '/' . $name;
			}, GuardNgin_Cache_Others::EARLY ) ) as $file ) {
				@opcache_invalidate( $file, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a hosting company can forbid it.
			}
		}
	}

	/**
	 * It does not work here: the old plugin comes back.
	 *
	 * @param string $why Sentence.
	 * @return string The next step.
	 */
	private static function bad( $why ) {
		$stage           = self::$s['stage'];
		self::$s['why']  = trim( self::$s['why'] . ' ' . $why );
		self::$s['n']    = 0;
		self::$s['test'] = array();
		if ( 0 === strpos( $stage, 'back' ) ) {
			// Already on the way back: go on with it, there is nothing better.
			$next = array( 'back' => 'back_on', 'back_on' => 'back_set', 'back_set' => 'back_test', 'back_test' => 'back_end' );
			return self::$s['stage'] = isset( $next[ $stage ] ) ? $next[ $stage ] : 'back_end'; // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments
		}
		return self::$s['stage'] = 'look' === $stage || 'files' === $stage ? 'nothing' : 'back'; // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments
	}

	/**
	 * Test the pages, as far as the time goes.
	 *
	 * @param array|null $was Before. Null = find it out.
	 * @return array|string|null See GuardNgin_Page_Test::go().
	 */
	private static function test( $was ) {
		self::$s['test'] = self::$s['test'] ? self::$s['test'] : GuardNgin_Page_Test::start( $was );
		$r               = GuardNgin_Page_Test::go( self::$s['test'] );
		if ( null === $r && self::$s['test']['no'] && ! self::is_mute() ) {
			// The server is busy, or a file is made in this moment.
			self::pause( 5 );
		}
		return $r;
	}

	/**
	 * Wait. The tests have their own clock.
	 *
	 * @param float $seconds Seconds.
	 */
	private static function pause( $seconds ) {
		GuardNgin_Rules::$clock ? call_user_func( GuardNgin_Rules::$clock[1], $seconds ) : usleep( (int) ( 1000000 * $seconds ) );
	}

	/**
	 * Is this plugin active? The database knows it best: WordPress can remember an older list.
	 *
	 * @param string $file Plugin.
	 * @return bool
	 */
	private static function on( $file ) {
		return GuardNgin_Plugin_List::has( $file ) ?? GuardNgin_Tools::active( $file );
	}

	/**
	 * Switch one plugin on or off, and look in the database whether it is so. When another request has written its older list over it, it
	 * is done again. WordPress alone would believe that all is well.
	 *
	 * @param string   $file   Plugin.
	 * @param bool     $on     Is it on after that?
	 * @param callable $do     See GuardNgin_Plugin_List::change().
	 * @param bool     $anyway See there.
	 * @return array stop, r: see there. ok = it is so in the database.
	 */
	private static function change( $file, $on, $do, $anyway = false ) {
		$n = 0;
		do {
			$is       = GuardNgin_Plugin_List::change( $do, $anyway );
			$is['ok'] = GuardNgin_Plugin_List::has( $file ) === $on;
		} while ( ! $is['ok'] && ! $is['stop'] && ! is_wp_error( $is['r'] ) && ++$n < self::TRIES );
		return $is;
	}

	/** Functions of wp-admin that the plugins need when they are switched on or off. */
	private static function admin() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	/**
	 * What are the pages now, and what must GuardNgin know about the old plugins? They are loaded here.
	 *
	 * @return string|null
	 */
	private static function do_look() {
		$no = self::no( self::$s['old'] );
		if ( $no ) {
			return self::bad( $no[0] );
		}
		$is = self::test( null );
		if ( ! is_array( $is ) ) {
			return null === $is ? null : self::bad( $is );
		}
		$never = array();
		foreach ( self::$s['old'] as $file ) {
			$one                        = GuardNgin_Cache_Others::never( $file );
			$never                      = array_merge( $never, $one['rules'] );
			self::$s['odd']            += $one['odd'];
			self::$s['kept'][ $file ] = GuardNgin_Cache_Others::keep( $file );
		}
		self::$s['was']     = $is;
		self::$s['never']   = array_values( array_unique( $never ) );
		self::$s['no_file'] = ! GuardNgin_Htaccess::is_nginx() && null === GuardNgin_Htaccess::read( GuardNgin_Headers::file() );
		$config             = (string) GuardNgin_Htaccess::read( self::config() );
		self::$s['define']  = 1 === preg_match( '~' . self::DEFINE . 'true\s*\)~mi', $config );
		self::$s['rows']    = array_slice( self::rows( $config ), 1 );
		return 'off';
	}

	/**
	 * Switch the old plugins off, in their own way.
	 *
	 * @return string
	 */
	private static function do_off() {
		self::admin();
		self::$s['object'] && wp_cache_flush();
		foreach ( self::$s['old'] as $file ) {
			if ( ! self::on( $file ) ) {
				continue;
			}
			$is = self::rights(
				static function () use ( $file ) {
					return self::change(
						$file,
						false,
						static function () use ( $file ) {
							self::$s['off'][] = $file; // From here on it has to be switched on again, also when the list says that it is on.
							self::save();
							GuardNgin_Cache_Others::off( $file );
						}
					);
				}
			);
			if ( $is['stop'] ) {
				return self::bad( $is['stop'] );
			}
			if ( ! $is['ok'] ) {
				return self::bad( GuardNgin_Cache_Others::names( array( $file ) ) . ' could not be switched off.' );
			}
		}
		return 'clean';
	}

	/**
	 * A new request without the old plugins. Did they take their files and their lines with them?
	 *
	 * @return string|null
	 */
	private static function do_clean() {
		foreach ( self::$s['old'] as $file ) {
			if ( self::on( $file ) ) {
				return self::bad( 'Somebody switched ' . GuardNgin_Cache_Others::names( array( $file ) ) . ' on again in the meantime.' );
			}
		}
		foreach ( GuardNgin_Cache_Others::EARLY as $name ) {
			if ( in_array( GuardNgin_Cache_Others::owner( $name ), self::$s['old'], true ) ) {
				return self::bad( 'The old plugin could not take its file ' . $name . ' out of wp-content.' );
			}
		}
		$text = GuardNgin_Htaccess::is_nginx() ? null : GuardNgin_Htaccess::read( GuardNgin_Headers::file() );
		list( $new, $lines ) = GuardNgin_Cache_Others::without( (string) $text, self::$s['old'] );
		if ( ! $lines ) {
			return 'bare';
		}
		$r = self::write( $text, $new );
		if ( null === $r ) {
			return null;
		}
		if ( $r ) {
			return self::bad( 'The lines of the old plugin could not be taken out of the file .htaccess. ' . $r );
		}
		self::$s['lines'] .= $lines;
		return 'bare';
	}

	/**
	 * Write the .htaccess in the public folder. The old content comes back when the website is not as before.
	 *
	 * @param string|null $was Content.
	 * @param string      $new New content.
	 * @return string|null Empty = done, null = later, else a sentence.
	 */
	private static function write( $was, $new ) {
		$r = GuardNgin_Htaccess::timed(
			static function () use ( $was, $new ) {
				return GuardNgin_Htaccess::change( GuardNgin_Headers::file(), $was, $new, self::steady(), false );
			}
		);
		if ( '' === $r ) {
			return '';
		}
		if ( in_array( $r, array( 'busy', 'unsure', 'left' ), true ) && ++self::$s['n'] < 5 ) {
			return null;
		}
		$say = array( 'write' => 'WordPress may not change it.', 'error' => 'The website had an error then, so the old content is back.', 'left' => 'The old content could not be put back yet. GuardNgin tries it again.' );
		return isset( $say[ $r ] ) ? $say[ $r ] : 'The website gave no clear answer, so the old content is back.';
	}

	/**
	 * A test for a new .htaccess: does the home page stay good until a slow server surely follows the new file? Only this one page: a
	 * wrong line stops all of them, the next step tests every page, and a slow website has no time for more in one request.
	 *
	 * @return callable For GuardNgin_Htaccess::change().
	 */
	private static function steady() {
		$from  = GuardNgin_Htaccess::now();
		$last  = null;
		$title = isset( self::$s['was']['home']['title'] ) ? self::$s['was']['home']['title'] : null;
		$hops  = 0;
		return static function () use ( $from, &$last, &$hops, $title ) {
			if ( null !== $last ) {
				return $last; // It was good after all these seconds, and change() only asks once more.
			}
			$gone = GuardNgin_Htaccess::now() - $from;
			$end  = $gone > GuardNgin_Htaccess::SLOW - 4;
			if ( $end && $gone < GuardNgin_Htaccess::SLOW ) {
				self::pause( GuardNgin_Htaccess::SLOW - $gone );
			}
			// With a redirect in between, each of the two answers gets only half of the time that is left.
			$r = empty( self::$s['mute'] ) ? GuardNgin_Htaccess::ask( home_url( '/' ), $hops ) : self::short();
			if ( ! $hops && $r['code'] >= 300 && $r['code'] < 400 ) {
				$hops = 1;
				$r    = GuardNgin_Htaccess::ask( home_url( '/' ), 1 );
			}
			$is = 200 === $r['code'] && ( null === $title || crc32( preg_match( '~<title[^>]*>(.*?)</title>~is', $r['body'], $m ) ? trim( $m[1] ) : '' ) === $title );
			$is = $is ? true : ( $r['code'] >= 500 ? false : null );
			if ( $end && $is ) {
				$last = $is;
			}
			return $is;
		};
	}

	/**
	 * The website without any cache.
	 *
	 * @return string|null
	 */
	private static function do_bare() {
		$r = self::test( self::$s['was'] );
		if ( $r ) {
			return self::bad( 'Without the old plugin: ' . $r );
		}
		return null === $r ? null : ( self::$s['rocket'] ? 'set' : 'on' );
	}

	/**
	 * Switch WP Rocket on.
	 *
	 * @return string
	 */
	private static function do_on() {
		self::admin();
		self::$s['new'] = self::$s['new'] || ! get_option( 'wp_rocket_settings' );
		if ( ! self::on( GuardNgin_Cache_Others::ROCKET ) ) {
			$is = self::as_admin(
				static function () {
					return self::change(
						GuardNgin_Cache_Others::ROCKET,
						true,
						static function () {
							return activate_plugin( GuardNgin_Cache_Others::ROCKET );
						}
					);
				}
			);
			if ( $is['stop'] ) {
				return self::bad( $is['stop'] );
			}
			$r = $is['r'];
			if ( is_wp_error( $r ) || ! $is['ok'] ) {
				return self::bad( 'WP Rocket could not be switched on' . ( is_wp_error( $r ) ? ': ' . GuardNgin_Text::short( $r->get_error_message() ) : '.' ) );
			}
		}
		return 'set';
	}

	/**
	 * WP Rocket asks who does this, and the timer is nobody. Only for its own permission, and only for this piece of work: a person who
	 * may do it has clicked.
	 *
	 * @param callable $do Work.
	 * @return mixed
	 */
	private static function as_admin( $do ) {
		$may = static function ( $caps ) {
			$caps['rocket_manage_options'] = true;
			return $caps;
		};
		add_filter( 'user_has_cap', $may, 999 );
		try {
			return self::rights( $do );
		} finally {
			remove_filter( 'user_has_cap', $may, 999 );
		}
	}

	/**
	 * Cache plugins write wp-config.php with the usual rights of files. Stricter ones that it had stay.
	 *
	 * @param callable $do Work.
	 * @return mixed
	 */
	private static function rights( $do ) {
		clearstatcache(); // PHP 7.4 remembers the rights from before its own chmod().
		$rights = GuardNgin_Sight::ask( 'fileperms', self::config() );
		try {
			return $do();
		} finally {
			$rights && GuardNgin_Rights::config_back( $rights );
		}
	}

	/**
	 * WP Rocket is loaded now. What it only does when a person opens wp-admin: its first settings, and the line in wp-config.php. And
	 * the pages that the old plugin never saved.
	 *
	 * @return string|null
	 */
	private static function do_set() {
		if ( ! defined( 'WP_ROCKET_VERSION' ) || ! function_exists( 'get_rocket_option' ) ) {
			return ++self::$s['n'] < self::TRIES ? null : self::bad( 'WP Rocket is switched on, but it did not start.' );
		}
		self::admin();
		$bad = self::as_admin(
			static function () {
				$file = WP_PLUGIN_DIR . '/wp-rocket/inc/admin/upgrader.php';
				if ( ! get_rocket_option( 'version' ) && ! function_exists( 'rocket_upgrader' ) && GuardNgin_Sight::is_file( $file ) ) {
					require_once $file;
				}
				if ( ! get_rocket_option( 'version' ) && function_exists( 'rocket_upgrader' ) ) {
					rocket_upgrader();
				}
				$s = GuardNgin_Lock::fresh( 'wp_rocket_settings' );
				if ( ! is_array( $s ) || empty( $s['version'] ) ) {
					return 'WP Rocket did not write its first settings.';
				}
				if ( function_exists( 'rocket_valid_key' ) && ! rocket_valid_key() ) {
					return 'WP Rocket did not accept its licence.';
				}
				if ( ! ( defined( 'WP_CACHE' ) && WP_CACHE ) && class_exists( '\WP_Rocket\Engine\Cache\WPCache' ) && function_exists( 'rocket_direct_filesystem' ) ) {
					( new \WP_Rocket\Engine\Cache\WPCache( rocket_direct_filesystem() ) )->set_wp_cache_constant( true );
				}
				if ( GuardNgin_Cache_Others::ROCKET !== GuardNgin_Cache_Others::owner( 'advanced-cache.php' ) && function_exists( 'rocket_generate_advanced_cache_file' ) ) {
					// Both were active, and the old plugin had put its own file there.
					rocket_generate_advanced_cache_file();
				}
				if ( defined( 'WP_ROCKET_CACHE_PATH' ) && ! GuardNgin_Sight::is_dir( WP_ROCKET_CACHE_PATH ) && function_exists( 'rocket_init_cache_dir' ) ) {
					// Some old plugins delete the whole folder wp-content/cache when they are switched off. Without its own folder there WP Rocket
					// saves nothing, and makes it only when it is switched on itself.
					rocket_init_cache_dir();
				}
				return '';
			}
		);
		if ( $bad ) {
			return self::bad( $bad );
		}
		$s   = GuardNgin_Lock::fresh( 'wp_rocket_settings' );
		$has = isset( $s['cache_reject_uri'] ) ? array_filter( (array) $s['cache_reject_uri'] ) : array();
		$add = array_values( array_diff( self::$s['never'], $has ) );
		if ( $add ) {
			// The note first, for the way back.
			self::$s['added'] = array_values( array_unique( array_merge( self::$s['added'], $add ) ) );
			self::save();
			self::rules( array_merge( array_values( $has ), $add ) );
			self::live();
		} elseif ( function_exists( 'rocket_generate_config_file' ) ) {
			rocket_generate_config_file();
		}
		return GuardNgin_Htaccess::is_nginx() ? 'full' : 'try';
	}

	/**
	 * Tell WP Rocket which pages it never saves.
	 *
	 * @param string[] $rules All of them.
	 */
	private static function rules( $rules ) {
		$s                     = GuardNgin_Lock::fresh( 'wp_rocket_settings' );
		$s['cache_reject_uri'] = array_values( $rules );
		update_option( 'wp_rocket_settings', $s );
	}

	/** Make the file new that WP Rocket reads before WordPress is there. And nothing of these pages may be saved already. */
	private static function live() {
		function_exists( 'rocket_generate_config_file' ) && rocket_generate_config_file();
		function_exists( 'rocket_clean_domain' ) && rocket_clean_domain();
	}

	/**
	 * The lines that WP Rocket puts in .htaccess.
	 *
	 * @return string Empty = none.
	 */
	private static function rocket_lines() {
		$text = function_exists( 'get_rocket_htaccess_marker' ) ? trim( (string) get_rocket_htaccess_marker() ) : '';
		return '' === $text ? '' : "# BEGIN WP Rocket\n" . $text . "\n# END WP Rocket\n";
	}

	/**
	 * A .htaccess without the lines of WP Rocket.
	 *
	 * @param string $text Content.
	 * @return string
	 */
	private static function no_rocket( $text ) {
		return (string) preg_replace( self::BLOCK, '', $text );
	}

	/**
	 * Does the server accept them? In a folder of their own, where nothing can break.
	 *
	 * @return string|null
	 */
	private static function do_try() {
		self::admin();
		$lines = self::rocket_lines();
		if ( ! $lines ) {
			return 'full';
		}
		$is = GuardNgin_Htaccess::timed(
			static function () use ( $lines ) {
				return GuardNgin_Htaccess::try_lines(
					explode( "\n", $lines ),
					static function () {
						return true;
					}
				);
			}
		);
		if ( null === $is && ++self::$s['n'] < 4 ) {
			return null;
		}
		return $is ? 'lines' : self::bad( null === $is ? 'Nobody could say whether the server accepts the lines of WP Rocket in the file .htaccess.' : 'The server does not accept the lines of WP Rocket in the file .htaccess.' );
	}

	/**
	 * Put them in the .htaccess of the website.
	 *
	 * @return string|null
	 */
	private static function do_lines() {
		self::admin();
		$text  = GuardNgin_Htaccess::read( GuardNgin_Headers::file() );
		$lines = self::rocket_lines();
		if ( false === $text ) {
			return self::bad( 'PHP may not read the file .htaccess any more.' );
		}
		$new = $lines . ltrim( self::no_rocket( (string) $text ) );
		if ( (string) $text === $new ) {
			return 'full';
		}
		if ( self::$s['rocket'] && null === self::$s['block'] ) {
			// WP Rocket stays on after a way back, so nobody else brings its old lines back. The note first.
			self::$s['block'] = preg_match( self::BLOCK, (string) $text, $m ) ? $m[0] : '';
			self::save();
		}
		$r = self::write( $text, $new );
		if ( null === $r ) {
			return null;
		}
		return $r ? self::bad( 'The lines of WP Rocket could not be put in the file .htaccess. ' . $r ) : 'full';
	}

	/**
	 * The website with WP Rocket, and does it save pages?
	 *
	 * @return string|null
	 */
	private static function do_full() {
		if ( ! GuardNgin_Tools::rocket_works() || GuardNgin_Cache_Others::ROCKET !== GuardNgin_Cache_Others::owner( 'advanced-cache.php' ) ) {
			return ++self::$s['n'] < self::TRIES ? null : self::bad( 'WP Rocket is on, but its cache does not start.' );
		}
		$r = self::test( self::$s['was'] );
		if ( null === $r ) {
			return null;
		}
		if ( $r ) {
			return self::bad( 'With WP Rocket: ' . $r );
		}
		if ( ! self::has_saved() ) {
			self::$s['test'] = array();
			return ++self::$s['n'] < self::TRIES ? null : self::bad( 'WP Rocket is on, but it does not save any page.' );
		}
		return self::ON === self::$s['fix'] ? 'end' : 'tidy';
	}

	/**
	 * lane cache-only: what the old plugins have saved goes now. It is not needed for the way back: they make it again.
	 *
	 * @return string|null
	 */
	private static function do_tidy() {
		return GuardNgin_Cache_Only::tidy( self::$s['old'] ) || ++self::$s['n'] > 40 ? 'end' : null;
	}

	/**
	 * Has WP Rocket saved a page?
	 *
	 * @return bool
	 */
	private static function has_saved() {
		return (bool) GuardNgin_Sight::glob( WP_CONTENT_DIR . '/cache/wp-rocket/*/index*.html*' ) || (bool) GuardNgin_Sight::glob( WP_CONTENT_DIR . '/cache/wp-rocket/*/*/index*.html*' );
	}

	/** Done. */
	private static function do_end() {
		$s     = self::$s;
		$name  = GuardNgin_Cache_Others::names( $s['old'] );
		$pages = count(
			array_filter(
				$s['was'],
				static function ( $one ) {
					return $one['good'] && empty( $one['door'] );
				}
			)
		);
		if ( self::ON === $s['fix'] ) {
			self::over( true, "WP Rocket is on again. GuardNgin tested $pages pages with their CSS and JavaScript files: they are as before." ); // lane back.
			return;
		}
		GuardNgin_Sealed::put( self::OLD, array_intersect_key( $s, array_flip( array( 'time', 'fix', 'old', 'rocket', 'kept', 'object', 'early', 'lines', 'block', 'added', 'new', 'no_file', 'define', 'rows' ) ) ) );
		$say = $s['rocket'] ? "$name is off, and WP Rocket does its work alone." : "$name is off, and WP Rocket works in its place.";
		$say .= " GuardNgin tested $pages pages with their CSS and JavaScript files: they are as before. What moves or opens in a browser it cannot see, so look at the website once.";
		if ( $s['added'] ) {
			$say .= ' Pages that were never saved are not saved now either.';
		}
		if ( $s['odd'] ) {
			$say .= ' Rules for pages that are never saved, which GuardNgin could not take over: ' . $s['odd'] . '. They are still in the settings of the old plugin.';
		}
		if ( $s['object'] ) {
			$say .= ' Its object cache is off too.';
		}
		$say .= " The files and the data of $name go next, with a copy. Undo works for " . self::DAYS . ' days.';
		if ( $s['new'] && class_exists( 'GuardNgin_Standard', false ) && is_callable( array( 'GuardNgin_Standard', 'agree' ) ) ) {
			// Nobody has ever set anything in this WP Rocket: the standard of GuardNgin holds from the start.
			GuardNgin_Standard::agree( 'rocket' );
		}
		self::over( true, $say );
	}

	/** It cannot be done here, and nothing was changed. */
	private static function do_nothing() {
		self::over( false, ( self::$s['undo'] ? 'Nothing was put back. ' : 'Nothing was changed. ' ) . self::$s['why'] );
	}

	// ---------------------------------------------------------------- The way back.

	/**
	 * Undo: the files and the data of the old plugins come back from their copies first. lane cache-only.
	 *
	 * @return string|null
	 */
	private static function do_files() {
		$why = GuardNgin_Cache_Only::bring( self::$s['old'] );
		if ( '' === $why ) {
			return 'before';
		}
		if ( null === $why && self::$s['time'] > time() - 6 * HOUR_IN_SECONDS ) {
			self::$wait = 20;
			return null;
		}
		return self::bad( null === $why ? 'The files of the old plugin did not come back from the copy.' : $why );
	}

	/**
	 * Undo: what are the pages now?
	 *
	 * @return string|null
	 */
	private static function do_before() {
		$is = self::test( null );
		if ( null === $is ) {
			return null;
		}
		// When the home page is not good now, that can be the reason for the Undo. It is only not compared then.
		self::$s['was'] = is_array( $is ) ? $is : array();
		return 'back';
	}

	/**
	 * WP Rocket off, when GuardNgin has switched it on.
	 *
	 * @return string
	 */
	private static function do_back() {
		self::admin();
		// Before it is switched off: when its settings are saved, WP Rocket writes its files again, also after that.
		$s = get_option( 'wp_rocket_settings' );
		if ( self::$s['added'] && ! empty( $s['cache_reject_uri'] ) ) {
			self::rules( array_diff( (array) $s['cache_reject_uri'], self::$s['added'] ) );
			self::$s['rocket'] && self::live();
		}
		if ( ! self::$s['rocket'] && self::on( GuardNgin_Cache_Others::ROCKET ) ) {
			// Else it can answer with a question for a person, and stop there.
			add_filter( 'rocket_prevent_deactivation', '__return_empty_array', 999 );
			if ( isset( self::$s['early']['advanced-cache.php'] ) ) {
				// The old plugin needs WP_CACHE in wp-config.php too, and some do not change a line with "false" of another plugin. So it
				// stays as it is.
				add_filter(
					'set_rocket_wp_cache_define',
					static function () {
						return 'true';
					},
					999
				);
			}
			$is = self::as_admin(
				static function () {
					return self::change(
						GuardNgin_Cache_Others::ROCKET,
						false,
						static function () {
							deactivate_plugins( GuardNgin_Cache_Others::ROCKET );
						},
						true
					);
				}
			);
			if ( ! $is['ok'] ) {
				self::$s['why']  = trim( self::$s['why'] . ' WP Rocket could not be switched off.' );
				self::$s['half'] = true;
			}
		}
		return 'back_on';
	}

	/**
	 * The old plugins on again. WP Rocket is not loaded any more.
	 *
	 * @return string
	 */
	private static function do_back_on() {
		self::admin();
		$file = WP_CONTENT_DIR . '/advanced-cache.php';
		if ( ! self::on( GuardNgin_Cache_Others::ROCKET ) && in_array( GuardNgin_Cache_Others::owner( 'advanced-cache.php' ), array( '', GuardNgin_Cache_Others::ROCKET ), true ) && GuardNgin_Sight::is_file( $file ) ) {
			// WP Rocket is off and leaves this file behind, empty. Some old plugins do not write their own one then.
			$text = GuardNgin_Htaccess::read( $file );
			if ( ! is_string( $text ) || ! GuardNgin_Htaccess::put( $file, null, $text ) ) {
				self::$s['why']  = trim( self::$s['why'] . ' The file advanced-cache.php of WP Rocket could not be deleted.' );
				self::$s['half'] = true;
			}
		}
		foreach ( self::$s['old'] as $file ) {
			if ( self::on( $file ) ) {
				if ( ! in_array( $file, self::$s['off'], true ) ) {
					continue;
				}
				// It was switched off and has taken its files away, but another request has written its older list back. Only when it is
				// not in the list, WordPress lets it do again what it does when it is switched on.
				self::change(
					$file,
					false,
					static function () use ( $file ) {
						GuardNgin_Watch::turns( $file, false ); // join 160: no hook says it.
						deactivate_plugins( $file, true );
					},
					true
				);
			}
			$is = self::rights(
				static function () use ( $file ) {
					return self::change(
						$file,
						true,
						static function () use ( $file ) {
							return activate_plugin( $file );
						},
						true
					);
				}
			);
			$r  = $is['r'];
			self::$s['off'] = array_values( array_diff( self::$s['off'], array( $file ) ) );
			self::save();
			if ( is_wp_error( $r ) || ! $is['ok'] ) {
				self::$s['why'] = trim( self::$s['why'] . ' ' . GuardNgin_Cache_Others::names( array( $file ) ) . ' could not be switched on again' . ( is_wp_error( $r ) ? ': ' . GuardNgin_Text::short( $r->get_error_message() ) : '.' ) );
			}
		}
		return 'back_set';
	}

	/**
	 * They are loaded. What they do not know any more they get back.
	 *
	 * @return string|null
	 */
	private static function do_back_set() {
		self::admin();
		// What was saved in the meantime is old.
		wp_cache_flush();
		foreach ( array_intersect_key( self::$s['kept'], array_flip( self::$s['old'] ) ) as $file => $kept ) {
			$kept = array( 'on' => ! empty( $kept['on'] ) ); // lane cache-only: yes or no, and never a value that a plugin would write into its PHP file.
			if ( self::on( $file ) ) {
				self::rights(
					static function () use ( $file, $kept ) {
						GuardNgin_Cache_Others::give( $file, $kept );
					}
				);
			}
		}
		self::define_again();
		if ( ! GuardNgin_Htaccess::is_nginx() ) {
			$text = GuardNgin_Htaccess::read( GuardNgin_Headers::file() );
			$has  = GuardNgin_Cache_Others::without( (string) $text, self::$s['old'] );
			// WP Rocket takes its lines away when it is switched off, but not when it was not loaded then.
			$new = self::on( GuardNgin_Cache_Others::ROCKET ) ? (string) $text : self::no_rocket( (string) $text );
			// lane cache-only: only whole blocks of WP Rocket and of the old plugins, nothing else from the note.
			self::$s['block'] = is_string( self::$s['block'] ) && '' === trim( self::no_rocket( self::$s['block'] ) ) && ! self::runs( self::$s['block'] ) ? self::$s['block'] : null;
			self::$s['lines'] = is_string( self::$s['lines'] ) && '' === trim( GuardNgin_Cache_Others::without( self::$s['lines'], self::$s['old'] )[0] ) && ! self::runs( self::$s['lines'] ) ? self::$s['lines'] : '';
			if ( null !== self::$s['block'] && ( preg_match( self::BLOCK, $new, $m ) ? $m[0] : '' ) !== self::$s['block'] ) {
				$new = self::$s['block'] . self::no_rocket( $new );
			}
			$new = self::$s['lines'] && ! $has[1] ? self::$s['lines'] . "\n" . $new : $new;
			if ( false !== $text && $new !== (string) $text ) {
				$r = self::write( $text, $new );
				if ( '' !== $r && self::is_mute() && '' === GuardNgin_Htaccess::stuck_file() ) {
					// Nobody can test it. But with these lines the website worked before.
					$r = GuardNgin_Htaccess::put( GuardNgin_Headers::file(), $new, $text ) ? '' : 'WordPress may not change it.';
				}
				if ( null === $r ) {
					return null;
				}
				if ( $r ) {
					self::$s['why'] .= ' The file .htaccess could not be made as before. ' . $r;
					self::$s['half'] = true;
				}
			}
			// There was none before, and nothing is in it now. WordPress puts its two marks into a file that is there, also without lines.
			$now = self::$s['no_file'] ? GuardNgin_Htaccess::read( GuardNgin_Headers::file() ) : null;
			if ( is_string( $now ) && '' === trim( preg_replace( '~^# BEGIN WordPress\R(?:[ \t]*(?:#[^\r\n]*)?\R)*?# END WordPress[ \t]*(?:\R|\z)~m', '', $now ) ) ) {
				GuardNgin_Htaccess::put( GuardNgin_Headers::file(), null, $now );
			}
		}
		return 'back_test';
	}

	/**
	 * The lines of cache plugins in wp-config.php. For the note: no other line, because there are passwords in that file.
	 *
	 * @param string $text Content.
	 * @return array[] The other lines, the lines of cache plugins (so many lines come before it, so many without the empty ones, the line
	 *                 itself), and two sums of the others: exactly, and without the empty lines, because a plugin can leave one behind.
	 */
	private static function rows( $text ) {
		$rest = array();
		$mine = array();
		$full = array();
		foreach ( preg_split( '~(?<=\n)~', $text, -1, PREG_SPLIT_NO_EMPTY ) as $row ) {
			if ( preg_match( self::ROW, rtrim( $row, "\r\n" ) ) ) {
				$mine[] = array( count( $rest ), count( $full ), $row );
				continue;
			}
			$rest[] = $row;
			if ( '' !== trim( $row ) ) {
				$full[] = trim( $row );
			}
		}
		$keys = GuardNgin_Watch::keys();
		$keys = '' === $keys ? wp_salt() : $keys; // Some plugins change what wp_salt() gives every week.
		return array( $rest, $mine, array( hash_hmac( 'sha256', implode( '', $rest ), $keys ), hash_hmac( 'sha256', implode( "\n", $full ), $keys ) ) );
	}

	/**
	 * lane cache-only: may this line of the note come back into wp-config.php? WP Super Cache loads PHP files from WPCACHEHOME, so that can
	 * only be its own folder.
	 *
	 * @param string $row Line.
	 * @return bool
	 */
	public static function is_plain( $row ) {
		if ( ! preg_match( self::PLAIN, $row, $m ) ) {
			return false;
		}
		if ( 'WP_CACHE' === strtoupper( $m[2] ) ) {
			return '' !== $m[3];
		}
		$from = array( 'WP_CONTENT_DIR' => WP_CONTENT_DIR, 'WP_PLUGIN_DIR' => WP_PLUGIN_DIR, 'ABSPATH' => ABSPATH );
		$is   = isset( $m[6] ) ? ( '' === $m[4] ? '' : $from[ strtoupper( $m[4] ) ] ) . $m[6] : '';
		return rtrim( wp_normalize_path( $is ), '/' ) === wp_normalize_path( WP_PLUGIN_DIR . '/wp-super-cache' );
	}

	/**
	 * lane cache-only: would this block of .htaccess run something?
	 *
	 * @param string $text Lines.
	 * @return bool
	 */
	public static function runs( $text ) {
		return 1 === preg_match( self::RUNS, (string) preg_replace( '~\\\\[ \t]*\R~', '', $text ) ); // A backslash at the end of a line goes on in the next one.
	}

	/**
	 * The wp-config.php with these lines at the places that they had before.
	 *
	 * @param string $text Content.
	 * @return string|null Null = the other lines are not the same any more, so nobody knows the places.
	 */
	private static function rows_again( $text ) {
		list( $was, $sum )       = self::$s['rows'] + array( array(), array( '', '' ) );
		list( $rest, , $is_sum ) = self::rows( $text );
		if ( ! $was || $sum[1] !== $is_sum[1] ) {
			return null;
		}
		foreach ( $was as $one ) {
			if ( ! isset( $one[2] ) || ! self::is_plain( rtrim( $one[2], "\r\n" ) ) ) {
				return null; // lane cache-only
			}
		}
		$by  = $sum[0] === $is_sum[0] ? 0 : 1; // With other empty lines only the lines with something in them are counted.
		$new = '';
		$n   = 0;
		foreach ( array_merge( $rest, array( null ) ) as $row ) {
			$add = array();
			while ( $was && ( null === $row || $was[0][ $by ] <= $n ) ) {
				$add[] = array_shift( $was )[2];
			}
			$add[] = (string) $row;
			foreach ( array_filter( $add, 'strlen' ) as $one ) {
				$new .= ( '' === $new || "\n" === substr( $new, -1 ) ? '' : "\n" ) . $one; // The last line of a file can be without an end.
			}
			$n += $by && '' === trim( (string) $row ) ? 0 : 1;
		}
		return $new;
	}

	/**
	 * The wp-config.php with the line WP_CACHE, when it had one before.
	 *
	 * @param string $text Content.
	 * @return string
	 */
	private static function define_top( $text ) {
		$line = "define( 'WP_CACHE', true );";
		if ( ! self::$s['define'] ) {
			return $text;
		}
		if ( ! preg_match( '~' . self::DEFINE . '~mi', $text ) ) {
			return (string) preg_replace( '~<\?php[ \t]*(?:\R|(?=\S))~i', "<?php\n$line\n", $text, 1 );
		}
		return preg_match( '~' . self::DEFINE . 'true\s*\)~mi', $text ) ? $text : (string) preg_replace( '~' . self::DEFINE . '[^;\r\n]*;~mi', $line, $text, 1 );
	}

	/**
	 * Without the line WP_CACHE in wp-config.php the saved pages are not used. A plugin takes it out when it is switched off. When it is
	 * switched on again in the same request, it believes that the line is still there. And what a plugin puts in again comes to the top.
	 */
	private static function define_again() {
		if ( ( ! self::$s['define'] && empty( self::$s['rows'][0] ) ) || ! array_filter( self::$s['old'], array( __CLASS__, 'on' ) ) ) {
			return;
		}
		$text = GuardNgin_Htaccess::read( self::config() );
		$top  = self::define_top( (string) $text );
		$new  = self::rows_again( (string) $text ) ?? $top;
		// At another place the line does its work too, so that alone is no bad news.
		if ( ! $text || ! $new || ( $new !== $text && ! GuardNgin_Htaccess::put( self::config(), $new, $text ) && $top !== $text ) ) {
			self::$s['why']  = trim( self::$s['why'] . ' The line for the cache could not be put back in wp-config.php, so the cache does not work yet. Switch the cache plugin off and on under Plugins.' );
			self::$s['half'] = true;
		}
	}

	/**
	 * Is the website as before?
	 *
	 * @return string|null
	 */
	private static function do_back_test() {
		if ( self::$s['mute'] && self::still_mute() ) {
			return self::give_up();
		}
		$r = self::$s['was'] ? self::test( self::$s['was'] ) : '';
		if ( '' === $r ) {
			foreach ( self::$s['early'] as $name => $file ) {
				if ( self::on( $file ) && GuardNgin_Cache_Others::owner( $name ) !== $file ) {
					if ( ! empty( self::$s['kept'][ $file ]['on'] ) && empty( self::$s['kept'][ $file ]['twice'] ) ) {
						// lane cache-only: another request can have written the older settings of Hummingbird back. So it is told once more.
						self::$s['kept'][ $file ]['twice'] = true;
						return 'back_set';
					}
					$bad             = GuardNgin_Cache_Others::names( array( $file ) ) . ' did not write its file ' . $name . ' again, so its cache does not work yet. Switch it off and on under Plugins.';
					self::$s['why']  = trim( self::$s['why'] . ' ' . $bad );
					self::$s['half'] = true;
				}
			}
		}
		if ( $r ) {
			self::$s['half'] = true;
			return self::bad( 'After the way back: ' . $r . ' Look at the website now.' );
		}
		return null === $r ? null : 'back_end';
	}

	/** Back. */
	private static function do_back_end() {
		$s    = self::$s;
		if ( self::ON === $s['fix'] ) {
			self::over( false, 'WP Rocket stays off: ' . trim( $s['why'] ) . ( $s['half'] ? '' : ' The website is as before.' ) ); // lane back.
			return;
		}
		$name = GuardNgin_Cache_Others::names( $s['old'] );
		$on   = ! array_filter(
			$s['old'],
			static function ( $file ) {
				return ! self::on( $file );
			}
		);
		$as   = $on ? "$name is on again" . ( $s['rocket'] || self::on( GuardNgin_Cache_Others::ROCKET ) ? '' : ', and WP Rocket is off' ) . '.' : "$name is not on again.";
		if ( $s['undo'] ) {
			delete_option( self::OLD );
			self::over( $on && ! $s['why'], trim( "$as {$s['why']}" ) );
			return;
		}
		self::over( false, "$name stays: {$s['why']} $as" . ( $on && ! $s['half'] ? ' The website is as before.' : '' ) );
	}

	/**
	 * The end, one way or the other.
	 *
	 * @param bool   $ok  Is it as wanted?
	 * @param string $say For History.
	 */
	private static function over( $ok, $say ) {
		$s       = self::$s;
		self::$s = array( 'end' => time(), 'ok' => $ok, 'why' => $say, 'old' => $s['old'], 'fix' => $s['fix'], 'by' => $s['by'], 'undo' => $s['undo'], 'time' => $s['time'], 'stage' => 'over' ) + self::blank();
		$old     = $s['undo'] && ! $ok ? self::note() : array();
		if ( $old && self::can_undo( $old['time'] ) ) {
			// join 160. First the event: finish() would write into a line that is not undone that the change itself did not work.
			GuardNgin_Events::has( 'fix', $s['fix'], $say, $s['time'] ) || GuardNgin_Events::add( 'fix', $s['fix'], 'info', $say, array( 'ok' => false ) );
			GuardNgin_Fixes::not_back( $s['fix'], $old['time'] );
			self::on( GuardNgin_Cache_Others::ROCKET ) || GuardNgin_Return::save( 'rocket', array( 'on' => 0 ) );
			return;
		}
		// When PHP was killed after this and before the state was saved, the line is there already.
		GuardNgin_Events::has( 'fix', $s['fix'], $say, $s['time'] ) || GuardNgin_Fixes::finish( $s['fix'], $ok, $say );
		// lane back.
		if ( self::ON !== $s['fix'] ) {
			self::on( GuardNgin_Cache_Others::ROCKET ) || GuardNgin_Return::save( 'rocket', array( 'on' => 0 ) ); // GuardNgin itself has switched it off.
		} elseif ( $ok ) {
			GuardNgin_Return_Work::back( 'rocket' );
		} else {
			GuardNgin_Return_Work::failed( 'rocket', 'nothing' !== $s['stage'] ); // Else the website gave no answer before it, and it can be tried again.
		}
	}

	// ---------------------------------------------------------------- GuardNgin is switched off.

	/**
	 * GuardNgin is switched off, and nobody goes on with it. WordPress writes its list of plugins at the end of that, so the way back
	 * comes after it.
	 */
	public static function release() {
		wp_clear_scheduled_hook( self::HOOK );
		if ( ! self::is_open() ) {
			return;
		}
		self::$kick = false;
		register_shutdown_function( array( __CLASS__, 'leave' ) );
	}

	/**
	 * At the end of the request in which GuardNgin was switched off. Another request can be in the middle of a step: without a lock its lines
	 * for .htaccess would come after the way back, and stay.
	 */
	public static function leave() {
		if ( ! GuardNgin_Rules::$clock ) {
			// Nobody goes on with it after this request. So it needs all the time that the server gives.
			ignore_user_abort( true );
			function_exists( 'set_time_limit' ) && set_time_limit( 300 );
			function_exists( 'fastcgi_finish_request' ) && fastcgi_finish_request(); // The person does not wait for this.
		}
		$end = GuardNgin_Htaccess::now() + GuardNgin_Lock::SECONDS + 5; // The lock of a killed PHP is over then.
		do {
			$lock = GuardNgin_Lock::take();
		} while ( ! $lock && GuardNgin_Htaccess::now() < $end && null === self::pause( 0.5 ) );
		wp_cache_flush(); // The other request has changed the list of plugins.
		wp_clear_scheduled_hook( self::HOOK );
		self::$s = self::state( true );
		if ( self::$s && ! self::$s['end'] && self::is_known( self::$s ) ) {
			self::way_back();
		}
		GuardNgin_Lock::give( $lock );
	}

	/** The way back in one request, without the tests of the pages. */
	private static function way_back() {
		self::listen();
		if ( in_array( self::$s['stage'], array( 'tidy', 'end' ), true ) ) {
			// WP Rocket works, and that was tested. Only the last lines are missing, and the note for Undo.
			self::do_end();
			delete_option( self::STATE );
			return;
		}
		$undo = self::$s['undo'] && 'files' !== self::$s['stage'];
		if ( ! in_array( self::$s['stage'], array( 'look', 'files', 'nothing', 'over' ), true ) ) {
			foreach ( array( 'back', 'back_on', 'back_set' ) as $stage ) {
				try {
					self::$s['stage'] = $stage;
					self::$s['n']     = 9;
					call_user_func( array( __CLASS__, 'do_' . $stage ) );
				} catch ( Throwable $e ) {
					continue; // The next part can still help.
				}
			}
		}
		self::$s['stage'] = 'over';
		wp_clear_scheduled_hook( self::HOOK );
		delete_option( self::STATE );
		$undo && delete_option( self::OLD ); // Else the note is from an earlier change, and that one can still be taken back.
	}
}
