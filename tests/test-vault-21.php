<?php
/**
 * GuardNgin with Form Vault 2.1: everything works, only the import needs 2.2. A PHP of its own, see test-vault.php.
 *
 * @package GuardNgin
 */

$GLOBALS['fv_version'] = '2.1.0';
require_once __DIR__ . '/vault-stubs.php';

group( 'Form Vault 2.1', static function () {
	$t    = 1735689600;
	$old  = 'sb_divi_contact_form_db/sb_divi_contact_form_db.php';
	$text = 'Form Vault needs its newest version for this. It updates itself. Still the same in a week: update it under Plugins.';
	vault_site();
	GuardNgin_Vault::init();
	vault_files( 'form-vault', true );
	update_option( 'active_plugins', array( 'form-vault/form-vault.php', $old ) );
	$GLOBALS['fv']['import']['found']  = 650;
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 2, 'first' => $t, 'last' => $t );
	vault_enquiry( 'divi', $t, 'Ann' );
	vault_refused( $t );
	$p = vault_points();
	same( 'all points as with the newest version', array( 'vault' => 'ok', 'vault-unsent' => 'ask', 'vault-past' => 'ok', 'vault-old' => 'info' ), array_column( $p, 'status', 'id' ) );
	same( 'its marks and its number', array( array( array( $t ) ), 'Enquiries that were saved, but nobody got the email: 2' ), array( $GLOBALS['fv']['marked'], $p['vault-unsent']['title'] ) );
	same( 'the old enquiries: what it needs, and no button', array( 'The plugin "Divi Contact Form DB" keeps the enquiries', "Form Vault can take them over. $text", '' ), array( $p['vault-old']['title'], $p['vault-old']['detail'], $p['vault-old']['fix'] ) );
	same( 'they come first', array( ' Move the old enquiries into Form Vault first, see below.', 'They are not in Form Vault yet: move the old enquiries first, see below.' ), array( strstr( vault_call( 'GuardNgin_Check_Vault', 'where', 0 ), ' Move the' ), vault_call( 'GuardNgin_Check_Vault', 'outside' ) ) );
	$r = GuardNgin_Fixes::apply( 'vault-import' );
	same( 'nothing starts, nothing is switched off', array( false, $text, 0, true, false ), array( $r['ok'], $r['message'], $GLOBALS['fv']['import']['moved'], is_plugin_active( $old ), wp_next_scheduled( GuardNgin_Vault::TIMER ) ) );
	// "Advanced CF7 DB" was deleted, its tables are there.
	update_option( 'active_plugins', array( 'form-vault/form-vault.php' ) );
	$list = array();
	foreach ( array( 'wp_cf7_vdata', 'wp_cf7_vdata_entry' ) as $table ) {
		$GLOBALS['wpdb']->run( "CREATE TABLE $table ( id INTEGER PRIMARY KEY )" );
		$GLOBALS['wpdb']->run( "INSERT INTO $table DEFAULT VALUES" );
		$list[ $table ] = array( 'data', 'advanced-cf7-db' );
	}
	$p = vault_points();
	same( 'no word about them, and none that no email failed', array( 'vault', 'vault-unsent' ), array_values( array_intersect( array( 'vault', 'vault-past', 'vault-unsent', 'vault-old' ), array_column( $p, 'id' ) ) ) );
	same( 'housekeeping: for the team', array( 'Old enquiries of a plugin that is gone' ), array_column( vault_call( 'GuardNgin_Check_Housekeeping', 'say_gone', $list ), 'title' ) );
} );
