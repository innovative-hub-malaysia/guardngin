<?php
/**
 * The standard settings of All-In-One Security. The list is the one of our security SOP, tested on real websites.
 *
 * The address of the login page is not changed here, no address is blocked for ever, and the login keys stay. What it does: after 5 wrong
 * passwords nobody with the same internet address can log in for up to 60 minutes. Behind a proxy that can be everybody, so GuardNgin
 * switches the lock on by itself only when it knows that there is none: GuardNgin_Standard_Proxy. When a proxy comes later, it switches
 * its own lock off again. The way back without wp-admin is a line in wp-config.php:
 * define( 'AIOS_DISABLE_LOGIN_LOCKOUT', true );
 *
 * The plugin keeps its settings in three places: an option, a file of its firewall, and lines in .htaccess that it makes from the
 * option. GuardNgin writes the last two itself, in one step each: the plugin empties the file first, and PHP can be killed then.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-standard-proxy.php';

/**
 * Class GuardNgin_Standard_Aios
 */
class GuardNgin_Standard_Aios extends GuardNgin_Standard_Profile {

	/** Its main file, its option, and the start of the names in it. */
	const PLUGIN = 'all-in-one-wp-security-and-firewall/wp-security.php';
	const OPTION = 'aio_wp_security_configs';
	const START  = 'aiowps_';

	/** Start of the names here that are in the file of the firewall. */
	const FILE = 'fw_';

	/** Settings that the plugin turns into lines of .htaccess. */
	const LINES = array( 'enable_basic_firewall', 'max_file_upload_size', 'block_debug_log_file_access', 'disable_index_views', 'disable_trace_and_track' );

	/** Its lines in .htaccess. */
	const BLOCK = '~^[ \t]*# BEGIN All In One WP Security\b.*?^[ \t]*# END All In One WP Security[^\n]*\n?~ms';

