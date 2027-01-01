<?php
/**
 * What GuardNgin knows about other cache plugins: their files, their lines in .htaccess, the pages that they never save, and what
 * stays behind when they are switched off. Measured with the plugins from wordpress.org, each one switched on, off and on again.
 *
 * Every one of them takes its own files and lines away when it is switched off, and most of them are complete again when they are
 * switched on. The few exceptions are here.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Cache_Others
 */
class GuardNgin_Cache_Others {

	/** WP Rocket. */
	const ROCKET = 'wp-rocket/wp-rocket.php';

	/**
	 * Plugin file => name, sign (how its files in wp-content are known), lines (start and end of its blocks in .htaccess), pages
	 * (false = it saves no pages, only CSS and JS files).
	 */
	const ALL = array(
		'litespeed-cache/litespeed-cache.php'        => array(
			'name'  => 'LiteSpeed Cache',
			'sign'  => '~litespeed|lscwp~i',
			'lines' => array( '# BEGIN LSCACHE' => '# END LSCACHE', '# BEGIN NON_LSCACHE' => '# END NON_LSCACHE' ),
		),
		'w3-total-cache/w3-total-cache.php'          => array(
			'name'  => 'W3 Total Cache',
			'sign'  => '~w3tc|W3 Total Cache~i',
			'lines' => array( '# BEGIN W3TC ' => '# END W3TC ' ),
		),
		'wp-super-cache/wp-cache.php'                => array(
			'name'  => 'WP Super Cache',
			'sign'  => '~WP SUPER CACHE|wp-super-cache|WPCACHEHOME~i',
			'lines' => array( '# BEGIN WPSuperCache' => '# END WPSuperCache' ),
		),
		'wp-fastest-cache/wpFastestCache.php'        => array(
			'name'  => 'WP Fastest Cache',
			'sign'  => '~WpFastestCache~i',
			'lines' => array( '# BEGIN WpFastestCache' => '# END WpFastestCache', '# BEGIN GzipWpFastestCache' => '# END GzipWpFastestCache', '# BEGIN LBCWpFastestCache' => '# END LBCWpFastestCache', '# BEGIN WEBPWpFastestCache' => '# END WEBPWpFastestCache' ),
		),
		'autoptimize/autoptimize.php'                => array(
			'name'  => 'Autoptimize',
			'sign'  => '~autoptimize~i',
			'lines' => array(),
			'pages' => false,
		),
		'breeze/breeze.php'                          => array(
			'name'  => 'Breeze',
			'sign'  => '~breeze~i',
			'lines' => array( '#Expires headers configuration added by BREEZE WP CACHE plugin' => '#End of expires headers configuration', '# Begin GzipofBreezeWPCache' => '# End GzipofBreezeWPCache' ),
		),
		'sg-cachepress/sg-cachepress.php'            => array(
			'name'  => 'Speed Optimizer',
			'sign'  => '~sg-cachepress|SG_CachePress|SiteGround~i',
			// These stay in the file when it is switched off. Its block for https has nothing to do with the cache, and is not here.
			'lines' => array( '# Leverage Browser Caching by SG-Optimizer' => '# END LBC', '# GZIP enabled by SG-Optimizer' => '# END GZIP', '# SGO Unset Vary' => '# SGO Unset Vary END' ),
		),
		'hummingbird-performance/wp-hummingbird.php' => array(
			'name'  => 'Hummingbird',
			'sign'  => '~hummingbird~i',
			'lines' => array( '# BEGIN WP-HUMMINGBIRD-' => '# END WP-HUMMINGBIRD-' ),
		),
		'cache-enabler/cache-enabler.php'            => array(
			'name'  => 'Cache Enabler',
			'sign'  => '~cache.enabler~i',
			'lines' => array(),
		),
		'comet-cache/comet-cache.php'                => array(
			'name'  => 'Comet Cache',
			'sign'  => '~comet.?cache~i',
			'lines' => array( '# BEGIN Comet Cache' => '# END Comet Cache' ),
		),
	);

