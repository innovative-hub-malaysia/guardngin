<?php
/**
 * Tests of 1.2.0: events, the fixed schedule, automatic fixes and updates that are always on.
 *
 * @package GuardNgin
 */

group( 'events', static function () {
	$E = 'GuardNgin_Events';
	same( 'events: none', array(), $E::all() );
	$E::add( 'problem', 'php-version', 'todo', 'Old <b>PHP</b>', array( 'module' => 'php' ) );
	$GLOBALS['stub_user'] = array( 'id' => 7, 'caps' => array() );
	$E::add( 'fix', 'default-role', 'info', 'Fixed' );
	$all = $E::all();
	same( 'events: newest first', array( 'default-role', 'php-version' ), array_column( $all, 'id' ) );
	same( 'events: who did it', array( 'user7', '' ), array_column( $all, 'user' ) );
	same( 'events: all keys', array( 'time', 'type', 'id', 'status', 'title', 'user', 'data' ), array_keys( $all[1] ) );
	same( 'events: plain title and data', array( 'Old PHP', array( 'module' => 'php' ) ), array( $all[1]['title'], $all[1]['data'] ) );
	same( 'events: limit', array( 'default-role' ), array_column( $E::all( 0, 1 ), 'id' ) );
	same( 'events: since', array( 0, 2 ), array( count( $E::all( time() + 10 ) ), count( $E::all( time() - 10 ) ) ) );

	$E::add( 'nonsense', str_repeat( 'x', 300 ), 'nonsense', str_repeat( 'é', 300 ), array( 'x' => str_repeat( 'x', 3000 ) ) );
	$one = $E::all()[0];
	same( 'events: unknown type and status', array( 'guard', 'info' ), array( $one['type'], $one['status'] ) );
	same( 'events: long things are cut', array( 100, true, true, array( 'too_long' ) ), array( strlen( $one['id'] ), strlen( $one['title'] ) < 210, (bool) preg_match( '~^é+\.\.\.$~u', $one['title'] ), array_keys( $one['data'] ) ) );

	// A flood of one kind does not push the important ones out.
	$E::add( 'file', 'hack', 'urgent', 'Hack' );
	for ( $i = 0; $i < $E::MAX['info'] + 20; $i++ ) {
		$E::add( 'login', "l$i", 'info', 'Login' );
	}
	$ids = array_column( $E::all( 0, 9999 ), 'id' );
	same( 'events: flood', array( true, true, false, $E::MAX['info'] + 2 ), array( in_array( 'hack', $ids, true ), in_array( 'php-version', $ids, true ), in_array( 'l3', $ids, true ), count( $ids ) ) );

	// Old ones go, also when nothing new comes.
	$GLOBALS['options'][ $E::OPTION ][0]['time'] = time() - ( $E::DAYS + 1 ) * DAY_IN_SECONDS;
	same( 'events: old ones are not shown', false, in_array( 'php-version', array_column( $E::all( 0, 9999 ), 'id' ), true ) );
	$E::add( 'guard', 'x', 'info', 'x' );
	same( 'events: and are deleted', false, in_array( 'php-version', array_column( get_option( $E::OPTION ), 'id' ), true ) );
	$GLOBALS['options'][ $E::OPTION ] = 'broken';
	same( 'events: broken option', array(), $E::all() );
	foreach ( $E::TYPES as $type ) {
		same( "events: words for $type", true, '' !== $E::words( array( 'type' => $type, 'status' => 'info' ) ) );
	}
} );
