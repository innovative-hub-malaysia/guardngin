<?php
/**
 * Tests of what the review of 1.3 and a trial on a real WordPress found.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/rocket.php';

group( 'trial: what hides behind an update cache', static function () {
	$c     = 'GuardNgin_Check_Hacked';
	$name  = md5( 'a paid plugin' );
	$bytes = '';
	for ( $i = 0; $i < 2600; $i++ ) {
		$bytes .= md5( "payload $i", true );
	}
	$code  = base64_encode( $bytes ); // 55 KB.
	$link  = 'https://shop.example.net/edd-sl/package_download/' . substr( $code, 0, 400 );
	$cache = static function ( $more = array(), $other = array(), $value = null ) use ( $link ) {
		$json = json_encode( $more + array( 'new_version' => '3.1', 'slug' => 'a-paid-plugin', 'package' => $link, 'download_link' => $link, 'sections' => array( 'changelog' => '<p>Fix</p>' ) ) );
		return serialize( array( 'timeout' => 1735600000, 'value' => func_num_args() > 2 ? $value : $json ) + $other );
	};
	$odd   = static function ( $value ) use ( $c, $name ) {
		return $c::judge_option( $name, $value, array( 'example.com' ) )['odd'];
	};
	$list  = static function ( $size, $before, $after ) use ( $code ) {
		return implode( $after, array_map( static function ( $p ) use ( $before ) {
			return $before . $p;
		}, str_split( $code, $size ) ) );
	};
	$gif   = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
	$png   = 'data:image/png;base64,' . base64_encode( "\x89PNG\r\n\x1a\n" . $bytes );
	$rows  = "\n" . str_repeat( '=', 260 ) . "\n";
	foreach ( array(
		'as it is'                   => $cache(),
		'value null'                 => $cache( array(), array(), null ),
		'value empty'                => $cache( array(), array(), '' ),
		'value false'                => $cache( array(), array(), false ),
		'a third key'                => $cache( array(), array( 'checked' => 1735600000, 'beta' => 'no' ) ),
		'pictures in the changelog'  => $cache( array( 'sections' => array( 'changelog' => "<img src=\"$gif\"><img src='$png'>" ) ) ),
		'ordinary changelog'         => $cache( array( 'icons' => array( '1x' => 'https://shop.example.net/wp-content/uploads/edd/2024/01/icon-of-the-plugin-128x128.png?rev=2818463' ), 'sections' => array( 'changelog' => str_repeat( '<a href="https://shop.example.net/docs/how-to-use-the-new-WooCommerce-blocks-2/">WC_Product_Variable_Data_Store_CPT, woocommerce_rest_prepare_product_object, getElementsByClassName</a> ', 40 ) . $rows . sha1( 'x' ) ) ) ),
	) as $what => $value ) {
		same( "cache, honest: $what", false, $odd( $value ) );
	}
	foreach ( array(
		'80 KB in addresses'         => $cache( array( 'sections' => array( 'changelog' => $list( 1900, 'https://x.example.net/', ' ' ) ) ) ),
		'pieces of 150'              => $cache( array( 'sections' => array( 'changelog' => $list( 150, '', ' ' ) ) ) ),
		'pieces of 40 in a list'     => $cache( array( 'banners' => str_split( substr( $code, 0, 2000 ), 40 ) ) ),
		'pieces in the names'        => $cache( array( 'banners' => array_fill_keys( str_split( substr( $code, 0, 2000 ), 40 ), 1 ) ) ),
		'coded homepage'             => $cache( array( 'homepage' => $link ) ),
		'many packages, deeper'      => $cache( array( 'banners' => array( array( 'package' => $link ), array( 'package' => $link ) ) ) ),
		'a long package'             => $cache( array( 'package' => 'https://shop.example.net/' . substr( $code, 0, 5000 ) ) ),
		'two addresses in a package' => $cache( array( 'package' => $link . ' ' . $link ) ),
		'script of another host'     => $cache( array( 'sections' => array( 'changelog' => '<script src="https://x.example.net/a.js"></script>' ) ) ),
		'script in a picture tag'    => $cache( array( 'sections' => array( 'changelog' => '<img src="x" onerror="go()">' ) ) ),
		'a picture that is none'     => $cache( array( 'sections' => array( 'changelog' => 'data:image/png;base64,' . $code ) ) ),
		'code in a real picture'     => $cache( array( 'sections' => array( 'changelog' => 'data:image/gif;base64,' . base64_encode( 'GIF89a <?php echo 1; ' . $bytes ) ) ) ),
		'code in the third key'      => $cache( array(), array( 'x' => array( substr( $code, 0, 900 ) ) ) ),
		'value is a number'          => $cache( array(), array(), 5 ),
	) as $what => $value ) {
		same( "cache, still a point: $what", true, $odd( $value ) );
	}
} );

group( 'trial: a visitor never clears the page cache for new keys', static function () {
	$S                  = 'GuardNgin_Schedule';
	$GLOBALS['wpdb']    = new Fake_Db();
	$GLOBALS['cron']    = array();
	$GLOBALS['steps']   = array();
	$GLOBALS['options'] = array( 'active_plugins' => array( 'wp-rocket/wp-rocket.php' ), $S::KEYS => 'old' );
	$visit              = static function () {
		request();
		GuardNgin_Schedule::init();
		do_action( 'init' );
	};
	// PHP stops in the middle of the clearing, each time.
	for ( $n = 1; $n < 7; $n++ ) {
		$visit();
		same( "keys: visitor $n clears nothing", min( $n - 1, 3 ), count( $GLOBALS['steps'] ) );
		same( "keys: no mark $n", false, get_option( $S::CLEARING ) );
		same( "keys: the timer is planned $n", true, isset( $GLOBALS['cron'][ $S::KEYS ] ) );
		unset( $GLOBALS['cron'][ $S::KEYS ] );
		$GLOBALS['stop_at'] = count( $GLOBALS['steps'] ) + 1;
		$S::new_keys();
		$GLOBALS['stop_at'] = 0;
	}
	same( 'keys: three times a day at most, also when it breaks off', 3, count( $GLOBALS['steps'] ) );
	// A day later it works.
	foreach ( $GLOBALS['options']['guardngin_fix_log'] as $n => $l ) {
		$GLOBALS['options']['guardngin_fix_log'][ $n ]['time'] -= DAY_IN_SECONDS;
	}
	$GLOBALS['cron'] = array();
	$S::new_keys();
	$visit();
	same( 'keys: done, and it is over', array( 4, false ), array( count( $GLOBALS['steps'] ), isset( $GLOBALS['cron'][ $S::KEYS ] ) ) );
} );

group( 'trial: what kind of email error', static function () {
	foreach ( array(
		'550 No such user weblogin@example.com'                                                => 'failed (address refused)',
		'SMTP Error: The following recipients failed: login@example.com: 550 5.1.1 User unknown' => 'failed (address refused)',
		'Invalid address:  (From): password-reset'                                             => 'failed (address refused)',
		'SMTP Error: Could not authenticate.'                                                  => 'failed (login refused)',
		'535 5.7.8 Username and Password not accepted.'                                        => 'failed (login refused)',
		'Authentication failed for the address info@example.com: 535 5.7.3'                    => 'failed (login refused)',
		'534-5.7.9 Application-specific password required.'                                    => 'failed (login refused)',
		'530 5.7.0 Authentication Required.'                                                   => 'failed (login refused)',
		'Invalid login'                                                                        => 'failed (login refused)',
		'552 Message rejected: it speaks about a password'                                     => 'failed',
		'550 Rejected: connect@example.com' => 'failed',
		'SMTP connect() failed. login.example.com'                                             => 'failed (no connection)',
	) as $text => $want ) {
		$GLOBALS['options'] = array();
		GuardNgin_Maillog::failed( new WP_Error( 'wp_mail_failed', $text, array( 'to' => 'x@example.com' ) ) );
		same( "kind: $text", $want, GuardNgin_Maillog::all()[0]['result'] );
	}
} );

group( 'trial: a warning in a file of WordPress', static function () {
	$core = ABSPATH . WPINC . '/trial-core.php';
	$them = ABSPATH . 'trial-plugin.php';
	file_put_contents( $core, "<?php\nfunction trial_core( \$do = null ) {\n\tif ( \$do ) {\n\t\treturn \$do();\n\t}\n\ttrigger_error( 'from core' );\n\treturn 'done';\n}\n" );
	file_put_contents( $them, "<?php\nfunction trial_plugin() {\n\treturn trial_core();\n}\n" );
	require $core;
	require $them;
	$seen = array();
	set_error_handler( static function ( $no, $text ) use ( &$seen ) {
		$seen[] = $text;
		return true;
	} );
	$log  = ini_set( 'log_errors', '1' );
	$file = ini_set( 'error_log', ABSPATH . 'trial.log' );
	$back = GuardNgin_Quiet::run( static function () {
		return trial_core();
	} );
	same( 'core: our call is not printed, but in the log', array( 'done', array(), true ), array( $back, $seen, is_file( ABSPATH . 'trial.log' ) && false !== strpos( file_get_contents( ABSPATH . 'trial.log' ), 'from core' ) ) );
	GuardNgin_Quiet::run( static function () {
		return trial_core( 'trial_plugin' ); // As a hook that another plugin uses.
	} );
	same( 'core: the call of another plugin is its own', array( 'from core' ), $seen );
	trial_core();
	same( 'core: after our work nothing is kept back', 2, count( $seen ) );
	ini_set( 'log_errors', (string) $log );
	ini_set( 'error_log', (string) $file );
	restore_error_handler();
	array_map( 'unlink', array_filter( array( $core, $them, ABSPATH . 'trial.log' ), 'is_file' ) );
} );
