<?php
/**
 * The standard plugins from wordpress.org: the download, the proof that every file is the one of wordpress.org, the installation, and
 * the way back when it breaks a page or when PHP dies in the middle. Made after the installation of Form Vault.
 *
 * Only where no plugin of this kind is on the website now. A list cannot know every plugin. So one that is not in it, but whose name or
 * words on wordpress.org sound like it, is a question for a person. A standard plugin that somebody took away comes back once by itself, see
 * GuardNgin_Return. When that was before GuardNgin remembered it, it is a question too.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';
require_once __DIR__ . '/class-guardngin-plugin-list.php';
require_once __DIR__ . '/class-guardngin-standard-timer.php';
require_once __DIR__ . '/class-guardngin-return-work.php'; // lane back.

/**
 * Class GuardNgin_Standard_Install
 */
class GuardNgin_Standard_Install {

	/** Where they come from. Nothing else is ever installed. The version comes from the first one, the addresses are made here. */
	const INFO = 'https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&slug=%s&fields%%5Bsections%%5D=0&fields%%5Bversions%%5D=0&fields%%5Breviews%%5D=0&fields%%5Bbanners%%5D=0&fields%%5Bscreenshots%%5D=0';
	const ZIP  = 'https://downloads.wordpress.org/plugin/%1$s.%2$s.zip';
	const SUMS = 'https://downloads.wordpress.org/plugin-checksums/%1$s/%2$s.json';

	/**
	 * The plugins. kind = what they do. first = the version that this was tested with. largest = largest zip in bytes. sign = an option
	 * that shows that it was here before. others = folders of plugins that do the same. words = what others of this kind say about
	 * themselves, see doubts(). ask, look = the question then, and what a person must find out. hosts = folders and files in mu-plugins of
	 * hosting companies that make backups themselves.
	 */
	const PLUGINS = array(
		'aios'    => array(
			'name'    => 'All-In-One Security',
			'kind'    => 'security plugin',
			'file'    => 'all-in-one-wp-security-and-firewall/wp-security.php',
			'first'   => '5.5.1',
			'largest' => 15728640,
			'sign'    => 'aio_wp_security_configs',
			'why'     => 'It stops robots that guess passwords, and it closes the usual ways into a website.',
			'risk'    => 'Two of them at once can block each other, or lock people out.',
			'others'  => array(
				'wordfence'                     => 'Wordfence',
				'wordfence-login-security'      => 'Wordfence Login Security',
				'better-wp-security'            => 'Solid Security (Kadence Security)',
				'ithemes-security-pro'          => 'Solid Security Pro',
				'sucuri-scanner'                => 'Sucuri',
				'sg-security'                   => 'Security Optimizer (SiteGround)',
				'wp-cerber'                     => 'WP Cerber',
				'wp-simple-firewall'            => 'Shield',
				'secupress'                     => 'SecuPress',
				'secupress-pro'                 => 'SecuPress Pro',
				'bulletproof-security'          => 'BulletProof Security',
				'defender-security'             => 'Defender',
				'wp-defender'                   => 'Defender Pro',
				'ninjafirewall'                 => 'NinjaFirewall',
				'nfwplus'                       => 'NinjaFirewall Pro',
				'malcare-security'              => 'MalCare',
				'imunify-security'              => 'Imunify Security',
				'security-ninja'                => 'Security Ninja',
				'security-ninja-premium'        => 'Security Ninja Pro',
				'security-malware-firewall'     => 'CleanTalk Security',
				'gotmls'                        => 'Anti-Malware Security and Brute-Force Firewall',
				'hide-my-wp'                    => 'Hide My WP Ghost',
				'anti-spam'                     => 'Titan Anti-spam and Security',
				'jetpack-protect'               => 'Jetpack Protect',
				'really-simple-ssl'             => 'Really Simple Security',
				'really-simple-ssl-pro'         => 'Really Simple Security Pro',
				'limit-login-attempts'          => 'Limit Login Attempts',
				'limit-login-attempts-reloaded' => 'Limit Login Attempts Reloaded',
				'loginizer'                     => 'Loginizer',
				'loginizer-security'            => 'Loginizer Pro',
				'wps-limit-login'               => 'WPS Limit Login',
				'wp-limit-login-attempts'       => 'WP Limit Login Attempts',
				'login-lockdown'                => 'Login Lockdown',
			),
			'words'   => '~security|firewall|malware|anti ?virus|brute ?force|limit login|login (?:attempt|limit|lock|protect|security)|lockdown~i',
			'ask'     => 'Is this a security plugin already?',
			'look'    => 'Look what it does. When it does not lock the login after wrong passwords, and has no firewall, both can be there: click.',
			'hosts'   => array(),
		),
		'updraft' => array(
			'name'    => 'UpdraftPlus',
			'kind'    => 'backup plugin',
			'file'    => 'updraftplus/updraftplus.php',
			'first'   => '1.26.17',
			'largest' => 31457280,
			'sign'    => 'updraft_interval',
			'why'     => 'It makes a copy of the website again and again. Without one nothing can be brought back.',
			'risk'    => 'Two of them at once fill the disk and slow the website down.',
			'others'  => array(
				'worker'                     => 'ManageWP Worker',
				'all-in-one-wp-migration'    => 'All-in-One WP Migration',
				'boldgrid-backup'            => 'Total Upkeep',
				'boldgrid-backup-premium'    => 'Total Upkeep Premium',
				'backwpup'                   => 'BackWPup',
				'backwpup-pro'               => 'BackWPup Pro',
				'duplicator'                 => 'Duplicator',
				'duplicator-pro'             => 'Duplicator Pro',
				'wpvivid-backuprestore'      => 'WPvivid',
				'wpvivid-backup-pro'         => 'WPvivid Pro',
				'jetpack-backup'             => 'Jetpack Backup',
				'vaultpress'                 => 'VaultPress',
				'blogvault-real-time-backup' => 'BlogVault',
				'backup'                     => 'JetBackup',
				'backup-backup'              => 'Backup Migration',
				'wp-staging'                 => 'WP Staging',
				'wp-staging-pro'             => 'WP Staging Pro',
				'xcloner-backup-and-restore' => 'XCloner',
				'backupbuddy'                => 'Solid Backups',
				'solid-backups'              => 'Solid Backups',
				'snapshot-backups'           => 'Snapshot',
				'wp-time-capsule'            => 'WP Time Capsule',
				'wp-backitup'                => 'WP BackItUp',
				'wp-database-backup'         => 'WP Database Backup',
				'wp-db-backup'               => 'Database Backup for WordPress',
				'backupwordpress'            => 'BackUpWordPress',
				'everest-backup'             => 'Everest Backup',
			),
			'words'   => '~back ?up~i',
			'ask'     => 'Does this make backups already?',
			'look'    => 'Look whether it makes backups by itself, how often, and where they are. When it makes none, or when somebody wants a second one on this server too, click.',
			'hosts'   => array( 'wpengine-common' => 'WP Engine', 'kinsta-mu-plugins' => 'Kinsta', 'kinsta-mu-plugins.php' => 'Kinsta', 'pantheon-mu-plugin' => 'Pantheon', 'pantheon.php' => 'Pantheon', 'wpcomsh' => 'WordPress.com', 'wpcomsh-loader.php' => 'WordPress.com', 'gd-system-plugin' => 'GoDaddy', 'gd-system-plugin.php' => 'GoDaddy', 'nexcess-mapps' => 'Nexcess', 'nexcess-mapps.php' => 'Nexcess', 'wpmudev-hosting' => 'WPMU DEV', 'wpmudev-hosting.php' => 'WPMU DEV' ),
		),
	);

