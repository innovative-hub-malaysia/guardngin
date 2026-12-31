<?php
/**
 * Module: leftover files and the database
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Housekeeping
 */
class GuardNgin_Check_Housekeeping {

	const SIZE = 'guardngin_db_size';

	/**
	 * Folders and files that belong to a plugin: path in wp-content => plugin folder.
	 *
	 * @return array
	 */
	public static function leftovers() {
		return array(
			'litespeed'                => 'litespeed-cache',
			'uploads/litespeed'        => 'litespeed-cache',
			'wflogs'                   => 'wordfence',
			'uploads/ithemes-security' => 'better-wp-security',
			'uploads/wp-file-manager-pro' => 'wp-file-manager',
			'uploads/wp-file-manager'  => 'wp-file-manager',
			'uploads/sucuri'           => 'sucuri-scanner',
			'uploads/wp-optimize'      => 'wp-optimize',
			'cache/autoptimize'        => 'autoptimize',
			'cache/wpo-cache'          => 'wp-optimize',
			'w3tc-config'              => 'w3-total-cache',
			'wphb-cache'               => 'hummingbird-performance',
			'uploads/smush'            => 'wp-smushit',
			'uploads/really-simple-ssl' => 'really-simple-ssl',
			'ai1wm-backups'            => 'all-in-one-wp-migration',
			'mwp-download'             => 'worker',
			'managewp'                 => 'worker',
		);
	}

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'leftovers_left', 'old_copies', 'visitor_files', 'temp_files', 'home', 'database', 'gone_tables' );
	}

	/**
	 * Known leftovers.
	 *
	 * @return array
	 */
	public static function leftovers_left() {
		$t    = 'GuardNgin_Tools';
		$left = array();
		foreach ( self::leftovers() as $path => $plugin ) {
			if ( file_exists( WP_CONTENT_DIR . '/' . $path ) && ( ! $plugin || ! is_dir( WP_PLUGIN_DIR . '/' . $plugin ) ) ) {
				$left[] = $path;
			}
		}
		foreach ( array( '.litespeed_flag', 'lscmData', '.htaccess.bk' ) as $name ) {
			if ( file_exists( ABSPATH . $name ) ) {
				$left[] = $name;
			}
			if ( file_exists( WP_CONTENT_DIR . '/' . $name ) ) {
				$left[] = 'wp-content/' . $name;
			}
		}
		foreach ( array_merge( (array) glob( WP_CONTENT_DIR . '/*-old', GLOB_ONLYDIR ), (array) glob( WP_CONTENT_DIR . '/*-old-*', GLOB_ONLYDIR ) ) as $dir ) {
			$left[] = basename( $dir );
		}
		return array( $t::item( 'house-leftovers', $left ? 'ask' : 'ok', $left ? 'Left behind by old plugins or the hosting: ' . count( $left ) : 'No known leftovers in the website', $left ? $t::join( $left, 12 ) . '. Ask the hosting company for a copy and look inside. Only then let them delete it.' : '' ) );
	}

	/**
	 * Count files and their size below a folder. Goes on in the next request.
	 *
	 * @param GuardNgin_Job $job  Place.
	 * @param string        $dir  Folder.
	 * @param callable      $want Gets SplFileInfo, true = count it.
	 * @return array|null n, size.
	 */
	private static function count_files( $job, $dir, $want ) {
		$job->data += array( 'at' => '', 'n' => 0, 'size' => 0 );
		$all        = GuardNgin_Tools::walk(
			$dir,
			static function ( $f ) use ( $job, $want ) {
				if ( $f->isFile() && $want( $f ) ) {
					++$job->data['n'];
					$job->data['size'] += $f->getSize();
				}
			},
			$job->data['at']
		);
		if ( ! $all ) {
			return null;
		}
		$r         = array( 'n' => $job->data['n'], 'size' => $job->data['size'] );
		$job->data = array_merge( $job->data, array( 'at' => '', 'n' => 0, 'size' => 0 ) );
		return $r;
	}

	/**
	 * Copies of pictures, left by LiteSpeed Cache.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function old_copies( $job ) {
		if ( is_dir( WP_PLUGIN_DIR . '/litespeed-cache' ) ) {
			return array();
		}
		$t = 'GuardNgin_Tools';
		$r = self::count_files(
			$job,
			wp_get_upload_dir()['basedir'],
			static function ( $f ) {
				return 1 === preg_match( '~\.bk\.(jpe?g|png|gif)$~i', $f->getFilename() );
			}
		);
		if ( ! $r ) {
			return null;
		}
		return $r['n'] ? array( $t::item( 'house-bk-pictures', 'ask', 'Old picture copies of LiteSpeed Cache: ' . $r['n'], $t::mb( $r['size'] ) . '. The plugin is gone. Ask the hosting company for a copy and check that copy. Only then let them delete the files.' ) ) : array();
	}

	/**
	 * Several folders, one after the other.
	 *
	 * @param GuardNgin_Job $job  Place.
	 * @param array         $dirs Name => folder.
	 * @param callable      $want Gets SplFileInfo.
	 * @return array|null Name => n, size. Only folders with files.
	 */
	private static function count_folders( $job, $dirs, $want ) {
		$job->data += array( 'found' => array(), 'done' => 0 );
		foreach ( array_slice( $dirs, $job->data['done'], null, true ) as $name => $dir ) {
			$r = self::count_files( $job, $dir, $want );
			if ( ! $r ) {
				return null;
			}
			++$job->data['done'];
			if ( $r['n'] ) {
				$job->data['found'][ $name ] = $r;
			}
		}
		return $job->data['found'];
	}

	/**
	 * Files that visitors sent through a form.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function visitor_files( $job ) {
		$dirs = array();
		foreach ( array( 'advanced-cf7-upload', 'cfdb7_uploads', 'wpcf7-submissions', 'gravity_forms', 'wpforms', 'elementor/forms' ) as $name ) {
			$dirs[ 'uploads/' . $name ] = WP_CONTENT_DIR . '/uploads/' . $name;
		}
		$found = self::count_folders(
			$job,
			$dirs,
			static function ( $f ) {
				return ! in_array( $f->getFilename(), array( 'index.php', 'index.html', '.htaccess' ), true );
			}
		);
		if ( null === $found ) {
			return null;
		}
		$list = array();
		foreach ( $found as $name => $r ) {
			$list[] = $name . ' (' . $r['n'] . ')';
		}
		return $list ? array( GuardNgin_Tools::item( 'house-visitor-files', 'ask', 'Files sent by visitors: ' . array_sum( wp_list_pluck( $found, 'n' ) ), implode( ', ', $list ) . '. Personal data. Never delete it without the word of the owner. Ask the hosting company to make sure that nobody can open these folders from outside.' ) ) : array();
	}

	/**
	 * Temporary files.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function temp_files( $job ) {
		$t = 'GuardNgin_Tools';
		$r = self::count_files(
			$job,
			WP_CONTENT_DIR . '/upgrade-temp-backup',
			static function ( $f ) {
				return $f->getCTime() < time() - 7 * DAY_IN_SECONDS;
			}
		);
		if ( ! $r ) {
			return null;
		}
		$out = $r['n'] ? array( $t::item( 'house-temp-backup', 'ask', 'Old files in upgrade-temp-backup: ' . $r['n'], 'WordPress cleans this folder every week by itself. It did not. Ask the hosting company whether wp-cron.php of this website runs, and whether WordPress may delete files in this folder.' ) ) : array();
		$tmp = array_filter(
			$t::empty_leftovers(),
			static function ( $f ) {
				return 0 === strpos( basename( $f ), 'temp-write-test-' );
			}
		);
		if ( $tmp ) {
			$out[] = $t::item( 'house-empty-files', 'fix', 'Empty files of a write test: ' . count( $tmp ), $t::join( array_map( 'basename', $tmp ), 3 ), 'empty-temp-files' );
		}
		return $out;
	}

	/**
	 * The home folder of the account, next to the public folder. Often not readable, then nothing is reported.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function home( $job ) {
		$t    = 'GuardNgin_Tools';
		$home = '';
		foreach ( array( (string) getenv( 'HOME' ), dirname( untrailingslashit( ABSPATH ) ), dirname( ABSPATH, 2 ) ) as $dir ) {
			if ( $dir && '/' !== $dir && 0 === strpos( wp_normalize_path( ABSPATH ), trailingslashit( wp_normalize_path( $dir ) ) ) && @is_readable( $dir . '/public_html' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				$home = $dir;
				break;
			}
		}
		if ( ! $home ) {
			return array();
		}
		$dirs = array( '.trash' => $home . '/.trash', '.wp-cli/cache' => $home . '/.wp-cli/cache', 'lscmData' => $home . '/lscmData' );
		foreach ( array_merge( (array) glob( $home . '/*backup*', GLOB_ONLYDIR ), (array) glob( $home . '/*-old', GLOB_ONLYDIR ) ) as $dir ) {
			$dirs[ basename( $dir ) ] = $dir;
		}
		$found = self::count_folders(
			$job,
			$dirs,
			static function ( $f ) {
				return '.trash_restore' !== $f->getFilename();
			}
		);
		if ( null === $found ) {
			return null;
		}
		$list = array();
		foreach ( $found as $name => $r ) {
			$list[] = $name . ' (' . $r['n'] . ' files, ' . $t::mb( $r['size'] ) . ')';
		}
		return array( $t::item( 'house-home', $list ? 'ask' : 'ok', $list ? 'In the home folder of the account: ' . count( $list ) : 'The home folder of the account is clean', $list ? implode( ', ', $list ) . '. Old copies and downloads take space. Ask the hosting company for a copy of what is needed, and then to delete it.' : '' ) );
	}

	/**
	 * Database.
	 *
	 * @return array
	 */
	public static function database() {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$size = 0;
		$free = 0;
		$isam = array();
		$top  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ) ) as $r ) {
			$s                 = (int) $r->Data_length + (int) $r->Index_length;
			$size             += $s;
			$free             += 'InnoDB' === $r->Engine && $r->Data_free < 8 * MB_IN_BYTES ? 0 : (int) $r->Data_free;
			$top[ $r->Name ]   = $s;
			if ( 'MyISAM' === $r->Engine ) {
				$isam[] = $r->Name;
			}
		}
		if ( ! $size ) {
			return array( $t::item( 'house-db-size', 'info', 'The size of the database could not be read' ) );
		}
		arsort( $top );
		$big = array();
		foreach ( array_slice( $top, 0, 3, true ) as $name => $s ) {
			$big[] = $name . ' ' . $t::mb( $s );
		}
		$before = get_option( self::SIZE );
		$jump   = is_array( $before ) && $before['size'] > 5 * MB_IN_BYTES && $size > 1.5 * $before['size'];
		$out[]  = $t::item( 'house-db-size', $jump ? 'ask' : 'ok', 'Database: ' . $t::mb( $size ), ( $jump ? 'It was ' . $t::mb( $before['size'] ) . ' on ' . wp_date( 'Y-m-d', $before['time'] ) . '. Find out what grows. ' : '' ) . 'Biggest: ' . implode( ', ', $big ) . '. Free space inside: ' . $t::mb( $free ) . '.' );
		if ( ! GuardNgin_Runner::readonly() && ( ! is_array( $before ) || $before['time'] < time() - 20 * DAY_IN_SECONDS ) ) {
			update_option( self::SIZE, array( 'time' => time(), 'size' => $size ), false );
		}
		if ( $isam ) {
			$out[] = $t::item( 'house-myisam', 'info', 'Tables of the old type MyISAM: ' . count( $isam ), $t::join( $isam, 6 ) . '. InnoDB is safer after a crash. Make a backup, ask the hosting company to change these tables to InnoDB, and test the website.' );
		}

		$expired = $t::expired_transients();
		$out[]   = $t::item( 'house-transients', $expired > 20 ? 'fix' : 'ok', 'Expired temporary data: ' . $expired, $expired > 20 ? 'WordPress makes it again when it is needed.' : '', $expired > 20 ? 'expired-transients' : '' );

		$lost  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->postmeta m LEFT JOIN $wpdb->posts p ON p.ID = m.post_id WHERE p.ID IS NULL" );
		$rev   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'revision'" );
		$trash = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_status = 'trash'" );
		$out[] = $t::item( 'house-rows', $lost > 100 ? 'ask' : ( $rev > 500 ? 'info' : 'ok' ), 'Old versions: ' . $rev . ', trash: ' . $trash . ', data of deleted posts: ' . $lost, $lost > 100 ? 'Data of deleted posts is not cleaned by WP Rocket. Make a backup, then clean it with the plugin WP-Optimize (Clean post metadata), and delete that plugin again.' : '' );
		return $out;
	}

	/**
	 * Tables of plugins that are gone. The list below is only the first look: several plugins can use one table, and a
	 * plugin can have another folder name. So the names are searched in all PHP files that are installed. Found = in
	 * use. Not everything read = not known.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function gone_tables( $job ) {
		global $wpdb;
		if ( ! isset( $job->data['left'] ) ) {
			$left = array();
			$has  = array_map( 'basename', (array) glob( WP_PLUGIN_DIR . '/*', GLOB_ONLYDIR ) );
			foreach ( self::old_tables( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ) ), $wpdb->base_prefix, $has ) as $kind => $tables ) {
				$left += array_fill_keys( $tables, $kind );
			}
			$job->data = array( 'left' => $left, 'unread' => ! is_dir( WP_PLUGIN_DIR ), 'root' => 0, 'at' => '' );
			foreach ( $left ? (array) glob( WP_CONTENT_DIR . '/*.php' ) : array() as $file ) {
				self::search( $job, new SplFileInfo( $file ) );
			}
		}
		$themes = isset( $GLOBALS['wp_theme_directories'] ) ? (array) $GLOBALS['wp_theme_directories'] : array();
		$roots  = array_values( array_unique( array_merge( array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, WP_CONTENT_DIR . '/themes' ), $themes ) ) );
		while ( isset( $roots[ $job->data['root'] ] ) && $job->data['left'] && ! $job->data['unread'] ) {
			$dir = $roots[ $job->data['root'] ];
			$all = GuardNgin_Tools::walk(
				$dir,
				static function ( $f ) use ( $job ) {
					self::search( $job, $f );
				},
				$job->data['at']
			);
			if ( ! $all ) {
				return null;
			}
			$job->data['unread'] = $job->data['unread'] || ( is_dir( $dir ) && ! is_readable( $dir ) );
			$job->data['at']     = '';
			++$job->data['root'];
		}
		return self::say_gone( $job->data['left'], $job->data['unread'] );
	}

	/**
	 * Take the tables off the list that this file names.
	 *
	 * @param GuardNgin_Job $job Place, with the tables that are left.
	 * @param SplFileInfo   $f   File or folder.
	 */
	private static function search( $job, $f ) {
		if ( ! $job->data['left'] || $job->data['unread'] ) {
			return;
		}
		$path = wp_normalize_path( $f->getPathname() );
		$own  = wp_normalize_path( untrailingslashit( GUARDNGIN_DIR ) );
		if ( 0 === strpos( $path, $own . '/' ) || realpath( $path ) === realpath( $own ) ) {
			return; // The list below names every table.
		}
		if ( is_dir( $path ) ) {
			// walk() goes into no link, and into no folder that it cannot read.
			$job->data['unread'] = is_link( $path ) || ! is_readable( $path );
			return;
		}
		if ( ! preg_match( '~\.(php\d?|phtml|inc)$~i', $path ) ) {
			return;
		}
		$text = is_readable( $path ) && filesize( $path ) < 10 * MB_IN_BYTES ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $text ) {
			$job->data['unread'] = true;
			return;
		}
		global $wpdb;
		foreach ( array_keys( $job->data['left'] ) as $table ) {
			$name = strtolower( substr( $table, strlen( $wpdb->base_prefix ) ) );
			// Yoast SEO puts the names of its tables together from pieces.
			if ( false !== stripos( $text, $name ) || ( 0 === strpos( $name, 'yoast_' ) && false !== stripos( $text, 'Yoast\WP\Lib' ) ) ) {
				unset( $job->data['left'][ $table ] );
			}
		}
	}

	/**
	 * The points about tables that nothing uses.
	 *
	 * @param array $left   Table => data or rest.
	 * @param bool  $unread Not everything could be read.
	 * @return array
	 */
	private static function say_gone( $left, $unread ) {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$list = array( 'data' => array(), 'rest' => array() );
		if ( $left && $unread ) {
			return array( $t::item( 'house-tables-unread', 'info', 'Tables that may be of a plugin that is gone: ' . count( $left ), $t::join( array_keys( $left ) ) . '. Not all files of the plugins and themes could be read, so it is not known whether something still uses them. Leave them.' ) );
		}
		foreach ( $left as $table => $kind ) {
			$row             = $wpdb->get_var( 'SELECT 1 FROM `' . str_replace( '`', '``', $table ) . '` LIMIT 1' ); // phpcs:ignore WordPress.DB.PreparedSQL -- a name from SHOW TABLES.
			$list[ $kind ][] = $table . ( null === $row && ! $wpdb->last_error ? ' (no rows)' : '' );
		}
		$out = array();
		if ( $list['data'] ) {
			$out[] = $t::item( 'house-client-tables', 'ask', 'Tables with visitor data of a plugin that is gone: ' . count( $list['data'] ), $t::join( $list['data'] ) . '. No plugin or theme here names them. Enquiries or orders. Never delete without the word of the owner. Ask the hosting company for an export of these tables, for the owner.' );
		}
		if ( $list['rest'] ) {
			$out[] = $t::item( 'house-old-tables', 'ask', 'Tables of plugins that are gone: ' . count( $list['rest'] ), $t::join( $list['rest'] ) . '. No plugin or theme here names them. Make a backup, then ask the hosting company for an export of these tables, and to delete them.' );
		}
		return $out;
	}

	/**
	 * Tables whose known plugins are not installed. Only the first look, see gone_tables().
	 *
	 * Compared with the sources of these plugins on wordpress.org in December 2026. Starts that another plugin uses too
	 * are written out: wfu_ is WordPress File Upload, wc_users_voted and others are wpDiscuz.
	 *
	 * @param array  $tables  Names.
	 * @param string $prefix  Prefix.
	 * @param array  $plugins Folders in the plugins folder.
	 * @return array data = with client data, rest.
	 */
	public static function old_tables( $tables, $prefix, $plugins ) {
		$woo = array( 'woocommerce' );
		// The same library in all of them.
		$tasks  = array( 'wp-optimize', 'wp-optimize-premium', 'all-in-one-wp-security-and-firewall', 'all-in-one-wp-security-and-firewall-premium', 'stops-core-theme-and-plugin-updates' );
		$owners = array(
			array( 'data', 'cf7_vdata', array( 'advanced-cf7-db' ) ),
			array( 'data', 'db7_forms', array( 'contact-form-cfdb7' ) ),
			array( 'data', 'gf_', array( 'gravityforms' ) ),
			array( 'data', 'wpforms_', array( 'wpforms', 'wpforms-lite' ) ),
			array( 'data', 'frmt_', array( 'forminator' ) ),
			array( 'data', 'nf3_', array( 'ninja-forms' ) ),
			array( 'data', 'fluentform_', array( 'fluentform', 'fluentformpro' ) ),
			array( 'data', 'wc_(admin_note|category_lookup|customer_lookup|download_log|email_unsub|order|product_|rate_limits|reserved_stock|stock_notif|tax_rate|webhooks)', $woo ),
			array( 'data', 'woocommerce_', $woo ),
			array( 'rest', 'wfls_', array( 'wordfence', 'wordfence-login-security' ) ),
			array( 'rest', 'wf(audit|badleech|block|config|crawlers|filechanges|filemods|hits|hoover|issues|knownfile|leechers|livetraffic|lockedout|locs|logins|net404|notifications|pendingissues|reversecache|scanners|securityevents|snipcache|status|throttle|trafficrates|vulnscanners|waffail)', array( 'wordfence' ) ),
			array( 'rest', 'itsec_', array( 'better-wp-security', 'ithemes-security-pro' ) ),
			array( 'rest', 'litespeed_', array( 'litespeed-cache' ) ),
			array( 'rest', 'aiowps_', array( 'all-in-one-wp-security-and-firewall', 'all-in-one-wp-security-and-firewall-premium' ) ),
			array( 'rest', 'wpfm_backup', array( 'wp-file-manager', 'wp-file-manager-pro' ) ),
			array( 'rest', 'tm_(tasks|taskmeta)$', $tasks ),
			array( 'rest', 'defender_', array( 'defender-security', 'wp-defender' ) ),
			array( 'rest', 'yoast_', array( 'wordpress-seo', 'wordpress-seo-premium' ) ),
			array( 'rest', 'rank_math_', array( 'seo-by-rank-math' ) ),
			array( 'rest', 'redirection_', array( 'redirection' ) ),
			array( 'rest', 'yarpp_', array( 'yet-another-related-posts-plugin' ) ),
			array( 'rest', 'smush_dir_images', array( 'wp-smushit', 'wp-smush-pro' ) ),
			array( 'rest', 'wpr_(rucss|rocket_cache|above_the_fold|lazy_render|preload_fonts)', array( 'wp-rocket' ) ),
		);
		$out = array( 'data' => array(), 'rest' => array() );
		foreach ( $tables as $table ) {
			$name = 0 === strpos( $table, $prefix ) ? substr( $table, strlen( $prefix ) ) : '';
			foreach ( $owners as $o ) {
				if ( preg_match( '~^' . $o[1] . '~i', $name ) ) {
					if ( ! array_intersect( $o[2], $plugins ) ) {
						$out[ $o[0] ][] = $table;
					}
					break;
				}
			}
		}
		return $out;
	}
}
