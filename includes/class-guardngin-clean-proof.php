<?php
/**
 * What did a removed plugin leave, and does anybody still use it? This class only looks.
 *
 * Nobody uses it when the plugin and its family are not installed, and no file of any plugin, theme, loader file or of the
 * public folder names it, no code in the database either, and no page has one of its short codes. What could not be read is
 * never "nobody".
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-text.php';
require_once __DIR__ . '/class-guardngin-return.php'; // lane back.

/**
 * Class GuardNgin_Clean_Proof
 */
class GuardNgin_Clean_Proof {

	/** Files of ManageWP, while it is installed. */
	const WORKER = 'worker/init.php';
	const LOADER = '0-worker.php';

	/**
	 * The point of before about tables. Who ignores it has decided to keep them. lane rests-self: not the one about folders, house-leftovers. It
	 * had no other button, so "Ignore" was the only way to get rid of a point that nobody here could solve.
	 */
	const OLD_POINTS = array( 'tables' => 'house-old-tables' );

	/** Largest file of code that is read. */
	const FILE = 10 * MB_IN_BYTES;

	/** lane deletions-safe: from larger code comments are not taken out, because that needs a hundred times its size. */
	const BARE = 400 * KB_IN_BYTES;

	/** lane deletions-safe: largest style or script that is read. */
	const SHOWN = 2 * MB_IN_BYTES;

	/** Endings of code, and of files without PHP. With another ending, such as .module or .class, it is code when there is PHP in it. */
	const PHP  = 'php\d?|phtml|inc';
	const DATA = 'js|mjs|cjs|ts|tsx|jsx|vue|css|scss|sass|less|map|json|lock|ya?ml|xml|xsd|xsl|svg|png|jpe?g|gif|webp|avif|ico|bmp|psd|woff2?|ttf|otf|eot|po|pot|mo|txt|md|markdown|rst|csv|pdf|zip|gz|tgz|tar|br|mp[34]|m4a|ogg|wav|webm|mov|wasm|mmdb|dat|bin|sql|crt|pem|key|log';

	/** Plugins and themes that keep code in the database, in a form that GuardNgin does not know. */
	const CODE = array( 'insert-php', 'php-everywhere', 'wpcodebox', 'wpcodebox2', 'advanced-scripts', 'scripts-organizer', 'oxygen', 'breakdance', 'post-snippets', 'my-custom-functions', 'php-code-widget' );

	/** Names of tables and settings, for some moments. @var array */
	private static $names = array();

	/** Look into the database again. */
	public static function forget() {
		self::$names = array();
	}

	/**
	 * Folders and files of plugins that are here, also of those that are switched off or wait in mu-plugins.
	 *
	 * @return array|null Names in small letters. Null = nobody can look.
	 */
	private static function plugins() {
		if ( GuardNgin_Sight::dark( WP_PLUGIN_DIR ) || GuardNgin_Sight::dark( WPMU_PLUGIN_DIR ) ) {
			return null;
		}
		$on  = array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
		$all = array_merge( GuardNgin_Sight::names( WP_PLUGIN_DIR ), GuardNgin_Sight::names( WPMU_PLUGIN_DIR ), array_map( 'dirname', $on ) );
		return array_map( 'strtolower', $all );
	}

	/**
	 * Is a plugin of the list gone, with its whole family?
	 *
	 * @param string $slug Name in the list.
	 * @return bool|null Null = nobody can look.
	 */
	public static function gone( $slug ) {
		$all = self::plugins();
		if ( ! GuardNgin_Clean_List::ready( $slug ) || ( 'aios' === $slug && GuardNgin_Return::holds( $slug ) ) ) { // lane back: it comes back, with its settings.
			return false;
		}
		foreach ( null === $all ? array() : $all as $name ) {
			foreach ( GuardNgin_Clean_List::one( $slug )['by'] as $by ) {
				if ( false !== strpos( $name, $by ) ) {
					return false;
				}
			}
		}
		return null === $all ? null : true;
	}

	/**
	 * lane rests-self. From when on may what a plugin left go by itself? Somebody can delete a plugin and install it again a moment later, so it
	 * rests for a day. That day is over when nothing was put into the folder of the plugins or taken out of it for so long.
	 *
	 * @param int $since Since when it is gone, see GuardNgin_Clean::since(). Tables and folders wait longer, see GuardNgin_Clean::late().
	 * @return int Time. 0 = now.
	 */
	public static function rest( $since ) {
		$from  = $since + DAY_IN_SECONDS;
		$last  = $from > time() ? (int) GuardNgin_Sight::ask( 'filemtime', WP_PLUGIN_DIR ) : 0;
		return $from > time() && ( ! $last || $last > time() - DAY_IN_SECONDS ) ? $from : 0;
	}