	/**
	 * Site option, written before the first file. Id => version. files: name => size, as in the zip. before: the same of earlier tries.
	 * done: is every file there and the one of wordpress.org? on: when GuardNgin switched it on, 0 = never yet. bad: tries since it last
	 * worked. time: of the last one. broke: what went wrong on the website while it was on.
	 * SAID in it: what wordpress.org says about the other plugins. Folder => the ids above that it can be instead of.
	 */
	const FILES = 'guardngin_standard_files';

	const SAID = '.said';

	/** lane https-only: Really Simple Security, free and Pro. Many websites use it only for https. Both keep their settings in the row HTTPS_ROW. */
	const HTTPS     = array( 'really-simple-ssl', 'really-simple-ssl-pro' );
	const HTTPS_ROW = 'rsssl_options';

	/**
	 * lane https-only: names in that row that protect nothing, whatever their value is. Read in the code of 9.0.0 to 9.8.5. First https, its redirect, mixed
	 * content, the certificate, and its own notices. Then what only says how another function works: that one has a switch, and it is in HTTPS_OFF.
	 */
	const HTTPS_ANY = array(
		'ssl_enabled', 'site_has_ssl', 'redirect', 'do_not_edit_htaccess', 'mixed_content_fixer', 'switch_mixed_content_fixer_hook', 'admin_mixed_content_fixer', 'mixedcontentscan',
		'letsencrypt', 'accept_le_terms', 'activate_ssl', 'directories', 'dns-verification', 'domain', 'email_address', 'generation', 'installation', 'include_alias', 'store_credentials', 'verification_type', 'disable_ocsp', 'system-status',
		'cloudways_api_key', 'cloudways_user_email', 'cpanel_host', 'cpanel_password', 'cpanel_username', 'directadmin_host', 'directadmin_password', 'directadmin_username', 'plesk_host', 'plesk_password', 'plesk_username',
		'other_host_type', 'review_notice_shown', 'dismiss_all_notices', 'download-system-status', 'delete_data_on_uninstall', 'notifications_email_address', 'send_verification_email', 'send_notifications_email', 'premium_support', 'license',
		'password_change_roles', 'password_change_frequency', 'new_admin_user_login',
		'404_blocking_threshold', '404_blocking_lockout_duration', '404_blocking_captcha_trigger',
		'enabled_captcha_provider', 'captcha_fully_enabled', 'captcha_verified', 'recaptcha_site_key', 'recaptcha_secret_key', 'hcaptcha_site_key', 'hcaptcha_secret_key',
		'limit_login_attempts_amount', 'limit_login_attempts_duration', 'limit_login_attempts_locked_out_duration', 'limit_login_attempts_captcha', 'enable_limited_password_reset_attempts',
		'hsts_preload', 'hsts_subdomains', 'hsts_max_age', 'permissions_policy', 'csp_frame_ancestors_urls', 'content_security_policy_source_directives', 'xmlrpc_allow_list',
		'two_fa_forced_roles', 'two_fa_grace_period', 'two_fa_enabled_roles_email', 'two_fa_enabled_roles_totp', 'change_login_url_failure_url',
		'vulnerabilities_intro_shown', 'enable_feedback_in_plugin', 'vulnerability_notification_dashboard', 'vulnerability_notification_sitewide', 'vulnerability_notification_email_admin', 'measures_enabled',
	);

	/** lane https-only: names in that row that protect something. They have to be off. */
	const HTTPS_OFF = array(
		'enable_firewall', 'event_log_enabled', 'enable_limited_login_attempts', 'login_protection_enabled', 'enable_passkey_login', 'change_login_url_enabled', 'change_login_url',
		'enforce_password_security_enabled', 'enforce_frequent_password_change', 'login_cookie_expiration', 'hide_rememberme', 'enable_hibp_check', 'enable_vulnerability_scanner',
		'disable_anyone_can_register', 'disable_file_editing', 'block_code_execution_uploads', 'hide_wordpress_version', 'disable_login_feedback', 'disable_indexing', 'disable_user_enumeration',
		'disable_x_powered_by_header', 'rename_admin_user', 'disable_xmlrpc', 'block_display_is_login', 'change_debug_log_location', 'disable_application_passwords', 'block_admin_creation', 'disable_http_methods',
		'rename_db_prefix', 'permission_detection', 'file_change_detection', 'file_change_exclusions', 'xmlrpc_status', 'xmlrpc_status_lm_enabled_once',
		'x_xss_protection', 'x_content_type_options', 'x_frame_options', 'referrer_policy', 'hsts', 'cross_origin_opener_policy', 'cross_origin_resource_policy', 'cross_origin_embedder_policy',
		'enable_permissions_policy', 'upgrade_insecure_requests', 'csp_frame_ancestors', 'csp_status', 'csp_status_lm_enabled_once',
	);

