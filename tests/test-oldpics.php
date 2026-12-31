<?php
/**
 * Old pictures: the job at night, and the numbers of what was saved.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/tools-pictures.php';

/** Answers the questions of the job from the arrays of the tests. */
class Oldpics_Db extends Fake_Db {
	public $twice = 0;
	/** Pictures of staff. @return array */
	private function pictures() {
		$out = array_filter( array_keys( $GLOBALS['posts'] ), static function ( $id ) {
			return user_can( (int) get_post_field( 'post_author', $id ), 'upload_files' );
		} );
		rsort( $out );
		return $out;
	}
	public function get_var( $q ) {
		if ( is_array( $q ) && strpos( $q[0], 's.meta_id IS NULL' ) ) {
			$todo = array_filter( $this->pictures(), static function ( $id ) {
				return '' === get_post_meta( $id, '_guardngin_saved' );
			} );
			foreach ( $todo as $id ) {
				if ( '' !== get_post_meta( $id, '_guardngin_old' ) ) {
					return $id;
				}
			}
			return $todo ? reset( $todo ) : null;
		}
		return parent::get_var( $q );
	}
	public function get_col( $q ) {
		if ( is_string( $q ) && strpos( $q, 'post_author' ) ) {
			return array_unique( array_map( static function ( $id ) {
				return get_post_field( 'post_author', $id );
			}, array_keys( $GLOBALS['posts'] ) ) );
		}
		if ( is_array( $q ) && strpos( $q[0], 'post_id > %d' ) ) {
			$ids = array_filter( array_keys( $GLOBALS['postmeta'] ), static function ( $id ) use ( $q ) {
				return $id > $q[1][1] && '' !== get_post_meta( $id, '_guardngin_saved' );
			} );
			sort( $ids );
			return array_slice( $ids, 0, 50 );
		}
		return parent::get_col( $q );
	}
	public function get_results( $q = null ) {
		if ( is_array( $q ) && strpos( $q[0], 'AS author' ) ) {
			$out = array();
			foreach ( $this->last_error ? array() : array_keys( $GLOBALS['posts'] ) as $id ) {
				if ( $id > $q[1][1] ) {
					$out[ $id ] = (object) array( 'id' => (string) $id, 'author' => (string) get_post_field( 'post_author', $id ), 'file' => get_post_meta( $id, '_wp_attached_file' ), 'saved' => isset( $GLOBALS['postmeta'][ $id ]['_guardngin_saved'] ) ? $GLOBALS['postmeta'][ $id ]['_guardngin_saved'] : null );
				}
			}
			ksort( $out );
			$out = array_values( $out );
			if ( $this->twice && $out && $out[0]->id === (string) $this->twice ) {
				array_unshift( $out, $out[0] );
			}
			// Two at a time.
			return array_slice( $out, 0, 2 );
		}
		if ( ! is_array( $q ) || ! strpos( $q[0], 'AS saved' ) ) {
			return parent::get_results( $q );
		}
		$out = array();
		foreach ( $GLOBALS['postmeta'] as $id => $m ) {
			if ( $id !== $q[1][2] && isset( $m['_guardngin_saved'] ) && 0 === strcasecmp( $m['_wp_attached_file'], $q[1][1] ) ) {
				$out[] = (object) array( 'file' => $m['_wp_attached_file'], 'saved' => $m['_guardngin_saved'] );
			}
		}
		return $out;
	}
}
if ( ! function_exists( '_prime_post_caches' ) ) {
	/** Nothing to keep here. */
	function _prime_post_caches() {}
	/** Type. */
	function get_post_type( $id ) {
		return isset( $GLOBALS['posts'][ $id ] ) ? 'attachment' : false;
	}
}

/**
 * One group: browsers get the copies, the home page answers, and there are three old pictures.
 *
 * @param string   $name Group.
 * @param callable $run  Tests.
 */
