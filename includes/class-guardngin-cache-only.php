<?php
/**
 * WP Rocket is the only cache plugin of a website. At every check: is there another one that saves pages? Then WP Rocket takes its place
 * in the next night (GuardNgin_Cache_Swap does that), and after that the old plugin goes with what it left, with a copy.
 *
 * Here stands which plugin counts, which one stays, and why. Only what a plugin does here counts, not its name.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-clock.php';

/**
 * Class GuardNgin_Cache_Only
 */
class GuardNgin_Cache_Only {

	/** Name in GuardNgin_Clean_List => plugin. */
	const PLUGINS = array(
		'litespeed'       => 'litespeed-cache/litespeed-cache.php',
		'w3tc'            => 'w3-total-cache/w3-total-cache.php',
		'super-cache'     => 'wp-super-cache/wp-cache.php',
		'fastest-cache'   => 'wp-fastest-cache/wpFastestCache.php',
		'autoptimize'     => 'autoptimize/autoptimize.php',
		'breeze'          => 'breeze/breeze.php',
		'speed-optimizer' => 'sg-cachepress/sg-cachepress.php',
		'hummingbird'     => 'hummingbird-performance/wp-hummingbird.php',
		'cache-enabler'   => 'cache-enabler/cache-enabler.php',
		'comet-cache'     => 'comet-cache/comet-cache.php',
	);

	/**
	 * Others that save pages. GuardNgin does not know their files and settings, so it only names them: nobody has tried the change with
	 * them, and most of them are paid.
	 */
	const OTHERS = array(
		'nitropack/main.php'                            => 'NitroPack',
		'flying-press/flying-press.php'                 => 'FlyingPress',
		'swift-performance/performance.php'             => 'Swift Performance',
		'swift-performance-lite/performance.php'        => 'Swift Performance Lite',
		'powered-cache/powered-cache.php'               => 'Powered Cache',
		'wp-cloudflare-page-cache/wp-cloudflare-super-page-cache.php' => 'Super Page Cache',
		'hyper-cache/plugin.php'                        => 'Hyper Cache',
		'simple-cache/simple-cache.php'                 => 'Simple Cache',
		'surge/surge.php'                               => 'Surge',
		'borlabs-cache/borlabs-cache.php'               => 'Borlabs Cache',
	);

	/**
	 * Pages and files that such a plugin has saved, in wp-content => files. They hold nothing that is not made again, so they go without a
	 * copy as soon as WP Rocket works. A file with another name stays, and its folder too. A PHP file goes only when PHP stops at its first
	 * word, see is_shut(): W3 Total Cache keeps its data in such files.
	 */
	const SAVED = array(
		'cache/page_enhanced'       => '[\w.-]*\.(?:html|xml|json)(?:_gzip|_br|_old)*|\.htaccess',
		'cache/minify'              => '[\w.-]+\.(?:css|js|json)(?:_meta|_gzip|_br|_old)*|\.htaccess|index\.html',
		'cache/db'                  => '[0-9a-f]{32}(?:_old)?\.php|index\.html|\.htaccess',
		'cache/object'              => '[0-9a-f]{32}(?:_old)?\.php|index\.html|\.htaccess',
		'cache/supercache'          => '[\w.-]*\.(?:html|xml|json)(?:\.gz|\.br)?|\.htaccess',
		'cache/all'                 => '[\w.-]*\.(?:html|xml|json)(?:\.gz|\.br)?',
		'cache/wpfc-minified'       => '[\w.-]+\.(?:css|js|html)(?:\.gz|\.br)?',
		'cache/wpfc-mobile-cache'   => '[\w.-]*\.(?:html|xml|json)(?:\.gz|\.br)?',
		'cache/breeze'              => '[\w.-]*\.(?:html|xml|json)(?:\.gz|\.br)?|\.htaccess',
		'cache/breeze-minification' => '[\w.-]+\.(?:css|js|html)(?:\.gz|\.br)?|\.htaccess',
		'cache/breeze-extra'        => '[\w.-]+\.(?:jpe?g|png|webp|gif|html)|\.htaccess',
		'cache/sgo-cache'           => '[\w.-]*\.(?:html|xml|json)(?:\.gz|\.br)?',
		'cache/cache-enabler'       => '[\w.-]*\.(?:html|xml|json)(?:\.gz|\.br|\.webp)*',
		'cache/comet-cache'         => '[\w.-]*\.(?:html|xml|json)(?:\.gz|\.br)?|\.htaccess',
		'wphb-cache'                => '[\w.-]*\.(?:html|xml|json|css|js)(?:\.gz|\.br)?',
		'litespeed/css'             => '[\w.-]+\.css',
		'litespeed/js'              => '[\w.-]+\.js',
		'litespeed/ccss'            => '[\w.-]+\.css',
		'litespeed/ucss'            => '[\w.-]+\.css',
	);

