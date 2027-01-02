<?php
/**
 * Tests: the parts of 1.3 together. A website that comes from an older version, buttons, History, the new version on the
 * dashboard.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'watch' ) as $gn_file ) {
	require_once $gn_file;
}

require_once __DIR__ . '/rocket.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-ui.php';

/**
 * A website with a list of known administrators from version 1.1 or 1.2, never compared before.
 *
 * @param array $people Administrators: number => login.
 * @param array $list   Known ones.
 */
function old_site( $people, $list ) {
	watched_site();
	$GLOBALS['wpdb'] = new Watch_Db();
	wipe( WP_CONTENT_DIR . '/guardngin' );
	foreach ( array( GuardNgin_Watch::OPTION, GuardNgin_Watch::NOTES, 'guardngin_events', 'guardngin_results', 'guardngin_history', 'guardngin_fix_log' ) as $o ) {
		delete_option( $o );
	}
	$GLOBALS['people'] = array();
	foreach ( $people as $id => $login ) {
		person( $id, $login );
	}
	$GLOBALS['options']['guardngin_settings'] = array( 'approved_admins' => $list );
	watch_request();
}

/** What the nightly round says about administrators and changes, with its events: "id status" each. */
function round_of_night() {
	$r = night_keeps_events();
	news();
	return $r;
}

/** The same, and the events stay for a look at their data. */
function night_keeps_events() {
	$logins = array_column( $GLOBALS['people'], 'user_login' );
	$all    = array(
		'security' => array( GuardNgin_Check_Security::judge_admins( $logins, $logins, GuardNgin_Watch::approved(), GuardNgin_Watch::waiting(), array( 'evil' => '2026-12-30 10:00:00' ), GuardNgin_Watch::alarm(), array(), GuardNgin_Watch::beginners() )[0] ),
		'hacked'   => array( daily() ),
	);
	foreach ( $all as $id => $items ) {
		$GLOBALS['options'][ GuardNgin_Runner::RESULTS ][ $id ] = array( 'time' => time(), 'seconds' => 1, 'items' => $items );
	}
	GuardNgin_Runner::finish( 'daily' );
	$news = array();
	foreach ( GuardNgin_Events::all() as $e ) {
		$news[] = $e['id'] . ' ' . $e['status'];
	}
	sort( $news );
	return array( $all['security'][0], $news, $all['hacked'][0] );
}

group( 'join: a website from an older version', static function () {
	$F = 'GuardNgin_Fixes';
	old_site( array( 1 => 'user1', 2 => 'Ben' ), array( 'user1', 'ben' ) );
	list( $i, $news ) = round_of_night();
	same( 'old: one thing to do, not urgent', array( 'ask', 'Confirm the administrators once more: 2', array( 'watch-confirm todo' ) ), array( $i['status'], $i['title'], $news ) );
	same( 'old: the names wait', array( array( 'user1', 'Ben' ), array( 'user1', 'Ben' ) ), array( $F::waiting(), $F::strangers() ) );
	same( 'old: the next night is quiet', array(), round_of_night()[1] );
	$card = GuardNgin_Admin::card( 'security' );
	same( 'old: one button for all, and one for each', array( 1, 2, 1 ), array( substr_count( $card, 'data-do="knowall"' ), substr_count( $card, 'data-do="know"' ), substr_count( $card, 'I know all of these: user1, Ben' ) ) );

	// A new one meanwhile is urgent, and is not in the button.
	make_admin( 8, 'evil' );
	same( 'old: a new one by a hook', array( 'watch-admin-new urgent' ), news() );
	list( $i, $news ) = round_of_night();
	same( 'old: and in the night', array( 'Unknown administrators: 1', 1, array( 'security-admins urgent' ) ), array( $i['title'], preg_match( '~^evil \(account from 2026-12-30\)\. .* from before: user1, Ben\.$~', $i['detail'] ), $news ) );
	same( 'old: not one of all', array( 'user1', 'Ben' ), $F::waiting() );
	login_as( 1 );
	same( 'old: other names than the ones on the page', array( false, false, array() ), array( $F::know_all( array( 'user1', 'Ben', 'evil' ) )['ok'], $F::know_all( array() )['ok'], GuardNgin_Watch::approved() ) );
	$r = $F::know_all( array( 'user1', 'Ben' ) );
	$e = GuardNgin_Events::all( 0, 1 )[0];
	same( 'old: one click', array( true, array( 'user1', 'ben' ), array( 'evil' ), 'info', 'user1, Ben' ), array( $r['ok'], GuardNgin_Watch::approved(), $F::strangers(), $e['status'], $e['data']['login'] ) );
	news();
	unset( $GLOBALS['people'][8] );
	login_as( 0 );
	list( $i, $news ) = round_of_night();
	same( 'old: done', array( 'ok', array( 'security-admins info' ) ), array( $i['status'], $news ) );
	list( $i, $news ) = round_of_night();
	same( 'old: and it stays', array( 'ok', array() ), array( $i['status'], $news ) );
	login_as( 1 );
	$log = $F::log();
	same( 'old: version 1.2.1 cannot undo several names, so the line says so to it', array( null, array( 'user1', 'Ben' ) ), array( end( $log )['old'], end( $log )['new']['login'] ) );
	same( 'old: undo takes back what one click did', array( true, array() ), array( $F::undo( end( $log )['key'] )['ok'], GuardNgin_Settings::get( 'approved_admins' ) ) );

	// One by one, for a name that is in the list already.
	old_site( array( 1 => 'user1', 2 => 'ben', 3 => 'carl' ), array( 'user1', 'ben', 'carl' ) );
	round_of_night();
	login_as( 1 );
	same( 'old: "I know this person" for a name in the list', array( true, array( 'ben' ) ), array( $F::know( 'ben' )['ok'], GuardNgin_Watch::approved() ) );
	same( 'old: by somebody who waits too is no alarm', array( true, 'info' ), array( $F::know( 'carl' )['ok'], GuardNgin_Events::all( 0, 1 )[0]['status'] ) );
	same( 'old: the list has every name once', array( 'user1', 'ben', 'carl' ), GuardNgin_Settings::get( 'approved_admins' ) );

	// Before the first night, and by a stranger.
	old_site( array( 1 => 'anna', 5 => 'user5' ), array( 'anna' ) );
	same( 'old: before the first look', array( 'anna' ), $F::waiting() );
	login_as( 5 );
	same( 'old: a stranger confirms', array( true, 'urgent' ), array( $F::know_all( array( 'anna' ) )['ok'], GuardNgin_Events::all( 0, 1 )[0]['status'] ) );
	$GLOBALS['stub_user'] = array( 'id' => 5, 'caps' => array() );
	same( 'old: needs the right', false, $F::know( 'user5' )['ok'] );

	// A picture that was deleted: then a name in the list proves nothing, and there is no button for all.
	old_site( array( 1 => 'anna', 2 => 'ben' ), array( 'anna', 'ben' ) );
	round_of_night();
	person( 8, 'evil' );
	$GLOBALS['options']['guardngin_settings']['approved_admins'][] = 'evil';
	unset( $GLOBALS['options'][ GuardNgin_Watch::OPTION ], $GLOBALS['options'][ GuardNgin_Watch::NOTES ], $GLOBALS['options'][ GuardNgin_Runner::RESULTS ] );
	same( 'old: picture deleted, before the night', array(), $F::waiting() );
	round_of_night();
	same( 'old: picture deleted, after it', array( array(), array( 'anna', 'ben', 'evil' ) ), array( $F::waiting(), $F::strangers() ) );
	same( 'old: picture deleted, buttons', array( 0, 3 ), array( substr_count( GuardNgin_Admin::card( 'security' ), 'knowall' ), substr_count( GuardNgin_Admin::card( 'security' ), 'data-do="know"' ) ) );
	// The same after a picture that somebody has changed.
	old_site( array( 1 => 'anna' ), array( 'anna' ) );
	round_of_night();
	$GLOBALS['options'][ GuardNgin_Watch::OPTION ]['sig'] = 'x';
	same( 'old: picture changed', array( array(), array() ), array( $F::waiting(), round_of_night() ? $F::waiting() : 0 ) );
	// A new website: nobody was known before.
	old_site( array( 1 => 'anna', 2 => 'ben' ), array() );
	list( $i, $news ) = round_of_night();
	same( 'new website', array( 'Administrators: 2, not confirmed yet', array( 'watch-confirm todo' ), 0, 2 ), array( $i['title'], $news, substr_count( GuardNgin_Admin::card( 'security' ), 'knowall' ), substr_count( GuardNgin_Admin::card( 'security' ), 'data-do="know"' ) ) );
} );

