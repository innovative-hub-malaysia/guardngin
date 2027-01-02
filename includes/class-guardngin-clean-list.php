<?php
/**
 * What known plugins leave behind when they are removed. Only what is in this list can be deleted by GuardNgin. Everything
 * else is only shown.
 *
 * Every line was compared on 2027-01-01 with the real plugin from wordpress.org: installed, used, deleted, and what stayed was
 * counted. Not in the list on purpose, because a person wrote it, or it is a copy or a proof:
 * - redirects of Rank Math, titles and texts for Google (Yoast, Rank Math), numbers of visitors (WP Statistics)
 * - enquiries, orders, users and files of visitors of any plugin
 * - backups (ai1wm-backups, aiowps_backups, and those in managewp/backups), files that Defender locked away. lane rests-self: old backups
 *   of the database in uploads/ithemes-security go, because that plugin made them by itself, and only with a copy.
 * - folders in which a file manager keeps files of people (uploads/file-manager, uploads/fileorganizer, afm-private). The backups that
 *   WP File Manager makes are in the list: they are made by the plugin alone, and only what fits into a copy goes.
 * - lists of sent emails: GuardNgin looks back into them
 *
 * The redirects of the plugin Redirection were written by a person too. They are in the list only after GuardNgin took them over,
 * see ready().
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Clean_List
 */
class GuardNgin_Clean_List {

	/** Start of the names of its fixes. After it comes the plugin. */
	const FIX = 'clean-';

	/** ManageWP: it has its own point while it is installed, and its keys are never copied. */
	const WORKER = 'managewp';

	/** Names of ManageWP without a key or an address in them. Only these are in the copy. */
	const HARMLESS = array( 'worker_migration_version', 'user_hit_count', 'mwp_core_autoupdate', 'mwp_maintenace_mode', 'mwp_incremental_update_active', 'mwp_public_keys_refresh_time', 'mwp_potential_key_time', 'mmb_network_admin_install' );

	/**
	 * Plugins that only name something and never use it: a list of tables to skip in a copy, a list of plugins that do not go
	 * together, or a name of their own that looks alike. Each of these places was read in the real plugin (2027-01-01).
	 */
	const MENTIONS = array(
		'wordfence'    => array( 'updraftplus', 'all-in-one-wp-security-and-firewall', 'simple-history', 'jetpack', 'complianz-gdpr' ),
		'wp-optimize'  => array( 'updraftplus', 'autoptimize' ),
		'easy-updates' => array( 'updraftplus' ),
		'link-checker' => array( 'updraftplus' ),
		'autoptimize'  => array( 'hummingbird-performance', 'litespeed-cache', 'sg-cachepress', 'simple-history', 'wp-smushit' ),
		'rank-math'    => array( 'litespeed-cache', 'redirection', 'elementor' ),
		'smush'        => array( 'wp-optimize' ),
		// lane resmush: it can take its settings over when somebody asks for it, and it warns when both are on.
		'schema-pro'   => array( 'seo-by-rank-math', 'seo-by-rank-math-pro' ),
		'sucuri'       => array( 'google-site-kit' ),
		'managewp'     => array( 'google-site-kit', 'breeze' ),
		// lane 156: tables that a backup may leave out, two that read its list once when somebody asks for it, and a diary of changes.
		'redirection'  => array( 'updraftplus', 'seo-by-rank-math', '404-to-301', 'simple-history' ),
	);

	/**
	 * lane log. Folders of this list in which no PHP file may do anything, and what is in them, in words. In wp-content. Folders with files of
	 * people never come here, see VISITORS.
	 *
	 * lane rests-self: every folder of the list goes by itself now, not only these. What held the others back: wflogs and uploads/sucuri can be
	 * a proof, and they stay while there is an open sign of a break-in, see GuardNgin_Clean_Proof::alarm(). Settings of a person, as in
	 * w3tc-config and wphb-cache, are in the copy. Saved pages can still use the files of some, see IN_PAGES.
	 */
	const SAFE = array(
		'uploads/wpo'               => 'only logs of WP-Optimize are in it',
		'cache/wpo-cache'           => 'only saved pages are in it, and WP-Optimize made them from the pages of this website',
		'wphb-logs'                 => 'only logs of Hummingbird are in it',
		'uploads/smush'             => 'only logs of Smush are in it',
		'uploads/really-simple-ssl' => 'only a list of known security holes is in it, which the plugin had downloaded',
		// lane rests-self
		'uploads/ithemes-security'        => 'only logs and old backups of the database are in it, which the plugin had made',
		'uploads/ithemes-security-public' => 'only small maps are in it, which the plugin had downloaded',
		'mwp-download'                    => 'only packed files for a download are in it, which ManageWP had made',
		'managewp'                        => 'only empty folders of ManageWP are in it',
	);

	/** lane rests-self. Folders with styles and scripts that a page saved by WP Rocket can still name. When one goes, the saved pages go too. */
	const IN_PAGES = array( 'cache/autoptimize', 'uploads/ao_ccss', 'litespeed', 'uploads/siteground-optimizer-assets' );

