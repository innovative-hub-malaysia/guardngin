<?php
/**
 * Plugin Name:       GuardNgin
 * Plugin URI:        https://www.innovativehub.com.my/
 * Description:       Your website, cared for every day. GuardNgin watches over security, backups, speed and enquiry forms, and quietly fixes small problems, so you can focus on your business.
 * Version:           1.7.3
 * Requires at least: 6.2
 * Requires PHP:      8.3
 * Author:            Innovative Hub
 * Author URI:        https://www.innovativehub.com.my/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       guardngin
 * Update URI:        https://github.com/innovative-hub-malaysia/guardngin/
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'GUARDNGIN_VERSION' ) ) {
	return;
}

define( 'GUARDNGIN_VERSION', '1.7.3' );
define( 'GUARDNGIN_FILE', __FILE__ );
define( 'GUARDNGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'GUARDNGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'GUARDNGIN_BASENAME', plugin_basename( __FILE__ ) );
// lane memory: what a visitor has too. Later WordPress raises it to 256M, but only for the timer and for wp-admin, see GuardNgin_Check_Php::values().
define( 'GUARDNGIN_MEMORY', function_exists( 'ini_get' ) ? (string) ini_get( 'memory_limit' ) : null );
// lane values: how long a page may work. Later some code changes that while it runs.
define( 'GUARDNGIN_TIME', function_exists( 'ini_get' ) ? (string) ini_get( 'max_execution_time' ) : null );

// Whoever names a class of GuardNgin gets its file, in which of these folders it ever lies. It comes last: the files below are loaded by their own line, and a visitor
// needs no other. It is silent when a file is missing or cut off, as in a half copied update. Whoever asks whether a class is there asks with class_exists( ..., false ).
spl_autoload_register( static function ( $class ) {
	if ( ! preg_match( '~^GuardNgin_[A-Za-z0-9_]+$~D', $class ) ) {
		return;
	}
	$name  = strtolower( str_replace( '_', '-', substr( $class, 10 ) ) );
	$other = array( 'later' => 'steps', 'write-error' => 'pictures', 'no-room' => 'pictures', 'changed' => 'pictures' ); // Small classes in the file of another one.
	$file  = '/class-guardngin-' . ( isset( $other[ $name ] ) ? $other[ $name ] : $name ) . '.php';
	$files = 0 === strpos( $name, 'check-' ) || 'law-my' === $name ? array( 'includes/checks/' . str_replace( 'check-', '', $name ) . '.php' ) : array(); // The checks have short names.
	// "includes" stays in this list for good: the version before has all its files there, and it can come back while this code still runs.
	foreach ( array( 'includes', 'admin', 'includes/core', 'includes/checks', 'includes/connections', 'includes/repairs/cleaning', 'includes/repairs/server', 'includes/repairs/standards', 'includes/repairs/updates', 'includes/repairs/redirects', 'includes/repairs/pages', 'includes/repairs/cache', 'includes/repairs/vault', 'includes/repairs/backup' ) as $folder ) {
		$files[] = $folder . $file;
	}
	foreach ( $files as $one ) {
		if ( is_file( GUARDNGIN_DIR . $one ) ) {
			try {
				include_once GUARDNGIN_DIR . $one;
			} catch ( ParseError $e ) { // Only this: the file is cut off, so PHP cannot read it. An error that happens in a whole file still comes out.
				unset( $e );
			}
			return;
		}
	}
	// The version before 1.7.3 has no file for these. It comes back under this code when WordPress takes a failed update back. The class that they came out of has the
	// same names there.
	$from = array( 'site' => 'Runner', 'results' => 'Runner', 'fix-log' => 'Fixes', 'clock' => 'Schedule', 'backup-known' => 'Check_Backup', 'errors-known' => 'Check_Errors' );
	if ( isset( $from[ $name ] ) && class_exists( 'GuardNgin_' . $from[ $name ] ) ) {
		class_alias( 'GuardNgin_' . $from[ $name ], $class );
	}
} );

// Loaded on every request, so kept small: no errors for visitors, texts, what could not be read, settings, events, self-update, form test,
// email log, schedule, new pictures, the record of updates, the watch over important changes and the enquiries whose email failed.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-quiet.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-text.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-sight.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-settings.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-events.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-updates.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-formtest.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-maillog.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-clock.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-schedule.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-pictures.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-rules.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-record.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-watch.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-vault-link.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-vault.php';
// lane connect
require_once GUARDNGIN_DIR . 'includes/class-guardngin-portal.php';
// lane connect, first: a question of GuardNgin Portal is answered here, without any other work.
GuardNgin_Portal::init();
// lane clean.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-clean-timer.php';
// lane quiet
require_once GUARDNGIN_DIR . 'includes/class-guardngin-again.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-output.php';
// lane redirect.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-redirects.php';
// lane score.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-login-note.php';
// lane missing.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-new-address.php';
// lane lost: a form that a visitor sent, and that ended with an error.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-sent-form.php';
GuardNgin_Sent_Form::init();
// lane 153: the speech bubble in the bar at the top, where nobody needs it.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-bar.php';
// lane names
require_once GUARDNGIN_DIR . 'includes/class-guardngin-editor.php';

GuardNgin_Updates::init();
GuardNgin_Formtest::init();
GuardNgin_Maillog::init();
GuardNgin_Schedule::init();
GuardNgin_Pictures::init();
GuardNgin_Rules::init();
GuardNgin_Record::init();
GuardNgin_Watch::init();
GuardNgin_Vault::init();
GuardNgin_Clean_Timer::init(); // lane clean.
// lane quiet
GuardNgin_Again::init();
GuardNgin_Output::init();
// lane redirect.
GuardNgin_Redirects::init();
// lane missing.
GuardNgin_New_Address::init();
// lane 153
GuardNgin_Bar::init();
// lane names
GuardNgin_Editor::init();
// lane divi-order: the libraries of Divi come before the script that needs them.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-divi-order.php';
GuardNgin_Divi_Order::init();
// lane 157: what is left of an update when PHP was killed, and updates that close a known hole.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-way-home.php';
GuardNgin_Way_Home::init();

// lane standard: the timer of the standard settings.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard-timer.php';
GuardNgin_Standard_Timer::init();
GuardNgin_Login_Note::init(); // lane score: who is locked out reads until when.

// lane back: a standard plugin that somebody deleted or switched off.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-return.php';
GuardNgin_Return::init();

// The badge under the login form. Its file is loaded there only.
add_action( 'login_footer', GuardNgin_Quiet::hook( static function () {
	if ( GuardNgin_Quiet::load( 'badge' ) ) {
		GuardNgin_Badge::show();
	}
} ) );

// lane sender.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-sender.php';
GuardNgin_Sender::init();

// lane cache: WP Rocket takes the place of another cache plugin, in several requests.
add_action( 'guardngin_cache_swap', GuardNgin_Quiet::hook( static function () {
	guardngin_load_checks();
	GuardNgin_Cache_Swap::go_on();
} ) );
add_action( 'init', GuardNgin_Quiet::hook( static function () {
	// Runs in every request, so it asks only the options that WordPress has loaded anyway.
	if ( ! empty( wp_load_alloptions()['guardngin_cache_swap'] ) ) {
		guardngin_load_checks();
		GuardNgin_Cache_Swap::watch();
	}
} ), PHP_INT_MAX );
// lane security-switch: All-In-One Security takes the place of another security plugin, in the same way.
add_action( 'guardngin_security_swap', GuardNgin_Quiet::hook( static function () {
	guardngin_load_checks();
	GuardNgin_Security_Swap::go_on();
} ) );
add_action( 'init', GuardNgin_Quiet::hook( static function () {
	if ( ! empty( wp_load_alloptions()['guardngin_security_swap'] ) ) {
		guardngin_load_checks();
		GuardNgin_Security_Swap::watch();
	}
} ), PHP_INT_MAX );
// end of lane security-switch.
// A backup that GuardNgin has started is work of the night too: other websites of this server wait for it. It never waits itself.
foreach ( array( 'updraft_backupnow_backup_all', 'updraft_backup_resume' ) as $guardngin_name ) {
	add_action( $guardngin_name, GuardNgin_Quiet::hook( static function () {
		$new = get_option( 'guardngin_backup_new' );
		if ( ! empty( $new['own'] ) && empty( $new['end'] ) ) {
			require_once GUARDNGIN_DIR . 'includes/class-guardngin-lock.php';
			GuardNgin_Lock::pool();
		}
	} ), 1 );
}
unset( $guardngin_name );
// Every timer of GuardNgin looks first whether a killed PHP has left the large file of its proof of space behind.
foreach ( array( GuardNgin_Schedule::HOOK, GuardNgin_Schedule::PART, GuardNgin_Schedule::KEYS, GuardNgin_Schedule::FIX_OPEN, GuardNgin_Schedule::CSS, 'guardngin_cache_swap', /* lane security-switch */ 'guardngin_security_swap' ) as $guardngin_timer ) {
	add_action( $guardngin_timer, GuardNgin_Quiet::hook( static function () {
		guardngin_load_checks();
		GuardNgin_Backup_New::sweep();
	} ), 1 );
}
unset( $guardngin_timer );
// end of lane cache.

