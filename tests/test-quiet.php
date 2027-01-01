<?php
/**
 * Tests of the request of a visitor: whatever GuardNgin does in it, nothing is printed and nothing stops it.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/rocket.php';

/** Without a key: only the hooks, no update checker. */
class Quiet_Updates extends GuardNgin_Updates {
	const PUBLIC_KEY = '';
}

/** The hooks of every request, as guardngin.php connects them. */
function quiet_request() {
	request();
	$done = new ReflectionProperty( 'GuardNgin_Watch', 'done' );
	PHP_VERSION_ID < 80100 && $done->setAccessible( true );
	$done->setValue( null, array() );
	Quiet_Updates::init();
	GuardNgin_Maillog::init();
	GuardNgin_Schedule::init();
	GuardNgin_Pictures::init();
	GuardNgin_Rules::init();
	GuardNgin_Record::init();
	GuardNgin_Watch::init();
	defined( 'GUARDNGIN_FILE' ) || define( 'GUARDNGIN_FILE', dirname( __DIR__ ) . '/guardngin.php' );
	GuardNgin_Way_Home::init(); // lane 157
}

/**
 * Do something in the request of a visitor, on a website where the database cannot write and errors are shown.
 *
 * @param callable $do   Work.
 * @param bool     $show Are database errors shown?
 * @return array What the visitor gets, what the work gives back, and the state after it.
 */
function visitor( $do, $show = true ) {
	$db              = $GLOBALS['wpdb'];
	$db->full        = true;
	$db->show_errors = $show;
	$db->logged      = array();
	$db->last_error  = 'of another plugin';
	$back            = null;
	ob_start();
	try {
		$back = $do();
	} catch ( Throwable $e ) {
		echo 'STOPPED: ' . $e->getMessage(); // phpcs:ignore
	}
	$out             = ob_get_clean();
	$after           = array( $db->show_errors, $db->last_error );
	$db->full        = false;
	$db->show_errors = false;
	return array( 'out' => $out, 'back' => $back, 'after' => $after, 'tried' => count( $db->logged ) );
}

/**
 * The same with errors shown and not shown, and with a plugin that throws when one of our options is saved.
 *
 * @param string   $name    Test.
 * @param callable $prepare Before each.
 * @param callable $do      Work.
 * @param mixed    $back    What it must give back.
 * @param string   $option  Option where another plugin throws. Empty = none.
 */
function quiet_test( $name, $prepare, $do, $back = null, $option = '' ) {
	foreach ( array( true, false ) as $show ) {
		$prepare();
		$is = visitor( $do, $show );
		same( "quiet $name: nothing printed" . ( $show ? '' : ' (not shown)' ), array( '', $back, array( $show, 'of another plugin' ) ), array( $is['out'], $is['back'], $is['after'] ) );
		same( "quiet $name: it did try to write", true, $is['tried'] > 0 );
	}
	if ( $option ) {
		$prepare();
		$GLOBALS['throw_on'] = $option;
		$is                  = visitor( $do );
		$GLOBALS['throw_on'] = '';
		same( "quiet $name: nothing stops the visitor", array( '', $back, array( true, 'of another plugin' ) ), array( $is['out'], $is['back'], $is['after'] ) );
	}
}

