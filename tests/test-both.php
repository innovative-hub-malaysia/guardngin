<?php
/**
 * Tests: what deletes plugins by itself, and what closes known holes by itself, on the same website. One backup for both, never both at
 * once, and a plugin that goes anyway is not updated first. Join of lane 156 and lane 157.
 *
 * With real plugins it is tried by hand, see QA-CHECKLIST.md.
 *
 * @package GuardNgin
 */

defined( 'GOES_OFF' ) || require __DIR__ . '/test-goes.php'; // First: its stubs are the better ones.
defined( 'CLOSING_CF7' ) || require __DIR__ . '/test-closing.php';
if ( ! class_exists( 'UpdraftPlus_Backup_History', false ) ) {
	/** UpdraftPlus is loaded. */
	class UpdraftPlus_Backup_History {
		public static function get_history() {
			return get_option( 'updraft_backup_history', array() );
		}
		public static function save_history( $all ) {
			update_option( 'updraft_backup_history', $all );
		}
	}
}

/**
 * The website of closing_site(), and GuardNgin knows this plugin as one that goes by itself.
 *
 * @param array $more What is different in the note about it.
 * @param array $args For closing_site().
 */
function both_site( $more = array(), ...$args ) {
	closing_site( ...$args );
	$GLOBALS['stub_multisite'] = false;
	$GLOBALS['options'][ GuardNgin_Goes::WATCH ] = array(
		'units' => array( 'plugin-contact-form-7' => $more + array( 'slug' => 'plugin-contact-form-7', 'kind' => 'plugin', 'what' => 'manager', 'dirs' => array( 'contact-form-7' ), 'files' => array( CLOSING_CF7 ), 'name' => 'Contact Form 7', 'version' => '6.2.4', 'on' => true, 'since' => time() - 3 * DAY_IN_SECONDS, 'last' => time(), 'folder' => '', 'due' => time() - HOUR_IN_SECONDS ) ),
		'bad'   => array(),
		'from'  => 1,
		'wait'  => false,
	);
	closing_again();
}

/** The point of the hole. */
function both_hole() {
	GuardNgin_Update_Points::forget();
	return closing_points()['updates-hole-plugin-contact-form-7-6-2-5'];
}

/** A job of the part that deletes. */
function both_job( $more = array() ) {
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ] = array( 'c1234567' => $more + array( 'slug' => 'plugin-old-slider', 'name' => 'Old Slider', 'state' => 'run', 'made' => time() - 60, 'auto' => true, 'things' => array(), 'whole' => array( 'slug' => 'plugin-old-slider', 'kind' => 'plugin', 'what' => 'off', 'dirs' => array( 'old-slider' ), 'files' => array( 'old-slider/old-slider.php' ), 'on' => false ) ) );
}

$both_before = array( $GLOBALS['wpdb'], isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : null, isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null );

group( 'both: what goes by itself is not updated first', static function () {
	both_site();
	same( 'goes: the update waits', array( 'wait', '6.2.5' ), closing_row() );
	same( 'goes: and it is not the next one of this night', null, GuardNgin_Update_Plan::next() );
	$i = both_hole();
	same( 'goes: a notice without a button, and without a day that is not its own', array( 'info', 'team', false, false ), array( $i['status'], $i['who'], isset( $i['update'] ), isset( $i['soon'] ) ) );
	same( 'goes: it says why, and nobody is sent to the updates', 'GuardNgin deletes this plugin by itself, so it does not update it first. Solved in version 6.2.5.', $i['detail'] );
	$w = GuardNgin_Words::look( 'updates-hole-plugin-contact-form-7-6-2-5', $i['title'], $i['detail'] );
	same( 'goes: in plain words', array( 'Contact Form 7 has a known hole, and GuardNgin deletes it', 'Nothing to do.' ), array( $w['text'], $w['steps'][0]['text'] ) );

	// Its deletion is at work. One that never ends does not hide the hole.
	$job = static function ( $hours ) {
		both_site( array( 'due' => time() - 2 * DAY_IN_SECONDS ) );
		both_job( array( 'slug' => 'plugin-contact-form-7', 'made' => time() - $hours * HOUR_IN_SECONDS ) );
		$is = array( GuardNgin_Goes::soon( CLOSING_CF7 ), GuardNgin_Goes::soon( CLOSING_CF7, 3 ), closing_row()[0] );
		unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] );
		return $is;
	};
	same( 'goes: it is being deleted now', array( true, true, 'wait' ), $job( 1 ) );
	same( 'goes: for 25 hours, so the hole is closed first', array( false, false, 'auto' ), $job( 25 ) );

	both_site( array( 'due' => time() - 25 * HOUR_IN_SECONDS ) );
	same( 'goes: its deletion waits for more than a day, so the update goes first', array( 'auto', '6.2.5' ), closing_row() );
	same( 'goes: and the point says tonight', array( 'info', true ), array( both_hole()['status'], 0 === strpos( both_hole()['detail'], 'GuardNgin updates it to 6.2.5 tonight.' ) ) );

	// Somebody switched it off an hour ago: it goes after 24 hours, in the night after that.
	both_site( array( 'what' => 'off', 'on' => false, 'due' => 0, 'since' => time() - HOUR_IN_SECONDS ) );
	$GLOBALS['options']['active_plugins'] = array();
	$next = GuardNgin_Schedule::next( time() + 23 * HOUR_IN_SECONDS ) <= time() + DAY_IN_SECONDS;
	same( 'goes: the 24 hours of a plugin that somebody touched hold no update back', array( $next ? 'wait' : 'auto', '6.2.5' ), closing_row() );
	both_site( array( 'what' => 'off', 'on' => false ) );
	same( 'goes: somebody switched it on again, so it is updated', 'auto', closing_row()[0] );
	both_site( array( 'what' => 'off', 'on' => false, 'since' => 0, 'due' => 0 ) );
	$GLOBALS['options']['active_plugins'] = array();
	same( 'goes: GuardNgin has not looked at it, so nobody knows', 'auto', closing_row()[0] );

	both_site();
	$GLOBALS['options'][ GuardNgin_Goes::KEEP ] = array( 'plugin-contact-form-7' => time() );
	same( 'goes: a person keeps it, so it is updated', 'auto', closing_row()[0] );
	both_site( array( 'folder' => 'there are files of a person in it' ) );
	same( 'goes: it cannot go, so it is updated', 'auto', closing_row()[0] );
	both_site();
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array( 'clean-plugin-contact-form-7' => array( 'why' => 'undone', 'time' => time(), 'message' => '', 'until' => 0 ) );
	same( 'goes: somebody brought it back, so it is updated', 'auto', closing_row()[0] );

	// No version closes the hole.
	$all = array( array( null, null, null, null, '1' ) );
	both_site( array( 'due' => time() - 2 * DAY_IN_SECONDS ), array( '6.2.4', '6.2.7' ), $all );
	$one = static function () {
		GuardNgin_Update_Points::forget();
		return array_values( array_filter( closing_points(), static function ( $i ) {
			return 0 === strpos( $i['id'], 'updates-hole-' );
		} ) )[0];
	};
	same( 'goes: no good version, so nothing is better than to delete it', array( 'info', 'team', 0 ), array( $one()['status'], $one()['who'], strpos( $one()['detail'], 'GuardNgin deletes this plugin by itself' ) ) );
	both_site( array( 'due' => time() - 4 * DAY_IN_SECONDS ), array( '6.2.4', '6.2.7' ), $all );
	same( 'goes: not in three days, so a person looks', array( 'ask', 'you' ), array( $one()['status'], $one()['who'] ) );
} );