function oldpics( $name, $run ) {
	pictures(
		"old $name",
		static function () use ( $run ) {
			$GLOBALS['posts'] = array();
			$db               = $GLOBALS['wpdb'];
			$GLOBALS['wpdb']  = new Oldpics_Db();
			$GLOBALS['server'] = static function () {
				return array( 'code' => 200, 'headers' => array(), 'body' => 'x' );
			};
			GuardNgin_Rules::set_sending( 'yes' );
			foreach ( array( 11, 12, 13 ) as $id ) {
				picture( "2020/$id.jpg", 900, 700 );
				picture( "2020/$id-300x200.jpg", 300, 200 );
				attachment( $id, "2020/$id.jpg", array( 'sizes' => array( 'medium' => array( 'file' => "$id-300x200.jpg" ) ) ), 900 * DAY_IN_SECONDS );
			}
			try {
				$run();
			} finally {
				$GLOBALS['wpdb']   = $db;
				$GLOBALS['server'] = null;
			}
		}
	);
}

/** One part of the night. @return bool */
function night( $seconds = 60 ) {
	return GuardNgin_Pictures::old( time() + $seconds );
}

/** Change the state of the job. */
function old_state( $new ) {
	update_option( GuardNgin_Old_Pictures::STATE, $new + GuardNgin_Old_Pictures::state() );
}

/** Copies in uploads. @return int */
function copies_made() {
	return count( glob( $GLOBALS['uploads'] . '/2020/*.webp' ) );
}

$P = 'GuardNgin_Pictures';

// These need no engine for WebP.
$O  = 'GuardNgin_Old_Pictures';
$gb = 1024 * MB_IN_BYTES;
same( 'old: free space', array( true, false, false, false, false ), array( $O::short( $gb / 2, 50 * $gb ), $O::short( 9 * $gb, 50 * $gb ), $O::short( false, false ), $O::short( 0, 50 * $gb ), $O::short( $gb / 2, $gb / 4 ) ) );
same( 'old: space is held on a shared disk, and when nothing is known', array( true, false, false, false, false ), array( $O::plenty( 9 * $gb, 50 * $gb ), $O::plenty( 900 * $gb, 4000 * $gb ), $O::plenty( 1.5 * $gb, 50 * $gb ), $O::plenty( false, false ), $O::plenty( 60 * $gb, 50 * $gb ) ) );
same( 'old: much slower than usual', array( true, false, false, false ), array( $O::is_slow( 7, 7, 2 ), $O::is_slow( 5, 5, 2 ), $O::is_slow( 1, 1, 0.1 ), $O::is_slow( 9, 9, 0 ) ) );

group( 'old held space', static function () use ( $O ) {
	is_dir( $GLOBALS['uploads'] ) || mkdir( $GLOBALS['uploads'], 0777, true );
	$up   = $GLOBALS['uploads'];
	$file = $up . $O::TMP;
	file_put_contents( $file, 'x' );
	same( 'old: a half file is written again', array( true, $O::KEEP ), array( $O::hold(), filesize( $file ) ) );
	touch( $file, 1000 );
	clearstatcache();
	same( 'old: only once', array( true, 1000 ), array( $O::hold(), filemtime( $file ) ) );
	GuardNgin_Rules::set_sending( 'no' );
	GuardNgin_Pictures::old( time() + 45 );
	same( 'old: given back when there is no work', false, is_file( $file ) );
	$O::hold();
	$GLOBALS['zone'] = sprintf( '%+03d:00', ( 13 - (int) gmdate( 'G' ) + 36 ) % 24 - 12 );
	GuardNgin_Pictures::night();
	unset( $GLOBALS['zone'] );
	same( 'old: given back in the morning', false, is_file( $file ) );
	$O::hold();
	GuardNgin_Schedule::deactivate();
	same( 'old: given back when GuardNgin is switched off', false, is_file( $file ) );
	mkdir( $file );
	same( 'old: it cannot be written', false, $O::hold() );
	rmdir( $file );
	wipe( $up );
} );

