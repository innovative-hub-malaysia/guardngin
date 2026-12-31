<?php
/**
 * Important changes: noted at once when they go through WordPress, and found by a comparison with a stored picture of
 * the website when they do not (directly in the database or on the disk).
 *
 * The hooks run in every request, so they only look at the change itself and save one small option.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Watch
 */
class GuardNgin_Watch {

	/** The picture: part => key => value, and "open" = changes that nobody has explained. */
	const OPTION = 'guardngin_watch';

	/** Changes that went through WordPress since the last picture: "part:key" => time, value after it. */
	const NOTES = 'guardngin_watch_notes';

	/** The security plugin of our websites. */
	const SECURITY = 'all-in-one-wp-security-and-firewall/wp-security.php';

	/** An unexplained change is shown this long. The event stays longer. */
	const DAYS = 30;

	/** These stay urgent, whoever did it. */
	const URGENT = array( 'watch-admin-new', 'watch-security-off', 'watch-address' );

	/**
	 * Every event: id => type, status, title. No names, addresses or paths in a title: they go into the data. The status
	 * is for a change by somebody who is not known. See event().
	 *
	 * @var array
	 */
	const EVENTS = array(
		'watch-admin-new'        => array( 'user', 'urgent', 'New administrator that is not in the list of known ones' ),
		'watch-admin-known'      => array( 'user', 'info', 'A known person became administrator' ),
		'watch-admin-email'      => array( 'user', 'todo', 'The email address of an administrator was changed' ),
		'watch-admin-password'   => array( 'user', 'todo', 'The password of an administrator was changed' ),
		'watch-plugin-installed' => array( 'plugin', 'todo', 'A plugin was installed' ),
		'watch-plugin-on'        => array( 'plugin', 'todo', 'A plugin was switched on' ),
		'watch-plugin-off'       => array( 'plugin', 'todo', 'A plugin was switched off' ),
		'watch-plugin-deleted'   => array( 'plugin', 'todo', 'A plugin was deleted' ),
		'watch-security-off'     => array( 'plugin', 'urgent', 'The security plugin is off' ),
		'watch-editor-on'        => array( 'problem', 'todo', 'Files can be edited in wp-admin again' ),
		'watch-registration-on'  => array( 'problem', 'todo', 'Anyone can register now' ),
		'watch-address'          => array( 'problem', 'urgent', 'The address of the website was changed' ),
		'watch-site-email'       => array( 'problem', 'todo', 'The administration email was changed' ),
		'watch-file-mu'          => array( 'file', 'todo', 'A file in mu-plugins is new or changed' ),
		'watch-file-loader'      => array( 'file', 'todo', 'A loader file in wp-content is new or changed' ),
		'watch-file-uploads'     => array( 'file', 'todo', 'New PHP file in uploads' ),
	);

	/**
	 * What this request has reported already: one click can fire several hooks.
	 *
	 * @var array
	 */
	private static $done = array();

