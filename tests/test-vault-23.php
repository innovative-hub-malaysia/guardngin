<?php
/**
 * GuardNgin with Form Vault 2.3: it gives the files of the old plugin "Advanced CF7 DB" to an administrator, and deletes
 * them with their enquiry. A PHP of its own, see test-vault.php.
 *
 * @package GuardNgin
 */

$GLOBALS['fv_version'] = getenv( 'FV_VERSION' ) ? getenv( 'FV_VERSION' ) : '2.3.0';
require_once __DIR__ . '/vault-stubs.php';

group( 'Form Vault 2.3 and the files of visitors', static function () {
	vault_site();
	GuardNgin_Vault_Link::$off = false; // It is on.
	$say = static function ( ...$dirs ) {
		$known = array();
		foreach ( array( 'advanced-cf7-upload', 'wpforms' ) as $name ) {
			wipe( WP_CONTENT_DIR . "/uploads/$name" );
		}
		foreach ( $dirs as $name ) {
			mkdir( WP_CONTENT_DIR . "/uploads/$name", 0777, true );
			file_put_contents( WP_CONTENT_DIR . "/uploads/$name/a.pdf", 'private' );
			$known[ $name ] = array( 'sum' => 'none', 'time' => time() );
		}
		update_option( GuardNgin_Tidy::CLOSED, $known );
		$job = new GuardNgin_Job();
		do {
			$out = GuardNgin_Check_Housekeeping::visitor_files( $job );
		} while ( null === $out );
		$out = $out ? $out[0]['detail'] : '';
		return $out ? substr( $out, strpos( $out, 'tested on the website. ' ) + 23 ) : '';
	};
	$stay = 'They stay until the owner of the website decides about them.';
	$with = version_compare( DFV_VERSION, '2.3.0', '>=' ) ? 'uploads/advanced-cf7-upload: Form Vault shows a file on the page of its enquiry, and deletes it together with the enquiry. All other files stay until the owner of the website decides about them.' : $stay;
	same( 'its files go with their enquiry', $with, $say( 'advanced-cf7-upload' ) );
	same( 'two folders', $with, $say( 'advanced-cf7-upload', 'wpforms' ) );
	same( 'the folder of another plugin', $stay, $say( 'wpforms' ) );
	GuardNgin_Vault_Link::$off = true;
	same( 'Form Vault was switched off', $stay, $say( 'advanced-cf7-upload' ) );
	GuardNgin_Vault_Link::$off = false;
	same( 'no files, no point', '', $say() );
} );
