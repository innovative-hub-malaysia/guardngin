<?php
/**
 * What the first websites with many points showed: reasons that were guessed wrong, and looks that nobody repeated. lane 155.
 *
 * @package GuardNgin
 */

function_exists( 'as_google' ) || require_once __DIR__ . '/test-watch.php';
function_exists( 'divi_site' ) || require_once __DIR__ . '/test-divi.php';
function_exists( 'clean_site' ) || require_once __DIR__ . '/test-clean.php';
function_exists( 'over_look' ) || require_once __DIR__ . '/test-over.php';
function_exists( 'memory_line' ) || require_once __DIR__ . '/test-memory.php';

/** A website that gives this answer everywhere. */
function gaps_answers( $code ) {
	return static function () use ( $code ) {
		return array( 'code' => $code, 'headers' => array(), 'body' => '' );
	};
}

/** The point about robots.txt and the sitemap. $codes: path => answer, every other one is 404. */
function gaps_sitemap( $codes ) {
	GuardNgin_Tools::$errors = array();
	$GLOBALS['server']       = static function ( $url ) use ( $codes ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$is   = isset( $codes[ $path ] ) ? $codes[ $path ] : 404;
		return is_array( $is ) ? $is : array( 'code' => $is, 'headers' => array(), 'body' => '' );
	};
	$job = new GuardNgin_Job();
	do {
		$out = GuardNgin_Check_Hacked::sitemap( $job );
	} while ( null === $out );
	$GLOBALS['server'] = null;
	return $out[0];
}

group( 'gaps: a website that breaks off is not called a firewall', static function () {
	$log = ABSPATH . 'error_log';
	GuardNgin_Runner::load( 'hacked' );
	$say = static function ( $i ) {
		return array( $i['title'], (bool) strpos( $i['detail'], 'firewall refuses' ) || (bool) strpos( $i['detail'], 'Often a firewall' ), $i['unknown'] );
	};
	$old = array( 'It could not be checked whether Google gets the same page', true, 'try' );
	$new = array( 'The website broke off, so it is not known whether Google gets the same page', false, 'try' );
	same( 'google: refused, a firewall', $old, $say( as_google( gaps_answers( 403 ) ) ) );
	same( 'google: one page with an error, and nothing else says why', $old, $say( as_google( gaps_answers( 500 ) ) ) );
	file_put_contents( $log, memory_line( 30 ) );
	same( 'google: the memory was full in this minute', $new, $say( as_google( gaps_answers( 500 ) ) ) );
	same( 'google: refused, and the memory says nothing about that', $old, $say( as_google( gaps_answers( 403 ) ) ) );
	file_put_contents( $log, memory_line( HOUR_IN_SECONDS ) );
	same( 'google: the memory was full an hour ago, that is something else', $old, $say( as_google( gaps_answers( 500 ) ) ) );
	unlink( $log );
	update_option( GuardNgin_Breaks::OPTION, array( 'seen' => time() - 60 ) );
	same( 'google: the home page broke off a minute ago', $new, $say( as_google( gaps_answers( 500 ) ) ) );
	delete_option( GuardNgin_Breaks::OPTION );

	$i = gaps_sitemap( array( '/robots.txt' => 403 ) );
	same( 'sitemap: refused', array( 1, 0 ), array( substr_count( $i['detail'], 'Open both in a browser' ), substr_count( $i['detail'], 'broke off' ) ) );
	$i = gaps_sitemap( array( '/robots.txt' => 500 ) );
	same( 'sitemap: one error alone', 1, substr_count( $i['detail'], 'Open both in a browser' ) );
	$robots = array( 'code' => 200, 'headers' => array(), 'body' => "Sitemap: https://www.example.com/a.xml\nSitemap: https://www.example.com/b.xml\n" );
	$i      = gaps_sitemap( array( '/robots.txt' => $robots, '/a.xml' => 500, '/b.xml' => 500 ) );
	same( 'sitemap: two addresses with an error', array( 'robots.txt or the sitemap could not be read', 0, 1, 'try' ), array( $i['title'], substr_count( $i['detail'], 'Open both in a browser' ), substr_count( $i['detail'], 'The website itself broke off' ), $i['unknown'] ) );
	$i = gaps_sitemap( array( '/robots.txt' => $robots, '/a.xml' => 503, '/b.xml' => 503 ) );
	same( 'sitemap: 503 can come from a service in front', 1, substr_count( $i['detail'], 'Open both in a browser' ) );
} );

