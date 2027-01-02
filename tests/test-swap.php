<?php
/**
 * WP Rocket takes the place of another cache plugin: what is known about the others, the test of the pages, and the steps with a
 * website on which every step can stop. The real plugins were tried on a real WordPress, see QA-CHECKLIST.md.
 *
 * @package GuardNgin
 */

defined( 'WP_CACHE' ) || define( 'WP_CACHE', true );
defined( 'WP_ROCKET_VERSION' ) || define( 'WP_ROCKET_VERSION', '3.18' );
defined( 'WP_ROCKET_CACHE_PATH' ) || define( 'WP_ROCKET_CACHE_PATH', WP_CONTENT_DIR . '/cache/wp-rocket/' );
class_exists( 'GuardNgin_Check_Cache' ) || require GUARDNGIN_DIR . 'includes/checks/cache.php';
foreach ( array(
	'wp_login_url'       => 'return "https://www.example.com/wp-login.php";',
	'get_posts'          => 'return isset( $GLOBALS["pages"] ) ? $GLOBALS["pages"] : array();',
	'set_url_scheme'     => 'return preg_replace( "~^\w+://~", $b . "://", $a );',
	'wp_cache_flush'     => 'return true;',
	'wp_get_themes'      => 'return isset( $GLOBALS["themes"] ) ? $GLOBALS["themes"] : array();',
	'get_plugins'        => 'return isset( $GLOBALS["plugins"] ) ? $GLOBALS["plugins"] : array();', // lane cache-only: no plugin may go here. What goes after the change is in test-cache-only.php.
	'__return_true'      => 'return true;',
	'__return_empty_array' => 'return array();',
	'rocket_init_cache_dir' => 'mkdir( WP_CONTENT_DIR . "/cache/wp-rocket", 0777, true );',
	'rocket_generate_advanced_cache_file' => 'file_put_contents( WP_CONTENT_DIR . "/advanced-cache.php", "<?php // WP_ROCKET" );',
	'site_url'           => 'return "https://www.example.com/" . $a;',
	'get_rocket_option'  => '$s = get_option( "wp_rocket_settings" ); return isset( $s[ $a ] ) ? $s[ $a ] : $b;',
	'activate_plugin'    => 'if ( $GLOBALS["on_activate"] ) { $r = $GLOBALS["on_activate"]( $a ); if ( is_wp_error( $r ) ) { return $r; } } $on = (array) get_option( "active_plugins", array() ); $on[] = $a; sort( $on ); update_option( "active_plugins", $on ); return null;',
	'deactivate_plugins' => 'if ( in_array( $a, $GLOBALS["sticks"], true ) ) { return; } $on = (array) get_option( "active_plugins", array() ); $b || do_action( "deactivated_plugin", $a ); update_option( "active_plugins", array_values( array_diff( $on, (array) $a ) ) );',
) as $name => $code ) {
	if ( ! function_exists( $name ) ) {
		eval( "function $name( \$a = null, \$b = null ) { $code }" );
	}
}
$GLOBALS['on_activate'] = null;
$GLOBALS['sticks']      = array();
if ( ! function_exists( 'get_rocket_htaccess_marker' ) ) {
	function get_rocket_htaccess_marker() {
		return "# Use UTF-8\nAddDefaultCharset UTF-8\n" . ( empty( $GLOBALS['swap']['refuse'] ) ? '' : 'refused' );
	}
}

const SWAP_WPSC   = 'wp-super-cache/wp-cache.php';
const SWAP_LS     = 'litespeed-cache/litespeed-cache.php';
const SWAP_ROCKET = 'wp-rocket/wp-rocket.php';

/**
 * The pages of the website, as a visitor gets them now.
 *
 * @param string $url  Address.
 * @param array  $args Of the request.
 * @return array
 */
function swap_web( $url, $args ) {
	$s   = &$GLOBALS['swap'];
	$say = static function ( $code, $body = '', $headers = array() ) {
		return array( 'code' => $code, 'headers' => $headers, 'body' => $body );
	};
	$s['asked'][] = $url;
	if ( ! empty( $s['slow'] ) ) {
		$GLOBALS['slept'] += min( $s['slow'], $args['timeout'] );
		if ( $s['slow'] > $args['timeout'] ) {
			return new WP_Error( 'x', 'cURL error 28: Operation timed out' );
		}
	}
	$path         = parse_url( $url, PHP_URL_PATH );
	if ( isset( $s['answer'] ) ) {
		$r = $s['answer']( $url, $path );
		if ( null !== $r ) {
			return is_array( $r ) && isset( $r['code'] ) ? $r + array( 'headers' => array(), 'body' => '' ) : $r;
		}
	}
	if ( 0 === strpos( $url, 'http://' ) ) {
		return $say( 301, '', array( 'Location' => 'https://www.example.com/' ) );
	}
	if ( 0 === strpos( $url, 'https://example.com' ) ) {
		return $say( 200, 'another website' );
	}
	$text = (string) @file_get_contents( ABSPATH . '.htaccess' );
	if ( false !== strpos( $path, '/guardngin-try-' ) ) {
		$file = $GLOBALS['uploads'] . substr( $path, strlen( '/wp-content/uploads' ) );
		$text = (string) @file_get_contents( dirname( $file ) . '/.htaccess' );
		if ( strpos( $text, 'refused' ) ) {
			return $say( 500 );
		}
		preg_match( '~X-GuardNgin-Try (\w+)~', $text, $m );
		return $say( 200, (string) @file_get_contents( $file ), $m ? array( 'X-GuardNgin-Try' => $m[1] ) : array() );
	}
	if ( strpos( $text, 'refused' ) ) {
		return $say( 500 );
	}
	if ( preg_match( '~\.(css|js)$~', $path, $m ) ) {
		return $say( 200, 'x', array( 'Content-Type' => 'css' === $m[1] ? 'text/css' : 'text/javascript' ) );
	}
	$rocket = GuardNgin_Tools::active( SWAP_ROCKET ) && false !== strpos( (string) @file_get_contents( WP_CONTENT_DIR . '/advanced-cache.php' ), 'WP_ROCKET' );
	if ( $rocket && false === strpos( $url, 'guardngin=' ) && ! strpos( $path, '.php' ) && empty( $s['saves_nothing'] ) && is_dir( WP_CONTENT_DIR . '/cache/wp-rocket' ) ) {
		@mkdir( WP_CONTENT_DIR . '/cache/wp-rocket/www.example.com', 0777, true );
		file_put_contents( WP_CONTENT_DIR . '/cache/wp-rocket/www.example.com/index-https.html', 'x' );
	}
	return $say( 200, swap_page( $path, $rocket && ! empty( $s['worse'] ) ? $s['worse'] : array() ) );
}

/** One page. */
function swap_page( $path, $is = array() ) {
	$is += array( 'title' => "Page $path", 'text' => str_repeat( 'Some words of the page. ', 40 ), 'form' => '<form action="/">', 'end' => '</html>', 'css' => '/wp-content/themes/x/style.css' );
	return "<html><head><title>{$is['title']}</title><link rel='stylesheet' href='{$is['css']}'><script src=\"https://www.example.com/a.js\"></script><script src='https://other.example/x.js'></script></head><body>{$is['form']}{$is['text']}</body>{$is['end']}";
}

/**
 * A website with one of these plugins switched on. It does with files, lines and settings what the real ones do.
 *
 * @param string[] $on Plugins.
 * @param array    $s  answer, worse, refuse, saves_nothing: see above.
 */
function swap_site( $on = array( SWAP_WPSC ), $s = array() ) {
	wipe( WP_CONTENT_DIR . '/cache' );
	foreach ( array( 'advanced-cache.php', 'object-cache.php', 'db.php', 'wp-cache-config.php' ) as $f ) {
		@unlink( WP_CONTENT_DIR . "/$f" );
	}
	foreach ( array_merge( array( SWAP_ROCKET ), array_keys( GuardNgin_Cache_Others::ALL ) ) as $f ) {
		@mkdir( dirname( WP_PLUGIN_DIR . "/$f" ), 0777, true );
		file_put_contents( WP_PLUGIN_DIR . "/$f", '<?php' );
	}
	@mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
	is_file( ABSPATH . 'wp-admin/includes/admin.php' ) || file_put_contents( ABSPATH . 'wp-admin/includes/admin.php', '<?php' );
	file_put_contents( ABSPATH . 'wp-config.php', "<?php\ndefine( 'DB_NAME', 'x' );\n" );
	chmod( ABSPATH . 'wp-config.php', 0600 );
	file_put_contents( ABSPATH . '.htaccess', "# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n" );
	$_SERVER['SERVER_SOFTWARE'] = 'Apache';
	$GLOBALS['uploads']         = ABSPATH . 'wp-content/uploads';
	@mkdir( $GLOBALS['uploads'], 0777, true );
	$GLOBALS['sticks']          = array();
	$GLOBALS['swap']            = $s + array( 'asked' => array() );
	$GLOBALS['server']          = 'swap_web';
	$GLOBALS['wpdb']            = new Fake_Db();
	$GLOBALS['cron']            = array();
	$GLOBALS['pages']           = array();
	unset( $GLOBALS['cache_enabled'], $GLOBALS['cache_rejected_uri'] );
	$GLOBALS['on_activate']     = 'swap_on';
	$GLOBALS['calm_key']        = true; // For rocket_valid_key() of test-calm.php.
	$GLOBALS['calm_asked']      = 0;
	$GLOBALS['options']         = array( 'active_plugins' => array(), 'wp_rocket_settings' => array( 'version' => '3.18', 'consumer_key' => 'x', 'cache_reject_uri' => array( '/own/(.*)' ) ) );
	swap_hooks();
	foreach ( $on as $f ) {
		activate_plugin( $f );
	}
	$GLOBALS['cache_enabled'] = in_array( SWAP_WPSC, $on, true );
	delete_option( 'guardngin_htaccess_tried' );
}

/** After each new request the hooks are gone. */
function swap_hooks() {
	add_filter( 'deactivated_plugin', 'swap_off' );
}