	/**
	 * Users that were administrator before their rights are saved.
	 *
	 * @var array
	 */
	private static $was = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'update_user_meta', array( __CLASS__, 'before_rights' ), 10, 3 );
		add_action( 'updated_user_meta', array( __CLASS__, 'rights' ), 10, 4 );
		add_action( 'added_user_meta', array( __CLASS__, 'rights' ), 10, 4 );
		add_action( 'granted_super_admin', array( __CLASS__, 'super_admin' ) );
		add_action( 'deleted_user', array( __CLASS__, 'user_gone' ) );
		add_action( 'profile_update', array( __CLASS__, 'profile' ), 10, 2 );
		add_action( 'wp_set_password', array( __CLASS__, 'password' ), 10, 3 );
		add_action( 'activated_plugin', array( __CLASS__, 'plugin_on' ) );
		add_action( 'deactivated_plugin', array( __CLASS__, 'plugin_off' ) );
		add_action( 'deleted_plugin', array( __CLASS__, 'plugin_deleted' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'plugin_installed' ), 10, 2 );
		add_action( 'update_option_users_can_register', array( __CLASS__, 'registration' ), 10, 2 );
		add_action( 'update_site_option_registration', array( __CLASS__, 'network_registration' ), 10, 3 );
		add_action( 'update_option_aio_wp_security_configs', array( __CLASS__, 'editor' ), 10, 2 );
		add_action( 'update_option_siteurl', array( __CLASS__, 'address' ), 10, 3 );
		add_action( 'update_option_home', array( __CLASS__, 'address' ), 10, 3 );
		add_action( 'update_option_admin_email', array( __CLASS__, 'site_email' ), 10, 2 );
	}

	/**
	 * Report one change, once per request.
	 *
	 * Our own work, and what a known administrator does in WordPress, is only written down. Three things stay urgent
	 * whoever did it: a hacker can use the account of a known person.
	 *
	 * @param string $id   Event.
	 * @param array  $data Details.
	 * @param string $key  What was changed, for "once".
	 */
	private static function event( $id, $data, $key = '' ) {
		if ( isset( self::$done[ $id . '|' . $key ] ) || ! class_exists( 'GuardNgin_Events' ) ) {
			return;
		}
		self::$done[ $id . '|' . $key ] = true;
		list( $type, $status, $title ) = self::EVENTS[ $id ];
		if ( ! empty( $data['found'] ) ) {
			// Found by the comparison: whoever is logged in now did not do it.
			$title .= ', not through WordPress';
			$status = 'info' === $status ? 'todo' : $status;
		} elseif ( ! in_array( $id, self::URGENT, true ) && ( self::is_own() || self::by_known() ) ) {
			$status = 'info';
		}
		if ( empty( $data['found'] ) && self::is_own() ) {
			$data['own'] = true;
		}
		GuardNgin_Events::add( $type, $id, $status, $title, $data );
	}

	/**
	 * Is GuardNgin doing this itself?
	 *
	 * @return bool
	 */
	private static function is_own() {
		return is_callable( array( 'GuardNgin_Events', 'is_own' ) ) && GuardNgin_Events::is_own();
	}

	/**
	 * Is a known administrator doing this?
	 *
	 * @return bool
	 */
	private static function by_known() {
		return function_exists( 'wp_get_current_user' ) && is_user_logged_in() && self::is_known( (string) wp_get_current_user()->user_login );
	}

	/**
	 * This change went through WordPress: the next comparison knows it already. Only this one thing, and only the value
	 * that it has now: when somebody changes the same thing again past WordPress, that is still found.
	 *
	 * @param string $part  Part of the picture.
	 * @param string $key   Key in it.
	 * @param mixed  $value Value after the change, null = it is gone.
	 */
	private static function note( $part, $key, $value ) {
		$notes = get_option( self::NOTES, array() );
		$notes = is_array( $notes ) ? $notes : array();

		$notes[ $part . ':' . $key ] = array( 'time' => time(), 'value' => $value );
		update_option( self::NOTES, array_slice( $notes, -300, null, true ), false );
	}

	/**
	 * An administrator as the picture has it. Only short sums of email and password are kept: enough to see a change,
	 * useless for anything else.
	 *
	 * @param object $u Row of the users table, or WP_User.
	 * @return array
	 */
	private static function person( $u ) {
		return array( 'login' => (string) $u->user_login, 'email' => substr( sha1( strtolower( $u->user_email ) ), 0, 12 ), 'pass' => substr( sha1( $u->user_pass ), 0, 12 ) );
	}

	/**
	 * Note a user in the present state.
	 *
	 * @param int  $user  User.
	 * @param bool $admin Administrator now?
	 */
	private static function note_user( $user, $admin ) {
		$u = $admin ? get_userdata( $user ) : false;
		self::note( 'admins', $user, $u ? self::person( $u ) : null );
	}

	/**
	 * An email address as the picture has it.
	 *
	 * @param string $email Address.
	 * @return string
	 */
	private static function mail_sum( $email ) {
		return GuardNgin_Maillog::mask( $email ) . ' ' . substr( sha1( strtolower( $email ) ), 0, 12 );
	}

	/**
	 * Is this person in the list of known administrators?
	 *
	 * @param string $login User name.
	 * @return bool
	 */
	private static function is_known( $login ) {
		return in_array( strtolower( $login ), array_map( 'strtolower', (array) GuardNgin_Settings::get( 'approved_admins' ) ), true );
	}

	/**
	 * Are these the saved rights of an administrator?
	 *
	 * @param mixed $rights Value of the user meta.
	 * @return bool
	 */
	private static function is_admin_rights( $rights ) {
		return is_array( $rights ) && ! empty( $rights['administrator'] );
	}

	/**
	 * Before the rights of a user are saved: what are they now?
	 *
	 * @param int    $row  Row.
	 * @param int    $user User.
	 * @param string $key  Meta key.
	 */
	public static function before_rights( $row, $user, $key ) {
		global $wpdb;
		if ( $wpdb->get_blog_prefix() . 'capabilities' === $key ) {
			self::$was[ $user ] = self::is_admin_rights( get_user_meta( $user, $key, true ) );
		}
	}

	/**
	 * The rights of a user were saved.
	 *
	 * @param int    $row  Row.
	 * @param int    $user User.
	 * @param string $key  Meta key.
	 * @param mixed  $now  New rights.
	 */
	public static function rights( $row, $user, $key, $now ) {
		global $wpdb;
		if ( $wpdb->get_blog_prefix() . 'capabilities' !== $key ) {
			return;
		}
		$was = ! empty( self::$was[ $user ] );
		$is  = self::is_admin_rights( $now );
		unset( self::$was[ $user ] );
		if ( $was !== $is ) {
			self::note_user( $user, $is );
		}
		if ( $is && ! $was ) {
			self::new_admin( $user );
		}
	}

	/**
	 * A new administrator of the whole network.
	 *
	 * @param int $user User.
	 */
	public static function super_admin( $user ) {
		self::new_admin( $user );
	}

	/**
	 * Report a new administrator.
	 *
	 * @param int $user User.
	 */
	private static function new_admin( $user ) {
		$u     = get_userdata( $user );
		$login = $u ? (string) $u->user_login : '';
		self::event( self::is_known( $login ) ? 'watch-admin-known' : 'watch-admin-new', array( 'login' => $login, 'user_id' => (int) $user ), $user );
	}

	/**
	 * A deleted user is no surprise for the next comparison.
	 *
	 * @param int $user User.
	 */
	public static function user_gone( $user ) {
		self::note( 'admins', $user, null );
	}

	/**
	 * Is this user an administrator?
	 *
	 * @param WP_User|false $u User.
	 * @return bool
	 */
	private static function is_administrator( $u ) {
		return $u && ( in_array( 'administrator', (array) $u->roles, true ) || ( is_multisite() && is_super_admin( $u->ID ) ) );
	}

	/**
	 * A profile was saved.
	 *
	 * @param int    $user User.
	 * @param object $old  User data before.
	 */
	public static function profile( $user, $old ) {
		$u = get_userdata( $user );
		if ( ! self::is_administrator( $u ) || ! is_object( $old ) ) {
			return;
		}
		$who = array( 'login' => $u->user_login, 'user_id' => (int) $user );
		if ( strtolower( $u->user_email ) !== strtolower( $old->user_email ) ) {
			self::note_user( $user, true );
			self::event( 'watch-admin-email', $who + array( 'from' => GuardNgin_Maillog::mask( $old->user_email ), 'to' => GuardNgin_Maillog::mask( $u->user_email ) ), $user );
		}
		if ( $u->user_pass !== $old->user_pass ) {
			self::note_user( $user, true );
			self::event( 'watch-admin-password', $who, $user );
		}
	}

	/**
	 * A password was set. WordPress also does this at a login, to save the same password in a newer way: no news.
	 *
	 * @param string      $password The password. Never kept.
	 * @param int         $user     User.
	 * @param object|null $old      User data before, since WordPress 6.7.
	 */
	public static function password( $password, $user, $old = null ) {
		$u = get_userdata( $user );
		if ( ! self::is_administrator( $u ) ) {
			return;
		}
		self::note_user( $user, true );
		if ( doing_filter( 'authenticate' ) || ( is_object( $old ) && ! empty( $old->user_pass ) && wp_check_password( $password, $old->user_pass ) ) ) {
			return;
		}
		self::event( 'watch-admin-password', array( 'login' => $u->user_login, 'user_id' => (int) $user ), $user );
	}

	/**
	 * Name of a plugin, for the data of an event.
	 *
	 * @param string $file Folder/file.php.
	 * @return array
	 */
	private static function plugin( $file ) {
		$path = WP_PLUGIN_DIR . '/' . $file;
		$name = is_file( $path ) ? get_file_data( $path, array( 'name' => 'Plugin Name' ) )['name'] : '';
		return array( 'plugin' => $file, 'name' => $name );
	}

	/**
	 * Folder of a plugin, or the file of a plugin without a folder.
	 *
	 * @param string $file Folder/file.php.
	 * @return string
	 */
	private static function folder( $file ) {
		return strtok( $file, '/' );
	}

	/**
	 * A plugin was switched on.
	 *
	 * @param string $file Plugin.
	 */
	public static function plugin_on( $file ) {
		self::note( 'active', $file, 1 );
		self::event( 'watch-plugin-on', self::plugin( $file ), $file );
	}

	/**
	 * A plugin was switched off.
	 *
	 * @param string $file Plugin.
	 */
	public static function plugin_off( $file ) {
		self::note( 'active', $file, null );
		if ( self::SECURITY === $file ) {
			// It kept the file editor closed.
			self::note( 'settings', 'editor', 1 );
		}
		self::event( self::SECURITY === $file ? 'watch-security-off' : 'watch-plugin-off', self::plugin( $file ), $file );
	}

	/**
	 * A plugin was deleted.
	 *
	 * @param string $file Plugin.
	 * @param bool   $gone It worked.
	 */
	public static function plugin_deleted( $file, $gone = true ) {
		if ( $gone ) {
			self::note( 'plugins', self::folder( $file ), null );
			self::note( 'active', $file, null );
			self::event( 'watch-plugin-deleted', array( 'plugin' => $file, 'name' => '' ), $file );
		}
	}

	/**
	 * A plugin was installed. Updates are not reported here.
	 *
	 * @param object $upgrader Installer of WordPress.
	 * @param array  $what     type, action.
	 */
	public static function plugin_installed( $upgrader, $what ) {
		if ( ! is_array( $what ) || ! isset( $what['type'], $what['action'] ) || 'plugin' !== $what['type'] || 'install' !== $what['action'] ) {
			return;
		}
		$folder = isset( $upgrader->result ) && is_array( $upgrader->result ) && ! empty( $upgrader->result['destination_name'] ) ? (string) $upgrader->result['destination_name'] : '';
		if ( '' !== $folder ) {
			self::note( 'plugins', $folder, 1 );
			self::event( 'watch-plugin-installed', array( 'plugin' => $folder, 'name' => isset( $upgrader->new_plugin_data['Name'] ) ? sanitize_text_field( $upgrader->new_plugin_data['Name'] ) : '' ), $folder );
		}
	}

	/**
	 * Registration was changed.
	 *
	 * @param mixed $old Before.
	 * @param mixed $new Now.
	 */
	public static function registration( $old, $new ) {
		self::note( 'settings', 'register', $new ? 1 : 0 );
		if ( $new && ! $old ) {
			self::event( 'watch-registration-on', array() );
		}
	}

	/**
	 * Registration of a network was changed.
	 *
	 * @param string $name Option.
	 * @param mixed  $new  Now.
	 * @param mixed  $old  Before.
	 */
	public static function network_registration( $name, $new, $old ) {
		$open = array( 'user', 'all' );
		if ( in_array( $new, $open, true ) && ! in_array( $old, $open, true ) ) {
			self::event( 'watch-registration-on', array() );
		}
	}

	/**
	 * The settings of All-In-One Security were saved: is the file editor open now?
	 *
	 * @param mixed $old Before.
	 * @param mixed $new Now.
	 */
	public static function editor( $old, $new ) {
		$off = static function ( $c ) {
			return is_array( $c ) && ! empty( $c['aiowps_disable_file_editing'] );
		};
		if ( $off( $old ) === $off( $new ) ) {
			return;
		}
		self::note( 'settings', 'editor', $off( $new ) ? 0 : 1 );
		if ( $off( $old ) ) {
			self::event( 'watch-editor-on', array() );
		}
	}

	/**
	 * Address without http or https and www: that change is normal.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function bare( $url ) {
		return untrailingslashit( preg_replace( '~^https?://(www\.)?~', '', strtolower( trim( (string) $url ) ) ) );
	}

	/**
	 * The site address was changed.
	 *
	 * @param string $old  Before.
	 * @param string $new  Now.
	 * @param string $name siteurl or home.
	 */
	public static function address( $old, $new, $name = 'home' ) {
		if ( self::bare( $old ) !== self::bare( $new ) ) {
			self::note( 'settings', $name, self::bare( $new ) );
			self::event( 'watch-address', array( 'from' => (string) $old, 'to' => (string) $new ) );
		}
	}

	/**
	 * The administration email was changed.
	 *
	 * @param string $old Before.
	 * @param string $new Now.
	 */
	public static function site_email( $old, $new ) {
		self::note( 'settings', 'admin_email', self::mail_sum( $new ) );
		self::event( 'watch-site-email', array( 'from' => GuardNgin_Maillog::mask( $old ), 'to' => GuardNgin_Maillog::mask( $new ) ) );
	}

	/**
	 * May this run write anything?
	 *
	 * @return bool
	 */
	private static function readonly() {
		return defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY;
	}

	/**
	 * The website now, read past WordPress: a hack can change what WordPress answers.
	 *
	 * @return array Part => key => value. A part that could not be read is null. A part that belongs to the main site of a
	 *               network is not in the list on the other sites.
	 */
	public static function look() {
		$now = array( 'admins' => self::admins() ) + self::options();
		if ( is_main_site() ) {
			$now['plugins'] = self::names( WP_PLUGIN_DIR );
			$now['mu']      = is_dir( WPMU_PLUGIN_DIR ) ? self::sums( self::names( WPMU_PLUGIN_DIR ), WPMU_PLUGIN_DIR ) : array();
			$now['loaders'] = self::sums( array_fill_keys( array( 'advanced-cache.php', 'object-cache.php', 'db.php', 'db-error.php', 'maintenance.php', 'fatal-error-handler.php', 'install.php', 'sunrise.php' ), 1 ), WP_CONTENT_DIR );
		}
		return $now;
	}

	/**
	 * Administrators, by SQL.
	 *
	 * @return array|null User number => login and a sum of email and password, each.
	 */
	private static function admins() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT u.ID, u.user_login, u.user_email, u.user_pass FROM $wpdb->usermeta m JOIN $wpdb->users u ON u.ID = m.user_id WHERE m.meta_key = %s AND m.meta_value LIKE %s", $wpdb->get_blog_prefix() . 'capabilities', '%' . $wpdb->esc_like( '"administrator"' ) . '%' ) );
		$out  = array();
		foreach ( (array) $rows as $u ) {
			$out[ (int) $u->ID ] = self::person( $u );
		}
		// A website without any administrator does not exist: then the question failed.
		return $out ? $out : null;
	}

	/**
	 * Settings and active plugins, by SQL.
	 *
	 * @return array settings, active.
	 */
	private static function options() {
		global $wpdb;
		$row = array();
		foreach ( (array) $wpdb->get_results( "SELECT option_name, option_value FROM $wpdb->options WHERE option_name IN ( 'siteurl', 'home', 'admin_email', 'users_can_register', 'active_plugins', 'aio_wp_security_configs' )" ) as $r ) {
			$row[ $r->option_name ] = (string) $r->option_value;
		}
		if ( ! isset( $row['siteurl'], $row['home'], $row['active_plugins'] ) ) {
			return array( 'settings' => null, 'active' => null );
		}
		$list   = @unserialize( $row['active_plugins'], array( 'allowed_classes' => false ) ); // phpcs:ignore
		$aios   = isset( $row['aio_wp_security_configs'] ) ? @unserialize( $row['aio_wp_security_configs'], array( 'allowed_classes' => false ) ) : array(); // phpcs:ignore
		$active = is_array( $list ) ? array_fill_keys( array_map( 'strval', $list ), 1 ) : null;
		if ( null !== $active && is_multisite() && is_main_site() ) {
			$active += array_fill_keys( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ), 1 );
		}
		// The security plugin closes the editor itself, so its setting counts only while it is active.
		$aios_on = isset( $active[ self::SECURITY ] ) || ( is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ self::SECURITY ] ) );
		$closed  = $aios_on ? ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) || ! empty( $aios['aiowps_disable_file_editing'] ) : defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT;
		return array(
			'settings' => array(
				'siteurl'     => self::bare( $row['siteurl'] ),
				'home'        => self::bare( $row['home'] ),
				'admin_email' => isset( $row['admin_email'] ) ? self::mail_sum( $row['admin_email'] ) : '',
				'register'    => empty( $row['users_can_register'] ) ? 0 : 1,
				'editor'      => $closed ? 0 : 1,
			),
			'active'   => $active,
		);
	}

	/**
	 * Folders and PHP files directly in a folder.
	 *
	 * @param string $dir Folder.
	 * @return array|null Name => 1. Null when it could not be read.
	 */
	private static function names( $dir ) {
		$list = is_readable( $dir ) ? scandir( $dir ) : false;
		if ( ! is_array( $list ) ) {
			return null;
		}
		$out = array();
		foreach ( $list as $name ) {
			if ( '.' !== $name[0] && 'index.php' !== $name && ( is_dir( $dir . '/' . $name ) || 'php' === strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) ) {
				$out[ $name ] = 1;
			}
		}
		return $out;
	}

	/**
	 * Sum of each file. The loader of a known firewall counts as one that never changes.
	 *
	 * @param array|null $names Name => 1.
	 * @param string     $dir   Folder.
	 * @return array|null
	 */
	private static function sums( $names, $dir ) {
		$out = array();
		foreach ( (array) $names as $name => $one ) {
			$file = $dir . '/' . $name;
			if ( is_file( $file ) ) {
				$sum          = is_readable( $file ) ? md5_file( $file ) : 'closed';
				$out[ $name ] = GuardNgin_Check_Security::firewall_of( $file ) ? 'known' : $sum;
			} elseif ( is_dir( $file ) ) {
				$out[ $name ] = 'folder';
			}
		}
		return null === $names ? null : $out;
	}

	/**
	 * Compare the website with the picture, report what nobody did in WordPress, and keep the new picture.
	 *
	 * The first time a part is seen it is only kept. A part that could not be read keeps its old picture, so that the
	 * change is found when it can be read again.
	 *
	 * @param array $now  Part => key => value, of look() or PHP files in uploads.
	 * @param int   $time Time when the look started: notes that are younger wait for the next comparison.
	 * @return array open = unexplained changes, first = parts seen for the first time, unread = parts that could not be read.
	 */
	public static function compare( $now, $time = 0 ) {
		$all   = get_option( self::OPTION, array() );
		$all   = is_array( $all ) ? $all : array();
		$notes = get_option( self::NOTES, array() );
		$notes = is_array( $notes ) ? $notes : array();
		$open  = isset( $all['open'] ) && is_array( $all['open'] ) ? $all['open'] : array();
		$parts = isset( $all['parts'] ) && is_array( $all['parts'] ) ? $all['parts'] : array();
		$looks = isset( $all['looks'] ) && is_array( $all['looks'] ) ? $all['looks'] : array();
		$time  = $time ? $time : time();
		$out   = array( 'open' => array(), 'first' => array(), 'unread' => array() );
		$news  = array();
		foreach ( $now as $part => $new ) {
			if ( null === $new ) {
				$out['unread'][] = $part;
				continue;
			}
			if ( ! isset( $parts[ $part ] ) ) {
				$out['first'][] = $part;
			} else {
				$old = $parts[ $part ];
				foreach ( array_keys( $old + $new ) as $key ) {
					$a = isset( $old[ $key ] ) ? $old[ $key ] : null;
					$b = isset( $new[ $key ] ) ? $new[ $key ] : null;
					$n = $part . ':' . $key;
					// The same, or changed in WordPress to exactly this.
					if ( $a === $b || ( isset( $notes[ $n ]['time'] ) && $notes[ $n ]['value'] === $b ) ) {
						continue;
					}
					$id = self::name_of( $part, $key, $a, $b );
					if ( $id ) {
						$news[ $id ][]              = array( 'part' => $part, 'key' => $key );
						$open[ $part . ':' . $key ] = array( 'id' => $id, 'part' => $part, 'key' => $key, 'time' => time(), 'value' => $b );
					}
				}
				foreach ( $open as $n => $o ) {
					$is = isset( $new[ $o['key'] ] ) ? $new[ $o['key'] ] : null;
					if ( $o['part'] === $part && ( $is !== $o['value'] || self::explained( $o ) ) ) {
						unset( $open[ $n ] );
					}
				}
			}
			$parts[ $part ] = $new;
			$looks[ $part ] = isset( $looks[ $part ] ) ? 2 : 1;
			foreach ( $notes as $n => $when ) {
				if ( 0 === strpos( $n, $part . ':' ) && $when['time'] <= $time ) {
					unset( $notes[ $n ] );
				}
			}
		}
		$out['open'] = array_values( $open );
		if ( self::readonly() ) {
			return $out;
		}
		update_option( self::OPTION, array( 'time' => time(), 'parts' => $parts, 'looks' => $looks, 'open' => $open ), false );
		update_option( self::NOTES, $notes, false );
		foreach ( $news as $id => $list ) {
			$keys = array();
			foreach ( array_slice( $list, 0, 8 ) as $one ) {
				$word   = self::word( $one['part'], $one['key'], $now );
				$keys[] = strlen( $word ) > 100 ? '...' . substr( $word, -97 ) : $word;
			}
			self::event( $id, array( 'found' => 'check', 'count' => count( $list ), 'what' => $keys ), 'found' );
		}
		return $out;
	}

	/**
	 * Which event is this difference?
	 *
	 * @param string $part Part.
	 * @param string $key  Key.
	 * @param mixed  $a    Before, null = it was not there.
	 * @param mixed  $b    Now, null = it is gone.
	 * @return string Empty = not interesting.
	 */
	private static function name_of( $part, $key, $a, $b ) {
		switch ( $part ) {
			case 'admins':
				if ( null === $b ) {
					return '';
				}
				if ( null === $a || $a['login'] !== $b['login'] ) {
					return self::is_known( $b['login'] ) ? 'watch-admin-known' : 'watch-admin-new';
				}
				return $a['email'] !== $b['email'] ? 'watch-admin-email' : 'watch-admin-password';
			case 'plugins':
				return null === $b ? 'watch-plugin-deleted' : 'watch-plugin-installed';
			case 'active':
				return null === $b ? ( self::SECURITY === $key ? 'watch-security-off' : 'watch-plugin-off' ) : 'watch-plugin-on';
			case 'mu':
				return null === $b || 'known' === $b ? '' : 'watch-file-mu';
			case 'loaders':
				return null === $b || 'known' === $b || self::by_cache( $key ) ? '' : 'watch-file-loader';
			case 'uploads':
				return null === $b ? '' : 'watch-file-uploads';
		}
		$words = array( 'siteurl' => 'watch-address', 'home' => 'watch-address', 'admin_email' => 'watch-site-email' );
		if ( isset( $words[ $key ] ) ) {
			return $words[ $key ];
		}
		return $b ? ( 'register' === $key ? 'watch-registration-on' : 'watch-editor-on' ) : '';
	}

	/**
	 * WP Rocket writes its loader file again with every change of its settings: that is no news.
	 *
	 * @param string $name File in wp-content.
	 * @return bool
	 */
	private static function by_cache( $name ) {
		if ( 'advanced-cache.php' !== $name || ! GuardNgin_Tools::active( 'wp-rocket/wp-rocket.php' ) ) {
			return false;
		}
		$text = (string) @file_get_contents( WP_CONTENT_DIR . '/' . $name ); // phpcs:ignore
		// Its own file loads the plugin and nothing else. Code that decodes or runs something is not from WP Rocket.
		return false !== strpos( $text, 'WP_ROCKET' ) && ! preg_match( '~\b(ev[a]l|assert|create_function|base64_[d]ecode|gz\w+|str_rot13|hex2bin|curl_\w+|fsockopen)\s*\(|\$_(POST|REQUEST|COOKIE)|https?://(?![\w.-]*wp-rocket\.me)~i', $text );
	}

	/**
	 * Has somebody explained this change since, or is it too old?
	 *
	 * @param array $o Open change.
	 * @return bool
	 */
	private static function explained( $o ) {
		return $o['time'] < time() - self::DAYS * DAY_IN_SECONDS || ( in_array( $o['id'], array( 'watch-admin-new', 'watch-admin-known' ), true ) && self::is_known( $o['value']['login'] ) );
	}

	/**
	 * What was changed, as a person knows it.
	 *
	 * @param string $part Part.
	 * @param string $key  Key.
	 * @param array  $now  The website now, for the login name.
	 * @return string
	 */
	private static function word( $part, $key, $now ) {
		if ( 'admins' === $part ) {
			return isset( $now['admins'][ $key ]['login'] ) ? $now['admins'][ $key ]['login'] : 'user ' . $key;
		}
		$words = array( 'siteurl' => 'WordPress address', 'home' => 'site address', 'admin_email' => 'administration email', 'register' => 'registration', 'editor' => 'file editor' );
		return 'settings' === $part && isset( $words[ $key ] ) ? $words[ $key ] : (string) $key;
	}

	/**
	 * Is there a part that was seen only once? Then nothing was compared yet.
	 *
	 * @return bool
	 */
	public static function is_first() {
		$all = get_option( self::OPTION, array() );
		return empty( $all['looks'] ) || in_array( 1, $all['looks'], true );
	}

	/**
	 * Unexplained changes, for the check: title of the event => what was changed.
	 *
	 * @return array
	 */
	public static function open() {
		$all = get_option( self::OPTION, array() );
		$out = array();
		foreach ( isset( $all['open'] ) && is_array( $all['open'] ) ? $all['open'] : array() as $o ) {
			$now = 'admins' === $o['part'] ? array( 'admins' => array( $o['key'] => $o['value'] ) ) : array();

			$out[ self::EVENTS[ $o['id'] ][2] ][] = self::word( $o['part'], $o['key'], $now ) . ' (' . wp_date( 'Y-m-d', $o['time'] ) . ')';
		}
		return $out;
	}

	/**
	 * Somebody looked at the unexplained changes and knows them. For a button later.
	 */
	public static function known() {
		$all = get_option( self::OPTION, array() );
		if ( is_array( $all ) && ! self::readonly() ) {
			$all['open'] = array();
			update_option( self::OPTION, $all, false );
		}
	}
}