group( 'join: "This is known"', static function () {
	$F    = 'GuardNgin_Fixes';
	$seen = static function () use ( $F ) {
		return $F::seen( GuardNgin_Runner::results()['hacked']['items'][0] );
	};
	old_site( array( 1 => 'user1' ), array( 'user1' ) );
	confirm( 'user1' );
	round_of_night();
	put( WP_CONTENT_DIR . '/mu-plugins/new.php', '<?php echo 1;' );
	person( 8, 'evil' );
	$GLOBALS['options']['guardngin_settings']['approved_admins'][] = 'evil';
	$GLOBALS['options']['guardngin_settings']['approved_admins'][] = 'ghost';
	$i = round_of_night()[2];
	same( 'known: what is found', array( 'Changes made outside WordPress: 4', 1, 1 ), array( $i['title'], preg_match( '~click "This is known"~', $i['detail'] ), preg_match( '~confirmed in the part Security~', $i['detail'] ) ) );
	$card = GuardNgin_Admin::card( 'hacked' );
	same( 'known: buttons', array( 1, 1 ), array( substr_count( $card, 'data-do="known"' ), substr_count( $card, '>Take out of the list: ghost<' ) ) );
	login_as( 1 );
	same( 'known: something else than on the page', false, $F::accept_changes( md5( 'x' ) )['ok'] );
	same( 'known: done', array( true, 1, 'info' ), array( $F::accept_changes( $seen() )['ok'], GuardNgin_Watch::closable() ? 0 : 1, GuardNgin_Events::all( 0, 1 )[0]['status'] ) );
	$i = GuardNgin_Runner::results()['hacked']['items'][0];
	same( 'known: never an administrator', array( 'Changes made outside WordPress: 3', array( 'user1' ), array( 'evil' ) ), array( $i['title'], GuardNgin_Watch::approved(), $F::strangers() ) );
	same( 'known: no button when nothing is left for it', array( 0, false ), array( substr_count( GuardNgin_Admin::card( 'hacked' ), 'data-do="known"' ), $F::accept_changes( $seen() )['ok'] ) );
	same( 'known: a name without an account goes out', array( true, array( 'user1', 'evil' ), array() ), array( $F::drop_names()['ok'], GuardNgin_Settings::get( 'approved_admins' ), $F::droppable() ) );
	same( 'known: only once', false, $F::drop_names()['ok'] );
	same( 'known: the person is confirmed in Security, and the point is closed at once', array( true, 'ok' ), array( $F::know( 'evil' )['ok'], GuardNgin_Runner::results()['hacked']['items'][0]['status'] ) );
	same( 'known: also in the night', 'ok', round_of_night()[2]['status'] );
	$GLOBALS['stub_user'] = array( 'id' => 3, 'caps' => array() );
	same( 'known: needs the right', array( false, false ), array( $F::accept_changes( $seen() )['ok'], $F::drop_names()['ok'] ) );
	// By a person that nobody knows.
	put( WP_CONTENT_DIR . '/mu-plugins/new.php', '<?php echo 2;' );
	login_as( 0 );
	round_of_night();
	login_as( 5 );
	same( 'known: by a stranger', array( true, 'urgent' ), array( $F::accept_changes( $seen() )['ok'], GuardNgin_Events::all( 0, 1 )[0]['status'] ) );
	login_as( 0 );
} );

/** What the attacker can do: change the options in the database, without the hooks of WordPress. */
function in_database( $name, $do ) {
	$do( $GLOBALS['options'][ $name ] );
}

/** Buttons of a card: how many of this kind. */
function buttons( $card, $do ) {
	return substr_count( GuardNgin_Admin::card( $card ), 'data-do="' . $do . '"' );
}

group( 'join: the picture was changed, and one click does not end that', static function () {
	$F     = 'GuardNgin_Fixes';
	$W     = 'GuardNgin_Watch';
	$click = static function () use ( $F ) {
		return $F::accept_changes( $F::seen( GuardNgin_Runner::results()['hacked']['items'][0] ) )['ok'];
	};
	old_site( array( 1 => 'anna', 2 => 'ben' ), array( 'anna', 'ben' ) );
	confirm( 'anna', 'ben' );
	round_of_night();
	round_of_night();
	// Four changes, and the picture so that nobody sees them.
	in_database( $W::OPTION, static function ( &$all ) {
		$all['parts']['settings']['home'] = 'evil.example.org';
	} );
	$GLOBALS['people'][1]->user_pass         = 'hash of evil';
	$GLOBALS['people'][1]->user_email        = 'evil@example.org';
	$GLOBALS['options']['home']              = 'https://evil.example.org';
	$GLOBALS['options']['active_plugins']    = array( 'one/one.php' );
	list( $i, $news, $h ) = round_of_night();
	same( 'alarm: urgent on both', array( 'hacked-changed urgent', 'security-admins urgent', 'watch-confirm todo', 'watch-picture urgent' ), $news );
	same( 'alarm: security asks for everybody', array( 'ask', 'Confirm every administrator again: 2', false ), array( $i['status'], $i['title'], ! empty( $i['calm'] ) ) );
	same( 'alarm: what to look at, in words', array( 1, 1, 1, 1, 0 ), array( substr_count( $h['detail'], 'site address' ), substr_count( $h['detail'], 'administration email' ), substr_count( $h['detail'], 'security plugin' ), substr_count( $h['detail'], 'new password' ), substr_count( $h['detail'], 'This is known' ) ) );
	same( 'alarm: buttons', array( 0, 0, 0, 2, 0 ), array( buttons( 'hacked', 'known' ), buttons( 'hacked', 'ignore' ), buttons( 'security', 'knowall' ), buttons( 'security', 'know' ), buttons( 'security', 'ignore' ) ) );
	login_as( 1 );
	$W::known();
	same( 'alarm: "This is known" does nothing', array( false, true, 'ask' ), array( $click(), $W::alarm(), $W::open() ? 'ask' : 'ok' ) );
	same( 'alarm: also not for all at once', false, $F::know_all( array( 'anna', 'ben' ) )['ok'] );
	// With another change that this click may close.
	put( WP_CONTENT_DIR . '/mu-plugins/new.php', '<?php echo 1;' );
	login_as( 0 );
	news();
	$h = round_of_night()[2];
	same( 'alarm: with another change', array( 'Changes made outside WordPress: 2', 1, 1 ), array( $h['title'], substr_count( $h['detail'], 'Are the others all right?' ), buttons( 'hacked', 'known' ) ) );
	login_as( 1 );
	same( 'alarm: the click closes the other one only', array( true, true, 'Changes made outside WordPress: 1' ), array( $click(), $W::alarm(), GuardNgin_Runner::results()['hacked']['items'][0]['title'] ) );
	// Ignored, by a click of an older page or in the database.
	GuardNgin_Settings::save( array( 'ignored' => array( 'hacked-changed', 'security-admins' ) ) );
	same( 'alarm: nobody can ignore it', array( 'hacked-changed', 'security-admins' ), sorted( array_keys( GuardNgin_Runner::problems( GuardNgin_Runner::results() ) ) ) );
	// One of two is not enough.
	same( 'alarm: the first confirmation is urgent in History', array( true, 'urgent' ), array( $F::know( 'ben' )['ok'], GuardNgin_Events::all( 0, 1 )[0]['status'] ) );
	login_as( 0 );
	round_of_night();
	same( 'alarm: one of two', array( true, array( 'ben' ), array( 'anna' ) ), array( $W::alarm(), $W::approved(), $F::strangers() ) );
	// The attacker writes his own picture now, with nothing open. The next click must not look at it.
	in_database( $W::OPTION, static function ( &$all ) {
		$all['open'] = array();
	} );
	login_as( 1 );
	$F::know( 'anna' );
	same( 'alarm: a forged picture is not believed after a click', 'ask', GuardNgin_Runner::results()['hacked']['items'][0]['status'] );
	login_as( 0 );
	round_of_night();
	same( 'alarm: and the ones from before the new alarm do not count', array( true, array( 'anna' ) ), array( $W::alarm(), $W::approved() ) );
	confirm( 'ben' );
	news();
	$GLOBALS['options']['guardngin_events'] = array();
	list( $i, $ids, $h ) = night_keeps_events();
	same( 'alarm: over when everybody is confirmed', array( false, 'ok', 'ok' ), array( $W::alarm(), $i['status'], $h['status'] ) );
	$e = array_values( wp_list_filter( GuardNgin_Events::all(), array( 'id' => 'watch-again' ) ) );
	same( 'alarm: History keeps what nobody compared', array( 1, 'todo', 0, 'site address evil.example.org', 1, 1 ), array( count( $e ), $e[0]['status'], preg_match( '~evil|anna~', $e[0]['title'] ), $e[0]['data']['what'][0], substr_count( GuardNgin_Events::more( $e[0] ), 'security plugin off' ), substr_count( GuardNgin_Events::more( $e[0] ), 'passwords of anna, ben' ) ) );
	news();
	same( 'alarm: quiet after that', array( array(), 'ok' ), array( round_of_night()[1], $W::open() ? 'ask' : 'ok' ) );
} );

group( 'join: only the notes were changed', static function () {
	$F = 'GuardNgin_Fixes';
	$W = 'GuardNgin_Watch';
	foreach ( array( 'changed', 'deleted' ) as $how ) {
		old_site( array( 1 => 'anna' ), array( 'anna' ) );
		confirm( 'anna' );
		round_of_night();
		round_of_night();
		if ( 'deleted' === $how ) {
			unset( $GLOBALS['options'][ $W::NOTES ] );
		} else {
			$GLOBALS['options'][ $W::NOTES ]['sig'] = 'x';
		}
		$GLOBALS['options']['home'] = 'https://evil.example.org';
		same( "notes $how: nobody counts as known, before the night", array( true, array() ), array( $W::alarm(), $W::approved() ) );
		list( $i, $news, $h ) = round_of_night();
		same( "notes $how: urgent, and the picture is still good for the rest", array( array( 'hacked-changed urgent', 'security-admins urgent', 'watch-address urgent', 'watch-confirm todo', 'watch-picture urgent' ), 'Confirm every administrator again: 1' ), array( $news, $i['title'] ) );
		same( "notes $how: nothing was lost, so nothing is claimed", 0, substr_count( $h['detail'], 'cannot say what else' ) );
		same( "notes $how: there is a button", array( 1, 0 ), array( buttons( 'security', 'know' ), buttons( 'security', 'knowall' ) ) );
		login_as( 1 );
		same( "notes $how: the person can be confirmed", true, $F::know( 'anna' )['ok'] );
		login_as( 0 );
		news();
		$h = round_of_night()[2];
		same( "notes $how: only the address is left", array( false, 'Changes made outside WordPress: 1', 1 ), array( $W::alarm(), $h['title'], substr_count( $h['detail'], 'site address (' ) ) );
	}
} );