	/**
	 * lane rests-self. Folders that only a plugin of this list fills, although their names are in VISITORS. Only these, and nothing else that is
	 * in them: a folder of a form in one of them still holds back all of it. The rule of file names decides what may be in them.
	 */
	const PLUGIN_ONLY = array( 'uploads/ithemes-security', 'uploads/ithemes-security/logs', 'uploads/ithemes-security/backups', 'managewp/backups', 'managewp/backups/mwp_db' );

	/**
	 * lane log. Folders with files or enquiries of visitors, files of members and shops, and backups. This list always wins: what is in
	 * it, what is below it and what it is in never goes, whatever a rule above says. Names below uploads or wp-content. Large and small
	 * letters do not count, and * is the rest of a name.
	 */
	const VISITORS = array(
		// Files that somebody sent with a form.
		'advanced-cf7-upload', 'cfdb7_uploads', 'wpcf7*', 'wp_dndcf7_uploads', 'contact-form-7*', 'flamingo*', 'gravity_forms*', 'wpforms*', 'elementor/forms', 'formidable*', 'ninja-forms*', 'forminator*', 'fluentform*', 'fluent-forms*', 'everest_forms*', 'happyforms*', 'ws-form*', 'kaliforms*', 'formcraft*', 'metform*', 'jet-form*', 'super-forms*', 'quform*', 'arforms*', 'bitforms*', 'bit-form*', 'weforms*', 'caldera*', 'form-maker*', 'formvault*', 'form-vault*', 'dfv*', 'divi-form*',
		// Shops, members, tickets, bookings and jobs.
		'woocommerce*', 'wc-*', 'edd', 'product_addons_uploads', 'ultimatemember*', 'profile-builder*', 'buddypress', 'avatars', 'group-avatars', 'members', 'learndash*', 'wpsc*', 'awesome-support*', 'awpcp*', 'fluent-support*', 'amelia*', 'booknetic*', 'job-manager-uploads', 'job_applications', 'job-applications',
		// Backups, and the copies of GuardNgin.
		'ai1wm-backups', 'aiowps_backups', 'updraft*', 'backup*', 'backwpup*', 'wpvivid*', 'duplicator*', 'backups-dup*', 'ithemes-security', 'guardngin',
	);

	/** Do tables and folders of this list have a point of their own? The tests of the older points switch it off. @var bool */
	public static $points = true;

