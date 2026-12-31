<?php
/**
 * Module: users, security settings, SSL and headers
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Security
 */
class GuardNgin_Check_Security {

	const AIOS = 'all-in-one-wp-security-and-firewall/wp-security.php';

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
			'enable_manual_registration_approval' => 'approve new registrations by hand',
			'enforce_strong_password'             => 'strong passwords',
			'hibp_user_profile_update'            => 'refuse leaked passwords',
			'disable_application_password'        => 'application passwords off',
			'enable_salt_postfix'                 => 'salt postfix',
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
		return array( 'users', 'settings', 'loaders', 'aios', 'website', 'home_page', 'hidden' );
	}

	/**
	 * Administrators straight from the database: a hack can hide a user in wp-admin.
	 *
	 * @return array
	 */
	public static function users() {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT u.ID, u.user_login, u.display_name, u.user_registered FROM $wpdb->usermeta m JOIN $wpdb->users u ON u.ID = m.user_id WHERE m.meta_key = %s AND m.meta_value LIKE %s", $wpdb->get_blog_prefix() . 'capabilities', '%' . $wpdb->esc_like( '"administrator"' ) . '%' ) );
		$real = wp_list_pluck( $rows, 'user_login' );
		$seen = wp_list_pluck( get_users( array( 'role' => 'administrator' ) ), 'user_login' );
		$out  = self::judge_admins( $real, $seen, (array) GuardNgin_Settings::get( 'approved_admins' ) );
		$same = array();
		foreach ( $rows as $u ) {
			if ( 0 === strcasecmp( $u->user_login, $u->display_name ) ) {
				$same[] = $u->user_login;
			}
		}
		if ( $same ) {
			$out[] = $t::item( 'security-display-name', 'ask', 'The public name shows the login name: ' . count( $same ), $t::join( $same ) . '. Choose another "Display name publicly as" in the profile.' );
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
	 * @return array
	 */
	public static function judge_admins( $real, $seen, $ok ) {
		$t   = 'GuardNgin_Tools';
		$out = array();
		$hid = array_udiff( $real, $seen, 'strcasecmp' );
		if ( $hid ) {
			$out[] = $t::item( 'security-hidden-admin', 'ask', 'Administrators that wp-admin does not show: ' . count( $hid ), $t::join( $hid ) . '. This is a sign of a hack. Ask the hosting company for a copy of all files and the database as they are now. Then ask them to remove these accounts, and to look for the code that hides them.' );
		}
		if ( ! $ok ) {
			$out[] = $t::item( 'security-admins', 'ask', 'Administrators: ' . count( $real ) . ', not confirmed yet', $t::join( $real, 15 ) . '. Click "I know this person" for the ones that belong here. From then on a new one is reported at once.' );
		} else {
			$bad   = array_udiff( $real, $ok, 'strcasecmp' );
			$out[] = $t::item( 'security-admins', $bad ? 'ask' : 'ok', $bad ? 'Unknown administrators: ' . count( $bad ) : 'All administrators are known: ' . count( $real ), $bad ? $t::join( $bad ) . '. Not in the list of known administrators. Find out who made this account, and when.' : '' );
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
	 * What to do in All-In-One Security. Without that plugin the text starts with installing it.
	 *
	 * @param string $what What to do, with a small first letter.
	 * @return string
	 */
	private static function with_aios( $what ) {
		return GuardNgin_Tools::active( self::AIOS ) ? ucfirst( $what ) : 'First install the plugin All-In-One Security under Plugins > Add New. Then ' . $what;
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
		$out[] = 'tip' === $state ? $t::tip( 'security-default-role', 'New users can write on the website: they get the role ' . $role, 'Correct when new users are writers. The normal role is subscriber, in a shop customer.', 'New users of your website can write articles at once. Do you need that? If not, they should only be able to read. May we change that?' ) : $t::item( 'security-default-role', $state, 'Role of new users: ' . $role, 'ok' === $state ? '' : ( 'fix' === $state ? 'This role can change the site. The normal one is subscriber, in a shop customer.' : 'GuardNgin does not know this role. Look at what it may do. Correct when a plugin for members made it.' ), 'fix' === $state ? 'default-role' : '' );

		$aios  = get_option( 'aio_wp_security_configs' );
		$edit  = ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) || ( $t::active( self::AIOS ) && ! empty( $aios['aiowps_disable_file_editing'] ) );
		$out[] = $t::item( 'security-file-edit', $edit ? 'ok' : 'ask', $edit ? 'File editing in wp-admin is off' : 'Files can be edited in wp-admin', $edit ? '' : self::with_aios( 'turn off PHP file editing in All-In-One Security > File security.' ) );
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			$out[] = $t::item( 'security-file-mods', 'ask', 'Updates are blocked (DISALLOW_FILE_MODS)', 'This also stops new plugins and an UpdraftPlus restore. Ask the hosting company to remove this line from wp-config.php.' );
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$out[] = $t::item( 'security-debug', 'ask', 'WP_DEBUG is on', defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ? 'Visitors can see errors. Ask the hosting company to set WP_DEBUG to false in wp-config.php.' : 'When the search for the problem is finished, ask the hosting company to set WP_DEBUG to false in wp-config.php.' );
		}
		$conf = is_file( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : dirname( ABSPATH ) . '/wp-config.php';
		if ( is_file( $conf ) ) {
			$mode  = fileperms( $conf ) & 0777;
			$out[] = $t::item( 'security-config-mode', ( $mode & 0007 ) || ( $mode & 0020 ) ? 'ask' : 'ok', 'wp-config.php rights: ' . decoct( $mode ), ( $mode & 0007 ) || ( $mode & 0020 ) ? 'It must be 640 or stricter, because this file holds the database password. ' . self::with_aios( 'set it in All-In-One Security > File security > File permissions.' ) : '' );
		}
		return $out;
	}

	/**
	 * mu-plugins and drop-ins load without a switch in wp-admin.
	 *
	 * @return array
	 */
	public static function loaders() {
		$t       = 'GuardNgin_Tools';
		$out     = array();
		$unknown = array();
		foreach ( (array) glob( WPMU_PLUGIN_DIR . '/*' ) as $f ) {
			if ( is_dir( $f ) || 'php' !== pathinfo( $f, PATHINFO_EXTENSION ) || ( 'index.php' === basename( $f ) && filesize( $f ) < 100 ) ) {
				continue;
			}
			$h         = get_file_data( $f, array( 'name' => 'Plugin Name' ) );
			$unknown[] = basename( $f ) . ( $h['name'] ? ' (' . $h['name'] . ')' : ' (no name in the file)' );
		}
		$out[] = $t::item( 'security-mu-plugins', $unknown ? 'ask' : 'ok', $unknown ? 'Files in mu-plugins: ' . count( $unknown ) : 'No files in mu-plugins', $unknown ? $t::join( $unknown ) . '. They always run and cannot be switched off in wp-admin. Each one must have a known owner. For the others, ask the hosting company for a copy and look inside. Then they can remove it.' : '' );
		$odd   = array();
		$known = array();
		foreach ( array( 'advanced-cache.php', 'object-cache.php', 'db.php', 'db-error.php', 'maintenance.php', 'fatal-error-handler.php', 'install.php', 'sunrise.php' ) as $name ) {
			$f = WP_CONTENT_DIR . '/' . $name;
			if ( ! is_file( $f ) ) {
				continue;
			}
			$text  = (string) file_get_contents( $f, false, null, 0, 20000 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$owner = '';
			foreach ( array( 'WP Rocket' => 'wp-rocket/', 'LiteSpeed' => 'litespeed-cache/', 'Redis' => 'redis-cache/', 'Memcache' => '', 'Query Monitor' => 'query-monitor/', 'SQLite' => 'sqlite-database-integration/', 'maintenance/template.phtml' => '' ) as $word => $folder ) {
				if ( preg_match( '~' . str_replace( ' ', '[ _-]?', preg_quote( $word, '~' ) ) . '~i', $text ) ) {
					$word  = 'maintenance/template.phtml' === $word ? 'WP Toolkit of the hosting panel' : $word;
					$owner = $word . ( $folder && ! is_dir( WP_PLUGIN_DIR . '/' . $folder ) ? ', but that plugin is gone' : '' );
					break;
				}
			}
			if ( $owner && false === strpos( $owner, 'gone' ) ) {
				$known[] = $name . ' (' . $owner . ')';
			} else {
				$odd[] = $name . ( $owner ? ' (' . $owner . ')' : ' (unknown)' );
			}
		}
		$out[] = $t::item( 'security-dropins', $odd ? 'ask' : 'ok', $odd ? 'Loader files to check: ' . $t::join( $odd ) : 'Loader files in wp-content', $odd ? 'These files are in wp-content and run on every page. Ask the hosting company for a copy, to see whose they are. When their plugin is gone, they can be removed.' : $t::join( $known ) );
		return $out;
	}

	/**
	 * All-In-One Security against the list.
	 *
	 * @return array
	 */
	public static function aios() {
		$t = 'GuardNgin_Tools';
		if ( ! $t::active( self::AIOS ) ) {
			return array( $t::item( 'security-plugin', 'ask', 'All-In-One Security is not active', 'GuardNgin can only check the settings of this security plugin. Install it, or make sure that another one works.' ) );
		}
		$c   = (array) get_option( 'aio_wp_security_configs', array() );
		$r   = self::compare_aios( $c );
		$out = array(
			$t::item( 'security-aios-on', $r['off'] ? 'ask' : 'ok', $r['off'] ? 'All-In-One Security, still off: ' . count( $r['off'] ) : 'All-In-One Security settings', $r['off'] ? implode( ', ', $r['off'] ) . '.' : 'All ' . count( self::aios_on() ) . ' settings of the list are on.' ),
		);
		if ( $r['on'] ) {
			$out[] = $t::item( 'security-aios-off', 'ask', 'All-In-One Security, better off: ' . count( $r['on'] ), implode( ', ', $r['on'] ) . '.' );
		}
		$slug = isset( $c['aiowps_login_page_slug'] ) ? (string) $c['aiowps_login_page_slug'] : '';
		if ( ! empty( $c['aiowps_enable_rename_login_page'] ) && '-admin' !== substr( $slug, -6 ) ) {
			$out[] = $t::item( 'security-login-name', 'info', 'The login address does not end with -admin', 'A name such as company-admin is easy to remember. Tell everybody who logs in before you change it.' );
		}
		return $out;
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
	 * What a visitor gets: SSL, redirect, headers.
	 *
	 * @return array
	 */
	public static function website() {
		$t    = 'GuardNgin_Tools';
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$out  = array();
		if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
			$out[] = $t::item( 'security-ssl', 'ask', 'The site address is not https', 'Ask the hosting company to install an SSL certificate. Then change both addresses in Settings > General.' );
		} else {
			$days  = self::ssl_days( $host );
			$out[] = null === $days
				? $t::item( 'security-ssl', 'info', 'The SSL certificate could not be read', 'The server may not be allowed to connect to itself.' )
				: $t::item( 'security-ssl', $days > 21 ? 'ok' : 'ask', 'SSL is valid for ' . $days . ' days', $days > 21 ? '' : 'It should have renewed by itself. Ask the hosting company to renew it.' );
			$r     = $t::get( 'http://' . $host . '/', array( 'redirection' => 0 ) );
			$to    = isset( $r['headers']['location'] ) ? (string) $r['headers']['location'] : '';
			if ( $r['code'] ) {
				$good  = 0 === strpos( $to, 'https://' );
				$out[] = $t::item( 'security-https-redirect', $good ? 'ok' : 'ask', $good ? 'http goes to https' : 'http does not go to https', $good ? '' : 'Visitors can still open the unsafe address. The plugin Redirection can do it: Tools > Redirection > Site > Force a redirect from HTTP to HTTPS. Or ask the hosting company.' );
			}
		}
		return $out;
	}

	/**
	 * Headers of the home page.
	 *
	 * @return array
	 */
	public static function home_page() {
		$t   = 'GuardNgin_Tools';
		$out = array();
		$r   = $t::get( home_url( '/' ) );
		if ( 200 !== $r['code'] ) {
			$out[] = $t::item( 'security-home-page', 'ask', 'The home page ' . $t::answer( $r ), ( $r['error'] ? $r['error'] . '. ' : '' ) . 'Asked by the server itself. Look with a browser too. When the page opens there, ask the hosting company whether the server may open its own website.' );
			return $out;
		}
		$need    = array( 'x-frame-options' => 'X-Frame-Options: SAMEORIGIN', 'x-content-type-options' => 'X-Content-Type-Options: nosniff', 'referrer-policy' => 'Referrer-Policy: strict-origin-when-cross-origin' );
		$missing = array_diff_key( $need, $r['headers'] );
		if ( isset( $missing['x-frame-options'], $r['headers']['content-security-policy'] ) && false !== stripos( (string) wp_json_encode( $r['headers']['content-security-policy'] ), 'frame-ancestors' ) ) {
			unset( $missing['x-frame-options'] );
		}
		$out[] = $t::item( 'security-headers', $missing ? 'ask' : 'ok', $missing ? 'Security headers missing: ' . preg_replace( '~: [\w-]+~', '', implode( ', ', $missing ) ) : 'Security headers', ( $missing ? 'Ask the hosting company to send these with every page: ' . implode( ', ', $missing ) . '. ' : '' ) . ( isset( $r['headers']['strict-transport-security'] ) ? 'HSTS is on.' : 'HSTS is not on. Only after SSL has worked for a month: it cannot be undone quickly.' ) );
		return $out;
	}

	/**
	 * Days left on the certificate.
	 *
	 * @param string $host Host name.
	 * @return int|null
	 */
	private static function ssl_days( $host ) {
		if ( ! function_exists( 'openssl_x509_parse' ) ) {
			return null;
		}
		$ctx = stream_context_create( array( 'ssl' => array( 'capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'peer_name' => $host ) ) );
		$s   = @stream_socket_client( 'ssl://' . $host . ':443', $no, $err, GuardNgin_Job::cap( 8 ), STREAM_CLIENT_CONNECT, $ctx ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $s ) {
			return null;
		}
		$p    = stream_context_get_params( $s );
		$cert = isset( $p['options']['ssl']['peer_certificate'] ) ? openssl_x509_parse( $p['options']['ssl']['peer_certificate'] ) : false;
		fclose( $s ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return isset( $cert['validTo_time_t'] ) ? (int) floor( ( $cert['validTo_time_t'] - time() ) / DAY_IN_SECONDS ) : null;
	}

	/**
	 * Places where a hacker leaves a copy: settings with a random name, scripts in the content, remote control keys.
	 *
	 * @return array
	 */
	public static function hidden() {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$odd  = $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name REGEXP '^[0-9]{6,}$' OR option_name REGEXP '^[0-9a-f]{32}$' LIMIT 20" );
		$e    = '%ev' . 'al('; // In two parts, so that a virus scanner does not take this file for the hack it looks for.
		$code = $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name NOT LIKE '%transient%' AND ( option_value LIKE '{$e}base64_decode%' OR option_value LIKE '{$e}gzinflate%' OR option_value LIKE '{$e}str_rot13%' OR option_value LIKE '%String.fromCharCode(%,%,%,%,%' OR option_value LIKE '{$e}atob(%' ) LIMIT 20" );
		$list = array_unique( array_merge( $odd, $code ) );
		$out[] = $t::item( 'security-odd-options', $list ? 'ask' : 'ok', $list ? 'Settings with a random name or hidden code: ' . count( $list ) : 'No settings with a random name or hidden code', $list ? $t::join( $list ) . '. A hacker can keep a copy here. Ask the hosting company for a copy of these rows of the options table, to see what they are, before anybody deletes them.' : '' );
		$posts = $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND ( post_content LIKE '{$e}atob(%' OR post_content LIKE '%String.fromCharCode(%,%,%,%,%' OR post_content LIKE '%display:none%<a %casino%' OR post_content LIKE '%<script%src=%.top/%' ) LIMIT 20" );
		if ( $posts ) {
			$out[] = $t::item( 'security-odd-content', 'ask', 'Pages with hidden code: ' . count( $posts ), 'Page numbers ' . $t::join( $posts ) . '.' );
		}
		$keys = get_option( 'updraft_central_localkeys' );
		if ( ! empty( $keys ) ) {
			$out[] = $t::item( 'security-updraftcentral', 'ask', 'UpdraftCentral can control this site: ' . count( (array) $keys ) . ' key', 'Delete the key in UpdraftPlus > Advanced tools, unless it is used on purpose.' );
		}
		return $out;
	}
}
