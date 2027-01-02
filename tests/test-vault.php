<?php
/**
 * GuardNgin and Form Vault, and how the website sends its email. Every enquiry in here is invented.
 *
 * @package GuardNgin
 */

$vault_keep = array( $GLOBALS['wpdb'], WPCF7_ContactForm::$all );
require_once __DIR__ . '/vault-stubs.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php'; // join 1517: this part runs alone too.

group( 'vault: only a zip that is proven to be ours', static function () {
	vault_site();
	vault_release();
	$zip = current( $GLOBALS['zips'] );
	same( 'another first line than the one of GuardNgin', false, GuardNgin_Vault_Install::message( $zip, '2.2.0' ) === GuardNgin_Updates::message( $zip, '2.2.0' ) );
	$f = Vault_Test::get();
	same( 'good', array( true, 'GuardNgin' ), array( is_string( $f ) && is_file( $f ), $GLOBALS['agent'] ) );
	same( 'never from the address in the answer', array(), array_values( preg_grep( '~evil~', $GLOBALS['asked'] ) ) );
	unlink( $f );
	$why = static function () {
		$r = Vault_Test::get();
		return is_wp_error( $r ) ? preg_replace( '~^Form Vault was not installed: (.*)\. Nothing changed on this website\.$~', '$1', $r->get_error_message() ) : 'installed';
	};
	$whole = file_get_contents( $zip );
	file_put_contents( $zip, 'x', FILE_APPEND );
	same( 'changed after the signature', 'its signature is wrong', $why() );
	file_put_contents( $zip, $whole . str_repeat( 'x', 4 * MB_IN_BYTES ) );
	same( 'much larger than Form Vault can be', array( 'its zip is much too large', true ), array( $why(), $GLOBALS['last_args']['limit_response_size'] <= 3 * MB_IN_BYTES + 1 ) );
	$GLOBALS['no_length'] = true;
	same( 'the same when the server does not say how large it is', 'its zip is much too large', $why() );
	$GLOBALS['no_length'] = false;
	file_put_contents( $zip, $whole );
	$GLOBALS['cut'] = 100;
	same( 'it came only in part', 'the download did not work', $why() );
	$GLOBALS['cut'] = 0;
	same( 'nothing is left in the folder for downloads', array(), glob( ABSPATH . 'download-*.tmp' ) );
	vault_site();
	vault_release( GuardNgin_Vault_Install::FIRST, false );
	same( 'not signed', array( 'its signature is missing', array() ), array( $why(), array_values( preg_grep( '~\.zip$~', $GLOBALS['asked'] ) ) ) );
	// lane vault-230: 2.2.0 is signed, too. It does not know the files of visitors, and it updates itself without a look at the signature.
	vault_site();
	unset( $GLOBALS['site_options'][ GuardNgin_Vault_Install::NEWEST ] );
	vault_release( '2.2.0' );
	same( 'signed, but older than the one that GuardNgin was tested with', array( 'the version there is too old', '', array() ), array( $why(), get_site_option( GuardNgin_Vault_Install::NEWEST, '' ), array_values( preg_grep( '~\.zip~', $GLOBALS['asked'] ) ) ) );
	vault_site();
	vault_release( '2.3.0' );
	same( 'the one that GuardNgin was tested with', array( 'installed', '2.3.0', '2.3.0' ), array( $why(), get_site_option( GuardNgin_Vault_Install::NEWEST ), GuardNgin_Vault_Install::FIRST ) );
	same( 'GuardNgin knows that it looks after the files of visitors', true, version_compare( GuardNgin_Vault_Install::FIRST, GuardNgin_Vault_Link::FILES, '>=' ) );
	// lane 155
	vault_site();
	vault_release( '2.4.0' );
	same( 'S5 the newest one that was seen is written down', array( 'installed', '2.4.0' ), array( $why(), get_site_option( GuardNgin_Vault_Install::NEWEST ) ) );
	vault_release( '2.3.0' );
	same( 'S5 signed, but older than one that was seen', array( 'version 2.3.0 there is older than version 2.4.0, which this website has seen before', '2.4.0' ), array( $why(), get_site_option( GuardNgin_Vault_Install::NEWEST ) ) );
	unset( $GLOBALS['site_options'][ GuardNgin_Vault_Install::NEWEST ] );
	update_site_option( GuardNgin_Vault_Install::FILES, array( 'version' => '2.5.0', 'done' => 1 ) );
	same( 'S5 the one that GuardNgin installed counts too', 'version 2.3.0 there is older than version 2.5.0, which this website has seen before', $why() );
	unset( $GLOBALS['site_options'][ GuardNgin_Vault_Install::FILES ], $GLOBALS['site_options'][ GuardNgin_Vault_Install::NEWEST ] );
	vault_site();
	vault_release( GuardNgin_Vault_Install::FIRST . '/../../x' );
	same( 'a strange version', 'GitHub gave no complete answer', $why() );
	vault_release();
	same( 'the key is the one of GuardNgin', false, vault_call( 'GuardNgin_Vault_Install', 'proven', 'x', base64_encode( str_repeat( 'x', 64 ) ) ) );
} );

group( 'vault: on, and there is no form that it can keep', static function () {
	vault_site( false );
	vault_files( 'form-vault', true );
	$GLOBALS['fv']['status'] = array( 'sources' => array(), 'leads_30_days' => 0, 'last_lead' => 0 ) + $GLOBALS['fv']['status'];
	$p = vault_points( 'here' )['vault'];
	same( 'no form that it can keep', array( 'info', 'Form Vault is on, but there is no form that it can keep', 'It keeps the forms of Contact Form 7 and Divi.' ), array( $p['status'], $p['title'], $p['detail'] ) );
	$GLOBALS['fv']['status']['leads_30_days'] = 3;
	same( 'the form is gone, its enquiries are not', 'Form Vault keeps the enquiries. In 30 days: 3', vault_points( 'here' )['vault']['title'] );
} );

group( 'vault: when it is installed', static function () {
	vault_site();
	$p = vault_points( 'here' )['vault'];
	same( 'a Divi form and nothing that keeps the enquiries', array( 'fix', 'vault-install', true ), array( $p['status'], $p['fix'], GuardNgin_Fixes::all()['vault-install']['auto'] ) );
	vault_site( false );
	same( 'no form: nothing', array(), vault_points( 'here' ) );
	new WPCF7_ContactForm( 5, array() );
	same( 'Contact Form 7', 'fix', vault_points( 'here' )['vault']['status'] );
	vault_site();
	vault_files( 'divi-form-vault', true );
	$p = vault_points( 'here' )['vault'];
	same( 'the old folder is the same plugin', array( 'ok', 'Form Vault keeps the enquiries. In 30 days: 12', '' ), array( $p['status'], $p['title'], $p['fix'] ) );
	same( 'the last one and the forms', 1, preg_match( '~^Last one: \d+ \w+ 20\d\d, \d\d:\d\d\. Forms: Divi\.$~', $p['detail'] ) );
	update_option( 'active_plugins', array() );
	$p = vault_points( 'here' )['vault'];
	same( 'somebody switched it off: it comes back, see test-return.php', array( 'info', 'vault-install', 'Form Vault is switched off, and GuardNgin brings it back' ), array( $p['status'], $p['fix'], $p['title'] ) );
	$r = GuardNgin_Vault_Install::install();
	same( 'the button switches the old folder on, no second copy', array( true, array( 'divi-form-vault/divi-form-vault.php' ), array( 'on' ), false ), array( $r['ok'], get_option( 'active_plugins' ), $GLOBALS['steps'], file_exists( WP_PLUGIN_DIR . '/form-vault' ) ) );
	update_option( 'active_plugins', array() );
	wipe( WP_PLUGIN_DIR . '/divi-form-vault' );
	$p = vault_points( 'here' )['vault'];
	same( 'and then deleted it: that is the second time, so it is a question', array( 'ask', 1 ), array( $p['status'], preg_match( '~was deleted again~', $p['title'] ) ) );
	vault_files( 'form-vault', true );
	$GLOBALS['fv']['status']['healthy'] = false;
	same( 'not healthy', 'ask', vault_points( 'here' )['vault']['status'] );
	$GLOBALS['fv']['status']['healthy'] = true;
	$GLOBALS['fv']['status']['sources'] = array( 'cf7' );
	$p = vault_points( 'here' )['vault'];
	same( 'it does not save the forms of this website', array( 'ask', 'Form Vault does not save the forms of Divi' ), array( $p['status'], $p['title'] ) );
	vault_site();
	mkdir( WP_PLUGIN_DIR . '/form-vault' );
	file_put_contents( WP_PLUGIN_DIR . '/form-vault/form-vault.php', '<?php // Another plugin with this name.' );
	same( 'a stranger with the same name is not Form Vault', array( '', 'fix' ), array( GuardNgin_Vault_Install::find()['file'], vault_points( 'here' )['vault']['status'] ) );
} );

group( 'vault: switched off before GuardNgin looked', static function () {
	vault_site();
	GuardNgin_Vault::init();
	vault_files( 'form-vault', true );
	deactivate_plugins( 'form-vault/form-vault.php' );
	wipe( WP_PLUGIN_DIR . '/form-vault' );
	same( 'it does not come back', 'info', vault_points( 'here' )['vault']['status'] );
	delete_option( GuardNgin_Vault::OPTION );
	GuardNgin_Events::own( static function () {
		deactivate_plugins( 'form-vault/form-vault.php' );
	}, 'x' );
	same( 'switched off by GuardNgin itself says nothing', 'fix', vault_points( 'here' )['vault']['status'] );
} );

group( 'vault: the installation', static function () {
	$F     = 'GuardNgin_Fixes';
	$ready = static function () {
		vault_site();
		vault_ours(); // As they are after the signature, which has its own test.
	};
	$ready();
	$r = $F::apply( 'vault-install', 'automatic' );
	same( 'on', array( true, array( 'form-vault/form-vault.php' ), 0, 1 ), array( $r['ok'], get_option( 'active_plugins' ), GuardNgin_Vault::state( 'trial' ), GuardNgin_Vault::state( 'seen' ) ) );
	same( 'both pages, before and after, past the page cache', array( 2, 2 ), array( count( preg_grep( '~com/\?guardngin_look=\d+$~', $GLOBALS['asked'] ) ), count( preg_grep( '~p=7&guardngin_look=\d+$~', $GLOBALS['asked'] ) ) ) );
	$r = $F::undo( $F::log()[0]['key'] );
	same( 'undo switches it off, the files stay', array( true, array(), true ), array( $r['ok'], get_option( 'active_plugins' ), is_file( WP_PLUGIN_DIR . '/form-vault/form-vault.php' ) ) );
	same( 'and it does not come back by itself', array( 'ask', 'undone' ), array( vault_points( 'here' )['vault']['status'], $F::off( 'vault-install' )['why'] ) );

	foreach ( array( 'code', 'half' ) as $how ) {
		$ready();
		$GLOBALS['broken_page'] = array( 'p=7' => $how );
		$r                      = $F::apply( 'vault-install', 'automatic' );
		$p                      = $F::judge( vault_points( 'here' )['vault'] );
		same( "the page with the form breaks ($how): off again", array( false, array(), 0, 0 ), array( $r['ok'], get_option( 'active_plugins' ), GuardNgin_Vault::state( 'trial' ), GuardNgin_Vault::state( 'seen' ) ) );
		same( "the page with the form breaks ($how): not tried again by itself, a person reads why", array( 'ask', 1, 0 ), array( $p['status'], preg_match( '~The page with the form~', $p['detail'] ), $F::off( 'vault-install' )['until'] ) );
	}
	$ready();
	$GLOBALS['broken_page'] = array( 'example.com' => 'always' );
	$r                      = $F::apply( 'vault-install', 'automatic' );
	same( 'the website is broken already: nothing is done, tried again later', array( false, array(), true ), array( $r['ok'], $GLOBALS['steps'], $F::off( 'vault-install' )['until'] > time() ) );
	$ready();
	$GLOBALS['on_activate'] = static function () {
		return new WP_Error( 'x', 'It needs a newer PHP.' );
	};
	$r = $F::apply( 'vault-install', 'automatic' );
	same( 'WordPress refuses to switch it on', array( false, array(), 0, 1 ), array( $r['ok'], get_option( 'active_plugins', array() ), GuardNgin_Vault::state( 'trial' ), preg_match( '~WordPress could not switch it on: It needs a newer PHP\.$~', $r['message'] ) ) );
	$ready();
	$GLOBALS['on_activate'] = static function ( $file ) {
		update_option( 'active_plugins', array( $file ) );
		throw new Error( 'Call to undefined function' );
	};
	$r = $F::apply( 'vault-install' );
	same( 'a fatal error in it', array( false, array(), 0 ), array( $r['ok'], get_option( 'active_plugins' ), GuardNgin_Vault::state( 'trial' ) ) );
	$ready();
	$GLOBALS['refuse'] = GuardNgin_Vault::OPTION;
	$r                 = $F::apply( 'vault-install' );
	unset( $GLOBALS['refuse'] );
	same( 'no note in the database: not switched on', array( false, array() ), array( $r['ok'], $GLOBALS['steps'] ) );
	$ready();
	$during                 = null;
	$GLOBALS['on_activate'] = static function () use ( &$during ) {
		$during = GuardNgin_Vault::state( 'trial' );
	};
	$F::apply( 'vault-install' );
	same( 'the note is there before it is switched on', true, $during > time() - 5 );
} );

// What another night can bring is no work for a person: it is only said, for a week.
group( 'vault: the installation did not work, and comes again every night', static function () {
	$start = static function () {
		vault_site();
		vault_release( GuardNgin_Vault_Install::FIRST, false );
		wipe( WP_PLUGIN_DIR . '/form-vault' );
		$GLOBALS['site_options']                                       = array();
		$GLOBALS['options'][ GuardNgin_Runner::RESULTS ]['vault']      = array( 'time' => time(), 'items' => array_values( vault_points( 'here' ) ) );
	};
	// The clock goes on: everything that is remembered gets older.
	$sleep = static function ( $hours ) {
		$off = get_option( GuardNgin_Fixes::OFF );
		foreach ( array( 'time', 'until', 'first' ) as $key ) {
			empty( $off['vault-install'][ $key ] ) || $off['vault-install'][ $key ] -= $hours * HOUR_IN_SECONDS;
		}
		update_option( GuardNgin_Fixes::OFF, $off );
		$log = GuardNgin_Fixes::log();
		foreach ( $log as $n => $l ) {
			$log[ $n ]['time'] -= $hours * HOUR_IN_SECONDS;
		}
		update_option( GuardNgin_Fixes::LOG, $log );
		// A round has ended in between.
		$GLOBALS['options'][ GuardNgin_Runner::HISTORY ] = array( array( 'time' => time(), 'problems' => array(), 'new' => array(), 'solved' => array(), 'log' => $log ? end( $log )['key'] : '' ) );
	};
	$is    = static function () {
		$p = GuardNgin_Fixes::judge( vault_points( 'here' )['vault'] );
		return array( $p['status'], preg_match( '~^GuardNgin tried this on \d{4}-\d\d-\d\d, and it did not work: .+\. It tries again every night\. ~', $p['detail'] ), GuardNgin_Fixes::failed( 'vault-install' ) );
	};
	$start();
	GuardNgin_Fixes::next();
	same( 'the first night: the signature is missing', array( 1, 1 ), array( count( GuardNgin_Fixes::log() ), preg_match( '~its signature is missing~', GuardNgin_Fixes::log()[0]['message'] ) ) );
	same( 'the point stays one that GuardNgin does by itself, and says why it waits', array( 'fix', 1, null ), $is() );
	$html = GuardNgin_Board::things( GuardNgin_Runner::results(), false );
	same( 'so it is nothing to do on the dashboard', array( array( 'vault' ), array(), array() ), array( array_column( $html['own'], 'id' ), array_column( $html['wait'], 'key' ), array_column( $html['now'], 'key' ) ) );
	$sleep( 3 );
	same( 'not again in the same night', array( null, 1 ), array( GuardNgin_Fixes::next(), count( GuardNgin_Fixes::log() ) ) );
	for ( $night = 2; $night <= 7; $night++ ) {
		$sleep( 2 === $night ? 21 : 24 );
		GuardNgin_Fixes::next();
		same( "night $night: tried again, and still nothing to do", array( $night, 'fix', 1, null ), array_merge( array( count( GuardNgin_Fixes::log() ) ), $is() ) );
	}
	same( 'one line in History for all of them', 1, count( GuardNgin_Events::all() ) );
	$sleep( 25 );
	GuardNgin_Fixes::next();
	$p = GuardNgin_Fixes::judge( vault_points( 'here' )['vault'] );
	same( 'after a week a person reads it, with a button', array( 8, 'ask', 'vault-install', 1 ), array( count( GuardNgin_Fixes::log() ), $p['status'], $p['fix'], preg_match( '~^GuardNgin tried to fix this on .+ It did not work: ~', $p['detail'] ) ) );
	same( 'and it is tried again after some days', true, GuardNgin_Fixes::off( 'vault-install' )['until'] > time() + 5 * DAY_IN_SECONDS );

	// 1.4.0 has tried it, and waited for six days. The same note after the update.
	$start();
	GuardNgin_Fixes::next();
	$old = static function ( $change = array() ) {
		$off = get_option( GuardNgin_Fixes::OFF );
		unset( $off['vault-install']['first'] );
		$off['vault-install'] = array_merge( $off['vault-install'], array( 'until' => $off['vault-install']['time'] + 6 * DAY_IN_SECONDS ), $change );
		update_option( GuardNgin_Fixes::OFF, $off );
	};
	$old();
	same( 'a try of 1.4.0: nothing to do for a person either', array( 'fix', 1, null ), $is() );
	$sleep( 24 );
	GuardNgin_Fixes::next();
	same( 'a try of 1.4.0: the next night comes again', array( 2, 'fix', 1, null ), array_merge( array( count( GuardNgin_Fixes::log() ) ), $is() ) );
	same( 'a try of 1.4.0: it counts for the week', true, get_option( GuardNgin_Fixes::OFF )['vault-install']['first'] < time() - 23 * HOUR_IN_SECONDS );
	foreach ( array( 'only a person may do it again' => array( 'until' => 0 ), 'a person took it back' => array( 'why' => 'undone', 'until' => 0 ) ) as $what => $change ) {
		$old( $change );
		$sleep( 24 );
		same( "a try of 1.4.0, $what: that stays", array( 'ask', null, 2 ), array( $is()[0], GuardNgin_Fixes::next(), count( GuardNgin_Fixes::log() ) ) );
	}
	$start();
	GuardNgin_Fixes::next();
	$old( array( 'until' => 0 ) );
	$sleep( 200 );
	GuardNgin_Fixes::apply( 'vault-install', 'ada' );
	same( 'a try of 1.4.0, only a person may do it again: with the click its week begins', array( 'fix', 1, true ), array( $is()[0], $is()[1], get_option( GuardNgin_Fixes::OFF )['vault-install']['first'] > time() - 60 ) );

	$start();
	GuardNgin_Fixes::next();
	$sleep( 24 );
	vault_ours();
	GuardNgin_Fixes::next();
	same( 'it works in the second night', array( array( 'form-vault/form-vault.php' ), null ), array( get_option( 'active_plugins' ), GuardNgin_Fixes::off( 'vault-install' ) ) );

	// PHP was killed in the download: then only what was written before it is there.
	$start();
	$inner             = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args = array() ) use ( $inner, &$then ) {
		$then = strpos( $url, '.sig' ) ? array( get_option( GuardNgin_Fixes::OFF ), GuardNgin_Fixes::log() ) : $then;
		return $inner( $url, $args );
	};
	GuardNgin_Fixes::next();
	update_option( GuardNgin_Fixes::OFF, $then[0] );
	update_option( GuardNgin_Fixes::LOG, $then[1] );
	same( 'PHP was killed in the download: the same', array( 'PHP stopped during this fix.', 'fix', 1, null ), array_merge( array( $then[1][0]['message'] ), $is() ) );
	$start();
	vault_ours();
	$GLOBALS['on_activate'] = static function () use ( &$then ) {
		$then = get_option( GuardNgin_Fixes::OFF )['vault-install'];
	};
	GuardNgin_Fixes::apply( 'vault-install', 'automatic' );
	same( 'while it is switched on, PHP can die because of Form Vault: only a person tries that again', array( 'failed', 0, true ), array( $then['why'], $then['until'], empty( $then['first'] ) ) );

	// No night changes these.
	foreach ( array(
		'the wrong rights'              => static function () {
			$GLOBALS['method'] = 'ftpext';
		},
		'a signature that is not ours'  => static function () {
			vault_release(); // It has one, but GuardNgin has another key.
		},
	) as $what => $do ) {
		$start();
		$do();
		GuardNgin_Fixes::next();
		same( "$what: a person reads it at once", 'ask', $is()[0] );
	}
} );

group( 'vault: a download that PHP did not survive', static function () {
	vault_site();
	vault_release();
	$old  = array( 'form-vault-aB3dE6.tmp', 'form-vault-aB3dE6-1.tmp' );
	$keep = array( 'form-vault-2.2.0-aB3dE6.tmp', 'form-vault-aB3dE6.zip', 'my-form-vault-aB3dE6.tmp', 'form-vault-new123.tmp' );
	$lay  = static function () use ( $old, $keep ) {
		foreach ( array_merge( $old, $keep ) as $name ) {
			touch( ABSPATH . $name, time() - ( 'form-vault-new123.tmp' === $name ? 23 : 25 ) * HOUR_IN_SECONDS );
		}
	};
	$left = static function () use ( $old, $keep ) {
		return array_values( array_filter( array_merge( $old, $keep ), static function ( $name ) {
			return file_exists( ABSPATH . $name );
		} ) );
	};
	$lay();
	vault_points( 'here' );
	same( 'own files of yesterday go with the next check, nothing else does', $keep, $left() );
	$lay();
	unlink( Vault_Test::get() );
	same( 'and before the next download', $keep, $left() );
	array_map( 'unlink', array_map( static function ( $name ) {
		return ABSPATH . $name;
	}, $keep ) );
} );

group( 'vault: the points in the same request', static function () {
	// The functions of Form Vault stay in the memory after it was switched off.
	$here = static function () {
		return GuardNgin_Check_Vault::here()[0];
	};
	$new = static function () {
		vault_site();
		vault_ours();
	};
	$new();
	same( 'before', 'fix', $here()['status'] );
	$r = GuardNgin_Fixes::apply( 'vault-install' );
	same( 'installed', array( true, 'Form Vault keeps the enquiries. In 30 days: 12' ), array( $r['ok'], $here()['title'] ) );
	$n = count( $GLOBALS['asked'] );
	$r = GuardNgin_Vault_Install::install();
	same( 'a second time: nothing to do', array( true, 'Form Vault is on already.', array( 'on' ), $n ), array( $r['ok'], $r['message'], $GLOBALS['steps'], count( $GLOBALS['asked'] ) ) );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'Undo', 'Form Vault is switched off', $here()['title'] );
	same( 'and on again', array( true, 'ok', true ), array( GuardNgin_Vault_Install::install()['ok'], $here()['status'], GuardNgin_Vault_Link::there() ) );
	$new();
	$GLOBALS['broken_page'] = array( 'p=7' => 'code' );
	GuardNgin_Vault_Install::install();
	same( 'the page breaks', array( 'fix', 0 ), array( $here()['status'], GuardNgin_Vault::state( 'seen' ) ) );
	$new();
	update_option( 'active_plugins', array( 'form-vault/form-vault.php' ) );
	vault_request();
	GuardNgin_Vault::keep( array( 'trial' => time() - 10 ) );
	same( 'a trial that is not over in another request: nobody decided anything', array( 'ok', 0 ), array( $here()['status'], GuardNgin_Vault::state( 'seen' ) ) );
	GuardNgin_Vault::keep( array( 'trial' => time() - 200 ) );
	GuardNgin_Vault::init();
	same( 'a trial that broke off', array( 'fix', 0 ), array( $here()['status'], GuardNgin_Vault::state( 'seen' ) ) );
} );

group( 'vault: files', static function () {
	vault_site();
	vault_release();
	$put = static function () {
		return vault_call( 'Vault_Test', 'put' );
	};
	mkdir( WP_PLUGIN_DIR . '/form-vault' );
	file_put_contents( WP_PLUGIN_DIR . '/form-vault/other.php', 'x' );
	same( 'the folder of a stranger is not touched', array( 'There is a folder form-vault from another plugin.', array(), true ), array( $put(), $GLOBALS['steps'], is_file( WP_PLUGIN_DIR . '/form-vault/other.php' ) ) );
	wipe( WP_PLUGIN_DIR . '/form-vault' );
	$GLOBALS['unpack'] = 'dead';
	try {
		$put();
	} catch ( Exception $e ) {
		$GLOBALS['steps'][] = $e->getMessage();
	}
	same( 'PHP dies while it unpacks: half a folder, nothing is on, GuardNgin tries again', array( array( 'unpack', 'PHP was killed' ), true, array(), 'fix' ), array( $GLOBALS['steps'], is_dir( WP_PLUGIN_DIR . '/form-vault' ), get_option( 'active_plugins', array() ), vault_points( 'here' )['vault']['status'] ) );
	$GLOBALS['unpack'] = '';
	same( 'the next try repairs it', array( '', true ), array( $put(), is_file( WP_PLUGIN_DIR . '/form-vault/form-vault.php' ) ) );
	wipe( WP_PLUGIN_DIR . '/form-vault' );
	$GLOBALS['steps']  = array();
	$GLOBALS['method'] = 'ftpext';
	same( 'no right to write', array( 1, array() ), array( preg_match( '~may not write~', $put() ), $GLOBALS['steps'] ) );
	$GLOBALS['method'] = 'direct';
	vault_release( GuardNgin_Vault_Install::FIRST, false );
	same( 'without a signature nothing is unpacked', array( 1, array() ), array( preg_match( '~signature is missing~', $put() ), $GLOBALS['steps'] ) );
} );

group( 'vault: could not look', static function () {
	vault_site();
	vault_files( 'form-vault' );
	$main = WP_PLUGIN_DIR . '/form-vault/form-vault.php';
	foreach ( array( WP_PLUGIN_DIR => 0333, dirname( $main ) => 0, $main => 0 ) as $path => $rights ) {
		$was = fileperms( $path ) & 0777;
		chmod( $path, $rights );
		if ( ! is_readable( $path ) ) { // Not for root: he may read everything.
			$GLOBALS['wpdb']->run( "UPDATE wp_posts SET post_status = 'trash' WHERE ID = 7" );
			same( 'no form, so no word: ' . basename( $path ), array(), vault_points( 'here' ) );
			$GLOBALS['wpdb']->run( "UPDATE wp_posts SET post_status = 'publish' WHERE ID = 7" );
			GuardNgin_Vault::keep( array( 'seen' => 0 ) );
			$p = vault_points( 'here' )['vault'];
			$r = GuardNgin_Vault_Install::install();
			same( 'no right to read ' . basename( $path ), array( 'ask', 'Form Vault does not run, and GuardNgin could not look for it', '', false, array() ), array( $p['status'], $p['title'], $p['fix'], $r['ok'], $GLOBALS['steps'] ) );
			same( 'not running, so Undo has nothing to do: ' . basename( $path ), true, GuardNgin_Vault_Install::undo()['ok'] );
			update_option( 'active_plugins', array( 'form-vault/form-vault.php' ) );
			vault_request();
			same( 'it runs, and Undo cannot switch it off: ' . basename( $path ), array( 'ok' => false, 'message' => 'Form Vault is still on, and GuardNgin could not look for it. Switch it off under Plugins.' ), GuardNgin_Vault_Install::undo() );
			update_option( 'active_plugins', array() );
			vault_request();
		}
		chmod( $path, $was );
	}
	vault_files( 'divi-form-vault' );
	chmod( WP_PLUGIN_DIR . '/divi-form-vault', 0 );
	same( 'one is found, and a second folder is shut', array( 'form-vault/form-vault.php', false ), array_values( array_intersect_key( GuardNgin_Vault_Install::find(), array( 'file' => 1, 'blind' => 1 ) ) ) );
	chmod( WP_PLUGIN_DIR . '/divi-form-vault', 0755 );
	wipe( WP_PLUGIN_DIR . '/form-vault' );
	wipe( WP_PLUGIN_DIR . '/divi-form-vault' );
	mkdir( WP_PLUGIN_DIR . '/shut', 0 );
	same( 'the folder of another plugin is shut: nobody needs to look into it', array( 'file' => '', 'on' => false, 'blind' => false ), GuardNgin_Vault_Install::find() );
	rmdir( WP_PLUGIN_DIR . '/shut' );
	vault_site( false );
	same( 'the rights are back, and there is no form', array( false, array() ), array( GuardNgin_Vault_Install::find()['blind'], vault_points( 'here' ) ) );
	wipe( WP_PLUGIN_DIR . '/form-vault' );
} );