	/**
	 * The plugins.
	 *
	 * - name    = for people.
	 * - by      = parts of the names of the folders of the plugin and its family. While one of them is installed, also when it is
	 *             switched off, nothing is touched.
	 * - signs   = every name of this plugin in code has one of these in it.
	 * - tables  = after the prefix of this website.
	 * - options, jobs = settings and timed jobs.
	 * - shows   = short codes and blocks in a page or widget that this plugin fills with life. Only their beginning.
	 * - folders = in wp-content => files that this plugin writes there. With another file in it the folder is only shown.
	 *             lane cache-only: it can be one file. Its rule is then (?!), which no file in a folder of that name fits.
	 * - dirs    = lane 156: folders of the plugin itself, free and paid. With these the plugin goes too while it is installed, see
	 *             GuardNgin_Goes.
	 * - bare    = lane 156: tables with visits of people. Only how they are made is in the copy, so Undo brings them back empty.
	 * - private = lane 156: folders in wp-content with files of people. Never touched, only named.
	 * - outside = lane 156: the same beside the folder of WordPress.
	 *
	 * @return array
	 */
	public static function all() {
		$logs = '(?:.*/)?(?:index\.(?:php|html)|\.htaccess|[\w.-]+\.(?:log|txt))';
		return array(
			self::WORKER    => array(
				'name'    => 'ManageWP',
				'by'      => array( 'worker', 'managewp' ),
				'signs'   => array( 'mwp_', 'mmb_', 'worker_', 'user_hit_count' ),
				'options' => '(?:mwp_|mmb_|_worker_)\w+|worker_migration_(?:version|lock)|user_hit_count',
				'jobs'    => '(?:mwp_|mmb_)\w+',
				// lane rests-self: read in ManageWP Worker 3.9.30 and the one of today. A backup in managewp/backups stays. While the plugin is
				// here they wait, see GuardNgin_Clean_Proof::found().
				'folders' => array(
					'mwp-download' => 'index\.php|[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\.zip',
					'managewp'     => '(?:backups/(?:mwp_db/)?)?(?:index\.(?:php|html)|\.htaccess)',
				),
			),
			'exactmetrics'  => array(
				'name'    => 'ExactMetrics',
				'by'      => array( 'google-analytics-dashboard-for-wp', 'exactmetrics' ),
				'signs'   => array( 'exactmetrics' ),
				'tables'  => 'exactmetrics_cache',
				'options' => '(?:widget_)?exactmetrics[_-].+',
				'jobs'    => 'exactmetrics_.+',
				'shows'   => array( '[exactmetrics', '[gadwp_useroptout', 'wp:exactmetrics/' ),
			),
			'monsterinsights' => array(
				'name'    => 'MonsterInsights',
				'by'      => array( 'google-analytics-for-wordpress', 'google-analytics-premium', 'monsterinsights' ),
				'signs'   => array( 'monsterinsights' ),
				'tables'  => 'monsterinsights_cache',
				'options' => '(?:widget_)?monsterinsights[_-].+',
				'jobs'    => 'monsterinsights_.+',
				'shows'   => array( '[monsterinsights', '[gadwp_useroptout', 'wp:monsterinsights/' ),
			),
			'simple-history' => array(
				'name'    => 'Simple History',
				'by'      => array( 'simple-history' ),
				'signs'   => array( 'simple_history' ),
				'tables'  => 'simple_history(?:_contexts)?',
				'options' => 'simple_history_.+',
				'jobs'    => 'simple_history/.+',
			),
			'wordfence'     => array(
				'name'    => 'Wordfence',
				'by'      => array( 'wordfence' ),
				'dirs'    => array( 'wordfence' ), // lane security-switch: see GuardNgin_Security_Swap.
				'bare'    => 'wf(?:hits|livetraffichuman|logins|crawlers|reversecache|net404s|leechers|throttlelog|trafficrates|status|locs|blockediplog|blockedcommentlog|securityevents|auditevents|lockedout|scanners|badleechers|hoover|knownfilelist|filemods|filechanges|snipcache)',
				'signs'   => array( 'wordfence', 'Wordfence', 'wfls_', 'wflogs', 'wf_plugin', 'wfHits', 'wfConfig', 'wfconfig', 'wfhits', 'wfAudit', 'wfaudit', 'wfBad', 'wfbad', 'wfBlock', 'wfblock', 'wfCraw', 'wfcraw', 'wfFile', 'wffile', 'wfHoov', 'wfhoov', 'wfIssu', 'wfissu', 'wfKnow', 'wfknow', 'wfLeech', 'wfleech', 'wfLive', 'wflive', 'wfLock', 'wflock', 'wfLocs', 'wflocs', 'wfLogin', 'wflogin', 'wfNet', 'wfnet', 'wfNoti', 'wfnoti', 'wfPend', 'wfpend', 'wfRever', 'wfrever', 'wfScann', 'wfscann', 'wfSecu', 'wfsecu', 'wfSNIP', 'wfsnip', 'wfStatus', 'wfstatus', 'wfThrot', 'wfthrot', 'wfTraf', 'wftraf', 'wfVuln', 'wfvuln', 'wfWaf', 'wfwaf' ),
				'tables'  => 'wf(?:auditevents|badleechers|blockedcommentlog|blockediplog|blocks|blocks7|blocksadv|config|crawlers|filechanges|filemods|hits|hoover|issues|knownfilelist|leechers|livetraffichuman|lockedout|locs|logins|net404s|notifications|pendingissues|reversecache|scanners|securityevents|snipcache|status|throttlelog|trafficrates|vulnscanners|waffailures|ls_2fa_secrets|ls_passkeys|ls_role_counts|ls_settings)',
				'options' => 'wordfence_\w+|wordfenceActivated|wf_plugin_act_error|wfls_\w+',
				'jobs'    => 'wordfence_\w+',
				'shows'   => array( '[wordfence_' ),
				'folders' => array( 'wflogs' => '(?:attack-data|config(?:-\w+)?|ips|rules|template|index)\.php|\.htaccess|geoip\.mmdb|GeoLite2-Country\.mmdb' ),
			),
			'solid-security' => array(
				'name'    => 'Solid Security (iThemes Security)',
				'by'      => array( 'better-wp-security', 'ithemes-security', 'solid-security' ),
				'dirs'    => array( 'better-wp-security' ), // lane security-switch
				'bare'    => 'itsec_(?:logs?|lockouts|dashboard_(?:events|lockouts)|geolocation_cache|temp|distributed_storage)',
				'signs'   => array( 'itsec', 'ithemes-security/', "/ithemes-security'", '/ithemes-security"' ),
				'tables'  => 'itsec_(?:bans|dashboard_events|dashboard_lockouts|distributed_storage|fingerprints|firewall_rules|geolocation_cache|lockouts|log|logs|mutexes|opaque_tokens|temp|user_groups|vulnerabilities)',
				'options' => 'itsec[_-].+',
				'jobs'    => 'itsec_\w+',
				'shows'   => array( '[solid_security_' ),
				// lane rests-self: read in 5.3.7, 7.9.1 and 10.0.10.
				'folders' => array(
					'uploads/ithemes-security'        => '(?:(?:logs|backups)/)?(?:index\.php|\.htaccess)|itsec_away\.confg|[\w-]+\.lock|logs/event-log-[\w%-]*\.log|backups/backup-[\w%-]*-\d{8}-\d{6}-[A-Za-z0-9]{30}\.(?:sql|zip)',
					'uploads/ithemes-security-public' => '(?:static-map/)?index\.php|static-map/[0-9a-f]{32}(?:-\d+x\d+)?\.png',
				),
			),
			'litespeed'     => array(
				'name'    => 'LiteSpeed Cache',
				'by'      => array( 'litespeed' ),
				'dirs'    => array( 'litespeed-cache' ), // lane cache-only: see GuardNgin_Cache_Only.
				'signs'   => array( 'litespeed' ),
				'tables'  => 'litespeed_(?:avatar|crawler|crawler_blacklist|cssjs|img_optm|img_optming|optimizer|url|url_file)',
				'options' => 'litespeed[._-].+',
				'jobs'    => 'litespeed_\w+',
				'shows'   => array( '[esi ' ),
				'folders' => array(
					'litespeed'           => '(?:[\w-]+/)*(?:index\.(?:php|html)|\.htaccess|robots\.txt|\.\w+|[\w.-]+\.(?:log|css|js|tmp))',
					'.litespeed_conf.dat' => '(?!)',
				),
			),
			'wp-optimize'   => array(
				'name'    => 'WP-Optimize',
				'by'      => array( 'wp-optimize' ),
				'signs'   => array( 'wpo_', 'wp-optimize' ),
				'tables'  => 'wpo_404_detector',
				'options' => 'wp-optimize-.+|wpo_(?:cache_config|minify_config|update_version|version)',
				'jobs'    => 'wpo_\w+',
				// lane log: the second one was read in the code of the plugin (WP-Optimize 4), like uploads/smush and uploads/really-simple-ssl.
				'folders' => array( 'uploads/wpo' => $logs, 'cache/wpo-cache' => '(?:.*/)?index\.php|\.htaccess|(?:.*/)?[^/]+\.(?:html|rss-xml)(?:\.gz)?' ),
			),
			'aios'          => array(
				'name'    => 'All-In-One Security',
				'by'      => array( 'all-in-one-wp-security' ),
				'signs'   => array( 'aiowps', 'aio_wp_security', 'aios_' ),
				'tables'  => 'aiowps_(?:audit_log|debug_log|events|failed_logins|global_meta|logged_in_users|login_activity|login_lockdown|message_store|permanent_block)',
				'options' => 'aio_wp_security_configs|aiowpsec_\w+|aios_\w+',
				'jobs'    => 'aios_\w+|aiowps_\w+',
				'shows'   => array( '[twofactor_user_settings', 'wp:twofactor/' ),
			),
			'w3tc'          => array(
				'name'    => 'W3 Total Cache',
				'by'      => array( 'w3-total-cache' ),
				'dirs'    => array( 'w3-total-cache' ), // lane cache-only
				'signs'   => array( 'w3tc', 'w3_' ),
				'options' => 'w3tc_\w+',
				'jobs'    => 'w3tc_\w+|w3_(?:cdn|dbcache|minify|objectcache|pgcache)_\w+',
				'folders' => array( 'w3tc-config' => '(?:index\.html|master(?:-admin|-preview)?\.(?:php|json))' ),
			),
			'autoptimize'   => array(
				'name'    => 'Autoptimize',
				'by'      => array( 'autoptimize' ),
				'dirs'    => array( 'autoptimize' ), // lane cache-only
				'signs'   => array( 'autoptimize', 'ao_c' ),
				'options' => 'autoptimize_\w+',
				'jobs'    => 'ao_(?:cachechecker|ccss_\w+)',
				'folders' => array(
					'cache/autoptimize'           => '(?:(?:js|css)/)?(?:index\.html|\.htaccess|autoptimize_(?:single_|snippet_)?[0-9a-f]{32}\.php|[\w.-]+\.(?:js|css|js\.gz|css\.gz|js\.br|css\.br|none))',
					'autoptimize_404_handler.php' => '(?!)', // lane cache-only
					'uploads/ao_ccss'             => '(?:index\.html|\.htaccess|[\w.-]+\.css|queue\.lock|queuelog\.html)', // lane cache-only
				),
			),
			'hummingbird'   => array(
				'name'    => 'Hummingbird',
				'by'      => array( 'hummingbird' ),
				'dirs'    => array( 'hummingbird-performance' ), // lane cache-only
				'signs'   => array( 'wphb' ),
				'options' => 'wphb[_-].+',
				'jobs'    => 'wphb_\w+',
				'folders' => array(
					'wphb-logs'  => $logs,
					'wphb-cache' => '(?:[\w.:-]+/)*(?:index\.html|[\w.-]+\.(?:html|css|js))(?:\.gz)?|wphb-cache\.php', // lane cache-only
				),
			),
			'smush'         => array(
				'name'    => 'Smush',
				'by'      => array( 'smush' ),
				'signs'   => array( 'smush' ),
				'tables'  => 'smush_dir_images',
				'options' => 'wp[_-]smush[_-].+',
				'jobs'    => 'wp_smush_\w+',
				'folders' => array( 'uploads/smush' => '(?:[\w-]+/)?(?:index\.php|[\w.-]+\.log)' ), // lane log
			),
			// lane resmush: see GuardNgin_Goes_Own. Its copies of old originals with "-unsmushed" in the name are in no list: nobody has decided
			// about them, and images are never touched.
			'resmushit'     => array(
				'name'    => 'reSmush.it',
				'by'      => array( 'resmushit' ),
				'dirs'    => array( 'resmushit-image-optimizer' ),
				'signs'   => array( 'resmushit', 'resmushed_', 'Resmush-notices' ),
				'options' => 'resmushit[_-]\w+|Resmush-notices',
				'jobs'    => 'resmushit_\w+',
			),
			// lane resmush: settings that other plugins of the same maker share are not here (brainstrom_products, bsf_..., astra_notices_allowed).
			'schema-pro'    => array(
				'name'    => 'Schema Pro',
				'by'      => array( 'wp-schema-pro' ),
				'dirs'    => array( 'wp-schema-pro' ),
				'signs'   => array( 'aiosrs', 'schema_pro_', 'schema-pro', 'wpsp_start_onboarding', 'wpsp_onboarding_triggered', '__wpsp_do_redirect', 'sp_hide_label', 'wp_backward_field' ),
				'options' => 'wp-schema-pro-[\w-]+|aiosrs-pro-settings|schema_pro_\w+|wpsp_(?:start_onboarding|onboarding_triggered)|__wpsp_do_redirect|sp_hide_label|wp_backward_field\d+|nps-survey-schema-pro|wp-schema-pro-activated',
				'jobs'    => 'schema_pro_\w+',
				'shows'   => array( '[wp_schema_pro_rating_shortcode', '[aiosrs_pro_custom_field', 'wp:wpsp/' ),
			),
			// lane redirect: see ready().
			'redirection'   => array(
				'name'    => 'Redirection',
				'by'      => array( 'redirection' ),
				'signs'   => array( 'redirection_' ),
				'tables'  => 'redirection_(?:items|groups|logs|404|modules)',
				'options' => 'redirection_(?:options|post|root|index|lookup)',
				'jobs'    => 'redirection_log_delete',
				'dirs'    => array( 'redirection' ), // lane 156
				'bare'    => 'redirection_(?:logs|404)', // lane 156
			),
			// lane 156: file managers in wp-admin. Compared on 2027-01-01 with WP File Manager 8.0.7, Advanced File Manager, Bit File
			// Manager 7.0.1, Filester 2.1.5 and FileOrganizer 1.2.2. WPIDE is not here: it can run pieces of code for the website.
			'wp-file-manager' => array(
				'name'    => 'WP File Manager',
				'by'      => array( 'wp-file-manager' ),
				'dirs'    => array( 'wp-file-manager', 'wp-file-manager-pro' ),
				'signs'   => array( 'wp_file_manager', 'wp-file-manager', 'fm_key', 'mk_fm_', 'filemanager_', 'wp_fm_', 'wpfm_' ),
				'tables'  => 'wpfm_backup',
				'options' => 'wp_file_manager(?:_pro)?_settings|fm_key|mk_fm_close_fm_help_c_fm|filemanager_(?:email_verified|email_address|cancel_lk_popup)_\d+|verify_filemanager_[fl]name_\d+|wp_fm_(?:theme|lang)',
				'shows'   => array( '[wp_file_manager' ),
				'outside' => array( 'wpfm-private-backups' ),
				'folders' => array( 'uploads/wp-file-manager-pro' => '(?:fm_backup/)?(?:index\.(?:php|html)|\.htaccess|web\.config)|fm_backup/[\w-]+-(?:db\.sql\.gz|(?:plugins|themes|uploads|others)\.zip)' ),
			),
			'file-manager-advanced' => array(
				'name'    => 'Advanced File Manager',
				'by'      => array( 'file-manager-advanced', 'advanced-file-manager' ),
				'dirs'    => array( 'file-manager-advanced', 'file-manager-advanced-shortcode' ),
				'signs'   => array( 'fm_filelogs', 'fmaoptions', 'fma_', 'afmp_', 'afm_public' ),
				'tables'  => 'fm_filelogs',
				'options' => 'fmaoptions|_?fma_\w+|afmp_\w+|afm_public_files_\w+',
				'jobs'    => 'fma_\w+',
				'shows'   => array( '[file_manager_advanced', '[fma_', 'wp:fma/', 'wp:file-manager-advanced/' ),
				'private' => array( 'afm-private' ),
			),
			'bit-file-manager' => array(
				'name'    => 'Bit File Manager',
				'by'      => array( 'file-manager' ),
				'dirs'    => array( 'file-manager' ),
				'signs'   => array( 'bitapps_fm', 'bit_fm_' ),
				'tables'  => '(?:bitapps_|bit_)fm_logs?',
				'options' => 'bitapps_fm_\w+',
				'jobs'    => 'bitapps_fm_\w+',
				'shows'   => array( '[file-manager' ),
				'private' => array( 'uploads/file-manager', 'uploads/.bitapps-fm-trash' ),
			),
			'filester'      => array(
				'name'    => 'Filester',
				'by'      => array( 'filester' ),
				'dirs'    => array( 'filester' ),
				'signs'   => array( 'njt_fs', 'njt-fs', 'filester' ),
				'options' => 'njt_fs_\w+|filester\w*_license_\w+',
			),
			'fileorganizer' => array(
				'name'    => 'FileOrganizer',
				'by'      => array( 'fileorganizer' ),
				'dirs'    => array( 'fileorganizer', 'fileorganizer-pro' ),
				'signs'   => array( 'fileorganizer' ),
				'options' => 'fileorganizer_\w+',
				'private' => array( 'uploads/fileorganizer' ),
			),
			'yarpp'         => array(
				'name'    => 'YARPP',
				'by'      => array( 'yet-another-related-posts', 'yarpp' ),
				'signs'   => array( 'yarpp' ),
				'tables'  => 'yarpp_(?:related|keyword)_cache',
				'options' => 'yarpp(?:_\w+)?|widget_yarpp_widget',
				'shows'   => array( '[yarpp', 'wp:yarpp/' ),
			),
			'defender'      => array(
				'name'    => 'Defender',
				'by'      => array( 'defender' ),
				'dirs'    => array( 'defender-security' ), // lane security-switch
				'bare'    => 'defender_(?:audit_log|lockout_log|email_log)',
				'signs'   => array( 'defender_', 'wpdef_', 'wd_' ),
				'tables'  => 'defender_(?:antibot|audit_log|email_log|lockout|lockout_log|scan|scan_item|unlockout)',
				'options' => 'wp_defender_?\w*|defender_(?:free_install_date|postponed_notice_date)|wd_(?:dashboard_usage_notice_initialized|db_version|show_dashboard_usage_notice|show_feature_ai_abilities|show_usage_data)',
				'jobs'    => 'wpdef_\w+|wp_defender_\w+',
				'shows'   => array( '[wp_defender_' ),
			),
			'sucuri'        => array(
				'name'    => 'Sucuri Security',
				'by'      => array( 'sucuri' ),
				'dirs'    => array( 'sucuri-scanner' ), // lane security-switch
				'signs'   => array( 'sucuri' ),
				'options' => 'sucuriscan_\w+',
				'jobs'    => 'sucuriscan_\w+',
				'folders' => array( 'uploads/sucuri' => 'sucuri-\w+\.php|index\.html|\.htaccess' ),
			),
			'really-simple' => array(
				'name'    => 'Really Simple Security',
				'by'      => array( 'really-simple' ),
				'signs'   => array( 'rsssl' ),
				'options' => 'rsssl_\w+|rlrsssl_options',
				'jobs'    => 'rsssl_\w+',
				'folders' => array( 'uploads/really-simple-ssl' => '[0-9a-f]{32}/(?:manifest|components|core)\.json|(?:[0-9a-f]{32}/)?index\.(?:php|html)' ), // lane log
			),
			'easy-updates'  => array(
				'name'    => 'Easy Updates Manager',
				'by'      => array( 'stops-core-theme-and-plugin-updates', 'easy-updates-manager' ),
				'signs'   => array( 'eum_logs', 'mpsum', 'MPSUM' ),
				'tables'  => 'eum_logs',
				'options' => 'MPSUM|mpsum_\w+',
			),
			'super-cache'   => array(
				'name'    => 'WP Super Cache',
				'by'      => array( 'wp-super-cache' ),
				'dirs'    => array( 'wp-super-cache' ), // lane cache-only
				'folders' => array( 'wp-cache-config.php' => '(?!)' ), // lane cache-only
				'signs'   => array( 'wp_cache_', 'supercache', 'super_cache', 'ossdl_' ),
				'options' => 'wpsupercache_\w+|supercache_\w+|super_cache_meta|ossdl_\w+',
				'jobs'    => 'wp_cache_(?:add_site_cache_index|check_site_hook|full_preload_hook|gc|gc_watcher|preload_hook)',
			),
			'fastest-cache' => array(
				'name'    => 'WP Fastest Cache',
				'by'      => array( 'wp-fastest-cache' ),
				'dirs'    => array( 'wp-fastest-cache' ), // lane cache-only
				'folders' => array( 'cache/tmpWpfc' => '(?:[\w.-]+/)*[\w.-]+\.(?:html|xml|json|css|js)' ), // lane cache-only
				'signs'   => array( 'FastestCache', 'WpFc', 'wpfc', 'wp_fastest_cache' ),
				'options' => 'WpFastestCache\w*|WpFc\w+|wpfc[_-][\w-]+',
				'jobs'    => 'wp_fastest_cache\w*',
			),
			'link-checker'  => array(
				'name'    => 'Broken Link Checker',
				'by'      => array( 'broken-link-checker' ),
				'signs'   => array( 'blc_' ),
				'tables'  => 'blc_(?:filters|instances|linkdata|links|postdata|synch)',
				'options' => 'wsblc_\w+|(?:wpmudev_)?blc_\w+',
				'jobs'    => 'blc_\w+',
			),
			'loginizer'     => array(
				'name'    => 'Loginizer',
				'by'      => array( 'loginizer' ),
				'dirs'    => array( 'loginizer' ), // lane security-switch
				'signs'   => array( 'loginizer' ),
				'tables'  => 'loginizer_logs',
				'options' => 'loginizer_\w+',
				'jobs'    => 'loginizer_\w+',
			),
			// lane security-switch: read and tried on 2027-01-01, Limit Login Attempts Reloaded 3.4.14 and Imunify Security 4.1.4.
			'login-limits'  => array(
				'name'    => 'Limit Login Attempts Reloaded',
				'by'      => array( 'limit-login-attempts' ),
				'dirs'    => array( 'limit-login-attempts-reloaded' ),
				'signs'   => array( 'limit_login_', 'llar_' ),
				'options' => 'limit_login_\w+|llar_\w+',
				'jobs'    => 'llar_\w+|limit_login_\w+',
			),
			// The program of the hosting company on the server keeps its files in wp-content/imunify-security. Only the plugin goes.
			'imunify'       => array(
				'name'    => 'Imunify Security',
				'by'      => array( 'imunify-security' ),
				'dirs'    => array( 'imunify-security' ),
				'signs'   => array( 'imunify' ),
				'tables'  => 'imunify_bot_(?:rl|blocks|blocks_active|violations|hourly|hourly_ip)',
				'options' => 'imunify_\w+',
				'jobs'    => 'imunify_\w+',
				'bare'    => 'imunify_bot_\w+',
				'private' => array( 'imunify-security' ),
			),
			// lane cache-only: read and tried on 2027-01-02. Breeze also brings tables with "actionscheduler" in their name. Other plugins use the same ones, so they stay.
			'breeze'          => array(
				'name'    => 'Breeze',
				'by'      => array( 'breeze' ),
				'dirs'    => array( 'breeze' ),
				'signs'   => array( 'breeze_', 'breeze-' ),
				'options' => 'breeze_\w+',
				'jobs'    => 'breeze_\w+',
				'folders' => array( 'breeze-config' => '(?:index\.html|\.htaccess|breeze-(?:config|protected-urls)(?:-\d+)?\.php)' ),
			),
			'speed-optimizer' => array(
				'name'    => 'Speed Optimizer',
				'by'      => array( 'sg-cachepress' ),
				'dirs'    => array( 'sg-cachepress' ),
				'signs'   => array( 'siteground_optimizer', 'siteground_settings_optimizer', 'sg_cachepress', 'sg_file_cache', 'sgo_' ),
				'options' => 'siteground_optimizer_\w+|siteground_settings_optimizer\w*|sg_cachepress\w*|sg_file_cache_\w+|sgo_\w+',
				'jobs'    => 'siteground_optimizer_\w+',
				'folders' => array( 'uploads/siteground-optimizer-assets' => '[\w.-]+\.(?:css|js|woff2?|ttf|html)(?:\.gz)?', 'sgo-config.php' => '(?!)' ), // lane cache-only
			),
			'cache-enabler'   => array(
				'name'    => 'Cache Enabler',
				'by'      => array( 'cache-enabler' ),
				'dirs'    => array( 'cache-enabler' ),
				'signs'   => array( 'cache_enabler', 'cache-enabler' ),
				'options' => 'cache_enabler(?:_\w+)?|cache-enabler',
				'jobs'    => 'cache_enabler_\w+',
				'folders' => array( 'settings/cache-enabler' => '(?:[\w-]+\.)+[\w-]+\.php' ),
			),
			'comet-cache'     => array(
				'name'    => 'Comet Cache',
				'by'      => array( 'comet-cache' ),
				'dirs'    => array( 'comet-cache' ),
				'signs'   => array( 'comet_cache' ),
				'options' => 'comet_cache_\w+',
				'jobs'    => '_cron_comet_cache_\w+',
			),
			'yoast'         => array(
				'name'    => 'Yoast SEO',
				'by'      => array( 'wordpress-seo', 'yoast', 'wpseo' ),
				'signs'   => array( 'yoast_', 'wpseo' ),
				'tables'  => 'yoast_(?:expiring_store|indexable|indexable_hierarchy|migrations|primary_term|seo_links|seo_meta)',
				'options' => 'yoast_migrations_\w+|wpseo_tracking_only',
				'jobs'    => 'wpseo[_-].+',
				'shows'   => array( '[wpseo_', 'wp:yoast-seo/' ),
			),
			'rank-math'     => array(
				'name'    => 'Rank Math',
				'by'      => array( 'rank-math' ),
				'signs'   => array( 'rank_math' ),
				'tables'  => 'rank_math_(?:404_logs|internal_links|internal_meta)',
				'options' => 'rank_math_(?:db_version|flush_rewrite|install_date|known_post_types|notifications|version)',
				'jobs'    => 'rank_math/.+',
				'shows'   => array( '[rank_math_', 'wp:rank-math/rich-snippet' ),
			),
			// One library in three plugins. As long as one of them is there, it stays.
			'task-manager'  => array(
				'name'    => 'WP-Optimize, All-In-One Security or Easy Updates Manager',
				'by'      => array( 'wp-optimize', 'all-in-one-wp-security', 'stops-core-theme-and-plugin-updates', 'easy-updates-manager', 'updraft' ),
				'signs'   => array( 'tm_task', 'updraft_task_manager', 'updraft_lock' ),
				'tables'  => 'tm_(?:tasks|taskmeta)',
				'options' => 'updraft_task_manager_(?:dbversion|plugins)|updraft_lock_(?:wpo|aios|load-url)[\w-]+',
			),
		);
	}

