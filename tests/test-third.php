<?php
/**
 * The four points of the third review of 1.0.0. Every group failed before the correction.
 *
 * @package GuardNgin
 */

if ( ! function_exists( 'forms_site' ) ) {
	echo "The part \"third\" needs the part \"second\" before it.\n";
	exit( 1 );
}

/**
 * Has form 9 the switch after a test that worked?
 *
 * @param array  $actions Kinds of its actions (versions 2 and 3).
 * @param array  $old     Its settings (versions 1).
 * @param string $version Version of the add-on, empty = without a version.
 * @param string $broken  Which question to the database fails.
 * @return string yes, or the reason why not.
 */
function redirect_switch( $actions, $old = array(), $version = '3.2.21', $broken = '' ) {
	$GLOBALS['options'] = array();
	forms_site( array( 'wpcf7-redirect/wpcf7-redirect.php' ) );
	redirect_add_on( $version );
	new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
	$GLOBALS['wpdb']->actions = $actions;
	foreach ( $old as $k => $v ) {
		$GLOBALS['wpdb']->old[ '_wpcf7_redirect_' . $k ] = $v;
	}
	$GLOBALS['wpdb']->broken = $broken;
	$i                       = GuardNgin_Check_Forms::send( 9 );
	if ( 'ok' !== $i['status'] ) {
		return 'test: ' . $i['title'];
	}
	if ( isset( $i['auto'] ) ) {
		return 'yes';
	}
	$look = new ReflectionMethod( 'GuardNgin_Check_Forms', 'forwarding' );
	PHP_VERSION_ID < 80100 && $look->setAccessible( true );
	return implode( ', ', $look->invoke( null, array( 'wpcf7-redirect' ), 9 ) );
}

group( 'third 1: actions', static function () {
	same( '1 redirect', 'yes', redirect_switch( array( 'redirect' ) ) );
	same( '1 redirect and popup', 'yes', redirect_switch( array( 'redirect', 'popup' ), array( 'redirect_type' => '', 'blocks' => '' ), '2.2.7' ) );
	foreach ( array( 'SendMail', 'send_mail', 'save_lead', 'api_url_request', 'api_json_xml_request', 'FireScript', 'fire_script', 'honeypot', 'erasedatarequest', 'mailchimp', 'create_post', 'redirect_to_paypal', 'TwilioSms', 'something_new' ) as $kind ) {
		same( "1 $kind", "wpcf7-redirect ($kind)", redirect_switch( array( 'redirect', $kind ) ) );
	}
	same( '1 action without a kind', 'wpcf7-redirect (unknown action)', redirect_switch( array( 'redirect', '' ) ) );
} );

group( 'third 1: old settings', static function () {
	$page = array( 'page_id' => '12', 'external_url' => '', 'use_external_url' => '', 'open_in_new_tab' => 'on', 'http_build_query' => 'on', 'http_build_query_selectively' => '', 'http_build_query_selectively_fields' => '', 'delay_redirect' => '0', 'after_sent_script' => '' );
	same( '1 old: a page', 'yes', redirect_switch( array(), $page, '1.3.7' ) );
	same( '1 old: an address', 'yes', redirect_switch( array(), array( 'page_id' => '0', 'external_url' => 'https://example.com/', 'use_external_url' => 'on' ), '1.0.0' ) );
	same( '1 old: a script', 'wpcf7-redirect (after_sent_script)', redirect_switch( array(), array( 'after_sent_script' => 'x();' ) + $page, '1.3.7' ) );
	same( '1 old: an unknown setting', 'wpcf7-redirect (send_to)', redirect_switch( array(), array( 'send_to' => 'x' ) + $page, '1.3.7' ) );
	same( '1 old settings do not hide an action', 'wpcf7-redirect (save_lead)', redirect_switch( array( 'save_lead' ), $page ) );
	same( '1 an action does not hide old settings', 'wpcf7-redirect (after_sent_script)', redirect_switch( array( 'redirect' ), array( 'after_sent_script' => 'x();' ) ) );
} );