	/** So often in 30 days GuardNgin takes another cache plugin away. After that something on the server brings it back, and a person looks. */
	const MOST = 3;

	/** How a plugin is found in this request, when it is not as in the files. For the tests. @var bool|null */
	public static $varnish = null;

	// ---------------------------------------------------------------- Which one goes?

	/**
	 * Why does this plugin not go by itself?
	 *
	 * @param string $file Plugin file, one of GuardNgin_Cache_Others::ALL. It is active.
	 * @return string Empty = it saves pages here, and WP Rocket takes its place. Else the reason, as a sentence.
	 */
	public static function stays( $file ) {
		$name = GuardNgin_Cache_Others::names( array( $file ) );
		if ( ! GuardNgin_Cache_Others::saves_pages( $file ) ) {
			return $name . ' saves no pages, it only makes CSS and JavaScript files small. So it does not go by itself.';
		}
		if ( false === self::is_used( $file ) ) {
			return 'The page cache of ' . $name . ' is switched off here, so it is used for something else. It does not go by itself.';
		}
		if ( self::is_of_server( $file ) ) {
			return $name . ' also empties the cache that the hosting company has on the server. So it does not go by itself.';
		}
		return '';
	}

	/**
	 * Does this plugin save pages here? Some of them do many other things, and their page cache can be off.
	 *
	 * @param string $file Plugin file.
	 * @return bool|null Null = nobody can say it, or it does nothing else than that.
	 */
	private static function is_used( $file ) {
		$part = static function ( $option, $keys ) {
			$v = get_option( $option );
			foreach ( $keys as $key ) {
				$v = is_array( $v ) && isset( $v[ $key ] ) ? $v[ $key ] : null;
			}
			return null === $v || false === $v && ! $keys ? null : ! in_array( $v, array( false, 0, '0', '', 'off', 'false' ), true );
		};
		switch ( $file ) {
			case self::PLUGINS['litespeed']:
				return $part( 'litespeed.conf.cache', array() );
			case self::PLUGINS['hummingbird']:
				return $part( 'wphb_settings', array( 'page_cache', 'enabled' ) );
			case self::PLUGINS['breeze']:
				return $part( 'breeze_basic_settings', array( 'breeze-active' ) );
			case self::PLUGINS['speed-optimizer']:
				$file   = $part( 'siteground_optimizer_file_caching', array() );
				$server = $part( 'siteground_optimizer_enable_cache', array() );
				return null === $file && null === $server ? null : $file || $server;
			case self::PLUGINS['w3tc']:
				return is_callable( array( '\W3TC\Dispatcher', 'config' ) ) ? (bool) \W3TC\Dispatcher::config()->get_boolean( 'pgcache.enabled' ) : null;
		}
		return null;
	}

	/**
	 * Is it the plugin of the hosting company, which has a cache of its own in front of the website? WP Rocket alone would leave old pages
	 * there.
	 *
	 * @param string $file Plugin file.
	 * @return bool
	 */
	private static function is_of_server( $file ) {
		if ( self::PLUGINS['breeze'] === $file ) {
			return null === self::$varnish ? isset( $_SERVER['HTTP_X_VARNISH'] ) : self::$varnish;
		}
		// The same two signs as in the plugin itself.
		return self::PLUGINS['speed-optimizer'] === $file && ( null === self::$varnish ? GuardNgin_Sight::there( '/etc/yum.repos.d/baseos.repo' ) && GuardNgin_Sight::there( '/Z' ) : self::$varnish );
	}

	/**
	 * The ones that are active and go by themselves.
	 *
	 * @return string[] Plugin files.
	 */
	public static function going() {
		return array_values(
			array_filter(
				GuardNgin_Cache_Others::active(),
				static function ( $file ) {
					return '' === self::stays( $file );
				}
			)
		);
	}

	/**
	 * Where does GuardNgin get WP Rocket from, when it is not on this website? WP Rocket is paid, so its zip is not in this plugin, and
	 * there is no address in this code. A source of our own comes HERE, and only here: this function then gives the path of a zip that was
	 * fetched and checked. What is missing for that day: a step of GuardNgin_Cache_Swap before do_look() that puts it in the folder of plugins.
	 *
	 * @return string Empty = there is no package. That is so today.
	 */
	public static function package() {
		return '';
	}

