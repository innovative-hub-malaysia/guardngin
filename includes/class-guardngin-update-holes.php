<?php
/**
 * Known security holes are closed by themselves: with the smallest version that has none, with a way back, and only when the website can
 * bear it. This file decides which version that is, and whether anything stands against it. The update itself is made by GuardNgin_Update.
 *
 * It is on at the beginning. "Switch off" counts until somebody switches it on again, also in later versions. The switch for normal updates
 * is another one.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-clock.php';
require_once __DIR__ . '/class-guardngin-errors-known.php';

/**
 * Class GuardNgin_Update_Holes
 */
class GuardNgin_Update_Holes {

	/** Option: start (time when this came to the website), waits (is there an update for the next night?), woo (version of WooCommerce
	 *  whose database step waits for a person), off (file, time, back: a plugin that a person is switching off now, see off()), files: file of a plugin => from (installed version), to (version that closes the hole, empty
	 *  = there is none), package (only for an older version: that address is public), requires, php (what the package says that it needs),
	 *  first (since when this hole can be closed), time (of the question), mark (see mark()), skip (versions whose package was not right), last
	 *  (1 = a version did not work here, so only the newest is left), note. */
	const OPTION = 'guardngin_update_holes';

	/** wordpress.org is asked again after this time. */
	const AGAIN = 7 * DAY_IN_SECONDS;

	/** After so many versions whose package was not right, only the newest is left. */
	const SKIP = 3;

	/** So many holes are closed in one night: each one closes the website for a moment. */
	const A_NIGHT = 3;

	/** These get a night of their own, and nothing else is updated in it. WP Rocket after all others, because all saved pages are made new. */
	const ALONE = array( 'woocommerce/woocommerce.php', 'wp-rocket/wp-rocket.php' );

	/** Paid plugins that the same server always gives out: plugin => domain of its maker. Only plugins whose code was read for this. */
	const MAKERS = array(
		'wp-rocket/wp-rocket.php' => 'wp-rocket.me',
	);

	/** Plugins that keep saved pages. They are never switched off because of a hole: without saved pages the server has to make every page
	 *  for every visitor, and a small one breaks off. */
	const CACHES = array(
		'wp-rocket/wp-rocket.php',
		'litespeed-cache/litespeed-cache.php',
		'w3-total-cache/w3-total-cache.php',
		'wp-super-cache/wp-cache.php',
		'wp-fastest-cache/wpFastestCache.php',
		'sg-cachepress/sg-cachepress.php',
		'cache-enabler/cache-enabler.php',
		'hummingbird-performance/wp-hummingbird.php',
		'breeze/breeze.php',
		'nitropack/main.php',
		'wp-optimize/wp-optimize.php',
		'swift-performance-lite/performance.php',
		'powered-cache/powered-cache.php',
	);

	/** What is kept, read once in a piece of work. @var array|null */
	private static $all = null;

	/** What stands against all of these updates, read once. @var array|null */
	private static $gate = null;

	/** See stops(), read once. @var array|null */
	private static $stops = null;

	/** Read everything again. */
	public static function forget() {
		self::$all   = null;
		self::$gate  = null;
		self::$stops = null;
	}

	/**
	 * What is kept.
	 *
	 * @return array start, waits, woo, files.
	 */
	public static function all() {
		if ( null === self::$all ) {
			$all       = GuardNgin_Lock::fresh( self::OPTION, array() );
			self::$all = ( is_array( $all ) ? $all : array() ) + array( 'start' => 0, 'waits' => 0, 'woo' => '', 'off' => array(), 'files' => array(), 'older' => array() );
		}
		return self::$all;
	}

	/**
	 * Keep it. WordPress reads it at the start of each request together with many others, so wp-admin needs no question of its own for it.
	 *
	 * @param array $all See all().
	 */
	private static function save( $all ) {
		self::$all = $all;
		if ( ! GuardNgin_Site::readonly() ) {
			GuardNgin_Lock::fresh( self::OPTION ); // WordPress compares with the old value, and that must be the one of now.
			update_option( self::OPTION, $all, true );
		}
	}

	/**
	 * May GuardNgin close holes by itself? The owner said yes for all websites, so only "switched off" is written down.
	 *
	 * @return bool
	 */
	public static function is_on() {
		$all = GuardNgin_Lock::fresh( GuardNgin_Update_Plan::OPTION, array() );
		// Something that nobody can read is not a yes.
		return is_array( $all ) && ( ! isset( $all['holes'] ) || (bool) $all['holes'] );
	}

	/**
	 * Switch it.
	 *
	 * @param bool $on On?
	 * @return bool Does the database have it now?
	 */
	public static function turn( $on ) {
		$was = self::is_on();
		update_option( GuardNgin_Update_Plan::OPTION, array( 'holes' => $on ? 1 : 0 ) + GuardNgin_Update_Plan::settings(), false );
		self::forget();
		if ( self::is_on() !== (bool) $on ) {
			return false;
		}
		if ( $was !== (bool) $on ) {
			GuardNgin_Events::add( 'update', 'updates:holes', 'info', $on ? 'GuardNgin closes known security holes by itself from now on' : 'GuardNgin does not close known security holes by itself any more', array( 'on' => (bool) $on ) );
		}
		return true;
	}

