<?php
/**
 * Old pictures: the job at night, and the numbers of what was saved.
 *
 * @package GuardNgin
 */

/** Answers the questions of the job from the arrays of the tests. */
class Oldpics_Db extends Fake_Db {
	/** Pictures of staff. @return array */
	private function pictures() {
		$out = array_filter( array_keys( $GLOBALS['posts'] ), static function ( $id ) {
			return user_can( (int) get_post_field( 'post_author', $id ), 'upload_files' );
		} );
		rsort( $out );
		return $out;
	}
	public function get_var( $q ) {
		if ( is_string( $q ) && strpos( $q, 'COUNT( DISTINCT CAST' ) ) {
			return count( array_unique( array_map( static function ( $id ) {
				return get_post_meta( $id, '_wp_attached_file' );
			}, $this->pictures() ) ) );
		}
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
		if ( is_array( $q ) && strpos( $q[0], 's.meta_value' ) ) {
			return array_values( array_filter( array_map( static function ( $id ) {
				return get_post_meta( $id, '_guardngin_saved' );
			}, array_keys( $GLOBALS['posts'] ) ) ) );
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
	same( 'old: new uploads go first', array( true, 0 ), array( night(), copies_made() ) );
	delete_post_meta( 11, $P::QUEUE );
	$GLOBALS['posts'][12]['post_author'] = 0;
	$GLOBALS['posts'][13]['post_author'] = 77;
	night();
	same( 'old: files of visitors and customers are left alone', array( 2, 1, 1 ), array( copies_made(), $P::saved()['done'], $P::saved()['all'] ) );
} );

oldpics( 'space', static function () use ( $P ) {
	$O  = 'GuardNgin_Old_Pictures';
	$up = $GLOBALS['uploads'];
	$gb = 1024 * MB_IN_BYTES;
	same( 'old: free space', array( true, false, false, false, false ), array( $O::short( $gb / 2, 50 * $gb ), $O::short( 9 * $gb, 50 * $gb ), $O::short( false, false ), $O::short( 0, 50 * $gb ), $O::short( $gb / 2, $gb / 4 ) ) );
	same( 'old: the trial leaves nothing', array( true, array() ), array( $O::trial( $up ), glob( "$up/*.tmp" ) ) );
	same( 'old: a trial in a folder that is not there', false, @$O::trial( "$up/none" ) );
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
	same( 'old: the trial is refused, nothing is made', array( false, 'space', 0 ), array( night(), $O::state()['stop'], copies_made() ) );
	chmod( $up, 0777 );
	// The copy itself is refused: its temporary name is taken by a folder.
	mkdir( "$up/2020/13.jpg.webp.gn-tmp" );
	old_state( array( 'last' => 0 ) );
	same( 'old: a failed write stops the night', array( false, 'space', 0 ), array( night(), $O::state()['stop'], copies_made() ) );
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
		return array_column( $items, 'title', 'id' )['pictures-webp'];
	};
	server( 'follow' );
	same( 'old: line while the copies are made', '0 of 3 pictures have a WebP copy', $line() );
	GuardNgin_Rules::set_sending( 'no' );
	same( 'old: line when nobody gets them', 'Pictures without a WebP copy: 6 of 6', $line() );
	$db              = $GLOBALS['wpdb'];
	$GLOBALS['wpdb'] = new Fake_Db();
	same( 'old: no answer of the database is not "all done"', null, $P::saved()['all'] );
	$GLOBALS['wpdb'] = $db;
} );

oldpics( 'busy', static function () {
	$O = 'GuardNgin_Old_Pictures';
	same( 'old: much slower than usual', array( true, false, false, false ), array( $O::is_slow( 7, 7, 2 ), $O::is_slow( 5, 5, 2 ), $O::is_slow( 1, 1, 0.1 ), $O::is_slow( 9, 9, 0 ) ) );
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

same( 'old: dashboard', array( array( 'pictures-webp', 'info', '1 of 4 pictures have a WebP copy' ), array( 'pictures-space', 'info', 'Copies of old pictures wait: there is not enough free space' ), array( 'pictures-saved', 'ok', 'Pictures are 60% smaller for visitors' ) ), array_map( static function ( $i ) {
	return array( $i['id'], $i['status'], $i['title'] );
}, GuardNgin_Check_Pictures::progress( array( 'done' => 2, 'all' => 4, 'copies' => 1, 'before' => 1000, 'after' => 400, 'disk' => 500 ), array( 'stop' => 'space' ) ) ) );
same( 'old: dashboard, all done, nothing smaller', array( 'ok' ), array_column( GuardNgin_Check_Pictures::progress( array( 'done' => 2, 'all' => 2, 'copies' => 1, 'before' => 1000, 'after' => 1000, 'disk' => 500 ), array( 'stop' => 'space' ) ), 'status' ) );
same( 'old: dashboard, the database gave no answer', array(), GuardNgin_Check_Pictures::progress( array( 'all' => null ), array() ) );
