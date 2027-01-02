<?php
/**
 * lane activity. The Activity log: who logged in, and who changed what. For the page History.
 *
 * Only people who can work in wp-admin. Visitors and customers of a shop are never in it, and nothing that somebody typed. What GuardNgin does itself
 * stands in the other places of History.
 *
 * Loaded on every request, because a change can happen anywhere. Here are only the names of the hooks, and none of them runs when a visitor opens a
 * page. GuardNgin_Noted writes down what one of them says, and GuardNgin_Activities has the table.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Activity
 */
class GuardNgin_Activity {

	/** Hook => how many values of it are needed. */
	const HOOKS = array(
		// Logins.
		'wp_login'                        => 2,
		'wp_login_failed'                 => 1,
		'wp_logout'                       => 1,
		// People.
		'user_register'                   => 1,
		'set_user_role'                   => 3,
		'add_user_role'                   => 2,
		'remove_user_role'                => 2,
		'granted_super_admin'             => 1,
		'revoked_super_admin'             => 1,
		'deleted_user'                    => 3,
		'profile_update'                  => 2,
		'wp_set_password'                 => 3,
		// Pages, posts, products and media.
		'transition_post_status'          => 3,
		'deleted_post'                    => 2,
		'delete_attachment'               => 1,
		// Plugins, designs and WordPress.
		'activated_plugin'                => 1,
		'deactivate_plugin'               => 1,
		'deactivated_plugin'              => 1,
		'delete_plugin'                   => 1,
		'deleted_plugin'                  => 2,
		'switch_theme'                    => 2,
		'delete_theme'                    => 1,
		'deleted_theme'                   => 2,
		'upgrader_pre_install'            => 2,
		'upgrader_install_package_result' => 2,
		'_core_updated_successfully'      => 1,
		// Settings.
		'wp_create_nav_menu'              => 1,
		'wp_update_nav_menu'              => 1,
		'pre_delete_term'                 => 2,
		'wp_delete_nav_menu'              => 1,
		'customize_save_after'            => 1,
		'et_epanel_changing_options'      => 0,
		'update_option_home'              => 3,
		'update_option_siteurl'           => 3,
		'update_option_admin_email'       => 3,
		'update_option_users_can_register' => 3,
		'update_option_default_role'      => 3,
		'update_option_permalink_structure' => 3,
		'update_option_blog_public'       => 3,
		'update_option_blogname'          => 3,
		'update_option_show_on_front'     => 3,
		'update_option_page_on_front'     => 3,
		// Files with what is on the website.
		'export_wp'                       => 1,
		'wp_privacy_personal_data_erased' => 1,
	);

