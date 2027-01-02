<?php
/**
 * Tests of the standard settings of WP Rocket. They need the frame of the lane "standard" (class GuardNgin_Standard). With the real
 * WP Rocket on a real WordPress it was tried too, see QA-CHECKLIST.md.
 *
 * @package GuardNgin
 */

if ( ! is_file( GUARDNGIN_DIR . 'includes/class-guardngin-standard.php' ) ) {
	echo "standard-rocket: not tested, the frame for standard settings is not in this version\n";
	return;
}
require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard-rocket.php';
defined( 'WP_ROCKET_VERSION' ) || define( 'WP_ROCKET_VERSION', '3.18' );
foreach ( array(
	'wp_login_url'          => 'return "https://www.example.com/wp-login.php";',
	'wp_mkdir_p'            => 'return is_dir( $a ) || mkdir( $a, 0777, true );',
	'get_posts'             => 'return isset( $GLOBALS["pages"] ) ? $GLOBALS["pages"] : array();',
	'get_template'          => 'return isset( $GLOBALS["template"] ) ? $GLOBALS["template"] : "x";',
	'__return_true'         => 'return true;',
	'set_url_scheme'        => 'return preg_replace( "~^\w+://~", $b . "://", $a );',
	'get_rocket_option'     => '$v = apply_filters( "pre_get_rocket_option_" . $a, null, $b ); $s = get_option( "wp_rocket_settings" ); return null !== $v ? $v : ( isset( $s[ $a ] ) ? $s[ $a ] : $b );',
	'rocket_valid_key'      => 'return ! empty( $GLOBALS["srk"]["key"] );',
	'get_rocket_config_file' => '$GLOBALS["srk"]["did"][] = "config"; return array( array( WP_ROCKET_CONFIG_PATH . "www.example.com.php" ), "<?php // " . json_encode( array_filter( get_option( "wp_rocket_settings" ), "is_scalar" ) ) );',
	'__return_false'        => 'return false;',
	'wp_opcache_invalidate' => 'return true;',
	'rocket_clean_minify'   => '$GLOBALS["srk"]["did"][] = "minify";',
	'rocket_clean_domain'   => '$GLOBALS["srk"]["did"][] = "domain";',
	'get_rocket_htaccess_marker' => 'return "# Use UTF-8\nAddDefaultCharset UTF-8\n" . ( empty( $GLOBALS["swap"]["refuse"] ) ? "" : "refused" );', // As in test-swap.php: the first one counts.
) as $name => $code ) {
	if ( ! function_exists( $name ) ) {
		eval( "function $name( \$a = null, \$b = null ) { $code }" );
	}
}

defined( 'WP_ROCKET_CONFIG_PATH' ) || define( 'WP_ROCKET_CONFIG_PATH', WP_CONTENT_DIR . '/wp-rocket-config/' );

/** The parts of WP Rocket that GuardNgin asks for. */
class Srk_Box {
	public function has( $name ) {
		return in_array( $name, array( 'advanced_cache', 'rucss_admin_subscriber' ), true );
	}
	public function get( $name ) {
		return $this;
	}
	public function get_advanced_cache_content() {
		return '<?php // WP_ROCKET' . ( get_rocket_option( 'do_caching_mobile_files' ) ? ' phones' : '' );
	}
	public function delete_used_css_rows() {
		$GLOBALS['srk']['did'][] = 'css';
	}
}

/** The database with pages that have a gallery of Divi. */
class Srk_Db extends Fake_Db {
	public function get_col( $q ) {
		if ( is_array( $q ) && false !== strpos( $q[0], 'm.meta_id IS NULL' ) ) {
			return array_values(
				array_filter(
					$GLOBALS['srk']['galleries'],
					static function ( $id ) use ( $q ) {
						return empty( $GLOBALS['postmeta'][ $id ][ $q[1][0] ] );
					}
				)
			);
		}
		return parent::get_col( $q );
	}
	public function get_var( $q ) {
		if ( is_array( $q ) && false !== strpos( $q[0], 'et_header_layout' ) ) {
			return $GLOBALS['srk']['template'];
		}
		if ( is_array( $q ) && 0 === strpos( $q[0], 'SELECT ID FROM' ) && false !== strpos( $q[0], 'LIKE' ) ) {
			return $GLOBALS['srk']['galleries'] ? $GLOBALS['srk']['galleries'][0] : null;
		}
		return parent::get_var( $q );
	}
}

/** What WP Rocket has after its installation. */
function srk_new() {
	return array( 'version' => '3.18', 'cache_mobile' => 1, 'do_caching_mobile_files' => 1, 'cache_webp' => 0, 'purge_cron_interval' => 10, 'purge_cron_unit' => 'HOUR_IN_SECONDS', 'minify_css' => 1, 'minify_js' => 1, 'minify_concatenate_js' => 0, 'defer_all_js' => 0, 'async_css' => 0, 'lazyload' => 0, 'lazyload_iframes' => 0, 'manual_preload' => 1, 'cdn' => 0, 'cdn_cnames' => array(), 'control_heartbeat' => 1, 'preload_links' => 1, 'delay_js' => 0, 'remove_unused_css' => 0, 'varnish_auto_purge' => 0, 'consumer_key' => 'x', 'cache_reject_uri' => array() );
}

/**
 * A website with WP Rocket.
 *
 * @param array $set Its settings that are not those of a new installation.
 * @param array $s   answer( $url, $settings ) => page, code or null. slow = seconds for each page.
 */
function srk_site( $set = array(), $s = array() ) {
	$GLOBALS['options'] = array( 'active_plugins' => array( 'wp-rocket/wp-rocket.php' ), 'wp_rocket_settings' => $set + srk_new(), 'timezone_string' => 'UTC', 'home' => 'https://www.example.com', 'siteurl' => 'https://www.example.com', 'et_divi' => array( 'divi_logo' => 'x' ) );
	$GLOBALS['srk']      = $s + array( 'key' => true, 'did' => array(), 'galleries' => array(), 'template' => 0, 'asked' => array(), 'slow' => 0, 'answer' => null );
	$GLOBALS['calm_key']   = (bool) $GLOBALS['srk']['key']; // For rocket_valid_key() of test-calm.php.
	$GLOBALS['calm_asked'] = 0;
	$GLOBALS['wpdb']     = new Srk_Db();
	$GLOBALS['steps']    = array();
	$GLOBALS['cron']     = array();
	$GLOBALS['pages']    = array();
	$GLOBALS['postmeta'] = array();
	$GLOBALS['template'] = empty( $s['divi'] ) ? 'x' : 'Divi';
	$GLOBALS['uploads']  = ABSPATH . 'wp-content/uploads';
	$GLOBALS['main_site'] = true;
	$GLOBALS['hooks']    = array();
	add_filter( 'rocket_container', static function () {
		return new Srk_Box();
	} );
	is_dir( WP_ROCKET_CONFIG_PATH ) || mkdir( WP_ROCKET_CONFIG_PATH, 0777, true );
	file_put_contents( WP_CONTENT_DIR . '/advanced-cache.php', '<?php // WP_ROCKET old' );
	is_dir( $GLOBALS['uploads'] ) || mkdir( $GLOBALS['uploads'], 0777, true );
	$_SERVER['SERVER_SOFTWARE'] = 'Apache';
	file_put_contents( ABSPATH . '.htaccess', "# BEGIN WP Rocket v3.18\n# Use UTF-8\nAddDefaultCharset UTF-8\n# END WP Rocket\n# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n" );
	GuardNgin_Standard::$more = array();
	$GLOBALS['server']   = 'srk_web';
}

/** The pages. */
function srk_web( $url, $args ) {
	$s = &$GLOBALS['srk'];
	$s['asked'][]      = $url . ( strpos( $args['user-agent'], 'iPhone' ) ? ' phone' : '' );
	$GLOBALS['slept'] += $s['slow'];
	$path              = (string) parse_url( $url, PHP_URL_PATH );
	$say               = static function ( $code, $body = '', $headers = array() ) {
		return array( 'code' => $code, 'headers' => $headers, 'body' => $body );
	};
	$text = (string) file_get_contents( ABSPATH . '.htaccess' );
	if ( false !== strpos( $path, '/guardngin-try-' ) ) {
		$file = $GLOBALS['uploads'] . substr( $path, strlen( '/wp-content/uploads' ) );
		$text = (string) @file_get_contents( dirname( $file ) . '/.htaccess' );
		preg_match( '~X-GuardNgin-Try (\w+)~', $text, $m );
		return strpos( $text, 'refused' ) ? $say( 500 ) : $say( 200, (string) @file_get_contents( $file ), $m ? array( 'X-GuardNgin-Try' => $m[1] ) : array() );
	}
	if ( strpos( $text, 'refused' ) ) {
		return $say( 500 );
	}
	$r = $s['answer'] ? $s['answer']( $url, get_option( 'wp_rocket_settings' ) ) : null;
	if ( is_int( $r ) ) {
		return $say( $r );
	}
	if ( preg_match( '~\.(css|js)$~', $path ) ) {
		return $say( 200, 'x', array( 'Content-Type' => 'text/css' ) );
	}
	return $say( 200, null !== $r ? $r : srk_page( $path ) );
}
function srk_page( $path, $css = '/style.css' ) {
	return "<html><head><title>Page $path</title><link rel='stylesheet' href='$css'></head><body><form action='/'></form>" . str_repeat( 'Some words of the page. ', 40 ) . '</body></html>';
}