	/**
	 * Since when is something updated by itself here? The first night may do it already. GuardNgin_Schedule::upgrade() writes the start down. When that did not happen, it is now.
	 *
	 * @return int
	 */
	public static function from() {
		$all = self::all();
		if ( $all['start'] < 1 || $all['start'] > time() ) {
			self::save( array( 'start' => time() ) + $all );
			$is                 = GuardNgin_Lock::fresh( self::OPTION, array() );
			self::$all['start'] = isset( $is['start'] ) ? (int) $is['start'] : time(); // When the database keeps nothing, this time never comes.
		}
		return self::$all['start'];
	}

	/**
	 * Does the package come from the server of the maker?
	 *
	 * @param string $file    Plugin.
	 * @param string $package Address. It can have the licence in it, so it is never shown or kept.
	 * @return bool
	 */
	public static function is_maker( $file, $package ) {
		if ( ! isset( self::MAKERS[ $file ] ) ) {
			return false;
		}
		$u    = wp_parse_url( (string) $package );
		$host = isset( $u['host'] ) ? strtolower( $u['host'] ) : '';
		$home = self::MAKERS[ $file ];
		return isset( $u['scheme'] ) && 'https' === strtolower( $u['scheme'] ) && ! isset( $u['user'] ) && ! isset( $u['pass'] ) && ! isset( $u['port'] ) && ( $host === $home || substr( $host, -strlen( $home ) - 1 ) === '.' . $home );
	}

	/**
	 * WordPress has no package of a new version. Why? "Licence" is only said where that is known.
	 *
	 * @param string $file Plugin. Empty = a theme.
	 * @return string One or two sentences, without the last full stop.
	 */
	public static function closed( $file ) {
		return isset( self::MAKERS[ $file ] ) ? 'its maker gives the new version only with a valid licence' : 'WordPress does not offer it here. Get it from the maker';
	}

	/**
	 * A short sign for what the choice of a version depends on.
	 *
	 * @param string $key Such as plugin/contact-form-7.
	 * @param string $new Newest version that is offered.
	 * @return string
	 */
	private static function mark( $key, $new ) {
		$kept = GuardNgin_Holes::kept();
		return md5( (string) wp_json_encode( array( isset( $kept[ $key ]['holes'] ) ? $kept[ $key ]['holes'] : null, $new ) ) );
	}

	/**
	 * Does this version close the hole?
	 *
	 * @param string $version Version.
	 * @param array  $hole    Row of GuardNgin_Holes::compare().
	 * @return bool
	 */
	private static function closes( $version, $hole ) {
		return '' !== $hole['fix'] && GuardNgin_Holes::cmp( $version, $hole['fix'], $hole['after'] ? 'gt' : 'ge' );
	}

	/**
	 * The version for this plugin, when it is known.
	 *
	 * @param string $file Plugin.
	 * @param string $from Installed version.
	 * @return array|null to, package, requires, php.
	 */
	public static function goal( $file, $from ) {
		$all = self::all();
		$x   = isset( $all['files'][ $file ] ) ? $all['files'][ $file ] : null;
		return $x && $x['from'] === $from && '' !== $x['to'] ? $x : null;
	}

	/**
	 * Is the version for this hole known?
	 *
	 * @param string $file Plugin.
	 * @param array  $hole Row of GuardNgin_Holes::compare().
	 * @return string Empty = yes, ask = not yet, none = every newer version has a hole too.
	 */
	public static function state( $file, $hole ) {
		$all = self::all();
		$x   = isset( $all['files'][ $file ] ) ? $all['files'][ $file ] : null;
		if ( ! $x || $x['from'] !== $hole['version'] || self::mark( $hole['key'], $hole['new'] ) !== $x['mark'] ) {
			return 'ask';
		}
		return '' === $x['to'] ? 'none' : '';
	}

	/**
	 * Since when can this hole be closed?
	 *
	 * @param string $file Plugin.
	 * @param string $from Installed version.
	 * @return int
	 */
	public static function since( $file, $from ) {
		$all = self::all();
		return isset( $all['files'][ $file ] ) && $all['files'][ $file ]['from'] === $from ? (int) $all['files'][ $file ]['first'] : time();
	}

	/**
	 * Did GuardNgin have enough nights for it? Then a person has to look. As long as it closes others in each night, this one is on its way.
	 *
	 * @param array $x Row of GuardNgin_Update_Plan::all().
	 * @return bool
	 */
	public static function late( $x ) {
		$from = max( self::since( $x['name'], $x['from'] ), self::from() );
		foreach ( 'auto' === $x['how'] || ! empty( $x['night'] ) ? GuardNgin_Window::log() : array() as $l ) {
			$from = 'night' === $l['by'] && ! empty( $l['hole'] ) ? max( $from, $l['end'] ) : $from;
		}
		return time() > $from + GuardNgin_Update_Plan::HOLE_DAYS * DAY_IN_SECONDS;
	}

