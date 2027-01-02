<?php
/**
 * Tests of the findings on a real WordPress, 1.1.0.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'second', 'holes' ) as $gn_file ) {
	require_once $gn_file;
}

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';

group( '4 the round only asks for versions', static function () {
	require_once GUARDNGIN_DIR . 'includes/checks/updates.php';
	if ( ! function_exists( 'wp_version_check' ) ) {
		function wp_version_check() {
			$GLOBALS['updater'] = isset( $GLOBALS['wp_filter']['wp_maybe_auto_update'] );
			if ( ! empty( $GLOBALS['ask_dies'] ) ) {
				throw new RuntimeException( 'x' );
			}
		}
	}
	$hook                                         = (object) array( 'callbacks' => array( 10 => array() ) );
	$GLOBALS['wp_filter']['wp_maybe_auto_update'] = $hook;
	GuardNgin_Check_Updates::ask_core();
	same( '4 the updater is not there while asking', false, $GLOBALS['updater'] );
	same( '4 it is back afterwards', true, $hook === $GLOBALS['wp_filter']['wp_maybe_auto_update'] );
	$GLOBALS['ask_dies'] = true;
	try {
		GuardNgin_Check_Updates::ask_core();
	} catch ( RuntimeException $e ) {
		same( '4 back after an error', true, $hook === $GLOBALS['wp_filter']['wp_maybe_auto_update'] );
	}
	unset( $GLOBALS['ask_dies'], $GLOBALS['wp_filter']['wp_maybe_auto_update'] );
	GuardNgin_Check_Updates::ask_core();
	same( '4 nothing is made up', false, isset( $GLOBALS['wp_filter']['wp_maybe_auto_update'] ) );
	unset( $GLOBALS['wp_filter'] );
} );

group( '3 files of WordPress itself are no leftovers', static function () {
	is_dir( WP_CONTENT_DIR ) || mkdir( WP_CONTENT_DIR, 0755, true );
	foreach ( array( 'readme.html', 'license.txt', 'wp-config-sample.php' ) as $f ) {
		file_put_contents( ABSPATH . $f, 'x' );
	}
	is_dir( WP_PLUGIN_DIR ) || mkdir( WP_PLUGIN_DIR, 0755, true );
	$look = static function () {
		return GuardNgin_Check_Housekeeping::leftovers_left( new GuardNgin_Job() )[0];
	};
	same( '3 its own files', 'ok', $look()['status'] );
	file_put_contents( ABSPATH . '.litespeed_flag', 'x' );
	// lane rests-self: only our team can solve it, so it is a fact for the team and no notice.
	same( '3 a real leftover', array( 'ok', 0, array( 'house-leftovers' => 'Left behind by old plugins or the hosting: 1' ) ), array( $look()['status'], strpos( $look()['team'], '.litespeed_flag. ' ), $look()['facts'] ) );
	array_map( 'unlink', array( ABSPATH . 'readme.html', ABSPATH . 'license.txt', ABSPATH . 'wp-config-sample.php', ABSPATH . '.litespeed_flag' ) );
} );

group( '5 an add-on that came after a good test', static function () {
	forms_site();
	new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
	same( '5 tested by the timer', 'ok', form_item( 9, true )['status'] );
	same( '5 stays good without an add-on', 'ok', form_item( 9 )['status'] );
	add_on( 'keeps-entries' );
	$i = form_item( 9 );
	same( '5 says at once that it stopped', array( 'ask', 1, 1 ), array( $i['status'], preg_match( '~the automatic test stopped and waits for a click~', $i['title'] ), preg_match( '~keeps-entries~', $i['detail'] ) ) );
	GuardNgin_Check_Forms::send( 9 );
	same( '5 good again after a click', 'ok', form_item( 9 )['status'] );
	forms_site();
} );

if ( ! function_exists( 'get_plugins' ) ) {
	function get_plugins() {
		return $GLOBALS['plugins'];
	}
	function get_bloginfo() {
		return '7.2';
	}
	function is_plugin_active_for_network() {
		return false;
	}
	function get_stylesheet() {
		return 'x';
	}
	function wp_get_themes() {
		return array();
	}
}

group( '7 a refused update of its own', static function () {
	file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
	$offer              = static function ( ...$files ) {
		$GLOBALS['site_options']['_site_transient_update_plugins'] = (object) array( 'response' => array_fill_keys( $files, (object) array( 'new_version' => '99.0' ) ), 'no_update' => array( 'other/other.php' => (object) array() ) );
		return array_column( GuardNgin_Check_Updates::compare(), null, 'id' );
	};
	$GLOBALS['plugins'] = array(
		GUARDNGIN_BASENAME => array( 'Name' => 'GuardNgin', 'Version' => '9.0.0' ),
		'other/other.php'  => array( 'Name' => 'Other', 'Version' => '1' ),
	);
	same( '7 offered', 1, preg_match( '~GuardNgin 9\.0\.0 > 99\.0~', $offer( GUARDNGIN_BASENAME )['updates-plugins']['detail'] ) );
	$GLOBALS['options'][ GuardNgin_Updates::FAILED ] = array( 'time' => time(), 'version' => '99.0', 'why' => 'wrong signature' );
	$all = $offer( GUARDNGIN_BASENAME );
	same( '7 refused: said once', array( 'ask', 'ok', 'All other plugins are up to date' ), array( $all['updates-itself']['status'], $all['updates-plugins']['status'], $all['updates-plugins']['title'] ) );
	same( '7 the others are still offered', 'Plugin updates: 1', $offer( GUARDNGIN_BASENAME, 'other/other.php' )['updates-plugins']['title'] );
} );

// lane missing.
group( '7 Redirection, after GuardNgin took its redirects over', static function () {
	$made = array();
	$look = static function ( $state, $files ) use ( &$made ) {
		$GLOBALS['options'] = array( 'guardngin_redirect_move' => $state );
		$GLOBALS['plugins'] = array( GUARDNGIN_BASENAME => array( 'Name' => 'GuardNgin', 'Version' => '9.0.0' ) );
		foreach ( $files as $name ) {
			$GLOBALS['plugins'][ strtolower( "$name/$name.php" ) ] = array( 'Name' => $name, 'Version' => '1' );
			$dir = WP_PLUGIN_DIR . '/' . strtolower( $name ); // lane 156: a plugin without its folder stays, and the point says why.
			'Nofolder' === $name || is_dir( $dir ) || ( mkdir( $dir, 0777, true ) && $made[] = $dir );
		}
		$is = array_column( GuardNgin_Check_Updates::compare(), null, 'id' )['updates-inactive'];
		return array( $is['status'], $is['title'], preg_replace( '~\d+ \w+ \d{4}~', 'DAY', $is['detail'] ) );
	};
	$was  = array( $GLOBALS['options'], $GLOBALS['plugins'], isset( $GLOBALS['themes'] ) ? $GLOBALS['themes'] : array() );
	$GLOBALS['themes'] = array( 'x' => new Fake_Theme( 'X', '1' ) ); // A website always has one. Without it GuardNgin could not look.
	// lane 156: what goes by itself is no work for anybody, so it is not in this point. Another point says when it goes.
	$none = array( 'ok', 'No other plugins that are switched off', '' );
	$done = array( 'phase' => 'done', 'time' => time() - HOUR_IN_SECONDS );
	same( '7 Redirection: alone, no point', $none, $look( $done, array( 'Redirection' ) ) );
	same( '7 Redirection: the other ones go too', $none, $look( $done, array( 'Alpha', 'Redirection', 'Zeta' ) ) );
	same( '7 Redirection: never taken over', $none, $look( array(), array( 'Redirection' ) ) );
	same( '7 Redirection: one that cannot go is named, with the reason', array( 'ask', 'Plugins that are switched off: 1', 'Nofolder (stays: the server does not let GuardNgin move the folder wp-content/plugins/nofolder). Free plugin: delete. Paid plugin: save a zip first, then delete.' ), $look( $done, array( 'Nofolder', 'Redirection' ) ) );
	same( '7 Redirection: nothing is off', array( 'ok', 'No plugins that are switched off', '' ), $look( $done, array() ) );
	array_map( 'rmdir', $made );
	list( $GLOBALS['options'], $GLOBALS['plugins'], $GLOBALS['themes'] ) = $was;
} );

group( '7 no update information, and it is no riddle', static function () {
	$look = static function ( ...$files ) {
		$GLOBALS['plugins'] = array( GUARDNGIN_BASENAME => array( 'Name' => 'GuardNgin', 'Version' => '9.0.0' ) );
		foreach ( $files as $file ) {
			$GLOBALS['plugins'][ $file ] = array( 'Name' => 'Name of ' . $file, 'Version' => '1.2' );
		}
		$GLOBALS['site_options']['_site_transient_update_plugins'] = (object) array( 'response' => array(), 'no_update' => array() );
		$all = array_column( GuardNgin_Check_Updates::compare(), null, 'id' );
		return isset( $all['updates-unknown'] ) ? array( $all['updates-unknown']['status'], $all['updates-unknown']['title'] . ' | ' . $all['updates-unknown']['detail'] ) : array();
	};
	same( '7 only GuardNgin: no point', array(), $look() );
	list( $status, $say ) = $look( 'wp-rocket/wp-rocket.php', 'wp-schema-pro/wp-schema-pro.php', 'form-vault/form-vault.php', 'divi-form-vault/divi-form-vault.php' );
	same( '7 plugins that GuardNgin knows: an ok line with the number, no names, no blame', array( 'ok', 1, 0 ), array( $status, preg_match( '~\b4 plugins\b~', $say ), preg_match( '~Name of|licence|removed~', $say ) ) );
	list( $status, $say ) = $look( 'wp-rocket/wp-rocket.php', 'paid/paid.php' );
	same( '7 beside another one: only that one is named', array( 'info', 1, 1 ), array( $status, preg_match( '~^No update information: 1 \| Name of paid/paid\.php 1\.2\. Paid plugin~', $say ), preg_match( '~\b1 plugin that GuardNgin knows\b~', $say ) ) );
	list( $status, $say ) = $look( 'wp-rocket-2/wp-rocket.php', 'wp-rocket/other.php' );
	same( '7 another folder or another file is not that plugin', array( 'info', 1 ), array( $status, preg_match( '~: 2 \|~', $say ) ) );
} );

group( '8 slow is not broken', static function () {
	$t    = 'GuardNgin_Tools';
	$slow = array( 'code' => 0, 'slow' => 12 );
	same( '8 words', array( 'gives no answer within 12 seconds', 'gives no answer', 'answers 500' ), array( $t::answer( $slow ), $t::answer( array( 'code' => 0, 'slow' => 0 ) ), $t::answer( array( 'code' => 500, 'slow' => 0 ) ) ) );
	$GLOBALS['http'] = array( 'https://www.example.com/late' => 'cURL error 28: Operation timed out after 12001 milliseconds', 'https://www.example.com/shut' => 'cURL error 7: Connection refused' );
	same( '8 seen as slow', array( true, 0 ), array( $t::get( home_url( '/late' ) )['slow'] > 0, $t::get( home_url( '/shut' ) )['slow'] ) );

	$job       = new GuardNgin_Job();
	$job->data = array( 'pages' => array( home_url( '/late' ), home_url( '/shut' ) ), 'n' => 0, 'links' => array(), 'l' => 0, 'bad' => array(), 'slow' => array(), 'gone' => array(), 'plain' => array(), 'seconds' => 0 );
	// Seven seconds of this request are gone: a page would not get its twelve seconds any more.
	$clock = new ReflectionProperty( 'GuardNgin_Job', 'clock' );
	PHP_VERSION_ID < 80100 && $clock->setAccessible( true );
	$clock->setValue( null, array( microtime( true ) - 7, 10 ) );
	same( '8 the next page waits for the next request', array( null, 0 ), array( GuardNgin_Check_Content::links( $job ), $job->data['n'] ) );
	GuardNgin_Job::clock( null );
	$all       = array_column( GuardNgin_Check_Content::links( $job ), null, 'id' );
	same( '8 not a broken link', array( 'Broken pages or links: 1', 'Pages that give no answer within 12 seconds: 1' ), array( $all['content-links']['title'], $all['content-slow']['title'] ) );
	same( '8 home page', 1, preg_match( '~^The home page gives no answer~', GuardNgin_Check_Security::home_page()[0]['title'] ) );
	$GLOBALS['http'] = array();
} );

group( '9 names that a person knows', static function () {
	forms_site();
	new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
	add_on( 'named-add-on' );
	file_put_contents( WP_PLUGIN_DIR . '/named-add-on/named-add-on.php', "<?php\n/* Plugin Name: My Nice Add-on */" );
	same( '9 name of the add-on', 0, strpos( form_item( 9 )['detail'], 'The entry also goes to: My Nice Add-on.' ) );
	forms_site();
	$GLOBALS['home'] = 'http://127.0.0.1:8971';
	same( '9 which address', 'The address 127.0.0.1 has no email domain', GuardNgin_Check_Email::run( new GuardNgin_Job() )[0]['title'] );
	unset( $GLOBALS['home'] );
} );

