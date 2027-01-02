<?php
/**
 * Tests: known security holes are closed by themselves. Which version, when not, what a person reads, and the way back of the button
 * that switches a plugin off. Lane 157. WP Rocket at work is in test-saved.php.
 *
 * What needs a real WordPress (kills, real packages) is tried by hand, see QA-CHECKLIST.md.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'holes', 'goes', 'update' ) as $gn_file ) {
	require_once $gn_file;
}
require_once __DIR__ . '/stub-people.php';
defined( 'GUARDNGIN_FILE' ) || define( 'GUARDNGIN_FILE', GUARDNGIN_DIR . 'guardngin.php' );
defined( 'WC_VERSION' ) || define( 'WC_VERSION', '11.4.2' );
if ( ! class_exists( 'WC_Install', false ) ) {
	/** $GLOBALS['wc_step'] = is there a step in the database that nobody has done? */
	class WC_Install {
		public static function needs_db_update() {
			return ! empty( $GLOBALS['wc_step'] );
		}
	}
}
if ( ! function_exists( 'validate_file' ) ) {
	function validate_file( $file ) {
		return false === strpos( $file, '..' ) ? 0 : 1;
	}
}
if ( ! function_exists( 'activate_plugin' ) ) {
	function activate_plugin( $file ) {
		$on   = (array) get_option( 'active_plugins', array() );
		$on[] = $file;
		sort( $on );
		update_option( 'active_plugins', $on );
		return null;
	}
	function deactivate_plugins( $file ) {
		update_option( 'active_plugins', array_values( array_diff( (array) get_option( 'active_plugins', array() ), (array) $file ) ) );
	}
}

const CLOSING_CF7    = 'contact-form-7/contact-form-7.php';
const CLOSING_ROCKET = 'wp-rocket/wp-rocket.php';

/**
 * A website with a known hole in Contact Form 7 6.2.4, solved in 6.2.5. It is night, and nothing stands against closing it.
 *
 * @param array $versions Versions on wordpress.org.
 * @param array $ranges   Known holes as the public list has them: from, operator, to, operator, not solved. Empty = the real list.
 * @param array $more     More plugins, see update_website().
 */
function closing_site( $versions = array( '6.2.4', '6.2.5', '6.2.6', '6.2.7' ), $ranges = array(), $more = array() ) {
	$GLOBALS['lists']    = $ranges ? array( 'contact-form-7' => $ranges ) : array();
	$GLOBALS['versions'] = array( 'contact-form-7' => holes_versions( 'contact-form-7', $versions ) );
	update_website( array( 'contact-form-7' => array( 'Contact Form 7', '6.2.4', '6.2.7' ) ) + $more );
	$GLOBALS['cron'] = array();
	update_night();
	update_gate();
	holes_round();
}

/**
 * WP Rocket as it is on a website: from its own server, not from wordpress.org.
 *
 * @param string $package Address of the new version. Empty = WordPress has none.
 * @param string $new     New version.
 */