group( 'vault: a copy that is only half there', static function () {
	$F    = 'Vault_Fixes';
	$all  = array_keys( vault_pack() );
	sort( $all );
	$new  = static function ( $only = array( 'form-vault.php' ), $record = array() ) {
		vault_site();
		vault_release();
		vault_ours( $only, $record );
	};
	$is   = static function () {
		$p = GuardNgin_Fixes::judge( vault_points( 'here' )['vault'] );
		return array( $p['status'], $p['title'], $p['fix'] );
	};
	$rec  = static function ( $key ) {
		return get_site_option( GuardNgin_Vault_Install::FILES )[ $key ];
	};
	$half = array( 'ask', 'Form Vault could not be installed: 7 tries did not work', 'vault-install' );
	$tidy = array( 'fix', 'Nobody keeps a copy of the enquiries', 'vault-install' );

	$new();
	same( 'only the main file, off: GuardNgin repairs it', $tidy, $is() );
	$r = Vault_Test::install();
	same( 'fetched again, the whole folder is new, then it is on', array( true, array( 'unpack', 'on' ), $all, array( 'form-vault/form-vault.php' ), 1, 0 ), array( $r['ok'], $GLOBALS['steps'], vault_folder(), get_option( 'active_plugins' ), $rec( 'done' ), $rec( 'bad' ) ) );
	$new( array( 'readme.txt' ) );
	same( 'the main file is the one that is missing', array( $tidy, true, $all ), array( $is(), Vault_Test::install()['ok'], vault_folder() ) );
	$new();
	file_put_contents( WP_PLUGIN_DIR . '/form-vault/includes/class-a.php', 'cut' );
	file_put_contents( WP_PLUGIN_DIR . '/form-vault/readme.txt', vault_pack()['readme.txt'] );
	same( 'the last file was cut in the middle', array( $tidy, true, vault_pack()['includes/class-a.php'] ), array( $is(), Vault_Test::install()['ok'], file_get_contents( WP_PLUGIN_DIR . '/form-vault/includes/class-a.php' ) ) );
	$new( array_keys( vault_pack() ) );
	same( 'PHP died after the last file, before that was written down: nothing is fetched', array( $tidy, true, array( 'on' ), 1, 0 ), array( $is(), Vault_Test::install()['ok'], $GLOBALS['steps'], $rec( 'done' ), $rec( 'bad' ) ) );
	$new();
	file_put_contents( WP_PLUGIN_DIR . '/form-vault/error_log', 'PHP Fatal error' );
	same( 'an error log of PHP between them is nobody\'s file', array( $tidy, true ), array( $is(), Vault_Test::install()['ok'] ) );
	$new( array( 'form-vault.php' ), array( 'before' => array( 'old.php' => 3 ) ) );
	file_put_contents( WP_PLUGIN_DIR . '/form-vault/old.php', 'old' );
	same( 'a file of an earlier try is ours, too', array( $tidy, true, $all ), array( $is(), Vault_Test::install()['ok'], vault_folder() ) );

	$new();
	file_put_contents( WP_PLUGIN_DIR . '/form-vault/mine.php', 'x' );
	symlink( '/nowhere', WP_PLUGIN_DIR . '/form-vault/link' );
	$p = $is();
	$n = count( $GLOBALS['asked'] );
	$r = Vault_Test::install();
	same( 'files of somebody else in it: hands off, and a person reads it', array( array( 'ask', 'Form Vault is only half there, and other files are in its folder', '' ), false, array(), array( 'form-vault.php', 'link', 'mine.php' ), $n ), array( $p, $r['ok'], $GLOBALS['steps'], vault_folder(), count( $GLOBALS['asked'] ) ) );
	same( 'the same in the step that unpacks', array( 'There is a folder form-vault from another plugin.', array() ), array( vault_call( 'Vault_Test', 'put' ), $GLOBALS['steps'] ) );
	unlink( WP_PLUGIN_DIR . '/form-vault/link' );

	$new();
	$GLOBALS['unpack'] = 'early';
	$r                 = get_site_option( GuardNgin_Vault_Install::FILES );
	unset( $r['files']['readme.txt'] );
	$r['files']['old.php'] = 3;
	update_site_option( GuardNgin_Vault_Install::FILES, $r );
	file_put_contents( WP_PLUGIN_DIR . '/form-vault/old.php', 'old' );
	try {
		Vault_Test::install();
	} catch ( Exception $e ) {
		$GLOBALS['unpack'] = '';
	}
	same( 'killed while the files of the last try were still there: they are still ours', array( $tidy, true, $all ), array( $is(), Vault_Test::install()['ok'], vault_folder() ) );
	$new();
	$GLOBALS['unpack'] = 'lost';
	$r                 = Vault_Test::install();
	same( 'a file is missing, and WordPress does not say it: not switched on', array( false, 'WordPress could not unpack Form Vault. Often the disk is full.', array( 'unpack' ), 0 ), array( $r['ok'], $r['message'], $GLOBALS['steps'], $rec( 'done' ) ) );
	$new();
	vault_release( GuardNgin_Vault_Install::FIRST, false );
	Vault_Test::install();
	same( 'the download did not work: this is a try of this night, too', array( 2, true, array( 'form-vault.php' ) ), array( $rec( 'bad' ), $rec( 'time' ) > time() - 5, vault_folder() ) );
	$new( array( 'form-vault.php' ), array( 'before' => array( 'old.php' => 3 ) ) );
	$GLOBALS['broken_page'] = array( 'p=7' => 'code' );
	Vault_Test::install();
	same( 'all files came, but a page breaks: the files are done', array( 1, array(), array() ), array( $rec( 'done' ), $rec( 'before' ), get_option( 'active_plugins' ) ) );

	// Every try is killed after the first file. As in WordPress the fix is written down before it starts, and stays failed.
	$new();
	wipe( WP_PLUGIN_DIR . '/form-vault' );
	$GLOBALS['site_options'] = array();
	$GLOBALS['unpack']       = 'half';
	$night                   = static function () use ( $is, $F ) {
		$p = $is();
		if ( 'fix' !== $p[0] ) {
			return $p[1];
		}
		$F::write( $F::line( 'vault-install', 'automatic' ) );
		$F::stop( 'vault-install', 'failed', 'PHP stopped during this fix.' );
		try {
			Vault_Test::install();
		} catch ( Exception $e ) {
			return $e->getMessage();
		}
		return 'installed';
	};
	$later = static function () {
		$r = get_site_option( GuardNgin_Vault_Install::FILES );
		update_site_option( GuardNgin_Vault_Install::FILES, array( 'time' => $r['time'] - 86400 ) + $r );
	};
	same( 'the first night', array( 'PHP was killed', 1, array( 'form-vault.php' ), array() ), array( $night(), $rec( 'bad' ), vault_folder(), get_option( 'active_plugins', array() ) ) );
	same( 'the same night again: not a second time', array( 'Nobody keeps a copy of the enquiries', 1, 1 ), array( $night(), $rec( 'bad' ), count( $GLOBALS['steps'] ) ) );
	$later();
	same( 'the second night', array( 'PHP was killed', 2 ), array( $night(), $rec( 'bad' ) ) );
	foreach ( range( 3, 7 ) as $n ) {
		$later();
		same( "night $n", array( 'PHP was killed', $n ), array( $night(), $rec( 'bad' ) ) );
	}
	$later();
	same( 'after a week it is for the team', array( $half[1], $half, 7 ), array( $night(), $is(), count( $GLOBALS['steps'] ) ) );
	$later();
	same( 'and it stays like that', array( $half[1], 7, 7 ), array( $night(), $rec( 'bad' ), count( $GLOBALS['steps'] ) ) );
	$GLOBALS['unpack'] = '';
	same( 'the button still works', array( true, $all, 0 ), array( Vault_Test::install()['ok'], vault_folder(), $rec( 'bad' ) ) );

	vault_site();
	vault_release();
	wipe( WP_PLUGIN_DIR . '/form-vault' );
	$GLOBALS['site_options'] = array();
	$GLOBALS['unpack']       = 'none';
	same( 'no file at all, and WordPress gives no reason', 'WordPress could not unpack Form Vault. Often the disk is full.', Vault_Test::install()['message'] );
	for ( $n = 2; $n <= 7; $n++ ) {
		$later();
		$night();
	}
	$later();
	same( 'these tries count, too', array( $half, 7, false ), array( $is(), $rec( 'bad' ), file_exists( WP_PLUGIN_DIR . '/form-vault' ) ) );

	$new( array( 'form-vault.php' ), array( 'time' => time() - 86400 ) );
	$F::stop( 'vault-install', 'undone' );
	same( 'a person took it back: not again', array( 'ask', 1 ), array( $is()[0], preg_match( '~Somebody took this fix back~', GuardNgin_Fixes::judge( vault_points( 'here' )['vault'] )['detail'] ) ) );

	vault_site();
	vault_release( GuardNgin_Vault_Install::FIRST, true, array( 'other/x.php' => 'x' ) );
	wipe( WP_PLUGIN_DIR . '/form-vault' );
	same( 'a zip with something outside its folder', array( 'Form Vault was not installed: its zip cannot be read. Nothing changed on this website.', array(), array() ), array( vault_call( 'Vault_Test', 'put' ), $GLOBALS['steps'], glob( ABSPATH . 'download-*.tmp' ) ) );
	vault_site();
	vault_release();
	$GLOBALS['unpack'] = 'full';
	same( 'the disk is full: half a folder, no path of the server', array( 'WordPress could not unpack Form Vault: Could not copy file. class-a.php.', array( 'form-vault.php' ), array() ), array( Vault_Test::install()['message'], vault_folder(), glob( ABSPATH . 'download-*.tmp' ) ) );
	same( 'and nothing is on', array( array(), $tidy ), array( get_option( 'active_plugins', array() ), $is() ) );
} );

group( 'vault: each website of a network decides for itself', static function () {
	$site = static function ( $options = array(), $file = GuardNgin_Vault_Install::FIRST ) {
		vault_site();
		vault_ours();
		file_put_contents( WP_PLUGIN_DIR . '/form-vault/form-vault.php', vault_pack( $file )['form-vault.php'] );
		$GLOBALS['options'] = $options + $GLOBALS['options'];
		$p                  = vault_points( 'here' )['vault'];
		return array( $p['status'], $p['title'], GuardNgin_Vault::state( 'seen' ) );
	};
	$off = array( 'info', 'Form Vault is switched off: nobody keeps a copy of the enquiries', 1 );
	$new = array( 'fix', 'Nobody keeps a copy of the enquiries', 0 );
	same( 'GuardNgin put the files there for another website, and it was never on here', $new, $site() );
	same( 'it was on here before GuardNgin looked, and somebody switched it off', $off, $site( array( 'dfv_version' => '2.2.0' ) ) );
	same( 'GuardNgin itself switched it on here, and off again because a page broke', $new, $site( array( 'dfv_version' => '2.2.0', GuardNgin_Vault::OPTION => array( 'mine' => 1 ) ) ) );
	same( 'it updated itself since', $new, $site( array(), '2.4.0' ) );
	same( 'an older one is the one of a person', $off, $site( array(), '2.2.0' ) );
	vault_site();
	vault_files();
	$GLOBALS['site_options'] = array();
	same( 'a copy that is not ours is not switched on by itself, on no website', 'info', vault_points( 'here' )['vault']['status'] );
	vault_site();
	vault_ours();
	wipe( WP_PLUGIN_DIR . '/form-vault' );
	vault_files( 'divi-form-vault' );
	same( 'ours was deleted, and another copy is there: that one is not ours', 'info', vault_points( 'here' )['vault']['status'] );
	wipe( WP_PLUGIN_DIR . '/divi-form-vault' );
	$GLOBALS['options'] = array( 'dfv_version' => '2.2.0' );
	same( 'it was on here, and somebody deleted it', array( 'info', 'Form Vault was deleted: nobody keeps a copy of the enquiries' ), array_values( array_intersect_key( vault_points( 'here' )['vault'], array( 'status' => 1, 'title' => 1 ) ) ) );
	vault_site();
	vault_ours();
	GuardNgin_Fixes::apply( 'vault-install', 'automatic' );
	same( 'what GuardNgin does is written down for this website', 1, GuardNgin_Vault::state( 'mine' ) );
} );

group( 'vault: no folder of the server in a message', static function () {
	$Q = 'GuardNgin_Text';
	foreach ( array(
		'Failed opening required \'/home/client/public_html/wp-content/plugins/form-vault/includes/class-a.php\' (include_path=\'.:/usr/share/pear\')' => 'Failed opening required \'class-a.php\' (include_path=\'.:pear\')',
		'called in /home/client/x/y.php on line 5 and defined in /home/client/x/z.php:7' => 'called in y.php on line 5 and defined in z.php:7',
		'File(/home/a/b.php) is not within the allowed path(s): (/home/c/d:/tmp/e)' => 'File(b.php) is not within the allowed path(s): (d:e)',
		'Could not open D:\\inetpub\\site\\wp-content\\x.php.' => 'Could not open x.php.',
		'Could not copy file. ' . ABSPATH . 'wp-content/plugins/form-vault/lib/a.php' => 'Could not copy file. a.php',
		'cURL error 28: https://example.com/a/b.zip timed out, and/or http://example.com/c/d' => 'cURL error 28: https://example.com/a/b.zip timed out, and/or http://example.com/c/d',
		'It needs PHP 8.' => 'It needs PHP 8.',
	) as $text => $want ) {
		same( substr( $text, 0, 40 ), $want, $Q::short( $text ) );
	}
	$code = "define( 'ABSPATH', '/srv/my site/' ); define( 'WP_CONTENT_DIR', '/srv/the files/wp-content' ); require " . var_export( GUARDNGIN_DIR . 'includes/class-guardngin-text.php', true ) . "; echo GuardNgin_Text::short( 'No /srv/my site/wp-admin/a.php, no /srv/the files/wp-content/plugins/b.php.' );";
	same( 'folders with a space in their name', 'No a.php, no b.php.', shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) ) );

	$bad = static function () {
		throw new Error( 'Failed opening required \'' . WP_PLUGIN_DIR . '/form-vault/includes/class-a.php\'' );
	};
	vault_site();
	vault_ours();
	$GLOBALS['on_activate'] = $bad;
	$r                      = GuardNgin_Fixes::apply( 'vault-install', 'automatic' );
	same( 'the answer', 'Form Vault was switched off again, and the website is as before. It stopped with an error: Failed opening required \'class-a.php\'.', $r['message'] );
	vault_site();
	vault_ours();
	$GLOBALS['unpack']      = '';
	$GLOBALS['on_activate'] = static function () {
		return new WP_Error( 'x', 'The plugin file ' . WP_PLUGIN_DIR . '/form-vault/form-vault.php is broken.' );
	};
	GuardNgin_Fixes::apply( 'vault-install' );
	$all = json_encode( array( $GLOBALS['options'], $GLOBALS['site_options'] ), JSON_UNESCAPED_SLASHES );
	same( 'nowhere in the options: fix log, History, reasons', array( 1, 0 ), array( preg_match( '~The plugin file form-vault\.php is broken~', $all ), substr_count( $all, rtrim( ABSPATH, '/' ) ) ) );

	// Every message of PHP or WordPress goes through short(), or never leaves the place where it is read.
	$raw = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( GUARDNGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $f ) {
		foreach ( file( $f->getPathname() ) as $line ) {
			if ( preg_match( '~getMessage\(\)|get_error_message\(\)~', $line ) && ! preg_match( '~Text::short\(|(?:Quiet|self)::log\(~', $line ) ) {
				$raw[] = basename( $f->getPathname() ) . ': ' . trim( $line );
			}
		}
	}
	sort( $raw );
	same( 'only the email log, which keeps a word of its own, and a text of GuardNgin', array( "class-guardngin-maillog.php: self::add( 'failed', \$error->get_error_data(), \$error->get_error_message() );", /* lane gentle: only looked at */ "class-guardngin-pace.php: self::answered( GuardNgin_Htaccess::now() - \$from, is_wp_error( \$r ) && self::is_cut( \$r->get_error_message() ) );", /* lane sender: only compared */ "class-guardngin-sender.php: if ( '' === \$mine || ! is_wp_error( \$error ) || ! self::handed( \$error->get_error_message() ) ) {", /* lane round-dies: words() takes out the folders, see test-stops.php */ "class-guardngin-stops.php: self::died( \$place, self::words( 'Uncaught ' . get_class( \$e ) . ': ' . \$e->getMessage(), \$e->getFile(), \$e->getLine() ) );", 'class-guardngin-vault-install.php: return $zip->get_error_message();' ), $raw );
} );

group( 'vault: PHP was killed while Form Vault moved old enquiries', static function () {
	vault_site();
	vault_files( 'form-vault', true );
	$GLOBALS['fv']['import'] = array( 'found' => 500, 'running' => true, 'moved' => 200 ) + $GLOBALS['fv']['import'];
	GuardNgin_Vault::keep( array( 'import' => 1 ) );
	$line = array( 'fix' => 'vault-import', 'ok' => false, 'message' => 'PHP stopped during this fix.', 'old' => null, 'new' => null, 'time' => time(), 'by' => 'ann', 'undone' => 0, 'key' => 'k' );
	update_option( GuardNgin_Fixes::LOG, array( $line ) );
	update_option( 'dfv_import.lock', time() - 60 );
	$say = 'Not finished yet. It goes on by itself in about 5 minutes.';
	same( 'the lock of Form Vault is still there', array( $say, 'It goes on by itself in about 5 minutes. Nothing is deleted.' ), array( GuardNgin_Fixes::unfinished( $line ), vault_points( 'old' )['vault-old']['detail'] ) );
	update_option( 'dfv_import.lock', time() - 400 );
	same( 'the lock is over', 'Not finished yet. It goes on by itself in a few minutes.', GuardNgin_Fixes::unfinished( $line ) );
	same( 'another fix', '', GuardNgin_Fixes::unfinished( array( 'fix' => 'vault-install' ) + $line ) );
	same( 'the end was written', '', GuardNgin_Fixes::unfinished( array( 'new' => array() ) + $line ) );
	GuardNgin_Vault::keep( array( 'import' => 0 ) );
	same( 'nothing goes on any more', '', GuardNgin_Fixes::unfinished( $line ) );
	$p = vault_points( 'old' )['vault-old'];
	same( 'somebody started it in Form Vault, perhaps a second time: no word that something is missing', array( 'ask', 'The import of old enquiries is not finished: 200 of 500', 'vault-import', 1 ), array( $p['status'], $p['title'], $p['fix'], preg_match( '~^Somebody started it in Form Vault\. When it is not the first time, nothing is missing\. They are ~', $p['detail'] ) ) );
} );

group( 'vault: PHP dies before the look at the pages', static function () {
	vault_site();
	update_option( 'active_plugins', array( 'a/a.php', 'form-vault/form-vault.php', 'guardngin/guardngin.php' ) );
	GuardNgin_Vault::keep( array( 'trial' => time() - 60 ) );
	GuardNgin_Vault::init();
	same( 'a visitor meanwhile changes nothing', 3, count( get_option( 'active_plugins' ) ) );
	GuardNgin_Vault::keep( array( 'trial' => time() - 200 ) );
	GuardNgin_Vault::init();
	same( 'later the next visit switches it off', array( array( 'a/a.php', 'guardngin/guardngin.php' ), 0 ), array( get_option( 'active_plugins' ), GuardNgin_Vault::state( 'trial' ) ) );
	same( 'History has it', 'vault', GuardNgin_Events::all()[0]['id'] );
	vault_site();
	update_option( 'active_plugins', array( 1 => 'guardngin/guardngin.php' ) );
	GuardNgin_Vault::keep( array( 'trial' => time() - 200 ) );
	GuardNgin_Vault::init();
	same( 'PHP died before it was switched on: nothing to switch off, nothing to say', array( array( 1 => 'guardngin/guardngin.php' ), 0, array() ), array( get_option( 'active_plugins' ), GuardNgin_Vault::state( 'trial' ), GuardNgin_Events::all() ) );
} );

group( 'vault: saved, but the email failed', static function () {
	vault_site();
	$V    = 'GuardNgin_Vault';
	$F    = 'GuardNgin_Fixes';
	$to   = static function ( $address ) {
		return array( 'to' => $address, 'subject' => 'x' );
	};
	$bad  = static function ( $address ) use ( $V, $to ) {
		$V::failed( new WP_Error( 'wp_mail_failed', 'no', $to( $address ) ) );
	};
	$divi = static function ( $mail, $spam = 0 ) use ( $V, $to, $bad ) {
		if ( null !== $mail ) {
			$mail ? $V::sent( $to( 'client@example.com' ) ) : $bad( array( 'client@example.com' ) );
		}
		$V::captured( 31, array( 'source' => 'divi', 'page_id' => 7, 'is_spam' => $spam, 'fields' => array( 'name' => 'Ann Example', 'email' => 'ann@example.com' ) ) );
	};
	$GLOBALS['posts'][7]['post_content'] = '[et_pb_section][et_pb_contact_form title="x" email="client@example.com"]';
	$cf7  = static function ( $mark ) use ( $V ) {
		$V::captured( 32, array( 'is_spam' => 0, 'fields' => array( '_mail' => $mark ) ) );
	};
	$divi( true );
	$divi( null );
	$cf7( 'sent' );
	$cf7( 'stopped' );
	$divi( false, 1 );
	same( 'nothing to tell', array( 0, array() ), array( $V::unsent()['n'], vault_points( 'unsent' ) ) );
	same( 'the one that went out gets the mark, the others get none', array( array( 31 ), array() ), array( $GLOBALS['fv']['sent'], $GLOBALS['fv']['marked'] ) );
	$bad( array( 'Ann <ANN@example.com>' ) );
	$divi( true );
	same( 'only the copy to the visitor was refused', array( 0, array( 31, 31 ), array() ), array( $V::unsent()['n'], $GLOBALS['fv']['sent'], $GLOBALS['fv']['marked'] ) );
	$V::sent( $to( 'ann@example.com' ) );
	$divi( null );
	$bad( 'ann@example.com' );
	$divi( null );
	same( 'nobody knows about the email of the client: no mark at all', array( 0, 2, array() ), array( $V::unsent()['n'], count( $GLOBALS['fv']['sent'] ), $GLOBALS['fv']['marked'] ) );
	$V::sent( $to( 'ann@example.com' ) );
	$divi( false );
	$divi( null );
	same( 'nothing of the visitor is kept', 0, preg_match( '~Ann|ann@|client@~', json_encode( array( $GLOBALS['options'], vault_points( 'unsent' ) ) ) ) );
	same( 'one failed. The next enquiry in the same request starts from the beginning', 1, $V::unsent()['n'] );
	same( 'the client got nothing, the visitor got his copy: Form Vault gets the mark, too', array( array( 31 ), 2 ), array( $GLOBALS['fv']['marked'], count( $GLOBALS['fv']['sent'] ) ) );
	$V::captured( 33, array( 'is_spam' => 0, 'fields' => array() ) );
	same( 'nothing is left for the next enquiry', 1, count( $GLOBALS['fv']['marked'] ) );
	$cf7( 'failed' );
	$cf7( 'unknown' );
	$p = vault_points( 'unsent' )['vault-unsent'];
	same( 'the point: how many, urgent. Not the one where nobody knows it', array( 'ask', 'Enquiries that were saved, but nobody got the email: 2', true ), array( $p['status'], $p['title'], in_array( 'vault-unsent', GuardNgin_Events::URGENT, true ) ) );
	$F::apply( 'vault-told' );
	same( 'the client has them: the point goes', array(), vault_points( 'unsent' ) );
	$cf7( 'failed' );
	same( 'a new one counts from 1', 1, $V::unsent()['n'] );
	$F::undo( $F::log()[0]['key'] );
	same( 'undo: all of them, also the new one', array( 3, 1 ), array( $V::unsent()['n'], $V::unsent()['maybe'] ) );
	// The addresses as Post SMTP gives them, two in one email, and an email without an address.
	$post = new class() {
		public function getEmail() {
			return 'client@example.com';
		}
	};
	$n = static function () {
		return count( $GLOBALS['fv']['marked'] );
	};
	foreach ( array( 'as objects' => array( $post ), 'one of two is the visitor' => 'ann@example.com, client@example.com', 'without an address' => '' ) as $name => $address ) {
		$was = $n();
		$bad( $address );
		$divi( null );
		same( "refused, $name", $was + 1, $n() );
	}
	$V::failed( null );
	$was = $n();
	$divi( null );
	same( 'refused, and the plugin says nothing about it', $was + 1, $n() );
	$bad( array( $post ) );
	$V::captured( 34, array( 'is_spam' => 0, 'fields' => array( 'email' => ' Client@example.com' ) ) );
	same( 'as objects, and it is the address of the visitor', $was + 1, $n() );
	$bad( 'client@example.com' );
	$V::captured( 35, array( 'is_spam' => 0, 'fields' => array( 'email' => 'ann@example.com', 'message' => 'I wrote to client@example.com, no answer.' ) ) );
	same( 'the visitor wrote the address of the client in the message', $was + 2, $n() );
} );

group( 'vault: Form Vault counts itself', static function () {
	vault_site();
	$V = 'GuardNgin_Vault';
	vault_files( 'form-vault', true );
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 124, 'first' => 1722736800, 'last' => 1798700000 );
	vault_enquiry( 'divi', 1700000000, 'Ann' ); // Makes its table.
	update_option( $V::UNSENT, '9|1700000000|1700000500' );
	$p = vault_points( 'unsent', 'past' );
	same( 'its number, not the one of GuardNgin', array( 'ask', 'Enquiries that were saved, but nobody got the email: 124' ), array( $p['vault-unsent']['status'], $p['vault-unsent']['title'] ) );
	same( 'no button: it is done in Form Vault', array( '', false, 1 ), array( $p['vault-unsent']['fix'], isset( $p['vault-unsent']['confirm'] ), preg_match( '~Open Form Vault, choose the filter "Not sent by email", answer the people on the list, and press "Done" there\.~', $p['vault-unsent']['detail'] ) ) );
	same( 'the first and the last', 1, preg_match( '~^Since 4 Aug 2024, \d\d:\d\d, the last one \d+ \w+ 2026~', $p['vault-unsent']['detail'] ) );
	$GLOBALS['fv']['status']['unsent']['open'] = 0;
	same( 'done there: the point goes, the count of GuardNgin does not bring it back', array(), vault_points( 'unsent' ) );
	$GLOBALS['fv']['status'] = array( 'healthy' => false ) + $GLOBALS['fv']['status'];
	$V::failed( null );
	$V::captured( 5, array( 'is_spam' => 0, 'fields' => array() ) );
	same( 'its table is gone: GuardNgin counts', 'Enquiries that were saved, but nobody got the email: 1', vault_points( 'unsent' )['vault-unsent']['title'] );

	// The past: 3 not sent. Two of them are in Form Vault, one is only in the plugin from before.
	vault_site();
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 2, 'first' => 1700000000, 'last' => 1700005000 );
	$db = $GLOBALS['wpdb'];
	vault_log();
	$db->run( "CREATE TABLE wp_dfv_submissions ( id INTEGER PRIMARY KEY, source TEXT DEFAULT 'legacy', is_spam INTEGER DEFAULT 0, submitted_at TEXT, fields TEXT DEFAULT '{\"email\":\"ann@example.com\"}' )" );
	foreach ( array( 1700000000, 1700005000, 1700009000 ) as $n => $t ) {
		$at = gmdate( 'Y-m-d H:i:s', $t );
		$db->run( 'INSERT INTO wp_easywpsmtp_debug_events ( event_type, created_at ) VALUES ( 0, ? )', array( $at ) );
		$n < 2 ? $db->run( 'INSERT INTO wp_dfv_submissions ( submitted_at ) VALUES ( ? )', array( $at ) ) : $db->run( "INSERT INTO wp_posts ( post_type, post_date, post_date_gmt ) VALUES ( 'divi_cf_db', ?, ? )", array( $at, $at ) );
	}
	$p = vault_points( 'unsent', 'past' );
	same( 'the past: only what is not in Form Vault, so nothing is counted twice', array( 'Enquiries that were saved, but nobody got the email: 2', 'ask', '1 enquiry of 15 November 2023 was saved but not sent by email', 'vault-past-told' ), array( $p['vault-unsent']['title'], $p['vault-past']['status'], $p['vault-past']['title'], $p['vault-past']['fix'] ) );
	$db->run( 'INSERT INTO wp_dfv_submissions ( submitted_at ) VALUES ( ? )', array( gmdate( 'Y-m-d H:i:s', 1700009000 ) ) );
	$V::init();
	same( 'compared first, then counted: the number is right in the same check', array( 'past', 'unsent' ), array_values( array_intersect( GuardNgin_Check_Vault::steps(), array( 'past', 'unsent' ) ) ) );
	do_action( 'form_vault_import_complete' );
	$p = vault_points( 'past' )['vault-past'];
	same( 'all are in Form Vault: only one point says "now"', array( 'ok', 'The enquiries from 14 November 2023 to 15 November 2023 were compared with the record of failed emails', array( 1700000000, 1700005000, 1700009000 ) ), array( $p['status'], $p['title'], end( $GLOBALS['fv']['marked'] ) ) );
} );

