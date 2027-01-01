<?php
/**
 * One plugin on or off, while somebody else changes the list of plugins in the same moment. WordPress reads the list first, then the
 * plugin works, and then it writes the whole list. The stand-ins here do it in the same order as the real functions.
 *
 * @package GuardNgin
 */

if ( ! function_exists( 'get_current_network_id' ) ) {
	function get_current_network_id() {
		return 1;
	}
}

/** Somebody else works in the moment before a row is written. */
class Busy_Db extends Fake_Db {
	/** @var callable|null */
	public $before = null;
	public $broken_read = false;
	public function query( $q ) {
		if ( 0 === strpos( $q[0], 'UPDATE' ) && $this->before ) {
			call_user_func( $this->before );
		}
		return parent::query( $q );
	}
	public function get_var( $q ) {
		return $this->broken_read ? null : parent::get_var( $q );
	}
}

const PL_ONE   = 'one/one.php';
const PL_TWO   = 'two/two.php';
const PL_THREE = 'three/three.php';

/** As deactivate_plugins(): the list, the work of the plugin, the whole list back. */
function pl_off( $file, $work = null ) {
	$list = get_option( 'active_plugins', array() );
	if ( ! in_array( $file, $list, true ) ) {
		return;
	}
	$work && $work();
	unset( $list[ array_search( $file, $list, true ) ] );
	update_option( 'active_plugins', $list );
}

/** As activate_plugin(): it reads the list again after the work, but what WordPress remembers can be old. */
function pl_on( $file, $work = null ) {
	$work && $work();
	$list   = get_option( 'active_plugins', array() );
	$list[] = $file;
	sort( $list );
	update_option( 'active_plugins', $list );
}

/** As update_site_option(). */
function pl_network( $value ) {
	$old   = get_site_option( 'active_sitewide_plugins', array() );
	$value = apply_filters( 'pre_update_site_option_active_sitewide_plugins', $value, $old, 'active_sitewide_plugins', 1 );
	if ( $value !== $old ) {
		$GLOBALS['site_options']['active_sitewide_plugins'] = $value;
	}
}

/** Another request takes this plugin out. This one does not hear of it. */
function pl_other( $file ) {
	return static function () use ( $file ) {
		$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( $file ) ) );
	};
}

/** A website with these plugins, and a new request that remembers its options. */
function pl_site( $list ) {
	$GLOBALS['wpdb']     = new Busy_Db();
	$GLOBALS['options']  = array( 'active_plugins' => $list );
	$GLOBALS['at_start'] = array( 'active_plugins' );
	$GLOBALS['cache']    = array();
	$GLOBALS['hooks']    = array();
	GuardNgin_Plugin_List::begin();
}

/** The end of a test: other tests have no such memory. */
function pl_end() {
	$GLOBALS['cache']           = null;
	$GLOBALS['at_start']        = array();
	$GLOBALS['wpdb']            = new Fake_Db();
	GuardNgin_Plugin_List::$on = false;
}

group( 'plugin list: somebody else switches a plugin off in the same moment', static function () {
	$all = array( GUARDNGIN_BASENAME, PL_ONE, PL_THREE, PL_TWO );
	sort( $all );
	$now = static function () {
		return array_values( $GLOBALS['options']['active_plugins'] );
	};
	foreach ( array( 'another plugin' => PL_TWO, 'GuardNgin' => GUARDNGIN_BASENAME ) as $who => $out ) {
		pl_site( $all );
		pl_off( PL_ONE, pl_other( $out ) );
		same( "WordPress alone brings $who back (this is the fault)", array_values( array_diff( $all, array( PL_ONE ) ) ), $now() );

		foreach ( array( 'the plugin works', 'the list is written' ) as $when ) {
			$gone = 'GuardNgin' === $who ? 'GuardNgin itself was switched off in the meantime.' : '';
			$work = pl_other( $out );
			pl_site( $all );
			$GLOBALS['wpdb']->before = 'the list is written' === $when ? $work : null;
			$r                       = GuardNgin_Plugin_List::change( static function () use ( $when, $work ) {
				pl_off( PL_ONE, 'the plugin works' === $when ? $work : null );
				return 'done';
			} );
			same( "off, while $when: $who stays off", array( array_values( array_diff( $all, array( PL_ONE, $out ) ) ), $gone, 'done' ), array( $now(), $r['stop'], $r['r'] ) );
			same( '... and WordPress knows it', $now(), array_values( get_option( 'active_plugins' ) ) );

			$less = array_values( array_diff( $all, array( PL_ONE ) ) );
			pl_site( $less );
			$GLOBALS['wpdb']->before = 'the list is written' === $when ? $work : null;
			$r                       = GuardNgin_Plugin_List::change( static function () use ( $when, $work ) {
				pl_on( PL_ONE, 'the plugin works' === $when ? $work : null );
			} );
			same( "on, while $when: $who stays off", array( array_values( array_diff( $all, array( $out ) ) ), $gone ), array( $now(), $r['stop'] ) );
		}
	}

	pl_site( array( GUARDNGIN_BASENAME, PL_ONE ) );
	GuardNgin_Plugin_List::change( static function () {
		pl_off( PL_ONE, static function () {
			$GLOBALS['options']['active_plugins'][] = PL_TWO;
		} );
	} );
	same( 'a plugin that somebody else switches on stays on', array( GUARDNGIN_BASENAME, PL_TWO ), $now() );

	// The work of a plugin forgets what WordPress remembers, as an object cache does: the new list is no wish of WordPress then.
	pl_site( $all );
	$r = GuardNgin_Plugin_List::change( static function () {
		pl_off( PL_ONE, static function () {
			call_user_func( pl_other( GUARDNGIN_BASENAME ) );
			$GLOBALS['cache'] = array();
		} );
	} );
	same( 'also when WordPress has read the list again', array( array( PL_THREE, PL_TWO ), true ), array( $now(), '' !== $r['stop'] ) );

	// The plugin switches its own addition off too.
	pl_site( $all );
	GuardNgin_Plugin_List::change( static function () {
		pl_off( PL_ONE, static function () {
			pl_off( PL_TWO );
		} );
	} );
	same( 'a plugin takes its addition with it', array_values( array_diff( $all, array( PL_ONE, PL_TWO ) ) ), $now() );
} );