	/**
	 * It waits for its night. May a person have it now? Not when the version that closes the hole is not known yet, and not when the reason
	 * to wait is one that a click does not change: see stops(), or large tables without a new backup.
	 *
	 * @param array $x Row of GuardNgin_Update_Plan::all().
	 * @return bool
	 */
	public static function at_once( $x ) {
		return 'ask' !== $x['goal'] && GuardNgin_Update_Plan::LATER['large'] !== $x['why'] && ! self::stops();
	}

	/**
	 * In which night is each hole closed by itself?
	 *
	 * @param array $rows Rows of GuardNgin_Update_Plan::all(), in their order.
	 * @return array Plugin => time in that night. What is missing waits for something else than its turn, see why().
	 */
	public static function turns( $rows ) {
		$gate = self::gate();
		if ( '' !== $gate['stop'] . $gate['wait'] ) {
			return array();
		}
		$list = array();
		foreach ( $rows as $x ) {
			if ( $x['hole'] && 'plugin' === $x['kind'] && ( 'auto' === $x['how'] || ! empty( $x['night'] ) || ( 'wait' === $x['how'] && GuardNgin_Update_Plan::NEW_HERE === $x['why'] ) ) ) {
				$list[] = array( 'how' => 'auto', 'night' => 0 ) + $x;
			}
		}
		$from = GuardNgin_Clock::is_quiet() ? time() : GuardNgin_Clock::next();
		$out  = array();
		foreach ( self::nights( $list ) as $x ) {
			$out[ $x['name'] ] = $x['night'] ? $x['start'] : $from;
		}
		return $out;
	}

	/**
	 * What unusual thing holds up this hole?
	 *
	 * @param array $x Row of GuardNgin_Update_Plan::all() that is not in turns().
	 * @return string End of a sentence.
	 */
	public static function why( $x ) {
		$gate = self::gate();
		return '' !== $gate['stop'] ? $gate['stop'] : ( '' !== $gate['wait'] ? $gate['wait'] : $x['why'] );
	}

	/**
	 * What stands against an update at this moment, also against the click of a person who does not know it?
	 *
	 * @return array memory, error, breaks, backup => end of a sentence. Only what is true now.
	 */
	public static function stops() {
		if ( null === self::$stops ) {
			self::$stops = array_filter( array( 'memory' => self::memory(), 'error' => self::broke(), 'breaks' => GuardNgin_Breaks::is_lately() ? 'the website broke off by itself in the last half hour' : '', 'backup' => self::backup() ), 'strlen' );
		}
		return self::$stops;
	}

	/**
	 * Share the holes out over the nights, the most dangerous first: not more than A_NIGHT in one, and the plugins of ALONE each in a night
	 * without anything else. Only what GuardNgin does by itself counts, never the click of a person.
	 *
	 * @param array $rows Rows of GuardNgin_Update_Plan::all(), in their order.
	 * @return array The same. What is not for this night has how = wait, and night: so many nights later.
	 */
	public static function nights( $rows ) {
		$made = 0;  // Holes of this night, or of the one that has just ended.
		$all  = 0;  // Everything that was updated in it.
		$own  = ''; // Who has it alone?
		foreach ( GuardNgin_Window::log() as $l ) {
			if ( 'night' === $l['by'] && 'failed' !== $l['result'] && $l['start'] > time() - 12 * HOUR_IN_SECONDS && ! GuardNgin_Update::never_asked( $l ) ) {
				++$all;
				$made += empty( $l['hole'] ) ? 0 : 1;
				$own   = ! empty( $l['hole'] ) && in_array( $l['name'], self::ALONE, true ) ? $l['title'] : $own;
			}
		}
		$used = $all ? array( '' === $own ? $made : self::A_NIGHT ) : array(); // Night => holes in it.
		// When does night 1 begin? During this night, its own round can still be to come. During the day, the night that has ended is night 0.
		$next = GuardNgin_Clock::is_quiet() ? GuardNgin_Clock::next( time() + 12 * HOUR_IN_SECONDS ) : GuardNgin_Clock::next() + ( $all ? 0 : DAY_IN_SECONDS );
		$todo = array_keys( wp_list_filter( $rows, array( 'how' => 'auto', 'hole' => true ) ) );
		$last = array();
		foreach ( $todo as $n => $i ) {
			if ( GuardNgin_Update_Rocket::is( $rows[ $i ] ) ) {
				unset( $todo[ $n ] );
				$last[] = $i;
			}
		}
		foreach ( array_merge( $todo, $last ) as $i ) {
			$alone = in_array( $rows[ $i ]['name'], self::ALONE, true );
			$night = 0;
			while ( isset( $used[ $night ] ) && ( $alone || $used[ $night ] >= self::A_NIGHT ) ) {
				++$night;
			}
			$used[ $night ] = $alone ? self::A_NIGHT : ( isset( $used[ $night ] ) ? $used[ $night ] : 0 ) + 1;
			if ( $night ) {
				$why        = $alone ? 'it gets a night of its own' . ( in_array( $i, $last, true ) ? ', after all others' : '' ) : 'there are not more than ' . self::A_NIGHT . ' known holes in one night' . ( '' === $own ? '' : ', and ' . $own . ' gets one of its own' );
				$rows[ $i ] = array( 'how' => 'wait', 'why' => $why, 'start' => $next + ( $night - 1 ) * DAY_IN_SECONDS, 'night' => $night ) + $rows[ $i ];
			} elseif ( $alone ) {
				$own = $rows[ $i ]['title'];
			}
		}
		foreach ( '' === $own ? array() : $rows as $i => $x ) {
			if ( 'auto' === $x['how'] && ! $x['hole'] ) {
				$rows[ $i ] = array( 'how' => 'wait', 'why' => $own . ' gets a night of its own', 'start' => $next ) + $x;
			}
		}
		return $rows;
	}

