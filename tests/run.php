<?php
/**
 * Unit tests without WordPress: php tests/run.php [checks plugin review pictures second third where fourth parents rules keys auto watch join house cacherule rights quiet site trial usedcss headers https small leftovers calm chain proofs output fresh clean moved vault look truth sight portal ignored signs notice over again named divi divi-order loud law standard standard-install standard-updraft standard-login standard-firewall standard-aios opens pluginlist swap standard-rocket three return backup-space backup-standard sells redirect missing late stays look2 image lost goes security-swap address update closing both saved loads]
 *
 * Without names: all of them. Each part runs in a PHP of its own, so none needs another one before it, see share.php.
 * SODIUM_COMPAT=<wp-includes/sodium_compat> tests the signature on a PHP without sodium.
 * With names they can run at the same time, each with its own temporary folder.
 *
 * @package GuardNgin
 */

error_reporting( E_ALL );
ini_set( 'log_errors', '0' ); // What GuardNgin_Quiet logs. Its own tests switch it on.
// Every run has a folder of its own for all its files, also for those of the PHPs that it starts. The number of a process comes again.
$own = rtrim( getenv( 'TMPDIR' ) ? getenv( 'TMPDIR' ) : '/tmp', '/' ) . '/guardngin-run-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) );
mkdir( $own );
putenv( "TMPDIR=$own" ); // Before the first sys_get_temp_dir().
/** Take a folder of a run away. A link goes, and what it leads to stays. */
function gn_sweep_run( $dir ) {
	@chmod( $dir, 0700 );
	foreach ( array_diff( (array) @scandir( $dir ), array( '.', '..', '' ) ) as $f ) {
		is_dir( "$dir/$f" ) && ! is_link( "$dir/$f" ) ? gn_sweep_run( "$dir/$f" ) : @unlink( "$dir/$f" );
	}
	@rmdir( $dir );
}
// A run that another one started leaves this to that one: its PHP may have no functions for files.
$first = ! getenv( 'GN_RUN' );
putenv( 'GN_RUN=1' );
foreach ( $first && function_exists( 'posix_kill' ) ? glob( dirname( $own ) . '/guardngin-run-*', GLOB_ONLYDIR ) : array() as $dir ) {
	// Of a run that somebody stopped hard.
	if ( preg_match( '~-run-(\d+)-[0-9a-f]{8}$~', $dir, $m ) && ! posix_kill( (int) $m[1], 0 ) ) {
		gn_sweep_run( $dir );
	}
}
$from = getmypid();
$first && register_shutdown_function( static function () use ( $own, $from ) {
	// As the very last one: others still use their files.
	register_shutdown_function( static function () use ( $own, $from ) {
		getmypid() === $from && gn_sweep_run( $own );
	} );
} );
define( 'ABSPATH', str_replace( '\\', '/', realpath( sys_get_temp_dir() ) ) . '/guardngin-tests-' . getmypid() . '/' );
define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
define( 'WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins' );
define( 'WPINC', 'wp-includes' );
foreach ( array( 'MINUTE' => 60, 'HOUR' => 3600, 'DAY' => 86400, 'WEEK' => 604800 ) as $k => $v ) {
	define( $k . '_IN_SECONDS', $v );
}
define( 'KB_IN_BYTES', 1024 );
define( 'MB_IN_BYTES', 1048576 );
define( 'GB_IN_BYTES', 1073741824 );
define( 'GUARDNGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'GUARDNGIN_URL', 'http://www.example.com/wp-content/plugins/guardngin/' );
define( 'GUARDNGIN_BASENAME', 'guardngin/guardngin.php' );
define( 'GUARDNGIN_VERSION', '9.0.0' );
require __DIR__ . '/share.php'; // Each part in a PHP of its own.
GN_Share::start( $first );
set_error_handler(
	static function ( $no, $text, $file, $line ) {
		if ( ! ( error_reporting() & $no ) ) {
			return true; // Silenced on purpose with @.
		}
		if ( GN_Share::skips() ) {
			return true; // Another PHP runs this piece, and it says so.
		}
		echo "PHP: $text in " . basename( $file ) . ":$line\n";
		$GLOBALS['failed']++;
		return true;
	}
);

if ( ! function_exists( 'sodium_crypto_box' ) && getenv( 'SODIUM_COMPAT' ) ) {
	// As wp-includes/compat.php does it.
	require getenv( 'SODIUM_COMPAT' ) . '/autoload.php';
}
require __DIR__ . '/stubs.php';
foreach ( array( 'quiet', 'text', 'sight', 'settings', 'events', 'formtest', 'maillog', 'schedule', 'pictures', 'rules', 'record', /* lane names */ 'editor', 'watch', 'vault-link', 'vault', /* lane lost */ 'sent-form', 'updates', 'calm', 'portal', 'clean-timer', 'again', 'output', /* lane sender */ 'sender', 'tools', 'attribute', 'edit-links', 'lock', 'job', /* lane slow */ 'pace', /* lane round-dies */ 'stops', 'tidy', 'login-keys', 'htaccess', 'headers', 'https', 'includes', 'logins', 'cache-rule', 'loader', 'rights', 'clean-list', 'clean-copy', 'clean-files', 'clean-proof', 'clean-look', 'clean-moved', 'clean', 'fixes', 'parents', 'old-pictures', 'used-css', 'vault-install', 'vault-past', 'vault-work', 'way', 'over', 'privacy', 'output-fix', 'named', 'divitest', 'places', 'memory', /* lane values */ 'values', /* lane maintenance */ 'maintenance', /* lane look156 */ 'below', 'words', 'comments', 'aios-copies', 'rocket-look', 'idle', /* lane calm */ 'sells', /* lane sells */ 'report', /* lane cache */ 'backup-look', 'backup-new', 'plugin-list', 'cache-others', 'page-test', 'cache-swap', /* lane security-switch */ 'security-swap', /* lane backup */ 'backup-space', 'backup-smaller', 'backup-old', /* lane whole */ 'backup-names', /* lane lost */ 'found-image', /* lane names */ 'editor-off', 'names', /* lane sender */ 'sender-look', /* lane 170 */ 'suspect', 'own-address', 'runner' ) as $f ) {
	if ( 'tools' === $f && in_array( 'vault-light', $argv, true ) ) {
		break; // A request of a visitor: guardngin.php loads only the ones before.
	}
	if ( is_file( GUARDNGIN_DIR . "includes/class-guardngin-$f.php" ) ) {
		require_once GUARDNGIN_DIR . "includes/class-guardngin-$f.php";
	}
}
class_exists( 'GuardNgin_Backup_Names', false ) && GuardNgin_Backup_Names::$wait = 0; // lane whole, not in a request of a visitor: the websites of other parts have made-up backups. Nothing waits until they are compared.
// lane 157: the engine for updates. A request of a visitor has only the first file.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-way-home.php';
foreach ( in_array( 'vault-light', $argv, true ) ? array() : array( 'plugin-list', 'pack', 'update-data', 'update-parts', 'update-pages', 'window', 'update-same', 'update-plan', 'update', 'update-undo', 'update-steps', 'update-calm', 'update-night', 'update-points', 'update-holes', 'update-rocket' ) as $f ) {
	require_once GUARDNGIN_DIR . "includes/class-guardngin-$f.php";
}
// lane standard.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard-timer.php';
// lane back.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-return.php';
in_array( 'vault-light', $argv, true ) || require_once GUARDNGIN_DIR . 'includes/class-guardngin-return-work.php';
// lane score.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-login-note.php';
// lane activity.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-activity.php';
// lane missing.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-bar.php'; // lane 153
require_once GUARDNGIN_DIR . 'includes/class-guardngin-new-address.php';
// lane redirect.
require_once GUARDNGIN_DIR . 'includes/class-guardngin-redirects.php';
in_array( 'vault-light', $argv, true ) || GuardNgin_Redirects::load(); // Not in a request of a visitor.
foreach ( in_array( 'vault-light', $argv, true ) ? array() : array( 'backup', 'php', 'security', 'hacked', 'files', 'speed', 'pictures', 'housekeeping', 'email', 'forms', 'content', 'errors', 'maillog', 'vault' ) as $f ) {
	require GUARDNGIN_DIR . "includes/checks/$f.php";
}

require_once GUARDNGIN_DIR . 'includes/class-guardngin-divi-order.php'; // lane divi-order

// lane backup: no test asks a program of this computer how much space there is.
if ( class_exists( 'GuardNgin_Backup_Space', false ) ) {
	GuardNgin_Backup_Space::$run = static function () {
		return null;
	};
	GuardNgin_Backup_Space::$home = array( ABSPATH . 'nowhere/public_html', ABSPATH ); // And none reads its file of cPanel.
}
// lane pictures: the lock for all websites of a server has a folder of its own here.
if ( class_exists( 'GuardNgin_Lock', false ) ) {
	GuardNgin_Lock::$folder = sys_get_temp_dir() . '/guardngin-pool-' . getmypid();
	wipe( GuardNgin_Lock::$folder ); // See stubs.php: from a PHP that was killed.
	mkdir( GuardNgin_Lock::$folder );
	register_shutdown_function( static function ( $dir ) {
		foreach ( array_diff( scandir( $dir ), array( '.', '..' ) ) as $f ) {
			unlink( "$dir/$f" );
		}
		rmdir( $dir );
	}, GuardNgin_Lock::$folder );
}

// lane pictures: test-chain.php asks a PHP of its own, with a constant or without a function.
if ( getenv( 'GN_CHAIN' ) ) {
	foreach ( array_filter( explode( ',', getenv( 'GN_CHAIN' ) ) ) as $name ) {
		define( $name, true );
	}
	if ( getenv( 'GN_MAY' ) ) {
		// test-oldpics.php: may a person start the work with such a constant?
		GuardNgin_Rules::set_sending( 'yes' );
		echo 'MAY:' . ( GuardNgin_Pictures_Now::may() ? 'yes' : 'no' ) . "\n";
		exit;
	}
	$GLOBALS['stub_timer']  = true;
	$GLOBALS['cron']        = array( 'guardngin_round_part' => time() + (int) getenv( 'GN_NEXT' ) );
	$GLOBALS['zone']        = sprintf( '%+03d:00', ( 39 - (int) gmdate( 'G' ) ) % 24 - 12 );
	$GLOBALS['post_server'] = static function () {
		$GLOBALS['calls'] = 1 + ( isset( $GLOBALS['calls'] ) ? $GLOBALS['calls'] : 0 );
	};
	$GLOBALS['server']      = static function () {
		return array( 'code' => 400, 'headers' => array(), 'body' => '0' );
	};
	$at = time();
	GuardNgin_Schedule::may( 'guardngin_round_part' );
	GuardNgin_Schedule::follow();
	do_action( 'shutdown' );
	echo 'CHAIN:' . json_encode( array( isset( $GLOBALS['calls'] ) ? $GLOBALS['calls'] : 0, time() - $at, get_option( 'guardngin_chain' ) ? 1 : 0 ) ) . "\n";
	exit;
}

// lane clean: the tests of the older points are about the search itself. test-clean.php switches this on.
if ( class_exists( 'GuardNgin_Clean_List', false ) ) {
	GuardNgin_Clean_List::$points = false;
}

// Nobody waits for real: a pause moves this clock on.
$GLOBALS['slept']       = 0;
GuardNgin_Rules::$clock = array(
	static function () {
		return microtime( true ) + $GLOBALS['slept'];
	},
	static function ( $seconds ) {
		$GLOBALS['slept'] += $seconds;
	},
);

// lane law. Not in a request of a visitor.
if ( ! in_array( 'vault-light', $argv, true ) ) {
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-law.php';
	require GUARDNGIN_DIR . 'includes/checks/law.php';
}
// The number of modules, for every test that needs it: more lanes add one.
define( 'GN_N', class_exists( 'GuardNgin_Runner', false ) ? count( GuardNgin_Runner::modules() ) : 0 );

// lane quiet: the sweep has its own.
if ( ! in_array( 'sweep', $argv, true ) ) {
	function get_post( $id ) {
		// lane redirect: its tests have a real table of posts.
		if ( isset( $GLOBALS['redirect_stub']['get_post'], $GLOBALS['wpdb']->posts ) && $GLOBALS['wpdb'] instanceof Redirect_Db ) {
			return $GLOBALS['redirect_stub']['get_post']( $id );
		}
		if ( isset( $GLOBALS['stub_full'] ) ) { // lane less-notices: with title and kind.
			return isset( $GLOBALS['stub_full'][ $id ] ) ? $GLOBALS['stub_full'][ $id ] : null;
		}
		return isset( $GLOBALS['stub_posts'][ $id ] ) ? (object) array( 'ID' => $id, 'post_status' => 'publish', 'post_modified_gmt' => $GLOBALS['stub_posts'][ $id ] ) : null;
	}
}
// join 160: one for all parts. Each part had its own, and the first one that was loaded answered for the others.
if ( ! in_array( 'sweep', $argv, true ) ) {
	/** $GLOBALS['wpdb']->rows = posts of a small website, $GLOBALS['posts'] = images. */
	function get_post_type( $id ) {
		if ( isset( $GLOBALS['wpdb']->rows[ $id ]['post_type'] ) ) {
			return $GLOBALS['wpdb']->rows[ $id ]['post_type'];
		}
		return isset( $GLOBALS['posts'][ $id ] ) ? 'attachment' : false;
	}
	/** Each type is there, but not "gone_..." of a plugin that was removed, and none of Divi with $GLOBALS['year_no_divi']. */
	function post_type_exists( $type ) {
		return 0 !== strpos( $type, 'gone_' ) && empty( $GLOBALS['year_no_divi'] );
	}
}
// lane 153: every dashboard has a link to a person now. The sweep has its own.
if ( ! in_array( 'sweep', $argv, true ) && ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return esc_html( $url );
	}
}
$passed = 0;
$failed = 0;
/**
 * Compare.
 *
 * @param string $name Test.
 * @param mixed  $want Expected.
 * @param mixed  $is   Result.
 */