group( 'gaps: the form test says when the website itself broke off', static function () {
	divi_site( array( 11 => divi_text() ) );
	$id  = array_key_first( GuardNgin_Divitest::all( true ) );
	$log = ABSPATH . 'error_log';
	Divi_Site::$code = 500;
	same( 'form: an error alone', 1, substr_count( GuardNgin_Check_Forms::send( $id )['detail'], 'A firewall may block it' ) );
	file_put_contents( $log, memory_line( 5 ) );
	$i = GuardNgin_Check_Forms::send( $id );
	same( 'form: the memory was full', array( 'Form "Page 11": the test failed (500)', 0, 1 ), array( $i['title'], substr_count( $i['detail'], 'firewall' ), substr_count( $i['detail'], 'The website itself broke off when it got the form.' ) ) );
	Divi_Site::$code = 403;
	same( 'form: refused, whatever the memory says', 1, substr_count( GuardNgin_Check_Forms::send( $id )['detail'], 'A firewall may block it' ) );
	unlink( $log );
} );

// ---- Loader files --------------------------------------------------------------------------------------------------

/** What ManageWP Worker 4.9 writes into mu-plugins/0-worker.php, see buildLoaderContent() there. */
const GAPS_WORKER = <<<'PHP'
<?php

/*
Plugin Name: ManageWP - Worker Loader
Plugin URI: https://managewp.com
Description: This is automatically generated by the ManageWP Worker plugin to increase performance and reliability. It is automatically disabled when disabling the main plugin.
Author: GoDaddy
Version: 1.0.0
Author URI: https://godaddy.com
License: GPL2
Network: true
*/

if (!function_exists('untrailingslashit') || !defined('WP_PLUGIN_DIR')) {
    // WordPress is probably not bootstrapped.
    exit;
}

if (file_exists(untrailingslashit(WP_PLUGIN_DIR).'/worker/init.php')) {
    if (in_array('worker/init.php', (array) get_option('active_plugins')) ||
        (function_exists('get_site_option') && array_key_exists('worker/init.php', (array) get_site_option('active_sitewide_plugins')))) {
        $GLOBALS['mwp_is_mu'] = true;
        include_once untrailingslashit(WP_PLUGIN_DIR).'/worker/init.php';
    }
}

PHP;

/** The point about mu-plugins when this is in the folder. $files: name => text. */
function gaps_loaders( $files, $worker = true ) {
	clean_site( $worker ? array( 'plugins/worker/init.php' => '<?php // Worker.' ) : array() );
	foreach ( $files as $name => $text ) {
		put( WPMU_PLUGIN_DIR . '/' . $name, $text );
	}
	clearstatcache();
	$all = array_column( GuardNgin_Runner::step( 'security', 'loaders', new GuardNgin_Job() ), null, 'id' );
	foreach ( array_keys( $files ) as $name ) {
		unlink( WPMU_PLUGIN_DIR . '/' . $name );
	}
	return array( $all['security-mu-plugins']['status'], $all['security-mu-plugins']['title'], $all['security-mu-plugins']['detail'] );
}