	/**
	 * One plugin, with every part there.
	 *
	 * @param string $slug Its name in the list.
	 * @return array|null
	 */
	public static function one( $slug ) {
		if ( GuardNgin_Goes::is( $slug ) ) {
			// lane 156: a plugin or theme that is not in this list, and nothing but its folder goes.
			return GuardNgin_Goes::one( $slug ) + array( 'tables' => '', 'options' => '', 'jobs' => '', 'folders' => array(), 'shows' => array() );
		}
		// Old enquiries that are in Form Vault too: only for their own button, never in the list of what may go.
		$all = self::all() + GuardNgin_Clean_Moved::all();
		return isset( $all[ $slug ] ) ? $all[ $slug ] + array( 'tables' => '', 'options' => '', 'jobs' => '', 'folders' => array(), 'shows' => array() ) : null;
	}

	/**
	 * Does a name belong to this part? The whole name, large and small letters count except for tables: some servers change them.
	 *
	 * @param string $rule Rule of the list, empty = nothing belongs to it.
	 * @param string $name Name.
	 * @param bool   $any  Letters do not count.
	 * @return bool
	 */
	public static function fits( $rule, $name, $any = false ) {
		return '' !== $rule && 1 === preg_match( '~^(?:' . $rule . ')$~D' . ( $any ? 'i' : '' ), $name );
	}

