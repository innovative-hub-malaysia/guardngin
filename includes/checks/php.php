<?php
/**
 * Module: PHP version, values and modules
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Php
 */
class GuardNgin_Check_Php {

	const TOKEN = 'guardngin_php_token';

	/**
	 * The check.
	 *
	 * @return array
	 */
	public static function run() {
		$v = self::web_values();
		if ( ! $v ) {
			return array( GuardNgin_Tools::item( 'php-values', 'info', 'PHP of the website could not be read', 'The command line can use another PHP version than the website. Open the GuardNgin dashboard and check there.' ) );
		}
		return self::judge( $v );
	}

	/**
	 * Compare the values with the standard.
	 *
	 * @param array $v Values from values().
	 * @return array
	 */
	public static function judge( $v ) {
		$out = array();
		$t   = 'GuardNgin_Tools';
		$ver = $v['version'];
		if ( version_compare( $ver, '8.3', '<' ) ) {
			$out[] = $t::item( 'php-version', 'ask', 'PHP ' . $ver . ' is too old', 'Move to 8.3 or 8.4. Before that: backup, and copy the PHP values and modules to the new version, because each version has its own.' );
		} elseif ( version_compare( $ver, '8.5', '>=' ) ) {
			$out[] = $t::item( 'php-version', 'ask', 'PHP ' . $ver . ' is newer than the recommended version', 'Recommended is 8.3 or 8.4. Test all plugins and the theme.' );
		} else {
			$out[] = $t::item( 'php-version', 'ok', 'PHP ' . $ver );
		}
		$low = array();
		foreach ( array( 'memory_limit' => '256M', 'post_max_size' => '128M', 'upload_max_filesize' => '128M' ) as $k => $min ) {
			if ( $t::bytes( $v[ $k ] ) < $t::bytes( $min ) && ! ( 'post_max_size' === $k && '0' === (string) $v[ $k ] ) ) {
				$low[] = "$k {$v[$k]} (needs $min)";
			}
		}
		foreach ( array( 'max_execution_time' => 300, 'max_input_time' => 300, 'max_input_vars' => 5000 ) as $k => $min ) {
			$is        = (int) $v[ $k ];
			$unlimited = ( 'max_execution_time' === $k && 0 === $is ) || ( 'max_input_time' === $k && $is < 0 );
			if ( $is < $min && ! $unlimited ) {
				$low[] = "$k $is (needs $min)";
			}
		}
		$out[] = $t::item( 'php-values', $low ? 'ask' : 'ok', $low ? 'PHP values are too low: ' . count( $low ) : 'PHP values', $low ? implode( ', ', $low ) . '. Change them in the hosting panel, for the PHP version the website uses.' : 'Memory ' . $v['memory_limit'] . ', upload ' . $v['upload_max_filesize'] . '.' );

		$on = static function ( $x ) {
			return in_array( strtolower( trim( (string) $x ) ), array( '1', 'on', 'yes', 'true', 'stdout' ), true );
		};
		$out[] = $t::item( 'php-display-errors', $on( $v['display_errors'] ) ? 'ask' : 'ok', $on( $v['display_errors'] ) ? 'PHP errors are shown to visitors' : 'PHP errors are hidden from visitors', $on( $v['display_errors'] ) ? 'Set display_errors to Off.' : '' );
		$out[] = $t::item( 'php-log-errors', $on( $v['log_errors'] ) ? 'ok' : 'ask', $on( $v['log_errors'] ) ? 'PHP errors are written to a log' : 'PHP errors are not written to a log', $on( $v['log_errors'] ) ? '' : 'Set log_errors to On, or problems stay invisible.' );
		if ( $on( $v['zlib.output_compression'] ) ) {
			$out[] = $t::item( 'php-zlib', 'info', 'PHP compresses the pages itself', 'Turn zlib.output_compression off when the web server already compresses.' );
		}
		$missing = array_diff( array( 'imagick', 'opcache', 'igbinary', 'sodium' ), $v['modules'] );
		$out[]   = $t::item( 'php-modules', $missing ? 'ask' : 'ok', $missing ? 'PHP modules missing: ' . implode( ', ', $missing ) : 'PHP modules', $missing ? 'Turn them on in the hosting panel.' : 'imagick, opcache, igbinary and sodium are on.' );
		if ( in_array( 'xdebug', $v['modules'], true ) ) {
			$out[] = $t::item( 'php-xdebug', 'ask', 'xdebug is on', 'This is a tool for developers. It makes a live website slow.' );
		}
		if ( $v['prepend'] ) {
			$out[] = $t::item( 'php-prepend', 'ask', 'A file is loaded before every page', basename( $v['prepend'] ) . ' (auto_prepend_file). Usually a firewall, but a hacker can use this too. Check what it is.' );
		}
		return $out;
	}

	/**
	 * Values as they are set for this PHP.
	 *
	 * Some code changes a value while it runs, so the configured value is taken, not the running one.
	 *
	 * @return array
	 */
	public static function values() {
		$own = is_readable( ABSPATH . '.user.ini' ) ? @parse_ini_file( ABSPATH . '.user.ini', false, INI_SCANNER_RAW ) : array(); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$own = is_array( $own ) ? $own : array();
		$ini = ini_get_all();
		$out = array( 'version' => PHP_VERSION );
		foreach ( array( 'memory_limit', 'post_max_size', 'upload_max_filesize', 'max_input_time', 'max_input_vars', 'max_execution_time', 'display_errors', 'log_errors', 'zlib.output_compression' ) as $k ) {
			$changes   = in_array( $k, array( 'max_execution_time', 'display_errors', 'log_errors' ), true );
			$out[ $k ] = isset( $own[ $k ] ) ? $own[ $k ] : (string) ( $changes && isset( $ini[ $k ] ) ? $ini[ $k ]['global_value'] : ini_get( $k ) );
		}
		$mods           = array_map( 'strtolower', get_loaded_extensions() );
		$out['modules'] = array_values( array_intersect( array( 'imagick', 'igbinary', 'sodium', 'xdebug' ), $mods ) );
		if ( in_array( 'zend opcache', $mods, true ) && ini_get( 'opcache.enable' ) ) {
			$out['modules'][] = 'opcache';
		}
		$out['prepend'] = (string) ini_get( 'auto_prepend_file' );
		return $out;
	}

	/**
	 * Values of the PHP that serves the website. From the command line this asks the website itself, with a key that works once.
	 *
	 * @return array Empty when it could not be read.
	 */
	private static function web_values() {
		if ( 'cli' !== PHP_SAPI ) {
			return self::values();
		}
		if ( GuardNgin_Runner::readonly() ) {
			return array();
		}
		$key = wp_generate_password( 40, false );
		set_transient( self::TOKEN, wp_hash( $key ), MINUTE_IN_SECONDS );
		$r = wp_remote_post( admin_url( 'admin-ajax.php' ), array( 'timeout' => 15, 'redirection' => 0, 'body' => array( 'action' => 'guardngin_php', 'key' => $key ) ) );
		delete_transient( self::TOKEN );
		$v = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
		return is_array( $v ) && isset( $v['version'], $v['modules'] ) ? $v : array();
	}

	/**
	 * The answer for web_values().
	 */
	public static function answer() {
		$want = get_transient( self::TOKEN );
		$key  = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- one-time key instead.
		if ( ! $want || ! $key || ! hash_equals( (string) $want, wp_hash( $key ) ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		delete_transient( self::TOKEN );
		wp_send_json( self::values() );
	}
}
