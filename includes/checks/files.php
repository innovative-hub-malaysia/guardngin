<?php
/**
 * Module: files compared with the official ones
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Files
 */
class GuardNgin_Check_Files {

	const PHP = '~\.(php\d?|phtml|phar|pht|inc\.php|suspected)$~i';

	/**
	 * The check.
	 *
	 * @return array
	 */
	public static function run() {
		return array_merge( self::core(), self::plugins(), self::uploads(), self::open_files(), self::owners() );
	}

	/**
	 * WordPress itself.
	 *
	 * @return array
	 */
	private static function core() {
		$t = 'GuardNgin_Tools';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		$sums = get_core_checksums( get_bloginfo( 'version' ), get_locale() );
		if ( ! is_array( $sums ) ) {
			$sums = get_core_checksums( get_bloginfo( 'version' ), 'en_US' );
		}
		if ( ! is_array( $sums ) ) {
			return array( $t::item( 'files-core', 'info', 'WordPress files could not be compared', 'wordpress.org did not answer. Try again later.' ) );
		}
		$has = array();
		foreach ( array( 'wp-admin', 'wp-includes' ) as $dir ) {
			$t::walk(
				ABSPATH . $dir,
				static function ( $f ) use ( &$has ) {
					if ( $f->isFile() ) {
						$has[ GuardNgin_Tools::short( $f->getPathname() ) ] = 1;
					}
				},
				15
			);
		}
		foreach ( (array) glob( ABSPATH . '*.php' ) as $f ) {
			$has[ basename( $f ) ] = 1;
		}
		$r = self::compare(
			$sums,
			$has,
			static function ( $name ) {
				return is_file( ABSPATH . $name ) ? md5_file( ABSPATH . $name ) : false;
			}
		);
		$out = array();
		if ( $r['changed'] ) {
			$out[] = $t::item( 'files-core-changed', 'ask', 'WordPress files were changed: ' . count( $r['changed'] ), $t::join( $r['changed'] ) . '. Save them first, then put the official files back.' );
		}
		if ( $r['missing'] ) {
			$out[] = $t::item( 'files-core-missing', 'ask', 'WordPress files are missing: ' . count( $r['missing'] ), $t::join( $r['missing'] ) . '. Install the same WordPress version again.' );
		}
		if ( $r['cut'] ) {
			$out[] = $t::item( 'files-core-cut', 'ask', 'WordPress files with a cut-off name: ' . count( $r['cut'] ), $t::join( $r['cut'], 3 ) . '. Usually left by a reinstall of the hosting company. Compare with the real file, save a copy, then delete.' );
		}
		if ( $r['extra'] ) {
			$out[] = $t::item( 'files-core-extra', 'ask', 'Files that do not belong to WordPress: ' . count( $r['extra'] ), $t::join( $r['extra'] ) . '. Look inside before you do anything.' );
		}
		return $out ? $out : array( $t::item( 'files-core', 'ok', 'WordPress files are the official ones', count( $sums ) . ' files compared.' ) );
	}

	/**
	 * Compare a list of official files with the real ones.
	 *
	 * @param array    $sums Name => md5.
	 * @param array    $has  Names that exist as keys (without wp-content).
	 * @param callable $md5  Gives the md5 of a name, false when it is gone.
	 * @return array changed, missing, extra, cut.
	 */
	public static function compare( $sums, $has, $md5 ) {
		$free = array( 'readme.html', 'license.txt', 'wp-config-sample.php' );
		$r    = array( 'changed' => array(), 'missing' => array(), 'extra' => array(), 'cut' => array() );
		foreach ( $sums as $name => $sum ) {
			if ( 0 === strpos( $name, 'wp-content/' ) ) {
				continue;
			}
			$is = $md5( $name );
			if ( false === $is ) {
				if ( ! in_array( $name, $free, true ) ) {
					$r['missing'][] = $name;
				}
			} elseif ( $is !== $sum && ! in_array( $name, $free, true ) ) {
				$r['changed'][] = $name;
			}
		}
		$names = array_keys( $sums );
		foreach ( array_diff_key( $has, $sums, array( 'wp-config.php' => 1 ) ) as $name => $one ) {
			$cut = false;
			if ( strlen( basename( $name ) ) >= 12 ) {
				foreach ( $names as $real ) {
					if ( 0 === strpos( $real, $name ) && dirname( $real ) === dirname( $name ) ) {
						$cut = true;
						break;
					}
				}
			}
			$r[ $cut ? 'cut' : 'extra' ][] = $name;
		}
		return $r;
	}

