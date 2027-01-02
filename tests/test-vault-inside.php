<?php
/**
 * Form Vault as a part of another plugin, for example guardngin/vault/. A PHP of its own, see test-vault.php: its functions
 * are really not there before. It also runs in a copy of GuardNgin without the file that installs Form Vault, because one
 * day that file is deleted.
 *
 * @package GuardNgin
 */

$GLOBALS['fv_later'] = true;
require_once __DIR__ . '/vault-stubs.php';

group( 'Form Vault in another folder', static function () {
	$link = 'GuardNgin_Vault_Link';
	vault_site();
	same( 'nothing runs', array( false, '' ), array( $link::there(), $link::inside() ) );
	$dir = WP_PLUGIN_DIR . '/guardngin/vault';
	mkdir( "$dir/includes", 0777, true );
	// Since version 2.2 it starts there, without its main file.
	file_put_contents( "$dir/includes/boot.php", "<?php\ndefine( 'DFV_VERSION', '2.2.0' );\ndefine( 'DFV_PLUGIN_FILE', __FILE__ );\ndefine( 'DFV_PLUGIN_DIR', dirname( __DIR__ ) . '/' );\nfunction form_vault_test_hook() {}\n" );
	require "$dir/includes/boot.php";

	// So far without its functions: it runs, but cannot say how it is.
	same( 'it is there', array( true, wp_normalize_path( realpath( $dir ) ) ), array( $link::there(), wp_normalize_path( realpath( $link::inside() ) ) ) );
	$p = vault_points( 'here' )['vault'];
	same( 'an old version: no word about the list of plugins', array( 'info', 'Form Vault is on, but its version is old', 'It is a part of another plugin and is updated together with that one.', '' ), array( $p['status'], $p['title'], $p['detail'], $p['fix'] ) );
	same( 'the same at the import', 'Form Vault needs its newest version for this. It is a part of another plugin and is updated together with that one.', GuardNgin_Vault_Work::start()['message'] );

	require __DIR__ . '/vault-functions.php';
	same( 'everything on one website', vault_everything_is(), vault_everything( true ) );
	same( 'no question to another server, and no second copy', array( array(), array() ), array( $GLOBALS['asked'], glob( WP_PLUGIN_DIR . '/{form-vault,divi-form-vault,vault}', GLOB_BRACE ) ) );

	// The form test knows it as the same add-on.
	$F = 'GuardNgin_Check_Forms';
	same( 'owner of its code', array( 'form-vault', '', '', 'x' ), array( $F::owner( "$dir/lib/a.php" ), $F::owner( WP_PLUGIN_DIR . '/guardngin/includes/a.php' ), $F::owner( WP_PLUGIN_DIR . '/guardngin/vault.php' ), $F::owner( WP_PLUGIN_DIR . '/x/vault/a.php' ) ) );
	$GLOBALS['wp_filter'] = array( 'wpcf7_submit' => (object) array( 'callbacks' => array( 10 => array( array( 'function' => 'form_vault_test_hook' ) ) ) ) );
	$form                 = new WPCF7_ContactForm( 6, array( 'text* your-name' ) );
	same( 'only its own folder is read', array( 'form-vault' => array( $dir ) ), vault_call( $F, 'places', $form ) );
	same( 'its name, and it is quiet', array( 'Form Vault', array() ), array( vault_call( $F, 'title', 'form-vault' ), vault_call( $F, 'forwarding', array( 'form-vault' ), 6 ) ) );
	add_action( 'dfv_test_captured', 'strlen' );
	same( 'somebody listens to its tests', array( 'form-vault (other code does something with its tests)' ), vault_call( $F, 'forwarding', array( 'form-vault' ), 6 ) );

	if ( ! is_file( GUARDNGIN_DIR . 'includes/class-guardngin-vault-install.php' ) ) {
		same( 'deleted in one piece', false, class_exists( 'GuardNgin_Vault_Install', false ) );
		return;
	}
	// As long as it is there: it does nothing.
	vault_site();
	$r = GuardNgin_Fixes::apply( 'vault-install', 'automatic' );
	same( 'the installation: it is on already', array( true, 'Form Vault is on already.', array(), array(), array() ), array( $r['ok'], $r['message'], $GLOBALS['steps'], $GLOBALS['asked'], get_option( 'active_plugins', array() ) ) );
	same( 'the point', array( 'ok', '' ), array( vault_points( 'here' )['vault']['status'], vault_points( 'here' )['vault']['fix'] ) );
	same( 'an old Undo cannot switch it off, and says so', false, GuardNgin_Vault_Install::undo()['ok'] );
} );

group( 'only one file knows Form Vault', static function () {
	$knows    = array();
	$installs = array();
	$files    = array( GUARDNGIN_DIR . 'guardngin.php', GUARDNGIN_DIR . 'uninstall.php' );
	foreach ( array( 'includes', 'admin' ) as $dir ) {
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( GUARDNGIN_DIR . $dir, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
			$files[] = $f->getPathname();
		}
	}
	foreach ( preg_grep( '~\.php$~', $files ) as $file ) {
		$code = php_strip_whitespace( $file );
		$name = str_replace( '\\', '/', substr( $file, strlen( GUARDNGIN_DIR ) ) );
		if ( preg_match( '~form_vault_|DFV_|dfv_~', $code ) ) {
			$knows[] = $name;
		}
		if ( false !== strpos( $code, 'GuardNgin_Vault_Install' ) ) {
			$installs[] = $name;
		}
	}
	if ( ! class_exists( 'GuardNgin_Vault_Install', false ) ) {
		return;
	}
	sort( $installs );
	same( 'its functions, constants, hooks and table', array( 'includes/class-guardngin-vault-link.php' ), $knows );
	same( 'the lines that go together with the installation', array( 'includes/checks/vault.php', 'includes/class-guardngin-fixes.php', /* lane back */ 'includes/class-guardngin-return-work.php', 'includes/class-guardngin-runner.php', /* lane less-notices: looks at the signature of an update */ 'includes/class-guardngin-update.php', 'includes/class-guardngin-vault-install.php', 'includes/class-guardngin-vault-work.php', 'includes/class-guardngin-vault.php' ), $installs );
} );
