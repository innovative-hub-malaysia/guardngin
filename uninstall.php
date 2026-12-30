<?php
/**
 * Delete everything GuardNgin saved. It holds only its own settings and results, no data of visitors.
 *
 * @package GuardNgin
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'settings', 'results', 'round', 'history', 'alerted', 'fix_log', 'mail_log', 'form_tests', 'db_size' ) as $guardngin_name ) {
	delete_option( 'guardngin_' . $guardngin_name );
}
delete_transient( 'guardngin_php_token' );
delete_site_option( 'external_updates-guardngin' );
wp_clear_scheduled_hook( 'guardngin_round' );
wp_clear_scheduled_hook( 'guardngin_round_part' );
wp_clear_scheduled_hook( 'puc_cron_check_updates-guardngin' );