group( 'both: Redirection and reSmush.it go the same day', static function () {
	// reSmush.it is switched on, like a file manager. Somebody switching it on again changes nothing: it goes.
	both_site( array( 'what' => 'own' ) );
	same( 'own: it goes, so it is not updated first', 'wait', closing_row()[0] );
	both_site( array( 'what' => 'own', 'on' => false ) );
	same( 'own: it was off and is on again', 'wait', closing_row()[0] );
	both_site( array( 'what' => 'own', 'due' => time() - 25 * HOUR_IN_SECONDS ) );
	same( 'own: it did not go for a day, so the hole is closed', 'auto', closing_row()[0] );
	both_site( array( 'slug' => GuardNgin_Goes_Own::SCHEMA, 'what' => 'own' ) );
	$GLOBALS['options'][ GuardNgin_Goes::WATCH ]['units'] = array( GuardNgin_Goes_Own::SCHEMA => reset( $GLOBALS['options'][ GuardNgin_Goes::WATCH ]['units'] ) );
	closing_again();
	same( 'own: Schema Pro stays when no SEO plugin does its work, so it is updated', 'auto', closing_row()[0] );

	$file = GuardNgin_Redirect_Move::PLUGIN;
	$soon = static function ( $is, $on = false, $unit = array() ) use ( $file ) {
		both_site();
		$GLOBALS['options']['active_plugins'] = $on ? array( $file ) : array();
		$GLOBALS['options'][ GuardNgin_Redirect_Move::STATE ] = $is + array( 'phase' => 'done', 'time' => time() - HOUR_IN_SECONDS, 'begun' => time() - 2 * HOUR_IN_SECONDS, 'proved' => 0 );
		$GLOBALS['options'][ GuardNgin_Goes::WATCH ]['units'] = $unit ? array( 'redirection' => $unit + array( 'slug' => 'redirection', 'kind' => 'plugin', 'what' => 'redirection', 'dirs' => array( 'redirection' ), 'files' => array( $file ), 'name' => 'Redirection', 'version' => '5.0', 'on' => false, 'since' => time() - HOUR_IN_SECONDS, 'last' => time(), 'folder' => '', 'due' => time() - 60 ) ) : array();
		$out = GuardNgin_Goes::soon( $file );
		unset( $GLOBALS['options'][ GuardNgin_Redirect_Move::STATE ], $GLOBALS['options'][ GuardNgin_Goes::WATCH ] );
		return $out;
	};
	$old = array( 'time' => time() - 25 * HOUR_IN_SECONDS );
	goes_put( WP_PLUGIN_DIR . '/' . $file, '<?php // Redirection.' );
	foreach ( array( 'copy', 'test', 'ready' ) as $phase ) {
		same( "redirection: its addresses are being tested ($phase), also when they take more than a day", array( true, false ), array( $soon( array( 'phase' => $phase ), true ), $soon( array( 'phase' => $phase, 'time' => time(), 'begun' => time() - 25 * HOUR_IN_SECONDS ), true ) ) );
	}
	same( 'redirection: taken over, the test after it is at work', array( true, false ), array( $soon( array() ), $soon( $old ) ) );
	same( 'redirection: proved, and no check has seen it since', array( true, false ), array( $soon( array( 'proved' => time() ) ), $soon( array( 'proved' => time() ) + $old ) ) );
	same( 'redirection: it stays, so its hole is closed', array( false, false, false, false, false ), array( $soon( array( 'dead' => 'an error' ) ), $soon( array( 'phase' => 'stuck' ), true ), $soon( array( 'phase' => 'undone' ), true ), $soon( array( 'why' => '/a/ answers 404' ) ), $soon( array( 'undoing' => 1 ) ) ) );
	same( 'redirection: somebody switched it on again', false, $soon( array( 'proved' => time() ), true ) );
	same( 'redirection: in the list, and it did not go for a day', false, $soon( array( 'proved' => time() ) + $old, false, array( 'due' => time() - 25 * HOUR_IN_SECONDS ) ) );
	same( 'redirection: nothing about another plugin', false, GuardNgin_Goes::soon( 'x/x.php' ) );
	unlink( WP_PLUGIN_DIR . '/' . $file );
	rmdir( WP_PLUGIN_DIR . '/redirection' );
} );

