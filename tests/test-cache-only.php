<?php
/**
 * WP Rocket is the only cache plugin: which one goes by itself, which one stays and why, when nothing may happen, and what is deleted of the
 * saved pages. The change itself is in test-swap.php, and deleting a plugin with a copy is in test-goes.php. The real plugins were tried
 * on a real WordPress, see QA-CHECKLIST.md.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'goes', 'swap' ) as $gn_file ) { // Its website for deleting.
	require_once $gn_file;
}

const ONLY_AO = 'autoptimize/autoptimize.php';
const ONLY_SG = 'sg-cachepress/sg-cachepress.php';

/** UpdraftPlus made a complete backup right now. */
function only_backup() {
	$dir = WP_CONTENT_DIR . '/updraft';
	is_dir( $dir ) || mkdir( $dir, 0755, true );
	$file = tempnam( sys_get_temp_dir(), 'gn' );
	$z    = new ZipArchive();
	$z->open( $file, ZipArchive::OVERWRITE );
	$z->addFromString( 'plugins/a/a.php', str_repeat( '<?php // A file. ', 50 ) );
	$z->close();
	$zip = file_get_contents( $file );
	unlink( $file );
	$set = array();
	foreach ( array( 'db', 'plugins', 'themes', 'uploads', 'others' ) as $part ) {
		$name = 'backup_2026-12-31-0300_Site_0123456789ab-' . $part . ( 'db' === $part ? '.gz' : '.zip' );
		file_put_contents( "$dir/$name", 'db' === $part ? gzencode( "# WordPress MySQL database backup\n\nCREATE TABLE `ab_options` ( a int );\n/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n" ) : $zip );
		$set[ $part ]           = 'db' === $part ? $name : array( $name );
		$set[ $part . '-size' ] = filesize( "$dir/$name" );
	}
	clearstatcache();
	$GLOBALS['options']['updraft_backup_history'] = array( time() => $set );
}

/** From now on it is night at this website, or day. */
function only_hour( $night ) {
	$GLOBALS['options']['gmt_offset'] = 1;
	$GLOBALS['zone']                  = '+00:00';
	for ( $h = -11; $h <= 12 && GuardNgin_Schedule::is_night() !== $night; $h++ ) {
		$GLOBALS['zone'] = sprintf( '%s%02d:00', $h < 0 ? '-' : '+', abs( $h ) );
	}
}

/** A website as in test-swap.php, at night, with a backup. */
function only_site( $on, $more = array() ) {
	swap_site( $on );
	$GLOBALS['options'] = $more + $GLOBALS['options'];
	only_backup();
	only_hour( true );
}

/** The point in short. */
function only_point() {
	$all = GuardNgin_Cache_Only::points();
	return $all ? array( $all[0]['id'], $all[0]['status'], isset( $all[0]['who'] ) ? $all[0]['who'] : '', isset( $all[0]['fix'] ) ? $all[0]['fix'] : '' ) : array();
}