group( 'old totals', static function () use ( $P ) {
	$db                 = $GLOBALS['wpdb'];
	$GLOBALS['wpdb']    = new Oldpics_Db();
	$GLOBALS['posts']   = array();
	$GLOBALS['postmeta'] = array();
	foreach ( array( 1 => '5', 2 => '1', 3 => '1', 4 => '0', 5 => '77', 6 => '1' ) as $id => $author ) {
		attachment( $id, 6 === $id ? '2.jpg' : "$id.jpg" );
		$GLOBALS['posts'][ $id ]['post_author'] = $author;
	}
	$n = static function () use ( $P ) {
		$s = $P::saved();
		return array( $s['done'], $s['all'], $s['left'], $s['before'], $s['after'], $s['disk'], $s['copies'] );
	};
	same( 'totals: nothing done, one file with two entries is one', array( 0, 3, 2, 0, 0, 0, 0 ), $n() );
	update_post_meta( 1, $P::SAVED, '100|40|50|2' );
	$GLOBALS['posts'][1]['post_author'] = '77';
	same( 'totals: done, then its author may not upload any more', array( 1, 3, 2, 100, 40, 50, 1 ), $n() );
	update_post_meta( 2, $P::SAVED, '10|10|0|0' );
	update_post_meta( 6, $P::SAVED, '-' );
	same( 'totals: one still waits', array( 2, 3, 2, 110, 50, 50, 1 ), $n() );
	same( 'totals: and the line says so', array( 'info', '1 of 3 pictures have a WebP copy' ), array_values( array_intersect_key( GuardNgin_Check_Pictures::judge_progress( $P::saved(), array( 'stop' => '' ) )[0], array( 'status' => 1, 'title' => 1 ) ) ) );
	$GLOBALS['wpdb']->twice = 1;
	same( 'totals: a file name that is stored twice', array( 2, 3, 2, 110, 50, 50, 1 ), $n() );
	$GLOBALS['wpdb']->last_error = 'gone away';
	same( 'totals: no answer of the database is not "all done"', array( null, null, null ), array_slice( $n(), 0, 3 ) );
	$GLOBALS['wpdb'] = $db;
} );

same( 'old: dashboard', array( array( 'pictures-webp', 'info', '1 of 4 pictures have a WebP copy' ), array( 'pictures-space', 'info', 'Copies of old pictures wait: there is not enough free space' ), array( 'pictures-saved', 'ok', 'Pictures are 60% smaller for visitors' ) ), array_map( static function ( $i ) {
	return array( $i['id'], $i['status'], $i['title'] );
}, GuardNgin_Check_Pictures::judge_progress( array( 'left' => 0, 'done' => 2, 'all' => 4, 'copies' => 1, 'before' => 1000, 'after' => 400, 'disk' => 500 ), array( 'stop' => 'space' ) ) ) );
same( 'old: dashboard, all done, nothing smaller', array( 'ok' ), array_column( GuardNgin_Check_Pictures::judge_progress( array( 'left' => 0, 'done' => 2, 'all' => 2, 'copies' => 1, 'before' => 1000, 'after' => 1000, 'disk' => 500 ), array( 'stop' => 'space' ) ), 'status' ) );
same( 'old: dashboard, no answer', array( 'ask' ), array_column( GuardNgin_Check_Pictures::judge_progress( array( 'all' => null ), array() ), 'status' ) );
same( 'old: dashboard, pictures of nobody', array( array( 'pictures-webp', '3 of 3 pictures have a WebP copy' ), array( 'pictures-nobody', '7 pictures are left out: nobody knows who sent them' ) ), array_map( static function ( $i ) {
	return array( $i['id'], $i['title'] );
}, GuardNgin_Check_Pictures::judge_progress( array( 'left' => 7, 'done' => 3, 'all' => 3, 'copies' => 3, 'before' => 0, 'after' => 0, 'disk' => 0 ), array( 'stop' => '' ) ) ) );
same( 'old: dashboard, only pictures of nobody', array( 'pictures-nobody' ), array_column( GuardNgin_Check_Pictures::judge_progress( array( 'left' => 1, 'done' => 0, 'all' => 0, 'copies' => 0, 'before' => 0, 'after' => 0, 'disk' => 0 ), array( 'stop' => '' ) ), 'id' ) );

