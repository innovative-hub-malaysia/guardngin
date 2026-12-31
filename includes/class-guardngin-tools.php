<?php
/**
 * Small helpers for the checks. Everything here only reads.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';
// In the request that updates GuardNgin the main file of the version before is in memory, and that one does not know this class.
require_once __DIR__ . '/class-guardngin-sight.php';

/**
 * Class GuardNgin_Tools
 */
class GuardNgin_Tools {

	/**
	 * So much of robots.txt and of one file of the sitemap is loaded. WordPress and the SEO plugins make files of 1,000 or
	 * 2,000 addresses, far below.
	 */
	const ROBOTS  = 512 * KB_IN_BYTES;
	const SITEMAP = 5 * MB_IN_BYTES;

	/**
	 * Points that nobody can solve inside WordPress: status => id => where.
	 *
	 * hosting = hosting panel, files outside the media library, PHP settings, database tables. dns = records of the domain.
	 * A point that is not here can be solved in wp-admin, or asks nothing.
	 */
	const WHERE = array(
		'ask'  => array(
			'php-version'            => 'hosting',
			'php-values'             => 'hosting',
			'php-display-errors'     => 'hosting',
			'php-log-errors'         => 'hosting',
			'php-modules'            => 'hosting',
			'php-xdebug'             => 'hosting',
			'php-prepend'            => 'hosting',
			'php-prepend-missing'    => 'hosting',
			'updates-need-php'       => 'hosting',
			'security-hidden-admin'  => 'hosting',
			'security-file-mods'     => 'hosting',
			'security-debug'         => 'hosting',
			'security-mu-plugins'    => 'hosting',
			'security-dropins'       => 'hosting',
			'security-ssl'           => 'hosting',
			'security-headers'       => 'hosting',
			'security-php-version'   => 'hosting',
			'security-hsts'          => 'hosting',
			'security-https-redirect' => 'hosting',
			'security-htaccess'      => 'hosting',
			'security-includes'      => 'hosting',
			'security-odd-options'   => 'hosting',
			'security-config-copy'   => 'hosting',
			'security-config-mode'   => 'hosting',
			'hacked-no-keys'         => 'hosting',
			'files-core-cut'         => 'hosting',
			'files-core-extra'       => 'hosting',
			'files-plugin-folders'   => 'hosting',
			'files-uploads-php'      => 'hosting',
			'files-uploads-rule'     => 'hosting',
			'files-cache-rule'       => 'hosting',
			'files-cache-php'        => 'hosting',
			'files-htaccess'         => 'hosting',
			'files-open-copies'      => 'hosting',
			'files-owner'            => 'hosting',
			'files-rights'           => 'hosting',
			'speed-compressed'       => 'hosting',
			'speed-autoload'         => 'hosting',
			'pictures-new'           => 'hosting',
			'pictures-rule'          => 'hosting',
			'pictures-cdn'           => 'hosting',
			'pictures-late'          => 'hosting',
			'pictures-space'         => 'hosting',
			'house-leftovers'        => 'hosting',
			'house-bk-pictures'      => 'hosting',
			'house-visitor-files'    => 'hosting',
			'house-files-false'      => 'hosting',
			'house-files-open'       => 'hosting',
			'house-temp-backup'      => 'hosting',
			'house-home'             => 'hosting',
			'house-client-tables'    => 'hosting',
			'house-old-tables'       => 'hosting',
			'errors-debug-log'       => 'hosting',
			'errors-timer'           => 'hosting',
			'email-mx-changed'       => 'dns',
			'email-spf'              => 'dns',
			'email-dkim'             => 'dns',
			'email-dmarc'            => 'dns',
		),
		'info' => array(
			'php-zlib'               => 'hosting',
			'files-public-other'     => 'hosting',
			'pictures-resmushit'     => 'hosting',
			'pictures-not-sent'      => 'hosting',
			'email-dns'              => 'hosting',
		),
	);