group( 'vault: the past', static function () {
	vault_site();
	$GLOBALS['zone'] = 'Asia/Kuala_Lumpur';
	$db              = $GLOBALS['wpdb'];
	vault_pages( 8 * HOUR_IN_SECONDS );
	vault_log();
	$utc = static function ( $t ) {
		return gmdate( 'Y-m-d H:i:s', $t );
	};
	$old = static function ( $t, $status = 'publish', $gmt = true ) use ( $db, $utc ) {
		$db->run( "INSERT INTO wp_posts ( post_type, post_status, post_date, post_date_gmt ) VALUES ( 'divi_cf_db', ?, ?, ? )", array( $status, $utc( $t + 8 * 3600 ), $gmt ? $utc( $t ) : '0000-00-00 00:00:00' ) );
		$db->run( "INSERT INTO wp_postmeta ( post_id, meta_key, meta_value ) VALUES ( ( SELECT MAX( ID ) FROM wp_posts ), 'sb_divi_cfd', ? )", array( serialize( array( 'data' => json_encode( array( array( 'label' => 'Name', 'value' => "Person $t" ) ) ) ) ) ) );
	};
	$bad = static function ( $t, $type = 0 ) use ( $db, $utc ) {
		$db->run( "INSERT INTO wp_easywpsmtp_debug_events ( content, event_type, created_at ) VALUES ( 'secret@example.com', ?, ? )", array( $type, $utc( $t ) ) );
	};
	$first = strtotime( '2024-08-04 02:00:00 UTC' );
	for ( $i = 0; $i < 124; $i++ ) {
		$t = $first + $i * 6 * DAY_IN_SECONDS;
		$bad( $t - 2 );
		$old( $t, 'publish', (bool) ( $i % 2 ) );
		$i % 5 && $old( $t ); // Saved twice in the same second.
	}
	$old( $first + 100 * 3600 ); // Its email went out.
	$bad( $first + 200 * 3600 ); // An email that was no enquiry.
	$old( $first + 300 * 3600 );
	$bad( $first + 300 * 3600, 1 ); // Only a note for debugging.
	$old( $first + 400 * 3600, 'trash' );
	$bad( $first + 400 * 3600 );
	$p = vault_points( 'past' )['vault-past'];
	same( 'the mail plugin is deleted, its table is there: each enquiry once', array( 'ask', '124 enquiries since 4 August 2024 were saved but not sent by email', 'vault-past-told' ), array( $p['status'], $p['title'], $p['fix'] ) );
	same( 'none of them is in Form Vault, so it gets no seconds yet', array(), $GLOBALS['fv']['marked'] );
	same( 'GuardNgin keeps the seconds until they are moved', array( 124, $first ), array( count( get_option( GuardNgin_Vault_Work::PAST )['times'] ), get_option( GuardNgin_Vault_Work::PAST )['times'][0] ) );
	same( 'nothing of anybody in it', false, strpos( json_encode( array( $GLOBALS['options'], $p ) ), 'secret' ) );
	// lane 155: GuardNgin_Mail_Why reads the reasons (its words) every time, that is not the search.
	$search    = '~^(?!SHOW COLUMNS)(?!.*SUBSTR\( content, 1, 2000 \)).*(?:debug_events|divi_cf_db)~s';
	$asks      = (bool) preg_grep( $search, $db->asked );
	$db->asked = array();
	same( 'it looks back once', array( true, $p['title'], array() ), array( $asks, vault_points( 'past' )['vault-past']['title'], preg_grep( $search, $db->asked ) ) );
	$db->run( 'DROP TABLE wp_easywpsmtp_debug_events' );
	update_option( GuardNgin_Vault_Work::PAST, array( 'marked' => array() ) + get_option( GuardNgin_Vault_Work::PAST ) );
	same( 'again after an import, and somebody deleted the table: the number stays', $p['title'], vault_points( 'past' )['vault-past']['title'] );
	same( 'and they are still not in Form Vault', array( 124, 1 ), array( get_option( GuardNgin_Vault_Work::PAST )['out'], get_option( GuardNgin_Vault_Work::PAST )['log'] ) );
	GuardNgin_Fixes::apply( 'vault-past-told' );
	$q = vault_points( 'past' )['vault-past'];
	same( 'the client has them', array( 'info', $p['title'] ), array( $q['status'], $q['title'] ) );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'undo', 'ask', vault_points( 'past' )['vault-past']['status'] );
} );

group( 'vault: the past, after the import and with several plugins', static function () {
	vault_site();
	$GLOBALS['zone'] = 'Asia/Kuala_Lumpur';
	$db              = $GLOBALS['wpdb'];
	vault_pages( 8 * HOUR_IN_SECONDS );
	$t               = strtotime( '2025-03-01 00:00:00 UTC' );
	$z               = 8 * 3600;
	vault_log();
	$db->run( "CREATE TABLE wp_post_smtp_logs ( id INTEGER PRIMARY KEY, success TEXT, original_to TEXT DEFAULT 'client@example.com', to_header TEXT, time INTEGER )" );
	$db->run( "CREATE TABLE wp_fsmpt_email_logs ( id INTEGER PRIMARY KEY, status TEXT, `to` TEXT DEFAULT 'a:1:{i:0;a:1:{s:5:\"email\";s:18:\"client@example.com\";}}', created_at TEXT )" );
	$db->run( "UPDATE wp_posts SET post_content = '[et_pb_contact_form email=\"client@example.com\"]' WHERE ID = 7" );
	vault_form();
	$db->run( 'CREATE TABLE wp_db7_forms ( form_id INTEGER PRIMARY KEY, form_value TEXT, form_date TEXT )' );
	$db->run( "CREATE TABLE wp_dfv_submissions ( id INTEGER PRIMARY KEY, source TEXT DEFAULT 'legacy', is_spam INTEGER DEFAULT 0, submitted_at TEXT, fields TEXT DEFAULT '{\"email\":\"ann@example.com\"}' )" );
	$utc  = static function ( $x ) {
		return gmdate( 'Y-m-d H:i:s', $x );
	};
	$lead = static function ( $x, $fields = '{"email":"ann@example.com"}', $spam = 0 ) use ( $db, $utc, $t ) {
		$db->run( 'INSERT INTO wp_dfv_submissions ( submitted_at, fields, is_spam ) VALUES ( ?, ?, ? )', array( $utc( $t + $x ), $fields, $spam ) );
	};
	$easy = static function ( $x ) use ( $db, $utc, $t ) {
		$db->run( 'INSERT INTO wp_easywpsmtp_debug_events ( event_type, created_at ) VALUES ( 0, ? )', array( $utc( $t + $x ) ) );
	};
	$cfdb = static function ( $x ) use ( $db, $utc, $t, $z ) {
		$db->run( 'INSERT INTO wp_db7_forms ( form_value, form_date ) VALUES ( ?, ? )', array( serialize( array( 'cfdb7_status' => 'unread', 'your-email' => 'ann@example.com' ) ), $utc( $t + $x + $z ) ) );
	};
	// Moved from the old plugin with both copies. The old posts are still there. Two enquiries within a minute.
	foreach ( array( 0, 60 ) as $s ) {
		$easy( $s - 1 );
		$lead( $s );
		$lead( $s );
		$db->run( "INSERT INTO wp_posts ( post_type, post_date, post_date_gmt ) VALUES ( 'divi_cf_db', ?, ? )", array( $utc( $t + $s + $z ), $utc( $t + $s ) ) );
	}
	// Post SMTP: its time has the time zone in it.
	$db->run( "INSERT INTO wp_post_smtp_logs ( success, time ) VALUES ( 'Could not authenticate', ? ), ( '1', ? )", array( $t + 10000 + $z, $t + 20000 + $z ) );
	$lead( 10001 );
	$lead( 20001 );
	// FluentSMTP and CFDB7: both in the time of the website. Flamingo saved the same one a little later.
	$db->run( "INSERT INTO wp_fsmpt_email_logs ( status, created_at ) VALUES ( 'failed', ? ), ( 'failed', ? ), ( 'sent', ? )", array( $utc( $t + 30010 + $z ), $utc( $t + 30012 + $z ), $utc( $t + 40000 + $z ) ) ); // The copy to the visitor failed, too.
	$cfdb( 30000 );
	$cfdb( 40000 );
	$db->run( "INSERT INTO wp_posts ( post_type, post_date, post_date_gmt ) VALUES ( 'flamingo_inbound', ?, ? )", array( $utc( $t + 30008 + $z ), $utc( $t + 30008 ) ) );
	$db->run( "INSERT INTO wp_postmeta ( post_id, meta_key, meta_value ) VALUES ( ( SELECT MAX( ID ) FROM wp_posts ), '_field_your-email', 'ann@example.com' )" );
	// Contact Form 7 through Form Vault says it itself. CFDB7 has this one too, and the mail plugin wrote it down.
	$lead( 50000, '{"email":"ann@example.com","_mail":"failed"}' );
	$cfdb( 49995 );
	$easy( 49999 );
	$lead( 60000, '{"email":"ann@example.com","_mail":"sent"}' );
	$cfdb( 60002 );
	$easy( 60010 );
	$lead( 70000, '{"email":"ann@example.com"}', 1 );
	$easy( 70000 );
	$r = GuardNgin_Vault_Work::past();
	same( 'the times of the ones that were not sent. Not the one that Form Vault knows, and not the one that it does not have: another enquiry of that second would get the mark', array( 0, 60, 10001 ), array_map( static function ( $x ) use ( $t ) {
		return $x - $t;
	}, vault_marked() ) );
	same( 'how many, first, last', array( 5, $t, $t + 50000 ), array( $r['n'], $r['first'], $r['last'] ) );
	delete_option( GuardNgin_Vault_Work::PAST );
	$db->sick = 'wp_dfv_submissions WHERE';
	try {
		GuardNgin_Vault_Work::past();
		$told = 'no error';
	} catch ( RuntimeException $e ) {
		$told = $e->getMessage();
	}
	same( 'the database does not answer: that is not "none"', array( 'The database did not answer a question about old emails.', false ), array( $told, get_option( GuardNgin_Vault_Work::PAST ) ) );
} );

group( 'vault: the past, which enquiry belongs to which email', static function () {
	$t   = 1700000000;
	$log = static function ( $lines, $table = 'easywpsmtp_debug_events' ) use ( $t ) {
		$GLOBALS['wpdb']->run( "UPDATE wp_posts SET post_content = '[et_pb_contact_form email=\"client@example.com\"]' WHERE ID = 7" );
		$GLOBALS['wpdb']->run( "CREATE TABLE IF NOT EXISTS wp_$table ( id INTEGER PRIMARY KEY, event_type INTEGER, success TEXT, status TEXT, created_at TEXT, time INTEGER, initiator TEXT DEFAULT '" . vault_code( 'divi' ) . "', original_to TEXT DEFAULT 'client@example.com', to_header TEXT, `to` TEXT DEFAULT '\"client@example.com\"' )" );
		foreach ( $lines as $id => $l ) {
			list( $at, $what ) = (array) $l + array( 0, 0 );
			$GLOBALS['wpdb']->run( "INSERT INTO wp_$table ( id, event_type, success, status, created_at, time ) VALUES ( ?, ?, ?, ?, ?, ? )", array( $id, $what, $what, $what, gmdate( 'Y-m-d H:i:s', $t + $at ), $t + $at ) );
		}
	};
	$leads = static function ( $times ) use ( $t ) {
		$GLOBALS['wpdb']->run( "CREATE TABLE IF NOT EXISTS wp_dfv_submissions ( id INTEGER PRIMARY KEY, source TEXT DEFAULT 'divi', is_spam INTEGER DEFAULT 0, submitted_at TEXT, fields TEXT DEFAULT '{\"email\":\"ann@example.com\"}' )" );
		foreach ( $times as $x ) {
			$GLOBALS['wpdb']->run( 'INSERT INTO wp_dfv_submissions ( submitted_at ) VALUES ( ? )', array( gmdate( 'Y-m-d H:i:s', $t + $x ) ) );
		}
	};
	$less = static function ( $list ) use ( $t ) {
		return array_map( static function ( $x ) use ( $t ) {
			return is_array( $x ) ? array( $x[0] - $t, $x[1] - $t ) : $x - $t;
		}, $list );
	};
	vault_site();
	$log( array( 1 => 30, 2 => 1000, 3 => 5001 ) );
	$leads( array( 0, 31, 960, 1060, 5000, 5001 ) );
	$r = GuardNgin_Vault_Work::past();
	same( 'proven: one second apart. The one of 40 seconds later goes to the nearest one, and one line for two people to both', array( array( 31 ), 3, $t + 960, $t + 5001 ), array( $less( vault_marked() ), $r['maybe'], $r['maybe_first'], $r['maybe_last'] ) );

	// What the record covers: line 2 is only a note for debugging. The lines 4 to 6 were deleted. Line 11 stands alone.
	$lines = array( 1 => 0, 2 => array( 500, 1 ), 3 => 5000, 7 => 9000, 8 => 9500, 11 => 20000 );
	$core  = static function ( $lines ) use ( $log ) {
		$log( $lines );
		$GLOBALS['wpdb']->run( 'UPDATE wp_easywpsmtp_debug_events SET initiator = ?', array( vault_code( 'core' ) ) );
	};
	vault_site();
	$core( $lines );
	$leads( array( 100, 501 ) );
	GuardNgin_Vault_Work::past();
	same( 'a record of failures never says that one was sent', array(), $GLOBALS['fv']['sent'] );
	same( 'the plugin is gone: from the first line to the last one, without the gaps', array( array( 0, 5000 ), array( 9000, 9500 ) ), $less( $GLOBALS['fv']['checked'] ) );
	vault_site();
	$ago = time() - $t - 5 * DAY_IN_SECONDS;
	$core( array( 11 => $ago ) + $lines );
	update_option( 'active_plugins', array( 'easy-wp-smtp/easy-wp-smtp.php' ) );
	GuardNgin_Vault_Work::past();
	$c = $GLOBALS['fv']['checked'];
	same( 'it is active: the last part goes on until now, but not into an enquiry of this moment', array( 3, $ago, true ), array( count( $c ), $c[2][0] - $t, $c[2][1] > time() - 100 && $c[2][1] < time() - 80 ) );
	vault_site();
	$core( $lines );
	update_option( 'active_plugins', array( 'wp-mail-smtp/wp_mail_smtp.php' ) );
	GuardNgin_Vault_Work::past();
	same( 'another one is active today: this record has ended', array( array( 0, 5000 ), array( 9000, 9500 ) ), $less( $GLOBALS['fv']['checked'] ) );
	vault_site();
	$log( array() );
	update_option( 'active_plugins', array( 'easy-wp-smtp/easy-wp-smtp.php' ) );
	GuardNgin_Vault_Work::past();
	same( 'an empty record covers nothing', array(), $GLOBALS['fv']['checked'] );

	// More lines than one question brings: 20010, every 100 seconds. All are read, in pieces.
	$many = static function ( $table, $rest ) use ( $t ) {
		$GLOBALS['wpdb']->run( "INSERT INTO wp_$table WITH RECURSIVE c( n ) AS ( SELECT 0 UNION ALL SELECT n + 1 FROM c WHERE n < 20009 ) SELECT n + 1, $rest FROM c" );
	};
	foreach ( array( 'in one request' => null, 'one piece in each request' => 0 ) as $how => $soft ) {
		vault_site();
		$log( array( 1 => 0, 2 => 2000900 ) );
		$leads( array() );
		$many( 'dfv_submissions', "'divi', 0, datetime( $t + n * 100, 'unixepoch' ), '{\"email\":\"x\"}'" );
		$job   = new GuardNgin_Job();
		$stops = 0;
		do {
			GuardNgin_Job::clock( $soft );
			$r = GuardNgin_Vault_Work::past( $job );
		} while ( null === $r && ++$stops );
		GuardNgin_Job::clock( null );
		same( "$how: every enquiry once", array( 2, 20008, 0, 0, array( array( 0, 2000900 ) ), null === $soft ), array( $r['n'], $r['clean'], $r['before'] + $r['other'], $r['maybe'], $less( $GLOBALS['fv']['checked'] ), 0 === $stops ) );
	}

	// Records that also say what went out.
	foreach ( array( 'post_smtp_logs' => array( '1', 'Could not authenticate' ), 'fsmpt_email_logs' => array( 'sent', 'failed' ) ) as $table => $w ) {
		vault_site();
		// 0: sent. 30: no line. 1000: refused, but the visitor got his copy. 1030: no line. 2000: another email, 40 seconds later.
		$log( array( 1 => array( 1, $w[0] ), 2 => array( 999, $w[1] ), 3 => array( 1001, $w[0] ), 4 => array( 2040, $w[0] ) ), $table );
		$GLOBALS['wpdb']->run( "UPDATE wp_$table SET original_to = 'ann@example.com', `to` = 'ann@example.com' WHERE id = 3" );
		$leads( array( 0, 30, 1000, 1030, 2000 ) );
		GuardNgin_Vault_Work::past();
		same( "$table: sent, not sent, compared", array( array( array( 0 ) ), array( array( 1000 ) ), array( array( 1, 2040 ) ) ), array( array_map( $less, $GLOBALS['fv']['sent'] ), array_map( $less, $GLOBALS['fv']['marked'] ), $less( $GLOBALS['fv']['checked'] ) ) );
		// The marks are in the table now. A line that belongs to one of them does not go to its neighbour.
		$GLOBALS['fv']['writes'] = true;
		GuardNgin_Vault::again();
		GuardNgin_Vault_Work::past();
		GuardNgin_Vault::again();
		$GLOBALS['fv'] = array( 'sent' => array(), 'marked' => array() ) + $GLOBALS['fv'];
		$r             = GuardNgin_Vault_Work::past();
		same( "$table: again, with the marks", array( array(), array(), 1 ), array( $GLOBALS['fv']['sent'], array_map( $less, $GLOBALS['fv']['marked'] ), $r['n'] ) );
	}
} );

group( 'vault: the past, again', static function () {
	$past = static function () {
		vault_site();
		vault_log();
		$GLOBALS['wpdb']->run( "INSERT INTO wp_easywpsmtp_debug_events ( id, event_type, created_at ) VALUES ( 1, 0, '2025-01-01 00:00:00' ), ( 2, 0, '2025-02-01 00:00:00' ), ( 5, 0, '2025-03-01 00:00:00' ), ( 6, 0, '2025-04-01 00:00:00' )" );
	};
	$runs = static function () {
		vault_points( 'past' );
		vault_points( 'past' );
		return count( $GLOBALS['fv']['checked'] ) / 2; // Two periods.
	};
	$past();
	same( 'once', 1, $runs() );
	$GLOBALS['fv']['import']['moved'] = 7;
	same( 'more was moved with the button of Form Vault: once more', 2, $runs() );
	GuardNgin_Vault::init();
	do_action( 'form_vault_import_complete' );
	same( 'Form Vault says that all are there: once more', 3, $runs() );
	update_option( GuardNgin_Vault_Work::PAST, array( 'marked' => array( 'form_vault_mark_unsent' ) ) + get_option( GuardNgin_Vault_Work::PAST ) );
	same( 'an update of Form Vault brought more functions: once more', 4, $runs() );
	do_action( 'form_vault_import_complete' );
	$GLOBALS['fv']['status']['healthy'] = false;
	same( 'not while the table of Form Vault is missing', 4, $runs() );
	$GLOBALS['fv']['status']['healthy'] = true;
	same( 'but when it is back', 5, $runs() );

	// Form Vault forgets all periods when an import brings old enquiries. The mark is in its table, and the old plugin is still there.
	$past();
	GuardNgin_Vault::init();
	$GLOBALS['fv']['writes'] = true;
	$db = $GLOBALS['wpdb'];
	$db->run( "CREATE TABLE wp_dfv_submissions ( id INTEGER PRIMARY KEY, source TEXT DEFAULT 'legacy', is_spam INTEGER DEFAULT 0, submitted_at TEXT, fields TEXT DEFAULT '{\"email\":\"ann@example.com\"}' )" );
	$db->run( "INSERT INTO wp_dfv_submissions ( submitted_at ) VALUES ( '2025-01-01 00:00:01' )" );
	foreach ( array( 1, 2 ) as $copy ) {
		$db->run( "INSERT INTO wp_posts ( post_type, post_date, post_date_gmt ) VALUES ( 'divi_cf_db', '2025-02-01 00:00:01', '2025-02-01 00:00:01' )" );
		$db->run( "INSERT INTO wp_postmeta ( post_id, meta_key, meta_value ) VALUES ( ( SELECT MAX( ID ) FROM wp_posts ), 'sb_divi_cfd', ? )", array( serialize( array( 'data' => '[{"label":"Email","value":"ann@example.com"}]' ) ) ) );
	}
	$first = GuardNgin_Vault_Work::past();
	$was   = $GLOBALS['fv']['checked'];
	$db->run( "INSERT INTO wp_dfv_submissions ( submitted_at ) VALUES ( '2025-02-01 00:00:01' ), ( '2025-02-01 00:00:01' )" );
	$GLOBALS['fv']['checked'] = array();
	do_action( 'form_vault_import_complete' );
	$again = GuardNgin_Vault_Work::past();
	$marks = (int) $db->get_var( "SELECT COUNT(*) FROM wp_dfv_submissions WHERE fields LIKE '%failed%'" );
	same( 'marked, then an import: all periods again, not only the new part', array( 2, $was ), array( count( $was ), $GLOBALS['fv']['checked'] ) );
	same( 'and nothing is counted twice', array( 2, 2, $first['first'], $first['last'] ), array( $first['n'], $again['n'], $again['first'], $again['last'] ) );
	$db->run( "UPDATE wp_dfv_submissions SET fields = '{}'" );
	$db->run( "DELETE FROM wp_posts" );
	$db->run( "DELETE FROM wp_dfv_submissions WHERE submitted_at > '2025-01-15'" );
	do_action( 'form_vault_import_complete' );
	update_option( GuardNgin_Vault_Work::PAST, array( 'out' => 1 ) + get_option( GuardNgin_Vault_Work::PAST ) );
	$less = GuardNgin_Vault_Work::past();
	same( 'some were deleted since: what was found stays found', array( 2, $first['first'], $first['last'], 0 ), array( $less['n'], $less['first'], $less['last'], $less['out'] ) );
	same( 'the old ones are in Form Vault now', array( 1, 0, 2 ), array( $first['out'], $again['out'], $marks ) );
} );

group( 'vault: the past, when the old enquiries and the old plugin were deleted', static function () {
	$old = 'sb_divi_contact_form_db/sb_divi_contact_form_db.php';
	foreach ( array( 'Form Vault counts' => true, 'GuardNgin counts' => false ) as $who => $counts ) {
		vault_site();
		GuardNgin_Vault::init();
		$db = $GLOBALS['wpdb'];
		vault_log();
		$db->run( "CREATE TABLE wp_dfv_submissions ( id INTEGER PRIMARY KEY, source TEXT DEFAULT 'legacy', is_spam INTEGER DEFAULT 0, submitted_at TEXT, fields TEXT DEFAULT '{\"email\":\"ann@example.com\"}' )" );
		for ( $i = 0; $i < 20; $i++ ) {
			$t = 1700000000 + $i * DAY_IN_SECONDS;
			foreach ( array( $t, 7 === $i ? $t + 1 : $t ) as $x ) { // Saved twice, one pair a second apart.
				$at = gmdate( 'Y-m-d H:i:s', $x );
				$db->run( 'INSERT INTO wp_dfv_submissions ( submitted_at ) VALUES ( ? )', array( $at ) );
				$db->run( "INSERT INTO wp_posts ( post_type, post_date, post_date_gmt ) VALUES ( 'divi_cf_db', ?, ? )", array( $at, $at ) );
			}
			if ( $i > 4 ) { // The email to the client failed, and the copy to the visitor.
				$db->run( 'INSERT INTO wp_easywpsmtp_debug_events ( event_type, created_at ) VALUES ( 0, ? ), ( 0, ? )', array( gmdate( 'Y-m-d H:i:s', $t - 4 ), gmdate( 'Y-m-d H:i:s', $t - 2 ) ) );
			}
		}
		update_option( 'active_plugins', array( 'form-vault/form-vault.php', $old ) );
		$import = array( 'done' => true, 'complete' => true, 'moved' => 40, 'left' => 0 );
		$GLOBALS['fv']['import'] = array( 'found' => 40 ) + $import + $GLOBALS['fv']['import'];
		if ( $counts ) {
			$GLOBALS['fv']['status']['unsent'] = array( 'open' => 15, 'first' => 1700432000, 'last' => 1701641600 );
		}
		$look = static function () {
			$GLOBALS['fv'] = array( 'marked' => array(), 'checked' => array() ) + $GLOBALS['fv'];
			$p             = vault_points( 'past', 'unsent', 'old' );
			$r             = get_option( GuardNgin_Vault_Work::PAST );
			unset( $p['vault-old'] );
			return array( array_column( $p, 'title', 'id' ), $r['n'], $r['first'], $r['last'], $r['out'], $GLOBALS['fv']['marked'], $GLOBALS['fv']['checked'] );
		};
		$before = $look();
		same( "$who: each one once", array( 15, 1700432000, 1701641600, 0 ), array_slice( $before, 1, 4 ) );
		$db->run( "DELETE FROM wp_posts WHERE post_type = 'divi_cf_db'" );
		update_option( 'active_plugins', array( 'form-vault/form-vault.php' ) );
		$GLOBALS['fv']['import'] = array( 'found' => 0 ) + $GLOBALS['fv']['import'];
		same( "$who: deleted, the points are the same", $before[0], $look()[0] );
		do_action( 'form_vault_import_complete' );
		same( "$who: compared again, the same", $before, $look() );
		delete_option( GuardNgin_Vault_Work::PAST );
		$GLOBALS['fv']['import'] = array( 'moved' => 0 ) + $GLOBALS['fv']['import'];
		same( "$who: GuardNgin comes only after that, the same", $before, $look() );
		same( "$who: no button to move anything", array(), vault_points( 'old' ) );
	}
	GuardNgin_Vault::keep( array( 'old' => $old ) );
	same( 'Undo of the move says that the old plugin was deleted', array( 'ok' => false, 'message' => 'The plugin "Divi Contact Form DB" could not be switched on: It was deleted.' ), GuardNgin_Vault_Work::undo( array( 'fix' => 'vault-import' ) ) );
} );

group( 'vault: the past, two people are never one', static function () {
	$t    = 1700000000;
	$look = static function ( $rows, $bad ) use ( $t ) {
		vault_site();
		foreach ( $rows as $r ) {
			vault_enquiry( $r[0], $t + $r[1], ...array_slice( $r, 2 ) );
		}
		$bad = array_map( static function ( $x ) use ( $t ) {
			return $t + $x;
		}, $bad );
		vault_refused( ...$bad );
		$r = GuardNgin_Vault_Work::past();
		return array( $r['n'], $r['out'] );
	};
	foreach ( array( 'old' => 'in the old plugin', 'legacy' => 'moved into Form Vault' ) as $by => $where ) {
		$out = 'old' === $by ? 1 : 0;
		same( "$where: saved twice in the same second", array( 1, $out ), $look( array( array( $by, 0, 'Ann' ), array( $by, 0, 'Ann' ) ), array( 0, 0 ) ) );
		same( "$where: saved twice, 2 seconds between them", array( 1, $out ), $look( array( array( $by, 0, 'Ann' ), array( $by, 2, 'Ann' ) ), array( 0, 2 ) ) );
		same( "$where: the same person again after 3 seconds", array( 2, 2 * $out ), $look( array( array( $by, 0, 'Ann' ), array( $by, 3, 'Ann' ) ), array( 0, 3 ) ) );
		same( "$where: two people in the same second", array( 2, 2 * $out ), $look( array( array( $by, 0, 'Ann' ), array( $by, 0, 'Bob' ) ), array( 0, 0 ) ) );
		same( "$where: two people, 1 second between them", array( 2, 2 * $out ), $look( array( array( $by, 0, 'Ann' ), array( $by, 1, 'Bob' ) ), array( 0, 0 ) ) );
		same( "$where: each of them saved twice", array( 2, 2 * $out ), $look( array( array( $by, 0, 'Ann' ), array( $by, 0, 'Bob' ), array( $by, 1, 'Ann' ), array( $by, 1, 'Bob' ) ), array( 0, 1 ) ) );
		same( "$where: the same person, another text", array( 2, 2 * $out ), $look( array( array( $by, 0, 'Ann', 'Hello' ), array( $by, 1, 'Ann', 'A second question' ) ), array( 0, 1 ) ) );
	}
	same( 'only the old plugin saves twice: two enquiries of Form Vault are two', array( 2, 0 ), $look( array( array( 'divi', 0, 'Ann' ), array( 'divi', 1, 'Ann' ) ), array( 0, 1 ) ) );
	same( 'moved, and the old plugin still has them: each person once', array( 2, 0 ), $look( array( array( 'legacy', 0, 'Ann' ), array( 'legacy', 0, 'Ann' ), array( 'legacy', 1, 'Bob' ), array( 'old', 0, 'Ann' ), array( 'old', 0, 'Ann' ), array( 'old', 1, 'Bob' ) ), array( 0, 1 ) ) );
	same( 'one of two people in the same second was moved', array( 2, 1 ), $look( array( array( 'legacy', 0, 'Ann' ), array( 'old', 0, 'Ann' ), array( 'old', 0, 'Bob' ) ), array( 0, 0 ) ) );
	same( 'PHP died between the two copies', array( 1, 0 ), $look( array( array( 'legacy', 0, 'Ann' ), array( 'old', 0, 'Ann' ), array( 'old', 0, 'Ann' ) ), array( 0 ) ) );
	same( 'spam in Form Vault is no enquiry, also not in the old plugin', array( 0, 0 ), $look( array( array( 'legacy', 0, 'Ann', 'Hello', array( 'is_spam' => 1 ) ), array( 'old', 0, 'Ann' ) ), array( 0 ) ) );
	same( 'and not when Form Vault saved it itself', array( 0, 0 ), $look( array( array( 'divi', 0, 'Ann', 'Hello', array( 'is_spam' => 1 ) ), array( 'old', 1, 'Ann' ) ), array( 0 ) ) );

	same( 'Form Vault knows that the email of the second copy failed: one person, and nothing to mark', array( array( 1, 0 ), array() ), array( $look( array( array( 'legacy', 0, 'Ann' ), array( 'legacy', 1, 'Ann', 'Hello', array( 'mark' => 'failed' ) ) ), array( 1 ) ), $GLOBALS['fv']['marked'] ) );
	$r = get_option( GuardNgin_Vault_Work::PAST );
	same( 'and the first copy is nobody else', 0, $r['maybe'] + $r['clean'] + $r['before'] + $r['other'] );
	same( 'not known if it went out: only possible, and nothing to mark', array( array( 0, 0 ), array(), 1 ), array( $look( array( array( 'cf7', 0, 'Ann', 'Hello', array( 'mark' => 'unknown' ) ) ), array( 0 ) ), $GLOBALS['fv']['marked'], get_option( GuardNgin_Vault_Work::PAST )['maybe'] ) );
	same( 'Form Vault itself says that it is a second copy', array( 1, 0 ), $look( array( array( 'legacy', 0, 'Ann' ), array( 'legacy', 1, 'Ann', 'Hello.', array( 'add' => array( '_double' => 1 ) ) ) ), array( 0, 1 ) ) );
	same( 'an empty field has a "-" in the old plugin, and Form Vault knows more than it', array( 1, 0 ), $look( array( array( 'divi', 0, 'Ann', 'Hello', array( 'add' => array( 'city' => 'Ipoh' ) ) ), array( 'old', 0, 'Ann' ) ), array( 0, 0 ) ) );
	$rows = array();
	for ( $i = 0; $i < 150; $i++ ) {
		array_push( $rows, array( 'old', $i * 1000, "P$i" ), array( 'old', $i * 1000 + 1, "P$i" ) );
	}
	same( 'many: 150 people, each one saved twice', array( 150, 150 ), $look( $rows, array_merge( array_column( $rows, 1 ), array_column( $rows, 1 ) ) ) );

	// What the old plugin can hold: JSON, with slashes, only the form itself, or something that nobody can read.
	$list = json_encode( array( array( 'label' => 'Name', 'value' => 'Ann' ), array( 'label' => 'Email', 'value' => 'ann@example.com' ), array( 'label' => 'Message', 'value' => 'Hello' ), array( 'label' => 'Phone', 'value' => '-' ) ) );
	foreach ( array(
		'JSON'               => json_encode( array( 'data' => $list ) ),
		'JSON with slashes'  => addslashes( json_encode( array( 'data' => json_decode( $list, true ) ) ) ),
		'only the form'      => serialize( array( 'data' => '', 'post' => array( 'et_pb_contact_name_0' => 'Ann', 'et_pb_contact_email_0' => 'ann@example.com', 'et_pb_contact_message_0' => 'Hello', 'et_pb_contact_email_fields_0' => 'x', '_wpnonce' => 'y' ) ) ),
	) as $name => $raw ) {
		same( "$name: the same person in Form Vault", array( 1, 0 ), $look( array( array( 'divi', 4, 'Ann', 'Hello', array( 'add' => array( 'city' => 'Ipoh' ) ) ), array( 'old', 0, 'Ann', '', array( 'raw' => $raw ) ) ), array( 0, 4 ) ) );
		same( "$name: another person in Form Vault", array( 2, 1 ), $look( array( array( 'divi', 4, 'Bob' ), array( 'old', 0, 'Ann', '', array( 'raw' => $raw ) ) ), array( 0, 4 ) ) );
	}
	same( 'nobody can read it: two copies are still the same', array( 1, 1 ), $look( array( array( 'old', 0, 'Ann', '', array( 'raw' => 'O:8:"stdClass":0:{}' ) ), array( 'old', 1, 'Ann', '', array( 'raw' => 'O:8:"stdClass":0:{}' ) ) ), array( 0, 1 ) ) );
	same( 'there is nothing in it: nobody knows, so they are two', array( 2, 2 ), $look( array( array( 'old', 0, 'Ann', '', array( 'raw' => '' ) ), array( 'old', 1, 'Bob', '', array( 'raw' => '' ) ) ), array( 0, 1 ) ) );
	$look( array( array( 'old', 0, 'Ann', '', array( 'raw' => 'a:1:{s:4:"data";' . serialize( new Vault_Trap() ) . '}' ) ), array( 'old', 0, 'Ann', '', array( 'raw' => '' ) ) ), array( 0 ) );
	same( 'an object in it stays dead', 0, Vault_Trap::$sprung );

	$look( array( array( 'old', 0, 'Ann', 'my secret' ), array( 'old', 0, 'Ann', 'my secret' ) ), array( 0 ) );
	same( 'nothing of a person is kept', 0, preg_match( '~ann|secret~i', json_encode( array( $GLOBALS['options'], vault_points( 'past' ) ) ) ) );
	$look( array( array( 'old', 0, 'Ann' ), array( 'old', 500, 'Bob' ), array( 'divi', 1000, 'Cat' ) ), array( 0 ) );
	same( 'nobody near: their texts are not even read', array(), preg_grep( '~meta_value|SELECT id, fields~', $GLOBALS['wpdb']->asked ) );
	$look( array( array( 'old', 0, 'Ann' ), array( 'old', 0, 'Ann' ) ), array( 0 ) );
	same( 'somebody near: read', 1, count( preg_grep( '~meta_value|SELECT id, fields~', $GLOBALS['wpdb']->asked ) ) );
	delete_option( GuardNgin_Vault_Work::PAST );
	$GLOBALS['wpdb']->sick = 'meta_value';
	try {
		GuardNgin_Vault_Work::past();
		$told = 'no error';
	} catch ( RuntimeException $e ) {
		$told = $e->getMessage();
	}
	same( 'the database does not answer', 'The database did not answer a question about old emails.', $told );
} );