group( 'quiet: the request of a visitor', static function () {
	$GLOBALS['wpdb']    = new Fake_Db();
	$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads';
	$GLOBALS['cron']    = array();
	is_dir( $GLOBALS['uploads'] ) || mkdir( $GLOBALS['uploads'], 0777, true );
	$log = ini_set( 'error_log', ABSPATH . 'quiet.log' );
	$old = ini_set( 'log_errors', '1' );
	$new = static function () {
		$GLOBALS['options'] = array();
		$GLOBALS['steps']   = array();
		quiet_request();
	};

	// The test itself must be able to fail.
	$new();
	$is = visitor( static function () {
		update_option( 'x', 1 );
	} );
	same( 'quiet control: a write of another plugin is shown', array( true, 1 ), array( false !== strpos( $is['out'], 'table is full' ), $is['tried'] ) );

	$mail = array( 'to' => 'visitor@example.com', 'subject' => 'Hello' );
	quiet_test( 'email log', $new, static function () use ( $mail ) {
		do_action( 'wp_mail_succeeded', $mail );
	}, null, GuardNgin_Maillog::OPTION );
	quiet_test( 'email log, failed email', $new, static function () use ( $mail ) {
		do_action( 'wp_mail_failed', new WP_Error( 'x', 'SMTP connect() failed', $mail ) );
	}, null, GuardNgin_Maillog::OPTION );

	// An email of a form test is still stopped when the log cannot be written.
	quiet_test( 'form test', static function () use ( $new ) {
		$new();
		WPCF7_Submission::$data = array( 'your-name' => 'IHTEST' );
	}, static function () {
		return apply_filters( 'pre_wp_mail', null, array( 'to' => 'client@example.com', 'subject' => 'x', 'headers' => '' ) );
	}, true, GuardNgin_Maillog::OPTION );
	WPCF7_Submission::$data = null;

	quiet_test( 'change log', $new, static function () {
		GuardNgin_Events::add( 'guard', 'x', 'info', 'x' );
	}, null, GuardNgin_Events::OPTION );
	quiet_test( 'change log, from a hook', $new, static function () {
		do_action( 'update_option_users_can_register', '0', '1' );
	}, null, GuardNgin_Events::OPTION );
	quiet_test( 'notes of the watch', $new, static function () {
		return apply_filters( 'rocket_advanced_cache_file', '<?php // x' );
	}, '<?php // x', GuardNgin_Watch::NOTES );

	if ( GuardNgin_Pictures::engine() ) {
		quiet_test( 'WebP', static function () use ( $new ) {
			$new();
			$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'upload_files' ) );
			$GLOBALS['posts']     = array( 7 => array( 'type' => 'image/jpeg', 'time' => time() ) );
			$GLOBALS['postmeta']  = array( 7 => array( '_wp_attached_file' => 'a.jpg' ) );
		}, static function () {
			return apply_filters( 'wp_generate_attachment_metadata', array( 'file' => 'a.jpg' ), 7 );
		}, array( 'file' => 'a.jpg' ) );
		$GLOBALS['stub_user'] = array( 'id' => 0, 'caps' => array() );
	}

	// PHP was killed during the test of a rule.
	$rules = static function () use ( $new ) {
		$new();
		file_put_contents( $GLOBALS['uploads'] . '/.htaccess', '# new' );
		$GLOBALS['options'][ GuardNgin_Rules::OPEN ] = array( 'time' => time() - DAY_IN_SECONDS, 'key' => 'x', 'was' => base64_encode( '# new' ), 'copy' => '' );
	};
	quiet_test( 'rules', $rules, static function () {
		do_action( 'init' );
	} );
	unlink( $GLOBALS['uploads'] . '/.htaccess' );

	// PHP was killed while the pages were cleared. The mark cannot be written: then not every visitor clears them all.
	$clearing = static function () use ( $new ) {
		$new();
		$GLOBALS['options'][ GuardNgin_Schedule::CLEARING ] = ( time() - 60 ) . '|0';
	};
	quiet_test( 'cache', $clearing, static function () {
		do_action( 'init' );
	}, null, GuardNgin_Schedule::CLEARING );
	same( 'quiet cache: without the mark nothing is cleared', array(), $GLOBALS['steps'] );
	$clearing();
	$GLOBALS['stop_at'] = 1;
	ob_start();
	do_action( 'init' );
	$GLOBALS['stop_at'] = 0;
	same( 'quiet cache: WP Rocket stops, the visitor goes on, and the mark stays for later', array( '', array( 'pages' ), time() . '|1' ), array( ob_get_clean(), $GLOBALS['steps'], get_option( GuardNgin_Schedule::CLEARING ) ) );

	quiet_test( 'timer', static function () use ( $new ) {
		$new();
		$GLOBALS['stub_admin'] = true; // admin-ajax.php, also of a visitor.
	}, static function () {
		do_action( 'init' );
	}, null, GuardNgin_Schedule::VERSION );
	$GLOBALS['stub_admin'] = false;

	quiet_test( 'lock', $new, static function () {
		GuardNgin_Lock::give( 'x' );
		return GuardNgin_Lock::take();
	}, '' );
} );

