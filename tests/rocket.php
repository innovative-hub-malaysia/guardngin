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
/** The folders with saved pages. As the real one, it looks once and remembers what was there, until it is told to forget. */
function _rocket_get_cache_dirs( $host, $path = '', $forget = false ) {
	if ( $forget ) {
		$GLOBALS['rocket_dirs'] = null;
		return;
	}
	if ( ! isset( $GLOBALS['rocket_dirs'] ) ) {
		$GLOBALS['rocket_dirs'] = $GLOBALS['saved'] ? array( $host ) : array();
	}
	return $GLOBALS['rocket_dirs'];
}
/** As the real one: once in a request, and never again while WordPress counts its action. */
function rocket_clean_domain() {
	if ( ! empty( $GLOBALS['wp_actions']['rocket_after_clean_domain'] ) ) {
		return;
	}
	step( 'pages' );
	if ( _rocket_get_cache_dirs( 'www.example.com' ) ) {
		$GLOBALS['saved'] = array();
	}
	do_action( 'rocket_after_clean_domain' );
	$GLOBALS['wp_actions']['rocket_after_clean_domain'] = 1;
}
/** What WP Rocket itself says about a setting. $GLOBALS['rocket_off'] = it says no, for example because its licence has ended. */
function get_rocket_option( $k, $d = '' ) {
	if ( ! empty( $GLOBALS['rocket_off'] ) ) {
		return $d;
	}
	if ( isset( $GLOBALS['options']['wp_rocket_settings'] ) ) {
		// lane cache: a website with settings of its own, and the filter that comes before them.
		$v = apply_filters( 'pre_get_rocket_option_' . $k, null, $d );
		return null !== $v ? $v : ( isset( $GLOBALS['options']['wp_rocket_settings'][ $k ] ) ? $GLOBALS['options']['wp_rocket_settings'][ $k ] : $d );
	}
	return in_array( $k, array( 'remove_unused_css', 'lazyload', 'defer_all_js', 'delay_js', 'minify_css', 'minify_js', 'cache_mobile', 'do_caching_mobile_files' ), true ) ? 1 : $d;
}