if ( ! $P::engine() ) {
	return;
}

oldpics( 'one night', static function () use ( $P ) {
	$up  = $GLOBALS['uploads'];
	$was = md5_file( "$up/2020/11.jpg" );
	same( 'old: nothing left after one part', false, night() );
	same( 'old: every size has a copy', 6, copies_made() );
	same( 'old: the picture itself is the same', $was, md5_file( "$up/2020/11.jpg" ) );
	$s = $P::saved();
	same( 'old: numbers', array( 3, 3, 3, true ), array( $s['done'], $s['all'], $s['copies'], $s['sent'] ) );
	$old = array_sum( array_map( 'filesize', glob( "$up/2020/*.jpg" ) ) );
	$new = array_sum( array_map( 'filesize', glob( "$up/2020/*.webp" ) ) );
	same( 'old: bytes are those of the files', array( $old, $new, $new ), array( $s['before'], $s['after'], $s['disk'] ) );
	same( 'old: the night knows its bytes', $new, GuardNgin_Old_Pictures::state()['bytes'] );
	same( 'old: the lock is free again', true, (bool) GuardNgin_Lock::take() );
} );

oldpics( 'stop and go on', static function () use ( $P ) {
	same( 'old: no time, more to do', true, night( 1 ) );
	same( 'old: no time, nothing made', 0, copies_made() );
	// The place in a picture is kept: the first size is done, the second is not.
	update_post_meta( 11, $P::OLD, array( 'n' => 1, 'tries' => 0 ) );
	same( 'old: the started one is first', 11, GuardNgin_Old_Pictures::next() );
	delete_post_meta( 11, $P::OLD );
	same( 'old: then the newest', 13, GuardNgin_Old_Pictures::next() );
	$P::work( 13, microtime( true ), $P::OLD );
	unset( $GLOBALS['posts'][12], $GLOBALS['postmeta'][12] );
	unlink( $GLOBALS['uploads'] . '/2020/12.jpg' );
	unlink( $GLOBALS['uploads'] . '/2020/12-300x200.jpg' );
	same( 'old: goes on after a picture was deleted', false, night() );
	same( 'old: the rest is done', array( 4, 2, 2 ), array( copies_made(), $P::saved()['done'], $P::saved()['all'] ) );
	picture( '2020/14.jpg', 900, 700 );
	attachment( 14, '2020/14.jpg', array(), 900 * DAY_IN_SECONDS );
	same( 'old: an added picture gets its turn', array( false, 5 ), array( night(), copies_made() ) );
} );

oldpics( 'who may not', static function () use ( $P ) {
	GuardNgin_Rules::set_sending( 'no' );
	same( 'old: copies are not sent', array( false, 0 ), array( night(), copies_made() ) );
	GuardNgin_Rules::set_sending( 'yes' );
	$GLOBALS['options']['active_plugins'] = array( 'ewww-image-optimizer/ewww-image-optimizer.php' );
	same( 'old: another picture plugin', array( false, 0 ), array( night(), copies_made() ) );
	$GLOBALS['options']['active_plugins'] = array();
	$lock = GuardNgin_Lock::take();
	same( 'old: somebody else works, later', array( true, 0 ), array( night(), copies_made() ) );
	GuardNgin_Lock::give( $lock );
	update_post_meta( 11, $P::QUEUE, array( 'n' => 0, 'tries' => 0 ) );
	$GLOBALS['cron'] = array();
	same( 'old: new uploads go first, and get their timer back', array( true, 0, true ), array( night(), copies_made(), (bool) wp_next_scheduled( $P::HOOK ) ) );
	delete_post_meta( 11, $P::QUEUE );
	$GLOBALS['posts'][12]['post_author'] = 0;
	$GLOBALS['posts'][13]['post_author'] = 77;
	night();
	same( 'old: files of visitors and customers are left alone', array( 2, 1, 1 ), array( copies_made(), $P::saved()['done'], $P::saved()['all'] ) );
} );