group( 'join: a name of the old list and a new account', static function () {
	$F     = 'GuardNgin_Fixes';
	$both  = array( 'security-admins urgent', 'watch-admin-new urgent' );
	$found = static function ( $news ) use ( $both ) {
		return array_values( array_intersect( $news, $both ) );
	};
	// ben left long ago, his name is still in the list.
	old_site( array( 1 => 'anna' ), array( 'anna', 'ben' ) );
	same( 'name: before the first look, only the one with an account', array( 'anna' ), $F::waiting() );
	round_of_night();
	same( 'name: after it', array( 'anna' ), $F::waiting() );
	person( 7, 'ben' );
	list( $i, $news ) = round_of_night();
	same( 'name: urgent on both', array( $both, 'Unknown administrators: 1', false ), array( $found( $news ), $i['title'], ! empty( $i['calm'] ) ) );
	same( 'name: not one of all', array( array( 'anna' ), array( 'anna', 'ben' ) ), array( $F::waiting(), $F::strangers() ) );
	same( 'name: and it stays', 'Unknown administrators: 1', round_of_night()[0]['title'] );
	// The same when it came between two looks and the card is opened before the night.
	old_site( array( 1 => 'anna' ), array( 'anna', 'ben' ) );
	round_of_night();
	person( 7, 'ben' );
	same( 'name: before the night', array( 'anna' ), $F::waiting() );
	// ben had an account at the first look, and now another one has his name.
	old_site( array( 1 => 'anna', 2 => 'ben' ), array( 'anna', 'ben' ) );
	round_of_night();
	unset( $GLOBALS['people'][2] );
	person( 7, 'ben' );
	list( $i, $news ) = round_of_night();
	same( 'name: another account', array( $both, 'Unknown administrators: 1', array( 'anna' ) ), array( $found( $news ), $i['title'], $F::waiting() ) );
	// A person has confirmed the name when it had an account, or none.
	old_site( array( 1 => 'anna' ), array( 'anna', 'ben' ) );
	confirm( 'anna', 'ben' );
	round_of_night();
	person( 7, 'ben' );
	list( $i, $news ) = round_of_night();
	same( 'name: confirmed long ago, new account', array( $both, 'Unknown administrators: 1' ), array( $found( $news ), $i['title'] ) );
	login_as( 1 );
	same( 'name: a person says that it is all right', array( true, array(), 'ok' ), array( $F::know( 'ben' )['ok'], $F::strangers(), GuardNgin_Runner::results()['hacked']['items'][0]['status'] ) );
	login_as( 0 );
	same( 'name: also in the night', array( 'ok', 'ok' ), array( round_of_night()[0]['status'], GuardNgin_Runner::results()['hacked']['items'][0]['status'] ) );
	// Before the first look an account came through WordPress: it is not from before.
	old_site( array( 1 => 'anna' ), array( 'anna', 'ben' ) );
	make_admin( 7, 'ben' );
	same( 'name: new before the first look', array( array( 'watch-admin-new urgent' ), array( 'anna' ) ), array( news(), $F::waiting() ) );
	list( $i, $news ) = round_of_night();
	same( 'name: also after it', array( array( 'security-admins urgent' ), array( 'anna' ) ), array( $found( $news ), $F::waiting() ) );
	// The answer "none" is no answer.
	$i = GuardNgin_Check_Security::judge_admins( array(), array(), array() )[0];
	same( 'name: administrators that cannot be read are not known', 'ask', $i['status'] );
} );

group( 'join: the first step failed', static function () {
	$F = 'GuardNgin_Fixes';
	old_site( array( 1 => 'anna', 2 => 'ben' ), array( 'anna', 'ben', 'ghost' ) );
	$job = new GuardNgin_Job();
	GuardNgin_Check_Hacked::uploads( $job );
	same( 'step: the names still wait', array( 'anna', 'ben' ), $F::waiting() );
	list( $i, $news ) = round_of_night();
	same( 'step: as on any other website', array( 'Confirm the administrators once more: 2', array( 'watch-confirm todo' ), array( 'anna', 'ben' ), 1 ), array( $i['title'], $news, $F::waiting(), buttons( 'security', 'knowall' ) ) );
	// The step works, but the administrators could not be read.
	old_site( array( 1 => 'anna' ), array( 'anna', 'ben' ) );
	$now           = GuardNgin_Watch::look();
	$now['admins'] = null;
	$r             = GuardNgin_Watch::compare( $now );
	same( 'step: without the administrators the list says nothing yet', array( true, array( 'anna' ) ), array( in_array( 'approved', $r['unread'], true ), $F::waiting() ) );
	round_of_night();
	same( 'step: the next one is the first look', array( 'anna' ), $F::waiting() );
} );

group( 'join: other ways in the database', static function () {
	$F = 'GuardNgin_Fixes';
	$W = 'GuardNgin_Watch';
	// Our own old picture, put back.
	old_site( array( 1 => 'anna', 2 => 'ben' ), array( 'anna', 'ben' ) );
	confirm( 'anna', 'ben' );
	round_of_night();
	$old = $GLOBALS['options'];
	login_as( 1 );
	save_known( array( 'anna' ) );
	login_as( 0 );
	round_of_night();
	same( 'old copy: ben is out', array( 'ben' ), $F::strangers() );
	$GLOBALS['options'][ $W::OPTION ] = $old[ $W::OPTION ];
	$GLOBALS['options'][ $W::NOTES ]  = $old[ $W::NOTES ];
	in_database( 'guardngin_settings', static function ( &$all ) {
		$all['approved_admins'][] = 'ben';
	} );
	same( 'old copy: nobody is known', array( true, array() ), array( $W::alarm(), $W::approved() ) );
	list( , $news, $h ) = round_of_night();
	same( 'old copy: an alarm', array( 1, 1 ), array( substr_count( implode( ' ', $news ), 'watch-picture urgent' ), substr_count( $h['detail'], 'an old state of the website was put back' ) ) );

	// Taken back today, and the name put into the list again before the night.
	old_site( array( 1 => 'anna', 2 => 'ben' ), array( 'anna', 'ben' ) );
	confirm( 'anna', 'ben' );
	round_of_night();
	login_as( 1 );
	save_known( array( 'anna' ) );
	login_as( 0 );
	in_database( 'guardngin_settings', static function ( &$all ) {
		$all['approved_admins'][] = 'ben';
	} );
	same( 'taken back: stays so', array( 'ben' ), $F::strangers() );
	round_of_night();
	same( 'taken back: also after the night', array( 'ben' ), $F::strangers() );

	// The ignore list.
	old_site( array( 1 => 'anna' ), array( 'anna' ) );
	confirm( 'anna' );
	round_of_night();
	round_of_night();
	login_as( 1 );
	GuardNgin_Settings::save( array( 'ignored' => array( 'updates-core' ) ) );
	login_as( 0 );
	same( 'ignored: by a person is no news', array(), round_of_night()[1] );
	in_database( 'guardngin_settings', static function ( &$all ) {
		$all['ignored'][] = 'hacked-code';
	} );
	list( , $news, $h ) = round_of_night();
	same( 'ignored: in the database', array( array( 'hacked-changed urgent', 'watch-ignored todo' ), 1, 1 ), array( $news, substr_count( $h['detail'], 'hacked-code' ), buttons( 'hacked', 'known' ) ) );

	// An administrator of the network has a button too.
	old_site( array( 1 => 'anna', 5 => 'nina' ), array( 'anna' ) );
	$GLOBALS['stub_multisite'] = array( 1, 2 );
	$GLOBALS['people'][5]->roles = array( 'subscriber' );
	$GLOBALS['supers']           = array( 5 );
	same( 'network: its administrators are in the list', array( 'anna', 'nina' ), $F::strangers() );
	confirm( 'anna' );
	login_as( 1 );
	$F::know( 'nina' );
	login_as( 0 );
	daily();
	daily();
	$GLOBALS['options'][ $W::OPTION ]['sig'] = 'x';
	daily();
	confirm( 'anna' );
	daily();
	same( 'network: the alarm waits for them', array( true, array( 'nina' ) ), array( $W::alarm(), $F::strangers() ) );
	login_as( 1 );
	same( 'network: and can end', true, $F::know( 'nina' )['ok'] );
	login_as( 0 );
	daily();
	same( 'network: it does', false, $W::alarm() );
	// No administrator of the main site any more, but still one of the network.
	$GLOBALS['people'][5]->roles = array( 'administrator' );
	do_action( 'added_user_meta', 9, 5, 'wp_capabilities', array( 'administrator' => true ) );
	do_action( 'update_user_meta', 9, 5, 'wp_capabilities', array( 'subscriber' => true ) );
	$GLOBALS['people'][5]->roles = array( 'subscriber' );
	do_action( 'updated_user_meta', 9, 5, 'wp_capabilities', array( 'subscriber' => true ) );
	same( 'network: another role on the main site changes nothing', array(), $F::strangers() );
	$GLOBALS['stub_multisite'] = array();
	$GLOBALS['supers']         = array();
} );

