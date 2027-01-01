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

group( 'trial: switched off, deleted, all in one process', static function () {
	$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads';
	$start = static function () {
		$GLOBALS['wpdb']    = new Fake_Db();
		$GLOBALS['cron']    = array();
		$GLOBALS['options'] = array( 'active_plugins' => array( GUARDNGIN_BASENAME, 'x/x.php' ) );
		GuardNgin_Schedule::activate();
		$GLOBALS['cron']    = array();
		request();
		$done = new ReflectionProperty( 'GuardNgin_Watch', 'done' );
		PHP_VERSION_ID < 80100 && $done->setAccessible( true );
		$done->setValue( null, array() );
		GuardNgin_Maillog::init();
		GuardNgin_Schedule::init();
		GuardNgin_Pictures::init();
		GuardNgin_Record::init();
		GuardNgin_Watch::init();
	};
	$work  = static function () {
		do_action( 'deactivated_plugin', GUARDNGIN_BASENAME, false );
		do_action( 'deleted_plugin', GUARDNGIN_BASENAME, true );
		do_action( 'deactivated_plugin', 'x/x.php', false );
		do_action( 'update_option_users_can_register', '0', '1' );
		do_action( 'wp_mail_succeeded', array( 'to' => 'x@example.com' ) );
		do_action( 'init' );
		do_action( 'shutdown' );
	};
	$start();
	do_action( 'update_option_users_can_register', '0', '1' );
	same( 'off: control, it does work before', true, null !== get_option( GuardNgin_Watch::NOTES, null ) );
	GuardNgin_Schedule::deactivate();
	$last = GuardNgin_Events::all( 0, 1 );
	same( 'off: the last event says who went', GUARDNGIN_BASENAME, $last ? $last[0]['data']['plugin'] : '' );
	$GLOBALS['options'] = array( 'blogname' => 'x' ); // uninstall.php.
	same( 'off: filters give their value back', 'text', apply_filters( 'rocket_advanced_cache_file', 'text' ) );
	$work();
	GuardNgin_Events::add( 'guard', 'x', 'info', 'x' );
	GuardNgin_Watch::plugin_off( 'y/y.php' );
	same( 'off: nothing is written any more', array( array( 'blogname' => 'x' ), array() ), array( $GLOBALS['options'], $GLOBALS['cron'] ) );

	// Deleted without switching it off, as "wp plugin delete" does it.
	$start();
	$GLOBALS['options'] = array( 'blogname' => 'x' );
	do_action( 'deleted_plugin', GUARDNGIN_BASENAME, true );
	$work();
	same( 'off: deleted while it is active', array( 'blogname' => 'x' ), array_diff_key( $GLOBALS['options'], array( 'active_plugins' => 1 ) ) );
	$start();
	do_action( 'update_option_users_can_register', '0', '1' );
	same( 'off: switched on again, it works again', true, null !== get_option( GuardNgin_Watch::NOTES, null ) );
	same( 'off: uninstall.php says it too', 1, preg_match( '~GuardNgin_Quiet::over\( true \)~', file_get_contents( GUARDNGIN_DIR . 'uninstall.php' ) ) );

	// The files are gone, and only what every request loads is in memory: no fatal error.
	$dir   = sys_get_temp_dir() . '/guardngin-gone-' . getmypid();
	$child = "$dir.php";
	mkdir( "$dir/includes", 0777, true );
	preg_match_all( "~^require_once GUARDNGIN_DIR \. 'includes/class-guardngin-([\w-]+)\.php'~m", file_get_contents( GUARDNGIN_DIR . 'guardngin.php' ), $every );
	same( 'off: control, the files of every request', true, count( $every[1] ) > 12 );
	foreach ( $every[1] as $f ) {
		copy( GUARDNGIN_DIR . "includes/class-guardngin-$f.php", "$dir/includes/class-guardngin-$f.php" );
	}
	preg_match( '~(?<=^function )guardngin_load_checks\(\) \{.*?^\}~ms', file_get_contents( GUARDNGIN_DIR . 'guardngin.php' ), $m );
	file_put_contents(
		$child,
		'<?php foreach ( array( "GUARDNGIN_DIR" => ' . var_export( "$dir/", true ) . ', "ABSPATH" => ' . var_export( "$dir/", true ) . ', "WP_CONTENT_DIR" => ' . var_export( "$dir/wp-content", true ) . ', "WP_PLUGIN_DIR" => ' . var_export( "$dir/wp-content/plugins", true ) . ', "GUARDNGIN_BASENAME" => "guardngin/guardngin.php", "GUARDNGIN_VERSION" => "9.0.0", "WPINC" => "wp-includes", "KB_IN_BYTES" => 1024, "MB_IN_BYTES" => 1048576, "GB_IN_BYTES" => 1073741824, "MINUTE_IN_SECONDS" => 60, "HOUR_IN_SECONDS" => 3600, "DAY_IN_SECONDS" => 86400, "WEEK_IN_SECONDS" => 604800 ) as $k => $v ) { defined( $k ) || define( $k, $v ); }
		ini_set( "log_errors", "0" );
		require ' . var_export( __DIR__ . '/stubs.php', true ) . ';
		foreach ( glob( GUARDNGIN_DIR . "includes/*.php" ) as $f ) { require_once $f; }
		function real_' . $m[0] . '
		array_map( "unlink", glob( GUARDNGIN_DIR . "includes/*.php" ) );
		clearstatcache();
		$GLOBALS["options"] = array();
		GuardNgin_Watch::init();
		GuardNgin_Record::init();
		GuardNgin_Events::add( "guard", "x", "info", "x" );
		do_action( "deactivated_plugin", "x/x.php", false );
		do_action( "shutdown" );
		try {
			real_guardngin_load_checks();
		} catch ( RuntimeException $e ) {
			echo "CAUGHT ";
		}
		echo "ALIVE:", count( get_option( "guardngin_events" ) );'
	);
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $child ) . ' 2>&1' );
	unlink( $child );
	wipe( $dir );
	same( 'off: without its files it still does not stop PHP', 'CAUGHT ALIVE:2', substr( $out, -300 ) );
} );