function closing_rocket( $package, $new = '3.24.5' ) {
	$x = $GLOBALS['site_options']['_site_transient_update_plugins'];
	is_dir( WP_PLUGIN_DIR . '/wp-rocket' ) || mkdir( WP_PLUGIN_DIR . '/wp-rocket', 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/wp-rocket/wp-rocket.php', "<?php\n/*\nPlugin Name: WP Rocket\nVersion: 3.23.5.1\n*/\n" );
	$GLOBALS['plugins'][ CLOSING_ROCKET ] = array( 'Name' => 'WP Rocket', 'Version' => '3.23.5.1', 'UpdateURI' => '', 'PluginURI' => 'https://wp-rocket.me' );
	$GLOBALS['options']['active_plugins'][] = CLOSING_ROCKET;
	unset( $x->response[ CLOSING_ROCKET ], $x->no_update[ CLOSING_ROCKET ] );
	if ( '' !== $new ) {
		$x->response[ CLOSING_ROCKET ] = (object) array( 'slug' => 'wp-rocket', 'plugin' => CLOSING_ROCKET, 'new_version' => $new, 'package' => $package );
	}
	holes_round();
}

/** Look again, as the next round does it. */
function closing_again() {
	GuardNgin_Update_Holes::forget();
	GuardNgin_Update_Holes::look();
	GuardNgin_Update_Points::forget();
}

/**
 * The points of this version: only the ones about known holes.
 *
 * @return array Id => item.
 */
function closing_points() {
	GuardNgin_Update_Holes::forget();
	return array_column( array_filter( array_merge( GuardNgin_Check_Updates::compare(), GuardNgin_Check_Updates::holes() ) ), null, 'id' );
}

/**
 * What happens to the update of one plugin?
 *
 * @param string $file Plugin.
 * @return array how, to.
 */
function closing_row( $file = CLOSING_CF7 ) {
	GuardNgin_Update_Holes::forget();
	$all = array_column( GuardNgin_Update_Plan::all(), null, 'name' );
	return isset( $all[ $file ] ) ? array( $all[ $file ]['how'], $all[ $file ]['to'] ) : array();
}

$closing_before = array( $GLOBALS['wpdb'], isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : null, isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null, $GLOBALS['lists'], $GLOBALS['versions'], isset( $GLOBALS['zoom_admins'] ) ? $GLOBALS['zoom_admins'] : null, $GLOBALS['people'] );
unset( $GLOBALS['zoom_admins'] );
$GLOBALS['people'] = array();

group( 'closing: the smallest version without a hole', static function () {
	$goal = static function () {
		$x = GuardNgin_Update_Holes::goal( CLOSING_CF7, '6.2.4' );
		return $x ? array( $x['to'], $x['package'] ) : null;
	};
	$zip  = static function ( $v ) {
		return "https://downloads.wordpress.org/plugin/contact-form-7.$v.zip";
	};
	closing_site();
	same( 'version: the smallest one that solves it, from wordpress.org', array( '6.2.5', $zip( '6.2.5' ) ), $goal() );
	same( 'version: it goes by itself', array( 'auto', '6.2.5' ), closing_row() );
	$offer = GuardNgin_Update::offer( 'plugin', CLOSING_CF7 );
	same( 'version: the update takes this one, and not the newest', array( '6.2.5', $zip( '6.2.5' ), true, true ), array( $offer['to'], $offer['package'], $offer['goal'], $offer['older'] ) );

	$low = array( null, null, '6.2.5', 'lt', '0' );
	closing_site( array( '6.2.4', '6.2.5', '6.2.6', '6.2.7' ), array( $low, array( '6.2.5', 'ge', '6.2.6', 'lt', '0' ) ) );
	same( 'version: one with a hole of its own is left out', array( '6.2.6', $zip( '6.2.6' ) ), $goal() );
	closing_site( array( '6.2.4', '6.2.5', '6.2.6', '6.2.7' ), array( $low, array( '6.2.5', 'ge', null, null, '1' ) ) );
	same( 'version: every newer one has a hole, so a person decides', array( null, 'click' ), array( $goal(), closing_row()[0] ) );
	$one = closing_points()['updates-hole-plugin-contact-form-7-6-2-5'];
	same( 'version: and reads why', array( 'ask', 'you', true ), array( $one['status'], $one['who'], (bool) strpos( $one['detail'], 'Why not by itself: every newer version has a known security hole of its own.' ) ) );

	closing_site( array( '6.2.4', '6.2.5-beta1', '6.2.7' ) );
	$GLOBALS['versions']['contact-form-7']['6.2.6'] = 'https://files.example.org/contact-form-7.6.2.6.zip';
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['files'] = array();
	closing_again();
	same( 'version: no test version, and nothing from another server. The newest one is at WordPress', array( '6.2.7', '' ), $goal() );

	closing_site();
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['files'] = array();
	$GLOBALS['versions'] = array();
	closing_again();
	same( 'version: wordpress.org says nothing, so it waits', array( null, 'wait' ), array( $goal(), closing_row()[0] ) );
	$one = closing_points()['updates-hole-plugin-contact-form-7-6-2-5'];
	same( 'version: and the point says it', array( 'info', true ), array( $one['status'], 0 === strpos( $one['detail'], 'GuardNgin updates it later, because GuardNgin does not know yet which version closes the hole.' ) ) );

	// A package that is not what wordpress.org says.
	closing_site( array( '6.2.4', '6.2.5', '6.2.5.1', '6.2.5.2', '6.2.6', '6.2.7' ) );
	$got = array();
	foreach ( array( '6.2.5', '6.2.5.1', '6.2.5.2' ) as $v ) {
		GuardNgin_Update_Holes::skip( CLOSING_CF7, $v );
		closing_again();
		$got[] = $goal()[0];
	}
	same( 'version: a wrong package, the next one. After three only the newest', array( '6.2.5.1', '6.2.5.2', '6.2.7' ), $got );

	// It was installed, and the pages were worse.
	closing_site();
	update_option( GuardNgin_Update::BAD, array( 'plugin:' . CLOSING_CF7 => array( 'version' => '6.2.5', 'time' => time(), 'why' => 'the home page is white', 'tries' => 99, 'killed' => false ) ) );
	closing_again();
	same( 'version: it did not work here, so only the newest is tried', array( 'auto', '6.2.7' ), closing_row() );
	closing_site();
	update_option( GuardNgin_Update::BAD, array( 'plugin:' . CLOSING_CF7 => array( 'version' => '6.2.5', 'time' => time(), 'why' => 'a person put it back', 'tries' => 99, 'killed' => false, 'person' => true ) ) );
	closing_again();
	same( 'version: a person took it back, and it stays so', array( 'bad', '6.2.5' ), closing_row() );

	// Somebody has updated it meanwhile.
	closing_site();
	$GLOBALS['plugins'][ CLOSING_CF7 ]['Version'] = '6.2.6';
	closing_again();
	same( 'version: solved by somebody else, nothing is kept', array(), get_option( GuardNgin_Update_Holes::OPTION )['files'] );

	// What the new version needs.
	closing_site();
	GuardNgin_Update_Holes::needs( CLOSING_CF7, '99.0', '' );
	$row = GuardNgin_Update_Plan::all()[0];
	same( 'needs a newer PHP: never by itself', array( 'cannot', 'version 6.2.5 needs PHP 99.0, this website has ' . PHP_VERSION ), array( $row['how'], $row['why'] ) );
	$one = closing_points()['updates-hole-plugin-contact-form-7-6-2-5'];
	same( 'needs a newer PHP: who can do it', array( 'ask', true ), array( $one['status'], (bool) strpos( $one['detail'], 'Next step: ask the hosting company for the newer PHP.' ) ) );
	GuardNgin_Update_Holes::needs( CLOSING_CF7, '', '99.0' );
	same( 'needs a newer WordPress: never by itself', 'cannot', closing_row()[0] );
} );

group( 'closing: when not', static function () {
	closing_site();
	$say = static function () {
		$i = closing_points()['updates-close-holes'];
		return array( $i['status'], $i['title'], isset( $i['update'] ) ? $i['update'][0]['item'] : '' );
	};
	$why = static function () {
		GuardNgin_Update_Holes::forget();
		return array_slice( GuardNgin_Update_Holes::gate(), 0, 2 );
	};
	$all = $GLOBALS['options'];
	same( 'on: from the beginning, without a switch', array( false, true ), array( isset( $all[ GuardNgin_Update_Plan::OPTION ]['holes'] ), GuardNgin_Update_Holes::is_on() ) );
	same( 'on: nothing stands against it', array( 'click' => '', 'wait' => '' ), $why() );
	same( 'on: the point', array( 'ok', 'GuardNgin closes known security holes by itself', 'holes|off' ), $say() );

	// This version came a moment ago: the first night may do it.
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['start'] = time();
	same( 'new: it does not wait for anything', array( 'click' => '', 'wait' => '' ), $why() );
	same( 'new: this night', array( 'auto', '6.2.5' ), closing_row() );
	same( 'new: the page says it', array( 'ok', 'GuardNgin closes known security holes by itself', 'holes|off' ), $say() );
	same( 'new: the hole says the night', 'GuardNgin updates it to 6.2.5 tonight. Number of the hole: CVE-2026-120407.', closing_points()['updates-hole-plugin-contact-form-7-6-2-5']['detail'] );
	unset( $GLOBALS['options']['guardngin_update_same'] );
	GuardNgin_Update_Points::forget();
	same( 'new: the same when it was not compared with wordpress.org yet', 'GuardNgin updates it to 6.2.5 tonight. Number of the hole: CVE-2026-120407.', closing_points()['updates-hole-plugin-contact-form-7-6-2-5']['detail'] );
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['start'] = time() + WEEK_IN_SECONDS;
	GuardNgin_Update_Holes::forget();
	$from = GuardNgin_Update_Holes::from();
	same( 'new: a start in the future is now, and that is kept', array( true, $from ), array( abs( $from - time() ) < 5, (int) get_option( GuardNgin_Update_Holes::OPTION )['start'] ) );

	// A person has to.
	$GLOBALS['options'] = $all;
	unset( $GLOBALS['options']['updraft_backup_history'] );
	same( 'no backup', array( 'click' => 'there is no complete backup yet', 'wait' => '' ), $why() );
	same( 'no backup: the point', array( 'info', 'A person has to close known security holes here at this moment', 'holes|off' ), $say() );
	same( 'no backup: the hole has a button', array( 'click', '6.2.5' ), closing_row() );
	$day = time() - 9 * DAY_IN_SECONDS;
	$GLOBALS['options']['updraft_backup_history'] = array( $day => reset( $all['updraft_backup_history'] ) );
	same( 'an old backup', array( 'click' => 'the newest complete backup is of ' . wp_date( 'j F Y', $day ) . ', and it must be younger than 8 days', 'wait' => '' ), $why() );

	// It waits.
	$GLOBALS['options'] = $all;
	$GLOBALS['options']['guardngin_results']['php']['items'] = array( GuardNgin_Tools::item( 'php-memory', 'ask', 'x' ) );
	same( 'memory: it is too small, so nothing is updated', array( 'click' => '', 'wait' => 'PHP has too little memory on this website' ), $why() );
	same( 'memory: the hole says only that', array( 'GuardNgin updates it to 6.2.5 later, because PHP has too little memory on this website. Number of the hole: CVE-2026-120407.', 0 ), array( closing_points()['updates-hole-plugin-contact-form-7-6-2-5']['detail'], closing_points()['updates-hole-plugin-contact-form-7-6-2-5']['soon'] ) );
	same( 'memory: the point says it', array( 'info', 'GuardNgin closes known security holes by itself', 'holes|off' ), $say() );
	same( 'memory: the plugin waits', 'wait', closing_row()[0] );
	$GLOBALS['options']['guardngin_results']['php']['items'] = array( array( 'goes' => 'more-memory' ) + GuardNgin_Tools::item( 'php-memory', 'info', 'x' ) );
	same( 'memory: GuardNgin is still testing more memory', true, '' !== $why()['wait'] );
	$GLOBALS['options']['guardngin_results']['php']['items'] = array( GuardNgin_Tools::item( 'php-memory', 'info', 'x' ) );
	same( 'memory: a notice is no reason', '', $why()['wait'] );
	$GLOBALS['options']['guardngin_results']['php']['items'] = array();
	same( 'memory: nobody has looked yet', 'GuardNgin does not know yet whether PHP has enough memory on this website', $why()['wait'] );

	// Not here.
	$GLOBALS['options']      = $all;
	$GLOBALS['no_file_mods'] = true;
	same( 'no way back: the point', array( 'info', 'GuardNgin cannot close known security holes by itself here', 'holes|off' ), $say() );
	$GLOBALS['no_file_mods'] = false;

	// Switched off. That counts until somebody switches it on again, also when the switch for the normal updates is moved.
	$GLOBALS['options'] = $all;
	$r = GuardNgin_Update_Points::press( 'holes|off' );
	same( 'off: with the button', array( true, false, 'GuardNgin does not close known security holes by itself any more.' ), array( $r['ok'], GuardNgin_Update_Holes::is_on(), $r['message'] ) );
	GuardNgin_Update_Plan::turn( true );
	GuardNgin_Update_Plan::day( '05-03', 'Sale' );
	same( 'off: stays off', false, GuardNgin_Update_Holes::is_on() );
	same( 'off: the point', array( 'info', 'GuardNgin does not close known security holes by itself on this website', 'holes|on' ), $say() );
	$one = closing_points()['updates-hole-plugin-contact-form-7-6-2-5'];
	same( 'off: the hole needs somebody, and has a button', array( 'ask', 'you', 'install|plugin:' . CLOSING_CF7 ), array( $one['status'], $one['who'], $one['update'][0]['item'] ) );
	same( 'off: written down once', 1, count( array_keys( array_column( GuardNgin_Events::all(), 'id' ), 'updates:holes', true ) ) );
	GuardNgin_Update_Points::press( 'holes|on' );
	same( 'on again', true, GuardNgin_Update_Holes::is_on() );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = 'broken';
	same( 'a setting that nobody can read is no yes', false, GuardNgin_Update_Holes::is_on() );
} );

group( 'closing: a new PHP error after an update', static function () {
	closing_site();
	$log  = ABSPATH . 'error_log';
	$line = static function ( $ago, $text ) {
		return gmdate( '[d-M-Y H:i:s', time() - $ago ) . " UTC] PHP Fatal error:  $text in " . WP_PLUGIN_DIR . "/one/one.php on line 7\n";
	};
	$one  = 'Uncaught Error: Call to undefined function one()';
	$two  = 'Uncaught Error: Call to undefined function two()';
	$full = 'Allowed memory size of 268435456 bytes exhausted (tried to allocate 20480 bytes)';
	$new  = 'there is a new PHP error since the update of Contact Form 7, so the website is left alone until the next night';
	foreach (
		array(
			'none'                                  => array( '', array() ),
			'a new one'                             => array( $new, array( array( 60, $two ) ) ),
			'one that was there before'             => array( '', array( array( 3600, $one ), array( 60, $one ) ) ),
			'only an old one'                       => array( '', array( array( 3600, $one ) ) ),
			'the memory was full, also before'      => array( 'the memory of PHP was full after the update of Contact Form 7, so the website is left alone until the next night', array( array( 3600, $full ), array( 60, $full ) ) ),
			'a person made the update'              => array( '', array( array( 60, $two ) ), array( 'by' => 'person' ) ),
			'yesterday'                             => array( '', array( array( 60, $two ) ), array( 'start' => time() - DAY_IN_SECONDS, 'end' => time() - DAY_IN_SECONDS + 60 ) ),
			'a late page of the version taken back' => array( '', array( array( 60, $two ) ), array( 'result' => 'back', 'end' => time() - 90 ) ),
		) as $name => $x
	) {
		$text = '';
		foreach ( $x[1] as $e ) {
			$text .= $line( $e[0], $e[1] );
		}
		file_put_contents( $log, $text );
		$GLOBALS['options'][ GuardNgin_Window::LOG ] = array( 'aaaaaaaaaaaa' => ( isset( $x[2] ) ? $x[2] : array() ) + array( 'kind' => 'plugin', 'name' => CLOSING_CF7, 'title' => 'Contact Form 7', 'from' => '6.2.3', 'to' => '6.2.4', 'start' => time() - 600, 'end' => time() - 540, 'by' => 'night', 'result' => 'updated', 'why' => '', 'killed' => false, 'pack' => '', 'sum' => '', 'copies' => false ) );
		GuardNgin_Update_Holes::forget();
		$gate = GuardNgin_Update_Holes::gate();
		same( "error: $name", array( $x[0], $x[0] ), array( $gate['wait'], $gate['stop'] ) );
	}
	unlink( $log );
} );

group( 'closing: the night', static function () {
	closing_site( array( '6.2.4', '6.2.5', '6.2.7' ), array(), array( 'up-two' => array( 'Second', '1.0', '1.1' ) ) );
	$plan = static function () {
		$GLOBALS['cron'] = array();
		GuardNgin_Update_Holes::forget();
		GuardNgin_Update_Night::plan();
		return array( GuardNgin_Update_Holes::at_work(), isset( $GLOBALS['cron'][ GuardNgin_Update_Night::HOOK ] ) );
	};
	same( 'night: there is a hole, so it is planned', array( true, true ), $plan() );
	$cron = static function () {
		return isset( $GLOBALS['cron'][ GuardNgin_Update_Night::HOOK ] );
	};
	$GLOBALS['cron'] = array();
	GuardNgin_Check_Updates::record();
	$alone = $cron();
	GuardNgin_Runner::step( 'updates', 'record', new GuardNgin_Job() );
	same( 'night: the check alone plans nothing, the upkeep before it does', array( false, true ), array( $alone, $cron() ) );
	same( 'night: only the hole, and no normal update', array( CLOSING_CF7, 'click' ), array( GuardNgin_Update_Plan::next()['name'], closing_row( 'up-two/up-two.php' )[0] ) );
	$r = GuardNgin_Update_Points::press( 'install|plugin:up-two/up-two.php' );
	same( 'normal updates come later: also not with a button', array( false, 'This version closes no known security hole. Install it under Plugins, after a backup.', null ), array( $r['ok'], $r['message'], GuardNgin_Update::job() ) );
	same( 'normal updates come later: the check has no button for them', false, isset( closing_points()['updates-plugins']['update'] ) );
	GuardNgin_Update_Plan::turn( true );
	same( 'normal updates come later: also with an old switch', array( false, 'click' ), array( GuardNgin_Update_Plan::is_on(), closing_row( 'up-two/up-two.php' )[0] ) );

	// Somebody at work in wp-admin is only noticed while an update waits.
	$at = static function () {
		unset( $GLOBALS['options'][ GuardNgin_Way_Home::ACTIVE ] );
		$GLOBALS['stub_user']['caps'] = array( 'edit_posts' );
		GuardNgin_Way_Home::active();
		return (bool) get_option( GuardNgin_Way_Home::ACTIVE );
	};
	same( 'night: somebody at work is noticed', true, $at() );
	GuardNgin_Update_Holes::turn( false );
	same( 'night: switched off, nothing is planned', array( false, false ), $plan() );
	same( 'night: and nobody is noticed', false, $at() );
	GuardNgin_Update_Holes::turn( true );

	// WP Rocket comes last, however dangerous its hole is.
	closing_rocket( 'https://api.wp-rocket.me/files/s3cr3t-licence/wp-rocket_3.24.5.zip' );
	GuardNgin_Update_Holes::forget();
	GuardNgin_Update_Holes::waits();
	same( 'order: both go by themselves, WP Rocket in a later night', array( array( 'auto', '6.2.5' ), array( 'wait', '3.24.5' ) ), array( closing_row(), closing_row( CLOSING_ROCKET ) ) );
	same( 'order: WP Rocket is not the first', CLOSING_CF7, GuardNgin_Update_Plan::next()['name'] );
	unset( $GLOBALS['site_options']['_site_transient_update_plugins']->response[ CLOSING_CF7 ] );
	same( 'order: nothing else is left', CLOSING_ROCKET, GuardNgin_Update_Plan::next()['name'] );

	// The address of its package has the licence in it.
	GuardNgin_Update_Holes::turn( false );
	GuardNgin_Update_Holes::waits();
	$one = closing_points()['updates-hole-plugin-wp-rocket-3-24-4'];
	same( 'licence: the button says what comes after it', true, (bool) strpos( $one['update'][0]['confirm'], 'After that GuardNgin makes the saved pages new, one by one' ) );
	$why = GuardNgin_Update::start( 'plugin', CLOSING_ROCKET, 'person', true );
	same( 'licence: the update has begun, without the address', array( '', CLOSING_ROCKET, false ), array( $why, GuardNgin_Update::job()['name'], isset( GuardNgin_Update::job()['package'] ) ) );
	same( 'licence: it is kept nowhere, and nobody reads it', array( false, false ), array( strpos( json_encode( $GLOBALS['options'] ), 's3cr3t' ), strpos( json_encode( closing_points() ), 's3cr3t' ) ) );
	GuardNgin_Update::forget();
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/up-two' );
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
} );

group( 'closing: packages of a maker', static function () {
	foreach (
		array(
			'its server'             => array( true, 'https://wp-rocket.me/x.zip' ),
			'a part of its server'   => array( true, 'https://API.wp-rocket.me/x.zip' ),
			'without a lock'         => array( false, 'http://wp-rocket.me/x.zip' ),
			'a name that looks like' => array( false, 'https://not-wp-rocket.me/x.zip' ),
			'its name in front'      => array( false, 'https://wp-rocket.me.example.org/x.zip' ),
			'its name as a user'     => array( false, 'https://wp-rocket.me@example.org/x.zip' ),
			'a user on its server'   => array( false, 'https://a:b@wp-rocket.me/x.zip' ),
			'another port'           => array( false, 'https://wp-rocket.me:8443/x.zip' ),
			'nothing'                => array( false, '' ),
		) as $name => list( $want, $url )
	) {
		same( "maker: $name", $want, GuardNgin_Update_Holes::is_maker( CLOSING_ROCKET, $url ) );
	}
	same( 'maker: only for its own plugin', false, GuardNgin_Update_Holes::is_maker( CLOSING_CF7, 'https://wp-rocket.me/x.zip' ) );
	closing_site();
	closing_rocket( 'https://files.example.org/wp-rocket.zip' );
	same( 'maker: from somewhere else only after a click', 'click', closing_row( CLOSING_ROCKET )[0] );
} );

group( 'closing: a page cache without a licence', static function () {
	closing_site();
	$keep = (array) $GLOBALS['site_options'];
	$read = static function ( $data, $new = '' ) use ( $keep ) {
		$GLOBALS['site_options'] = $keep + ( null === $data ? array() : array( '_site_transient_wp_rocket_update_data' => $data ) );
		closing_rocket( '', $new );
		$GLOBALS['options']['active_plugins'] = array_values( array_unique( $GLOBALS['options']['active_plugins'] ) );
		$all = closing_points();
		return isset( $all['updates-hole-plugin-wp-rocket-3-24-4'] ) ? $all['updates-hole-plugin-wp-rocket-3-24-4'] : array();
	};
	$next = ' Next step: open Settings > WP Rocket, renew the licence there or enter the right one, and press Check again here. Then GuardNgin installs the new version by itself at night. Do not switch WP Rocket off: without saved pages the server has much more work with every visit, and the website can break off.';
	foreach (
		array(
			'nobody knows more'           => array( 'WP Rocket gives a new version only to a website with a valid licence.', null, '' ),
			'its server gave no answer'   => array( 'The server of WP Rocket gave this website no answer about new versions. Most often it does not know the licence.', new WP_Error( 'x', 'https://api.wp-rocket.me/s3cr3t' ), '' ),
			'the licence is over'         => array( 'The licence of WP Rocket on this website is over: it gives only version 3.23.5.1.', (object) array( 'new_version' => '3.23.5.1', 'stable_version' => '3.24.5', 'package' => 'https://api.wp-rocket.me/s3cr3t/x.zip' ), '' ),
			'a new version, no package'   => array( 'WP Rocket gives a new version only to a website with a valid licence.', null, '3.24.5' ),
		) as $name => list( $want, $data, $new )
	) {
		$one = $read( $data, $new );
		same( "page cache: $name", 0, strpos( $one['detail'], $want . $next ) );
		same( "page cache: $name, for a person, and without a button", array( 'ask', 'you', false, false ), array( $one['status'], $one['who'], isset( $one['update'] ), strpos( json_encode( $one ), 's3cr3t' ) ) );
		$say = GuardNgin_Words::look( $one['id'], $one['title'], $one['detail'] );
		same( "page cache: $name, under 'Needs you now' with its one next step", array( true, 'WP Rocket has a known hole, and its new version does not come', 'Open Settings > WP Rocket. Renew the licence there, or enter the right one.' ), array( $say['now'], $say['text'], $say['steps'][0]['text'] ) );
	}
	$r = GuardNgin_Update_Points::press( 'off|plugin:' . CLOSING_ROCKET );
	same( 'page cache: is never switched off, also not with a button that somebody invents', array( false, true, true ), array( $r['ok'], (bool) strpos( $r['message'], 'without saved pages the server has much more work' ), in_array( CLOSING_ROCKET, get_option( 'active_plugins' ), true ) ) );
	GuardNgin_Update_Holes::turn( false );
	same( 'page cache: with the switch off a button comes', true, (bool) strpos( $read( null )['detail'], 'Then this point has a button that installs the new version.' ) );

	// What was known about a hole is asked for every night. Here the list knows no version that closes it.
	$known = static function ( $ranges ) use ( $read ) {
		$GLOBALS['lists']['wp-rocket'] = $ranges;
		delete_option( GuardNgin_Holes::OPTION );
		$read( null );
		$all = preg_grep( '~^updates-hole-plugin-wp-rocket-~', array_keys( closing_points() ) );
		return closing_points()[ reset( $all ) ];
	};
	$one = $known( array( array( null, null, null, null, '1' ) ) );
	$say = GuardNgin_Words::look( $one['id'], $one['title'], $one['detail'] );
	same( 'page cache: no good version anywhere is a notice', array( 'info', 'team', false, false, 'WP Rocket has a known hole, and no new version closes it yet' ), array( $one['status'], $one['who'], isset( $one['update'] ), $say['now'], $say['text'] ) );
	same( 'page cache: and it says that GuardNgin looks again', true, (bool) strpos( $one['detail'], ' GuardNgin looks again every night, and says here what to do when there is a good version. Do not switch WP Rocket off: ' ) );
	// "Up to and with this version": its maker can have a newer one. WordPress does not know it.
	$one = $known( array( array( null, null, '3.23.5.1', 'le', '0' ) ) );
	same( 'page cache: a newer one from the maker', array( 'ask', 'you' ), array( $one['status'], $one['who'] ) );
	$GLOBALS['lists'] = array();
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/wp-rocket' );
} );

group( 'closing: a new version that WordPress does not offer', static function () {
	$say = static function ( $ranges, $file = CLOSING_CF7 ) {
		closing_site( array( '6.2.4' ), $ranges );
		unset( $GLOBALS['site_options']['_site_transient_update_plugins']->response[ CLOSING_CF7 ] );
		$GLOBALS['site_options']['_site_transient_update_plugins']->no_update[ CLOSING_CF7 ] = (object) array( 'id' => 'w.org/plugins/contact-form-7', 'slug' => 'contact-form-7', 'new_version' => '6.2.4' );
		$all = closing_points();
		$one = $all[ current( preg_grep( '~^updates-hole-plugin-contact-form-7-~', array_keys( $all ) ) ) ];
		return array( $one['status'], $one['who'], strtok( $one['detail'], '.' ), GuardNgin_Words::look( $one['id'], $one['title'], $one['detail'] )['text'] );
	};
	same( 'not offered: the list knows it', array( 'ask', 'you', 'WordPress does not offer it here', 'Contact Form 7 has a known hole, and its new version does not come' ), $say( array( array( null, null, '6.2.5', 'lt', '0' ) ) ) );
	same( 'not offered: the newest one has the hole too, so there is none. A person can still switch it off', array( 'ask', 'you', 'Next step: look for another plugin that does the same', 'Contact Form 7 has a known hole' ), $say( array( array( null, null, '6.2.4', 'le', '0' ) ) ) );
} );

/**
 * A website where each of these plugins has version 1.0 with a known hole, solved in 1.1. It is night.
 *
 * @param array $slugs Names.
 */
function closing_many( $slugs ) {
	$GLOBALS['lists']    = array();
	$GLOBALS['versions'] = array();
	$all                 = array();
	foreach ( $slugs as $slug ) {
		$GLOBALS['lists'][ $slug ]    = array( array( null, null, '1.1', 'lt', '0' ) );
		$GLOBALS['versions'][ $slug ] = holes_versions( $slug, array( '1.0', '1.1' ) );
		$all[ $slug ]                 = array( 'woocommerce' === $slug ? 'WooCommerce' : ucfirst( $slug ), '1.0', '1.1' );
	}
	update_website( $all );
	$GLOBALS['cron'] = array();
	update_night();
	update_gate();
	holes_round();
	closing_again();
	GuardNgin_Update_Holes::waits();
}

/**
 * This update was made. The plugin has the new version, and there is a line in the log.
 *
 * @param array $x    Row of GuardNgin_Update_Plan::all().
 * @param array $more What is different in the line.
 */
function closing_done( $x, $more = array() ) {
	$line = $more + array( 'kind' => 'plugin', 'name' => $x['name'], 'title' => $x['title'], 'from' => $x['from'], 'to' => $x['to'], 'start' => time() - 60, 'end' => time() - 30, 'by' => 'night', 'result' => 'updated', 'why' => '', 'killed' => false, 'pack' => '', 'sum' => '', 'copies' => false, 'hole' => true, 'slow' => '' );
	$GLOBALS['options'][ GuardNgin_Window::LOG ][ 'line' . count( GuardNgin_Window::log() ) ] = $line;
	if ( 'updated' === $line['result'] && isset( $GLOBALS['plugins'][ $x['name'] ] ) ) {
		$GLOBALS['plugins'][ $x['name'] ]['Version'] = $x['to'];
		unset( $GLOBALS['site_options']['_site_transient_update_plugins']->response[ $x['name'] ] );
	}
	GuardNgin_Update_Holes::forget();
	GuardNgin_Update_Points::forget();
}

/**
 * All updates of one night, and then a day goes by.
 *
 * @return string Names of the folders.
 */
function closing_night() {
	$did = array();
	GuardNgin_Update_Holes::forget();
	for ( $x = GuardNgin_Update_Plan::next(); $x && count( $did ) < 20; $x = GuardNgin_Update_Plan::next() ) {
		$did[] = $x['folder'];
		closing_done( $x );
	}
	foreach ( $GLOBALS['options'][ GuardNgin_Window::LOG ] as $id => $l ) {
		$GLOBALS['options'][ GuardNgin_Window::LOG ][ $id ] = array( 'start' => $l['start'] - DAY_IN_SECONDS, 'end' => $l['end'] - DAY_IN_SECONDS ) + $l;
	}
	return implode( ' ', $did );
}

group( 'closing: not everything in one night', static function () {
	$many = array( 'aa', 'bb', 'cc', 'dd', 'ee', 'woocommerce' );
	closing_many( $many );
	closing_rocket( 'https://wp-rocket.me/x.zip' );
	closing_again();
	GuardNgin_Update_Holes::waits();

	// What the page says before the first night.
	$next = GuardNgin_Schedule::next( time() + 12 * HOUR_IN_SECONDS );
	$days = static function ( $n ) use ( $next ) {
		return 'in the night of ' . wp_date( 'j F', $next + $n * DAY_IN_SECONDS );
	};
	$all  = closing_points();
	$is   = static function ( $slug, $version = '1-1' ) use ( &$all ) {
		$i = $all[ "updates-hole-plugin-$slug-$version" ];
		return array( $i['status'], $i['detail'] );
	};
	same( 'many: the rule stands once, in two sentences', array( 'ok', 'It closes up to 3 in one night, and WooCommerce and WP Rocket each get a night of their own. It looks at the pages before and after, and takes the update back when something is missing.' ), array( $all['updates-close-holes']['status'], $all['updates-close-holes']['detail'] ) );
	same( 'many: one of this night', array( 'info', 'GuardNgin updates it to 1.1 tonight.' ), $is( 'aa' ) );
	same( 'many: one of the next night', array( 'info', 'GuardNgin updates it to 1.1 ' . $days( 0 ) . '.' ), $is( 'dd' ) );
	same( 'many: the shop has its own night', array( 'info', 'GuardNgin updates it to 1.1 ' . $days( 1 ) . '.' ), $is( 'woocommerce' ) );
	same( 'many: WP Rocket is the last one. The version that solves it is another one, so that stays', array( 'info', 0, 1 ), array( $is( 'wp-rocket', '3-24-4' )[0], strpos( $is( 'wp-rocket', '3-24-4' )[1], 'GuardNgin updates it to 3.24.5 ' . $days( 2 ) . '. Solved in version 3.24.4. ' ), substr_count( $is( 'wp-rocket', '3-24-4' )[1], 'CVE-2026-125806' ) ) );
	// Nothing was compared with wordpress.org yet, and the nights are known all the same.
	$first = $GLOBALS['options'];
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['start'] = time();
	unset( $GLOBALS['options']['guardngin_update_same'] );
	GuardNgin_Update_Points::forget();
	$from = time();
	$soon = array();
	foreach ( closing_points() as $id => $i ) {
		isset( $i['soon'] ) && $soon[ substr( $id, 20, 2 ) ] = (int) round( ( $i['soon'] - $from ) / DAY_IN_SECONDS );
	}
	ksort( $soon );
	same( 'many: this version is new here, and each one has its night', array( 'aa' => 0, 'bb' => 0, 'cc' => 0, 'dd' => 1, 'ee' => 1, 'wo' => 2, 'wp' => 3 ), $soon );
	$GLOBALS['options'] = $first;
	GuardNgin_Update_Points::forget();

	same( 'many: three in the first night', 'aa bb cc', closing_night() );
	same( 'many: then the rest', 'dd ee', closing_night() );
	same( 'many: WooCommerce alone', 'woocommerce', closing_night() );
	same( 'many: WP Rocket alone, and last', 'wp-rocket', closing_night() );
	same( 'many: nothing is left', '', closing_night() );

	// The most dangerous one is WooCommerce: then it has this night.
	$rows = static function ( $names, $more = array() ) {
		$out = array();
		foreach ( $names as $name ) {
			$out[] = $more + array( 'kind' => 'plugin', 'name' => "$name/$name.php", 'title' => $name, 'folder' => $name, 'active' => true, 'from' => '1.0', 'to' => '1.1', 'hole' => true, 'how' => 'auto', 'why' => '', 'start' => 0 );
		}
		return $out;
	};
	$at   = static function ( $rows ) {
		return implode( ' ', array_map( static function ( $x ) {
			return $x['folder'] . ( 'auto' === $x['how'] ? '' : ( isset( $x['night'] ) ? '+' . $x['night'] : ' waits' ) );
		}, GuardNgin_Update_Holes::nights( $rows ) ) );
	};
	$GLOBALS['options'][ GuardNgin_Window::LOG ] = array();
	same( 'nights: WooCommerce is the first one', 'woocommerce aa+1 bb+1 cc+1 dd+2', $at( $rows( array( 'woocommerce', 'aa', 'bb', 'cc', 'dd' ) ) ) );
	same( 'nights: WooCommerce in the middle does not hold the others up', 'aa woocommerce+1 bb cc dd+2', $at( $rows( array( 'aa', 'woocommerce', 'bb', 'cc', 'dd' ) ) ) );
	same( 'nights: WP Rocket is the first one, and goes last', 'wp-rocket+2 aa woocommerce+1', $at( $rows( array( 'wp-rocket', 'aa', 'woocommerce' ) ) ) );
	same( 'nights: WP Rocket and nothing else', 'wp-rocket', $at( $rows( array( 'wp-rocket' ) ) ) );
	same( 'nights: no normal update beside it', 'woocommerce aa waits', $at( array_merge( $rows( array( 'woocommerce' ) ), $rows( array( 'aa' ), array( 'hole' => false ) ) ) ) );

	// What has been done in this night.
	$one = $rows( array( 'zz' ) )[0];
	$two = $rows( array( 'aa', 'bb', 'woocommerce' ) );
	foreach (
		array(
			'nothing'                     => array( 'aa bb woocommerce+1', array() ),
			'two by GuardNgin'            => array( 'aa bb+1 woocommerce+2', array( array(), array() ) ),
			'three by GuardNgin'          => array( 'aa+1 bb+1 woocommerce+2', array( array(), array(), array() ) ),
			'three by a person'           => array( 'aa bb woocommerce+1', array_fill( 0, 3, array( 'by' => 'person' ) ) ),
			'three that were taken back'  => array( 'aa+1 bb+1 woocommerce+2', array_fill( 0, 3, array( 'result' => 'back' ) ) ),
			'three that never began'      => array( 'aa bb woocommerce+1', array_fill( 0, 3, array( 'result' => 'failed' ) ) ),
			'three yesterday'             => array( 'aa bb woocommerce+1', array_fill( 0, 3, array( 'start' => time() - DAY_IN_SECONDS ) ) ),
			'WP Rocket'                   => array( 'aa+1 bb+1 woocommerce+2', array( array( 'name' => CLOSING_ROCKET ) ) ),
		) as $name => list( $want, $lines )
	) {
		$GLOBALS['options'][ GuardNgin_Window::LOG ] = array();
		foreach ( $lines as $more ) {
			closing_done( $one, $more );
		}
		same( "nights: $name so far", $want, $at( $two ) );
	}
	$GLOBALS['options'][ GuardNgin_Window::LOG ] = array();
	closing_done( $one, array( 'hole' => false ) );
	same( 'nights: a normal update so far, so WooCommerce has to wait', 'aa woocommerce+1', $at( $rows( array( 'aa', 'woocommerce' ) ) ) );

	// By day: the night that has ended is over, and the next one is the coming one.
	$zone = array( $GLOBALS['zone'], $GLOBALS['options']['timezone_string'] );
	foreach ( DateTimeZone::listIdentifiers() as $z ) {
		$GLOBALS['zone']                       = $z;
		$GLOBALS['options']['timezone_string'] = $z;
		if ( ! GuardNgin_Schedule::is_quiet() ) {
			break;
		}
	}
	$from = static function () use ( $rows ) {
		return wp_list_pluck( GuardNgin_Update_Holes::nights( $rows( array( 'woocommerce', 'aa' ) ) ), 'start' );
	};
	$next = GuardNgin_Schedule::next();
	$GLOBALS['options'][ GuardNgin_Window::LOG ] = array();
	same( 'nights: by day, nothing was done in the last night', array( 0, $next + DAY_IN_SECONDS ), $from() );
	closing_done( $one );
	same( 'nights: by day, one was closed in the last night', array( $next, 0 ), $from() );
	list( $GLOBALS['zone'], $GLOBALS['options']['timezone_string'] ) = $zone;

	// A person does not have to wait for a night, and does not have to know a command.
	closing_many( $many );
	$all = closing_points();
	$hit = array();
	foreach ( $many as $slug ) {
		$i            = $all[ "updates-hole-plugin-$slug-1-1" ] + array( 'update' => array( array( 'text' => '', 'item' => '', 'confirm' => '', 'about' => '' ) ) );
		$hit[ $slug ] = array( $i['status'], count( $i['update'] ), $i['update'][0]['text'], $i['update'][0]['item'], 0 === strpos( $i['update'][0]['confirm'], $i['update'][0]['about'] . ' comes in place of ' ) );
	}
	$want = array();
	foreach ( $many as $slug ) {
		$want[ $slug ] = array( 'info', 1, 'Update now', "install|plugin:$slug/$slug.php", true );
	}
	same( 'now: each hole that waits for its night has the button', $want, $hit );
	$keep = $GLOBALS['options']['guardngin_results'];
	$html = gn_board( $all['updates-hole-plugin-dd-1-1'], $all['updates-hole-plugin-ee-1-1'] );
	$item = explode( '</li>', substr( $html, strpos( $html, 'Known security hole: Dd 1.0' ) ) )[0];
	same( 'now: it stands beside the date, and a screen reader says for which plugin', array( 1, 1, 1 ), array( substr_count( $item, 'GuardNgin updates it to 1.1 ' . $days( 0 ) . '.' ), substr_count( $item, '>Update now<span class="screen-reader-text">: Dd 1.1</span></button>' ), substr_count( $item, 'data-item="install|plugin:dd/dd.php"' ) ) );
	$GLOBALS['options']['guardngin_results'] = $keep;
	GuardNgin_Update_Points::forget();
	$db                = $GLOBALS['wpdb'];
	$server            = $GLOBALS['server'];
	$GLOBALS['wpdb']   = new class() extends Fake_Db {
		public $base_prefix = 'wp_';
		public function get_results( $q = null ) {
			return array(); // The plugin has no tables.
		}
	};
	$GLOBALS['server'] = static function ( $url, $args ) use ( $server ) {
		$sums = array( 'dd.php' => array( 'md5' => md5_file( WP_PLUGIN_DIR . '/dd/dd.php' ), 'sha256' => 'x' ) );
		return strpos( $url, '/plugin-checksums/dd/1.0.json' ) ? array( 'code' => 200, 'headers' => array(), 'body' => json_encode( array( 'plugin' => 'dd', 'version' => '1.0', 'files' => $sums ) ) ) : $server( $url, $args );
	};
	GuardNgin_Job::clock( 0 ); // One step in each request. The next one would pack the version of now.
	same( 'now: nothing stops the click', null, GuardNgin_Update_Points::press( $all['updates-hole-plugin-dd-1-1']['update'][0]['item'] ) );
	GuardNgin_Job::clock( null );
	$GLOBALS['wpdb']   = $db;
	$GLOBALS['server'] = $server;
	$job               = GuardNgin_Update::job();
	same( 'now: the click is the one of every other button', array( 'dd/dd.php', 'person', true, '1.1' ), $job ? array( $job['name'], $job['by'], $job['hole'], $job['to'] ) : array() );
	GuardNgin_Update::forget();
	closing_done( array_column( GuardNgin_Update_Plan::all(), null, 'name' )['dd/dd.php'], array( 'by' => 'person' ) );
	same( 'now: and the night still has its three', 'aa bb cc', closing_night() );

	// The click looks again: the page can be hours old.
	$press = static function ( $item, $by = 'person' ) use ( $server, $db ) {
		GuardNgin_Update_Points::forget();
		$GLOBALS['wpdb']   = new class() extends Fake_Db {
			public $base_prefix = 'wp_';
			public function get_results( $q = null ) {
				return array();
			}
		};
		$GLOBALS['server'] = static function ( $url, $args ) use ( $server ) {
			return strpos( $url, '/plugin-checksums/' ) ? array( 'code' => 200, 'headers' => array(), 'body' => json_encode( array( 'plugin' => 'dd', 'version' => '1.0', 'files' => array( 'dd.php' => array( 'md5' => md5_file( WP_PLUGIN_DIR . '/dd/dd.php' ), 'sha256' => 'x' ) ) ) ) ) : $server( $url, $args );
		};
		GuardNgin_Job::clock( 0 );
		$r = GuardNgin_Update_Points::press( $item, $by );
		GuardNgin_Job::clock( null );
		$GLOBALS['wpdb']   = $db;
		$GLOBALS['server'] = $server;
		return array( $r ? $r['message'] : '', (bool) GuardNgin_Update::job() );
	};
	$item  = 'install|plugin:dd/dd.php';
	$small = static function ( $is ) {
		$GLOBALS['options']['guardngin_results']['php']['items'] = array( GuardNgin_Tools::item( 'php-memory', $is ? 'ask' : 'ok', 'x' ) );
	};
	$no    = array(
		'memory' => 'PHP has too little memory on this website. The area "PHP" says what to do. After that press "Check and fix", and then this button again.',
		'backup' => 'There is no complete backup yet. Make a complete backup in UpdraftPlus and wait until it is finished. Then press the button again.',
	);
	closing_many( $many );
	$kept = $GLOBALS['options']['updraft_backup_history'];
	$small( true );
	same( 'again: PHP has too little memory by now, so nothing is installed', array( 'Nothing was installed. ' . $no['memory'], false ), $press( $item ) );
	same( 'again: that is no line in History, and no try', array( array(), array() ), array( GuardNgin_Update::bads(), GuardNgin_Window::log() ) );
	$small( false );
	unset( $GLOBALS['options']['updraft_backup_history'] );
	same( 'again: there is no backup by now', array( 'Nothing was installed. ' . $no['backup'], false ), $press( $item ) );
	$big = closing_points()['updates-hole-plugin-dd-1-1']['update'][0]['item'];
	same( 'again: the big button has said that, so it goes on', array( $item . '|told-backup', '', true ), array_merge( array( $big ), $press( $big ) ) );
	same( 'again: what has begun is not stopped', array( '', true ), $press( $item ) );
	GuardNgin_Update::forget();
	$small( true );
	same( 'again: it has not said the other one', array( 'Nothing was installed. ' . $no['memory'], false ), $press( $big ) );
	same( 'again: both', array( 'Nothing was installed. ' . $no['memory'] . ' ' . $no['backup'], false ), $press( $item ) );
	$two = closing_points()['updates-hole-plugin-dd-1-1'];
	same( 'again: when both are wrong, the big button says both, and goes on', array( 1, $item . '|told-memory-backup', '', true ), array_merge( array( substr_count( $two['detail'], ' Why not by itself: there is no complete backup yet. Also: PHP has too little memory on this website. ' ), $two['update'][0]['item'] ), $press( $two['update'][0]['item'] ) ) );
	GuardNgin_Update::forget();
	closing_done( array_column( GuardNgin_Update_Plan::all(), null, 'name' )['dd/dd.php'], array( 'by' => 'person', 'active' => true, 'data' => '' ) );
	same( 'again: the answer for a click whose request died knows the button too', true, GuardNgin_Update_Points::after( $item . '|told-memory-backup' )['ok'] );
	closing_many( $many );
	$kept = $GLOBALS['options']['updraft_backup_history']; // join 1517: the one from before is older than these files when the computer was busy.
	$small( true );
	unset( $GLOBALS['options']['updraft_backup_history'] );
	same( 'again: the command line does not ask', array( '', true ), $press( $item, 'command' ) );
	GuardNgin_Update::forget();
	// But it says so, in one line. The stub has no list of wordpress.org for this plugin, so the command ends soon after that.
	class_exists( 'GuardNgin_CLI', false ) || require GUARDNGIN_DIR . 'includes/class-guardngin-cli.php'; // lane at-once: its lock().
	class_exists( 'GuardNgin_Update_CLI', false ) || require GUARDNGIN_DIR . 'includes/class-guardngin-update-cli.php';
	$warns = static function ( $what = 'plugin:dd/dd.php' ) {
		GuardNgin_Update_Points::forget();
		GuardNgin_Update_Holes::forget();
		GuardNgin_Update::forget();
		WP_CLI::$out = '';
		try {
			( new GuardNgin_Update_CLI() )->install( array( $what ) );
			$end = 'done';
		} catch ( Exception $e ) {
			$end = 'error';
		}
		GuardNgin_Update::forget();
		return array( preg_match_all( '~^Warning: (.*)$~m', WP_CLI::$out, $m ) ? $m[1] : array(), $end );
	};
	$goes  = '. This command goes on all the same.';
	same( 'again: the command line warns, one line for both', array( array( 'PHP has too little memory on this website. Also: there is no complete backup yet' . $goes ), 'error' ), $warns() );
	same( 'again: not for something that is not there', array( array(), 'error' ), $warns( 'plugin:zz/zz.php' ) );
	$small( false );
	same( 'again: the command line warns, only the backup', array( array( 'There is no complete backup yet' . $goes ), 'error' ), $warns() );
	$GLOBALS['options']['updraft_backup_history'] = $kept;
	same( 'again: the command line has nothing to say', array( array(), 'error' ), $warns() );
	$small( true );
	same( 'again: the command line warns, only the memory', array( array( 'PHP has too little memory on this website' . $goes ), 'error' ), $warns() );
	$small( false );
	same( 'again: all is right', array( '', true ), $press( $item ) );
	GuardNgin_Update::forget();

	// "... plugins have a new version": without what GuardNgin does by itself.
	$list = static function () {
		GuardNgin_Update_Points::forget();
		$all = closing_points();
		return isset( $all['updates-plugins'] ) ? array( $all['updates-plugins']['title'], $all['updates-plugins']['detail'] ) : null;
	};
	closing_many( array( 'aa', 'bb' ) );
	same( 'list: nothing is left, so the point is not there', null, $list() );
	$GLOBALS['options']['guardngin_results']['php']['items'] = array( GuardNgin_Tools::item( 'php-memory', 'ask', 'x' ) );
	same( 'list: also while it waits', null, $list() );
	update_gate();
	closing_site( array( '6.2.4', '6.2.5', '6.2.7' ), array(), array( 'up-two' => array( 'Second', '1.0', '1.1' ) ) );
	same( 'list: only the normal one', array( 'Plugin updates: 1', 'Second 1.0 > 1.1. Update one at a time and look at the site after each one.' ), array( $list()[0], substr( $list()[1], 0, 75 ) ) );
	$kept = $GLOBALS['options']['updraft_backup_history'];
	unset( $GLOBALS['options']['updraft_backup_history'] );
	same( 'list: a person has to do both', 'Plugin updates: 2', $list()[0] );
	$GLOBALS['options']['updraft_backup_history'] = $kept;
	GuardNgin_Update_Holes::turn( false );
	same( 'list: also when the switch is off', 'Plugin updates: 2', $list()[0] );
	GuardNgin_Update_Holes::turn( true );
	$step = array_flip( GuardNgin_Check_Updates::steps() );
	same( 'list: the holes are asked for first, so the first check knows it too', true, $step['ask_list'] < $step['compare'] && $step['compare'] < $step['holes'] );

	// The first page names them: they are still open.
	$next = GuardNgin_Schedule::is_quiet() ? time() : GuardNgin_Schedule::next();
	$row  = static function ( $soon ) {
		$all = array();
		foreach ( $soon as $n => $time ) {
			$all[] = GuardNgin_Tools::item( "updates-hole-plugin-x$n-1", 'info', "Known security hole: X$n 1.0", 'GuardNgin updates it. Number of the hole: CVE-2026-1.' ) + ( null === $time ? array() : array( 'soon' => $time ) );
		}
		$html = gn_board( ...$all );
		preg_match( '~<h2>Notice</h2></div><div class="gn-card gn-list"><a class="gn-row" href="#area-updates">.*?<b>(.*?)</b>(?: <span>(.*?)</span>)?</span>~s', $html, $m );
		preg_match( '~data-key="area-updates"[^>]*><summary>.*?</summary>~s', $html, $a );
		return array( wp_strip_all_tags( isset( $m[1] ) ? $m[1] : '' ), isset( $m[2] ) ? html_entity_decode( $m[2] ) : '', (int) strpos( $a[0], 'GuardNgin is on it' ) > 0, substr_count( $html, 'CVE-2026-1' ) );
	};
	$keep = $GLOBALS['options']['guardngin_results'];
	$day  = static function ( $n ) use ( $next ) {
		return 'in the night of ' . wp_date( 'j F', $next + $n * DAY_IN_SECONDS );
	};
	$say  = 'GuardNgin closes ';
	foreach (
		array(
			array( array( null ), array( '', '', false, 1 ) ),
			array( array( $next ), array( $say . '1 known security hole by itself tonight', '', true, 0 ) ),
			array( array( $next + DAY_IN_SECONDS ), array( $say . '1 known security hole by itself ' . $day( 1 ), '', true, 0 ) ),
			array( array( $next, $next ), array( $say . '2 known security holes by itself tonight', '', true, 0 ) ),
			array( array( $next, $next + 3 * DAY_IN_SECONDS, $next + DAY_IN_SECONDS ), array( $say . '3 known security holes by itself, the last one ' . $day( 3 ), '', true, 0 ) ),
			array( array( 0 ), array( $say . '1 known security hole by itself', 'It waits at this moment, and the area "Updates" says why.', true, 0 ) ),
			array( array( 0, 0 ), array( $say . '2 known security holes by itself', 'They wait at this moment, and the area "Updates" says why.', true, 0 ) ),
			array( array( 0, $next ), array( $say . '2 known security holes by itself', 'Some of them wait at this moment, and the area "Updates" says why.', true, 0 ) ),
		) as $n => $x
	) {
		same( "row: $n", $x[1], $row( $x[0] ) );
	}
	same( 'row: a click on it opens the area', 1, substr_count( file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' ), "e.target.closest( 'a[href^=\"#area-\"]' )" ) );
	// As long as a known hole is open, the top is calm and does not smile. gn_top() is in another part.
	$top  = static function ( ...$items ) {
		// The sign, or the number of things to do.
		preg_match( '~<div class="gn-ring".*?</svg><span>(?:<svg class="gn-)?(\w+).*?<h1[^>]*>(.*?)</h1>~s', gn_board( ...$items ), $m );
		return array( $m[1], html_entity_decode( $m[2] ) );
	};
	$t    = 'GuardNgin_Tools';
	$calm = array( 'ic', 'Nothing to do' );
	$hole = $t::item( 'updates-hole-plugin-x-1', 'info', 'Known security hole: X 1.0', 'x' );
	same( 'top: GuardNgin closes the hole by itself', $calm, $top( $hole + array( 'soon' => $next ) ) );
	same( 'top: nobody can close it now', $calm, $top( $hole + array( 'who' => 'team' ) ) );
	same( 'top: no hole', array( 'face', 'All caught up!' ), $top( $t::item( 'updates-holes', 'ok', 'No known security holes in 9 that could be compared', 'x' ), $t::item( 'updates-holes-unlisted', 'info', 'Not in the list of known holes: 1', 'x' ), $t::item( 'updates-close-holes', 'ok', 'GuardNgin closes known security holes by itself', 'x' ) ) );
	same( 'top: a person has to close it', array( '1', '1 thing to do' ), $top( array( 'status' => 'ask', 'who' => 'you' ) + $hole ) );
	$GLOBALS['options']['guardngin_results'] = $keep;
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/up-two' );
	same( 'date: another year has its number', array( '3 January', '3 January 2020' ), array( str_replace( wp_date( 'j F' ), '3 January', GuardNgin_Update_Points::day( time() ) ), GuardNgin_Update_Points::day( strtotime( '2020-01-03 12:00 UTC' ) ) ) );

	// Not when the reason to wait is one that a click does not change.
	$can = static function () {
		GuardNgin_Update_Points::forget();
		$all = closing_points();
		return array( $all['updates-hole-plugin-aa-1-1']['status'], isset( $all['updates-hole-plugin-aa-1-1']['update'] ) );
	};
	closing_many( $many );
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['start'] = time() - HOUR_IN_SECONDS;
	same( 'now: also when this version is new here', array( 'info', true ), $can() );
	$GLOBALS['options']['guardngin_results']['php']['items'] = array( GuardNgin_Tools::item( 'php-memory', 'ask', 'x' ) );
	same( 'now: and then not with too little memory', array( 'info', false ), $can() );
	$i = closing_points()['updates-hole-plugin-aa-1-1'];
	same( 'now: and then the reason stands there, not the night', array( 'GuardNgin updates it to 1.1 later, because PHP has too little memory on this website.', 0 ), array( $i['detail'], $i['soon'] ) );
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['start'] = time() - 2 * DAY_IN_SECONDS;
	same( 'now: not with too little memory', array( 'info', false ), $can() );
	update_gate();
	same( 'now: with enough of it again', array( 'info', true ), $can() );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'days' => array( '01-01..12-31' => 'Sale' ) );
	same( 'now: also on a day without updates', array( 'info', true ), $can() );
	unset( $GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ], $GLOBALS['options']['updraft_backup_history'] );
	$can = $can();
	$all = closing_points()['updates-hole-plugin-aa-1-1'];
	same( 'now: without a backup it is the button with the reason, as before', array( 'ask', true, 'Update Aa now', true ), array_merge( $can, array( $all['update'][0]['text'], (bool) strpos( $all['detail'], 'Why not by itself: there is no complete backup yet.' ) ) ) );
	$x = array( 'goal' => '', 'why' => 'x' );
	update_gate();
	same( 'now: not before the version is known, and not with large tables and no new backup', array( true, false, false ), array( GuardNgin_Update_Holes::at_once( $x ), GuardNgin_Update_Holes::at_once( array( 'goal' => 'ask' ) + $x ), GuardNgin_Update_Holes::at_once( array( 'why' => GuardNgin_Update_Plan::LATER['large'] ) + $x ) ) );

	closing_many( $many );
	same( 'many: a click is not stopped', array( 'wait', '' ), array( closing_row( 'dd/dd.php' )[0], GuardNgin_Update::start( 'plugin', 'dd/dd.php', 'person', true ) ) );
	GuardNgin_Update::forget();

	// It takes more nights than the three after which a person has to look. As long as it goes on, nobody has to.
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['start'] = time() - 9 * DAY_IN_SECONDS;
	foreach ( $many as $slug ) {
		$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['files'][ "$slug/$slug.php" ]['first'] = time() - 5 * DAY_IN_SECONDS;
	}
	$is = static function () {
		GuardNgin_Update_Points::forget();
		$all = closing_points();
		return array( $all['updates-hole-plugin-aa-1-1']['status'], $all['updates-hole-plugin-ee-1-1']['status'] );
	};
	$GLOBALS['options'][ GuardNgin_Window::LOG ] = array();
	same( 'many: no night has closed anything, so a person has to look', array( 'ask', 'ask' ), $is() );
	same( 'many: and reads why', true, (bool) strpos( closing_points()['updates-hole-plugin-ee-1-1']['detail'], 'Why not by itself: it did not happen in the last 3 nights.' ) );
	closing_done( $one, array( 'start' => time() - DAY_IN_SECONDS, 'end' => time() - DAY_IN_SECONDS ) );
	same( 'many: one was closed in the last night, so it goes on', array( 'info', 'info' ), $is() );
	foreach ( array_merge( $many, array( 'wp-rocket' ) ) as $slug ) {
		GuardNgin_Pack::clear( WP_PLUGIN_DIR . "/$slug" );
	}
} );