/** All requests of the timer until the work is over. @return int How many. */
function srk_all() {
	for ( $n = 0; $n < 60 && ! empty( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] ); $n++ ) {
		srk_one();
	}
	return $n;
}
/** One of them. */
function srk_one() {
	$GLOBALS['slept'] += max( 5, $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] - time() );
	unset( $GLOBALS['cron'][ GuardNgin_Standard_Timer::OPEN ] );
	foreach ( array( 'GuardNgin_Standard' => array( 'start' => 0, 'slow' => 0 ), 'GuardNgin_Fixes' => array( 'line' => null ) ) as $class => $all ) {
		foreach ( $all as $name => $value ) {
			$p = new ReflectionProperty( $class, $name );
			PHP_VERSION_ID < 80100 && $p->setAccessible( true );
			$p->setValue( null, $value );
		}
	}
	GuardNgin_Standard_Timer::go_on();
}
/** Press a button, or the night does it. */
function srk_do( $fix, $by = 'automatic' ) {
	$r = GuardNgin_Fixes::apply( $fix, $by );
	srk_all();
	$log = GuardNgin_Fixes::log();
	return $log ? end( $log ) : $r;
}
function srk_undo() {
	$log = GuardNgin_Fixes::log();
	$r   = GuardNgin_Fixes::undo( end( $log )['key'] );
	srk_all();
	return $r;
}
/** Points: id => status. */
function srk_points() {
	$out = array();
	foreach ( GuardNgin_Check_Speed::rocket() as $i ) {
		$out[ $i['id'] ] = $i['status'];
	}
	return $out;
}
function srk_point( $id ) {
	return array_column( array_merge( GuardNgin_Standard::points( 'rocket' ), GuardNgin_Standard_Rocket::look() ), null, 'id' )[ $id ] ?? null; // Also what only the team reads.
}
/** Settings that are not as after the installation. */
function srk_is() {
	$s = get_option( 'wp_rocket_settings' );
	return array_diff_assoc( array_filter( $s, 'is_scalar' ), array_filter( srk_new(), 'is_scalar' ) );
}

group( 'rocket: a new one gets the standard at night', static function () {
	srk_site();
	same( 'untouched', true, GuardNgin_Standard_Rocket::fresh() );
	same( 'points: GuardNgin does all of it, and asks nobody', array( 'standard-rocket' => 'fix' ), srk_points() );
	$l = srk_do( 'standard-rocket' );
	same( 'done', true, $l['ok'] );
	same( 'set', array( 'defer_all_js' => 1, 'lazyload' => 1, 'lazyload_iframes' => 1, 'remove_unused_css' => 1, 'host_fonts_locally' => 1, 'optimize_css_delivery' => 1 ), srk_is() );
	// When the stand-in of tests/rocket.php is there, it counts in its own list.
	$did = array_merge( $GLOBALS['srk']['did'], in_array( 'pages', (array) $GLOBALS['steps'], true ) ? array( 'domain' ) : array() );
	same( 'the pages were cleared, and the CSS and JavaScript files are new', array( 'config', 'domain', 'minify', 'css' ), array_values( array_unique( $did ) ) );
	same( 'tested with the address of visitors and with the page without WP Rocket', array( true, true ), array( in_array( 'https://www.example.com/', $GLOBALS['srk']['asked'], true ), in_array( 'https://www.example.com/?nowprocket=1', $GLOBALS['srk']['asked'], true ) ) );
	same( 'points after it: nothing to do for the client', array( 'standard-rocket' => 'ok' ), srk_points() );
	same( 'our team reads that somebody should look', array( array( 'standard-rocket-look' ), true ), array( array_keys( GuardNgin_Check_Speed::rocket()[0]['facts'] ), false !== strpos( GuardNgin_Check_Speed::rocket()[0]['team'], 'Look at the home page' ) ) );
	same( 'nothing left of the test', array( 'for' ), array_keys( get_option( 'guardngin_rocket_test' ) ) );
	$r = srk_undo();
	same( 'Undo', array( true, array( 'host_fonts_locally' => 0, 'optimize_css_delivery' => 0 ) ), array( $r['ok'], srk_is() ) );
	same( 'the next night leaves it alone', 'ok', srk_points()['standard-rocket'] );
	same( 'and it says so', 1, preg_match( '~GuardNgin does not set again what a person took back\.$~', srk_point( 'standard-rocket-refused' )['detail'] ) );
	$GLOBALS['options']['guardngin_standard']['rocket']['refused']['remove_unused_css']['time'] = time() - 400 * DAY_IN_SECONDS;
	same( 'also a year later: a person took it back', 'ok', srk_points()['standard-rocket'] );
	unset( $GLOBALS['options']['guardngin_standard']['rocket']['refused']['remove_unused_css']['person'] );
	same( 'what only a test refused is tried again after a month', 'fix', srk_points()['standard-rocket'] );
	same( 'after Undo nobody has to look', null, srk_point( 'standard-rocket-look' ) );
	srk_site( array( 'cache_reject_uri' => array( '/x/(.*)' ) ) );
	same( 'with an exception of somebody it is not new', false, GuardNgin_Standard_Rocket::fresh() );
} );

group( 'rocket: a person looks once after the night', static function () {
	srk_site();
	// Each setting is written, tested and kept or taken back alone.
	$wrote = array();
	$GLOBALS['srk']['answer'] = static function ( $url, $s ) use ( &$wrote ) {
		$is = implode( ' ', array_keys( array_filter( array_intersect_key( $s, array_flip( array( 'lazyload', 'lazyload_iframes', 'host_fonts_locally' ) ) ) ) ) );
		in_array( $is, $wrote, true ) || $wrote[] = $is;
		return null;
	};
	srk_do( 'standard-rocket' );
	same( 'one after the other', array( 0, 1, 2, 3 ), array_map( static function ( $is ) {
		return count( array_filter( explode( ' ', $is ) ) );
	}, $wrote ) );
	$i = srk_point( 'standard-rocket-look' );
	same( 'the point', array( 'ask', 'team', 'rocket-looked', 'GuardNgin has set WP Rocket: ' . wp_date( 'j F Y' ) ), array( $i['status'], $i['who'], $i['fix'], $i['title'] ) );
	same( 'what to look at, and what is new', array( 1, 1 ), array( preg_match( '~^Look at the home page, a slider, background images and one form, on a computer and on a phone\.~', $i['detail'] ), preg_match( '~New is: load an image only when .*, load maps and videos .*, keep Google Fonts on the website itself, .*load JavaScript after the page\.~', $i['detail'] ) ) );
	$log = GuardNgin_Fixes::log();
	$r   = GuardNgin_Fixes::apply( 'rocket-looked', 'Robin' );
	same( 'after the click it is gone, and the settings stay', array( true, null, 1 ), array( $r['ok'], srk_point( 'standard-rocket-look' ), get_option( 'wp_rocket_settings' )['lazyload'] ) );
	// Another night sets something again.
	$GLOBALS['options']['guardngin_rocket_looked'] = end( $log )['time'] - 60;
	same( 'only for what came after the look', true, null !== srk_point( 'standard-rocket-look' ) );
	$GLOBALS['options']['guardngin_rocket_looked'] = 0;
	$GLOBALS['options']['guardngin_fix_log'][0]['new'] = array( 'life' => '10 HOUR_IN_SECONDS', 'manual_preload' => 1, 'preload_links' => 1 );
	same( 'nothing that a visitor can see: no point', null, srk_point( 'standard-rocket-look' ) );
	srk_site();
	srk_do( 'standard-rocket', 'Robin' );
	same( 'a person pressed the button, and looks anyway', null, srk_point( 'standard-rocket-look' ) );
	srk_site( array( 'minify_concatenate_js' => 1, 'delay_js' => 1 ) );
	$GLOBALS['options']['guardngin_standard'] = array( 'rocket' => array( 'agreed' => 5 ) );
	srk_do( 'standard-rocket' );
	same( 'what is switched off is called off', 1, preg_match( '~put all JavaScript into one file \(off\), hold JavaScript back until the visitor moves \(off\),~', srk_point( 'standard-rocket-look' )['detail'] ) );
} );

