<?php
/**
 * What only the three lanes of 1.6.0 together can do wrong: the settings of a plugin and the change of the cache plugin both work over
 * several requests, and a new backup is planned for a plugin that is switched off again.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/vault-stubs.php'; // First: the others have simpler ones.
foreach ( GN_Share::brings( 'house', 'standard', 'standard-login', 'pluginlist', 'swap' ) as $gn_file ) {
	require_once $gn_file;
}

defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo() {
		return '7.2';
	}
}

group( 'three: only one work over several requests', static function () {
	// The cache plugin changes: nothing else may begin.
	std_site( array( 'lock' => '', 'tries' => '20' ), true );
	$toy = GuardNgin_Standard::$more;
	swap_site( array( SWAP_WPSC ), array() );
	$GLOBALS['options'] += array( 'toy' => array( 'lock' => '', 'tries' => '20' ) );
	GuardNgin_Standard::$more = $toy;
	same( 'the cache plugin begins', true, GuardNgin_Fixes::apply( 'cache-swap', 'Anna' )['ok'] );
	$was = get_option( 'toy' );
	$r   = GuardNgin_Fixes::apply( 'standard-toy', 'Anna' );
	same( 'settings: not now, and it says why', array( false, 'GuardNgin is changing the cache plugin at the moment. Try it again in some minutes. Nothing was changed.', $was, false ), array( $r['ok'], $r['message'], get_option( 'toy' ), GuardNgin_Standard::busy() ) );
	$r = GuardNgin_Fixes::apply( 'standard-aios-install', 'Anna' );
	same( 'installation: not now', array( false, 0 ), array( $r['ok'], strpos( $r['message'], 'GuardNgin is changing the cache plugin' ) ) );
	$undo = static function ( $fix ) {
		$log   = GuardNgin_Fixes::log();
		$log[] = array( 'key' => 'k' . $fix, 'time' => time(), 'fix' => $fix, 'by' => 'Anna', 'ok' => true, 'undone' => 0, 'message' => 'x', 'old' => array( 'lock' => '' ), 'new' => array( 'lock' => 1 ) );
		update_option( 'guardngin_fix_log', $log );
		return GuardNgin_Fixes::undo( 'k' . $fix );
	};
	$r    = $undo( 'standard-toy' );
	same( 'Undo of settings: not now', array( false, 'GuardNgin is changing the cache plugin at the moment. Try it again in some minutes. Nothing was changed.' ), array( $r['ok'], $r['message'] ) );

	// The night does not even try it: no line in History, and no point that says it did not work.
	$lines = count( GuardNgin_Fixes::log() );
	$item  = GuardNgin_Tools::item( 'standard-toy', 'fix', 'Settings of Toy that GuardNgin sets: 2', 'x', 'standard-toy' );
	update_option( GuardNgin_Runner::RESULTS, array( 'security' => array( 'time' => time(), 'items' => array( $item ) ) ) );
	same( 'the night leaves it out', array( null, $lines, null ), array( GuardNgin_Fixes::next(), count( GuardNgin_Fixes::log() ), GuardNgin_Fixes::off( 'standard-toy' ) ) );

	$old = static function ( $id, $step ) {
		return array( 'time' => time() - DAY_IN_SECONDS, 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( $id, 'tip', 'From before the change', 'x' ) + array( 'step' => $step ) ) );
	};
	update_option( GuardNgin_Runner::RESULTS, get_option( GuardNgin_Runner::RESULTS ) + array( 'cache' => $old( 'cache-others', 'others' ), 'speed' => $old( 'speed-rocket', 'rocket' ) ) );
	swap_run();
	same( 'the cache plugin came to its end', true, GuardNgin_Cache_Swap::state( true )['ok'] );
	$now = array();
	foreach ( array( 'cache', 'speed' ) as $m ) {
		$now = array_merge( $now, wp_list_pluck( get_option( GuardNgin_Runner::RESULTS )[ $m ]['items'], 'id' ) );
	}
	same( 'the page knows it at once, not after the next weekly round', array( true, false, false ), array( in_array( 'cache-works', $now, true ), in_array( 'cache-others', $now, true ), in_array( 'speed-rocket', $now, true ) ) );
	$GLOBALS['hooks'] = array();
	std_new();
	same( 'the next night does it', true, null !== GuardNgin_Fixes::next() && 1 === (int) get_option( 'toy' )['lock'] );
	std_all();

	// The other way round: a setting is being tested, for example the early firewall for five minutes.
	swap_site( array( SWAP_WPSC ), array() );
	$before = swap_is();
	$GLOBALS['options'] += array( 'toy' => array( 'lock' => '', 'tries' => '20' ) );
	Std_Toy::$wait = 300;
	std_new();
	$r = GuardNgin_Fixes::apply( 'standard-toy', 'Anna' );
	same( 'the server has not followed yet', array( true, true ), array( ! empty( $r['half'] ), GuardNgin_Standard::busy() ) );
	$r = GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	same( 'the cache plugin has to wait', array( false, 'GuardNgin is still working on Toy. Try it again in some minutes. Nothing was changed.', false, $before ), array( $r['ok'], $r['message'], (bool) GuardNgin_Cache_Swap::is_open(), swap_is() ) );
	$r = $undo( 'cache-swap' );
	same( 'its Undo too', array( false, 'GuardNgin is still working on Toy. Try it again in some minutes. Nothing was changed.' ), array( $r['ok'], $r['message'] ) );
	std_all();
	same( 'after that it can begin', array( false, true ), array( GuardNgin_Standard::busy(), GuardNgin_Fixes::apply( 'cache-swap', 'Anna' )['ok'] ) );
	$GLOBALS['cron'] = array();
	GuardNgin_Standard::$more = array();
	Std_Toy::$wait            = 0;
} );

/** A website where the settings of the toy are being tested, and the server follows only in five minutes. */
function three_long() {
	swap_site( array( SWAP_WPSC ), array() );
	$GLOBALS['options'] += array( 'toy' => array( 'lock' => '', 'tries' => '20' ) );
	GuardNgin_Standard::$more = array( 'toy' => 'Std_Toy' );
	Std_Toy::$wait = 300;
	std_new();
	return GuardNgin_Fixes::apply( 'standard-toy', 'Anna' );
}

