<?php
/**
 * Lane back: a standard plugin that somebody deleted or switched off comes back by itself. The websites here are the ones of
 * test-standard-install.php, test-standard-aios.php, help-updraft.php and vault-stubs.php.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/vault-stubs.php'; // First: the others have simpler ones.
foreach ( GN_Share::brings( 'standard', 'standard-install', 'standard-aios', 'swap', 'standard-rocket' ) as $gn_file ) {
	require_once $gn_file;
}
require_once __DIR__ . '/help-updraft.php';

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return $GLOBALS['stub_user']['id'];
	}
}
if ( ! function_exists( 'get_userdata' ) ) {
	function get_userdata( $id ) {
		return isset( $GLOBALS['people'][ $id ] ) ? clone $GLOBALS['people'][ $id ] : false;
	}
}

const RTN_UPDRAFT = 'updraftplus/updraftplus.php';
const RTN_VAULT   = 'form-vault/form-vault.php';

/** A new request with the hooks of the small class. Anna does it. */
function rtn_new( $user = 5 ) {
	$GLOBALS['hooks']     = array();
	$GLOBALS['stub_user'] = array( 'id' => $user, 'caps' => $user ? array( 'manage_options', 'activate_plugins' ) : array() );
	$GLOBALS['people']    = array( 5 => (object) array( 'ID' => 5, 'user_login' => 'anna', 'roles' => array( 'administrator' ) ) );
	GuardNgin_Return::init();
	function_exists( 'std_new' ) && std_new();
	rtn_hooks();
}
function rtn_hooks() {
	GuardNgin_Return::init();
	$GLOBALS['hooks']['init'] = array(); // Only the tests of the files that are gone want it.
}

/** A website where GuardNgin has installed All-In-One Security, and everything after that is done. */
function rtn_site( $org = array() ) {
	$GLOBALS['aio_wp_security'] = (object) array( 'configs' => new Sai_Configs() );
	sin_site( $org );
	$GLOBALS['options']['siteurl'] = 'https://www.example.com';
	rtn_new();
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'automatic' );
	same( 'the website of this test has the plugin', array( true, true, true, 0 ), array( $r['ok'], sin_on(), GuardNgin_Return::state( 'aios' )['on'] > 0, GuardNgin_Return::state( 'aios' )['gone'] ) );
	$GLOBALS['steps'] = array();
	$GLOBALS['cron']  = array();
}

/** Somebody switches it off under Plugins. */
function rtn_off( $file = SIN_FILE ) {
	$GLOBALS['steps'] = array();
	deactivate_plugins( $file );
	$GLOBALS['steps'] = array();
}
/** And deletes it, as WordPress does. */
function rtn_delete( $file = SIN_FILE ) {
	is_plugin_active( $file ) && rtn_off( $file );
	wipe( WP_PLUGIN_DIR . '/' . dirname( $file ) );
	do_action( 'deleted_plugin', $file, true );
}

/** Undo of the last line in History. */
function rtn_undo() {
	$log = GuardNgin_Fixes::log();
	return GuardNgin_Fixes::undo( end( $log )['key'] );
}

/** So much time passes. */
function rtn_later( $seconds ) {
	$all = get_option( GuardNgin_Return::OPTION, array() );
	foreach ( $all as $id => $s ) {
		foreach ( array( 'on', 'gone', 'due', 'back', 'leave', 'work' ) as $k ) {
			$all[ $id ][ $k ] = $s[ $k ] ? $s[ $k ] - $seconds : 0;
		}
		foreach ( $s['times'] as $n => $t ) {
			$all[ $id ]['times'][ $n ] = $t - $seconds;
		}
	}
	$all && update_option( GuardNgin_Return::OPTION, $all );
	foreach ( $GLOBALS['cron'] as $hook => $t ) {
		$GLOBALS['cron'][ $hook ] = $t - $seconds;
	}
	delete_option( GuardNgin_Lock::NAME );
}

/** The timers that are due, until nothing is due any more. Returns how often. */
function rtn_timer( $max = 30 ) {
	for ( $n = 0; $n < $max; $n++ ) {
		$do = '';
		foreach ( array( GuardNgin_Standard_Timer::OPEN => 20 * MINUTE_IN_SECONDS, GuardNgin_Return::OPTION => 5 ) as $hook => $soon ) {
			if ( ! $do && ! empty( $GLOBALS['cron'][ $hook ] ) && $GLOBALS['cron'][ $hook ] <= time() + $soon ) {
				$do = $hook;
			}
		}
		if ( ! $do ) {
			return $n;
		}
		unset( $GLOBALS['cron'][ $do ] );
		$do === GuardNgin_Return::OPTION ? GuardNgin_Return::timer() : GuardNgin_Standard_Timer::go_on();
		function_exists( 'std_new' ) && std_new();
		rtn_hooks();
	}
	return $n;
}

/** In how many minutes does the timer come? Null = it does not. */
function rtn_in() {
	return empty( $GLOBALS['cron'][ GuardNgin_Return::OPTION ] ) ? null : (int) round( ( $GLOBALS['cron'][ GuardNgin_Return::OPTION ] - time() ) / 60 );
}
function rtn_state( ...$names ) {
	$s   = GuardNgin_Return::state( 'aios' );
	$out = array();
	foreach ( $names as $name ) {
		$out[] = $s[ $name ];
	}
	return $out;
}
/** The point: status, title, buttons, owner. */
function rtn_point( $id = 'aios' ) {
	$all = 'vault' === $id ? GuardNgin_Vault_Install::missing( true ) : GuardNgin_Standard_Install::points( $id, 'aios' === $id ? 'security-plugin' : 'backup-plugin' );
	$i   = $all ? $all[0] : array();
	return $i ? array( $i['status'], $i['title'], array_merge( $i['fix'] ? array( $i['fix'] ) : array(), isset( $i['fixes'] ) ? $i['fixes'] : array() ), isset( $i['who'] ) ? $i['who'] : '' ) : array();
}
/** Titles of the line on the page. */
function rtn_news() {
	return array_column( GuardNgin_Return_Work::news(), 'title' );
}
/** What is in History about it: title => text. */
function rtn_history() {
	$out = array();
	foreach ( GuardNgin_Events::all() as $e ) {
		if ( 0 === strpos( $e['id'], 'return-' ) ) {
			$out[ $e['title'] ] = isset( $e['data']['what'] ) ? $e['data']['what'] : '';
		}
	}
	return $out;
}

/** PHP is killed at this place: nothing that is written after it counts. */
function rtn_dies() {
	$GLOBALS['rtn_kept'] = array( $GLOBALS['options'], $GLOBALS['site_options'], $GLOBALS['cron'] );
	throw new Exception( 'PHP was killed' );
}
function rtn_killed( $do ) {
	$GLOBALS['rtn_kept'] = null;
	try {
		$do();
	} catch ( Throwable $e ) {
		unset( $e );
	}
	same( 'the kill happened', true, is_array( $GLOBALS['rtn_kept'] ) );
	list( $GLOBALS['options'], $GLOBALS['site_options'], $GLOBALS['cron'] ) = $GLOBALS['rtn_kept'];
	delete_option( GuardNgin_Lock::NAME );
	rtn_new( 0 );
}

group( 'return: deleted', static function () {
	rtn_site();
	rtn_delete();
	list( $how, $by, $asked, $due ) = rtn_state( 'how', 'by', 'asked', 'due' );
	same( 'it is remembered, and the timer comes within an hour', array( 'deleted', 5, 0, true, true ), array( $how, $by, $asked, $due > time() && $due < time() + HOUR_IN_SECONDS, rtn_in() > 1 && rtn_in() < 60 ) );
	same( 'nothing else happens in the request of this person', array( false, array() ), array( sin_on(), $GLOBALS['steps'] ) );
	same( 'the page says it', array( 'info', 'All-In-One Security was deleted, and GuardNgin brings it back', array( SIN_FIX, 'standard-aios-leave' ), '' ), rtn_point() );
	$GLOBALS['cron'][ GuardNgin_Return::OPTION ] = time();
	same( 'too early: nothing', array( 1, false ), array( rtn_timer( 1 ), sin_on() ) );
	rtn_later( 20 * MINUTE_IN_SECONDS );
	rtn_timer();
	same( 'it is there, on, and the website was tested', array( true, array( 'unpack', 'on' ), true ), array( sin_on(), $GLOBALS['steps'], is_file( WP_PLUGIN_DIR . '/' . SIN_FILE ) ) );
	same( 'nothing is left open', array( 0, 0, 0, array(), 1, null, false ), array_merge( rtn_state( 'gone', 'due', 'work', 'todo' ), array( count( rtn_state( 'times' )[0] ), rtn_in(), get_option( GuardNgin_Standard_Timer::TRIAL ) ) ) );
	same( 'one line on the page', array( 'All-In-One Security was removed and is back' ), rtn_news() );
	same( 'the line is a notice, and has no button', array( 'info', '' ), array( GuardNgin_Return_Work::news()[0]['status'], GuardNgin_Return_Work::news()[0]['fix'] ) );
	$h = rtn_history();
	same( 'History says who and when, the title does not', array( array( 'All-In-One Security is back' ), 1 ), array( array_keys( $h ), preg_match( '~^It was deleted on \d+ \w+ \d{4}, \d\d:\d\d by anna\. The website works as before\. The login page is at https://www\.example\.com/wp-login\.php$~', reset( $h ) ) ) );
	rtn_later( 6 * DAY_IN_SECONDS );
	same( 'after six days it is still there', 1, count( rtn_news() ) );
	rtn_later( DAY_IN_SECONDS );
	same( 'after seven days it is gone', array(), rtn_news() );
} );

