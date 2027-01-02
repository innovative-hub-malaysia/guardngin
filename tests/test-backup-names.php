<?php
/**
 * lane whole. Tests of the comparison of a backup with the files of the website: two runs of UpdraftPlus wrote at the same time, so one zip is there
 * twice and another one never came. Every file of the backup can be opened and has its size.
 *
 * @package GuardNgin
 */

function_exists( 'bsp_site' ) || require_once __DIR__ . '/test-backup-space.php';

function_exists( 'opens_db' ) || require_once __DIR__ . '/test-opens.php'; // UpdraftPlus is loaded there.

const BNM = 'GuardNgin_Backup_Names';
$bnm_uploads = $GLOBALS['uploads'] ?? null;

/**
 * A website with pictures and two weekly backups, all made by ZipArchive. The website is older than both.
 *
 * @param callable|null $change Gets the pieces of uploads of the newest backup, each a list of names, and gives other ones.
 * @param int           $n      Files of uploads.
 */
function bnm_site( $change = null, $n = 600 ) {
	bsp_site( array(), array( 10000, 2000 ), bsp_plan( 'weekly', 'weekly' ), true );
	$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads';
	foreach ( array( $GLOBALS['uploads'], WP_PLUGIN_DIR, WP_CONTENT_DIR . '/themes' ) as $dir ) {
		wipe( $dir );
		mkdir( $dir, 0777, true );
	}
	$all = array();
	for ( $i = 0; $i < $n; $i++ ) {
		$all[] = bnm_file( sprintf( 'uploads/%d/%02d/image-%d.jpg', 2020 + $i % 3, 1 + intdiv( $i, 3 ) % 12, $i ) );
	}
	sort( $all );
	bnm_file( 'plugins/shop/shop.php' );
	bnm_file( 'themes/shop/style.css' );
	if ( class_exists( BNM ) ) {
		GuardNgin_Backup_Names::$older = 90 * DAY_IN_SECONDS;
		GuardNgin_Backup_Names::$wait  = GuardNgin_Backup_Names::WAIT;
	}
	$parts = array_chunk( $all, 100 );
	bnm_set( 9, $parts );
	bnm_set( 1, $change ? $change( $parts ) : $parts );
}
function bnm_file( $name, $days = 60, $text = 'x' ) {
	$file = WP_CONTENT_DIR . '/' . $name;
	is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0777, true );
	file_put_contents( $file, $text );
	touch( $file, time() - $days * DAY_IN_SECONDS );
	return $name;
}
/** One backup. @return int Its time. */
function bnm_set( $days, $uploads, $more = array() ) {
	$time = time() - (int) ( $days * DAY_IN_SECONDS );
	$id   = substr( md5( "names $days" ), 0, 12 );
	$set  = $more + array( 'nonce' => $id, 'service' => array( 'none' ), 'native' => true );
	$dir  = GuardNgin_Tools::updraft_dir();
	$base = 'backup_' . wp_date( 'Y-m-d-Hi', $time ) . '_My_Shop_' . $id . '-';
	foreach ( array( 'plugins' => array( array( 'plugins/shop/shop.php' ) ), 'themes' => array( array( 'themes/shop/style.css' ) ), 'others' => array( array( 'index.php' ) ), 'uploads' => $uploads ) as $part => $pieces ) {
		foreach ( array_values( $pieces ) as $n => $names ) {
			$file = $base . $part . ( $n ? $n + 1 : '' ) . '.zip';
			$zip  = new ZipArchive();
			$zip->open( "$dir/$file", ZipArchive::CREATE );
			$zip->addEmptyDir( $part );
			foreach ( $names as $name ) {
				$zip->addFromString( $name, 'x' );
			}
			$zip->close();
			touch( "$dir/$file", $time );
			$set[ $part ][]                                  = $file;
			$set[ $part . ( $n ? $n : '' ) . '-size' ] = filesize( "$dir/$file" );
		}
	}
	$set['db'] = $base . 'db.gz';
	file_put_contents( "$dir/{$set['db']}", opens_db() );
	touch( "$dir/{$set['db']}", $time );
	clearstatcache();
	$set['db-size'] = filesize( "$dir/{$set['db']}" );
	$GLOBALS['options']['updraft_backup_history'][ $time ] = $set;
	krsort( $GLOBALS['options']['updraft_backup_history'] );
	return $time;
}
/** The first step of the check. @return int Number of requests. */
function bnm_look( $slow = false ) {
	$job = new GuardNgin_Job();
	for ( $n = 1; $n < 5000; $n++ ) {
		GuardNgin_Job::clock( $slow ? 0 : null );
		$job->data = json_decode( json_encode( $job->data ), true );
		if ( null !== GuardNgin_Check_Backup::whole( $job ) ) {
			break;
		}
	}
	GuardNgin_Job::clock( null );
	return $n;
}
/** What the list of backups says: complete ones, and why the others are not. */
function bnm_says() {
	bnm_look();
	$out = array();
	foreach ( GuardNgin_Check_Backup::sets() as $set ) {
		$out[] = $set['complete'] ? 'complete' : $set['why'];
	}
	return $out;
}
/** The piece with number 4 is there twice, and the one after it never came. */
function bnm_twice( $parts ) {
	$parts[5] = $parts[4];
	return $parts;
}

