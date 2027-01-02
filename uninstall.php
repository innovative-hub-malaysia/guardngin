<?php
/**
 * Delete everything GuardNgin saved. It holds only its own settings and results, no data of visitors.
 *
 * @package GuardNgin
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// WP-CLI can switch it off, call this and delete the files in one process: then its hooks are still there.
if ( class_exists( 'GuardNgin_Quiet', false ) && is_callable( array( 'GuardNgin_Quiet', 'over' ) ) ) {
	GuardNgin_Quiet::over( true );
}

if ( ! function_exists( 'guardngin_uninstall_site' ) ) {
	/**
	 * One site.
	 */
	function guardngin_uninstall_site() {
		// Copies of deleted files, each in an option of its own.
		foreach ( array_keys( (array) get_option( 'guardngin_copies', array() ) ) as $key ) {
			delete_option( 'guardngin_copy_' . $key );
		}
		foreach ( array( 'settings', 'events', 'results', 'round', 'history', 'alerted', 'fix_log', 'mail_log', 'form_tests', 'form_auto', 'form_token', 'update_failed', 'clearing', 'rules', 'rules_open', 'db_size', 'mail_servers', 'jobs', 'lock', 'last', 'version', 'fix_off', 'holes', 'updating', 'versions', 'offer', 'back', 'keys', 'old_pictures', 'pictures_now', 'used_css', 'closed', 'myisam', 'fix_open', 'headers', 'includes', 'htaccess_open', 'htaccess_tried', 'https', 'https_open', 'steps', 'leftovers', 'leftovers_open', 'copies', 'cache_rule', 'cache_open', 'rights', 'vault', 'unsent', 'unsent_partly', 'unsent_past', 'email', 'chain', /* lane quiet-wait */ 'turn' ) as $name ) {
			delete_option( 'guardngin_' . $name );
		}
		// lane connect
		foreach ( array( 'ignored', 'portal', 'portal_key' ) as $name ) {
			delete_option( 'guardngin_' . $name );
		}
		wp_clear_scheduled_hook( 'guardngin_portal_report' );
		// lane 157
		foreach ( array( 'updates', 'update_seen', 'update_wait', 'update_active', 'update_log', 'update_job', 'update_bad', 'update_same', 'update_holes', 'update_rocket' ) as $name ) {
			delete_option( 'guardngin_' . $name );
		}
		wp_clear_scheduled_hook( 'guardngin_update_night' );
		wp_clear_scheduled_hook( 'guardngin_update_pages' );
		delete_option( 'guardngin_bar' ); // lane 153
		// lane 170
		foreach ( array( 'apps_off', 'suspect', 'maintenance', 'maintenance_page', 'own_address' ) as $name ) {
			delete_option( 'guardngin_' . $name );
		}
		foreach ( array( 'guardngin_old_sessions', 'guardngin_maintenance' ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
		// lane log
		delete_option( 'guardngin_old_ini' );
		delete_option( 'guardngin_loader' ); // lane loader
		delete_option( 'guardngin_logs_none' );
		delete_option( 'guardngin_sender' ); // lane sender
		wp_clear_scheduled_hook( 'guardngin_bar' ); // lane 153
		// lane quiet
		delete_option( 'guardngin_again' );
		delete_option( 'guardngin_stops' );
		delete_option( 'guardngin_waiting' );
		foreach ( array( 'https', 'still', 'videos', /* lane zoom */ 'access', 'robot' ) as $name ) {
			delete_option( 'guardngin_out_' . $name );
		}
		delete_option( 'guardngin_gone_at' ); // lane zoom
		wp_clear_scheduled_hook( 'guardngin_plugin_gone' ); // lane zoom
		wp_clear_scheduled_hook( 'guardngin_pages_due' ); // lane 155
		delete_option( 'guardngin_pages_since' ); // lane 155
		wp_clear_scheduled_hook( 'guardngin_again' );
		// lane activity
		delete_option( 'guardngin_activity' );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS `' . $GLOBALS['wpdb']->prefix . 'guardngin_activity`' ); // phpcs:ignore WordPress.DB -- own table.
		// lane redirect: the list of redirects is work of people. It stays, unless a person ticked the box for it (until 1.5.1), or the constant says that
		// everything goes. What visitors did not find, and the rest, always goes.
		$leave = get_option( 'guardngin_redirect_leave' ) || ( defined( 'GUARDNGIN_REMOVE_ALL' ) && GUARDNGIN_REMOVE_ALL );
		foreach ( $leave ? array( 'missed', 'redirects' ) : array( 'missed' ) as $name ) {
			$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS `' . $GLOBALS['wpdb']->prefix . 'guardngin_' . $name . '`' ); // phpcs:ignore WordPress.DB -- own table.
		}
		// Copies that waited for the end of the move from Redirection.
		$leave || $GLOBALS['wpdb']->get_var( "SHOW TABLES LIKE '" . $GLOBALS['wpdb']->esc_like( $GLOBALS['wpdb']->prefix . 'guardngin_redirects' ) . "'" ) && $GLOBALS['wpdb']->query( 'DELETE FROM `' . $GLOBALS['wpdb']->prefix . 'guardngin_redirects` WHERE active > 1' ); // phpcs:ignore WordPress.DB -- own table.
		foreach ( array( 'redirects', 'redirect_move', 'redirect_leave', 'redirect_no', /* lane 156 */ 'redirect_before', /* lane 155 */ 'redirect_keys' ) as $name ) {
			delete_option( 'guardngin_' . $name );
		}
		wp_clear_scheduled_hook( 'guardngin_redirect_move_on' );
		delete_option( 'external_updates-guardngin' );
		// lane law.
		delete_option( 'guardngin_law' );
		delete_option( 'guardngin_watch' );
		delete_option( 'guardngin_watch_notes' );
		// lane standard.
		foreach ( array( 'guardngin_standard', 'guardngin_standard_open', 'guardngin_standard_times', 'guardngin_standard_trial', 'guardngin_standard_proxy', 'guardngin_ad_links' ) as $name ) {
			delete_option( $name );
		}
		wp_clear_scheduled_hook( 'guardngin_standard_open' );
		delete_option( 'guardngin_sells' ); // lane sells.
		// lane back.
		delete_option( 'guardngin_return' );
		wp_clear_scheduled_hook( 'guardngin_return' );
		delete_option( 'guardngin_rocket_fonts' );
		wp_clear_scheduled_hook( 'guardngin_rocket_fonts' );
		$dir = ( defined( 'WP_ROCKET_CACHE_ROOT_PATH' ) ? WP_ROCKET_CACHE_ROOT_PATH : WP_CONTENT_DIR . '/cache/' ) . 'fonts/' . get_current_blog_id() . '/google-fonts/guardngin';
		if ( is_dir( $dir ) && ! is_link( $dir ) ) {
			foreach ( new FilesystemIterator( $dir ) as $file ) {
				unlink( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		// lane score.
		delete_option( 'guardngin_standard_hand' );
		// lane cache.
		foreach ( array( 'guardngin_backup_look', 'guardngin_backup_new', 'guardngin_cache_swap', 'guardngin_cache_old', 'guardngin_rocket_test', 'guardngin_rocket_looked' ) as $name ) {
			delete_option( $name );
		}
		wp_clear_scheduled_hook( 'guardngin_cache_swap' );
		// end of lane cache.
		// lane security-switch.
		delete_option( 'guardngin_security_swap' );
		delete_option( 'guardngin_security_old' );
		wp_clear_scheduled_hook( 'guardngin_security_swap' );
		// lane backup.
		foreach ( array( 'guardngin_backup_space', 'guardngin_backup_files', 'guardngin_backup_old', 'guardngin_backup_smaller', 'guardngin_backup_zip' ) as $name ) {
			delete_option( $name );
		}
		delete_option( 'guardngin_backup_names' ); // lane whole
		delete_option( 'guardngin_rocket_lists' ); // lane small141
		delete_post_meta_by_key( '_guardngin_remade' ); // lane pictures-late
		// lane missing
		delete_option( 'guardngin_new_address' );
		wp_clear_scheduled_hook( 'guardngin_new_address' );
		foreach ( array( '_guardngin_queue', '_guardngin_left', '_guardngin_failed', '_guardngin_copies', '_guardngin_old', '_guardngin_saved' ) as $key ) {
			delete_post_meta_by_key( $key );
		}
		delete_transient( 'guardngin_php_token' );
		// lane memory
		delete_transient( 'guardngin_php_memory' );
		delete_transient( 'guardngin_memory_tries' );
		delete_option( 'guardngin_memory_copy' );
		delete_option( 'guardngin_values_copy' ); // lane values
		// lane maintenance
		delete_option( 'guardngin_update_page' );
		delete_option( 'guardngin_contact' );
		wp_clear_scheduled_hook( 'guardngin_memory' );
		delete_option( 'guardngin_pace' ); // lane slow
		delete_option( 'guardngin_rest' ); // lane gentle
		// lane slow
		delete_transient( 'guardngin_twice' );
		delete_transient( 'guardngin_same' ); // 1.5.18
		delete_transient( 'guardngin_known' );
		// lane clean: the copies of what removed plugins left behind, and the list of them.
		foreach ( array( 'clean_jobs', 'clean_at', 'clean_seen', 'clean_prints', 'clean_meant', 'managewp_keep', 'old_managewp', 'cache_old' ) as $name ) {
			delete_option( 'guardngin_' . $name );
		}
		wp_clear_scheduled_hook( 'guardngin_clean_work' );
		// lane 156
		foreach ( array( 'goes', 'goes_keep', 'goes_set', 'standard', 'standard_open', 'backup_space', 'backup_new' ) as $name ) {
			delete_option( 'guardngin_' . $name );
		}
		delete_option( 'guardngin_fix_rounds' ); // lane pictures-late
		// lane names
		delete_option( 'guardngin_no_editor' );
		delete_site_option( 'guardngin_no_editor' );
		delete_option( 'guardngin_names_done' );
		// lane copyright-year
		delete_option( 'guardngin_year_copy' );
		delete_option( 'guardngin_year_done' );
		delete_transient( 'guardngin_editor_key' );
		delete_option( 'guardngin_sent_forms' ); // lane lost. A copy of an image that a person has chosen stays: a page shows it.
		// lane 155
		delete_option( 'guardngin_breaks' );
		delete_option( 'guardngin_stops' ); // lane round-dies
		delete_option( 'guardngin_php' );
		delete_option( 'guardngin_missed_minute' );
		delete_option( 'guardngin_places' ); // lane pictures-late
		delete_option( 'guardngin_parts' ); // lane pictures-late
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'DROP TABLE IF EXISTS %i', $GLOBALS['wpdb']->prefix . 'guardngin_copy' ) );
		// lane pictures: the file that proves free space. PHP can be killed while it is there.
		$file = wp_get_upload_dir()['basedir'] . '/guardngin-space.tmp';
		if ( is_file( $file ) || is_link( $file ) ) {
			unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		foreach ( array( 'guardngin_round', 'guardngin_round_part', 'guardngin_pictures', 'guardngin_old_pictures', 'guardngin_update_result', 'guardngin_keys', 'guardngin_used_css', 'guardngin_vault', 'guardngin_fix_open', 'puc_cron_check_updates-guardngin' ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
}

// Normally switching off has done this already: the lines in the public folder and the file in wp-includes go. First, because
// the options say what is not finished.
foreach ( array( 'rules', 'steps', 'logs' /* lane log */, 'htaccess', 'headers', 'https', 'includes' ) as $guardngin_name ) {
	if ( ! class_exists( 'GuardNgin_' . ucfirst( $guardngin_name ), false ) && is_file( __DIR__ . '/includes/class-guardngin-' . $guardngin_name . '.php' ) ) {
		require_once __DIR__ . '/includes/class-guardngin-' . $guardngin_name . '.php';
	}
}
if ( class_exists( 'GuardNgin_Headers', false ) && class_exists( 'GuardNgin_Includes', false ) ) {
	class_exists( 'GuardNgin_Https', false ) && GuardNgin_Https::leave();
	class_exists( 'GuardNgin_Logs', false ) && GuardNgin_Logs::leave(); // lane log
	GuardNgin_Headers::leave();
	GuardNgin_Includes::is_ours() && GuardNgin_Includes::open();
}
// lane memory: its file in mu-plugins, and its lines in .user.ini. One for a whole network, and the main website knows the copy.
if ( is_file( __DIR__ . '/includes/class-guardngin-memory.php' ) ) {
	require_once __DIR__ . '/includes/class-guardngin-memory.php';
	GuardNgin_Memory::out();
}
// lane values: its lines in .user.ini.
if ( is_file( __DIR__ . '/includes/class-guardngin-values.php' ) ) {
	require_once __DIR__ . '/includes/class-guardngin-values.php';
	// While its lines are still in the file, the rule that closes the file stays.
	! GuardNgin_Values::out() && class_exists( 'GuardNgin_Headers', false ) && class_exists( 'GuardNgin_Ini_Rule', false ) && GuardNgin_Ini_Rule::leave();
}
// lane maintenance: its page for the minutes of an update. The page from before comes back.
if ( is_file( __DIR__ . '/includes/class-guardngin-maintenance.php' ) ) {
	foreach ( array( 'sight', 'lock', 'htaccess', 'maintenance' ) as $guardngin_name ) {
		class_exists( 'GuardNgin_' . ucfirst( $guardngin_name ), false ) || require_once __DIR__ . '/includes/class-guardngin-' . $guardngin_name . '.php';
	}
	GuardNgin_Maintenance::leave();
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $guardngin_id ) {
		switch_to_blog( $guardngin_id );
		guardngin_uninstall_site();
		restore_current_blog();
	}
} else {
	guardngin_uninstall_site();
}
// lane deletions-safe: a plugin or theme that was being deleted comes back. Nobody is there any more who ends that.
if ( is_file( WP_CONTENT_DIR . '/guardngin/clean/away.php' ) && is_file( __DIR__ . '/includes/guard.php' ) ) {
	class_exists( 'GuardNgin_Guard', false ) || require_once __DIR__ . '/includes/guard.php';
	$guardngin_away = class_exists( 'GuardNgin_Guard', false ) && method_exists( 'GuardNgin_Guard', 'away' ) ? GuardNgin_Guard::away() : null;
	$guardngin_away && GuardNgin_Guard::home( $guardngin_away['id'] );
}
// lane 157: the copies of plugins before their updates. While an update is open, its folder and the guard stay: the guard brings the old
// version back without GuardNgin, and removes itself.
if ( ! is_file( WP_CONTENT_DIR . '/guardngin/update/open.php' ) && ! is_file( WP_CONTENT_DIR . '/guardngin/update/back.php' ) && ! is_file( WP_CONTENT_DIR . '/guardngin/clean/away.php' ) /* lane deletions-safe */ && is_file( __DIR__ . '/includes/class-guardngin-pack.php' ) ) {
	class_exists( 'GuardNgin_Pack', false ) || require_once __DIR__ . '/includes/class-guardngin-pack.php';
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin/update' );
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin/versions' );
	$guardngin_file = WP_CONTENT_DIR . '/fatal-error-handler.php';
	if ( is_file( $guardngin_file ) && false !== strpos( (string) file_get_contents( $guardngin_file ), 'final class GuardNgin_Guard' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		unlink( $guardngin_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
// lane 170
delete_site_option( 'guardngin_apps_off' );
delete_metadata( 'user', 0, 'guardngin_old_sessions', '', true );
delete_metadata( 'user', 0, 'guardngin_ended_sessions', '', true );
// The proof of each site that it was looked at, see GuardNgin_Watch::proof_file().
if ( is_dir( WP_CONTENT_DIR . '/guardngin' ) ) {
	// lane at-once: repair.lock, see GuardNgin_Lock::alone().
	array_map( 'unlink', array_merge( (array) glob( WP_CONTENT_DIR . '/guardngin/proof-*.php' ), (array) glob( WP_CONTENT_DIR . '/guardngin/repair.lock' ), is_file( WP_CONTENT_DIR . '/guardngin/clean/away.php' ) ? array() : array_filter( array( WP_CONTENT_DIR . '/guardngin/clean/home.php', WP_CONTENT_DIR . '/guardngin/clean/fresh', WP_CONTENT_DIR . '/guardngin/clean/door' ), 'is_file' ) ) );
	foreach ( array( '/guardngin/clean', '/guardngin' ) as $guardngin_name ) {
		if ( is_dir( WP_CONTENT_DIR . $guardngin_name ) && 2 === count( (array) scandir( WP_CONTENT_DIR . $guardngin_name ) ) ) {
			rmdir( WP_CONTENT_DIR . $guardngin_name ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}
}
// lane pictures: the lock for all websites of this server account goes too, unless another website needs it now.
if ( ! class_exists( 'GuardNgin_Lock', false ) && is_file( __DIR__ . '/includes/class-guardngin-lock.php' ) ) {
	require_once __DIR__ . '/includes/class-guardngin-lock.php';
}
class_exists( 'GuardNgin_Lock', false ) && method_exists( 'GuardNgin_Lock', 'remove' ) && GuardNgin_Lock::remove();
delete_site_option( 'external_updates-guardngin' );
delete_site_option( 'guardngin_vault_files' );
delete_site_option( 'guardngin_standard_files' ); // lane standard.
// lane 155
delete_site_option( 'guardngin_vault_newest' );
delete_site_option( 'guardngin_newest' );
