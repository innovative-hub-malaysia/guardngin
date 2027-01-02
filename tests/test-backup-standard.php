<?php
/**
 * Tests of what GuardNgin does with backups by itself: it deletes old files that UpdraftPlus does not list any more, it knows whether its own work
 * made a backup smaller, and it sets the whole page of settings. How many copies fit: test-backup-space.php.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/help-backup.php';
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );

/** The list of UpdraftPlus, and the copies of GuardNgin's own work. */
class Bst_Db extends Sup_Db {
	public $sizes = array();
	public function get_results( $q = null ) {
		return is_string( $q ) && false !== strpos( $q, 'SUM( LENGTH( data ) )' ) ? $this->sizes : parent::get_results( $q );
	}
	public function get_var( $q ) {
		return is_array( $q ) && false !== strpos( $q[0], 'SHOW TABLES LIKE' ) ? 'wp_' . GuardNgin_Clean_Copy::TABLE : parent::get_var( $q );
	}
}
if ( ! class_exists( 'UpdraftPlus_Backup_History' ) ) {
	class UpdraftPlus_Backup_History {
		public static function get_history() {
			return $GLOBALS['options']['updraft_backup_history'];
		}
		public static function save_history( $list ) {
			$GLOBALS['options']['updraft_backup_history'] = $list;
		}
	}
}

/** So many days ago: surely more than 90 days before GuardNgin came, in whatever year the tests run. */
function bst_days( $more ) {
	return (int) ceil( ( time() - strtotime( GuardNgin_Backup_Old::BORN ) ) / DAY_IN_SECONDS ) + GuardNgin_Backup_Old::BEFORE + $more;
}
/** Give the files of the listed backups a real inside: every file in them can be unpacked, and the database has its main tables. */
function bst_real() {
	$db = "# WordPress MySQL database backup\n";
	foreach ( array( 'options', 'users', 'usermeta', 'posts', 'postmeta', 'terms' ) as $t ) {
		$db .= "\nCREATE TABLE `wp_$t` (\n  `id` int\n) ENGINE=InnoDB ;\nINSERT INTO `wp_$t` VALUES (1);\n";
	}
	$db .= "/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n";
	foreach ( $GLOBALS['options']['updraft_backup_history'] as $time => $b ) {
		foreach ( array( 'db', 'plugins', 'themes', 'uploads', 'others' ) as $part ) {
			$text = str_repeat( 'x', 5000 );
			$pack = gzdeflate( $text );
			$name = "$part/a.txt";
			$sum  = pack( 'VVVvv', crc32( $text ), strlen( $pack ), strlen( $text ), strlen( $name ), 0 );
			$one  = "PK\x03\x04" . pack( 'vvvvv', 20, 0, 8, 0, 0 ) . $sum . $name . $pack;
			$list = "PK\x01\x02" . pack( 'vvvvvv', 20, 20, 0, 8, 0, 0 ) . $sum . pack( 'vvvVV', 0, 0, 0, 0, 0 ) . $name;
			$file = GuardNgin_Tools::updraft_dir() . '/' . ( (array) $b[ $part ] )[0];
			file_put_contents( $file, 'db' === $part ? gzencode( $db ) : $one . $list . "PK\x05\x06" . pack( 'vvvvVVv', 0, 0, 1, 1, strlen( $list ), strlen( $one ), 0 ) );
			touch( $file, $time );
			clearstatcache();
			$GLOBALS['options']['updraft_backup_history'][ $time ][ $part . '-size' ] = filesize( $file );
		}
	}
}
/** A website with two listed backups, the newest one opened, nothing suspicious, and the old files. */
function bst_site( $old = true ) {
	bsp_site( array( 1 => 20, 15 => 20 ), array( 20000, 9000 ), bsp_plan( 'fortnightly', 'fortnightly', '4' ) );
	$GLOBALS['wpdb'] = new Bst_Db();
	bst_real();
	$GLOBALS['options']['guardngin_results'] = array( 'hacked' => array( 'time' => time(), 'items' => array( GuardNgin_Tools::item( 'hacked-none', 'ok', 'Nothing' ) ) ) );
	$out = array();
	if ( $old ) {
		// Nine files with only the database, as a real website has them from 2020.
		for ( $n = 0; $n < 9; $n++ ) {
			$time  = time() - bst_days( 2000 - 7 * $n ) * DAY_IN_SECONDS;
			$out[] = 'backup_' . gmdate( 'Y-m-d-Hi', $time ) . '_My_Shop_' . substr( md5( "old $n" ), 0, 12 ) . '-db.gz';
			bsp_file( $out[ $n ], (int) ( 2 * MB_IN_BYTES / 9 ), $time );
		}
	}
	bsp_still();
	return $out;
}
/** The check of the backups, with all its steps. Without $tidy only the looking, as far as the newest one is opened, and not the repairs after it. */
function bst_check( $tidy = true ) {
	GuardNgin_Sight::start();
	bsp_open();
	$out = bsp_points();
	$job = new GuardNgin_Job();
	for ( $n = 0; $n < 200; $n++ ) {
		$job->data = json_decode( json_encode( $job->data ), true );
		if ( null !== ( GuardNgin_Check_Backup::opens( $job ) ) ) {
			break;
		}
	}
	$tidy && bst_round();
	return $out;
}
/** The end of the repairs in a round. Not the whole round: the other repairs are not of this test. */
function bst_round() {
	$m = new ReflectionMethod( 'GuardNgin_Fixes', 'old_backups' );
	PHP_VERSION_ID < 80100 && $m->setAccessible( true );
	$m->invoke( null );
}
/** Which of these are still there? */
function bst_there( $names ) {
	clearstatcache();
	return count( array_filter( $names, static function ( $name ) {
		return is_link( GuardNgin_Tools::updraft_dir() . '/' . $name ) || file_exists( GuardNgin_Tools::updraft_dir() . '/' . $name );
	} ) );
}
/** Lines in History about it. */
function bst_log() {
	return array_values( array_filter( GuardNgin_Fixes::log(), static function ( $l ) {
		return GuardNgin_Backup_Old::ID === $l['fix'];
	} ) );
}