group( 'quiet: errors of others stay', static function () {
	$GLOBALS['wpdb'] = new Fake_Db();
	quiet_request();
	// Another plugin stops with a warning in the middle of our work, and with one after it.
	$seen = array();
	$was  = set_error_handler(
		static function ( $no, $text ) use ( &$seen ) {
			$seen[] = $text;
			return true;
		}
	);
	$file = ABSPATH . 'another-plugin.php';
	file_put_contents( $file, "<?php\ntrigger_error( 'of another plugin' );\nreturn 'work';\n" );
	$back = GuardNgin_Quiet::run(
		static function () use ( $file ) {
			return include $file;
		}
	);
	unlink( $file );
	trigger_error( 'after it' );
	restore_error_handler();
	same( 'quiet a warning outside GuardNgin goes on, and the old handler is back', array( 'work', array( 'of another plugin', 'after it' ) ), array( $back, $seen ) );
	same( 'quiet the first handler is back too', true, set_error_handler( $was ) === $was );
	restore_error_handler();

	// While WP Rocket clears the pages, errors of the database are its own.
	$shown = null;
	$GLOBALS['wpdb']->show_errors = true;
	$GLOBALS['options']           = array( GuardNgin_Schedule::CLEARING => ( time() - 60 ) . '|0' );
	$GLOBALS['steps']             = new class( $shown ) extends ArrayObject {
		private $shown;
		public function __construct( &$shown ) {
			$this->shown = &$shown;
			parent::__construct();
		}
		#[\ReturnTypeWillChange]
		public function offsetSet( $k, $v ) {
			$this->shown = $GLOBALS['wpdb']->show_errors;
			parent::offsetSet( $k, $v );
		}
	};
	do_action( 'init' );
	same( 'quiet errors of WP Rocket stay as they are', true, $shown );
	$GLOBALS['steps'] = array();

	// One piece of work in another: only the outer one puts the state back.
	$in = null;
	GuardNgin_Quiet::run(
		static function () use ( &$in ) {
			GuardNgin_Quiet::run( 'time' );
			$in = $GLOBALS['wpdb']->show_errors;
		}
	);
	same( 'quiet inside another', array( false, true ), array( $in, $GLOBALS['wpdb']->show_errors ) );
	$GLOBALS['wpdb']->show_errors = false;
} );

group( 'quiet: a warning of GuardNgin itself', static function () {
	$GLOBALS['wpdb']    = new Fake_Db();
	$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads';
	$dir                = $GLOBALS['uploads'] . '/closed';
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	file_put_contents( $dir . '/a.jpg.webp', 'x' );
	quiet_request();
	$GLOBALS['posts']    = array( 7 => array( 'type' => 'image/jpeg', 'time' => time() ) );
	$GLOBALS['postmeta'] = array( 7 => array( '_wp_attached_file' => 'closed/a.jpg' ) );
	file_put_contents( $dir . '/a.jpg', 'x' );
	do_action( 'delete_attachment', 7 );
	unlink( $dir . '/a.jpg' );
	ini_set( 'log_errors', '1' );
	ini_set( 'error_log', ABSPATH . 'quiet.log' );
	is_file( ABSPATH . 'quiet.log' ) && unlink( ABSPATH . 'quiet.log' );
	chmod( $dir, 0555 );
	$failed = $GLOBALS['failed'];
	ob_start();
	do_action( 'shutdown' );
	$out = ob_get_clean();
	chmod( $dir, 0777 );
	$GLOBALS['failed'] = $failed;
	if ( is_file( $dir . '/a.jpg.webp' ) ) {
		same( 'quiet a file that cannot be deleted: not on the page, but in the log of the server', array( '', true ), array( $out, is_file( ABSPATH . 'quiet.log' ) && false !== strpos( file_get_contents( ABSPATH . 'quiet.log' ), 'unlink' ) ) );
		unlink( $dir . '/a.jpg.webp' );
	}
	ini_restore( 'error_log' );
	ini_restore( 'log_errors' );
} );