/** What a plugin does when it is switched on. */
function swap_on( $file ) {
	$early = WP_CONTENT_DIR . '/advanced-cache.php';
	$lines = array( SWAP_LS => "# BEGIN LSCACHE\nRewriteRule .* -\n# END LSCACHE\n", 'sg-cachepress/sg-cachepress.php' => "# GZIP enabled by SG-Optimizer\nx\n# END GZIP\n" );
	if ( ! empty( $GLOBALS['swap']['no_start'] ) && $file === $GLOBALS['swap']['no_start'] ) {
		return new WP_Error( 'x', 'The plugin needs PHP 9.' );
	}
	$text = (string) @file_get_contents( ABSPATH . '.htaccess' );
	if ( isset( $lines[ $file ] ) && false === strpos( $text, $lines[ $file ] ) ) {
		file_put_contents( ABSPATH . '.htaccess', $lines[ $file ] . $text );
	}
	if ( SWAP_ROCKET === $file ) {
		is_dir( WP_CONTENT_DIR . '/cache/wp-rocket' ) || mkdir( WP_CONTENT_DIR . '/cache/wp-rocket', 0777, true );
		file_put_contents( $early, '<?php // WP_ROCKET' );
	} elseif ( SWAP_WPSC === $file && ! is_file( $early ) ) {
		file_put_contents( $early, '<?php // WP SUPER CACHE 1.2' ); // Not when any file is there, also an empty one.
	} elseif ( SWAP_LS === $file ) {
		file_put_contents( $early, '<?php // LiteSpeed' );
		file_put_contents( WP_CONTENT_DIR . '/object-cache.php', '<?php // LiteSpeed object cache' );
	}
	return null;
}

/** What it does when it is switched off. */
function swap_off( $file ) {
	$early = WP_CONTENT_DIR . '/advanced-cache.php';
	if ( ! empty( $GLOBALS['swap']['keeps'] ) && $file === $GLOBALS['swap']['keeps'] ) {
		return;
	}
	chmod( ABSPATH . 'wp-config.php', 0644 ); // Some write it with the usual rights.
	if ( SWAP_ROCKET === $file ) {
		file_put_contents( $early, '' );
		if ( empty( $GLOBALS['swap']['not_loaded'] ) ) {
			file_put_contents( ABSPATH . '.htaccess', preg_replace( '~# BEGIN WP Rocket.*# END WP Rocket\n~s', '', file_get_contents( ABSPATH . '.htaccess' ) ) );
		}
		$GLOBALS['swap']['define'] = apply_filters( 'set_rocket_wp_cache_define', 'false' );
		return;
	}
	is_file( $early ) && unlink( $early );
	if ( SWAP_LS === $file ) {
		is_file( WP_CONTENT_DIR . '/object-cache.php' ) && unlink( WP_CONTENT_DIR . '/object-cache.php' );
		file_put_contents( ABSPATH . '.htaccess', preg_replace( '~# BEGIN LSCACHE.*# END LSCACHE\n~s', '', file_get_contents( ABSPATH . '.htaccess' ) ) );
	}
	if ( SWAP_WPSC === $file ) {
		wipe( WP_CONTENT_DIR . '/cache' ); // As the real one: also what is not its own.
		$GLOBALS['cache_enabled'] = false;
	}
}
if ( ! function_exists( 'wp_cache_enable' ) ) {
	function wp_cache_enable() {
		if ( ! empty( $GLOBALS['cache_enabled'] ) ) {
			return; // As the real one: it looks only at what this request knows.
		}
		$GLOBALS['cache_enabled']  = true;
		$GLOBALS['swap']['wrote'] = true;
	}
}

/**
 * The timer runs again and again, each time in a new request.
 *
 * @param string   $kill   Step in which PHP is killed.
 * @param int      $times  So often.
 * @param callable $before Called before each request, with the step.
 * @return string[] The steps, as they were at the start of each request.
 */
function swap_run( $kill = '', $times = 1, $before = null ) {
	$out = array();
	for ( $n = 0; $n < 60; $n++ ) {
		$s = GuardNgin_Cache_Swap::state( true );
		if ( ! $s || $s['end'] ) {
			break;
		}
		$GLOBALS['memory'] = array();
		$GLOBALS['hooks']  = array();
		swap_hooks();
		$before && $before( $s['stage'] );
		$out[] = $s['stage'];
		if ( wp_next_scheduled( GuardNgin_Cache_Swap::HOOK ) === false ) {
			$out[] = 'NO TIMER';
			break;
		}
		unset( $GLOBALS['cron'][ GuardNgin_Cache_Swap::HOOK ] ); // WordPress takes the timer out before it calls it.
		if ( $kill === $s['stage'] && $times-- > 0 ) {
			// Killed in the middle: what the request had noted at its start stays, and nothing after it.
			if ( $s['at'] && $s['tries'] + 1 >= GuardNgin_Cache_Swap::TRIES ) {
				GuardNgin_Cache_Swap::go_on(); // This one goes back first.
				continue;
			}
			$s['tries'] += $s['at'] ? 1 : 0;
			$s['at']     = time() - 100;
			if ( $GLOBALS['swap_half'] ) {
				$was = $GLOBALS['options'];
				GuardNgin_Cache_Swap::go_on();
				$GLOBALS['options'] = array( 'active_plugins' => $GLOBALS['options']['active_plugins'], 'wp_rocket_settings' => $GLOBALS['options']['wp_rocket_settings'] ) + $was;
			}
			GuardNgin_Sealed::put( 'guardngin_cache_swap', $s, true );
			wp_schedule_single_event( time() + 95, GuardNgin_Cache_Swap::HOOK );
			$out[] = 'KILLED';
			continue;
		}
		GuardNgin_Cache_Swap::go_on();
	}
	return $out;
}
$GLOBALS['swap_half'] = false;

/** The website in short: what is active, whose files, whose lines, rights. */
function swap_is() {
	return array(
		get_option( 'active_plugins' ),
		array_map( array( 'GuardNgin_Cache_Others', 'owner' ), array( 'advanced-cache.php', 'object-cache.php' ) ),
		file_get_contents( ABSPATH . '.htaccess' ),
		substr( sprintf( '%o', fileperms( ABSPATH . 'wp-config.php' ) ), -3 ),
		$GLOBALS['cache_enabled'],
		get_option( 'wp_rocket_settings' )['cache_reject_uri'],
	);
}

group( 'swap: what is known about the others', static function () {
	swap_site( array() );
	same( 'none', array( array(), '' ), array( GuardNgin_Cache_Others::active(), GuardNgin_Cache_Others::names( array() ) ) );
	swap_site( array( 'autoptimize/autoptimize.php', SWAP_WPSC ) );
	same( 'two', array( array( SWAP_WPSC, 'autoptimize/autoptimize.php' ), 'WP Super Cache and Autoptimize' ), array( GuardNgin_Cache_Others::active(), GuardNgin_Cache_Others::names( GuardNgin_Cache_Others::active() ) ) );
	same( 'one that saves no pages', array( true, false ), array_map( array( 'GuardNgin_Cache_Others', 'saves_pages' ), GuardNgin_Cache_Others::active() ) );
	same( 'the clean-up list has every one of them', array_keys( GuardNgin_Cache_Others::ALL ), array_keys( GuardNgin_Cache_Others::LEFT ) );
	$file = WP_CONTENT_DIR . '/advanced-cache.php';
	// First lines of the real files.
	foreach ( array(
		"<?php\n// WP SUPER CACHE 1.2\nfunction wpcache_broken_message() {" => SWAP_WPSC,
		"<?php\n/**\n * File: advanced-cache.php\n *\n * W3 Total Cache advanced cache module." => 'w3-total-cache/w3-total-cache.php',
		"<?php \n\rdefined( 'ABSPATH' ) || exit;\n\rdefine( 'BREEZE_ADVANCED_CACHE', true );" => 'breeze/breeze.php',
		"<?php\n\$files = array(\n\t'/plugins/sg-cachepress/core/Helper/File_Cacher_Trait.php'," => 'sg-cachepress/sg-cachepress.php',
		"<?php\n/**\n * Hummingbird Advanced Tools module\n" => 'hummingbird-performance/wp-hummingbird.php',
		"<?php\n/**\n * The advanced-cache.php drop-in file for Cache Enabler.\n" => 'cache-enabler/cache-enabler.php',
		"<?php\nnamespace WebSharks\\CometCache;\n" => 'comet-cache/comet-cache.php',
		"<?php\ndefine( 'WP_ROCKET_ADVANCED_CACHE', true );" => SWAP_ROCKET,
		"<?php // my own" => 'other',
		" \n" => '',
	) as $text => $owner ) {
		file_put_contents( $file, $text );
		same( "whose file: $owner", $owner, GuardNgin_Cache_Others::owner( 'advanced-cache.php' ) );
	}
	unlink( $file );
	same( 'no file', '', GuardNgin_Cache_Others::owner( 'advanced-cache.php' ) );
	$mine = "# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n";
	$ls   = "# BEGIN LSCACHE\n## LITESPEED WP CACHE PLUGIN\nx\n# END LSCACHE\n# BEGIN NON_LSCACHE\ny\n# END NON_LSCACHE\n";
	same( 'lines of LiteSpeed', array( $mine, $ls ), GuardNgin_Cache_Others::without( "\n$ls\n$mine", array( SWAP_LS ) ) );
	$w3 = "# BEGIN W3TC Browser Cache\r\nx\r\n# END W3TC Browser Cache\r\n# BEGIN W3TC Page Cache core\r\ny\r\n# END W3TC Page Cache core";
	same( 'lines of W3 Total Cache, with other line ends', array( $mine, 2 ), array( GuardNgin_Cache_Others::without( $mine . $w3, array( 'w3-total-cache/w3-total-cache.php' ) )[0], substr_count( GuardNgin_Cache_Others::without( $mine . $w3, array( 'w3-total-cache/w3-total-cache.php' ) )[1], '# BEGIN' ) ) );
	$sg = "# HTTPS forced by SG-Optimizer\nr\n# END HTTPS\n# Leverage Browser Caching by SG-Optimizer\nx\n# END LBC\n# SGO Unset Vary\nv\n# SGO Unset Vary END\n";
	same( 'the lines for https stay', "# HTTPS forced by SG-Optimizer\nr\n# END HTTPS\n$mine", GuardNgin_Cache_Others::without( $sg . $mine, array( 'sg-cachepress/sg-cachepress.php' ) )[0] );
	same( 'a block without its end stays, and what comes after it', array( "# BEGIN LSCACHE\nx\n$mine", '' ), GuardNgin_Cache_Others::without( "# BEGIN LSCACHE\nx\n$mine", array( SWAP_LS ) ) );
	same( 'also when a later block has one', array( "# BEGIN LSCACHE\nx\n$mine# END LSCACHE\n", '' ), GuardNgin_Cache_Others::without( "# BEGIN LSCACHE\nx\n$mine# END LSCACHE\n", array( SWAP_LS ) ) );
	same( 'lines of others are not touched', array( "\n$ls$mine", '' ), GuardNgin_Cache_Others::without( "\n$ls$mine", array( SWAP_WPSC, 'autoptimize/autoptimize.php' ) ) );
	$GLOBALS['options']['wphb_settings'] = array( 'settings' => array( 'remove_settings' => true ) );
	same( 'one that deletes its settings', array( true, false ), array( GuardNgin_Cache_Others::forgets( 'hummingbird-performance/wp-hummingbird.php' ), (bool) GuardNgin_Cache_Others::forgets( SWAP_WPSC ) ) );
} );

