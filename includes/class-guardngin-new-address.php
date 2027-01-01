<?php
/**
 * The address of the website has changed: what others have saved must know it.
 *
 * - The ready sitemaps of Yoast SEO and Rank Math.
 * - WP Rocket. It shows "We detected that the website domain has changed" in wp-admin, until somebody presses its button or two weeks are
 *   over. The button makes its configuration new, and empties its saved pages, its reduced CSS, its performance hints and its saved fonts.
 *   GuardNgin does the same by itself, once for each change.
 *
 * Three things decide where this may run. All were read in WP Rocket 3.24.5:
 * - Most of its parts listen only in wp-admin. In a timed job only some of them would run. So GuardNgin calls wp-admin of its own website,
 *   and when that is closed, the next page of an administrator does it. Before that it looks whether every part is there.
 * - The configuration has COOKIEHASH in it, which WordPress reads once at the start of a request. So never in the request of the change.
 * - The message goes away by itself, and after a change on the command line it is not there yet. So GuardNgin has a note of its own.
 *
 * The message of WP Rocket is only taken away after all of it has run. When WP Rocket has other code, GuardNgin does nothing.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_New_Address
 */
class GuardNgin_New_Address {

	/**
	 * Option: home = the address now, old = the one before, time = of the change, own = GuardNgin changed it and has tested it,
	 * key = for the call to itself, asked = how many calls, tries = how often it began, done = empty while there is something to do.
	 */
	const OPTION = 'guardngin_new_address';

	/** Name of the timer, and of the call. */
	const HOOK = 'guardngin_new_address';

	/** lane 155. The key of the call comes in this header. */
	const KEY = 'X-GuardNgin-Key';

	/** The message of WP Rocket, and what it knows as the address. Both are in base64. */
	const MESSAGE = 'rocket_domain_changed';
	const KNOWN   = 'wp_rocket_last_base_url';

	/** So long an address must stay the same, when somebody else has changed it. */
	const WAIT = 10 * MINUTE_IN_SECONDS;

	/** Calls to the own website, and tries of the work itself. */
	const ASKS  = 5;
	const TRIES = 3;

	/** After this time nobody waits for it any more. WP Rocket takes its message away then too. */
	const LATE = 14 * DAY_IN_SECONDS;

	/** What must listen in WP Rocket: its configuration, its saved pages, its reduced CSS and its list of pages. */
	const PARTS = array(
		'rocket_domain_changed'         => array( 'regenerate_configs', 'clear_cache', 'maybe_clean_cache_domain_change' ),
		'rocket_domain_options_changed' => array( 'truncate_used_css', 'clear_and_preload' ),
	);

	/** GuardNgin itself does it at this moment. @var bool */
	private static $busy = false;

	/** Hooks. */
	public static function init() {
		$on = static function ( $hook, $do, $place = 10, $args = 1 ) {
			add_action( $hook, GuardNgin_Quiet::hook( array( __CLASS__, $do ) ), $place, $args );
		};
		$on( 'update_option_home', 'saved', PHP_INT_MAX, 2 );
		$on( 'set_transient_' . self::MESSAGE, 'told' );
		$on( 'rocket_domain_changed', 'pressed', PHP_INT_MAX );
		$on( self::HOOK, 'timer' );
		$on( 'admin_init', 'page', PHP_INT_MAX );
		foreach ( array( 'admin_post_', 'admin_post_nopriv_', 'wp_ajax_', 'wp_ajax_nopriv_' ) as $kind ) {
			$on( $kind . self::HOOK, 'called' );
		}
	}

	// ---------------------------------------------------------------- Who says that the address has changed?

	/**
	 * Somebody has saved another address.
	 *
	 * @param string $old Address of before.
	 * @param string $new New one.
	 */
	public static function saved( $old = '', $new = '' ) {
		// With WP_HOME in wp-config.php the one in the database counts for nobody.
		if ( is_string( $old ) && is_string( $new ) && trailingslashit( $new ) === self::home() ) {
			self::changed( $old );
		}
	}

	/**
	 * WP Rocket has seen another address.
	 *
	 * @param string $old The one of before, in base64.
	 */
	public static function told( $old = '' ) {
		$old  = is_string( $old ) ? (string) GuardNgin_Sight::ask( 'base64_decode', $old, true ) : '';
		$note = self::note();
		if ( ! preg_match( '~^https?://~i', $old ) ) {
			return;
		}
		if ( $note && 'yes' === $note['done'] && self::home() === $note['home'] && trailingslashit( $old ) === $note['old'] && $note['time'] > time() - self::LATE ) {
			delete_transient( self::MESSAGE ); // This change is done already, with every part.
			return;
		}
		self::changed( $old );
	}