	/**
	 * Find the version for each hole. It only reads and asks.
	 *
	 * @return bool|null Is something new known? Null = the time is over, and there is more to ask.
	 */
	public static function look() {
		if ( GuardNgin_Site::readonly() || GuardNgin_Update::job() ) {
			return false; // While an update is prepared, its version must not change.
		}
		self::forget();
		$all  = self::all();
		$was  = $all;
		$here = array();
		foreach ( GuardNgin_Holes::compare() as $x ) {
			if ( 'plugin' === $x['kind'] && isset( $x['file'] ) ) {
				$here[ $x['file'] ] = $x;
			}
		}
		foreach ( $all['files'] as $file => $x ) {
			// Gone, updated, or no hole any more. No answer of the list changes nothing.
			if ( ! isset( $here[ $file ] ) || $here[ $file ]['version'] !== $x['from'] || 'ok' === $here[ $file ]['state'] ) {
				unset( $all['files'][ $file ] );
			}
		}
		$all['older'] = array_intersect_key( $all['older'], $here ); // join holes
		$todo         = array();
		foreach ( $here as $file => $x ) {
			$maker = self::is_maker( $file, isset( $x['offer']->package ) ? $x['offer']->package : '' );
			if ( 'hit' !== $x['state'] || ! ( $x['org'] || $maker ) || ! GuardNgin_Holes::cmp( '' === $x['new'] ? '0' : $x['new'], $x['version'], 'gt' ) || ! self::closes( $x['new'], $x ) ) {
				continue;
			}
			if ( ! isset( $all['files'][ $file ] ) ) {
				$all['files'][ $file ] = array( 'from' => $x['version'], 'to' => '', 'package' => '', 'requires' => '', 'php' => '', 'first' => time(), 'time' => 0, 'mark' => '', 'skip' => array(), 'last' => 0, 'note' => array() );
			}
			if ( $all['files'][ $file ]['to'] !== $x['new'] && '' !== $all['files'][ $file ]['to'] && self::failed( $file, $all['files'][ $file ]['to'] ) ) {
				$all['files'][ $file ]['last'] = 1;
				$all['files'][ $file ]['mark'] = '';
			}
			if ( self::is_stale( $all['files'][ $file ], $x ) ) {
				$todo[ $file ] = $maker;
			}
		}
		$all === $was || self::save( $all );
		$did = false;
		$bad = 0;
		foreach ( $todo as $file => $maker ) {
			$x   = $here[ $file ];
			$old = $all['files'][ $file ];
			$to  = $maker ? self::newest( $x ) : self::choose( $x, $old['skip'], $old['last'] || count( $old['skip'] ) >= self::SKIP );
			if ( null === $to ) {
				if ( ++$bad >= 2 ) {
					break; // The server does not answer. The next round asks again.
				}
			} else {
				$same                  = $old['to'] === $to[0] ? array() : array( 'requires' => '', 'php' => '', 'note' => array() );
				$all['files'][ $file ] = array( 'to' => $to[0], 'package' => $to[1], 'time' => time(), 'mark' => self::mark( $x['key'], $x['new'] ) ) + $same + $old;
				self::save( $all );
				$did = true;
			}
			if ( ! GuardNgin_Job::more() ) {
				return $bad ? $did : null; // Without an answer the same question would come again and again.
			}
		}
		return $did;
	}

	/**
	 * Has the version to be looked for again?
	 *
	 * @param array $x    What is kept.
	 * @param array $hole Row of GuardNgin_Holes::compare().
	 * @return bool
	 */
	private static function is_stale( $x, $hole ) {
		return self::mark( $hole['key'], $hole['new'] ) !== $x['mark'] || $x['time'] < time() - self::AGAIN || $x['time'] > time();
	}

	/**
	 * Did this version not work here? Only when it was its own fault: a slow server says nothing about it.
	 *
	 * @param string $file    Plugin.
	 * @param string $version Version.
	 * @return bool
	 */
	private static function failed( $file, $version ) {
		$bad = GuardNgin_Update::is_bad( 'plugin', $file, $version );
		// What a person took back stays so: then GuardNgin does not try another version behind their back.
		return $bad && $bad['tries'] >= 99 && empty( $bad['person'] );
	}