group( 'both: a hole in Redirection, and no backup can come', static function () {
	$file = GuardNgin_Redirect_Move::PLUGIN;
	$site = static function ( $is, $due = null, $on = false ) use ( $file ) {
		$GLOBALS['lists']    = array( 'redirection' => array( array( null, null, '5.5.2', 'lt', '0' ) ) );
		$GLOBALS['versions'] = array( 'redirection' => holes_versions( 'redirection', array( '5.5.1', '5.5.2' ) ) );
		update_website( array( 'redirection' => array( 'Redirection', '5.5.1', '5.5.2' ) ) );
		$GLOBALS['cron'] = array();
		update_night();
		update_gate();
		holes_round();
		$GLOBALS['hooks']          = array();
		$GLOBALS['stub_multisite'] = false;
		unset( $GLOBALS['options']['updraft_backup_history'], $GLOBALS['options']['updraft_last_backup'], $GLOBALS['options'][ GuardNgin_Backup_New::STATE ] );
		$GLOBALS['options']['active_plugins'] = $on ? array( $file ) : array();
		$GLOBALS['options'][ GuardNgin_Redirect_Move::STATE ] = $is + array( 'phase' => 'done', 'time' => time() - HOUR_IN_SECONDS, 'proved' => time() );
		$GLOBALS['options'][ GuardNgin_Goes::WATCH ] = array( 'from' => 1, 'units' => null === $due ? array() : array( 'redirection' => array( 'slug' => 'redirection', 'kind' => 'plugin', 'what' => 'redirection', 'dirs' => array( 'redirection' ), 'files' => array( $file ), 'name' => 'Redirection', 'version' => '5.5.1', 'on' => false, 'since' => $due, 'last' => time(), 'folder' => '', 'due' => $due ) ) );
		closing_again();
		GuardNgin_Update_Points::forget();
		$i = array_values( array_filter( closing_points(), static function ( $i ) {
			return 0 === strpos( $i['id'], 'updates-hole-' );
		} ) );
		return array( closing_row( $file )[0], $i[0]['status'], 0 === strpos( $i[0]['detail'], 'GuardNgin deletes this plugin by itself' ) );
	};
	same( 'redirection: taken over an hour ago, it goes', array( 'wait', 'info', true ), $site( array(), time() - HOUR_IN_SECONDS ) );
	$old = time() - 25 * HOUR_IN_SECONDS;
	same( 'redirection: without a backup it did not go for a day, so a person is asked', array( 'click', 'ask', false ), $site( array( 'time' => $old ), $old ) );
	same( 'redirection: its addresses are being tested', array( 'wait', 'info', true ), $site( array( 'phase' => 'test', 'time' => time(), 'begun' => time() - HOUR_IN_SECONDS ), null, true ) );
	same( 'redirection: and that has no end', array( 'click', 'ask', false ), $site( array( 'phase' => 'test', 'time' => time(), 'begun' => $old ), null, true ) );
	unset( $GLOBALS['options'][ GuardNgin_Redirect_Move::STATE ], $GLOBALS['options'][ GuardNgin_Goes::WATCH ] );
} );

group( 'both: since when could it go?', static function () {
	goes_ready();
	$due = static function () {
		return GuardNgin_Goes::watch()['units'][ GOES_OFF ]['due'];
	};
	$was = $due();
	same( 'due: from the day it was ready', true, $was > 0 && $was <= time() );
	GuardNgin_Goes::look( time() + 20 );
	same( 'due: the next look keeps it', $was, $due() );
	GuardNgin_Goes::switched( 'old-slider/old-slider.php' );
	GuardNgin_Goes::look();
	same( 'due: somebody touched it, so it is not ready', 0, $due() );
	goes_end();
} );