// ---------------------------------------------------------------- Old files. Until 1.7.2 a person pressed a button; the owner wants no question.

group( 'old backup files: they go', static function () {
	$old = bst_site();
	$i   = bst_check();
	same( 'by itself, at the end of the check', 0, bst_there( $old ) );
	same( 'no point and no button', array( false, false ), array( isset( $i['backup-old-files'] ), isset( GuardNgin_Fixes::all()['backup-old-files']['confirm'] ) ) );
	$l     = bst_log();
	$first = gmdate( 'j F Y', strtotime( substr( $old[0], 7, 10 ) ) );
	$last  = gmdate( 'j F Y', strtotime( substr( $old[8], 7, 10 ) ) );
	same( 'one line in History: how many, how large, from when to when', array( 1, true, "Deleted 9 old backup files, 2 MB, from $first to $last. UpdraftPlus did not list them any more. The newest complete backup is from " . wp_date( 'j F Y', time() - DAY_IN_SECONDS ) . ' and stays.' ), array( count( $l ), $l[0]['ok'], $l[0]['message'] ) );
	same( 'the note is gone, and the space is looked at again', array( false, 0 ), array( get_option( GuardNgin_Backup_Old::PLAN ), bsp_note( 'time' ) ) );
	$n = count( glob( GuardNgin_Tools::updraft_dir() . '/*' ) );
	same( 'both listed backups are whole', 10, $n );
	$i = bst_check();
	same( 'the next check: nothing more, and no second line', array( $n, 1, array() ), array( count( glob( GuardNgin_Tools::updraft_dir() . '/*' ) ), count( bst_log() ), array_intersect_key( $i['backup-number']['facts'] ?? array(), array( 'backup-old-files' => 1 ) ) ) );
} );

group( 'old backup files: what stays', static function () {
	// The same name and age as one that goes, but for one thing.
	$make = static function ( $days, $site = 'My_Shop', $end = '-db.gz', $start = 'backup_' ) {
		$time = time() - $days * DAY_IN_SECONDS;
		$name = $start . gmdate( 'Y-m-d-Hi', $time ) . '_' . $site . '_' . substr( md5( "x $days $site $end" ), 0, 12 ) . $end;
		bsp_file( $name, 1000, $time );
		return $name;
	};
	$old  = bst_site();
	$stay = array(
		'another website'                    => $make( bst_days( 900 ), 'Other_Shop' ),
		'a name that only begins the same'   => $make( bst_days( 900 ), 'My_Shop_2' ),
		'not a name of UpdraftPlus'          => $make( bst_days( 900 ), 'My_Shop', '-db.gz.old' ),
		'another beginning'                  => $make( bst_days( 900 ), 'My_Shop', '-db.gz', 'old_backup_' ),
		'another part'                       => $make( bst_days( 900 ), 'My_Shop', '-mine.zip' ),
		'its table of contents'              => $make( bst_days( 900 ), 'My_Shop', '-plugins.zip.list.tmp' ),
		'from 89 days before GuardNgin came' => $make( bst_days( -1 ) ),
		'from last month'                    => $make( 32 ),
	);
	// A file of a listed backup whose name says an older day.
	$one                              = reset( $GLOBALS['options']['updraft_backup_history'] );
	$stay['a listed one']             = str_replace( gmdate( 'Y' ), '2019', $one['themes'][0] );
	$stay['a listed one']             = preg_replace( array( '~^backup_\d{4}~', '~-themes~' ), array( 'backup_2019', '-themes2' ), $one['themes'][0] );
	bsp_file( $stay['a listed one'], 1000, time() - 2500 * DAY_IN_SECONDS );
	// Its name is old, and it was written last week: somebody put it there.
	$stay['an old name, a new file'] = 'backup_2018-05-05-0101_My_Shop_0123456789aa-db.gz';
	bsp_file( $stay['an old name, a new file'], 1000, time() - 7 * DAY_IN_SECONDS );
	$stay['a link'] = 'backup_2018-05-05-0101_My_Shop_0123456789ab-db.gz';
	$aim            = ABSPATH . 'aim.gz';
	file_put_contents( $aim, 'x' );
	touch( $aim, time() - 2500 * DAY_IN_SECONDS );
	symlink( $aim, GuardNgin_Tools::updraft_dir() . '/' . $stay['a link'] );
	$stay['a folder'] = 'backup_2018-05-05-0101_My_Shop_0123456789ac-plugins.zip';
	mkdir( GuardNgin_Tools::updraft_dir() . '/' . $stay['a folder'] );
	touch( GuardNgin_Tools::updraft_dir() . '/' . $stay['a folder'], time() - 2500 * DAY_IN_SECONDS );
	$stay['no such day'] = 'backup_2018-02-31-0101_My_Shop_0123456789ad-db.gz';
	bsp_file( $stay['no such day'], 1000, time() - 2500 * DAY_IN_SECONDS );
	$stay['another plugin'] = '20180505_shop_0123456789abcdef_archive.zip';
	bsp_file( $stay['another plugin'], 1000, time() - 2500 * DAY_IN_SECONDS );
	bst_check();
	same( 'the nine go', 0, bst_there( $old ) );
	foreach ( $stay as $name => $file ) {
		same( "it stays: $name", 1, bst_there( array( $file ) ) );
	}
	same( 'and what the link leads to', true, is_file( $aim ) );
	$i = bst_check()['backup-number'];
	same( 'only the team reads of those that nobody needs', array( 1, 1, 'info' ), array( preg_match( '~^Old backup files that UpdraftPlus does not list any more: \d+$~D', $i['facts']['backup-old-files'] ?? '' ), substr_count( $i['team'], 'of them stay in any case' ), 'ok' === $i['status'] ? 'info' : $i['status'] ) );
	// Just at the edge, both sides.
	bst_site( false );
	$edge = array( $make( bst_days( 2 ) ), $make( bst_days( -1 ) ) );
	bst_check();
	same( '90 days before GuardNgin came: two days more go, one less stays', array( 0, 1 ), array( bst_there( array( $edge[0] ) ), bst_there( array( $edge[1] ) ) ) );
	// A listed backup from long ago, such as one that a person keeps for ever: what is newer than it stays.
	$old = bst_site();
	bsp_set( bst_days( 3000 ), 5, true, array( 'always_keep' => true ) );
	bst_real();
	bst_check();
	same( 'nothing that is newer than the oldest listed one', 9, bst_there( $old ) );
} );