	/**
	 * Plugins of wordpress.org, file by file.
	 *
	 * @return array
	 */
	private static function plugins() {
		$t = 'GuardNgin_Tools';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$end     = microtime( true ) + 20;
		$bad     = array();
		$none    = array();
		$left    = array();
		$good    = 0;
		$folders = array();
		foreach ( get_plugins() as $file => $p ) {
			$slug             = dirname( $file );
			$folders[ $slug ] = 1;
			if ( '.' === $slug || GUARDNGIN_BASENAME === $file ) {
				continue;
			}
			if ( microtime( true ) > $end ) {
				$left[] = $p['Name'];
				continue;
			}
			$r    = wp_remote_get( 'https://downloads.wordpress.org/plugin-checksums/' . rawurlencode( $slug ) . '/' . rawurlencode( $p['Version'] ) . '.json', array( 'timeout' => 8 ) );
			$json = is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
			if ( empty( $json['files'] ) ) {
				$none[] = $p['Name'];
				continue;
			}
			$diff = self::plugin_diff( WP_PLUGIN_DIR . '/' . $slug, $json['files'] );
			if ( $diff ) {
				$bad[] = $p['Name'] . ': ' . $t::join( $diff, 4 );
			} else {
				++$good;
			}
		}
		$out = array( $t::item( 'files-plugins', $bad ? 'ask' : 'ok', $bad ? 'Plugins with changed or extra files: ' . count( $bad ) : 'Plugin files are the official ones: ' . $good, $bad ? implode( ' | ', $bad ) . '. A change can be ours, or a hack. Look before you update, because an update hides it.' : '' ) );
		if ( $none ) {
			$out[] = $t::item( 'files-plugins-unknown', 'info', 'Plugins that cannot be compared: ' . count( $none ), $t::join( $none, 12 ) . '. Paid plugins, or not on wordpress.org.' );
		}
		if ( $left ) {
			$out[] = $t::item( 'files-plugins-left', 'info', 'Not compared this time: ' . count( $left ), $t::join( $left ) . '. The time was up. Run this module again alone.' );
		}
		$odd = array();
		foreach ( (array) glob( WP_PLUGIN_DIR . '/*' ) as $f ) {
			$name = basename( $f );
			if ( is_dir( $f ) ? ! isset( $folders[ $name ] ) : ( 'index.php' !== $name && preg_match( self::PHP, $name ) && ! isset( get_plugins()[ $name ] ) ) ) {
				$odd[] = $name . ( is_dir( $f ) && ! glob( $f . '/*' ) ? ' (empty)' : '' );
			}
		}
		if ( $odd ) {
			$out[] = $t::item( 'files-plugin-folders', 'ask', 'In the plugins folder, but not a plugin: ' . count( $odd ), $t::join( $odd ) . '. WordPress does not list these. Look inside.' );
		}
		return $out;
	}

	/**
	 * Changed files and extra PHP files of one plugin.
	 *
	 * @param string $dir   Folder.
	 * @param array  $files Name => md5 (one or more).
	 * @return array Names.
	 */
	private static function plugin_diff( $dir, $files ) {
		$diff = array();
		foreach ( $files as $name => $f ) {
			if ( preg_match( '~^(readme|changelog|license)\b~i', basename( $name ) ) ) {
				continue;
			}
			$path = $dir . '/' . $name;
			$sums = isset( $f['md5'] ) ? (array) $f['md5'] : array();
			if ( ! is_file( $path ) ) {
				// A picture that is not there cannot be a hack: some plugins ship without them.
				if ( ! preg_match( '~\.(png|jpe?g|gif|svg|webp|md|txt|map|scss|less|po|pot)$~i', $name ) ) {
					$diff[] = $name . ' (gone)';
				}
			} elseif ( $sums && ! in_array( md5_file( $path ), $sums, true ) ) {
				$diff[] = $name . ' (changed)';
			}
		}
		GuardNgin_Tools::walk(
			$dir,
			static function ( $f ) use ( &$diff, $files, $dir ) {
				$name = substr( wp_normalize_path( $f->getPathname() ), strlen( wp_normalize_path( $dir ) ) + 1 );
				if ( $f->isFile() && preg_match( self::PHP, $name ) && ! isset( $files[ $name ] ) ) {
					$diff[] = $name . ' (extra)';
				}
			},
			5
		);
		return $diff;
	}