group( 'return: only switched off', static function () {
	rtn_site();
	rtn_off();
	same( 'a day', array( 'off', true, 10 ), array( rtn_state( 'how' )[0], abs( rtn_state( 'due' )[0] - time() - DAY_IN_SECONDS ) < 5, rtn_in() ) );
	rtn_later( 11 * MINUTE_IN_SECONDS );
	rtn_timer();
	same( 'the page knows it soon, and then the timer waits for the day', array( false, true ), array( sin_on(), rtn_in() > 23 * 60 ) );
	same( 'the point says when', array( 'info', 'All-In-One Security is switched off, and GuardNgin brings it back', 1 ), array( rtn_point()[0], rtn_point()[1], preg_match( '~^It does that on \d+ \w+, \d\d:\d\d, tests the website, and sets it up as it was\.~', GuardNgin_Standard_Install::points( 'aios', 'security-plugin' )[0]['detail'] ) ) );
	rtn_later( 23 * HOUR_IN_SECONDS );
	rtn_timer();
	same( 'after 23 hours: still off', false, sin_on() );
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	same( 'after a day: on, without a download', array( true, array( 'on' ) ), array( sin_on(), $GLOBALS['steps'] ) );

	rtn_site();
	rtn_off();
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	rtn_later( HOUR_IN_SECONDS );
	rtn_delete();
	same( 'deleted two hours later: within an hour from then', array( 'deleted', true, 10 ), array( rtn_state( 'how' )[0], rtn_state( 'due' )[0] < time() + HOUR_IN_SECONDS, rtn_in() ) );

	rtn_site();
	rtn_off();
	activate_plugin( SIN_FILE );
	do_action( 'activated_plugin', SIN_FILE );
	same( 'the person switches it on again: it was never away', array( 0, 0, array(), array() ), array_merge( rtn_state( 'gone', 'due', 'times' ), array( rtn_news() ) ) );
	rtn_later( DAY_IN_SECONDS );
	$GLOBALS['steps'] = array();
	rtn_timer();
	same( 'and the timer has nothing to do', array( array(), null ), array( $GLOBALS['steps'], rtn_in() ) );
} );

group( 'return: the second time', static function () {
	rtn_site();
	rtn_delete();
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	rtn_later( 360 * DAY_IN_SECONDS );
	rtn_delete();
	same( 'within 12 months: a question, with both buttons', array( array( 1, 0 ), array( 'ask', 'All-In-One Security was deleted again', array( SIN_FIX, 'standard-aios-leave' ), 'team' ) ), array( rtn_state( 'asked', 'due' ), rtn_point() ) );
	rtn_later( 3 * DAY_IN_SECONDS );
	$GLOBALS['steps'] = array();
	rtn_timer();
	same( 'nothing by itself any more', array( false, array(), null ), array( sin_on(), $GLOBALS['steps'], rtn_in() ) );
	same( 'its settings are not cleaned up while it can come back', true, GuardNgin_Return::holds( 'aios' ) );
	$r = GuardNgin_Fixes::apply( 'standard-aios-leave', 'Robin' );
	same( 'Leave it off: the point goes', array( true, 'All-In-One Security stays off. GuardNgin does not ask about it any more.', array(), false ), array( $r['ok'], $r['message'], rtn_point(), GuardNgin_Return::holds( 'aios' ) ) );
	rtn_later( 40 * DAY_IN_SECONDS );
	rtn_timer();
	same( 'for good', array( false, array(), array() ), array( sin_on(), $GLOBALS['steps'], rtn_point() ) );
	$r = rtn_undo();
	same( 'Undo: the point asks again', array( true, 'ask', 0 ), array( $r['ok'], rtn_point()[0], rtn_state( 'due' )[0] ) );
	$r = GuardNgin_Fixes::apply( SIN_FIX, 'Robin' );
	same( 'the button brings it back', array( true, true, 0 ), array( $r['ok'], sin_on(), rtn_state( 'gone' )[0] ) );

	rtn_site();
	rtn_delete();
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	rtn_later( 366 * DAY_IN_SECONDS );
	GuardNgin_Return_Work::seen( 'aios' ); // The checks of all these nights.
	rtn_delete();
	same( 'after more than 12 months it counts as a mistake again', array( 0, true ), array( rtn_state( 'asked' )[0], rtn_state( 'due' )[0] > 0 ) );

	rtn_site();
	rtn_undo();
	same( 'a person takes the installation back in History: a question at once', array( array( 2, 0 ), array( 'ask', 'All-In-One Security is switched off', array( SIN_FIX, 'standard-aios-leave' ), 'team' ) ), array( rtn_state( 'asked', 'due' ), rtn_point() ) );
} );

group( 'return: not this one', static function () {
	rtn_site();
	GuardNgin_Events::own( static function () {
		deactivate_plugins( SIN_FILE );
	}, 'test' );
	same( 'GuardNgin itself has switched it off', array( 0, null ), array( rtn_state( 'gone' )[0], rtn_in() ) );

	rtn_site();
	rtn_delete();
	sin_plugin( 'sg-security/sg-security.php', 'SiteGround Security' );
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	same( 'another plugin does the same work', array( false, array(), null ), array( sin_on(), $GLOBALS['steps'], rtn_in() ) );
	same( 'and the page says what that means', array( 'ask', 'team' ), array( rtn_point()[0], rtn_point()[3] ) );

	rtn_site();
	$GLOBALS['stub_multisite'] = true;
	$GLOBALS['hooks']     = array();
	GuardNgin_Return::init();
	rtn_delete();
	same( 'a network', array( 0, null, array() ), array( rtn_state( 'gone' )[0], rtn_in(), $GLOBALS['hooks'] ) );
	$GLOBALS['stub_multisite'] = false;

	rtn_site();
	rtn_delete();
	$GLOBALS['no_file_mods'] = true;
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	same( 'files cannot be changed here: nothing, and no timer', array( false, array(), null ), array( sin_on(), $GLOBALS['steps'], rtn_in() ) );
	same( 'a point of the team says why', array( 'ask', 'All-In-One Security was deleted, and GuardNgin may not change files on this website', 'team', 1 ), array( rtn_point()[0], rtn_point()[1], rtn_point()[3], preg_match( '~DISALLOW_FILE_MODS~', GuardNgin_Standard_Install::points( 'aios', 'security-plugin' )[0]['detail'] ) ) );
	$GLOBALS['no_file_mods'] = false;
	$GLOBALS['method']       = 'ftpext';
	same( 'the same without the right to write', 'All-In-One Security was deleted, and GuardNgin may not change files on this website', rtn_point()[1] );
	$GLOBALS['method'] = 'direct';
	rtn_later( 5 * DAY_IN_SECONDS );
	rtn_point();
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	same( 'the hosting company has corrected it: the next check goes on', true, sin_on() );

	sin_site();
	rtn_new();
	$GLOBALS['site_options'][ GuardNgin_Standard_Install::FILES ] = array( 'aios' => array( 'version' => '5.6.0', 'files' => array( 'wp-security.php' => 12 ), 'done' => 1, 'on' => 1000, 'bad' => 0, 'time' => 1000 ) );
	same( 'deleted before GuardNgin remembered it: a question, with "Leave it off"', array( 'ask', 'All-In-One Security was deleted', array( SIN_FIX, 'standard-aios-leave' ) ), array_slice( rtn_point(), 0, 3 ) );
	GuardNgin_Fixes::apply( 'standard-aios-leave', 'Robin' );
	same( 'that button ends the point too', array(), rtn_point() );
} );

group( 'return: something else is at work', static function () {
	foreach ( array( 'auto_updater.lock', 'core_updater.lock' ) as $lock ) {
		rtn_site();
		rtn_delete();
		rtn_later( HOUR_IN_SECONDS );
		update_option( $lock, time() - 60 );
		rtn_timer();
		same( "$lock: it waits some minutes", array( false, 5 ), array( sin_on(), rtn_in() ) );
		update_option( $lock, time() - 2 * HOUR_IN_SECONDS );
		rtn_later( 6 * MINUTE_IN_SECONDS );
		rtn_timer();
		same( "$lock: an old one of an update that died means nothing", true, sin_on() );
	}
	rtn_site();
	rtn_delete();
	rtn_later( HOUR_IN_SECONDS );
	file_put_contents( ABSPATH . '.maintenance', '<?php' );
	rtn_timer();
	same( 'the website is in maintenance', array( false, 5 ), array( sin_on(), rtn_in() ) );
	unlink( ABSPATH . '.maintenance' );
	update_option( 'guardngin_redirect_move', array( 'phase' => 'copy' ) );
	rtn_later( 6 * MINUTE_IN_SECONDS );
	rtn_timer();
	same( 'a takeover', array( false, 5 ), array( sin_on(), rtn_in() ) );
	delete_option( 'guardngin_redirect_move' );
	rtn_later( 6 * MINUTE_IN_SECONDS );
	rtn_timer();
	same( 'after that it goes on', true, sin_on() );
} );

group( 'return: it does not work', static function () {
	rtn_site();
	rtn_delete();
	rtn_later( HOUR_IN_SECONDS );
	$GLOBALS['sin_page'] = static function ( $on ) {
		return $on ? 500 : 200;
	};
	rtn_timer();
	same( 'the website is not as before: off again, and no second try', array( false, array( 'unpack', 'on', 'off' ), 1, 0, null ), array( sin_on(), $GLOBALS['steps'], rtn_state( 'failed' )[0], rtn_state( 'due' )[0], rtn_in() ) );
	same( 'a point of the team, no line that it is back', array( 'ask', 'team', array(), array() ), array( rtn_point()[0], rtn_point()[3], rtn_news(), rtn_history() ) );
	$GLOBALS['steps'] = array();
	rtn_later( 3 * DAY_IN_SECONDS );
	rtn_timer();
	same( 'also not in the next days', array(), $GLOBALS['steps'] );
	$GLOBALS['sin_page'] = null;
	same( 'the button still works', array( true, true ), array( GuardNgin_Fixes::apply( SIN_FIX, 'Robin' )['ok'], sin_on() ) );

	rtn_site();
	rtn_delete();
	$GLOBALS['sin_org']['version'] = 0;
	$tries = array();
	foreach ( array( HOUR_IN_SECONDS, 30 * MINUTE_IN_SECONDS, HOUR_IN_SECONDS, DAY_IN_SECONDS, 2 * DAY_IN_SECONDS ) as $time ) {
		rtn_later( $time );
		rtn_timer();
		$tries[] = rtn_state( 'fails' )[0];
	}
	same( 'wordpress.org does not answer: after an hour, after a day, and then it is for the team', array( array( 1, 1, 2, 3, 3 ), 1, null, 'team' ), array( $tries, rtn_state( 'failed' )[0], rtn_in(), rtn_point()[3] ) );
} );