group( 'swap: pages that are never saved', static function () {
	$never = static function ( $file, $options ) {
		$GLOBALS['options'] = $options;
		$r                  = GuardNgin_Cache_Others::never( $file );
		return array( $r['rules'], $r['odd'] );
	};
	/** As WP Rocket compares it. */
	$hit = static function ( $rules, $path ) {
		return (bool) preg_match( '#^(' . implode( '|', $rules ) . ')$#i', $path );
	};
	$ls = $never( SWAP_LS, array( 'litespeed.conf.cache-exc' => wp_json_encode( array( '/shop/', '^/exact/$', '^/start', 'end/$', '/größe/', '/x?y=1' ) ) ) );
	same( 'LiteSpeed: nothing left over', 0, $ls[1] );
	foreach ( array( '/shop/' => true, '/en/shop/a/' => true, '/exact/' => true, '/exact/more/' => false, '/start-here/' => true, '/a/start/' => false, '/the-end/' => true, '/end/z/' => false, '/gr%c3%b6%c3%9fe/' => true, '/blog/' => false, '/' => false ) as $path => $is ) {
		same( "LiteSpeed: $path", $is, $hit( $ls[0], $path ) );
	}
	$GLOBALS['cache_rejected_uri'] = array( 'wp-.*\.php', 'index\.php', 'sample-page', '^\/cart\/.*', '(a|b)' );
	$sc                            = $never( SWAP_WPSC, array() );
	unset( $GLOBALS['cache_rejected_uri'] );
	same( 'WP Super Cache: its own rules are not needed, one is too difficult', array( array( '/(.*)sample-page(.*)', '/cart/(.*)' ), 1 ), $sc );
	$fc = $never( 'wp-fastest-cache/wpFastestCache.php', array( 'WpFastestCacheExclude' => wp_json_encode( array( array( 'prefix' => 'startwith', 'content' => 'shop', 'type' => 'page' ), array( 'prefix' => 'exact', 'content' => 'a/b', 'type' => 'page' ), array( 'prefix' => 'homepage', 'content' => '', 'type' => 'page' ), array( 'prefix' => 'contain', 'content' => 'cart', 'type' => 'page' ), array( 'prefix' => 'contain', 'content' => 'woocommerce_items_in_cart', 'type' => 'cookie' ), array( 'prefix' => 'category', 'content' => 'category', 'type' => 'page' ), array( 'prefix' => 'googleanalytics', 'content' => 'utm_', 'type' => 'page' ) ) ) ) );
	same( 'WP Fastest Cache', array( array( '/shop(.*)', '/a/b', '/', '/(.*)cart(.*)' ), 1 ), $fc );
	same( 'Breeze: complete addresses', array( array( '/shop/?', '/x/(.*)' ), 0 ), $never( 'breeze/breeze.php', array( 'breeze_advanced_settings' => array( 'breeze-exclude-urls' => array( 'https://www.example.com/shop/', 'https://www.example.com/x/(.*)' ) ) ) ) );
	same( 'Speed Optimizer', array( array( '/shop/?', '/x/(.*)' ), 0 ), $never( 'sg-cachepress/sg-cachepress.php', array( 'siteground_optimizer_excluded_urls' => array( '/shop/', '/x/*' ) ) ) );
	same( 'Hummingbird', array( array( '/(.*)shop(.*)' ), 0 ), $never( 'hummingbird-performance/wp-hummingbird.php', array( 'wphb_settings' => array( 'page_cache' => array( 'exclude' => array( 'url_strings' => array( 'wp-.*\.php', 'sitemap[^\/.]*\.(?:xml|xsl)', 'shop' ) ) ) ) ) ) );
	same( 'Cache Enabler: one rule for all', array( array( '/shop/(.*)', '/a(.*)' ), 0 ), $never( 'cache-enabler/cache-enabler.php', array( 'cache_enabler' => array( 'excluded_page_paths' => '/^(\/shop\/|\/a)/' ) ) ) );
	same( 'Cache Enabler: a difficult one', array( array(), 1 ), $never( 'cache-enabler/cache-enabler.php', array( 'cache_enabler' => array( 'excluded_page_paths' => '/^\/(shop|a)\/[0-9]+/' ) ) ) );
	same( 'Comet Cache', array( array( '/shop/(.*)', '/(.*)/shop/(.*)' ), 0 ), $never( 'comet-cache/comet-cache.php', array( 'comet_cache_options' => array( 'exclude_uris' => "/shop/\n" ) ) ) );
	same( 'a rule for everything is no rule', array( array(), 2 ), $never( SWAP_LS, array( 'litespeed.conf.cache-exc' => '["/","*"]' ) ) );
	same( 'nothing set', array( array(), 0 ), $never( SWAP_LS, array( 'litespeed.conf.cache-exc' => '[]' ) ) );
	$GLOBALS['home'] = 'https://www.example.com/blog';
	$ls              = $never( SWAP_LS, array( 'litespeed.conf.cache-exc' => '["/blog/shop/","^/blog/a/$","x"]' ) );
	$sg              = $never( 'sg-cachepress/sg-cachepress.php', array( 'siteground_optimizer_excluded_urls' => array( '/shop/' ) ) );
	unset( $GLOBALS['home'] );
	same( 'a website in a folder', array( array( '/blog/shop/(.*)', '/blog/(.*)/shop/(.*)', '/blog/a/?', '/blog/(.*)x(.*)' ), array( '/blog/shop/?' ) ), array( $ls[0], $sg[0] ) );
} );

group( 'swap: the test of the pages', static function () {
	swap_site( array() );
	$go = static function ( $was = null, $max = 40 ) {
		$t = GuardNgin_Page_Test::start( $was );
		for ( $n = 1; $n <= $max; $n++ ) {
			$t = json_decode( json_encode( $t ), true ); // Only what can be saved.
			$r = GuardNgin_Page_Test::go( $t );
			if ( null !== $r ) {
				return array( $r, $n );
			}
		}
		return array( null, $n );
	};
	list( $was, $n ) = $go();
	same( 'before: in one request', 1, $n );
	same( 'before: these pages', array( 'home', 'login', 'door-http', 'door-www' ), array_keys( $was ) );
	same( 'before: good', array( true, true, true, false ), array_values( array_column( $was, 'good' ) ) );
	same( 'before: no text of a page is kept', false, strpos( json_encode( $was ), 'words' ) );
	$asked = array_count_values( array_map( static function ( $u ) { return preg_replace( '~guardngin=\d+~', 'x', $u ); }, $GLOBALS['swap']['asked'] ) );
	same( 'every page past the cache and twice as a visitor', array( 1, 2 ), array( $asked['https://www.example.com/?x'], $asked['https://www.example.com/'] ) );
	same( 'files of other websites are not asked', 0, count( preg_grep( '~other\.example~', $GLOBALS['swap']['asked'] ) ) );
	same( 'the same: nothing is worse', array( '', 1 ), $go( $was ) );
	GuardNgin_Page_Test::$soft = -1;
	list( $slow, $n ) = $go();
	list( $r, $m )    = $go( $was );
	GuardNgin_Page_Test::$soft = GuardNgin_Page_Test::SOFT;
	same( 'in many short requests the same', array( $was, true, '', true ), array( $slow, $n > 6, $r, $m > 6 ) );
	$is = static function ( $worse, $answer = null ) use ( $go, $was ) {
		$GLOBALS['swap']['answer'] = $answer ? $answer : static function ( $url, $path ) use ( $worse ) {
			return '/' === $path && 0 === strpos( $url, 'https://www.' ) ? array( 'code' => 200, 'body' => swap_page( $path, $worse ) ) : null;
		};
		return $go( $was )[0];
	};
	same( 'another title', 'The home page has another title now.', $is( array( 'title' => 'Hacked' ) ) );
	same( 'a form less', 'The home page has a form less now.', $is( array( 'form' => '' ) ) );
	same( 'half the text', 'The home page has much less text now.', $is( array( 'text' => 'Short.' ) ) );
	same( 'cut off', 'The home page is not complete any more.', $is( array( 'end' => '' ) ) );
	same( 'an error of PHP in it', 'The home page is not complete any more.', $is( array( 'text' => '<b>Fatal error</b>: x' ) ) );
	same( 'more text is not worse', '', $is( array( 'text' => str_repeat( 'More words of the page. ', 90 ) ) ) );
	same( 'text in a script does not count', 'The home page has much less text now.', $is( array( 'text' => '<script>' . str_repeat( 'x ', 900 ) . '</script>' ) ) );
	same( 'an error', 'The home page has an error now (500).', $is( null, static function ( $u, $p ) { return '/' === $p ? array( 'code' => 500 ) : null; } ) );
	same( 'only the saved page is bad', 'The home page is not complete any more.', $is( null, static function ( $u, $p ) { return 'https://www.example.com/' === $u ? array( 'code' => 200, 'body' => '' ) : null; } ) );
	same( 'the login page', 'The login page has an error now (404).', $is( null, static function ( $u, $p ) { return '/wp-login.php' === $p ? array( 'code' => 404 ) : null; } ) );
	same( 'http does not lead to https any more', 'The address without https does not lead to the real address any more.', $is( null, static function ( $u ) { return 0 === strpos( $u, 'http://' ) ? array( 'code' => 200, 'body' => 'x' ) : null; } ) );
	same( 'a new CSS file that is not there', 'A CSS file of the home page cannot be opened.', $is( null, static function ( $u, $p ) {
		return '/' === $p && 0 === strpos( $u, 'https://www.' ) ? array( 'code' => 200, 'body' => swap_page( $p, array( 'css' => '/wp-content/cache/min/new.css' ) ) ) : ( strpos( $u, 'new.css' ) ? array( 'code' => 404 ) : null );
	} ) );
	same( 'a CSS file that is a page', 'A CSS file of the home page cannot be opened.', $is( null, static function ( $u, $p ) {
		return strpos( $u, 'style.css' ) ? array( 'code' => 200, 'headers' => array( 'Content-Type' => 'text/html; charset=UTF-8' ), 'body' => 'x' ) : null;
	} ) );
	same( 'no answer', 'The home page gave no answer.', $is( null, static function ( $u, $p ) { return '/' === $p ? new WP_Error( 'x', 'timed out' ) : null; } ) );
	// A server that is only busy for a moment.
	$GLOBALS['busy'] = 2;
	same( 'busy for a moment', '', $is( null, static function ( $u, $p ) { return '/' === $p && $GLOBALS['busy']-- > 0 ? array( 'code' => 503 ) : null; } ) );
	// What was broken before does not count.
	$GLOBALS['swap']['answer'] = static function ( $u, $p ) { return '/wp-login.php' === $p || strpos( $u, 'style.css' ) ? array( 'code' => 404 ) : null; };
	list( $was ) = $go();
	same( 'broken before', array( false, 1 ), array( $was['login']['good'], count( $was['home']['bad'] ) ) );
	same( 'and still: not worse', '', $go( $was )[0] );
	$n                         = 0;
	$GLOBALS['swap']['answer'] = static function ( $u, $p ) use ( &$n ) { return '/' === $p ? array( 'code' => 200, 'body' => swap_page( $p, array( 'title' => 'Visitor ' . ++$n ) ) ) : null; };
	list( $was ) = $go();
	same( 'a title that is always another one is not compared', array( null, '' ), array( $was['home']['title'], $go( $was )[0] ) );
	$GLOBALS['swap']['answer'] = static function ( $u, $p ) { return '/' === $p ? array( 'code' => 403 ) : null; };
	same( 'a website that does not answer GuardNgin', 'The home page gives no good answer to GuardNgin.', $go()[0] );
} );