	// ---------------------------------------------------------------- What goes after the change.

	/**
	 * Did WP Rocket take the place of this plugin, and is it still so? Then the plugin itself may be deleted.
	 *
	 * @param string $slug Name in GuardNgin_Clean_List.
	 * @return bool
	 */
	public static function handed( $slug ) {
		$old = isset( self::PLUGINS[ $slug ] ) ? GuardNgin_Cache_Swap::note() : array();
		return $old && empty( $old['asked'] ) && in_array( self::PLUGINS[ $slug ], $old['old'], true ) && ! GuardNgin_Cache_Swap::is_open()
			&& ! GuardNgin_Tools::active( self::PLUGINS[ $slug ] ) && GuardNgin_Tools::active( GuardNgin_Cache_Others::ROCKET );
	}

	/**
	 * The line in History with the copy of this plugin.
	 *
	 * @param string $file Plugin file.
	 * @return array|null Null = there is none.
	 */
	public static function copy( $file ) {
		$slug = (string) array_search( $file, self::PLUGINS, true );
		$jobs = GuardNgin_Clean::jobs();
		foreach ( array_reverse( GuardNgin_Fix_Log::log() ) as $line ) {
			if ( GuardNgin_Clean_List::FIX . $slug === $line['fix'] && ! $line['undone'] && isset( $line['new']['job'], $jobs[ $line['new']['job'] ] ) && ! empty( $jobs[ $line['new']['job'] ]['whole'] ) ) {
				return $line;
			}
		}
		return null;
	}

	/**
	 * Is GuardNgin_Clean at work, such as on files that come back? The folder of a plugin can be there before its tables and settings are.
	 * Then its timer must be near. WordPress keeps all timers in one option, so a request that writes an old list takes a new timer away.
	 * In a trial the next one was then 30 days away, and Undo waited.
	 *
	 * @return bool
	 */
	public static function comes() {
		if ( GuardNgin_Clean::is_on() ) {
			GuardNgin_Clock::read_timers();
			$next = wp_next_scheduled( GuardNgin_Clean_Timer::HOOK );
			if ( ! $next || $next > time() + 5 * MINUTE_IN_SECONDS ) {
				GuardNgin_Clock::at( GuardNgin_Clean_Timer::HOOK, time() + 10 );
			}
			return true;
		}
		return GuardNgin_Clean::is_half();
	}

	/**
	 * Undo: bring the files of the old plugins back from their copies. The caller has the lock, and asks again until all are there.
	 *
	 * @param string[] $files Plugin files.
	 * @return string|null Empty = all are there. Null = it goes on. Else why it cannot be done.
	 */
	public static function bring( $files ) {
		if ( self::comes() ) {
			return null; // Its own timer goes on, see GuardNgin_Cache_Swap::holds().
		}
		foreach ( $files as $file ) {
			$slug = (string) array_search( $file, self::PLUGINS, true );
			if ( '' !== $slug && GuardNgin_Clean::runs( $slug ) ) {
				return null;
			}
			if ( GuardNgin_Sight::is_file( WP_PLUGIN_DIR . '/' . $file ) ) {
				continue;
			}
			$line = self::copy( $file );
			if ( ! $line ) {
				return 'There is no copy of ' . GuardNgin_Cache_Others::names( array( $file ) ) . ' any more.';
			}
			$r = GuardNgin_Clean::undo( $line );
			$r['ok'] && empty( $r['runs'] ) && GuardNgin_Fixes::taken_back( $line['key'] );
			return $r['ok'] ? null : $r['message'];
		}
		return '';
	}

	/**
	 * Delete what the old plugins have saved. In pieces: it can be many files.
	 *
	 * @param string[] $files Plugin files. They are off.
	 * @return bool Is it done?
	 */
	public static function tidy( $files ) {
		$end = microtime( true ) + 8;
		foreach ( $files as $file ) {
			$slug = (string) array_search( $file, self::PLUGINS, true );
			$of   = array(
				'litespeed'       => 'litespeed/',
				'w3tc'            => 'cache/page_enhanced cache/minify cache/db cache/object',
				'super-cache'     => 'cache/supercache',
				'fastest-cache'   => 'cache/all cache/wpfc-',
				'breeze'          => 'cache/breeze',
				'speed-optimizer' => 'cache/sgo-cache',
				'hummingbird'     => 'wphb-cache',
				'cache-enabler'   => 'cache/cache-enabler',
				'comet-cache'     => 'cache/comet-cache',
			);
			foreach ( isset( $of[ $slug ] ) ? self::SAVED : array() as $path => $rule ) {
				foreach ( explode( ' ', $of[ $slug ] ) as $start ) {
					if ( 0 === strpos( $path, $start ) && ! self::sweep( WP_CONTENT_DIR . '/' . $path, $rule, $end ) ) {
						return false;
					}
				}
			}
		}
		return true;
	}

