<?php
/**
 * One group per point of the review of 1.0.0. Every group failed before the correction.
 *
 * @package GuardNgin
 */

/**
 * A group that stops half-way counts as failed.
 *
 * @param string   $name Group.
 * @param callable $run  Tests.
 */
function group( $name, $run ) {
	$_POST                 = array();
	$_SERVER               = array( 'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/contact/' );
	$GLOBALS['stub_admin'] = false;
	$GLOBALS['stub_ajax']  = false;
	$GLOBALS['pagenow']    = 'index.php';
	$GLOBALS['mails']      = array();
	$GLOBALS['options']    = array();
	$GLOBALS['mail_ok']    = true;
	try {
		$run();
	} catch ( Throwable $e ) {
		$GLOBALS['failed']++;
		echo "FAILED $name stopped: " . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
	}
}

group( '1', static function () {
	$json  = '{"id":"1","fields":{"1":{"value":"IHTEST","id":1},"2":{"value":"it\'s \"x\"","id":2}}}';
	$_POST = array( 'action' => 'nf_ajax_submit', 'formData' => addslashes( $json ) );
	same( '1 ninja forms', true, GuardNgin_Formtest::is_test() );
	$_POST = array( 'action' => 'nf_ajax_submit', 'formData' => addslashes( str_replace( 'IHTEST', 'Anna', $json ) ) );
	same( '1 ninja forms visitor', false, GuardNgin_Formtest::is_test() );
	$_POST = array( 'action' => 'fluentform_submit', 'data' => 'names%5Bfirst_name%5D=IHTEST&email=a%40b.co&message=hello' );
	same( '1 fluent forms', true, GuardNgin_Formtest::is_test() );
	$_POST = array( 'action' => 'fluentform_submit', 'data' => 'names%5Bfirst_name%5D=Anna&message=about+IHTEST' );
	same( '1 fluent forms visitor', false, GuardNgin_Formtest::is_test() );
	$_POST = array( 'message' => 'x=IHTEST&y=1' );
	same( '1 other fields are not decoded', false, GuardNgin_Formtest::is_test() );
	$_POST = array( 'formData' => '{broken', 'data' => array( 'a' => 'b' ) );
	same( '1 broken data', false, GuardNgin_Formtest::is_test() );
	$src = file_get_contents( GUARDNGIN_DIR . 'includes/checks/forms.php' );
	same( '1 staff is not told to submit IHTEST elsewhere', array( 0, true ), array( substr_count( $src, 'Submit it once with the name IHTEST' ), false !== strpos( $src, 'not supported yet' ) ) );
} );

group( '2', static function () {
	foreach ( array( 'IHTEST' => true, ' ihtest ' => true, 'IHTEST please ignore' => true, "\nIhTest, hello" => true, 'Ihtest2' => false, 'IHTESTER' => false, 'my ihtest later' => false, '' => false ) as $v => $want ) {
		same( "2 match [$v]", $want, GuardNgin_Formtest::is_test( array( 'f' => $v ) ) );
	}
} );