// lane backup: UpdraftPlus asks this right before it begins. In the timer of the backup, never in another request. The first part runs before
// UpdraftPlus opens its log: that changes the time of its folder.
foreach ( array( 'updraft_backup', 'updraft_backup_database' ) as $guardngin_name ) {
	add_action( $guardngin_name, GuardNgin_Quiet::hook( static function () {
		guardngin_load_checks();
		GuardNgin_Backup_Space::begins();
	} ), 1 );
}
unset( $guardngin_name );
add_filter( 'updraftplus_boot_backup', GuardNgin_Quiet::hook( static function ( $go, $files = null, $base = null ) {
	if ( ! $go || ( true !== $files && true !== $base ) ) {
		return $go; // A person has clicked "Backup Now".
	}
	guardngin_load_checks();
	GuardNgin_Runner::load( 'backup' );
	return GuardNgin_Backup_Space::may_start( $go, $files, $base );
} ), 10, 3 );

// lane sells: a paid order where somebody has said that nobody can buy. Everywhere else this only reads one option.
foreach ( array( 'processing', 'completed' ) as $guardngin_name ) {
	add_action( 'woocommerce_order_status_' . $guardngin_name, GuardNgin_Quiet::hook( static function ( $id, $order = null ) {
		$said = get_option( 'guardngin_sells' );
		if ( isset( $said['answer'] ) && 'no' === $said['answer'] ) {
			guardngin_load_checks();
			GuardNgin_Sells::paid( $order );
		}
	} ), 99, 2 );
}
unset( $guardngin_name );