/** What the door says to this fix. */
function three_busy( $id = '' ) {
	$f = new ReflectionMethod( 'GuardNgin_Fixes', 'busy' );
	PHP_VERSION_ID < 80100 && $f->setAccessible( true );
	return $f->invoke( null, $id );
}

/** The end of it. */
function three_end() {
	std_all();
	$GLOBALS['cron']          = array();
	GuardNgin_Standard::$more = array();
	Std_Toy::$wait            = 0;
}

group( 'three: one door for every change', static function () {
	$r   = three_long();
	$say = 'GuardNgin is still working on Toy. Try it again in some minutes. Nothing was changed.';
	same( 'it goes on by itself', array( true, $say ), array( ! empty( $r['half'] ), three_busy() ) );
	$lines = count( GuardNgin_Fixes::log() );
	$let   = array();
	// These two are only a word of a person, and never go through apply().
	foreach ( array_diff( array_keys( GuardNgin_Fixes::all() ), array( 'known-admin', GuardNgin_Clean_Moved::MEANT, 'sender-own' /* join 160: it sleeps, and says that first. */ ) ) as $id ) {
		$r = GuardNgin_Fixes::apply( $id, 'Anna' );
		if ( $r['ok'] || $say !== $r['message'] ) {
			$let[] = $id;
		}
	}
	same( 'no other one begins, also none of 1.4.1', array( array(), $lines ), array( $let, count( GuardNgin_Fixes::log() ) ) );
	$log   = GuardNgin_Fixes::log();
	$log[] = array( 'key' => 'kother', 'time' => time(), 'fix' => 'search-on', 'by' => 'Anna', 'ok' => true, 'undone' => 0, 'message' => 'x', 'old' => array( 'blog_public' => '0' ), 'new' => array( 'blog_public' => '1' ) );
	update_option( 'guardngin_fix_log', $log );
	same( 'and no Undo', array( 'ok' => false, 'message' => $say ), array_intersect_key( GuardNgin_Fixes::undo( 'kother' ), array( 'ok' => 1, 'message' => 1 ) ) );
	three_end();
	same( 'after it the door is open', '', three_busy() );

	// A change of the rules or the addresses (GuardNgin_Steps): the settings of a plugin have to wait.
	std_site( array( 'lock' => '', 'tries' => '20' ), true );
	$GLOBALS['options'][ GuardNgin_Steps::OPTION ] = array( 'fix' => 'https-address', 'sum' => 'x', 'steps' => array(), 'open' => '', 'last' => GuardNgin_Htaccess::now() );
	$r = GuardNgin_Fixes::apply( 'standard-toy', 'Anna' );
	same( 'the other way round', array( false, 0, '' ), array( $r['ok'], strpos( $r['message'], 'GuardNgin is still testing another change' ), get_option( 'toy' )['lock'] ) );
	unset( $GLOBALS['options'][ GuardNgin_Steps::OPTION ] );
} );

