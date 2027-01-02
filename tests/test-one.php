<?php
/**
 * join 1.7.0. What 1.6.0, 1.6.1 and 1.7.0 have to know of each other: a website that only shows products, one big change in one night, the
 * button "I think this website was hacked" beside a change that is half done, and the lines of the Activity log for what GuardNgin does itself.
 *
 * @package GuardNgin
 */

foreach ( array( 'holes', 'record', 'pack', 'update-data', 'update-parts', 'update-pages', 'update-same', 'update-plan', 'update', 'update-undo', 'update-steps', 'update-calm', 'update-night', 'update-points', 'update-holes', 'update-rocket', 'window', 'guard' ) as $one_file ) {
	is_file( GUARDNGIN_DIR . "includes/class-guardngin-$one_file.php" ) && require_once GUARDNGIN_DIR . "includes/class-guardngin-$one_file.php";
}

if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( $dir ) {
		return is_dir( $dir ) || mkdir( $dir, 0777, true );
	}
}
if ( ! function_exists( 'sanitize_file_name' ) ) {
	function sanitize_file_name( $name ) {
		return preg_replace( '~[^\w.-]~', '-', $name );
	}
}

/** A change of a plugin: what => security or cache, begun and ended so many seconds ago. Null = it is not at its end. */
function one_swap( $what, $begun, $ended, $more = array() ) {
	$is = array( 'security' => 'GuardNgin_Security_Swap', 'cache' => 'GuardNgin_Cache_Swap' )[ $what ];
	GuardNgin_Sealed::put( $is::STATE, $more + array( 'stage' => null === $ended ? 'set' : 'over', 'time' => time() - $begun, 'end' => null === $ended ? 0 : time() - $ended, 'slug' => 'wordfence', 'old' => array(), 'at' => time() ), true );
}

/** A line in the log of the fixes. */
function one_line( $fix, $ago, $ok = true ) {
	$log   = get_option( GuardNgin_Fixes::LOG, array() );
	$log[] = array( 'key' => 'k' . count( $log ), 'fix' => $fix, 'time' => time() - $ago, 'ok' => $ok, 'by' => 'automatic', 'undone' => 0, 'old' => null, 'new' => null, 'message' => '' );
	update_option( GuardNgin_Fixes::LOG, $log );
}

/** Ask a private function. */
function one_ask( $class, $name, ...$args ) {
	$f = new ReflectionMethod( $class, $name );
	PHP_VERSION_ID < 80100 && $f->setAccessible( true );
	return $f->invoke( null, ...$args );
}

group( 'one: a website that only shows products is no shop', static function () {
	$shop = static function ( $on, $sells ) {
		$GLOBALS['options'] = array( 'active_plugins' => $on, GuardNgin_Sells::OPTION => $sells );
		return GuardNgin_Update_Plan::shop();
	};
	$woo = array( 'woocommerce/woocommerce.php' );
	same( 'nobody knows it', 'WooCommerce', $shop( $woo, array() ) );
	same( 'somebody said no', '', $shop( $woo, array( 'answer' => 'no' ) ) );
	same( 'GuardNgin saw a catalog', '', $shop( $woo, array( 'seen' => 'catalog', 'looked' => time() - 3600 ) ) );
	same( 'that was too long ago', 'WooCommerce', $shop( $woo, array( 'seen' => 'catalog', 'looked' => time() - 9 * DAY_IN_SECONDS ) ) );
	same( 'a paid order came after the "no"', 'WooCommerce', $shop( $woo, array( 'answer' => '', 'order' => time(), 'said' => 5 ) ) );
	same( 'a catalog where people have a membership', 'MemberPress', $shop( array_merge( $woo, array( 'memberpress/memberpress.php' ) ), array( 'answer' => 'no' ) ) );
	same( 'no WooCommerce', '', $shop( array(), array( 'answer' => 'yes' ) ) );
} );

