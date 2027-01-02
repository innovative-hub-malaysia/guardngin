<?php
/**
 * What does GuardNgin delete or put back at this moment, and where is it? lane clean-progress.
 *
 * A deletion takes some minutes: a copy, two tests, and pauses for visitors. Whoever looks at it meanwhile has to see that it is at work,
 * and not take it for a failure. Everything is read from the saved place of the job. This class changes nothing.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Clean_Now
 */
class GuardNgin_Clean_Now {

	/** Step of a job => what GuardNgin does in it. Those from "look" on are Undo. */
	const STEPS = array(
		'moved'   => 'Comparing the enquiries with Form Vault',
		'prove'   => 'Looking who uses it',
		'pages'   => 'Testing the website',
		'copy'    => 'Making a copy',
		'site'    => 'Taking its links out of the website',
		'off'     => 'Switching it off',
		'away'    => 'Taking it out of the website',
		'compare' => 'Comparing it with the copy',
		'light'   => 'Taking it out of the website',
		'test'    => 'Testing once more',
		'sure'    => 'Comparing the enquiries with Form Vault',
		'drop'    => 'Deleting',
		'back'    => 'Putting it back',
		'look'    => 'Reading the copy',
		'build'   => 'Making it again from the copy',
		'verify'  => 'Comparing it with the copy',
		'swap'    => 'Putting it back',
	);

	/** In these it is on its way back. */
	const BACK = array( 'back', 'look', 'build', 'verify', 'swap' );

	/** In these GuardNgin_Clean::undo() says "Press Undo again", or there is nothing more to take back. */
	const LATE = array( 'drop', 'back', 'look', 'build', 'verify', 'swap' );

	/** So many times it stopped at the same step: then nobody calls that "at work" any more. */
	const STOPS = 3;

	/** So long without a sign of it. The longest pause for visitors is 10 minutes. */
	const STILL = 20 * MINUTE_IN_SECONDS;

	/**
	 * Everything that is at work or waits for its turn. What is at work comes first.
	 *
	 * @return array Key of the job => name, title, is (run, wait or stop), say, undo, slug.
	 */
	public static function all() {
		$at   = get_option( GuardNgin_Clean_Timer::AT );
		$at   = is_array( $at ) && isset( $at['key'], $at['step'] ) ? $at : array( 'key' => '', 'step' => '' );
		$jobs = get_option( GuardNgin_Clean::JOBS );
		$out  = array();
		foreach ( is_array( $jobs ) ? $jobs : array() as $key => $job ) {
			$here = (string) $key === (string) $at['key'];
			if ( ! empty( $job['over'] ) || empty( $job['slug'] ) || ! isset( $job['state'] ) || ( ! $here && 'done' === $job['state'] ) ) {
				continue;
			}
			$one = self::one( $job, $here ? $at : null, '' !== $at['key'] );
			$out = $here ? array( $key => $one ) + $out : $out + array( $key => $one );
		}
		return $out;
	}

	/**
	 * One job.
	 *
	 * @param array      $job  Job.
	 * @param array|null $at   Its place. Null = it has none.
	 * @param bool       $busy Is another one at work?
	 * @return array See all().
	 */
	private static function one( $job, $at, $busy ) {
		$name = GuardNgin_Clean_List::one( $job['slug'] )['name'];
		$back = $at && in_array( $at['step'], self::BACK, true );
		$what = ! empty( $job['worker'] ) ? 'removing ' : ( ! empty( $job['moved'] ) ? 'deleting the old enquiries of ' : ( ! empty( $job['whole'] ) ? 'deleting ' : 'cleaning up after ' ) );
		$out  = array( 'slug' => $job['slug'], 'name' => $name, 'title' => 'GuardNgin is ' . ( $back ? 'putting ' . $name . ' back' : $what . $name ), 'undo' => $at && ! in_array( $at['step'], self::LATE, true ) );
		if ( ! $at ) {
			// PHP was killed between two jobs, or this one waits behind another one.
			$will = strtr( $what, array( 'removing ' => 'remove ', 'deleting ' => 'delete ', 'cleaning up ' => 'clean up ' ) );
			return array( 'title' => 'GuardNgin will ' . $will . $name, 'is' => 'wait', 'say' => $busy ? 'It begins when GuardNgin is done with the one before.' : 'It begins in a moment.', 'undo' => 'wait' === $job['state'] ) + $out; // Undo = it does not begin.
		}
		$step = isset( self::STEPS[ $at['step'] ] ) ? self::STEPS[ $at['step'] ] : 'Working';
		$on   = isset( $at['on'] ) ? (int) $at['on'] : ( isset( $at['time'] ) ? (int) $at['time'] : 0 ); // "on" is there since 1.5.17.
		$many = ( isset( $at['tries'] ) ? (int) $at['tries'] : 0 ) >= self::STOPS;
		if ( $many || $on < time() - self::STILL ) {
			$next = wp_next_scheduled( GuardNgin_Clean_Timer::HOOK );
			$next = $next && $next > time() + MINUTE_IN_SECONDS ? 'at ' . wp_date( 'H:i', $next ) : 'by itself';
			return array( 'is' => 'stop', 'say' => ( $many ? 'It stopped several times at the same step: ' . $step . '.' : 'It has not gone on since ' . wp_date( 'j M, H:i', $on ) . '. The step was: ' . $step . '.' ) . ' GuardNgin tries it again ' . $next . '.' ) + $out;
		}
		return array( 'is' => 'run', 'say' => $step . '.' ) + $out;
	}

	/**
	 * The job of a line of History, when it is at work.
	 *
	 * @param array $line Line.
	 * @return array|null See all(), with its key.
	 */
	public static function of( $line ) {
		$key = ! empty( $line['new']['job'] ) ? (string) $line['new']['job'] : '';
		$all = '' === $key || ! empty( $line['undone'] ) ? array() : self::all();
		return isset( $all[ $key ] ) ? array( 'key' => $key ) + $all[ $key ] : null;
	}

	/**
	 * Word for what is() says.
	 *
	 * @param string $is run, wait or stop.
	 * @return string
	 */
	public static function word( $is ) {
		return 'run' === $is ? 'Working on it' : ( 'wait' === $is ? 'Waiting' : 'Not finished' );
	}

	/** The page that shows it is open: when the next step is due and nobody has started it, start it. */
	public static function push() {
		$next = wp_next_scheduled( GuardNgin_Clean_Timer::HOOK );
		if ( $next && $next <= time() && ! GuardNgin_Site::readonly() && self::all() ) {
			spawn_cron();
		}
	}

	/**
	 * The list of plugins of WordPress: a plugin that is being deleted stands there as switched off until it is gone.
	 *
	 * @param array  $meta Words under its description.
	 * @param string $file File of the plugin.
	 * @return array
	 */
	public static function plugin( $meta, $file ) {
		$jobs = get_option( GuardNgin_Clean::JOBS );
		foreach ( self::all() as $key => $x ) {
			if ( empty( $jobs[ $key ]['moved'] ) && isset( $jobs[ $key ]['plugins'] ) && in_array( $file, (array) $jobs[ $key ]['plugins'], true ) ) {
				$back   = 0 === strpos( $x['title'], 'GuardNgin is putting ' );
				$does   = 'wait' === $x['is'] ? 'GuardNgin will delete this plugin' : 'GuardNgin is deleting this plugin';
				$meta[] = '<strong>' . ( $back ? 'GuardNgin is putting this plugin back' : $does ) . '</strong>';
			}
		}
		return $meta;
	}
}
