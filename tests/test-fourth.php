<?php
/**
 * Tests of the findings on a real WordPress, 1.1.0.
 *
 * @package GuardNgin
 */

group( '4 the round only asks for versions', static function () {
	require_once GUARDNGIN_DIR . 'includes/checks/updates.php';
	if ( ! function_exists( 'wp_version_check' ) ) {
		function wp_version_check() {
			$GLOBALS['updater'] = isset( $GLOBALS['wp_filter']['wp_maybe_auto_update'] );
			if ( ! empty( $GLOBALS['ask_dies'] ) ) {
				throw new RuntimeException( 'x' );
			}
		}
	}
	$hook                                         = (object) array( 'callbacks' => array( 10 => array() ) );
	$GLOBALS['wp_filter']['wp_maybe_auto_update'] = $hook;
	GuardNgin_Check_Updates::ask_core();
	same( '4 the updater is not there while asking', false, $GLOBALS['updater'] );
	same( '4 it is back afterwards', true, $hook === $GLOBALS['wp_filter']['wp_maybe_auto_update'] );
	$GLOBALS['ask_dies'] = true;
	try {
		GuardNgin_Check_Updates::ask_core();
	} catch ( RuntimeException $e ) {
		same( '4 back after an error', true, $hook === $GLOBALS['wp_filter']['wp_maybe_auto_update'] );
	}
	unset( $GLOBALS['ask_dies'], $GLOBALS['wp_filter']['wp_maybe_auto_update'] );
	GuardNgin_Check_Updates::ask_core();
	same( '4 nothing is made up', false, isset( $GLOBALS['wp_filter']['wp_maybe_auto_update'] ) );
	unset( $GLOBALS['wp_filter'] );
} );

group( '3 files of WordPress itself are no leftovers', static function () {
	is_dir( WP_CONTENT_DIR ) || mkdir( WP_CONTENT_DIR, 0755, true );
	foreach ( array( 'readme.html', 'license.txt', 'wp-config-sample.php' ) as $f ) {
		file_put_contents( ABSPATH . $f, 'x' );
	}
	same( '3 its own files', 'ok', GuardNgin_Check_Housekeeping::leftovers_left()[0]['status'] );
	file_put_contents( ABSPATH . '.litespeed_flag', 'x' );
	same( '3 a real leftover', array( 'ask', 0 ), array( GuardNgin_Check_Housekeeping::leftovers_left()[0]['status'], strpos( GuardNgin_Check_Housekeeping::leftovers_left()[0]['detail'], '.litespeed_flag. Ask' ) ) );
	array_map( 'unlink', array( ABSPATH . 'readme.html', ABSPATH . 'license.txt', ABSPATH . 'wp-config-sample.php', ABSPATH . '.litespeed_flag' ) );
} );

group( '5 an add-on that came after a good test', static function () {
	forms_site();
	new WPCF7_ContactForm( 9, array( 'text* your-name' ) );
	same( '5 tested by the timer', 'ok', form_item( 9, true )['status'] );
	same( '5 stays good without an add-on', 'ok', form_item( 9 )['status'] );
	add_on( 'keeps-entries' );
	$i = form_item( 9 );
	same( '5 says at once that it stopped', array( 'ask', 1, 1 ), array( $i['status'], preg_match( '~the automatic test stopped and waits for a click~', $i['title'] ), preg_match( '~keeps-entries~', $i['detail'] ) ) );
	GuardNgin_Check_Forms::send( 9 );
	same( '5 good again after a click', 'ok', form_item( 9 )['status'] );
	forms_site();
} );