group( 'both: one backup', static function () {
	$no = static function ( $active = true ) {
		closing_site();
		$GLOBALS['hooks'] = array();
		unset( $GLOBALS['options']['updraft_backup_history'], $GLOBALS['options']['updraft_last_backup'] );
		if ( $active ) {
			$GLOBALS['options']['active_plugins'][]                  = 'updraftplus/updraftplus.php';
			$GLOBALS['plugins']['updraftplus/updraftplus.php'] = array( 'Name' => 'UpdraftPlus', 'Version' => '1.26.17', 'UpdateURI' => '' );
			add_action( GuardNgin_Backup_New::CALL, '__return_true' );
		}
		closing_again();
	};
	$no();
	same( 'backup: a hole needs one', 'there is no complete backup yet', GuardNgin_Update_Holes::needs_backup() );
	$all = array_column( GuardNgin_Goes_Backup::items( GuardNgin_Update_Holes::needs_backup() ), null, 'id' );
	same( 'backup: the same point as for what is deleted starts it', array( 'fix', GuardNgin_Backup_New::FIX, 'GuardNgin needs a new backup before it deletes or updates something' ), array( $all['updates-goes-backup']['status'], $all['updates-goes-backup']['fix'], $all['updates-goes-backup']['title'] ) );
	same( 'backup: so it waits, and no person is needed', array( 'wait', array( '', 'GuardNgin needs a new backup first: there is no complete backup yet' ) ), array( closing_row()[0], array_values( array_slice( GuardNgin_Update_Holes::gate(), 0, 2 ) ) ) );
	$i = both_hole();
	same( 'backup: the point says it, without the small button', array( 'info', 0, false ), array( $i['status'], strpos( $i['detail'], 'GuardNgin updates it to 6.2.5 later, because GuardNgin needs a new backup first: there is no complete backup yet.' ), isset( $i['update'] ) ) );
	$GLOBALS['options'][ GuardNgin_Backup_New::STATE ] = array( 'time' => time(), 'own' => true, 'end' => 0 );
	same( 'backup: one is on its way, so no second one begins', array( 'info', 'wait' ), array( array_column( GuardNgin_Goes_Backup::items( GuardNgin_Update_Holes::needs_backup() ), 'status', 'id' )['updates-goes-backup'], closing_row()[0] ) );
	same( 'backup: also not with the button', array( true, 0 ), array( GuardNgin_Backup_New::start( false )['ok'], strpos( GuardNgin_Backup_New::start( false )['message'], 'A new backup is on its way already' ) ) );
	$GLOBALS['options'][ GuardNgin_Backup_New::STATE ] = array( 'time' => time() - HOUR_IN_SECONDS, 'own' => true, 'end' => time(), 'bad' => 'It is not complete.' );
	same( 'backup: the new one did not help, so a person is asked', array( 'click', 'ask' ), array( closing_row()[0], both_hole()['status'] ) );

	$no( false );
	same( 'backup: no UpdraftPlus, so a person is asked', 'click', closing_row()[0] );
	$no();
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'holes' => 0 );
	same( 'backup: switched off, so no backup is made for it', '', GuardNgin_Update_Holes::needs_backup() );
	closing_site();
	same( 'backup: a good one is there', '', GuardNgin_Update_Holes::needs_backup() );
	$GLOBALS['options'][ GuardNgin_Update::BAD ] = array( 'plugin:' . CLOSING_CF7 => array( 'version' => '6.2.5', 'time' => time(), 'why' => 'x', 'tries' => 0, 'later' => 'large' ) );
	$t = time() - 2 * DAY_IN_SECONDS;
	$GLOBALS['options']['updraft_backup_history'] = array( $t => reset( $GLOBALS['options']['updraft_backup_history'] ) );
	$GLOBALS['options']['updraft_last_backup']    = array( 'success' => 1, 'backup_time' => $t );
	same( 'backup: large tables need one of the last day', 'the tables of Contact Form 7 are too large for a copy, so its update needs a backup of the last 24 hours', GuardNgin_Update_Holes::needs_backup() );
	both_site();
	unset( $GLOBALS['options']['updraft_backup_history'] );
	same( 'backup: what goes asks for its own', '', GuardNgin_Update_Holes::needs_backup() );
	$GLOBALS['hooks'] = array();
} );

group( 'both: the end of a deletion plans the updates again', static function () {
	// 1.5.18: the night had ended while something was deleted. Its end plans the updates again, one time.
	$timer = static function ( $ago, $hole = true ) {
		closing_site( array( '6.2.4', '6.2.5' ) );
		GuardNgin_Update_Holes::turn( $hole );
		update_night();
		$GLOBALS['cron'] = array();
		closing_again();
		$db              = $GLOBALS['wpdb'];
		$GLOBALS['wpdb'] = new Goes_Db();
		both_job( array( 'state' => 'done', 'made' => time() - $ago - 60, 'done' => time() - $ago ) );
		GuardNgin_Clean::work();
		$one = wp_next_scheduled( GuardNgin_Update_Night::HOOK );
		$GLOBALS['slept'] = ( isset( $GLOBALS['slept'] ) ? $GLOBALS['slept'] : 0 ) + 20;
		GuardNgin_Clean::work();
		$GLOBALS['wpdb'] = $db;
		GuardNgin_Update_Holes::turn( true );
		unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] );
		return array( (bool) $one, wp_next_scheduled( GuardNgin_Update_Night::HOOK ) === $one );
	};
	same( 'after it: a deletion is over and a hole is open, so the night is planned, and not two times', array( true, true ), $timer( 30 ) );
	same( 'after it: one of an hour ago plans nothing', array( false, true ), $timer( HOUR_IN_SECONDS ) );
	same( 'after it: somebody has switched it off, so nothing is planned', array( false, true ), $timer( 30, false ) );
} );

