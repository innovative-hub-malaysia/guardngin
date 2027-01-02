<?php
/**
 * For the tests of UpdraftPlus: a website with it, its two functions that plan the backups, and a database that says how large it is.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard-updraft.php';

if ( ! function_exists( 'wp_login_url' ) ) {
	function wp_login_url() {
		return 'https://example.test/wp-login.php';
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts() {
		return array();
	}
}
if ( ! function_exists( 'path_is_absolute' ) ) {
	function path_is_absolute( $p ) {
		return '/' === substr( $p, 0, 1 );
	}
}

if ( ! function_exists( '_get_cron_array' ) ) {
	function _get_cron_array() {
		return $GLOBALS['cron'];
	}
}

/** The database: how large its tables are. */
class Sup_Db extends Fake_Db {
	public function get_var( $q ) {
		if ( is_array( $q ) && false !== strpos( $q[0], 'information_schema' ) ) {
			$GLOBALS['sup_asked'] = $q;
			return $GLOBALS['sup_tables'];
		}
		return parent::get_var( $q );
	}
	public function esc_like( $t ) {
		return addcslashes( $t, '_%\\' );
	}
}

/** The two functions of UpdraftPlus that plan the backups, with its filters. */
class Sup_Plugin {
	public $backup_methods = array( 's3' => 'Amazon S3' ); // lane back.
	public function schedule_backup( $every ) {
		return $this->plan( 'updraft_backup', 'updraftplus_schedule_firsttime_files', $every );
	}
	public function schedule_backup_database( $every ) {
		return $this->plan( 'updraft_backup_database', 'updraftplus_schedule_firsttime_db', $every );
	}
	private function plan( $timer, $filter, $every ) {
		$is   = 'updraft_backup' === $timer ? 'updraft_interval' : 'updraft_interval_database';
		$time = $every === get_option( $is ) && ! empty( $GLOBALS['cron'][ $timer ] ) ? $GLOBALS['cron'][ $timer ] : ( $GLOBALS['sup_own'] ?? time() + 8 * HOUR_IN_SECONDS );
		unset( $GLOBALS['cron'][ $timer ] );
		if ( 'manual' !== $every ) {
			$GLOBALS['cron'][ $timer ] = apply_filters( $filter, $time );
		}
		return $every;
	}
	public function get_backupable_file_entities() {
		return array_fill_keys( array_merge( array( 'plugins', 'themes', 'uploads', 'mu-plugins', 'others' ), $GLOBALS['sup_paid'] ? array( 'wpcore' ) : array() ), 'x' );
	}
}

/** A request of wp-admin: there UpdraftPlus plans once more whenever its schedule is saved, at a time of its own. See register_setting() in its options.php. */
function sup_admin( $own ) {
	$GLOBALS['sup_own'] = $own;
	foreach ( array( 'updraft_interval' => 'schedule_backup', 'updraft_interval_database' => 'schedule_backup_database' ) as $name => $plans ) {
		add_filter( 'pre_update_option_' . $name, array( $GLOBALS['updraftplus'], $plans ) ); // WordPress asks sanitize_option() a moment earlier.
	}
}

/** In the next night of the website but not in the next hours, at whatever time the tests run. */
function sup_night() {
	return ( new DateTimeImmutable( '@' . ( time() + 12 * HOUR_IN_SECONDS ) ) )->setTimezone( new DateTimeZone( 'Asia/Kuala_Lumpur' ) )->modify( '+1 day' )->setTime( 2, 10 )->getTimestamp();
}

/**
 * A website with UpdraftPlus.
 *
 * @param array $options Its options.
 * @param array $timers  Its timers that are planned.
 * @param bool  $agree   GuardNgin has installed it.
 */
function sup_site( $options = array(), $timers = array(), $agree = false ) {
	$GLOBALS['options']       = $options + array( 'active_plugins' => array( 'updraftplus/updraftplus.php' ), 'timezone_string' => 'Asia/Kuala_Lumpur' );
	$GLOBALS['wpdb']          = new Sup_Db();
	$GLOBALS['sup_tables']    = '5000000';
	$GLOBALS['hooks']         = array();
	$GLOBALS['cron']          = array_fill_keys( $timers, sup_night() );
	$GLOBALS['asked']         = array();
	$GLOBALS['stub_multisite'] = false;
	$GLOBALS['main_site']     = true;
	$GLOBALS['sup_paid']      = false;
	$GLOBALS['sup_own']       = null;
	$GLOBALS['zone']          = 'Asia/Kuala_Lumpur'; // What wp_timezone() says here.
	$GLOBALS['updraftplus']   = new Sup_Plugin();
	$GLOBALS['server']        = static function () {
		return array( 'code' => 200, 'headers' => array(), 'body' => '<html><title>Shop</title></html>' );
	};
	GuardNgin_Standard::$more = array();
	// The space of the account is asked for with a program. Here there is enough, so the tests of the space say something else.
	GuardNgin_Backup_Space::$free = 1000000;
	GuardNgin_Backup_Space::$home = array( ABSPATH . 'nowhere/public_html', ABSPATH ); // No test reads a file of this computer.
	GuardNgin_Backup_Space::$run  = static function ( $command ) {
		return false !== strpos( $command, 'uapi' ) ? '{"result":{"data":{"megabyte_limit":"100000","megabytes_used":"500"}}}' : null;
	};
	is_dir( WP_CONTENT_DIR ) || mkdir( WP_CONTENT_DIR, 0777, true );
	$GLOBALS['uploads'] = isset( $GLOBALS['uploads'] ) ? $GLOBALS['uploads'] : WP_CONTENT_DIR . '/uploads';
	is_dir( $GLOBALS['uploads'] ) || mkdir( $GLOBALS['uploads'], 0777, true );
	$agree && GuardNgin_Standard::agree( 'updraft' );
}

/** Points: id => status. */
function sup_points() {
	return array_column( GuardNgin_Standard::points( 'updraft' ), 'status', 'id' );
}
function sup_is( ...$names ) {
	return array_values( GuardNgin_Standard_Updraft::read( $names ) );
}
