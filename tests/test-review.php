<?php
/**
 * One group per point of the review of 1.0.0. Every group failed before the correction.
 *
 * @package GuardNgin
 */

group( '1', static function () {
	// Only Contact Form 7 is supported. Before, the word also counted in other form plugins, but not in the emails
	// that those send later in the background.
	foreach ( array( array( 'action' => 'nf_ajax_submit', 'formData' => '{"fields":{"1":{"value":"IHTEST"}}}' ), array( 'action' => 'fluentform_submit', 'data' => 'names%5Bfirst_name%5D=IHTEST' ), array( 'n' => 'IHTEST' ) ) as $n => $post ) {
		request( $post );
		same( "1 another form plugin $n", false, GuardNgin_Formtest::is_test() );
	}
	request( array( '_wpcf7' => '4', 'n' => 'IHTEST' ), array( 'n' => 'IHTEST' ) );
	same( '1 contact form 7', true, GuardNgin_Formtest::is_test() );
	request( array( '_wpcf7' => '4', 'n' => 'Anna' ), array( 'n' => 'Anna', 'm' => 'about IHTEST' ) );
	same( '1 contact form 7 visitor', false, GuardNgin_Formtest::is_test() );
} );

group( '2', static function () {
	foreach ( array( 'IHTEST' => true, ' ihtest ' => true, 'IHTEST please ignore' => true, "\nIhTest, hello" => true, 'Ihtest2' => false, 'IHTESTER' => false, 'my ihtest later' => false, '' => false ) as $v => $want ) {
		same( "2 match [$v]", $want, GuardNgin_Formtest::has_word( array( 'f' => $v ) ) );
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
	foreach ( array( 'subscriber' => 'ok', 'customer' => 'ok', 'editor' => 'fix', 'administrator' => 'fix', 'shop_manager' => 'fix', 'author' => 'tip', 'contributor' => 'tip', 'reader_club' => 'ask', 'gone_role' => 'ask' ) as $role => $want ) {
		same( "4 role $role", $want, GuardNgin_Fixes::judge_role( $role ) );
	}
	$GLOBALS['options']['default_role'] = 'reader_club';
	same( '4 the fix itself refuses too', array( false, 'reader_club' ), array( GuardNgin_Fixes::apply( 'default-role' )['ok'], get_option( 'default_role' ) ) );
	$GLOBALS['options']                 = array( 'default_role' => 'editor' );
	GuardNgin_Fixes::apply( 'default-role', 'automatic' );
	same( '4 fixed', 'subscriber', get_option( 'default_role' ) );
	GuardNgin_Runner::finish( 'daily' );
	same( '4 counted in the history, no email', array( 1, array() ), array( GuardNgin_Runner::history()[0]['fixed'], $GLOBALS['mails'] ) );
	GuardNgin_Runner::finish( 'daily' );
	same( '4 only once', 0, GuardNgin_Runner::history()[1]['fixed'] );
} );

group( '5', static function () {
	request( array( 'n' => 'IHTEST' ), array( 'n' => 'IHTEST' ) );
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
	request( array( 'n' => 'IHTEST' ), array( 'n' => 'IHTEST' ) );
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
	$root = ABSPATH . 'walk';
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

/** A check with one long step. Every piece leaves so many bytes in the memory of its request. */
class GuardNgin_Check_Greedy {
	public static $adds  = 0;
	public static $max   = 0;
	public static $calls = array();
	public static function steps() {
		return array( 'eat', 'after' );
	}
	public static function eat( $job ) {
		$job->data += array( 'n' => 0 );
		while ( $job->data['n'] < self::$max ) {
			++$job->data['n'];
			++$GLOBALS['request'][1];
			$GLOBALS['request'][0] += self::$adds;
			if ( $job->data['n'] < self::$max && ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		return array( GuardNgin_Tools::item( 'greedy-eat', 'ok', 'All ' . $job->data['n'] ) );
	}
	public static function after() {
		return array( GuardNgin_Tools::item( 'greedy-after', 'ok', 'After' ) );
	}
}

group( 'memory', static function () {
	$mb   = MB_IN_BYTES;
	$was  = ini_get( 'memory_limit' );
	$use  = 0;
	$ask  = static function ( $limit, $uses, $soft = null ) use ( &$use, $mb ) {
		ini_set( 'memory_limit', $limit );
		GuardNgin_Job::clock( 60 );
		$out = '';
		foreach ( $uses as $n ) {
			$use  = $n * $mb;
			$out .= GuardNgin_Job::more( $soft ) ? 'y' : ( GuardNgin_Job::is_short() ? 'n' : '?' );
		}
		GuardNgin_Job::clock( null );
		return $out;
	};
	GuardNgin_Job::$use = static function () use ( &$use ) {
		return $use;
	};
	same( 'memory: 96 MB keep 24 free', 'yyyn', $ask( '96M', array( 50, 60, 72, 73 ) ) );
	same( 'memory: 128 MB keep 32 free', 'yyyn', $ask( '128M', array( 50, 80, 96, 97 ) ) );
	same( 'memory: 512 MB keep 32 free too', 'yyyn', $ask( '512M', array( 50, 300, 480, 481 ) ) );
	same( 'memory: no limit, no end', 'yyyy', $ask( '-1', array( 50, 300, 4800, 48000 ) ) );
	same( 'memory: nearly full before the first piece, so a new request helps only when this one has added something', 'yyyn', $ask( '96M', array( 85, 86, 88, 89 ) ) );
	same( 'memory: it was given back', 'yyny', $ask( '96M', array( 60, 70, 80, 70 ) ) );
	same( 'memory: a question with a limit of its own is only about the time', 'yyy', $ask( '96M', array( 60, 80, 95 ), 6 ) );
	ini_set( 'memory_limit', '96M' );
	GuardNgin_Job::clock( 0 );
	$use = 95 * $mb;
	same( 'memory: the time is over, and that is the reason', array( false, false ), array( GuardNgin_Job::more(), GuardNgin_Job::is_short() ) );
	GuardNgin_Job::clock( null );
	same( 'memory: no clock, no end', true, GuardNgin_Job::more() );

	GuardNgin_Job::$use = static function () {
		return $GLOBALS['request'][0];
	};
	// Free before the first piece and added by each piece, in MB. Then pieces, and requests: the step after it can need one more.
	foreach ( array(
		'enough room'                    => array( 46, 0, 500, 1 ),
		'five pieces in a request'       => array( 46, 5, 40, 9 ),
		'nearly full from the start'     => array( 10, 1, 40, 9 ),
		'large pieces, two in a request' => array( 10, 50, 25, 13 ),
		'more pieces than requests'      => array( 10, 50, 500, 31 ),
	) as $name => list( $free, $adds, $max, $want ) ) {
		GuardNgin_Check_Greedy::$adds = $adds * $mb;
		GuardNgin_Check_Greedy::$max  = $max;
		GuardNgin_Job::clear( 'greedy' );
		$n = 0;
		do {
			$GLOBALS['request'] = array( ( 96 - $free ) * $mb, 0 );
			GuardNgin_Job::clock( 60 );
			$done = GuardNgin_Runner::slice( 'greedy' );
			GuardNgin_Job::clock( null );
			$idle = ! $GLOBALS['request'][1];
		} while ( ++$n < 200 && ! $done && ! $idle );
		same( "memory, $name: it comes to its end, and never says that it did not", array( true, array( "All $max", 'After' ), $want ), array( $done, array_column( get_option( GuardNgin_Runner::RESULTS )['greedy']['items'], 'title' ), $n ) );
	}
	GuardNgin_Job::$use = null;
	ini_set( 'memory_limit', $was );
	unset( $GLOBALS['options'][ GuardNgin_Runner::RESULTS ]['greedy'], $GLOBALS['request'] );
} );

group( '10', static function () {
	foreach ( array( 'guardngin-1.0.0.zip' => 1, 'guardngin-1.10.zip' => 1, 'source.zip' => 0, 'guardngin-1.0.0.zip.exe' => 0, 'x-guardngin-1.0.0.zip' => 0, 'guardngin-pro-1.0.zip' => 0 ) as $n => $want ) {
		same( "10 $n", $want, preg_match( GuardNgin_Updates::ASSET, $n ) );
	}
} );

/**
 * The options that GuardNgin saves, from its own code: constants that it reads or writes as an option.
 *
 * @return array Names.
 */
function own_options() {
	$code = '';
	$all  = array();
	foreach ( glob( GUARDNGIN_DIR . '{includes,includes/checks}/*.php', GLOB_BRACE ) as $f ) {
		$text  = file_get_contents( $f );
		$class = preg_match( '~^class (\w+)~m', $text, $m ) ? $m[1] : '';
		$code .= str_replace( 'self::', $class . '::', $text );
		preg_match_all( "~const (\w+)\s*= '(guardngin_\w+)';~", $text, $found, PREG_SET_ORDER );
		foreach ( $found as $one ) {
			$all[ $class . '::' . $one[1] ] = $one[2];
		}
	}
	unset( $all['GuardNgin_Copies::DATA'] ); // Only the start of a name, see test-copies.php.
	return array_values( array_filter( $all, static function ( $name ) use ( $code ) {
		return preg_match( '~(?:(?:get|update|add|delete)_option|::fresh)\( ' . preg_quote( $name, '~' ) . '\b~', $code );
	}, ARRAY_FILTER_USE_KEY ) );
}

group( '12', static function () {
	$GLOBALS['stub_multisite'] = array( 1, 2, 3 );
	$own = own_options();
	same( '12 the options are found', array( true, array() ), array( count( $own ) > 20, array_diff( array( 'guardngin_fix_open', 'guardngin_fix_log', 'guardngin_settings', 'guardngin_events' ), $own ) ) );
	foreach ( array( 1, 2, 3 ) as $b ) {
		$GLOBALS['blogs'][ $b ] = array_fill_keys( $own, 'x' ) + array( 'guardngin_settings' => 'x', 'guardngin_results' => 'x', 'guardngin_jobs' => 'x', 'guardngin_lock' => 'x', 'external_updates-guardngin' => 'x', 'blogname' => 'stays' );
	}
	switch_to_blog( 1 );
	defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'x' );
	// lane pictures: PHP was killed while this file proved free space.
	$keep               = isset( $GLOBALS['uploads'] ) ? $GLOBALS['uploads'] : null;
	$dir                = ABSPATH . 'uploads-12';
	$GLOBALS['uploads'] = $dir;
	mkdir( $dir );
	file_put_contents( $dir . GuardNgin_Old_Pictures::TMP, 'x' );
	GuardNgin_Lock::pool();
	GuardNgin_Lock::leave_pool();
	$lock = GuardNgin_Lock::$folder . '/guardngin-' . ( function_exists( 'posix_geteuid' ) ? posix_geteuid() : getmyuid() ) . '.lock';
	$had  = is_file( $lock );
	require GUARDNGIN_DIR . 'uninstall.php';
	clearstatcache();
	same( '12 the test file for free space goes too', false, is_file( $dir . GuardNgin_Old_Pictures::TMP ) );
	same( '12 the lock of the server goes too', array( true, false ), array( $had, is_file( $lock ) ) );
	rmdir( $dir );
	$GLOBALS['uploads'] = $keep;
	foreach ( array( 1, 2, 3 ) as $b ) {
		same( "12 site $b", array( 'blogname' => 'stays' ), $GLOBALS['blogs'][ $b ] );
	}
	unset( $GLOBALS['options'] );
	$GLOBALS['options']        = array();
	$GLOBALS['stub_multisite'] = false;
} );

group( '13', static function () {
	// A stranger adds the word, and what Contact Form 7 sends, to another request. Contact Form 7 is not working on a form.
	foreach ( array( 'user_login', 'pwd', 'woocommerce-register-nonce', 'wc_reset_password', 'n' ) as $k ) {
		request( array( 'x' => 'IHTEST', '_wpcf7' => '4', 'guardngin_test' => 'IHTEST', $k => 'x' ) );
		same( "13 password, registration or another form: $k", false, GuardNgin_Formtest::is_test() );
		wp_mail( 'user@example.com', 'Your new password', 'x' );
	}
	same( '13 these emails arrive', array_fill( 0, 5, array( 'user@example.com' ) ), array_column( $GLOBALS['mails'], 'all' ) );
} );

group( '14', static function () {
	$t = 'GuardNgin_Tools';
	update_option( GuardNgin_Runner::RESULTS, array( 'errors' => array( 'time' => time(), 'seconds' => 1, 'items' => array( $t::item( 'errors-php', 'ask', 'Serious PHP errors: 3 in 24 hours', 'Last one: Uncaught Error: secret in /home/x' ) ) ) ) );
	GuardNgin_Runner::finish( 'daily' );
	$b = wp_json_encode( GuardNgin_Events::all() );
	same( '14 no detail', array( 0, 1 ), array( substr_count( $b, 'secret' ), substr_count( $b, 'Serious PHP errors: 3' ) ) );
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

require_once __DIR__ . '/private-words.php';

group( '16', static function () {
	$bad = array();
	// lane maintenance: the page for visitors speaks for the website. These words were chosen for it.
	$page = array( 'We’ll be right back', 'We’re working on our website', 'We’re updating our website.', 'We expect to be back ' );
	foreach ( array_merge( glob( GUARDNGIN_DIR . 'includes/*.php' ), glob( GUARDNGIN_DIR . 'includes/checks/*.php' ), glob( GUARDNGIN_DIR . 'admin/*.php' ) ) as $f ) {
		foreach ( token_get_all( file_get_contents( $f ) ) as $x ) {
			// lane law: it has to name the country whose law it is, and its lists of words (a|b|c) are no text for a person.
			if ( is_array( $x ) && preg_match( '~/(?:law(?:-\w+)?|class-guardngin-law(?:-page)?)\.php$~', $f ) ) {
				$x[1] = preg_match( '~\|.*\|~', $x[1] ) ? '' : str_replace( 'Malaysia', '', $x[1] );
			}
			if ( is_array( $x ) && in_array( $x[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) && ( preg_match( '~\b([Oo]ur|(?<!May )we|We|ours)\b~', 'class-guardngin-maintenance.php' === basename( $f ) ? str_replace( $page, '', $x[1] ) : $x[1] ) || gn_private( $x[1], true ) ) ) {
				$bad[] = basename( $f ) . ':' . $x[2];
			}
		}
	}
	same( '16 no internal words', array(), $bad );
	gn_has_private( '16 private words in the texts' );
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
	update_option( GuardNgin_Runner::RESULTS, $all );
	GuardNgin_Runner::finish( 'daily' );
	same( 'tip is no event', array( 'x-1' ), array_column( GuardNgin_Events::all(), 'id' ) );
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