oldpics( 'space', static function () use ( $P ) {
	$O  = 'GuardNgin_Old_Pictures';
	$up = $GLOBALS['uploads'];
	old_state( array( 'last' => time(), 'night' => time(), 'bytes' => $O::NIGHT ) );
	same( 'old: enough for one night', array( false, 'limit', 0 ), array( night(), $O::state()['stop'], copies_made() ) );
	old_state( array( 'bytes' => 0 ) );
	same( 'old: and it stays so until the next night', array( false, 0 ), array( night(), copies_made() ) );
	old_state( array( 'last' => time() - 5 * HOUR_IN_SECONDS ) );
	same( 'old: the next night goes on', array( false, '', 6 ), array( night(), $O::state()['stop'], copies_made() ) );
	old_state( array( 'last' => time(), 'night' => time() - 21 * HOUR_IN_SECONDS, 'stop' => 'limit' ) );
	night();
	same( 'old: also when it is called all day', '', $O::state()['stop'] );
} );

oldpics( 'disk full', static function () use ( $P ) {
	$O  = 'GuardNgin_Old_Pictures';
	$up = $GLOBALS['uploads'];
	chmod( $up, 0555 );
	if ( is_writable( $up ) ) {
		chmod( $up, 0777 );
		return;
	}
	same( 'old: no space can be held, nothing is made', array( false, 'space', 0 ), array( night(), $O::state()['stop'], copies_made() ) );
	chmod( $up, 0777 );
	// The copy itself is refused: its temporary name is taken by a folder.
	mkdir( "$up/2020/13.jpg.webp.gn-tmp" );
	old_state( array( 'last' => 0 ) );
	same( 'old: a failed write stops the night, and the held space is free', array( false, 'space', 0, false ), array( night(), $O::state()['stop'], copies_made(), is_file( $up . $O::TMP ) ) );
	same( 'old: the place is kept', array( 'n' => 0, 'tries' => 1 ), get_post_meta( 13, $P::OLD ) );
	rmdir( "$up/2020/13.jpg.webp.gn-tmp" );
	old_state( array( 'last' => 0 ) );
	same( 'old: the next night makes all', array( false, 6 ), array( night(), copies_made() ) );
} );

oldpics( 'closed folder', static function () use ( $P ) {
	$up = $GLOBALS['uploads'];
	chmod( "$up/2020", 0555 );
	if ( ! is_writable( "$up/2020" ) ) {
		same( 'old: a folder that is closed for PHP does not stop the rest', array( false, '' ), array( night(), GuardNgin_Old_Pictures::state()['stop'] ) );
		same( 'old: and it is listed', '11.jpg: PHP may not write in its folder', get_post_meta( 11, $P::LEFT )[0] );
	}
	chmod( "$up/2020", 0777 );
} );

oldpics( 'lines', static function () use ( $P ) {
	$line = static function () {
		$job = new GuardNgin_Job();
		do {
			$items = GuardNgin_Check_Pictures::uploads( $job );
		} while ( null === $items );
		same( 'old: only one step has this line', 1, count( array_keys( array_column( array_merge( $items, GuardNgin_Check_Pictures::progress() ), 'id' ), 'pictures-webp', true ) ) );
		return array_column( array_merge( $items, GuardNgin_Check_Pictures::progress() ), 'title', 'id' )['pictures-webp'];
	};
	same( 'old: line while the copies are made', '0 of 3 pictures have a WebP copy', $line() );
	GuardNgin_Rules::set_sending( 'no' );
	same( 'old: line when nobody gets them', 'Pictures without a WebP copy: 6 of 6', $line() );
} );

