<?php
/**
 * Run all checks on a site where GuardNgin is NOT installed, without writing anything there.
 *
 * Copy this folder outside the public folder, then: wp eval-file ~/gn-try/tests/readonly-run.php > result.json
 * No option, no cache clean, no email, no form test, no fix. Every query that changes data is stopped and counted.
 * Only some parts: wp eval-file ~/gn-try/tests/readonly-run.php backup. "space" says how much space the hosting account has.
 * An older version is on the website: wp --skip-plugins=guardngin eval-file ... Then that one is not loaded in this command.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'GUARDNGIN_VERSION' ) ) {
	WP_CLI::error( 'GuardNgin is installed here. Use: wp guardngin check' );
}
define( 'GUARDNGIN_READONLY', true );
define( 'GUARDNGIN_VERSION', 'readonly' );
define( 'GUARDNGIN_FILE', dirname( __DIR__ ) . '/guardngin.php' );
define( 'GUARDNGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'GUARDNGIN_URL', '' );
define( 'GUARDNGIN_BASENAME', 'guardngin/guardngin.php' );

$GLOBALS['guardngin_blocked'] = array();
add_filter(
	'query',
	static function ( $sql ) {
		if ( preg_match( '~^[\s(]*(INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|CREATE|TRUNCATE|OPTIMIZE|REPAIR|RENAME|LOCK|SET\s+GLOBAL)\b~i', $sql ) ) {
			$GLOBALS['guardngin_blocked'][] = substr( preg_replace( '~\s+~', ' ', $sql ), 0, 140 );
			return 'SELECT 1';
		}
		return $sql;
	},
	PHP_INT_MAX
);
add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
remove_action( 'shutdown', 'wp_ob_end_flush_all', 1 );

foreach ( array( 'quiet', 'stops', 'text', 'settings', 'events', 'formtest', 'maillog', 'clock', 'schedule', 'pictures', 'rules', 'record', /* lane names */ 'editor', 'watch', 'vault-link', 'vault', 'again', 'output', 'updates', 'bar', 'sight', 'tools', 'attribute', 'edit-links', 'lock', 'job', /* lane slow */ 'pace', 'tidy', 'login-keys', 'htaccess', 'headers', 'https', 'includes', 'logins', 'cache-rule', 'loader', 'rights', /* lane redirect: */ 'redirects', 'clean-timer', 'clean-list', 'clean-copy', 'clean-files', 'clean-proof', 'clean-look', 'clean-moved', 'clean', 'fixes', 'parents', 'old-pictures', 'used-css', 'vault-install', 'vault-past', 'vault-work', 'way', 'over', 'privacy', 'output-fix', 'named', 'divitest', 'places', 'memory', /* lane values */ 'values', /* lane maintenance */ 'maintenance', /* lane copyright-year */ 'year', /* lane look156 */ 'below', 'portal', /* lane back: */ 'return', 'return-work', /* lane calm: */ 'calm', 'comments', 'aios-copies', 'rocket-look', 'idle', /* lane sells */ 'sells', /* lane law */ 'law', /* lane cache */ 'backup-look', 'backup-new', 'plugin-list', 'cache-others', 'page-test', 'cache-swap', /* lane security-switch */ 'security-swap', /* lane 170 */ 'suspect', 'own-address', /* lane names */ 'editor-off', 'names', /* lane sender */ 'sender', 'sender-look', 'runner', /* lane 157: */ 'way-home', /* lane activity */ 'activity' ) as $guardngin_file ) {
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-' . $guardngin_file . '.php';
}

/** lane 157: the code for updates asks for it. Everything is loaded already. */
function guardngin_load_checks() {}

$guardngin_out = array();
foreach ( array_intersect( array_keys( GuardNgin_Runner::modules() ), empty( $args ) ? array_keys( GuardNgin_Runner::modules() ) : $args ) as $guardngin_id ) {
	$guardngin_out[ $guardngin_id ] = GuardNgin_Runner::run( $guardngin_id );
}
echo wp_json_encode(
	array(
		'site'    => home_url( '/' ),
		'time'    => time(),
		'blocked' => $GLOBALS['guardngin_blocked'],
		'memory'  => round( memory_get_peak_usage( true ) / 1048576 ) . ' MB',
		'space'   => class_exists( 'GuardNgin_Backup_Space', false ) && ( GuardNgin_Backup_Space::look( null, true ) || true ) ? GuardNgin_Backup_Space::numbers() : null, // lane backup.
		'modules' => $guardngin_out,
	),
	JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
), "\n";