group( 'gaps: the loader file of a known plugin is no sign, as long as it is exactly that', static function () {
	same( 'loader: known', array( 'ok', 'Only known files in mu-plugins', '0-worker.php (ManageWP Worker)' ), gaps_loaders( array( '0-worker.php' => GAPS_WORKER ) ) );
	same( 'loader: another comment is no other code', 'ok', gaps_loaders( array( '0-worker.php' => str_replace( 'Author: GoDaddy', 'Author: ManageWP', GAPS_WORKER ) ) )[0] );
	same( 'loader: one line more', array( 'ask', 'Files in mu-plugins: 1' ), array_slice( gaps_loaders( array( '0-worker.php' => GAPS_WORKER . "\n@include '/tmp/x';" ) ), 0, 2 ) );
	same( 'loader: another file in its place', 'ask', gaps_loaders( array( '0-worker.php' => str_replace( "'/worker/init.php'", "'/worker/x.php'", GAPS_WORKER ) ) )[0] );
	same( 'loader: only its name', 'ask', gaps_loaders( array( '0-worker.php' => "<?php\n/*\nPlugin Name: ManageWP - Worker Loader\n*/\n" ) )[0] );
	same( 'loader: its text under another name', 'ask', gaps_loaders( array( 'x.php' => GAPS_WORKER ) )[0] );
	same( 'loader: with a file of nobody', array( 'ask', 'Files in mu-plugins: 1' ), array_slice( gaps_loaders( array( '0-worker.php' => GAPS_WORKER, 'x.php' => '<?php echo 1;' ) ), 0, 2 ) );
	$old = gaps_loaders( array( '0-worker.php' => GAPS_WORKER ), false );
	same( 'loader: the plugin is gone, its file is a rest', array( 'ok', 1 ), array( $old[0], substr_count( $old[2], 'left behind by ManageWP Worker' ) ) );
	same( 'loader: gone, and the rest is not as it was', 'ask', gaps_loaders( array( '0-worker.php' => GAPS_WORKER . "\necho 1;" ), false )[0] );
	clean_empty();
} );

group( 'gaps: the cleaning says which sign stops it, and the page leads there', static function () {
	clean_site();
	$p    = 'GuardNgin_Clean_Proof';
	$sign = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' );
	same( 'sign: none', array( '', null ), array( $p::alarm(), $p::sign() ) );
	$GLOBALS['options']['guardngin_results']['files'] = array( 'time' => time(), 'items' => array( $sign ) );
	same( 'sign: its words as on the page', 1, substr_count( $p::alarm(), 'There is an open sign of a break-in: "2 files that do not belong in the image folder". Until somebody' ) );
	$i = GuardNgin_Clean_Look::item( 'yarpp', array( 'tables' => array( 'ab_yarpp' ), 'folders' => array(), 'options' => array(), 'jobs' => array() ) );
	same( 'sign: the point that waits knows it', array( 'info', 'files-uploads-php' ), array( $i['status'], isset( $i['stop'] ) ? $i['stop'] : '' ) );
	$all  = get_option( 'guardngin_results' );
	$html = gn_board( $sign, $i );
	update_option( 'guardngin_results', $all );
	same( 'sign: a link to it', 1, preg_match( '~page=guardngin\#files-uploads-php">Open that sign</a>~', $html ) );
	same( 'sign: and the place where it leads', 1, substr_count( $html, 'data-key="files-uploads-php"' ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'files-uploads-php' ) ) );
	same( 'sign: answered', '', $p::alarm() );
	clean_empty();
} );

// ---- Settings files of PHP -----------------------------------------------------------------------------------------

/** What an old break-in leaves. */
const GAPS_INI = "safe_mode = Off\ndisable_functions = NONE\nsafe_mode_gid = OFF\nopen_basedir = OFF\nexec = ON\nshell_exec = ON\n";

/** The point about these files, or null. $files: path in the folder of WordPress => text. */
function gaps_opened( $files ) {
	clean_site();
	$load = is_file( ABSPATH . 'wp-load.php' );
	$load || put( ABSPATH . 'wp-load.php', '<?php' ); // Whose files are these?
	foreach ( $files as $path => $text ) {
		put( ABSPATH . $path, $text );
	}
	clearstatcache();
	$i = GuardNgin_Check_Security::opened();
	$load || unlink( ABSPATH . 'wp-load.php' );
	foreach ( array_keys( $files ) as $path ) {
		unlink( ABSPATH . $path );
	}
	return $i ? $i[0] : null;
}