group( 'closing: a day without updates', static function () {
	$day = static function ( $days, $common = 1 ) {
		closing_site();
		$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'days' => $days, 'common' => $common );
		GuardNgin_Update_Holes::forget();
		GuardNgin_Update_Points::forget();
		return closing_row()[0];
	};
	$here  = ( new DateTimeImmutable( '@' . time() ) )->setTimezone( GuardNgin_Schedule::here() );
	$later = $here->modify( '+40 days' )->format( 'm-d' );
	same( 'day: none', 'auto', $day( array() ) );
	same( 'day: another one', 'auto', $day( array( $later => 'Sale' ) ) );
	same( 'day: a person has set it, so the hole waits', 'wait', $day( array( '01-01..12-31' => 'Sale' ) ) );
	$all = closing_points();
	same( 'day: the hole says it', array( 'info', 0 ), array( $all['updates-hole-plugin-contact-form-7-6-2-5']['status'], strpos( $all['updates-hole-plugin-contact-form-7-6-2-5']['detail'], 'GuardNgin updates it to 6.2.5 later, because a person has set a day without updates: Sale.' ) ) );
	same( 'day: the switch says it', array( 'info', true ), array( $all['updates-close-holes']['status'], (bool) strpos( $all['updates-close-holes']['detail'], ' It waits at this moment, because a person has set a day without updates: Sale.' ) ) );
	// A person sets it on the command line, and takes it out again.
	$day( array() );
	class_exists( 'GuardNgin_CLI', false ) || require GUARDNGIN_DIR . 'includes/class-guardngin-cli.php'; // lane at-once: its lock().
	class_exists( 'GuardNgin_Update_CLI', false ) || require GUARDNGIN_DIR . 'includes/class-guardngin-update-cli.php';
	$cli = new GuardNgin_Update_CLI();
	$is  = $here->format( 'm-d' ) . '..' . $here->modify( '+2 days' )->format( 'm-d' );
	$now = static function () {
		GuardNgin_Update_Holes::forget();
		GuardNgin_Update_Points::forget();
		return closing_row()[0];
	};
	WP_CLI::$out = '';
	$cli->days( array(), array( 'add' => $is, 'name' => 'Sale' ) );
	same( 'day: the command line sets it, and shows only the days that count', array( str_pad( $is, 24 ) . 'Sale', 'wait' ), array( WP_CLI::$out, $now() ) );
	$cli->days( array(), array( 'remove' => $is ) );
	same( 'day: and takes it out', 'auto', $now() );
	try {
		$cli->days( array(), array( 'common' => 'off' ) );
		$no = '';
	} catch ( Exception $e ) {
		$no = substr( $e->getMessage(), 0, 50 );
	}
	same( 'day: the days of every website are about normal updates', 'This version of GuardNgin installs only versions t', $no );
	$day( array( '01-01..12-31' => 'Sale' ) );
	same( 'day: a click is not stopped', '', GuardNgin_Update::start( 'plugin', CLOSING_CF7, 'person', true ) );
	GuardNgin_Update::forget();
} );

