<?php
/**
 * The upkeep: what a check must not do itself, and GuardNgin_Runner::step() does right before it. Who starts it, and does nobody forget it?
 * What each of them does is tested where its class is tested.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/code.php';
require_once __DIR__ . '/vault-stubs.php';

group( 'upkeep: the list', static function () {
	ini_set( 'memory_limit', '512M' );
	$code = new GN_Code( GUARDNGIN_DIR );
	$m    = new ReflectionMethod( 'GuardNgin_Runner', 'upkeep' );
	$text = implode( '', array_slice( file( $m->getFileName() ), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1 ) );
	preg_match_all( "~case '(\w+)\.(\w+)':~", $text, $list, PREG_SET_ORDER );
	same( 'upkeep: there are some', true, count( $list ) > 0 );
	$weekly = GuardNgin_Runner::parts( 'weekly' );
	foreach ( $list as $one ) {
		list( , $id, $step ) = $one;
		$class = isset( GuardNgin_Runner::MORE[ $id ][ $step ] ) ? GuardNgin_Runner::MORE[ $id ][ $step ] : GuardNgin_Runner::load( $id );
		$who   = array_keys( array_filter( $code->calls(), static function ( $to ) use ( $class, $step ) {
			return isset( $to[ "$class::$step" ] );
		} ) );
		// A name with a mistake in it is a repair that nobody starts. And a check that is called past step() would leave it out.
		same( "upkeep: $id.$step is a check, it is in the complete round, and nobody goes past the upkeep", array( true, true, array() ), array( in_array( $step, GuardNgin_Runner::steps( $id ), true ), in_array( $id, $weekly, true ), $who ) );
	}
} );

group( 'upkeep: every way to a check', static function () {
	$jobs = array();
	$file = ABSPATH . 'form-vault-aB3dE6.tmp'; // A download that a killed PHP left: the check "vault.here" lets it go.
	$lay  = static function () use ( $file, &$jobs ) {
		vault_site();
		vault_release();
		vault_request();
		$jobs = array();
		add_filter( 'pre_update_option_guardngin_jobs', static function ( $v ) use ( &$jobs ) {
			$jobs = $jobs ? $jobs : $v;
			return $v;
		} );
		touch( $file, time() - 25 * HOUR_IN_SECONDS );
	};
	$round = static function ( $todo ) {
		update_option( GuardNgin_Runner::ROUND, array( 'started' => time(), 'on' => time(), 'kind' => 'daily', 'todo' => $todo, 'stage' => 'check', 'again' => array(), 'left' => array(), 'goes' => 1 ) );
	};
	$ways = array(
		'the check alone only looks' => static function () {
			GuardNgin_Check_Vault::here();
		},
		'a round of the timer'       => static function () use ( $round ) {
			$round( array( 'vault:here' ) );
			GuardNgin_Runner::work();
		},
		'a round that goes on after PHP was killed in the upkeep' => static function () use ( $round, &$jobs ) {
			GuardNgin_Runner::slice( 'vault:here' );
			touch( ABSPATH . 'form-vault-aB3dE6.tmp', time() - 25 * HOUR_IN_SECONDS );
			update_option( 'guardngin_jobs', $jobs ); // What is written before the step: all that a killed request leaves.
			same( 'upkeep: that request counts as a try', array( 1, array() ), array( $jobs['vault:here']['tries'], $jobs['vault:here']['data'] ) );
			$round( array( 'vault:here' ) );
			GuardNgin_Runner::work();
		},
		'a click on "Check"'         => static function () {
			GuardNgin_Runner::slice( 'vault' );
		},
		'the command line'           => static function () {
			GuardNgin_Runner::run( 'vault:here' );
		},
		'the look of every hour'     => static function () {
			update_option( 'guardngin_results', array( 'vault' => array( 'time' => time() - DAY_IN_SECONDS, 'items' => array( array( 'id' => 'vault', 'status' => 'ask', 'fix' => '', 'title' => 'x', 'detail' => 'x', 'step' => 'here', 'time' => time() - DAY_IN_SECONDS ) ) ) ) );
			GuardNgin_Again::look( 0 );
		},
	);
	foreach ( $ways as $name => $go ) {
		$lay();
		GuardNgin_Job::clock();
		$go();
		GuardNgin_Job::clock( null );
		same( "upkeep: $name", 'the check alone only looks' === $name, is_file( $file ) );
	}
	is_file( $file ) && unlink( $file );
} );