group( 'vault: the past, what the record cannot know', static function () {
	$day   = static function ( $t ) {
		return wp_date( 'j F Y', $t );
	};
	$new   = time() - 27 * DAY_IN_SECONDS;
	$old   = $new - 900 * DAY_IN_SECONDS;
	$site  = static function ( $on = true ) use ( $old ) {
		vault_site();
		$on && update_option( 'active_plugins', array( 'easy-wp-smtp/easy-wp-smtp.php' ) );
		for ( $i = 0; $i < 30; $i++ ) {
			vault_enquiry( 'old', $old + $i * 3600, "Old$i" );
		}
		vault_refused();
	};
	$say   = static function () {
		return array_column( vault_points( 'past' ), 'title', 'id' );
	};
	$start = array( 'vault-unknown' => 'Not known for 30 enquiries from before ' . $day( $new ) . ': the record of emails starts there' );
	$none  = array( 'vault-uncovered' => 'Not known for 30 enquiries: the record of emails does not cover their time' );
	$clean = array( 'vault-past' => 'No failed email found since ' . $day( $new ) );
	$site();
	vault_refused( 'core', $new, $new + 3600 );
	same( 'the record starts years after the last enquiry', $start, $say() );
	same( 'nobody can look at that here, and it is never fine', 'never', vault_points( 'past' )['vault-unknown']['unknown'] );
	vault_enquiry( 'divi', $new + 7200, 'Ann' );
	GuardNgin_Vault::again();
	same( 'and one enquiry inside: two sentences, each with its date', $clean + $start, $say() );
	same( 'the point says how many were compared, and is calm', array( 'ok', 'info', 1 ), array( vault_points( 'past' )['vault-past']['status'], vault_points( 'past' )['vault-unknown']['status'], preg_match( '~^1 enquiry was compared~', vault_points( 'past' )['vault-past']['detail'] ) ) );
	same( 'Form Vault hears only about the time in the record', $new, end( $GLOBALS['fv']['checked'] )[0] );
	$site();
	same( 'an empty record knows nothing', $none, $say() );
	same( 'the same', 'never', vault_points( 'past' )['vault-uncovered']['unknown'] );
	same( 'and nothing is compared', array(), $GLOBALS['fv']['checked'] );
	$site();
	vault_refused( 'core', $new );
	$GLOBALS['wpdb']->run( 'UPDATE wp_easywpsmtp_debug_events SET id = 5000' );
	same( 'one line is left, number 5000', $start, $say() );
	$site( false );
	vault_refused( $new );
	same( 'one line, and its plugin is off: it covers no time', $none, $say() );
	vault_site();
	vault_refused();
	same( 'no enquiries at all: silent', array(), $say() );

	// The plugin keeps only some days, or somebody deleted lines in the middle.
	vault_site();
	vault_refused( 'core', $old, $old + 10 * DAY_IN_SECONDS, $old + 20 * DAY_IN_SECONDS, $old + 30 * DAY_IN_SECONDS );
	$GLOBALS['wpdb']->run( 'UPDATE wp_easywpsmtp_debug_events SET id = id + 100 WHERE id > 2' );
	foreach ( array( 5, 15, 25, 35 ) as $x ) {
		vault_enquiry( 'divi', $old + $x * DAY_IN_SECONDS, "At$x" );
	}
	$p = vault_points( 'past' );
	same( 'lines are missing in the middle, and the record ends', array( 'No failed email found for 2 enquiries', 'Not known for 2 enquiries: the record of emails does not cover their time' ), array( $p['vault-past']['title'], $p['vault-uncovered']['title'] ) );
	same( 'the periods', 1, preg_match( '~' . $day( $old ) . ' to ' . $day( $old + 10 * DAY_IN_SECONDS ) . ', ' . $day( $old + 20 * DAY_IN_SECONDS ) . ' to ' . $day( $old + 30 * DAY_IN_SECONDS ) . '~', $p['vault-past']['detail'] ) );
	vault_site();
	vault_refused( 'core', $old, $old + 60, $old + 20 * DAY_IN_SECONDS, $old + 30 * DAY_IN_SECONDS );
	$GLOBALS['wpdb']->run( 'UPDATE wp_easywpsmtp_debug_events SET id = id + 100 WHERE id > 2' );
	vault_enquiry( 'divi', $old + 25 * DAY_IN_SECONDS, 'Ann' );
	same( 'a period of one day', 1, preg_match( '~covers: ' . $day( $old ) . ', ' . $day( $old + 20 * DAY_IN_SECONDS ) . ' to ~', vault_points( 'past' )['vault-past']['detail'] ) );
	vault_site();
	vault_refused( 'core', $old, $old + 10 * DAY_IN_SECONDS );
	vault_enquiry( 'divi', $old + 5 * DAY_IN_SECONDS, 'Ann' );
	same( 'the record has ended', array( 'vault-past' => 'No failed email found from ' . $day( $old ) . ' to ' . $day( $old + 10 * DAY_IN_SECONDS ) ), $say() );

	// One that failed is no reason to say that all others are clean, and the ones from before stay unknown.
	$site();
	vault_refused( $new );
	vault_enquiry( 'divi', $new + 1, 'Ann' );
	vault_enquiry( 'divi', $new + 7200, 'Bob' );
	same( 'one failed inside the record', array( 'vault-past' => '1 enquiry of ' . $day( $new ) . ' was saved but not sent by email' ) + $start, $say() );
	same( 'one point about it, not two', array( 'vault-past', 'vault-unknown' ), array_column( GuardNgin_Check_Vault::past(), 'id' ) );
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 1, 'first' => $new, 'last' => $new );
	same( 'the same when Form Vault counts', array( 'vault-past' => 'The enquiries since ' . $day( $new ) . ' were compared with the record of failed emails' ) + $start, $say() );

	// More lines than one question brings: 5 real ones, and 20500 newer ones that are no enquiry.
	vault_site();
	for ( $i = 0; $i < 5; $i++ ) {
		vault_refused( $old + $i * 3600 );
		vault_enquiry( 'divi', $old + $i * 3600, "Ann$i" );
	}
	$GLOBALS['wpdb']->run( "INSERT INTO wp_easywpsmtp_debug_events ( initiator, event_type, created_at ) WITH RECURSIVE c( n ) AS ( SELECT 0 UNION ALL SELECT n + 1 FROM c WHERE n < 20499 ) SELECT ?, 0, datetime( $old + 100000 + n * 100, 'unixepoch' ) FROM c", array( vault_code( 'core' ) ) );
	same( 'five old ones before 20500 newer lines', array( 'vault-past' => '5 enquiries since ' . $day( $old ) . ' were saved but not sent by email' ), $say() );
	same( 'no line is left out, so all of the time is compared', array( array( $old, $old + 2149900 ) ), array( array( $GLOBALS['fv']['checked'][0][0], end( $GLOBALS['fv']['checked'] )[1] ) ) );
	$GLOBALS['wpdb']->run( 'DELETE FROM wp_dfv_submissions' );
	$GLOBALS['wpdb']->run( "INSERT INTO wp_dfv_submissions ( source, submitted_at, fields ) WITH RECURSIVE c( n ) AS ( SELECT 0 UNION ALL SELECT n + 1 FROM c WHERE n < 11999 ) SELECT 'divi', datetime( $old + 100000 + n / 4, 'unixepoch' ), '{\"name\":\"Robot\"}' FROM c" );
	delete_option( GuardNgin_Vault_Work::PAST );
	$GLOBALS['fv']['checked'] = array();
	$p = vault_points( 'past' );
	same( 'thousands of robots without a pause: what cannot be compared for sure is not known', array( true, 1 ), array( isset( $p['vault-uncovered'] ), preg_match( '~^Not known for \d+ enquiries: the record of emails does not cover their time$~', $p['vault-uncovered']['title'] ) ) );
	$told = static function ( $time ) {
		foreach ( $GLOBALS['fv']['checked'] as $c ) {
			if ( $time >= $c[0] && $time <= $c[1] ) {
				return true;
			}
		}
		return false;
	};
	$n    = 0;
	for ( $i = 0; $i < 12000; $i++ ) {
		$n += $told( $old + 100000 + intdiv( $i, 4 ) );
	}
	same( 'Form Vault hears nothing about these either', array( get_option( GuardNgin_Vault::PAST )['clean'], true ), array( $n, $n < 12000 ) );

	// Form Vault keeps 100 periods. Each enquiry that is only possible ends one: the oldest time is given up then.
	vault_site();
	for ( $i = 0; $i < 120; $i++ ) {
		vault_enquiry( 'divi', $old + $i * 3600, "Maybe$i" );
		vault_enquiry( 'divi', $old + $i * 3600 + 1800, "Clean$i" );
		vault_refused( 'other', $old + $i * 3600 + 40 );
	}
	vault_refused( 'other', $old + 120 * 3600 );
	$p     = GuardNgin_Vault_Past::look();
	$maybe = 0;
	$clean = array();
	for ( $i = 0; $i < 120; $i++ ) {
		$maybe  += $told( $old + $i * 3600 );
		$clean[] = $told( $old + $i * 3600 + 1800 );
	}
	same( '120 possible ones: Form Vault hears about none of them, and about the newest clean ones', array( 120, 120, 0, false, 95, true ), array( $p['maybe'], $p['clean'], $maybe, $clean[0], count( array_filter( $clean ) ), min( array_slice( $clean, -90 ) ) ) );
	same( 'not too many periods', true, count( $GLOBALS['fv']['checked'] ) <= 100 );
	vault_site();
	$p = array();
	for ( $i = 0; $i < 110; $i++ ) {
		$p[] = $at = $old + ( $i < 10 ? $i * 3600 : 90000 + $i );
		vault_enquiry( 'divi', $at, "Maybe$i" );
		vault_refused( 'other', $at );
	}
	vault_refused( 'other', $old + 99999 );
	GuardNgin_Vault_Past::look();
	same( 'the newest ones second after second: nothing about the old ones either', array( 0, true ), array( count( array_filter( $p, $told ) ), array() !== $GLOBALS['fv']['checked'] ) );

	// The end of a piece: an email that was sent just before its enquiry stays with it.
	vault_site();
	vault_enquiry( 'divi', $old - 5000, 'Ann' );
	vault_log();
	$list = 'WITH RECURSIVE c( n ) AS ( SELECT 0 UNION ALL SELECT n + 1 FROM c WHERE n < 5199 ) SELECT';
	$GLOBALS['wpdb']->run( "INSERT INTO wp_dfv_submissions ( source, submitted_at, fields ) $list 'divi', datetime( $old + n * 200, 'unixepoch' ), '{\"name\":\"' || n || '\"}' FROM c" );
	$GLOBALS['wpdb']->run( "INSERT INTO wp_easywpsmtp_debug_events ( event_type, created_at ) $list 0, datetime( $old + n * 200 - 5, 'unixepoch' ) FROM c" );
	$p = GuardNgin_Vault_Past::look();
	same( 'the end of a piece takes no email away from its enquiry', array( 5200, 0, 0, 1 ), array( $p['n'], $p['maybe'], $p['clean'], $p['before'] ) );
	vault_site();
	vault_enquiry( 'divi', $old, 'Ann' );
	$GLOBALS['wpdb']->run( "INSERT INTO wp_dfv_submissions ( source, submitted_at, fields ) $list 'divi', datetime( $old + 500, 'unixepoch' ), '{\"name\":\"' || n || '\"}' FROM c" );
	vault_enquiry( 'divi', $old + 900, 'Bob' );
	vault_refused( 'other', $old - 600, $old + 1000 );
	$p = GuardNgin_Vault_Past::look();
	same( 'thousands in the same second: it comes to an end, and the others are compared', array( 2, true ), array( $p['clean'], $p['other'] > 0 ) );

	// By its number, when spam came in the same second.
	vault_site();
	vault_enquiry( 'divi', $old, 'Ann' );
	vault_enquiry( 'divi', $old, 'Robot', 'Buy', array( 'is_spam' => 1 ) );
	vault_refused( $old - 1 );
	GuardNgin_Vault_Past::look();
	same( 'the spam beside it gets no mark', array( 1 ), $GLOBALS['fv']['marked'] );

	// Who looked when.
	$look = static function ( $set ) {
		vault_site();
		vault_log();
		$set();
		return GuardNgin_Vault_Past::look();
	};
	$d    = DAY_IN_SECONDS;
	$ago  = time() - 20 * $d;
	$p    = $look( static function () use ( $ago, $d ) {
		update_option( GuardNgin_Vault::UNSENT, '1|' . ( $ago + 15 * $d ) . '|' . ( $ago + 15 * $d ) . '|0' );
		vault_refused( 'other', $ago, $ago + 17 * $d );
		vault_enquiry( 'divi', $ago + 5 * $d, 'Ann' );
		vault_enquiry( 'divi', $ago + 16 * $d, 'Bob' );
	} );
	same( 'the record goes on until GuardNgin itself was there: nothing is missing', array( 1, 1 ), array( $p['open'], $p['clean'] ) );
	$p = $look( static function () use ( $ago, $d ) {
		vault_refused( 'other', $ago, $ago + $d, $ago + 2 * $d, $ago + 3 * $d );
		$GLOBALS['wpdb']->run( "UPDATE wp_easywpsmtp_debug_events SET created_at = '0000-00-00 00:00:00' WHERE id = 3" );
		vault_refused( 'other', $ago + 4 * $d );
	} );
	same( 'a line without a time ends a period', array( array( $ago, $ago + $d ), array( $ago + 3 * $d, $ago + 4 * $d ) ), $p['whole'] );
	$p = $look( static function () use ( $ago, $d ) {
		$GLOBALS['wpdb']->run( 'CREATE TABLE wp_wpmailsmtp_debug_events AS SELECT * FROM wp_easywpsmtp_debug_events WHERE 0' );
		vault_refused( 'other', $ago, $ago + 10 * $d );
		foreach ( array( 3, 5 ) as $n => $x ) {
			$GLOBALS['wpdb']->run( 'INSERT INTO wp_wpmailsmtp_debug_events ( id, event_type, created_at ) VALUES ( ?, 0, ? )', array( $n + 1, gmdate( 'Y-m-d H:i:s', $ago + $x * $d ) ) );
		}
	} );
	same( 'two records of the same time are one period', array( array( $ago, $ago + 10 * $d ) ), $p['whole'] );
	$p = $look( static function () use ( $ago, $d ) {
		update_option( GuardNgin_Vault::PARTLY, array( 'n' => 1, 'first' => $ago + $d, 'last' => $ago + $d, 'ids' => array( 1 ) ) );
		vault_refused( 'other', $ago, $ago + 10 * $d );
		vault_enquiry( 'divi', $ago + $d, 'Ann' );
	} );
	same( 'one email failed and another one went out: not compared, not clean, and Form Vault hears nothing about it', array( 0, false, true ), array( $p['clean'], $told( $ago + $d ), $told( $ago + $d + 60 ) ) );
	foreach ( array( 0, 1 ) as $counts ) {
		$p = $look( static function () use ( $ago, $d, $counts ) {
			if ( $counts ) {
				$GLOBALS['fv']['status']['unsent'] = array( 'open' => 1, 'first' => $ago + $d, 'last' => $ago + $d );
			}
			vault_refused( 'other', $ago, $ago + 10 * $d );
			vault_enquiry( 'cf7', $ago + $d, 'Ann', 'Hello', array( 'mark' => 'unknown' ) );
			vault_enquiry( 'cf7', $ago + 2 * $d, 'Bob', 'Hello', array( 'mark' => 'sent' ) );
			vault_enquiry( 'divi', $ago + 3 * $d, 'Cat' );
		} );
		same( "the server stopped while it was sending, and Form Vault counts ($counts): never in two numbers", array( 1 - $counts, 1 ), array( $p['maybe'], $p['clean'] ) );
	}
	$p = $look( static function () use ( $ago ) {
		update_option( 'active_plugins', array( 'easy-wp-smtp/easy-wp-smtp.php' ) );
		vault_refused( 'other', $ago );
		vault_enquiry( 'divi', time() - 20, 'Ann' );
	} );
	same( 'an enquiry of this minute: its email can still be on its way', array( 0, 0, 0 ), array( $p['clean'], $p['before'], $p['other'] ) );
} );

group( 'vault: the past, and somebody changed the time zone', static function () {
	$d     = DAY_IN_SECONDS;
	$t     = strtotime( '2025-03-01 00:00:00 UTC' );
	$hours = static function ( $zone, $x ) {
		return ( new DateTimeZone( $zone ) )->getOffset( new DateTime( "@$x" ) );
	};
	// 40 days with an enquiry every 2 hours, on the second: with a wrong time zone each failed email lands on somebody else.
	// $zones: from which day on which zone, the last one is the zone of today.
	$look = static function ( $table, $zones, $bad, $posts = 5, $begin = 0 ) use ( $t, $d, $hours ) {
		$begin = $begin ? $begin : $t;
		$zone  = static function ( $x ) use ( $zones, $begin, $d, $hours ) {
			$is = 0;
			foreach ( $zones as $day => $name ) {
				$is = $x >= $begin + $day * $d || ! $day ? $hours( $name, $x ) : $is;
			}
			return $is;
		};
		vault_site();
		$GLOBALS['zone'] = end( $zones );
		vault_pages( null );
		$db              = $GLOBALS['wpdb'];
		$db->run( "UPDATE wp_posts SET post_content = '[et_pb_contact_form email=\"client@example.com\"]' WHERE ID = 7" );
		$db->run( 'CREATE TABLE wp_post_smtp_logs ( id INTEGER PRIMARY KEY, success TEXT, original_to TEXT, to_header TEXT, time INTEGER )' );
		$db->run( 'CREATE TABLE wp_fsmpt_email_logs ( id INTEGER PRIMARY KEY, `to` TEXT, status TEXT, created_at TEXT )' );
		$bad = array_map( static function ( $x ) use ( $begin, $d ) {
			return $begin + (int) round( $x * $d / 7200 ) * 7200;
		}, $bad );
		for ( $x = $begin; $x < $begin + 40 * $d; $x += 7200 ) {
			vault_enquiry( 'divi', $x, 'P' . ( $x - $begin ) );
			$sent = in_array( $x, $bad, true ) ? 0 : 1;
			if ( 'post_smtp_logs' === $table ) {
				$db->run( "INSERT INTO wp_post_smtp_logs ( success, original_to, time ) VALUES ( ?, 'client@example.com', ? )", array( $sent ? '1' : 'Could not authenticate', $x + $zone( $x ) ) );
			} else {
				$db->run( "INSERT INTO wp_fsmpt_email_logs ( status, `to`, created_at ) VALUES ( ?, 'client@example.com', ? )", array( $sent ? 'sent' : 'failed', gmdate( 'Y-m-d H:i:s', $x + $zone( $x ) ) ) );
			}
		}
		for ( $x = $begin - 20 * $d; $posts && $x < $begin + 60 * $d; $x += $posts * $d ) {
			vault_page( $x, $zone( $x ) );
		}
		$p      = vault_points( 'past' );
		$marked = vault_marked();
		$sent   = vault_marked( 'sent' );
		$told   = array_filter( array_diff( $bad, $marked ), static function ( $x ) {
			return array_filter( $GLOBALS['fv']['checked'], static function ( $c ) use ( $x ) {
				return $x >= $c[0] && $x <= $c[1];
			} );
		} );
		return array(
			'wrong' => count( array_diff( $marked, $bad ) ) + count( array_intersect( $sent, $bad ) ), // A mark on the wrong one stays for ever.
			'clean' => count( $told ), // Form Vault would say "No failure found".
			'found' => count( $marked ),
			'sent'  => count( $sent ),
			'calm'  => count( array_filter( array_diff( $bad, $marked ), static function ( $x ) {
				return array_filter( get_option( GuardNgin_Vault::PAST )['whole'], static function ( $c ) use ( $x ) {
					return $x >= $c[0] && $x <= $c[1];
				} );
			} ) ), // "No failed email found from ... to ..."
			'says'  => array_column( $p, 'title', 'id' ),
		);
	};
	$few  = array( 3, 6, 9, 12, 15, 17 );
	$safe = static function ( $r ) {
		return array( $r['wrong'], $r['clean'], $r['calm'] );
	};
	foreach ( array( 'post_smtp_logs', 'fsmpt_email_logs' ) as $table ) {
		$r = $look( $table, array( 0 => 'Asia/Kuala_Lumpur' ), $few );
		same( "$table: always the same zone: all of them are found", array( array( 0, 0, 0 ), 6, 474 ), array( $safe( $r ), $r['found'], $r['sent'] ) );
		foreach ( array(
			'to the east'                         => array( 0 => 'UTC', 20 => 'Asia/Kuala_Lumpur' ),
			'to the west'                         => array( 0 => 'Asia/Kuala_Lumpur', 20 => 'UTC' ),
			'by hand in summer, and it is winter' => array( 0 => '+02:00', 20 => '+01:00' ),
		) as $name => $zones ) {
			$r = $look( $table, $zones, $few );
			same( "$table: changed $name: no mark for somebody else, and no word that nothing failed", array( 0, 0, 0 ), $safe( $r ) );
			same( "$table: changed $name: none of them is found, and that is said", array( 0, 1 ), array( $r['found'], preg_match( '~^Not known for 2\d\d enquiries: the record of emails does not cover their time$~', implode( '', array_diff_key( $r['says'], array( 'vault-past' => 1 ) ) ) ) ) );
			$look( $table, $zones, array() );
			vault_enquiry( 'divi', $t + 30 * $d + 3600, 'Without a line' );
			GuardNgin_Vault::again();
			same( "$table: changed $name: the point says from when on", 'No failed email found from 22 March 2025 to ' . ( 'to the east' === $name ? 10 : 9 ) . ' April 2025', vault_points( 'past' )['vault-past']['title'] ); // A day of the website: in the east the next one has begun.
			$r = $look( $table, $zones, array_merge( $few, array( 30, 33, 36 ) ) );
			same( "$table: changed $name: the ones since then are found", array( array( 0, 0, 0 ), 3 ), array( $safe( $r ), $r['found'] ) );
		}
		$r = $look( $table, array( 0 => 'Asia/Kuala_Lumpur', 14 => 'UTC', 24 => 'Asia/Kuala_Lumpur' ), array( 3, 6, 13.9, 15, 18, 21, 23.9, 24.1, 30, 36 ) );
		same( "$table: changed and changed back: only the ones before and after are found", array( array( 0, 0, 0 ), 4 ), array( $safe( $r ), $r['found'] ) );
		foreach ( array( 'no post at all' => 0, 'a post every 40 days' => 40 ) as $name => $posts ) {
			$r = $look( $table, array( 0 => 'UTC', 20 => 'Asia/Kuala_Lumpur' ), $few, $posts );
			same( "$table: $name, so nobody knows the zone of that time", array( array( 0, 0, 0 ), 0, 0 ), array( $safe( $r ), $r['found'], $r['sent'] ) );
			vault_enquiry( 'divi', $t - 9 * $d, 'Before' );
			GuardNgin_Vault::again();
			same( "$table: $name: no date of a first line", false, isset( vault_points( 'past' )['vault-unknown'] ) );
		}
		// The clock goes forward on 30 March 2025, and back on 26 October 2025 at 01:00 UTC.
		$r = $look( $table, array( 0 => 'Europe/Berlin' ), array( 3, 28, 30, 36 ) );
		same( "$table: summer time, WordPress knows it: all of them are found", array( array( 0, 0, 0 ), 4 ), array( $safe( $r ), $r['found'] ) );
		$back = strtotime( '2025-10-26 01:30:00 UTC' );
		$r    = $look( $table, array( 0 => 'Europe/Berlin' ), array( 3, 10, 20 ), 5, $back - 10 * $d );
		same( "$table: the hour that comes twice in autumn is not known, all other time is", array( array( 0, 0, 0 ), 2 ), array( $safe( $r ), $r['found'] ) );
	}
} );