	/** Folders of plugins that are part of the standard, or known: no question. */
	const KNOWN = array( 'guardngin', 'form-vault', 'all-in-one-wp-security-and-firewall', 'updraftplus', 'wps-hide-login' );

	/** Seconds for the questions about other plugins. The rest is asked the next time. */
	const ASK = 8;

	/** So often GuardNgin tries it, once a night. Then it is for the team. */
	const TRIES = 3;

	/** An unpacked plugin needs so many times the size of its zip. */
	const SPACE = 8;

	/** Version of the last download. @var string */
	private static $version = '';

	/**
	 * The actions, for GuardNgin_Standard::fixes().
	 *
	 * @return array
	 */
	public static function fixes() {
		$out = array();
		foreach ( self::PLUGINS as $id => $p ) {
			$out[ GuardNgin_Standard::FIX . $id . '-install' ] = array( 'title' => 'Install ' . $p['name'] . ' and switch it on', 'auto' => true, 'undo' => true, 'retry' => true );
			// lane back.
			$out[ GuardNgin_Return_Work::no( $id ) ] = array( 'title' => 'Leave ' . $p['name'] . ' off', 'auto' => false, 'undo' => true );
		}
		return $out;
	}

	/**
	 * Is the plugin there?
	 *
	 * @param string $id Id.
	 * @return array there, on, blind (nobody knows).
	 */
	public static function find( $id ) {
		$file = self::PLUGINS[ $id ]['file'];
		return GuardNgin_Sight::aside( // It says itself that it could not look.
			static function () use ( $file ) {
				$at    = WP_PLUGIN_DIR . '/' . $file;
				$there = GuardNgin_Sight::is_file( $at );
				return array( 'there' => $there, 'on' => GuardNgin_Tools::active( $file ), 'blind' => ! $there && ! GuardNgin_Sight::gone( $at ) );
			}
		);
	}