group( 'one: one night belongs to one big change', static function () {
	$is = static function ( $updates = false ) {
		return GuardNgin_Standard::tonight( $updates );
	};
	same( 'nothing', '', $is( true ) );
	foreach ( array( 'security', 'cache' ) as $what ) {
		$GLOBALS['options'] = array();
		one_swap( $what, 3600, 3000 );
		same( "$what: an hour ago", "GuardNgin changed the $what plugin", $is() );
		one_swap( $what, 13 * 3600, 13 * 3600 );
		same( "$what: in another night", '', $is() );
		one_swap( $what, 13 * 3600, null );
		same( "$what: not at its end", "GuardNgin changed the $what plugin", $is() );
		one_swap( $what, 60, 60, array( 'refused' => time() ) );
		same( "$what: a note of somebody else", '', $is() );
	}
	$GLOBALS['options'] = array();
	one_line( 'standard-aios-install', 3600, false );
	same( 'an installation that did not work', '', $is() );
	one_line( 'standard-aios-install', 3600 );
	same( 'an installation', 'GuardNgin installed All-In-One Security', $is() );
	$GLOBALS['options'] = array();
	$line = array( 'name' => 'a/a.php', 'by' => 'night', 'hole' => true, 'result' => 'updated', 'start' => time() - 60, 'end' => time() - 50 );
	update_option( 'guardngin_update_log', array( 'a' => $line, 'b' => array( 'by' => 'person', 'hole' => false ) + $line ) );
	same( 'a closed hole and the click of a person hold nothing up', '', $is( true ) );
	update_option( 'guardngin_update_log', array( 'a' => array( 'hole' => false ) + $line ) );
	same( 'normal updates: only for the others', array( '', 'GuardNgin installed updates' ), array( $is(), $is( true ) ) );
	$rests = static function ( $fix ) {
		return one_ask( 'GuardNgin_Fixes', 'rests', $fix );
	};
	same( 'the big changes wait then, the rest does not', array( true, true, true, false, false, false ), array_map( $rests, array( 'security-swap', 'cache-swap', 'standard-aios-install', 'cache-swap-on', 'copyright-year', 'standard-aios' ) ) );
	$GLOBALS['options'] = array();
	same( 'else they go', array( false, false ), array_map( $rests, array( 'security-swap', 'cache-swap' ) ) );
	update_option( GuardNgin_Calm::APPS, time() );
	same( 'after the emergency button no plugin is taken away', array( true, true, false ), array_map( $rests, array( 'security-swap', 'cache-swap', 'standard-aios-install' ) ) );
	same( 'and nothing is deleted', 'Somebody pressed "I think this website was hacked"', substr( GuardNgin_Clean_Proof::alarm(), 0, 50 ) );
} );

group( 'one: a normal update waits for another night, a known hole does not', static function () {
	$x    = array( 'kind' => 'plugin', 'name' => 'a/a.php', 'own' => false, 'alone' => false, 'paid' => false, 'refused' => '', 'bad' => '', 'unfit' => '', 'source' => 'home', 'folder' => 'a', 'title' => 'A', 'from' => '1.0', 'to' => '1.1', 'tried' => '', 'hole' => false, 'since' => time() - 30 * DAY_IN_SECONDS, 'behind' => 0 );
	$site = array( 'on' => true, 'network' => false, 'blocked' => '', 'shop' => '', 'day' => '', 'made' => 0, 'stop' => false, 'now' => time() );
	$big  = array( 'big' => 'GuardNgin changed the cache plugin' );
	same( 'nothing big', 'auto', GuardNgin_Update_Plan::decide( $x, $site )['how'] );
	same( 'after a big change', array( 'wait', 'GuardNgin changed the cache plugin less than 12 hours ago, and one night belongs to one big change' ), array_values( array_slice( GuardNgin_Update_Plan::decide( $x, $site + $big ), 0, 2 ) ) );
	same( 'a hole', 'auto', GuardNgin_Update_Plan::decide( array( 'hole' => true ) + $x, $site + $big )['how'] );
} );