	/**
	 * One line of a result.
	 *
	 * @param string $id     Fixed name of the point, for history and "ignore".
	 * @param string $status ok, fix, ask, info or tip.
	 * @param string $title  What was checked. It can be sent by email: no user names, no paths, no personal data.
	 * @param string $detail What was found and what to do.
	 * @param string $fix    Name of a fix, when there is one.
	 * @return array
	 */
	public static function item( $id, $status, $title, $detail = '', $fix = '' ) {
		return compact( 'id', 'status', 'title', 'detail', 'fix' );
	}

	/**
	 * A finished module, with "where" (hosting or dns) on the points that nobody can solve inside WordPress. Added when
	 * it is read and not saved, so it is right for results of an older version too. A point with a fix never has it.
	 *
	 * @param array $result Result of a module.
	 * @return array
	 */
	public static function place( $result ) {
		foreach ( isset( $result['items'] ) ? $result['items'] : array() as $n => $i ) {
			if ( ! $i['fix'] && isset( self::WHERE[ $i['status'] ][ $i['id'] ] ) ) {
				$result['items'][ $n ]['where'] = self::WHERE[ $i['status'] ][ $i['id'] ];
			}
		}
		return $result;
	}

	/**
	 * A recommendation: it would change how a page looks or what it says, so only the client can decide. Never a fix.
	 *
	 * @param string $id     Fixed name of the point.
	 * @param string $title  What was seen.
	 * @param string $detail Where, and what to change after a yes.
	 * @param string $say    Plain sentence for the client.
	 * @return array
	 */
	public static function tip( $id, $title, $detail, $say ) {
		return array_merge( self::item( $id, 'tip', $title, $detail ), array( 'say' => $say ) );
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
	 * Read a page of this site as a visitor. A redirect is followed only while it stays on this site:
	 * otherwise a page could send the server to an address inside the network of the hosting.
	 *
	 * @param string $url  Address on this site.
	 * @param array  $args Extra request settings. redirection = how many redirects may be followed.
	 * @return array code, body, headers (lower case), error, slow (seconds that it waited, 0 = it did not wait in vain).
	 */
	public static function get( $url, $args = array() ) {
		$hops = isset( $args['redirection'] ) ? (int) $args['redirection'] : 3;
		do {
			$start = microtime( true );
			$r     = wp_remote_get(
				$url,
				array_merge(
					array(
						'timeout'    => 12,
						'user-agent' => 'Mozilla/5.0 (compatible; GuardNgin/' . GUARDNGIN_VERSION . ')',
					),
					$args,
					array( 'redirection' => 0 )
				)
			);
			if ( is_wp_error( $r ) ) {
				$text = GuardNgin_Text::short( $r->get_error_message() );
				return array( 'code' => 0, 'body' => '', 'headers' => array(), 'error' => $text, 'slow' => preg_match( '~cURL error 28\b|timed? ?out~i', $text ) ? max( 1, (int) round( microtime( true ) - $start ) ) : 0 );
			}
			$h    = wp_remote_retrieve_headers( $r );
			$h    = array_change_key_case( is_object( $h ) ? $h->getAll() : (array) $h );
			$code = (int) wp_remote_retrieve_response_code( $r );
			$to   = $code >= 300 && $code < 400 && ! empty( $h['location'] ) ? WP_Http::make_absolute_url( is_array( $h['location'] ) ? end( $h['location'] ) : $h['location'], $url ) : '';
			$go   = $to && $hops-- > 0 && self::same_site( $to );
			$url  = $go ? $to : $url;
		} while ( $go );
		return array( 'code' => $code, 'body' => (string) wp_remote_retrieve_body( $r ), 'headers' => $h, 'error' => '', 'slow' => 0 );
	}

	/**
	 * Read robots.txt of this site, but not more than the start of a very large file.
	 *
	 * @return array See get().
	 */
	public static function robots() {
		$r = self::get( home_url( '/robots.txt' ), array( 'limit_response_size' => self::ROBOTS ) );
		if ( strlen( $r['body'] ) >= self::ROBOTS ) {
			// The last line can be half of one, and half an address looks like another website.
			$r['body'] = substr( $r['body'], 0, (int) strrpos( $r['body'], "\n" ) );
		}
		return $r;
	}

	/**
	 * Read a sitemap of this site, but not more than the start of a very large file.
	 *
	 * @param string $url Address.
	 * @return array See get(). cut = there is more.
	 */
	public static function sitemap( $url ) {
		$r        = self::get( $url, array( 'limit_response_size' => self::SITEMAP ) );
		$r['cut'] = strlen( $r['body'] ) >= self::SITEMAP;
		if ( $r['cut'] ) {
			// The last address can be half of one.
			$r['body'] = substr( $r['body'], 0, (int) strripos( $r['body'], '</loc>' ) );
		}
		return $r;
	}

	/**
	 * What a page answered, in words.
	 *
	 * @param array $r Answer of get().
	 * @return string Such as "answers 404" or "gives no answer within 12 seconds".
	 */
	public static function answer( $r ) {
		return $r['code'] ? 'answers ' . $r['code'] : 'gives no answer' . ( $r['slow'] ? ' within ' . $r['slow'] . ( 1 === $r['slow'] ? ' second' : ' seconds' ) : '' );
	}

	/**
	 * Is this an address of this site? With or without www, http or https, but the same port.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function same_site( $url ) {
		$a = wp_parse_url( home_url( '/' ) );
		$b = wp_parse_url( $url );
		if ( empty( $b['host'] ) || empty( $b['scheme'] ) || ! in_array( strtolower( $b['scheme'] ), array( 'http', 'https' ), true ) || isset( $b['user'] ) ) {
			return false;
		}
		$bare = static function ( $h ) {
			return preg_replace( '~^www\.~', '', strtolower( $h ) );
		};
		return $bare( $a['host'] ) === $bare( $b['host'] ) && ( isset( $a['port'] ) ? $a['port'] : 0 ) === ( isset( $b['port'] ) ? $b['port'] : 0 );
	}

	/**
	 * Walk through a folder in a fixed order. It stops when the time of this request is up, and goes on after $at.
	 *
	 * @param string   $dir  Folder.
	 * @param callable $each Gets SplFileInfo.
	 * @param string   $at   Last path that was read, from the folder. Changed by this function.
	 * @return bool True when the whole folder was read.
	 */
	public static function walk( $dir, $each, &$at = '' ) {
		foreach ( self::paths( $dir, '' === $at ? array() : explode( '/', $at ) ) as $path ) {
			$each( new SplFileInfo( $dir . '/' . $path ) );
			$at = $path;
			if ( ! GuardNgin_Job::more() ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Paths below a folder, a folder before its content. Links are not followed.
	 *
	 * @param string $dir   Folder.
	 * @param array  $after Go on after this path, in parts.
	 * @param string $in    Path so far.
	 * @return Generator
	 */
	private static function paths( $dir, $after, $in = '' ) {
		$names = GuardNgin_Sight::names( $dir );
		sort( $names, SORT_STRING );
		$from = array_shift( $after );
		foreach ( $names as $name ) {
			$cmp = null === $from ? 1 : strcmp( $name, $from );
			if ( $cmp < 0 ) {
				continue;
			}
			if ( $cmp > 0 ) {
				yield $in . $name;
			}
			if ( GuardNgin_Sight::ask( 'is_dir', $dir . '/' . $name ) && false === GuardNgin_Sight::ask( 'is_link', $dir . '/' . $name ) ) {
				yield from self::paths( $dir . '/' . $name, 0 === $cmp ? $after : array(), $in . $name . '/' );
			}
		}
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
		$can = GuardNgin_Sight::is_file( $file ) && GuardNgin_Sight::can( 'fopen', 'fseek', 'stream_get_contents', 'filesize' );
		$h   = $can ? @fopen( $file, 'rb' ) : null; // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( false === $h ) {
			GuardNgin_Sight::closed( $file );
		}
		if ( ! $h ) {
			return '';
		}
		fseek( $h, max( 0, filesize( $file ) - $bytes ) );
		$t = stream_get_contents( $h );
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
	 * Kinds of posts that a visitor can open. Posts of a plugin that is gone stay in the database, but their kind is not
	 * registered any more, and their address answers 404.
	 *
	 * @param bool $public Only those that are meant to be found.
	 * @return array Names, without attachments.
	 */
	public static function seen_types( $public = false ) {
		return array_values( array_filter( array_diff( get_post_types( $public ? array( 'public' => true ) : array() ), array( 'attachment' ) ), 'is_post_type_viewable' ) );
	}

	/**
	 * The same, for a question to the database.
	 *
	 * @param bool $public See seen_types().
	 * @return string Such as 'page','post'. Escaped.
	 */
	public static function sql_types( $public = false ) {
		return "'" . implode( "','", array_map( 'esc_sql', self::seen_types( $public ) ) ) . "'";
	}

	/**
	 * Plugins that are on many websites with GuardNgin and are not on wordpress.org, so there is no list of their files and
	 * often no word about updates. No riddle, so nobody has to read their names. Folder and main file: a name alone can lie.
	 */
	const KNOWN = array( GUARDNGIN_BASENAME, 'form-vault/form-vault.php', 'divi-form-vault/divi-form-vault.php', 'wp-rocket/wp-rocket.php', 'wp-schema-pro/wp-schema-pro.php' );

	/**
	 * How many of the known plugins, in words.
	 *
	 * @param int $n Number.
	 * @return string
	 */
	public static function known( $n ) {
		return $n . ( 1 === $n ? ' plugin' : ' plugins' ) . ' that GuardNgin knows';
	}

	/**
	 * The page cache of this website.
	 *
	 * @return string Name, empty = none that a plugin makes.
	 */
	public static function page_cache() {
		$all = self::page_caches();
		return $all ? $all[0] : '';
	}

	/**
	 * All page caches of this website: some have two.
	 *
	 * @return array Names.
	 */
	public static function page_caches() {
		$out = array();
		foreach ( array( 'wp-rocket/wp-rocket.php' => 'WP Rocket', 'litespeed-cache/litespeed-cache.php' => 'LiteSpeed Cache', 'w3-total-cache/w3-total-cache.php' => 'W3 Total Cache', 'wp-super-cache/wp-cache.php' => 'WP Super Cache', 'wp-fastest-cache/wpFastestCache.php' => 'WP Fastest Cache', 'sg-cachepress/sg-cachepress.php' => 'Speed Optimizer' ) as $file => $name ) {
			if ( self::active( $file ) ) {
				$out[] = $name;
			}
		}
		return ! $out && defined( 'WP_CACHE' ) && WP_CACHE && GuardNgin_Sight::is_file( WP_CONTENT_DIR . '/advanced-cache.php' ) ? array( 'the cache plugin' ) : $out;
	}

	/**
	 * Does WP Rocket save pages here? It can be active without that, and then no page has anything old in it.
	 *
	 * @return bool
	 */
	public static function rocket_works() {
		$file = WP_CONTENT_DIR . '/advanced-cache.php';
		return false !== stripos( GuardNgin_Sight::text( $file ), 'rocket' ) && defined( 'WP_CACHE' ) && WP_CACHE;
	}

	/**
	 * Published pages to test: home, plus one of each kind.
	 *
	 * @return array Name => address.
	 */
	public static function sample_pages() {
		$out = array( 'home' => home_url( '/' ) );
		foreach ( self::seen_types( true ) as $type ) {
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
			GuardNgin_Sight::glob( self::updraft_dir() . '/backup_*' ),
			GuardNgin_Sight::glob( WP_CONTENT_DIR . '/temp-write-test-*' ),
			GuardNgin_Sight::glob( WP_CONTENT_DIR . '/uploads/temp-write-test-*' ),
			GuardNgin_Sight::glob( ABSPATH . 'temp-write-test-*' ),
		);
		foreach ( array_merge( ...$lists ) as $file ) {
			$time = GuardNgin_Sight::ask( 'is_file', $file ) && false === GuardNgin_Sight::ask( 'is_link', $file ) && 0 === GuardNgin_Sight::ask( 'filesize', $file ) ? GuardNgin_Sight::ask( 'filemtime', $file ) : null;
			if ( $time && $time < time() - DAY_IN_SECONDS ) {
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
