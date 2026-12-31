<?php
/**
 * Updates from the GitHub releases, through the normal WordPress update flow.
 *
 * GuardNgin always updates itself: there is no switch for it. Not all websites at the same moment, see due().
 *
 * Every release is signed. The key for signing is not on GitHub, so a stolen GitHub login is not enough to bring code
 * to the websites. The signature is for one zip and one version number.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

/**
 * Class GuardNgin_Updates
 */
class GuardNgin_Updates {

	const REPO_URL = 'https://github.com/innovative-hub-malaysia/guardngin/';

	/**
	 * Public key of the releases (Ed25519, base64). Made by bin/make-key.php. Empty = no updates at all.
	 */
	const PUBLIC_KEY = 'MKZAOxkaoIEmvlnHNmPo6AXb8LH+hJkvQHo0mKKNn7w=';

	/** Only the zip made by bin/build-release.sh, whatever else hangs on a release. */
	const ASSET = '/^guardngin-[\d.]+\.zip$/';

	/** Option: the last automatic update of this plugin that did not work. */
	const FAILED = 'guardngin_update_failed';

	/** Timed job that looks at the result in a new request, with the files that are on the server then. */
	const RESULT = 'guardngin_update_result';

	/** Days a failure is shown. WordPress tries twice a day, so an older one is over. */
	const SHOW = 14;

	/** Option: what is known about the newest version. version, seen, time, urgent, ok (last answer of GitHub). */
	const OFFER = 'guardngin_offer';

	/** Option: a version that did not work here and went out again. version, time, why. */
	const BAD = 'guardngin_bad_version';

	/** The websites are spread over this time. */
	const SPREAD = 2 * DAY_IN_SECONDS;

	/** No answer of GitHub, or a new version that waits: after this time a person must look. */
	const SILENT = 3 * DAY_IN_SECONDS;
	const BEHIND = 7 * DAY_IN_SECONDS;

