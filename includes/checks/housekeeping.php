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
		return array( 'leftovers_left', 'old_copies', 'visitor_files', 'temp_files', 'home', 'database' );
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
		foreach ( array( '.litespeed_flag', 'lscmData', '.htaccess.bk', 'readme.html', 'license.txt', 'wp-config-sample.php' ) as $name ) {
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

		$gone = self::old_tables( array_keys( $top ), $wpdb->base_prefix, array_map( 'basename', (array) glob( WP_PLUGIN_DIR . '/*', GLOB_ONLYDIR ) ) );
		if ( $gone['data'] ) {
			$out[] = $t::item( 'house-client-tables', 'ask', 'Tables with visitor data of a plugin that is gone: ' . count( $gone['data'] ), $t::join( $gone['data'] ) . '. Enquiries or orders. Never delete without the word of the owner. Ask the hosting company for an export of these tables, for the owner.' );
		}
		if ( $gone['rest'] ) {
			$out[] = $t::item( 'house-old-tables', 'ask', 'Tables of plugins that are gone: ' . count( $gone['rest'] ), $t::join( $gone['rest'] ) . '. Make a backup, then ask the hosting company for an export of these tables, and to delete them.' );
		}

		$expired = $t::expired_transients();
		$out[]   = $t::item( 'house-transients', $expired > 20 ? 'fix' : 'ok', 'Expired temporary data: ' . $expired, $expired > 20 ? 'Safe to delete.' : '', $expired > 20 ? 'expired-transients' : '' );

		$lost  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->postmeta m LEFT JOIN $wpdb->posts p ON p.ID = m.post_id WHERE p.ID IS NULL" );
		$rev   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'revision'" );
		$trash = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_status = 'trash'" );
		$out[] = $t::item( 'house-rows', $lost > 100 ? 'ask' : ( $rev > 500 ? 'info' : 'ok' ), 'Old versions: ' . $rev . ', trash: ' . $trash . ', data of deleted posts: ' . $lost, $lost > 100 ? 'Data of deleted posts is not cleaned by WP Rocket. Make a backup, then clean it with the plugin WP-Optimize (Clean post metadata), and delete that plugin again.' : '' );
		return $out;
	}

	/**
	 * Tables that belong to a plugin whose folder is gone.
	 *
	 * @param array  $tables  Names.
	 * @param string $prefix  Prefix.
	 * @param array  $plugins Folders in the plugins folder.
	 * @return array data = with client data, rest.
	 */
	public static function old_tables( $tables, $prefix, $plugins ) {
		$owners = array(
			'cf7_vdata'    => array( 'data', array( 'advanced-cf7-db' ) ),
			'db7_forms'    => array( 'data', array( 'contact-form-cfdb7' ) ),
			'divi_cf_db'   => array( 'data', array( 'divi-contact-form-db' ) ),
			'gf_'          => array( 'data', array( 'gravityforms' ) ),
			'wpforms_'     => array( 'data', array( 'wpforms', 'wpforms-lite' ) ),
			'frmt_'        => array( 'data', array( 'forminator' ) ),
			'nf3_'         => array( 'data', array( 'ninja-forms' ) ),
			'fluentform_'  => array( 'data', array( 'fluentform' ) ),
			'wc_'          => array( 'data', array( 'woocommerce' ) ),
			'woocommerce_' => array( 'data', array( 'woocommerce' ) ),
			'wf'           => array( 'rest', array( 'wordfence' ) ),
			'itsec_'       => array( 'rest', array( 'better-wp-security', 'ithemes-security-pro' ) ),
			'litespeed_'   => array( 'rest', array( 'litespeed-cache' ) ),
			'aiowps_'      => array( 'rest', array( 'all-in-one-wp-security-and-firewall' ) ),
			'wpfm_backup'  => array( 'rest', array( 'wp-file-manager' ) ),
			'tm_task'      => array( 'rest', array( 'wp-optimize' ) ),
			'defender_'    => array( 'rest', array( 'defender-security' ) ),
			'yoast_'       => array( 'rest', array( 'wordpress-seo' ) ),
			'rank_math_'   => array( 'rest', array( 'seo-by-rank-math' ) ),
			'redirection_' => array( 'rest', array( 'redirection' ) ),
			'yarpp_'       => array( 'rest', array( 'yet-another-related-posts-plugin' ) ),
			'smush_dir'    => array( 'rest', array( 'wp-smushit' ) ),
			'wpr_'         => array( 'rest', array( 'wp-rocket' ) ),
		);
		$out = array( 'data' => array(), 'rest' => array() );
		foreach ( $tables as $table ) {
			$name = 0 === strpos( $table, $prefix ) ? substr( $table, strlen( $prefix ) ) : $table;
			foreach ( $owners as $start => $o ) {
				if ( 0 === strpos( $name, $start ) ) {
					if ( ! array_intersect( $o[1], $plugins ) ) {
						$out[ $o[0] ][] = $table;
					}
					break;
				}
			}
		}
		return $out;
	}
}