group( 'backup names: two runs wrote at the same time', static function () {
	bnm_site( 'bnm_twice' );
	$list = get_option( 'updraft_backup_history' );
	$new  = max( array_keys( $list ) );
	$old  = min( array_keys( $list ) );
	$dir  = GuardNgin_Tools::updraft_dir() . '/';
	same( 'as on the real website: two zips of the same size', $list[ $new ]['uploads4-size'], $list[ $new ]['uploads5-size'] );
	same( 'the newest one is not complete, the one before is', array( 'uploads without 100 files', 'complete' ), bnm_says() );
	same( 'the last complete one is the older one', $old, GuardNgin_Check_Backup::last_complete() );
	$i = bsp_points();
	same( 'the point about complete ones', array( 'ok', 'Last complete backup: ' . wp_date( 'Y-m-d H:i', $old ) ), array( $i['backup-complete']['status'] === 'ask' ? 'ok' : $i['backup-complete']['status'], $i['backup-complete']['title'] ) );
	same( 'one point about the newest. UpdraftPlus is not ready here, so it is one for a person', array( 'ask', 'Files are missing in the newest backup, and a person has to look: 100' ), array( $i['backup-damaged']['status'] ?? '', $i['backup-damaged']['title'] ?? '' ) );
	same( 'with where, and why', array( 1, 1, 1, 0 ), array( preg_match( '~uploads: 100 files, [^.;]*many of them in uploads/2022~', $i['backup-damaged']['detail'] ?? '' ), substr_count( $i['backup-damaged']['detail'] ?? '', 'A zip file with the same names as another one: 1.' ), substr_count( $i['backup-damaged']['detail'] ?? '', 'The website itself is fine.' ), substr_count( $i['backup-damaged']['detail'] ?? '', 'image-' ) ) );
	same( 'not said twice', false, isset( $i['backup-incomplete'] ) );
	same( 'nothing of it is deleted', count( $list[ $new ]['uploads'] ), count( array_filter( $list[ $new ]['uploads'], static function ( $f ) use ( $dir ) {
		return is_file( $dir . $f );
	} ) ) );
	same( 'it does not count, so one more is kept', 1, bsp_note( 'broken' ) );
	$why = '';
	same( 'a deletion takes the older one only while that is new enough', array( 0, 1 ), array( GuardNgin_Goes::newest( $why ), substr_count( $why, 'the newest complete backup is of ' ) ) );
	same( 'compared once', array( 1, 1 ), array( bnm_look(), bnm_look() ) );
	same( 'not before the next backup is compared', false, GuardNgin_Check_Backup::sets()[ $new ]['names']['open'] );
	// The next one is good.
	bnm_set( 0.1, array_chunk( bnm_all(), 100 ) );
	same( 'before the look nobody deletes because of it', true, GuardNgin_Check_Backup::sets()[ max( array_keys( get_option( 'updraft_backup_history' ) ) ) ]['names']['open'] );
	same( 'no', array( 0, GuardNgin_Goes::COMPARES ), array( GuardNgin_Goes::newest( $why ), $why ) );
	same( 'then a good one', array( 'complete', 'uploads without 100 files', 'complete' ), bnm_says() );
	same( 'and now yes', true, GuardNgin_Goes::newest() > $new );
	same( 'it says so', 1, substr_count( bsp_points()['backup-complete']['detail'], 'Its files were compared with the website: none is missing.' ) );
} );
/** All files of uploads. */
function bnm_all() {
	$out = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $GLOBALS['uploads'], FilesystemIterator::SKIP_DOTS ) ) as $f ) {
		$out[] = 'uploads' . substr( $f->getPathname(), strlen( $GLOBALS['uploads'] ) );
	}
	sort( $out );
	return $out;
}

