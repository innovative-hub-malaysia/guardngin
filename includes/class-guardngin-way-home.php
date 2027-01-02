<?php
/**
 * Updates that find their way back, for every request: what is left of an update when PHP was killed, and the updates of GuardNgin
 * and Form Vault themselves. Kept small, because it is loaded always.
 *
 * WordPress installs new versions of these two: by itself, after a click, or on the command line. In all three cases the version of
 * now is copied first, the website is tested afterwards, and the copy comes back when something is wrong. See GuardNgin_Window.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Way_Home
 */
class GuardNgin_Way_Home {

	/** Plugins of our own. */
	const OWN = array( GUARDNGIN_BASENAME, 'form-vault/form-vault.php', 'divi-form-vault/divi-form-vault.php' );

	/** Work that Elementor and Elementor Pro do on their data by themselves. Plugin => name. */
	const WORK = array(
		'elementor/elementor.php'         => 'elementor_updater',
		'elementor-pro/elementor-pro.php' => 'elementor_pro_updater',
	);

	/**
	 * Everything that this engine can do: known holes, normal updates and the own updates of GuardNgin and Form Vault. Normal updates by itself
	 * have a switch of their own on each website, and it is on until a person switches it off: see GuardNgin_Update_Plan::is_on(). False = only known
	 * holes, as before 1.7.0.
	 *
	 * @var bool
	 */
	public static $all = true;

	/** After so many updates in which PHP was killed, WordPress tries the same version only once a week. */
	const KILLS = 3;

	/** Option: when somebody was at work in wp-admin the last time. Only while GuardNgin installs updates by itself. */
	const ACTIVE = 'guardngin_update_active';

	/** It is written once in so many seconds. */
	const MARK = 5 * MINUTE_IN_SECONDS;

	/** Pages of this update before it: before, urls. @var array */
	private static $pages = array();

	/** Lock of GuardNgin while its own update is open. @var string */
	private static $lock = '';

