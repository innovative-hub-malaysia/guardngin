<?php
/**
 * What does not belong on a website goes by itself: file managers in wp-admin, plugins that are switched off, plugins that nobody
 * needs here, themes that nobody uses, and the old plugin Redirection after GuardNgin took its list over.
 *
 * This class only decides what may go, and when. The work is done by GuardNgin_Clean, the same way as for everything else that
 * GuardNgin deletes: copy, read the copy back, move aside, compare, test the website, delete, Undo for 30 days. Who still uses it is
 * looked at by GuardNgin_Goes_Use.
 *
 * Never: a security plugin, GuardNgin and what belongs to it, the backup plugin, the active theme, its parent, the newest default theme,
 * and nothing in a network of websites. What cannot go is said with its reason, and a person decides.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-clock.php';
require_once __DIR__ . '/class-guardngin-backup-known.php';
require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Goes
 */
class GuardNgin_Goes {

	/**
	 * Option: units = what is watched, see look(). bad = name => since when its clean-up does not work. from = when GuardNgin looked for the
	 * first time, 1 = it was here before that. wait = does something wait for a new backup? halt = the last one that was put back, see halted().
	 * rule = the RULE with which the units were noted.
	 */
	const WATCH = 'guardngin_goes';

	/** Option: name => when somebody decided to keep it. */
	const KEEP = 'guardngin_goes_keep';

	/** Start of the names of the fixes behind the buttons "Keep". */
	const FIX = 'goes-keep-';

	/** Start of the names of the points. */
	const ID = 'updates-goes-';

	/**
	 * So long something stays that was switched off, or put here, while GuardNgin was already there. Who looks for a fault switches plugins
	 * off for an hour, often all of them at once. What was off before that does not wait.
	 */
	const WAIT = DAY_IN_SECONDS;

	/** One more whenever begins() or GuardNgin_Goes_Use::folder() decides in another way, so that no old note holds a theme or a plugin back. */
	const RULE = 2;

	/** After so many days without a look nobody knows what was in between, and the time begins again. */
	const GAP = 4;

	/** A backup must be younger than this. */
	const FRESH = 8;

	/** lane whole: nobody knows yet whether the newest backup is good. No new one is needed for that, only the next check. */
	const COMPARES = 'GuardNgin still compares the newest backup with the files of the website';

	/** A point for each group: what it is => its name in the point and in the fix "Keep". */
	const GROUPS = array( 'manager' => 'managers', 'off' => 'plugins', 'unneeded' => 'unneeded', 'theme' => 'themes', /* lane security-switch */ 'security' => 'security', /* lane cache-only */ 'cache' => 'caches' );

	/**
	 * Plugins that are switched on and may go too, when no page uses them. Each one was read (2027-01-01): without it the website looks the
	 * same. The cache plugins of the list "better removed" are not here: GuardNgin changes those to WP Rocket in its own way.
	 */
	const UNNEEDED = array( 'disable-admin-notices', 'duplicate-page', 'wp-sitemap-page', 'http-headers', 'wp-optimize' );

	/** Security plugins. None of them goes, also not one that is switched off: a website is never without one. Only after GuardNgin has put All-In-One Security in its place, see GuardNgin_Security_Swap::handed(). */
	const SECURITY = array( 'all-in-one-wp-security-and-firewall', 'all-in-one-wp-security-and-firewall-premium', 'wordfence', 'wordfence-login-security', 'better-wp-security', 'ithemes-security-pro', 'sucuri-scanner', 'sg-security', 'wp-cerber', 'wp-simple-firewall', 'secupress', 'secupress-pro', 'bulletproof-security', 'defender-security', 'wp-defender', 'ninjafirewall', 'nfwplus', 'malcare-security', 'imunify-security', 'security-ninja', 'security-ninja-premium', 'security-malware-firewall', 'gotmls', 'hide-my-wp', 'anti-spam', 'jetpack-protect', 'really-simple-ssl', 'really-simple-ssl-pro', 'limit-login-attempts', 'limit-login-attempts-reloaded', 'loginizer', 'loginizer-security', 'wps-limit-login', 'wp-limit-login-attempts', 'login-lockdown' );

	/** The same for those that are not in the list, by their name. */
	const SOUNDS = '~security|firewall|malware|anti ?virus|brute ?force|limit login|login (?:attempt|limit|lock|protect|security)|lockdown|two[ -]?factor|\b2fa\b~i';

	/** Folders that GuardNgin needs itself, and ManageWP, which has its own point. */
	const OWN = array( 'updraftplus', 'worker' );

	/** What GuardNgin says before a reason. Cut off again where the reason stands in a list. */
	const NO = 'Nothing was deleted, because ';

	/** Only for the tests: the files there are so many seconds older than they are. Nobody can set that time of a file. @var int */
	public static $older = 0;

	// ---------------------------------------------------------------- Names.

	/**
	 * The name of a plugin or theme that is not in the list of GuardNgin_Clean_List. It is made from its folder, so it says the same on
	 * every day and for a plugin that is gone.
	 *
	 * @param string $kind   plugin or theme.
	 * @param string $folder Its folder, or the file of a plugin that is only one file.
	 * @return string
	 */
	public static function slug( $kind, $folder ) {
		$plain = trim( sanitize_key( str_replace( '.', '-', $folder ) ), '-' );
		return $kind . '-' . ( $plain === $folder && strlen( $plain ) <= 50 ? $plain : substr( $plain, 0, 40 ) . '-' . substr( hash( 'sha256', $folder ), 0, 6 ) );
	}

	/**
	 * Is this such a name?
	 *
	 * @param string $slug Name.
	 * @return bool
	 */
	public static function is( $slug ) {
		return 1 === preg_match( '~^(?:plugin|theme)-[a-z0-9_-]+$~D', $slug );
	}

	/**
	 * The entry for GuardNgin_Clean_List::one(). Nothing but the folder itself goes: what else belongs to such a plugin nobody knows.
	 *
	 * @param string $slug Name.
	 * @return array
	 */
	public static function one( $slug ) {
		$name  = '';
		$units = self::watch()['units'];
		if ( isset( $units[ $slug ]['name'] ) ) {
			$name = $units[ $slug ]['name'];
		} else {
			$jobs = get_option( GuardNgin_Clean::JOBS );
			foreach ( is_array( $jobs ) ? $jobs : array() as $job ) {
				$name = isset( $job['slug'], $job['name'] ) && $job['slug'] === $slug ? $job['name'] : $name;
			}
		}
		return array( 'name' => '' === $name ? substr( $slug, strpos( $slug, '-' ) + 1 ) : $name, 'by' => array(), 'signs' => array() );
	}