	/**
	 * Only the newest version: a maker gives out no other one.
	 *
	 * @param array $hole Row of GuardNgin_Holes::compare().
	 * @return array|null Version and package, see choose().
	 */
	private static function newest( $hole ) {
		$is = GuardNgin_Holes::clean( $hole['key'], $hole['new'] );
		return null === $is ? null : array( $is ? $hole['new'] : '', '' );
	}

	/**
	 * The smallest version that closes the hole and has none itself. When that one did not work here, only the newest is tried after it:
	 * every try closes the website for a moment.
	 *
	 * @param array $hole Row of GuardNgin_Holes::compare().
	 * @param array $skip Versions whose package was not right.
	 * @param bool  $last Only the newest.
	 * @return array|null Version and package. Both empty = there is none. The package of the newest is empty too: WordPress has it.
	 *                    Null = no answer.
	 */
	private static function choose( $hole, $skip, $last ) {
		if ( $last ) {
			return self::newest( $hole );
		}
		$off = '';
		foreach ( array( 'sections', 'reviews', 'screenshots', 'banners', 'icons', 'ratings', 'contributors', 'tags' ) as $f ) {
			$off .= '&request%5Bfields%5D%5B' . $f . '%5D=0';
		}
		list( $code, $json ) = GuardNgin_Holes::get( GuardNgin_Holes::ORG . '?action=plugin_information&request%5Bslug%5D=' . rawurlencode( $hole['slug'] ) . '&request%5Bfields%5D%5Bversions%5D=1' . $off );
		if ( 200 !== $code || ! isset( $json['slug'], $json['versions'] ) || $json['slug'] !== $hole['slug'] || ! is_array( $json['versions'] ) || ! empty( $json['closed'] ) ) {
			return null;
		}
		$all = array();
		foreach ( $json['versions'] as $version => $package ) {
			$version = (string) $version;
			// Only finished versions: no "trunk", and no test version such as 2.0-beta1.
			if ( preg_match( '~^\d+(?:\.\d+)*$~D', $version ) && is_string( $package ) && GuardNgin_Update_Plan::is_home( $package ) && GuardNgin_Holes::cmp( $version, $hole['version'], 'gt' ) && GuardNgin_Holes::cmp( $version, $hole['new'], 'lt' ) ) {
				$all[] = array( $version, $package );
			}
		}
		usort(
			$all,
			static function ( $a, $b ) {
				return GuardNgin_Holes::cmp( $a[0], $b[0], 'lt' ) ? -1 : ( GuardNgin_Holes::cmp( $a[0], $b[0], 'gt' ) ? 1 : 0 );
			}
		);
		$all[] = array( $hole['new'], '' );
		foreach ( $all as $one ) {
			if ( in_array( $one[0], $skip, true ) || ! self::closes( $one[0], $hole ) ) {
				continue;
			}
			$is = GuardNgin_Holes::clean( $hole['key'], $one[0] );
			if ( null === $is ) {
				return null;
			}
			if ( $is ) {
				return $one;
			}
		}
		return array( '', '' );
	}

	/**
	 * Change what is kept about one plugin.
	 *
	 * @param string $file Plugin.
	 * @param array  $more What is new.
	 */
	private static function put( $file, $more ) {
		$all = self::all();
		if ( isset( $all['files'][ $file ] ) ) {
			$all['files'][ $file ] = $more + $all['files'][ $file ];
			self::save( $all );
		}
	}

	/**
	 * The package is not what wordpress.org said: this version is left out, and the next one is looked for.
	 *
	 * @param string $file    Plugin.
	 * @param string $version Version.
	 */
	public static function skip( $file, $version ) {
		$all = self::all();
		$old = isset( $all['files'][ $file ] ) ? $all['files'][ $file ]['skip'] : array();
		self::put( $file, array( 'skip' => array_slice( array_values( array_unique( array_merge( $old, array( $version ) ) ) ), -self::SKIP ), 'mark' => '' ) );
	}

	/**
	 * The package says that it needs a newer PHP or WordPress. wordpress.org tells that only about the newest version.
	 *
	 * @param string $file Plugin.
	 * @param string $php  PHP.
	 * @param string $wp   WordPress.
	 */
	public static function needs( $file, $php, $wp ) {
		self::put( $file, array( 'php' => $php, 'requires' => $wp ) );
	}

	/**
	 * Is this the version that was chosen for a hole? Then what is known about it is kept here, not where the newest versions are.
	 *
	 * @param array      $x    kind, name, to.
	 * @param array|null $more Keep this too.
	 * @return array|null What is kept. Null = it is another version.
	 */
	public static function note( $x, $more = null ) {
		$all = self::all();
		$one = 'plugin' === $x['kind'] && isset( $all['files'][ $x['name'] ] ) ? $all['files'][ $x['name'] ] : null;
		if ( ! $one || '' === $one['to'] || $one['to'] !== $x['to'] ) {
			return null;
		}
		if ( null !== $more ) {
			$one['note'] = $more + $one['note'];
			self::put( $x['name'], array( 'note' => $one['note'] ) );
		}
		return $one['note'];
	}