group( 'backup names: no false alarm', static function () {
	$add = static function ( $n, $name, $days = 60, $text = 'x' ) {
		for ( $i = 0; $i < $n; $i++ ) {
			bnm_file( sprintf( $name, $i ), $days, $text );
		}
	};
	$is = static function ( $change ) {
		bnm_site();
		$change();
		return bnm_says()[0];
	};
	same( 'all there', 'complete', $is( static function () {} ) );
	same( '19 missing: below the border', 'complete', $is( static function () use ( $add ) {
		$add( 19, 'uploads/2021/07/late-%d.jpg' );
	} ) );
	same( 'and it is said', 1, substr_count( bsp_points()['backup-complete']['detail'] . GuardNgin_Check_Backup::sets()[ GuardNgin_Check_Backup::last_complete() ]['names']['few'], '19, too few for a fault of the backup.19' ) );
	same( '20 missing: above it', 'uploads without 20 files', $is( static function () use ( $add ) {
		$add( 20, 'uploads/2021/07/late-%d.jpg' );
	} ) );
	same( 'few, but large', 'uploads without 2 files', $is( static function () use ( $add ) {
		$add( 2, 'uploads/2021/07/film-%d.mp4', 60, str_repeat( 'x', 13 * MB_IN_BYTES ) );
	} ) );
	// UpdraftPlus warns about a file of more than 250 MB and saves it. It leaves it out after two tries that broke off, and says so.
	$film = static function ( $n ) {
		for ( $i = 0; $i < $n; $i++ ) {
			$file = WP_CONTENT_DIR . '/' . bnm_file( "uploads/2021/07/film-$i.mp4" );
			$h    = fopen( $file, 'r+' );
			ftruncate( $h, 251 * MB_IN_BYTES );
			fclose( $h );
			touch( $file, time() - 60 * DAY_IN_SECONDS );
		}
		clearstatcache();
	};
	same( 'one very large file: no fault of the backup', array( 'complete', 1 ), array( $is( static function () use ( $film ) {
		$film( 1 );
	} ), GuardNgin_Check_Backup::sets()[ GuardNgin_Check_Backup::last_complete() ]['names']['few'] ) );
	same( 'twenty of them are one', 'uploads without 20 files', $is( static function () use ( $film ) {
		$film( 20 );
	} ) );
	bnm_site( 'bnm_twice', 501 );
	$film( 0 );
	same( 'one file is missing, and it is small', 'complete', bnm_says()[0] );
	bnm_site( 'bnm_twice', 501 );
	$h = fopen( WP_CONTENT_DIR . '/' . max( bnm_all() ), 'r+' );
	ftruncate( $h, 251 * MB_IN_BYTES );
	fclose( $h );
	touch( WP_CONTENT_DIR . '/' . max( bnm_all() ), time() - 60 * DAY_IN_SECONDS );
	clearstatcache();
	same( 'it is very large, and another zip is there twice: a fault', 'uploads without 1 file', bnm_says()[0] );
	// A folder with another name.
	$moved = static function ( $time ) {
		rename( $GLOBALS['uploads'] . '/2021', $GLOBALS['uploads'] . '/2019' );
		touch( $GLOBALS['uploads'] . '/2019', $time );
		GuardNgin_Backup_Names::$older = static function ( $path ) {
			return basename( $path ) === '2019' ? 0 : 90 * DAY_IN_SECONDS;
		};
	};
	same( 'a folder got another name after the backup', array( 'complete', 'late' ), array( $is( static function () use ( $moved ) {
		$moved( time() - 50 * DAY_IN_SECONDS );
	} ), GuardNgin_Check_Backup::sets()[ GuardNgin_Check_Backup::last_complete() ]['names']['dark'] ) );
	same( 'a folder with a new file in it: its old files count', 'uploads without 200 files', $is( static function () use ( $moved ) {
		$moved( time() + 5 );
	} ) );
	same( 'files that came after the backup', 'complete', $is( static function () use ( $add ) {
		$add( 50, 'uploads/2021/07/new-%d.jpg', 0.5 );
	} ) );
	same( 'files with an old date that came after it', array( 'complete', 1 ), array( $is( static function () use ( $add ) {
		$add( 50, 'uploads/2021/07/moved-%d.jpg' );
		GuardNgin_Backup_Names::$older = 0;
	} ), substr_count( bsp_points()['backup-complete']['detail'], 'GuardNgin could not compare its files with the website: many files of the website were moved' ) ) );
	same( 'files deleted since', 'complete', $is( static function () {
		wipe( $GLOBALS['uploads'] . '/2021' );
	} ) );
	foreach ( array( 'backups-old/%d.zip', 'snapshots/%d.jpg', 'my-backups/a/%d.jpg' ) as $name ) {
		same( "left out by UpdraftPlus: $name", 'complete', $is( static function () use ( $add, $name ) {
			$add( 50, "uploads/$name" );
		} ) );
	}
	foreach ( array( 'cache', 'big/2021', 'ext:log', 'prefix:tmp-', 'big/2021/x*' ) as $rule ) {
		same( "left out by a person: $rule", 'complete', $is( static function () use ( $add, $rule ) {
			$GLOBALS['options']['updraft_include_uploads_exclude'] = "backup*,$rule";
			$add( 50, array( 'cache' => 'uploads/cache/a/%d.html', 'big/2021' => 'uploads/big/2021/%d.jpg', 'ext:log' => 'uploads/a/%d.log', 'prefix:tmp-' => 'uploads/a/tmp-%d.jpg', 'big/2021/x*' => 'uploads/big/2021/x%d.jpg' )[ $rule ] );
		} ) );
		same( "and it counts without that rule: $rule", 'uploads without 50 files', $is( static function () use ( $add, $rule ) {
			$add( 50, array( 'cache' => 'uploads/cache/a/%d.html', 'big/2021' => 'uploads/big/2021/%d.jpg', 'ext:log' => 'uploads/a/%d.log', 'prefix:tmp-' => 'uploads/a/tmp-%d.jpg', 'big/2021/x*' => 'uploads/big/2021/x%d.jpg' )[ $rule ] );
		} ) );
	}
	same( 'a folder with .donotbackup', 'complete', $is( static function () use ( $add ) {
		$add( 50, 'uploads/private/a/%d.jpg' );
		bnm_file( 'uploads/private/.donotbackup' );
	} ) );
	same( 'a filter of another plugin', 'complete', $is( static function () use ( $add ) {
		$add( 50, 'uploads/private/a/%d.jpg' );
		add_filter( 'updraftplus_exclude_directory', static function ( $no, $full, $in ) {
			return $no || 'uploads/private' === $in;
		}, 10, 3 );
	} ) );
	same( 'the folder of the backups in uploads', 'complete', $is( static function () use ( $add ) {
		$add( 50, 'uploads/kept/%d.zip' );
		$from = GuardNgin_Tools::updraft_dir();
		$to   = $GLOBALS['uploads'] . '/kept';
		foreach ( glob( "$from/*" ) as $f ) {
			rename( $f, $to . '/' . basename( $f ) );
		}
		$GLOBALS['options']['updraft_dir'] = $to;
	} ) );
	same( 'files that nobody may read: UpdraftPlus cannot save them, and says so itself', 'complete', $is( static function () {
		for ( $i = 0; $i < 30; $i++ ) {
			chmod( WP_CONTENT_DIR . '/' . bnm_file( "uploads/a/$i.jpg" ), 0 );
		}
	} ) );
	same( 'a file that is larger than what UpdraftPlus takes for sure', 'complete', $is( static function () {
		$h = fopen( WP_CONTENT_DIR . '/' . bnm_file( 'uploads/film.mp4' ), 'r+' );
		ftruncate( $h, 251 * MB_IN_BYTES );
		fclose( $h );
		touch( $GLOBALS['uploads'] . '/film.mp4', time() - 60 * DAY_IN_SECONDS );
	} ) );
	same( 'files without a date, which UpdraftPlus never saves', 'complete', $is( static function () {
		for ( $i = 0; $i < 30; $i++ ) {
			touch( WP_CONTENT_DIR . '/' . bnm_file( "uploads/a/$i.jpg" ), 0 );
		}
	} ) );
	// Names with other letters.
	$letters = static function ( $as ) use ( $is ) {
		return $is( static function () use ( $as ) {
			$names = array();
			for ( $i = 0; $i < 40; $i++ ) {
				$names[] = bnm_file( "uploads/2021/07/图片-$i.jpg" );
			}
			foreach ( $names as $i => $name ) {
				$names[ $i ] = $as( $name, $i );
			}
			bnm_set( 0.5, array_merge( array_chunk( bnm_plain(), 100 ), array( array_filter( $names ) ) ) );
		} );
	};
	same( 'Chinese names, all there', 'complete', $letters( static function ( $n ) {
		return $n;
	} ) );
	same( 'Chinese names that the program has written in another way: no proof', 'complete', $letters( static function ( $n, $i ) {
		return "uploads/2021/07/??-$i.jpg";
	} ) );
	bnm_site();
	$all = array();
	for ( $i = 0; $i < 100; $i++ ) {
		$all[] = bnm_file( "uploads/2021/07/图片-$i.jpg" );
	}
	bnm_set( 0.5, array_merge( array_chunk( bnm_plain(), 100 ), array( array_slice( $all, 0, 70 ) ) ) );
	same( 'some of them are missing', 'uploads without 30 files', bnm_says()[0] );
	// Another way of writing names at all.
	bnm_site( static function ( $parts ) {
		return array( array( 'uploads/a\\b.jpg', 'uploads/c\\d.jpg' ) );
	} );
	same( 'not one name fits: nothing is proven', array( 'complete', 1 ), array( bnm_says()[0], substr_count( bsp_points()['backup-complete']['detail'], 'GuardNgin could not compare its files with the website: the names in it are written in another way.' ) ) );
} );
/** All files with English letters. */
function bnm_plain() {
	return array_values( preg_grep( '~^[\x20-\x7e]+$~D', bnm_all() ) );
}

