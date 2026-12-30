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
	 * The check.
	 *
	 * @return array
	 */
	public static function run() {
		return array_merge( self::files(), self::home(), self::database() );
	}

	/**
	 * Inside the website.
	 *
	 * @return array
	 */
	private static function files() {
		$t    = 'GuardNgin_Tools';
		$out  = array();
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
		$out[] = $t::item( 'house-leftovers', $left ? 'ask' : 'ok', $left ? 'Left behind by old plugins or the hosting: ' . count( $left ) : 'No known leftovers in the website', $left ? $t::join( $left, 12 ) . '. Look inside, save a copy, then delete.' : '' );

		$bk = 0;
		$mb = 0;
		$t::walk(
			wp_get_upload_dir()['basedir'],
			static function ( $f ) use ( &$bk, &$mb ) {
				if ( $f->isFile() && preg_match( '~\.bk\.(jpe?g|png|gif)$~i', $f->getFilename() ) ) {
					++$bk;
					$mb += $f->getSize();
				}
			},
			10
		);
		if ( $bk && ! is_dir( WP_PLUGIN_DIR . '/litespeed-cache' ) ) {
			$out[] = $t::item( 'house-bk-pictures', 'ask', 'Old picture copies of LiteSpeed Cache: ' . $bk, $t::mb( $mb ) . '. The plugin is gone. Save them in Drive, check the copy, then delete.' );
		}

		$forms = array();
		foreach ( array( 'uploads/advanced-cf7-upload', 'uploads/cfdb7_uploads', 'uploads/wpcf7-submissions', 'uploads/gravity_forms', 'uploads/wpforms', 'uploads/elementor/forms' ) as $path ) {
			$n = 0;
			$t::walk(
				WP_CONTENT_DIR . '/' . $path,
				static function ( $f ) use ( &$n ) {
					$n += $f->isFile() && ! in_array( $f->getFilename(), array( 'index.php', 'index.html', '.htaccess' ), true ) ? 1 : 0;
				},
				3
			);
			if ( $n ) {
				$forms[] = $path . ' (' . $n . ')';
			}
		}
		if ( $forms ) {
			$out[] = $t::item( 'house-visitor-files', 'ask', 'Files sent by visitors: ' . implode( ', ', $forms ), 'Personal data of the client. Never delete it without the word of the client, and check that nobody can open it from outside.' );
		}

		$back = WP_CONTENT_DIR . '/upgrade-temp-backup';
		$old  = 0;
		$t::walk(
			$back,
			static function ( $f ) use ( &$old ) {
				$old += $f->isFile() && $f->getCTime() < time() - 7 * DAY_IN_SECONDS ? 1 : 0;
			},
			3
		);
		if ( $old ) {
			$out[] = $t::item( 'house-temp-backup', 'ask', 'Old files in upgrade-temp-backup: ' . $old, 'WordPress cleans this folder every week by itself. It did not, so the timer of WordPress may not work.' );
		}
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
	 * @return array
	 */
	private static function home() {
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
		$list = array();
		foreach ( array( '.trash' => 'the trash of cPanel', '.wp-cli/cache' => 'downloads of the command line', 'ih-backups' => 'our own copies', 'lscmData' => 'LiteSpeed data' ) as $name => $words ) {
			$n = 0;
			$s = 0;
			$t::walk(
				$home . '/' . $name,
				static function ( $f ) use ( &$n, &$s ) {
					if ( $f->isFile() && '.trash_restore' !== $f->getFilename() ) {
						++$n;
						$s += $f->getSize();
					}
				},
				4
			);
			if ( $n ) {
				$list[] = $name . ' (' . $words . ', ' . $n . ' files, ' . $t::mb( $s ) . ')';
			}
		}
		return array( $t::item( 'house-home', $list ? 'ask' : 'ok', $list ? 'In the home folder of the account: ' . count( $list ) : 'The home folder of the account is clean', $list ? implode( ', ', $list ) . '. Save our own copies in Drive first, then delete.' : '' ) );
	}

	/**
	 * Database.
	 *
	 * @return array
	 */
	private static function database() {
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
			$out[] = $t::item( 'house-myisam', 'info', 'Tables of the old type MyISAM: ' . count( $isam ), $t::join( $isam, 6 ) . '. InnoDB is safer after a crash. A separate job, with a backup and a test.' );
		}

		$gone = self::old_tables( array_keys( $top ), $wpdb->base_prefix, array_map( 'basename', (array) glob( WP_PLUGIN_DIR . '/*', GLOB_ONLYDIR ) ) );
		if ( $gone['data'] ) {
			$out[] = $t::item( 'house-client-tables', 'ask', 'Tables with client data of a plugin that is gone: ' . count( $gone['data'] ), $t::join( $gone['data'] ) . '. Enquiries or orders. Never delete without the word of the client.' );
		}
		if ( $gone['rest'] ) {
			$out[] = $t::item( 'house-old-tables', 'ask', 'Tables of plugins that are gone: ' . count( $gone['rest'] ), $t::join( $gone['rest'] ) . '. Look inside, check that the backup holds them, then delete.' );
		}

		$expired = $t::expired_transients();
		$out[]   = $t::item( 'house-transients', $expired > 20 ? 'fix' : 'ok', 'Expired temporary data: ' . $expired, $expired > 20 ? 'Safe to delete.' : '', $expired > 20 ? 'expired-transients' : '' );

		$lost  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->postmeta m LEFT JOIN $wpdb->posts p ON p.ID = m.post_id WHERE p.ID IS NULL" );
		$rev   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'revision'" );
		$trash = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_status = 'trash'" );
		$out[] = $t::item( 'house-rows', $lost > 100 ? 'ask' : ( $rev > 500 ? 'info' : 'ok' ), 'Old versions: ' . $rev . ', trash: ' . $trash . ', data of deleted posts: ' . $lost, $lost > 100 ? 'Data of deleted posts is not cleaned by WP Rocket. Backup, then clean.' : '' );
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