	/**
	 * The address of the website is another one now.
	 *
	 * @param string $old Address of before.
	 * @param bool   $own Did GuardNgin change it, and test it?
	 */
	public static function changed( $old, $own = false ) {
		$new  = self::home();
		$old  = trailingslashit( $old );
		$note = self::note();
		$open = $note && '' === $note['done'];
		if ( $old === $new || is_multisite() || self::readonly() || ( $open && ! $own && $note['home'] === $new ) ) {
			return;
		}
		if ( $own && $note && ! $open && $note['home'] === $new ) {
			return; // GuardNgin took its change back before anything ran for it: saved() has just seen that.
		}
		if ( $open && ! $note['tries'] && $note['old'] === $new ) {
			self::keep( array( 'done' => 'back' ) + $note, $new ); // As it was before, and nothing has run in between.
			return;
		}
		self::keep( array( 'home' => $new, 'old' => $old, 'time' => round( microtime( true ), 3 ), 'own' => $own, 'key' => wp_generate_password( 20, false ), 'asked' => 0, 'tries' => 0, 'done' => '' ) );
		self::plan( $own ? MINUTE_IN_SECONDS : self::WAIT );
		if ( $own ) {
			// At once, but in a request of its own: this one still knows the old address.
			add_action(
				'shutdown',
				GuardNgin_Quiet::hook(
					static function () {
						self::call( 'admin-post.php', array( 'timeout' => 1, 'blocking' => false ) );
					}
				),
				PHP_INT_MAX
			);
		}
	}

	/**
	 * Every night and every hour: did the address change past WordPress, and is a message of WP Rocket there that nobody has seen come?
	 */
	public static function look() {
		if ( is_multisite() || self::readonly() ) {
			return;
		}
		$note = self::note();
		if ( ! $note ) {
			self::keep( array( 'home' => self::home(), 'old' => '', 'time' => time(), 'own' => false, 'key' => '', 'asked' => 0, 'tries' => 0, 'done' => 'first' ) );
		} elseif ( $note['home'] !== self::home() ) {
			self::changed( $note['home'] );
		}
		$old = get_transient( self::MESSAGE );
		if ( $old && ( ! $note || '' !== $note['done'] ) ) {
			// Not again when it did not work for this address. The message of WP Rocket stays then.
			( $note && in_array( $note['done'], array( 'no', 'other', 'late' ), true ) && $note['home'] === self::home() ) || self::told( $old );
		}
		$note = self::note();
		if ( '' === $note['done'] ) {
			$note['time'] < time() - self::LATE ? self::keep( array( 'done' => 'late' ) + $note ) : ( wp_next_scheduled( self::HOOK ) || self::plan( MINUTE_IN_SECONDS ) );
		}
	}