group( 'rocket: whoever has set it, GuardNgin sets it back', static function () {
	// As it stood on a website on 2 January 2027, and more: set by somebody else, long ago.
	srk_site( array( 'lazyload' => 1, 'purge_cron_interval' => 0, 'minify_js' => 0, 'delay_js' => 1, 'cache_reject_uri' => array( '/x/(.*)' ) ) );
	$GLOBALS['options']['guardngin_standard'] = array( 'rocket' => array( 'kept' => array( 'delay_js' => 1 ) ) );
	same( 'no question, also not after "Leave it"', array( 'standard-rocket' => 'fix' ), srk_points() );
	$l = srk_do( 'standard-rocket' );
	$s = get_option( 'wp_rocket_settings' );
	same( 'all is set by itself, the exceptions of somebody stay', array( true, 10, 'HOUR_IN_SECONDS', 1, 1, 0, 1, array( '/x/(.*)' ) ), array( $l['ok'], $s['purge_cron_interval'], $s['purge_cron_unit'], $s['minify_js'], $s['defer_all_js'], $s['delay_js'], $s['remove_unused_css'], $s['cache_reject_uri'] ) );
	srk_points();
	$s['remove_unused_css'] = 0;
	update_option( 'wp_rocket_settings', $s );
	same( 'somebody switches one off in WP Rocket: it comes back', 'fix', srk_points()['standard-rocket'] );
	srk_do( 'standard-rocket' );
	same( 'and it is on again', 1, get_option( 'wp_rocket_settings' )['remove_unused_css'] );
	$all = GuardNgin_Standard_Rocket::settings();
	same( 'none waits for a click', array(), array_keys( array_filter( $all, static function ( $s ) {
		return ! in_array( $s['kind'], array( 'safe', 'new', 'show' ), true ) || isset( $s['more'] );
	} ) ) );
	same( 'each new one alone, but those for CSS belong together', array( 'css' ), array_values( array_unique( array_column( array_filter( $all, static function ( $s ) {
		return 'new' === $s['kind'];
	} ), 'step' ) ) ) );
	foreach ( array( '10 HOUR_IN_SECONDS' => true, '12 HOUR_IN_SECONDS' => true, '24 HOUR_IN_SECONDS' => false, '30 MINUTE_IN_SECONDS' => true, '1 DAY_IN_SECONDS' => false, '0 HOUR_IN_SECONDS' => false, '0 MINUTE_IN_SECONDS' => false ) as $life => $good ) {
		same( "how long: $life", $good, GuardNgin_Standard_Rocket::settings()['life']['good']( $life ) );
	}
	srk_site( array( 'varnish_auto_purge' => 1 ) );
	same( 'the add-on for Varnish is only for our team', array( 'info', 'team', false ), array( srk_point( 'standard-rocket-other' )['status'], srk_point( 'standard-rocket-other' )['who'], isset( srk_points()['standard-rocket-other'] ) ) );
	srk_site( array(), array( 'key' => false ) );
	$i = srk_point( 'standard-rocket' );
	same( 'without a licence nothing is compared', array( 'info', 'try', 1 ), array( $i['status'], $i['unknown'], preg_match( '~licence~', $i['detail'] ) ) );
	srk_site();
	update_option( 'wp_rocket_settings', 'broken' );
	same( 'settings that cannot be read', array( 'standard-rocket-dark' ), array_keys( srk_points() ) );
} );

group( 'rocket: what a person took back before this version stays like that', static function () {
	$log  = static function ( ...$lines ) {
		$GLOBALS['options'][ GuardNgin_Fix_Log::LOG ] = array();
		foreach ( $lines as $n => $l ) {
			$GLOBALS['options'][ GuardNgin_Fix_Log::LOG ][] = $l + array( 'key' => "k$n", 'fix' => 'standard-rocket', 'by' => 'automatic', 'ok' => true, 'undone' => 0, 'time' => time() - ( 20 - $n ) * DAY_IN_SECONDS, 'message' => '', 'old' => array() );
		}
	};
	$note = static function () {
		$GLOBALS['options'][ GuardNgin_Fix_Log::OFF ] = array( 'standard-rocket' => array( 'why' => 'undone', 'time' => time() - 10 * DAY_IN_SECONDS, 'until' => 0, 'message' => '' ) );
	};
	$is   = static function ( ...$names ) {
		srk_do( 'standard-rocket' );
		return array_map( static function ( $name ) {
			return get_option( 'wp_rocket_settings' )[ $name ];
		}, $names );
	};
	$who  = static function () {
		return array_map( static function ( $r ) {
			return isset( $r['person'] ) ? $r['person'] : 0;
		}, GuardNgin_Standard::state( 'rocket' )['refused'] );
	};
	srk_site( array( 'delay_js' => 1, 'minify_concatenate_js' => 1 ) );
	$log( array( 'new' => array( 'delay_js' => 0, 'lazyload' => 1 ), 'undone' => time() - 10 * DAY_IN_SECONDS ) );
	$note();
	same( 'Undo: exactly the settings of that line stay, the others are set', array( 1, 0, 0, 1 ), $is( 'delay_js', 'lazyload', 'minify_concatenate_js', 'remove_unused_css' ) );
	same( 'Undo: a person said it, with the time of the Undo', array( array( 'delay_js' => 1, 'lazyload' => 1 ), true ), array( $who(), GuardNgin_Standard::state( 'rocket' )['refused']['lazyload']['time'] < time() - 9 * DAY_IN_SECONDS ) );
	same( 'Undo: nothing to do any more', 'ok', srk_points()['standard-rocket'] );
	srk_site();
	$log( array( 'fix' => 'standard-rocket-css', 'by' => 'Robin', 'new' => array( 'remove_unused_css' => 1 ), 'undone' => time() - 9 * DAY_IN_SECONDS ), array( 'fix' => 'standard-rocket-js', 'by' => 'Robin', 'new' => array( 'defer_all_js' => 1 ), 'undone' => time() - 9 * DAY_IN_SECONDS ) );
	same( 'the two old buttons too', array( 0, 0, 1 ), $is( 'remove_unused_css', 'defer_all_js', 'lazyload' ) );
	srk_site();
	$log( array( 'fix' => 'standard-rocket-css', 'new' => array( 'remove_unused_css' => 1 ), 'undone' => time() - 19 * DAY_IN_SECONDS ), array( 'by' => 'Robin', 'new' => array( 'lazyload' => 1 ) ), array( 'fix' => 'standard-rocket-css', 'by' => 'Robin', 'new' => array( 'remove_unused_css' => 1 ) ) );
	srk_points();
	same( 'somebody pressed the button again after that Undo: the later word counts', array(), $who() );
	// History has only 100 lines. Then the values that GuardNgin has noted at the Undo say which settings it was.
	srk_site( array( 'remove_unused_css' => 0, 'delay_js' => 1 ) );
	$GLOBALS['options']['guardngin_standard'] = array( 'rocket' => array( 'kept' => array( 'remove_unused_css' => 0, 'delay_js' => 1 ) ) );
	$note();
	same( 'the line is gone, the note is there', array( 1, 0, 1 ), $is( 'delay_js', 'remove_unused_css', 'lazyload' ) );
	// Only once.
	srk_site();
	srk_points();
	$log( array( 'new' => array( 'lazyload' => 1 ), 'undone' => time() - 10 * DAY_IN_SECONDS ) );
	srk_points();
	same( 'only once, before the first decision', array(), $who() );
} );

group( 'rocket: fonts only with https', static function () {
	srk_site( array( 'host_fonts_locally' => 1 ) );
	same( 'https: good', false, isset( srk_points()['standard-rocket'] ) && strpos( srk_point( 'standard-rocket' )['detail'], 'Fonts' ) );
	update_option( 'siteurl', 'http://www.example.com' );
	$all = GuardNgin_Standard_Rocket::settings();
	same( 'one address with http: off', array( 0, 0 ), array( $all['host_fonts_locally']['want'], $all['auto_preload_fonts']['want'] ?? 0 ) );
	srk_do( 'standard-rocket' );
	same( 'so they go off by themselves', 0, get_option( 'wp_rocket_settings' )['host_fonts_locally'] );
} );

