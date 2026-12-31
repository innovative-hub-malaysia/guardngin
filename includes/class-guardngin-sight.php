<?php
/**
 * What a check could not look at: a server that gave no answer, a folder or file that PHP may not read, a function of PHP that the
 * hosting company has switched off, a question that the database refused.
 *
 * "There is nothing" and "I could not look" are the same empty list for the code behind it. So whoever reads says it here at once,
 * and GuardNgin_Runner asks at the end of every step. A step that missed something is never a good answer.
 *
 * The checks read files only with the functions of this class, or with ask() for one function of PHP. tests/test-sight.php sees to
 * that. Requests and questions to the database need nothing: WordPress itself tells about each one that failed, also those inside
 * its own functions.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Sight
 */
class GuardNgin_Sight {

	/** So many names are kept. The rest is counted by nobody: one is enough to know that the answer is not whole. */
	const NAMES = 20;

	/** What WordPress needs for its lists of plugins and themes. Without these functions it stops, or never comes to an end. */
	const PLUGINS = array( 'opendir', 'readdir', 'file_get_contents' );
	const THEMES  = array( 'scandir', 'file_get_contents' );

	/**
	 * What the step now could not read: files, net or db => name => 1. Null = no step is running.
	 *
	 * @var array|null
	 */
	private static $missed = null;

	/**
	 * How many errors of the database there were before.
	 *
	 * @var int
	 */
	private static $errors = 0;

	/**
	 * The folder that was asked about last, and whether PHP may enter it: a walk asks for many files of one folder.
	 *
	 * @var array
	 */
	private static $folder = array( '', true );

	/**
	 * Who asks DNS. The tests have their own.
	 *
	 * @var callable
	 */
	public static $dns = 'dns_get_record';

	/**
	 * A step starts, or goes on in a new request.
	 *
	 * @param array $missed What it missed in the requests before.
	 */
	public static function start( $missed = array() ) {
		self::$missed = $missed;
		self::$errors = count( self::errors() );
		self::$folder = array( '', true );
		add_action( 'http_api_debug', array( __CLASS__, 'answer' ), 10, 5 );
		add_filter( 'pre_http_request', array( __CLASS__, 'refused' ), PHP_INT_MAX, 3 );
	}

	/**
	 * The step is over, or waits for the next request.
	 *
	 * @return array What it missed, files, net and db => name => 1.
	 */
	public static function stop() {
		remove_action( 'http_api_debug', array( __CLASS__, 'answer' ), 10 );
		remove_filter( 'pre_http_request', array( __CLASS__, 'refused' ), PHP_INT_MAX );
		global $wpdb;
		self::refusals();
		if ( isset( $wpdb->ready ) && ! $wpdb->ready ) {
			self::miss( 'db', 'the database' );
		}
		$out          = (array) self::$missed;
		self::$missed = null;
		return $out;
	}

	/**
	 * Questions that the database refused since the last look. A write that failed is no answer that is missing.
	 */
	private static function refusals() {
		global $wpdb;
		if ( null === self::$missed ) {
			return;
		}
		$all = self::errors();
		foreach ( array_slice( $all, self::$errors ) as $e ) {
			// A plugin that lost a table of its own is another problem. The tables of WordPress are always there.
			$gone = preg_match( "~Table '(?:[^'.]+\.)?([^'.]+)' doesn't exist~", isset( $e['error_str'] ) ? (string) $e['error_str'] : '', $m ) && ! in_array( $m[1], $wpdb->tables(), true );
			if ( ! $gone && preg_match( '~^[\s(]*(SELECT|SHOW|DESC)~i', isset( $e['query'] ) ? (string) $e['query'] : 'SELECT' ) ) {
				self::miss( 'db', 'the database' );
			}
		}
		self::$errors = count( $all );
	}

	/**
	 * Every question that the database refused in this request. WordPress keeps them, also those that it does not show.
	 *
	 * @return array
	 */
	private static function errors() {
		return isset( $GLOBALS['EZSQL_ERROR'] ) && is_array( $GLOBALS['EZSQL_ERROR'] ) ? $GLOBALS['EZSQL_ERROR'] : array();
	}