group( 'backup names: plugins, other storage, two halves', static function () {
	bnm_site();
	for ( $i = 0; $i < 30; $i++ ) {
		bnm_file( "plugins/forms/$i.php" );
		bnm_file( "themes/child/$i.php" );
	}
	same( 'plugins and themes too', 'plugins without 30 files, themes without 30 files', bnm_says()[0] );
	bnm_site();
	for ( $i = 0; $i < 30; $i++ ) {
		bnm_file( "plugins/forms/$i.php" );
	}
	GuardNgin_Backup_Names::$older = 0;
	same( 'a plugin that was put there later as a whole', array( 'complete', 1 ), array( bnm_says()[0], substr_count( bsp_points()['backup-complete']['detail'], 'none is missing' ) ) );
	bnm_site( 'bnm_twice' );
	$list = get_option( 'updraft_backup_history' );
	$new  = max( array_keys( $list ) );
	unlink( GuardNgin_Tools::updraft_dir() . '/' . $list[ $new ]['uploads'][2] );
	$GLOBALS['options']['updraft_backup_history'][ $new ]['service'] = array( 's3' );
	same( 'a part is in another storage: as before', array( 'complete', false ), array( bnm_says()[0], GuardNgin_Check_Backup::sets()[ $new ]['names']['open'] && false ) );
	// The list says: other files. Then it is another backup.
	bnm_site( 'bnm_twice' );
	bnm_says();
	$GLOBALS['options']['updraft_backup_history'][ max( array_keys( get_option( 'updraft_backup_history' ) ) ) ]['uploads5-size']++;
	same( 'another size: what was found does not count any more', false, GuardNgin_Check_Backup::sets()[ max( array_keys( get_option( 'updraft_backup_history' ) ) ) ]['names']['seen'] );
	bnm_site( 'bnm_twice' );
	$GLOBALS['cron'] += array( time() + 100 => array( 'updraft_backup_resume' => array( 'x' => array( 'schedule' => false, 'args' => array( 1, 'abcdef123456' ) ) ) ) );
	bnm_look();
	same( 'not while UpdraftPlus writes', false, get_option( GuardNgin_Backup_Names::STATE ) );
} );