group( 'swap: can it be done?', static function () {
	swap_site();
	$no = static function () {
		return GuardNgin_Cache_Swap::no( GuardNgin_Cache_Others::active() );
	};
	same( 'yes', array(), $no() );
	$GLOBALS['stub_multisite'] = true;
	same( 'not in a network', 'team', $no()[1] );
	$GLOBALS['stub_multisite'] = false;
	unset( $GLOBALS['options']['wp_rocket_settings']['consumer_key'] );
	same( 'no licence', array( 'WP Rocket is installed, but it has no licence on this website.', 'team' ), $no() );
	file_put_contents( WP_PLUGIN_DIR . '/wp-rocket/licence-data.php', '<?php' );
	same( 'the file with the licence is enough', array(), $no() );
	unlink( WP_PLUGIN_DIR . '/wp-rocket/licence-data.php' );
	unlink( WP_PLUGIN_DIR . '/' . SWAP_ROCKET );
	same( 'not installed', array( 'WP Rocket is not installed on this website, and GuardNgin has no package of it.', 'team' ), $no() );
	swap_site();
	file_put_contents( WP_CONTENT_DIR . '/advanced-cache.php', '<?php // my own' );
	same( 'a file of somebody else', 'team', $no()[1] );
	swap_site( array( 'hummingbird-performance/wp-hummingbird.php' ) );
	$GLOBALS['options']['wphb_settings'] = array( 'settings' => array( 'remove_data' => true ) );
	same( 'one that deletes its settings: a person can change that', '', $no()[1] );
	swap_site( array( SWAP_LS ) );
	$GLOBALS['options']['litespeed.conf.cdn-quic'] = '1';
	same( 'visitors come through QUIC.cloud', 'team', $no()[1] );
	swap_site();
	chmod( ABSPATH . 'wp-config.php', 0400 );
	same( 'wp-config.php cannot be changed', 'team', $no()[1] );
	chmod( ABSPATH . 'wp-config.php', 0600 );
	$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.2';
	same( 'Nginx does not need .htaccess', array(), $no() );
	foreach ( array( SWAP_WPSC => 'cache-swap', SWAP_LS => 'cache-swap' ) as $file => $fix ) {
		swap_site( array( $file ) );
		$i = GuardNgin_Check_Cache::others()[0];
		same( "point: $file", array( 'cache-others', 'info', $fix, array() ), array( $i['id'], $i['status'], $i['fix'], GuardNgin_Check_Cache::plugin() ) );
	}
	swap_site( array( SWAP_WPSC, SWAP_ROCKET ) );
	$i = GuardNgin_Check_Cache::others()[0];
	same( 'point: two that save pages', array( 'info', 'Two cache plugins are active: WP Rocket and WP Super Cache' ), array( $i['status'], $i['title'] ) );
	swap_site( array( 'autoptimize/autoptimize.php', SWAP_ROCKET ) );
	same( 'point: one that saves no pages', 'info', GuardNgin_Check_Cache::others()[0]['status'] );
	swap_site( array() );
	same( 'point: none', array( array(), 'cache-works' ), array( GuardNgin_Check_Cache::others(), GuardNgin_Check_Cache::plugin()[0]['id'] ) );
	swap_site();
	unset( $GLOBALS['options']['wp_rocket_settings']['consumer_key'] );
	$i = GuardNgin_Check_Cache::others()[0];
	same( 'point: work for the team, without a button', array( 'team', '' ), array( $i['who'], $i['fix'] ) );
	if ( class_exists( 'WooCommerce', false ) ) {
		swap_site( array( SWAP_LS ) );
		same( 'a shop with an object cache: its own question', array( 'cache-swap-shop', false ), array( GuardNgin_Check_Cache::others()[0]['fix'], GuardNgin_Fixes::apply( 'cache-swap', 'x' )['ok'] ) );
	}
} );

group( 'swap: there and back', static function () {
	foreach ( array( array( SWAP_WPSC ), array( SWAP_LS ), array( 'cache-enabler/cache-enabler.php', 'sg-cachepress/sg-cachepress.php' ) ) as $old ) {
		swap_site( $old );
		$name                                                 = implode( ' ', $old );
		$GLOBALS['options']['litespeed.conf.cache-exc'] = '["^/shop/$"]';
		$before                                               = swap_is();
		$fix = class_exists( 'WooCommerce', false ) && $before[1][1] ? 'cache-swap-shop' : 'cache-swap';
		$r   = GuardNgin_Fixes::apply( $fix, 'Anna' );
		same( "$name: started", true, $r['ok'] );
		same( "$name: nothing happened yet", $before, swap_is() );
		$log = GuardNgin_Fixes::log();
		same( "$name: no Undo yet, and History says so", array( false, 'Not finished yet.' ), array( GuardNgin_Fixes::undo( end( $log )['key'] )['ok'], substr( GuardNgin_Fixes::unfinished( end( $log ) ), 0, 17 ) ) );
		same( "$name: not twice", false, GuardNgin_Fixes::apply( $fix, 'Anna' )['ok'] );
		$steps = swap_run();
		same( "$name: every step once", array( 'look', 'off', 'clean', 'bare', 'on', 'set', 'try', 'lines', 'full', 'tidy', 'end' ), $steps );
		$is = swap_is();
		same( "$name: WP Rocket alone", array( array( SWAP_ROCKET ), array( SWAP_ROCKET, '' ), '600' ), array( $is[0], $is[1], $is[3] ) );
		same( "$name: its lines, and none of the old one", "# BEGIN WP Rocket\n# Use UTF-8\nAddDefaultCharset UTF-8\n# END WP Rocket\n# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n", $is[2] );
		same( "$name: the pages that are never saved", SWAP_LS === $old[0] ? array( '/own/(.*)', '/shop/?' ) : array( '/own/(.*)' ), $is[5] );
		$log  = GuardNgin_Fixes::log();
		$line = end( $log );
		same( "$name: History", array( true, true ), array( $line['ok'], false !== strpos( $line['message'], 'WP Rocket works in its place' ) ) );
		same( "$name: no timer is left", false, wp_next_scheduled( GuardNgin_Cache_Swap::HOOK ) );
		$r = GuardNgin_Fixes::undo( $line['key'] );
		same( "$name: Undo", true, $r['ok'] );
		same( "$name: Undo, every step once", array( 'files', 'before', 'back', 'back_on', 'back_set', 'back_test', 'back_end' ), swap_run() );
		same( "$name: exactly as before", $before, swap_is() );
		same( "$name: WP Rocket leaves WP_CACHE for the old plugin, when that needs it", SWAP_WPSC === $old[0] || SWAP_LS === $old[0] ? 'true' : 'false', $GLOBALS['swap']['define'] );
		same( "$name: all is well", true, GuardNgin_Cache_Swap::state( true )['ok'] );
	}
	// Slow pages: a new .htaccess counts after 12 seconds, and one request has 18.
	foreach ( array( 0.8, 1.5, 3 ) as $slow ) {
		swap_site( array( 'sg-cachepress/sg-cachepress.php' ), array( 'slow' => $slow ) );
		$before = swap_is();
		GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
		$steps = swap_run();
		same( "slow, $slow s for a page: each change of .htaccess at the first try", array( 1, 1, array( SWAP_ROCKET ) ), array( count( array_keys( $steps, 'clean', true ) ), count( array_keys( $steps, 'lines', true ) ), swap_is()[0] ) );
		$log = GuardNgin_Fixes::log();
		GuardNgin_Fixes::undo( end( $log )['key'] );
		swap_run();
		same( "slow, $slow s for a page: back", $before, swap_is() );
	}
	// WP Rocket was active too: only the other one goes, and its Undo leaves WP Rocket on.
	swap_site( array( SWAP_WPSC, SWAP_ROCKET ) );
	$GLOBALS['swap']['define'] = '';
	$before = swap_is();
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	same( 'both active: no step switches WP Rocket on', false, in_array( 'on', swap_run(), true ) );
	same( 'both active: WP Rocket alone, with its lines, and it saves pages', array( array( SWAP_ROCKET ), 1, true ), array( swap_is()[0], substr_count( swap_is()[2], '# BEGIN WP Rocket' ), GuardNgin_Cache_Swap::state( true )['ok'] ) );
	$log = GuardNgin_Fixes::log();
	GuardNgin_Fixes::undo( end( $log )['key'] );
	swap_run();
	same( 'both active: both again, and WP Rocket was never off', array( array( SWAP_ROCKET, SWAP_WPSC ), '' ), array( swap_is()[0], $GLOBALS['swap']['define'] ) );
	same( 'both active: its lines are as before', $before[2], swap_is()[2] );
	foreach ( array( '', "# BEGIN WP Rocket v3.8\n# An older version\n# END WP Rocket\n" ) as $block ) {
		swap_site( array( SWAP_WPSC, SWAP_ROCKET ), array( 'saves_nothing' => true ) );
		file_put_contents( ABSPATH . '.htaccess', $block . file_get_contents( ABSPATH . '.htaccess' ) );
		$before = swap_is();
		GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
		swap_run();
		same( 'both active, and it does not work: the lines of before' . ( $block ? ' (older ones)' : '' ), array( false, $before[2] ), array( GuardNgin_Cache_Swap::state( true )['ok'], swap_is()[2] ) );
	}
	// The old plugin was deleted.
	swap_site();
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	swap_run();
	unlink( WP_PLUGIN_DIR . '/' . SWAP_WPSC );
	$log = GuardNgin_Fixes::log();
	same( 'Undo without the old plugin', array( false, array( SWAP_ROCKET ) ), array( GuardNgin_Fixes::undo( end( $log )['key'] )['ok'], swap_is()[0] ) );
} );

