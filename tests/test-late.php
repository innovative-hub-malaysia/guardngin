<?php
/**
 * New pictures that wait: a timer that is lost, since when they wait, and sizes that a plugin makes again and again.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/tools-pictures.php';

$P       = 'GuardNgin_Pictures';
$P::$wait = 1;
if ( ! $P::engine() ) {
	echo "SKIPPED late: this PHP has no imagick or gd with WebP\n";
	return;
}

if ( ! function_exists( '_get_cron_array' ) ) {
	function _get_cron_array() {
		return gn_cron_list();
	}
}
if ( ! function_exists( 'get_plugins' ) ) {
	function get_plugins() {
		return $GLOBALS['plugins'];
	}
}

// A queue without its timer, seen on a real website.
pictures( 'the timer is lost', static function () use ( $P ) {
	$S = 'GuardNgin_Schedule';
	$A = 'GuardNgin_Again';
	attachment( 5, 'a.jpg', array(), 86400 * 2000 );
	picture( 'a.jpg' );
	$lost = static function () use ( $P, $S ) {
		$GLOBALS['cron'] = array();
		// The round has nothing else to do.
		$GLOBALS['options'][ $S::LAST ] = array( 'look' => 1, 'daily' => time(), 'weekly' => time() );
		update_post_meta( 5, $P::QUEUE, array( 'n' => 0, 'tries' => 0 ) );
	};
	foreach ( array( 'the round' => array( $S, 'start' ), 'the look every hour' => array( $A, 'timer' ) ) as $who => $does ) {
		$lost();
		$does();
		GuardNgin_Lock::leave_pool();
		$at = wp_next_scheduled( $P::HOOK );
		same( "lost timer: $who plans it again", true, $at && $at <= time() + 70 );
		same( "lost timer: $who notes since when it waits", true, abs( (int) get_post_meta( 5, $P::QUEUE )['time'] - time() ) < 5 );
		delete_option( 'guardngin_round' );
	}
	delete_post_meta( 5, $P::QUEUE );
	$GLOBALS['cron'] = array();
	$P::mend();
	same( 'lost timer: nothing waits, nothing is planned', false, wp_next_scheduled( $P::HOOK ) );
	// PHP is killed in the middle of the work: WordPress has taken the timer out of its list before.
	$lost();
	$seen = null;
	GuardNgin_Rules::set_sending( '' );
	$GLOBALS['server'] = static function () use ( &$seen, $P ) {
		// The first question of the work. Whatever happens from here on, the timer is there.
		$seen = null === $seen ? wp_next_scheduled( $P::HOOK ) : $seen;
		return array( 'code' => 500, 'headers' => array(), 'body' => '' );
	};
	$P::run();
	GuardNgin_Lock::leave_pool();
	GuardNgin_Rules::set_sending( 'yes' );
	$P::run();
	GuardNgin_Lock::leave_pool();
	same( 'lost timer: planned before the work begins', true, $seen > time() );
	same( 'lost timer: and no timer stays when all is done', array( '', false ), array( get_post_meta( 5, $P::QUEUE ), wp_next_scheduled( $P::HOOK ) ) );
} );

pictures( 'two requests write the list of timers', static function () use ( $P ) {
	$S = 'GuardNgin_Schedule';
	// This request has read the list before another one took the timer out: the picture needs a new one.
	$GLOBALS['cron']      = array();
	$GLOBALS['cron_seen'] = array( 'cron' => array( $P::HOOK => time() + 30 ) );
	$P::plan( 60 );
	same( 'two requests: an old list does not say that the timer is there', true, isset( $GLOBALS['cron'][ $P::HOOK ] ) );
	// A part of the round has worked for some seconds, and meanwhile an upload has planned its timer.
	$GLOBALS['cron']      = array( $P::HOOK => time() + 60 );
	$GLOBALS['cron_seen'] = array( 'cron' => array() );
	$S::at( $S::PART, time() + 2 );
	same( 'two requests: the round does not throw the timer of the pictures away', array( true, true ), array( isset( $GLOBALS['cron'][ $P::HOOK ] ), isset( $GLOBALS['cron'][ $S::PART ] ) ) );
	unset( $GLOBALS['cron_seen'] );
} );

pictures( 'late', static function () use ( $P ) {
	$late = static function ( $row, $timers ) use ( $P ) {
		$GLOBALS['cron']            = array();
		$GLOBALS['options']['cron'] = array();
		foreach ( $timers as $hook => $age ) {
			$GLOBALS['cron'][ $hook ]                                  = time() - $age;
			$GLOBALS['options']['cron'][ time() - $age ][ $hook ][]    = array();
		}
		update_post_meta( 5, $P::QUEUE, $row + array( 'n' => 0, 'tries' => 0 ) );
		$out = array();
		foreach ( GuardNgin_Check_Pictures::problems() as $i ) {
			$out[] = $i['id'] . ( false === stripos( $i['detail'], 'hosting company whether' ) ? '' : ' hosting' );
		}
		return $out;
	};
	$day = DAY_IN_SECONDS;
	attachment( 5, 'a.jpg', array(), 2000 * $day );
	same( 'late: a picture of 2020, in the queue since a minute', array(), $late( array( 'time' => time() - 60 ), array( $P::HOOK => 0 ) ) );
	same( 'late: from 1.4.1, nobody knows since when', array(), $late( array(), array( $P::HOOK => 2 * $day ) ) );
	same( 'late: the timer is lost, that is ours', array(), $late( array( 'time' => time() - 2 * $day ), array() ) );
	same( 'late: two days, but the timer runs', array(), $late( array( 'time' => time() - 2 * $day ), array( $P::HOOK => 300, 'wp_version_check' => 2 * $day ) ) );
	same( 'late: only ours did not run', array( 'pictures-timer' ), $late( array( 'time' => time() - 2 * $day ), array( $P::HOOK => 2 * $day, 'guardngin_round' => 2 * $day, 'wp_version_check' => 300 ) ) );
	same( 'late: no timer runs', array( 'pictures-late hosting' ), $late( array( 'time' => time() - 2 * $day ), array( $P::HOOK => 2 * $day, 'wp_version_check' => 2 * $day ) ) );
	$GLOBALS['stub_timer'] = true;
	$last                  = 'GuardNgin_Schedule::LAST';
	$GLOBALS['options'][ constant( $last ) ] = array( 'daily' => time() - 3 * $day );
	same( 'late: nobody came for two days, and now the timer runs', array(), $late( array( 'time' => time() - 2 * $day ), array( $P::HOOK => 2 * $day, 'wp_version_check' => 2 * $day ) ) );
	$GLOBALS['options'][ constant( $last ) ] = array( 'daily' => time() - $day, 'weekly' => time() - 5 * $day );
	same( 'late: a round ran since, so the round at night says it too', array( 'pictures-timer' ), $late( array( 'time' => time() - 2 * $day ), array( $P::HOOK => 2 * $day, 'wp_version_check' => 300 ) ) );
	same( 'late: a round ran since, and the timers of others wait too', array( 'pictures-late hosting' ), $late( array( 'time' => time() - 2 * $day ), array( $P::HOOK => 2 * $day, 'wp_version_check' => 2 * $day ) ) );
	$GLOBALS['stub_timer'] = false;
	$GLOBALS['stub_refuse'] = $P::HOOK;
	same( 'refused: WordPress does not take the timer', array( 'pictures-timer' ), $late( array( 'time' => time() - 60 ), array() ) );
	$n = array( 'all' => 5, 'done' => 2, 'copies' => 2, 'left' => 0, 'before' => 0, 'after' => 0, 'disk' => 0 );
	$s = GuardNgin_Old_Pictures::state();
	$w = static function ( $stuck ) use ( $n, $s ) {
		return substr_count( GuardNgin_Check_Pictures::judge_progress( $n, $s + array( 'stuck' => $stuck ) )[0]['detail'], 'at night' );
	};
	same( 'refused: the card does not say "at night"', array( 1, 0 ), array( $w( false ), $w( true ) ) );
	unset( $GLOBALS['stub_refuse'] );
	// The time is the one of the first call, and stays through the work.
	picture( 'a.jpg' );
	$GLOBALS['posts'][5]['time'] = time() - 60;
	delete_post_meta( 5, $P::QUEUE );
	$P::uploaded( array(), 5 );
	same( 'late: noted with the upload', true, abs( get_post_meta( 5, $P::QUEUE )['time'] - time() ) < 5 );
	update_post_meta( 5, $P::QUEUE, array( 'n' => 0, 'tries' => 0, 'time' => 77 ) );
	$P::uploaded( array(), 5 );
	same( 'late: a second upload does not begin to wait anew', 77, get_post_meta( 5, $P::QUEUE )['time'] );
} );

pictures( 'made again with the same bytes', static function () use ( $P ) {
	$up   = $GLOBALS['uploads'];
	$file = picture( 'logo.jpg' );
	$size = picture( 'logo-150x100.jpg', 150, 100, 97 );
	$meta = array( 'sizes' => array( 'thumbnail' => array( 'file' => 'logo-150x100.jpg' ) ) );
	attachment( 5, 'logo.jpg', $meta );
	$P::uploaded( $meta, 5 );
	$P::run();
	GuardNgin_Lock::leave_pool();
	$GLOBALS['posts'][5]['time'] = time() - 2000 * DAY_IN_SECONDS;
	touch( "$size.webp", 1000 );
	$GLOBALS['cron'] = array();
	$data            = file_get_contents( $size );
	$t               = time() + 10;
	$again           = static function ( $with = null ) use ( $P, $size, $meta, $data, &$t ) {
		file_put_contents( $size, null === $with ? $data : $with );
		touch( $size, $t += 5 );
		clearstatcache();
		$P::uploaded( $meta, 5 );
		clearstatcache();
		return array( is_file( "$size.webp" ) ? filemtime( "$size.webp" ) : 0, is_array( get_post_meta( 5, $P::QUEUE ) ), (bool) wp_next_scheduled( $P::HOOK ), '' !== get_post_meta( 5, $P::SAVED ) );
	};
	$say = static function () {
		return array_values( array_filter( GuardNgin_Check_Pictures::problems(), static function ( $i ) {
			return 'pictures-remade' === $i['id'];
		} ) );
	};
	same( 'same bytes: its copy, its numbers and the queue stay as they were', array( 1000, false, false, true ), $again() );
	same( 'same bytes: one time says nothing', array(), $say() );
	$again();
	$P::uploaded( $meta, 5 );
	$P::uploaded( $meta, 5 );
	same( 'same bytes: the files were not made again since', array(), $say() );
	same( 'same bytes: the third time, and still nothing to do', array( 1000, false, false, true ), $again() );
	$i = $say();
	same( 'same bytes: one information', array( 1, 'info', 'The sizes of one picture are made again and again' ), array( count( $i ), $i[0]['status'], $i[0]['title'] ) );
	same( 'same bytes: which picture, and what it costs', array( true, true ), array( false !== strpos( $i[0]['detail'], 'logo.jpg' ), false !== strpos( $i[0]['detail'], 'uncached pages slower' ) ) );
	$row          = get_post_meta( 5, $P::REMADE );
	$row['last'] -= 8 * DAY_IN_SECONDS;
	update_post_meta( 5, $P::REMADE, $row );
	same( 'same bytes: over since a week', array(), $say() );
	$again();
	same( 'same bytes: after a week it has to be proven anew', array(), $say() );
	// Another picture of the same size in bytes.
	$other                          = $data;
	$other[ strlen( $other ) - 20 ] = chr( ord( $other[ strlen( $other ) - 20 ] ) ^ 1 );
	$run = static function () use ( $P ) {
		$P::run();
		GuardNgin_Lock::leave_pool();
		clearstatcache();
	};
	same( 'same size, other bytes: one look takes nothing away, the timer shall look', array( 1000, true, true, true ), $again( $other ) );
	$run();
	same( 'same size, other bytes: the timer makes the copy new', array( true, false, '', true ), array( is_file( "$size.webp" ), 1000 === filemtime( "$size.webp" ), get_post_meta( 5, $P::QUEUE ), '' !== get_post_meta( 5, $P::SAVED ) ) );
	// Another visitor is writing it at this moment: half of the same file.
	touch( "$size.webp", 1000 );
	$half = substr( $other, 0, 2000 );
	same( 'half-written: nothing goes', array( 1000, true, true, true ), $again( $half ) );
	same( 'half-written: nothing goes by the next visitor either', array( 1000, true, true, true ), $again( $half ) );
	update_post_meta( 5, $P::QUEUE, array( 'n' => 2 ) + get_post_meta( 5, $P::QUEUE ) );
	$run();
	same( 'half-written: the place goes back before any copy can go', 0, get_post_meta( 5, $P::QUEUE )['n'] );
	same( 'half-written: the timer waits too', array( 1000, true, true ), array( filemtime( "$size.webp" ), ! empty( get_post_meta( 5, $P::QUEUE )['look'] ), (bool) wp_next_scheduled( $P::HOOK ) ) );
	same( 'half-written: it is no broken picture', '', get_post_meta( 5, $P::FAILED ) );
	$again( $other );
	$run();
	same( 'half-written: whole again, and its copy was never away', array( 1000, '', true ), array( filemtime( "$size.webp" ), get_post_meta( 5, $P::QUEUE ), '' !== get_post_meta( 5, $P::SAVED ) ) );
	// A file that is other for longer is no longer in the hands of somebody.
	file_put_contents( $size, $data );
	touch( $size, time() - 60 );
	clearstatcache();
	$P::uploaded( $meta, 5 );
	clearstatcache();
	same( 'other since a minute: its copy goes at once', array( false, true, '' ), array( is_file( "$size.webp" ), is_array( get_post_meta( 5, $P::QUEUE ) ), get_post_meta( 5, $P::SAVED ) ) );
	file_put_contents( $size, $other );
	touch( $size, $t );
	clearstatcache();
	// Not a page of a visitor: somebody makes the sizes again on purpose.
	$P::run();
	GuardNgin_Lock::leave_pool();
	delete_post_meta( 5, $P::REMADE );
	$GLOBALS['stub_timer'] = true;
	for ( $n = 0; $n < 4; $n++ ) {
		$again( $other );
	}
	same( 'same bytes: a job of the timer makes no page slower', array(), $say() );
	$GLOBALS['stub_timer'] = false;
	// A note of 1.4.1 has no sum: once it is made new, as before.
	delete_post_meta( 5, $P::QUEUE );
	touch( "$size.webp", 1000 );
	$note = get_post_meta( 5, $P::COPIES );
	foreach ( $note as $name => $is ) {
		$note[ $name ] = array_slice( $is, 0, 2 );
	}
	update_post_meta( 5, $P::COPIES, $note );
	same( 'same bytes, a note of 1.4.1: nobody can prove it, so the timer looks', array( 1000, true ), array_slice( $again( $other ), 0, 2 ) );
	$run();
	same( 'same bytes, a note of 1.4.1: the copy is made new', true, filemtime( "$size.webp" ) > 1000 );
	// A copy without a note, as of the test of the rule. It is not older than its picture, so it is right.
	$note = get_post_meta( 5, $P::COPIES );
	unset( $note['logo.jpg'] );
	update_post_meta( 5, $P::COPIES, $note );
	touch( "$file.webp", time() + 5000 );
	update_post_meta( 5, $P::OLD, array( 'n' => 0, 'tries' => 2 ) );
	same( 'a copy without a note: the picture stays finished', array( false, true, 2 ), array_merge( array_slice( $again( $other ), 1, 1 ), array( '' !== get_post_meta( 5, $P::SAVED ), get_post_meta( 5, $P::OLD )['tries'] ) ) );
	delete_post_meta( 5, $P::OLD );
} );

pictures( 'made again, and a size has no copy', static function () use ( $P ) {
	$file = picture( 'logo.jpg' );
	$tiny = picture( 'logo-8x8.jpg', 300, 200, 4 );
	$meta = array( 'sizes' => array( 't' => array( 'file' => 'logo-8x8.jpg' ) ) );
	attachment( 5, 'logo.jpg', $meta );
	$P::uploaded( $meta, 5 );
	$P::run();
	GuardNgin_Lock::leave_pool();
	$has = is_file( "$tiny.webp" );
	$GLOBALS['posts'][5]['time'] = time() - 2000 * DAY_IN_SECONDS;
	touch( $tiny, time() + 50 );
	clearstatcache();
	$P::uploaded( $meta, 5 );
	same( 'same bytes: a size that saves too little needs no copy, and the picture stays finished', array( false, true, '' ), array( $has, '' !== get_post_meta( 5, $P::SAVED ), get_post_meta( 5, $P::QUEUE ) ) );
	$lacks = new ReflectionMethod( 'GuardNgin_Old_Pictures', 'lacks' );
	PHP_VERSION_ID < 80100 && $lacks->setAccessible( true );
	same( 'same bytes: no copy is lacking', false, $lacks->invoke( null, 5 ) );
	unlink( "$file.webp" );
	clearstatcache();
	same( 'same bytes: a copy that is gone is lacking', true, $lacks->invoke( null, 5 ) );
	picture( 'logo-8x8.jpg', 300, 300 );
	clearstatcache();
	$P::uploaded( $meta, 5 );
	same( 'another picture there: the timer looks', 1, get_post_meta( 5, $P::QUEUE )['look'] );
	$P::run();
	GuardNgin_Lock::leave_pool();
	clearstatcache();
	same( 'another picture there: it gets its copy', array( true, '' ), array( is_file( "$tiny.webp" ), get_post_meta( 5, $P::QUEUE ) ) );
	// Left out, as a photo that is turned by its EXIF data: finished too.
	$turn = file_get_contents( picture( 'turn.jpg' ) );
	$exif = "Exif\0\0MM\0\x2a\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
	file_put_contents( $GLOBALS['uploads'] . '/turn.jpg', "\xff\xd8\xff\xe1" . pack( 'n', strlen( $exif ) + 2 ) . $exif . substr( $turn, 2 ) );
	attachment( 6, 'turn.jpg' );
	clearstatcache();
	$P::uploaded( array(), 6 );
	$P::run();
	GuardNgin_Lock::leave_pool();
	$left = get_post_meta( 6, $P::LEFT );
	$P::uploaded( array(), 6 );
	same( 'left out: a page of a visitor takes nothing away', array( 1, true, '' ), array( count( (array) $left ), '' !== get_post_meta( 6, $P::SAVED ), get_post_meta( 6, $P::QUEUE ) ) );
} );

pictures( 'which plugin makes them again', static function () use ( $P ) {
	$had = isset( $GLOBALS['plugins'] ) ? $GLOBALS['plugins'] : array();
	$dir = WP_PLUGIN_DIR . '/gn-remade';
	$GLOBALS['plugins'] = array( 'gn-remade/gn-remade.php' => array( 'Name' => 'Remade Pro' ) );
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	file_put_contents( "$dir/a.php", '<?php function wp_generate_attachment_metadata( $meta, $id ) { return GuardNgin_Pictures::uploaded( $meta, $id ); }' );
	file_put_contents( "$dir/gn-remade.php", '<?php /* Plugin Name: Remade Pro */ return wp_generate_attachment_metadata( array(), 5 );' );
	function_exists( 'wp_generate_attachment_metadata' ) || require "$dir/a.php";
	$file = picture( 'logo.jpg' );
	attachment( 5, 'logo.jpg' );
	$P::uploaded( array(), 5 );
	$P::run();
	GuardNgin_Lock::leave_pool();
	for ( $n = 1; $n < 4; $n++ ) {
		touch( $file, time() + 10 * $n );
		clearstatcache();
		require "$dir/gn-remade.php";
	}
	$row = get_post_meta( 5, $P::REMADE );
	same( 'which plugin: seen in the call', array( 3, 'gn-remade' ), array( $row['n'], $row['by'] ) );
	$i = array_column( GuardNgin_Check_Pictures::problems(), null, 'id' )['pictures-remade'];
	same( 'which plugin: it is named', array( 'A plugin makes the sizes of one picture again and again', 1 ), array( $i['title'], preg_match( '~It comes from: Remade Pro\.~', $i['detail'] ) ) );
	wipe( $dir );
	$GLOBALS['plugins'] = $had;
} );
