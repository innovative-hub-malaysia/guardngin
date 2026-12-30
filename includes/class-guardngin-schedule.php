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
	 */
	public static function activate() {
		self::set();
	}

	/**
	 * Switched off: no timer stays behind.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::PART );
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
		GuardNgin_Runner::begin();
		self::part();
	}

	/**
	 * Do as many checks as fit in 25 seconds, and leave the rest for the next part.
	 */
	public static function part() {
		guardngin_load_checks();
		// Planned before the work starts: when PHP is stopped half-way, the round still goes on.
		wp_clear_scheduled_hook( self::PART );
		wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::PART );
		if ( ! GuardNgin_Runner::work( 25 ) ) {
			return;
		}
		wp_clear_scheduled_hook( self::PART );
		GuardNgin_Runner::finish( true );
	}
}