group( 'quiet: a server without the functions for the log', static function () {
	$say = static function ( $off, $files ) {
		$code = 'define( "ABSPATH", "/x/" ); define( "WPINC", "wp-includes" );';
		foreach ( $files as $f ) {
			$code .= ' require ' . var_export( GUARDNGIN_DIR . "includes/class-guardngin-$f.php", true ) . ';';
		}
		$code .= ' echo GuardNgin_Quiet::run( static function () { throw new Exception( "gn-test-log" ); }, "goes on" );';
		// With no file for it, the log of PHP on the command line is what this command prints.
		return trim( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -n -d log_errors=1 -d display_errors=1 -d disable_functions=' . $off . ' -r ' . escapeshellarg( $code ) . ' 2>&1' ) );
	};
	$log = static function ( $is ) {
		return array( (bool) preg_match( '~goes on$~', $is ), false !== strpos( $is, 'GuardNgin: Exception: gn-test-log' ), (bool) preg_match( '~Fatal|Warning~', $is ) );
	};
	$all = array( 'quiet', 'text', 'sight' );
	same( 'quiet: control, the error is in the log', array( true, true, false ), $log( $say( '', $all ) ) );
	same( 'quiet: nobody knows if there is a log: it is written all the same', array( true, true, false ), $log( $say( 'ini_get', $all ) ) );
	same( 'quiet: no log at all, and the visitor notices nothing', array( true, false, false ), $log( $say( 'ini_get,error_log', $all ) ) );
	same( 'quiet: an update that is half done', array( true, false, false ), $log( $say( 'ini_get,error_log', array( 'quiet' ) ) ) );
} );

group( 'quiet: every hook', static function () {
	quiet_request();
	$loud = array();
	foreach ( $GLOBALS['hooks'] as $hook => $all ) {
		foreach ( array_merge( ...$all ) as $one ) {
			is_array( $one[0] ) && $loud[] = $hook;
		}
	}
	sort( $loud );
	// These only answer, stop something on purpose when they fail, or run in a timer. A new hook must think about it.
	$known = array(
		'auto_core_update_send_email',
		'auto_plugin_update_send_email',
		'auto_theme_update_send_email',
		'auto_update_plugin',
		'automatic_updates_complete',
		'guardngin_fix_open',
		'guardngin_keys',
		'guardngin_memory', // lane memory
		'guardngin_old_pictures',
		'guardngin_pictures',
		'guardngin_round',
		'guardngin_round_part',
		'guardngin_update_result',
		'guardngin_used_css',
		'init',
		'phpmailer_init',
		'plugin_auto_update_setting_html',
		'pre_update_option_guardngin_settings',
		'pre_wp_mail',
		'puc_check_now-guardngin',
		'puc_request_update_result-guardngin',
		'puc_vcs_update_detection_strategies-guardngin',
		'upgrader_pre_download',
		'wp_initialize_site',
		'wp_mail',
		'wp_mail_failed',
		'wp_mail_succeeded',
		'wpcf7_skip_spam_check',
		'wpcf7_spam',
	);
	same( 'quiet every other hook goes through GuardNgin_Quiet', $known, $loud );
	$early = strstr( file_get_contents( GUARDNGIN_DIR . 'guardngin.php' ), 'GuardNgin_Updates::init();', true );
	// What is loaded late can meet the old version in memory, in the request that updates GuardNgin.
	foreach ( array_merge( glob( GUARDNGIN_DIR . 'includes/*.php' ), glob( GUARDNGIN_DIR . 'includes/checks/*.php' ), glob( GUARDNGIN_DIR . 'admin/*.php' ) ) as $file ) {
		$name = basename( $file );
		$text = file_get_contents( $file );
		if ( false === strpos( $early, $name ) && strpos( $text, 'GuardNgin_Quiet::' ) ) {
			same( "quiet $name brings GuardNgin_Quiet along", true, (bool) strpos( $text, "require_once __DIR__ . '/class-guardngin-quiet.php';" ) );
		}
		if ( false === strpos( $early, $name ) && strpos( $text, 'GuardNgin_Text::' ) ) {
			same( "quiet $name brings GuardNgin_Text along", true, (bool) strpos( $text, "require_once __DIR__ . '/class-guardngin-text.php';" ) );
		}
	}
} );

group( 'quiet: a visitor does not look for updates', static function () {
	quiet_request();
	$ask = static function ( $now ) {
		return apply_filters( 'puc_check_now-guardngin', $now, 0, 12 );
	};
	same( 'quiet admin-ajax.php of a visitor', false, $ask( true ) );
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'update_plugins' ) );
	same( 'quiet an administrator', array( true, false ), array( $ask( true ), $ask( false ) ) );
	$GLOBALS['stub_user']  = array( 'id' => 0, 'caps' => array() );
	$GLOBALS['stub_timer'] = true;
	same( 'quiet the timer', true, $ask( true ) );
	$GLOBALS['stub_timer'] = false;
} );
