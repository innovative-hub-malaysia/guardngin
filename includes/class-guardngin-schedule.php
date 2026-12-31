<?php
/**
 * The timer: starts a round, continues it in small parts, and sends an alert when something new is wrong.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Schedule
 */
class GuardNgin_Schedule {

	const HOOK = 'guardngin_round';
	const PART = 'guardngin_round_part';

	/** Option: "time|tries" while the page cache is being cleared together with its CSS files. */
	const CLEARING = 'guardngin_clearing';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'intervals' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( self::HOOK, array( __CLASS__, 'start' ) );
		add_action( self::PART, array( __CLASS__, 'part' ) );
		add_action( 'update_option_' . GuardNgin_Settings::OPTION, array( __CLASS__, 'set' ) );
		add_action( 'add_option_' . GuardNgin_Settings::OPTION, array( __CLASS__, 'set' ) );
		add_action( 'init', array( __CLASS__, 'finish_clearing' ), PHP_INT_MAX );
		// After WordPress has made the tables of the new site.
		add_action( 'wp_initialize_site', array( __CLASS__, 'new_site' ), 900 );
	}

	/**
	 * A month is not built in.
	 *
	 * @param array $list Intervals.
	 * @return array
	 */
	public static function intervals( $list ) {
		$list['guardngin_monthly'] = array(
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => 'Every 30 days',
		);
		return $list;
	}

	/**
	 * Switched on: first round after five minutes.
	 *
	 * @param bool $network Switched on for the whole network.
	 */
	public static function activate( $network = false ) {
		self::each_site( $network, array( __CLASS__, 'set' ) );
	}

	/**
	 * Switched off: no timer stays behind.
	 *
	 * @param bool $network Switched off for the whole network.
	 */
	public static function deactivate( $network = false ) {
		self::each_site(
			$network,
			static function () {
				wp_clear_scheduled_hook( self::HOOK );
				wp_clear_scheduled_hook( self::PART );
				wp_clear_scheduled_hook( GuardNgin_Pictures::HOOK );
				wp_clear_scheduled_hook( GuardNgin_Updates::RESULT );
				// Nobody looks after it any more.
				GuardNgin_Rules::back();
			}
		);
	}

	/**
	 * Do something on this site, or on every site of a network.
	 *
	 * @param bool     $network All sites.
	 * @param callable $do      Work.
	 */
	private static function each_site( $network, $do ) {
		if ( ! $network || ! is_multisite() ) {
			$do();
			return;
		}
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $id ) {
			switch_to_blog( $id );
			$do();
			restore_current_blog();
		}
	}

	/**
	 * A new site in the network gets its timer too, when GuardNgin is active for the whole network.
	 *
	 * @param WP_Site $site New site.
	 */
	public static function new_site( $site ) {
		if ( isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ GUARDNGIN_BASENAME ] ) ) {
			switch_to_blog( $site->blog_id );
			self::set();
			restore_current_blog();
		}
	}

	/**
	 * PHP stopped while the CSS files were deleted: clear the saved pages now, because they link files that are gone.
	 *
	 * Runs in every request, so it asks only the options that WordPress has loaded anyway. The fix itself needs less
	 * than half a minute, and is not disturbed in that time.
	 */
	public static function finish_clearing() {
		$all = wp_load_alloptions();
		if ( empty( $all[ self::CLEARING ] ) ) {
			return;
		}
		list( $since, $tries ) = array_map( 'intval', explode( '|', $all[ self::CLEARING ] . '|0' ) );
		if ( $since > time() - 30 ) {
			return;
		}
		if ( $tries < 5 && function_exists( 'rocket_clean_domain' ) ) {
			// Not all visitors of this moment do it. When PHP stops again, the mark is still there for the next one.
			update_option( self::CLEARING, time() . '|' . ( $tries + 1 ), true );
			rocket_clean_domain();
		}
		delete_option( self::CLEARING );
	}

	/**
	 * Put the timer in line with the setting.
	 */
	public static function set() {
		$want = GuardNgin_Settings::get( 'schedule' );
		$name = 'weekly' === $want ? 'weekly' : 'guardngin_monthly';
		if ( 'off' === $want ) {
			wp_clear_scheduled_hook( self::HOOK );
			return;
		}
		if ( wp_get_schedule( self::HOOK ) !== $name ) {
			wp_clear_scheduled_hook( self::HOOK );
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, $name, self::HOOK );
		}
	}

	/**
	 * Start a round.
	 */
	public static function start() {
		guardngin_load_checks();
		$lock = GuardNgin_Lock::take();
		if ( $lock ) {
			GuardNgin_Runner::begin();
			self::go( $lock );
			return;
		}
		// Somebody is checking by hand. Try again soon.
		wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::HOOK );
	}

	/**
	 * Go on with the round, one short piece per request.
	 */
	public static function part() {
		guardngin_load_checks();
		$lock = GuardNgin_Lock::take();
		if ( $lock ) {
			self::go( $lock );
		} elseif ( ! wp_next_scheduled( self::PART ) ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::PART );
		}
	}

	/**
	 * Work with the lock.
	 *
	 * @param string $lock Lock.
	 */
	private static function go( $lock ) {
		GuardNgin_Job::clock();
		// Planned before the work starts: when PHP is stopped half-way, the round still goes on.
		wp_clear_scheduled_hook( self::PART );
		wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::PART );
		$done = GuardNgin_Runner::work();
		wp_clear_scheduled_hook( self::PART );
		if ( ! $done ) {
			wp_schedule_single_event( time() + 10, self::PART );
		}
		GuardNgin_Job::clock( null );
		GuardNgin_Lock::give( $lock );
	}
}