	/**
	 * What stands against all of these updates on this website?
	 *
	 * @return array click: a person has to do it, and why. wait: it has to wait, and why. stop: PHP has too
	 *               little memory, there is a new error, or the website breaks off at this time. Empty = no.
	 */
	public static function gate() {
		if ( null === self::$gate ) {
			$wait       = self::day();
			$stops      = self::stops() + array( 'memory' => '', 'error' => '', 'breaks' => '', 'backup' => '' );
			$stop       = '' === $stops['memory'] ? $stops['error'] : $stops['memory'];
			$stop       = '' === $stop ? $stops['breaks'] : $stop;
			$wait       = '' === $wait ? $stop : $wait;
			$click      = self::person();
			// join holes: GuardNgin lets UpdraftPlus make a new one, see needs_backup(). A person is needed when nothing can make one, or when
			// the new one did not help.
			$comes      = '' !== $stops['backup'] && GuardNgin_Goes_Backup::comes();
			$wait       = '' === $wait && $comes ? 'GuardNgin needs a new backup first: ' . $stops['backup'] : $wait;
			$click      = '' === $click && ! $comes ? $stops['backup'] : $click;
			self::$gate = array( 'click' => $click, 'wait' => $wait, 'stop' => $stop );
		}
		return self::$gate;
	}

	/**
	 * Has a person set a day without updates for the night of now, or else for the next one? That counts for known holes too. The days of
	 * GuardNgin_Update_Plan::DAYS do not: nobody at this website has chosen them, and everybody can read how to break in.
	 *
	 * @return string End of a sentence. Empty = no.
	 */
	private static function day() {
		$at  = GuardNgin_Clock::is_quiet() ? time() : GuardNgin_Clock::next();
		$day = GuardNgin_Update_Plan::no_day( (array) GuardNgin_Update_Plan::settings()['days'], ( new DateTimeImmutable( '@' . $at ) )->setTimezone( GuardNgin_Clock::here() )->format( 'Y-m-d' ) );
		return '' === $day ? '' : 'a person has set a day without updates: ' . $day;
	}

	/**
	 * Why has a person to do it?
	 *
	 * @return string End of a sentence. Empty = nothing.
	 */
	private static function person() {
		if ( ! self::is_on() ) {
			return 'closing known holes by itself is switched off on this website';
		}
		if ( ! GuardNgin_Update_Plan::knows_night() ) {
			return 'nobody knows when it is night at this website. Choose the city: Settings > General > Timezone';
		}
		return '';
	}

	/**
	 * Is there a complete backup that is not too old, and that can be opened? The same rule as before something is deleted.
	 *
	 * @return string End of a sentence. Empty = yes.
	 */
	private static function backup() {
		$why = '';
		return GuardNgin_Goes::newest( $why ) ? '' : $why;
	}

	/**
	 * join holes: does a known hole wait for a new backup? GuardNgin_Goes::items() asks it, so one place lets UpdraftPlus make it, for what
	 * is deleted and for what is updated.
	 *
	 * @return string Why, to stand behind "because". Empty = no.
	 */
	public static function needs_backup() {
		if ( ! self::is_on() || is_multisite() || '' !== GuardNgin_Update_Plan::blocked() ) {
			return '';
		}
		self::forget();
		if ( self::from() > time() ) {
			return ''; // In the first day nothing is updated. Until the night after it there is time enough, and perhaps the one of the schedule comes before.
		}
		foreach ( GuardNgin_Update_Plan::all() as $x ) {
			if ( ! $x['hole'] || 'plugin' !== $x['kind'] || $x['goes'] || ! in_array( $x['how'], array( 'auto', 'wait', 'click' ), true ) ) {
				continue; // What goes by itself asks for its own backup.
			}
			$stops = self::stops();
			if ( isset( $stops['backup'] ) ) {
				return $stops['backup'];
			}
			if ( '' !== $x['older'] && 'wait' === $x['how'] ) {
				return $x['older'];
			}
			if ( GuardNgin_Update_Plan::LATER['large'] === $x['why'] ) {
				return 'the tables of ' . $x['title'] . ' are too large for a copy, so its update needs a backup of the last 24 hours';
			}
		}
		return '';
	}

	/** So long a hole waits for a backup that has the last change of its plugin. */
	const OLDER = 2 * DAY_IN_SECONDS;