group( 'old backup files: one answer is no, and all stay', static function () {
	$list = static function ( $do ) {
		$all = $GLOBALS['options']['updraft_backup_history'];
		krsort( $all );
		$new = array_keys( $all )[0];
		$do( $all, $new );
		$GLOBALS['options']['updraft_backup_history'] = $all;
	};
	$file = static function ( $part ) {
		$all = $GLOBALS['options']['updraft_backup_history'];
		krsort( $all );
		return GuardNgin_Tools::updraft_dir() . '/' . ( (array) reset( $all )[ $part ] )[0];
	};
	$no = array(
		'the list is empty'                   => static function () {
			$GLOBALS['options']['updraft_backup_history'] = array();
		},
		'there is no list'                    => static function () {
			unset( $GLOBALS['options']['updraft_backup_history'] );
		},
		'the newest one has no database'      => static function () use ( $list ) {
			$list( static function ( &$all, $new ) {
				unset( $all[ $new ]['db'] );
			} );
		},
		'the newest one has no uploads'       => static function () use ( $list ) {
			$list( static function ( &$all, $new ) {
				unset( $all[ $new ]['uploads'] );
			} );
		},
		'a file of the newest one is gone'    => static function () use ( $file ) {
			unlink( $file( 'plugins' ) );
		},
		'the newest one is damaged'           => static function () use ( $file ) {
			$f    = $file( 'uploads' );
			$time = filemtime( $f );
			$size = filesize( $f );
			file_put_contents( $f, str_repeat( 'x', $size ) ); // The same size, and nothing in it can be read.
			touch( $f, $time );
		},
		'a backup is running'                 => static function () {
			$GLOBALS['cron'] += array( time() + 100 => array( 'updraft_backup_resume' => array( 'x' => array( 'schedule' => false, 'args' => array( 1, 'abcdef123456' ) ) ) ) );
		},
		'a restore is running'                => static function () {
			$GLOBALS['options']['updraft_restore_in_progress'] = 'abcdef123456';
		},
		'a sign of a break-in'                => static function () {
			$GLOBALS['options']['guardngin_results']['hacked']['items'][] = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' );
		},
		'nobody has looked for a break-in'    => static function () {
			unset( $GLOBALS['options']['guardngin_results'] );
		},
		'a network of websites'               => static function () {
			$GLOBALS['stub_multisite'] = true;
		},
	);
	foreach ( $no as $name => $do ) {
		$old = bst_site();
		$do();
		clearstatcache();
		$i = bst_check();
		same( "$name: all nine stay, no line, no point", array( 9, 0, false ), array( bst_there( $old ), count( bst_log() ), isset( $i['backup-old-files'] ) ) );
		$GLOBALS['stub_multisite'] = false;
	}
	// And the same right before each file, while it works.
	foreach ( $no as $name => $do ) {
		if ( in_array( $name, array( 'the newest one is damaged', 'a file of the newest one is gone' ), true ) ) {
			continue; // Its files are not opened again for every file.
		}
		$old  = bst_site();
		$seen = 0;
		GuardNgin_Backup_Old::$pause = static function ( $file ) use ( $do, &$seen ) {
			'' !== $file && 4 === ++$seen && $do();
		};
		bst_check();
		GuardNgin_Backup_Old::$pause = null;
		$GLOBALS['stub_multisite']   = false;
		same( "$name, before the fourth file: three are gone, six stay", 6, bst_there( $old ) );
		same( "$name, before the fourth file: History says three", 1, substr_count( bst_log()[0]['message'] ?? '', 'Deleted 3 old backup files' ) );
	}
	// One of them is listed again, or it is another file now.
	$old = bst_site();
	GuardNgin_Backup_Old::$pause = static function ( $file ) use ( $old ) {
		if ( $file === $old[2] ) {
			$GLOBALS['options']['updraft_backup_history'][ time() - 20 * DAY_IN_SECONDS ] = array( 'nonce' => substr( md5( 'old 2' ), 0, 12 ), 'db' => $file );
		}
		$file === $old[5] && bsp_file( $file, 77, time() - 2000 * DAY_IN_SECONDS );
	};
	bst_check();
	GuardNgin_Backup_Old::$pause = null;
	same( 'listed again in this second, and changed in this second: both stay', array( 1, 1, 2 ), array( bst_there( array( $old[2] ) ), bst_there( array( $old[5] ) ), bst_there( $old ) ) );
	// The folder is that of another website: the settings came with a copy.
	$old   = bst_site();
	$other = ABSPATH . 'other-site/updraft';
	wipe( dirname( $other ) );
	mkdir( dirname( $other ) );
	rename( GuardNgin_Tools::updraft_dir(), $other );
	$GLOBALS['options']['updraft_dir'] = $other;
	bst_check();
	same( 'the folder is not in this website', 9, bst_there( $old ) );
	wipe( dirname( $other ) );
} );