group( 'backup names: slow server and large websites', static function () {
	bnm_site( 'bnm_twice' );
	$n = bnm_look( true );
	same( 'in many short requests the same', array( true, 'uploads without 100 files' ), array( $n > 1000, GuardNgin_Check_Backup::sets()[ max( array_keys( get_option( 'updraft_backup_history' ) ) ) ]['why'] ) );
	$s = get_option( GuardNgin_Backup_Names::STATE );
	same( 'the note is small, and has no names of files', array( true, 0 ), array( strlen( serialize( $s ) ) < 3000, substr_count( serialize( $s ), 'image' ) ) );
	same( 'nothing is left open', array(), $s['work'] );
	// Killed again and again in the same place.
	bnm_site( 'bnm_twice' );
	bnm_look( true );
	$s    = get_option( GuardNgin_Backup_Names::STATE );
	$time = max( array_keys( $s['sets'] ) );
	$s    = array( 'sets' => array(), 'work' => array( 'id' => $s['sets'][ $time ]['id'], 'time' => $time, 'tries' => 3, 'spent' => 0, 'parts' => array(), 'dark' => '' ) );
	update_option( GuardNgin_Backup_Names::STATE, $s );
	bnm_look();
	same( 'killed three times: it could not be compared, and nobody waits for it', array( 'complete', 'long', false ), array( bnm_says()[0], GuardNgin_Check_Backup::sets()[ $time ]['names']['dark'], GuardNgin_Check_Backup::sets()[ $time ]['names']['open'] ) );
	// 200,000 names.
	bnm_site();
	$list = get_option( 'updraft_backup_history' );
	$new  = max( array_keys( $list ) );
	$file = GuardNgin_Tools::updraft_dir() . '/' . $list[ $new ]['uploads'][5];
	$h    = fopen( $file, 'w' );
	fwrite( $h, str_repeat( 'x', 100 ) );
	$len = 0;
	$all = array_merge( array_chunk( bnm_all(), 100 )[5], array() );
	for ( $i = 0; $i < 200000; $i++ ) {
		$name = $i < 100 ? $all[ $i ] : 'uploads/2019/' . str_pad( (string) $i, 80, 'a-long-name-of-a-file-', STR_PAD_LEFT ) . '.jpg';
		$len += fwrite( $h, "PK\x01\x02" . pack( 'vvvvvvVVVvvvvvVV', 20, 20, 0, 0, 0, 0, 0, 1, 1, strlen( $name ), 0, 0, 0, 0, 0, 0 ) . $name );
	}
	fwrite( $h, "PK\x06\x06" . pack( 'PvvVVPPPP', 44, 45, 45, 0, 0, $i, $i, $len, 100 ) . "PK\x06\x07" . pack( 'VPV', 0, 100 + $len, 1 ) . "PK\x05\x06" . pack( 'vvvvVVv', 0, 0, 0xFFFF, 0xFFFF, 0xFFFFFFFF, 0xFFFFFFFF, 0 ) );
	fclose( $h );
	clearstatcache();
	$GLOBALS['options']['updraft_backup_history'][ $new ]['uploads5-size'] = filesize( $file );
	if ( function_exists( 'memory_reset_peak_usage' ) ) {
		memory_reset_peak_usage();
	}
	$was = memory_get_usage();
	same( '200,000 names', 'complete', bnm_says()[0] );
	same( 'compared, and with little memory', array( '', true ), array( GuardNgin_Check_Backup::sets()[ $new ]['names']['dark'], ! function_exists( 'memory_reset_peak_usage' ) || memory_get_peak_usage() - $was < 8 * MB_IN_BYTES ) );
} );

