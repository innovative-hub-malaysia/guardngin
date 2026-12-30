<?php
/**
 * Small helpers for the checks. Everything here only reads.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Tools
 */
class GuardNgin_Tools {

	/**
	 * One line of a result.
	 *
	 * @param string $id     Fixed name of the point, for history and "ignore".
	 * @param string $status ok, fix, ask or info.
	 * @param string $title  What was checked.
	 * @param string $detail What was found and what to do.
	 * @param string $fix    Name of a fix, when there is one.
	 * @return array
	 */
	public static function item( $id, $status, $title, $detail = '', $fix = '' ) {
		return compact( 'id', 'status', 'title', 'detail', 'fix' );
	}

	/**
	 * Is a plugin active? Works outside wp-admin too.
	 *
	 * @param string $file Folder/file.php.
	 * @return bool
	 */
	public static function active( $file ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		return is_plugin_active( $file );
	}

	/**
	 * Read a page of this site as a visitor.
	 *
	 * @param string $url  Address on this site.
	 * @param array  $args Extra request settings.
	 * @return array code, body, headers (lower case), error.
	 */
	public static function get( $url, $args = array() ) {
		$r = wp_remote_get(
			$url,
			array_merge(
				array(
					'timeout'     => 12,
					'redirection' => 3,
					'user-agent'  => 'Mozilla/5.0 (compatible; GuardNgin/' . GUARDNGIN_VERSION . ')',
				),
				$args
			)
		);
		if ( is_wp_error( $r ) ) {
			return array( 'code' => 0, 'body' => '', 'headers' => array(), 'error' => $r->get_error_message() );
		}
		$h = wp_remote_retrieve_headers( $r );
		return array(
			'code'    => (int) wp_remote_retrieve_response_code( $r ),
			'body'    => (string) wp_remote_retrieve_body( $r ),
			'headers' => array_change_key_case( is_object( $h ) ? $h->getAll() : (array) $h ),
			'error'   => '',
		);
	}

	/**
	 * Walk through a folder, with a limit in time and number.
	 *
	 * @param string   $dir     Folder.
	 * @param callable $each    Gets SplFileInfo; return false to stop.
	 * @param int      $seconds Time limit.
	 * @return bool True when the whole folder was read.
	 */
	public static function walk( $dir, $each, $seconds = 10 ) {
		if ( ! is_dir( $dir ) || ! is_readable( $dir ) ) {
			return true;
		}
		$end = microtime( true ) + $seconds;
		$it  = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::SELF_FIRST,
			RecursiveIteratorIterator::CATCH_GET_CHILD
		);
		foreach ( $it as $f ) {
			if ( false === $each( $f ) ) {
				return true;
			}
			if ( microtime( true ) > $end ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Path without the folder of the site.
	 *
	 * @param string $path Full path.
	 * @return string
	 */
	public static function short( $path ) {
		$root = wp_normalize_path( ABSPATH );
		$path = wp_normalize_path( $path );
		return 0 === strpos( $path, $root ) ? substr( $path, strlen( $root ) ) : basename( $path );
	}

	/**
	 * A short list for a detail line.
	 *
	 * @param array $list Items.
	 * @param int   $max  How many to show.
	 * @return string
	 */
	public static function join( $list, $max = 8 ) {
		$n = count( $list );
		return implode( ', ', array_slice( array_values( $list ), 0, $max ) ) . ( $n > $max ? ' and ' . ( $n - $max ) . ' more' : '' );
	}

	/**
	 * End of a text file.
	 *
	 * @param string $file  Path.
	 * @param int    $bytes How much.
	 * @return string
	 */
	public static function tail( $file, $bytes = 400000 ) {
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			return '';
		}
		$h = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $h ) {
			return '';
		}
		fseek( $h, max( 0, filesize( $file ) - $bytes ) );
		$t = stream_get_contents( $h );
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return (string) $t;
	}

	/**
	 * PHP value such as 256M in bytes. -1 = no limit.
	 *
	 * @param string $value ini value.
	 * @return int
	 */
	public static function bytes( $value ) {
		return '-1' === trim( (string) $value ) ? PHP_INT_MAX : (int) wp_convert_hr_to_bytes( $value );
	}

	/**
	 * Published pages to test: home, plus one of each kind.
	 *
	 * @return array Name => address.
	 */
	public static function sample_pages() {
		$out   = array( 'home' => home_url( '/' ) );
		$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) );
		foreach ( $types as $type ) {
			$p = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'modified', 'has_password' => false, 'suppress_filters' => true ) );
			if ( $p ) {
				$out[ $type ] = get_permalink( $p[0] );
			}
			if ( count( $out ) >= 5 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Number of expired transients.
	 *
	 * @return int
	 */
	public static function expired_transients() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->options WHERE ( option_name LIKE %s OR option_name LIKE %s ) AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_' ) . '%', time() ) );
	}

	/**
	 * Where UpdraftPlus keeps its files.
	 *
	 * @return string
	 */
	public static function updraft_dir() {
		$dir = (string) get_option( 'updraft_dir', 'updraft' );
		$dir = $dir ? $dir : 'updraft';
		return untrailingslashit( path_is_absolute( $dir ) ? $dir : WP_CONTENT_DIR . '/' . $dir );
	}

	/**
	 * Files of 0 bytes, older than a day, left by a failed backup or a write test. Only names we know.
	 *
	 * @return array Paths.
	 */
	public static function empty_leftovers() {
		$found = array();
		$lists = array(
			(array) glob( self::updraft_dir() . '/backup_*' ),
			(array) glob( WP_CONTENT_DIR . '/temp-write-test-*' ),
			(array) glob( WP_CONTENT_DIR . '/uploads/temp-write-test-*' ),
			(array) glob( ABSPATH . 'temp-write-test-*' ),
		);
		foreach ( array_filter( array_merge( ...$lists ) ) as $file ) {
			if ( is_file( $file ) && ! is_link( $file ) && 0 === filesize( $file ) && filemtime( $file ) < time() - DAY_IN_SECONDS ) {
				$found[] = $file;
			}
		}
		return $found;
	}

	/**
	 * Is Divi the theme (or the parent theme)?
	 *
	 * @return bool
	 */
	public static function divi() {
		return 'divi' === strtolower( get_template() );
	}

	/**
	 * Size as text.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public static function mb( $bytes ) {
		return $bytes < 1048576 ? round( $bytes / 1024 ) . ' KB' : ( $bytes < 1073741824 ? round( $bytes / 1048576 ) . ' MB' : round( $bytes / 1073741824, 1 ) . ' GB' );
	}
}