group( 'old backup files: PHP is killed in the middle', static function () {
	// Gives the nine, of which four are gone when PHP ends.
	$kill = static function () {
		$old = bst_site();
		bst_check( false );
		$n   = 0;
		GuardNgin_Backup_Old::$pause = static function ( $file ) use ( &$n ) {
			if ( '' === $file && 4 === ++$n ) {
				throw new Error( 'killed' );
			}
		};
		// Its line in History, as GuardNgin_Fixes::apply() writes it before the work.
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array( array( 'fix' => GuardNgin_Backup_Old::ID, 'key' => 'k1', 'ok' => false, 'undone' => 0, 'time' => time(), 'by' => 'automatic', 'message' => 'PHP stopped during this fix.', 'old' => null, 'new' => null ) );
		$is = '';
		try {
			GuardNgin_Backup_Old::delete();
		} catch ( Error $e ) {
			$is = $e->getMessage();
		}
		GuardNgin_Backup_Old::$pause = null;
		same( 'four are gone, and nobody has written it down', array( 'killed', 5, 'PHP stopped during this fix.' ), array( $is, bst_there( $old ), bst_log()[0]['message'] ) );
		return $old;
	};
	$old = $kill();
	bst_check();
	$l = bst_log();
	same( 'the next check goes on, and its line counts all nine', array( 0, 1, 1, false ), array( bst_there( $old ), count( $l ), substr_count( $l[0]['message'] ?? '', 'Deleted 9 old backup files, 2 MB' ), get_option( GuardNgin_Backup_Old::PLAN ) ) );
	$old = $kill();
	$GLOBALS['options']['guardngin_results']['hacked']['items'][] = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' );
	bst_check();
	same( 'now a rule says no: the other five stay, and History says four', array( 5, 1 ), array( bst_there( $old ), substr_count( bst_log()[0]['message'] ?? '', 'Deleted 4 old backup files' ) ) );
	$old = $kill();
	unset( $GLOBALS['options']['updraft_backup_history'] );
	bst_check();
	same( 'the list is lost: the other five stay', 5, bst_there( $old ) );
} );

// ---------------------------------------------------------------- Much smaller than before. Until 1.7.2 everybody read that, also after GuardNgin's own work.

group( 'much smaller than before', static function () {
	// The older one and the newer one: MB of each part. GuardNgin has been here for so many days. What it took away: folder => MB.
	$go = static function ( $old, $new, $here = 100, $took = array(), $parts = 0 ) {
		bsp_site( array(), array( 100000, 9000 ), bsp_plan( 'fortnightly', 'fortnightly', '4' ) );
		$GLOBALS['wpdb'] = new Bst_Db();
		$GLOBALS['hooks'][ GuardNgin_Backup_New::CALL ] = array( array( '__return_true' ) );
		foreach ( array( 15 => $old, 1 => $new ) as $days => $sizes ) {
			bsp_set( $days, 5 );
			$time = time() - $days * DAY_IN_SECONDS;
			foreach ( $sizes as $part => $mb ) {
				bsp_file( ( (array) $GLOBALS['options']['updraft_backup_history'][ $time ][ $part ] )[0], $mb * MB_IN_BYTES, $time );
				$GLOBALS['options']['updraft_backup_history'][ $time ][ $part . '-size' ] = $mb * MB_IN_BYTES;
			}
		}
		$GLOBALS['options'][ GuardNgin_Backup_Smaller::OPTION ] = array( 'first' => time() - $here * DAY_IN_SECONDS, 'parts' => $parts );
		$things = array();
		foreach ( $took as $dir => $mb ) {
			$things[]                 = array( 'kind' => 'table' === $dir ? 'table' : 'folder', 'name' => $dir );
			$GLOBALS['wpdb']->sizes[] = array( 'job' => 'j1', 'thing' => count( $things ) - 1, 'size' => $mb * MB_IN_BYTES );
		}
		$took && $GLOBALS['options'][ GuardNgin_Clean::JOBS ] = array( 'j1' => array( 'gone' => 1, 'done' => time() - 5 * DAY_IN_SECONDS, 'things' => $things ) );
		$i = bsp_points();
		return array( isset( $i['backup-smaller'] ), isset( $i['backup-number']['facts']['backup-smaller'] ), $i );
	};
	$up = WP_CONTENT_DIR . '/uploads/old';
	same( 'nobody knows why: a person reads it', array( true, false ), array_slice( $go( array( 'plugins' => 100 ), array( 'plugins' => 20 ) ), 0, 2 ) );
	same( 'GuardNgin took 80 MB of plugins away: only the team reads it', array( false, true ), array_slice( $go( array( 'plugins' => 100 ), array( 'plugins' => 20 ), 100, array( WP_PLUGIN_DIR . '/big' => 80 ) ), 0, 2 ) );
	same( 'it took 10 MB away, and 80 are missing', array( true, false ), array_slice( $go( array( 'plugins' => 100 ), array( 'plugins' => 20 ), 100, array( WP_PLUGIN_DIR . '/big' => 10 ) ), 0, 2 ) );
	same( 'it took plugins away, and the uploads are smaller', array( true, false ), array_slice( $go( array( 'uploads' => 100 ), array( 'uploads' => 20 ), 100, array( WP_PLUGIN_DIR . '/big' => 80 ) ), 0, 2 ) );
	$i = $go( array( 'uploads' => 100, 'plugins' => 100 ), array( 'uploads' => 20, 'plugins' => 20 ), 100, array( WP_PLUGIN_DIR . '/big' => 80 ) )[2]['backup-smaller']['detail'] ?? '';
	same( 'both are smaller, one is explained: the point names only the other one', array( 1, 0 ), array( substr_count( $i, 'uploads 20 MB, before 100 MB' ), substr_count( $i, 'plugins' ) ) );
	same( 'the database, after GuardNgin took tables away', array( false, true ), array_slice( $go( array( 'db' => 50 ), array( 'db' => 10 ), 100, array( 'table' => 40 ) ), 0, 2 ) );
	same( 'the first 30 days: nobody here reads anything, the team does', array( false, true ), array_slice( $go( array( 'uploads' => 100 ), array( 'uploads' => 20 ), 29 ), 0, 2 ) );
	$all = $GLOBALS['options']['updraft_backup_history'];
	same( 'and the older one stays meanwhile', array( true, false ), array( ! empty( $all[ min( array_keys( $all ) ) ]['always_keep'] ), ! empty( $all[ max( array_keys( $all ) ) ]['always_keep'] ) ) );
	same( 'the 31st day', array( true, false ), array_slice( $go( array( 'uploads' => 100 ), array( 'uploads' => 20 ), 31 ), 0, 2 ) );
	same( 'the other files are not in it any more, because GuardNgin set that', array( false, false ), array_slice( $go( array( 'others' => 100 ), array( 'others' => 1 ), 100, array(), time() - 10 * DAY_IN_SECONDS ), 0, 2 ) );
	same( 'the same long after that: somebody reads it', array( true, false ), array_slice( $go( array( 'others' => 100 ), array( 'others' => 1 ), 100, array(), time() - 40 * DAY_IN_SECONDS ), 0, 2 ) );
	// Since when is GuardNgin here? It did not write that down before.
	bsp_site( array( 1 => 10 ), array( 100000, 9000 ) );
	GuardNgin_Events::add( 'fix', 'x', 'info', 'x' );
	$all            = GuardNgin_Events::all( 0, 0 );
	$all[0]['time'] = time() - 50 * DAY_IN_SECONDS;
	same( 'the first day: now, when there is no trace', true, abs( GuardNgin_Backup_Smaller::first() - time() ) < 5 );
	unset( $GLOBALS['options'][ GuardNgin_Backup_Smaller::OPTION ] );
	$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array( array( 'fix' => 'x', 'key' => 'x', 'ok' => true, 'undone' => 0, 'time' => time() - 50 * DAY_IN_SECONDS, 'by' => 'automatic', 'message' => '', 'old' => array(), 'new' => array() ) );
	$a = GuardNgin_Backup_Smaller::first();
	$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array();
	same( 'the oldest line of History, and it is remembered', array( time() - 50 * DAY_IN_SECONDS, $a ), array( $a, GuardNgin_Backup_Smaller::first() ) );
} );