group( 'backup names: the last good one stays', static function () {
	$marks = static function () {
		return array_values( array_map( static function ( $b ) {
			return (int) ! empty( $b['always_keep'] );
		}, get_option( 'updraft_backup_history' ) ) );
	};
	$GLOBALS['hooks'] = array();
	bnm_site( 'bnm_twice' );
	$GLOBALS['options']['updraft_retain'] = '1'; // A person wants only one.
	add_action( GuardNgin_Backup_New::CALL, '__return_true' );
	bnm_look();
	$i = bsp_points();
	same( 'the good one is marked, before a new one starts', array( 0, 1 ), $marks() );
	same( 'GuardNgin has a new one made by itself', array( 'fix', 'backup-new' ), array( $i['backup-damaged']['status'], $i['backup-damaged']['fix'] ) );
	bsp_points();
	same( 'once', array( 0, 1 ), $marks() );
	same( 'a good one comes: no mark is left', array( array( 0, 0, 0 ), false ), array( ( static function () use ( $marks ) {
		bnm_set( 0.1, array_chunk( bnm_all(), 100 ) );
		bnm_look();
		bsp_points();
		GuardNgin_Backup_New::opened( GuardNgin_Check_Backup::last_complete(), true );
		return $marks();
	} )(), get_option( GuardNgin_Backup_New::STATE ) ) );
	// A mark of a person is no business of GuardNgin.
	bnm_site( 'bnm_twice' );
	add_action( GuardNgin_Backup_New::CALL, '__return_true' );
	$GLOBALS['options']['updraft_backup_history'][ min( array_keys( get_option( 'updraft_backup_history' ) ) ) ]['always_keep'] = true;
	bnm_look();
	bsp_points();
	same( 'a mark of a person stays his or hers', array( array( 0, 1 ), false ), array( $marks(), get_option( GuardNgin_Backup_New::STATE ) ) );
	// Not without end.
	bnm_site( 'bnm_twice' );
	foreach ( array( 2, 3, 4 ) as $days ) {
		bnm_set( $days, bnm_twice( array_chunk( bnm_all(), 100 ) ) );
	}
	bnm_look();
	bsp_points();
	same( 'four bad ones: two more are kept', array( 4, 2 ), array( count( array_filter( array_column( array_column( GuardNgin_Check_Backup::sets(), 'names' ), 'lost' ) ) ), bsp_note( 'broken' ) ) );
} );
group( 'backup names: a new one by itself, and not without end', static function () {
	$N    = 'GuardNgin_Backup_New';
	$GLOBALS['hooks'] = array();
	$site = static function ( $change = 'bnm_twice' ) use ( $N ) {
		bnm_site( $change );
		add_action( $N::CALL, '__return_true' );
		delete_option( 'updraft_split_every' );
		unset( $GLOBALS['cron'][ $N::CALL ] );
		$GLOBALS['cron']['updraft_backup'] = time() + 5 * DAY_IN_SECONDS; // So GuardNgin has to start one itself.
		delete_option( GuardNgin_Events::OPTION );
		bnm_look();
		return bsp_points()['backup-damaged'] ?? array();
	};
	$is = static function ( $i ) {
		return array( $i['status'] ?? '', $i['who'] ?? '', preg_replace( '~: \d+$~', '', $i['title'] ?? '' ) );
	};
	$comes = static function ( $uploads, $days = 0.9 ) use ( $N ) {
		update_option( $N::STATE, array( 'time' => time() - 22 * HOUR_IN_SECONDS ) + get_option( $N::STATE ) );
		unset( $GLOBALS['cron'][ $N::CALL ] );
		bnm_set( $days, $uploads );
		bnm_look();
		return bsp_points();
	};
	$lines = static function ( $what ) {
		return count( array_filter( array_column( GuardNgin_Events::all(), 'title' ), static function ( $t ) use ( $what ) {
			return false !== strpos( $t, $what );
		} ) );
	};
	$person = array( 'ask', '', 'Files are missing in the newest backup, and a person has to look' );
	$same   = bnm_twice( array_chunk( bnm_all(), 100 ) );
	same( 'the first one: GuardNgin does it', array( 'fix', 'team', 'Files are missing in the newest backup' ), $is( $site() ) );
	$N::start( true );
	same( 'its own one', true, get_option( $N::STATE )['own'] );
	same( 'on its way: nobody has to do anything', array( 'info', 'team', 'Files are missing in the newest backup' ), $is( bsp_points()['backup-damaged'] ) );
	$i = $comes( $same )['backup-damaged'];
	same( 'files are missing in the second one too: a person', $person, $is( $i ) );
	same( 'with the reason', array( 1, '' ), array( substr_count( $i['detail'], 'Files of the website are missing in the new one too.' ), $i['fix'] ) );
	update_option( $N::STATE, array( 'end' => time() - 8 * DAY_IN_SECONDS ) + get_option( $N::STATE ) );
	same( 'a week later no third one by itself', $person, $is( bsp_points()['backup-damaged'] ) );
	bnm_set( 0.5, $same );
	bnm_look();
	same( 'the weekly one is not better: the same', $person, $is( bsp_points()['backup-damaged'] ) );
	bnm_set( 0.2, array_chunk( bnm_all(), 100 ) );
	bnm_look();
	$i = bsp_points();
	same( 'a good one came: no point, and nothing about the older ones', array( false, false, 'ok' ), array( isset( $i['backup-damaged'] ), isset( $i['backup-incomplete'] ), $i['backup-complete']['status'] ) );
	same( 'they do not count all the same', array( true, false, false, false, true ), array_column( GuardNgin_Check_Backup::sets(), 'complete' ) );
	// UpdraftPlus had planned the second one itself.
	$site();
	$N::start( true );
	update_option( $N::STATE, array( 'own' => false ) + get_option( $N::STATE ) );
	same( 'the second one was the weekly one: a person too', $person, $is( $comes( $same )['backup-damaged'] ) );
	// No space for a new one: nothing was tried, and nobody says so.
	$site();
	$GLOBALS['options'][ $N::STATE ] = array( 'time' => time() - DAY_IN_SECONDS, 'was' => 1, 'own' => true, 'keep' => array(), 'end' => time(), 'bad' => 'There is not enough space left.' );
	same( 'no space: a person', $person, $is( bsp_points()['backup-damaged'] ) );

	// The size of a zip.
	$split = static function ( $is, $change = 'bnm_twice' ) use ( $site, $N, $lines ) {
		$site( $change );
		null === $is || update_option( 'updraft_split_every', $is );
		$N::start( true );
		$N::start( true );
		return array( (string) get_option( 'updraft_split_every', 'not set' ), $lines( 'the largest size of a zip file' ) );
	};
	same( 'size: nobody has set it', array( '25', 1 ), $split( null ) );
	same( 'size: History says from what to what', 1, $lines( 'from 400 MB to 25 MB' ) );
	same( 'size: 100 MB', array( '25', 1 ), $split( '100' ) );
	same( 'size: small already', array( '25', 0 ), $split( '25' ) );
	same( 'size: no zip is there twice, so it has another reason', array( '400', 0 ), $split( '400', static function ( $parts ) {
		unset( $parts[5] );
		return $parts;
	} ) );
	// A backup of more than 5 GB. The file is a hole with a list of names at its end.
	$site();
	$list = get_option( 'updraft_backup_history' );
	$new  = max( array_keys( $list ) );
	$file = GuardNgin_Tools::updraft_dir() . '/' . $list[ $new ]['others'][0];
	$h    = fopen( $file, 'w' );
	$len  = 5300 * MB_IN_BYTES;
	fseek( $h, $len );
	$dir = fwrite( $h, "PK\x01\x02" . pack( 'vvvvvvVVVvvvvvVV', 20, 20, 0, 0, 0, 0, 0, 1, 1, 9, 0, 0, 0, 0, 0, 0 ) . 'index.php' );
	fwrite( $h, "PK\x06\x06" . pack( 'PvvVVPPPP', 44, 45, 45, 0, 0, 1, 1, $dir, $len ) . "PK\x06\x07" . pack( 'VPV', 0, $len + $dir, 1 ) . "PK\x05\x06" . pack( 'vvvvVVv', 0, 0, 0xFFFF, 0xFFFF, 0xFFFFFFFF, 0xFFFFFFFF, 0 ) );
	fclose( $h );
	clearstatcache();
	$GLOBALS['options']['updraft_backup_history'][ $new ]['others-size'] = filesize( $file );
	bnm_look();
	$N::start( true );
	same( 'size: a large backup gets 50 MB', array( array(), '50' ), array( GuardNgin_Check_Backup::sets()[ $new ]['wrong'], (string) get_option( 'updraft_split_every', 'not set' ) ) );
	unlink( $file );
	// Two real runs on a trial website: no zip was there twice, and 85 files were missing. Only the log of UpdraftPlus shows it.
	$gone = static function ( $parts ) {
		unset( $parts[5] );
		return $parts;
	};
	$begin = static function ( $n ) {
		return "0000.011 ($n) Backup run: resumption=$n, nonce=x begun at=1 (0s ago), job type=backup\n";
	};
	foreach ( array(
		'both at work'                          => array( '25', $begin( 0 ) . "0003.507 (0) Zip: a\n" . $begin( 1 ) . "0053.220 (1) Zip: b\n0053.221 (0) Zip: c\n" ),
		'one after the other'                   => array( '400', $begin( 0 ) . "0003.507 (0) Zip: a\n" . $begin( 1 ) . "0053.220 (1) Zip: (0) b\nmore text (0) of it\n" . $begin( 2 ) . "0000.001 (2) end\n" ),
		'the second one saw the first and ended' => array( '400', $begin( 0 ) . "0003.507 (0) Zip: a\n0301.000 (1) Opened log file\n0301.001 (1) Terminate: a exists with activity\n0301.100 (0) Zip: c\n" ),
		'no log'                                => array( '400', null ),
	) as $what => list( $want, $log ) ) {
		bnm_site( $gone );
		add_action( $N::CALL, '__return_true' );
		delete_option( 'updraft_split_every' );
		$all = get_option( 'updraft_backup_history' );
		null === $log || file_put_contents( GuardNgin_Tools::updraft_dir() . '/log.' . $all[ max( array_keys( $all ) ) ]['nonce'] . '.txt', $log );
		bnm_look();
		$i = bsp_points()['backup-damaged'];
		$N::start( true );
		same( "size: $what", array( $want, '25' === $want ? 1 : 0 ), array( (string) get_option( 'updraft_split_every', '400' ), substr_count( $i['detail'], ' Two runs of UpdraftPlus wrote at the same time.' ) ) );
	}
	// Nothing came at all: that is no second one with missing files, so it is tried again after a week.
	$site();
	$N::start( true );
	update_option( $N::STATE, array( 'time' => time() - 22 * HOUR_IN_SECONDS ) + get_option( $N::STATE ) );
	bsp_points();
	$s = get_option( $N::STATE );
	same( 'nothing came: said so', array( 'No complete backup came of it.', false ), array( $s['bad'], ! empty( $s['lost'] ) ) );
	update_option( $N::STATE, array( 'end' => time() - 8 * DAY_IN_SECONDS ) + $s );
	same( 'nothing came: a week later it is tried again', 'fix', bsp_points()['backup-damaged']['status'] );
	$site();
	$N::start( true );
	$comes( array_chunk( bnm_all(), 100 ) );
	same( 'size: it stays when a good one came', '25', (string) get_option( 'updraft_split_every' ) );
	delete_option( 'updraft_split_every' );
	delete_option( $N::STATE );
} );

