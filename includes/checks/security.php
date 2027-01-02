<?php
/**
 * Module: users, security settings, SSL and headers
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

// GuardNgin_Watch loads this file by itself. And in the request that updates GuardNgin, guardngin_load_checks() is still the one of
// the version before.
foreach ( array( 'sight', 'htaccess', 'headers', 'https', 'includes', 'logins', 'rights', 'memory', /* lane log */ 'copies', 'leftovers', 'old-ini', /* lane 155 */ 'strong', /* lane names */ 'editor', 'editor-off', 'names' ) as $guardngin_file ) {
	require_once dirname( __DIR__ ) . '/class-guardngin-' . $guardngin_file . '.php';
}

/**
 * Class GuardNgin_Check_Security
 */
class GuardNgin_Check_Security {

	const AIOS = 'all-in-one-wp-security-and-firewall/wp-security.php';

	/** lane slow: so often the home page answers with an error before GuardNgin says that it does not open. */
	const HOME = 3;

	/**
	 * All-In-One Security settings that must be on: name => words for a person.
	 *
	 * @return array
	 */
	public static function aios_on() {
		return array(
			'enable_login_lockdown'               => 'login lockout',
			'set_generic_login_msg'               => 'same message for a wrong name or password',
			'enable_rename_login_page'            => 'renamed login page',
			'enable_login_honeypot'               => 'honeypot on the login page',
			'enable_registration_honeypot'        => 'honeypot on the registration page',
			'enforce_strong_password'             => 'strong passwords',
			'hibp_user_profile_update'            => 'refuse leaked passwords',
			'disable_application_password'        => 'application passwords off',
			'disable_file_editing'                => 'PHP file editing off',
			'auto_delete_default_wp_files'        => 'delete default WordPress files',
			'enable_automated_fcd_scan'           => 'file change detection',
			'enable_basic_firewall'               => 'basic firewall',
			'enable_6g_firewall'                  => '6G firewall',
			'enable_pingback_firewall'            => 'XML-RPC closed',
			'block_debug_log_file_access'         => 'debug log blocked',
			'disable_index_views'                 => 'no folder listing',
			'disable_trace_and_track'             => 'no trace',
			'prevent_users_enumeration'           => 'user names hidden',
			'remove_wp_generator_meta_info'       => 'WordPress version hidden',
			'prevent_site_display_inside_frame'   => 'site not shown inside a frame',
		);
	}