group( 'gaps: a settings file of PHP that opens what the hosting company has closed', static function () {
	GuardNgin_Runner::load( 'security' );
	$s = 'GuardNgin_Check_Security';
	same( 'ini: what an old break-in leaves', array( 'disable_functions = NONE', 'open_basedir = OFF', 'exec = ON', 'shell_exec = ON' ), $s::opens( GAPS_INI ) );
	same( 'ini: in quotes, with a remark, with the line ends of Windows', array( 'disable_functions = nothing', 'system = 1' ), $s::opens( "disable_functions = \"\" ; all\r\nsystem=1\r\n" ) );
	same( 'ini: what a hosting panel writes', array(), $s::opens( "; cPanel-generated\n[PHP]\nallow_url_fopen = On\nallow_url_include = Off\ndisplay_errors = Off\nmax_execution_time = 300\nmemory_limit = 256M\n" ) );
	same( 'ini: closed by the hosting company itself', array(), $s::opens( "disable_functions = exec,system\nopen_basedir = /home/a:/tmp\n" ) );
	same( 'ini: only a remark', array(), $s::opens( "; disable_functions = NONE\n" ) );
	same( 'ini: a copy of the whole php.ini', array(), $s::opens( "disable_functions =\n" . str_repeat( "; What this value does.\n", 300 ) ) );
	same( 'ini: program functions that are off', array(), $s::opens( "exec = Off\n" ) );

	same( 'ini: nothing there', null, gaps_opened( array() ) );
	same( 'ini: a normal one', null, gaps_opened( array( '.user.ini' => "memory_limit = 256M\n" ) ) );
	$i = gaps_opened( array( 'wp-content/php.ini' => GAPS_INI ) );
	same( 'ini: in wp-content', array( 'ask', 'Settings files of PHP that open closed functions: 1', '', 1, 1 ), array( $i['status'], $i['title'], $i['fix'], substr_count( $i['detail'], 'wp-content/php.ini (disable_functions = NONE, open_basedir = OFF, exec = ON, shell_exec = ON), from 20' ), substr_count( $i['detail'], 'GuardNgin deletes nothing here.' ) ) );
	same( 'ini: that is a sign of a break-in, and it needs the hosting', array( true, 'hosting' ), array( GuardNgin_Runner::is_sign( $i ), GuardNgin_Tools::place( array( 'items' => array( $i ) ) )['items'][0]['where'] ) );
	foreach ( array( 'php.ini', 'wp-admin/.user.ini', 'wp-content/plugins/other/php.ini', 'wp-content/uploads/2026/php.ini', 'wp-content/themes/theme/.user.ini' ) as $path ) {
		$i = gaps_opened( array( $path => GAPS_INI ) );
		same( "ini: $path", 1, substr_count( (string) ( $i ? $i['detail'] : '' ), $path . ' (' ) );
	}
	// Only an empty line: a person looks at it. It is a sign together with something else.
	$empty = "disable_functions =\nmemory_limit = 256M\n";
	$old   = time() - 100 * DAY_IN_SECONDS;
	$one   = static function ( $files, $closed = '', $before = null ) use ( $s, $old ) {
		clean_site();
		put( ABSPATH . 'wp-settings.php', '<?php' );
		put( ABSPATH . 'wp-content/plugins/ini-alone/a.php', '<?php' );
		foreach ( $files as $path => $text ) {
			put( ABSPATH . $path, $text );
		}
		foreach ( array_merge( array( 'wp-settings.php', 'wp-content/plugins/ini-alone/a.php' ), array_keys( $files ) ) as $path ) {
			touch( ABSPATH . $path, $old );
		}
		$before && $before();
		clearstatcache();
		$i = $s::opened( $closed );
		foreach ( array_merge( array( 'wp-content/plugins/ini-alone/a.php' ), array_keys( $files ) ) as $path ) {
			unlink( ABSPATH . $path );
		}
		return array( $i ? $i[0]['id'] : '', $i && GuardNgin_Runner::is_sign( $i[0] ), $i ? GuardNgin_Tools::who( $i[0] ) : '' );
	};
	$plug  = 'wp-content/plugins/ini-alone/php.ini';
	$calm  = array( 'security-php-look', false, 'team' );
	$sign  = array( 'security-php-opened', true );
	same( 'ini: an empty line alone is for a person, and no sign', $calm, $one( array( $plug => $empty ) ) );
	same( 'ini: the same in uploads, where no program is beside it', $calm, $one( array( 'wp-content/uploads/2026/php.ini' => $empty ) ) );
	same( 'ini: an empty line, and the hosting has closed such functions', $sign, array_slice( $one( array( $plug => $empty ), 'dl, Exec,mail' ), 0, 2 ) );
	same( 'ini: an empty line, and the hosting has closed something else', $calm, $one( array( $plug => $empty ), 'dl,mail' ) );
	same( 'ini: an empty line, and newer than all beside it', $sign, array_slice( $one( array( $plug => $empty ), '', static function () use ( $plug, $old ) {
		touch( ABSPATH . $plug, $old + 2 * DAY_IN_SECONDS );
	} ), 0, 2 ) );
	same( 'ini: an empty line, newer by some hours', $calm, $one( array( $plug => $empty ), '', static function () use ( $plug, $old ) {
		touch( ABSPATH . $plug, $old + 2 * HOUR_IN_SECONDS );
	} ) );
	same( 'ini: in uploads, newer than WordPress', $sign, array_slice( $one( array( 'wp-content/uploads/2026/php.ini' => $empty ), '', static function () use ( $old ) {
		touch( ABSPATH . 'wp-content/uploads/2026/php.ini', $old + 2 * DAY_IN_SECONDS );
	} ), 0, 2 ) );
	same( 'ini: an empty line in two folders', $sign, array_slice( $one( array( $plug => $empty, 'wp-content/uploads/php.ini' => $empty ) ), 0, 2 ) );
	same( 'ini: more than an empty line', $sign, array_slice( $one( array( $plug => $empty . "exec = On\n" ) ), 0, 2 ) );
	same( 'ini: does PHP read it?', array( true, true, false, null, false, true, false, null, null ), array( $s::reads( '.user.ini', 'fpm-fcgi' ), $s::reads( '.user.ini', 'litespeed' ), $s::reads( '.user.ini', 'apache2handler' ), $s::reads( '.user.ini', 'cli' ), $s::reads( 'php.ini', 'fpm-fcgi' ), $s::reads( 'php.ini', 'cgi-fcgi' ), $s::reads( 'php.ini', 'apache2handler' ), $s::reads( 'php.ini', 'litespeed' ), $s::reads( 'php.ini', 'cli' ) ) );
	clean_empty();
} );