group( 'return: PHP is killed, two requests, the same person again', static function () {
	// On a trial website PHP was killed while the files of GuardNgin were loaded: WordPress had taken the timer out of its list, and nobody planned it again.
	$body = new ReflectionMethod( 'GuardNgin_Return', 'timer' );
	$body = implode( '', array_slice( file( $body->getFileName() ), $body->getStartLine(), $body->getEndLine() - $body->getStartLine() ) );
	same( 'the timer is planned again before anything is loaded', true, strpos( $body, 'self::plan( self::AGAIN )' ) > 0 && strpos( $body, 'self::plan( self::AGAIN )' ) < strpos( $body, 'guardngin_load_checks()' ) );

	// Before it is in the list of plugins.
	rtn_site();
	rtn_delete();
	rtn_later( HOUR_IN_SECONDS );
	$GLOBALS['on_activate'] = 'rtn_dies';
	rtn_killed( 'rtn_timer' );
	$GLOBALS['on_activate'] = null;
	same( 'killed while it is switched on: the files are there, and the timer comes again', array( false, true, 15 ), array( sin_on(), is_file( WP_PLUGIN_DIR . '/' . SIN_FILE ), rtn_in() ) );
	delete_option( GuardNgin_Standard_Timer::TRIAL ); // As GuardNgin_Standard_Timer::broken_off() does after three minutes.
	rtn_later( 16 * MINUTE_IN_SECONDS );
	rtn_timer();
	same( 'not at once again', array( false, 1 ), array( sin_on(), rtn_state( 'fails' )[0] ) );
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	same( 'an hour later it is back', array( true, 0, array(), 1 ), array( sin_on(), rtn_state( 'gone' )[0], rtn_state( 'todo' )[0], count( rtn_news() ) ) );

	// It is on, and nobody has looked at the pages.
	rtn_site();
	rtn_delete();
	rtn_later( HOUR_IN_SECONDS );
	$GLOBALS['sin_page'] = static function ( $on ) {
		$on && rtn_dies();
		return 200;
	};
	rtn_killed( 'rtn_timer' );
	$GLOBALS['sin_page'] = null;
	same( 'killed before the look at the pages: on, with the note of the trial', array( true, true ), array( sin_on(), (bool) get_option( GuardNgin_Standard_Timer::TRIAL ) ) );
	rtn_later( 16 * MINUTE_IN_SECONDS );
	rtn_timer();
	same( 'nobody calls that back', array( true, array(), array() ), array( rtn_state( 'gone' )[0] > 0, rtn_news(), rtn_history() ) );

	// It works, and the last lines are missing.
	delete_option( GuardNgin_Standard_Timer::TRIAL );
	rtn_later( HOUR_IN_SECONDS );
	$GLOBALS['steps'] = array();
	rtn_timer();
	same( 'killed after the trial: it counts as back, without doing it again', array( array(), 0, 1 ), array( $GLOBALS['steps'], rtn_state( 'gone' )[0], count( rtn_news() ) ) );

	// Another request has the lock.
	rtn_site();
	rtn_delete();
	rtn_later( HOUR_IN_SECONDS );
	$lock = GuardNgin_Lock::take();
	GuardNgin_Return::timer();
	same( 'two requests at once: the second one does nothing and comes again', array( true, false, array(), 2 ), array( '' !== $lock, sin_on(), $GLOBALS['steps'], rtn_in() ) );
	GuardNgin_Lock::give( $lock );
	$GLOBALS['on_activate'] = static function () {
		$GLOBALS['on_activate'] = null;
		GuardNgin_Return::timer();
	};
	GuardNgin_Return::timer();
	same( 'one that comes in the middle of the work', array( array( 'unpack', 'on' ), true ), array( $GLOBALS['steps'], sin_on() ) );

	// The person removes it while GuardNgin brings it back.
	rtn_site();
	rtn_delete();
	rtn_later( HOUR_IN_SECONDS );
	$GLOBALS['sin_page'] = static function ( $on ) {
		if ( $on ) {
			$GLOBALS['sin_page'] = null;
			$own                 = new ReflectionProperty( 'GuardNgin_Events', 'own' ); // Another request.
			PHP_VERSION_ID < 80100 && $own->setAccessible( true );
			$was = $own->getValue();
			$own->setValue( null, array() );
			rtn_off();
			$own->setValue( null, $was );
		}
		return 200;
	};
	rtn_timer();
	same( 'the person removes it in that moment: off, and a question', array( false, 1, 0, array(), 'ask' ), array( sin_on(), rtn_state( 'asked' )[0], rtn_state( 'due' )[0], rtn_news(), rtn_point()[0] ) );
} );

group( 'return: files that are gone without a word', static function () {
	rtn_site();
	wipe( WP_PLUGIN_DIR . '/' . dirname( SIN_FILE ) );
	GuardNgin_Return::look();
	same( 'deleted with a program for files: the plugin is in the list, and its files are not there', array( 'deleted', 0, 10, true ), array( rtn_state( 'how' )[0], rtn_state( 'by' )[0], rtn_in(), abs( rtn_state( 'due' )[0] - time() - DAY_IN_SECONDS ) < 5 ) );
	same( 'the page says it', array( 'info', 'All-In-One Security was deleted, and GuardNgin brings it back' ), array_slice( rtn_point(), 0, 2 ) );
	$was = get_option( GuardNgin_Return::OPTION );
	GuardNgin_Return::look();
	same( 'the next visitor writes nothing', $was, get_option( GuardNgin_Return::OPTION ) );
	rtn_later( 23 * HOUR_IN_SECONDS );
	rtn_timer();
	same( 'somebody who has locked himself out does this to get in: he has a day', array( false, 'deleted' ), array( is_file( WP_PLUGIN_DIR . '/' . SIN_FILE ), rtn_state( 'how' )[0] ) );
	rtn_later( 2 * HOUR_IN_SECONDS );
	rtn_timer();
	same( 'it is back, and only once in the list', array( true, 1, 1 ), array( is_file( WP_PLUGIN_DIR . '/' . SIN_FILE ), count( array_keys( get_option( 'active_plugins' ), SIN_FILE, true ) ), count( rtn_news() ) ) );
	$h = rtn_history();
	same( 'nobody knows who', 1, preg_match( '~^It was deleted on [^.]+\d\. The website works as before\. The login page is at ~', end( $h ) ) );

	// The others are no door, so they do not wait.
	rtn_updraft();
	wipe( WP_PLUGIN_DIR . '/updraftplus' );
	GuardNgin_Return::look();
	same( 'UpdraftPlus: within an hour', array( 'deleted', true ), array( GuardNgin_Return::state( 'updraft' )['how'], GuardNgin_Return::state( 'updraft' )['due'] < time() + HOUR_IN_SECONDS ) );
} );

group( 'return: what GuardNgin keeps', static function () {
	rtn_site();
	$GLOBALS['options']['aio_wp_security_configs'] = array( 'aiowps_enable_rename_login_page' => '1', 'aiowps_login_page_slug' => 'our-door', 'aiowps_recaptcha_secret_key' => 'SECRET-1', 'aiowps_allowed_ip_addresses' => '203.0.113.9', 'aiowps_email_address' => 'person@example.com' );
	rtn_delete();
	$all = json_encode( get_option( GuardNgin_Return::OPTION ) );
	same( 'the login address, and nothing else of its settings', array( array( 'aiowps_enable_rename_login_page' => '1', 'aiowps_login_page_slug' => 'our-door' ), 0 ), array( rtn_state( 'login' )[0], preg_match( '~SECRET|203\.0|person@|anna~', $all ) ) );
	same( 'these names and no others', array( 'asked', 'back', 'by', 'due', 'failed', 'fails', 'far', 'gone', 'how', 'leave', 'lists', 'login', 'note', 'on', 'paid', 'shown', 'times', 'todo', 'tries', 'was', 'work' ), ( static function () {
		$names = array_keys( GuardNgin_Return::state( 'aios' ) );
		sort( $names );
		return $names;
	} )() );
	same( 'the page does not show the address, only that it moved', array( 0, 1 ), ( static function () {
		$d = GuardNgin_Standard_Install::points( 'aios', 'security-plugin' )[0]['detail'];
		return array( preg_match( '~our-door~', $d ), preg_match( '~wp-login\.php~', $d ) );
	} )() );
	$text = json_encode( GuardNgin_Events::all() );
	same( 'not in History either', 0, preg_match( '~our-door~', $text ) );
} );

/**
 * A website with All-In-One Security as test-standard-aios.php makes it, and with wordpress.org beside it.
 *
 * @param array $own Its settings, without the start of the names.
 */