	/**
	 * This could not be read.
	 *
	 * @param string $kind files, net or db.
	 * @param string $name Which one.
	 */
	public static function miss( $kind, $name ) {
		if ( null !== self::$missed && ( ! isset( self::$missed[ $kind ] ) || count( self::$missed[ $kind ] ) < self::NAMES ) ) {
			self::$missed[ $kind ][ $name ] = 1;
		}
	}

	/**
	 * Are all these functions of PHP there? One that the hosting company has switched off is a thing that nobody can look at: PHP 7.4
	 * gives only a warning and null for it, which looks like "nothing", and PHP 8 stops.
	 *
	 * Every step asks at the place where it needs the function, and not once for all steps at their start: a step that does not need it
	 * still knows its answer, and what it found before can end.
	 *
	 * @param string ...$names Functions.
	 * @return bool
	 */
	public static function can( ...$names ) {
		$all = true;
		foreach ( $names as $name ) {
			if ( ! function_exists( $name ) ) {
				self::miss( 'files', $name . '()' );
				$all = false;
			}
		}
		return $all;
	}

	/**
	 * Ask PHP about a file, or something else that a check needs. A path outside open_basedir gives a warning, so PHP says nothing here.
	 *
	 * @param string $name Function of PHP.
	 * @param mixed  ...$args What it gets.
	 * @return mixed Its answer. Null = it is switched off, and nobody knows. No function that we ask here gives null itself.
	 */
	public static function ask( $name, ...$args ) {
		return self::can( $name ) ? @call_user_func_array( $name, $args ) : null; // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	/**
	 * Did the step miss something of this kind so far?
	 *
	 * @param string $kind files, net or db.
	 * @return bool
	 */
	public static function has( $kind ) {
		'db' === $kind && self::refusals();
		return ! empty( self::$missed[ $kind ] );
	}

	/**
	 * Do something where a missing answer is a finding of its own, or where the check itself knows how old its answers are.
	 *
	 * @param callable $do Work.
	 * @return mixed Its result.
	 */
	public static function aside( $do ) {
		self::refusals();
		$keep = self::$missed;
		try {
			return $do();
		} finally {
			self::$missed = $keep;
			self::$errors = count( self::errors() );
		}
	}

	/**
	 * An answer from a server, or none. From this website itself every code is an answer, and the check judges it. Another server says
	 * something with a page, a redirect or "not found". Anything else is a refusal.
	 *
	 * @param array|WP_Error $r       Answer.
	 * @param string         $context Not used.
	 * @param string         $class   Not used.
	 * @param array          $args    Not used.
	 * @param string         $url     Address.
	 */
	public static function answer( $r, $context = '', $class = '', $args = array(), $url = '' ) {
		$at   = wp_parse_url( $url );
		$at   = ( isset( $at['host'] ) ? $at['host'] : '' ) . ( isset( $at['path'] ) ? rtrim( $at['path'], '/' ) : '' );
		$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		if ( ! $code || ( ! GuardNgin_Tools::same_site( $url ) && ( $code >= 500 || ( $code >= 400 && ! in_array( $code, array( 404, 410 ), true ) ) ) ) ) {
			self::miss( 'net', $at );
		} elseif ( isset( self::$missed['net'][ $at ] ) ) {
			// Asked again, such as WordPress does it without https, and now there is an answer.
			unset( self::$missed['net'][ $at ] );
			self::$missed = array_filter( self::$missed );
		}
	}

	/**
	 * Another plugin answers before the request goes out. Then WordPress tells nobody about it.
	 *
	 * @param false|array|WP_Error $r    Answer, false = none.
	 * @param array                $args Not used.
	 * @param string               $url  Address.
	 * @return false|array|WP_Error The same.
	 */
	public static function refused( $r, $args = array(), $url = '' ) {
		if ( false !== $r ) {
			self::answer( $r, '', '', array(), $url );
		}
		return $r;
	}

	/**
	 * Records of a domain.
	 *
	 * @param string $name  Name.
	 * @param string $type  MX, TXT, A or CNAME.
	 * @param string $field Field of the answer.
	 * @return array|false Texts. False = DNS gave no answer.
	 */
	public static function dns( $name, $type, $field ) {
		$on = ! is_string( self::$dns ) || self::can( self::$dns );
		$r  = $on ? @call_user_func( self::$dns, $name, constant( 'DNS_' . $type ) ) : null; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! is_array( $r ) ) {
			$on && self::miss( 'net', 'DNS of ' . $name );
			return false;
		}
		return array_map( 'strval', array_column( $r, $field ) );
	}