group( 'both: a plugin that was changed after the backup', static function () {
	$dir  = WP_PLUGIN_DIR . '/contact-form-7';
	$main = WP_PLUGIN_DIR . '/' . CLOSING_CF7;
	$own  = ! is_dir( $dir );
	$own && mkdir( $dir, 0777, true );
	file_exists( $main ) || file_put_contents( $main, "<?php\n/*\nPlugin Name: Contact Form 7\nVersion: 6.2.4\n*/\n" );
	// The newest good backup is of so many seconds ago, and the files are of now.
	$site = static function ( $ago, $can = true ) use ( $main ) {
		touch( $main );
		closing_site();
		$GLOBALS['hooks']          = array();
		$GLOBALS['stub_multisite'] = false;
		$set = reset( $GLOBALS['options']['updraft_backup_history'] );
		$GLOBALS['options']['updraft_backup_history'] = array( time() - $ago => $set );
		$GLOBALS['options']['updraft_last_backup']    = array( 'success' => 1, 'backup_time' => time() - $ago );
		if ( $can ) {
			$GLOBALS['options']['active_plugins'][]            = 'updraftplus/updraftplus.php';
			$GLOBALS['plugins']['updraftplus/updraftplus.php'] = array( 'Name' => 'UpdraftPlus', 'Version' => '1.26.17', 'UpdateURI' => '' );
			add_action( GuardNgin_Backup_New::CALL, '__return_true' );
		}
		closing_again();
	};
	$kept = static function ( $to = null ) {
		if ( null !== $to ) {
			$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['older'][ CLOSING_CF7 ] = array( '6.2.4', $to );
			GuardNgin_Update_Holes::forget();
		}
		$all = get_option( GuardNgin_Update_Holes::OPTION );
		return isset( $all['older'][ CLOSING_CF7 ] ) ? $all['older'][ CLOSING_CF7 ][1] : 0;
	};
	$why = 'the newest complete backup is older than the last change of ' . GuardNgin_Tools::short( $dir );

	GuardNgin_Goes::$older = HOUR_IN_SECONDS;
	$site( 60 );
	same( 'changed: the backup is newer, so it goes tonight', array( 'auto', '', 0 ), array( closing_row()[0], GuardNgin_Update_Holes::needs_backup(), $kept() ) );
	GuardNgin_Goes::$older = 0;
	$site( HOUR_IN_SECONDS );
	same( 'changed: it waits for a new backup, and that one is asked for', array( 'wait', $why ), array( closing_row()[0], GuardNgin_Update_Holes::needs_backup() ) );
	same( 'changed: the time counts from now', true, abs( $kept() - time() ) < 5 );
	$all = array_column( GuardNgin_Goes_Backup::items( GuardNgin_Update_Holes::needs_backup() ), null, 'id' );
	same( 'changed: the point that starts it', array( 'fix', GuardNgin_Backup_New::FIX ), array( $all['updates-goes-backup']['status'], $all['updates-goes-backup']['fix'] ) );
	$i = both_hole();
	same( 'changed: the hole says why. A person can have it now, the update has its own copy', array( 'info', 0, true ), array( $i['status'], strpos( $i['detail'], 'GuardNgin updates it to 6.2.5 later, because GuardNgin needs a new backup first: ' . $why . '.' ), isset( $i['update'] ) ) );
	$kept( time() - 47 * HOUR_IN_SECONDS );
	same( 'changed: also after 47 hours', 'wait', closing_row()[0] );
	$kept( time() - 2 * DAY_IN_SECONDS );
	same( 'changed: after two days it goes with its own copy, and no backup is asked for', array( 'auto', '' ), array( closing_row()[0], GuardNgin_Update_Holes::needs_backup() ) );
	$was = $kept();
	touch( $main );
	closing_again();
	same( 'changed: somebody changes it every day, and it does not wait again', array( 'auto', $was ), array( closing_row()[0], $kept() ) );
	// Nobody knows yet which version closes the hole: the two days begin also then.
	$site( HOUR_IN_SECONDS );
	$blind = static function () use ( $why ) {
		$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['files'] = array();
		GuardNgin_Update_Holes::forget();
		return $why === GuardNgin_Update_Holes::older( CLOSING_CF7, '6.2.4' );
	};
	same( 'changed: its version is not known yet, and the time counts', array( true, true ), array( $blind(), abs( $kept() - time() ) < 5 ) );
	$kept( time() - 2 * DAY_IN_SECONDS );
	same( 'changed: and it ends', false, $blind() );
	same( 'changed: another version begins new', true, '' !== GuardNgin_Update_Holes::older( CLOSING_CF7, '6.2.3' ) );
	$site( HOUR_IN_SECONDS );
	closing_row();
	$kept( time() + WEEK_IN_SECONDS );
	same( 'changed: a time in the future is now', array( 'wait', true ), array( closing_row()[0], abs( $kept() - time() ) < 5 ) );

	// 1.5.18: an update was taken back. The folder was out of the way for a moment, and that is no change.
	$site( 0 );
	GuardNgin_Goes::$older = 0;
	$date = static function () {
		$now = time();
		while ( time() === $now ) {
			usleep( 50000 );
		}
	};
	$date();
	$at = time();
	$GLOBALS['options']['updraft_backup_history'] = array( $at => reset( $GLOBALS['options']['updraft_backup_history'] ) );
	$GLOBALS['options']['updraft_last_backup']    = array( 'success' => 1, 'backup_time' => $at );
	$date();
	$from = time();
	rename( $dir, "$dir-old" );
	rename( "$dir-old", $dir );
	$line = array( 'kind' => 'plugin', 'name' => CLOSING_CF7, 'title' => 'Contact Form 7', 'from' => '6.2.4', 'to' => '6.2.5', 'start' => $from, 'end' => time(), 'by' => 'person', 'result' => 'back', 'why' => 'the home page is white', 'killed' => false, 'pack' => '', 'sum' => GuardNgin_Pack::sum( $dir ), 'copies' => false, 'slow' => '' );
	$older = static function ( $line ) {
		$GLOBALS['options'][ GuardNgin_Window::LOG ] = $line ? array( 'ffffffffffff' => $line ) : array();
		delete_transient( 'guardngin_same' );
		GuardNgin_Update_Holes::forget();
		return GuardNgin_Update_Holes::older( CLOSING_CF7, '6.2.4' );
	};
	same( 'taken back: the control, without the line it looks like a change', $why, $older( null ) );
	same( 'taken back: the same folder needs no new backup', '', $older( $line ) );
	same( 'taken back: another folder does', array( $why, $why ), array( $older( array( 'sum' => str_repeat( 'a', 64 ) ) + $line ), $older( array( 'sum' => '' ) + $line ) ) );
	same( 'taken back: somebody moved it at another time', $why, $older( array( 'start' => $from - 900, 'end' => $from - 600 ) + $line ) );
	same( 'taken back: the update stayed', $why, $older( array( 'result' => 'updated' ) + $line ) );
	same( 'taken back: an older line says it too, the last one only failed', '', $older( $line ) . ( static function () use ( $line ) {
		$GLOBALS['options'][ GuardNgin_Window::LOG ]['eeeeeeeeeeee'] = array( 'result' => 'failed' ) + $line;
		return GuardNgin_Update_Holes::older( CLOSING_CF7, '6.2.4' );
	} )() );
	same( 'taken back: a deletion asks the same', '', GuardNgin_Goes::backup( array( $dir ) ) );
	// A file deep in it has another content now, and its folder has no new date.
	mkdir( "$dir/deep" );
	$deep = $older( $line );
	rmdir( "$dir/deep" );
	same( 'taken back: something more is in it', $why, $deep );
	// The folder could not be moved, so the version before came back as a copy: all files are new, with their old dates.
	$date();
	$was  = time() - DAY_IN_SECONDS;
	$from = time();
	foreach ( array_merge( glob( "$dir/*.php" ), array( $dir ) ) as $one ) {
		touch( $one, $was );
	}
	$line = array( 'start' => $from, 'end' => time() ) + $line;
	same( 'taken back: as a copy', array( $why, '' ), array( $older( array( 'result' => 'failed' ) + $line ), $older( $line ) ) );
	// Somebody had changed the plugin after the backup, and before the update: that is in no backup.
	touch( $main, $from - 1 );
	same( 'taken back: it was changed before the update', $why, $older( $line ) );
	touch( $main, $was );
	// A design.
	$design = WP_CONTENT_DIR . '/themes/gn-taken-back';
	mkdir( $design, 0777, true );
	file_put_contents( "$design/functions.php", "<?php\n" );
	touch( "$design/functions.php", $was );
	touch( $design, $was );
	$theme = array( 'kind' => 'theme', 'name' => 'gn-taken-back', 'sum' => GuardNgin_Pack::sum( $design ), 'end' => time() ) + $line;
	same( 'taken back: a design too, and the line of a plugin says nothing about it', array( '', false ), array( $older( $theme ) === $why ? GuardNgin_Goes::backup( array( $design ) ) : 'x', '' === ( $older( array( 'kind' => 'plugin' ) + $theme ) . GuardNgin_Goes::backup( array( $design ) ) ) ) );
	unlink( "$design/functions.php" );
	rmdir( $design );
	// 61 seconds after the end, with the same content.
	same( 'taken back: a file was written after that, also with the same content', $why, $older( array( 'start' => $from - 900, 'end' => $from - 61 ) + $line ) );
	delete_transient( 'guardngin_same' );

	$site( HOUR_IN_SECONDS, false );
	same( 'changed: nothing can make a new one, so it does not wait', array( 'auto', 0 ), array( closing_row()[0], $kept() ) );
	$site( HOUR_IN_SECONDS );
	$GLOBALS['options'][ GuardNgin_Backup_New::STATE ] = array( 'time' => time() - HOUR_IN_SECONDS, 'own' => true, 'end' => time(), 'bad' => 'It is not complete.' );
	same( 'changed: the new one did not work, so it does not wait either', 'auto', closing_row()[0] );
	$site( HOUR_IN_SECONDS );
	$GLOBALS['options']['updraft_include_plugins'] = 0;
	same( 'changed: no backup has the plugins, so a new one would not help', array( 'auto', '' ), array( closing_row()[0], GuardNgin_Update_Holes::needs_backup() ) );
	$GLOBALS['hooks'] = array();
	$own && array_map( 'unlink', glob( $dir . '/*' ) ) && rmdir( $dir );
} );