oldpics( 'busy', static function () {
	$O = 'GuardNgin_Old_Pictures';
	$GLOBALS['server'] = static function () {
		return array( 'code' => 503, 'headers' => array(), 'body' => '' );
	};
	same( 'old: the website has trouble', array( false, 'site', 0 ), array( night(), $O::state()['stop'], copies_made() ) );
	$s    = $O::state();
	$slow = new ReflectionMethod( $O, 'slow' );
	$one  = array( 'files' => 2, 'size' => 0.8, 'seconds' => 0.5 );
	PHP_VERSION_ID < 80100 && $slow->setAccessible( true );
	same( 'old: the first part tells what is usual', array( '', 0.5 ), array( $slow->invokeArgs( null, array( &$s, $one ) ), $s['pace'] ) );
	same( 'old: a slow part', 'slow', $slow->invokeArgs( null, array( &$s, array( 'seconds' => 4 ) + $one ) ) );
} );

oldpics( 'numbers', static function () use ( $P ) {
	$up = $GLOBALS['uploads'];
	night();
	$all = $P::saved();
	$one = explode( '|', get_post_meta( 12, $P::SAVED ) );
	unset( $GLOBALS['posts'][12], $GLOBALS['postmeta'][12] );
	update_post_meta( 11, $P::OLD, array( 'n' => 1, 'tries' => 0 ) );
	$s = $P::saved();
	same( 'numbers: a deleted picture is out', array( 2, 2, $all['before'] - $one[0], $all['after'] - $one[1] ), array( $s['done'], $s['all'], $s['before'], $s['after'] ) );
	// Sizes made again: out until its copies are checked.
	$P::uploaded( get_post_meta( 11, '_wp_attachment_metadata' ), 11 );
	same( 'numbers: made again, from the start', array( 1, 2, '' ), array( $P::saved()['done'], $P::saved()['all'], get_post_meta( 11, $P::OLD ) ) );
	night();
	same( 'numbers: and counted again', $s, $P::saved() );
	// Another entry for the same file.
	attachment( 15, '2020/11.jpg', get_post_meta( 11, '_wp_attachment_metadata' ), 900 * DAY_IN_SECONDS );
	night();
	same( 'numbers: one file with two entries counts once', $s, $P::saved() );
	attachment( 19, '2020/11.JPG', array(), 900 * DAY_IN_SECONDS );
	GuardNgin_Old_Pictures::count( 19 );
	same( 'numbers: A.JPG is not a.jpg', false, '-' === get_post_meta( 19, $P::SAVED ) );
	unset( $GLOBALS['posts'][19], $GLOBALS['postmeta'][19] );
	update_post_meta( 11, $P::SAVED, '-' );
	GuardNgin_Old_Pictures::count( 15 );
	same( 'numbers: one of the two always counts', false, '-' === get_post_meta( 15, $P::SAVED ) );
	unset( $GLOBALS['posts'][15], $GLOBALS['postmeta'][15] );
	GuardNgin_Old_Pictures::count( 11 );
	// A copy that something else made, larger than the picture, and one that is only a little smaller.
	file_put_contents( picture( '2020/16.jpg', 200, 200 ) . '.webp', str_repeat( 'x', 90000 ) );
	attachment( 16, '2020/16.jpg', array(), 900 * DAY_IN_SECONDS );
	$size = filesize( picture( '2020/17.jpg', 300, 200 ) );
	file_put_contents( "$up/2020/17.jpg.webp", str_repeat( 'x', (int) ( 0.95 * $size ) ) );
	attachment( 17, '2020/17.jpg', array(), 900 * DAY_IN_SECONDS );
	night();
	same( 'numbers: a larger copy is not hidden', array( filesize( "$up/2020/16.jpg" ), 90000, 90000, 1 ), array_map( 'intval', explode( '|', get_post_meta( 16, $P::SAVED ) ) ) );
	same( 'numbers: a little smaller is the same', array( $size, $size, (int) ( 0.95 * $size ), 1 ), array_map( 'intval', explode( '|', get_post_meta( 17, $P::SAVED ) ) ) );
	same( 'numbers: their copies stay', 90000, filesize( "$up/2020/16.jpg.webp" ) );
	// The large original is on no page, but its copy uses space.
	picture( '2020/18-scaled.jpg', 400, 300 );
	picture( '2020/18.jpg', 900, 700 );
	attachment( 18, '2020/18-scaled.jpg', array( 'original_image' => '18.jpg' ), 900 * DAY_IN_SECONDS );
	night();
	$n = explode( '|', get_post_meta( 18, $P::SAVED ) );
	same( 'numbers: only what visitors get', array( filesize( "$up/2020/18-scaled.jpg" ), filesize( "$up/2020/18-scaled.jpg.webp" ), filesize( "$up/2020/18-scaled.jpg.webp" ) + filesize( "$up/2020/18.jpg.webp" ), 2 ), array_map( 'intval', $n ) );
} );