	/**
	 * Delete the files of one folder that fit, and every folder that is empty then.
	 *
	 * @param string $dir  Folder.
	 * @param string $rule Names of files.
	 * @param float  $end  Stop at this time.
	 * @return bool False = the time was over.
	 */
	private static function sweep( $dir, $rule, $end ) {
		if ( is_link( $dir ) || ! GuardNgin_Sight::is_dir( $dir ) ) {
			return true;
		}
		foreach ( GuardNgin_Sight::names( $dir ) as $name ) {
			if ( microtime( true ) > $end ) {
				return false;
			}
			$path = $dir . '/' . $name;
			if ( is_link( $path ) ) {
				continue;
			}
			if ( is_dir( $path ) ) {
				if ( ! self::sweep( $path, $rule, $end ) ) {
					return false;
				}
			} elseif ( preg_match( '~^(?:' . $rule . ')$~Di', $name ) && ( '.php' !== strtolower( substr( $name, -4 ) ) || self::is_shut( $path ) ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- a saved page; what cannot be deleted stays.
			}
		}
		GuardNgin_Sight::names( $dir ) || @rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
		return true;
	}

	/**
	 * Is this PHP file only data? Then PHP stops in it before anything else. W3 Total Cache writes four bytes with the time before that.
	 *
	 * @param string $file File.
	 * @return bool
	 */
	private static function is_shut( $file ) {
		$head = @file_get_contents( $file, false, null, 0, 18 ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
		return is_string( $head ) && 1 === preg_match( '~^(?:(?!<\?).{4})?<\?php exit; \?>~s', $head );
	}

	/**
	 * After the change: the old plugins go the same day, each with its own line in History and its own copy. The caller has the lock. When PHP
	 * is killed before this, or there is no fresh backup, the next night does it: they are in the list of GuardNgin_Goes now.
	 *
	 * @param string[] $files Plugin files.
	 * @param string   $by    Who began it: automatic, or a person.
	 */
	public static function after( $files, $by ) {
		$auto = 'automatic' === $by;
		if ( $auto && ! GuardNgin_Clock::is_night() ) {
			return; // By itself things are deleted only at night.
		}
		GuardNgin_Goes::look();
		foreach ( $files as $file ) {
			$slug = (string) array_search( $file, self::PLUGINS, true );
			if ( self::handed( $slug ) && '' === GuardNgin_Clean_Proof::alarm() && '' === GuardNgin_Goes::stops( $slug, $auto ) ) {
				GuardNgin_Fixes::apply( GuardNgin_Clean_List::FIX . $slug, $by );
			}
		}
	}

	// ---------------------------------------------------------------- The point.

	/**
	 * Does the change only wait for a fresh backup? Then GuardNgin makes one.
	 *
	 * @return string The reason, to stand behind "because". Empty = no.
	 */
	public static function needs() {
		$why  = '';
		$list = self::going();
		return ! $list || GuardNgin_Cache_Swap::no( $list ) || GuardNgin_Cache_Swap::is_shop( $list ) || self::again() || GuardNgin_Fix_Log::off( GuardNgin_Cache_Swap::FIX ) || GuardNgin_Goes::newest( $why ) ? '' : $why;
	}

	/**
	 * Does another cache plugin come back again and again?
	 *
	 * @return bool
	 */
	public static function again() {
		$n = 0;
		foreach ( GuardNgin_Fix_Log::log() as $line ) {
			$n += GuardNgin_Cache_Swap::FIX === $line['fix'] && 'automatic' === $line['by'] && $line['ok'] && ! $line['undone'] && $line['time'] > time() - 30 * DAY_IN_SECONDS ? 1 : 0;
		}
		return $n >= self::MOST;
	}

	/**
	 * Another cache plugin is on. What does GuardNgin do?
	 *
	 * @return array Items.
	 */
	public static function points() {
		$t    = 'GuardNgin_Tools';
		$id   = 'cache-others';
		$swap = 'GuardNgin_Cache_Swap';
		$team = array( 'who' => 'team' );
		$all  = GuardNgin_Cache_Others::active();
		$both = $t::active( GuardNgin_Cache_Others::ROCKET );
		if ( ! $all ) {
			$odd = array_values( array_filter( array_keys( self::OTHERS ), array( $t, 'active' ) ) );
			$odd = $t::join( array_values( array_intersect_key( self::OTHERS, array_flip( $odd ) ) ), 5 );
			return '' === $odd ? array() : array( $t::item( $id, 'info', ( $both ? 'Two cache plugins are active: WP Rocket and ' : 'Another cache plugin is active: ' ) . $odd, 'WP Rocket is to be the only one. GuardNgin does not know the files and settings of ' . $odd . ', so it changes nothing. A person has to put WP Rocket in its place.' ) + $team );
		}
		$old = self::going();
		if ( ! $old ) {
			$name = GuardNgin_Cache_Others::names( $all );
			$no   = $swap::no( $all );
			$shop = $swap::is_shop( $all );
			$text = implode( ' ', array_map( array( __CLASS__, 'stays' ), $all ) ) . ( $no ? ' ' . $no[0] : ' The button changes it: ' . self::how( $name ) );
			return array( $t::item( $id, 'info', 'Another plugin for speed is active: ' . $name, $text, $no ? '' : ( $shop ? $swap::SHOP : $swap::FIX ) ) + $team );
		}
		$name  = GuardNgin_Cache_Others::names( $old );
		$title = ( $both ? 'Two cache plugins are active: WP Rocket and ' : 'Another cache plugin is active: ' ) . $name;
		$until = 'WP Rocket is to be the only cache plugin. Until then ' . $name . ( count( $old ) > 1 ? ' stay' : ' stays' ) . ' on, so the website is never without a cache. ';
		$no    = $swap::no( $old );
		if ( $no ) {
			return array( $t::item( $id, 'info', $title, $until . $no[0] ) + $team );
		}
		if ( $swap::is_shop( $old ) ) {
			return array( $t::item( $id, 'ask', $title, 'This is a shop, and its object cache belongs to the old plugin: it goes too. Without it a large shop can be slower. ' . self::how( $name ), $swap::SHOP ) );
		}
		$off = GuardNgin_Fix_Log::off( $swap::FIX );
		if ( $off && 'undone' === $off['why'] ) {
			return array( $t::item( $id, 'info', $title, 'Somebody took the change back on ' . wp_date( 'j F Y', $off['time'] ) . ', so GuardNgin does not do it again by itself. The button does it: ' . self::how( $name ), $swap::FIX ) + $team );
		}
		if ( $off && 'failed' === $off['why'] ) {
			return array( $t::item( $id, 'info', $title, $until . 'GuardNgin tried it on ' . wp_date( 'j F Y', $off['time'] ) . ': ' . $off['message'] . ' It tries it again' . ( $off['until'] ? ' on ' . wp_date( 'j F Y', $off['until'] ) : ' later' ) . '.' ) + $team + ( $off['until'] ? array( 'waits' => array( 'until' => $off['until'] ) ) : array() ) );
		}
		if ( self::again() ) {
			return array( $t::item( $id, 'info', $title, 'GuardNgin took another cache plugin away ' . self::MOST . ' times in 30 days, and there is one again. Something on the server or somebody brings it back, so GuardNgin stops here. Ask the hosting company. The button takes it away once more.', $swap::FIX ) + $team );
		}
		$why = '';
		if ( ! GuardNgin_Goes::newest( $why ) ) {
			return array( $t::item( $id, 'info', $title, $until . 'It waits, because ' . $why . '.', $swap::FIX ) + $team + array( 'waits' => true ) ); // fix-160-wait: each hour, see GuardNgin_Runner::waiting().
		}
		return array( $t::item( $id, 'fix', $title, 'GuardNgin does it in the next night. ' . self::how( $name ), $swap::FIX ) + $team );
	}

	/**
	 * How it goes, for a person.
	 *
	 * @param string $name Names of the plugins.
	 * @return string
	 */
	private static function how( $name ) {
		return 'WP Rocket takes the place of ' . $name . ' in small steps, with a test of the website after each one, and it goes back when something is not as before. Then ' . $name . ' goes too, with a copy. Undo works for ' . GuardNgin_Cache_Swap::DAYS . ' days.';
	}
}