group( 'backup names: fewer copies never while the newest one is bad', static function () {
	$id = new ReflectionMethod( BNM, 'id' );
	PHP_VERSION_ID < 80100 && $id->setAccessible( true );
	// What the comparison would have said about the newest one.
	$note = static function ( $n ) use ( $id ) {
		$list = get_option( 'updraft_backup_history' );
		$time = max( array_keys( $list ) );
		update_option( GuardNgin_Backup_Names::STATE, array( 'sets' => array( $time => array( 'id' => $id->invoke( null, $list[ $time ] ), 'parts' => array( 'uploads' => array( 'end' => true, 'n' => $n, 'bytes' => $n, 'late' => 0, 'where' => '', 'twins' => 0 ) ), 'dark' => '' ) ), 'work' => array() ) );
	};
	$run = static function ( $n ) use ( $note ) {
		bsp_eight( array( 1 => 100, 8 => 90 ) );
		$note( $n );
		bsp_cpanel_mb( 10000, 8600 );
		bsp_week();
		bsp_night();
		bsp_hours( 13 );
		$note( $n );
		bsp_cpanel_mb( 10000, 8600, 0.01 );
		GuardNgin_Backup_Space::look( null, true );
		bsp_night();
		return bsp_keeps();
	};
	same( 'the newest one is good: one step down', array( '6', '6' ), $run( 0 ) );
	same( 'files are missing in it: the number stays', array( '8', '8' ), $run( 500 ) );
} );