group( 'vault: the past, what the posts say about the time zone', static function () {
	$d    = DAY_IN_SECONDS;
	$z    = 26 * HOUR_IN_SECONDS;
	$t    = strtotime( '2025-03-01 00:00:00 UTC' );
	$zone = static function ( $name, $pages ) use ( $t, $d ) {
		vault_site();
		vault_pages( null );
		$GLOBALS['zone'] = $name;
		foreach ( $pages as $p ) {
			vault_page( $t + $p[0] * $d, $p[1] * HOUR_IN_SECONDS, isset( $p[2] ) ? $t + $p[2] * $d : 0 );
		}
		return array_map( static function ( $list ) use ( $t ) {
			return array_map( static function ( $w ) use ( $t ) {
				return array( $w[0] - $t, $w[1] - $t );
			}, $list );
		}, vault_call( 'GuardNgin_Vault_Past', 'zone' ) );
	};
	$kl   = 'Asia/Kuala_Lumpur';
	same( 'no posts', array( 'is' => array(), 'not' => array() ), $zone( $kl, array() ) );
	same( 'three posts, a month between them at most', array( 'is' => array( array( $z + 1, 60 * $d - $z - 1 ) ), 'not' => array() ), $zone( $kl, array( array( 0, 8 ), array( 31, 8 ), array( 60, 8 ) ) ) );
	same( 'more than a month between two', array( array( $z + 1, 10 * $d - $z - 1 ), array( 42 * $d + $z + 1, 60 * $d - $z - 1 ) ), $zone( $kl, array( array( 0, 8 ), array( 10, 8 ), array( 42, 8 ), array( 60, 8 ) ) )['is'] );
	same( 'one post with another zone between them', array( 'is' => array( array( $z + 1, 5 * $d - $z - 1 ), array( 15 * $d + $z + 1, 20 * $d - $z - 1 ) ), 'not' => array( array( 5 * $d - $z, 15 * $d + $z ) ) ), $zone( $kl, array( array( 0, 8 ), array( 5, 8 ), array( 10, 7 ), array( 15, 8 ), array( 20, 8 ) ) ) );
	same( 'two zones on the same day', array( 'is' => array( array( $z + 1, (int) ( 9.25 * $d ) - $z - 1 ) ), 'not' => array( array( (int) ( 9.25 * $d ) - $z, (int) ( 9.75 * $d ) + $z ) ) ), $zone( $kl, array( array( 0, 8 ), array( 5, 8 ), array( 9.25, 8 ), array( 9.5, 0 ), array( 9.75, 8 ) ) ) );
	same( 'somebody wrote posts later and gave them old dates: they say nothing about that time', array( array( 200 * $d + $z + 1, 220 * $d - $z - 1 ) ), $zone( $kl, array( array( 200, 8, 0 ), array( 205, 8, 10 ), array( 210, 8, 20 ), array( 220, 8, 30 ) ) )['is'] );
	$fall = strtotime( '2025-10-26 01:00:00 UTC' ) - $t;
	$all  = array();
	for ( $i = 0; $i < 280; $i += 10 ) {
		$all[] = array( $i, $i * $d > 29 * $d && $i * $d < $fall ? 2 : 1 );
	}
	same( 'summer time that WordPress knows: only the hour that comes twice is not known', array( 'is' => array( array( $z + 1, $fall - 3601 ), array( $fall + 3601, 270 * $d - $z - 1 ) ), 'not' => array() ), $zone( 'Europe/Berlin', $all ) );
	same( 'summer time that a person set by hand', array( 'is' => array( array( $z + 1, 20 * $d - $z - 1 ), array( 240 * $d + $z + 1, 270 * $d - $z - 1 ) ), 'not' => array( array( 20 * $d - $z, 240 * $d + $z ) ) ), $zone( '+01:00', $all ) );
	$zone( $kl, array( array( 0, 8 ), array( 10, 8 ), array( 20, 8 ) ) );
	$GLOBALS['wpdb']->run( "UPDATE wp_posts SET post_modified = '0000-00-00 00:00:00', post_date = '0000-00-00 00:00:00' WHERE ID = 101" );
	same( 'a post with one time only says nothing', array( array( $t + $z + 1, $t + 20 * $d - $z - 1 ) ), vault_call( 'GuardNgin_Vault_Past', 'zone' )['is'] );
	$now  = ( time() - $t ) / $d;
	$last = $zone( $kl, array( array( $now - 20, 8 ), array( $now - 10, 8 ), array( $now + 5, 0 ) ) );
	same( 'until now, and a date in the future says nothing', array( 1, true ), array( count( $last['is'] ), time() - $t - $last['is'][0][1] < 5 ) );
	same( 'the zone was changed since the last post: nothing is known until now', array(), $zone( $kl, array( array( $now - 20, 0 ), array( $now - 10, 0 ) ) )['is'] );
	$GLOBALS['wpdb']->sick = 'TO_SECONDS';
	try {
		vault_call( 'GuardNgin_Vault_Past', 'zone' );
		$told = 'no error';
	} catch ( RuntimeException $e ) {
		$told = $e->getMessage();
	}
	same( 'the database does not answer', 'The database did not answer a question about old emails.', $told );

	// Enquiries that a plugin saved with the time of the website only. The record of the mail plugin has the right time.
	$bad  = array( 3, 6, 9, 12, 15, 30, 33 );
	foreach ( array( 'cfdb7' => 'CFDB7', 'legacy' => 'Advanced CF7 DB, moved into Form Vault' ) as $by => $name ) {
		foreach ( array( $kl => 8, 'UTC' => 0 ) as $today => $hours ) {
			vault_site();
			$GLOBALS['zone'] = $today;
			vault_pages( null );
			vault_form();
			for ( $x = 0; $x < 40 * 12; $x++ ) {
				// Its time was made with the zone of day 20 to today, also when it is older.
				$then = $x < 20 * 12 ? 8 - $hours : $hours;
				vault_enquiry( $by, $t + $x * 7200 + ( 'cfdb7' === $by ? $then : $then - $hours ) * 3600, "P$x", 'Hello', array( 'add' => 'legacy' === $by ? array( '_legacy_ref' => "cf7db:advanced-cf7-db:$x" ) : array() ) );
			}
			for ( $x = -20; $x < 60; $x += 5 ) {
				vault_page( $t + $x * $d, ( $x < 20 ? 8 - $hours : $hours ) * 3600 );
			}
			vault_refused( 'core', $t - 7200, 'cf7', ...array_map( static function ( $x ) use ( $t, $d ) {
				return $t + $x * $d;
			}, $bad ) );
			vault_refused( 'core', $t + 40 * $d );
			$r = GuardNgin_Vault_Work::past();
			same( "$name, the zone is $today since day 20: only the two since then are proven", array( 2, $t + 30 * $d, $t + 33 * $d, 5 ), array( $r['n'], $r['first'], $r['last'], $r['maybe'] ) );
			same( "$name, $today: the others of that time are not known", true, $r['before'] + $r['other'] > 220 && $r['clean'] > 200 );
		}
	}
} );

group( 'vault: the past, failed emails without an enquiry', static function () {
	$d    = DAY_IN_SECONDS;
	$t    = 1700000000;
	$look = static function ( $leads, $lines, $more = null ) use ( $t ) {
		vault_site();
		foreach ( $leads as $x ) {
			vault_enquiry( 'divi', $t + $x, "P$x" );
		}
		$more && $more();
		vault_refused( ...array_map( static function ( $x ) use ( $t ) {
			return is_string( $x ) ? $x : $t + $x;
		}, $lines ) );
		vault_points( 'past' );
		return get_option( GuardNgin_Vault::PAST );
	};
	$told = static function ( $x ) use ( $t ) {
		return (bool) array_filter( $GLOBALS['fv']['checked'], static function ( $c ) use ( $t, $x ) {
			return $t + $x >= $c[0] && $t + $x <= $c[1];
		} );
	};
	$says = static function () {
		return array_column( vault_points( 'past' ), 'title', 'id' );
	};
	$each = static function ( $n, $by, $from = 0 ) {
		$out = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$out[] = $from + $i * $by;
		}
		return $out;
	};

	// The clock of the record is wrong, nobody knows why.
	$r = $look( $each( 40, $d / 2 ), array_merge( array( 'core', -100 ), array( 'divi' ), array_map( static function ( $x ) use ( $d ) {
		return $x * $d + 3 * 3600 + 420;
	}, array( 2, 4, 6, 9, 12, 15 ) ), array( 'core', 20 * $d ) ) );
	same( 'six failed, and none of them has an enquiry: nothing is known about all of that time', array( 0, 0, 0, 40, array() ), array( $r['n'], $r['maybe'], $r['clean'], $r['before'] + $r['other'], $GLOBALS['fv']['checked'] ) );
	same( 'and that is what the point says', array( 'vault-uncovered' => 'Not known for 40 enquiries: the record of emails does not cover their time' ), $says() );

	// An enquiry every 2 hours, and the clock is 8 hours too early: five land on somebody else, the first one on nobody.
	$r = $look( $each( 120, 7200 ), array( 'core', -10 * 3600, 'divi', 7200 - 8 * 3600, 36000, 72000, 144000, 288000, 720000, 'core', 10 * $d ) );
	same( 'most of them fit, but one does not: no mark for anybody, and no word that nothing failed', array( 0, 5, 0, 115, array(), array() ), array( $r['n'], $r['maybe'], $r['clean'], $r['before'] + $r['other'], $GLOBALS['fv']['marked'], $GLOBALS['fv']['checked'] ) );

	// Somebody deleted one enquiry of many.
	$fail = $each( 20, $d );
	$all  = array_merge( $fail, $each( 20, $d, 10800 ) );
	$some = static function ( $list, $x ) {
		return array_values( array_diff( $list, array( $x ) ) );
	};
	$r = $look( $some( $all, 10 * $d ), array_merge( $fail, array( 'core', 21 * $d ) ) );
	same( 'nearly all have their enquiry, so the clock is right and the marks stay', array( 19, 0 ), array( $r['n'], $r['maybe'] ) );
	same( 'around the one that is missing nothing is known: 26 hours, the most that two time zones are apart', array( 18, 2, false, false, true ), array( $r['clean'], $r['other'], $told( 9 * $d + 10800 ), $told( 10 * $d + 10800 ), $told( 11 * $d + 10800 ) ) );
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 19, 'first' => $t, 'last' => $t );
	same( 'no word about all of the time', '37 enquiries were compared with the record of failed emails', $says()['vault-past'] );
	$r = $look( $some( $some( $all, 10 * $d ), 5 * $d ), array_merge( $fail, array( 'core', 21 * $d ) ) );
	same( 'two of 20: still right', array( 18, 0 ), array( $r['n'], $r['maybe'] ) );
	$r = $look( $some( $some( $some( $all, 10 * $d ), 5 * $d ), 15 * $d ), array_merge( $fail, array( 'core', 21 * $d ) ) );
	same( 'three of 20: more than one of ten, so nobody can rely on it', array( 0, 17, 0, 20 ), array( $r['n'], $r['maybe'], $r['clean'], $r['other'] ) );

	// It is still in the trash, or it is spam: then it has an enquiry.
	$r = $look( array( 0, $d, 2 * $d ), array( 0, $d + 7200, $d + 10800, 'core', 3 * $d ), static function () use ( $t, $d ) {
		vault_enquiry( 'old', $t + $d + 7200, 'Trash' );
		$GLOBALS['wpdb']->run( "UPDATE wp_posts SET post_status = 'trash' WHERE post_type = 'divi_cf_db'" );
		vault_enquiry( 'divi', $t + $d + 10800, 'Robot', 'Buy', array( 'is_spam' => 1 ) );
	} );
	same( 'one is in the trash and one is spam', array( 1, 2, 0, true ), array( $r['n'], $r['clean'], $r['other'], $told( $d ) ) );

	// The mail plugin is older than the plugin that saves the enquiries.
	$late = $each( 5, $d, 60 * $d );
	$r    = $look( array_merge( $late, $each( 5, $d, 60 * $d + 7200 ) ), array_merge( $each( 45, $d ), $late, array( 'core', 66 * $d ) ), static function () use ( $t, $d ) {
		vault_enquiry( 'divi', $t + 50 * $d + 7200, 'Alone' );
	} );
	same( 'failed emails of a time without enquiries say nothing about the clock', array( 5, 0, 6 ), array( $r['n'], $r['maybe'], $r['clean'] ) );
	same( 'and nobody says that nothing failed in that time', array( false, true, true ), array( $told( 7200 ), $told( 50 * $d + 7200 ), $told( 65 * $d ) ) );

	// Another kind of form has an enquiry at that time.
	$r = $look( $each( 5, $d ), array( 'cf7', 0, $d, 2 * $d, 'core', 6 * $d ), 'vault_form' );
	same( 'an email of Contact Form 7, and only a Divi form has an enquiry then: that one is not it', array( 0, 0, 1, 4 ), array( $r['n'], $r['maybe'], $r['clean'], $r['other'] ) );
	$r = $look( $each( 5, $d ), array( 'core', -100, 'other', 7200, 'core', $d + 7200, 'other', 2 * $d + 7200, 'core', 6 * $d ) );
	same( 'an email that is not proven to be from a form can have no enquiry', array( 0, 0, 5, 0 ), array( $r['n'], $r['maybe'], $r['clean'], $r['other'] ) );

	// Two records, and the clock of one is wrong.
	$r = $look( $each( 30, $d ), array( 0, $d, 2 * $d, 3 * $d, 'core', 29 * $d + 60 ), static function () use ( $t, $d ) {
		$GLOBALS['wpdb']->run( 'CREATE TABLE wp_wpmailsmtp_debug_events ( id INTEGER PRIMARY KEY, initiator TEXT, event_type INTEGER, created_at TEXT )' );
		foreach ( array( 10 * $d => 'core', 12 * $d + 11220 => 'divi', 14 * $d + 11220 => 'divi', 15 * $d => 'divi', 20 * $d => 'core' ) as $x => $by ) {
			$GLOBALS['wpdb']->run( 'INSERT INTO wp_wpmailsmtp_debug_events ( initiator, event_type, created_at ) VALUES ( ?, 0, ? )', array( vault_code( $by ), gmdate( 'Y-m-d H:i:s', $t + $x ) ) );
		}
	} );
	same( 'the marks of the right one stay, and nothing is known about the time of the wrong one', array( 4, 1, 15, 10 ), array( $r['n'], $r['maybe'], $r['clean'], $r['other'] ) );

	// A large website: each piece of time is judged by its own lines.
	$fit = new ReflectionMethod( 'GuardNgin_Vault_Past', 'fit' );
	PHP_VERSION_ID < 80100 && $fit->setAccessible( true );
	$p = array( 'runs' => array( 'x' => array( array( 0, 900000 ) ) ), 'gaps' => array(), 'from' => 400000, 'now' => 1000000 );
	$fit->invokeArgs( null, array( &$p, 600000, array( 'db7_forms' => array( array( 500000 ) ) ), array( array( 503600, 1, 0, 'x' ) ), array() ) );
	same( 'the clock is wrong: nothing is known about all of this piece', array( array( 400000, 600000 ) ), $p['gaps'] );
	same( 'two periods that touch each other are one', array( array( 1, 9 ), array( 11, 12 ) ), vault_call( 'GuardNgin_Vault_Past', 'merge', array( array( 5, 9 ), array( 11, 12 ), array( 1, 4 ) ) ) );

	// The last one failed two hours ago, and its enquiry is not there.
	$r = $look( array(), array( 'core' ), static function () use ( $d ) {
		update_option( 'active_plugins', array( 'easy-wp-smtp/easy-wp-smtp.php' ) );
		vault_enquiry( 'divi', time() - 10 * $d, 'Ann' );
		vault_refused( 'core', time() - 20 * $d, 'divi', time() - 7200 );
	} );
	same( 'the record does not go on until now', array( 1, 0, 1 ), array( $r['clean'], $r['open'], preg_match( '~^No failed email found from ~', $says()['vault-past'] ) ) );

	// An email of this minute: its enquiry is not there yet.
	$r = $look( array(), array( 'core' ), static function () use ( $d ) {
		update_option( 'active_plugins', array( 'easy-wp-smtp/easy-wp-smtp.php' ) );
		vault_enquiry( 'divi', time() - 3 * 3600, 'Ann' );
		vault_refused( 'core', time() - $d, 'divi', time() - 5 );
	} );
	same( 'it failed just now', array( 1, 1 ), array( $r['clean'], $r['open'] ) );
} );

group( 'vault: the past, a long silence in the record', static function () {
	$at    = static function ( $day ) {
		return strtotime( "$day 10:00:00 UTC" );
	};
	$april = array_map( static function ( $i ) use ( $at ) {
		return $at( '2025-04-0' . $i );
	}, range( 1, 9 ) );
	$look  = static function ( $lines, $leads, $active = false ) {
		vault_site();
		$active && update_option( 'active_plugins', array( 'easy-wp-smtp/easy-wp-smtp.php' ) );
		foreach ( $leads as $x ) {
			vault_enquiry( 'divi', $x, "P$x" );
		}
		vault_refused( 'core', ...$lines );
		return array_column( vault_points( 'past' ), 'title', 'id' );
	};
	$march  = array( $at( '2025-03-01' ), $at( '2025-03-10' ), $at( '2025-03-20' ) );
	$august = array( $at( '2025-08-01' ), $at( '2025-08-20' ) );
	same( 'three lines in March, two in August: nobody knows if the mail plugin was on in April', array( 'vault-uncovered' => 'Not known for 9 enquiries: the record of emails does not cover their time' ), $look( array_merge( $march, $august ), $april ) );
	same( 'Form Vault hears about March and August only', array( array( $march[0], $march[2] ), $august ), $GLOBALS['fv']['checked'] );
	same( 'a line in each month', array( 'vault-past' => 'No failed email found from 1 March 2025 to 20 August 2025' ), $look( array_merge( $march, array( $at( '2025-04-20' ), $at( '2025-05-21' ), $at( '2025-06-21' ), $at( '2025-07-22' ) ), $august ), $april ) );
	$now = time();
	$d   = DAY_IN_SECONDS;
	foreach ( array( 31 => array( 'vault-past' => 'No failed email found since ' . gmdate( 'j F Y', $now - 41 * $d ) ), 32 => array( 'vault-uncovered' => 'Not known for 1 enquiry: the record of emails does not cover their time' ) ) as $days => $want ) {
		same( "the plugin is on, and its last line is $days days old", $want, $look( array( $now - ( $days + 10 ) * $d, $now - $days * $d - ( 31 === $days ? 0 : 100 ) ), array( $now - 5 * $d ), true ) );
	}
	// Its time is right on every website.
	vault_site();
	vault_pages( null );
	vault_enquiry( 'divi', $march[1], 'Ann' );
	vault_enquiry( 'divi', $march[0] - 36000, 'Bob' );
	vault_refused( 'core', ...$march );
	$r = GuardNgin_Vault_Past::look();
	same( 'the time in this record needs no posts', array( 1, 1, 0 ), array( $r['clean'], $r['before'], $r['other'] ) );
	// The time in UTC of these is known. Of the last one it is not, but Form Vault knows more about its email.
	vault_site();
	vault_pages( null );
	vault_enquiry( 'flamingo', $march[1], 'Ann' );
	vault_enquiry( 'legacy', $march[1] + 3600, 'Bob', 'Hello', array( 'add' => array( '_legacy_ref' => 'cpt:divi_cf_db:7' ) ) );
	vault_enquiry( 'legacy', $march[1] + 7200, 'Cat', 'Hello', array( 'mark' => 'failed', 'add' => array( '_legacy_ref' => 'cf7db:advanced-cf7-db:1' ) ) );
	vault_refused( 'core', ...$march );
	$r = GuardNgin_Vault_Past::look();
	same( 'enquiries with a time in UTC need no posts, and what Form Vault knows stays', array( 2, 0, 1, 0 ), array( $r['clean'], $r['other'], $r['n'], $r['maybe'] ) );
	// Two mail plugins, one after the other.
	vault_site();
	vault_enquiry( 'divi', $april[0], 'Ann' );
	vault_refused( 'core', ...$march );
	$GLOBALS['wpdb']->run( 'CREATE TABLE wp_wpmailsmtp_debug_events AS SELECT * FROM wp_easywpsmtp_debug_events WHERE 0' );
	foreach ( $august as $n => $x ) {
		$GLOBALS['wpdb']->run( 'INSERT INTO wp_wpmailsmtp_debug_events ( id, event_type, created_at ) VALUES ( ?, 0, ? )', array( $n + 1, gmdate( 'Y-m-d H:i:s', $x ) ) );
	}
	$r = GuardNgin_Vault_Past::look();
	same( 'between them: not from before the first line', array( 0, 1, $march[0] ), array( $r['before'], $r['other'], $r['start'] ) );
	// A record that also has the emails that went out has a line for each enquiry.
	vault_site();
	$GLOBALS['wpdb']->run( 'CREATE TABLE wp_fsmpt_email_logs ( id INTEGER PRIMARY KEY, `to` TEXT, status TEXT, created_at TEXT )' );
	foreach ( array( $march[0], $august[1] ) as $x ) {
		$GLOBALS['wpdb']->run( "INSERT INTO wp_fsmpt_email_logs ( `to`, status, created_at ) VALUES ( 'x@example.com', 'sent', ? )", array( gmdate( 'Y-m-d H:i:s', $x ) ) );
	}
	vault_enquiry( 'divi', $april[0], 'Ann' );
	same( 'a record of all emails: no limit', 1, GuardNgin_Vault_Past::look()['clean'] );
} );

group( 'vault: the past, a result without the periods', static function () {
	vault_site();
	update_option( GuardNgin_Vault::PAST, array( 'n' => 0, 'first' => 0, 'last' => 0, 'marked' => array( 'form_vault_mark_unsent', 'form_vault_mark_sent', 'form_vault_mark_checked' ), 'moved' => 9, 'until' => time() - 60, 'told' => 5 ) );
	$p = GuardNgin_Vault_Past::look();
	same( 'it is made again, and what a person said stays', array( array(), 5, true ), array( $p['whole'], $p['told'], isset( get_option( GuardNgin_Vault::PAST )['whole'] ) ) );
	$at = time() - 5000;
	vault_enquiry( 'divi', $at - 5000, 'Ann' );
	vault_enquiry( 'divi', $at, 'Bob' );
	vault_refused( $at - 5000, $at );
	update_option( GuardNgin_Vault::PAST, array( 'until' => $at - 100 ) + $p );
	$GLOBALS['fv']['import']['moved'] = 99;
	$p = GuardNgin_Vault_Past::look();
	same( 'made again after a move: GuardNgin was there since the first look, and counted Bob itself', array( 1, $at - 5000, $at - 100 ), array( $p['n'], $p['last'], $p['until'] ) );
} );

group( 'vault: the past, only what is proven', static function () {
	$t    = 1700000000;
	$look = static function ( $rows, $before = null ) use ( $t ) {
		vault_site();
		$before && $before();
		foreach ( $rows as $r ) {
			vault_enquiry( $r[0], $t + $r[1], $r[2] );
		}
	};
	$is   = static function () {
		$r = GuardNgin_Vault_Work::past();
		return array( $r['n'], $r['maybe'] );
	};
	$bad  = static function ( ...$x ) use ( $t ) {
		vault_refused( ...array_map( static function ( $x ) use ( $t ) {
			return is_string( $x ) ? $x : $t + $x;
		}, $x ) );
	};
	$one  = array( array( 'divi', 0, 'Ann' ) );

	// The case of the review: nothing in common but the clock.
	foreach ( array( 'other' => 'the code of another plugin', '' => 'an old record that does not say which code' ) as $by => $name ) {
		vault_site();
		vault_enquiry( 'divi', $t, 'Ann' );
		vault_refused();
		$GLOBALS['wpdb']->run( 'DELETE FROM wp_dfv_submissions' );
		$GLOBALS['wpdb']->run( "INSERT INTO wp_dfv_submissions ( source, submitted_at, fields ) WITH RECURSIVE c( n ) AS ( SELECT 0 UNION ALL SELECT n + 1 FROM c WHERE n < 99999 ) SELECT 'divi', datetime( $t + n * 420, 'unixepoch' ), '{\"name\":\"x\"}' FROM c" );
		$GLOBALS['wpdb']->run( "INSERT INTO wp_easywpsmtp_debug_events ( initiator, event_type, created_at ) WITH RECURSIVE c( n ) AS ( SELECT 0 UNION ALL SELECT n + 1 FROM c WHERE n < 87499 ) SELECT ?, 0, datetime( $t + n * 480, 'unixepoch' ) FROM c", array( $by ? vault_code( $by ) : null ) );
		$r = GuardNgin_Vault_Work::past();
		same( "100000 enquiries every 7 minutes, failed emails every 8 minutes, $name: none is proven", array( 0, array(), true ), array( $r['n'], $GLOBALS['fv']['marked'], $r['maybe'] >= 12500 ) );
	}
	$p = vault_points( 'past' );
	same( 'the point is calm', array( array( 'vault-maybe' ), 'info', '', 1, 0 ), array( array_keys( $p ), $p['vault-maybe']['status'], $p['vault-maybe']['fix'], preg_match( '~The time fits, more is not known~', $p['vault-maybe']['detail'] ), preg_match( '~give|client|list~', $p['vault-maybe']['detail'] ) ) );
	same( 'its words', 1, preg_match( '~^Possibly not sent by email: \d+$~', $p['vault-maybe']['title'] ) );

	// The record says which code sent the email.
	foreach ( array( 'divi' => array( 1, 0 ), 'divi5' => array( 1, 0 ), 'other' => array( 0, 1 ), 'cf7' => array( 0, 0 ), 'core' => array( 0, 0 ) ) as $by => $want ) {
		$look( $one );
		$bad( $by, -1 );
		same( "a Divi form, and the email of $by failed", $want, $is() );
	}
	$look( $one );
	$bad( 'divi', -16 );
	same( 'the code of the form, but 16 seconds before', array( 0, 1 ), $is() );
	$look( $one );
	$bad( 'divi', 91 );
	same( 'and 91 seconds after', array( 0, 0 ), $is() );
	$cf7 = array( array( 'cf7', 0, 'Ann' ) );
	foreach ( array( 'one email' => array( 'client@example.com', false, 1 ), 'and one to the visitor, which can be the one that failed' => array( 'client@example.com', true, 0 ) ) as $name => $f ) {
		$look( $cf7, static function () use ( $f ) {
			vault_form( $f[0], $f[1] );
		} );
		$bad( 'cf7', 0 );
		same( "Contact Form 7, $name", array( $f[2], 1 - $f[2] ), $is() );
	}
	$look( $cf7 );
	$bad( 'cf7', 0 );
	same( 'its forms were deleted: nobody knows if they had a second email', array( 0, 1 ), $is() );

	// One line belongs to one enquiry at most.
	$two = array( array( 'divi', 0, 'Ann' ), array( 'divi', 8, 'Bob' ) );
	$look( $two );
	$bad( 'divi', 4 );
	same( 'two people, one failed: it can be both, and neither is proven', array( 0, 2 ), $is() );
	same( 'no mark for them, and no word that they were compared', array( array(), array() ), array( $GLOBALS['fv']['marked'], $GLOBALS['fv']['checked'] ) );
	$look( $two );
	$bad( 'divi', -1, 7 );
	same( 'two people, both failed', array( 2, 0 ), $is() );
	$look( array( array( 'cf7', 0, 'Ann' ), array( 'divi', 0, 'Bob' ) ), 'vault_form' );
	$bad( 'cf7', 0 );
	same( 'two kinds of forms in the same second: the record says which one', array( 1, 0, array( 1 ) ), array_merge( $is(), array( $GLOBALS['fv']['marked'] ) ) );

	$look( array( array( 'divi', 10, 'Bob' ) ) );
	vault_enquiry( 'divi', $t, 'Ann', 'Hello', array( 'mark' => 'failed' ) );
	$bad( 'divi', -1 );
	same( 'the line of one that is known already says nothing about the next one', array( 1, 0 ), $is() );
	// Ann is known. Which line is hers? The proven one before the nearest one, one of her own kind of form, and one that
	// nobody else has.
	$ann = static function ( $kind, $at = 0, $name = 'Ann' ) use ( $t ) {
		vault_enquiry( $kind, $t + $at, $name, 'Hello', array( 'mark' => 'failed' ) );
	};
	$look( array( array( 'divi', 12, 'Bob' ) ) );
	$ann( 'divi' );
	$bad( 'other', 0, 'divi', 5 );
	same( 'the proven line is hers, so the other one is only possible for him', array( 1, 1 ), $is() );
	$look( array( array( 'divi', 5, 'Bob' ) ) );
	$ann( 'cf7' );
	$bad( 'divi', 0 );
	same( 'a line of another kind of form is not hers', array( 2, 0 ), $is() );
	$look( array( array( 'divi', 12, 'Bob' ) ) );
	$ann( 'divi' );
	$ann( 'divi', 1, 'Cat' );
	$bad( 'divi', 0, 8 );
	same( 'two people, two lines, and none is left for the third one', array( 2, 0 ), $is() );
	$look( array( array( 'elementor', 0, 'Ann' ) ) );
	$bad( 'divi', 0 );
	same( 'an unknown kind of form, and the email of a known one', array( 0, 0 ), $is() );
	$bad( 'other', 0 );
	delete_option( GuardNgin_Vault::PAST );
	same( 'an unknown kind of form, and an email of other code', array( 0, 1 ), $is() );

	$look( array( array( 'divi', 0, 'Ann' ), array( 'divi', 25, 'Bob' ) ) );
	$bad( 'divi', 0, 'other', 12 );
	same( 'an email of other code between two people does not make them one group', array( 1, 1 ), $is() );
	$look( array( array( 'divi', 0, 'Ann' ), array( 'divi', 10, 'Cat' ), array( 'divi', 24, 'Bob' ) ) );
	$bad( 'divi', 0, 1, 2 );
	same( 'three people and three lines, but the last one is too far from all of them: nobody is proven', array( 0, 2 ), $is() );
	$look( array( array( 'divi', 0, 'Ann' ), array( 'divi', 60, 'Bob' ) ) );
	$bad( 'other', 5 );
	same( 'a line so near to one person says nothing about another one a minute later', array( 0, 1 ), $is() );

	$look( array( array( 'divi', 0, 'Ann' ), array( 'divi', 60, 'Bob' ) ) );
	$bad( 'other', 80 );
	$p = GuardNgin_Vault_Past::look();
	same( 'one line for two people, not near to one of them: possible for the nearest one only', array( 1, $t + 60 ), array( $p['maybe'], $p['maybe_first'] ) );
	$look( array( array( 'divi', 0, 'Ann' ), array( 'divi', 10, 'Bob' ) ) );
	$bad( 'divi', 9, 20 );
	same( 'two people, two lines, one of them for him only: both are proven', array( 2, 0 ), $is() );

	// Records with the address, and with what went out.
	$log = static function ( $lines, $table ) use ( $t ) {
		$GLOBALS['wpdb']->run( 'CREATE TABLE IF NOT EXISTS wp_post_smtp_logs ( id INTEGER PRIMARY KEY, success TEXT, original_to TEXT, to_header TEXT, time INTEGER )' );
		$GLOBALS['wpdb']->run( 'CREATE TABLE IF NOT EXISTS wp_fsmpt_email_logs ( id INTEGER PRIMARY KEY, `to` TEXT, status TEXT, created_at TEXT )' );
		foreach ( $lines as $l ) {
			if ( 'post_smtp_logs' === $table ) {
				$GLOBALS['wpdb']->run( 'INSERT INTO wp_post_smtp_logs ( success, original_to, time ) VALUES ( ?, ?, ? )', array( $l[1] ? '1' : 'Could not authenticate', $l[2], $t + $l[0] ) );
			} else {
				$GLOBALS['wpdb']->run( 'INSERT INTO wp_fsmpt_email_logs ( status, `to`, created_at ) VALUES ( ?, ?, ? )', array( $l[1] ? 'sent' : 'failed', serialize( array( array( 'name' => 'x', 'email' => $l[2] ) ) ), gmdate( 'Y-m-d H:i:s', $t + $l[0] ) ) );
			}
		}
	};
	$to = static function ( $address ) {
		return static function () use ( $address ) {
			$GLOBALS['wpdb']->run( "UPDATE wp_posts SET post_content = ? WHERE ID = 7", array( '[et_pb_section][et_pb_contact_form title="x"' . ( $address ? " email=\"$address\"" : '' ) . ' _builder_version="4.27"]' ) );
		};
	};
	foreach ( array( 'post_smtp_logs', 'fsmpt_email_logs' ) as $table ) {
		foreach ( array(
			'to the client, failed'                     => array( array( array( 0, 0, 'client@example.com' ) ), array( 1, 0, 0 ) ),
			'to the client, in capitals'                => array( array( array( 0, 0, 'Client@Example.com' ) ), array( 1, 0, 0 ) ),
			'to somebody else, failed'                  => array( array( array( 0, 0, 'myclient@example.com' ) ), array( 0, 1, 0 ) ),
			'to the client, 20 seconds later'           => array( array( array( 20, 0, 'client@example.com' ) ), array( 0, 1, 0 ) ),
			'to the client, went out'                   => array( array( array( 0, 1, 'client@example.com' ) ), array( 0, 0, 1 ) ),
			'to the visitor only'                       => array( array( array( 0, 1, 'ann@example.com' ) ), array( 0, 0, 0 ) ),
			'the client got it, the visitor not'        => array( array( array( 0, 1, 'client@example.com' ), array( 0, 0, 'ann@example.com' ) ), array( 0, 0, 1 ) ),
			'the visitor got it, the client not'        => array( array( array( 0, 0, 'client@example.com' ), array( 0, 1, 'ann@example.com' ) ), array( 1, 0, 0 ) ),
			'one of two emails to the client went out'  => array( array( array( 0, 0, 'client@example.com' ), array( 0, 1, 'client@example.com' ) ), array( 0, 1, 0 ) ),
		) as $name => $c ) {
			$look( $one, $to( 'client@example.com, boss@example.com' ) );
			$log( $c[0], $table );
			same( "$table: $name", $c[1], array_merge( $is(), array( count( $GLOBALS['fv']['sent'] ) ) ) );
		}
		foreach ( array( '' => 1, 'admin@example.com' => 1, '@ET-DC@eyJkeW5hbWljIjp0cnVlfQ==@' => 0 ) as $address => $n ) {
			$look( $one, $to( $address ) );
			$GLOBALS['site_options']['admin_email'] = 'admin@example.com';
			$log( array( array( 0, 1, 'admin@example.com' ) ), $table );
			$is();
			same( "$table: the form has the address '$address'", $n, count( $GLOBALS['fv']['sent'] ) );
		}
		$look( array( array( 'divi', 10, 'Bob' ) ), $to( 'client@example.com' ) );
		vault_enquiry( 'divi', $t, 'Ann', 'Hello', array( 'mark' => 'sent' ) );
		$log( array( array( 0, 1, 'client@example.com' ) ), $table );
		$is();
		same( "$table: the email of one that is known as sent is not the one of the next", array(), $GLOBALS['fv']['sent'] );
		$look( $one, $to( 'client@example.com' ) );
		$GLOBALS['wpdb']->run( "INSERT INTO wp_posts ( post_type, post_content ) VALUES ( 'et_body_layout', '[et_pb_contact_form email=\"@ET-DC@eyJk@\"]' )" );
		$log( array( array( 0, 1, 'client@example.com' ) ), $table );
		$is();
		same( "$table: the address of one form is not known, so nobody knows which form it was", array(), $GLOBALS['fv']['sent'] );
		foreach ( array( 'client@example.com' => 1, '[_site_admin_email]' => 1, '[your-choice]' => 0 ) as $address => $n ) {
			$look( $cf7, static function () use ( $address ) {
				vault_form( $address, true );
			} );
			$GLOBALS['options']['admin_email'] = 'client@example.com';
			$log( array( array( 0, 0, 'client@example.com' ) ), $table );
			same( "$table: Contact Form 7 sends to $address", array( $n, 1 - $n ), $is() );
		}
	}
	unset( $GLOBALS['site_options']['admin_email'] );

	// What makes the address or the code of a form unknown.
	$look( $one, $to( 'client@example.com' ) );
	$GLOBALS['wpdb']->run( "INSERT INTO wp_posts ( post_type, post_content ) VALUES ( 'revision', '[et_pb_contact_form email=\"@ET-DC@eyJk@\"]' )" );
	$log( array( array( 0, 0, 'client@example.com' ) ), 'post_smtp_logs' );
	same( 'an old version of the page says nothing about its form', array( 1, 0 ), $is() );
	foreach ( array( 200 => 1, 201 => 0 ) as $many => $n ) {
		$look( $cf7, static function () use ( $many ) {
			for ( $i = 0; $i < $many; $i++ ) {
				vault_form();
			}
		} );
		$log( array( array( 0, 0, 'client@example.com' ) ), 'post_smtp_logs' );
		same( "$many forms: more than 200 are not read, so nobody knows all addresses", array( $n, 1 - $n ), $is() );
	}
	$look( $cf7, 'vault_form' );
	add_filter( 'wpcf7_additional_mail', '__return_empty_array' );
	$bad( 'cf7', 0 );
	same( 'Contact Form 7 with more emails from other code: nobody knows which one of them failed', array( 0, 1 ), $is() );

	// Old versions of the mail plugins, and two of them.
	$look( $one, static function () use ( $to ) {
		$to( 'client@example.com' )();
		$GLOBALS['wpdb']->run( 'CREATE TABLE wp_post_smtp_logs ( id INTEGER PRIMARY KEY, success TEXT, time INTEGER )' );
		$GLOBALS['wpdb']->run( 'CREATE TABLE wp_wpmailsmtp_debug_events ( id INTEGER PRIMARY KEY, event_type INTEGER, created_at TEXT )' );
	} );
	$GLOBALS['wpdb']->run( "INSERT INTO wp_post_smtp_logs ( success, time ) VALUES ( 'Could not authenticate', ? )", array( $t ) );
	same( 'a record without a column for the address', array( 0, 1 ), $is() );
	$GLOBALS['wpdb']->run( 'DELETE FROM wp_post_smtp_logs' );
	$GLOBALS['wpdb']->run( 'INSERT INTO wp_wpmailsmtp_debug_events ( event_type, created_at ) VALUES ( 0, ? )', array( gmdate( 'Y-m-d H:i:s', $t ) ) );
	delete_option( GuardNgin_Vault::PAST );
	same( 'a record without a column for the code', array( 0, 1 ), $is() );
	same( 'no question to a table that is not there', array(), $GLOBALS['wpdb']->wrong );
	$look( array( array( 'divi', 0, 'Ann' ), array( 'divi', 300, 'Bob' ) ) );
	$GLOBALS['wpdb']->run( 'CREATE TABLE wp_wpmailsmtp_debug_events ( id INTEGER PRIMARY KEY, initiator TEXT, event_type INTEGER, created_at TEXT )' );
	$bad( 'divi', 300 );
	$GLOBALS['wpdb']->run( 'INSERT INTO wp_wpmailsmtp_debug_events ( initiator, event_type, created_at ) VALUES ( ?, 0, ? )', array( vault_code( 'divi' ), gmdate( 'Y-m-d H:i:s', $t ) ) );
	same( 'the older line is in the record of another mail plugin', array( 2, 0 ), $is() );
	$look( array( array( 'divi', 0, 'Ann' ), array( 'divi', 300, 'Bob' ) ) );
	$GLOBALS['wpdb']->run( 'CREATE TABLE wp_wpmailsmtp_debug_events ( id INTEGER PRIMARY KEY, initiator TEXT, event_type INTEGER, created_at TEXT )' );
	$bad( 'other', 380 );
	$GLOBALS['wpdb']->run( 'INSERT INTO wp_wpmailsmtp_debug_events ( initiator, event_type, created_at ) VALUES ( ?, 0, ? )', array( vault_code( 'other' ), gmdate( 'Y-m-d H:i:s', $t + 80 ) ) );
	same( 'the same with lines that are only possible', array( 0, 2 ), $is() );
} );