oldpics( 'weekly count', static function () use ( $P ) {
	$up  = $GLOBALS['uploads'];
	$O   = 'GuardNgin_Old_Pictures';
	night();
	same( 'count: done at the first night', true, $O::state()['counted'] >= time() - 5 );
	$all = $P::saved();
	update_post_meta( 12, $P::SAVED, get_post_meta( 12, $P::SAVED ) . '9' );
	unlink( "$up/2020/11.jpg.webp" );
	$old = md5_file( "$up/2020/13.jpg.webp" );
	picture( '2020/13.jpg', 500, 300 );
	night();
	same( 'count: not before a week', array( 5, $old ), array( copies_made(), md5_file( "$up/2020/13.jpg.webp" ) ) );
	old_state( array( 'counted' => time() - 8 * DAY_IN_SECONDS ) );
	$GLOBALS['postmeta'][90] = array( '_wp_attached_file' => 'x.jpg', $P::SAVED => '9|9|9|1' );
	same( 'count: no time, later', array( true, 0 ), array( night( -60 ), $O::state()['place'] ) );
	same( 'count: in one part', false, night() );
	same( 'count: numbers without a picture go', '', get_post_meta( 90, $P::SAVED ) );
	same( 'count: the lost copy is there again', 6, copies_made() );
	same( 'count: the picture that was replaced has a new copy', 500, getimagesize( "$up/2020/13.jpg.webp" )[0] );
	$now = $P::saved();
	same( 'count: the numbers are right again', array_sum( array_map( 'filesize', glob( "$up/2020/*.webp" ) ) ), $now['disk'] );
	same( 'count: and not those from before', true, $now['before'] < $all['before'] && 3 === $now['done'] );
} );


oldpics( 'time', static function () {
	$asked             = array();
	$GLOBALS['server'] = static function ( $url, $args ) use ( &$asked ) {
		$asked[] = $args['timeout'];
		return array( 'code' => 200, 'headers' => array(), 'body' => 'x' );
	};
	same( 'time: too little, nothing is asked', array( true, array(), 0 ), array( night( 10 ), $asked, copies_made() ) );
	night( 16 );
	same( 'time: the question and one redirect end in time', true, 1 === count( $asked ) && $asked[0] <= 8 );
	night( 100 );
	same( 'time: ten seconds at most', array( 10 ), array_values( array_unique( array_slice( $asked, 1 ) ) ) + array( 10 ) );
} );