// ---------------------------------------------------------------- The settings.

group( 'the whole page of settings', static function () {
	$is = static function ( ...$names ) {
		return implode( ' ', array_map( static function ( $n ) {
			return (string) get_option( $n, '-' );
		}, $names ) );
	};
	$own = array(
		'updraft_service'          => 'none',
		'updraft_s3'               => array( 'key' => 'k', 'secret' => 'geheim' ),
		'updraft_encryptionphrase' => 'geheim2',
		'updraft_email'            => 'somebody@example.test',
		'updraft_backupdb_nonwp'   => '1',
		'updraft_include_wpcore'   => '1',
		'updraft_some_new_setting' => 'x',
	);
	bsp_site( array( 1 => 100 ), array( 100000, 9000 ), $own + bsp_plan( 'daily', 'weekly', '20', '3' ) + array( 'updraft_split_every' => '400', 'updraft_delete_local' => '0', 'updraft_debug_mode' => '1', 'updraft_ssl_nossl' => '1', 'updraft_ssl_useservercerts' => '1', 'updraft_ssl_disableverify' => '1', 'updraft_include_uploads' => '0', 'updraft_include_others' => '1' ) );
	bsp_night();
	same( 'schedule, numbers, size of a file, delete old ones', 'fortnightly fortnightly 4 4 50 1', $is( 'updraft_interval', 'updraft_interval_database', 'updraft_retain', 'updraft_retain_db', 'updraft_split_every', 'updraft_delete_local' ) );
	same( 'what is saved: the uploads, not the other files', '1 0', $is( 'updraft_include_uploads', 'updraft_include_others' ) );
	same( 'long logs and the three switches of the encryption', '0 0 0 0', $is( 'updraft_debug_mode', 'updraft_ssl_nossl', 'updraft_ssl_useservercerts', 'updraft_ssl_disableverify' ) );
	same( 'what belongs to somebody is as before', $own, array_intersect_key( $GLOBALS['options'], $own ) );
	$i = bsp_points()['backup-number'];
	same( 'the team reads that it is there', array( 1, 1 ), array( substr_count( $i['team'], 'he database in a backup has a password' ), substr_count( $i['team'], 'reports go to an email address' ) ) );
	same( 'and never a value', 0, preg_match( '~geheim|somebody@~', wp_json_encode( bsp_points() ) . wp_json_encode( GuardNgin_Fixes::log() ) . wp_json_encode( GuardNgin_Events::all( 0, 0 ) ) ) );
	same( 'nobody here reads a point', array(), bsp_open_points() );
	// The time of the day.
	$hour = static function ( $at ) {
		return (int) ( new DateTimeImmutable( '@' . $at ) )->setTimezone( new DateTimeZone( 'Asia/Kuala_Lumpur' ) )->format( 'G' );
	};
	$noon = sup_night() + 10 * HOUR_IN_SECONDS + 3 * DAY_IN_SECONDS;
	$GLOBALS['cron']['updraft_backup'] = $GLOBALS['cron']['updraft_backup_database'] = $noon;
	bsp_night();
	$at = $GLOBALS['cron']['updraft_backup'];
	same( 'by day: it goes to the night, about the same day, files and database together', array( true, true, $at ), array( $hour( $at ) < 7 || $hour( $at ) >= 21, abs( $at - $noon ) < DAY_IN_SECONDS, $GLOBALS['cron']['updraft_backup_database'] ) );
	$late = ( new DateTimeImmutable( '@' . ( $noon ) ) )->setTimezone( new DateTimeZone( 'Asia/Kuala_Lumpur' ) )->setTime( 22, 30 )->getTimestamp();
	$GLOBALS['cron']['updraft_backup'] = $GLOBALS['cron']['updraft_backup_database'] = $late;
	bsp_night();
	same( 'another time at night stays', $late, $GLOBALS['cron']['updraft_backup'] );
	// The size of a file.
	bsp_site( array( 1 => 100 ), array( 100000, 9000 ), bsp_plan( 'fortnightly', 'fortnightly', '4' ) + array( 'updraft_split_every' => '25' ) );
	bsp_night();
	same( '25 of a person becomes 50', '50', get_option( 'updraft_split_every' ) );
	bsp_site( array( 1 => 100 ), array( 100000, 9000 ), bsp_plan( 'fortnightly', 'fortnightly', '4' ) + array( 'updraft_split_every' => '25' ) );
	GuardNgin_Events::add( 'fix', 'backup-new', 'info', GuardNgin_Backup_New::SAYS . '400 MB to 25 MB. Two runs of UpdraftPlus wrote at the same time.' );
	bsp_night();
	same( '25 that GuardNgin has set before stays', '25', get_option( 'updraft_split_every' ) );
	GuardNgin_Backup_New::look(); // The check of the backups writes it down.
	update_option( 'updraft_split_every', '200' );
	$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array();
	bsp_night();
	same( 'and comes back, also without that line', '25', get_option( 'updraft_split_every' ) );
	// UpdraftPlus updates itself: only where GuardNgin does it.
	foreach ( array( 1, 0 ) as $ours ) {
		bsp_site( array( 1 => 100 ), array( 100000, 9000 ), bsp_plan( 'fortnightly', 'fortnightly', '4' ) );
		$GLOBALS['site_options']['auto_update_plugins'] = array( 'a/a.php', 'updraftplus/updraftplus.php' );
		GuardNgin_Way_Home::load();
		$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'auto' => $ours, 'since' => time() ); // since: a person has chosen it. Without that it is on.
		bsp_night();
		same( $ours ? 'GuardNgin updates it, so WordPress does not' : 'GuardNgin does not update here, so WordPress may', $ours ? array( 'a/a.php' ) : array( 'a/a.php', 'updraftplus/updraftplus.php' ), $GLOBALS['site_options']['auto_update_plugins'] );
	}
	unset( $GLOBALS['site_options']['auto_update_plugins'] );
} );

