<?php
/**
 * Tests: the libraries of Divi are printed before its main script. lane divi-order.
 *
 * The list of scripts here does what the one of WordPress does: first what a script depends on, each one once, and a script that needs
 * an unknown one is not printed.
 *
 * @package GuardNgin
 */

foreach ( array( 'is_admin', 'is_feed', 'is_robots', 'is_trackback', 'is_preview', 'is_customize_preview' ) as $name ) {
	function_exists( $name ) || eval( "function $name() { return ! empty( \$GLOBALS['now_is']['$name'] ); }" ); // phpcs:ignore -- a stub.
}
if ( ! function_exists( 'wp_script_is' ) ) {
	function wp_script_is( $name, $list = 'enqueued' ) {
		if ( 'done' === $list ) {
			return in_array( $name, $GLOBALS['stub_done'], true );
		}
		// As in WordPress: also what an enqueued one depends on.
		$all = array();
		foreach ( $GLOBALS['stub_queue'] as $one ) {
			divi_order_add( $one, $all, array() );
		}
		return isset( $all[ $name ] );
	}
}
require_once GUARDNGIN_DIR . 'includes/class-guardngin-divi-order.php';

/** A script with all that it needs, in the order of printing. */
function divi_order_add( $name, &$all, $in ) {
	if ( isset( $all[ $name ] ) ) {
		return true;
	}
	if ( in_array( $name, $in, true ) || ! isset( $GLOBALS['stub_scripts'][ $name ] ) ) {
		return false;
	}
	foreach ( $GLOBALS['stub_scripts'][ $name ]->deps as $one ) {
		if ( ! divi_order_add( $one, $all, array_merge( $in, array( $name ) ) ) ) {
			return false;
		}
	}
	$all[ $name ] = true;
	return true;
}

/** A page with these scripts: name => what it needs. What is printed, in its order? */
function divi_order_page( $scripts, $change = true ) {
	$GLOBALS['stub_done']    = isset( $GLOBALS['stub_done'] ) ? $GLOBALS['stub_done'] : array();
	$GLOBALS['stub_scripts'] = array( 'jquery' => (object) array( 'deps' => array() ), 'fittext' => (object) array( 'deps' => array( 'jquery' ) ) );
	$GLOBALS['stub_queue']   = array_keys( $scripts );
	foreach ( $scripts as $name => $deps ) {
		$GLOBALS['stub_scripts'][ $name ] = (object) array( 'deps' => $deps );
	}
	$change && GuardNgin_Divi_Order::order();
	$all = array();
	foreach ( $GLOBALS['stub_queue'] as $one ) {
		divi_order_add( $one, $all, array() );
	}
	return implode( ' ', array_keys( $all ) );
}