group( 'both: when is a backup asked for?', static function () {
	$site = static function () {
		closing_site();
		$GLOBALS['hooks']          = array();
		$GLOBALS['stub_multisite'] = false;
		unset( $GLOBALS['options']['updraft_backup_history'], $GLOBALS['options']['updraft_last_backup'] );
		$GLOBALS['options']['active_plugins'][]            = 'updraftplus/updraftplus.php';
		$GLOBALS['plugins']['updraftplus/updraftplus.php'] = array( 'Name' => 'UpdraftPlus', 'Version' => '1.26.17', 'UpdateURI' => '' );
		add_action( GuardNgin_Backup_New::CALL, '__return_true' );
		closing_again();
	};
	$site();
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['start'] = time();
	same( 'asked: at once, also when this version is new here', 'there is no complete backup yet', GuardNgin_Update_Holes::needs_backup() );

	// Nobody can look at the themes, so nobody knows what could be deleted. The hole needs its backup all the same.
	$ids = static function () {
		return array_column( GuardNgin_Goes::items(), 'status', 'id' );
	};
	$GLOBALS['options']['guardngin_results']['hacked'] = array( 'time' => time(), 'items' => array( GuardNgin_Tools::item( 'hacked-x', 'ok', 'x' ) ) );
	$themes = $GLOBALS['themes'];
	$GLOBALS['themes'] = array();
	same( 'asked: also when nobody knows what could be deleted', array( null, array( 'updates-goes-backup' => 'fix' ), true ), array( GuardNgin_Goes::plan(), $ids(), GuardNgin_Goes::waits_for_backup() ) );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'holes' => 0 );
	same( 'asked: no hole is closed by itself, so nothing is asked for', array( array(), false ), array( $ids(), GuardNgin_Goes::waits_for_backup() ) );
	$GLOBALS['themes'] = $themes;
	$GLOBALS['hooks']  = array();
	unset( $GLOBALS['options']['guardngin_results']['hacked'] );
} );