group( 'swap: it goes back by itself', static function () {
	$bad = static function ( $name, $s, $say, $old = array( SWAP_WPSC ), $during = null ) {
		swap_site( $old, $s );
		$before = swap_is();
		GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
		if ( SWAP_LS === $old[0] && class_exists( 'WooCommerce', false ) ) {
			GuardNgin_Fixes::apply( 'cache-swap-shop', 'Anna' );
		}
		swap_run( '', 1, $during );
		$s = GuardNgin_Cache_Swap::state( true );
		same( "$name: as before", $before, swap_is() );
		same( "$name: says why", array( false, true ), array( $s['ok'], false !== strpos( $s['why'], $say ) ) );
		false === strpos( $s['why'], $say ) && print( $s['why'] . "\n" );
		$log = GuardNgin_Fixes::log();
		same( "$name: a line without Undo", array( false, false ), array( end( $log )['ok'], GuardNgin_Fixes::undo( end( $log )['key'] )['ok'] ) );
		same( "$name: the point says it", true, false !== strpos( GuardNgin_Check_Cache::others()[0]['detail'], $say ) );
	};
	$bad( 'a page is worse', array( 'worse' => array( 'text' => 'x' ) ), 'has much less text now' );
	$bad( 'the server refuses the lines', array( 'refuse' => true ), 'does not accept the lines' );
	$bad( 'it saves nothing', array( 'saves_nothing' => true ), 'does not save any page' );
	$bad( 'WP Rocket does not start', array( 'no_start' => SWAP_ROCKET ), 'needs PHP 9' );
	$bad( 'the website gives no answer', array( 'answer' => static function () { return new WP_Error( 'x', 'closed' ); } ), 'Nothing was changed' );
	$bad( 'it breaks without the old plugin', array( 'answer' => static function ( $u, $p ) { return '/' === $p && ! GuardNgin_Tools::active( SWAP_LS ) ? array( 'code' => 500 ) : null; } ), 'Without the old plugin: The home page has an error', array( SWAP_LS ) );
	$bad( 'the old plugin leaves its file', array( 'keeps' => SWAP_WPSC ), 'advanced-cache.php' );
	swap_site();
	$GLOBALS['sticks'] = array( SWAP_WPSC );
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	swap_run();
	same( 'the old plugin cannot be switched off', true, false !== strpos( GuardNgin_Cache_Swap::state( true )['why'], 'could not be switched off' ) );
	// Somebody changes it back in the meantime.
	swap_site();
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	swap_run( '', 1, static function ( $stage ) { 'clean' === $stage && activate_plugin( SWAP_WPSC ); } );
	same( 'somebody switches it on again', array( array( SWAP_WPSC ), true ), array( swap_is()[0], false !== strpos( GuardNgin_Cache_Swap::state( true )['why'], 'Somebody switched' ) ) );
	// The old plugin cannot come back: that is not called "as before".
	swap_site( array( SWAP_WPSC ), array( 'worse' => array( 'text' => 'x' ) ) );
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	swap_run( '', 1, static function ( $stage ) { 'back_on' === $stage && $GLOBALS['swap']['no_start'] = SWAP_WPSC; } );
	$why = GuardNgin_Cache_Swap::state( true )['why'];
	same( 'it cannot come back', array( true, false ), array( false !== strpos( $why, 'is not on again' ), strpos( $why, 'as before' ) ) );
	// Another program has the file of WP Rocket at the moment when it has to go: it stays, and that is said.
	swap_site( array( 'sg-cachepress/sg-cachepress.php' ), array( 'worse' => array( 'text' => 'x' ) ) );
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	$h = null;
	swap_run( '', 1, static function ( $stage ) use ( &$h ) {
		if ( 'back_on' === $stage && ! $h ) {
			file_put_contents( WP_CONTENT_DIR . '/advanced-cache.php', '<?php // WP_ROCKET' );
			$h = fopen( WP_CONTENT_DIR . '/advanced-cache.php', 'rb' );
			flock( $h, LOCK_EX );
		}
	} );
	$h && fclose( $h );
	$why = GuardNgin_Cache_Swap::state( true )['why'];
	same( 'the file of WP Rocket is locked: it stays, and it is said', array( true, 1, false, array( 'sg-cachepress/sg-cachepress.php' ) ), array( is_file( WP_CONTENT_DIR . '/advanced-cache.php' ), substr_count( $why, 'advanced-cache.php of WP Rocket could not be deleted' ), strpos( $why, 'as before' ), swap_is()[0] ) );
} );

group( 'swap: a website that gives no answer any more', static function () {
	/** From this step on every question waits in vain. Gives the steps after it, and the seconds of the longest request. */
	$go = static function ( $stage, $old, $undo = false, $how = null ) {
		swap_site( $old );
		$before = swap_is();
		GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
		class_exists( 'WooCommerce', false ) && SWAP_LS === $old[0] && GuardNgin_Fixes::apply( 'cache-swap-shop', 'Anna' );
		if ( $undo ) {
			swap_run();
			$log = GuardNgin_Fixes::log();
			GuardNgin_Fixes::undo( end( $log )['key'] );
		}
		$at    = $GLOBALS['slept'];
		$long  = 0;
		$is    = false;
		$tick  = static function ( $now = '' ) use ( &$at, &$long, &$is, $stage, $how ) {
			$long = max( $long, $GLOBALS['slept'] - $at );
			if ( ! $is && $now === $stage ) {
				$is = true;
				if ( $how ) {
					$GLOBALS['swap']['answer'] = $how;
				} else {
					$GLOBALS['swap']['slow'] = 99;
				}
			}
			$at = $GLOBALS['slept'];
		};
		$steps = swap_run( '', 1, $tick );
		$tick();
		return array( array_slice( $steps, (int) array_search( $stage, $steps, true ) ), $long, $before, GuardNgin_Cache_Swap::state( true ) );
	};
	$back = array( 'back', 'back_on', 'back_set', 'back_test', 'back_end' );
	foreach ( array( 'look' => array( 'look', 'nothing' ), 'clean' => array_merge( array( 'clean' ), $back ), 'bare' => array_merge( array( 'bare' ), $back ), 'try' => array_merge( array( 'try' ), $back ), 'lines' => array_merge( array( 'lines' ), $back ), 'full' => array_merge( array( 'full' ), $back ) ) as $stage => $want ) {
		foreach ( array( 'without lines' => array( SWAP_WPSC ), 'with lines' => array( 'sg-cachepress/sg-cachepress.php' ) ) as $name => $old ) {
			if ( 'clean' === $stage && 'with lines' !== $name ) {
				continue; // It asks nothing then.
			}
			list( $steps, $long, $before, $s ) = $go( $stage, $old );
			same( "no answer in $stage, $name: one try, then the way back", $want, $steps );
			same( "no answer in $stage, $name: as before", $before, swap_is() );
			same( "no answer in $stage, $name: no request is longer than 30 s", true, $long <= 30 );
			same( "no answer in $stage, $name: it says so", array( false, true, 'look' !== $stage, false ), array( $s['ok'], false !== strpos( $s['why'], 'The website gave GuardNgin no answer, so nobody could test it.' ), false !== strpos( $s['why'], 'Nobody could test the website after the way back. Look at it now.' ), strpos( $s['why'], 'is as before' ) ) );
		}
	}
	foreach ( array( 'before' => array( 'before' ) + array( 1 => 'back' ), 'back_set' => array( 'back_set' ), 'back_test' => array( 'back_test' ) ) as $stage => $first ) {
		foreach ( array( SWAP_WPSC, 'sg-cachepress/sg-cachepress.php' ) as $old ) {
			list( $steps, $long, $before, $s ) = $go( $stage, array( $old ), true );
			same( "Undo of $old, no answer in $stage: no step twice", array( count( array_unique( $steps ) ), 'back_end' ), array( count( $steps ), end( $steps ) ) );
			same( "Undo of $old, no answer in $stage: the old plugin is back as before", array( $before, true ), array( swap_is(), $long <= 30 ) );
			same( "Undo of $old, no answer in $stage: it says so", true, false !== strpos( $s['why'], 'Nobody could test the website after the way back.' ) );
		}
	}
	// Only one question had no answer: the server started again. And a server that has too much work says so.
	$n = 0;
	foreach ( array( 'one question' => array( static function () use ( &$n ) {
		return 1 === ++$n ? new WP_Error( 'x', 'closed' ) : null;
	}, array( 'bare', 'bare', 'on' ) ), 'too much work' => array( static function () use ( &$n ) {
		return ++$n < 3 ? array( 'code' => 503 ) : null;
	}, array( 'bare', 'bare', 'bare' ) ) ) as $name => $one ) {
		$n = 0;
		list( $steps, , , $s ) = $go( 'bare', array( SWAP_WPSC ), false, $one[0] );
		same( "$name: it goes on", array( $one[1], true, array( SWAP_ROCKET ) ), array( array_slice( $steps, 0, 3 ), $s['ok'], swap_is()[0] ) );
	}
	// WP Rocket was not loaded when it was switched off, so its lines are still there. They go without another long test.
	swap_site();
	$before = swap_is();
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	$at   = 0;
	$long = null;
	swap_run( '', 1, static function ( $stage ) use ( &$at, &$long ) {
		if ( 'full' === $stage ) {
			$GLOBALS['swap'] = array( 'slow' => 99, 'not_loaded' => true ) + $GLOBALS['swap'];
		}
		$long = 'back_test' === $stage ? $GLOBALS['slept'] - $at : $long;
		$at   = $GLOBALS['slept'];
	} );
	same( 'the lines of WP Rocket go with one short question', array( $before, true ), array( swap_is(), null !== $long && $long <= 7 ) );
	// It answers again on the way back: then the pages are tested as always.
	$n = 0;
	list( $steps, , $before, $s ) = $go( 'full', array( SWAP_WPSC ), false, static function () use ( &$n ) {
		return 0 === strpos( GuardNgin_Cache_Swap::state( true )['stage'], 'back' ) ? null : new WP_Error( 'x', 'closed' );
	} );
	same( 'it answers again on the way back', array( $before, true ), array( swap_is(), false !== strpos( $s['why'], 'WP Super Cache is on again, and WP Rocket is off. The website is as before.' ) ) );
	// Switched off on such a website: the lines of the old plugin are back, although nobody can test them.
	swap_site( array( 'sg-cachepress/sg-cachepress.php' ) );
	$before = swap_is();
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	swap_run( '', 1, static function ( $stage ) {
		if ( 'full' === $stage ) {
			$GLOBALS['swap']['slow'] = 99;
			$GLOBALS['swap']['not_loaded'] = true;
			GuardNgin_Cache_Swap::leave();
		}
	} );
	same( 'switched off without any answer: as before', array( $before, array() ), array( swap_is(), GuardNgin_Cache_Swap::state( true ) ) );
} );

