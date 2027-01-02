<?php
/**
 * lane activity. What one hook says becomes one line of the Activity log: who, what, which one.
 *
 * All lines of a request are collected and written once, at its end. Twenty pages that are deleted together are twenty lines in one question to the
 * database, and five hundred are one line with a number. A value is never kept: no password, no text of a page, no value of a setting, only its name.
 *
 * Loaded when something happened, see GuardNgin_Activity.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Noted
 */
class GuardNgin_Noted {

	/** One of these, and a person works in wp-admin. A customer of a shop or a subscriber has none of them. */
	const RIGHTS = array( 'edit_posts', 'edit_pages', 'upload_files', 'manage_options', 'manage_woocommerce', 'list_users', 'edit_theme_options', 'activate_plugins', 'moderate_comments' );

	/** Kinds of content that no visitor can open at an address of their own, and that people change all the same. */
	const TYPES = array( 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'et_pb_layout', 'et_template', 'et_header_layout', 'et_body_layout', 'et_footer_layout', 'shop_coupon', 'wpcf7_contact_form' );

	/** Option => its name. */
	const SETTINGS = array(
		'home'                => 'Website address',
		'siteurl'             => 'WordPress address',
		'admin_email'         => 'Administration email address',
		'users_can_register'  => 'Everybody can register',
		'default_role'        => 'Role of a new user',
		'permalink_structure' => 'Permalinks',
		'blog_public'         => 'Visible for search engines',
		'blogname'            => 'Site title',
		'show_on_front'       => 'Homepage',
		'page_on_front'       => 'Homepage',
	);

	/** More of the same than this in one request are one line with their number. */
	const MANY = 20;

	/** Names of settings in one line. */
	const NAMES = 5;

	/** Lines of this request: key => line. @var array */
	private static $lines = array();

	/** What is needed later in the same request: names of what goes, versions from before. @var array */
	private static $before = array();

	/** User => is this an account of the maintenance? @var array */
	private static $care = array();

	/** Domain of the author of GuardNgin. @var string|null */
	private static $home = null;

	/** Is the end of this request planned? @var bool */
	private static $waits = false;

	/**
	 * A hook was called.
	 *
	 * @param string $hook Name.
	 * @param array  $x    Its values.
	 */
	public static function hear( $hook, $x ) {
		$x += array( null, null, null );
		switch ( $hook ) {
			case 'wp_login':
				$x[1] instanceof WP_User && self::enters( $x[1] ) && self::add( 'login', '', '', '', $x[1], self::ip() );
				break;
			case 'wp_login_failed':
				$name = is_string( $x[0] ) ? $x[0] : '';
				$user = '' === $name ? false : get_user_by( 'login', $name );
				$user = $user || ! strpos( $name, '@' ) ? $user : get_user_by( 'email', $name );
				$user && self::enters( $user ) && self::add( 'login-no', '', '', '', $user, '', '', 'none' ); // Nobody knows who typed it.
				break;
			case 'wp_logout':
				$user = get_userdata( (int) $x[0] );
				$user && self::enters( $user ) && self::add( 'logout', '', '', '', $user );
				break;
			case 'user_register':
			case 'set_user_role':
			case 'add_user_role':
			case 'remove_user_role':
			case 'granted_super_admin':
			case 'revoked_super_admin':
			case 'deleted_user':
			case 'profile_update':
			case 'wp_set_password':
				self::people( $hook, $x );
				break;
			case 'transition_post_status':
				self::content( $x[0], $x[1], $x[2] );
				break;
			case 'deleted_post':
				self::content( 'gone', is_object( $x[1] ) ? $x[1]->post_status : '', $x[1] );
				break;
			case 'delete_attachment':
				if ( ! self::may_note() || 'upgrader' === get_post_meta( (int) $x[0], '_wp_attachment_context', true ) ) {
					break; // The second one: the zip file of a plugin that somebody uploaded. WordPress takes it away after that.
				}
				$file = (string) get_post_meta( (int) $x[0], '_wp_attached_file', true );
				self::add( 'media-gone', 'media:' . (int) $x[0], '' === $file ? get_the_title( (int) $x[0] ) : basename( $file ) );
				break;
			case 'export_wp':
				$what = is_array( $x[0] ) && isset( $x[0]['content'] ) && is_string( $x[0]['content'] ) ? $x[0]['content'] : 'all';
				self::add( 'export', '', '', 'all' === $what ? 'All content' : self::label( $what, true ) );
				break;
			case 'wp_privacy_personal_data_erased':
				self::add( 'erased' );
				break;
			case 'activated_plugin':
			case 'deactivate_plugin':
			case 'deactivated_plugin':
			case 'delete_plugin':
			case 'deleted_plugin':
			case 'switch_theme':
			case 'delete_theme':
			case 'deleted_theme':
			case 'upgrader_pre_install':
			case 'upgrader_install_package_result':
			case '_core_updated_successfully':
				self::parts( $hook, $x );
				break;
			default:
				self::settings( $hook, $x );
		}
	}