// ---- Only what this website has ------------------------------------------------------------------------------------

group( 'gaps: the sentence about pages that GuardNgin cannot open names only what is here', static function () {
	$six = '';
	for ( $n = 6; $n; $n-- ) {
		$six .= over_error( $n * 9 );
	}
	$say = static function ( $plugins, $forms, $pages = array() ) use ( $six ) {
		$GLOBALS['options']['active_plugins']                       = $plugins;
		$GLOBALS['options'][ GuardNgin_Runner::RESULTS ]['forms'] = array( 'time' => time(), 'items' => array( GuardNgin_Tools::item( $forms, 'info', 'x' ) ) );
		preg_match( '~It can be .*?by itself\.|Forms [a-z ]*send through these\.~', over_look( $six, $pages )['errors-php-now'], $m );
		return $m ? $m[0] : '';
	};
	$had  = isset( $GLOBALS['options']['active_plugins'] ) ? $GLOBALS['options']['active_plugins'] : array();
	$shop = array( 'woocommerce/woocommerce.php' );
	same( 'pages: no shop and no form', 'It can be a page for people who are logged in. GuardNgin cannot open that by itself.', $say( array(), 'forms-none' ) );
	same( 'pages: a form', 'It can be a page for people who are logged in or a form that somebody sends. GuardNgin cannot open those by itself.', $say( array(), 'forms-page-1' ) );
	same( 'pages: a shop and a form', 'It can be a page for people who are logged in, the cart or a form that somebody sends. GuardNgin cannot open those by itself.', $say( $shop, 'forms-page-1' ) );
	same( 'doors: without a shop', 'Forms send through these.', $say( array(), 'forms-page-1', array( 'admin-ajax' => 500 ) ) );
	same( 'doors: with a shop', 'Forms and the shop send through these.', $say( $shop, 'forms-page-1', array( 'admin-ajax' => 500 ) ) );
	$GLOBALS['options']['active_plugins'] = $had;
	unset( $GLOBALS['options'][ GuardNgin_Runner::RESULTS ]['forms'] );
} );