group( 'rocket: a page that is worse goes back', static function () {
	$bad = static function ( $how ) {
		return static function ( $url, $s ) use ( $how ) {
			return empty( $s['lazyload'] ) || strpos( $url, 'nowprocket' ) || strpos( $url, 'guardngin=' ) || preg_match( '~wp-login|\.css$~', $url ) ? ( preg_match( '~/min/~', $url ) ? 404 : null ) : $how;
		};
	};
	foreach ( array(
		'an error'                    => array( 500, 'has an error now' ),
		'half a page'                 => array( '<html><title>Page /</title>', 'is not complete' ),
		'much less text'              => array( '<html><title>Page /</title><form></form></html>', 'much less text' ),
		'no form'                     => array( str_replace( '<form', '<div', srk_page( '/' ) ), 'a form less' ),
		'a CSS file that is not there' => array( srk_page( '/', '/min/1.css' ), 'CSS file of the home page cannot be opened' ),
	) as $name => $one ) {
		srk_site( array(), array( 'answer' => $bad( $one[0] ) ) );
		$l = srk_do( 'standard-rocket' );
		$s = get_option( 'wp_rocket_settings' );
		same( "$name: this one is back, the others are set", array( 0, 1, 1 ), array( $s['lazyload'], $s['lazyload_iframes'], $s['host_fonts_locally'] ) );
		same( "$name: the reason", 1, preg_match( "~{$one[1]}~", $l['message'] ) );
		same( "$name: not again now, and only our team reads it", array( 'info', array( 'standard-rocket' => 'ok' ) ), array( srk_point( 'standard-rocket-refused' )['status'], srk_points() ) );
		same( "$name: it says when it is tried again", array( 1, 0 ), array( preg_match( '~The old values are back\. GuardNgin tries it again after 30 days\.$~', srk_point( 'standard-rocket-refused' )['detail'] ), substr_count( srk_point( 'standard-rocket-refused' )['detail'], 'does not' ) ) );
	}
	srk_site( array(), array( 'answer' => static function ( $url ) {
		return strpos( $url, 'guardngin=' ) || preg_match( '~wp-login~', $url ) ? null : 503;
	} ) );
	$l = srk_do( 'standard-rocket' );
	same( 'no answer: nothing is said about the settings', array( false, null ), array( $l['ok'], srk_point( 'standard-rocket-refused' ) ) );
	same( 'and all is as before', array( 0, 0 ), array( (int) get_option( 'wp_rocket_settings' )['lazyload'], (int) ( get_option( 'wp_rocket_settings' )['host_fonts_locally'] ?? 0 ) ) );
	// A file that was missing before is not the fault of the settings.
	srk_site( array(), array( 'answer' => static function ( $url ) {
		return preg_match( '~\.css$~', $url ) ? 404 : null;
	} ) );
	same( 'a broken file of the theme does not stop it', true, srk_do( 'standard-rocket' )['ok'] && 1 === get_option( 'wp_rocket_settings' )['lazyload'] );
	foreach ( array( 0.5, 1.5, 3 ) as $slow ) {
		srk_site( array(), array( 'slow' => $slow ) );
		$l = srk_do( 'standard-rocket' );
		same( "$slow seconds for a page", array( true, 1, 1 ), array( $l['ok'], (int) get_option( 'wp_rocket_settings' )['lazyload'], (int) ( get_option( 'wp_rocket_settings' )['host_fonts_locally'] ?? 0 ) ) );
	}
} );

group( 'rocket: phones, and the lines in .htaccess', static function () {
	srk_site( array( 'cache_mobile' => 0, 'do_caching_mobile_files' => 0 ) );
	$l = srk_do( 'standard-rocket' );
	$s = get_option( 'wp_rocket_settings' );
	same( 'on, and tested as a phone', array( true, 1, 1, true ), array( $l['ok'], $s['cache_mobile'], $s['do_caching_mobile_files'], in_array( 'https://www.example.com/ phone', $GLOBALS['srk']['asked'], true ) ) );
	same( 'its small files are new, nothing else is left there', array( '<?php // WP_ROCKET phones', 1, array( 'www.example.com.php' ) ), array( file_get_contents( WP_CONTENT_DIR . '/advanced-cache.php' ), preg_match( '~"cache_mobile":1~', file_get_contents( WP_ROCKET_CONFIG_PATH . 'www.example.com.php' ) ), array_values( array_diff( scandir( WP_ROCKET_CONFIG_PATH ), array( '.', '..' ) ) ) ) );
	srk_undo();
	same( 'Undo, also for these files', array( '<?php // WP_ROCKET', 1 ), array( file_get_contents( WP_CONTENT_DIR . '/advanced-cache.php' ), preg_match( '~"cache_mobile":0~', file_get_contents( WP_ROCKET_CONFIG_PATH . 'www.example.com.php' ) ) ) );
	same( 'the file .htaccess was right already', "# BEGIN WP Rocket v3.18\n", substr( file_get_contents( ABSPATH . '.htaccess' ), 0, 24 ) );
	// WP Rocket has other lines for these settings.
	srk_site( array( 'cache_mobile' => 0, 'do_caching_mobile_files' => 0 ) );
	$old = "# BEGIN WP Rocket v3.18\nRewriteRule .* old\n# END WP Rocket\n# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n";
	file_put_contents( ABSPATH . '.htaccess', $old );
	$at = $GLOBALS['slept'];
	$l  = srk_do( 'standard-rocket' );
	$is = file_get_contents( ABSPATH . '.htaccess' );
	same( 'new lines, and the rest of the file stays', array( true, true, false, 1 ), array( $l['ok'], false !== strpos( $is, 'AddDefaultCharset UTF-8' ), strpos( $is, 'old' ), preg_match( '~# END WP Rocket\n# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n$~', $is ) ) );
	same( 'the test waits until the server surely follows', true, $GLOBALS['slept'] - $at >= 12 );

	// PHP is killed while it writes one of these files. A server shows a file with another end as text, and runs this one.
	same( 'the new file beside it ends with .php, and no other file does', array( 1, 1 ), array( preg_match( '~^\.[0-9a-f]{12}\.gn-tmp$~D', GuardNgin_Rules::tail() ), preg_match( '~^\.[0-9a-f]{12}\.gn-tmp\.php$~D', GuardNgin_Rules::tail( '.php' ) ) ) );
	GuardNgin_Rules::tail( '' );
	srk_site( array( 'cache_mobile' => 0, 'do_caching_mobile_files' => 0 ) );
	$left = WP_CONTENT_DIR . '/advanced-cache.php.0123456789a';
	file_put_contents( $left . 'b.gn-tmp.php', '<?php // half' );
	file_put_contents( $left . 'c.gn-tmp.php', '<?php // half' );
	touch( $left . 'b.gn-tmp.php', time() - 2 * HOUR_IN_SECONDS );
	srk_do( 'standard-rocket' );
	same( 'an old half file goes, a new one can belong to a PHP that works', array( false, true ), array( is_file( $left . 'b.gn-tmp.php' ), is_file( $left . 'c.gn-tmp.php' ) ) );
	unlink( $left . 'c.gn-tmp.php' );
	same( 'and .htaccess files have the usual end again', 1, preg_match( '~\.gn-tmp$~D', GuardNgin_Rules::tail() ) );

	// Another program has the file at this moment, or it is a link to the file of somebody else: nothing is written there, and the settings are as before.
	foreach ( array( 'locked', 'link' ) as $kind ) {
		srk_site( array( 'cache_mobile' => 0, 'do_caching_mobile_files' => 0 ) );
		$file = WP_CONTENT_DIR . '/advanced-cache.php';
		$was  = '<?php // WP_ROCKET';
		file_put_contents( $file, $was ); // As WP Rocket has it with these settings.
		$h = null;
		if ( 'link' === $kind ) {
			rename( $file, WP_CONTENT_DIR . '/theirs.php' );
			symlink( WP_CONTENT_DIR . '/theirs.php', $file );
		} else {
			$h = fopen( $file, 'rb' );
			flock( $h, LOCK_EX );
		}
		$l = srk_do( 'standard-rocket' );
		same( "$kind: not written, and the setting is as before", array( $was, 'link' === $kind, 0 ), array( file_get_contents( $file ), is_link( $file ), get_option( 'wp_rocket_settings' )['cache_mobile'] ) );
		same( "$kind: the small file with the settings too", 1, preg_match( '~"cache_mobile":0~', file_get_contents( WP_ROCKET_CONFIG_PATH . 'www.example.com.php' ) ) );
		same( "$kind: no half file stays", array(), array_merge( glob( WP_CONTENT_DIR . '/*.gn-tmp*' ), glob( WP_ROCKET_CONFIG_PATH . '*.gn-tmp*' ) ) );
		if ( $h ) {
			flock( $h, LOCK_UN );
			fclose( $h );
		} else {
			unlink( $file );
			unlink( WP_CONTENT_DIR . '/theirs.php' );
		}
	}
} );

