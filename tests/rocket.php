<?php
/**
 * WP Rocket for the tests: what was done, in order. $GLOBALS['stop_at'] = at which step PHP stops.
 *
 * @package GuardNgin
 */

$GLOBALS['stop_at'] = 0;
$GLOBALS['saved']   = array();
function step( $name ) {
	$GLOBALS['steps'][] = $name;
	if ( count( $GLOBALS['steps'] ) === $GLOBALS['stop_at'] ) {
		throw new RuntimeException( 'PHP stopped' );
	}
}
/** As the real one since 3.x: once in a request, and never again while WordPress counts its action. */
function rocket_clean_domain() {
	if ( ! empty( $GLOBALS['wp_actions']['rocket_after_clean_domain'] ) ) {
		return;
	}
	step( 'pages' );
	$GLOBALS['saved'] = array();
	$GLOBALS['wp_actions']['rocket_after_clean_domain'] = 1;
}