	/**
	 * Settings that must stay off: name => what goes wrong.
	 *
	 * @return array
	 */
	public static function aios_off() {
		return array(
			'disallow_unauthorized_rest_requests' => 'block REST requests (contact forms stop working)',
			'ban_post_blank_headers'              => 'ban POST without browser details (can block payment messages)',
			'deny_bad_query_strings'              => 'deny bad queries (breaks normal addresses)',
			'advanced_char_string_filter'         => 'advanced character filter (breaks normal addresses)',
			'block_fake_googlebots'               => 'block fake Googlebots (can block Google)',
			'enable_404_IP_lockout'               => '404 lockout (locks out visitors)',
			'enable_forced_logout'                => 'forced logout',
			'enable_whitelisting'                 => 'login only from listed addresses',
			'copy_protection'                     => 'copy protection',
			'prevent_hotlinking'                  => 'hotlink protection',
			'enable_custom_rules'                 => 'custom rules',
			'site_lockout'                        => 'visitor lockout',
			'on_uninstall_delete_configs'         => 'delete settings on uninstall',
		);
	}

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'users', 'settings', 'loaders', 'aios', 'firewall', 'config_copy', 'website', 'home_page', 'hidden', 'response', 'includes', 'logins', 'https', 'old_addresses' );
	}

	/**
	 * Administrators straight from the database: a hack can hide a user in wp-admin.
	 *
	 * @return array Rows.
	 */
	private static function rows() {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT u.ID, u.user_login, u.display_name, u.user_registered FROM $wpdb->usermeta m JOIN $wpdb->users u ON u.ID = m.user_id WHERE m.meta_key = %s AND m.meta_value LIKE %s", $wpdb->get_blog_prefix() . 'capabilities', '%' . $wpdb->esc_like( '"administrator"' ) . '%' ) );
		// lane 155
		return array_merge( $rows, (array) GuardNgin_Strong::others() );
	}

	/**
	 * Are the administrators known, and does wp-admin show them all?
	 *
	 * @param array|null $rows Rows of rows(), null = ask.
	 * @return array
	 */
	public static function admins( $rows = null ) {
		$rows = null === $rows ? self::rows() : $rows;
		// lane 155: who can do the same without the name. wp-admin has to show these too, with the role that they have.
		$more = array();
		$ids  = array();
		foreach ( $rows as $u ) {
			if ( isset( $u->can ) ) {
				$more[ $u->user_login ] = $u->can;
				$ids[]                  = (int) $u->ID;
			}
		}
		$real = array_unique( array_merge( wp_list_pluck( $rows, 'user_login' ), GuardNgin_Watch::logins() ) );
		$seen = array_merge( wp_list_pluck( get_users( array( 'role' => 'administrator' ) ), 'user_login' ), is_multisite() ? get_super_admins() : array(), $ids ? wp_list_pluck( get_users( array( 'include' => $ids ) ), 'user_login' ) : array() );
		return self::judge_admins( $real, $seen, GuardNgin_Watch::approved(), GuardNgin_Watch::waiting(), wp_list_pluck( $rows, 'user_registered', 'user_login' ), GuardNgin_Watch::alarm(), $more, GuardNgin_Watch::beginners() );
	}

	/**
	 * Accounts.
	 *
	 * @return array
	 */
	public static function users() {
		$t    = 'GuardNgin_Tools';
		$rows = self::rows();
		$out  = self::admins( $rows );
		$name = GuardNgin_Names::item(); // lane names
		if ( $name ) {
			$out[] = $name;
		}
		$subs = count_users();
		$subs = isset( $subs['avail_roles']['subscriber'] ) ? $subs['avail_roles']['subscriber'] : 0;
		if ( $subs ) {
			$out[] = $t::item( 'security-subscribers', self::members() ? 'info' : 'ask', 'Subscribers: ' . $subs, self::members() ? 'The site has a shop or members.' : 'This site has no shop or members, so there should be none. Look at them before you delete anything.' );
		}
		return $out;
	}

	/**
	 * Compare the administrators. Names only in the detail, because titles go out by email.
	 *
	 * @param array $real Logins in the database.
	 * @param array $seen Logins that wp-admin shows.
	 * @param array $ok   Known logins.
	 * @param array $wait Logins from the list of before version 1.3, that a person confirms once.
	 * @param array $made Login => when the account was made.
	 * @param bool  $loud What GuardNgin compares with was changed or deleted.
	 * @param array $more Login => why somebody who is no administrator by name can do the same.
	 * @param array $new  Logins from the first look, when nobody was known yet: GuardNgin asks for each of them once.
	 * @return array
	 */
	public static function judge_admins( $real, $seen, $ok, $wait = array(), $made = array(), $loud = false, $more = array(), $new = array() ) {
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$hid  = array_udiff( $real, $seen, 'strcasecmp' );
		$bad  = array_udiff( $real, $ok, 'strcasecmp' );
		$old  = array_uintersect( $bad, $wait, 'strcasecmp' );
		// lane cache-php: a person says it one name at a time. Who was there from the start is no stranger between two clicks.
		$left = array_uintersect( array_udiff( $bad, $wait, 'strcasecmp' ), $new, 'strcasecmp' );
		$odd  = array_udiff( $bad, $wait, $new, 'strcasecmp' );
		$name = static function ( $list ) use ( $t, $made, $more ) {
			// An account that was made last week between others that are years old: a person sees that at once.
			$all = array();
			foreach ( $list as $login ) {
				$say   = array_filter( array( empty( $made[ $login ] ) ? '' : 'account from ' . substr( $made[ $login ], 0, 10 ), isset( $more[ $login ] ) ? 'no administrator by name, but ' . $more[ $login ] : '' ) );
				$all[] = $login . ( $say ? ' (' . implode( '; ', $say ) . ')' : '' );
			}
			return $t::join( $all, 15 );
		};
		$whole = static function ( $login ) use ( $made ) {
			return array( $login, isset( $made[ $login ] ) ? $made[ $login ] : '' );
		};
		if ( $hid ) {
			$out[] = $t::item( 'security-hidden-admin', 'ask', 'Administrators that wp-admin does not show: ' . count( $hid ), $t::join( $hid ) . '. This is a sign of a hack. Ask the hosting company for a copy of all files and the database as they are now. Then ask them to remove these accounts, and to look for the code that hides them.' ) + GuardNgin_Ignored::exact( array_map( $whole, $hid ) );
		}
		// calm: nobody is strange here, a person only has to say it once. GuardNgin_Runner does not call that urgent.
		if ( ! $real ) {
			$out[] = $t::item( 'security-admins', 'ask', 'Administrators could not be read', 'The database did not answer. Click "Check again". When it stays, ask the hosting company.' ) + array( 'calm' => true, 'unknown' => 'try' );
		} elseif ( ! $bad ) {
			$out[] = $t::item( 'security-admins', 'ok', 'All administrators are known: ' . count( $real ) );
		} elseif ( $loud ) {
			$out[] = $t::item( 'security-admins', 'ask', 'Confirm every administrator again: ' . count( $bad ), $name( $bad ) . '. Somebody changed or deleted what GuardNgin compares with, see "Signs of a hack". So nobody counts as known until a person says so. Look at each name and at the date of the account. Click "I know this person" only when you are certain. If nobody knows it, take its administrator role away first.' );
		} elseif ( ( ! $ok && ! $old ) || ( ! $odd && $left ) ) {
			$then  = $ok ? '. The others are confirmed. Click "I know this person" for the ones that belong here. If you do not know one, first take the administrator role from that account, under Users.' : '. Click "I know this person" for the ones that belong here. From then on a new one is reported at once.';
			$then .= $old && $left ? ' An older version of GuardNgin knows ' . $name( $old ) . ' already. The new one also protects this list from hackers, so it asks one more time.' : '';
			$out[] = $t::item( 'security-admins', 'ask', 'Administrators: ' . count( $bad ) . ', not confirmed yet', $name( $bad ) . $then ) + array( 'calm' => true );
		} elseif ( ! $odd ) {
			$out[] = $t::item( 'security-admins', 'ask', 'Confirm the administrators once more: ' . count( $old ), $name( $old ) . '. An older version of GuardNgin knows them already. The new one also protects this list from hackers, so it asks one more time. Do all of them still belong here? Then one click is enough. If not, first take the administrator role from that account, under Users.' ) + array( 'calm' => true );
		} else {
			$out[] = $t::item( 'security-admins', 'ask', 'Unknown administrators: ' . count( $odd ), $name( $odd ) . '. Nobody has confirmed them. Find out who made the account, and when. If nobody knows it, it can be a hacker: take its administrator role away first, then look for more.' . ( array_intersect_key( $more, array_fill_keys( $odd, 1 ) ) ? ' For one that is no administrator by name: give it the role Subscriber under Users. GuardNgin then also takes away the rights that are written to the account itself.' : '' ) . ( $old ? ' Also confirm once more the ones from before: ' . $name( $old ) . '.' : '' ) . ( $left ? ' Not confirmed yet, but here from the start: ' . $name( $left ) . '.' : '' ) );
		}
		if ( in_array( 'admin', array_map( 'strtolower', $real ), true ) ) {
			$out[] = $t::item( 'security-user-admin', 'ask', 'An administrator has the login name that robots try first', 'The name is "admin". Make a new account, move the content to it, then delete this one.' );
		}
		return $out;
	}

	/**
	 * Does this site need accounts for visitors?
	 *
	 * @return bool
	 */
	private static function members() {
		foreach ( array( 'WooCommerce', 'bbPress', 'BuddyPress', 'SFWD_LMS', 'MeprAppCtrl', 'UM', 'LearnPress', 'Tribe__Tickets__Main' ) as $class ) {
			if ( class_exists( $class ) ) {
				return true;
			}
		}
		return defined( 'PMPRO_VERSION' ) || defined( 'RCP_PLUGIN_VERSION' );
	}

	/**
	 * Registration, roles, wp-config.php.
	 *
	 * @return array
	 */
	public static function settings() {
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$open = (bool) get_option( 'users_can_register' );
		if ( $open && ! self::members() ) {
			$out[] = $t::item( 'security-registration', 'fix', 'Anyone can register', 'This site has no shop or members. Turn it off, then look at the users.', 'registration-off' );
		} else {
			$out[] = $t::item( 'security-registration', $open ? 'info' : 'ok', $open ? 'Registration is on, for the shop or members' : 'Registration is off' );
		}
		$role  = (string) get_option( 'default_role', 'subscriber' );
		$state = GuardNgin_Fixes::judge_role( $role );
		$out[] = 'tip' === $state ? $t::tip( 'security-default-role', 'New users can write on the website: they get the role ' . $role, 'Correct when new users are writers. The normal role is subscriber, in a shop customer.', 'New users of your website can write articles at once. When you do not need that, they should only be able to read.' ) : $t::item( 'security-default-role', $state, 'Role of new users: ' . $role, 'ok' === $state ? '' : ( 'fix' === $state ? 'This role can change the site. The normal one is subscriber, in a shop customer.' : 'GuardNgin does not know this role. Look at what it may do. Correct when a plugin for members made it.' ), 'fix' === $state ? 'default-role' : '' );

		$out[] = GuardNgin_Editor_Off::item(); // lane names
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			$out[] = $t::item( 'security-file-mods', 'ask', 'Updates are blocked (DISALLOW_FILE_MODS)', 'This also stops new plugins and an UpdraftPlus restore. Ask the hosting company to remove this line from wp-config.php.' );
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$out[] = $t::item( 'security-debug', 'ask', 'WP_DEBUG is on', defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ? 'Visitors can see errors. Ask the hosting company to set WP_DEBUG to false in wp-config.php.' : 'When the search for the problem is finished, ask the hosting company to set WP_DEBUG to false in wp-config.php.' );
		}
		$conf = GuardNgin_Rights::config();
		if ( $conf ) {
			$s    = GuardNgin_Rights::stat( $conf );
			$mode = $s ? $s['mode'] : GuardNgin_Sight::ask( 'fileperms', self::config() );
			if ( $mode ) {
				$out[] = self::judge_config( $s ? $mode : $mode & 0777, $s && ( $mode & 0027 ) ? GuardNgin_Rights::by( GuardNgin_Rights::who() ) : '' );
			}
		}
		return $out;
	}

	/**
	 * Where wp-config.php is.
	 *
	 * @return string Path.
	 */
	private static function config() {
		return GuardNgin_Sight::is_file( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : dirname( ABSPATH ) . '/wp-config.php';
	}

	/**
	 * May others read or change wp-config.php?
	 *
	 * @param int    $mode Its rights.
	 * @param string $by   Does PHP run as its owner? See GuardNgin_Rights::by().
	 * @return array Item.
	 */
	public static function judge_config( $mode, $by ) {
		$t     = 'GuardNgin_Tools';
		$title = 'wp-config.php rights: ' . decoct( $mode );
		if ( ! ( $mode & 0027 ) ) {
			return $t::item( 'security-config-mode', 'ok', $title );
		}
		$ask = 'It must be 640 or stricter, because this file holds the password of the database. ' . ( 'other' === $by ? 'PHP runs here as another user than the owner of the file. So GuardNgin changes nothing: with a wrong group the website would stop. Ask the hosting company to set it to 640, with the group that PHP runs in, and to open the website after it.' : ( GuardNgin_Rights::no_owner() ? GuardNgin_Rights::no_owner() : 'It is not known as which user PHP runs here, so GuardNgin changes nothing.' ) . ' Ask the hosting company to set it to 640, and to open the website after it.' );
		return 'own' === $by
			? $t::item( 'security-config-mode', 'fix', $title, 'This file holds the password of the database, and others on the server may read it. GuardNgin sets it to 640 or stricter and tests the website. When the website does not answer, the old rights come back.', 'config-rights' )
			: $t::item( 'security-config-mode', 'ask', $title, $ask );
	}

	/**
	 * mu-plugins and drop-ins load without a switch in wp-admin.
	 *
	 * @param GuardNgin_Job|null $job Place.
	 * @return array|null Null = there is more to read.
	 */
	public static function loaders( $job = null ) {
		$t       = 'GuardNgin_Tools';
		$out     = array();
		$unknown = array();
		$loaders = array();
		foreach ( GuardNgin_Sight::glob( WPMU_PLUGIN_DIR . '/*' ) as $f ) {
			if ( GuardNgin_Sight::is_dir( $f ) || 'php' !== pathinfo( $f, PATHINFO_EXTENSION ) || ( 'index.php' === basename( $f ) && GuardNgin_Sight::ask( 'filesize', $f ) < 100 ) || ! GuardNgin_Sight::readable( $f ) ) {
				continue;
			}
			$whose = self::written( $f ); // lane 155
			$whose = '' === $whose ? self::firewall_of( $f ) : $whose;
			if ( null === $whose ) {
				continue;
			}
			if ( $whose ) {
				$loaders[] = basename( $f ) . ' (' . $whose . ')';
				continue;
			}
			$h         = GuardNgin_Sight::data( $f, array( 'name' => 'Plugin Name' ) );
			$unknown[] = basename( $f ) . ( $h['name'] ? ' (' . $h['name'] . ')' : ' (no name in the file)' );
		}
		// Such a file often loads others from a folder beside it, so the whole folder counts when somebody ignores this.
		$sum = GuardNgin_Ignored::exact( $unknown, array( WPMU_PLUGIN_DIR ), $job );
		if ( null === $sum ) {
			return null;
		}
		$out[] = $t::item( 'security-mu-plugins', $unknown ? 'ask' : 'ok', $unknown ? 'Files in mu-plugins: ' . count( $unknown ) : ( $loaders ? 'Only known files in mu-plugins' : 'No files in mu-plugins' ), $unknown ? $t::join( $unknown ) . '. They always run and cannot be switched off in wp-admin. Each one must have a known owner. For the others, ask the hosting company for a copy and look inside. Then they can remove it.' : $t::join( $loaders ) ) + $sum;
		$odd   = array();
		$paths = array();
		$known = array();
		foreach ( array( 'advanced-cache.php', 'object-cache.php', 'db.php', 'db-error.php', 'maintenance.php', 'fatal-error-handler.php', 'install.php', 'sunrise.php' ) as $name ) {
			$f = WP_CONTENT_DIR . '/' . $name;
			if ( ! GuardNgin_Sight::is_file( $f ) || ! GuardNgin_Sight::readable( $f ) ) {
				continue; // Whose it is, nobody knows. That is no sign of a break-in.
			}
			if ( GuardNgin_Loader::is_big( $f ) ) {
				$odd[]   = $name . ' (unknown)';
				$paths[] = $f;
				continue;
			}
			$text  = GuardNgin_Sight::text( $f );
			$owner = 'maintenance.php' === $name && self::is_toolkit( substr( $text, 0, 20000 ) ) && ! GuardNgin_Loader::is_bad( $text ) ? 'WP Toolkit of the hosting panel' : '';
			// lane maintenance: our own page, only as we wrote it.
			$owner = 'maintenance.php' === $name && class_exists( 'GuardNgin_Maintenance', false ) && GuardNgin_Maintenance::is_written( $text ) ? 'GuardNgin' : $owner;
			$owner = $owner ? $owner : GuardNgin_Watch::owner_of( $name ); // lane loader
			if ( '' === $text && 0 !== GuardNgin_Sight::ask( 'filesize', $f ) ) {
				continue; // It could not be read, and the step says that itself.
			}
			$is = $owner ? array( $owner, true ) : GuardNgin_Loader::judge( $name, $text );
			if ( $is[1] ) {
				$known[] = $name . ' (' . $is[0] . ')';
			} else {
				$odd[]   = $name . ' (' . ( $is[0] ? $is[0] : 'unknown' ) . ')';
				$paths[] = $f;
			}
		}
		$sign  = (bool) preg_grep( '~ \(unknown\)$~', $odd );
		$out[] = $t::item( 'security-dropins', $odd ? 'ask' : 'ok', $odd ? 'Loader files to check: ' . $t::join( $odd ) : 'Loader files in wp-content', $odd ? 'These files are in wp-content and run on every page. ' . ( $sign ? '' : 'GuardNgin finds no bad code in them. When their plugin is on, let it write its file again. ' ) . 'Ask the hosting company for a copy, to see whose they are. When their plugin is gone, they can be removed.' : $t::join( $known ) ) + GuardNgin_Ignored::exact( $odd, $paths );
		return array_merge( $out, self::opened() ); // lane 155
	}

	/**
	 * lane 155. What no normal settings file of PHP switches on: functions that run programs on the server. PHP does not know such settings
	 * at all. They are in the files that an old break-in leaves.
	 */
	const PROGRAMS = array( 'exec', 'shell_exec', 'system', 'passthru', 'popen', 'proc_open', 'pcntl_exec' );

	/**
	 * lane 155. Settings files of PHP in the folders of this website that open what the hosting company has closed. A sign and no proof: a
	 * person looks, and nothing is deleted. One file that only has an empty line for it is no sign yet: most times nobody meant anything by
	 * that. It is one together with something else, see is_odd().
	 *
	 * @param string|null $closed Functions that are closed here, null = as PHP says.
	 * @return array One item, or none.
	 */
	public static function opened( $closed = null ) {
		$t      = 'GuardNgin_Tools';
		$in     = array( WP_PLUGIN_DIR . '/', trailingslashit( get_theme_root() ), trailingslashit( wp_get_upload_dir()['basedir'] ) );
		$found  = array();
		$files  = array();
		// Without ini_get() nobody can ask, and it is the hosting company that closes functions like this one.
		$closed = null === $closed ? GuardNgin_Sight::ask( 'ini_get', 'disable_functions' ) : $closed;
		$sure   = null === $closed || array_intersect( self::PROGRAMS, array_map( 'trim', explode( ',', strtolower( (string) $closed ) ) ) );
		foreach ( array_unique( array_map( 'wp_normalize_path', array_merge( self::roots(), array( ABSPATH . 'wp-admin/', ABSPATH . WPINC . '/', WP_CONTENT_DIR . '/', WPMU_PLUGIN_DIR . '/' ), $in ) ) ) as $dir ) {
			foreach ( array( 'php.ini', '.user.ini' ) as $name ) {
				$files[] = $dir . $name;
				$files   = in_array( $dir, array_map( 'wp_normalize_path', $in ), true ) ? array_merge( $files, GuardNgin_Sight::glob( $dir . '*/' . $name ) ) : $files;
			}
		}
		foreach ( array_unique( $files ) as $file ) {
			$open = GuardNgin_Sight::is_file( $file ) ? self::opens( GuardNgin_Sight::text( $file, 200000 ) ) : array();
			if ( $open ) {
				$time = GuardNgin_Sight::ask( 'filemtime', $file );
				$says = self::reads( basename( $file ), PHP_SAPI );
				$sure = $sure || preg_grep( '~ = nothing$~D', $open, PREG_GREP_INVERT ) || self::is_odd( $file, $time );

				$found[ $file ] = str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $file ) ) . ' (' . implode( ', ', $open ) . ')' . ( $time ? ', from ' . wp_date( 'Y-m-d', $time ) : '' ) . '. ' . ( null === $says ? 'It is not known if PHP reads it' : ( $says ? 'PHP reads it for the files in this folder' : 'PHP does not read it on this server' ) );
			}
		}
		// lane log: one old file in wp-content goes by itself, and a notice stays.
		if ( ! $found ) {
			return GuardNgin_Old_Ini::notice();
		}
		if ( GuardNgin_Old_Ini::goes( array_keys( $found ) ) ) {
			return array( GuardNgin_Old_Ini::item( current( $found ) ) );
		}
		$exact = GuardNgin_Ignored::exact( array_values( $found ), array_keys( $found ) );
		if ( ! $sure && 1 === count( $found ) ) {
			return array( $t::item( 'security-php-look', 'ask', 'A settings file of PHP with an empty line for closed functions', current( $found ) . '. Nothing stands behind this setting. Most times nobody meant anything by that, but an old break-in can leave such a file too. Who made it, and why? GuardNgin deletes nothing here.' ) + $exact );
		}
		return array( $t::item( 'security-php-opened', 'ask', 'Settings files of PHP that open closed functions: ' . count( $found ), $t::join( array_values( $found ), 4 ) . '. An old break-in often leaves such a file. Ask the hosting company for a copy, and for everything else that was written on that day. GuardNgin deletes nothing here.' ) + $exact );
	}

	/**
	 * lane 155. Is this file not like the ones beside it: of another owner, or more than a day newer than all of them?
	 *
	 * @param string   $file Path.
	 * @param int|null $time Its day.
	 * @return bool
	 */
	private static function is_odd( $file, $time ) {
		$core  = ABSPATH . 'wp-settings.php';
		$owner = array( GuardNgin_Sight::ask( 'fileowner', $file ), GuardNgin_Sight::ask( 'fileowner', $core ) );
		// 0 = the server itself wrote it, and nobody can do that through the website.
		if ( $owner[0] && is_int( $owner[1] ) && $owner[0] !== $owner[1] ) {
			return true;
		}
		$new = 0;
		foreach ( GuardNgin_Sight::glob( dirname( $file ) . '/*.php' ) as $one ) {
			$new = max( $new, (int) GuardNgin_Sight::ask( 'filemtime', $one ) );
		}
		$new = $new ? $new : (int) GuardNgin_Sight::ask( 'filemtime', $core ); // No other program in this folder.
		return $time && $new && $time > $new + DAY_IN_SECONDS;
	}

	/**
	 * lane 155. What this settings file of PHP opens.
	 *
	 * @param string $text Text of a php.ini or .user.ini.
	 * @return array Lines, as they are in the file.
	 */
	public static function opens( $text ) {
		$out = array();
		preg_match_all( '~^[ \t]*([a-z_]+)[ \t]*=[ \t]*["\']?([^"\';\r\n]*)~mi', $text, $m, PREG_SET_ORDER );
		foreach ( $m as $one ) {
			$key   = strtolower( $one[1] );
			$value = strtolower( trim( $one[2] ) );
			// A copy of the whole php.ini of PHP has "disable_functions =" with nothing behind it, and nobody meant anything by that.
			$none  = in_array( $value, array( 'none', 'off', 'no', 'false', 'null', '0' ), true ) || ( '' === $value && strlen( $text ) < 4096 );
			if ( $none ? in_array( $key, array( 'disable_functions', 'disable_classes', 'open_basedir' ), true ) : in_array( $key, self::PROGRAMS, true ) ) {
				$out[ $key ] = $key . ' = ' . ( '' === $value ? 'nothing' : trim( $one[2] ) );
			}
		}
		return array_values( $out );
	}

	/**
	 * lane 155. Does PHP read a settings file with this name in a folder of the website?
	 *
	 * @param string $name php.ini or .user.ini.
	 * @param string $sapi How PHP runs here, see PHP_SAPI.
	 * @return bool|null Null = nobody knows: the command line can have another PHP than the website.
	 */
	public static function reads( $name, $sapi ) {
		$own = array( 'cgi-fcgi', 'fpm-fcgi', 'litespeed' );
		if ( '.user.ini' === $name ) {
			return 'apache2handler' === $sapi ? false : ( in_array( $sapi, $own, true ) ? true : null );
		}
		// As CGI it can look into the folder of the file that it runs. The others have one php.ini for all.
		return in_array( $sapi, array( 'fpm-fcgi', 'apache2handler' ), true ) ? false : ( 'cgi-fcgi' === $sapi ? true : null );
	}

	/**
	 * WP Toolkit of cPanel and Plesk leaves wp-content/maintenance.php there, also when the maintenance is over. It shows the page
	 * in the folder beside it, and names that page.
	 *
	 * @param string $text Text of the file.
	 * @return bool
	 */
	public static function is_toolkit( $text ) {
		return 1 === preg_match( '~maintenance[\s\\\\/\'".]{1,12}template\.phtml|WP Toolkit|WordPress Toolkit~i', $text );
	}

	/**
	 * All-In-One Security against the list.
	 *
	 * @return array
	 */
	public static function aios() {
		$t = 'GuardNgin_Tools';
		if ( ! $t::active( self::AIOS ) ) {
			// lane standard.
			return array_merge( GuardNgin_Security_Swap::strange() /* lane security-switch */, GuardNgin_Standard_Install::points( 'aios', 'security-plugin' ) );
		}
		GuardNgin_Return_Work::seen( 'aios' ); // lane back.
		$c   = (array) get_option( 'aio_wp_security_configs', array() );
		$r   = self::compare_aios( $c );
		$out = array(
			$t::item( 'security-aios-on', $r['off'] ? 'ask' : 'ok', $r['off'] ? 'All-In-One Security, still off: ' . count( $r['off'] ) : 'All-In-One Security settings', $r['off'] ? implode( ', ', $r['off'] ) . '.' : 'All ' . count( self::aios_on() ) . ' settings of the list are on.' ),
		);
		if ( $r['on'] ) {
			$out[] = $t::item( 'security-aios-off', 'ask', 'All-In-One Security, better off: ' . count( $r['on'] ), implode( ', ', $r['on'] ) . '.' );
		}
		// lane standard: with a button and a test for each step. The two points above stay for a version of the plugin that works in another way.
		$out = GuardNgin_Standard::compare( 'aios' )['why'] ? $out : GuardNgin_Standard::points( 'aios' );
		$old = GuardNgin_Standard::profile( 'login' );
		$out = array_merge( $out, $old::here() ? GuardNgin_Standard::points( 'login' ) : array() );
		$out = array_merge( $out, GuardNgin_Security_Swap::strange(), (array) GuardNgin_Security_Swap::points() ); // lane security-switch: another one beside it.
		$keys  = 'GuardNgin_Login_Keys';
		$cache = $keys::cache();
		if ( $cache && $keys::is_on() ) {
			// When nobody knows the time zone, the round can come by day.
			$night = GuardNgin_Schedule::is_quiet( GuardNgin_Schedule::next() );
			$out[] = $t::item( 'security-aios-keys', $keys::can_clear() && $night ? 'fix' : 'ask', 'All-In-One Security changes the login keys, and that does not go together with a page cache', ( wp_next_scheduled( $keys::TIMER ) ? 'It does this every week.' : 'It can do this at any time, although its timer for every week is not there at the moment.' ) . ' The pages that ' . $cache . ' has saved then hold an old form key. A form such as the one of Divi answers "Please refresh the page and try again", until the cache is new. ' . ( $keys::can_clear() ? '' : 'GuardNgin cannot clear this page cache by itself, so clear it directly after the button. ' ) . ( $night || ! $keys::can_clear() ? '' : 'GuardNgin does this by itself only at night, and it does not know when it is night here, because no time zone was chosen: Settings > General. Choose it, or use the button at a quiet time. ' ) . 'The setting is WP Security > User Security > Salt, "Enable salt postfix". When it is switched off, everybody who is logged in has to log in once more.', 'aios-keys' );
		}
		$slug = isset( $c['aiowps_login_page_slug'] ) ? (string) $c['aiowps_login_page_slug'] : '';
		if ( ! empty( $c['aiowps_enable_rename_login_page'] ) && '-admin' !== substr( $slug, -6 ) ) {
			$out[] = $t::item( 'security-login-name', 'info', 'The login address does not end with -admin', 'A name such as company-admin is easy to remember. Tell everybody who logs in before you change it.' );
		}
		return $out;
	}

	/**
	 * Folders where the server looks for .htaccess and .user.ini of this website: the public folder, and the folder of
	 * WordPress when that is another one.
	 *
	 * @return array With a slash at the end, the public folder first.
	 */
	public static function roots() {
		$abs  = trailingslashit( wp_normalize_path( ABSPATH ) );
		$home = trim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		$site = trim( (string) wp_parse_url( (string) get_option( 'siteurl' ), PHP_URL_PATH ), '/' );
		$sub  = '' === $home ? $site : ( 0 === strpos( $site, $home . '/' ) ? substr( $site, strlen( $home ) + 1 ) : '' );
		return '' !== $sub && '/' . $sub . '/' === substr( $abs, -strlen( $sub ) - 2 ) ? array( substr( $abs, 0, -strlen( $sub ) - 1 ), $abs ) : array( $abs );
	}

	/**
	 * Files that PHP must load before every page, as the settings files in the public folder say it.
	 *
	 * @return array Path => name of the settings file.
	 */
	public static function prepends() {
		$out = array();
		foreach ( self::roots() as $dir ) {
			foreach ( array( '.user.ini' => '=', 'php.ini' => '=', '.htaccess' => '' ) as $name => $is ) {
				$text = GuardNgin_Sight::text( $dir . $name );
				$line = $is ? '~^[ \t]*auto_prepend_file[ \t]*=[ \t]*(?:"([^"\r\n]*)"|\'([^\'\r\n]*)\'|([^;\s]*))~mi' : '~^[ \t]*php_(?:admin_)?value[ \t]+auto_prepend_file[ \t]+(?:"([^"\r\n]*)"|\'([^\'\r\n]*)\'|(\S*))~mi';
				preg_match_all( $line, $text, $m, PREG_SET_ORDER );
				foreach ( $m as $one ) {
					$path = end( $one );
					if ( '' !== $path && 'none' !== strtolower( $path ) ) {
						$out += array( $path => $name );
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Is there a file? PHP may not look everywhere on the server.
	 *
	 * @param string $path Path.
	 * @return bool|null Null when PHP may not look there.
	 */
	public static function there( $path ) {
		// Whoever asks says itself what it means that nobody knows.
		return GuardNgin_Sight::aside(
			static function () use ( $path ) {
				if ( GuardNgin_Sight::there( $path, $sure ) ) {
					return true;
				}
				if ( ! path_is_absolute( $path ) ) {
					$at    = GuardNgin_Sight::ask( 'stream_resolve_include_path', $path );
					$fence = GuardNgin_Sight::ask( 'ini_get', 'open_basedir' );
					return $at ? true : ( null === $at || null === $fence || $fence ? null : false );
				}
				return $sure ? false : null;
			}
		);
	}

	/**
	 * Code without comments and spaces, to compare what it does.
	 *
	 * @param string $text PHP.
	 * @return string|null Null = nobody knows, a function of PHP is switched off.
	 */
	private static function code( $text ) {
		if ( ! GuardNgin_Sight::can( 'token_get_all' ) ) {
			return null;
		}
		$out = '';
		foreach ( token_get_all( $text ) as $t ) {
			if ( ! is_array( $t ) ) {
				$out .= $t;
			} elseif ( ! in_array( $t[0], array( T_COMMENT, T_DOC_COMMENT, T_WHITESPACE ), true ) ) {
				$out .= T_OPEN_TAG === $t[0] ? '<?php ' : trim( $t[1] );
			}
		}
		return $out;
	}

	/**
	 * Is this the same file or folder?
	 *
	 * @param string $a Path.
	 * @param string $b Path.
	 * @return bool
	 */
	private static function same_path( $a, $b ) {
		$a = untrailingslashit( wp_normalize_path( $a ) );
		$b = untrailingslashit( wp_normalize_path( $b ) );
		if ( $a === $b ) {
			return true;
		}
		$real = GuardNgin_Sight::ask( 'realpath', $a );
		return $real && GuardNgin_Sight::ask( 'realpath', $b ) === $real;
	}

	/**
	 * lane 155. Files that a plugin writes into mu-plugins by itself: name => the plugin, its name, and all code of the file without comments
	 * and spaces, see code(). ManageWP Worker: src/MMB/Core.php, buildLoaderContent(). It loads the plugin when that is switched on, and
	 * does nothing else.
	 */
	const WRITTEN = array(
		'0-worker.php' => array(
			'worker/init.php',
			'ManageWP Worker',
			'<?php if(!function_exists(\'untrailingslashit\')||!defined(\'WP_PLUGIN_DIR\')){exit;}if(file_exists(untrailingslashit(WP_PLUGIN_DIR).\'/worker/init.php\')){if(in_array(\'worker/init.php\',(array)get_option(\'active_plugins\'))||(function_exists(\'get_site_option\')&&array_key_exists(\'worker/init.php\',(array)get_site_option(\'active_sitewide_plugins\')))){$GLOBALS[\'mwp_is_mu\']=true;include_onceuntrailingslashit(WP_PLUGIN_DIR).\'/worker/init.php\';}}',
		),
	);

	/**
	 * lane 155. The plugin that has written this file in mu-plugins. The name of the file proves nothing: all of its code must be the code that
	 * the plugin writes. When the plugin is gone and its file stayed, it is a rest that does nothing, and no sign of a break-in.
	 *
	 * @param string $file Path of the file.
	 * @return string|null Whose it is, in words, or empty. Null = nobody knows, a function of PHP is switched off.
	 */
	public static function written( $file ) {
		if ( class_exists( 'GuardNgin_Memory', false ) && GuardNgin_Memory::is_ours( $file ) ) {
			return 'GuardNgin';
		}
		$name = basename( $file );
		if ( ! isset( self::WRITTEN[ $name ] ) || ! self::same_path( $file, WPMU_PLUGIN_DIR . '/' . $name ) || GuardNgin_Sight::ask( 'filesize', $file ) > 20000 ) {
			return '';
		}
		list( $plugin, $title, $want ) = self::WRITTEN[ $name ];

		$code = self::code( GuardNgin_Sight::text( $file ) );
		if ( $code !== $want ) {
			return null === $code ? null : '';
		}
		return GuardNgin_Sight::gone( WP_PLUGIN_DIR . '/' . $plugin ) ? 'left behind by ' . $title . ', and it does nothing any more' : $title;
	}

	/**
	 * join holes: is this all code of the file that ManageWP writes into mu-plugins? Wherever it lies now.
	 *
	 * @param string $file Path of the file.
	 * @return bool
	 */
	public static function is_worker( $file ) {
		return GuardNgin_Sight::is_file( $file ) && GuardNgin_Sight::ask( 'filesize', $file ) < 20000 && self::WRITTEN['0-worker.php'][2] === self::code( GuardNgin_Sight::text( $file ) );
	}

	/**
	 * The firewall that a loader file belongs to. Every line of code must be one that this firewall writes: a name or
	 * a comment proves nothing, and one line more is enough to hide a hack.
	 *
	 * @param string $file Path of the file.
	 * @param bool   $deep Also judge a second file that this one loads.
	 * @return string|null Name of the firewall, or empty. Null = nobody knows, a function of PHP is switched off.
	 */
	public static function firewall_of( $file, $deep = true ) {
		$t = 'GuardNgin_Tools';
		if ( ! GuardNgin_Sight::is_file( $file ) || ! GuardNgin_Sight::readable( $file ) ) {
			return GuardNgin_Sight::can( 'file_get_contents' ) ? '' : null;
		}
		if ( GuardNgin_Memory::is_ours( $file ) ) {
			return 'GuardNgin'; // lane memory: word for word. With one letter more it is a file like every other.
		}
		if ( ! GuardNgin_Sight::can( 'filesize', 'realpath' ) ) {
			return null;
		}
		if ( filesize( $file ) > 20000 ) {
			return '';
		}
		$code = self::code( GuardNgin_Sight::text( $file ) );
		if ( null === $code ) {
			return null;
		}
		if ( '<?php' === trim( $code ) && self::same_path( $file, self::roots()[0] . 'aios-bootstrap.php' ) ) {
			return 'All-In-One Security'; // lane standard: taken back, and it does nothing. See GuardNgin_Standard_Firewall::NONE.
		}
		$path = '((?:__DIR__\.)?\'[^\'\\\\]+\')';
		$load = 'if\(file_exists\(' . $path . '\)\)\{';
		$real = static function ( $text ) use ( $file ) {
			return 0 === strpos( $text, '__DIR__.' ) ? dirname( $file ) . trim( substr( $text, 8 ), "'" ) : trim( $text, "'" );
		};
		// Another file that was loaded before the firewall came must be a firewall too.
		$fine = static function ( $text ) use ( $real, $deep ) {
			if ( preg_match( '~^[a-z][a-z0-9.+-]+:~i', $real( $text ) ) ) {
				// Such as phar:, which can be code inside a picture.
				return false;
			}
			return '' === $text || false === self::there( $real( $text ) ) || ( $deep && '' !== self::firewall_of( $real( $text ), false ) );
		};
		// lane fire-back: the same, while the old firewall is still on. That one must be a firewall.
		if ( preg_match( '~^<\?php ' . $load . 'include_once\(\1\);\}$~', $code, $m ) && self::same_path( $file, self::roots()[0] . 'aios-bootstrap.php' ) && GuardNgin_Standard::profile( 'firewall' )::holds( GuardNgin_Sight::text( $file ) ) ) {
			return $fine( $m[1] ) ? 'All-In-One Security' : '';
		}
		$globals = '(?:' . $load . 'include_once\(\1\);\})?\$GLOBALS\[\'aiowps_firewall_rules_path\'\]=' . $path . ';\$GLOBALS\[\'aiowps_firewall_data\'\]=array\(\'ABSPATH\'=>(\'[^\'\\\\]+\'),\);';
		$ours    = static function ( $m ) use ( $real, $fine ) {
			// The firewall loads wp-load.php from the folder named in ABSPATH, so that one must be ours as well.
			$rules = preg_replace( '~/sites/\d+/?$~', '', wp_get_upload_dir()['basedir'] ) . '/aios/firewall-rules';
			return self::same_path( $real( $m[3] ), ABSPATH ) && self::same_path( $real( $m[2] ), $rules ) && $fine( $m[1] );
		};
		// lane back: the plugin takes only the last lines out when somebody switches it off. What stays loads nothing.
		if ( preg_match( '~^<\?php ' . $globals . '$~', $code, $m ) && self::same_path( $file, self::roots()[0] . 'aios-bootstrap.php' ) ) {
			return $ours( $m ) ? 'All-In-One Security' : '';
		}
		if ( $t::active( self::AIOS ) ) {
			$boot = self::roots()[0] . 'aios-bootstrap.php';
			if ( preg_match( '~^<\?php ' . $load . 'include_once\(\1\);\}$~', $code, $m ) ) {
				return self::same_path( $real( $m[1] ), $boot ) && ! self::same_path( $file, $boot ) && ( GuardNgin_Sight::gone( $boot ) || self::firewall_of( $boot, $deep ) ) ? 'All-In-One Security' : '';
			}
			if ( preg_match( '~^<\?php ' . $globals . $load . 'include_once\(\4\);\}$~', $code, $m ) ) {
				return self::same_path( $real( $m[4] ), WP_PLUGIN_DIR . '/' . dirname( self::AIOS ) . '/classes/firewall/wp-security-firewall.php' ) && $ours( $m ) ? 'All-In-One Security' : '';
			}
		}
		if ( $t::active( 'wordfence/wordfence.php' ) && preg_match( '~^<\?php (?:' . $load . 'include_once\1;\})?' . $load . 'define\("WFWAF_LOG_PATH",' . $path . '\);include_once\2;\}(?:\?>)?$~', $code, $m ) ) {
			return self::same_path( $real( $m[2] ), WP_PLUGIN_DIR . '/wordfence/waf/bootstrap.php' ) && self::same_path( $real( $m[3] ), WP_CONTENT_DIR . '/wflogs' ) && $fine( $m[1] ) ? 'Wordfence' : '';
		}
		return '';
	}

	/**
	 * The firewall of All-In-One Security: is it set up?
	 *
	 * @return array
	 */
	public static function firewall() {
		if ( ! GuardNgin_Tools::active( self::AIOS ) || ! is_main_site() ) {
			return array();
		}
		$boot = self::roots()[0] . 'aios-bootstrap.php';
		$late = GuardNgin_Sight::is_file( WPMU_PLUGIN_DIR . '/aios-firewall-loader.php' ) || false !== strpos( GuardNgin_Sight::text( self::config() ), 'aios-bootstrap.php' );
		$all  = 'cli' === PHP_SAPI ? array_keys( self::prepends() ) : array( GuardNgin_Sight::ask( 'ini_get', 'auto_prepend_file' ) );
		$soon = false;
		foreach ( array_filter( $all ) as $path ) {
			$soon = $soon || self::same_path( $path, $boot );
		}
		if ( GuardNgin_Sight::dark( $boot ) || ( ! $soon && ! $late && GuardNgin_Sight::dark( self::config() ) ) ) {
			return array(); // The runner says that nobody knows.
		}
		$file  = GuardNgin_Sight::is_file( $boot );
		$clean = '' !== self::firewall_of( $boot );
		// lane standard: with a trial, a test and a way back.
		if ( ! GuardNgin_Standard::compare( 'firewall' )['why'] && ( ! GuardNgin_Standard_Firewall::there() || ( $clean && ! $soon ) ) ) {
			return GuardNgin_Standard::points( 'firewall' );
		}
		// Null = nobody can ask when PHP loads it. That it is gone, or changed, is known without this.
		return $file && $clean && array( null ) === $all ? array() : array( self::judge_firewall( $file, $clean, $soon, $late ) );
	}

	/**
	 * The state of that firewall, in words.
	 *
	 * @param bool $file  Its file is there.
	 * @param bool $clean Only the code of the firewall is in it.
	 * @param bool $soon  PHP loads it before every page.
	 * @param bool $late  WordPress loads it.
	 * @return array
	 */
	public static function judge_firewall( $file, $clean, $soon, $late ) {
		$t = 'GuardNgin_Tools';
		if ( $file && ! $clean ) {
			$boot = self::roots()[0] . 'aios-bootstrap.php';
			return GuardNgin_Ignored::exact( array( $boot ), array( $boot ) ) + $t::item( 'security-aios-firewall', 'ask', 'The firewall file of All-In-One Security is not as the plugin writes it', 'aios-bootstrap.php in the public folder. It can be old, from before a move to another server, or changed by a hacker. Ask the hosting company for a copy and look inside. When it is only old: AIOS > Firewall > Advanced settings, "Downgrade firewall", then "Set up firewall".' ) + array( 'where' => 'hosting' );
		}
		if ( ! $file || ( ! $soon && ! $late ) ) {
			return $t::item( 'security-aios-firewall', 'ask', 'The firewall of All-In-One Security is not set up', 'It protects much less now. Click AIOS > Firewall > Advanced settings > Set up firewall. Then open the website and check that it works.' );
		}
		return $soon
			? $t::item( 'security-aios-firewall', 'ok', 'The firewall of All-In-One Security runs before every page' )
			: $t::item( 'security-aios-firewall', 'info', 'The firewall of All-In-One Security starts together with WordPress, not before it', 'It works, but not for PHP files outside WordPress. Open AIOS > Firewall: when there is a button "Upgrade your protection now", click it. Some servers do not allow more.' );
	}

	/**
	 * Setting up that firewall leaves a copy of wp-config.php, with the password of the database in it.
	 *
	 * The copy itself is never opened: the server would run it. Another file in the same folder shows whether the folder is closed.
	 *
	 * @return array
	 */
	public static function config_copy() {
		$dir  = WP_CONTENT_DIR . '/aiowps_backups/';
		$list = array_filter( GuardNgin_Sight::glob( $dir . '*wp-config.php*' ), array( 'GuardNgin_Sight', 'is_file' ) );
		if ( ! $list ) {
			return array();
		}
		$mode = 0;
		foreach ( $list as $f ) {
			$mode |= GuardNgin_Sight::ask( 'fileperms', $f ) & 0777;
		}
		// On the command line and in a timer content_url() can say http: then the answer is only a redirect.
		$url = set_url_scheme( content_url( 'aiowps_backups/index.html' ), (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) );
		$r   = GuardNgin_Tools::get( $url, array( 'redirection' => 0 ) );
		$own = ( $mode & 0077 ) && GuardNgin_Rights::copies() && 'own' === GuardNgin_Rights::by( GuardNgin_Rights::who() );
		return array( self::judge_copy( $mode, $r['code'], GuardNgin_Sight::is_file( $dir . 'index.html' ), $own ) );
	}

	/**
	 * Is the copy safe?
	 *
	 * @param int  $mode  Rights of the file.
	 * @param int  $code  Answer for a file in the same folder.
	 * @param bool $there That file exists.
	 * @param bool $own   GuardNgin can set the rights itself.
	 * @return array
	 */
	public static function judge_copy( $mode, $code, $there, $own = false ) {
		$t      = 'GuardNgin_Tools';
		$closed = in_array( $code, array( 401, 403 ), true ) || ( $there && in_array( $code, array( 404, 410 ), true ) );
		$open   = $there && 200 === $code;
		$loose  = (bool) ( $mode & 0077 );
		$why    = array_filter(
			array(
				$open ? 'The folder is open for visitors.' : ( $closed ? '' : 'It could not be checked whether visitors can open the folder.' ),
				$loose ? 'Other accounts on the server may read the file: rights ' . decoct( $mode ) . '.' : '',
			)
		);
		if ( $loose && $own ) {
			// The next check says what is left, such as an open folder.
			return $t::item( 'security-config-copy', 'fix', 'A copy of wp-config.php is not protected well enough', implode( ' ', $why ) . ' All-In-One Security keeps this copy in wp-content/aiowps_backups. The password of the database is in it. GuardNgin sets the rights of the file to 600.', 'config-rights' );
		}
		return $t::item( 'security-config-copy', $why ? 'ask' : 'ok', $open || $loose ? 'A copy of wp-config.php is not protected well enough' : ( $why ? 'Is the copy of wp-config.php protected? It could not be checked' : 'The copy of wp-config.php is protected' ), $why ? implode( ' ', $why ) . ' All-In-One Security keeps this copy in wp-content/aiowps_backups. The password of the database is in it. Ask the hosting company to set the rights of the file to 600, and to close the folder for visitors.' : '' ) + ( $why && ! $open && ! $loose ? array( 'unknown' => 'try' ) : array() );
	}

	/**
	 * Compare the saved settings with both lists.
	 *
	 * @param array $c Settings of the plugin.
	 * @return array off = should be on, on = should be off.
	 */
	public static function compare_aios( $c ) {
		$r = array( 'off' => array(), 'on' => array() );
		foreach ( self::aios_on() as $k => $words ) {
			if ( empty( $c[ 'aiowps_' . $k ] ) && empty( $c[ $k ] ) ) {
				$r['off'][] = $words;
			}
		}
		foreach ( self::aios_off() as $k => $words ) {
			if ( ! empty( $c[ 'aiowps_' . $k ] ) || ! empty( $c[ $k ] ) ) {
				$r['on'][] = $words;
			}
		}
		return $r;
	}

	/**
	 * The certificate.
	 *
	 * @return array
	 */
	public static function website() {
		if ( ! GuardNgin_Job::more( 3 ) ) {
			return null; // A slow website: these questions need a request of their own.
		}
		$t = 'GuardNgin_Tools';
		$r = GuardNgin_Https::ssl();
		if ( 'none' === $r['is'] ) {
			return array( $t::item( 'security-ssl', 'ask', 'The website has no SSL certificate', 'https does not open when the server asks for it. When it does not open in a browser either, ask the hosting company to install a certificate. After that GuardNgin changes the website to https.' ) );
		}
		if ( 'bad' === $r['is'] ) {
			// With http nobody sees it yet. The title says so, because a report has only the title.
			$on = GuardNgin_Https::is_on();
			return array( $t::item( 'security-ssl', 'ask', 'The SSL certificate is not valid' . ( $on ? '' : ', and the website still uses http' ), $r['why'] . ' Browsers warn every visitor who comes with https. Ask the hosting company to install the right certificate.' . ( $on ? '' : ' After that GuardNgin changes the website to https.' ) ) );
		}
		if ( 'ok' !== $r['is'] || null === $r['days'] ) {
			return array( $t::item( 'security-ssl', 'info', 'The SSL certificate could not be read', 'The server may not be allowed to connect to itself.' ) + array( 'unknown' => 'try' ) );
		}
		// The hosting company normally renews it by itself some weeks before. In the last week that has not worked.
		return array( $t::item( 'security-ssl', $r['days'] > 21 ? 'ok' : 'ask', 'SSL is valid for ' . $r['days'] . ' days', $r['days'] > 21 ? '' : 'It should have renewed by itself. Ask the hosting company to renew it.' ) + ( $r['days'] < 7 ? array( 'now' => true ) : array() ) );
	}

	/**
	 * Headers of the home page.
	 *
	 * lane slow: one error is a moment, and no closed website. So the page is asked again, and only when it never opens there is a point. When
	 * it opens now and then, GuardNgin_Over says that.
	 *
	 * @param GuardNgin_Job|null $job Its job. The questions after the first one can need a request of their own.
	 * @return array|null
	 */
	public static function home_page( $job = null ) {
		$t   = 'GuardNgin_Tools';
		$out = array();
		$n   = $job && isset( $job->data['home'] ) ? $job->data['home'] : 0;
		$did = false;
		do {
			// The first question waits for a new request too, but only once: that one can begin as late.
			if ( $job && ! GuardNgin_Job::more( 6 ) && ( $did || empty( $job->data['late'] ) ) ) {
				$job->data['home'] = $n;
				$job->data['late'] = true;
				return null;
			}
			$did = true;
			$r = GuardNgin_Sight::aside(
				static function () {
					return GuardNgin_Tools::get( home_url( '/' ) ); // No answer is the finding here.
				}
			);
		} while ( 200 !== $r['code'] && ++$n < ( $r['code'] ? self::HOME : 2 ) ); // Without an answer each one takes long.
		if ( 200 !== $r['code'] ) {
			$out[] = $t::item( 'security-home-page', 'ask', 'The home page ' . $t::answer( $r ), ( $r['error'] ? $r['error'] . '. ' : '' ) . 'Asked by the server itself. Look with a browser too. When the page opens there, ask the hosting company whether the server may open its own website.' ) + GuardNgin_Ignored::exact( array( $r['code'] ) );
			return $out;
		}
		$need    = array( 'x-frame-options' => 'X-Frame-Options: SAMEORIGIN', 'x-content-type-options' => 'X-Content-Type-Options: nosniff', 'referrer-policy' => 'Referrer-Policy: strict-origin-when-cross-origin' );
		$missing = array_diff_key( $need, $r['headers'] );
		if ( isset( $missing['x-frame-options'], $r['headers']['content-security-policy'] ) && false !== stripos( (string) wp_json_encode( $r['headers']['content-security-policy'] ), 'frame-ancestors' ) ) {
			unset( $missing['x-frame-options'] );
		}
		$out[] = $t::item( 'security-headers', $missing ? 'ask' : 'ok', $missing ? 'Security headers missing: ' . preg_replace( '~: [\w-]+~', '', implode( ', ', $missing ) ) : 'Security headers', ( $missing ? 'Ask the hosting company to send these with every page: ' . implode( ', ', $missing ) . '. ' : '' ) );
		// lane standard: the home page opens. Also with the address of an advertisement?
		require_once dirname( __DIR__ ) . '/class-guardngin-ad-links.php';
		GuardNgin_Standard::profile( 'aios' )::every_night();
		return array_merge( $out, GuardNgin_Ad_Links::points() );
	}

	/**
	 * Does the website show the version of PHP, and is HSTS on?
	 *
	 * @return array
	 */
	public static function response() {
		if ( ! GuardNgin_Job::more( 3 ) ) {
			return null; // A slow website: these questions need a request of their own.
		}
		return GuardNgin_Headers::points();
	}

	/**
	 * Do the addresses start with https, and does http lead there?
	 *
	 * @return array
	 */
	public static function https() {
		if ( ! GuardNgin_Job::more( 3 ) ) {
			return null; // A slow website: these questions need a request of their own.
		}
		return GuardNgin_Https::points();
	}

	/**
	 * Old addresses with http in the database.
	 *
	 * @return array
	 */
	public static function old_addresses() {
		return array_merge( GuardNgin_Https::old_addresses(), GuardNgin_Https::rocket_point() );
	}

	/**
	 * Do PHP files in wp-includes open directly?
	 *
	 * @return array
	 */
	public static function includes() {
		if ( ! GuardNgin_Job::more( 3 ) ) {
			return null; // A slow website: these questions need a request of their own.
		}
		return GuardNgin_Includes::points();
	}

	/**
	 * Old logins of administrators.
	 *
	 * @return array
	 */
	public static function logins() {
		return GuardNgin_Logins::points();
	}

	/**
	 * Days left on the certificate.
	 *
	 * @param string $host Host name.
	 * @param int    $port Port of the address.
	 * @param string $ip   Ask this address for it. Empty = as the server finds it.
	 * @return int|null
	 */
	public static function ssl_days( $host, $port = 443, $ip = '' ) {
		$cert = self::ssl( $host, $port, $ip );
		return isset( $cert['validTo_time_t'] ) ? (int) floor( ( $cert['validTo_time_t'] - time() ) / DAY_IN_SECONDS ) : null;
	}

	/** A certificate with the right name and time that is refused. */
	const CHAIN = 'Nobody whom browsers know has signed it, or a part of its chain is missing on the server.';

	/**
	 * What the certificate says. Nobody has looked yet if it is right.
	 *
	 * @param string $host Host name.
	 * @param int    $port Port of the address.
	 * @param string $ip   Ask this address for it. Empty = as the server finds it.
	 * @return array|null See openssl_x509_parse().
	 */
	private static function ssl( $host, $port, $ip ) {
		$can = GuardNgin_Sight::aside(
			static function () {
				return GuardNgin_Sight::can( 'openssl_x509_parse', 'stream_context_create', 'stream_socket_client', 'stream_context_get_params' );
			}
		);
		if ( ! $can ) {
			return null; // Who asks says it.
		}
		// The connection and the talk about the certificate each have this limit.
		$time = GuardNgin_Htaccess::cap( GuardNgin_Job::cap( 8 ) ) / 2;
		if ( $time < 0.3 ) {
			return null;
		}
		$ctx = stream_context_create( array( 'ssl' => array( 'capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'peer_name' => $host ) ) );
		$s   = @stream_socket_client( 'ssl://' . ( $ip ? $ip : $host ) . ':' . (int) $port, $no, $err, $time, STREAM_CLIENT_CONNECT, $ctx ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $s ) {
			return null;
		}
		$p    = stream_context_get_params( $s );
		$cert = isset( $p['options']['ssl']['peer_certificate'] ) ? openssl_x509_parse( $p['options']['ssl']['peer_certificate'] ) : null;
		return is_array( $cert ) ? $cert : null;
	}

	/**
	 * Why does a browser refuse this certificate?
	 *
	 * @param string $host Host name.
	 * @param int    $port Port of the address.
	 * @param string $ip   See ssl().
	 * @param string $said Text of the error of the question before, in case the certificate cannot be read.
	 * @return string
	 */
	public static function ssl_problem( $host, $port = 443, $ip = '', $said = '' ) {
		return self::problem_of( self::ssl( $host, $port, $ip ), $host, $said );
	}

	/**
	 * See ssl_problem().
	 *
	 * @param array|null $cert See ssl().
	 * @param string     $host Host name.
	 * @param string     $said See ssl_problem().
	 * @return string
	 */
	public static function problem_of( $cert, $host, $said = '' ) {
		if ( ! $cert ) {
			foreach ( array( 'expired' => 'It has ended.', 'not yet valid' => 'Its first day is still to come.', 'subject name|does not match' => 'It is for another name, not for ' . $host . '.', 'self.signed|issuer|verify the first' => self::CHAIN ) as $words => $why ) {
				if ( preg_match( "~$words~i", $said ) ) {
					return $why;
				}
			}
			return 'The server does not say what is wrong with it.';
		}
		if ( isset( $cert['validTo_time_t'] ) && $cert['validTo_time_t'] < time() ) {
			return 'It ended on ' . wp_date( 'Y-m-d', $cert['validTo_time_t'] ) . '.';
		}
		if ( isset( $cert['validFrom_time_t'] ) && $cert['validFrom_time_t'] > time() ) {
			return 'It starts on ' . wp_date( 'Y-m-d', $cert['validFrom_time_t'] ) . '.';
		}
		preg_match_all( '~DNS:([^,\s]+)~i', isset( $cert['extensions']['subjectAltName'] ) ? $cert['extensions']['subjectAltName'] : '', $m );
		$names = $m[1] ? $m[1] : (array) ( isset( $cert['subject']['CN'] ) ? $cert['subject']['CN'] : array() );
		foreach ( $names as $name ) {
			// "*" stands for one part of the name, not for two and not for none.
			if ( preg_match( '~^' . str_replace( '\\*', '[^.]+', preg_quote( $name, '~' ) ) . '$~i', $host ) ) {
				return self::CHAIN;
			}
		}
		return 'It is for ' . ( $names ? implode( ', ', array_slice( $names, 0, 4 ) ) : 'another name' ) . ', not for ' . $host . '.';
	}

	/**
	 * Keys for remote control. Hidden code in the database is in the module "Signs of a hack".
	 *
	 * @return array
	 */
	public static function hidden() {
		$keys = get_option( 'updraft_central_localkeys' );
		return empty( $keys ) ? array() : array( GuardNgin_Tools::item( 'security-updraftcentral', 'ask', 'UpdraftCentral can control this site: ' . count( (array) $keys ) . ' key', 'Delete the key in UpdraftPlus > Advanced tools, unless it is used on purpose.' ) );
	}
}