group( 'rocket: Divi', static function () {
	srk_site( array(), array( 'divi' => true, 'galleries' => array( 7, 9 ) ) );
	same( 'the old point about Divi is gone', array(), GuardNgin_Check_Speed::divi() );
	$l = srk_do( 'standard-rocket' );
	$d = get_option( 'et_divi' );
	$s = get_option( 'wp_rocket_settings' );
	same( 'reduced CSS made new', true, in_array( 'css', $GLOBALS['srk']['did'], true ) );
	same( 'reduced CSS on, Divi off, its other settings stay', array( true, 1, 1, 'off', 'off', 'off', 'off', 'x' ), array( $l['ok'], $s['remove_unused_css'], $s['optimize_css_delivery'], $d['divi_dynamic_css'], $d['divi_critical_css'], $d['divi_disable_emojis'], $d['divi_google_fonts_inline'], $d['divi_logo'] ) );
	srk_undo();
	$d = get_option( 'et_divi' );
	$s = get_option( 'wp_rocket_settings' );
	same( 'Undo', array( 0, 0, 'on', 'on' ), array( $s['remove_unused_css'], $s['optimize_css_delivery'], $d['divi_dynamic_css'], $d['divi_critical_css'] ) );

	srk_site( array(), array( 'divi' => true, 'galleries' => array( 7, 9 ) ) );
	$l = srk_do( 'standard-rocket' );
	same( 'JavaScript after the page, but not on pages with a gallery', array( true, 1, array( 7, 9 ) ), array( $l['ok'], get_option( 'wp_rocket_settings' )['defer_all_js'], array_keys( $GLOBALS['postmeta'] ) ) );
	same( 'a page with a gallery was tested', true, in_array( 'https://www.example.com/?p=7', $GLOBALS['srk']['asked'], true ) );
	srk_undo();
	same( 'Undo', 0, get_option( 'wp_rocket_settings' )['defer_all_js'] );

	srk_site( array(), array( 'divi' => true, 'template' => 1 ) );
	$l = srk_do( 'standard-rocket' );
	same( 'a gallery in a template: refused, with the reason', array( 0, 1 ), array( get_option( 'wp_rocket_settings' )['defer_all_js'], preg_match( '~template of Divi has a gallery~', $l['message'] ) ) );
} );

group( 'rocket: what WP Rocket changes while it is saved', static function () {
	srk_site( array( 'purge_cron_interval' => 0, 'minify_css_key' => 'old' ) );
	add_filter( 'pre_update_option_wp_rocket_settings', static function ( $s ) {
		return array( 'cache_reject_uri' => array( 'wrong' ), 'minify_css_key' => 'new', 'sucury' => 1 ) + $s;
	} );
	GuardNgin_Standard_Rocket::write( array( 'life' => '10 HOUR_IN_SECONDS' ) );
	$s = get_option( 'wp_rocket_settings' );
	same( 'only the names of its files', array( 10, array(), 'new', false ), array( $s['purge_cron_interval'], $s['cache_reject_uri'], $s['minify_css_key'], isset( $s['sucury'] ) ) );
} );

// lane back: Google Fonts. ---------------------------------------------------------------------------------------------------------

defined( 'WP_ROCKET_CACHE_ROOT_PATH' ) || define( 'WP_ROCKET_CACHE_ROOT_PATH', WP_CONTENT_DIR . '/cache/' );
const SRF_CSS = 'https://fonts.googleapis.com/css2?family=Lato:wght@400;700&#038;family=Inter&#038;display=swap';
const SRF_DIR = WP_ROCKET_CACHE_ROOT_PATH . 'fonts/1/google-fonts/';

/**
 * A website with Google Fonts on its pages.
 *
 * @param array $f n = number of files, slow = seconds for one, no = files that Google does not give, css = Google answers, bad = number of a
 *                 file => what comes in its place, cut = names of files that the disk does not keep as a whole.
 */
function srf_site( $f = array() ) {
	$f += array( 'bad' => array(), 'cut' => array() );
	srk_site();
	wipe( WP_ROCKET_CACHE_ROOT_PATH . 'fonts' );
	class_exists( 'WP_Rocket\Engine\Media\Fonts\Filesystem', false ) || require_once __DIR__ . '/rocket-fonts.php';
	$GLOBALS['srf']      = $f + array( 'n' => 30, 'slow' => 0.9, 'no' => array(), 'css' => true, 'got' => array(), 'said' => array(), 'slices' => array(), 'page' => SRF_CSS );
	$GLOBALS['server']   = static function ( $url, $args ) {
		$s = &$GLOBALS['srf'];
		if ( 0 === strpos( $url, '//' ) ) {
			return new WP_Error( 'x', 'A valid URL was not provided.' );
		}
		if ( 0 === strpos( $url, 'https://fonts.googleapis.com/' ) ) {
			$s['said'][] = $url;
			$css         = '';
			for ( $n = 1; $n <= $s['n']; $n++ ) {
				$css .= "@font-face { font-family: 'Lato'; src: url(https://fonts.gstatic.com/s/lato/v24/f$n.woff2) format('woff2'); }\n";
			}
			return $s['css'] ? array( 'code' => 200, 'headers' => array(), 'body' => $css ) : new WP_Error( 'x', 'timed out' );
		}
		if ( preg_match( '~^https://fonts\.gstatic\.com/.*?f(\d+)\.woff2$~', $url, $m ) ) {
			$GLOBALS['slept'] += $s['slow'];
			$s['got'][]        = (int) $m[1];
			$s['set'][]        = srf_on();
			return in_array( (int) $m[1], $s['no'], true ) ? array( 'code' => 404, 'headers' => array(), 'body' => '' ) : array( 'code' => 200, 'headers' => array(), 'body' => $s['bad'][ (int) $m[1] ] ?? srf_font( (int) $m[1] ) );
		}
		if ( preg_match( '~/$|\?~', $url ) && ! strpos( $url, 'wp-login' ) && ! strpos( $url, 'guardngin-try' ) ) {
			// WP Rocket makes the page of a visitor: its own class runs in this request.
			$link = $s['page'];
			if ( $link && ! empty( get_option( 'wp_rocket_settings' )['host_fonts_locally'] ) && ! strpos( $url, 'nowprocket' ) && empty( $s['stays'] ) ) {
				$own  = new WP_Rocket\Engine\Media\Fonts\Filesystem();
				$file = 'css/' . $own->hash_to_path( md5( $link ) ) . '.css';
				if ( is_file( SRF_DIR . $file ) || $own->write_font_css( $link, 'google-fonts' ) ) {
					$link = 'https://www.example.com/wp-content/cache/fonts/1/google-fonts/' . $file;
				}
			}
			$GLOBALS['srk']['asked'][] = $url;
			return array( 'code' => 200, 'headers' => array(), 'body' => str_replace( '</head>', $link ? '<link rel="stylesheet" href="' . $link . '" media="all"></head>' : '</head>', srk_page( (string) parse_url( $url, PHP_URL_PATH ) ) ) );
		}
		return srk_web( $url, $args );
	};
	// As the real one: another value of the setting, or cleared pages, and the CSS files are gone. The fonts stay.
	$gone = static function () {
		wipe( SRF_DIR . 'css' );
	};
	add_action( 'update_option_wp_rocket_settings', $gone );
	add_action( 'rocket_after_clean_domain', $gone );
	srf_hooks();
}
/** A font of its own for each number: it says itself how long it is. */
function srf_font( $n = 0, $kind = 'wOF2' ) {
	return $kind . 'kind' . pack( 'N', 48 + $n ) . str_repeat( 'x', 36 + $n );
}
function srf_hooks() {
	add_filter( 'pre_http_request', array( 'GuardNgin_Standard_Timer', 'fonts' ), 10, 3 );
	add_filter( 'rocket_head_items', array( 'GuardNgin_Standard_Timer', 'head' ), 999 );
	add_filter( 'rocket_head_items', array( 'GuardNgin_Standard_Timer', 'head_again' ), 1001 );
}
/** With the setting on, as WP Rocket finds it. @param array $f See srf_site(). */
function srf_visit( $f = array() ) {
	srf_site( $f );
	$GLOBALS['options']['wp_rocket_settings']['host_fonts_locally'] = 1;
}
/** What was asked at Google since the last time: CSS, files. */
function srf_asked() {
	$out = array( count( $GLOBALS['srf']['said'] ), count( $GLOBALS['srf']['got'] ) );
	$GLOBALS['srf']['said'] = array();
	$GLOBALS['srf']['got']  = array();
	return $out;
}
/** The timer, until nothing waits. @return int Requests. */
function srf_timer( $max = 60 ) {
	for ( $n = 0; $n < $max && ! empty( $GLOBALS['cron'][ GuardNgin_Standard_Timer::FONTS ] ); $n++ ) {
		unset( $GLOBALS['cron'][ GuardNgin_Standard_Timer::FONTS ] );
		delete_option( GuardNgin_Lock::NAME );
		GuardNgin_Standard_Timer::fetch_fonts();
	}
	return $n;
}
function srf_wanted() {
	return get_option( GuardNgin_Standard_Timer::FONTS, array() );
}
function srf_on() {
	return (int) ( get_option( 'wp_rocket_settings' )['host_fonts_locally'] ?? 0 );
}
function srf_files() {
	return count( (array) glob( SRF_DIR . 'fonts/s/lato/v24/*.woff2' ) );
}