group( 'cache only: the lists', static function () {
	$own  = GuardNgin_Cache_Only::PLUGINS;
	$list = GuardNgin_Clean_List::all();
	same( 'every cache plugin that GuardNgin knows', array(), array_merge( array_diff( array_keys( GuardNgin_Cache_Others::ALL ), $own ), array_diff( $own, array_keys( GuardNgin_Cache_Others::ALL ) ) ) );
	foreach ( $own as $slug => $file ) {
		same( "$slug: its folder goes, and only that one", array( dirname( $file ) ), isset( $list[ $slug ]['dirs'] ) ? $list[ $slug ]['dirs'] : null );
		same( "$slug: one name everywhere", GuardNgin_Cache_Others::ALL[ $file ]['name'], $list[ $slug ]['name'] );
		// What the real plugin left on a real website.
		foreach ( GuardNgin_Cache_Others::LEFT[ $file ]['options'] as $option ) {
			same( "$slug: its settings", true, GuardNgin_Clean_List::fits( $list[ $slug ]['options'], rtrim( $option, '_.-' ) . ( preg_match( '~[_.-]$~', $option ) ? substr( $option, -1 ) . 'x' : '' ) ) || GuardNgin_Clean_List::fits( $list[ $slug ]['options'], $option . '_x' ) );
		}
		foreach ( GuardNgin_Cache_Others::LEFT[ $file ]['timers'] as $job ) {
			same( "$slug: its timed jobs", true, GuardNgin_Clean_List::fits( $list[ $slug ]['jobs'], $job ) );
		}
		foreach ( GuardNgin_Cache_Others::LEFT[ $file ]['files'] as $path ) {
			$sweep = array_filter( array_keys( GuardNgin_Cache_Only::SAVED ), static function ( $p ) use ( $path ) {
				return $p === $path || 0 === strpos( $p, $path . '/' );
			} );
			same( "$slug: $path goes one way or the other", true, $sweep || isset( $list[ $slug ]['folders'][ $path ] ) || in_array( $path, array( 'cache/config', 'cache/log', 'cache/tmp' ), true ) );
		}
	}
	foreach ( array( 'shell.php', 'a/shell.php', 'x.php.html', 'wp-config.php' ) as $bad ) {
		foreach ( GuardNgin_Cache_Only::SAVED as $path => $rule ) {
			'x.php.html' === $bad || same( "$path: no $bad", false, GuardNgin_Clean_List::fits( $rule, $bad, true ) );
		}
		foreach ( $own as $slug => $file ) {
			foreach ( isset( $list[ $slug ]['folders'] ) ? $list[ $slug ]['folders'] : array() as $path => $rule ) {
				'x.php.html' === $bad || same( "$slug $path: no $bad", false, GuardNgin_Clean_List::fits( $rule, $bad ) );
			}
		}
	}
	same( 'no package, and no address in the code', array( '', 0 ), array( GuardNgin_Cache_Only::package(), preg_match( '~https?://~', file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-cache-only.php' ) ) ) );
} );

group( 'cache only: which one goes', static function () {
	foreach ( array(
		'WP Super Cache'                             => array( SWAP_WPSC, array(), false, '' ),
		'LiteSpeed Cache'                            => array( SWAP_LS, array( 'litespeed.conf.cache' => '1' ), false, '' ),
		'LiteSpeed Cache without its setting'        => array( SWAP_LS, array(), false, '' ),
		'LiteSpeed Cache, page cache off'            => array( SWAP_LS, array( 'litespeed.conf.cache' => '0' ), false, 'switched off here' ),
		'Autoptimize'                                => array( ONLY_AO, array(), false, 'saves no pages' ),
		'Hummingbird'                                => array( GuardNgin_Cache_Only::PLUGINS['hummingbird'], array( 'wphb_settings' => array( 'page_cache' => array( 'enabled' => true ) ) ), false, '' ),
		'Hummingbird, page cache off'                => array( GuardNgin_Cache_Only::PLUGINS['hummingbird'], array( 'wphb_settings' => array( 'page_cache' => array( 'enabled' => false ) ) ), false, 'switched off here' ),
		'Breeze'                                     => array( GuardNgin_Cache_Only::PLUGINS['breeze'], array( 'breeze_basic_settings' => array( 'breeze-active' => '1' ) ), false, '' ),
		'Breeze, page cache off'                     => array( GuardNgin_Cache_Only::PLUGINS['breeze'], array( 'breeze_basic_settings' => array( 'breeze-active' => '0' ) ), false, 'switched off here' ),
		'Breeze in front of Varnish'                 => array( GuardNgin_Cache_Only::PLUGINS['breeze'], array(), true, 'hosting company' ),
		'Speed Optimizer on another server'          => array( ONLY_SG, array( 'siteground_optimizer_file_caching' => '1', 'siteground_optimizer_enable_cache' => '0' ), false, '' ),
		'Speed Optimizer, only the cache of a server that is not here' => array( ONLY_SG, array( 'siteground_optimizer_file_caching' => '0', 'siteground_optimizer_enable_cache' => '1' ), false, '' ),
		'Speed Optimizer, both off'                  => array( ONLY_SG, array( 'siteground_optimizer_file_caching' => '0', 'siteground_optimizer_enable_cache' => '0' ), false, 'switched off here' ),
		'Speed Optimizer at SiteGround'              => array( ONLY_SG, array( 'siteground_optimizer_file_caching' => '1' ), true, 'hosting company' ),
		'WP Super Cache in front of Varnish'         => array( SWAP_WPSC, array(), true, '' ),
	) as $name => $t ) {
		only_site( array( $t[0] ), $t[1] );
		GuardNgin_Cache_Only::$varnish = $t[2];
		$why                           = GuardNgin_Cache_Only::stays( $t[0] );
		same( $name, array( '' === $t[3], '' === $t[3] ? array( $t[0] ) : array() ), array( '' === $why, GuardNgin_Cache_Only::going() ) );
		same( "$name: why", true, '' === $t[3] || false !== strpos( $why, $t[3] ) );
		same( "$name: the point", array( 'cache-others', '' === $t[3] ? 'fix' : 'info', 'team', 'cache-swap' ), only_point() );
	}
	GuardNgin_Cache_Only::$varnish = false;
} );

group( 'cache only: the point', static function () {
	GuardNgin_Cache_Only::$varnish = false;
	only_site( array() );
	same( 'none', array(), only_point() );
	only_site( array( SWAP_WPSC ) );
	same( 'goes in the next night', array( 'cache-others', 'fix', 'team', 'cache-swap' ), only_point() );
	same( 'nothing is needed for it', '', GuardNgin_Cache_Only::needs() );
	unset( $GLOBALS['options']['updraft_backup_history'] );
	same( 'no backup: it is looked at again', true, ! empty( GuardNgin_Cache_Only::points()[0]['waits'] ) );
	same( '... each hour', true, GuardNgin_Again::is_cheap( 'cache', 'others' ) );
	$day = time() + DAY_IN_SECONDS;
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array( 'cache-swap' => array( 'why' => 'failed', 'time' => time(), 'message' => 'x.', 'until' => $day ) );
	same( '... after a try that did not work: from the day of the next one on', array( 'until' => $day ), GuardNgin_Cache_Only::points()[0]['waits'] );
	unset( $GLOBALS['options'][ GuardNgin_Fixes::OFF ] );
	same( 'no backup: it waits, and GuardNgin makes one', array( array( 'cache-others', 'info', 'team', 'cache-swap' ), true ), array( only_point(), '' !== GuardNgin_Cache_Only::needs() ) );
	only_backup();
	// Somebody took it back.
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array( 'cache-swap' => array( 'why' => 'undone', 'time' => time(), 'message' => '', 'until' => 0 ) );
	$i = GuardNgin_Cache_Only::points()[0];
	same( 'after an Undo: no promise for the next night, only the button', array( 'info', 'team', 'cache-swap', 1, 0 ), array( $i['status'], $i['who'], $i['fix'], substr_count( $i['detail'], 'Somebody took the change back' ), substr_count( $i['detail'], 'in the next night' ) ) );
	unset( $GLOBALS['options'][ GuardNgin_Fixes::OFF ] );
	// WP Rocket is not here.
	unlink( WP_PLUGIN_DIR . '/' . SWAP_ROCKET );
	$i = GuardNgin_Cache_Only::points()[0];
	same( 'no WP Rocket: a calm point, the other one stays on', array( 'info', 'team', '', 1, 1 ), array( $i['status'], $i['who'], isset( $i['fix'] ) ? $i['fix'] : '', substr_count( $i['detail'], 'never without a cache' ), substr_count( $i['detail'], 'has no package of it' ) ) );
	same( '... and no backup is made for it', '', GuardNgin_Cache_Only::needs() );
	$r = GuardNgin_Cache_Swap::start( 'cache-swap', true );
	same( '... and nothing starts', array( false, array( SWAP_WPSC ), false ), array( $r['ok'], get_option( 'active_plugins' ), GuardNgin_Cache_Swap::is_open() ) );
	// Others are only named.
	swap_site( array() );
	$GLOBALS['options']['active_plugins'] = array( 'nitropack/main.php' );
	$i = GuardNgin_Cache_Only::points()[0];
	same( 'one that GuardNgin does not know well', array( 'info', 'team', 'Another cache plugin is active: NitroPack' ), array( $i['status'], $i['who'], $i['title'] ) );
	// An object cache of the hosting company is no cache plugin of this list.
	$GLOBALS['options']['active_plugins'] = array( 'redis-cache/redis-cache.php', 'wp-optimize/wp-optimize.php', 'jetpack-boost/jetpack-boost.php', 'sqlite-object-cache/sqlite-object-cache.php' );
	same( 'an object cache and a tool for images are not named', array(), only_point() );
	// Somebody installs one again and again.
	only_site( array( SWAP_WPSC ) );
	$line = array( 'key' => 'a', 'fix' => 'cache-swap', 'by' => 'automatic', 'ok' => true, 'undone' => false, 'time' => time() - DAY_IN_SECONDS, 'message' => '', 'old' => null, 'new' => null );
	$log  = static function ( $lines ) {
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = $lines;
		$GLOBALS['memory']                          = array();
	};
	$log( array( $line, $line ) );
	same( 'twice: it goes again', array( false, 'fix' ), array( GuardNgin_Cache_Only::again(), only_point()[1] ) );
	$log( array( $line, $line, $line ) );
	same( 'three times: a person looks', array( true, 'info', '' ), array( GuardNgin_Cache_Only::again(), only_point()[1], GuardNgin_Cache_Only::needs() ) );
	$log( array( $line, $line, array( 'by' => 'somebody' ) + $line, array( 'undone' => time() ) + $line, array( 'time' => time() - 31 * DAY_IN_SECONDS ) + $line, array( 'ok' => false ) + $line ) );
	same( 'a click, an Undo, a failure and an old one do not count', false, GuardNgin_Cache_Only::again() );
} );

group( 'cache only: when it starts by itself', static function () {
	GuardNgin_Cache_Only::$varnish = false;
	$go = static function ( $auto = true ) {
		$r = GuardNgin_Cache_Swap::start( 'cache-swap', $auto );
		return array( $r['ok'], isset( $r['later'] ) ? $r['later'] : '', GuardNgin_Cache_Swap::is_open() );
	};
	only_site( array( SWAP_WPSC ) );
	only_hour( false );
	same( 'not by day', array( false, 'night', false ), $go() );
	only_site( array( SWAP_WPSC ) );
	unset( $GLOBALS['options']['updraft_backup_history'] );
	same( 'not without a backup', array( false, 'night', false ), $go() );
	same( 'a person can, as before', array( true, '', true ), $go( false ) );
	same( '... and as long as it goes on, the point is looked at again', true, GuardNgin_Check_Cache::others()[0]['waits'] ?? false );
	only_site( array( ONLY_AO ) );
	same( 'not one that stays', array( false, 'night', false ), $go() );
	same( 'a person can', array( true, '', true ), $go( false ) );
	only_site( array( SWAP_WPSC ) );
	GuardNgin_Sealed::put( GuardNgin_Security_Swap::STATE, array( 'stage' => 'look', 'end' => 0, 'slug' => 'wordfence' ) );
	same( 'not while the security plugin is changed', array( false, 'night', false ), $go() );
	if ( class_exists( 'WooCommerce', false ) ) { // php -d auto_prepend_file=<a file with this class> tests/run.php cache-only
		only_site( array( SWAP_LS ) );
		$was = array( get_option( 'active_plugins' ), file_get_contents( WP_CONTENT_DIR . '/object-cache.php' ) );
		same( 'not in a shop whose object cache would go', array( false, 'night', false ), $go() );
		same( '... everything stays on', $was, array( get_option( 'active_plugins' ), file_get_contents( WP_CONTENT_DIR . '/object-cache.php' ) ) );
		same( '... it is a question, and no backup is made for it', array( array( 'cache-others', 'ask', '', 'cache-swap-shop' ), '' ), array( only_point(), GuardNgin_Cache_Only::needs() ) );
		only_site( array( SWAP_WPSC ) );
		same( 'in a shop without such an object cache it goes', array( true, '', true ), $go() );
	}
	only_site( array( SWAP_WPSC, ONLY_AO ) );
	same( 'two: only the one that saves pages', array( array( true, '', true ), array( SWAP_WPSC ), 'automatic' ), array( $go(), GuardNgin_Cache_Swap::state()['old'], GuardNgin_Cache_Swap::state()['by'] ) );
	swap_run();
	same( '... and the other one stays on', array( ONLY_AO, SWAP_ROCKET ), get_option( 'active_plugins' ) );
	same( '... WP Rocket has the place of the first one', array( true, false ), array( GuardNgin_Cache_Only::handed( 'super-cache' ), GuardNgin_Cache_Only::handed( 'autoptimize' ) ) );
	$s = get_option( GuardNgin_Cache_Swap::STATE );
	GuardNgin_Sealed::put( GuardNgin_Cache_Swap::STATE, array( 'end' => 0 ) + $s );
	same( '... not while a change runs', false, GuardNgin_Cache_Only::handed( 'super-cache' ) );
	update_option( GuardNgin_Cache_Swap::STATE, $s );
	update_option( 'active_plugins', array() );
	same( '... not when WP Rocket is off', false, GuardNgin_Cache_Only::handed( 'super-cache' ) );
	update_option( 'active_plugins', array( SWAP_ROCKET, SWAP_WPSC ) );
	same( '... not when the old one is on again', false, GuardNgin_Cache_Only::handed( 'super-cache' ) );
	// Undo after the plugin was deleted, and its copy is gone.
	update_option( 'active_plugins', array( SWAP_ROCKET ) );
	same( 'the files are there', '', GuardNgin_Cache_Only::bring( array( SWAP_WPSC ) ) );
	unlink( WP_PLUGIN_DIR . '/' . SWAP_WPSC );
	same( 'no files and no copy', 'There is no copy of WP Super Cache any more.', GuardNgin_Cache_Only::bring( array( SWAP_WPSC ) ) );
} );

group( 'cache only: an update and the emergency button wait for the whole Undo', static function () { // join 1.7.0
	only_site( array( SWAP_WPSC ) );
	GuardNgin_Cache_Swap::start( 'cache-swap' );
	swap_run();
	same( 'half done: not after the change', '', GuardNgin_Standard::half_done() );
	GuardNgin_Cache_Swap::undo( get_option( GuardNgin_Cache_Swap::OLD )['time'] );
	$is = array();
	swap_run( '', 1, static function ( $stage ) use ( &$is ) {
		$is[ $stage ] = array( GuardNgin_Standard::at_work(), GuardNgin_Standard::half_done(), GuardNgin_Suspect::waits() );
	} );
	$say = 'GuardNgin is still bringing a plugin back.';
	same( 'half done: while the files come', array( '', $say, $say ), $is['files'] );
	unset( $is['files'] );
	$say = 'GuardNgin is changing the cache plugin at the moment.';
	same( 'half done: in each step after that', array( true, array( array( $say, $say, $say ) ) ), array( count( $is ) > 2, array_values( array_unique( $is, SORT_REGULAR ) ) ) );
	same( 'half done: not after the end', array( true, '', '' ), array( GuardNgin_Cache_Swap::state()['ok'], GuardNgin_Standard::half_done(), GuardNgin_Suspect::waits() ) );
} );

group( 'cache only: Undo, and its file is not there', static function () {
	// Another request writes older settings back in the same moment: then the plugin takes its file away again.
	$early = WP_CONTENT_DIR . '/advanced-cache.php';
	foreach ( array( 'once' => array( 2, true, '' ), 'always' => array( 2, false, 'WP Super Cache did not write its file advanced-cache.php again' ) ) as $how => $want ) {
		only_site( array( SWAP_WPSC ) );
		GuardNgin_Cache_Swap::start( 'cache-swap' );
		swap_run();
		GuardNgin_Cache_Swap::undo( get_option( GuardNgin_Cache_Swap::OLD )['time'] );
		$sets  = 0;
		$steps = swap_run( '', 1, static function ( $stage ) use ( &$sets, $how, $early ) {
			$sets += 'back_set' === $stage ? 1 : 0;
			if ( 'back_test' === $stage && ( 1 === $sets || 'always' === $how ) ) {
				@unlink( $early );
			} elseif ( 'back_test' === $stage ) {
				file_put_contents( $early, '<?php // WP SUPER CACHE 1.2' );
			}
		} );
		$s = GuardNgin_Cache_Swap::state();
		same( "$how: told once more, and not again and again", $want, array( count( array_keys( $steps, 'back_set', true ) ), $s['ok'], $want[2] && false !== strpos( $s['why'], $want[2] ) ? $want[2] : '' ) );
	}
} );

group( 'cache only: what somebody writes into the database does nothing', static function () {
	$S     = 'GuardNgin_Cache_Swap';
	$files = static function () {
		clearstatcache();
		return array( file_get_contents( ABSPATH . 'wp-config.php' ), file_get_contents( ABSPATH . '.htaccess' ), get_option( 'active_plugins' ) );
	};
	// A real change, stopped in the middle: with real sums of wp-config.php.
	$begin = static function () use ( $S ) {
		only_site( array( SWAP_LS ) );
		file_put_contents( ABSPATH . 'wp-config.php', "<?php\ndefine( 'WP_CACHE', true );\n\$a = 1;\n" );
		$S::start( 'cache-swap' );
		for ( $n = 0; $n < 40 && 'full' !== $S::state( true )['stage']; $n++ ) {
			$S::go_on();
		}
		return get_option( $S::STATE );
	};
	$php = "define( 'WP_CACHE', eval( \$_GET['x'] ) );\n";
	$bad = array(
		'PHP in wp-config.php'        => array( 'rows', static function ( $v ) use ( $php ) {
			$v[0] = array( array( 1, 1, $php ) );
			return $v;
		}, 'eval(' ),
		'the end of PHP in a comment' => array( 'rows', static function ( $v ) {
			$v[0] = array( array( 1, 1, "define( 'WP_CACHE', true ); // ?><b>evil\n" ) );
			return $v;
		}, 'evil' ),
		'a line in .htaccess'         => array( 'lines', static function () {
			return "AddHandler php .evil\n";
		}, 'evil' ),
		'a line beside a good block'  => array( 'block', static function () {
			return "# BEGIN WP Rocket\n# END WP Rocket\nAddHandler php .evil\n";
		}, 'evil' ),
		'a line for PHP in the block of the old plugin' => array( 'lines', static function () {
			return "# BEGIN LSCACHE\nAddHandler php .evil\n# END LSCACHE\n";
		}, 'evil' ),
		'a line for PHP in the block of WP Rocket' => array( 'block', static function () {
			return "# BEGIN WP Rocket\nAddHandler php .evil\n# END WP Rocket\n";
		}, 'evil' ),
	);
	foreach ( $bad as $what => $x ) {
		foreach ( array( false, true ) as $good ) {
			$s            = $begin();
			$s['stage']   = 'back_set';
			$s['undo']    = false;
			$s[ $x[0] ]   = $x[1]( $s[ $x[0] ] );
			update_option( 'active_plugins', array( SWAP_LS ) );
			$was          = $files();
			$good ? GuardNgin_Sealed::put( $S::STATE, $s, true ) : update_option( $S::STATE, $s );
			$S::watch();
			$S::go_on();
			if ( $good ) {
				same( "$what, with a good seal: still not there", array( false, 'back_set' !== $S::state()['stage'] ), array( false !== strpos( implode( '', array_slice( $files(), 0, 2 ) ), $x[2] ), true ) );
			} else {
				same( "$what: nothing is written, and nothing runs", array( $was, false ), array( $files(), $S::is_open() ) );
			}
		}
	}
	$s          = $begin();
	$s['stage'] = 'back_on';
	$s['old']   = array( 'evil/evil.php' );
	GuardNgin_Sealed::put( $S::STATE, $s, true );
	$S::go_on();
	same( 'a plugin that GuardNgin does not know: not switched on', false, in_array( 'evil/evil.php', get_option( 'active_plugins' ), true ) );
	$s['end'] = 0;
	update_option( $S::STATE, $s );
	GuardNgin_Check_Cache::others();
	same( 'the check alone leaves the note as it is', $s, get_option( $S::STATE ) );
	$i = GuardNgin_Runner::step( 'cache', 'others', new GuardNgin_Job() );
	same( 'a calm point for our team', array( 'cache-note-changed', 'info', 'team' ), array( $i[0]['id'], $i[0]['status'], $i[0]['who'] ) );
	GuardNgin_Runner::step( 'cache', 'others', new GuardNgin_Job() );
	$said = static function ( $text ) {
		return count( array_filter( GuardNgin_Events::all(), static function ( $e ) use ( $text ) {
			return false !== strpos( $e['title'], $text );
		} ) );
	};
	same( 'one line in History', 1, $said( 'did nothing with it' ) );

	// The note for Undo.
	only_site( array( SWAP_WPSC ) );
	$S::start( 'cache-swap' );
	swap_run();
	$note = get_option( $S::OLD );
	update_option( $S::OLD, array( 'lines' => "AddHandler php .evil\n" ) + $note );
	same( 'another note for Undo: no Undo, and nothing is deleted because of it', array( false, false, false ), array( $S::can_undo( $note['time'] ), $S::undo( $note['time'] )['ok'], GuardNgin_Cache_Only::handed( 'super-cache' ) ) );
	update_option( $S::OLD, $note );
	same( 'the real one works', array( true, true ), array( $S::can_undo( $note['time'] ), GuardNgin_Cache_Only::handed( 'super-cache' ) ) );
	$S::undo( $note['time'] );
	GuardNgin_Sealed::put( $S::STATE, array( 'stage' => 'nothing', 'why' => 'A file of the copy could not be read.' ) + get_option( $S::STATE ), true );
	swap_run();
	same( 'somebody asked for Undo, and it did not work: it is not deleted any more', array( false, false ), array( $S::state()['ok'], GuardNgin_Cache_Only::handed( 'super-cache' ) ) );
	$home = WP_PLUGIN_DIR . '/wp-super-cache/';
	foreach ( array( "define('WP_CACHE', true); // Added by W3 Total Cache", "define( 'WP_CACHE', true ); // By Speed Optimizer by SiteGround", "define( 'WPCACHEHOME', '$home' );", "\tdefine( \"WP_CACHE\", false );", "define( 'WPCACHEHOME', WP_CONTENT_DIR . '/plugins/wp-super-cache/' ); //Added by WP-Cache Manager" ) as $line ) {
		same( "a plain line comes back: $line", true, $S::is_plain( $line ) );
	}
	foreach ( array( "define( 'WPCACHEHOME', '/tmp/x/' );", "define( 'WPCACHEHOME', WP_CONTENT_DIR . '/uploads/wp-super-cache/' );", "define( 'WPCACHEHOME', '{$home}../../uploads/' );", "define( 'WPCACHEHOME', true );", "define( 'WP_CACHE', 'x' );", "define( 'WP_CACHE', x() );", "define( 'WP_CACHE', true ); x();", "define( 'WP_CACHE', true ); // ?><?php x(); ", "define( 'OTHER', true );" ) as $line ) {
		same( "this one does not: $line", false, $S::is_plain( $line ) );
	}
	foreach ( array( 'AddHandler application/x-httpd-php .jpg', "<Files x>\n SetHandler php-script\n</Files>", 'AddType application/x-httpd-php .jpg', 'php_value auto_prepend_file /tmp/x', "AddHan\\\ndler x .jpg", 'RewriteRule .* - [L,H=application/x-httpd-php]', 'Options +ExecCGI', 'AddOutputFilter INCLUDES .html', 'Action x /x.php' ) as $line ) {
		same( "a line that runs something: $line", true, $S::runs( "# BEGIN WP Rocket\n$line\n# END WP Rocket\n" ) );
	}
	foreach ( array( 'AddType font/woff2 .woff2', 'AddOutputFilterByType DEFLATE text/html', 'RewriteRule .* - [E=WPR_SSL:-https]', 'RewriteRule ^(.*) "/wp-content/cache/wp-rocket/%{HTTP_HOST}%{REQUEST_URI}/index.html" [L]', 'RewriteRule .* - [E=Cache-Control:no-autoflush]', 'RewriteRule .* x.webp [T=image/webp,L]', 'RewriteRule ^index\.php$ - [L]', 'SetEnvIfNoCase Request_URI \.gz$ no-gzip', 'Options -MultiViews' ) as $line ) {
		same( "a line of a cache plugin: $line", false, $S::runs( $line ) );
	}
} );

group( 'cache only: Undo waits for the files, and does not hold them up', static function () {
	$S = 'GuardNgin_Cache_Swap';
	only_site( array( SWAP_WPSC ) );
	$S::start( 'cache-swap' );
	same( 'the change itself: the clean-up waits', array( true, true ), array( $S::holds(), '' !== GuardNgin_Standard::at_work() ) );
	swap_run();
	$S::undo( get_option( $S::OLD )['time'] );
	// The copy of a big plugin needs more than one request. Its folder can be there before its tables and settings are.
	$at = static function ( $step, $tries = 1 ) {
		update_option( GuardNgin_Clean_Timer::AT, array( 'key' => 'abc', 'step' => $step, 'n' => 1, 'part' => 7, 'tries' => $tries, 'time' => time() ) );
	};
	foreach ( array( array( 'verify', 1 ), array( 'swap', 1 ), array( 'swap', 3 ) ) as $x ) {
		$at( $x[0], $x[1] );
		$S::go_on();
		same( "$x[0], $x[1]: the clean-up goes on, and Undo waits for it", array( false, '', 'files' ), array( $S::holds(), GuardNgin_Standard::at_work(), $S::state( true )['stage'] ) );
	}
	$next = static function ( $in ) use ( $S, $at ) {
		$at( 'verify' );
		GuardNgin_Schedule::at( GuardNgin_Clean_Timer::HOOK, $in ? time() + $in : 0 );
		$S::go_on();
		return wp_next_scheduled( GuardNgin_Clean_Timer::HOOK ) - time();
	};
	same( 'its timer is lost, or 30 days away: planned again. A near one stays', array( 10, 10, 120 ), array( $next( 0 ), $next( 30 * DAY_IN_SECONDS ), $next( 120 ) ) );
	wp_clear_scheduled_hook( GuardNgin_Clean_Timer::HOOK );
	delete_option( GuardNgin_Clean_Timer::AT );
	$S::go_on();
	same( 'then it goes on, and the next clean-up waits', array( 'before', true, true ), array( $S::state( true )['stage'], $S::holds(), '' !== GuardNgin_Standard::at_work() ) );
	swap_run();
	same( '... to its end', array( true, array( SWAP_WPSC ), false ), array( $S::state()['ok'], get_option( 'active_plugins' ), $S::holds() ) );
} );

// join 160, from the kill trial.
group( 'cache only: two kills in the last step, and an Undo that puts nothing back', static function () {
	$S    = 'GuardNgin_Cache_Swap';
	$line = static function () {
		$log = array_values( wp_list_filter( GuardNgin_Fixes::log(), array( 'fix' => 'cache-swap' ) ) );
		return end( $log );
	};
	only_site( array( SWAP_WPSC ) );
	GuardNgin_Fixes::apply( 'cache-swap', 'Anna' );
	$steps = swap_run( 'end', 2 );
	same( 'killed twice at the end', array( 2, true ), array( count( array_keys( $steps, 'KILLED', true ) ), $S::state( true )['ok'] ) );
	GuardNgin_Fixes::undo( $line()['key'] );
	same( 'Undo begins to count at 0', array( 0, 0 ), array( $S::state( true )['at'], $S::state( true )['tries'] ) );
	same( 'while the files come, no other long change begins', array( '', true ), array( GuardNgin_Standard::at_work(), '' !== GuardNgin_Standard::others_work() ) );
	// The clean-up does not come to its end for 7 hours.
	update_option( GuardNgin_Clean_Timer::AT, array( 'key' => 'abc', 'step' => 'swap', 'n' => 1, 'part' => 7, 'tries' => 1, 'time' => time() ) );
	GuardNgin_Sealed::put( 'guardngin_cache_swap', array( 'time' => time() - 7 * HOUR_IN_SECONDS ) + $S::state( true ), true );
	swap_run();
	delete_option( GuardNgin_Clean_Timer::AT );
	wp_clear_scheduled_hook( GuardNgin_Clean_Timer::HOOK );
	$said = count( array_filter( GuardNgin_Events::all(), static function ( $e ) {
		return 0 === strpos( $e['title'], 'Nothing was put back.' );
	} ) );
	same( 'nothing was put back: that is in History, and the button is there again', array( false, 1, true, 0, false ), array( $S::state( true )['ok'], $said, $line()['ok'], $line()['undone'], GuardNgin_Fixes::is_over( $line() ) ) );
	GuardNgin_Fixes::undo( $line()['key'] );
	swap_run();
	same( 'a second Undo brings it back', array( array( SWAP_WPSC ), true, true ), array( swap_is()[0], $S::state( true )['ok'], $line()['undone'] > 0 ) );
} );

group( 'clean timer: a job whose timer is lost or far away', static function () {
	swap_site( array() );
	$next = static function ( $in ) {
		GuardNgin_Schedule::at( GuardNgin_Clean_Timer::HOOK, $in ? time() + $in : 0 );
		GuardNgin_Clean_Timer::look();
		$is = wp_next_scheduled( GuardNgin_Clean_Timer::HOOK );
		return $is ? $is - time() : 0;
	};
	same( 'no job: nothing is planned, and the 30 days of the copies stay', array( 0, 30 * DAY_IN_SECONDS ), array( $next( 0 ), $next( 30 * DAY_IN_SECONDS ) ) );
	update_option( GuardNgin_Clean_Timer::AT, array( 'key' => 'abc', 'step' => 'verify', 'n' => 1, 'part' => 7, 'tries' => 1, 'time' => time() ) );
	same( 'a job: in a minute. A near one and the 6 hours of a new try stay', array( 60, 60, 120, 6 * HOUR_IN_SECONDS ), array( $next( 0 ), $next( 30 * DAY_IN_SECONDS ), $next( 120 ), $next( 6 * HOUR_IN_SECONDS ) ) );
	delete_option( GuardNgin_Clean_Timer::AT );
	wp_clear_scheduled_hook( GuardNgin_Clean_Timer::HOOK );
} );

group( 'cache only: saved pages', static function () {
	swap_site( array() );
	$dir = WP_CONTENT_DIR . '/cache';
	$put = static function ( $path, $text = 'x' ) use ( $dir ) {
		is_dir( dirname( "$dir/$path" ) ) || mkdir( dirname( "$dir/$path" ), 0777, true );
		file_put_contents( "$dir/$path", $text );
	};
	$id = str_repeat( 'a1', 16 );
	// Not time(): once in 65,536 seconds the four bytes begin with "<?", and such a file stays.
	$put( "db/remaining/a1/$id.php", pack( 'L', 1798700000 ) . '<?php exit; ?>a:1:{i:0;s:1:"x";}' );
	$put( "object/posts/a1/$id.php", pack( 'L', 1798700000 ) . '<?php exit; ?>x' );
	$put( "object/posts/a2/$id.php", '<?php eval( $_POST["a"] );' );
	$put( "object/posts/a3/$id.php", '<?php eval( $_POST["a"] ); exit; ?>' );
	$put( 'page_enhanced/www.example.com/_index.html_gzip' );
	$put( 'page_enhanced/www.example.com/shell.php', '<?php // x' );
	$put( 'minify/818c0.js_meta' );
	$put( 'supercache/www.example.com/index.html' );
	$put( 'mine/index.html' );
	same( 'done', true, GuardNgin_Cache_Only::tidy( array( GuardNgin_Cache_Only::PLUGINS['w3tc'] ) ) );
	$left = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
		$left[] = substr( $f->getPathname(), strlen( $dir ) + 1 );
	}
	sort( $left );
	same( 'what W3 Total Cache saved is gone, and nothing else', array( 'mine/index.html', "object/posts/a2/$id.php", "object/posts/a3/$id.php", 'page_enhanced/www.example.com/shell.php', 'supercache/www.example.com/index.html' ), $left );
	same( 'empty folders too', array( false, false ), array( is_dir( "$dir/db" ), is_dir( "$dir/minify" ) ) );
	// A link leads to another place.
	mkdir( "$dir/real" );
	file_put_contents( "$dir/real/index.html", 'x' );
	symlink( "$dir/real", "$dir/supercache/link" );
	GuardNgin_Cache_Only::tidy( array( SWAP_WPSC ) );
	same( 'not behind a link', array( true, false ), array( is_file( "$dir/real/index.html" ), is_file( "$dir/supercache/www.example.com/index.html" ) ) );
	symlink( "$dir/real/index.html", "$dir/supercache/index.html" );
	GuardNgin_Cache_Only::tidy( array( SWAP_WPSC ) );
	same( 'and no link itself: somebody made it', true, is_link( "$dir/supercache/index.html" ) );
	unlink( "$dir/supercache/index.html" );
	unlink( "$dir/supercache/link" );
	wipe( $dir );
} );

group( 'cache only: who names the old plugin', static function () {
	only_site( array( SWAP_LS ) );
	$has   = array( 'tables' => array(), 'options' => array( 'litespeed.conf.cache' => 1 ), 'jobs' => array(), 'folders' => array( 'litespeed' ) );
	$read  = new ReflectionMethod( 'GuardNgin_Clean_Proof', 'text' );
	PHP_VERSION_ID < 80100 && $read->setAccessible( true );
	$names = static function ( $text, $who ) use ( $has, $read ) {
		$s = GuardNgin_Clean_Proof::begin( array( 'litespeed' => $has ) );
		unset( $s['used']['litespeed'] );
		$read->invokeArgs( null, array( &$s, $text, $who ) );
		return isset( $s['used']['litespeed'] );
	};
	$code = "<?php if ( get_option( 'litespeed.conf.cache' ) ) { do_action( 'litespeed_purge_all' ); }";
	same( 'before the change everybody counts', true, $names( $code, 'the theme Divi' ) );
	GuardNgin_Cache_Swap::start( 'cache-swap' );
	swap_run();
	same( 'WP Rocket has its place', true, GuardNgin_Cache_Only::handed( 'litespeed' ) );
	same( 'a theme that only empties its cache does not count', false, $names( $code, 'the theme Divi' ) );
	same( 'nor a plugin', false, $names( $code, 'the plugin wp-rocket' ) );
	same( 'a file that is always loaded does', true, $names( $code, 'wp-content/mu-plugins/mine.php' ) );
	same( 'the name of the web server is not the folder', false, $names( "<?php \$server = 'litespeed';", 'wp-config.php' ) );
	same( 'the folder is', true, $names( "<?php include WP_CONTENT_DIR . '/litespeed/x.php';", 'wp-config.php' ) );
	$s = GuardNgin_Clean_Proof::begin( array( 'super-cache' => array( 'tables' => array(), 'options' => array(), 'jobs' => array(), 'folders' => array( 'wp-cache-config.php' ) ) ) );
	$own = "<?php \$cache_path = WP_CONTENT_DIR . '/cache/'; // wp-cache-config.php of supercache";
	$is  = array();
	foreach ( array( 'wp-content/wp-cache-config.php', 'wp-content/other.php' ) as $who ) {
		$s['used'] = array();
		$read->invokeArgs( null, array( &$s, $own, $who ) );
		$is[] = isset( $s['used']['super-cache'] );
	}
	same( 'its own file in wp-content does not count, another one does', array( false, true ), $is );
	// The real file names the folder of the plugin too, and the plugin goes with it.
	$s['find']['super-cache']['whole'] = GuardNgin_Goes_Use::find( array( 'kind' => 'plugin', 'dirs' => array( 'wp-super-cache' ), 'files' => array( 'wp-super-cache/wp-cache.php' ), 'on' => false, 'slug' => 'super-cache' ) );
	$own                               = "<?php define( 'WPCACHEHOME', WP_CONTENT_DIR . '/plugins/wp-super-cache/' );";
	$is                                = array();
	foreach ( array( 'wp-content/wp-cache-config.php', 'wp-config.php' ) as $who ) {
		$s['used'] = array();
		$read->invokeArgs( null, array( &$s, $own, $who ) );
		$is[] = isset( $s['used']['super-cache'] );
	}
	same( 'also not when it names the folder of the plugin', array( false, true ), $is );
	$is = array();
	foreach ( array( "<?php // @link https://wordpress.org/plugins/wp-super-cache/\n", "<?php include WP_CONTENT_DIR . '/plugins/wp-super-cache/x.php'; // https://wordpress.org/plugins/wp-super-cache/" ) as $code ) {
		$s['used'] = array();
		$read->invokeArgs( null, array( &$s, $code, 'the theme Divi' ) );
		$is[] = isset( $s['used']['super-cache'] );
	}
	same( 'the address of its page on wordpress.org is no file of it', array( false, true ), $is );
	// As in test-swap.php, for the parts that come after this one.
	unset( $GLOBALS['server'], $_SERVER['SERVER_SOFTWARE'], $GLOBALS['zone'] );
	$GLOBALS['on_activate']        = null;
	$GLOBALS['options']            = array();
	GuardNgin_Cache_Only::$varnish = null;
	foreach ( array( 'advanced-cache.php', 'object-cache.php' ) as $f ) {
		@unlink( WP_CONTENT_DIR . "/$f" );
	}
	@unlink( ABSPATH . '.htaccess' );
	@unlink( ABSPATH . 'wp-config.php' );
	wipe( WP_CONTENT_DIR . '/cache' );
	wipe( WP_CONTENT_DIR . '/updraft' );
	wipe( WP_PLUGIN_DIR );
} );

group( 'cache only: it goes the same night', static function () {
	$rocket = GuardNgin_Cache_Others::ROCKET;
	$old    = GuardNgin_Sealed::sealed( GuardNgin_Cache_Swap::OLD, array( 'time' => time(), 'fix' => 'cache-swap', 'old' => array( SWAP_WPSC ) ) );
	$site   = static function () use ( $rocket, $old ) {
		goes_ready( array( SWAP_WPSC => 'WP Super Cache', $rocket => 'WP Rocket' ), array(), array( $rocket ), array( GuardNgin_Cache_Swap::OLD => $old ) );
	};
	$begins = static function ( $by ) {
		GuardNgin_Cache_Only::after( array( SWAP_WPSC ), $by );
		clearstatcache();
		return ! file_exists( WP_PLUGIN_DIR . '/wp-super-cache' ); // In a test all steps are done at once.
	};
	$site();
	goes_hour( true );
	same( 'its group, and there is no day to wait for', array( 'cache', '' ), array( GuardNgin_Goes::unit( 'super-cache' )['what'], GuardNgin_Goes::stops( 'super-cache', true ) ) );
	$fine = $GLOBALS['options']['guardngin_results']['hacked'];
	$GLOBALS['options']['guardngin_results']['hacked']['items'][] = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' );
	same( 'a sign of a break-in: nothing is deleted, also not after a click', array( false, false ), array( $begins( 'automatic' ), $begins( 'Anna' ) ) );
	$GLOBALS['options']['guardngin_results']['hacked'] = $fine;
	goes_hour( false );
	same( 'by day only after a click', array( false, true ), array( $begins( 'automatic' ), $begins( 'Anna' ) ) );
	$site();
	goes_hour( true );
	update_option( 'active_plugins', array( 'guardngin/guardngin.php', $rocket, SWAP_WPSC ) );
	same( 'not when somebody has switched it on again', false, $begins( 'automatic' ) );
	update_option( 'active_plugins', array( 'guardngin/guardngin.php', $rocket ) );
	same( 'at night by itself', true, $begins( 'automatic' ) );
	goes_hour( false );
} );