group( 'swap: switched off when everything is done, or when nothing was', static function () {
	foreach ( array( 'end', 'tidy' ) as $at ) {
		swap_site();
		GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
		swap_run( '', 1, static function ( $stage ) use ( $at ) {
			if ( $at === $stage ) {
				GuardNgin_Cache_Swap::leave();
			}
		} );
		same( "in $at: WP Rocket stays, with its Undo", array( array( SWAP_ROCKET ), array(), true ), array( swap_is()[0], GuardNgin_Cache_Swap::state( true ), is_array( GuardNgin_Sealed::read( GuardNgin_Cache_Swap::OLD ) ) ) );
	}
	swap_site();
	$before = swap_is();
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	GuardNgin_Sealed::put( GuardNgin_Cache_Swap::OLD, array( 'time' => 5, 'old' => array( 'x/x.php' ) ) );
	swap_run( '', 1, static function ( $stage ) {
		if ( 'look' === $stage ) {
			GuardNgin_Cache_Swap::leave();
		}
	} );
	same( 'in look: nothing was changed, and the note of an earlier change stays', array( $before, 5 ), array( swap_is(), GuardNgin_Sealed::read( GuardNgin_Cache_Swap::OLD )['time'] ?? 0 ) );
	// PHP stopped three times in the last step: everything works, so there is no way back.
	swap_site();
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	$steps = swap_run( 'end', 3 );
	same( 'killed three times in the last step: it still ends well', array( array( SWAP_ROCKET ), false ), array( swap_is()[0], in_array( 'back', $steps, true ) ) );
} );

group( 'swap: killed in every step', static function () {
	foreach ( array( false, true ) as $half ) {
		$GLOBALS['swap_half'] = $half; // The work of the step was done, or nothing of it.
		foreach ( array( 'look', 'off', 'clean', 'bare', 'on', 'set', 'try', 'lines', 'full', 'end' ) as $stage ) {
			swap_site();
			GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
			$steps = swap_run( $stage );
			$is    = swap_is();
			same( "killed once in $stage" . ( $half ? ' after the work' : '' ), array( true, false, array( SWAP_ROCKET ), array( SWAP_ROCKET, '' ), 1, true ), array( in_array( 'KILLED', $steps, true ), in_array( 'NO TIMER', $steps, true ), $is[0], $is[1], substr_count( $is[2], '# BEGIN WP Rocket' ), GuardNgin_Cache_Swap::state( true )['ok'] ) );
		}
		foreach ( array( 'off', 'clean', 'bare', 'on', 'set', 'try', 'lines', 'full' ) as $stage ) {
			swap_site();
			$before = swap_is();
			GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
			swap_run( $stage, 3 );
			same( "killed always in $stage" . ( $half ? ' after the work' : '' ) . ': back', array( $before, false ), array( swap_is(), GuardNgin_Cache_Swap::state( true )['ok'] ) );
		}
		foreach ( array( 'before', 'back', 'back_on', 'back_set', 'back_test', 'back_end' ) as $stage ) {
			swap_site();
			$before = swap_is();
			GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
			swap_run();
			$log = GuardNgin_Fixes::log();
			GuardNgin_Fixes::undo( end( $log )['key'] );
			swap_run( $stage );
			same( "Undo killed in $stage" . ( $half ? ' after the work' : '' ), array( $before, true ), array( swap_is(), GuardNgin_Cache_Swap::state( true )['ok'] ) );
		}
	}
	$GLOBALS['swap_half'] = false;
	// The timer got lost: the next request plans it again, but not while a step can still be running.
	swap_site();
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	$GLOBALS['cron'] = array();
	GuardNgin_Cache_Swap::watch();
	same( 'a lost timer', true, false !== wp_next_scheduled( GuardNgin_Cache_Swap::HOOK ) );
	$GLOBALS['cron'] = array();
	GuardNgin_Sealed::put( 'guardngin_cache_swap', array( 'at' => time() ) + get_option( 'guardngin_cache_swap' ), true );
	GuardNgin_Cache_Swap::watch();
	same( 'a step that is running', false, wp_next_scheduled( GuardNgin_Cache_Swap::HOOK ) );
	same( 'WP Rocket does not write its lines by itself in the meantime', true, apply_filters( 'rocket_disable_htaccess', false ) );
	// Another request has the lock.
	GuardNgin_Sealed::put( 'guardngin_cache_swap', array( 'at' => 0 ) + get_option( 'guardngin_cache_swap' ), true );
	$lock = GuardNgin_Lock::take();
	GuardNgin_Cache_Swap::go_on();
	same( 'two at the same time: the second one waits', array( 'look', true ), array( GuardNgin_Cache_Swap::state( true )['stage'], false !== wp_next_scheduled( GuardNgin_Cache_Swap::HOOK ) ) );
	GuardNgin_Lock::give( $lock );
	unset( $_SERVER['SERVER_SOFTWARE'] );
	GuardNgin_Cache_Swap::go_on();
	same( 'not without a web server', array( 'look', true ), array( GuardNgin_Cache_Swap::state( true )['stage'], false !== wp_next_scheduled( GuardNgin_Cache_Swap::HOOK ) ) );
} );