group( 'trial: the picture points after the night', static function () {
	$P                  = 'GuardNgin_Pictures';
	$GLOBALS['wpdb']    = new Fake_Db();
	$GLOBALS['cron']    = array();
	$old                = array( 'time' => 5, 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( 'pictures-webp', 'info', '0 of 29 pictures have a WebP copy' ) + array( 'step' => 'progress' ), GuardNgin_Tools::item( 'pictures-big', 'info', 'x' ) + array( 'step' => 'uploads' ) ) );
	$ids                = static function () {
		return array_column( get_option( GuardNgin_Runner::RESULTS )['pictures']['items'], 'id' );
	};
	foreach ( array( 3 => 'night', 13 => 'morning' ) as $hour => $name ) {
		$GLOBALS['options'] = array( GuardNgin_Runner::RESULTS => array( 'pictures' => $old ) );
		$GLOBALS['cron']    = array();
		$GLOBALS['zone']    = sprintf( '%+03d:00', ( $hour - (int) gmdate( 'G' ) + 36 ) % 24 - 12 );
		// Here browsers do not get the copies, so the point goes when it is looked at again.
		$lock = GuardNgin_Lock::take();
		$P::night();
		same( "$name: while a check runs, later", array( array( 'pictures-webp', 'pictures-big' ), true ), array( $ids(), isset( $GLOBALS['cron'][ $P::NIGHT ] ) ) );
		GuardNgin_Lock::give( $lock );
		$P::night();
		same( "$name: looked at again, then it is over", array( array( 'pictures-big' ), false ), array( $ids(), isset( $GLOBALS['cron'][ $P::NIGHT ] ) ) );
		same( "$name: the lock is free", true, '' !== ( $lock = GuardNgin_Lock::take() ) );
		GuardNgin_Lock::give( $lock );
	}
	$GLOBALS['options'] = array();
	$P::night();
	same( 'night: without a first check there is no half result', false, get_option( GuardNgin_Runner::RESULTS ) );
	unset( $GLOBALS['zone'] );
} );