group( 'the other files of wp-content', static function () {
	$go = static function ( $make = array(), $options = array() ) {
		bsp_site( array( 1 => 100 ), array( 100000, 9000 ), $options + bsp_plan( 'fortnightly', 'fortnightly', '4' ) );
		foreach ( $make as $name => $text ) {
			$file = WP_CONTENT_DIR . '/' . $name;
			is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0777, true );
			null === $text ? ( is_dir( $file ) || mkdir( $file, 0777, true ) ) : file_put_contents( $file, $text );
		}
		clearstatcache();
		GuardNgin_Sight::start();
		bsp_night();
		$i = bsp_points()['backup-number'];
		foreach ( array_keys( $make ) as $name ) {
			$top = WP_CONTENT_DIR . '/' . explode( '/', $name )[0];
			is_dir( $top ) ? wipe( $top ) : unlink( $top );
		}
		return array( (string) get_option( 'updraft_include_others', '1' ), $i['facts']['standard-updraft-others'] ?? '' );
	};
	$say = 'Files or folders in wp-content that GuardNgin does not know: ';
	same( 'what comes back by itself', array( '0', '' ), $go( array( 'cache/a.html' => 'x', 'et-cache/b.css' => 'x', 'litespeed/c' => 'x', 'upgrade/d' => 'x', 'wflogs/e' => 'x', 'backup-db/f' => 'x', 'shop_backups/g' => 'x', 'debug.log' => 'x', 'advanced-cache.php' => '<?php', 'wp-rocket-config/h.php' => '<?php', 'guardngin/i' => 'x', 'empty' => null, 'index.php' => "<?php\n// Silence is golden.\n" ) ) );
	same( 'a folder that nobody knows', array( '1', $say . 1 ), $go( array( 'my-data/a.txt' => 'x' ) ) );
	$all = explode( ',', get_option( 'updraft_include_others_exclude' ) );
	same( 'then it is saved, without what comes back', array(), array_diff( GuardNgin_Standard_Updraft::AGAIN, $all ) );
	same( 'a list of a person stays, and ours comes after it', 0, strpos( $go( array( 'my-data/a.txt' => 'x' ), array( 'updraft_include_others_exclude' => 'films,cache' ) ) ? get_option( 'updraft_include_others_exclude' ) : '', 'films,cache,et-cache' ) );
	same( 'translations', array( '1', $say . 1 ), $go( array( 'languages/de_DE.mo' => 'x' ) ) );
	same( 'a database of its own, and an index.php with something in it', array( '1', $say . 2 ), $go( array( 'db.php' => '<?php', 'index.php' => "<?php\necho 1;\n" ) ) );
	same( 'a page for the maintenance that somebody wrote', array( '1', $say . 1 ), $go( array( 'maintenance.php' => '<?php echo "We are back soon";' ) ) );
	// A backup without the other files is complete.
	bsp_site( array( 1 => 100, 15 => 100 ), array( 100000, 9000 ), bsp_plan( 'fortnightly', 'fortnightly', '4' ) );
	$new = max( array_keys( $GLOBALS['options']['updraft_backup_history'] ) );
	unlink( GuardNgin_Tools::updraft_dir() . '/' . $GLOBALS['options']['updraft_backup_history'][ $new ]['others'][0] );
	unset( $GLOBALS['options']['updraft_backup_history'][ $new ]['others'], $GLOBALS['options']['updraft_backup_history'][ $new ]['others-size'] );
	clearstatcache();
	$i = bsp_points();
	same( 'one without them is complete', array( 'ok', 'Complete backups: 2', false, false ), array( $i['backup-complete']['status'], $i['backup-number']['title'], isset( $i['backup-incomplete'] ), isset( $i['backup-smaller'] ) ) );
} );

// ---------------------------------------------------------------- A review of 2 January 2027 found these three.

/** The run of a backup died: it is in the list, and these parts are not there. Without a file that is damaged. */
function bst_dies( $time, $parts = array( 'themes', 'uploads', 'others' ) ) {
	foreach ( $parts as $part ) {
		unlink( GuardNgin_Tools::updraft_dir() . '/' . ( (array) $GLOBALS['options']['updraft_backup_history'][ $time ][ $part ] )[0] );
		unset( $GLOBALS['options']['updraft_backup_history'][ $time ][ $part ], $GLOBALS['options']['updraft_backup_history'][ $time ][ $part . '-size' ] );
	}
	bsp_still();
}
/** Times of the backups that are marked to stay. */
function bst_marks() {
	return array_keys( array_filter( $GLOBALS['options']['updraft_backup_history'], static function ( $b ) {
		return ! empty( $b['always_keep'] );
	} ) );
}
/** Three good backups, and the newest one died. There is space for two. Gives the times, the newest first. */
function bst_died( $options = array(), $parts = array( 'themes', 'uploads', 'others' ) ) {
	bsp_site( array( 1 => 500, 15 => 500, 29 => 500, 43 => 500 ), null, $options + bsp_plan( 'fortnightly', 'fortnightly', '4' ) );
	add_action( GuardNgin_Backup_New::CALL, '__return_true' );
	$GLOBALS['options'][ GuardNgin_Backup_Smaller::OPTION ] = array( 'first' => time() - 100 * DAY_IN_SECONDS );
	$all = array_keys( $GLOBALS['options']['updraft_backup_history'] );
	rsort( $all );
	bst_dies( $all[0], $parts );
	bsp_cpanel_mb( 4000, bsp_used( 1800 ) );
	return $all;
}