group( 'closing: WP Rocket was not ready in time', static function () {
	closing_site();
	unset( $GLOBALS['site_options']['_site_transient_update_plugins']->response[ CLOSING_CF7 ] );
	closing_rocket( 'https://wp-rocket.me/x.zip' );
	closing_again();
	same( 'not ready: it goes by itself', array( 'auto', '3.24.5' ), closing_row( CLOSING_ROCKET ) );
	// What the window says about it, in the log line that it writes.
	$slow = new ReflectionProperty( 'GuardNgin_Window', 'slow' );
	PHP_VERSION_ID < 80100 && $slow->setAccessible( true );
	$try  = static function () use ( $slow ) {
		update_open( array( 'until' => time() + 20, 'kind' => 'plugin', 'name' => CLOSING_ROCKET, 'title' => 'WP Rocket', 'active' => true ) );
		$r = GuardNgin_Window::work( 5 );
		GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
		GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/up-test' );
		$line = array( 'kind' => 'plugin', 'name' => CLOSING_ROCKET, 'title' => 'WP Rocket', 'from' => '3.23.5.1', 'to' => '3.24.5', 'start' => time() - 60, 'end' => time() - 30, 'by' => 'night', 'hole' => true, 'result' => 'back', 'why' => $r['why'], 'killed' => false, 'undo' => false, 'active' => true, 'data' => '', 'pack' => '', 'sum' => '', 'copies' => false, 'slow' => $slow->getValue() );
		GuardNgin_Update::ended( 'dddddddddddd', $line );
		GuardNgin_Update_Holes::forget();
		GuardNgin_Update_Points::forget();
		return $line;
	};
	$week = static function () {
		$GLOBALS['options'][ GuardNgin_Update::BAD ][ 'plugin:' . CLOSING_ROCKET ]['time'] -= 8 * DAY_IN_SECONDS;
		return closing_row( CLOSING_ROCKET )[0];
	};
	$line = $try();
	same( 'not ready: once, so it waits', array( 'wait', 'its own work after the update was not ready in time. GuardNgin tries once more after 7 days' ), array_values( array_intersect_key( array_column( GuardNgin_Update_Plan::all(), null, 'name' )[ CLOSING_ROCKET ], array( 'how' => 1, 'why' => 1 ) ) ) );
	same( 'not ready: a person who pressed the button reads it', 'WP Rocket has version 3.23.5.1 again: it was not ready in time. The website is as before.', GuardNgin_Update::told( $line )['message'] );
	same( 'not ready: after a week it is tried once more', 'auto', $week() );
	$try();
	same( 'not ready: twice, so a person has to', 'click', closing_row( CLOSING_ROCKET )[0] );
	same( 'not ready: not again every week', array( 'click', 'click' ), array( $week(), $week() ) );
	GuardNgin_Update::not_started( array( 'kind' => 'plugin', 'name' => CLOSING_ROCKET, 'to' => '3.24.5' ), GuardNgin_Window::BUSY[0] );
	same( 'not ready: also when something else came between', 'click', closing_row( CLOSING_ROCKET )[0] );
	$one = closing_points()['updates-hole-plugin-wp-rocket-3-24-4'];
	same( 'not ready: the point has the button and the reason', array( 'ask', 'you', 'install|plugin:' . CLOSING_ROCKET, true ), array( $one['status'], $one['who'], $one['update'][0]['item'], (bool) strpos( $one['detail'], 'Why not by itself: its own work after the update was not ready in time in 2 tries.' ) ) );
	$GLOBALS['site_options']['_site_transient_update_plugins']->response[ CLOSING_ROCKET ]->new_version = '3.24.6';
	closing_again();
	same( 'not ready: the next version has its own tries', array( 'auto', '3.24.6' ), closing_row( CLOSING_ROCKET ) );
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/wp-rocket' );
} );