group( 'both: never at the same time', static function () {
	$work = static function () {
		GuardNgin_Update_Holes::forget();
		return array( GuardNgin_Update_Night::work(), (bool) GuardNgin_Update::job() );
	};
	closing_site();
	GuardNgin_Update_Holes::waits();
	both_job();
	same( 'busy: a plugin is being deleted', 'Old Slider', GuardNgin_Clean::busy() );
	same( 'busy: so the night waits, and no update begins', array( GuardNgin_Update_Calm::AGAIN, false ), $work() );
	same( 'busy: a person reads it', 'GuardNgin deletes Old Slider or brings it back at this moment. Try it again in some minutes', GuardNgin_Update::start( 'plugin', CLOSING_CF7, 'person', true ) );
	both_job( array( 'made' => time() - 25 * HOUR_IN_SECONDS ) );
	same( 'busy: one that hangs for a day holds no hole open', '', GuardNgin_Clean::busy() );
	$GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] = array( 'key' => 'c1234567', 'step' => 'swap', 'n' => 0, 'part' => 0, 'time' => time() - 60 );
	both_job( array( 'made' => time() - 20 * DAY_IN_SECONDS, 'state' => 'done', 'done' => time() - 20 * DAY_IN_SECONDS ) );
	same( 'busy: an Undo of an old one counts', 'Old Slider', GuardNgin_Clean::busy() );
	unset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] );
	same( 'busy: it is done', '', GuardNgin_Clean::busy() );
	both_job( array( 'whole' => array() ) );
	same( 'busy: old settings of a plugin that is gone do not count', '', GuardNgin_Clean::busy() );
	unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] );

	// The other way round.
	same( 'update: none, so it can go', '', GuardNgin_Goes::busy( true ) );
	GuardNgin_Update::start( 'plugin', CLOSING_CF7, 'person', true );
	same( 'update: it is not finished, so nothing is deleted, also not with a click', array_fill( 0, 2, 'the update of Contact Form 7 is not finished' ), array( GuardNgin_Goes::busy( true ), GuardNgin_Goes::busy( false ) ) );
	$GLOBALS['options'][ GuardNgin_Update::JOB ]['begun'] = time() - 3 * HOUR_IN_SECONDS;
	same( 'update: one that was left alone holds nothing back', '', GuardNgin_Goes::busy( true ) );
	GuardNgin_Update::forget();

	$log = static function ( $name, $ago, $result = 'updated' ) {
		$GLOBALS['options'][ GuardNgin_Window::LOG ] = array( array( 'id' => 'a', 'kind' => 'plugin', 'name' => $name, 'title' => 'WooCommerce', 'from' => '1', 'to' => '2', 'result' => $result, 'by' => 'night', 'hole' => true, 'start' => time() - $ago - 60, 'end' => time() - $ago ) );
	};
	$log( 'woocommerce/woocommerce.php', 50 * MINUTE_IN_SECONDS );
	same( 'hour: it belongs to WooCommerce. A person can go on', array( 'WooCommerce was updated less than an hour ago', '' ), array( GuardNgin_Goes::busy( true ), GuardNgin_Goes::busy( false ) ) );
	$log( 'woocommerce/woocommerce.php', 61 * MINUTE_IN_SECONDS );
	same( 'hour: it is over', '', GuardNgin_Goes::busy( true ) );
	$log( 'other/other.php', 60 );
	same( 'hour: every other plugin has none', '', GuardNgin_Goes::busy( true ) );

	// WooCommerce does not begin in the hour after a deletion either.
	$GLOBALS['lists']    = array( 'woocommerce' => array( array( null, null, '11.3.1', 'lt', '0' ) ) );
	$GLOBALS['versions'] = array( 'woocommerce' => holes_versions( 'woocommerce', array( '11.2.3', '11.3.1' ) ) );
	update_website( array( 'woocommerce' => array( 'WooCommerce', '11.2.3', '11.3.1' ) ) );
	update_night();
	update_gate();
	holes_round();
	GuardNgin_Update_Holes::waits();
	same( 'hour: WooCommerce would be next', 'woocommerce/woocommerce.php', GuardNgin_Update_Plan::next()['name'] );
	// lane https-only: a change of the security plugin waits for it, and says so. Not for one that had its nights.
	$keep = $GLOBALS['options'];
	$wf   = static function () {
		GuardNgin_Update_Holes::forget();
		$GLOBALS['options']['active_plugins'][] = 'wordfence/wordfence.php';
		return array( GuardNgin_Fixes::hole_first(), preg_match( '~in (the next night|a night after the update of WooCommerce, because that update closes a known hole)\. ~', GuardNgin_Security_Swap::points()[0]['detail'], $m ) ? $m[1] : GuardNgin_Security_Swap::points()[0] );
	};
	same( 'hour: the change of a plugin waits for it, and the point says so', array( 'WooCommerce', 'a night after the update of WooCommerce, because that update closes a known hole' ), $wf() );
	$GLOBALS['options'] = $keep;
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['start'] = time() - 60 * DAY_IN_SECONDS;
	foreach ( $GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['files'] as $f => $x ) {
		$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['files'][ $f ]['first'] = time() - 60 * DAY_IN_SECONDS;
	}
	same( 'hour: it had many nights and did not go, so nothing waits for it', array( '', 'the next night' ), $wf() );
	$GLOBALS['options'] = $keep;
	GuardNgin_Update_Holes::forget();
	both_job( array( 'state' => 'done', 'done' => time() - 50 * MINUTE_IN_SECONDS ) );
	same( 'hour: something was deleted before it, so it waits', array( GuardNgin_Update_Calm::AGAIN, false ), $work() );
	both_job( array( 'state' => 'done', 'done' => time() - 61 * MINUTE_IN_SECONDS ) );
	$try = static function () {
		return isset( GuardNgin_Update::bads()['plugin:woocommerce/woocommerce.php'] );
	};
	// join 1.7.0: a fix in several requests is in the middle of its test. start() would refuse that, and the hole would stay open for a week.
	$GLOBALS['options'][ GuardNgin_Steps::OPTION ] = array( 'fix' => 'x', 'sum' => 'x', 'steps' => array(), 'open' => '', 'last' => GuardNgin_Htaccess::now() );
	same( 'steps: the night waits some minutes, and it does not count as a try', array( array( GuardNgin_Update_Calm::AGAIN, false ), false ), array( $work(), $try() ) );
	unset( $GLOBALS['options'][ GuardNgin_Steps::OPTION ] );
	$was = $try();
	$work();
	same( 'hour: now it begins. There are no real files here, so it does not come far', array( false, true ), array( $was, $try() ) );
	GuardNgin_Update::forget();
} );