group( 'rocket, fonts: they are here before the setting is on', static function () {
	srf_site();
	$l = srk_do( 'standard-rocket' );
	same( 'set', array( true, 1, 30 ), array( $l['ok'], srf_on(), srf_files() ) );
	same( 'every file was fetched once, and while the setting was off', array( 30, array( 0 ) ), array( count( $GLOBALS['srf']['got'] ), array_values( array_unique( $GLOBALS['srf']['set'] ) ) ) );
	same( 'the addresses are gone with the next step', array( 'for' ), array_keys( get_option( 'guardngin_rocket_test' ) ) );
	srf_site();
	$s = null;
	$n = 0;
	$most = 0;
	do {
		$was  = count( $GLOBALS['srf']['got'] );
		$from = $GLOBALS['slept'];
		$why  = GuardNgin_Rocket_Fonts::fetch( $s );
		$most = max( $most, $GLOBALS['slept'] - $from );
		++$n;
	} while ( 'wait' === $why && $n < 50 );
	same( 'in small parts', array( '', true, true ), array( $why, $n > 3, $most < 9 ) );
	same( 'the setting did not change', 0, srf_on() );
	srf_site( array( 'slow' => 12 ) );
	$s = null;
	GuardNgin_Rocket_Fonts::fetch( $s ); // Reads the pages.
	GuardNgin_Rocket_Fonts::fetch( $s );
	GuardNgin_Rocket_Fonts::fetch( $s );
	same( 'a very slow server: one file in each request, and it goes on', array( 2, 2 ), array( count( $GLOBALS['srf']['got'] ), srf_files() ) );
} );

group( 'rocket, fonts: killed in the middle', static function () {
	srf_site();
	GuardNgin_Fixes::apply( 'standard-rocket', 'automatic' );
	$open = GuardNgin_Standard_Timer::OPEN;
	for ( $n = 0; $n < 30 && count( $GLOBALS['srf']['got'] ) < 10; $n++ ) {
		$GLOBALS['options'][ $open ]['now'] && $GLOBALS['options'][ $open ]['now']['names'] === array( 'host_fonts_locally' ) && $was = $GLOBALS['options'];
		$GLOBALS['cron'][ $open ] = time();
		srk_one();
	}
	// PHP died in that request: the files are there, and the database knows nothing of it but that it had begun.
	$dead = static function () use ( $was, $open ) {
		$GLOBALS['options'] = $was;
		$GLOBALS['options'][ $open ]['now']['work']  = 1;
		$GLOBALS['cron'][ $open ] = time();
	};
	$dead();
	srk_all();
	same( 'the files of before stay, and none comes twice', array( 1, 30, 30 ), array( srf_on(), srf_files(), count( $GLOBALS['srf']['got'] ) ) );
	$dead();
	$GLOBALS['options'][ $open ]['now']['tries'] = GuardNgin_Standard::TRIES - 1;
	srk_all();
	same( 'killed again and again: off as before, and another night tries it', array( 0, 'fix', false ), array( srf_on(), srk_points()['standard-rocket'], isset( srk_points()['standard-rocket-refused'] ) ) );
} );

group( 'rocket, fonts: they do not all come', static function () {
	srf_site( array( 'no' => array( 3, 4 ) ) );
	$l = srk_do( 'standard-rocket' );
	same( 'not set, the others are', array( 0, 1, 1 ), array( srf_on(), get_option( 'wp_rocket_settings' )['lazyload'], preg_match( '~Not set: keep Google Fonts on the website itself\. The files of Google Fonts did not all arrive~', $l['message'] ) ) );
	same( 'another night tries it again', array( 'fix', false ), array( srk_points()['standard-rocket'], isset( srk_points()['standard-rocket-refused'] ) ) );
	$GLOBALS['srf']['no']  = array();
	$GLOBALS['srf']['got'] = array();
	srk_do( 'standard-rocket' );
	same( 'then only what was missing is fetched', array( 1, array( 3, 4 ) ), array( srf_on(), $GLOBALS['srf']['got'] ) );
	srf_site( array( 'css' => false ) );
	srk_do( 'standard-rocket' );
	same( 'Google does not answer: not set', array( 0, 0 ), array( srf_on(), srf_files() ) );
	same( 'the pages were not cleared for it', true, ! in_array( 'https://www.example.com/wp-content/cache/', $GLOBALS['srk']['asked'], true ) );
} );

group( 'rocket, fonts: tested before it counts', static function () {
	srf_site( array( 'stays' => true ) );
	$l = srk_do( 'standard-rocket' );
	same( 'the page still asks Google: back again', array( 0, 1 ), array( srf_on(), preg_match( '~did not all arrive, so the fonts still come from Google~', $l['message'] ) ) );
	srf_site();
	add_action( 'rocket_options_changed', static function () {
		// A visitor comes first, on a page with other fonts, and only a part of them comes.
		is_dir( SRF_DIR . 'css/x' ) || mkdir( SRF_DIR . 'css/x', 0777, true );
		file_put_contents( SRF_DIR . 'css/x/other.css', '@font-face { src: url(https://fonts.gstatic.com/s/other/v1/a.woff2) }' );
	} );
	srk_do( 'standard-rocket' );
	same( 'another page with other fonts does not count', array( 1, true ), array( srf_on(), is_file( SRF_DIR . 'css/x/other.css' ) ) );
	srf_site( array( 'page' => '' ) );
	srk_do( 'standard-rocket' );
	same( 'a website without Google Fonts', array( 1, 0 ), array( srf_on(), count( $GLOBALS['srf']['got'] ) ) );
	srf_site( array( 'page' => '//fonts.googleapis.com/css?family=Lato' ) );
	srk_do( 'standard-rocket' );
	same( 'an address that WP Rocket cannot fetch', 0, count( $GLOBALS['srf']['got'] ) );
	$html = '<link rel="preload" as="style" href="https://fonts.googleapis.com/css?family=A&amp;display=swap"><link rel="stylesheet" href=\'https://fonts.googleapis.com/css?family=A&amp;display=swap\' media="print"><!-- <link href="https://fonts.googleapis.com/css?family=B"> --><link rel="preconnect" href="https://fonts.googleapis.com/"><link href="https://fonts.googleapis.com/css2?family=C" rel="stylesheet">';
	same( 'the addresses of a page', array( 'https://fonts.googleapis.com/css?family=A&amp;display=swap', 'https://fonts.googleapis.com/css2?family=C' ), GuardNgin_Rocket_Fonts::links( $html ) );
	add_filter( 'rocket_exclude_locally_host_fonts', static function () {
		return array( 'https://fonts.googleapis.com/css2?family=C' );
	} );
	same( 'without an exception of somebody', array( 'https://fonts.googleapis.com/css?family=A&amp;display=swap' ), GuardNgin_Rocket_Fonts::links( $html ) );
} );

group( 'rocket, fonts: the page of a visitor', static function () {
	$home = static function () {
		return wp_remote_get( 'https://www.example.com/' )['body'];
	};
	srf_visit();
	$page = $home();
	same( 'nobody outside is asked while somebody waits', array( 0, 0 ), srf_asked() );
	same( 'the page has the address of Google, as without the setting', array( true, false ), array( (bool) strpos( $page, 'fonts.googleapis.com/css2?family=Lato' ), (bool) strpos( $page, '/cache/fonts/' ) ) );
	same( 'the address waits, and nothing of the page', array( array( html_entity_decode( SRF_CSS ) ), true ), array( array_keys( srf_wanted() ), abs( $GLOBALS['cron'][ GuardNgin_Standard_Timer::FONTS ] - time() - 300 ) < 5 ) );
	same( 'the timer fetches it, in small parts', array( true, array( true, 30 ), 30 ), array( srf_timer() > 3, array( $GLOBALS['srf']['said'] !== array(), count( $GLOBALS['srf']['got'] ) ), srf_files() ) );
	same( 'nothing waits any more', array( array(), true ), array( srf_wanted(), empty( $GLOBALS['cron'][ GuardNgin_Standard_Timer::FONTS ] ) ) );
	srf_asked();
	wipe( SRF_DIR . 'css' ); // Somebody clears the pages.
	$page = $home();
	same( 'the next page has its own fonts, and again nobody was asked', array( true, false, array( 0, 0 ) ), array( (bool) strpos( $page, '/cache/fonts/' ), (bool) strpos( $page, 'fonts.googleapis.com' ), srf_asked() ) );
	unlink( SRF_DIR . 'fonts/s/lato/v24/f7.woff2' );
	wipe( SRF_DIR . 'css' );
	$page = $home();
	same( 'one file is missing: Google again, and the timer', array( true, array( 0, 0 ), 1 ), array( (bool) strpos( $page, 'fonts.googleapis.com' ), srf_asked(), count( srf_wanted() ) ) );
	srf_timer();
	same( 'only that one comes', array( 7 ), $GLOBALS['srf']['got'] );

	srf_visit();
	same( 'another plugin that wants such a file gets it', array( 200, 200 ), array( wp_remote_get( 'https://fonts.gstatic.com/s/lato/v24/f1.woff2' )['code'], wp_remote_get( 'https://fonts.googleapis.com/css?family=A' )['code'] ) );
	same( 'an answer of somebody else stays', 'x', GuardNgin_Standard_Timer::fonts( 'x', array(), 'https://fonts.gstatic.com/a.woff2' ) );
	same( 'so does every other address', array( false, false ), array( GuardNgin_Standard_Timer::fonts( false, array(), 'https://www.example.com/a.woff2' ), GuardNgin_Standard_Timer::fonts( false, array(), 'https://www.example.com/?u=https://fonts.gstatic.com/a.woff2' ) ) );
} );