oldpics( 'names', static function () use ( $P ) {
	// Many servers run PHP without a language. There basename() of PHP 7.4 drops letters at the start of a name.
	$was   = setlocale( LC_ALL, '0' );
	$up    = $GLOBALS['uploads'];
	$names = array( 21 => '中文 图片', 22 => 'a b 100%', 23 => '50%25 off', 24 => "it's (1)", 25 => 'é%2Fà' );
	setlocale( LC_ALL, 'C' );
	foreach ( $names as $id => $n ) {
		picture( "2020/$n.jpg", 900, 700 );
		picture( "2020/$n-300x200.jpg", 300, 200 );
		attachment( $id, "2020/$n.jpg", array( 'sizes' => array( 'medium' => array( 'file' => "$n-300x200.jpg" ) ) ), 900 * DAY_IN_SECONDS );
	}
	for ( $i = 0; $i < 9 && night(); $i++ ) {
		continue;
	}
	foreach ( $names as $id => $n ) {
		$is = array_map( 'intval', explode( '|', get_post_meta( $id, $P::SAVED ) ) );
		same( "names: $n", array( true, true, 2, filesize( "$up/2020/$n.jpg" ) + filesize( "$up/2020/$n-300x200.jpg" ), 2 ), array( is_file( "$up/2020/$n.jpg.webp" ), is_file( "$up/2020/$n-300x200.jpg.webp" ), count( $P::files( $id ) ), $is[0], $is[3] ) );
		same( "names: $n, the note about its copies", array( "$n.jpg", "$n-300x200.jpg" ), array_keys( get_post_meta( $id, $P::COPIES ) ) );
	}
	setlocale( LC_ALL, $was );
} );

oldpics( 'timer', static function () use ( $P ) {
	$S    = 'GuardNgin_Schedule';
	$hour = static function ( $h ) use ( $S ) {
		return $S::is_night( ( new DateTimeImmutable( "2026-12-31 $h", wp_timezone() ) )->getTimestamp() );
	};
	same( 'timer: the night', array( false, true, true, false, false ), array( $hour( '00:59' ), $hour( '01:00' ), $hour( '05:59' ), $hour( '06:00' ), $hour( '13:00' ) ) );
	$at  = static function ( $h ) {
		// A time zone in which it is this hour now.
		$GLOBALS['zone'] = sprintf( '%+03d:00', ( $h - (int) gmdate( 'G' ) + 36 ) % 24 - 12 );
	};
	$at( 13 );
	$P::night();
	same( 'timer: nothing by day', array( 0, false ), array( copies_made(), wp_next_scheduled( $P::NIGHT ) ) );
	$at( 3 );
	$lock = GuardNgin_Lock::take();
	$P::night();
	same( 'timer: more to do, again after a minute', true, abs( wp_next_scheduled( $P::NIGHT ) - time() - 60 ) < 3 );
	GuardNgin_Lock::give( $lock );
	$home              = $GLOBALS['server'];
	$planned           = null;
	$GLOBALS['server'] = static function () use ( $home, $P, &$planned ) {
		$planned = wp_next_scheduled( $P::NIGHT );
		return $home();
	};
	$P::night();
	same( 'timer: planned before the work', true, (bool) $planned );
	same( 'timer: all done, no timer any more', array( 6, false ), array( copies_made(), wp_next_scheduled( $P::NIGHT ) ) );
	unset( $GLOBALS['zone'] );
	// The round of the timer starts it.
	delete_option( GuardNgin_Runner::ROUND );
	$S::part();
	same( 'timer: comes after the round', true, (bool) wp_next_scheduled( $P::NIGHT ) );
	$S::deactivate();
	same( 'timer: GuardNgin is switched off', false, wp_next_scheduled( $P::NIGHT ) );
} );

// The function of WordPress for names of any language, everywhere in these files.
foreach ( array( 'class-guardngin-pictures.php', 'class-guardngin-old-pictures.php', 'checks/pictures.php' ) as $file ) {
	same( "names: $file", 0, preg_match( '~(?<!wp_)basename\(|pathinfo\(~', file_get_contents( GUARDNGIN_DIR . 'includes/' . $file ) ) );
}