group( 'vault: one enquiry, several emails', static function () {
	$V    = 'GuardNgin_Vault';
	$mail = static function ( $list ) use ( $V ) {
		foreach ( $list as $to => $ok ) {
			$to = preg_replace( '~^\d+ ~', '', $to );
			$to = 'nobody' === $to ? '' : "$to@example.com";
			$ok ? $V::sent( array( 'to' => $to ) ) : $V::failed( new WP_Error( 'wp_mail_failed', 'no', array( 'to' => $to ) ) );
		}
		$V::captured( 31, array( 'source' => 'divi', 'page_id' => 7, 'is_spam' => 0, 'fields' => array( 'name' => 'Ann Example', 'email' => 'ann@example.com' ) ) );
	};
	foreach ( array(
		'the only one failed'                              => array( array( 'client' => 0 ), 'failed' ),
		'two failed'                                       => array( array( 'client' => 0, 'boss' => 0 ), 'failed' ),
		'the client got nothing, the visitor got his copy' => array( array( 'client' => 0, 'ann' => 1 ), 'failed' ),
		'the client got it, a second person not'           => array( array( 'client' => 1, 'boss' => 0 ), 'partly' ),
		'the same the other way round'                     => array( array( 'boss' => 0, 'client' => 1 ), 'partly' ),
		'the client got it, the visitor not'               => array( array( 'client' => 1, 'ann' => 0 ), 'sent' ),
		'no address in the failure, nothing else'          => array( array( 'nobody' => 0 ), 'failed' ),
		'no address in the failure, the client got one'    => array( array( 'nobody' => 0, 'client' => 1 ), 'partly' ),
		'no address in the failure, the visitor got one'   => array( array( 'nobody' => 0, 'ann' => 1 ), 'partly' ),
		'the client got nothing, somebody unknown did'     => array( array( 'client' => 0, 'nobody' => 1 ), 'partly' ),
		'only the visitor got one'                         => array( array( 'ann' => 1 ), '' ),
		'it went to somebody who is not in the form'       => array( array( 'office' => 1 ), '' ),
		'no email at all'                                  => array( array(), '' ),
	) as $name => $c ) {
		vault_site();
		$GLOBALS['posts'][7]['post_content'] = '[et_pb_section][et_pb_contact_form title="x" email="client@example.com"]';
		$mail( $c[0] );
		$is = $GLOBALS['fv']['marked'] ? 'failed' : ( $GLOBALS['fv']['sent'] ? 'sent' : ( isset( vault_points( 'unsent' )['vault-partly'] ) ? 'partly' : '' ) );
		same( $name, array( $c[1], 'failed' === $c[1] ? 1 : 0 ), array( $is, $V::unsent()['n'] ) );
	}
	$form = '[et_pb_contact_form title="x" email="client@example.com"]';
	foreach ( array(
		'a second form that does not say its address' => $form . '[et_pb_contact_form title="y" email="@ET-DC@eyJk@"]',
		'a field of the visitor decides, too'         => str_replace( 'client@example.com', 'client@example.com, [your-choice', $form ),
		'other code decides'                          => $form,
	) as $name => $page ) {
		vault_site();
		$GLOBALS['posts'][7]['post_content'] = $page;
		'other code decides' === $name && add_filter( 'et_contact_page_email_to', '__return_empty_string' );
		$mail( array( 'client' => 1 ) );
		same( "$name: it is not known to whom it had to go, no mark", array(), $GLOBALS['fv']['sent'] );
	}
	vault_site();
	$GLOBALS['posts'][7]['post_content'] = $form;
	$V::sent( array( 'to' => 'client@example.com' ) );
	$V::captured( 31, array( 'source' => 'elementor', 'page_id' => 7, 'is_spam' => 0, 'fields' => array( 'name' => 'Ann' ) ) );
	same( 'the form of another plugin on the page of a Divi form: no mark', array(), $GLOBALS['fv']['sent'] );
	$many = array();
	for ( $i = 10; $i < 160; $i++ ) {
		$many[ "$i reader" ] = 1;
	}
	$mail( $many + array( 'client' => 1 ) );
	same( 'a newsletter in the same request does not fill the memory: only the first 100 are looked at', array(), $GLOBALS['fv']['sent'] );
	vault_site();
	$GLOBALS['posts'][7]['post_content'] = '[et_pb_section]';
	$mail( array( 'client' => 1 ) );
	same( 'the form is not on that page itself: nobody knows to whom it belongs, no mark', array(), $GLOBALS['fv']['sent'] );
	$mail( array( 'client' => 1, 'boss' => 0 ) );
	$p = vault_points( 'unsent' );
	same( 'when it was', true, abs( $V::partly()['last'] - time() ) < 5 && abs( $V::partly()['first'] - time() ) < 5 );
	same( 'its own point', array( array( 'vault-partly' ), 'ask', 'An email of 1 enquiry failed, another one went out', 'vault-partly-told' ), array( array_keys( $p ), $p['vault-partly']['status'], $p['vault-partly']['title'], $p['vault-partly']['fix'] ) );
	$mail( array( 'client' => 1, 'boss' => 0 ) );
	same( 'two, and never urgent', array( 'An email of 2 enquiries failed, another one went out', false ), array( vault_points( 'unsent' )['vault-partly']['title'], in_array( 'vault-partly', GuardNgin_Events::URGENT, true ) ) );
	same( 'no mark in Form Vault: it has none for this', array( array(), array() ), array( $GLOBALS['fv']['marked'], $GLOBALS['fv']['sent'] ) );
	GuardNgin_Fixes::apply( 'vault-partly-told' );
	same( 'somebody looked at them', array(), vault_points( 'unsent' ) );
	$mail( array( 'client' => 1, 'boss' => 0 ) );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'Undo, and one more meanwhile', 'An email of 3 enquiries failed, another one went out', vault_points( 'unsent' )['vault-partly']['title'] );
	same( 'nothing of anybody is kept', 0, preg_match( '~Ann|ann@|client@|boss@~', json_encode( array( $GLOBALS['options'], vault_points( 'unsent' ) ) ) ) );

	// The look back must not make "failed" of it.
	vault_site();
	vault_enquiry( 'divi', time() - 200, 'Ann' );
	vault_refused( time() - 200 );
	$GLOBALS['wpdb']->run( 'UPDATE wp_dfv_submissions SET id = 31' );
	$mail( array( 'client' => 1, 'boss' => 0 ) );
	$r = GuardNgin_Vault_Work::past();
	same( 'the look back knows it', array( 0, 0, array() ), array( $r['n'], $r['maybe'], $GLOBALS['fv']['marked'] ) );

	// Contact Form 7 was stopped while it sent the email: maybe it went out.
	$cf7 = static function ( $mark ) use ( $V ) {
		$V::captured( 32, array( 'source' => 'cf7', 'is_spam' => 0, 'fields' => array( '_mail' => $mark ) ) );
	};
	vault_site();
	$cf7( 'unknown' );
	$p = vault_points( 'unsent' )['vault-unsent'];
	same( 'only "maybe": calm, and no word that nobody got it', array( 'Enquiries whose email maybe did not go out: 1', true, 'vault-told' ), array( $p['title'], ! empty( $p['calm'] ), $p['fix'] ) );
	$cf7( 'failed' );
	$p = vault_points( 'unsent' )['vault-unsent'];
	same( 'one failed, one maybe', array( 'Enquiries that were saved, but nobody got the email: 1', false, 1 ), array( $p['title'], ! empty( $p['calm'] ), preg_match( '~ For 1 more the server stopped while it was sending~', $p['detail'] ) ) );
	$p = GuardNgin_Fixes::apply( 'vault-told' );
	same( 'the client has both', array( array(), 'Noted: you know about 2. GuardNgin counts from 0 again.' ), array( vault_points( 'unsent' ), $p['message'] ) );
	GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'Undo: both are back', array( 1, 1 ), array( $V::unsent()['n'], $V::unsent()['maybe'] ) );
	update_option( $V::UNSENT, '0|' . ( time() - 60 ) . '|' . time() . '|2' );
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 0, 'first' => 0, 'last' => 0 );
	vault_points( 'unsent' );
	same( 'Form Vault counts now: GuardNgin starts from 0, also with "maybe" only', array( 0, 0 ), array( $V::unsent()['n'], $V::unsent()['maybe'] ) );
	vault_site();
	foreach ( array( 'failed', 'unknown', 'unknown', 'stopped' ) as $i => $mark ) {
		vault_enquiry( 'cf7', time() - 1000 * ( $i + 1 ), "Ann$i", 'Hello', array( 'mark' => $mark ) + ( 2 === $i ? array( 'add' => array( '_done' => 1 ) ) : array() ) );
	}
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 3, 'first' => 1700000000, 'last' => 1700000500 );
	vault_enquiry( 'cf7', time() - 9000, 'Ann1', 'Hello', array( 'mark' => 'unknown', 'add' => array( '_double' => 1 ) ) );
	$p = vault_points( 'unsent' )['vault-unsent'];
	same( 'Form Vault counts all three, one of them is only "maybe"', array( 'Enquiries that were saved, but nobody got the email: 2', 1 ), array( $p['title'], preg_match( '~For 1 more~', $p['detail'] ) ) );
	vault_enquiry( 'cf7', time() - 9900, 'Bob', 'Hello', array( 'mark' => 'unknown' ) );
	$GLOBALS['fv']['status']['unsent']['open'] = 1;
	same( 'one came between the two questions: never a number below 0', array( 'vault-unsent' => 'Enquiries whose email maybe did not go out: 1' ), array_column( vault_points( 'unsent' ), 'title', 'id' ) );
	$GLOBALS['wpdb']->sick = 'COUNT(*)';
	try {
		$told = vault_points( 'unsent' );
	} catch ( RuntimeException $e ) {
		$told = $e->getMessage();
	}
	same( 'the database does not say which: no number at all', 'The database did not answer a question about the enquiries.', $told );
	$GLOBALS['wpdb']->sick = '';
} );

group( 'vault: a website with Contact Form 7 and Divi', static function () {
	$t   = 1700000000;
	$all = static function () use ( $t ) {
		$r = GuardNgin_Vault_Work::past();
		return array( $r['n'], $r['out'], $GLOBALS['fv']['marked'] ? array_map( static function ( $x ) use ( $t ) {
			return $x - $t;
		}, $GLOBALS['fv']['marked'][0] ) : array() );
	};
	// Installation: both kinds of forms are looked at.
	vault_site();
	$GLOBALS['wpdb']->run( "INSERT INTO wp_posts ( ID, post_type, post_content ) VALUES ( 8, 'page', '[contact-form-7 id=\"5\"]' )" );
	new WPCF7_ContactForm( 5, array() );
	vault_files();
	$GLOBALS['fv']['status']['sources'] = array( 'divi' );
	$GLOBALS['broken_page']             = array( 'p=8' => 'code' );
	$r = GuardNgin_Vault_Install::install();
	same( 'the page of Contact Form 7 breaks with Form Vault: off again', array( false, array() ), array( $r['ok'], get_option( 'active_plugins' ) ) );
	$GLOBALS['broken_page'] = array( 'p=7' => 'code' );
	$r = GuardNgin_Vault_Install::install();
	same( 'the page of Divi breaks: the same', array( false, array() ), array( $r['ok'], get_option( 'active_plugins' ) ) );
	$GLOBALS['broken_page'] = array();
	$r = GuardNgin_Vault_Install::install();
	same( 'both are looked at', array( true, 'Form Vault is on. It keeps a copy of every enquiry from now on. The home page and the 2 pages with forms were looked at after it.' ), array( $r['ok'], $r['message'] ) );
	$p = vault_points( 'here' )['vault'];
	same( 'it saves only one of the two', array( 'ask', 'Form Vault does not save the forms of Contact Form 7' ), array( $p['status'], $p['title'] ) );
	$GLOBALS['fv']['status']['sources'] = array( 'divi', 'cf7' );
	$p = vault_points( 'here' )['vault'];
	same( 'it saves both', array( 'ok', 1 ), array( $p['status'], preg_match( '~Forms: Divi, Contact Form 7\.$~', $p['detail'] ) ) );

	// New enquiries: each one gets the answer about its own email.
	$V = 'GuardNgin_Vault';
	$V::failed( new WP_Error( 'wp_mail_failed', 'no', array( 'to' => 'client@example.com' ) ) );
	$V::captured( 41, array( 'is_spam' => 0, 'fields' => array( 'email' => 'ann@example.com', '_mail' => 'failed' ) ) );
	$V::sent( array( 'to' => 'client@example.com' ) );
	$GLOBALS['posts'][7]['post_content'] = '[et_pb_contact_form email="client@example.com"]';
	$V::captured( 42, array( 'source' => 'divi', 'page_id' => 7, 'is_spam' => 0, 'fields' => array( 'email' => 'bob@example.com' ) ) );
	same( 'Contact Form 7 failed, Divi went out', array( 1, array(), array( 42 ) ), array( $V::unsent()['n'], $GLOBALS['fv']['marked'], $GLOBALS['fv']['sent'] ) );

	// The past: other plugins kept them, each one for its own forms.
	foreach ( array( 'flamingo', 'cfdb7' ) as $by ) {
		vault_site();
		vault_form();
		vault_enquiry( $by, $t, 'Ann' );
		vault_enquiry( 'old', $t + 20, 'Bob' );
		vault_enquiry( 'old', $t + 20, 'Bob' );
		vault_refused( 'cf7', $t, 'divi', $t + 20 );
		same( "$by has Ann, the old plugin has Bob 20 seconds later: two people", array( 2, 2, array() ), $all() );
		vault_site();
		vault_form();
		vault_enquiry( 'cf7', $t + 3, 'Ann' );
		vault_enquiry( $by, $t, 'Ann' );
		vault_enquiry( 'divi', $t + 20, 'Bob' );
		vault_refused( 'cf7', $t, 'divi', $t + 20 );
		same( "$by has the same Ann as Form Vault: each one once, with the time of Form Vault", array( 2, 0, array( 3, 20 ) ), $all() );
		vault_site();
		vault_form();
		vault_enquiry( 'cf7', $t + 20, 'Ann', 'Hello', array( 'mark' => 'sent' ) );
		vault_enquiry( $by, $t + 19, 'Ann' );
		vault_enquiry( 'old', $t, 'Bob' );
		vault_refused( $t );
		same( "$by: the email of Ann went out, the one of Bob failed. Ann gets no mark", array( 1, 1, array() ), $all() );
		vault_site();
		vault_form();
		vault_enquiry( 'divi', $t, 'Ann' );
		vault_enquiry( $by, $t, 'Bob' );
		vault_refused( 'cf7', $t + 1 );
		same( "$by: two people in the same second, and the record says that the email of Contact Form 7 failed: only Bob", array( 1, 1, array() ), $all() );
		vault_site();
		vault_form();
		vault_enquiry( 'divi', $t, 'Ann' );
		vault_enquiry( $by, $t, 'Bob' );
		vault_refused( 'other', $t + 1 );
		same( "$by: the same, and the record does not know the form: both are possible", array( array( 0, 0, array() ), 2 ), array( $all(), get_option( GuardNgin_Vault_Work::PAST )['maybe'] ) );
	}
	// The code of these plugins was read: quotation marks and slashes, a list of ticked boxes, and a file.
	foreach ( array(
		'cfdb7'    => array( 'your-boxes' => array( 'One', 'Two' ), 'your-filecfdb7_file' => '1700000000ab-your-file-cv.pdf', 'your-empty' => '' ),
		'flamingo' => array( '_field_your-boxes' => serialize( array( 'One', 'Two' ) ), '_field_your-file' => str_repeat( 'a1', 32 ), '_field_your-empty' => '', '_fields' => serialize( array( 'your-name' => null ) ) ),
	) as $by => $add ) {
		foreach ( array( "I'm \"here\" 1/2 a < b\n\nBye" => 1, 'Another text' => 2 ) as $text => $n ) {
			vault_site();
			vault_form();
			vault_enquiry( 'cf7', $t + 3, 'Ann', "I'm \"here\" 1/2 a < b\n\nBye", array( 'add' => array( 'your-boxes' => array( 'One', 'Two' ), 'your-file' => 'cv.pdf' ) ) );
			vault_enquiry( $by, $t, 'Ann', $text, array( 'add' => $add ) );
			vault_refused( 'cf7', $t, $t + 3 );
			same( "$by with everything in it, " . ( 1 === $n ? 'the same text' : 'another text' ), $n, $all()[0] );
		}
	}
	vault_site();
	vault_form();
	vault_enquiry( 'divi', $t, 'Ann', 'Hello', array( 'mark' => 'sent' ) );
	vault_enquiry( 'flamingo', $t, 'Bob' );
	vault_refused( 'cf7', $t + 1 );
	same( 'only the one in Flamingo failed: Form Vault gets no mark for a second in which it has somebody else', array( 1, 1, array() ), $all() );
	vault_site();
	vault_form();
	vault_enquiry( 'cf7', $t, 'Yes' );
	$GLOBALS['wpdb']->run( "UPDATE wp_dfv_submissions SET fields = '{\"q\":\"Yes\"}'" );
	vault_enquiry( 'flamingo', $t + 5, 'Ann', 'Yes' );
	vault_refused( 'cf7', $t, $t + 5 );
	same( 'one short answer in common is not the same person', array( 2, 1, array( 0 ) ), $all() );
	vault_site();
	vault_form();
	vault_enquiry( 'cf7', $t + 12, 'Ann' );
	vault_enquiry( 'flamingo', $t + 8, 'Ann', 'Hello', array( 'add' => array( '_field_agreed' => 'Yes' ) ) );
	vault_enquiry( 'cf7', $t + 1007, 'Bob' );
	vault_enquiry( 'flamingo', $t + 1014, 'Bob' );
	vault_refused( 'cf7', $t + 8, $t + 12, $t + 1007, $t + 1014 );
	same( 'a few seconds apart, Flamingo has one field more', array( 2, 0, array( 12, 1007 ) ), $all() );
	vault_site();
	vault_form();
	vault_enquiry( 'cf7', $t + 12, 'Ann' );
	vault_enquiry( 'flamingo', $t + 12, 'Ann' );
	vault_enquiry( 'flamingo', $t + 42, 'Ann' );
	vault_refused( 'cf7', $t + 12, $t + 42 );
	same( 'she sent the same text twice, Form Vault has only the first one', array( 2, 1, array( 12 ) ), $all() );
	vault_site();
	vault_form();
	vault_enquiry( 'cf7', $t + 12, 'Ann' );
	vault_enquiry( 'flamingo', $t + 112, 'Ann' );
	vault_refused( 'cf7', $t + 12, $t + 112 );
	same( 'the same text after 100 seconds is another enquiry', array( 2, 1, array( 12 ) ), $all() );
	vault_site();
	vault_form();
	vault_enquiry( 'cf7', $t, 'Ann' );
	$GLOBALS['wpdb']->run( "UPDATE wp_dfv_submissions SET fields = '{}'" );
	vault_enquiry( 'old', $t + 5, 'Bob', '', array( 'raw' => '' ) );
	vault_refused( 'cf7', $t, 'divi', $t + 5 );
	same( 'nobody can read either of them: two', array( 2, 1, array( 0 ) ), $all() );
	vault_site();
	vault_form();
	vault_enquiry( 'divi', $t, 'Ann' );
	$GLOBALS['wpdb']->run( "UPDATE wp_dfv_submissions SET fields = '{\"email\":\"failed\"}'" );
	vault_refused();
	same( 'a visitor wrote "failed" where his address belongs', array( 0, 0, array() ), $all() );
	vault_site();
	vault_form();
	for ( $i = 0; $i < 120; $i++ ) {
		vault_enquiry( 'divi', $t + 11 + $i % 30, "Robot$i", 'x' );
	}
	vault_enquiry( 'divi', $t + 50, 'Ann' );
	for ( $i = 0; $i < 120; $i++ ) {
		vault_enquiry( 'divi', $t + 61 + $i % 20, "Machine$i", 'x' );
	}
	vault_enquiry( 'cfdb7', $t + 50, 'Ann' );
	vault_refused( $t + 50 );
	$all();
	$r = get_option( GuardNgin_Vault_Work::PAST );
	same( 'Ann among 240 robots in one minute: she counts once, and nobody can say whose email it was', array( 0, 241 ), array( $r['n'], $r['maybe'] + $r['clean'] + $r['before'] + $r['other'] ) );
	vault_site();
	vault_form();
	vault_enquiry( 'old', $t, 'Ann' );
	vault_refused( $t );
	$all();
	vault_enquiry( 'cf7', $t + 40, 'Bob' );
	GuardNgin_Vault::again();
	same( 'compared again: the line of Ann does not go to Bob, who came later', array( 1, 1, array() ), $all() );
	// "Sent" is for one enquiry only.
	vault_site();
	vault_form();
	vault_enquiry( 'cfdb7', $t, 'Ann' );
	$GLOBALS['wpdb']->run( "CREATE TABLE wp_fsmpt_email_logs ( id INTEGER PRIMARY KEY, status TEXT, created_at TEXT, `to` TEXT DEFAULT 'client@example.com' )" );
	$GLOBALS['wpdb']->run( "INSERT INTO wp_fsmpt_email_logs ( status, created_at ) VALUES ( 'sent', ? )", array( gmdate( 'Y-m-d H:i:s', $t ) ) );
	$all();
	same( 'the one that went out is not in Form Vault: no word to it', array(), $GLOBALS['fv']['sent'] );
	foreach ( array( 'one' => 1, 'two' => 0 ) as $how => $n ) {
		vault_site();
		vault_form();
		$GLOBALS['wpdb']->run( "UPDATE wp_posts SET post_content = '[et_pb_contact_form email=\"client@example.com\"]' WHERE ID = 7" );
		vault_enquiry( 'divi', $t, 'Ann' );
		'two' === $how && vault_enquiry( 'cf7', $t, 'Bob' );
		$GLOBALS['wpdb']->run( "CREATE TABLE wp_fsmpt_email_logs ( id INTEGER PRIMARY KEY, status TEXT, created_at TEXT, `to` TEXT DEFAULT 'client@example.com' )" );
		$GLOBALS['wpdb']->run( "INSERT INTO wp_fsmpt_email_logs ( status, created_at ) VALUES ( 'sent', ? )", array( gmdate( 'Y-m-d H:i:s', $t ) ) );
		GuardNgin_Vault_Work::past();
		same( "a record of one email that went out, $how in this second", $n, count( $GLOBALS['fv']['sent'] ) );
	}
} );