group( 'three: the clean-up and a long change', static function () {
	std_site( array( 'lock' => '', 'tries' => '20' ), true );
	$at = static function ( $tries ) {
		update_option( GuardNgin_Clean_Timer::AT, array( 'key' => 'x', 'step' => 'copy', 'tries' => $tries ) );
		return GuardNgin_Clean::is_on();
	};
	same( 'three: a clean-up is at work, one that comes to no end does not count', array( true, true, false ), array( $at( 0 ), $at( 2 ), $at( 3 ) ) );
	$at( 0 );
	$r = GuardNgin_Fixes::apply( 'standard-toy', 'Anna' );
	same( 'three: the settings wait for it', array( false, '' ), array( $r['ok'], get_option( 'toy' )['lock'] ) );
	same( 'three: a short one does not', '', three_busy( 'search-on' ) );
	$item = GuardNgin_Tools::item( 'standard-toy', 'fix', 'Settings of Toy that GuardNgin sets: 2', 'x', 'standard-toy' );
	update_option( GuardNgin_Runner::RESULTS, array( 'security' => array( 'time' => time(), 'items' => array( $item ) ) ) );
	same( 'three: and the night leaves it for the next night', array( null, null ), array( GuardNgin_Fixes::next(), GuardNgin_Fixes::off( 'standard-toy' ) ) );
	delete_option( GuardNgin_Clean_Timer::AT );

	// The clean-up itself, while a long change is at work.
	three_long();
	$at( 0 );
	$was = get_option( GuardNgin_Clean_Timer::AT );
	unset( $GLOBALS['cron'][ GuardNgin_Clean_Timer::HOOK ] );
	GuardNgin_Clean::work();
	same( 'three: the clean-up does nothing, and comes again', array( $was, true ), array( get_option( GuardNgin_Clean_Timer::AT ), isset( $GLOBALS['cron'][ GuardNgin_Clean_Timer::HOOK ] ) ) );
	delete_option( GuardNgin_Clean_Timer::AT );
	three_end();
} );

group( 'three: the round of the night', static function () {
	// The long one comes last, whatever its place in the list is.
	std_site( array( 'lock' => '', 'tries' => '20' ), true );
	$GLOBALS['wpdb'] = new House_Db();
	$long  = GuardNgin_Tools::item( 'standard-toy', 'fix', 'Settings of Toy that GuardNgin sets: 2', 'x', 'standard-toy' );
	$short = GuardNgin_Tools::item( 'house-transients', 'fix', 'Expired temporary data: 2000', 'x', 'expired-transients' );
	update_option( GuardNgin_Runner::RESULTS, array( 'security' => array( 'time' => time(), 'items' => array( $long ) ), 'housekeeping' => array( 'time' => time(), 'items' => array( $short ) ) ) );
	GuardNgin_Fixes::next();
	$first = array_column( GuardNgin_Fixes::log(), 'fix' );
	same( 'night: the short one first', array( array( 'expired-transients' ), '' ), array( $first, get_option( 'toy' )['lock'] ) );

	// While it is at work the round waits for its end, and not for ever.
	three_long();
	$start = array( 'started' => time(), 'kind' => 'daily', 'todo' => array(), 'stage' => 'check', 'again' => array( 'security:aios' ) );
	update_option( GuardNgin_Runner::ROUND, $start );
	GuardNgin_Job::clock();
	$done = GuardNgin_Runner::work();
	$is   = get_option( GuardNgin_Runner::ROUND );
	same( 'night: the round waits', array( false, 'check', true ), array( $done, $is['stage'], abs( $is['waits'] - time() ) < 3 ) );
	update_option( GuardNgin_Runner::ROUND, array( 'waits' => time() - GuardNgin_Runner::WAITS + 60 ) + $is );
	GuardNgin_Runner::work();
	same( 'night: it does not begin to count again', array( 'check', true ), array( get_option( GuardNgin_Runner::ROUND )['stage'], get_option( GuardNgin_Runner::ROUND )['waits'] < time() - 60 ) );
	update_option( GuardNgin_Runner::ROUND, array( 'waits' => time() - GuardNgin_Runner::WAITS - 1, 'again' => array() ) + $is );
	GuardNgin_Runner::work();
	$is = get_option( GuardNgin_Runner::ROUND );
	same( 'night: after half an hour it comes to its end', true, ! $is || 'check' !== $is['stage'] );
	delete_option( GuardNgin_Runner::ROUND );
	three_end();
	GuardNgin_Job::clock( null );
} );

/** A round that waits for a change, and wants to look again only in ten minutes. */
function three_round() {
	update_option( GuardNgin_Runner::ROUND, array( 'started' => time(), 'on' => time(), 'kind' => 'daily', 'todo' => array(), 'stage' => 'check', 'again' => array(), 'left' => array(), 'waits' => time() ) );
	$GLOBALS['cron'][ GuardNgin_Schedule::PART ] = time() + 600;
}

/** In how many seconds does the round go on? */
function three_in() {
	return $GLOBALS['cron'][ GuardNgin_Schedule::PART ] - time();
}

// lane quiet-wait
group( 'three: the end of a change wakes the round that waits for it', static function () {
	three_long();
	three_round();
	GuardNgin_Schedule::wake();
	same( 'wake: not in the middle of the change', true, three_in() > 590 );
	std_all();
	same( 'wake: after the settings of a plugin', array( '', true ), array( GuardNgin_Standard::at_work(), three_in() <= 0 ) );
	three_end();
	swap_site( array( SWAP_WPSC ), array() );
	same( 'wake: the cache plugin begins', true, GuardNgin_Fixes::apply( 'cache-swap', 'Anna' )['ok'] );
	three_round();
	swap_run();
	same( 'wake: after the change of the cache plugin', array( '', true ), array( GuardNgin_Standard::at_work(), three_in() <= 0 ) );
	delete_option( GuardNgin_Runner::ROUND );
	$GLOBALS['cron'] = array();
} );