group( 'divi-order: the libraries come before the main script', static function () {
	$before = array( isset( $GLOBALS['template'] ) ? $GLOBALS['template'] : null, isset( $GLOBALS['stub_scripts'] ) ? $GLOBALS['stub_scripts'] : null );
	$jq     = array( 'jquery' );
	$main   = array( 'divi-custom-script' => $jq );
	$page   = $main + array( 'fitvids' => $jq, 'magnific-popup' => $jq, 'easypiechart' => $jq, 'salvattore' => array(), 'et-builder-modules-script-motion' => $jq );
	$old    = 'jquery divi-custom-script fitvids magnific-popup easypiechart salvattore et-builder-modules-script-motion';

	$GLOBALS['template'] = 'Divi';
	same( 'Divi alone prints them after it', $old, divi_order_page( $page, false ) );
	same( 'now they are before it, and nothing else moves or comes', 'jquery easypiechart magnific-popup salvattore fitvids divi-custom-script et-builder-modules-script-motion', divi_order_page( $page ) );
	GuardNgin_Divi_Order::order();
	same( 'a second time changes nothing', count( array_unique( $GLOBALS['stub_scripts']['divi-custom-script']->deps ) ), count( $GLOBALS['stub_scripts']['divi-custom-script']->deps ) );
	same( 'a page without them', 'jquery divi-custom-script', divi_order_page( $main ) );

	// Only the library of the player. What starts players by itself stays after Divi.
	$player = array( 'mediaelement-core' => array(), 'mediaelement' => array( 'jquery', 'mediaelement-core' ), 'wp-mediaelement' => array( 'mediaelement' ) );
	same( 'a video', 'jquery mediaelement-core mediaelement divi-custom-script wp-mediaelement', divi_order_page( $main + $player ) );

	same( 'no loop: it needs the main script', 'jquery divi-custom-script salvattore', divi_order_page( $main + array( 'salvattore' => array( 'divi-custom-script' ) ) ) );
	same( 'no loop: also not over another one', 'jquery divi-custom-script between salvattore', divi_order_page( $main + array( 'between' => array( 'divi-custom-script' ), 'salvattore' => array( 'between' ) ) ) );
	same( 'it needs an unknown one: the main script is still printed', 'jquery divi-custom-script', divi_order_page( $main + array( 'salvattore' => array( 'nobody' ) ) ) );

	$GLOBALS['stub_done'] = array( 'divi-custom-script' );
	same( 'the main script is printed already', $old, divi_order_page( $page ) );
	$GLOBALS['stub_done'] = array( 'easypiechart' );
	divi_order_page( $page );
	same( 'a library is printed already', false, in_array( 'easypiechart', $GLOBALS['stub_scripts']['divi-custom-script']->deps, true ) );
	$GLOBALS['stub_done'] = array();

	$_GET['et_fb'] = '1';
	same( 'not in the Visual Builder', $old, divi_order_page( $page ) );
	unset( $_GET['et_fb'] );
	$GLOBALS['template'] = 'other';
	same( 'not with another theme', $old, divi_order_page( $page ) );
	$GLOBALS['template'] = 'Divi';
	same( 'Divi, but without its main script', 'jquery easypiechart', divi_order_page( array( 'easypiechart' => $jq ) ) );

	// A constant stays, so each version has a PHP of its own.
	foreach ( array( '4.27.9' => 'yes', '5.0' => 'no', '5.0.0-public-beta.1' => 'no' ) as $version => $want ) {
		$code = 'define( "ABSPATH", "/" ); define( "ET_CORE_VERSION", "' . $version . '" ); function get_template() { return "Divi"; } require ' . var_export( GUARDNGIN_DIR . 'includes/class-guardngin-divi-order.php', true ) . '; echo GuardNgin_Divi_Order::is_divi() ? "yes" : "no";';
		same( "Divi $version", $want, trim( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 -r ' . escapeshellarg( $code ) ) ) );
	}
	list( $GLOBALS['template'], $GLOBALS['stub_scripts'] ) = $before;
	unset( $GLOBALS['stub_queue'], $GLOBALS['stub_done'] );
} );

group( 'divi-order: the saved pages go once after the update', static function () {
	$S    = 'GuardNgin_Schedule';
	isset( $GLOBALS['uploads'] ) || $GLOBALS['uploads'] = ABSPATH . 'uploads'; // When this part runs alone.
	$kept = array( $GLOBALS['options'], $GLOBALS['cron'], isset( $GLOBALS['template'] ) ? $GLOBALS['template'] : null );
	$in   = static function ( $was, $template, $cron = array() ) use ( $S ) {
		$GLOBALS['options']    = array( GuardNgin_Watch::OPTION => array() ) + ( $was ? array( $S::VERSION => $was ) : array() );
		$GLOBALS['cron']       = $cron;
		$GLOBALS['template']   = $template;
		$GLOBALS['stub_timer'] = true;
		$S::upgrade();
		$at = wp_next_scheduled( GuardNgin_Output::DUE );
		return $at ? $at - time() : 0;
	};
	$soon = $in( '1.6.0.1', 'Divi' );
	same( 'from the version before: in some minutes', true, $soon >= 59 && $soon <= 180 );
	unset( $GLOBALS['cron'][ GuardNgin_Output::DUE ] );
	$S::upgrade();
	same( 'only once', false, wp_next_scheduled( GuardNgin_Output::DUE ) );
	same( 'GuardNgin is new on the website: too', true, $in( '', 'Divi' ) > 0 );
	same( 'the pages wait already: that timer stays', true, abs( $in( '1.6.0.1', 'Divi', array( GuardNgin_Output::DUE => time() + 900 ) ) - 900 ) < 5 );
	same( 'a later version does not do it again', 0, $in( '1.6.0.2', 'Divi' ) );
	same( 'not with another theme', 0, $in( '1.6.0.1', 'other' ) );
	list( $GLOBALS['options'], $GLOBALS['cron'], $GLOBALS['template'] ) = $kept;
	unset( $GLOBALS['stub_timer'] );
} );
