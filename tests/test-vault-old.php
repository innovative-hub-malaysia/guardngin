<?php
/**
 * GuardNgin with Form Vault 2.0.0: no import, no marks. A PHP of its own, see test-vault.php.
 *
 * @package GuardNgin
 */

$GLOBALS['fv_old'] = true;
require_once __DIR__ . '/vault-stubs.php';

group( 'Form Vault 2.0.0', static function () {
	vault_site();
	GuardNgin_Vault::init();
	vault_files( 'form-vault', true );
	update_option( 'active_plugins', array( 'form-vault/form-vault.php', 'sb_divi_contact_form_db/sb_divi_contact_form_db.php' ) );
	same( 'they are not there', array( false, false, false ), array( function_exists( 'form_vault_mark_unsent' ), function_exists( 'form_vault_mark_checked' ), function_exists( 'form_vault_import_status' ) ) );
	$V = 'GuardNgin_Vault';
	$V::failed( new WP_Error( 'wp_mail_failed', 'no', array( 'to' => array( 'client@example.com' ) ) ) );
	$V::captured( 1, array( 'is_spam' => 0, 'fields' => array( 'email' => 'ann@example.com' ) ) );
	$V::sent( array( 'to' => 'client@example.com' ) );
	$V::captured( 2, array( 'is_spam' => 0, 'fields' => array( 'email' => 'ann@example.com' ) ) );
	$V::captured( 3, array( 'is_spam' => 0, 'fields' => array( '_mail' => 'failed' ) ) );
	$db = $GLOBALS['wpdb'];
	vault_log();
	$db->run( "INSERT INTO wp_easywpsmtp_debug_events ( event_type, created_at ) VALUES ( 0, '2025-01-01 00:00:00' )" );
	$db->run( "INSERT INTO wp_posts ( post_type, post_date, post_date_gmt ) VALUES ( 'divi_cf_db', '2025-01-01 00:00:01', '2025-01-01 00:00:01' )" );
	vault_enquiry( 'legacy', 1735689601, 'Ann' ); // Version 1 had a button for the import, too.
	$p = vault_points();
	same( 'the points', array( 'vault' => 'ok', 'vault-unsent' => 'ask', 'vault-past' => 'ask', 'vault-old' => 'info' ), array_column( $p, 'status', 'id' ) );
	same( 'GuardNgin counts itself, with its buttons', array( 'Enquiries that were saved, but nobody got the email: 2', 'vault-told', '1 enquiry of 1 January 2025 was saved but not sent by email', 'vault-past-told' ), array( $p['vault-unsent']['title'], $p['vault-unsent']['fix'], $p['vault-past']['title'], $p['vault-past']['fix'] ) );
	same( 'no word about a filter that is not there', 0, preg_match( '~filter|"Done"~', $p['vault-unsent']['detail'] . $p['vault-past']['detail'] ) );
	do_action( 'form_vault_import_complete' );
	same( 'the look back runs once', get_option( GuardNgin_Vault_Work::PAST ), GuardNgin_Vault_Work::past() );
	same( 'nothing to move with', false, GuardNgin_Vault_Work::start()['ok'] );
	// Its update brings the functions: the enquiries of these days get their mark then.
	same( 'the number of the enquiry is kept for the update, nothing else', array( 1 ), $V::state( 'later' ) );
	eval( 'function form_vault_mark_unsent( array $times, $id = 0 ) { $GLOBALS["fv"]["marked"][] = $id ? $id : $times; }' );
	vault_points( 'unsent' );
	same( 'and handed over once', array( array( 1 ), array() ), array( $GLOBALS['fv']['marked'], $V::state( 'later' ) ) );
	$GLOBALS['fv']['marked'] = array();
	vault_points( 'past' );
	vault_points( 'past' );
	same( 'the look back runs once more', array( array( 1735689601 ) ), $GLOBALS['fv']['marked'] );
} );