	/**
	 * This file or folder could not be read.
	 *
	 * @param string $path Path.
	 */
	public static function closed( $path ) {
		if ( null !== self::$missed ) {
			$name = trim( GuardNgin_Tools::short( rtrim( $path, '/' ) . '/' ), '/' );
			self::miss( 'files', '' === $name ? 'the folder of WordPress' : $name );
		}
	}

	/**
	 * Is there something with this name? In a folder that PHP may not enter nobody knows.
	 *
	 * @param string $path Path.
	 * @param bool   $sure Gets false when nobody knows.
	 * @return bool
	 */
	public static function there( $path, &$sure = true ) {
		$sure = true;
		if ( '' === $path ) {
			return false;
		}
		$is = self::ask( 'file_exists', $path );
		if ( $is ) {
			return true;
		}
		$link = self::ask( 'is_link', $path );
		if ( $link ) {
			return true;
		}
		$up = dirname( $path );
		while ( false === self::ask( 'is_dir', $up ) && dirname( $up ) !== $up ) {
			$up = dirname( $up );
		}
		$sure = self::enter( $up ) && null !== $is && null !== $link;
		return false;
	}

	/**
	 * Is it gone for sure? For a check where a file that is missing is the finding.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function gone( $path ) {
		return ! self::there( $path, $sure ) && $sure;
	}

	/**
	 * May PHP look at what is in this folder? Reading its names is another right.
	 *
	 * @param string $dir Folder.
	 * @return bool
	 */
	private static function enter( $dir ) {
		if ( $dir !== self::$folder[0] || null === self::$folder[1] ) {
			$is = self::ask( 'is_dir', $dir );
			// Windows has no such right, and PHP says "no" there for every folder.
			self::$folder = array( $dir, $is && '\\' !== DIRECTORY_SEPARATOR ? self::ask( 'is_executable', $dir ) : $is );
		}
		if ( false === self::$folder[1] ) {
			self::closed( $dir );
		}
		return true === self::$folder[1];
	}

	/**
	 * What the disk says about a file, a folder or a link itself, with one question. For a walk through all files.
	 *
	 * @param string $path Path.
	 * @return array|null As lstat(). Null = no answer. Then the other functions here find out why.
	 */
	public static function stat( $path ) {
		$s = function_exists( 'lstat' ) ? @lstat( $path ) : null; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return $s ? $s : null;
	}