// lane calm.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-calm.php';
GuardNgin_Calm::init();

// lane activity: who logged in, and who changed what. For History.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-activity.php';
GuardNgin_Activity::init();

// lane 156: somebody switched a plugin on or off, or changed the theme: the 24 hours until one of them goes by itself begin again.
foreach ( array( 'activated_plugin', 'deactivated_plugin', 'switch_theme' ) as $guardngin_name ) {
	add_action( $guardngin_name, GuardNgin_Quiet::hook( static function ( $file = '', $new = null, $old = null ) use ( $guardngin_name ) {
		if ( get_option( 'guardngin_goes' ) ) {
			guardngin_load_checks();
			$theme = 'switch_theme' === $guardngin_name;
			GuardNgin_Goes::switched( $theme ? '' : (string) $file, $theme && $old instanceof WP_Theme ? array( $old->get_stylesheet(), $old->get_template() ) : null ); // join holes
		}
	} ), 10, 3 );
}
unset( $guardngin_name );
// When PHP was killed while GuardNgin measured the space for a new backup, its large file can still be there. Every timer looks first.
foreach ( array( GuardNgin_Schedule::HOOK, GuardNgin_Schedule::PART, GuardNgin_Schedule::FIX_OPEN ) as $guardngin_timer ) {
	add_action( $guardngin_timer, GuardNgin_Quiet::hook( static function () {
		guardngin_load_checks();
		GuardNgin_Backup_New::sweep();
	} ), 1 );
}
unset( $guardngin_timer );
// end of lane 156.