// 1.5.16.2: two real updates were taken back, and nobody had asked the page.
group( 'closing: the test after an update has its own time', static function () {
	closing_site();
	$slow  = new ReflectionProperty( 'GuardNgin_Window', 'slow' );
	$clock = new ReflectionProperty( 'GuardNgin_Job', 'clock' );
	PHP_VERSION_ID < 80100 && $slow->setAccessible( true );
	PHP_VERSION_ID < 80100 && $clock->setAccessible( true );
	$keep = array( isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null, $clock->getValue() );
	$page = '<html><body>' . str_repeat( 'word ', 100 ) . '</body></html>';
	$good = array( 'code' => 200, 'headers' => array( 'x-guardngin-loaded' => 'yes' ), 'body' => $page );
	$at   = WP_PLUGIN_DIR . '/up-test/x.php';
	$GLOBALS['options']['active_plugins'][] = 'up-test/x.php';
	$judge = static function ( $server, $until = 200 ) use ( $slow, $clock, $good ) {
		$urls   = array( 'home' => home_url( '/' ), 'phone' => home_url( '/' ) );
		$before = array();
		$GLOBALS['server'] = static function () use ( $good ) {
			return $good;
		};
		GuardNgin_Job::clock( null );
		foreach ( $urls as $name => $url ) {
			$before[ $name ] = GuardNgin_Update_Pages::look( $name, $url );
		}
		update_open( array( 'until' => time() + $until, 'kind' => 'plugin', 'name' => 'up-test/x.php', 'title' => 'Up', 'active' => true, 'network' => false ) );
		$GLOBALS['tried']  = array();
		$GLOBALS['server'] = static function ( $url, $args ) use ( $server ) {
			$GLOBALS['tried'][] = (int) $args['timeout'];
			return $server( count( $GLOBALS['tried'] ), $args );
		};
		$clock->setValue( null, array( microtime( true ) - 25, GuardNgin_Job::SOFT ) ); // Unpacking has used all the time of this request.
		$why = GuardNgin_Window::judge( $before, $urls );
		GuardNgin_Job::clock( null );
		return array( $why, $slow->getValue() );
	};
	$dead = new WP_Error( 'x', 'cURL error 7: Connection refused' );
	$late = new WP_Error( 'x', 'cURL error 28: Operation timed out' );

	try {
		same( 'own time: every page is asked, and the update stays', array( array( '', '' ), array( 30, 10 ) ), array( $judge( static function () use ( $good ) {
			return $good;
		} ), $GLOBALS['tried'] ) );
		same( 'own time: no answer, and then one', array( array( '', '' ), 5 ), array( $judge( static function ( $n ) use ( $good, $dead ) {
			return $n < 4 ? $dead : $good;
		} ), count( $GLOBALS['tried'] ) ) );
		same( 'own time: the second page too', array( '', '' ), $judge( static function ( $n ) use ( $good, $dead ) {
			return 2 === $n ? $dead : $good;
		} ) );
		// Which version answers? The folder says it.
		$new = static function () use ( $at ) {
			return 'new' === @file_get_contents( $at );
		};
		same( 'no answer: only with the new version: it goes back, and is not away for good', array( array( 'the home page gives no answer', 'silent' ), 6 ), array( $judge( static function () use ( $good, $dead, $new ) {
			return $new() ? $dead : $good;
		} ), count( $GLOBALS['tried'] ) ) );
		same( 'no answer: the version before neither', array( 'the home page gives no answer, and the version before did not work at this moment either', 'unknown' ), $judge( static function () use ( $dead ) {
			return $dead;
		} ) );
		same( 'too long: the version before too', array( 'the website was slow, not the new version', 'website' ), $judge( static function () use ( $late ) {
			return $late;
		} ) );
		same( 'too long: only the new version, so it is its fault, as before', array( 'the home page needs too long', '' ), $judge( static function () use ( $good, $late, $new ) {
			return $new() ? $late : $good;
		} ) );
		same( 'a PHP error is no silence', array( array( 'the home page ends with a PHP error', '' ), 2 ), array( $judge( static function () use ( $new, $good ) {
			return $new() ? array( 'code' => 500, 'headers' => array(), 'body' => '' ) : $good;
		} ), count( $GLOBALS['tried'] ) ) );
		// The database step, with the answer of a new version that is ready.
		update_open( array( 'until' => time() + 200, 'kind' => 'plugin', 'name' => 'up-test/x.php', 'title' => 'Up', 'active' => true ) );
		$GLOBALS['server'] = static function ( $url ) {
			return array( 'code' => 200, 'headers' => array(), 'body' => strpos( $url, 'guardngin_step=' ) ? '{"guardngin":"abcdefghijkl","how":"none","why":""}' : '' );
		};
		$clock->setValue( null, array( microtime( true ) - 25, GuardNgin_Job::SOFT ) );
		same( 'own time: the database step is asked too', 'none', GuardNgin_Window::work( 1 )['how'] );
	} finally {
		GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
		GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/up-test' );
		$GLOBALS['server'] = $keep[0];
		$clock->setValue( null, $keep[1] );
	}

	// What an older version has noted.
	closing_site();
	closing_again();
	$x   = array_column( GuardNgin_Update_Plan::all(), null, 'name' )[ CLOSING_CF7 ];
	$old = static function ( $why, $slow = false ) use ( $x ) {
		unset( $GLOBALS['options'][ GuardNgin_Update::BAD ] );
		closing_done( $x, array( 'result' => 'back', 'why' => $why, 'slow' => $slow ) );
		$log = GuardNgin_Window::log();
		GuardNgin_Update::ended( 'cccccccccccc', end( $log ) );
		closing_again();
		return closing_row()[0];
	};
	same( 'old note: nobody had asked the page, so it is tried again in the same night', array( 'auto', 'auto' ), array( $old( 'the home page on a phone gives no answer' ), $old( 'the home page gives no answer' ) ) );
	$log = GuardNgin_Window::log();
	$GLOBALS['options'][ GuardNgin_Window::LOG ] = array( 'aaaaaaaaaaab' => end( $log ), 'aaaaaaaaaaac' => end( $log ) );
	closing_again();
	same( 'old note: two of them do not end the night', array( false, 'auto' ), array( GuardNgin_Update_Plan::site()['stop'], closing_row()[0] ) );
	same( 'old note: a real reason stays', array( 99, 'the home page is white' ), ( static function () use ( $old, $x ) {
		$old( 'the home page is white' );
		$bad = GuardNgin_Update::bads()[ 'plugin:' . $x['name'] ];
		return array( $bad['tries'], $bad['why'] );
	} )() );
	$old( 'the home page gives no answer', 'unknown' );
	$bad = GuardNgin_Update::is_bad( 'plugin', $x['name'], $x['to'] );
	same( 'new note: it waits, and not for good', array( 1, true, 'wait' ), array( $bad['tries'], $bad['slow'], closing_row()[0] ) );
	$GLOBALS['options'][ GuardNgin_Update::BAD ][ 'plugin:' . $x['name'] ]['time'] -= 8 * DAY_IN_SECONDS;
	$GLOBALS['options'][ GuardNgin_Window::LOG ] = array();
	closing_again();
	same( 'new note: after a week it is tried again', 'auto', closing_row()[0] );
	// 1.5.18: silent while the version before answers. Each try closes the website for some minutes.
	unset( $GLOBALS['options'][ GuardNgin_Update::BAD ] );
	$got = array();
	for ( $n = 0; $n < 3; $n++ ) {
		$line = array( 'kind' => 'plugin', 'name' => $x['name'], 'title' => $x['title'], 'from' => $x['from'], 'to' => $x['to'], 'start' => time() - 60, 'end' => time() - 30, 'by' => 'night', 'hole' => true, 'result' => 'back', 'why' => 'the home page gives no answer', 'killed' => false, 'undo' => false, 'active' => true, 'data' => '', 'pack' => '', 'sum' => '', 'copies' => false, 'slow' => 'silent' );
		GuardNgin_Update::ended( 'eeeeeeeeeeee', $line );
		$got[] = array( GuardNgin_Update::bads()[ 'plugin:' . $x['name'] ]['tries'] >= 99, (bool) strpos( GuardNgin_Update::told( $line )['message'], 'again after 7 days' ) );
		$GLOBALS['options'][ GuardNgin_Update::BAD ][ 'plugin:' . $x['name'] ]['time'] -= 8 * DAY_IN_SECONDS;
	}
	same( 'silent: tried again two times, the third time is the last', array( array( false, true ), array( false, true ), array( true, false ) ), $got );
	same( 'silent: also not after a week', true, null !== GuardNgin_Update::is_bad( 'plugin', $x['name'], $x['to'] ) );
	GuardNgin_Update::ended( 'eeeeeeeeeeee', array( 'to' => '9.9' ) + $line );
	same( 'silent: another version begins new', array( 1, 1 ), array( GuardNgin_Update::bads()[ 'plugin:' . $x['name'] ]['tries'], GuardNgin_Update::bads()[ 'plugin:' . $x['name'] ]['silent'] ) );
	unset( $GLOBALS['options'][ GuardNgin_Update::BAD ] );
} );

