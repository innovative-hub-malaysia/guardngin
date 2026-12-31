<?php
/**
 * One request of the clean-up after removed plugins on a real WordPress, for a trial with kills. Never on the website of a client.
 *
 *   wp --user=admin eval-file tests/clean-trial.php check                      the points of the two steps, as text
 *   wp --user=admin eval-file tests/clean-trial.php fix clean-yarpp [place:n]  a click, killed at the n-th time of this place
 *   wp --user=admin eval-file tests/clean-trial.php auto clean-yarpp [place:n] by itself
 *   wp --user=admin eval-file tests/clean-trial.php work [place:n]             the timer
 *   wp --user=admin eval-file tests/clean-trial.php undo [place:n]             Undo of the last line that worked
 *   wp --user=admin eval-file tests/clean-trial.php state                      where it is
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;
if ( ! preg_match( '~^https?://127\.0\.0\.1[:/]~', home_url( '/' ) ) ) {
	exit( "Only on a trial website at 127.0.0.1.\n" );
}
guardngin_load_checks();
GuardNgin_Runner::load( 'housekeeping' );
$guardngin_do   = array_shift( $args );
$guardngin_fix  = in_array( $guardngin_do, array( 'fix', 'auto' ), true ) ? array_shift( $args ) : '';
$guardngin_kill = $args ? explode( ':', $args[0] ) + array( '', 1 ) : array( '', 1 );
$guardngin_n    = 0;

GuardNgin_Clean::$pause = static function ( $name ) use ( $guardngin_kill, &$guardngin_n ) {
	getenv( 'PLACES' ) && fwrite( STDERR, $name . "\n" );
	if ( $name === $guardngin_kill[0] && ++$guardngin_n === (int) $guardngin_kill[1] ) {
		// Not exit(): that would still run the end of WordPress.
		posix_kill( getmypid(), SIGKILL );
	}
};
if ( ! getenv( 'REAL_SIGNS' ) ) {
	// A website that was looked at and has no sign of a break-in.
	$guardngin_all           = get_option( 'guardngin_results', array() );
	$guardngin_all['hacked'] = array( 'time' => time(), 'items' => array( GuardNgin_Tools::item( 'hacked-none', getenv( 'SIGN' ) ? 'ask' : 'ok', 'Nothing' ) ) );
	if ( getenv( 'SIGN' ) ) {
		$guardngin_all['hacked']['items'][0]['id'] = getenv( 'SIGN' );
	}
	update_option( 'guardngin_results', $guardngin_all, false );
}

switch ( $guardngin_do ) {
	case 'check':
		foreach ( array( 'removed', 'moved', 'managewp' ) as $guardngin_step ) {
			$guardngin_job = new GuardNgin_Job();
			do {
				$guardngin_items = GuardNgin_Check_Housekeeping::$guardngin_step( $guardngin_job );
			} while ( null === $guardngin_items );
			foreach ( $guardngin_items as $guardngin_i ) {
				echo $guardngin_i['status'], ' | ', $guardngin_i['id'], ' | ', $guardngin_i['title'], ' | ', $guardngin_i['detail'], ' | ', $guardngin_i['fix'], isset( $guardngin_i['who'] ) ? ' | who: ' . $guardngin_i['who'] : '', "\n";
			}
		}
		break;
	case 'fix':
	case 'auto':
		$guardngin_lock = GuardNgin_Lock::take();
		if ( ! $guardngin_lock ) {
			exit( "LOCKED\n" );
		}
		GuardNgin_Job::clock( getenv( 'SOFT' ) ? (float) getenv( 'SOFT' ) : GuardNgin_Job::SOFT );
		$guardngin_r = GuardNgin_Fixes::apply( $guardngin_fix, 'auto' === $guardngin_do ? 'automatic' : '' );
		GuardNgin_Lock::give( $guardngin_lock );
		echo $guardngin_r['ok'] ? 'OK ' : 'NO ', $guardngin_r['message'], "\n";
		break;
	case 'work':
		wp_clear_scheduled_hook( GuardNgin_Clean_Timer::HOOK );
		do_action( GuardNgin_Clean_Timer::HOOK );
		break;
	case 'undo':
		$guardngin_lock = GuardNgin_Lock::take();
		if ( ! $guardngin_lock ) {
			exit( "LOCKED\n" );
		}
		$guardngin_key = '';
		foreach ( GuardNgin_Fixes::log() as $guardngin_l ) {
			$guardngin_key = $guardngin_l['ok'] && ! $guardngin_l['undone'] ? $guardngin_l['key'] : $guardngin_key;
		}
		GuardNgin_Job::clock( getenv( 'SOFT' ) ? (float) getenv( 'SOFT' ) : GuardNgin_Job::SOFT );
		$guardngin_r = GuardNgin_Fixes::undo( $guardngin_key );
		GuardNgin_Lock::give( $guardngin_lock );
		echo $guardngin_r['ok'] ? 'OK ' : 'NO ', $guardngin_r['message'], "\n";
		break;
	case 'state':
		$guardngin_at  = get_option( GuardNgin_Clean_Timer::AT );
		$guardngin_log = GuardNgin_Fixes::log();
		$guardngin_l   = $guardngin_log ? end( $guardngin_log ) : null;
		echo 'at ', $guardngin_at ? $guardngin_at['step'] . ' ' . $guardngin_at['n'] . ' ' . $guardngin_at['part'] . ' tries ' . $guardngin_at['tries'] : 'nothing', '; jobs';
		foreach ( GuardNgin_Clean::jobs() as $guardngin_key => $guardngin_job ) {
			echo ' ', $guardngin_job['slug'], '=', $guardngin_job['state'];
		}
		echo '; copy ', GuardNgin_Clean_Copy::size(), '; timer ', wp_next_scheduled( GuardNgin_Clean_Timer::HOOK ) ? 'yes' : 'no', "\n";
		echo $guardngin_l ? 'line ' . $guardngin_l['fix'] . ' ' . ( $guardngin_l['ok'] ? 'ok' : 'not ok' ) . ( $guardngin_l['undone'] ? ' undone' : '' ) . ': ' . $guardngin_l['message'] . "\n" : '';
		break;
}