group( 'join: between the update and the first night', static function () {
	$F     = 'GuardNgin_Fixes';
	$both  = array( 'security-admins urgent', 'watch-admin-new urgent' );
	$found = static function ( $news ) use ( $both ) {
		return array_values( array_intersect( $news, $both ) );
	};
	$login = static function ( $id, $hash ) {
		// WordPress saves the password again at a login, before anybody is logged in.
		$old                                  = clone $GLOBALS['people'][ $id ];
		$GLOBALS['people'][ $id ]->user_pass  = $hash;
		$GLOBALS['doing']                     = 'authenticate';
		do_action( 'wp_set_password', 'x', $id, $old );
		$GLOBALS['doing'] = '';
	};
	$calm = static function ( $i ) {
		return array( $i['title'], ! empty( $i['calm'] ) );
	};
	// A known administrator logs in, changes the password, then the email.
	old_site( array( 1 => 'anna', 2 => 'ben' ), array( 'anna', 'ben' ) );
	$login( 1, 'hash newer' );
	login_as( 2 );
	$old                                   = clone $GLOBALS['people'][2];
	$GLOBALS['people'][2]->user_pass       = 'hash of b2';
	$GLOBALS['people'][2]->user_email      = 'b2@example.com';
	do_action( 'profile_update', 2, $old );
	login_as( 0 );
	same( 'between: known ones wait, whatever they changed', array( 'anna', 'ben' ), $F::waiting() );
	news();
	list( $i, $news ) = round_of_night();
	same( 'between: not urgent', array( array( 'Confirm the administrators once more: 2', true ), array( 'watch-confirm todo' ) ), array( $calm( $i ), $news ) );

	// One that became administrator meanwhile, and logs in after that.
	old_site( array( 1 => 'anna' ), array( 'anna', 'ben' ) );
	make_admin( 7, 'ben' );
	$login( 7, 'hash newer' );
	same( 'between: a new one waits for nobody', array( 'anna' ), $F::waiting() );
	list( $i ) = round_of_night();
	same( 'between: a new one is unknown', array( 'Unknown administrators: 1', false ), $calm( $i ) );
	// The role was taken away, and comes back in the database.
	old_site( array( 1 => 'anna', 7 => 'ben' ), array( 'anna', 'ben' ) );
	do_action( 'deleted_user', 7 );
	$login( 7, 'hash newer' );
	list( $i ) = round_of_night();
	same( 'between: the role comes back past WordPress', array( 'Unknown administrators: 1', false ), $calm( $i ) );
	// The same between any two nights, with and without a login after it.
	foreach ( array( 'login', 'no login' ) as $how ) {
		old_site( array( 1 => 'anna', 7 => 'ben' ), array( 'anna', 'ben' ) );
		confirm( 'anna', 'ben' );
		round_of_night();
		round_of_night();
		do_action( 'deleted_user', 7 );
		'login' === $how && $login( 7, 'hash newer' );
		list( $i, $news ) = round_of_night();
		same( "between: also later, $how", array( array( 'Unknown administrators: 1', false ), $both ), array( $calm( $i ), $found( $news ) ) );
	}
	// A new account from the database with a confirmed name, and a login.
	old_site( array( 1 => 'anna' ), array( 'anna', 'ben' ) );
	confirm( 'anna', 'ben' );
	round_of_night();
	person( 7, 'ben' );
	$login( 7, 'hash newer' );
	list( $i, $news ) = round_of_night();
	same( 'between: a login explains no new account', array( array( 'Unknown administrators: 1', false ), $both ), array( $calm( $i ), $found( $news ) ) );
} );

group( 'join: the update itself takes the first look', static function () {
	$F     = 'GuardNgin_Fixes';
	$S     = 'GuardNgin_Schedule';
	$W     = 'GuardNgin_Watch';
	$start = static function ( $ignored = array(), $busy = false ) use ( $S ) {
		old_site( array( 1 => 'anna', 2 => 'ben' ), array( 'anna', 'ben', 'carl' ) );
		$GLOBALS['cron']                                     = array();
		$GLOBALS['stub_admin']                               = true;
		$GLOBALS['options']['guardngin_settings']['ignored'] = $ignored;
		$GLOBALS['options'][ GuardNgin_Runner::RESULTS ]     = array( 'security' => array( 'time' => 7, 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( 'security-admins', 'ok', 'All administrators are known: 2' ) + array( 'step' => 'users' ) ) ) );
		$GLOBALS['options'][ $S::VERSION ]                   = '1.1.9';
		$lock                                                = $busy ? GuardNgin_Lock::take() : '';
		$S::upgrade();
		GuardNgin_Lock::give( $lock );
	};
	$start();
	$i = GuardNgin_Runner::results()['security']['items'][0];
	same( 'update: the dashboard says it at once', array( 'Confirm the administrators once more: 2', true, 1 ), array( $i['title'], ! empty( $i['calm'] ), buttons( 'security', 'knowall' ) ) );
	same( 'update: one line in History, not urgent', array( 'watch-confirm todo' ), array_values( preg_grep( '~updates-itself|solved~', news(), PREG_GREP_INVERT ) ) );
	// An account of the old list that comes in the database after that, and logs in.
	person( 9, 'carl' );
	$old = clone $GLOBALS['people'][9];
	$GLOBALS['people'][9]->user_pass = 'hash newer';
	$GLOBALS['doing']                = 'authenticate';
	do_action( 'wp_set_password', 'x', 9, $old );
	$GLOBALS['doing'] = '';
	list( $i, $news ) = round_of_night();
	same( 'update: a new account from the database is urgent on both', array( 'Unknown administrators: 1', array( 'security-admins urgent', 'watch-admin-new urgent' ), array( 'anna', 'ben' ) ), array( $i['title'], array_values( array_intersect( $news, array( 'security-admins urgent', 'watch-admin-new urgent' ) ) ), $F::waiting() ) );

	// Somebody checks at this moment.
	$start( array(), true );
	same( 'update: no look while a check runs, but a round soon', array( false, true ), array( get_option( $W::OPTION ), $GLOBALS['cron'][ $S::HOOK ] <= time() + 10 * MINUTE_IN_SECONDS ) );
	// The next update looks at nothing.
	$start();
	same( 'update: a complete round soon, also when the look worked', array( true, true, 'weekly' ), array( is_array( get_option( $W::OPTION ) ), $GLOBALS['cron'][ $S::HOOK ] <= time() + 10 * MINUTE_IN_SECONDS, $S::kind() ) );
	$was = $GLOBALS['options'][ $W::OPTION ];
	$GLOBALS['options'][ $S::VERSION ] = '1.1.10';
	person( 9, 'evil' );
	$S::upgrade();
	same( 'update: only the first time', $was, $GLOBALS['options'][ $W::OPTION ] );

	// Points that were ignored and cannot be any more.
	same( 'ignored before: both lists are the same', GuardNgin_Settings::FIRM, GuardNgin_Runner::FIRM );
	$start( array( 'security-admins', 'hacked-changed', 'updates-core' ) );
	same( 'ignored before: out of the settings', array( 'updates-core' ), GuardNgin_Settings::get( 'ignored' ) );
	same( 'ignored before: the card says why it is back', 1, substr_count( GuardNgin_Admin::card( 'security' ), 'was ignored on this website' ) );
	login_as( 1 );
	$F::know_all( array( 'anna', 'ben' ) );
	login_as( 0 );
	GuardNgin_Runner::replace( 'security', GuardNgin_Tools::item( 'security-admins', 'ok', 'All administrators are known: 2' ) );
	same( 'ignored before: not when all is well', 0, substr_count( GuardNgin_Admin::card( 'security' ), 'was ignored on this website' ) );
	$start();
	same( 'ignored before: not on other websites', 0, substr_count( GuardNgin_Admin::card( 'security' ), 'was ignored on this website' ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'security-admins', 'updates-core' ) ) );
	same( 'ignored before: it cannot come back', array( 'updates-core' ), GuardNgin_Settings::get( 'ignored' ) );
} );

group( 'join: a login does not hide what was changed in the database', static function () {
	$night = static function ( $do, $old_wp = '' ) {
		old_site( array( 1 => 'anna' ), array( 'anna' ) );
		confirm( 'anna' );
		round_of_night();
		round_of_night();
		$do();
		$old                             = clone $GLOBALS['people'][1];
		$GLOBALS['people'][1]->user_pass = 'hash newer';
		$GLOBALS['doing']                = 'reset' === $old_wp ? '' : 'authenticate';
		$old_wp ? do_action( 'wp_set_password', 'x', 1 ) : do_action( 'wp_set_password', 'x', 1, $old );
		$GLOBALS['doing'] = '';
		news();
		return round_of_night()[1];
	};
	same( 'login: nothing was changed', array(), $night( static function () {} ) );
	same( 'login: another password in the database', array( 'hacked-changed urgent', 'watch-admin-password todo' ), $night( static function () {
		$GLOBALS['people'][1]->user_pass = 'hash of evil';
	} ) );
	same( 'login: another email in the database', array( 'hacked-changed urgent', 'watch-admin-email todo' ), $night( static function () {
		$GLOBALS['people'][1]->user_email = 'evil@example.org';
	} ) );
	// Before WordPress 6.7 the hook has no old data.
	$evil = static function () {
		$GLOBALS['people'][1]->user_pass  = 'hash of evil';
		$GLOBALS['people'][1]->user_email = 'evil@example.org';
	};
	same( 'login before 6.7: password and email in the database', array( 'hacked-changed urgent', 'watch-admin-email todo' ), $night( $evil, 'login' ) );
	same( 'login before 6.7: another password in the database', array( 'hacked-changed urgent', 'watch-admin-password todo' ), $night( static function () {
		$GLOBALS['people'][1]->user_pass = 'hash of evil';
	}, 'login' ) );
	same( 'reset before 6.7: another email in the database', array( 'hacked-changed urgent', 'watch-admin-email todo' ), $night( $evil, 'reset' ) );
	same( 'reset before 6.7: nothing else was changed, no alarm', array(), $night( static function () {}, 'reset' ) );
} );