group( 'three: one website of a server at a time', static function () {
	$S    = 'GuardNgin_Schedule';
	$O    = GuardNgin_Standard_Timer::OPEN;
	$C    = GuardNgin_Cache_Swap::HOOK;
	$file = GuardNgin_Lock::$folder . '/guardngin-' . ( function_exists( 'posix_geteuid' ) ? posix_geteuid() : getmyuid() ) . '.lock';
	GuardNgin_Lock::leave_pool();
	three_long();
	same( 'server: a change takes the place, so the others wait', array( true, true ), array( $S::may( $O ), GuardNgin_Lock::pooled() ) );
	GuardNgin_Lock::leave_pool();
	$f = fopen( $file, 'c+' );
	flock( $f, LOCK_EX );
	same( 'server: another website is at work: a change in the middle goes on all the same', array( true, false ), array( $S::may( $O ), GuardNgin_Lock::pooled() ) );
	$GLOBALS['stub_timer'] = true;
	std_all();
	same( 'server: and it ends', array( false, 1 ), array( GuardNgin_Standard::busy(), (int) get_option( 'toy' )['lock'] ) );
	// Nothing is open: only a new look at the settings.
	$GLOBALS['cron'] = array();
	$asked           = count( Std_Toy::$did );
	GuardNgin_Standard_Timer::go_on();
	$at = isset( $GLOBALS['cron'][ $O ] ) ? $GLOBALS['cron'][ $O ] - time() : 0;
	same( 'server: a look waits some minutes', array( $asked, true ), array( count( Std_Toy::$did ), $at >= 119 && $at <= 300 ) );
	// The clean-up after removed plugins: it waits too, but not with something moved aside and not tested.
	three_end();
	$K     = GuardNgin_Clean_Timer::HOOK;
	$clean = static function ( $step, $n = 0 ) use ( $K, $S ) {
		unset( $GLOBALS['options'][ $S::CHAIN ] );
		$at = array( 'key' => 'x', 'step' => $step, 'n' => $n, 'part' => 0, 'tries' => 0, 'time' => time() );
		update_option( GuardNgin_Clean_Timer::AT, $at );
		$GLOBALS['cron'] = array();
		GuardNgin_Clean_Timer::work();
		$next = isset( $GLOBALS['cron'][ $K ] ) ? $GLOBALS['cron'][ $K ] - time() : 0;
		$is   = array( get_option( GuardNgin_Clean_Timer::AT ) === $at, $next >= 119 && $next <= 300 );
		delete_option( GuardNgin_Clean_Timer::AT );
		return $is;
	};
	foreach ( array( 'prove', 'pages', 'copy', 'site', 'off', 'drop', 'look', 'build', 'verify' ) as $step ) {
		same( "server: the clean-up waits before \"$step\"", array( true, true ), $clean( $step ) );
	}
	foreach ( array( 'away', 'compare', 'light', 'test', 'back', 'swap', 'site' ) as $step ) {
		same( "server: the clean-up does not wait in \"$step\"", false, $clean( $step, 'site' === $step ? 1 : 0 )[1] ); // join 160: asked by the time of its timer. Its work needs a real database, see test-clean.php.
	}
	preg_match_all( '~function step_(\w+)~', file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-clean.php' ), $steps );
	same( 'server: every step of the clean-up was decided', array(), array_diff( $steps[1], array( 'prove', 'moved', 'sure', 'pages', 'copy', 'site', 'off', 'drop', 'look', 'build', 'verify', 'away', 'compare', 'light', 'test', 'back', 'swap' ) ) );
	three_long();
	flock( $f, LOCK_UN );
	fclose( $f );
	three_end();

	// Its next request is one of those that the website calls itself, after a breath.
	three_long();
	$posts                  = array();
	$GLOBALS['post_server'] = static function ( $url ) use ( &$posts ) {
		$posts[] = $url;
	};
	$S::$nap = static function ( $seconds ) use ( &$posts ) {
		$posts[] = 'breath of ' . round( $seconds );
	};
	foreach ( array( $O => 'settings', $C => 'the cache plugin', GuardNgin_Redirects::MOVE => 'the redirects' ) as $hook => $name ) {
		$posts                   = array();
		$GLOBALS['cron']         = array( $hook => time() );
		$_SERVER['REQUEST_TIME'] = time();
		$S::may( $hook );
		$S::call();
		same( "server: $name, the next request", array( array( 'breath of ' . $S::BREATH, 1 ), false ), array( array( $posts[0] ?? '', isset( $posts[1] ) ? substr_count( $posts[1], '/wp-cron.php' ) : 0 ), GuardNgin_Lock::pooled() ) );
	}
	$S::$nap = null;
	unset( $GLOBALS['post_server'], $GLOBALS['stub_timer'], $GLOBALS['options'][ $S::CHAIN ] );
	three_end();

	// A backup that GuardNgin has started is work too. One of somebody else is not ours.
	$main = file_get_contents( GUARDNGIN_DIR . 'guardngin.php' );
	same( 'server: the code is there', 1, preg_match( "~foreach \( array\( 'updraft_backupnow_backup_all', 'updraft_backup_resume' \) as .guardngin_name \) \{.*?^\}~ms", $main, $m ) );
	$GLOBALS['hooks'] = array();
	eval( $m[0] ); // phpcs:ignore Squiz.PHP.Eval -- the code of the plugin itself.
	$holds = static function ( $state, $hook ) {
		GuardNgin_Lock::leave_pool();
		$GLOBALS['options'] = $state ? array( 'guardngin_backup_new' => $state ) : array();
		do_action( $hook );
		$is = GuardNgin_Lock::pooled();
		GuardNgin_Lock::leave_pool();
		return $is;
	};
	$new = array( 'time' => time(), 'was' => 0, 'own' => true, 'keep' => array(), 'end' => 0, 'bad' => '' );
	same( 'server: our backup has the place, in each of its requests', array( true, true ), array( $holds( $new, 'updraft_backupnow_backup_all' ), $holds( $new, 'updraft_backup_resume' ) ) );
	same( 'server: not a backup of somebody else, and not one after ours has ended', array( false, false, false ), array( $holds( array(), 'updraft_backup_resume' ), $holds( array( 'own' => false ) + $new, 'updraft_backup_resume' ), $holds( array( 'end' => time() ) + $new, 'updraft_backup_resume' ) ) );
	$GLOBALS['hooks'] = array();
} );

group( 'three: who asks again', static function () {
	// "half" means for the settings of a plugin: it goes on by itself. The page and the command line would ask in vain.
	$page = file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-admin.php' );
	$cli  = file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-cli.php' );
	same( 'again: not for the settings of a plugin', array( 1, 1 ), array( preg_match( '~\$half\s*= ! empty\( \$r\[\'half\'\] \) && ! GuardNgin_Standard::has\( \$fix \)~', $page ), preg_match( '~while \( \( ! empty\( \$r\[\'half\'\] \) && ! GuardNgin_Standard::has\( \$args\[0\] \) \)~', $cli ) ) );
	same( 'again: which ones', array( true, true, false, false ), array( GuardNgin_Standard::has( 'standard-aios' ), GuardNgin_Standard::has( 'standard-updraft-install' ), GuardNgin_Standard::has( 'https-address' ), GuardNgin_Standard::has( 'cache-swap' ) ) );
} );

if ( ! function_exists( 'rocket_clean_files' ) ) {
	function rocket_clean_files( $urls ) {
		$GLOBALS['cleaned'] = array_merge( isset( $GLOBALS['cleaned'] ) ? $GLOBALS['cleaned'] : array(), $urls );
	}
}

group( 'three: WP Rocket has saved the login page of WPS Hide Login', static function () {
	slo_site();
	$GLOBALS['cleaned'] = array();
	$web                = $GLOBALS['server'];
	$GLOBALS['server']  = static function ( $url, $args = array() ) use ( $web ) {
		$r = $web( $url, $args );
		if ( 'https://www.example.com/shop-door/' === $url && ! in_array( $url, $GLOBALS['cleaned'], true ) ) {
			unset( $r['headers']['set-cookie'] ); // The copy from before the move.
		}
		return $r;
	};
	$r = GuardNgin_Fixes::apply( 'standard-login', 'automatic' );
	same( 'the old copy goes, so the move works', array( true, 'new', array( 'https://www.example.com/shop-door/' ) ), array( $r['ok'], slo_on(), $GLOBALS['cleaned'] ) );
} );

group( 'three: UpdraftPlus goes off again', static function () {
	$GLOBALS['options'] = array( 'guardngin_backup_new' => array( 'time' => time() + 60, 'was' => 0, 'own' => true, 'keep' => array(), 'end' => 0, 'bad' => '' ) );
	$GLOBALS['cron']    = array( 'updraft_backup' => time() + 90, GuardNgin_Backup_New::CALL => time() + 60 );
	GuardNgin_Standard_Updraft::leave();
	same( 'the new backup that was planned goes too, with its note', array( array(), false ), array( $GLOBALS['cron'], get_option( 'guardngin_backup_new' ) ) );
} );

require_once GUARDNGIN_DIR . 'includes/checks/updates.php';
if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
	function is_plugin_active_for_network() {
		return false;
	}
}