group( 'swap: somebody changes the list of plugins in the same moment', static function () {
	$mine = array( GUARDNGIN_BASENAME, 'hello/hello.php' );
	/** Up to the end. $does = what the other request does, while this plugin is switched off or on. */
	$go = static function ( $plugin, $does, $config = '' ) use ( $mine ) {
		swap_site();
		$config && file_put_contents( ABSPATH . 'wp-config.php', $config );
		$GLOBALS['options']['active_plugins'] = array_merge( $mine, $GLOBALS['options']['active_plugins'] );
		$before                               = swap_is();
		GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
		$once                   = static function ( $file ) use ( $plugin, &$does ) {
			if ( $file === $plugin && $does ) {
				$do   = $does;
				$does = null;
				$do();
			}
		};
		$GLOBALS['on_activate'] = static function ( $file ) use ( $once ) {
			$once( $file );
			return swap_on( $file );
		};
		swap_run( '', 1, static function () use ( $once ) {
			$GLOBALS['cache'] = array(); // Each request remembers the options.
			GuardNgin_Plugin_List::begin();
			add_action( 'deactivated_plugin', $once );
		} );
		$GLOBALS['cache']          = null;
		GuardNgin_Plugin_List::$on = false;
		$is                        = swap_is();
		sort( $is[0] );
		sort( $before[0] );
		return array( $before, $is );
	};
	$takes = static function ( $file ) {
		return static function () use ( $file ) {
			$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( $file ) ) );
		};
	};
	$GLOBALS['at_start'] = array( 'active_plugins' );
	foreach ( array( SWAP_WPSC => 'the old plugin goes off', SWAP_ROCKET => 'WP Rocket goes on' ) as $plugin => $when ) {
		list( $before, $is ) = $go( $plugin, $takes( GUARDNGIN_BASENAME ) );
		$before[0]           = array_values( array_diff( $before[0], array( GUARDNGIN_BASENAME ) ) );
		same( "GuardNgin is switched off while $when: it stays off, and all is as before", array( $before, false, false ), array( $is, get_option( 'guardngin_cache_swap' ), wp_next_scheduled( GuardNgin_Cache_Swap::HOOK ) ) );

		list( $before, $is ) = $go( $plugin, $takes( 'hello/hello.php' ) );
		same( "another plugin is switched off while $when: it stays off, and the change comes to its end", array( array( GUARDNGIN_BASENAME, SWAP_ROCKET ), true ), array( $is[0], GuardNgin_Cache_Swap::state( true )['ok'] ) );
	}

	// The other request has read the list before the old plugin went off, and writes it after that. So the list says that it is on, but its
	// files are gone.
	list( $before, $is ) = $go( SWAP_ROCKET, static function () {
		$GLOBALS['options']['active_plugins'] = array( SWAP_WPSC );
	} );
	$before[0] = array( SWAP_WPSC );
	same( 'the old list of the other request brings the old plugin back: it gets its files again', array( $before, false ), array( $is, get_option( 'guardngin_cache_swap' ) ) );
	// The old plugin takes its line out of wp-config.php, and in the same request it does not write it again.
	$config = ABSPATH . 'wp-config.php';
	foreach ( array(
		'the line'                => array( "<?php\ndefine('WP_CACHE', true);\ndefine( 'DB_NAME', 'x' );\n", '' ),
		'the line, set to false'  => array( "<?php\ndefine( 'DB_NAME', 'x' );\ndefine( \"WP_CACHE\", TRUE ); // x\n", "define( 'WP_CACHE', false );" ),
		'more in the first line'  => array( "<?php /* a */\ndefine('WP_CACHE', true);\n", '' ),
		'no line before'          => array( "<?php\n// define( 'WP_CACHE', true );\n", null ),
		'it was off before'       => array( "<?php\ndefine( 'WP_CACHE', false );\n", null ),
		// As WP Super Cache: it takes both out, and only one comes back by itself, at the top.
		'two lines in the middle' => array( "<?php\n\ndefine( 'DB_NAME', 'x' );\n\n\tdefine('WP_CACHE', true); // Mine\ndefine( 'WPCACHEHOME', '" . WP_PLUGIN_DIR . "/wp-super-cache/' );\n\n\$a = 1;\n", '', static function ( $is ) {
			return str_replace( "<?php\n", "<?php\ndefine( 'WPCACHEHOME', '" . WP_PLUGIN_DIR . "/wp-super-cache/' );\n", $is );
		} ),
		'an empty line more'      => array( "<?php\r\n\$a = array(\r\n\t1,\r\n);\r\ndefine('WP_CACHE', true);\r\n\$b = 2;\r\n", '', static function ( $is ) {
			return str_replace( "<?php\r\n", "<?php\r\n\r\n", $is );
		}, "<?php\r\n\r\n\$a = array(\r\n\t1,\r\n);\r\ndefine('WP_CACHE', true);\r\n\$b = 2;\r\n" ),
		'as the last line'        => array( "<?php\n\$a = 1;\ndefine('WP_CACHE', true);", '', 'rtrim' ),
		// Somebody has changed another line in the meantime: nobody knows the old place, so the top as before.
		'another line is new'     => array( "<?php\n\$a = 1;\ndefine('WP_CACHE', true);\n\$b = 2;\n", '', static function ( $is ) {
			return str_replace( '$a = 1;', '$a = array(', $is ) . ");\n";
		}, "<?php\ndefine( 'WP_CACHE', true );\n\$a = array(\n\$b = 2;\n);\n" ),
		'not in a line of its own' => array( "<?php\n\$b = 1;\ndefine('WP_CACHE', true); \$a = 1;\n", null, static function ( $is ) {
			return str_replace( "define('WP_CACHE', true); ", '', $is );
		}, "<?php\ndefine( 'WP_CACHE', true );\n\$b = 1;\n\$a = 1;\n" ),
	) as $what => $x ) {
		list( $text, $left ) = $x;
		$want                = isset( $x[3] ) ? $x[3] : $text;
		$takes_line          = static function () use ( $takes, $config, $left, $x ) {
			$takes( GUARDNGIN_BASENAME )();
			$GLOBALS['cache_enabled'] = true; // This request does not hear that the plugin has written the opposite into its file.
			null === $left || file_put_contents( $config, preg_replace( '~^[ \t]*define\(\s*[\'"]WP_?CACHE.*?;' . ( $left ? '' : '[^\n]*(\n|$)' ) . '~mi', $left, file_get_contents( $config ) ) );
			isset( $x[2] ) && file_put_contents( $config, $x[2]( file_get_contents( $config ) ) );
		};
		$go( SWAP_WPSC, $takes_line, $text );
		same( "wp-config.php: $what", array( $want, '600', true ), array( file_get_contents( $config ), substr( sprintf( '%o', fileperms( $config ) ), -3 ), ! empty( $GLOBALS['swap']['wrote'] ) ) );
	}
	$GLOBALS['at_start'] = array();
	swap_site();
	file_put_contents( $config, "<?php\ndefine( 'DB_NAME', 'x' );\ndefine('WP_CACHE', true);\n" );
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	$note = '';
	swap_run( '', 1, static function () use ( &$note ) {
		$note .= serialize( get_option( 'guardngin_cache_swap' ) );
	} );
	$note .= serialize( get_option( 'guardngin_cache_old' ) );
	// Undo some days later: the lines are at the old place, and it is only bad news when no line works.
	foreach ( array(
		'the old place'                      => array( "<?php\n\$a = 1;\ndefine('WP_CACHE', true);\n\$b = 2;\n", 'define', false, true ),
		'nobody can write, the line is there' => array( "<?php\n\$a = 1;\ndefine('WP_CACHE', true);\n\$b = 2;\n", 'define', true, true ),
		'nobody can write, no line is there' => array( "<?php\n\$a = 1;\ndefine('WP_CACHE', true);\n\$b = 2;\n", '', true, false ),
		'it had no line'                     => array( "<?php\n\$a = 1;\n", '', true, true ),
		'... and nobody can read it'         => array( "<?php\n\$a = 1;\n", '', true, true ),
	) as $what => $x ) {
		swap_site();
		file_put_contents( $config, $x[0] );
		GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
		swap_run();
		$text = str_replace( "define('WP_CACHE', true);\n", '', $x[0] );
		$text = $x[1] ? str_replace( "<?php\n", "<?php\ndefine( 'WP_CACHE', true ); // Added by WP Rocket\n", $text ) : $text;
		file_put_contents( $config, $text );
		$log = GuardNgin_Fixes::log();
		GuardNgin_Fixes::undo( end( $log )['key'] );
		$held = $x[2] ? fopen( $config, 'rb' ) : null;
		$held && flock( $held, LOCK_EX );
		'.' === $what[0] && chmod( $config, 0 );
		swap_run();
		chmod( $config, 0600 );
		$held && fclose( $held );
		$s = GuardNgin_Cache_Swap::state( true );
		same( "Undo, wp-config.php: $what", array( $x[2] ? $text : $x[0], $x[3], $x[3] ), array( file_get_contents( $config ), $s['ok'], false === strpos( $s['why'], 'could not be put back in wp-config.php' ) ) );
	}
	same( 'no other line of wp-config.php is kept', array( true, false ), array( substr_count( $note, "define('WP_CACHE', true);" ) > 5, strpos( $note, 'DB_NAME' ) ) );

	// WordPress believes that its new list is in the database, but another request has written its older one over it, right after that.
	$GLOBALS['at_start'] = array( 'active_plugins' );
	$lost                = static function ( $undo, $file, $on, $times ) {
		swap_site();
		$GLOBALS['options']['active_plugins'][] = 'hello/hello.php';
		$before                                 = swap_is();
		GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
		if ( $undo ) {
			swap_run();
			$log = GuardNgin_Fixes::log();
			GuardNgin_Fixes::undo( end( $log )['key'] );
		}
		$GLOBALS['wpdb'] = new class() extends Fake_Db {
			public $file, $on, $times, $older = null, $asked = 0;
			public function query( $q ) {
				if ( 0 === strpos( $q[0], 'UPDATE' ) && 'active_plugins' === $q[1][1] && $this->times && in_array( $this->file, $q[1][0], true ) === $this->on ) {
					$this->older = $q[1][2];
					$this->asked = 0;
				}
				return parent::query( $q );
			}
			public function get_var( $q ) {
				// The first question after the change is still a part of it.
				if ( 'active_plugins' === $q[1][0] && $this->older && 2 === ++$this->asked ) {
					$GLOBALS['options']['active_plugins'] = $this->older;
					$this->older                          = null;
					$this->times--;
				}
				return parent::get_var( $q );
			}
		};
		foreach ( array( 'file' => $file, 'on' => $on, 'times' => $times ) as $k => $v ) {
			$GLOBALS['wpdb']->$k = $v;
		}
		swap_run( '', 1, static function () {
			$GLOBALS['cache'] = array(); // Each request remembers the options.
		} );
		$left             = $GLOBALS['wpdb']->times;
		$GLOBALS['wpdb']  = new Fake_Db();
		$GLOBALS['cache'] = null;
		$is               = swap_is();
		sort( $is[0] );
		sort( $before[0] );
		$s = GuardNgin_Cache_Swap::state( true );
		return array( $is == $before, $is[0], $s['ok'], $left, $s['why'] ); // phpcs:ignore
	};
	foreach ( array( 'the old plugin goes off' => array( SWAP_WPSC, false ), 'WP Rocket goes on' => array( SWAP_ROCKET, true ) ) as $when => $x ) {
		same( "an older list comes back when $when: done again", array( false, array( 'hello/hello.php', SWAP_ROCKET ), true, 0 ), array_slice( $lost( false, $x[0], $x[1], 1 ), 0, 4 ) );
		$is = $lost( false, $x[0], $x[1], 3 );
		same( "... again and again when $when: all is as before, and it says so", array( true, false, 0, true ), array( $is[0], $is[2], $is[3], false !== strpos( $is[4], $x[1] ? 'WP Rocket could not be switched on.' : 'WP Super Cache could not be switched off.' ) ) );
	}
	foreach ( array( 'WP Rocket goes off' => array( SWAP_ROCKET, false ), 'the old plugin comes back' => array( SWAP_WPSC, true ) ) as $when => $x ) {
		same( "Undo, an older list comes back when $when: done again", array( true, true, 0 ), array_values( array_diff_key( array_slice( $lost( true, $x[0], $x[1], 1 ), 0, 4 ), array( 1 => 1 ) ) ) );
		$is = $lost( true, $x[0], $x[1], 3 );
		same( "Undo, ... again and again when $when: it says so", array( false, 0, true, false ), array( $is[2], $is[3], false !== strpos( $is[4], $x[1] ? 'WP Super Cache could not be switched on again.' : 'WP Rocket could not be switched off.' ), $x[1] ? false : strpos( $is[4], 'and WP Rocket is off' ) ) );
	}
	$GLOBALS['at_start'] = array();

	swap_site();
	$before = swap_is();
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	$steps = swap_run( '', 1, static function ( $stage ) {
		$GLOBALS['wpdb'] = 'off' !== $stage ? new Fake_Db() : new class() extends Fake_Db {
			public function get_var( $q ) {
				return 'active_plugins' === $q[1][0] ? null : parent::get_var( $q );
			}
		};
	} );
	same( 'the database does not say what is on: nothing is switched off', array( $before, array( 'look', 'off', 'back' ), true ), array( swap_is(), array_slice( $steps, 0, 3 ), false !== strpos( GuardNgin_Cache_Swap::state( true )['why'], 'The database did not give the list of active plugins.' ) ) );
	unset( $GLOBALS['server'], $_SERVER['SERVER_SOFTWARE'] );
	$GLOBALS['on_activate'] = null;
} );