group( 'vault: old enquiries, and nobody presses the button for weeks', static function () {
	$old = 'sb_divi_contact_form_db/sb_divi_contact_form_db.php';
	$V   = 'GuardNgin_Vault';
	is_dir( WP_PLUGIN_DIR . '/sb_divi_contact_form_db' ) || mkdir( WP_PLUGIN_DIR . '/sb_divi_contact_form_db', 0777, true );
	file_put_contents( WP_PLUGIN_DIR . "/$old", '<?php' );
	vault_site();
	$V::init();
	$db = $GLOBALS['wpdb'];
	$t  = time() - 60 * DAY_IN_SECONDS;
	update_option( 'active_plugins', array( 'form-vault/form-vault.php', $old ) );
	$both = array();
	for ( $i = 0; $i < 6; $i++ ) { // 0 to 5: the emails of 0, 1 and 2 failed. 5: two people in the same second.
		vault_enquiry( 'old', $t + $i * 1000, "Old$i" );
		vault_enquiry( 'old', $t + $i * 1000, 5 === $i ? 'Other' : "Old$i" );
		$i < 3 && vault_refused( $t + $i * 1000 - 2 );
	}
	$GLOBALS['fv']['import'] = array( 'found' => 12 ) + $GLOBALS['fv']['import'];
	$words = static function () {
		$p = array_column( vault_points( 'past', 'unsent', 'old' ), 'title', 'id' );
		ksort( $p );
		return $p;
	};
	$first = $words();
	same( 'the first day', array( 'vault-old' => 'Old enquiries that are not in Form Vault yet: 12', 'vault-past' => '3 enquiries since ' . wp_date( 'j F Y', $t ) . ' were saved but not sent by email', 'vault-uncovered' => 'Not known for 4 enquiries: the record of emails does not cover their time' ), $first );
	$save = static function ( $n ) use ( $t, $V ) { // Both plugins keep a new one, the old plugin twice.
		$at = $t + 1000000 + $n * 1000;
		vault_enquiry( 'divi', $at, "New$n" );
		vault_enquiry( 'old', $at + 1, "New$n" );
		vault_enquiry( 'old', $at + 1, "New$n" );
		$V::sent( array( 'to' => 'client@example.com' ) );
		$V::captured( 100 + $n, array( 'is_spam' => 0, 'fields' => array( 'email' => "new$n@example.com" ) ) );
	};
	for ( $n = 0; $n < 20; $n++ ) {
		$save( $n );
		$words();
	}
	$GLOBALS['fv']['import']['found'] = 52;
	same( 'three weeks later: the same points, and nothing was moved by itself', array( array( 'vault-old' => 'Old enquiries that are not in Form Vault yet: 52' ) + $first, 0, true, false ), array( $words(), $GLOBALS['fv']['import']['moved'], is_plugin_active( $old ), wp_next_scheduled( $V::TIMER ) ) );
	update_option( GuardNgin_Vault_Work::PAST, array( 'marked' => array() ) + get_option( GuardNgin_Vault_Work::PAST ) );
	$words();
	$r = get_option( GuardNgin_Vault_Work::PAST );
	same( 'compared again meanwhile: what both plugins have counts once', array( 3, 3 ), array( $r['n'], $r['out'] ) );

	// The mail plugin is deleted with its record. Then somebody presses the button.
	$db->run( 'DROP TABLE wp_easywpsmtp_debug_events' );
	update_option( GuardNgin_Vault_Work::PAST, array( 'marked' => array() ) + get_option( GuardNgin_Vault_Work::PAST ) );
	$db->run( "DELETE FROM wp_posts WHERE post_date_gmt = ?", array( gmdate( 'Y-m-d H:i:s', $t + 2000 ) ) );
	same( 'the record is gone, and somebody deleted one in the old plugin: the points stay, and nobody knows it for the new ones', array( 'vault-old' => 'Old enquiries that are not in Form Vault yet: 52', 'vault-past' => $first['vault-past'], 'vault-uncovered' => 'Not known for 24 enquiries: the record of emails does not cover their time' ), $words() );
	same( 'the one that was deleted, too', array( 3, 3, $t + 2000 ), array( get_option( GuardNgin_Vault_Work::PAST )['n'], get_option( GuardNgin_Vault_Work::PAST )['out'], get_option( GuardNgin_Vault_Work::PAST )['out_last'] ) );
	for ( $i = 0; $i < 6; $i++ ) {
		vault_enquiry( 'legacy', $t + $i * 1000, "Old$i" );
		vault_enquiry( 'legacy', $t + $i * 1000, 5 === $i ? 'Other' : "Old$i" );
	}
	$GLOBALS['fv']['import'] = array( 'moved' => 52, 'done' => true, 'complete' => true ) + $GLOBALS['fv']['import'];
	update_option( 'active_plugins', array( 'form-vault/form-vault.php' ) );
	$GLOBALS['fv']['marked'] = array();
	do_action( 'form_vault_import_complete' );
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 3, 'first' => $t, 'last' => $t + 2000 );
	same( 'moved: only Form Vault counts them now', array( 'vault-old' => 'All old enquiries are in Form Vault: 52', 'vault-past' => '3 enquiries were compared with the record of failed emails', 'vault-uncovered' => 'Not known for 24 enquiries: the record of emails does not cover their time', 'vault-unsent' => 'Enquiries that were saved, but nobody got the email: 3' ), $words() );
	same( 'and it knows which ones, also without the record', array( $t, $t + 1000, $t + 2000 ), vault_marked() );
	$r = get_option( GuardNgin_Vault_Work::PAST );
	same( 'nothing is outside now', array( 3, 0, array() ), array( $r['n'], $r['out'], $r['times'] ) );
	wipe( WP_PLUGIN_DIR . '/sb_divi_contact_form_db' );
} );

group( 'vault: Form Vault 2.0.0 has none of the new functions', static function () {
	same( 'everything on one website', vault_everything_is(), vault_everything() );
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/run.php' ) . ' vault-inside 2>&1' );
	same( 'the same when Form Vault runs from another folder', 1, preg_match( '~^\d+ passed, 0 failed\s*$~', $out ) ? 1 : $out );
	$code = "define( 'ABSPATH', '/' ); function form_vault_status() { return array( 'healthy' => true ); } require " . var_export( GUARDNGIN_DIR . 'includes/class-guardngin-vault-link.php', true ) . "; var_dump( GuardNgin_Vault_Link::there() );";
	same( 'its functions are enough, without the constant of its version', 'bool(true)', trim( shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) ) ) );
	$names = array( 'Vault_Link', 'Vault', 'Vault_Install', 'Vault_Past', 'Vault_Work', 'Way' );
	$code  = "error_reporting( -1 ); define( 'ABSPATH', '/' ); require " . var_export( GUARDNGIN_DIR . 'includes/class-guardngin-runner.php', true ) . '; foreach ( ' . var_export( $names, true ) . " as \$c ) { echo (int) class_exists( 'GuardNgin_' . \$c, false ); }";
	same( 'the request that updates GuardNgin from 1.3 has the old list of files: the runner brings the new classes along', str_repeat( '1', count( $names ) ), trim( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 -r ' . escapeshellarg( $code ) ) ) );
	$copy = ABSPATH . 'copy/';
	foreach ( array( 'includes', 'admin', 'tests' ) as $dir ) {
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( GUARDNGIN_DIR . $dir, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
			$to = $copy . str_replace( '\\', '/', substr( $f->getPathname(), strlen( GUARDNGIN_DIR ) ) );
			is_dir( dirname( $to ) ) || mkdir( dirname( $to ), 0777, true );
			copy( $f->getPathname(), $to );
		}
	}
	copy( GUARDNGIN_DIR . 'guardngin.php', $copy . 'guardngin.php' );
	copy( GUARDNGIN_DIR . 'uninstall.php', $copy . 'uninstall.php' );
	unlink( $copy . 'includes/class-guardngin-vault-install.php' );
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $copy . 'tests/run.php' ) . ' vault-inside 2>&1' );
	same( 'and when the file of the installation is deleted', 1, preg_match( '~^\d+ passed, 0 failed\s*$~', $out ) ? 1 : $out );
	wipe( rtrim( $copy, '/' ) );
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/run.php' ) . ' vault-none 2>&1' );
	same( 'no function of Form Vault at all', 1, preg_match( '~^\d+ passed, 0 failed\s*$~', $out ) ? 1 : $out );
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/run.php' ) . ' vault-light 2>&1' );
	same( 'a request of a visitor', 1, preg_match( '~^\d+ passed, 0 failed\s*$~', $out ) ? 1 : $out );
	foreach ( array( '' => 4, ',file_get_contents' => 8 ) as $too => $n ) {
		$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . " -d disable_functions=glob,opendir,md5_file,hash_file,filesize$too " . escapeshellarg( __DIR__ . '/run.php' ) . ' vault-nofiles 2>&1' );
		same( "the hosting company has switched off functions for files$too", "$n passed, 0 failed", trim( $out ) );
	}
	foreach ( array( '2.2.9', '2.3.0' ) as $version ) {
		$out = (string) shell_exec( "FV_VERSION=$version " . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/run.php' ) . ' vault-23 2>&1' );
		same( "the files of visitors, Form Vault $version", 1, preg_match( '~^\d+ passed, 0 failed\s*$~', $out ) ? 1 : $out );
	}
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/run.php' ) . ' vault-readonly 2>&1' );
	same( 'a check that may not write', 1, preg_match( '~^\d+ passed, 0 failed\s*$~', $out ) ? 1 : $out );
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/run.php' ) . ' vault-old 2>&1' );
	same( 'everything works without them', 1, preg_match( '~^\d+ passed, 0 failed\s*$~', $out ) ? 1 : $out );
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/run.php' ) . ' vault-21 2>&1' );
	same( 'Form Vault 2.1: only the import waits for its update', 1, preg_match( '~^\d+ passed, 0 failed\s*$~', $out ) ? 1 : $out );
} );

group( 'vault: the past, nothing to find', static function () {
	vault_site();
	same( 'no record of any mail plugin: silent', array(), vault_points( 'past' ) );
	vault_site();
	$at  = gmdate( 'Y-m-d H:i:s', 1700000000 );
	$log = static function () {
		$GLOBALS['wpdb']->run( "CREATE TABLE wp_wpmailsmtp_debug_events ( id INTEGER PRIMARY KEY, event_type INTEGER, created_at TEXT, initiator TEXT DEFAULT '" . vault_code( 'divi' ) . "' )" );
	};
	$log();
	vault_enquiry( 'old', 1700000000, 'Ann' );
	$p = vault_points( 'past' );
	same( 'a record without a line does not say when it began: not known, and no word that no email failed', array( array( 'vault-uncovered' ), 'info', 'Not known for 1 enquiry: the record of emails does not cover their time' ), array( array_keys( $p ), $p['vault-uncovered']['status'], $p['vault-uncovered']['title'] ) );
	vault_site();
	$log();
	$GLOBALS['wpdb']->run( 'INSERT INTO wp_wpmailsmtp_debug_events ( event_type, created_at ) VALUES ( 0, ? )', array( $at ) );
	$GLOBALS['wpdb']->run( "INSERT INTO wp_posts ( post_type, post_date, post_date_gmt ) VALUES ( 'divi_cf_db', ?, ? )", array( $at, $at ) );
	update_option( GuardNgin_Vault::UNSENT, '2|1700000000|1700000500' );
	same( 'what GuardNgin counted itself is not counted again', 0, GuardNgin_Vault_Work::past()['n'] );
	delete_option( GuardNgin_Vault_Work::PAST );
	delete_option( GuardNgin_Vault::UNSENT );
	same( 'the same without that', '1 enquiry of 14 November 2023 was saved but not sent by email', vault_points( 'past' )['vault-past']['title'] );
} );

group( 'vault: the old plugin', static function () {
	$F     = 'GuardNgin_Fixes';
	$V     = 'GuardNgin_Vault';
	$old   = 'sb_divi_contact_form_db/sb_divi_contact_form_db.php';
	$start = static function ( $import, $slow = true ) use ( $old ) {
		vault_site();
		update_option( 'active_plugins', array( 'form-vault/form-vault.php', $old ) );
		$GLOBALS['fv']['import'] = $import + $GLOBALS['fv']['import'];
		$GLOBALS['fv']['slow']   = $slow;
		GuardNgin_Job::clock();
	};
	is_dir( WP_PLUGIN_DIR . '/sb_divi_contact_form_db' ) || mkdir( WP_PLUGIN_DIR . '/sb_divi_contact_form_db', 0777, true );
	file_put_contents( WP_PLUGIN_DIR . "/$old", '<?php' );
	$start( array( 'found' => 650 ) );
	update_option( GuardNgin_Vault_Work::PAST, array( 'n' => 3, 'marked' => array( 'form_vault_mark_unsent' ), 'first' => 1, 'last' => 2, 'log' => 1, 'told' => 0 ) );
	$p = vault_points( 'old' )['vault-old'];
	same( 'one point with one button', array( 'ask', 'vault-import', 'Old enquiries that are not in Form Vault yet: 650' ), array( $p['status'], $p['fix'], $p['title'] ) );
	same( 'never by itself', false, $F::all()['vault-import']['auto'] );
	$r = $F::apply( 'vault-import' );
	same( 'the first piece, the timer does the rest', array( true, 1, true, 200 ), array( $r['ok'], preg_match( '~200 of 650~', $r['message'] ), (bool) wp_next_scheduled( $V::TIMER ), $GLOBALS['fv']['import']['moved'] ) );
	same( 'the old plugin is still on', true, is_plugin_active( $old ) );
	$p = vault_points( 'old' )['vault-old'];
	same( 'the point says how far it is', array( 'info', 1 ), array( $p['status'], preg_match( '~200 of 650$~', $p['title'] ) ) );
	wp_clear_scheduled_hook( $V::TIMER );
	vault_points( 'old' );
	same( 'PHP died before it planned the next piece: the check does', true, (bool) wp_next_scheduled( $V::TIMER ) );
	$GLOBALS['fv']['busy'] = true;
	$V::go_on();
	same( 'the database is busy: later', array( 2, true ), array( (int) $V::state( 'import' ), (bool) wp_next_scheduled( $V::TIMER ) ) );
	$GLOBALS['fv']['busy'] = false;
	for ( $n = 0; $n < 9 && $V::state( 'import' ); $n++ ) {
		$V::go_on();
	}
	same( 'all of them: now it is off, in three more pieces', array( 650, false, 3, false ), array( $GLOBALS['fv']['import']['moved'], is_plugin_active( $old ), $n, wp_next_scheduled( $V::TIMER ) ) );
	same( 'History says it', array( 'vault-import', 'All 650 old enquiries are in Form Vault. The plugin "Divi Contact Form DB" is off. Nothing in it was deleted.' ), array( GuardNgin_Events::all()[0]['id'], GuardNgin_Events::all()[0]['title'] ) );
	same( 'the look back runs again, so that Form Vault marks them', array(), get_option( GuardNgin_Vault_Work::PAST )['marked'] );
	$r = $F::undo( $F::log()[0]['key'] );
	same( 'undo switches the old one on again', array( true, true, 650 ), array( $r['ok'], is_plugin_active( $old ), $GLOBALS['fv']['import']['moved'] ) );
	$p = vault_points( 'old' )['vault-old'];
	same( 'both on: only information', array( 'info', '' ), array( $p['status'], $p['fix'] ) );

	$start( array( 'found' => 10, 'will_fail' => 2 ), false );
	$F::apply( 'vault-import' );
	same( 'not complete: the old plugin stays on', array( true, 0, 'ask' ), array( is_plugin_active( $old ), $V::state( 'import' ), vault_points( 'old' )['vault-old']['status'] ) );

	// PHP was killed during the click, so nobody wrote down how it went. The timer brings it to its end.
	$start( array( 'found' => 650 ) );
	$F::apply( 'vault-import' );
	update_option( $F::LOG, array( array( 'ok' => false, 'message' => 'PHP stopped during this fix.', 'old' => null, 'new' => null ) + $F::log()[0] ) );
	for ( $n = 0; $n < 9 && $V::state( 'import' ); $n++ ) {
		$V::go_on();
	}
	same( 'killed during the click: the line in the log says how it ended', array( true, 'All 650 old enquiries are in Form Vault. The plugin "Divi Contact Form DB" is off. Nothing in it was deleted.' ), array( $F::log()[0]['ok'], $F::log()[0]['message'] ) );
	same( 'and Undo works', array( true, true ), array( $F::undo( $F::log()[0]['key'] )['ok'], is_plugin_active( $old ) ) );

	$start( array( 'found' => 650, 'will_fail' => 2 ) );
	$F::apply( 'vault-import' );
	for ( $n = 0; $n < 9 && $V::state( 'import' ); $n++ ) {
		$V::go_on();
	}
	same( 'the timer comes to an end that is not complete: History says that, too', 'Moved: 648. Not possible for 2, so the plugin "Divi Contact Form DB" stays on.', GuardNgin_Events::all()[0]['title'] );
	same( 'and the log', array( false, 'Moved: 648. Not possible for 2, so the plugin "Divi Contact Form DB" stays on.' ), array( $F::log()[0]['ok'], $F::log()[0]['message'] ) );

	$start( array( 'found' => 650 ) );
	$F::apply( 'vault-import' );
	$F::undo( $F::log()[0]['key'] );
	$V::go_on();
	same( 'undo in the middle stops it', array( 200, true, false ), array( $GLOBALS['fv']['import']['moved'], is_plugin_active( $old ), wp_next_scheduled( $V::TIMER ) ) );

	$start( array( 'found' => 650 ) );
	$V::keep( array( 'import' => 1 ) );
	$GLOBALS['fv']['busy'] = true;
	for ( $n = 0; $n < 99 && $V::state( 'import' ); $n++ ) {
		$V::go_on();
	}
	same( 'the database never answers: it ends, the old plugin stays on', array( true, true, false ), array( $n < 40, is_plugin_active( $old ), wp_next_scheduled( $V::TIMER ) ) );

	// PHP was killed in the middle of a piece: Form Vault counts only at the end of a piece, and its lock stays for 5 minutes.
	$start( array( 'found' => 650 ) );
	$V::keep( array( 'import' => 30 ) );
	$GLOBALS['fv']['busy'] = true;
	for ( $n = 0; $n < 123; $n++ ) {
		vault_enquiry( $n < 120 ? 'legacy' : 'divi', time() - $n * 1000, "P$n" );
	}
	update_option( 'dfv_import.lock', time() - 60 );
	$say = 'Moved so far: 120 of 650. The rest goes on by itself in a few minutes. You can close this page.';
	same( 'the number is the one of the enquiries in Form Vault', array( $say, 'The old enquiries are being moved into Form Vault: 120 of 650' ), array( GuardNgin_Vault_Work::move(), vault_points( 'old' )['vault-old']['title'] ) );
	$V::go_on();
	$V::go_on();
	same( 'waiting for the lock is no try', array( 30, true ), array( (int) $V::state( 'import' ), (bool) wp_next_scheduled( $V::TIMER ) ) );
	$V::keep( array( 'import' => 31 ) );
	same( 'and never the end', $say, GuardNgin_Vault_Work::move() );
	foreach ( array( 'over' => -301, 'of this step itself' => 5, 'from the future' => 9999 ) as $name => $x ) {
		$V::keep( array( 'import' => 29 ) );
		update_option( 'dfv_import.lock', time() + $x );
		GuardNgin_Vault_Work::move();
		same( "the lock is $name: that was a try", 30, (int) $V::state( 'import' ) );
	}
	$GLOBALS['fv']['busy'] = false;
	delete_option( 'dfv_import.lock' );
	same( 'the next piece: its number is the larger one now', 1, preg_match( '~^Moved so far: 200 of 650~', GuardNgin_Vault_Work::move() ) );
	$V::keep( array( 'import' => 0 ) );
	$GLOBALS['fv']['import'] = array( 'found' => 90, 'moved' => 60 ) + $GLOBALS['fv']['import'];
	same( 'started a second time in Form Vault: never more than there are', 'The import of old enquiries is not finished: 90 of 90', vault_points( 'old' )['vault-old']['title'] );
	$GLOBALS['wpdb']->sick              = 'dfv_submissions';
	$GLOBALS['wpdb']->last_error        = '';
	$GLOBALS['fv']['status']['healthy'] = false;
	same( 'Form Vault cannot save: no question to its table', array( 60, '' ), array( GuardNgin_Vault_Link::moved( array( 'found' => 90, 'moved' => 60 ) ), $GLOBALS['wpdb']->last_error ) );
	wipe( WP_PLUGIN_DIR . '/sb_divi_contact_form_db' );
} );

group( 'vault: two old plugins', static function () {
	$F    = 'GuardNgin_Fixes';
	$V    = 'GuardNgin_Vault';
	$W    = 'GuardNgin_Vault_Work';
	$divi = 'sb_divi_contact_form_db/sb_divi_contact_form_db.php';
	$cf7  = 'advanced-cf7-db/advanced-cf7-db.php';
	$D    = 'Divi Contact Form DB';
	$A    = 'Advanced CF7 DB';
	$site = static function ( $on, $import ) {
		vault_site();
		update_option( 'active_plugins', array_merge( array( 'form-vault/form-vault.php' ), $on ) );
		$GLOBALS['fv']['import'] = $import + $GLOBALS['fv']['import'];
		GuardNgin_Job::clock();
	};
	$old  = static function () {
		$p = vault_points( 'old' );
		return $p ? array( $p['vault-old']['status'], $p['vault-old']['title'], $p['vault-old']['detail'], $p['vault-old']['fix'] ) : array();
	};
	$on   = static function () {
		return array_values( array_diff( get_option( 'active_plugins' ), array( 'form-vault/form-vault.php' ) ) );
	};
	foreach ( array( $divi, $cf7 ) as $file ) {
		is_dir( dirname( WP_PLUGIN_DIR . "/$file" ) ) || mkdir( dirname( WP_PLUGIN_DIR . "/$file" ), 0777, true );
		file_put_contents( WP_PLUGIN_DIR . "/$file", '<?php' );
	}

	// Both at once.
	$site( array( $cf7, $divi ), array( 'found' => 30, 'plugins' => array( $D, $A ) ) );
	same( 'both: one point, one button', array( 'ask', 'Old enquiries that are not in Form Vault yet: 30', 'They are in the plugins "Divi Contact Form DB" and "Advanced CF7 DB". The button copies them and then switches the old plugins off. Nothing is deleted, and Undo switches them on again.', 'vault-import' ), $old() );
	$r = $F::apply( 'vault-import' );
	same( 'both: off, and it says which ones', array( true, 'All 30 old enquiries are in Form Vault. The plugins "Divi Contact Form DB" and "Advanced CF7 DB" are off. Nothing in them was deleted.', array() ), array( $r['ok'], str_replace( '"Advanced CF7 DB" and "Divi Contact Form DB"', '"Divi Contact Form DB" and "Advanced CF7 DB"', $r['message'] ), $on() ) );
	same( 'both: the point after it', array( 'ok', 'All old enquiries are in Form Vault: 30', 'The plugins "Divi Contact Form DB" and "Advanced CF7 DB" are off.', '' ), $old() );
	$r = $F::undo( $F::log()[0]['key'] );
	$b = $on();
	sort( $b );
	same( 'both: Undo', array( true, array( $cf7, $divi ), 1 ), array( $r['ok'], $b, preg_match( '~^The plugins ".+" and ".+" are on again\. The enquiries that were copied stay~', $r['message'] ) ) );
	same( 'both: still on', array( 'info', '', 'All their enquiries are in Form Vault. They are not needed any more: you can switch them off under Plugins.' ), array( $old()[0], $old()[3], $old()[2] ) );

	// One of the two is finished, the other one is not: nobody is switched off.
	$site( array( $cf7, $divi ), array( 'found' => 30, 'will_fail' => 2, 'plugins' => array( $D, $A ) ) );
	$r = $F::apply( 'vault-import' );
	same( 'one of two is not complete: both stay on', array( 'Moved: 28. Not possible for 2, so the plugins "Advanced CF7 DB" and "Divi Contact Form DB" stay on.', array( $cf7, $divi ) ), array( $r['message'], $on() ) );
	same( 'and the point', array( 'ask', 'Old enquiries that could not be moved into Form Vault: 2', 'Moved: 28. These stay in the plugins "Divi Contact Form DB" and "Advanced CF7 DB". Press "Need help?" and tell us, and do not delete these plugins.', 'vault-import' ), $old() );

	// Both are on, but only one has enquiries: the other one stays as it is.
	$site( array( $cf7, $divi ), array( 'found' => 5, 'plugins' => array( $A ) ) );
	same( 'only one has some', 'They are in the plugin "Advanced CF7 DB". The button copies them and then switches the old plugin off. Nothing is deleted, and Undo switches it on again.', $old()[2] );
	$r = $F::apply( 'vault-import' );
	same( 'only this one goes off', array( 'All 5 old enquiries are in Form Vault. The plugin "Advanced CF7 DB" is off. Nothing in it was deleted.', array( $divi ) ), array( $r['message'], $on() ) );
	same( 'the other one has none', array( 'info', 'The old plugin "Divi Contact Form DB" is still on', 'It has no enquiries. It is not needed any more: you can switch it off under Plugins.', '' ), $old() );
	// Later the other one has some, too. Undo knows both.
	$GLOBALS['fv']['import'] = array( 'found' => 9, 'complete' => false, 'done' => false, 'plugins' => array( $D, $A ) ) + $GLOBALS['fv']['import'];
	same( 'one is off already: only the other one goes off', 'They are in the plugins "Divi Contact Form DB" and "Advanced CF7 DB". The button copies them and then switches the plugin "Divi Contact Form DB" off. Nothing is deleted, and Undo switches it on again.', $old()[2] );
	$F::apply( 'vault-import' );
	same( 'both are off now', array(), $on() );
	wipe( dirname( WP_PLUGIN_DIR . "/$divi" ) );
	$r = $F::undo( $F::log()[0]['key'] );
	same( 'Undo, one was deleted meanwhile: the other one comes back, and it says so', array( false, 'The plugin "Advanced CF7 DB" is on again. The plugin "Divi Contact Form DB" could not be switched on: It was deleted.', array( $cf7 ) ), array( $r['ok'], $r['message'], $on() ) );

	// The plugin is gone, its tables are left.
	$site( array(), array( 'found' => 12, 'plugins' => array( $A ) ) );
	same( 'tables of a deleted plugin: a click of a person, and no word about switching off', array( 'ask', 'Old enquiries that are not in Form Vault yet: 12', 'They are from the plugin "Advanced CF7 DB", which is not on any more. The button copies them. Nothing is deleted.', 'vault-import' ), $old() );
	same( 'never by itself', array( false, 'ask' ), array( $F::all()['vault-import']['auto'], $F::judge( vault_points( 'old' )['vault-old'] )['status'] ) );
	$r = $F::apply( 'vault-import' );
	same( 'moved', array( true, 'All 12 old enquiries are in Form Vault.' ), array( $r['ok'], $r['message'] ) );
	$r = $F::undo( $F::log()[0]['key'] );
	same( 'Undo has nothing to switch on', array( true, 0 ), array( $r['ok'], strpos( $r['message'], 'Moving has stopped.' ) ) );
	$site( array(), array( 'found' => 12, 'will_fail' => 1, 'plugins' => array( $D, $A ) ) );
	$r = $F::apply( 'vault-import' );
	same( 'gone, and one cannot be moved', 'Moved: 11. Not possible for 1. Nothing was deleted: what the plugins "Divi Contact Form DB" and "Advanced CF7 DB" left is still in the database.', $r['message'] );
	same( 'gone, and the point', array( 'info', 'Moved: 11. These are only in what the plugins "Divi Contact Form DB" and "Advanced CF7 DB" left in the database. Press "Need help?" and tell us, and do not delete that.' ), array( $old()[0], $old()[2] ) );

	// Form Vault is off or old: both plugins are known all the same.
	same( 'folders', array( $cf7 => $A, $divi => $D, 'contact-form-db-divi/x.php' => $D ), ( static function () use ( $W, $cf7, $divi ) {
		update_option( 'active_plugins', array( 'a/advanced-cf7-db.php', $cf7, $divi, 'contact-form-db-divi/x.php', 'advanced-cf7-db-pro/x.php' ) );
		return $W::old_plugins();
	} )() );
	mkdir( dirname( WP_PLUGIN_DIR . "/$divi" ) );
	file_put_contents( WP_PLUGIN_DIR . "/$divi", '<?php' );
	$site( array( $divi ), array( 'found' => 4 ) );
	$F::apply( 'vault-import' );
	same( 'after Undo nothing is left to switch on', array( true, array() ), array( $F::undo( $F::log()[0]['key'] )['ok'], $V::state( 'old' ) ) );

	// Not in the whole network: another website there can still need it.
	$site( array( $cf7 ), array( 'found' => 4, 'plugins' => array( $A ) ) );
	$F::apply( 'vault-import' );
	same( 'only on this website', array( array(), false ), array( $on(), $GLOBALS['wide'] ) );
	$site( array( $cf7, $divi ), array( 'found' => 4, 'plugins' => array( $D, $A ) ) );
	$GLOBALS['sticks'] = array( $divi );
	same( 'one of them cannot be switched off', array( 'All 4 old enquiries are in Form Vault. The plugin "Advanced CF7 DB" is off. Nothing in it was deleted. The plugin "Divi Contact Form DB" is still on: switch it off under Plugins.', array( $divi ) ), array( $F::apply( 'vault-import' )['message'], $on() ) );
	// Switched off by an earlier import, deleted since then, and now a new import: Undo does not look for it.
	$site( array( $divi ), array( 'found' => 4 ) );
	$V::keep( array( 'old' => array( 'gone/gone.php', $cf7 ) ) );
	$F::apply( 'vault-import' );
	same( 'only those that are still there', array( $cf7, $divi ), $V::state( 'old' ) );
	// Two plugins of one family have one name.
	$site( array( $divi, 'contact-form-db-divi/x.php' ), array( 'found' => 4, 'plugins' => array( $D ) ) );
	same( 'one name is said once', 'All 4 old enquiries are in Form Vault. The plugin "Divi Contact Form DB" is off. Nothing in it was deleted.', $F::apply( 'vault-import' )['message'] );

	// Two could not be moved, and then somebody deleted all that was there. Nobody can do anything about it any more.
	$site( array( $divi ), array( 'found' => 0, 'plugins' => array(), 'moved' => 3, 'left' => 2, 'done' => true ) );
	same( 'what could not be moved was deleted', array( 'info', 'The old plugin "Divi Contact Form DB" is still on', 'It has no enquiries. It is not needed any more: you can switch it off under Plugins.', '' ), $old() );
	// The database does not answer: no names at all.
	foreach ( array( array( $divi ), array() ) as $on_now ) {
		$site( $on_now, array( 'found' => 0, 'will_fail' => 2, 'plugins' => array(), 'readable' => false, 'left' => 2 ) );
		$r = $F::apply( 'vault-import' );
		for ( $n = 0; $n < 60 && wp_next_scheduled( $V::TIMER ); $n++ ) {
			$V::go_on();
		}
		same( 'no names: no empty quotes, on: ' . count( $on_now ), array( $on_now, false, false ), array( $on(), strpos( $F::log()[0]['message'], '""' ), wp_next_scheduled( $V::TIMER ) ) );
	}

	$site( array(), array( 'found' => 0, 'plugins' => array(), 'readable' => false ) );
	$V::keep( array( 'import' => 31 ) );
	$GLOBALS['fv']['busy'] = true;
	same( 'it never answered: nobody can say that there are none', 'The database did not answer, again and again. Nothing is lost. Try it again later.', $W::move() );

	// "Move the old enquiries first" stands only where there is something to move.
	$first = static function () {
		return array( vault_call( 'GuardNgin_Check_Vault', 'where', 0 ), vault_call( 'GuardNgin_Check_Vault', 'outside' ) );
	};
	$open  = 'Open Form Vault, choose the filter "Not sent by email", and answer the people on the list.';
	$yes   = array( $open . ' Move the old enquiries into Form Vault first, see below.', 'They are not in Form Vault yet: move the old enquiries first, see below.' );
	$no    = array( $open, 'They are not in Form Vault. Look for them where the form keeps them, and answer these people.' );
	$site( array(), array( 'found' => 4, 'plugins' => array( $A ) ) );
	same( 'the plugin is gone, its enquiries wait', $yes, $first() );
	$site( array( $divi ), array( 'found' => 4, 'moved' => 4, 'complete' => true, 'done' => true ) );
	same( 'all are in, the plugin is still on', $no, $first() );
	wipe( dirname( WP_PLUGIN_DIR . "/$cf7" ) );
	wipe( dirname( WP_PLUGIN_DIR . "/$divi" ) );
} );