	/**
	 * What is there of a plugin?
	 *
	 * @param string $slug  Name in the list.
	 * @param bool   $whole Lane 156: the plugin itself is still here and goes too, so its timed jobs can be at work.
	 * @return array|null tables (names), options (name => bytes), jobs (names), folders (paths in wp-content). Null = the
	 *                    database did not answer.
	 */
	public static function found( $slug, $whole = false ) {
		global $wpdb;
		$p   = GuardNgin_Clean_List::one( $slug );
		$out = array( 'tables' => array(), 'options' => array(), 'jobs' => array(), 'folders' => array() );
		$key = $wpdb->prefix;
		if ( ! isset( self::$names[ $key ] ) || microtime( true ) - self::$names[ $key ][0] > 2 ) {
			$tables        = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
			$bad           = $wpdb->last_error;
			$options       = $wpdb->get_results( "SELECT option_name AS n, OCTET_LENGTH( option_value ) AS size FROM $wpdb->options", ARRAY_A );
			self::$names[ $key ] = array( microtime( true ), $bad || $wpdb->last_error || ! $options ? null : $tables, $options );
		}
		if ( null === self::$names[ $key ][1] ) {
			return null;
		}
		foreach ( self::$names[ $key ][1] as $table ) {
			if ( 0 === strpos( $table, $wpdb->prefix ) && GuardNgin_Clean_List::fits( $p['tables'], substr( $table, strlen( $wpdb->prefix ) ), true ) ) {
				$out['tables'][] = $table;
			}
		}
		foreach ( self::$names[ $key ][2] as $o ) {
			$bare = preg_replace( '~^_(?:site_)?transient_(?:timeout_)?~', '', $o['n'] );
			if ( GuardNgin_Clean_List::fits( $p['options'], $bare ) && 0 !== strpos( $o['n'], 'guardngin' ) ) {
				$out['options'][ $o['n'] ] = (int) $o['size'];
			}
		}
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( array_keys( (array) $hooks ) as $hook ) {
				// A job with a function belongs to somebody who is here. Only ManageWP is asked about while it is here.
				if ( GuardNgin_Clean_List::fits( $p['jobs'], (string) $hook ) && ( $whole || GuardNgin_Clean_List::WORKER === $slug || ! has_action( $hook ) ) ) {
					$out['jobs'][ $hook ] = $hook;
				}
			}
		}
		$out['jobs'] = array_values( $out['jobs'] );
		// lane rests-self: a folder of ManageWP that is too large for a copy would hold back the plugin itself. It goes when that one is gone.
		foreach ( GuardNgin_Clean_List::WORKER === $slug && GuardNgin_Sight::is_file( WP_PLUGIN_DIR . '/' . self::WORKER ) ? array() : array_keys( $p['folders'] ) as $path ) {
			// Folders belong to all websites of a network. Only the first one looks after them.
			if ( is_main_site() && ( GuardNgin_Sight::is_dir( WP_CONTENT_DIR . '/' . $path ) || GuardNgin_Sight::is_file( WP_CONTENT_DIR . '/' . $path ) ) ) { // lane cache-only: some leave a single file.
				$out['folders'][] = $path;
			}
		}
		return $out;
	}

	/**
	 * Has a person decided to keep this?
	 *
	 * @param string $slug Name in the list.
	 * @param string $what tables, folders, or empty for all of it.
	 * @return bool
	 */
	public static function kept( $slug, $what = '' ) {
		$ignored = (array) GuardNgin_Settings::get( 'ignored' );
		return in_array( 'house-gone-' . $slug, $ignored, true ) || ( isset( self::OLD_POINTS[ $what ] ) && in_array( self::OLD_POINTS[ $what ], $ignored, true ) );
	}

	/** What stops everything before the first look. */
	const UNKNOWN = 'GuardNgin has not looked for signs of a break-in yet, or not for days.';

	/**
	 * Is there an open sign of a break-in? Then nothing is cleaned, because it can be a proof.
	 *
	 * @param bool $all_of_them Lane 156: also one in BESIDE. For old enquiries.
	 * @return string What stops it. Empty = nothing.
	 */
	public static function alarm( $all_of_them = false ) {
		if ( GuardNgin_Calm::value( GuardNgin_Calm::APPS ) ) { // join 1.7.0
			return 'Somebody pressed "I think this website was hacked" under GuardNgin > Emergency. Until registration and application passwords are open again there, GuardNgin deletes nothing, because it can be a proof.';
		}
		$all = GuardNgin_Results::results();
		if ( empty( $all['hacked']['items'] ) || $all['hacked']['time'] < time() - 9 * DAY_IN_SECONDS ) {
			return self::UNKNOWN;
		}
		$sign = self::sign( $all_of_them );
		// lane 155: it says which one.
		return $sign ? 'There is an open sign of a break-in: "' . rtrim( GuardNgin_Words::look( $sign['id'], $sign['title'], isset( $sign['detail'] ) ? $sign['detail'] : '' )['text'], '. ' ) . '". Until somebody has answered it, GuardNgin deletes nothing, because it can be a proof.' : '';
	}

	/**
	 * Lane 156. Signs of a break-in that do not hold back plugins, themes and what they left. Every other sign does.
	 *
	 * security-php-opened: an old settings file of PHP, such as a php.ini in wp-content. It can stay open for months, because only the hosting
	 * company can say who made it. Everything goes with a copy, so no proof gets lost. A plugin or a theme with such a file in its own folder
	 * stays, see GuardNgin_Goes_Use::opened(). In the folders that a plugin left only files with known names go, and this is none of them.
	 * Old enquiries still wait for this sign too. And it holds back everything when GuardNgin has deleted such a file before, see
	 * GuardNgin_Old_Ini: then this one is new, and somebody can be here now.
	 */
	const BESIDE = array( 'security-php-opened' );

	/**
	 * lane 155. The open sign of a break-in that stops the cleaning.
	 *
	 * @param bool $all_of_them Also one in BESIDE.
	 * @return array|null Item.
	 */
	public static function sign( $all_of_them = false ) {
		$all_of_them = $all_of_them || get_option( GuardNgin_Old_Ini::OPTION );
		$ignored = GuardNgin_Results::ignored();
		foreach ( GuardNgin_Results::results() as $r ) {
			foreach ( isset( $r['items'] ) ? $r['items'] : array() as $i ) {
				if ( GuardNgin_Results::is_sign( $i ) && ! in_array( $i['id'], $ignored, true ) && ( $all_of_them || ! in_array( $i['id'], self::BESIDE, true ) ) ) {
					return $i;
				}
			}
		}
		return null;
	}

	// ---------------------------------------------------------------- The search.

	/**
	 * Start a search.
	 *
	 * @param array $slugs Name in the list => what found() gave. Lane 156: with "whole", when the plugin or theme itself goes, see
	 *                     GuardNgin_Goes_Use::find().
	 * @return array Its place, for search().
	 */
	public static function begin( $slugs ) {
		$find   = array();
		$used   = array();
		$unread = '';
		foreach ( $slugs as $slug => $has ) {
			$p    = GuardNgin_Clean_List::one( $slug );
			$gone = GuardNgin_Cache_Only::handed( $slug ); // lane cache-only: it goes with a copy.
			if ( self::cache_undo( $p['by'] ) && ! $gone ) {
				$used[ $slug ] = array( 'GuardNgin itself, because Undo can still bring this cache plugin back' => 1 );
			}
			if ( GuardNgin_Clean_Moved::is( $slug ) ) {
				// Whoever names an old enquiry in any way may still work with it.
				$find[ $slug ] = array( 'signs' => $p['signs'], 'rules' => array( '~(?<![A-Za-z0-9])(?:' . implode( '|', $p['signs'] ) . ')~i' ) );
				continue;
			}
			$prefix = strlen( $GLOBALS['wpdb']->prefix );
			$names  = array_merge( $has['jobs'], preg_replace( '~^_(?:site_)?transient_(?:timeout_)?~', '', array_keys( $has['options'] ) ) );
			foreach ( $has['tables'] as $table ) {
				$names[] = substr( $table, $prefix );
			}
			$quote = static function ( $list ) {
				return implode( '|', array_map( static function ( $n ) {
					return preg_quote( $n, '~' );
				}, $list ) );
			};
			$rules = array();
			foreach ( array_chunk( array_values( array_unique( $names ) ), 300 ) as $part ) {
				$rules[] = '~(?<![A-Za-z0-9])(?:' . $quote( $part ) . ')(?![A-Za-z0-9_])~i';
			}
			foreach ( $has['folders'] as $path ) {
				// autoptimize/autoptimize.php is the plugin, not its folder.
				$rules[] = '~(?:' . ( $gone ? '/' : '' ) . preg_quote( $path, '~' ) . '|/' . preg_quote( basename( $path ), '~' ) . ')(?![A-Za-z0-9_-]|\.php)~';
			}
			// lane 156
			$whole = isset( $has['whole'] ) ? GuardNgin_Goes_Use::find( $has['whole'] ) : null;
			if ( $whole ) {
				$unread        = '' === $unread ? $whole['dark'] : $unread;
				$used[ $slug ] = ( isset( $used[ $slug ] ) ? $used[ $slug ] : array() ) + array_fill_keys( $whole['used'], 1 );
				$used          = array_filter( $used );
			}
			if ( ! $p['signs'] ) {
				$find[ $slug ] = array( 'signs' => array(), 'rules' => array(), 'whole' => $whole );
				continue;
			}
			// A name that is built from pieces: 'sign_' . $x, "sign_{$x}", LIKE 'sign_%'.
			$rules[] = '~[\'"`][\w\s.{}$>\\\\-]{0,60}(?:' . $quote( $p['signs'] ) . ')[\w.\\\\-]*(?:[\'"]\s*\.\s*[$\w(\\\\]|\{?\$|\\\\?%)~';
			$find[ $slug ] = array( 'signs' => $p['signs'], 'rules' => $rules, 'gone' => $gone, 'own' => array_map( array( __CLASS__, 'at' ), $has['folders'] ) ) + ( $whole ? array( 'whole' => $whole ) : array() );
		}
		return array( 'find' => $find, 'used' => $used, 'unread' => $unread, 'root' => -1, 'at' => '', 'ask' => array_keys( $find ) );
	}

	/**
	 * Can Undo of the change to WP Rocket still bring this plugin back? Then it needs what the plugin left.
	 *
	 * @param string[] $by Parts of the names of its folders.
	 * @return bool
	 */
	private static function cache_undo( $by ) {
		$old = GuardNgin_Cache_Swap::note(); // join 160: only what GuardNgin wrote itself.
		foreach ( isset( $old['old'] ) ? (array) $old['old'] : array() as $file ) {
			foreach ( $by as $part ) {
				if ( false !== stripos( (string) $file, $part ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Go on with a search. It stops when the time of this request is up.
	 *
	 * @param array $s    Place, see begin().
	 * @param array $skip Paths that are not looked at: ManageWP itself, when it is the one that goes.
	 * @return bool Is it at its end? Then used (plugin of the list => who names it) and unread (why nobody can say it) are right.
	 */
	public static function search( &$s, $skip = array() ) {
		$look = static function ( $f ) use ( &$s, $skip ) {
			self::file( $s, $f->getPathname(), $skip );
		};
		if ( -1 === $s['root'] ) {
			$files = array_merge( GuardNgin_Sight::glob( WP_CONTENT_DIR . '/*.php' ), GuardNgin_Sight::glob( ABSPATH . '*.php' ), array( ABSPATH . '.htaccess', ABSPATH . '.user.ini', ABSPATH . 'php.ini' ) );
			if ( ! GuardNgin_Sight::is_file( ABSPATH . 'wp-config.php' ) ) {
				$files[] = dirname( ABSPATH ) . '/wp-config.php';
			}
			foreach ( array_filter( $files, array( 'GuardNgin_Sight', 'is_file' ) ) as $file ) {
				self::file( $s, $file, $skip, true );
			}
			self::database( $s );
			$s['root'] = 0;
		}
		while ( $s['ask'] && '' === $s['unread'] ) {
			self::pages( $s, array_shift( $s['ask'] ) );
			if ( ! GuardNgin_Job::more() ) {
				return false;
			}
		}
		$themes = isset( $GLOBALS['wp_theme_directories'] ) ? (array) $GLOBALS['wp_theme_directories'] : array();
		$roots  = array_values( array_unique( array_merge( array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, WP_CONTENT_DIR . '/themes' ), $themes ) ) );
		while ( isset( $roots[ $s['root'] ] ) && '' === $s['unread'] ) {
			$dir = $roots[ $s['root'] ];
			if ( GuardNgin_Sight::dark( $dir ) ) {
				$s['unread'] = GuardNgin_Tools::short( $dir );
			} elseif ( ! GuardNgin_Tools::walk( $dir, $look, $s['at'] ) ) {
				return '' !== $s['unread'];
			}
			$s['at'] = '';
			++$s['root'];
		}
		return true;
	}

	/**
	 * Read one file.
	 *
	 * @param array  $s    Place.
	 * @param string $path File or folder.
	 * @param array  $skip See search().
	 * @param bool   $any  Read it whatever its name is.
	 */
	private static function file( &$s, $path, $skip, $any = false ) {
		if ( '' !== $s['unread'] ) {
			return;
		}
		$path = wp_normalize_path( $path );
		foreach ( array_merge( array( untrailingslashit( GUARDNGIN_DIR ) ), $skip ) as $own ) {
			if ( 0 === strpos( $path . '/', wp_normalize_path( $own ) . '/' ) ) {
				return; // Our own list names everything.
			}
		}
		if ( GuardNgin_Sight::is_dir( $path ) ) {
			// walk() goes into no link, and into no folder that it cannot read.
			$real = GuardNgin_Sight::ask( 'is_link', $path ) ? (string) GuardNgin_Sight::ask( 'realpath', $path ) : '';
			if ( $real && wp_normalize_path( $real ) === wp_normalize_path( (string) GuardNgin_Sight::ask( 'realpath', GUARDNGIN_DIR ) ) ) {
				return;
			}
			$s['unread'] = $real || ! GuardNgin_Sight::readable( $path ) ? GuardNgin_Tools::short( $path ) : '';
			return;
		}
		$code = $any || preg_match( '~\.(?:' . self::PHP . ')$~i', $path );
		if ( ! $code && preg_match( '~\.(?:css|js|json)$~i', $path ) ) {
			self::shown( $s, $path );
			return;
		}
		if ( ! $code && preg_match( '~\.(?:' . self::DATA . ')$~i', $path ) ) {
			return;
		}
		$size = GuardNgin_Sight::ask( 'filesize', $path );
		if ( ! GuardNgin_Sight::readable( $path ) || null === $size || $size > self::FILE ) {
			// PHP cannot load what it cannot read, and code is never so large. Only a file that says it is code counts here.
			$s['unread'] = $code ? GuardNgin_Tools::short( $path ) : '';
			return;
		}
		$text = GuardNgin_Sight::text( $path );
		if ( ! $code && ! preg_match( '~<\?(?:php\b|=)~i', $text ) ) {
			return;
		}
		$who = GuardNgin_Tools::short( $path );
		foreach ( array( WP_PLUGIN_DIR => 'the plugin ', WP_CONTENT_DIR . '/themes' => 'the theme ' ) as $dir => $word ) {
			if ( 0 === strpos( $path, wp_normalize_path( $dir ) . '/' ) ) {
				$who = $word . strtok( substr( $path, strlen( wp_normalize_path( $dir ) ) + 1 ), '/' );
			}
		}
		self::text( $s, $text, $who );
	}

	/**
	 * lane deletions-safe: does a style, a script or a list of the active theme or of mu-plugins show a picture or a font out of the folder
	 * that goes? Only an address into the folder counts. A very large file is a bundle of a build, and is not read.
	 *
	 * @param array  $s    Place.
	 * @param string $path File.
	 */
	private static function shown( &$s, $path ) {
		$find = array_filter( $s['find'], static function ( $f ) {
			return ! empty( $f['whole']['shown'] );
		} );
		$who  = '';
		foreach ( $find ? array( get_stylesheet(), get_template() ) : array() as $name ) {
			foreach ( array_merge( array( WP_CONTENT_DIR . '/themes' ), isset( $GLOBALS['wp_theme_directories'] ) ? (array) $GLOBALS['wp_theme_directories'] : array() ) as $dir ) {
				$who = 0 === strpos( $path, wp_normalize_path( $dir . '/' . $name ) . '/' ) ? 'the theme ' . $name : $who;
			}
		}
		$who = $find && 0 === strpos( $path, wp_normalize_path( WPMU_PLUGIN_DIR ) . '/' ) ? GuardNgin_Tools::short( $path ) : $who;
		if ( '' === $who || (int) GuardNgin_Sight::ask( 'filesize', $path ) > self::SHOWN ) {
			return;
		}
		if ( ! GuardNgin_Sight::readable( $path ) ) {
			$s['unread'] = GuardNgin_Tools::short( $path );
			return;
		}
		$text = self::no_page( GuardNgin_Sight::text( $path ) );
		foreach ( $find as $slug => $f ) {
			$is = self::matches( $f['whole']['shown'], $text );
			if ( null === $is ) {
				$s['unread'] = $who;
				return;
			}
			if ( $is ) {
				$s['used'][ $slug ][ $who ] = 1;
			}
		}
	}

	/**
	 * lane cache-only: the address of its page at wordpress.org is no file here. Divi names Speed Optimizer so.
	 *
	 * @param string $text Code.
	 * @return string
	 */
	private static function no_page( $text ) {
		return (string) preg_replace( '~\bwordpress\.org/(?:[a-z-]+/)?(?:plugins|themes)/[\w-]+/?~i', '', $text );
	}

	/**
	 * Does a text name something?
	 *
	 * @param array  $s    Place.
	 * @param string $text Code.
	 * @param string $who  Whose code.
	 */
	private static function text( &$s, $text, $who ) {
		foreach ( $s['find'] as $slug => $f ) {
			if ( isset( $f['own'] ) && in_array( $who, $f['own'], true ) ) {
				continue; // lane cache-only: one file that the plugin itself has left in wp-content. It names the folder of the plugin too.
			}
			if ( isset( $f['whole'] ) && ! self::folder( $s, $text, $who, $slug ) ) {
				return; // lane 156
			}
			$only = isset( GuardNgin_Clean_List::MENTIONS[ $slug ] ) ? GuardNgin_Clean_List::MENTIONS[ $slug ] : array();
			if ( isset( $s['used'][ $slug ][ $who ] ) || ( 0 === strpos( $who, 'the plugin ' ) && in_array( substr( $who, 11 ), $only, true ) ) ) {
				continue;
			}
			if ( ! empty( $f['gone'] ) && 0 === strpos( $who, 'the ' ) ) {
				// lane cache-only: many plugins and themes name a cache plugin, to empty its cache or to keep out of its way. Divi, All-In-One
				// Security and WP Rocket itself do. It is off, WP Rocket has its place, and the pages were compared without it.
				continue;
			}
			$has = false;
			foreach ( $f['signs'] as $sign ) {
				$has = $has || false !== stripos( $text, $sign );
			}
			foreach ( $has ? $f['rules'] : array() as $rule ) {
				$is = preg_match( $rule, $text );
				if ( false === $is ) {
					$s['unread'] = $who;
					return;
				}
				if ( $is ) {
					$s['used'][ $slug ][ $who ] = 1;
					break;
				}
			}
		}
	}

	/** lane cache-only: a path in wp-content as file() names it. @param string $path Path. @return string */
	private static function at( $path ) {
		return GuardNgin_Tools::short( wp_normalize_path( WP_CONTENT_DIR . '/' . $path ) );
	}

	/**
	 * Lane 156: does a text need a file in the folder that goes? Who is asked decides how much counts, see GuardNgin_Goes_Use::find().
	 *
	 * @param array  $s    Place.
	 * @param string $text Code.
	 * @param string $who  Whose code.
	 * @param string $slug Name.
	 * @return bool False: nobody can say it, and the search is over.
	 */
	private static function folder( &$s, $text, $who, $slug ) {
		$f    = $s['find'][ $slug ]['whole'];
		$has  = false;
		$text = self::no_page( $text );
		foreach ( $f['signs'] as $sign ) {
			$has = $has || false !== stripos( $text, $sign );
		}
		$part = 0 === strpos( $who, 'the plugin ' ) ? 'plugin' : ( 0 === strpos( $who, 'the theme ' ) ? 'theme' : 'any' );
		if ( ! $has || isset( $s['used'][ $slug ][ $who ] ) ) {
			return true;
		}
		// lane deletions-safe: first with the comments, because that is fast. Only what is also found without them counts.
		$is = self::matches( $f[ $part ], $text );
		$is = $is && strlen( $text ) <= self::BARE ? self::matches( $f[ $part ], self::bare( $text, $who ) ) : $is;
		if ( null === $is ) {
			$s['unread'] = $who;
			return false;
		}
		if ( $is ) {
			$s['used'][ $slug ][ $who ] = 1;
		}
		return true;
	}

	/**
	 * lane deletions-safe: does one of these rules fit?
	 *
	 * @param array  $rules See GuardNgin_Goes_Use::find().
	 * @param string $text  Code.
	 * @return bool|null Null = nobody can say it.
	 */
	private static function matches( $rules, $text ) {
		foreach ( $rules as $rule ) {
			foreach ( (array) $rule as $one ) {
				$is = preg_match( $one, $text );
				if ( false === $is ) {
					return null;
				}
				if ( ! $is ) {
					continue 2;
				}
			}
			return true;
		}
		return false;
	}

	/**
	 * lane deletions-safe: code without its comments.
	 *
	 * @param string $text Code.
	 * @param string $who  Whose code.
	 * @return string The same text when PHP cannot say what a comment is.
	 */
	private static function bare( $text, $who ) {
		$add = false === strpos( $text, '<?' ) ? '<?php ' : '';
		if ( '' !== $add && 0 !== strpos( $who, 'a snippet ' ) ) {
			return (string) preg_replace( '~^[ \t]*[#;].*$~m', '', $text ); // .htaccess, php.ini.
		}
		if ( ! function_exists( 'token_get_all' ) ) {
			return $text;
		}
		$out = '';
		foreach ( token_get_all( $add . $text ) as $one ) {
			// PHP 7.4 takes an attribute for a comment, and there can be code behind it.
			$out .= is_array( $one ) ? ( in_array( $one[0], array( T_COMMENT, T_DOC_COMMENT ), true ) && 0 !== strpos( $one[1], '#[' ) ? ' ' : $one[1] ) : $one;
		}
		return $out;
	}

	/**
	 * Does a page, a widget or a module of a page builder still have a short code or a block of this plugin?
	 *
	 * @param array  $s    Place.
	 * @param string $slug Name in the list.
	 */
	private static function pages( &$s, $slug ) {
		global $wpdb;
		$p     = GuardNgin_Clean_List::one( $slug );
		$tags  = isset( $GLOBALS['shortcode_tags'] ) ? array_keys( (array) $GLOBALS['shortcode_tags'] ) : array();
		$marks = array();
		// lane 156: the plugin itself goes. When it is on, it is the one that answers its short codes. When it is off, nobody does, and a page
		// loses nothing. And a page can show a file out of its folder.
		$whole = isset( $s['find'][ $slug ]['whole'] ) ? $s['find'][ $slug ]['whole'] : null;
		if ( $whole ) {
			foreach ( array( '(its short code or block)' => $whole['marks'], '(a file of it)' => $whole['paths'] ) as $say => $list ) {
				'' === $s['unread'] && self::pages_with( $s, $slug, $p, array_values( array_unique( $list ) ), $say );
			}
			'' === $s['unread'] && self::pages_with( $s, $slug, $p, $whole['names'], '(its name)', 2 );
			return;
		}
		foreach ( $p['shows'] as $mark ) {
			// Another plugin answers this short code now, such as Rank Math those of Yoast SEO.
			$other = array_filter( $tags, static function ( $tag ) use ( $mark ) {
				return 0 === strpos( '[' . $tag . ' ', $mark );
			} );
			if ( ! $other ) {
				$marks[] = $mark;
			}
		}
		self::pages_with( $s, $slug, $p, $marks, '(its short code)' );
	}

	/**
	 * Look for these pieces of text in the pages, beside them, and in the settings.
	 *
	 * @param array    $s     Place.
	 * @param string   $slug  Name in the list.
	 * @param array    $p     Its entry.
	 * @param string[] $marks Pieces of text.
	 * @param string   $say   What they are, for a person.
	 * @param int      $from  2 = only in the settings.
	 */
	private static function pages_with( &$s, $slug, $p, $marks, $say, $from = 0 ) {
		global $wpdb;
		if ( ! $marks ) {
			return;
		}
		$marks = array_map( static function ( $mark ) use ( $wpdb ) {
			return '=' === $mark[0] ? $wpdb->esc_like( substr( $mark, 1 ) ) : '%' . $wpdb->esc_like( $mark ) . '%';
		}, $marks );
		$has = static function ( $field ) use ( $marks ) {
			return '( ' . implode( ' OR ', array_fill( 0, count( $marks ), "$field LIKE %s" ) ) . ' )';
		};
		$own  = array_map( static function ( $sign ) use ( $wpdb ) {
			return '%' . $wpdb->esc_like( $sign ) . '%';
		}, $p['signs'] );
		$live = "p.post_type <> 'revision' AND p.post_status NOT IN ( 'trash', 'auto-draft' )";
		// lane sitemap-page: pages that go with the plugin do not use it. In the question, because only 3 answers come back.
		$lets  = GuardNgin_Goes_Page::lets( $slug );
		$live .= $lets ? ' AND p.ID NOT IN ( ' . implode( ', ', $lets ) . ' )' : '';
		$ask  = array(
			$wpdb->prepare( "SELECT p.ID AS id, p.post_type AS type, p.post_title AS name FROM $wpdb->posts p WHERE $live AND " . $has( 'p.post_content' ) . ' LIMIT 3', ...$marks ), // phpcs:ignore WordPress.DB
			// A page builder keeps its text beside the page. What the plugin itself wrote there does not count.
			$wpdb->prepare( "SELECT p.ID AS id, p.post_type AS type, p.post_title AS name FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE $live AND " . $has( 'm.meta_value' ) . str_repeat( ' AND m.meta_key NOT LIKE %s', count( $own ) ) . ' LIMIT 3', ...array_merge( $marks, $own ) ), // phpcs:ignore WordPress.DB
			$wpdb->prepare( "SELECT 0 AS id, 'option' AS type, option_name AS name FROM $wpdb->options WHERE " . $has( 'option_value' ), ...$marks ), // phpcs:ignore WordPress.DB
		);
		foreach ( array_slice( $ask, $from ) as $sql ) {
			$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB
			if ( $wpdb->last_error || ! is_array( $rows ) ) {
				$s['unread'] = 'the pages in the database';
				return;
			}
			foreach ( $rows as $row ) {
				if ( 'option' === $row['type'] ) {
					if ( preg_match( '~^(?:_(?:site_)?transient_|guardngin)~', $row['name'] ) || GuardNgin_Clean_List::fits( $p['options'], $row['name'] ) || ( isset( $s['find'][ $slug ]['whole'] ) && preg_match( GuardNgin_Goes_Use::LISTS, $row['name'] ) ) ) { // lane 156: LISTS
						continue;
					}
					$who = ( 0 === strpos( $row['name'], 'widget_' ) ? 'a widget ' : 'the setting ' . $row['name'] . ' ' ) . $say;
				} else {
					// The title of another kind of entry can be the name of a person.
					$who = in_array( $row['type'], array( 'page', 'post' ), true ) ? 'the ' . $row['type'] . ' "' . GuardNgin_Text::short( wp_strip_all_tags( $row['name'] ) ) . '"' : 'the entry number ' . (int) $row['id'] . ' (' . $row['type'] . ')';
					$who .= ' ' . $say;
				}
				$s['used'][ $slug ][ $who ] = 1;
			}
		}
	}

	/**
	 * Code that a plugin for snippets keeps in the database.
	 *
	 * @param array $s Place.
	 */
	private static function database( &$s ) {
		global $wpdb;
		$on = array_map( 'dirname', array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() ) );
		foreach ( array_merge( $on, array( get_template(), get_stylesheet() ) ) as $name ) {
			if ( in_array( strtolower( $name ), self::CODE, true ) || 'bricks' === strtolower( $name ) ) {
				$s['unread'] = 'the code that ' . $name . ' keeps in the database';
				return;
			}
		}
		$ask = array();
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'snippets' ) ) ) ) {
			$ask[ 'a snippet of code in the database (table ' . $wpdb->prefix . 'snippets)' ] = "SELECT code FROM `{$wpdb->prefix}snippets`";
		}
		$ask['a snippet of code in the database (WPCode)'] = "SELECT post_content FROM $wpdb->posts WHERE post_type IN ('wpcode', 'wbcr-snippets') AND post_status <> 'trash'";
		foreach ( $ask as $who => $sql ) {
			$n = (int) $wpdb->get_var( preg_replace( '~^SELECT (\w+)~', 'SELECT SUM( OCTET_LENGTH( $1 ) )', $sql ) ); // phpcs:ignore WordPress.DB
			if ( $n > self::FILE || $wpdb->last_error ) {
				$s['unread'] = $who;
				return;
			}
			foreach ( $n ? $wpdb->get_col( $sql ) : array() as $code ) { // phpcs:ignore WordPress.DB
				self::text( $s, (string) $code, $who );
			}
		}
	}
}