	/**
	 * What GuardNgin put into the folder of the plugin.
	 *
	 * @param string $id Id.
	 * @return array See FILES. Empty = nothing.
	 */
	private static function record( $id ) {
		$all = get_site_option( self::FILES );
		return is_array( $all ) && isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] + array( 'version' => '', 'files' => array(), 'before' => array(), 'done' => 0, 'on' => 0, 'bad' => 0, 'time' => 0, 'broke' => '' ) : array();
	}

	/**
	 * Keep it.
	 *
	 * @param string $id  Id.
	 * @param array  $new Parts that are new.
	 */
	private static function keep( $id, $new ) {
		$all        = get_site_option( self::FILES );
		$all        = is_array( $all ) ? $all : array();
		$all[ $id ] = $new + self::record( $id );
		update_site_option( self::FILES, $all );
	}

	/**
	 * Whose files are in the folder, and are all of them there?
	 *
	 * @param string $id       Id.
	 * @param bool   $complete Only: is every file there? Else own means that they were compared, too.
	 * @return string own, half (own, but not complete, or not compared with wordpress.org yet, or not even one file came), mixed (half, with files of somebody else between them),
	 *                other. Empty = there is no such folder.
	 */
	private static function whose( $id, $complete = false ) {
		$dir = WP_PLUGIN_DIR . '/' . dirname( self::PLUGINS[ $id ]['file'] );
		$r   = self::record( $id );
		if ( ! GuardNgin_Sight::there( $dir ) ) {
			return $r && ! $r['done'] ? 'half' : '';
		}
		if ( ! $r || ( ! $r['done'] && ! $r['files'] && ! $r['before'] ) || ! GuardNgin_Sight::is_dir( $dir ) || ! GuardNgin_Sight::ask( 'is_readable', $dir ) ) {
			return 'other';
		}
		if ( $r['done'] ) {
			return 'own';
		}
		$have = array();
		$all  = new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS );
		foreach ( new RecursiveIteratorIterator( $all, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD ) as $f ) {
			$have[ str_replace( '\\', '/', substr( $f->getPathname(), strlen( $dir ) + 1 ) ) ] = $f->isLink() ? -1 : $f->getSize();
		}
		// PHP writes its errors into a file "error_log" next to the code.
		unset( $have['error_log'] );
		return array_diff_key( $have, $r['files'] + $r['before'] ) ? 'mixed' : ( ! $complete || array_diff_assoc( $r['files'], $have ) ? 'half' : 'own' );
	}

	/**
	 * Files of all plugins that are on.
	 *
	 * @return array Folder => folder/file.php. Without a folder the file counts as one.
	 */
	private static function active() {
		$out = array();
		$on  = array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
		foreach ( array_filter( $on, 'is_string' ) as $file ) {
			$out[ '.' === dirname( $file ) ? basename( $file, '.php' ) : dirname( $file ) ] = $file;
		}
		return $out;
	}

	/**
	 * Is no plugin on that does the same, or that could?
	 *
	 * @param string $id Id.
	 * @return bool
	 */
	public static function alone( $id ) {
		return ! self::others( $id ) && ! self::doubts( $id )[0];
	}

	/**
	 * Plugins that are on and do the same.
	 *
	 * @param string $id Id.
	 * @return array Names.
	 */
	private static function others( $id ) {
		return array_values( array_unique( array_diff_key( array_intersect_key( self::PLUGINS[ $id ]['others'], self::active() ), array_flip( array_merge( GuardNgin_Security_Swap::beside( $id ), self::https_only() ) ) ) ) ); // lanes security-switch and https-only
	}

	/**
	 * lane security-switch: other security plugins that are on, and that GuardNgin does not change to All-In-One Security.
	 *
	 * @param string[] $known Folders of the ones that it changes.
	 * @return string[] Names.
	 */
	public static function unknown( $known ) {
		return array_values( array_unique( array_merge( array_values( array_diff_key( array_intersect_key( self::PLUGINS['aios']['others'], self::active() ), array_flip( array_merge( $known, self::https_only() ) ) ) ), self::doubts( 'aios', $known )[0] ) ) );
	}

	/**
	 * lane https-only: Really Simple Security, when it does nothing but https, its redirect, and mixed content. Then it protects nothing that
	 * All-In-One Security protects, both can be on, and it stays. One function more that is on, or one name that is not known: it is a security
	 * plugin like the others. A name that is not known also counts when it is off, because nobody knows what "off" is there.
	 *
	 * @return string[] Its folders. Empty = it is not on, or it does more.
	 */
	public static function https_only() {
		$on = array_intersect( self::HTTPS, array_keys( self::active() ) );
		if ( ! $on || is_multisite() ) {
			return array(); // In a network it can have its settings in another place.
		}
		$all = get_option( self::HTTPS_ROW );
		if ( ! is_array( $all ) || ! $all ) {
			return array();
		}
		// Some are saved with the value that they have before anybody chooses one. 48 hours are what WordPress does itself. The free version never sends these headers.
		$same = array( 'login_cookie_expiration' => '48' ) + ( in_array( 'really-simple-ssl-pro', $on, true ) ? array() : array( 'x_xss_protection' => 'zero', 'referrer_policy' => 'strict-origin-when-cross-origin', 'csp_frame_ancestors' => 'self' ) );
		foreach ( $all as $name => $value ) {
			if ( in_array( $name, self::HTTPS_ANY, true ) ) {
				continue;
			}
			$off = ! $value || 'disabled' === $value || ( isset( $same[ $name ] ) && is_scalar( $value ) && $same[ $name ] === (string) $value );
			if ( ! $off || ! in_array( $name, self::HTTPS_OFF, true ) ) {
				return array();
			}
		}
		return array_values( $on );
	}

	/**
	 * Plugins that could do the same, by their name, their folder, their description, or their words on wordpress.org. A loader file of the hosting company
	 * can be one, too.
	 *
	 * @param string        $id   Id.
	 * @param string[]|null $skip lane security-switch: folders that are known. Null = the ones that GuardNgin changes now.
	 * @return array Names. And the folders of plugins about which wordpress.org was not asked yet.
	 */
	private static function doubts( $id, $skip = null ) {
		$skip = array_merge( null === $skip ? GuardNgin_Security_Swap::beside( $id ) : $skip, 'aios' === $id ? self::https_only() : array() ); // lane https-only
		$p    = self::PLUGINS[ $id ];
		$said = self::said();
		$left = array();
		$head = array( 'name' => 'Plugin Name', 'says' => 'Description' );
		$is   = static function ( $folder, $of ) use ( $p ) {
			return (bool) preg_match( $p['words'], strtr( $folder . ' ' . $of['name'] . ' ' . $of['says'], '-_', '  ' ) );
		};
		$out  = GuardNgin_Sight::aside( // A file that cannot be read still has its folder.
			static function () use ( $id, $p, $said, $is, $head, $skip, &$left ) {
				$out = array();
				foreach ( array_diff_key( self::active(), array_flip( array_merge( self::KNOWN, $skip ) ) ) as $slug => $file ) {
					$of   = GuardNgin_Sight::data( WP_PLUGIN_DIR . '/' . $file, $head );
					$name = $of['name'];
					if ( $is( $slug, $of ) || ( isset( $said[ $slug ] ) && in_array( $id, $said[ $slug ], true ) ) ) {
						$out[] = '' === $name ? $slug : GuardNgin_Text::short( $name );
					} elseif ( ! isset( $said[ $slug ] ) ) {
						$left[] = $slug;
					}
				}
				foreach ( array_diff( GuardNgin_Sight::names( WPMU_PLUGIN_DIR ), GuardNgin_Security_Swap::shims( $skip ) ) as $one ) {
					$of = '.php' === substr( $one, -4 ) && 0 !== strpos( $one, 'aios-' ) ? GuardNgin_Sight::data( WPMU_PLUGIN_DIR . '/' . $one, $head ) : null;
					if ( isset( $p['hosts'][ $one ] ) ) {
						$out[] = 'the hosting company ' . $p['hosts'][ $one ];
					} elseif ( $of && $is( $one, $of ) ) {
						$out[] = GuardNgin_Text::short( '' === $of['name'] ? $one : $of['name'] ) . ' (in mu-plugins)';
					}
				}
				return $out;
			}
		);
		return array( array_values( array_unique( $out ) ), $left );
	}

	/**
	 * What wordpress.org says about the other plugins.
	 *
	 * @return array See SAID.
	 */
	private static function said() {
		$all = get_site_option( self::FILES );
		return is_array( $all ) && isset( $all[ self::SAID ] ) && is_array( $all[ self::SAID ] ) ? $all[ self::SAID ] : array();
	}

	/**
	 * Ask wordpress.org about plugins, and keep what it says. One that is not there is known only by its name.
	 *
	 * @param array $slugs Folders.
	 * @return bool Is there an answer for all of them?
	 */
	private static function hear( $slugs ) {
		$until = microtime( true ) + self::ASK;
		$bad   = 0;
		$said  = array_intersect_key( self::said(), self::active() );
		foreach ( $slugs as $slug ) {
			if ( $bad > 1 || microtime( true ) > $until ) {
				break;
			}
			$r    = wp_safe_remote_get( sprintf( self::INFO, rawurlencode( $slug ) ), array( 'timeout' => 5, 'user-agent' => 'GuardNgin', 'limit_response_size' => 2097152 ) );
			$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
			$is   = 200 === $code ? json_decode( wp_remote_retrieve_body( $r ), true ) : array();
			if ( ! in_array( $code, array( 200, 404 ), true ) || ! is_array( $is ) ) {
				++$bad;
				continue;
			}
			$text          = ( isset( $is['name'] ) && is_string( $is['name'] ) ? $is['name'] : '' ) . ' ' . implode( ' ', isset( $is['tags'] ) && is_array( $is['tags'] ) ? array_keys( $is['tags'] ) : array() );
			$said[ $slug ] = array();
			foreach ( self::PLUGINS as $id => $p ) {
				if ( preg_match( $p['words'], strtr( $text, '-_', '  ' ) ) ) {
					$said[ $slug ][] = $id;
				}
			}
		}
		$all               = get_site_option( self::FILES );
		$all               = is_array( $all ) ? $all : array();
		$all[ self::SAID ] = $said;
		update_site_option( self::FILES, $all );
		return ! array_diff( $slugs, array_keys( $said ) );
	}

	/**
	 * Was it here before, and GuardNgin_Return knows nothing about it? Then somebody took it away long ago, and it does not come back by itself.
	 *
	 * @param string $id  Id.
	 * @param array  $now See find().
	 * @return bool
	 */
	private static function decided( $id, $now ) {
		$p     = self::PLUGINS[ $id ];
		$r     = self::record( $id );
		$times = get_option( GuardNgin_Standard_Timer::TIMES, array() );
		if ( isset( $times[ $p['file'] ] ) || ( $r && $r['on'] ) || ( $now['there'] && 'other' === self::whose( $id ) ) ) {
			return true;
		}
		// Its settings are there, and they are not left from a try of GuardNgin that did not work.
		return ! $r && false !== get_option( $p['sign'] );
	}

	/**
	 * The plugin is not on. What does a person read?
	 *
	 * @param string $id    Id.
	 * @param string $point Id of the point.
	 * @return array Items.
	 */
	public static function points( $id, $point ) {
		$t    = 'GuardNgin_Tools';
		$p    = self::PLUGINS[ $id ];
		$name = $p['name'];
		$fix  = GuardNgin_Standard::FIX . $id . '-install';
		// Without a security plugin the website works, and our team takes care of it. A website without a backup is never a quiet line.
		$team = array( 'who' => 'updraft' === $id ? 'you' : 'team' );
		$now  = self::find( $id );
		if ( $now['on'] && $now['there'] ) {
			return array( $t::item( $point, 'ask', $name . ' is on, but it does not run', 'It is in the list of plugins, and nothing of it is loaded. Look under Plugins, and into the PHP errors.' ) + $team );
		}
		// lane security-switch.
		$swap = 'aios' === $id ? GuardNgin_Security_Swap::points() : null;
		if ( null !== $swap ) {
			return $swap;
		}
		$others = self::others( $id );
		if ( $others ) {
			$list = implode( ' and ', $others );
			return array( $t::item( $point, 'ask', 'Another ' . $p['kind'] . ' is on: ' . $list, 'The standard is ' . $name . '. ' . $p['risk'] . ' So GuardNgin does not install it beside the other one. To change over: 1. Make a backup. 2. Note what is set in ' . $list . '. ' . ( 'aios' === $id ? '3. When it has a firewall that runs before WordPress, take that out in its own settings first (Wordfence: Firewall > All Firewall Options > Remove Extended Protection), and wait 5 minutes. 4.' : '3. Look where it keeps its backups, and keep the newest one. 4.' ) . ' Switch it off and delete it. In the next night GuardNgin installs ' . $name . ' by itself.' ) + array( 'who' => 'team' ) ); // The other one does the work.
		}
		if ( is_multisite() ) {
			return array( $t::item( $point, 'ask', 'This network of websites has no ' . $p['kind'], $p['why'] . ' In a network one plugin counts for all websites, so GuardNgin does not install it by itself. Install ' . $name . ' under Network Admin > Plugins.' ) + $team );
		}
		if ( $now['blind'] ) {
			return array( $t::item( $point, 'info', $name . ' is not on, and GuardNgin could not look for it', 'The folder of the plugins, or a file in it, cannot be read. Ask the hosting company to correct the rights of the files in wp-content/plugins.' ) + array( 'unknown' => 'try' ) + $team );
		}
		// lane back.
		$back = GuardNgin_Return_Work::points( $id, $point );
		if ( null !== $back ) {
			return $back;
		}
		if ( GuardNgin_Return::holds( $id ) ) {
			$team = array( 'who' => 'team' );
		} elseif ( self::decided( $id, $now ) ) {
			$paid = 'updraft' === $id && ! $now['there'] ? ' Was it the paid version? Then install that one again: the button installs the free one.' : '';
			return array( $t::item( $point, 'ask', $now['there'] ? $name . ' is switched off' : $name . ' was deleted', 'Somebody did that, and GuardNgin does not know when. So it does not change it by itself. ' . $p['why'] . $paid . ' Bring it back with the first button. Or leave it off: then this point goes away.', $fix ) + array( 'fixes' => array( GuardNgin_Return_Work::no( $id ) ) ) + $team );
		}
		$whose = self::whose( $id );
		if ( 'mixed' === $whose ) {
			return array( $t::item( $point, 'ask', $name . ' is only half there, and other files are in its folder', 'So it cannot be switched on. GuardNgin does not touch the files of somebody else. Look into the folder wp-content/plugins/' . dirname( $p['file'] ) . '. When nobody needs it, delete it: then GuardNgin installs the plugin again.' ) + $team );
		}
		if ( 'other' === $whose && ! $now['there'] ) {
			return array( $t::item( $point, 'ask', 'A folder has the name of ' . $name . ', but the plugin is not in it', 'Look into wp-content/plugins/' . dirname( $p['file'] ) . '. GuardNgin does not touch the files of somebody else. When nobody needs them, delete the folder: then GuardNgin installs the plugin. ' . $p['why'] ) + $team );
		}
		$r  = self::record( $id );
		$no = GuardNgin_Return::holds( $id ) ? array( 'fixes' => array( GuardNgin_Return_Work::no( $id ) ) ) : array(); // lane back.
		if ( $r && $r['broke'] ) {
			return array( $t::item( $point, 'ask', 'This website does not work with ' . $name, 'GuardNgin installed it and switched it off again. ' . $r['broke'] . ' It does not try that again by itself. Look into the PHP errors: often two plugins do not go together. ' . $p['why'], $fix ) + $no + $team );
		}
		$doubts = self::doubts( $id )[0];
		if ( $doubts ) {
			return array( $t::item( $point, 'ask', $p['ask'] . ' ' . implode( ', ', $doubts ), 'Its name, its description, or its words on wordpress.org sound like it. The standard is ' . $name . '. ' . $p['risk'] . ' So GuardNgin does not install it by itself here. ' . $p['look'], $fix ) + array( 'confirm' => $p['risk'] . ' ' . $p['look'] ) + ( preg_grep( '~^the hosting company ~', $doubts ) ? array( 'who' => 'team' ) : $team ) ); // That one makes them, so nothing is missing.
		}
		if ( $r && $r['bad'] >= self::TRIES ) {
			return array( $t::item( $point, 'ask', $name . ' could not be installed: ' . $r['bad'] . ' tries did not work', 'The website works as before. The last reason is in History. Often the disk is full, or the hosting company stops PHP too early.', $fix ) + $no + $team );
		}
		if ( $r && $r['time'] < time() - 20 * HOUR_IN_SECONDS && ! GuardNgin_Runner::readonly() ) {
			GuardNgin_Fixes::try_again( $fix ); // Once a night.
		}
		return array( $t::item( $point, 'fix', 'This website has no ' . $p['kind'], $p['why'] . ' GuardNgin installs ' . $name . ' from wordpress.org, tests the website, and switches it off again when something is not as before.', $fix ) );
	}

	/**
	 * Install it and switch it on. Every step leaves a working website when PHP dies in it: the files alone do nothing, and a plugin that
	 * is on without its look at the pages is switched off by GuardNgin_Standard_Timer::broken_off().
	 *
	 * @param string $id   Id.
	 * @param bool   $auto Nobody has clicked: then not beside a plugin that could do the same.
	 * @param bool   $part It is a step of the change of the security plugin, which has asked already whether something else is at work.
	 * @return array ok, message, old, new, later.
	 */
	public static function install( $id, $auto = false, $part = false ) {
		$p    = self::PLUGINS[ $id ];
		$name = $p['name'];
		$file = $p['file'];
		$no   = static function ( $why ) {
			return array( 'ok' => false, 'later' => 1, 'message' => $why );
		};
		$now = self::find( $id );
		if ( $now['on'] ) {
			return array( 'ok' => true, 'message' => $name . ' is on already.' );
		}
		$work = $part ? '' : GuardNgin_Standard::others_work();
		if ( '' !== $work ) { // join 160: both test the website. No line in History, and the next night does it.
			return array( 'later' => 'night', 'none' => true ) + $no( $work . ' Try it again in some minutes. Nothing was changed.' );
		}
		if ( is_multisite() ) {
			return $no( 'In a network of websites GuardNgin does not install plugins.' );
		}
		if ( $now['blind'] ) {
			return $no( 'GuardNgin could not look into the folder of the plugins, so nothing was installed. Ask the hosting company to correct the rights of the files in wp-content/plugins.' );
		}
		$others = self::others( $id );
		if ( $others ) {
			return $no( implode( ' and ', $others ) . ' is on. ' . $p['risk'] . ' Nothing was installed.' );
		}
		$whose = self::whose( $id );
		if ( 'mixed' === $whose ) {
			return $no( $name . ' is only half there, and other files are in its folder. GuardNgin does not touch them.' );
		}
		if ( 'other' === $whose && ! $now['there'] ) {
			return $no( 'There is a folder with the name of ' . $name . ' in wp-content/plugins, and the plugin is not in it. GuardNgin does not touch the files of somebody else, so nothing was installed.' );
		}
		list( $doubts, $left ) = $auto ? self::doubts( $id ) : array( array(), array() );
		$r                     = self::record( $id );
		$try                   = array( 'bad' => $r ? $r['bad'] + 1 : 1, 'time' => time() );
		if ( ! $doubts && $left ) {
			$all    = self::hear( $left );
			$doubts = self::doubts( $id )[0];
			if ( ! $doubts && ! $all ) {
				self::keep( $id, $try );
				return $no( 'wordpress.org did not say what kind of plugins the other ones on this website are. One of them could be a ' . $p['kind'] . ' already, so nothing was installed.' );
			}
		}
		if ( $doubts ) {
			return $no( $p['ask'] . ' ' . implode( ', ', $doubts ) . '. ' . $p['risk'] . ' So nothing was installed by itself. ' . $p['look'] );
		}
		self::keep( $id, $try ); // Before the work: PHP can die.
		$class = GuardNgin_Standard::profile( $id );
		$was   = GuardNgin_Standard::website( $class ? $class::pages() : array() );
		if ( ! $was ) {
			return $no( 'The website gave GuardNgin no answer, or not a complete home page. So it could not see whether ' . $name . ' does any harm. Nothing was installed.' );
		}
		if ( '' === $whose || 'half' === $whose ) {
			$why = self::put( $id );
			if ( '' !== $why ) {
				return $no( $why );
			}
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		// lane back: what comes after it, and the login address that it makes again in the same moment.
		GuardNgin_Return_Work::begin( $id );
		$login = 'aios' === $id ? GuardNgin_Return_Work::address() : '';
		if ( '' !== $login ) {
			unset( $was[ wp_login_url() ] ); // That one moves.
		}
		update_option( GuardNgin_Standard_Timer::TRIAL, array( 'file' => $file, 'name' => $name, 'time' => time() ), true );
		$note = GuardNgin_Lock::fresh( GuardNgin_Standard_Timer::TRIAL );
		if ( ! is_array( $note ) || $note['file'] !== $file || $note['time'] < time() - MINUTE_IN_SECONDS ) {
			return $no( 'The database did not keep a note of GuardNgin, so ' . $name . ' was not switched on.' );
		}
		$bad   = '';
		$blind = false;
		try {
			$class && $class::arrive( false );
			$got = GuardNgin_Plugin_List::change(
				static function () use ( $file ) {
					GuardNgin_Watch::turns( $file, true ); // join 160: no hook says it, and a look at the website in the meantime would call it a change from outside.
					return activate_plugin( $file, '', false, true );
				}
			);
			$r   = $got['r'];
			$class && ! $got['stop'] && $class::arrive( true );
			if ( $got['stop'] ) {
				$blind = true; // It is not the fault of this plugin.
				$bad   = $got['stop'];
			} elseif ( is_wp_error( $r ) ) {
				$bad = 'WordPress could not switch it on: ' . rtrim( GuardNgin_Text::short( wp_strip_all_tags( $r->get_error_message() ) ), '. ' ) . '.';
			}
		} catch ( Throwable $e ) {
			$bad = 'It stopped with an error: ' . rtrim( GuardNgin_Text::short( $e->getMessage() ), '. ' ) . '.';
		}
		if ( '' === $bad ) {
			for ( $try = 1; $try <= self::TRIES; $try++ ) {
				$is = GuardNgin_Standard::website( array(), $was );
				if ( true === $is ) {
					break;
				}
			}
			$blind = null === $is;
			$bad   = true === $is ? '' : ( $blind ? 'The website gave GuardNgin no answer after it.' : 'The website was not as before.' );
		}
		if ( '' === $bad && '' !== $login ) {
			// lane back.
			$class = GuardNgin_Standard::profile( 'login' );
			for ( $try = 1, $is = null; $try <= self::TRIES && true !== $is; $try++ ) {
				$is = $class::works( $login );
			}
			$blind = null === $is;
			$bad   = true === $is ? '' : ( $blind ? 'The login page gave GuardNgin no answer after it.' : $is );
		}
		if ( '' === $bad && ( GuardNgin_Plugin_List::gone() || ! GuardNgin_Plugin_List::has( $file ) ) ) {
			$blind = true;
			$bad   = GuardNgin_Plugin_List::gone() ? 'GuardNgin itself was switched off in the meantime.' : 'It took too long.';
		}
		if ( '' !== $bad ) {
			$off = self::off( $id );
			self::keep( $id, array( 'broke' => $blind ? '' : $bad ) );
			GuardNgin_Return_Work::failed( $id, ! $blind ); // lane back.
			$say = $off ? $name . ' was switched off again. ' . $bad : $name . ' is still on: ' . lcfirst( $bad ) . ' Switch it off under Plugins.';
			return array( 'ok' => false, 'message' => $say ) + ( $blind ? array( 'later' => 1 ) : array() );
		}
		self::keep( $id, array( 'bad' => 0, 'broke' => '', 'on' => time() ) );
		// WordPress told nobody (silent), and the watch would call it a change from outside: a sign of a break-in.
		GuardNgin_Watch::plugin_on( $file );
		delete_option( GuardNgin_Standard_Timer::TRIAL );
		// lane back: when it was here before, somebody else can have chosen its settings.
		GuardNgin_Return_Work::back( $id ) || GuardNgin_Standard::agree( $id );
		return array( 'ok' => true, 'message' => $name . ( '' === $whose || 'half' === $whose ? ' ' . self::$version . ' is installed and on.' : ' is on.' ) . ' The website works as before. GuardNgin sets it up next.', 'old' => array(), 'new' => array() );
	}

	/**
	 * Switch it off. Its files and settings stay.
	 *
	 * Without the clean-up of the plugin itself: that can empty a file before it writes it again, and PHP can be killed then. The
	 * profile takes away what must go.
	 *
	 * @param string $id Id.
	 * @return bool Is it off?
	 */
	private static function off( $id ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$file = self::PLUGINS[ $id ]['file'];
		GuardNgin_Plugin_List::change(
			static function () use ( $file ) {
				GuardNgin_Watch::turns( $file, false ); // join 160
				deactivate_plugins( $file, true );
			},
			true
		);
		delete_option( GuardNgin_Standard_Timer::TRIAL );
		return false === GuardNgin_Plugin_List::has( $file );
	}

	/**
	 * Undo of the installation.
	 *
	 * @param string $id Id.
	 * @return array ok, message.
	 */
	public static function undo( $id ) {
		$name = self::PLUGINS[ $id ]['name'];
		$now  = self::find( $id );
		if ( ! $now['on'] ) {
			return $now['blind'] ? array( 'ok' => false, 'message' => 'GuardNgin could not look into the folder of the plugins.' ) : array( 'ok' => true, 'message' => $name . ' is off already.' );
		}
		$class = GuardNgin_Standard::profile( $id );
		$why   = $class ? (string) $class::leave() : '';
		if ( $why ) {
			return array( 'ok' => false, 'message' => $why );
		}
		$off = self::off( $id );
		$off && GuardNgin_Watch::plugin_off( self::PLUGINS[ $id ]['file'] );
		$off && GuardNgin_Return_Work::undone( $id ); // lane back.
		return $off
			? array( 'ok' => true, 'message' => $name . ' is off. Its files and its settings stay. GuardNgin does not switch it on again by itself.' )
			: array( 'ok' => false, 'message' => $name . ' is still on. Switch it off under Plugins.' );
	}

	/**
	 * Why can no plugin be installed on this website?
	 *
	 * @param string $name Name of the plugin.
	 * @return string Empty = it can.
	 */
	public static function closed( $name ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( ! wp_is_file_mod_allowed( 'guardngin_standard' ) ) {
			return 'This website forbids new plugins (DISALLOW_FILE_MODS in wp-config.php). Ask the hosting company to remove that line, or install ' . $name . ' by hand.';
		}
		if ( ! wp_is_writable( WP_PLUGIN_DIR ) || 'direct' !== get_filesystem_method( array(), WP_PLUGIN_DIR ) ) {
			return 'WordPress may not write in the folder of the plugins. Ask the hosting company to correct the owner and rights of the files.';
		}
		return '';
	}

	/**
	 * Download the newest version, unpack it, and compare every file with the list of wordpress.org.
	 *
	 * @param string $id Id.
	 * @return string Empty = done, otherwise the reason.
	 */
	private static function put( $id ) {
		$p    = self::PLUGINS[ $id ];
		$name = $p['name'];
		$slug = dirname( $p['file'] );
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		$why = self::closed( $name );
		if ( '' !== $why ) {
			return $why;
		}
		$dir  = WP_PLUGIN_DIR . '/' . $slug;
		$half = GuardNgin_Sight::there( $dir );
		$was  = self::record( $id );
		$got  = static::download( $id );
		if ( is_string( $got ) ) {
			return $name . ' was not installed: ' . $got . '. Nothing changed on this website.';
		}
		$files = static::listed( $got['zip'], $slug );
		if ( ! isset( $files[ basename( $p['file'] ) ] ) || array_diff_key( $files, $got['sums'] ) ) {
			wp_delete_file( $got['zip'] );
			return $name . ' was not installed: its zip is not the one of wordpress.org. Nothing changed on this website.';
		}
		// Before the work: a folder that is only half there is from GuardNgin, too.
		self::keep( $id, array( 'version' => $got['version'], 'files' => $files, 'before' => $was['files'] + $was['before'], 'done' => 0 ) );
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$skin      = new Automatic_Upgrader_Skin();
		$installer = new Plugin_Upgrader( $skin );
		$r         = $installer->install( $got['zip'], array( 'overwrite_package' => $half ) );
		wp_delete_file( $got['zip'] );
		if ( true !== $r || 'own' !== self::whose( $id, true ) ) {
			// WordPress often gives back nothing, and leaves the reason in its skin.
			$r = is_wp_error( $r ) || empty( $skin->result ) ? $r : $skin->result;
			return 'WordPress could not unpack ' . $name . ( is_wp_error( $r ) ? ': ' . rtrim( GuardNgin_Text::short( wp_strip_all_tags( $r->get_error_message() ) ), '. ' ) : '. Often the disk is full' ) . '.';
		}
		foreach ( $files as $one => $size ) {
			if ( ! in_array( GuardNgin_Sight::ask( 'hash_file', 'sha256', $dir . '/' . $one ), (array) $got['sums'][ $one ], true ) ) {
				return $name . ' was not switched on: the file ' . GuardNgin_Text::short( $one ) . ' is not the one of wordpress.org.';
			}
		}
		self::$version = $got['version'];
		self::keep( $id, array( 'before' => array(), 'done' => 1 ) );
		return '';
	}

	/**
	 * What is in the zip.
	 *
	 * @param string $zip  File.
	 * @param string $slug Folder.
	 * @return array Name in the folder => size. Empty = it cannot be read, or something is outside this folder.
	 */
	protected static function listed( $zip, $slug ) {
		$all = array();
		if ( class_exists( 'ZipArchive' ) ) {
			$z = new ZipArchive();
			if ( true !== $z->open( $zip ) ) {
				return array();
			}
			for ( $i = 0; $i < $z->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
				$one                 = $z->statIndex( $i );
				$all[ $one['name'] ] = (int) $one['size'];
			}
			$z->close();
		} else {
			// As WordPress does it on a server without that.
			require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
			$z = new PclZip( $zip );
			foreach ( (array) $z->listContent() as $one ) {
				if ( is_array( $one ) ) {
					$all[ $one['filename'] ] = (int) $one['size'];
				}
			}
		}
		$out = array();
		foreach ( $all as $name => $size ) {
			if ( 0 !== strpos( $name, $slug . '/' ) || false !== strpos( $name, '..' ) ) {
				return array();
			}
			if ( '/' !== substr( $name, -1 ) ) {
				$out[ substr( $name, strlen( $slug ) + 1 ) ] = $size;
			}
		}
		return $out;
	}

	/**
	 * The newest version of wordpress.org.
	 *
	 * @param string $id Id.
	 * @return array|string zip (file), version, sums (name => sha256, or more than one of them). A string = why not.
	 */
	protected static function download( $id ) {
		$p    = self::PLUGINS[ $id ];
		$slug = dirname( $p['file'] );
		foreach ( array( 'filesize', 'hash_file' ) as $f ) {
			if ( ! function_exists( $f ) ) {
				return "the hosting company has switched off $f() in PHP, so GuardNgin cannot check the files";
			}
		}
		// Not the usual name of WordPress: that has the address of the website in it.
		$args = array( 'timeout' => 10, 'user-agent' => 'GuardNgin', 'limit_response_size' => 2097152 );
		$ask  = static function ( $url ) use ( $args ) {
			$r = wp_safe_remote_get( $url, $args );
			$r = is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
			return is_array( $r ) ? $r : array();
		};
		$info    = $ask( sprintf( self::INFO, $slug ) );
		$version = isset( $info['version'] ) && is_string( $info['version'] ) && preg_match( '~^\d+(?:\.\d+){1,3}$~D', $info['version'] ) ? $info['version'] : '';
		if ( ! $version ) {
			return 'wordpress.org gave no complete answer';
		}
		if ( version_compare( $version, $p['first'], '<' ) ) {
			return 'the version there is too old';
		}
		if ( ( ! empty( $info['requires_php'] ) && version_compare( PHP_VERSION, $info['requires_php'], '<' ) ) || ( ! empty( $info['requires'] ) && version_compare( get_bloginfo( 'version' ), $info['requires'], '<' ) ) ) {
			return 'it needs a newer version of PHP or of WordPress';
		}
		$list = $ask( sprintf( self::SUMS, $slug, $version ) );
		$sums = array();
		foreach ( isset( $list['files'] ) && is_array( $list['files'] ) ? $list['files'] : array() as $one => $sum ) {
			if ( ! empty( $sum['sha256'] ) ) {
				$sums[ $one ] = $sum['sha256'];
			}
		}
		if ( ! $sums ) {
			return 'wordpress.org has no list of its files for version ' . $version . ' yet';
		}
		// Not download_url(): that takes any size. This goes to the disk piece by piece, and stops when it is too much.
		$free = GuardNgin_Sight::ask( 'disk_free_space', WP_PLUGIN_DIR );
		$zip  = wp_tempnam( $slug . '.zip' );
		$r    = wp_safe_remote_get( sprintf( self::ZIP, $slug, $version ), array( 'timeout' => 40, 'stream' => true, 'filename' => $zip, 'limit_response_size' => $p['largest'] + 1 ) + $args );
		$size = is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ? 0 : (int) @filesize( $zip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$want = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_header( $r, 'content-length' );
		$why  = ! $size || $size > $p['largest'] || $size < $want ? ( max( $size, $want ) > $p['largest'] ? 'its zip is much too large' : 'the download did not work' ) : '';
		if ( ! $why && $free && $free < $size * self::SPACE ) {
			$why = 'the disk of the server is almost full';
		}
		if ( $why ) {
			wp_delete_file( $zip );
			return $why;
		}
		return array( 'zip' => $zip, 'version' => $version, 'sums' => $sums );
	}
}