/** What the points about the plugins say. @return array Id => status, title, detail. */
function three_updates() {
	$GLOBALS['site_options']['_site_transient_update_plugins'] = (object) array( 'response' => array(), 'no_update' => array() );
	$out = array();
	foreach ( array_filter( GuardNgin_Check_Updates::compare() ) as $i ) {
		$out[ $i['id'] ] = array( $i['status'], $i['title'], $i['detail'] );
	}
	return $out;
}

group( 'three: nobody is told to delete a plugin that Undo needs', static function () {
	is_file( ABSPATH . 'wp-admin/includes/update.php' ) || file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
	$door  = 'wps-hide-login/wps-hide-login.php';
	$cf7db = 'advanced-cf7-db/advanced-cf7-db.php';
	$names = array( GUARDNGIN_BASENAME => 'GuardNgin', SWAP_WPSC => 'WP Super Cache', $door => 'WPS Hide Login', $cf7db => 'Advanced CF7 DB', 'left/left.php' => 'Left', 'really-simple-ssl/rlrsssl-really-simple-ssl.php' => 'Really Simple Security', 'wp-rocket/wp-rocket.php' => 'WP Rocket', GuardNgin_Redirect_Move::PLUGIN => 'Redirection' );
	$line  = static function ( $fix, $days, $old = array(), $more = array() ) {
		return $more + array( 'key' => 'k' . $fix, 'time' => time() - $days * DAY_IN_SECONDS, 'fix' => $fix, 'by' => 'Anna', 'ok' => true, 'undone' => 0, 'message' => 'x', 'old' => $old, 'new' => array() );
	};
	$site  = static function ( $has, $options = array() ) use ( $names ) {
		$GLOBALS['options'] = $options + array( 'active_plugins' => array( GUARDNGIN_BASENAME ) );
		$GLOBALS['plugins'] = array();
		$GLOBALS['themes']  = array(); // Another part leaves one behind, and then the plan of deletions has its say too.
		foreach ( array_merge( array( GUARDNGIN_BASENAME ), $has ) as $file ) {
			$GLOBALS['plugins'][ $file ] = array( 'Name' => $names[ $file ], 'Version' => '1' );
		}
		return three_updates();
	};
	$day   = static function ( $days ) {
		return wp_date( 'Y-m-d', time() + $days * DAY_IN_SECONDS );
	};
	$cache = static function ( $days ) {
		return array( 'guardngin_cache_old' => GuardNgin_Sealed::sealed( 'guardngin_cache_old', array( 'time' => time() - $days * DAY_IN_SECONDS, 'fix' => 'cache-swap', 'old' => array( SWAP_WPSC ) ) ) );
	};
	$free  = 'Free plugin: delete. Paid plugin: save a zip first, then delete.';

	$i = $site( array( SWAP_WPSC ), $cache( 2 ) );
	same( 'the old cache plugin: a notice with the day', array( 'info', 'Plugins that are off and kept for Undo: 1', 'WP Super Cache: kept until ' . $day( 28 ) . ', so that Undo works. Do not delete it before that day.' ), $i['updates-inactive'] );
	same( 'and the point about plugins that are not needed says nothing against it', false, isset( $i['updates-not-needed'] ) );
	// lane https-only: a plugin that the website needs for https.
	$ssl   = 'really-simple-ssl/rlrsssl-really-simple-ssl.php';
	$https = static function ( $row ) use ( $site, $ssl ) {
		$i = $site( array( $ssl ), array( 'active_plugins' => array( GUARDNGIN_BASENAME, $ssl ), 'rsssl_options' => $row ) );
		return isset( $i['updates-not-needed'] ) ? $i['updates-not-needed'][2] : '';
	};
	same( 'Really Simple Security only for https: nobody is told to remove it', '', $https( array( 'ssl_enabled' => true, 'redirect' => 'htaccess' ) ) );
	same( '... with a firewall of its own: as before', 1, preg_match( '~Only one security plugin~', $https( array( 'ssl_enabled' => true, 'enable_firewall' => 1 ) ) ) );

	$i = $site( array( SWAP_WPSC, 'left/left.php' ), $cache( 2 ) );
	same( 'one more that nobody needs: only that one counts', array( 'ask', 'Plugins that are switched off: 1', "Left. $free Not in this number: WP Super Cache: kept until " . $day( 28 ) . ', so that Undo works. Do not delete it before that day.' ), $i['updates-inactive'] );
	$i = $site( array( SWAP_WPSC ), $cache( 31 ) );
	same( 'after 30 days it can go', array( array( 'ask', 'Plugins that are switched off: 1', "WP Super Cache. $free" ), true ), array( $i['updates-inactive'], isset( $i['updates-not-needed'] ) ) );
	$i = $site( array( SWAP_WPSC ) );
	same( 'somebody else switched it off: as before', array( 'ask', true ), array( $i['updates-inactive'][0], isset( $i['updates-not-needed'] ) ) );

	// Before the change, and after Undo: the point cache-others offers WP Rocket, so no other point may say that one of the two can go.
	$both = array( 'active_plugins' => array( GUARDNGIN_BASENAME, SWAP_WPSC ) );
	$i    = $site( array( SWAP_WPSC, 'wp-rocket/wp-rocket.php' ), $both );
	same( 'WP Rocket waits beside another cache plugin', array( array( 'ok', 'No plugins that are switched off', 'Not counted: WP Rocket. It can take the place of WP Super Cache.' ), false ), array( $i['updates-inactive'], isset( $i['updates-not-needed'] ) ) );
	$i = $site( array( SWAP_WPSC, 'wp-rocket/wp-rocket.php', 'left/left.php' ), $both );
	same( 'one more that nobody needs', array( 'ask', 'Plugins that are switched off: 1', "Left. $free Not counted: WP Rocket. It can take the place of WP Super Cache." ), $i['updates-inactive'] );
	$i = $site( array( SWAP_WPSC, 'wp-rocket/wp-rocket.php' ), $both + array( 'guardngin_cache_swap' => GuardNgin_Sealed::sealed( 'guardngin_cache_swap', array( 'stage' => 'look', 'time' => time(), 'end' => 0, 'ok' => false, 'undo' => false, 'old' => array( SWAP_WPSC ) ) ) ) );
	same( 'the change has just begun: WP Rocket was not on yet, so it is not there for Undo', 'Not counted: WP Rocket. It can take the place of WP Super Cache.', $i['updates-inactive'][2] );
	$i = $site( array( 'wp-rocket/wp-rocket.php' ) );
	same( 'without another one it is an ordinary plugin that is off', array( 'ask', "WP Rocket. $free" ), array( $i['updates-inactive'][0], $i['updates-inactive'][2] ) );

	// In the middle of the change the way back needs both.
	$GLOBALS['options'] = array( 'active_plugins' => array( GUARDNGIN_BASENAME ), 'guardngin_cache_swap' => GuardNgin_Sealed::sealed( 'guardngin_cache_swap', array( 'stage' => 'bare', 'time' => time(), 'end' => 0, 'ok' => false, 'undo' => false, 'old' => array( SWAP_WPSC ) ) ) );
	same( 'while the cache plugin changes: both stay', array( SWAP_WPSC, 'wp-rocket/wp-rocket.php' ), array_keys( GuardNgin_Fixes::kept() ) );

	$login = array( 'address' => '', 'redirect' => '', 'old' => '1' );
	$i     = $site( array( $door ), array( 'guardngin_fix_log' => array( $line( 'standard-login', 10, $login ) ) ) );
	same( 'WPS Hide Login', array( 'info', 'WPS Hide Login: kept until ' . $day( 20 ) . ', so that Undo works. Do not delete it before that day.' ), array( $i['updates-inactive'][0], $i['updates-inactive'][2] ) );
	foreach ( array( 'Undo was pressed' => $line( 'standard-login', 10, $login, array( 'undone' => time() ) ), 'it did not work' => $line( 'standard-login', 10, $login, array( 'ok' => false ) ), 'longer ago' => $line( 'standard-login', 31, $login ), 'it was off before' => $line( 'standard-login', 10, array( 'address' => '' ) ) ) as $why => $one ) {
		$i = $site( array( $door ), array( 'guardngin_fix_log' => array( $one ) ) );
		same( "$why: nothing is kept", array( 'ask', "WPS Hide Login. $free" ), array( $i['updates-inactive'][0], $i['updates-inactive'][2] ) );
	}

	$i = $site( array( $cf7db, $door ), array( 'guardngin_vault' => array( 'old' => array( $cf7db ) ), 'guardngin_fix_log' => array( $line( 'vault-import', 3 ), $line( 'standard-login', 10, $login ) ) ) );
	same( 'the old plugin with the enquiries too, each with its own day', array( 'info', 'Plugins that are off and kept for Undo: 2', 'Advanced CF7 DB: kept until ' . $day( 27 ) . ', so that Undo works. WPS Hide Login: kept until ' . $day( 20 ) . ', so that Undo works. Do not delete them before that day.' ), $i['updates-inactive'] );
	$i = $site( array( GuardNgin_Redirect_Move::PLUGIN ), array( 'guardngin_fix_log' => array( $line( 'redirect-move', 4, array( 'plugin' => GuardNgin_Redirect_Move::PLUGIN ) ) ) ) );
	same( 'Redirection, when GuardNgin has its list and all is tested: nothing is kept', array( 'ask', "Redirection. $free" ), array( $i['updates-inactive'][0], $i['updates-inactive'][2] ) );
	$site( array( $cf7db, $door ) );
	$GLOBALS['options']['active_plugins'][] = $cf7db;
	$GLOBALS['options']['active_plugins'][] = $door;
	same( 'somebody switched them on again: all is well', array( 'ok', 'No plugins that are switched off' ), array_slice( three_updates()['updates-inactive'], 0, 2 ) );
} );