group( 'both: the website breaks off by itself', static function () {
	closing_site();
	GuardNgin_Update_Holes::waits();
	$GLOBALS['options']['guardngin_breaks'] = array( 'seen' => time() - 60, 'code' => 500 );
	$is = GuardNgin_Breaks::is_lately();
	closing_again();
	same( 'breaks: nothing is updated now', array( true, 'wait', '' ), array( $is, closing_row()[0], GuardNgin_Update_Holes::gate()['click'] ) );
	$i = both_hole();
	same( 'breaks: the point says why, and has no small button', array( 'info', 0, false ), array( $i['status'], strpos( $i['detail'], 'GuardNgin updates it to 6.2.5 later, because the website broke off by itself in the last half hour.' ), isset( $i['update'] ) ) );
	same( 'breaks: the night waits', 'the website broke off by itself', GuardNgin_Update_Calm::why() );
	$r = GuardNgin_Update_Points::press( 'install|plugin:' . CLOSING_CF7 );
	same( 'breaks: an old page with the button', array( false, 'Nothing was installed. The website broke off by itself in the last half hour. Press the button again in an hour.' ), array( $r['ok'], $r['message'] ) );
	$GLOBALS['options']['guardngin_breaks']['seen'] = time() - 31 * MINUTE_IN_SECONDS;
	closing_again();
	same( 'breaks: half an hour later it goes on', 'auto', closing_row()[0] );
} );

// fix undo-watch: the same as in test-goes.php, for the way back of an update.
group( 'both: the watch knows that an update put a plugin on again', static function () {
	goes_ready();
	$GLOBALS['options']['active_plugins'][] = 'up-test/x.php';
	goes_put( WP_PLUGIN_DIR . '/up-test/x.php', 'old' );
	goes_watch( true );
	// The new version switched itself off, and somebody has looked since then.
	$off = static function () {
		$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( 'up-test/x.php' ) ) );
		GuardNgin_Watch::plugin_off( 'up-test/x.php' );
		return goes_watch();
	};
	$was  = $off();
	$open = update_open( array( 'kind' => 'plugin', 'name' => 'up-test/x.php', 'title' => 'Test', 'from' => '1.0', 'to' => '2.0', 'by' => 'night', 'active' => true, 'core' => false ) );
	GuardNgin_Guard::undo( $open['id'] );
	GuardNgin_Window::settle( 'the new version switched itself off' );
	same( 'watch: an update that went back is no sign of a break-in', array( array(), true, array() ), array( $was, in_array( 'up-test/x.php', get_option( 'active_plugins' ), true ), goes_watch() ) );
	$off();
	$GLOBALS['options']['active_plugins'][] = 'up-test/x.php';
	same( 'watch: somebody else puts it into the list', array( 'watch-plugin-on up-test/x.php' ), goes_watch() );
	goes_end();
} );

group( 'both: a closed hole does not stay on the page until the next night', static function () {
	$keep = array( get_option( GuardNgin_Runner::RESULTS ), get_option( GuardNgin_Window::LOG ), get_option( GuardNgin_Again::OPTION ) );
	$open = static function ( $ends, $done = 0, $age = 600 ) {
		$item = array( 'id' => 'updates-hole-x', 'status' => 'info', 'title' => 'T', 'detail' => 'D', 'step' => 'holes', 'time' => time() - 300 );
		update_option( GuardNgin_Runner::RESULTS, array( 'updates' => array( 'time' => time(), 'items' => array( $item ) ) ) );
		update_option( GuardNgin_Window::LOG, array_map( static function ( $end ) {
			return array( 'name' => 'x/x.php', 'end' => $end );
		}, $ends ) );
		update_option( GuardNgin_Again::OPTION, $done ? array( 'updates:holes' => $done ) : array() );
		return array_keys( GuardNgin_Again::open( $age ) );
	};
	same( 'again: an update ended after the answer, also when another step of the updates has looked since', array( 'updates:holes' ), $open( array( time() - 9000, time() - 100 ) ) );
	same( 'again: it ended before the answer', array(), $open( array( time() - 9000 ) ) );
	same( 'again: it has looked since', array(), $open( array( time() - 100 ), time() - 50 ) );
	same( 'again: no update at all', array(), $open( array() ) );
	same( 'again: a clock that was wrong', array(), $open( array( time() + 9000 ) ) );
	$open( array( time() - 100 ) );
	wp_clear_scheduled_hook( GuardNgin_Again::HOOK );
	GuardNgin_Again::plan();
	same( 'again: it comes by itself', true, (bool) wp_next_scheduled( GuardNgin_Again::HOOK ) );
	wp_clear_scheduled_hook( GuardNgin_Again::HOOK );
	update_option( GuardNgin_Runner::RESULTS, $keep[0] );
	update_option( GuardNgin_Window::LOG, $keep[1] );
	update_option( GuardNgin_Again::OPTION, $keep[2] );
} );

unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ], $GLOBALS['options'][ GuardNgin_Goes::WATCH ], $GLOBALS['options']['guardngin_breaks'] );
list( $GLOBALS['wpdb'], $GLOBALS['zone'], $GLOBALS['server'] ) = $both_before;