	/** Files and folders that change all the time: the search for changed files leaves them out. */
	const SKIP  = array( 'wp-content/cache', 'wp-content/et-cache', 'wp-content/updraft', 'wp-content/upgrade', 'wp-content/upgrade-temp-backup', 'error_log' );
	const TYPES = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'ico', 'mp4', 'pdf', 'log' );

	/** The setting that can lock people out. */
	const LOCK = 'enable_login_lockdown';

	/** New accounts wait for an approval. GuardNgin never switches it on: a plugin that it does not know can make accounts for customers. */
	const GATE = 'enable_manual_registration_approval';

	/** Folders of plugins with which visitors get an account. One too many does no harm: then some switches stay off. */
	const MEMBERS = '~woocommerce|easy-digital|surecart|fluent-c|member|learnpress|sfwd|lifter|tutor|lms|buddy|bbpress|forum|wpforo|registration|user-reg|userswp|user-manager|user-avatar|profile-builder|restrict-content|theme-my-login|login-with|social-login|facebook-connect|miniorange|saml|oauth|openid|booking|job|director|classified|charitable|^give/~i';

	/** Switches for a CAPTCHA that are not in the standard. They have no kind of their own: the one of GuardNgin would start them. */
	const SUMS = array( 'enable_login_captcha', 'enable_custom_login_captcha', 'enable_password_protected_captcha', 'enable_comment_captcha', 'enable_contact_form_7_captcha', 'enable_bp_register_captcha', 'enable_bbp_new_topic_captcha', 'enable_woo_login_captcha', 'enable_woo_register_captcha', 'enable_woo_lostpassword_captcha', 'enable_woo_checkout_captcha' );

	/**
	 * Is the part "Block query strings" of the 6G firewall in the standard? For one website: define( 'GUARDNGIN_6G_QUERIES', false );
	 * in wp-config.php. The tests set it here.
	 *
	 * @var bool|null
	 */
	public static $queries = null;

	/**
	 * Lane aios-list: fill() did not work in this request.
	 *
	 * @var bool
	 */
	private static $short = false;

	/** @return string */
	public static function name() {
		return 'All-In-One Security';
	}

	/** @return bool */
	private static function queries() {
		return null === self::$queries ? ! defined( 'GUARDNGIN_6G_QUERIES' ) || GUARDNGIN_6G_QUERIES : self::$queries;
	}

	/** @return string */
	public static function part() {
		return 'security:aios,firewall';
	}

	/** @return string */
	public static function ready() {
		global $aio_wp_security;
		if ( ! GuardNgin_Tools::active( self::PLUGIN ) ) {
			return 'All-In-One Security is not active.';
		}
		if ( ! is_main_site() ) {
			return 'In a network the settings of the main website count.';
		}
		if ( ! is_object( $aio_wp_security ) || ! isset( $aio_wp_security->configs ) || ! method_exists( $aio_wp_security->configs, 'load_config' ) || ! method_exists( 'AIOWPSecurity_Utility_Htaccess', 'getrules' ) ) {
			return 'All-In-One Security did not start in this request, or this version works in another way.';
		}
		return '';
	}

	/**
	 * It writes .htaccess when it is switched on, and it is no loss when it does not: nothing is set yet. It does not write on a server
	 * that has no .htaccess, so for this request it is told that this is one.
	 *
	 * @param bool $done See GuardNgin_Standard_Profile.
	 */
	public static function arrive( $done ) {
		if ( ! $done ) {
			add_filter( 'aios_server_type', array( __CLASS__, 'no_htaccess' ), PHP_INT_MAX );
			add_filter( 'pre_update_option_active_plugins', array( __CLASS__, 'set_up' ), 1 ); // lane aios-list
			return;
		}
		remove_filter( 'pre_update_option_active_plugins', array( __CLASS__, 'set_up' ), 1 );
		remove_filter( 'aios_server_type', array( __CLASS__, 'no_htaccess' ), PHP_INT_MAX );
		if ( defined( 'AIO_WP_SECURITY_HTACCESS_VERSION' ) ) {
			// Else it writes the file at the next visit in wp-admin.
			update_option( 'aiowpsec_htaccess_version', AIO_WP_SECURITY_HTACCESS_VERSION );
		}
		self::no_welcome();
	}

	/**
	 * Lane aios-list: its own set-up, in the moment before it stands in the list of active plugins. GuardNgin switches plugins on without
	 * their hooks, so else the next visitors do this, several at once. One of them can have read the empty list of settings before, and it
	 * saves that over the full one. The set-up never runs again after that.
	 *
	 * Killed in the middle: the plugin is not active yet, and the next try does all of it again.
	 *
	 * @param mixed $plugins The list that WordPress is about to save.
	 * @return mixed The same.
	 */
	public static function set_up( $plugins ) {
		global $aio_wp_security;
		if ( ! is_array( $plugins ) || ! in_array( self::PLUGIN, $plugins, true ) || is_multisite() || ! defined( 'AIO_WP_SECURITY_PATH' ) || ! defined( 'AIO_WP_SECURITY_DB_VERSION' )
			|| ! is_object( $aio_wp_security ) || ! isset( $aio_wp_security->configs ) ) {
			return $plugins;
		}
		remove_filter( 'pre_update_option_active_plugins', array( __CLASS__, 'set_up' ), 1 );
		if ( GuardNgin_Lock::fresh( 'aiowpsec_db_version' ) !== AIO_WP_SECURITY_DB_VERSION ) {
			$file = AIO_WP_SECURITY_PATH . '/classes/wp-security-installer.php';
			is_file( $file ) && require_once $file;
			if ( is_callable( array( 'AIOWPSecurity_Installer', 'run_installer' ) ) ) {
				AIOWPSecurity_Installer::run_installer( false ); // As its first visitor does it.
			}
		}
		self::fill();
		return $plugins;
	}

	/**
	 * Lane aios-list: is its list of settings so short that its set-up cannot have written it? Both names stand in every full list, also
	 * when they are off.
	 *
	 * @return bool
	 */
	private static function is_short() {
		$all = GuardNgin_Lock::fresh( self::OPTION );
		return ! is_array( $all ) || ! isset( $all[ self::START . 'enable_debug' ], $all[ self::START . 'enable_rename_login_page' ] );
	}

	/**
	 * Lane aios-list: is the list too short, and can the plugin fill it itself? Not when its set-up is still to come, or in a version that
	 * does this in another way.
	 *
	 * @return bool
	 */
	public static function can_fill() {
		global $aio_wp_security;
		return ! self::$short && defined( 'AIO_WP_SECURITY_DB_VERSION' ) && GuardNgin_Lock::fresh( 'aiowpsec_db_version' ) === AIO_WP_SECURITY_DB_VERSION
			&& is_object( $aio_wp_security ) && isset( $aio_wp_security->configs ) && is_callable( array( $aio_wp_security->configs, 'load_config' ) )
			&& is_callable( array( 'AIOWPSecurity_Configure_Settings', 'add_option_values' ) ) && self::is_short();
	}

	/**
	 * Lane aios-list: the plugin adds what is missing. What is in the list stays as it is, also when somebody saves something meanwhile.
	 */
	public static function fill() {
		global $aio_wp_security;
		if ( ! self::can_fill() ) {
			return;
		}
		$keep = static function ( $value ) {
			$now = GuardNgin_Lock::fresh( self::OPTION );
			return is_array( $value ) && is_array( $now ) ? $now + $value : $value;
		};
		add_filter( 'pre_update_option_' . self::OPTION, $keep, PHP_INT_MAX );
		try {
			AIOWPSecurity_Configure_Settings::add_option_values( false );
		} catch ( Throwable $e ) {
			unset( $e ); // Read back below.
		} finally {
			remove_filter( 'pre_update_option_' . self::OPTION, $keep, PHP_INT_MAX );
		}
		self::$short = self::is_short();
		$aio_wp_security->configs->load_config();
	}

	/** @return string */
	public static function no_htaccess() {
		return 'nginx';
	}

	/**
	 * What of this website would not work without the plugin? It looks only. leave() asks this first.
	 *
	 * @return string firewall, login, or empty.
	 */
	public static function needed() {
		require_once GUARDNGIN_DIR . 'includes/checks/security.php';
		foreach ( array_keys( GuardNgin_Check_Security::prepends() ) as $path ) {
			if ( 'aios-bootstrap.php' === basename( $path ) ) {
				return 'firewall';
			}
		}
		return empty( self::read( array( 'enable_rename_login_page' ) )['enable_rename_login_page'] ) ? '' : 'login';
	}

	/**
	 * Its firewall and its login address must be taken back first: they are more than settings.
	 *
	 * @return string
	 */
	public static function leave() {
		$is = self::needed();
		if ( 'firewall' === $is ) {
			return 'The firewall of All-In-One Security runs before every page. Take that back first: Undo of "Set up the firewall of All-In-One Security" in History, or in the plugin under Firewall > Advanced settings > Downgrade firewall. Nothing was changed.';
		}
		if ( 'login' === $is ) {
			return 'The login address of this website comes from All-In-One Security. Without it people do not find the login page. Nothing was changed.';
		}
		$file = GuardNgin_Headers::file();
		$text = GuardNgin_Htaccess::read( $file );
		$rest = $text ? preg_replace( self::BLOCK, '', $text ) : $text;
		if ( $rest !== $text && ( GuardNgin_Htaccess::blocked( $file ) || ! GuardNgin_Htaccess::put( $file, $rest, $text ) ) ) {
			return 'The lines of All-In-One Security in .htaccess could not be taken out. Nothing was changed.';
		}
		foreach ( array( 'aios_15_minutes_cron_event', 'aios_hourly_cron_event', 'aios_daily_cron_event' ) as $timer ) {
			wp_clear_scheduled_hook( $timer );
		}
		return '';
	}

	/**
	 * Else it opens its own page and its own questions at the next visit in wp-admin.
	 */
	private static function no_welcome() {
		update_option( 'aios_completed_onboarding', 1 );
		delete_transient( 'aios_redirect_to_dashboard_page' );
	}

	/**
	 * Does a plugin run here with which visitors get an account?
	 *
	 * @return bool
	 */
	private static function has_plugin() {
		foreach ( array( 'WooCommerce', 'Easy_Digital_Downloads', 'SureCart', 'MeprAppCtrl', 'BuddyPress', 'LearnPress', 'SFWD_LMS', 'LifterLMS', 'UM' ) as $class ) {
			if ( class_exists( $class ) ) {
				return true;
			}
		}
		$all = (array) get_option( 'active_plugins', array() );
		$all = is_multisite() ? array_merge( $all, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) ) : $all;
		foreach ( array_filter( $all, 'is_string' ) as $file ) {
			if ( preg_match( self::MEMBERS, dirname( $file ) . '/' ) ) {
				return true;
			}
		}
		return defined( 'PMPRO_VERSION' ) || defined( 'TUTOR_VERSION' );
	}

	/**
	 * Can visitors make an account: a shop, members, or the registration of WordPress?
	 *
	 * @return bool
	 */
	private static function has_members() {
		return get_option( 'users_can_register' ) || self::has_plugin();
	}

	/**
	 * How many accounts wait for an approval, whatever plugin has made them?
	 *
	 * @return int
	 */
	public static function waiting() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->usermeta WHERE meta_key = 'aiowps_account_status' AND meta_value = 'pending'" );
	}

	/**
	 * Has somebody an account who does not work on the website: a customer, a member, a reader?
	 *
	 * @return bool|null Null = the database did not answer.
	 */
	private static function has_readers() {
		global $wpdb;
		$not = '';
		foreach ( wp_roles()->roles as $role => $is ) {
			$not .= empty( $is['capabilities']['edit_posts'] ) ? '' : " AND meta_value NOT LIKE '%" . esc_sql( $wpdb->esc_like( '"' . $role . '"' ) ) . "%'";
		}
		// phpcs:ignore WordPress.DB.PreparedSQL -- names of roles, escaped.
		$n = $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->usermeta WHERE meta_key = '" . esc_sql( $wpdb->get_blog_prefix() ) . "capabilities'" . $not );
		return is_numeric( $n ) ? $n > 0 : null;
	}

	/**
	 * Has this website posts, more than the first one of WordPress?
	 *
	 * @return bool|null Null = the database did not answer.
	 */
	private static function has_posts() {
		global $wpdb;
		$n = $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'post' AND post_status IN ('publish','future') AND post_name <> 'hello-world'" );
		return is_numeric( $n ) ? $n > 0 : null;
	}

	/**
	 * Can anybody write a comment here: on a new post, or on one that is there? A draft does not count, GuardNgin_Standard_Timer sees it when it
	 * is published. Pictures count only where they have pages of their own.
	 *
	 * @return bool|null Null = the database did not answer.
	 */
	private static function has_open_comments() {
		global $wpdb;
		if ( 'open' === get_option( 'default_comment_status' ) ) {
			return true;
		}
		$types = GuardNgin_Tools::sql_types() . ( get_option( 'wp_attachment_pages_enabled', '1' ) ? ",'attachment'" : '' );
		// phpcs:ignore WordPress.DB.PreparedSQL -- names of types, escaped.
		$n = $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE comment_status = 'open' AND post_status NOT IN ('draft','auto-draft','pending','trash') AND post_type IN ($types)" );
		return is_numeric( $n ) ? $n > 0 : null;
	}

	/**
	 * Where does the plugin take the address of a visitor from?
	 *
	 * @return mixed Its number, see GuardNgin_Standard_Proxy::HEADERS.
	 */
	private static function method() {
		// The option with nearly the same name is only for its own page. It asks the file of its firewall.
		$file = self::file();
		return isset( $file['all']['aios_ip_retrieve_method'] ) ? $file['all']['aios_ip_retrieve_method'] : '';
	}

	/**
	 * Is the lock on? And has GuardNgin switched it on by itself, and nobody has touched it since?
	 *
	 * @param bool $ours Ask the second question, too.
	 * @return bool
	 */
	private static function locks( $ours = false ) {
		return ! empty( self::read( array( self::LOCK ) )[ self::LOCK ] ) && ( ! $ours || isset( GuardNgin_Standard::state( 'aios' )['own'][ self::LOCK ] ) );
	}

	/**
	 * Ask PHP of the website whether it sees a proxy.
	 */
	private static function ask() {
		GuardNgin_Runner::load( 'php' );
		GuardNgin_Check_Php::ask( 8 );
	}

	/**
	 * Right before a work.
	 */
	public static function prepare() {
		self::fill(); // lane aios-list
		if ( ! self::locks() ) {
			self::ask();
		} elseif ( self::locks( true ) ) {
			// GuardNgin switches its lock off now. A sign from the logins can be gone tomorrow, and the lock must not go on and off.
			$is = GuardNgin_Standard_Proxy::signs( self::method() );
			$is && GuardNgin_Standard_Proxy::keep( $is );
		}
	}

	/**
	 * Every night, from the check of the home page: has a proxy come? Perhaps nobody opens wp-admin for a long time.
	 */
	public static function every_night() {
		if ( self::ready() ) {
			return;
		}
		if ( in_array( 'ended', array_column( self::settings(), 'more' ), true ) ) {
			GuardNgin_Fixes::try_again( GuardNgin_Standard::FIX . 'aios-ended' );
			GuardNgin_Standard_Timer::soon( 'aios' );
		}
		if ( self::read( array( self::GATE ) )[ self::GATE ] ) {
			GuardNgin_Standard_Timer::soon( 'aios' ); // Who waits for an approval cannot log in, and the points are only made once a week.
		}
		if ( self::locks() ) {
			self::ask();
			if ( self::locks( true ) && GuardNgin_Standard_Proxy::signs( self::method() ) ) {
				// It should be off already. The first try was broken off, and until it works one robot can lock everybody out.
				GuardNgin_Fixes::try_again( GuardNgin_Standard::FIX . 'aios-unlock' );
				GuardNgin_Standard_Timer::soon( 'aios' );
			}
		} elseif ( self::waits() && 7 === GuardNgin_Standard_Proxy::nights() ) {
			GuardNgin_Standard_Timer::soon( 'aios' ); // Its points are only made once a week.
		}
	}

	/**
	 * The lock is off, and GuardNgin does not know yet whether it may switch it on. Not when a person wants it off.
	 *
	 * @return bool
	 */
	private static function waits() {
		$state = GuardNgin_Standard::state( 'aios' );
		return ! self::locks() && ! isset( $state['kept'][ self::LOCK ] ) && ! isset( $state['refused'][ self::LOCK ] ) && ! GuardNgin_Standard_Proxy::signs( self::method() ) && ! GuardNgin_Standard_Proxy::clear( self::method() );
	}

	/**
	 * Somebody has switched the approval on, nobody can register here, and still accounts wait. GuardNgin leaves the switch alone. Where visitors
	 * can make an account, the button "approval" says it, see gate().
	 *
	 * @return array Items.
	 */
	private static function about_waiting() {
		$n = ! self::has_members() && self::read( array( self::GATE ) )[ self::GATE ] ? self::waiting() : 0;
		return $n ? array( GuardNgin_Tools::item( GuardNgin_Standard::FIX . 'aios-waiting', 'ask', 'Accounts that wait for an approval: ' . $n, 'They cannot log in until somebody has looked at them. Open AIOS > User Security > Manual approval: approve the real ones and delete the others. Are they customers or members? Then a plugin or the theme makes accounts for visitors, and every new one waits, too. So when you have approved the real ones, switch "Enable manual approval of new registrations" off on the same page.' ) + array( 'who' => 'team' ) ) : array();
	}

	/**
	 * What is no setting: accounts that wait, and the lock.
	 *
	 * @return array Items.
	 */
	public static function also() {
		return array_merge( self::about_waiting(), self::about_lock() );
	}

	/**
	 * The lock is on, and it can lock everybody out. Or it is off, and nobody knows whether it would.
	 *
	 * @return array Items.
	 */
	private static function about_lock() {
		$id   = GuardNgin_Standard::FIX . 'aios-lock';
		$team = array( 'who' => 'team' );
		if ( self::waits() ) {
			$late = 7 <= GuardNgin_Standard_Proxy::nights();
			return array( GuardNgin_Tools::item( $id, $late ? 'ask' : 'info', $late ? 'Log in once, so that GuardNgin can set the lock against guessed passwords' : 'The login is not locked after wrong passwords yet', ( $late ? 'Somebody who manages this website logs in and opens wp-admin once, in a browser as always. ' : 'GuardNgin waits until somebody who manages this website opens wp-admin. ' ) . 'Then it sees whether visitors come through a proxy such as Cloudflare. Behind a proxy it does not switch the lock on, because one robot that guesses passwords could lock everybody out.' ) + $team + array( 'waits' => true ) );
		}
		$on = self::locks() && ! self::locks( true ) && ! ( defined( 'AIOS_DISABLE_LOGIN_LOCKOUT' ) && AIOS_DISABLE_LOGIN_LOCKOUT );
		$is = $on ? GuardNgin_Standard_Proxy::signs( self::method() ) : array();
		if ( ! $is ) {
			return array();
		}
		$sure = array( 'same' ) !== $is;
		return array( GuardNgin_Tools::item( $id, $sure ? 'ask' : 'info', $sure ? 'One robot can lock everybody out of the login page' : 'Everybody who logged in lately has the same address', ( $sure ? 'All-In-One Security locks an address after some wrong passwords, and here many visitors seem to have the same one. ' : 'All-In-One Security locks an address after some wrong passwords. ' ) . GuardNgin_Standard_Proxy::needs( $is ) ) + $team );
	}

	/**
	 * Does something log in with an application password, such as an app or another service?
	 *
	 * @return bool
	 */
	private static function has_apps() {
		return ! class_exists( 'WP_Application_Passwords' ) || ! method_exists( 'WP_Application_Passwords', 'is_in_use' ) || WP_Application_Passwords::is_in_use();
	}

	/**
	 * Largest upload that PHP takes now, in MB. The firewall may not be smaller.
	 *
	 * @return int
	 */
	private static function upload() {
		$most = min( wp_convert_hr_to_bytes( (string) ini_get( 'upload_max_filesize' ) ), wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) ) ? wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) ) : PHP_INT_MAX );
		return max( 128, min( 2047, (int) ceil( $most / MB_IN_BYTES ) ) );
	}

	/**
	 * A list with one name in each line, with ours in it.
	 *
	 * @param array $ours Names.
	 * @return array The parts "good", "to" and "say" of a setting.
	 */
	private static function lines( $ours ) {
		$have = static function ( $is ) {
			return array_values( array_filter( array_map( 'trim', explode( "\n", (string) $is ) ), 'strlen' ) );
		};
		return array(
			'good' => static function ( $is ) use ( $have, $ours ) {
				return ! array_diff( $ours, $have( $is ) );
			},
			'to'   => static function ( $is ) use ( $have, $ours ) {
				return implode( "\n", array_unique( array_merge( $have( $is ), $ours ) ) );
			},
			'say'  => static function ( $is ) use ( $have ) {
				return $have( $is ) ? implode( ', ', $have( $is ) ) : 'nothing';
			},
		);
	}

	/**
	 * At least, or at most.
	 *
	 * @param int $from Smallest good value.
	 * @param int $to   Largest good value.
	 * @return callable
	 */
	private static function between( $from, $to ) {
		return static function ( $is ) use ( $from, $to ) {
			return is_numeric( $is ) && $is >= $from && $is <= $to;
		};
	}

	/** @return array */
	public static function settings() {
		$safe = array( 'kind' => 'safe' );
		$new  = array( 'kind' => 'new' );
		$on   = array( 'want' => '1' );
		$off  = array( 'want' => '' );
		$out  = array(
			// Nobody notices these.
			'remove_wp_generator_meta_info'    => $on + $safe + array( 'step' => 'quiet', 'words' => 'hide the version of WordPress', 'why' => 'Robots look for old versions.' ),
			'enable_login_honeypot'            => $on + $safe + array( 'step' => 'quiet', 'words' => 'trap for robots on the login page', 'why' => 'People do not see it.' ),
			'enable_registration_honeypot'     => $on + $safe + array( 'step' => 'quiet', 'words' => 'trap for robots on the registration page', 'why' => 'People do not see it.' ),
			'prevent_users_enumeration'        => $on + $safe + array( 'step' => 'quiet', 'words' => 'hide the login names', 'why' => 'Robots collect them and then guess the passwords.' ),
			'disable_xmlrpc_pingback_methods'  => $on + $safe + array( 'step' => 'quiet', 'words' => 'no pingbacks', 'why' => 'They are used to attack other websites.' ),
			'auto_delete_default_wp_files'     => $on + $safe + array( 'step' => 'quiet', 'words' => 'delete readme.html after an update of WordPress', 'why' => 'It shows the version.' ),
			'on_uninstall_delete_db_tables'    => $off + $safe + array( 'step' => 'quiet', 'words' => 'delete its tables together with the plugin', 'why' => 'They hold the record of logins, and a hack is found there.' ),
			'on_uninstall_delete_configs'      => $off + $safe + array( 'step' => 'quiet', 'words' => 'delete its settings together with the plugin', 'why' => 'Somebody would have to set all of it again.' ),
			'block_debug_log_file_access'      => $on + $safe + array( 'step' => 'files', 'words' => 'close debug.log for visitors', 'why' => 'It can hold private data.' ),
			'disable_index_views'              => $on + $safe + array( 'step' => 'files', 'words' => 'no list of the files in a folder', 'why' => 'Nobody outside needs to see them.' ),
			'disable_trace_and_track'          => $on + $safe + array( 'step' => 'files', 'words' => 'no TRACE questions', 'why' => 'Only attackers send them.' ),
			// Somebody can notice these.
			'max_file_upload_size'             => array( 'want' => (string) self::upload() ) + $new + array( 'step' => 'basic', 'words' => 'largest upload in MB', 'why' => 'Not smaller than what PHP takes, or a large image is refused.', 'good' => self::between( self::upload(), 1000000 ) ),
			'enable_basic_firewall'            => $on + $new + array( 'step' => 'basic', 'words' => 'basic firewall', 'why' => 'It closes wp-config.php and .htaccess for visitors.' ),
			'enable_6g_firewall'               => $on + $new + array( 'step' => '6g', 'words' => '6G firewall', 'why' => 'It refuses what mostly attackers ask for.' ),
			// It also refuses links of advertisements with | or ~ in them: GuardNgin_Ad_Links says it to the team.
			'fw_6g_block_query'                => array( 'want' => self::queries() ? '1' : '' ) + $new + array( 'step' => '6g', 'words' => '6G: attacks behind the question mark of an address', 'why' => 'It refuses many questions for files of the server, SQL, PHP and scripts. It also refuses every link with | ~ < or > there: names of campaigns use only letters, numbers, - and _.' ),
			'fw_6g_block_request'              => $on + $new + array( 'step' => '6g', 'words' => '6G: bad addresses', 'why' => 'It refuses pages such as /backup.sql, and also every address with a comma or a colon in it.' ),
			'fw_6g_block_referrers'            => $on + $new + array( 'step' => '6g', 'words' => '6G: bad referrers', 'why' => 'It refuses visits that say they come from two known spam websites.' ),
			'fw_6g_block_agents'               => $on + $new + array( 'step' => '6g', 'words' => '6G: bad robots', 'why' => 'It refuses programs such as sqlmap, and also everything that calls itself python.' ),
			'fw_6g_block_request_methods'      => array( 'want' => array( 'DEBUG', 'MOVE', 'TRACK' ) ) + $new + array( 'step' => '6g', 'words' => '6G: bad kinds of questions', 'why' => 'Not PUT: WordPress itself uses that.', 'good' => static function ( $is ) {
				return is_array( $is ) && ! array_diff( array( 'DEBUG', 'MOVE', 'TRACK' ), $is ) && ! in_array( 'PUT', $is, true );
			} ),
			'enable_login_lockdown'            => $on + $new + array( 'step' => 'login', 'words' => 'lock the login after wrong passwords', 'why' => 'Else robots can guess for ever. While it is locked, nobody with the same internet address can log in: in an office that is everybody there.' ),
			'max_login_attempts'               => array( 'want' => '5' ) + $new + array( 'step' => 'login', 'words' => 'wrong passwords before that', 'why' => 'Enough for a person who mistypes.', 'strict' => self::between( 1, 4 ) ),
			'retry_time_period'                => array( 'want' => '5' ) + $new + array( 'step' => 'login', 'words' => 'within so many minutes', 'why' => 'The usual time.', 'good' => self::between( 5, 60 ), 'strict' => self::between( 61, PHP_INT_MAX ) ),
			// The plugin locks for 3 x this time x (wrong passwords + 1), but never longer than the next one. With 5 wrong passwords,
			// 30 minutes and a longest lock of a day somebody who mistypes is locked out for 10 hours (measured). So a new website gets 60 minutes.
			'lockout_time_length'              => array( 'want' => '30' ) + $new + array( 'step' => 'login', 'words' => 'time of a lock in minutes', 'why' => 'The plugin makes it longer after each wrong password.', 'good' => self::between( 15, 60 ), 'strict' => self::between( 61, PHP_INT_MAX ) ),
			'max_lockout_time_length'          => array( 'want' => '60' ) + $new + array( 'step' => 'login', 'words' => 'longest lock in minutes', 'why' => 'Long for a robot, and a person can log in again soon.', 'good' => self::between( 15, 60 ), 'strict' => self::between( 61, PHP_INT_MAX ) ),
			'allow_unlock_requests'            => $off + $new + array( 'step' => 'login', 'words' => 'locked people can unlock themselves by email', 'why' => 'The lock ends by itself.' ),
			'set_generic_login_msg'            => $on + $new + array( 'step' => 'login', 'words' => 'the same message for a wrong name and a wrong password', 'why' => 'Else a robot learns which names exist.' ),
			'enforce_strong_password'          => $on + $new + array( 'step' => 'password', 'words' => 'only strong passwords', 'why' => 'It counts when somebody chooses a new one.' ),
			'hibp_user_profile_update'         => $on + $new + array( 'step' => 'password', 'words' => 'no leaked password in the profile', 'why' => 'The first ones that robots try.' ),
			'http_password_reset'              => $on + $new + array( 'step' => 'password', 'words' => 'no leaked password after "Lost your password?"', 'why' => 'The first ones that robots try.' ),
			'disable_file_editing'             => $on + $new + array( 'step' => 'password', 'words' => 'no editing of PHP files in wp-admin', 'why' => 'A hacker with a login would use it first.' ),
			'prevent_site_display_inside_frame' => $on + $new + array( 'step' => 'frame', 'words' => 'other websites cannot show this one in a frame', 'why' => 'It stops tricks with hidden buttons.' ),
			'enable_automated_fcd_scan'        => $on + $new + array( 'step' => 'scan', 'words' => 'look for changed files', 'why' => 'A hack changes files.' ),
			'fcd_scan_frequency'               => array( 'want' => '1' ) + $new + array( 'step' => 'scan', 'words' => 'days between two looks', 'why' => 'Once a day.' ),
			'fcd_scan_interval'                => array( 'want' => '1' ) + $new + array( 'step' => 'scan', 'words' => 'hours, days or weeks', 'why' => 'Once a day.', 'say' => static function ( $is ) {
				$all = array( 'hours', 'days', 'weeks' );
				return isset( $all[ (int) $is ] ) ? $all[ (int) $is ] : '"' . $is . '"';
			} ),
			'fcd_exclude_filetypes'            => self::lines( self::TYPES ) + $new + array( 'step' => 'scan', 'words' => 'file types that it leaves out', 'why' => 'Images and PDF files run no code.' ),
			'fcd_exclude_files'                => self::lines( self::SKIP ) + $new + array( 'step' => 'scan', 'words' => 'folders that it leaves out', 'why' => 'They change every day.' ),
			// Must stay off. On a new installation they are.
			'disallow_unauthorized_rest_requests' => $off + $new + array( 'step' => 'off', 'words' => 'block REST requests', 'why' => 'Contact forms stop working.' ),
			'enable_404_IP_lockout'            => $off + $new + array( 'step' => 'off', 'words' => 'lock out visitors after pages that do not exist', 'why' => 'It hits normal visitors.' ),
			'enable_forced_logout'             => $off + $new + array( 'step' => 'off', 'words' => 'log everybody out after some time', 'why' => 'Editors lose their work.' ),
			'copy_protection'                  => $off + $new + array( 'step' => 'off', 'words' => 'copy protection', 'why' => 'It annoys visitors and protects nothing.' ),
			'prevent_hotlinking'               => $off + $new + array( 'step' => 'off', 'words' => 'hotlink protection', 'why' => 'Images are missing in Google and in shared links.' ),
			'fw_ban_post_blank_headers'        => $off + $new + array( 'step' => 'offfile', 'words' => 'refuse messages without browser details', 'why' => 'It can stop the messages of payment companies.' ),
			'fw_deny_bad_query_strings'        => $off + $new + array( 'step' => 'offfile', 'words' => 'deny bad queries', 'why' => 'It breaks normal addresses.' ),
			'fw_advanced_char_string_filter'   => $off + $new + array( 'step' => 'offfile', 'words' => 'advanced character filter', 'why' => 'It breaks normal addresses.' ),
			'fw_block_fake_googlebots'         => $off + $new + array( 'step' => 'offfile', 'words' => 'block fake Googlebots', 'why' => 'It can block the real one.' ),
			// A person has a reason for these, or somebody would be locked out without them.
			'enable_whitelisting'              => $off + array( 'kind' => 'show', 'words' => 'login only from listed addresses', 'why' => 'Whoever has a new address cannot log in.' ),
			'site_lockout'                     => $off + array( 'kind' => 'show', 'words' => 'website closed for visitors', 'why' => 'Is it still needed?' ),
			'enable_custom_rules'              => $off + array( 'kind' => 'show', 'words' => 'rules of your own', 'why' => 'Somebody must know what they do.' ),
		);
		// Somebody uses it: then it is a question, and the reason stands beside the button.
		$out['disable_application_password'] = $on + ( self::has_apps() ? array( 'kind' => 'click', 'more' => 'apps' ) : $safe ) + array( 'step' => 'apps', 'words' => 'no application passwords', 'why' => 'They get past the protection of the login page.' );
		$out['fw_enable_pingback_firewall']  = $on + ( class_exists( 'Jetpack' ) ? array( 'kind' => 'show' ) : $new ) + array( 'step' => 'xmlrpc', 'words' => 'close xmlrpc.php', 'why' => class_exists( 'Jetpack' ) ? 'Jetpack needs it, so it stays open here.' : 'Robots guess passwords there.' );
		$is   = self::read( array( 'enable_automated_fcd_scan', 'fcd_scan_interval', 'enable_login_lockdown' ) );
		$out += self::lists() + self::gate() + self::only();
		$proxy = GuardNgin_Standard_Proxy::signs( self::method() );
		if ( $proxy && self::locks( true ) ) {
			$out[ self::LOCK ] = $off + array( 'kind' => 'click', 'more' => 'unlock', 'step' => 'lock', 'why' => GuardNgin_Standard_Proxy::needs( $proxy ) ) + $out[ self::LOCK ];
		} elseif ( $proxy && ! $is[ self::LOCK ] ) {
			$out[ self::LOCK ] = array( 'kind' => 'click', 'more' => 'lock', 'step' => 'lock', 'why' => GuardNgin_Standard_Proxy::needs( $proxy ) ) + $out[ self::LOCK ];
		} elseif ( self::waits() ) {
			unset( $out[ self::LOCK ] ); // Not known whether it may come: also() says so.
		}
		if ( $is['enable_automated_fcd_scan'] && '0' === (string) $is['fcd_scan_interval'] ) {
			// It looks more than once a day. That is never made worse.
			unset( $out['fcd_scan_frequency'], $out['fcd_scan_interval'] );
		}
		$why = self::closed();
		foreach ( $why ? self::LINES : array() as $name ) {
			$out[ $name ] = array( 'kind' => 'show', 'why' => $why ) + $out[ $name ];
		}
		return $out;
	}

	/**
	 * Two lists of addresses. Their switches count in the score of the plugin, and with empty lists they do nothing else. So no text says that
	 * they protect more. A list with something in it and its switch off: somebody wants that.
	 *
	 * @return array Settings.
	 */
	private static function lists() {
		$is  = self::read( array( 'lockdown_enable_whitelisting', 'lockdown_allowed_ip_addresses', 'enable_blacklisting', 'banned_ip_addresses', 'banned_user_agents' ) );
		$on  = array( 'want' => '1', 'kind' => 'safe', 'stays' => true, 'step' => 'lists' );
		$out = array();
		if ( $is['lockdown_enable_whitelisting'] || '' === trim( (string) $is['lockdown_allowed_ip_addresses'] ) ) {
			$out['lockdown_enable_whitelisting'] = $on + array( 'words' => 'list of addresses that are never locked', 'why' => 'Only for the score of the plugin: an empty list changes nothing.' );
		}
		if ( $is['enable_blacklisting'] || '' === trim( $is['banned_ip_addresses'] . $is['banned_user_agents'] ) ) {
			$why                           = 'Only for the score of the plugin: empty lists change nothing.';
			$out['fw_enable_blacklisting'] = $on + array( 'words' => 'lists of blocked addresses and programs, in the firewall', 'why' => $why );
			$out['enable_blacklisting']    = $on + array( 'words' => 'lists of blocked addresses and programs', 'why' => $why );
		}
		return $out;
	}

	/**
	 * New accounts wait for an approval. Not a part of the standard. Where it is on and visitors can make an account, it keeps every new customer
	 * out: a person decides.
	 *
	 * @return array Settings.
	 */
	private static function gate() {
		if ( ! self::read( array( self::GATE ) )[ self::GATE ] || ! self::has_members() ) {
			return array();
		}
		$many = self::waiting();
		return array( self::GATE => array( 'want' => '', 'kind' => 'click', 'more' => 'approval', 'always' => true, 'step' => 'approval', 'words' => 'new accounts wait for an approval', 'why' => $many ? ( 1 === $many ? '1 account is' : $many . ' accounts are' ) . ' waiting now.' : 'Nobody is waiting now.' ) );
	}

	/**
	 * Settings that fit only while something is true. When that ends, GuardNgin switches its own ones off again, with the button "ended". The
	 * ones of a person stay. What could not be read changes nothing.
	 *
	 * @return array Settings.
	 */
	private static function only() {
		$own    = GuardNgin_Standard::state( 'aios' )['own'];
		$kind   = 'default_captcha';
		$is     = self::read( array( $kind, 'enable_registration_page_captcha', 'enable_lost_password_captcha', 'enable_spambot_detecting', 'fw_forbid_proxy_comments', 'disable_rss_and_atom_feeds' ) );
		$others = array_filter( self::read( self::SUMS ) );
		// The kind is one for all CAPTCHAs. Another kind needs keys and a service outside, and a CAPTCHA that is on without a kind would start now.
		$free    = 'simple-math' === $is[ $kind ] || ( in_array( $is[ $kind ], array( '', 'none' ), true ) && ! $others );
		$plugin  = self::has_plugin();
		$open    = self::has_members();
		$readers = self::has_readers();
		$shop    = 'There is a shop or a plugin for members now.';
		$posts   = self::has_posts();
		$proxy   = GuardNgin_Standard_Proxy::comments();
		// What "no comments through a proxy" refuses is gone without a trace, and nobody looks into Spam. So nobody may be able to write a comment.
		$reviews = GuardNgin_Comments::reviews();
		$write   = $reviews ? true : self::has_open_comments();
		$talk    = $reviews ? 'This shop has reviews.' : ( $write ? 'Comments are open here now.' : '' );
		// Why it does not fit any more, whether it may be switched on, and what it is. Neither of the first two = it stays as it is.
		$all = array(
			'enable_registration_page_captcha' => array( $plugin ? $shop : '', $free && ! $open, 'sum', 'small sum on the registration page', 'Nobody sees it while the registration is closed. It stops robots when somebody opens it.' ),
			'enable_lost_password_captcha'     => array( $plugin ? $shop : ( $readers ? 'People who do not work on the website have an account here now.' : '' ), $free && ! $open && false === $readers, 'sum', 'small sum on "Lost your password?"', 'It stops robots that send emails about a new password. Who forgot the password sees it, nobody else.' ),
			'enable_spambot_detecting'         => array( $talk, false === $write, 'robots', 'comments of robots go to Spam', 'Comments are closed everywhere here, so only robots try it, and nothing is deleted. GuardNgin switches it off as soon as somebody opens them.' ),
			'fw_forbid_proxy_comments'         => array( $talk ? $talk : ( false === $proxy ? 'Visitors come through a proxy, so every comment would be refused.' : '' ), false === $write && true === $proxy, 'proxies', 'no comments through a proxy', 'Comments are closed everywhere here, so only robots try it. GuardNgin switches it off as soon as somebody opens them.' ),
			'disable_rss_and_atom_feeds'       => array( $posts ? 'There are posts now.' : ( $plugin ? $shop : '' ), false === $posts && ! $open, 'feed', 'no news feed (RSS)', 'There are no posts, so it is empty.' ),
		);
		$out = array();
		foreach ( $all as $name => $a ) {
			$one = array( 'step' => $a[2], 'words' => $a[3] );
			if ( $a[0] ) {
				if ( $is[ $name ] && isset( $own[ $name ] ) ) {
					$out[ $name ] = array( 'want' => '', 'kind' => 'click', 'more' => 'ended', 'why' => $a[0] ) + $one;
				}
			} elseif ( $a[1] ) {
				$out[ $name ] = array( 'want' => '1', 'kind' => 'new', 'ends' => true, 'why' => $a[4] ) + $one;
			}
		}
		$words = array( 'step' => 'sum', 'words' => 'kind of CAPTCHA', 'say' => static function ( $value ) {
			$all = array( 'simple-math' => 'a small sum', 'none' => 'none', '' => 'none', 'cloudflare-turnstile' => 'Cloudflare Turnstile', 'google-recaptcha-v2' => 'Google reCAPTCHA' );
			return isset( $all[ $value ] ) ? $all[ $value ] : '"' . $value . '"';
		} );
		$sums  = array_intersect_key( $out, array_flip( array( 'enable_registration_page_captcha', 'enable_lost_password_captcha' ) ) );
		if ( in_array( '1', array_column( $sums, 'want' ), true ) ) {
			$out = array( $kind => array( 'want' => 'simple-math', 'kind' => 'new', 'ends' => true, 'why' => 'It needs no keys and no service outside.' ) + $words ) + $out;
		} elseif ( $sums && ! $others && 'simple-math' === $is[ $kind ] && isset( $own[ $kind ] ) ) {
			$out[ $kind ] = array( 'want' => 'none', 'kind' => 'click', 'more' => 'ended', 'why' => 'Nothing uses it any more.' ) + $words;
		}
		if ( isset( $out['enable_spambot_detecting'] ) && $out['enable_spambot_detecting']['want'] ) {
			$part = array( 'kind' => 'new', 'ends' => true, 'step' => 'robots' );
			$out += array(
				'spam_comments_should'      => $part + array( 'want' => '1', 'words' => 'what happens with them', 'why' => 'In Spam a person can still find a real one.', 'say' => static function ( $value ) {
					return $value ? 'marked as Spam' : 'thrown away';
				} ),
				'spambot_detect_usecookies' => $part + array( 'want' => '', 'words' => 'a cookie for everybody who sees a comment form', 'why' => 'It is not needed for that.' ),
			);
		}
		return $out;
	}

	/** @return array */
	public static function buttons() {
		return array(
			'approval' => array(
				'title' => 'Let new customers log in without an approval',
				'says'  => 'New customers must wait for an approval before they can log in',
				'why'   => 'All-In-One Security holds every new account back until somebody approves it, also the account of a customer. After the click everybody who has registered can log in, also robots that made an account. When only some of them are real, approve these instead: AIOS > User Security > Manual approval.',
				'who'   => 'you',
				'now'   => array( __CLASS__, 'waiting' ),
			),
			'lock'     => array(
				'title' => 'Lock the login after wrong passwords, although there are signs of a proxy',
				'says'  => 'The login is not locked after wrong passwords, because there are signs of a proxy',
				'why'   => 'Behind a proxy all visitors can have the same address. Then one robot that guesses passwords locks everybody out of the login page. So GuardNgin does not switch the lock on by itself here. When All-In-One Security knows the real address, it does.',
			),
			'unlock'   => array(
				'title' => 'Switch the lock of the login page off, because there are signs of a proxy',
				'says'  => 'One robot could lock everybody out of the login page',
				'why'   => 'GuardNgin has set the lock after wrong passwords, and now there are signs of a proxy: all visitors can have the same address. So GuardNgin switches the lock off by itself.',
				'auto'  => true,
				'done'  => 'The login page is not locked any more after wrong passwords: there are signs of a proxy, and one robot could have locked everybody out. GuardNgin sets the lock again when All-In-One Security knows the real address of a visitor.',
			),
			'ended'    => array(
				'title' => 'Switch off what does not fit this website any more in All-In-One Security',
				'says'  => 'Settings of All-In-One Security that do not fit this website any more',
				'why'   => 'GuardNgin has set them while comments were closed and nobody registered or wrote posts here. That has changed, so GuardNgin switches them off by itself.',
				'auto'  => true,
				'done'  => 'What did not fit this website any more is off in All-In-One Security.',
			),
			'apps'     => array(
				'title' => 'Switch application passwords off in All-In-One Security',
				'why'   => 'Somebody made an application password on this website. An app or another service can use it. It cannot log in any more after this. Look first: Users > the profile > Application Passwords, "Last used".',
			),
		);
	}

	/**
	 * Why do lines in .htaccess not work here?
	 *
	 * @return string Empty = they do.
	 */
	private static function closed() {
		$file = GuardNgin_Headers::file();
		$text = GuardNgin_Htaccess::read( $file );
		return null === $text ? 'This website has no .htaccess.' : GuardNgin_Htaccess::blocked( $file );
	}

	/**
	 * Nobody has switched anything on.
	 *
	 * @return bool
	 */
	public static function fresh() {
		$all = GuardNgin_Lock::fresh( self::OPTION );
		if ( ! is_array( $all ) || get_option( 'aios_completed_onboarding' ) ) {
			return false;
		}
		foreach ( $all as $name => $value ) {
			if ( preg_match( '~^aiowps_(?:enable|disable|prevent|block|remove|enforce|hibp|copy|site_lockout)~', $name ) && ! empty( $value ) && 'aiowps_enable_debug' !== $name ) {
				return false;
			}
		}
		return isset( $all['aiowps_enable_login_lockdown'] );
	}

	/**
	 * The file with the settings of the firewall. It answers a visitor with nothing: its first line stops PHP.
	 *
	 * @return array|null file, start (before the settings), all (settings). Null = it cannot be read.
	 */
	private static function file() {
		$own  = isset( $GLOBALS['aiowps_firewall_config'] ) ? $GLOBALS['aiowps_firewall_config'] : null;
		$file = is_object( $own ) && method_exists( $own, 'get_file_content_prefix' ) && method_exists( $own, '__toString' ) ? (string) $own : '';
		$text = $file ? GuardNgin_Htaccess::read( $file ) : null;
		if ( ! is_string( $text ) ) {
			return null;
		}
		$start = $own::get_file_content_prefix();
		$all   = 0 === strpos( $text, $start ) ? json_decode( substr( $text, strlen( $start ) ), true ) : null;
		return is_array( $all ) ? compact( 'file', 'start', 'all', 'text' ) : null;
	}

	/**
	 * Read settings.
	 *
	 * @param array $names Names.
	 * @return array
	 */
	public static function read( $names ) {
		$all  = GuardNgin_Lock::fresh( self::OPTION );
		$file = preg_grep( '~^' . self::FILE . '~', $names ) ? self::file() : null;
		$out  = array();
		foreach ( $names as $name ) {
			if ( 0 === strpos( $name, self::FILE ) ) {
				$key          = self::START . substr( $name, strlen( self::FILE ) );
				$out[ $name ] = $file ? ( isset( $file['all'][ $key ] ) ? $file['all'][ $key ] : '' ) : null;
				$out[ $name ] = 'fw_6g_block_request_methods' === $name && '' === $out[ $name ] ? array() : $out[ $name ];
			} else {
				$out[ $name ] = is_array( $all ) ? ( isset( $all[ self::START . $name ] ) ? $all[ self::START . $name ] : '' ) : null;
			}
		}
		return $out;
	}

	/**
	 * Write settings.
	 *
	 * @param array $values Name => value.
	 * @throws RuntimeException When the file of the firewall cannot be written.
	 */
	public static function write( $values ) {
		global $aio_wp_security;
		$option = array();
		$fire   = array();
		foreach ( $values as $name => $value ) {
			if ( 0 === strpos( $name, self::FILE ) ) {
				$fire[ self::START . substr( $name, strlen( self::FILE ) ) ] = is_array( $value ) ? $value : (bool) $value;
			} else {
				$option[ self::START . $name ] = $value;
			}
		}
		if ( $fire ) {
			$file = self::file();
			if ( ! $file || ! GuardNgin_Htaccess::put( $file['file'], $file['start'] . wp_json_encode( $fire + $file['all'] ), $file['text'] ) ) {
				throw new RuntimeException( 'The file with the settings of the firewall could not be written.' );
			}
		}
		if ( $option ) {
			// The plugin saves all settings as it knows them, so first the ones of now.
			$all = GuardNgin_Lock::fresh( self::OPTION );
			update_option( self::OPTION, $option + ( is_array( $all ) ? $all : array() ) );
			$aio_wp_security->configs->load_config();
		}
	}

	/**
	 * What .htaccess must hold with some settings.
	 *
	 * @param array $values Name => value that is not saved yet.
	 * @return array|null file, was, text, lines. Null = there is nothing to write.
	 */
	private static function htaccess( $values = array() ) {
		global $aio_wp_security;
		if ( self::closed() ) {
			return null;
		}
		$own = $aio_wp_security->configs;
		GuardNgin_Lock::fresh( self::OPTION );
		$own->load_config();
		foreach ( $values as $name => $value ) {
			0 === strpos( $name, self::FILE ) || $own->set_value( self::START . $name, $value );
		}
		$lines = array_map( 'trim', explode( "\n", trim( (string) AIOWPSecurity_Utility_Htaccess::getrules() ) ) );
		$own->load_config();
		$lines = array_filter( (array) apply_filters( 'aios_htaccess_rules_before_writing', $lines ), 'strlen' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- the one of that plugin.
		$file  = GuardNgin_Headers::file();
		$was   = GuardNgin_Htaccess::read( $file );
		$rest  = preg_replace( self::BLOCK, '', $was );
		return array( 'file' => $file, 'was' => $was, 'lines' => array_values( $lines ), 'text' => ( $lines ? implode( "\n", $lines ) . "\n\n" : '' ) . ltrim( $rest, "\n" ) );
	}

	/**
	 * Its lines in .htaccess go when it is switched off, and arrive() does not let it write them again without a test.
	 *
	 * @param array $is Name => value.
	 * @return array Names.
	 */
	public static function torn( $is ) {
		$to = self::htaccess();
		return $to && $to['lines'] && ! preg_match( self::BLOCK, $to['was'] ) ? array_keys( array_filter( array_intersect_key( $is, array_flip( self::LINES ) ) ) ) : array();
	}

	/**
	 * Try the new lines in a folder of their own.
	 *
	 * @param array $names Names.
	 * @param array $new   Name => value.
	 * @return string
	 */
	public static function before( $names, $new ) {
		if ( ! array_intersect( $names, self::LINES ) ) {
			return '';
		}
		$to = self::htaccess( $new );
		if ( ! $to || ! $to['lines'] ) {
			return $to ? '' : 'WordPress may not change the file .htaccess.';
		}
		$is = GuardNgin_Htaccess::try_lines( $to['lines'] );
		if ( null === $is ) {
			return GuardNgin_Standard::SILENT;
		}
		return $is ? '' : 'This server does not accept these lines in .htaccess.';
	}

	/**
	 * Write .htaccess and clear the pages that show it.
	 *
	 * @param array $names Names.
	 * @throws RuntimeException When .htaccess cannot be written.
	 */
	public static function after( $names ) {
		if ( array_intersect( $names, self::LINES ) ) {
			$to = self::htaccess();
			if ( $to && $to['text'] !== $to['was'] && ! GuardNgin_Htaccess::put( $to['file'], $to['text'], $to['was'] ) ) {
				throw new RuntimeException( 'The file .htaccess could not be written.' );
			}
		}
		if ( in_array( 'remove_wp_generator_meta_info', $names, true ) && function_exists( 'rocket_clean_domain' ) ) {
			GuardNgin_Fixes::rocket_pages();
		}
		if ( in_array( self::LOCK, $names, true ) && ! get_option( 'aios_completed_onboarding' ) ) {
			self::no_welcome();
		}
		if ( in_array( self::LOCK, $names, true ) && ! self::locks() ) {
			self::open_login();
		}
	}

	/**
	 * End the locks that run now, as its own button "Unlock" does. The setting alone does not: whoever is locked out would wait for up to
	 * an hour more. Only locks after wrong passwords, not the ones that a person or another part of the plugin has set.
	 */
	private static function open_login() {
		global $wpdb;
		if ( defined( 'AIOWPSEC_TBL_LOGIN_LOCKOUT' ) ) {
			$wpdb->query( 'UPDATE `' . AIOWPSEC_TBL_LOGIN_LOCKOUT . "` SET `released` = UNIX_TIMESTAMP() WHERE `released` > UNIX_TIMESTAMP() AND ( FIND_IN_SET( 'too_many_failed_logins', `lock_reason` ) OR FIND_IN_SET( 'invalid_username', `lock_reason` ) OR FIND_IN_SET( 'username_blacklisted', `lock_reason` ) )" );
		}
	}

	/**
	 * Some servers read .htaccess late.
	 *
	 * @param array $names Names.
	 * @return int
	 */
	public static function wait( $names ) {
		return array_intersect( $names, self::LINES ) && ! self::closed() ? GuardNgin_Htaccess::SLOW : 0;
	}

	/** Contact forms need this one. @return array */
	public static function pages() {
		return array( rest_url( '' ) );
	}

	/**
	 * An attack must be stopped, and a normal question not.
	 *
	 * @param array $names Names.
	 * @param array $new   Name => value.
	 * @return bool|string|null
	 */
	public static function test( $names, $new ) {
		if ( empty( $new['enable_6g_firewall'] ) ) {
			return true;
		}
		// A normal visit was tested right before this.
		$url = add_query_arg( 'guardngin', (string) wp_rand( 1000, 99999999 ), home_url( '/' ) );
		$own = array( 'own_time' => true /* join 160 */, 'timeout' => GuardNgin_Pace::is_slow() ? GuardNgin_Pace::need() : 8 );
		$try = array(
			'fw_6g_block_agents' => array( $url, $own + array( 'user-agent' => 'sqlmap/1.8 (test of GuardNgin)' ) ), // The name of a program that looks for holes.
			'fw_6g_block_query'  => array( add_query_arg( 'x', rawurlencode( '<script>' ), $url ), $own ),
		);
		foreach ( $try as $name => $one ) {
			$start = time();
			$bad   = empty( $new[ $name ] ) ? 999 : GuardNgin_Tools::get( $one[0], $one[1] )['code'];
			require_once __DIR__ . '/class-guardngin-ad-links.php';
			999 === $bad || GuardNgin_Ad_Links::own( $start ); // This is no visitor.
			if ( $bad < 400 ) {
				return $bad ? 'The firewall let a test attack through.' : null;
			}
		}
		return true;
	}
}
