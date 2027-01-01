<?php
/**
 * GuardNgin without Form Vault: none of its functions is there until it is switched on. A PHP of its own, see test-vault.php.
 *
 * @package GuardNgin
 */

$GLOBALS['fv_later'] = true;
require_once __DIR__ . '/vault-stubs.php';

group( 'no Form Vault', static function () {
	vault_site();
	GuardNgin_Vault::init();
	vault_enquiry( 'old', 1735689600, 'Ann' );
	vault_refused( 1735689600 );
	$p = vault_points();
	same( 'the points', array( 'vault' => 'fix', 'vault-past' => 'ask' ), array_column( $p, 'status', 'id' ) );
	same( 'nobody has to guess', array( 'Nobody keeps a copy of the enquiries', '1 enquiry of 1 January 2025 was saved but not sent by email' ), array( $p['vault']['title'], $p['vault-past']['title'] ) );
	update_option( 'active_plugins', array( 'sb_divi_contact_form_db/sb_divi_contact_form_db.php' ) );
	same( 'the old plugin: no word about an update of something that is not there', array( 'The plugin "Divi Contact Form DB" keeps the enquiries', 'Form Vault can take them over when it is on.' ), array_values( array_intersect_key( vault_points( 'old' )['vault-old'], array( 'title' => 1, 'detail' => 1 ) ) ) );
	update_option( 'active_plugins', array() );
	same( 'nothing to move with', array( 'ok' => false, 'message' => 'Form Vault must be on, and it needs its newest version for this. Update it under Plugins first.' ), GuardNgin_Vault_Work::start() );
	$item = GuardNgin_Tools::item( 'x', 'ok', 'Form', 'It was sent.' );
	same( 'the form test says nothing about it', $item, GuardNgin_Vault_Work::tested( $item, 5, 1735689600, 'mail_sent', false ) );
	GuardNgin_Vault::failed( new WP_Error( 'wp_mail_failed', 'no', array( 'to' => 'client@example.com' ) ) );
	GuardNgin_Vault::captured( 7, array( 'is_spam' => 0, 'fields' => array() ) );
	same( 'a mark waits', array( 7 ), GuardNgin_Vault::state( 'later' ) );

	// In the list of the plugins that are on, but WordPress did not load it: the recovery mode after an error, or
	// wp --skip-plugins. Switching it off or installing it would do harm.
	vault_files( 'form-vault', true );
	$p = vault_points( 'here' )['vault'];
	$r = GuardNgin_Fixes::apply( 'vault-install', 'automatic' );
	same( 'on, but it does not run now: hands off', array( 'info', '', true, array(), array( 'form-vault/form-vault.php' ) ), array( $p['status'], $p['fix'], $r['ok'], $GLOBALS['steps'], get_option( 'active_plugins' ) ) );

	// Switching it on brings the functions, as in WordPress.
	vault_site();
	$v    = GuardNgin_Vault_Install::FIRST;
	$text = "<?php\n// Version: $v\ndefine( 'DFV_VERSION', '$v' );\ndefine( 'DFV_PLUGIN_DIR', __DIR__ . '/' );\n";
	vault_ours( null, array( 'files' => array( 'form-vault.php' => strlen( $text ) ) ) );
	$main = WP_PLUGIN_DIR . '/form-vault/form-vault.php';
	file_put_contents( $main, $text );
	same( 'files alone are nothing', array( false, 'fix' ), array( GuardNgin_Vault_Link::there(), vault_points( 'here' )['vault']['status'] ) );
	$GLOBALS['fv_new']      = true;
	$GLOBALS['on_activate'] = static function () use ( $main ) {
		require $main;
		same( 'version 1 as a plugin of its own', array( 'Form Vault is on, but its version is old', 'It updates itself. Still the same in a week: update it under Plugins.' ), array_values( array_intersect_key( GuardNgin_Check_Vault::here()[0], array( 'title' => 1, 'detail' => 1 ) ) ) );
		require __DIR__ . '/vault-functions.php';
	};
	$r = GuardNgin_Fixes::apply( 'vault-install', 'automatic' );
	same( 'installed', array( true, true, 'Form Vault is on' ), array( $r['ok'], GuardNgin_Vault_Link::there(), GuardNgin_Check_Vault::here()[0]['title'] ) );
	$GLOBALS['fv']['import']['found'] = 3;
	same( 'the old enquiries wait for the next check', array(), GuardNgin_Check_Vault::old() );
	same( 'and nobody is sent to a point that is not there', 'They are not in Form Vault. Look for them where the form keeps them, and answer these people.', vault_call( 'GuardNgin_Check_Vault', 'outside' ) );
	$now = get_option( 'active_plugins' );
	update_option( 'active_plugins', array_merge( $now, array( 'advanced-cf7-db/advanced-cf7-db.php' ) ) );
	$p = GuardNgin_Check_Vault::old()[0];
	same( 'no word about an old version', array( 'The plugin "Advanced CF7 DB" keeps the enquiries', 'The numbers come with the next check.', '' ), array( $p['title'], $p['detail'], $p['fix'] ) );
	update_option( 'active_plugins', $now );
	eval( 'class DFV_Plugin {}' );
	same( 'the next check', array( 'Form Vault keeps the enquiries. In 30 days: 12', 'vault-import' ), array( GuardNgin_Check_Vault::here()[0]['title'], GuardNgin_Check_Vault::old()[0]['fix'] ) );
	same( 'a plugin of its own', array( '', false, 'form-vault' ), array( GuardNgin_Vault_Link::inside(), GuardNgin_Vault_Link::holds( $main ), GuardNgin_Check_Forms::owner( $main ) ) );
} );