group( 'an unfinished backup: the last complete one stays', static function () {
	$t = bst_died();
	same( 'the newest one is not complete, and no file of it is damaged', array( false, array(), array() ), array( GuardNgin_Check_Backup::sets()[ $t[0] ]['complete'], GuardNgin_Check_Backup::sets()[ $t[0] ]['wrong'], GuardNgin_Check_Backup::sets()[ $t[0] ]['names']['lost'] ) );
	bsp_points();
	same( 'the newest complete one has the mark', array( $t[1] ), bst_marks() );
	bsp_night();
	same( 'there is space for two, and it counts as one more', array( 2, 1 ), array( bsp_note( 'copies' ), bsp_note( 'broken' ) ) );
	same( 'but the number does not go down now', array( '4', '4' ), bsp_keeps() );
	// The next one is damaged: what UpdraftPlus deletes then cannot be the last complete one.
	bsp_set( 0.1, 500 );
	$bad = max( array_keys( $GLOBALS['options']['updraft_backup_history'] ) );
	file_put_contents( GuardNgin_Tools::updraft_dir() . '/' . $GLOBALS['options']['updraft_backup_history'][ $bad ]['uploads'][0], 'cut' );
	bsp_still();
	bsp_points();
	same( 'a damaged one comes: still the same mark, and only one', array( $t[1] ), bst_marks() );
	// A good one comes, and is opened.
	bsp_set( 0.05, 500 );
	bsp_still();
	bsp_points();
	GuardNgin_Backup_New::opened( GuardNgin_Check_Backup::last_complete(), true );
	same( 'a good one comes: no mark is left', array( array(), false ), array( bst_marks(), get_option( GuardNgin_Backup_New::STATE ) ) );
	bsp_week();
	bsp_night();
	same( 'then the number goes down, with a place for each of the two bad ones', array( '4', 2, 2 ), array( bsp_keeps()[0], bsp_note( 'copies' ), bsp_note( 'broken' ) ) );
	// Again and again: never two marks.
	$t = bst_died();
	bsp_points();
	$GLOBALS['options']['updraft_backup_history'][ $t[1] ]['always_keep'] = true;
	foreach ( array( 0.5, 0.4, 0.3 ) as $days ) {
		bsp_set( $days, 500 );
		bst_dies( max( array_keys( $GLOBALS['options']['updraft_backup_history'] ) ) );
		bsp_points();
	}
	same( 'four that died: one mark, and two more are kept', array( array( $t[1] ), 2 ), array( bst_marks(), ( static function () {
		bsp_week();
		GuardNgin_Backup_Space::look();
		return bsp_note( 'broken' );
	} )() ) );
} );

group( 'an unfinished backup: also right before the next one begins', static function () {
	$t = bst_died();
	GuardNgin_Backup_Space::begins(); // The timer of UpdraftPlus: no check has run since the last one died.
	same( 'the mark is there before it', array( $t[1] ), bst_marks() );
	// Only the database is missing, or the uploads were switched on a moment ago.
	foreach ( array( 'db', 'uploads', 'plugins' ) as $part ) {
		$t = bst_died( array(), array( $part ) );
		bsp_points();
		same( "only this is missing: $part", array( $t[1] ), bst_marks() );
	}
	// While it is at work nothing is written into its list.
	$t = bst_died();
	$GLOBALS['cron'] += array( time() + 100 => array( 'updraft_backup_resume' => array( 'x' => array( 'schedule' => false, 'args' => array( 1, 'abcdef123456' ) ) ) ) );
	bsp_points();
	same( 'it is still at work: no mark', array(), bst_marks() );
	// Two different schedules: each half is good for itself.
	$t = bst_died( array( 'updraft_interval_database' => 'daily' ), array( 'plugins', 'themes', 'uploads', 'others' ) );
	bsp_points();
	same( 'only the database, by its own schedule: this is no unfinished one', array(), bst_marks() );
	// A mark of GuardNgin_Backup_Smaller ends after its days, but not now.
	$t = bst_died();
	$GLOBALS['options']['updraft_backup_history'][ $t[1] ]['always_keep'] = true;
	$GLOBALS['options'][ GuardNgin_Backup_Smaller::OPTION ]['kept']       = array( $t[1] => time() - DAY_IN_SECONDS );
	bsp_points();
	same( 'another mark of GuardNgin does not end in this moment', array( $t[1] ), bst_marks() );
} );