	/**
	 * Uploads hold pictures and documents, never programs.
	 *
	 * @return array
	 */
	private static function uploads() {
		$t    = 'GuardNgin_Tools';
		$dir  = wp_get_upload_dir()['basedir'];
		$php  = array();
		$all  = $t::walk(
			$dir,
			static function ( $f ) use ( &$php ) {
				if ( $f->isFile() && preg_match( self::PHP, $f->getFilename() ) && ! self::silent( $f->getPathname() ) && ! self::inert( $f->getPathname() ) ) {
					$php[] = GuardNgin_Tools::short( $f->getPathname() );
				}
			},
			12
		);
		$out  = array( $t::item( 'files-uploads-php', $php ? 'ask' : ( $all ? 'ok' : 'info' ), $php ? 'PHP files in uploads: ' . count( $php ) : 'No PHP files in uploads', $php ? $t::join( $php ) . '. Save them first, then find out who made them.' : ( $all ? '' : 'Not everything was read, the folder is very big.' ) ) );
		$rule = is_readable( $dir . '/.htaccess' ) ? (string) file_get_contents( $dir . '/.htaccess' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		$ok   = (bool) preg_match( '~php~i', $rule ) && (bool) preg_match( '~denied|deny|\[F~i', $rule );
		$out[] = $t::item( 'files-uploads-rule', $ok ? 'ok' : 'ask', $ok ? 'Uploads has a rule that stops PHP' : 'Uploads has no rule that stops PHP', $ok ? '' : 'Add a rule in uploads/.htaccess, and test it with a real PHP file. On an Nginx server the hosting company must do it.' );
		return $out;
	}

	/**
	 * A data file that stops before it does anything, such as the settings of the firewall of All-In-One Security.
	 *
	 * @param string $path File.
	 * @return bool
	 */
	public static function inert( $path ) {
		return 1 === preg_match( '~^<\?php\s+__halt_compiler\(\)\s*;~', (string) file_get_contents( $path, false, null, 0, 100 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * The usual empty index.php.
	 *
	 * @param string $path File.
	 * @return bool
	 */
	public static function silent( $path ) {
		if ( 'index.php' !== basename( $path ) || filesize( $path ) > 300 ) {
			return false;
		}
		$code = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$left = trim( preg_replace( array( '~/\*.*?\*/~s', '~(//|#)[^\n]*~', '~<\?php|\?>~', '~\s+~' ), ' ', $code ) );
		return '' === $left || 1 === preg_match( '~^(exit|die)(\(\))?\s*;?$|^defined\(\s*.ABSPATH.\s*\)\s*(\|\||or)\s*(exit|die)(\(\))?\s*;$|^header\(.{0,60}(403|404).{0,20}\);?\s*(exit;?)?$~i', $left );
	}

	/**
	 * Old copies that anybody can download.
	 *
	 * @return array
	 */
	private static function open_files() {
		$t    = 'GuardNgin_Tools';
		$open = array();
		foreach ( array( ABSPATH, WP_CONTENT_DIR . '/', WP_CONTENT_DIR . '/uploads/' ) as $dir ) {
			foreach ( (array) scandir( $dir ) as $name ) {
				if ( is_file( $dir . $name ) && self::is_open_copy( $name ) ) {
					$open[] = $t::short( $dir . $name );
				}
			}
		}
		$known = '~^(\.htaccess|\.user\.ini|php\.ini|robots\.txt|favicon\.ico|llms\.txt|ads\.txt|app-ads\.txt|site\.webmanifest|error_log|\.ftpquota|\.litespeed_flag|readme\.html|license\.txt|google[0-9a-f]+\.html|BingSiteAuth\.xml|.*\.php)$~i';
		$other = array();
		foreach ( (array) scandir( ABSPATH ) as $name ) {
			if ( is_file( ABSPATH . $name ) && ! preg_match( $known, $name ) && ! self::is_open_copy( $name ) ) {
				$other[] = $name;
			}
		}
		$more = $other ? array( $t::item( 'files-public-other', 'info', 'Other files in the public folder: ' . count( $other ), $t::join( $other ) . '. Often the proof for a service that the domain is yours. Not needed any more = delete.' ) ) : array();
		return array_merge( $more, array( $t::item( 'files-open-copies', $open ? 'ask' : 'ok', $open ? 'Old copies in the public folder: ' . count( $open ) : 'No old copies in the public folder', $open ? $t::join( $open ) . '. Save them in Drive, then delete them here.' : '' ) ) );
	}

	/**
	 * Is this the name of a copy, dump or archive?
	 *
	 * @param string $name File name.
	 * @return bool
	 */
	public static function is_open_copy( $name ) {
		return 1 === preg_match( '~\.(sql|sql\.gz|zip|tar|tgz|gz|rar|7z|bak|bk|old|orig|save|swp)$~i', $name )
			|| 1 === preg_match( '~^wp-config(?!\.php$|-sample\.php$).+~i', $name )
			|| 1 === preg_match( '~^\.htaccess.+~', $name )
			|| 1 === preg_match( '~^(phpinfo|info|test|adminer|installer)\.php$~i', $name );
	}

	/**
	 * Files of another user cannot be updated or deleted by WordPress.
	 *
	 * @return array
	 */
	private static function owners() {
		$t  = 'GuardNgin_Tools';
		$me = @fileowner( WP_CONTENT_DIR ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $me ) {
			return array();
		}
		$odd = array();
		foreach ( array_merge( (array) glob( ABSPATH . '*' ), (array) glob( WP_CONTENT_DIR . '/*' ), (array) glob( WP_CONTENT_DIR . '/*/*' ) ) as $f ) {
			$o = @fileowner( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( false !== $o && $o !== $me ) {
				$u     = function_exists( 'posix_getpwuid' ) ? posix_getpwuid( $o ) : false;
				$odd[] = $t::short( $f ) . ' (' . ( $u ? $u['name'] : $o ) . ')';
			}
		}
		return array( $t::item( 'files-owner', $odd ? 'ask' : 'ok', $odd ? 'Files that belong to another user: ' . count( $odd ) : 'All files belong to the hosting account', $odd ? $t::join( $odd ) . '. Ask the hosting company to correct the owner.' : '' ) );
	}
}
