<?php
/**
 * WP Rocket for the tests: what was done, in order. $GLOBALS['stop_at'] = at which step PHP stops.
 *
 * @package GuardNgin
 */

$GLOBALS['stop_at'] = 0;
function step( $name ) {
	$GLOBALS['steps'][] = $name;
	if ( count( $GLOBALS['steps'] ) === $GLOBALS['stop_at'] ) {
		throw new RuntimeException( 'PHP stopped' );
	}
}
function rocket_clean_domain() {
	step( 'pages' );
	do_action( 'rocket_after_clean_domain' );
}