	/**
	 * join 1.7.0: see GuardNgin_Activity::did().
	 *
	 * @param string $act   What was done.
	 * @param string $thing With what.
	 * @param string $name  Its name.
	 * @param string $more  More about it.
	 * @param int    $user  Number of the person who clicked. 0 = nobody.
	 * @param string $who   Whose work it is without a person: self or cli.
	 */
	public static function did( $act, $thing, $name, $more, $user, $who ) {
		$user = $user ? get_userdata( $user ) : false;
		self::add( $act, $thing, $name, $more, $user ? $user : null, '', '', $user ? '' : $who );
	}

	// ---------------------------------------------------------------- Kinds of changes.

	/**
	 * Users. Only those who can work in wp-admin, before the change or after it.
	 *
	 * @param string $hook Hook.
	 * @param array  $x    Its values.
	 */
	private static function people( $hook, $x ) {
		$id   = (int) ( 'wp_set_password' === $hook ? $x[1] : $x[0] );
		$user = 'deleted_user' === $hook ? $x[2] : get_userdata( $id );
		if ( ! $user instanceof WP_User ) {
			return;
		}
		$thing = 'user:' . $id;
		$name  = $user->user_login;
		if ( in_array( $hook, array( 'set_user_role', 'add_user_role', 'remove_user_role' ), true ) ) {
			self::role( $hook, $user, (string) $x[1], array_filter( (array) $x[2], 'is_string' ) );
			return;
		}
		if ( 'granted_super_admin' === $hook || 'revoked_super_admin' === $hook ) {
			self::add( 'user-role', $thing, $name, 'granted_super_admin' === $hook ? 'Super Admin' : 'Not Super Admin any more' );
			return;
		}
		if ( ! self::enters( $user ) ) {
			return;
		}
		if ( 'user_register' === $hook ) {
			self::add( 'user-new', $thing, $name, self::roles( $user->roles ) );
			if ( isset( self::$before[ "roles $id" ] ) ) {
				unset( self::$lines[ self::$before[ "roles $id" ][1] ], self::$before[ "roles $id" ] ); // WordPress has said that before.
			}
		} elseif ( 'deleted_user' === $hook ) {
			self::add( 'user-gone', $thing, $name, self::roles( $user->roles ), null, '', GuardNgin_Quiet::load( 'activities' ) ? GuardNgin_Activities::sum( $user->user_email ) : '' );
		} elseif ( 'profile_update' === $hook && is_object( $x[1] ) ) {
			strtolower( $user->user_email ) === strtolower( (string) $x[1]->user_email ) || self::add( 'user-email', $thing, $name );
			$user->user_pass === (string) $x[1]->user_pass || self::add( 'password', $thing, $name );
		} elseif ( 'wp_set_password' === $hook && ! doing_filter( 'authenticate' ) ) {
			// At a login WordPress saves the same password in a newer way: that is no change.
			self::add( 'password', $thing, $name );
		}
	}