function same( $name, $want, $is ) {
	if ( GN_Share::skips() ) {
		return;
	}
	if ( $want === $is ) {
		$GLOBALS['passed']++;
		return;
	}
	$GLOBALS['failed']++;
	echo "FAILED $name\n  want " . json_encode( $want ) . "\n  is   " . json_encode( $is ) . "\n";
}

/**
 * A group that stops half-way counts as failed.
 *
 * @param string   $name Group.
 * @param callable $run  Tests.
 */
function group( $name, $run ) {
	GuardNgin_Quiet::over( false ); // A test before has switched GuardNgin off.
	$_POST                     = array();
	$_SERVER                   = array( 'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/contact/' );
	$GLOBALS['stub_admin']     = false;
	$GLOBALS['stub_ajax']      = false;
	$GLOBALS['stub_user']      = array( 'id' => 0, 'caps' => array() );
	$GLOBALS['stub_multisite'] = false;
	$GLOBALS['pagenow']        = 'index.php';
	$GLOBALS['mails']          = array();
	$GLOBALS['options']        = array();
	$GLOBALS['site_options']   = array();
	$GLOBALS['hooks']          = array();
	$GLOBALS['mail_ok']        = true;
	$GLOBALS['slept']          = 0;
	WPCF7_Submission::$data    = null;
	mt_srand( crc32( getenv( 'GN_SEED' ) . $name ) ); // No chance in a test. GN_SEED=<number> tries other values.
	request();
	rested(); // lane gentle
	if ( class_exists( 'GuardNgin_Runner', false ) ) {
		GuardNgin_Runner::$timed = false; // join 160: a part before was in a round.
	}
	GN_Share::group( $name, static function () use ( $name, $run ) {
		try {
			$run();
		} catch ( Throwable $e ) {
			$GLOBALS['failed']++;
			echo "FAILED $name stopped: " . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		}
	} );
}