group( 'third 1: not readable', static function () {
	same( '1 nothing found', 'wpcf7-redirect (no redirect found for this form)', redirect_switch( array() ) );
	same( '1 no destination', 'wpcf7-redirect (no redirect found for this form)', redirect_switch( array(), array( 'page_id' => '0', 'open_in_new_tab' => 'on' ), '1.3.7' ) );
	same( '1 actions cannot be read', 'wpcf7-redirect (its settings cannot be read)', redirect_switch( array( 'redirect' ), array( 'page_id' => '12' ), '3.2.21', 'new' ) );
	same( '1 old settings cannot be read', 'wpcf7-redirect (its settings cannot be read)', redirect_switch( array( 'redirect' ), array(), '3.2.21', 'old' ) );
	same( '1 a version nobody has read', 'wpcf7-redirect (unknown version)', redirect_switch( array( 'redirect' ), array(), '4.0.0' ) );
	same( '1 no version', 'wpcf7-redirect (unknown version)', redirect_switch( array( 'redirect' ), array(), '' ) );
} );

group( 'third 1: other add-ons', static function () {
	// Ways out that the old look at the code did not see. Now nobody looks: not on the list = no switch.
	foreach ( array(
		'relay-one'   => 'function relay_one_x() { do_action( "relay_one", 1 ); }',
		'relay-two'   => 'function relay_two_x() { Requests::post( "x" ); }',
		'relay-three' => 'function relay_three_x() { return file_get_contents( "https://example.com/?x" ); }',
		'relay-four'  => 'function relay_four_x() { update_option( "x", 1 ); add_post_meta( 1, "x", 1 ); }',
		'relay-five'  => '',
	) as $name => $code ) {
		$GLOBALS['options'] = array();
		$GLOBALS['mails']   = array();
		forms_site();
		new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
		add_on( $name, $code );
		$i = GuardNgin_Check_Forms::send( 9 );
		same( "1 $name", array( 'ok', false, null ), array( $i['status'], isset( $i['auto'] ), GuardNgin_Check_Forms::automate( 9, true ) ) );
	}
} );