	/**
	 * Other roles. One user can have several, and WordPress says each step of a change: the line has what was there first and what is there now.
	 *
	 * @param string  $hook Hook.
	 * @param WP_User $user User, as they are now.
	 * @param string  $role The role that came or went.
	 * @param array   $old  Roles before, only with "set_user_role": that is the last step.
	 */
	private static function role( $hook, $user, $role, $old ) {
		$key = 'roles ' . $user->ID;
		$now = array_values( array_filter( (array) $user->roles ) );
		if ( 'set_user_role' === $hook ) {
			$now = array_filter( array( $role ) );
			$was = array_values( $old );
			if ( $was === $now ) {
				return;
			}
		} elseif ( isset( self::$before[ $key ] ) ) {
			$was = self::$before[ $key ][0];
		} else {
			$was = 'add_user_role' === $hook ? array_values( array_diff( $now, array( $role ) ) ) : array_merge( $now, array( $role ) );
		}
		if ( isset( self::$before[ $key ] ) ) {
			unset( self::$lines[ self::$before[ $key ][1] ] );
		}
		$more                 = $was ? self::roles( $was ) . ' to ' . self::roles( $now ) : self::roles( $now );
		self::$before[ $key ] = array( $was, self::key( 'user-role', 'user:' . $user->ID, $more ) );
		if ( ( array_diff( $was, $now ) || array_diff( $now, $was ) ) && ( self::enters( $user ) || self::role_enters( array_merge( $was, $now ) ) ) ) {
			self::add( 'user-role', 'user:' . $user->ID, $user->user_login, $more );
		}
	}

