<?php
/**
 * Every update of WordPress, a plugin or a theme: name, from which version, to which version, when, who, and if it worked.
 *
 * The version of before is written down before the files change, so nothing is lost when PHP stops half-way. An update
 * that does not go through WordPress (hosting panel, file manager) is found in the next round, by comparing versions.
 *
 * Loaded on every request, because an update can start anywhere. It only does something when one starts.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Record
 */
class GuardNgin_Record {

	/** Option: updates that have started and are not finished. */
	const OPEN = 'guardngin_updating';

	/** Option: versions of the last look. */
	const SEEN = 'guardngin_versions';

	/** An unfinished update is left alone for this long: it can still be working. */
	const BUSY = HOUR_IN_SECONDS;

	/**
	 * Updates that this request has started: key => record.
	 *
	 * @var array
	 */
	private static $mine = array();

	/**
	 * The automatic updates are running. They test the website afterwards and can put the old version back.
	 *
	 * @var bool
	 */
	private static $auto = false;

	/**
	 * A zip replaces something that is there already, and what that is.
	 *
	 * @var bool|string
	 */
	private static $replace = false;

	/**
	 * The upgrader of this request, for the reason when a download did not work.
	 *
	 * @var object|null
	 */
	private static $upgrader = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'pre_auto_update', GuardNgin_Quiet::hook( array( __CLASS__, 'automatic' ) ) );
		add_filter( 'upgrader_package_options', GuardNgin_Quiet::hook( array( __CLASS__, 'start' ) ), PHP_INT_MAX );
		add_filter( 'upgrader_pre_download', GuardNgin_Quiet::hook( array( __CLASS__, 'start_core' ) ), PHP_INT_MAX, 3 );
		add_filter( 'upgrader_source_selection', GuardNgin_Quiet::hook( array( __CLASS__, 'start_zip' ) ), PHP_INT_MAX, 4 );
		add_filter( 'upgrader_install_package_result', GuardNgin_Quiet::hook( array( __CLASS__, 'result' ) ), PHP_INT_MAX, 2 );
		add_action( '_core_updated_successfully', GuardNgin_Quiet::hook( array( __CLASS__, 'core_done' ) ) );
		add_action( 'automatic_updates_complete', GuardNgin_Quiet::hook( array( __CLASS__, 'automatic_done' ) ), 5 );
	}

	/**
	 * An automatic update starts.
	 */
	public static function automatic() {
		self::$auto = true;
	}

	/**
	 * A plugin or theme is updated: by hand, by itself, or by a tool that uses WordPress for it.
	 *
	 * @param array $options Options of the upgrader.
	 * @return array Not changed.
	 */
	public static function start( $options ) {
		$x             = isset( $options['hook_extra'] ) && is_array( $options['hook_extra'] ) ? $options['hook_extra'] : array();
		self::$replace = false;
		foreach ( array( 'plugin', 'theme' ) as $kind ) {
			if ( isset( $x[ $kind ] ) && is_string( $x[ $kind ] ) ) {
				$offers = get_site_transient( 'update_' . $kind . 's' );
				$offer  = isset( $offers->response[ $x[ $kind ] ] ) ? (array) $offers->response[ $x[ $kind ] ] : array();
				self::open( $kind . ':' . $x[ $kind ], isset( $offer['new_version'] ) ? (string) $offer['new_version'] : '' );
			} elseif ( isset( $x['type'], $x['action'] ) && $kind === $x['type'] && 'install' === $x['action'] && ! empty( $options['clear_destination'] ) ) {
				self::$replace = $kind;
			}
		}
		return $options;
	}

	/**
	 * WordPress itself is updated. This is the first thing that happens then.
	 *
	 * @param mixed  $reply    Answer of others.
	 * @param string $package  Address of the zip.
	 * @param object $upgrader Upgrader.
	 * @return mixed Not changed.
	 */
	public static function start_core( $reply, $package = '', $upgrader = null ) {
		if ( ! $upgrader instanceof Language_Pack_Upgrader ) {
			self::$upgrader = $upgrader; // Translations come after the plugin, in the same request.
		}
		if ( $upgrader instanceof Core_Upgrader ) {
			// When it goes wrong, WordPress downloads the old version again. That is still the same update.
			isset( self::$mine['core:'] ) || self::open( 'core:', preg_match( '~wordpress-(\d+(?:\.\d+)+)~', (string) $package, $m ) ? $m[1] : '' );
		}
		return $reply;
	}

	/**
	 * Somebody uploaded a zip over a plugin or theme that is there already.
	 *
	 * @param mixed  $source   Unpacked folder.
	 * @param string $remote   Not used.
	 * @param object $upgrader Upgrader, knows the new version.
	 * @param array  $extra    Not used.
	 * @return mixed Not changed.
	 */
	public static function start_zip( $source, $remote = '', $upgrader = null, $extra = array() ) {
		$kind = self::$replace;
		if ( ! $kind || ! is_string( $source ) ) {
			return $source;
		}
		$folder = basename( $source );
		$data   = 'plugin' === $kind ? 'new_plugin_data' : 'new_theme_data';
		$to     = isset( $upgrader->{$data}['Version'] ) ? (string) $upgrader->{$data}['Version'] : '';
		foreach ( array_keys( self::versions() ) as $key ) {
			if ( ( 'plugin' === $kind && 0 === strpos( $key, 'plugin:' . $folder . '/' ) ) || $key === 'theme:' . $folder ) {
				self::$replace = $key;
				self::open( $key, $to );
				break;
			}
		}
		return $source;
	}

	/**
	 * The files of one plugin or theme are in place, or not.
	 *
	 * @param mixed $result Result.
	 * @param array $extra  What it was.
	 * @return mixed Not changed.
	 */
	public static function result( $result, $extra = array() ) {
		$key = is_string( self::$replace ) ? self::$replace : '';
		foreach ( array( 'plugin', 'theme' ) as $kind ) {
			$key = isset( $extra[ $kind ] ) && is_string( $extra[ $kind ] ) ? $kind . ':' . $extra[ $kind ] : $key;
		}
		if ( is_wp_error( $result ) ) {
			self::failed( $key, $result );
		} elseif ( ! self::$auto ) {
			self::close( $key, true );
		}
		return $result;
	}

	/**
	 * WordPress itself is updated.
	 */
	public static function core_done() {
		self::$auto || self::close( 'core:', true );
	}

	/**
	 * All automatic updates are done and tested.
	 *
	 * @param array $results Kind => results.
	 */
	public static function automatic_done( $results ) {
		foreach ( array( 'core', 'plugin', 'theme' ) as $kind ) {
			foreach ( isset( $results[ $kind ] ) ? (array) $results[ $kind ] : array() as $one ) {
				$key = $kind . ':' . ( 'core' !== $kind && isset( $one->item->$kind ) ? $one->item->$kind : '' );
				if ( ! empty( $one->result ) && ! is_wp_error( $one->result ) ) {
					self::close( $key, true );
				} else {
					self::failed( $key, isset( $one->result ) ? $one->result : null );
				}
			}
		}
		self::$auto = false;
	}

	/**
	 * It did not work. The event comes at the end of the request, because WordPress first puts the old files back.
	 *
	 * @param string $key   Kind and file.
	 * @param mixed  $error WP_Error, or nothing.
	 */
	private static function failed( $key, $error ) {
		if ( isset( self::$mine[ $key ] ) ) {
			self::$mine[ $key ]['failed'] = is_wp_error( $error ) ? GuardNgin_Text::short( $error->get_error_message() ) : '';
		}
	}

	/**
	 * End of the request: updates that failed, also those that did not get far, such as a download that did not work.
	 */
	public static function shutdown() {
		$skin = isset( self::$upgrader->skin ) ? self::$upgrader->skin : null;
		$why  = is_object( $skin ) && method_exists( $skin, 'get_errors' ) ? $skin->get_errors() : null;
		foreach ( self::$mine as $key => $x ) {
			$text = ! empty( $x['failed'] ) ? $x['failed'] : ( is_wp_error( $why ) ? GuardNgin_Text::short( $why->get_error_message() ) : '' );
			self::close( $key, ! isset( $x['failed'] ) && self::version( $key ) !== $x['from'], $text );
		}
	}

	/**
	 * Write down that an update starts, with the version of now.
	 *
	 * @param string $key Kind and file.
	 * @param string $to  New version, when it is known.
	 */
	private static function open( $key, $to ) {
		$from = self::version( $key );
		if ( '' === $from || self::readonly() ) {
			return;
		}
		if ( class_exists( 'GuardNgin_Update', false ) && $key === GuardNgin_Update::$now ) {
			return; // lane 157: an update with a way back writes its own line, with its end.
		}
		if ( ! self::$mine ) {
			// After WordPress has put a broken plugin back (10), before it throws the copy away (100).
			add_action( 'shutdown', GuardNgin_Quiet::hook( array( __CLASS__, 'shutdown' ) ), 50 );
		}
		$person             = function_exists( 'is_user_logged_in' ) && is_user_logged_in() ? (string) wp_get_current_user()->user_login : '';
		self::$mine[ $key ] = array(
			'name' => self::name( $key ),
			'from' => $from,
			'to'   => $to,
			'time' => time(),
			'who'  => $person,
			'how'  => self::ours() ? 'guardngin' : ( self::$auto ? 'auto' : ( $person ? 'person' : 'tool' ) ),
		);
		$all         = self::read( self::OPEN );
		$all[ $key ] = self::$mine[ $key ];
		update_option( self::OPEN, $all, false );
	}

	/**
	 * Is GuardNgin itself doing this? Only its own code can say so, see GuardNgin_Events::own().
	 *
	 * @return bool
	 */
	private static function ours() {
		return class_exists( 'GuardNgin_Events', false ) && method_exists( 'GuardNgin_Events', 'is_own' ) && GuardNgin_Events::is_own();
	}

	/**
	 * An update is over: one event.
	 *
	 * @param string $key Kind and file.
	 * @param bool   $ok  Did it work?
	 * @param string $why Reason when not.
	 */
	private static function close( $key, $ok, $why = '' ) {
		$all = self::read( self::OPEN );
		$x   = isset( self::$mine[ $key ] ) ? self::$mine[ $key ] : ( isset( $all[ $key ] ) ? $all[ $key ] : null );
		if ( ! $x ) {
			return;
		}
		unset( self::$mine[ $key ], $all[ $key ], $x['failed'] );
		update_option( self::OPEN, $all, false );
		$seen = self::read( self::SEEN );
		$key  = self::renamed( $key, $x['name'], $seen );
		$now  = self::version( $key );
		self::event( $key, $x, $now, $ok, $why );
		// The next round must not report it again.
		if ( $seen && '' !== $now ) {
			$seen[ $key ] = $now;
			update_option( self::SEEN, $seen, false );
		}
	}

	/**
	 * A new version can have another main file in the same folder.
	 *
	 * @param string $key  Kind and file.
	 * @param string $name Name of the plugin before.
	 * @param array  $seen Versions of the last look.
	 * @return string The key of now. The same one when nothing better is there.
	 */
	private static function renamed( $key, $name, $seen ) {
		$folder = 0 === strpos( $key, 'plugin:' ) ? dirname( substr( $key, 7 ) ) : '.';
		if ( '.' === $folder || is_file( self::file( $key ) ) ) {
			return $key;
		}
		$new = array();
		foreach ( array_filter( (array) GuardNgin_Sight::ask( 'glob', WP_PLUGIN_DIR . '/' . $folder . '/*.php' ) ) as $file ) {
			$one = 'plugin:' . $folder . '/' . basename( (string) $file );
			$is  = get_file_data( $file, array( 'n' => 'Plugin Name', 'v' => 'Version' ) );
			if ( ! $is['n'] || ! $is['v'] ) {
				continue;
			}
			if ( wp_strip_all_tags( $is['n'] ) === $name ) {
				return $one;
			}
			// A second plugin that was in this folder before is not the new main file.
			if ( ! isset( $seen[ $one ] ) ) {
				$new[] = $one;
			}
		}
		return 1 === count( $new ) ? $new[0] : $key;
	}

	/**
	 * The event.
	 *
	 * @param string $key Kind and file.
	 * @param array  $x   Record.
	 * @param string $now Version on the disk, empty = the files are gone or broken.
	 * @param bool   $ok  Did it work?
	 * @param string $why Reason when not.
	 */
	private static function event( $key, $x, $now, $ok, $why ) {
		if ( ! class_exists( 'GuardNgin_Events', false ) ) {
			return;
		}
		if ( ! $ok && '' !== $now && 'auto' === $x['how'] && 'plugin:' . GUARDNGIN_BASENAME === $key ) {
			// The point about GuardNgin itself says it, with the reason and what to do: GuardNgin_Updates::remember().
			return;
		}
		if ( '' === $now ) {
			$ok    = false;
			$title = 'Update of ' . $x['name'] . ' broke off: its files are missing or damaged';
		} elseif ( ! $ok ) {
			$title = 'Update failed: ' . $x['name'] . ( $now === $x['from'] ? ' stays at ' . $now : ' has version ' . $now . ' now' ) . ( $x['to'] && $x['to'] !== $now ? ', not ' . $x['to'] : '' );
		} elseif ( $now === $x['from'] ) {
			$title = 'Installed again: ' . $x['name'] . ' ' . $now;
		} else {
			$title = ( version_compare( $now, $x['from'], '<' ) ? 'Older version installed' : 'Updated' ) . ( 'outside' === $x['how'] ? ', not through WordPress: ' : ': ' ) . $x['name'] . ' ' . $x['from'] . ' > ' . $now;
		}
		// A person is in the event itself, because a title has no names of users.
		$by     = array( 'guardngin' => ', by GuardNgin', 'auto' => ', by WordPress itself' );
		$title .= isset( $by[ $x['how'] ] ) ? $by[ $x['how'] ] : '';
		if ( ! $ok && isset( $by[ $x['how'] ] ) ) {
			// WordPress tries again twice a day, such as for a paid plugin without a licence. Once a week is enough.
			foreach ( GuardNgin_Events::all( time() - WEEK_IN_SECONDS, 700 ) as $old ) {
				if ( 'update' === $old['type'] && 'todo' === $old['status'] && substr( $key, 0, 100 ) === $old['id'] && isset( $old['data']['to'], $old['data']['now'] ) && $x['to'] === $old['data']['to'] && $now === $old['data']['now'] ) {
					return;
				}
			}
		}
		GuardNgin_Events::add(
			'update',
			$key,
			$ok ? 'info' : 'todo',
			$title,
			array( 'now' => $now, 'ok' => $ok, 'why' => mb_substr( wp_strip_all_tags( $why ), 0, 300 ) ) + $x
		);
	}

	/**
	 * Part of every round: finish what broke off, and find versions that changed without WordPress.
	 */
	public static function look() {
		if ( self::readonly() || ( is_multisite() && ! is_main_site() ) || ! GuardNgin_Sight::can( ...GuardNgin_Sight::PLUGINS, ...GuardNgin_Sight::THEMES ) ) {
			return;
		}
		$busy = array();
		foreach ( self::read( self::OPEN ) as $key => $x ) {
			if ( $x['time'] > time() - self::BUSY ) {
				$busy[ $key ] = 1;
				continue;
			}
			$now = self::version( self::renamed( $key, $x['name'], self::read( self::SEEN ) ) );
			self::close( $key, '' !== $now && $now !== $x['from'], 'PHP stopped during the update' );
		}
		$seen = self::read( self::SEEN );
		$now  = self::versions();
		foreach ( array_diff_key( array_intersect_key( $now, $seen ), $busy ) as $key => $version ) {
			if ( $version !== $seen[ $key ] && '' !== $version ) {
				self::event( $key, array( 'name' => self::name( $key ), 'from' => $seen[ $key ], 'to' => $version, 'time' => time(), 'who' => '', 'how' => 'outside' ), $version, true, '' );
			}
		}
		// What is being updated at this moment keeps its old line. New and deleted plugins are the work of another part.
		$now = array_filter( array_merge( $now, array_intersect_key( $seen, $busy ) ), 'strlen' );
		if ( $now !== $seen ) {
			update_option( self::SEEN, $now, false );
		}
	}

	/**
	 * Versions of everything, from the disk.
	 *
	 * @return array Key => version.
	 */
	private static function versions() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$out = array( 'core:' => self::version( 'core:' ) );
		foreach ( array_keys( get_plugins() ) as $file ) {
			$out[ 'plugin:' . $file ] = self::version( 'plugin:' . $file );
		}
		foreach ( array_keys( wp_get_themes() ) as $slug ) {
			$out[ 'theme:' . $slug ] = self::version( 'theme:' . $slug );
		}
		return $out;
	}

	/**
	 * The file with the version in it.
	 *
	 * @param string $key Kind and file.
	 * @return string Path.
	 */
	private static function file( $key ) {
		list( $kind, $what ) = explode( ':', $key, 2 );
		if ( 'core' === $kind ) {
			return ABSPATH . WPINC . '/version.php';
		}
		return 'plugin' === $kind ? WP_PLUGIN_DIR . '/' . $what : get_theme_root( $what ) . '/' . $what . '/style.css';
	}

	/**
	 * Version on the disk now. Not from the memory of WordPress, which still has the old one during an update.
	 *
	 * @param string $key Kind and file.
	 * @return string Empty = no such file, or no version in it.
	 */
	private static function version( $key ) {
		$file = self::file( $key );
		clearstatcache( true, $file );
		if ( ! is_file( $file ) || ! GuardNgin_Sight::ask( 'is_readable', $file ) ) {
			return '';
		}
		if ( 'core:' === $key ) {
			return preg_match( '~^\s*\$wp_version\s*=\s*[\'"]([^\'"]+)[\'"]~m', (string) GuardNgin_Sight::ask( 'file_get_contents', $file ), $m ) ? $m[1] : '';
		}
		return (string) get_file_data( $file, array( 'v' => 'Version' ) )['v'];
	}

	/**
	 * Name for people.
	 *
	 * @param string $key Kind and file.
	 * @return string
	 */
	private static function name( $key ) {
		if ( 'core:' === $key ) {
			return 'WordPress';
		}
		$file = self::file( $key );
		$name = is_file( $file ) ? get_file_data( $file, array( 'n' => 0 === strpos( $key, 'theme:' ) ? 'Theme Name' : 'Plugin Name' ) )['n'] : '';
		return $name ? wp_strip_all_tags( $name ) : substr( $key, strpos( $key, ':' ) + 1 );
	}

	/**
	 * An option as it is in the database now.
	 *
	 * @param string $name Option.
	 * @return array
	 */
	private static function read( $name ) {
		$all = GuardNgin_Quiet::load( 'lock' ) ? GuardNgin_Lock::fresh( $name, array() ) : get_option( $name, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * May this run write anything?
	 *
	 * @return bool
	 */
	private static function readonly() {
		return defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY;
	}
}