group( '3', static function () {
	$now = 2000000000;
	$new = array( 'time' => $now - 86400 );
	$old = array( 'time' => $now - 26 * 86400 );
	same( '3 timed round, never tested', true, GuardNgin_Check_Forms::due( true, true, array(), null, $now ) );
	same( '3 check now never sends', false, GuardNgin_Check_Forms::due( false, true, array(), null, $now ) );
	same( '3 once per month', false, GuardNgin_Check_Forms::due( true, true, array(), $new, $now ) );
	same( '3 next month', true, GuardNgin_Check_Forms::due( true, true, array(), $old, $now ) );
	same( '3 switched off', false, GuardNgin_Check_Forms::due( true, false, array(), null, $now ) );
	same( '3 entries are stored', false, GuardNgin_Check_Forms::due( true, true, array( 'flamingo' ), null, $now ) );
	same( '3 known plugins', array( 'flamingo', 'cf7-google-sheets-connector' ), GuardNgin_Check_Forms::storing( array( 'flamingo/flamingo.php', 'contact-form-7/wp-contact-form-7.php', 'cf7-google-sheets-connector/x.php', 'wp-rocket/wp-rocket.php', 'guardngin/guardngin.php' ) ) );
	$p = WP_PLUGIN_DIR;
	same( '3 owner of a hook', array( 'crm', '', '', 'theme' ), array( GuardNgin_Check_Forms::owner( "$p/crm/a.php" ), GuardNgin_Check_Forms::owner( "$p/contact-form-7/modules/x.php" ), GuardNgin_Check_Forms::owner( "$p/guardngin/x.php" ), GuardNgin_Check_Forms::owner( WP_CONTENT_DIR . '/themes/x/functions.php' ) ) );
	same( '3 text of the command', 0, substr_count( file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-cli.php' ), 'Read-only, except' ) );
} );

group( '4', static function () {
	foreach ( array( 'subscriber' => 'ok', 'customer' => 'ok', 'editor' => 'fix', 'administrator' => 'fix', 'reader_club' => 'ask', 'gone_role' => 'ask' ) as $role => $want ) {
		same( "4 role $role", $want, GuardNgin_Fixes::judge_role( $role ) );
	}
	$GLOBALS['options']['default_role'] = 'reader_club';
	same( '4 the fix itself refuses too', array( false, 'reader_club' ), array( GuardNgin_Fixes::apply( 'default-role' )['ok'], get_option( 'default_role' ) ) );
	$GLOBALS['options']                 = array( 'default_role' => 'editor' );
	GuardNgin_Settings::save( array( 'alert_email' => 'alert@example.net' ) );
	GuardNgin_Fixes::apply( 'default-role', 'automatic' );
	same( '4 fixed', 'subscriber', get_option( 'default_role' ) );
	GuardNgin_Runner::finish( true );
	same( '4 fixes are in the email', 1, isset( $GLOBALS['mails'][0] ) ? substr_count( $GLOBALS['mails'][0]['body'], 'Default role is now subscriber' ) : 0 );
	$GLOBALS['mails'] = array();
	GuardNgin_Runner::finish( true );
	same( '4 only once', array(), $GLOBALS['mails'] );
} );

group( '5', static function () {
	$_POST = array( 'n' => 'IHTEST' );
	$mail  = array( 'to' => 'client@example.com', 'subject' => 'x', 'headers' => "From: a@b.co\r\nCc: boss@example.com\r\nbcc: x@example.com,\r\n y@example.com\r\nReply-To: v@example.com" );
	$r     = GuardNgin_Formtest::redirect( $mail );
	same( '5 no test address', 1, preg_match( '~\.invalid$~', $r['to'] ) );
	same( '5 headers as text', 0, preg_match( '~boss|x@example|y@example~', implode( "\n", (array) $r['headers'] ) ) );
	same( '5 other headers stay', 1, preg_match( '~Reply-To: v@example.com~', implode( "\n", (array) $r['headers'] ) ) );
	$r = GuardNgin_Formtest::redirect( array( 'headers' => array( 'Cc: boss@example.com', 'X-A: 1', 'Bcc' => 'x@example.com' ) ) + $mail );
	same( '5 headers as list', array( 'X-A: 1' ), array_values( $r['headers'] ) );
} );

group( '6', static function () {
	GuardNgin_Maillog::ok( array( 'to' => array( 'anna.lee@example.com' ), 'subject' => 'Medical question of Anna' ) );
	$l = GuardNgin_Maillog::all()[0];
	same( '6 no subject', false, strpos( json_encode( $l ), 'Medical' ) );
	same( '6 masked address', 'a***@example.com', isset( $l['to'] ) ? $l['to'] : '' );
	GuardNgin_Maillog::failed( new WP_Error( 'wp_mail_failed', 'SMTP Error: could not connect to host for anna.lee@example.com', array( 'to' => array( 'anna.lee@example.com' ), 'subject' => 'Medical' ) ) );
	same( '6 failed', 0, preg_match( '~Medical|anna\.lee~', json_encode( GuardNgin_Maillog::all() ) ) );
	$_POST = array( 'n' => 'IHTEST' );
	GuardNgin_Maillog::ok( array( 'to' => array( 'test@example.net' ), 'subject' => '[IHTEST x] hello' ) );
	$all = GuardNgin_Maillog::all();
	same( '6 test keeps its subject', '[IHTEST x] hello', end( $all )['subject'] );
} );

group( '7', static function () {
	same( '7 cut', '/reset', GuardNgin_Check_Content::clean_url( '/reset?key=abc&email=a@b.co' ) );
	same( '7 address in the path', '/u/(address)', GuardNgin_Check_Content::clean_url( '/u/anna%40example.com' ) );
	same( '7 cut in the query', true, false !== strpos( file_get_contents( GUARDNGIN_DIR . 'includes/checks/content.php' ), "SUBSTRING_INDEX(url, '?', 1)" ) );
} );

group( '8', static function () {
	$a = GuardNgin_Lock::take();
	same( '8 first gets it', true, (bool) $a );
	same( '8 second does not', '', GuardNgin_Lock::take() );
	GuardNgin_Lock::give( 'other' );
	same( '8 only the owner gives it back', '', GuardNgin_Lock::take() );
	$GLOBALS['wpdb']->rows['guardngin_lock'] = ( time() - 1 ) . '|dead';
	$b = GuardNgin_Lock::take();
	same( '8 expired lock is taken over', true, (bool) $b );
	GuardNgin_Lock::give( $a );
	same( '8 the old owner cannot give back the new lock', '', GuardNgin_Lock::take() );
	GuardNgin_Lock::give( $b );
	$c = GuardNgin_Lock::take();
	same( '8 free again', true, (bool) $c );
	GuardNgin_Lock::give( $c );

	GuardNgin_Settings::save( array( 'alert_email' => 'alert@example.net', 'auto_fix' => array() ) );
	$GLOBALS['options'][ GuardNgin_Runner::ROUND ] = array( 'started' => time(), 'todo' => array(), 'stage' => 'again', 'again' => array() );
	same( '8 ends', true, GuardNgin_Runner::work() );
	GuardNgin_Runner::work();
	same( '8 one history line', 1, count( GuardNgin_Runner::history() ) );
	GuardNgin_Runner::begin();
	$lock = GuardNgin_Lock::take();
	$was  = $GLOBALS['options'][ GuardNgin_Runner::ROUND ];
	GuardNgin_Schedule::part();
	same( '8 a second part does nothing', $was, $GLOBALS['options'][ GuardNgin_Runner::ROUND ] );
	same( '8 but the round goes on later', true, (bool) wp_next_scheduled( GuardNgin_Schedule::PART ) );
	GuardNgin_Lock::give( $lock );
} );

group( '9', static function () {
	$root = sys_get_temp_dir() . '/guardngin-tests-walk';
	$list = array( 'a/1.txt', 'a/b/2.txt', 'a/b.txt', 'a-1/x.txt', 'a.b/y.txt', 'z.txt', '10/n.txt', '9/n.txt' );
	foreach ( $list as $f ) {
		is_dir( dirname( "$root/$f" ) ) || mkdir( dirname( "$root/$f" ), 0777, true );
		file_put_contents( "$root/$f", '1' );
	}
	$all  = array();
	$at   = '';
	$done = GuardNgin_Tools::walk( $root, static function ( $f ) use ( &$all ) {
		$all[] = $f->getPathname();
	}, $at );
	same( '9 walk at once', array( true, 14 ), array( $done, count( $all ) ) );
	$part = array();
	$at   = '';
	$n    = 0;
	do {
		GuardNgin_Job::clock( 0 );
		$done = GuardNgin_Tools::walk( $root, static function ( $f ) use ( &$part ) {
			$part[] = $f->getPathname();
		}, $at );
	} while ( ! $done && ++$n < 50 );
	GuardNgin_Job::clock( null );
	same( '9 walk in pieces, each file once', $all, $part );
	same( '9 really in pieces', true, $n > 8 && $n < 50 );
	foreach ( $list as $f ) {
		unlink( "$root/$f" );
	}

	foreach ( array( false, false, true ) as $i => $want ) {
		GuardNgin_Job::clock( 0 );
		same( "9 request $i", $want, GuardNgin_Runner::slice( 'fake' ) );
	}
	same( '9 all items', array( 'fake-a', 'fake-b' ), array_column( get_option( GuardNgin_Runner::RESULTS )['fake']['items'], 'id' ) );
	GuardNgin_Check_Fake::$die                   = true;
	$GLOBALS['options'][ GuardNgin_Job::OPTION ] = array( 'fake' => array( 'step' => 0, 'tries' => 2, 'started' => time() ) );
	GuardNgin_Job::clock( 5 );
	same( '9 goes on after a dead step', true, GuardNgin_Runner::slice( 'fake' ) );
	same( '9 and says so', array( 'fake-not-finished-0', 'fake-b' ), array_column( get_option( GuardNgin_Runner::RESULTS )['fake']['items'], 'id' ) );
	GuardNgin_Check_Fake::$die = false;
	GuardNgin_Job::clock( 5 );
	$a = GuardNgin_Job::http( array( 'timeout' => 30, 'redirection' => 5 ), 'https://api.wordpress.org/x' );
	same( '9 http limit', true, $a['timeout'] * ( 1 + $a['redirection'] ) <= GuardNgin_Job::HARD );
	same( '9 limits', true, GuardNgin_Job::HARD <= 20 && GuardNgin_Job::SOFT < GuardNgin_Job::HARD );
	GuardNgin_Job::clock( null );
	same( '9 no set_time_limit', 0, substr_count( file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-admin.php' ), 'set_time_limit' ) );
} );

group( '10', static function () {
	foreach ( array( 'guardngin-1.0.0.zip' => 1, 'guardngin-1.10.zip' => 1, 'source.zip' => 0, 'guardngin-1.0.0.zip.exe' => 0, 'x-guardngin-1.0.0.zip' => 0, 'guardngin-pro-1.0.zip' => 0 ) as $n => $want ) {
		same( "10 $n", $want, preg_match( GuardNgin_Updates::ASSET, $n ) );
	}
} );

group( '12', static function () {
	$GLOBALS['stub_multisite'] = array( 1, 2, 3 );
	foreach ( array( 1, 2, 3 ) as $b ) {
		$GLOBALS['blogs'][ $b ] = array( 'guardngin_settings' => 'x', 'guardngin_results' => 'x', 'guardngin_jobs' => 'x', 'guardngin_lock' => 'x', 'external_updates-guardngin' => 'x', 'blogname' => 'stays' );
	}
	switch_to_blog( 1 );
	defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'x' );
	require GUARDNGIN_DIR . 'uninstall.php';
	foreach ( array( 1, 2, 3 ) as $b ) {
		same( "12 site $b", array( 'blogname' => 'stays' ), $GLOBALS['blogs'][ $b ] );
	}
	unset( $GLOBALS['options'] );
	$GLOBALS['options']        = array();
	$GLOBALS['stub_multisite'] = false;
} );

group( '13', static function () {
	$_POST = array( 'n' => 'IHTEST' );
	same( '13 front page', true, GuardNgin_Formtest::is_test() );
	$GLOBALS['stub_admin'] = true;
	same( '13 wp-admin screen', false, GuardNgin_Formtest::is_test() );
	$GLOBALS['stub_ajax'] = true;
	same( '13 ajax of the front page', true, GuardNgin_Formtest::is_test() );
	$_SERVER['HTTP_REFERER'] = 'https://www.example.com/wp-admin/users.php';
	same( '13 ajax of wp-admin', false, GuardNgin_Formtest::is_test() );
	$_SERVER['HTTP_REFERER'] = 'https://www.example.com/contact/';
	$GLOBALS['stub_admin']   = false;
	$GLOBALS['stub_ajax']    = false;
	$GLOBALS['pagenow']      = 'wp-login.php';
	same( '13 login page', false, GuardNgin_Formtest::is_test() );
	$GLOBALS['pagenow'] = 'index.php';
	foreach ( array( 'user_login', 'pwd', 'woocommerce-register-nonce', 'woocommerce-lost-password-nonce', 'wc_reset_password' ) as $k ) {
		$_POST = array( 'n' => 'IHTEST', $k => 'x' );
		same( "13 login or registration: $k", false, GuardNgin_Formtest::is_test() );
	}
	$_POST = array( 'n' => 'IHTEST' );
	foreach ( array( '/wp-json/wp/v2/users' => false, '/wp-json/contact-form-7/v1/contact-forms/4/feedback' => true, '/index.php?rest_route=/wc/v3/orders' => false ) as $uri => $want ) {
		$_SERVER['REQUEST_URI'] = $uri;
		same( "13 rest $uri", $want, GuardNgin_Formtest::is_test() );
	}
} );

group( '14', static function () {
	$t = 'GuardNgin_Tools';
	GuardNgin_Settings::save( array( 'alert_email' => 'alert@example.net' ) );
	GuardNgin_Runner::alert( GuardNgin_Runner::problems( array( 'errors' => array( 'items' => array( $t::item( 'errors-php', 'ask', 'Serious PHP errors: 3 in 24 hours', 'Last one: Uncaught Error: secret in /home/x' ) ) ) ) ) );
	$b = $GLOBALS['mails'][0]['body'];
	same( '14 no detail', array( 0, 1, true ), array( substr_count( $b, 'secret' ), substr_count( $b, 'Serious PHP errors: 3' ), false !== strpos( $b, 'admin.php?page=guardngin' ) ) );
	$items = GuardNgin_Check_Security::judge_admins( array( 'known', 'evilguy', 'admin' ), array( 'known' ), array( 'known' ) );
	same( '14 titles have no names', 0, preg_match( '~evilguy|: *known|"admin"~', implode( ' ', array_column( $items, 'title' ) ) ) );
	same( '14 hidden and unknown', array( 'security-hidden-admin', 'security-admins', 'security-user-admin' ), array_column( $items, 'id' ) );
} );

group( '15', static function () {
	$h               = 'https://www.example.com';
	$GLOBALS['http'] = array( "$h/a" => array( 301, "$h/b" ), "$h/b" => array( 200, '' ), "$h/out" => array( 302, 'http://169.254.169.254/latest' ), "$h/other" => array( 302, 'https://evil.example.net/' ), "$h/port" => array( 302, "$h:8080/" ), "$h/rel" => array( 302, '/b' ), "$h/loop" => array( 302, '/loop' ) );
	foreach ( array( 'a' => 200, 'out' => 302, 'other' => 302, 'port' => 302, 'rel' => 200, 'loop' => 302 ) as $p => $want ) {
		$GLOBALS['asked'] = array();
		same( "15 $p", $want, GuardNgin_Tools::get( "$h/$p" )['code'] );
		same( "15 $p stays here", array(), preg_grep( '~^https://www\.example\.com/~', $GLOBALS['asked'], PREG_GREP_INVERT ) );
	}
	same( '15 no redirects by WordPress', 0, $GLOBALS['last_args']['redirection'] );
} );

group( '16', static function () {
	// "May we" is allowed: the sentence of a recommendation is written for the client.
	$bad = array();
	foreach ( array_merge( glob( GUARDNGIN_DIR . 'includes/*.php' ), glob( GUARDNGIN_DIR . 'includes/checks/*.php' ), glob( GUARDNGIN_DIR . 'admin/*.php' ) ) as $f ) {
		foreach ( token_get_all( file_get_contents( $f ) ) as $x ) {
			if ( is_array( $x ) && in_array( $x[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) && preg_match( '~\b(in Drive|[Oo]ur|(?<!May )we|We|ours|ih-backups|clientname|Malaysia|Claude)\b|\+60~', $x[1] ) ) {
				$bad[] = basename( $f ) . ':' . $x[2];
			}
		}
	}
	same( '16 no internal words', array(), $bad );
} );

group( '17', static function () {
	$GLOBALS['options']  = array( 'default_pingback_flag' => '1', 'default_ping_status' => 'open', 'default_comment_status' => 'open' );
	$GLOBALS['throw_on'] = 'default_comment_status';
	$r                   = GuardNgin_Fixes::apply( 'comments-off' );
	$GLOBALS['throw_on'] = '';
	$log                 = GuardNgin_Fixes::log();
	same( '17 caught and written down', array( false, 1, false ), array( $r['ok'], count( $log ), $log[0]['ok'] ) );
	same( '17 half a change is put back', array( '1', 'open' ), array( get_option( 'default_pingback_flag' ), get_option( 'default_ping_status' ) ) );
} );

group( 'tips', static function () {
	$t   = 'GuardNgin_Tools';
	$tip = $t::tip( 'speed-animation', 'The first part of the home page appears with an animation', 'why', 'May we turn it off?' );
	$ask = $t::item( 'x-1', 'ask', 'broken' );
	$all = array( 'speed' => array( 'items' => array( $tip, $ask ) ) );
	same( 'tip has no fix', array( 'tip', '' ), array( $tip['status'], $tip['fix'] ) );
	same( 'tip is not a problem', array( 'x-1' ), array_keys( GuardNgin_Runner::problems( $all ) ) );
	same( 'tip has its own list', array( 'speed-animation' ), array_keys( GuardNgin_Runner::tips( $all ) ) );
	GuardNgin_Settings::save( array( 'alert_email' => 'alert@example.net' ) );
	GuardNgin_Runner::alert( GuardNgin_Runner::problems( $all ) );
	same( 'tip is not in the email', array( 1, 0 ), array( substr_count( $GLOBALS['mails'][0]['subject'], '1 new' ), substr_count( $GLOBALS['mails'][0]['body'], 'animation' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'speed-animation' ) ) );
	same( 'tip can be ignored', array(), GuardNgin_Runner::tips( $all ) );
	foreach ( array(
		'[et_pb_section fb_built="1"][et_pb_row][et_pb_image src="a.jpg" animation_style="fade"][/et_pb_image][/et_pb_row][/et_pb_section]' => true,
		'[et_pb_section animation_style="slide"][/et_pb_section]' => true,
		'[et_pb_section animation_style="none"][et_pb_row][/et_pb_row][/et_pb_section]' => false,
		'[et_pb_section][et_pb_row][/et_pb_row][/et_pb_section][et_pb_section animation_style="fade"][/et_pb_section]' => false,
		'[et_pb_section disabled_on="on|off|off" animation_style="fade"][/et_pb_section][et_pb_section][/et_pb_section]' => false,
		'[et_pb_section disabled_on="on|off|off"][/et_pb_section][et_pb_section animation_style="zoom"][/et_pb_section]' => true,
		'<p>no Divi</p>' => false,
	) as $html => $want ) {
		same( "animation $html", $want, GuardNgin_Check_Speed::first_animated( $html ) );
	}
} );