	/**
	 * A page, post, product or another piece of content.
	 *
	 * @param string $new  Its state now, "gone" = deleted.
	 * @param string $old  Its state before.
	 * @param object $post Post.
	 */
	private static function content( $new, $old, $post ) {
		if ( ! is_object( $post ) || in_array( $new, array( 'auto-draft', 'inherit' ), true ) || ( 'gone' === $new && in_array( $old, array( 'auto-draft', 'inherit' ), true ) ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		$label = self::label( $post->post_type );
		if ( '' === $label || ! self::may_note( 'publish' === $new && 'publish' !== $old || 'gone' === $new ) ) {
			return;
		}
		$act = 'changed';
		if ( 'gone' === $new ) {
			$act = 'gone';
		} elseif ( 'trash' === $new || 'trash' === $old ) {
			$act = $new === $old ? '' : ( 'trash' === $new ? 'trashed' : 'back' );
		} elseif ( $new !== $old && 'publish' === $new ) {
			$act = 'published';
		} elseif ( $new !== $old && 'publish' === $old ) {
			$act = 'hidden'; // Also "private": visitors do not see it.
		} elseif ( in_array( $old, array( 'new', 'auto-draft' ), true ) ) {
			$act = 'made';
		}
		$thing = 'post:' . $post->post_type . ':' . (int) $post->ID;
		// The same save can say it twice. What is new or published is not "changed" too.
		foreach ( 'changed' === $act ? array( 'made', 'published', 'back', 'hidden' ) : array() as $more ) {
			if ( isset( self::$lines[ self::key( $more, $thing, $label ) ] ) ) {
				return;
			}
		}
		'' === $act || self::add( $act, $thing, '' === trim( (string) $post->post_title ) ? '(no title)' : $post->post_title, $label );
	}

	/**
	 * Plugins, designs and WordPress itself.
	 *
	 * @param string $hook Hook.
	 * @param array  $x    Its values.
	 */
	private static function parts( $hook, $x ) {
		if ( '_core_updated_successfully' === $hook ) {
			$from = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '';
			self::add( 'updated', 'core:', 'WordPress', ( '' === $from || $from === (string) $x[0] ? '' : $from . ' to ' ) . $x[0] );
		} elseif ( 'upgrader_pre_install' === $hook || 'upgrader_install_package_result' === $hook ) {
			self::package( 'upgrader_pre_install' === $hook, $x[0], is_array( $x[1] ) ? $x[1] : array() );
		} elseif ( 'switch_theme' === $hook ) {
			self::add( 'theme-on', 'theme:' . get_stylesheet(), (string) $x[0] );
		} elseif ( is_string( $x[0] ) && '' !== $x[0] ) {
			$kind = strpos( $hook, 'theme' ) ? 'theme' : 'plugin';
			$key  = $kind . ':' . $x[0];
			if ( 0 === strpos( $hook, 'delete_' ) ) {
				self::$before[ $key ] = self::header( $key )[0];
			} elseif ( 0 === strpos( $hook, 'deleted_' ) ) {
				false === $x[1] || self::add( $kind . '-gone', $key, isset( self::$before[ $key ] ) ? self::$before[ $key ] : $x[0] );
			} elseif ( 'deactivate_plugin' === $hook ) {
				if ( GUARDNGIN_BASENAME === $x[0] ) {
					// The last line: after this GuardNgin is off, also for the rest of this request.
					self::add( 'plugin-off', $key, self::header( $key )[0] );
					self::write();
				}
			} else {
				self::add( 'activated_plugin' === $hook ? 'plugin-on' : 'plugin-off', $key, self::header( $key )[0] );
			}
		}
	}

	/**
	 * A plugin or design comes: new, or in another version. Translations are no news.
	 *
	 * @param bool  $first  Right before the files change?
	 * @param mixed $result What came out of it.
	 * @param array $extra  What WordPress knows about it.
	 */
	private static function package( $first, $result, $extra ) {
		foreach ( array( 'plugin', 'theme' ) as $kind ) {
			if ( isset( $extra[ $kind ] ) && is_string( $extra[ $kind ] ) ) {
				$key = $kind . ':' . $extra[ $kind ];
				if ( $first ) {
					self::$before[ $key ] = self::header( $key )[1];
				} elseif ( ! is_wp_error( $result ) && ! ( 'plugin:' . GUARDNGIN_BASENAME === $key && ! self::person() ) ) {
					// GuardNgin that updates itself is in "Website changes".
					$was = isset( self::$before[ $key ] ) ? self::$before[ $key ] : '';
					$is  = self::header( $key );
					self::add( 'updated', $key, $is[0], '' === $was || $was === $is[1] ? $is[1] : $was . ' to ' . $is[1] );
				}
				return;
			}
			if ( ! $first && isset( $extra['type'], $extra['action'] ) && $kind === $extra['type'] && 'install' === $extra['action'] && is_array( $result ) && ! empty( $result['destination_name'] ) ) {
				$key = $kind . ':' . $result['destination_name'];
				if ( 'plugin' === $kind && function_exists( 'get_plugins' ) ) {
					$file = key( (array) get_plugins( '/' . $result['destination_name'] ) );
					$key .= $file ? '/' . $file : '';
				}
				$is = self::header( $key );
				// Uploaded over the one that was there.
				self::add( empty( $result['clear_destination'] ) ? $kind . '-new' : 'updated', $key, $is[0], $is[1] );
				return;
			}
		}
	}

	/**
	 * Settings, menus and widgets.
	 *
	 * @param string $hook Hook.
	 * @param array  $x    Its values.
	 */
	private static function settings( $hook, $x ) {
		if ( 0 === strpos( $hook, 'update_option_' ) ) {
			$name = substr( $hook, 14 );
			$say  = in_array( $name, array( 'users_can_register', 'blog_public' ), true ) ? ( $x[1] ? 'Yes' : 'No' ) : '';
			(string) ( is_scalar( $x[0] ) ? $x[0] : '' ) === (string) ( is_scalar( $x[1] ) ? $x[1] : '' ) || self::add( 'setting', 'setting:' . self::SETTINGS[ $name ], self::SETTINGS[ $name ], $say );
			return;
		}
		if ( ! self::may_note() ) {
			return; // Plugins and timers save menus and widgets too.
		}
		if ( 'pre_delete_term' === $hook ) {
			$term = 'nav_menu' === $x[1] ? get_term( (int) $x[0], 'nav_menu' ) : null;
			if ( $term instanceof WP_Term ) {
				self::$before[ 'menu:' . (int) $x[0] ] = $term->name;
			}
		} elseif ( false !== strpos( $hook, 'nav_menu' ) ) {
			$key  = 'menu:' . (int) $x[0];
			$menu = 'wp_delete_nav_menu' === $hook ? null : wp_get_nav_menu_object( (int) $x[0] );
			self::add( $menu ? 'menu' : 'menu-gone', $key, $menu ? $menu->name : ( isset( self::$before[ $key ] ) ? self::$before[ $key ] : '' ) );
		} elseif ( 'customize_save_after' === $hook ) {
			self::names( 'customizer', is_object( $x[0] ) && method_exists( $x[0], 'unsanitized_post_values' ) ? array_keys( (array) $x[0]->unsanitized_post_values() ) : array() );
		} elseif ( 'et_epanel_changing_options' === $hook ) {
			self::$before['divi page'] = true;
		} elseif ( 'updated_option' === $hook && in_array( $x[0], array( 'et_divi', 'et_extra' ), true ) ) {
			// Only on its page of settings: Divi writes into the same option at other times by itself.
			if ( isset( self::$before['divi page'] ) && is_array( $x[1] ) && is_array( $x[2] ) ) {
				$names = array();
				foreach ( $x[2] as $name => $value ) {
					array_key_exists( $name, $x[1] ) && $x[1][ $name ] === $value || $names[] = (string) $name;
				}
				self::names( 'divi', array_merge( $names, array_map( 'strval', array_keys( array_diff_key( $x[1], $x[2] ) ) ) ) );
			}
		} elseif ( 'updated_option' === $hook ) {
			self::add( 'widgets' );
		}
	}

	/**
	 * Settings that are saved together: one line with their names.
	 *
	 * @param string $act   What.
	 * @param array  $names Names, never the values.
	 */
	private static function names( $act, $names ) {
		if ( ! $names ) {
			return;
		}
		foreach ( $names as $k => $name ) {
			// et_divi[accent_color] and divi_accent_color are "accent color" for a person.
			$name        = preg_match( '~^[^\[]+\[([a-z][\w-]*)\]$~i', $name, $m ) && 0 !== strpos( $name, 'sidebars_widgets' ) ? $m[1] : (string) strtok( $name, '[' );
			$names[ $k ] = trim( str_replace( array( '_', '-' ), ' ', (string) preg_replace( '~^(?:et_)?(?:divi|extra)_~', '', $name ) ) );
		}
		$all                  = isset( self::$before[ $act ] ) ? self::$before[ $act ] : array();
		$all                  = array_values( array_unique( array_merge( $all, $names ) ) );
		self::$before[ $act ] = $all;
		$more                 = count( $all ) - self::NAMES;
		foreach ( self::$lines as $key => $line ) {
			if ( $act === $line['act'] ) {
				unset( self::$lines[ $key ] );
			}
		}
		self::add( $act, '', '', implode( ', ', array_slice( $all, 0, self::NAMES ) ) . ( $more > 0 ? ' and ' . $more . ' more' : '' ) );
	}

	// ---------------------------------------------------------------- Who, and which one.

	/**
	 * Can this user work in wp-admin?
	 *
	 * @param WP_User $user User.
	 * @return bool
	 */
	public static function enters( $user ) {
		foreach ( self::RIGHTS as $right ) {
			if ( $user->has_cap( $right ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Could somebody with one of these roles do that?
	 *
	 * @param array $roles Roles.
	 * @return bool
	 */
	private static function role_enters( $roles ) {
		foreach ( $roles as $role ) {
			$role = get_role( $role );
			if ( $role && array_filter( array_intersect_key( (array) $role->capabilities, array_flip( self::RIGHTS ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Names of roles, as WordPress shows them.
	 *
	 * @param array $roles Roles.
	 * @return string
	 */
	private static function roles( $roles ) {
		$all = wp_roles()->get_names();
		$out = array();
		foreach ( array_filter( (array) $roles ) as $role ) {
			$out[] = isset( $all[ $role ] ) ? translate_user_role( $all[ $role ] ) : $role;
		}
		return $out ? implode( ', ', $out ) : 'No role';
	}

	/**
	 * Is this a request that the website sent to itself, to go on with work in the background? It brings the cookie of whoever was there at that moment
	 * along, and that person did not do what happens in it. Action Scheduler and the others all have the same class for it. Only what happens inside its
	 * own hook counts: everybody can write its name into an address, and another plugin does work of that person before it, in "admin_init".
	 *
	 * @return bool
	 */
	private static function is_background() {
		$name = wp_doing_ajax() && isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? 'wp_ajax_' . $_REQUEST['action'] : ''; // phpcs:ignore WordPress.Security -- only compared.
		$hook = '' !== $name && doing_action( $name ) && isset( $GLOBALS['wp_filter'][ $name ] ) && is_object( $GLOBALS['wp_filter'][ $name ] ) ? $GLOBALS['wp_filter'][ $name ]->callbacks : array();
		foreach ( $hook as $list ) {
			foreach ( $list as $one ) {
				if ( is_array( $one['function'] ) && isset( $one['function'][1] ) && 'maybe_handle' === $one['function'][1] ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * The person who is logged in, when they can work in wp-admin.
	 *
	 * @return WP_User|null
	 */
	private static function person() {
		if ( self::is_background() ) {
			return null;
		}
		$user = function_exists( 'wp_get_current_user' ) && is_user_logged_in() ? wp_get_current_user() : null;
		return $user && self::enters( $user ) ? $user : null;
	}

	/**
	 * Is this worth a line? A person did it, or the command line. In the request of a visitor a plugin can write its own content, such as what came in
	 * with a form, and the timer saves thousands of products: that is nobody's work.
	 *
	 * @param bool $timer Also when the timer did it, such as a post that was planned.
	 * @return bool
	 */
	private static function may_note( $timer = false ) {
		return self::person() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( $timer && ( wp_doing_cron() || self::is_background() ) );
	}

	/**
	 * Name of a kind of content.
	 *
	 * @param string $type Kind.
	 * @param bool   $many For many of them.
	 * @return string Empty = not for this list, such as an order, an entry of a form or a media file.
	 */
	private static function label( $type, $many = false ) {
		$is = get_post_type_object( $type );
		if ( ! $is || 'attachment' === $type || ( ! $is->public && ! in_array( $type, self::TYPES, true ) ) ) {
			return $many ? $type : '';
		}
		return (string) ( $many ? $is->labels->name : $is->labels->singular_name );
	}

	/**
	 * Name and version of a plugin or design, out of its file.
	 *
	 * @param string $key plugin:<file> or theme:<folder>.
	 * @return array Name, version. Without a name the folder.
	 */
	private static function header( $key ) {
		list( $kind, $what ) = explode( ':', $key, 2 );
		$file = 'plugin' === $kind ? WP_PLUGIN_DIR . '/' . $what : get_theme_root( $what ) . '/' . $what . '/style.css';
		$is   = GuardNgin_Sight::ask( 'is_file', $file ) ? get_file_data( $file, array( 'name' => 'plugin' === $kind ? 'Plugin Name' : 'Theme Name', 'version' => 'Version' ) ) : array( 'name' => '', 'version' => '' );
		return array( '' === $is['name'] ? (string) strtok( $what, '/' ) : $is['name'], $is['version'] );
	}

	/**
	 * Address of the person who logs in. Nothing when it is only the address of a program in front of the website: everybody has that one.
	 *
	 * @return string
	 */
	private static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? (string) filter_var( $_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP ) : ''; // phpcs:ignore WordPress.Security
		return isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) && ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ? '' : $ip;
	}

	/**
	 * Is this one of the accounts of the maintenance? Its email address is at the address that stands in the file of GuardNgin as its author, and
	 * somebody has confirmed the account on the dashboard. Only the first one is not enough: everybody who can make an account can write any address.
	 *
	 * @param WP_User $user User.
	 * @return bool
	 */
	private static function is_care( $user ) {
		if ( null === self::$home ) {
			$is         = get_file_data( GUARDNGIN_DIR . 'guardngin.php', array( 'by' => 'Author URI' ) );
			self::$home = strtolower( (string) preg_replace( '~^www\.~i', '', (string) wp_parse_url( $is['by'], PHP_URL_HOST ) ) );
		}
		if ( ! isset( self::$care[ $user->ID ] ) ) {
			self::$care[ $user->ID ] = '' !== self::$home && strtolower( (string) substr( (string) strrchr( (string) $user->user_email, '@' ), 1 ) ) === self::$home && GuardNgin_Settings::knows( $user->user_login );
		}
		return self::$care[ $user->ID ];
	}

	// ---------------------------------------------------------------- Lines of this request.

	/**
	 * Key of a line.
	 *
	 * @param string $act   What was done.
	 * @param string $thing With what.
	 * @param string $more  More about it.
	 * @return string
	 */
	private static function key( $act, $thing, $more ) {
		// In a network it can be about another website than the one of this request.
		return $act . '|' . $thing . '|' . $more . ( is_multisite() ? '|' . get_current_blog_id() : '' );
	}

	/**
	 * One line more. The same thing twice in a request is one.
	 *
	 * @param string       $act   What was done, see GuardNgin_Activity_Page::ACTS.
	 * @param string       $thing With what: post:page:12, plugin:folder/file.php.
	 * @param string       $name  Its name.
	 * @param string       $more  More about it, never a value.
	 * @param WP_User|null $user  Who. Null = whoever is logged in.
	 * @param string       $ip    Address, only for a login.
	 * @param string       $mail  Sum of an email address, only for a user who is deleted.
	 * @param string       $who   Whose work, when that is known: none = the user is only the one it is about, self = GuardNgin.
	 */
	private static function add( $act, $thing = '', $name = '', $more = '', $user = null, $ip = '', $mail = '', $who = '' ) {
		$user = $user || in_array( $who, array( 'self', 'cli' ), true ) /* join 1.7.0 */ ? $user : self::person();
		if ( '' === $who && ! $user && ( wp_doing_cron() || self::is_background() ) ) {
			$who = 'wp'; // Also when the server starts the timer on the command line.
		} elseif ( '' === $who && defined( 'WP_CLI' ) && WP_CLI ) {
			$who = 'cli';
		} elseif ( '' === $who ) {
			$who = ! $user ? 'none' : ( self::is_care( $user ) ? 'care' : 'site' );
		}
		self::$lines[ self::key( $act, $thing, $more ) ] = array(
			'act'   => $act,
			'thing' => $thing,
			'name'  => $name,
			'more'  => $more,
			'user'  => $user ? (int) $user->ID : 0,
			'login' => $user ? (string) $user->user_login : '',
			'who'   => $who,
			'blog'  => is_multisite() ? (int) get_current_blog_id() : 0,
			'ip'    => $ip,
			'mail'  => $mail,
			'n'     => 1,
		);
		if ( ! self::$waits ) {
			self::$waits = true;
			add_action( 'shutdown', GuardNgin_Quiet::hook( array( __CLASS__, 'write' ) ), PHP_INT_MAX );
		}
	}

	/** The end of the request: everything in one go. */
	public static function write() {
		$lines        = self::$lines;
		self::$lines  = array();
		self::$waits  = false;
		self::$care   = array();
		self::$before = array();
		if ( ! $lines || ! GuardNgin_Quiet::load( 'activities' ) ) {
			return;
		}
		$acts = array_column( $lines, 'act' );
		if ( array_intersect( array( 'customizer', 'theme-on' ), $acts ) ) {
			$lines = wp_list_filter( $lines, array( 'act' => 'widgets' ), 'NOT' ); // They are saved along.
		}
		$same = array();
		foreach ( $lines as $line ) {
			$same[ $line['blog'] . '|' . $line['act'] . '|' . $line['user'] . '|' . ( preg_match( '~^post:([^:]+):~', $line['thing'], $m ) ? $m[1] : '' ) ][] = $line;
		}
		$out = array();
		foreach ( $same as $some ) {
			if ( count( $some ) > self::MANY ) {
				$type = preg_match( '~^(post:[^:]+:)~', $some[0]['thing'], $m ) ? $m[1] : '';
				$some = array( array( 'thing' => $type, 'name' => '', 'n' => count( $some ) ) + $some[0] );
			}
			$out[ $some[0]['blog'] ] = array_merge( isset( $out[ $some[0]['blog'] ] ) ? $out[ $some[0]['blog'] ] : array(), $some );
		}
		foreach ( $out as $blog => $some ) {
			$other = $blog && (int) get_current_blog_id() !== $blog;
			$other && switch_to_blog( $blog );
			GuardNgin_Activities::put( $some, $other );
			$other && restore_current_blog();
		}
	}
}