// lane 170. The page for planned work: while it is off, nothing is loaded for it. WordPress has loaded these options in any case.
if ( ! empty( wp_load_alloptions()['guardngin_maintenance'] ) ) {
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-maintenance.php';
	GuardNgin_Maintenance::init();
}
// The website asks itself from which address its own requests come.
if ( isset( $_SERVER['HTTP_X_GUARDNGIN_OWN'] ) ) {
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-own-address.php';
	GuardNgin_Own_Address::init();
}
// end of lane 170.

/**
 * Load the checks and fixes. Only the admin page, the schedule and WP-CLI need them.
 */
function guardngin_load_checks() {
	if ( class_exists( 'GuardNgin_Runner', false ) ) {
		// It is the last one.
		return;
	}
	if ( ! is_file( GUARDNGIN_DIR . 'includes/class-guardngin-runner.php' ) ) {
		// Deleted, or an update is half done. PHP would stop at a missing file; this can be caught.
		throw new RuntimeException( 'The files of GuardNgin are not there.' );
	}
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-tools.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-attribute.php'; // lane less-notices
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-edit-links.php'; // lane less-notices
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-lock.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-job.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-pace.php'; // lane slow
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-stops.php'; // lane round-dies
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-tidy.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-login-keys.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-cache-rule.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-loader.php'; // lane loader
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-rights.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-clean.php'; // lane clean: it brings its parts along.
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-fixes.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-parents.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-old-pictures.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-vault-install.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-vault-past.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-vault-work.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-way.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-mail-why.php'; // lane 155
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-mail-ask.php'; // lane mailbox-again
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-used-css.php';
	// lane law. The check loads the files for the pages and the countries itself.
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-law.php';
	// lane cache.
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-backup-look.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-backup-new.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-plugin-list.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-cache-others.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-page-test.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-cache-swap.php';
	// end of lane cache.
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-security-swap.php'; // lane security-switch.
	// lane backup.
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-backup-space.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-backup-old.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-backup-names.php'; // lane whole
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-return-work.php'; // lane back.
	// lane calm.
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-comments.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-aios-copies.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-rocket-look.php';
	// lane rocket-own
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-page-css.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-rocket-own.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-idle.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-sells.php'; // lane sells.
	// lane quiet
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-over.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-privacy.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-output-fix.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-named.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-divitest.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-places.php'; // lane pictures-late
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-memory.php'; // lane memory
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-values.php'; // lane values
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-maintenance.php'; // lane maintenance
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-below.php'; // lane look156
	// lane names
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-editor-off.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-names.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-sender-look.php'; // lane sender
	// lane 170
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-suspect.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-own-address.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-year.php'; // lane copyright-year
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-runner.php';
}

if ( is_admin() ) {
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
	GuardNgin_Admin::init();
	// lane redirect.
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-redirect-page.php';
	GuardNgin_Redirect_Page::init();
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-cli.php';
	WP_CLI::add_command( 'guardngin', 'GuardNgin_CLI' );
	GuardNgin_Portal::commands(); // lane connect
}

register_activation_hook( __FILE__, array( 'GuardNgin_Schedule', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'GuardNgin_Schedule', 'deactivate' ) );
register_deactivation_hook( __FILE__, array( 'GuardNgin_Portal', 'deactivate' ) ); // lane connect
