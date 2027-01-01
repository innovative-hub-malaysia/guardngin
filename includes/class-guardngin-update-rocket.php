<?php
/**
 * WP Rocket needs more care than other plugins. After an update it does some work of its own in the next request that reaches wp-admin,
 * also in one of a visitor: it empties all saved pages at once. A small server then has to make all pages at the same time, and breaks off.
 *
 * So GuardNgin lets WP Rocket do this work while the website is closed, and holds the saved pages back. After it they are made new one by
 * one, with a look at the home page in between.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Update_Rocket
 */
class GuardNgin_Update_Rocket {

	/** The plugin. */
	const FILE = 'wp-rocket/wp-rocket.php';

	/** Its settings, with the version that did its work the last time. */
	const SETTINGS = 'wp_rocket_settings';

	/** Timer for the saved pages. */
	const HOOK = 'guardngin_update_pages';

	/** Option: from (older copies are made new), until (then it ends), done (how many), bad (pieces in a row that did not work). */
	const OPTION = 'guardngin_update_rocket';

	/** Seconds until the next piece, and when the website did not answer well. */
	const AGAIN = 30;
	const LATER = 10 * MINUTE_IN_SECONDS;

	/** So many pieces in a row may not work, and it may last so long. What is left then, WP Rocket makes new by itself when its time is over. */
	const TRIES = 6;
	const LAST  = 3 * DAY_IN_SECONDS;

	/** After so many pages the home page is opened, past the saved copies. */
	const LOOK = 5;

	/** Pages that are read from the folder in one piece. */
	const PAGES = 20;

	/** End of the name of a copy while its page is made new. No web server and no WP Rocket knows this name. */
	const KEPT = '.guardngin';

	/** Folders of WP Rocket with files that the saved pages load. */
	const FOLDERS = array( 'min', 'fonts', 'busting', 'critical-css', 'used-css' );

	/**
	 * Is it WP Rocket, and does it work on this website?
	 *
	 * @param array $x kind, name, active.
	 * @return bool
	 */
	public static function is( $x ) {
		return 'plugin' === $x['kind'] && self::FILE === $x['name'] && ! empty( $x['active'] ) && ! is_multisite();
	}

	/**
	 * WordPress has no new version of WP Rocket for this website. Why, and what is the one thing to do? What its server has answered is kept
	 * by WP Rocket. The address of the package in it holds the licence, so only the versions are read.
	 *
	 * @param string $fix Version that closes the hole.
	 * @return string Sentences.
	 */
	public static function licence( $fix ) {
		$x   = get_site_transient( 'wp_rocket_update_data' );
		$has = is_object( $x ) && isset( $x->new_version, $x->stable_version ) ? array( (string) $x->new_version, (string) $x->stable_version ) : null;
		$why = 'WP Rocket gives a new version only to a website with a valid licence.';
		if ( is_wp_error( $x ) ) {
			$why = 'The server of WP Rocket gave this website no answer about new versions. Most often it does not know the licence.';
		} elseif ( $has && '' !== $fix && version_compare( $has[0], $fix, '<' ) && version_compare( $has[1], $fix, '>=' ) ) {
			$why = 'The licence of WP Rocket on this website is over: it gives only version ' . $has[0] . '.';
		}
		return $why . ' Next step: open Settings > WP Rocket, renew the licence there or enter the right one, and press Check again here. ' . ( GuardNgin_Update_Holes::is_on() && ! is_multisite() ? 'Then GuardNgin installs the new version by itself at night.' : 'Then this point has a button that installs the new version.' );
	}

	/** From now on nobody empties all saved pages in this request. WP Rocket asks this filter first, and an empty list is a no. */
	public static function hold() {
		add_filter( 'rocket_clean_domain_urls', array( __CLASS__, 'nothing' ), PHP_INT_MAX );
	}

	/** See hold(). */
	public static function free() {
		remove_filter( 'rocket_clean_domain_urls', array( __CLASS__, 'nothing' ), PHP_INT_MAX );
	}