group( 'one: no update and no way back while something else is in the middle', static function () {
	$why = static function () {
		return GuardNgin_Update::others();
	};
	same( 'nothing', '', $why() );
	one_swap( 'security', 60, null );
	same( 'the security plugin', 'GuardNgin is changing the security plugin at the moment. Try it again in some minutes', $why() );
	same( 'so an update does not begin', $why(), GuardNgin_Update::start( 'plugin', 'a/a.php', 'person' ) );
	$GLOBALS['options'] = array();
	one_swap( 'cache', 60, null );
	same( 'the cache plugin', 'GuardNgin is changing the cache plugin at the moment. Try it again in some minutes', $why() );
	$GLOBALS['options'] = array( GuardNgin_Update::JOB => array( 'kind' => 'plugin', 'name' => 'a/a.php', 'title' => 'A', 'step' => 'pack', 'by' => 'night', 'begun' => time() ) );
	same( 'the year, the changes and an installation wait for an update', array( true, true, true, true, false ), array_map( static function ( $id ) {
		return '' !== one_ask( 'GuardNgin_Fixes', 'busy', $id );
	}, array( 'copyright-year', 'security-swap', 'cache-swap', 'standard-aios-install', 'known-admin' ) ) );
} );

group( 'one: the emergency button beside a change', static function () {
	$say = static function () {
		return GuardNgin_Suspect::waits();
	};
	same( 'nothing is going on', '', $say() );
	foreach ( array( 'security', 'cache' ) as $what ) {
		$GLOBALS['options'] = array( 'users_can_register' => '1' );
		one_swap( $what, 60, null );
		same( "$what: it waits", "GuardNgin is changing the $what plugin at the moment.", $say() );
		$r = GuardNgin_Fixes::apply( 'suspect', 'somebody' );
		same( "$what: and nothing was done", array( false, "GuardNgin is changing the $what plugin at the moment. Try it again in some minutes. Nothing was changed.", '1', 0, array() ), array( $r['ok'], $r['message'], get_option( 'users_can_register' ), GuardNgin_Suspect::since(), GuardNgin_Fixes::log() ) );
		one_swap( $what, GuardNgin_Suspect::ENDS + 5, null );
		same( "$what: not for ever", '', $say() );
	}
	$GLOBALS['options'] = array();
	one_swap( 'cache', 60, null );
	$keep = get_option( GuardNgin_Cache_Swap::STATE );
	update_option( GuardNgin_Cache_Swap::STATE, array( 'seal' => 'from-the-keys-before' ) + $keep );
	same( 'with new security keys nobody reads the note: that is why it waits', array( false, '' ), array( GuardNgin_Cache_Swap::is_open(), $say() ) );
} );

group( 'one: an Undo that waits for the files of a plugin is open too', static function () {
	foreach ( array( 'security', 'cache' ) as $what ) {
		$GLOBALS['options'] = array( 'users_can_register' => '1' );
		one_swap( $what, 60, null, array( 'stage' => 'files', 'undo' => true ) );
		$say = 'GuardNgin is still bringing a plugin back.';
		same( "$what: the clean-up may bring them", '', GuardNgin_Standard::at_work() );
		same( "$what: no update begins, and the button waits", array( 'GuardNgin is still bringing a plugin back. Try it again in some minutes', $say ), array( GuardNgin_Update::others(), GuardNgin_Suspect::waits() ) );
		$r = GuardNgin_Fixes::apply( 'suspect', 'somebody' );
		same( "$what: nothing was done", array( false, $say . ' Try it again in some minutes. Nothing was changed.', '1' ), array( $r['ok'], $r['message'], get_option( 'users_can_register' ) ) );
		one_swap( $what, GuardNgin_Suspect::ENDS + 5, null, array( 'stage' => 'files', 'undo' => true ) );
		same( "$what: not for ever", '', GuardNgin_Suspect::waits() );
	}
} );

group( 'one: an update that is only prepared is forgotten by the emergency button', static function () {
	$GLOBALS['options'] = array( GuardNgin_Update::JOB => array( 'kind' => 'plugin', 'name' => 'a/a.php', 'title' => 'A', 'step' => 'pages', 'by' => 'person', 'begun' => time(), 'id' => 'x', 'path' => WP_PLUGIN_DIR . '/a', 'from' => '1.0', 'to' => '1.1' ) );
	same( 'it does not hold the button up', '', GuardNgin_Suspect::waits() );
	one_ask( 'GuardNgin_Suspect', 'no_update' );
	same( 'and is gone', null, GuardNgin_Update::job() );
} );