group( 'rocket, fonts: only a whole font counts', static function () {
	$is = Closure::bind( static function ( $body ) {
		$file = ABSPATH . 'font.woff2';
		file_put_contents( $file, $body );
		clearstatcache();
		return array( self::is_font( $body ), self::here( $file ) );
	}, null, 'GuardNgin_Rocket_Fonts' );
	// Two tables after the list of them, and the last one ends with the file.
	$ttf = static function ( $kind, $from = 0 ) {
		return $kind . pack( 'n4', 2, 32, 1, 0 ) . 'cmap' . pack( 'N3', 7, $from + 44, 20 ) . 'glyf' . pack( 'N3', 7, $from + 64, 30 ) . str_repeat( 'x', 50 );
	};
	$eot = pack( 'V', 100 ) . str_repeat( 'x', 30 ) . 'LP' . str_repeat( 'x', 64 );
	foreach ( array( 'WOFF2' => srf_font(), 'WOFF' => srf_font( 5, 'wOFF' ), 'TrueType' => $ttf( "\x00\x01\x00\x00" ), 'TrueType of a Mac' => $ttf( 'true' ), 'OpenType' => $ttf( 'OTTO' ), 'a collection' => 'ttcf' . pack( 'N3', 65536, 1, 16 ) . $ttf( 'OTTO', 16 ), 'EOT' => $eot ) as $name => $body ) {
		same( "$name: whole, and without its last byte", array( array( true, true ), array( false, false ) ), array( $is( $body ), $is( substr( $body, 0, -1 ) ) ) );
	}
	foreach ( array(
		'nothing'                      => '',
		'nine bytes'                   => 'wOF2 font',
		'an error page'                => '<!DOCTYPE html><html><head><title>503</title></head><body>' . str_repeat( 'Busy. ', 20 ) . '</body></html>',
		'bytes after the end'          => srf_font() . 'x',
		'another beginning'            => 'wOF3' . substr( srf_font(), 4 ),
		'TrueType without a table'     => "\x00\x01\x00\x00" . str_repeat( "\0", 60 ),
		'a list that is cut'           => 'OTTO' . pack( 'n4', 9, 0, 0, 0 ) . str_repeat( "\0", 60 ),
		'a collection of none'         => 'ttcf' . pack( 'N3', 65536, 0, 16 ) . $ttf( 'OTTO', 16 ),
		'a collection, place too far'  => 'ttcf' . pack( 'N3', 65536, 1, 9999 ) . $ttf( 'OTTO', 16 ),
		'EOT without its sign'         => str_replace( 'LP', 'xx', $eot ),
	) as $name => $body ) {
		same( "$name: none", array( false, false ), $is( $body ) );
	}
	unlink( ABSPATH . 'font.woff2' );

	$home = static function () {
		return wp_remote_get( 'https://www.example.com/' )['body'];
	};
	$at   = SRF_DIR . 'fonts/s/lato/v24/f7.woff2';
	$html = '<!DOCTYPE html><html><body>' . str_repeat( 'Too many requests. ', 9 ) . '</body></html>';
	$wrong = array( 'a cut file' => substr( srf_font( 7 ), 0, 30 ), 'an HTML page' => $html, 'an empty file' => '', 'nine bytes' => 'wOF2 font' );
	// It is on the website already, from a request that was killed or from an older version.
	srf_visit();
	$home();
	srf_timer();
	foreach ( $wrong as $name => $body ) {
		file_put_contents( $at, $body );
		wipe( SRF_DIR . 'css' ); // Somebody clears the pages.
		clearstatcache();
		srf_asked();
		$page = $home();
		same( "$name on the website: the page keeps the address of Google, and nobody waits", array( true, false, array( 0, 0 ) ), array( (bool) strpos( $page, 'fonts.googleapis.com' ), (bool) strpos( $page, '/cache/fonts/' ), srf_asked() ) );
		srf_timer();
		same( "$name on the website: only that one is fetched again", array( array( 7 ), srf_font( 7 ), array() ), array( $GLOBALS['srf']['got'], file_get_contents( $at ), srf_wanted() ) );
		wipe( SRF_DIR . 'css' );
		same( "$name on the website: then the page has its own fonts", array( false, true ), array( (bool) strpos( $page = $home(), 'fonts.googleapis.com' ), (bool) strpos( $page, '/cache/fonts/' ) ) );
	}
	// Google, or something between, sends it every time.
	foreach ( $wrong as $name => $body ) {
		srf_visit( array( 'bad' => array( 7 => $body ) ) );
		$home();
		srf_timer();
		$css = (string) @file_get_contents( SRF_DIR . 'css/' . ( new WP_Rocket\Engine\Media\Fonts\Filesystem() )->hash_to_path( md5( html_entity_decode( SRF_CSS ) ) ) . '.css' );
		same( "$name comes: never on the website, some tries, and then it rests", array( false, 29, true, true, true ), array( is_file( $at ), srf_files(), count( array_keys( $GLOBALS['srf']['got'], 7, true ) ) < 12, array_values( srf_wanted() )[0]['bad'] > 0, empty( $GLOBALS['cron'][ GuardNgin_Standard_Timer::FONTS ] ) ) );
		same( "$name comes: this font stays at Google", array( 1, 0 ), array( substr_count( $css, 'https://fonts.gstatic.com/s/lato/v24/f7.woff2' ), substr_count( $css, '/google-fonts/fonts/s/lato/v24/f7.woff2' ) ) );
	}
	// The disk does not keep it as a whole.
	srf_visit( array( 'cut' => array( 'f7.woff2' ) ) );
	$home();
	srf_timer();
	srf_asked();
	$page = $home();
	same( 'the disk is full: no cut file is left, and the page keeps the address of Google', array( false, true, false, array( 0, 0 ), true ), array( is_file( $at ), (bool) strpos( $page, 'fonts.googleapis.com' ), (bool) strpos( $page, '/cache/fonts/' ), srf_asked(), array_values( srf_wanted() )[0]['bad'] > 0 ) );
	// The same before the setting is on.
	srf_site( array( 'bad' => array( 3 => $html ) ) );
	$l = srk_do( 'standard-rocket' );
	same( 'the setting stays off, and it is said', array( 0, 1, 29 ), array( srf_on(), preg_match( '~did not all arrive, so the fonts still come from Google~', $l['message'] ), srf_files() ) );
	$GLOBALS['srf']['bad'] = array();
	srk_do( 'standard-rocket' );
	same( 'another night it works', array( 1, 30 ), array( srf_on(), srf_files() ) );
	// Nothing outside of this folder goes, and nothing that nobody can read.
	$sweep = Closure::bind( static function ( $name ) {
		return self::sweep( "x { src: url(https://fonts.gstatic.com$name) }" );
	}, null, 'GuardNgin_Rocket_Fonts' );
	file_put_contents( SRF_DIR . 'mine.woff2', 'x' );
	file_put_contents( SRF_DIR . 'fonts/s/shut.woff2', srf_font() );
	chmod( SRF_DIR . 'fonts/s/shut.woff2', 0 );
	is_readable( SRF_DIR . 'fonts/s/shut.woff2' ) || same( 'a file that nobody can read stays', array( 0, true ), array( $sweep( '/s/shut.woff2' ), is_file( SRF_DIR . 'fonts/s/shut.woff2' ) ) );
	same( 'a name that leads out of the folder', array( 0, true ), array( $sweep( '/s/../../mine.woff2' ), is_file( SRF_DIR . 'mine.woff2' ) ) );
	chmod( SRF_DIR . 'fonts/s/shut.woff2', 0644 );
} );