	/**
	 * See hold().
	 *
	 * @return array
	 */
	public static function nothing() {
		return array();
	}

	/**
	 * The version that did its work the last time.
	 *
	 * @return string
	 */
	private static function version() {
		$all = GuardNgin_Lock::fresh( self::SETTINGS, array() );
		return is_array( $all ) && isset( $all['version'] ) ? (string) $all['version'] : '';
	}

	/**
	 * Let the version that is there now do its own work. In a request of its own inside the open update, see GuardNgin_Update_Steps::inside().
	 *
	 * @param array $open The open update.
	 * @return string done, none or later.
	 * @throws RuntimeException When its files cannot be copied first.
	 */
	public static function inside( $open ) {
		if ( ! defined( 'WP_ROCKET_VERSION' ) || (string) WP_ROCKET_VERSION !== $open['to'] || ! function_exists( 'rocket_upgrader' ) ) {
			return 'later'; // This version is not loaded here, or it does it in another way.
		}
		if ( self::version() === $open['to'] ) {
			return 'none';
		}
		if ( ! self::keep( $open ) ) {
			throw new RuntimeException( 'the files of WP Rocket in wp-content could not be copied' );
		}
		GuardNgin_Window::step( 'rocket' );
		self::hold();
		try {
			if ( ! self::aside( $open ) ) {
				throw new RuntimeException( 'the folders with the styles of the saved pages cannot be moved' );
			}
			GuardNgin_Window::step( 'rocket-aside' );
			rocket_upgrader();
			GuardNgin_Window::step( 'rocket-work' );
		} finally {
			$ok = self::folders( $open );
		}
		GuardNgin_Window::step( 'rocket-done' );
		if ( ! $ok ) {
			throw new RuntimeException( 'the folders with the styles of the saved pages cannot be moved back' );
		}
		return self::version() === $open['to'] ? 'done' : 'later';
	}

	/**
	 * Folder for the copies of this update.
	 *
	 * @param array $open Update.
	 * @return string
	 */
	private static function room( $open ) {
		return dirname( $open['old'] ) . '/rocket';
	}

	/**
	 * Copy the files that WP Rocket writes outside of its own folder, and write down which ones they are. The list is the last file: when it
	 * is there, all copies are complete.
	 *
	 * @param array $open Update.
	 * @return bool
	 */
	private static function keep( $open ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$dir   = self::room( $open );
		$files = array( WP_CONTENT_DIR . '/advanced-cache.php', get_home_path() . '.htaccess' );
		$conf  = defined( 'WP_ROCKET_CONFIG_PATH' ) ? rtrim( WP_ROCKET_CONFIG_PATH, '/' ) : WP_CONTENT_DIR . '/wp-rocket-config';
		foreach ( is_dir( $conf ) ? (array) scandir( $conf ) : array() as $name ) {
			if ( '.php' === substr( (string) $name, -4 ) ) {
				$files[] = $conf . '/' . $name;
			}
		}
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$list = array( 'files' => array(), 'folders' => array() );
		foreach ( $files as $n => $file ) {
			if ( ! is_file( $file ) ) {
				continue;
			}
			$sum = md5_file( $file );
			if ( ! $sum || ! @copy( $file, $dir . '/f' . $n ) || md5_file( $dir . '/f' . $n ) !== $sum ) { // phpcs:ignore WordPress
				return false;
			}
			$list['files'][ $file ] = array( 'f' . $n, $sum );
		}
		$root = defined( 'WP_ROCKET_CACHE_ROOT_PATH' ) ? rtrim( WP_ROCKET_CACHE_ROOT_PATH, '/' ) : WP_CONTENT_DIR . '/cache';
		foreach ( self::FOLDERS as $name ) {
			$one = $root . '/' . $name . '/' . get_current_blog_id();
			if ( is_dir( $one ) ) {
				$list['folders'][] = $one;
			}
		}
		$text = (string) wp_json_encode( $list );
		return strlen( $text ) === @file_put_contents( $dir . '/list.new', $text ) && rename( $dir . '/list.new', $dir . '/list' ); // phpcs:ignore WordPress
	}