	/**
	 * join holes: was the plugin changed after the newest backup? The same question as before a deletion, but not without end: the time
	 * counts once for each installed version, also when somebody changes the files every day. After that the update begins without it: it
	 * keeps a copy of the old folder anyway.
	 *
	 * @param string $file    Plugin.
	 * @param string $version Installed version.
	 * @return string Why it waits, to stand behind "because". Empty = it does not.
	 */
	public static function older( $file, $version ) {
		$gate = self::gate();
		if ( '' !== $gate['wait'] . $gate['click'] || ! get_option( 'updraft_include_plugins', 1 ) ) {
			return ''; // Something else comes first, or no new backup would have it either.
		}
		$why = GuardNgin_Goes::backup( array( WP_PLUGIN_DIR . '/' . dirname( $file ) ) );
		if ( '' === $why || ! GuardNgin_Goes_Backup::comes() ) {
			return '';
		}
		// Not in "files": the time also begins when look() has not found the version for this hole yet.
		$all = self::all();
		$is  = isset( $all['older'][ $file ] ) ? $all['older'][ $file ] : array( '', 0 );
		if ( $is[0] !== $version || $is[1] < 1 || $is[1] > time() ) {
			$is                    = array( $version, time() );
			$all['older'][ $file ] = $is;
			self::save( $all );
		}
		$from = $is[1];
		return $from > time() - self::OLDER ? $why : '';
	}

	/**
	 * Has PHP enough memory? Without that the website breaks off by itself, and then nobody knows whether an update was the reason.
	 *
	 * @return string End of a sentence. Empty = yes.
	 */
	private static function memory() {
		$r = GuardNgin_Results::results();
		$r = array_column( isset( $r['php']['items'] ) ? $r['php']['items'] : array(), null, 'id' );
		if ( ! isset( $r['php-memory'] ) ) {
			return 'GuardNgin does not know yet whether PHP has enough memory on this website';
		}
		// goes: GuardNgin is just giving it more, and the test of that is not over.
		return in_array( $r['php-memory']['status'], array( 'ok', 'info' ), true ) && empty( $r['php-memory']['goes'] ) ? '' : 'PHP has too little memory on this website';
	}

	/**
	 * Is there a new PHP error since the last update of this night? The pages that GuardNgin opens are only some of them.
	 *
	 * @return string End of a sentence. Empty = no.
	 */
	private static function broke() {
		$last = null;
		foreach ( GuardNgin_Window::log() as $l ) {
			$last = 'night' === $l['by'] && 'failed' !== $l['result'] && $l['end'] > time() - 12 * HOUR_IN_SECONDS ? $l : $last;
		}
		if ( ! $last ) {
			return '';
		}
		$old = array();
		$new = array();
		foreach ( GuardNgin_Sight::aside( array( 'GuardNgin_Errors_Known', 'files' ) )[0] as $file ) {
			$list = GuardNgin_Sight::aside(
				static function () use ( $file ) {
					return GuardNgin_Sight::is_file( $file ) && GuardNgin_Sight::readable( $file ) ? GuardNgin_Errors_Known::read( GuardNgin_Tools::tail( $file, 3 * MB_IN_BYTES ), time() )['list'] : array();
				}
			);
			foreach ( $list as $e ) {
				$sign = preg_replace( '~\d+~', '#', $e['text'] );
				if ( $e['time'] < $last['start'] ) {
					$old[ $sign ] = 1;
				} elseif ( $e['time'] > $last['end'] + ( 'updated' === $last['result'] ? 0 : MINUTE_IN_SECONDS ) ) {
					// A page of a visitor with the version that was taken back can write its error a moment later.
					$new[ $sign ] = 0 === strpos( $e['text'], 'Allowed memory size' );
				}
			}
		}
		if ( in_array( true, $new, true ) ) {
			return 'the memory of PHP was full after the update of ' . $last['title'] . ', so the website is left alone until the next night';
		}
		return array_diff_key( $new, $old ) ? 'there is a new PHP error since the update of ' . $last['title'] . ', so the website is left alone until the next night' : '';
	}

	/**
	 * Is there an update for a night? It is written down, so that wp-admin knows whether it has to notice that somebody works there.
	 *
	 * @return bool
	 */
	public static function waits() {
		$is = false;
		foreach ( self::is_on() ? GuardNgin_Update_Plan::all() : array() as $x ) {
			$is = $is || ( $x['hole'] && in_array( $x['how'], array( 'auto', 'wait' ), true ) );
		}
		$all = self::all();
		if ( (bool) $all['waits'] !== $is ) {
			self::save( array( 'waits' => $is ? 1 : 0 ) + $all );
		}
		return $is;
	}

	/**
	 * Is there something to do in this night?
	 *
	 * @return bool
	 */
	public static function at_work() {
		return ! empty( self::all()['waits'] ) && self::is_on();
	}

	/**
	 * Why can this plugin not be switched off with the button?
	 *
	 * @param string $file Plugin.
	 * @return string End of a sentence. Empty = it can.
	 */
	public static function firm( $file ) {
		if ( in_array( $file, GuardNgin_Way_Home::OWN, true ) ) {
			return 'the website needs it';
		}
		if ( is_multisite() ) {
			return 'in a network of websites that is done for each of them under Plugins';
		}
		if ( ! in_array( $file, (array) GuardNgin_Lock::fresh( 'active_plugins', array() ), true ) ) {
			return 'it is switched off already';
		}
		if ( in_array( $file, self::CACHES, true ) ) {
			return 'without saved pages the server has much more work with every visit, and the website can break off';
		}
		if ( class_exists( 'WP_Plugin_Dependencies' ) ) { // WordPress 6.5.
			WP_Plugin_Dependencies::initialize();
			if ( WP_Plugin_Dependencies::has_active_dependents( $file ) ) {
				return 'other plugins need it: ' . GuardNgin_Tools::join( array_values( WP_Plugin_Dependencies::get_dependent_names( $file ) ), 5 );
			}
		}
		return '';
	}

