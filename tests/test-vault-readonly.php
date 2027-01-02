<?php
/**
 * Form Vault and a check that may not write anything (GUARDNGIN_READONLY). A PHP of its own, see test-vault.php.
 *
 * @package GuardNgin
 */

define( 'GUARDNGIN_READONLY', true );
require_once __DIR__ . '/vault-stubs.php';

group( 'the look back, only reading', static function () {
	vault_site();
	vault_enquiry( 'divi', 1700000000, 'Ann' );
	vault_enquiry( 'divi', 1700009000, 'Bob' );
	vault_refused( 1700000000, 'other', 1700020000 );
	$before = $GLOBALS['options'];
	$r      = GuardNgin_Vault_Past::look();
	same( 'it finds the same', array( 1, 1 ), array( $r['n'], $r['clean'] ) );
	same( 'Form Vault hears nothing', array( array(), array(), array() ), array( $GLOBALS['fv']['marked'], $GLOBALS['fv']['sent'], $GLOBALS['fv']['checked'] ) );
	same( 'nothing is saved', $before, $GLOBALS['options'] );
} );

group( 'the upkeep before the check, only reading', static function () {
	vault_site();
	$file = ABSPATH . 'form-vault-aB3dE6.tmp';
	touch( $file, time() - 25 * HOUR_IN_SECONDS );
	GuardNgin_Runner::step( 'vault', 'here', new GuardNgin_Job() );
	same( 'nothing is done', true, is_file( $file ) );
	unlink( $file );
} );
