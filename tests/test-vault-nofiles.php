<?php
/**
 * Hosting companies switch functions of PHP off. Then GuardNgin says "could not look", never "not there". A PHP of its own,
 * started with -d disable_functions=..., see test-vault.php.
 *
 * @package GuardNgin
 */

$GLOBALS['fv_later'] = true; // It does not run, so its version is only in the file.
require_once __DIR__ . '/vault-stubs.php';

group( 'functions for files are off', static function () {
	$I     = 'GuardNgin_Vault_Install';
	$texts = function_exists( 'file_get_contents' );
	vault_site();
	vault_files( 'form-vault' );
	$p = vault_points( 'here' )['vault'];
	if ( $texts ) {
		same( 'without glob it is found', array( 'form-vault/form-vault.php', 'Form Vault is switched off: nobody keeps a copy of the enquiries' ), array( $I::find()['file'], $p['title'] ) );
	} else {
		same( 'its main file cannot be read: could not look', array( true, 'ask', 'Form Vault does not run, and GuardNgin could not look for it', '', 'try' ), array( $I::find()['blind'], $p['status'], $p['title'], $p['fix'], $p['unknown'] ) );
		same( 'the runner has nothing to add', array( 'vault' ), array_column( GuardNgin_Runner::step( 'vault', 'here', new GuardNgin_Job() ), 'id' ) );
		same( 'nothing is noted as the decision of a person', 0, GuardNgin_Vault::state( 'seen' ) );
		$r = $I::install();
		same( 'and nothing is installed over it', array( false, true, array() ), array( $r['ok'], 0 === strpos( $r['message'], 'GuardNgin could not look into the folder of the plugins' ), $GLOBALS['steps'] ) );
		same( 'nobody knows whose file it is, so it is not ours', false, GuardNgin_Vault_Link::owns( WP_PLUGIN_DIR . '/form-vault/a.php' ) );
	}
	file_put_contents( WP_PLUGIN_DIR . '/form-vault/form-vault.php', "<?php\n// Version: 2.2.0\n" );
	same( 'its version', $texts ? '2.2.0' : '', GuardNgin_Vault_Link::version( WP_PLUGIN_DIR . '/form-vault/form-vault.php' ) );
	wipe( WP_PLUGIN_DIR . '/form-vault' );
	$p = vault_points( 'here' )['vault'];
	same( 'it is not there: that was looked at', array( false, 'vault-install' ), array( $I::find()['blind'], $p['fix'] ) );
	GuardNgin_Vault::keep( array( 'seen' => 0 ) );
	$r = $I::install();
	same( 'the zip could not be checked, so it is not even loaded', array( false, 'Form Vault was not installed: the hosting company has switched off filesize() in PHP, so GuardNgin cannot check the file. Nothing changed on this website.', array() ), array( $r['ok'], $r['message'], $GLOBALS['steps'] ) );
} );
