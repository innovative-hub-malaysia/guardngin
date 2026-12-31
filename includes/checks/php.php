<?php
/**
 * Module: PHP version, values and modules
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

// In the request that updates GuardNgin the list of classes is still the one of the version before.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-rights.php';
require_once dirname( __DIR__ ) . '/class-guardngin-sight.php';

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
		$security = GuardNgin_Runner::load( 'security' );
		$list     = $security::prepends();
		foreach ( array_keys( $list ) as $path ) {
			if ( ! GuardNgin_Sight::can( ...( path_is_absolute( $path ) ? array( 'is_link', 'is_executable' ) : array( 'stream_resolve_include_path', 'ini_get' ) ) ) ) {
				unset( $list[ $path ] ); // Nobody can look for it, and the runner says so.
			}
		}
		$files = self::judge_prepends( $list, array( $security, 'there' ) );
		$v     = self::web_values();
		if ( ! $v ) {
			return array_merge( $files, array( GuardNgin_Tools::item( 'php-values', 'info', 'PHP of the website could not be read', 'The command line can use another PHP version than the website. Open the GuardNgin dashboard and check there.' ) + array( 'unknown' => 'try' ) ) );
		}
		foreach ( isset( $v['off'] ) ? (array) $v['off'] : array() as $name ) {
			GuardNgin_Sight::miss( 'files', $name . '()' ); // Switched off in the PHP of the website. This one can have it.
		}
		$v['firewall'] = $v['prepend'] ? $security::firewall_of( $v['prepend'] ) : $v['prepend'];
		return array_merge( $files, self::judge( $v ) );
	}

	/**
	 * A file that PHP must load before every page, but that is not there: PHP then stops every page. This happens after
	 * a move to another server.
	 *
	 * @param array    $list  Path => settings file with the line.
	 * @param callable $there Is the file there? Null = PHP may not look.
	 * @return array
	 */
	public static function judge_prepends( $list, $there ) {
		$t    = 'GuardNgin_Tools';
		$gone = array();
		$dark = array();
		foreach ( $list as $path => $in ) {
			$is = $there( $path );
			if ( false === $is ) {
				$gone[] = basename( $path ) . ' in ' . $in;
			} elseif ( null === $is ) {
				$dark[] = basename( $path ) . ' in ' . $in;
			}
		}
		if ( ! $gone && ! $dark ) {
			return array();
		}
		return array( $t::item( 'php-prepend-missing', 'ask', $gone ? 'PHP must load a file that does not exist' : 'PHP must load a file that GuardNgin may not look for', $t::join( array_merge( $gone, $dark ) ) . ' (auto_prepend_file). ' . ( $gone ? 'When the server follows this line, the whole website stops. ' : '' ) . 'Usually the old folder of a firewall, from before a move to another server. Ask the hosting company to check the path in this line, and to correct it or take the line out.' ) );
	}

	/**
	 * Compare the values with the standard. About a value that nobody could ask for (null) it says nothing: the runner does.
	 *
	 * @param array $v Values from values().
	 * @return array
	 */
	public static function judge( $v ) {
		$out = array();
		$t   = 'GuardNgin_Tools';
		$ver = $v['version'];
		if ( version_compare( $ver, '8.3', '<' ) ) {
			$out[] = $t::item( 'php-version', 'ask', 'PHP ' . $ver . ' is too old', 'Make a backup, then ask the hosting company to change this website to PHP 8.3 or 8.4. Ask them to keep the PHP values and modules the same, because each version has its own.' );
		} elseif ( version_compare( $ver, '8.5', '>=' ) ) {
			$out[] = $t::item( 'php-version', 'info', 'PHP ' . $ver . ' is newer than the recommended version', 'Recommended is 8.3 or 8.4. When a plugin does not work with it, ask the hosting company to change the version.' );
		} else {
			$out[] = $t::item( 'php-version', 'ok', 'PHP ' . $ver );
		}
		$low  = array();
		$dark = false;
		foreach ( array( 'memory_limit' => '256M', 'post_max_size' => '128M', 'upload_max_filesize' => '128M' ) as $k => $min ) {
			$dark = $dark || null === $v[ $k ];
			if ( null !== $v[ $k ] && $t::bytes( $v[ $k ] ) < $t::bytes( $min ) && ! ( 'post_max_size' === $k && '0' === (string) $v[ $k ] ) ) {
				$low[] = "$k {$v[$k]} (needs $min)";
			}
		}
		foreach ( array( 'max_execution_time' => 300, 'max_input_time' => 300, 'max_input_vars' => 5000 ) as $k => $min ) {
			$dark      = $dark || null === $v[ $k ];
			$is        = (int) $v[ $k ];
			$unlimited = ( 'max_execution_time' === $k && 0 === $is ) || ( 'max_input_time' === $k && $is < 0 );
			if ( null !== $v[ $k ] && $is < $min && ! $unlimited ) {
				$low[] = "$k $is (needs $min)";
			}
		}
		$out[] = $dark && ! $low ? null : $t::item( 'php-values', $low ? 'ask' : 'ok', $low ? 'PHP values are too low: ' . count( $low ) : 'PHP values', $low ? implode( ', ', $low ) . '. Ask the hosting company to raise them, for the PHP version the website uses. Many hosting panels have a page for this.' : 'Memory ' . $v['memory_limit'] . ', upload ' . $v['upload_max_filesize'] . '.' );

		$on = static function ( $x ) {
			return in_array( strtolower( trim( (string) $x ) ), array( '1', 'on', 'yes', 'true', 'stdout' ), true );
		};
		$out[] = null === $v['display_errors'] ? null : $t::item( 'php-display-errors', $on( $v['display_errors'] ) ? 'ask' : 'ok', $on( $v['display_errors'] ) ? 'PHP errors are shown to visitors' : 'PHP errors are hidden from visitors', $on( $v['display_errors'] ) ? 'Ask the hosting company to set display_errors to Off.' : '' );
		$out[] = null === $v['log_errors'] ? null : $t::item( 'php-log-errors', $on( $v['log_errors'] ) ? 'ok' : 'ask', $on( $v['log_errors'] ) ? 'PHP errors are written to a log' : 'PHP errors are not written to a log', $on( $v['log_errors'] ) ? '' : 'Ask the hosting company to set log_errors to On, or problems stay invisible.' );
		if ( $on( $v['zlib.output_compression'] ) ) {
			$out[] = $t::item( 'php-zlib', 'info', 'PHP compresses the pages itself', 'Ask the hosting company whether the web server compresses them already. If it does, they can turn zlib.output_compression off.' );
		}
		// Whether opcache is on is a value too.
		$dark    = null === $v['modules'] || ( array_key_exists( 'opcache', $v ) && null === $v['opcache'] );
		$missing = null === $v['modules'] ? array() : array_diff( array( 'imagick', 'opcache', 'igbinary', 'sodium' ), $v['modules'], $dark ? array( 'opcache' ) : array() );
		$out[]   = $dark && ! $missing ? null : $t::item( 'php-modules', $missing ? 'ask' : 'ok', $missing ? 'PHP modules missing: ' . implode( ', ', $missing ) : 'PHP modules', $missing ? 'Ask the hosting company to turn them on. Many hosting panels have a page for this.' : 'imagick, opcache, igbinary and sodium are on.' );
		if ( in_array( 'xdebug', (array) $v['modules'], true ) ) {
			$out[] = $t::item( 'php-xdebug', 'ask', 'xdebug is on', 'This is a tool for developers. It makes a live website slow. Ask the hosting company to turn it off.' );
		}
		$out = array_values( array_filter( $out ) );
		if ( null === $v['prepend'] || ( array_key_exists( 'firewall', $v ) && null === $v['firewall'] ) ) {
			return $out; // Whether there is such a file, or whose it is, nobody knows.
		}
		if ( ! empty( $v['firewall'] ) ) {
			$out[] = $t::item( 'php-prepend', 'ok', 'The firewall of ' . $v['firewall'] . ' is loaded before every page' );
		} elseif ( $v['prepend'] && 'none' !== strtolower( $v['prepend'] ) ) {
			// Without a folder in the setting PHP looks for the file in several places.
			$file  = GuardNgin_Sight::ask( 'stream_resolve_include_path', $v['prepend'] );
			$out[] = $t::item( 'php-prepend', 'ask', 'A file is loaded before every page', basename( $v['prepend'] ) . ' (auto_prepend_file). Usually a firewall, but a hacker can use this too. Ask the hosting company what is in this file, and who made it.' ) + GuardNgin_Ignored::exact( array( $v['prepend'] ), array( $file ? $file : $v['prepend'] ) );
		}
		return $out;
	}

	/**
	 * Values as they are set for this PHP.
	 *
	 * Some code changes a value while it runs, so the configured value is taken, not the running one.
	 *
	 * @return array Value => text. Null = nobody can ask for it, because the hosting company has switched off a function of PHP. Which
	 *               ones: off.
	 */
	public static function values() {
		$own = GuardNgin_Sight::readable( ABSPATH . '.user.ini' ) ? GuardNgin_Sight::ask( 'parse_ini_file', ABSPATH . '.user.ini', false, INI_SCANNER_RAW ) : array();
		$own = is_array( $own ) ? $own : array();
		$get = static function ( $k ) {
			$is = GuardNgin_Sight::ask( 'ini_get', $k );
			return null === $is ? null : (string) $is;
		};
		$ini = GuardNgin_Sight::ask( 'ini_get_all' );
		$out = array( 'version' => PHP_VERSION );
		foreach ( array( 'memory_limit', 'post_max_size', 'upload_max_filesize', 'max_input_time', 'max_input_vars', 'max_execution_time', 'display_errors', 'log_errors', 'zlib.output_compression' ) as $k ) {
			if ( isset( $own[ $k ] ) ) {
				$out[ $k ] = $own[ $k ];
			} elseif ( in_array( $k, array( 'max_execution_time', 'display_errors', 'log_errors' ), true ) && ( null === $ini || isset( $ini[ $k ] ) ) ) {
				$out[ $k ] = null === $ini ? null : (string) $ini[ $k ]['global_value'];
			} else {
				$out[ $k ] = $get( $k );
			}
		}
		$mods           = GuardNgin_Sight::ask( 'get_loaded_extensions' );
		$mods           = null === $mods ? null : array_map( 'strtolower', $mods );
		$out['modules'] = null === $mods ? null : array_values( array_intersect( array( 'imagick', 'igbinary', 'sodium', 'xdebug' ), $mods ) );
		$out['opcache'] = null === $mods ? null : ( in_array( 'zend opcache', $mods, true ) ? $get( 'opcache.enable' ) : '' );
		if ( $out['opcache'] ) {
			$out['modules'][] = 'opcache';
		}
		$out['prepend'] = $get( 'auto_prepend_file' );
		$out['off']     = array();
		foreach ( array( 'ini_get', 'ini_get_all', 'get_loaded_extensions' ) as $name ) {
			function_exists( $name ) ? null : $out['off'][] = $name;
		}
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
		return GuardNgin_Runner::readonly() ? array() : self::ask();
	}

	/**
	 * Ask the website in a new request.
	 *
	 * @param int $seconds Wait so long.
	 * @return array Values, login_keys = does All-In-One Security add something to the login keys?, and rights = as which user
	 *               does PHP run, see GuardNgin_Rights::me(). Empty = no answer.
	 */
	public static function ask( $seconds = 15 ) {
		$key = wp_generate_password( 40, false );
		// Not wp_hash(): the login keys can be other ones in the new request.
		set_transient( self::TOKEN, hash( 'sha256', $key ), MINUTE_IN_SECONDS );
		$r = wp_remote_post( admin_url( 'admin-ajax.php' ), array( 'timeout' => $seconds, 'redirection' => 0, 'body' => array( 'action' => 'guardngin_php', 'key' => $key ) ) );
		delete_transient( self::TOKEN );
		$v = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
		return is_array( $v ) && isset( $v['version'] ) && array_key_exists( 'modules', $v ) ? $v : array();
	}

	/**
	 * The answer for ask().
	 */
	public static function answer() {
		$want = get_transient( self::TOKEN );
		$key  = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- one-time key instead.
		if ( ! $want || ! $key || ! hash_equals( (string) $want, hash( 'sha256', $key ) ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		// ask() deletes the key when it has the answer. Deleted here, it would not notice that, and could not ask again.
		wp_send_json( self::values() + array( 'login_keys' => GuardNgin_Login_Keys::works(), 'rights' => GuardNgin_Rights::me() ) );
	}
}
