<?php
/**
 * After an update of Elementor or WooCommerce the database needs a step of its own. GuardNgin does it while the website is still
 * closed for the update, see inside(): then files and database have the same way back. When it needs longer than a minute, both
 * plugins do it by themselves, in small pieces. Sometimes it stays unfinished: the timer of the website does not run, or somebody has
 * switched it off. Then GuardNgin does it, see run(), with copies of the tables: at night when its automatic updates are on and this is
 * no shop, else after a click.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Update_Steps
 */
class GuardNgin_Update_Steps {

	/** Plugins with such a step: file => name, constant with the version of the files, option with the version of the database. */
	const ALL = array(
		'elementor/elementor.php'         => array( 'Elementor', 'ELEMENTOR_VERSION', 'elementor_version' ),
		'elementor-pro/elementor-pro.php' => array( 'Elementor Pro', 'ELEMENTOR_PRO_VERSION', 'elementor_pro_version' ),
		'woocommerce/woocommerce.php'     => array( 'WooCommerce', 'WC_VERSION', 'woocommerce_db_version' ),
	);

	/** This one cannot be taken back: orders can come in meanwhile. After an update for a known hole a person starts it, lane 157. */
	const WOO = 'woocommerce/woocommerce.php';

	/** They get so long to do it themselves. */
	const WAIT = 2 * HOUR_IN_SECONDS;

	/** Tables of WordPress that such a step can change. */
	const TABLES = array( 'posts', 'postmeta', 'terms', 'termmeta', 'term_taxonomy', 'term_relationships', 'comments', 'commentmeta', 'usermeta' );

	/** The open update in which this request does the step. Empty = the step has a window of its own. @var string */
	private static $update = '';