	/**
	 * The fixes for GuardNgin_Fixes: one for each plugin.
	 *
	 * @return array Fix => title, auto, undo.
	 */
	public static function fixes() {
		$out = array();
		foreach ( self::all() as $slug => $p ) {
			$out[ self::FIX . $slug ] = array( 'title' => self::WORKER === $slug ? 'Remove ManageWP' : 'Clean up after ' . $p['name'], 'auto' => true, 'undo' => true );
			// lane 156: these can take the plugin itself away. When the website gives no clear answer, the next night tries it again.
			if ( self::WORKER === $slug || ! empty( $p['dirs'] ) ) {
				$out[ self::FIX . $slug ]['night'] = true;
			}
			if ( ! empty( $p['dirs'] ) && GuardNgin_Goes::whole( $slug ) ) {
				$out[ self::FIX . $slug ]['title'] = GuardNgin_Goes::title( $slug );
			}
		}
		$out += GuardNgin_Goes::fixes(); // lane 156
		return $out + GuardNgin_Clean_Moved::fixes() + array( 'managewp-keep' => array( 'title' => 'Keep ManageWP', 'auto' => false, 'undo' => true ) );
	}

	/**
	 * The plugin that a fix is about.
	 *
	 * @param string $fix Fix.
	 * @return string Empty = it is another fix.
	 */
	public static function slug( $fix ) {
		$slug = 0 === strpos( $fix, self::FIX ) ? substr( $fix, strlen( self::FIX ) ) : '';
		return self::one( $slug ) ? $slug : '';
	}