function rtn_aios( $own ) {
	sai_site( $own, false );
	$keep = array( $GLOBALS['options'], $GLOBALS['wpdb'], $GLOBALS['server'] );
	sin_site();
	$org = $GLOBALS['server'];
	list( $GLOBALS['options'], $GLOBALS['wpdb'], $web ) = $keep;
	$GLOBALS['server'] = static function ( $url, $args = array() ) use ( $org, $web ) {
		if ( strpos( $url, 'wordpress.org/' ) ) {
			return $org( $url, $args );
		}
		$own  = get_option( 'aio_wp_security_configs' );
		$door = sin_on() && ! empty( $own['aiowps_enable_rename_login_page'] ) ? $own['aiowps_login_page_slug'] : '';
		if ( $door && false !== strpos( $url, $door ) && empty( $GLOBALS['rtn_deaf'] ) ) {
			return array( 'code' => 200, 'headers' => array( 'set-cookie' => 'wordpress_test_cookie=x' ), 'body' => '<html><title>Log In</title><form id="loginform" action="https://www.example.com/' . $door . '/"></form></html>' );
		}
		if ( strpos( $url, 'wp-login.php' ) ) {
			return $door ? array( 'code' => 404, 'headers' => array(), 'body' => '<html><title>Not found</title></html>' ) : array( 'code' => 200, 'headers' => array(), 'body' => '<html><title>Log In</title><form id="loginform"></form></html>' );
		}
		return $web( $url, $args );
	};
	$GLOBALS['rtn_deaf']    = false;
	$GLOBALS['on_activate'] = static function () {
		// As the real one: settings that are there stay, else it begins with its own.
		get_option( 'aio_wp_security_configs' ) || update_option( 'aio_wp_security_configs', array( 'aiowps_enable_login_lockdown' => '', 'aiowps_enable_rename_login_page' => '', 'aiowps_login_page_slug' => '' ) );
	};
	mkdir( WP_PLUGIN_DIR . '/' . dirname( SIN_FILE ), 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/' . SIN_FILE, '<?php // of somebody' );
	rtn_new();
	GuardNgin_Return_Work::seen( 'aios' );
	GuardNgin_Standard::points( 'aios' ); // The look of every night.
}

group( 'return: All-In-One Security as it was', static function () {
	$own = array( 'enable_login_lockdown' => '1', 'max_login_attempts' => '7', 'enable_rename_login_page' => '1', 'login_page_slug' => 'our-door' );
	rtn_aios( $own );
	$seen = GuardNgin_Standard::state( 'aios' )['seen'];
	same( 'somebody has chosen these values', array( '7', 0 ), array( $seen['max_login_attempts'], GuardNgin_Standard::state( 'aios' )['agreed'] ) );
	rtn_delete();
	delete_option( 'aio_wp_security_configs' ); // It takes its settings with it.
	same( 'the page says where the login is until then', 1, preg_match( '~wp-login\.php~', GuardNgin_Standard_Install::points( 'aios', 'security-plugin' )[0]['detail'] ) );
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer( 1 );
	same( 'on again, and the rest comes in the next requests', array( true, 0, array( 'login', 'settings', 'firewall', 'standard' ) ), array( sin_on(), rtn_state( 'gone' )[0], rtn_state( 'todo' )[0] ) );
	same( 'the page says that it goes on', array( 'info', 'GuardNgin is setting All-In-One Security at the moment' ), ( static function () {
		$i = GuardNgin_Standard::points( 'aios' )[0];
		return array( $i['status'], $i['title'] );
	} )() );
	same( 'the values of now are not taken for the ones of a person', '7', GuardNgin_Standard::state( 'aios' )['seen']['max_login_attempts'] );
	rtn_timer();
	same( 'the login address is back', array( '1', 'our-door', '' ), array( sai_is( 'enable_rename_login_page' ), sai_is( 'login_page_slug' ), rtn_state( 'note' )[0] ) );
	same( 'the values of this person, not the ones of the standard', array( '1', '7' ), array( sai_is( 'enable_login_lockdown' ), (string) sai_is( 'max_login_attempts' ) ) );
	same( 'GuardNgin has no new right to change more', 0, GuardNgin_Standard::state( 'aios' )['agreed'] );
	same( 'nobody has changed a setting', array(), GuardNgin_Standard::state( 'aios' )['moved'] );
	same( 'all done, and the address is forgotten', array( array(), array(), null ), array( rtn_state( 'todo' )[0], rtn_state( 'login' )[0], rtn_in() ) );
	same( 'History says where the login is, and no title does: titles leave the website', array( 0, array( 'The login page is at its own address again' => 1, 'All-In-One Security is back' => 1 ) ), array(
		preg_match( '~our-door~', json_encode( array( array_column( GuardNgin_Events::all(), 'title' ), array_column( GuardNgin_Fixes::log(), 'message' ), GuardNgin_Return_Work::news() ) ) ),
		array_map( static function ( $what ) {
			return preg_match( '~The login page is at https://www\.example\.com/(?:our-door/?|\?our-door|wp-login\.php)$~', $what );
		}, rtn_history() ),
	) );

	// The settings stay: the plugin makes the login address in the moment when it is on.
	rtn_aios( $own );
	rtn_delete();
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	same( 'with its settings still there', array( true, 'our-door', '7', array( 'unpack', 'on' ) ), array( sin_on(), sai_is( 'login_page_slug' ), sai_is( 'max_login_attempts' ), array_values( array_intersect( $GLOBALS['steps'], array( 'unpack', 'on', 'off' ) ) ) ) );

	rtn_aios( $own );
	rtn_delete();
	rtn_later( HOUR_IN_SECONDS );
	$GLOBALS['rtn_deaf'] = true;
	rtn_timer();
	same( 'the login page does not work at that address: off again, and for the team', array( false, 1, 'team' ), array( sin_on(), rtn_state( 'failed' )[0], rtn_point()[3] ) );

	rtn_aios( $own );
	rtn_delete();
	delete_option( 'aio_wp_security_configs' );
	rtn_later( HOUR_IN_SECONDS );
	$GLOBALS['rtn_deaf'] = true;
	rtn_timer();
	same( 'the same after its settings were lost: the plugin stays, the login is at the address of WordPress', array( true, '', array() ), array( sin_on(), sai_is( 'enable_rename_login_page' ), rtn_state( 'todo' )[0] ) );
	same( 'a loud point says so', array( 'ask', 'updates-back-login' ), array( GuardNgin_Return_Work::news()[0]['status'], GuardNgin_Return_Work::news()[0]['id'] ) );
	same( 'without the address', 0, preg_match( '~our-door~', json_encode( GuardNgin_Return_Work::news() ) ) );

	// PHP is killed while the address is set.
	rtn_aios( $own );
	rtn_delete();
	delete_option( 'aio_wp_security_configs' );
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer( 1 );
	$web               = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args = array() ) use ( $web ) {
		false !== strpos( $url, 'our-door' ) && rtn_dies();
		return $web( $url, $args );
	};
	rtn_killed( static function () {
		rtn_timer( 1 );
	} );
	$GLOBALS['server'] = $web;
	rtn_later( 16 * MINUTE_IN_SECONDS );
	rtn_timer();
	same( 'killed in the middle of the login address: it is tested again, and it is right', array( 'our-door', '1', '7', array() ), array( sai_is( 'login_page_slug' ), sai_is( 'enable_rename_login_page' ), (string) sai_is( 'max_login_attempts' ), rtn_state( 'todo' )[0] ) );
} );