// ---- A form that could not be tested -------------------------------------------------------------------------------

/** The pages of divi_site(), but these addresses give this error so many times. */
function gaps_breaks( $times, $code = 500 ) {
	$pages             = $GLOBALS['server'];
	$GLOBALS['gaps_n'] = 0;
	$GLOBALS['server'] = static function ( $url, $args = array() ) use ( $pages, $times, $code ) {
		return ++$GLOBALS['gaps_n'] <= $times ? array( 'code' => $code, 'headers' => array(), 'body' => '' ) : $pages( $url, $args );
	};
}

group( 'gaps: a form whose page broke off is tested in the next night', static function () {
	divi_site( array( 11 => divi_text() ) );
	GuardNgin_Places::$html = array();
	gaps_breaks( 1 );
	$i = divi_points( true )[0];
	same( 'broke once: asked again at once, and the test is sent', array( 'ok', 1 ), array( $i['status'], count( Divi_Site::$posts ) ) );
	divi_site( array( 11 => divi_text() ) );
	gaps_breaks( PHP_INT_MAX );
	$i = divi_points( true )[0];
	same( 'broke: not tested, and it says what comes', array( 'Form "Page 11": not tested', 'try', 1, 1, 0 ), array( $i['title'], $i['unknown'], substr_count( $i['detail'], 'Its page could not be read: ' ), substr_count( $i['detail'], 'GuardNgin tries again in the next nights.' ), count( Divi_Site::$posts ) ) );
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ]['forms'] = array( 'time' => time(), 'items' => array( $i + array( 'step' => 'divi' ) ) );
	same( 'broke: and the next night has it', true, in_array( 'forms:divi', GuardNgin_Runner::parts( 'daily' ), true ) );
	unset( $GLOBALS['options'][ GuardNgin_Runner::RESULTS ]['forms'] );
	divi_site( array( 11 => divi_text() ) );
	same( 'broke: in that night it is tested', array( 'ok', 1 ), array( divi_points( true )[0]['status'], count( Divi_Site::$posts ) ) );

	// A form in a footer, and the page that shows it does not open.
	$only = static function () {
		unset( $GLOBALS['options'][ GuardNgin_Places::OPTION ], $GLOBALS['options'][ GuardNgin_Places::PARTS ] );
		GuardNgin_Places::$html = array();
		divi_site( array( 20 => divi_text() ), array( 20 => 'et_footer_layout' ) );
	};
	$only();
	gaps_breaks( PHP_INT_MAX );
	$i = divi_points( true )[0];
	same( 'footer: its page did not open', array( 'try', 1, 1 ), array( $i['unknown'], substr_count( $i['detail'], 'a page where it can be did not open' ), substr_count( $i['detail'], 'GuardNgin tries again in the next nights.' ) ) );
	$only();
	Divi_Site::$pages = array( home_url( '/' ) => '' );
	$i = divi_points( true )[0];
	same( 'footer: everything opened, and it is nowhere', array( 'never', 1, 0 ), array( $i['unknown'], substr_count( $i['detail'], 'so its page is not known' ), substr_count( $i['detail'], 'tries again' ) ) );
	unset( $GLOBALS['options'][ GuardNgin_Places::OPTION ], $GLOBALS['options'][ GuardNgin_Places::PARTS ] );
	GuardNgin_Places::$html = array();
} );