/** Seconds that the processor has worked for this PHP. A busy computer lets it wait, and that does not count. */
function worked() {
	$r = getrusage();
	return $r['ru_utime.tv_sec'] + $r['ru_stime.tv_sec'] + ( $r['ru_utime.tv_usec'] + $r['ru_stime.tv_usec'] ) / 1e6;
}

/** lane gentle: a new request, and the website has rested from the last question of the one before. */
function rested() {
	if ( class_exists( 'GuardNgin_Pace', false ) ) {
		$GLOBALS['slept'] = ( isset( $GLOBALS['slept'] ) ? $GLOBALS['slept'] : 0 ) + GuardNgin_Pace::wait();
		GuardNgin_Pace::settle();
	}
}

/**
 * A module as it was checked a moment ago.
 *
 * @param string $id    Module.
 * @param array  $items Items.
 * @param int    $time  When.
 */
function card_checked( $id, $items, $time = 0 ) {
	$time = $time ? $time : time();
	$all  = get_option( 'guardngin_results', array() );
	foreach ( $items as $n => $i ) {
		$items[ $n ] = $i + array( 'step' => 'run', 'time' => $time );
	}
	$all[ $id ] = array( 'time' => $time, 'seconds' => 1, 'items' => $items );
	update_option( 'guardngin_results', $all );
}