	/**
	 * A person switches a plugin with a known hole off, because there is no good version. With a look at the pages before and after. When PHP
	 * is killed in between, nobody has looked: then the plugin comes back, see GuardNgin_Way_Home::half().
	 *
	 * @param string $file Plugin.
	 * @return array ok, message.
	 */
	public static function off( $file ) {
		$say  = static function ( $ok, $text ) {
			return array( 'ok' => $ok, 'message' => $text );
		};
		$hole = null;
		foreach ( GuardNgin_Holes::compare() as $x ) {
			$hole = 'plugin' === $x['kind'] && 'hit' === $x['state'] && isset( $x['file'] ) && $x['file'] === $file ? $x : $hole;
		}
		if ( ! $hole ) {
			return $say( false, 'GuardNgin knows no security hole of this plugin any more. Nothing has changed.' );
		}
		$why = self::firm( $file );
		if ( '' !== $why ) {
			return $say( 'it is switched off already' === $why, $hole['name'] . ': ' . $why . '.' );
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		GuardNgin_Update_Parts::about( WP_PLUGIN_DIR . '/' . dirname( $file ) );
		// Not all kinds of pages: a person waits for the answer, and the web server does not wait for ever.
		$urls   = array_intersect_key( GuardNgin_Update_Pages::pages(), array_flip( array( 'home', 'login', 'admin', 'form', 'shop-cart', 'shop-checkout' ) ) );
		$before = array();
		$note   = static function ( $on ) use ( $file ) {
			self::save( array( 'off' => $on ? array( 'file' => $file, 'time' => time() ) : array() ) + self::all() );
		};
		$stop = false;
		try {
			foreach ( GuardNgin_Update_Pages::before( $urls ) as $name => $r ) {
				$before[ $name ] = array( 'own' => 0 ) + $r; // Its own styles have to go.
			}
			if ( ! isset( $before['home'] ) ) {
				return $say( false, $hole['name'] . ' is still on: the server cannot open the home page now, so nobody could see what is missing without it.' );
			}
			$note( true );
			$r = GuardNgin_Plugin_List::change(
				static function () use ( $file ) {
					deactivate_plugins( $file );
				}
			);
			GuardNgin_Window::step( 'off' );
			if ( '' !== $r['stop'] || GuardNgin_Window::is_on( $file ) ) {
				return $say( false, $hole['name'] . ' is still on: ' . ( '' === $r['stop'] ? 'the database did not keep the new list.' : $r['stop'] ) );
			}
			foreach ( $before as $name => $was ) {
				$bad = '';
				for ( $n = 0; $n < 2; $n++ ) {
					$n && sleep( 1 );
					$note( true ); // Still at work.
					$bad = GuardNgin_Update_Pages::worse( $was, GuardNgin_Update_Pages::look( $name, $urls[ $name ], array(), GuardNgin_Update_Pages::WAIT, $was ) );
					if ( '' === $bad ) {
						break;
					}
				}
				if ( '' !== $bad ) {
					$r = GuardNgin_Plugin_List::change(
						static function () use ( $file ) {
							return activate_plugin( $file );
						},
						true
					);
					return $say( false, GuardNgin_Window::is_on( $file ) ? $hole['name'] . ' is on again: without it ' . GuardNgin_Update_Pages::say( $name ) . ' ' . $bad . '. Look for another plugin that does the same.' : $hole['name'] . ' is off now, and without it ' . GuardNgin_Update_Pages::say( $name ) . ' ' . $bad . '. It could not be switched on again: do it under Plugins.' );
				}
			}
		} catch ( Throwable $e ) {
			$stop = true; // The note stays: nobody has looked at the pages to the end, so the plugin comes back as after a kill.
			throw $e;
		} finally {
			$stop || empty( self::all()['off'] ) || $note( false );
			GuardNgin_Update_Pages::logout();
		}
		if ( GuardNgin_Window::is_on( $file ) ) {
			return $say( false, $hole['name'] . ' is on again: somebody else has switched it on.' );
		}
		return $say( true, $hole['name'] . ' is switched off, and the pages open as before. Its settings are still there. Please have a look at the website.' );
	}

	/**
	 * The database step of WooCommerce waits for a person from now on, see GuardNgin_Way_Home::hold(). Or it is done.
	 *
	 * @param string $version Version of WooCommerce. Empty = nothing waits.
	 */
	public static function woo( $version ) {
		$all = self::all();
		if ( $all['woo'] !== $version ) {
			self::save( array( 'woo' => $version ) + $all );
		}
	}
}
