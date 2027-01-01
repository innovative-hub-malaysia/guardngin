<?php
/**
 * The timer of the clean-up after removed plugins. Loaded on every request, so it is kept small.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Clean_Timer
 */
class GuardNgin_Clean_Timer {

	const HOOK = 'guardngin_clean_work';

	/** Option: place of the job that runs. It is only there while one runs. */
	const AT = 'guardngin_clean_at';

	/** Hooks. */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'work' ) );
		add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'look' ) ), PHP_INT_MAX );
	}

	/** PHP was killed, or somebody deleted the timer: plan it again. */
	public static function look() {
		$all = wp_load_alloptions();
		if ( empty( $all[ self::AT ] ) || ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) ) {
			return;
		}
		// join 160: the same timer deletes old copies after 30 days. A request that wrote an old list of timers brought that one back, and the
		// job waited for it. A job that is tried again waits 6 hours at most.
		$next = wp_next_scheduled( self::HOOK );
		if ( ! $next || $next > time() + 7 * HOUR_IN_SECONDS ) {
			GuardNgin_Schedule::at( self::HOOK, time() + MINUTE_IN_SECONDS );
		}
	}

	/** Go on with the job. */
	public static function work() {
		guardngin_load_checks();
		if ( GuardNgin_Runner::readonly() ) {
			return;
		}
		if ( GuardNgin_Clean::is_half() ) {
			// Something is moved aside and not tested yet. That never waits for another website of this server, but the others wait for it.
			GuardNgin_Lock::pool();
		} elseif ( ! GuardNgin_Schedule::may( self::HOOK ) ) {
			return;
		}
		GuardNgin_Clean::work();
	}
}