group( 'the time of the next backup, in a request of wp-admin', static function () {
	$hour = static function ( $at ) {
		return (int) ( new DateTimeImmutable( '@' . $at ) )->setTimezone( new DateTimeZone( 'Asia/Kuala_Lumpur' ) )->format( 'G' );
	};
	$noon = ( new DateTimeImmutable( '@' . sup_night() ) )->setTimezone( new DateTimeZone( 'Asia/Kuala_Lumpur' ) )->setTime( 12, 30 )->getTimestamp();
	$new  = array( 'updraft_interval' => 'fortnightly', 'updraft_interval_database' => 'fortnightly' );
	foreach ( array( 'by day' => $noon, 'at once' => time() - 1 ) as $name => $own ) {
		bsp_site( array( 1 => 100 ), array( 100000, 9000 ), bsp_plan( 'weekly', 'weekly', '4' ) );
		sup_admin( $own );
		$want = GuardNgin_Backup_Space::first( 'fortnightly' );
		GuardNgin_Standard_Updraft::write( $new );
		same( "UpdraftPlus plans $name by itself: the time of GuardNgin counts, for both", array( $want, $want ), array( $GLOBALS['cron']['updraft_backup'], $GLOBALS['cron']['updraft_backup_database'] ) );
		same( "$name: both are written", array( 'fortnightly', 'fortnightly' ), array( get_option( 'updraft_interval' ), get_option( 'updraft_interval_database' ) ) );
	}
	// Whoever decides last: the time is read back.
	bsp_site( array( 1 => 100 ), array( 100000, 9000 ), bsp_plan( 'weekly', 'weekly', '4' ) );
	foreach ( array( 'files', 'db' ) as $half ) {
		add_filter( 'updraftplus_schedule_firsttime_' . $half, static function () use ( $noon ) {
			return $noon;
		}, 20 );
	}
	GuardNgin_Standard_Updraft::write( $new );
	same( 'another plugin gives it a time by day: it is set again, to a night', array( true, true ), array_map( static function ( $timer ) use ( $hour ) {
		return $hour( $GLOBALS['cron'][ $timer ] ) < 7 || $hour( $GLOBALS['cron'][ $timer ] ) >= 21;
	}, array( 'updraft_backup', 'updraft_backup_database' ) ) );
	// The paid version: a time of the day that a person has set, always the next one. The last good backup is one day old.
	bsp_site( array( 1 => 100 ), array( 100000, 9000 ), bsp_plan( 'weekly', 'weekly', '4' ) );
	$next = ( new DateTimeImmutable( '@' . time() ) )->setTimezone( new DateTimeZone( 'Asia/Kuala_Lumpur' ) )->setTime( 3, 29 )->modify( '+1 day' )->getTimestamp();
	foreach ( array( 'files', 'db' ) as $half ) {
		add_filter( 'updraftplus_schedule_firsttime_' . $half, static function () use ( $next ) {
			return $next;
		}, 20 );
	}
	GuardNgin_Standard_Updraft::write( $new );
	$is = array( $GLOBALS['cron']['updraft_backup'], $GLOBALS['cron']['updraft_backup_database'] );
	same( 'the paid version: its time of the day, and two weeks after the last good backup', array( 3, 1, true ), array( $hour( $is[0] ), count( array_unique( $is ) ), abs( $is[0] - GuardNgin_Backup_Space::first( 'fortnightly' ) ) <= DAY_IN_SECONDS ) );
	// Without a good backup it does not wait.
	bsp_site( array(), array( 100000, 9000 ), bsp_plan( 'weekly', 'weekly', '4' ) );
	foreach ( array( 'files', 'db' ) as $half ) {
		add_filter( 'updraftplus_schedule_firsttime_' . $half, static function () use ( $next ) {
			return $next;
		}, 20 );
	}
	GuardNgin_Standard_Updraft::write( $new );
	same( 'no good backup yet: the next night', $next, $GLOBALS['cron']['updraft_backup'] );
	// The same schedule keeps its time, also there.
	bsp_site( array( 1 => 100 ), array( 100000, 9000 ), bsp_plan( 'fortnightly', 'fortnightly', '4' ) );
	$is = $GLOBALS['cron']['updraft_backup'];
	sup_admin( $noon );
	GuardNgin_Standard_Updraft::write( $new );
	same( 'nothing is new: the time stays', $is, $GLOBALS['cron']['updraft_backup'] );
	// The way back gives the time from before, whatever it was.
	GuardNgin_Standard_Updraft::write( array( GuardNgin_Standard_Updraft::HOUR => '12:30' ) + $new );
	same( 'the way back to a time by day', 12, $hour( $GLOBALS['cron']['updraft_backup'] ) );
} );

group( 'the backups go to another place: those copies belong to the client', static function () {
	$go = static function ( $place, $files, $base, $delete, $account = 100000 ) {
		bsp_site( array( 1 => 500 ), null, bsp_plan( 'daily', 'daily', $files, $base ) + array( 'updraft_service' => $place, 'updraft_delete_local' => $delete ) );
		bsp_cpanel_mb( $account, bsp_used( 1800 ) );
		bsp_night();
		return array_merge( bsp_keeps(), array( get_option( 'updraft_delete_local' ) ) );
	};
	same( 'without another place', array( '4', '4', '1' ), $go( 'none', '30', '60', '0' ) );
	same( 'an email is no place, but the copy here stays as it is: it is perhaps the only one', array( '4', '4', '0' ), $go( array( 'email' ), '30', '60', '0' ) );
	same( 'the numbers stay, and so does "delete local copy"', array( '30', '60', '0' ), $go( array( 'googledrive' ), '30', '60', '0' ) );
	same( 'also as one word', array( '30', '60', '1' ), $go( 's3', '30', '60', '1' ) );
	same( 'the schedule is the standard', 'fortnightly fortnightly', implode( ' ', sup_is( 'updraft_interval', 'updraft_interval_database' ) ) );
	same( 'each half for itself, and never fewer', array( '30', '4', '1' ), $go( array( 's3' ), '30', '2', '1' ) );
	same( 'also where hardly anything fits', array( '30', '60', '0' ), $go( array( 's3' ), '30', '60', '0', 2400 ) );
	$go( array( 's3', 'email' ), '30', '60', '0' );
	$i = bsp_points();
	same( 'the team reads it, with the place', 1, substr_count( $i['backup-number']['team'], 'he backups also go to another place (Amazon S3), so GuardNgin does not lower the number of copies and leaves "delete local copy" as it is' ) );
	same( 'nobody here reads a point', array(), bsp_open_points() );
	$log = count( GuardNgin_Fixes::log() );
	bsp_night();
	same( 'the next check changes nothing', $log, count( GuardNgin_Fixes::log() ) );
} );

wipe( GuardNgin_Tools::updraft_dir() );
GuardNgin_Backup_Space::$free = null;
$GLOBALS['server'] = null;
$GLOBALS['hooks']  = array();
$GLOBALS['zone']   = 'UTC';
unset( $GLOBALS['updraftplus'] );