group( 'three: the older fixes and somebody who switches a plugin off in the same moment', static function () {
	$gn    = GUARDNGIN_BASENAME;
	$fv    = 'form-vault/form-vault.php';
	$cf7db = 'sb_divi_contact_form_db/sb_divi_contact_form_db.php';
	is_dir( WP_PLUGIN_DIR . '/' . dirname( $cf7db ) ) || mkdir( WP_PLUGIN_DIR . '/' . dirname( $cf7db ), 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/' . $cf7db, '<?php' );
	// A new request, in which WordPress remembers this list.
	$begin = static function ( $list ) {
		sort( $list );
		$GLOBALS['options']['active_plugins'] = $list;
		$GLOBALS['cache']                     = array();
		$GLOBALS['at_start']                  = array( 'active_plugins' );
		GuardNgin_Plugin_List::begin();
	};
	$site  = static function ( $list ) use ( $begin ) {
		vault_site();
		vault_ours();
		$begin( $list );
	};
	$now   = static function () {
		$list = array_values( $GLOBALS['options']['active_plugins'] );
		sort( $list );
		return $list;
	};
	$busy  = static function ( $file ) {
		$GLOBALS['on_activate'] = pl_other( $file );
		add_action( 'deactivated_plugin', pl_other( $file ) );
	};
	$is    = static function ( ...$list ) {
		sort( $list );
		return $list;
	};

	$site( array( $gn, PL_ONE, PL_TWO ) );
	$busy( PL_TWO );
	$r = GuardNgin_Vault_Install::install();
	same( 'Form Vault goes on: the other one stays off', array( true, $is( $gn, PL_ONE, $fv ) ), array( $r['ok'], $now() ) );
	$begin( array( $gn, PL_ONE, PL_TWO, $fv ) );
	GuardNgin_Vault_Install::undo();
	same( 'Undo of it: the same', $is( $gn, PL_ONE ), $now() );

	$site( array( $gn, PL_ONE ) );
	$busy( $gn );
	$r = GuardNgin_Vault_Install::install();
	same( 'GuardNgin itself is switched off meanwhile: it stays off, and Form Vault goes too', array( false, array( PL_ONE ), 1 ), array( $r['ok'], $now(), substr_count( $r['message'], 'GuardNgin itself was switched off in the meantime.' ) ) );

	$site( array( $gn, PL_TWO, $fv ) );
	GuardNgin_Vault::keep( array( 'trial' => time() - 200 ) );
	add_filter( 'pre_update_option_active_plugins', static function ( $v ) {
		call_user_func( pl_other( PL_TWO ) );
		return $v;
	}, 1 );
	GuardNgin_Vault_Install::broken_off();
	same( 'the installation that stopped half-way', array( array( $gn ), 0 ), array( $now(), GuardNgin_Vault::state( 'trial' ) ) );

	$site( array( $gn, PL_TWO, $fv, $cf7db ) );
	$GLOBALS['fv']['import'] = array( 'found' => 10 ) + $GLOBALS['fv']['import'];
	GuardNgin_Job::clock();
	$busy( PL_TWO );
	$r = GuardNgin_Fixes::apply( 'vault-import' );
	same( 'the old plugin with the enquiries goes off', array( true, $is( $gn, $fv ) ), array( $r['ok'], $now() ) );
	$begin( array( $gn, PL_TWO, $fv ) );
	$r = GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
	same( 'and comes back with Undo', array( true, $is( $gn, $fv, $cf7db ) ), array( $r['ok'], $now() ) );

	$smush = 'resmushit-image-optimizer/resmushit.php';
	$site( array( $gn, PL_TWO, $smush ) );
	$busy( PL_TWO );
	$r = GuardNgin_Fixes::apply( 'resmushit-off' );
	same( 'reSmush.it goes off', array( true, array( $gn ) ), array( $r['ok'], $now() ) );
	pl_end();
} );

group( 'three: no page cache saves a login page', static function () {
	$GLOBALS['hooks'] = array();
	GuardNgin_Standard_Timer::init();
	same( 'it waits for the login page', true, ! empty( $GLOBALS['hooks']['login_init'] ) ); // WPS Hide Login loads wp-login.php of WordPress, also after an Undo of the move.
	// In a PHP of its own: a mark stays for the whole request, and another part can have set it here.
	$code = 'define("ABSPATH","/x/");require ' . var_export( GUARDNGIN_DIR . 'includes/class-guardngin-standard-timer.php', true ) . ';echo (int) defined("DONOTCACHEPAGE");GuardNgin_Standard_Timer::login();echo (int) DONOTCACHEPAGE;';
	same( 'nothing has marked that request, and then the login page is marked', '01', trim( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' 2>&1' ) ) );
} );
$GLOBALS['options'] = array();
$GLOBALS['cron']    = array();
$GLOBALS['hooks']   = array();
$GLOBALS['server']  = null;