group( 'rocket, fonts: Google does not answer the timer', static function () {
	srf_visit( array( 'css' => false ) );
	wp_remote_get( 'https://www.example.com/' );
	same( 'some tries, and then it rests', array( true, true ), array( srf_timer() < 10, array_values( srf_wanted() )[0]['bad'] > 0 ) );
	srf_asked();
	wp_remote_get( 'https://www.example.com/' );
	same( 'the next page starts nothing', array( array( 0, 0 ), true ), array( srf_asked(), empty( $GLOBALS['cron'][ GuardNgin_Standard_Timer::FONTS ] ) ) );
	$all = srf_wanted();
	$all[ key( $all ) ]['bad'] -= 8 * DAY_IN_SECONDS;
	update_option( GuardNgin_Standard_Timer::FONTS, $all );
	wp_remote_get( 'https://www.example.com/' );
	same( 'a week later it is tried again', false, empty( $GLOBALS['cron'][ GuardNgin_Standard_Timer::FONTS ] ) );

	// PHP is killed each time.
	srf_visit();
	wp_remote_get( 'https://www.example.com/' );
	$url = key( srf_wanted() );
	for ( $n = 1; $n <= 3; $n++ ) {
		add_filter( 'pre_http_request', static function ( $r, $args, $at ) {
			if ( strpos( $at, 'fonts.g' ) ) {
				throw new Exception( 'PHP was killed' );
			}
			return $r;
		}, 1, 3 );
		unset( $GLOBALS['cron'][ GuardNgin_Standard_Timer::FONTS ] );
		delete_option( GuardNgin_Lock::NAME );
		try {
			GuardNgin_Standard_Timer::fetch_fonts();
		} catch ( Exception $e ) {
			unset( $e );
		}
		$left[] = array( srf_wanted()[ $url ]['dead'], round( ( $GLOBALS['cron'][ GuardNgin_Standard_Timer::FONTS ] - time() ) / 60 ) );
	}
	same( 'killed: the timer was planned before, and it counts', array( array( 1, 15.0 ), array( 2, 15.0 ), array( 3, 15.0 ) ), $left );
	srf_timer();
	same( 'after three times it rests', true, srf_wanted()[ $url ]['bad'] > 0 );

	// Another request has the lock. And a page that comes in the middle of the work.
	srf_visit();
	wp_remote_get( 'https://www.example.com/' );
	srf_asked();
	$lock = GuardNgin_Lock::take();
	GuardNgin_Standard_Timer::fetch_fonts();
	same( 'something else is at work: two minutes later', array( array( 0, 0 ), 2.0 ), array( srf_asked(), round( ( $GLOBALS['cron'][ GuardNgin_Standard_Timer::FONTS ] - time() ) / 60 ) ) );
	GuardNgin_Lock::give( $lock );
	$new = static function () {
		GuardNgin_Rocket_Fonts::ask( 'https://fonts.googleapis.com/css?family=New' );
	};
	add_action( 'http_api_debug', $new );
	GuardNgin_Standard_Timer::fetch_fonts();
	remove_action( 'http_api_debug', $new );
	same( 'a page that needs another one in this moment is not forgotten', true, isset( srf_wanted()['https://fonts.googleapis.com/css?family=New'] ) );
	srf_timer();
	same( 'and both come', array( array(), 2 ), array( srf_wanted(), count( glob( SRF_DIR . 'guardngin/*.css' ) ) ) );

	// A theme with another address on every page.
	for ( $n = 0; $n < 48; $n++ ) {
		file_put_contents( SRF_DIR . "guardngin/$n.css", 'x' );
	}
	GuardNgin_Rocket_Fonts::ask( 'https://fonts.googleapis.com/css?family=More' );
	srf_timer();
	same( 'fifty answers are kept, not more', array( 50, true ), array( count( glob( SRF_DIR . 'guardngin/*.css' ) ), array_values( srf_wanted() )[0]['bad'] > 0 ) );
	touch( SRF_DIR . 'guardngin/7.css', time() - 31 * DAY_IN_SECONDS );
	clearstatcache();
	delete_option( GuardNgin_Standard_Timer::FONTS );
	GuardNgin_Rocket_Fonts::ask( 'https://fonts.googleapis.com/css?family=More' );
	srf_timer();
	same( 'one that is older than a month makes room', array( 50, false, array() ), array( count( glob( SRF_DIR . 'guardngin/*.css' ) ), is_file( SRF_DIR . 'guardngin/7.css' ), srf_wanted() ) );

	// Not more than some of them.
	srf_visit();
	for ( $n = 0; $n < 30; $n++ ) {
		GuardNgin_Rocket_Fonts::ask( 'https://fonts.googleapis.com/css?family=F' . $n );
	}
	GuardNgin_Rocket_Fonts::ask( 'https://fonts.gstatic.com/s/a.woff2' );
	same( 'twenty addresses can wait, and only those of the CSS', array( 20, array() ), array( count( srf_wanted() ), preg_grep( '~gstatic~', array_keys( srf_wanted() ) ) ) );
	srf_timer( 400 );
	same( 'all of them come, and it ends', array( array(), true, 20 ), array( srf_wanted(), empty( $GLOBALS['cron'][ GuardNgin_Standard_Timer::FONTS ] ), count( glob( SRF_DIR . 'guardngin/*.css' ) ) ) );
} );

/** What WP Rocket does with its own parts of the head: the address of its file, or the CSS. Without an answer of Google both are empty. */
function srf_rocket_head( $items ) {
	$own = new WP_Rocket\Engine\Media\Fonts\Filesystem();
	foreach ( $items as $key => $item ) {
		if ( empty( $item['href'] ) || ! strpos( $item['href'], 'fonts.googleapis.com' ) ) {
			continue;
		}
		$file = 'css/' . $own->hash_to_path( md5( $item['href'] ) ) . '.css';
		$is   = is_file( SRF_DIR . $file ) || $own->write_font_css( $item['href'], 'google-fonts' );
		if ( $GLOBALS['srf_inside'] ) {
			$items[] = $is ? array( 'open_tag' => '<style>', 'inner_content' => file_get_contents( SRF_DIR . $file ) ) : array();
			unset( $items[ $key ] );
		} else {
			$items[ $key ]['href'] = $is ? 'https://www.example.com/wp-content/cache/fonts/1/google-fonts/' . $file : '';
			$items[ $key ]['data-wpr-hosted-gf-parameters'] = 'x';
		}
	}
	return $items;
}

group( 'rocket, fonts: the head of the page', static function () {
	// WP Rocket puts them there itself, and with no answer the address is empty: see tests/rocket-fonts.php.
	$google = html_entity_decode( SRF_CSS );
	$items  = array(
		array( 'rel' => 'preconnect', 'href' => 'https://fonts.gstatic.com/' ),
		'gf' => array( 'rel' => 'stylesheet', 'href' => $google, 'media' => 'print' ),
		array( 'rel' => 'preload', 'href' => 'https://www.example.com/a.css' ),
	);
	$head = static function ( $inside = false ) use ( $items ) {
		$GLOBALS['hooks']['rocket_head_items'] = array();
		srf_hooks();
		$GLOBALS['srf_inside'] = $inside;
		add_filter( 'rocket_head_items', 'srf_rocket_head', 1000 );
		return apply_filters( 'rocket_head_items', $items );
	};
	srf_visit();
	same( 'not here yet: the address of Google stays in the page', $items, $head() );
	same( 'nobody was asked', array( 0, 0 ), srf_asked() );
	same( 'the same with the CSS inside the page', array( $google ), array_values( array_filter( array_column( $head( true ), 'href' ), static function ( $h ) {
		return strpos( $h, 'googleapis' );
	} ) ) );
	srf_timer();
	srf_asked();
	$is = $head();
	same( 'here: its own file', array( 1, array( 0, 0 ), 3 ), array( preg_match( '~/cache/fonts/~', $is['gf']['href'] ), srf_asked(), count( $is ) ) );
	$is = $head( true );
	same( 'here, with the CSS inside: nothing of Google is put back', array( false, 1 ), array( isset( $is['gf'] ), substr_count( json_encode( array_values( $is ) ), 'font-face' ) > 0 ? 1 : 0 ) );
	same( 'no list: it stays as it is', 'x', GuardNgin_Standard_Timer::head_again( 'x' ) );
} );

group( 'rocket, fonts: a page that gave no answer', static function () {
	foreach ( array( 0, 429, 500, 503 ) as $code ) {
		srf_site( array( 'page' => '' ) );
		$web               = $GLOBALS['server'];
		$GLOBALS['server'] = static function ( $url, $args = array() ) use ( $web, $code ) {
			return preg_match( '~example\.com/$~', $url ) ? ( $code ? array( 'code' => $code, 'headers' => array(), 'body' => '' ) : new WP_Error( 'x', 'timed out' ) ) : $web( $url, $args );
		};
		$s   = null;
		$say = array();
		for ( $n = 0; $n < 9 && ( ! $say || 'wait' === end( $say ) ); $n++ ) {
			$say[] = GuardNgin_Rocket_Fonts::fetch( $s );
		}
		same( "$code: nobody knows its fonts, so the setting stays off this time", array( true, true ), array( count( $say ) > 1, ! in_array( end( $say ), array( '', 'wait' ), true ) ) );
	}
} );

$GLOBALS['server']   = null;
$GLOBALS['hooks']    = array();
$GLOBALS['template'] = 'x';
$GLOBALS['postmeta'] = array();
$GLOBALS['wpdb']     = new Fake_Db();