	/**
	 * Is this one that goes itself, and is it here? As long as GuardNgin does not have its list, Redirection is a plugin like every other
	 * one and has another name.
	 *
	 * @param string $slug Name.
	 * @return bool
	 */
	public static function here( $slug ) {
		if ( self::is( $slug ) ) {
			return true;
		}
		if ( self::is_held( $slug ) ) {
			return false; // lane security-switch, lane cache-only
		}
		$p = GuardNgin_Clean_List::one( $slug );
		foreach ( isset( $p['dirs'] ) && ( 'redirection' !== $slug || GuardNgin_Redirect_Move::since() ) ? $p['dirs'] : array() as $dir ) {
			if ( GuardNgin_Sight::is_dir( WP_PLUGIN_DIR . '/' . $dir ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is this a security plugin or a cache plugin that GuardNgin has not replaced?
	 *
	 * @param string $slug Name.
	 * @return bool
	 */
	private static function is_held( $slug ) {
		return ( isset( GuardNgin_Security_Swap::PLUGINS[ $slug ] ) && ! GuardNgin_Security_Swap::handed( $slug ) ) || ( isset( GuardNgin_Cache_Only::PLUGINS[ $slug ] ) && ! GuardNgin_Cache_Only::handed( $slug ) );
	}

	/**
	 * Is the plugin or theme itself the thing that goes, or went? Else a fix with this name is only about what a removed one left.
	 *
	 * @param string $slug Name.
	 * @return bool
	 */
	public static function whole( $slug ) {
		if ( self::here( $slug ) ) {
			return true;
		}
		$jobs = get_option( GuardNgin_Clean::JOBS );
		foreach ( is_array( $jobs ) ? $jobs : array() as $job ) {
			if ( isset( $job['slug'] ) && $job['slug'] === $slug && ! empty( $job['whole'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The fixes: one for each plugin and theme that is watched or has a copy, and the buttons "Keep".
	 *
	 * @return array Fix => title, auto, undo, night.
	 */
	public static function fixes() {
		$units = self::watch()['units'];
		$jobs  = get_option( GuardNgin_Clean::JOBS );
		$slugs = array_keys( $units );
		foreach ( is_array( $jobs ) ? $jobs : array() as $job ) {
			if ( isset( $job['slug'] ) ) {
				$slugs[] = (string) $job['slug'];
			}
		}
		// A line in History needs its title, also when the copy is gone.
		$keep = array();
		foreach ( GuardNgin_Fix_Log::log() as $line ) {
			$slugs[] = 0 === strpos( (string) $line['fix'], GuardNgin_Clean_List::FIX ) ? substr( $line['fix'], strlen( GuardNgin_Clean_List::FIX ) ) : '';
			$keep[]  = 0 === strpos( (string) $line['fix'], self::FIX ) ? substr( $line['fix'], strlen( self::FIX ) ) : '';
		}
		$out = array();
		foreach ( array_unique( $slugs ) as $slug ) {
			if ( self::is( $slug ) ) {
				$out[ GuardNgin_Clean_List::FIX . $slug ] = array( 'title' => self::title( $slug ), 'auto' => true, 'undo' => true, 'night' => true );
			}
		}
		foreach ( array( 'managers' => 'Keep all file managers', 'plugins' => 'Keep all plugins that are off', 'unneeded' => 'Keep all these plugins', 'themes' => 'Keep all these themes', 'security' => 'Keep all these security plugins', 'caches' => 'Keep all these cache plugins' ) as $group => $title ) {
			$out[ self::FIX . $group ] = array( 'title' => $title, 'auto' => false, 'undo' => true );
		}
		foreach ( array_unique( array_merge( array_keys( $units ), array_diff( $keep, self::GROUPS, array( '' ) ) ) ) as $slug ) {
			$out[ self::FIX . $slug ] = array( 'title' => 'Keep ' . ( isset( $units[ $slug ]['name'] ) ? $units[ $slug ]['name'] : GuardNgin_Clean_List::one( $slug )['name'] ), 'auto' => false, 'undo' => true );
		}
		return $out;
	}

	/**
	 * Is this a point with a list of things that will be deleted? Its title says all, and its buttons "Keep" are the answer to it, so there
	 * is no "Ignore" beside them. One that was ignored before still holds its things back, see person().
	 *
	 * @param string $id Point.
	 * @return bool
	 */
	public static function is_list( $id ) {
		return 0 === strpos( $id, self::ID ) && in_array( substr( $id, strlen( self::ID ) ), self::GROUPS, true );
	}

	/**
	 * What GuardNgin does with one of them, for a button and for History.
	 *
	 * @param string $slug Name.
	 * @return string
	 */
	public static function title( $slug ) {
		return 'Delete the ' . ( 0 === strpos( $slug, 'theme-' ) ? 'theme ' : 'plugin ' ) . GuardNgin_Clean_List::one( $slug )['name'];
	}

	// ---------------------------------------------------------------- What is here?

	/**
	 * Everything on this website that could go. A unit is a whole folder: with one main file in it that is switched on, all of it is in
	 * use.
	 *
	 * @return array|null Name => slug, kind (plugin, theme), what (manager, own, redirection, off, unneeded, theme), dirs (folders, or one file),
	 *                    files (main files of a plugin), name, version, on (is one of them switched on?). Null = nobody can look.
	 */
	public static function units() {
		$closed  = array();
		$plugins = GuardNgin_Sight::plugins( $closed );
		$themes  = GuardNgin_Sight::themes();
		if ( ! $plugins || ! $themes ) {
			return null;
		}
		$by = array();
		foreach ( $plugins as $file => $p ) {
			$dir                                        = dirname( $file );
			$by[ '.' === $dir ? $file : $dir ][ $file ] = $p;
		}
		$out = array();
		foreach ( GuardNgin_Clean_List::all() as $slug => $p ) {
			$dirs = isset( $p['dirs'] ) ? array_values( array_intersect( $p['dirs'], array_map( 'strval', array_keys( $by ) ) ) ) : array();
			$safe = isset( GuardNgin_Security_Swap::PLUGINS[ $slug ] ); // lane security-switch
			if ( ! $dirs || ( 'redirection' === $slug && ! GuardNgin_Redirect_Move::since() ) || self::is_held( $slug ) ) {
				continue; // As long as GuardNgin does not have its list, Redirection is a plugin like every other one.
			}
			$files = array_merge( ...array_values( array_intersect_key( $by, array_flip( $dirs ) ) ) );
			$by    = array_diff_key( $by, array_flip( $dirs ) );
			$on    = self::on( array_keys( $files ) );
			if ( GuardNgin_Goes_Own::SCHEMA === $slug && ! GuardNgin_Goes_Own::seo() ) {
				continue; // lane resmush: nobody else tells Google what is on a page.
			}
			if ( 'redirection' !== $slug || ! $on ) {
				$out[ $slug ] = self::made( $slug, $safe ? 'security' : ( GuardNgin_Goes_Own::is( $slug ) ? 'own' : ( 'redirection' === $slug ? 'redirection' : ( isset( GuardNgin_Cache_Only::PLUGINS[ $slug ] ) ? 'cache' : 'manager' ) ) ), $dirs, $files, $on );
			}
		}
		foreach ( $by as $dir => $files ) {
			$dir = (string) $dir;
			$on  = self::on( array_keys( $files ) );
			if ( in_array( $dir, $closed, true ) || self::never( $dir, $files ) || ( $on && ! in_array( $dir, self::UNNEEDED, true ) ) ) {
				continue;
			}
			$slug         = self::slug( 'plugin', $dir );
			$out[ $slug ] = self::made( $slug, $on ? 'unneeded' : 'off', array( $dir ), $files, $on );
		}
		$used = self::used_themes( $themes );
		foreach ( $themes as $name => $theme ) {
			$name = (string) $name;
			// A theme in another place than the usual one belongs to a plugin or to the hosting company.
			if ( in_array( $name, $used, true ) || false !== strpos( $name, '/' ) || wp_normalize_path( $theme->get_theme_root() ) !== wp_normalize_path( WP_CONTENT_DIR . '/themes' ) ) {
				continue;
			}
			$slug         = self::slug( 'theme', $name );
			$out[ $slug ] = array( 'slug' => $slug, 'kind' => 'theme', 'what' => 'theme', 'dirs' => array( $name ), 'files' => array(), 'name' => self::words( $theme->get( 'Name' ), $name ), 'version' => self::words( $theme->get( 'Version' ), '' ), 'on' => false );
		}
		return $out;
	}

	/**
	 * One of them.
	 *
	 * @param string $slug Name.
	 * @return array|null Null = it is not here, or it does not go: somebody uses it.
	 */
	public static function unit( $slug ) {
		$all = self::units();
		return isset( $all[ $slug ] ) ? $all[ $slug ] : null;
	}

	/**
	 * A plugin for units().
	 *
	 * @param string $slug  Name.
	 * @param string $what  What it is.
	 * @param array  $dirs  Folders.
	 * @param array  $files Main file => what WordPress says about it.
	 * @param bool   $on    Is one switched on?
	 * @return array
	 */
	private static function made( $slug, $what, $dirs, $files, $on ) {
		$one  = reset( $files );
		$list = self::is( $slug ) ? '' : GuardNgin_Clean_List::one( $slug )['name'];
		return array( 'slug' => $slug, 'kind' => 'plugin', 'what' => $what, 'dirs' => $dirs, 'files' => array_map( 'strval', array_keys( $files ) ), 'name' => '' === $list ? self::words( $one['Name'], $dirs[0] ) : $list, 'version' => self::words( $one['Version'], '' ), 'on' => $on );
	}

	/**
	 * A name that a plugin gives itself, for the page.
	 *
	 * @param string $text Name.
	 * @param string $else When it has none.
	 * @return string
	 */
	private static function words( $text, $else ) {
		$text = GuardNgin_Text::short( wp_strip_all_tags( (string) $text ) );
		return '' === $text ? $else : $text;
	}

	/**
	 * Is one of these plugins switched on, here or for a whole network?
	 *
	 * @param string[] $files Main files.
	 * @return bool
	 */
	public static function on( $files ) {
		foreach ( $files as $file ) {
			if ( GuardNgin_Tools::active( $file ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is this a plugin that never goes by itself?
	 *
	 * @param string $dir   Folder.
	 * @param array  $files Main file => what WordPress says about it.
	 * @return bool
	 */
	private static function never( $dir, $files ) {
		if ( in_array( $dir, array_merge( self::OWN, self::SECURITY, array_map( 'dirname', GuardNgin_Tools::KNOWN ) ), true ) || preg_match( self::SOUNDS, str_replace( array( '-', '_' ), ' ', $dir ) ) ) {
			return true;
		}
		foreach ( $files as $file => $p ) {
			if ( in_array( $file, GuardNgin_Tools::KNOWN, true ) || preg_match( self::SOUNDS, $p['Name'] ) ) {
				return true;
			}
		}
		foreach ( array_keys( GuardNgin_Clean_Moved::all() ) as $slug ) {
			// They keep enquiries, and go in a way of their own after Form Vault has all of them.
			if ( array_intersect( GuardNgin_Clean_Moved::plugins( $slug ), array_keys( $files ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Themes that stay: the active one, its parent, what WordPress takes when the active one breaks, and the parent of every theme that
	 * is still here. So a parent goes only after its last child.
	 *
	 * @param array $themes All themes, as wp_get_themes().
	 * @return string[] Folders.
	 */
	private static function used_themes( $themes ) {
		$default = class_exists( 'WP_Theme' ) ? WP_Theme::get_core_default_theme() : false;
		$out     = array( get_stylesheet(), get_template(), (string) get_option( 'stylesheet' ), (string) get_option( 'template' ), $default ? $default->get_stylesheet() : '' );
		if ( defined( 'WP_DEFAULT_THEME' ) ) {
			$out[] = WP_DEFAULT_THEME;
		}
		foreach ( $themes as $name => $theme ) {
			if ( $theme->get_template() !== (string) $name ) {
				$out[] = $theme->get_template();
			}
		}
		return array_values( array_unique( $out ) );
	}

	// ---------------------------------------------------------------- Since when?

	/**
	 * What is remembered.
	 *
	 * @return array units, bad, from, wait, halt (empty, or slug, name, time).
	 */
	public static function watch() {
		$is = get_option( self::WATCH );
		$is = is_array( $is ) ? $is : array();
		foreach ( array( 'units', 'bad' ) as $part ) {
			$is[ $part ] = isset( $is[ $part ] ) && is_array( $is[ $part ] ) ? $is[ $part ] : array();
		}
		return $is + array( 'from' => 0, 'wait' => false, 'halt' => array(), 'rule' => 0 );
	}

	/**
	 * Keep it.
	 *
	 * @param array $is See watch().
	 */
	private static function save( $is ) {
		if ( ! GuardNgin_Site::readonly() ) {
			update_option( self::WATCH, $is, false );
		}
	}

	/**
	 * Look what is here and not in use, and since when. Once a day in the round, and whenever a person checks.
	 *
	 * since = from when it is so, as far as GuardNgin knows, see begins(), and it was so at every look after that. last = the last look.
	 * folder = why its folder cannot go, see GuardNgin_Goes_Use::folder(). due = since when it could go, 0 = not yet.
	 *
	 * @param int|null $now Time.
	 * @return array|null The units with these times. Null = nobody can look, and nothing is counted.
	 */
	public static function look( $now = null ) {
		$now   = null === $now ? time() : $now;
		$is    = self::watch();
		$units = self::units();
		if ( null === $units ) {
			return null;
		}
		$first = ! $is['from'];
		if ( $first ) {
			$is['from'] = GuardNgin_Clock::last( 'weekly' ) || GuardNgin_Clock::last( 'daily' ) ? 1 : $now;
		}
		// Noted by a version with other rules: the folders are read again, and themes do not wait for a day that no rule asks for any more.
		$other      = self::RULE !== $is['rule'];
		$is['rule'] = self::RULE;
		$moved      = false; // Somebody changed the theme today. WordPress has no word about its parent, only the old note has: then the notes stay.
		foreach ( $other ? $units : array() as $u ) {
			$moved = $moved || ( 'theme' === $u['kind'] && self::put_off( $u, $is['from'] ) > $now - self::WAIT );
		}
		$new        = array();
		foreach ( $units as $slug => $u ) {
			$anew = $other && ! $moved && 'theme' === $u['kind'];
			$old  = isset( $is['units'][ $slug ] ) ? $is['units'][ $slug ] + array( 'since' => 0, 'last' => 0, 'what' => '', 'dirs' => array(), 'version' => '' ) : null;
			$runs = GuardNgin_Clean::runs( $slug );
			if ( $runs && $old ) {
				$new[ $slug ] = $old; // GuardNgin itself has switched it off now.
				continue;
			}
			$same = ! $anew && $old && $old['since'] && $old['what'] === $u['what'] && $old['dirs'] === $u['dirs'] && $old['last'] <= $now && $old['last'] > $now - self::GAP * DAY_IN_SECONDS && $old['since'] >= self::put_off( $u, $is['from'] );
			$one  = $u + array( 'since' => $same ? $old['since'] : self::begins( $u, $now, $first || ( $anew && $old ), $is['from'] ), 'last' => $now );
			// Reads the whole folder, so only for a new one or a new version, and again before it goes.
			$known         = ! $other && $old && $old['version'] === $u['version'] && isset( $old['folder'] ) && ! self::is_due( $one, $now );
			$one['folder'] = $known ? $old['folder'] : GuardNgin_Goes_Use::folder( $u );
			// join holes: since when could it go? See soon().
			$one['due']    = ! self::is_due( $one, $now ) ? 0 : ( ! empty( $old['due'] ) && $old['what'] === $u['what'] ? min( $old['due'], $now ) : $now );
			$new[ $slug ] = $one;
		}
		// One that went stays in the list as long as there is a copy: its line in History needs its name.
		foreach ( array_diff_key( $is['units'], $new ) as $slug => $old ) {
			if ( self::has_job( $slug ) ) {
				$new[ $slug ] = array( 'since' => 0 ) + $old;
			}
		}
		$is['bad']   = array_intersect_key( $is['bad'], $units + array( GuardNgin_Clean_List::WORKER => 1 ) );
		$is['units'] = $new;
		self::save( $is );
		return array_intersect_key( $new, $units );
	}

	/**
	 * Is there a job for it, also one that is over and has its copy?
	 *
	 * @param string $slug Name.
	 * @return bool
	 */
	private static function has_job( $slug ) {
		$jobs = get_option( GuardNgin_Clean::JOBS );
		return is_array( $jobs ) && in_array( $slug, array_column( $jobs, 'slug' ), true );
	}

	/**
	 * Since when is this one not in use? What the first look finds was so before: 1. But not when somebody switched it off in the 24 hours
	 * before, or when its files are so young: then it begins with that. The same for themes (join holes). Nobody
	 * knows when a theme was replaced: it does not wait. Nobody can read how old its files are: it waits. What comes later begins when somebody switched it off, or now when nobody knows that: it can also be new here.
	 * Redirection begins when GuardNgin took its list over and switched it off itself, when nobody switched it on after that.
	 *
	 * @param array $u     Unit.
	 * @param int   $now   Time.
	 * @param bool  $first Is this the first look on this website?
	 * @param int   $from  See WATCH.
	 * @return int
	 */
	private static function begins( $u, $now, $first, $from ) {
		if ( 'redirection' !== $u['what'] ) {
			$off   = self::put_off( $u, $from );
			$theme = 'theme' === $u['kind'];
			if ( $first ) {
				$put = self::put_here( $u );
				return null === $put ? $now : min( $now, max( 1, $off, $put > $now - self::WAIT ? $put : 0 ) );
			}
			return $off && ( ! $theme || $off > $now - self::WAIT ) ? min( $off, $now ) : $now; // A theme can have the word of years ago, and be new here.
		}
		$since = GuardNgin_Redirect_Move::since();
		foreach ( GuardNgin_Events::all( $since, 0 ) as $event ) {
			if ( in_array( $event['id'], array( 'watch-plugin-on', 'watch-plugin-off' ), true ) && $event['time'] > $since + MINUTE_IN_SECONDS && isset( $event['data']['plugin'] ) && GuardNgin_Redirect_Move::PLUGIN === $event['data']['plugin'] ) {
				return $now;
			}
		}
		// Older than the events that are kept: nobody can say what happened since.
		return $since > $now - GuardNgin_Events::DAYS * DAY_IN_SECONDS && $since <= $now ? $since : $now;
	}

	/**
	 * When was this plugin or theme put here or updated? The newest time of its folders and main files. An unpacked file can have the time
	 * of last year, but not the other time that the server keeps itself. After a move of the whole website everything is new, and waits a day.
	 *
	 * @param array $u Unit.
	 * @return int|null Null = nobody knows.
	 */
	private static function put_here( $u ) {
		$new = 0;
		foreach ( array_merge( self::paths( $u ), preg_filter( '~^~', WP_PLUGIN_DIR . '/', $u['files'] ) ) as $path ) {
			foreach ( array( 'filemtime', 'filectime' ) as $ask ) {
				$time = GuardNgin_Sight::ask( $ask, $path );
				if ( ! is_int( $time ) ) {
					return null;
				}
				$new = max( $new, $time - self::$older );
			}
		}
		return $new;
	}

	/**
	 * When did somebody switch one of these plugins off the last time, while GuardNgin was here or in the 24 hours before it came? WordPress
	 * remembers a click for a week, for its own list. GuardNgin has every one in its events, also from the command line.
	 * join holes: a theme too. When another one takes its place, WordPress mostly keeps its widgets in its settings, with the time.
	 *
	 * @param array $u    Unit.
	 * @param int   $from See WATCH.
	 * @return int 0 = not known, or long before GuardNgin came.
	 */
	private static function put_off( $u, $from ) {
		if ( 'theme' === $u['kind'] ) {
			$last = 0;
			foreach ( $u['dirs'] as $dir ) {
				$mods = get_option( 'theme_mods_' . $dir );
				$time = is_array( $mods ) && isset( $mods['sidebars_widgets']['time'] ) ? (int) $mods['sidebars_widgets']['time'] : 0;
				$last = $time <= time() && $time >= $from - self::WAIT ? max( $last, $time ) : $last;
			}
			return $last;
		}
		$files = $u['files'];
		$all  = array_merge( (array) get_option( 'recently_activated', array() ), is_multisite() ? (array) get_site_option( 'recently_activated', array() ) : array() );
		$last = 0;
		foreach ( $files as $file ) {
			$last = isset( $all[ $file ] ) && is_numeric( $all[ $file ] ) && $all[ $file ] <= time() && $all[ $file ] >= $from - self::WAIT ? max( $last, (int) $all[ $file ] ) : $last;
		}
		foreach ( $files ? GuardNgin_Events::all( time() - self::GAP * DAY_IN_SECONDS, 0 ) : array() as $event ) {
			if ( 'watch-plugin-off' === $event['id'] && $event['time'] <= time() && isset( $event['data']['plugin'] ) && in_array( $event['data']['plugin'], $files, true ) ) {
				$last = max( $last, (int) $event['time'] );
			}
		}
		return $last;
	}

	/**
	 * Somebody switched a plugin on or off, or changed the theme: the time begins again. GuardNgin itself does not count, it switches
	 * plugins off without a word to anybody.
	 *
	 * @param string        $file  Main file of a plugin. Empty = a theme.
	 * @param string[]|null $theme join holes: folders of the theme that was the active one until now. Null = nobody knows, so all of them wait.
	 */
	public static function switched( $file = '', $theme = null ) {
		$is  = self::watch();
		$was = $is;
		foreach ( $is['units'] as $slug => $u ) {
			if ( '' === $file ? 'theme' === $u['kind'] && ( null === $theme || array_intersect( $theme, $u['dirs'] ) ) : in_array( $file, $u['files'], true ) ) {
				$is['units'][ $slug ] = array( 'since' => time() ) + $u;
			}
		}
		$is !== $was && self::save( $is );
	}

	/**
	 * The full paths of its folders.
	 *
	 * @param array $u Unit, or "whole" of a job.
	 * @return string[]
	 */
	public static function paths( $u ) {
		$root = 'theme' === $u['kind'] ? WP_CONTENT_DIR . '/themes' : WP_PLUGIN_DIR;
		$out  = array();
		foreach ( $u['dirs'] as $dir ) {
			$out[] = $root . '/' . $dir;
		}
		return $out;
	}

	/**
	 * From when may it go?
	 *
	 * @param array $u Unit from look().
	 * @return int
	 */
	private static function over( $u ) {
		return self::is_fast( $u ) ? 0 : $u['since'] + self::WAIT; // A way in for hackers does not wait, and what GuardNgin or the SEO plugin does instead neither. lane security-switch: nor what All-In-One Security has replaced.
	}

	/**
	 * Does it go without the 24 hours? The old Redirection too: GuardNgin switched it off itself and has tested every address. But when somebody
	 * switched it on and off after that, it waits like the others.
	 *
	 * @param array $u Unit from look().
	 * @return bool
	 */
	private static function is_fast( $u ) {
		return in_array( $u['what'], array( 'manager', 'own', 'security', 'cache' ), true ) || ( 'redirection' === $u['what'] && ! empty( $u['since'] ) && GuardNgin_Redirect_Move::since() === $u['since'] );
	}

	/**
	 * The night in which it goes, when it has to wait.
	 *
	 * @param array $u   Unit from look().
	 * @param int   $now Time.
	 * @return int
	 */
	private static function night( $u, $now ) {
		return GuardNgin_Clock::next( max( $now, self::over( $u ) ) );
	}

	/**
	 * Did GuardNgin look at it, and is its time over?
	 *
	 * @param array $u   Unit from look().
	 * @param int   $now Time.
	 * @return bool
	 */
	private static function is_due( $u, $now ) {
		return self::is_fast( $u ) || ( ! empty( $u['since'] ) && $now >= self::over( $u ) && $u['last'] <= $now && $u['last'] > $now - self::GAP * DAY_IN_SECONDS );
	}

	/**
	 * Why does it not go yet?
	 *
	 * @param array $u   Unit from look().
	 * @param int   $now Time.
	 * @return string One sentence without its end.
	 */
	private static function early( $u, $now ) {
		if ( empty( $u['since'] ) || $u['last'] > $now || $u['last'] <= $now - self::GAP * DAY_IN_SECONDS ) {
			return 'GuardNgin has not looked at it yet';
		}
		return ( 'theme' === $u['kind'] ? 'somebody put it here, updated it or used it as the theme of this website less than 24 hours ago' : 'somebody switched it on or off, put it here or updated it less than 24 hours ago' ) . '. It goes by itself on ' . wp_date( 'j F Y', self::night( $u, $now ) );
	}

	/**
	 * join holes: a page was not as before, so GuardNgin put this one back. The others wait until the next night: perhaps the website itself
	 * has a problem now. In that night it comes after all the others, see items().
	 *
	 * @param string $slug Name.
	 */
	public static function halted( $slug ) {
		self::save( array( 'halt' => array( 'slug' => $slug, 'name' => GuardNgin_Clean_List::one( $slug )['name'], 'time' => time() ) ) + self::watch() );
	}

	/**
	 * join holes: why does nothing go by itself for now, also not what is ready? There is no limit for how many go in one night.
	 *
	 * @return string To stand behind "because". Empty = they go.
	 */
	public static function halt() {
		if ( null === GuardNgin_Clean::sure() ) {
			return 'the database did not say what went already';
		}
		$is = self::watch()['halt'];
		return $is && $is['time'] <= time() && time() < GuardNgin_Clock::next( $is['time'] ) ? 'GuardNgin put ' . $is['name'] . ' back: without it a page was not as before. The others go in the next night' : '';
	}

	/**
	 * join holes: does this plugin go by itself so soon that an update before it would be for nothing? When its deletion has been waiting for
	 * longer than that, the version without the hole comes first.
	 *
	 * @param string $file Main file of a plugin.
	 * @param int    $days So many days an open hole can wait for it.
	 * @return bool
	 */
	public static function soon( $file, $days = 1 ) {
		$now  = time();
		$move = GuardNgin_Redirect_Move::PLUGIN === $file ? GuardNgin_Redirect_Move::moves() : '';
		if ( 'now' === $move ) {
			return true; // Its addresses are being tested: a new version in the middle would change what is compared.
		}
		foreach ( self::watch()['units'] as $slug => $u ) {
			if ( 'plugin' !== $u['kind'] || ! in_array( $file, $u['files'], true ) ) {
				continue;
			}
			if ( GuardNgin_Clean::runs( $slug ) ) {
				return '' !== GuardNgin_Clean::busy( $slug ); // One that does not come to its end for a day must not hide the hole.
			}
			$any = in_array( $u['what'], array( 'manager', 'own' ), true ); // These go also when they are switched on.
			if ( ( empty( $u['since'] ) && ! $any ) || $u['last'] <= $now - self::GAP * DAY_IN_SECONDS || ( empty( $u['on'] ) && ! $any && self::on( $u['files'] ) ) ) {
				return false; // Nobody knows it, or somebody switched it on again.
			}
			$off = GuardNgin_Fix_Log::off( GuardNgin_Clean_List::FIX . $slug );
			if ( '' !== self::why( $u ) || ( $off && 'failed' === $off['why'] && empty( $off['first'] ) ) ) {
				return false; // As in plan(): it stays.
			}
			return empty( $u['due'] ) ? self::night( $u, $now ) <= $now + $days * DAY_IN_SECONDS : $u['due'] > $now - $days * DAY_IN_SECONDS;
		}
		return 'done' === $move; // The next check puts it into the list.
	}

	/**
	 * join holes: is GuardNgin at work on an update? Both at once, and nobody would know which of them was the reason when a page is not as
	 * before. And the hour after WooCommerce or WP Rocket belongs to them.
	 *
	 * @param bool $auto By itself. A person who presses a button does not wait for that hour.
	 * @return string Empty = no. Else what it is, to stand behind "because".
	 */
	public static function busy( $auto ) {
		if ( ! class_exists( 'GuardNgin_Way_Home', false ) ) {
			return '';
		}
		GuardNgin_Way_Home::load();
		$job = GuardNgin_Update::job();
		if ( $job && $job['begun'] > time() - GuardNgin_Update::OLD ) {
			return 'the update of ' . $job['title'] . ' is not finished';
		}
		foreach ( $auto ? GuardNgin_Window::log() : array() as $l ) {
			if ( in_array( $l['name'], GuardNgin_Update_Holes::ALONE, true ) && 'failed' !== $l['result'] && $l['end'] > time() - HOUR_IN_SECONDS ) {
				return $l['title'] . ' was updated less than an hour ago';
			}
		}
		return '';
	}

	// ---------------------------------------------------------------- What stops it?

	/**
	 * Why does this one not go by itself, on no day? Written so that it fits behind "because".
	 *
	 * @param array $u    Unit.
	 * @param bool  $auto By itself. False = a person pressed the button: then what a person decided before does not count.
	 * @return string Empty = nothing stops it.
	 */
	private static function why( $u, $auto = true ) {
		$day = static function ( $time ) {
			return wp_date( 'j F Y', $time );
		};
		if ( is_multisite() ) {
			return 'this is a network of websites, and another one can need it';
		}
		if ( ! wp_is_file_mod_allowed( 'guardngin_goes' ) ) {
			return 'this website does not allow changes to its files (DISALLOW_FILE_MODS)';
		}
		foreach ( GuardNgin_Fixes::kept() as $file => $until ) {
			if ( in_array( $file, $u['files'], true ) && 'redirection' !== $u['what'] ) {
				return 'GuardNgin needs it until ' . $day( $until ) . ' for an Undo';
			}
		}
		if ( $auto ) {
			$why = self::person( $u );
			if ( '' !== $why ) {
				return $why;
			}
		}
		if ( ! empty( $u['folder'] ) ) {
			return $u['folder'];
		}
		if ( 'plugin' === $u['kind'] ) {
			foreach ( GuardNgin_Sight::plugins() as $file => $p ) {
				$needs = empty( $p['RequiresPlugins'] ) ? array() : array_map( 'trim', explode( ',', strtolower( $p['RequiresPlugins'] ) ) );
				if ( array_intersect( array_map( 'strtolower', $u['dirs'] ), $needs ) && ! in_array( $file, $u['files'], true ) && GuardNgin_Tools::active( $file ) ) {
					return 'the plugin ' . self::words( $p['Name'], $file ) . ' needs it';
				}
			}
		}
		return 'unneeded' === $u['what'] ? GuardNgin_Goes_Use::marks( $u['dirs'][0] ) : ( 'own' === $u['what'] ? GuardNgin_Goes_Own::why( $u['slug'], $auto ) : '' );
	}

	/**
	 * Did a person decide that it stays?
	 *
	 * @param array $u Unit.
	 * @return string Empty = no. Else what that person did, to stand behind "because".
	 */
	private static function person( $u ) {
		$keep = get_option( self::KEEP );
		if ( isset( $keep[ $u['slug'] ] ) ) {
			return 'somebody decided on ' . wp_date( 'j F Y', (int) $keep[ $u['slug'] ] ) . ' to keep it';
		}
		if ( array_intersect( self::points( $u ), GuardNgin_Results::ignored() ) ) {
			return 'somebody ignores the point about it';
		}
		$off = GuardNgin_Fix_Log::off( GuardNgin_Clean_List::FIX . $u['slug'] );
		return $off && 'undone' === $off['why'] ? 'somebody brought it back on ' . wp_date( 'j F Y', $off['time'] ) : '';
	}

	/**
	 * Points that a person can have ignored: then that person knows of it and wants it to stay.
	 *
	 * @param array $u Unit.
	 * @return string[]
	 */
	private static function points( $u ) {
		$old = array( 'security' => GuardNgin_Security_Swap::ID, 'cache' => 'cache-others' /* lane cache-only */, 'manager' => 'updates-not-needed', 'own' => 'updates-not-needed', 'unneeded' => 'updates-not-needed', 'off' => 'updates-inactive', 'redirection' => 'updates-inactive', 'theme' => 'updates-extra-themes' );
		return array( $old[ $u['what'] ], self::ID . ( isset( self::GROUPS[ $u['what'] ] ) ? self::GROUPS[ $u['what'] ] : $u['what'] ), self::ID . $u['slug'], GuardNgin_Clean_Look::ID . $u['slug'] );
	}

	/**
	 * What GuardNgin saw at its last look, with what WordPress noted since then: somebody can have switched it off an hour ago.
	 *
	 * @param array $seen Unit from look().
	 * @param array $u    The same one, as it is now.
	 * @return array $seen with the newer time.
	 */
	private static function now( $seen, $u ) {
		if ( ! $u['on'] && ! self::is_fast( array( 'since' => $seen['since'] ) + $u ) ) {
			$seen['since'] = $seen['since'] ? max( $seen['since'], self::put_off( $u, self::watch()['from'] ) ) : 0;
		}
		return $seen;
	}

	/**
	 * May it go now? Asked before a job begins, and once more right before something is moved.
	 *
	 * @param string $slug Name.
	 * @param bool   $auto By itself, or a person pressed the button.
	 * @param array  $job  Job that runs. Then GuardNgin itself can have switched the plugin off.
	 * @return string Empty = yes. Else why not, as a sentence.
	 */
	public static function stops( $slug, $auto, $job = array() ) {
		$now  = time();
		$here = self::unit( $slug );
		$name = GuardNgin_Clean_List::one( $slug )['name'];
		if ( ! $here ) {
			return self::NO . $name . ' is not here any more, or somebody uses it again.';
		}
		if ( $job && ( $here['dirs'] !== $job['whole']['dirs'] || ( $here['on'] && ! $job['whole']['on'] ) ) ) {
			return self::NO . $name . ( $here['on'] ? ' was switched on again meanwhile.' : ' has other folders now.' );
		}
		$units = self::watch()['units'];
		$seen  = isset( $units[ $slug ] ) ? $units[ $slug ] : array();
		$u     = array( 'what' => $job ? $job['whole']['what'] : $here['what'] ) + $here + array( 'folder' => isset( $seen['folder'] ) ? $seen['folder'] : GuardNgin_Goes_Use::folder( $here ) );
		$why   = self::why( $u, $auto );
		if ( '' !== $why ) {
			return self::NO . $why . '.';
		}
		$why = self::busy( $auto ); // join holes
		if ( '' !== $why ) {
			return self::NO . $why . '.';
		}
		if ( $auto ) {
			$why = self::halt(); // join holes: also for one that waited behind the one that was put back.
			if ( '' !== $why ) {
				return self::NO . $why . '.';
			}
			$same = $seen && $seen['what'] === $u['what'] && $seen['dirs'] === $u['dirs'];
			$seen = $same && ! $job ? self::now( $seen, $u ) : $seen;
			if ( ! $same || ! self::is_due( $seen, $now ) ) {
				return self::NO . ( $same ? self::early( $seen, $now ) : 'GuardNgin has not looked at it yet' ) . '.';
			}
		}
		if ( 'redirection' === $u['what'] ) {
			$why = GuardNgin_Redirect_Move::stays();
			if ( '' !== $why ) {
				return self::NO . $why . '.';
			}
		}
		$why = self::backup( self::paths( $u ) );
		$why = '' === $why ? GuardNgin_Clean_Guard::blocked() : $why; // lane deletions-safe
		return '' === $why ? '' : self::NO . $why . '.';
	}

	/**
	 * The newest backup that is complete, fresh, and can be opened.
	 *
	 * @param string $why Gets the reason when there is none, to stand behind "because".
	 * @param int    $days Not older than this.
	 * @return int Its time. 0 = there is none.
	 */
	public static function newest( &$why = '', $days = self::FRESH ) {
		$why   = 'there is no complete backup yet';
		$bad   = '';
		foreach ( GuardNgin_Backup_Known::sets() as $time => $set ) {
			// One that nobody could look at is no proof.
			if ( ! $set['complete'] || ! empty( $set['dark'] ) || ! empty( $set['wrong'] ) || $time > time() ) {
				continue;
			}
			if ( $time < time() - $days * DAY_IN_SECONDS ) {
				$why = 'the newest complete backup is of ' . wp_date( 'j F Y', $time ) . ', and it must be younger than ' . $days . ' days';
				break; // The newest one comes first.
			}
			if ( $set['names']['open'] ) { // lane whole
				$bad = self::COMPARES;
				continue;
			}
			$is = GuardNgin_Goes_Set::wrong( $time );
			if ( '' === $is ) {
				return $time;
			}
			$bad = '' === $bad ? 'the backup of ' . wp_date( 'j F Y', $time ) . ' cannot be used: ' . $is : $bad;
		}
		$why = '' === $bad ? $why : $bad;
		return 0;
	}

	/**
	 * Is there a complete backup that is fresh, and that was made after the last change of these folders?
	 *
	 * @param string[] $paths Folders or files that must be in it.
	 * @return string Empty = yes. Else why not, to stand behind "because".
	 */
	public static function backup( $paths ) {
		$why  = '';
		$last = self::newest( $why );
		if ( ! $last ) {
			return $why;
		}
		foreach ( array( 'plugins' => 'the plugins', 'themes' => 'the themes' ) as $part => $say ) {
			if ( ! get_option( 'updraft_include_' . $part, 1 ) ) {
				return 'the backup does not have ' . $say . ' in it';
			}
		}
		clearstatcache();
		foreach ( $paths as $path ) {
			// lane deletions-safe: every file counts, not only those right in the folder: somebody can have changed a picture or a part below.
			$all = is_dir( $path ) ? GuardNgin_Clean_Files::paths( $path ) : array();
			$at  = array();
			$few = array_merge( array( $path ), is_string( $all ) ? GuardNgin_Sight::glob( $path . '/*.php' ) : array() );
			foreach ( is_array( $all ) ? $all : array() as $name => $is_dir ) {
				$is_dir || $few[] = $path . '/' . $name;
			}
			foreach ( $few as $one ) {
				if ( file_exists( $one ) ) {
					$at[] = (int) filemtime( $one );
					$at[] = (int) filectime( $one );
				}
			}
			if ( $at && max( $at ) - self::$older >= $last && self::changed( $path, $at ) - self::$older >= $last ) {
				return 'the newest complete backup is older than the last change of ' . GuardNgin_Tools::short( $path );
			}
		}
		return '';
	}

	/**
	 * 1.5.18: when was something changed the last time, without what GuardNgin did itself when it took an update back? The folder was out of
	 * the way for some minutes, and that gives it a new date that nobody can set back. It counts as no change only when names and content of
	 * everything in the folder are what they were before the update.
	 *
	 * @param string $dir Folder.
	 * @param int[]  $at  Dates of this folder, or of a file in it.
	 * @return int The newest date that counts, 0 = none of them does.
	 */
	private static function changed( $dir, $at ) {
		$own = self::put_back( $dir );
		foreach ( $at as $n => $one ) {
			foreach ( $own as $x ) {
				if ( $one >= $x[0] && $one <= $x[1] ) {
					$at[ $n ] = 0;
				}
			}
		}
		return max( $at );
	}

	/**
	 * When were updates of this folder taken back, after which it is what it was before?
	 *
	 * @param string $dir Folder.
	 * @return array[] From, until.
	 */
	private static function put_back( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		GuardNgin_Way_Home::load();
		$kind = dirname( $dir ) === untrailingslashit( WP_PLUGIN_DIR ) ? 'plugin' : 'theme';
		$all  = array();
		foreach ( GuardNgin_Window::log() as $l ) {
			if ( $kind === $l['kind'] && 'back' === $l['result'] && ! empty( $l['sum'] ) && basename( $dir ) === ( 'plugin' === $kind ? dirname( $l['name'] ) : $l['name'] ) ) {
				$all[ $l['sum'] ][] = array( (int) $l['start'], (int) $l['end'] + MINUTE_IN_SECONDS ); // Its last seconds come after "end".
			}
		}
		if ( ! $all ) {
			return array();
		}
		// This is asked with every page of GuardNgin, and a big plugin has thousands of files. So the sum is kept for some minutes.
		$key  = md5( $dir . '|' . filectime( $dir ) . '|' . filemtime( $dir ) );
		$sums = get_transient( 'guardngin_same' );
		$sums = is_array( $sums ) ? $sums : array();
		if ( ! isset( $sums[ $key ] ) ) {
			$sums[ $key ] = GuardNgin_Pack::sum( $dir ); // Empty = it cannot be read, and no line has that.
			GuardNgin_Site::readonly() || set_transient( 'guardngin_same', $sums, 10 * MINUTE_IN_SECONDS );
		}
		return isset( $all[ $sums[ $key ] ] ) ? $all[ $sums[ $key ] ] : array();
	}

	/**
	 * A clean-up that began by itself did not work. Is it tried again in the next night? For a week, then after some days each time.
	 *
	 * @param string $slug Name.
	 * @param bool   $ok   It did work.
	 * @return bool
	 */
	public static function again( $slug, $ok ) {
		$is = self::watch();
		if ( $ok ) {
			if ( isset( $is['bad'][ $slug ] ) || ( $is['halt'] && $slug === $is['halt']['slug'] ) ) {
				unset( $is['bad'][ $slug ] );
				$is['halt'] = $is['halt'] && $slug === $is['halt']['slug'] ? array() : $is['halt'];
				self::save( $is );
			}
			return false;
		}
		if ( $is['halt'] && $slug !== $is['halt']['slug'] && '' !== self::halt() ) {
			return true; // join holes: this one only waited behind it, and nothing is wrong with it.
		}
		if ( ! isset( $is['bad'][ $slug ] ) || $is['bad'][ $slug ] > time() ) {
			$is['bad'][ $slug ] = time();
			self::save( $is );
		}
		return $is['bad'][ $slug ] > time() - WEEK_IN_SECONDS;
	}

	// ---------------------------------------------------------------- A person keeps it.

	/**
	 * The buttons "Keep".
	 *
	 * @param string $fix Fix.
	 * @return array ok, message, old, new.
	 */
	public static function keep( $fix ) {
		$what  = substr( $fix, strlen( self::FIX ) );
		$group = array_search( $what, self::GROUPS, true );
		$keep  = get_option( self::KEEP );
		$keep  = is_array( $keep ) ? $keep : array();
		$names = array();
		$now   = self::units();
		foreach ( null === $now ? array() : $now as $slug => $u ) {
			if ( $slug === $what || ( $group === $u['what'] && ! isset( $keep[ $slug ] ) ) ) {
				$keep[ $slug ]  = time();
				$names[ $slug ] = $u['name'];
			}
		}
		if ( ! $names ) {
			return array( 'ok' => false, 'message' => 'Nothing was changed: it is not here any more.' );
		}
		update_option( self::KEEP, $keep, false );
		return array( 'ok' => true, 'message' => GuardNgin_Tools::join( $names, 6 ) . ( 1 === count( $names ) ? ' stays' : ' stay' ) . '. GuardNgin does not delete ' . ( 1 === count( $names ) ? 'it' : 'them' ) . ' by itself.', 'old' => array(), 'new' => array( 'keep' => array_keys( $names ) ) );
	}

	/**
	 * For the command line: does this plugin or theme not go by itself, for any reason that plan() knows, or because it waits a day? The
	 * button on the dashboard stands beside the words that say so. A command does not, so it asks for --yes.
	 *
	 * @param string $slug  Name, as in clean-<name>.
	 * @param bool   $never Gets true when the reason stops the button too, and so also --yes.
	 * @return string Empty = nothing to ask. Else a sentence.
	 */
	public static function asks( $slug, &$never = false ) {
		$never = false;
		if ( GuardNgin_Clean_List::WORKER === $slug ) {
			return GuardNgin_Clean::has_worker() && GuardNgin_Goes_Backup::worker_kept() ? 'Somebody decided to keep ManageWP.' : '';
		}
		$u = self::here( $slug ) ? self::unit( $slug ) : null;
		if ( ! $u ) {
			return '';
		}
		$units = self::watch()['units'];
		$seen  = isset( $units[ $slug ] ) ? self::now( $units[ $slug ], $u ) + $u : $u;
		// lane vault-230: first what stops the button too. To ask for --yes would not be true then.
		$u    += array( 'folder' => isset( $seen['folder'] ) ? $seen['folder'] : GuardNgin_Goes_Use::folder( $u ) );
		$why   = self::why( $u, false );
		$why   = '' === $why && 'redirection' === $u['what'] ? GuardNgin_Redirect_Move::stays() : $why;
		$why   = '' === $why ? self::busy( false ) : $why; // join 1517
		$never = '' !== $why;
		$why   = $never ? $why : self::why( $u );
		$why   = '' === $why ? self::failed( $slug ) : $why;
		if ( '' !== $why ) {
			return 'It does not go by itself, because ' . $why . '.';
		}
		// join 1517: one that was put back stops the others too, and the hour after an update of WooCommerce belongs to it. Only a button goes on.
		$why = self::is_due( $seen, time() ) ? self::busy( true ) : self::early( $seen + array( 'since' => 0, 'last' => 0 ), time() );
		$why = '' === $why ? self::halt() : $why;
		return '' === $why ? '' : 'It does not go by itself yet: ' . $why . '.';
	}

	/**
	 * Undo of a button "Keep". Its time begins again, so everybody hears of it before something goes.
	 *
	 * @param array $line Line in History.
	 * @return array ok, message.
	 */
	public static function unkeep( $line ) {
		$keep = get_option( self::KEEP );
		$keep = is_array( $keep ) ? $keep : array();
		$is   = self::watch();
		foreach ( isset( $line['new']['keep'] ) ? (array) $line['new']['keep'] : array() as $slug ) {
			unset( $keep[ $slug ] );
			if ( isset( $is['units'][ $slug ] ) ) {
				$is['units'][ $slug ] = array( 'since' => time() ) + $is['units'][ $slug ];
			}
		}
		$keep ? update_option( self::KEEP, $keep, false ) : delete_option( self::KEEP );
		self::save( $is );
		return array( 'ok' => true, 'message' => 'GuardNgin deletes it by itself again, after 24 hours at the earliest.' );
	}

	// ---------------------------------------------------------------- The points.

	/**
	 * Everything that could go, with what happens to it. The list of the points about plugins and themes asks it too.
	 *
	 * @param int|null $now Time.
	 * @return array|null Name => unit, and stays (why it does not go by itself, empty = it goes), person (somebody decided that it stays),
	 *                    night (when). Null = nobody can look.
	 */
	public static function plan( $now = null ) {
		$now = null === $now ? time() : $now;
		$all = self::look( $now );
		foreach ( null === $all ? array() : $all as $slug => $u ) {
			$why = self::why( $u );
			$bad = '' === $why ? self::failed( $slug ) : '';
			$all[ $slug ] = $u + array( 'stays' => $why . $bad, 'person' => '' !== $why && '' === self::why( $u, false ), 'night' => self::night( $u, $now ) );
		}
		return $all;
	}

	/**
	 * GuardNgin tried it, and a person has to look. One that is tried again every night is not for a person yet.
	 *
	 * @param string $slug Name.
	 * @return string What was in the way and when, to stand behind "because". Empty = nothing.
	 */
	private static function failed( $slug ) {
		$off = GuardNgin_Fix_Log::off( GuardNgin_Clean_List::FIX . $slug );
		return $off && 'failed' === $off['why'] && empty( $off['first'] ) ? self::bare( $off['message'] ) . '. GuardNgin looked at it on ' . wp_date( 'j F Y', $off['time'] ) : '';
	}

	/**
	 * A message without the words that all of them begin with, to stand in the middle of a sentence.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	public static function bare( $message ) {
		return rtrim( preg_replace( '~^Nothing was (?:deleted|changed)(?:, because|:|\.) ~', '', $message ), '. ' );
	}

	/**
	 * Which of the names in an older point stay there, and why? What goes by itself has its own point, and what a person wants to keep is
	 * not asked again.
	 *
	 * @param array|null $plan See plan().
	 * @param string     $key  Main file of a plugin, or folder of a theme.
	 * @param string     $name Its name.
	 * @return string Empty = it goes by itself, or a person wants it to stay.
	 */
	public static function says( $plan, $key, $name ) {
		foreach ( null === $plan ? array() : $plan as $u ) {
			if ( in_array( $key, 'theme' === $u['kind'] ? $u['dirs'] : $u['files'], true ) ) {
				if ( '' === $u['stays'] || $u['person'] ) {
					return '';
				}
				// One reason for all of them is no news behind each name.
				$all = is_multisite() || ! wp_is_file_mod_allowed( 'guardngin_goes' );
				if ( ( 'own' === $u['what'] || ( GuardNgin_Goes_Page::is( $u['slug'] ) && GuardNgin_Goes_Page::why() === $u['stays'] ) /* lane sitemap-page */ ) && ! $all ) {
					return ''; // It has a point of its own.
				}
				return $all ? $name : $name . ' (stays: ' . $u['stays'] . ')';
			}
		}
		return $name;
	}

	/**
	 * Step of the check: what goes by itself, and when? In a check of the timer there is one point for each that can go now, and GuardNgin
	 * begins with it, by day too. When a person checks, the next check of the timer does it.
	 *
	 * @param GuardNgin_Job|null $job Not used.
	 * @param int|null           $now Time.
	 * @return array
	 */
	public static function items( $job = null, $now = null ) {
		$t    = 'GuardNgin_Tools';
		$now  = null === $now ? time() : $now;
		$plan = self::plan( $now );
		if ( null === $plan ) {
			// The check before this one says that nobody can look. join holes: a known hole can need a backup all the same.
			$need = self::hole_needs();
			$out  = '' === $need ? array() : array_filter(
				GuardNgin_Goes_Backup::items( $need ),
				static function ( $i ) {
					return self::ID . 'backup' === $i['id'];
				}
			);
			self::waits_for_backup( $out && '' === GuardNgin_Clean_Proof::alarm() );
			return array_values( $out );
		}
		$timer = GuardNgin_Runner::$timed && ! GuardNgin_Site::readonly();
		$asked = GuardNgin_Runner::$asked && ! GuardNgin_Runner::$timed && ! GuardNgin_Site::readonly(); // join holes
		$alarm = GuardNgin_Clean_Proof::alarm();
		$out   = array();
		$halt  = self::halt(); // join holes
		$seen  = self::watch();
		$wait  = array(); // Group => name => unit.
		$need  = GuardNgin_Security_Swap::needs();
		$need  = '' === $need ? GuardNgin_Cache_Only::needs() : $need; // Why a backup is needed now. lane security-switch: also before that change.
		$order = array_flip( array( 'manager', 'security', 'cache', 'own', 'redirection', 'off', 'unneeded', 'theme' ) );
		uasort(
			$plan,
			static function ( $a, $b ) use ( $order, $seen ) {
				$late = static function ( $u ) use ( $seen ) {
					// join holes: what did not work comes after the others, and the one of the last time at the very end. Else it would stop them in each night again.
					return $seen['halt'] && $u['slug'] === $seen['halt']['slug'] ? 2 : ( isset( $seen['bad'][ $u['slug'] ] ) ? 1 : 0 );
				};
				return array( $late( $a ), $order[ $a['what'] ], $a['since'], $a['slug'] ) <=> array( $late( $b ), $order[ $b['what'] ], $b['since'], $b['slug'] );
			}
		);
		$out[] = GuardNgin_Redirect_Auto::point( $timer, $alarm );
		foreach ( $plan as $slug => $u ) {
			if ( GuardNgin_Clean::runs( $slug ) ) {
				$out[] = $t::item( self::ID . $slug, 'info', 'GuardNgin is deleting ' . $u['name'], 'It goes on by itself, and the end is in History.' );
				continue;
			}
			if ( '' !== $u['stays'] ) {
				if ( 'own' === $u['what'] ) {
					$out[] = GuardNgin_Goes_Own::point( $u );
				}
				$out[] = GuardNgin_Goes_Page::point( $u ); // lane sitemap-page
				continue;
			}
			$why = self::is_due( $u, $now ) ? self::backup( self::paths( $u ) ) : '';
			if ( '' !== $why ) {
				$need = '' === $need && '' === $halt ? $why : $need; // join holes: what was just put back is newer than every backup. That has time.
				$u   += array( 'waits' => $why );
			} elseif ( $timer && '' === $halt && '' === $alarm && self::is_due( $u, $now ) && '' === self::stops( $slug, true ) ) {
				$out[] = self::goes_now( $u );
				continue;
			} elseif ( $asked && '' === $halt && '' === $alarm && self::is_ready( $u, $now ) ) {
				$u['soon'] = true; // join holes: see after_check().
			}
			// join 1517: a point of its own says it too when one was put back in this night. The others say it for all of a kind, see group().
			$one = $u + ( '' !== $halt && self::is_due( $u, $now ) ? array( 'waits' => $halt ) : array() );
			if ( 'own' === $u['what'] ) {
				$out[] = GuardNgin_Goes_Own::point( $one, $alarm );
				continue;
			}
			$own = GuardNgin_Goes_Page::point( $one, $alarm, self::is_due( $u, $now ) ? '' : wp_date( 'j F Y', $u['night'] ) ); // lane sitemap-page
			if ( $own ) {
				$out[] = $own;
				continue;
			}
			$wait[ $u['what'] ][ $slug ] = $u;
		}
		foreach ( $wait as $what => $units ) {
			$out[] = 'redirection' === $what ? self::redirection( reset( $units ), $alarm ) : self::group( $what, $units, $alarm, $now, $halt );
		}
		$need   = '' === $need ? self::hole_needs() : $need; // join holes: one backup for both, so it is asked for in one place.
		$backup = GuardNgin_Goes_Backup::items( $need );
		// With an open sign of a break-in nothing goes, so a backup for it has time until the night.
		self::waits_for_backup( '' === $alarm && in_array( self::ID . 'backup', array_column( $backup, 'id' ), true ) );
		return array_values( array_filter( array_merge( $out, $backup ) ) );
	}

	/**
	 * join holes: can this one go at this moment? Not when the last try has not been long ago: the next night does it.
	 *
	 * @param array $u   Unit of plan().
	 * @param int   $now Time.
	 * @return bool
	 */
	private static function is_ready( $u, $now ) {
		return '' === $u['stays'] && self::is_due( $u, $now ) && ! GuardNgin_Clean::runs( $u['slug'] ) && ! GuardNgin_Fix_Log::off( GuardNgin_Clean_List::FIX . $u['slug'] ) && '' === self::stops( $u['slug'], true );
	}

	/**
	 * join holes: a check that a person asked for is over, and it deletes nothing itself. When something can go, the automatic round comes at
	 * once, and not some hours later. Pressed twice, it is still one round. A round that is at work comes to its end first.
	 */
	public static function after_check() {
		if ( GuardNgin_Site::readonly() || GuardNgin_Runner::$timed || '' !== GuardNgin_Clean_Proof::alarm() || '' !== self::halt() ) {
			return;
		}
		$now = time();
		foreach ( (array) self::plan( $now ) as $u ) {
			if ( self::is_ready( $u, $now ) ) {
				GuardNgin_Schedule::early( GuardNgin_Schedule::is_at_work() ? 30 : 1 );
				return;
			}
		}
	}

	/**
	 * join holes: does a known hole wait for a new backup?
	 *
	 * @return string Why, to stand behind "because". Empty = no.
	 */
	private static function hole_needs() {
		if ( ! class_exists( 'GuardNgin_Way_Home', false ) ) {
			return '';
		}
		GuardNgin_Way_Home::load();
		return GuardNgin_Update_Holes::needs_backup();
	}

	/**
	 * A round has looked at everything, and its repairs begin. On a new website the plugins came before the first look for signs of a break-in,
	 * so all of them had to wait. Now that is known: look once more in this round.
	 *
	 * @return bool
	 */
	public static function waited() {
		$all = GuardNgin_Results::results();
		foreach ( isset( $all['updates']['items'] ) ? $all['updates']['items'] : array() as $i ) {
			if ( 0 === strpos( $i['id'], self::ID ) && strpos( $i['detail'], GuardNgin_Clean_Proof::UNKNOWN ) ) {
				return '' === GuardNgin_Clean_Proof::alarm();
			}
		}
		return false;
	}

	/**
	 * Something can go as soon as there is a new backup. Then that backup is made now, and a check comes right after it.
	 *
	 * @param bool|null $set Keep this. Null = only ask.
	 * @return bool
	 */
	public static function waits_for_backup( $set = null ) {
		$is = self::watch();
		if ( null !== $set && $set !== $is['wait'] ) {
			$is['wait'] = $set;
			self::save( $is );
		}
		return (bool) $is['wait'];
	}

	/**
	 * The point for one that goes now.
	 *
	 * @param array $u Unit.
	 * @return array Item.
	 */
	private static function goes_now( $u ) {
		$say = array(
			'manager'     => $u['name'] . ' goes now: a file manager in wp-admin is a way in for hackers',
			'own'         => $u['name'] . ' goes now: ' . ( GuardNgin_Goes_Own::SCHEMA === $u['slug'] ? 'the SEO plugin does its work too' : 'nothing on a page comes from it' ),
			'security'    => $u['name'] . ' goes now: All-In-One Security has its place',
			'cache'       => $u['name'] . ' goes now: WP Rocket has its place',
			'redirection' => 'The old plugin ' . $u['name'] . ' goes now: its redirects are in GuardNgin',
			'off'         => $u['name'] . ' goes now: it is switched off',
			'unneeded'    => $u['name'] . ' goes now: no page uses it',
			'theme'       => 'The theme ' . $u['name'] . ' goes now: nobody uses it',
		);
		if ( GuardNgin_Goes_Page::is( $u['slug'] ) && GuardNgin_Goes_Page::pages() ) {
			$say[ $u['what'] ] = $u['name'] . ' goes now: its page and the links to it go too'; // lane sitemap-page
		}
		return GuardNgin_Tools::item( self::ID . $u['slug'], 'fix', $say[ $u['what'] ], 'Version ' . $u['version'] . '.' . GuardNgin_Goes_Own::names( $u['slug'], ' In it: ' ) . ' GuardNgin makes a copy first, tests the website before and after it, and puts everything back when something is not as before. Undo works for ' . GuardNgin_Clean::DAYS . ' days.', GuardNgin_Clean_List::FIX . $u['slug'] ) + array( 'who' => 'team' ) + ( isset( self::GROUPS[ $u['what'] ] ) ? array( 'fixes' => array( self::FIX . $u['slug'] ) ) : array() );
	}

	/**
	 * The point that says it before, with the buttons "Keep".
	 *
	 * @param string $what  Which group.
	 * @param array  $units Units of plan().
	 * @param string $alarm What stops every clean-up now.
	 * @param int    $now   Time.
	 * @param string $halt  What stops all of them until the next night.
	 * @return array Item.
	 */
	private static function group( $what, $units, $alarm, $now, $halt ) {
		$days  = array();
		$list  = array();
		$waits = '';
		foreach ( $units as $slug => $u ) {
			$days[ $slug ] = self::is_due( $u, $now ) ? '' : wp_date( 'j F Y', $u['night'] );
		}
		$same = 1 === count( array_unique( $days ) ); // Then the title says the day, and not every name again.
		foreach ( $units as $slug => $u ) {
			$off    = GuardNgin_Fix_Log::off( GuardNgin_Clean_List::FIX . $slug );
			$list[] = trim( $u['name'] . ' ' . $u['version'] ) . ( $same || '' === $days[ $slug ] ? '' : ' (' . $days[ $slug ] . ')' ) . ( $off ? ' (the last try was on ' . wp_date( 'j F Y', $off['time'] ) . ': ' . self::bare( $off['message'] ) . ')' : '' );
			$waits  = '' === $waits && isset( $u['waits'] ) ? $u['waits'] : $waits;
		}
		$first = '';
		foreach ( $units as $slug => $u ) {
			if ( '' === $days[ $slug ] ) {
				$first = '';
				break;
			}
			if ( '' === $first || $u['night'] < $first ) {
				$first = $u['night'];
			}
		}
		$halt  = in_array( '', $days, true ) ? $halt : ''; // join holes: the others wait for their own day.
		$soon  = '' !== $waits ? 'after the next backup' : ( '' !== $halt ? 'in the next night' : ( array_filter( array_column( $units, 'soon' ) ) ? 'in the next minutes' : 'with the next check' ) );
		$soon  = '' === $alarm ? $soon : 'when the break-in check is all right';
		$when  = '' === $first || '' !== $alarm ? $soon : ( $same ? 'on ' : 'from ' ) . wp_date( 'j F Y', $first ) . ( $same ? '' : ' on' );
		$title = array(
			'security' => 'Security plugins that All-In-One Security has replaced, and that GuardNgin deletes ',
			'cache'    => 'Cache plugins that WP Rocket has replaced, and that GuardNgin deletes ',
			'manager'  => 'File managers that GuardNgin deletes ',
			'off'      => 'Plugins that are switched off, and that GuardNgin deletes ',
			'unneeded' => 'Plugins that nobody needs here, and that GuardNgin deletes ',
			'theme'    => 'Themes that nobody uses, and that GuardNgin deletes ',
		);
		$one   = 1 === count( $units );
		$say   = array(
			'security' => 'All-In-One Security does their work now.',
			'cache'    => 'WP Rocket does their work now.',
			'manager'  => 'Who gets into wp-admin can change every file of the website with it.',
			'off'      => 'Also a plugin that is off can have holes.',
			'unneeded' => 'The website works without ' . ( $one ? 'it. Before it goes, GuardNgin looks' : 'them. Before one goes, GuardNgin looks' ) . ' whether a page uses it.',
			'theme'    => ( $one ? 'It needs updates, and nobody sees it.' : 'They need updates, and nobody sees them.' ) . ' The active theme, its parent and the newest default theme stay.',
		);
		$fixes = 1 < count( $units ) ? array( self::FIX . self::GROUPS[ $what ] ) : array(); // With one of them the button has its name.
		foreach ( array_keys( $units ) as $slug ) {
			$fixes[] = self::FIX . $slug;
		}
		$detail = $say[ $what ] . ' ' . GuardNgin_Tools::join( $list, 12 ) . '. GuardNgin makes a copy first and tests the website. Undo works for ' . GuardNgin_Clean::DAYS . ' days.'
			. ( '' === $alarm ? ( '' === $waits . $halt ? '' : ' It waits, because ' . ( '' === $waits ? $halt : $waits ) . '.' ) : ' It waits: ' . $alarm );
		return GuardNgin_Tools::item( self::ID . self::GROUPS[ $what ], 'ask', $title[ $what ] . $when . ': ' . count( $units ), $detail ) + array( 'who' => 'team', 'fixes' => $fixes );
	}

	/**
	 * The old plugin Redirection, before it goes: nothing is to do, so the point is green. The button does it at once.
	 *
	 * @param array  $u     Unit.
	 * @param string $alarm What stops every clean-up now, a sentence. Empty = nothing.
	 * @return array Item.
	 */
	private static function redirection( $u, $alarm = '' ) {
		if ( GuardNgin_Redirect_Move::waits() && '' === GuardNgin_Redirect_Move::state()['why'] ) {
			if ( '' !== $alarm ) {
				// join 1517: with an open sign of a break-in it does not go by itself.
				return GuardNgin_Tools::item( self::ID . 'redirection', 'ok', $u['name'] . ' is switched off, and it stays for now', 'GuardNgin has its redirects, and tests the addresses once more. The plugin waits: ' . $alarm ) + array( 'who' => 'team' );
			}
			return GuardNgin_Tools::item( self::ID . 'redirection', 'ok', $u['name'] . ' is switched off and goes by itself', 'GuardNgin has its redirects since ' . wp_date( 'j F Y', GuardNgin_Redirect_Move::since() ) . ', and tests the addresses once more. After that it makes a copy of the plugin and its list, and deletes it.' ) + array( 'fixes' => array( self::FIX . 'redirection' ) );
		}
		$why = isset( $u['waits'] ) ? $u['waits'] : GuardNgin_Redirect_Move::stays();
		if ( '' !== $why ) {
			return GuardNgin_Tools::item( self::ID . 'redirection', isset( $u['waits'] ) ? 'ok' : 'ask', $u['name'] . ' is switched off, and it stays for now', 'It stays, because ' . $why . '.' . ( GuardNgin_Redirect_Move::waits() ? ( GuardNgin_Redirect_Move::soon( GuardNgin_Redirect_Move::state() ) ? ' GuardNgin asks again in the next check.' : ' GuardNgin asks again in a week, or when somebody changes one of these redirects.' ) : '' ) ) + array( 'who' => 'team' );
		}
		if ( '' !== $alarm ) {
			// Nobody knows the day before somebody has answered that sign.
			return GuardNgin_Tools::item( self::ID . 'redirection', 'ok', $u['name'] . ' is switched off, and it stays for now', 'GuardNgin has its redirects. The plugin waits: ' . $alarm ) + array( 'who' => 'team' );
		}
		return GuardNgin_Tools::item( self::ID . 'redirection', 'ok', $u['name'] . ' is switched off and goes ' . ( ! empty( $u['soon'] ) ? 'in the next minutes' : 'by itself' . ( self::is_fast( $u ) ? '' : ' on ' . wp_date( 'j F Y', $u['night'] ) ) ), 'GuardNgin has its redirects since ' . wp_date( 'j F Y', GuardNgin_Redirect_Move::since() ) . '. Before it goes, GuardNgin makes a copy of its list and tests the addresses. The button does the same now.', GuardNgin_Clean_List::FIX . 'redirection' ) + array( 'fixes' => array( self::FIX . 'redirection' ) );
	}

	/**
	 * After a job: the points say at once how it is now. Only points that are there are changed, a new one comes with the next check. But one
	 * that did not go has no point of its own any more: then the point about all of its kind is there at once, with the reason. // join holes
	 *
	 * @param string $slug Name.
	 */
	public static function refresh( $slug ) {
		$all = GuardNgin_Results::results();
		$has = isset( $all['updates']['items'] ) ? array_column( $all['updates']['items'], 'id' ) : array();
		if ( ! preg_grep( '~^updates-~', $has ) ) {
			return;
		}
		$class = GuardNgin_Runner::load( 'updates' );
		$now   = array();
		foreach ( array_filter( array_merge( $class::compare(), self::items() ) ) as $item ) {
			$now[ $item['id'] ] = $item;
		}
		$mine  = preg_grep( '~^' . self::ID . '~', $has );
		$mine  = array_merge( $mine, array_intersect( array( 'updates-inactive', 'updates-not-needed', 'updates-extra-themes' ), $has ) );
		$name  = GuardNgin_Clean_List::one( $slug )['name'];
		$here  = self::units(); // join holes
		$halt  = self::halt();
		foreach ( $mine as $id ) {
			$unit = (string) substr( $id, strlen( self::ID ) );
			if ( isset( $now[ $id ] ) ) {
				GuardNgin_Results::replace( 'updates', $now[ $id ] );
			} elseif ( 0 === strpos( $id, self::ID ) && ( isset( $here[ $unit ] ) || ( null === $here && $unit === $slug ) ) ) {
				$off = GuardNgin_Fix_Log::off( GuardNgin_Clean_List::FIX . $unit );
				if ( $off && 'undone' === $off['why'] && '' === $halt ) {
					// join 1517: a person stopped it or took it back. GuardNgin does not begin again by itself, and the button is there at once.
					GuardNgin_Results::replace( 'updates', GuardNgin_Tools::item( $id, 'info', ( isset( $here[ $unit ] ) ? $here[ $unit ]['name'] : $name ) . ' stays for now', 'Somebody took this back on ' . wp_date( 'j F Y', $off['time'] ) . ', so GuardNgin does not delete it by itself. The button deletes it: GuardNgin makes a copy first and tests the website. Undo works for ' . GuardNgin_Clean::DAYS . ' days.', GuardNgin_Clean_List::FIX . $unit ) );
					continue;
				}
				GuardNgin_Results::replace( 'updates', GuardNgin_Tools::item( $id, 'info', ( isset( $here[ $unit ] ) ? $here[ $unit ]['name'] : $name ) . ' is still on this website', '' !== $halt ? ucfirst( $halt ) . '.' : ( $off && 'failed' === $off['why'] ? $off['message'] : 'The reason is in History. GuardNgin looks at it again with the next check.' ) ) );
			} else {
				$gone = self::is( $unit ) ? GuardNgin_Clean_List::one( $unit )['name'] : $name; // join holes: also what went before this one.
				$say  = array(
					self::ID . ( self::is( $unit ) ? $unit : $slug ) => $gone . ' is not on this website any more',
					self::ID . 'weekly' => 'UpdraftPlus makes a backup every two weeks',
					self::ID . 'backup' => 'No new backup is needed before something is deleted or updated',
				);
				GuardNgin_Results::replace( 'updates', GuardNgin_Tools::item( $id, 'ok', isset( $say[ $id ] ) ? $say[ $id ] : 'Nothing is left here that goes by itself' ) );
			}
		}
		foreach ( self::GROUPS as $group ) {
			isset( $now[ self::ID . $group ] ) && GuardNgin_Results::replace( 'updates', $now[ self::ID . $group ], true );
		}
	}
}
