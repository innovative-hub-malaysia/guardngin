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
		if ( ! empty( $all[ self::AT ] ) && ! ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK );
		}
	}

	/** Go on with the job. */
	public static function work() {
		guardngin_load_checks();
		GuardNgin_Clean::work();
	}
}
