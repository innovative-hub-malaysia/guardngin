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