// 1.7.0: outside of the window nothing else stops the pages that have their own time.
group( 'closing: the pages before a change have a limit together', static function () {
	$keep = isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null;
	$all  = static function ( $seconds, $home = 200 ) {
		$n = 0;
		$GLOBALS['server'] = static function ( $url ) use ( &$n, $seconds, $home ) {
			$GLOBALS['slept'] += $seconds;
			return array( 'code' => 0 === $n++ ? $home : 200, 'headers' => array(), 'body' => '<html><body>' . str_repeat( 'word ', 100 ) . '</body></html>' );
		};
		$urls = array_fill_keys( array( 'home', 'login', 'posts-1', 'posts-2', 'posts-3', 'posts-4', 'posts-5', 'posts-6' ), home_url( '/' ) );
		$is   = GuardNgin_Update_Pages::before( $urls );
		return array( count( $is ), key( $is ), $n );
	};
	same( 'limit: a quick website, all of them', array( 8, 'home', 8 ), $all( 1 ) );
	same( 'limit: a slow one, as many as fit in', array( 4, 'home', 4 ), $all( 10 ) );
	same( 'limit: no page works, and that ends too', array( 0, null, 4 ), ( static function () {
		$n = 0;
		$GLOBALS['server'] = static function () use ( &$n ) {
			++$n;
			$GLOBALS['slept'] += 12;
			return new WP_Error( 'x', 'cURL error 28: Operation timed out' );
		};
		$is = GuardNgin_Update_Pages::before( array_fill_keys( range( 1, 9 ), home_url( '/' ) ) );
		return array( count( $is ), key( $is ), $n );
	} )() );
	// The rest that comes after an update.
	$rest = static function ( $seconds, $cut ) {
		rested();
		GuardNgin_Pace::closed( true );
		GuardNgin_Pace::answered( $seconds, $cut );
		GuardNgin_Pace::closed( false );
		return (int) round( GuardNgin_Pace::wait() );
	};
	same( 'rest after an update: short as it is, long never more than 30 seconds', array( 12, 30, 30 ), array( $rest( 12, false ), $rest( 100, false ), $rest( 70, true ) ) );
	rested();
	$GLOBALS['server'] = $keep;
} );

group( 'closing: the night goes on beside other work', static function () {
	closing_site();
	update_night();
	$GLOBALS['cron'] = array();
	closing_again();
	GuardNgin_Update_Night::plan();
	same( 'beside: planned', true, GuardNgin_Update_Holes::at_work() );
	$GLOBALS['site_options']['_site_transient_update_plugins']->last_checked = time();
	// WordPress has no list for a moment, and a round is at work.
	$GLOBALS['site_options']['_site_transient_update_plugins']->response = array();
	$keep = isset( $GLOBALS['options'][ GuardNgin_Runner::ROUND ] ) ? $GLOBALS['options'][ GuardNgin_Runner::ROUND ] : null;
	$run  = static function () {
		GuardNgin_Update_Holes::forget();
		GuardNgin_Update_Night::run();
		return (bool) wp_next_scheduled( GuardNgin_Update_Night::HOOK );
	};
	$GLOBALS['options'][ GuardNgin_Runner::ROUND ] = array( 'kind' => 'daily', 'started' => time() - 60, 'stage' => 'run', 'todo' => array( 'updates' ) );
	wp_schedule_single_event( time() + 5, GuardNgin_Schedule::PART );
	same( 'beside: an empty plan while a round is at work is not the end of the night', true, $run() );
	unset( $GLOBALS['options'][ GuardNgin_Runner::ROUND ] );
	wp_clear_scheduled_hook( GuardNgin_Schedule::PART );
	same( 'beside: without a round it is', false, $run() );
	// 1.5.18: after an installation WordPress has no list at all.
	unset( $GLOBALS['site_options']['_site_transient_update_plugins']->last_checked );
	$list = $GLOBALS['site_options']['_site_transient_update_plugins'];
	same( 'beside: without a list nobody knows, so the night goes on', true, $run() );
	$GLOBALS['site_options']['_site_transient_update_plugins'] = $list;
	$list->last_checked = time();
	same( 'beside: with one that is empty it ends', false, $run() );
	null === $keep || $GLOBALS['options'][ GuardNgin_Runner::ROUND ] = $keep;
} );