	/**
	 * Steps that are not done.
	 *
	 * @return array File => title, version (of the files), is (of the database), late (had it enough time?), bad (why it did not work).
	 */
	public static function open() {
		$out = array();
		foreach ( self::ALL as $file => $x ) {
			$is = (string) GuardNgin_Lock::fresh( $x[2], '' );
			if ( ! GuardNgin_Window::is_on( $file ) || ! defined( $x[1] ) || '' === $is || ! self::needs( $file, $is ) ) {
				continue;
			}
			$to  = (string) constant( $x[1] );
			$bad = GuardNgin_Update::is_bad( 'step', $file, $to );
			// Since when is this version here? Its files say it, so nothing has to be written down for this.
			$out[ $file ] = array( 'title' => $x[0], 'version' => $to, 'is' => $is, 'late' => (int) @filemtime( WP_PLUGIN_DIR . '/' . $file ) < time() - self::WAIT || ( self::WOO === $file && GuardNgin_Update_Holes::all()['woo'] === $to ), 'bad' => $bad ? $bad['why'] . ( empty( $bad['slow'] ) || $bad['tries'] >= 99 ? '' : ', again after 7 days' /* join 1.7.0 */ ) : '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		return $out;
	}

	/**
	 * Is there a step for this plugin?
	 *
	 * @param string $file Plugin.
	 * @param string $is   Version of the database.
	 * @return bool
	 */
	private static function needs( $file, $is ) {
		if ( 'woocommerce/woocommerce.php' === $file ) {
			return is_callable( array( 'WC_Install', 'needs_db_update' ) ) && WC_Install::needs_db_update();
		}
		return version_compare( constant( self::ALL[ $file ][1] ), $is, '>' );
	}

	/**
	 * The step for this night.
	 *
	 * @return string File, empty = none.
	 */
	public static function next() {
		if ( ! GuardNgin_Update_Plan::is_on() || is_multisite() || GuardNgin_Update_Plan::is_shop() || '' !== GuardNgin_Update_Plan::site()['day'] || GuardNgin_Update_Plan::site()['slow'] ) { // slow: join 1.7.0.
			return '';
		}
		foreach ( self::open() as $file => $x ) {
			if ( $x['late'] && '' === $x['bad'] ) {
				return $file;
			}
		}
		return '';
	}

	/**
	 * Do the step with a way back: the tables are copied, the website is closed, tested, and gets its tables back when it does not work.
	 *
	 * @param string $file Plugin.
	 * @param string $by   night, person or command.
	 * @return array ok, message.
	 */
	public static function run( $file, $by ) {
		$open = self::open();
		$say  = static function ( $ok, $text ) {
			return array( 'ok' => $ok, 'message' => $text );
		};
		if ( ! isset( $open[ $file ] ) ) {
			return $say( true, 'The database step is done already.' );
		}
		$x      = $open[ $file ];
		$offer  = GuardNgin_Update::offer( 'plugin', $file );
		$why    = $offer ? GuardNgin_Update_Plan::blocked() : 'its folder is not there';
		$why    = '' === $why ? GuardNgin_Window::blocked( $offer['path'] ) : $why;
		$why    = '' === $why && GuardNgin_Breaks::is_lately() ? 'the website broke off by itself in the last half hour. Try it again in an hour' : $why; // join holes
		$tables = self::tables( $offer ? GuardNgin_Update_Data::of( $offer['path'] ) : array() );
		if ( '' === $why && array_sum( $tables ) > GuardNgin_Update_Data::LARGEST ) {
			$why = 'its tables have ' . GuardNgin_Tools::mb( array_sum( $tables ) ) . ', too much to copy them in one minute. It has to be done on the server, after a backup';
		}
		if ( '' !== $why ) {
			return $say( false, 'The database step of ' . $x['title'] . ' was not done: ' . $why . '.' );
		}
		if ( self::works( $file ) ) {
			return $say( false, 'The database step of ' . $x['title'] . ' was not done: the plugin works on it at this moment.' );
		}
		GuardNgin_Update_Parts::about( $offer['path'] );
		$urls   = GuardNgin_Update_Pages::pages();
		$before = array();
		try {
			foreach ( $urls as $name => $url ) {
				$r = GuardNgin_Update_Pages::look( $name, $url );
				if ( GuardNgin_Update_Pages::usable( $name, $r ) ) {
					$before[ $name ] = $r;
				}
			}
		} finally {
			GuardNgin_Update_Pages::logout();
		}
		if ( ! isset( $before['home'] ) ) {
			return $say( false, 'The database step of ' . $x['title'] . ' was not done: the server cannot open the home page now.' );
		}
		// It took some seconds to look at the pages. The copy must be from before the first change.
		if ( (string) GuardNgin_Lock::fresh( self::ALL[ $file ][2], '' ) !== $x['is'] || self::works( $file ) ) {
			return $say( false, 'The database step of ' . $x['title'] . ' was not done: the plugin works on it at this moment.' );
		}
		$why = GuardNgin_Window::open( array( 'kind' => 'step', 'title' => $x['title'], 'from' => $x['is'], 'to' => $x['version'], 'tables' => array_keys( $tables ), 'by' => $by, 'name' => $file ) + array_intersect_key( $offer, array_flip( array( 'path', 'main', 'active', 'network' ) ) ) );
		if ( '' !== $why ) {
			return $say( false, 'The database step of ' . $x['title'] . ' was not done: ' . $why . '.' );
		}
		$ok = false;
		try {
			$end = time() + GuardNgin_Window::LONG - GuardNgin_Window::REST - 60;
			$why = 'woocommerce/woocommerce.php' === $file ? self::woo( $end ) : self::elementor( $file, $end );
			GuardNgin_Window::step( 'installed' );
			$why = '' === $why && self::needs( $file, (string) GuardNgin_Lock::fresh( self::ALL[ $file ][2], '' ) ) ? 'the plugin did not finish it' : $why;
			$why = '' === $why ? GuardNgin_Window::judge( $before, $urls ) : $why;
			$ok  = '' === $why && GuardNgin_Window::keep();
		} catch ( Throwable $e ) {
			$why = 'it ended with an error: ' . GuardNgin_Text::short( $e->getMessage() );
		} finally {
			if ( ! $ok ) {
				$why = '' === $why ? 'the tests needed too long' : $why;
				GuardNgin_Window::back( $why );
			}
			GuardNgin_Update_Pages::logout();
		}
		return $ok ? $say( true, 'The database step of ' . $x['title'] . ' is done. ' . GuardNgin_Update_Parts::TOLD ) : $say( false, 'The database step of ' . $x['title'] . ' did not work: ' . $why . '. The database is as before.' );
	}

	/**
	 * Can the step of this plugin be done inside its update?
	 *
	 * @param array $x kind, name, active.
	 * @return bool
	 */
	public static function has( $x ) {
		return 'plugin' === $x['kind'] && $x['active'] && isset( self::ALL[ $x['name'] ] ) && ! is_multisite();
	}

	/**
	 * The step inside an open update, in the first request that loads the new version. GuardNgin_Window::work() has sent it and waits
	 * for the answer. Can this request not finish, it says so, and the tables are put back as they were before it.
	 *
	 * @param array $open    The open update.
	 * @param int   $seconds So long.
	 */
	public static function inside( $open, $seconds ) {
		ignore_user_abort( true );
		GuardNgin_Sight::can( 'set_time_limit' ) && @set_time_limit( $seconds + 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a hosting company can forbid it.
		$say = array( 'guardngin' => $open['id'], 'how' => 'later', 'why' => '' );
		// Held until this request is over, however it ends: before that nobody else puts the tables back.
		if ( GuardNgin_Guard::hold( 'data' ) ) {
			GuardNgin_Window::step( 'inside' );
			try {
				self::$update = $open['id'];
				$say['how']   = GuardNgin_Update_Rocket::is( $open ) ? GuardNgin_Update_Rocket::inside( $open ) : self::change( $open['name'], $open['to'], time() + $seconds ); // Rocket: lane 157.
			} catch ( Throwable $e ) {
				$say['how'] = 'error';
				$say['why'] = 'it ended with an error: ' . GuardNgin_Text::short( $e->getMessage() );
			}
			GuardNgin_Window::step( 'inside-end' );
		}
		while ( ob_get_level() && @ob_end_clean() ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- some cannot be ended.
			continue;
		}
		if ( ! headers_sent() ) {
			status_header( 200 );
			nocache_headers();
			header( 'Content-Type: application/json' );
		}
		echo wp_json_encode( $say );
		exit;
	}

	/**
	 * The work of inside().
	 *
	 * @param string $file Plugin.
	 * @param string $to   Its new version.
	 * @param int    $end  Time when it must stop.
	 * @return string done, none or later.
	 */
	private static function change( $file, $to, $end ) {
		$x  = self::ALL[ $file ];
		$is = (string) GuardNgin_Lock::fresh( $x[2], '' );
		if ( ! defined( $x[1] ) || (string) constant( $x[1] ) !== $to ) {
			return 'later'; // The new version is not loaded here.
		}
		if ( '' === $is || ! self::needs( $file, $is ) ) {
			return 'none';
		}
		$why = 'woocommerce/woocommerce.php' === $file ? self::woo( $end ) : self::elementor( $file, $end );
		return '' === $why && ! self::needs( $file, (string) GuardNgin_Lock::fresh( $x[2], '' ) ) ? 'done' : 'later';
	}

	/**
	 * Between two parts of the work: is the time over, or was the update taken back meanwhile?
	 *
	 * @param int $end Time when it must stop.
	 * @return bool
	 */
	private static function over( $end ) {
		GuardNgin_Window::step( 'part' );
		if ( '' !== self::$update ) {
			$open = GuardNgin_Guard::read( 'open' );
			if ( ! $open || $open['id'] !== self::$update ) {
				return true;
			}
		}
		return time() > $end;
	}

	/**
	 * Does the plugin itself change its data at this moment?
	 *
	 * @param string $file Plugin.
	 * @return bool
	 */
	public static function works( $file ) {
		if ( isset( GuardNgin_Way_Home::WORK[ $file ] ) ) {
			$name = 'elementor_' . get_current_blog_id() . '_' . GuardNgin_Way_Home::WORK[ $file ] . '_process_lock';
			if ( wp_using_ext_object_cache() || is_multisite() ) {
				return (bool) get_site_transient( $name );
			}
			// A process that was killed leaves its lock: only its time counts.
			return (int) GuardNgin_Lock::fresh( '_site_transient_timeout_' . $name, 0 ) > time();
		}
		return function_exists( 'as_get_scheduled_actions' ) && (bool) as_get_scheduled_actions( array( 'group' => 'woocommerce-db-updates', 'status' => 'in-progress', 'per_page' => 1 ), 'ids' );
	}

	/**
	 * Tables that are copied: its own ones, and the ones of WordPress that it can change.
	 *
	 * @param array $out Its own ones: name => bytes.
	 * @return array Name => bytes.
	 */
	public static function tables( $out ) {
		global $wpdb;
		foreach ( (array) $wpdb->get_results( 'SHOW TABLE STATUS', ARRAY_A ) as $row ) {
			foreach ( self::TABLES as $name ) {
				if ( isset( $wpdb->$name ) && $wpdb->$name === $row['Name'] ) {
					$out[ $row['Name'] ] = (int) $row['Data_length'] + (int) $row['Index_length'];
				}
			}
		}
		return $out;
	}

	/**
	 * WooCommerce, as its own command for the command line does it.
	 *
	 * @param int $end Time when it must stop.
	 * @return string Reason why it did not work.
	 */
	private static function woo( $end ) {
		include_once WC_ABSPATH . 'includes/class-wc-install.php';
		include_once WC_ABSPATH . 'includes/wc-update-functions.php';
		$is = get_option( 'woocommerce_db_version' );
		foreach ( WC_Install::get_db_update_callbacks() as $version => $all ) {
			foreach ( version_compare( $is, $version, '<' ) ? $all : array() as $do ) {
				do {
					if ( self::over( $end ) ) {
						return 'there is too much to change for one night';
					}
					$more = is_callable( $do ) && call_user_func( $do );
				} while ( $more );
			}
		}
		WC_Install::update_db_version();
		is_callable( array( 'WC_Install', 'remove_update_db_notice' ) ) && WC_Install::remove_update_db_notice();
		// What it had planned for its timer is done now.
		function_exists( 'as_unschedule_all_actions' ) && as_unschedule_all_actions( '', array(), 'woocommerce-db-updates' );
		return '';
	}

	/**
	 * Elementor, as its own command for the command line does it.
	 *
	 * @param string $file Plugin.
	 * @param int    $end  Time when it must stop.
	 * @return string Reason why it did not work.
	 */
	private static function elementor( $file, $end ) {
		$class = 'elementor/elementor.php' === $file ? '\Elementor\Core\Upgrade\Manager' : '\ElementorPro\Core\Upgrade\Manager';
		if ( ! class_exists( $class ) ) {
			return 'this version of the plugin does it in another way';
		}
		$manager = new $class();
		$updater = $manager->get_task_runner();
		if ( $updater->is_process_locked() ) {
			return 'the plugin works on it at this moment';
		}
		$manager->on_runner_start();
		foreach ( $manager->get_upgrade_callbacks() as $do ) {
			// Each part says how many pages it has done, and gives itself back until nothing is left.
			$item = array( 'callback' => $do );
			do {
				if ( self::over( $end ) ) {
					return 'there is too much to change for one night';
				}
				$item = self::part( $updater, $item );
			} while ( $item );
		}
		// What it had planned for its timer is done now.
		for ( $n = 0; $n < 20 && $updater->is_running(); $n++ ) {
			$updater->cancel_process();
		}
		$manager->on_runner_complete( true );
		return '';
	}

	/**
	 * One part of the work of Elementor.
	 *
	 * @param object $updater Its worker.
	 * @param array  $item    What to do.
	 * @return array|false What is left of it.
	 */
	private static function part( $updater, $item ) {
		$do = new ReflectionMethod( $updater, 'task' );
		PHP_VERSION_ID < 80100 && $do->setAccessible( true );
		return $do->invoke( $updater, $item );
	}
}