// ---- Another version of PHP ----------------------------------------------------------------------------------------

group( 'gaps: after a change of the PHP version it says what is lower now', static function () {
	GuardNgin_Runner::load( 'php' );
	GuardNgin_Quiet::load( 'phpwas' );
	$p    = 'GuardNgin_Phpwas';
	$good = array( 'version' => '8.1.30', 'memory_limit' => '256M', 'post_max_size' => '256M', 'upload_max_filesize' => '256M', 'max_execution_time' => '0', 'max_input_time' => '300', 'max_input_vars' => '5000', 'modules' => array( 'imagick', 'igbinary', 'sodium', 'opcache' ) );
	$new  = array( 'version' => '8.3.14', 'post_max_size' => '8M', 'max_execution_time' => '30', 'modules' => array( 'sodium', 'opcache' ) ) + $good;
	$say  = 'PHP was changed from 8.1 to 8.3, and since then these values are lower: post_max_size 8M (256M before), max_execution_time 30 (no limit before), and these modules are off: imagick, igbinary. The hosting company keeps them for each PHP version, so they have to be set for the new one too.';
	delete_option( $p::OPTION );
	same( 'php: the first look knows no other one', '', $p::look( $good ) );
	same( 'php: a small update is no other version', '', $p::look( array( 'version' => '8.1.31', 'post_max_size' => '128M' ) + $good ) );
	$p::look( $good );
	same( 'php: both in one sentence', $say, $p::look( $new ) );
	same( 'php: it stays as long as it is so', $say, $p::look( $new ) );
	same( 'php: nobody can ask for one of them today', $say, $p::look( array( 'post_max_size' => null, 'modules' => null ) + $new ) );
	same( 'php: one was set again', false, strpos( $p::look( array( 'post_max_size' => '256M' ) + $new ), 'post_max_size' ) );
	same( 'php: all of them are as before, or higher', '', $p::look( array( 'version' => '8.3.14', 'post_max_size' => '512M' ) + $good ) );

	$rest = array( 'display_errors' => '', 'log_errors' => '1', 'zlib.output_compression' => '', 'prepend' => '', 'since' => $say );
	$at   = static function ( $v ) use ( $rest ) {
		return array_keys( array_filter( array_column( GuardNgin_Check_Php::judge( $v + $rest ), 'detail', 'id' ), static function ( $text ) {
			return false !== strpos( $text, 'PHP was changed from 8.1 to 8.3' );
		} ) );
	};
	same( 'php: beside the values that are too low', array( 'php-values' ), $at( $new ) );
	same( 'php: beside the modules', array( 'php-modules' ), $at( array( 'post_max_size' => '128M', 'max_execution_time' => '300' ) + $new ) );
	same( 'php: lower, and still enough', array( 'php-version' ), $at( array( 'post_max_size' => '128M', 'max_execution_time' => '300', 'modules' => $good['modules'] ) + $new ) );
	same( 'php: nothing to say', array(), array_filter( array_column( GuardNgin_Check_Php::judge( array( 'since' => '' ) + $good + $rest ), 'detail' ), static function ( $text ) {
		return false !== strpos( $text, 'PHP was changed' );
	} ) );
	delete_option( $p::OPTION );
} );