	/**
	 * What stays behind when the plugin is switched off: options (start of the name), files and folders in wp-content, tables
	 * (without the prefix), timers. For the clean-up after the plugin itself is deleted. Nothing of this harms.
	 */
	const LEFT = array(
		'litespeed-cache/litespeed-cache.php'        => array( 'options' => array( 'litespeed.' ), 'files' => array( 'litespeed', '.litespeed_conf.dat' ), 'tables' => array( 'litespeed_url', 'litespeed_url_file' ), 'timers' => array() ),
		'w3-total-cache/w3-total-cache.php'          => array( 'options' => array( 'w3tc_' ), 'files' => array( 'w3tc-config', 'cache/db', 'cache/object', 'cache/page_enhanced', 'cache/config', 'cache/log', 'cache/tmp' ), 'tables' => array(), 'timers' => array() ),
		'wp-super-cache/wp-cache.php'                => array( 'options' => array( 'wpsupercache_' ), 'files' => array( 'wp-cache-config.php' ), 'tables' => array(), 'timers' => array( 'wp_cache_add_site_cache_index' ) ),
		'wp-fastest-cache/wpFastestCache.php'        => array( 'options' => array( 'WpFastestCache' ), 'files' => array( 'cache/tmpWpfc', 'cache/all', 'cache/wpfc-minified' ), 'tables' => array(), 'timers' => array() ),
		'autoptimize/autoptimize.php'                => array( 'options' => array( 'autoptimize_' ), 'files' => array( 'autoptimize_404_handler.php', 'cache/autoptimize', 'uploads/ao_ccss' ), 'tables' => array(), 'timers' => array() ),
		'breeze/breeze.php'                          => array( 'options' => array( 'breeze_' ), 'files' => array( 'breeze-config', 'cache/breeze', 'cache/breeze-minification' ), 'tables' => array(), 'timers' => array( 'breeze_minify_sweep_now' ) ),
		'sg-cachepress/sg-cachepress.php'            => array( 'options' => array( 'siteground_optimizer', 'sg_cachepress', 'sgo_' ), 'files' => array( 'uploads/siteground-optimizer-assets', 'cache/sgo-cache' ), 'tables' => array(), 'timers' => array( 'siteground_optimizer_check_assets_dir', 'siteground_optimizer_clear_cache_dir' ) ),
		'hummingbird-performance/wp-hummingbird.php' => array( 'options' => array( 'wphb_', 'wphb-' ), 'files' => array( 'wphb-cache', 'wphb-logs' ), 'tables' => array(), 'timers' => array( 'wphb_get_delay_js_exclusion' ) ),
		'cache-enabler/cache-enabler.php'            => array( 'options' => array( 'cache_enabler' ), 'files' => array( 'cache/cache-enabler' ), 'tables' => array(), 'timers' => array() ),
		'comet-cache/comet-cache.php'                => array( 'options' => array( 'comet_cache_' ), 'files' => array( 'cache/comet-cache' ), 'tables' => array(), 'timers' => array() ),
	);

	/** The files in wp-content that WordPress loads before the plugins. */
	const EARLY = array( 'advanced-cache.php', 'object-cache.php', 'db.php' );

	/**
	 * The ones that are active here.
	 *
	 * @return string[] Plugin files.
	 */
	public static function active() {
		return array_values( array_filter( array_keys( self::ALL ), array( 'GuardNgin_Tools', 'active' ) ) );
	}

	/**
	 * Names for a person.
	 *
	 * @param string[] $files Plugin files.
	 * @return string
	 */
	public static function names( $files ) {
		$names = array_column( array_intersect_key( self::ALL, array_flip( $files ) ), 'name' );
		$last  = array_pop( $names );
		return $names ? implode( ', ', $names ) . ' and ' . $last : (string) $last;
	}

	/**
	 * Does it save pages, and not only CSS and JS files?
	 *
	 * @param string $file Plugin file.
	 * @return bool
	 */
	public static function saves_pages( $file ) {
		return ! isset( self::ALL[ $file ]['pages'] );
	}

	/**
	 * To whom does a file in wp-content belong that WordPress loads early?
	 *
	 * @param string $name One of EARLY.
	 * @return string|null Plugin file; empty = there is none, or it is empty; other = of somebody else; null = PHP may not read it.
	 */
	public static function owner( $name ) {
		$path = WP_CONTENT_DIR . '/' . $name;
		if ( ! GuardNgin_Sight::there( $path, $sure ) ) {
			return $sure ? '' : null;
		}
		if ( ! GuardNgin_Sight::readable( $path ) ) {
			return null;
		}
		$text = GuardNgin_Sight::text( $path );
		if ( '' === trim( $text ) ) {
			return '';
		}
		if ( false !== strpos( $text, 'WP_ROCKET' ) || false !== stripos( $text, 'wp-rocket' ) ) {
			return self::ROCKET;
		}
		foreach ( self::ALL as $file => $one ) {
			if ( preg_match( $one['sign'], $text ) ) {
				return $file;
			}
		}
		return 'other';
	}