group( '10 a card with an ignored problem', static function () {
	$note = static function ( ...$ignored ) {
		GuardNgin_Settings::save( array( 'ignored' => $ignored ) );
		$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'php' => array( 'time' => time(), 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( 'content-links', 'ask', 'old' ), GuardNgin_Tools::item( 'php-modules', 'ok', 'fine' ) ) ) );
		return preg_match( '~<p class="gn-about-area">(.*?)\. Checked today ~', GuardNgin_Admin::card( 'php' ), $m ) ? $m[1] : '';
	};
	same( '10 one ignored', '1 ignored', $note( 'content-links' ) );
	same( '10 nothing ignored', '1 thing to do', $note() );
	same( '10 ignored, but it is fine now', '1 thing to do', $note( 'php-modules' ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
} );

group( '6 test fields are not stored', static function () {
	forms_site();
	$token = GuardNgin_Formtest::open();
	$all   = array( 'your-name' => 'x', 'guardngin_test' => $token, 'guardngin_word' => 'IHTEST' );

	$_REQUEST = $all;
	request( $all );
	same( '6 only the fields of the form are left', array( array( 'your-name' => 'x' ), array( 'your-name' => 'x' ) ), array( $_POST, $_REQUEST ) );
	same( '6 still our test', true, GuardNgin_Formtest::is_test() );
	// The secret cannot be read any more: the word still stops the email from going to a client.
	delete_option( GuardNgin_Formtest::TOKEN );
	request( $all, array( 'your-name' => 'x' ) );
	same( '6 the word alone is enough while the form is worked on', array( array( 'your-name' => 'x' ), true ), array( $_POST, GuardNgin_Formtest::is_test() ) );
	request( array( 'your-name' => 'x' ), array( 'your-name' => 'x' ) );
	same( '6 the next request is a normal one', false, GuardNgin_Formtest::is_test() );
	$_REQUEST = array();
} );