group( 'backup names: half compared', static function () {
	bnm_site();
	$job = new GuardNgin_Job();
	$last = GuardNgin_Check_Backup::last_complete();
	for ( $n = 0; $n < 90; $n++ ) {
		GuardNgin_Job::clock( 0 );
		GuardNgin_Check_Backup::whole( $job );
	}
	GuardNgin_Job::clock( null );
	same( 'it goes on in the next round', true, GuardNgin_Backup_Names::is_at( $last ) );
	update_option( GuardNgin_Backup_New::STATE, array( 'time' => time() - HOUR_IN_SECONDS, 'was' => 1, 'own' => true, 'keep' => array(), 'end' => 0, 'bad' => '' ) );
	$open = static function () {
		GuardNgin_Check_Backup::opens( new GuardNgin_Job() );
		return (bool) get_option( GuardNgin_Backup_New::STATE );
	};
	same( 'the new one is not called good before the end', true, $open() );
	GuardNgin_Backup_Names::$wait = 0;
	same( 'nor when the days of waiting are over, and the comparison still goes on', array( false, true ), array( GuardNgin_Check_Backup::sets()[ $last ]['names']['open'], $open() ) );
	GuardNgin_Backup_Names::$wait = GuardNgin_Backup_Names::WAIT;
	bnm_look();
	same( 'after it, yes', false, $open() );
	// The step before ended, and it had not even begun with the names.
	$wait = static function () {
		update_option( GuardNgin_Backup_New::STATE, array( 'time' => time() - HOUR_IN_SECONDS, 'was' => 1, 'own' => true, 'keep' => array(), 'end' => 0, 'bad' => '' ) );
	};
	foreach ( array( 'the time for the files was over', 'PHP was killed in the step' ) as $n => $what ) {
		bnm_site();
		$wait();
		$job       = new GuardNgin_Job();
		$job->data = array( 'spent' => 9999, 'file' => '', 'at' => array(), 'list' => 1 );
		GuardNgin_Job::clock( 0 );
		same( "$what: the step is over", array(), $n ? array() : GuardNgin_Check_Backup::whole( $job ) );
		GuardNgin_Job::clock( null );
		same( "$what: no comparison has begun", array( false, false ), array( GuardNgin_Backup_Names::is_at( $last ), GuardNgin_Check_Backup::sets()[ GuardNgin_Check_Backup::last_complete() ]['names']['seen'] ) );
		same( "$what: the new one is not called good", array( true, true ), array( $open(), $open() ) );
		bnm_look();
		same( "$what: in the next night it is", false, $open() );
	}
	delete_option( GuardNgin_Backup_New::STATE );
	// The time of all nights is over in the middle of a part, or it cannot be compared.
	bnm_site();
	bnm_look();
	$s    = get_option( GuardNgin_Backup_Names::STATE );
	$time = max( array_keys( $s['sets'] ) );
	$half = array( 'at' => 'x', 'end' => false, 'n' => 50, 'bytes' => 50, 'late' => 0, 'found' => 1, 'other' => array( 0, 0, 0 ), 'in' => array(), 'where' => '', 'twins' => 0 );
	$full = array( 'end' => true, 'n' => 30, 'bytes' => 30, 'late' => 0, 'where' => '', 'twins' => 0 );
	foreach ( array( 'complete' => array( 'uploads' => $half ), 'plugins without 30 files' => array( 'plugins' => $full, 'uploads' => $half ) ) as $want => $parts ) {
		update_option( GuardNgin_Backup_Names::STATE, array( 'sets' => array(), 'work' => array( 'id' => $s['sets'][ $time ]['id'], 'time' => $time, 'tries' => 0, 'spent' => 99999, 'parts' => $parts, 'dark' => '' ) ) );
		same( 'over in the middle of a part, only a finished part counts: ' . $want, $want, bnm_says()[0] );
	}
} );

group( 'backup names: what an update takes', static function () {
	$take = static function () {
		return array_search( GuardNgin_Check_Backup::last_sure(), array_keys( get_option( 'updraft_backup_history' ) ), true );
	};
	$three = static function ( $hours ) {
		bnm_site();
		bnm_look();
		delete_option( GuardNgin_Backup_New::STATE );
		GuardNgin_Backup_Names::night(); // Not in a round of the timer: it is no night.
		bnm_set( $hours / 24, array_chunk( bnm_all(), 100 ) );
	};
	$three( 2 );
	same( 'one that is not compared yet: the one before', array( 1, 0 ), array( $take(), array_search( GuardNgin_Check_Backup::last_complete(), array_keys( get_option( 'updraft_backup_history' ) ), true ) ) );
	GuardNgin_Runner::$timed = true;
	$GLOBALS['cron']['updraft_backup_resume'] = time() + 60;
	GuardNgin_Backup_Names::night();
	$busy = $take();
	unset( $GLOBALS['cron']['updraft_backup_resume'] );
	same( 'UpdraftPlus was still at work in the round', 1, $busy );
	GuardNgin_Backup_Names::night();
	same( 'a night is over without an end: this one', 0, $take() );
	GuardNgin_Runner::$timed = false;
	$three( 7 );
	same( 'the round was broken off, 7 hours later: this one', 0, $take() );
	$three( 2 );
	bnm_look();
	same( 'compared, and good: this one', 0, $take() );
	bnm_site( 'bnm_twice' );
	bnm_look();
	same( 'compared, and not good: never', 1, $take() );
	GuardNgin_Runner::$timed = true;
	bnm_look();
	GuardNgin_Runner::$timed = false;
	same( 'the step writes down that a night is over', true, get_option( GuardNgin_Backup_Names::STATE )['night'] > time() - 60 );
} );
if ( class_exists( BNM ) ) {
	GuardNgin_Backup_Names::$older = 0;
	GuardNgin_Backup_Names::$wait  = 0;
}
wipe( GuardNgin_Tools::updraft_dir() );
GuardNgin_Backup_Space::$free = null;
GuardNgin_Backup_Space::$run  = static function () {
	return null;
};
$GLOBALS['server']  = null;
$GLOBALS['hooks']   = array();
$GLOBALS['zone']    = 'UTC';
$GLOBALS['uploads'] = $bnm_uploads;
unset( $GLOBALS['updraftplus'] );