	/**
	 * Take the lines of these plugins out of a .htaccess.
	 *
	 * @param string   $text  Content.
	 * @param string[] $files Plugin files.
	 * @return array The content without them, and the lines themselves.
	 */
	public static function without( $text, $files ) {
		$out = '';
		foreach ( $files as $file ) {
			foreach ( self::ALL[ $file ]['lines'] as $from => $to ) {
				// From its first line to its last one, and only when both are there and no other block begins in between.
				$text = (string) preg_replace_callback(
					'~^[ \t]*' . preg_quote( $from, '~' ) . '.*\R(?:(?![ \t]*(?:' . preg_quote( $from, '~' ) . '|# BEGIN WordPress)).*\R)*?[ \t]*' . preg_quote( $to, '~' ) . '.*(?:\R|\z)~m',
					static function ( $m ) use ( &$out ) {
						$out .= rtrim( $m[0], "\r\n" ) . "\n";
						return '';
					},
					$text
				);
			}
		}
		return array( $out ? preg_replace( '~\A\s+~', '', $text ) : $text, $out );
	}

	/**
	 * Would this plugin delete its settings when it is switched off? Then there is no way back.
	 *
	 * @param string $file Plugin file.
	 * @return bool
	 */
	public static function forgets( $file ) {
		if ( 'hummingbird-performance/wp-hummingbird.php' === $file ) {
			$s = get_option( 'wphb_settings' );
			return ! empty( $s['settings']['remove_settings'] ) || ! empty( $s['settings']['remove_data'] );
		}
		return 'w3-total-cache/w3-total-cache.php' === $file && get_option( 'w3tc_remove_data' );
	}

	/**
	 * What the plugin does not know any more when it was switched off and on again.
	 *
	 * @param string $file Plugin file. It is active.
	 * @return array Empty = it knows everything.
	 */
	public static function keep( $file ) {
		if ( 'wp-super-cache/wp-cache.php' === $file ) {
			return array( 'on' => ! empty( $GLOBALS['cache_enabled'] ) );
		}
		if ( 'hummingbird-performance/wp-hummingbird.php' === $file ) {
			$s = get_option( 'wphb_settings' );
			return array( 'on' => ! empty( $s['page_cache']['enabled'] ) );
		}
		return array();
	}

	/**
	 * Tell it to the plugin again. It is active, and loaded in this request.
	 *
	 * @param string $file Plugin file.
	 * @param array  $kept See keep().
	 */
	public static function give( $file, $kept ) {
		if ( empty( $kept['on'] ) ) {
			return;
		}
		if ( 'wp-super-cache/wp-cache.php' === $file && function_exists( 'wp_cache_enable' ) ) {
			$GLOBALS['cache_enabled'] = false; // In the request in which it went off it believes that it is still on, and would write nothing.
			wp_cache_enable();
		}
		if ( 'hummingbird-performance/wp-hummingbird.php' === $file && is_callable( array( '\Hummingbird\Core\Utils', 'get_module' ) ) ) {
			\Hummingbird\Core\Utils::get_module( 'page_cache' )->toggle_service( true, true );
		}
	}

	/**
	 * Switch it off in its own way.
	 *
	 * W3 Total Cache closes the whole website for that moment. When PHP is killed then, it stays closed for ten minutes. So here it
	 * does the same work without closing it.
	 *
	 * @param string $file Plugin file. It is active, and loaded in this request.
	 */
	public static function off( $file ) {
		$own = 'w3-total-cache/w3-total-cache.php' === $file && is_callable( array( '\W3TC\Dispatcher', 'component' ) );
		if ( $own ) {
			\W3TC\Dispatcher::component( 'Root_Environment' )->fix_after_deactivation();
			wp_clear_scheduled_hook( 'w3tc_imageservice_cron' );
			GuardNgin_Watch::turns( $file, false ); // join 160: no hook says it.
		}
		deactivate_plugins( $file, $own );
	}

	// ---------------------------------------------------------------- Pages that are never saved.

	/**
	 * The pages that the plugin never saves, as WP Rocket writes them.
	 *
	 * @param string $file Plugin file. It is active, and loaded in this request.
	 * @return array rules (for WP Rocket), odd (number of those that GuardNgin cannot translate).
	 */
	public static function never( $file ) {
		$rules = array();
		$odd   = 0;
		foreach ( self::raw( $file ) as $one ) {
			list( $text, $start, $end ) = $one;
			$new = null === $text ? array() : self::rule( $text, $start, $end );
			if ( $new ) {
				$rules = array_merge( $rules, $new );
			} elseif ( null !== $new ) {
				++$odd;
			}
		}
		return array( 'rules' => array_values( array_unique( $rules ) ), 'odd' => $odd );
	}