	/**
	 * Has nobody any need for what this plugin left? With Redirection that is so when GuardNgin has its redirects for some time, and with
	 * Schema Pro when an SEO plugin is there: without one somebody may bring it back.
	 *
	 * @param string $slug Name in the list.
	 * @return bool
	 */
	public static function ready( $slug ) {
		if ( GuardNgin_Goes_Own::SCHEMA === $slug ) {
			return null !== GuardNgin_Goes_Own::seo(); // lane resmush
		}
		return 'redirection' !== $slug || ( GuardNgin_Redirect_Move::over() && ! GuardNgin_Redirect_Move::waits() ); // lane redirect, lane missing
	}

	/**
	 * lane log. Can files of visitors or a backup be in this folder, below it or around it? See VISITORS.
	 *
	 * @param string $path In wp-content.
	 * @return bool
	 */
	public static function is_visitors( $path ) {
		$path = strtolower( trim( str_replace( '\\', '/', $path ), '/' ) );
		if ( in_array( $path, array( '', '.', 'uploads' ), true ) || preg_match( '~(?:^|/)\.\.?(?:/|$)~', $path ) ) {
			return true;
		}
		if ( in_array( $path, self::PLUGIN_ONLY, true ) ) {
			return false; // lane rests-self
		}
		foreach ( self::VISITORS as $name ) {
			$rule = str_replace( '\*', '[^/]*', preg_quote( $name, '~' ) );
			$in   = preg_replace( '~^uploads/~', '', $path );
			if ( preg_match( '~(?:^|/)' . $rule . '(?:/|$)~', $path ) || 0 === strpos( $name, $in . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * lane rests-self. Is one of these a folder with files that a saved page can name? See IN_PAGES.
	 *
	 * @param array $things Things of a job of GuardNgin_Clean.
	 * @return bool
	 */
	public static function in_pages( $things ) {
		foreach ( $things as $t ) {
			if ( 'folder' === $t['kind'] && in_array( substr( $t['name'], strlen( WP_CONTENT_DIR . '/' ) ), self::IN_PAGES, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Does this list have a point of its own for a table? Then the point for tables of removed plugins does not repeat it.
	 *
	 * @param string $table  Full name.
	 * @param string $prefix Prefix of this website.
	 * @return bool
	 */
	public static function has_table( $table, $prefix ) {
		foreach ( self::$points && 0 === strpos( $table, $prefix ) ? self::all() : array() as $slug => $p ) {
			if ( isset( $p['tables'] ) && self::fits( $p['tables'], substr( $table, strlen( $prefix ) ), true ) ) {
				return self::ready( $slug );
			}
		}
		return false;
	}
	/**
	 * The same for a folder. All websites of a network share them, and only the first one has the point.
	 *
	 * @param string $path In wp-content.
	 * @return bool
	 */
	public static function has_folder( $path ) {
		foreach ( self::$points && is_main_site() ? self::all() : array() as $p ) {
			if ( isset( $p['folders'][ $path ] ) ) {
				return true;
			}
		}
		return false;
	}
}