group( 'plugin list: before and after', static function () {
	$now = static function () {
		return array_values( $GLOBALS['options']['active_plugins'] );
	};
	$run = static function ( $anyway = false ) {
		$n = 0;
		$r = GuardNgin_Plugin_List::change( static function () use ( &$n ) {
			$n++;
			pl_off( PL_ONE );
		}, $anyway );
		return array( $n, $r['stop'] );
	};
	pl_site( array( GUARDNGIN_BASENAME, PL_ONE, PL_TWO ) );
	get_option( 'active_plugins' );
	call_user_func( pl_other( GUARDNGIN_BASENAME ) );
	same( 'GuardNgin is off already, and this request does not know it: nothing is done', array( array( 0, 'GuardNgin itself was switched off in the meantime.' ), array( PL_ONE, PL_TWO ), true ), array( $run(), $now(), GuardNgin_Plugin_List::gone() ) );
	same( 'the way back goes on, and does not bring it back', array( array( 1, '' ), array( PL_TWO ) ), array( $run( true ), $now() ) );

	pl_site( array( GUARDNGIN_BASENAME, PL_ONE, PL_TWO ) );
	get_option( 'active_plugins' );
	call_user_func( pl_other( PL_TWO ) );
	same( 'an old list in the memory of this request', array( array( 1, '' ), array( GUARDNGIN_BASENAME ) ), array( $run(), $now() ) );

	pl_site( array( GUARDNGIN_BASENAME, PL_TWO ) );
	get_option( 'active_plugins' );
	$GLOBALS['options']['active_plugins'][] = PL_ONE;
	same( 'this request does not know yet that the plugin is on', array( array( 1, '' ), array( GUARDNGIN_BASENAME, PL_TWO ) ), array( $run(), $now() ) );

	pl_site( array( PL_ONE, PL_TWO ) );
	same( 'another file loads GuardNgin: it is in no list, and works', array( array( 1, '' ), array( PL_TWO ), false ), array( $run(), $now(), GuardNgin_Plugin_List::gone() ) );

	pl_site( array( GUARDNGIN_BASENAME, PL_ONE ) );
	$GLOBALS['wpdb']->broken_read = true;
	same( 'the database does not answer: nothing is done, and nobody says that GuardNgin is off', array( array( 0, 'The database did not give the list of active plugins.' ), array( GUARDNGIN_BASENAME, PL_ONE ), false, null ), array( $run(), $now(), GuardNgin_Plugin_List::gone(), GuardNgin_Plugin_List::has( PL_ONE ) ) );
	same( 'the way back tries it as WordPress does', array( array( 1, '' ), array( GUARDNGIN_BASENAME ) ), array( $run( true ), $now() ) );

	// Another request has read the list before, and writes it after this one.
	pl_site( array( GUARDNGIN_BASENAME, PL_ONE, PL_TWO ) );
	GuardNgin_Plugin_List::change( static function () {
		pl_off( PL_ONE );
		$GLOBALS['options']['active_plugins'] = array( GUARDNGIN_BASENAME, PL_ONE );
	} );
	same( 'its old list comes over this one: put right, and its own change stays', array( GUARDNGIN_BASENAME ), $now() );

	// Somebody writes each time.
	pl_site( array( GUARDNGIN_BASENAME, PL_ONE ) );
	$n                       = 0;
	$GLOBALS['wpdb']->before = static function () use ( &$n ) {
		$n++;
		$n < 40 && $GLOBALS['options']['active_plugins'][] = "n$n/n.php";
	};
	$run();
	same( 'somebody is faster every time: at last WordPress writes, with all of the others that it has seen', array( false, true, true ), array( in_array( PL_ONE, $now(), true ), in_array( 'n5/n.php', $now(), true ), $n >= 10 ) );

	// What other plugins hear, and the order that they want.
	$heard = array();
	pl_site( array( GUARDNGIN_BASENAME, PL_ONE, PL_TWO ) );
	foreach ( array( 'update_option', 'update_option_active_plugins', 'updated_option' ) as $hook ) {
		add_action( $hook, static function ( ...$args ) use ( &$heard, $hook ) {
			$heard[] = array( $hook, $args );
		}, 10, 3 );
	}
	add_filter( 'pre_update_option_active_plugins', static function ( $list ) {
		return array_reverse( $list );
	} );
	$was = $GLOBALS['options']['active_plugins'];
	$run();
	$is = array( PL_TWO, GUARDNGIN_BASENAME );
	same( 'the order that another plugin wants', $is, $GLOBALS['options']['active_plugins'] );
	same( 'the same news as from WordPress', array( array( 'update_option', array( 'active_plugins', $was, $is ) ), array( 'update_option_active_plugins', array( $was, $is, 'active_plugins' ) ), array( 'updated_option', array( 'active_plugins', $was, $is ) ) ), $heard );
	$GLOBALS['hooks'] = array();
	pl_off( PL_TWO, pl_other( GUARDNGIN_BASENAME ) );
	same( 'after it WordPress works as always', array( GUARDNGIN_BASENAME ), $now() );

	pl_site( array( GUARDNGIN_BASENAME, PL_ONE ) );
	try {
		GuardNgin_Plugin_List::change( static function () {
			throw new RuntimeException( 'x' );
		} );
	} catch ( RuntimeException $e ) {
		same( 'the plugin stops with an error: nothing of this stays', array( false, 'x' ), array( ! empty( array_filter( $GLOBALS['hooks']['pre_update_option_active_plugins'][ PHP_INT_MAX ] ) ), $e->getMessage() ) );
	}
	pl_end();
} );