	/**
	 * What keep() has written down.
	 *
	 * @param array $open Update.
	 * @return array files, folders. Both empty = nothing.
	 */
	private static function kept( $open ) {
		$file = self::room( $open ) . '/list';
		$list = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions
		return ( is_array( $list ) ? $list : array() ) + array( 'files' => array(), 'folders' => array() );
	}

	/**
	 * The folders with styles, scripts and fonts go out of the way, so that WP Rocket cannot empty them. The saved pages still need them.
	 *
	 * @param array $open Update.
	 * @return bool
	 */
	private static function aside( $open ) {
		foreach ( self::kept( $open )['folders'] as $one ) {
			if ( is_dir( $one ) && ! file_exists( $one . self::KEPT ) && ! @rename( $one, $one . self::KEPT ) ) { // phpcs:ignore WordPress
				return false;
			}
		}
		return true;
	}

	/**
	 * They come back. What WP Rocket has made there meanwhile goes: the website was closed, so nobody needs it. Can be done again.
	 *
	 * @param array $open Update.
	 * @return bool
	 */
	private static function folders( $open ) {
		$ok = true;
		foreach ( self::kept( $open )['folders'] as $one ) {
			if ( ! is_dir( $one . self::KEPT ) ) {
				continue;
			}
			is_dir( $one ) && GuardNgin_Pack::clear( $one );
			$ok = @rename( $one . self::KEPT, $one ) && $ok; // phpcs:ignore WordPress
		}
		return $ok;
	}