group( 'third 2: the question', static function () {
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
	forms_site();
	new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
	$start = 'This sends one test entry. The email goes to the address for tests, not to your mailbox for real questions.';
	same( '2 no add-on', $start, GuardNgin_Check_Forms::warning( 9 ) );
	$GLOBALS['options']['active_plugins'][] = 'wpcf7-redirect/wpcf7-redirect.php';
	redirect_add_on();
	same( '2 one add-on, with its name', "$start The add-on Redirection for Contact Form 7 may still save it or send its own email.", GuardNgin_Check_Forms::warning( 9 ) );
	add_on( 'zz-more' );
	same( '2 two add-ons', "$start The add-on Redirection for Contact Form 7 and the add-on zz-more may still save it or send their own email.", GuardNgin_Check_Forms::warning( 9 ) );
	same( '2 also after the test', true, isset( GuardNgin_Check_Forms::send( 9 )['form'] ) );
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'forms' => array( 'time' => time(), 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( 'forms-test-9', 'ok', 'x' ) + array( 'form' => 9 ) ) ), 'pictures' => array( 'time' => time(), 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( 'pictures-rule', 'ask', 'x', '', 'webp-rule' ) + array( 'confirm' => 'Really "this". Go on?' ) ) ) );
	same( '2 the button keeps no question of an old check', 1, preg_match( '~data-do="formtest" data-form="9">Send test~', GuardNgin_Admin::card( 'forms' ) ) );
	same( '2 the button of a fix has its question', 1, preg_match( '~data-fix="webp-rule"[^>]* data-ask="Send the small images to visitors\?" data-text="Really &quot;this&quot;\. ~', GuardNgin_Admin::card( 'pictures' ) ) );
	// The add-on goes off after the check.
	$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( 'wpcf7-redirect/wpcf7-redirect.php' ) ) );
	$GLOBALS['wp_filter']                 = array();
	same( '2 the question names the add-ons of now', false, strpos( GuardNgin_Check_Forms::warning( 9 ), 'Redirection' ) );
	same( '2 the page asks the server for it', 1, preg_match( "~send\( 'formask', \{ form: button\.getAttribute\( 'data-form' \)~", file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' ) ) );
	same( '2 the page asks it', 1, preg_match( '~guardnginPop\.of\( button \)~', file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' ) ) );
} );

group( 'third 2: later emails', static function () {
	$try = static function ( $name, $code, $more = '' ) {
		$GLOBALS['options'] = array();
		$GLOBALS['mails']   = array();
		forms_site();
		new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
		add_on( $name, $code );
		if ( $more ) {
			mkdir( WP_PLUGIN_DIR . "/$name/inc" );
			file_put_contents( WP_PLUGIN_DIR . "/$name/inc/more.php", '<?php ' . $more );
		}
		$i = GuardNgin_Check_Forms::send( 9 );
		return array( $i['status'], false !== strpos( $i['title'], 'not tested' ) && false !== strpos( $i['detail'], $name ), count( $GLOBALS['mails'] ), isset( form_item( 9 )['form'] ) );
	};
	$no  = array( 'info', true, 0, false );
	$yes = array( 'ok', false, 1, true );
	same( '2 timer and mail', $no, $try( 'late-a', 'function late_a_x() { wp_schedule_single_event( 1, "x" ); wp_mail( 1, 2, 3 ); }' ) );
	same( '2 in two files', $no, $try( 'late-b', 'function late_b_x() { as_enqueue_async_action( "x" ); }', 'function late_b_y() { new PHPMailer(); }' ) );
	same( '2 mail of PHP itself', $no, $try( 'late-c', 'function late_c_x() { as_schedule_single_action( 1, "x" ); @mail( 1, 2, 3 ); }' ) );
	same( '2 only a timer', $yes, $try( 'late-d', 'function late_d_x( $o ) { wp_schedule_event( 1, "x", "y" ); $o->mail( 1 ); send_mail( 1 ); }' ) );
	same( '2 only mail', $yes, $try( 'late-e', 'function late_e_x() { wp_mail( 1, 2, 3 ); }' ) );
	// lane vault-files: the filter wp_mail changes an email of somebody else. Only that use of the name does not count.
	same( '2 a timer and the filter of an email', $yes, $try( 'late-f', 'function late_f_x() { wp_schedule_event( 1, "x", "y" ); add_filter( "wp_mail", "late_f_y" ); }' ) );
	same( '2 a timer, that filter, and an email in another file', $no, $try( 'late-g', 'function late_g_x() { wp_schedule_event( 1, "x", "y" ); add_filter( "wp_mail", "late_g_y" ); }', 'function late_g_y() { wp_mail( 1, 2, 3 ); }' ) );
	$mails = static function ( $code ) {
		static $n = 0;
		$file = WP_CONTENT_DIR . '/late-' . ++$n . '.php';
		file_put_contents( $file, "<?php\nwp_schedule_event( 1, 'x', 'y' );\n$code\n" );
		return GuardNgin_Check_Forms::timer_and_mail( array( $file ) );
	};
	foreach ( array(
		"add_filter( 'wp_mail', 'x' );",
		'add_filter("wp_mail", array( $this, "x" ), 10, 1);',
		"\\add_filter( 'wp_mail', 'x' );",
		"return \\add_filter( 'wp_mail', 'x' );",
		"ADD_FILTER( 'wp_mail', 'x' );",
		"add_filter\n\t/* ( 'x', */ ( // one, two\n\t# three\n\t'wp_mail' /* ; */ ,\n\t'x' );",
		"remove_filter( 'wp_mail', 'x' ); if ( has_filter( 'wp_mail' ) ) { \$a = apply_filters( 'wp_mail', \$a ); \$a = apply_filters_ref_array( 'wp_mail', array( &\$a ) ); }",
		'$a = "text {$b[ has_filter( \'wp_mail\' ) ]}";',
	) as $code ) {
		same( "2 no email: $code", false, $mails( $code ) );
	}
	$ok = "add_filter( 'wp_mail', 'x' ); ";
	foreach ( array(
		'wp_mail( 1, 2, 3 );',
		'\\wp_mail( 1, 2, 3 );',
		"wp_mail /* a */\n( 1, 2, 3 );",
		"call_user_func( 'wp_mail', 1, 2, 3 );",
		"array_map( 'wp_mail', \$a );",
		"\$f = 'wp_mail'; \$f( 1, 2, 3 );",
		"('wp_mail')( 1, 2, 3 );",
		"add_filter( 'x', 'wp_mail' );",
		"add_filter( 'wp_mail', 'wp_mail' );",
		"add_action( 'wp_mail', 'x' );",
		"do_action( 'wp_mail' );",
		"add_filter( 'wp_mail' . 'x', 'x' );",
		"add_filter( \$a ? 'wp_mail' : 'x', 'x' );",
		"add_filter( array( 'wp_mail' ), 'x' );",
		"add_filter( 'wp_mail_from', 'x' );",
		"\$a->add_filter( 'wp_mail', 'x' );",
		"\$a -> /* b */ add_filter( 'wp_mail', 'x' );",
		"Mine::add_filter( 'wp_mail', 'x' );",
		"Mine\\add_filter( 'wp_mail', 'x' );",
		"namespace\\add_filter( 'wp_mail', 'x' );",
		"my_add_filter( 'wp_mail', 'x' );",
		"\$add_filter( 'wp_mail', 'x' );",
		"// add_filter( 'wp_mail', 'x' );",
		"\$a = \"add_filter( 'wp_mail', 'x' );\";",
		"?> add_filter( 'wp_mail', 'x' ); <?php",
		'new PHPMailer();',
		'mail( 1, 2, 3 );',
	) as $code ) {
		same( "2 an email, or nobody knows: $code", array( true, true ), array( $mails( $code ), $mails( $ok . $code ) ) );
	}
	// Code that is kept in the database: there is no file to read.
	forms_site();
	new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
	$GLOBALS['mails'] = array();
	add_on( 'snippets', 'function snippets_run() { return eval( "return function() {};" ); }' );
	$GLOBALS['wp_filter']['wpcf7_mail_sent']->callbacks[10]['x'] = array( 'function' => snippets_run() );
	same( '2 code that cannot be read', array( 'info', array() ), array( GuardNgin_Check_Forms::send( 9 )['status'], receivers() ) );
	// The timer does not send it either.
	same( '2 never by the timer', array( 'info', array() ), array( form_item( 9, true )['status'], receivers() ) );
	// The theme: only the one with the hook counts.
	$theme = WP_CONTENT_DIR . '/themes/child';
	mkdir( $theme, 0777, true );
	file_put_contents( "$theme/functions.php", '<?php function child_hook() { wp_mail( 1, 2, 3 ); }' );
	file_put_contents( "$theme/later.php", '<?php wp_schedule_single_event( 1, "x" );' );
	require "$theme/functions.php";
	forms_site();
	new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
	$GLOBALS['wp_filter']['wpcf7_submit'] = (object) array( 'callbacks' => array( 10 => array( 'child_hook' => array( 'function' => 'child_hook' ) ) ) );
	same( '2 the theme too', 'info', GuardNgin_Check_Forms::send( 9 )['status'] );
} );

group( 'third 3', static function () {
	// Nobody can read the secret any more: the option is gone, and the form has no text field.
	forms_site();
	$GLOBALS['web'] = static function () {
		delete_option( GuardNgin_Formtest::TOKEN );
		GuardNgin_Formtest::init();
	};
	foreach ( array( 'email only' => array( 'email* your-email' ), 'phone and list' => array( 'tel your-phone', 'select what' ) ) as $n => $tags ) {
		new WPCF7_ContactForm( 9, $tags );
		$GLOBALS['mails'] = array();
		same( "3 $n: works", 'ok', GuardNgin_Check_Forms::send( 9 )['status'] );
		same( "3 $n: not to the client", array( 'test@example.net' ), receivers() );
	}
} );

/**
 * One result of an automatic update.
 *
 * @param string $file    Plugin.
 * @param mixed  $result  True, or what WordPress has instead.
 * @param string $version Offered version.
 * @return object
 */
function update_result( $file, $result, $version = '9.1.0' ) {
	return (object) array( 'item' => (object) array( 'plugin' => $file, 'new_version' => $version ), 'result' => $result, 'name' => strtok( $file, '/' ), 'messages' => array() );
}

/**
 * WordPress ends its automatic updates in a new request. Gives its emails.
 *
 * @param array $results Results by type.
 * @return array
 */
function updates_end( $results ) {
	$GLOBALS['wordpress_mails'] = array();
	$GLOBALS['hooks']           = array();
	Unsigned_Updates::init();
	( new WP_Automatic_Updater() )->finish( $results );
	return $GLOBALS['wordpress_mails'];
}

group( 'third 4: email of WordPress', static function () {
	$us    = GUARDNGIN_BASENAME;
	$fail  = new WP_Error( 'x', 'reason' );
	$theme = array( (object) array( 'item' => (object) array( 'theme' => 't' ), 'result' => true, 'name' => 'theme' ) );
	same( '4 only we failed', array(), updates_end( array( 'plugin' => array( update_result( $us, $fail ) ) ) ) );
	same( '4 only we failed, without a reason', array(), updates_end( array( 'plugin' => array( update_result( $us, null ) ) ) ) );
	same( '4 only we worked', array(), updates_end( array( 'plugin' => array( update_result( $us, true ) ) ) ) );
	same( '4 others worked: no email, no word of a failure', array(), updates_end( array( 'plugin' => array( update_result( 'a/a.php', true ), update_result( $us, $fail ), update_result( 'b/b.php', true ) ) ) ) );
	same( '4 others failed too: only about the one that failed', array( 'fail: b' ), updates_end( array( 'plugin' => array( update_result( 'a/a.php', true ), update_result( $us, $fail ), update_result( 'b/b.php', $fail ) ) ) ) );
	same( '4 without us nothing changes', array( 'fail: a' ), updates_end( array( 'plugin' => array( update_result( 'a/a.php', $fail ) ) ) ) );
	same( '4 a theme that worked: no email', array(), updates_end( array( 'plugin' => array( update_result( $us, $fail ) ), 'theme' => $theme ) ) );
	$GLOBALS['wordpress_mails'] = array();
	same( '4 somebody switched these emails off: they stay off', array( false, array() ), array( GuardNgin_Updates::no_email( false, array( update_result( 'a/a.php', true ), update_result( $us, $fail ) ) ), $GLOBALS['wordpress_mails'] ) );
} );

group( 'third 4: dashboard and events', static function () {
	$us = GUARDNGIN_BASENAME;
	$GLOBALS['wpdb']->rows                           = array();
	$GLOBALS['cron']                                 = array();
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'updates' => array( 'time' => time(), 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( 'updates-core', 'ok', 'x' ) ) ) );
	$item = static function () {
		return array_column( get_option( GuardNgin_Runner::RESULTS )['updates']['items'], null, 'id' )['updates-itself'];
	};
	// WordPress loses the reason of a refused download, so the plugin keeps it.
	$GLOBALS['site_options'] = array( '_site_transient_update_plugins' => (object) array( 'response' => array( $us => (object) array( 'new_version' => '9.1.0' ) ) ) );
	$GLOBALS['http']         = array();
	GuardNgin_Updates::download( false, 'https://github.com/x/guardngin/releases/download/v9.1.0/guardngin-9.1.0.zip', null, array( 'plugin' => $us ) );
	updates_end( array( 'plugin' => array( update_result( $us, null ) ) ) );
	same( '4 looked at in a new request', array( true, array() ), array( isset( $GLOBALS['cron'][ GuardNgin_Updates::RESULT ] ), $GLOBALS['mails'] ) );
	do_action( GuardNgin_Updates::RESULT );
	same( '4 on the dashboard, with the reason', array( 'ask', 1 ), array( $item()['status'], preg_match( '~^Version 9\.1\.0, .*: its signature is missing\. .*still has version 9\.0\.0\.~', $item()['detail'] ) ) );
	same( '4 an event, no email', array( array( 'GuardNgin could not update itself' ), array() ), array( array_column( GuardNgin_Events::all(), 'title' ), $GLOBALS['mails'] ) );
	// WordPress tries again and again.
	updates_end( array( 'plugin' => array( update_result( $us, new WP_Error( 'x', 'other' ) ) ) ) );
	do_action( GuardNgin_Updates::RESULT );
	same( '4 one event, not one per attempt', 1, count( GuardNgin_Events::all() ) );
	// A check is running.
	$lock             = GuardNgin_Lock::take();
	$GLOBALS['cron']  = array();
	do_action( GuardNgin_Updates::RESULT );
	same( '4 waits for a running check', true, isset( $GLOBALS['cron'][ GuardNgin_Updates::RESULT ] ) );
	GuardNgin_Lock::give( $lock );
	// It worked.
	$GLOBALS['cron'] = array();
	updates_end( array( 'plugin' => array( update_result( $us, true ) ) ) );
	do_action( GuardNgin_Updates::RESULT );
	same( '4 gone after a good update', array( 'ok', false, array( 'solved', 'problem' ), array() ), array( $item()['status'], get_option( GuardNgin_Updates::FAILED ), array_values( array_diff( array_column( GuardNgin_Events::all(), 'type' ), array( 'update' ) ) ), $GLOBALS['mails'] ) );
	$GLOBALS['cron'] = array();
	updates_end( array( 'plugin' => array( update_result( $us, true ), update_result( 'a/a.php', new WP_Error( 'x', 'y' ) ) ) ) );
	same( '4 no work when all is well', array( array(), false ), array( $GLOBALS['cron'], get_option( GuardNgin_Updates::FAILED ) ) );
	// Old news.
	foreach ( array( 'installed by hand' => array( 0, '9.0.0' ), 'old' => array( 15 * 86400, '9.1.0' ) ) as $n => $x ) {
		$GLOBALS['options'][ GuardNgin_Updates::FAILED ] = array( 'time' => time() - $x[0], 'version' => $x[1], 'why' => 'x' );
		same( "4 $n: not shown", null, GuardNgin_Updates::failure() );
	}
} );