group( 'swap: how long it can be taken back', static function () {
	$start = static function ( $old = array( SWAP_WPSC ) ) {
		swap_site( $old );
		GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
		swap_run();
	};
	/** So many days later. */
	$later = static function ( $days ) {
		$old         = get_option( 'guardngin_cache_old' );
		$old['time'] -= $days * 86400;
		GuardNgin_Sealed::put( 'guardngin_cache_old', $old );
		foreach ( $GLOBALS['options']['guardngin_fix_log'] as &$line ) {
			$line['time'] -= $days * 86400;
		}
	};
	/** After a check: points, is the note there, is there a button, last line of History. */
	$is = static function () {
		$points = GuardNgin_Check_Cache::others();
		$log    = GuardNgin_Fixes::log();
		$news   = GuardNgin_Events::all( 0, 100 );
		return array( array_column( $points, 'id' ), false !== get_option( 'guardngin_cache_old' ), ! GuardNgin_Fixes::is_over( end( $log ) ), false !== strpos( $news[0]['title'], 'cannot be taken back any more.' ) && false === strpos( $news[0]['title'], 'is still installed' ) ? $news[0]['title'] : '' );
	};
	$start();
	same( 'at once', array( array(), true, true, '' ), $is() );
	$later( 29 );
	same( 'after 29 days', array( array(), true, true, '' ), $is() );
	$later( 2 );
	$ended = array( array(), false, false, 'WP Super Cache has been off for 30 days, so the change of the cache plugin cannot be taken back any more.' );
	same( 'after 31 days: it is over', $ended, $is() );
	$log = GuardNgin_Fixes::log();
	same( '... and Undo says that it is over', array( false, 'GuardNgin has no note of the old cache plugin any more.' ), array_values( array_intersect_key( GuardNgin_Fixes::undo( end( $log )['key'] ), array( 'ok' => 1, 'message' => 1 ) ) ) );

	$start();
	unlink( WP_PLUGIN_DIR . '/' . SWAP_WPSC );
	$log = GuardNgin_Fixes::log();
	same( 'deleted: the button goes at once', array( true, true ), array( GuardNgin_Fixes::is_over( end( $log ) ), false !== get_option( 'guardngin_cache_old' ) ) );
	same( '... and the note with the next check', array( array(), false, false, 'WP Super Cache was deleted, so the change of the cache plugin cannot be taken back any more.' ), $is() );

	$start( array( SWAP_WPSC, 'cache-enabler/cache-enabler.php' ) );
	unlink( WP_PLUGIN_DIR . '/' . SWAP_WPSC );
	same( 'one of two is deleted: no Undo any more', array( array(), false, false ), array_slice( $is(), 0, 3 ) );

	// GuardNgin was off itself, so no check has ended the note.
	$start();
	$later( 31 );
	$log   = GuardNgin_Fixes::log();
	$over  = GuardNgin_Fixes::is_over( end( $log ) );
	$click = GuardNgin_Cache_Swap::undo( end( $log )['time'] );
	same( 'after 31 days without any check: no button, and a click on an old page does nothing', array( true, array( 'ok' => false, 'message' => $ended[3] ), false ), array( $over, $click, GuardNgin_Cache_Swap::is_open() ) );

	// Somebody uses the old one again.
	foreach ( array( 2, 31 ) as $days ) {
		$start();
		$later( $days );
		activate_plugin( SWAP_WPSC );
		$log   = GuardNgin_Fixes::log();
		$over  = GuardNgin_Fixes::is_over( end( $log ) );
		$click = GuardNgin_Cache_Swap::undo( end( $log )['time'] );
		$say   = 'WP Super Cache was switched on again, so the change of the cache plugin cannot be taken back any more.';
		same( "on again after $days days: no button, and a click does nothing", array( true, $say, false ), array( $over, $click['message'], GuardNgin_Cache_Swap::is_open() ) );
		same( '... the note ends with the next check', array( array( 'cache-others' ), false, false, $say ), $is() );
	}
	$start( array( SWAP_WPSC, 'cache-enabler/cache-enabler.php' ) );
	$later( 31 );
	same( 'two of them', 'WP Super Cache and Cache Enabler have been off for 30 days, so the change of the cache plugin cannot be taken back any more.', $is()[3] );

	// While it is taken back, and after that.
	$start();
	$log = GuardNgin_Fixes::log();
	GuardNgin_Fixes::undo( end( $log )['key'] );
	unlink( WP_PLUGIN_DIR . '/' . SWAP_WPSC );
	GuardNgin_Check_Cache::others();
	GuardNgin_Cache_Swap::forget();
	same( 'the way back keeps its note', true, false !== get_option( 'guardngin_cache_old' ) );
	$start();
	$log = GuardNgin_Fixes::log();
	GuardNgin_Fixes::undo( end( $log )['key'] );
	swap_run();
	same( 'taken back: only the usual point', array( 'cache-others' ), array_column( GuardNgin_Check_Cache::others(), 'id' ) );
	unset( $GLOBALS['server'], $_SERVER['SERVER_SOFTWARE'] );
	$GLOBALS['on_activate'] = null;
} );

group( 'swap: there was no .htaccess before', static function () {
	$file = ABSPATH . '.htaccess';
	$marks = "\n# BEGIN WordPress\n# The directives (lines) between \"BEGIN WordPress\" and \"END WordPress\" are\n# generated.\n\n# END WordPress";
	foreach ( array( 'the way back' => 'text', 'Undo' => '', 'GuardNgin is switched off' => '', 'only the marks of WordPress' => 'text' ) as $how => $worse ) {
		swap_site( array( SWAP_WPSC ), $worse ? array( 'worse' => array( $worse => 'x' ) ) : array() );
		unlink( $file );
		GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
		$seen = false;
		if ( 'GuardNgin is switched off' === $how ) {
			for ( $n = 0; $n < 40 && 'full' !== GuardNgin_Cache_Swap::state( true )['stage']; $n++ ) {
				$GLOBALS['hooks'] = array();
				swap_hooks();
				GuardNgin_Cache_Swap::go_on();
			}
			$seen = is_file( $file );
			GuardNgin_Cache_Swap::release();
			GuardNgin_Cache_Swap::leave();
		} else {
			swap_run( '', 1, static function ( $stage ) use ( $file, &$seen, $how, $marks ) {
				$seen = $seen || is_file( $file );
				'back' === $stage && 'only the marks of WordPress' === $how && file_put_contents( $file, $marks, FILE_APPEND );
			} );
		}
		if ( 'Undo' === $how ) {
			$seen = $seen || is_file( $file );
			$log = GuardNgin_Fixes::log();
			GuardNgin_Fixes::undo( end( $log )['key'] );
			swap_run();
		}
		clearstatcache();
		same( "$how: there is none again", array( true, false, array( SWAP_WPSC ) ), array( $seen, is_file( $file ), get_option( 'active_plugins' ) ) );
	}
	// An empty one that was there stays, and so does one with other lines in it.
	foreach ( array( 'empty' => '', 'with a line of somebody else' => "# mine\n", 'with lines of WordPress' => "# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n" ) as $name => $text ) {
		swap_site( array( SWAP_WPSC ), array( 'worse' => array( 'text' => 'x' ) ) );
		$text ? unlink( $file ) : file_put_contents( $file, '' );
		GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
		swap_run( '', 1, static function ( $stage ) use ( $file, $text ) {
			$text && 'back' === $stage && file_put_contents( $file, $text . file_get_contents( $file ) );
		} );
		same( "a file $name stays", $text, file_get_contents( $file ) );
	}
	// Somebody deletes it in the meantime: no new one is made for nothing.
	swap_site( array( SWAP_WPSC ), array( 'worse' => array( 'text' => 'x' ) ) );
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	swap_run( '', 1, static function ( $stage ) use ( $file ) {
		'back_set' === $stage && unlink( $file );
	} );
	same( 'a file that somebody deletes stays away', false, is_file( $file ) );
	unset( $GLOBALS['server'], $_SERVER['SERVER_SOFTWARE'] );
	$GLOBALS['on_activate'] = null;
} );

group( 'swap: GuardNgin is switched off in the middle', static function () {
	foreach ( array( 'look', 'clean', 'on', 'set', 'full', 'back_on' ) as $stage ) {
		swap_site( array( SWAP_WPSC ), 'back_on' === $stage ? array( 'worse' => array( 'text' => 'x' ) ) : array() );
		$before = swap_is();
		GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
		for ( $n = 0; $n < 40 && $stage !== GuardNgin_Cache_Swap::state( true )['stage']; $n++ ) {
			$GLOBALS['hooks'] = array();
			swap_hooks();
			GuardNgin_Cache_Swap::go_on();
		}
		$GLOBALS['hooks'] = array();
		swap_hooks();
		GuardNgin_Cache_Swap::release();
		GuardNgin_Cache_Swap::leave(); // At the end of that request.
		same( "off in $stage: the old plugin is back", array( $before, false, false ), array( swap_is(), get_option( 'guardngin_cache_swap' ), wp_next_scheduled( GuardNgin_Cache_Swap::HOOK ) ) );
	}

	// Another request is in the middle of a step then: it has the lock, and puts the lines of WP Rocket into .htaccess after that.
	$start = static function () {
		swap_site( array( SWAP_WPSC ), array() );
		$before = swap_is();
		GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
		for ( $n = 0; $n < 40 && 'lines' !== GuardNgin_Cache_Swap::state( true )['stage']; $n++ ) {
			$GLOBALS['hooks'] = array();
			swap_hooks();
			GuardNgin_Cache_Swap::go_on();
		}
		$GLOBALS['hooks'] = array();
		swap_hooks();
		return $before;
	};
	$before = $start();
	$GLOBALS['swap']['not_loaded'] = true; // It was switched on by the other request, so nobody asks it to take its lines away.
	$clock  = GuardNgin_Rules::$clock;
	$lock   = GuardNgin_Lock::take();
	$waited = 0;
	GuardNgin_Rules::$clock = array(
		$clock[0],
		static function ( $seconds ) use ( $clock, &$lock, &$waited ) {
			$clock[1]( $seconds );
			$waited += $seconds;
			if ( $waited >= 6 && $lock ) {
				GuardNgin_Lock::give( $lock );
				$lock = '';
				file_put_contents( ABSPATH . '.htaccess', "# BEGIN WP Rocket\n# Use UTF-8\nAddDefaultCharset UTF-8\n# END WP Rocket\n" . file_get_contents( ABSPATH . '.htaccess' ) );
				$s          = get_option( 'guardngin_cache_swap' );
				$s['stage'] = 'full';
				GuardNgin_Sealed::put( 'guardngin_cache_swap', $s, true );
			}
		},
	);
	GuardNgin_Cache_Swap::release();
	GuardNgin_Cache_Swap::leave();
	same( 'off while another request works: it waits, then all is as before', array( $before, false, '' ), array( swap_is(), get_option( 'guardngin_cache_swap' ), $lock ) );
	GuardNgin_Rules::$clock = $clock;

	// The server stopped that request before the other one was ready. So the step that runs sees it itself.
	$before = $start();
	$GLOBALS['options']['active_plugins'][] = GUARDNGIN_BASENAME;
	GuardNgin_Plugin_List::begin(); // A new request.
	$GLOBALS['swap']['answer'] = static function () {
		$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( GUARDNGIN_BASENAME ) ) );
	};
	GuardNgin_Cache_Swap::go_on();
	same( 'off while this step works', array( $before, false, false ), array( swap_is(), get_option( 'guardngin_cache_swap' ), wp_next_scheduled( GuardNgin_Cache_Swap::HOOK ) ) );
	GuardNgin_Plugin_List::$on = false; // As before, for the parts that come after this one.
	unset( $GLOBALS['server'], $_SERVER['SERVER_SOFTWARE'] );
	$GLOBALS['on_activate'] = null;
	foreach ( array( 'advanced-cache.php', 'object-cache.php' ) as $f ) {
		@unlink( WP_CONTENT_DIR . "/$f" );
	}
	@unlink( ABSPATH . '.htaccess' );
	@unlink( ABSPATH . 'wp-config.php' );
	wipe( WP_CONTENT_DIR . '/cache' );
	wipe( WP_PLUGIN_DIR );
} );