/**
 * A new page load: what the form test remembered about the last one is gone.
 *
 * @param array      $post  Submitted data.
 * @param array|null $fields Fields that Contact Form 7 is working on, null = it is not working on a form.
 */
function request( $post = array(), $fields = null ) {
	$_POST                  = $post;
	WPCF7_Submission::$data = $fields;
	$GLOBALS['hooks']       = array();
	$GLOBALS['memory']      = array();
	$GLOBALS['wp_actions']  = array();
	$GLOBALS['rocket_dirs'] = null;
	if ( class_exists( 'GuardNgin_Tools', false ) ) { // lane 155. A request of a visitor does not load it.
		GuardNgin_Tools::$errors = array();
	}
	GuardNgin_Formtest::init();
}
$parts = array_slice( $argv, 1 );
foreach ( GN_Share::here( $parts ? $parts : array( 'checks', 'plugin', 'review', 'pictures', 'second', 'third', 'where', 'holes', 'fourth', 'parents', 'rules', 'oldpics', 'keys', 'auto', 'watch', 'join', 'house', 'tidy', 'cacherule', 'rights', 'quiet', 'site', 'trial', 'usedcss', 'headers', 'https', 'small', 'leftovers', 'calm', 'chain', 'proofs', 'output', /* lane zoom */ 'zoom', 'fresh', 'vault', 'look', 'truth', 'sight', 'portal', 'ignored', 'signs', 'clean', 'moved',
	// lane quiet
	'notice', 'over', 'again', 'named', 'divi', /* lane divi-order */ 'divi-order', 'loud',
	/* lane law */ 'law', /* lane standard */ 'standard', 'standard-install', 'standard-updraft', 'standard-login', 'standard-firewall', 'standard-aios', /* lane aios-list */ 'aios-list', /* lane cache */ 'opens', 'pluginlist', 'swap', 'standard-rocket', /* the three together */ 'three', /* lane quiet-wait */ 'wait', /* lane back */ 'return', /* lane score */ 'score',
	// lane backup.
	'backup-space',
	'backup-standard', // lane backup-standard.
	'backup-names', // lane whole.
	// lane redirect.
	'redirect',
	'sells', // lane sells.
	// lane missing.
	'missing',
	// lane pictures-late
	'late', 'stays',
	// lane look2
	'look2',
	// lane 170
	'together',
	'image',
	// lane 153
	'help', 'bar',
	// lane memory
	'memory', 'raise',
	// lane 156
	'goes',
	// lane resmush
	'goesown',
	// lane sitemap-page
	'sitetext', 'goespage',
	// lane copyright-year.
	'year',
	// lane clean-progress
	'progress',
	// lane security-switch
	'security-swap',
	/* lane cache-only */ 'cache-only',
	// lane 155
	'mailbox', 'breaks', 'once', 'did', 'gaps', 'strong',
	// lane round-dies
	'stops',
	// lane look156
	'card', 'owner',
	// lane values
	'values',
	// lane kill.
	'kill',
	// lane cache-php.
	'own',
	// lane loader.
	'loader',
	// lane maintenance
	'maintenance',
	// lane slow
	'slow',
	// lane names
	'names',
	// lane log.
	'logs',
	'old-ini',
	// lane log
	'safe',
	'ini-rule',
	// lane lost
	'lost',
	// lane sender
	'sender',
	// lane 157
	'update', 'closing', 'both',
	// lane rocket-own
	'rocket-own',
	'arrows', 'doors', 'looks', 'timers', // The guards of the order of the code, see code.php.
	'upkeep',
	'autoload',
	// lane solved: brings raise, values and look2 along.
	'solved',
	// lane activity
	'activity',
	// join 1.7.0
	'one',
	// lane missing.
	'address',
	// lane 157
	// lane true-points
	'true',
	'saved', /* join 160: a fresh PHP for each thing */ 'loads',
) ) as $f ) {
	require_once __DIR__ . "/test-$f.php";
}
if ( GN_Share::done() ) {
	echo "$passed passed, $failed failed\n";
}
exit( $failed ? 1 : 0 );