/** A website with UpdraftPlus that sends its backups to another place. */
function rtn_updraft( $own = array(), $paid = false ) {
	sup_site( $own + array( 'updraft_interval' => 'daily', 'updraft_interval_database' => 'daily', 'updraft_retain' => '9', 'updraft_retain_db' => '9', 'updraft_service' => array( 's3' ), 'updraft_s3' => array( 'secretkey' => 'SECRET-2' ), 'updraft_backup_history' => array( 1 => array() ) ), array( 'updraft_backup', 'updraft_backup_database' ) );
	$keep = array( $GLOBALS['options'], $GLOBALS['wpdb'], $GLOBALS['cron'] );
	sin_site( array( 'version' => '1.26.17', 'folder' => 'updraftplus', 'files' => array( 'updraftplus.php' => '<?php // main', 'readme.txt' => 'text' ) ) );
	list( $GLOBALS['options'], $GLOBALS['wpdb'], $GLOBALS['cron'] ) = $keep;
	$GLOBALS['rtn_rebuilt']                 = 0;
	wipe( WP_PLUGIN_DIR . '/updraftplus' );
	mkdir( WP_PLUGIN_DIR . '/updraftplus' . ( $paid ? '/udaddons' : '' ), 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/' . RTN_UPDRAFT, '<?php // of somebody' );
	rtn_new();
	GuardNgin_Return_Work::seen( 'updraft' );
	GuardNgin_Standard::points( 'updraft' );
}
/** It deletes its settings, when the person has chosen that. */
function rtn_forgets() {
	foreach ( array_keys( $GLOBALS['options'] ) as $name ) {
		if ( 0 === strpos( $name, 'updraft' ) ) {
			unset( $GLOBALS['options'][ $name ] );
		}
	}
	unset( $GLOBALS['cron']['updraft_backup'], $GLOBALS['cron']['updraft_backup_database'] );
}
if ( ! class_exists( 'UpdraftPlus_Backup_History', false ) ) {
	class UpdraftPlus_Backup_History {
		public static function rebuild() {
			$GLOBALS['rtn_rebuilt']++;
			update_option( 'updraft_backup_history', array( 1 => array() ) );
		}
	}
}

group( 'return: UpdraftPlus as it was', static function () {
	rtn_updraft();
	rtn_delete( RTN_UPDRAFT );
	rtn_forgets();
	same( 'the page says it', array( 'info', 'UpdraftPlus was deleted, and GuardNgin brings it back', array( 'standard-updraft-install', 'standard-updraft-leave' ), '' ), rtn_point( 'updraft' ) );
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	// Until 1.7.2 with the numbers of before. Now with our standard, whatever somebody had set.
	// The number stays, because these backups go to another place too.
	same( 'installed again, with its timers and the standard', array( true, 'fortnightly', 'fortnightly', '9', '9', true ), array( is_plugin_active( RTN_UPDRAFT ), get_option( 'updraft_interval' ), get_option( 'updraft_interval_database' ), (string) get_option( 'updraft_retain' ), (string) get_option( 'updraft_retain_db' ), isset( $GLOBALS['cron']['updraft_backup'] ) ) );
	same( 'it finds the old backups again', 1, $GLOBALS['rtn_rebuilt'] );
	$i = GuardNgin_Return_Work::places();
	same( 'the access to the other place did not come back: a loud point with its name', array( 'backup-place', 'ask', 1, false ), array( $i[0]['id'], $i[0]['status'], preg_match( '~sent them to: Amazon S3\.~', $i[0]['detail'] ), get_option( 'updraft_s3' ) ) );
	same( 'GuardNgin never had it', 0, preg_match( '~SECRET~', json_encode( array( get_option( GuardNgin_Return::OPTION ), GuardNgin_Standard::state( 'updraft' ), GuardNgin_Events::all(), GuardNgin_Fixes::log() ) ) ) );
	update_option( 'updraft_service', array( 'dropbox' ) );
	same( 'somebody has connected one: the point is gone for good', array( array(), array() ), array( GuardNgin_Return_Work::places(), GuardNgin_Return::state( 'updraft' )['far'] ) );

	rtn_updraft();
	rtn_delete( RTN_UPDRAFT );
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	same( 'its settings stayed: nothing to find, nothing is lost', array( true, 0, array(), 'SECRET-2' ), array( is_plugin_active( RTN_UPDRAFT ), $GLOBALS['rtn_rebuilt'], GuardNgin_Return_Work::places(), get_option( 'updraft_s3' )['secretkey'] ) );

	rtn_updraft( array(), true );
	rtn_delete( RTN_UPDRAFT );
	rtn_later( HOUR_IN_SECONDS );
	$GLOBALS['steps'] = array();
	rtn_timer();
	same( 'the paid version: never the free one in its place', array( array(), null, array( 'ask', 'The paid version of UpdraftPlus is missing', array( 'standard-updraft-leave' ), 'team' ) ), array( $GLOBALS['steps'], rtn_in(), rtn_point( 'updraft' ) ) );
	GuardNgin_Return::save( 'updraft', array( 'asked' => 1 ) );
	same( 'also the second time', array( 'ask', 'The paid version of UpdraftPlus is missing', array( 'standard-updraft-leave' ), 'team' ), rtn_point( 'updraft' ) );
	rtn_updraft( array(), true );
	rtn_off( RTN_UPDRAFT );
	rtn_later( 25 * HOUR_IN_SECONDS );
	rtn_timer();
	same( 'the paid version, only switched off: on again', array( true, array( 'on' ) ), array( is_plugin_active( RTN_UPDRAFT ), $GLOBALS['steps'] ) );

	rtn_updraft();
	rtn_delete( RTN_UPDRAFT );
	GuardNgin_Fixes::apply( 'standard-updraft-leave', 'Robin' );
	same( 'Leave it off: no backup at all stays a quiet line of the team', array( 'info', 'UpdraftPlus stays off, so this website makes no backups with it', array( 'standard-updraft-install' ), 'team' ), rtn_point( 'updraft' ) );
} );

group( 'return: what came before counts', static function () {
	// It was off long before GuardNgin remembered that.
	sin_site();
	rtn_new();
	do_action( 'deleted_plugin', SIN_FILE, true );
	same( 'deleted, and it was off already: nobody knows why, so it does not come back', array( 0, null ), array( rtn_state( 'gone' )[0], rtn_in() ) );

	rtn_site();
	rtn_off();
	do_action( 'deleted_plugin', SIN_FILE, false );
	same( 'WordPress could not delete it: it is only switched off', array( 'off', true ), array( rtn_state( 'how' )[0], rtn_state( 'due' )[0] > time() + 23 * HOUR_IN_SECONDS ) );

	// The website broke with it. Then somebody deletes what is left.
	rtn_site();
	rtn_off();
	rtn_later( 25 * HOUR_IN_SECONDS );
	$GLOBALS['sin_page'] = static function ( $on ) {
		return $on ? 500 : 200;
	};
	rtn_timer();
	$GLOBALS['sin_page'] = null;
	$GLOBALS['steps']    = array();
	do_action( 'deleted_plugin', SIN_FILE, true );
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	same( 'after it broke the website a deletion starts nothing', array( false, array(), 0, 1 ), array( sin_on(), $GLOBALS['steps'], rtn_state( 'due' )[0], rtn_state( 'failed' )[0] ) );

	// Leave it off, and after that the files go too.
	rtn_site();
	rtn_off();
	GuardNgin_Fixes::apply( 'standard-aios-leave', 'Robin' );
	$GLOBALS['cron'] = array();
	do_action( 'deleted_plugin', SIN_FILE, true );
	same( '"Leave it off" counts for the files too', array( 'deleted', true, 0, null, array() ), array( rtn_state( 'how' )[0], rtn_state( 'leave' )[0] > 0, rtn_state( 'due' )[0], rtn_in(), rtn_point() ) );

	rtn_site();
	$r = GuardNgin_Fixes::apply( 'standard-aios-leave', 'Robin' );
	same( 'the button of an old page, and the plugin is on again: nothing', array( false, 'All-In-One Security is on again. Nothing was changed.', 0, true ), array( $r['ok'], $r['message'], rtn_state( 'leave' )[0], sin_on() ) );

	// PHP was killed in every one of the three tries.
	rtn_site();
	rtn_delete();
	rtn_later( HOUR_IN_SECONDS );
	$GLOBALS['on_activate'] = 'rtn_dies';
	foreach ( array( 1, 2, 3 ) as $n ) {
		rtn_killed( 'rtn_timer' );
		delete_option( GuardNgin_Standard_Timer::TRIAL ); // As GuardNgin_Standard_Timer::broken_off() does.
		rtn_later( 25 * HOUR_IN_SECONDS );
	}
	$GLOBALS['on_activate'] = null;
	$GLOBALS['steps']       = array();
	rtn_timer();
	same( 'three tries, and none came to its end: no fourth one', array( array(), 1, 'team' ), array( $GLOBALS['steps'], rtn_state( 'failed' )[0], rtn_point()[3] ) );

	// It became a part of a network.
	rtn_site();
	rtn_delete();
	rtn_later( HOUR_IN_SECONDS );
	$GLOBALS['steps']          = array();
	$GLOBALS['stub_multisite'] = true;
	GuardNgin_Return::timer();
	same( 'a network, and the timer comes: nothing', array( array(), false ), array( $GLOBALS['steps'], sin_on() ) );
	$GLOBALS['stub_multisite'] = false;

	// Removed again before its login address was there.
	rtn_aios( array( 'enable_rename_login_page' => '1', 'login_page_slug' => 'our-door' ) );
	rtn_delete();
	delete_option( 'aio_wp_security_configs' );
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer( 1 );
	rtn_delete();
	same( 'removed again in the middle: the address is still known', array( 1, 'our-door' ), array( rtn_state( 'asked' )[0], rtn_state( 'login' )[0]['aiowps_login_page_slug'] ) );
	GuardNgin_Fixes::apply( SIN_FIX, 'Robin' );
	rtn_later( 20 * MINUTE_IN_SECONDS );
	rtn_timer();
	same( 'and the button brings it back with it', array( true, 'our-door' ), array( sin_on(), sai_is( 'login_page_slug' ) ) );

	// Nobody can look into the folder.
	rtn_updraft( array(), true );
	chmod( WP_PLUGIN_DIR . '/updraftplus', 0 );
	clearstatcache();
	GuardNgin_Return::paid();
	same( 'the folder cannot be read: it is still the paid version', 1, GuardNgin_Return::state( 'updraft' )['paid'] );
	chmod( WP_PLUGIN_DIR . '/updraftplus', 0755 );
	clearstatcache();
	wipe( WP_PLUGIN_DIR . '/updraftplus/udaddons' );
	GuardNgin_Sight::there( ABSPATH . 'nothing-here' ); // It remembers the last folder in one request.
	GuardNgin_Return::paid();
	same( 'the free one took its place', 0, GuardNgin_Return::state( 'updraft' )['paid'] );
} );

group( 'return: two of them at the same time', static function () {
	rtn_site();
	sin_plugin( RTN_UPDRAFT, 'UpdraftPlus' );
	GuardNgin_Return_Work::seen( 'updraft' );
	rtn_off();
	rtn_off( RTN_UPDRAFT );
	rtn_later( DAY_IN_SECONDS + 60 );
	rtn_timer( 1 );
	same( 'one in each request', 1, count( array_intersect( array( SIN_FILE, RTN_UPDRAFT ), get_option( 'active_plugins' ) ) ) );
	rtn_timer();
	same( 'both are back, and it is one line', array( 2, array( 'All-In-One Security and UpdraftPlus were removed and are back' ) ), array( count( array_intersect( array( SIN_FILE, RTN_UPDRAFT ), get_option( 'active_plugins' ) ) ), rtn_news() ) );
	wipe( WP_PLUGIN_DIR . '/updraftplus' );
} );

/** A website with a form and with Form Vault, that GuardNgin has installed. */
function rtn_vault( $forms = true ) {
	vault_site( $forms );
	GuardNgin_Standard::$more = array();
	vault_ours();
	update_option( 'active_plugins', array( RTN_VAULT ) );
	vault_request();
	rtn_new();
	GuardNgin_Vault::keep( array( 'seen' => 1, 'mine' => 1 ) );
	GuardNgin_Return_Work::seen( 'vault' );
}
/** Somebody switches it off or deletes it, and the next request comes. */
function rtn_no_vault( $delete ) {
	$delete ? rtn_delete( RTN_VAULT ) : rtn_off( RTN_VAULT );
	vault_request();
}

group( 'return: Form Vault', static function () {
	rtn_vault();
	rtn_no_vault( false );
	same( 'switched off: the page says it', array( 'info', 'Form Vault is switched off, and GuardNgin brings it back', array( 'vault-install', 'vault-leave' ), '' ), rtn_point( 'vault' ) );
	rtn_later( 23 * HOUR_IN_SECONDS );
	rtn_timer();
	same( 'after 23 hours: still off', false, is_plugin_active( RTN_VAULT ) );
	rtn_later( 2 * HOUR_IN_SECONDS );
	rtn_timer();
	vault_request();
	same( 'after a day: on again, and the pages were looked at', array( true, array( 'on' ), array( 'Form Vault was removed and is back' ), 0 ), array( is_plugin_active( RTN_VAULT ), $GLOBALS['steps'], rtn_news(), GuardNgin_Vault::state( 'trial' ) ) );
	rtn_later( 3 * DAY_IN_SECONDS );
	rtn_no_vault( false );
	same( 'the second time: a question that the client can answer too', array( 'ask', 'Form Vault is switched off again', array( 'vault-install', 'vault-leave' ), '' ), rtn_point( 'vault' ) );
	$r = GuardNgin_Fixes::apply( 'vault-leave', 'Robin' );
	same( 'Leave it off', array( true, 'Form Vault stays off. GuardNgin does not ask about it any more.', array() ), array( $r['ok'], $r['message'], rtn_point( 'vault' ) ) );
	same( 'Undo asks again', array( true, 'ask' ), array( rtn_undo()['ok'], rtn_point( 'vault' )[0] ) );

	rtn_vault();
	rtn_no_vault( true );
	same( 'deleted', array( 'info', 'Form Vault was deleted, and GuardNgin brings it back' ), array_slice( rtn_point( 'vault' ), 0, 2 ) );
	vault_release();
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	same( 'a release with a signature that is not ours: nothing comes onto the website, and it tries again later', array( false, array(), 1, 60 ), array( is_plugin_active( RTN_VAULT ), $GLOBALS['steps'], GuardNgin_Return::state( 'vault' )['fails'], rtn_in() ) );
	$r = Vault_Test::install(); // The key of this test.
	same( 'with the right one it is back', array( true, true, 0, array( 'Form Vault was removed and is back' ) ), array( $r['ok'], is_plugin_active( RTN_VAULT ), GuardNgin_Return::state( 'vault' )['gone'], rtn_news() ) );

	rtn_vault();
	rtn_no_vault( false );
	rtn_later( 25 * HOUR_IN_SECONDS );
	$GLOBALS['broken_page'] = array( 'example.com' => 'code' );
	rtn_timer();
	same( 'a page breaks with it: off again, no second try, and for the team', array( false, 1, null, array( 'ask', 'Form Vault could not be brought back', array( 'vault-install', 'vault-leave' ), 'team' ) ), array( is_plugin_active( RTN_VAULT ), GuardNgin_Return::state( 'vault' )['failed'], rtn_in(), rtn_point( 'vault' ) ) );

	rtn_vault( false );
	rtn_no_vault( true );
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	same( 'a website without a form does not need it: no work, no timer', array( array(), null ), array( $GLOBALS['steps'], rtn_in() ) );
} );

/** The website of test-swap.php with WP Rocket alone. */
function rtn_rocket( $s = array() ) {
	$GLOBALS['stub_multisite'] = false;
	$GLOBALS['main_site']      = true;
	$GLOBALS['method']         = 'direct';
	$GLOBALS['steps']          = array();
	GuardNgin_Standard::$more  = array();
	swap_site( array( SWAP_ROCKET ), $s );
	$GLOBALS['srk']['key'] = true; // Its licence is good, see test-standard-rocket.php.
	rtn_new();
	swap_hooks();
	GuardNgin_Return_Work::seen( 'rocket' );
}
/** The timers of both, until nothing is due. */
function rtn_both() {
	$steps = array();
	for ( $n = 0; $n < 9 && ( rtn_timer() || GuardNgin_Cache_Swap::is_open() ); $n++ ) {
		$steps = array_merge( $steps, swap_run() );
		rtn_hooks();
		rtn_later( 5 * MINUTE_IN_SECONDS );
	}
	return $steps;
}
function rtn_rocket_point() {
	$all = array_column( GuardNgin_Check_Cache::plugin(), null, 'id' );
	$i   = isset( $all['cache-works'] ) ? $all['cache-works'] : null;
	return $i ? array( $i['status'], $i['title'], array_merge( $i['fix'] ? array( $i['fix'] ) : array(), isset( $i['fixes'] ) ? $i['fixes'] : array() ), isset( $i['who'] ) ? $i['who'] : '' ) : array();
}

group( 'return: WP Rocket, only switched off', static function () {
	rtn_rocket();
	rtn_off( SWAP_ROCKET );
	same( 'the page says it', array( 'info', 'WP Rocket is switched off, and GuardNgin brings it back', array( 'cache-swap-on', 'standard-rocket-leave' ), '' ), rtn_rocket_point() );
	rtn_later( 23 * HOUR_IN_SECONDS );
	rtn_both();
	same( 'after 23 hours: still off', false, is_plugin_active( SWAP_ROCKET ) );
	rtn_later( 2 * HOUR_IN_SECONDS );
	$steps = rtn_both();
	same( 'after a day: in the same small steps as a change of the cache plugin', array( 'look', 'off', 'clean', 'bare', 'on', 'set', 'try', 'lines', 'full', 'end' ), array_values( array_unique( $steps ) ) );
	same( 'it is on and works, its lines are there, and nothing is left open', array( true, true, 1, 0, 0 ), array( is_plugin_active( SWAP_ROCKET ), GuardNgin_Tools::rocket_works(), substr_count( file_get_contents( ABSPATH . '.htaccess' ), '# BEGIN WP Rocket' ), GuardNgin_Return::state( 'rocket' )['gone'], GuardNgin_Return::state( 'rocket' )['failed'] ) );
	same( 'one line on the page, and no note for an Undo of a change that was none', array( array( 'WP Rocket was removed and is back' ), false ), array( rtn_news(), get_option( GuardNgin_Cache_Swap::OLD ) ) );
	$log = GuardNgin_Fixes::log();
	same( 'History', array( 'cache-swap-on', true, 1 ), array( end( $log )['fix'], end( $log )['ok'], preg_match( '~^WP Rocket is on again\. GuardNgin tested \d+ pages with their CSS and JavaScript files: they are as before\.$~', end( $log )['message'] ) ) );
	rtn_later( 10 * DAY_IN_SECONDS );
	rtn_hooks();
	rtn_off( SWAP_ROCKET );
	same( 'the second time: a question of the team', array( 'ask', 'WP Rocket is switched off again', array( 'cache-swap-on', 'standard-rocket-leave' ), 'team' ), rtn_rocket_point() );
	GuardNgin_Fixes::apply( 'standard-rocket-leave', 'Robin' );
	same( 'Leave it off', array(), rtn_rocket_point() );

	rtn_rocket( array( 'worse' => array( 'title' => 'Fatal error' ) ) );
	rtn_off( SWAP_ROCKET );
	rtn_later( 25 * HOUR_IN_SECONDS );
	rtn_both();
	same( 'the pages are worse with it: off again, no second try, for the team', array( false, 1, array( 'ask', 'WP Rocket could not be brought back', array( 'cache-swap-on', 'standard-rocket-leave' ), 'team' ), array() ), array( is_plugin_active( SWAP_ROCKET ), GuardNgin_Return::state( 'rocket' )['failed'], rtn_rocket_point(), rtn_news() ) );
	same( 'its lines are gone too', 0, substr_count( file_get_contents( ABSPATH . '.htaccess' ), '# BEGIN WP Rocket' ) );
	rtn_later( 3 * DAY_IN_SECONDS );
	same( 'also not later', array(), rtn_both() );

	rtn_rocket();
	rtn_off( SWAP_ROCKET );
	rtn_later( 25 * HOUR_IN_SECONDS );
	$GLOBALS['swap']['answer'] = static function () {
		return array( 'code' => 503 );
	};
	rtn_timer();
	swap_run();
	rtn_hooks();
	same( 'the website gives no answer before it: nothing was changed, and it is tried again', array( false, 0, 1, true ), array( is_plugin_active( SWAP_ROCKET ), GuardNgin_Return::state( 'rocket' )['failed'], GuardNgin_Return::state( 'rocket' )['fails'], GuardNgin_Return::state( 'rocket' )['due'] > time() ) );
	unset( $GLOBALS['swap']['answer'] );
	rtn_later( 2 * HOUR_IN_SECONDS );
	rtn_both();
	same( 'and then it is back', array( true, 0 ), array( is_plugin_active( SWAP_ROCKET ), GuardNgin_Return::state( 'rocket' )['gone'] ) );

	rtn_rocket();
	rtn_off( SWAP_ROCKET );
	$GLOBALS['options']['wp_rocket_settings']['consumer_key'] = '';
	rtn_later( 25 * HOUR_IN_SECONDS );
	same( 'its licence is gone: nothing by itself, for the team', array( array(), false, 'WP Rocket is switched off, and GuardNgin cannot switch it on', 'team' ), array( rtn_both(), is_plugin_active( SWAP_ROCKET ), rtn_rocket_point()[1], rtn_rocket_point()[3] ) );

	rtn_rocket();
	rtn_off( SWAP_ROCKET );
	activate_plugin( SWAP_WPSC );
	rtn_later( 25 * HOUR_IN_SECONDS );
	same( 'another cache plugin is on: nothing', array( array(), false ), array( rtn_both(), is_plugin_active( SWAP_ROCKET ) ) );
	same( 'and the point about that plugin says what it means', null, GuardNgin_Return_Work::points( 'rocket', 'cache-works' ) );

	// PHP is killed in the middle.
	foreach ( array( 'on', 'lines' ) as $step ) {
		rtn_rocket();
		rtn_off( SWAP_ROCKET );
		rtn_later( 25 * HOUR_IN_SECONDS );
		rtn_timer();
		swap_run( $step );
		rtn_hooks();
		rtn_later( 6 * MINUTE_IN_SECONDS );
		rtn_timer();
		same( "killed in the step $step: done again, and then it is back", array( true, 0, 1 ), array( is_plugin_active( SWAP_ROCKET ), GuardNgin_Return::state( 'rocket' )['gone'], count( rtn_news() ) ) );
	}
	// While it runs nobody says that it is back.
	rtn_rocket();
	rtn_off( SWAP_ROCKET );
	rtn_later( 25 * HOUR_IN_SECONDS );
	rtn_timer();
	$early = array();
	swap_run( '', 1, static function ( $stage ) use ( &$early ) {
		if ( is_plugin_active( SWAP_ROCKET ) ) {
			GuardNgin_Return_Work::go_on();
			GuardNgin_Check_Cache::plugin();
			$early[] = GuardNgin_Return::state( 'rocket' )['gone'] > 0 && ! rtn_news();
		}
	} );
	same( 'on, but not tested yet: it is not back', array( true, array( true ) ), array( count( $early ) > 2, array_values( array_unique( $early ) ) ) );
} );

group( 'return: WP Rocket was switched off by GuardNgin', static function () {
	swap_site( array( SWAP_WPSC ) );
	GuardNgin_Fixes::apply( 'cache-swap', 'Robin' );
	swap_run();
	GuardNgin_Return_Work::seen( 'rocket' );
	same( 'it took the place of another one', array( true, true ), array( is_plugin_active( SWAP_ROCKET ), GuardNgin_Return::state( 'rocket' )['on'] > 0 ) );
	rtn_new();
	swap_hooks();
	rtn_undo();
	swap_run();
	rtn_hooks();
	deactivate_plugins( SWAP_WPSC );
	same( 'Undo, and later the old one goes too: nobody brings WP Rocket back', array( false, 0, null, 'WP Rocket is not active' ), array( is_plugin_active( SWAP_ROCKET ), GuardNgin_Return::state( 'rocket' )['gone'], rtn_in(), rtn_rocket_point()[1] ) );
} );

group( 'return: WP Rocket was deleted, and a person installs it again', static function () {
	$own = array( 'consumer_key' => 'abcdef12', 'consumer_email' => 'person@example.com', 'secret_key' => 'SECRET-3', 'lazyload' => 1, 'cache_reject_uri' => array( '/members/(.*)', '/x?token=abc' ), 'delay_js_exclusions' => array( 'slider.js', 'person@example.com', 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4' ), 'exclude_css' => array() );
	srk_site( $own );
	$GLOBALS['options']['active_plugins'] = array( SWAP_ROCKET );
	rtn_new();
	$box = static function () {
		add_filter( 'rocket_container', static function () {
			return new Srk_Box();
		} );
	};
	$box();
	GuardNgin_Return_Work::seen( 'rocket' );
	GuardNgin_Standard::points( 'rocket' );
	rtn_delete( SWAP_ROCKET );
	$keeps = GuardNgin_Return::state( 'rocket' );
	same( 'its lists are kept, without what looks like a key or a person', array( 'cache_reject_uri' => array( '/members/(.*)' ), 'delay_js_exclusions' => array( 'slider.js' ) ), $keeps['lists'] );
	same( 'nothing else of its settings', 0, preg_match( '~SECRET|abcdef12|person@|a1b2c3d4|token~', json_encode( array( $keeps, GuardNgin_Standard::state( 'rocket' ) ) ) ) );
	same( 'a point of the team, and not urgent. Not a word about a licence', array( array( 'ask', 'WP Rocket is missing', array( 'cache-swap-on', 'standard-rocket-leave' ), 'team' ), 0 ), array( rtn_rocket_point(), preg_match( '~licen[cs]e|key~i', GuardNgin_Check_Cache::plugin()[0]['detail'] ) ) );
	rtn_later( 3 * DAY_IN_SECONDS );
	rtn_timer();
	same( 'GuardNgin does nothing by itself', array( false, null ), array( is_plugin_active( SWAP_ROCKET ), rtn_in() ) );

	foreach ( array( 'asked', 'failed' ) as $why ) {
		$was = $GLOBALS['options'];
		GuardNgin_Return::save( 'rocket', array( $why => 1, 'due' => 0 ) );
		same( "deleted again ($why): the same point, with both buttons", array( 'ask', 'WP Rocket is missing', array( 'cache-swap-on', 'standard-rocket-leave' ), 'team' ), rtn_rocket_point() );
		$GLOBALS['options'] = $was;
	}

	// "Leave it off", and a person installs it much later: a new beginning.
	$was = $GLOBALS['options'];
	GuardNgin_Fixes::apply( 'standard-rocket-leave', 'Robin' );
	$GLOBALS['options']['active_plugins'] = array( SWAP_ROCKET );
	do_action( 'activated_plugin', SWAP_ROCKET );
	same( 'after "Leave it off" nothing of before comes back', array( 0, 0, array(), array() ), array_values( array_intersect_key( GuardNgin_Return::state( 'rocket' ), array( 'gone' => 1, 'work' => 1, 'todo' => 1, 'lists' => 1 ) ) ) );
	$GLOBALS['options'] = $was;

	// Somebody installs it again. It begins with its own settings.
	mkdir( dirname( WP_PLUGIN_DIR . '/' . SWAP_ROCKET ), 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/' . SWAP_ROCKET, '<?php' );
	$GLOBALS['options']['active_plugins']     = array( SWAP_ROCKET );
	$GLOBALS['options']['wp_rocket_settings'] = array( 'consumer_key' => 'new', 'cache_reject_uri' => array(), 'delay_js_exclusions' => array( 'menu.js' ) ) + srk_new();
	rtn_hooks();
	do_action( 'activated_plugin', SWAP_ROCKET );
	same( 'the timer comes', 10, rtn_in() );
	$key = $GLOBALS['srk']['key'];
	$GLOBALS['srk']['key']   = false;
	$GLOBALS['calm_key']     = false;
	rtn_later( 11 * MINUTE_IN_SECONDS );
	$box();
	rtn_timer();
	same( 'it does not accept its licence yet: wait, and nothing is lost', array( 60, 4 ), array( rtn_in(), count( GuardNgin_Return::state( 'rocket' )['todo'] ) ) );
	$GLOBALS['srk']['key'] = $key;
	$GLOBALS['calm_key']   = true;
	for ( $n = 0; $n < 20 && GuardNgin_Return::state( 'rocket' )['todo']; $n++ ) {
		rtn_later( HOUR_IN_SECONDS );
		$GLOBALS['hooks'] = array();
		$box();
		$GLOBALS['cron'][ GuardNgin_Return::OPTION ] = time();
		GuardNgin_Return::timer();
		$box();
		srk_all();
	}
	$s = get_option( 'wp_rocket_settings' );
	same( 'its lists and settings are as they were, a list that somebody has filled again stays, and its licence is the new one', array( array( '/members/(.*)' ), array( 'menu.js' ), 1, 'new', array() ), array( $s['cache_reject_uri'], $s['delay_js_exclusions'], (int) $s['lazyload'], $s['consumer_key'], GuardNgin_Return::state( 'rocket' )['lists'] ) );
	same( 'it says that it is back', array( 'WP Rocket was removed and is back' ), rtn_news() );
	same( 'a person did that, so GuardNgin still has its one time', array(), GuardNgin_Return::state( 'rocket' )['times'] );
	$said = json_encode( array( array_values( rtn_history() ), GuardNgin_Return_Work::news() ) );
	same( 'and not that GuardNgin has tested something', array( 1, 1, 0 ), array( preg_match( '~Somebody installed it again, and GuardNgin sets it up~', $said ), preg_match( '~Somebody installed it again\."~', $said ), preg_match( '~was tested|works as before~', $said ) ) );
} );

/** Somebody takes the files away, or puts them there, with a program for files. */
function rtn_ftp( $file, $there = false ) {
	wipe( dirname( WP_PLUGIN_DIR . '/' . $file ) );
	if ( $there ) {
		mkdir( dirname( WP_PLUGIN_DIR . '/' . $file ), 0777, true );
		file_put_contents( WP_PLUGIN_DIR . '/' . $file, '<?php // by hand' );
	}
	GuardNgin_Sight::there( ABSPATH . 'nothing-here' ); // It remembers the last folder in one request.
}

group( 'return: away for more than a week', static function () {
	$both = array( SIN_FIX, 'standard-aios-leave' );
	// Another plugin did the work for 400 days, and then it goes.
	rtn_site();
	rtn_off();
	sin_plugin( 'sg-security/sg-security.php', 'SiteGround Security' );
	rtn_later( 2 * DAY_IN_SECONDS );
	rtn_timer();
	rtn_later( 400 * DAY_IN_SECONDS );
	$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( 'sg-security/sg-security.php' ) ) );
	wipe( WP_PLUGIN_DIR . '/sg-security' );
	same( 'a question, with both buttons', array( 'ask', 'All-In-One Security is switched off', $both, 'team' ), rtn_point() );
	same( 'it says why', 1, preg_match( '~^That was more than 7 days ago, so GuardNgin does not change it by itself any more\.~', GuardNgin_Standard_Install::points( 'aios', 'security-plugin' )[0]['detail'] ) );
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	same( 'nothing by itself', array( false, array(), null ), array( sin_on(), $GLOBALS['steps'], rtn_in() ) );
	same( 'the button brings it back', array( true, true ), array( GuardNgin_Fixes::apply( SIN_FIX, 'Robin' )['ok'], sin_on() ) );

	// WordPress could not write, for a shorter and for a longer time.
	foreach ( array( 6 => true, 8 => false ) as $days => $back ) {
		rtn_site();
		rtn_delete();
		$GLOBALS['no_file_mods'] = true;
		rtn_later( HOUR_IN_SECONDS );
		rtn_timer();
		rtn_later( $days * DAY_IN_SECONDS );
		$GLOBALS['no_file_mods'] = false;
		rtn_point();
		rtn_later( HOUR_IN_SECONDS );
		rtn_timer();
		same( "after $days days", array( $back, $back ? null : array( 'ask', 'All-In-One Security was deleted', $both, 'team' ) ), array( sin_on(), sin_on() ? null : rtn_point() ) );
	}

	// The timers of this website did not run for a month.
	rtn_site();
	rtn_delete();
	rtn_later( 31 * DAY_IN_SECONDS );
	rtn_timer();
	same( 'the timer comes a month later', array( false, 'ask' ), array( sin_on(), rtn_point()[0] ) );

	// GuardNgin itself was off. Nobody knows on which day the files went.
	rtn_site();
	rtn_later( 40 * DAY_IN_SECONDS );
	rtn_ftp( SIN_FILE );
	GuardNgin_Return::look();
	rtn_later( 2 * DAY_IN_SECONDS );
	rtn_timer();
	same( 'GuardNgin was off for 40 days: a question', array( false, 'ask', $both ), array( is_file( WP_PLUGIN_DIR . '/' . SIN_FILE ), rtn_point()[0], rtn_point()[2] ) );
	rtn_site();
	rtn_later( 9 * DAY_IN_SECONDS );
	rtn_ftp( SIN_FILE );
	GuardNgin_Return::look();
	same( 'a check that comes once a week is no such gap', 0, (int) ( rtn_state( 'gone' )[0] < time() - 60 ) );
	GuardNgin_Return::save( 'aios', array( 'on' => time() - 3 * DAY_IN_SECONDS, 'gone' => 0 ) );
	GuardNgin_Return_Work::seen( 'aios' );
	same( 'every check says that it is there', true, rtn_state( 'on' )[0] > time() - 60 );

	// The others.
	rtn_updraft();
	rtn_off( RTN_UPDRAFT );
	rtn_later( 8 * DAY_IN_SECONDS );
	rtn_timer();
	same( 'UpdraftPlus', array( false, array( 'ask', 'UpdraftPlus is switched off', array( 'standard-updraft-install', 'standard-updraft-leave' ), '' ) ), array( is_plugin_active( RTN_UPDRAFT ), rtn_point( 'updraft' ) ) );
} );

group( 'return: once in a year', static function () {
	rtn_site();
	$back = array();
	for ( $i = 0; $i < 12; $i++ ) {
		rtn_off();
		rtn_later( 25 * HOUR_IN_SECONDS );
		rtn_timer();
		$back[] = (int) sin_on();
		sin_on() || GuardNgin_Fixes::apply( SIN_FIX, 'Robin' );
		GuardNgin_Return_Work::seen( 'aios' );
		rtn_later( 31 * DAY_IN_SECONDS );
	}
	same( 'switched off every 32 days', array( 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0 ), $back );
} );

group( 'return: deleted or only switched off, at every look', static function () {
	// The paid version is switched off, and days later its folder goes past WordPress.
	rtn_updraft( array(), true );
	rtn_off( RTN_UPDRAFT );
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	rtn_ftp( RTN_UPDRAFT );
	$GLOBALS['steps'] = array();
	rtn_later( 25 * HOUR_IN_SECONDS );
	rtn_timer();
	same( 'the paid version, first off and then gone: never the free one', array( array(), 'The paid version of UpdraftPlus is missing' ), array( $GLOBALS['steps'], rtn_point( 'updraft' )[1] ) );

	rtn_site();
	rtn_off();
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	$due = rtn_state( 'due' )[0];
	rtn_ftp( SIN_FILE );
	same( 'the page says it, without a timer in between', array( 'All-In-One Security was deleted, and GuardNgin brings it back', $due ), array( rtn_point()[1], rtn_state( 'due' )[0] ) );

	// Deleted, and somebody puts the files back but does not switch it on.
	rtn_site();
	rtn_delete();
	rtn_later( 11 * MINUTE_IN_SECONDS );
	GuardNgin_Return::save( 'aios', array( 'shown' => 1 ) );
	rtn_ftp( SIN_FILE, true );
	rtn_timer();
	same( 'the files are there again: this person has a day', array( false, 'All-In-One Security is switched off, and GuardNgin brings it back', array(), true ), array( sin_on(), rtn_point()[1], $GLOBALS['steps'], rtn_state( 'due' )[0] > time() + 23 * HOUR_IN_SECONDS ) );
	rtn_later( 25 * HOUR_IN_SECONDS );
	rtn_timer();
	same( 'and after that it is switched on, not installed', array( true, array( 'on' ) ), array( sin_on(), $GLOBALS['steps'] ) );

	rtn_rocket();
	rtn_off( SWAP_ROCKET );
	chmod( dirname( WP_PLUGIN_DIR . '/' . SWAP_ROCKET ), 0 );
	clearstatcache();
	GuardNgin_Sight::there( ABSPATH . 'nothing-here' );
	same( 'nobody can look into the folder: not called deleted', array( 'WP Rocket is switched off', 'off' ), array( substr( rtn_rocket_point()[1], 0, 25 ), GuardNgin_Return::state( 'rocket' )['how'] ) );
	chmod( dirname( WP_PLUGIN_DIR . '/' . SWAP_ROCKET ), 0755 );
	clearstatcache();
	rtn_later( HOUR_IN_SECONDS );
	rtn_timer();
	rtn_ftp( SWAP_ROCKET );
	same( 'WP Rocket, first off and then gone', array( 'ask', 'WP Rocket is missing', array( 'cache-swap-on', 'standard-rocket-leave' ), 'team' ), rtn_rocket_point() );
	same( 'its first button, pressed too early', array( false, false ), array( GuardNgin_Fixes::apply( 'cache-swap-on', 'Robin' )['ok'], GuardNgin_Cache_Swap::is_open() ) );
	rtn_ftp( SWAP_ROCKET, true );
	same( 'the files are there again', 'WP Rocket is switched off, and GuardNgin brings it back', rtn_rocket_point()[1] );
	rtn_off( SWAP_ROCKET );
	same( 'the same button now', array( true, true ), array( GuardNgin_Fixes::apply( 'cache-swap-on', 'Robin' )['ok'], GuardNgin_Cache_Swap::is_open() ) );
	swap_run();
} );

group( 'return: UpdraftPlus that nobody has looked at', static function () {
	rtn_updraft( array(), true );
	GuardNgin_Return::save( 'updraft', array( 'on' => 0, 'paid' => null ) );
	rtn_ftp( RTN_UPDRAFT ); // Under Plugins it would look before the files go.
	GuardNgin_Return::look();
	$GLOBALS['steps'] = array();
	rtn_later( 2 * HOUR_IN_SECONDS );
	rtn_timer();
	same( 'it was perhaps the paid one: a question, and nothing is installed', array( array( 'off' ), array( 'ask', 'UpdraftPlus was deleted, and nobody knows which version it was', array( 'standard-updraft-install', 'standard-updraft-leave' ), '' ) ), array( $GLOBALS['steps'], rtn_point( 'updraft' ) ) );
	$r = GuardNgin_Fixes::apply( 'standard-updraft-install', 'Robin' );
	same( 'the button installs the free one', array( true, true ), array( $r['ok'], is_plugin_active( RTN_UPDRAFT ) ) );

	rtn_updraft();
	GuardNgin_Return::save( 'updraft', array( 'on' => 0, 'paid' => null ) );
	rtn_off( RTN_UPDRAFT );
	rtn_later( 25 * HOUR_IN_SECONDS );
	rtn_timer();
	same( 'only switched off: the version does not matter', true, is_plugin_active( RTN_UPDRAFT ) );
} );

/** The buttons that the dashboard really shows for a point: fixes, and how many of them stand in the row itself. */
function rtn_buttons( $point, $module ) {
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';
	$all = array_fill_keys( array_keys( GuardNgin_Runner::modules() ), array( 'time' => time(), 'seconds' => 1, 'items' => array(), 'version' => GUARDNGIN_VERSION ) );
	$all[ $module ]['items'] = array( $point );
	update_option( GuardNgin_Runner::RESULTS, $all );
	$html = explode( 'class="gn-areas"', GuardNgin_Board::board() )[0];
	preg_match_all( '~data-fix="([^"]+)"[^>]*>(?:<[^>]+>)*([^<]+)~', $html, $m );
	return array( array_combine( $m[1], array_map( 'trim', $m[2] ) ), substr_count( $html, 'gn-row gn-act' ) );
}

group( 'return: the buttons on the screen', static function () {
	$rocket = static function () {
		return array_column( GuardNgin_Check_Cache::plugin(), null, 'id' )['cache-works'];
	};
	$two = array( array( 'cache-swap-on' => 'Fix', 'standard-rocket-leave' => 'Leave it off' ), 0 );
	rtn_rocket();
	rtn_delete( SWAP_ROCKET );
	same( 'WP Rocket is missing', $two, rtn_buttons( $rocket(), 'cache' ) );
	rtn_rocket();
	rtn_off( SWAP_ROCKET );
	$GLOBALS['options']['wp_rocket_settings']['consumer_key'] = '';
	same( 'WP Rocket cannot be switched on', array( 'WP Rocket is switched off, and GuardNgin cannot switch it on' ) + array( 1 => $two ), array( $rocket()['title'], rtn_buttons( $rocket(), 'cache' ) ) );
	rtn_rocket();
	rtn_off( SWAP_ROCKET );
	rtn_later( 8 * DAY_IN_SECONDS );
	same( 'WP Rocket is off for more than a week', $two, rtn_buttons( $rocket(), 'cache' ) );
	rtn_updraft( array(), true );
	rtn_delete( RTN_UPDRAFT );
	same( 'the paid UpdraftPlus is missing', array( array( 'standard-updraft-leave' => 'Leave it off' ), 0 ), rtn_buttons( GuardNgin_Standard_Install::points( 'updraft', 'backup-plugin' )[0], 'backup' ) );
	GuardNgin_Return::save( 'updraft', array( 'paid' => null ) );
	same( 'nobody knows which version', array( array( 'standard-updraft-install' => 'Fix', 'standard-updraft-leave' => 'Leave it off' ), 0 ), rtn_buttons( GuardNgin_Standard_Install::points( 'updraft', 'backup-plugin' )[0], 'backup' ) );
	rtn_site();
	rtn_delete();
	rtn_later( HOUR_IN_SECONDS );
	$GLOBALS['sin_page'] = static function ( $on ) {
		return $on ? 500 : 200;
	};
	rtn_timer();
	same( 'the website does not work with it', array( SIN_FIX, 'standard-aios-leave' ), array_keys( rtn_buttons( GuardNgin_Standard_Install::points( 'aios', 'security-plugin' )[0], 'security' )[0] ) );
	$GLOBALS['sin_page'] = null;
} );

group( 'return: two guards', static function () {
	// The clean-up of removed plugins does not take the settings of one that comes back.
	rtn_site();
	rtn_delete();
	same( 'it comes back: not gone for the clean-up', false, GuardNgin_Clean_Proof::gone( 'aios' ) );
	GuardNgin_Fixes::apply( 'standard-aios-leave', 'Robin' );
	same( 'it stays off: gone', true, GuardNgin_Clean_Proof::gone( 'aios' ) );

	// The button of an old page.
	foreach ( array( SWAP_ROCKET => 'WP Rocket', SWAP_WPSC => 'WP Super Cache' ) as $file => $name ) {
		swap_site( array( $file ) );
		$was = $GLOBALS['options'];
		$r   = GuardNgin_Cache_Swap::start( GuardNgin_Cache_Swap::ON );
		same( "$name is on: nothing is changed", array( false, "$name is on already. Nothing was changed.", false, $was ), array( $r['ok'], $r['message'], GuardNgin_Cache_Swap::is_open(), $GLOBALS['options'] ) );
	}
} );

/** WP Rocket was deleted with its lists, and a person has installed it again. The timer does the parts about the lists. */
function rtn_lists( $answer, $max = 9 ) {
	srk_site( array( 'cache_reject_uri' => array(), 'exclude_css' => array( 'own.css' ) ) );
	rtn_new( 0 );
	add_filter( 'rocket_container', static function () {
		return new Srk_Box();
	} );
	GuardNgin_Return::save( 'rocket', array( 'on' => time(), 'todo' => array( 'lists', 'home' ), 'lists' => array( 'cache_reject_uri' => array( '/members/(.*)' ), 'exclude_css' => array( 'old.css' ) ) ) );
	$GLOBALS['srk']['answer'] = $answer;
	$n                        = 0;
	while ( GuardNgin_Return::state( 'rocket' )['todo'] && $n < $max ) {
		++$n;
		delete_option( GuardNgin_Lock::NAME );
		GuardNgin_Return::timer();
	}
	$s = get_option( 'wp_rocket_settings' );
	return array( $s['cache_reject_uri'], $s['exclude_css'], GuardNgin_Return::state( 'rocket' )['todo'], GuardNgin_Return::state( 'rocket' )['was'], array_filter( rtn_history() ) );
}

group( 'return: the lists of WP Rocket, and the home page', static function () {
	$homes = static function () {
		return count( array_filter( $GLOBALS['srk']['asked'], static function ( $url ) {
			return 'https://www.example.com/' === $url;
		} ) );
	};
	same( 'the lists come back, and one that is not empty stays', array( array( '/members/(.*)' ), array( 'own.css' ), array(), array(), array() ), rtn_lists( null ) );
	same( 'the home page was opened twice before and twice after, as a visitor opens it', 4, $homes() );

	$is = rtn_lists( static function ( $url, $s ) {
		return $s['cache_reject_uri'] ? 500 : null;
	} );
	same( 'worse with them: they go again, and the own list stays', array( array(), array( 'own.css' ), array(), array() ), array_slice( $is, 0, 4 ) );
	$worse = static function ( $url, $s ) {
		return $s['cache_reject_uri'] ? 500 : null;
	};
	same( 'at once, not after more tries', array(), rtn_lists( $worse, 2 )[0] );
	same( 'History says why, and what the lists were', array( 'The lists of WP Rocket did not come back: what it leaves alone', 'The home page has an error now (500). So they are empty again. Before it was deleted they were: cache_reject_uri: /members/(.*)' ), array( key( $is[4] ), reset( $is[4] ) ) );

	$is = rtn_lists( static function () {
		return 503;
	} );
	same( 'no answer before: nothing is changed', array( array(), array( 'own.css' ), array(), 1 ), array( $is[0], $is[1], $is[2], preg_match( '~^The home page gave GuardNgin no good answer, so nothing was changed\. Before it was deleted~', (string) reset( $is[4] ) ) ) );

	$is = rtn_lists( static function ( $url, $s ) {
		return $s['cache_reject_uri'] ? 503 : null;
	} );
	same( 'no answer after: nobody knows, so they go again', array( array(), 1 ), array( $is[0], preg_match( '~^The home page gave no answer\. So they are empty again\.~', (string) reset( $is[4] ) ) ) );

	$n  = 0;
	$is = rtn_lists( static function ( $url, $s ) use ( &$n ) {
		return $s['cache_reject_uri'] && ++$n <= 4 ? 503 : null;
	} );
	same( 'too busy for a moment: asked again, and they stay', array( array( '/members/(.*)' ), array(), array() ), array( $is[0], $is[2], $is[4] ) );

	// PHP is killed between the lists and the look.
	rtn_lists( static function () {
		return null;
	}, 1 );
	same( 'what the page was before is known', true, isset( GuardNgin_Return::state( 'rocket' )['was']['home']['home'] ) );
	GuardNgin_Return::save( 'rocket', array( 'tries' => 9 ) );
	delete_option( GuardNgin_Lock::NAME );
	GuardNgin_Return::timer();
	same( 'killed in every look at the page: they go again', array( array(), array() ), array( get_option( 'wp_rocket_settings' )['cache_reject_uri'], GuardNgin_Return::state( 'rocket' )['todo'] ) );
} );

// What the next part begins with.
$GLOBALS['server']    = static function () {
	return array( 'code' => 200, 'headers' => array(), 'body' => '<html></html>' );
};
$GLOBALS['stub_user'] = array( 'id' => 0, 'caps' => array() );
$GLOBALS['cron']      = array();
