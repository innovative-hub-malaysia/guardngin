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

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'intervals' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( self::HOOK, array( __CLASS__, 'start' ) );
		add_action( self::PART, array( __CLASS__, 'part' ) );
		add_action( 'update_option_' . GuardNgin_Settings::OPTION, array( __CLASS__, 'set' ) );
		add_action( 'add_option_' . GuardNgin_Settings::OPTION, array( __CLASS__, 'set' ) );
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