group( 'vault: the look back and Advanced CF7 DB', static function () {
	$A   = 'Advanced CF7 DB';
	$t   = 1735689600;
	$ref = static function ( $n ) {
		return array( 'add' => array( '_legacy_ref' => "cf7db:advanced-cf7-db:$n" ) );
	};
	// In the same second: Ann used a form of Contact Form 7, Bob a Divi form that is not moved yet.
	vault_site();
	vault_enquiry( 'legacy', $t, 'Ann', 'Hello', $ref( 1 ) );
	vault_enquiry( 'old', $t, 'Bob' );
	vault_form();
	vault_refused( 'cf7', $t, 'divi', $t );
	$r = GuardNgin_Vault_Work::past();
	same( 'one from each plugin in one second: two people', array( 2, 1 ), array( $r['n'], $r['out'] ) );
	vault_enquiry( 'legacy', $t, 'Bob', 'Hello', array( 'add' => array( '_legacy_ref' => 'cpt:divi_cf_db:7' ) ) );
	GuardNgin_Vault::again();
	$r = GuardNgin_Vault_Work::past();
	same( 'both moved: still two', array( 2, 0 ), array( $r['n'], $r['out'] ) );

	// Its tables are not read. So nobody may say that there is no lost enquiry in them.
	$tables = static function () use ( $t ) {
		vault_site();
		$GLOBALS['wpdb']->run( 'CREATE TABLE wp_cf7_vdata_entry ( id INTEGER PRIMARY KEY, cf7_id INTEGER, data_id INTEGER, name TEXT, value TEXT )' );
		vault_refused( 'core', $t, $t + 1000 );
		vault_enquiry( 'divi', $t + 500, 'Ann' );
	};
	$say    = static function () {
		return array_column( vault_points( 'past' ), 'title', 'id' );
	};
	$none   = array( 'vault-past' => 'No failed email found on 1 January 2025' );
	$tables();
	same( 'the tables are empty', $none, $say() );
	$GLOBALS['wpdb']->run( "INSERT INTO wp_cf7_vdata_entry ( cf7_id, data_id, name, value ) VALUES ( 5, 1, 'your-name', 'Ann' )" );
	same( 'enquiries in them, Form Vault does not know them: no word', array(), $say() );
	$GLOBALS['fv']['import'] = array( 'found' => 1, 'plugins' => array( $A ) ) + $GLOBALS['fv']['import'];
	same( 'they wait for the button: no word', array(), $say() );
	$GLOBALS['fv']['import'] = array( 'moved' => 1, 'done' => true, 'complete' => true ) + $GLOBALS['fv']['import'];
	same( 'they are in Form Vault', $none, $say() );
	$GLOBALS['fv']['import'] = array( 'found' => 0, 'plugins' => array() ) + $GLOBALS['fv']['import'];
	$GLOBALS['wpdb']->run( 'DELETE FROM wp_cf7_vdata_entry' );
	same( 'the table can be read, and is empty', false, GuardNgin_Vault_Work::unseen() );
	$GLOBALS['wpdb']->sick = 'cf7_vdata_entry LIMIT';
	same( 'the table cannot be read: not known', true, GuardNgin_Vault_Work::unseen() );
	$GLOBALS['wpdb']->sick = '';
	$GLOBALS['wpdb']->run( "INSERT INTO wp_cf7_vdata_entry ( cf7_id, data_id, name, value ) VALUES ( 5, 1, 'your-name', 'Ann' )" );
	$GLOBALS['fv']['import'] = array( 'found' => 1, 'plugins' => array( $A ) ) + $GLOBALS['fv']['import'];
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 0, 'first' => 0, 'last' => 0 );
	vault_enquiry( 'divi', $t + 1, 'Cat' );
	vault_refused( $t + 1 );
	delete_option( GuardNgin_Vault_Work::PAST );
	$all = array( 'vault-past' => 'The enquiries on 1 January 2025 were compared with the record of failed emails' );
	same( 'one failed, and all is compared', $all, $say() );
	$GLOBALS['fv']['import'] = array( 'complete' => false ) + $GLOBALS['fv']['import'];
	same( 'one failed, but not all is compared', array(), $say() );
} );

group( 'vault: only one point asks for the old enquiries', static function () {
	$A    = 'Advanced CF7 DB';
	$say  = static function ( $tables ) {
		$list = array();
		foreach ( $tables as $table ) {
			$GLOBALS['wpdb']->run( "CREATE TABLE IF NOT EXISTS $table ( id INTEGER PRIMARY KEY )" );
			$GLOBALS['wpdb']->run( "INSERT INTO $table DEFAULT VALUES" );
			$list[ $table ] = array( 'data', 'advanced-cf7-db' );
		}
		$out = array();
		foreach ( vault_call( 'GuardNgin_Check_Housekeeping', 'say_gone', $list ) as $i ) {
			$out[] = array( $i['id'], $i['status'], $i['title'], $i['fix'], $i['detail'] );
		}
		return $out;
	};
	$mine = array( 'wp_cf7_vdata', 'wp_cf7_vdata_entry' );
	$team = static function ( $tables ) {
		return array( array( 'house-old-enquiries', 'info', 'Old enquiries of a plugin that is gone', '', implode( ', ', $tables ) . '. The plugin was Advanced CF7 DB. Nothing is deleted. They can be moved into the list of another form plugin, such as Form Vault, and stay here until then.' ) );
	};
	vault_site();
	$GLOBALS['fv']['import'] = array( 'found' => 3 ) + $GLOBALS['fv']['import'];
	same( 'Form Vault found only others: these are for the team', $team( $mine ), $say( $mine ) );
	$GLOBALS['fv']['import'] = array( 'found' => 3, 'plugins' => array( $A ) ) + $GLOBALS['fv']['import'];
	same( 'it can: only the point with the button', array( array(), 'vault-import' ), array( $say( $mine ), vault_points( 'old' )['vault-old']['fix'] ) );
	$other = array( 'wp_2_cf7_vdata' );
	same( 'in a network: the tables of another website stay in the list', $team( $other ), $say( array_merge( $mine, $other ) ) );
	$GLOBALS['fv']['import']['readable'] = false;
	same( 'the database did not answer Form Vault: not silent', $team( $mine ), $say( $mine ) );
	$GLOBALS['fv']['import'] = array( 'readable' => true, 'moved' => 3, 'done' => true, 'complete' => true ) + $GLOBALS['fv']['import'];
	same( 'they are in', array( array( 'house-old-enquiries', 'info', 'The old enquiries of a plugin that is gone are in Form Vault', '', 'wp_cf7_vdata, wp_cf7_vdata_entry. The plugin was Advanced CF7 DB. Nothing in these tables was deleted.' ) ), $say( $mine ) );
	same( 'they are in, but not those of another website: one point', $team( $other ), $say( array_merge( $mine, $other ) ) );
} );

group( 'vault: the form test', static function () {
	vault_site();
	$item = GuardNgin_Tools::item( 'forms-test-5', 'ok', 'Form "x": test sent', 'Emails: 1.' );
	$W    = 'GuardNgin_Vault_Work';
	$r    = $W::tested( $item, 5, 1000, 'mail_sent', false );
	same( 'saved and accepted', array( 'ok', 'Saved: yes, email: accepted. Emails: 1.', array( '5', 1000 ) ), array( $r['status'], $r['detail'], $GLOBALS['fv']['asked'] ) );
	same( 'held', 0, strpos( $W::tested( $item, 5, 1, 'mail_sent', true )['detail'], 'Saved: yes, email: not tested.' ) );
	same( 'refused', 0, strpos( $W::tested( $item, 5, 1, 'mail_failed', false )['detail'], 'Saved: yes, email: refused.' ) );
	$GLOBALS['fv']['test'] = false;
	$r                     = $W::tested( $item, 5, 1, 'mail_sent', false );
	same( 'not saved: a person must look', array( 'ask', 0, 1 ), array( $r['status'], strpos( $r['detail'], 'Saved: no, email: accepted.' ), preg_match( '~did not save it$~', $r['title'] ) ) );
	same( 'a test that a field refused says nothing about it', $item, $W::tested( $item, 5, 1, 'validation_failed', false ) );
	// The whole test, as the button sends it.
	$form = new WPCF7_ContactForm( 5, array( 'text your-name', 'email your-email' ) );
	update_option( GuardNgin_Settings::OPTION, array( 'test_email' => 'test@example.org' ) );
	$GLOBALS['server']     = null;
	$GLOBALS['fv']['test'] = true;
	$GLOBALS['mails']      = array();
	GuardNgin_Formtest::init();
	$r = vault_call( 'GuardNgin_Check_Forms', 'submit', $form, 9 );
	same( 'the real one: the client gets nothing, and the point says both', array( 'ok', 0, '5', array( array( 'test@example.org' ) ) ), array( $r['status'], strpos( $r['detail'], 'Saved: yes, email: accepted.' ), $GLOBALS['fv']['asked'][0], array_column( $GLOBALS['mails'], 'all' ) ) );
} );

/** What the point says. */
function way_point( $dns = array( 'place' => 'here', 'may' => null ), $login = false ) {
	return vault_call( 'GuardNgin_Check_Vault', 'item', GuardNgin_Way::state(), $dns, $login );
}
/** A line in the email log. */
function way_log( $result, $ago = 0, $subject = '[IHTEST www.example.com] x' ) {
	$all   = get_option( GuardNgin_Maillog::OPTION, array() );
	$all[] = array( 'time' => time() - $ago, 'result' => $result, 'to' => '', 'subject' => $subject );
	update_option( GuardNgin_Maillog::OPTION, $all );
}

/** A minute goes by. */
function way_later() {
	$s = get_option( GuardNgin_Way::OPTION );
	foreach ( array( 'since', 'tested', 'said_at', 'free' ) as $k ) {
		$s[ $k ] = $s[ $k ] ? $s[ $k ] - 60 : 0;
	}
	update_option( GuardNgin_Way::OPTION, $s );
	update_option( GuardNgin_Maillog::OPTION, array_map( static function ( $l ) {
		return array( 'time' => $l['time'] - 60 ) + $l;
	}, get_option( GuardNgin_Maillog::OPTION, array() ) ) );
}

group( 'vault: old enquiries, and the email works again', static function () {
	vault_site();
	$V = 'GuardNgin_Vault';
	vault_files( 'form-vault', true );
	vault_enquiry( 'divi', 1700000000, 'Ann' ); // Makes its table.
	GuardNgin_Runner::load( 'maillog' );
	$last = time() - 9 * DAY_IN_SECONDS;
	$day  = wp_date( 'j F Y', time() - DAY_IN_SECONDS );
	$is   = static function ( ...$lines ) use ( $last ) {
		$GLOBALS['fv']['status']['unsent'] = array( 'open' => 160, 'first' => 1679270400, 'last' => $last );
		update_option( GuardNgin_Maillog::OPTION, array_map( static function ( $l ) {
			// Days ago, result, "test" or the mark of a form.
			return ( 'test' === $l[2] || '' === $l[2] ? array() : array( 'form' => $l[2] ) ) + array( 'time' => time() - (int) ( $l[0] * DAY_IN_SECONDS ), 'result' => $l[1], 'to' => 'test' === $l[2] ? 't***@example.net' : 'a***@example.com', 'subject' => 'test' === $l[2] ? '[IHTEST www.example.com] x' : '' );
		}, $lines ) );
		$p = vault_points( 'unsent' )['vault-unsent'];
		return ( empty( $p['calm'] ) ? 'now ' : 'to do ' ) . $p['title'];
	};
	$now  = 'now Enquiries that were saved, but nobody got the email: 160';
	$old  = "to do Old enquiries that nobody got by email: 160. The email works again since $day";
	$new  = static function () use ( $V ) {
		$V::keep( array( 'again' => 0 ) );
	};
	$no   = 'failed (no connection)';
	same( 'again: nothing is known since', $now, $is() );
	same( 'again: an email that is of no form says nothing', $now, $is( array( 1, 'sent', '' ) ) );
	same( 'again: three tests went out', $old, $is( array( 1, 'sent', 'test' ), array( 0.5, 'sent', 'test' ), array( 0.4, 'sent', 'test' ) ) );
	same( 'again: said in the text', 1, preg_match( '~^Since 20 Mar 2023, .* The newest email of a form went out, so the website can send now\.$~', vault_points( 'unsent' )['vault-unsent']['detail'] ) );
	same( 'again: the day stays when the log forgets it', $old, $is( array( 0.2, 'sent', '' ) ) );
	same( 'again: and when a newer email went out', $old, $is( array( 0.2, 'sent', 'abc' ) ) );
	same( 'again: the last test failed', $now, $is( array( 1, 'sent', 'test' ), array( 0.1, $no, 'test' ) ) );
	$new();
	same( 'again: an enquiry of a visitor went out', $old, $is( array( 1, 'sent', 'abc' ) ) );
	same( 'again: a newer enquiry failed', $now, $is( array( 1, 'sent', 'abc' ), array( 0.5, $no, 'def' ) ) );
	$new();
	same( 'again: failed, then it went out. The day is the newer one', $old, $is( array( 3, 'sent', 'test' ), array( 2, $no, 'abc' ), array( 1, 'sent', 'def' ) ) );
	$new();
	same( 'again: only the copy for the visitor went out', $now, $is( array( 1, $no, 'abc' ), array( 1, 'sent', 'abc' ) ) );
	same( 'again: the address of the client is refused, a test goes to another one', $now, $is( array( 9, 'failed (address refused)', 'abc' ), array( 1, 'sent', 'test' ) ) );
	same( 'again: then only an enquiry can say it', $old, $is( array( 9, 'failed (address refused)', 'abc' ), array( 2, 'sent', 'test' ), array( 1, 'sent', 'def' ) ) );
	$new();
	same( 'again: from before the newest one that failed', $now, $is( array( 10, 'sent', 'test' ) ) );
	same( 'again: the mailbox refuses the login now', $now, $is( array( 1, 'sent', 'test' ), array( 0.1, 'failed (login refused)', '' ) ) );
	$is( array( 1, 'sent', 'test' ) );
	update_option( GuardNgin_Way::OPTION, array( 'said' => 'nothing' ) + GuardNgin_Way::state() );
	same( 'again: a person looked, and the test did not arrive', $now, $is( array( 1, 'sent', 'test' ) ) );
	delete_option( GuardNgin_Way::OPTION );
	$new();
	// Two points ask, each with its own newest enquiry. The log forgets, the day stays for both.
	$new();
	$is( array( 1, 'sent', 'test' ) );
	$W = 'GuardNgin_Way';
	$W::again( $last - 900000 );
	update_option( GuardNgin_Maillog::OPTION, array() );
	same( 'again: one day for both points', array( true, true, true ), array( $W::again( $last - 900000 ) > 0, $W::again( $last ) > 0, $W::again( $last - 900000 ) === $W::again( $last ) ) );
	$is( array( 0.1, $no, 'test' ) );
	update_option( GuardNgin_Maillog::OPTION, array() );
	same( 'again: a failed test ends it, also when the log forgets the test', 0, $W::again( $last ) );
	// One thing, one card: the email log does not ask for the same enquiry again.
	$log = static function () {
		$p = GuardNgin_Check_Maillog::run()[0];
		return $p['status'] . ' ' . $p['title'];
	};
	$GLOBALS['fv']['status'] = array( 'healthy' => true, 'saves_since' => time() - 5 * DAY_IN_SECONDS ) + $GLOBALS['fv']['status'];
	$is( array( 2, $no, 'abc' ), array( 1, 'sent', 'test' ) );
	$kept = $V::state( 'again' );
	same( 'again: the email log says that it is over', 0, strpos( $log(), 'info Emails that did not arrive: 1. Emails work again since ' ) );
	same( 'again: and does not touch the day that is kept', $kept, $V::state( 'again' ) );
	$new();
	$is( array( 2, $no, 'abc' ) );
	same( 'again: not when nothing went out since', 'ask Emails that could not be sent: 1', $log() );
	$is( array( 6, $no, 'abc' ), array( 1, 'sent', 'test' ) );
	same( 'again: nor for an enquiry from before Form Vault', 'ask Emails that could not be sent: 1', $log() );
	$new();
	// A newer enquiry that nobody got: the day from before does not count for it.
	$is( array( 1, 'sent', 'test' ) );
	$last                              = time() - 60;
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 161, 'first' => 1679270400, 'last' => $last );
	same( 'again: a new one is urgent again', array( 'Enquiries that were saved, but nobody got the email: 161', true ), array( vault_points( 'unsent' )['vault-unsent']['title'], empty( vault_points( 'unsent' )['vault-unsent']['calm'] ) ) );
} );

group( 'email-way: without a plugin', static function () {
	vault_site();
	$F = 'GuardNgin_Fixes';
	way_log( 'sent', 5000 );
	$p = way_point();
	same( 'a test from before the first look: nobody knows which way it went', array( 'info', array( 'id' => 'email-way', 'way' => 'website', 'needed' => 'unknown', 'tested_at' => null, 'result' => 'unknown' ) ), array( $p['status'], $p['email'] ) );
	$day = wp_date( 'j M Y' );
	way_later();
	way_log( 'held' );
	way_log( 'sent', 0, '' );
	same( 'a held one and another email are no test', null, way_point()['email']['tested_at'] );
	way_log( 'sent' );
	$p     = way_point();
	$taken = "The website sends its email itself. Tested on $day: the server took the email";
	same( 'accepted is not arrived', array( 'ok', $taken, 'unknown', 'unknown', array( 'email-inbox', 'email-spam', 'email-nothing' ) ), array( $p['status'], $p['title'], $p['email']['needed'], $p['email']['result'], array_merge( array( $p['fix'] ), $p['fixes'] ) ) );
	same( 'and it says so', 1, preg_match( '~^That does not say that it arrived\.~', $p['detail'] ) );
	$F::apply( 'email-spam' );
	$p = way_point();
	same( 'in Spam', array( 'ask', 'unknown', 'unknown' ), array( $p['status'], $p['email']['needed'], $p['email']['result'] ) );
	$F::undo( $F::log()[0]['key'] );
	same( 'undo of the answer', $taken, way_point()['title'] );
	$F::apply( 'email-nothing' );
	$p = way_point();
	same( 'nowhere', array( 'ask', 'yes', 'failed' ), array( $p['status'], $p['email']['needed'], $p['email']['result'] ) );
	$F::apply( 'email-inbox' );
	$p = way_point();
	same( 'in the Inbox', array( 'ok', "The website sends its email itself. Tested on $day. No SMTP plugin is needed, please do not add one.", '' ), array( $p['status'], $p['title'], $p['fix'] ) );
	same( 'for the portal', array( 'no', 'ok', true ), array( $p['email']['needed'], $p['email']['result'], is_int( $p['email']['tested_at'] ) ) );
	same( 'the same from the function for the report', $p['email'], GuardNgin_Way::report() );
	way_later();
	$at = way_point()['email']['tested_at'];
	way_log( 'sent' );
	same( 'a later test that nobody looked for: the date stays the one of the email that arrived', array( $at, 'ok' ), array( way_point()['email']['tested_at'], way_point()['email']['result'] ) );

	update_option( 'active_plugins', array( 'wp-mail-smtp/wp_mail_smtp.php' ) );
	$p = way_point();
	same( 'somebody adds one all the same', array( 'ask', 'An SMTP plugin was added: WP Mail SMTP', 1, 'WP Mail SMTP', 'no', null ), array( $p['status'], $p['title'], preg_match( '~No SMTP plugin is needed, please do not add one\.~', $p['detail'] ), $p['email']['way'], $p['email']['needed'], $p['email']['tested_at'] ) );
	update_option( 'active_plugins', array() );
	same( 'and takes it out again: a new test', array( 'info', 'unknown' ), array( way_point()['status'], way_point()['email']['needed'] ) );
	way_later();
	way_log( 'failed (no connection)' );
	$p = way_point();
	same( 'refused', array( 'ask', 'yes', 'failed', '' ), array( $p['status'], $p['email']['needed'], $p['email']['result'], $p['fix'] ) );
	same( 'no answer possible then', false, GuardNgin_Way::say( 'email-inbox' )['ok'] );
	update_option( 'active_plugins', array( 'wp-mail-smtp/wp_mail_smtp.php' ) );
	$p = way_point();
	same( 'a plugin after a refused test is right, also when an older email arrived', array( 'info', 'unknown' ), array( $p['status'], $p['email']['needed'] ) );
} );

group( 'email-way: an email of WordPress as the test', static function () {
	vault_site();
	GuardNgin_Way::state();
	same( 'no email today', false, GuardNgin_Way::say( 'email-inbox' )['ok'] );
	way_later();
	way_log( 'sent', 0, '' );
	GuardNgin_Way::say( 'email-inbox' );
	same( 'the password email to oneself', array( 'no', 'ok' ), array( GuardNgin_Way::report()['needed'], GuardNgin_Way::report()['result'] ) );
	way_later();
	GuardNgin_Way::say( 'email-spam' );
	$old = GuardNgin_Way::report()['tested_at'];
	way_later();
	way_log( 'sent', 0, '' );
	GuardNgin_Way::say( 'email-inbox' );
	same( 'a second one after "in Spam" has its own date', true, GuardNgin_Way::report()['tested_at'] > $old );
} );

group( 'email-way: with a plugin', static function () {
	vault_site();
	update_option( 'active_plugins', array( 'easy-wp-smtp/easy-wp-smtp.php' ) );
	$p = way_point();
	same( 'named, may not be needed', array( 'info', 'The website sends its email with Easy WP SMTP', 1, 'Easy WP SMTP', 'unknown' ), array( $p['status'], $p['title'], preg_match( '~It may not be needed~', $p['detail'] ), $p['email']['way'], $p['email']['needed'] ) );
	$p = way_point( array( 'place' => 'Google Workspace', 'may' => null ), true );
	same( 'the mailboxes are elsewhere, and the login is refused', array( 0, 1, '' ), array( preg_match( '~may not be needed~', $p['detail'] ), preg_match( '~refuses its login~', $p['detail'] ), $p['fix'] ) );
	way_later();
	way_log( 'sent' );
	$p = way_point();
	same( 'its login works', array( 'info', 0, 'unknown' ), array( $p['status'], strpos( $p['detail'], 'Its login works: the test of ' ), $p['email']['result'] ) );
	GuardNgin_Way::say( 'email-nothing' );
	$p = way_point();
	same( 'but nothing arrived: a person must look', array( 'ask', 1, 'failed' ), array( $p['status'], preg_match( '~: no email arrived\.~', $p['detail'] ), $p['email']['result'] ) );
	way_later();
	way_log( 'failed (no connection)' );
	$p = way_point();
	same( 'refused through the plugin', array( 'ask', 0, 'failed' ), array( $p['status'], preg_match( '~^The test of .* was refused\.~', $p['detail'] ) - 1, $p['email']['result'] ) );
	update_option( 'active_plugins', array() );
	$p = way_point( array( 'place' => 'Google Workspace', 'may' => false ) );
	same( 'no plugin, and this server may not send for the domain', array( 'ask', 'The email of this domain is at Google Workspace, and this server may not send for it' ), array( $p['status'], $p['title'] ) );
} );

group( 'email-way: the buttons', static function () {
	vault_site();
	card_checked( 'vault', array( way_point() ) );
	$html = GuardNgin_Admin::card( 'vault' );
	same( 'one for each answer', array( 1, 1, 1 ), array( substr_count( $html, 'data-fix="email-inbox"' ), substr_count( $html, 'data-fix="email-spam"' ), substr_count( $html, 'data-fix="email-nothing"' ) ) );
	same( 'with words', 1, preg_match( '~It arrived in the Inbox</button>.*It landed in Spam</button>.*Nothing arrived</button>~s', $html ) );
} );

group( 'email-way: DNS', static function () {
	$at  = static function ( $dns, $ip = '203.0.113.5', $host = 'www.example.com' ) {
		$dns += array( 'A www.example.com' => array( '203.0.113.5' ) );
		return array_values( GuardNgin_Way::dns( static function ( $name, $type ) use ( $dns ) {
			return isset( $dns[ "$type $name" ] ) ? $dns[ "$type $name" ] : array();
		}, $host, $ip ) );
	};
	$g   = array( 'MX example.com' => array( 'aspmx.l.google.com' ) );
	$spf = static function ( $record, $more = array() ) use ( $g, $at ) {
		return $at( $g + array( 'TXT example.com' => array( 'x=1', $record ) ) + $more )[1];
	};
	same( 'on this server', array( 'here', null ), $at( array( 'MX example.com' => array( 'mail.example.com' ), 'A mail.example.com' => array( '203.0.113.5' ) ) ) );
	same( 'on another one', array( '', null ), $at( array( 'MX example.com' => array( 'mail.example.org' ), 'A mail.example.org' => array( '198.51.100.1' ) ) ) );
	same( 'nothing known', array( '', null ), $at( array() ) );
	same( 'the domain above', 'Google Workspace', $at( $g, '', 'shop.example.com' )[0] );
	same( 'only Google', false, $spf( 'v=spf1 include:_spf.google.com ~all', array( 'TXT _spf.google.com' => array( 'v=spf1 ip4:192.0.2.0/24 ip6:2001:db8::/32 ~all' ) ) ) );
	same( 'by its address', true, $spf( 'v=spf1 ip4:203.0.113.0/28 -all' ) );
	same( 'by the name of the website', true, $spf( 'v=spf1 a:www.example.com ~all' ) );
	same( 'inside another record', true, $spf( 'v=spf1 include:host.example.org ~all', array( 'TXT host.example.org' => array( 'v=spf1 redirect=in.example.org' ), 'TXT in.example.org' => array( 'v=spf1 +ip4:203.0.113.5 -all' ) ) ) );
	same( 'one that cannot be read: not known, no alarm', null, $spf( 'v=spf1 include:host.example.org ~all' ) );
	same( 'with something that this does not understand: not known', null, $spf( 'v=spf1 exists:%{i}.example.org ~all' ) );
	same( 'no SPF record at all', false, $at( $g + array( 'TXT example.com' => array( 'x=1' ) ) )[1] );
	same( 'no answer for it: not known', null, $at( $g )[1] );
	same( 'behind a proxy: the address of the server is not known', null, $at( $g + array( 'TXT example.com' => array( 'v=spf1 ip4:192.0.2.1 ~all' ) ), '10.0.0.4' )[1] );
	same( 'a record that names itself ends', null, $spf( 'v=spf1 include:example.com ~all' ) );
} );

$GLOBALS['server'] = null;
unset( $GLOBALS['zone'], $GLOBALS['template'] );
$GLOBALS['cron'] = array();
list( $GLOBALS['wpdb'], WPCF7_ContactForm::$all ) = $vault_keep;