group( 'join: History says what and who', static function () {
	$say = static function ( $type, $data ) {
		return GuardNgin_Events::more( array( 'type' => $type, 'data' => $data ) );
	};
	same( 'history: plugin', 'Akismet', $say( 'plugin', array( 'plugin' => 'akismet/akismet.php', 'name' => 'Akismet' ) ) );
	same( 'history: deleted plugin', 'akismet/akismet.php', $say( 'plugin', array( 'plugin' => 'akismet/akismet.php', 'name' => '' ) ) );
	same( 'history: email', 'anna, a***@example.com > b***@example.com', $say( 'user', array( 'login' => 'anna', 'user_id' => 1, 'from' => 'a***@example.com', 'to' => 'b***@example.com' ) ) );
	same( 'history: found', 'x.php, y.php', $say( 'file', array( 'found' => 'check', 'count' => 2, 'what' => array( 'x.php', 'y.php' ) ) ) );
	same( 'history: update', array( '', 'No licence' ), array( $say( 'update', array( 'from' => '1', 'to' => '2', 'name' => 'X' ) ), $say( 'update', array( 'why' => 'No licence', 'name' => 'X' ) ) ) );
	same( 'history: nothing more', array( '', '' ), array( $say( 'problem', array( 'module' => 'x' ) ), $say( 'plugin', array( 'too_long' => 3000 ) ) ) );
	$GLOBALS['options']['guardngin_events'] = array();
	GuardNgin_Events::add( 'user', 'watch-admin-new', 'urgent', 'New administrator', array( 'login' => '<b>evil', 'user_id' => 8 ) );
	ob_start();
	require GUARDNGIN_DIR . 'admin/tab-history.php';
	$html = ob_get_clean();
	same( 'history: on the page, escaped', array( 1, 0 ), array( substr_count( $html, '<span>&lt;b&gt;evil</span>' ), substr_count( $html, '<b>evil' ) ) );
} );