	/** Hooks. */
	public static function init() {
		foreach ( self::HOOKS as $name => $n ) {
			add_filter( $name, GuardNgin_Quiet::hook( static function ( ...$args ) use ( $name ) {
				self::heard( $name, $args );
				return isset( $args[0] ) ? $args[0] : null; // Some of them are filters.
			} ), '_core_updated_successfully' === $name ? 5 : 20, max( 1, $n ) ); // WordPress leaves for its page "About" at 10.
		}
		// This one runs for every option, also in the request of a visitor. So only where settings are saved.
		foreach ( array( 'admin_init', 'rest_api_init' ) as $name ) {
			add_action( $name, array( __CLASS__, 'settings' ) );
		}
		// The text that WordPress proposes for the privacy policy.
		add_action( 'admin_init', GuardNgin_Quiet::hook( static function () {
			if ( ! wp_doing_ajax() && function_exists( 'wp_add_privacy_policy_content' ) ) {
				wp_add_privacy_policy_content( 'GuardNgin', '<p>When somebody who works on this website logs in, GuardNgin keeps the user name, the time and the internet address. The internet address is deleted after 90 days, and the rest after a year.</p>' );
			}
		} ), 10, 0 );
		// The table, when GuardNgin was installed or updated. Later the nights take out what is too old.
		foreach ( array( 'add_option_' . GuardNgin_Schedule::VERSION, 'update_option_' . GuardNgin_Schedule::VERSION, GuardNgin_Schedule::HOOK ) as $name ) {
			add_action( $name, GuardNgin_Quiet::hook( static function () {
				if ( ! self::readonly() && GuardNgin_Quiet::load( 'activities' ) ) {
					GuardNgin_Maillog::tidy();
					GuardNgin_Activities::tidy();
				}
			} ), 2, 0 );
		}
		// WordPress asks these only on its pages for personal data.
		foreach ( array( 'exporters', 'erasers' ) as $what ) {
			add_filter( 'wp_privacy_personal_data_' . $what, GuardNgin_Quiet::hook( static function ( $all ) use ( $what ) {
				if ( is_array( $all ) && GuardNgin_Quiet::load( 'activities' ) ) {
					$all['guardngin-activity'] = 'exporters' === $what ? array( 'exporter_friendly_name' => 'GuardNgin: Activity log', 'callback' => array( 'GuardNgin_Activities', 'export' ) ) : array( 'eraser_friendly_name' => 'GuardNgin: Activity log', 'callback' => array( 'GuardNgin_Activities', 'erase' ) );
				}
				return $all;
			} ) );
		}
		// A website of a network is deleted.
		add_filter( 'wpmu_drop_tables', GuardNgin_Quiet::hook( static function ( $all ) {
			return is_array( $all ) ? array_merge( $all, array( $GLOBALS['wpdb']->prefix . 'guardngin_activity' ) ) : $all;
		} ) );
	}

	/** Settings are saved in this request, perhaps. */
	public static function settings() {
		remove_action( 'updated_option', array( __CLASS__, 'option' ) );
		add_action( 'updated_option', array( __CLASS__, 'option' ), 20, 3 );
	}

	/**
	 * An option was saved: widgets, or the settings of Divi?
	 *
	 * @param string $name Option.
	 * @param mixed  $old  Value before.
	 * @param mixed  $new  Value now.
	 */
	public static function option( $name, $old = null, $new = null ) {
		if ( is_string( $name ) && ( 0 === strpos( $name, 'widget_' ) || in_array( $name, array( 'sidebars_widgets', 'et_divi', 'et_extra' ), true ) ) && ! GuardNgin_Quiet::over() ) {
			GuardNgin_Quiet::run(
				static function () use ( $name, $old, $new ) {
					self::heard( 'updated_option', array( $name, $old, $new ) );
				}
			);
		}
	}

	/**
	 * Something happened. Not when GuardNgin does it itself.
	 *
	 * @param string $name Hook.
	 * @param array  $args Its values.
	 */
	private static function heard( $name, $args ) {
		if ( ! self::readonly() && ! GuardNgin_Events::is_own() && GuardNgin_Quiet::load( 'noted' ) ) {
			GuardNgin_Noted::hear( $name, $args );
		}
	}

	/**
	 * join 1.7.0: GuardNgin itself did something that belongs into this log, because a person clicked or by itself. No hook says it.
	 *
	 * @param string $act   What was done, see GuardNgin_Activity_Page::ACTS.
	 * @param string $thing With what, such as plugin:folder/file.php.
	 * @param string $name  Its name.
	 * @param string $more  More about it.
	 * @param int    $user  Number of the person who clicked. 0 = nobody.
	 * @param string $who   Whose work it is without a person: self or cli.
	 * @param bool   $now   Write it at once, and not at the end of the request.
	 */
	public static function did( $act, $thing, $name, $more, $user = 0, $who = 'self', $now = false ) {
		if ( self::readonly() || GuardNgin_Quiet::over() ) {
			return;
		}
		GuardNgin_Quiet::run(
			static function () use ( $act, $thing, $name, $more, $user, $who, $now ) {
				if ( GuardNgin_Quiet::load( 'noted' ) ) {
					GuardNgin_Noted::did( $act, $thing, $name, $more, $user, $who );
					$now && GuardNgin_Noted::write();
				}
			}
		);
	}

	/**
	 * May nothing be saved?
	 *
	 * @return bool
	 */
	private static function readonly() {
		return defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY;
	}
}