	/** The upgrader of this request. @var object|null */
	private static $upgrader = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( is_dir( WP_CONTENT_DIR . '/guardngin/update' ) ) {
			self::left();
		}
		self::half();
		// The header too: a page can send the test on to another one, and the address of that has no "guardngin_look".
		if ( isset( $_GET['guardngin_look'] ) || isset( $_SERVER['HTTP_X_GUARDNGIN_LOOK'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only read, and it can do no harm.
			self::only_look();
		}
		if ( isset( $_GET['guardngin_step'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- the key of the update is asked for.
			self::inside( (int) $_GET['guardngin_step'] ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		add_action( 'admin_init', GuardNgin_Quiet::hook( array( __CLASS__, 'active' ) ) );
		add_filter( 'rest_request_before_callbacks', GuardNgin_Quiet::hook( array( __CLASS__, 'active' ) ), 10, 3 );
		if ( self::$all ) { // lane 157.
			add_filter( 'upgrader_package_options', GuardNgin_Quiet::hook( array( __CLASS__, 'begin' ) ), 5 );
			add_filter( 'upgrader_source_selection', GuardNgin_Quiet::hook( array( __CLASS__, 'who' ) ), 5, 3 );
			add_filter( 'upgrader_pre_install', GuardNgin_Quiet::hook( array( __CLASS__, 'before' ) ), 20, 2 );
			add_filter( 'upgrader_install_package_result', GuardNgin_Quiet::hook( array( __CLASS__, 'after' ) ), 20, 2 );
		}
		add_filter( 'woocommerce_enable_auto_update_db', GuardNgin_Quiet::hook( array( __CLASS__, 'hold' ) ), PHP_INT_MAX ); // lane 157.
		add_filter( 'auto_update_plugin', GuardNgin_Quiet::hook( array( __CLASS__, 'not_again' ) ), PHP_INT_MAX, 2 );
		add_action(
			'guardngin_update_night',
			GuardNgin_Quiet::hook(
				static function () {
					self::load();
					GuardNgin_Update_Night::run();
				}
			)
		);
		add_action( // lane 157.
			'guardngin_update_pages',
			GuardNgin_Quiet::hook(
				static function () {
					self::load();
					GuardNgin_Update_Rocket::run();
				}
			)
		);
		register_deactivation_hook(
			GUARDNGIN_FILE,
			static function () {
				wp_clear_scheduled_hook( 'guardngin_update_night' );
				wp_clear_scheduled_hook( 'guardngin_update_pages' );
			}
		);
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once __DIR__ . '/class-guardngin-update-cli.php';
			WP_CLI::add_command( 'guardngin updates', 'GuardNgin_Update_CLI' );
		}
	}

	/**
	 * This request only looks at a page for GuardNgin. Elementor would use a page of wp-admin to change its data in the database,
	 * also after the page is sent: before anything is copied, or while the old version comes back. It does not when it reads that
	 * it is at work already.
	 */
	private static function only_look() {
		foreach ( self::WORK as $name ) {
			add_filter( 'pre_site_transient_elementor_' . get_current_blog_id() . '_' . $name . '_process_lock', '__return_true' );
		}
		// The checkout without anything in the cart: WooCommerce shows it only to a test, everybody else is sent to the cart.
		add_filter( 'woocommerce_checkout_redirect_empty_cart', '__return_false' );
		add_filter( 'woocommerce_checkout_update_order_review_expired', '__return_false' );
		// The same for the timer that WooCommerce brings along.
		add_filter( 'action_scheduler_allow_async_request_runner', '__return_false' );
	}

	/**
	 * GuardNgin asks the new version of a plugin to change its data, inside the open update. Only with the key of this update: it is made
	 * new for each one, and only the request that updates knows it.
	 *
	 * @param int $seconds So long.
	 */
	private static function inside( $seconds ) {
		$key  = isset( $_SERVER['HTTP_X_GUARDNGIN_TOKEN'] ) && is_string( $_SERVER['HTTP_X_GUARDNGIN_TOKEN'] ) ? $_SERVER['HTTP_X_GUARDNGIN_TOKEN'] : ''; // phpcs:ignore WordPress.Security -- only compared.
		$open = class_exists( 'GuardNgin_Guard', false ) ? GuardNgin_Guard::read( 'open' ) : null;
		if ( ! $open || '' === $key || ! hash_equals( $open['token'], hash( 'sha256', $key ) ) ) {
			return;
		}
		add_filter( 'action_scheduler_allow_async_request_runner', '__return_false' );
		$rocket = 'wp-rocket/wp-rocket.php' === $open['name']; // lane 157: before its own work, which begins at 10.
		add_action(
			$rocket ? 'admin_init' : 'wp_loaded',
			GuardNgin_Quiet::hook(
				static function () use ( $open, $seconds ) {
					self::load();
					( GuardNgin_Update_Steps::has( $open ) || GuardNgin_Update_Rocket::is( $open ) ) && GuardNgin_Update_Steps::inside( $open, min( GuardNgin_Window::STEP, max( 1, $seconds ) ) );
				}
			),
			$rocket ? -1000 : 5
		);
	}

	/**
	 * After an update of WooCommerce for a known hole the change of its database waits for a person: it has no way back. WooCommerce shows
	 * its own button for it then, and GuardNgin has one too. // lane 157
	 *
	 * @param mixed $on Answer of others.
	 * @return mixed
	 */
	public static function hold( $on ) {
		$x = get_option( 'guardngin_update_holes' );
		return ! empty( $x['woo'] ) && defined( 'WC_VERSION' ) && WC_VERSION === $x['woo'] ? false : $on;
	}

	/**
	 * Somebody is at work: a page of wp-admin is opened, or an editor saves something. The updates of the night wait then, see
	 * GuardNgin_Update_Calm. A page that somebody forgot to close asks the server again and again: that does not count.
	 *
	 * @param mixed                $answer  Of the filter, goes back as it is.
	 * @param mixed                $handler Not needed.
	 * @param WP_REST_Request|null $request Only with REST.
	 * @return mixed
	 */
	public static function active( $answer = null, $handler = null, $request = null ) {
		$on   = get_option( 'guardngin_updates' );
		$hole = get_option( 'guardngin_update_holes' ); // lane 157: also when a known hole waits for the night.
		if ( ( ( ! self::$all || ! self::is_auto( $on ) ) && empty( $hole['waits'] ) ) || isset( $_SERVER['HTTP_X_GUARDNGIN_LOOK'] ) || ( $request && 'GET' === $request->get_method() ) ) {
			return $answer;
		}
		$do = wp_doing_ajax() && isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? $_REQUEST['action'] : ''; // phpcs:ignore WordPress.Security -- only compared.
		if ( ( wp_doing_ajax() && ! preg_match( '~^(elementor_ajax|et_fb_|customize_save|inline-save|upload-attachment|save-)~', $do ) ) || ! current_user_can( 'edit_posts' ) ) {
			return $answer;
		}
		$was = (int) get_option( self::ACTIVE, 0 );
		if ( $was < time() - self::MARK || $was > time() ) {
			update_option( self::ACTIVE, time(), false );
		}
		return $answer;
	}

	/**
	 * Which update ran at this time? For errors that belong to it: the new version was tried, and perhaps taken back.
	 *
	 * @param int $time Time.
	 * @return string Name with both versions. Empty = none.
	 */
	public static function during( $time ) {
		$all = get_option( 'guardngin_update_log', array() );
		foreach ( is_array( $all ) ? $all : array() as $l ) {
			// Pages of visitors that began before the end can still write an error a moment later.
			if ( isset( $l['start'], $l['end'] ) && $time >= $l['start'] - 5 && $time <= $l['end'] + MINUTE_IN_SECONDS ) {
				return $l['title'] . ' ' . $l['from'] . ' > ' . $l['to'];
			}
		}
		return '';
	}

	/**
	 * A person was switching a plugin with a known hole off, and PHP was killed before GuardNgin had looked at the pages without it. Then the
	 * plugin is switched on again: first the list, because the website can be broken without it, and in the next request the plugin does what
	 * it does when it is switched on. See GuardNgin_Update_Holes::off(). // lane 157
	 */
	private static function half() {
		$all = get_option( 'guardngin_update_holes' ); // Read at the start of each request together with many others.
		$x   = isset( $all['off']['file'], $all['off']['time'] ) ? $all['off'] : null;
		if ( ! $x || ( $x['time'] > time() - 2 * MINUTE_IN_SECONDS && $x['time'] <= time() ) ) {
			return;
		}
		$file = (string) $x['file'];
		$is   = 0 === validate_file( $file ) && is_file( WP_PLUGIN_DIR . '/' . $file );
		if ( $is && empty( $x['back'] ) ) {
			require_once __DIR__ . '/class-guardngin-plugin-list.php';
			GuardNgin_Quiet::run(
				static function () use ( $file ) {
					GuardNgin_Plugin_List::change(
						static function () use ( $file ) {
							$list = (array) get_option( GuardNgin_Plugin_List::SITE, array() );
							if ( ! in_array( $file, $list, true ) ) {
								$list[] = $file;
								sort( $list );
								update_option( GuardNgin_Plugin_List::SITE, $list );
							}
						},
						true
					);
				}
			);
			$all['off']['back'] = 1;
			update_option( 'guardngin_update_holes', $all, true );
			return;
		}
		add_action(
			'wp_loaded',
			GuardNgin_Quiet::hook(
				static function () use ( $file, $is, $all ) {
					if ( ! is_admin() && ! wp_doing_cron() ) {
						return;
					}
					// First the note: when the plugin stops here, it does not stop in every request.
					$all['off'] = array();
					update_option( 'guardngin_update_holes', $all, true );
					if ( $is && in_array( $file, (array) get_option( 'active_plugins', array() ), true ) ) {
						do_action( 'activate_' . $file, false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- of WordPress.
						GuardNgin_Events::add( 'update', 'updates:off', 'info', 'A plugin is on again: ' . dirname( $file ), array( 'why' => 'PHP stopped before GuardNgin had looked at the pages without it. Nothing has changed.' ) );
					}
				}
			)
		);
	}

	/**
	 * Everything that an update needs until its end.
	 */
	public static function load() {
		wp_raise_memory_limit( 'admin' ); // As WordPress does it for its own updates.
		guardngin_load_checks();
		foreach ( array( 'holes', 'record', 'pack', 'update-data', 'update-parts', 'update-pages', 'update-same', 'update-plan', 'update', 'update-undo', 'update-steps', 'update-calm', 'update-night', 'update-points', 'update-holes', 'update-rocket' /* lane 157 */, 'plugin-list', 'window' ) as $guardngin_name ) {
			require_once __DIR__ . '/class-guardngin-' . $guardngin_name . '.php';
		}
	}

	/**
	 * Is an update at work? For everybody who has to wait for it: the class of the updates is not there when a person presses a button, or
	 * when a timer goes on with a change.
	 *
	 * @return bool
	 */
	public static function is_updating() {
		if ( ! GuardNgin_Lock::fresh( 'guardngin_update_job', null ) ) {
			return false; // Mostly. So nothing more is loaded.
		}
		self::load();
		return GuardNgin_Update::is_on();
	}

	/**
	 * An update is open, or PHP was killed in one.
	 */
	private static function left() {
		if ( class_exists( 'GuardNgin_Guard', false ) && GuardNgin_Guard::$data ) {
			// The website is closed until the database is back. This request has to do it, at once.
			GuardNgin_Quiet::run(
				static function () {
					self::load();
					GuardNgin_Window::data();
				}
			);
		}
		add_action(
			'shutdown',
			GuardNgin_Quiet::hook(
				static function () {
					self::load();
					GuardNgin_Window::heal();
				}
			),
			PHP_INT_MAX
		);
	}

	/**
	 * Is this one of our own plugins, and not an update that GuardNgin makes?
	 *
	 * @param mixed $extra What the upgrader knows.
	 * @return bool
	 */
	private static function own( $extra ) {
		return is_array( $extra ) && isset( $extra['plugin'] ) && in_array( $extra['plugin'], self::OWN, true ) && ( ! class_exists( 'GuardNgin_Update', false ) || 'plugin:' . $extra['plugin'] !== GuardNgin_Update::$now );
	}

	/**
	 * The upgrader starts. The line in History is ours then.
	 *
	 * @param array $options Options.
	 * @return array Not changed.
	 */
	public static function begin( $options ) {
		self::$pages = array();
		class_exists( 'GuardNgin_Window', false ) && GuardNgin_Window::finish(); // The plugin before this one is ready.
		if ( isset( $options['hook_extra'] ) && self::own( $options['hook_extra'] ) ) {
			// Now, because later the files of GuardNgin are the ones of another version.
			self::load();
		}
		return $options;
	}

	/**
	 * Remember the upgrader.
	 *
	 * @param mixed  $source   Folder.
	 * @param string $remote   Not used.
	 * @param object $upgrader Upgrader.
	 * @return mixed Not changed.
	 */
	public static function who( $source, $remote = '', $upgrader = null ) {
		self::$upgrader = $upgrader;
		return $source;
	}

	/**
	 * The new version is unpacked, the old one is still there.
	 *
	 * @param mixed $reply Answer of others.
	 * @param array $extra What it is.
	 * @return mixed Not changed. Without a way back the update goes on as before: a new version of GuardNgin can be the repair.
	 */
	public static function before( $reply, $extra = array() ) {
		if ( is_wp_error( $reply ) || ! self::own( $extra ) ) {
			return $reply;
		}
		$offer = GuardNgin_Update::offer( 'plugin', $extra['plugin'] );
		if ( ! $offer || '' !== GuardNgin_Window::blocked( $offer['path'], true ) ) {
			return $reply;
		}
		$state = array_intersect_key( $offer, array_flip( array( 'title', 'path', 'main', 'from', 'to', 'active', 'network' ) ) ) + array( 'kind' => 'plugin', 'name' => $extra['plugin'], 'by' => 'wordpress' );
		if ( GUARDNGIN_BASENAME !== $extra['plugin'] ) {
			$state['tables'] = array_keys( GuardNgin_Update_Data::of( $offer['path'] ) );
		}
		// join 1.7.0: the button "I think this website was hacked" can be at work, and it needs some seconds. After ten the update goes
		// on in any case: WordPress has closed the website already.
		GuardNgin_Window::note();
		for ( $n = 0; $n < 10 && '' === self::$lock; $n++ ) {
			$n && sleep( 1 );
			self::$lock = GuardNgin_Lock::take();
		}
		if ( '' !== GuardNgin_Window::open( $state, doing_action( 'wp_maybe_auto_update' ) ) ) {
			self::unlock();
			return $reply;
		}
		$pages = GuardNgin_Window::before( ! $offer['active'] );
		if ( ! $pages || ! GuardNgin_Window::copy() ) {
			GuardNgin_Window::back( 'the version before could not be copied', false );
			self::unlock();
			return $reply;
		}
		self::$pages = $pages;
		return $reply;
	}

	/** Others can work again. When PHP stops before, the lock goes too. // join 1.7.0 */
	private static function unlock() {
		GuardNgin_Lock::give( self::$lock );
		self::$lock = '';
	}

	/**
	 * The new version is there, or not.
	 *
	 * @param mixed $result Result.
	 * @param array $extra  What it is.
	 * @return mixed
	 */
	public static function after( $result, $extra = array() ) {
		if ( ! self::$pages || ! self::own( $extra ) ) {
			return $result;
		}
		$pages       = self::$pages;
		self::$pages = array();
		GuardNgin_Window::step( 'installed' );
		$why         = is_wp_error( $result ) ? 'the installation did not work' : GuardNgin_Window::judge( $pages['before'], $pages['urls'] );
		if ( '' === $why && GuardNgin_Window::keep() ) {
			self::unlock();
			return $result;
		}
		GuardNgin_Window::back( '' === $why ? 'the tests needed too long' : $why );
		self::unlock();
		// WordPress would now put its own copy at the same place, and could be killed in the middle. Ours is there already.
		add_action(
			'shutdown',
			static function () {
				self::$upgrader && remove_action( 'shutdown', array( self::$upgrader, 'restore_temp_backup' ), 10 );
			},
			5
		);
		if ( ! is_wp_error( $result ) ) {
			$result = new WP_Error( 'guardngin_back', 'The new version did not work on this website, so the version before is back: ' . $why . '.' );
			if ( self::$upgrader ) {
				self::$upgrader->result = $result; // The automatic updates of WordPress look only here.
			}
		}
		return $result;
	}

	/**
	 * A version that did not work here is not installed by itself again. A person can still click.
	 *
	 * @param mixed  $update Answer of others.
	 * @param object $item   Offer.
	 * @return mixed
	 */
	public static function not_again( $update, $item = null ) {
		$all = get_option( 'guardngin_update_bad' );
		$key = isset( $item->plugin ) ? 'plugin:' . $item->plugin : '';
		$x   = isset( $all[ $key ]['version'], $item->new_version ) && $all[ $key ]['version'] === $item->new_version ? $all[ $key ] : null;
		if ( ! $update || ! $x ) {
			return $update;
		}
		// slow, join 1.7.0: again after a week, see GuardNgin_Update::is_bad(). Killed: the server can be the reason, so WordPress tries it again
		// in twelve hours. But each time closes the website for a moment, so after the third one it waits for a week too.
		$week = ! empty( $x['slow'] ) || ( ! empty( $x['killed'] ) && $x['tries'] >= self::KILLS );
		return $x['tries'] >= 99 || ( $week && $x['time'] > time() - WEEK_IN_SECONDS ) ? false : $update;
	}

	/**
	 * Lane less-notices: is the switch for normal updates on? It is, until a person says no: then there is the time of that beside it. Older versions
	 * wrote auto = 0 beside other settings, and "on" is the switch of a trial before 1.7.0.
	 *
	 * @param mixed $all What is saved. False = nothing.
	 * @return bool
	 */
	public static function is_auto( $all ) {
		if ( ! is_array( $all ) ) {
			return false === $all; // Something that nobody can read is not a yes.
		}
		return empty( $all['since'] ) || isset( $all['on'] ) || ! isset( $all['auto'] ) || ! empty( $all['auto'] );
	}

	/**
	 * Lane less-notices: is this Form Vault, in one of its two forms? GuardNgin updates it by itself on every website.
	 *
	 * @param string $file Folder/file.php.
	 * @return bool
	 */
	public static function is_vault( $file ) {
		return GUARDNGIN_BASENAME !== $file && in_array( $file, self::OWN, true );
	}
}