	/**
	 * The way back: the folders, and the files outside of the folder of WP Rocket. Its settings are in the copy of the database. Can be done
	 * again when it was killed.
	 *
	 * @param array $open Update.
	 * @return bool
	 */
	public static function back( $open ) {
		if ( ! isset( $open['name'] ) || self::FILE !== $open['name'] ) {
			return true;
		}
		$ok = self::folders( $open );
		foreach ( self::kept( $open )['files'] as $file => $x ) {
			if ( is_file( $file ) && md5_file( $file ) === $x[1] ) {
				continue;
			}
			$copy = self::room( $open ) . '/' . $x[0];
			$mode = is_file( $file ) ? fileperms( $file ) & 0777 : 0644;
			// phpcs:disable WordPress
			$one = @copy( $copy, $file . self::KEPT ) && md5_file( $file . self::KEPT ) === $x[1] && @chmod( $file . self::KEPT, $mode ) && @rename( $file . self::KEPT, $file );
			$one || @unlink( $file . self::KEPT );
			// phpcs:enable
			$one && '.php' === substr( $file, -4 ) && function_exists( 'opcache_invalidate' ) && @opcache_invalidate( $file, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a hosting company can forbid it.
			$ok = $one && $ok;
		}
		return $ok;
	}

	/**
	 * The new version stays. Its pages are made new from now on, at any time of the day: a page needs as long as for one visitor.
	 *
	 * @param int $from Older copies are from the version before.
	 */
	public static function begin( $from ) {
		update_option( self::OPTION, array( 'from' => $from, 'until' => time() + self::LAST, 'done' => 0, 'bad' => 0 ), false );
		self::again( MINUTE_IN_SECONDS );
	}

	/**
	 * What is kept about this work.
	 *
	 * @return array|null Null = there is none.
	 */
	public static function now() {
		$x = GuardNgin_Lock::fresh( self::OPTION, null );
		return is_array( $x ) && isset( $x['from'], $x['until'], $x['done'], $x['bad'] ) ? $x : null;
	}

	/**
	 * The timer.
	 */
	public static function run() {
		$x = self::now();
		if ( ! $x || $x['until'] < time() || ! defined( 'WP_ROCKET_CACHE_PATH' ) ) {
			self::end();
			return;
		}
		$lock = GuardNgin_Lock::take();
		// Planned before the work: when PHP is killed, it still goes on.
		self::again( $lock ? 4 * MINUTE_IN_SECONDS : 2 * MINUTE_IN_SECONDS );
		if ( ! $lock ) {
			return;
		}
		if ( ! GuardNgin_Pace::settle() ) { // join 1517: the website still rests from the last question.
			self::again( self::AGAIN );
			GuardNgin_Lock::give( $lock );
			return;
		}
		$wait = 2 * MINUTE_IN_SECONDS;
		if ( ! GuardNgin_Update::job() && ! GuardNgin_Guard::read( 'open' ) ) { // An update looks at the pages: not at the same time.
			GuardNgin_Job::clock();
			$wait = GuardNgin_Events::own( array( __CLASS__, 'work' ), 'saved pages after an update of WP Rocket' );
			GuardNgin_Job::clock( null );
		}
		GuardNgin_Lock::give( $lock );
		$wait ? self::again( $wait ) : self::end();
	}

	/**
	 * One piece: some pages, one after the other.
	 *
	 * @return int Seconds until it goes on. 0 = nothing is left, or it does not work here.
	 */
	public static function work() {
		$x = self::now();
		if ( ! $x ) {
			return 0;
		}
		$r = self::home();
		foreach ( $r ? self::old( $x['from'], self::PAGES ) : array() as $n => $page ) {
			$time = microtime( true );
			$r    = self::renew( $page ) && ( ( $n + 1 ) % self::LOOK || self::home() );
			if ( ! $r ) {
				break;
			}
			++$x['done'];
			$x['bad'] = 0;
			update_option( self::OPTION, $x, false );
			if ( ! GuardNgin_Job::more() ) {
				return self::AGAIN;
			}
			// The server gets as much time for its visitors as the page has needed.
			usleep( (int) ( 1000000 * min( 3, microtime( true ) - $time ) ) );
		}
		if ( ! $r ) {
			// The website breaks off. The old copies are still there, and they work.
			++$x['bad'];
			update_option( self::OPTION, $x, false );
			return $x['bad'] < self::TRIES ? self::LATER : 0;
		}
		return self::old( $x['from'], 1 ) ? self::AGAIN : 0;
	}

	/**
	 * Does the home page open, past the saved copy?
	 *
	 * @return bool
	 */
	private static function home() {
		return GuardNgin_Update_Pages::usable( 'home', GuardNgin_Update_Pages::look( 'home', home_url( '/' ) ) );
	}

	/**
	 * Saved pages from the version before, the home page first, then the ones with the shortest address.
	 *
	 * @param int $from Older ones.
	 * @param int $most Not more than this.
	 * @return array Each with url and files.
	 */
	public static function old( $from, $most ) {
		$home = wp_parse_url( home_url( '/' ) );
		$host = isset( $home['host'] ) ? strtolower( $home['host'] ) : '';
		$host = apply_filters( 'rocket_url_no_dots', false ) ? str_replace( '.', '_', $host ) : $host; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- filter of WP Rocket.
		$root = defined( 'WP_ROCKET_CACHE_PATH' ) ? rtrim( WP_ROCKET_CACHE_PATH, '/' ) . '/' . $host . rtrim( isset( $home['path'] ) ? $home['path'] : '', '/' ) : '';
		$out  = array();
		// Level by level. Addresses with a question mark are in folders that begin with "#": WP Rocket makes them new by itself later.
		for ( $level = '' !== $host && is_dir( $root ) ? array( '' ) : array(); $level && count( $out ) < $most; $level = $next ) {
			$next = array();
			foreach ( $level as $in ) {
				$files = array();
				foreach ( (array) @scandir( $root . $in ) as $name ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- it can be gone in this moment.
					$file = $root . $in . '/' . $name;
					if ( '.' === substr( (string) $name, 0, 1 ) || '' === (string) $name || '#' === $name[0] || is_link( $file ) ) {
						continue;
					}
					if ( is_dir( $file ) ) {
						$next[] = $in . '/' . $name;
						continue;
					}
					$name = self::heal( $root . $in . '/', $name );
					if ( preg_match( '~^index[\w-]*\.html(?:_gzip)?$~D', $name ) && (int) @filemtime( $root . $in . '/' . $name ) < $from ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
						$files[] = $root . $in . '/' . $name;
					}
				}
				if ( $files && count( $out ) < $most ) {
					// The name of a folder can have letters that an address may not have.
					$path  = preg_replace_callback(
						'~[^\x21-\x7e]~',
						static function ( $m ) {
							return rawurlencode( $m[0] );
						},
						$in
					);
					$out[] = array( 'url' => '' === $in ? home_url( '/' ) : home_url( user_trailingslashit( $path ) ), 'files' => $files );
				}
			}
		}
		return $out;
	}

	/**
	 * PHP was killed while this page was made new: the copy of before comes back, or it goes when a new one is there.
	 *
	 * @param string $dir  Folder, with a slash at the end.
	 * @param string $name File.
	 * @return string Name of the file now. Empty = it is gone.
	 */
	private static function heal( $dir, $name ) {
		if ( substr( $name, -strlen( self::KEPT ) ) !== self::KEPT ) {
			return $name;
		}
		$real = substr( $name, 0, -strlen( self::KEPT ) );
		if ( is_file( $dir . $real ) ) {
			@unlink( $dir . $name ); // phpcs:ignore WordPress
			return '';
		}
		return @rename( $dir . $name, $dir . $real ) ? $real : ''; // phpcs:ignore WordPress
	}

	/**
	 * Make one page new. When the website does not answer, its old copy comes back.
	 *
	 * @param array $page From old().
	 * @return bool
	 */
	private static function renew( $page ) {
		$for = array();
		GuardNgin_Pace::rest();
		foreach ( $page['files'] as $file ) {
			$for[ false === strpos( basename( $file ), '-mobile' ) ? 'desk' : 'phone' ] = true;
			@rename( $file, $file . self::KEPT ); // phpcs:ignore WordPress
		}
		GuardNgin_Window::step( 'page-aside' );
		$ok = true;
		GuardNgin_Pace::closed( true ); // join 1517: no rest while the saved page is away. It comes before and after.
		foreach ( array_keys( $for ) as $who ) {
			$args = array( 'timeout' => GuardNgin_Job::cap( GuardNgin_Update_Pages::WAIT ), 'sslverify' => apply_filters( 'https_local_ssl_verify', false, $page['url'] ) ) + ( 'phone' === $who ? array( 'user-agent' => GuardNgin_Update_Pages::PHONE ) : array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- filter of WordPress.
			$r    = $ok ? GuardNgin_Tools::get( $page['url'], $args ) : array( 'code' => 0 );
			$ok   = $ok && $r['code'] && $r['code'] < 500;
		}
		GuardNgin_Pace::closed( false );
		GuardNgin_Window::step( 'page-made' );
		foreach ( $page['files'] as $file ) {
			if ( is_file( $file . self::KEPT ) ) {
				// phpcs:ignore WordPress
				$ok || is_file( $file ) ? @unlink( $file . self::KEPT ) : @rename( $file . self::KEPT, $file );
			}
		}
		return $ok;
	}

	/**
	 * Plan the next piece.
	 *
	 * @param int $seconds From now.
	 */
	private static function again( $seconds ) {
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( time() + $seconds, self::HOOK );
	}

	/** It is over. */
	private static function end() {
		wp_clear_scheduled_hook( self::HOOK );
		delete_option( self::OPTION );
	}

	/**
	 * For wp-admin, while it runs.
	 *
	 * @return array Points.
	 */
	public static function points() {
		$x = self::now();
		if ( ! $x || ! wp_next_scheduled( self::HOOK ) ) {
			return array();
		}
		return array( GuardNgin_Tools::item( 'updates-pages', 'info', 'GuardNgin makes the saved pages of WP Rocket new, one by one', 'WP Rocket was updated. All pages at once would be too much for the server, so there is a pause after each one. Done so far: ' . $x['done'] . '. Visitors see the copies of before until then.' ) + array( 'who' => 'team' ) );
	}
}