	/**
	 * What the plugin has in its settings: text (* = anything), is it the start of the address, is it the end. Text null = a rule that
	 * cannot be translated.
	 *
	 * @param string $file Plugin file.
	 * @return array
	 */
	private static function raw( $file ) {
		$out = array();
		$get = static function ( $option, $key = '' ) {
			$v = get_option( $option );
			$v = $key ? ( is_array( $v ) && isset( $v[ $key ] ) ? $v[ $key ] : array() ) : $v;
			return is_string( $v ) ? preg_split( '~\R~', $v ) : (array) $v;
		};
		switch ( $file ) {
			case 'litespeed-cache/litespeed-cache.php':
				$list = json_decode( (string) get_option( 'litespeed.conf.cache-exc' ), true );
				foreach ( is_array( $list ) ? $list : array() as $t ) {
					$out[] = array( trim( (string) $t, '^$' ), '^' === substr( (string) $t, 0, 1 ), '$' === substr( (string) $t, -1 ) );
				}
				break;
			case 'wp-super-cache/wp-cache.php':
				$list = isset( $GLOBALS['cache_rejected_uri'] ) ? (array) $GLOBALS['cache_rejected_uri'] : array();
				$out  = array_map( array( __CLASS__, 'regex' ), $list );
				break;
			case 'w3-total-cache/w3-total-cache.php':
				$list = is_callable( array( '\W3TC\Dispatcher', 'config' ) ) ? (array) \W3TC\Dispatcher::config()->get_array( 'pgcache.reject.uri' ) : array();
				$out  = array_map( array( __CLASS__, 'regex' ), $list );
				break;
			case 'hummingbird-performance/wp-hummingbird.php':
				$s    = get_option( 'wphb_settings' );
				$list = isset( $s['page_cache']['exclude']['url_strings'] ) ? (array) $s['page_cache']['exclude']['url_strings'] : array();
				$out  = array_map( array( __CLASS__, 'regex' ), $list );
				break;
			case 'wp-fastest-cache/wpFastestCache.php':
				$list = json_decode( (string) get_option( 'WpFastestCacheExclude' ), true );
				foreach ( is_array( $list ) ? $list : array() as $r ) {
					if ( ! is_array( $r ) || ! isset( $r['prefix'], $r['content'] ) || ( isset( $r['type'] ) && 'page' !== $r['type'] ) || in_array( $r['prefix'], array( 'googleanalytics', 'googleads', 'facebookclickid', 'yandexclickid' ), true ) ) {
						continue; // Not a page: a browser, a cookie, a file, or an address of an advert.
					}
					$t = trim( (string) $r['content'] );
					if ( 'homepage' === $r['prefix'] ) {
						$out[] = array( '/', true, true );
					} elseif ( 'exact' === $r['prefix'] || 'startwith' === $r['prefix'] ) {
						$out[] = array( '/' . ltrim( $t, '/' ), true, 'exact' === $r['prefix'] );
					} else {
						$out[] = 'contain' === $r['prefix'] ? array( $t, false, false ) : ( 'regex' === $r['prefix'] ? self::regex( $t ) : array( null, false, false ) );
					}
				}
				break;
			case 'breeze/breeze.php':
				foreach ( $get( 'breeze_advanced_settings', 'breeze-exclude-urls' ) as $t ) {
					$t = str_replace( '(.*)', '*', (string) $t );
					// Complete addresses.
					$t     = (string) preg_replace( '~^(?:https?:)?//[^/]+~i', '', $t );
					$out[] = array( $t, true, true );
				}
				break;
			case 'sg-cachepress/sg-cachepress.php':
				foreach ( $get( 'siteground_optimizer_excluded_urls' ) as $t ) {
					// Comes after the address of the home page.
					$out[] = array( self::root() . (string) $t, true, true );
				}
				break;
			case 'cache-enabler/cache-enabler.php':
				$t = implode( $get( 'cache_enabler', 'excluded_page_paths' ) );
				// One rule for all, with a sign at its start and end.
				if ( preg_match( '~^(\W)(.*)\1[a-z]*$~is', $t, $m ) ) {
					$out = preg_match( '~^(\^?)\(([^()]+)\)(\$?)$~', $m[2], $p )
						? array_map(
							static function ( $one ) use ( $p ) {
								return self::regex( $p[1] . $one . $p[3] );
							},
							explode( '|', $p[2] )
						)
						: array( self::regex( $m[2] ) );
				} elseif ( '' !== trim( $t ) ) {
					$out[] = array( null, false, false );
				}
				break;
			case 'comet-cache/comet-cache.php':
				foreach ( $get( 'comet_cache_options', 'exclude_uris' ) as $t ) {
					$t     = trim( (string) $t );
					$out[] = array( str_replace( '**', '*', trim( $t, '^$' ) ), '^' === substr( $t, 0, 1 ), '$' === substr( $t, -1 ) );
				}
				break;
		}
		return array_filter(
			$out,
			static function ( $one ) {
				// WP Rocket never saves these anyway.
				return '' !== $one[0] && ( null === $one[0] || ! preg_match( '~\.(?:php|xml|txt)\b|sitemap|wp-(?:admin|json|login)~i', $one[0] ) );
			}
		);
	}