group( 'join: the new version is on the dashboard at once', static function () {
	$GLOBALS['cron']    = array();
	$GLOBALS['options'] = array( GuardNgin_Runner::RESULTS => array( 'updates' => array( 'time' => 7, 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( 'updates-itself', 'ok', 'GuardNgin 1.0.0' ) ) ) ) );
	GuardNgin_Updates::upgraded();
	$all = get_option( GuardNgin_Runner::RESULTS );
	same( 'version: at once', 'GuardNgin ' . GUARDNGIN_VERSION, $all['updates']['items'][0]['title'] );
	// The home page is not asked in the request of a person.
	$GLOBALS['options'][ GuardNgin_Updates::FAILED ] = array( 'time' => time(), 'version' => '99.0.0', 'why' => 'x', 'back' => 1 );
	$GLOBALS['asked']                                = array();
	GuardNgin_Updates::upgraded();
	same( 'version: nobody waits for the home page', array( array(), true ), array( $GLOBALS['asked'], isset( $GLOBALS['cron'][ GuardNgin_Updates::RESULT ] ) ) );
	same( 'version: every start of a new version does it', 1, substr_count( file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-schedule.php' ), 'GuardNgin_Updates::upgraded();' ) );
} );
$GLOBALS['wpdb'] = $GLOBALS['old_db'];

group( 'join: what GuardNgin keeps, and its timers', static function () {
	$gone  = file_get_contents( GUARDNGIN_DIR . 'uninstall.php' );
	$off   = strstr( strstr( file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-schedule.php' ), 'function deactivate(' ), 'private static function each_site', true );
	$names = array();
	$hooks = array();
	foreach ( glob( GUARDNGIN_DIR . '{includes,includes/checks}/*.php', GLOB_BRACE ) as $file ) {
		$text  = file_get_contents( $file );
		$class = preg_match( '~^class (\w+)~m', $text, $m ) ? $m[1] : '';
		preg_match_all( "~const (\w+)\s*= '(_?guardngin_\w+)';~", $text, $all, PREG_SET_ORDER );
		foreach ( $all as $one ) {
			$names[ $one[2] ] = true;
			if ( strpos( $text, 'add_action( self::' . $one[1] . ',' ) || 'GuardNgin_Clock' === $class && strpos( file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-schedule.php' ), 'add_action( GuardNgin_Clock::' . $one[1] . ',' ) ) {
				$hooks[ $one[2] ] = 'GuardNgin_Schedule' === $class ? 'self::' . $one[1] : $class . '::' . $one[1];
			}
		}
	}
	unset( $names['guardngin_test'], $names['guardngin_word'], $names['guardngin_is_'] ); // Fields of a form.
	unset( $names['guardngin_zoom'] ); // lane zoom: a word in the small script of a page.
	same( 'kept: found', array( true, 12 + 1 /* lane standard */ + 1 /* lane redirect: MOVE */ + 2 /* lane back: the timer, and the one of the fonts */ + 1 /* lane zoom: GONE */ + 1 /* lane 153: COMMENTS of the bar */ + 1 /* lane memory: MEMORY */ + 1 /* lane 155: DUE of GuardNgin_Output */ + 2 /* lane 170: the maintenance page, and the old logins */ ), array( count( $names ) > 25, count( $hooks ) ) );
	$left = array_filter( array_keys( $names ), static function ( $name ) use ( $gone ) {
		return ! strpos( $gone, "'$name'" ) && ! strpos( $gone, "'" . substr( $name, 10 ) . "'" );
	} );
	same( 'kept: all of it is deleted with the plugin', array(), array_values( $left ) );
	foreach ( $hooks as $name => $const ) {
		same( "timer $name: gone when GuardNgin is switched off, and when it is deleted", array( true, true ), array( false !== strpos( $off, "wp_clear_scheduled_hook( $const );" ), false !== strpos( strstr( $gone, 'puc_cron_check_updates', true ), "'$name'" ) ) );
	}
} );

group( 'join: old pictures, new keys and the round share one lock', static function () {
	$S                  = 'GuardNgin_Schedule';
	$N                  = GuardNgin_Pictures::NIGHT;
	$GLOBALS['wpdb']    = new Fake_Db();
	$GLOBALS['options'] = array( 'active_plugins' => array( 'wp-rocket/wp-rocket.php' ), $S::KEYS => 'old' );
	$GLOBALS['cron']    = array();
	$GLOBALS['steps']   = array();
	$lock               = GuardNgin_Lock::take();
	$S::new_keys();
	same( 'lock: while old pictures work, the new keys wait', array( array(), true ), array( $GLOBALS['steps'], isset( $GLOBALS['cron'][ $S::KEYS ] ) ) );
	same( 'lock: while the cache is cleared, old pictures come again later', true, GuardNgin_Pictures::old( time() + 45 ) );
	GuardNgin_Lock::give( $lock );
	$S::new_keys();
	same( 'lock: then the keys, which start no pictures', array( array( 'pages' ), false ), array( $GLOBALS['steps'], isset( $GLOBALS['cron'][ $N ] ) ) );
	// The round of the night has nothing left: the pictures are next.
	$S::part();
	same( 'lock: the round is over, the old pictures have the night', array( true, false ), array( isset( $GLOBALS['cron'][ $N ] ), isset( $GLOBALS['cron'][ $S::PART ] ) ) );
	same( 'lock: and it is free', true, (bool) GuardNgin_Lock::take() );
} );

group( 'join: the rule for WebP starts the count of the old pictures', static function () {
	$GLOBALS['wpdb']    = new Fake_Db();
	$GLOBALS['options'] = array( GuardNgin_Runner::RESULTS => array( 'pictures' => array( 'time' => time(), 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( 'pictures-rule', 'fix', 'x', '', 'webp-rule' ) + array( 'step' => 'uploads' ) ) ) ) );
	same( 'count: looked at again after the fix, not a day later', array( 'pictures:uploads', 'pictures:progress' ), GuardNgin_Fixes::next() );
} );

/**
 * The classes of GuardNgin that a file uses, although guardngin.php does not load them with every request.
 *
 * @param string $file   Path.
 * @param array  $loaded Small names of the classes that are always there.
 * @return array "part.function: class". In a function that loads the checks itself only what stands before that.
 */
function late_classes( $file, $loaded ) {
	$part  = preg_replace( '~^class-guardngin-|\.php$~', '', basename( $file ) );
	$all   = array_values( array_filter( token_get_all( file_get_contents( $file ) ), static function ( $t ) {
		return ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
	} ) );
	$word  = static function ( $n ) use ( $all ) {
		return isset( $all[ $n ] ) ? ( is_array( $all[ $n ] ) ? $all[ $n ][1] : $all[ $n ] ) : '';
	};
	$in    = '';
	$found = array();
	$loads = array();
	foreach ( $all as $n => $t ) {
		if ( is_array( $t ) && T_FUNCTION === $t[0] && '(' !== $word( $n + 1 ) ) {
			$in = $word( $n + 1 );
		} elseif ( in_array( $word( $n ), array( 'guardngin_load_checks', 'require_once', 'load', 'installer' ), true ) ) {
			$loads[ $in ] = 1;
		} elseif ( '::' === $word( $n + 1 ) && 0 === strpos( $word( $n ), 'GuardNgin_' ) && ! in_array( strtolower( $word( $n ) ), $loaded, true ) && empty( $loads[ $in ] ) ) {
			$found[ $in ][ $word( $n ) ] = "$part.$in: " . $word( $n );
		}
	}
	return $found ? array_values( array_merge( ...array_values( array_map( 'array_values', $found ) ) ) ) : array();
}

group( 'join: a plain request has every class that it uses', static function () {
	// All tests together load every file, so a class that is missing on a real website is not missing here.
	file_put_contents( ABSPATH . 'late.php', '<?php class A { function a() { GuardNgin_Quiet::log(); GuardNgin_Tools::item(); GuardNgin_Tools::ago(); } function b() { guardngin_load_checks(); GuardNgin_Tools::item(); } function c() { GuardNgin_Lock::take(); guardngin_load_checks(); GuardNgin_Job::more(); } }' );
	same( 'late: finds a class that comes later', array( 'late.a: GuardNgin_Tools', 'late.c: GuardNgin_Lock' ), late_classes( ABSPATH . 'late.php', array( 'guardngin_quiet' ) ) );
	unlink( ABSPATH . 'late.php' );
	$main = file_get_contents( GUARDNGIN_DIR . 'guardngin.php' );
	preg_match_all( "~^require_once GUARDNGIN_DIR \\. 'includes/class-guardngin-([a-z-]+)\\.php';~m", $main, $m );
	$loaded = array_map( static function ( $f ) {
		return 'guardngin_' . str_replace( '-', '_', $f );
	}, $m[1] );
	$is     = array();
	foreach ( $m[1] as $f ) {
		$is = array_merge( $is, late_classes( GUARDNGIN_DIR . "includes/class-guardngin-$f.php", $loaded ) );
	}
	$may = array(
		'The timer of the pictures loads the checks before it begins'          => 'pictures.is_full: Old_Pictures|pictures.look_again: Job|pictures.look_again: Lock|pictures.look_again: Runner|pictures.look_again: Site|pictures.look_again: Results|pictures.mend: Site|pictures.too_big: Tools|pictures.work: Old_Pictures',
		'A check, a fix, or finish(), which loads the checks'                  => 'rules.add: Parents|rules.ask: Tools|rules.missed: Parents|rules.remember: Site|rules.stuck: Site|rules.timed_alone: Job|rules.timed: Lock|rules.undo: Lock|rules.try_php: Parents|rules.try_webp: Parents',
		'The jobs of the timer load the checks before, and without them it asks nothing' => 'schedule.is_busy_time: Pictures_Now',
		'The round and switching off load the checks before'                   => 'schedule.go: Job|schedule.go: Lock|schedule.go: Runner|schedule.go: Steps|schedule.go: Stops|schedule.leave: Headers|schedule.leave: Htaccess|schedule.leave: Https|schedule.leave: Includes|schedule.leave: Logs',
		'The jobs of the timer load the checks, then ask may(), and follow() comes after it' => 'schedule.call: Lock|schedule.call: Steps|schedule.chain: Lock|schedule.due: Cache_Swap|schedule.due: Security_Swap|schedule.feels: Tools|schedule.may: Lock|schedule.is_changing: Steps|schedule.is_changing: Standard|schedule.seconds: Lock|schedule.timer_is_busy: Lock',
		// lane memory
		'Switching off and a round load the checks before, and only a fix asks for a round or ends its rest' => 'schedule.go: Memory|schedule.leave: Memory|schedule.leave: Values|schedule.leave: Ini_Rule|schedule.rested: Runner|schedule.rested: Results|schedule.round_soon: Lock|schedule.round_soon: Results',
		// lane redirect
		'GuardNgin_Redirects::load() comes right before it'                    => 'redirects.seen: Redirect_Care',
		'Only a fix comes here'                                                => 'rules.try_https: Https|rules.where: Tools',
		'Only the dashboard asks for it, and that has loaded the checks'       => 'schedule.to_come: Runner|schedule.is_late: Runner|schedule.late: Runner|schedule.late: Tools', // And lane at-once.
		'Only while a step is running: without one there is nothing to tell'   => 'sight.answer: Tools|sight.closed: Tools|sight.item: Tools',
		// lane 153
		'The check of the settings, or timer(), which loads the checks'        => 'bar.save: Site|bar.needed: Comments',
		// lane 157
		'begin() has loaded everything before, and own() and open() ask whether the class is there' => 'way-home.own: Update|way-home.inside: Guard|way-home.left: Guard|way-home.begin: Window|way-home.before: Lock|way-home.before: Update|way-home.before: Update_Data|way-home.before: Window|way-home.unlock: Lock|way-home.after: Window|record.open: Update',
		'Only other changes ask for it, and they belong to the checks'         => 'way-home.is_updating: Lock', // join 160
		'The comparison. It belongs to a round, or to an approval on the page' => 'watch.by_cache: Tools|watch.do_compare: Tools|watch.sums: Check_Security',
		// lane loader
		'The comparison too, and the check of the loader files'                => 'watch.sums: Loader|watch.written_by: Loader|watch.written_by: Tools|watch.owner_of: Loader|watch.is_left: Tools',
		// lane 155
		'Only GuardNgin_Breaks asks for it, and that comes with the fixes'     => 'schedule.round_soon: Lock|schedule.round_soon: Results',
		// lane quiet-wait
		'The round and the timers of these changes load the checks before' => 'schedule.is_held: Lock|schedule.is_held: Results|schedule.change: Standard|schedule.change: Security_Swap|schedule.change: Cache_Swap|schedule.last_look: Lock|schedule.last_look: Results|schedule.is_slowly: Standard|schedule.slowly: Lock|schedule.slowly: Pace|schedule.slowly: Plugin_List|schedule.post: Lock|schedule.wake: Standard',
		// join holes
		'Only a deletion asks for it, and that works with the lock'            => 'schedule.chain_on: Lock',
		'Only GuardNgin_Goes::after_check() asks for it, and that belongs to the checks' => 'schedule.is_at_work: Lock|schedule.is_at_work: Results',
		'There are roles to compare only when look() has loaded it'            => 'watch.do_compare: Strong',
		// lane maintenance
		'Only the comparison, and the page for updates itself, come here'      => 'watch.loader_sum: Maintenance',
		// lane lost
		'A step of the errors, and the checks are loaded before it'            => 'sent-form.sent_forms: Ignored',
		// lane slow
		'Only a check and a fix ask the server about a rule, and the jobs of the timer load the checks' => 'rules.ask: Pace|rules.least: Pace|rules.stops_php: Pace|rules.where: Pace|schedule.call: Pace|schedule.feels: Pace|rules.timed_alone: Pace|schedule.nap: Pace|schedule.nap: Job|schedule.go: Pace',
		'It asks first whether the class is there'                             => 'output.fresh: Once',
		// lane look156
		'Only a check and a fix, or its Undo, look at the folders below uploads' => 'rules.wants_below: Below|rules.open_folders: Below|rules.file_answer: Pace|rules.timed_alone: Below|rules.try_php: Pace|rules.try_php: Below|rules.find_way: Below|rules.close_own: Below|rules.close_own: Tools|rules.undo_alone: Below|rules.undo_alone: Tools',
	);
	$may = explode( '|', str_replace( ': ', ': GuardNgin_', implode( '|', $may ) ) );
	same( 'late: a class that a plain request does not have', array(), array_values( array_diff( $is, $may ) ) );
	same( 'late: stands in the list, but nobody uses it', array(), array_values( array_diff( $may, $is ) ) );
	// And the checks bring all others: every class file is loaded by one of the lists, or by the pages in the administration.
	$lists = $main;
	foreach ( array( 'includes/class-guardngin-cache-swap.php', 'includes/class-guardngin-year.php', /* join 160 */ 'includes/class-guardngin-redirects.php' /* lane redirect */, 'includes/class-guardngin-goes-page.php' /* lane sitemap-page */, 'includes/class-guardngin-standard-rocket.php' /* lane back */, 'includes/class-guardngin-fixes.php', 'includes/class-guardngin-output-fix.php' /* lane zoom */, 'includes/class-guardngin-runner.php', 'includes/class-guardngin-update.php' /* refactor */, 'includes/class-guardngin-https.php', 'includes/checks/files.php', 'includes/checks/php.php' /* lane 155 */, 'includes/checks/updates.php', 'includes/checks/speed.php', 'includes/class-guardngin-portal.php', 'includes/class-guardngin-clean.php', 'includes/class-guardngin-goes-backup.php' /* lane 156 */, 'includes/class-guardngin-old-pictures.php', 'admin/class-guardngin-ui.php', 'includes/class-guardngin-way-home.php' /* lane 157 */, /* 1.6.0 */ 'includes/class-guardngin-standard.php', 'includes/checks/law.php', 'includes/checks/security.php', 'includes/class-guardngin-stops.php' ) as $f ) {
		$lists .= file_get_contents( GUARDNGIN_DIR . $f );
	}
	// lane standard: GuardNgin_Standard::profile() loads the file of a plugin by its name.
	foreach ( array_keys( GuardNgin_Standard::PROFILES ) as $id ) {
		$lists .= "class-guardngin-standard-$id.php'";
	}
	$never = array();
	$late  = implode( "\n", array_map( 'file_get_contents', glob( GUARDNGIN_DIR . 'includes/{,checks/}*.php', GLOB_BRACE ) ) ); // lane 155
	foreach ( glob( GUARDNGIN_DIR . 'includes/class-guardngin-*.php' ) as $f ) {
		$name = substr( basename( $f, '.php' ), 16 );
		// class-guardngin-clean.php has a list of its own, without "clean-".
		$own  = 0 === strpos( $name, 'clean-' ) ? '|foreach \( array\([^)]*\'' . substr( $name, 6 ) . '\'[^)]*\) as \$guardngin_file \) \{\n\t*require_once __DIR__ \. \'/class-guardngin-clean-' : '';
		if ( false === strpos( $late, "GuardNgin_Quiet::load( '$name' )" ) && ! preg_match( '~class-guardngin-' . $name . '\.php\'|foreach \( array\([^)]*\'' . $name . '\'[^)]*\) as \$guardngin_(?:file|name)' . $own . '~', $lists ) ) {
			$never[] = $name;
		}
	}
	same( 'late: every file is loaded somewhere', array(), $never );
} );

// lane score: GuardNgin goes on with the settings of a plugin in later requests, and no check has run there.
group( 'join: a request that goes on with the standard settings has every class', static function () {
	$main = file_get_contents( GUARDNGIN_DIR . 'guardngin.php' );
	preg_match_all( "~^require_once GUARDNGIN_DIR \. '(includes/class-guardngin-[a-z-]+\.php)';~m", $main, $light );
	preg_match( '~^function guardngin_load_checks\(\) \{.*?^\}~ms', $main, $load );
	$dir = sys_get_temp_dir() . '/guardngin-goes-on-' . getmypid();
	mkdir( "$dir/site/wp-content/uploads", 0777, true );
	file_put_contents( "$dir/stubs.php", str_replace( 'function guardngin_load_checks() {}', $load[0], file_get_contents( __DIR__ . '/stubs.php' ) ) );
	$is   = array();
	$late = array();
	// Each one in a PHP of its own: another plugin of the standard must not bring what this one needs.
	foreach ( array_keys( GuardNgin_Standard::PROFILES ) as $id ) {
		file_put_contents(
			"$dir/child.php",
			'<?php foreach ( array( "GUARDNGIN_DIR" => ' . var_export( GUARDNGIN_DIR, true ) . ', "ABSPATH" => ' . var_export( "$dir/site/", true ) . ', "WP_CONTENT_DIR" => ' . var_export( "$dir/site/wp-content", true ) . ', "WP_PLUGIN_DIR" => ' . var_export( "$dir/site/wp-content/plugins", true ) . ', "GUARDNGIN_BASENAME" => "guardngin/guardngin.php", "GUARDNGIN_VERSION" => "9.0.0", "WPINC" => "wp-includes", "KB_IN_BYTES" => 1024, "MB_IN_BYTES" => 1048576, "GB_IN_BYTES" => 1073741824, "MINUTE_IN_SECONDS" => 60, "HOUR_IN_SECONDS" => 3600, "DAY_IN_SECONDS" => 86400, "WEEK_IN_SECONDS" => 604800 ) as $k => $v ) { defined( $k ) || define( $k, $v ); }
			ini_set( "log_errors", "0" );
			ini_set( "display_errors", "1" );
			require __DIR__ . "/stubs.php";
			foreach ( ' . var_export( $light[1], true ) . ' as $f ) { require_once GUARDNGIN_DIR . $f; }
			guardngin_load_checks();
			GuardNgin_Standard::profile( ' . var_export( $id, true ) . ' );
			echo "THERE ", implode( " ", preg_grep( "~^GuardNgin_~", get_declared_classes() ) );'
		);
		$out       = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( "$dir/child.php" ) . ' 2>&1' );
		$there     = explode( ' ', strtolower( (string) substr( strrchr( $out, "\n" ) ? strrchr( $out, "\n" ) : $out, 0 ) ) );
		$is[ $id ] = 0 === strpos( trim( $out ), 'THERE ' ) && in_array( 'guardngin_standard_' . $id, $there, true ) && ! in_array( 'guardngin_check_speed', $there, true );
		$late      = array_merge( $late, late_classes( GUARDNGIN_DIR . "includes/class-guardngin-standard-$id.php", $there ) );
	}
	same( 'goes on: control, each one is loaded, and no check is', array_fill_keys( array_keys( GuardNgin_Standard::PROFILES ), true ), $is );
	// Each of these comes to it only after first(), and that loads the class. lane security-switch: or out of GuardNgin_Security_Swap::step(), and that loads it too.
	$may = array( 'standard-firewall.second: GuardNgin_Check_Security', 'standard-firewall.strangers: GuardNgin_Check_Security', 'standard-firewall.before: GuardNgin_Check_Security', 'standard-firewall.with: GuardNgin_Check_Security' );
	same( 'goes on: a class that is not there', $may, $late );
	wipe( $dir );
} );

group( 'join: a plain request really does it', static function () {
	// A PHP of its own that loads only what guardngin.php loads, in the order of guardngin.php, with its real way to load the rest.
	$main = file_get_contents( GUARDNGIN_DIR . 'guardngin.php' );
	preg_match_all( "~^require_once GUARDNGIN_DIR \. '(includes/class-guardngin-[a-z-]+\.php)';~m", $main, $light );
	preg_match( '~^function guardngin_load_checks\(\) \{.*?^\}~ms', $main, $load );
	$stubs = file_get_contents( __DIR__ . '/stubs.php' );
	same( 'plain: the stub is replaced', array( true, 1 ), array( count( $light[1] ) > 8, substr_count( $stubs, 'function guardngin_load_checks() {}' ) ) );
	$dir = sys_get_temp_dir() . '/guardngin-plain-' . getmypid();
	mkdir( $dir );
	file_put_contents( "$dir/stubs.php", str_replace( 'function guardngin_load_checks() {}', $load[0], $stubs ) );
	$do = static function ( $options, $code ) use ( $dir, $light ) {
		is_dir( "$dir/site/wp-content/uploads" ) || mkdir( "$dir/site/wp-content/uploads", 0777, true ); // The stubs tidy up at the end.
		file_put_contents(
			"$dir/child.php",
			'<?php foreach ( array( "GUARDNGIN_DIR" => ' . var_export( GUARDNGIN_DIR, true ) . ', "ABSPATH" => ' . var_export( "$dir/site/", true ) . ', "WP_CONTENT_DIR" => ' . var_export( "$dir/site/wp-content", true ) . ', "WP_PLUGIN_DIR" => ' . var_export( "$dir/site/wp-content/plugins", true ) . ', "GUARDNGIN_BASENAME" => "guardngin/guardngin.php", "GUARDNGIN_VERSION" => "9.0.0", "WPINC" => "wp-includes", "KB_IN_BYTES" => 1024, "MB_IN_BYTES" => 1048576, "GB_IN_BYTES" => 1073741824, "MINUTE_IN_SECONDS" => 60, "HOUR_IN_SECONDS" => 3600, "DAY_IN_SECONDS" => 86400, "WEEK_IN_SECONDS" => 604800 ) as $k => $v ) { defined( $k ) || define( $k, $v ); }
			ini_set( "log_errors", "0" );
			ini_set( "display_errors", "1" );
			require __DIR__ . "/stubs.php";
			foreach ( ' . var_export( $light[1], true ) . ' as $f ) { require_once GUARDNGIN_DIR . $f; }
			$GLOBALS["options"] = ' . var_export( $options, true ) . ';
			$before = (int) class_exists( "GuardNgin_Runner", false );
			' . $code . '
			echo "ALIVE ", $before, (int) class_exists( "GuardNgin_Runner", false );'
		);
		return substr( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( "$dir/child.php" ) . ' 2>&1' ), -400 );
	};
	$visit = 'GuardNgin_Rules::finish();';
	$old   = array( 'time' => 1, 'key' => 'x', 'files' => array() );
	same( 'plain: a visitor, and nothing is open', 'ALIVE 00', $do( array(), $visit ) );
	foreach ( array( 'htaccess', 'https', 'leftovers' ) as $what ) {
		same( "plain: a visitor finds $what open", 'ALIVE 01', $do( array( "guardngin_{$what}_open" => $old ), $visit ) );
	}
	foreach ( array( 'update' => 'GuardNgin_Schedule::new_version( "/tmp/x/guardngin/" );', 'timer' => 'GuardNgin_Schedule::finish_fix();' ) as $what => $code ) {
		same( "plain: $what", 'ALIVE 01', $do( array( 'guardngin_steps' => array( 'fix' => 'hide-php', 'sum' => 'x', 'last' => time(), 'busy' => false, 'open' => '', 'steps' => array() ) ), $code ) );
	}
	// lane backup: a change in many requests goes on where no check has run.
	foreach ( array( 'GuardNgin_Backup_Space::first();', 'GuardNgin_Backup_Space::lack();', 'GuardNgin_Backup_Space::look();', 'GuardNgin_Backup_Old::size();', 'GuardNgin_Standard::profile( "updraft" ); GuardNgin_Standard_Updraft::settings(); GuardNgin_Standard_Updraft::buttons(); GuardNgin_Standard_Updraft::point();' ) as $code ) {
		same( "plain: $code", 'ALIVE 01', $do( array( 'updraft_backup_history' => array() ), 'if ( ! function_exists( "_get_cron_array" ) ) { function _get_cron_array() { return array(); } } guardngin_load_checks(); GuardNgin_Backup_Space::$run = static function () {}; ' . $code ) );
	}
	$dry = 'if ( ! function_exists( "_get_cron_array" ) ) { function _get_cron_array() { return array(); } }
	guardngin_load_checks(); GuardNgin_Standard::profile( "updraft" );
	GuardNgin_Backup_Space::$free = 100000;
	GuardNgin_Backup_Space::$run  = static function () { return \'{"data":{"megabyte_limit":"10240","megabytes_used":"900"}}\'; };
	require_once GUARDNGIN_DIR . "includes/class-guardngin-cli.php";
	$was = json_encode( $GLOBALS["options"] );
	( new GuardNgin_CLI() )->backup( array(), array( "dry-run" => true ) );
	$t = json_decode( WP_CLI::$out, true ); echo $t["from"], " ", $t["space"], " ", $t["used"], " ", $t["fit"], " ";
	echo json_encode( $GLOBALS["options"] ) === $was ? "SAME " : json_encode( $GLOBALS["options"] );';
	$old = array( 'updraft_backup_history' => array(), 'updraft_interval' => 'weekly', 'updraft_interval_database' => 'weekly', 'guardngin_backup_space' => array( 'time' => time(), 'from' => 'cpanel', 'asked' => time(), 'quota' => 5000, 'used' => 800, 'rest' => 800, 'set' => 1, 'fits' => 8, 'plans' => array( 'updraft_interval' => 'monthly', 'updraft_interval_database' => 'monthly' ) ) );
	same( 'plain: wp guardngin backup --dry-run asks now, and writes nothing', 'cpanel 10240 900 4 SAME ALIVE 01', $do( $old, $dry ) );
	// lane law: PHP follows the early firewall only after minutes. So its way back is in such a request too, or GuardNgin is switched off there.
	$aios = 'class AIOWPSecurity_Utility_Firewall {
		public static function get_bootstrap_path() { return ABSPATH . "aios-bootstrap.php"; }
		public static function get_muplugin_path() { return WP_CONTENT_DIR . "/mu-plugins/aios-firewall-loader.php"; }
		public static function get_muplugin_file() { return new self(); }
		public function get_contents() { return "x"; }
	}
	file_put_contents( ABSPATH . "aios-bootstrap.php", "<?php // Another text." );
	file_put_contents( ABSPATH . ".user.ini", "x=1\n# Begin AIOWPSEC Firewall\nauto_prepend_file=\'" . ABSPATH . "aios-bootstrap.php\'\n# End AIOWPSEC Firewall\n" );
	guardngin_load_checks(); GuardNgin_Standard::profile( "firewall" );
	GuardNgin_Standard_Firewall::write( array( "early" => "" ) );
	echo strpos( file_get_contents( ABSPATH . ".user.ini" ), "auto_prepend_file" ) ? "STILL THERE " : "GONE ";';
	same( 'plain: the early firewall is taken back', 'GONE ALIVE 01', $do( array(), $aios ) );

	wipe( $dir );
} );

// lane law: the tests of forms with reCAPTCHA wait for a later version. A merge must not bring a part of them back.
group( 'join: nothing of the tests for reCAPTCHA is here', static function () {
	$files = array( 'guardngin.php', 'uninstall.php', 'readme.txt', 'README.md', 'QA-CHECKLIST.md' );
	foreach ( array( 'includes', 'admin', 'assets' ) as $dir ) {
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( GUARDNGIN_DIR . $dir, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$files[] = substr( $file->getPathname(), strlen( GUARDNGIN_DIR ) );
		}
	}
	$found = array();
	$known = 0;
	foreach ( $files as $file ) {
		$text   = file_get_contents( GUARDNGIN_DIR . $file );
		$known += substr_count( $text, 'forms-other-robots' ); // It is in the check and in the words: so the search does read them.
		if ( preg_match_all( '~GuardNgin_Captcha|class-guardngin-captcha|guardngin_(?:captcha|knock)|forms-captcha|siteverify~i', $file . "\n" . $text, $m ) ) {
			$found[ $file ] = array_values( array_unique( $m[0] ) );
		}
	}
	same( 'no class, option, secret, point or question to Google', array( true, array() ), array( $known > 1, $found ) );
} );

// An update puts other files under a PHP that works, and WordPress takes a failed one back. What is in memory stays from the version before.
group( 'join: this version and 1.7.4 in one request, both ways', static function () {
	$dir = sys_get_temp_dir() . '/guardngin-mixed-' . getmypid();
	mkdir( "$dir/old", 0777, true );
	exec( 'git -C ' . escapeshellarg( GUARDNGIN_DIR ) . ' archive v1.7.4 guardngin.php includes admin 2>/dev/null | tar x -C ' . escapeshellarg( "$dir/old" ) . ' 2>/dev/null' );
	if ( ! is_file( "$dir/old/guardngin.php" ) ) {
		echo "SKIPPED this version and 1.7.4 in one request: git does not have v1.7.4 here\n";
		wipe( $dir );
		return;
	}
	mkdir( "$dir/new" );
	exec( 'cp -R ' . escapeshellarg( GUARDNGIN_DIR . 'includes' ) . ' ' . escapeshellarg( GUARDNGIN_DIR . 'admin' ) . ' ' . escapeshellarg( GUARDNGIN_DIR . 'guardngin.php' ) . ' ' . escapeshellarg( "$dir/new" ) );
	// What other files ask the classes that came with 1.7.3. The three files out of which most of it came load them in their first lines.
	$names = array();
	foreach ( array_merge( glob( GUARDNGIN_DIR . '{includes,includes/checks,admin}/*.php', GLOB_BRACE ) ) as $f ) {
		if ( ! preg_match( '~/class-guardngin-(?:runner|fixes|schedule)\.php$~', $f ) ) {
			preg_match_all( '~GuardNgin_(?:Site|Results|Fix_Log|Clock|Backup_Known|Errors_Known)::\$?\w+~', file_get_contents( $f ), $m );
			$names = array_merge( $names, $m[0] );
		}
	}
	$names = array_values( array_unique( $names ) );
	same( 'mixed: control, there are such names', true, count( $names ) > 30 );
	file_put_contents(
		"$dir/child.php",
		'<?php
		$dir = __DIR__ . "/live";
		rename( __DIR__ . "/" . $argv[1], $dir );
		foreach ( array( "GUARDNGIN_DIR" => "$dir/", "ABSPATH" => __DIR__ . "/site/", "WP_CONTENT_DIR" => __DIR__ . "/site/wp-content", "WP_PLUGIN_DIR" => __DIR__ . "/site/wp-content/plugins", "WPMU_PLUGIN_DIR" => __DIR__ . "/site/wp-content/mu-plugins", "WPINC" => "wp-includes", "GUARDNGIN_VERSION" => "9.0.0", "GUARDNGIN_URL" => "http://www.example.com/", "GUARDNGIN_BASENAME" => "guardngin/guardngin.php", "MINUTE_IN_SECONDS" => 60, "HOUR_IN_SECONDS" => 3600, "DAY_IN_SECONDS" => 86400, "WEEK_IN_SECONDS" => 604800, "KB_IN_BYTES" => 1024, "MB_IN_BYTES" => 1048576, "GB_IN_BYTES" => 1073741824 ) as $k => $v ) { define( $k, $v ); }
		mkdir( WP_CONTENT_DIR . "/uploads", 0777, true );
		ini_set( "log_errors", "0" );
		$main = file_get_contents( "$dir/guardngin.php" );
		preg_match( "~^spl_autoload_register\( static function.*?^\} \);~ms", $main, $auto );
		preg_match( "~^function guardngin_load_checks\(\) \{.*?^\}~ms", $main, $load );
		file_put_contents( __DIR__ . "/stubs.php", str_replace( "function guardngin_load_checks() {}", $load[0], file_get_contents( ' . var_export( __DIR__ . '/stubs.php', true ) . ' ) ) );
		require __DIR__ . "/stubs.php";
		defined( "ARRAY_A" ) || define( "ARRAY_A", "ARRAY_A" );
		if ( ! function_exists( "get_bloginfo" ) ) { function get_bloginfo() { return "6.8"; } }
		if ( ! function_exists( "get_plugins" ) ) { function get_plugins() { return array(); } }
		if ( ! function_exists( "wp_get_themes" ) ) { function wp_get_themes() { return array(); } }
		eval( $auto[0] );
		preg_match_all( "~^require_once GUARDNGIN_DIR \. .(includes/[a-z/-]+\.php).;~m", $main, $light );
		foreach ( $light[1] as $f ) { require_once GUARDNGIN_DIR . $f; }
		file_put_contents( ABSPATH . ".htaccess", "# WordPress\n" );
		GuardNgin_Htaccess::stuck(); // The rule in uploads, or a change that was killed, brings this class along before the update.
		rename( $dir, __DIR__ . "/" . $argv[1] );
		rename( __DIR__ . "/" . $argv[2], $dir );
		clearstatcache();
		$bad = array();
		$try = static function ( $name, $do ) use ( &$bad ) { ob_start(); try { $do(); } catch ( Throwable $e ) { $bad[] = "$name: " . $e->getMessage(); } ob_end_clean(); };
		$try( "a rule", static function () { GuardNgin_Rules::remember( "php", 1 ); } );
		$try( "pictures", static function () { GuardNgin_Pictures::mend(); } );
		$try( "blocked", static function () { $why = GuardNgin_Rules::blocked(); if ( "" !== $why ) { throw new Exception( "stopped before the last question: $why" ); } } );
		$try( "again", static function () { GuardNgin_Again::mark(); } );
		$try( "at work", static function () { GuardNgin_Schedule::is_at_work(); } );
		$try( "checks", "guardngin_load_checks" );
		foreach ( array( "GuardNgin_Headers", "GuardNgin_Https" ) as $c ) {
			$try( $c, static function () use ( $c, &$bad ) {
				$m = new ReflectionMethod( $c, "blocked" );
				PHP_VERSION_ID < 80100 && $m->setAccessible( true );
				$why = $m->invoke( null );
				"" === $why || $bad[] = "$c did not get to the end: $why"; // Without that this proves nothing.
			} );
		}
		if ( method_exists( "GuardNgin_Runner", "upkeep" ) ) {
			$m = new ReflectionMethod( "GuardNgin_Runner", "upkeep" );
			PHP_VERSION_ID < 80100 && $m->setAccessible( true );
			preg_match_all( "~case \x27([a-z_]+\.[a-z_]+)\x27:~", file_get_contents( $m->getFileName() ), $all );
			$all[1] || $bad[] = "no upkeep to try";
			foreach ( $all[1] as $what ) {
				$try( "upkeep $what", static function () use ( $m, $what ) { $m->invoke( null, $what, new GuardNgin_Job() ); } );
			}
		}
		$try( "log", static function () { GuardNgin_Fixes::log(); GuardNgin_Fixes::off( "x" ); } );
		$try( "round", static function () { GuardNgin_Schedule::start(); } );
		foreach ( ' . var_export( $names, true ) . ' as $n ) {
			list( $c, $m ) = explode( "::", $n );
			( "$" === $m[0] ? class_exists( $c ) && array_key_exists( substr( $m, 1 ), get_class_vars( $c ) ) : is_callable( array( $c, $m ) ) || ( class_exists( $c ) && defined( $n ) ) ) || $bad[] = "$n is not there";
		}
		echo "END ", json_encode( $bad );
		rename( $dir, __DIR__ . "/" . $argv[2] );'
	);
	foreach ( array( 'new old' => 'mixed: this version in memory, the files of 1.7.4', 'old new' => 'mixed: 1.7.4 in memory, the files of this version' ) as $way => $what ) {
		$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=0 ' . escapeshellarg( "$dir/child.php" ) . " $way 2>/dev/null" );
		same( $what, 'END []', substr( (string) strstr( $out, 'END ' ), 0, 600 ) );
		exec( 'rm -rf ' . escapeshellarg( "$dir/site" ) );
	}
	wipe( $dir );
} );
