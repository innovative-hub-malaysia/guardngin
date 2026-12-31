<?php
/**
 * Form Vault and the request of a visitor: only what guardngin.php loads. A PHP of its own, see test-vault.php.
 *
 * @package GuardNgin
 */

group( 'a request of a visitor', static function () {
	// What tests/run.php loads here is what guardngin.php loads, or this group proves nothing.
	preg_match_all( "~^require_once GUARDNGIN_DIR \\. 'includes/(class-guardngin-[a-z-]+\\.php)';~m", file_get_contents( GUARDNGIN_DIR . 'guardngin.php' ), $m );
	$there = preg_grep( '~^class-guardngin-~', array_map( 'basename', get_included_files() ) );
	sort( $m[1] );
	sort( $there );
	same( 'the same files as in a real request', $m[1], $there );
	$on     = array( 'a/a.php', 'form-vault/form-vault.php' );
	$loaded = static function () {
		return class_exists( 'GuardNgin_Vault_Install', false );
	};
	update_option( 'active_plugins', $on );
	GuardNgin_Vault::init();
	same( 'no trial waits: the installation is not even loaded', array( false, $on ), array( $loaded(), get_option( 'active_plugins' ) ) );
	GuardNgin_Vault::keep( array( 'trial' => time() - 200 ) );
	GuardNgin_Vault::init();
	same( 'a trial that broke off: it is loaded, and Form Vault goes off', array( true, array( 'a/a.php' ), 0 ), array( $loaded(), get_option( 'active_plugins' ), GuardNgin_Vault::state( 'trial' ) ) );
	// Every change of an administrator starts with this: is there a proof of a picture?
	$dir = WP_CONTENT_DIR . '/guardngin';
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	file_put_contents( $dir . '/proof-' . get_current_blog_id() . '.php', "<?php exit; // GuardNgin: 1 1 abc\n" );
	$proof = Closure::bind( static function () {
		return GuardNgin_Watch::has_proof();
	}, null, 'GuardNgin_Watch' );
	same( 'the watch reads its proof without the checks', true, $proof() );
	same( 'nothing of the checks is needed for that', false, class_exists( 'GuardNgin_Tools', false ) );
} );
