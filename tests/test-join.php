<?php
/**
 * Tests: the parts of 1.3 together. A website that comes from an older version, buttons, History, the new version on the
 * dashboard. Needs test-watch.php before it.
 *
 * @package GuardNgin
 */

/** The people of test-watch.php, also for the question who is administrator. */
class Join_Db extends Watch_Db {
	public function get_col( $q ) {
		$sql = is_array( $q ) ? $q[0] : $q;
		return false === strpos( $sql, 'SELECT u.user_login' ) ? parent::get_col( $q ) : array_values( array_column( array_filter( $GLOBALS['people'], static function ( $u ) {
			return in_array( 'administrator', $u->roles, true );
		} ), 'user_login' ) );
	}
}

/**
 * A website with a list of known administrators from version 1.1 or 1.2, never compared before.
 *
 * @param array $people Administrators: number => login.
 * @param array $list   Known ones.
 */
function old_site( $people, $list ) {
	watched_site();
	$GLOBALS['wpdb'] = new Join_Db();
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
function night() {
	$logins = array_column( $GLOBALS['people'], 'user_login' );
	$all    = array(
		'security' => array( GuardNgin_Check_Security::judge_admins( $logins, $logins, GuardNgin_Watch::approved(), GuardNgin_Watch::waiting(), array( 'evil' => '2026-12-30 10:00:00' ) )[0] ),
		'hacked'   => array( daily() ),
	);
	foreach ( $all as $id => $items ) {
		$GLOBALS['options'][ GuardNgin_Runner::RESULTS ][ $id ] = array( 'time' => time(), 'seconds' => 1, 'items' => $items );
	}
	GuardNgin_Runner::finish( 'daily' );
	$news = news();
	sort( $news );
	return array( $all['security'][0], $news, $all['hacked'][0] );
}

group( 'join: a website from an older version', static function () {
	$F = 'GuardNgin_Fixes';
	old_site( array( 1 => 'user1', 2 => 'Ben' ), array( 'user1', 'ben' ) );
	list( $i, $news ) = night();
	same( 'old: one thing to do, not urgent', array( 'ask', 'Confirm the administrators once more: 2', array( 'watch-confirm todo' ) ), array( $i['status'], $i['title'], $news ) );
	same( 'old: the names wait', array( array( 'user1', 'Ben' ), array( 'user1', 'Ben' ) ), array( $F::waiting(), $F::strangers() ) );
	same( 'old: the next night is quiet', array(), night()[1] );
	$card = GuardNgin_Admin::card( 'security' );
	same( 'old: one button for all, and one for each', array( 1, 2, 1 ), array( substr_count( $card, 'data-do="knowall"' ), substr_count( $card, 'data-do="know"' ), substr_count( $card, 'I know all of these: user1, Ben' ) ) );

	// A new one meanwhile is urgent, and is not in the button.
	make_admin( 8, 'evil' );
	same( 'old: a new one by a hook', array( 'watch-admin-new urgent' ), news() );
	list( $i, $news ) = night();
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
	list( $i, $news ) = night();
	same( 'old: done', array( 'ok', array( 'security-admins info' ) ), array( $i['status'], $news ) );
	list( $i, $news ) = night();
	same( 'old: and it stays', array( 'ok', array() ), array( $i['status'], $news ) );
	login_as( 1 );
	$log = $F::log();
	same( 'old: undo takes back what one click did', array( true, array() ), array( $F::undo( end( $log )['key'] )['ok'], GuardNgin_Settings::get( 'approved_admins' ) ) );

	// One by one, for a name that is in the list already.
	old_site( array( 1 => 'user1', 2 => 'ben', 3 => 'carl' ), array( 'user1', 'ben', 'carl' ) );
	night();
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
	night();
	person( 8, 'evil' );
	$GLOBALS['options']['guardngin_settings']['approved_admins'][] = 'evil';
	unset( $GLOBALS['options'][ GuardNgin_Watch::OPTION ], $GLOBALS['options'][ GuardNgin_Watch::NOTES ], $GLOBALS['options'][ GuardNgin_Runner::RESULTS ] );
	same( 'old: picture deleted, before the night', array(), $F::waiting() );
	night();
	same( 'old: picture deleted, after it', array( array(), array( 'anna', 'ben', 'evil' ) ), array( $F::waiting(), $F::strangers() ) );
	same( 'old: picture deleted, buttons', array( 0, 3 ), array( substr_count( GuardNgin_Admin::card( 'security' ), 'knowall' ), substr_count( GuardNgin_Admin::card( 'security' ), 'data-do="know"' ) ) );
	// The same after a picture that somebody has changed.
	old_site( array( 1 => 'anna' ), array( 'anna' ) );
	night();
	$GLOBALS['options'][ GuardNgin_Watch::OPTION ]['sig'] = 'x';
	same( 'old: picture changed', array( array(), array() ), array( $F::waiting(), night() ? $F::waiting() : 0 ) );
	// A new website: nobody was known before.
	old_site( array( 1 => 'anna', 2 => 'ben' ), array() );
	list( $i, $news ) = night();
	same( 'new website', array( 'Administrators: 2, not confirmed yet', array( 'watch-confirm todo' ), 0, 2 ), array( $i['title'], $news, substr_count( GuardNgin_Admin::card( 'security' ), 'knowall' ), substr_count( GuardNgin_Admin::card( 'security' ), 'data-do="know"' ) ) );
} );

group( 'join: "This is known"', static function () {
	$F    = 'GuardNgin_Fixes';
	$seen = static function () use ( $F ) {
		return $F::seen( GuardNgin_Runner::results()['hacked']['items'][0] );
	};
	old_site( array( 1 => 'user1' ), array( 'user1' ) );
	confirm( 'user1' );
	night();
	put( WP_CONTENT_DIR . '/mu-plugins/new.php', '<?php echo 1;' );
	person( 8, 'evil' );
	$GLOBALS['options']['guardngin_settings']['approved_admins'][] = 'evil';
	$GLOBALS['options']['guardngin_settings']['approved_admins'][] = 'ghost';
	$i = night()[2];
	same( 'known: what is found', array( 'Changes that nobody made in WordPress: 4', 1, 1 ), array( $i['title'], preg_match( '~click "This is known"~', $i['detail'] ), preg_match( '~confirmed in Security~', $i['detail'] ) ) );
	$card = GuardNgin_Admin::card( 'hacked' );
	same( 'known: buttons', array( 1, 1 ), array( substr_count( $card, 'data-do="known"' ), substr_count( $card, '>Take out of the list: ghost<' ) ) );
	login_as( 1 );
	same( 'known: something else than on the page', false, $F::accept_changes( md5( 'x' ) )['ok'] );
	same( 'known: done', array( true, 1, 'info' ), array( $F::accept_changes( $seen() )['ok'], GuardNgin_Watch::closable() ? 0 : 1, GuardNgin_Events::all( 0, 1 )[0]['status'] ) );
	$i = GuardNgin_Runner::results()['hacked']['items'][0];
	same( 'known: never an administrator', array( 'Changes that nobody made in WordPress: 3', array( 'user1' ), array( 'evil' ) ), array( $i['title'], GuardNgin_Watch::approved(), $F::strangers() ) );
	same( 'known: no button when nothing is left for it', array( 0, false ), array( substr_count( GuardNgin_Admin::card( 'hacked' ), 'data-do="known"' ), $F::accept_changes( $seen() )['ok'] ) );
	same( 'known: a name without an account goes out', array( true, array( 'user1', 'evil' ), array() ), array( $F::drop_names()['ok'], GuardNgin_Settings::get( 'approved_admins' ), $F::droppable() ) );
	same( 'known: only once', false, $F::drop_names()['ok'] );
	same( 'known: the person is confirmed in Security, and the point is closed at once', array( true, 'ok' ), array( $F::know( 'evil' )['ok'], GuardNgin_Runner::results()['hacked']['items'][0]['status'] ) );
	same( 'known: also in the night', 'ok', night()[2]['status'] );
	$GLOBALS['stub_user'] = array( 'id' => 3, 'caps' => array() );
	same( 'known: needs the right', array( false, false ), array( $F::accept_changes( $seen() )['ok'], $F::drop_names()['ok'] ) );
	// By a person that nobody knows.
	put( WP_CONTENT_DIR . '/mu-plugins/new.php', '<?php echo 2;' );
	login_as( 0 );
	night();
	login_as( 5 );
	same( 'known: by a stranger', array( true, 'urgent' ), array( $F::accept_changes( $seen() )['ok'], GuardNgin_Events::all( 0, 1 )[0]['status'] ) );
	login_as( 0 );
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
	same( 'history: on the page, escaped', 1, substr_count( ob_get_clean(), 'New administrator: &lt;b&gt;evil' ) );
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