	/**
	 * Is it a file, or a folder? A yes needs one question. A no has more: PHP also says no in a folder that it may not enter.
	 *
	 * @param string $name is_file or is_dir.
	 * @param string $path Path.
	 * @return bool
	 */
	private static function is( $name, $path ) {
		return ( function_exists( $name ) && @$name( $path ) ) || ( self::there( $path ) && self::ask( $name, $path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	/**
	 * Is this a file?
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function is_file( $path ) {
		return self::is( 'is_file', $path );
	}

	/**
	 * Is this a folder?
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function is_dir( $path ) {
		return self::is( 'is_dir', $path );
	}

	/**
	 * What is in a folder. A folder that is not there is empty.
	 *
	 * @param string $dir  Folder.
	 * @param bool   $walk It is a folder, and the walk asks for everything in it next. That tells whether PHP may enter it.
	 * @return array Names, sorted, also hidden ones.
	 */
	public static function names( $dir, $walk = false ) {
		if ( ! $walk && ! self::is_dir( $dir ) ) {
			return array();
		}
		$names = self::ask( 'scandir', $dir );
		if ( ! is_array( $names ) ) {
			null === $names || self::closed( $dir );
			return array();
		}
		$walk || self::enter( $dir );
		return array_values( array_diff( $names, array( '.', '..' ) ) );
	}

	/**
	 * Paths that fit a pattern, as glob() gives them. That one says nothing when it may not look into a folder.
	 *
	 * @param string $pattern Path with * in it.
	 * @param bool   $folders Only folders.
	 * @return array
	 */
	public static function glob( $pattern, $folders = false ) {
		$out  = array();
		$dir  = dirname( $pattern );
		$name = basename( $pattern );
		foreach ( strpbrk( $dir, '*' ) ? self::glob( $dir, true ) : array( $dir ) as $in ) {
			foreach ( self::names( $in ) as $is ) {
				if ( self::ask( 'fnmatch', $name, $is, FNM_PERIOD ) && ( ! $folders || self::ask( 'is_dir', $in . '/' . $is ) ) ) {
					$out[] = $in . '/' . $is;
				}
			}
		}
		return $out;
	}

	/**
	 * Read a file, and let PHP forget its path. PHP remembers the path of every file that it opens, so that it need not ask the disk
	 * again. After some 18,000 files that memory is full. Then it asks for each file once more for every folder above it, and the pages
	 * of the website that the same PHP makes after this do it too. The folders stay remembered.
	 *
	 * @param string $name    Function of PHP.
	 * @param string $file    Path.
	 * @param mixed  ...$more What the function gets besides.
	 * @return mixed See ask().
	 */
	private static function read( $name, $file, ...$more ) {
		$is = self::ask( $name, $file, ...$more );
		clearstatcache( true, $file );
		return $is;
	}

	/**
	 * The text of a file. Empty when it is not there.
	 *
	 * @param string   $file Path.
	 * @param int|null $max  Not more bytes than this.
	 * @return string
	 */
	public static function text( $file, $max = null ) {
		if ( ! self::is_file( $file ) ) {
			return '';
		}
		$text = null === $max ? self::read( 'file_get_contents', $file ) : self::read( 'file_get_contents', $file, false, null, 0, $max );
		if ( false === $text ) {
			self::closed( $file );
		}
		return (string) $text;
	}

	/**
	 * Is it there, and can PHP read it? Then what is in it can be read as well: the names in a folder, the text of a file.
	 *
	 * @param string $path File or folder.
	 * @return bool
	 */
	public static function readable( $path ) {
		if ( ! self::there( $path ) ) {
			return false;
		}
		$is = self::ask( 'is_readable', $path );
		// A link to nothing.
		$is = false === $is && self::ask( 'is_link', $path ) && ! self::ask( 'file_exists', $path ) ? true : $is;
		false === $is && self::closed( $path );
		$folder = $is ? self::ask( 'is_dir', $path ) : null;
		return $folder ? self::can( 'scandir' ) && self::enter( $path ) : false === $folder && self::can( 'file_get_contents' );
	}

	/**
	 * Nobody knows what is in it: it is there, or may be there, and PHP cannot read it. Then there is nothing to judge.
	 *
	 * @param string $path File or folder.
	 * @return bool
	 */
	public static function dark( $path ) {
		return ! self::gone( $path ) && ! self::readable( $path );
	}

	/**
	 * What a file says about itself in its first lines.
	 *
	 * @param string $file  Path.
	 * @param array  $lines As for get_file_data().
	 * @return array All empty when it cannot be read.
	 */
	public static function data( $file, $lines ) {
		return self::readable( $file ) ? get_file_data( $file, $lines ) : array_fill_keys( array_keys( $lines ), '' );
	}

	/**
	 * The sum of a file.
	 *
	 * @param string $file Path.
	 * @return string|false|null False = it is not there. Null = nobody knows.
	 */
	public static function sum( $file ) {
		if ( ! self::is_file( $file ) ) {
			return self::there( $file, $sure ) ? self::ask( 'is_file', $file ) : ( $sure ? false : null );
		}
		$sum = self::read( 'md5_file', $file );
		if ( false === $sum ) {
			self::closed( $file );
		}
		return is_string( $sum ) ? $sum : null;
	}

	/**
	 * All plugins. WordPress says nothing about a folder that it could not read: the plugin is just not in the list.
	 *
	 * @param array $closed Gets the folders that could not be read.
	 * @return array As get_plugins(). Empty when nobody knows: GuardNgin itself is always in the list.
	 */
	public static function plugins( &$closed = array() ) {
		$closed = array();
		if ( ! self::can( ...self::PLUGINS ) ) {
			return array();
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$all    = get_plugins();
		$closed = self::unlisted( WP_PLUGIN_DIR, array_map( 'dirname', array_keys( $all ) ), '*.php' );
		return $all;
	}

	/**
	 * All themes, in the same way.
	 *
	 * @return array As wp_get_themes().
	 */
	public static function themes() {
		if ( ! self::can( ...self::THEMES ) ) {
			return array();
		}
		$all = wp_get_themes();
		self::unlisted( get_theme_root(), array_keys( $all ), 'style.css' );
		return $all;
	}

	/**
	 * Look into the folders that are not in a list of WordPress: is it because PHP may not read them?
	 *
	 * @param string $dir   Folder of all plugins or themes.
	 * @param array  $known Folders in the list.
	 * @param string $file  Main file, may have a * in it.
	 * @return array Names of the folders that could not be read.
	 */
	private static function unlisted( $dir, $known, $file ) {
		$closed = array();
		foreach ( array_diff( self::names( $dir ), $known ) as $name ) {
			$in   = $dir . '/' . $name;
			$open = ! self::ask( 'is_dir', $in ) || self::readable( $in );
			foreach ( $open ? self::glob( $in . '/' . $file ) : array() as $main ) {
				$open = self::readable( $main ) && $open;
			}
			if ( ! $open ) {
				$closed[] = $name;
			}
		}
		return $closed;
	}

	/**
	 * The point about it, for a step that did not say it itself.
	 *
	 * @param string $id     Module.
	 * @param string $step   Step.
	 * @param array  $missed From stop().
	 * @return array Item.
	 */
	public static function item( $id, $step, $missed ) {
		$names = array();
		$say   = array();
		$off   = preg_grep( '~\(\)$~D', array_keys( isset( $missed['files'] ) ? $missed['files'] : array() ) );
		if ( $off ) {
			$names           = $off;
			$say[]           = 'The hosting company has switched off a function of PHP that is only for reading. Ask them to switch it on: ' . implode( ', ', $off ) . '.';
			$missed['files'] = array_diff_key( $missed['files'], array_flip( $off ) );
		}
		foreach ( array( 'files' => 'Ask the hosting company whether PHP may read this.', 'net' => 'Ask the hosting company whether the server may open this address.', 'db' => 'The database gave an error or no answer.' ) as $kind => $text ) {
			if ( ! empty( $missed[ $kind ] ) ) {
				foreach ( array_keys( $missed[ $kind ] ) as $name ) {
					// Of another server the name is enough: hundreds of addresses can be on it.
					$names[] = 'net' === $kind && ! GuardNgin_Tools::same_site( 'https://' . $name ) ? strtok( $name, '/' ) : $name;
				}
				$say[] = $text;
			}
		}
		return GuardNgin_Tools::item( $id . '-not-seen-' . str_replace( '_', '-', $step ), 'info', 'Could not be read: ' . GuardNgin_Tools::join( array_unique( $names ), 3 ), 'This check needs it (' . $step . '), so nobody knows if this part is fine. GuardNgin tries again. When it stays: ' . implode( ' ', $say ) ) + array( 'unknown' => 'try' );
	}
}