// 1.5.19: a live website, 2 January 2027. The list of WordPress was empty for a moment, and that counted as a try of the new version.
function_exists( 'wp_update_plugins' ) || eval( 'function wp_update_plugins() { isset( $GLOBALS["stub_ask"] ) && $GLOBALS["stub_ask"](); }' ); // phpcs:ignore Squiz.PHP.Eval
group( 'closing: the list is empty for a moment', static function () {
	$name = '_site_transient_update_plugins';
	$asks = 0;
	$file = '';
	// An update that is ready for the window, with its package.
	$ready = static function ( $step = 'window' ) use ( &$file, $name ) {
		closing_site();
		update_night();
		closing_again();
		unset( $GLOBALS['options'][ GuardNgin_Update::BAD ], $GLOBALS['options'][ GuardNgin_Window::LOG ] );
		GuardNgin_Update::forget();
		$why  = GuardNgin_Update::start( 'plugin', CLOSING_CF7, 'night', true );
		$job  = array( 'step' => $step, 'sum' => GuardNgin_Pack::sum( WP_PLUGIN_DIR . '/contact-form-7' ), 'urls' => array(), 'before' => array(), 'need' => 1 ) + GuardNgin_Update::job();
		$file = GuardNgin_Update::folder() . '/' . $job['id'] . '-new.zip';
		file_put_contents( $file, 'x' );
		update_option( GuardNgin_Update::JOB, $job );
		return '' === $why ? clone $GLOBALS['site_options'][ $name ] : $why;
	};
	$gone = static function () use ( $name ) {
		$GLOBALS['site_options'][ $name ] = (object) array( 'last_checked' => time() );
	};
	$call = static function () {
		$m = new ReflectionMethod( 'GuardNgin_Update', 'moved' );
		PHP_VERSION_ID < 80100 && $m->setAccessible( true );
		$r = $m->invoke( null, GuardNgin_Update::job(), true );
		return isset( $r['later'] ) ? $r['later'] . ': ' . ( isset( $r['inner'] ) ? $r['inner'] : $r['why'] ) : array_keys( $r );
	};
	$ask  = static function ( $list ) use ( $name, &$asks ) {
		$asks                = 0;
		$GLOBALS['stub_ask'] = static function () use ( $name, $list, &$asks ) {
			++$asks;
			null === $list || $GLOBALS['site_options'][ $name ] = clone $list;
		};
	};
	$list = $ready();
	$ask( $list );
	same( 'moved: nothing did, and nobody is asked', array( array(), 0 ), array( $call(), $asks ) );
	$gone();
	same( 'moved: no list, WordPress gets one, and a new request goes on', array( array( 'rest' ), 1 ), array( $call(), $asks ) );
	$gone();
	same( 'moved: in the work itself, nothing is lost', array( null, 'window', 1, 0, array() ), array( GuardNgin_Update::work(), GuardNgin_Update::job()['step'], GuardNgin_Update::job()['asked'], GuardNgin_Update::job()['at'], GuardNgin_Update::bads() ) );
	$gone();
	$ask( null );
	same( 'moved: asked one time only', array( 'moved: no offer', 0 ), array( $call(), $asks ) );
	// What it was, and it is no try.
	$row = static function () {
		$r   = GuardNgin_Update::work();
		$bad = GuardNgin_Update::bads();
		$x   = reset( $bad );
		return array( $r['message'], $x ? array( $x['later'], $x['inner'], $x['tries'] ) : null, GuardNgin_Update::job(), count( GuardNgin_Window::log() ), closing_row() ? closing_row()[0] : '' );
	};
	$say = 'Contact Form 7 was not updated: something changed on the website while the update was prepared. Nothing has changed.';
	$ready();
	$gone();
	$is = $row();
	same( 'moved: no answer from WordPress: later, no try, no line in History', array( $say, array( 'moved', 'no offer', 0 ), null, 0 ), array_slice( $is, 0, 4 ) );
	$GLOBALS['site_options'][ $name ] = clone $list;
	same( 'moved: it waits for the next night', array( 'wait', GuardNgin_Update_Plan::LATER['moved'] ), ( static function () {
		GuardNgin_Update_Holes::forget();
		$x = array_column( GuardNgin_Update_Plan::all(), null, 'name' )[ CLOSING_CF7 ];
		return array( $x['how'], $x['why'] );
	} )() );
	for ( $n = 0; $n < 4; $n++ ) {
		$all = get_option( GuardNgin_Update::BAD );
		$all[ 'plugin:' . CLOSING_CF7 ]['time'] -= DAY_IN_SECONDS;
		update_option( GuardNgin_Update::BAD, $all );
		GuardNgin_Update::start( 'plugin', CLOSING_CF7, 'night', true );
		update_option( GuardNgin_Update::JOB, array( 'step' => 'fetch' ) + GuardNgin_Update::job() );
		$gone();
		GuardNgin_Update::work();
		$GLOBALS['site_options'][ $name ] = clone $list;
	}
	$all = get_option( GuardNgin_Update::BAD );
	$all[ 'plugin:' . CLOSING_CF7 ]['time'] -= DAY_IN_SECONDS;
	update_option( GuardNgin_Update::BAD, $all );
	same( 'moved: also before the download, and after five nights it is still tried', array( 'auto', 0 ), array( closing_row()[0], $all[ 'plugin:' . CLOSING_CF7 ]['tries'] ) );
	$ready();
	unlink( $file );
	same( 'moved: the package is gone', array( $say, array( 'moved', 'the package is gone', 0 ) ), array_slice( $row(), 0, 2 ) );
	$ready();
	file_put_contents( WP_PLUGIN_DIR . '/contact-form-7/new.php', 'x' );
	same( 'moved: the files are others', array( $say, array( 'moved', 'the files are others', 0 ) ), array_slice( $row(), 0, 2 ) );
	unlink( WP_PLUGIN_DIR . '/contact-form-7/new.php' );
	// A newer one: no failure and no note, the night takes that one. Its version for the hole is chosen anew.
	$ready();
	$job = GuardNgin_Update::job();
	update_option( GuardNgin_Update::JOB, array( 'to' => '6.2.1' ) + $job );
	same( 'moved: a newer version came out', array( 'Contact Form 7 was not updated: version ' . $job['to'] . ' came out in this moment. Nothing has changed.', null, null, 0, 'auto' ), $row() );
	$ready();
	update_option( GuardNgin_Update::JOB, array( 'to' => '9.9' ) + GuardNgin_Update::job() );
	same( 'moved: an older one is offered', 'moved: offered is ' . $job['to'], $call() );
	// Notes of before are forgiven, and only these.
	$note = static function ( $more ) {
		$GLOBALS['options'][ GuardNgin_Update::BAD ] = array( 'plugin:' . CLOSING_CF7 => $more + array( 'version' => '6.2.5', 'time' => time(), 'why' => 'something changed while the update was prepared', 'tries' => 2, 'killed' => false, 'slow' => false, 'person' => false ) );
		return count( GuardNgin_Update::bads() );
	};
	same( 'moved: the notes of 1.5.18 and before', array( 0, 1, 1 ), array( $note( array() ), $note( array( 'tries' => 99 ) ), $note( array( 'why' => 'the home page is white' ) ) ) );

	// Nothing begins beside a round. One that hangs does not hold the night.
	$ready();
	GuardNgin_Update::forget();
	unset( $GLOBALS['options'][ GuardNgin_Update::BAD ] );
	$keep  = isset( $GLOBALS['options'][ GuardNgin_Runner::ROUND ] ) ? $GLOBALS['options'][ GuardNgin_Runner::ROUND ] : null;
	$round = static function ( $ago ) {
		$GLOBALS['options'][ GuardNgin_Runner::ROUND ] = array( 'kind' => 'daily', 'started' => time() - $ago, 'stage' => 'run', 'todo' => array( 'updates' ) );
		wp_schedule_single_event( time() + 5, GuardNgin_Schedule::PART );
		return array( GuardNgin_Schedule::is_at_work( 30 * MINUTE_IN_SECONDS ), GuardNgin_Schedule::is_at_work() );
	};
	same( 'moved: a round that hangs', array( false, true ), $round( 31 * MINUTE_IN_SECONDS ) );
	same( 'moved: a round is at work, so nothing begins', array( array( true, true ), MINUTE_IN_SECONDS, null ), array( $round( 60 ), GuardNgin_Update_Night::work(), GuardNgin_Update::job() ) );
	wp_clear_scheduled_hook( GuardNgin_Schedule::PART );
	unset( $GLOBALS['options'][ GuardNgin_Runner::ROUND ], $GLOBALS['stub_ask'] );
	null === $keep || $GLOBALS['options'][ GuardNgin_Runner::ROUND ] = $keep;
} );

group( 'closing: what WordPress does not offer, themes, and the updates of WordPress itself', static function () {
	closing_site( array( '6.2.4', '6.2.5' ), array(), array( 'up-paid' => array( 'Paid', '1.0', '2.0', '' ) ) );
	closing_rocket( '' );
	$why = array( GuardNgin_Update::start( 'plugin', 'up-paid/up-paid.php', 'person', true ), GuardNgin_Update::start( 'plugin', CLOSING_ROCKET, 'person', true ) );
	same( 'no package: "licence" is only said where that is known', array( 'WordPress does not offer it here. Get it from the maker', 'its maker gives the new version only with a valid licence' ), $why );

	// A theme with a hole, and WordPress has the new version.
	$dir = get_theme_root( 'Divi' ) . '/Divi';
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	file_put_contents( $dir . '/style.css', "/*\nTheme Name: Divi\nVersion: 5.8\n*/\n" );
	$GLOBALS['themes']['Divi'] = new Fake_Theme( 'Divi', '5.8' );
	$GLOBALS['site_options']['_site_transient_update_themes'] = (object) array( 'response' => array( 'Divi' => array( 'theme' => 'Divi', 'new_version' => '5.12.0', 'package' => 'https://downloads.wordpress.org/theme/divi.5.12.0.zip', 'url' => 'https://wordpress.org/themes/divi/' ) ) );
	holes_round();
	$one = closing_points()['updates-hole-theme-divi-5-12-0'];
	same( 'theme: a point for a person, without a button', array( 'ask', 'you', false, true ), array( $one['status'], isset( $one['who'] ) ? $one['who'] : '', isset( $one['update'] ), (bool) strpos( $one['detail'], 'Dashboard > Updates' ) ) );
	$r = GuardNgin_Update_Points::press( 'install|theme:Divi' );
	same( 'theme: also not with a button that somebody invents', array( false, 'This version of GuardNgin installs no themes. Do it under Dashboard > Updates, after a backup.', null ), array( $r['ok'], $r['message'], GuardNgin_Update::job() ) );
	GuardNgin_Update::forget();
	GuardNgin_Pack::clear( $dir );

	// WordPress' own updates stay as they are.
	$GLOBALS['site_options']['auto_update_plugins'] = array( CLOSING_CF7 );
	$got = array();
	foreach ( array( 'alone|', 'together|' ) as $what ) {
		$r     = GuardNgin_Update_Points::press( $what );
		$got[] = array( $r['ok'], $r['message'], get_site_option( 'auto_update_plugins' ) );
	}
	same( 'updates of WordPress: no click changes them', array_fill( 0, 2, array( false, 'This version of GuardNgin does not change the automatic updates of WordPress. Nothing has changed.', array( CLOSING_CF7 ) ) ), $got );
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/up-paid' );
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/wp-rocket' );
} );

group( 'closing: tables that are too large for a copy', static function () {
	closing_many( array( 'woocommerce' ) );
	$file = 'woocommerce/woocommerce.php';
	file_put_contents( WP_PLUGIN_DIR . '/' . $file, "<?php\n/*\nPlugin Name: WooCommerce\nVersion: 1.0\n*/\n\$x = 'wc_orders_meta';\n" );
	$db   = $GLOBALS['wpdb'];
	$size = static function ( $mb ) {
		$GLOBALS['wpdb'] = new class( $mb ) extends Fake_Db {
			public $base_prefix = 'wp_';
			private $mb;
			public function __construct( $mb ) {
				$this->mb = $mb;
			}
			public function get_results( $q = null ) {
				return is_array( $q ) && 0 === strpos( $q[0], 'SHOW TABLE STATUS' ) ? array( array( 'Name' => 'wp_wc_orders_meta', 'Engine' => 'InnoDB', 'Data_length' => $this->mb * MB_IN_BYTES, 'Index_length' => 0 ) ) : parent::get_results( $q );
			}
			public function get_row( $q = null ) {
				return array( 'x', 'CREATE TABLE `x` ( a )' );
			}
		};
	};
	$backup = static function ( $hours ) {
		$last = time() - $hours * HOUR_IN_SECONDS;
		$GLOBALS['options']['updraft_backup_history'] = array( $last => reset( $GLOBALS['options']['updraft_backup_history'] ) );
		$GLOBALS['options']['updraft_last_backup']    = array( 'success' => 1, 'backup_time' => $last );
	};
	$look = new ReflectionMethod( 'GuardNgin_Update', 'step_look' );
	PHP_VERSION_ID < 80100 && $look->setAccessible( true );
	$is   = static function ( $hole = true ) use ( $look, $file ) {
		GuardNgin_Update::start( 'plugin', $file, 'night', $hole );
		$job = GuardNgin_Update::job();
		GuardNgin_Update::forget();
		$r = $look->invoke( null, array( 'slug' => '' ) + $job ); // Its files are compared in another test.
		return isset( $r['later'] ) ? array( $r['later'], $r['why'] ) : ( is_string( $r ) ? $r : $r['tables'] );
	};
	$size( 10 );
	$backup( 48 );
	same( 'large: they fit, so they are copied', array( 'wp_wc_orders_meta' ), $is() );
	$size( 80 );
	$r = $is();
	same( 'large: no backup of the last 24 hours, so it waits, and that is no fault of the new version', array( 'large', true ), array( $r[0], false !== strpos( $r[1], 'too much for a copy, and there is no complete backup of the last 24 hours' ) ) );
	same( 'large: a normal update waits in the same way', $r, $is( false ) ); // join 1.7.0
	$backup( 23 );
	same( 'large: with a new backup it goes, without a copy', array(), $is() );
	// join 1.7.0: the names in the newest backup are not compared yet.
	$was = $GLOBALS['options'];
	$backup( 1 );
	$zip  = GuardNgin_Tools::updraft_dir() . '/x.zip';
	$days = GuardNgin_Backup_Names::$wait;
	GuardNgin_Backup_Names::$wait = GuardNgin_Backup_Names::WAIT;
	wp_mkdir_p( dirname( $zip ) );
	file_put_contents( $zip, goes_file( false ) );
	$time = (int) key( $GLOBALS['options']['updraft_backup_history'] );
	$GLOBALS['options'][ GuardNgin_Backup_Names::STATE ] = array( 'night' => $time - 60 );
	$early = GuardNgin_Check_Backup::sets()[ $time ]['names']['open'];
	same( 'large: a backup that is not compared yet does not count, for a normal update neither', array( true, 'large', 'large' ), array( $early, $is()[0] ?? 'goes', $is( false )[0] ?? 'goes' ) );
	$GLOBALS['options'][ GuardNgin_Backup_Names::STATE ] = array( 'night' => $time + 60 );
	same( 'large: one night later it counts', array( array(), array() ), array( $is(), $is( false ) ) );
	unlink( $zip );
	GuardNgin_Backup_Names::$wait = $days;
	$GLOBALS['options'] = $was;

	// What the plan says until then.
	$backup( 48 );
	$later = new ReflectionMethod( 'GuardNgin_Update', 'later' );
	PHP_VERSION_ID < 80100 && $later->setAccessible( true );
	GuardNgin_Update::start( 'plugin', $file, 'night', true );
	$later->invoke( null, GuardNgin_Update::job(), 'x', 'large' );
	$GLOBALS['options'][ GuardNgin_Update::BAD ][ "plugin:$file" ]['time'] -= 2 * DAY_IN_SECONDS;
	$row = static function () {
		GuardNgin_Update_Holes::forget();
		$x = GuardNgin_Update_Plan::all()[0];
		return array( $x['how'], $x['why'] );
	};
	same( 'large: two days later it still waits', array( 'wait', GuardNgin_Update_Plan::LATER['large'] ), $row() );
	same( 'large: no line in History', array(), GuardNgin_Window::log() );
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['start']                = time() - 9 * DAY_IN_SECONDS;
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['files'][ $file ]['first'] = time() - 5 * DAY_IN_SECONDS;
	GuardNgin_Update_Holes::forget();
	$one = closing_points()['updates-hole-plugin-woocommerce-1-1'];
	same( 'large: after three nights a person reads what to do first', array( 'ask', 0 ), array( $one['status'], strpos( $one['detail'], 'Make a complete backup first. Then press the button: GuardNgin installs version 1.1, ' ) ) );
	$backup( 2 );
	same( 'large: a new backup is there', 'auto', $row()[0] );
	$GLOBALS['wpdb'] = $db;
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/woocommerce' );
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
} );