	/**
	 * Why download() stopped. WordPress does not pass that on to the end of an automatic update.
	 *
	 * @var string
	 */
	private static $why = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'auto_plugin_update_send_email', array( __CLASS__, 'no_email' ), PHP_INT_MAX, 2 );
		add_filter( 'auto_theme_update_send_email', array( __CLASS__, 'no_email' ), PHP_INT_MAX, 2 );
		add_filter( 'auto_core_update_send_email', array( __CLASS__, 'no_core_email' ), PHP_INT_MAX, 2 );
		add_action( 'automatic_updates_complete', array( __CLASS__, 'remember' ) );
		add_action( self::RESULT, array( __CLASS__, 'tell' ) );
		add_action( 'guardngin_open_update', array( __CLASS__, 'resume' ) );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'download' ), PHP_INT_MAX, 4 );
		// The last one: no other plugin switches it off.
		add_filter( 'auto_update_plugin', array( __CLASS__, 'auto_update' ), PHP_INT_MAX, 2 );
		add_filter( 'plugin_auto_update_setting_html', array( __CLASS__, 'column' ), PHP_INT_MAX, 2 );
		add_filter( 'puc_request_update_result-guardngin', array( __CLASS__, 'answered' ) );
		if ( '' === static::PUBLIC_KEY ) {
			return;
		}
		require_once GUARDNGIN_DIR . 'lib/plugin-update-checker/plugin-update-checker.php';
		$checker = PucFactory::buildUpdateChecker( self::REPO_URL, GUARDNGIN_FILE, 'guardngin' );
		// The zip attached to the release, never GitHub's source archive (wrong folder name).
		$api = $checker->getVcsApi();
		$api->enableReleaseAssets( self::ASSET, $api::REQUIRE_RELEASE_ASSETS );
	}

	/**
	 * Download an update of this plugin and look at its signature, before WordPress unpacks it. Used for the automatic
	 * update, for a click, and for WP-CLI.
	 *
	 * @param bool|string|WP_Error $reply    Answer of another plugin: a file it has downloaded already.
	 * @param string               $package  Address of the zip.
	 * @param object               $upgrader Not used.
	 * @param array                $extra    What is updated.
	 * @return bool|string|WP_Error File, or the reason to stop.
	 */
	public static function download( $reply, $package, $upgrader = null, $extra = array() ) {
		if ( ! is_array( $extra ) || ! isset( $extra['plugin'] ) || GUARDNGIN_BASENAME !== $extra['plugin'] || is_wp_error( $reply ) ) {
			return $reply;
		}
		$offers  = get_site_transient( 'update_plugins' );
		$version = isset( $offers->response[ GUARDNGIN_BASENAME ]->new_version ) ? (string) $offers->response[ GUARDNGIN_BASENAME ]->new_version : '';
		if ( ! version_compare( $version, GUARDNGIN_VERSION, '>' ) ) {
			return self::refused( 'the offered version is not newer' );
		}
		$answer = wp_safe_remote_get( $package . '.sig', array( 'timeout' => 15, 'limit_response_size' => 1024 ) );
		if ( is_wp_error( $answer ) || 200 !== (int) wp_remote_retrieve_response_code( $answer ) ) {
			return self::refused( 'its signature is missing' );
		}
		$file = is_string( $reply ) && '' !== $reply ? $reply : download_url( $package, 300 );
		if ( is_wp_error( $file ) ) {
			self::$why = $file->get_error_message();
			return $file;
		}
		if ( ! static::signed( $file, $version, wp_remote_retrieve_body( $answer ) ) ) {
			wp_delete_file( $file );
			return self::refused( 'its signature is wrong' );
		}
		// The website still works with these files, so keep them until it works with the new ones.
		require_once GUARDNGIN_DIR . 'includes/class-guardngin-way-back.php';
		$no = GuardNgin_Way_Back::begin( $version );
		if ( $no && doing_action( 'wp_maybe_auto_update' ) ) {
			wp_delete_file( $file );
			return self::refused( 'no copy of this version could be made (' . $no . '), so there is no way back. Install it with a click and look at the website afterwards' );
		}
		if ( $no ) {
			// A person is there and sees what happens.
			GuardNgin_Events::add( 'update', 'updates-itself', 'info', 'GuardNgin ' . $version . ' is installed without a copy of the version before', array( 'why' => $no ) );
		}
		return $file;
	}

	/**
	 * An update that nobody has judged: its process was killed.
	 */
	public static function resume() {
		require_once GUARDNGIN_DIR . 'includes/class-guardngin-way-back.php';
		GuardNgin_Way_Back::resume();
	}

	/**
	 * Reason for WordPress to stop.
	 *
	 * @param string $why Reason.
	 * @return WP_Error
	 */
	private static function refused( $why ) {
		self::$why = $why;
		return new WP_Error( 'guardngin_signature', 'GuardNgin was not updated: ' . $why . '. Nothing changed on this website.' );
	}

	/**
	 * What is signed: the version and the fingerprint of the zip. With the version in it, an old zip cannot come back
	 * as a new one.
	 *
	 * @param string $file    Zip.
	 * @param string $version Version.
	 * @return string
	 */
	public static function message( $file, $version ) {
		return "guardngin release\n" . $version . "\n" . hash_file( 'sha256', $file );
	}

	/**
	 * What is signed in the file .info of a release. Another first line than message(), so one can never pass for the other.
	 *
	 * @param string $version Version.
	 * @param int    $time    Time of the release.
	 * @param int    $urgent  1 = every website at once.
	 * @return string
	 */
	public static function info_message( $version, $time, $urgent ) {
		return "guardngin info\n" . $version . "\n" . (int) $time . "\n" . (int) $urgent;
	}

	/**
	 * Is this text signed with our key?
	 *
	 * @param string $text      Text.
	 * @param string $signature Signature, base64.
	 * @return bool
	 */
	protected static function verified( $text, $signature ) {
		$key       = base64_decode( static::PUBLIC_KEY, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$signature = base64_decode( trim( (string) $signature ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( ! is_string( $key ) || 32 !== strlen( $key ) || ! is_string( $signature ) || 64 !== strlen( $signature ) ) {
			return false;
		}
		try {
			// WordPress brings this function when PHP does not have it.
			return true === sodium_crypto_sign_verify_detached( $signature, $text, $key );
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * Is this the zip of this version, signed with our key?
	 *
	 * @param string $file      Zip.
	 * @param string $version   Version.
	 * @param string $signature Signature, base64.
	 * @return bool
	 */
	public static function signed( $file, $version, $signature ) {
		return is_file( $file ) && static::verified( self::message( $file, $version ), $signature );
	}

	/**
	 * Is this the result of our own plugin?
	 *
	 * @param object $one Result of one automatic update.
	 * @return bool
	 */
	private static function is_us( $one ) {
		return isset( $one->item->plugin ) && GUARDNGIN_BASENAME === $one->item->plugin;
	}

	/**
	 * WordPress emails the administrator of the site, the client, about automatic updates. Not when all is well: History has
	 * them. An email about a failure stays, but only about the plugins and themes that failed, and never about GuardNgin.
	 *
	 * WordPress has one email for all of a kind, and this filter can only stop all of it. When GuardNgin or a good one is in
	 * the list, WordPress writes its email here, with the others.
	 *
	 * @param bool  $send    Answer of others.
	 * @param array $results Results of all plugins, or of all themes.
	 * @return bool
	 */
	public static function no_email( $send, $results = array() ) {
		$failed = array();
		foreach ( (array) $results as $one ) {
			if ( ! self::is_us( $one ) && ( ! isset( $one->result ) || true !== $one->result ) ) {
				$failed[] = $one;
			}
		}
		if ( ! $send || ! $failed || count( $failed ) === count( (array) $results ) ) {
			return $send && $failed;
		}
		if ( ! method_exists( 'WP_Automatic_Updater', 'after_plugin_theme_update' ) ) {
			return $send;
		}
		$wordpress = new class() extends WP_Automatic_Updater {
			/**
			 * Its own email, its own words.
			 *
			 * @param string $kind    plugin or theme.
			 * @param array  $results Results.
			 */
			public function tell( $kind, $results ) {
				$this->after_plugin_theme_update( array( $kind => $results ) );
			}
		};
		$wordpress->tell( isset( $failed[0]->item->theme ) ? 'theme' : 'plugin', $failed );
		return false;
	}

	/**
	 * The same for WordPress itself: only the email "it worked" is stopped.
	 *
	 * @param bool   $send Answer of others.
	 * @param string $type success, fail, critical or manual.
	 * @return bool
	 */
	public static function no_core_email( $send, $type = '' ) {
		return 'success' === $type ? false : $send;
	}

	/**
	 * Automatic updates that worked, for History. GuardNgin_Record does it better when it is there.
	 *
	 * @param array $results Results by type.
	 */
	private static function record( $results ) {
		if ( class_exists( 'GuardNgin_Record' ) ) {
			return;
		}
		foreach ( array( 'core', 'plugin', 'theme' ) as $kind ) {
			foreach ( isset( $results[ $kind ] ) ? (array) $results[ $kind ] : array() as $one ) {
				if ( empty( $one->result ) || is_wp_error( $one->result ) ) {
					continue;
				}
				$from = isset( $one->item->current_version ) && is_string( $one->item->current_version ) ? $one->item->current_version : '';
				$to   = isset( $one->item->new_version ) ? (string) $one->item->new_version : '';
				$name = 'core' === $kind ? 'WordPress' : ( isset( $one->name ) ? (string) $one->name : '' );
				$to   = 'core' === $kind && isset( $one->item->current ) ? (string) $one->item->current : $to;
				GuardNgin_Events::add( 'update', $kind . ':' . ( isset( $one->item->$kind ) && is_string( $one->item->$kind ) ? $one->item->$kind : '' ), 'info', 'Updated by itself: ' . $name . ( $from ? ' ' . $from . ' >' : '' ) . ( $to ? ' ' . $to : '' ), array( 'from' => $from, 'to' => $to ) );
			}
		}
	}

	/**
	 * All automatic updates are done: keep a failure of this plugin, or forget the last one.
	 *
	 * @param array $results Results by type.
	 */
	public static function remember( $results ) {
		self::record( $results );
		foreach ( isset( $results['plugin'] ) ? (array) $results['plugin'] : array() as $one ) {
			if ( ! self::is_us( $one ) ) {
				continue;
			}
			if ( true === $one->result ) {
				if ( ! get_option( self::FAILED ) ) {
					return;
				}
				delete_option( self::FAILED );
			} else {
				$why = self::$why ? self::$why : ( is_wp_error( $one->result ) ? $one->result->get_error_message() : '' );
				update_option(
					self::FAILED,
					array(
						'time'    => time(),
						'version' => isset( $one->item->new_version ) ? (string) $one->item->new_version : '',
						'why'     => $why ? wp_strip_all_tags( $why ) : 'WordPress gave no reason',
						// WordPress asks the home page too, and takes "no answer" for a broken plugin.
						'back'    => is_wp_error( $one->result ) && 'plugin_update_fatal_error_rollback_successful' === $one->result->get_error_code() ? 1 : 0,
					),
					false
				);
			}
			self::soon();
		}
	}

	/**
	 * Look at the result in a moment. Not here: the files of this plugin can be other ones now than those in memory.
	 */
	public static function soon() {
		if ( ! wp_next_scheduled( self::RESULT ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::RESULT );
		}
	}

	/**
	 * Show the result on the dashboard now, with an event about a failure. Not only in the next round.
	 */
	public static function tell() {
		guardngin_load_checks();
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::RESULT );
			return;
		}
		GuardNgin_Runner::found( 'updates', self::point() );
		GuardNgin_Lock::give( $lock );
	}

	/**
	 * The last automatic update of this plugin, when it failed and that still counts.
	 *
	 * @return array|null time, version, why.
	 */
	public static function failure() {
		$f = get_option( self::FAILED );
		if ( ! is_array( $f ) || $f['time'] < time() - self::SHOW * DAY_IN_SECONDS || ( '' !== $f['version'] && version_compare( GUARDNGIN_VERSION, $f['version'], '>=' ) ) ) {
			return null;
		}
		return $f;
	}

	/**
	 * Update this plugin by itself, always.
	 *
	 * The Plugins screen asks this too, for the text in its column. Only the timer of WordPress asks when it can start.
	 *
	 * @param bool|null $update Default answer.
	 * @param object    $item   The offer.
	 * @return bool|null
	 */
	public static function auto_update( $update, $item ) {
		if ( ! is_object( $item ) || ! isset( $item->plugin ) || GUARDNGIN_BASENAME !== $item->plugin ) {
			return $update;
		}
		if ( '' === static::PUBLIC_KEY ) {
			return false;
		}
		return ! doing_action( 'wp_maybe_auto_update' ) || static::due( isset( $item->new_version ) ? (string) $item->new_version : '', isset( $item->package ) ? (string) $item->package : '' );
	}

	/**
	 * In place of the link "Disable auto-updates" on the Plugins screen.
	 *
	 * @param string $html Column.
	 * @param string $file Plugin.
	 * @return string
	 */
	public static function column( $html, $file = '' ) {
		return GUARDNGIN_BASENAME === $file ? ( '' === static::PUBLIC_KEY ? 'Update it by hand' : 'Updates itself' ) : $html;
	}

	/**
	 * What is known about the newest version.
	 *
	 * @return array
	 */
	private static function offer() {
		$o = get_option( self::OFFER, array() );
		return ( is_array( $o ) ? $o : array() ) + array( 'version' => '', 'seen' => 0, 'time' => 0, 'urgent' => 0, 'ok' => 0 );
	}

	/**
	 * Remember when a version was seen here for the first time.
	 *
	 * @param string $version Version.
	 * @return array What is known about it.
	 */
	private static function see( $version ) {
		$o = self::offer();
		if ( $version !== $o['version'] ) {
			$o = array( 'version' => $version, 'seen' => time(), 'time' => 0, 'urgent' => 0, 'ok' => $o['ok'] );
			update_option( self::OFFER, $o, false );
		}
		return $o;
	}

	/**
	 * GitHub has answered.
	 *
	 * @param object|null $update Newest version, null = no answer.
	 * @return object|null Not changed.
	 */
	public static function answered( $update ) {
		if ( isset( $update->version ) ) {
			update_option( self::OFFER, array( 'ok' => time() ) + self::see( (string) $update->version ), false );
		}
		return $update;
	}

	/**
	 * Is it the turn of this website? Every website has its own waiting time, so a mistake is seen on a few of them first.
	 *
	 * @param string $version Offered version.
	 * @param string $package Address of the zip.
	 * @return bool
	 */
	protected static function due( $version, $package ) {
		$f = self::failure();
		// Not every twelve hours again.
		if ( self::bad( $version ) || ( $f && ! empty( $f['back'] ) && $version === $f['version'] ) ) {
			return false;
		}
		$o = self::see( $version );
		if ( ! $o['time'] && $package ) {
			$o = array_merge( $o, static::info( $version, $package ) );
			update_option( self::OFFER, $o, false );
		}
		return ( defined( 'GUARDNGIN_EARLY' ) && GUARDNGIN_EARLY ) || $o['urgent'] || time() >= self::start( $o );
	}

	/**
	 * Time and "urgent" of a release, from its signed file. Missing or not signed: not urgent, and the waiting time starts
	 * when the version was seen here. This never says that a zip is good, see download().
	 *
	 * @param string $version Version.
	 * @param string $package Address of the zip.
	 * @return array time and urgent, or empty.
	 */
	protected static function info( $version, $package ) {
		$r = wp_safe_remote_get( $package . '.info', array( 'timeout' => 10, 'limit_response_size' => 1024 ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) || ! preg_match( '~^(\d{10})\n([01])\n([\w+/=]+)\s*$~D', wp_remote_retrieve_body( $r ), $m ) ) {
			return array();
		}
		return static::verified( self::info_message( $version, (int) $m[1], (int) $m[2] ), $m[3] ) ? array( 'time' => (int) $m[1], 'urgent' => (int) $m[2] ) : array();
	}

	/**
	 * From when on may this website install the version?
	 *
	 * @param array $o What is known about it.
	 * @return int
	 */
	private static function start( $o ) {
		// A time in the future, from a wrong clock, counts from the first look.
		return ( $o['time'] ? min( $o['time'], $o['seen'] ) : $o['seen'] ) + GuardNgin_Schedule::share( 'update', self::SPREAD );
	}

	/**
	 * Did this version not work here?
	 *
	 * @param string $version Version.
	 * @return array|null version, time.
	 */
	public static function bad( $version ) {
		$b = get_option( self::BAD );
		return is_array( $b ) && $version === $b['version'] ? $b : null;
	}

	/**
	 * After an update, also of 1.x: start to count, and forget what is over.
	 */
	public static function upgraded() {
		$o = self::offer();
		update_option( self::OFFER, array( 'ok' => time() ) + $o, false );
		$b = get_option( self::BAD );
		if ( is_array( $b ) && version_compare( GUARDNGIN_VERSION, $b['version'], '>=' ) ) {
			delete_option( self::BAD );
		}
	}

	/**
	 * Why can this website not update GuardNgin by itself?
	 *
	 * @return array|null Text, where it is solved.
	 */
	private static function blocked() {
		if ( ! wp_is_file_mod_allowed( 'automatic_updater' ) ) {
			return array( 'wp-config.php or a plugin forbids changes of files (DISALLOW_FILE_MODS). Ask the hosting company to remove that line.', 'hosting' );
		}
		if ( ( defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED ) || apply_filters( 'automatic_updater_disabled', false ) ) {
			return array( 'All automatic updates are switched off, in wp-config.php (AUTOMATIC_UPDATER_DISABLED) or by a plugin. Look for a plugin that manages updates first, then ask the hosting company.', 'hosting' );
		}
		$dir = WP_PLUGIN_DIR . '/' . dirname( GUARDNGIN_BASENAME );
		foreach ( array( WP_PLUGIN_DIR, $dir, $dir . '/' . basename( GUARDNGIN_BASENAME ) ) as $file ) {
			if ( file_exists( $file ) && ! wp_is_writable( $file ) && ! defined( 'FTP_USER' ) ) {
				return array( 'WordPress may not write in the folder of the plugins. Ask the hosting company to correct the owner and rights of the files.', 'hosting' );
			}
		}
		return null;
	}

	/**
	 * The point on the dashboard about GuardNgin itself. WordPress does not email anybody about this plugin, so everything
	 * that keeps it from updating must be seen here.
	 *
	 * @return array Item.
	 */
	public static function point() {
		$t   = 'GuardNgin_Tools';
		$id  = 'updates-itself';
		$has = ' This website still has version ' . GUARDNGIN_VERSION . '.';
		if ( '' === static::PUBLIC_KEY ) {
			return $t::item( $id, 'info', 'GuardNgin ' . GUARDNGIN_VERSION . ' does not update itself', 'This copy has no key to check new versions. Update it by hand.' );
		}
		$o   = self::offer();
		$new = $o['version'] && version_compare( $o['version'], GUARDNGIN_VERSION, '>' );
		$bad = $new ? self::bad( $o['version'] ) : null;
		if ( $bad ) {
			return $t::item( $id, 'ask', 'A new version of GuardNgin did not work here', 'Version ' . $bad['version'] . ', ' . wp_date( 'Y-m-d H:i', $bad['time'] ) . ': ' . ( empty( $bad['why'] ) ? 'the website did not answer any more' : $bad['why'] ) . ', so the version before came back.' . $has . ' It is not tried again by itself. The next version is.' );
		}
		$f = self::failure();
		if ( $f && ! empty( $f['back'] ) ) {
			return $t::item( $id, 'ask', 'WordPress took the new version of GuardNgin back', 'Version ' . $f['version'] . ', ' . wp_date( 'Y-m-d H:i', $f['time'] ) . ': the home page did not answer when WordPress asked it.' . $has . ' Often the server cannot reach its own website. Update it under Plugins and look at the website afterwards.' );
		}
		if ( $f ) {
			return $t::item( $id, 'ask', 'GuardNgin could not update itself', ( $f['version'] ? 'Version ' . $f['version'] . ', ' : '' ) . wp_date( 'Y-m-d H:i', $f['time'] ) . ': ' . rtrim( $f['why'], '. ' ) . '.' . $has . ' WordPress tries again by itself. When the signature is missing or wrong, look at the release first and do not install it by hand.' );
		}
		$why = self::blocked();
		if ( $why ) {
			return $t::item( $id, 'ask', 'GuardNgin cannot update itself', $why[0] . $has ) + array( 'where' => $why[1] );
		}
		if ( $o['ok'] && $o['ok'] < time() - self::SILENT ) {
			return $t::item( $id, 'ask', 'GuardNgin cannot look for new versions', 'No answer from github.com since ' . wp_date( 'Y-m-d', $o['ok'] ) . '. Ask the hosting company whether the server may connect to github.com and api.github.com.' ) + array( 'where' => 'hosting' );
		}
		if ( $new && $o['seen'] < time() - self::BEHIND ) {
			return $t::item( $id, 'ask', 'GuardNgin did not update itself', 'Version ' . $o['version'] . ' is there since ' . wp_date( 'Y-m-d', $o['seen'] ) . '.' . $has . ' Update it under Plugins. When that works, find out why the timer of WordPress does not do it.' );
		}
		return $t::item( $id, 'ok', 'GuardNgin ' . GUARDNGIN_VERSION, $new ? 'Version ' . $o['version'] . ' is installed by itself, from ' . wp_date( 'Y-m-d H:i', max( time(), self::start( $o ) ) ) . ' on.' : '' );
	}
}