group( 'plugin list: a network of websites', static function () {
	$GLOBALS['stub_multisite'] = true;
	$start                     = static function () {
		$GLOBALS['site_options'] = array( 'active_sitewide_plugins' => array( GUARDNGIN_BASENAME => 5, PL_ONE => 6, PL_TWO => 7 ) );
		pl_site( array( PL_THREE ) );
	};
	$other = static function ( $file ) {
		unset( $GLOBALS['site_options']['active_sitewide_plugins'][ $file ] );
	};
	$off   = static function ( $file, $work ) {
		$list = get_site_option( 'active_sitewide_plugins', array() );
		$work();
		unset( $list[ $file ] );
		pl_network( $list );
	};
	foreach ( array( PL_TWO => array( GUARDNGIN_BASENAME => 5 ), GUARDNGIN_BASENAME => array( PL_TWO => 7 ) ) as $out => $left ) {
		$start();
		$r = GuardNgin_Plugin_List::change( static function () use ( $off, $other, $out ) {
			$off( PL_ONE, static function () use ( $other, $out ) {
				$other( $out );
			} );
		} );
		same( "off in the network: $out stays off", array( $left, GUARDNGIN_BASENAME === $out, array( PL_THREE ) ), array( $GLOBALS['site_options']['active_sitewide_plugins'], '' !== $r['stop'], $GLOBALS['options']['active_plugins'] ) );
	}
	$start();
	$GLOBALS['wpdb']->before = static function () use ( $other ) {
		$other( PL_TWO );
	};
	GuardNgin_Plugin_List::change( static function () {
		pl_network( get_site_option( 'active_sitewide_plugins', array() ) + array( 'new/new.php' => 9 ) );
	} );
	same( 'on in the network, while somebody takes another one out', array( GUARDNGIN_BASENAME => 5, PL_ONE => 6, 'new/new.php' => 9 ), $GLOBALS['site_options']['active_sitewide_plugins'] );
	same( 'on in one website or in the network', array( true, true, false ), array( GuardNgin_Plugin_List::has( PL_THREE ), GuardNgin_Plugin_List::has( PL_ONE ), GuardNgin_Plugin_List::has( PL_TWO ) ) );
	pl_end();
} );