group( 'closing: a person switches a plugin off', static function () {
	$GLOBALS['wpdb'] = new class() extends Fake_Db {
		public function prepare( $sql, ...$args ) {
			return 0 === strpos( $sql, 'post_content LIKE' ) ? 'x' : parent::prepare( $sql, ...$args );
		}
		public function get_var( $q ) {
			return is_string( $q ) && 0 === strpos( $q, 'SELECT ' ) ? null : parent::get_var( $q );
		}
	};
	$GLOBALS['on_activate'] = null; // For the stand-in of Form Vault.
	$button = 'off|plugin:' . CLOSING_CF7;
	$form   = '<form class="wpcf7-form"><input type="text" name="a"><input type="email" name="b"></form>';
	$page   = static function ( $more ) {
		return array( 'code' => 200, 'headers' => array(), 'body' => '<html><body>' . $more . '<p>' . str_repeat( 'Some words on this page. ', 40 ) . '</p></body></html>' );
	};
	// No version solves this hole. $needs = without the plugin the form is gone from the home page.
	$site = static function ( $needs, $down = false ) use ( $form, $page ) {
		closing_site( array( '6.2.4' ), array( array( null, null, null, null, '1' ) ) );
		unset( $GLOBALS['site_options']['_site_transient_update_plugins']->response[ CLOSING_CF7 ] );
		$GLOBALS['site_options']['_site_transient_update_plugins']->no_update[ CLOSING_CF7 ] = (object) array( 'id' => 'w.org/plugins/contact-form-7', 'slug' => 'contact-form-7', 'new_version' => '6.2.4' );
		$GLOBALS['server'] = static function () use ( $needs, $down, $form, $page ) {
			$on = in_array( CLOSING_CF7, $GLOBALS['options']['active_plugins'], true );
			return $down ? new WP_Error( 'x', 'no answer' ) : $page( $on || ! $needs ? $form : '' );
		};
	};
	$is   = static function () {
		GuardNgin_Update_Holes::forget();
		return array( in_array( CLOSING_CF7, $GLOBALS['options']['active_plugins'], true ), GuardNgin_Update_Holes::all()['off'] );
	};
	$site( false );
	$all = closing_points();
	$one = $all['updates-hole-plugin-contact-form-7-no-fix'];
	same( 'off: the point has the button', array( 'ask', 'you', $button ), array( $one['status'], $one['who'], $one['update'][0]['item'] ) );
	$r = GuardNgin_Update_Points::press( $button );
	same( 'off: done', array( true, 'Contact Form 7 is switched off, and the pages open as before. Its settings are still there. Please have a look at the website.', array( false, array() ) ), array( $r['ok'], $r['message'], $is() ) );
	$one = closing_points()['updates-hole-plugin-contact-form-7-no-fix'];
	same( 'off: after it the button is gone', array( false, true ), array( isset( $one['update'] ), (bool) strpos( $one['detail'], 'It is switched off, but its files can still be attacked.' ) ) );
	same( 'off: pressed twice', array( true, 'Contact Form 7: it is switched off already.' ), array_values( GuardNgin_Update_Points::press( $button ) ) );

	$site( true );
	$r = GuardNgin_Update_Points::press( $button );
	same( 'off: something is missing, so it is on again', array( false, 0, array( true, array() ) ), array( $r['ok'], strpos( $r['message'], 'Contact Form 7 is on again: without it the home page lost its form "' ), $is() ) );

	$site( false, true );
	$r = GuardNgin_Update_Points::press( $button );
	same( 'off: nobody can look, so nothing changes', array( false, 0, array( true, array() ) ), array( $r['ok'], strpos( $r['message'], 'Contact Form 7 is still on: the server cannot open the home page now' ), $is() ) );

	same( 'off: only a plugin with a known hole', array( false, 'GuardNgin knows no security hole of this plugin any more. Nothing has changed.' ), array_values( GuardNgin_Update_Points::press( 'off|plugin:' . GUARDNGIN_BASENAME ) ) );

	// PHP stops after the plugin is off, and nobody has looked at the pages.
	$site( false );
	add_action( 'guardngin_update_step', static function ( $name ) {
		if ( 'off' === $name ) {
			throw new RuntimeException( 'PHP stopped' );
		}
	} );
	try {
		GuardNgin_Update_Points::press( $button );
		$stopped = false;
	} catch ( RuntimeException $e ) {
		$stopped = true;
	}
	$GLOBALS['hooks'] = array();
	same( 'killed: it is off, and the note is there', array( true, false, CLOSING_CF7 ), array( $stopped, $is()[0], $is()[1]['file'] ) );
	$half = new ReflectionMethod( 'GuardNgin_Way_Home', 'half' );
	PHP_VERSION_ID < 80100 && $half->setAccessible( true );
	$half->invoke( null );
	same( 'killed: not in the first two minutes, somebody can still be at work', false, $is()[0] );
	$GLOBALS['options'][ GuardNgin_Update_Holes::OPTION ]['off']['time'] -= 3 * MINUTE_IN_SECONDS;
	$half->invoke( null );
	same( 'killed: the next request switches it on', array( true, 1 ), array( $is()[0], $is()[1]['back'] ) );
	$did = 0;
	add_action( 'activate_' . CLOSING_CF7, static function () use ( &$did ) {
		++$did;
	} );
	$half->invoke( null );
	do_action( 'wp_loaded' );
	same( 'killed: a page of a visitor does no more', array( 0, CLOSING_CF7 ), array( $did, $is()[1]['file'] ) );
	$GLOBALS['stub_admin'] = true;
	do_action( 'wp_loaded' );
	same( 'killed: then it does what it does when it is switched on, once', array( 1, array( true, array() ) ), array( $did, $is() ) );
	unset( $GLOBALS['hooks']['wp_loaded'] );
	$half->invoke( null );
	same( 'killed: and it is over', false, has_action( 'wp_loaded' ) );
	$GLOBALS['stub_admin'] = false;
	$GLOBALS['wpdb']       = $GLOBALS['closing_before'][0];
	$GLOBALS['server']     = null;
} );

group( 'closing: the database of a shop waits for a person', static function () {
	$file = 'woocommerce/woocommerce.php';
	update_website( array( 'woocommerce' => array( 'WooCommerce', WC_VERSION, WC_VERSION ) ) );
	update_gate();
	$GLOBALS['options']['woocommerce_db_version'] = '11.3.0';
	$GLOBALS['wc_step'] = true;
	$line = array( 'kind' => 'plugin', 'name' => $file, 'title' => 'WooCommerce', 'from' => '11.3.0', 'to' => WC_VERSION, 'start' => time() - 60, 'end' => time() - 30, 'by' => 'night', 'hole' => true, 'result' => 'updated', 'why' => '', 'killed' => false, 'undo' => false, 'data' => 'button', 'pack' => '', 'sum' => '', 'copies' => false );
	same( 'shop: WooCommerce decides by itself when nothing waits', array( true, false ), array( GuardNgin_Way_Home::hold( true ), GuardNgin_Way_Home::hold( false ) ) );
	GuardNgin_Update_Holes::woo( WC_VERSION );
	same( 'shop: not after an update for a known hole', false, GuardNgin_Way_Home::hold( true ) );
	$GLOBALS['options'][ GuardNgin_Window::LOG ] = array( 'aaaaaaaaaaaa' => $line );
	$points = array_column( GuardNgin_Update_Points::holes(), null, 'id' );
	$one    = isset( $points['updates-step-woocommerce'] ) ? $points['updates-step-woocommerce'] : array();
	same( 'shop: a person has the button at once', array( 'ask', 'step|' . $file ), $one ? array( $one['status'], $one['update'][0]['item'] ) : array() );
	$GLOBALS['options'][ GuardNgin_Window::LOG ] = array();
	same( 'shop: after an update by somebody else it is not said', false, in_array( 'updates-step-woocommerce', array_column( GuardNgin_Update_Points::holes(), 'id' ), true ) );
	foreach (
		array(
			'the new version stays'         => array( WC_VERSION, array() ),
			'the step did not work'         => array( WC_VERSION, array( 'kind' => 'step', 'result' => 'back' ) ),
			'the step is done'              => array( '', array( 'kind' => 'step' ) ),
			'the new version was put back'  => array( '', array( 'result' => 'back' ) ),
		) as $name => list( $want, $more )
	) {
		GuardNgin_Update_Holes::woo( WC_VERSION );
		GuardNgin_Update::ended( 'bbbbbbbbbbbb', $more + $line );
		GuardNgin_Update_Holes::forget();
		same( "shop: $name", $want, GuardNgin_Update_Holes::all()['woo'] );
	}
	$GLOBALS['wc_step'] = false;
	GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/woocommerce' );
} );

group( 'closing: one at a time', static function () {
	$GLOBALS['wpdb'] = new Fake_Db();
	$mine = GuardNgin_Lock::take();
	same( 'lock: this request has it', array( true, false ), array( '' !== $mine, GuardNgin_Lock::other() ) );
	$GLOBALS['wpdb']->rows[ GuardNgin_Lock::NAME ] = ( time() + 60 ) . '|somebody';
	same( 'lock: another request took it over', true, GuardNgin_Lock::other() );
	GuardNgin_Lock::give( $mine );
	same( 'lock: giving it back does not take it from the other one', true, GuardNgin_Lock::other() );
	$GLOBALS['wpdb']->rows = array();

	// An update is open in another request: it holds this file as long as it lives.
	$dir = WP_CONTENT_DIR . '/guardngin/update';
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	GuardNgin_Guard::release( 'lock' );
	$other = proc_open( array( PHP_BINARY, '-r', '$h = fopen( $argv[1], "c" ); flock( $h, LOCK_EX ); echo "held"; fgets( STDIN );', $dir . '/lock' ), array( array( 'pipe', 'r' ), array( 'pipe', 'w' ) ), $pipes );
	fread( $pipes[1], 4 );
	same( 'lock: nobody else works while an update is open, and nothing stays behind', array( '', array() ), array( GuardNgin_Lock::take(), $GLOBALS['wpdb']->rows ) );
	fwrite( $pipes[0], "\n" );
	proc_close( $other );
	$mine = GuardNgin_Lock::take();
	same( 'lock: and after it', true, '' !== $mine );
	GuardNgin_Lock::give( $mine );
	GuardNgin_Pack::clear( WP_CONTENT_DIR . '/guardngin' );
} );

group( 'closing: what is switched on in every request', static function () {
	GuardNgin_Way_Home::init();
	$is = static function ( $names ) {
		return array_values( array_filter( $names, 'has_action' ) );
	};
	same( 'hooks: the night, the saved pages and the database of a shop', array( 'guardngin_update_night', 'guardngin_update_pages', 'woocommerce_enable_auto_update_db' ), $is( array( 'guardngin_update_night', 'guardngin_update_pages', 'woocommerce_enable_auto_update_db' ) ) );
	same( 'hooks: the own updates come later', array(), $is( array( 'upgrader_package_options', 'upgrader_source_selection', 'upgrader_pre_install', 'upgrader_install_package_result' ) ) );
} );

GuardNgin_Pack::clear( WP_PLUGIN_DIR . '/contact-form-7' );
list( $GLOBALS['wpdb'], $GLOBALS['zone'], $GLOBALS['server'], $GLOBALS['lists'], $GLOBALS['versions'], $GLOBALS['zoom_admins'], $GLOBALS['people'] ) = $closing_before;
$GLOBALS['cron'] = array();
GuardNgin_Update_Holes::forget();
GuardNgin_Update_Points::forget();