	/**
	 * A simple regular expression as a text with *.
	 *
	 * @param string $t Expression.
	 * @return array text (null = not a simple one), start, end.
	 */
	private static function regex( $t ) {
		$t    = trim( (string) $t );
		$from = '^' === substr( $t, 0, 1 );
		$to   = '$' === substr( $t, -1 ) && '\\' !== substr( $t, -2, 1 );
		$t    = (string) substr( $t, $from ? 1 : 0, strlen( $t ) - ( $from ? 1 : 0 ) - ( $to ? 1 : 0 ) ); // Null as the length means 0 for PHP 7.4.
		// Such rules of the plugins themselves are known: the caller takes them out by the file name in it.
		if ( preg_match( '~\\\\?\.(?:php|xml|txt)\b|sitemap~i', $t ) ) {
			return array( str_replace( '\\', '', $t ), $from, $to );
		}
		$t = str_replace( array( '(.*)', '.*', '(.+)', '.+', '\/', '\-', '\.', '\_' ), array( '*', '*', '*', '*', '/', '-', '.', '_' ), $t );
		$t = $to || '*' !== substr( $t, -1 ) ? $t : substr( $t, 0, -1 );
		return array( preg_match( '~[\\\\()\[\]{}|?+^$]~', $t ) ? null : $t, $from, $to );
	}

	/**
	 * The folder of a website that is not at the start of its domain.
	 *
	 * @return string Such as /blog, or empty.
	 */
	private static function root() {
		return untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	}

	/**
	 * One rule for WP Rocket: an expression for the whole path, which must begin with a slash. When in doubt it takes in more pages, not
	 * fewer: a page that is not saved is only slower.
	 *
	 * @param string $text  Part of an address, * = anything.
	 * @param bool   $start Is it the start of the address?
	 * @param bool   $end   Is it the end?
	 * @return string[]|null Rules. Empty = it cannot be translated, null = there is nothing to translate.
	 */
	private static function rule( $text, $start, $end ) {
		$text = trim( $text );
		if ( '' === $text ) {
			return null;
		}
		$text = (string) preg_replace_callback(
			'~[\x80-\xff]~',
			static function ( $m ) {
				return strtolower( rawurlencode( $m[0] ) );
			},
			(string) strtok( $text, '?#' )
		);
		if ( ! preg_match( '~^[\w%/.\~*-]+$~', $text ) ) {
			return array();
		}
		$root = self::root();
		if ( $root && ( $text === $root || 0 === strpos( $text, $root . '/' ) ) ) {
			$text = (string) substr( $text, strlen( $root ) );
			$text = '' === $text ? '/' : $text;
		}
		if ( '' === trim( $text, '/*' ) ) {
			// Only the home page can be meant. Everything is no rule.
			return '/' === $text && $start && $end ? array( $root . '/' ) : array();
		}
		$text = (string) preg_replace( '~\*+~', '(.*)', $text );
		if ( $end && '/' === substr( $text, -1 ) ) {
			$text .= '?';
		}
		$tail = $end || '(.*)' === substr( $text, -4 ) ? '' : '(.*)';
		if ( $start ) {
			return array( $root . '/' . ltrim( $text, '/' ) . $tail );
		}
		return '/' === $text[0] ? array( $root . $text . $tail, $root . '/(.*)' . $text . $tail ) : array( $root . '/(.*)' . $text . $tail );
	}
}