	/** Somebody has pressed the button of WP Rocket. Then there is nothing left to do. */
	public static function pressed() {
		$note = self::note();
		if ( ! self::$busy && $note && '' === $note['done'] && is_admin() && self::listens() ) {
			self::keep( array( 'done' => 'yes' ) + $note );
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	// ---------------------------------------------------------------- A request in which all of it can run.

	/** The timer: call wp-admin of the own website. */
	public static function timer() {
		$note = self::note();
		if ( ! $note || '' !== $note['done'] || self::readonly() ) {
			return;
		}
		$wait = $note['own'] ? 0 : (int) ceil( $note['time'] ) + self::WAIT - time();
		if ( $wait > 0 && $wait < 2 * self::WAIT ) { // More = the clock of the server was wrong.
			self::plan( $wait );
			return;
		}
		if ( $note['asked'] >= self::ASKS ) {
			return; // Nobody comes in there without a login. The next page of an administrator does it.
		}
		self::plan( 2 * MINUTE_IN_SECONDS ); // First the next one: whatever happens now, it goes on.
		guardngin_load_checks();
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			return; // Perhaps it is this very work. Else it would be done twice.
		}
		self::plan( self::WAIT );
		$note = self::note();
		$is   = $note && '' === $note['done'] && self::keep( array( 'asked' => $note['asked'] + 1 ) + $note );
		GuardNgin_Lock::give( $lock );
		if ( ! $is ) {
			return;
		}
		foreach ( array( 'admin-post.php', 'admin-ajax.php' ) as $file ) {
			$r = self::call( $file, array( 'timeout' => 20 ) );
			if ( false !== strpos( $r['body'], self::HOOK ) ) {
				break; // It was there, whatever it did.
			}
		}
		if ( '' !== self::note()['done'] ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Call the own website.
	 *
	 * @param string $file File of wp-admin that answers without a login.
	 * @param array  $args Of the request.
	 * @return array See GuardNgin_Tools::get().
	 */
	private static function call( $file, $args ) {
		guardngin_load_checks();
		// lane 155: the key in a header. The address of a request stands in the log of the server.
		return GuardNgin_Tools::get( admin_url( $file . '?action=' . self::HOOK ), $args + array( 'headers' => array( self::KEY => self::note()['key'] ) ) );
	}

	/** The call has come in. Only with the key, so nobody else can load the server with it. */
	public static function called() {
		$name = 'HTTP_' . strtoupper( str_replace( '-', '_', self::KEY ) );
		$key  = isset( $_SERVER[ $name ] ) && is_string( $_SERVER[ $name ] ) ? $_SERVER[ $name ] : ''; // phpcs:ignore WordPress.Security -- a key of its own, only compared.
		$note = self::note();
		$is   = $note && '' !== $note['key'] && hash_equals( $note['key'], $key );
		if ( $is ) {
			GuardNgin_Sight::ask( 'ignore_user_abort', true );
			GuardNgin_Quiet::run( array( __CLASS__, 'run' ) );
		}
		nocache_headers();
		wp_die( $is ? esc_html( self::HOOK ) : '', '', array( 'response' => $is ? 200 : 403 ) );
	}

	/** A page of an administrator. It comes before the message of WP Rocket is shown. */
	public static function page() {
		$all = wp_load_alloptions();
		if ( empty( $all[ self::OPTION ] ) || wp_doing_ajax() || wp_doing_cron() || ! isset( $_SERVER['REQUEST_METHOD'], $GLOBALS['pagenow'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] || 'admin-post.php' === $GLOBALS['pagenow'] || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$note = self::note();
		if ( $note && '' === $note['done'] && ( $note['own'] || $note['time'] <= time() - self::WAIT ) ) {
			self::run();
		}
	}

	// ---------------------------------------------------------------- The work.

	/** Sitemaps, then WP Rocket. Only in a request of wp-admin that began after the change. */
	public static function run() {
		$start = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : 0;
		guardngin_load_checks();
		$lock = is_admin() && ! self::readonly() ? GuardNgin_Lock::take() : '';
		if ( ! $lock ) {
			return; // Something else is at work. The timer comes again.
		}
		try {
			$note = self::note();
			if ( ! $note || '' !== $note['done'] || $note['home'] !== self::home() || $start <= $note['time'] || get_option( GuardNgin_Https::OPEN ) ) {
				return;
			}
			if ( $note['tries'] >= self::TRIES ) {
				self::end( $note, 'no' );
				return;
			}
			++$note['tries']; // Counted before it is done: else one that stops PHP would be tried for ever.
			if ( ! self::keep( $note ) ) {
				return;
			}
			GuardNgin_Sight::ask( 'set_time_limit', 60 ); // Some seconds of work, once.
			$map = GuardNgin_Https::new_sitemaps();
			$is  = self::rocket( $note );
			if ( 'no' !== $is || $note['tries'] >= self::TRIES ) {
				self::end( $note, $is, $map );
			}
		} finally {
			GuardNgin_Lock::give( $lock );
		}
	}

	/**
	 * The step of WP Rocket.
	 *
	 * @param array $note See OPTION.
	 * @return string yes, no = its file is not there after that, none = there is no WP Rocket, other = it has other code.
	 */
	private static function rocket( $note ) {
		if ( ! defined( 'WP_ROCKET_VERSION' ) ) {
			return 'none';
		}
		if ( ! defined( 'WP_ROCKET_CONFIG_PATH' ) || ! defined( 'COOKIEHASH' ) || ! self::listens() ) {
			return 'other';
		}
		$dir = trailingslashit( WP_ROCKET_CONFIG_PATH );
		// WP Rocket makes the folder when it is not there.
		if ( false === GuardNgin_Sight::ask( 'is_writable', GuardNgin_Sight::is_dir( $dir ) ? $dir : dirname( $dir ) ) ) {
			return 'no'; // It would empty everything and could not write the new file.
		}
		$was = array();
		foreach ( (array) GuardNgin_Sight::names( $dir ) as $name ) {
			$text = is_string( $name ) && '.php' === substr( $name, -4 ) ? GuardNgin_Sight::ask( 'file_get_contents', $dir . $name ) : '';
			if ( is_string( $text ) && '' !== $text ) {
				$was[ $name ] = $text;
			}
		}
		self::$busy = true;
		try {
			do_action( 'rocket_domain_changed', $note['home'], $note['old'] ); // phpcs:ignore WordPress.NamingConventions -- of WP Rocket.
		} finally {
			self::$busy = false;
		}
		$file = self::file();
		if ( false === strpos( (string) GuardNgin_Sight::ask( 'file_get_contents', $dir . $file ), "'" . COOKIEHASH . "'" ) ) {
			// WP Rocket deletes the files of other addresses. Without the new one the old ones are better than nothing.
			foreach ( $was as $name => $text ) {
				GuardNgin_Sight::is_file( $dir . $name ) || GuardNgin_Sight::ask( 'file_put_contents', $dir . $name, $text );
			}
			return 'no';
		}
		$code = GuardNgin_Sight::ask( 'base64_encode', $note['home'] );
		if ( is_string( $code ) && get_option( self::KNOWN, $code ) !== $code ) {
			update_option( self::KNOWN, $code, true ); // Else it finds the same change again on the next page of wp-admin.
		}
		delete_transient( self::MESSAGE );
		return 'yes';
	}

	/**
	 * Is every part of WP Rocket there that the button of its message needs?
	 *
	 * @return bool
	 */
	private static function listens() {
		foreach ( self::PARTS as $hook => $names ) {
			$all  = isset( $GLOBALS['wp_filter'][ $hook ] ) ? $GLOBALS['wp_filter'][ $hook ] : null;
			$here = array();
			foreach ( is_object( $all ) ? $all->callbacks : array() as $list ) {
				foreach ( $list as $one ) {
					if ( is_array( $one['function'] ) && is_object( $one['function'][0] ) && 0 === strpos( (string) GuardNgin_Sight::ask( 'get_class', $one['function'][0] ), 'WP_Rocket\\' ) ) {
						$here[] = $one['function'][1];
					}
				}
			}
			if ( array_diff( $names, $here ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Name of the configuration file for the present address.
	 *
	 * @return string
	 */
	private static function file() {
		$url = (array) wp_parse_url( untrailingslashit( home_url() ) );
		return strtolower( isset( $url['host'] ) ? $url['host'] : '' ) . ( empty( $url['path'] ) ? '' : str_replace( '/', '.', untrailingslashit( $url['path'] ) ) ) . '.php';
	}

	/**
	 * It is over. One line in History, when something was done that a person can notice.
	 *
	 * @param array  $note See OPTION.
	 * @param string $is   See rocket().
	 * @param bool   $map  Was there a sitemap?
	 */
	private static function end( $note, $is, $map = false ) {
		$now = self::note();
		if ( ! $now || $now['key'] !== $note['key'] || ! self::keep( array( 'done' => $is ) + $note ) ) {
			return; // The address has changed once more in the meantime. That is a work of its own.
		}
		wp_clear_scheduled_hook( self::HOOK );
		$from = 'The address of the website was ' . $note['old'] . ' before, and it is ' . $note['home'] . ' now. ';
		if ( 'yes' === $is ) {
			GuardNgin_Events::add( 'guard', 'new-address', 'info', 'WP Rocket knows the new address of the website now', array( 'what' => $from . 'GuardNgin did what the button "Regenerate WP Rocket configuration files now" does. Saved pages, reduced CSS and fonts come back by themselves in the next minutes.' . ( $map ? ' The sitemap is made new too.' : '' ) ) );
		} elseif ( 'no' === $is ) {
			GuardNgin_Events::add( 'guard', 'new-address-not', 'info', 'WP Rocket could not save the new address of the website', array( 'what' => $from . 'WP Rocket could not write its configuration file in wp-content/wp-rocket-config. Its message in wp-admin stays, and the website works.' ) );
		}
	}

	// ---------------------------------------------------------------- Small things.

	/**
	 * The address of the website, as WP Rocket writes it.
	 *
	 * @return string
	 */
	private static function home() {
		return trailingslashit( (string) get_option( 'home' ) );
	}

	/** May nothing be written? @return bool */
	private static function readonly() {
		return defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY;
	}

	/**
	 * The note, as it is now in the database.
	 *
	 * @return array|null
	 */
	private static function note() {
		guardngin_load_checks();
		$note = GuardNgin_Lock::fresh( self::OPTION );
		return is_array( $note ) && isset( $note['home'], $note['old'], $note['time'], $note['own'], $note['key'], $note['asked'], $note['tries'], $note['done'] ) ? $note : null;
	}

	/**
	 * Keep the note. It is loaded with every page only while there is something to do.
	 *
	 * @param array       $note See OPTION.
	 * @param string|null $home Another address.
	 * @return bool Is it there?
	 */
	private static function keep( $note, $home = null ) {
		$note['home'] = null === $home ? $note['home'] : $home;
		update_option( self::OPTION, $note, '' === $note['done'] );
		return self::note() == $note; // phpcs:ignore Universal.Operators.StrictComparisons -- the order of the keys does not count.
	}

	/**
	 * Plan the timer.
	 *
	 * @param int $seconds From now.
	 */
	private static function plan( $seconds ) {
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( time() + $seconds, self::HOOK );
	}
}
