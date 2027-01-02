<?php
/**
 * The updates that GuardNgin makes by itself, at night, one after the other. Closing known holes is on at the beginning, normal updates
 * are off until somebody switches them on.
 *
 * The round of the night plans it. Each time the timer comes, one update goes on for as long as a request may work.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-clock.php';

/**
 * Class GuardNgin_Update_Night
 */
class GuardNgin_Update_Night {

	/** Timer. */
	const HOOK = 'guardngin_update_night';

	/**
	 * After the checks of the night: is there work? Called by the last step of the updates.
	 */
	public static function plan() {
		GuardNgin_Update::old();
		GuardNgin_Update_Holes::waits(); // lane 157: for at_work(), here and in the pages of wp-admin.
		if ( self::on() && GuardNgin_Clock::is_quiet() && ! wp_next_scheduled( self::HOOK ) ) {
			// The checks come first, and the backup of the night has a chance to end.
			self::again( 5 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Is there anything that GuardNgin may do by itself? // lane 157
	 *
	 * @return bool
	 */
	private static function on() {
		return GuardNgin_Update_Plan::is_on() || GuardNgin_Update_Holes::at_work() || GuardNgin_Update_Plan::has_vault(); // lane less-notices.
	}

	/**
	 * One piece of work.
	 */
	public static function run() {
		if ( ! self::on() || ! GuardNgin_Clock::is_quiet() ) {
			self::stop();
			return;
		}
		$lock = GuardNgin_Lock::take();
		// Planned before the work: when PHP is killed, the night still goes on.
		self::again( $lock ? 4 * MINUTE_IN_SECONDS : 2 * MINUTE_IN_SECONDS );
		if ( ! $lock ) {
			return;
		}
		if ( ! GuardNgin_Pace::settle() ) { // join 1517: the website still rests from the last question.
			self::again( (int) ceil( GuardNgin_Pace::wait() ) );
			GuardNgin_Lock::give( $lock );
			return;
		}
		GuardNgin_Job::clock();
		$more = GuardNgin_Events::own( array( __CLASS__, 'work' ), 'updates of the night' );
		GuardNgin_Job::clock( null );
		GuardNgin_Lock::give( $lock );
		$more ? self::again( $more ) : GuardNgin_Clock::at( self::HOOK, 0 );
		$more || GuardNgin_Again::plan(); // join holes: the page still says what was open before the updates.
	}

	/**
	 * Go on with the update of now, or begin the next one.
	 *
	 * @return int Seconds until it goes on. 0 = there is nothing more to do in this night.
	 */
	public static function work() {
		$job = GuardNgin_Update::job();
		if ( $job && 'night' !== $job['by'] && $job['begun'] > time() - GuardNgin_Update::OLD ) {
			return 10; // A person has started one. After that.
		}
		if ( ! $job && '' !== GuardNgin_Clean::busy() ) { // join holes: first the plugin that is just being deleted.
			return GuardNgin_Update_Calm::AGAIN;
		}
		if ( ! $job && '' !== GuardNgin_Standard::at_work() ) { // join 160: the same for a change over several requests.
			return GuardNgin_Update_Calm::AGAIN;
		}
		if ( ! $job && GuardNgin_Schedule::is_at_work( 30 * MINUTE_IN_SECONDS ) ) {
			return MINUTE_IN_SECONDS; // 1.5.19: a round asks WordPress for its list, and that is empty for a moment. One that hangs does not hold the night.
		}
		GuardNgin_Update_Holes::forget(); // lane 157: the update before this one can have changed everything.
		if ( ! $job && ( ( GuardNgin_Update_Holes::at_work() && false !== GuardNgin_Update_Holes::look() ) || GuardNgin_Update_Same::round() ) ) {
			return 10; // It only reads. After that the plan is another one.
		}
		$x    = $job ? null : GuardNgin_Update_Plan::next();
		$step = $job || $x ? '' : GuardNgin_Update_Steps::next();
		if ( ! $job && ! $x && '' === $step ) {
			$list = get_site_transient( 'update_plugins' );
			if ( empty( $list->last_checked ) ) {
				// 1.5.18: WordPress forgets its list after every installation. Without it there is nothing to do, and that is not true.
				function_exists( 'wp_update_plugins' ) && wp_update_plugins();
				return GuardNgin_Update_Calm::AGAIN;
			}
			// 1.5.16.2: while a round is at work, what it finds can change in a minute, so that is not the end of the night.
			return GuardNgin_Schedule::is_at_work() ? GuardNgin_Update_Calm::AGAIN : 0;
		}
		if ( $x && in_array( $x['name'], GuardNgin_Update_Holes::ALONE, true ) && GuardNgin_Clean::ended() > time() - HOUR_IN_SECONDS ) {
			return GuardNgin_Update_Calm::AGAIN; // join holes: nothing is deleted in the hour of these, also not before them.
		}
		if ( GuardNgin_Update_Calm::waits() ) {
			return GuardNgin_Update_Calm::AGAIN; // Until the night is over, see run(). Then the next night.
		}
		if ( ! $job && empty( $x['hole'] ) ) {
			// join 1.7.0: what closes no hole has time. It begins only when nothing else is at work, and one night belongs to one big change.
			if ( '' !== GuardNgin_Standard::others_work() ) {
				return GuardNgin_Update_Calm::AGAIN;
			}
			if ( '' !== GuardNgin_Standard::tonight() ) {
				return 0;
			}
		}
		if ( ! $job && '' !== GuardNgin_Update::others() ) {
			return GuardNgin_Update_Calm::AGAIN; // join 1.7.0: a fix in several requests, or redirects in test. start() would refuse it, and not_started() puts it off for a week.
		}
		if ( '' !== $step ) {
			GuardNgin_Update_Steps::run( $step, 'night' );
			return 0;
		}
		if ( ! $job ) {
			$why = GuardNgin_Update::start( $x['kind'], $x['name'], 'night', $x['hole'] );
			if ( '' !== $why ) {
				// Something that the rules did not see, such as files of another user. It is written down, and not tried again tonight.
				GuardNgin_Update::not_started( $x, $why );
				return 10;
			}
		}
		GuardNgin_Update::work();
		return 10;
	}

	/**
	 * The night is over.
	 */
	private static function stop() {
		GuardNgin_Clock::at( self::HOOK, 0 );
		$job = GuardNgin_Update::job();
		if ( $job && 'night' === $job['by'] ) {
			GuardNgin_Update::forget();
		}
	}

	/**
	 * Plan the next piece. 1.5.16.2: the list of timers is read again first, because a round or a deletion may have written it meanwhile.
	 *
	 * @param int $seconds From now.
	 */
	private static function again( $seconds ) {
		GuardNgin_Clock::at( self::HOOK, time() + $seconds );
	}
}
